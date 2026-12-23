<?php

namespace App\Services\Website;

use App\Http\Controllers\Website\WebsiteManage\MainWebsiteController;
use App\Jobs\CloneWebsiteJob;
use App\Jobs\FinishWebsiteMigrationJob;
use App\Models\User;
use App\Models\Website;
use App\Services\Backup\CloneShareJobStatus;
use App\Services\Filemanager\FilemanagerService;
use App\Services\PathService;
use App\Services\Tasks\BackgroundTaskQueue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Moves a website to another domain with an account of its own: a new main
 * website (new Linux user, /home/<new user>/public_html) is created, the old
 * site's files and database are copied into it with the Clone job, and
 * FinishWebsiteMigrationJob takes over its aliases and retires the old site.
 *
 * Used for a subdomain, and for a main website without subdomains (one with
 * subdomains shares its account with them, so it is renamed in place).
 */
class WebsiteMigrationService
{
    public function __construct(
        private readonly PathService $paths,
        private readonly FilemanagerService $files,
    ) {}

    /** Whether moving $website to another domain copies it into a new account. */
    public function migratesToNewAccount(Website $website): bool
    {
        $type = (string) $website->type;
        if ($type === 'subdomain') {
            return true;
        }

        return $type === 'primary'
            && ! Website::query()->where('parent_id', (string) $website->id)->where('type', 'subdomain')->exists();
    }

    /** The Linux user and folder a site moved to $domain gets. */
    public function target(string $domain): array
    {
        $owner = $this->paths->normalizeSiteOwnerFromDomain($domain);

        return ['owner' => $owner, 'root_path' => PathService::siteHome($owner).'/public_html'];
    }

    /** Why $website cannot be moved to $domain's new account, or null. */
    public function refusal(Website $website, string $domain): ?string
    {
        if (! in_array((string) ($website->runtime ?: 'php'), ['php', ''], true)) {
            return 'Only PHP websites can be moved to another account. Change the domain of this '.$website->runtime.' site in its own account instead.';
        }
        if (Website::query()->whereRaw('LOWER(domain) = ?', [$domain])->exists()) {
            return "{$domain} is already a website on this server.";
        }
        $owner = $this->target($domain)['owner'];
        $user = Website::query()->where('site_owner', $owner)->value('domain');
        if ($user !== null) {
            return "The account {$owner} is already used by {$user}.";
        }

        return null;
    }

    /**
     * Create the new website and queue the copy. Returns the new website and
     * the background task that shows the copy's progress.
     *
     * @return array{website: Website, task_id: string}
     */
    public function start(Request $request, Website $source, string $domain, bool $deleteOld): array
    {
        $created = $this->createTarget($request, $source, $domain);
        $this->removeStarterPage($created['website'], $created['demo_files']);
        $target = $created['website'];

        $userId = (int) $request->user()->id;
        $taskId = (string) Str::uuid();
        BackgroundTaskQueue::start('website_clone', $userId, [
            'title' => (string) $source->domain,
            'subtitle' => 'Migrating to '.$target->domain,
            'data' => ['website_id' => (string) $source->id, 'target_website_id' => (string) $target->id],
        ], $taskId);
        CloneShareJobStatus::set($taskId, ['stage' => 'queued']);

        // The copy marks its own failure instead of throwing, so the finish
        // job always runs and checks it before touching the old site.
        Bus::chain([
            new CloneWebsiteJob($taskId, (string) $source->id, (string) $target->id, $userId, '', 'new'),
            new FinishWebsiteMigrationJob($taskId, (string) $source->id, (string) $target->id, $userId, strtolower((string) $source->domain), $deleteOld),
        ])->dispatch();

        return ['website' => $target, 'task_id' => $taskId];
    }

    /**
     * A new main website for $domain, through the same path as the Create
     * Website page, with the old site's PHP, SSL and DNS settings.
     *
     * @return array{website: Website, demo_files: array<string, mixed>}
     */
    private function createTarget(Request $request, Website $source, string $domain): array
    {
        $keepsWww = (string) $source->type === 'primary' ? $source->servesWww() : true;
        $create = Request::create($request->getPathInfo(), 'POST', [
            'domain_type' => 'main',
            'domain' => $domain,
            'php_version' => (string) $source->php_version,
            'runtime' => 'php',
            'start_directory' => (string) ($source->start_directory ?? ''),
            'enable_ssl' => (bool) $source->enable_ssl,
            'manage_dns' => (bool) $source->manage_dns,
            'include_www' => $keepsWww,
            'assigned_user_id' => $source->assigned_user_id,
        ]);
        $create->headers->set('Accept', 'application/json');
        $create->setUserResolver($request->getUserResolver());

        $response = app(MainWebsiteController::class)->store($create);
        $data = $response->getData(true);
        if ($response->getStatusCode() >= 300 || empty($data['website']['id'])) {
            $details = collect((array) ($data['errors'] ?? []))->flatten()->filter()->implode(' ');
            throw new \RuntimeException(trim(($data['message'] ?? 'The new website could not be created.').' '.$details));
        }

        return [
            'website' => Website::query()->findOrFail((string) $data['website']['id']),
            'demo_files' => (array) ($data['demo_files'] ?? []),
        ];
    }

    /** The starter page would sit beside (and shadow) the copied files. */
    private function removeStarterPage(Website $target, array $demo): void
    {
        $index = (string) ($demo['index_php'] ?? '');
        $paths = array_filter([
            $index,
            (string) ($demo['extra_note'] ?? ''),
            $index !== '' ? dirname($index).'/assets' : '',
        ]);
        foreach ($paths as $path) {
            try {
                $this->files->deletePath((string) $target->site_owner, $path);
            } catch (\Throwable $e) {
                Log::info('Migration: starter page file not removed', ['path' => $path, 'error' => $e->getMessage()]);
            }
        }
    }
}
