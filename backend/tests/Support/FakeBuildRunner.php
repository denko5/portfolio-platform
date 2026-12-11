<?php

namespace Tests\Support;

use App\Services\Publishing\BuildResult;
use App\Services\Publishing\SiteBuildRunner;
use Throwable;

/** Stands in for the real front-end build so the pipeline can be tested quickly. */
class FakeBuildRunner implements SiteBuildRunner
{
    /** @var list<string> */
    public array $builtInto = [];

    public function __construct(
        public bool $succeeds = true,
        public bool $writesSite = true,
        public string $output = '',
        public ?Throwable $throws = null,
    ) {}

    public function build(string $outputDirectory): BuildResult
    {
        $this->builtInto[] = $outputDirectory;

        if ($this->throws !== null) {
            throw $this->throws;
        }

        if ($this->writesSite) {
            file_put_contents($outputDirectory.'/index.html', '<!doctype html><html><head><title>Home</title></head><body>Home</body></html>');
            file_put_contents($outputDirectory.'/404.html', '<html><head><title>404</title></head></html>');
            @mkdir($outputDirectory.'/about');
            file_put_contents($outputDirectory.'/about/index.html', '<html><head><title>About</title></head></html>');
            file_put_contents($outputDirectory.'/sitemap-index.xml', '<sitemapindex/>');
            file_put_contents($outputDirectory.'/robots.txt', 'User-agent: *');
        }

        return new BuildResult($this->succeeds, $this->output !== '' ? $this->output : ($this->succeeds ? 'built' : 'npm ERR! boom'));
    }
}
