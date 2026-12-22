(function ($) {
    'use strict';

    if (typeof window.lxAdminTicketsConfig === 'undefined') {
        return;
    }

    var cfg = window.lxAdminTicketsConfig;
    var i18n = cfg.i18n || {};
    var initSnap = cfg.initialSnapshot || {};

    var state = {
        status: 'all',
        category: 'all',
        search: '',
        activeId: 0,
        searchTimer: null,
        isBusy: false,
        liveEnabled: true,
        soundEnabled: true,
        pollTimer: null,
        isCheckingLive: false,
        lastCheckedAtMs: Date.now(),
        lastMaxMsgId: Number(initSnap.maxMsgId) || 0,
        lastSignature: initSnap.signature || '',
        unreadCount: Number(initSnap.unreadCount) || 0,
        baseDocTitle: document.title || '',
        pinnedAlerts: [],
        detailSeq: 0,
        lastSentAtMs: 0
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

    function priorityMeta(priority, label) {
        if (priority === 'high') {
            return { cls: 'is-high', label: label || 'Ưu tiên cao' };
        }
        if (priority === 'low') {
            return { cls: 'is-low', label: label || 'Thấp' };
        }
        return { cls: 'is-normal', label: label || 'Bình thường' };
    }

    function showToast(message, type) {
        var $wrap = $('#lx_adm_tk_toast_wrap');
        if (!$wrap.length || !message) {
            return;
        }
        var cls = type === 'success' ? 'is-success' : (type === 'info' ? 'is-info' : '');
        var $toast = $('<div class="lx-adm-tk-toast ' + cls + '"></div>').text(message);
        $wrap.append($toast);
        setTimeout(function () {
            $toast.fadeOut(200, function () {
                $(this).remove();
            });
        }, 3000);
    }

    function renderPinnedAlerts() {
        var $box = $('#lx_adm_tk_pinned_alert');
        var $list = $('#lx_adm_tk_pinned_list');
        var $head = $('#lx_adm_tk_pinned_heading');
        if (!$box.length) {
            return;
        }

        if (!state.pinnedAlerts.length) {
            $box.removeClass('is-visible');
            $list.empty();
            return;
        }

        $head.text('Có ' + state.pinnedAlerts.length + ' ticket / tin nhắn mới từ khách hàng chưa xem');
        var html = '';
        $.each(state.pinnedAlerts, function (idx, item) {
            html += '<div class="lx-adm-tk-pinned-row">';
            html += '  <div class="lx-adm-tk-pinned-info">';
            html += '    <strong>' + escHtml(item.ticket_code) + '</strong>';
            html += '    <span>' + escHtml(item.customer_name) + ' • ' + escHtml(item.subject) + ':</span>';
            html += '    <span class="lx-adm-tk-pinned-snippet">"' + escHtml(item.snippet) + '"</span>';
            html += '  </div>';
            html += '  <button type="button" class="lx-adm-tk-pinned-open" data-ticket-id="' + parseInt(item.ticket_id, 10) + '">Xem ngay</button>';
            html += '</div>';
        });

        $list.html(html);
        $box.addClass('is-visible');
    }

    function pushPinnedAlerts(incoming) {
        if (!Array.isArray(incoming) || !incoming.length) {
            return;
        }
        $.each(incoming, function (idx, item) {
            if (!item || !item.ticket_id) {
                return;
            }
            var tid = parseInt(item.ticket_id, 10);
            state.pinnedAlerts = $.grep(state.pinnedAlerts, function (existing) {
                return parseInt(existing.ticket_id, 10) !== tid;
            });
            state.pinnedAlerts.unshift(item);
        });
        if (state.pinnedAlerts.length > 8) {
            state.pinnedAlerts = state.pinnedAlerts.slice(0, 8);
        }
        renderPinnedAlerts();
    }

    function removePinnedAlert(ticketId) {
        var tid = parseInt(ticketId, 10);
        if (!tid || !state.pinnedAlerts.length) {
            return;
        }
        state.pinnedAlerts = $.grep(state.pinnedAlerts, function (item) {
            return parseInt(item.ticket_id, 10) !== tid;
        });
        renderPinnedAlerts();
    }

    function playNewTicketChime() {
        if (!state.soundEnabled) {
            return;
        }
        try {
            var AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) {
                return;
            }
            var ctx = new AudioCtx();
            var now = ctx.currentTime;
            var notes = [659.25, 880];
            $.each(notes, function (idx, freq) {
                var osc = ctx.createOscillator();
                var gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freq, now + idx * 0.11);
                gain.gain.setValueAtTime(0.08, now + idx * 0.11);
                gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.11 + 0.18);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(now + idx * 0.11);
                osc.stop(now + idx * 0.11 + 0.19);
            });
        } catch (err) {
            // Ignore autoplay restriction
        }
    }

    function updateDocTitleUnread(count) {
        if (!state.baseDocTitle) {
            return;
        }
        if (count > 0 && document.hidden) {
            document.title = '(' + count + ' mới) ' + state.baseDocTitle;
        } else {
            document.title = state.baseDocTitle;
        }
    }

    function updateSidebarUnreadBadge(unreadCount) {
        var $menuLink = $('#adminmenu li.lx-menu-core-tickets > a .wp-menu-name');
        if (!$menuLink.length) {
            return;
        }
        var $badge = $menuLink.find('.lx-tickets-menu-badge');
        if (unreadCount > 0) {
            if ($badge.length) {
                $badge.find('.pending-count').text(unreadCount);
            } else {
                $menuLink.append(' <span class="awaiting-mod lx-tickets-menu-badge count-' + parseInt(unreadCount, 10) + '"><span class="pending-count">' + parseInt(unreadCount, 10) + '</span></span>');
            }
        } else if ($badge.length) {
            $badge.remove();
        }
    }

    function updateLiveUiState() {
        var $pill = $('#lx_adm_tk_live_toggle');
        var $lbl = $('#lx_adm_tk_live_label');
        if (state.liveEnabled) {
            $pill.addClass('is-on').attr('aria-pressed', 'true');
            $lbl.text(i18n.liveActive || 'Live 8s');
        } else {
            $pill.removeClass('is-on').attr('aria-pressed', 'false');
            $lbl.text(i18n.livePaused || 'Tạm dừng');
        }
        $('#lx_adm_tk_sound_toggle')
            .toggleClass('is-active', state.soundEnabled)
            .attr('aria-pressed', state.soundEnabled ? 'true' : 'false');
    }

    function loadAdminList(opts) {
        opts = opts || {};
        var $list = $('#lx_adm_tk_list');

        return $.ajax({
            url: cfg.ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'lx_admin_ticket_list',
                nonce: cfg.nonce,
                status: state.status,
                category: state.category,
                search: state.search
            },
            success: function (res) {
                if (!res || !res.success) {
                    $list.html('<div class="lx-adm-tk-empty">' + escHtml(i18n.loadError) + '</div>');
                    return;
                }

                var tickets = (res.data && res.data.tickets) || [];
                if (!tickets.length) {
                    $list.html('<div class="lx-adm-tk-empty">' + escHtml(i18n.emptyList) + '</div>');
                    return;
                }

                var html = '';
                $.each(tickets, function (idx, tk) {
                    var st = statusMeta(tk.status);
                    var pr = priorityMeta(tk.priority, tk.priority_label);
                    var activeCls = parseInt(tk.id, 10) === state.activeId ? ' is-active' : '';
                    var dot = tk.unread_admin ? '<span class="lx-adm-tk-dot"></span>' : '';
                    var prodText = tk.product_name ? tk.product_name : (i18n.generalSupport || 'Hỗ trợ chung');

                    html += '<div class="lx-adm-tk-item' + activeCls + '" data-ticket-id="' + parseInt(tk.id, 10) + '">';
                    html += '  <div class="lx-adm-tk-item-top">';
                    html += '    <span class="lx-adm-tk-code">' + escHtml(tk.ticket_code) + ' • ' + escHtml(tk.customer_name) + '</span>';
                    html += '    <span class="lx-adm-tk-badges">';
                    html += '      <span class="lx-adm-tk-prio ' + pr.cls + '">' + escHtml(pr.label) + '</span> ';
                    html += '      <span class="lx-adm-tk-badge ' + st.cls + '">' + escHtml(st.label) + '</span>';
                    html += '    </span>';
                    html += '  </div>';
                    html += '  <div class="lx-adm-tk-subject">' + dot + '<span>' + escHtml(tk.subject) + '</span></div>';
                    html += '  <div class="lx-adm-tk-submeta"><span>' + escHtml(prodText) + '</span><span>' + escHtml(tk.updated_at) + '</span></div>';
                    html += '</div>';
                });

                $list.html(html);
            },
            complete: function () {
                if (opts.onDone) {
                    opts.onDone();
                }
            }
        });
    }

    function buildMessagesHtml(msgs, customerName) {
        var html = '';
        $.each(msgs, function (idx, m) {
            var isShop = m.sender_type === 'shop';
            var who = isShop ? (i18n.shopLabel || 'Chủ shop') : customerName;
            html += '<div class="lx-adm-tk-msg ' + (isShop ? 'is-shop' : 'is-customer') + '">';
            html += '  <div class="lx-adm-tk-msg-head"><strong>' + escHtml(who) + '</strong><span>' + escHtml(m.created_at) + '</span></div>';
            html += '  <div class="lx-adm-tk-msg-body">' + escHtml(m.message) + '</div>';
            html += '</div>';
        });
        return html;
    }

    function openAdminTicket(ticketId, opts) {
        opts = opts || {};
        state.activeId = parseInt(ticketId, 10);
        if (!state.activeId) {
            return;
        }
        if (!opts.preserveDraft) {
            removePinnedAlert(state.activeId);
        }

        var reqSeq = ++state.detailSeq;

        $('.lx-adm-tk-item').removeClass('is-active');
        $('.lx-adm-tk-item[data-ticket-id="' + state.activeId + '"]').addClass('is-active');

        $.ajax({
            url: cfg.ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'lx_admin_ticket_detail',
                nonce: cfg.nonce,
                ticket_id: state.activeId
            },
            success: function (res) {
                if (reqSeq !== state.detailSeq) {
                    return;
                }
                if (!res || !res.success || !res.data || !res.data.ticket) {
                    return;
                }

                var tk = res.data.ticket;
                var msgs = res.data.messages || [];
                var st = statusMeta(tk.status);
                var pr = priorityMeta(tk.priority, tk.priority_label);

                // If silently refreshing an already-rendered ticket, only update messages without touching textarea
                if (opts.preserveDraft && $('#lx_adm_tk_messages').length) {
                    var $msgsBox = $('#lx_adm_tk_messages');
                    var oldCount = $msgsBox.children('.lx-adm-tk-msg').length;
                    $msgsBox.html(buildMessagesHtml(msgs, tk.customer_name));
                    if (msgs.length > oldCount) {
                        $msgsBox.scrollTop($msgsBox[0].scrollHeight);
                    }
                    loadAdminList();
                    return;
                }

                var html = '<div class="lx-adm-tk-detail-head">';
                html += '  <div>';
                html += '    <h2 class="lx-adm-tk-detail-title">' + escHtml(tk.ticket_code) + ' — ' + escHtml(tk.subject) + ' <span class="lx-adm-tk-prio ' + pr.cls + '">' + escHtml(pr.label) + '</span> <span class="lx-adm-tk-badge ' + st.cls + '">' + escHtml(st.label) + '</span></h2>';
                html += '    <div class="lx-adm-tk-detail-meta">';
                html += '      <span>Khách: <strong>' + escHtml(tk.customer_name) + '</strong> (' + escHtml(tk.customer_email) + ')</span>';
                if (tk.product_id > 0 && tk.product_name) {
                    html += '      <span>SP: ';
                    if (tk.product_edit_url) {
                        html += '<a href="' + escHtml(tk.product_edit_url) + '" target="_blank">' + escHtml(tk.product_name) + '</a>';
                    } else {
                        html += '<strong>' + escHtml(tk.product_name) + '</strong>';
                    }
                    if (tk.order_id > 0 && tk.order_edit_url) {
                        html += ' (<a href="' + escHtml(tk.order_edit_url) + '" target="_blank">Đơn #' + parseInt(tk.order_id, 10) + '</a>)';
                    }
                    html += '      </span>';
                } else {
                    html += '      <span>' + escHtml(i18n.generalSupport || 'Hỗ trợ chung') + '</span>';
                }
                html += '    </div>';
                html += '  </div>';
                html += '  <div>';
                if (tk.status === 'closed') {
                    html += '    <button type="button" class="button" id="lx_adm_tk_toggle_status" data-next="open">' + escHtml(i18n.reopenBtn || 'Mở lại ticket') + '</button>';
                } else {
                    html += '    <button type="button" class="button" id="lx_adm_tk_toggle_status" data-next="closed">' + escHtml(i18n.closeBtn || 'Đóng ticket') + '</button>';
                }
                html += '  </div>';
                html += '</div>';

                html += '<div class="lx-adm-tk-messages" id="lx_adm_tk_messages">';
                html += buildMessagesHtml(msgs, tk.customer_name);
                html += '</div>';

                html += '<form class="lx-adm-tk-reply-box" id="lx_adm_tk_reply_form">';
                html += '  <textarea id="lx_adm_tk_reply_text" rows="3" maxlength="' + parseInt(cfg.maxMessageLen, 10) + '" placeholder="Nhập phản hồi cho khách hàng (tối đa ' + parseInt(cfg.maxMessageLen, 10) + ' ký tự)..."></textarea>';
                html += '  <div class="lx-adm-tk-reply-foot">';
                html += '    <span class="lx-adm-tk-counter" id="lx_adm_tk_counter">0/' + parseInt(cfg.maxMessageLen, 10) + '</span>';
                html += '    <button type="submit" class="button button-primary" id="lx_adm_tk_send">Gửi phản hồi</button>';
                html += '  </div>';
                html += '</form>';

                $('#lx_adm_tk_main').html(html);
                var $msgs = $('#lx_adm_tk_messages');
                $msgs.scrollTop($msgs[0].scrollHeight);
                loadAdminList();
            }
        });
    }

    function scheduleNextPoll(delayMs) {
        clearTimeout(state.pollTimer);
        if (!state.liveEnabled) {
            return;
        }
        var baseDelay = Number(delayMs || cfg.liveCheckInterval || 8000);
        if (document.hidden) {
            baseDelay = Math.max(baseDelay, 20000);
        }
        state.pollTimer = setTimeout(function () {
            runLiveCheck(false);
        }, baseDelay);
    }

    function runLiveCheck(isManual) {
        if (state.isCheckingLive) {
            return;
        }
        state.isCheckingLive = true;
        var $refreshBtn = $('#lx_adm_tk_refresh');
        if (isManual) {
            $refreshBtn.addClass('is-spinning').prop('disabled', true);
        }

        $.post(cfg.ajaxUrl, {
            action: 'lx_admin_ticket_live_check',
            nonce: cfg.nonce,
            since_msg_id: state.lastMaxMsgId
        }).done(function (res) {
            state.lastCheckedAtMs = Date.now();
            if (!res || !res.success || !res.data) {
                return;
            }
            var d = res.data;
            var incoming = Array.isArray(d.incoming) ? d.incoming : [];
            var hasIncoming = incoming.length > 0;
            var sigChanged = Boolean(d.signature && state.lastSignature && d.signature !== state.lastSignature);

            if (d.maxMsgId && Number(d.maxMsgId) > state.lastMaxMsgId) {
                state.lastMaxMsgId = Number(d.maxMsgId);
            }
            if (d.signature) {
                state.lastSignature = d.signature;
            }
            if (typeof d.unreadCount === 'number') {
                state.unreadCount = d.unreadCount;
                updateSidebarUnreadBadge(state.unreadCount);
                updateDocTitleUnread(state.unreadCount);
            }

            if (hasIncoming) {
                playNewTicketChime();
                pushPinnedAlerts(incoming);
            }

            if (hasIncoming || sigChanged || isManual) {
                loadAdminList({
                    onDone: function () {
                        if (isManual && !hasIncoming) {
                            showToast(i18n.refreshed || 'Đã làm mới danh sách ticket.', 'success');
                        }
                    }
                });
                if (state.activeId && !state.isBusy && (Date.now() - state.lastSentAtMs > 1500)) {
                    openAdminTicket(state.activeId, { preserveDraft: true });
                }
            }
        }).fail(function () {
            if (isManual) {
                showToast(i18n.loadError || 'Không thể làm mới.', 'error');
            }
        }).always(function () {
            state.isCheckingLive = false;
            $refreshBtn.removeClass('is-spinning').prop('disabled', false);
            scheduleNextPoll();
        });
    }

    $(function () {
        if (!$('#lx_adm_tk_list').length) {
            return;
        }

        state.liveEnabled = window.localStorage.getItem('lx_tickets_live_enabled') !== '0';
        state.soundEnabled = window.localStorage.getItem('lx_tickets_sound_enabled') !== '0';
        updateLiveUiState();

        loadAdminList();
        scheduleNextPoll(state.liveEnabled ? (cfg.liveCheckInterval || 8000) : 0);

        $('#lx_adm_tk_refresh').on('click', function () {
            runLiveCheck(true);
        });

        $('#lx_adm_tk_live_toggle').on('click', function () {
            state.liveEnabled = !state.liveEnabled;
            window.localStorage.setItem('lx_tickets_live_enabled', state.liveEnabled ? '1' : '0');
            updateLiveUiState();
            if (state.liveEnabled) {
                runLiveCheck(false);
            } else {
                clearTimeout(state.pollTimer);
            }
        });

        $('#lx_adm_tk_sound_toggle').on('click', function () {
            state.soundEnabled = !state.soundEnabled;
            window.localStorage.setItem('lx_tickets_sound_enabled', state.soundEnabled ? '1' : '0');
            updateLiveUiState();
            if (state.soundEnabled) {
                playNewTicketChime();
            }
        });

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                updateDocTitleUnread(0);
                if (state.liveEnabled && (Date.now() - state.lastCheckedAtMs > 4000)) {
                    clearTimeout(state.pollTimer);
                    setTimeout(function () {
                        runLiveCheck(false);
                    }, 300);
                }
            }
        });

        $('#lx_adm_tk_tabs').on('click', '.lx-adm-tk-tab', function () {
            state.status = $(this).data('status') || 'all';
            $('#lx_adm_tk_tabs .lx-adm-tk-tab').removeClass('is-active');
            $(this).addClass('is-active');
            loadAdminList();
        });

        $('#lx_adm_tk_category').on('change', function () {
            state.category = $(this).val() || 'all';
            loadAdminList();
        });

        $('#lx_adm_tk_search').on('input', function () {
            var val = $.trim($(this).val() || '');
            clearTimeout(state.searchTimer);
            state.searchTimer = setTimeout(function () {
                state.search = val;
                loadAdminList();
            }, 250);
        });

        $('#lx_adm_tk_pinned_clear').on('click', function () {
            state.pinnedAlerts = [];
            renderPinnedAlerts();
        });

        $('#lx_adm_tk_pinned_list').on('click', '.lx-adm-tk-pinned-open', function () {
            var tid = $(this).data('ticket-id');
            openAdminTicket(tid);
        });

        $('#lx_adm_tk_list').on('click', '.lx-adm-tk-item', function () {
            openAdminTicket($(this).data('ticket-id'));
        });

        $('#lx_adm_tk_main').on('input', '#lx_adm_tk_reply_text', function () {
            var len = Array.from($(this).val() || '').length;
            $('#lx_adm_tk_counter').text(len + '/' + cfg.maxMessageLen);
        });

        $('#lx_adm_tk_main').on('submit', '#lx_adm_tk_reply_form', function (e) {
            e.preventDefault();
            if (state.isBusy || !state.activeId) {
                return;
            }
            var msg = $.trim($('#lx_adm_tk_reply_text').val() || '');
            var len = Array.from(msg).length;
            if (len < cfg.minMessageLen || len > cfg.maxMessageLen) {
                window.alert(i18n.messageInvalid || 'Nội dung không hợp lệ.');
                return;
            }

            state.isBusy = true;
            $('#lx_adm_tk_send').prop('disabled', true);

            $.ajax({
                url: cfg.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'lx_admin_ticket_reply',
                    nonce: cfg.nonce,
                    ticket_id: state.activeId,
                    message: msg
                },
                success: function (res) {
                    if (res && res.success) {
                        $('#lx_adm_tk_reply_text').val('');
                        $('#lx_adm_tk_counter').text('0/' + cfg.maxMessageLen);
                        state.lastSentAtMs = Date.now();
                        if (res.data && res.data.item && res.data.item.id) {
                            state.lastMaxMsgId = Math.max(state.lastMaxMsgId, Number(res.data.item.id));
                        }
                        openAdminTicket(state.activeId);
                    } else {
                        window.alert((res && res.data && res.data.message) || i18n.loadError);
                    }
                },
                complete: function () {
                    state.isBusy = false;
                    $('#lx_adm_tk_send').prop('disabled', false);
                }
            });
        });

        $('#lx_adm_tk_main').on('click', '#lx_adm_tk_toggle_status', function () {
            if (state.isBusy || !state.activeId) {
                return;
            }
            var nextStatus = $(this).data('next');
            state.isBusy = true;

            $.ajax({
                url: cfg.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'lx_admin_ticket_status',
                    nonce: cfg.nonce,
                    ticket_id: state.activeId,
                    status: nextStatus
                },
                success: function (res) {
                    if (res && res.success) {
                        openAdminTicket(state.activeId);
                    }
                },
                complete: function () {
                    state.isBusy = false;
                }
            });
        });
    });
})(jQuery);
