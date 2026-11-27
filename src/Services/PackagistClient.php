<?php

namespace BradTipper\CodeScanner\Services;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;

/**
 * Minimal client for the two public Packagist endpoints this module uses.
 */
class PackagistClient
{
    use Configurable;
    use Injectable;

    private const ADVISORY_URL = 'https://packagist.org/api/security-advisories/';

    private const METADATA_URL = 'https://repo.packagist.org/p2/%s.json';

    /**
     * Packagist asks API users to send a contact address in the User-Agent.
     *
     * @config
     */
    private static ?string $contact_email = null;

    /**
     * @config
     */
    private static int $timeout = 15;

    /**
     * Number of package names per advisory request, which keeps URLs a safe length.
     *
     * @config
     */
    private static int $batch_size = 40;

    private ?ClientInterface $client = null;

    public function setClient(ClientInterface $client): static
    {
        $this->client = $client;

        return $this;
    }

    /**
     * Advisories for all versions of the given packages.
     *
     * Any failed or malformed response throws, so that a partial result is never
     * mistaken for "no known vulnerabilities".
     *
     * @param string[] $names
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function getAdvisories(array $names): array
    {
        $advisories = [];
        $size = max(1, (int) static::config()->get('batch_size'));

        foreach (array_chunk($names, $size) as $batch) {
            $url = self::ADVISORY_URL . '?' . http_build_query(['packages' => $batch]);
            $data = $this->getJson($url);
            if ($data === null || !isset($data['advisories']) || !is_array($data['advisories'])) {
                throw new RuntimeException('Unexpected response from the Packagist advisory API');
            }
            $advisories = array_merge($advisories, $data['advisories']);
        }

        return $advisories;
    }

    /**
     * Tagged releases of a package, newest first.
     *
     * The response is "composer/2.0" minified: later entries omit unchanged keys,
     * so only per-release keys such as "version" can be read from every entry.
     *
     * @return array<int, array<string, mixed>>|null null if Packagist does not know the package
     */
    public function getReleases(string $name): ?array
    {
        $path = implode('/', array_map('rawurlencode', explode('/', $name)));
        $data = $this->getJson(sprintf(self::METADATA_URL, $path));
        if ($data === null) {
            return null;
        }
        if (!isset($data['packages'][$name]) || !is_array($data['packages'][$name])) {
            throw new RuntimeException('Unexpected metadata response from Packagist');
        }

        return $data['packages'][$name];
    }

    /**
     * @return array<string, mixed>|null null on a 404
     */
    private function getJson(string $url): ?array
    {
        $this->client ??= new Client();
        $agent = 'silverstripe-code-scanner';
        if ($email = static::config()->get('contact_email')) {
            $agent .= ' (mailto=' . $email . ')';
        }

        try {
            $response = $this->client->request('GET', $url, [
                'headers' => ['User-Agent' => $agent, 'Accept' => 'application/json'],
                'timeout' => (int) static::config()->get('timeout'),
                'http_errors' => false,
            ]);
        } catch (GuzzleException $e) {
            throw new RuntimeException('Could not reach Packagist: ' . $e->getMessage(), 0, $e);
        }

        if ($response->getStatusCode() === 404) {
            return null;
        }
        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException('Packagist returned HTTP ' . $response->getStatusCode());
        }

        $data = json_decode((string) $response->getBody(), true);
        if (!is_array($data)) {
            throw new RuntimeException('Packagist returned invalid JSON');
        }

        return $data;
    }
}
