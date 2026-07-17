var config = {
    map: {
        '*': {
            categoryTree: 'Inpost_VonHalsky/js/category-tree',
'Inpost_VonHalsky/js/form/element/category-selector':
                'Inpost_VonHalsky/js/form/element/category-selector'
        }
    },
    config: {
        mixins: {
            'Magento_Ui/js/form/components/insert-listing': {
                'Inpost_VonHalsky/js/form/insert-listing-mixin': true
            },
            'Magento_Ui/js/lib/validation/validator': {
                'Inpost_VonHalsky/js/lib/validation/validator-rules-mixin': true
            }
        }
    },
    deps: [
        'Inpost_VonHalsky/js/validator/international-phone',
        'Inpost_VonHalsky/js/validator/ean-format'
    ]
};
