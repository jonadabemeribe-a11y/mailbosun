#!/bin/bash
# MailBosun installer for cPanel servers. It looks at where it runs and installs the edition that fits:
#
#   as root on a cPanel/WHM server (VPS or dedicated)   MailBosun: the whole server
#   as a cPanel account on shared hosting (no root)     MailBosun Lite: that account's mailboxes
#
#   bash install.sh                                     (asks a few questions)
#   bash install.sh --domain example.com --company "Example Ltd" --alert-email it@example.com \
#        --admin-email you@example.com --admin-name "Your Name" --yes
#
# MailBosun makes two copies: the screen in /home/<account>/mailbosun (run by the cPanel account that owns
# the domain, at https://security.<domain>) and the watcher in /usr/local/mailbosun (root only: reads the
# mail logs every minute and acts on the server). Lite is one copy in the account's own mailbosun folder.
# Both start WATCH-ONLY: they record, alert and report, and change nothing until each protection is
# switched on in Settings. Run it again to update; "mailbosun uninstall" removes it.
# Never prints a password or key.
set -euo pipefail
umask 077

REPO="${MAILBOSUN_REPO:-jonadabemeribe-a11y/mailbosun}"
RELEASE_URL="${MAILBOSUN_RELEASE_URL:-https://github.com/$REPO/releases/latest/download/mailbosun.tgz}"
CONF=/etc/mailbosun/install.conf
RUN=/usr/local/mailbosun

FRESH=0 DOMAIN="" COMPANY="" TIMEZONE="" ALERT_EMAIL="" ADMIN_EMAIL="" ADMIN_NAME="" HOST="" ACCT="" RELEASE="" YES=0 UPDATE=0

usage() { sed -n '2,16p' "$0" | sed 's/^# \{0,1\}//'; exit "${1:-0}"; }
say() { printf '\033[1;36m==>\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33m!!\033[0m %s\n' "$*" >&2; }
die() { printf '\033[1;31mxx\033[0m %s\n' "$*" >&2; exit 1; }
ask() { # $1 variable, $2 question, $3 default
  local answer
  [ -n "${!1}" ] && return 0
  if [ "$YES" = 1 ]; then printf -v "$1" '%s' "$3"; return 0; fi
  read -r -p "$2${3:+ [$3]}: " answer </dev/tty
  printf -v "$1" '%s' "${answer:-$3}"
}

while [ $# -gt 0 ]; do
  case "$1" in
    --domain) DOMAIN="$2"; shift 2 ;;
    --company) COMPANY="$2"; shift 2 ;;
    --timezone) TIMEZONE="$2"; shift 2 ;;
    --alert-email) ALERT_EMAIL="$2"; shift 2 ;;
    --admin-email) ADMIN_EMAIL="$2"; shift 2 ;;
    --admin-name) ADMIN_NAME="$2"; shift 2 ;;
    --host) HOST="$2"; shift 2 ;;
    --account) ACCT="$2"; shift 2 ;;
    --release) RELEASE="$2"; shift 2 ;;
    --update) UPDATE=1; shift ;;
    --yes|-y) YES=1; shift ;;
    -h|--help) usage 0 ;;
    *) warn "Unknown option: $1"; usage 1 ;;
  esac
done

# PHP 8.3/8.4 from EasyApache with the extensions MailBosun needs. $1: where to get what is missing.
find_php() {
  PHP=""
  for v in 84 83; do
    if [ -x "/opt/cpanel/ea-php$v/root/usr/bin/php" ]; then PHP="/opt/cpanel/ea-php$v/root/usr/bin/php"; PHPV="ea-php$v"; break; fi
  done
  [ -n "$PHP" ] || die "PHP 8.3 or 8.4 is needed (ea-php83 or ea-php84). $1"
  local missing="" ext
  for ext in pdo_mysql mbstring openssl curl dom xml intl fileinfo tokenizer ctype; do
    "$PHP" -m | grep -qix "$ext" || missing="$missing $ext"
  done
  "$PHP" -m | grep -qixE 'gmp|bcmath' || missing="$missing gmp(or bcmath)"
  [ -z "$missing" ] || die "$PHPV is missing:$missing. $1"
}

