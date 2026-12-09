<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ForwarderResource\Pages;
use App\Filament\Support\GuardButtons;
use App\Filament\Support\SearchesFromTheTopBar;
use App\Models\Forwarder;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Every forwarder and auto-reply on the company's email, with outside forwarding marked. Kept in line with the server every few minutes. */
class ForwarderResource extends Resource
{
    use SearchesFromTheTopBar;

    protected static ?string $model = Forwarder::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-uturn-right';

    protected static ?string $navigationGroup = 'Accounts';

    protected static ?string $navigationLabel = 'Forwarders';

    protected static ?int $navigationSort = 3;

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['forwarding', 'auto reply', 'redirect'];
    }

    public static function getNavigationBadge(): ?string
    {
        $outside = Forwarder::query()->where('outside', true)->count();

        return $outside ? (string) $outside : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('address')
            ->columns([
                Tables\Columns\TextColumn::make('address')->label('Mail to')->searchable(),
                Tables\Columns\TextColumn::make('kind')->label('What happens')->badge()->formatStateUsing(fn (string $state) => Forwarder::KINDS[$state] ?? $state)
                    ->color(fn (Forwarder $record) => $record->outside ? 'danger' : ($record->kind === 'forward' ? 'info' : 'gray')),
                Tables\Columns\TextColumn::make('target')->label('Goes to')->searchable()->wrap()
                    ->formatStateUsing(fn (Forwarder $record) => $record->kind === 'autoreply' ? 'Automatic reply to the sender' : ($record->kind === 'program' ? 'A program on the server' : $record->target))
                    ->description(fn (Forwarder $record) => $record->outside ? 'OUTSIDE the company' : null),
                Tables\Columns\TextColumn::make('first_seen_at')->label('Seen since')->since()->visibleFrom('md'),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('outside')->label('Outside the company'),
                Tables\Filters\SelectFilter::make('kind')->label('What happens')->options(Forwarder::KINDS),
            ])
            ->actions([
                Tables\Actions\Action::make('remove')->label('Remove')->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn (Forwarder $record) => $record->kind === 'forward')
                    ->requiresConfirmation()
                    ->modalDescription(fn (Forwarder $record) => "Mail to {$record->address} will no longer be copied to {$record->target}.")
                    ->action(fn (Forwarder $record) => GuardButtons::queue('remove_forwarder', $record->mailbox, ['address' => $record->address, 'target' => $record->target])),
            ])
            ->emptyStateHeading('No forwarders')
            ->emptyStateDescription('No address on the company\'s email copies its mail anywhere.');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['address', 'target'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return (string) ($record->address);
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Goes to' => (string) $record->target];
    }

    protected static function listSearchFor(Model $record): string
    {
        return (string) ($record->address);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListForwarders::route('/')];
    }
}
