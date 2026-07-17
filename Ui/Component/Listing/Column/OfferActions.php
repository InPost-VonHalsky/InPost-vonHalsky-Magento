<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\Component\Listing\Column;

use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;
use Magento\Framework\UrlInterface;

class OfferActions extends Column
{
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly UrlInterface $urlBuilder,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    public function prepareDataSource(array $dataSource): array
    {
        if (!isset($dataSource['data']['items'])) {
            return $dataSource;
        }

        $fieldName = $this->getData('name');

        foreach ($dataSource['data']['items'] as &$item) {
            // Always initialize actions array to prevent JavaScript errors
            $item[$fieldName] = [];

            if (!isset($item['entity_id'])) {
                continue;
            }

            // Edit Offer
            $item[$fieldName]['edit'] = [
                'href' => $this->urlBuilder->getUrl(
                    'inpost_vonhalsky/offer/edit',
                    ['id' => $item['entity_id']]
                ),
                'label' => __('Edit Offer')
            ];
        }

        return $dataSource;
    }
}
