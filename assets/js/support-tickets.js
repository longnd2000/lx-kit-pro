(function ($) {
    'use strict';

    if (typeof window.lxTicketConfig === 'undefined') {
        return;
    }

    var cfg = window.lxTicketConfig;
    var i18n = cfg.i18n || {};

    var state = {
        statusFilter: 'all',
        currentTicketId: 0,
        lastMsgCount: 0,
        lastStatus: '',
        chatPollTimer: null,
        isSubmitting: false
    };

    function escHtml(str) {
        if (str === null || str === undefined) {
            return '';
        }
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function statusMeta(status) {
        if (status === 'answered') {
            return { cls: 'is-answered', label: i18n.statusAnswered || 'Đã phản hồi' };
        }
        if (status === 'closed') {
            return { cls: 'is-closed', label: i18n.statusClosed || 'Đã đóng' };
        }
        return { cls: 'is-open', label: i18n.statusOpen || 'Chờ phản hồi' };
    }

    function switchView(viewId) {
        $('#lx_tickets_app .lx_tickets_view').removeClass('is-active');
        $('#' + viewId).addClass('is-active');
    }

    function showAlert($el, message, type) {
        if (!message) {
            $el.hide().removeClass('is-error is-success').text('');
            return;
        }
        $el.removeClass('is-error is-success')
            .addClass(type === 'success' ? 'is-success' : 'is-error')
            .text(message)
            .fadeIn(150);
    }

    function updateCounter($input, $counter, maxLen) {
        var val = $input.val() || '';
        var len = Array.from(val).length;
        $counter.text(len + '/' + maxLen);
        $counter.toggleClass('is-limit', len >= maxLen);
    }

    function syncHeaderUnreadBadge(unread) {
        var count = parseInt(unread, 10) || 0;
        var text = count > 99 ? '99+' : String(count);
        var $badges = $('.lx-account-ticket-badge');
        if ($badges.length) {
            $badges.text(text).toggleClass('has-unread', count > 0);
        }
    }

    function formatProductResult(item) {
        if (!item || !item.id) {
            return item && item.text ? item.text : '';
        }

        var $el = $(item.element);
        if (!$el.length) {
            return item.text || '';
        }

        var thumb = $el.attr('data-thumb') || '';
        var orderLabel = $el.attr('data-order-label') || '';
        var name = $el.attr('data-name') || item.text || '';

        var html = '<span class="lx_tk_s2_option">';
        if (thumb) {
            html += '<img class="lx_tk_s2_thumb" src="' + escHtml(thumb) + '" alt="" />';
        } else {
            html += '<span class="lx_tk_s2_icon"><i class="fa-regular fa-circle-question"></i></span>';
        }
        html += '<span class="lx_tk_s2_text">';
        html += '  <span class="lx_tk_s2_name">' + escHtml(name) + '</span>';
        if (orderLabel) {
            html += '  <span class="lx_tk_s2_order">' + escHtml(orderLabel) + '</span>';
        }
        html += '</span>';
        html += '</span>';

        return $(html);
    }

    function formatProductSelection(item) {
        if (!item || !item.id) {
            return item && item.text ? item.text : '';
        }
        var $el = $(item.element);
        if (!$el.length) {
            return item.text || '';
        }
        var name = $el.attr('data-name') || item.text || '';
        var orderLabel = $el.attr('data-order-label') || '';
        return orderLabel ? (name + ' — ' + orderLabel) : name;
    }

    function customGroupMatcher(params, data) {
        var term = $.trim(params.term || '').toLowerCase();
        if (term === '') {
            return data;
        }

        var groupText = (data.text || '').toLowerCase();

        // Optgroup: match either the group label (e.g. "Đơn #564") or individual child options
        if (data.children && data.children.length) {
            if (groupText.indexOf(term) > -1) {
                return data;
            }
            var filteredChildren = [];
            $.each(data.children, function (idx, child) {
                var childText = (child.text || '').toLowerCase();
                var $el = $(child.element);
                var orderLabel = ($el.attr('data-order-label') || '').toLowerCase();
                if (childText.indexOf(term) > -1 || orderLabel.indexOf(term) > -1) {
                    filteredChildren.push(child);
                }
            });
            if (filteredChildren.length) {
                var modified = $.extend({}, data, true);
                modified.children = filteredChildren;
                return modified;
            }
            return null;
        }

        var text = (data.text || '').toLowerCase();
        if (text.indexOf(term) > -1) {
            return data;
        }
        return null;
    }

    function initProductSelect2() {
        var $select = $('#lx_tk_product_select');
        if (!$select.length || $select.hasClass('select2-hidden-accessible')) {
            return;
        }

        var pluginFn = $.fn.selectWoo ? 'selectWoo' : ($.fn.select2 ? 'select2' : '');
        if (!pluginFn) {
            return;
        }

        $select[pluginFn]({
            width: '100%',
            dropdownCssClass: 'lx_tk_s2_dropdown',
            matcher: customGroupMatcher,
            templateResult: formatProductResult,
            templateSelection: formatProductSelection,
            language: {
                noResults: function () {
                    return i18n.noResults || 'Không tìm thấy sản phẩm phù hợp';
                },
                searching: function () {
                    return i18n.loading || 'Đang tìm...';
                }
            }
        });

        $select.on('select2:open', function () {
            var searchInput = document.querySelector('.lx_tk_s2_dropdown .select2-search__field');
            if (searchInput) {
                searchInput.setAttribute('placeholder', i18n.searchPlaceholder || 'Tìm theo tên sản phẩm hoặc mã đơn...');
            }
        });
    }

    function updatePurchasedPreview() {
        var $select = $('#lx_tk_product_select');
        var $opt = $select.find('option:selected');
        var productId = parseInt($opt.attr('data-product-id') || '0', 10);
        var thumb = $opt.attr('data-thumb') || '';
        var name = $opt.attr('data-name') || '';
        var orderLabel = $opt.attr('data-order-label') || '';
        var $preview = $('#lx_tk_selected_preview');

        if (productId > 0 && name) {
            $('#lx_tk_preview_img').attr('src', thumb).attr('alt', name);
            $('#lx_tk_preview_name').text(name);
            $('#lx_tk_preview_order').text(orderLabel);
            $preview.show();
        } else {
            $preview.hide();
        }
    }

    function loadTickets() {
        var $list = $('#lx_tk_list_container');
        $list.html('<div class="lx_tk_loading">' + escHtml(i18n.loading || 'Đang tải...') + '</div>');

        $.ajax({
            url: cfg.ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'lx_ticket_list',
                nonce: cfg.nonce,
                status: state.statusFilter
            },
            success: function (res) {
                if (!res || !res.success) {
                    $list.html('<div class="lx_tk_empty">' + escHtml((res && res.data && res.data.message) || i18n.loadError) + '</div>');
                    return;
                }

                if (res.data && typeof res.data.unread !== 'undefined') {
                    syncHeaderUnreadBadge(res.data.unread);
                }

                var tickets = (res.data && res.data.tickets) || [];
                if (!tickets.length) {
                    $list.html('<div class="lx_tk_empty"><i class="fa-regular fa-comments"></i><p>' + escHtml(i18n.emptyList || 'Chưa có ticket nào.') + '</p></div>');
                    return;
                }

                var html = '';
                $.each(tickets, function (idx, tk) {
                    var st = statusMeta(tk.status);
                    var unreadDot = tk.unread_user ? '<span class="lx_tk_unread_dot" title="Có phản hồi mới"></span>' : '';
                    var productBadge = '';

                    if (tk.product_id > 0 && tk.product_name) {
                        productBadge = '<span class="lx_tk_item_product"><i class="fa-solid fa-box"></i> ' + escHtml(tk.product_name) + ' (' + escHtml((i18n.orderPrefix || 'Đơn #') + tk.order_id) + ')</span>';
                    } else {
                        productBadge = '<span class="lx_tk_item_product is-general"><i class="fa-regular fa-circle-question"></i> ' + escHtml(i18n.generalSupport || 'Hỗ trợ chung') + '</span>';
                    }

                    html += '<button type="button" class="lx_tk_item' + (tk.unread_user ? ' is-unread' : '') + '" data-ticket-id="' + parseInt(tk.id, 10) + '">';
                    html += '  <div class="lx_tk_item_top">';
                    html += '    <span class="lx_tk_item_code">' + unreadDot + escHtml(tk.ticket_code) + '</span>';
                    html += '    <span class="lx_tk_badge ' + st.cls + '">' + escHtml(st.label) + '</span>';
                    html += '  </div>';
                    html += '  <div class="lx_tk_item_subject">' + escHtml(tk.subject) + '</div>';
                    if (tk.last_message) {
                        html += '  <div class="lx_tk_item_snippet">' + escHtml(tk.last_message) + '</div>';
                    }
                    html += '  <div class="lx_tk_item_foot">' + productBadge + '<span class="lx_tk_item_time">' + escHtml(tk.updated_at) + '</span></div>';
                    html += '</button>';
                });

                $list.html(html);
            },
            error: function () {
                $list.html('<div class="lx_tk_empty">' + escHtml(i18n.loadError || 'Không thể tải dữ liệu.') + '</div>');
            }
        });
    }

    function renderChatMessages(messages, onlyScrollIfIncreased) {
        var $box = $('#lx_tk_messages_box');
        if (!messages || !messages.length) {
            $box.html('<div class="lx_tk_empty">Chưa có tin nhắn.</div>');
            state.lastMsgCount = 0;
            return;
        }

        var prevCount = state.lastMsgCount;
        var html = '';
        $.each(messages, function (idx, msg) {
            var isShop = msg.sender_type === 'shop';
            var senderLabel = isShop ? (i18n.shopLabel || 'Chủ shop') : (i18n.customerLabel || 'Bạn');

            html += '<div class="lx_tk_bubble ' + (isShop ? 'is-shop' : 'is-customer') + '">';
            html += '  <div class="lx_tk_bubble_head">';
            html += '    <strong>' + escHtml(senderLabel) + '</strong>';
            html += '    <span>' + escHtml(msg.created_at) + '</span>';
            html += '  </div>';
            html += '  <div class="lx_tk_bubble_body">' + escHtml(msg.message) + '</div>';
            html += '</div>';
        });

        state.lastMsgCount = messages.length;
        $box.html(html);
        if (!onlyScrollIfIncreased || messages.length > prevCount) {
            $box.scrollTop($box[0].scrollHeight);
        }
    }

    function scheduleCustomerChatPoll() {
        clearTimeout(state.chatPollTimer);
        if (!state.currentTicketId || !$('#lx_tk_view_chat').hasClass('is-active')) {
            return;
        }
        state.chatPollTimer = setTimeout(function () {
            if (document.hidden || !state.currentTicketId || !$('#lx_tk_view_chat').hasClass('is-active')) {
                scheduleCustomerChatPoll();
                return;
            }
            openTicket(state.currentTicketId, { silent: true });
        }, 10000);
    }

    function openTicket(ticketId, opts) {
        opts = opts || {};
        state.currentTicketId = parseInt(ticketId, 10);
        if (!state.currentTicketId) {
            return;
        }

        if (!opts.silent) {
            state.lastMsgCount = 0;
            state.lastStatus = '';
            showAlert($('#lx_tk_reply_alert'), '');
            $('#lx_tk_messages_box').html('<div class="lx_tk_loading">' + escHtml(i18n.loading || 'Đang tải...') + '</div>');
            switchView('lx_tk_view_chat');
        }

        $.ajax({
            url: cfg.ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'lx_ticket_detail',
                nonce: cfg.nonce,
                ticket_id: state.currentTicketId
            },
            success: function (res) {
                if (!res || !res.success || !res.data || !res.data.ticket) {
                    if (!opts.silent) {
                        showAlert($('#lx_tk_reply_alert'), (res && res.data && res.data.message) || i18n.loadError, 'error');
                    }
                    return;
                }

                if (typeof res.data.unread !== 'undefined') {
                    syncHeaderUnreadBadge(res.data.unread);
                }

                var tk = res.data.ticket;
                var msgs = res.data.messages || [];

                if (opts.silent && msgs.length === state.lastMsgCount && tk.status === state.lastStatus) {
                    return;
                }

                state.lastStatus = tk.status;
                var st = statusMeta(tk.status);
                var metaHtml = '<div class="lx_tk_chat_meta_head">';
                metaHtml += '  <span class="lx_tk_item_code">' + escHtml(tk.ticket_code) + '</span>';
                metaHtml += '  <span class="lx_tk_badge ' + st.cls + '">' + escHtml(st.label) + '</span>';
                metaHtml += '</div>';
                metaHtml += '<h3>' + escHtml(tk.subject) + '</h3>';

                if (tk.product_id > 0 && tk.product_name) {
                    metaHtml += '<div class="lx_tk_chat_product">';
                    if (tk.product_thumb) {
                        metaHtml += '<img src="' + escHtml(tk.product_thumb) + '" alt="' + escHtml(tk.product_name) + '" />';
                    }
                    metaHtml += '<div><strong>' + escHtml(tk.product_name) + '</strong><span>' + escHtml((i18n.orderPrefix || 'Đơn #') + tk.order_id) + ' • ' + escHtml(tk.created_at) + '</span></div>';
                    metaHtml += '</div>';
                } else {
                    metaHtml += '<div class="lx_tk_chat_general">' + escHtml(i18n.generalSupport || 'Hỗ trợ chung') + ' • ' + escHtml(tk.created_at) + '</div>';
                }

                $('#lx_tk_chat_meta').html(metaHtml);
                renderChatMessages(msgs, Boolean(opts.silent));

                if (tk.status === 'closed') {
                    $('#lx_tk_reply_form').hide();
                    $('#lx_tk_btn_close_ticket').hide();
                    $('#lx_tk_closed_banner').text(i18n.closedNotice || 'Ticket đã được đóng.').show();
                } else {
                    $('#lx_tk_closed_banner').hide();
                    $('#lx_tk_reply_form').show();
                    $('#lx_tk_btn_close_ticket').show();
                }
            },
            error: function () {
                if (!opts.silent) {
                    showAlert($('#lx_tk_reply_alert'), i18n.loadError, 'error');
                }
            },
            complete: function () {
                scheduleCustomerChatPoll();
            }
        });
    }

    $(function () {
        var $app = $('#lx_tickets_app');
        if (!$app.length) {
            return;
        }

        loadTickets();

        // Filter buttons
        $('#lx_tk_filters').on('click', '.lx_tk_filter_btn', function () {
            var $btn = $(this);
            state.statusFilter = $btn.data('status') || 'all';
            $('#lx_tk_filters .lx_tk_filter_btn').removeClass('is-active');
            $btn.addClass('is-active');
            loadTickets();
        });

        // Refresh list
        $('#lx_tk_btn_refresh').on('click', function () {
            loadTickets();
        });

        // Open create view
        $('#lx_tk_btn_open_create').on('click', function () {
            showAlert($('#lx_tk_create_alert'), '');
            switchView('lx_tk_view_create');
            initProductSelect2();
            updatePurchasedPreview();
        });

        // Back to list
        $app.on('click', '.js-lx-tk-back', function () {
            clearTimeout(state.chatPollTimer);
            state.currentTicketId = 0;
            switchView('lx_tk_view_list');
            loadTickets();
        });

        // Purchased product change preview
        $('#lx_tk_product_select').on('change', updatePurchasedPreview);

        // Live character counters
        $('#lx_tk_message').on('input', function () {
            updateCounter($(this), $('#lx_tk_message_counter'), cfg.maxMessageLen);
        });
        $('#lx_tk_reply_input').on('input', function () {
            updateCounter($(this), $('#lx_tk_reply_counter'), cfg.maxMessageLen);
        });

        // Open ticket thread
        $('#lx_tk_list_container').on('click', '.lx_tk_item', function () {
            var id = $(this).data('ticket-id');
            openTicket(id);
        });

        // Refresh current chat
        $('#lx_tk_chat_refresh').on('click', function () {
            if (state.currentTicketId) {
                openTicket(state.currentTicketId);
            }
        });

        // Create ticket submit
        $('#lx_tk_create_form').on('submit', function (e) {
            e.preventDefault();
            if (state.isSubmitting) {
                return;
            }

            var $alert = $('#lx_tk_create_alert');
            var category = $('#lx_tk_category_group input[name="ticket_category"]:checked').val() || '';
            var message = $.trim($('#lx_tk_message').val() || '');
            var msgLen = Array.from(message).length;

            if (!category) {
                showAlert($alert, i18n.categoryRequired || 'Vui lòng chọn loại yêu cầu cần xử lý.', 'error');
                return;
            }
            if (msgLen < cfg.minMessageLen || msgLen > cfg.maxMessageLen) {
                showAlert($alert, i18n.messageRequired, 'error');
                return;
            }

            var $opt = $('#lx_tk_product_select option:selected');
            var orderId = parseInt($opt.attr('data-order-id') || '0', 10);
            var productId = parseInt($opt.attr('data-product-id') || '0', 10);

            state.isSubmitting = true;
            var $btn = $('#lx_tk_create_submit');
            $btn.prop('disabled', true).find('span').text(i18n.sending || 'Đang gửi...');
            showAlert($alert, '');

            $.ajax({
                url: cfg.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'lx_ticket_create',
                    nonce: cfg.nonce,
                    order_id: orderId,
                    product_id: productId,
                    category: category,
                    message: message
                },
                success: function (res) {
                    if (res && res.success && res.data && res.data.ticket_id) {
                        $('#lx_tk_category_group input[name="ticket_category"]').prop('checked', false);
                        $('#lx_tk_message').val('');
                        updateCounter($('#lx_tk_message'), $('#lx_tk_message_counter'), cfg.maxMessageLen);
                        openTicket(res.data.ticket_id);
                    } else {
                        showAlert($alert, (res && res.data && res.data.message) || i18n.loadError, 'error');
                    }
                },
                error: function (xhr) {
                    var errMsg = (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || i18n.loadError;
                    showAlert($alert, errMsg, 'error');
                },
                complete: function () {
                    state.isSubmitting = false;
                    $btn.prop('disabled', false).find('span').text(i18n.createBtn || 'Gửi yêu cầu');
                }
            });
        });

        // Reply submit
        $('#lx_tk_reply_form').on('submit', function (e) {
            e.preventDefault();
            if (state.isSubmitting || !state.currentTicketId) {
                return;
            }

            var $alert = $('#lx_tk_reply_alert');
            var $input = $('#lx_tk_reply_input');
            var message = $.trim($input.val() || '');
            var msgLen = Array.from(message).length;

            if (msgLen < cfg.minMessageLen || msgLen > cfg.maxMessageLen) {
                showAlert($alert, i18n.messageRequired, 'error');
                return;
            }

            state.isSubmitting = true;
            var $btn = $('#lx_tk_reply_submit');
            $btn.prop('disabled', true).find('span').text(i18n.sending || 'Đang gửi...');
            showAlert($alert, '');

            $.ajax({
                url: cfg.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'lx_ticket_reply',
                    nonce: cfg.nonce,
                    ticket_id: state.currentTicketId,
                    message: message
                },
                success: function (res) {
                    if (res && res.success) {
                        $input.val('');
                        updateCounter($input, $('#lx_tk_reply_counter'), cfg.maxMessageLen);
                        openTicket(state.currentTicketId);
                    } else {
                        showAlert($alert, (res && res.data && res.data.message) || i18n.loadError, 'error');
                    }
                },
                error: function (xhr) {
                    var errMsg = (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || i18n.loadError;
                    showAlert($alert, errMsg, 'error');
                },
                complete: function () {
                    state.isSubmitting = false;
                    $btn.prop('disabled', false).find('span').text(i18n.sendBtn || 'Gửi tin nhắn');
                }
            });
        });

        // Close ticket
        $('#lx_tk_btn_close_ticket').on('click', function () {
            if (!state.currentTicketId || state.isSubmitting) {
                return;
            }
            if (!window.confirm(i18n.confirmClose || 'Đóng ticket này?')) {
                return;
            }

            state.isSubmitting = true;
            $.ajax({
                url: cfg.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'lx_ticket_close',
                    nonce: cfg.nonce,
                    ticket_id: state.currentTicketId
                },
                success: function (res) {
                    if (res && res.success) {
                        openTicket(state.currentTicketId);
                    } else {
                        showAlert($('#lx_tk_reply_alert'), (res && res.data && res.data.message) || i18n.loadError, 'error');
                    }
                },
                error: function () {
                    showAlert($('#lx_tk_reply_alert'), i18n.loadError, 'error');
                },
                complete: function () {
                    state.isSubmitting = false;
                }
            });
        });
    });
})(jQuery);
