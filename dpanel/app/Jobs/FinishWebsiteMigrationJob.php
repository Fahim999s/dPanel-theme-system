<?php

namespace App\Jobs;

use App\Models\Website;
use App\Services\Backup\CloneShareJobStatus;
use App\Services\Tasks\BackgroundTaskQueue;
use App\Services\Wordpress\WpCliClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Last step of moving a website to a new account (WebsiteMigrationService),
 * after CloneWebsiteJob copied its files and database: rewrites WordPress
 * addresses, hands the old site's other aliases to the new one and, when
 * asked, sends the old site to Website Trash. Nothing happens to the old
 * site unless the copy finished.
 */
class FinishWebsiteMigrationJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(
        public string $taskId,
        public string $sourceWebsiteId,
        public string $targetWebsiteId,
        public int $userId,
        public string $oldDomain,
        public bool $deleteOld,
    ) {
        $this->onQueue('heavy');
    }

    public function handle(WpCliClient $wp): void
    {
        $copy = CloneShareJobStatus::get($this->taskId);
        $target = Website::query()->find($this->targetWebsiteId);
        $source = Website::query()->find($this->sourceWebsiteId);
        if (($copy['stage'] ?? '') !== 'ready' || $target === null) {
            // The old site stays exactly as it was.
            return;
        }

        $this->rewriteWordpress($wp, $target);

        if ($source !== null) {
            $this->moveAliases($source, $target);
        }

        if ($source !== null && $this->deleteOld) {
            $taskId = BackgroundTaskQueue::start(DeleteWebsiteJob::TASK_TYPE, $this->userId, [
                'title' => (string) $source->domain,
                'subtitle' => 'Moved to '.$target->domain.'; moving the old site to Website Trash',
                'data' => [
                    'website_id' => (string) $source->id,
                    'domain' => (string) $source->domain,
                    'mode' => 'trash',
                    'delete_databases' => false,
                ],
            ]);
            DeleteWebsiteJob::dispatch($taskId, (string) $source->id, $this->userId, true, false);
        }
    }

    /** The copy already set siteurl/home; this catches every other stored link. */
    private function rewriteWordpress(WpCliClient $wp, Website $target): void
    {
        try {
            $home = trim((string) ($wp->run($target, 'home_url')['home']['output'] ?? ''));
        } catch (\RuntimeException) {
            return; // Not WordPress.
        }

        foreach (RewriteWebsiteUrlsJob::replacements($home, $this->oldDomain, (string) $target->domain) as [$from, $to]) {
            try {
                $wp->run($target, 'search_replace', ['from' => $from, 'to' => $to]);
            } catch (\RuntimeException $e) {
                Log::warning('Migration: WordPress address rewrite failed', ['website_id' => $target->id, 'error' => $e->getMessage()]);

                return;
            }
        }
    }

    /** Aliases other than the old www now serve the new site's files. */
    private function moveAliases(Website $source, Website $target): void
    {
        $aliases = Website::query()
            ->where('parent_id', (string) $source->id)
            ->whereIn('type', ['alis', 'alias'])
            ->whereRaw('LOWER(domain) != ?', ['www.'.$this->oldDomain])
            ->get();

        foreach ($aliases as $alias) {
            $alias->forceFill([
                'parent_id' => (string) $target->id,
                'site_owner' => $target->site_owner,
                'root_path' => $target->root_path,
                'project_root' => $target->project_root,
                'start_directory' => $target->start_directory,
                'php_version' => $target->php_version,
                'runtime' => $target->runtime,
                'assigned_user_id' => $target->assigned_user_id,
                'assigned_reseller_id' => $target->assigned_reseller_id,
            ])->save();
        }
    }
}
