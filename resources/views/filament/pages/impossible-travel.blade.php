<x-filament-panels::page>
    <style>
        .mgt-map { position: relative; height: 460px; border-radius: 14px; border: 1px solid rgba(255, 255, 255, .09); background: #070c18; overflow: hidden; }
        .mgt-map svg { display: block; width: 100%; height: 100%; }
        .mgt-empty { position: absolute; inset: 0; display: grid; place-items: center; color: #8b98ad; font-size: 13px; text-align: center; padding: 20px; }
        .mgt-list { width: 100%; border-collapse: collapse; font-size: 13px; }
        .mgt-list th { text-align: left; color: #8b98ad; font-size: 11px; text-transform: uppercase; letter-spacing: .08em; padding: 8px 6px; }
        .mgt-list td { padding: 9px 6px; border-top: 1px solid rgba(255, 255, 255, .06); vertical-align: top; }
        .mgt-list tr.hl td { background: rgba(255, 45, 120, .08); }
        .mgt-list a { color: #38bdf8; text-decoration: none; margin-right: 10px; white-space: nowrap; }
        .mgt-muted { color: #8b98ad; font-size: 12px; }
        .mgt-tag { font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 99px; background: rgba(255, 45, 120, .16); color: #ff7aa8; margin-left: 6px; }
        @media (max-width: 700px) { .mgt-map { height: 300px; } .mgt-list .mgt-hide { display: none; } }
    </style>

    <x-filament::section>
        <x-slot name="heading">Logins too far apart to travel between, last 90 days</x-slot>
        <x-slot name="description">Each line joins two logins to the same account that came faster than an airliner could fly (over 1,000 km apart in different countries, or 1,500 km inside one country, because mobile networks' locations are rough). It usually means two people are using the password: lock the account and have ICT set a new one. A VPN can also cause it.</x-slot>

        <div wire:ignore x-data="travelMap(@js($cases))" x-init="draw()">
            <div class="mgt-map" x-ref="frame">
                <svg x-ref="svg" role="img" aria-label="World map of logins too far apart to travel between"></svg>
                <div class="mgt-empty" x-show="cases.length === 0">No impossible travel in the last 90 days. Every account was used from places a person could get between in the time.</div>
            </div>

            <div style="overflow-x:auto; margin-top:14px;" x-show="cases.length > 0">
                <table class="mgt-list">
                    <thead><tr><th>When</th><th>Account</th><th>From → to</th><th class="mgt-hide">Distance</th><th class="mgt-hide">Apart</th><th></th></tr></thead>
                    <tbody>
                        <template x-for="c in cases" :key="c.id">
                            <tr :class="hl === c.id && 'hl'" x-on:mouseenter="hl = c.id; paint()" x-on:mouseleave="hl = null; paint()">
                                <td x-text="c.when" style="white-space:nowrap"></td>
                                <td><span x-text="c.email || '?'"></span><span class="mgt-tag" x-show="c.open">OPEN</span></td>
                                <td>
                                    <div><span x-text="c.from.place"></span> <span class="mgt-muted" x-text="(c.from.time ? c.from.time + ' · ' : '') + c.from.ip"></span></div>
                                    <div>→ <span x-text="c.to.place"></span> <span class="mgt-muted" x-text="(c.to.time ? c.to.time + ' · ' : '') + c.to.ip"></span></div>
                                </td>
                                <td class="mgt-hide" x-text="c.km.toLocaleString() + ' km'" style="white-space:nowrap"></td>
                                <td class="mgt-hide" x-text="c.minutes < 90 ? c.minutes + ' min' : (c.minutes / 60).toFixed(1) + ' h'" style="white-space:nowrap"></td>
                                <td style="text-align:right">
                                    <a :href="c.account_url" x-show="c.account_url">Open account</a>
                                    <a :href="c.logins_url">Logins</a>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
    </x-filament::section>

    <script>
        window.travelMap = (cases) => ({
            cases,
            hl: null,
            lines: null,
            async draw() {
                if (!window.mailMapLibs) { return; }
                let world;
                try { world = await window.mailMapLibs(); } catch (e) { return; }
                const svg = d3.select(this.$refs.svg);
                const box = this.$refs.frame.getBoundingClientRect();
                const land = topojson.feature(world, world.objects.countries);
                // Fit the map to the logins when there are some, else show the whole world.
                const points = cases.flatMap(c => [[c.from.lon, c.from.lat], [c.to.lon, c.to.lat]]);
                const projection = d3.geoNaturalEarth1();
                if (points.length) {
                    projection.fitExtent([[40, 40], [box.width - 40, box.height - 40]], { type: 'MultiPoint', coordinates: points });
                    if (projection.scale() > 900) { projection.scale(900); }
                } else {
                    projection.fitSize([box.width, box.height], { type: 'Sphere' });
                }
                const path = d3.geoPath(projection);
                svg.attr('viewBox', `0 0 ${box.width} ${box.height}`);
                svg.append('path').datum({ type: 'Sphere' }).attr('d', path).attr('fill', '#0b0f13');
                svg.append('path').datum(land).attr('d', path).attr('fill', '#1c2840').attr('stroke', '#070c18').attr('stroke-width', 0.6);
                this.lines = svg.append('g');
                this.path = path;
                this.projection = projection;
                this.paint();
            },
            paint() {
                if (!this.lines) { return; }
                const g = this.lines;
                g.selectAll('*').remove();
                const shown = [...this.cases].sort((a, b) => (a.id === this.hl) - (b.id === this.hl));
                for (const c of shown) {
                    const on = this.hl === null || this.hl === c.id;
                    const colour = c.open ? '#ff2d78' : '#f59e0b';
                    g.append('path').datum({ type: 'LineString', coordinates: [[c.from.lon, c.from.lat], [c.to.lon, c.to.lat]] })
                        .attr('d', this.path).attr('fill', 'none').attr('stroke', colour).attr('stroke-width', this.hl === c.id ? 3 : 1.8)
                        .attr('stroke-dasharray', '6 4').attr('opacity', on ? 0.95 : 0.15).style('cursor', 'pointer')
                        .on('mouseenter', () => { this.hl = c.id; this.paint(); }).on('mouseleave', () => { this.hl = null; this.paint(); });
                    for (const [p, label] of [[c.from, 'A'], [c.to, 'B']]) {
                        const [x, y] = this.projection([p.lon, p.lat]);
                        g.append('circle').attr('cx', x).attr('cy', y).attr('r', this.hl === c.id ? 6 : 4).attr('fill', colour).attr('stroke', '#fff').attr('stroke-width', 1).attr('opacity', on ? 1 : 0.2);
                        if (this.hl === c.id || this.cases.length <= 4) {
                            g.append('text').attr('x', x + 8).attr('y', y - 8).attr('fill', '#e6e8eb').attr('font-size', 11).attr('font-weight', 700)
                                .attr('paint-order', 'stroke').attr('stroke', '#070c18').attr('stroke-width', 3).text(`${label}: ${p.place}${p.time ? ' ' + p.time : ''}`);
                        }
                    }
                }
            },
        });
    </script>
</x-filament-panels::page>
