<?php

namespace App\Filament\Resources;

use App\Filament\Resources\WatchedDomainResource\Pages;
use App\Filament\Support\SearchesFromTheTopBar;
use App\Models\ConfigChange;
use App\Models\WatchedDomain;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Every email domain on the server and whether MailBosun watches it. Only admins switch watching on or off. */
class WatchedDomainResource extends Resource
{
    use SearchesFromTheTopBar;

    protected static ?string $model = WatchedDomain::class;

    protected static ?string $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?string $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Domains';

    protected static ?string $modelLabel = 'domain';

    protected static ?int $navigationSort = 7;

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['companies', 'cpanel accounts', 'watch', 'websites', 'sister companies'];
    }

    public static function getNavigationBadge(): ?string
    {
        $new = WatchedDomain::query()->present()->where('watched', false)->where('mail_here', true)->where('first_seen_at', '>=', now()->subDays(7))->count();

        return $new ? (string) $new : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->whereNull('removed_at'))
            ->defaultSort('domain')
            ->columns([
                Tables\Columns\TextColumn::make('domain')->searchable()->weight('bold'),
                Tables\Columns\TextColumn::make('cpanel_user')->label('cPanel account')->searchable(),
                Tables\Columns\TextColumn::make('kind')->badge()->color('gray')->formatStateUsing(fn (string $state) => WatchedDomain::KINDS[$state] ?? $state)->visibleFrom('md'),
                Tables\Columns\TextColumn::make('watched')->label('MailBosun')->badge()
                    ->state(fn (WatchedDomain $record) => match (true) {
                        ! $record->mail_here => 'Mail goes elsewhere',
                        $record->watched => 'Watched',
                        default => 'Not watched',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'Watched' => 'success',
                        'Mail goes elsewhere' => 'gray',
                        default => 'warning',
                    })
                    ->tooltip(fn (WatchedDomain $record) => $record->mail_here ? null : 'Its email is handled by another server (Google, Microsoft...), so there is nothing here to watch.'),
                Tables\Columns\TextColumn::make('mailboxes')->label('Email accounts')->state(fn (WatchedDomain $record) => $record->watched ? $record->mailboxCount() : '–'),
                Tables\Columns\TextColumn::make('first_seen_at')->label('On the server since')->since()->visibleFrom('md'),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('watched')->label('Watched'),
                Tables\Filters\SelectFilter::make('cpanel_user')->label('cPanel account')
                    ->options(fn () => WatchedDomain::query()->present()->distinct()->orderBy('cpanel_user')->pluck('cpanel_user', 'cpanel_user')->all()),
            ])
            ->actions([
                Tables\Actions\Action::make('watch')->label('Watch')->icon('heroicon-o-eye')->color('success')
                    ->visible(fn (WatchedDomain $record) => ! $record->watched && $record->mail_here && auth()->user()?->isAdmin())
                    ->requiresConfirmation()
                    ->modalHeading(fn (WatchedDomain $record) => "Watch {$record->domain}?")
                    ->modalDescription('From the next check (within 5 minutes) MailBosun learns its email accounts, then watches their logins, sending, forwarders and phishing like the others. It also applies the spam score line and sender rules to the cPanel account. Automatic locking and blocking apply to it too.')
                    ->action(fn (WatchedDomain $record) => self::setWatched($record, true)),
                Tables\Actions\Action::make('unwatch')->label('Stop watching')->icon('heroicon-o-eye-slash')->color('gray')
                    ->visible(fn (WatchedDomain $record) => $record->watched && auth()->user()?->isAdmin())
                    ->requiresConfirmation()
                    ->modalHeading(fn (WatchedDomain $record) => "Stop watching {$record->domain}?")
                    ->modalDescription('Its logins and mail are no longer checked and its accounts can no longer be locked from here. What was recorded so far is kept.')
                    ->action(fn (WatchedDomain $record) => self::setWatched($record, false)),
            ])
            ->emptyStateHeading('No domains listed yet')
            ->emptyStateDescription('The watcher lists the server\'s domains within an hour of starting.');
    }

    private static function setWatched(WatchedDomain $record, bool $on): void
    {
        $record->forceFill(['watched' => $on])->save();
        ConfigChange::create(['kind' => 'domain_watched', 'subject' => $record->domain, 'before' => $on ? 'not watched' : 'watched', 'after' => ($on ? 'watched' : 'not watched').' by '.auth()->user()?->name, 'detected_at' => now()]);
        Notification::make()->title($on ? "Watching {$record->domain}" : "Stopped watching {$record->domain}")
            ->body($on ? 'Its email accounts appear under Accounts within 5 minutes.' : null)->success()->send();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['domain', 'cpanel_user'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return (string) $record->domain;
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['cPanel account' => (string) $record->cpanel_user, 'MailBosun' => $record->watched ? 'Watched' : 'Not watched'];
    }

    protected static function listSearchFor(Model $record): string
    {
        return (string) $record->domain;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListWatchedDomains::route('/')];
    }
}
