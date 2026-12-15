<?php

namespace App\Services\Standby;

use App\Jobs\SetUpStandbyJob;
use App\Models\DatabaseRequest;
use App\Models\PanelConnection;
use App\Models\StandbyCopy;
use App\Models\StandbySource;
use App\Models\User;
use App\Models\Website;
use App\Services\NotificationService;
use App\Services\PanelLink\PanelLinkClient;
use App\Services\PanelLink\PanelPackageImporter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The standby's side: sets up a copy of a linked panel's website here, keeps
 * an eye on it, and takes over. dRust (src/standby) does the copying and goes
 * on with it on its own; this only decides and tells people.
 */
class StandbyService
{
    /** A restart of the main server is not an outage worth waking someone for. */
    private const DOWN_ALERT_MINUTES = 3;

    public function __construct(
        private readonly StandbyAgent $agent,
        private readonly PanelPackageImporter $websites,
        private readonly NotificationService $notifications,
    ) {}

    /** @param  array{files_every?: int, ssh_host?: ?string, ssh_port?: ?int, enable_binlog?: bool}  $options */
    public function create(User $actor, PanelConnection $connection, string $domain, array $options): StandbyCopy
    {
        $domain = strtolower(trim($domain));
        $copy = StandbyCopy::query()->where('domain', $domain)->first();
        if ($copy !== null && ! in_array($copy->status, ['failed', 'promoted'], true)) {
            throw new RuntimeException("{$domain} already has a standby copy here.");
        }
        // An old copy that took over is history once this server follows again.
        if ($copy !== null) {
            $this->agent->copy('remove', ['id' => $copy->id]);
            $copy->delete();
        }
        $copy = StandbyCopy::query()->create([
            'id' => (string) Str::uuid(),
            'connection_id' => $connection->id,
            'user_id' => $actor->id,
            'domain' => $domain,
            'status' => 'setting_up',
            'message' => 'Waiting for the queue worker',
            'options' => $options,
        ]);
        SetUpStandbyJob::dispatch($copy->id)->afterCommit();

        return $copy;
    }

    /** Makes the whole copy again, after replication broke or a database was added. */
    public function rebuild(StandbyCopy $copy): void
    {
        if (! in_array($copy->status, ['running', 'failed'], true)) {
            throw new RuntimeException('This copy cannot be rebuilt now.');
        }
        $copy->update(['status' => 'setting_up', 'message' => 'Waiting for the queue worker', 'alerted' => null]);
        SetUpStandbyJob::dispatch($copy->id)->afterCommit();
    }

    /** Everything up to the point where dRust makes the first copy by itself. */
    public function setUp(StandbyCopy $copy): void
    {
        $actor = $copy->user;
        $client = $this->client($copy);
        $options = (array) $copy->options;

        $copy->update(['message' => 'Checking the main server']);
        $site = $client->standbyCheck($copy->domain);
        $blockers = (array) ($site['server']['blockers'] ?? []);
        if ($blockers !== []) {
            throw new RuntimeException('The main server is not ready: '.implode(' ', $blockers));
        }
        if ($site['databases'] !== [] && ! ($site['server']['binlog'] ?? false)) {
            if (! ($options['enable_binlog'] ?? false)) {
                throw new RuntimeException('MariaDB on the main server keeps no binlog yet. Allow dPanel to turn it on (MariaDB restarts once), then try again.');
            }
            $copy->update(['message' => 'Turning on the binlog on the main server']);
            $client->standbyBinlog();
        }

        $copy->update(['message' => 'Preparing the website here']);
        $website = $this->prepareWebsite($actor, $copy, (array) $site['website']);

        $copy->update(['website_id' => (string) $website->id, 'message' => 'Connecting the two servers']);
        $key = (string) $this->agent->copy('key', ['id' => $copy->id])['public_key'];
        $opened = $client->standbyOpen($copy->id, $copy->domain, $key, (string) gethostname());
        $databases = (array) $opened['databases'];
        $known = $this->ownDatabases($website, $databases);

        $this->agent->copy('start', [
            'id' => $copy->id,
            'site_owner' => (string) $website->site_owner,
            'databases' => $databases,
            'replace' => $known,
            'files_every' => (int) ($options['files_every'] ?? 60),
            'access' => [
                ...(array) $opened['access'],
                'ssh_host' => ($options['ssh_host'] ?? null) ?: (string) parse_url((string) $copy->connection->base_url, PHP_URL_HOST),
                'ssh_port' => (int) (($options['ssh_port'] ?? null) ?: ($opened['access']['ssh_port'] ?? 22)),
            ],
        ], 120);
        $this->registerDatabases($website, $databases);

        // This server follows that website now; an older fence here is moot.
        StandbySource::query()->where('website_id', (string) $website->id)->whereNotNull('closed_at')->delete();
        $leftOut = (array) ($site['databases_left_out'] ?? []);
        $copy->update([
            'status' => 'running',
            'message' => $leftOut === [] ? null : 'Not copied, only MariaDB databases on the same server are: '.implode(', ', $leftOut).'.',
            'health' => ['phase' => 'seeding'],
            'main_down_since' => null,
            'alerted' => null,
            'fence_pending' => false,
            'promoted_at' => null,
        ]);
    }

