<?php

namespace App\Console\Commands;

use App\Services\Publishing\ReleaseManager;
use Illuminate\Console\Command;

class SiteReleasesCommand extends Command
{
    protected $signature = 'site:releases';

    protected $description = 'List the built versions of the website and show which one is live.';

    public function handle(ReleaseManager $releases): int
    {
        $names = $releases->names();

        if ($names === []) {
            $this->info('No releases yet. Run php artisan site:build --sync');

            return self::SUCCESS;
        }

        $current = $releases->currentName();
        $this->table(['Release', 'Live'], array_map(fn (string $name): array => [$name, $name === $current ? 'live' : ''], $names));

        return self::SUCCESS;
    }
}
