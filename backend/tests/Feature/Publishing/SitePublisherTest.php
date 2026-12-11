<?php

use App\Enums\BuildStatus;
use App\Enums\BuildTrigger;
use App\Jobs\BuildSite;
use App\Models\SiteBuild;
use App\Models\SiteSetting;
use App\Notifications\SiteBuildFailed;
use App\Services\Publishing\BuildAlreadyRunning;
use App\Services\Publishing\ReleaseManager;
use App\Services\Publishing\SiteBuildRunner;
use App\Services\Publishing\SitePublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeBuildRunner;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'site-test-'.uniqid();
    config([
        'portfolio.publishing.root' => $this->root,
        'portfolio.publishing.keep_releases' => 5,
        'portfolio.publishing.auto_rebuild' => false,
        'portfolio.publishing.build_timeout' => 900,
    ]);
    $this->runner = new FakeBuildRunner;
    app()->instance(SiteBuildRunner::class, $this->runner);
});

afterEach(fn () => File::deleteDirectory($this->root));

function publisher(): SitePublisher
{
    return app(SitePublisher::class);
}

function releases(): ReleaseManager
{
    return app(ReleaseManager::class);
}

function waitingBuild(): SiteBuild
{
    return SiteBuild::create(['status' => BuildStatus::Queued, 'trigger' => BuildTrigger::Manual]);
}

it('builds, verifies and publishes a new release', function () {
    $build = waitingBuild();

    publisher()->run($build);
    $build->refresh();

    expect($build->status)->toBe(BuildStatus::Succeeded)
        ->and($build->release_name)->not->toBeNull()
        ->and($build->started_at)->not->toBeNull()
        ->and($build->finished_at)->not->toBeNull()
        ->and($build->duration_seconds)->toBeInt()
        ->and(releases()->currentName())->toBe($build->release_name)
        ->and($this->runner->builtInto)->toHaveCount(1)
        ->and($this->runner->builtInto[0])->toContain('releases');
});

it('keeps the previous version live when a build fails', function () {
    $good = waitingBuild();
    publisher()->run($good);
    $liveBefore = releases()->currentName();

    $this->runner->succeeds = false;
    $this->runner->output = "\e[31mnpm ERR! boom\e[0m";
    $bad = waitingBuild();
    publisher()->run($bad);
    $bad->refresh();

    expect($bad->status)->toBe(BuildStatus::Failed)
        ->and($bad->error_excerpt)->toContain('boom')
        ->and($bad->error_excerpt)->not->toContain("\e[")
        ->and($bad->release_name)->toBeNull()
        ->and(releases()->currentName())->toBe($liveBefore)
        ->and(releases()->names())->toHaveCount(1);
});

it('refuses to go live with an incomplete site even if the build command says success', function () {
    $this->runner->writesSite = false;
    $build = waitingBuild();

    publisher()->run($build);
    $build->refresh();

    expect($build->status)->toBe(BuildStatus::Failed)
        ->and($build->error_excerpt)->toContain('index.html')
        ->and(releases()->currentName())->toBeNull()
        ->and(releases()->names())->toBe([]);
});

it('records a crashed or timed-out build as failed and keeps the old site', function () {
    publisher()->run(waitingBuild());
    $liveBefore = releases()->currentName();

    $this->runner->throws = new RuntimeException('The process timed out.');
    $build = waitingBuild();
    publisher()->run($build);

    expect($build->fresh()->status)->toBe(BuildStatus::Failed)
        ->and($build->fresh()->error_excerpt)->toContain('timed out')
        ->and(releases()->currentName())->toBe($liveBefore);
});

it('keeps only the configured number of releases', function () {
    config(['portfolio.publishing.keep_releases' => 2]);

    foreach (range(1, 4) as $i) {
        publisher()->run(waitingBuild());
    }

    expect(releases()->names())->toHaveCount(2)
        ->and(releases()->names())->toContain(releases()->currentName());
});

it('ignores a duplicate job for a build that has already been handled', function () {
    $build = waitingBuild();
    publisher()->run($build);
    publisher()->run($build);

    expect($this->runner->builtInto)->toHaveCount(1);
});

