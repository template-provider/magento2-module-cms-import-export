<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model;

use TemplateProvider\CmsImportExport\Model\Archive\ArchiveFormat;
use TemplateProvider\CmsImportExport\Model\Archive\ArchiveReader;
use TemplateProvider\CmsImportExport\Model\Archive\OpenArchive;
use TemplateProvider\CmsImportExport\Model\Magento\CmsStorage;
use TemplateProvider\CmsImportExport\Model\Magento\MediaStorage;
use Throwable;

class Importer
{
    public function __construct(
        private readonly ArchiveReader $archiveReader,
        private readonly ArchiveFormat $archiveFormat,
        private readonly Planner $planner,
        private readonly CmsStorage $cmsStorage,
        private readonly MediaReferences $mediaReferences,
        private readonly MediaPath $mediaPath,
        private readonly MediaStorage $mediaStorage,
    ) {
    }

    /**
     * Imports the archive completely or, if it throws, nothing of it.
     *
     * @param string $path of the archive
     * @param bool $dryRun only say what would happen
     *
     * @throws Throwable
     */
    public function import(string $path, ImportMode $cmsMode, ImportMode $mediaMode, bool $dryRun): ImportResult
    {
        $archive = $this->archiveReader->open($path);

        try {
            $entries = $this->planner->plan($this->archiveFormat->decode($archive->content()), $cmsMode);
            [$media, $warnings] = $this->planMedia($entries, $archive, $mediaMode);
            $archive->checkMedia(array_values($media));

            $saved = array_values(array_filter($entries, static fn (PlannedEntry $entry): bool => $entry->isSaved()));

            if ($dryRun) {
                $this->cmsStorage->tryOut($saved);
            } else {
                array_push($warnings, ...$this->save($saved, $media, $archive));
            }

            return new ImportResult($entries, array_keys($media), array_merge(
                $warnings,
                ...array_map(static fn (PlannedEntry $entry): array => $entry->warnings, $entries),
            ));
        } finally {
            $archive->close();
        }
    }

    /**
     * @param list<PlannedEntry> $entries
     * @param array<string, string> $media
     *
     * @return list<string> warnings
     *
     * @throws Throwable
     */
    private function save(array $entries, array $media, OpenArchive $archive): array
    {
        try {
            $warnings = $this->cmsStorage->save($entries, function () use ($media, $archive): void {
                foreach ($media as $path => $reference) {
                    $this->mediaStorage->write($path, $archive->mediaStream($reference));
                }
            });
        } catch (Throwable $exception) {
            $failed = $this->mediaStorage->undo();

            throw [] === $failed ? $exception : new ImportExportException(\sprintf(
                '%s These media files could not be restored: %s.',
                $exception->getMessage(),
                implode(', ', $failed),
            ), previous: $exception);
        }

        return array_merge($warnings, $this->mediaStorage->keep());
    }

    /**
     * @param list<PlannedEntry> $entries
     *
     * @return array{array<string, string>, list<string>} the names in the archive by path below pub/media, and warnings
     */
    private function planMedia(array $entries, OpenArchive $archive, ImportMode $mode): array
    {
        $media = [];
        $warnings = [];

        foreach (ImportMode::None === $mode ? [] : $entries as $planned) {
            $references = $planned->isSaved() ? $this->mediaReferences->find($planned->entry->content()) : [];

            foreach ($references as $reference) {
                $path = $this->mediaPath->resolve($reference);
                $exists = null !== $path && $this->mediaStorage->exists($path);

                if ($exists && (ImportMode::Skip === $mode || !$archive->hasMedia($reference))) {
                    continue;
                }

                if (null !== $path && $archive->hasMedia($reference)) {
                    $media[$path] = $reference;

                    continue;
                }

                $warnings[] = \sprintf(
                    null === $path
                        ? '%s: %s is not a media file that may be imported.'
                        : '%s: %s is neither in the archive nor in this shop.',
                    $planned->entry->name(),
                    $reference,
                );
            }
        }

        return [$media, $warnings];
    }
}
