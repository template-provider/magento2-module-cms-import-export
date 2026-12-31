<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Test\Unit\Console;

use Magento\Framework\App\State;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use TemplateProvider\CmsImportExport\Console\Command\Export;
use TemplateProvider\CmsImportExport\Console\Command\Import;
use TemplateProvider\CmsImportExport\Model\Action;
use TemplateProvider\CmsImportExport\Model\Entry;
use TemplateProvider\CmsImportExport\Model\EntryType;
use TemplateProvider\CmsImportExport\Model\Exporter;
use TemplateProvider\CmsImportExport\Model\ExportResult;
use TemplateProvider\CmsImportExport\Model\Importer;
use TemplateProvider\CmsImportExport\Model\ImportExportException;
use TemplateProvider\CmsImportExport\Model\ImportMode;
use TemplateProvider\CmsImportExport\Model\ImportResult;
use TemplateProvider\CmsImportExport\Model\Magento\ExportDirectory;
use TemplateProvider\CmsImportExport\Model\PlannedEntry;

/**
 * @internal
 */
#[CoversClass(Export::class)]
#[CoversClass(Import::class)]
final class CommandTest extends TestCase
{
    /** @var list<mixed> arguments of the import */
    private array $imported = [];

    public function test_export_prints_the_path_and_the_warnings(): void
    {
        $tester = $this->export(new ExportResult('/export/<b>.zip', 2, 3, ['<info>watch out</info>']));

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame("Exported 2 blocks and 3 media files to /export/<b>.zip\n", $tester->getDisplay());
        self::assertSame("\e[33m<info>watch out</info>\e[39m\n", $tester->getErrorOutput());
        self::assertSame('some:name', $this->exportCommand(self::createStub(Exporter::class))->getName());
        self::assertSame('Some text', $this->exportCommand(self::createStub(Exporter::class))->getDescription());
    }

    public function test_export_without_content(): void
    {
        self::assertSame("There are no blocks to export.\n", $this->export(new ExportResult(null, 0, 0, []))->getDisplay());
    }

    public function test_quiet_hides_everything_but_errors(): void
    {
        $quiet = OutputInterface::VERBOSITY_QUIET;
        $failure = new ImportExportException('broken');
        $import = $this->import([], $quiet, $failure);

        self::assertSame("\e[37;41mbroken\e[39;49m\nNo page and no block has been imported.\n", $import->getErrorOutput());
        self::assertSame("\e[37;41mbroken\e[39;49m\n", $this->export($failure, $quiet)->getErrorOutput());
        self::assertStringContainsString('The option --cms-mode', $this->import(['--cms-mode' => 'x'], $quiet)->getErrorOutput());

        $import = $this->import([], $quiet);
        self::assertSame('', $import->getDisplay() . $import->getErrorOutput());
    }

