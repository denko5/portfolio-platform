<?php

use App\Enums\BuildStatus;
use App\Jobs\BuildSite;
use App\Models\SiteBuild;
use App\Models\User;
use App\Services\Publishing\ReleaseManager;
use App\Services\Publishing\SiteBuildRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeBuildRunner;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'site-test-'.uniqid();
    config(['portfolio.publishing.root' => $this->root, 'portfolio.publishing.auto_rebuild' => false]);
    $this->runner = new FakeBuildRunner;
    app()->instance(SiteBuildRunner::class, $this->runner);
});

afterEach(fn () => File::deleteDirectory($this->root));

it('builds and publishes from the command line', function () {
    $this->artisan('site:build --sync')->assertSuccessful();

    $build = SiteBuild::firstOrFail();

    expect($build->status)->toBe(BuildStatus::Succeeded)
        ->and(app(ReleaseManager::class)->currentName())->toBe($build->release_name);
});

it('reports a failed build and says the old site is still live', function () {
    $this->runner->succeeds = false;

    $this->artisan('site:build --sync')->assertFailed();

    expect(SiteBuild::firstOrFail()->status)->toBe(BuildStatus::Failed)
        ->and(app(ReleaseManager::class)->currentName())->toBeNull();
});

it('only queues the build when --sync is not given', function () {
    Queue::fake();

    $this->artisan('site:build')->expectsOutputToContain('queued')->assertSuccessful();

    Queue::assertPushed(BuildSite::class, 1);
});

it('lists releases and marks the live one', function () {
    $this->artisan('site:releases')->expectsOutputToContain('No releases yet')->assertSuccessful();

    $this->artisan('site:build --sync')->assertSuccessful();
    $name = SiteBuild::firstOrFail()->release_name;

    $this->artisan('site:releases')->expectsOutputToContain($name)->assertSuccessful();
});

it('rolls back to the previous release from the command line', function () {
    $this->artisan('site:build --sync')->assertSuccessful();
    $this->artisan('site:build --sync')->assertSuccessful();
    [$older, $newer] = SiteBuild::orderBy('id')->pluck('release_name')->all();
    expect(app(ReleaseManager::class)->currentName())->toBe($newer);

    $this->artisan('site:rollback')->assertSuccessful();

    expect(app(ReleaseManager::class)->currentName())->toBe($older);
});

it('says so when there is nothing to roll back to', function () {
    $this->artisan('site:build --sync')->assertSuccessful();

    $this->artisan('site:rollback')->assertFailed();
});

it('gives the owner a site publishing page that nobody else can open', function () {
    config(['portfolio.admin_emails' => ['owner@example.com']]);
    $admin = User::factory()->create(['email' => 'owner@example.com']);
    $other = User::factory()->create(['email' => 'someone@example.com']);
    $this->artisan('site:build --sync')->assertSuccessful();

    $this->actingAs($admin)->get('/admin/site-builds')->assertOk()->assertSee('Publish site now');
    $this->actingAs($admin)->get('/admin/site-builds/create')->assertNotFound();
    $this->actingAs($other)->get('/admin/site-builds')->assertForbidden();
});
