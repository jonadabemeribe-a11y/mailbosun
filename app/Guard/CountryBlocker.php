<?php

namespace App\Guard;

use App\Models\GuardState;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Refuses mail from the countries chosen on the Countries page. Keeps a list of
 * those countries' IPv4 ranges (from DB-IP's free country file, refreshed
 * monthly) that the mail server checks when a server connects. The home
 * countries can never be blocked. With no countries chosen the list is empty.
 */
class CountryBlocker
{
    public const LIST_FILE = '/etc/mailbosun/blocked_countries';

    public const SOURCE_FILE = '/usr/share/GeoIP/dbip-country-lite.csv';

    public function __construct(private Settings $settings) {}

    /** @return list<string> the countries actually blocked (home countries removed) */
    public function wanted(): array
    {
        $home = array_map('strtoupper', (array) $this->settings->get('home_countries'));

        return array_values(array_diff(array_unique(array_map('strtoupper', (array) $this->settings->get('blocked_mail_countries'))), $home));
    }

    public function sync(string $listFile = self::LIST_FILE, string $sourceFile = self::SOURCE_FILE): bool
    {
        $wanted = $this->wanted();
        sort($wanted);
        $stale = ! is_file($sourceFile) || filemtime($sourceFile) < now()->subDays(31)->timestamp;
        if ($wanted !== [] && $stale) {
            $this->download($sourceFile);
        }
        if (GuardState::read('countries:written') === $wanted && is_file($listFile) && ! $stale) {
            return false;
        }

        $lines = [];
        if ($wanted !== [] && is_file($sourceFile)) {
            $handle = fopen($sourceFile, 'r');
            while (($row = fgetcsv($handle, escape: '\\')) !== false) {
                [$start, $end, $country] = array_pad($row, 3, null);
                if (in_array($country, $wanted, true) && filter_var($start, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    foreach ($this->toCidrs($start, $end) as $cidr) {
                        $lines[] = "{$cidr}: {$country}";
                    }
                }
            }
            fclose($handle);
        }

        if (! is_dir(dirname($listFile))) {
            mkdir(dirname($listFile), 0755, true);
        }
        file_put_contents($listFile.'.new', $lines === [] ? '' : implode("\n", $lines)."\n");
        chmod($listFile.'.new', 0644);
        rename($listFile.'.new', $listFile);
        GuardState::write('countries:written', $wanted);

        return true;
    }

    /** @return list<string> the smallest set of CIDR blocks covering an IPv4 range */
    public function toCidrs(string $start, string $end): array
    {
        $from = ip2long($start);
        $to = ip2long($end);
        $cidrs = [];
        while ($from <= $to) {
            $size = 32;
            while ($size > 0) {
                $mask = (0xFFFFFFFF << (32 - ($size - 1))) & 0xFFFFFFFF;
                if (($from & $mask) !== $from || $from + (1 << (32 - ($size - 1))) - 1 > $to) {
                    break;
                }
                $size--;
            }
            $cidrs[] = long2ip($from).'/'.$size;
            $from += 1 << (32 - $size);
        }

        return $cidrs;
    }

    private function download(string $target): void
    {
        foreach ([now(), now()->subMonth()] as $month) {
            $response = Http::timeout(300)->get('https://download.db-ip.com/free/dbip-country-lite-'.$month->format('Y-m').'.csv.gz');
            if ($response->successful()) {
                $csv = gzdecode($response->body());
                if ($csv !== false && str_contains($csv, ',US')) {
                    file_put_contents($target, $csv);

                    return;
                }
            }
        }
        throw new RuntimeException('Could not download the country ranges.');
    }
}
