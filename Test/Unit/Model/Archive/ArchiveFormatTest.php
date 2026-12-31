<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Test\Unit\Model\Archive;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TemplateProvider\CmsImportExport\Model\Archive\ArchiveFormat;
use TemplateProvider\CmsImportExport\Model\Entry;
use TemplateProvider\CmsImportExport\Model\EntryType;
use TemplateProvider\CmsImportExport\Model\ImportExportException;
use TemplateProvider\CmsImportExport\Model\MediaReferences;

/**
 * @internal
 */
#[CoversClass(ArchiveFormat::class)]
#[CoversClass(Entry::class)]
#[CoversClass(EntryType::class)]
final class ArchiveFormatTest extends TestCase
{
    public function test_an_archive_contains_what_was_put_into_it(): void
    {
        $entries = [
            new Entry(EntryType::Page, 'home', [
                'identifier' => 'home', 'title' => 'Grüße', 'content' => '{{media url="a.png"}}', 'custom_theme' => '3', 'is_active' => true,
            ], ['de', 'fr'], 'frontend/Magento/luma'),
            new Entry(EntryType::Block, 'links', [
                'identifier' => 'links', 'title' => 'L', 'content' => '{{media url="a.png"}}{{media url="b.png"}}', 'is_active' => '0',
            ], ['admin'], null),
        ];
        $json = $this->format()->encode($entries);

        self::assertSame(var_export($entries, true), var_export($this->format()->decode($json), true));
        self::assertSame([
            'pages' => ['de:fr:home' => [
                'cms' => $entries[0]->fields, 'stores' => ['de', 'fr'], 'media' => ['a.png'], 'theme' => 'frontend/Magento/luma',
            ]],
            'blocks' => ['admin:links' => [
                'cms' => $entries[1]->fields, 'stores' => ['admin'], 'media' => ['a.png', 'b.png'], 'theme' => null,
            ]],
            'media' => ['a.png', 'b.png'],
        ], json_decode($json, true));
    }

    public function test_only_known_fields_are_read(): void
    {
        $entries = $this->format()->decode(
            '{"blocks":[{"cms":{"title":"T","identifier":5,"block_id":7,"content":null},"stores":[3,"de"]}]}',
        );

        self::assertCount(1, $entries);
        self::assertSame(['identifier' => 5, 'title' => 'T', 'content' => null], $entries[0]->fields);
        self::assertSame(['de'], $entries[0]->stores);
        self::assertSame('5', $entries[0]->identifier);
        self::assertSame('', $entries[0]->content());
    }

    public function test_pages_have_all_fields_of_magento(): void
    {
        $fields = array_fill_keys([
            'identifier', 'title', 'page_layout', 'meta_title', 'meta_keywords', 'meta_description', 'content_heading',
            'content', 'sort_order', 'layout_update_xml', 'custom_theme', 'custom_root_template',
            'custom_layout_update_xml', 'custom_theme_from', 'custom_theme_to', 'is_active',
        ], 'x');
        $json = json_encode(['pages' => [['cms' => $fields, 'stores' => []]]], JSON_THROW_ON_ERROR);

        self::assertSame($fields, $this->format()->decode($json)[0]->fields);
    }

    #[DataProvider('invalidContents')]
    public function test_invalid_content_is_refused(string $json, string $message): void
    {
        $this->expectException(ImportExportException::class);
        $this->expectExceptionMessage($message);

        $this->format()->decode($json);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidContents(): iterable
    {
        yield 'no JSON' => ['{', 'cms.json is not valid JSON: Syntax error'];

        yield 'no object' => ['"pages"', 'neither pages nor blocks'];

        yield 'other JSON' => ['{"products":[]}', 'neither pages nor blocks'];

        yield 'no list' => ['{"pages":"x"}', '"pages" in cms.json is not a list.'];

        yield 'no entry' => ['{"pages":{"key":1}}', 'Page "key" in cms.json is incomplete.'];

        yield 'no fields' => ['{"blocks":{"key":{"stores":[]}}}', 'Block "key" in cms.json is incomplete.'];

        yield 'no store views' => ['{"blocks":{"key":{"cms":{}}}}', 'Block "key" in cms.json is incomplete.'];

        yield 'no identifier' => ['{"blocks":[{"cms":{"title":"T"},"stores":[]}]}', 'Block "0" in cms.json has no identifier or no title.'];

        yield 'no title' => ['{"blocks":[{"cms":{"identifier":"x"},"stores":[]}]}', 'Block "0" in cms.json has no identifier or no title.'];

        yield 'empty title' => ['{"blocks":[{"cms":{"identifier":"x","title":false},"stores":[]}]}', 'has no identifier or no title.'];

        yield 'nested value' => [
            '{"blocks":[{"cms":{"identifier":"x","title":"T","content":["y"]},"stores":[]}]}',
            'Block "0" in cms.json has an invalid value for "content".',
        ];
    }

    private function format(): ArchiveFormat
    {
        return new ArchiveFormat(new MediaReferences());
    }
}
