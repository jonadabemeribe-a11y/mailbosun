<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\NotInLite;
use App\Filament\Resources\LoginEventResource\Pages;
use App\Filament\Support\GuardButtons;
use App\Filament\Support\SearchesFromTheTopBar;
use App\Guard\Settings;
use App\Models\LoginEvent;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Every login and failed attempt, live. */
class LoginEventResource extends Resource
{
    use NotInLite;
    use SearchesFromTheTopBar;

    protected static ?string $model = LoginEvent::class;

    protected static ?string $navigationIcon = 'heroicon-o-finger-print';

    protected static ?string $navigationGroup = 'Monitor';

    protected static ?string $navigationLabel = 'Logins';

    protected static ?int $navigationSort = 3;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_seen_at', 'desc')
            ->poll('10s')
            ->columns([
                Tables\Columns\IconColumn::make('success')->label('')->boolean()
                    ->trueIcon('heroicon-o-check-circle')->falseIcon('heroicon-o-x-circle')->tooltip(fn (LoginEvent $record) => $record->success ? 'Logged in' : 'Wrong password'),
                Tables\Columns\TextColumn::make('email')->label('Account')->searchable(['email', 'ip']),
                Tables\Columns\TextColumn::make('where')->label('From')
                    ->state(fn (LoginEvent $record) => $record->network ? ucfirst($record->network).' (fetching mail for them)' : match ($record->country) {
                        'LOCAL' => 'This server (webmail)',
                        null => 'Unknown',
                        default => $record->country,
                    })
                    ->badge()->color(fn (LoginEvent $record) => $record->network || in_array($record->country, [...(array) app(Settings::class)->get('home_countries'), 'LOCAL'], true) ? 'success' : 'warning')
                    ->description(fn (LoginEvent $record) => $record->ip),
                Tables\Columns\TextColumn::make('service')->visibleFrom('md')->label('Using')->formatStateUsing(fn (string $state) => LoginEvent::SERVICES[$state] ?? $state),
                Tables\Columns\TextColumn::make('attempts')->visibleFrom('md')->label('Times')->numeric(),
                Tables\Columns\TextColumn::make('last_seen_at')->label('Last')->since()->sortable()
                    ->tooltip(fn (LoginEvent $record) => $record->first_seen_at->timezone(config('guard.timezone'))->format('j M g:i a').' to '.$record->last_seen_at->timezone(config('guard.timezone'))->format('j M g:i a')),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('success')->label('Result')->trueLabel('Logged in')->falseLabel('Wrong password'),
                Tables\Filters\Filter::make('abroad')->label('Outside the home countries (not mail services)')
                    ->query(fn (Builder $query) => static::abroad($query)),
                Tables\Filters\SelectFilter::make('country')->options(fn () => LoginEvent::query()->whereNotNull('country')->distinct()->orderBy('country')->pluck('country', 'country')->all()),
                Tables\Filters\SelectFilter::make('service')->label('Using')->options(LoginEvent::SERVICES),
                Tables\Filters\Filter::make('today')->label('Last 24 hours')->query(fn (Builder $query) => $query->where('last_seen_at', '>=', now()->subDay())),
            ])
            ->actions([
                GuardButtons::blockIp(fn (LoginEvent $record) => $record->success ? null : $record->ip),
                GuardButtons::lock(fn (LoginEvent $record) => $record->success ? $record->mailbox : null),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['email', 'ip'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return (string) ($record->email.($record->success ? ' logged in' : ' wrong password'));
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['From' => trim($record->ip.' '.($record->country ?? '')), 'When' => static::localTime($record->last_seen_at)];
    }

    protected static function listSearchFor(Model $record): string
    {
        return (string) ($record->ip);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListLoginEvents::route('/')];
    }

    /** People logging in from outside the home countries set in Settings (Outlook/Gmail fetching mail does not count). */
    public static function abroad(Builder $query): Builder
    {
        $home = array_map('strtoupper', (array) app(Settings::class)->get('home_countries'));

        return $query->whereNull('network')->whereNotIn('country', [...$home, 'LOCAL']);
    }
}
