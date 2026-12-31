<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Test\Shop;

use PHPUnit\Framework\Attributes\CoversNothing;
use ZipArchive;

/**
 * @internal
 */
#[CoversNothing]
final class ExportTest extends ShopTestCase
{
    public function test_exports_within_the_same_second_do_not_overwrite_each_other(): void
    {
        $this->source->fill([
            'pages' => [['identifier' => 'news', 'stores' => ['de'], 'title' => 'P', 'content' => 'x']],
            'blocks' => [['identifier' => 'links', 'stores' => ['de'], 'title' => 'B', 'content' => 'x']],
        ]);

        // starting the command takes about a second, so some of these meet
        for ($i = 0; $i < 3; ++$i) {
            self::assertSame(0, $this->source->export('pages')->exitCode);
            self::assertSame(0, $this->source->export('blocks')->exitCode);
        }

        self::assertCount(6, $this->source->archives());
    }

    public function test_only_media_files_get_into_the_archive(): void
    {
        $this->source->write('pub/media/wysiwyg/ie/script.php', '<?php');
        $this->source->write('pub/media/wysiwyg/ie/.htaccess', 'Deny');
        $this->source->fill(['blocks' => [['identifier' => 'curious', 'stores' => ['de'], 'title' => 'B', 'content' => <<<'HTML'
            {{media url="../../app/etc/env.php"}} {{media url="wysiwyg/../../../app/etc/env.php"}}
            {{media url="wysiwyg/ie/script.php"}} {{media url=wysiwyg/ie/.htaccess}} {{media url="wysiwyg/ie/missing.png"}}
            HTML]]]);
        $outcome = $this->source->export('blocks');

        self::assertSame(0, $outcome->exitCode);
        self::assertSame(4, substr_count($outcome->errorOutput, 'is not a media file that may be exported'));
        self::assertStringContainsString('wysiwyg/ie/missing.png does not exist', $outcome->errorOutput);
        $zip = new ZipArchive();
        $zip->open($this->source->archives()[0]);
        self::assertSame(1, $zip->numFiles);
    }

    public function test_content_that_visitors_cannot_see_does_not_stop_the_export(): void
    {
        $this->source->fill(['pages' => [
            ['identifier' => 'no-content', 'stores' => ['de'], 'title' => 'P', 'content' => null],
            ['identifier' => 'no-store', 'stores' => ['de'], 'title' => 'P', 'content' => 'x'],
        ]]);
        // happens when its last store view gets deleted
        $this->source->sql('DELETE s FROM cms_page_store s JOIN cms_page p USING (page_id) WHERE p.identifier = "no-store"');
        $outcome = $this->source->export('pages');

        self::assertSame(0, $outcome->exitCode, $outcome->all());
        self::assertStringContainsString('Exported 1 pages and 0 media files', $outcome->output);
        self::assertStringContainsString('"no-store" () is left out', $outcome->errorOutput);
    }

    public function test_private_files_of_customers_do_not_get_into_the_archive(): void
    {
        $this->source->write('pub/media/customer/ie/passport.jpg', 'private');
        $this->source->fill(['blocks' => [[
            'identifier' => 'curious', 'stores' => ['de'], 'title' => 'B', 'content' => '{{media url="customer/ie/passport.jpg"}}',
        ]]]);
        $outcome = $this->source->export('blocks');

        self::assertSame(0, $outcome->exitCode);
        self::assertStringContainsString('customer/ie/passport.jpg is not a media file that may be exported', $outcome->errorOutput);
        $zip = new ZipArchive();
        $zip->open($this->source->archives()[0]);
        self::assertSame(1, $zip->numFiles);
    }

    public function test_names_a_media_file_that_cannot_be_read(): void
    {
        $this->source->write('pub/media/wysiwyg/ie/secret.png', 'x');
        chmod($this->source->path('pub/media/wysiwyg/ie/secret.png'), 0);
        $this->source->fill(['blocks' => [[
            'identifier' => 'links', 'stores' => ['de'], 'title' => 'B', 'content' => '{{media url="wysiwyg/ie/secret.png"}}',
        ]]]);
        $outcome = $this->source->export('blocks');

        self::assertSame(1, $outcome->exitCode);
        self::assertStringContainsString('pub/media/wysiwyg/ie/secret.png cannot be read.', $outcome->errorOutput);
        self::assertStringNotContainsString('ZipArchive', $outcome->errorOutput);
        self::assertSame([], $this->source->archives());
    }

    public function test_the_archive_is_private_even_if_the_directory_is_not(): void
    {
        $directory = $this->source->path('var/cms-import-export/export');

        if (!is_dir($directory)) {
            mkdir($directory, recursive: true);
        }

        $this->source->fill(['blocks' => [['identifier' => 'links', 'stores' => ['de'], 'title' => 'B', 'content' => 'x']]]);
        $mode = (int) fileperms($directory);
        chmod($directory, 0o777);

        try {
            self::assertSame(0, $this->source->export('blocks')->exitCode);
        } finally {
            chmod($directory, $mode & 0o777);
        }

        self::assertSame(0, fileperms($this->source->archives()[0]) & 0o117);
    }

    public function test_other_users_of_the_server_cannot_read_the_archive(): void
    {
        if (is_dir($this->source->path('var/cms-import-export/export'))) {
            rmdir($this->source->path('var/cms-import-export/export'));
        }

        $this->source->fill(['blocks' => [['identifier' => 'links', 'stores' => ['de'], 'title' => 'B', 'content' => 'x']]]);
        $this->source->export('blocks');
        $archive = $this->source->archives()[0];

        self::assertSame(0, fileperms(\dirname($archive)) & 0o007);
    }

    public function test_an_empty_shop_has_nothing_to_export(): void
    {
        $outcome = $this->source->export('pages');

        self::assertSame(0, $outcome->exitCode);
        self::assertSame("There are no pages to export.\n", $outcome->output);
        self::assertSame([], $this->source->archives());
    }
}
