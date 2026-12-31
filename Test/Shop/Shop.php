<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Test\Shop;

use PDO;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * One of the two shops of dev/magento.
 *
 * @phpstan-type Item array<mixed>
 * @phpstan-type Content array{pages: list<Item>, blocks: list<Item>}
 */
final readonly class Shop
{
    private const string EXPORT = '/var/cms-import-export/export/';

    public function __construct(private string $directory)
    {
    }

    public function export(string $type): Outcome
    {
        return $this->magento('template-provider:export:cms-' . $type);
    }

    public function import(string $fileName, string ...$options): Outcome
    {
        return $this->magento('template-provider:import:cms-data', '--file-name=' . $fileName, ...$options);
    }

    public function magento(string ...$arguments): Outcome
    {
        return $this->run('', 'php', 'bin/magento', ...$arguments);
    }

    /**
     * Replaces all pages and blocks.
     *
     * @param array<string, mixed> $content
     *
     * @return Content
     */
    public function fill(array $content): array
    {
        return $this->helper(json_encode($content, JSON_THROW_ON_ERROR), 'fill');
    }

    /**
     * @return Content
     */
    public function dump(): array
    {
        return $this->helper('', 'dump');
    }

    /**
     * Deletes all pages and blocks, and the archives and images of the tests.
     */
    public function reset(): void
    {
        $this->helper('', 'reset');

        foreach (['wysiwyg/ie/*', 'wysiwyg/ie/.*', 'wysiwyg/ie/locked/*', 'wysiwyg/ie/locked/.*', 'customer/ie/*'] as $pattern) {
            $files = glob($this->directory . '/pub/media/' . $pattern);
            array_map(unlink(...), array_filter(false === $files ? [] : $files, is_file(...)));
        }

        array_map(unlink(...), $this->archives());
    }

    /**
     * @return list<string> absolute paths
     */
    public function archives(): array
    {
        $archives = glob($this->directory . self::EXPORT . '*.zip');

        return false === $archives ? [] : $archives;
    }

    public function addArchive(string $fileName, string $source): void
    {
        $this->createDirectory(self::EXPORT);
        copy($source, $this->directory . self::EXPORT . $fileName);
    }

    /**
     * @param list<array<string, mixed>> $pages
     * @param list<array<string, mixed>> $blocks
     * @param array<string, string> $files further files by name
     */
    public function createArchive(string $fileName, array $pages, array $blocks, array $files = []): void
    {
        $content = ['pages' => $pages, 'blocks' => $blocks, 'media' => []];
        $this->createDirectory(self::EXPORT);
        $zip = new ZipArchive();
        $zip->open($this->directory . self::EXPORT . $fileName, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('cms.json', json_encode($content, JSON_THROW_ON_ERROR));

        foreach ($files as $name => $data) {
            $zip->addFromString($name, $data);
        }

        $zip->close();
    }

    public function write(string $path, string $content): void
    {
        $this->createDirectory(\dirname($path));
        file_put_contents($this->directory . '/' . $path, $content);
    }

    public function read(string $path): ?string
    {
        $file = $this->directory . '/' . $path;

        return is_file($file) ? (string) file_get_contents($file) : null;
    }

    public function path(string $path): string
    {
        return $this->directory . '/' . $path;
    }

    /**
     * @return string the first column of the first row
     */
    public function sql(string $statement): string
    {
        $database = new PDO('mysql:host=db;dbname=' . basename($this->directory), 'root', '');
        $result = $database->query($statement);

        return false === $result || 0 === $result->columnCount() ? '' : (string) $result->fetchColumn();
    }

    private function createDirectory(string $path): void
    {
        if (!is_dir($this->directory . '/' . $path)) {
            mkdir($this->directory . '/' . $path, 0o770, true);
        }
    }

    /**
     * @return Content
     */
    private function helper(string $input, string $command): array
    {
        $outcome = $this->run($input, 'php', __DIR__ . '/../../dev/shop.php', $command);

        if (0 !== $outcome->exitCode) {
            throw new RuntimeException($outcome->all());
        }

        $content = json_decode($outcome->output, true, flags: JSON_THROW_ON_ERROR);
        $content = \is_array($content) ? $content : [];

        return ['pages' => $this->items($content['pages'] ?? null), 'blocks' => $this->items($content['blocks'] ?? null)];
    }

    /**
     * @return list<Item>
     */
    private function items(mixed $list): array
    {
        return \is_array($list) ? array_values(array_filter($list, is_array(...))) : [];
    }

    private function run(string $input, string ...$command): Outcome
    {
        $process = new Process(array_values($command), $this->directory, null, $input, 600);
        $exitCode = $process->run();

        return new Outcome($exitCode, $process->getOutput(), $process->getErrorOutput());
    }
}
