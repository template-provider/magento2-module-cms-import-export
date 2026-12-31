<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Console\Command;

use Exception;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TemplateProvider\CmsImportExport\Model\EntryType;
use TemplateProvider\CmsImportExport\Model\Exporter;

/**
 * There is one command for pages and one for blocks, see di.xml.
 */
class Export extends Command
{
    /** @var EntryType what this command exports */
    private readonly EntryType $type;

    /**
     * @param string $type value of an EntryType; di.xml cannot contain cases of an enum
     */
    public function __construct(
        private readonly Exporter $exporter,
        string $name,
        string $description,
        string $type,
    ) {
        $this->type = EntryType::from($type);
        parent::__construct($name);
        $this->setDescription($description);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        try {
            $result = $this->exporter->export($this->type);
        } catch (Exception $exception) {
            $errorOutput->writeln(
                '<error>' . OutputFormatter::escape($exception->getMessage()) . '</error>',
                OutputInterface::VERBOSITY_QUIET,
            );

            return self::FAILURE;
        }

        foreach ($result->warnings as $warning) {
            $errorOutput->writeln('<comment>' . OutputFormatter::escape($warning) . '</comment>');
        }

        $output->writeln(
            null === $result->path
                ? \sprintf('There are no %s to export.', $this->type->value)
                : \sprintf(
                    'Exported %d %s and %d media files to %s',
                    $result->entries,
                    $this->type->value,
                    $result->media,
                    OutputFormatter::escape($result->path),
                ),
        );

        return self::SUCCESS;
    }
}
