<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model;

/**
 * Finds the files that content refers to with {{media url=…}}.
 */
class MediaReferences
{
    /**
     * In double or single quotes, both also as HTML entities and with a backslash in front, or without quotes like
     * Page Builder writes them.
     */
    private const string PATTERN = <<<'REGEX'
        ~\{\{media\s[^{}]*?\burl\s*=\s*(?|
            \\*(?:"|&quot;)([^{}]+?)\\*(?:"|&quot;)
            |\\*(?:'|&\#0?39;|&apos;)([^{}]+?)\\*(?:'|&\#0?39;|&apos;)
            |([^\s"'&{}\\]+)
        )[^{}]*\}\}~x
        REGEX;

    /**
     * @return list<string>
     */
    public function find(string $content): array
    {
        preg_match_all(self::PATTERN, $content, $matches);

        return array_values(array_unique($matches[1]));
    }
}
