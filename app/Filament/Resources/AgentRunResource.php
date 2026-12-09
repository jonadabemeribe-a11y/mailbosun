<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AgentRunResource\Pages;
use App\Filament\Support\SearchesFromTheTopBar;
use App\Models\AgentRun;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Every investigation the AI agent ran: what it found, each step it took, and the tokens used. */
class AgentRunResource extends Resource
{
    use SearchesFromTheTopBar;

    protected static ?string $model = AgentRun::class;

    protected static ?string $navigationIcon = 'heroicon-o-cpu-chip';

    protected static ?string $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Agent runs';

    protected static ?int $navigationSort = 7;

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['ai', 'agent history', 'investigations', 'claude', 'tokens'];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('The agent has not run yet')
            ->emptyStateDescription('Switch it on in Settings > AI agent. Each investigation it makes is listed here.')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('When')->since()->sortable(),
                Tables\Columns\TextColumn::make('trigger')->label('Why it ran')->visibleFrom('md'),
                Tables\Columns\TextColumn::make('summary')->label('Findings')->wrap()->searchable()
                    ->state(fn (AgentRun $record) => $record->summary ?: $record->error)
                    ->description(fn (AgentRun $record) => count((array) $record->steps).' steps'),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn (string $state) => ['done' => 'success', 'failed' => 'danger', 'running' => 'info'][$state] ?? 'gray'),
                Tables\Columns\TextColumn::make('tokens')->label('Tokens')->visibleFrom('md')
                    ->state(fn (AgentRun $record) => number_format($record->input_tokens).' in / '.number_format($record->output_tokens).' out'),
            ])
            ->actions([
                Tables\Actions\Action::make('steps')->label('Steps')->icon('heroicon-o-list-bullet')->color('gray')
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close')->modalHeading('What the agent did')
                    ->modalContent(fn (AgentRun $record) => view('filament.agent-steps', ['steps' => (array) $record->steps])),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['summary', 'error'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return 'Agent run: '.mb_strimwidth((string) ($record->summary ?: $record->error), 0, 80, '...');
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Status' => ucfirst($record->status), 'When' => static::localTime($record->created_at)];
    }

    protected static function listSearchFor(Model $record): string
    {
        return mb_substr((string) ($record->summary ?: $record->error), 0, 40);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAgentRuns::route('/')];
    }
}
