<?php

namespace BradTipper\CodeScanner\Tests;

use BradTipper\CodeScanner\Models\ScanReport;
use BradTipper\CodeScanner\Services\LockFileReader;
use BradTipper\CodeScanner\Services\Notifier;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;

class NotifierTest extends SapphireTest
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
        Config::modify()->set(Notifier::class, 'recipients', ['ops@example.com']);
        Config::modify()->set(Notifier::class, 'from', 'site@example.com');
    }

    protected function tearDown(): void
    {
        @unlink($this->lockPath);
        parent::tearDown();
    }

    public function testEmailsVulnerablePackages(): void
    {
        $this->storeResult(true);

        $this->assertTrue(Notifier::create()->notify());
        $this->assertEmailSent('ops@example.com', 'site@example.com', '/1 vulnerable package/');
    }

    public function testNoEmailWhenNothingIsVulnerable(): void
    {
        $this->storeResult(false);

        $this->assertFalse(Notifier::create()->notify());
        $this->assertNull($this->findEmail('ops@example.com'));
    }

    public function testNoEmailWithoutRecipients(): void
    {
        $this->storeResult(true);
        Config::modify()->set(Notifier::class, 'recipients', []);

        $this->assertFalse(Notifier::create()->notify());
        $this->assertNull($this->findEmail('ops@example.com'));
    }

    private function storeResult(bool $vulnerable): void
    {
        $report = ScanReport::create();
        $report->setResults(['acme/package' => [
            'version' => '1.0.0',
            'vulnerable' => $vulnerable,
            'advisories' => $vulnerable
                ? [['title' => 'Bad thing', 'cve' => null, 'severity' => 'high', 'link' => null]]
                : [],
        ]]);
        $report->LastScanned = '2026-01-10 03:17:00';
        $report->write();
    }
}
