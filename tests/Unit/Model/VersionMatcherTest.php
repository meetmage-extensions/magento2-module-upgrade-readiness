<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Test\Unit\Model;

use MeetMage\UpgradeReadiness\Model\VersionMatcher;
use PHPUnit\Framework\TestCase;

class VersionMatcherTest extends TestCase
{
    private VersionMatcher $matcher;

    protected function setUp(): void
    {
        $this->matcher = new VersionMatcher();
    }

    public function testStability(): void
    {
        $this->assertTrue($this->matcher->isStable('1.2.3'));
        $this->assertTrue($this->matcher->isStable('2.4.8-p3'));
        $this->assertFalse($this->matcher->isStable('2.0.0-beta1'));
        $this->assertFalse($this->matcher->isStable('2.4.9-RC1'));
        $this->assertFalse($this->matcher->isStable('dev-main'));
    }

    public function testIntersectsExactVersionWithConstraint(): void
    {
        $this->assertTrue($this->matcher->intersects('103.0.9', '^103.0'));
        $this->assertTrue($this->matcher->intersects('103.0.9', '^101.0|^102.0|^103.0'));
        $this->assertFalse($this->matcher->intersects('103.0.9', '^102.0'));
        $this->assertFalse($this->matcher->intersects('103.0.9', '~103.0.0,<103.0.5'));
    }

    public function testIntersectsTwoRanges(): void
    {
        $this->assertTrue($this->matcher->intersects('^3.6', '^2 || ^3'));
        $this->assertFalse($this->matcher->intersects('^3.6', '^1.17|^2.0'));
        $this->assertTrue($this->matcher->intersects('^3.6', 'not a constraint ~~'), 'unparseable is not a conflict');
    }

    public function testAllowsPhp(): void
    {
        $this->assertTrue($this->matcher->allowsPhp('~8.3.0||~8.4.0', '8.4'));
        $this->assertFalse($this->matcher->allowsPhp('~8.1.0||~8.2.0', '8.4'));
        $this->assertTrue($this->matcher->allowsPhp('>=7.4', '8.4'));
        $this->assertTrue($this->matcher->allowsPhp('>=8.2 <8.6', '8.5'));
        $this->assertFalse($this->matcher->allowsPhp('>=8.2 <8.4', '8.4'));
        $this->assertTrue($this->matcher->allowsPhp('*', '8.4'));
    }
}
