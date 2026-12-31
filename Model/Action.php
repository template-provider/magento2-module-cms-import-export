<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model;

enum Action: string
{
    case Create = 'create';
    case Update = 'update';

    /**
     * It exists already, and existing content must not change.
     */
    case Skip = 'skip';

    /**
     * It cannot be imported into this shop.
     */
    case Omit = 'leave out';
}
