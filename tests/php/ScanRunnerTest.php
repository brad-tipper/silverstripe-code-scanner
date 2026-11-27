<?php

namespace BradTipper\CodeScanner\Tests;

use BradTipper\CodeScanner\Models\ScanReport;
use BradTipper\CodeScanner\Services\LockFileReader;
use BradTipper\CodeScanner\Services\Notifier;
use BradTipper\CodeScanner\Services\Scanner;
use BradTipper\CodeScanner\Services\ScanRunner;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;

class ScanRunnerTest extends SapphireTest
{
    protected $usesDatabase = true;

    private string $lockPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lockPath = tempnam(sys_get_temp_dir(), 'lock');
        file_put_contents($this->lockPath, json_encode([
            'packages' => [['name' => 'acme/package', 'version' => '1.0.0']],
        ]));
        Config::modify()->set(LockFileReader::class, 'lock_path', $this->lockPath);
        // Nothing is sent to Packagist
        Config::modify()->set(Scanner::class, 'excluded_packages', ['*']);
        Config::modify()->set(Notifier::class, 'recipients', []);
    }

    protected function tearDown(): void
    {
        @unlink($this->lockPath);
        parent::tearDown();
    }

    public function testReportsSuccess(): void
    {
        $result = ScanRunner::create()->run();

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('Scan complete. 1 packages', $result['message']);
    }

    public function testReportsFailureInsteadOfThrowing(): void
    {
        Config::modify()->set(LockFileReader::class, 'lock_path', $this->lockPath . '.missing');

        $result = ScanRunner::create()->run();

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Scan failed', $result['message']);
        $this->assertNotEmpty(ScanReport::current()->LastError);
    }
}
