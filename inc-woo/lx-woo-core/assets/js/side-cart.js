(function ($) {
    'use strict';

    function getWrap() {
        return $('.lx_side_cart_global').first();
    }

    function openSideCart() {
        var $wrap = getWrap();
        if (!$wrap.length) {
            return;
        }
        var scrollbarW = window.innerWidth - document.documentElement.clientWidth;
        if (scrollbarW > 0) {
            document.body.style.setProperty('padding-right', scrollbarW + 'px', 'important');
        }
        $wrap.find('.lx_woo_cart_panel').addClass('is-active');
        $wrap.find('.lx_woo_cart_panel_overlay').addClass('is-active');
        $('html, body').addClass('lx-cart-open');
    }

    function closeSideCart() {
        var $wrap = getWrap();
        if (!$wrap.length) {
            return;
        }
        $wrap.find('.lx_woo_cart_panel').removeClass('is-active');
        $wrap.find('.lx_woo_cart_panel_overlay').removeClass('is-active');
        $('html, body').removeClass('lx-cart-open');
        document.body.style.removeProperty('padding-right');
    }

    function applyFragments(fragments) {
        if (!fragments || typeof fragments !== 'object') {
            return;
        }
        $.each(fragments, function (selector, html) {
            var $targets = $(selector);
            if ($targets.length) {
                $targets.replaceWith(html);
            }
        });
    }

    function updateCartItemQty(cartItemKey, newQty, $sourceEl) {
        var $wrap = getWrap();
        var $dropdown = $wrap.find('.lx_floating_cart_dropdown');
        var $row = $sourceEl.closest('.lx_mini_cart_item');
        var $controls = $row.find('.lx_qty_btn, .lx_mini_cart_remove');

        $controls.prop('disabled', true);
        $dropdown.addClass('is-loading');

        var ajaxUrl = (typeof lxSideCartData !== 'undefined' && lxSideCartData.ajaxUrl)
            ? lxSideCartData.ajaxUrl
            : ((typeof lxMainData !== 'undefined' && lxMainData.ajaxUrl) ? lxMainData.ajaxUrl : '/wp-admin/admin-ajax.php');

        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'lx_ajax_update_cart_qty',
                cart_item_key: cartItemKey,
                qty: newQty
            },
            success: function (response) {
                if (response && response.fragments) {
                    applyFragments(response.fragments);
                    $(document.body).trigger('wc_fragments_refreshed', [response.fragments]);
                    if (newQty <= 0) {
                        $(document.body).trigger('removed_from_cart', [response.fragments, response.cart_hash]);
                    }
                }
            },
            complete: function () {
                $controls.prop('disabled', false);
                $wrap.find('.lx_floating_cart_dropdown').removeClass('is-loading');
            }
        });
    }

    $(function () {
        if (!getWrap().length) {
            return;
        }

        // Trigger from floating FAB button or CTA contact list cart item
        $(document).on('click', '.lx_side_cart_global .lx_woo_cart_trigger, #lx_floating_contacts .lx_fc_item_cart', function (e) {
            e.preventDefault();
            var $toggle = $('#lx_fc_toggle');
            if ($toggle.length && $toggle.attr('aria-expanded') === 'true') {
                $toggle.trigger('click');
            }
            openSideCart();
        });

        // Trigger from Header cart icon
        $(document).on('click', '.lx_woo_cart_wrap > .lx_woo_action_btn', function (e) {
            if (!getWrap().length) {
                return;
            }
            e.preventDefault();
            openSideCart();
        });

        // Trigger from Mobile offcanvas cart link
        $(document).on('click', '.lx_mobile_cart_link', function (e) {
            if (!getWrap().length) {
                return;
            }
            e.preventDefault();
            $('.lx_menu_offcanvas, .lx_menu_backdrop').removeClass('is-open');
            $('body').removeClass('is-menu-open');
            openSideCart();
        });

        // Close drawer
        $(document).on('click', '.lx_side_cart_global .lx_woo_cart_close, .lx_side_cart_global .lx_woo_cart_panel_overlay', function (e) {
            e.preventDefault();
            closeSideCart();
        });

        $(document).on('keydown', function (e) {
            if (e.key === 'Escape' && getWrap().find('.lx_woo_cart_panel').hasClass('is-active')) {
                closeSideCart();
            }
        });

        // Prevent background scrolling on overlay touchmove/wheel
        $(document).on('touchmove wheel', '.lx_side_cart_global .lx_woo_cart_panel_overlay', function (e) {
            e.preventDefault();
        });

        // Quantity +/- inside Side Cart
        $(document).on('click', '.lx_side_cart_global .lx_qty_btn', function (e) {
            e.preventDefault();
            var $button = $(this);
            var $wrapper = $button.closest('.lx_mini_cart_qty_wrapper');
            var $input = $wrapper.find('.lx_qty_input');
            var currentVal = parseInt($input.val(), 10) || 1;
            var newVal = currentVal;

            if ($button.hasClass('lx_qty_plus')) {
                newVal = currentVal + 1;
            } else if ($button.hasClass('lx_qty_minus')) {
                newVal = currentVal - 1;
            }

            var $item = $button.closest('.lx_mini_cart_item');
            var cartItemKey = String($item.attr('data-cart-item-key') || '');
            if (!cartItemKey) {
                return;
            }

            updateCartItemQty(cartItemKey, Math.max(0, newVal), $button);
        });

        // Remove item button inside Side Cart
        $(document).on('click', '.lx_side_cart_global .lx_mini_cart_remove', function (e) {
            e.preventDefault();
            var $btn = $(this);
            var cartItemKey = String($btn.attr('data-cart-item-key') || $btn.closest('.lx_mini_cart_item').attr('data-cart-item-key') || '');
            if (!cartItemKey) {
                return;
            }

            updateCartItemQty(cartItemKey, 0, $btn);
        });

        // Auto-open Side Cart when product is added via AJAX
        $(document.body).on('added_to_cart', function (event, fragments) {
            var $wrap = getWrap();
            if (!$wrap.length) {
                return;
            }

            if (fragments && fragments['div.lx_floating_cart_dropdown']) {
                applyFragments({ 'div.lx_floating_cart_dropdown': fragments['div.lx_floating_cart_dropdown'] });
            }

            var autoOpen = (typeof lxSideCartData !== 'undefined')
                ? Boolean(parseInt(lxSideCartData.autoOpen, 10))
                : ($wrap.attr('data-auto-open') === '1');

            if (autoOpen) {
                openSideCart();
            }
        });
    });
})(jQuery);
