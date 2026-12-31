<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model\Archive;

use TemplateProvider\CmsImportExport\Model\ImportExportException;
use ZipArchive;

/**
 * Opens archives. Nothing is ever extracted to disk: neither the names of the files in the archive nor links decide
 * where something is written.
 */
class ArchiveReader
{
    /**
     * The limits stand in di.xml.
     */
    public function __construct(
        private readonly int $maxContentBytes,
        private readonly int $maxMediaBytes,
    ) {
    }

    /**
     * @throws ImportExportException
     */
    public function open(string $path): OpenArchive
    {
        $zip = new ZipArchive();

        if (true !== $zip->open($path, ZipArchive::RDONLY)) {
            throw new ImportExportException(\sprintf('%s is not a readable ZIP archive.', $path));
        }

        return new OpenArchive($zip, $this->maxContentBytes, $this->maxMediaBytes);
    }
}
