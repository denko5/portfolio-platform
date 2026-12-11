<?php

namespace App\Console\Commands;

use App\Enums\BuildStatus;
use App\Enums\BuildTrigger;
use App\Services\Publishing\BuildAlreadyRunning;
use App\Services\Publishing\SitePublisher;
use Illuminate\Console\Command;

class SiteBuildCommand extends Command
{
    protected $signature = 'site:build {--sync : Build now in this process instead of queueing it}';

    protected $description = 'Rebuild the public website from everything that is currently published.';

    public function handle(SitePublisher $publisher): int
    {
        $build = $publisher->request(BuildTrigger::Manual);

        if (! $this->option('sync')) {
            $this->info("Build #{$build->id} is queued. A queue worker must be running to start it.");

            return self::SUCCESS;
        }

        $this->info("Building the site (build #{$build->id})...");

        try {
            $publisher->run($build);
        } catch (BuildAlreadyRunning) {
            $this->error('Another build is already running. Try again when it has finished.');

            return self::FAILURE;
        }

        $build->refresh();

        if ($build->status === BuildStatus::Succeeded) {
            $this->info("Published release {$build->release_name} in {$build->duration_seconds} seconds.");

            return self::SUCCESS;
        }

        $this->error('The build did not finish: '.($build->error_excerpt ?? $build->status->getLabel()));
        $this->line('The previous version of the website is still live.');

        return self::FAILURE;
    }
}
