<?php

namespace Tests\Feature;

use App\Guard\Geo;
use App\Guard\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_outlook_and_gmail_fetching_mail_are_recognised_by_their_published_ranges(): void
    {
        $geo = new Geo(app(Settings::class));

        // Seen on the Example Co server: Outlook.com reading staff mailboxes (these addresses have no reverse-DNS name).
        $this->assertSame('outlook.com', $geo->trustedNetwork('40.99.156.197'));
        $this->assertSame('outlook.com', $geo->trustedNetwork('52.98.235.229'));
        $this->assertSame('outlook.com', $geo->trustedNetwork('2603:10a6:20b::1'));
        $this->assertSame('google.com', $geo->trustedNetwork('209.85.220.41'));
        $this->assertNull($geo->trustedNetwork('10.0.0.5'));
        $this->assertSame('LOCAL', $geo->country('127.0.0.1'));
    }
}
