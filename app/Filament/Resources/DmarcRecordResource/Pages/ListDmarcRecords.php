<?php

namespace App\Filament\Resources\DmarcRecordResource\Pages;

use App\Filament\Resources\DmarcRecordResource;
use App\Filament\Support\TitledLikeTheMenu;
use App\Models\DmarcRecord;
use App\Models\DmarcReport;
use Filament\Resources\Pages\ListRecords;

class ListDmarcRecords extends ListRecords
{
    use TitledLikeTheMenu;

    protected static string $resource = DmarcRecordResource::class;

    /** The last 30 days in one line: how much mail claimed to be from the company, and how much of it was fake. */
    public function getSubheading(): ?string
    {
        $recent = DmarcRecord::query()->where('created_at', '>=', now()->subDays(30));
        $total = (int) (clone $recent)->sum('count');
        if ($total === 0) {
            return 'Gmail, Microsoft, Yahoo and others report each day who sent mail claiming to be from the company. Nothing reported yet.';
        }
        $failed = (int) (clone $recent)->where('verdict', 'failed')->sum('count');
        $reporters = DmarcReport::query()->where('created_at', '>=', now()->subDays(30))->where('status', 'read')->distinct()->count('org');

        return "Last 30 days: {$total} emails claimed to be from the company, reported by {$reporters} mail provider".($reporters === 1 ? '' : 's').'. '
            .($failed ? "{$failed} failed the checks: these are impersonations, or a service that is not set up to send as the company." : 'All of it passed the checks.');
    }
}
