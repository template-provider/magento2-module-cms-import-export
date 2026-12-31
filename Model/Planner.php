<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model;

use TemplateProvider\CmsImportExport\Model\Magento\CmsStorage;
use TemplateProvider\CmsImportExport\Model\Magento\Themes;

/**
 * Decides what an import does with every page and block, before anything is written.
 */
class Planner
{
    /** IDs differ between shops. Magento also accepts the identifier of a block, which does not. */
    private const string ID_REFERENCE = <<<'REGEX'
        ~\b(?:block_id|page_id)=\\*(?:"|&quot;|')\d+\\*(?:"|&quot;|')
        |\bid_path=\\*(?:"|&quot;|')(?:product|category)/\d~x
        REGEX;

    public function __construct(
        private readonly CmsStorage $cmsStorage,
        private readonly StoreViews $storeViews,
        private readonly Themes $themes,
        private readonly Matcher $matcher,
    ) {
    }

    /**
     * @param list<Entry> $entries
     *
     * @return list<PlannedEntry>
     *
     * @throws ImportExportException
     */
    public function plan(array $entries, ImportMode $mode): array
    {
        $existing = [];
        $groups = [];
        $planned = [];

        foreach ($this->cmsStorage->find($entries) as $entry) {
            $existing[$this->key($entry->type, $entry->identifier)][] = $entry;
        }

        foreach ($entries as $number => $entry) {
            $groups[$this->key($entry->type, $entry->identifier)][$number] = $entry;
        }

        foreach ($groups as $key => $group) {
            $planned += $this->planGroup($group, $existing[$key] ?? [], $mode);
        }

        ksort($planned);

        return array_values($planned);
    }

    /**
     * The database compares identifiers without regard to case.
     */
    private function key(EntryType $type, string $identifier): string
    {
        return implode(':', [$type->value, mb_strtolower($identifier)]);
    }

    /**
     * @param array<int, Entry> $entries of the same type with the same identifier
     * @param list<ExistingEntry> $existing the same
     *
     * @return array<int, PlannedEntry>
     *
     * @throws ImportExportException
     */
    private function planGroup(array $entries, array $existing, ImportMode $mode): array
    {
        $planned = [];
        $wanted = [];
        $used = [];

        foreach ($entries as $number => $entry) {
            $storeIds = $this->storeViews->ids($entry->stores);

            if ([] === $storeIds) {
                $planned[$number] = $this->omit($entry, 'it belongs to no store view of this shop');
            } elseif ([] !== array_intersect($storeIds, $used)) {
                $planned[$number] = $this->omit(
                    $entry,
                    'the archive contains it more than once for the same store view',
                );
            } elseif (ImportMode::Skip === $mode && 0 !== $this->countSharing($storeIds, $existing)) {
                $planned[$number] = new PlannedEntry($entry, Action::Skip, $storeIds, [], null, [], false);
                array_push($used, ...$storeIds);
            } else {
                $wanted[$number] = $storeIds;
                array_push($used, ...$storeIds);
            }
        }

        $matches = $this->matcher->match($wanted, $existing) ?? $this->refuse($entries, $wanted, $existing);

        foreach ($wanted as $number => $storeIds) {
            $planned[$number] = $this->save($entries[$number], $storeIds, $matches[$number] ?? null, $used);
        }

        return $planned;
    }

    /**
     * @param list<int> $storeIds
     * @param list<ExistingEntry> $existing
     */
    private function countSharing(array $storeIds, array $existing): int
    {
        return \count(array_filter(
            $existing,
            static fn (ExistingEntry $other): bool => [] !== array_intersect($storeIds, $other->storeIds),
        ));
    }

    /**
     * @param array<int, Entry> $entries
     * @param array<int, list<int>> $wanted
     * @param list<ExistingEntry> $existing
     *
     * @throws ImportExportException
     */
    private function refuse(array $entries, array $wanted, array $existing): never
    {
        $counts = array_map(fn (array $storeIds): int => $this->countSharing($storeIds, $existing), $wanted);
        arsort($counts);
        $number = (int) array_key_first($counts);

        throw new ImportExportException(\sprintf(
            '%s would replace %d different ones in this shop. Assign one of them to all these store views first, '
            . 'and delete the others.',
            $entries[$number]->name(),
            $counts[$number],
        ));
    }

    private function omit(Entry $entry, string $reason): PlannedEntry
    {
        return new PlannedEntry($entry, Action::Omit, [], [], null, [
            \sprintf('%s is left out, because %s.', $entry->name(), $reason),
        ], false);
    }

    /**
     * @param list<int> $storeIds
     * @param list<int> $used store views that belong to one of the entries with this identifier
     */
    private function save(Entry $entry, array $storeIds, ?ExistingEntry $match, array $used): PlannedEntry
    {
        $fields = $entry->fields;
        $oldThemeId = (int) ($fields['custom_theme'] ?? 0);

        if (0 !== $oldThemeId) {
            $fields['custom_theme'] = $this->themes->idFor($entry->theme, $oldThemeId);
        }

        return new PlannedEntry(
            $entry,
            $match instanceof ExistingEntry ? Action::Update : Action::Create,
            $storeIds,
            $fields,
            $match?->id,
            [
                ...$this->missingStoreViews($entry),
                ...$this->lostStoreViews($entry, $match, $used),
                ...$this->references($entry),
                ...$this->themeWarnings($entry, $oldThemeId, $fields['custom_theme'] ?? null),
            ],
            [] !== array_intersect(array_diff($match->storeIds ?? [], $storeIds), $used),
        );
    }

    /**
     * @return list<string>
     */
    private function missingStoreViews(Entry $entry): array
    {
        $missing = $this->storeViews->missing($entry->stores);

        return [] === $missing
            ? []
            : [\sprintf('%s: this shop has no store view %s.', $entry->name(), implode(', ', $missing))];
    }

    /**
     * @param list<int> $used
     *
     * @return list<string>
     */
    private function lostStoreViews(Entry $entry, ?ExistingEntry $match, array $used): array
    {
        $lost = array_diff($match->storeIds ?? [], $used);

        return [] === $lost ? [] : [\sprintf(
            '%s disappears from store views it has here but not in the archive: %s.',
            $entry->name(),
            implode(', ', $this->storeViews->codes($lost)),
        )];
    }

    /**
     * @return list<string>
     */
    private function references(Entry $entry): array
    {
        return 1 !== preg_match(self::ID_REFERENCE, $entry->content()) ? [] : [\sprintf(
            '%s refers to a page, block, product or category by ID, which may be another one in this shop.',
            $entry->name(),
        )];
    }

    /**
     * @return list<string>
     */
    private function themeWarnings(Entry $entry, int $oldId, null|bool|float|int|string $id): array
    {
        return match (true) {
            0 === $oldId => [],
            null === $id => [
                \sprintf('%s: this shop does not have its theme %s.', $entry->name(), $entry->theme ?? $oldId),
            ],
            null === $entry->theme => [
                \sprintf('%s: check its theme, the archive only contains the ID %d.', $entry->name(), $oldId),
            ],
            default => [],
        };
    }
}
