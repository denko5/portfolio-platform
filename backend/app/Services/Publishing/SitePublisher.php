<?php

namespace App\Services\Publishing;

use App\Enums\BuildStatus;
use App\Enums\BuildTrigger;
use App\Enums\PublicationStatus;
use App\Jobs\BuildSite;
use App\Models\Concerns\Publishable;
use App\Models\ExperienceHighlight;
use App\Models\ProjectFeature;
use App\Models\ProjectImage;
use App\Models\ProjectLink;
use App\Models\ServiceItem;
use App\Models\SiteBuild;
use App\Models\SiteSetting;
use App\Notifications\SiteBuildFailed;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\Finder\Finder;
use Throwable;

class SitePublisher
{
    private const LOCK = 'site-publishing';

    /** Rows that belong to a parent, mapped to the relation that finds the parent. */
    private const CHILDREN = [
        ProjectFeature::class => 'project',
        ProjectLink::class => 'project',
        ProjectImage::class => 'project',
        ServiceItem::class => 'service',
        ExperienceHighlight::class => 'experience',
    ];

    public function __construct(private SiteBuildRunner $runner, private ReleaseManager $releases) {}

    /**
     * Content was saved or deleted. Ask for a rebuild if it can change the public site.
     * Requests are coalesced, so a burst of edits becomes a single build.
     */
    public function contentChanged(Model $model): void
    {
        if (! config('portfolio.publishing.auto_rebuild') || ! $this->affectsPublicSite($model)) {
            return;
        }

        $this->request(BuildTrigger::ContentChange);
    }

    /** Draft-only edits never change the public site, so they never cause a rebuild. */
    public function affectsPublicSite(Model $model): bool
    {
        if ($model instanceof Media) {
            $owner = $model->model;

            return $owner !== null && $this->affectsPublicSite($owner);
        }

        if (isset(self::CHILDREN[$model::class])) {
            $parent = $model->{self::CHILDREN[$model::class]};

            return $parent !== null && $this->affectsPublicSite($parent);
        }

        // Content with a draft state: only published content, or content that just stopped being published,
        // can change the public site.
        if (in_array(Publishable::class, class_uses_recursive($model), true)) {
            $current = $model->getAttribute('publication_status') ?? $this->storedStatus($model);

            return $this->isPublished($current) || $this->isPublished($model->getOriginal('publication_status'));
        }

        return true;
    }

    /** A model created without an explicit status does not know the database default, so ask the database. */
    private function storedStatus(Model $model): mixed
    {
        if (! $model->exists) {
            return null;
        }

        return $model->newQuery()->withoutGlobalScopes()->whereKey($model->getKey())->value('publication_status');
    }

    private function isPublished(mixed $status): bool
    {
        $status = $status instanceof PublicationStatus ? $status : PublicationStatus::tryFrom((string) $status);

        return $status === PublicationStatus::Published;
    }

    /**
     * Ask for a build. If one is already waiting to start it is reused, because it will pick up every change
     * made before it starts. A manual request starts the waiting build straight away.
     */
    public function request(BuildTrigger $trigger): SiteBuild
    {
        $this->failStaleBuilds();

        $waiting = SiteBuild::query()->where('status', BuildStatus::Queued->value)->latest('id')->first();

        if ($waiting !== null) {
            if ($trigger !== BuildTrigger::ContentChange) {
                BuildSite::dispatch($waiting->id);
            }

            return $waiting;
        }

        $build = SiteBuild::create(['status' => BuildStatus::Queued, 'trigger' => $trigger]);

        $delay = $trigger === BuildTrigger::ContentChange ? (int) config('portfolio.publishing.debounce_seconds') : 0;
        BuildSite::dispatch($build->id)->delay($delay > 0 ? now()->addSeconds($delay) : null);

        return $build;
    }

    /** Run a queued build now, in this process. Only one build can run at a time. */
    public function run(SiteBuild $build): void
    {
        $lock = Cache::lock(self::LOCK, (int) config('portfolio.publishing.build_timeout') + 120);

        if (! $lock->get()) {
            throw new BuildAlreadyRunning('Another build is running.');
        }

        try {
            $this->failStaleBuilds();
            $this->execute($build->fresh());
        } finally {
            $lock->release();
        }
    }

