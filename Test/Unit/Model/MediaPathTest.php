<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Test\Unit\Model;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use TemplateProvider\CmsImportExport\Model\MediaPath;

/**
 * @internal
 */
#[CoversClass(MediaPath::class)]
final class MediaPathTest extends TestCase
{
    #[TestWith(['wysiwyg/beach.png', 'wysiwyg/beach.png'])]
    #[TestWith(['/wysiwyg//beach.png', 'wysiwyg/beach.png'])]
    #[TestWith(['wysiwyg/Größe 日本.v2.JPG', 'wysiwyg/Größe 日本.v2.JPG'])]
    #[TestWith(['a.b/c..d.png', 'a.b/c..d.png'])]
    #[TestWith(['wysiwyg/customer/a.png', 'wysiwyg/customer/a.png'])]
    #[TestWith(['customers/a.png', 'customers/a.png'])]
    public function test_media_files_are_allowed(string $reference, string $path): void
    {
        self::assertSame($path, $this->mediaPath()->resolve($reference));
    }

    #[TestWith([''])]
    #[TestWith(['/'])]
    #[TestWith(['../beach.png'])]
    #[TestWith(['wysiwyg/../../beach.png'])]
    #[TestWith(['wysiwyg/./beach.png'])]
    #[TestWith(['wysiwyg/..\..\beach.png'])]
    #[TestWith(["beach.php\0.png"])]
    #[TestWith(["wysiwyg/beach.png\n"])]
    #[TestWith(["wysiwyg/\xFF.png"])]
    #[TestWith(['.htaccess'])]
    #[TestWith(['wysiwyg/.hidden.png'])]
    #[TestWith(['.git/beach.png'])]
    #[TestWith(['png'])]
    #[TestWith(['customer/beach.png'])]
    #[TestWith(['/Customer/a/beach.png'])]
    #[TestWith(['wysiwyg/beach'])]
    #[TestWith(['wysiwyg/beach.'])]
    #[TestWith(['wysiwyg/beach.png '])]
    #[TestWith(['wysiwyg/beach.exe'])]
    #[TestWith(['wysiwyg/x.php'])]
    #[TestWith(['wysiwyg/x.PHP8.png'])]
    #[TestWith(['wysiwyg/x.phtml.jpg'])]
    #[TestWith(['wysiwyg/x.phar.png'])]
    public function test_everything_else_is_refused(string $reference): void
    {
        self::assertNull($this->mediaPath()->resolve($reference));
    }

    public function test_executable_files_stay_refused_even_if_the_configuration_allows_them(): void
    {
        self::assertNull((new MediaPath(['php' => 'php'], []))->resolve('x.php'));
    }

    private function mediaPath(): MediaPath
    {
        return new MediaPath(['png' => 'png', 'jpg' => 'jpg'], ['customer' => 'customer']);
    }
}
