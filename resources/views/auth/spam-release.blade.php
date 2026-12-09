@extends('auth.layout')

@section('content')
    @if ($done)
        <h1>It is on its way back</h1>
        <p>The email will be in the Inbox of <strong>{{ $mailbox->email }}</strong> within a minute. The spam filter has also been told it was not spam.</p>
    @else
        <h1>Put this email back in the Inbox?</h1>
        <p>For <strong>{{ $mailbox->email }}</strong>. Only do this if you know the sender: real banks and colleagues never ask for passwords by email.</p>
        <form method="POST" action="{{ $action }}">
            @csrf
            <button type="submit">Yes, it is not spam</button>
        </form>
    @endif
@endsection
