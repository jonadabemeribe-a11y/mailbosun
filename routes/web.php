<?php

use App\Http\Controllers\AttackerController;
use App\Http\Controllers\HubController;
use App\Http\Controllers\LoginCheckController;
use App\Http\Controllers\MailMapController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\ReportPdfController;
use App\Http\Controllers\SpamReleaseController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Middleware\FullEditionOnly;
use App\Http\Middleware\RequireTwoFactor;
use App\Models\Alert;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['signed', 'throttle:signed-links'])->group(function () {
    Route::get('/set-password/{user}', [TwoFactorController::class, 'showSetPassword'])->name('password.set');
    Route::post('/set-password/{user}', [TwoFactorController::class, 'setPassword']);
});

// "Not spam" from a staff member's daily Spam digest email (no login: the link itself is the permission).
Route::middleware(['signed', 'throttle:signed-links'])->group(function () {
    Route::get('/not-spam/{mailbox}', [SpamReleaseController::class, 'show'])->name('spam.release');
    Route::post('/not-spam/{mailbox}', [SpamReleaseController::class, 'release']);
});

// "Was this you?" buttons in the email sent after an unusual sign-in (no login: the link itself is the permission).
Route::middleware(['signed', 'throttle:signed-links'])->group(function () {
    Route::get('/login-check/{alert}/{answer}', [LoginCheckController::class, 'show'])->whereIn('answer', ['yes', 'no'])->name('login-check');
    Route::post('/login-check/{alert}/{answer}', [LoginCheckController::class, 'answer'])->whereIn('answer', ['yes', 'no']);
});

// A central dashboard: servers it looks after send their status here with their own key (no login, no session).
Route::post('/hub/report', [HubController::class, 'report'])->middleware('throttle:hub')
    ->withoutMiddleware([VerifyCsrfToken::class, ValidateCsrfToken::class])->name('hub.report');

Route::middleware(['auth'])->group(function () {
    Route::get('/two-factor/setup', [TwoFactorController::class, 'showSetup'])->name('two-factor.setup');
    Route::post('/two-factor/setup', [TwoFactorController::class, 'confirmSetup'])->middleware('throttle:phone-code');
    Route::get('/two-factor', [TwoFactorController::class, 'showChallenge'])->name('two-factor.challenge');
    Route::post('/two-factor', [TwoFactorController::class, 'verifyChallenge'])->middleware('throttle:phone-code');
});

// Turning push notifications on or off for this phone or computer.
Route::middleware(['auth', RequireTwoFactor::class, 'throttle:push'])->group(function () {
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::post('/push-subscriptions/remove', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');
});

// The live mail map: the full-screen page and what it asks for while open.
Route::middleware(['auth', RequireTwoFactor::class, FullEditionOnly::class])->group(function () {
    Route::get('/live', [MailMapController::class, 'page'])->name('map.live');
    Route::middleware('throttle:map')->group(function () {
        Route::get('/map/since', [MailMapController::class, 'since'])->name('map.since');
        Route::get('/map/routes', [MailMapController::class, 'routes'])->name('map.routes');
        Route::get('/map/replay', [MailMapController::class, 'replay'])->name('map.replay');
        // The attacker card: what one address did, and blocking or unblocking it.
        Route::get('/map/attacker', [AttackerController::class, 'show'])->name('map.attacker');
        Route::post('/map/attacker/block', [AttackerController::class, 'block'])->name('map.attacker.block');
        Route::post('/map/attacker/unblock', [AttackerController::class, 'unblock'])->name('map.attacker.unblock');
    });
    // A real test email: a few per 10 minutes at most, so the button cannot hurt the server's sending reputation.
    Route::post('/map/test-email', [MailMapController::class, 'testEmail'])->middleware('throttle:test-email')->name('map.test-email');
});

// A report as a PDF (Reports page, "Download PDF").
Route::middleware(['auth', RequireTwoFactor::class, 'throttle:map'])->get('/reports/pdf', ReportPdfController::class)->name('reports.pdf');

// On-screen alerts for browsers whose push service fails (Edge on some Windows computers): the open page asks every 15 seconds.
Route::middleware(['auth', RequireTwoFactor::class, 'throttle:alerts'])->get('/alerts/latest', function (Request $request) {
    $after = (int) $request->query('after', 0);
    $alerts = Alert::query()->whereIn('severity', ['critical', 'warning'])->where('status', '!=', 'muted')->where('id', '>', $after)->latest('id')->limit(10)->get(['id', 'severity', 'title', 'action_taken']);

    return response()->json([
        'last_id' => (int) (Alert::query()->max('id') ?? 0),
        'alerts' => $after > 0 ? $alerts->reverse()->values() : [],
    ]);
})->name('alerts.latest');

// What makes MailBosun installable as an app.
Route::get('/manifest.webmanifest', fn () => response()->json([
    'id' => '/',
    'name' => config('guard.company').' MailBosun',
    'short_name' => 'MailBosun',
    'description' => 'Live email security for '.config('guard.company'),
    'start_url' => '/',
    'scope' => '/',
    'display' => 'standalone',
    'background_color' => '#020604',
    'theme_color' => '#020604',
    'icons' => [
        ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
        ['src' => '/icons/maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
])->header('Content-Type', 'application/manifest+json'))->name('pwa.manifest');
