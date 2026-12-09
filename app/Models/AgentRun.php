<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One investigation by the AI agent: what started it, what it did step by step, and what it cost in tokens. */
class AgentRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['steps' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(AgentProposal::class);
    }
}
