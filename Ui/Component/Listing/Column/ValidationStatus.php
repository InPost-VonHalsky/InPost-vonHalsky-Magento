<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\Component\Listing\Column;

use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;
use Inpost\VonHalsky\Model\Config\Source\ValidationStatus as ValidationStatusSource;

class ValidationStatus extends Column
{
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly ValidationStatusSource $validationStatusSource,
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
                $status = $this->getValidationStatus($item);
                $statusOptions = $this->validationStatusSource->toArray();
                $label = $statusOptions[$status] ?? __('Unknown');
                $cssClass = $this->getCssClass($status);

                $item[$this->getData('name')] = sprintf(
                    '<span class="grid-severity-notice %s"><span>%s</span></span>',
                    $cssClass,
                    $label
                );
            }
        }

        return $dataSource;
    }

    /**
     * Get validation status from DB column
     *
     * @param array $item
     * @return string
     */
    private function getValidationStatus(array $item): string
    {
        // Read from DB column instead of computing
        return $item['inpost_validation_status'] ?? ValidationStatusSource::STATUS_PENDING;
    }

    /**
     * Get CSS class for validation status
     *
     * @param string $status
     * @return string
     */
    private function getCssClass(string $status): string
    {
        return match ($status) {
            ValidationStatusSource::STATUS_ERRORS => 'critical',
            ValidationStatusSource::STATUS_PASSED => 'notice',
            default => 'minor',
        };
    }
}
