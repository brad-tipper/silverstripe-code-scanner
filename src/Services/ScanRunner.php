<?php

namespace BradTipper\CodeScanner\Services;

use SilverStripe\Core\Injector\Injectable;
use Throwable;

/**
 * What a command line scan does, shared by the CMS 5 and CMS 6 entry points.
 */
class ScanRunner
{
    use Injectable;

    /**
     * @return array{success: bool, message: string}
     */
    public function run(): array
    {
        try {
            Scanner::create()->scan();
            $summary = ReportBuilder::create()->build()['summary'];
        } catch (Throwable $e) {
            return ['success' => false, 'message' => 'Scan failed: ' . $e->getMessage()];
        }

        $message = sprintf(
            'Scan complete. %d packages: %d vulnerable, %d out of date, %d abandoned, %d unknown.',
            $summary['total'],
            $summary['vulnerable'],
            $summary['outdated'],
            $summary['abandoned'],
            $summary['unknown']
        );
        if (Notifier::create()->notify()) {
            $message .= "\nNotification email sent.";
        }

        return ['success' => true, 'message' => $message];
    }
}
