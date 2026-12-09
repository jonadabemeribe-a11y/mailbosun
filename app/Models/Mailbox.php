<?php

namespace App\Models;

use App\Guard\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** One email account on the server (e.g. john.doe@example.com), with what MailBosun knows about it. */
class Mailbox extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_shared' => 'boolean',
            'rotation_exempt' => 'boolean',
            'country_block_exempt' => 'boolean',
            'password_changed_on' => 'date',
            'oldest_unread_at' => 'datetime',
            'login_suspended' => 'boolean',
            'outgoing_suspended' => 'boolean',
            'incoming_suspended' => 'boolean',
            'locked_by_guard' => 'boolean',
            'locked_at' => 'datetime',
            'keep_unlocked_until' => 'datetime',
            'keep_unlocked_forever' => 'boolean',
            'last_reminder_on' => 'date',
            'last_login_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function localPart(): string
    {
        return strstr($this->email, '@', true) ?: $this->email;
    }

    public function logins(): HasMany
    {
        return $this->hasMany(LoginEvent::class);
    }

    public function sentMessages(): HasMany
    {
        return $this->hasMany(SentMessage::class);
    }

    public function knownCountries(): HasMany
    {
        return $this->hasMany(KnownCountry::class);
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(ConfigChange::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('removed_at');
    }

    /** Whether a person unlocked this account and asked MailBosun not to lock it again by itself (for a while, or always). */
    public function keptUnlocked(): bool
    {
        return $this->keep_unlocked_forever || ($this->keep_unlocked_until !== null && $this->keep_unlocked_until->isFuture());
    }

    /** "always" or "until 2 Dec 2026, 14:00" while kept unlocked, otherwise null. */
    public function keptUnlockedLabel(): ?string
    {
        if (! $this->keptUnlocked()) {
            return null;
        }

        return $this->keep_unlocked_forever ? 'always' : 'until '.$this->keep_unlocked_until->format('j M Y, H:i');
    }

    /** Whether the 2-month password rule applies: not shared, not exempt, and not one of the accounts locked before MailBosun. */
    public function followsPasswordRule(): bool
    {
        return ! $this->is_shared && ! $this->rotation_exempt && $this->removed_at === null
            && ! ($this->login_suspended && ! $this->locked_by_guard);
    }

    /** The day the password must be changed by: its last change plus the period, never before the rule's starting grace ends. */
    public function passwordDeadline(): Carbon
    {
        $settings = app(Settings::class);
        $graceEnds = Carbon::parse($settings->get('rotation_started_on') ?: today()->toDateString())
            ->addDays((int) $settings->get('rotation_grace_days'));
        $due = $this->password_changed_on?->copy()->addDays((int) $settings->get('rotation_days'));

        return ($due === null || $due->lt($graceEnds)) ? $graceEnds : $due;
    }

    public function passwordAgeDays(): ?int
    {
        return $this->password_changed_on ? (int) $this->password_changed_on->diffInDays(today()) : null;
    }
}
