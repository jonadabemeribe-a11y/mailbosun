<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A rule that silences a kind of alert (for one account, one address, or everywhere). Muted alerts are
 * still recorded and MailBosun still acts on them (locks, blocks); only the email, push and banner stop.
 */
class AlertMute extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['until' => 'datetime', 'last_hit_at' => 'datetime', 'hits' => 'integer'];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('until')->orWhere('until', '>', now()));
    }

    /** The active rule that silences this alert, if any. */
    public static function matching(string $type, ?int $mailboxId, ?string $ip): ?self
    {
        return self::query()->active()->where('type', $type)
            ->where(fn (Builder $q) => $q->whereNull('mailbox_id')->when($mailboxId, fn (Builder $w) => $w->orWhere('mailbox_id', $mailboxId)))
            ->where(fn (Builder $q) => $q->whereNull('ip')->when($ip, fn (Builder $w) => $w->orWhere('ip', $ip)))
            ->first();
    }

    /** In words: what this rule silences. */
    public function describe(): string
    {
        $what = Alert::typeLabel($this->type);

        return $what.($this->mailbox ? " for {$this->mailbox->email}" : '').($this->ip ? " from {$this->ip}" : '');
    }
}
