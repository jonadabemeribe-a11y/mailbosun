<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PhishingMessageResource\Pages;
use App\Filament\Support\GuardButtons;
use App\Filament\Support\SearchesFromTheTopBar;
use App\Models\GuardAction;
use App\Models\PhishingMessage;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Suspicious emails that reached staff inboxes, why each was flagged, and buttons to move them, release them or block the sender. */
class PhishingMessageResource extends Resource
{
    use SearchesFromTheTopBar;

    protected static ?string $model = PhishingMessage::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-exclamation';

    protected static ?string $navigationGroup = 'Threats';

    protected static ?string $navigationLabel = 'Phishing';

    protected static ?string $modelLabel = 'phishing email';

    protected static ?int $navigationSort = 4;

    public static function getNavigationBadge(): ?string
    {
        $flagged = PhishingMessage::query()->where('status', 'flagged')->count();

        return $flagged ? (string) $flagged : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->poll('15s')
            ->columns([
                Tables\Columns\TextColumn::make('subject')->wrap()->searchable()->limit(90)
                    ->description(fn (PhishingMessage $record) => implode(' · ', array_slice($record->reasons, 0, 3))),
                Tables\Columns\TextColumn::make('from_address')->label('From')->searchable()->description(fn (PhishingMessage $record) => $record->from_name),
                Tables\Columns\TextColumn::make('mailbox.email')->visibleFrom('xl')->label('To')->searchable(),
                Tables\Columns\TextColumn::make('score')->visibleFrom('md')->badge()->sortable()->color(fn (int $state) => $state >= 80 ? 'danger' : 'warning'),
                Tables\Columns\TextColumn::make('received_at')->label('Received')->since()->sortable(),
                Tables\Columns\TextColumn::make('status')->badge()->formatStateUsing(fn (string $state) => PhishingMessage::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'flagged' ? 'warning' : 'gray'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(PhishingMessage::STATUSES),
                Tables\Filters\SelectFilter::make('mailbox')->relationship('mailbox', 'email')->searchable()->preload()->label('To'),
            ])
            ->actions([
                Tables\Actions\Action::make('why')->label('Why?')->icon('heroicon-o-question-mark-circle')->color('gray')
                    ->modalHeading(fn (PhishingMessage $record) => $record->subject)
                    ->modalContent(fn (PhishingMessage $record) => view('filament.phishing-reasons', ['message' => $record]))
                    ->modalSubmitAction(false),
                Tables\Actions\Action::make('to_spam')->label('Move to Spam')->icon('heroicon-o-archive-box-x-mark')->color('danger')
                    ->visible(fn (PhishingMessage $record) => in_array($record->status, ['flagged', 'released'], true))
                    ->action(fn (PhishingMessage $record) => GuardButtons::queue('move_to_spam', $record->mailbox, ['phishing_message_id' => $record->id])),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('release')->label('Put back in Inbox')->icon('heroicon-o-inbox-arrow-down')
                        ->visible(fn (PhishingMessage $record) => $record->status === 'moved_to_spam')
                        ->action(fn (PhishingMessage $record) => GuardButtons::queue('release', $record->mailbox, ['phishing_message_id' => $record->id])),
                    Tables\Actions\Action::make('safe')->label('It is genuine')->icon('heroicon-o-check')
                        ->visible(fn (PhishingMessage $record) => $record->status === 'flagged')
                        ->action(fn (PhishingMessage $record) => GuardButtons::queue('mark_safe', $record->mailbox, ['phishing_message_id' => $record->id])),
                    Tables\Actions\Action::make('block_address')->label('Block this sender')->icon('heroicon-o-no-symbol')->color('danger')
                        ->visible(fn (PhishingMessage $record) => (bool) $record->from_address)
                        ->requiresConfirmation()->modalDescription(fn (PhishingMessage $record) => "Future mail from {$record->from_address} goes to Spam for everyone.")
                        ->action(fn (PhishingMessage $record) => GuardButtons::queue('block_sender', null, ['sender' => $record->from_address])),
                    Tables\Actions\Action::make('block_domain')->label('Block the whole domain')->icon('heroicon-o-no-symbol')->color('danger')
                        ->visible(fn (PhishingMessage $record) => $record->senderDomain() !== null && ! in_array($record->senderDomain(), ['gmail.com', 'yahoo.com', 'outlook.com', 'hotmail.com'], true))
                        ->requiresConfirmation()->modalDescription(fn (PhishingMessage $record) => "Future mail from anyone @{$record->senderDomain()} goes to Spam for everyone.")
                        ->action(fn (PhishingMessage $record) => GuardButtons::queue('block_sender', null, ['sender' => '*@'.$record->senderDomain()])),
                ]),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('bulk_spam')->label('Move to Spam')->icon('heroicon-o-archive-box-x-mark')->color('danger')
                    ->deselectRecordsAfterCompletion()
                    ->action(function ($records) {
                        // Only emails still in the Inbox: one already in Spam (or deleted) is left alone.
                        $movable = $records->filter(fn (PhishingMessage $record) => in_array($record->status, ['flagged', 'released'], true));
                        if ($movable->isEmpty()) {
                            Notification::make()->title('Nothing to move')->body('The selected emails are already in Spam or deleted.')->info()->send();

                            return;
                        }
                        GuardButtons::report($movable->map(fn (PhishingMessage $record) => GuardAction::request('move_to_spam', $record->mailbox, ['phishing_message_id' => $record->id]))->values(), 'Move to Spam');
                    }),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['from_address', 'subject', 'reply_to'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return (string) ($record->subject ?: '(no subject)');
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['From' => (string) $record->from_address, 'Score' => (string) $record->score, 'Status' => str_replace('_', ' ', ucfirst((string) $record->status))];
    }

    protected static function listSearchFor(Model $record): string
    {
        return (string) ($record->subject ?: (string) $record->from_address);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPhishingMessages::route('/')];
    }
}
