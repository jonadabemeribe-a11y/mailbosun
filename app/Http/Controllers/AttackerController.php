<?php

namespace App\Http\Controllers;

use App\Guard\AttackerProfile;
use App\Models\GuardAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The attacker card on the live map: what one attacking address did, and Block / Unblock buttons.
 * Blocking is carried out by the watcher on the server (within about 2 seconds); this waits for the
 * result so the card can say what really happened.
 */
class AttackerController extends Controller
{
    public function show(Request $request, AttackerProfile $profile): JsonResponse
    {
        $ip = $this->ip($request);

        return response()->json([...$profile->for($ip), 'canAct' => $request->user()->canAct()]);
    }

    public function block(Request $request, AttackerProfile $profile): JsonResponse
    {
        abort_unless($request->user()->canAct(), 403, 'Viewers cannot block addresses.');
        $ip = $this->ip($request);
        $for = $request->validate(['for' => ['required', 'in:day,week,forever']])['for'];
        $label = ['day' => '24 hours', 'week' => '7 days', 'forever' => 'good'][$for];

        return $this->carryOut(GuardAction::request('block_ip', null, ['ip' => $ip, 'for' => $for], "Blocked for {$label} from the live map"), $ip, $profile);
    }

    public function unblock(Request $request, AttackerProfile $profile): JsonResponse
    {
        abort_unless($request->user()->canAct(), 403, 'Viewers cannot unblock addresses.');
        $ip = $this->ip($request);

        return $this->carryOut(GuardAction::request('unblock_ip', null, ['ip' => $ip], 'Unblocked from the live map'), $ip, $profile);
    }

    private function carryOut(GuardAction $action, string $ip, AttackerProfile $profile): JsonResponse
    {
        $deadline = microtime(true) + (float) config('guard.action_wait_seconds');
        while (microtime(true) < $deadline && in_array($action->fresh()->status, ['pending', 'running'], true)) {
            usleep(300_000);
        }
        $action->refresh();
        $message = match ($action->status) {
            'done' => $action->result,
            'failed' => 'Not done: '.$action->result,
            default => 'Sent to the server: it will be done within a minute (see Activity).',
        };

        return response()->json(['ok' => $action->status !== 'failed', 'message' => $message, 'attacker' => [...$profile->for($ip), 'canAct' => true]]);
    }

    private function ip(Request $request): string
    {
        $ip = (string) $request->input('ip');
        abort_unless((bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE), 422, 'Not a public IP address.');

        return $ip;
    }
}
