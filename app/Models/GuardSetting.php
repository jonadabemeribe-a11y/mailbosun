<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One setting chosen on the Settings page. Read them through App\Guard\Settings. */
class GuardSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
