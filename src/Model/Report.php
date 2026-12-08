<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Model;

/**
 * Upgrade readiness report for one target Magento + PHP version.
 */
class Report
{
    public const VERDICT_READY = 'ready';
    public const VERDICT_UPDATES = 'updates';
    public const VERDICT_BLOCKED = 'blocked';

    /**
     * @var array<string,string>
     */
    private array $meta;

    /**
     * @var PackageResult[]
     */
    private array $results;

    /**
     * @param array<string,string> $meta current_magento, current_php, target_magento, target_php, generated_at
     * @param PackageResult[] $results
     */
    public function __construct(array $meta, array $results)
    {
        $this->meta = $meta;
        usort($results, static function (PackageResult $a, PackageResult $b): int {
            $order = array_flip(Status::ORDER);
            return [$order[$a->getStatus()] ?? 99, $a->getAbandoned() === '' ? 1 : 0, $a->getName()]
                <=> [$order[$b->getStatus()] ?? 99, $b->getAbandoned() === '' ? 1 : 0, $b->getName()];
        });
        $this->results = $results;
    }

    /**
     * Report metadata value.
     *
     * @param string $key
     * @return string
     */
    public function get(string $key): string
    {
        return $this->meta[$key] ?? '';
    }

    /**
     * All results, worst first.
     *
     * @return PackageResult[]
     */
    public function getResults(): array
    {
        return $this->results;
    }

    /**
     * Number of results per status.
     *
     * @return array<string,int>
     */
    public function getCounts(): array
    {
        $counts = array_fill_keys(Status::ORDER, 0);
        foreach ($this->results as $result) {
            $counts[$result->getStatus()] = ($counts[$result->getStatus()] ?? 0) + 1;
        }
        return $counts;
    }

    /**
     * Number of abandoned packages.
     *
     * @return int
     */
    public function getAbandonedCount(): int
    {
        return count(array_filter($this->results, static fn (PackageResult $r): bool => $r->getAbandoned() !== ''));
    }

    /**
     * Share of extensions that work on the target without any change, 0-100.
     *
     * @return int
     */
    public function getScore(): int
    {
        if (!$this->results) {
            return 100;
        }
        return (int) floor(100 * $this->getCounts()[Status::READY] / count($this->results));
    }

    /**
     * Overall verdict: ready, updates or blocked.
     *
     * @return string
     */
    public function getVerdict(): string
    {
        $counts = $this->getCounts();
        if ($counts[Status::BLOCKED] > 0) {
            return self::VERDICT_BLOCKED;
        }
        if ($counts[Status::READY] < count($this->results)) {
            return self::VERDICT_UPDATES;
        }
        return self::VERDICT_READY;
    }

    /**
     * Plain data for caching and JSON output.
     *
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        return [
            'meta' => $this->meta,
            'verdict' => $this->getVerdict(),
            'score' => $this->getScore(),
            'counts' => $this->getCounts(),
            'results' => array_map(static fn (PackageResult $r): array => $r->toArray(), $this->results),
        ];
    }
}
