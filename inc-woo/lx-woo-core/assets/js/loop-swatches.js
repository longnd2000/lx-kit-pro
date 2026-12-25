(function ($) {
    'use strict';

    if (typeof lxLoopSwatchesData === 'undefined') {
        return;
    }

    function parseVariations($swatches) {
        var cached = $swatches.data('parsedVariations');
        if (Array.isArray(cached)) {
            return cached;
        }
        var raw = $swatches.attr('data-variations') || '[]';
        var parsed = [];
        try {
            parsed = JSON.parse(raw);
            if (!Array.isArray(parsed)) {
                parsed = [];
            }
        } catch (err) {
            parsed = [];
        }
        $swatches.data('parsedVariations', parsed);
        return parsed;
    }

    function getSelectedAttrs($swatches) {
        var selected = {};
        $swatches.find('.lx_loop_swatch_row').each(function () {
            var $row = $(this);
            var attrName = String($row.attr('data-attribute-name') || '');
            var $select = $row.find('.lx_loop_swatch_select').first();
            if (attrName) {
                selected[attrName] = $select.length ? String($select.val() || '') : '';
            }
        });
        return selected;
    }

    function matchVariation(variations, attrs) {
        var attrKeys = Object.keys(attrs);
        for (var i = 0; i < variations.length; i++) {
            var v = variations[i];
            var vAttrs = v.attrs || {};
            var matched = true;
            for (var j = 0; j < attrKeys.length; j++) {
                var k = attrKeys[j];
                var wanted = attrs[k];
                var actual = (typeof vAttrs[k] !== 'undefined') ? String(vAttrs[k]) : '';
                if (!wanted || (actual !== '' && actual !== wanted)) {
                    matched = false;
                    break;
                }
            }
            if (matched) {
                return v;
            }
        }
        return null;
    }

    function isOptionAvailable(variations, currentAttrs, targetAttrName, targetValue) {
        var testAttrs = $.extend({}, currentAttrs);
        testAttrs[targetAttrName] = targetValue;
        var keys = Object.keys(testAttrs);

        for (var i = 0; i < variations.length; i++) {
            var v = variations[i];
            if (!v.in_stock) {
                continue;
            }
            var vAttrs = v.attrs || {};
            var ok = true;
            for (var j = 0; j < keys.length; j++) {
                var k = keys[j];
                var wanted = testAttrs[k];
                if (!wanted) {
                    continue;
                }
                var actual = (typeof vAttrs[k] !== 'undefined') ? String(vAttrs[k]) : '';
                if (actual !== '' && actual !== wanted) {
                    ok = false;
                    break;
                }
            }
            if (ok) {
                return true;
            }
        }
        return false;
    }

    function showCardNotice($swatches, msg) {
        var $notice = $swatches.find('.lx_loop_swatch_notice');
        if (!$notice.length) {
            return;
        }
        if (!msg) {
            $notice.removeClass('is-visible').text('');
            return;
        }
        $notice.addClass('is-visible').text(msg);
        clearTimeout($swatches.data('noticeTimer'));
        $swatches.data('noticeTimer', setTimeout(function () {
            $notice.removeClass('is-visible').text('');
        }, 2500));
    }

    function syncCardUI($swatches, variation) {
        var $card = $swatches.closest('li.product, .product');
        if (!$card.length) {
            return;
        }

        // Price update
        var $price = $card.find('.lx_product_content .price').first();
        if ($price.length) {
            if (typeof $price.data('defaultPrice') === 'undefined') {
                $price.data('defaultPrice', $price.html());
            }
            if (variation && variation.price_html) {
                $price.html(variation.price_html);
            } else {
                $price.html($price.data('defaultPrice'));
            }
        }

        // Image update
        var $img = $card.find('img.lx_main_img').first();
        if ($img.length) {
            if (typeof $img.data('defaultSrc') === 'undefined') {
                $img.data('defaultSrc', $img.attr('src') || '');
                $img.data('defaultSrcset', $img.attr('srcset') || '');
            }
            if (variation && variation.image_src) {
                $img.attr('src', variation.image_src).removeAttr('srcset');
            } else if ($img.data('defaultSrc')) {
                $img.attr('src', $img.data('defaultSrc'));
                if ($img.data('defaultSrcset')) {
                    $img.attr('srcset', $img.data('defaultSrcset'));
                }
            }
        }

        // Sale badge update
        var $sale = $card.find('.onsale').first();
        if ($sale.length) {
            if (typeof $sale.data('defaultText') === 'undefined') {
                $sale.data('defaultText', $sale.text());
            }
            if (variation && variation.sale_pct > 0) {
                $sale.text('-' + variation.sale_pct + '%').show();
            } else if (variation && variation.sale_pct === 0) {
                $sale.hide();
            } else {
                $sale.text($sale.data('defaultText')).show();
            }
        }

        // Button state
        var isReady = Boolean(variation && variation.id && variation.in_stock);
        $swatches.attr('data-selected-variation', variation ? variation.id : 0);
        $swatches.data('selectedVariation', variation || null);

        $card.find('.add_to_cart_button:not(.lx_two_btn_view), .product_type_variable:not(.lx_two_btn_view), .lx-quick-buy-btn-loop').toggleClass('is-variation-unavailable', !isReady);
    }

    function refreshSwatchesState($swatches) {
        var variations = parseVariations($swatches);
        if (!variations.length) {
            return;
        }

        var selectedAttrs = getSelectedAttrs($swatches);
        var matched = matchVariation(variations, selectedAttrs);
        syncCardUI($swatches, matched);
    }

    function initAllCards() {
        $('.lx_loop_swatches').each(function () {
            var $swatches = $(this);
            if ($swatches.data('lxInitialized')) {
                return;
            }
            $swatches.data('lxInitialized', true);
            refreshSwatchesState($swatches);
        });
    }

    $(function () {
        initAllCards();
    });

    // Re-init after Slick / AJAX pagination / dynamic loads
    $(document.body).on('init.lxLoopSwatches updated_wc_div', function () {
        initAllCards();
    });

    // Ngăn click vào select bị hiểu nhầm là click thẻ link của sản phẩm
    $(document).on('click', '.lx_loop_swatches .lx_loop_swatch_select', function (e) {
        e.stopPropagation();
    });

    // Change select dropdown
    $(document).on('change', '.lx_loop_swatches .lx_loop_swatch_select', function (e) {
        e.stopPropagation();

        var $select = $(this);
        var $row = $select.closest('.lx_loop_swatch_row');
        var $swatches = $select.closest('.lx_loop_swatches');
        var variations = parseVariations($swatches);
        var attrName = String($row.attr('data-attribute-name') || '');
        var chosenVal = String($select.val() || '');

        showCardNotice($swatches, '');

        var selectedAttrs = getSelectedAttrs($swatches);
        var matched = matchVariation(variations, selectedAttrs);

        // Nếu tổ hợp nhiều thuộc tính không tồn tại hoặc hết hàng, tự chọn biến thể còn hàng gần nhất khớp lựa chọn vừa đổi
        if (!matched || !matched.in_stock) {
            for (var i = 0; i < variations.length; i++) {
                var v = variations[i];
                if (!v.in_stock) {
                    continue;
                }
                var vAttrs = v.attrs || {};
                var actual = (typeof vAttrs[attrName] !== 'undefined') ? String(vAttrs[attrName]) : '';
                if (actual === '' || actual === chosenVal) {
                    $swatches.find('.lx_loop_swatch_row').each(function () {
                        var $otherRow = $(this);
                        var otherName = String($otherRow.attr('data-attribute-name') || '');
                        if (otherName === attrName) {
                            return;
                        }
                        var targetVal = (typeof vAttrs[otherName] !== 'undefined') ? String(vAttrs[otherName]) : '';
                        if (targetVal) {
                            $otherRow.find('.lx_loop_swatch_select').first().val(targetVal);
                        }
                    });
                    break;
                }
            }
        }

        refreshSwatchesState($swatches);
    });

    function submitVariationAction($btn, isQuickBuy) {
        var $card = $btn.closest('li.product, .product');
        var $swatches = $card.find('.lx_loop_swatches').first();
        if (!$swatches.length) {
            return false;
        }

        if ($btn.hasClass('loading')) {
            return true;
        }

        var variation = $swatches.data('selectedVariation');
        if (!variation || !variation.id) {
            showCardNotice($swatches, lxLoopSwatchesData.i18n.selectOption);
            return true;
        }

        if (!variation.in_stock) {
            showCardNotice($swatches, lxLoopSwatchesData.i18n.outOfStock);
            return true;
        }

        var productId = parseInt($swatches.attr('data-product-id'), 10) || 0;
        var payload = $.extend({}, getSelectedAttrs($swatches), {
            action: 'lx_loop_add_variation_to_cart',
            security: lxLoopSwatchesData.nonce,
            product_id: productId,
            variation_id: variation.id,
            quantity: 1,
            quick_buy: isQuickBuy ? 1 : 0
        });

        $btn.removeClass('added').addClass('loading');

        $.ajax({
            url: lxLoopSwatchesData.ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: payload,
            success: function (res) {
                if (res && res.success && res.data) {
                    if (isQuickBuy) {
                        var redirectUrl = res.data.checkoutUrl || lxLoopSwatchesData.checkoutUrl;
                        if (redirectUrl) {
                            window.location.href = redirectUrl;
                            return;
                        }
                    }

                    $btn.removeClass('loading').addClass('added');
                    if (res.data.fragments) {
                        $(document.body).trigger('added_to_cart', [res.data.fragments, res.data.cart_hash, $btn]);
                    }
                    $card.find('a.added_to_cart').remove();
                } else {
                    $btn.removeClass('loading');
                    var errMsg = (res && res.data && res.data.message) ? res.data.message : lxLoopSwatchesData.i18n.addError;
                    showCardNotice($swatches, errMsg);
                }
            },
            error: function () {
                $btn.removeClass('loading');
                showCardNotice($swatches, lxLoopSwatchesData.i18n.addError);
            }
        });

        return true;
    }

    // Intercept Add to Cart / Select Options on variable cards with Quick Swatches
    $(document).on('click', '.lx_has_loop_swatches .add_to_cart_button:not(.lx_two_btn_view), .lx_has_loop_swatches .product_type_variable:not(.lx_two_btn_view)', function (e) {
        e.preventDefault();
        e.stopPropagation();
        submitVariationAction($(this), false);
    });

    // Intercept Quick Buy ("Mua ngay") on variable cards with Quick Swatches
    $(document).on('click', '.lx_has_loop_swatches .lx-quick-buy-btn-loop', function (e) {
        e.preventDefault();
        e.stopPropagation();
        submitVariationAction($(this), true);
    });
})(jQuery);
