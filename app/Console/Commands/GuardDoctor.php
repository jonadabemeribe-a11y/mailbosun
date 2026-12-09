<?php

namespace App\Console\Commands;

use App\Guard\Edition;
use App\Guard\Server;
use App\Guard\Settings;
use App\Guard\Status;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Checks that this server has what MailBosun needs: the mail and login logs, the
 * cPanel tools, a firewall, the location database, the database itself and a
 * watcher that is running. Run by the installer and by "mailbosun status".
 */
#[Signature('guard:doctor')]
#[Description('Check that the server has everything MailBosun needs')]
class GuardDoctor extends Command
{
    /** @var list<array{0: string, 1: string, 2: string}> */
    private array $rows = [];

    public function handle(Server $server, Settings $settings): int
    {
        $paths = (array) config('guard.paths');
        if (Edition::lite()) {
            // One cPanel account: its own mail folder and cPanel's account API are all it needs.
            $this->check('Edition', true, 'MailBosun Lite (one cPanel account, no root)');
            $this->check('cPanel tool: uapi', is_executable('/usr/local/cpanel/bin/uapi'), '/usr/local/cpanel/bin/uapi');
            foreach ((array) config('guard.accounts') as $account) {
                $user = explode(':', (string) $account, 2)[0];
                $mail = rtrim((string) ($paths['home'] ?? '/home'), '/')."/{$user}/mail";
                $this->check("Mail folder of {$user}", is_readable($mail), $mail);
            }
        } else {
            foreach (['maillog' => 'Dovecot log (logins)', 'exim_log' => 'Exim log (mail in and out)', 'session_log' => 'cPanel session log (webmail logins)', 'login_log' => 'cPanel login log (webmail wrong passwords)'] as $key => $label) {
                $file = (string) ($paths[$key] ?? '');
                $this->check($label, is_readable($file), $file.(is_readable($file) ? '' : ' cannot be read (run as root?)'));
            }

            foreach (['whmapi1' => '/usr/local/cpanel/bin/whmapi1', 'uapi' => '/usr/local/cpanel/bin/uapi', 'doveadm' => '/usr/bin/doveadm'] as $tool => $path) {
                $this->check("cPanel tool: {$tool}", is_executable($path), $path);
            }

            $firewall = $server->firewall();
            $firewallFound = $firewall === 'csf' ? is_executable('/usr/sbin/csf') : (is_executable('/usr/bin/firewall-cmd') || is_executable('/bin/firewall-cmd'));
            $this->check('Firewall for blocking', $firewallFound, $firewallFound ? $firewall : 'neither CSF nor firewalld found: blocking addresses will not work', warnOnly: true);
        }

        $geo = collect(explode(',', (string) ($paths['geoip'] ?? '')))->first(fn (string $file) => is_readable(trim($file)));
        $this->check('Location database', $geo !== null, $geo ?? 'none yet: the watcher downloads the free DB-IP one within a day', warnOnly: true);

        try {
            DB::connection()->getPdo();
            $this->check('Database', true, (string) config('database.connections.'.config('database.default').'.database'));
        } catch (Throwable $e) {
            $this->check('Database', false, $e->getMessage());
        }

        $emails = (array) $settings->get('alert_emails');
        $this->check('Alert emails', $emails !== [], $emails === [] ? 'nobody gets alerts: add an address in Settings' : implode(', ', $emails), warnOnly: true);

        try {
            [$state, $text] = app(Status::class)->watcher();
            $this->check('Watcher', $state !== 'bad', $text, warnOnly: true);
        } catch (Throwable) {
            $this->check('Watcher', false, 'not run yet', warnOnly: true);
        }

        $this->table(['Check', 'Result', 'Detail'], $this->rows);
        $failed = collect($this->rows)->where(1, 'FAIL')->count();

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function check(string $what, bool $ok, string $detail, bool $warnOnly = false): void
    {
        $this->rows[] = [$what, $ok ? 'ok' : ($warnOnly ? 'warn' : 'FAIL'), $detail];
    }
}
