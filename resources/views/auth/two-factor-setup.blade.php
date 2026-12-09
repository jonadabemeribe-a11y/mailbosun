@extends('auth.layout')

@section('content')
    <h1>Set up your authenticator app</h1>
    <p>Open Google Authenticator or Microsoft Authenticator on your phone, tap <strong>+</strong>, and scan this code. From now on each login asks for the 6-digit code it shows.</p>
    <div class="qr">{!! $svg !!}</div>
    <p style="font-size: 13px;">Can't scan? Enter this key in the app instead: <code>{{ $secret }}</code></p>
    <form method="POST" action="{{ route('two-factor.setup') }}">
        @csrf
        <label for="code">The 6-digit code the app shows now</label>
        <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus>
        @error('code') <div class="error">{{ $message }}</div> @enderror
        <button type="submit">Confirm</button>
    </form>
    <p style="font-size: 13px;">The phone code is required for everyone: without it, anyone who learns your password could lock or unlock staff email. Lost your phone? Ask an admin to reset your phone code on the Users page.</p>
    <form method="POST" action="{{ route('filament.guard.auth.logout') }}" style="margin-top: 10px;">
        @csrf
        <button type="submit" style="background: transparent; color: #8fd9b3; border: 1px solid rgba(0,255,156,.3); box-shadow: none;">Log out</button>
    </form>
@endsection
