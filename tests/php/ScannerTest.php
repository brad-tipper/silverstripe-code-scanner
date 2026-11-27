<?php

namespace BradTipper\CodeScanner\Tests;

use BradTipper\CodeScanner\Models\ScanReport;
use BradTipper\CodeScanner\Services\LockFileReader;
use BradTipper\CodeScanner\Services\PackagistClient;
use BradTipper\CodeScanner\Services\ReportBuilder;
use BradTipper\CodeScanner\Services\Scanner;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use RuntimeException;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;

class ScannerTest extends SapphireTest
{
    protected $usesDatabase = true;

    private string $lockPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lockPath = tempnam(sys_get_temp_dir(), 'lock');
        $this->writeLock('1.0.0');
        Config::modify()->set(LockFileReader::class, 'lock_path', $this->lockPath);
        Config::modify()->set(Scanner::class, 'excluded_packages', ['private/*']);
    }

    protected function tearDown(): void
    {
        @unlink($this->lockPath);
        parent::tearDown();
    }

    public function testScanStoresResults(): void
    {
        $this->mockResponses($this->successfulResponses());
        Scanner::create()->scan();

        $report = ReportBuilder::create()->build();
        $this->assertSame(
            ['total' => 3, 'vulnerable' => 1, 'outdated' => 1, 'abandoned' => 0, 'unknown' => 1],
            $report['summary']
        );
        // Vulnerable first; the excluded package is listed but never checked
        $this->assertSame('acme/bad', $report['packages'][0]['name']);
        $this->assertSame('1.0.1', $report['packages'][0]['safeVersion']);
        $private = array_column($report['packages'], null, 'name')['private/secret'];
        $this->assertFalse($private['checked']);
        $this->assertNull($private['vulnerable']);
    }

    public function testExcludedPackagesAreNotSent(): void
    {
        $mock = $this->mockResponses($this->successfulResponses());
        Scanner::create()->scan();

        $this->assertSame(0, $mock->count());
        $this->assertStringNotContainsString('secret', (string) $mock->getLastRequest()->getUri());
    }

    public function testAdvisoryFailureKeepsPreviousResults(): void
    {
        $this->mockResponses($this->successfulResponses());
        Scanner::create()->scan();

        $this->mockResponses([new Response(503)]);
        try {
            Scanner::create()->scan();
            $this->fail('Expected the scan to throw');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('503', $e->getMessage());
        }

        $this->assertCount(1, ScanReport::get());
        $report = ReportBuilder::create()->build();
        $this->assertSame(1, $report['summary']['vulnerable']);
        $this->assertStringContainsString('503', $report['lastError']);
    }

    public function testChangedVersionIsTreatedAsUnchecked(): void
    {
        $this->mockResponses($this->successfulResponses());
        Scanner::create()->scan();
        $this->writeLock('1.0.1');

        $rows = array_column(ReportBuilder::create()->build()['packages'], null, 'name');
        $this->assertFalse($rows['acme/bad']['checked']);
        $this->assertNull($rows['acme/bad']['vulnerable']);
    }

    public function testUnlistedPackageIsUnknownRatherThanSafe(): void
    {
        $responses = $this->successfulResponses();
        $responses[2] = new Response(404);
        $this->mockResponses($responses);
        Scanner::create()->scan();

        $rows = array_column(ReportBuilder::create()->build()['packages'], null, 'name');
        $this->assertNull($rows['acme/good']['vulnerable']);
    }

    private function writeLock(string $badVersion): void
    {
        file_put_contents($this->lockPath, json_encode([
            'packages' => [
                ['name' => 'acme/bad', 'version' => $badVersion],
                ['name' => 'private/secret', 'version' => '1.0.0'],
            ],
            'packages-dev' => [
                ['name' => 'acme/good', 'version' => '2.0.0'],
            ],
        ]));
    }

    /**
     * In request order: advisories, then metadata for each package in name order.
     */
    private function successfulResponses(): array
    {
        return [
            $this->jsonResponse(['advisories' => [
                'acme/bad' => [['advisoryId' => 'x', 'title' => 'Bad thing', 'affectedVersions' => '<1.0.1']],
            ]]),
            $this->jsonResponse(['packages' => ['acme/bad' => [['version' => '1.0.1'], ['version' => '1.0.0']]]]),
            $this->jsonResponse(['packages' => ['acme/good' => [['version' => '2.0.0']]]]),
        ];
    }

    private function jsonResponse(array $data): Response
    {
        return new Response(200, [], json_encode($data));
    }

    private function mockResponses(array $responses): MockHandler
    {
        $mock = new MockHandler($responses);
        $client = new PackagistClient();
        $client->setClient(new Client(['handler' => HandlerStack::create($mock)]));
        Injector::inst()->registerService($client, PackagistClient::class);

        return $mock;
    }
}
