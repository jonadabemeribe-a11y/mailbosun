<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Filament\Support\SearchesFromTheTopBar;
use App\Guard\ScreenLogins;
use App\Models\User;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** The people who can open MailBosun and their roles. Admins only. */
class UserResource extends Resource
{
    use SearchesFromTheTopBar;

    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Users';

    protected static ?string $modelLabel = 'user';

    protected static ?int $navigationSort = 8;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public static function canGloballySearch(): bool
    {
        return static::canAccess() && parent::canGloballySearch();
    }

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['people', 'logins', 'roles', 'admin', 'responder', 'viewer', 'phone code', 'authenticator', 'invite'];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->weight('bold')
                    ->description(fn (User $record) => $record->id === auth()->id() ? 'You' : null),
                Tables\Columns\TextColumn::make('email')->searchable(),
                Tables\Columns\TextColumn::make('role')->badge()->formatStateUsing(fn (User $record) => $record->roleName())
                    ->color(fn (string $state) => match ($state) {
                        'admin' => 'danger',
                        'responder' => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('phone_code')->label('Phone code')->badge()
                    ->state(fn (User $record) => $record->hasTwoFactor() ? 'Set up' : 'Not yet (asked at next login)')
                    ->color(fn (User $record) => $record->hasTwoFactor() ? 'success' : 'warning'),
                Tables\Columns\TextColumn::make('created_at')->label('Added')->since()->visibleFrom('md'),
            ])
            ->actions([
                // One menu per person keeps the row narrow enough to fit on any screen.
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('role')->label('Change role')->icon('heroicon-o-shield-check')->color('gray')
                        ->visible(fn (User $record) => $record->id !== auth()->id())
                        ->fillForm(fn (User $record) => ['role' => $record->role])
                        ->form([Forms\Components\Radio::make('role')->options(User::ROLES)->required()])
                        ->action(function (User $record, array $data) {
                            $record->forceFill(['role' => $data['role']])->save();
                            Notification::make()->title("{$record->name} is now a {$record->roleName()}")->success()->send();
                        }),
                    Tables\Actions\Action::make('send_link')->label('Send a set-password link')->icon('heroicon-o-envelope')->color('gray')
                        ->requiresConfirmation()
                        ->modalDescription('For someone who forgot their password: their current password stops working and they choose a new one from the emailed link.')
                        ->action(function (User $record, ScreenLogins $logins) {
                            $logins->invite($record->email, $record->name, $record->role);
                            Notification::make()->title("Link emailed to {$record->email}")->success()->send();
                        }),
                    Tables\Actions\Action::make('reset_phone')->label('Reset phone code')->icon('heroicon-o-device-phone-mobile')->color('warning')
                        ->visible(fn (User $record) => $record->hasTwoFactor())
                        ->requiresConfirmation()
                        ->modalDescription('For a lost or changed phone: at their next login they scan a new QR code. Their password stays the same.')
                        ->action(function (User $record, ScreenLogins $logins) {
                            $logins->clearPhoneCode($record);
                            $record->save();
                            Notification::make()->title("{$record->name} sets up the phone code again at their next login")->success()->send();
                        }),
                    Tables\Actions\DeleteAction::make()->label('Remove')
                        ->visible(fn (User $record) => $record->id !== auth()->id())
                        ->modalDescription('They can no longer open MailBosun. What they did stays in the Activity list.'),
                ])->label('Manage')->icon('heroicon-m-ellipsis-horizontal')->button()->color('gray')->size('sm'),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return (string) $record->name;
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Role' => $record->roleName()];
    }

    protected static function listSearchFor(Model $record): string
    {
        return (string) $record->email;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListUsers::route('/')];
    }
}
