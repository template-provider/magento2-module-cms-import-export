<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Test\Unit\Model;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TemplateProvider\CmsImportExport\Model\Action;
use TemplateProvider\CmsImportExport\Model\Archive\ArchiveFormat;
use TemplateProvider\CmsImportExport\Model\Archive\ArchiveReader;
use TemplateProvider\CmsImportExport\Model\Archive\OpenArchive;
use TemplateProvider\CmsImportExport\Model\Entry;
use TemplateProvider\CmsImportExport\Model\EntryType;
use TemplateProvider\CmsImportExport\Model\Importer;
use TemplateProvider\CmsImportExport\Model\ImportExportException;
use TemplateProvider\CmsImportExport\Model\ImportMode;
use TemplateProvider\CmsImportExport\Model\ImportResult;
use TemplateProvider\CmsImportExport\Model\Magento\CmsStorage;
use TemplateProvider\CmsImportExport\Model\Magento\MediaStorage;
use TemplateProvider\CmsImportExport\Model\MediaPath;
use TemplateProvider\CmsImportExport\Model\MediaReferences;
use TemplateProvider\CmsImportExport\Model\PlannedEntry;
use TemplateProvider\CmsImportExport\Model\Planner;

/**
 * The archive contains old.png, which this shop has already, and new.png, but not here.png, which this shop has.
 *
 * @internal
 */
#[CoversClass(Importer::class)]
#[CoversClass(ImportResult::class)]
#[CoversClass(PlannedEntry::class)]
final class ImporterTest extends TestCase
{
    private const string CONTENT = '{{media url="/old.png"}}{{media url="new.png"}}{{media url="here.png"}}'
        . '{{media url="gone.png"}}{{media url="../x.png"}}';

    /** @var list<string> what has been written, in this order */
    private array $written = [];

    private bool $isClosed = false;

    public function test_saves_content_and_media(): void
    {
        $result = $this->import($this->entries());

        self::assertSame(['create one', 'update two', 'old.png from /old.png', 'new.png from new.png'], $this->written);
        self::assertSame(['old.png', 'new.png'], $result->media);
        self::assertSame(4, $result->count());
        self::assertCount(4, $result->entries);
        self::assertSame([
            'Block "one" (de): gone.png is neither in the archive nor in this shop.',
            'Block "one" (de): ../x.png is not a media file that may be imported.',
            'cache',
            'warning of one',
            'warning of four',
        ], $result->warnings);
        self::assertTrue($this->isClosed);
    }

    public function test_keeps_existing_media(): void
    {
        $result = $this->import($this->entries(), ImportMode::Skip);

        self::assertSame(['new.png'], $result->media);
        self::assertCount(5, $result->warnings);
    }

    public function test_leaves_media_alone(): void
    {
        $result = $this->import($this->entries(), ImportMode::None);

        self::assertSame(['create one', 'update two'], $this->written);
        self::assertSame([], $result->media);
        self::assertSame(['cache', 'warning of one', 'warning of four'], $result->warnings);
    }

    public function test_a_dry_run_reports_the_same_but_writes_nothing(): void
    {
        $expected = $this->import($this->entries());
        $this->written = [];
        $result = $this->import($this->entries(), dryRun: true);

        self::assertSame(var_export($expected->entries, true), var_export($result->entries, true));
        self::assertSame($expected->media, $result->media);
        self::assertSame(array_values(array_diff($expected->warnings, ['cache'])), $result->warnings);
        self::assertSame([], $this->written);
    }

    public function test_writes_nothing_if_a_media_file_is_damaged(): void
    {
        try {
            $this->import($this->entries(), isDamaged: true);
            self::fail('The damage was not noticed.');
        } catch (ImportExportException $exception) {
            self::assertSame('damaged: /old.png new.png', $exception->getMessage());
        }

        self::assertSame([], $this->written);
        self::assertTrue($this->isClosed);
    }

    /**
     * @param list<PlannedEntry> $entries
     */
    private function import(
        array $entries,
        ImportMode $mediaMode = ImportMode::Update,
        bool $dryRun = false,
        bool $isDamaged = false,
    ): ImportResult {
        $archive = self::createStub(OpenArchive::class);
        $archive->method('content')->willReturn('json');
        $archive->method('hasMedia')->willReturnCallback(
            static fn (string $reference): bool => \in_array($reference, ['/old.png', 'new.png', '../x.png'], true),
        );
        $archive->method('mediaStream')->willReturnArgument(0);
        $archive->method('close')->willReturnCallback(function (): void {
            $this->isClosed = true;
        });
        $archive->method('checkMedia')->willReturnCallback(static function (array $references) use ($isDamaged): void {
            if ($isDamaged) {
                throw new ImportExportException('damaged: ' . implode(' ', array_filter($references, is_string(...))));
            }
        });
        $reader = self::createStub(ArchiveReader::class);
        $reader->method('open')->willReturnMap([['/path/a.zip', $archive]]);
        $decoded = array_map(static fn (PlannedEntry $planned): Entry => $planned->entry, $entries);
        $format = self::createStub(ArchiveFormat::class);
        $format->method('decode')->willReturnMap([['json', $decoded]]);
        $planner = self::createStub(Planner::class);
        $planner->method('plan')->willReturnMap([[$decoded, ImportMode::Skip, $entries]]);

        $importer = new Importer(
            $reader,
            $format,
            $planner,
            $this->cmsStorage(),
            new MediaReferences(),
            new MediaPath(['png' => 'png']),
            $this->mediaStorage(),
        );

        return $importer->import('/path/a.zip', ImportMode::Skip, $mediaMode, $dryRun);
    }

    private function cmsStorage(): CmsStorage
    {
        $storage = self::createStub(CmsStorage::class);
        $storage->method('save')->willReturnCallback(function (array $entries, callable $beforeCommit): array {
            foreach ($entries as $entry) {
                if (!$entry instanceof PlannedEntry) {
                    throw new RuntimeException('Not planned');
                }

                $this->written[] = $entry->action->value . ' ' . $entry->entry->identifier;
            }

            $beforeCommit();

            return ['cache'];
        });

        return $storage;
    }

    private function mediaStorage(): MediaStorage
    {
        $storage = self::createStub(MediaStorage::class);
        $storage->method('exists')->willReturnCallback(
            static fn (string $path): bool => \in_array($path, ['old.png', 'here.png'], true),
        );
        $storage->method('write')->willReturnCallback(function (string $path, string $source): void {
            $this->written[] = $path . ' from ' . $source;
        });

        return $storage;
    }

    /**
     * @return list<PlannedEntry>
     */
    private function entries(): array
    {
        return [
            $this->planned('one', Action::Create, self::CONTENT, ['warning of one']),
            $this->planned('two', Action::Update, '{{media url="new.png"}}', []),
            $this->planned('three', Action::Skip, '{{media url="missing.png"}}', []),
            $this->planned('four', Action::Omit, '{{media url="missing.png"}}', ['warning of four']),
        ];
    }

    /**
     * @param list<string> $warnings
     */
    private function planned(string $identifier, Action $action, string $content, array $warnings): PlannedEntry
    {
        $entry = new Entry(EntryType::Block, $identifier, ['content' => $content], ['de'], null);

        return new PlannedEntry($entry, $action, [2], $entry->fields, null, $warnings);
    }
}
