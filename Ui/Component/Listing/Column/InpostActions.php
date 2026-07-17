<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\Component\Listing\Column;

use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;
use Magento\Framework\UrlInterface;

class InpostActions extends Column
{
    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param UrlInterface $urlBuilder
     * @param array $components
     * @param array $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly UrlInterface $urlBuilder,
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
            foreach ($dataSource['data']['items'] as &$item) {
                $name = $this->getData('name');
                if (isset($item['inpost_order_id']) && !empty($item['inpost_order_id'])) {
                    // Orders are created in Magento automatically during sync, so the only
                    // grid action is viewing the InPost order detail.
                    $item['view_url'] = $this->urlBuilder->getUrl(
                        'inpost_vonhalsky/orders/view',
                        ['inpost_order_id' => $item['inpost_order_id']]
                    );

                    $item['show_view_button'] = true;

                    // Set a placeholder value for the column
                    $item[$name] = '';
                }
            }
        }

        return $dataSource;
    }
}
