<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** MailBosun's own bookkeeping: where it stopped reading each log, the last known forwarders, and so on. */
class GuardState extends Model
{
    protected $table = 'guard_state';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public static function read(string $key, mixed $default = null): mixed
    {
        $value = self::query()->find($key)?->value;

        return $value === null ? $default : json_decode($value, true);
    }

    public static function write(string $key, mixed $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => json_encode($value)]);
    }
}
