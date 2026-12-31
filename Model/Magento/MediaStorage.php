<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model\Magento;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;

/**
 * Files below pub/media. Paths must come from MediaPath.
 */
class MediaStorage
{
    public function __construct(private readonly Filesystem $filesystem)
    {
    }

    public function exists(string $path): bool
    {
        return $this->filesystem->getDirectoryRead(DirectoryList::MEDIA)->isFile($path);
    }

    public function absolutePath(string $path): string
    {
        return $this->filesystem->getDirectoryRead(DirectoryList::MEDIA)->getAbsolutePath($path);
    }

    /**
     * Whoever looks at the file in the meantime sees the old or the new one, never a part of it.
     *
     * @param resource $source
     *
     * @throws FileSystemException
     */
    public function write(string $path, mixed $source): void
    {
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $parent = $directory->getDriver()->getParentDirectory($path);
        $temporary = \sprintf('%s/.%s.tmp', $parent, bin2hex(random_bytes(8)));

        try {
            $file = $directory->openFile($temporary);

            // the drivers of Magento cannot read from an archive
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged
            while (!\in_array($chunk = fread($source, 1024 * 1024), ['', false], true)) {
                $file->write($chunk);
            }

            $file->close();
            $directory->renameFile($temporary, $path);
        } catch (FileSystemException $exception) {
            $directory->delete($temporary);

            throw $exception;
        }
    }
}
