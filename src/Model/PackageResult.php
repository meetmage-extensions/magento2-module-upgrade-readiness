<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Model;

/**
 * Result for one installed extension, theme or custom module.
 */
class PackageResult
{
    public const SOURCE_COMPOSER = 'composer';
    public const SOURCE_APP_CODE = 'app-code';

    /**
     * @var array{name: string, source: string, installed: string, status: string, recommended: string,
     *     latest: string, conflicts: string[], abandoned: string, note: string, path: string}
     */
    private array $data;

    /**
     * @param array<string,mixed> $data
     */
    public function __construct(array $data)
    {
        $conflicts = $data['conflicts'] ?? [];
        $this->data = [
            'name' => (string) ($data['name'] ?? ''),
            'source' => (string) ($data['source'] ?? self::SOURCE_COMPOSER),
            'installed' => (string) ($data['installed'] ?? ''),
            'status' => (string) ($data['status'] ?? Status::READY),
            'recommended' => (string) ($data['recommended'] ?? ''),
            'latest' => (string) ($data['latest'] ?? ''),
            'conflicts' => array_values(array_map('strval', is_array($conflicts) ? $conflicts : [])),
            'abandoned' => (string) ($data['abandoned'] ?? ''),
            'note' => (string) ($data['note'] ?? ''),
            'path' => (string) ($data['path'] ?? ''),
        ];
    }

    /**
     * Composer package name, or the module name for app/code modules.
     *
     * @return string
     */
    public function getName(): string
    {
        return $this->data['name'];
    }

    /**
     * Where it is installed from: composer or app-code.
     *
     * @return string
     */
    public function getSource(): string
    {
        return $this->data['source'];
    }

    /**
     * Installed version (empty for app/code modules without one).
     *
     * @return string
     */
    public function getInstalled(): string
    {
        return $this->data['installed'];
    }

    /**
     * One of the Status constants.
     *
     * @return string
     */
    public function getStatus(): string
    {
        return $this->data['status'];
    }

    /**
     * Version to update to (status "update"), or a newer compatible version for ready packages.
     *
     * @return string
     */
    public function getRecommended(): string
    {
        return $this->data['recommended'];
    }

    /**
     * Newest stable version published on Packagist.
     *
     * @return string
     */
    public function getLatest(): string
    {
        return $this->data['latest'];
    }

    /**
     * Requirements that clash with the target, e.g. "magento/framework ^102.0 (Magento 2.4.9 has 103.0.9)".
     *
     * @return string[]
     */
    public function getConflicts(): array
    {
        return $this->data['conflicts'];
    }

    /**
     * Empty when maintained; "yes" or the suggested replacement package when abandoned.
     *
     * @return string
     */
    public function getAbandoned(): string
    {
        return $this->data['abandoned'];
    }

    /**
     * Extra plain-English note.
     *
     * @return string
     */
    public function getNote(): string
    {
        return $this->data['note'];
    }

    /**
     * Relative path for app/code modules.
     *
     * @return string
     */
    public function getPath(): string
    {
        return $this->data['path'];
    }

    /**
     * Whether this needs any action before or during the upgrade.
     *
     * @return bool
     */
    public function needsAction(): bool
    {
        return $this->data['status'] !== Status::READY || $this->data['abandoned'] !== '';
    }

    /**
     * Composer command that moves the package to the recommended version.
     *
     * @return string
     */
    public function getCommand(): string
    {
        if ($this->data['source'] !== self::SOURCE_COMPOSER || $this->data['recommended'] === '') {
            return '';
        }
        $version = ltrim($this->data['recommended'], 'v');
        return sprintf('composer require %s:^%s --no-update', $this->data['name'], $version);
    }

    /**
     * Plain data for caching and JSON output.
     *
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        return $this->data;
    }
}
