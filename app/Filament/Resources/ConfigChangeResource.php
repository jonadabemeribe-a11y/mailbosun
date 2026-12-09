<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ConfigChangeResource\Pages;
use App\Filament\Support\SearchesFromTheTopBar;
use App\Models\ConfigChange;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Every change to accounts: added or removed accounts, password changes, forwarders, filters, webmail identities. */
class ConfigChangeResource extends Resource
{
    use SearchesFromTheTopBar;

    protected static ?string $model = ConfigChange::class;

    protected static ?string $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $navigationGroup = 'Accounts';

    protected static ?string $navigationLabel = 'Changes';

    protected static ?int $navigationSort = 5;

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['password changed', 'new account', 'filters', 'changes'];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('detected_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('kind')->label('What')->badge()->formatStateUsing(fn (string $state) => ConfigChange::KINDS[$state] ?? $state),
                Tables\Columns\TextColumn::make('subject')->label('Account')->searchable(),
                Tables\Columns\TextColumn::make('before')->visibleFrom('md')->limit(60)->wrap()->placeholder('-'),
                Tables\Columns\TextColumn::make('after')->label('Now')->limit(60)->wrap()->placeholder('-'),
                Tables\Columns\TextColumn::make('detected_at')->label('When')->since()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('kind')->label('What')->options(ConfigChange::KINDS),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['subject', 'after'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return (string) ($record->subject);
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Change' => str_replace('_', ' ', ucfirst($record->kind)), 'When' => static::localTime($record->detected_at)];
    }

    protected static function listSearchFor(Model $record): string
    {
        return (string) ($record->subject);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListConfigChanges::route('/')];
    }
}
