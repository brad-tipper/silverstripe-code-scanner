<?php

namespace BradTipper\CodeScanner\Tests;

use BradTipper\CodeScanner\Services\VersionAnalyser;
use SilverStripe\Dev\SapphireTest;

class VersionAnalyserTest extends SapphireTest
{
    protected $usesDatabase = false;

    public function testMatchAdvisories(): void
    {
        $advisories = [
            ['advisoryId' => 'a', 'affectedVersions' => '>=1.0.0,<1.2.0|>=2.0.0,<2.0.5'],
            ['advisoryId' => 'b', 'affectedVersions' => '<0.5'],
        ];
        $analyser = VersionAnalyser::create();

        $this->assertSame(['a'], array_column($analyser->matchAdvisories('v1.1.9', $advisories), 'advisoryId'));
        $this->assertSame(['a'], array_column($analyser->matchAdvisories('2.0.4', $advisories), 'advisoryId'));
        $this->assertSame([], $analyser->matchAdvisories('1.2.0', $advisories));
    }

    public function testUnreadableConstraintIsNotDismissed(): void
    {
        $analyser = VersionAnalyser::create();

        $this->assertCount(1, $analyser->matchAdvisories('1.0.0', [['affectedVersions' => 'not a constraint']]));
        $this->assertCount(1, $analyser->matchAdvisories('1.0.0', [[]]));
    }

    public function testDevVersionsAreNotComparable(): void
    {
        $analyser = VersionAnalyser::create();

        $this->assertFalse($analyser->isComparable('dev-main'));
        $this->assertFalse($analyser->isComparable('2.x-dev'));
        $this->assertTrue($analyser->isComparable('v5.4.1'));
        $this->assertTrue($analyser->isComparable('2.0.0-beta1'));
    }

    public function testAnalyseReleases(): void
    {
        $releases = array_map(
            fn (string $v) => ['version' => $v],
            ['3.0.0-rc1', '2.1.0', '1.10.0', '1.9.0', '1.2.0', '1.1.0']
        );
        $result = VersionAnalyser::create()->analyseReleases('1.1.0', $releases, [['affectedVersions' => '<1.9.0']]);

        $this->assertSame('2.1.0', $result['latest']);
        $this->assertSame('1.10.0', $result['latestInMajor']);
        $this->assertSame('1.9.0', $result['safeVersion']);
        $this->assertTrue($result['outdated']);
    }

    public function testCurrentVersionIsNotOutdated(): void
    {
        $result = VersionAnalyser::create()->analyseReleases('v2.1.0', [['version' => '2.1.0']], []);

        $this->assertFalse($result['outdated']);
        $this->assertNull($result['safeVersion']);
    }
}
