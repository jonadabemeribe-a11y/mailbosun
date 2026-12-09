<?php

namespace App\Filament\Resources\IncomingMessageResource\Pages;

use App\Filament\Resources\IncomingMessageResource;
use App\Filament\Support\TitledLikeTheMenu;
use App\Models\IncomingMessage;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListIncomingMessages extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = IncomingMessageResource::class;

    /** Quick tabs by what happened to the email; the numbers are the last 24 hours. @return array<string, Tab> */
    public function getTabs(): array
    {
        $recent = IncomingMessage::query()->where('received_at', '>=', now()->subDay())
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $tab = fn (string $label, string $status, string $color) => Tab::make($label)->badge($recent[$status] ?? null)->badgeColor($color)
            ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status));

        return [
            'all' => Tab::make('All'),
            'inbox' => $tab('Delivered', 'inbox', 'success'),
            'spam' => $tab('Spam', 'spam', 'warning'),
            'rejected' => $tab('Refused', 'rejected', 'danger'),
            'delayed' => $tab('Delayed', 'delayed', 'gray'),
        ];
    }
}
