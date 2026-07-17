<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\Component\Listing\Column;

use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;
use Magento\Framework\UrlInterface;

class ProductLink extends Column
{
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        protected UrlInterface $urlBuilder,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * Prepare Data Source
     *
     * @param array $dataSource
     * @return array
     */
    public function prepareDataSource(array $dataSource): array
    {
        if (isset($dataSource['data']['items'])) {
            foreach ($dataSource['data']['items'] as & $item) {
                if (isset($item['product_id']) && $item['product_id']) {
                    $url = $this->urlBuilder->getUrl(
                        'catalog/product/edit',
                        ['id' => $item['product_id']]
                    );

                    $productName = $item['product_name'] ?? __('Unknown Product');
                    $productId = $item['product_id'];

                    $item['product_name'] = sprintf(
                        '<a href="%s" target="_blank">%s (ID: %s)</a>',
                        $url,
                        $productName,
                        $productId
                    );
                }
            }
        }

        return $dataSource;
    }
}
