<?php

/**
 * Helper of the tests: looks into a shop and prepares it. Run it in the directory of the shop.
 *
 * prepare <code>...  creates store views, in this order, so that their IDs differ between the shops
 * dump               prints all pages and blocks as JSON, with codes instead of IDs of store views
 * reset              deletes all pages and blocks
 * fill               replaces all pages and blocks by those read as JSON from the standard input
 */

declare(strict_types = 1);

use Magento\Cms\Model\BlockFactory;
use Magento\Cms\Model\PageFactory;
use Magento\Cms\Model\ResourceModel\Block\CollectionFactory as BlockCollectionFactory;
use Magento\Cms\Model\ResourceModel\Page\CollectionFactory as PageCollectionFactory;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Store\Model\StoreFactory;
use Magento\Store\Model\StoreManagerInterface;

require getcwd() . '/app/bootstrap.php';

$objectManager = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$objectManager->get(State::class)->setAreaCode('adminhtml');
$objectManager->configure($objectManager->get(ConfigLoaderInterface::class)->load('adminhtml'));
$storeManager = $objectManager->get(StoreManagerInterface::class);

$codes = [];

foreach ($storeManager->getStores(true) as $store) {
    $codes[(int) $store->getId()] = $store->getCode();
}

$factories = [
    'pages' => [$objectManager->get(PageCollectionFactory::class), $objectManager->get(PageFactory::class)],
    'blocks' => [$objectManager->get(BlockCollectionFactory::class), $objectManager->get(BlockFactory::class)],
];

$dump = static function () use ($factories, $codes): array {
    $result = [];

    foreach ($factories as $type => [$collectionFactory]) {
        $result[$type] = [];

        foreach ($collectionFactory->create() as $item) {
            $data = $item->getData();
            $stores = array_map(static fn ($id): string => $codes[(int) $id], (array) ($data['store_id'] ?? []));
            sort($stores);
            $data['stores'] = $stores;
            $data['id'] = (int) $item->getId();
            unset($data['store_id'], $data['store_code'], $data['_first_store_id'], $data['page_id'], $data['block_id'], $data['creation_time'], $data['update_time'], $data['row_id']);
            ksort($data);
            $result[$type][] = $data;
        }
    }

    return $result;
};

$reset = static function () use ($factories): void {
    foreach ($factories as [$collectionFactory]) {
        foreach ($collectionFactory->create() as $item) {
            $item->delete();
        }
    }
};

switch ($argv[1] ?? '') {
    case 'prepare':
        foreach (array_slice($argv, 2) as $code) {
            $objectManager->get(StoreFactory::class)->create()
                ->setCode($code)->setName($code)->setWebsiteId(1)->setGroupId(1)->setIsActive(1)
                ->save();
        }

        break;
    case 'reset':
        $reset();

        break;
    case 'fill':
        $input = json_decode((string) stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
        $reset();

        foreach ($factories as $type => [, $factory]) {
            foreach ($input[$type] ?? [] as $data) {
                $stores = array_map(static fn (string $code): int => (int) array_search($code, $codes, true), $data['stores']);
                unset($data['stores']);
                $factory->create()->setData($data + ['stores' => $stores, 'store_id' => $stores])->save();
            }
        }

        break;
    case 'dump':
        break;
    default:
        throw new InvalidArgumentException('Unknown command');
}

echo json_encode($dump(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
