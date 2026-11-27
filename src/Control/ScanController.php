<?php

namespace BradTipper\CodeScanner\Control;

use BradTipper\CodeScanner\Services\ScanRunner;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;

/**
 * CMS 5: vendor/bin/sake code-scanner/scan
 *
 * A route rather than a BuildTask because BuildTask's signature differs between
 * CMS 5 and 6. The route is not registered on CMS 6, which uses ScanCommand.
 */
class ScanController extends Controller
{
    private static string $url_segment = 'code-scanner/scan';

    public function index(HTTPRequest $request): HTTPResponse
    {
        if (!Director::is_cli()) {
            return $this->text('Not found', 404);
        }

        $result = ScanRunner::create()->run();
        if (!$result['success']) {
            // CMS 5's sake always exits 0, which would hide the failure from cron
            register_shutdown_function(static fn () => exit(1));
        }

        return $this->text($result['message'], $result['success'] ? 200 : 500);
    }

    private function text(string $body, int $status): HTTPResponse
    {
        return HTTPResponse::create($body . "\n", $status)->addHeader('Content-Type', 'text/plain');
    }
}
