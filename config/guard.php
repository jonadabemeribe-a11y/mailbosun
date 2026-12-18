<?php

/*
| Where MailBosun finds things on the mail server. The defaults are a cPanel
| server's; tests point them at sample files. Settings people change on the
| screen (alert emails, limits, countries) live in the database instead.
*/

$accounts = array_values(array_filter(array_map('trim', explode(',', (string) env('GUARD_ACCOUNTS', '')))));
$list = fn (string $key) => array_values(array_filter(array_map('trim', explode(',', (string) env($key, '')))));
// The company's main email domain: set it, or it is the first watched account's domain.
$domain = env('GUARD_DOMAIN') ?: (isset($accounts[0]) && str_contains($accounts[0], ':') ? explode(':', $accounts[0], 2)[1] : 'example.com');

return [
    // The cPanel account(s) and email domain(s) watched from the start, as "cpanel_user:domain". Once the
    // server's domains have been listed, the Domains page decides which are watched.
    'accounts' => $accounts,

    // The company's main email domain (e.g. example.com).
    'domain' => $domain,

    // The company's own time zone: days and hours on the screen and in reports follow it.
    'timezone' => env('GUARD_TIMEZONE') ?: 'UTC',

    // The company name used on the screen, in reminder emails and in reports.
    'company' => env('GUARD_COMPANY') ?: 'Our company',

    // The home country (2 letters). Left empty, it is the country of the time zone (e.g. Africa/Lagos gives NG).
    'home_country' => env('GUARD_HOME_COUNTRY', ''),

    // Where the live map draws the company. Left empty, the time zone's city.
    'home' => [
        'name' => env('GUARD_HOME_NAME', ''),
        'latitude' => env('GUARD_HOME_LAT'),
        'longitude' => env('GUARD_HOME_LON'),
    ],

    // The mail server's own public addresses (comma-separated). Left empty, they are read from the server.
    'server_ips' => $list('GUARD_SERVER_IPS'),

    // Who gets alerts and the daily report until someone changes it on the Settings page.
    'alert_emails' => $list('GUARD_ALERT_EMAILS'),

    // Sister companies on the same server, whose domains look like ours on purpose (until changed in Settings).
    'related_domains' => $list('GUARD_RELATED_DOMAINS'),

    // How addresses are blocked: csf, firewalld, or auto (CSF when it is installed, otherwise firewalld).
    // This install is a central dashboard for several servers (an IT support company's own MailBosun): shows the Servers page.
    'hub' => (bool) env('GUARD_HUB', false),

    'firewall' => env('GUARD_FIREWALL') ?: 'auto',

    // full: the whole server, installed as root. lite: one cPanel account on shared hosting (no root), which
    // cannot read the server's logs or use its firewall, so logins, address blocking and the live map are left out.
    'edition' => env('GUARD_EDITION') === 'lite' ? 'lite' : 'full',

    // True only on the root-run copy that reads logs and acts on the server. The web copy never does.
    'runner' => (bool) env('GUARD_RUNNER', false),

    'paths' => [
        'maillog' => env('GUARD_MAILLOG', '/var/log/maillog'),
        'exim_log' => env('GUARD_EXIM_LOG', '/var/log/exim_mainlog'),
        'session_log' => env('GUARD_SESSION_LOG', '/usr/local/cpanel/logs/session_log'),
        'login_log' => env('GUARD_LOGIN_LOG', '/usr/local/cpanel/logs/login_log'),
        'home' => env('GUARD_HOME', '/home'),
        'valiases' => env('GUARD_VALIASES', '/etc/valiases'),
        'vfilters' => env('GUARD_VFILTERS', '/etc/vfilters'),
        // cPanel's list of domains whose mail is handled by another server.
        'remotedomains' => env('GUARD_REMOTEDOMAINS', '/etc/remotedomains'),
        // Location databases, first one found wins. DB-IP's free city file is refreshed monthly by the watcher.
        // The country ranges the mail server refuses (kept by MailBosun) and where they come from.
        'blocked_countries' => env('GUARD_BLOCKED_COUNTRIES', '/etc/mailbosun/blocked_countries'),
        'country_ranges' => env('GUARD_COUNTRY_RANGES', '/usr/share/GeoIP/dbip-country-lite.csv'),
        'geoip' => env('GUARD_GEOIP', '/usr/share/GeoIP/dbip-city-lite.mmdb,/usr/share/GeoIP/GeoLite2-City.mmdb,/usr/share/GeoIP/GeoLite2-Country.mmdb'),
    ],

    // The mailbox DMARC reports are sent to (the domain's _dmarc record names it).
    'dmarc_mailbox' => env('GUARD_DMARC_MAILBOX') ?: 'dmarc-reports@'.$domain,

    // How long a button waits for the server to carry out its request before answering (0 in tests).
    'action_wait_seconds' => (float) env('GUARD_ACTION_WAIT', 8),

    // The daily health check contacts outside servers (off in tests).
    'health_checks' => (bool) env('GUARD_HEALTH_CHECKS', true),

    // Every 30 minutes: warn when the main disk or the temporary storage is 80% full (App\Guard\StorageWatch).
    'storage_watch' => (bool) env('GUARD_STORAGE_WATCH', true),

    // Download DB-IP's free location database each month (off in tests).
    'location_updates' => (bool) env('GUARD_LOCATION_UPDATES', true),

    // The address reminder and alert emails come from.
    'from_address' => env('GUARD_FROM') ?: 'security-noreply@'.$domain,
];
