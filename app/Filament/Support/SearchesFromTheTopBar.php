<?php

namespace App\Filament\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * For lists without a page per record: a top-bar search result opens the list
 * already searched for that record, newest first, a few results per list.
 */
trait SearchesFromTheTopBar
{
    public static function getGlobalSearchResultsLimit(): int
    {
        return 5;
    }

    /** The text the list is searched for when a result is opened. */
    abstract protected static function listSearchFor(Model $record): string;

    public static function getGlobalSearchResultUrl(Model $record): string
    {
        return static::getUrl('index', ['tableSearch' => static::listSearchFor($record)]);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->latest((new (static::getModel()))->getKeyName());
    }

    protected static function localTime(mixed $time): string
    {
        return $time ? $time->copy()->timezone(config('guard.timezone'))->format('j M Y, H:i') : '-';
    }
}