# The release: a file given with --release, or the latest from GitHub, checked against its checksum.
fetch_release() {
  TMP=$(mktemp -d); trap 'rm -rf "$TMP"' EXIT
  if [ -n "$RELEASE" ] && [ -f "$RELEASE" ]; then
    cp "$RELEASE" "$TMP/mailbosun.tgz"
  else
    say "Downloading ${RELEASE:-$RELEASE_URL}"
    curl -fsSL "${RELEASE:-$RELEASE_URL}" -o "$TMP/mailbosun.tgz" || die "Could not download the release."
    if curl -fsSL "${RELEASE:-$RELEASE_URL}.sha256" -o "$TMP/mailbosun.tgz.sha256" 2>/dev/null; then
      (cd "$TMP" && echo "$(cut -d' ' -f1 mailbosun.tgz.sha256)  mailbosun.tgz" | sha256sum -c --quiet) || die "The download is damaged (checksum differs)."
    fi
  fi
  # Releases list their files as "./artisan" (packed with "tar -C dir ."); accept "artisan" too.
  tar -tzf "$TMP/mailbosun.tgz" > "$TMP/files" 2>/dev/null || die "That file is not a MailBosun release (not a .tgz)."
  grep -qxE '(\./)?artisan' "$TMP/files" || die "That file is not a MailBosun release."
}

envget() { grep -E "^$1=" "$2" 2>/dev/null | head -1 | cut -d= -f2-; }

# ===========================================================================
# MailBosun Lite: one cPanel account on shared hosting, installed as that account (no root).
# ===========================================================================
install_lite() {
  ACCT=$(id -un)
  local HOMEDIR="${HOME:-}"
  [ -n "$HOMEDIR" ] && [ -d "$HOMEDIR/mail" ] || die "This account has no mail folder ($HOMEDIR/mail). Run the installer as the cPanel account whose email you want protected."
  local APP="$HOMEDIR/mailbosun" LCONF="$HOMEDIR/.mailbosun/install.conf" LOG="$HOMEDIR/mailbosun/storage/logs/watcher.log"
  find_php "Ask your host to add it: Lite cannot install PHP itself."

  # cPanel's account API, answered as JSON; PHP (already needed) reads the answers.
  api() { uapi --output=json "$@" 2>/dev/null; }
  pick() { "$PHP" -r '$r = json_decode(stream_get_contents(STDIN), true)["result"] ?? []; $d = $r["data"] ?? null; $x = $argv[2] ?? null; echo eval("return ".$argv[1].";") ?? "";' "$@"; }
  okay() { pick '$r["status"] ?? 0 ? "ok" : "FAILED: ".implode(" ", (array) ($r["errors"] ?? ["no answer"]))'; }

  if [ -f "$LCONF" ]; then
    UPDATE=1
    # shellcheck disable=SC1090
    . "$LCONF"
  fi

  if [ "$UPDATE" = 0 ]; then
    echo
    say "This installs MailBosun Lite in the cPanel account '$ACCT'."
    echo "    Lite checks this account's mailboxes for phishing and payment fraud (fake directors, look-alike"
    echo "    suppliers, changed bank details), runs the daily health checks (blocklists, SPF/DKIM/DMARC,"
    echo "    certificates), watches forwarders and unused accounts, reads DMARC reports and sends the reports."
    echo "    It cannot see logins or block attackers' addresses: on shared hosting only the host can."
    echo "    If this is your own VPS or dedicated server, stop now (Ctrl+C) and run this as root instead"
    echo "    (log in as root, or type: sudo -i) to get the full MailBosun."
    echo
    local go=""
    ask go "Install MailBosun Lite here? (yes/no)" "yes"
    case "${go,,}" in y|yes) ;; *) die "Nothing installed." ;; esac

    local MAIN
    MAIN=$(api DomainInfo list_domains | pick '$d["main_domain"] ?? ""')
    say "A few questions about the company MailBosun will protect."
    ask DOMAIN "Main email domain" "$MAIN"
    [ -n "$DOMAIN" ] || die "The email domain is needed."
    DOMAIN="${DOMAIN,,}"
    ask COMPANY "Company name" "$DOMAIN"
    ask TIMEZONE "Company time zone (e.g. Africa/Lagos, Europe/London)" "UTC"
    "$PHP" -r 'exit(in_array($argv[1], timezone_identifiers_list(), true) ? 0 : 1);' "$TIMEZONE" || die "Unknown time zone: $TIMEZONE"
    ask ALERT_EMAIL "Email for alerts and the daily report" "it@$DOMAIN"
    ask ADMIN_NAME "Your name (first login for the MailBosun screen)" "Administrator"
    ask ADMIN_EMAIL "Your email (the set-password link goes here)" "$ALERT_EMAIL"
    ask HOST "Web address for the MailBosun screen" "security.$DOMAIN"
  fi

  fetch_release

  # Database: cPanel puts the account's prefix in front of the names.
  local PREFIX DB DBU P_APP KEY SERVER_IP
  PREFIX=$(api Mysql get_restrictions | pick '$d["prefix"] ?? ""')
  [ -n "$PREFIX" ] || PREFIX="${ACCT}_"
  DB="${DB:-${PREFIX}mailbosun}"; DBU="${PREFIX}mbapp"
  if [ -f "$APP/.env" ]; then
    say "Keeping the database $DB"
    P_APP=$(envget DB_PASSWORD "$APP/.env"); KEY=$(envget APP_KEY "$APP/.env")
  else
    [ "$(api Mysql list_databases | pick 'in_array($x, array_column((array) $d, "database"), true) ? "yes" : ""' "$DB")" != yes ] \
      || die "The database $DB exists but $APP/.env is missing. Restore it, or delete the database in cPanel > MySQL Databases to start again."
    say "Creating the database $DB"
    FRESH=1
    P_APP="$(openssl rand -hex 24)"; KEY="base64:$(openssl rand -base64 32)"
    echo "  database: $(api Mysql create_database name="$DB" | okay)"
    echo "  login: $(api Mysql create_user name="$DBU" password="$P_APP" | okay)"
    echo "  rights: $(api Mysql set_privileges_on_database user="$DBU" database="$DB" privileges='ALL PRIVILEGES' | okay)"
  fi
  SERVER_IP=$(api DomainInfo single_domain_data domain="$DOMAIN" | pick '$d["ip"] ?? ""')

  say "Installing MailBosun Lite in $APP"
  mkdir -p "$APP"
  find "$APP" -mindepth 1 -maxdepth 1 ! -name .env ! -name storage -exec rm -rf {} +
  tar -xzf "$TMP/mailbosun.tgz" -C "$APP"
  if [ ! -f "$APP/.env" ]; then
    cat > "$APP/.env" <<ENV
