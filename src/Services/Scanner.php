<?php

namespace BradTipper\CodeScanner\Services;

use BradTipper\CodeScanner\Models\ScanReport;
use RuntimeException;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\FieldType\DBDatetime;
use Throwable;

/**
 * Checks the installed packages against Packagist and stores the result.
 */
class Scanner
{
    use Configurable;
    use Injectable;

    /**
     * Package names that are never sent to Packagist. "*" wildcards are allowed,
     * e.g. "mycompany/*" to keep private package names private.
     *
     * @config
     */
    private static array $excluded_packages = [];

    /**
     * @return array<string, array<string, mixed>> results keyed by package name
     */
    public function analyse(): array
    {
        $packages = array_filter(
            LockFileReader::create()->getPackages(),
            fn (array $package) => !$this->isExcluded($package['name'])
        );

        $client = PackagistClient::singleton();
        $analyser = VersionAnalyser::create();
        $advisories = $client->getAdvisories(array_keys($packages));

        $results = [];
        foreach ($packages as $name => $package) {
            $version = $package['version'];
            $known = $advisories[$name] ?? [];

            $result = [
                'version' => $version,
                // null means "could not be determined"
                'vulnerable' => null,
                'advisories' => [],
                'outdated' => null,
                'latest' => null,
                'latestInMajor' => null,
                'safeVersion' => null,
                'abandoned' => false,
                'note' => null,
            ];

            if ($analyser->isComparable($version)) {
                $matched = $analyser->matchAdvisories($version, $known);
                $result['vulnerable'] = $matched !== [];
                $result['advisories'] = array_map([$this, 'summariseAdvisory'], $matched);
            } elseif (!$known) {
                $result['note'] = 'Development version: it cannot be compared with releases';
            } else {
                $result['note'] = 'Development version: this package has advisories which cannot be matched to it';
            }

            // A failed version lookup only affects this package; advisory results stand
            try {
                $releases = $client->getReleases($name);
                if ($releases === null) {
                    $result['note'] ??= 'Not found on Packagist';
                    // Without a public listing, "no advisories" says nothing about the package
                    if (!$result['advisories']) {
                        $result['vulnerable'] = null;
                    }
                } else {
                    $result = array_merge($result, $analyser->analyseReleases($version, $releases, $known));
                    // Only the first (newest) entry is guaranteed to carry this flag
                    $result['abandoned'] = isset($releases[0]['abandoned'])
                        && $releases[0]['abandoned'] !== false;
                }
            } catch (RuntimeException $e) {
                $result['note'] ??= 'Latest version lookup failed';
            }

            $results[$name] = $result;
        }

        return $results;
    }

    /**
     * Run a scan and persist it. On failure the previous results are kept and the
     * error is recorded against them.
     *
     * @throws Throwable
     */
    public function scan(): ScanReport
    {
        $started = DBDatetime::now()->getValue();

        try {
            $results = $this->analyse();
        } catch (Throwable $e) {
            $report = ScanReport::current();
            $report->LastAttempt = $started;
            $report->LastError = $e->getMessage();
            $report->write();
            throw $e;
        }

        $report = ScanReport::current();
        $report->setResults($results);
        $report->LastAttempt = $started;
        $report->LastScanned = $started;
        $report->LastError = null;
        $report->write();

        return $report;
    }

    private function isExcluded(string $name): bool
    {
        foreach ((array) static::config()->get('excluded_packages') as $pattern) {
            if (fnmatch($pattern, $name)) {
                return true;
            }
        }

        return false;
    }

    private function summariseAdvisory(array $advisory): array
    {
        return [
            'id' => $advisory['advisoryId'] ?? null,
            'title' => $advisory['title'] ?? 'Untitled advisory',
            'cve' => $advisory['cve'] ?? null,
            'severity' => $advisory['severity'] ?? null,
            'link' => $advisory['link'] ?? null,
            'affectedVersions' => $advisory['affectedVersions'] ?? null,
        ];
    }
}