    /**
     * Switches to the copy here. `$fence`: first stop the old one from taking
     * writes. When it cannot be reached that is done as soon as it is back.
     */
    public function promote(StandbyCopy $copy, bool $fence, bool $force): void
    {
        if ($copy->status !== 'running') {
            throw new RuntimeException('This copy cannot take over now.');
        }
        if (! ($this->agent->copy('status', ['id' => $copy->id])['complete'] ?? false)) {
            throw new RuntimeException('The first copy has not finished, so there is nothing complete to switch to yet.');
        }
        $fenced = $fence && $this->quietly($copy, fn () => $this->client($copy)->standbyFence($copy->id));
        try {
            $this->agent->copy('promote', ['id' => $copy->id, 'force' => $force]);
        } catch (Throwable $e) {
            if ($fenced) {
                $this->quietly($copy, fn () => $this->client($copy)->standbyUnfence($copy->id));
            }
            throw $e;
        }
        $copy->update(['status' => 'promoting', 'message' => null, 'fence_pending' => $fence && ! $fenced, 'options' => ['fenced' => $fenced] + (array) $copy->options]);
    }

    /** Ends the copy. The website stays here as it is now. */
    public function remove(StandbyCopy $copy): void
    {
        if ($copy->status === 'promoting') {
            throw new RuntimeException('The takeover is running; wait until it has finished.');
        }
        $this->agent->copy('remove', ['id' => $copy->id], 300);
        if ($copy->connection !== null) {
            $this->quietly($copy, fn () => $this->client($copy)->standbyClose($copy->id));
        }
        $copy->delete();
    }

    /** Reads how the copy does, and acts on what changed since the last look. */
    public function refresh(StandbyCopy $copy): void
    {
        // The page and the scheduler both look; only one of them may act.
        Cache::lock('standby-refresh:'.$copy->id, 120)->get(function () use ($copy): void {
            $copy->refresh();
            if ($copy->status === 'running' && $copy->website_id !== null && Website::query()->whereKey($copy->website_id)->doesntExist()) {
                // The website was deleted here, and its copy with it.
                $this->remove($copy);

                return;
            }
            if (in_array($copy->status, StandbyCopy::FOLLOWING, true)) {
                $this->follow($copy);
            }
            if ($copy->status === 'promoted' && $copy->fence_pending) {
                $this->fenceReturnedServer($copy);
            }
        });
    }

