<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\NotInLite;
use App\Filament\Resources\SentMessageResource\Pages;
use App\Filament\Support\GuardButtons;
use App\Filament\Support\SearchesFromTheTopBar;
use App\Guard\Countries;
use App\Models\SentMessage;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Every email staff accounts sent, live: who, to how many outside people, and from where. */
class SentMessageResource extends Resource
{
    use NotInLite;
    use SearchesFromTheTopBar;

    protected static ?string $model = SentMessage::class;

    protected static ?string $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $navigationGroup = 'Monitor';

    protected static ?string $navigationLabel = 'Sent mail';

    protected static ?string $modelLabel = 'sent email';

    protected static ?int $navigationSort = 4;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sent_at', 'desc')
            ->poll('15s')
            ->columns([
                Tables\Columns\TextColumn::make('email')->label('Sent by')->searchable(['email', 'ip']),
                Tables\Columns\TextColumn::make('subject')->limit(70)->wrap()->searchable()->placeholder('-'),
                Tables\Columns\TextColumn::make('recipients')->visibleFrom('md')->label('To')->description(fn (SentMessage $record) => $record->external_recipients.' outside'),
                Tables\Columns\TextColumn::make('via')->visibleFrom('md')->label('Using')->badge(),
                Tables\Columns\TextColumn::make('country')->visibleFrom('md')->label('From')->formatStateUsing(fn (?string $state) => Countries::name($state))
                    ->description(fn (SentMessage $record) => $record->ip),
                Tables\Columns\TextColumn::make('sent_at')->label('When')->since()->sortable(),
            ])
            ->filters([
                Tables\Filters\Filter::make('today')->label('Last 24 hours')->query(fn (Builder $query) => $query->where('sent_at', '>=', now()->subDay())),
                Tables\Filters\Filter::make('outside')->label('Sent outside the company')->query(fn (Builder $query) => $query->where('external_recipients', '>', 0)),
                Tables\Filters\SelectFilter::make('mailbox')->relationship('mailbox', 'email')->searchable()->preload()->label('Account'),
            ])
            ->actions([
                GuardButtons::lock(fn (SentMessage $record) => $record->mailbox),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['email', 'subject', 'ip'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return (string) ($record->subject ?: '(no subject)');
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Sent by' => $record->email, 'When' => static::localTime($record->sent_at)];
    }

    protected static function listSearchFor(Model $record): string
    {
        return (string) ($record->subject ?: $record->email);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSentMessages::route('/')];
    }
}
