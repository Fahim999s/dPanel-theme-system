<?php

namespace App\Services\Standby;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** This server's dRust `/api/v1/standby/…`, which does the work on both sides. */
class StandbyAgent
{
    /** @return array<string, mixed> */
    public function source(string $action, array $payload = [], int $timeout = 120): array
    {
        return $this->call('source/'.$action, $payload, $timeout);
    }

    /** @return array<string, mixed> */
    public function copy(string $action, array $payload, int $timeout = 60): array
    {
        return $this->call('copy/'.$action, $payload, $timeout);
    }

    /** @return array<string, mixed> */
    private function call(string $path, array $payload, int $timeout): array
    {
        $baseUrl = trim((string) config('dpanel.execution_api_base_url', ''));
        if ($baseUrl === '') {
            throw new RuntimeException('drust is not configured.');
        }
        $response = Http::acceptJson()->asJson()->timeout($timeout)
            ->withToken(trim((string) config('dpanel.execution_api_token', '')))
            ->post(rtrim($baseUrl, '/').'/api/v1/standby/'.$path, (object) $payload);
        if (! $response->successful() || ! $response->json('success')) {
            throw new RuntimeException((string) ($response->json('message')
                ?: ($response->status() === 404 ? 'This server\'s dRust does not know standby copies yet. Update it.' : 'dRust did not answer.')));
        }

        return (array) $response->json('data', []);
    }
}
