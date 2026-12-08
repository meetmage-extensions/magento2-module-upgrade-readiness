<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Test\Unit\Model;

use MeetMage\UpgradeReadiness\Model\Analyzer;
use MeetMage\UpgradeReadiness\Model\CompatibilityChecker;
use MeetMage\UpgradeReadiness\Model\PackageResult;
use MeetMage\UpgradeReadiness\Model\Report;
use MeetMage\UpgradeReadiness\Model\Status;
use MeetMage\UpgradeReadiness\Model\VersionMatcher;
use PHPUnit\Framework\TestCase;

class AnalyzerTest extends TestCase
{
    use FixturesTrait;

    private Analyzer $analyzer;

    protected function setUp(): void
    {
        $matcher = new VersionMatcher();
        $this->analyzer = new Analyzer(new CompatibilityChecker($matcher), $matcher);
    }

    /**
     * @param string $version
     * @param array<string,string> $require
     * @param string $abandoned
     * @return array{version: string, require: array<string,string>, type: string, abandoned: string}
     */
    private function published(string $version, array $require, string $abandoned = ''): array
    {
        return ['version' => $version, 'require' => $require, 'type' => 'magento2-module', 'abandoned' => $abandoned];
    }

    /**
     * @param string $version
     * @param array<string,string> $require
     * @return array{version: string, require: array<string,string>, type: string}
     */
    private function installed(string $version, array $require): array
    {
        return ['version' => $version, 'require' => $require, 'type' => 'magento2-module'];
    }

    private function report(): Report
    {
        $old = ['magento/framework' => '^102.0'];
        $new = ['magento/framework' => '^103.0', 'php' => '>=8.1'];
        $packages = [
            'acme/ready' => $this->installed('1.2.0', $new),
            'acme/needs-update' => $this->installed('1.0.0', $old),
            'acme/blocked' => $this->installed('3.0.0', $old),
            'acme/private' => $this->installed('2.0.0', $old),
            'acme/private-ok' => $this->installed('2.0.0', $new),
            'acme/abandoned' => $this->installed('1.0.0', $new),
            'magento/module-catalog' => $this->installed('104.0.7', []),
            'guzzlehttp/guzzle' => ['version' => '7.9.0', 'require' => ['php' => '^7.2.5 || ^8.0'], 'type' => 'library'],
            'ignored/thing' => $this->installed('1.0.0', $old),
            'monolog/monolog' => ['version' => '3.6.0', 'require' => ['magento/framework' => '*'], 'type' => 'library'],
        ];
        $remote = [
            'acme/ready' => [$this->published('1.3.0', $new), $this->published('1.2.0', $new)],
            'acme/needs-update' => [
                $this->published('2.0.0', $new),
                $this->published('1.5.0', $new),
                $this->published('1.0.0', $old),
            ],
            'acme/blocked' => [$this->published('3.1.0', $old + ['php' => '~8.1.0']), $this->published('3.0.0', $old)],
            'acme/abandoned' => [$this->published('1.0.0', $new, 'acme/replacement')],
        ];
        $modules = [
            ['module' => 'Acme_Custom', 'path' => 'app/code/Acme/Custom', 'require' => null, 'version' => ''],
            ['module' => 'Acme_Good', 'path' => 'app/code/Acme/Good', 'require' => $new, 'version' => '1.0.0'],
            ['module' => 'Acme_Old', 'path' => 'app/code/Acme/Old', 'require' => $old, 'version' => '1.0.0'],
            ['module' => 'Magento_Patched', 'path' => 'app/code/Magento/Patched', 'require' => null, 'version' => ''],
        ];
        return $this->analyzer->analyse(
            $packages,
            $modules,
            $this->target(),
            static fn (string $name): ?array => $remote[$name] ?? null,
            ['ignored/*'],
            ['current_magento' => '2.4.7']
        );
    }

    /**
     * @return array<string,PackageResult>
     */
    private function byName(Report $report): array
    {
        $result = [];
        foreach ($report->getResults() as $item) {
            $result[$item->getName()] = $item;
        }
        return $result;
    }

