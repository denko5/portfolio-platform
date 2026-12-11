<?php

namespace App\Services\Publishing;

use Illuminate\Support\Facades\Process;

/** Runs the Astro build as a command on this server. */
class ProcessSiteBuildRunner implements SiteBuildRunner
{
    public function build(string $outputDirectory): BuildResult
    {
        $config = config('portfolio.publishing');
        $apiBase = $config['api_base_url'] ?: rtrim((string) config('app.url'), '/').'/api/v1';

        $command = $config['build_command'].' -- --outDir '.escapeshellarg($outputDirectory);

        $result = Process::path($config['frontend_path'])
            ->timeout($config['build_timeout'])
            ->env([
                'API_BASE_URL' => $apiBase,
                'SITE_URL' => rtrim((string) $config['site_url'], '/'),
                'NODE_ENV' => 'production',
                'CI' => 'true',
            ])
            ->run($command);

        return new BuildResult($result->successful(), trim($result->output()."\n".$result->errorOutput()));
    }
}
