<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AlertResource\Pages;
use App\Filament\Support\GuardButtons;
use App\Filament\Support\SearchesFromTheTopBar;
use App\Models\Alert;
use App\Models\AlertMute;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Everything MailBosun noticed, with buttons to act on it. */
class AlertResource extends Resource
{
    use SearchesFromTheTopBar;

    protected static ?string $model = Alert::class;

    protected static ?string $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?string $navigationGroup = 'Threats';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        $open = Alert::query()->open()->whereIn('severity', ['critical', 'warning'])->count();

        return $open ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return Alert::query()->open()->where('severity', 'critical')->exists() ? 'danger' : 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->poll('10s')
            ->columns([
                Tables\Columns\TextColumn::make('severity')->badge()
                    ->color(fn (string $state) => ['critical' => 'danger', 'warning' => 'warning'][$state] ?? 'gray')
                    ->formatStateUsing(fn (string $state) => Alert::SEVERITIES[$state] ?? $state),
                Tables\Columns\TextColumn::make('title')->wrap()->searchable()
                    ->description(fn (Alert $record) => collect([
                        $record->action_taken,
                        $record->agent_note && ! str_contains((string) $record->action_taken, (string) $record->agent_note) ? 'AI agent: '.$record->agent_note : null,
                        isset($record->details['repeats']) ? "Seen {$record->details['repeats']} times" : null,
                    ])->filter()->implode(' · ') ?: null),
                Tables\Columns\TextColumn::make('ip')->visibleFrom('md')->label('From')->searchable()
                    ->formatStateUsing(fn (Alert $record) => trim($record->ip.($record->country ? " ({$record->country})" : '')))
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('created_at')->label('When')->since()->sortable()
                    ->tooltip(fn (Alert $record) => $record->created_at->timezone(config('guard.timezone'))->format('j M Y, g:i:s a')),
                Tables\Columns\TextColumn::make('status')->visibleFrom('md')->badge()
                    ->color(fn (string $state) => $state === 'open' ? 'warning' : 'gray')
                    ->formatStateUsing(fn (string $state, Alert $record) => $state === 'open' ? 'Open' : ucfirst($state).($record->resolver ? ' by '.$record->resolver->name : '')),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['open' => 'Open', 'resolved' => 'Resolved', 'dismissed' => 'It was fine', 'muted' => 'Muted'])->default('open'),
                Tables\Filters\SelectFilter::make('severity')->options(Alert::SEVERITIES),
                Tables\Filters\SelectFilter::make('type')->options(fn () => Alert::query()->distinct()->orderBy('type')->pluck('type', 'type')->map(fn ($t) => str_replace('_', ' ', ucfirst($t)))->all()),
                Tables\Filters\SelectFilter::make('mailbox')->relationship('mailbox', 'email')->searchable()->preload()->label('Account'),
            ])
            ->actions([
                GuardButtons::lock(fn (Alert $record) => $record->type === 'phishing' ? null : $record->mailbox),
                GuardButtons::unlock(fn (Alert $record) => $record->mailbox),
                Tables\Actions\ActionGroup::make([
                    GuardButtons::kick(fn (Alert $record) => $record->mailbox),
                    GuardButtons::blockIp(fn (Alert $record) => $record->ip),
                    Tables\Actions\Action::make('remove_forwarder')->label('Remove this forwarder')->icon('heroicon-o-x-circle')->color('danger')
                        ->visible(fn (Alert $record) => $record->type === 'external_forwarder' && $record->mailbox !== null && $record->status === 'open')
                        ->requiresConfirmation()
                        ->action(fn (Alert $record) => GuardButtons::queue('remove_forwarder', $record->mailbox, ['target' => $record->details['target'] ?? ''])),
                    Tables\Actions\Action::make('view_message')->label('See the email')->icon('heroicon-o-envelope')
                        ->visible(fn (Alert $record) => isset($record->details['phishing_message_id']))
                        ->url(fn (Alert $record) => PhishingMessageResource::getUrl('index', ['tableSearch' => $record->details['from'] ?? ''])),
                    Tables\Actions\Action::make('account')->label('Open the account')->icon('heroicon-o-user')
                        ->visible(fn (Alert $record) => $record->mailbox !== null)
                        ->url(fn (Alert $record) => MailboxResource::getUrl('view', ['record' => $record->mailbox])),
                ]),
                Tables\Actions\Action::make('mute')->label('Mute')->icon('heroicon-o-bell-slash')->color('gray')
                    ->visible(fn (Alert $record) => in_array($record->status, ['open', 'muted'], true))
                    ->modalHeading(fn (Alert $record) => 'Stop alerting about "'.Alert::typeLabel($record->type).'"?')
                    ->modalDescription('Alerts like this are still recorded and MailBosun still acts on them (locks, blocks). Only the email, phone notification and banner stop.')
                    ->form(fn (Alert $record) => [
                        Radio::make('scope')->label('Which ones')->required()
                            ->options(array_filter([
                                'mailbox' => $record->mailbox ? 'Only for '.$record->mailbox->email : null,
                                'ip' => $record->ip ? 'Only from '.$record->ip.($record->country ? " ({$record->country})" : '') : null,
                                'type' => 'All "'.Alert::typeLabel($record->type).'" alerts',
                            ]))
                            ->default($record->mailbox ? 'mailbox' : ($record->ip ? 'ip' : 'type')),
                        Select::make('for')->label('For how long')->required()->default('7')
                            ->options(['1' => '1 day', '7' => '7 days', '30' => '30 days', 'forever' => 'Until I unmute it']),
                        TextInput::make('reason')->label('Why (optional)')->maxLength(200)->placeholder('e.g. our own scanner, known and harmless'),
                    ])
                    ->action(function (Alert $record, array $data) {
                        $mute = AlertMute::create([
                            'type' => $record->type,
                            'mailbox_id' => $data['scope'] === 'mailbox' ? $record->mailbox_id : null,
                            'ip' => $data['scope'] === 'ip' ? $record->ip : null,
                            'until' => $data['for'] === 'forever' ? null : now()->addDays((int) $data['for']),
                            'reason' => $data['reason'] ?? null,
                            'created_by' => auth()->id(),
                        ]);
                        // This alert, and any still open that the rule covers, are muted now.
                        Alert::query()->open()->where('type', $mute->type)
                            ->when($mute->mailbox_id, fn (Builder $q) => $q->where('mailbox_id', $mute->mailbox_id))
                            ->when($mute->ip, fn (Builder $q) => $q->where('ip', $mute->ip))
                            ->update(['status' => 'muted']);
                        Notification::make()->title('Muted: '.$mute->describe())
                            ->body($mute->until ? 'Until '.$mute->until->timezone(config('guard.timezone'))->format('j M Y, g:i a').'. ' : 'Until you unmute it under Muted alerts. ')->success()->send();
                    }),
                Tables\Actions\Action::make('resolve')->label('Done')->icon('heroicon-o-check')->color('gray')
                    ->visible(fn (Alert $record) => $record->status === 'open')
                    ->form([Select::make('status')->label('What was it?')->options(['resolved' => 'Dealt with', 'dismissed' => 'It was fine (not an attack)'])->default('resolved')->required()])
                    ->action(fn (Alert $record, array $data) => $record->forceFill(['status' => $data['status'], 'resolved_by' => auth()->id(), 'resolved_at' => now()])->save()),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('resolve_all')->label('Mark done')->icon('heroicon-o-check')
                    ->action(fn ($records) => $records->each->forceFill(['status' => 'resolved', 'resolved_by' => auth()->id(), 'resolved_at' => now()])->each->save()),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['mailbox', 'resolver']);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'ip'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return (string) ($record->title);
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Severity' => ucfirst($record->severity), 'When' => static::localTime($record->created_at), 'Status' => ucfirst($record->status)];
    }

    protected static function listSearchFor(Model $record): string
    {
        return (string) ($record->title);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAlerts::route('/')];
    }
}
