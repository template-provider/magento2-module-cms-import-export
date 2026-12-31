<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model;

use Magento\Store\Api\StoreRepositoryInterface;

/**
 * Translates between codes of store views, which are the same in every shop, and their IDs. "admin" stands for
 * "All Store Views".
 */
class StoreViews
{
    /** @var null|array<string, int> */
    private ?array $idsByCode = null;

    public function __construct(private readonly StoreRepositoryInterface $storeRepository)
    {
    }

    /**
     * @param list<string> $codes
     *
     * @return list<int> without the store views this shop does not have
     */
    public function ids(array $codes): array
    {
        return array_values(array_intersect_key($this->idsByCode(), array_flip($codes)));
    }

    /**
     * @param list<string> $codes
     *
     * @return list<string> the store views this shop does not have
     */
    public function missing(array $codes): array
    {
        return array_values(array_diff($codes, $this->codes($this->ids($codes))));
    }

    /**
     * @param array<int> $ids
     *
     * @return list<string>
     */
    public function codes(array $ids): array
    {
        return array_keys(array_intersect($this->idsByCode(), $ids));
    }

    /**
     * @return array<string, int>
     */
    private function idsByCode(): array
    {
        if (null === $this->idsByCode) {
            $this->idsByCode = [];

            foreach ($this->storeRepository->getList() as $store) {
                $this->idsByCode[$store->getCode()] = (int) $store->getId();
            }
        }

        return $this->idsByCode;
    }
}
