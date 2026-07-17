define([
    'jquery',
    'mage/template',
    'jquery/jstree/jquery.jstree'
], function ($, mageTemplate) {
    'use strict';

    $.widget('mage.categoryTree', {
        options: {
            treeJson: [],
            editUrl: '',
            deleteUrl: '',
            addUrl: '',
            moveUrl: '',
            loadTreeUrl: '',
            searchUrl: '',
            currentMapping: {},
            minSearchLength: 2,
            searchDelay: 300
        },

        _create: function () {
            this.initTree();
            this.initSearch();
            // Store reference globally for template functions
            window.categoryTreeWidget = this;
            // Auto-load first root category
            this.autoLoadFirstCategory();
        },

        initTree: function () {
            var self = this;
            var treeData = this.buildTreeData(this.options.treeJson);

            this.element.find('.tree-holder').jstree({
                'core': {
                    'data': treeData,
                    'check_callback': function (operation, node, parent, position, more) {
                        return operation === 'move_node' ? true : false;
                    }
                },
                'plugins': ['contextmenu'],
                'contextmenu': {
                    'items': function (node) {
                        return self.getContextMenuItems(node);
                    }
                }
            }).on('select_node.jstree', function (e, data) {
                var categoryId = data.node.data.category_id;
                if (categoryId) {
                    self.loadCategoryForm(categoryId);
                }
            }).on('move_node.jstree', function (e, data) {
                var categoryId = data.node.data.category_id;
                var parentId = data.parent === '#' ? null : data.instance.get_node(data.parent).data.category_id;
                self.moveCategory(categoryId, parentId, data.position);
            }).on('ready.jstree', function () {
                // Auto-expand paths and highlight linked categories
                self.applyTreeEnhancements();
                // Expand to the current mapping (category) and highlight it
                if (self.options.currentMapping && self.options.currentMapping.id) {
                    self.expandPathToCategory(self.options.currentMapping.id);
                }
            });
        },

        /**
         * Wire up the search input above the tree
         */
        initSearch: function () {
            var self = this;
            var $input = this.element.find('.tree-search-input');
            var $clear = this.element.find('.tree-search-clear');

            if ($input.length === 0) {
                return;
            }

            var searchTimer = null;

            $input.on('input', function () {
                var query = $(this).val();
                $clear.toggle(query.length > 0);

                if (searchTimer) {
                    clearTimeout(searchTimer);
                }

                if (query.length < self.options.minSearchLength) {
                    self.clearSearchResults();
                    return;
                }

                searchTimer = setTimeout(function () {
                    self.runSearch(query);
                }, self.options.searchDelay);
            });

            $clear.on('click', function () {
                $input.val('');
                $clear.hide();
                self.clearSearchResults();
                $input.focus();
            });
        },

        /**
         * Query the backend search endpoint and render results
         */
        runSearch: function (query) {
            var self = this;

            if (!this.options.searchUrl) {
                return;
            }

            $.ajax({
                url: this.options.searchUrl,
                type: 'GET',
                dataType: 'json',
                data: { q: query },
                success: function (response) {
                    if (response && response.success) {
                        self.renderSearchResults(response.results || [], query);
                    } else {
                        self.clearSearchResults();
                    }
                },
                error: function () {
                    self.clearSearchResults();
                }
            });
        },

        /**
         * Render the search results list. Selecting a result navigates to the
         * category edit form (where the tree auto-expands to that node).
         */
        renderSearchResults: function (results, query) {
            var self = this;
            var $results = this.element.find('.tree-search-results');
            var $tree = this.element.find('.tree-holder');

            $results.empty();

            if (!results.length) {
                $results.append(
                    $('<div/>', { 'class': 'search-result-empty', text: 'No categories found' })
                );
            } else {
                $.each(results, function (index, result) {
                    var $item = $('<div/>', { 'class': 'search-result' })
                        .attr('data-category-id', result.id);

                    $item.append(
                        $('<span/>', { 'class': 'search-result-name' })
                            .html(self.highlightMatch(result.name, query))
                    );

                    if (result.path) {
                        $item.append(
                            $('<span/>', { 'class': 'search-result-path', text: result.path })
                        );
                    }

                    $item.on('click', function () {
                        self.loadCategoryForm(result.id);
                    });

                    $results.append($item);
                });
            }

            // Hide the full tree while showing search results
            $tree.hide();
            $results.show();
        },

        /**
         * Clear search results and restore the full tree
         */
        clearSearchResults: function () {
            this.element.find('.tree-search-results').empty().hide();
            this.element.find('.tree-holder').show();
        },

        /**
         * Highlight the matched substring within a category name (escaped)
         */
        highlightMatch: function (name, query) {
            var escaped = $('<div/>').text(name).html();
            if (!query) {
                return escaped;
            }
            var safeQuery = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            var regex = new RegExp('(' + safeQuery + ')', 'ig');

            return escaped.replace(regex, '<span class="match">$1</span>');
        },

        buildTreeData: function (nodes) {
            var self = this;
            var treeData = [];

            if ($.isArray(nodes)) {
                $.each(nodes, function (index, node) {
                    treeData.push(self.buildNode(node));
                });
            } else if (typeof nodes === 'object') {
                return [self.buildNode(nodes)];
            }

            return treeData;
        },

        buildNode: function (node) {
            var self = this;
            var nodeData = {
                'id': node.id || node.category_id,
                'text': this.buildNodeText(node),
                'data': {
                    'category_id': node.id || node.category_id,
                    'path': node.path || '',
                    'expanded': node.expanded || false,
                    'has_linked_categories': node.has_linked_categories || false
                },
                'state': {
                    'opened': node.expanded || false,
                    'selected': false
                },
                'li_attr': {
                    'class': this.getNodeClasses(node)
                }
            };

            if (node.children && node.children.length > 0) {
                nodeData.children = [];
                $.each(node.children, function (index, child) {
                    nodeData.children.push(self.buildNode(child));
                });
            }

            return nodeData;
        },

        getNodeClasses: function (node) {
            var classes = [];

            if (node.expanded) {
                classes.push('expanded-path-node');
            }

            if (node.has_linked_categories) {
                classes.push('has-linked-categories');
            }

            if (node.css_class) {
                classes.push(node.css_class);
            }

            return classes.join(' ');
        },

        buildNodeText: function (node) {
            var nodeText = node.text || node.name || 'Category';

            return nodeText;
        },

        getContextMenuItems: function (node) {
            var self = this;
            var categoryId = node.data.category_id;

            return {
                'edit': {
                    'label': 'Edit',
                    'action': function () {
                        self.loadCategoryForm(categoryId);
                    }
                }
            };
        },

        loadCategoryForm: function (categoryId) {
            var currentId = this.options.currentMapping && this.options.currentMapping.id
                ? String(this.options.currentMapping.id)
                : null;

            // If we're already viewing this category, do nothing
            if (currentId && String(categoryId) === currentId) {
                return;
            }

            var baseUrl = this.options.editUrl || '';
            var url = baseUrl;

            // Replace either a concrete id or template id
            if (/\/edit\/id\/\d+/.test(baseUrl)) {
                url = baseUrl.replace(/\/edit\/id\/\d+/, '/edit/id/' + categoryId);
            } else {
                url = baseUrl.replace('/edit/id/0', '/edit/id/' + categoryId);
            }

            // Avoid reloading the same URL (normalize trailing slash)
            if (window.location.href.replace(/\/$/, '') === url.replace(/\/$/, '')) {
                return;
            }

            window.location.href = url;
        },

        autoLoadFirstCategory: function() {
            // Only auto-load if we're on the main listing page (not edit page)
            var currentUrl = window.location.href;
            if (currentUrl.indexOf('/edit/') === -1 && currentUrl.indexOf('/new') === -1) {
                var self = this;
                var treeData = this.options.treeJson;

                // Find the first root category
                var firstRootCategory = null;
                if ($.isArray(treeData) && treeData.length > 0) {
                    firstRootCategory = treeData[0];
                } else if (typeof treeData === 'object' && treeData.id) {
                    firstRootCategory = treeData;
                }

                // Load the first category if found
                if (firstRootCategory && firstRootCategory.id) {
                    // Delay loading to ensure DOM is ready
                    setTimeout(function() {
                        self.loadCategoryForm(firstRootCategory.id);
                    }, 100);
                }
            }
        },


        moveCategory: function (categoryId, parentId, position) {
            var self = this;
            $.ajax({
                url: this.options.moveUrl,
                type: 'POST',
                data: {
                    'id': categoryId,
                    'parent': parentId,
                    'position': position
                },
                success: function (response) {
                    if (response.success) {} else {
                        alert('Error moving category: ' + (response.message || 'Unknown error'));
                        self.refreshTree();
                    }
                },
                error: function () {
                    alert('Error moving category');
                    self.refreshTree();
                }
            });
        },

        refreshTree: function () {
            // Reload the page to refresh the tree
            location.reload();
        },

        /**
         * Apply tree enhancements for expanded paths and linked categories
         */
        applyTreeEnhancements: function () {
            var self = this;
            var treeInstance = this.element.find('.tree-holder').jstree(true);

            // Add CSS classes and visual indicators
            this.element.find('.expanded-path-node').each(function () {
                $(this).addClass('jstree-expanded-path');
            });

            this.element.find('.has-linked-categories').each(function () {
                $(this).addClass('jstree-linked-categories');
            });

            // Auto-scroll to show expanded path
            var firstExpandedNode = this.element.find('.expanded-path-node').first();
            if (firstExpandedNode.length > 0) {
                firstExpandedNode[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        },

        /**
         * Expand path to specific category
         */
        expandPathToCategory: function (categoryId) {
            var treeInstance = this.element.find('.tree-holder').jstree(true);
            if (!treeInstance) {
                return;
            }

            var nodeId = String(categoryId);
            var node = treeInstance.get_node(nodeId);
            if (!node) {
                return;
            }

            // Open all parents from root downwards
            var parents = (node.parents || []).slice().reverse();
            parents.forEach(function (parentId) {
                if (parentId && parentId !== '#') {
                    treeInstance.open_node(parentId);
                }
            });

            // Highlight and scroll into view without selecting (to avoid navigation)
            setTimeout(function () {
                var $li = $('#' + nodeId);
                if ($li.length > 0) {
                    $li.addClass('jstree-target-category');
                    $li[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            }, 150);
        },

        /**
         * Insert HTML with scripts and styles and execute them properly
         */
        insertHtmlWithScripts: function(selector, html) {
            var $container = $(selector);

            if ($container.length === 0) {
                console.error('Container not found:', selector);
                return;
            }

            // Extract scripts from HTML
            var $tempDiv = $('<div>').html(html);
            var scripts = [];
            var styles = [];

            // Extract script tags
            $tempDiv.find('script').each(function() {
                var scriptContent = $(this).html();
                if (scriptContent.trim()) {
                    scripts.push(scriptContent);
                }
                $(this).remove();
            });

            // Extract style tags
            $tempDiv.find('style').each(function() {
                var styleContent = $(this).html();
                if (styleContent.trim()) {
                    styles.push(styleContent);
                }
                $(this).remove();
            });

            // Insert cleaned HTML
            $container.html($tempDiv.html());

            // Add styles to head
            styles.forEach(function(styleContent) {
                if (!$('head style:contains("' + styleContent.substring(0, 50) + '")').length) {
                    $('<style type="text/css">' + styleContent + '</style>').appendTo('head');
                }
            });

            // Execute scripts
            scripts.forEach(function(scriptContent) {
                try {
                    eval(scriptContent);
                } catch (e) {
                    console.error('Error executing script:', e);
                }
            });
        }
    });

    return $.mage.categoryTree;
});