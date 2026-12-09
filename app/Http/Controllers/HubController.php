<?php

namespace App\Http\Controllers;

use App\Guard\Hub;
use App\Models\HubServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Where servers send their status to a central dashboard. Each server proves who it is with its own
 * key (Authorization: Bearer ...); the report is checked field by field before it is kept.
 */
class HubController extends Controller
{
    public function report(Request $request, Hub $hub): JsonResponse
    {
        $server = HubServer::findByToken((string) $request->bearerToken());
        if ($server === null) {
            return response()->json(['message' => 'Unknown key.'], 401);
        }

        $report = $request->validate([
            'company' => ['required', 'string', 'max:120'],
            'domain' => ['nullable', 'string', 'max:190'],
            'url' => ['nullable', 'url:http,https', 'max:255'],
            'version' => ['nullable', 'string', 'max:40'],
            'score' => ['required', 'integer', 'between:0,100'],
            'grade' => ['required', 'in:A,B,C,D,E,F'],
            'alerts' => ['required', 'array:critical,warnings,open'],
            'alerts.critical' => ['required', 'integer', 'min:0'],
            'alerts.warnings' => ['required', 'integer', 'min:0'],
            'alerts.open' => ['present', 'array', 'max:5'],
            'alerts.open.*' => ['array:id,severity,title,at'],
            'alerts.open.*.id' => ['required', 'integer'],
            'alerts.open.*.severity' => ['required', 'in:critical,warning'],
            'alerts.open.*.title' => ['required', 'string', 'max:210'],
            'alerts.open.*.at' => ['required', 'date'],
            'watcher' => ['nullable', 'string', 'max:120'],
            'health_failing' => ['present', 'array', 'max:10'],
            'health_failing.*' => ['string', 'max:120'],
            'today' => ['required', 'array:mail_in,failed_logins,phishing'],
            'today.*' => ['integer', 'min:0'],
            'blocked_ips' => ['required', 'integer', 'min:0'],
            'mailboxes' => ['required', 'integer', 'min:0'],
            'locked' => ['required', 'integer', 'min:0'],
        ]);

        $hub->receive($server, $report, $request->ip());

        return response()->json(['ok' => true]);
    }
}
