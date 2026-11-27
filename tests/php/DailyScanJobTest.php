<?php

namespace BradTipper\CodeScanner\Tests;

use BradTipper\CodeScanner\Jobs\DailyScanJob;
use BradTipper\CodeScanner\Models\ScanReport;
use BradTipper\CodeScanner\Services\LockFileReader;
use BradTipper\CodeScanner\Services\Scanner;
use RuntimeException;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\FieldType\DBDatetime;
use Symbiote\QueuedJobs\DataObjects\QueuedJobDescriptor;
use Symbiote\QueuedJobs\Services\AbstractQueuedJob;

class DailyScanJobTest extends SapphireTest
{
    protected $usesDatabase = true;

    private string $lockPath;

    protected function setUp(): void
    {
        if (!class_exists(AbstractQueuedJob::class)) {
            $this->markTestSkipped('symbiote/silverstripe-queuedjobs is not installed');
        }
        parent::setUp();

        $this->lockPath = tempnam(sys_get_temp_dir(), 'lock');
        file_put_contents($this->lockPath, json_encode([
            'packages' => [['name' => 'acme/package', 'version' => '1.0.0']],
        ]));
        Config::modify()->set(LockFileReader::class, 'lock_path', $this->lockPath);
        // Nothing is sent to Packagist
        Config::modify()->set(Scanner::class, 'excluded_packages', ['*']);
        Config::modify()->set(DailyScanJob::class, 'run_at', '03:17');
        DBDatetime::set_mock_now('2026-01-10 04:00:00');
    }

    protected function tearDown(): void
    {
        if (isset($this->lockPath)) {
            @unlink($this->lockPath);
            DBDatetime::clear_mock_now();
        }
        parent::tearDown();
    }

    public function testNothingIsQueuedWhenDisabled(): void
    {
        DailyScanJob::ensureQueued();

        $this->assertSame([], $this->pendingStartTimes());
    }

    public function testOnlyOneRunIsQueued(): void
    {
        $this->enable();
        DailyScanJob::ensureQueued();
        DailyScanJob::ensureQueued();

        $this->assertSame(['2026-01-11 03:17:00'], $this->pendingStartTimes());
    }

    public function testRunsLaterTodayIfTheTimeHasNotPassed(): void
    {
        DBDatetime::set_mock_now('2026-01-10 01:00:00');
        $this->enable();
        DailyScanJob::ensureQueued();

        $this->assertSame(['2026-01-10 03:17:00'], $this->pendingStartTimes());
    }

    public function testProcessScansAndQueuesTheNextRun(): void
    {
        $this->enable();
        $job = new DailyScanJob('2026-01-10');
        $job->process();

        $this->assertTrue($job->jobFinished());
        $this->assertNotEmpty(ScanReport::current()->LastScanned);
        $this->assertSame(['2026-01-11 03:17:00'], $this->pendingStartTimes());
    }

    public function testFailedScanDoesNotEndTheSchedule(): void
    {
        $this->enable();
        Config::modify()->set(LockFileReader::class, 'lock_path', $this->lockPath . '.missing');

        try {
            (new DailyScanJob('2026-01-10'))->process();
            $this->fail('Expected the scan to throw');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('composer.lock', $e->getMessage());
        }

        $this->assertSame(['2026-01-11 03:17:00'], $this->pendingStartTimes());
    }

    public function testDisabledJobDoesNothing(): void
    {
        $job = new DailyScanJob('2026-01-10');
        $job->process();

        $this->assertTrue($job->jobFinished());
        $this->assertCount(0, ScanReport::get());
        $this->assertSame([], $this->pendingStartTimes());
    }

    private function enable(): void
    {
        Config::modify()->set(DailyScanJob::class, 'enabled', true);
    }

    private function pendingStartTimes(): array
    {
        return QueuedJobDescriptor::get()
            ->filter('Implementation', DailyScanJob::class)
            ->column('StartAfter');
    }
}
