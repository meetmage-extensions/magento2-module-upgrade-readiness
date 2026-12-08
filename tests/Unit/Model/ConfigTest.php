<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use MeetMage\UpgradeReadiness\Model\Config;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    /**
     * @param array<string,mixed> $values
     */
    private function config(array $values): Config
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(static fn (string $path) => $values[$path] ?? null);
        $scopeConfig->method('isSetFlag')->willReturnCallback(static fn (string $path) => !empty($values[$path]));
        return new Config($scopeConfig);
    }

    public function testDefaultsAndHttpsOnly(): void
    {
        $config = $this->config([Config::XML_PATH_FEED => 'http://insecure.example/feed.json']);
        $this->assertSame(Config::DEFAULT_FEED, $config->getReleaseFeedUrl());
        $this->assertSame(Config::DEFAULT_REPOSITORY, $config->getRepositoryUrl());
        $this->assertFalse($config->isExternalLookupAllowed());
    }

    public function testCustomRepositoryGetsTrailingSlash(): void
    {
        $config = $this->config([Config::XML_PATH_REPOSITORY => 'https://repo.example.com/p2', Config::XML_PATH_LOOKUPS => '1']);
        $this->assertSame('https://repo.example.com/p2/', $config->getRepositoryUrl());
        $this->assertTrue($config->isExternalLookupAllowed());
    }

    public function testIgnoredListSplitsLinesAndCommas(): void
    {
        $config = $this->config([Config::XML_PATH_IGNORED => "vendor/*\r\n\r\nAcme_Module, other/package "]);
        $this->assertSame(['vendor/*', 'Acme_Module', 'other/package'], $config->getIgnored());
    }
}
