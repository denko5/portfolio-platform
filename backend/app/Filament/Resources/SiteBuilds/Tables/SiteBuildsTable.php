<?php

namespace App\Filament\Resources\SiteBuilds\Tables;

use App\Enums\BuildStatus;
use App\Models\SiteBuild;
use App\Services\Publishing\ReleaseManager;
use App\Services\Publishing\SitePublisher;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Throwable;

class SiteBuildsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->poll('10s')
            ->columns([
                TextColumn::make('created_at')->label('Requested')->dateTime()->sortable(),
                TextColumn::make('trigger')->badge(),
                TextColumn::make('status')->badge(),
                IconColumn::make('live')
                    ->label('Live now')
                    ->boolean()
                    ->state(fn (SiteBuild $record): bool => filled($record->release_name)
                        && app(ReleaseManager::class)->currentName() === $record->release_name
                        && in_array($record->status, [BuildStatus::Succeeded, BuildStatus::RolledBack], true)),
                TextColumn::make('release_name')->label('Version')->placeholder('None')->toggleable(),
                TextColumn::make('duration_seconds')->label('Took')->formatStateUsing(fn ($state): string => $state === null ? '' : $state.' s'),
                TextColumn::make('error_excerpt')->label('Problem')->limit(70)->tooltip(fn (SiteBuild $record): ?string => $record->error_excerpt)->wrap(),
            ])
            ->filters([
                SelectFilter::make('status')->options(BuildStatus::class),
            ])
            ->recordActions([
                Action::make('rollback')
                    ->label('Go back to this version')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Go back to this version?')
                    ->modalDescription('The public website switches to this earlier version straight away. Nothing is deleted, and you can switch forward again.')
                    ->visible(function (SiteBuild $record): bool {
                        $releases = app(ReleaseManager::class);

                        return in_array($record->status, [BuildStatus::Succeeded, BuildStatus::RolledBack], true)
                            && filled($record->release_name)
                            && $releases->exists($record->release_name)
                            && $releases->currentName() !== $record->release_name;
                    })
                    ->action(function (SiteBuild $record): void {
                        try {
                            app(SitePublisher::class)->rollbackTo($record);

                            Notification::make()->title('The website is now serving the earlier version')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title('Could not go back')->body($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }
}
