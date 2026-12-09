<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AlertMuteResource\Pages;
use App\Filament\Support\SearchesFromTheTopBar;
use App\Models\Alert;
use App\Models\AlertMute;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The "don't alert me about this again" rules: what each silences, until when, how often it has, and Unmute. */
class AlertMuteResource extends Resource
{
    use SearchesFromTheTopBar;

    protected static ?string $model = AlertMute::class;

    protected static ?string $navigationIcon = 'heroicon-o-bell-slash';

    protected static ?string $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Muted alerts';

    protected static ?string $modelLabel = 'mute rule';

    protected static ?int $navigationSort = 7;

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['mute', 'unmute', 'silence', 'snooze', 'stop alerts'];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Nothing is muted')
            ->emptyStateDescription('On the Alerts list, press Mute on an alert you do not want to hear about again.')
            ->columns([
                Tables\Columns\TextColumn::make('type')->label('Silences')->searchable(['type', 'ip', 'reason'])
                    ->formatStateUsing(fn (AlertMute $record) => $record->describe())
                    ->description(fn (AlertMute $record) => $record->reason),
                Tables\Columns\TextColumn::make('until')->label('Until')->dateTime('j M Y, g:i a')->placeholder('Until unmuted')
                    ->color(fn (AlertMute $record) => $record->until?->isPast() ? 'gray' : null)
                    ->description(fn (AlertMute $record) => $record->until?->isPast() ? 'Ended' : null),
                Tables\Columns\TextColumn::make('hits')->label('Alerts silenced')->numeric()
                    ->description(fn (AlertMute $record) => $record->last_hit_at ? 'last '.$record->last_hit_at->diffForHumans() : null),
                Tables\Columns\TextColumn::make('creator.name')->visibleFrom('md')->label('By')->placeholder('-')
                    ->description(fn (AlertMute $record) => $record->created_at->timezone(config('guard.timezone'))->format('j M Y')),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('active')->label('In force')->default(true)
                    ->queries(true: fn (Builder $q) => $q->active(), false: fn (Builder $q) => $q->whereNotNull('until')->where('until', '<=', now())),
            ])
            ->actions([
                Tables\Actions\Action::make('unmute')->label('Unmute')->icon('heroicon-o-bell')->color('warning')
                    ->requiresConfirmation()->modalDescription(fn (AlertMute $record) => 'From now on you are alerted again about: '.$record->describe().'.')
                    ->action(function (AlertMute $record) {
                        $what = $record->describe();
                        $record->delete();
                        Notification::make()->title('Unmuted: '.$what)->success()->send();
                    }),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['mailbox', 'creator']);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['type', 'ip', 'reason'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return 'Muted: '.$record->describe();
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Until' => $record->until ? static::localTime($record->until) : 'Unmuted by hand'];
    }

    protected static function listSearchFor(Model $record): string
    {
        return $record->type;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAlertMutes::route('/')];
    }
}
