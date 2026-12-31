<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Test\Shop;

/**
 * What a command has printed, and its exit code.
 */
final readonly class Outcome
{
    public function __construct(
        public int $exitCode,
        public string $output,
        public string $errorOutput,
    ) {
    }

    public function all(): string
    {
        return $this->output . $this->errorOutput;
    }
}
