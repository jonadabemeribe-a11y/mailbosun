<script>
    // The company the map is drawn for: its name on the map, its email domain and its time zone.
    window.mailGuardPlace = @js(['name' => \App\Guard\Company::name(), 'domain' => \App\Guard\Company::domain(), 'tz' => \App\Guard\Company::timezone(), 'zone' => \App\Guard\Company::zoneLabel()]);
    // Live mail map (d3). Live: each email flies in from the sender's city to the company, or out from the company
    // to the receiving mail server, as a paper plane; attacks (wrong passwords, logins from abroad, blocked
    // addresses, phishing, viruses) show too. Routes: the lines summed over 24 hours, 7 or 30 days. Replay: the
    // last 24 hours in one minute. One clock drives every flight, so Pause and the speed buttons stop and
    // speed up everything together.
    window.mailMapLibs ??= (() => {
        let loading = null;
        const load = (src) => new Promise((resolve, reject) => {
            const s = document.createElement('script');
            s.src = src; s.onload = resolve; s.onerror = reject;
            document.head.appendChild(s);
        });
        return () => loading ??= load('/lib/d3.min.js?v=7.9.0')
            .then(() => load('/lib/topojson-client.min.js?v=3.1.0'))
            .then(() => fetch('/lib/countries-110m.json?v=2.0.2').then(r => r.json()));
    })();

    window.mailLiveMap = (initial, options) => {
        // Kept out of Alpine's reactivity: touched every frame.
        const engine = { flights: [], marks: [], replay: null, last: 0, clock: 0, sinceLaunch: 99999, audio: null, g: null, hl: null };
        const esc = (v) => String(v ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
        const ease = (t) => -(Math.cos(Math.PI * t) - 1) / 2;
        const ICONS = {
            plane: 'M11,0 L-9,-8 L-5,0 L-9,8 Z',
            dart: 'M11,0 L-8,-6 L-4,0 L-8,6 Z',
            shield: 'M0,-11 L9,-7 L9,1 C9,6 5,9 0,12 C-5,9 -9,6 -9,1 L-9,-7 Z',
        };

        return {
            mode: 'live',
            days: 1,
            home: initial.home,
            last: initial.last,
            counters: initial.counters,
            feed: [],
            routes: [],
            seen: new Set(),
            glow: [],
            feedDir: 'all',
            feedOpen: true,
            showIn: true,
            showOut: true,
            showThreat: true,
            failed: false,
            isFullscreen: false,
            signedOut: false,
            tip: '', tipX: 0, tipY: 0,
            banner: '',
            alert: null,
            now: '',
            quiet: '',
            highlighted: null,
            attacker: null, attackerBusy: false, attackerMessage: '', attackerFailed: false,
            paused: false,
            view: 'globe',
            follow: true,
            spin: false,
            speed: 1,
            sound: false,
            tv: false,
            uiAwake: true,
            statusList: ['inbox', 'spam', 'rejected', 'delayed', 'sent', 'retrying', 'bounced', 'guess', 'abroad', 'blocked', 'phishing'],
            shown: { inbox: true, spam: true, rejected: true, delayed: true, sent: true, retrying: true, bounced: true, guess: true, abroad: true, blocked: true, phishing: true },
            colors: {
                inbox: '#10b981', spam: '#f59e0b', rejected: '#ef4444', delayed: '#94a3b8',
                sent: '#38bdf8', retrying: '#a78bfa', bounced: '#f43f5e',
                guess: '#ff2d78', abroad: '#fb923c', blocked: '#2dd4bf', phishing: '#ff3b30',
            },
            labels: {
                inbox: 'Delivered', spam: 'Spam', rejected: 'Refused', delayed: 'Delayed', sent: 'Sent', retrying: 'Retrying', bounced: 'Bounced',
                guess: 'Wrong password', abroad: 'Login abroad', blocked: 'Blocked', phishing: 'Phishing',
            },
            queue: [],
            k: 1,
            gen: 0,
            builtSize: null,
            resizeTimer: null,
            testOpen: false,
            testTo: (initial.test || {}).to || '',
            testMailboxes: (initial.test || {}).mailboxes || [],
            testReplyTo: '',
            testSending: false,
            testMessage: '',
            testFailed: false,

            // Everything that keeps running (timers, observers, the animation) is stopped by destroy() when the
            // map leaves the page, e.g. moving to another page without a reload: no polling for a page that is gone.
            stopped: false,
            running: [],
            observers: [],

            destroy() {
                this.stopped = true;
                this.running.forEach(clearInterval);
                this.observers.forEach(o => o.disconnect());
                clearTimeout(this.resizeTimer); clearTimeout(this.alertTimer); clearTimeout(this.sleepTimer); clearInterval(this.tvCycle);
            },

            init() {
                for (const m of initial.feed || []) { this.remember(m); this.feed.push({ ...m, fresh: false }); }
                const stored = (key) => { try { return localStorage.getItem(key); } catch (e) { return null; } };
                const saved = stored('mgl-test-reply');
                this.testReplyTo = this.testMailboxes.includes(saved) ? saved : (this.testMailboxes.find(b => b.startsWith('info@')) || this.testMailboxes[0] || '');
                this.speed = [0.5, 1, 2].includes(Number(stored('mgl-speed'))) ? Number(stored('mgl-speed')) : 1;
                this.view = stored('mgl-view') === 'flat' ? 'flat' : 'globe';
                this.follow = stored('mgl-follow') !== 'off';
                this.tick();
                this.running.push(setInterval(() => this.tick(), 1000), setInterval(() => this.poll(), 2000));
                document.addEventListener('fullscreenchange', () => { this.isFullscreen = !!document.fullscreenElement; });
                this.$watch('feedOpen', () => this.resized(true));
                // The header's real height places the feed and everything drawn over the map just below it,
                // whatever the screen width (the header wraps onto more rows on smaller screens).
                if (this.$refs.top) {
                    let headHeight = 0;
                    const setHead = () => {
                        const h = this.$refs.top.offsetHeight;
                        this.$root.style.setProperty('--mgl-head', h + 'px');
                        if (options.page && Math.abs(h - headHeight) > 8 && headHeight) { this.resized(true); }
                        headHeight = h;
                    };
                    setHead();
                    this.observers.push(new ResizeObserver(setHead));
                    this.observers.at(-1).observe(this.$refs.top);
                }
                if (options.page) {
                    document.addEventListener('keydown', (e) => {
                        if (['INPUT', 'SELECT', 'TEXTAREA'].includes(e.target.tagName)) { return; }
                        if (e.code === 'Space') { e.preventDefault(); this.togglePause(); }
                        if (e.key === 'Escape' && this.tv) { this.setTv(false); }
                    });
                    // A browser only allows full screen after a click: a TV screen opened from a bookmark goes full screen on its first click.
                    document.addEventListener('click', () => {
                        if (this.tv && !document.fullscreenElement) { document.documentElement.requestFullscreen?.().catch(() => {}); }
                    });
                    document.addEventListener('mousemove', () => this.wake());
                    document.addEventListener('touchstart', () => this.wake());
                    if (new URLSearchParams(location.search).get('tv') === '1') { this.setTv(true); }
                }
                window.mailMapLibs().then((world) => {
                    if (this.stopped) { return; }
                    this.world = world;
                    this.build();
                    this.gSetup(world);
                    this.observers.push(new ResizeObserver(() => this.resized()));
                    this.observers.at(-1).observe(this.$refs.frame);
                    this.running.push(setInterval(() => this.drawGlow(), 3000), setInterval(() => this.drawNight(), 60000));
                    requestAnimationFrame((t) => this.frame(t));
                }).catch(() => { this.failed = true; });
            },

            uid(m) { return m.key + ':' + m.status + ':' + m.at; },
            remember(m) { m.uid = this.uid(m); this.seen.add(m.uid); },

            // The clock, and a word when nothing has moved for a while.
            tick() {
                this.now = new Date().toLocaleTimeString('en-GB', { timeZone: window.mailGuardPlace.tz }) + ' ' + window.mailGuardPlace.zone;
                const latest = this.feed[0];
                if (!latest) { this.quiet = 'Waiting for the next email…'; return; }
                const mins = Math.floor((Date.now() - latest.at) / 60000);
                this.quiet = mins >= 2 ? `Quiet right now: the last email moved ${mins < 60 ? mins + ' minutes' : Math.floor(mins / 60) + ' h'} ago. Press 🧪 Test to see how they move.` : '';
            },

            async poll() {
                try {
                    const r = await fetch(`${options.since}?in=${this.last.in}&out=${this.last.out}&threat=${this.last.threat || 0}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (r.status === 401 || r.status === 419) { this.signedOut = true; return; }
                    if (!r.ok) { return; }
                    this.signedOut = false;
                    const data = await r.json();
                    this.last = data.last;
                    this.counters = data.counters;
                    for (const m of data.mail) {
                        if (this.seen.has(this.uid(m))) { continue; }
                        this.remember(m);
                        if (this.mode === 'replay') { continue; }
                        this.feed.unshift({ ...m, fresh: true });
                        if (this.mode === 'live') { this.queue.push(m); }
                    }
                    if (this.feed.length > 120) { this.feed.length = 120; }
                } catch (e) { /* the next poll tries again */ }
            },

            feedShown() { return this.feedDir === 'all' ? this.feed : this.feed.filter(m => m.dir === this.feedDir); },

            // Emails per minute over the last hour (incoming and outgoing stacked), and whether it is unusually busy.
            // One shape per direction (Alpine cannot repeat elements inside an SVG): a bar per minute, outgoing stacked on incoming.
            sparkPath(which) {
                const m = this.counters.minutes || { in: [], out: [] };
                const inn = m.in || [], out = m.out || [];
                const max = Math.max(4, ...inn.map((v, i) => v + (out[i] || 0)));
                return inn.map((v, i) => {
                    const inH = v / max * 22, outH = (out[i] || 0) / max * 22;
                    const [base, h] = which === 'in' ? [24, inH] : [24 - inH, outH];
                    return h > 0 ? `M${i * 2},${base}h1.6v${-h}h-1.6Z` : '';
                }).join('') || 'M0,24';
            },
            busy() {
                const m = this.counters.minutes || { in: [] };
                const totals = (m.in || []).map((v, i) => v + ((m.out || [])[i] || 0));
                if (totals.length < 60) { return ''; }
                const recent = totals.slice(-5).reduce((a, b) => a + b, 0) / 5;
                const usual = totals.slice(0, 55).reduce((a, b) => a + b, 0) / 55;
                return recent >= 3 && recent > usual * 3 ? `Busy: ${recent.toFixed(1)} a minute, about ${Math.round(recent / Math.max(usual, 0.1))}× the usual` : '';
            },
            perMinuteNow() {
                const m = this.counters.minutes || { in: [], out: [] };
                return (m.in || []).slice(-5).reduce((a, b) => a + b, 0) + (m.out || []).slice(-5).reduce((a, b) => a + b, 0);
            },

            size() {
                const box = this.$refs.frame.getBoundingClientRect();
                return [Math.max(box.width, 300), Math.max(box.height, 260)];
            },

            css(name) { return getComputedStyle(this.$root).getPropertyValue(name).trim(); },

            // A change in the map's size just scales the drawing. It is redrawn only when its shape changed a lot (or
            // the feed was hidden or shown), and only once nothing is flying: redrawing wipes everything in the air.
            resized(force = false) {
                if (!this.world) { return; }
                clearTimeout(this.resizeTimer);
                this.resizeTimer = setTimeout(() => {
                    const [w, h] = this.size();
                    const [bw, bh] = this.builtSize || [w, h];
                    const changed = Math.abs(w / h - bw / bh) / (bw / bh) > 0.12;
                    if (!force && !changed) { return; }
                    if (engine.flights.length > 0) { this.resized(force); return; }
                    this.build();
                }, 600);
            },

            build() {
                const [width, height] = this.size();
                this.builtSize = [width, height];
                engine.flights = [];
                const land = topojson.feature(this.world, this.world.objects.countries).features.filter(f => f.id !== '010');
                // On the full-screen page, leave room for the top bar (and the feed) so nothing sits under them.
                const bar = this.$root.querySelector('.mgl-top');
                const top = options.page ? Math.max(70, (bar ? bar.offsetHeight : 110) + 6) : 10;
                const right = options.page && width >= 900 && this.feedOpen ? 400 : 10;
                const bottom = options.page && width < 900 && this.feedOpen ? height * 0.38 + 10 : 10;
                this.projection = d3.geoNaturalEarth1().fitExtent([[10, top], [width - right, height - bottom]], { type: 'FeatureCollection', features: land });
                this.path = d3.geoPath(this.projection);

                const svg = d3.select(this.$refs.svg).attr('viewBox', `0 0 ${width} ${height}`);
                svg.selectAll('*').remove();
                const defs = svg.append('defs');
                const glow = defs.append('filter').attr('id', 'mgl-glow').attr('x', '-50%').attr('y', '-50%').attr('width', '200%').attr('height', '200%');
                glow.append('feGaussianBlur').attr('stdDeviation', 3).attr('result', 'b');
                const merge = glow.append('feMerge');
                merge.append('feMergeNode').attr('in', 'b');
                merge.append('feMergeNode').attr('in', 'SourceGraphic');
                // Night is shaded on land only (shading the sea drew a large lens shape across the map).
                const clipId = 'mgl-land-' + (options.page ? 'p' : 'd');
                defs.append('clipPath').attr('id', clipId).selectAll('path').data(land).join('path').attr('d', this.path);

                this.root = svg.append('g');
                this.root.append('g').selectAll('path').data(land).join('path')
                    .attr('d', this.path).attr('fill', this.css('--mgl-land')).attr('stroke', this.css('--mgl-border'))
                    .attr('stroke-width', 0.6).attr('vector-effect', 'non-scaling-stroke');
                this.nightLayer = this.root.append('g').style('pointer-events', 'none').attr('clip-path', `url(#${clipId})`);
                this.routeLayer = this.root.append('g');
                this.glowLayer = this.root.append('g');
                this.fxLayer = this.root.append('g');
                this.planeLayer = this.root.append('g');
                this.labelLayer = this.root.append('g').style('pointer-events', 'none');
                this.homeLayer = this.root.append('g');
                this.drawNight();

                const [hx, hy] = this.xy(this.home);
                const home = this.homeLayer.append('g').attr('transform', `translate(${hx},${hy})`);
                this.homeRing = home.append('circle').attr('r', 7).attr('fill', 'none').attr('stroke', '#00e68a').attr('stroke-width', 2).attr('vector-effect', 'non-scaling-stroke');
                home.append('circle').attr('r', 6).attr('fill', '#00e68a').attr('stroke', '#fff').attr('stroke-width', 2).attr('vector-effect', 'non-scaling-stroke');
                home.append('text').attr('x', 11).attr('y', 4).attr('font-size', 12.5).attr('font-weight', 800)
                    .attr('fill', '#fff').attr('paint-order', 'stroke').attr('stroke', this.css('--mgl-bg')).attr('stroke-width', 3).text(window.mailGuardPlace.name);
                this.breathe();

                this.zoom = d3.zoom().scaleExtent([1, 30]).on('zoom', (event) => {
                    this.root.attr('transform', event.transform);
                    this.k = event.transform.k;
                    this.homeLayer.selectAll('g').attr('transform', `translate(${hx},${hy}) scale(${1 / Math.sqrt(this.k)})`);
                });
                svg.call(this.zoom).on('dblclick.zoom', null);
                this.k = 1;
                this.redraw();
            },

            // Night and day: the half of the world where the sun is down is shaded, so a 3 a.m. sender stands out.
            drawNight() {
                if (!this.nightLayer) { return; }
                const now = new Date();
                const day = (Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), now.getUTCDate()) - Date.UTC(now.getUTCFullYear(), 0, 0)) / 864e5;
                const declination = 23.44 * Math.sin(2 * Math.PI * (284 + day) / 365);
                const sunLongitude = (12 - (now.getUTCHours() + now.getUTCMinutes() / 60)) * 15;
                const night = d3.geoCircle().center([sunLongitude + 180, -declination]);
                this.nightLayer.selectAll('path').data([night.radius(90)(), night.radius(84)()]).join('path')
                    .attr('d', this.path).attr('fill', '#000').attr('fill-opacity', (d, i) => i === 0 ? 0.22 : 0.18);
            },

            xy(p) { return this.projection([p.longitude, p.latitude]); },

            breathe() {
                const ring = this.homeRing;
                const loop = () => ring.attr('r', 7).attr('opacity', 0.9).transition().duration(1800).ease(d3.easeCubicOut)
                    .attr('r', 22).attr('opacity', 0).on('end', loop);
                loop();
            },

            // Incoming curves bend one way and outgoing the other, so the two directions never share a line.
            curve(m, bend = 0.22) {
                const out = m.dir === 'out';
                const [x1, y1] = out ? this.xy(this.home) : this.xy(m);
                const [x2, y2] = out ? this.xy(m) : this.xy(this.home);
                const dx = x2 - x1, dy = y2 - y1;
                return `M${x1},${y1} Q${(x1 + x2) / 2 - dy * bend},${(y1 + y2) / 2 + dx * bend} ${x2},${y2}`;
            },

            visible(m) { return ({ in: this.showIn, out: this.showOut, threat: this.showThreat }[m.dir] ?? true) && this.shown[m.status] !== false; },

            redraw() { this.drawRoutes(); this.drawGlow(); },

            // Routes view only: the lines summed up. Live and Replay show none, just what is moving.
            drawRoutes() {
                if (!this.root) { return; }
                const statuses = { in: ['inbox', 'spam', 'rejected', 'delayed'], out: ['sent', 'retrying', 'bounced'] };
                const lines = this.mode !== 'routes' ? [] : this.routes.flatMap(r => statuses[r.dir]
                    .filter(s => r[s] > 0 && this.visible({ dir: r.dir, status: s }))
                    .map((s, i) => ({ ...r, status: s, count: r[s], d: this.curve(r, (r.dir === 'out' ? 0.2 : 0.16) + i * 0.05) })));
                const max = d3.max(lines, l => l.count) || 1;
                const width = d3.scaleSqrt().domain([1, max]).range([1.2, 7]);

                this.routeLayer.selectAll('path').data(lines, d => d.key + d.status).join('path')
                    .attr('d', d => d.d).attr('fill', 'none').attr('stroke', d => this.colors[d.status])
                    .attr('stroke-opacity', 0.75).attr('stroke-width', d => width(d.count))
                    .attr('stroke-linecap', 'round').attr('vector-effect', 'non-scaling-stroke').style('cursor', 'pointer')
                    .on('mousemove', (e, d) => this.routeTip(e, d)).on('mouseleave', () => { this.tip = ''; })
                    .on('click', (e, d) => { window.location = d.url; });

                const points = this.mode !== 'routes' ? [] : this.routes.filter(r => (r.dir === 'in' ? this.showIn : this.showOut));
                this.routeLayer.selectAll('circle').data(points, d => d.key).join('circle')
                    .attr('cx', d => this.xy(d)[0]).attr('cy', d => this.xy(d)[1]).attr('r', d => 2.5 + Math.sqrt(d.total) * 1.1)
                    .attr('fill', d => d.dir === 'out' ? (d.bounced > d.sent ? '#f43f5e' : '#38bdf8') : (d.rejected > d.inbox + d.spam ? '#ef4444' : d.spam > d.inbox ? '#f59e0b' : '#10b981'))
                    .attr('stroke', this.css('--mgl-border')).attr('stroke-width', 1).attr('vector-effect', 'non-scaling-stroke').style('cursor', 'pointer')
                    .on('mousemove', (e, d) => this.routeTip(e, d)).on('mouseleave', () => { this.tip = ''; })
                    .on('click', (e, d) => { window.location = d.url; });
            },

            // Live: places mail came from or went to in the last 10 minutes glow, fading as they get older.
            drawGlow() {
                if (!this.glowLayer) { return; }
                const now = Date.now();
                this.glow = this.glow.filter(g => now - g.t < 600000);
                const dots = this.mode === 'routes' ? [] : this.glow.filter(g => this.visible(g));
                this.glowLayer.selectAll('circle').data(dots, d => d.uid).join('circle')
                    .attr('cx', d => this.xy(d)[0]).attr('cy', d => this.xy(d)[1]).attr('r', 3.5)
                    .attr('fill', d => this.colors[d.status]).attr('stroke', this.css('--mgl-border')).attr('stroke-width', 1).attr('vector-effect', 'non-scaling-stroke')
                    .attr('opacity', d => Math.max(0.15, 1 - (now - d.t) / 600000));
            },

            // Words on the map, in Live only (Replay moves too fast to read them), and never more than four at once.
            text(layer, x, y, color, words) {
                const s = 1 / Math.sqrt(this.k);
                const shown = layer.selectAll('text').nodes();
                if (shown.length >= 4) { shown[0].remove(); }
                return layer.append('text').attr('x', x).attr('y', y).attr('font-size', 12.5 * s).attr('font-weight', 700).attr('fill', color)
                    .attr('paint-order', 'stroke').attr('stroke', this.css('--mgl-bg')).attr('stroke-width', 3).text(words);
            },

            // One clock for everything: flights, the launch queue and the replay all move by the same (pausable,
            // speed-adjusted) time. A hidden tab pauses it; coming back, things carry on instead of jumping.
            frame(now) {
                if (this.stopped) { return; } // the map has left the page
                const dt = Math.min(100, now - (engine.last || now));
                engine.last = now;
                if (!this.paused) {
                    const step = dt * this.speed;
                    engine.clock += step;
                    if (this.mode === 'replay' && engine.replay) { this.replayStep(step); }
                    engine.sinceLaunch += step;
                    if (this.queue.length && engine.sinceLaunch >= 1100) {
                        engine.sinceLaunch = 0;
                        const m = this.queue.shift();
                        // Pretend emails join the feed as they take off, so the feed and the map move together.
                        if (m.test) { this.feed.unshift({ ...m, uid: m.key, fresh: true }); }
                        this.launch(m);
                    }
                    for (const f of engine.flights) {
                        f.elapsed += step;
                        const t = Math.min(1, f.elapsed / f.duration);
                        f.move(ease(t));
                        if (t >= 1) { f.done = true; f.land(); }
                    }
                    engine.flights = engine.flights.filter(f => !f.done);
                }
                // The globe is redrawn every frame (it can be turned by hand even while paused).
                if (this.view === 'globe' && engine.g) { this.gDraw(dt); }
                if (!this.stopped) { requestAnimationFrame((t) => this.frame(t)); }
            },

            // ---- The globe ------------------------------------------------------------------------------
            // A canvas over the same frame as the flat map. Flights fly great-circle routes lifted off the
            // surface; mail from the hidden side shows as an arrow on the rim; a small flat map shows the whole
            // world; the globe turns towards threats and drifts back to face the company when left alone.

            setView(view) {
                if (view === this.view) { return; }
                this.view = view;
                try { localStorage.setItem('mgl-view', view); } catch (e) { /* private window */ }
                this.gen++;
                engine.flights.forEach(f => f.cleanup?.());
                engine.flights = [];
                engine.marks = [];
                this.planeLayer?.selectAll('*').interrupt().remove();
                this.fxLayer?.selectAll('*').interrupt().remove();
                this.labelLayer?.selectAll('*').interrupt().remove();
                this.tip = '';
                if (view === 'flat') { this.$nextTick(() => { this.build(); }); }
            },

            gSetup(world) {
                const canvas = this.$refs.globe;
                if (!canvas) { return; }
                const g = engine.g = {
                    canvas, ctx: canvas.getContext('2d'),
                    land: topojson.feature(world, world.objects.countries),
                    borders: topojson.mesh(world, world.objects.countries, (a, b) => a !== b),
                    graticule: d3.geoGraticule10(),
                    projection: d3.geoOrthographic().clipAngle(90),
                    radar: this.$refs.radar, radarCtx: this.$refs.radar?.getContext('2d'),
                    flat: null, zoomK: 1, rotation: null, rest: null, turn: null, lastTouch: 0, dragging: false, hits: [], w: 0, h: 0, dpr: 1,
                    reduceMotion: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
                    font: getComputedStyle(this.$root).fontFamily || 'monospace',
                };
                const home = [this.home.longitude, this.home.latitude];
                g.rest = [-home[0] + 8, -home[1] - 18, 0];
                g.rotation = g.rest.slice();
                g.path = d3.geoPath(g.projection, g.ctx);
                // Turn by dragging, zoom with the wheel; a click (not a drag) opens the email under the pointer.
                d3.select(canvas).call(d3.drag().clickDistance(4)
                    .on('start', () => { g.dragging = true; g.turn = null; })
                    .on('drag', (e) => {
                        const k = 75 / g.projection.scale();
                        g.rotation = [g.rotation[0] + e.dx * k, Math.max(-80, Math.min(80, g.rotation[1] - e.dy * k)), 0];
                        g.lastTouch = performance.now();
                    })
                    .on('end', () => { g.dragging = false; g.lastTouch = performance.now(); }));
                canvas.addEventListener('wheel', (e) => {
                    e.preventDefault();
                    g.zoomK = Math.max(0.7, Math.min(5, g.zoomK * (e.deltaY < 0 ? 1.12 : 1 / 1.12)));
                    g.lastTouch = performance.now();
                }, { passive: false });
                canvas.addEventListener('mousemove', (e) => {
                    const hit = this.gHit(e);
                    canvas.style.cursor = hit ? 'pointer' : '';
                    if (hit) { hit.route ? this.routeTip(e, hit.route) : this.itemTip(e, hit.m); } else if (this.tip) { this.tip = ''; }
                });
                canvas.addEventListener('mouseleave', () => { this.tip = ''; });
                canvas.addEventListener('click', (e) => {
                    const hit = this.gHit(e);
                    if (hit?.route?.url) { window.location = hit.route.url; return; }
                    if (hit?.m) { this.openItem(hit.m); }
                });
                g.radar?.addEventListener('click', (e) => {
                    if (!g.flat) { return; }
                    const box = g.radar.getBoundingClientRect();
                    const ll = g.flat.invert([(e.clientX - box.left) * g.radar.width / box.width, (e.clientY - box.top) * g.radar.height / box.height]);
                    if (ll) { this.gLookAt(ll, 1100); }
                });
            },

            // What is under the pointer: a plane in the air (or a route's end in the Routes view).
            gHit(e) {
                const g = engine.g;
                const box = g.canvas.getBoundingClientRect();
                const x = e.clientX - box.left, y = e.clientY - box.top;
                let best = null, bestDistance = 16;
                for (const hit of g.hits) {
                    const d = Math.hypot(hit.x - x, hit.y - y);
                    if (d < bestDistance) { best = hit; bestDistance = d; }
                }
                return best;
            },

            // Turn smoothly to face a place (a little south of it, so what is north of it shows too).
            gLookAt(lonlat, ms) {
                const g = engine.g;
                if (!g) { return; }
                g.turn = { from: g.rotation.slice(), to: [-lonlat[0], -lonlat[1] - 12, 0], t: 0, ms };
                g.lastTouch = performance.now();
            },

            gZoom(f) { const g = engine.g; g.zoomK = Math.max(0.7, Math.min(5, g.zoomK * f)); g.lastTouch = performance.now(); },
            gReset() { const g = engine.g; g.zoomK = 1; g.turn = { from: g.rotation.slice(), to: g.rest.slice(), t: 0, ms: 900 }; },

            gLaunch(m) {
                const g = engine.g;
                const gen = this.gen;
                const home = [this.home.longitude, this.home.latitude], far = [m.longitude, m.latitude];
                const glowAndSound = () => { this.chime(m); this.glow.push({ ...m, t: Date.now() }); };
                const threat = m.dir === 'threat' || m.danger;
                if (threat && this.follow && this.mode === 'live' && !g.dragging) { this.gLookAt(d3.geoInterpolate(far, home)(0.35), 1400); }
                if (m.status === 'blocked') {
                    engine.marks.push({ kind: 'shield', m, at: engine.clock });
                    glowAndSound();
                    return;
                }
                const from = m.dir === 'out' ? home : far, to = m.dir === 'out' ? far : home;
                engine.flights.push({
                    m, from, to, elapsed: 0, globe: true, slot: (engine.slotN = (engine.slotN || 0) + 1) % 2,
                    duration: this.mode === 'replay' ? 2400 : 4200,
                    interp: d3.geoInterpolate(from, to),
                    height: Math.min(0.28, 0.06 + d3.geoDistance(from, to) * 0.07),
                    move() {},
                    land: () => {
                        if (gen !== this.gen) { return; }
                        engine.marks.push({ kind: 'land', m, to, at: engine.clock, words: this.mode === 'live' });
                        glowAndSound();
                    },
                });
            },

            // Fit the canvas to the frame and centre the globe in the part of the screen where the map is visible.
            gSize() {
                const g = engine.g;
                const frame = this.$refs.frame.getBoundingClientRect();
                const stage = this.$root.querySelector('.mgl-stage')?.getBoundingClientRect() || frame;
                const dpr = Math.min(2, window.devicePixelRatio || 1);
                if (g.w !== frame.width || g.h !== frame.height || g.dpr !== dpr) {
                    g.w = frame.width; g.h = frame.height; g.dpr = dpr;
                    g.canvas.width = Math.round(frame.width * dpr); g.canvas.height = Math.round(frame.height * dpr);
                    g.canvas.style.width = frame.width + 'px'; g.canvas.style.height = frame.height + 'px';
                }
                const cx = stage.left - frame.left + stage.width / 2, cy = stage.top - frame.top + stage.height / 2;
                g.radius = Math.max(80, Math.min(stage.width, stage.height) * 0.42);
                g.projection.translate([cx, cy]).scale(g.radius * g.zoomK).rotate(g.rotation);
            },

            gDraw(dt) {
                const g = engine.g, ctx = g.ctx, now = performance.now();
                // Turning: towards a place, back to the company after 7 quiet seconds, or slowly round (Spin / TV mode).
                if (g.turn) {
                    g.turn.t = Math.min(1, g.turn.t + dt / g.turn.ms);
                    g.rotation = d3.interpolate(g.turn.from, g.turn.to)(d3.easeCubicInOut(g.turn.t));
                    if (g.turn.t >= 1) { g.turn = null; }
                } else if (!g.dragging && now - g.lastTouch > 7000) {
                    if (this.spin && !g.reduceMotion) { g.rotation = [g.rotation[0] + dt * 0.006, g.rotation[1] + (g.rest[1] - g.rotation[1]) * Math.min(1, dt / 1600), 0]; }
                    else { g.rotation = g.rotation.map((v, i) => Math.abs(g.rest[i] - v) < 0.005 ? g.rest[i] : v + (g.rest[i] - v) * Math.min(1, dt / 1600)); }
                }
                this.gSize();
                const p = g.projection, path = g.path, [cx, cy] = p.translate(), r = p.scale();
                const centre = [-g.rotation[0], -g.rotation[1]];
                const facing = (ll) => d3.geoDistance(ll, centre) < Math.PI / 2 - 0.02;
                ctx.setTransform(g.dpr, 0, 0, g.dpr, 0, 0);
                ctx.clearRect(0, 0, g.w, g.h);
                g.hits = [];

                // The globe: a faint green atmosphere, the sea, a grid, land, borders, and the night side shaded.
                // Drawn once into a picture and reused until the globe turns, zooms or resizes (or the minute changes,
                // for the night side): redrawing every country 60 times a second is what makes a globe stutter.
                const date = new Date();
                const key = [g.rotation.map(v => v.toFixed(2)).join(','), p.scale().toFixed(1), cx.toFixed(1), cy.toFixed(1), g.w, g.h, g.dpr, date.getUTCHours() * 60 + date.getUTCMinutes()].join('|');
                if (key !== g.baseKey) {
                    g.base ??= document.createElement('canvas');
                    if (g.base.width !== g.canvas.width || g.base.height !== g.canvas.height) { g.base.width = g.canvas.width; g.base.height = g.canvas.height; }
                    const b = g.base.getContext('2d');
                    b.setTransform(g.dpr, 0, 0, g.dpr, 0, 0);
                    b.clearRect(0, 0, g.w, g.h);
                    const bp = d3.geoPath(p, b);
                    const halo = b.createRadialGradient(cx, cy, r * 0.95, cx, cy, r * 1.18);
                    halo.addColorStop(0, 'rgba(56, 189, 248, .16)'); halo.addColorStop(1, 'rgba(56, 189, 248, 0)');
                    b.fillStyle = halo; b.beginPath(); b.arc(cx, cy, r * 1.18, 0, 2 * Math.PI); b.fill();
                    const sea = b.createRadialGradient(cx - r * 0.35, cy - r * 0.35, r * 0.1, cx, cy, r);
                    sea.addColorStop(0, '#13223a'); sea.addColorStop(1, '#0a1222');
                    b.fillStyle = sea; b.beginPath(); bp({ type: 'Sphere' }); b.fill();
                    b.strokeStyle = 'rgba(255, 255, 255, .045)'; b.lineWidth = 0.6; b.beginPath(); bp(g.graticule); b.stroke();
                    b.fillStyle = '#22304a'; b.beginPath(); bp(g.land); b.fill();
                    b.strokeStyle = '#2f3a45'; b.lineWidth = 0.6; b.beginPath(); bp(g.borders); b.stroke();
                    const day = (Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), date.getUTCDate()) - Date.UTC(date.getUTCFullYear(), 0, 0)) / 864e5;
                    const declination = 23.44 * Math.sin(2 * Math.PI * (284 + day) / 365);
                    const sunLongitude = (12 - (date.getUTCHours() + date.getUTCMinutes() / 60)) * 15;
                    b.fillStyle = 'rgba(0, 0, 0, .22)'; b.beginPath(); bp(d3.geoCircle().center([sunLongitude + 180, -declination]).radius(90)()); b.fill();
                    b.strokeStyle = 'rgba(0, 230, 138, .35)'; b.lineWidth = 1.2; b.beginPath(); bp({ type: 'Sphere' }); b.stroke();
                    g.baseKey = key;
                }
                ctx.setTransform(1, 0, 0, 1, 0, 0);
                ctx.drawImage(g.base, 0, 0);
                ctx.setTransform(g.dpr, 0, 0, g.dpr, 0, 0);

                const home = [this.home.longitude, this.home.latitude];
                // Routes view: great-circle lines, thicker for more mail, and a dot at each end.
                if (this.mode === 'routes') {
                    const statuses = { in: ['inbox', 'spam', 'rejected', 'delayed'], out: ['sent', 'retrying', 'bounced'] };
                    const max = d3.max(this.routes, x => x.total) || 1;
                    for (const route of this.routes) {
                        if (!(route.dir === 'in' ? this.showIn : this.showOut)) { continue; }
                        for (const s of statuses[route.dir]) {
                            if (!route[s] || this.shown[s] === false) { continue; }
                            ctx.strokeStyle = this.colors[s]; ctx.globalAlpha = 0.7; ctx.lineWidth = 1 + 5 * Math.sqrt(route[s] / max);
                            ctx.beginPath(); path({ type: 'LineString', coordinates: [[route.longitude, route.latitude], home] }); ctx.stroke();
                        }
                        ctx.globalAlpha = 1;
                        const ll = [route.longitude, route.latitude];
                        if (facing(ll)) {
                            const [x, y] = p(ll);
                            ctx.fillStyle = route.dir === 'out' ? '#38bdf8' : (route.rejected > route.inbox + route.spam ? '#ef4444' : route.spam > route.inbox ? '#f59e0b' : '#10b981');
                            ctx.beginPath(); ctx.arc(x, y, 3 + Math.sqrt(route.total), 0, 2 * Math.PI); ctx.fill();
                            g.hits.push({ x, y, route });
                        }
                    }
                }
                // Recent places glow (the last 10 minutes), fading.
                const nowMs = Date.now();
                for (const dot of this.glow) {
                    const ll = [dot.longitude, dot.latitude];
                    if (this.mode === 'routes' || !this.visible(dot) || !facing(ll)) { continue; }
                    const [x, y] = p(ll);
                    ctx.globalAlpha = Math.max(0.15, 1 - (nowMs - dot.t) / 600000);
                    ctx.fillStyle = this.colors[dot.status]; ctx.beginPath(); ctx.arc(x, y, 3.5, 0, 2 * Math.PI); ctx.fill();
                }
                ctx.globalAlpha = 1;
                // The route of the email the pointer is over in the feed.
                if (engine.hl && engine.hl.latitude != null) {
                    ctx.setLineDash([6, 5]); ctx.strokeStyle = this.colors[engine.hl.status]; ctx.lineWidth = 2.5;
                    ctx.beginPath(); path({ type: 'LineString', coordinates: [[engine.hl.longitude, engine.hl.latitude], home] }); ctx.stroke();
                    ctx.setLineDash([]);
                }

                const label = (x, y, text, color, weight = 700, align = 'left') => {
                    ctx.font = `${weight} 12px ${g.font}`;
                    ctx.textAlign = align; ctx.lineWidth = 3; ctx.strokeStyle = '#070c18'; ctx.strokeText(text, x, y);
                    ctx.fillStyle = color; ctx.fillText(text, x, y); ctx.textAlign = 'left';
                };
                // The company, breathing.
                if (facing(home)) {
                    const [hx, hy] = p(home);
                    const pulse = (now / 1800) % 1;
                    ctx.strokeStyle = `rgba(0, 230, 138, ${0.9 * (1 - pulse)})`; ctx.lineWidth = 2;
                    ctx.beginPath(); ctx.arc(hx, hy, 7 + pulse * 16, 0, 2 * Math.PI); ctx.stroke();
                    ctx.fillStyle = '#00e68a'; ctx.strokeStyle = '#fff'; ctx.lineWidth = 2;
                    ctx.beginPath(); ctx.arc(hx, hy, 6, 0, 2 * Math.PI); ctx.fill(); ctx.stroke();
                    label(hx + 11, hy + 4, window.mailGuardPlace.name, '#fff', 800);
                }

                // Flights: a short fading tail along the great circle, lifted in the middle, and the plane turning to follow it.
                const lifted = (f, s) => {
                    const ll = f.interp(s), q = p(ll), lift = 1 + f.height * Math.sin(Math.PI * s);
                    return { ll, x: cx + (q[0] - cx) * lift, y: cy + (q[1] - cy) * lift };
                };
                const hidden = [];
                for (const f of engine.flights) {
                    if (!f.globe) { continue; }
                    const m = f.m, s = ease(Math.min(1, f.elapsed / f.duration)), color = this.colors[m.status];
                    for (let i = 0; i < 12; i++) {
                        const a = Math.max(0, s - 0.12 * (i + 1) / 12), b = Math.max(0, s - 0.12 * i / 12);
                        if (b <= 0) { break; }
                        const A = lifted(f, a), B = lifted(f, b);
                        if (!facing(A.ll) || !facing(B.ll)) { continue; }
                        ctx.strokeStyle = color; ctx.globalAlpha = 0.9 * (1 - i / 12); ctx.lineWidth = 2.6 - i * 0.14;
                        ctx.beginPath(); ctx.moveTo(A.x, A.y); ctx.lineTo(B.x, B.y); ctx.stroke();
                    }
                    ctx.globalAlpha = 1;
                    const head = lifted(f, s);
                    if (!facing(head.ll)) { hidden.push({ f, ll: head.ll }); continue; }
                    const ahead = lifted(f, Math.min(1, s + 0.01));
                    const danger = !!m.danger;
                    ctx.save(); ctx.translate(head.x, head.y); ctx.rotate(Math.atan2(ahead.y - head.y, ahead.x - head.x)); ctx.scale(danger ? 0.8 : 0.6, danger ? 0.8 : 0.6);
                    ctx.fillStyle = color; ctx.globalAlpha = danger ? 0.35 : 0.22;
                    ctx.beginPath(); ctx.arc(0, 0, danger ? 13 + 4 * Math.sin(f.elapsed / 120) : 10, 0, 2 * Math.PI); ctx.fill();
                    ctx.globalAlpha = 1; ctx.strokeStyle = '#fff'; ctx.lineWidth = 1.2; ctx.beginPath();
                    if (m.dir === 'threat' && !danger) { ctx.moveTo(11, 0); ctx.lineTo(-8, -6); ctx.lineTo(-4, 0); ctx.lineTo(-8, 6); }
                    else { ctx.moveTo(11, 0); ctx.lineTo(-9, -8); ctx.lineTo(-5, 0); ctx.lineTo(-9, 8); }
                    ctx.closePath(); ctx.fill(); ctx.stroke();
                    ctx.restore();
                    g.hits.push({ x: head.x, y: head.y, m });
                    // The country riding with the plane: flag and name (just the flag in the replay, which moves too fast to read).
                    {
                        const flag = this.flagImage(m), full = this.mode === 'live';
                        const text = full ? this.tagText(m) : '';
                        ctx.font = `700 11px ${g.font}`;
                        const flagW = flag ? 16 : 0, textW = text ? ctx.measureText(text).width : 0;
                        const w = 6 + flagW + (flagW && text ? 5 : 0) + textW + (text ? 8 : 6) - (text ? 0 : 0), h = 18;
                        const tx = head.x + 9, ty = head.y + (f.slot ? 7 : -25);
                        if (flag || text) {
                            ctx.fillStyle = 'rgba(10, 12, 16, .88)'; ctx.strokeStyle = color; ctx.lineWidth = 1;
                            ctx.beginPath(); ctx.roundRect ? ctx.roundRect(tx, ty, w, h, 5) : ctx.rect(tx, ty, w, h); ctx.fill(); ctx.stroke();
                            if (flag) { ctx.drawImage(flag, tx + 6, ty + 3, 16, 12); ctx.strokeStyle = 'rgba(255, 255, 255, .25)'; ctx.strokeRect(tx + 6, ty + 3, 16, 12); }
                            if (text) { ctx.fillStyle = '#e6e8eb'; ctx.textAlign = 'left'; ctx.fillText(text, tx + 6 + flagW + (flagW ? 5 : 2), ty + 13); }
                        }
                    }
                }

                // Landings, blocks and their words, for a couple of seconds.
                engine.marks = engine.marks.filter(mark => engine.clock - mark.at < 3200);
                let slot = 0;
                for (const mark of engine.marks) {
                    const m = mark.m, color = this.colors[m.status], age = (engine.clock - mark.at) / 3200;
                    const ll = mark.kind === 'shield' ? [m.longitude, m.latitude] : mark.to;
                    if (!facing(ll)) { continue; }
                    const [x, y] = p(ll);
                    ctx.globalAlpha = 1 - age;
                    if (mark.kind === 'shield') {
                        const size = Math.min(1.3, 0.3 + age * 6);
                        ctx.save(); ctx.translate(x, y); ctx.scale(size, size);
                        ctx.fillStyle = this.colors.blocked; ctx.strokeStyle = '#fff'; ctx.lineWidth = 1.2;
                        ctx.beginPath(); ctx.moveTo(0, -11); ctx.lineTo(9, -7); ctx.lineTo(9, 1); ctx.bezierCurveTo(9, 6, 5, 9, 0, 12); ctx.bezierCurveTo(-5, 9, -9, 6, -9, 1); ctx.lineTo(-9, -7); ctx.closePath(); ctx.fill(); ctx.stroke();
                        ctx.strokeStyle = '#04111a'; ctx.lineWidth = 2.2; ctx.beginPath(); ctx.moveTo(-4, 0); ctx.lineTo(-1, 4); ctx.lineTo(5, -4); ctx.stroke();
                        ctx.restore();
                        if (this.mode === 'live') { label(x + 16, y - 10, 'Blocked: ' + (m.label || ''), this.colors.blocked); }
                        g.hits.push({ x, y, m });
                    } else if (['rejected', 'bounced', 'guess'].includes(m.status)) {
                        ctx.strokeStyle = color; ctx.lineWidth = 3.5;
                        ctx.beginPath(); ctx.moveTo(x - 8, y - 8); ctx.lineTo(x + 8, y + 8); ctx.moveTo(x + 8, y - 8); ctx.lineTo(x - 8, y + 8); ctx.stroke();
                    } else {
                        ctx.strokeStyle = color; ctx.lineWidth = m.danger ? 4 : 3;
                        ctx.beginPath(); ctx.arc(x, y, 5 + age * (m.danger ? 44 : 30), 0, 2 * Math.PI); ctx.stroke();
                    }
                    if (mark.words && mark.kind === 'land') {
                        const outcome = m.danger === 'virus' ? 'Virus refused' : this.labels[m.status];
                        const who = m.dir === 'out' ? (m.label || '') : (m.to || '').split(',')[0];
                        label(x + 12, y + (m.dir === 'out' ? -14 : 22 + (slot++ % 3) * 16), `${outcome}${who ? ': ' + who : ''}`, color);
                    }
                    ctx.globalAlpha = 1;
                }

                // Mail on the far side: an arrow on the rim pointing to where it is, with the place.
                const side = d3.geoAzimuthalEquidistant().rotate(g.rotation).translate([0, 0]).scale(1);
                hidden.slice(-8).forEach(({ f, ll }) => {
                    const [ax, ay] = side(ll);
                    const a = Math.atan2(ay, ax), color = this.colors[f.m.status];
                    const ex = cx + Math.cos(a) * (r + 16), ey = cy + Math.sin(a) * (r + 16);
                    ctx.save(); ctx.translate(ex, ey); ctx.rotate(a + Math.PI);
                    ctx.fillStyle = color; ctx.globalAlpha = 0.25; ctx.beginPath(); ctx.arc(0, 0, 13, 0, 2 * Math.PI); ctx.fill();
                    ctx.globalAlpha = 1; ctx.beginPath(); ctx.moveTo(8, 0); ctx.lineTo(-5, -6); ctx.lineTo(-5, 6); ctx.closePath(); ctx.fill();
                    ctx.restore();
                    g.hits.push({ x: ex, y: ey, m: f.m });
                    const align = Math.cos(a) < -0.3 ? 'right' : (Math.cos(a) > 0.3 ? 'left' : 'center');
                    const rimText = (f.m.dir === 'out' ? '→ ' : '') + (f.m.place || '').split(',')[0];
                    const lx = ex + Math.cos(a) * 18, ly = ey + Math.sin(a) * 18 + 4;
                    label(lx, ly, rimText, color, 700, align);
                    const rimFlag = this.flagImage(f.m);
                    if (rimFlag) {
                        ctx.font = `700 12px ${g.font}`;
                        const tw = ctx.measureText(rimText).width;
                        const fx = align === 'right' ? lx - tw - 20 : (align === 'center' ? lx - tw / 2 - 20 : lx + tw + 6);
                        ctx.drawImage(rimFlag, fx, ly - 10, 14, 10.5);
                    }
                });
                this.gRadar();
            },

            // The small flat map: every email in the air, and the part of the world the globe is facing.
            gRadar() {
                const g = engine.g, c = g.radarCtx;
                if (!c || !g.radar.offsetParent) { return; }
                const w = g.radar.width, h = g.radar.height;
                g.flat ??= d3.geoNaturalEarth1().fitSize([w, h], { type: 'Sphere' });
                g.flatPath ??= d3.geoPath(g.flat, c);
                if (!g.radarBase) {
                    g.radarBase = document.createElement('canvas');
                    g.radarBase.width = w; g.radarBase.height = h;
                    const rb = g.radarBase.getContext('2d'), rp = d3.geoPath(g.flat, rb);
                    rb.fillStyle = '#0c1527'; rb.beginPath(); rp({ type: 'Sphere' }); rb.fill();
                    rb.fillStyle = '#22304a'; rb.beginPath(); rp(g.land); rb.fill();
                }
                c.clearRect(0, 0, w, h);
                c.drawImage(g.radarBase, 0, 0);
                c.fillStyle = 'rgba(0, 230, 138, .08)'; c.strokeStyle = 'rgba(0, 230, 138, .5)'; c.lineWidth = 1.5;
                c.beginPath(); g.flatPath(d3.geoCircle().center([-g.rotation[0], -g.rotation[1]]).radius(Math.min(90, 90 / g.zoomK))()); c.fill(); c.stroke();
                for (const f of engine.flights) {
                    if (!f.globe) { continue; }
                    const [x, y] = g.flat(f.interp(ease(Math.min(1, f.elapsed / f.duration))));
                    c.fillStyle = this.colors[f.m.status]; c.beginPath(); c.arc(x, y, 5, 0, 2 * Math.PI); c.fill();
                }
                const [hx, hy] = g.flat([this.home.longitude, this.home.latitude]);
                c.fillStyle = '#00e68a'; c.strokeStyle = '#fff'; c.lineWidth = 2; c.beginPath(); c.arc(hx, hy, 5, 0, 2 * Math.PI); c.fill(); c.stroke();
            },

            // A country's flag (MailBosun's own copy, /flags/xx.svg), loaded once and kept.
            flagUrl(m) { return m && /^[A-Z]{2}$/.test(m.country || '') ? `/flags/${m.country.toLowerCase()}.svg` : null; },
            flagImage(m) {
                const url = this.flagUrl(m);
                if (!url) { return null; }
                engine.flags ??= {};
                if (!engine.flags[url]) { const img = new Image(); img.src = url; engine.flags[url] = img; }
                const img = engine.flags[url];
                return img.complete && img.naturalWidth > 0 ? img : null;
            },
            // What the tag on a plane says: where it came from, or where it is going.
            tagText(m) { return (m.dir === 'out' ? '→ ' : '') + (m.countryName || (m.place || '').split(', ').pop() || 'Unknown'); },

            togglePause() { this.paused = !this.paused; },
            setSpeed(v) { this.speed = v; try { localStorage.setItem('mgl-speed', String(v)); } catch (e) { /* private window */ } },

            // One email (or attack) moving. Mail is a paper plane, a password-guessing attempt a dart, a block a shield.
            launch(m) {
                if (!this.root || !this.visible(m)) { return; }
                if (m.danger || m.status === 'blocked') { this.raiseAlert(m); }
                if (m.latitude == null) { this.chime(m); return; }
                if (this.view === 'globe' && engine.g) { this.gLaunch(m); return; }
                if (m.status === 'blocked') { this.shield(m); return; }
                const gen = this.gen;
                const words = this.mode === 'live';
                const s = 1 / Math.sqrt(this.k);
                const color = this.colors[m.status];
                const danger = !!m.danger;
                const turnedAway = ['rejected', 'bounced'].includes(m.status) || m.status === 'guess';
                const waits = ['delayed', 'retrying'].includes(m.status);

                // A short tail that fades out behind: three strokes of the same path, each shorter and brighter.
                const d = this.curve(m);
                const probe = this.fxLayer.append('path').attr('d', d).attr('fill', 'none').attr('stroke', 'none');
                const node = probe.node();
                const length = node.getTotalLength();
                const tail = Math.min(length * 0.12, 70 * s);
                const strokes = [[tail, 7, 0.14], [tail * 0.6, 2.4, 0.4], [tail * 0.28, 2.4, 0.95]].map(([dash, width, opacity]) =>
                    ({ dash, el: this.fxLayer.append('path').attr('d', d).attr('fill', 'none').attr('stroke', color).attr('stroke-opacity', opacity)
                        .attr('stroke-width', width).attr('stroke-linecap', 'round').attr('vector-effect', 'non-scaling-stroke')
                        .attr('stroke-dasharray', `${dash} ${length * 2}`).attr('stroke-dashoffset', dash) }));
                const line = d3.selectAll([probe.node(), ...strokes.map(x => x.el.node())]);

                const [fx, fy] = this.xy(m);
                this.fxLayer.append('circle').attr('cx', fx).attr('cy', fy).attr('r', 2).attr('fill', 'none').attr('stroke', color)
                    .attr('stroke-width', 2).attr('vector-effect', 'non-scaling-stroke')
                    .transition().duration(1200).attr('r', 18 * s).attr('opacity', 0).remove();
                // The country riding with the plane (flag and name; just the flag in the replay).
                const tag = this.planeLayer.append('g').attr('class', 'mgl-tag').style('pointer-events', 'none');
                const tagSlot = (engine.slotN = (engine.slotN || 0) + 1) % 2;
                {
                    const flagUrl = this.flagUrl(m), text = words ? this.tagText(m) : '';
                    if (flagUrl || text) {
                        const bg = tag.append('rect').attr('rx', 5).attr('height', 18).attr('fill', 'rgba(10, 12, 16, .88)').attr('stroke', color).attr('stroke-width', 1).attr('vector-effect', 'non-scaling-stroke');
                        if (flagUrl) { tag.append('image').attr('href', flagUrl).attr('x', 6).attr('y', 3).attr('width', 16).attr('height', 12).attr('preserveAspectRatio', 'none'); }
                        const label = text ? tag.append('text').attr('x', flagUrl ? 27 : 8).attr('y', 13).attr('font-size', 11).attr('font-weight', 700).attr('fill', '#e6e8eb').text(text) : null;
                        bg.attr('width', (flagUrl ? 22 : 0) + (label ? label.node().getComputedTextLength() + (flagUrl ? 13 : 16) : 6));
                    }
                }

                // The icon, turning to follow its route. Click it to open that email; hover for the details.
                const head = this.planeLayer.append('g').attr('class', 'mgl-plane').style('cursor', m.test ? 'default' : 'pointer')
                    .on('click', () => this.openItem(m))
                    .on('mousemove', (e) => this.itemTip(e, m)).on('mouseleave', () => { this.tip = ''; });
                head.append('circle').attr('r', danger ? 14 : 10).attr('fill', color).attr('opacity', danger ? 0.35 : 0.22);
                if (danger) {
                    head.append('circle').attr('class', 'mgl-danger-ring').attr('r', 14).attr('fill', 'none').attr('stroke', color).attr('stroke-width', 2).attr('vector-effect', 'non-scaling-stroke');
                }
                head.append('path').attr('d', m.dir === 'threat' && !danger ? ICONS.dart : ICONS.plane).attr('fill', color).attr('stroke', '#fff').attr('stroke-width', 1.2)
                    .attr('stroke-linejoin', 'round').attr('vector-effect', 'non-scaling-stroke');
                if (m.dir !== 'threat' || danger) {
                    head.append('path').attr('d', 'M11,0 L-5,0').attr('stroke', '#fff').attr('stroke-opacity', 0.7).attr('stroke-width', 1).attr('vector-effect', 'non-scaling-stroke');
                }
                const place = (at) => {
                    const p = node.getPointAtLength(at);
                    const a = node.getPointAtLength(Math.max(0, at - 1)), b = node.getPointAtLength(Math.min(length, at + 1));
                    head.attr('transform', `translate(${p.x},${p.y}) rotate(${Math.atan2(b.y - a.y, b.x - a.x) * 180 / Math.PI}) scale(${(danger ? 0.8 : 0.6) * s})`);
                    tag.attr('transform', `translate(${p.x + 9 * s},${p.y + (tagSlot ? 7 : -25) * s}) scale(${s})`);
                    if (danger) { head.select('.mgl-danger-ring').attr('r', 12 + 6 * Math.abs(Math.sin(at / 18))); }
                };
                place(0);

                engine.flights.push({
                    elapsed: 0,
                    // About 4 seconds live, quicker in the replay (a whole day in one minute).
                    duration: this.mode === 'replay' ? 2400 : 4200,
                    move: (t) => {
                        const at = t * length;
                        place(at);
                        strokes.forEach(x => x.el.attr('stroke-dashoffset', x.dash - at));
                    },
                    land: () => {
                        head.remove();
                        tag.remove();
                        if (gen !== this.gen) { line.remove(); return; }
                        const p = node.getPointAtLength(length);
                        line.transition().duration(450).attr('opacity', 0).remove();
                        if (turnedAway) {
                            const c = 8 * s;
                            const cross = this.fxLayer.append('g').attr('transform', `translate(${p.x},${p.y})`);
                            cross.append('path').attr('d', `M${-c},${-c}L${c},${c}M${c},${-c}L${-c},${c}`).attr('stroke', color).attr('stroke-width', 3.5)
                                .attr('stroke-linecap', 'round').attr('vector-effect', 'non-scaling-stroke');
                            cross.transition().delay(1500).duration(1000).attr('opacity', 0).remove();
                        } else if (waits) {
                            this.fxLayer.append('circle').attr('cx', p.x).attr('cy', p.y).attr('r', 5 * s).attr('fill', color)
                                .attr('stroke', '#fff').attr('stroke-width', 1).attr('vector-effect', 'non-scaling-stroke')
                                .transition().duration(600).attr('r', 8 * s).transition().duration(600).attr('r', 5 * s)
                                .transition().duration(600).attr('r', 8 * s).transition().duration(900).attr('opacity', 0).remove();
                        }
                        if (!turnedAway && !waits || danger) {
                            // Taken in (or a danger that got through): a ring spreads where it landed, bigger and twice for dangers.
                            for (const delay of danger ? [0, 500, 1000] : [0]) {
                                this.fxLayer.append('circle').attr('cx', p.x).attr('cy', p.y).attr('r', 5).attr('fill', 'none').attr('stroke', color)
                                    .attr('stroke-width', danger ? 4 : 3).attr('vector-effect', 'non-scaling-stroke')
                                    .transition().delay(delay).duration(1800).ease(d3.easeCubicOut).attr('r', (danger ? 46 : 32) * s).attr('opacity', 0).remove();
                            }
                        }
                        if (words) {
                            const outcome = m.danger === 'virus' ? 'Virus refused' : this.labels[m.status];
                            const who = m.dir === 'out' ? (m.label || '') : (m.to || '').split(',')[0];
                            this.slot = ((this.slot || 0) + 1) % 3;
                            const dy = m.dir === 'out' ? -22 * s : (22 + this.slot * 16) * s;
                            this.text(this.labelLayer, p.x + 10 * s, p.y + dy, color, `${outcome}${who ? ': ' + who : ''}`)
                                .transition().delay(3000).duration(900).attr('opacity', 0).remove();
                        }
                        this.chime(m);
                        this.glow.push({ ...m, t: Date.now() });
                        this.drawGlow();
                    },
                });
            },

            // An address blocked at the firewall: a shield appears where the attacker is, and pulses.
            shield(m) {
                const s = 1 / Math.sqrt(this.k);
                const [x, y] = this.xy(m);
                const g = this.planeLayer.append('g').attr('transform', `translate(${x},${y}) scale(${0.2 * s})`).style('cursor', 'pointer')
                    .on('click', () => this.openItem(m))
                    .on('mousemove', (e) => this.itemTip(e, m)).on('mouseleave', () => { this.tip = ''; });
                g.append('path').attr('d', ICONS.shield).attr('fill', this.colors.blocked).attr('fill-opacity', 0.9).attr('stroke', '#fff').attr('stroke-width', 1.2).attr('vector-effect', 'non-scaling-stroke');
                g.append('path').attr('d', 'M-4,0 L-1,4 L5,-4').attr('fill', 'none').attr('stroke', '#04111a').attr('stroke-width', 2.2).attr('stroke-linecap', 'round').attr('vector-effect', 'non-scaling-stroke');
                g.transition().duration(500).ease(d3.easeBackOut).attr('transform', `translate(${x},${y}) scale(${1.3 * s})`)
                    .transition().delay(5000).duration(1000).attr('opacity', 0).remove();
                if (this.mode === 'live') {
                    this.text(this.labelLayer, x + 14 * s, y - 12 * s, this.colors.blocked, 'Blocked: ' + (m.label || ''))
                        .transition().delay(5000).duration(900).attr('opacity', 0).remove();
                }
                this.chime(m);
                this.glow.push({ ...m, t: Date.now() });
            },

            // Phishing, a virus or a block: a banner at the top for a few seconds (click to see it).
            raiseAlert(m) {
                if (this.mode === 'replay') { return; }
                const text = m.status === 'blocked' ? `🛡 Blocked ${m.label || ''}: ${m.subject?.replace(/^Blocked: /, '') || ''}`
                    : m.danger === 'virus' ? `☣ Virus refused from ${m.from || 'an unknown sender'}`
                    : `⚠ Phishing email to ${m.to || 'a mailbox'}: “${m.subject || ''}”`;
                this.alert = { text, url: m.test ? null : m.url, danger: m.status !== 'blocked' };
                clearTimeout(this.alertTimer);
                this.alertTimer = setTimeout(() => { this.alert = null; }, 9000);
            },

            // Optional sounds, off by default: a soft tick for refused mail, a low buzz for wrong passwords,
            // two notes for a block, and an alarm for phishing and viruses. Nothing for ordinary mail.
            toggleSound() {
                this.sound = !this.sound;
                if (this.sound && !engine.audio) {
                    try { engine.audio = new (window.AudioContext || window.webkitAudioContext)(); } catch (e) { this.sound = false; }
                }
                if (this.sound) { this.tone(880, 0.08, 'sine', 0.06); }
            },
            tone(freq, seconds, type, volume, delay = 0) {
                const ctx = engine.audio;
                if (!ctx) { return; }
                const start = ctx.currentTime + delay;
                const osc = ctx.createOscillator(), gain = ctx.createGain();
                osc.type = type; osc.frequency.value = freq;
                gain.gain.setValueAtTime(0.0001, start);
                gain.gain.exponentialRampToValueAtTime(volume, start + 0.01);
                gain.gain.exponentialRampToValueAtTime(0.0001, start + seconds);
                osc.connect(gain).connect(ctx.destination);
                osc.start(start); osc.stop(start + seconds + 0.02);
            },
            chime(m) {
                if (!this.sound || this.mode !== 'live') { return; }
                if (m.danger) { [0, 0.22, 0.44].forEach((d, i) => this.tone(i % 2 ? 660 : 880, 0.18, 'square', 0.08, d)); }
                else if (m.status === 'blocked') { this.tone(520, 0.08, 'sine', 0.08); this.tone(780, 0.1, 'sine', 0.08, 0.1); }
                else if (m.status === 'guess') { this.tone(180, 0.12, 'sawtooth', 0.05); }
                else if (m.status === 'rejected') { this.tone(1400, 0.03, 'sine', 0.04); }
            },

            // TV mode, for an office screen: full screen, buttons hidden until the mouse moves, the screen kept
            // awake, and every 15 minutes the last 24 hours' routes for 45 seconds before going back to Live.
            async setTv(on) {
                this.tv = on;
                // On a TV the globe turns slowly by itself.
                this.spin = on;
                clearInterval(this.tvCycle);
                if (on) {
                    this.feedOpen = window.innerWidth >= 1400;
                    try { if (!document.fullscreenElement) { await document.documentElement.requestFullscreen?.(); } } catch (e) { /* needs a click first */ }
                    try { this.wakeLock = await navigator.wakeLock?.request('screen'); } catch (e) { /* not supported */ }
                    this.tvCycle = setInterval(async () => {
                        if (this.paused) { return; }
                        await this.setMode('routes', 1);
                        setTimeout(() => { if (this.tv) { this.setMode('live'); } }, 45000);
                    }, 15 * 60000);
                    this.wake();
                } else {
                    this.feedOpen = true;
                    this.uiAwake = true;
                    try { await this.wakeLock?.release(); } catch (e) { /* already released */ }
                    if (document.fullscreenElement) { document.exitFullscreen(); }
                }
                this.resized(true);
            },
            wake() {
                this.uiAwake = true;
                clearTimeout(this.sleepTimer);
                if (this.tv) { this.sleepTimer = setTimeout(() => { this.uiAwake = false; }, 3000); }
            },

            async setMode(mode, days = 1) {
                this.gen++;
                engine.replay = null;
                engine.flights = [];
                engine.marks = [];
                this.queue = [];
                this.planeLayer?.selectAll('*').interrupt().remove();
                this.fxLayer?.selectAll('*').interrupt().remove();
                this.labelLayer?.selectAll('*').interrupt().remove();
                this.mode = mode;
                this.days = days;
                this.tip = '';
                this.banner = '';
                const json = async (url) => (await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })).json();
                if (mode === 'routes') {
                    this.banner = 'Loading routes…';
                    this.routes = await json(`${options.routes}?days=${days}`);
                    const total = this.routes.reduce((n, r) => n + r.total, 0);
                    this.banner = `Routes, ${days === 1 ? 'last 24 hours' : 'last ' + days + ' days'}: ${total} email${total === 1 ? '' : 's'} · click a line to see them`;
                }
                if (mode === 'live') {
                    this.feed = (await json(options.replay)).slice(-60).reverse().map(m => { this.remember(m); return { ...m, fresh: false }; });
                }
                this.redraw();
                if (this.view === 'globe' && engine.g && mode !== 'live') { this.gReset(); }
                if (mode === 'replay') { this.startReplay(await json(options.replay)); }
            },

            // The last 24 hours, both ways, played back in one minute (at 1×) on the same clock as everything else.
            startReplay(all) {
                this.feed = [];
                if (!all.length) { this.banner = 'Nothing in the last 24 hours'; return; }
                engine.replay = { items: all, index: 0, elapsed: 0, start: all[0].at, end: Math.max(all[all.length - 1].at, all[0].at + 1), span: 60000, shown: '' };
            },
            replayStep(step) {
                const r = engine.replay;
                r.elapsed += step;
                const virtual = r.start + (r.end - r.start) * Math.min(1, r.elapsed / r.span);
                while (r.index < r.items.length && r.items[r.index].at <= virtual) {
                    const m = r.items[r.index++];
                    this.feed.unshift({ ...m, uid: this.uid(m) + ':r', fresh: true });
                    if (this.feed.length > 120) { this.feed.length = 120; }
                    this.launch(m);
                }
                const label = 'Replay · ' + new Date(virtual).toLocaleString('en-GB', { timeZone: window.mailGuardPlace.tz, weekday: 'short', hour: '2-digit', minute: '2-digit' }) + ' ' + window.mailGuardPlace.zone
                    + (r.elapsed >= r.span ? ' · finished' : '');
                if (label !== r.shown) { r.shown = label; this.banner = label; }
            },

            // Pretend traffic: every kind of email and attack, to see how each one moves. Nothing is sent or saved.
            async simulate() {
                this.testOpen = false;
                if (this.mode !== 'live') { await this.setMode('live'); }
                this.paused = false;
                const now = Date.now();
                const time = new Date(now).toLocaleTimeString('en-GB', { timeZone: window.mailGuardPlace.tz });
                const fake = [
                    ['in', 'inbox', 'London, United Kingdom', 51.51, -0.13, 'partner.co.uk', 'Signed contract attached'],
                    ['out', 'sent', 'Mountain View, United States', 37.42, -122.08, 'gmail.com', 'Re: Quotation for valves'],
                    ['in', 'spam', 'Shenzhen, China', 22.54, 114.06, 'cheap-led.cn', 'Best price LED lights!!!'],
                    ['threat', 'guess', 'Moscow, Russia', 55.76, 37.62, '185.220.101.4', `12 wrong passwords for info@${window.mailGuardPlace.domain} (imap)`],
                    ['in', 'rejected', 'São Paulo, Brazil', -23.55, -46.63, 'hr-notice.com.br', 'Salary increase approval'],
                    ['out', 'sent', 'Dublin, Ireland', 53.35, -6.26, 'client.example', 'Daily report'],
                    ['threat', 'blocked', 'Moscow, Russia', 55.76, 37.62, '185.220.101.4', 'Blocked: guessing passwords'],
                    ['in', 'delayed', 'Ashburn, United States', 39.04, -77.49, 'newsletter.io', 'Weekly digest'],
                    ['threat', 'phishing', 'Lagos, Nigeria', 6.52, 3.38, 'micros0ft-verify.com', 'Your mailbox will be closed today'],
                    ['in', 'inbox', 'Lagos, Nigeria', 6.52, 3.38, 'mybank.example', 'Account statement'],
                    ['out', 'retrying', 'Johannesburg, South Africa', -26.2, 28.05, 'supplier.co.za', 'Purchase order 114'],
                    ['threat', 'abroad', 'Frankfurt, Germany', 50.11, 8.68, '91.12.4.7', `ada.obi@${window.mailGuardPlace.domain} logged in from Germany`],
                    ['in', 'rejected', 'Mumbai, India', 19.08, 72.88, 'invoice-pdf.in', 'Invoice attached', 'virus'],
                    ['out', 'bounced', 'Singapore', 1.35, 103.82, 'old-client.sg', 'Invoice 2231'],
                ];
                const COUNTRY_CODES = {'London, United Kingdom': 'GB', 'Mountain View, United States': 'US', 'Shenzhen, China': 'CN', 'Moscow, Russia': 'RU', 'São Paulo, Brazil': 'BR', 'Dublin, Ireland': 'IE', 'Ashburn, United States': 'US', 'Lagos, Nigeria': 'NG', 'Johannesburg, South Africa': 'ZA', 'Frankfurt, Germany': 'DE', 'Mumbai, India': 'IN', 'Singapore': 'SG'};
                fake.forEach(([dir, status, place, latitude, longitude, label, subject, danger], i) => {
                    this.queue.push({
                        key: `test-${now}-${i}`, test: true, dir, status, place, latitude, longitude, label, subject,
                        danger: danger || (status === 'phishing' ? 'phishing' : null),
                        at: now, time, url: null, country: COUNTRY_CODES[place] || null, countryName: place.split(', ').pop(),
                        from: dir === 'out' ? `you@${window.mailGuardPlace.domain}` : (dir === 'threat' && status !== 'phishing' ? label : `someone@${label}`),
                        to: dir === 'out' ? `someone@${label}` : `info@${window.mailGuardPlace.domain}`,
                        reason: { rejected: danger ? 'This message contains a virus' : 'Refused at the door', delayed: 'Asked to try again later (greylisting)', retrying: 'Their server said try later', bounced: 'Their server refused it' }[status] || null,
                    });
                });
                engine.sinceLaunch = 99999;
            },

            // A real email out to an outside address; replies come back to the chosen company mailbox.
            async sendTest() {
                this.testSending = true;
                this.testMessage = '';
                this.testFailed = false;
                try { localStorage.setItem('mgl-test-reply', this.testReplyTo); } catch (e) { /* private window */ }
                try {
                    const r = await fetch(options.testEmail, {
                        method: 'POST', credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': options.csrf },
                        body: JSON.stringify({ to: this.testTo, reply_to: this.testReplyTo }),
                    });
                    const data = await r.json().catch(() => ({}));
                    if (r.ok) {
                        this.testMessage = data.message;
                        if (this.mode !== 'live') { await this.setMode('live'); }
                    } else {
                        this.testFailed = true;
                        this.testMessage = r.status === 429 ? 'Three test emails per 10 minutes at most. Try again in a few minutes.'
                            : (Object.values(data.errors || {})[0]?.[0] || data.message || 'It could not be sent.');
                    }
                } catch (e) {
                    this.testFailed = true;
                    this.testMessage = 'No connection to MailBosun. Try again.';
                }
                this.testSending = false;
            },

            // A click on an email or an attack: an attack opens the attacker's card, anything else its list.
            openItem(m) {
                if (!m || m.test) { return; }
                if (m.attacker) { this.showAttacker(m.attacker); return; }
                if (m.url) { window.location = m.url; }
            },

            // The attacker card: what this address did in the last 30 days, and Block / Unblock.
            async showAttacker(ip) {
                this.attacker = { ip, loading: true };
                this.attackerMessage = '';
                try {
                    const r = await fetch(`${options.attacker}?ip=${encodeURIComponent(ip)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (r.status === 401 || r.status === 419) { this.signedOut = true; return; }
                    this.attacker = r.ok ? await r.json() : { ip, error: 'Could not load this address.' };
                } catch (e) {
                    this.attacker = { ip, error: 'Could not load this address.' };
                }
            },

            async attackerAct(what, period) {
                if (!this.attacker || this.attackerBusy) { return; }
                const ip = this.attacker.ip;
                const question = what === 'block'
                    ? `Block ${ip} ${period === 'forever' ? 'for good' : (period === 'day' ? 'for 24 hours' : 'for 7 days')}? The firewall drops everything from it: email, webmail and websites.`
                    : `Unblock ${ip}?`;
                if (!window.confirm(question)) { return; }
                this.attackerBusy = true;
                this.attackerMessage = '';
                try {
                    const r = await fetch(what === 'block' ? options.attackerBlock : options.attackerUnblock, {
                        method: 'POST', credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': options.csrf },
                        body: JSON.stringify({ ip, for: period }),
                    });
                    const data = await r.json().catch(() => ({}));
                    this.attackerFailed = !r.ok || data.ok === false;
                    this.attackerMessage = data.message || (r.ok ? 'Done.' : 'Not done.');
                    if (data.attacker) { this.attacker = data.attacker; }
                } catch (e) {
                    this.attackerFailed = true;
                    this.attackerMessage = 'Could not reach MailBosun.';
                }
                this.attackerBusy = false;
            },

            // Hovering an item in the feed draws its route.
            highlight(m) {
                this.highlighted = m ? m.uid : null;
                engine.hl = m && m.status !== 'blocked' ? { ...m } : null;
                this.fxLayer?.selectAll('.mgl-hl').remove();
                if (!m || m.latitude == null || !this.root || m.status === 'blocked') { return; }
                this.fxLayer.append('path').attr('class', 'mgl-hl').attr('d', this.curve(m)).attr('fill', 'none').attr('stroke', this.colors[m.status])
                    .attr('stroke-width', 3.5).attr('stroke-dasharray', '6 5').attr('vector-effect', 'non-scaling-stroke');
            },

            placeTip(event) {
                const box = this.$refs.frame.getBoundingClientRect();
                this.tipX = Math.max(8, Math.min(event.clientX - box.left + 14, box.width - 310));
                this.tipY = Math.max(event.clientY - box.top - 10, 8);
            },

            itemTip(event, m) {
                this.placeTip(event);
                const what = m.danger === 'virus' ? 'Virus refused' : this.labels[m.status];
                this.tip = `<strong style="color:${this.colors[m.status]}">${esc(what)}</strong>${m.test ? ' <span style="color:#facc15">(test)</span>' : ''}<br>`
                    + `${esc(m.subject || m.reason || '')}<br><span style="opacity:.8">${esc(m.from || '?')} → ${esc(m.to || '?')}</span><br>`
                    + `<span style="opacity:.7">${esc(m.place || '')}${m.test ? '' : ' · click to open'}</span>`;
            },

            routeTip(event, d) {
                this.placeTip(event);
                const parts = (d.dir === 'out' ? ['sent', 'retrying', 'bounced'] : ['inbox', 'spam', 'rejected', 'delayed'])
                    .filter(s => d[s]).map(s => `<span style="color:${this.colors[s]}">${d[s]} ${this.labels[s].toLowerCase()}</span>`);
                const heading = d.dir === 'out' ? `${esc(window.mailGuardPlace.name)} → ${esc(d.place)}` : `${esc(d.place)} → ${esc(window.mailGuardPlace.name)}`;
                const domains = (d.domains || []).length ? `<br><span style="opacity:.8">${d.dir === 'out' ? 'To' : 'From'}: ${d.domains.map(esc).join(', ')}</span>` : '';
                this.tip = `<strong>${heading}</strong><br>${d.total} email${d.total === 1 ? '' : 's'}: ${parts.join(' · ')}${domains}<br><span style="opacity:.7">Click to see them</span>`;
            },

            zoomBy(f) { if (this.view === 'globe' && engine.g) { this.gZoom(f); return; } d3.select(this.$refs.svg).transition().duration(350).call(this.zoom.scaleBy, f); },
            resetZoom() { if (this.view === 'globe' && engine.g) { this.gReset(); return; } d3.select(this.$refs.svg).transition().duration(500).call(this.zoom.transform, d3.zoomIdentity); },
            toggleFollow() { this.follow = !this.follow; try { localStorage.setItem('mgl-follow', this.follow ? 'on' : 'off'); } catch (e) { /* private window */ } },
            fullscreen() { document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen?.(); },
        };
    };
</script>