    public function test_export_that_fails(): void
    {
        $tester = $this->export(new ImportExportException('<b>disk</b> full'));

        self::assertSame(1, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame("\e[37;41m<b>disk</b> full\e[39;49m\n", $tester->getErrorOutput());
    }

    /**
     * @param array<string, bool|string> $options
     * @param list<mixed> $expected
     */
    #[DataProvider('options')]
    public function test_import_passes_the_options_on(array $options, array $expected): void
    {
        $this->import($options);

        self::assertSame(['/export/a.zip', ...$expected], $this->imported);
    }

    /**
     * @return iterable<string, array{array<string, bool|string>, list<mixed>}>
     */
    public static function options(): iterable
    {
        yield 'defaults' => [[], [ImportMode::Update, ImportMode::Update, false]];

        yield 'skip' => [['--cms-mode' => 'skip', '--media-mode' => 'none'], [ImportMode::Skip, ImportMode::None, false]];

        yield 'dry run' => [['--media-mode' => 'skip', '--dry-run' => true], [ImportMode::Update, ImportMode::Skip, true]];
    }

    public function test_import_prints_the_total_and_the_warnings(): void
    {
        $tester = $this->import([]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame("A total of 2 item(s) have been imported/updated.\n", $tester->getDisplay());
        self::assertSame("\e[33m<info>watch out</info>\e[39m\n", $tester->getErrorOutput());
    }

    public function test_import_shows_details_on_request(): void
    {
        $details = "create: Block \"links\" (de)\nskip: Block \"links\" (de)\nmedia: <b>.png\n";

        self::assertSame(
            $details . "A total of 2 item(s) have been imported/updated.\n",
            $this->import([], OutputInterface::VERBOSITY_VERBOSE)->getDisplay(),
        );
        self::assertSame(
            $details . "A total of 2 item(s) would be imported/updated. Nothing has been changed.\n",
            $this->import(['--dry-run' => true])->getDisplay(),
        );
    }

    /**
     * @param array<string, string> $options
     */
    #[DataProvider('invalidOptions')]
    public function test_import_refuses_unknown_options(array $options, string $message): void
    {
        $tester = $this->import($options);

        self::assertSame(2, $tester->getStatusCode());
        self::assertSame("\e[37;41m" . $message . "\e[39;49m\n", $tester->getErrorOutput());
        self::assertSame([], $this->imported);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidOptions(): iterable
    {
        yield 'no file' => [['--file-name' => ''], 'Please name the archive with --file-name.'];

        yield 'unknown mode' => [['--cms-mode' => 'x'], 'The option --cms-mode must be update or skip.'];

        yield 'mode for media' => [['--cms-mode' => 'none'], 'The option --cms-mode must be update or skip.'];

        yield 'unknown media mode' => [['--media-mode' => 'x'], 'The option --media-mode must be update, skip or none.'];
    }

    public function test_import_that_fails(): void
    {
        $tester = $this->import([], OutputInterface::VERBOSITY_NORMAL, new ImportExportException('<b>broken</b>'));

        self::assertSame(1, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame("\e[37;41m<b>broken</b>\e[39;49m\nNo page and no block has been imported.\n", $tester->getErrorOutput());
    }

    private function export(
        ExportResult|ImportExportException $result,
        int $verbosity = OutputInterface::VERBOSITY_NORMAL,
    ): CommandTester {
        $exporter = self::createStub(Exporter::class);
        $exporter->method('export')->willReturnCallback(
            static function (EntryType $type) use ($result): ExportResult {
                self::assertSame(EntryType::Block, $type);

                if ($result instanceof ImportExportException) {
                    throw $result;
                }

                return $result;
            },
        );

        return $this->execute($this->exportCommand($exporter), [], $verbosity);
    }

    private function exportCommand(Exporter $exporter): Export
    {
        return new Export($exporter, 'some:name', 'Some text', 'blocks');
    }

    /**
     * @param array<string, bool|string> $options
     */
    private function import(
        array $options,
        int $verbosity = OutputInterface::VERBOSITY_NORMAL,
        ImportExportException ...$failures,
    ): CommandTester {
        $entry = new Entry(EntryType::Block, 'links', [], ['de'], null);
        $importer = self::createStub(Importer::class);
        $importer->method('import')->willReturnCallback(
            function (mixed ...$arguments) use ($entry, $failures): ImportResult {
                $this->imported = array_values($arguments);

                return isset($failures[0]) ? throw $failures[0] : new ImportResult([
                    new PlannedEntry($entry, Action::Create, [2], [], null, [], false),
                    new PlannedEntry($entry, Action::Skip, [2], [], null, [], false),
                ], ['<b>.png'], ['<info>watch out</info>']);
            },
        );
        $directory = self::createStub(ExportDirectory::class);
        $directory->method('path')->willReturnCallback(static fn (string $name): string => '/export/' . $name);
        $state = self::createStub(State::class);
        $state->method('emulateAreaCode')->willReturnCallback(
            static fn (string $area, callable $callback): mixed => 'adminhtml' === $area ? $callback() : null,
        );
        $command = new Import($importer, $directory, $state);
        self::assertSame('template-provider:import:cms-data', $command->getName());
        self::assertSame('Import CMS Pages & Blocks', $command->getDescription());

        return $this->execute($command, $options + ['--file-name' => 'a.zip'], $verbosity);
    }

    /**
     * @param array<string, bool|string> $options
     */
    private function execute(Command $command, array $options, int $verbosity): CommandTester
    {
        $tester = new CommandTester($command);
        $tester->execute($options, ['capture_stderr_separately' => true, 'verbosity' => $verbosity, 'decorated' => true]);

        return $tester;
    }
}
