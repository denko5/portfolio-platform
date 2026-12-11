<?php

namespace App\Services\Publishing;

/** The outcome of running the front-end build. */
final class BuildResult
{
    public function __construct(
        public readonly bool $successful,
        public readonly string $output = '',
    ) {}
}
