<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Offer extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('inpost_offer', 'entity_id');
    }

    /**
     * Automatically compute validation status before saving
     *
     * Ensures inpost_validation_status DB column is always in sync with computed logic
     * regardless of which code path triggers the save.
     *
     * @param \Magento\Framework\Model\AbstractModel $object
     * @return $this
     */
    protected function _beforeSave(\Magento\Framework\Model\AbstractModel $object): static
    {
        if ($object instanceof \Inpost\VonHalsky\Model\Offer) {
            // Auto-compute validation status if not explicitly set in this save operation
            // This ensures the DB column is always consistent with the business logic
            $object->setData('inpost_validation_status', $object->computeValidationStatus());
        }

        return parent::_beforeSave($object);
    }

    /**
     * Bulk save offers using INSERT ... ON DUPLICATE KEY UPDATE
     *
     * @param array $offersData Array of offer data arrays
     * @param int $batchSize Number of offers to process in each batch
     * @return int Total number of offers processed
     * @throws \Exception
     */
    public function bulkSaveOffers(array $offersData, int $batchSize = 1000): int
    {
        if ($offersData === []) {
            return 0;
        }

        $connection = $this->getConnection();
        $table = $this->getMainTable();
        $totalProcessed = 0;

        // Start transaction for atomic operation
        $connection->beginTransaction();

        try {
            // Process in batches to avoid memory issues and long-running queries
            $batches = array_chunk($offersData, $batchSize);

            foreach ($batches as $batch) {
                $insertData = [];

                foreach ($batch as $offerData) {
                    // Compute validation status (same logic as Offer::computeValidationStatus)
                    $validationStatus = 'pending';
                    $validationErrors = $offerData['inpost_validation'] ?? null;
                    $offerStatus = $offerData['status'] ?? '';

                    // Priority 1: Check for validation errors
                    if ($validationErrors !== null && $validationErrors !== '' && $validationErrors !== '0') {
                        $decoded = json_decode((string)$validationErrors, true);
                        if (is_array($decoded) && $decoded !== []) {
                            $validationStatus = 'errors';
                        }
                    }

                    // Priority 2: If no errors and status is PUBLISHED → passed
                    if ($validationStatus === 'pending' && $offerStatus === 'PUBLISHED') {
                        $validationStatus = 'passed';
                    }

                    // Priority 3: Default is 'pending' (already set)

                    $insertData[] = [
                        'inpost_offer_id' => $offerData['inpost_offer_id'] ?? '',
                        'status' => $offerData['status'] ?? '',
                        'external_id' => $offerData['external_id'] ?? null,
                        'product_id' => $offerData['product_id'] ?? null,
                        'shipping_time' => $offerData['shipping_time'] ?? null,
                        'affiliation_product_url' => $offerData['affiliation_product_url'] ?? null,
                        'post_sale_return_policy' => $offerData['post_sale_return_policy'] ?? null,
                        'post_sale_complaint_policy' => $offerData['post_sale_complaint_policy'] ?? null,
                        'language' => $offerData['language'] ?? 'pl',
                        'inpost_validation' => $offerData['inpost_validation'] ?? null,
                        'inpost_validation_status' => $validationStatus,
                        'magento_data_updated' => (int)($offerData['magento_data_updated'] ?? 0),
                        'created_at' => $offerData['created_at'] ?? new \Zend_Db_Expr('NOW()'),
                        'updated_at' => new \Zend_Db_Expr('NOW()'),
                        'synced_at' => new \Zend_Db_Expr('NOW()')
                    ];
                }

                // Use INSERT ... ON DUPLICATE KEY UPDATE for efficient bulk upsert
                $connection->insertOnDuplicate(
                    $table,
                    $insertData,
                    [
                        'status',
                        'external_id',
                        'product_id',
                        'shipping_time',
                        'affiliation_product_url',
                        'post_sale_return_policy',
                        'post_sale_complaint_policy',
                        'language',
                        'inpost_validation',
                        'inpost_validation_status',
                        'magento_data_updated',
                        'updated_at',
                        'synced_at'
                    ]
                );

                $totalProcessed += count($batch);
            }

            // Commit transaction if all batches successful
            $connection->commit();

        } catch (\Exception $e) {
            // Rollback transaction on any error
            $connection->rollBack();
            throw new \Exception('Bulk offer save failed: ' . $e->getMessage(), 0, $e);
        }

        return $totalProcessed;
    }
}
