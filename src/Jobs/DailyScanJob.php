<?php

namespace BradTipper\CodeScanner\Jobs;

use BradTipper\CodeScanner\Services\Notifier;
use BradTipper\CodeScanner\Services\Scanner;
use SilverStripe\Core\Config\Config;
use SilverStripe\ORM\FieldType\DBDatetime;
use Symbiote\QueuedJobs\Services\AbstractQueuedJob;
use Symbiote\QueuedJobs\Services\QueuedJobService;

if (!class_exists(AbstractQueuedJob::class)) {
    return;
}

/**
 * Optional daily scan, which queues its own successor.
 */
class DailyScanJob extends AbstractQueuedJob
{
    /**
     * @config
     */
    private static bool $enabled = false;

    /**
     * Server time of day to run at.
     *
     * @config
     */
    private static string $run_at = '03:17';

    public function __construct($runDate = null)
    {
        parent::__construct();
        // The date makes each day's job signature unique, so the running job
        // does not stop the next one being queued
        if ($runDate) {
            $this->runDate = $runDate;
        }
    }

    public function getTitle()
    {
        return 'Code scanner: daily vulnerability scan';
    }

    public function setup()
    {
        parent::setup();
        $this->totalSteps = 1;
    }

    public function process()
    {
        if (Config::inst()->get(static::class, 'enabled')) {
            // Queue the next run first, so a failed scan does not end the schedule
            static::queueNext();
            Scanner::create()->scan();
            Notifier::create()->notify();
        }

        $this->currentStep = 1;
        $this->isComplete = true;
    }

    /**
     * Start the schedule if it is enabled. Called on database build.
     */
    public static function ensureQueued(): void
    {
        if (Config::inst()->get(static::class, 'enabled')) {
            static::queueNext();
        }
    }

    private static function queueNext(): void
    {
        $now = DBDatetime::now()->getTimestamp();
        $next = strtotime(date('Y-m-d', $now) . ' ' . Config::inst()->get(static::class, 'run_at'));
        if ($next <= $now) {
            $next = strtotime('+1 day', $next);
        }

        // queueJob() ignores a job whose signature is already pending
        QueuedJobService::singleton()->queueJob(
            new static(date('Y-m-d', $next)),
            date('Y-m-d H:i:s', $next)
        );
    }
}
