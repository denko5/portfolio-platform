<?php

use App\Services\Publishing\ReleaseManager;
use Illuminate\Support\Facades\File;

uses(Tests\TestCase::class);

beforeEach(function () {
    $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'site-test-'.uniqid();
    config(['portfolio.publishing.root' => $this->root]);
    $this->releases = new ReleaseManager;
});

afterEach(fn () => File::deleteDirectory($this->root));

function makeRelease(ReleaseManager $releases): string
{
    $name = $releases->newReleaseName();
    file_put_contents($releases->prepare($name).'/index.html', $name);

    return $name;
}

it('creates releases with names that sort by time', function () {
    $first = makeRelease($this->releases);
    $second = makeRelease($this->releases);
    $third = makeRelease($this->releases);

    expect($this->releases->names())->toBe([$third, $second, $first]);
});

it('has no live release until one is activated', function () {
    makeRelease($this->releases);

    expect($this->releases->currentName())->toBeNull();
});

it('makes a release live and switches to another in one step', function () {
    $a = makeRelease($this->releases);
    $b = makeRelease($this->releases);

    $this->releases->activate($a);
    expect($this->releases->currentName())->toBe($a);

    $this->releases->activate($b);
    expect($this->releases->currentName())->toBe($b);
});

it('refuses to activate a release that does not exist', function () {
    expect(fn () => $this->releases->activate('20260101-000000-000000-abc'))->toThrow(InvalidArgumentException::class);
});

it('rejects release names that try to leave the releases folder', function () {
    expect($this->releases->exists('../secret'))->toBeFalse()
        ->and(fn () => $this->releases->releasePath('../secret'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->releases->discard('..'))->toThrow(InvalidArgumentException::class);
});

it('prunes the oldest releases but never the live one', function () {
    $names = [];
    foreach (range(1, 5) as $i) {
        $names[] = makeRelease($this->releases);
    }
    $this->releases->activate($names[0]); // the oldest is live

    $removed = $this->releases->prune(2);

    expect($this->releases->names())->toContain($names[0], $names[4])
        ->and($removed)->not->toContain($names[0])
        ->and($this->releases->currentName())->toBe($names[0]);
});

it('discards a release folder', function () {
    $name = makeRelease($this->releases);

    $this->releases->discard($name);

    expect($this->releases->exists($name))->toBeFalse();
});
