<?php

namespace Tests\Fakes;

use App\Guard\Server;

/** Records what MailBosun would have done on the server, instead of doing it. */
class FakeServer extends Server
{
    /** @var list<string> */
    public array $calls = [];

    /** @var list<array{to: string, subject: string, html: string}> */
    public array $mails = [];

    /** @var array<string, list<array{email: string, suspended_login: bool, suspended_outgoing: bool}>> */
    public array $mailboxes = [];

    public function suspendLogin(string $cpanelUser, string $email): void
    {
        $this->calls[] = "suspend_login {$email}";
    }

    public function unsuspendLogin(string $cpanelUser, string $email): void
    {
        $this->calls[] = "unsuspend_login {$email}";
    }

    public function suspendOutgoing(string $cpanelUser, string $email): void
    {
        $this->calls[] = "suspend_outgoing {$email}";
    }

    public function unsuspendOutgoing(string $cpanelUser, string $email): void
    {
        $this->calls[] = "unsuspend_outgoing {$email}";
    }

    public function suspendIncoming(string $cpanelUser, string $email): void
    {
        $this->calls[] = "suspend_incoming {$email}";
    }

    public function unsuspendIncoming(string $cpanelUser, string $email): void
    {
        $this->calls[] = "unsuspend_incoming {$email}";
    }

    public function kick(string $email): void
    {
        $this->calls[] = "kick {$email}";
    }

    /** @var array<string, string> the last password set per account */
    public array $passwords = [];

    public function setPassword(string $cpanelUser, string $email, string $password): void
    {
        $this->calls[] = "set_password {$email}";
        $this->passwords[$email] = $password;
    }

    /** Done directly here (tests are not root); the real server switches to the account first. */
    public function writeAsAccount(string $cpanelUser, string $file, string $content): void
    {
        $this->calls[] = "write_as {$cpanelUser} ".basename($file);
        is_dir(dirname($file)) || mkdir(dirname($file), 0700, true);
        file_put_contents($file, $content);
    }

    public function moveAsAccount(string $cpanelUser, string $source, string $targetDir): string
    {
        $this->calls[] = "move_as {$cpanelUser} ".basename($source);
        foreach ([$targetDir, dirname($targetDir).'/new', dirname($targetDir).'/tmp'] as $dir) {
            is_dir($dir) || mkdir($dir, 0700, true);
        }
        $target = $targetDir.'/'.basename($source);
        rename($source, $target);

        return $target;
    }

    public function deleteForwarder(string $cpanelUser, string $address, string $target): void
    {
        $this->calls[] = "delete_forwarder {$address} {$target}";
    }

    public function blockIp(string $ip): void
    {
        $this->calls[] = "block_ip {$ip}";
    }

    public function unblockIp(string $ip): void
    {
        $this->calls[] = "unblock_ip {$ip}";
    }

    public function listMailboxes(string $cpanelUser): array
    {
        return $this->mailboxes[$cpanelUser] ?? [];
    }

    /** @var list<array{domain: string, user: string, kind: string}> */
    public array $domains = [];

    /** @var list<string> */
    public array $remote = [];

    public function listDomains(): array
    {
        return $this->domains;
    }

    public function remoteDomains(): array
    {
        return $this->remote;
    }

    public bool $greylisting = false;

    /** @var array<string, float> */
    public array $spamLines = [];

    public function greylistEnabled(): bool
    {
        return $this->greylisting;
    }

    public function setGreylisting(bool $on): void
    {
        $this->greylisting = $on;
        $this->calls[] = 'greylisting '.($on ? 'on' : 'off');
    }

    public function spamScoreLine(string $cpanelUser): ?float
    {
        return $this->spamLines[$cpanelUser] ?? null;
    }

    public function setSpamScoreLine(string $cpanelUser, float $score): void
    {
        $this->spamLines[$cpanelUser] = $score;
        $this->calls[] = "spam_line {$cpanelUser} {$score}";
    }

    public function trustGreylistHost(string $ip, string $comment): void
    {
        $this->calls[] = "greylist_trust {$ip}";
    }

    public function learn(string $cpanelUser, string $file, bool $spam): void
    {
        $this->calls[] = 'learn '.($spam ? 'spam' : 'ham').' '.basename($file);
    }

    /** @param  array<string, string>  $attachments */
    public function sendMail(string $to, string $subject, string $html, array $attachments = []): void
    {
        $this->mails[] = [...compact('to', 'subject', 'html'), 'attachments' => array_map('strlen', $attachments)];
    }
}
