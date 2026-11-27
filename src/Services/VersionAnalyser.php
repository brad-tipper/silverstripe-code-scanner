<?php

namespace BradTipper\CodeScanner\Services;

use Composer\Semver\Comparator;
use Composer\Semver\Semver;
use Composer\Semver\VersionParser;
use SilverStripe\Core\Injector\Injectable;
use UnexpectedValueException;

/**
 * Pure version comparison logic.
 */
class VersionAnalyser
{
    use Injectable;

    /**
     * Whether a version can be compared with constraints. Branch checkouts such as
     * "dev-main" or "2.x-dev" cannot.
     */
    public function isComparable(string $version): bool
    {
        if (VersionParser::parseStability($version) === 'dev') {
            return false;
        }
        try {
            $this->normalise($version);
        } catch (UnexpectedValueException $e) {
            return false;
        }

        return true;
    }

    /**
     * Advisories that apply to the version. An advisory with a missing or
     * unreadable constraint is kept, as it cannot be ruled out.
     *
     * @param array<int, array<string, mixed>> $advisories
     * @return array<int, array<string, mixed>>
     */
    public function matchAdvisories(string $version, array $advisories): array
    {
        return array_values(array_filter(
            $advisories,
            fn (array $advisory) => $this->isAffected($version, (string) ($advisory['affectedVersions'] ?? ''))
        ));
    }

    /**
     * @param array<int, array<string, mixed>> $releases as returned by PackagistClient::getReleases()
     * @param array<int, array<string, mixed>> $advisories every advisory for the package
     * @return array{latest: ?string, latestInMajor: ?string, safeVersion: ?string, outdated: ?bool}
     */
    public function analyseReleases(string $installed, array $releases, array $advisories): array
    {
        $stable = [];
        foreach ($releases as $release) {
            $version = (string) ($release['version'] ?? '');
            $isStable = $version !== '' && VersionParser::parseStability($version) === 'stable';
            if ($isStable && $this->isComparable($version)) {
                $stable[] = $version;
            }
        }

        $result = ['latest' => null, 'latestInMajor' => null, 'safeVersion' => null, 'outdated' => null];
        if (!$stable) {
            return $result;
        }
        $stable = Semver::sort($stable); // ascending
        $result['latest'] = end($stable);

        if (!$this->isComparable($installed)) {
            return $result;
        }
        $current = $this->normalise($installed);
        $result['outdated'] = Comparator::lessThan($current, $this->normalise($result['latest']));

        $major = $this->major($installed);
        $affected = $this->matchAdvisories($installed, $advisories) !== [];
        foreach ($stable as $version) {
            if ($this->major($version) === $major) {
                $result['latestInMajor'] = $version;
            }
            if (
                $affected
                && $result['safeVersion'] === null
                && Comparator::greaterThan($this->normalise($version), $current)
                && $this->matchAdvisories($version, $advisories) === []
            ) {
                $result['safeVersion'] = $version;
            }
        }

        return $result;
    }

    private function isAffected(string $version, string $constraint): bool
    {
        if (trim($constraint) === '') {
            return true;
        }
        try {
            return Semver::satisfies($version, $constraint);
        } catch (UnexpectedValueException $e) {
            return true;
        }
    }

    private function normalise(string $version): string
    {
        return (new VersionParser())->normalize($version);
    }

    private function major(string $version): string
    {
        return explode('.', $this->normalise($version))[0];
    }
}
