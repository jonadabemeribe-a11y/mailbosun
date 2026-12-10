<?php

namespace App\Guard;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * The commands MailBosun runs on the mail server as root. Kept in one place
 * so tests can swap it for a fake and nothing else ever builds shell commands.
 * Every argument goes through Process as an array, never a shell string.
 * In MailBosun Lite it runs as the cPanel account itself: cPanel's account API
 * still works, but WHM, Dovecot's tools and the firewall are out of reach.
 */
class Server
{
    public function suspendLogin(string $cpanelUser, string $email): void
    {
        $this->uapi($cpanelUser, 'Email', 'suspend_login', ['email' => $email]);
    }

    public function unsuspendLogin(string $cpanelUser, string $email): void
    {
        $this->uapi($cpanelUser, 'Email', 'unsuspend_login', ['email' => $email]);
    }

    public function suspendOutgoing(string $cpanelUser, string $email): void
    {
        $this->uapi($cpanelUser, 'Email', 'suspend_outgoing', ['email' => $email]);
    }

    public function unsuspendOutgoing(string $cpanelUser, string $email): void
    {
        $this->uapi($cpanelUser, 'Email', 'unsuspend_outgoing', ['email' => $email]);
    }

    /** The account refuses new mail: senders get a "not delivered" bounce. Its old mail is kept. */
    public function suspendIncoming(string $cpanelUser, string $email): void
    {
        $this->uapi($cpanelUser, 'Email', 'suspend_incoming', ['email' => $email]);
    }

    public function unsuspendIncoming(string $cpanelUser, string $email): void
    {
        $this->uapi($cpanelUser, 'Email', 'unsuspend_incoming', ['email' => $email]);
    }

    /**
     * Sets a new password for one email account (cPanel checks it is strong enough and says why if not).
     * The password never goes on a command line, where every account on the server could read it in the
     * process list: root hands it to WHM's API on standard input; Lite sends it to the server's own
     * cPanel over its local secure connection, with a token made for this one change and revoked after.
     */
    public function setPassword(string $cpanelUser, string $email, string $password): void
    {
        [$local, $domain] = explode('@', $email, 2) + [1 => ''];
        $args = ['email' => $local, 'domain' => $domain, 'password' => $password];
        if (Edition::lite()) {
            $this->cpanelOverHttps('Email', 'passwd_pop', $args);

            return;
        }
        if (! AccountFiles::validUser($cpanelUser)) {
            throw new RuntimeException('Not a valid cPanel account name.');
        }
        $result = json_decode($this->run(['whmapi1', '--input=json', '--output=json', 'uapi_cpanel'],
            input: json_encode(['cpanel.user' => $cpanelUser, 'cpanel.module' => 'Email', 'cpanel.function' => 'passwd_pop'] + $args)), true);
        if (! ($result['metadata']['result'] ?? false) || ! ($result['data']['uapi']['status'] ?? false)) {
            throw new RuntimeException('uapi Email::passwd_pop failed: '.json_encode($result['data']['uapi']['errors'] ?? $result['metadata']['reason'] ?? 'no answer'));
        }
    }

    /**
     * One cPanel API call as this account (Lite), sent over https://127.0.0.1:2083 so its values stay off
     * the command line. The token is full-access for this account only, lives at most 10 minutes and is
     * revoked as soon as the call is done, whether it worked or not.
     *
     * @param  array<string, string>  $args
     */
    private function cpanelOverHttps(string $module, string $function, array $args): mixed
    {
        $name = 'mailbosun-'.bin2hex(random_bytes(6));
        $created = $this->uapi('', 'Tokens', 'create_full_access', ['name' => $name, 'expires_at' => (string) (time() + 600)]);
        $token = (string) ($created['token'] ?? '');
        if ($token === '') {
            throw new RuntimeException('cPanel did not give MailBosun a token for the change.');
        }
        try {
            // The certificate on 127.0.0.1 is the server's own (named for its host, not for 127.0.0.1); the
            // request never leaves the server.
            $response = Http::withoutVerifying()->timeout(30)->asForm()
                ->withHeaders(['Authorization' => 'cpanel '.$this->accountName().':'.$token])
                ->post("https://127.0.0.1:2083/execute/{$module}/{$function}", $args);
            $result = $response->json();
            if (! $response->successful() || ! ($result['status'] ?? false)) {
                throw new RuntimeException("uapi {$module}::{$function} failed: ".json_encode($result['errors'] ?? 'HTTP '.$response->status()));
            }

            return $result['data'] ?? null;
        } finally {
            $this->run(['uapi', '--output=json', 'Tokens', 'revoke', 'name='.$name], allowFailure: true);
        }
    }

    /** The cPanel account MailBosun Lite runs as. */
    private function accountName(): string
    {
        $name = function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '') : '';

