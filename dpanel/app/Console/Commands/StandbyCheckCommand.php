<?php

namespace App\Console\Commands;

use App\Models\StandbyCopy;
use App\Services\Standby\StandbyService;
use Illuminate\Console\Command;
use Throwable;

/** Looks at every standby copy on this server; dRust keeps them up to date on its own. */
class StandbyCheckCommand extends Command
{
    protected $signature = 'standby:check';

    protected $description = 'Check standby copies of websites and report main servers that do not answer';

    public function handle(StandbyService $standby): int
    {
        $copies = StandbyCopy::query()->with(['connection', 'user'])
            ->where(fn ($query) => $query->whereIn('status', StandbyCopy::FOLLOWING)->orWhere('fence_pending', true))->get();
        foreach ($copies as $copy) {
            try {
                $standby->refresh($copy);
            } catch (Throwable $e) {
                $this->error("{$copy->domain}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
