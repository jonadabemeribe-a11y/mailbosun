<?php

namespace App\Http\Controllers;

use App\Models\GuardAction;
use App\Models\Mailbox;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The "Not spam" button in a staff member's daily Spam digest. The link is signed and
 * opens a confirmation first, so a mail scanner following links can never release anything.
 */
class SpamReleaseController extends Controller
{
    public function show(Request $request, Mailbox $mailbox): View
    {
        return view('auth.spam-release', ['mailbox' => $mailbox, 'done' => false, 'action' => $request->fullUrl()]);
    }

    public function release(Request $request, Mailbox $mailbox): View
    {
        $file = (string) $request->query('file');
        abort_unless(preg_match('/^[A-Za-z0-9._,=-]+$/', $file) === 1, 404);

        $alreadyAsked = GuardAction::query()->where('type', 'release_spam')->where('mailbox_id', $mailbox->id)
            ->where('payload->file', $file)->exists();
        if (! $alreadyAsked) {
            GuardAction::query()->create([
                'type' => 'release_spam', 'mailbox_id' => $mailbox->id, 'payload' => ['file' => $file],
                'reason' => "Not spam, from {$mailbox->email}'s daily Spam digest",
            ]);
        }

        return view('auth.spam-release', ['mailbox' => $mailbox, 'done' => true, 'action' => null]);
    }
}
