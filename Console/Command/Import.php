<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TemplateProvider\CmsImportExport\Model\Importer;
use TemplateProvider\CmsImportExport\Model\ImportMode;
use TemplateProvider\CmsImportExport\Model\ImportResult;
use TemplateProvider\CmsImportExport\Model\Magento\ExportDirectory;
use Throwable;

class Import extends Command
{
    public function __construct(
        private readonly Importer $importer,
        private readonly ExportDirectory $exportDirectory,
        private readonly State $state,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('template-provider:import:cms-data')
            ->setDescription('Import CMS Pages & Blocks')
            ->addOption('file-name', null, InputOption::VALUE_REQUIRED, 'Archive in var/cms-import-export/export')
            ->addOption(
                'cms-mode',
                null,
                InputOption::VALUE_REQUIRED,
                'Pages and blocks that exist already: update or skip',
                ImportMode::Update->value,
            )
            ->addOption(
                'media-mode',
                null,
                InputOption::VALUE_REQUIRED,
                'Media files that exist already: update or skip; none does not import any',
                ImportMode::Update->value,
            )
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only show what would happen');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $fileName = $input->getOption('file-name');
        $cmsMode = $this->mode($input, 'cms-mode');
        $mediaMode = $this->mode($input, 'media-mode');
        $dryRun = true === $input->getOption('dry-run');

        if (!\is_string($fileName) || '' === $fileName) {
            return $this->refuse($errorOutput, 'Please name the archive with --file-name.');
        }

        if (!$cmsMode instanceof ImportMode || ImportMode::None === $cmsMode) {
            return $this->refuse($errorOutput, 'The option --cms-mode must be update or skip.');
        }

        if (!$mediaMode instanceof ImportMode) {
            return $this->refuse($errorOutput, 'The option --media-mode must be update, skip or none.');
        }

        try {
            /** @var ImportResult $result */
            $result = $this->state->emulateAreaCode(
                Area::AREA_ADMINHTML,
                fn (): ImportResult => $this->importer->import(
                    $this->exportDirectory->path($fileName),
                    $cmsMode,
                    $mediaMode,
                    $dryRun,
                ),
            );
        } catch (Throwable $throwable) {
            $errorOutput->writeln(
                '<error>' . OutputFormatter::escape($throwable->getMessage()) . '</error>',
                OutputInterface::VERBOSITY_QUIET,
            );
            $errorOutput->writeln('No page and no block has been imported.', OutputInterface::VERBOSITY_QUIET);

            return self::FAILURE;
        }

        $this->report($result, $output, $errorOutput, $dryRun);

        return self::SUCCESS;
    }

    private function refuse(OutputInterface $errorOutput, string $message): int
    {
        $errorOutput->writeln('<error>' . $message . '</error>', OutputInterface::VERBOSITY_QUIET);

        return self::INVALID;
    }

    private function mode(InputInterface $input, string $option): ?ImportMode
    {
        $value = $input->getOption($option);

        return \is_string($value) ? ImportMode::tryFrom($value) : null;
    }

    private function report(
        ImportResult $result,
        OutputInterface $output,
        OutputInterface $errorOutput,
        bool $dryRun,
    ): void {
        foreach ($result->warnings as $warning) {
            $errorOutput->writeln('<comment>' . OutputFormatter::escape($warning) . '</comment>');
        }

        // a dry run is there to show the details
        $verbosity = $dryRun ? OutputInterface::VERBOSITY_NORMAL : OutputInterface::VERBOSITY_VERBOSE;

        foreach ($result->entries as $planned) {
            $output->writeln(
                OutputFormatter::escape($planned->action->value . ': ' . $planned->entry->name()),
                $verbosity,
            );
        }

        foreach ($result->media as $path) {
            $output->writeln(OutputFormatter::escape('media: ' . $path), $verbosity);
        }

        $output->writeln(\sprintf(
            $dryRun
                ? 'A total of %d item(s) would be imported/updated. Nothing has been changed.'
                : 'A total of %d item(s) have been imported/updated.',
            $result->count(),
        ));
    }
}
