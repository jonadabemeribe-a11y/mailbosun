<?php

namespace App\Guard;

use Illuminate\Support\Facades\Http;
use MaxMind\Db\Reader;
use RuntimeException;

/**
 * Keeps the IP location database current: DB-IP's free "IP to City Lite"
 * file (CC BY 4.0, https://db-ip.com), downloaded when missing or older than
 * a month. It is only swapped in after it opens and answers correctly.
 */
class LocationDatabase
{
    public const TARGET = '/usr/share/GeoIP/dbip-city-lite.mmdb';

    public function refreshIfOld(string $target = self::TARGET): bool
    {
        if (is_file($target) && filemtime($target) > now()->subDays(31)->timestamp) {
            return false;
        }

        $month = now()->format('Y-m');
        $url = "https://download.db-ip.com/free/dbip-city-lite-{$month}.mmdb.gz";
        $gz = $target.'.download.gz';
        $tmp = $target.'.new';

        $response = Http::timeout(600)->sink($gz)->get($url);
        if (! $response->successful()) {
            // Early in the month the new file may not be out yet: use last month's.
            $url = 'https://download.db-ip.com/free/dbip-city-lite-'.now()->subMonth()->format('Y-m').'.mmdb.gz';
            $response = Http::timeout(600)->sink($gz)->get($url);
        }
        if (! $response->successful()) {
            @unlink($gz);
            throw new RuntimeException("Could not download the location database ({$response->status()}).");
        }

        $in = gzopen($gz, 'rb');
        $out = fopen($tmp, 'wb');
        while (! gzeof($in)) {
            fwrite($out, gzread($in, 1 << 20));
        }
        gzclose($in);
        fclose($out);
        @unlink($gz);

        // Check it before using it: Google's public DNS address must come out as the USA.
        $reader = new Reader($tmp);
        $check = $reader->get('8.8.8.8')['country']['iso_code'] ?? null;
        $reader->close();
        if ($check !== 'US') {
            @unlink($tmp);
            throw new RuntimeException('The downloaded location database did not pass its check.');
        }

        chmod($tmp, 0644);
        rename($tmp, $target);

        return true;
    }
}
