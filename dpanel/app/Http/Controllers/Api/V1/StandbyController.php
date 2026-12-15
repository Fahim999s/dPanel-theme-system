<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\StandbySource;
use App\Models\Website;
use App\Services\Standby\StandbySourceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Standby copies, as a linked panel's StandbyService asks for them: this
 * panel has the website, the other keeps a copy ready to take over. Needs
 * `migration:write`, because the replication account it hands out can follow
 * the server's whole binlog, and a takeover stops writes here.
 */
class StandbyController extends ApiController
{
    public function __construct(private readonly StandbySourceService $sources) {}

    public function check(Request $request): JsonResponse
    {
        $data = $request->validate(['domain' => ['required', 'string', 'max:255']]);

        return $this->withWebsite($request, $data['domain'], fn (Website $website) => $this->sources->describe($website));
    }

    public function binlog(): JsonResponse
    {
        return $this->answer(fn () => $this->sources->enableBinlog());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'uuid'],
            'domain' => ['required', 'string', 'max:255'],
            'public_key' => ['required', 'string', 'max:500', 'starts_with:ssh-ed25519 '],
            'standby_name' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->withWebsite($request, $data['domain'], fn (Website $website) => $this->sources->open($request->user(), $website, $data['id'], $data['public_key'], (string) ($data['standby_name'] ?? '')));
    }

    public function show(Request $request, string $standby): JsonResponse
    {
        return $this->withSource($request, $standby, function (StandbySource $source) use ($request): array {
            $website = Website::query()->visibleTo($request->user())->find($source->website_id);

            return ['databases' => $website ? $this->sources->credentials($website) : []];
        });
    }

    public function fence(Request $request, string $standby): JsonResponse
    {
        return $this->withSource($request, $standby, fn (StandbySource $source) => $this->sources->fence($source));
    }

    public function unfence(Request $request, string $standby): JsonResponse
    {
        return $this->withSource($request, $standby, fn (StandbySource $source) => $this->sources->unfence($source));
    }

    public function destroy(Request $request, string $standby): JsonResponse
    {
        return $this->withSource($request, $standby, fn (StandbySource $source) => $this->sources->close($source));
    }

    private function withWebsite(Request $request, string $domain, callable $call): JsonResponse
    {
        $website = Website::query()->visibleTo($request->user())->where('domain', strtolower(trim($domain)))->first();
        if ($website === null) {
            return $this->notFound('Website');
        }
        $reason = StandbySourceService::unsupportedReason($website);

        return $reason === null ? $this->answer(fn () => $call($website)) : response()->json(['message' => $reason], 422);
    }

    /** Only the user whose token made it may use it. */
    private function withSource(Request $request, string $id, callable $call): JsonResponse
    {
        $source = StandbySource::query()->where('user_id', $request->user()->id)->find($id);

        return $source === null ? $this->notFound('Standby copy') : $this->answer(fn () => $call($source));
    }

    private function answer(callable $call): JsonResponse
    {
        try {
            return response()->json(['data' => $call() ?? (object) []]);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
