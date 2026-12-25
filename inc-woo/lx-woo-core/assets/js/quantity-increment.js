(function ($) {
    'use strict';

    function getDecimals(value) {
        var match = String(value).match(/(?:\.(\d+))?(?:[eE]([+-]?\d+))?$/);

        if (!match) {
            return 0;
        }

        return Math.max(0, (match[1] ? match[1].length : 0) - (match[2] ? Number(match[2]) : 0));
    }

    function refreshQuantityControls(context) {
        var $context = context ? $(context) : $(document);
        var $quantities = $context.find('.quantity').addBack('.quantity');

        $quantities.each(function () {
            var $quantity = $(this);
            var $input = $quantity.find('input.qty').first();

            if (!$input.length || $quantity.hasClass('buttons_added')) {
                return;
            }

            $quantity.addClass('buttons_added');
            $input.before('<input type="button" value="-" class="minus" aria-label="Giảm số lượng">');
            $input.after('<input type="button" value="+" class="plus" aria-label="Tăng số lượng">');
        });
    }

    function changeQuantity($button) {
        var $input = $button.closest('.quantity').find('input.qty').first();
        var current = parseFloat($input.val());
        var minimum = parseFloat($input.attr('min'));
        var maximum = parseFloat($input.attr('max'));
        var rawStep = $input.attr('step');
        var step = parseFloat(rawStep);
        var next;

        if (!$input.length || $input.is(':disabled') || $input.is('[readonly]')) {
            return;
        }

        current = Number.isFinite(current) ? current : 0;
        minimum = Number.isFinite(minimum) ? minimum : 0;
        maximum = Number.isFinite(maximum) ? maximum : null;
        step = rawStep === 'any' || !Number.isFinite(step) || step <= 0 ? 1 : step;

        next = $button.hasClass('plus') ? current + step : current - step;
        next = Math.max(minimum, next);

        if (maximum !== null) {
            next = Math.min(maximum, next);
        }

        $input.val(next.toFixed(getDecimals(step))).trigger('change');
    }

    $(function () {
        refreshQuantityControls(document);
    });

    $(document.body).on(
        'updated_wc_div.lxQuantity updated_cart_totals.lxQuantity wc_fragments_refreshed.lxQuantity found_variation.lxQuantity reset_data.lxQuantity',
        function () {
            refreshQuantityControls(document);
        }
    );

    $(document).on('click.lxQuantity', '.quantity .plus, .quantity .minus', function (event) {
        event.preventDefault();
        changeQuantity($(this));
    });
})(jQuery);
