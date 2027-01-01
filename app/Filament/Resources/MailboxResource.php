<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MailboxResource\Pages;
use App\Filament\Resources\MailboxResource\RelationManagers;
use App\Filament\Support\GuardButtons;
use App\Guard\Settings;
use App\Guard\UnusedAccounts;
use App\Models\GuardAction;
use App\Models\Mailbox;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Every email account, its state, and a page per account with its logins, sending and changes. */
class MailboxResource extends Resource
{
    protected static ?string $model = Mailbox::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'Accounts';

    protected static ?string $navigationLabel = 'Accounts';

    protected static ?string $modelLabel = 'email account';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'email';

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['email accounts', 'mailboxes', 'lock', 'unlock', 'suspend', 'restore', 'unused accounts', 'change password', 'reset password'];
    }

    public static function status(Mailbox $mailbox): string
    {
        return match (true) {
            $mailbox->login_suspended && $mailbox->incoming_suspended => 'Suspended completely',
            $mailbox->locked_by_guard => match (Mailbox::lockKind($mailbox->locked_reason)) {
                'password' => 'Waiting for a new password',
                'person' => 'Locked by hand',
                default => 'Locked: possible break-in',
            },
            $mailbox->login_suspended => 'Locked (before MailBosun)',
            $mailbox->incoming_suspended => 'Not receiving mail',
            $mailbox->outgoing_suspended => 'Sending held',
            $mailbox->keptUnlocked() => 'Active, kept unlocked '.$mailbox->keptUnlockedLabel(),
            default => 'Active',
        };
    }

    public static function passwordState(Mailbox $mailbox): string
    {
        if ($mailbox->is_shared) {
            return 'Shared account (rule off)';
        }
        if (! $mailbox->followsPasswordRule()) {
            return $mailbox->rotation_exempt ? 'Exempt' : '-';
        }
        if (! app(Settings::class)->get('rotation_enabled')) {
            return 'Rule switched off';
        }
        $days = (int) today()->diffInDays($mailbox->passwordDeadline(), false);

        return $days <= 0 ? 'Overdue' : "Due in {$days} days";
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('owner_name')->label("Owner's name")->helperText('Used to spot emails pretending to be this person.')->maxLength(120),
            Forms\Components\Toggle::make('is_shared')->label('Shared account (info@, sales@ and similar)')->helperText('Shared accounts are left out of the 2-month password rule.'),
            Forms\Components\Toggle::make('rotation_exempt')->label('Exempt from the 2-month password rule'),
            Forms\Components\Toggle::make('country_block_exempt')->label('Allowed to log in from any country')->helperText('Only matters when country blocking is switched on in Settings.'),
            Forms\Components\Textarea::make('notes')->rows(3)->columnSpanFull(),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()->columns(3)->schema([
                Infolists\Components\TextEntry::make('email')->copyable(),
                Infolists\Components\TextEntry::make('owner_name')->label('Owner')->placeholder('Not set'),
                Infolists\Components\TextEntry::make('status')->state(fn (Mailbox $record) => self::status($record))->badge()
                    ->color(fn (string $state) => str_starts_with($state, 'Locked') ? 'danger' : ($state === 'Active' ? 'success' : 'warning')),
                Infolists\Components\TextEntry::make('locked_reason')->label('Why locked')->visible(fn (Mailbox $record) => $record->locked_by_guard),
                Infolists\Components\TextEntry::make('locked_at')->label('Locked at')->dateTime('j M Y, g:i a')->visible(fn (Mailbox $record) => $record->locked_by_guard),
                Infolists\Components\TextEntry::make('password_changed_on')->label('Password last changed')->date('j M Y')->placeholder('Unknown'),
                Infolists\Components\TextEntry::make('password_rule')->label('2-month rule')->state(fn (Mailbox $record) => self::passwordState($record)),
                Infolists\Components\TextEntry::make('last_login_at')->label('Last login')->since()->placeholder('None seen'),
                Infolists\Components\TextEntry::make('last_login_ip')->label('Last login from')
                    ->formatStateUsing(fn (Mailbox $record) => trim($record->last_login_ip.' ('.$record->last_login_country.')'))->placeholder('-'),
                Infolists\Components\TextEntry::make('countries')->label('Usual countries')
                    ->state(fn (Mailbox $record) => $record->knownCountries()->orderByDesc('logins')->get()->map(fn ($c) => "{$c->country} ({$c->logins})")->implode(', ') ?: 'None yet'),
                Infolists\Components\TextEntry::make('sent_today')->label('Sent in the last 24 hours')
                    ->state(fn (Mailbox $record) => $record->sentMessages()->where('sent_at', '>=', now()->subDay())->count()),
                Infolists\Components\TextEntry::make('notes')->placeholder('-')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('email')
            ->columns([
                Tables\Columns\TextColumn::make('email')->searchable()->sortable()->description(fn (Mailbox $record) => $record->owner_name),
                Tables\Columns\TextColumn::make('status')->state(fn (Mailbox $record) => self::status($record))->badge()
                    ->color(fn (string $state) => $state === 'Active' ? 'success' : (str_starts_with($state, 'Locked') || str_starts_with($state, 'Suspended') ? 'danger' : 'warning')),
                Tables\Columns\IconColumn::make('incoming_suspended')->label('Receiving')->boolean()
                    ->trueIcon('heroicon-o-x-circle')->falseIcon('heroicon-o-check-circle')->trueColor('danger')->falseColor('success')
                    ->tooltip(fn (Mailbox $record) => $record->incoming_suspended ? 'Not receiving: new mail bounces' : 'Receiving mail'),
                Tables\Columns\TextColumn::make('password_changed_on')->visibleFrom('md')->label('Password changed')->date('j M Y')->sortable()
                    ->description(fn (Mailbox $record) => self::passwordState($record)),
                Tables\Columns\TextColumn::make('last_login_at')->visibleFrom('md')->label('Last login')->since()->sortable()
                    ->description(fn (Mailbox $record) => $record->last_login_country),
                Tables\Columns\TextColumn::make('oldest_unread_at')->visibleFrom('xl')->label('Unopened mail')->sortable()->toggleable()
                    ->state(fn (Mailbox $record) => $record->unread_count ? number_format($record->unread_count).' since '.$record->oldest_unread_at?->format('M Y') : null)
                    ->color(fn (Mailbox $record) => $record->oldest_unread_at?->lt(now()->subDays(app(UnusedAccounts::class)->days())) ? 'warning' : null)
                    ->placeholder('-')->tooltip('Mail nobody has opened yet. Months of it means nobody uses the account.'),
                Tables\Columns\IconColumn::make('is_shared')->visibleFrom('md')->label('Shared')->boolean()->trueIcon('heroicon-o-user-group')->falseIcon('')->toggleable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('locked')->label('Locked')
                    ->queries(true: fn (Builder $q) => $q->where('login_suspended', true), false: fn (Builder $q) => $q->where('login_suspended', false)),
                Tables\Filters\SelectFilter::make('lock_kind')->label('Why MailBosun locked it')
                    ->options(['break_in' => 'Possible break-in (needs attention)', 'password' => 'Password expired', 'person' => 'Locked by hand'])
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->lockedFor($data['value']) : $query),
                Tables\Filters\TernaryFilter::make('incoming_suspended')->label('Receiving mail')
                    ->trueLabel('Not receiving')->falseLabel('Receiving'),
                Tables\Filters\TernaryFilter::make('is_shared')->label('Shared accounts'),
                Tables\Filters\Filter::make('old_password')->label('Password older than 2 months')
                    ->query(fn (Builder $query) => $query->where(fn ($w) => $w->whereNull('password_changed_on')->orWhere('password_changed_on', '<', today()->subDays(60)))),
                Tables\Filters\Filter::make('unused')->label('Looks unused')
                    ->query(fn (Builder $query) => UnusedAccounts::scope($query, app(UnusedAccounts::class)->days())),
                Tables\Filters\TernaryFilter::make('removed')->label('Deleted accounts')->default(false)
                    ->queries(true: fn (Builder $q) => $q->whereNotNull('removed_at'), false: fn (Builder $q) => $q->whereNull('removed_at'), blank: fn (Builder $q) => $q),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Open'),
                GuardButtons::lock(fn (Mailbox $record) => $record),
                GuardButtons::unlock(fn (Mailbox $record) => $record),
                Tables\Actions\ActionGroup::make([
                    GuardButtons::changePassword(fn (Mailbox $record) => $record),
                    GuardButtons::kick(fn (Mailbox $record) => $record),
                    GuardButtons::stopReceiving(fn (Mailbox $record) => $record),
                    GuardButtons::resumeReceiving(fn (Mailbox $record) => $record),
                    GuardButtons::suspendAll(fn (Mailbox $record) => $record),
                    GuardButtons::restore(fn (Mailbox $record) => $record),
                    GuardButtons::stopKeepingUnlocked(fn (Mailbox $record) => $record),
                    Tables\Actions\EditAction::make()->label('Edit details'),
                ]),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('bulk_stop_receiving')->label('Stop receiving mail')->icon('heroicon-o-inbox-stack')->color('danger')
                    ->requiresConfirmation()->modalDescription('New mail to the chosen accounts bounces back to the sender. Mail already in them is kept.')
                    ->action(fn ($records) => self::queueFor($records, 'stop_receiving')),
                Tables\Actions\BulkAction::make('bulk_suspend_all')->label('Suspend completely')->icon('heroicon-o-no-symbol')->color('danger')
                    ->requiresConfirmation()->modalDescription('No logging in, no sending, and new mail bounces, for every chosen account. Everything in them is kept.')
                    ->action(fn ($records) => self::queueFor($records, 'suspend_all', 'Suspended completely from the screen')),
                Tables\Actions\BulkAction::make('bulk_restore')->label('Restore accounts')->icon('heroicon-o-arrow-uturn-left')->color('success')
                    ->requiresConfirmation()->modalDescription('Logging in, sending and receiving all work again for every chosen account. Set new passwords in cPanel first for any that were hacked.')
                    ->action(fn ($records) => self::queueFor($records, 'restore')),
                Tables\Actions\BulkAction::make('bulk_resume_receiving')->label('Resume receiving mail')->icon('heroicon-o-inbox-arrow-down')->color('success')
                    ->requiresConfirmation()
                    ->action(fn ($records) => self::queueFor($records, 'resume_receiving')),
            ]);
    }

    /** @param  Collection<int, Mailbox>  $records */
    private static function queueFor($records, string $type, ?string $reason = null): void
    {
        GuardButtons::report($records->map(fn (Mailbox $mailbox) => GuardAction::request($type, $mailbox, [], $reason))->values(), GuardAction::TYPES[$type]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\LoginsRelationManager::class,
            RelationManagers\SentMessagesRelationManager::class,
            RelationManagers\ChangesRelationManager::class,
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** Only people who may act change an account's details (shared, exempt...). */
    public static function canEdit(Model $record): bool
    {
        return (bool) auth()->user()?->canAct();
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['email', 'owner_name', 'last_login_ip'];
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter(['Owner' => (string) $record->owner_name, 'Status' => self::status($record)]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMailboxes::route('/'),
            'view' => Pages\ViewMailbox::route('/{record}'),
            'edit' => Pages\EditMailbox::route('/{record}/edit'),
        ];
    }
}
