<?php

namespace App\Console\Commands;

use App\Enums\BuildStatus;
use App\Models\SiteBuild;
use App\Services\Publishing\ReleaseManager;
use App\Services\Publishing\SitePublisher;
use Illuminate\Console\Command;
use Throwable;

class SiteRollbackCommand extends Command
{
    protected $signature = 'site:rollback {release? : The release to go back to. Defaults to the one before the live version.}';

    protected $description = 'Switch the live website back to an earlier built version.';

    public function handle(SitePublisher $publisher, ReleaseManager $releases): int
    {
        $name = $this->argument('release') ?? $this->previousRelease($releases);

        if ($name === null) {
            $this->error('There is no earlier version to go back to.');

            return self::FAILURE;
        }

        $target = SiteBuild::query()->where('release_name', $name)
            ->whereIn('status', [BuildStatus::Succeeded->value, BuildStatus::RolledBack->value])
            ->latest('id')->first();

        if ($target === null) {
            $this->error("No published build is recorded for release {$name}.");

            return self::FAILURE;
        }

        try {
            $publisher->rollbackTo($target);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("The website is now serving release {$name}.");

        return self::SUCCESS;
    }

    private function previousRelease(ReleaseManager $releases): ?string
    {
        $current = $releases->currentName();

        foreach ($releases->names() as $name) {
            if ($name !== $current && (! $current || $name < $current)) {
                return $name;
            }
        }

        return null;
    }
}
