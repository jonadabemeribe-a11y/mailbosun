{{-- The live mail map, shared by the dashboard ($page = false) and the full-screen page ($page = true). --}}
<style>
    .mgl { --mgl-bg: #070c18; --mgl-panel: rgba(13, 20, 36, .92); --mgl-line: rgba(148, 163, 184, .14); --mgl-text: #e2e8f0; --mgl-muted: #8b98ad; --mgl-land: #1c2840; --mgl-border: #070c18; color: var(--mgl-text); }
    .mgl * { box-sizing: border-box; }
    .mgl [x-cloak] { display: none !important; }
    .mgl-top { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; font-size: 13px; }
    .mgl-row1, .mgl-row2 { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; width: 100%; }
    .mgl-top { flex-direction: column; align-items: stretch; gap: 10px; }
    .mgl-stats { display: flex; flex-wrap: wrap; align-items: stretch; gap: 8px; }
    .mgl-group { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; padding: 5px 11px; min-height: 36px; border-radius: 10px; border: 1px solid var(--mgl-line); background: rgba(255, 255, 255, .025); font-size: 12.5px; }
    .mgl-group b { font-size: 15px; }
    .mgl-group.threat { border-color: rgba(255, 45, 120, .28); background: rgba(255, 45, 120, .05); }
    .mgl-g { font-size: 10.5px; font-weight: 800; letter-spacing: .1em; color: var(--mgl-muted); padding-right: 2px; }
    .mgl-group svg { display: block; }
    .mgl-period { align-self: center; font-size: 11.5px; color: var(--mgl-muted); }
    /* Everything drawn over the map lives in the stage: the part of the screen where the map is visible. */
    .mgl-stage { position: absolute; inset: 0; pointer-events: none; z-index: 10; }
    .mgl-stage > * { pointer-events: auto; }
    .mgl-stage .mgl-ctl { top: 12px; right: 12px; }
    .mgl-stage .mgl-legend { left: 12px; bottom: 12px; max-width: calc(100% - 24px); }
    .mgl-stage .mgl-banner, .mgl-stage .mgl-quiet { top: 12px; }
    .mgl-stage .mgl-quiet { pointer-events: none; }
    .mgl-stage .mgl-alert { top: 52px; }
    /* Globe view: the canvas replaces the flat map; the small whole-world map sits above the per-minute chart. */
    .mgl-globe { position: absolute; inset: 0; display: none; touch-action: none; cursor: grab; }
    .mgl-globe:active { cursor: grabbing; }
    .mgl.globe .mgl-globe { display: block; }
    .mgl.globe .mgl-map svg { visibility: hidden; }
    .mgl.globe .mgl-map { background: radial-gradient(circle at 50% 50%, #0f1b30 0%, var(--mgl-bg) 70%); }
    .mgl-radarbox { display: none; position: absolute; right: 12px; bottom: 62px; width: 230px; padding: 7px; border-radius: 12px; background: rgba(10, 12, 16, .88); border: 1px solid var(--mgl-line); }
    .mgl.globe .mgl-radarbox { display: block; }
    .mgl-radarbox header { display: flex; justify-content: space-between; font-size: 10px; font-weight: 800; letter-spacing: .1em; color: var(--mgl-muted); margin-bottom: 5px; }
    .mgl-radarbox canvas { display: block; width: 100%; height: auto; cursor: pointer; border-radius: 6px; }
    @media (max-width: 900px) { .mgl-radarbox { width: 150px; bottom: 12px; } .mgl-radarbox header { display: none; } }
    .mgl-stage .mgl-rate { position: absolute; right: 12px; bottom: 12px; flex-wrap: nowrap; white-space: nowrap; background: rgba(10, 12, 16, .88); }
    .mgl-card .mgl-group { gap: 3px 8px; padding: 5px 9px; font-size: 12px; }
    .mgl-card .mgl-group b { font-size: 14px; }
    .mgl-card .mgl-chip, .mgl-page .mgl-chip.st { padding: 5px 9px; min-height: 30px; font-size: 11.5px; }
    .mgl-stage .mgl-legend { max-width: calc(100% - 330px); }
    @media (max-width: 1500px) and (min-width: 901px) {
        .mgl-brand > span { display: none; }
        .mgl-modes button, .mgl-seg button { padding: 7px 8px; font-size: 12px; }
        .mgl-action { padding: 7px 10px; font-size: 12px; }
        .mgl-group { gap: 3px 8px; padding: 5px 9px; font-size: 12px; }
    }
    .mgl-live { display: inline-flex; align-items: center; gap: 7px; font-weight: 800; letter-spacing: .06em; font-size: 12.5px; }
    .mgl-live i { width: 9px; height: 9px; border-radius: 99px; background: #ef4444; box-shadow: 0 0 0 0 rgba(239, 68, 68, .7); animation: mgl-pulse 1.6s infinite; }
    .mgl-live.off i { background: #94a3b8; animation: none; }
    @keyframes mgl-pulse { 70% { box-shadow: 0 0 0 9px rgba(239, 68, 68, 0); } 100% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); } }
    .mgl-clockface { font-variant-numeric: tabular-nums; color: var(--mgl-muted); font-size: 12.5px; }
    .mgl-counts { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 4px 11px; font-size: 12.5px; }
    .mgl-counts b { font-size: 15px; }
    .mgl-counts .dir { font-size: 11px; font-weight: 800; letter-spacing: .08em; color: var(--mgl-muted); margin-left: 4px; }
    .mgl-dot { width: 9px; height: 9px; border-radius: 99px; display: inline-block; margin-right: 4px; }
    .mgl-spark { display: inline-flex; align-items: center; gap: 8px; font-size: 11.5px; color: var(--mgl-muted); }
    .mgl-spark svg { display: block; }
    .mgl-busy { color: #f87171; font-weight: 800; }
    .mgl-modes, .mgl-seg { display: inline-flex; border: 1px solid var(--mgl-line); border-radius: 10px; overflow: hidden; background: rgba(0, 0, 0, .25); }
    .mgl-modes button, .mgl-seg button { padding: 8px 10px; min-height: 36px; font-size: 12.5px; font-weight: 600; color: var(--mgl-muted); background: transparent; border: 0; cursor: pointer; font-family: inherit; white-space: nowrap; }
    .mgl-modes button.on, .mgl-seg button.on { background: #38bdf8; color: #04101f; }
    .mgl-controls { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .mgl-action { display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 8px 12px; min-height: 36px; border-radius: 10px; border: 1px solid rgba(56, 189, 248, .45); color: #7dd3fc; background: rgba(56, 189, 248, .1); font-size: 12.5px; font-weight: 700; text-decoration: none; cursor: pointer; font-family: inherit; white-space: nowrap; }
    .mgl-action.plain { border-color: var(--mgl-line); color: var(--mgl-text); background: rgba(0, 0, 0, .25); }
    .mgl-action.on { border-color: #facc15; color: #facc15; background: rgba(250, 204, 21, .1); }
    .mgl-map { position: relative; overflow: hidden; background: var(--mgl-bg); }
    .mgl-map svg { display: block; width: 100%; height: 100%; cursor: grab; }
    .mgl-feed { display: flex; flex-direction: column; background: var(--mgl-panel); border: 1px solid var(--mgl-line); border-radius: 14px; overflow: hidden; }
    .mgl-feed header { display: flex; align-items: center; gap: 8px; padding: 10px 12px; border-bottom: 1px solid var(--mgl-line); font-size: 13px; font-weight: 700; }
    .mgl-tabs { margin-left: auto; display: inline-flex; gap: 4px; }
    .mgl-tabs button { padding: 4px 8px; border-radius: 7px; border: 1px solid var(--mgl-line); background: transparent; color: var(--mgl-muted); font-size: 11.5px; font-weight: 700; cursor: pointer; font-family: inherit; }
    .mgl-tabs button.on { background: #38bdf8; color: #04101f; border-color: #38bdf8; }
    .mgl-feed ol { list-style: none; margin: 0; padding: 0; overflow-y: auto; flex: 1; }
    .mgl-item { display: block; padding: 9px 12px; border-bottom: 1px solid var(--mgl-line); border-left: 3px solid transparent; text-decoration: none; color: inherit; }
    .mgl-item:hover, .mgl-item.hl { background: rgba(255, 255, 255, .05); }
    .mgl-item.danger { background: rgba(255, 59, 48, .1); }
    .mgl-item.fresh { animation: mgl-in 1.2s ease-out; }
    @keyframes mgl-in { from { background: rgba(0, 230, 138, .22); transform: translateX(10px); } to { transform: none; } }
    .mgl-row { display: flex; align-items: center; gap: 7px; font-size: 12.5px; min-width: 0; }
    .mgl-time { font-variant-numeric: tabular-nums; color: var(--mgl-muted); }
    .mgl-way { font-size: 10.5px; font-weight: 800; letter-spacing: .06em; padding: 2px 6px; border-radius: 5px; white-space: nowrap; }
    .mgl-way.in { background: rgba(16, 185, 129, .15); color: #34d399; }
    .mgl-way.out { background: rgba(56, 189, 248, .15); color: #7dd3fc; }
    .mgl-way.threat { background: rgba(255, 45, 120, .16); color: #ff7aa8; }
    .mgl-way.test { background: rgba(250, 204, 21, .15); color: #facc15; }
    .mgl-ellip { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
    .mgl-flag { width: 16px; height: 12px; border-radius: 2px; flex: none; box-shadow: 0 0 0 1px rgba(255, 255, 255, .2); }
    .mgl-pill { margin-left: auto; font-size: 11px; font-weight: 700; padding: 2px 7px; border-radius: 99px; color: #fff; white-space: nowrap; }
    .mgl-sub { font-size: 12.5px; margin-top: 3px; }
    .mgl-path { font-size: 12px; color: var(--mgl-muted); margin-top: 2px; }
    .mgl-ctl { position: absolute; right: 12px; z-index: 10; display: flex; flex-direction: column; gap: 6px; }
    .mgl-btn { width: 38px; height: 38px; border-radius: 9px; background: rgba(15, 23, 42, .88); color: #fff; border: 1px solid rgba(255, 255, 255, .15); font-weight: 700; cursor: pointer; font-family: inherit; }
    .mgl-legend { position: absolute; left: 12px; bottom: 12px; z-index: 10; display: flex; gap: 6px; flex-wrap: wrap; max-width: calc(100% - 24px); }
    .mgl-chip { display: inline-flex; align-items: center; gap: 4px; padding: 6px 10px; min-height: 32px; border-radius: 99px; background: rgba(10, 12, 16, .85); color: #fff; font-size: 12px; border: 1px solid rgba(255, 255, 255, .12); cursor: pointer; font-family: inherit; }
    .mgl-chip.big { font-weight: 800; }
    .mgl-chip.off { opacity: .4; text-decoration: line-through; }
    .mgl-banner { position: absolute; left: 50%; transform: translateX(-50%); z-index: 10; padding: 6px 14px; border-radius: 99px; background: rgba(10, 12, 16, .88); color: #fff; font-size: 12.5px; font-weight: 700; white-space: nowrap; border: 1px solid var(--mgl-line); max-width: calc(100% - 120px); overflow: hidden; text-overflow: ellipsis; }
    .mgl-alert { position: absolute; left: 50%; transform: translateX(-50%); z-index: 12; display: block; max-width: min(640px, calc(100% - 120px)); padding: 10px 18px; border-radius: 12px; font-size: 13.5px; font-weight: 800; text-decoration: none; color: #fff; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; box-shadow: 0 8px 24px rgba(0, 0, 0, .5); animation: mgl-alert 1s ease-in-out 3; }
    .mgl-alert.danger { background: #b91c1c; border: 1px solid #fca5a5; }
    .mgl-alert.block { background: #0f766e; border: 1px solid #5eead4; }
    @keyframes mgl-alert { 50% { transform: translateX(-50%) scale(1.04); } }
    .mgl-tip { position: absolute; z-index: 20; pointer-events: none; max-width: 300px; padding: 8px 12px; border-radius: 9px; background: rgba(10, 12, 16, .96); color: #fff; font-size: 12px; line-height: 1.5; box-shadow: 0 4px 12px rgba(0, 0, 0, .35); border: 1px solid var(--mgl-line); }
    .mgl-quiet { position: absolute; left: 50%; top: 14px; transform: translateX(-50%); width: min(560px, calc(100% - 120px)); margin: 0; font-size: 12.5px; color: var(--mgl-muted); pointer-events: none; text-align: center; }
    .mgl-paused { position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); z-index: 11; padding: 10px 18px; border-radius: 12px; background: rgba(10, 12, 16, .9); border: 1px solid var(--mgl-line); font-weight: 800; pointer-events: none; }
    .mgl-signedout { position: absolute; inset: 0; z-index: 50; display: grid; place-items: center; background: rgba(7, 9, 11, .8); }
    .mgl-signedout div { padding: 22px 26px; border-radius: 14px; background: #0f182b; border: 1px solid rgba(255, 255, 255, .14); text-align: center; }
    .mgl-testwrap { position: relative; }
    .mgl-testpanel { position: absolute; right: 0; top: calc(100% + 8px); z-index: 40; width: 340px; max-width: calc(100vw - 24px); padding: 14px; border-radius: 12px; background: #0f182b; border: 1px solid rgba(255, 255, 255, .14); box-shadow: 0 12px 30px rgba(0, 0, 0, .5); font-size: 12.5px; }
    .mgl-testpanel h5 { margin: 0 0 8px; font-size: 13px; font-weight: 800; }
    .mgl-testpanel p { margin: 8px 0 0; color: var(--mgl-muted); line-height: 1.5; }
    .mgl-testpanel hr { border: 0; border-top: 1px solid var(--mgl-line); margin: 14px 0; }
    .mgl-testpanel label { display: block; margin: 8px 0 4px; color: var(--mgl-muted); }
    .mgl-testpanel input, .mgl-testpanel select { width: 100%; padding: 9px 10px; border-radius: 8px; border: 1px solid rgba(255, 255, 255, .14); background: #070c18; color: var(--mgl-text); font: inherit; font-size: 16px; }
    .mgl-testpanel .mgl-action { width: 100%; margin-top: 10px; }
    .mgl-testpanel .mgl-action[disabled] { opacity: .6; cursor: wait; }
    .mgl-testmsg { color: #34d399 !important; }
    .mgl-testmsg.bad { color: #f87171 !important; }
    .mgl-plane { transition: none; }

    /* On the dashboard: map and feed side by side. */
    .mgl-card .mgl-top { margin-bottom: 12px; }
    .mgl-card .mgl-body { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 12px; }
    .mgl-card .mgl-map { height: 580px; border-radius: 14px; border: 1px solid var(--mgl-line); }
    .mgl-card .mgl-feed { height: 580px; }
    @media (max-width: 1023px) { .mgl-card .mgl-body { grid-template-columns: 1fr; } .mgl-card .mgl-map { height: 440px; } .mgl-card .mgl-feed { height: 400px; } }
    @media (max-width: 640px) { .mgl-card .mgl-map { height: 340px; } .mgl-modes { width: 100%; } .mgl-modes button { flex: 1; padding: 7px 4px; } .mgl-card .mgl-legend .st { display: none; } .mgl-testwrap { position: static; } .mgl-testpanel { left: 12px; right: 12px; width: auto; } }

    /* The full-screen page: the map fills the screen, everything else floats on it. */
    .mgl-page { position: fixed; inset: 0; background: var(--mgl-bg); }
    .mgl-page .mgl-map { position: absolute; inset: 0; }
    .mgl-page .mgl-top { position: absolute; left: 0; right: 0; top: 0; z-index: 15; padding: 12px 16px 12px; background: rgba(7, 9, 11, .94); border-bottom: 1px solid var(--mgl-line); }
    .mgl-page .mgl-feed { position: absolute; right: 14px; top: calc(var(--mgl-head, 110px) + 12px); bottom: 14px; width: 370px; z-index: 12; backdrop-filter: blur(6px); }
    .mgl-page .mgl-stage { top: var(--mgl-head, 110px); right: 398px; }
    .mgl-page.nofeed .mgl-stage { right: 0; }
    .mgl-page.tv .mgl-alert { font-size: 16px; }
    .mgl-page.nofeed .mgl-feed { display: none; }
    .mgl-brand { display: inline-flex; align-items: center; gap: 8px; font-weight: 800; letter-spacing: .06em; font-size: 13px; }
    .mgl-brand img { width: 28px; height: 28px; }
    .mgl-brand b { color: #7dd3fc; }
    .mgl-spacer { flex: 1; }
    /* TV mode: only the essentials until the mouse moves. */
    .mgl-page.tv.asleep { cursor: none; }
    .mgl-page.tv.asleep .mgl-modes, .mgl-page.tv.asleep .mgl-controls, .mgl-page.tv.asleep .mgl-ctl, .mgl-page.tv.asleep .mgl-legend { display: none; }
    @media (max-width: 900px) {
        .mgl-page .mgl-top { padding: 10px; gap: 8px; }
        .mgl-page .mgl-stage, .mgl-page.nofeed .mgl-stage { right: 0; bottom: calc(36vh + 16px); }
        .mgl-page.nofeed .mgl-stage { bottom: 0; }
        .mgl-modes { width: 100%; } .mgl-modes button { flex: 1; padding: 7px 4px; }
        .mgl-group { padding: 5px 9px; gap: 3px 9px; }
        .mgl-page .mgl-feed { left: 8px; right: 8px; top: auto; bottom: 8px; width: auto; height: 36vh; }
        .mgl-page .mgl-legend { display: none; }
        .mgl-hide-sm { display: none !important; }
        .mgl-testwrap { position: static; } .mgl-testpanel { left: 12px; right: 12px; width: auto; }
    }

    /* The attacker card: opens when an attack is clicked. */
    .mgl-attacker { position: absolute; left: 12px; top: 12px; z-index: 30; width: 340px; max-width: calc(100% - 24px); max-height: calc(100% - 24px); overflow-y: auto; padding: 14px 16px; border-radius: 14px; background: #0f182b; border: 1px solid rgba(255, 45, 120, .45); box-shadow: 0 14px 34px rgba(0, 0, 0, .6); font-size: 12.5px; line-height: 1.5; }
    .mgl-attacker h5 { display: flex; align-items: center; gap: 8px; margin: 0; font-size: 15px; font-weight: 800; font-variant-numeric: tabular-nums; }
    .mgl-attacker .x { margin-left: auto; width: 28px; height: 28px; border-radius: 8px; border: 1px solid var(--mgl-line); background: transparent; color: var(--mgl-muted); cursor: pointer; font-size: 15px; }
    .mgl-attacker .where { color: var(--mgl-muted); margin-top: 2px; }
    .mgl-attacker dl { display: grid; grid-template-columns: auto 1fr; gap: 3px 12px; margin: 12px 0 0; }
    .mgl-attacker dt { color: var(--mgl-muted); }
    .mgl-attacker dd { margin: 0; text-align: right; font-weight: 700; font-variant-numeric: tabular-nums; }
    .mgl-attacker .hot { color: #ff7aa8; }
    .mgl-attacker .warn { margin-top: 10px; padding: 8px 10px; border-radius: 9px; background: rgba(239, 68, 68, .14); border: 1px solid rgba(239, 68, 68, .4); color: #fecaca; font-weight: 700; }
    .mgl-attacker .state { margin-top: 10px; padding: 8px 10px; border-radius: 9px; background: rgba(45, 212, 191, .1); border: 1px solid rgba(45, 212, 191, .35); color: #99f6e4; }
    .mgl-attacker ul { list-style: none; margin: 4px 0 0; padding: 0; }
    .mgl-attacker li { display: flex; justify-content: space-between; gap: 8px; padding: 2px 0; border-bottom: 1px dashed var(--mgl-line); }
    .mgl-attacker .sub { margin-top: 12px; font-size: 10.5px; font-weight: 800; letter-spacing: .1em; color: var(--mgl-muted); }
    .mgl-attacker .acts { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 12px; }
    .mgl-attacker .acts .mgl-action { flex: 1; padding: 7px 8px; font-size: 12px; }
    .mgl-attacker .acts .mgl-action.danger { border-color: rgba(239, 68, 68, .55); color: #fca5a5; background: rgba(239, 68, 68, .1); }
    .mgl-attacker .links { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 10px; }
    .mgl-attacker .links a { color: #38bdf8; text-decoration: none; font-weight: 700; }
    .mgl-attacker .msg { margin-top: 10px; color: #34d399; font-weight: 700; }
    .mgl-attacker .msg.bad { color: #f87171; }
</style>

<div wire:ignore class="mgl {{ $page ? 'mgl-page' : 'mgl-card' }}" :class="{ nofeed: !feedOpen, tv: tv, asleep: tv && !uiAwake, globe: view === 'globe' }"
     x-data="mailLiveMap(@js($initial), @js(['page' => $page, 'since' => route('map.since'), 'routes' => route('map.routes'), 'replay' => route('map.replay'), 'testEmail' => route('map.test-email'), 'attacker' => route('map.attacker'), 'attackerBlock' => route('map.attacker.block'), 'attackerUnblock' => route('map.attacker.unblock'), 'csrf' => csrf_token()]))"
     x-on:keydown.escape.window="attacker = null">
    {{-- Header, row 1: who and when, the view, the buttons. Row 2: the last hour's numbers. --}}
    <div class="mgl-top" x-ref="top">
        <div class="mgl-row1">
            @if ($page)
                <span class="mgl-brand"><img src="/images/mailbosun-mark.svg" alt=""><span><b>MAIL</b>BOSUN</span></span>
            @endif
            <span class="mgl-live" :class="mode === 'live' && !paused ? '' : 'off'"><i></i><span x-text="paused ? 'PAUSED' : (mode === 'live' ? 'LIVE' : (mode === 'replay' ? 'REPLAY' : 'ROUTES'))"></span></span>
            <span class="mgl-clockface" x-text="now"></span>
            <div class="mgl-modes" role="tablist">
                <button type="button" :class="mode === 'live' && 'on'" x-on:click="setMode('live')">Live</button>
                <button type="button" :class="mode === 'replay' && 'on'" x-on:click="setMode('replay')">Replay 24h</button>
                <button type="button" :class="mode === 'routes' && days === 1 && 'on'" x-on:click="setMode('routes', 1)">Routes 24h</button>
                <button type="button" :class="mode === 'routes' && days === 7 && 'on'" x-on:click="setMode('routes', 7)">7 days</button>
                <button type="button" :class="mode === 'routes' && days === 30 && 'on'" x-on:click="setMode('routes', 30)">30 days</button>
            </div>
            <div class="mgl-seg" title="Globe or flat map">
                <button type="button" :class="view === 'globe' && 'on'" x-on:click="setView('globe')">🌍 Globe</button>
                <button type="button" :class="view === 'flat' && 'on'" x-on:click="setView('flat')">🗺 Flat</button>
            </div>
            <span class="mgl-spacer"></span>
            <div class="mgl-controls">
                <button type="button" class="mgl-action plain" :class="paused && 'on'" x-on:click="togglePause()" :title="'Pause or carry on' + (@js($page) ? ' (Space)' : '')" x-text="paused ? '▶ Play' : '⏸ Pause'"></button>
                <div class="mgl-seg mgl-hide-sm" title="Speed">
                    <template x-for="v in [0.5, 1, 2]" :key="v">
                        <button type="button" :class="speed === v && 'on'" x-on:click="setSpeed(v)" x-text="v + '×'"></button>
                    </template>
                </div>
                <button type="button" class="mgl-action plain mgl-hide-sm" x-show="view === 'globe'" :class="follow && 'on'" x-on:click="toggleFollow()" title="Turn the globe towards threats on its own">🎯 Follow</button>
                <button type="button" class="mgl-action plain mgl-hide-sm" x-show="view === 'globe'" :class="spin && 'on'" x-on:click="spin = !spin" title="Turn the globe slowly when nobody is touching it">↻ Spin</button>
                <button type="button" class="mgl-action plain mgl-hide-sm" :class="sound && 'on'" x-on:click="toggleSound()" :title="sound ? 'Sounds on: a tick for refused mail, an alarm for phishing and viruses' : 'Sounds off'" x-text="sound ? '🔊' : '🔈'"></button>
                <div class="mgl-testwrap" x-on:click.outside="testOpen = false">
                    <button type="button" class="mgl-action plain" x-on:click="testOpen = !testOpen" :aria-expanded="testOpen">🧪 Test</button>
                    <div class="mgl-testpanel" x-show="testOpen" x-cloak x-transition.opacity>
                        <h5>Watch mail move</h5>
                        <button type="button" class="mgl-action" x-on:click="simulate()">▶ Simulate traffic</button>
                        <p>Plays 14 pretend emails and attacks of every kind, coming in and going out, so you can see how each one moves. They are marked TEST. Nothing is sent or saved.</p>
                        <hr>
                        <h5>Send a real test email</h5>
                        <label for="mgl-test-to-{{ $page ? 'p' : 'd' }}">To (an outside address, e.g. your Gmail)</label>
                        <input id="mgl-test-to-{{ $page ? 'p' : 'd' }}" class="mgl-test-to" type="email" x-model="testTo" placeholder="you@gmail.com">
                        <label for="mgl-test-reply-{{ $page ? 'p' : 'd' }}">Replies come back to</label>
                        <select id="mgl-test-reply-{{ $page ? 'p' : 'd' }}" class="mgl-test-reply" x-model="testReplyTo">
                            <template x-for="box in testMailboxes" :key="box"><option :value="box" x-text="box" :selected="box === testReplyTo"></option></template>
                        </select>
                        <button type="button" class="mgl-action" x-on:click="sendTest()" :disabled="testSending" x-text="testSending ? 'Sending…' : '✉ Send it'"></button>
                        <p>A blue plane goes out to their mail server within seconds. Reply to it and watch the reply come in, green.</p>
                        <p class="mgl-testmsg" x-show="testMessage" x-text="testMessage" :class="testFailed && 'bad'"></p>
                    </div>
                </div>
                @if ($page)
                    <button type="button" class="mgl-action plain" x-on:click="feedOpen = !feedOpen" :title="feedOpen ? 'Hide the feed' : 'Show the feed'" x-text="feedOpen ? '☰ Feed ✕' : '☰ Feed'"></button>
                    <button type="button" class="mgl-action plain mgl-hide-sm" :class="tv && 'on'" x-on:click="setTv(!tv)" title="TV mode, for an office screen: full screen, buttons hidden until the mouse moves, screen kept awake" x-text="tv ? 'Exit TV' : '📺 TV'"></button>
                    <button type="button" class="mgl-action mgl-hide-sm" x-show="!tv" :title="isFullscreen ? 'Exit full screen' : 'Full screen'" x-on:click="fullscreen()" x-text="isFullscreen ? '⛶ Exit' : '⛶'"></button>
                    <a class="mgl-action plain mgl-hide-sm" href="/" x-show="!tv" title="Back to the dashboard">← Back</a>
                @else
                    <a class="mgl-action plain mgl-hide-sm" href="{{ route('map.live', ['tv' => 1]) }}" title="TV mode, for an office screen">📺 TV</a>
                    <a class="mgl-action" href="{{ route('map.live') }}" title="Open the map on its own page, filling the screen">⛶ Full screen</a>
                @endif
            </div>
        </div>
        <div class="mgl-row2">
            <div class="mgl-stats">
                <div class="mgl-group" title="Coming in, the last 60 minutes">
                    <span class="mgl-g">⬇ IN</span>
                    <span><span class="mgl-dot" style="background:#10b981"></span><b x-text="counters.inbox"></b> delivered</span>
                    <span><span class="mgl-dot" style="background:#f59e0b"></span><b x-text="counters.spam"></b> spam</span>
                    <span><span class="mgl-dot" style="background:#ef4444"></span><b x-text="counters.rejected"></b> refused</span>
                    <span class="mgl-hide-sm"><span class="mgl-dot" style="background:#94a3b8"></span><b x-text="counters.delayed"></b> delayed</span>
                </div>
                <div class="mgl-group" title="Going out, the last 60 minutes">
                    <span class="mgl-g">⬆ OUT</span>
                    <span><span class="mgl-dot" style="background:#38bdf8"></span><b x-text="counters.sent"></b> sent</span>
                    <span class="mgl-hide-sm"><span class="mgl-dot" style="background:#a78bfa"></span><b x-text="counters.retrying"></b> retrying</span>
                    <span><span class="mgl-dot" style="background:#f43f5e"></span><b x-text="counters.bounced"></b> bounced</span>
                </div>
                <div class="mgl-group threat" title="Threats, the last 60 minutes">
                    <span class="mgl-g">⚠ THREATS</span>
                    <span title="Wrong passwords tried"><span class="mgl-dot" style="background:#ff2d78"></span><b x-text="counters.guesses ?? 0"></b> wrong passwords</span>
                    <span><span class="mgl-dot" style="background:#2dd4bf"></span><b x-text="counters.blocked ?? 0"></b> blocked</span>
                    <span><span class="mgl-dot" style="background:#ff3b30"></span><b x-text="counters.phishing ?? 0"></b> phishing</span>
                </div>
                <span class="mgl-period mgl-hide-sm" title="All these numbers count the last 60 minutes">last 60 min</span>
            </div>
        </div>
    </div>

    <div class="mgl-body">
        <div class="mgl-map" x-ref="frame">
            <svg x-ref="svg" role="img" aria-label="Live map of email coming in and going out, and attacks"></svg>
            <canvas x-ref="globe" class="mgl-globe" aria-label="Globe of email coming in and going out, and attacks: drag to turn, scroll to zoom"></canvas>
            {{-- Everything drawn over the map, kept inside the part of the screen where the map is visible. --}}
            <div class="mgl-stage">
                <div class="mgl-ctl">
                    <button type="button" class="mgl-btn" x-on:click="zoomBy(1.6)" title="Zoom in">+</button>
                    <button type="button" class="mgl-btn" x-on:click="zoomBy(1 / 1.6)" title="Zoom out">−</button>
                    <button type="button" class="mgl-btn" style="font-size:12px" x-on:click="resetZoom()" title="Whole world">⟲</button>
                </div>
                <div class="mgl-legend">
                    <button type="button" class="mgl-chip big" :class="showIn ? '' : 'off'" x-on:click="showIn = !showIn; redraw()">⬇ Coming in</button>
                    <button type="button" class="mgl-chip big" :class="showOut ? '' : 'off'" x-on:click="showOut = !showOut; redraw()">⬆ Going out</button>
                    <button type="button" class="mgl-chip big" :class="showThreat ? '' : 'off'" x-on:click="showThreat = !showThreat; redraw()">⚠ Threats</button>
                    <template x-for="s in statusList" :key="s">
                        <button type="button" class="mgl-chip st" :class="shown[s] ? '' : 'off'" x-on:click="shown[s] = !shown[s]; redraw()">
                            <span class="mgl-dot" :style="`background:${colors[s]}`"></span><span x-text="labels[s]"></span>
                        </button>
                    </template>
                </div>
                <div class="mgl-radarbox" title="The whole world: every email in the air. Click to turn the globe there.">
                    <header><span>WHOLE WORLD</span><span>click to look</span></header>
                    <canvas x-ref="radar" width="440" height="230" aria-label="Flat world map with every email in the air"></canvas>
                </div>
                <div class="mgl-group mgl-rate mgl-hide-sm" title="Emails a minute over the last hour: green coming in, blue going out">
                    <span class="mgl-g">PER MIN</span>
                    <svg width="120" height="22" viewBox="0 0 120 24" aria-hidden="true">
                        <path :d="sparkPath('in')" fill="#10b981"></path>
                        <path :d="sparkPath('out')" fill="#38bdf8"></path>
                    </svg>
                    <span x-show="!busy()" x-text="perMinuteNow() + ' in 5 min'"></span>
                    <span class="mgl-busy" x-show="busy()" x-text="busy()"></span>
                </div>
                <div class="mgl-banner" x-show="mode !== 'live' && banner" x-cloak x-text="banner"></div>
                <a class="mgl-alert" x-show="alert" x-cloak :class="alert && alert.danger ? 'danger' : 'block'" :href="alert && alert.url ? alert.url : null" x-text="alert ? alert.text : ''"></a>
                <div class="mgl-paused" x-show="paused" x-cloak>⏸ Paused{{ $page ? ': press Space or ▶ Play to carry on' : '' }}</div>
                <p class="mgl-quiet" x-show="failed" x-cloak>The map could not load (no access to the map library). The feed still works.</p>
                <p class="mgl-quiet" x-show="!failed && mode === 'live' && !alert && !paused" x-cloak x-text="quiet"></p>

                {{-- The attacker card: what one attacking address did, and Block / Unblock. --}}
                <section class="mgl-attacker" x-show="attacker" x-cloak x-transition.opacity role="dialog" aria-label="Attacker">
                    <template x-if="attacker">
                        <div>
                            <h5>
                                <img class="mgl-flag" x-show="flagUrl(attacker)" :src="flagUrl(attacker) || ''" alt="" x-on:error="$el.style.display = 'none'">
                                <span x-text="attacker.ip"></span>
                                <button type="button" class="x" x-on:click="attacker = null" title="Close (Esc)" aria-label="Close">✕</button>
                            </h5>
                            <p x-show="attacker.loading" style="margin:10px 0 0; color:var(--mgl-muted)">Loading…</p>
                            <p x-show="attacker.error" class="msg bad" x-text="attacker.error"></p>
                            <template x-if="!attacker.loading && !attacker.error">
                                <div>
                                    <div class="where" x-text="(attacker.place || 'Unknown place') + (attacker.firstSeen ? ' · seen ' + attacker.firstSeen + (attacker.lastSeen && attacker.lastSeen !== attacker.firstSeen ? ' to ' + attacker.lastSeen : '') : '')"></div>
                                    <div class="warn" x-show="attacker.gotIn && attacker.gotIn.length" x-text="'It logged in to ' + (attacker.gotIn || []).join(', ') + '. Lock that account and have ICT set a new password.'"></div>
                                    <dl>
                                        <dt>Wrong passwords (30 days)</dt><dd :class="attacker.wrongPasswords && 'hot'" x-text="attacker.wrongPasswords"></dd>
                                        <dt>Accounts tried</dt><dd x-text="attacker.accountsTried"></dd>
                                        <dt>Emails sent to us</dt><dd x-text="attacker.emails + (attacker.emails ? ` (${attacker.refused} refused, ${attacker.spam} spam)` : '')"></dd>
                                        <dt>Phishing found</dt><dd :class="attacker.phishing && 'hot'" x-text="attacker.phishing"></dd>
                                        <dt>Blocked before</dt><dd x-text="attacker.timesBlocked + (attacker.timesBlocked === 1 ? ' time' : ' times')"></dd>
                                    </dl>
                                    <template x-if="attacker.accounts && attacker.accounts.length">
                                        <div>
                                            <div class="sub">ACCOUNTS IT TRIED</div>
                                            <ul><template x-for="a in attacker.accounts" :key="a.email"><li><span class="mgl-ellip" x-text="a.email"></span><b x-text="a.tries"></b></li></template></ul>
                                        </div>
                                    </template>
                                    <template x-if="attacker.senders && attacker.senders.length">
                                        <div>
                                            <div class="sub">SENT AS</div>
                                            <ul><template x-for="s in attacker.senders" :key="s"><li><span class="mgl-ellip" x-text="s"></span></li></template></ul>
                                        </div>
                                    </template>
                                    <div class="state" x-show="attacker.blocked" x-text="attacker.blocked ? ('Blocked now' + (attacker.blocked.automatic ? ' by MailBosun' : '') + ', ' + (attacker.blocked.until ? 'until ' + attacker.blocked.until : 'for good') + '. ' + (attacker.blocked.reason || '')) : ''"></div>
                                    <p class="where" x-show="attacker.protected && !attacker.blocked" style="margin-top:10px">Never blocked: staff logged in from this address in the last 30 days, or it is a mail service or our own server.</p>
                                    <div class="acts" x-show="attacker.canAct && !attacker.protected && !attacker.blocked">
                                        <button type="button" class="mgl-action danger" :disabled="attackerBusy" x-on:click="attackerAct('block', 'day')">Block 24 h</button>
                                        <button type="button" class="mgl-action danger" :disabled="attackerBusy" x-on:click="attackerAct('block', 'week')">7 days</button>
                                        <button type="button" class="mgl-action danger" :disabled="attackerBusy" x-on:click="attackerAct('block', 'forever')">For good</button>
                                    </div>
                                    <div class="acts" x-show="attacker.canAct && attacker.blocked">
                                        <button type="button" class="mgl-action plain" :disabled="attackerBusy" x-on:click="attackerAct('unblock')">Unblock</button>
                                    </div>
                                    <p class="where" x-show="attackerBusy" style="margin-top:8px">Asking the server…</p>
                                    <p class="msg" x-show="attackerMessage" :class="attackerFailed && 'bad'" x-text="attackerMessage"></p>
                                    <div class="links">
                                        <a :href="attacker.links.logins">Logins</a>
                                        <a :href="attacker.links.mail">Its mail</a>
                                        <a :href="attacker.links.blocks">Block history</a>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>
                </section>
            </div>
            <div class="mgl-tip" x-show="tip" x-cloak x-html="tip" :style="`left:${tipX}px; top:${tipY}px`"></div>
        </div>

        <div class="mgl-feed">
            <header>
                <span x-text="mode === 'replay' ? 'Replaying 24 hours' : 'Live feed'"></span>
                <div class="mgl-tabs">
                    <button type="button" :class="feedDir === 'all' && 'on'" x-on:click="feedDir = 'all'">All</button>
                    <button type="button" :class="feedDir === 'in' && 'on'" x-on:click="feedDir = 'in'">In</button>
                    <button type="button" :class="feedDir === 'out' && 'on'" x-on:click="feedDir = 'out'">Out</button>
                    <button type="button" :class="feedDir === 'threat' && 'on'" x-on:click="feedDir = 'threat'">Threats</button>
                </div>
            </header>
            <ol>
                <template x-for="m in feedShown()" :key="m.uid">
                    <li>
                        <a class="mgl-item" :class="[m.fresh && 'fresh', highlighted === m.uid && 'hl', m.danger && 'danger']" :href="m.test ? null : m.url" :style="`border-left-color:${colors[m.status]}`"
                           x-on:mouseenter="highlight(m)" x-on:mouseleave="highlight(null)"
                           x-on:click="if (m.attacker && !m.test) { $event.preventDefault(); showAttacker(m.attacker); }">
                            <div class="mgl-row">
                                <span class="mgl-time" x-text="m.time"></span>
                                <span class="mgl-way test" x-show="m.test">TEST</span>
                                <span class="mgl-way" :class="m.dir" x-text="{ in: '⬇ IN', out: '⬆ OUT', threat: '⚠ THREAT' }[m.dir]"></span>
                                <img class="mgl-flag" x-show="flagUrl(m)" :src="flagUrl(m) || ''" alt="" x-on:error="$el.style.display = 'none'">
                                <span class="mgl-ellip" x-text="m.place || 'Unknown place'"></span>
                                <span class="mgl-pill" :style="`background:${colors[m.status]}`" x-text="m.danger === 'virus' ? 'Virus' : labels[m.status]"></span>
                            </div>
                            <div class="mgl-sub mgl-ellip" x-text="m.subject || m.reason || '(no subject)'"></div>
                            <div class="mgl-path mgl-ellip" x-text="(m.from || '?') + '  →  ' + (m.to || '?')"></div>
                        </a>
                    </li>
                </template>
            </ol>
        </div>
    </div>

    <div class="mgl-signedout" x-show="signedOut" x-cloak>
        <div>
            <p style="margin:0 0 12px; font-weight:800;">You were signed out, so the map stopped updating.</p>
            <a class="mgl-action" href="/login">Sign in again</a>
        </div>
    </div>
</div>
