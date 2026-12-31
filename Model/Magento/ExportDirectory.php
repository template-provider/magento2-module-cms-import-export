<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model\Magento;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\DriverInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;

/**
 * The directory where archives are written to and read from.
 */
class ExportDirectory
{
    private const string PATH = 'cms-import-export/export';

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly DateTime $dateTime,
    ) {
    }

    /**
     * @throws FileSystemException
     */
    public function newArchive(): string
    {
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);

        if (!$directory->isExist(self::PATH)) {
            $directory->create(self::PATH);
            // archives contain content that is not published yet
            $directory->changePermissions(self::PATH, DriverInterface::WRITEABLE_DIRECTORY_MODE);
        }

        $name = 'cms_' . $this->dateTime->date('Ymd_His');
        $path = \sprintf('%s/%s.zip', self::PATH, $name);

        // several exports within a second
        $number = 1;

        while ($directory->isExist($path)) {
            ++$number;
            $path = \sprintf('%s/%s_%d.zip', self::PATH, $name, $number);
        }

        return $directory->getAbsolutePath($path);
    }

    /**
     * @param string $fileName relative to this directory
     */
    public function path(string $fileName): string
    {
        $directory = $this->filesystem->getDirectoryRead(DirectoryList::VAR_DIR);

        return $directory->getAbsolutePath(self::PATH) . '/' . $fileName;
    }
}
