<?php

namespace BradTipper\CodeScanner\Services;

use Psr\Log\LoggerInterface;
use SilverStripe\Control\Director;
use SilverStripe\Control\Email\Email;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;
use Throwable;

/**
 * Emails a list of vulnerable packages, if any recipients are configured.
 */
class Notifier
{
    use Configurable;
    use Injectable;

    /**
     * @config
     */
    private static array $recipients = [];

    /**
     * Sender address. Falls back to Email.admin_email.
     *
     * @config
     */
    private static ?string $from = null;

    /**
     * @return bool whether an email was sent
     */
    public function notify(): bool
    {
        $recipients = array_values(array_filter((array) static::config()->get('recipients')));
        if (!$recipients) {
            return false;
        }

        try {
            $report = ReportBuilder::create()->build();
            $vulnerable = array_filter($report['packages'], fn (array $p) => $p['vulnerable'] === true);
            if (!$vulnerable) {
                return false;
            }

            $email = Email::create();
            $email->setTo($recipients);
            if ($from = static::config()->get('from')) {
                $email->setFrom($from);
            }
            $email->setSubject(sprintf(
                '%d vulnerable package(s) on %s',
                count($vulnerable),
                Director::absoluteBaseURL()
            ));
            $email->text($this->buildBody($vulnerable, $report['lastScanned']));
            $email->sendPlain();
        } catch (Throwable $e) {
            // A mail problem must not mark a successful scan as failed
            Injector::inst()->get(LoggerInterface::class)
                ->error('Code scanner notification failed: ' . $e->getMessage());
            return false;
        }

        return true;
    }

    private function buildBody(array $packages, ?string $scanned): string
    {
        $lines = ['Known vulnerabilities were found in the scan at ' . $scanned . '.', ''];
        foreach ($packages as $package) {
            $lines[] = $package['name'] . ' ' . $package['version'];
            foreach ($package['advisories'] as $advisory) {
                $lines[] = rtrim(sprintf(
                    '  - [%s] %s %s %s',
                    $advisory['severity'] ?: 'unrated',
                    $advisory['title'],
                    $advisory['cve'],
                    $advisory['link']
                ));
            }
            if ($package['safeVersion']) {
                $lines[] = '  Earliest newer release with no listed advisory: ' . $package['safeVersion'];
            }
            $lines[] = '';
        }

        return implode("\n", $lines);
    }
}
