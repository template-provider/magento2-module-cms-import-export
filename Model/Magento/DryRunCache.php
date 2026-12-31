<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model\Magento;

use Magento\Framework\App\Cache;

/**
 * Pages and blocks clean the cache as soon as they are saved, but a dry run takes everything back.
 */
class DryRunCache extends Cache
{
    /**
     * @param array<mixed> $tags
     */
    public function clean($tags = []): bool
    {
        return true;
    }
}
