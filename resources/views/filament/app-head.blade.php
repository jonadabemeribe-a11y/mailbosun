{{-- Makes MailBosun installable (phone or computer) and able to show push notifications for alerts. --}}
<link rel="manifest" href="{{ route('pwa.manifest') }}">
<link rel="apple-touch-icon" href="/icons/apple-touch-180.png">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="vapid-public-key" content="{{ config('webpush.vapid.public_key') }}">
<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () { navigator.serviceWorker.register('/sw.js').catch(function () {}); });
    }
    window.addEventListener('beforeinstallprompt', function (event) {
        event.preventDefault();
        window.__mgInstall = event;
        window.dispatchEvent(new CustomEvent('mg-install-available'));
    });
    window.addEventListener('appinstalled', function () { window.__mgInstall = null; window.dispatchEvent(new CustomEvent('mg-installed')); });

    // On-screen alerts: while MailBosun is open, check every 15 seconds and show a notification for each new critical or warning alert.
    // The search box shows the shortcut for this computer: Cmd K on a Mac, Ctrl K elsewhere.
    if (/Mac|iPhone|iPad/.test(navigator.platform || '')) { document.documentElement.classList.add('mg-mac'); }
    window.mgLocalAlerts = function () {
        if (window.__mgLocalTimer || !('Notification' in window) || Notification.permission !== 'granted') { return; }
        var last = 0;
        try { last = parseInt(localStorage.getItem('mg-local-last') || '0', 10); } catch (e) {}
        var check = function () {
            fetch('/alerts/latest?after=' + last, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (data) {
                    if (!data) { return; }
                    (data.alerts || []).forEach(function (a) {
                        var title = (a.severity === 'critical' ? '🔴 MailBosun: critical alert' : '🟠 MailBosun: warning');
                        var options = { body: a.title + (a.action_taken ? ' — ' + a.action_taken : ''), tag: 'alert-' + a.id, icon: '/icons/icon-192.png', badge: '/icons/badge-96.png', requireInteraction: a.severity === 'critical', data: { url: '/alerts' } };
                        navigator.serviceWorker && navigator.serviceWorker.ready
                            ? navigator.serviceWorker.ready.then(function (reg) { reg.showNotification(title, options); })
                            : new Notification(title, options);
                    });
                    last = Math.max(last, data.last_id || 0);
                    try { localStorage.setItem('mg-local-last', String(last)); } catch (e) {}
                }).catch(function () {});
        };
        check();
        window.__mgLocalTimer = setInterval(check, 15000);
    };
    window.mgLocalAlertsStop = function () { clearInterval(window.__mgLocalTimer); window.__mgLocalTimer = null; };

    // The "Install app" and notification buttons in the top bar.
    window.mgAppButtons = function () {
        var key = (document.querySelector('meta[name="vapid-public-key"]') || {}).content || '';
        var csrf = function () { return (document.querySelector('meta[name="csrf-token"]') || {}).content || ''; };
        var post = function (url, body) {
            return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(body) });
        };
        var toBytes = function (base64) {
            var padded = (base64 + '='.repeat((4 - base64.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/');
            var raw = atob(padded), bytes = new Uint8Array(raw.length);
            for (var i = 0; i < raw.length; i++) { bytes[i] = raw.charCodeAt(i); }
            return bytes;
        };
        var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

        return {
            canInstall: !!window.__mgInstall,
            installed: standalone,
            ios: /iphone|ipad|ipod/i.test(navigator.userAgent) && !standalone,
            pushSupported: !!key && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window,
            permission: 'Notification' in window ? Notification.permission : 'unsupported',
            subscribed: false,
            localMode: (function () { try { return localStorage.getItem('mg-local-alerts') === 'on'; } catch (e) { return false; } })(),
            busy: false,
            note: '',
            init() {
                var self = this;
                window.addEventListener('mg-install-available', function () { self.canInstall = true; });
                window.addEventListener('mg-installed', function () { self.canInstall = false; self.installed = true; });
                if (this.localMode && this.permission === 'granted') {
                    this.subscribed = true;
                    window.mgLocalAlerts();
                } else if (this.pushSupported && this.permission === 'granted') {
                    this.subscribe(true);
                }
            },
            // When the browser's push service fails (Edge on some Windows computers), alerts still pop up while MailBosun is open.
            useLocalAlerts() {
                try { localStorage.setItem('mg-local-alerts', 'on'); } catch (e) {}
                this.localMode = true;
                this.subscribed = true;
                window.mgLocalAlerts();
                this.flash('This browser\'s push service is not working, so alerts will pop up while MailBosun is open (any tab, minimised, or as the installed app). For alerts when it is closed, use Chrome or your phone.');
            },
            install() {
                if (this.ios) { this.flash('On iPhone: tap Share, then "Add to Home Screen".'); return; }
                var prompt = window.__mgInstall, self = this;
                if (!prompt) { return; }
                prompt.prompt();
                prompt.userChoice.then(function (choice) { window.__mgInstall = null; self.canInstall = false; if (choice.outcome === 'accepted') { self.installed = true; } });
            },
            toggleNotifications() {
                if (this.subscribed && this.localMode) {
                    try { localStorage.removeItem('mg-local-alerts'); } catch (e) {}
                    this.localMode = false;
                    this.subscribed = false;
                    window.mgLocalAlertsStop && window.mgLocalAlertsStop();
                    return this.flash('Alerts are off on this device.');
                }
                if (this.subscribed) { return this.unsubscribe(); }
                var self = this;
                this.busy = true;
                Notification.requestPermission().then(function (permission) {
                    self.permission = permission;
                    if (permission === 'granted') { return self.subscribe(false); }
                    self.flash('Notifications were blocked. Allow them for this site in the browser or phone settings.');
                }).finally(function () { self.busy = false; });
            },
            subscribe(quiet) {
                var self = this;
                var fresh = function (registration) {
                    return registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: toBytes(key) });
                };
                return navigator.serviceWorker.register('/sw.js').then(function () { return navigator.serviceWorker.ready; }).then(function (registration) {
                    return registration.pushManager.getSubscription().then(function (existing) {
                        if (!existing) { return fresh(registration); }
                        // A subscription made earlier with another key cannot be reused: replace it.
                        var current = existing.options && existing.options.applicationServerKey;
                        var same = current && btoa(String.fromCharCode.apply(null, new Uint8Array(current))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '') === key;
                        return same ? existing : existing.unsubscribe().then(function () { return fresh(registration); });
                    }).catch(function (error) {
                        // Some browsers refuse once if an old subscription is in the way: clear it and try again.
                        if (error && error.name === 'InvalidStateError') {
                            return registration.pushManager.getSubscription().then(function (old) { return old ? old.unsubscribe() : null; }).then(function () { return fresh(registration); });
                        }
                        throw error;
                    });
                }).then(function (subscription) {
                    var body = subscription.toJSON();
                    body.contentEncoding = (PushManager.supportedContentEncodings || ['aes128gcm'])[0];
                    return post('/push-subscriptions', body).then(function (response) {
                        if (!response.ok) { var e = new Error('The server did not save it (' + response.status + ').'); e.name = 'SaveError'; throw e; }
                    });
                }).then(function () {
                    self.subscribed = true;
                    if (!quiet) { self.flash('Alerts will now pop up on this device.'); }
                }).catch(function (error) {
                    console.error('MailBosun notifications:', error);
                    if (quiet) { return; }
                    if (error && error.name === 'AbortError' && Notification.permission === 'granted') { return self.useLocalAlerts(); }
                    var reason = (error && (error.name + ': ' + error.message)) || 'unknown';
                    var hint = /push service|AbortError|NotAllowedError/i.test(reason)
                        ? ' Check that notifications are allowed for this site (padlock icon in the address bar) and in Windows Settings → System → Notifications.'
                        : '';
                    self.flash('Could not turn notifications on: ' + reason + '.' + hint);
                });
            },
            unsubscribe() {
                var self = this;
                this.busy = true;
                return navigator.serviceWorker.ready.then(function (registration) { return registration.pushManager.getSubscription(); })
                    .then(function (subscription) {
                        if (!subscription) { return; }
                        return post('/push-subscriptions/remove', { endpoint: subscription.endpoint }).then(function () { return subscription.unsubscribe(); });
                    })
                    .then(function () { self.subscribed = false; self.flash('Notifications are off on this device.'); })
                    .finally(function () { self.busy = false; });
            },
            flash(text) { var self = this; this.note = text; clearTimeout(this._t); this._t = setTimeout(function () { self.note = ''; }, 5000); },
        };
    };
</script>
