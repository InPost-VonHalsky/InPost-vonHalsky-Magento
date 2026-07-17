<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Order;

use Inpost\VonHalsky\Service\Sync\Order\DeliveryMethodMapper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Store\Model\ScopeInterface;
use Psr\Log\LoggerInterface;

/**
 * Creates an InPost ShipX shipment for a freshly accepted marketplace order by
 * delegating to the Smartmage_Inpost module. The dependency on Smartmage is
 * soft: the module is resolved lazily via the ObjectManager and only when it is
 * actually installed, so this module compiles and runs without it.
 */
class InpostShipmentCreator
{
    private const XML_PATH_AUTO_CREATE = 'inpost_vonhalsky/delivery_mapping/auto_create_shipment';
    private const SMARTMAGE_MODULE = 'Smartmage_Inpost';
    private const SMARTMAGE_MASS_CREATE = \Smartmage\Inpost\Model\ApiShipx\Service\Shipment\MassCreate::class;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ModuleManager $moduleManager,
        private readonly ObjectManagerInterface $objectManager,
        private readonly DeliveryMethodMapper $deliveryMethodMapper,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Attempt to create a ShipX shipment for the given order.
     * Never throws — a ShipX failure must not roll back order acceptance.
     *
     * @param OrderInterface $order
     * @return void
     */
    public function createForOrder(OrderInterface $order): void
    {
        $orderId = (int)$order->getEntityId();
        $shippingMethod = (string)$order->getShippingMethod();

        if (!$this->isEnabled((int)$order->getStoreId())) {
            return;
        }

        if (!$this->moduleManager->isEnabled(self::SMARTMAGE_MODULE)) {
            $this->logger->info(
                'Auto-create ShipX shipment skipped: Smartmage_Inpost is not installed',
                ['order_id' => $orderId]
            );
            return;
        }

        if (!$this->deliveryMethodMapper->isSmartmageMethod($shippingMethod)) {
            $this->logger->debug(
                'Auto-create ShipX shipment skipped: shipping method is not an InPost carrier',
                ['order_id' => $orderId, 'shipping_method' => $shippingMethod]
            );
            return;
        }

        try {
            /** @var \Smartmage\Inpost\Model\ApiShipx\Service\Shipment\MassCreate $massCreate */
            $massCreate = $this->objectManager->get(self::SMARTMAGE_MASS_CREATE);
            $result = $massCreate->createShipments([$order]);

            if (!empty($result['error'])) {
                $this->logger->error(
                    'ShipX shipment creation reported errors for marketplace order',
                    ['order_id' => $orderId, 'errors' => $result['error']]
                );
                return;
            }

            $this->logger->info(
                'ShipX shipment created for marketplace order',
                ['order_id' => $orderId, 'shipment_ids' => $result['shipmentIds'] ?? []]
            );
        } catch (\Throwable $e) {
            // Swallow: acceptance has already succeeded, only the parcel failed.
            $this->logger->error(
                'Failed to auto-create ShipX shipment for marketplace order',
                ['order_id' => $orderId, 'exception' => $e->getMessage()]
            );
        }
    }

    /**
     * Whether auto-creation is enabled in configuration.
     *
     * @param int|null $storeId
     * @return bool
     */
    private function isEnabled(?int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_AUTO_CREATE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }
}
