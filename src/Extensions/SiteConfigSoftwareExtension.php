<?php

namespace BradTipper\CodeScanner\Extensions;

use BradTipper\CodeScanner\Services\ReportBuilder;
use RuntimeException;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Security\Permission;
use SilverStripe\Security\PermissionProvider;

/**
 * Adds the "Software" tab to SiteConfig.
 */
class SiteConfigSoftwareExtension extends Extension implements PermissionProvider
{
    public const PERMISSION = 'CODE_SCANNER_VIEW';

    public function updateCMSFields(FieldList $fields): void
    {
        // Version and vulnerability details are useful to attackers
        if (!Permission::check(self::PERMISSION)) {
            return;
        }

        try {
            $html = $this->renderReport(ReportBuilder::create()->build());
        } catch (RuntimeException $e) {
            $html = $this->alert('danger', $e->getMessage());
        }

        $fields->addFieldToTab('Root.Software', LiteralField::create('CodeScannerReport', $html));
    }

    public function providePermissions(): array
    {
        return [
            self::PERMISSION => [
                'name' => 'View installed software versions and vulnerabilities',
                'category' => 'Code scanner',
            ],
        ];
    }

    private function renderReport(array $report): string
    {
        $summary = $report['summary'];
        $html = '';

        if (!$report['lastScanned']) {
            $html .= $this->alert('warning', 'No scan has completed yet, so vulnerability status is unknown. '
                . 'Run a scan from the command line (see the module README) or enable the daily scan.');
        } elseif (strtotime($report['lastScanned']) < time() - 2 * 86400) {
            $html .= $this->alert('warning', 'The last successful scan is more than two days old.');
        }
        if ($report['lastError']) {
            $html .= $this->alert('danger', 'The last scan attempt failed: ' . $report['lastError']);
        }
        if ($summary['vulnerable']) {
            $html .= $this->alert('danger', $summary['vulnerable'] . ' package(s) have known vulnerabilities.');
        }

        $html .= '<p>' . $this->escape(sprintf(
            'PHP %s. %d packages: %d vulnerable, %d out of date, %d abandoned, %d with unknown vulnerability '
            . 'status. Last successful scan: %s.',
            $report['phpVersion'],
            $summary['total'],
            $summary['vulnerable'],
            $summary['outdated'],
            $summary['abandoned'],
            $summary['unknown'],
            $report['lastScanned'] ?: 'never'
        )) . '</p>';

        $html .= '<table class="table table-sm"><thead><tr><th>Package</th><th>Installed</th>'
            . '<th>Latest</th><th>Status</th></tr></thead><tbody>';
        foreach ($report['packages'] as $package) {
            $html .= $this->renderRow($package);
        }

        return $html . '</tbody></table>';
    }

    private function renderRow(array $package): string
    {
        $latest = $this->escape($package['latest'] ?? '-');
        if ($package['latestInMajor'] && $package['latestInMajor'] !== $package['latest']) {
            $latest .= '<br><small>this major: ' . $this->escape($package['latestInMajor']) . '</small>';
        }

        $badges = [];
        if ($package['vulnerable'] === true) {
            $badges[] = $this->badge('Vulnerable', '#c0392b', '#fff');
        } elseif ($package['vulnerable'] === null) {
            $badges[] = $this->badge($package['checked'] ? 'Unknown' : 'Not checked', '#dde1e6', '#222');
        }
        if ($package['outdated']) {
            $badges[] = $this->badge('Out of date', '#f4c20d', '#222');
        }
        if ($package['abandoned']) {
            $badges[] = $this->badge('Abandoned', '#e67e22', '#222');
        }
        if (!$badges) {
            $badges[] = $package['outdated'] === false
                ? $this->badge('Up to date', '#1e7e34', '#fff')
                : $this->badge('No known vulnerabilities', '#dde1e6', '#222');
        }
        $status = implode(' ', $badges);

        if ($package['advisories']) {
            $status .= '<ul>';
            foreach ($package['advisories'] as $advisory) {
                $label = $this->escape(trim($advisory['title'] . ' ' . $advisory['cve']));
                if (preg_match('#^https?://#i', (string) $advisory['link'])) {
                    $label = sprintf(
                        '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                        $this->escape($advisory['link']),
                        $label
                    );
                }
                $status .= '<li>' . $this->escape($advisory['severity'] ?: 'unrated') . ': ' . $label . '</li>';
            }
            $status .= '</ul>';
        }
        if ($package['safeVersion']) {
            $status .= '<br><small>Earliest newer release with no listed advisory: '
                . $this->escape($package['safeVersion']) . '</small>';
        }
        if ($package['note']) {
            $status .= '<br><small>' . $this->escape($package['note']) . '</small>';
        }

        $name = $this->escape($package['name']) . ($package['dev'] ? ' <small>(dev)</small>' : '');
        $style = $package['vulnerable'] === true ? ' style="background:#fdecea"' : '';

        return sprintf(
            '<tr%s><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
            $style,
            $name,
            $this->escape($package['version']),
            $latest,
            $status
        );
    }

    private function badge(string $text, string $background, string $colour): string
    {
        return sprintf(
            '<span style="display:inline-block;padding:1px 6px;border-radius:3px;background:%s;color:%s">%s</span>',
            $background,
            $colour,
            $this->escape($text)
        );
    }

    private function alert(string $type, string $message): string
    {
        return sprintf('<div class="alert alert-%s">%s</div>', $type, $this->escape($message));
    }

    private function escape(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
