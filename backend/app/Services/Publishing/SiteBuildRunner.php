<?php

namespace App\Services\Publishing;

interface SiteBuildRunner
{
    /** Build the whole website into the given empty folder. */
    public function build(string $outputDirectory): BuildResult;
}
