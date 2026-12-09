<?php

namespace App\Filament\Support;

use App\Models\GuardAction;
use App\Models\Mailbox;
use Closure;
use Filament\Forms\Components\Actions\Action as FormAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The buttons that ask the server to do something. Each one only records the
 * request; the watcher on the server carries it out within a minute and the
 * Activity page shows the result.
 */
class GuardButtons
{
    /** @param  Closure(Model): ?Mailbox  $mailbox */
    public static function lock(Closure $mailbox): Action
    {
        return Action::make('lock')
            ->label('Lock')
            ->icon('heroicon-o-lock-closed')
            ->color('danger')
            ->visible(fn (Model $record) => ($m = $mailbox($record)) !== null && ! $m->locked_by_guard && ! $m->login_suspended)
            ->requiresConfirmation()
            ->modalHeading(fn (Model $record) => 'Lock '.$mailbox($record)?->email.'?')
            ->modalDescription('They are logged out everywhere and cannot log in or send until ICT sets a new password in cPanel. Their mail still arrives.')
            ->action(fn (Model $record) => self::queue('lock', $mailbox($record), [], 'Locked from the screen'));
    }

    /** @param  Closure(Model): ?Mailbox  $mailbox */
    public static function unlock(Closure $mailbox): Action
    {
        return Action::make('unlock')
            ->label('Unlock')
            ->icon('heroicon-o-lock-open')
            ->color('success')
            ->visible(fn (Model $record) => (bool) $mailbox($record)?->locked_by_guard)
            ->modalHeading(fn (Model $record) => 'Unlock '.$mailbox($record)?->email.'?')
            ->modalDescription(self::UNLOCK_HELP)
            ->modalSubmitActionLabel('Unlock')
            ->form(self::unlockForm())
            ->action(fn (Model $record, array $data) => self::queue('unlock', $mailbox($record), ['keep' => $data['keep']]));
    }

    public const UNLOCK_HELP = 'Only unlock if you are sure the account is safe; if it may have been hacked, use Change password instead. While it is kept unlocked, MailBosun does not lock it by itself (wrong country, guessed password, mass sending, expired password). You still get the alerts.';

    /** @return list<Component> */
    public static function unlockForm(): array
    {
        return [
            Radio::make('keep')->label('Keep it unlocked')->required()->default('week')
                ->options([
                    'day' => 'For 24 hours',
                    'week' => 'For 7 days',
                    'month' => 'For 30 days',
                    'forever' => 'Always (until someone locks it here)',
                ])
                ->helperText('After this, MailBosun watches it as usual and may lock it again.'),
        ];
    }

    /** @param  Closure(Model): ?Mailbox  $mailbox */
    public static function changePassword(Closure $mailbox): Action
    {
        return Action::make('change_password')
            ->label('Change password')
            ->icon('heroicon-o-key')
            ->color('warning')
            ->visible(fn (Model $record) => $mailbox($record) !== null && $mailbox($record)->removed_at === null)
            ->modalHeading(fn (Model $record) => 'New password for '.$mailbox($record)?->email)
            ->modalDescription(self::PASSWORD_HELP)
            ->modalSubmitActionLabel('Change password')
            ->form(fn (Model $record) => self::passwordForm($mailbox($record)))
            ->action(fn (Model $record, array $data) => self::queuePassword($mailbox($record), $data));
    }

    public const PASSWORD_HELP = 'Give the new password to the person yourself: MailBosun does not keep it. Their phone and Outlook will ask for it. If MailBosun had locked the account, this also unlocks it.';

