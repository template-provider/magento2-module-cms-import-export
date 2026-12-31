<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model\Archive;

use JsonException;
use TemplateProvider\CmsImportExport\Model\Entry;
use TemplateProvider\CmsImportExport\Model\EntryType;
use TemplateProvider\CmsImportExport\Model\ImportExportException;
use TemplateProvider\CmsImportExport\Model\MediaReferences;

/**
 * Writes and reads the file cms.json. Its structure is the same since version 1.0; meta_title and theme came with 3.0.
 */
class ArchiveFormat
{
    public function __construct(private readonly MediaReferences $mediaReferences)
    {
    }

    /**
     * @param list<Entry> $entries
     *
     * @throws JsonException
     */
    public function encode(array $entries): string
    {
        $data = ['pages' => [], 'blocks' => [], 'media' => []];

        foreach ($entries as $entry) {
            $media = $this->mediaReferences->find($entry->content());
            $data[$entry->type->value][implode(':', [...$entry->stores, $entry->identifier])] = [
                'cms' => $entry->fields,
                'stores' => $entry->stores,
                'media' => $media,
                'theme' => $entry->theme,
            ];
            array_push($data['media'], ...$media);
        }

        $data['media'] = array_values(array_unique($data['media']));

        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<Entry>
     *
     * @throws ImportExportException
     */
    public function decode(string $json): array
    {
        try {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new ImportExportException(
                'cms.json is not valid JSON: ' . $exception->getMessage(),
                previous: $exception,
            );
        }

        if (!\is_array($data) || (!isset($data['pages']) && !isset($data['blocks']))) {
            throw new ImportExportException('cms.json contains neither pages nor blocks.');
        }

        $entries = [];

        foreach (EntryType::cases() as $type) {
            $list = $data[$type->value] ?? [];

            if (!\is_array($list)) {
                throw new ImportExportException(\sprintf('"%s" in cms.json is not a list.', $type->value));
            }

            foreach ($list as $key => $item) {
                $entries[] = $this->decodeEntry($type, (string) $key, $item);
            }
        }

        return $entries;
    }

    /**
     * @throws ImportExportException
     */
    private function decodeEntry(EntryType $type, string $key, mixed $item): Entry
    {
        $name = \sprintf('%s "%s" in cms.json', $type->label(), $key);
        $item = \is_array($item) ? $item : [];
        $cms = $item['cms'] ?? null;
        $stores = $item['stores'] ?? null;
        $theme = $item['theme'] ?? null;

        if (!\is_array($cms) || !\is_array($stores)) {
            throw new ImportExportException($name . ' is incomplete.');
        }

        $fields = $this->decodeFields($type, $name, $cms);
        $identifier = (string) ($fields['identifier'] ?? '');

        if ('' === $identifier || '' === (string) ($fields['title'] ?? '')) {
            throw new ImportExportException($name . ' has no identifier or no title.');
        }

        return new Entry(
            $type,
            $identifier,
            $fields,
            array_values(array_filter($stores, is_string(...))),
            \is_string($theme) ? $theme : null,
        );
    }

    /**
     * @param array<mixed> $cms
     *
     * @return array<string, null|bool|float|int|string>
     *
     * @throws ImportExportException
     */
    private function decodeFields(EntryType $type, string $name, array $cms): array
    {
        $fields = [];

        foreach ($type->fields() as $field) {
            // older archives do not have all fields
            if (!\array_key_exists($field, $cms)) {
                continue;
            }

            $value = $cms[$field];

            if (null !== $value && !\is_scalar($value)) {
                throw new ImportExportException(\sprintf('%s has an invalid value for "%s".', $name, $field));
            }

            $fields[$field] = $value;
        }

        return $fields;
    }
}
