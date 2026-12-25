(function ($) {
    'use strict';

    /**
     * Parse the live product-quantity map injected by WooCommerce fragments or footer.
     *
     * @returns {Object}
     */
    function readCartQtyMap() {
        var $node = $('script.lx-cart-product-qty-map').first();
        if (!$node.length) {
            return {};
        }

        try {
            var parsed = JSON.parse($node.text() || '{}');
            return (parsed && typeof parsed === 'object') ? parsed : {};
        } catch (err) {
            return {};
        }
    }

    /**
     * Sync all product card "Đã có trong giỏ" badges and card borders.
     *
     * @param {Object} [map] Optional pre-parsed map.
     */
    function syncAllInCartBadges(map) {
        var qtyMap = map || readCartQtyMap();
        var labelPrefix = (typeof lxInCartBadgeData !== 'undefined' && lxInCartBadgeData.i18n && lxInCartBadgeData.i18n.inCart)
            ? lxInCartBadgeData.i18n.inCart
            : 'Đã có trong giỏ';

        $('.lx_in_cart_badge[data-product-id]').each(function () {
            var $badge = $(this);
            var productId = String($badge.attr('data-product-id') || '');
            var qty = parseInt(qtyMap[productId] || 0, 10) || 0;
            var $card = $badge.closest('li.product, .product');

            if (qty > 0) {
                $badge.addClass('is-active').attr('aria-hidden', 'false');
                $badge.find('.lx_in_cart_badge_text').text(labelPrefix + ' (' + qty + ')');
                if ($card.length) {
                    $card.addClass('lx-in-cart');
                }
            } else {
                $badge.removeClass('is-active').attr('aria-hidden', 'true');
                $badge.find('.lx_in_cart_badge_text').text('');
                if ($card.length) {
                    $card.removeClass('lx-in-cart');
                }
            }
        });

        $('.lx-loop-atc-btn[data-product_id]').each(function () {
            var $btn = $(this);
            if ($btn.hasClass('is-loading')) {
                return;
            }
            var productId = String($btn.attr('data-product_id') || '');
            var qty = parseInt(qtyMap[productId] || 0, 10) || 0;
            var isInCart = qty > 0 || $btn.hasClass('added');

            if (isInCart) {
                $btn.addClass('is-in-cart');
                $btn.find('i').attr('class', 'fa-solid fa-check');
                $btn.find('span').text('Đã thêm giỏ hàng');
            } else {
                $btn.removeClass('is-in-cart');
                $btn.find('i').attr('class', 'fa-solid fa-cart-shopping');
                $btn.find('span').text('Thêm giỏ hàng');
            }
        });
    }

    var toastTimer = null;
    function showAddedToCartToast() {
        var cartUrl = (typeof wc_add_to_cart_params !== 'undefined' && wc_add_to_cart_params.cart_url)
            ? wc_add_to_cart_params.cart_url
            : '/wp/gio-hang/';

        var $toast = $('#lxAtcBottomToast');
        if (!$toast.length) {
            $toast = $(
                '<div id="lxAtcBottomToast" class="lx-atc-bottom-toast" role="status" aria-live="polite">' +
                    '<i class="fa-solid fa-circle-check lx-atc-toast-icon" aria-hidden="true"></i>' +
                    '<span class="lx-atc-toast-text">Đã thêm sản phẩm vào giỏ hàng thành công!</span>' +
                    '<a class="lx-atc-toast-link" href="' + cartUrl + '">Xem giỏ hàng</a>' +
                '</div>'
            );
            $('body').append($toast);
        } else {
            $toast.find('.lx-atc-toast-link').attr('href', cartUrl);
        }

        // Force reflow for animation
        $toast.removeClass('is-visible');
        void $toast[0].offsetWidth;
        $toast.addClass('is-visible');

        if (toastTimer) {
            clearTimeout(toastTimer);
        }
        toastTimer = setTimeout(function () {
            $toast.removeClass('is-visible');
        }, 3500);
    }

    $(function () {
        syncAllInCartBadges();
    });

    $(document.body).on('adding_to_cart', function (event, $button) {
        if ($button && $button.length && $button.hasClass('lx-loop-atc-btn')) {
            $button.addClass('is-loading').removeClass('is-in-cart added');
            $button.find('i').attr('class', 'fa-solid fa-spinner fa-spin');
            $button.find('span').text('Đang thêm...');
        }
    });

    $(document).on('click', '.lx-loop-atc-btn.ajax_add_to_cart', function () {
        var $button = $(this);
        if (!$button.hasClass('is-loading')) {
            $button.addClass('is-loading');
            $button.find('i').attr('class', 'fa-solid fa-spinner fa-spin');
            $button.find('span').text('Đang thêm...');
        }
    });

    $(document.body).on('added_to_cart', function (event, fragments, cartHash, $button) {
        if ($button && $button.length && $button.hasClass('lx-loop-atc-btn')) {
            $button.removeClass('is-loading loading').addClass('is-in-cart added');
            $button.find('i').attr('class', 'fa-solid fa-check');
            $button.find('span').text('Đã thêm giỏ hàng');
        }
        showAddedToCartToast();
    });

    $(document.body).on(
        'wc_fragments_loaded wc_fragments_refreshed added_to_cart removed_from_cart updated_wc_div',
        function (event, fragments) {
            if (fragments && fragments['script.lx-cart-product-qty-map']) {
                var $existing = $('script.lx-cart-product-qty-map');
                if ($existing.length) {
                    $existing.replaceWith(fragments['script.lx-cart-product-qty-map']);
                } else {
                    $('body').append(fragments['script.lx-cart-product-qty-map']);
                }
            }
            syncAllInCartBadges();
        }
    );
})(jQuery);
