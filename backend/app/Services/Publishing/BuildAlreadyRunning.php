<?php

namespace App\Services\Publishing;

use RuntimeException;

/** Another build holds the publishing lock. The job waits and tries again. */
class BuildAlreadyRunning extends RuntimeException {}
