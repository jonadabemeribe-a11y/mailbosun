<?php

namespace App\Guard;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Text messages through Termii. The key, the sender name and the route come from Settings. Termii's
 * "dnd" route reaches numbers on Do-Not-Disturb (most Nigerian lines) but needs a sender ID Termii
 * has approved; "generic" works with any sender ID but not to DND numbers.
 */
class Sms
{
    public function __construct(private Settings $settings) {}

    public function configured(): bool
    {
        return trim((string) $this->settings->get('termii_api_key')) !== '' && trim((string) $this->settings->get('termii_sender_id')) !== '';
    }

    /** Sends one text. Throws with Termii's own reason when it refuses. */
    public function send(string $number, string $text): void
    {
        $to = self::normalise($number);
        if ($to === null) {
            throw new RuntimeException("{$number} is not a phone number.");
        }
        if (! $this->configured()) {
            throw new RuntimeException('Add the Termii API key and sender ID in Settings first.');
        }

        $response = Http::timeout(20)->acceptJson()->post(rtrim((string) $this->settings->get('termii_base_url'), '/').'/api/sms/send', [
            'api_key' => (string) $this->settings->get('termii_api_key'),
            'to' => $to,
            'from' => (string) $this->settings->get('termii_sender_id'),
            'sms' => mb_substr($text, 0, 459),
            'type' => 'plain',
            'channel' => (string) $this->settings->get('termii_channel') === 'generic' ? 'generic' : 'dnd',
        ]);
        if (! $response->successful() || ($response->json('message_id') === null && $response->json('code') !== 'ok')) {
            throw new RuntimeException('Termii refused it: '.mb_substr((string) ($response->json('message') ?? $response->body()), 0, 300));
        }
    }

    /** "0803 123 4567" or "+234 803..." becomes 2348031234567; anything else is null. */
    public static function normalise(string $number): ?string
    {
        $digits = preg_replace('/\D/', '', $number) ?? '';
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = '234'.substr($digits, 1);
        }

        return strlen($digits) >= 10 && strlen($digits) <= 15 ? $digits : null;
    }
}
