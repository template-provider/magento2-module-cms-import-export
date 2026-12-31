<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model;

/**
 * A page or a block in the database of this shop.
 */
readonly class ExistingEntry
{
    /**
     * @param list<int> $storeIds
     */
    public function __construct(
        public EntryType $type,
        public int $id,
        public string $identifier,
        public array $storeIds,
    ) {
    }
}
