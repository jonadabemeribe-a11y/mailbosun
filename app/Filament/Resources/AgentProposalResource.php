<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AgentProposalResource\Pages;
use App\Filament\Support\SearchesFromTheTopBar;
use App\Models\AgentProposal;
use App\Models\AgentRun;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/** What the AI agent wants done but may not do alone: approve or reject each one. */
class AgentProposalResource extends Resource
{
    use SearchesFromTheTopBar;

    protected static ?string $model = AgentProposal::class;

    protected static ?string $navigationIcon = 'heroicon-o-sparkles';

    protected static ?string $navigationGroup = 'Monitor';

    protected static ?string $navigationLabel = 'AI agent';

    protected static ?string $modelLabel = 'agent proposal';

    protected static ?string $pluralModelLabel = 'AI agent';

    protected static ?int $navigationSort = 3;

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['ai', 'agent', 'claude', 'proposals', 'approve', 'approval'];
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = AgentProposal::query()->pending()->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->poll('10s')
            ->emptyStateHeading('Nothing waiting for your approval')
            ->emptyStateDescription('When the agent wants to do something risky (lock an account, remove a forwarder), it asks here first.')
            ->description(fn () => self::lastRunLine())
            ->columns([
                Tables\Columns\TextColumn::make('action')->label('Wants to')->badge()->color('warning')
                    ->formatStateUsing(fn (string $state) => AgentProposal::ACTIONS[$state] ?? $state),
                Tables\Columns\TextColumn::make('target')->label('On')
                    ->state(fn (AgentProposal $record) => $record->target())
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $inner) => $inner
                        ->where('reason', 'like', "%{$search}%")->orWhere('payload', 'like', "%{$search}%")
                        ->orWhereHas('mailbox', fn (Builder $mailbox) => $mailbox->where('email', 'like', "%{$search}%")))),
                Tables\Columns\TextColumn::make('reason')->label('Why')->wrap()->limit(400),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn (string $state) => ['approved' => 'success', 'rejected' => 'gray', 'pending' => 'warning'][$state] ?? 'gray')
                    ->description(fn (AgentProposal $record) => $record->decider ? 'by '.$record->decider->name : null),
                Tables\Columns\TextColumn::make('created_at')->label('Asked')->since()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected'])->default('pending'),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')->label('Approve')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (AgentProposal $record) => $record->status === 'pending')
                    ->requiresConfirmation()
                    ->modalHeading(fn (AgentProposal $record) => (AgentProposal::ACTIONS[$record->action] ?? $record->action).': '.$record->target())
                    ->modalDescription(fn (AgentProposal $record) => $record->reason)
                    ->action(function (AgentProposal $record) {
                        try {
                            $record->approve(auth()->user());
                            Notification::make()->title('Approved')->body($record->action === 'close_alert' ? 'The alert is closed.' : 'The server carries it out within a minute; see Activity.')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title('Not approved')->body($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('reject')->label('Reject')->icon('heroicon-o-x-mark')->color('gray')
                    ->visible(fn (AgentProposal $record) => $record->status === 'pending')
                    ->action(fn (AgentProposal $record) => $record->reject(auth()->user())),
            ]);
    }

    /** The latest investigation, in one line above the list. */
    private static function lastRunLine(): ?string
    {
        $run = AgentRun::query()->latest('id')->first();
        if ($run === null) {
            return 'The agent has not run yet. Switch it on in Settings > AI agent.';
        }

        return 'Last run '.$run->created_at->diffForHumans().' ('.$run->status.'): '.($run->summary ?: $run->error ?: 'no summary');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['reason', 'payload', 'mailbox.email'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return (AgentProposal::ACTIONS[$record->action] ?? $record->action).': '.$record->target();
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Status' => ucfirst($record->status), 'When' => static::localTime($record->created_at)];
    }

    protected static function listSearchFor(Model $record): string
    {
        return $record->mailbox?->email ?? ($record->payload['ip'] ?? (string) $record->reason);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAgentProposals::route('/')];
    }
}
