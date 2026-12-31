<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Test\Shop;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
#[CoversNothing]
final class ImportTest extends ShopTestCase
{
    public function test_existing_content_can_be_kept(): void
    {
        $this->target->fill(['blocks' => [['identifier' => 'links', 'stores' => ['de'], 'title' => 'old', 'content' => 'old']]]);
        $this->target->createArchive('a.zip', [], [$this->block('links', ['de']), $this->block('links', ['fr'])]);
        $this->import('a.zip', '--cms-mode=skip');

        self::assertSame([['links', 'old', ['de']], ['links', 'new', ['fr']]], $this->blocksOfTarget());
    }

    /**
     * @param array<string, null|string> $expected
     */
    #[DataProvider('mediaModes')]
    public function test_media_modes(string $mode, array $expected): void
    {
        $this->target->write('pub/media/wysiwyg/ie/old.png', 'old');
        $content = '{{media url="wysiwyg/ie/old.png"}} {{media url="wysiwyg/ie/new.png"}}';
        $this->target->createArchive('a.zip', [], [$this->block('links', ['de'], $content)], [
            'media/wysiwyg/ie/old.png' => 'replaced',
            'media/wysiwyg/ie/new.png' => 'new',
        ]);
        $this->import('a.zip', '--media-mode=' . $mode);

        self::assertSame($expected, [
            'old.png' => $this->target->read('pub/media/wysiwyg/ie/old.png'),
            'new.png' => $this->target->read('pub/media/wysiwyg/ie/new.png'),
        ]);
    }

    /**
     * @return iterable<string, array{string, array<string, null|string>}>
     */
    public static function mediaModes(): iterable
    {
        yield 'update' => ['update', ['old.png' => 'replaced', 'new.png' => 'new']];

        yield 'skip' => ['skip', ['old.png' => 'old', 'new.png' => 'new']];

        yield 'none' => ['none', ['old.png' => 'old', 'new.png' => null]];
    }

    public function test_a_dry_run_changes_nothing(): void
    {
        $before = $this->target->fill(['blocks' => [['identifier' => 'links', 'stores' => ['de'], 'title' => 'old', 'content' => 'old']]]);
        $this->target->createArchive(
            'a.zip',
            [],
            [$this->block('links', ['de'], '{{media url="wysiwyg/ie/a.png"}}'), $this->block('more', ['de'])],
            ['media/wysiwyg/ie/a.png' => 'a'],
        );
        $outcome = $this->import('a.zip', '--dry-run');

        self::assertSame(
            "update: Block \"links\" (de)\ncreate: Block \"more\" (de)\nmedia: wysiwyg/ie/a.png\n"
            . "A total of 3 item(s) would be imported/updated. Nothing has been changed.\n",
            $outcome->output,
        );
        self::assertSame($before, $this->target->dump());
        self::assertNull($this->target->read('pub/media/wysiwyg/ie/a.png'));
    }

    public function test_content_for_unknown_store_views_is_left_out_and_reported(): void
    {
        $this->target->createArchive('a.zip', [], [$this->block('one', ['nowhere']), $this->block('two', ['nowhere', 'de'])]);
        $outcome = $this->import('a.zip');

        self::assertSame([['two', 'new', ['de']]], $this->blocksOfTarget());
        self::assertStringContainsString('"one" (nowhere) is left out', $outcome->errorOutput);
        self::assertStringContainsString('"two" (nowhere, de): this shop has no store view nowhere.', $outcome->errorOutput);
    }

    public function test_a_block_for_several_store_views_is_split_like_in_the_archive(): void
    {
        $this->target->fill(['blocks' => [
            ['identifier' => 'links', 'stores' => ['de', 'fr', 'default'], 'title' => 'old', 'content' => 'old'],
        ]]);
        $this->target->createArchive('a.zip', [], [$this->block('links', ['de'], 'german'), $this->block('links', ['fr'], 'french')]);
        $outcome = $this->import('a.zip');

        self::assertSame([['links', 'german', ['de']], ['links', 'french', ['fr']]], $this->blocksOfTarget());
        self::assertStringContainsString('disappears from store views it has here but not in the archive: default.', $outcome->errorOutput);
    }

    public function test_never_leaves_two_blocks_with_the_same_identifier_in_a_store_view(): void
    {
        $before = $this->target->fill(['blocks' => [
            ['identifier' => 'links', 'stores' => ['de'], 'title' => 'german', 'content' => 'x'],
            ['identifier' => 'links', 'stores' => ['fr'], 'title' => 'french', 'content' => 'x'],
        ]]);
        $this->target->createArchive('a.zip', [], [$this->block('first', ['de']), $this->block('links', ['de', 'fr'])]);
        $outcome = $this->target->import('a.zip');

        self::assertSame(1, $outcome->exitCode);
        self::assertStringContainsString('would replace 2 different ones', $outcome->errorOutput);
        self::assertSame($before, $this->target->dump());
    }

