@extends('auth.layout')

@section('content')
    @if ($result === null)
        @if ($answer === 'yes')
            <h1>Confirm it was you</h1>
            <p>The sign-in to <strong>{{ $alert->mailbox?->email }}</strong> from <strong>{{ $place }}</strong> was you, for example while travelling or using a VPN.</p>
            <form method="POST" action="{{ $action }}">
                @csrf
                <button type="submit">Yes, it was me</button>
            </form>
        @else
            <h1>It wasn't you?</h1>
            <p>Someone signed in to <strong>{{ $alert->mailbox?->email }}</strong> from <strong>{{ $place }}</strong>. Tell the ICT team and your account is secured straight away.</p>
            <form method="POST" action="{{ $action }}">
                @csrf
                <button type="submit" style="background:#f87171; color:#1f0606;">No, it wasn't me</button>
            </form>
        @endif
    @elseif ($result['answer'] === 'no')
        <h1>Thank you, the ICT team has been told</h1>
        @if ($result['locked'])
            <p>Your account is being locked and signed out everywhere, within a minute. Your email still arrives; the ICT team will help you choose a new password.</p>
        @else
            <p>The ICT team will contact you to change your password. Until then, do not open unexpected links or attachments.</p>
        @endif
        @if ($result['blocked'])
            <p>The address the sign-in came from is being blocked too.</p>
        @endif
        <p>If you use the same password anywhere else (bank, social media), change it there too.</p>
    @else
        <h1>Thank you</h1>
        <p>Noted: the sign-in from <strong>{{ $place }}</strong> was you. Nothing else to do.</p>
    @endif
@endsection