it('does not run two builds at once', function () {
    $build = waitingBuild();
    $lock = Cache::lock('site-publishing', 60);
    $lock->get();

    expect(fn () => publisher()->run($build))->toThrow(BuildAlreadyRunning::class);
    expect($build->fresh()->status)->toBe(BuildStatus::Queued);

    $job = (new BuildSite($build->id))->withFakeQueueInteractions();
    $job->handle(publisher());
    $job->assertReleased(30);

    $lock->release();
});

it('runs a build through the queued job', function () {
    $build = waitingBuild();

    (new BuildSite($build->id))->handle(publisher());

    expect($build->fresh()->status)->toBe(BuildStatus::Succeeded);
});

it('turns many requests into one waiting build', function () {
    Queue::fake();

    publisher()->request(BuildTrigger::ContentChange);
    publisher()->request(BuildTrigger::ContentChange);
    publisher()->request(BuildTrigger::ContentChange);

    expect(SiteBuild::count())->toBe(1);
    Queue::assertPushed(BuildSite::class, 1);
});

it('delays automatic rebuilds so a burst of edits is one build', function () {
    Queue::fake();
    config(['portfolio.publishing.debounce_seconds' => 60]);

    publisher()->request(BuildTrigger::ContentChange);

    Queue::assertPushed(BuildSite::class, fn (BuildSite $job) => $job->delay !== null);
});

it('starts a manual publish straight away, even when an automatic build is waiting', function () {
    Queue::fake();

    $waiting = publisher()->request(BuildTrigger::ContentChange);
    $manual = publisher()->request(BuildTrigger::Manual);

    expect($manual->id)->toBe($waiting->id)->and(SiteBuild::count())->toBe(1);
    Queue::assertPushed(BuildSite::class, 2);
    Queue::assertPushed(BuildSite::class, fn (BuildSite $job) => $job->delay === null);
});

it('clears builds a crashed worker left behind', function () {
    Queue::fake();
    $stuckRunning = SiteBuild::create(['status' => BuildStatus::Running, 'trigger' => BuildTrigger::Manual, 'started_at' => now()->subHours(3)]);
    $neverStarted = SiteBuild::create(['status' => BuildStatus::Queued, 'trigger' => BuildTrigger::Manual, 'created_at' => now()->subHour()]);

    $fresh = publisher()->request(BuildTrigger::Manual);

    expect($stuckRunning->fresh()->status)->toBe(BuildStatus::Failed)
        ->and($neverStarted->fresh()->status)->toBe(BuildStatus::Failed)
        ->and($neverStarted->fresh()->error_excerpt)->toContain('queue worker')
        ->and($fresh->id)->not->toBe($neverStarted->id)
        ->and($fresh->status)->toBe(BuildStatus::Queued);
});

it('emails the owner when a build fails, and says the old site is still live', function () {
    Notification::fake();
    SiteSetting::current()->update(['contact_notification_email' => 'owner@example.com']);
    $this->runner->succeeds = false;

    publisher()->run(waitingBuild());

    Notification::assertSentOnDemand(SiteBuildFailed::class, fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'owner@example.com');
});

it('does not try to email anyone when no notification address is set', function () {
    Notification::fake();
    SiteSetting::current()->update(['contact_notification_email' => '']);
    $this->runner->succeeds = false;

    publisher()->run(waitingBuild());

    Notification::assertNothingSent();
});

it('rolls back to an earlier version and can roll forward again', function () {
    $a = waitingBuild();
    publisher()->run($a);
    $b = waitingBuild();
    publisher()->run($b);
    $a->refresh();
    $b->refresh();
    expect(releases()->currentName())->toBe($b->release_name);

    $log = publisher()->rollbackTo($a);

    expect(releases()->currentName())->toBe($a->release_name)
        ->and($b->fresh()->status)->toBe(BuildStatus::RolledBack)
        ->and($log->trigger)->toBe(BuildTrigger::Rollback)
        ->and($log->status)->toBe(BuildStatus::Succeeded);

    publisher()->rollbackTo($b->fresh());

    expect(releases()->currentName())->toBe($b->release_name);
});

it('refuses to roll back to a version that is already live or no longer exists', function () {
    $a = waitingBuild();
    publisher()->run($a);
    $b = waitingBuild();
    publisher()->run($b);

    expect(fn () => publisher()->rollbackTo($b->fresh()))->toThrow(RuntimeException::class, 'already live');

    releases()->discard($a->fresh()->release_name);

    expect(fn () => publisher()->rollbackTo($a->fresh()))->toThrow(RuntimeException::class, 'no longer available');
});