APP_NAME="MailBosun"
APP_ENV=production
APP_KEY=$KEY
APP_DEBUG=false
APP_URL=https://$HOST
APP_TIMEZONE=UTC
LOG_CHANNEL=daily
LOG_LEVEL=warning
DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=$DB
DB_USERNAME=$DBU
DB_PASSWORD=$P_APP
SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_SECURE_COOKIE=true
SESSION_ENCRYPT=true
CACHE_STORE=database
QUEUE_CONNECTION=sync
MAIL_MAILER=sendmail
MAIL_FROM_ADDRESS=security-noreply@$DOMAIN
MAIL_FROM_NAME="$COMPANY MailBosun"
GUARD_EDITION=lite
GUARD_RUNNER=true
GUARD_COMPANY="$COMPANY"
GUARD_TIMEZONE=$TIMEZONE
GUARD_DOMAIN=$DOMAIN
GUARD_ACCOUNTS=$ACCT:$DOMAIN
GUARD_HOME=$(dirname "$HOMEDIR")
GUARD_SERVER_IPS=$SERVER_IP
GUARD_ALERT_EMAILS=$ALERT_EMAIL
GUARD_LOCATION_UPDATES=false
VAPID_SUBJECT=mailto:security-noreply@$DOMAIN
ENV
  fi
  unset P_APP KEY
  mkdir -p "$APP"/storage/{app,logs,framework/{cache,sessions,views}} "$APP/bootstrap/cache"
  # PHP runs as the account; the web server only needs to read the public folder.
  chmod 711 "$APP"
  find "$APP" -mindepth 1 -type d ! -path "$APP/public*" -exec chmod 700 {} +
  find "$APP" -type f ! -path "$APP/public/*" -exec chmod 600 {} +
  find "$APP/public" -type d -exec chmod 755 {} +; find "$APP/public" -type f -exec chmod 644 {} +
  chmod 600 "$APP/.env"

  say "Preparing the database"
  cd "$APP"
  [ -n "$(envget VAPID_PUBLIC_KEY "$APP/.env")" ] || "$PHP" artisan webpush:vapid --force -q
  "$PHP" artisan package:discover -q
  "$PHP" artisan migrate --force -q
  "$PHP" artisan guard:setup
  "$PHP" artisan config:cache -q && "$PHP" artisan route:cache -q && "$PHP" artisan view:cache -q
  "$PHP" artisan filament:cache-components -q 2>/dev/null || true

  if [ "$UPDATE" = 0 ]; then
    say "Creating https://$HOST"
    local SUB="${HOST%."$DOMAIN"}" RESULT DOCROOT
    if [ "$SUB" = "$HOST" ]; then
      warn "$HOST is not under $DOMAIN: create it in cPanel > Domains yourself, with the folder mailbosun/public."
    else
      RESULT=$(api SubDomain addsubdomain domain="$SUB" rootdomain="$DOMAIN" dir=mailbosun/public | okay)
      if [ "$RESULT" != ok ]; then
        DOCROOT=$(api DomainInfo single_domain_data domain="$HOST" | pick '$d["documentroot"] ?? ""')
        if [ "$DOCROOT" = "$APP/public" ]; then
          RESULT="already there"
        else
          # Some hosts only allow subdomain folders inside public_html: make one there that leads to ours.
          RESULT=$(api SubDomain addsubdomain domain="$SUB" rootdomain="$DOMAIN" dir="public_html/$SUB-mailbosun" | okay)
          if [ "$RESULT" = ok ] && [ -d "$HOMEDIR/public_html/$SUB-mailbosun" ]; then
            rm -rf "$HOMEDIR/public_html/$SUB-mailbosun" && ln -s "$APP/public" "$HOMEDIR/public_html/$SUB-mailbosun"
          fi
        fi
      fi
      echo "  address: $RESULT"
      echo "  PHP: $(api LangPHP php_set_vhost_versions version="$PHPV" vhost="$HOST" | okay)"
      api SSL start_autossl_check >/dev/null || true
    fi
  fi

  say "Starting the watcher"
  local JOB="* * * * * $PHP $APP/artisan guard:run >> $LOG 2>&1" AGENT="*/5 * * * * $PHP $APP/artisan guard:agent >> $LOG 2>&1"
  if command -v crontab >/dev/null 2>&1 && { crontab -l 2>/dev/null | grep -v "mailbosun/artisan guard:" || true; echo "$JOB"; echo "$AGENT"; } | crontab - 2>/dev/null; then
    echo "  every minute, from this account's cron jobs"
  else
    warn "Could not add the cron job. In cPanel > Cron Jobs, add (every minute, or as often as your host allows):"
    echo "    $PHP $APP/artisan guard:run >> $LOG 2>&1"
  fi

  mkdir -p "$HOMEDIR/.mailbosun" "$HOMEDIR/bin"
  cat > "$LCONF" <<CONFIG
