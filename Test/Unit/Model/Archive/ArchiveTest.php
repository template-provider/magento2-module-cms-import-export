<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Test\Unit\Model\Archive;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use TemplateProvider\CmsImportExport\Model\Archive\ArchiveReader;
use TemplateProvider\CmsImportExport\Model\Archive\ArchiveWriter;
use TemplateProvider\CmsImportExport\Model\Archive\OpenArchive;
use TemplateProvider\CmsImportExport\Model\ImportExportException;
use ValueError;
use ZipArchive;

/**
 * @internal
 */
#[CoversClass(ArchiveReader::class)]
#[CoversClass(ArchiveWriter::class)]
#[CoversClass(OpenArchive::class)]
final class ArchiveTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/cms-ie-' . bin2hex(random_bytes(8)) . '.zip';
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    public function test_reads_what_was_written(): void
    {
        (new ArchiveWriter())->write($this->path, '{"a":1}', ['wysiwyg/test.php' => __FILE__]);
        $archive = (new ArchiveReader(1000, 1_000_000))->open($this->path);

        self::assertSame('{"a":1}', $archive->content());
        self::assertTrue($archive->hasMedia('wysiwyg/test.php'));
        self::assertFalse($archive->hasMedia('test.php'));
        $archive->checkMedia(['wysiwyg/test.php']);
        self::assertSame(file_get_contents(__FILE__), stream_get_contents($archive->mediaStream('wysiwyg/test.php')));
        $archive->close();

        $this->expectException(ValueError::class);
        $archive->hasMedia('wysiwyg/test.php');
    }

    public function test_nobody_else_can_read_an_archive(): void
    {
        $umask = umask(0);

        try {
            (new ArchiveWriter())->write($this->path, '{}', []);
            self::assertSame(0, umask());
        } finally {
            umask($umask);
        }

        self::assertSame(0o660, fileperms($this->path) & 0o777);
    }

    public function test_never_overwrites_an_archive(): void
    {
        $this->create(['cms.json' => '{}']);

        $this->expectException(ImportExportException::class);
        $this->expectExceptionMessage($this->path . ' cannot be written.');

        (new ArchiveWriter())->write($this->path, '', []);
    }

    public function test_reports_a_file_that_cannot_be_added(): void
    {
        try {
            (new ArchiveWriter())->write($this->path, '{}', ['b.png' => __FILE__, 'a.png' => __DIR__ . '/missing.png']);
            self::fail('The missing file was not noticed.');
        } catch (ImportExportException $exception) {
            self::assertSame(__DIR__ . '/missing.png cannot be read.', $exception->getMessage());
        }

        self::assertFileDoesNotExist($this->path);
    }

    public function test_refuses_other_files(): void
    {
        $this->expectException(ImportExportException::class);
        $this->expectExceptionMessage(__FILE__ . ' is not a readable ZIP archive.');

        (new ArchiveReader(1000, 1_000_000))->open(__FILE__);
    }

    public function test_needs_the_content(): void
    {
        $this->create(['other.json' => '{}']);
        $this->expectExceptionObject(new ImportExportException('The archive does not contain cms.json.'));

        (new ArchiveReader(1000, 1_000_000))->open($this->path)->content();
    }

    public function test_the_size_limit_of_the_content(): void
    {
        $this->create(['cms.json' => str_repeat('a', 1000)]);
        self::assertSame(1000, \strlen((new ArchiveReader(1000, 1))->open($this->path)->content()));

        $this->expectExceptionObject(
            new ImportExportException('cms.json would take 1000 bytes when unpacked, only 999 are allowed.'),
        );
        (new ArchiveReader(999, 1))->open($this->path)->content();
    }

    public function test_the_size_limit_of_all_media_files_together(): void
    {
        $this->create(['media/a.png' => str_repeat('a', 600), 'media/b.png' => str_repeat('b', 400)]);
        (new ArchiveReader(1, 1000))->open($this->path)->checkMedia(['a.png', 'b.png']);

        $this->expectExceptionObject(
            new ImportExportException('All media files would take 1000 bytes when unpacked, only 999 are allowed.'),
        );
        (new ArchiveReader(1, 999))->open($this->path)->checkMedia(['a.png', 'b.png']);
    }

    /**
     * A ZIP bomb may lie about its size.
     */
    public function test_never_unpacks_more_than_the_stated_size(): void
    {
        $this->create(['cms.json' => str_repeat('a', 100_000)]);
        $data = (string) file_get_contents($this->path);
        file_put_contents($this->path, str_replace(pack('V', 100_000), pack('V', 10), $data));

        $this->expectExceptionObject(new ImportExportException('cms.json in the archive is damaged.'));
        (new ArchiveReader(1000, 1_000_000))->open($this->path)->content();
    }

    public function test_notices_changed_data(): void
    {
        $this->create(['media/a.png' => 'original']);
        $data = (string) file_get_contents($this->path);
        file_put_contents($this->path, str_replace('original', 'modified', $data));

        $this->expectExceptionObject(new ImportExportException('media/a.png in the archive is damaged.'));
        $this->withoutWarnings(fn () => (new ArchiveReader(1000, 1_000_000))->open($this->path)->checkMedia(['a.png']));
    }

    public function test_reports_encrypted_files(): void
    {
        $zip = new ZipArchive();
        $zip->open($this->path, ZipArchive::CREATE);
        $zip->addFromString('cms.json', '{}');
        $zip->setEncryptionName('cms.json', ZipArchive::EM_AES_256, 'secret');
        $zip->close();

        $this->expectExceptionObject(
            new ImportExportException('cms.json in the archive cannot be read, is it encrypted?'),
        );
        (new ArchiveReader(1000, 1_000_000))->open($this->path)->content();
    }

    /**
     * Magento turns the warnings of PHP into exceptions. The code must notice the problem without them as well.
     *
     * @param callable(): void $action
     */
    private function withoutWarnings(callable $action): void
    {
        set_error_handler(static fn (): bool => true);

        try {
            $action();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * @param array<string, string> $files
     */
    private function create(array $files): void
    {
        $zip = new ZipArchive();
        $zip->open($this->path, ZipArchive::CREATE);

        foreach ($files as $name => $data) {
            $zip->addFromString($name, $data);
            $zip->setCompressionName($name, \strlen($data) > 10 ? ZipArchive::CM_DEFLATE : ZipArchive::CM_STORE);
        }

        $zip->close();
    }
}
