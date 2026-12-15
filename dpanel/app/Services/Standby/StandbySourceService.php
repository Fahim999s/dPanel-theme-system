<?php

namespace App\Services\Standby;

use App\Models\DatabaseRequest;
use App\Models\StandbySource;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * The main server's side: what a linked panel is told about a website it
 * wants a standby copy of, and letting it in or out. Called by that panel
 * through Api\V1\StandbyController.
 */
class StandbySourceService
{
    public function __construct(private readonly StandbyAgent $agent) {}

    /** @return array<string, mixed> the site as the standby must set it up, and what is in the way here */
    public function describe(Website $website): array
    {
        $databases = $this->databases($website);

        return [
            'website' => $this->present($website) + [
                'site_owner' => (string) $website->site_owner,
                'owner_email' => $website->assigned_user_id ? User::query()->find($website->assigned_user_id)?->email : null,
                'subdomains' => $this->subdomains($website)->map(fn (Website $sub) => $this->present($sub))->values()->all(),
            ],
            'databases' => $databases['replicated']->pluck('database_name')->values()->all(),
            'databases_left_out' => $databases['left_out']->map(fn (DatabaseRequest $database) => $database->database_name.' ('.($database->engine ?: 'mariadb').')')->values()->all(),
            'server' => $this->agent->source('check'),
        ];
    }

    public function enableBinlog(): void
    {
        $this->agent->source('binlog', [], 180);
    }

    /** @return array<string, mixed> what the standby needs to connect */
    public function open(User $actor, Website $website, string $id, string $publicKey, string $standbyName): array
    {
        $other = StandbySource::query()->find($id);
        if ($other !== null && (string) $other->website_id !== (string) $website->id) {
            throw new RuntimeException('That standby id belongs to another website.');
        }
        if (StandbySource::query()->where('website_id', (string) $website->id)->whereNotNull('fenced_at')->exists()) {
            throw new RuntimeException("{$website->domain} gave way to its standby and is read-only here. Open it again on that panel's Standby servers page first.");
        }
        $databases = $this->credentials($website);
        $access = $this->agent->source('grant', [
            'id' => $id,
            'site_owner' => (string) $website->site_owner,
            'public_key' => $publicKey,
            'databases' => $databases,
        ]);
        StandbySource::query()->updateOrCreate(['id' => $id], [
            'user_id' => $actor->id,
            'website_id' => (string) $website->id,
            'domain' => (string) $website->domain,
            'standby_name' => mb_substr($standbyName, 0, 255),
            'fenced_at' => null,
            'closed_at' => null,
        ]);

        return ['access' => $access, 'databases' => $databases];
    }

    /** @return list<array{name: string, user: string, password: string}> */
    public function credentials(Website $website): array
    {
        return $this->databases($website)['replicated']->map(fn (DatabaseRequest $database) => [
            'name' => (string) $database->database_name,
            'user' => (string) $database->database_user,
            'password' => (string) $database->database_password,
        ])->values()->all();
    }

    /** Stops writes here: the standby takes over. */
    public function fence(StandbySource $source): void
    {
        $this->agent->source('fence', ['id' => $source->id]);
        $source->update(['fenced_at' => $source->fenced_at ?? now()]);
    }

    /** Lets the website write here again. */
    public function unfence(StandbySource $source): void
    {
        $this->agent->source('unfence', ['id' => $source->id]);
        $source->closed_at === null ? $source->update(['fenced_at' => null]) : $source->delete();
    }

    /** Ends the standby's access. A fenced website stays listed until it is opened again. */
    public function close(StandbySource $source): void
    {
        $this->agent->source('revoke', ['id' => $source->id]);
        $source->fenced_at === null ? $source->delete() : $source->update(['closed_at' => now()]);
    }

    /** Why a website cannot have a standby copy, or null. */
    public static function unsupportedReason(Website $website): ?string
    {
        return match (true) {
            (string) $website->id === '1' || in_array((string) $website->site_owner, ['', 'system', 'root'], true) => "The panel's own website has no standby copy.",
            $website->parent_id !== null => 'A subdomain or alias goes along with its main website.',
            ! in_array((string) ($website->runtime ?? ''), ['php', 'static', ''], true) => ucfirst((string) $website->runtime).' apps have no standby copy yet.',
            default => null,
        };
    }

    /** @return Collection<int, Website> */
    private function subdomains(Website $website): Collection
    {
        return Website::query()->where('parent_id', (string) $website->id)->orderBy('domain')->get()
            ->reject(fn (Website $sub) => in_array((string) $sub->type, ['alis', 'alias'], true) || ! in_array((string) ($sub->runtime ?? ''), ['php', 'static', ''], true))
            ->values();
    }

    /** @return array{domain: string, start_directory: ?string, php_version: ?string} */
    private function present(Website $website): array
    {
        return [
            'domain' => (string) $website->domain,
            'start_directory' => $website->start_directory,
            'php_version' => $website->php_version ? (string) $website->php_version : null,
        ];
    }

    /**
     * The databases of the website and its subdomains, which share one home.
     *
     * @return array{replicated: Collection<int, DatabaseRequest>, left_out: Collection<int, DatabaseRequest>}
     */
    private function databases(Website $website): array
    {
        $domains = Website::query()->where('id', (string) $website->id)->orWhere('parent_id', (string) $website->id)->pluck('domain');
        // A SQLite file is in the home and comes with the files.
        [$replicated, $leftOut] = DatabaseRequest::query()->whereIn('domain', $domains)->where('status', 'active')->orderBy('database_name')->get()
            ->reject(fn (DatabaseRequest $database) => $database->isSqlite())
            ->unique('database_name')
            ->partition(fn (DatabaseRequest $database) => in_array((string) $database->engine, ['', DatabaseRequest::ENGINE_MARIADB], true)
                && in_array(strtolower(trim((string) $database->database_host)), ['', 'localhost', '127.0.0.1'], true));

        return ['replicated' => $replicated->values(), 'left_out' => $leftOut->values()];
    }
}
