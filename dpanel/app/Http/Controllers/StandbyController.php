<?php

namespace App\Http\Controllers;

use App\Models\PanelConnection;
use App\Models\StandbyCopy;
use App\Models\StandbySource;
use App\Models\Website;
use App\Services\PanelLink\PanelLinkClient;
use App\Services\Standby\StandbyService;
use App\Services\Standby\StandbySourceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Backups → Standby servers (admin only). */
class StandbyController extends Controller
{
    public function __construct(private readonly StandbyService $standby) {}

    public function index(): Response
    {
        return Inertia::render('Standby/Index', $this->state());
    }

    /** What the page polls. Reads each copy's state from dRust. */
    public function status(): JsonResponse
    {
        StandbyCopy::query()->with(['connection', 'user'])->whereIn('status', StandbyCopy::FOLLOWING)->get()
            ->each(fn (StandbyCopy $copy) => $this->standby->refresh($copy));

        return response()->json($this->state());
    }

    /** The other panel's websites that can have a copy here. */
    public function websites(Request $request, string $token, PanelConnection $connection): JsonResponse
    {
        return $this->attempt(function () use ($connection): array {
            $here = Website::query()->pluck('domain')->map(fn ($domain) => strtolower((string) $domain))->flip();
            $copies = StandbyCopy::query()->whereNotIn('status', ['failed', 'promoted'])->pluck('domain')->flip();

            return ['websites' => collect(PanelLinkClient::for($connection)->inventory()['websites'] ?? [])
                ->filter(fn (array $site) => ($site['type'] ?? '') === 'main' && ($site['supported'] ?? false))
                ->map(fn (array $site) => [
                    'domain' => $site['domain'],
                    'databases' => count($site['databases'] ?? []),
                    'exists_here' => $here->has(strtolower($site['domain'])),
                    'has_copy' => $copies->has(strtolower($site['domain'])),
                ])->values()->all()];
        });
    }

    public function store(Request $request, string $token): JsonResponse
    {
        $data = $request->validate([
            'connection_id' => ['required', 'integer', 'exists:panel_connections,id'],
            'domain' => ['required', 'string', 'max:255'],
            'files_every' => ['required', 'integer', 'between:15,86400'],
            'ssh_host' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9][A-Za-z0-9.:-]*$/'],
            'ssh_port' => ['nullable', 'integer', 'between:1,65535'],
            'enable_binlog' => ['boolean'],
            'replace_existing' => ['boolean'],
        ]);
        $connection = PanelConnection::query()->findOrFail($data['connection_id']);
        if (! $connection->canPush()) {
            return response()->json(['message' => 'The token of this connection needs the migration:write scope for a standby copy.'], 422);
        }
        $existing = Website::query()->where('domain', strtolower(trim($data['domain'])))->first();
        if ($existing !== null) {
            if (($reason = StandbySourceService::unsupportedReason($existing)) !== null) {
                return response()->json(['message' => $reason], 422);
            }
            if (! ($data['replace_existing'] ?? false)) {
                return response()->json(['message' => "{$existing->domain} is already on this server. Confirm that its files and databases here may be replaced.", 'errors' => ['replace_existing' => ['Confirm that the website here may be replaced.']]], 422);
            }
        }

        return $this->attempt(fn () => ['copy' => $this->standby->create($request->user(), $connection, $data['domain'], array_intersect_key($data, array_flip(['files_every', 'ssh_host', 'ssh_port', 'enable_binlog'])))->present()], 202);
    }

    public function promote(Request $request, string $token, StandbyCopy $copy): JsonResponse
    {
        $data = $request->validate([
            'confirmation' => ['required', 'string', 'in:'.$copy->domain],
            'fence' => ['boolean'],
            'force' => ['boolean'],
        ]);

        return $this->attempt(function () use ($copy, $data): array {
            $this->standby->promote($copy, (bool) ($data['fence'] ?? true), (bool) ($data['force'] ?? false));

            return ['copy' => $copy->present()];
        }, 202);
    }

    public function rebuild(Request $request, string $token, StandbyCopy $copy): JsonResponse
    {
        $data = $request->validate(['enable_binlog' => ['boolean']]);
        if ($data['enable_binlog'] ?? false) {
            $copy->update(['options' => ['enable_binlog' => true] + (array) $copy->options]);
        }

        return $this->attempt(function () use ($copy): array {
            $this->standby->rebuild($copy);

            return ['copy' => $copy->present()];
        }, 202);
    }

    public function destroy(Request $request, string $token, StandbyCopy $copy): JsonResponse
    {
        return $this->attempt(function () use ($copy): array {
            $this->standby->remove($copy);

            return $this->state();
        });
    }

    /** Lets a website that gave way to its standby write here again. */
    public function reopen(Request $request, string $token, StandbySource $source, StandbySourceService $sources): JsonResponse
    {
        return $this->attempt(function () use ($source, $sources): array {
            $sources->unfence($source);

            return $this->state();
        });
    }

    /** Takes another panel's access to a website here away. */
    public function close(Request $request, string $token, StandbySource $source, StandbySourceService $sources): JsonResponse
    {
        return $this->attempt(function () use ($source, $sources): array {
            $sources->close($source);

            return $this->state();
        });
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        return [
            'copies' => StandbyCopy::query()->orderBy('domain')->get()->map->present()->values(),
            'sources' => StandbySource::query()->orderBy('domain')->get()->map->present()->values(),
            'connections' => PanelConnection::query()->orderBy('name')->get()->map->present()->values(),
        ];
    }

    private function attempt(callable $call, int $status = 200): JsonResponse
    {
        try {
            return response()->json($call(), $status);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
