<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model;

/**
 * Decides which files below pub/media may get into an archive and out of it. Content and archives are written by
 * others: a reference like ../../app/etc/env.php must not give away or overwrite anything.
 */
class MediaPath
{
    /** Web servers can be configured to run a file as soon as one of its extensions is among these. */
    private const string EXECUTABLE = '/^(php\d*|phtml|phar|phps|pht|phpt|shtml|cgi|fcgi|pl|py|rb|sh|aspx?|jsp)$/';

    /**
     * @param array<string, string> $allowedExtensions in lower case, extensible in di.xml
     * @param array<string, string> $privateDirectories directly below pub/media, in lower case, extensible in di.xml
     */
    public function __construct(
        private readonly array $allowedExtensions,
        private readonly array $privateDirectories,
    ) {
    }

    /**
     * @return null|string the path below pub/media, or null if the file must not be touched
     */
    public function resolve(string $reference): ?string
    {
        // control characters, and a backslash, which separates directories on some systems
        if (1 !== preg_match('/^[^\x00-\x1F\x7F\\\]+$/u', $reference)) {
            return null;
        }

        $segments = array_values(array_filter(
            explode('/', $reference),
            static fn (string $segment): bool => '' !== $segment,
        ));

        foreach ($segments as $segment) {
            // the current and the parent directory, and hidden files like .htaccess
            if (str_starts_with($segment, '.')) {
                return null;
            }
        }

        if ([] === $segments
            // some file systems do not distinguish between upper and lower case
            || \in_array(strtolower($segments[0]), $this->privateDirectories, true)
            || !$this->isAllowed($segments[\count($segments) - 1])
        ) {
            return null;
        }

        return implode('/', $segments);
    }

    private function isAllowed(string $fileName): bool
    {
        $extensions = \array_slice(explode('.', strtolower($fileName)), 1);

        return [] === preg_grep(self::EXECUTABLE, $extensions)
            && \in_array(end($extensions), $this->allowedExtensions, true);
    }
}
