<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model\Magento;

use Magento\Cms\Model\Block;
use Magento\Cms\Model\BlockFactory;
use Magento\Cms\Model\Page;
use Magento\Cms\Model\PageFactory;
use Magento\Cms\Model\ResourceModel\Block as BlockResource;
use Magento\Cms\Model\ResourceModel\Block\Collection as BlockCollection;
use Magento\Cms\Model\ResourceModel\Block\CollectionFactory as BlockCollectionFactory;
use Magento\Cms\Model\ResourceModel\Page as PageResource;
use Magento\Cms\Model\ResourceModel\Page\Collection as PageCollection;
use Magento\Cms\Model\ResourceModel\Page\CollectionFactory as PageCollectionFactory;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Model\Context;
use TemplateProvider\CmsImportExport\Model\Entry;
use TemplateProvider\CmsImportExport\Model\EntryType;
use TemplateProvider\CmsImportExport\Model\ExistingEntry;
use TemplateProvider\CmsImportExport\Model\ImportExportException;
use TemplateProvider\CmsImportExport\Model\PlannedEntry;
use Throwable;

/**
 * Loads and saves pages and blocks. The repositories of Magento are no option: they refuse the layout XML that pages
 * of older shops still have.
 */
class CmsStorage
{
    /** The columns that can be too short for a value. Blocks only have some of them. */
    private const array TEXTS = [
        'identifier',
        'title',
        'page_layout',
        'meta_title',
        'meta_keywords',
        'meta_description',
        'content_heading',
        'content',
        'layout_update_xml',
        'custom_root_template',
        'custom_layout_update_xml',
    ];

    public function __construct(
        private readonly PageFactory $pageFactory,
        private readonly PageResource $pageResource,
        private readonly PageCollectionFactory $pageCollectionFactory,
        private readonly BlockFactory $blockFactory,
        private readonly BlockResource $blockResource,
        private readonly BlockCollectionFactory $blockCollectionFactory,
        private readonly ResourceConnection $resourceConnection,
        private readonly CacheInterface $cache,
        private readonly ManagerInterface $eventManager,
        private readonly Context $dryRunContext,
    ) {
    }

    /**
     * @return list<Block|Page>
     */
    public function all(EntryType $type): array
    {
        return $this->models($this->collection($type));
    }

    /**
     * @param list<Entry> $entries
     *
     * @return list<ExistingEntry> all pages and blocks with one of these identifiers, whatever their store views
     */
    public function find(array $entries): array
    {
        $existing = [];

        foreach (EntryType::cases() as $type) {
            $identifiers = [];

            foreach ($entries as $entry) {
                if ($type === $entry->type) {
                    $identifiers[] = $entry->identifier;
                }
            }

            if ([] === $identifiers) {
                continue;
            }

            $collection = $this->collection($type);
            $collection->addFieldToFilter('identifier', ['in' => $identifiers]);

            foreach ($this->models($collection) as $model) {
                $existing[] = new ExistingEntry(
                    $type,
                    (int) $model->getId(),
                    (string) $model->getIdentifier(),
                    $this->storeIds($model),
                );
            }
        }

        return $existing;
    }

    /**
     * Saves everything and takes it back, so that Magento checks all of it.
     *
     * @param list<PlannedEntry> $entries
     *
     * @throws Throwable what the import would fail with
     */
    public function tryOut(array $entries): void
    {
        $connection = $this->resourceConnection->getConnection();
        $connection->beginTransaction();

        try {
            $this->saveEntries($entries, ['context' => $this->dryRunContext]);
        } finally {
            $connection->rollBack();
        }
    }

    /**
     * Saves everything or nothing.
     *
     * @param list<PlannedEntry> $entries
     * @param callable(): void $beforeCommit
     *
     * @return list<string> warnings
     *
     * @throws Throwable only if nothing has been saved
     */
    public function save(array $entries, callable $beforeCommit): array
    {
        $connection = $this->resourceConnection->getConnection();
        $connection->beginTransaction();

        try {
            $saved = $this->saveEntries($entries, []);
            $beforeCommit();
            $connection->commit();
        } catch (Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }

        try {
            // Magento cleans the caches while saving, so a visitor may have filled them again before the commit
            foreach ($saved as $model) {
                $this->cache->clean($model->getIdentities());
                $this->eventManager->dispatch('clean_cache_by_tags', ['object' => $model]);
            }
        } catch (Throwable $exception) {
            return ['Everything is saved, but please run bin/magento cache:flush: ' . $exception->getMessage()];
        }

        return [];
    }