# Written by the MailBosun installer; read by "mailbosun" and by updates.
EDITION='lite'
ACCT='$ACCT'
DOMAIN='$DOMAIN'
COMPANY='${COMPANY//\'/}'
HOST='$HOST'
APP='$APP'
PHP='$PHP'
PHPV='$PHPV'
DB='$DB'
CONFIG
  chmod 600 "$LCONF"
  install -m 700 "$APP/installer/mailbosun" "$HOMEDIR/bin/mailbosun"
  install -m 700 "$APP/installer/install.sh" "$HOMEDIR/.mailbosun/install.sh"

  local USERS
  USERS=$("$PHP" artisan tinker --execute 'echo App\Models\User::query()->count();' 2>/dev/null | tail -1 || echo 0)
  if { [ "$FRESH" = 1 ] || [ "$USERS" = 0 ]; } && [ -n "$ADMIN_EMAIL" ]; then
    FRESH=1
    "$PHP" artisan guard:user "$ADMIN_EMAIL" "$ADMIN_NAME" --role=admin || warn "Could not email the first login. Later: ~/bin/mailbosun user $ADMIN_EMAIL \"$ADMIN_NAME\""
  fi

  say "Checking"
  "$PHP" artisan guard:doctor || warn "Some checks failed: see above."

  echo
  say "MailBosun Lite is $( [ "$UPDATE" = 1 ] && echo updated || echo installed ): https://$HOST"
  if [ "$UPDATE" = 0 ]; then
    echo "    It is WATCH-ONLY: it records, alerts and reports, and changes nothing until you switch protections on in Settings."
    [ "$FRESH" = 1 ] && echo "    A set-password link was emailed to $ADMIN_EMAIL (valid 24 hours)."
    echo "    The certificate for $HOST can take a few minutes."
  fi
  echo "    Later: ~/bin/mailbosun status | update | user <email> <name> | uninstall"
}

