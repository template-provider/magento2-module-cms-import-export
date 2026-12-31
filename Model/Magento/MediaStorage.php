<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model\Magento;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Throwable;

/**
 * Files below pub/media. Paths must come from MediaPath.
 */
class MediaStorage
{
    /** @var array<string, null|string> copies of the old files by the path of the new one, null if there was none */
    private array $backups = [];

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
     * Whoever looks at the file in the meantime sees the old or the new one, never a part of it. After the last file
     * either keep() or undo() has to follow.
     *
     * @param resource $source
     *
     * @throws Throwable
     */
    public function write(string $path, mixed $source): void
    {
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $temporary = $this->temporaryPath($directory, $path);
        $backup = $directory->isExist($path) ? $this->temporaryPath($directory, $path) : null;

        try {
            $file = $directory->openFile($temporary);

            // the drivers of Magento cannot read from an archive
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged
            while (!\in_array($chunk = fread($source, 1024 * 1024), ['', false], true)) {
                $file->write($chunk);
            }

            $file->close();

            if (null !== $backup) {
                $directory->copyFile($path, $backup);
                $mode = $directory->stat($path)['mode'] ?? null;
                $directory->changePermissions($backup, \is_int($mode) ? $mode & 0o777 : 0o660);
            }

            $this->backups[$path] = $backup;
            $directory->renameFile($temporary, $path);
        } catch (Throwable $exception) {
            $directory->delete($temporary);

            if (null !== $backup && !isset($this->backups[$path])) {
                $directory->delete($backup);
            }

            throw $exception;
        }
    }

    /**
     * Makes all writes since the last call permanent.
     *
     * @return list<string> warnings
     */
    public function keep(): array
    {
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $warnings = [];

        foreach (array_filter($this->backups, is_string(...)) as $backup) {
            try {
                $directory->delete($backup);
            } catch (Throwable $exception) {
                $warnings[] = 'Everything is saved, but a temporary file stays: ' . $exception->getMessage();
            }
        }

        $this->backups = [];

        return $warnings;
    }

    /**
     * Puts all files back that have been written since the last call.
     *
     * @return list<string> paths for which that is not possible
     */
    public function undo(): array
    {
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $failed = [];

        foreach ($this->backups as $path => $backup) {
            try {
                null === $backup ? $directory->delete($path) : $directory->renameFile($backup, $path);
            } catch (Throwable) {
                $failed[] = $path;
            }
        }

        $this->backups = [];

        return $failed;
    }

    private function temporaryPath(WriteInterface $directory, string $path): string
    {
        return \sprintf('%s/.%s.tmp', $directory->getDriver()->getParentDirectory($path), bin2hex(random_bytes(8)));
    }
}
