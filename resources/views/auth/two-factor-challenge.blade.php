@extends('auth.layout')

@section('content')
    <h1>Enter your code</h1>
    <p>Open your authenticator app and type the 6-digit code for {{ config('guard.company') }} MailBosun.</p>
    <form method="POST" action="{{ route('two-factor.challenge') }}">
        @csrf
        <label for="code">Code</label>
        <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus>
        @error('code') <div class="error">{{ $message }}</div> @enderror
        <button type="submit">Continue</button>
    </form>
@endsection
