/**
 * ZOYO Bulk Pricing - Admin JavaScript
 *
 * Handles dynamic rule rows, sortable, validation, and re-indexing.
 */
(function($) {
    'use strict';

    const ZOYO = {
        init: function() {
            this.bindEvents();
            this.initSortable();
        },

        bindEvents: function() {
            // Add rule button
            $(document).on('click', '.zoyo-add-rule', this.addRule);

            // Remove rule button
            $(document).on('click', '.zoyo-remove-rule', this.removeRule);

            // Real-time validation
            $(document).on('change input', '.zoyo-field-min-qty, .zoyo-field-max-qty, .zoyo-field-price, .zoyo-field-moq', this.validateField);

            // WooCommerce variation panel loaded
            $(document).on('woocommerce_variations_loaded', this.initSortable);
            $(document).on('woocommerce_variations_added', this.initSortable);
        },

        initSortable: function() {
            $('.zoyo-bulk-pricing-rows').sortable({
                handle: '.zoyo-sortable-handle',
                axis: 'y',
                cursor: 'grabbing',
                placeholder: 'zoyo-sortable-placeholder',
                update: function(event, ui) {
                    ZOYO.reindexRows($(this));
                }
            });
        },

        addRule: function(e) {
            e.preventDefault();

            var $table = $(this).closest('.zoyo-bulk-pricing-wrapper, .zoyo-bulk-pricing-variation-wrapper');
            var $tbody = $table.find('.zoyo-bulk-pricing-rows');
            var fieldName = $tbody.data('field-name');
            var index = $tbody.find('tr').length;

            var row = ZOYO.buildRowHtml(fieldName, index, {
                min_qty: 1,
                max_qty: '',
                price: '',
                moq: 1,
                enabled: true
            });

            $tbody.append(row);
            ZOYO.initSortable();
        },

        removeRule: function(e) {
            e.preventDefault();

            if (!confirm(zoyoBulkPricing.i18n.confirmRemove)) {
                return;
            }

            var $tbody = $(this).closest('.zoyo-bulk-pricing-rows');
            $(this).closest('tr').remove();
            ZOYO.reindexRows($tbody);
        },

        validateField: function() {
            var $field = $(this);
            var value = $field.val();
            var isValid = true;
            var errorMsg = '';

            $field.removeClass('zoyo-field-error');

            if ($field.hasClass('zoyo-field-min-qty')) {
                if (value !== '' && (parseInt(value) < 1 || isNaN(parseInt(value)))) {
                    isValid = false;
                    errorMsg = zoyoBulkPricing.i18n.minQtyError;
                }
            }

            if ($field.hasClass('zoyo-field-max-qty')) {
                if (value !== '') {
                    var $row = $field.closest('tr');
                    var minQty = parseInt($row.find('.zoyo-field-min-qty').val()) || 1;
                    if (parseInt(value) < minQty) {
                        isValid = false;
                        errorMsg = zoyoBulkPricing.i18n.maxQtyError;
                    }
                }
            }

            if ($field.hasClass('zoyo-field-price')) {
                if (value !== '' && (parseFloat(value) < 0 || isNaN(parseFloat(value)))) {
                    isValid = false;
                    errorMsg = zoyoBulkPricing.i18n.priceError;
                }
            }

            if ($field.hasClass('zoyo-field-moq')) {
                if (value !== '' && (parseInt(value) < 1 || isNaN(parseInt(value)))) {
                    isValid = false;
                    errorMsg = zoyoBulkPricing.i18n.moqError;
                }
            }

            if (!isValid) {
                $field.addClass('zoyo-field-error');
                $field.attr('title', errorMsg);
            } else {
                $field.removeAttr('title');
            }

            return isValid;
        },

        reindexRows: function($tbody) {
            var fieldName = $tbody.data('field-name');

            $tbody.find('tr').each(function(index) {
                $(this).find('input').each(function() {
                    var name = $(this).attr('name');
                    if (name) {
                        // Replace the index in the field name
                        var newName = name.replace(/\[\d+\]/, '[' + index + ']');
                        $(this).attr('name', newName);
                    }
                });
            });
        },

        buildRowHtml: function(fieldName, index, rule) {
            var checked = rule.enabled ? ' checked="checked"' : '';
            var maxQty = rule.max_qty !== '' && rule.max_qty !== null ? rule.max_qty : '';
            var price = rule.price !== '' && rule.price !== null ? rule.price : '';

            var html = '<tr class="zoyo-bulk-pricing-row">';
            html += '<td class="zoyo-col-sort"><span class="dashicons dashicons-menu zoyo-sortable-handle"></span></td>';
            html += '<td><input type="number" name="' + fieldName + '[' + index + '][min_qty]" value="' + rule.min_qty + '" min="1" step="1" class="small-text zoyo-field-min-qty" /></td>';
            html += '<td><input type="number" name="' + fieldName + '[' + index + '][max_qty]" value="' + maxQty + '" min="1" step="1" class="small-text zoyo-field-max-qty" placeholder="∞" /></td>';
            html += '<td><input type="number" name="' + fieldName + '[' + index + '][price]" value="' + price + '" min="0" step="0.01" class="small-text zoyo-field-price" /></td>';
            html += '<td><input type="number" name="' + fieldName + '[' + index + '][moq]" value="' + rule.moq + '" min="1" step="1" class="small-text zoyo-field-moq" /></td>';
            html += '<td><input type="checkbox" name="' + fieldName + '[' + index + '][enabled]" value="1"' + checked + ' class="zoyo-field-enabled" /></td>';
            html += '<td><button type="button" class="button zoyo-remove-rule">' + 'Remove' + '</button></td>';
            html += '</tr>';

            return html;
        }
    };

    $(document).ready(function() {
        ZOYO.init();
    });

})(jQuery);
