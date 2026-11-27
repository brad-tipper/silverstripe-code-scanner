<?php

namespace BradTipper\CodeScanner\Control;

use BradTipper\CodeScanner\Services\ReportBuilder;
use Psr\Log\LoggerInterface;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Environment;
use SilverStripe\Core\Injector\Injector;
use Throwable;

/**
 * Optional read-only JSON endpoint. Serves stored results and never triggers a scan.
 */
class ApiController extends Controller
{
    private const MIN_TOKEN_LENGTH = 24;

    private static string $url_segment = 'code-scanner/api';

    /**
     * @config
     */
    private static bool $enabled = false;

    /**
     * The shared secret. If empty, the CODE_SCANNER_API_TOKEN environment variable is used.
     *
     * @config
     */
    private static string $token = '';

    public function index(HTTPRequest $request): HTTPResponse
    {
        $token = $this->getToken();
        if ($token === null) {
            return $this->json(['error' => 'Not found'], 404);
        }
        if (!$request->isGET() && !$request->isHEAD()) {
            return $this->json(['error' => 'Method not allowed'], 405)->addHeader('Allow', 'GET, HEAD');
        }
        if (!hash_equals($token, $this->getSuppliedToken($request))) {
            return $this->json(['error' => 'Unauthorised'], 401)->addHeader('WWW-Authenticate', 'Bearer');
        }

        try {
            $report = ReportBuilder::create()->build();
        } catch (Throwable $e) {
            Injector::inst()->get(LoggerInterface::class)->error('Code scanner API: ' . $e->getMessage());
            return $this->json(['error' => 'Report unavailable'], 500);
        }

        if ($request->getVar('filter') === 'vulnerable') {
            $report['packages'] = array_values(array_filter(
                $report['packages'],
                fn (array $p) => $p['vulnerable'] === true
            ));
        }

        return $this->json($report, 200);
    }

    /**
     * @return string|null null if the API is disabled or has no usable token
     */
    private function getToken(): ?string
    {
        if (!static::config()->get('enabled')) {
            return null;
        }
        $token = (string) (static::config()->get('token') ?: Environment::getEnv('CODE_SCANNER_API_TOKEN'));
        if (strlen($token) < self::MIN_TOKEN_LENGTH) {
            Injector::inst()->get(LoggerInterface::class)->warning(sprintf(
                'Code scanner API is enabled but its token is shorter than %d characters, so it stays off',
                self::MIN_TOKEN_LENGTH
            ));
            return null;
        }

        return $token;
    }

    private function getSuppliedToken(HTTPRequest $request): string
    {
        // Some Apache/FastCGI setups strip Authorization, hence the second header.
        // Query string tokens are not accepted because they end up in access logs.
        if (preg_match('/^Bearer\s+(.+)$/i', (string) $request->getHeader('Authorization'), $match)) {
            return trim($match[1]);
        }

        return trim((string) $request->getHeader('X-Api-Token'));
    }

    private function json(array $data, int $status): HTTPResponse
    {
        return HTTPResponse::create(json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE), $status)
            ->addHeader('Content-Type', 'application/json')
            ->addHeader('Cache-Control', 'no-store')
            ->addHeader('X-Robots-Tag', 'noindex');
    }
}
