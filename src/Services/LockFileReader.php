<?php

namespace BradTipper\CodeScanner\Services;

use RuntimeException;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;

/**
 * Reads the packages recorded in the project's composer.lock.
 */
class LockFileReader
{
    use Configurable;
    use Injectable;

    /**
     * Absolute path to composer.lock. Defaults to the project root.
     *
     * @config
     */
    private static ?string $lock_path = null;

    /**
     * Whether to include the "packages-dev" section.
     *
     * @config
     */
    private static bool $include_dev = true;

    /**
     * @return array<string, array{name: string, version: string, type: string, dev: bool}> keyed by package name
     * @throws RuntimeException if the file is missing or is not a lock file
     */
    public function getPackages(): array
    {
        $path = static::config()->get('lock_path') ?: BASE_PATH . '/composer.lock';
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('composer.lock was not found or is not readable');
        }

        $lock = json_decode((string) file_get_contents($path), true);
        if (!is_array($lock) || !isset($lock['packages']) || !is_array($lock['packages'])) {
            throw new RuntimeException('composer.lock could not be parsed');
        }

        $sections = ['packages' => false];
        if (static::config()->get('include_dev')) {
            $sections['packages-dev'] = true;
        }

        $packages = [];
        foreach ($sections as $section => $isDev) {
            foreach ($lock[$section] ?? [] as $package) {
                if (empty($package['name']) || !isset($package['version'])) {
                    continue;
                }
                $packages[$package['name']] = [
                    'name' => $package['name'],
                    'version' => (string) $package['version'],
                    'type' => (string) ($package['type'] ?? 'library'),
                    'dev' => $isDev,
                ];
            }
        }
        ksort($packages);

        return $packages;
    }
}
