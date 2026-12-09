# MailBosun

Email security for cPanel/WHM servers. MailBosun watches every login and every email on the server, catches intruders and phishing, blocks attackers, and tells you in plain words what happened and what to do.

- **Intruders:** wrong-password attacks, logins from abroad, impossible travel (one account in two countries too fast), taken-over accounts sending mass mail. It can lock the account and block the attacker by itself.
- **Phishing:** scores every incoming email (fake senders, look-alike domains, staff names on outside addresses, dangerous links and attachments), moves it to Spam and blocks the sender.
- **Payment fraud:** fake emails from a director ("CEO fraud"), look-alikes of suppliers the staff already deal with, replies redirected to a look-alike address, "urgent and confidential" payment requests and changed bank details.
- **"Was this you?":** after an unusual sign-in, the person gets an email with "Yes, it was me" and "No". "No" raises a critical alert, locks the account and blocks the address.
- **Live map:** every email arriving and leaving, and every attack, as it happens, on a globe or a flat map, with a TV mode for the office screen.
- **Server health:** blocklists, SPF/DKIM/DMARC, certificates, disk and mail queue, checked daily, with DMARC report reading.
- **Accounts:** the 2-month password rule, unused accounts, outside forwarders, locked accounts.
- **Security score:** A to F, with exactly what costs points and how to fix it.
- **Reports:** daily, weekly and monthly summaries by email and as PDF.
- **Alerts:** email, push notifications (install it as an app on your phone), text messages (Termii), and an optional AI agent (Claude) that investigates alerts and proposes fixes for your approval.
- **People:** admin, responder and viewer roles. Every login needs a password and an authenticator code.

## What it needs

- A cPanel/WHM server (AlmaLinux, Rocky, CloudLinux) with Exim and Dovecot, as cPanel sets them up
- Root access (MailBosun reads the mail logs and manages the firewall). On shared hosting without root, you get MailBosun Lite instead (see below)
- PHP 8.3 or 8.4 from EasyApache 4, with `pdo_mysql`, `intl` and `gmp` (or `bcmath`) and the usual extensions; the installer checks
- MySQL or MariaDB (cPanel's)
- CSF or firewalld, to block attackers

## Install

One installer for both editions: it looks at where it runs and installs the one that fits.

| Where you run it | What it installs |
|---|---|
| As root on your own cPanel/WHM server (VPS or dedicated) | **MailBosun**: the whole server |
| As a cPanel account on shared hosting (no root) | **MailBosun Lite**: that account's mailboxes |
| Anywhere else | Nothing; it explains what is supported |

As root on the server (or, on shared hosting, in cPanel > Advanced > Terminal):

```bash
curl -fsSL https://github.com/jonadabemeribe-a11y/mailbosun/releases/latest/download/install.sh -o install.sh
bash install.sh
```

It asks for the email domain, company name, time zone and who gets alerts, then:

1. creates a database and two logins for it (the screen's login cannot change tables),
2. installs the screen at `https://security.<your domain>`, run by the cPanel account that owns the domain, with a free certificate,
3. installs the watcher in `/usr/local/mailbosun` (root only), run every minute, plus a live watcher for the map,
4. emails you a link to choose your password.

**MailBosun starts watch-only.** It records, alerts and reports, but changes nothing on the server and touches no account until you switch each protection on in **Settings**: automatic blocking, account locking, phishing moves, spam settings, the password rule.

The questions can be answered on the command line instead: `bash install.sh --help`.

### MailBosun Lite (shared hosting)

Shared hosting gives no access to the server's logs or firewall, so Lite does what one cPanel account can:
phishing and payment-fraud detection in the account's own mailboxes (moving them to Spam, blocking senders),
the health checks, forwarders and unused accounts, the password rule, DMARC reports, the security score,
reports and alerts. It cannot see logins (wrong passwords, logins from abroad), block attackers' addresses,
show the live map or send "Was this you?" emails, and its screen says so.

It installs into `~/mailbosun` with one database and a cron job in the account (cPanel > Cron Jobs if the host
does not allow `crontab`), and needs PHP 8.3 or 8.4 from the host. The command is `~/bin/mailbosun`, with the
same words as below. To get everything, install the full MailBosun as root on a VPS, or ask your host to.

## Day to day

```bash
mailbosun status                  # is everything running?
mailbosun update                  # install the latest release; settings and data are kept
mailbosun user ada@example.com "Ada Obi" --role=responder   # add a login
mailbosun logs                    # the watcher's last lines
mailbosun uninstall               # lift MailBosun's blocks and remove it (--purge also deletes its data)
```

## Looking after several servers

An IT support company can watch all its clients' servers from one screen. On your own MailBosun, set `GUARD_HUB=true` (both `.env` files) and run `mailbosun update`: a **Servers** page appears. Press **Add a server** to get a key, then on that client's MailBosun open **Settings → Central dashboard** and enter your dashboard's address and the key.

Each server then sends its grade, alert counts, the titles of its open alerts and today's numbers every 5 minutes. It never sends email contents or passwords, and the dashboard gets no access to the server. The dashboard raises its own critical alert when a server reports a new critical alert or goes silent for 15 minutes, and its card links to that server's own MailBosun. **New key** or **Remove** withdraws a server's key at once.

## Settings in .env

The installer writes these. To change one, edit both `/usr/local/mailbosun/.env` and `/home/<account>/mailbosun/.env`, then run `mailbosun update`.

| Setting | What it is |
| --- | --- |
| `GUARD_COMPANY` | Company name on the screen, the map and in reports |
| `GUARD_TIMEZONE` | Time zone for days, hours and the daily report |
| `GUARD_ACCOUNTS` | `cpanel_user:domain` watched from the start; the Domains page adds more |
| `GUARD_DOMAIN` | Main email domain (default: the first account's) |
| `GUARD_HOME_COUNTRY` | Home country (default: the time zone's country) |
| `GUARD_HOME_NAME`, `GUARD_HOME_LAT`, `GUARD_HOME_LON` | Where the map draws the company (default: the time zone's city) |
| `GUARD_SERVER_IPS` | The server's own addresses, never blocked (default: read from cPanel) |
| `GUARD_ALERT_EMAILS` | Who gets alerts until it is changed in Settings |
| `GUARD_FIREWALL` | `csf`, `firewalld` or `auto` |
| `GUARD_HUB` | `true` makes this install a central dashboard for several servers (the Servers page) |

## Development

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan test
```

The tests run as a fictional company (see `phpunit.xml`) and never touch a real server: the server, location lookups and administrator addresses are replaced by fakes.

`bash installer/build-release.sh` builds `dist/mailbosun.tgz`, the file the installer downloads.

## Licence

MailBosun is free software under the [GNU Affero General Public License v3.0](LICENSE): you may use, study, change and share it. If you change it and offer it to others over a network (for example as a hosted service), you must publish your changes under the same licence.
