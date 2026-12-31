<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model;

readonly class ExportResult
{
    /**
     * @param null|string $path of the archive, null if there is nothing to export
     * @param list<string> $warnings
     */
    public function __construct(
        public ?string $path,
        public int $entries,
        public int $media,
        public array $warnings,
    ) {
    }
}
