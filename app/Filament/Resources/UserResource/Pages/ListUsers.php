<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Filament\Support\TitledLikeTheMenu;
use App\Guard\ScreenLogins;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Validation\Rule;

class ListUsers extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = UserResource::class;

    public function getSubheading(): ?string
    {
        return 'Who can open MailBosun, and what they may do. Everyone needs their password and the 6-digit phone code to get in.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('invite')->label('Add a person')->icon('heroicon-o-user-plus')
                ->modalDescription('They are emailed a link to choose their own password (it works once, for 24 hours), then set up the phone code at their first login.')
                ->form([
                    Forms\Components\TextInput::make('name')->required()->maxLength(100),
                    Forms\Components\TextInput::make('email')->email()->required()->maxLength(190)->rule(Rule::unique('users', 'email')),
                    Forms\Components\Radio::make('role')->options(User::ROLES)->default('responder')->required(),
                ])
                ->action(function (array $data, ScreenLogins $logins) {
                    $user = $logins->invite($data['email'], $data['name'], $data['role']);
                    Notification::make()->title("Added {$user->name}")->body("A set-password link was emailed to {$user->email}.")->success()->send();
                }),
        ];
    }
}
