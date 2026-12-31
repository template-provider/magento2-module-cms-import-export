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
        foreach ($media as $file) {
            // ZipArchive notices it only at the end and does not say which file it is
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.DiscouragedWithAlternative
            if (!is_readable($file)) {
                throw new ImportExportException(\sprintf('%s cannot be read.', $file));
            }
        }

        $zip = new ZipArchive();
        $complete = true === $zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL)
            && $zip->addFromString(self::CONTENT_FILE, $content);

        foreach ($media as $reference => $file) {
            $complete = $complete && $zip->addFile($file, self::MEDIA_DIRECTORY . $reference);
        }

        // the archive contains content that is not published yet
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged
        $umask = umask(0o117);

        try {
            // only now the files are read and the archive is written
            $complete = $complete && $zip->close();
        } finally {
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged
            umask($umask);
        }

        if (!$complete) {
            throw new ImportExportException(\sprintf('%s cannot be written.', $path));
        }
    }
}
