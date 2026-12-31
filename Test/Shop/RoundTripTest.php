<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Test\Shop;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * From one shop into another, which has the same store views with other IDs.
 *
 * @internal
 */
#[CoversNothing]
final class RoundTripTest extends ShopTestCase
{
    public function test_an_empty_shop_gets_exactly_the_content_of_the_other(): void
    {
        $expected = $this->fillSource();
        $pages = $this->import($this->transfer('pages'));
        $blocks = $this->import($this->transfer('blocks'));

        self::assertSame($this->withoutIds($expected), $this->withoutIds($this->target->dump()));
        self::assertStringContainsString('A total of 6 item(s) have been imported/updated.', $pages->output);
        self::assertStringContainsString('A total of 8 item(s) have been imported/updated.', $blocks->output);
        self::assertSame('', $pages->errorOutput . $blocks->errorOutput);

        foreach (self::IMAGES as $image) {
            self::assertSame('content of ' . $image, $this->target->read('pub/media/' . $image));
        }

        self::assertSame([], glob($this->target->path('pub/media/wysiwyg/ie/.*.tmp')));

        // the same once more: nothing is created twice, and pages keep their IDs
        $before = $this->target->dump();
        $this->import('pages.zip');
        $this->import('blocks.zip');
        self::assertSame($before, $this->target->dump());
    }

    public function test_visitors_see_the_imported_page_at_once(): void
    {
        $page = static fn (string $content): array => [
            'cms' => ['identifier' => 'news', 'title' => 'News', 'page_layout' => '1column', 'content' => $content, 'is_active' => true],
            'stores' => ['admin'],
            'media' => [],
        ];
        $image = '<img src="{{media url="wysiwyg/ie/beach.png"}}"> {{block id="links"}}';
        $this->target->createArchive('1.zip', [$page('First ' . $image)], [$this->block('links', ['admin'], 'Imported block')], [
            'media/wysiwyg/ie/beach.png' => 'an image',
        ]);
        $this->target->createArchive('2.zip', [$page('Second')], []);

        $this->import('1.zip');
        $first = $this->request('news');
        self::assertStringContainsString('First <img src="http://localhost:8080/media/wysiwyg/ie/beach.png">', $first);
        self::assertStringContainsString('Imported block', $first);
        self::assertSame('an image', $this->request('media/wysiwyg/ie/beach.png'));

        // a dry run saves everything and takes it back; the pages in the cache are still right
        self::assertStringContainsString('X-Magento-Cache-Debug: HIT', $this->headers('news'));
        $this->import('2.zip', '--dry-run');
        self::assertStringContainsString('X-Magento-Cache-Debug: HIT', $this->headers('news'));
        self::assertStringContainsString('First', $this->request('news'));

        $this->import('2.zip');
        self::assertStringContainsString('X-Magento-Cache-Debug: MISS', $this->headers('news'));
        self::assertStringContainsString('Second', $this->request('news'));
    }

    public function test_the_custom_theme_is_found_by_its_path(): void
    {
        $this->source->fill(['pages' => [
            ['identifier' => 'themed', 'stores' => ['de'], 'title' => 'T', 'content' => 'x', 'custom_theme' => $this->themeId($this->source)],
        ]]);
        $archive = $this->transfer('pages');
        // IDs of themes depend on the order of installation
        $this->moveTheme(9001);

        try {
            $this->import($archive);
            self::assertSame('9001', $this->target->dump()['pages'][0]['custom_theme']);
        } finally {
            $this->moveTheme($this->themeId($this->source));
        }
    }

    /**
     * @param 'blocks'|'pages' $type
     * @param list<string> $expected
     */
    #[DataProvider('archivesOfTheReleasedVersion')]
    public function test_archives_of_version_1_1_1_can_be_imported(string $type, array $expected): void
    {
        $content = $this->fillSource();
        $this->target->addArchive('old.zip', __DIR__ . '/_files/' . $type . '-1.1.1.zip');
        $outcome = $this->import('old.zip', '--cms-mode=update', '--media-mode=update');

        $wanted = array_map(static function (array $item): array {
            // the old version forgot this field
            if (\array_key_exists('meta_title', $item)) {
                $item['meta_title'] = null;
            }

            return $item;
        }, array_values(array_filter($content[$type], static fn (array $item): bool => 'large' !== $item['identifier'])));
        self::assertSame(
            $this->withoutIds([...$content, $type => $wanted])[$type],
            $this->withoutIds($this->target->dump())[$type],
        );

        foreach ($expected as $image) {
            self::assertSame('image ' . basename($image) . "\n", $this->target->read('pub/media/' . $image));
        }

        // it also forgot images in single quotes or without quotes
        self::assertSame('blocks' === $type ? 2 : 0, substr_count($outcome->errorOutput, 'neither in the archive nor in this shop'));
    }

    /**
     * @return iterable<string, array{'blocks'|'pages', list<string>}>
     */
    public static function archivesOfTheReleasedVersion(): iterable
    {
        yield 'pages' => ['pages', ['wysiwyg/ie/beach.png', 'wysiwyg/ie/cloud.png']];

        yield 'blocks' => ['blocks', ['wysiwyg/ie/teaser.jpg']];
    }

    /**
     * @phpstan-impure
     */
    private function request(string $path): string
    {
        return (string) file_get_contents('http://localhost:8080/' . $path);
    }

    /**
     * @phpstan-impure
     */
    private function headers(string $path): string
    {
        $headers = get_headers('http://localhost:8080/' . $path);

        return false === $headers ? '' : implode("\n", array_filter($headers, is_string(...)));
    }

    private function themeId(Shop $shop): int
    {
        return (int) $shop->sql('SELECT theme_id FROM theme WHERE theme_path = "Magento/luma"');
    }

    private function moveTheme(int $id): void
    {
        $this->target->sql('UPDATE theme SET theme_id = ' . $id . ' WHERE theme_path = "Magento/luma"');
        $this->target->magento('cache:flush');
    }
}
