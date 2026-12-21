(function ($) {
    'use strict';

    var cfg = typeof lxGlobalServicesData !== 'undefined' ? lxGlobalServicesData : {
        currencySymbol: '₫',
        currencyPos: 'right',
        thousandSep: '.',
        decimalSep: ',',
        decimals: 0,
        freeLabel: 'Miễn phí',
        requiredMsg: 'Vui lòng chọn dịch vụ bắt buộc:'
    };

    function formatMoney(amount) {
        var num = parseFloat(amount);
        if (isNaN(num)) {
            num = 0;
        }
        var decimals = parseInt(cfg.decimals, 10) || 0;
        var fixed = num.toFixed(decimals);
        var parts = fixed.split('.');
        var intPart = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, cfg.thousandSep || '.');
        var formatted = decimals > 0 && parts[1] ? intPart + (cfg.decimalSep || ',') + parts[1] : intPart;
        var sym = cfg.currencySymbol || '₫';

        switch (cfg.currencyPos) {
            case 'left':
                return sym + formatted;
            case 'left_space':
                return sym + ' ' + formatted;
            case 'right_space':
                return formatted + ' ' + sym;
            case 'right':
            default:
                return formatted + sym;
        }
    }

    function isGroupOrType($group) {
        var t = String($group.data('group-type') || '');
        return t === 'or' || t === 'radio';
    }

    function updateGroupStates($box) {
        $box.find('.lx_srv_group').each(function () {
            var $group = $(this);
            var isOr = isGroupOrType($group);
            var isRequired = String($group.data('required')) === '1';
            var hasChecked = $group.find('.lx_srv_input:checked').length > 0;

            $group.find('.lx_srv_item').each(function () {
                var $item = $(this);
                var checked = $item.find('.lx_srv_input').is(':checked');
                $item.toggleClass('is-selected', checked);
            });

            var selectedLabels = [];
            $group.find('.lx_srv_input:checked').each(function () {
                var $item = $(this).closest('.lx_srv_item');
                var name = $.trim($item.find('.lx_srv_item_name').text());
                var price = $.trim($item.find('.lx_srv_item_price').text());
                if (name) {
                    selectedLabels.push(price ? (name + ' (' + price + ')') : name);
                }
            });

            var $summary = $group.find('.lx_srv_group_selected_summary');
            if ($summary.length) {
                if (selectedLabels.length > 0) {
                    $summary.text(selectedLabels.join(', ')).removeClass('d-none');
                } else {
                    $summary.empty().addClass('d-none');
                }
            }

            if (hasChecked) {
                $group.removeClass('has-error');
            }
        });
    }

    function recalculateBox($box) {
        if (!$box.length) {
            return;
        }

        updateGroupStates($box);

        var basePrice = parseFloat($box.data('base-price')) || 0;
        var addonsTotal = 0;

        $box.find('.lx_srv_input:checked').each(function () {
            var p = parseFloat($(this).data('price')) || 0;
            addonsTotal += p;
        });

        var unitTotal = basePrice + addonsTotal;

        $box.find('.lx_srv_base_price').text(formatMoney(basePrice));
        $box.find('.lx_srv_addons_price').text('+' + formatMoney(addonsTotal));
        $box.find('.lx_srv_unit_total').text(formatMoney(unitTotal));
    }

    function validateBox($box) {
        if (!$box.length) {
            return true;
        }

        $box.find('.lx_srv_group').removeClass('has-error');
        $box.find('.lx_srv_error').addClass('d-none').empty();
        return true;
    }

    function initBox($container) {
        var $boxes = ($container && $container.length)
            ? $container.find('.lx_global_services_box')
            : $('.lx_global_services_box');

        $boxes.each(function () {
            recalculateBox($(this));
        });
    }

    // Track already-checked non-required "Hoặc" radio to allow toggle-off on click
    $(document).on('mousedown', '.lx_global_services_box .lx_srv_item.is-radio', function () {
        var $item = $(this);
        var $group = $item.closest('.lx_srv_group');
        var isRequired = String($group.data('required')) === '1';
        if (isRequired) {
            return;
        }
        var $input = $item.find('.lx_srv_input');
        $input.data('was-checked', $input.is(':checked'));
    });

    $(document).on('click', '.lx_global_services_box .lx_srv_input', function () {
        var $input = $(this);
        var $group = $input.closest('.lx_srv_group');
        var isOr = isGroupOrType($group);
        var isRequired = String($group.data('required')) === '1';

        if (isOr && !isRequired && $input.data('was-checked')) {
            $input.prop('checked', false).data('was-checked', false);
            $input.trigger('change');
        }
    });

    $(document).on('change', '.lx_global_services_box .lx_srv_input', function () {
        var $box = $(this).closest('.lx_global_services_box');
        $box.find('.lx_srv_error').addClass('d-none').empty();
        recalculateBox($box);
    });

    $(document).on('click', '.lx_global_services_box .lx_srv_group_head', function (e) {
        e.preventDefault();
        var $group = $(this).closest('.lx_srv_group');
        var $box = $group.closest('.lx_global_services_box');
        var shouldOpen = $group.hasClass('is-collapsed');

        if (shouldOpen) {
            $box.find('.lx_srv_group').not($group).each(function () {
                $(this).addClass('is-collapsed');
                $(this).find('.lx_srv_group_toggle').attr('aria-expanded', 'false');
            });
        }

        $group.toggleClass('is-collapsed', !shouldOpen);
        $group.find('.lx_srv_group_toggle').attr('aria-expanded', shouldOpen ? 'true' : 'false');
    });

    // Sync base price dynamically when customer picks a variation on Variable Products
    $(document).on('show_variation', 'form.variations_form', function (e, variation) {
        var $form = $(this);
        var $box = $form.find('.lx_global_services_box');
        if (!$box.length) {
            return;
        }
        if (variation && typeof variation.display_price !== 'undefined') {
            $box.data('base-price', parseFloat(variation.display_price) || 0);
            recalculateBox($box);
        }
    });

    $(document).on('hide_variation reset_data', 'form.variations_form', function () {
        var $form = $(this);
        var $box = $form.find('.lx_global_services_box');
        if (!$box.length) {
            return;
        }
        var defBase = parseFloat($box.data('default-base-price')) || 0;
        $box.data('base-price', defBase);
        recalculateBox($box);
    });

    // Do not block cart submission; simply clear visual errors and let chosen options submit
    $(document).on('submit', 'form.cart', function () {
        var $box = $(this).find('.lx_global_services_box');
        if ($box.length) {
            validateBox($box);
        }
    });

    // Expose non-blocking validator for Quick View JS / Quick Buy
    window.lxValidateGlobalServices = function ($form) {
        var $box = $form.find('.lx_global_services_box');
        return validateBox($box);
    };

    $(document.body).on('lx_global_services_init', function (e, $container) {
        initBox($container);
    });

    $(document).ready(function () {
        initBox();
    });
})(jQuery);
