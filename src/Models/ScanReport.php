<?php

namespace BradTipper\CodeScanner\Models;

use BradTipper\CodeScanner\Jobs\DailyScanJob;
use SilverStripe\ORM\DataObject;

/**
 * The latest scan. Only one record is kept.
 *
 * @property string $Data
 * @property string $LastScanned
 * @property string $LastAttempt
 * @property string $LastError
 */
class ScanReport extends DataObject
{
    private static string $table_name = 'CodeScanner_ScanReport';

    private static array $db = [
        'Data' => 'Text',
        'LastScanned' => 'Datetime',
        'LastAttempt' => 'Datetime',
        'LastError' => 'Text',
    ];

    public static function current(): static
    {
        return static::get()->first() ?? static::create();
    }

    public function getResults(): array
    {
        return json_decode((string) $this->Data, true) ?: [];
    }

    public function setResults(array $results): void
    {
        $this->Data = json_encode($results, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function requireDefaultRecords()
    {
        parent::requireDefaultRecords();

        // The job class only exists when queuedjobs is installed
        if (class_exists(DailyScanJob::class)) {
            DailyScanJob::ensureQueued();
        }
    }
}
