<?php

namespace App\Filament\Resources\SiteBuilds;

use App\Filament\Resources\SiteBuilds\Pages\ListSiteBuilds;
use App\Filament\Resources\SiteBuilds\Tables\SiteBuildsTable;
use App\Models\SiteBuild;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** The history of website builds, with the controls to publish now and to roll back. */
class SiteBuildResource extends Resource
{
    protected static ?string $model = SiteBuild::class;

    protected static ?string $slug = 'site-builds';

    protected static ?string $navigationLabel = 'Site publishing';

    protected static ?string $modelLabel = 'site build';

    protected static ?string $pluralModelLabel = 'Site builds';

    protected static ?int $navigationSort = 95;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    /** Builds are created by the system. They are never edited or deleted by hand. */
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return SiteBuildsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSiteBuilds::route('/'),
        ];
    }
}
