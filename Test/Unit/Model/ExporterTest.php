<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Test\Unit\Model;

use Magento\Cms\Model\Page;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use TemplateProvider\CmsImportExport\Model\Archive\ArchiveFormat;
use TemplateProvider\CmsImportExport\Model\Archive\ArchiveWriter;
use TemplateProvider\CmsImportExport\Model\EntryType;
use TemplateProvider\CmsImportExport\Model\Exporter;
use TemplateProvider\CmsImportExport\Model\ExportResult;
use TemplateProvider\CmsImportExport\Model\Magento\CmsStorage;
use TemplateProvider\CmsImportExport\Model\Magento\ExportDirectory;
use TemplateProvider\CmsImportExport\Model\Magento\MediaStorage;
use TemplateProvider\CmsImportExport\Model\Magento\Themes;
use TemplateProvider\CmsImportExport\Model\MediaPath;
use TemplateProvider\CmsImportExport\Model\MediaReferences;
use TemplateProvider\CmsImportExport\Model\StoreViews;

/**
 * @internal
 */
#[CoversClass(Exporter::class)]
#[CoversClass(ExportResult::class)]
final class ExporterTest extends TestCase
{
    /** @var list<array{string, string, array<mixed>}> path, content and media of the written archives */
    private array $written = [];

    public function test_writes_pages_with_their_media(): void
    {
        $result = $this->export([
            $this->page([
                'identifier' => 'home',
                'title' => 'Home',
                'content' => '{{media url="/a.png"}} {{media url="missing.png"}} {{media url="../b.png"}} {{media url="c.png"}}',
                'custom_theme' => '3',
                'sort_order' => ['no scalar'],
                'layout_update_selected' => 'wide',
            ]),
            $this->page(['identifier' => 'orphan', 'title' => 'O', 'content' => '{{media url="missing.png"}}'], []),
            $this->page(['identifier' => 'plain', 'title' => 'P', 'content' => null, 'layout_update_selected' => '']),
        ]);

        self::assertSame('/export/new.zip', $result->path);
        self::assertSame(2, $result->entries);
        self::assertSame(2, $result->media);
        self::assertSame([
            'Page "home" (de): select its custom layout update by hand after the import.',
            'Page "home" (de): missing.png does not exist.',
            'Page "home" (de): ../b.png is not a media file that may be exported.',
            'Page "orphan" () is left out, because it belongs to no store view.',
        ], $result->warnings);

        self::assertCount(1, $this->written);
        [$path, $json, $media] = $this->written[0];
        self::assertSame('/export/new.zip', $path);
        self::assertSame(['/a.png' => '/media/a.png', 'c.png' => '/media/c.png'], $media);
        $entries = (new ArchiveFormat(new MediaReferences()))->decode($json);
        self::assertSame(['home', 'plain'], array_column($entries, 'identifier'));
        self::assertSame('frontend/Magento/luma', $entries[0]->theme);
        self::assertNull($entries[1]->theme);
        self::assertSame('3', $entries[0]->fields['custom_theme']);
        self::assertNull($entries[0]->fields['sort_order']);
        self::assertSame(EntryType::Page->fields(), array_keys($entries[0]->fields));
    }

    public function test_writes_no_empty_archive(): void
    {
        $result = $this->export([$this->page(['identifier' => 'orphan', 'title' => 'O'], [])]);

        self::assertNull($result->path);
        self::assertSame([0, 0], [$result->entries, $result->media]);
        self::assertCount(1, $result->warnings);
        self::assertSame([], $this->written);
    }

    /**
     * @param list<Page> $pages
     */
    private function export(array $pages): ExportResult
    {
        $storage = self::createStub(CmsStorage::class);
        $storage->method('all')->willReturnMap([[EntryType::Page, $pages]]);
        $storage->method('storeIds')->willReturnCallback(static fn (Page $page): mixed => $page->getData('store_id'));
        $storeViews = self::createStub(StoreViews::class);
        $storeViews->method('codes')->willReturnMap([[[2], ['de']], [[], []]]);
        $themes = self::createStub(Themes::class);
        $themes->method('path')->willReturnMap([[3, 'frontend/Magento/luma'], [0, null], [1, 'frontend/Magento/blank']]);
        $media = self::createStub(MediaStorage::class);
        $media->method('exists')->willReturnCallback(static fn (string $path): bool => 'missing.png' !== $path);
        $media->method('absolutePath')->willReturnCallback(static fn (string $path): string => '/media/' . $path);
        $writer = self::createStub(ArchiveWriter::class);
        $writer->method('write')->willReturnCallback(function (string $path, string $content, array $media): void {
            $this->written[] = [$path, $content, $media];
        });
        $directory = self::createStub(ExportDirectory::class);
        $directory->method('newArchive')->willReturn('/export/new.zip');

        return (new Exporter(
            $storage,
            $storeViews,
            $themes,
            new MediaReferences(),
            new MediaPath(['png' => 'png'], []),
            $media,
            new ArchiveFormat(new MediaReferences()),
            $writer,
            $directory,
        ))->export(EntryType::Page);
    }

    /**
     * @param array<string, mixed> $data
     * @param list<int> $storeIds
     */
    private function page(array $data, array $storeIds = [2]): Page
    {
        $data['store_id'] = $storeIds;
        $page = self::createStub(Page::class);
        $page->method('getData')->willReturnCallback(static fn (string $key): mixed => $data[$key] ?? null);
        $page->method('getIdentifier')->willReturn($data['identifier']);

        return $page;
    }
}
