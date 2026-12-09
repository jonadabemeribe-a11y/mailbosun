<?php

namespace App\Filament\Resources\LoginEventResource\Pages;

use App\Filament\Resources\LoginEventResource;
use App\Filament\Support\TitledLikeTheMenu;
use App\Models\LoginEvent;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListLoginEvents extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = LoginEventResource::class;

    /** Quick tabs; the numbers are the last 24 hours. @return array<string, Tab> */
    public function getTabs(): array
    {
        $recent = fn (Builder $query) => $query->where('last_seen_at', '>=', now()->subDay());
        $failed = fn (Builder $query) => $query->where('success', false);
        $signedIn = fn (Builder $query) => $query->where('success', true);
        $abroad = fn (Builder $query) => LoginEventResource::abroad($query->where('success', true));
        $count = fn (callable $scope) => $scope($recent(LoginEvent::query()))->count() ?: null;

        return [
            'all' => Tab::make('All'),
            'failed' => Tab::make('Wrong passwords')->badge($count($failed))->badgeColor('danger')->modifyQueryUsing($failed),
            'signed_in' => Tab::make('Signed in')->badge($count($signedIn))->badgeColor('success')->modifyQueryUsing($signedIn),
            'abroad' => Tab::make('From abroad')->badge($count($abroad))->badgeColor('warning')->modifyQueryUsing($abroad),
        ];
    }
}
