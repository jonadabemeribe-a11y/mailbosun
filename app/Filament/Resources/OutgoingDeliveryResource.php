<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\NotInLite;
use App\Filament\Resources\OutgoingDeliveryResource\Pages;
use App\Filament\Support\SearchesFromTheTopBar;
use App\Guard\Countries;
use App\Models\OutgoingDelivery;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Where the company's email went: each outside address, the mail server that received it, where that server is, and whether it took the email. */
class OutgoingDeliveryResource extends Resource
{
    use NotInLite;
    use SearchesFromTheTopBar;

    protected static ?string $model = OutgoingDelivery::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-up-right';

    protected static ?string $navigationGroup = 'Monitor';

    protected static ?string $navigationLabel = 'Deliveries';

    protected static ?string $modelLabel = 'delivery';

    protected static ?string $pluralModelLabel = 'deliveries';

    protected static ?int $navigationSort = 5;

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['outgoing', 'bounces', 'bounced', 'delivery', 'where mail went', 'forwarded'];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('delivered_at', 'desc')
            ->poll('15s')
            ->columns([
                Tables\Columns\TextColumn::make('recipient')->label('To')->searchable(['recipient', 'sender', 'forwarded_for', 'subject'])
                    ->description(fn (OutgoingDelivery $record) => $record->forwarded_for ? "forwarded from {$record->forwarded_for}" : 'from '.$record->sender),
                Tables\Columns\TextColumn::make('subject')->visibleFrom('md')->limit(60)->wrap()->placeholder('-'),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => OutgoingDelivery::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['sent' => 'success', 'retrying' => 'warning', 'bounced' => 'danger'][$state] ?? 'gray')
                    ->description(fn (OutgoingDelivery $record) => $record->status === 'sent' ? null : $record->reason),
                Tables\Columns\TextColumn::make('city')->visibleFrom('md')->label('Their server')
                    ->state(fn (OutgoingDelivery $record) => trim(($record->city ? $record->city.', ' : '').Countries::name($record->country)) ?: null)
                    ->description(fn (OutgoingDelivery $record) => $record->host)->placeholder('-'),
                Tables\Columns\TextColumn::make('delivered_at')->label('When')->since()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(OutgoingDelivery::STATUSES),
                Tables\Filters\Filter::make('today')->label('Last 24 hours')->query(fn (Builder $query) => $query->where('delivered_at', '>=', now()->subDay())),
                Tables\Filters\Filter::make('forwarded')->label('Forwarded mail only')->query(fn (Builder $query) => $query->whereNotNull('forwarded_for')),
                Tables\Filters\SelectFilter::make('mailbox')->relationship('mailbox', 'email')->searchable()->preload()->label('Account'),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['recipient', 'sender', 'forwarded_for', 'subject'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->recipient;
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['From' => (string) ($record->forwarded_for ?? $record->sender), 'Result' => OutgoingDelivery::STATUSES[$record->status] ?? $record->status, 'When' => static::localTime($record->delivered_at)];
    }

    protected static function listSearchFor(Model $record): string
    {
        return $record->recipient;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListOutgoingDeliveries::route('/')];
    }
}
