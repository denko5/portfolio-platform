<?php

use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    config(['media-library.disk_name' => 'public']);
});

it('imports a draft privacy notice that describes what the site really does', function () {
    $this->artisan('portfolio:import-legacy-content')->assertSuccessful();

    $notice = SiteSetting::current()->privacy_markdown;

    expect($notice)->toContain('Data Protection Act, 2019')
        ->and($notice)->toContain('Office of the Data Protection Commissioner')
        ->and($notice)->toContain('contact form')
        ->and($notice)->not->toContain('[');
});

it('contains no email address or phone number that could go stale', function () {
    $this->artisan('portfolio:import-legacy-content')->assertSuccessful();

    $notice = SiteSetting::current()->privacy_markdown;

    expect($notice)->not->toMatch('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[a-z]{2,}/')
        ->and($notice)->not->toMatch('/\+?\d[\d\s-]{8,}/');
});

it('exposes the notice through the public profile', function () {
    $this->artisan('portfolio:import-legacy-content')->assertSuccessful();

    $this->getJson('/api/v1/profile')->assertOk()->assertJsonPath('data.privacy_markdown', SiteSetting::current()->privacy_markdown);
});

it('never overwrites a privacy notice the owner has already written', function () {
    SiteSetting::current()->update(['privacy_markdown' => 'My own reviewed notice.']);

    $this->artisan('portfolio:import-legacy-content')->assertSuccessful();

    expect(SiteSetting::current()->privacy_markdown)->toBe('My own reviewed notice.');
});

it('lets the owner edit the notice from the settings page', function () {
    config(['portfolio.admin_emails' => ['owner@example.com']]);
    $admin = User::factory()->create(['email' => 'owner@example.com']);
    $settings = SiteSetting::current();

    $this->actingAs($admin)->get("/admin/site-settings/{$settings->getKey()}/edit")->assertOk()->assertSee('Privacy notice');
});
