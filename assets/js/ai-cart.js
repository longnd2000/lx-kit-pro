(function ($) {
    'use strict';

    if (typeof window.lx_ai_cart_vars === 'undefined') {
        return;
    }

    var vars = window.lx_ai_cart_vars;
    var STORAGE_KEY = 'lx_ai_cart_session_v1';
    var HIDE_AUTO_KEY = 'lx_ai_cart_hide_auto_v1';

    function isAutoOpenHidden() {
        try {
            return !!(window.localStorage && window.localStorage.getItem(HIDE_AUTO_KEY) === '1');
        } catch (e) {
            return false;
        }
    }

    function setAutoOpenHidden(hidden) {
        try {
            if (!window.localStorage) {
                return;
            }
            if (hidden) {
                window.localStorage.setItem(HIDE_AUTO_KEY, '1');
            } else {
                window.localStorage.removeItem(HIDE_AUTO_KEY);
            }
        } catch (e) {
            // Ignore storage errors
        }
    }

    function loadSessionState() {
        try {
            var raw = window.sessionStorage ? window.sessionStorage.getItem(STORAGE_KEY) : null;
            if (!raw) {
                return null;
            }
            var parsed = JSON.parse(raw);
            return (parsed && typeof parsed === 'object') ? parsed : null;
        } catch (e) {
            return null;
        }
    }

    function saveSessionState(patch) {
        try {
            if (!window.sessionStorage) {
                return;
            }
            var current = loadSessionState() || {};
            $.extend(current, patch);
            window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify(current));
        } catch (e) {
            // Ignore storage quota errors
        }
    }

    function escapeHtml(str) {
        if (str === null || str === undefined) {
            return '';
        }
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function applyWcFragments(fragments, cartHash) {
        if (fragments && typeof fragments === 'object') {
            $.each(fragments, function (selector, html) {
                var $target = $(selector);
                if ($target.length) {
                    $target.replaceWith(html);
                }
            });
        }
        $(document.body).trigger('added_to_cart', [fragments || {}, cartHash || '']);
        $(document.body).trigger('wc_fragment_refresh');
    }

    function initAiCartBox($box) {
        if (!$box.length || $box.data('lxAiCartInit')) {
            return;
        }
        $box.data('lxAiCartInit', true);

        var $messages = $box.find('.lx_ai_cart_messages');
        var $form = $box.find('.lx_ai_cart_form');
        var $input = $box.find('.lx_ai_cart_input');
        var $voiceBtn = $box.find('.lx_voice_search_btn');
        var $submit = $box.find('.lx_ai_cart_submit');
        var $statusBar = $box.find('.lx_ai_cart_status_bar');

        var isLoading = false;
        var chatHistory = [];
        var isFloatingBox = $box.closest('#lxAiCartFloating').length > 0;

        function persistBoxState() {
            if (!isFloatingBox) {
                return;
            }
            var $clone = $messages.clone();
            $clone.find('.lx_ai_cart_typing').remove();
            saveSessionState({
                history: chatHistory,
                messagesHtml: $clone.html(),
                statusHtml: $statusBar.is(':visible') ? $statusBar.html() : '',
                statusError: $statusBar.hasClass('is-error')
            });
        }

        // Restore session state on page load
        if (isFloatingBox) {
            var saved = loadSessionState();
            if (saved) {
                if (Array.isArray(saved.history)) {
                    chatHistory = saved.history;
                }
                if (typeof saved.messagesHtml === 'string' && saved.messagesHtml !== '') {
                    $messages.html(saved.messagesHtml);
                    scrollToBottom();
                }
                if (typeof saved.statusHtml === 'string' && saved.statusHtml !== '') {
                    $statusBar
                        .removeClass('is-error is-success')
                        .addClass(saved.statusError ? 'is-error' : 'is-success')
                        .html(saved.statusHtml)
                        .show();
                }
            }
        }

        function scrollToBottom() {
            if ($messages.length && $messages[0]) {
                $messages.scrollTop($messages[0].scrollHeight);
            }
        }

        function pushHistory(role, content) {
            chatHistory.push({ role: role, content: content });
            if (chatHistory.length > 8) {
                chatHistory = chatHistory.slice(chatHistory.length - 8);
            }
        }

        function appendUserMessage(text) {
            var $msg = $('<div class="lx_ai_cart_msg lx_ai_cart_msg--user"><div class="lx_ai_cart_msg_bubble"></div></div>');
            $msg.find('.lx_ai_cart_msg_bubble').text(text);
            $messages.append($msg);
            scrollToBottom();
            pushHistory('user', text);
            persistBoxState();
        }

        function buildProductCardHtml(item) {
            var hasVars = Array.isArray(item.variations) && item.variations.length > 0;
            var initialVarId = hasVars ? item.variations[0].variation_id : 0;
            var qtyVal = parseInt(item.quantity, 10) || 1;

            var html = '<div class="lx_ai_cart_card" data-product-id="' + escapeHtml(item.id) + '" data-variation-id="' + escapeHtml(initialVarId) + '" data-qty="' + escapeHtml(qtyVal) + '">';
            html += '<a href="' + escapeHtml(item.permalink) + '" class="lx_ai_cart_card_thumb" target="_blank" rel="noopener">';
            html += '<img src="' + escapeHtml(item.image) + '" alt="' + escapeHtml(item.name) + '" loading="lazy">';
            html += '</a>';

            html += '<div class="lx_ai_cart_card_body">';
            html += '<a href="' + escapeHtml(item.permalink) + '" class="lx_ai_cart_card_name" target="_blank" rel="noopener">' + escapeHtml(item.name) + '</a>';
            html += '<div class="lx_ai_cart_card_price">' + escapeHtml(item.price_text) + '</div>';

            if (hasVars) {
                html += '<select class="lx_ai_cart_var_select" aria-label="Chọn phân loại">';
                for (var i = 0; i < item.variations.length; i++) {
                    var v = item.variations[i];
                    html += '<option value="' + escapeHtml(v.variation_id) + '" data-price="' + escapeHtml(v.price_text) + '">' + escapeHtml(v.label) + '</option>';
                }
                html += '</select>';
            }
            html += '</div>'; // .lx_ai_cart_card_body

            html += '<div class="lx_ai_cart_card_action">';
            if (item.can_add) {
                html += '<button type="button" class="lx_ai_cart_add_btn" title="' + escapeHtml(vars.i18n.add_btn) + '" aria-label="' + escapeHtml(vars.i18n.add_btn) + '">';
                html += '<i class="fa-solid fa-cart-plus"></i>';
                html += '</button>';
            } else {
                html += '<a href="' + escapeHtml(item.permalink) + '" class="lx_ai_cart_detail_btn" target="_blank" rel="noopener" title="' + escapeHtml(vars.i18n.view_detail) + '" aria-label="' + escapeHtml(vars.i18n.view_detail) + '">';
                html += '<i class="fa-solid fa-arrow-up-right-from-square"></i>';
                html += '</a>';
            }
            html += '</div>';

            html += '</div>'; // .lx_ai_cart_card
            return html;
        }

        function appendBotResponse(replyText, items) {
            var $wrap = $('<div class="lx_ai_cart_msg lx_ai_cart_msg--bot"></div>');
            var $bubble = $('<div class="lx_ai_cart_msg_bubble"></div>');
            $bubble.text(replyText);
            $wrap.append($bubble);

            if (Array.isArray(items) && items.length > 0) {
                var $list = $('<div class="lx_ai_cart_results"></div>');
                var addableCount = 0;
                for (var i = 0; i < items.length; i++) {
                    if (items[i].can_add) {
                        addableCount++;
                    }
                    $list.append(buildProductCardHtml(items[i]));
                }
                if (addableCount > 1) {
                    $list.append(
                        '<button type="button" class="lx_ai_cart_add_all_btn">' +
                        '<i class="fa-solid fa-cart-plus"></i> ' +
                        escapeHtml(vars.i18n.add_all_btn) + ' (' + addableCount + ')' +
                        '</button>'
                    );
                }
                $wrap.append($list);
            }

            $messages.append($wrap);
            scrollToBottom();
            pushHistory('bot', replyText);
            persistBoxState();
        }

        function showStatusBar(messageHtml, isError) {
            $statusBar
                .removeClass('is-error is-success')
                .addClass(isError ? 'is-error' : 'is-success')
                .html(messageHtml)
                .show();
            persistBoxState();
        }

        function sendSuggestQuery(text) {
            if (isLoading || !text) {
                return;
            }

            isLoading = true;
            if (isFloatingBox) {
                $('#lxAiCartFloating').addClass('is-thinking');
            }
            $input.prop('disabled', true);
            $voiceBtn.prop('disabled', true);
            $submit.prop('disabled', true);

            appendUserMessage(text);

            var $typing = $('<div class="lx_ai_cart_msg lx_ai_cart_msg--bot lx_ai_cart_typing"><div class="lx_ai_cart_msg_bubble"><span></span><span></span><span></span></div></div>');
            $messages.append($typing);
            scrollToBottom();

            $.ajax({
                url: vars.ajax_url,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'lx_ai_cart_suggest',
                    nonce: vars.nonce,
                    message: text,
                    history: JSON.stringify(chatHistory)
                },
                success: function (res) {
                    $typing.remove();
                    if (res && res.success && res.data) {
                        appendBotResponse(res.data.reply || '', res.data.items || []);
                    } else {
                        var errMsg = (res && res.data && res.data.message) ? res.data.message : vars.i18n.error_generic;
                        appendBotResponse(errMsg, []);
                    }
                },
                error: function () {
                    $typing.remove();
                    appendBotResponse(vars.i18n.error_generic, []);
                },
                complete: function () {
                    isLoading = false;
                    if (isFloatingBox) {
                        var $flt = $('#lxAiCartFloating').removeClass('is-thinking').addClass('is-excited');
                        setTimeout(function () {
                            $flt.removeClass('is-excited');
                        }, 900);
                    }
                    $input.prop('disabled', false).focus();
                    $voiceBtn.prop('disabled', false);
                    $submit.prop('disabled', false);
                }
            });
        }

        function addItemsToCart(itemsPayload, $triggerBtn) {
            if (!itemsPayload || !itemsPayload.length) {
                return;
            }

            var originalHtml = $triggerBtn.html();
            var isIconOnly = $triggerBtn.hasClass('lx_ai_cart_add_btn');
            $triggerBtn.prop('disabled', true).html(isIconOnly ? '<i class="fa-solid fa-spinner fa-spin"></i>' : escapeHtml(vars.i18n.adding_btn));

            $.ajax({
                url: vars.ajax_url,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'lx_ai_cart_add_items',
                    nonce: vars.nonce,
                    items: JSON.stringify(itemsPayload)
                },
                success: function (res) {
                    if (res && res.success && res.data) {
                        $triggerBtn.prop('disabled', false).addClass('is-added').html(isIconOnly ? '<i class="fa-solid fa-check"></i>' : '<i class="fa-solid fa-check"></i> ' + escapeHtml(vars.i18n.added_btn));
                        if (isFloatingBox) {
                            var $fltAdded = $('#lxAiCartFloating').addClass('is-excited');
                            setTimeout(function () {
                                $fltAdded.removeClass('is-excited');
                            }, 900);
                        }
                        applyWcFragments(res.data.fragments, res.data.cart_hash);

                        var cartUrl = res.data.cart_url || vars.cart_url;
                        var checkoutUrl = res.data.checkout_url || vars.checkout_url;
                        var showCartLink = cartUrl && cartUrl !== checkoutUrl;
                        var barHtml = '<span class="lx_ai_cart_status_info"><i class="fa-solid fa-circle-check"></i><span>Đã thêm (<strong>' + escapeHtml(res.data.cart_count) + '</strong>)</span></span>' +
                            '<span class="lx_ai_cart_status_links">' +
                            (showCartLink ? '<a href="' + escapeHtml(cartUrl) + '" class="lx_ai_cart_pill_btn"><i class="fa-solid fa-bag-shopping"></i> ' + escapeHtml(vars.i18n.view_cart) + '</a>' : '') +
                            '<a href="' + escapeHtml(checkoutUrl) + '" class="lx_ai_cart_pill_btn is-primary"><i class="fa-solid fa-credit-card"></i> ' + escapeHtml(vars.i18n.checkout_now) + '</a>' +
                            '</span>';
                        showStatusBar(barHtml, false);
                    } else {
                        var errMsg = (res && res.data && res.data.message) ? res.data.message : vars.i18n.error_generic;
                        showStatusBar('<span>' + escapeHtml(errMsg) + '</span>', true);
                        $triggerBtn.prop('disabled', false).html(originalHtml);
                    }
                },
                error: function () {
                    showStatusBar('<span>' + escapeHtml(vars.i18n.error_generic) + '</span>', true);
                    $triggerBtn.prop('disabled', false).html(originalHtml);
                }
            });
        }

        // Auto-resize textarea height between 44px and 96px
        function syncInputHeight() {
            if (!$input.length || !$input[0]) {
                return;
            }
            var el = $input[0];
            el.style.height = '44px';
            if (el.value !== '') {
                var nextH = Math.min(Math.max(el.scrollHeight, 44), 96);
                el.style.height = nextH + 'px';
                el.style.overflowY = (el.scrollHeight > 96) ? 'auto' : 'hidden';
            } else {
                el.style.overflowY = 'hidden';
            }
        }

        $input.on('input', syncInputHeight);

        // Submit form
        $form.on('submit', function (e) {
            e.preventDefault();
            var val = $.trim($input.val());
            if (!val || isLoading) {
                return;
            }
            $input.val('');
            syncInputHeight();
            sendSuggestQuery(val);
        });

        // Enter to submit, Shift+Enter for newline
        $input.on('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                $form.trigger('submit');
            }
        });

        // Variation change
        $box.on('change', '.lx_ai_cart_var_select', function () {
            var $select = $(this);
            var $card = $select.closest('.lx_ai_cart_card');
            var varId = parseInt($select.val(), 10) || 0;
            var priceText = $select.find('option:selected').data('price');
            $card.attr('data-variation-id', varId);
            if (priceText) {
                $card.find('.lx_ai_cart_card_price').text(priceText);
            }
        });

        // Add single item
        $box.on('click', '.lx_ai_cart_add_btn', function () {
            var $btn = $(this);
            var $card = $btn.closest('.lx_ai_cart_card');
            var productId = parseInt($card.attr('data-product-id'), 10) || 0;
            var variationId = parseInt($card.attr('data-variation-id'), 10) || 0;
            var qty = parseInt($card.attr('data-qty'), 10) || 1;

            addItemsToCart([{
                product_id: productId,
                variation_id: variationId,
                quantity: qty
            }], $btn);
        });

        // Add all items in current result list
        $box.on('click', '.lx_ai_cart_add_all_btn', function () {
            var $btn = $(this);
            var $list = $btn.closest('.lx_ai_cart_results');
            var payload = [];

            $list.find('.lx_ai_cart_card').each(function () {
                var $card = $(this);
                if (!$card.find('.lx_ai_cart_add_btn').length) {
                    return;
                }
                payload.push({
                    product_id: parseInt($card.attr('data-product-id'), 10) || 0,
                    variation_id: parseInt($card.attr('data-variation-id'), 10) || 0,
                    quantity: parseInt($card.attr('data-qty'), 10) || 1
                });
            });

            addItemsToCart(payload, $btn);
        });
    }

    $(document).ready(function () {
        // Init all boxes (floating + inline shortcode)
        $('.lx_ai_cart_box').each(function () {
            initAiCartBox($(this));
        });

        // Floating spotlight modal toggle
        var $floating = $('#lxAiCartFloating');
        if ($floating.length) {
            var $fab = $floating.find('.lx_ai_cart_fab');
            var $backdrop = $floating.find('.lx_ai_cart_backdrop');
            var $drawer = $floating.find('.lx_ai_cart_drawer');
            var $close = $floating.find('.lx_ai_cart_close');
            var $dismissBtn = $floating.find('.lx_ai_cart_dismiss_btn');
            var $dontShowCb = $floating.find('.lx_ai_cart_dont_show_cb');

            function syncDontShowCheckbox() {
                if ($dontShowCb.length) {
                    $dontShowCb.prop('checked', isAutoOpenHidden());
                }
            }

            function setOpen(open, skipSave) {
                $floating.toggleClass('is-open', open);
                $('html, body').toggleClass('lx-ai-cart-spotlight-open', !!open);
                $fab.attr('aria-expanded', open ? 'true' : 'false');
                $drawer.attr('aria-hidden', open ? 'false' : 'true');
                if (open) {
                    syncDontShowCheckbox();
                    setTimeout(function () {
                        $drawer.find('.lx_ai_cart_input').trigger('focus');
                    }, 180);
                } else if ($dontShowCb.length) {
                    setAutoOpenHidden($dontShowCb.is(':checked'));
                }
                if (!skipSave) {
                    saveSessionState({ isOpen: !!open });
                }
            }

            syncDontShowCheckbox();

            var savedFloating = loadSessionState();
            var isSpotlightPage = parseInt(vars.is_spotlight_page, 10) === 1;
            var isCheckoutFlow = parseInt(vars.is_checkout_flow, 10) === 1;

            if (isCheckoutFlow) {
                setOpen(false, false);
            } else if (savedFloating && typeof savedFloating.isOpen === 'boolean') {
                if (savedFloating.isOpen) {
                    setOpen(true, true);
                } else if (isSpotlightPage && !isAutoOpenHidden()) {
                    // Nếu khách chưa tích "Không hiển thị lại", vào Trang chủ / Shop vẫn tự bật
                    setOpen(true, true);
                }
            } else if (isSpotlightPage && !isAutoOpenHidden()) {
                setTimeout(function () {
                    setOpen(true, true);
                }, 250);
            }

            $dontShowCb.on('change', function () {
                setAutoOpenHidden($(this).is(':checked'));
            });

            $fab.on('click', function (e) {
                e.preventDefault();
                setOpen(!$floating.hasClass('is-open'));
            });

            $close.on('click', function (e) {
                e.preventDefault();
                setOpen(false);
            });

            $floating.on('click', '.lx_ai_cart_mascot_avatar', function (e) {
                e.preventDefault();
                $floating.removeClass('is-excited');
                void $floating[0].offsetWidth;
                $floating.addClass('is-excited');
                setTimeout(function () {
                    $floating.removeClass('is-excited');
                }, 900);
                $drawer.find('.lx_ai_cart_input').trigger('focus');
            });

            $dismissBtn.on('click', function (e) {
                e.preventDefault();
                setOpen(false);
            });

            $backdrop.on('click', function (e) {
                e.preventDefault();
                setOpen(false);
            });

            $(document).on('keydown.lxAiCart', function (e) {
                if (e.key === 'Escape' && $floating.hasClass('is-open')) {
                    setOpen(false);
                }
            });
        }
    });
})(jQuery);