# ---------------------------------------------------------------------------
# 1. Which MailBosun fits this server?
# ---------------------------------------------------------------------------
command -v openssl >/dev/null || die "openssl is needed."
if [ "$(id -u)" != 0 ]; then
  if [ -x /usr/local/cpanel/bin/uapi ] || command -v uapi >/dev/null 2>&1; then
    install_lite
    exit 0
  fi
  die "You are not root, and this is not a cPanel account.
    Your own VPS or dedicated server with cPanel/WHM: log in as root (or type: sudo -i) and run this again.
    Shared hosting with cPanel: run it as your cPanel account, in cPanel > Advanced > Terminal or over SSH."
fi
[ -x /usr/local/cpanel/cpanel ] || die "This server has no cPanel/WHM. MailBosun works with cPanel servers (Exim and Dovecot, run the cPanel way); Plesk, DirectAdmin and servers without a control panel are not supported yet."
[ -f /var/log/exim_mainlog ] || warn "No /var/log/exim_mainlog yet: mail in and out will show once Exim writes it."
command -v python3 >/dev/null || die "python3 is needed (cPanel servers have it)."
find_php "Install it in WHM > EasyApache 4, then run this again."

if [ -f "$CONF" ]; then
  UPDATE=1
  # shellcheck disable=SC1090
  . "$CONF"
fi

# ---------------------------------------------------------------------------
# 2. The questions (skipped on update: the answers are in $CONF).
# ---------------------------------------------------------------------------
if [ "$UPDATE" = 0 ]; then
  say "A few questions about the company MailBosun will protect."
  ask DOMAIN "Main email domain (e.g. example.com)" ""
  [ -n "$DOMAIN" ] || die "The email domain is needed."
  DOMAIN="${DOMAIN,,}"
  OWNER=$(awk -F': ' -v d="$DOMAIN" '$1 == d { print $2 }' /etc/userdomains | head -1)
  ask ACCT "cPanel account that owns $DOMAIN (the screen runs as this account)" "$OWNER"
  id "$ACCT" >/dev/null 2>&1 || die "No cPanel account called '$ACCT'."
  ask COMPANY "Company name" "$DOMAIN"
  SERVER_TZ=$(timedatectl show -p Timezone --value 2>/dev/null || echo UTC)
  ask TIMEZONE "Company time zone (e.g. Africa/Lagos, Europe/London)" "$SERVER_TZ"
  "$PHP" -r 'exit(in_array($argv[1], timezone_identifiers_list(), true) ? 0 : 1);' "$TIMEZONE" || die "Unknown time zone: $TIMEZONE"
  ask ALERT_EMAIL "Email for alerts and the daily report" "it@$DOMAIN"
  ask ADMIN_NAME "Your name (first login for the MailBosun screen)" "Administrator"
  ask ADMIN_EMAIL "Your email (the set-password link goes here)" "$ALERT_EMAIL"
  ask HOST "Web address for the MailBosun screen" "security.$DOMAIN"
fi

WEB="/home/$ACCT/mailbosun"
# cPanel puts the account name in front of database names; it allows 64 characters in all.
DB="${ACCT}_mailbosun"
U_RUN="${ACCT}_mbrun"
U_WEB="${ACCT}_mbweb"
SERVER_IPS=$(grep -E '^ADDR ' /etc/wwwacct.conf 2>/dev/null | awk '{print $2}' || true)

