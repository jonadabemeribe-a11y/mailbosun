<?php

namespace App\Filament\Resources;

use App\Filament\Resources\GuardActionResource\Pages;
use App\Filament\Support\SearchesFromTheTopBar;
use App\Models\GuardAction;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A record of every action: who asked for it (or MailBosun itself), and what happened on the server. */
class GuardActionResource extends Resource
{
    use SearchesFromTheTopBar;

    protected static ?string $model = GuardAction::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Activity';

    protected static ?int $navigationSort = 6;

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['history', 'what was done', 'actions'];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->poll('5s')
            ->columns([
                Tables\Columns\TextColumn::make('type')->label('Action')->formatStateUsing(fn (string $state) => GuardAction::TYPES[$state] ?? $state),
                Tables\Columns\TextColumn::make('target')->label('On')
                    ->state(fn (GuardAction $record) => self::target($record))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $inner) => $inner
                        ->where('payload', 'like', "%{$search}%")->orWhere('reason', 'like', "%{$search}%")
                        ->orWhereHas('mailbox', fn (Builder $mailbox) => $mailbox->where('email', 'like', "%{$search}%")))),
                Tables\Columns\TextColumn::make('requester.name')->visibleFrom('md')->label('By')->placeholder('MailBosun'),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn (string $state) => ['done' => 'success', 'failed' => 'danger', 'pending' => 'warning', 'running' => 'info'][$state] ?? 'gray')
                    ->description(fn (GuardAction $record) => $record->result),
                Tables\Columns\TextColumn::make('created_at')->label('Asked')->since()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['pending' => 'Waiting', 'running' => 'Running', 'done' => 'Done', 'failed' => 'Failed']),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function target(GuardAction $record): string
    {
        return $record->mailbox?->email ?? ($record->payload['ip'] ?? $record->payload['sender'] ?? $record->payload['address'] ?? '-');
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['reason', 'payload', 'mailbox.email'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return (GuardAction::TYPES[$record->type] ?? $record->type).': '.self::target($record);
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Status' => ucfirst($record->status), 'When' => static::localTime($record->created_at)];
    }

    protected static function listSearchFor(Model $record): string
    {
        return self::target($record);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListGuardActions::route('/')];
    }
}
