<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Test\Shop;

use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase;

abstract class ShopTestCase extends TestCase
{
    protected const array IMAGES = [
        'wysiwyg/ie/beach.png',
        'wysiwyg/ie/cloud.png',
        'wysiwyg/ie/teaser.jpg',
        'wysiwyg/ie/row.webp',
        'wysiwyg/ie/single.gif',
    ];

    protected Shop $source;

    protected Shop $target;

    #[Before]
    final protected function openShops(): void
    {
        $this->source = new Shop('/magento/source');
        $this->target = new Shop('/magento/target');
        $this->source->reset();
        $this->target->reset();
    }

    /**
     * @return array{pages: list<array<mixed>>, blocks: list<array<mixed>>}
     */
    final protected function fillSource(): array
    {
        /** @var array{pages: list<array<mixed>>, blocks: list<array<mixed>>} $content */
        $content = json_decode(
            (string) file_get_contents(__DIR__ . '/_files/content.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $content['blocks'][] = [
            'identifier' => 'large',
            'stores' => ['admin'],
            'title' => 'Large',
            'content' => '<p>' . str_repeat('Lorem ipsum äöü. ', 100_000) . '</p>',
            'is_active' => 1,
        ];

        foreach (self::IMAGES as $image) {
            $this->source->write('pub/media/' . $image, 'content of ' . $image);
        }

        return $this->source->fill($content);
    }

    /**
     * Exports one kind of content of the source shop and hands the archive to the target shop.
     */
    final protected function transfer(string $type): string
    {
        array_map(unlink(...), $this->source->archives());
        $outcome = $this->source->export($type);
        self::assertSame(0, $outcome->exitCode, $outcome->all());
        $archives = $this->source->archives();
        self::assertCount(1, $archives);
        $this->target->addArchive($type . '.zip', $archives[0]);

        return $type . '.zip';
    }

    final protected function import(string $fileName, string ...$options): Outcome
    {
        $outcome = $this->target->import($fileName, ...$options);
        self::assertSame(0, $outcome->exitCode, $outcome->all());

        return $outcome;
    }

    /**
     * @param list<string> $stores
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    final protected function block(string $identifier, array $stores, string $content = 'new', array $fields = []): array
    {
        return [
            'cms' => $fields + ['identifier' => $identifier, 'title' => $content, 'content' => $content, 'is_active' => true],
            'stores' => $stores,
            'media' => [],
        ];
    }

    /**
     * @param array{pages: list<array<mixed>>, blocks: list<array<mixed>>} $content
     *
     * @return array{pages: list<array<mixed>>, blocks: list<array<mixed>>} without IDs of the database
     */
    final protected function withoutIds(array $content): array
    {
        foreach (['pages', 'blocks'] as $type) {
            foreach (array_keys($content[$type]) as $key) {
                unset($content[$type][$key]['id']);
            }
        }

        return $content;
    }

    /**
     * @return list<array{mixed, mixed, mixed}> identifier, title and store views of all blocks
     */
    final protected function blocksOfTarget(): array
    {
        return array_map(
            static fn (array $block): array => [$block['identifier'], $block['title'], $block['stores']],
            $this->target->dump()['blocks'],
        );
    }
}