# ---------------------------------------------------------------------------
# 3. The release.
# ---------------------------------------------------------------------------
fetch_release

uapi_as() { # cPanel API as the account; prints ok or the error
  uapi --user="$ACCT" --output=json "$@" | python3 -c 'import json,sys; r=json.load(sys.stdin)["result"]; print("ok" if r["status"] else "FAILED: "+str(r["errors"]))'
}

# ---------------------------------------------------------------------------
# 4. Database and its two logins (the screen may not change the tables).
# ---------------------------------------------------------------------------
if mysql -N -e "SHOW DATABASES LIKE '$DB'" | grep -q .; then
  say "Database $DB exists: keeping it."
  [ -f "$RUN/.env" ] && [ -f "$WEB/.env" ] || die "Database $DB exists but the .env files are missing. Restore them, or drop the database to start again."
  P_RUN=$(envget DB_PASSWORD "$RUN/.env"); P_WEB=$(envget DB_PASSWORD "$WEB/.env"); KEY=$(envget APP_KEY "$RUN/.env")
else
  say "Creating database $DB"
  FRESH=1
  P_RUN="$(openssl rand -hex 24)"; P_WEB="$(openssl rand -hex 24)"; KEY="base64:$(openssl rand -base64 32)"
  echo "  database: $(uapi_as Mysql create_database name="$DB")"
  echo "  watcher login: $(uapi_as Mysql create_user name="$U_RUN" password="$P_RUN")"
  echo "  screen login: $(uapi_as Mysql create_user name="$U_WEB" password="$P_WEB")"
  echo "  watcher rights: $(uapi_as Mysql set_privileges_on_database user="$U_RUN" database="$DB" privileges='ALL PRIVILEGES')"
  echo "  screen rights: $(uapi_as Mysql set_privileges_on_database user="$U_WEB" database="$DB" privileges='SELECT,INSERT,UPDATE,DELETE')"
fi

env_file() { # $1 db user, $2 db password, $3 runner true/false
cat <<EOF
APP_NAME="MailBosun"
APP_ENV=production
APP_KEY=$KEY
APP_DEBUG=false
APP_URL=https://$HOST
APP_TIMEZONE=UTC
LOG_CHANNEL=daily
LOG_LEVEL=warning
DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=$DB
DB_USERNAME=$1
DB_PASSWORD=$2
SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_SECURE_COOKIE=true
SESSION_ENCRYPT=true
CACHE_STORE=database
QUEUE_CONNECTION=sync
MAIL_MAILER=sendmail
MAIL_FROM_ADDRESS=security-noreply@$DOMAIN
MAIL_FROM_NAME="$COMPANY MailBosun"
GUARD_RUNNER=$3
GUARD_COMPANY="$COMPANY"
GUARD_TIMEZONE=$TIMEZONE
GUARD_DOMAIN=$DOMAIN
GUARD_ACCOUNTS=$ACCT:$DOMAIN
GUARD_SERVER_IPS=$SERVER_IPS
GUARD_ALERT_EMAILS=$ALERT_EMAIL
VAPID_SUBJECT=mailto:security-noreply@$DOMAIN
EOF
}

# ---------------------------------------------------------------------------
# 5. The two copies. .env and storage are kept on update.
# ---------------------------------------------------------------------------
say "Installing the screen in $WEB"
mkdir -p "$WEB"
find "$WEB" -mindepth 1 -maxdepth 1 ! -name .env ! -name storage -exec rm -rf {} +
tar -xzf "$TMP/mailbosun.tgz" -C "$WEB"
[ -f "$WEB/.env" ] || env_file "$U_WEB" "$P_WEB" false > "$WEB/.env"
mkdir -p "$WEB"/storage/{app,logs,framework/{cache,sessions,views}} "$WEB/bootstrap/cache"
chown -R "$ACCT:$ACCT" "$WEB"
chgrp nobody "$WEB"   # the web server must be able to enter the folder, as with public_html
chmod 750 "$WEB"
find "$WEB" -mindepth 1 -type d -exec chmod 750 {} +; find "$WEB" -type f -exec chmod 640 {} +
find "$WEB/public" -type d -exec chmod 755 {} +; find "$WEB/public" -type f -exec chmod 644 {} +
chmod 600 "$WEB/.env"

