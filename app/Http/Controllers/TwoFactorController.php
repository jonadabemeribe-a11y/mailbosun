<?php

namespace App\Http\Controllers;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PragmaRX\Google2FA\Google2FA;

/** Setting a password from the emailed link, setting up the authenticator app, and the code asked at each login. */
class TwoFactorController extends Controller
{
    public function __construct(private Google2FA $google2fa) {}

    public function showSetPassword(Request $request, User $user): View
    {
        abort_unless(hash_equals($user->passwordVersion(), (string) $request->query('v')), 403, 'This link has already been used.');

        return view('auth.set-password', ['user' => $user, 'action' => $request->fullUrl()]);
    }

    public function setPassword(Request $request, User $user): RedirectResponse
    {
        abort_unless(hash_equals($user->passwordVersion(), (string) $request->query('v')), 403, 'This link has already been used.');
        $request->validate(['password' => ['required', 'string', 'min:12', 'confirmed']]);
        $user->forceFill(['password' => $request->input('password')])->save();

        return redirect('/login')->with('status', 'Password set. Log in with it now.');
    }

    public function showSetup(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($user->hasTwoFactor()) {
            return redirect()->route('two-factor.challenge');
        }
        if ($user->two_factor_secret === null) {
            $user->forceFill(['two_factor_secret' => $this->google2fa->generateSecretKey(32)])->save();
        }

        $uri = $this->google2fa->getQRCodeUrl(config('guard.company').' MailBosun', $user->email, $user->two_factor_secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220), new SvgImageBackEnd)))->writeString($uri);

        return view('auth.two-factor-setup', ['svg' => $svg, 'secret' => $user->two_factor_secret]);
    }

    public function confirmSetup(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();
        if ($user->two_factor_secret === null || ! $this->google2fa->verifyKey($user->two_factor_secret, $request->input('code'), 1)) {
            return back()->withErrors(['code' => 'That code is not right. Check the time on your phone and try the newest code.']);
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $request->session()->regenerate();
        $request->session()->put('two_factor_passed', $user->id);

        return redirect('/');
    }

    public function showChallenge(Request $request): View|RedirectResponse
    {
        return $request->user()->hasTwoFactor() ? view('auth.two-factor-challenge') : redirect()->route('two-factor.setup');
    }

    public function verifyChallenge(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();
        if (! $user->hasTwoFactor() || ! $this->google2fa->verifyKey($user->two_factor_secret, $request->input('code'), 1)) {
            return back()->withErrors(['code' => 'That code is not right. Try the newest code in your authenticator app.']);
        }

        $request->session()->regenerate();
        $request->session()->put('two_factor_passed', $user->id);

        return redirect()->intended('/');
    }
}
