<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model;

/**
 * A page or a block as it stands in an archive: with codes of store views instead of IDs.
 */
readonly class Entry
{
    /**
     * @param array<string, null|bool|float|int|string> $fields
     * @param list<string> $stores codes of the store views
     * @param null|string $theme full path of the custom theme; archives before 3.0 only have its ID
     */
    public function __construct(
        public EntryType $type,
        public string $identifier,
        public array $fields,
        public array $stores,
        public ?string $theme,
    ) {
    }

    /**
     * For messages.
     */
    public function name(): string
    {
        return \sprintf('%s "%s" (%s)', $this->type->label(), $this->identifier, implode(', ', $this->stores));
    }

    /**
     * The database compares identifiers without regard to case.
     */
    public function hasIdentifier(string $identifier): bool
    {
        return mb_strtolower($identifier) === mb_strtolower($this->identifier);
    }

    /**
     * The same page or block, maybe for other store views.
     */
    public function isSameContent(self $other): bool
    {
        return $this->type === $other->type && $this->hasIdentifier($other->identifier);
    }

    public function content(): string
    {
        return (string) ($this->fields['content'] ?? '');
    }
}