say "Installing the watcher in $RUN"
mkdir -p "$RUN"
find "$RUN" -mindepth 1 -maxdepth 1 ! -name .env ! -name storage -exec rm -rf {} +
tar -xzf "$TMP/mailbosun.tgz" -C "$RUN"
[ -f "$RUN/.env" ] || env_file "$U_RUN" "$P_RUN" true > "$RUN/.env"
mkdir -p "$RUN"/storage/{app,logs,framework/{cache,sessions,views}} "$RUN/bootstrap/cache"
chown -R root:root "$RUN"; chmod -R go-rwx "$RUN"
unset P_RUN P_WEB KEY

# An install from before a setting existed gets it added (never changed when it is already there).
for file in "$RUN/.env" "$WEB/.env"; do
  for pair in "GUARD_COMPANY=\"$COMPANY\"" "GUARD_TIMEZONE=$TIMEZONE" "GUARD_DOMAIN=$DOMAIN" "GUARD_SERVER_IPS=$SERVER_IPS" "GUARD_ALERT_EMAILS=$ALERT_EMAIL"; do
    key=${pair%%=*}; value=${pair#*=}
    if [ -n "$value" ] && [ "$value" != '""' ] && ! grep -q "^$key=" "$file"; then echo "$pair" >> "$file"; fi
  done
done

# Push-notification keys: made once, shared by both copies, never shown.
if [ -z "$(envget VAPID_PUBLIC_KEY "$RUN/.env")" ]; then
  (cd "$RUN" && "$PHP" artisan webpush:vapid --force -q)
fi
for k in VAPID_PUBLIC_KEY VAPID_PRIVATE_KEY; do
  line=$(grep "^$k=" "$RUN/.env" | head -1)
  sed -i "/^$k=/d" "$WEB/.env"; echo "$line" >> "$WEB/.env"
done
chown "$ACCT:$ACCT" "$WEB/.env"; chmod 600 "$WEB/.env"

# ---------------------------------------------------------------------------
# 6. Tables, caches, watch-only start.
# ---------------------------------------------------------------------------
say "Preparing the database"
cd "$RUN"
"$PHP" artisan package:discover -q
"$PHP" artisan migrate --force -q
"$PHP" artisan config:cache -q && "$PHP" artisan view:cache -q
"$PHP" artisan guard:setup
su -s /bin/bash "$ACCT" -c "cd '$WEB' && '$PHP' artisan package:discover -q && '$PHP' artisan config:cache -q && '$PHP' artisan route:cache -q && '$PHP' artisan view:cache -q && ('$PHP' artisan filament:cache-components -q 2>/dev/null || true)"

# ---------------------------------------------------------------------------
# 7. The web address, its PHP and its certificate.
# ---------------------------------------------------------------------------
if [ "$UPDATE" = 0 ]; then
  say "Creating https://$HOST"
  SUB="${HOST%."$DOMAIN"}"
  if [ "$SUB" = "$HOST" ]; then
    warn "$HOST is not under $DOMAIN: create it in cPanel yourself with the folder mailbosun/public."
  else
    # cPanel can be set to keep subdomain folders inside public_html; allow ours for a moment.
    INSIDE=$(whmapi1 --output=json get_tweaksetting key=publichtmlsubsonly | python3 -c 'import json,sys; print(json.load(sys.stdin)["data"]["tweaksetting"]["value"])' 2>/dev/null || echo 0)
    [ "$INSIDE" = 1 ] && whmapi1 set_tweaksetting key=publichtmlsubsonly value=0 >/dev/null
    # Kept from an earlier install (uninstall leaves the address): use it if it already serves MailBosun.
    EXISTING=$(grep -m1 "^$HOST: " /etc/userdatadomains 2>/dev/null | awk -F'==' '{print $5}' || true)
    if [ -z "$EXISTING" ]; then
      echo "  subdomain: $(uapi_as SubDomain addsubdomain domain="$SUB" rootdomain="$DOMAIN" dir=mailbosun/public)"
    elif [ "$EXISTING" = "$WEB/public" ]; then
      echo "  subdomain: already there, serving $WEB/public"
    else
      warn "$HOST already exists and serves $EXISTING. Point it at $WEB/public in cPanel > Domains, or choose another address."
    fi
    [ "$INSIDE" = 1 ] && whmapi1 set_tweaksetting key=publichtmlsubsonly value=1 >/dev/null
    whmapi1 php_set_vhost_versions version="$PHPV" php_fpm=1 vhost="$HOST" >/dev/null 2>&1 || warn "Set $HOST to $PHPV in WHM > MultiPHP Manager."
    (/usr/local/cpanel/bin/autossl_check --user="$ACCT" >/dev/null 2>&1 &) || true
  fi
fi

# ---------------------------------------------------------------------------
# 8. The watcher every minute, the AI agent every 5, the live mail watcher always.
# ---------------------------------------------------------------------------
say "Starting the watcher"
for job in "* * * * * $PHP $RUN/artisan guard:run >> /var/log/mailbosun.log 2>&1" \
           "*/5 * * * * $PHP $RUN/artisan guard:agent >> /var/log/mailbosun-agent.log 2>&1"; do
  cmd=$(echo "$job" | awk '{print $8}')
  ( crontab -l 2>/dev/null | grep -v "mailbosun/artisan $cmd" || true; echo "$job" ) | crontab -
done
touch /var/log/mailbosun.log /var/log/mailbosun-agent.log; chmod 600 /var/log/mailbosun.log /var/log/mailbosun-agent.log
cat > /etc/logrotate.d/mailbosun <<'ROT'
/var/log/mailbosun.log /var/log/mailbosun-agent.log {
    weekly
    rotate 8
    compress
    missingok
    notifempty
    create 600 root root
}
ROT

cat > /etc/systemd/system/mailbosun-tail.service <<UNIT
[Unit]
Description=MailBosun live mail watcher
After=network.target mariadb.service mysqld.service exim.service

[Service]
ExecStart=$PHP $RUN/artisan guard:tail
Restart=always
RestartSec=5
Nice=5

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable mailbosun-tail >/dev/null 2>&1
systemctl restart mailbosun-tail

# ---------------------------------------------------------------------------
# 9. Remember the answers, add the "mailbosun" command, first login.
# ---------------------------------------------------------------------------
mkdir -p /etc/mailbosun
cat > "$CONF" <<EOF
# Written by the MailBosun installer; read by "mailbosun" and by updates.
ACCT='$ACCT'
DOMAIN='$DOMAIN'
COMPANY='${COMPANY//\'/}'
TIMEZONE='$TIMEZONE'
HOST='$HOST'
WEB='$WEB'
PHP='$PHP'
PHPV='$PHPV'
DB='$DB'
EOF
chmod 600 "$CONF"
if [ -f "$RUN/installer/mailbosun" ]; then
  install -m 755 "$RUN/installer/mailbosun" /usr/local/bin/mailbosun
  install -m 700 "$RUN/installer/install.sh" /etc/mailbosun/install.sh
fi

# A first install, or a first install that stopped half way and was run again (nobody can log in yet).
USERS=$(mysql -N -e "SELECT COUNT(*) FROM \`$DB\`.users" 2>/dev/null || echo 0)
if { [ "$FRESH" = 1 ] || [ "$USERS" = 0 ]; } && [ -n "$ADMIN_EMAIL" ]; then
  FRESH=1
  "$PHP" artisan guard:user "$ADMIN_EMAIL" "$ADMIN_NAME" --role=admin || warn "Could not email the first login. Later: mailbosun user $ADMIN_EMAIL \"$ADMIN_NAME\""
fi

say "Checking the server"
"$PHP" artisan guard:doctor || warn "Some checks failed: see above."

echo
say "MailBosun is $( [ "$UPDATE" = 1 ] && echo updated || echo installed ): https://$HOST"
if [ "$UPDATE" = 0 ]; then
  echo "    It is WATCH-ONLY: it records, alerts and reports, and changes nothing on the server."
  echo "    Open Settings to switch on automatic blocking, locking and spam protection when you are ready."
  [ "$FRESH" = 1 ] && echo "    A set-password link was emailed to $ADMIN_EMAIL (valid 24 hours)."
  echo "    The certificate for $HOST can take a few minutes (AutoSSL)."
fi
echo "    Later: mailbosun status | mailbosun update | mailbosun user <email> <name> | mailbosun uninstall"
