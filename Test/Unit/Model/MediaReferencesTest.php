<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Test\Unit\Model;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TemplateProvider\CmsImportExport\Model\MediaReferences;

/**
 * @internal
 */
#[CoversClass(MediaReferences::class)]
final class MediaReferencesTest extends TestCase
{
    /**
     * @param list<string> $expected
     */
    #[DataProvider('contents')]
    public function test_finds_all_files(string $content, array $expected): void
    {
        self::assertSame($expected, (new MediaReferences())->find($content));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function contents(): iterable
    {
        yield 'double quotes' => ['<img src="{{media url="wysiwyg/a b.png"}}">', ['wysiwyg/a b.png']];

        yield 'single quotes' => ["{{media url='a.png'}}", ['a.png']];

        yield 'entities' => ['{{media url=&quot;a.png&quot;}}{{media url=&#39;b.png&#39;}}{{media url=&#039;c.png&#039;}}{{media url=&apos;d.png&apos;}}', ['a.png', 'b.png', 'c.png', 'd.png']];

        yield 'Page Builder' => ['data-background-images="{\&quot;desktop_image\&quot;:\&quot;{{media url=wysiwyg/a.png}}\&quot;}"', ['wysiwyg/a.png']];

        yield 'escaped quotes' => ['{{media url=\&quot;a.png\&quot;}}{{media url=\"b.png\"}}{{media url=\\\'c.png\\\'}}', ['a.png', 'b.png', 'c.png']];

        yield 'spaces and other parameters' => ["{{media  _secure=\"1\"\n url = \"a.png\" x=\"y\"}}", ['a.png']];

        yield 'each file once' => ['{{media url="b.png"}}{{media url="b.png"}}{{media url="a.png"}}', ['b.png', 'a.png']];

        yield 'other directives' => ['{{store url="a.png"}} {{media}} {{media url=""}} {{mediaurl="x.png"}} media url="b.png"', []];

        yield 'nothing' => ['', []];
    }
}
