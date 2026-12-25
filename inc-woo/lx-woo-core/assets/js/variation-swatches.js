(function ($) {
    'use strict';

    /**
     * Sync swatch items (selected & disabled states) from their paired WooCommerce <select>.
     *
     * @param {jQuery} $form Variation form element.
     */
    function syncFormSwatches($form) {
        if (!$form || !$form.length) {
            return;
        }

        $form.find('.lx-variable-items-wrapper').each(function () {
            var $wrapper = $(this);
            var $cell = $wrapper.closest('td.value, .value');
            var $select = $cell.find('select').first();

            if (!$select.length) {
                return;
            }

            var currentVal = String($select.val() || '');
            var enabledMap = {};

            $select.find('option').each(function () {
                var $opt = $(this);
                var optVal = String($opt.attr('value') || '');
                if (optVal === '') {
                    return;
                }
                if (!$opt.prop('disabled') && !$opt.is(':disabled')) {
                    enabledMap[optVal] = true;
                }
            });

            $wrapper.find('.variable-item').each(function () {
                var $item = $(this);
                var itemVal = String($item.attr('data-value') || '');
                var isEnabled = Boolean(enabledMap[itemVal]);
                var isSelected = isEnabled && currentVal !== '' && itemVal === currentVal;

                $item.toggleClass('disabled', !isEnabled);
                $item.attr('aria-disabled', isEnabled ? 'false' : 'true');
                $item.toggleClass('selected', isSelected);
                $item.attr('aria-checked', isSelected ? 'true' : 'false');
            });
        });
    }

    /**
     * Initialize a variation form: hide native <select> elements and sync swatches.
     *
     * @param {jQuery} $form Variation form element.
     */
    function initForm($form) {
        if (!$form || !$form.length) {
            return;
        }

        $form.find('select.lx-swatch-raw-select').hide();
        syncFormSwatches($form);
    }

    $(function () {
        $('.variations_form').each(function () {
            initForm($(this));
        });
    });

    $(document).on('wc_variation_form.lxSwatches', '.variations_form', function () {
        initForm($(this));
    });

    $(document).on('woocommerce_update_variation_values.lxSwatches reset_data.lxSwatches', '.variations_form', function () {
        syncFormSwatches($(this));
    });

    $(document).on('change.lxSwatches', '.variations_form .variations select', function () {
        syncFormSwatches($(this).closest('.variations_form'));
    });

    $(document).on('click.lxSwatches', '.lx-variable-items-wrapper .variable-item', function (e) {
        e.preventDefault();

        var $item = $(this);
        if ($item.hasClass('disabled')) {
            return;
        }

        var $cell = $item.closest('td.value, .value');
        var $select = $cell.find('select').first();
        if (!$select.length) {
            return;
        }

        var value = String($item.attr('data-value') || '');
        if ($item.hasClass('selected')) {
            $select.val('').trigger('change');
            return;
        }

        var hasOption = $select.find('option').filter(function () {
            return String($(this).attr('value') || '') === value && !$(this).prop('disabled');
        }).length > 0;

        if (hasOption) {
            $select.val(value).trigger('change');
        }
    });

    $(document).on('keydown.lxSwatches', '.lx-variable-items-wrapper .variable-item', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            $(this).trigger('click');
        }
    });
})(jQuery);
