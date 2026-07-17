<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\DataProvider;

use Magento\Framework\View\Element\UiComponent\DataProvider\DataProvider;

class OfferEventDataProvider extends DataProvider
{

    /**
     * Get search result with filtering by inpost_offer_id
     *
     * @return \Magento\Framework\Api\Search\SearchResultInterface
     */
    public function getSearchResult()
    {
        $searchResult = parent::getSearchResult();

        // Get inpost_offer_id parameter from the request
        $inpostOfferId = $this->request->getParam('inpost_offer_id');

        // If inpost_offer_id is empty, return empty collection
        if (empty($inpostOfferId)) {
            $searchResult->getSelect()->where('1=0'); // Return no results
            return $searchResult;
        }

        // Filter events by inpost_offer_id
        $searchResult->getSelect()->where('main_table.inpost_offer_id = ?', $inpostOfferId);

        return $searchResult;
    }
}
