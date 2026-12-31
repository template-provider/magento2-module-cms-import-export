<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model\Magento;

use Magento\Framework\Event\ManagerInterface;

/**
 * Passes on all events of pages and blocks except the one that cleans the cache for full pages, also in Varnish.
 */
class DryRunEvents implements ManagerInterface
{
    public function __construct(private readonly ManagerInterface $eventManager)
    {
    }

    /**
     * @param string $eventName
     * @param array<mixed> $data
     */
    public function dispatch($eventName, array $data = []): void
    {
        if ('clean_cache_by_tags' !== $eventName) {
            $this->eventManager->dispatch($eventName, $data);
        }
    }
}
