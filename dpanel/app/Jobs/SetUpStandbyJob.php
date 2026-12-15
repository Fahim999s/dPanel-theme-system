<?php

namespace App\Jobs;

use App\Models\StandbyCopy;
use App\Services\Standby\StandbyService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Connects the two servers for one standby copy; dRust then makes the first copy by itself. */
class SetUpStandbyJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public string $copyId)
    {
        $this->onQueue('heavy');
    }

    public function handle(StandbyService $standby): void
    {
        $copy = StandbyCopy::query()->with(['connection', 'user'])->find($this->copyId);
        if ($copy === null || $copy->status !== 'setting_up') {
            return;
        }
        try {
            $standby->setUp($copy);
        } catch (Throwable $e) {
            $copy->update(['status' => 'failed', 'message' => $e->getMessage()]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        StandbyCopy::query()->whereKey($this->copyId)->where('status', 'setting_up')
            ->update(['status' => 'failed', 'message' => 'The set-up stopped: '.($exception?->getMessage() ?: 'worker timeout or crash')]);
    }
}
