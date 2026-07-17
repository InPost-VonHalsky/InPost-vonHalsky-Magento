<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Api;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SearchResultsInterface;

/**
 * Get Inpost offers list considering search criteria.
 */
interface GetOfferListInterface
{
    /**
     * Retrieve list of offers.
     *
     * @param SearchCriteriaInterface $searchCriteria
     * @return SearchResultsInterface
     */
    public function execute(SearchCriteriaInterface $searchCriteria): SearchResultsInterface;
}
