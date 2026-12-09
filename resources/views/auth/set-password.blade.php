@extends('auth.layout')

@section('content')
    <h1>Choose your password</h1>
    <p>For {{ $user->email }}. At least 12 characters; a short sentence works well.</p>
    <form method="POST" action="{{ $action }}">
        @csrf
        <label for="password">New password</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required minlength="12" autofocus>
        <label for="password_confirmation">Type it again</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required minlength="12">
        @error('password') <div class="error">{{ $message }}</div> @enderror
        <button type="submit">Save password</button>
    </form>
@endsection
