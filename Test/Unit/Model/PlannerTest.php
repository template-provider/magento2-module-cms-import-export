<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Test\Unit\Model;

use Magento\Cms\Block\Widget\Block;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\StoreRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use TemplateProvider\CmsImportExport\Model\Entry;
use TemplateProvider\CmsImportExport\Model\EntryType;
use TemplateProvider\CmsImportExport\Model\ExistingEntry;
use TemplateProvider\CmsImportExport\Model\ImportExportException;
use TemplateProvider\CmsImportExport\Model\ImportMode;
use TemplateProvider\CmsImportExport\Model\Magento\CmsStorage;
use TemplateProvider\CmsImportExport\Model\Magento\Themes;
use TemplateProvider\CmsImportExport\Model\PlannedEntry;
use TemplateProvider\CmsImportExport\Model\Planner;
use TemplateProvider\CmsImportExport\Model\StoreViews;

/**
 * This shop has the store views admin (0), default (1), de (2) and fr (3).
 *
 * @internal
 */
#[CoversClass(Planner::class)]
#[CoversClass(PlannedEntry::class)]
#[CoversClass(Entry::class)]
#[CoversClass(ExistingEntry::class)]
#[UsesClass(StoreViews::class)]
#[UsesClass(EntryType::class)]
final class PlannerTest extends TestCase
{
    /**
     * @param list<Entry> $entries
     * @param list<ExistingEntry> $existing
     * @param list<array{string, list<int>, null|int}> $expected
     */
    #[DataProvider('plans')]
    public function test_decides_what_happens(array $entries, array $existing, ImportMode $mode, array $expected): void
    {
        self::assertSame($expected, array_map(
            static fn (PlannedEntry $entry): array => [$entry->action->value, $entry->storeIds, $entry->id],
            $this->plan($entries, $existing, $mode),
        ));
    }

    /**
     * @return iterable<string, array{list<Entry>, list<ExistingEntry>, ImportMode, list<array{string, list<int>, null|int}>}>
     */
    public static function plans(): iterable
    {
        $update = ImportMode::Update;
        $skip = ImportMode::Skip;

        yield 'nothing' => [[], [], $update, []];

        yield 'new' => [[self::block(['de', 'fr'])], [], $update, [['create', [2, 3], null]]];

        yield 'exists' => [[self::block(['admin'])], [self::existing(7, [0])], $update, [['update', [0], 7]]];

        yield 'exists and is kept' => [[self::block(['de'])], [self::existing(7, [2, 3])], $skip, [['skip', [2], null]]];

        yield 'several exist and are kept' => [
            [self::block(['de', 'fr'])], [self::existing(7, [2]), self::existing(8, [3])], $skip, [['skip', [2, 3], null]],
        ];

        yield 'exists for another store view' => [
            [self::block(['de'])], [self::existing(7, [3]), self::existing(8, [0])], $update, [['create', [2], null]],
        ];

        yield 'second of two' => [
            [self::block(['fr'])], [self::existing(7, [2]), self::existing(8, [3])], $update, [['update', [3], 8]],
        ];

        yield 'exists in another case' => [
            [self::block(['de'], 'Größe')], [new ExistingEntry(EntryType::Block, 7, 'GRÖSSE', [2]), new ExistingEntry(EntryType::Block, 8, 'GRÖßE', [2])],
            $update, [['update', [2], 8]],
        ];

        yield 'exists in lower case' => [
            [self::block(['de'], 'TÜR')], [new ExistingEntry(EntryType::Block, 7, 'tür', [2])], $update, [['update', [2], 7]],
        ];

        yield 'two independent ones' => [
            [self::block(['de']), self::block(['default'], 'other')],
            [self::existing(7, [2, 3]), new ExistingEntry(EntryType::Block, 8, 'other', [1])], $update,
            [['update', [2], 7], ['update', [1], 8]],
        ];

        yield 'other identifier' => [[self::block(['de'], 'other')], [self::existing(7, [2])], $update, [['create', [2], null]]];

        yield 'a page is no block' => [
            [new Entry(EntryType::Page, 'links', [], ['de'], null)], [self::existing(7, [2])], $update, [['create', [2], null]],
        ];

        yield 'splits one for several store views' => [
            [self::block(['de']), self::block(['fr'])], [self::existing(7, [2, 3])], $update,
            [['update', [2], 7], ['create', [3], null]],
        ];

        yield 'a page with the same ID is not affected' => [
            [new Entry(EntryType::Page, 'links', [], ['de'], null), self::block(['fr'])],
            [new ExistingEntry(EntryType::Page, 7, 'links', [2, 3]), self::existing(7, [2, 3])], $update,
            [['update', [2], 7], ['update', [3], 7]],
        ];

        yield 'left out, then the next one' => [
            [self::block(['nowhere']), self::block([]), self::block(['de'])], [], $update,
            [['leave out', [], null], ['leave out', [], null], ['create', [2], null]],
        ];

        yield 'twice in the archive' => [
            [self::block(['de', 'fr']), self::block(['fr'], 'LINKS'), self::block(['default'])], [], $update,
            [['create', [2, 3], null], ['leave out', [], null], ['create', [1], null]],
        ];
    }

