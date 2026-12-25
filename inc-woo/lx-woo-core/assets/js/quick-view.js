(function ($) {
    'use strict';

    if (typeof lxQuickViewData === 'undefined') {
        return;
    }

    var activeRequest = null;

    function escapeHtml(text) {
        return String(text || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function showFeedback($modalBody, type, message, includeCartLink) {
        var $box = $modalBody.find('.lx_qv_feedback');
        if (!$box.length) {
            return;
        }

        var html = '<span>' + escapeHtml(message) + '</span>';
        if (includeCartLink && lxQuickViewData.cartUrl) {
            html += ' <a href="' + escapeHtml(lxQuickViewData.cartUrl) + '" class="lx_qv_feedback_link">' + escapeHtml(lxQuickViewData.i18n.viewCart) + '</a>';
        }

        $box
            .removeClass('d-none is-error is-success')
            .addClass(type === 'error' ? 'is-error' : 'is-success')
            .html(html);
    }

    function hideFeedback($modalBody) {
        $modalBody.find('.lx_qv_feedback').addClass('d-none').removeClass('is-error is-success').empty();
    }

    function initModalContent($modalBody) {
        $(document.body).trigger('found_variation.lxQuantity');
        $(document.body).trigger('lx_global_services_init', [$modalBody]);

        var $varForms = $modalBody.find('.variations_form');
        if ($varForms.length && typeof $.fn.wc_variation_form === 'function') {
            $varForms.each(function () {
                var $form = $(this);
                $form.wc_variation_form();
                $form.trigger('check_variations');
            });
        }
    }

    function openModal($modal) {
        if (typeof $modal.modal === 'function') {
            $modal.modal('show');
            return;
        }
        $modal.addClass('show is-lx-open').attr('aria-hidden', 'false').css('display', 'flex');
        $('body').addClass('lx-qv-modal-open');
    }

    function closeModal($modal) {
        if (typeof $modal.modal === 'function') {
            $modal.modal('hide');
            return;
        }
        $modal.removeClass('show is-lx-open').attr('aria-hidden', 'true').css('display', 'none');
        $('body').removeClass('lx-qv-modal-open');
        $modal.trigger('hidden.bs.modal');
    }

    // Open Quick View modal
    $(document).on('click', '.lx_quick_view_btn', function (e) {
        e.preventDefault();
        e.stopPropagation();

        var $btn = $(this);
        var productId = parseInt($btn.data('product-id'), 10);
        if (!productId) {
            return;
        }

        var $modal = $('#lxQuickViewModal');
        var $modalBody = $('#lxQuickViewBody');
        if (!$modal.length || !$modalBody.length) {
            return;
        }

        if (activeRequest && activeRequest.readyState !== 4) {
            activeRequest.abort();
        }

        $modalBody.html(
            '<div class="lx_qv_loading">' +
                '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>' +
                '<span>' + escapeHtml(lxQuickViewData.i18n.loading) + '</span>' +
            '</div>'
        );
        openModal($modal);

        activeRequest = $.ajax({
            url: lxQuickViewData.ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'lx_quick_view_product',
                security: lxQuickViewData.nonce,
                product_id: productId
            },
            success: function (res) {
                if (res && res.success && res.data && res.data.html) {
                    $modalBody.html(res.data.html);
                    initModalContent($modalBody);
                } else {
                    var msg = (res && res.data && res.data.message) ? res.data.message : lxQuickViewData.i18n.loadError;
                    $modalBody.html('<div class="lx_qv_error">' + escapeHtml(msg) + '</div>');
                }
            },
            error: function (xhr, status) {
                if (status === 'abort') {
                    return;
                }
                $modalBody.html('<div class="lx_qv_error">' + escapeHtml(lxQuickViewData.i18n.loadError) + '</div>');
            }
        });
    });

    // Fallback close handlers when Bootstrap modal JS is not loaded
    $(document).on('click', '#lxQuickViewModal .lx_qv_close, #lxQuickViewModal [data-dismiss="modal"]', function (e) {
        var $modal = $('#lxQuickViewModal');
        if (typeof $modal.modal !== 'function') {
            e.preventDefault();
            closeModal($modal);
        }
    });

    $(document).on('click', '#lxQuickViewModal', function (e) {
        var $modal = $(this);
        if (typeof $modal.modal !== 'function' && e.target === this) {
            closeModal($modal);
        }
    });

    $(document).on('keydown', function (e) {
        if (e.key === 'Escape') {
            var $modal = $('#lxQuickViewModal.is-lx-open');
            if ($modal.length) {
                closeModal($modal);
            }
        }
    });

    // Clean up body after modal closes
    $(document).on('hidden.bs.modal', '#lxQuickViewModal', function () {
        if (activeRequest && activeRequest.readyState !== 4) {
            activeRequest.abort();
        }
        $('#lxQuickViewBody').empty();
    });

    // Gallery thumbnail click
    $(document).on('click', '.lx_qv_modal .lx_qv_thumb_btn', function (e) {
        e.preventDefault();
        var $thumb = $(this);
        var fullSrc = $thumb.data('full-src');
        var alt = $thumb.data('alt') || '';
        var $col = $thumb.closest('.lx_qv_gallery_col');
        var $mainImg = $col.find('.lx_qv_main_img');

        if (fullSrc && $mainImg.length) {
            $mainImg.attr('src', fullSrc).attr('alt', alt);
        }

        $col.find('.lx_qv_thumb_btn').removeClass('is-active');
        $thumb.addClass('is-active');
    });

    // Sync variation image, price, SKU inside Quick View
    $(document).on('show_variation', '.lx_qv_modal .variations_form', function (e, variation) {
        var $grid = $(this).closest('.lx_qv_grid');
        hideFeedback($grid);

        if (variation && variation.image && variation.image.src) {
            $grid.find('.lx_qv_main_img')
                .attr('src', variation.image.src)
                .attr('alt', variation.image.alt || '');
        }

        if (variation && variation.price_html) {
            $grid.find('.lx_qv_price').html(variation.price_html);
        }

        var $stockBadge = $grid.find('.lx_qv_stock_badge');
        if ($stockBadge.length && typeof variation.is_in_stock !== 'undefined') {
            var varInStock = Boolean(variation.is_in_stock);
            $stockBadge
                .toggleClass('is-in-stock', varInStock)
                .toggleClass('is-out-stock', !varInStock)
                .text(varInStock ? ($stockBadge.data('in-stock-label') || 'Còn hàng') : ($stockBadge.data('out-stock-label') || 'Hết hàng'));
        }

        var $skuWrap = $grid.find('.lx_qv_sku');
        if ($skuWrap.length) {
            if (variation && variation.sku) {
                $skuWrap.removeClass('d-none').find('.lx_qv_sku_val').text(variation.sku);
            } else {
                var defSku = $skuWrap.data('default-sku') || '';
                if (defSku) {
                    $skuWrap.removeClass('d-none').find('.lx_qv_sku_val').text(defSku);
                } else {
                    $skuWrap.addClass('d-none');
                }
            }
        }
    });

    $(document).on('reset_data hide_variation', '.lx_qv_modal .variations_form', function () {
        var $grid = $(this).closest('.lx_qv_grid');
        var $mainImg = $grid.find('.lx_qv_main_img');
        if ($mainImg.length && $mainImg.data('default-src')) {
            $mainImg.attr('src', $mainImg.data('default-src')).attr('alt', $mainImg.data('default-alt') || '');
        }

        var $price = $grid.find('.lx_qv_price');
        if ($price.length && $price.data('default-price')) {
            $price.html($price.data('default-price'));
        }

        var $stockBadge = $grid.find('.lx_qv_stock_badge');
        if ($stockBadge.length && typeof $stockBadge.data('default-in-stock') !== 'undefined') {
            var defInStock = String($stockBadge.data('default-in-stock')) === '1';
            $stockBadge
                .toggleClass('is-in-stock', defInStock)
                .toggleClass('is-out-stock', !defInStock)
                .text(defInStock ? ($stockBadge.data('in-stock-label') || 'Còn hàng') : ($stockBadge.data('out-stock-label') || 'Hết hàng'));
        }

        var $skuWrap = $grid.find('.lx_qv_sku');
        if ($skuWrap.length) {
            var defSku = $skuWrap.data('default-sku') || '';
            if (defSku) {
                $skuWrap.removeClass('d-none').find('.lx_qv_sku_val').text(defSku);
            } else {
                $skuWrap.addClass('d-none');
            }
        }
    });

    // Quick Buy inside Quick View (Simple product)
    $(document).on('click', '.lx_qv_modal .lx_qv_buy_now_btn', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var $form = $btn.closest('form.cart');
        var productId = parseInt($btn.data('product-id'), 10);
        var qty = parseInt($form.find('input.qty').val(), 10) || 1;
        var checkoutUrl = lxQuickViewData.checkoutUrl;

        if (!productId || !checkoutUrl) {
            return;
        }

        if ($form.find('.lx_global_services_box').length) {
            if (typeof window.lxValidateGlobalServices === 'function' && !window.lxValidateGlobalServices($form)) {
                return;
            }
            if (!$form.find('input[name="add-to-cart"]').length) {
                $form.append('<input type="hidden" name="add-to-cart" value="' + escapeHtml(productId) + '" />');
            }
            if (!$form.find('input[name="lx_quick_buy"]').length) {
                $form.append('<input type="hidden" name="lx_quick_buy" value="1" />');
            }
            $form[0].submit();
            return;
        }

        var sep = checkoutUrl.indexOf('?') === -1 ? '?' : '&';
        window.location.href = checkoutUrl + sep + 'add-to-cart=' + encodeURIComponent(productId) + '&quantity=' + encodeURIComponent(qty) + '&lx_quick_buy=1';
    });

    // Quick Buy inside Quick View (Variable product native button)
    $(document).on('click', '.lx_qv_modal .variations_form .lx-quick-buy-btn', function (e) {
        var $btn = $(this);
        var $form = $btn.closest('form.variations_form');
        var $modalBody = $('#lxQuickViewBody');
        var variationId = parseInt($form.find('input[name="variation_id"]').val(), 10) || 0;

        if ($btn.hasClass('disabled') || $btn.hasClass('wc-variation-selection-needed') || variationId <= 0) {
            e.preventDefault();
            showFeedback($modalBody, 'error', lxQuickViewData.i18n.selectOption, false);
            return;
        }

        if (typeof window.lxValidateGlobalServices === 'function' && !window.lxValidateGlobalServices($form)) {
            e.preventDefault();
            return;
        }

        $form.data('lxQuickBuySubmit', true);
        if (!$form.find('input[name="lx_quick_buy"]').length) {
            $form.append('<input type="hidden" name="lx_quick_buy" value="1" />');
        }
        if (!$form.find('input[name="add-to-cart"]').length) {
            var prodId = $btn.val() || $form.data('product_id');
            if (prodId) {
                $form.append('<input type="hidden" name="add-to-cart" value="' + escapeHtml(prodId) + '" />');
            }
        }
    });

    // AJAX Add to Cart inside Quick View (Simple & Variable)
    $(document).on('submit', '.lx_qv_modal form.cart', function (e) {
        var $form = $(this);
        if ($form.data('lxQuickBuySubmit')) {
            $form.removeData('lxQuickBuySubmit');
            return true;
        }

        e.preventDefault();

        var $modalBody = $('#lxQuickViewBody');
        var $grid = $form.closest('.lx_qv_grid');
        var productId = parseInt($grid.data('product-id'), 10) || parseInt($form.find('button[name="add-to-cart"], input[name="add-to-cart"]').val(), 10) || 0;
        var quantity = parseInt($form.find('input.qty').val(), 10) || 1;
        var isVariable = $form.hasClass('variations_form');
        var variationId = isVariable ? (parseInt($form.find('input[name="variation_id"]').val(), 10) || 0) : 0;

        if (isVariable && variationId <= 0) {
            showFeedback($modalBody, 'error', lxQuickViewData.i18n.selectOption, false);
            return;
        }

        if (typeof window.lxValidateGlobalServices === 'function' && !window.lxValidateGlobalServices($form)) {
            return;
        }

        var $submitBtn = $form.find('button.single_add_to_cart_button:not(.lx-quick-buy-btn)').first();
        if ($submitBtn.hasClass('is-loading')) {
            return;
        }

        hideFeedback($modalBody);

        var payload = {
            action: 'lx_quick_view_add_to_cart',
            security: lxQuickViewData.nonce,
            product_id: productId,
            variation_id: variationId,
            quantity: quantity
        };

        var $srvBox = $form.find('.lx_global_services_box');
        if ($srvBox.length) {
            payload.lx_services_submitted = '1';
            $srvBox.find('.lx_srv_input:checked').each(function () {
                var inputName = $(this).attr('name');
                var inputVal = $(this).val();
                if (!inputName) {
                    return;
                }
                if (inputName.slice(-2) === '[]') {
                    if (!Array.isArray(payload[inputName])) {
                        payload[inputName] = [];
                    }
                    payload[inputName].push(inputVal);
                } else {
                    payload[inputName] = inputVal;
                }
            });
        }

        if (isVariable) {
            $form.find('.variations select').each(function () {
                var attrName = $(this).attr('name');
                if (attrName) {
                    payload[attrName] = $(this).val() || '';
                }
            });
        }

        var originalHtml = $submitBtn.html();
        $submitBtn.addClass('is-loading').prop('disabled', true).text(lxQuickViewData.i18n.adding);

        $.ajax({
            url: lxQuickViewData.ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: payload,
            success: function (res) {
                if (res && res.success && res.data) {
                    if (res.data.fragments) {
                        $(document.body).trigger('added_to_cart', [res.data.fragments, res.data.cart_hash, $submitBtn]);
                        $modalBody.find('a.added_to_cart').remove();
                        $submitBtn.removeClass('added');
                    }
                    showFeedback($modalBody, 'success', res.data.message || lxQuickViewData.i18n.added, true);
                } else {
                    var errMsg = (res && res.data && res.data.message) ? res.data.message : lxQuickViewData.i18n.addError;
                    showFeedback($modalBody, 'error', errMsg, false);
                }
            },
            error: function () {
                showFeedback($modalBody, 'error', lxQuickViewData.i18n.addError, false);
            },
            complete: function () {
                $submitBtn.removeClass('is-loading').prop('disabled', false).html(originalHtml);
            }
        });
    });
})(jQuery);
