<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\NotInLite;
use App\Filament\Resources\BlockedIpResource\Pages;
use App\Filament\Support\GuardButtons;
use App\Filament\Support\SearchesFromTheTopBar;
use App\Guard\Countries;
use App\Models\BlockedIp;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Every address blocked at the firewall: why, for how long, and a button to unblock. */
class BlockedIpResource extends Resource
{
    use NotInLite;
    use SearchesFromTheTopBar;

    protected static ?string $model = BlockedIp::class;

    protected static ?string $navigationIcon = 'heroicon-o-no-symbol';

    protected static ?string $navigationGroup = 'Threats';

    protected static ?string $navigationLabel = 'Blocked addresses';

    protected static ?string $modelLabel = 'blocked address';

    protected static ?int $navigationSort = 3;

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['firewall', 'block ip', 'unblock', 'attackers'];
    }

    public static function getNavigationBadge(): ?string
    {
        $active = BlockedIp::query()->active()->count();

        return $active ? (string) $active : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('blocked_at', 'desc')
            ->poll('30s')
            ->columns([
                Tables\Columns\TextColumn::make('ip')->label('Address')->searchable()->copyable()
                    ->description(fn (BlockedIp $record) => Countries::name($record->country)),
                Tables\Columns\TextColumn::make('reason')->wrap()->limit(90),
                Tables\Columns\TextColumn::make('level')->label('For')->badge()
                    ->formatStateUsing(fn (BlockedIp $record) => $record->expires_at === null ? 'Permanent' : ($record->level === 1 ? '24 hours' : '7 days'))
                    ->color(fn (BlockedIp $record) => $record->expires_at === null ? 'danger' : 'warning'),
                Tables\Columns\TextColumn::make('source')->label('By')->formatStateUsing(fn (string $state) => ['auto' => 'MailBosun', 'agent' => 'AI agent'][$state] ?? 'Hand')->visibleFrom('md'),
                Tables\Columns\TextColumn::make('blocked_at')->label('Blocked')->since()->sortable(),
                Tables\Columns\TextColumn::make('status')->state(fn (BlockedIp $record) => $record->unblocked_at ? 'Lifted' : ($record->expires_at ? 'Until '.$record->expires_at->timezone(config('guard.timezone'))->format('j M H:i') : 'Blocked'))
                    ->badge()->color(fn (BlockedIp $record) => $record->unblocked_at ? 'gray' : 'danger')->visibleFrom('md'),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('active')->label('Status')->trueLabel('Blocked now')->falseLabel('Lifted')->default(true)
                    ->queries(true: fn (Builder $q) => $q->whereNull('unblocked_at'), false: fn (Builder $q) => $q->whereNotNull('unblocked_at')),
                Tables\Filters\SelectFilter::make('source')->label('By')->options(['auto' => 'MailBosun', 'agent' => 'AI agent', 'manual' => 'Hand']),
            ])
            ->actions([
                Tables\Actions\Action::make('unblock')->label('Unblock')->icon('heroicon-o-lock-open')->color('success')
                    ->visible(fn (BlockedIp $record) => $record->unblocked_at === null)
                    ->requiresConfirmation()
                    ->action(fn (BlockedIp $record) => GuardButtons::queue('unblock_ip', null, ['ip' => $record->ip])),
            ])
            ->headerActions([
                Tables\Actions\Action::make('block')->label('Block an address')->icon('heroicon-o-no-symbol')->color('danger')
                    ->form([
                        TextInput::make('ip')->label('IP address')->required()->ip(),
                        TextInput::make('reason')->label('Why')->maxLength(200)->placeholder('e.g. sending scams'),
                    ])
                    ->modalDescription('Blocked at the server firewall for good (until you unblock it): email, webmail and websites. Addresses staff logged in from in the last 30 days are refused.')
                    ->action(fn (array $data) => GuardButtons::queue('block_ip', null, ['ip' => $data['ip']], $data['reason'] ?: 'Blocked from the screen')),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['ip', 'reason'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return (string) ($record->ip);
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Why' => $record->reason, 'Blocked' => static::localTime($record->blocked_at)];
    }

    protected static function listSearchFor(Model $record): string
    {
        return (string) ($record->ip);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListBlockedIps::route('/')];
    }
}
