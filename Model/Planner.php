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
        $existing = $this->cmsStorage->find($entries);
        $planned = [];

        foreach ($entries as $entry) {
            $plan = $this->planEntry($entry, $existing, $planned, $entries, $mode);
            $planned[] = $plan;

            // from now on it only belongs to these store views, so another entry for the others gets created
            $existing = array_map(
                static fn (ExistingEntry $other): ExistingEntry => Action::Update === $plan->action
                    && $other->id === $plan->id
                    && $other->type === $entry->type
                        ? new ExistingEntry($other->type, $other->id, $other->identifier, $plan->storeIds)
                        : $other,
                $existing,
            );
        }

        return $planned;
    }

    /**
     * @param list<ExistingEntry> $existing
     * @param list<PlannedEntry> $planned
     * @param list<Entry> $entries
     *
     * @throws ImportExportException
     */
    private function planEntry(
        Entry $entry,
        array $existing,
        array $planned,
        array $entries,
        ImportMode $mode,
    ): PlannedEntry {
        $storeIds = $this->storeViews->ids($entry->stores);

        if ([] === $storeIds) {
            return $this->omit($entry, 'it belongs to no store view of this shop');
        }

        foreach ($planned as $other) {
            if ($entry->isSameContent($other->entry) && [] !== array_intersect($storeIds, $other->storeIds)) {
                return $this->omit($entry, 'the archive contains it more than once for the same store view');
            }
        }

        $matches = array_values(array_filter(
            $existing,
            static fn (ExistingEntry $other): bool => $entry->type === $other->type
                && $entry->hasIdentifier($other->identifier)
                && [] !== array_intersect($storeIds, $other->storeIds),
        ));

        if ([] !== $matches && ImportMode::Skip === $mode) {
            return new PlannedEntry($entry, Action::Skip, $storeIds, [], null, []);
        }

        if (\count($matches) > 1) {
            throw new ImportExportException(\sprintf(
                '%s would replace %d different ones in this shop. Assign one of them to all these store views first, '
                . 'and delete the others.',
                $entry->name(),
                \count($matches),
            ));
        }

        return $this->save($entry, $storeIds, $matches[0] ?? null, $entries);
    }

    private function omit(Entry $entry, string $reason): PlannedEntry
    {
        return new PlannedEntry($entry, Action::Omit, [], [], null, [
            \sprintf('%s is left out, because %s.', $entry->name(), $reason),
        ]);
    }

    /**
     * @param list<int> $storeIds
     * @param list<Entry> $entries
     */
    private function save(Entry $entry, array $storeIds, ?ExistingEntry $match, array $entries): PlannedEntry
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
                ...$this->lostStoreViews($entry, $match, $entries),
                ...$this->references($entry),
                ...$this->themeWarnings($entry, $oldThemeId, $fields['custom_theme'] ?? null),
            ],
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
     * @param list<Entry> $entries
     *
     * @return list<string>
     */
    private function lostStoreViews(Entry $entry, ?ExistingEntry $match, array $entries): array
    {
        $lost = array_diff($match->storeIds ?? [], ...array_map(
            fn (Entry $other): array => $entry->isSameContent($other) ? $this->storeViews->ids($other->stores) : [],
            $entries,
        ));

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
