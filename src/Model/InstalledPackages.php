<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Model;

use Composer\InstalledVersions;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Installed Composer packages with their requirements, read from vendor/composer/installed.json.
 */
class InstalledPackages
{
    /**
     * @var File
     */
    private File $file;

    /**
     * @var Json
     */
    private Json $json;

    /**
     * @param File $file
     * @param Json $json
     */
    public function __construct(File $file, Json $json)
    {
        $this->file = $file;
        $this->json = $json;
    }

    /**
     * Package name => version, require and type (dev-only packages left out).
     *
     * @return array<string,array{version: string, require: array<string,string>, type: string}>
     */
    public function getPackages(): array
    {
        $path = $this->getInstalledJsonPath();
        if ($path === null) {
            return [];
        }
        try {
            $data = $this->json->unserialize($this->file->fileGetContents($path));
        } catch (FileSystemException | \InvalidArgumentException $e) {
            return [];
        }
        return is_array($data) ? $this->parse($data) : [];
    }

    /**
     * Parse installed.json (Composer 1 list or Composer 2 object).
     *
     * @param array<mixed> $data
     * @return array<string,array{version: string, require: array<string,string>, type: string}>
     */
    public function parse(array $data): array
    {
        $list = isset($data['packages']) && is_array($data['packages']) ? $data['packages'] : $data;
        $dev = array_flip(array_map('strval', (array) ($data['dev-package-names'] ?? [])));
        $result = [];
        foreach ($list as $package) {
            if (!is_array($package) || !isset($package['name']) || isset($dev[$package['name']])) {
                continue;
            }
            $require = [];
            foreach ((array) ($package['require'] ?? []) as $name => $constraint) {
                if (is_scalar($constraint)) {
                    $require[(string) $name] = (string) $constraint;
                }
            }
            $result[strtolower((string) $package['name'])] = [
                'version' => ltrim((string) ($package['version'] ?? ''), 'v'),
                'require' => $require,
                'type' => (string) ($package['type'] ?? ''),
            ];
        }
        ksort($result);
        return $result;
    }

    /**
     * Location of installed.json, next to Composer's runtime API class.
     *
     * @return string|null
     */
    private function getInstalledJsonPath(): ?string
    {
        if (!class_exists(InstalledVersions::class)) {
            return null;
        }
        $class = (string) (new \ReflectionClass(InstalledVersions::class))->getFileName();
        try {
            $path = $this->file->getParentDirectory($class) . '/installed.json';
            return $this->file->isExists($path) ? $path : null;
        } catch (FileSystemException $e) {
            return null;
        }
    }
}
