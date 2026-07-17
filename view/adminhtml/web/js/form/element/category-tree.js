/**
 * Category tree component with automatic expansion to selected categories
 */
define([
    'Magento_Catalog/js/components/new-category',
    'underscore',
    'mageUtils'
], function (NewCategory, _, utils) {
    'use strict';

    return NewCategory.extend({
        defaults: {
            expandToSelected: true,
            openLevelsUpTo: 0,
            expandedNodes: [],
            tracks: {
                expandedNodes: true
            }
        },

        /**
         * Initialize component
         */
        initialize: function () {
            this._super();

            // Listen for value changes to auto-expand tree
            this.value.subscribe(this.handleValueChange.bind(this));

            return this;
        },

        /**
         * Set initial value and expand tree accordingly
         */
        setInitialValue: function () {
            this._super();

            if (this.expandToSelected && this.value()) {
                this.expandToSelectedCategories();
            }

            return this;
        },

        /**
         * Handle value changes to expand/collapse tree nodes
         */
        handleValueChange: function (newValue) {
            if (this.expandToSelected && newValue && newValue.length > 0) {
                this.expandToSelectedCategories();
            }
        },

        /**
         * Expand tree to show path to selected categories
         */
        expandToSelectedCategories: function () {
            var selectedValues = this.value() || [],
                expandedNodes = [],
                self = this;

            if (!_.isArray(selectedValues)) {
                selectedValues = [selectedValues];
            }

            // Get all categories from options
            var allCategories = this.getOptionCategories();

            // For each selected category, find its path and mark for expansion
            _.each(selectedValues, function (categoryId) {
                var categoryPath = self.getCategoryPath(categoryId, allCategories);
                expandedNodes = expandedNodes.concat(categoryPath);
            });

            // Remove duplicates and store expanded nodes
            this.expandedNodes = _.uniq(expandedNodes);

            // Apply expansion to the tree
            this.applyTreeExpansion();
        },

        /**
         * Get flat list of all categories from nested options
         */
        getOptionCategories: function () {
            var categories = {};

            function extractCategories(options, parentId) {
                _.each(options, function (option) {
                    if (option.value) {
                        categories[option.value] = {
                            id: option.value,
                            label: option.label,
                            parentId: parentId || null,
                            level: option.level || 0
                        };
                    }

                    if (option.optgroup) {
                        extractCategories(option.optgroup, option.value);
                    }
                });
            }

            extractCategories(this.options() || []);
            return categories;
        },

        /**
         * Get full path from root to category
         */
        getCategoryPath: function (categoryId, allCategories) {
            var path = [],
                currentId = categoryId,
                category;

            // Traverse up the tree to get full path
            while (currentId && allCategories[currentId]) {
                category = allCategories[currentId];
                path.unshift(currentId);
                currentId = category.parentId;
            }

            return path;
        },

        /**
         * Apply expansion state to tree elements
         */
        applyTreeExpansion: function () {
            var self = this;

            // Wait for DOM to be ready
            setTimeout(function () {
                self.expandTreeNodes();
            }, 100);
        },

        /**
         * Expand tree nodes in the DOM
         */
        expandTreeNodes: function () {
            var expandedNodes = this.expandedNodes || [],
                treeContainer = this.getTreeContainer();

            if (!treeContainer) {
                // Retry after a short delay if container not found
                setTimeout(this.expandTreeNodes.bind(this), 500);
                return;
            }

            // Expand only the path to selected categories
            _.each(expandedNodes, function (nodeId) {
                this.expandNodeById(treeContainer, nodeId);
            }.bind(this));

            // Add visual indicators for expanded paths
            this.addPathIndicators(treeContainer, expandedNodes);
        },

        /**
         * Expand a node by its ID
         */
        expandNodeById: function (container, nodeId) {
            var selectors = [
                '[data-category-id="' + nodeId + '"]',
                '[data-value="' + nodeId + '"]',
                '[data-id="' + nodeId + '"]'
            ];

            for (var i = 0; i < selectors.length; i++) {
                var nodeElement = container.querySelector(selectors[i]);
                if (nodeElement) {
                    this.expandNode(nodeElement);
                    break;
                }
            }
        },

        /**
         * Add visual indicators for expanded paths
         */
        addPathIndicators: function (container, expandedNodes) {
            // Add CSS classes to indicate expanded path
            _.each(expandedNodes, function (nodeId) {
                var nodeElement = container.querySelector('[data-category-id="' + nodeId + '"]');
                if (nodeElement) {
                    nodeElement.classList.add('_expanded-path');
                }
            });
        },

        /**
         * Get tree container element
         */
        getTreeContainer: function () {
            // Try different selectors to find the tree container
            var element = document.getElementById(this.uid);
            if (!element) {
                return null;
            }

            var selectors = [
                '.admin__action-multiselect-tree',
                '.admin__action-multiselect-wrap',
                '.admin__field-multiselect-tree',
                '.admin__control-multiselect'
            ];

            for (var i = 0; i < selectors.length; i++) {
                var container = element.querySelector(selectors[i]);
                if (container) {
                    return container;
                }
            }

            return element;
        },

        /**
         * Collapse all tree nodes
         */
        collapseAllNodes: function (container) {
            var nodes = container.querySelectorAll('.admin__action-multiselect-tree-item');

            _.each(nodes, function (node) {
                var toggle = node.querySelector('.admin__action-multiselect-tree-item-title');
                if (toggle && node.classList.contains('_expanded')) {
                    node.classList.remove('_expanded');
                    node.classList.add('_collapsed');
                }
            });
        },

        /**
         * Expand a specific tree node
         */
        expandNode: function (nodeElement) {
            if (nodeElement) {
                nodeElement.classList.remove('_collapsed');
                nodeElement.classList.add('_expanded');
            }
        },

        /**
         * Override the render method to apply expansion after rendering
         */
        render: function () {
            this._super();

            if (this.expandToSelected) {
                this.expandToSelectedCategories();
            }

            return this;
        }
    });
});