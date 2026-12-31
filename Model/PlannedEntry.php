<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model;

/**
 * What an import does with one page or block.
 */
readonly class PlannedEntry
{
    /**
     * @param list<int> $storeIds
     * @param array<string, null|bool|float|int|string> $fields as they get saved in this shop
     * @param null|int $id of the page or block to update
     * @param list<string> $warnings
     * @param bool $givesAway another entry gets some of the store views that the page or block has now
     */
    public function __construct(
        public Entry $entry,
        public Action $action,
        public array $storeIds,
        public array $fields,
        public ?int $id,
        public array $warnings,
        public bool $givesAway,
    ) {
    }

    public function isSaved(): bool
    {
        return Action::Create === $this->action || Action::Update === $this->action;
    }
}
