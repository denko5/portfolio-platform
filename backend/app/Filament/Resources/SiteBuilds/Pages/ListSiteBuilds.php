<?php

namespace App\Filament\Resources\SiteBuilds\Pages;

use App\Enums\BuildTrigger;
use App\Filament\Resources\SiteBuilds\SiteBuildResource;
use App\Services\Publishing\SitePublisher;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListSiteBuilds extends ListRecords
{
    protected static string $resource = SiteBuildResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('publishNow')
                ->label('Publish site now')
                ->icon('heroicon-o-rocket-launch')
                ->requiresConfirmation()
                ->modalHeading('Publish the website now?')
                ->modalDescription('The public website is rebuilt from everything that is currently published. If the build fails, the current version stays live.')
                ->action(function (): void {
                    app(SitePublisher::class)->request(BuildTrigger::Manual);

                    Notification::make()
                        ->title('Rebuild queued')
                        ->body('It starts as soon as the queue worker picks it up. Reload this list to follow its progress.')
                        ->success()
                        ->send();
                }),
        ];
    }
}