    /**
     * @return list<int> empty after all of its store views have been deleted
     */
    public function storeIds(Block|Page $model): array
    {
        $storeIds = $model->getData('store_id');

        return array_map(
            static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0,
            \is_array($storeIds) ? array_values($storeIds) : [],
        );
    }

    private function collection(EntryType $type): BlockCollection|PageCollection
    {
        return match ($type) {
            EntryType::Page => $this->pageCollectionFactory->create(),
            EntryType::Block => $this->blockCollectionFactory->create(),
        };
    }

    /**
     * @return list<Block|Page>
     */
    private function models(BlockCollection|PageCollection $collection): array
    {
        $models = [];

        foreach ($collection->getItems() as $model) {
            if ($model instanceof Page || $model instanceof Block) {
                $models[] = $model;
            }
        }

        return $models;
    }

    /**
     * @param list<PlannedEntry> $entries
     * @param array<string, Context> $arguments for the constructors of the models
     *
     * @return list<Block|Page>
     *
     * @throws ImportExportException
     */
    private function saveEntries(array $entries, array $arguments): array
    {
        // Magento refuses a store view as long as another page or block with this identifier still has it
        foreach ($entries as $entry) {
            if ($entry->givesAway) {
                $this->saveEntry($entry, $arguments, true);
            }
        }

        return array_map(fn (PlannedEntry $entry): Block|Page => $this->saveEntry($entry, $arguments, false), $entries);
    }

    /**
     * @param array<string, Context> $arguments
     * @param bool $onlyGiveAway change nothing but the store views, and only take away those that do not stay
     *
     * @throws ImportExportException
     */
    private function saveEntry(PlannedEntry $planned, array $arguments, bool $onlyGiveAway): Block|Page
    {
        $storeIds = $planned->storeIds;

        try {
            $model = $this->load($planned->entry->type, $planned->id, $arguments);

            if ($onlyGiveAway) {
                $storeIds = array_values(array_intersect($this->storeIds($model), $storeIds));
            } else {
                $model->addData($planned->fields);
            }

            // Magento saves "stores", but checks "store_id" for conflicts
            $model->addData(['stores' => $storeIds, 'store_id' => $storeIds]);
            $this->resource($planned->entry->type)->save($model);

            if (!$onlyGiveAway) {
                $this->checkSaved($model, $this->load($planned->entry->type, (int) $model->getId(), $arguments));
            }
        } catch (Throwable $exception) {
            throw new ImportExportException(
                \sprintf('%s cannot be saved: %s', $planned->entry->name(), $exception->getMessage()),
                0,
                $exception,
            );
        }

        return $model;
    }

    /**
     * @param array<string, Context> $arguments
     */
    private function load(EntryType $type, ?int $id, array $arguments): Block|Page
    {
        $model = match ($type) {
            EntryType::Page => $this->pageFactory->create($arguments),
            EntryType::Block => $this->blockFactory->create($arguments),
        };

        if (null !== $id) {
            $this->resource($type)->load($model, $id);
        }

        return $model;
    }

    private function resource(EntryType $type): BlockResource|PageResource
    {
        return match ($type) {
            EntryType::Page => $this->pageResource,
            EntryType::Block => $this->blockResource,
        };
    }

    /**
     * Magento does not notice when the database shortens a text that is too long, or replaces characters it does not
     * know.
     *
     * @throws ImportExportException
     */
    private function checkSaved(Block|Page $model, Block|Page $saved): void
    {
        foreach (self::TEXTS as $field) {
            $value = $model->getData($field);

            if ((\is_scalar($value) ? (string) $value : '') !== ($saved->getData($field) ?? '')) {
                throw new ImportExportException(\sprintf('the database of this shop cannot store its %s.', $field));
            }
        }
    }
}
