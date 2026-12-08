<?php
declare(strict_types=1);

namespace MeetMage\UpgradeReadiness\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Modules that live in app/code (custom code, not installed with Composer).
 */
class LocalModules
{
    /**
     * @var ComponentRegistrarInterface
     */
    private ComponentRegistrarInterface $registrar;

    /**
     * @var DirectoryList
     */
    private DirectoryList $directoryList;

    /**
     * @var File
     */
    private File $file;

    /**
     * @var Json
     */
    private Json $json;

    /**
     * @param ComponentRegistrarInterface $registrar
     * @param DirectoryList $directoryList
     * @param File $file
     * @param Json $json
     */
    public function __construct(
        ComponentRegistrarInterface $registrar,
        DirectoryList $directoryList,
        File $file,
        Json $json
    ) {
        $this->registrar = $registrar;
        $this->directoryList = $directoryList;
        $this->file = $file;
        $this->json = $json;
    }

    /**
     * Modules in app/code with their composer.json requirements (null when there is no composer.json).
     *
     * @return array<int,array{module: string, path: string, require: array<string,string>|null, version: string}>
     */
    public function getModules(): array
    {
        $root = rtrim(str_replace('\\', '/', $this->directoryList->getRoot()), '/') . '/';
        $result = [];
        foreach ($this->registrar->getPaths(ComponentRegistrar::MODULE) as $module => $path) {
            $path = str_replace('\\', '/', (string) $path);
            if (!str_contains($path, '/app/code/')) {
                continue;
            }
            $composer = $this->readComposer($path . '/composer.json');
            $require = null;
            if ($composer !== null) {
                $require = [];
                foreach ((array) ($composer['require'] ?? []) as $name => $constraint) {
                    if (is_scalar($constraint)) {
                        $require[(string) $name] = (string) $constraint;
                    }
                }
            }
            $result[] = [
                'module' => (string) $module,
                'path' => str_starts_with($path, $root) ? substr($path, strlen($root)) : $path,
                'require' => $require,
                'version' => is_array($composer) ? (string) ($composer['version'] ?? '') : '',
            ];
        }
        usort($result, static fn (array $a, array $b): int => strcmp($a['module'], $b['module']));
        return $result;
    }

    /**
     * Decode a composer.json file, or null when missing or invalid.
     *
     * @param string $path
     * @return array<mixed>|null
     */
    private function readComposer(string $path): ?array
    {
        try {
            if (!$this->file->isExists($path)) {
                return null;
            }
            $data = $this->json->unserialize($this->file->fileGetContents($path));
        } catch (FileSystemException | \InvalidArgumentException $e) {
            return null;
        }
        return is_array($data) ? $data : null;
    }
}
