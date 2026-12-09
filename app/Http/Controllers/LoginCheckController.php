<?php

namespace App\Http\Controllers;

use App\Guard\LoginCheck;
use App\Models\Alert;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The "Yes, it was me" and "No, it wasn't me" buttons in a "Was this you?" email. The link is signed
 * and opens a confirmation first, so a mail scanner following links can never answer for the person.
 */
class LoginCheckController extends Controller
{
    public function show(Request $request, Alert $alert, string $answer, LoginCheck $check): View
    {
        abort_unless(in_array($alert->type, LoginCheck::TYPES, true), 404);

        return view('auth.login-check', ['alert' => $alert, 'answer' => $answer, 'place' => $check->place($alert), 'result' => null, 'action' => $request->fullUrl()]);
    }

    public function answer(Request $request, Alert $alert, string $answer, LoginCheck $check): View
    {
        abort_unless(in_array($alert->type, LoginCheck::TYPES, true), 404);

        return view('auth.login-check', [
            'alert' => $alert, 'answer' => $answer, 'place' => $check->place($alert), 'action' => null,
            'result' => $check->answer($alert, $answer, $request->ip()),
        ]);
    }
}
