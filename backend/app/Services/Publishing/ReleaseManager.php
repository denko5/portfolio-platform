<?php

namespace App\Services\Publishing;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Keeps built versions of the website in <root>/releases/<name> and decides which one is live.
 * Going live is a single swap of the <root>/current link, so there is no moment when the site is half updated.
 * Where links cannot be created (for example Windows without the right permission) a small pointer file is used instead.
 */
class ReleaseManager
{
    public function root(): string
    {
        return rtrim((string) config('portfolio.publishing.root'), '/\\');
    }

    public function releasesPath(): string
    {
        return $this->root().DIRECTORY_SEPARATOR.'releases';
    }

    public function currentLink(): string
    {
        return $this->root().DIRECTORY_SEPARATOR.'current';
    }

    private function pointerFile(): string
    {
        return $this->root().DIRECTORY_SEPARATOR.'current.release';
    }

    /** A unique name that sorts by time, such as 20261207-094512-123456-k3x. */
    public function newReleaseName(): string
    {
        return now()->format('Ymd-His-u').'-'.Str::lower(Str::random(3));
    }

    private function isValidName(string $name): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9._-]+$/', $name) && ! str_starts_with($name, '.');
    }

    public function releasePath(string $name): string
    {
        if (! $this->isValidName($name)) {
            throw new InvalidArgumentException('That is not a valid release name.');
        }

        return $this->releasesPath().DIRECTORY_SEPARATOR.$name;
    }

    /** Create the empty folder a build will write into. */
    public function prepare(string $name): string
    {
        $path = $this->releasePath($name);
        File::ensureDirectoryExists($path);

        return $path;
    }

    public function exists(string $name): bool
    {
        return $this->isValidName($name) && is_dir($this->releasePath($name));
    }

    /** @return list<string> release names, newest first */
    public function names(): array
    {
        if (! is_dir($this->releasesPath())) {
            return [];
        }

        $names = array_values(array_filter(
            scandir($this->releasesPath()) ?: [],
            fn (string $entry): bool => $this->isValidName($entry) && is_dir($this->releasesPath().DIRECTORY_SEPARATOR.$entry),
        ));
        rsort($names);

        return $names;
    }

    public function currentName(): ?string
    {
        $link = $this->currentLink();

        if (is_link($link)) {
            $target = readlink($link);

            return $target === false ? null : basename(str_replace('\\', '/', $target));
        }

        if (is_file($this->pointerFile())) {
            $name = trim((string) file_get_contents($this->pointerFile()));

            return $this->isValidName($name) ? $name : null;
        }

        return null;
    }

    /** Make a release the live one, in a single step. */
    public function activate(string $name): void
    {
        if (! $this->exists($name)) {
            throw new InvalidArgumentException("Release {$name} does not exist.");
        }

        File::ensureDirectoryExists($this->root());
        $target = $this->releasePath($name);
        $link = $this->currentLink();

        if (is_dir($link) && ! is_link($link)) {
            throw new RuntimeException("{$link} is a real folder, not a link. Move it away before publishing.");
        }

        $temporary = $link.'.tmp-'.Str::lower(Str::random(6));

        if (@symlink($target, $temporary)) {
            // Renaming a link over the old link replaces it atomically on Linux.
            if (! @rename($temporary, $link)) {
                @unlink($link);
                if (! @rename($temporary, $link)) {
                    @unlink($temporary);
                    throw new RuntimeException('Could not switch the live release.');
                }
            }
            @unlink($this->pointerFile());

            return;
        }

        // No link support: write the pointer file in one step instead.
        if (is_link($link)) {
            @unlink($link);
        }
        $pointer = $this->pointerFile();
        file_put_contents($pointer.'.tmp', $name);
        if (! @rename($pointer.'.tmp', $pointer)) {
            @unlink($pointer);
            rename($pointer.'.tmp', $pointer);
        }
    }

    public function discard(string $name): void
    {
        File::deleteDirectory($this->releasePath($name));
    }

    /**
     * Delete the oldest releases beyond $keep. The live release is never deleted.
     *
     * @return list<string> the names that were removed
     */
    public function prune(int $keep): array
    {
        $current = $this->currentName();
        $removed = [];

        foreach (array_slice($this->names(), max($keep, 1)) as $name) {
            if ($name === $current) {
                continue;
            }
            $this->discard($name);
            $removed[] = $name;
        }

        return $removed;
    }
}
