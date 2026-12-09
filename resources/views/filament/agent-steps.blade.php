<div style="display:flex; flex-direction:column; gap:10px; font-size:13px;">
    @forelse ($steps as $number => $step)
        <div style="border:1px solid rgba(255,255,255,0.12); border-radius:8px; padding:10px 12px;">
            <div style="font-weight:700;">{{ $number + 1 }}. {{ $step['tool'] }}
                <span style="font-weight:400; opacity:0.7;">{{ json_encode($step['input'], JSON_UNESCAPED_SLASHES) }}</span>
            </div>
            <div style="margin-top:6px; white-space:pre-wrap; opacity:0.85;">{{ $step['result'] }}</div>
        </div>
    @empty
        <div>No steps recorded.</div>
    @endforelse
</div>
