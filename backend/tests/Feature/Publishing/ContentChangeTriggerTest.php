<?php

use App\Enums\BuildTrigger;
use App\Enums\PublicationStatus;
use App\Jobs\BuildSite;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\Service;
use App\Models\SiteBuild;
use App\Models\SocialLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(Tests\TestCase::class, RefreshDatabase::class);

function project(PublicationStatus $status = PublicationStatus::Draft): Project
{
    $category = ProjectCategory::firstOrCreate(['slug' => 'software'], ['name' => 'Software']);

    return Project::create(['slug' => 'p-'.uniqid(), 'title' => 'P', 'category_id' => $category->id, 'summary' => 'S', 'publication_status' => $status]);
}

function autoRebuildOn(): void
{
    Queue::fake();
    config(['portfolio.publishing.auto_rebuild' => true, 'portfolio.publishing.debounce_seconds' => 60]);
}

it('does nothing while automatic rebuilds are switched off', function () {
    Queue::fake();
    config(['portfolio.publishing.auto_rebuild' => false]);

    project(PublicationStatus::Published);

    expect(SiteBuild::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('queues one delayed rebuild when published content is saved', function () {
    $project = project(PublicationStatus::Published);
    autoRebuildOn();

    $project->update(['title' => 'Changed']);
    $project->update(['title' => 'Changed again']);

    expect(SiteBuild::count())->toBe(1)
        ->and(SiteBuild::first()->trigger)->toBe(BuildTrigger::ContentChange);
    Queue::assertPushed(BuildSite::class, 1);
});

it('ignores edits to drafts, because they cannot change the public site', function () {
    $project = project(PublicationStatus::Draft);
    autoRebuildOn();

    $project->update(['title' => 'Still a draft']);

    expect(SiteBuild::count())->toBe(0);
});

it('rebuilds when something is published, unpublished or deleted', function () {
    $draft = project(PublicationStatus::Draft);
    $live = project(PublicationStatus::Published);
    $other = project(PublicationStatus::Published);
    autoRebuildOn();

    $draft->update(['publication_status' => PublicationStatus::Published]);
    expect(SiteBuild::count())->toBe(1);

    SiteBuild::query()->delete();
    $live->update(['publication_status' => PublicationStatus::Draft]);
    expect(SiteBuild::count())->toBe(1);

    SiteBuild::query()->delete();
    $other->delete();
    expect(SiteBuild::count())->toBe(1);
});

it('ignores the details of a draft project but not those of a published one', function () {
    $draft = project(PublicationStatus::Draft);
    $live = project(PublicationStatus::Published);
    autoRebuildOn();

    $draft->features()->create(['body' => 'A feature', 'sort_order' => 1]);
    expect(SiteBuild::count())->toBe(0);

    $live->features()->create(['body' => 'A feature', 'sort_order' => 1]);
    expect(SiteBuild::count())->toBe(1);
});

it('rebuilds for content that has no draft state, such as social links', function () {
    autoRebuildOn();

    SocialLink::create(['platform' => 'github', 'label' => 'GitHub', 'url' => 'https://github.com/example']);

    expect(SiteBuild::count())->toBe(1);
});

it('ignores edits to draft services', function () {
    $service = Service::create(['slug' => 's', 'title' => 'S', 'summary' => 'Sum', 'icon_key' => 'code']);
    autoRebuildOn();

    $service->update(['title' => 'Renamed']);

    expect(SiteBuild::count())->toBe(0);
});

it('checks the stored status when the model in memory does not know it', function () {
    $service = Service::create(['slug' => 's2', 'title' => 'S', 'summary' => 'Sum', 'icon_key' => 'code']);
    Service::query()->whereKey($service->id)->update(['publication_status' => 'published']);
    autoRebuildOn();

    $service->update(['title' => 'Renamed']);

    expect(SiteBuild::count())->toBe(1);
});