    public function testStatusPerPackage(): void
    {
        $results = $this->byName($this->report());

        $this->assertSame(
            ['Acme_Custom', 'Acme_Good', 'Acme_Old', 'acme/abandoned', 'acme/blocked', 'acme/needs-update',
                'acme/private', 'acme/private-ok', 'acme/ready'],
            $this->sorted(array_keys($results))
        );

        $this->assertSame(Status::READY, $results['acme/ready']->getStatus());
        $this->assertSame('1.3.0', $results['acme/ready']->getRecommended(), 'newer compatible version is mentioned');

        $this->assertSame(Status::UPDATE, $results['acme/needs-update']->getStatus());
        $this->assertSame('2.0.0', $results['acme/needs-update']->getRecommended(), 'newest compatible version');
        $this->assertSame('composer require acme/needs-update:^2.0.0 --no-update', $results['acme/needs-update']->getCommand());

        $this->assertSame(Status::BLOCKED, $results['acme/blocked']->getStatus());
        $this->assertContains('php ~8.1.0 (target PHP 8.4)', $results['acme/blocked']->getConflicts());
        $this->assertSame('3.1.0', $results['acme/blocked']->getLatest());

        $this->assertSame(Status::VENDOR, $results['acme/private']->getStatus());
        $this->assertSame(Status::READY, $results['acme/private-ok']->getStatus());

        $this->assertSame('acme/replacement', $results['acme/abandoned']->getAbandoned());
        $this->assertTrue($results['acme/abandoned']->needsAction());

        $this->assertSame(Status::REVIEW, $results['Acme_Custom']->getStatus());
        $this->assertSame(Status::READY, $results['Acme_Good']->getStatus());
        $this->assertSame(Status::REVIEW, $results['Acme_Old']->getStatus());
        $this->assertNotEmpty($results['Acme_Old']->getConflicts());
    }

    /**
     * @param string[] $names
     * @return string[]
     */
    private function sorted(array $names): array
    {
        sort($names);
        return $names;
    }

    public function testCoreLibrariesAndIgnoredPackagesAreLeftOut(): void
    {
        $results = $this->byName($this->report());
        foreach (['magento/module-catalog', 'guzzlehttp/guzzle', 'ignored/thing', 'monolog/monolog', 'Magento_Patched']
            as $name) {
            $this->assertArrayNotHasKey($name, $results, $name);
        }
    }

    public function testReportSummary(): void
    {
        $report = $this->report();

        $this->assertSame(Report::VERDICT_BLOCKED, $report->getVerdict());
        $this->assertSame('acme/blocked', $report->getResults()[0]->getName(), 'worst first');
        $this->assertSame(
            [Status::BLOCKED => 1, Status::VENDOR => 1, Status::REVIEW => 2, Status::UPDATE => 1, Status::READY => 4],
            $report->getCounts()
        );
        $this->assertSame(44, $report->getScore());
        $this->assertSame(1, $report->getAbandonedCount());
        $this->assertSame('2.4.9', $report->get('target_magento'));
        $this->assertSame('8.4', $report->get('target_php'));
        $this->assertSame('2.4.7', $report->get('current_magento'));
    }

    public function testReadyVerdictWhenNothingToDo(): void
    {
        $report = $this->analyzer->analyse(
            ['acme/ready' => $this->installed('1.0.0', ['magento/framework' => '^103.0'])],
            [],
            $this->target(),
            static fn (): ?array => null
        );
        $this->assertSame(Report::VERDICT_READY, $report->getVerdict());
        $this->assertSame(100, $report->getScore());
    }

    public function testPackageWithoutLimitsGetsANote(): void
    {
        $report = $this->analyzer->analyse(
            ['acme/loose' => $this->installed('1.0.0', ['magento/module-unknown' => '*'])],
            [],
            $this->target(),
            static fn (): ?array => null
        );
        $result = $report->getResults()[0];
        $this->assertSame(Status::READY, $result->getStatus());
        $this->assertStringContainsString('no Magento or PHP version limits', $result->getNote());
    }

    public function testPackagesPulledInByMagentoAreLeftOut(): void
    {
        $report = $this->analyzer->analyse(
            [
                'magento/module-payment-services' => $this->installed('100.4.9', ['vendor/bundled' => '^4.0']),
                'vendor/bundled' => $this->installed('4.8.0', ['vendor/bundled-core' => '^4.0', 'magento/framework' => '*']),
                'vendor/bundled-core' => $this->installed('4.8.0', ['magento/framework' => '^102.0']),
                'acme/own' => $this->installed('1.0.0', ['vendor/bundled-core' => '^4.0', 'magento/framework' => '^103.0']),
            ],
            [],
            $this->target(),
            static fn (): ?array => null
        );
        $names = array_map(static fn (PackageResult $r): string => $r->getName(), $report->getResults());
        $this->assertSame(['acme/own'], $names);
    }
}
