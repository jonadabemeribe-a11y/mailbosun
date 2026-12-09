<div class="space-y-3 text-sm">
    <p><strong>From:</strong> {{ $message->from_name }} &lt;{{ $message->from_address }}&gt;</p>
    @if ($message->reply_to)
        <p><strong>Replies go to:</strong> {{ $message->reply_to }}</p>
    @endif
    <p><strong>To:</strong> {{ $message->mailbox->email }} &middot; <strong>Score:</strong> {{ $message->score }} (50 or more is flagged)</p>
    <p><strong>Why it looks like phishing:</strong></p>
    <ul class="list-disc ps-5 space-y-1">
        @foreach ($message->reasons as $reason)
            <li>{{ $reason }}</li>
        @endforeach
    </ul>
</div>
