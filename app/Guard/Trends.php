<?php

namespace App\Guard;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Counts per hour or per day for the dashboard's trend lines, in the company's own time zone.
 * Rows are grouped in PHP so the same code works on SQLite and MySQL.
 */
class Trends
{
    /**
     * The last $hours hours, oldest first.
     *
     * @return array{values: list<int>, labels: list<string>}
     */
    public function hourly(Builder $query, string $column, int $hours = 24, ?string $sum = null): array
    {
        $zone = config('guard.timezone');
        $start = CarbonImmutable::now('UTC')->subHours($hours - 1)->startOfHour();
        $buckets = $this->bucket($query, $column, $start, $sum, fn (CarbonImmutable $at) => $at->startOfHour()->format('Y-m-d H'));

        $values = $labels = [];
        for ($i = 0; $i < $hours; $i++) {
            $hour = $start->addHours($i);
            $values[] = $buckets[$hour->format('Y-m-d H')] ?? 0;
            $labels[] = $hour->timezone($zone)->format('ga');
        }

        return compact('values', 'labels');
    }

    /**
     * The last $days days (today included), oldest first.
     *
     * @return array{values: list<int>, labels: list<string>}
     */
    public function daily(Builder $query, string $column, int $days = 14, ?string $sum = null): array
    {
        $zone = config('guard.timezone');
        $start = CarbonImmutable::now($zone)->subDays($days - 1)->startOfDay();
        $buckets = $this->bucket($query, $column, $start->utc(), $sum, fn (CarbonImmutable $at) => $at->timezone($zone)->toDateString());

        $values = $labels = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $start->addDays($i);
            $values[] = $buckets[$day->toDateString()] ?? 0;
            $labels[] = $day->format('j M');
        }

        return compact('values', 'labels');
    }

    /**
     * @param  callable(CarbonImmutable): string  $key
     * @return array<string, int>
     */
    private function bucket(Builder $query, string $column, CarbonImmutable $since, ?string $sum, callable $key): array
    {
        $buckets = [];
        $rows = (clone $query)->where($column, '>=', $since)->toBase()->get(array_values(array_filter([$column, $sum])));
        foreach ($rows as $row) {
            $bucket = $key(CarbonImmutable::parse($row->{$column}, 'UTC'));
            $buckets[$bucket] = ($buckets[$bucket] ?? 0) + ($sum ? (int) $row->{$sum} : 1);
        }

        return $buckets;
    }
}
