<?php

namespace BradTipper\CodeScanner\Services;

use BradTipper\CodeScanner\Models\ScanReport;
use SilverStripe\Core\Injector\Injectable;

/**
 * Combines the live composer.lock with the stored scan results. Used by the CMS tab,
 * the API and the notification email. Makes no network requests.
 */
class ReportBuilder
{
    use Injectable;

    /**
     * @return array{phpVersion: string, lastScanned: ?string, lastAttempt: ?string, lastError: ?string,
     *     summary: array<string, int>, packages: array<int, array<string, mixed>>}
     */
    public function build(): array
    {
        $report = ScanReport::get()->first();
        $results = $report ? $report->getResults() : [];

        $packages = [];
        $summary = ['total' => 0, 'vulnerable' => 0, 'outdated' => 0, 'abandoned' => 0, 'unknown' => 0];

        foreach (LockFileReader::create()->getPackages() as $name => $package) {
            $result = $results[$name] ?? null;
            // Results for a different version are stale, e.g. after a deployment
            $checked = $result !== null && $result['version'] === $package['version'];

            $row = array_merge($package, ['checked' => $checked], [
                'vulnerable' => null,
                'advisories' => [],
                'outdated' => null,
                'latest' => null,
                'latestInMajor' => null,
                'safeVersion' => null,
                'abandoned' => false,
                'note' => null,
            ], $checked ? $result : []);

            $summary['total']++;
            $summary['vulnerable'] += (int) ($row['vulnerable'] === true);
            $summary['outdated'] += (int) ($row['outdated'] === true);
            $summary['abandoned'] += (int) $row['abandoned'];
            $summary['unknown'] += (int) ($row['vulnerable'] === null);
            $packages[] = $row;
        }

        // Most urgent first
        usort($packages, fn (array $a, array $b) => [$this->rank($a), $a['name']] <=> [$this->rank($b), $b['name']]);

        return [
            'phpVersion' => PHP_VERSION,
            'lastScanned' => $report?->LastScanned,
            'lastAttempt' => $report?->LastAttempt,
            'lastError' => $report?->LastError,
            'summary' => $summary,
            'packages' => $packages,
        ];
    }

    private function rank(array $row): int
    {
        return match (true) {
            $row['vulnerable'] === true => 0,
            $row['outdated'] === true || $row['abandoned'] => 1,
            $row['vulnerable'] === null => 2,
            default => 3,
        };
    }
}
