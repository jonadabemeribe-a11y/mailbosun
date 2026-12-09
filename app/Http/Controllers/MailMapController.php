<?php

namespace App\Http\Controllers;

use App\Guard\Accounts;
use App\Guard\MailMapData;
use App\Mail\MapTestMail;
use App\Models\GuardAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The live mail map: the full-screen page, and what the map asks for while it is open. */
class MailMapController extends Controller
{
    public function __construct(private MailMapData $data) {}

    public function page(): View
    {
        return view('map.live-page', ['initial' => $this->data->initial()]);
    }

    /** Mail in and out since what the page last saw (asked every 2 seconds). */
    public function since(Request $request): JsonResponse
    {
        return response()->json($this->data->since((int) $request->query('in', 0), (int) $request->query('out', 0), (int) $request->query('threat', 0)));
    }

    public function routes(Request $request): JsonResponse
    {
        return response()->json($this->data->routes((int) $request->query('days', 1)));
    }

    public function replay(): JsonResponse
    {
        return response()->json($this->data->replay());
    }

    /**
     * "Send a real test email": out to an outside address, with replies going to a company mailbox,
     * so both directions can be watched on the map. Recorded under Activity.
     */
    public function testEmail(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAct(), 403, 'Viewers cannot send test emails.');
        $ours = app(Accounts::class)->domains();
        $data = $request->validate([
            'to' => ['required', 'email:rfc', 'max:190', function (string $attribute, mixed $value, \Closure $fail) use ($ours) {
                if (in_array(strtolower(substr(strrchr((string) $value, '@'), 1)), $ours, true)) {
                    $fail('Use an outside address (Gmail, Yahoo...): mail between company accounts never leaves the server, so it would not show on the map.');
                }
            }],
            'reply_to' => ['required', Rule::exists('mailboxes', 'email')->whereNull('removed_at')->where('login_suspended', false)->where('incoming_suspended', false)],
        ]);

        Mail::to($data['to'])->send(new MapTestMail($data['reply_to'], $request->user()->name));
        GuardAction::query()->create([
            'type' => 'test_email', 'payload' => ['address' => $data['to'], 'reply_to' => $data['reply_to']],
            'requested_by' => $request->user()->id, 'reason' => 'Test email from the live map',
            'status' => 'done', 'result' => "Sent to {$data['to']}; replies go to {$data['reply_to']}", 'executed_at' => now(),
        ]);

        $domain = substr(strrchr($data['to'], '@'), 1);

        return response()->json(['message' => "Sent. In a few seconds a blue line goes out to {$domain}'s mail server. Reply to it from {$data['to']} to watch the reply come in to {$data['reply_to']}."]);
    }
}
