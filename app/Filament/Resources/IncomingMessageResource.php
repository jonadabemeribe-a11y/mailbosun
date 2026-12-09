<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\NotInLite;
use App\Filament\Resources\IncomingMessageResource\Pages;
use App\Filament\Support\GuardButtons;
use App\Filament\Support\SearchesFromTheTopBar;
use App\Guard\Company;
use App\Guard\Countries;
use App\Guard\Settings;
use App\Models\IncomingMessage;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Every email that arrived from outside or was refused at the door, live, with buttons to block senders. */
class IncomingMessageResource extends Resource
{
    use NotInLite;
    use SearchesFromTheTopBar;

    protected static ?string $model = IncomingMessage::class;

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationGroup = 'Monitor';

    protected static ?string $navigationLabel = 'Incoming mail';

    protected static ?string $modelLabel = 'incoming email';

    protected static ?int $navigationSort = 3;

    private const SHARED_DOMAINS = ['gmail.com', 'yahoo.com', 'outlook.com', 'hotmail.com', 'live.com', 'aol.com', 'icloud.com', 'proton.me', 'protonmail.com'];

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('received_at', 'desc')
            ->poll('15s')
            ->columns([
                Tables\Columns\TextColumn::make('status')->label('What happened')->badge()
                    ->formatStateUsing(fn (string $state) => IncomingMessage::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['inbox' => 'success', 'spam' => 'warning', 'rejected' => 'danger', 'delayed' => 'gray'][$state] ?? 'gray')
                    ->description(fn (IncomingMessage $record) => self::shortReason($record->reason))->wrap(),
                Tables\Columns\TextColumn::make('from_address')->label('From')->searchable(['from_address', 'from_domain', 'ip'])->placeholder('(no sender)')
                    ->description(fn (IncomingMessage $record) => $record->host ?? $record->ip),
                Tables\Columns\TextColumn::make('country')->formatStateUsing(fn (?string $state) => Countries::name($state))->badge()
                    ->color(fn (?string $state) => in_array($state, (array) app(Settings::class)->get('home_countries'), true) ? 'success' : 'gray')
                    ->description(fn (IncomingMessage $record) => $record->city),
                Tables\Columns\TextColumn::make('city')->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('subject')->visibleFrom('md')->limit(60)->wrap()->searchable()->placeholder('-'),
                Tables\Columns\TextColumn::make('to')->visibleFrom('md')->limit(40)->placeholder('-')->toggleable(),
                Tables\Columns\TextColumn::make('spam_score')->visibleFrom('md')->label('Spam score')->numeric(1)->sortable()->placeholder('-')
                    ->color(fn (?float $state) => $state !== null && $state >= 4 ? 'danger' : null),
                Tables\Columns\TextColumn::make('received_at')->label('When')->since()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('What happened')->options(IncomingMessage::STATUSES),
                Tables\Filters\SelectFilter::make('country')
                    ->options(fn () => IncomingMessage::query()->whereNotNull('country')->distinct()->orderBy('country')->pluck('country')->mapWithKeys(fn ($c) => [$c => Countries::name($c)])->sort()->all()),
                Tables\Filters\Filter::make('today')->label('Last 24 hours')->query(fn (Builder $query) => $query->where('received_at', '>=', now()->subDay())),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('block_address')->label('Block this sender')->icon('heroicon-o-no-symbol')->color('danger')
                        ->visible(fn (IncomingMessage $record) => (bool) $record->from_address)
                        ->requiresConfirmation()->modalDescription(fn (IncomingMessage $record) => "Future mail from {$record->from_address} goes to Spam for everyone.")
                        ->action(fn (IncomingMessage $record) => GuardButtons::queue('block_sender', null, ['sender' => $record->from_address])),
                    Tables\Actions\Action::make('block_domain')->label('Block the whole domain')->icon('heroicon-o-no-symbol')->color('danger')
                        ->visible(fn (IncomingMessage $record) => $record->from_domain && ! in_array($record->from_domain, self::SHARED_DOMAINS, true) && ! str_ends_with($record->from_domain, Company::domain()))
                        ->requiresConfirmation()->modalDescription(fn (IncomingMessage $record) => "Future mail from anyone @{$record->from_domain} goes to Spam for everyone.")
                        ->action(fn (IncomingMessage $record) => GuardButtons::queue('block_sender', null, ['sender' => '*@'.$record->from_domain])),
                    GuardButtons::blockIp(fn (IncomingMessage $record) => $record->ip),
                ]),
            ]);
    }

    /** The server's reason in a few plain words, short enough for a phone screen. */
    public static function shortReason(?string $reason): ?string
    {
        if ($reason === null || $reason === '') {
            return null;
        }

        return match (true) {
            str_contains($reason, 'greylisting') => 'First-time sender: asked to retry',
            str_contains($reason, 'claims to be from') => 'Fake of our own domain',
            str_contains($reason, 'Invalid HELO') => 'Bad server greeting',
            str_contains($reason, 'No Such User') => 'No such address here',
            str_contains($reason, 'RBL') || str_contains($reason, 'spamcop') => 'Known spam server (blocklist)',
            str_contains($reason, 'ratelimit') => 'Too many connections',
            str_contains($reason, 'executable content') => 'Dangerous attachment',
            default => mb_strimwidth($reason, 0, 48, '…'),
        };
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['from_address', 'from_domain', 'subject', 'ip', 'to'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return (string) ($record->subject ?: '(no subject)');
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['From' => $record->from_address ?: $record->ip, 'To' => $record->to ?: '-', 'Result' => ucfirst((string) $record->status), 'When' => static::localTime($record->received_at)];
    }

    protected static function listSearchFor(Model $record): string
    {
        return (string) ($record->from_address ?: (string) $record->ip);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListIncomingMessages::route('/')];
    }
}