    /**
     * @param list<Entry> $entries
     * @param list<ExistingEntry> $existing
     * @param list<string> $expected
     */
    #[DataProvider('warnings')]
    public function test_reports_what_is_different_in_this_shop(array $entries, array $existing, array $expected): void
    {
        self::assertSame($expected, array_merge(...array_map(
            static fn (PlannedEntry $entry): array => $entry->warnings,
            $this->plan($entries, $existing),
        )));
    }

    /**
     * @return iterable<string, array{list<Entry>, list<ExistingEntry>, list<string>}>
     */
    public static function warnings(): iterable
    {
        yield 'nothing' => [
            [self::block(['de']), self::block(['fr'])], [self::existing(7, [2, 3])], [],
        ];

        yield 'no store view' => [
            [self::block(['x', 'y'])], [], ['Block "links" (x, y) is left out, because it belongs to no store view of this shop.'],
        ];

        yield 'twice' => [
            [self::block(['de']), self::block(['de'])], [],
            ['Block "links" (de) is left out, because the archive contains it more than once for the same store view.'],
        ];

        yield 'some store views are missing' => [
            [self::block(['x', 'de', 'y'])], [], ['Block "links" (x, de, y): this shop has no store view x, y.'],
        ];

        yield 'store views lose their block' => [
            [self::block(['fr']), self::block(['default'], 'other'), new Entry(EntryType::Page, 'links', [], ['default'], null)],
            [self::existing(7, [1, 2, 3])],
            ['Block "links" (fr) disappears from store views it has here but not in the archive: default, de.'],
        ];

        foreach ([
            '{{widget type="' . Block::class . '" block_id="12"}}',
            '{{widget page_id=&quot;3&quot;}}',
            "{{widget block_id='3'}}",
            '{{widget block_id=\"3\"}}',
            '{{widget id_path="product/12"}}',
            '{{widget id_path=&quot;category/3&quot;}}',
        ] as $content) {
            yield $content => [
                [self::block(['de'], content: $content)], [],
                ['Block "links" (de) refers to a page, block, product or category by ID, which may be another one in this shop.'],
            ];
        }

        yield 'identifiers are the same everywhere' => [
            [self::block(['de'], content: '{{widget block_id="footer-links"}} {{block id="7"}} my_block_id="7" block_id="7up"')], [], [],
        ];
    }

    #[DataProvider('themes')]
    public function test_translates_the_theme(
        null|int|string $id,
        ?string $path,
        null|int|string $expected,
        string $warning,
    ): void {
        $page = new Entry(EntryType::Page, 'home', ['title' => 'T', 'custom_theme' => $id], ['de'], $path);
        $planned = $this->plan([$page])[0];

        self::assertSame(['title' => 'T', 'custom_theme' => $expected], $planned->fields);
        self::assertSame('' === $warning ? [] : ['Page "home" (de): ' . $warning], $planned->warnings);
    }

    /**
     * In this shop Magento/luma has the ID 30.
     *
     * @return iterable<string, array{null|int|string, null|string, null|int|string, string}>
     */
    public static function themes(): iterable
    {
        yield 'none' => [null, null, null, ''];

        yield 'empty' => ['', null, '', ''];

        yield 'known' => ['3', 'frontend/Magento/luma', 30, ''];

        yield 'unknown' => ['3', 'frontend/Acme/shop', null, 'this shop does not have its theme frontend/Acme/shop.'];

        yield 'old archive' => ['30', null, 30, 'check its theme, the archive only contains the ID 30.'];

        yield 'old archive, unknown' => ['3', null, null, 'this shop does not have its theme 3.'];
    }

    public function test_refuses_to_replace_several_at_once(): void
    {
        $this->expectExceptionObject(new ImportExportException(
            'Block "links" (de, fr) would replace 2 different ones in this shop. '
            . 'Assign one of them to all these store views first, and delete the others.',
        ));

        $this->plan([self::block(['de', 'fr'])], [self::existing(7, [2]), self::existing(8, [3])]);
    }

    /**
     * @param list<Entry> $entries
     * @param list<ExistingEntry> $existing
     *
     * @return list<PlannedEntry>
     */
    private function plan(array $entries, array $existing = [], ImportMode $mode = ImportMode::Update): array
    {
        $storage = self::createStub(CmsStorage::class);
        $storage->method('find')->willReturn($existing);
        $themes = self::createStub(Themes::class);
        $themes->method('idFor')->willReturnMap([
            ['frontend/Magento/luma', 3, 30],
            ['frontend/Acme/shop', 3, null],
            [null, 30, 30],
            [null, 3, null],
        ]);
        $stores = [];

        foreach (['admin', 'default', 'de', 'fr'] as $id => $code) {
            $store = self::createStub(StoreInterface::class);
            $store->method('getCode')->willReturn($code);
            // the database returns strings
            $store->method('getId')->willReturn((string) $id);
            $stores[$code] = $store;
        }

        $repository = self::createStub(StoreRepositoryInterface::class);
        $repository->method('getList')->willReturn($stores);

        return (new Planner($storage, new StoreViews($repository), $themes))->plan($entries, $mode);
    }

    /**
     * @param list<string> $stores
     */
    private static function block(array $stores, string $identifier = 'links', string $content = ''): Entry
    {
        return new Entry(EntryType::Block, $identifier, ['content' => $content], $stores, null);
    }

    /**
     * @param list<int> $storeIds
     */
    private static function existing(int $id, array $storeIds): ExistingEntry
    {
        return new ExistingEntry(EntryType::Block, $id, 'links', $storeIds);
    }
}
