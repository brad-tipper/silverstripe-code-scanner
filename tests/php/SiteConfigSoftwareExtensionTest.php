<?php

namespace BradTipper\CodeScanner\Tests;

use BradTipper\CodeScanner\Models\ScanReport;
use BradTipper\CodeScanner\Services\LockFileReader;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\SiteConfig\SiteConfig;

class SiteConfigSoftwareExtensionTest extends SapphireTest
{
    protected $usesDatabase = true;

    private string $lockPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lockPath = tempnam(sys_get_temp_dir(), 'lock');
        file_put_contents($this->lockPath, json_encode([
            'packages' => [['name' => 'acme/bad', 'version' => '1.0.0']],
        ]));
        Config::modify()->set(LockFileReader::class, 'lock_path', $this->lockPath);
    }

    protected function tearDown(): void
    {
        @unlink($this->lockPath);
        parent::tearDown();
    }

    public function testTabIsHiddenWithoutPermission(): void
    {
        $this->logInWithPermission('CMS_ACCESS_LeftAndMain');

        $this->assertNull(SiteConfig::create()->getCMSFields()->dataFieldByName('CodeScannerReport'));
        $this->assertNull(SiteConfig::create()->getCMSFields()->fieldByName('Root.Software'));
    }

    public function testTabListsPackagesBeforeAnyScan(): void
    {
        $html = $this->renderTab();

        $this->assertStringContainsString('acme/bad', $html);
        $this->assertStringContainsString('Not checked', $html);
        $this->assertStringContainsString('No scan has completed yet', $html);
    }

    public function testAdvisoryContentIsEscapedAndUnsafeLinksDropped(): void
    {
        $report = ScanReport::create();
        $report->setResults(['acme/bad' => [
            'version' => '1.0.0',
            'vulnerable' => true,
            'advisories' => [[
                'title' => '<script>alert(1)</script>',
                'cve' => null,
                'severity' => 'high',
                'link' => 'javascript:alert(1)',
            ]],
        ]]);
        $report->LastScanned = date('Y-m-d H:i:s');
        $report->write();

        $html = $this->renderTab();

        $this->assertStringContainsString('Vulnerable', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    private function renderTab(): string
    {
        $this->logInWithPermission('ADMIN');
        $tab = SiteConfig::create()->getCMSFields()->fieldByName('Root.Software');
        $this->assertNotNull($tab);

        return (string) $tab->Fields()->first()->getContent();
    }
}