    public function test_imports_nothing_if_magento_refuses_one_page(): void
    {
        $page = [
            'cms' => ['identifier' => 'Not Allowed!', 'title' => 'P', 'content' => 'x', 'is_active' => true],
            'stores' => ['de'],
        ];
        $good = $page;
        $good['cms']['identifier'] = 'good';
        $good['cms']['content'] = '{{media url="wysiwyg/ie/a.png"}}';
        $this->target->createArchive('a.zip', [$good, $page], [], ['media/wysiwyg/ie/a.png' => 'a']);
        $outcome = $this->target->import('a.zip');

        self::assertSame(1, $outcome->exitCode);
        self::assertStringContainsString('Page "Not Allowed!" (de) cannot be saved', $outcome->errorOutput);
        self::assertSame([], $this->target->dump()['pages']);
        self::assertSame('0', $this->target->sql('SELECT COUNT(*) FROM url_rewrite WHERE request_path = "good"'));
        self::assertNull($this->target->read('pub/media/wysiwyg/ie/a.png'));
    }

    public function test_imports_nothing_if_a_media_file_cannot_be_written(): void
    {
        $this->target->write('pub/media/wysiwyg/ie/locked/x.txt', '');
        chmod($this->target->path('pub/media/wysiwyg/ie/locked'), 0o500);
        $this->target->createArchive('a.zip', [], [$this->block('links', ['de'], '{{media url="wysiwyg/ie/locked/a.png"}}')], [
            'media/wysiwyg/ie/locked/a.png' => 'a',
        ]);

        try {
            $outcome = $this->target->import('a.zip');
        } finally {
            chmod($this->target->path('pub/media/wysiwyg/ie/locked'), 0o700);
        }

        self::assertSame(1, $outcome->exitCode);
        self::assertStringContainsString('No page and no block has been imported.', $outcome->errorOutput);
        self::assertSame([], $this->target->dump()['blocks']);
    }

    public function test_a_malicious_archive_writes_only_media_files(): void
    {
        $names = [
            '../../pub/evil.php', '../evil.png', 'wysiwyg/ie/evil.php', 'wysiwyg/ie/evil.php.png', 'wysiwyg/ie/.htaccess',
            'wysiwyg/ie/.user.ini', '/../../evil.png', 'wysiwyg/ie/evil.phtml',
        ];
        $content = implode(' ', array_map(static fn (string $name): string => '{{media url="' . $name . '"}}', $names));
        $files = ['../../evil.php' => 'x', '/evil.php' => 'x', 'media/wysiwyg/ie/unused.php' => 'x'];

        foreach ($names as $name) {
            $files['media/' . $name] = 'x';
        }

        $this->target->createArchive('a.zip', [], [$this->block('links', ['de'], $content, ['title' => 'new'])], $files);
        $outcome = $this->import('a.zip');

        self::assertSame(\count($names), substr_count($outcome->errorOutput, 'is not a media file that may be imported'));
        self::assertSame([['links', 'new', ['de']]], $this->blocksOfTarget());
        self::assertNull($this->target->read('evil.png'));
        self::assertNull($this->target->read('pub/evil.png'));
        self::assertNull($this->target->read('pub/evil.php'));
        self::assertSame([], glob($this->target->path('pub/media/wysiwyg/ie/*evil*')));
        self::assertNull($this->target->read('pub/media/wysiwyg/ie/.htaccess'));
        self::assertNull($this->target->read('pub/media/wysiwyg/ie/.user.ini'));
        self::assertDirectoryDoesNotExist($this->target->path('var/cms-import-export/extract'));
    }

    /**
     * @param list<string> $options
     */
    #[DataProvider('wrongCalls')]
    public function test_wrong_calls_fail_with_a_message(array $options, int $exitCode, string $message): void
    {
        $this->target->write('var/cms-import-export/export/text.zip', 'this is not an archive');
        $this->target->createArchive('empty.zip', [], []);
        $outcome = $this->target->magento('template-provider:import:cms-data', ...$options);

        self::assertSame($exitCode, $outcome->exitCode, $outcome->all());
        self::assertStringContainsString($message, $outcome->errorOutput);
    }

    /**
     * @return iterable<string, array{list<string>, int, string}>
     */
    public static function wrongCalls(): iterable
    {
        yield 'no file' => [[], 2, 'Please name the archive with --file-name.'];

        yield 'unknown mode' => [['--file-name=empty.zip', '--cms-mode=replace'], 2, '--cms-mode must be update or skip'];

        yield 'mode only for media' => [['--file-name=empty.zip', '--cms-mode=none'], 2, '--cms-mode must be update or skip'];

        yield 'unknown media mode' => [['--file-name=empty.zip', '--media-mode=x'], 2, '--media-mode must be update, skip or none'];

        yield 'missing file' => [['--file-name=missing.zip'], 1, 'missing.zip is not a readable ZIP archive'];

        yield 'no archive' => [['--file-name=text.zip'], 1, 'text.zip is not a readable ZIP archive'];
    }
}
