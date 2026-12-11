<?php

namespace App\Jobs;

use App\Models\SiteBuild;
use App\Services\Publishing\BuildAlreadyRunning;
use App\Services\Publishing\SitePublisher;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Rebuilds the public website. Run the queue worker with a long timeout, for example:
 * php artisan queue:work --timeout=1200
 */
class BuildSite implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 1200;

    public function __construct(public int $buildId) {}

    /** Keep retrying while another build holds the lock, but not forever. */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(2);
    }

    public function handle(SitePublisher $publisher): void
    {
        $build = SiteBuild::find($this->buildId);

        if ($build === null) {
            return;
        }

        try {
            $publisher->run($build);
        } catch (BuildAlreadyRunning) {
            $this->release(30);
        }
    }
}