    private function execute(?SiteBuild $build): void
    {
        // A duplicate or late job for a build that has already been handled does nothing.
        if ($build === null || $build->status !== BuildStatus::Queued) {
            return;
        }

        $started = now();
        $build->update(['status' => BuildStatus::Running, 'started_at' => $started]);

        $name = $this->releases->newReleaseName();
        $path = $this->releases->prepare($name);
        $output = '';

        try {
            $result = $this->runner->build($path);
            $output = $result->output;

            if (! $result->successful) {
                throw new RuntimeException('The build command failed.');
            }

            $this->verify($path);
            $this->releases->activate($name);

            $build->update([
                'status' => BuildStatus::Succeeded,
                'release_name' => $name,
                'finished_at' => now(),
                'duration_seconds' => $this->secondsSince($started),
            ]);

            $this->releases->prune((int) config('portfolio.publishing.keep_releases'));
        } catch (Throwable $e) {
            // The previous release stays live. Remove the broken one.
            try {
                $this->releases->discard($name);
            } catch (Throwable) {
                // Nothing more can be done.
            }

            $build->update([
                'status' => BuildStatus::Failed,
                'finished_at' => now(),
                'duration_seconds' => $this->secondsSince($started),
                'error_excerpt' => $this->excerpt($e->getMessage(), $output),
            ]);

            Log::error('Site build failed.', ['build' => $build->id, 'reason' => $e->getMessage()]);
            $this->notifyFailure($build);
        }
    }

    /** Refuse to go live with something that is obviously not a complete website. */
    private function verify(string $path): void
    {
        foreach (['index.html', '404.html', 'sitemap-index.xml', 'robots.txt'] as $required) {
            if (! is_file($path.DIRECTORY_SEPARATOR.$required)) {
                throw new RuntimeException("The build is missing {$required}.");
            }
        }

        $home = (string) file_get_contents($path.DIRECTORY_SEPARATOR.'index.html');
        if (! str_contains($home, '<title>') || ! str_contains($home, '</html>')) {
            throw new RuntimeException('The homepage of the build looks incomplete.');
        }

        if (Finder::create()->files()->in($path)->name('*.html')->count() < 3) {
            throw new RuntimeException('The build contains too few pages.');
        }
    }

    /**
     * Switch back to an earlier version that is still on disk.
     *
     * @throws RuntimeException when that version cannot be made live
     */
    public function rollbackTo(SiteBuild $target): SiteBuild
    {
        $name = (string) $target->release_name;

        if (! in_array($target->status, [BuildStatus::Succeeded, BuildStatus::RolledBack], true) || $name === '' || ! $this->releases->exists($name)) {
            throw new RuntimeException('That version is no longer available.');
        }

        $lock = Cache::lock(self::LOCK, 120);
        if (! $lock->get()) {
            throw new BuildAlreadyRunning('A build is running. Try again when it has finished.');
        }

        try {
            $current = $this->releases->currentName();

            if ($current === $name) {
                throw new RuntimeException('That version is already live.');
            }

            $this->releases->activate($name);

            if ($current !== null) {
                SiteBuild::query()->where('release_name', $current)->where('status', BuildStatus::Succeeded->value)
                    ->update(['status' => BuildStatus::RolledBack->value]);
            }
            SiteBuild::query()->where('release_name', $name)->where('status', BuildStatus::RolledBack->value)
                ->update(['status' => BuildStatus::Succeeded->value]);

            return SiteBuild::create([
                'status' => BuildStatus::Succeeded,
                'trigger' => BuildTrigger::Rollback,
                'release_name' => $name,
                'started_at' => now(),
                'finished_at' => now(),
                'duration_seconds' => 0,
            ]);
        } finally {
            $lock->release();
        }
    }

    /** Builds a crashed worker left behind must not block the pipeline forever. */
    private function failStaleBuilds(): void
    {
        $timeout = (int) config('portfolio.publishing.build_timeout');

        SiteBuild::query()
            ->where('status', BuildStatus::Running->value)
            ->where('started_at', '<', now()->subSeconds($timeout + 300))
            ->update([
                'status' => BuildStatus::Failed->value,
                'finished_at' => now(),
                'error_excerpt' => 'The build stopped unexpectedly. The queue worker may have been restarted.',
            ]);

        SiteBuild::query()
            ->where('status', BuildStatus::Queued->value)
            ->where('created_at', '<', now()->subMinutes(30))
            ->update([
                'status' => BuildStatus::Failed->value,
                'finished_at' => now(),
                'error_excerpt' => 'The build never started. Check that the queue worker is running.',
            ]);
    }

    private function secondsSince(\Illuminate\Support\Carbon $started): int
    {
        return (int) round($started->diffInSeconds(now(), true));
    }

    /** A short, readable reason with terminal colour codes removed. */
    private function excerpt(string $message, string $output): string
    {
        $text = trim($message."\n".$output);
        $text = (string) preg_replace('/\e\[[0-9;]*[A-Za-z]/', '', $text);
        $tail = mb_substr($text, -900);

        return mb_substr($tail, 0, 990);
    }

    private function notifyFailure(SiteBuild $build): void
    {
        $to = SiteSetting::current()->contact_notification_email;

        if (blank($to)) {
            return;
        }

        try {
            Notification::route('mail', $to)->notify(new SiteBuildFailed($build));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
