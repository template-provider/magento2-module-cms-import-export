<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model\Archive;

use TemplateProvider\CmsImportExport\Model\ImportExportException;
use ZipArchive;

class ArchiveWriter
{
    public const string CONTENT_FILE = 'cms.json';

    public const string MEDIA_DIRECTORY = 'media/';

    /**
     * @param string $path must not exist yet
     * @param array<string, string> $media absolute paths by the reference in the content
     *
     * @throws ImportExportException
     */
    public function write(string $path, string $content, array $media): void
    {
        $zip = new ZipArchive();
        $complete = true === $zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL)
            && $zip->addFromString(self::CONTENT_FILE, $content);

        foreach ($media as $reference => $file) {
            $complete = $complete && $zip->addFile($file, self::MEDIA_DIRECTORY . $reference);
        }

        // only now the files are read and the archive is written
        if (!$complete || !$zip->close()) {
            throw new ImportExportException(\sprintf('%s cannot be written.', $path));
        }
    }
}
