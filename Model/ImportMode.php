<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model;

/**
 * What happens to pages, blocks and media files that exist already.
 */
enum ImportMode: string
{
    case Update = 'update';
    case Skip = 'skip';

    /**
     * Only for media files: do not import any.
     */
    case None = 'none';
}
