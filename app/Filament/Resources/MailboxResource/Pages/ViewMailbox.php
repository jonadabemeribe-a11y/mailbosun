<?php

namespace App\Filament\Resources\MailboxResource\Pages;

use App\Filament\Resources\MailboxResource;
use App\Filament\Support\GuardButtons;
use App\Models\Mailbox;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

/** One account: its state, where it logs in from, what it sends and what changed. */
class ViewMailbox extends ViewRecord
{
    protected static string $resource = MailboxResource::class;

    protected function getHeaderActions(): array
    {
        $mailbox = fn (): Mailbox => $this->record->refresh();

        return [
            Actions\Action::make('lock')->label('Lock')->icon('heroicon-o-lock-closed')->color('danger')
                ->visible(fn () => ! $this->record->login_suspended)
                ->requiresConfirmation()
                ->modalDescription('They are logged out everywhere and cannot log in or send until ICT sets a new password in cPanel. Their mail still arrives.')
                ->action(fn () => GuardButtons::queue('lock', $mailbox(), [], 'Locked from the screen')),
            Actions\Action::make('unlock')->label('Unlock')->icon('heroicon-o-lock-open')->color('success')
                ->visible(fn () => $this->record->locked_by_guard)
                ->modalDescription(GuardButtons::UNLOCK_HELP)
                ->modalSubmitActionLabel('Unlock')
                ->form(GuardButtons::unlockForm())
                ->action(fn (array $data) => GuardButtons::queue('unlock', $mailbox(), ['keep' => $data['keep']])),
            Actions\Action::make('change_password')->label('Change password')->icon('heroicon-o-key')->color('warning')
                ->visible(fn () => $this->record->removed_at === null)
                ->modalDescription(GuardButtons::PASSWORD_HELP)
                ->modalSubmitActionLabel('Change password')
                ->form(fn () => GuardButtons::passwordForm($this->record))
                ->action(fn (array $data) => GuardButtons::queuePassword($mailbox(), $data)),
            Actions\Action::make('kick')->label('Log out everywhere')->icon('heroicon-o-arrow-right-on-rectangle')->color('warning')
                ->requiresConfirmation()
                ->action(fn () => GuardButtons::queue('kick', $mailbox())),
            Actions\ActionGroup::make([
                Actions\Action::make('stop_receiving')->label('Stop receiving mail')->icon('heroicon-o-inbox-stack')->color('danger')
                    ->visible(fn () => ! $this->record->incoming_suspended)
                    ->requiresConfirmation()
                    ->modalDescription('New emails to this address bounce back to the sender as "not delivered". Mail already in it is kept.')
                    ->action(fn () => GuardButtons::queue('stop_receiving', $mailbox())),
                Actions\Action::make('resume_receiving')->label('Resume receiving mail')->icon('heroicon-o-inbox-arrow-down')->color('success')
                    ->visible(fn () => $this->record->incoming_suspended)
                    ->requiresConfirmation()
                    ->action(fn () => GuardButtons::queue('resume_receiving', $mailbox())),
                Actions\Action::make('suspend_all')->label('Suspend completely')->icon('heroicon-o-no-symbol')->color('danger')
                    ->visible(fn () => ! ($this->record->incoming_suspended && $this->record->login_suspended))
                    ->requiresConfirmation()
                    ->modalDescription('No logging in, no sending, and new mail bounces. Everything already in the account is kept, and it can be brought back at any time.')
                    ->action(fn () => GuardButtons::queue('suspend_all', $mailbox(), [], 'Suspended completely from the screen')),
                Actions\Action::make('restore')->label('Restore account')->icon('heroicon-o-arrow-uturn-left')->color('success')
                    ->visible(fn () => $this->record->login_suspended || $this->record->incoming_suspended || $this->record->outgoing_suspended)
                    ->requiresConfirmation()
                    ->modalDescription('Logging in, sending and receiving all work again. If the account was hacked, have ICT set a new password in cPanel first.')
                    ->action(fn () => GuardButtons::queue('restore', $mailbox())),
                Actions\Action::make('stop_keeping_unlocked')->label('Let MailBosun lock it again')->icon('heroicon-o-shield-check')->color('gray')
                    ->visible(fn () => $this->record->keptUnlocked())
                    ->requiresConfirmation()
                    ->modalDescription('MailBosun goes back to locking this account by itself when it sees a break-in, mass sending or an expired password.')
                    ->action(fn () => GuardButtons::endKeepUnlocked($mailbox())),
            ])->label('Suspend / restore')->button()->color('gray'),
            Actions\EditAction::make()->label('Edit details'),
        ];
    }
}
