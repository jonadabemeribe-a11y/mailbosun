{{-- MailBosun's look: a dark security command centre. Deep navy, glass-like cards, sky-blue accent, calm status colours. --}}
<meta name="theme-color" content="#060a14">
<style>
    :root {
        --mg-bg: #060a14;
        --mg-surface: #0d1526;
        --mg-surface-2: #111b30;
        --mg-line: rgba(148, 163, 184, .14);
        --mg-line-strong: rgba(56, 189, 248, .45);
        --mg-text: #e2e8f0;
        --mg-muted: #8b98ad;
        --mg-accent: #38bdf8;
        --mg-accent-2: #818cf8;
        --mg-good: #34d399;
        --mg-warn: #fbbf24;
        --mg-bad: #f87171;
        --mg-radius: 16px;
    }
    html.dark body, .fi-body {
        background-color: var(--mg-bg) !important;
        background-image:
            radial-gradient(1200px 600px at 15% -10%, rgba(56, 189, 248, .10), transparent 60%),
            radial-gradient(900px 500px at 100% 0%, rgba(129, 140, 248, .08), transparent 55%);
        background-attachment: fixed;
        color: var(--mg-text);
    }
    .fi-body { font-feature-settings: 'cv11', 'ss01'; }

    /* Top bar and side menu */
    .fi-topbar > nav, .fi-topbar nav { background: rgba(6, 10, 20, .78) !important; border-bottom: 1px solid var(--mg-line); box-shadow: none !important; backdrop-filter: blur(14px) saturate(140%); }
    .fi-sidebar { background: rgba(8, 13, 25, .96) !important; border-right: 1px solid var(--mg-line); }
    .fi-sidebar-header { background: transparent !important; border-bottom: 1px solid var(--mg-line); box-shadow: none !important; }
    .fi-sidebar-group-label { font-size: 11px !important; font-weight: 600 !important; letter-spacing: .08em; text-transform: uppercase; color: var(--mg-muted) !important; }
    .fi-sidebar-item-button { position: relative; border-radius: 10px !important; transition: background .15s; }
    .fi-sidebar-item-button:hover { background: rgba(148, 163, 184, .08) !important; }
    .fi-sidebar-item-active .fi-sidebar-item-button { background: linear-gradient(90deg, rgba(56, 189, 248, .16), rgba(56, 189, 248, .04)) !important; box-shadow: inset 0 0 0 1px rgba(56, 189, 248, .22); }
    .fi-sidebar-item-active .fi-sidebar-item-label { color: #ffffff !important; }
    .fi-sidebar-item-active .fi-sidebar-item-icon { color: var(--mg-accent) !important; }
    .fi-sidebar-item-icon { color: var(--mg-muted) !important; }

    .fi-header-heading { font-weight: 700 !important; letter-spacing: -.02em; color: #ffffff !important; overflow-wrap: anywhere; }
    /* Page header: when the title and buttons do not fit side by side, the buttons move under the title
       and wrap, instead of running off the edge (long mailbox addresses, small screens). */
    .fi-header > div:first-child { min-width: 0; }
    .fi-header > div:last-child { max-width: 100%; flex-wrap: wrap; }
    @media (min-width: 640px) {
        .fi-header { flex-wrap: wrap; }
        .fi-header > div:first-child { flex: 1 1 auto; max-width: 100%; }
        .fi-header > div:last-child { flex: 0 1 auto; }
    }
    .fi-header .fi-ac { flex-wrap: wrap; }
    /* Tabs wrap onto a second line rather than hiding the last ones off the edge */
    .fi-tabs { flex-wrap: wrap; row-gap: 4px; overflow-x: visible !important; }
    .fi-breadcrumbs { opacity: .75; }

    /* Panels: cards, tables, sections, modals */
    .fi-section, .fi-wi-stats-overview-stat, .fi-in-section, .fi-fo-section, .fi-modal-window, .fi-dropdown-panel, .fi-simple-main, .fi-wi-chart .fi-section {
        background: linear-gradient(180deg, rgba(17, 27, 48, .92), rgba(13, 21, 38, .92)) !important;
        border: 1px solid var(--mg-line) !important;
        border-radius: var(--mg-radius) !important;
        box-shadow: 0 1px 0 rgba(255, 255, 255, .04) inset, 0 10px 30px -12px rgba(0, 0, 0, .6) !important;
        --tw-ring-color: transparent !important;
    }
    .fi-dropdown-panel, .fi-modal-window { background: #0f182b !important; }

    /* Tables sit straight on the page, with no card behind them: the card cut off the last columns
       (Lock, Unlock...) on narrower or zoomed screens. On wider screens cells wrap so the whole table fits. */
    .fi-ta-ctn { background: transparent !important; border: 0 !important; border-radius: 0 !important; box-shadow: none !important; --tw-ring-color: transparent !important; }
    .fi-ta-ctn .fi-ta-header-ctn, .fi-ta-ctn .fi-ta-filter-indicators, .fi-ta-ctn .fi-pagination { background: transparent !important; }
    @media (min-width: 1024px) {
        .fi-ta-table { width: 100% !important; }
        .fi-ta-table th, .fi-ta-table th *, .fi-ta-table td:not(.fi-ta-actions-cell), .fi-ta-table td:not(.fi-ta-actions-cell) * { white-space: normal !important; }
        .fi-ta-table th * { text-align: start; }
        .fi-ta-actions-cell .fi-ta-actions { flex-wrap: nowrap; }
    }
    @media (min-width: 1024px) and (max-width: 1279px) {
        .fi-ta-table td.fi-ta-actions-cell, .fi-ta-table td.fi-ta-actions-cell * { white-space: normal !important; }
        .fi-ta-actions-cell .fi-ta-actions { flex-wrap: wrap; justify-content: flex-end; row-gap: 4px; }
    }
    .fi-section-header-heading, .fi-ta-header-heading, .fi-modal-heading { color: #f1f5f9 !important; font-weight: 600 !important; font-size: .95rem !important; letter-spacing: -.005em; }
    .fi-section-header-description, .fi-ta-header-description { color: var(--mg-muted) !important; }
    .fi-wi-stats-overview-stat { transition: transform .15s, border-color .15s; }
    a.fi-wi-stats-overview-stat:hover { transform: translateY(-2px); border-color: var(--mg-line-strong) !important; }
    .fi-wi-stats-overview-stat-label { font-size: 12px !important; color: var(--mg-muted) !important; }
    .fi-wi-stats-overview-stat-value { color: #ffffff !important; }
    .fi-ta-header-cell, .fi-ta-table > thead > tr, .fi-ta-table > thead > tr > th, .fi-ta-selection-cell { background: transparent !important; }
    .fi-ta-header-cell { font-size: 12px !important; color: var(--mg-muted) !important; }
    .fi-ta-row:hover { background: rgba(148, 163, 184, .05) !important; }
    .fi-ta-table > tbody > tr, .fi-ta-table > thead > tr { border-color: var(--mg-line) !important; }
    .fi-input-wrp, .fi-select-input, .fi-fo-field-wrp input:not([type=radio]):not([type=checkbox]), .fi-ta-search-field .fi-input-wrp { background: rgba(2, 6, 16, .45) !important; --tw-ring-color: rgba(148, 163, 184, .18) !important; }
    input[type=radio], input[type=checkbox] { background-color: rgba(2, 6, 16, .45); border: 1.5px solid rgba(148, 163, 184, .45) !important; cursor: pointer; }
    input[type=radio]:checked, input[type=checkbox]:checked { background-color: var(--mg-accent) !important; border-color: var(--mg-accent) !important; }
    input[type=radio]:focus-visible, input[type=checkbox]:focus-visible { outline: 2px solid var(--mg-accent); outline-offset: 2px; }
    .fi-fo-radio label { cursor: pointer; }
    .fi-input-wrp:focus-within { --tw-ring-color: var(--mg-accent) !important; box-shadow: 0 0 0 1px var(--mg-accent) !important; }
    .fi-btn-color-primary, .fi-btn.fi-color-primary { color: #04101f !important; }
    .fi-no-notification, .fi-notification { background: var(--mg-surface-2) !important; border: 1px solid var(--mg-line-strong); }
    .fi-dropdown-list-item:hover { background: rgba(148, 163, 184, .08) !important; }

    .fi-simple-layout { background: transparent !important; }
    .fi-ta-empty-state-icon-ctn { background: rgba(56, 189, 248, .1) !important; }
    .fi-ta-empty-state-icon { color: var(--mg-accent) !important; }
    .fi-tabs { background: rgba(2, 6, 16, .35) !important; border: 1px solid var(--mg-line); --tw-ring-color: transparent !important; }
    .fi-tabs-item-active { background: rgba(56, 189, 248, .14) !important; }

    /* Brand */
    .mg-brand { display: inline-flex; align-items: center; gap: 10px; }
    .mg-brand img { width: 30px; height: 30px; }
    .mg-brand b { display: block; font-size: 15px; font-weight: 700; letter-spacing: -.01em; color: #fff; line-height: 1.1; }
    .mg-brand small { display: block; font-size: 11px; font-weight: 500; color: var(--mg-muted); margin-top: 2px; }

    ::-webkit-scrollbar { width: 10px; height: 10px; }
    ::-webkit-scrollbar-thumb { background: rgba(148, 163, 184, .2); border-radius: 10px; border: 2px solid transparent; background-clip: padding-box; }
    ::-webkit-scrollbar-track { background: transparent; }

    @media (max-width: 640px) {
        .fi-main { padding-left: 12px !important; padding-right: 12px !important; }
        .fi-header-heading { font-size: 1.35rem !important; }
        .fi-wi-stats-overview-stat { padding: 14px !important; }
    }

    /*
     * Phones and tablets: every table row becomes a card. Its fields stack top to bottom and its
     * buttons sit underneath, always in view, so nothing needs a sideways swipe.
     */
    @media (max-width: 1023px) {
        .fi-ta-table > tbody > tr.fi-ta-row > td *, .fi-ta-table > tbody > tr.fi-ta-row > td { white-space: normal !important; overflow-wrap: anywhere; word-break: break-word; max-width: 100%; }
        .fi-ta-actions button, .fi-ta-actions a { min-height: 38px; }
        .fi-ta-content { overflow-x: visible !important; }
        .fi-ta-table { display: block; width: 100% !important; min-width: 0 !important; }
        .fi-ta-table > thead { display: none; }
        .fi-ta-table > tbody { display: block; }
        .fi-ta-table > tbody > tr.fi-ta-row { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 2px 10px; position: relative;
            padding: 12px 12px 10px 12px; border-bottom: 1px solid var(--mg-line); }
        .fi-ta-table > tbody > tr.fi-ta-row > td:not(.hidden) { display: block; width: 100%; padding: 2px 0 !important; border: 0 !important; }
        .fi-ta-table > tbody > tr.fi-ta-row > td .fi-ta-col-wrp, .fi-ta-table > tbody > tr.fi-ta-row > td .fi-ta-text { padding: 0 !important; }
        /* Small cells (a status icon, a badge on its own) share a line instead of taking one each; text after an icon sits beside it. */
        .fi-ta-table > tbody > tr.fi-ta-row > td.fi-ta-cell:has(.fi-ta-icon):not(:has(.fi-ta-text)),
        .fi-ta-table > tbody > tr.fi-ta-row > td.fi-ta-cell:has(.fi-badge):not(:has(.fi-ta-text-item)) { width: auto; flex: 0 0 auto; align-self: flex-start; }
        .fi-ta-table > tbody > tr.fi-ta-row > td.fi-ta-cell:has(.fi-ta-icon):not(:has(.fi-ta-text)) .fi-ta-icon { padding-top: 0 !important; padding-bottom: 0 !important; }
        .fi-ta-table > tbody > tr.fi-ta-row > td.fi-ta-cell:has(.fi-ta-icon):not(:has(.fi-ta-text)) + td.fi-ta-cell { width: auto; flex: 1 1 0; min-width: min(62%, 230px); }
        .fi-ta-table > tbody > tr.fi-ta-row > td.fi-ta-selection-cell { position: absolute; top: 10px; right: 8px; width: auto; }
        .fi-ta-table > tbody > tr.fi-ta-row > td.fi-ta-selection-cell + td { padding-right: 34px !important; }
        .fi-ta-table > tbody > tr.fi-ta-row > td.fi-ta-actions-cell { margin-top: 6px; padding-top: 8px !important; border-top: 1px dashed var(--mg-line) !important; }
        /* The buttons always get their own full-width line, flush with the text above. */
        .fi-ta-table > tbody > tr.fi-ta-row > td.fi-ta-cell.fi-ta-actions-cell, .fi-ta-table > tbody > tr.fi-ta-row > td.fi-ta-actions-cell { width: 100% !important; flex: 1 1 100% !important; min-width: 0 !important; }
        .fi-ta-actions-cell > *, .fi-ta-actions { padding-left: 0 !important; padding-right: 0 !important; }
        .fi-ta-actions { justify-content: flex-start !important; flex-wrap: wrap; gap: 4px 16px !important; }
        .fi-ta-actions .fi-icon-btn { justify-content: flex-start !important; min-width: 28px !important; }
        .fi-ta-actions .fi-link, .fi-ta-actions .fi-ac-link-action, .fi-ta-actions .fi-icon-btn, .fi-ta-actions .fi-dropdown-trigger > * { min-height: 38px; min-width: 38px; display: inline-flex; align-items: center; }
        .fi-ta-text-item { font-size: 14px; }
        .fi-ta-text-description, .fi-ta-text + p { font-size: 12.5px !important; }
        .fi-ta-header-toolbar { flex-wrap: wrap; gap: 8px; }
        .fi-pagination { flex-wrap: wrap; gap: 8px; justify-content: center; }
    }

    /* MailBosun's own tables (Senders, Countries) as cards on phones and tablets, each number labelled. */
    @media (max-width: 1023px) {
        table.mg-cards thead { display: none; }
        table.mg-cards, table.mg-cards tbody { display: block; width: 100%; }
        table.mg-cards tr { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 14px; padding: 12px 2px; border-top: 1px solid var(--mg-line) !important; }
        table.mg-cards td { display: block; padding: 0 !important; text-align: left !important; }
        table.mg-cards td:first-child { width: 100%; font-weight: 600; }
        table.mg-cards td[data-label]:empty { display: none; }
        table.mg-cards td[data-label]::before { content: attr(data-label) ' '; color: var(--mg-muted); font-weight: 400; }
        table.mg-cards td[data-label=Junk] { width: 100%; }
        table.mg-cards td:last-child { width: 100%; text-align: left !important; padding-top: 6px !important; }
    }

    /* Bigger touch targets on any touch screen: switches, tick boxes, small links, page buttons. */
    @media (pointer: coarse) {
        input[type=checkbox], input[type=radio] { width: 20px !important; height: 20px !important; }
        .fi-fo-toggle { transform: scale(1.12); transform-origin: left center; }
        .fi-link, .fi-ac-link-action { min-height: 36px; display: inline-flex; align-items: center; }
        .fi-icon-btn { min-width: 38px !important; min-height: 38px !important; }
        .fi-pagination-item-button { min-width: 38px; min-height: 38px; }
        .fi-fo-field-wrp-hint, .fi-fo-field-wrp-helper-text { font-size: 13px !important; }
    }

    /* The daily report inside the dark screen follows the dark look (the emailed copy stays light for email apps). */
    .mg-report-dark > div { background: transparent !important; padding: 0 !important; color: var(--mg-text) !important; max-width: none !important; font-family: inherit !important; columns: 2 460px; column-gap: 1rem; }
    .mg-report-dark > div > div { break-inside: avoid; }
    .mg-report-dark > div > div:nth-child(-n+2) { column-span: all; }
    .mg-report-dark div[style*="background:#ffffff"] { border-radius: var(--mg-radius) !important; padding: 16px 18px !important; }
    .mg-report-dark div[style*="background:#ffffff"] { background: var(--mg-surface) !important; border-color: var(--mg-line) !important; }
    .mg-report-dark [style*="color:#101828"] { color: #f1f5f9 !important; }
    .mg-report-dark [style*="color:#667085"], .mg-report-dark [style*="color:#98a2b3"] { color: var(--mg-muted) !important; }
    .mg-report-dark [style*="color:#344054"] { color: #cbd5e1 !important; }
    .mg-report-dark [style*="border-top:1px solid #f2f4f7"] { border-color: var(--mg-line) !important; }
    .mg-report-dark [style*="background:#ecfdf3"] { background: rgba(16, 185, 129, .1) !important; }
    .mg-report-dark [style*="background:#fffaeb"] { background: rgba(245, 158, 11, .1) !important; }
    .mg-report-dark [style*="background:#fef3f2"] { background: rgba(239, 68, 68, .1) !important; }
    .mg-report-dark a[style*="color:#1d4ed8"] { color: var(--mg-accent) !important; }
    .mg-report-dark a[style*="background:#101828"] { display: none !important; }

    /* ---------- The dashboard ---------- */
    /* Charts fill a fixed-height box (they keep no aspect ratio), so they stay readable on a phone too. */
    .fi-wi-chart div:has(> canvas) { position: relative; height: 270px; }
    @media (max-width: 640px) { .fi-wi-chart div:has(> canvas) { height: 240px; } }
    .mg-card { position: relative; background: linear-gradient(180deg, rgba(17, 27, 48, .92), rgba(13, 21, 38, .92)); border: 1px solid var(--mg-line); border-radius: var(--mg-radius); box-shadow: 0 1px 0 rgba(255, 255, 255, .04) inset, 0 10px 30px -12px rgba(0, 0, 0, .6); }
    .mg-eyebrow { font-size: 12px; font-weight: 500; color: var(--mg-muted); }
    .mg-num { font-variant-numeric: tabular-nums; }
    .mg-link { color: var(--mg-accent); font-weight: 600; text-decoration: none; }
    .mg-link:hover { text-decoration: underline; }
    .mg-dot { display: inline-block; width: 8px; height: 8px; border-radius: 99px; flex: none; }
    .mg-dot.good { background: var(--mg-good); box-shadow: 0 0 0 3px rgba(52, 211, 153, .15); }
    .mg-dot.warn { background: var(--mg-warn); box-shadow: 0 0 0 3px rgba(251, 191, 36, .15); }
    .mg-dot.bad { background: var(--mg-bad); box-shadow: 0 0 0 3px rgba(248, 113, 113, .18); }
    .mg-dot.off { background: #475569; }
    @media (prefers-reduced-motion: no-preference) {
        .mg-dot.live { animation: mg-pulse 2s infinite; }
        @keyframes mg-pulse { 0% { box-shadow: 0 0 0 0 currentColor; } 70% { box-shadow: 0 0 0 7px transparent; } 100% { box-shadow: 0 0 0 0 transparent; } }
    }

    /* Header: status, score and what to fix */
    .mg-head { display: grid; grid-template-columns: minmax(0, 1.25fr) auto minmax(0, 1.2fr); gap: 0; overflow: hidden; }
    .mg-head > section { padding: 22px 24px; min-width: 0; }
    .mg-head > section + section { border-left: 1px solid var(--mg-line); }
    .mg-head.bad { border-color: rgba(248, 113, 113, .4); background: linear-gradient(120deg, rgba(127, 29, 29, .35), rgba(13, 21, 38, .92) 45%); }
    .mg-head.warn { border-color: rgba(251, 191, 36, .3); background: linear-gradient(120deg, rgba(120, 83, 9, .28), rgba(13, 21, 38, .92) 45%); }
    .mg-head.good { background: linear-gradient(120deg, rgba(6, 95, 70, .28), rgba(13, 21, 38, .92) 45%); }
    .mg-pill { display: inline-flex; align-items: center; gap: 8px; padding: 5px 12px 5px 10px; border-radius: 99px; font-size: 12.5px; font-weight: 600; border: 1px solid var(--mg-line); background: rgba(2, 6, 16, .35); }
    .mg-head h2 { margin: 14px 0 6px; font-size: clamp(1.35rem, 2.2vw, 1.85rem); line-height: 1.15; font-weight: 700; letter-spacing: -.02em; color: #fff; }
    .mg-head .mg-meta { display: flex; flex-wrap: wrap; gap: 6px 16px; font-size: 13px; color: var(--mg-muted); }
    .mg-head .mg-meta span { display: inline-flex; align-items: center; gap: 6px; }
    .mg-score { display: flex; align-items: center; gap: 18px; text-decoration: none; color: inherit; }
    .mg-ring { position: relative; width: 104px; height: 104px; flex: none; }
    .mg-ring svg { width: 100%; height: 100%; transform: rotate(-90deg); }
    .mg-ring b { position: absolute; inset: 0; display: grid; place-items: center; font-size: 40px; font-weight: 800; letter-spacing: -.03em; }
    .mg-score .mg-big { font-size: 28px; font-weight: 700; color: #fff; }
    .mg-score .mg-big small { font-size: 14px; font-weight: 500; color: var(--mg-muted); }
    .mg-trend { font-size: 12.5px; font-weight: 600; }
    .mg-fix { list-style: none; margin: 10px 0 0; padding: 0; display: grid; gap: 8px; }
    .mg-fix li a, .mg-fix li > span { display: flex; gap: 10px; align-items: baseline; font-size: 13.5px; color: #dbe3ee; text-decoration: none; }
    .mg-fix li a:hover { color: #fff; }
    .mg-fix .pts { flex: none; min-width: 34px; padding: 1px 6px; border-radius: 6px; font-size: 11.5px; font-weight: 700; text-align: center; color: #fecaca; background: rgba(248, 113, 113, .14); }
    @media (max-width: 1279px) {
        .mg-head { grid-template-columns: minmax(0, 1fr) auto; }
        .mg-head > section:last-child { grid-column: 1 / -1; border-left: 0; border-top: 1px solid var(--mg-line); }
    }
    @media (max-width: 767px) {
        .mg-head { grid-template-columns: 1fr; }
        .mg-head > section { padding: 18px; }
        .mg-head > section + section { border-left: 0; border-top: 1px solid var(--mg-line); }
        .mg-ring { width: 84px; height: 84px; }
        .mg-ring b { font-size: 32px; }
    }

    /* Key numbers */
    .mg-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; }
    @media (max-width: 1279px) { .mg-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 420px) { .mg-kpis { gap: .65rem; } }
    .mg-kpi { display: flex; flex-direction: column; gap: 4px; padding: 16px 18px 14px; text-decoration: none; color: inherit; overflow: hidden; transition: transform .15s, border-color .15s; }
    .mg-kpi:hover { transform: translateY(-2px); border-color: var(--mg-line-strong); }
    .mg-kpi header { display: flex; align-items: center; gap: 8px; }
    .mg-kpi header svg { width: 18px; height: 18px; color: var(--mg-muted); flex: none; }
    .mg-kpi .mg-value { font-size: 28px; font-weight: 700; letter-spacing: -.02em; color: #fff; line-height: 1.15; }
    .mg-kpi .mg-value small { font-size: 14px; font-weight: 500; color: var(--mg-muted); margin-left: 4px; }
    .mg-kpi .mg-sub { font-size: 12.5px; color: var(--mg-muted); min-height: 1.4em; }
    .mg-kpi .mg-sub.good { color: var(--mg-good); }
    .mg-kpi .mg-sub.warn { color: var(--mg-warn); }
    .mg-kpi .mg-sub.bad { color: var(--mg-bad); }
    .mg-kpi .mg-spark { margin-top: 6px; }
    .mg-kpi.alert-bad { border-color: rgba(248, 113, 113, .45); }
    .mg-kpi.alert-warn { border-color: rgba(251, 191, 36, .35); }
    @media (max-width: 640px) {
        .mg-kpi { padding: 13px 13px 11px; }
        .mg-kpi .mg-value { font-size: 23px; }
        .mg-kpi .mg-sub { font-size: 12px; }
    }

    /* Sparklines */
    .mg-spark { position: relative; height: 40px; }
    .mg-spark svg { display: block; width: 100%; height: 100%; overflow: visible; }
    .mg-spark .tip { position: absolute; top: -26px; transform: translateX(-50%); padding: 3px 8px; border-radius: 6px; font-size: 11.5px; white-space: nowrap; color: var(--mg-text); background: #0b1222; border: 1px solid var(--mg-line); pointer-events: none; z-index: 5; }

    /* Panels with a list: defences, threats */
    .mg-panel { padding: 18px 20px; height: 100%; }
    .mg-panel > header { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; }
    .mg-panel > header h3 { margin: 0; font-size: .95rem; font-weight: 600; color: #f1f5f9; }
    .mg-rows { list-style: none; margin: 0; padding: 0; }
    .mg-rows li { display: flex; align-items: center; gap: 10px; padding: 9px 0; border-top: 1px solid var(--mg-line); font-size: 13.5px; min-width: 0; }
    .mg-rows li:first-child { border-top: 0; }
    .mg-rows .grow { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .mg-rows .end { margin-left: auto; flex: none; font-size: 12.5px; color: var(--mg-muted); }
    .mg-tag { flex: none; font-size: 11.5px; font-weight: 600; padding: 2px 8px; border-radius: 99px; }
    .mg-tag.on { color: #6ee7b7; background: rgba(52, 211, 153, .12); }
    .mg-tag.off { color: #94a3b8; background: rgba(148, 163, 184, .12); }
    .mg-tag.bad { color: #fecaca; background: rgba(248, 113, 113, .16); }
    .mg-tag.warn { color: #fde68a; background: rgba(251, 191, 36, .14); }
    .mg-flag { width: 20px; height: 15px; border-radius: 3px; flex: none; box-shadow: 0 0 0 1px rgba(255, 255, 255, .15); object-fit: cover; }
    .mg-split { display: grid; grid-template-columns: 1fr 1fr; gap: 0 28px; }
    @media (max-width: 767px) { .mg-split { grid-template-columns: 1fr; } }
    .mg-sub-h { margin: 14px 0 4px; font-size: 12px; font-weight: 600; color: var(--mg-muted); }
    .mg-bar { height: 6px; border-radius: 99px; background: rgba(148, 163, 184, .14); overflow: hidden; }
    .mg-bar i { display: block; height: 100%; border-radius: 99px; }

/* Top bar status chip */
/* ---- Top bar: one height (38px) and one shape for everything in it ---- */
.fi-topbar nav { gap: 10px; }
.mg-status-chip { display:inline-flex; align-items:center; gap:8px; height:38px; margin-inline-end:4px; padding:0 14px; border-radius:10px; font-size:13px; font-weight:600; white-space:nowrap; border:1px solid var(--mg-line); background:var(--mg-surface); color:#e2e8f0; transition:border-color .15s, background-color .15s; }
.mg-status-chip:hover { border-color:rgba(56,189,248,.5); }
.mg-status-chip.good { color:#a7f3d0; }
.mg-status-chip.warn { color:#fde68a; border-color:rgba(251,191,36,.3); background:rgba(251,191,36,.07); }
.mg-status-chip.warn:hover { border-color:rgba(251,191,36,.6); }
.mg-status-chip.bad { color:#fecaca; border-color:rgba(248,113,113,.4); background:rgba(248,113,113,.09); }
.mg-status-chip.bad:hover { border-color:rgba(248,113,113,.7); }
.mg-status-watch { display:inline-flex; align-items:center; gap:4px; padding-left:9px; margin-left:1px; border-left:1px solid var(--mg-line); }
.mg-status-watch.bad { color:#fca5a5; } .mg-status-watch.warn { color:#fcd34d; }

.fi-topbar .fi-global-search-field .fi-input-wrp { height:38px; border-radius:10px !important; background:var(--mg-surface) !important; position:relative; transition:box-shadow .15s; }
.fi-topbar .fi-global-search-field input { height:36px; font-size:13.5px; padding-inline-end:58px; }
.fi-topbar .fi-global-search-field .fi-input-wrp::after { content:'Ctrl K'; position:absolute; inset-inline-end:9px; top:50%; transform:translateY(-50%); padding:2px 6px; border-radius:6px; border:1px solid var(--mg-line); color:#64748b; font-size:11px; font-weight:600; letter-spacing:.02em; pointer-events:none; }
html.mg-mac .fi-topbar .fi-global-search-field .fi-input-wrp::after { content:'⌘ K'; }
.fi-topbar .fi-global-search-field .fi-input-wrp:focus-within::after { opacity:0; }

.mg-topbar-tools { position:relative; display:flex; align-items:center; gap:8px; margin-inline:2px 6px; }
.mg-tool { position:relative; display:inline-flex; flex-direction:row; align-items:center; justify-content:center; gap:7px; height:38px; min-width:38px; padding:0 10px; border-radius:10px; border:1px solid var(--mg-line); background:var(--mg-surface); color:#cbd5e1; font-size:13px; font-weight:600; white-space:nowrap; cursor:pointer; transition:border-color .15s, color .15s, background-color .15s; }
.mg-tool:hover { border-color:rgba(56,189,248,.5); color:#f1f5f9; }
.mg-tool:disabled { opacity:.6; cursor:progress; }
.mg-tool-wide { padding:0 12px 0 10px; }
.mg-tool .mg-tool-icon { width:18px; height:18px; flex-shrink:0; }
.mg-tool-dot { width:7px; height:7px; border-radius:99px; background:#64748b; flex-shrink:0; }
.mg-tool.is-on { color:#a7f3d0; } .mg-tool.is-on .mg-tool-dot { background:#34d399; box-shadow:0 0 0 3px rgba(52,211,153,.18); }
.mg-tool.is-local { color:#fde68a; } .mg-tool.is-local .mg-tool-dot { background:#fbbf24; box-shadow:0 0 0 3px rgba(251,191,36,.18); }
.mg-tool.is-off { color:#94a3b8; }
.mg-tool-note { position:absolute; top:calc(100% + 10px); right:0; width:270px; padding:10px 12px; border-radius:10px; background:#0b1324; border:1px solid rgba(56,189,248,.35); color:#e2e8f0; font-size:12.5px; line-height:1.5; z-index:50; box-shadow:0 8px 24px rgba(0,0,0,.5); }

.fi-topbar .fi-user-menu .fi-avatar { width:38px; height:38px; box-shadow:0 0 0 1px var(--mg-line); transition:box-shadow .15s; }
.fi-topbar .fi-user-menu button:hover .fi-avatar { box-shadow:0 0 0 2px rgba(56,189,248,.55); }

@media (max-width: 1023px) { .mg-tool-label, .fi-topbar .fi-global-search-field .fi-input-wrp::after { display:none; } .fi-topbar .fi-global-search-field input { padding-inline-end:12px; } }
@media (max-width: 640px) {
    /* Phone: search is an icon that widens when tapped, instead of a box too narrow for its own word. */
    .fi-topbar .fi-global-search-field { width:38px; transition:width .22s cubic-bezier(.22,.8,.24,1); }
    .fi-topbar .fi-global-search-field:focus-within { width:min(220px, 56vw); }
    .fi-topbar .fi-global-search-field input::placeholder { color:transparent; }
    .fi-topbar .fi-global-search-field:focus-within input::placeholder { color:#64748b; }
}
@media (max-width: 640px) { .mg-status-chip { padding:0 11px; margin-inline-end:0; } .mg-status-chip .mg-status-text { display:none; } .mg-status-watch { padding-left:7px; } .mg-tool-wide { padding:0 10px; } }

/* Side menu footer */
.mg-side-foot { margin:8px 12px 14px; padding:12px; border-radius:14px; border:1px solid var(--mg-line); background:linear-gradient(180deg, rgba(56,189,248,.05), transparent); display:grid; gap:10px; }
.mg-side-score { display:flex; align-items:center; gap:12px; }
.mg-side-score b { display:grid; place-items:center; width:40px; height:40px; border-radius:50%; border:3px solid; font-size:18px; flex:none; }
.mg-side-score:hover .mg-num { color:var(--mg-accent) !important; }
.mg-side-watch { display:flex; align-items:center; gap:8px; font-size:12px; color:var(--mg-muted); }

/* User menu: email and role */
.mg-user-role { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:2px 14px 10px; font-size:12px; color:var(--mg-muted); }
.mg-user-role > span:first-child { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }

/* Settings: tabs as a pill row, Save always in reach */
.mg-settings .fi-tabs { position:sticky; top:4rem; z-index:15; background:rgba(6,10,20,.92); backdrop-filter:blur(8px); border-radius:14px; border:1px solid var(--mg-line); padding:6px; }
/* On a phone the wrapped tab rows would cover too much of the screen if they stayed pinned */
@media (max-width: 639px) { .mg-settings .fi-tabs { position:static; } }
.mg-settings .fi-fo-tabs > .fi-tabs { margin-bottom:1rem; }
.mg-save-bar { position:sticky; bottom:12px; z-index:15; display:flex; align-items:center; justify-content:space-between; gap:12px; padding:10px 12px 10px 16px; border-radius:14px; border:1px solid var(--mg-line); background:rgba(11,19,36,.94); backdrop-filter:blur(8px); box-shadow:0 10px 30px rgba(0,0,0,.45); font-size:13px; color:var(--mg-muted); }
.mg-save-bar .dirty { color:#fde68a; }
.mg-save-bar .fi-btn { white-space:nowrap; flex:none; }
@media (max-width: 640px) { .mg-save-bar { padding:8px 8px 8px 12px; font-size:12px; } .mg-save-bar > span:not(.dirty) { display:none !important; } .mg-save-bar { justify-content:flex-end; } .mg-save-bar:has(.dirty:not([style*='none'])) { justify-content:space-between; } }
.fi-global-search-results-ctn { max-height: min(72vh, 680px) !important; }
/* Desktop: a row's buttons stay on one line (Lock · ⋮ · Mute · Done), never stacked. */
@media (min-width: 1024px) {
    .fi-ta-actions-cell .fi-ta-actions { flex-wrap: nowrap !important; align-items: center; gap: 14px !important; }
    .fi-ta-actions-cell .fi-ta-actions, .fi-ta-actions-cell .fi-ta-actions * { white-space: nowrap !important; }
    .fi-ta-actions-cell .fi-ta-actions > * { flex: none; min-width: max-content; }
    .fi-ta-cell .fi-badge { white-space: nowrap; min-width: max-content; }
}
</style>
