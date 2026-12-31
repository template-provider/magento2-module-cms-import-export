<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model;

use JsonException;
use Magento\Cms\Model\Block;
use Magento\Cms\Model\Page;
use Magento\Framework\Exception\FileSystemException;
use TemplateProvider\CmsImportExport\Model\Archive\ArchiveFormat;
use TemplateProvider\CmsImportExport\Model\Archive\ArchiveWriter;
use TemplateProvider\CmsImportExport\Model\Magento\CmsStorage;
use TemplateProvider\CmsImportExport\Model\Magento\ExportDirectory;
use TemplateProvider\CmsImportExport\Model\Magento\MediaStorage;
use TemplateProvider\CmsImportExport\Model\Magento\Themes;

class Exporter
{
    public function __construct(
        private readonly CmsStorage $cmsStorage,
        private readonly StoreViews $storeViews,
        private readonly Themes $themes,
        private readonly MediaReferences $mediaReferences,
        private readonly MediaPath $mediaPath,
        private readonly MediaStorage $mediaStorage,
        private readonly ArchiveFormat $archiveFormat,
        private readonly ArchiveWriter $archiveWriter,
        private readonly ExportDirectory $exportDirectory,
    ) {
    }

    /**
     * @throws FileSystemException
     * @throws ImportExportException
     * @throws JsonException
     */
    public function export(EntryType $type): ExportResult
    {
        $entries = [];
        $media = [];
        $warnings = [];

        foreach ($this->cmsStorage->all($type) as $model) {
            $entry = $this->entry($type, $model);

            if ([] === $entry->stores) {
                $warnings[] = \sprintf('%s is left out, because it belongs to no store view.', $entry->name());

                continue;
            }

            if (!\in_array($model->getData('layout_update_selected'), [null, ''], true)) {
                $warnings[] = \sprintf('%s: select its custom layout update by hand after the import.', $entry->name());
            }

            $entries[] = $entry;

            foreach ($this->mediaReferences->find($entry->content()) as $reference) {
                $path = $this->mediaPath->resolve($reference);

                if (null !== $path && $this->mediaStorage->exists($path)) {
                    $media[$reference] = $this->mediaStorage->absolutePath($path);

                    continue;
                }

                $warnings[] = \sprintf(
                    null === $path ? '%s: %s is not a media file that may be exported.' : '%s: %s does not exist.',
                    $entry->name(),
                    $reference,
                );
            }
        }

        if ([] === $entries) {
            return new ExportResult(null, 0, 0, $warnings);
        }

        $path = $this->exportDirectory->newArchive();
        $this->archiveWriter->write($path, $this->archiveFormat->encode($entries), $media);

        return new ExportResult($path, \count($entries), \count($media), $warnings);
    }

    private function entry(EntryType $type, Block|Page $model): Entry
    {
        $fields = [];

        foreach ($type->fields() as $field) {
            $value = $model->getData($field);
            $fields[$field] = \is_scalar($value) ? $value : null;
        }

        return new Entry(
            $type,
            (string) $model->getIdentifier(),
            $fields,
            $this->storeViews->codes($this->cmsStorage->storeIds($model)),
            $this->themes->path((int) ($fields['custom_theme'] ?? 0)),
        );
    }
}