    /** @return list<Component> */
    public static function passwordForm(?Mailbox $mailbox): array
    {
        $local = strtolower((string) $mailbox?->localPart());

        return [
            TextInput::make('password')->label('New password')->required()->minLength(12)->maxLength(64)
                ->autocomplete('new-password')
                ->helperText('At least 12 characters, with letters and numbers. Press the sparkle to make one.')
                ->suffixAction(FormAction::make('generate')->icon('heroicon-o-sparkles')->tooltip('Make a strong password')
                    ->action(fn (Set $set) => $set('password', self::generatePassword())))
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) use ($local) {
                    $value = (string) $value;
                    if (! preg_match('/[A-Za-z]/', $value) || ! preg_match('/\d/', $value)) {
                        $fail('Use both letters and numbers.');
                    }
                    if ($local !== '' && str_contains(strtolower($value), $local)) {
                        $fail('Do not put the email name in the password.');
                    }
                }),
            Checkbox::make('kick')->label('Log them out everywhere now (phones, Outlook, webmail)')->default(true),
        ];
    }

    /** @param  array{password: string, kick?: bool}  $data */
    public static function queuePassword(?Mailbox $mailbox, array $data): void
    {
        // Encrypted while it waits for the server, and wiped from the request once used.
        self::queue('change_password', $mailbox, ['password' => encrypt($data['password']), 'kick' => (bool) ($data['kick'] ?? false)]);
    }

    /** Easy to read out and type on a phone: three groups of four, no look-alike characters (0/O, 1/l/I). */
    public static function generatePassword(): string
    {
        $characters = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $password = implode('-', array_map(
                fn () => implode('', array_map(fn () => $characters[random_int(0, strlen($characters) - 1)], range(1, 4))),
                range(1, 3),
            ));
        } while (! preg_match('/\d/', $password) || ! preg_match('/[a-z]/', $password) || ! preg_match('/[A-Z]/', $password));

        return $password;
    }

    /** @param  Closure(Model): ?Mailbox  $mailbox */
    public static function stopKeepingUnlocked(Closure $mailbox): Action
    {
        return Action::make('stop_keeping_unlocked')
            ->label('Let MailBosun lock it again')
            ->icon('heroicon-o-shield-check')
            ->color('gray')
            ->visible(fn (Model $record) => (bool) $mailbox($record)?->keptUnlocked())
            ->requiresConfirmation()
            ->modalDescription('MailBosun goes back to locking this account by itself when it sees a break-in, mass sending or an expired password.')
            ->action(fn (Model $record) => self::endKeepUnlocked($mailbox($record)));
    }

    public static function endKeepUnlocked(?Mailbox $mailbox): void
    {
        $mailbox?->forceFill(['keep_unlocked_until' => null, 'keep_unlocked_forever' => false])->save();
        Notification::make()->title('MailBosun will lock this account again when needed')->success()->send();
    }

    /** @param  Closure(Model): ?Mailbox  $mailbox */
    public static function kick(Closure $mailbox): Action
    {
        return Action::make('kick')
            ->label('Log out everywhere')
            ->icon('heroicon-o-arrow-right-on-rectangle')
            ->color('warning')
            ->visible(fn (Model $record) => $mailbox($record) !== null)
            ->requiresConfirmation()
            ->modalDescription('Ends every open session (phone, Outlook, webmail). They can log straight back in with their password.')
            ->action(fn (Model $record) => self::queue('kick', $mailbox($record)));
    }

    /** @param  Closure(Model): ?Mailbox  $mailbox */
    public static function stopReceiving(Closure $mailbox): Action
    {
        return Action::make('stop_receiving')
            ->label('Stop receiving mail')
            ->icon('heroicon-o-inbox-stack')
            ->color('danger')
            ->visible(fn (Model $record) => ($m = $mailbox($record)) !== null && ! $m->incoming_suspended)
            ->requiresConfirmation()
            ->modalHeading(fn (Model $record) => 'Stop '.$mailbox($record)?->email.' receiving mail?')
            ->modalDescription('New emails to this address bounce back to the sender as "not delivered". Mail already in it is kept, and the person can still log in unless the account is also locked. You can resume at any time.')
            ->action(fn (Model $record) => self::queue('stop_receiving', $mailbox($record)));
    }

    /** @param  Closure(Model): ?Mailbox  $mailbox */
    public static function resumeReceiving(Closure $mailbox): Action
    {
        return Action::make('resume_receiving')
            ->label('Resume receiving mail')
            ->icon('heroicon-o-inbox-arrow-down')
            ->color('success')
            ->visible(fn (Model $record) => (bool) $mailbox($record)?->incoming_suspended)
            ->requiresConfirmation()
            ->action(fn (Model $record) => self::queue('resume_receiving', $mailbox($record)));
    }

    /** @param  Closure(Model): ?Mailbox  $mailbox */
    public static function suspendAll(Closure $mailbox): Action
    {
        return Action::make('suspend_all')
            ->label('Suspend completely')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->visible(fn (Model $record) => ($m = $mailbox($record)) !== null && ! ($m->incoming_suspended && $m->login_suspended))
            ->requiresConfirmation()
            ->modalHeading(fn (Model $record) => 'Suspend '.$mailbox($record)?->email.' completely?')
            ->modalDescription('No logging in, no sending, and new mail bounces. Everything already in the account is kept, and it can be brought back at any time (Unlock and Resume receiving).')
            ->action(fn (Model $record) => self::queue('suspend_all', $mailbox($record), [], 'Suspended completely from the screen'));
    }

    /** @param  Closure(Model): ?Mailbox  $mailbox */
    public static function restore(Closure $mailbox): Action
    {
        return Action::make('restore')
            ->label('Restore account')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('success')
            ->visible(fn (Model $record) => ($m = $mailbox($record)) !== null && ($m->login_suspended || $m->incoming_suspended || $m->outgoing_suspended))
            ->requiresConfirmation()
            ->modalHeading(fn (Model $record) => 'Restore '.$mailbox($record)?->email.'?')
            ->modalDescription('Logging in, sending and receiving all work again. If the account was hacked, have ICT set a new password in cPanel first: the intruder may still know the old one.')
            ->action(fn (Model $record) => self::queue('restore', $mailbox($record)));
    }

    /** @param  Closure(Model): ?string  $ip */
    public static function blockIp(Closure $ip): Action
    {
        return Action::make('block_ip')
            ->label('Block address')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->visible(fn (Model $record) => ($value = $ip($record)) && filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
            ->requiresConfirmation()
            ->modalHeading(fn (Model $record) => 'Block '.$ip($record).'?')
            ->modalDescription('The server firewall drops everything from this address: email, webmail and websites. Do not block an address staff use (check the country).')
            ->action(fn (Model $record) => self::queue('block_ip', null, ['ip' => $ip($record)]));
    }

    /** @param  array<string, mixed>  $payload */
    public static function queue(string $type, ?Mailbox $mailbox, array $payload = [], ?string $reason = null): void
    {
        self::report(collect([GuardAction::request($type, $mailbox, $payload, $reason)]), GuardAction::TYPES[$type]);
    }

    /**
     * Waits a few seconds for the server to carry the requests out (the live watcher picks them up within
     * about 2 seconds), then says what actually happened, instead of only "sent".
     *
     * @param  Collection<int, GuardAction>  $actions
     */
    public static function report(Collection $actions, string $what): void
    {
        $ids = $actions->pluck('id');
        $deadline = microtime(true) + (float) config('guard.action_wait_seconds');
        while (microtime(true) < $deadline && GuardAction::query()->whereIn('id', $ids)->whereIn('status', ['pending', 'running'])->exists()) {
            usleep(300_000);
        }
        $results = GuardAction::query()->whereIn('id', $ids)->get();
        $waiting = $results->whereIn('status', ['pending', 'running']);
        $failed = $results->where('status', 'failed');
        $done = $results->where('status', 'done');
        $count = fn (int $n) => $results->count() > 1 ? " ({$n} of {$results->count()})" : '';

        if ($failed->isNotEmpty()) {
            Notification::make()->title("{$what}: not done".$count($failed->count()))->body($failed->first()->result)->danger()->persistent()->send();
        }
        if ($done->isNotEmpty()) {
            Notification::make()->title("{$what}: done".$count($done->count()))->body($done->first()->result)->success()->send();
        }
        if ($waiting->isNotEmpty()) {
            Notification::make()->title("{$what}: sent to the server".$count($waiting->count()))->body('It is taking longer than usual and will be done within a minute. See Activity for the result.')->warning()->send();
        }
    }
}
