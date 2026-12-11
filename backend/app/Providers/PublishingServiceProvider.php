<?php

namespace App\Providers;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Certification;
use App\Models\Education;
use App\Models\Experience;
use App\Models\ExperienceHighlight;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\ProjectFeature;
use App\Models\ProjectImage;
use App\Models\ProjectLink;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\SiteSetting;
use App\Models\Skill;
use App\Models\SkillCategory;
use App\Models\SocialLink;
use App\Models\Tag;
use App\Models\Technology;
use App\Services\Publishing\ProcessSiteBuildRunner;
use App\Services\Publishing\ReleaseManager;
use App\Services\Publishing\SiteBuildRunner;
use App\Services\Publishing\SitePublisher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class PublishingServiceProvider extends ServiceProvider
{
    /** Every model whose changes can alter the public website. */
    private const WATCHED = [
        Project::class, ProjectImage::class, ProjectFeature::class, ProjectLink::class, ProjectCategory::class,
        Technology::class, Service::class, ServiceItem::class, Experience::class, ExperienceHighlight::class,
        Education::class, Certification::class, SkillCategory::class, Skill::class, SocialLink::class,
        SiteSetting::class, Article::class, ArticleCategory::class, Tag::class, Media::class,
    ];

    public function register(): void
    {
        $this->app->bind(SiteBuildRunner::class, ProcessSiteBuildRunner::class);
        $this->app->singleton(ReleaseManager::class);
        $this->app->bind(SitePublisher::class);
    }

    public function boot(): void
    {
        $notify = fn (Model $model) => $this->app->make(SitePublisher::class)->contentChanged($model);

        foreach (self::WATCHED as $model) {
            $model::saved($notify);
            $model::deleted($notify);

            if (method_exists($model, 'restored')) {
                $model::restored($notify);
            }
        }
    }
}