        return $name !== '' ? $name : get_current_user();
    }

    /** Ends every open phone, Outlook and webmail session of the account. */
    public function kick(string $email): void
    {
        if (Edition::lite()) {
            return; // doveadm needs root; the lock itself still stops new logins.
        }
        $this->run(['doveadm', 'kick', $email], allowFailure: true);
    }

    public function deleteForwarder(string $cpanelUser, string $address, string $target): void
    {
        $this->uapi($cpanelUser, 'Email', 'delete_forwarder', ['address' => $address, 'forwarder' => $target]);
    }

    public function blockIp(string $ip): void
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            throw new RuntimeException('Not an IP address.');
        }
        $this->needsRoot('Blocking an address');
        if ($this->firewall() === 'csf') {
            $this->run(['csf', '-d', $ip, 'MailBosun']);

            return;
        }
        $rule = $this->richRule($ip);
        $this->run(['firewall-cmd', '--permanent', '--add-rich-rule', $rule]);
        $this->run(['firewall-cmd', '--add-rich-rule', $rule], allowFailure: true);
    }

    public function unblockIp(string $ip): void
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            throw new RuntimeException('Not an IP address.');
        }
        $this->needsRoot('Unblocking an address');
        if ($this->firewall() === 'csf') {
            $this->run(['csf', '-dr', $ip], allowFailure: true);

            return;
        }
        $rule = $this->richRule($ip);
        $this->run(['firewall-cmd', '--permanent', '--remove-rich-rule', $rule], allowFailure: true);
        $this->run(['firewall-cmd', '--remove-rich-rule', $rule], allowFailure: true);
    }

    /** The firewall addresses are blocked with: CSF when it is installed (most cPanel servers), otherwise firewalld. */
    public function firewall(): string
    {
        $chosen = strtolower((string) config('guard.firewall'));
        if (in_array($chosen, ['csf', 'firewalld'], true)) {
            return $chosen;
        }

        return is_executable('/usr/sbin/csf') ? 'csf' : 'firewalld';
    }

    private function richRule(string $ip): string
    {
        $family = str_contains($ip, ':') ? 'ipv6' : 'ipv4';

        return "rule family={$family} source address={$ip} drop";
    }

    /** @return list<array{email: string, suspended_login: bool, suspended_incoming: bool, suspended_outgoing: ?bool}> */
    public function listMailboxes(string $cpanelUser): array
    {
        $data = $this->uapi($cpanelUser, 'Email', 'list_pops_with_disk');

        return array_map(fn (array $row) => [
            'email' => strtolower($row['email'] ?? $row['login']),
            'suspended_login' => (bool) ($row['suspended_login'] ?? false),
            'suspended_incoming' => (bool) ($row['suspended_incoming'] ?? false),
            // cPanel does not list this one; null means "unknown, keep what MailBosun last set".
            'suspended_outgoing' => isset($row['suspended_outgoing']) ? (bool) $row['suspended_outgoing'] : null,
        ], array_filter((array) $data, fn ($row) => is_array($row) && str_contains((string) ($row['email'] ?? ''), '@')));
    }

    /**
     * Every email domain on the server with the cPanel account that owns it: main, addon and parked
     * domains (subdomains are left out; they rarely have mail of their own).
     *
     * @return list<array{domain: string, user: string, kind: string}>
     */
    public function listDomains(): array
    {
        if (Edition::lite()) {
            return $this->accountDomains();
        }
        $domains = [];
        foreach ((array) ($this->whmapi('get_domain_info')['domains'] ?? []) as $row) {
            $kind = is_array($row) ? (string) ($row['domain_type'] ?? '') : '';
            if (! in_array($kind, ['main', 'addon', 'parked'], true) || empty($row['domain']) || empty($row['user'])) {
                continue;
            }
            $domains[] = ['domain' => strtolower((string) $row['domain']), 'user' => (string) $row['user'], 'kind' => $kind];
        }

        return $domains;
    }

    /**
     * Lite: only this account's own domains, from cPanel's account API.
     *
     * @return list<array{domain: string, user: string, kind: string}>
     */
    private function accountDomains(): array
    {
        $user = explode(':', (string) (config('guard.accounts')[0] ?? ''), 2)[0] ?: get_current_user();
        $data = (array) $this->uapi($user, 'DomainInfo', 'list_domains');
        $domains = [];
        foreach (['main' => [$data['main_domain'] ?? null], 'addon' => (array) ($data['addon_domains'] ?? []), 'parked' => (array) ($data['parked_domains'] ?? [])] as $kind => $names) {
            foreach (array_filter($names, 'is_string') as $name) {
                $domains[] = ['domain' => strtolower($name), 'user' => $user, 'kind' => $kind];
            }
        }

        return $domains;
    }

    /** @return list<string> domains whose mail cPanel sends to another server (Google Workspace, Microsoft 365...) */
    public function remoteDomains(): array
    {
        $file = (string) config('guard.paths.remotedomains');

        return is_readable($file) ? array_values(array_filter(array_map(fn (string $line) => strtolower(trim($line)), file($file) ?: []))) : [];
    }

    /** Whether cPanel's greylisting is on: the first email from an unknown server is delayed a few minutes. */
    public function greylistEnabled(): bool
    {
        if (Edition::lite()) {
            return false; // a server-wide setting, out of an account's reach
        }

        return (bool) ($this->whmapi('cpgreylist_status')['is_enabled'] ?? false);
    }

    /** Turns greylisting on (trusting the big providers such as Google and Microsoft so they are never delayed) or off. */
    public function setGreylisting(bool $on): void
    {
        $this->needsRoot('Greylisting');
        $this->whmapi($on ? 'enable_cpgreylist' : 'disable_cpgreylist');
        if ($on) {
            $config = $this->whmapi('cpgreylist_load_common_mail_providers_config');
            $args = ['autotrust_new_common_mail_providers' => '1'];
            foreach (array_keys((array) ($config['common_mail_providers'] ?? [])) as $provider) {
                $args[$provider] = '1';
            }
            $this->whmapi('cpgreylist_save_common_mail_providers_config', $args);
        }
    }

    /** Adds a sending server to the greylisting trusted list: it is never delayed again. */
    public function trustGreylistHost(string $ip, string $comment): void
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            throw new RuntimeException('Not an IP address.');
        }
        $this->needsRoot('Greylisting');
        $this->whmapi('create_cpgreylist_trusted_host', ['ip' => $ip, 'comment' => mb_substr(preg_replace('/[^\w .@:-]/', '', $comment), 0, 80)]);
    }

    /** The spam score at which mail goes to the Spam folder, for one cPanel account. */
    public function spamScoreLine(string $cpanelUser): ?float
    {
        $file = rtrim(config('guard.paths.home'), '/')."/{$cpanelUser}/.spamassassin/user_prefs";
        if (is_readable($file) && preg_match('/^required_score\s+([\d.]+)/m', (string) file_get_contents($file), $m)) {
            return (float) $m[1];
        }

        return null;
    }

    public function setSpamScoreLine(string $cpanelUser, float $score): void
    {
        $this->uapi($cpanelUser, 'SpamAssassin', 'update_user_preference', ['preference' => 'required_score', 'value' => (string) $score]);
    }

    /** Teaches the account's spam filter that an email is (or is not) spam. */
    public function learn(string $cpanelUser, string $file, bool $spam): void
    {
        $saLearn = collect(glob('/usr/local/cpanel/3rdparty/perl/*/bin/sa-learn') ?: [])->first() ?? 'sa-learn';
        if (Edition::lite()) {
            $this->run([$saLearn, $spam ? '--spam' : '--ham', '--', $file], allowFailure: true); // already the account

            return;
        }
        if (! AccountFiles::validUser($cpanelUser)) {
            return;
        }
        $this->run(['su', '-s', '/bin/sh', $cpanelUser, '-c', escapeshellarg($saLearn).' '.($spam ? '--spam' : '--ham').' -- '.escapeshellarg($file)], allowFailure: true);
    }

    /**
     * Writes a file inside an account's home with that account's own rights (root switches to it first),
     * so a link the account planted can only lead somewhere the account may already write.
     */
    public function writeAsAccount(string $cpanelUser, string $file, string $content): void
    {
        if (Edition::lite()) {
            is_dir(dirname($file)) || mkdir(dirname($file), 0700, true);
            file_put_contents($file, $content);

            return;
        }
        $this->asAccount($cpanelUser, 'umask 077; mkdir -p -- '.escapeshellarg(dirname($file)).' && cat > '.escapeshellarg($file), $content);
    }

    /**
     * Moves an email into a Maildir folder ("<folder>/cur") with the account's own rights, so a folder the
     * account swapped for a link cannot make root put the file somewhere else. Returns the new path.
     */
    public function moveAsAccount(string $cpanelUser, string $source, string $targetDir): string
    {
        $target = $targetDir.'/'.basename($source);
        $folder = dirname($targetDir);
        if (Edition::lite()) {
            foreach ([$targetDir, $folder.'/new', $folder.'/tmp'] as $dir) {
                is_dir($dir) || mkdir($dir, 0700, true);
            }
            if (! rename($source, $target)) {
                throw new RuntimeException('Could not move the email.');
            }

            return $target;
        }
        $dirs = implode(' ', array_map('escapeshellarg', [$targetDir, $folder.'/new', $folder.'/tmp']));
        $this->asAccount($cpanelUser, "umask 077; mkdir -p -- {$dirs} && mv -- ".escapeshellarg($source).' '.escapeshellarg($target));

        return $target;
    }

    /** @param  array<string, string>  $attachments  file name => contents (a PDF report, for example) */
    public function sendMail(string $to, string $subject, string $html, array $attachments = []): void
    {
        Mail::html($html, function ($message) use ($to, $subject, $attachments, $html) {
            $message->to($to)->subject($subject)->from(config('guard.from_address'), config('guard.company').' MailBosun');
            $message->text(self::plainText($html));
            foreach ($attachments as $name => $contents) {
                $message->attachData($contents, $name, ['mime' => str_ends_with($name, '.pdf') ? 'application/pdf' : 'application/octet-stream']);
            }
        });
    }

    /**
     * A plain-text copy of an HTML email, sent alongside it: spam filters trust mail that has one, and mail apps
     * that cannot show the designed version (or people who prefer text) still get every line and link.
     */
    public static function plainText(string $html): string
    {
        $text = preg_replace([
            '#<head\b.*?</head>#is',
            '#<(style|script)\b.*?</\1>#is',
            '#<div[^>]*display:\s*none[^>]*>.*?</div>#is',
        ], '', $html);
        $text = preg_replace_callback('#<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', function (array $m): string {
            $label = trim(strip_tags($m[2]));
            $href = html_entity_decode($m[1]);

            return $label === '' || $label === $href ? $href : $label.' ('.$href.')';
        }, $text);
        // A blank line only before each heading; everything else one line per row or paragraph.
        $text = preg_replace(['#<h[1-6]\b#i', '#</t[dh]>#i', '#<br\s*/?>|</(tr|p|div|h[1-6]|li|table)>#i'], ["\x01$0", ' ', "\n"], $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = array_map(fn (string $line) => trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $line)), explode("\n", $text));

        $text = preg_replace("/\n{2,}/", "\n", implode("\n", $lines));

        return trim(str_replace("\x01", "\n", $text))."\n";
    }

    /** @param  array<string, string>  $args */
    private function uapi(string $cpanelUser, string $module, string $function, array $args = []): mixed
    {
        // Root names the account; Lite already runs as it (and may not name one).
        if (! Edition::lite() && ! AccountFiles::validUser($cpanelUser)) {
            throw new RuntimeException('Not a valid cPanel account name.');
        }
        $command = Edition::lite() ? ['uapi', '--output=json', $module, $function] : ['uapi', '--user='.$cpanelUser, '--output=json', $module, $function];
        foreach ($args as $key => $value) {
            $command[] = $key.'='.$value;
        }
        $result = json_decode($this->run($command), true);
        if (! ($result['result']['status'] ?? false)) {
            throw new RuntimeException("uapi {$module}::{$function} failed: ".json_encode($result['result']['errors'] ?? $result));
        }

        return $result['result']['data'] ?? null;
    }

    /** @param  array<string, string>  $args */
    private function whmapi(string $function, array $args = []): array
    {
        $command = ['whmapi1', '--output=json', $function];
        foreach ($args as $key => $value) {
            $command[] = $key.'='.$value;
        }
        $result = json_decode($this->run($command), true);
        if (! ($result['metadata']['result'] ?? false)) {
            throw new RuntimeException("whmapi1 {$function} failed: ".($result['metadata']['reason'] ?? 'no answer'));
        }

        return (array) ($result['data'] ?? []);
    }

    /** Stops something Lite cannot do, saying why, before any command is tried. */
    private function needsRoot(string $what): void
    {
        if (Edition::lite()) {
            throw new RuntimeException("{$what} needs the full MailBosun (installed as root on a VPS or dedicated server); MailBosun Lite runs inside one cPanel account.");
        }
    }

    /** Runs a short shell line as the cPanel account (never as root); every value in it is already quoted. */
    private function asAccount(string $cpanelUser, string $line, ?string $input = null): void
    {
        if (! AccountFiles::validUser($cpanelUser)) {
            throw new RuntimeException('Not a valid cPanel account name.');
        }
        $this->run(['su', '-s', '/bin/sh', $cpanelUser, '-c', $line], input: $input);
    }

    /** @param  list<string>  $command */
    private function run(array $command, bool $allowFailure = false, ?string $input = null): string
    {
        // Cron's PATH is short (no /usr/sbin, where cPanel's whmapi1 lives), so give every command the full one.
        $process = Process::timeout(60)
            ->env(['PATH' => '/usr/local/cpanel/bin:/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin'])
            ->input($input)
            ->run($command);
        if (! $allowFailure && ! $process->successful()) {
            throw new RuntimeException($command[0].' failed: '.trim($process->errorOutput() ?: $process->output()));
        }

        return $process->output();
    }
}
