<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * A change the AI agent wants but may not make alone (it affects staff or cannot easily be undone).
 * Nothing happens until a person approves it; approving hands it to the server runner as a normal action.
 */
class AgentProposal extends Model
{
    /** What the agent may propose, in words. All but close_alert are carried out by the runner as a GuardAction. */
    public const ACTIONS = [
        'lock' => 'Lock account',
        'unlock' => 'Unlock account',
        'kick' => 'Log out everywhere',
        'stop_receiving' => 'Stop receiving mail',
        'suspend_all' => 'Suspend completely',
        'remove_forwarder' => 'Remove forwarder',
        'block_ip' => 'Block address for good',
        'close_alert' => 'Close critical alert',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'decided_at' => 'datetime'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class, 'agent_run_id');
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(Alert::class);
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function guardAction(): BelongsTo
    {
        return $this->belongsTo(GuardAction::class);
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', 'pending');
    }

    /** What it is about: the account, the address or the alert. */
    public function target(): string
    {
        return $this->mailbox?->email ?? ($this->payload['ip'] ?? ($this->alert_id ? "Alert #{$this->alert_id}" : '-'));
    }

    /** Carries the proposal out as the person who approved it. */
    public function approve(User $user): void
    {
        if ($this->status !== 'pending') {
            throw new RuntimeException('This proposal was already decided.');
        }

        $reason = "Approved AI agent proposal #{$this->id}: {$this->reason}";
        if ($this->action === 'close_alert') {
            $this->alert?->update(['status' => 'resolved', 'resolved_by' => $user->id, 'resolved_at' => now(), 'action_taken' => mb_substr($reason, 0, 1000)]);
        } else {
            $payload = (array) $this->payload;
            if ($this->action === 'block_ip') {
                $payload['for'] = 'good';
            }
            $action = GuardAction::create([
                'type' => $this->action,
                'mailbox_id' => $this->mailbox_id,
                'payload' => $payload,
                'reason' => mb_substr($reason, 0, 1000),
                'requested_by' => $user->id,
            ]);
            $this->guard_action_id = $action->id;
        }

        $this->forceFill(['status' => 'approved', 'decided_by' => $user->id, 'decided_at' => now()])->save();
    }

    public function reject(User $user): void
    {
        $this->forceFill(['status' => 'rejected', 'decided_by' => $user->id, 'decided_at' => now()])->save();
    }
}
