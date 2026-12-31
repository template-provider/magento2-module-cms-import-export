<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model\Archive;

use TemplateProvider\CmsImportExport\Model\ImportExportException;
use ZipArchive;

/**
 * Reads from an archive that may come from anywhere: never more than the size it states, and only if that is allowed.
 */
readonly class OpenArchive
{
    public function __construct(
        private ZipArchive $zip,
        private int $maxContentBytes,
        private int $maxMediaBytes,
    ) {
    }

    /**
     * @throws ImportExportException
     */
    public function content(): string
    {
        $size = $this->size(ArchiveWriter::CONTENT_FILE);

        if (null === $size) {
            throw new ImportExportException(\sprintf('The archive does not contain %s.', ArchiveWriter::CONTENT_FILE));
        }

        $this->checkSize($size, $this->maxContentBytes, ArchiveWriter::CONTENT_FILE);
        $this->checkIntegrity(ArchiveWriter::CONTENT_FILE);

        return (string) $this->zip->getFromName(ArchiveWriter::CONTENT_FILE);
    }

    public function hasMedia(string $reference): bool
    {
        return null !== $this->size(ArchiveWriter::MEDIA_DIRECTORY . $reference);
    }

    /**
     * Reads all these files once, so that a damaged archive is noticed before anything is written.
     *
     * @param list<string> $references
     *
     * @throws ImportExportException
     */
    public function checkMedia(array $references): void
    {
        $names = array_map(
            static fn (string $reference): string => ArchiveWriter::MEDIA_DIRECTORY . $reference,
            $references,
        );
        $this->checkSize(array_sum(array_map($this->size(...), $names)), $this->maxMediaBytes, 'All media files');
        array_walk($names, $this->checkIntegrity(...));
    }

    /**
     * @return resource
     *
     * @throws ImportExportException
     */
    public function mediaStream(string $reference): mixed
    {
        return $this->stream(ArchiveWriter::MEDIA_DIRECTORY . $reference);
    }

    public function close(): void
    {
        $this->zip->close();
    }

    private function size(string $name): ?int
    {
        $stat = $this->zip->statName($name);

        return false === $stat ? null : $stat['size'];
    }

    /**
     * @throws ImportExportException
     */
    private function checkSize(int $size, int $limit, string $what): void
    {
        if ($size > $limit) {
            throw new ImportExportException(
                \sprintf('%s would take %d bytes when unpacked, only %d are allowed.', $what, $size, $limit),
            );
        }
    }

    /**
     * @throws ImportExportException
     */
    private function checkIntegrity(string $name): void
    {
        $stat = $this->zip->statName($name);
        $stream = $this->stream($name);
        $hash = hash_init('crc32b');

        if (false === $stat
            || $stat['size'] !== hash_update_stream($hash, $stream, $stat['size'] + 1)
            || $stat['crc'] !== hexdec(hash_final($hash))
        ) {
            throw new ImportExportException(\sprintf('%s in the archive is damaged.', $name));
        }
    }

    /**
     * @return resource
     *
     * @throws ImportExportException
     */
    private function stream(string $name): mixed
    {
        $stream = $this->zip->getStreamName($name);

        if (false === $stream) {
            throw new ImportExportException(\sprintf('%s in the archive cannot be read, is it encrypted?', $name));
        }

        return $stream;
    }
}
