<?php

namespace BradTipper\CodeScanner\Tests;

use BradTipper\CodeScanner\Control\ApiController;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\FunctionalTest;

class ApiControllerTest extends FunctionalTest
{
    private const TOKEN = 'test-token-0123456789-abcdefghij';

    protected $usesDatabase = true;

    public function testDisabledByDefault(): void
    {
        Config::modify()->set(ApiController::class, 'token', self::TOKEN);

        $this->assertSame(404, $this->call(self::TOKEN)->getStatusCode());
    }

    public function testShortTokenKeepsApiOff(): void
    {
        $this->enable('short');

        $this->assertSame(404, $this->call('short')->getStatusCode());
    }

    public function testRequiresCorrectToken(): void
    {
        $this->enable(self::TOKEN);

        $this->assertSame(401, $this->call(null)->getStatusCode());
        $this->assertSame(401, $this->call('wrong')->getStatusCode());
        $this->assertSame(
            401,
            $this->get('code-scanner/api?token=' . self::TOKEN)->getStatusCode()
        );
    }

    public function testBothHeadersWork(): void
    {
        $this->enable(self::TOKEN);

        $response = $this->call(self::TOKEN);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('no-store', $response->getHeader('Cache-Control'));
        $this->assertArrayHasKey('packages', json_decode($response->getBody(), true));

        $response = $this->get('code-scanner/api', null, ['X-Api-Token' => self::TOKEN]);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testPostIsRejected(): void
    {
        $this->enable(self::TOKEN);

        $response = $this->post('code-scanner/api', [], ['X-Api-Token' => self::TOKEN]);
        $this->assertSame(405, $response->getStatusCode());
    }

    private function enable(string $token): void
    {
        Config::modify()->set(ApiController::class, 'enabled', true);
        Config::modify()->set(ApiController::class, 'token', $token);
    }

    private function call(?string $token)
    {
        $headers = $token === null ? [] : ['Authorization' => 'Bearer ' . $token];

        return $this->get('code-scanner/api', null, $headers);
    }
}
