<?php

namespace App\Filament\Resources\AlertResource\Pages;

use App\Filament\Resources\AlertResource;
use App\Filament\Support\TitledLikeTheMenu;
use App\Models\Alert;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListAlerts extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = AlertResource::class;

    /** Quick tabs by severity; the numbers are the open alerts of each kind. @return array<string, Tab> */
    public function getTabs(): array
    {
        $open = Alert::query()->open()->selectRaw('severity, count(*) as total')->groupBy('severity')->pluck('total', 'severity');

        return [
            'all' => Tab::make('All')->badge($open->sum() ?: null),
            'critical' => Tab::make('Critical')->badge($open['critical'] ?? null)->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('severity', 'critical')),
            'warning' => Tab::make('Warnings')->badge($open['warning'] ?? null)->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('severity', 'warning')),
            'info' => Tab::make('Info')->badge($open['info'] ?? null)->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('severity', 'info')),
        ];
    }
}
