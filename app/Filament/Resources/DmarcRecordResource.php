<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DmarcRecordResource\Pages;
use App\Filament\Support\GuardButtons;
use App\Filament\Support\SearchesFromTheTopBar;
use App\Guard\Countries;
use App\Models\DmarcRecord;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Who sends mail as the company: from the daily DMARC reports of Gmail, Microsoft, Yahoo and others.
 * Each line is one server and how much mail claiming to be from the company's domain it sent, and whether
 * it passed the checks. "Failed" from an unknown server is someone pretending to be the company.
 */
class DmarcRecordResource extends Resource
{
    use SearchesFromTheTopBar;

    protected static ?string $model = DmarcRecord::class;

    protected static ?string $navigationIcon = 'heroicon-o-identification';

    protected static ?string $navigationGroup = 'Threats';

    protected static ?string $navigationLabel = 'Domain reports';

    protected static ?string $modelLabel = 'domain report line';

    protected static ?int $navigationSort = 6;

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['dmarc', 'impersonation', 'spoofing', 'fake emails', 'who sends as us', 'spf', 'dkim'];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('No reports yet')
            ->emptyStateDescription('Mail providers send them once a day. The domain asked for them on 12 November 2026, so the first should arrive within a day or two.')
            ->columns([
                Tables\Columns\TextColumn::make('source_ip')->label('Sent from')->searchable(['source_ip', 'header_from', 'dkim_domain', 'spf_domain'])->copyable()
                    ->description(fn (DmarcRecord $record) => trim(($record->city ? $record->city.', ' : '').Countries::name($record->country))),
                Tables\Columns\TextColumn::make('verdict')->badge()
                    ->formatStateUsing(fn (string $state) => DmarcRecord::VERDICTS[$state] ?? $state)
                    ->color(fn (string $state) => ['ours' => 'success', 'passed' => 'info', 'failed' => 'danger'][$state] ?? 'gray')
                    ->description(fn (DmarcRecord $record) => 'DKIM '.($record->dkim ?? '-').' · SPF '.($record->spf ?? '-')),
                Tables\Columns\TextColumn::make('count')->label('Emails')->numeric()->sortable(),
                Tables\Columns\TextColumn::make('disposition')->visibleFrom('md')->label('What they did')
                    ->formatStateUsing(fn (?string $state) => ['none' => 'Delivered', 'quarantine' => 'Put in Spam', 'reject' => 'Refused'][$state] ?? ($state ?? '-')),
                Tables\Columns\TextColumn::make('report.org')->visibleFrom('md')->label('Reported by')
                    ->description(fn (DmarcRecord $record) => $record->report?->end_at?->timezone(config('guard.timezone'))->format('j M Y')),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('verdict')->options(DmarcRecord::VERDICTS),
                Tables\Filters\Filter::make('recent')->label('Last 30 days')->default()
                    ->query(fn (Builder $query) => $query->where('created_at', '>=', now()->subDays(30))),
            ])
            ->actions([
                GuardButtons::blockIp(fn (DmarcRecord $record) => $record->verdict === 'failed' ? $record->source_ip : null),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('report');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['source_ip', 'header_from', 'dkim_domain', 'spf_domain'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return "{$record->source_ip}: ".(DmarcRecord::VERDICTS[$record->verdict] ?? $record->verdict);
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Emails' => (string) $record->count, 'Reported by' => (string) $record->report?->org];
    }

    protected static function listSearchFor(Model $record): string
    {
        return $record->source_ip;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListDmarcRecords::route('/')];
    }
}