    private function follow(StandbyCopy $copy): void
    {
        try {
            $health = $this->agent->copy('status', ['id' => $copy->id]);
        } catch (Throwable $e) {
            $copy->update(['health' => ['phase' => 'unknown', 'error' => $e->getMessage()], 'checked_at' => now()]);

            return;
        }
        $phase = (string) ($health['phase'] ?? '');
        $copy->fill(['health' => $health, 'checked_at' => now()]);

        if ($phase === 'promoted') {
            $copy->fill(['status' => 'promoted', 'promoted_at' => now(), 'main_down_since' => null, 'message' => $health['error'] ?? null])->save();
            if (! $copy->fence_pending) {
                $this->quietly($copy, fn () => $this->client($copy)->standbyClose($copy->id));
            }
            $this->notify($copy, 'completed', "{$copy->domain} now runs on this server", trim('Point its DNS at this server, then turn on SSL. '.($health['error'] ?? '')));

            return;
        }
        if ($copy->status === 'promoting' && $phase === 'running') {
            // dRust stopped before anything changed: the main server goes on.
            if ($copy->options['fenced'] ?? false) {
                $this->quietly($copy, fn () => $this->client($copy)->standbyUnfence($copy->id));
            }
            $copy->fill(['status' => 'running', 'fence_pending' => false, 'message' => 'The takeover was stopped: '.($health['error'] ?? 'unknown error')])->save();
            $this->notify($copy, 'blocked', "{$copy->domain} was not switched to this server", (string) $copy->message);

            return;
        }
        if ($copy->status === 'running' && $phase === 'running') {
            $this->watch($copy, $health);
        }
        $copy->save();
        if ($copy->status === 'running' && ($health['connected'] ?? false) && Cache::add('standby-credentials:'.$copy->id, true, 600)) {
            $this->followCredentials($copy);
        }
    }

    /** Tells the admin once when the main server is gone or the copy broke, and once when it is well again. */
    private function watch(StandbyCopy $copy, array $health): void
    {
        $connected = (bool) ($health['connected'] ?? false);
        $copy->main_down_since = $connected ? null : ($copy->main_down_since ?? now());
        $problem = match (true) {
            ! $connected => $copy->main_down_since->diffInMinutes(now()) >= self::DOWN_ALERT_MINUTES ? 'down' : $copy->alerted,
            (bool) ($health['database']['broken'] ?? false), ! empty($health['error']) => 'broken',
            default => null,
        };
        if ($problem === $copy->alerted) {
            return;
        }
        $copy->alerted = $problem;
        match ($problem) {
            'down' => $this->notify($copy, 'blocked', "The main server of {$copy->domain} does not answer", 'Its copy here is ready. If the server does not come back, open Backups → Standby servers and press Take over.'),
            'broken' => $this->notify($copy, 'blocked', "The standby copy of {$copy->domain} has stopped following", ($health['error'] ?? null) ?: ($health['database']['error'] ?? 'Rebuild the copy.')),
            default => $this->notify($copy, 'completed', "The standby copy of {$copy->domain} is up to date again", null),
        };
    }

    /** The old main server is back after a takeover: it must not take writes. */
    private function fenceReturnedServer(StandbyCopy $copy): void
    {
        $fenced = $copy->connection !== null && $this->quietly($copy, function () use ($copy): void {
            $this->client($copy)->standbyFence($copy->id);
            $this->client($copy)->standbyClose($copy->id);
        });
        if ($fenced) {
            $copy->update(['fence_pending' => false]);
            $this->notify($copy, 'completed', "The old server of {$copy->domain} is back, and its copy is read-only", 'To make it the standby now, open Standby servers there and add this website from this panel.');
        }
    }

    /** New passwords on the main server arrive here with the site's files, so its accounts here must match. */
    private function followCredentials(StandbyCopy $copy): void
    {
        $this->quietly($copy, function () use ($copy): void {
            $databases = (array) $this->client($copy)->standbyCredentials($copy->id);
            $changed = false;
            $missing = [];
            foreach ($databases as $database) {
                $record = DatabaseRequest::query()->where('database_name', $database['name'])->first();
                if ($record === null) {
                    $missing[] = $database['name'];
                } elseif ($record->database_password !== $database['password'] || $record->database_user !== $database['user']) {
                    $record->update(['database_user' => $database['user'], 'database_password' => $database['password']]);
                    $changed = true;
                }
            }
            if ($changed) {
                $this->agent->copy('accounts', ['id' => $copy->id, 'databases' => $databases]);
            }
            if ($missing !== []) {
                $copy->update(['message' => 'New on the main server and not in this copy yet: '.implode(', ', $missing).'. Rebuild the copy to include it.']);
            }
        });
    }

    /** The website and its subdomains here, at the same paths as on the main server. */
    private function prepareWebsite(User $actor, StandbyCopy $copy, array $site): Website
    {
        $website = $this->websites->ensureWebsite($actor, ['domain' => $copy->domain, 'type' => 'main', 'php_version' => $site['php_version'] ?? null, 'owner_email' => $site['owner_email'] ?? null]);
        if ((string) $website->site_owner !== (string) ($site['site_owner'] ?? '')) {
            throw new RuntimeException("{$copy->domain} belongs to the system user {$website->site_owner} here but {$site['site_owner']} on the main server. Both must be the same, because the site's files hold full paths.");
        }
        $this->matchSettings($website, $site);
        foreach ((array) ($site['subdomains'] ?? []) as $sub) {
            $this->matchSettings($this->websites->ensureWebsite($actor, [
                'domain' => $sub['domain'], 'type' => 'sub', 'parent_domain' => $copy->domain, 'php_version' => $sub['php_version'] ?? null,
            ]), $sub);
        }

        return $website;
    }

    private function matchSettings(Website $website, array $site): void
    {
        $website->fill(['start_directory' => $site['start_directory'] ?? null, 'php_version' => $site['php_version'] ?? $website->php_version]);
        if ($website->isDirty()) {
            $website->save();
        }
    }

    /**
     * Those of these databases that are this website's here already, so the
     * copy may replace them. One that belongs to another website stops it.
     *
     * @param  list<array{name: string, user: string, password: string}>  $databases
     * @return list<string>
     */
    private function ownDatabases(Website $website, array $databases): array
    {
        $domains = Website::query()->where('id', (string) $website->id)->orWhere('parent_id', (string) $website->id)->pluck('domain')->all();
        $names = array_column($databases, 'name');
        $foreign = DatabaseRequest::query()->whereNotIn('domain', $domains)
            ->where(fn ($query) => $query->whereIn('database_name', $names)->orWhereIn('database_user', array_column($databases, 'user')))->first();
        if ($foreign !== null) {
            throw new RuntimeException("{$foreign->domain} on this server already uses the database {$foreign->database_name} or its user. Rename one of them first.");
        }

        return DatabaseRequest::query()->whereIn('domain', $domains)->whereIn('database_name', $names)->distinct()->pluck('database_name')->all();
    }

    /**
     * Lists the databases with the website here, once dRust has taken them on.
     *
     * @param  list<array{name: string, user: string, password: string}>  $databases
     */
    private function registerDatabases(Website $website, array $databases): void
    {
        foreach ($databases as $database) {
            $record = DatabaseRequest::query()->firstOrNew(['database_name' => $database['name']]);
            if (! $record->exists) {
                $record->forceFill(['id' => (string) Str::uuid(), 'domain' => $website->domain, 'assigned_user_id' => $website->assigned_user_id, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci']);
            }
            $record->fill(['database_user' => $database['user'], 'database_password' => $database['password'], 'database_host' => '127.0.0.1', 'status' => 'active'])->save();
        }
    }

    private function client(StandbyCopy $copy): PanelLinkClient
    {
        return PanelLinkClient::for($copy->connection ?? throw new RuntimeException('The connection to the main server\'s panel was removed.'));
    }

    /** For calls to a server that may well be gone. */
    private function quietly(StandbyCopy $copy, callable $call): bool
    {
        try {
            $call();

            return true;
        } catch (Throwable $e) {
            Log::info('Standby: the main server could not be told.', ['domain' => $copy->domain, 'error' => $e->getMessage()]);

            return false;
        }
    }

    private function notify(StandbyCopy $copy, string $status, string $title, ?string $message): void
    {
        $this->notifications->notifyUser(actor: $copy->user, type: 'standby', status: $status, title: $title, message: $message);
    }
}
