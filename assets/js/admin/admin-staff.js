/* global jQuery, lxStaffConfig */
(function ($) {
    'use strict';

    var cfg = window.lxStaffConfig || {};
    var state = {
        search: '',
        filter: 'all',
        activeUserId: 0,
        activeLocked: false,
        logPage: 1,
        logSearch: '',
        logStaffId: 0,
        logType: ''
    };
    var searchTimer = null;
    var logSearchTimer = null;

    function esc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function showToast(msg, type) {
        var $wrap = $('#lx-stf-toast-wrap');
        if (!$wrap.length) {
            return;
        }
        var $t = $('<div class="lx-stf-toast ' + (type === 'error' ? 'is-error' : 'is-success') + '"></div>').text(msg);
        $wrap.append($t);
        setTimeout(function () {
            $t.fadeOut(220, function () { $(this).remove(); });
        }, 3000);
    }

    function updateKpis(kpis) {
        if (!kpis) {
            return;
        }
        $('#lx-stf-kpi-total').text(kpis.totalStaff || 0);
        $('#lx-stf-kpi-accepting').text(kpis.acceptingStaff || 0);
        $('#lx-stf-kpi-custs').text(kpis.assignedCustomers || 0);
        $('#lx-stf-kpi-logs').text(kpis.totalCareLogs || 0);
        $('#lx-stf-kpi-unassigned').text(kpis.unassignedCustomers || 0);
        $('#lx-stf-unassigned-badge').text(kpis.unassignedCustomers || 0);
    }

    function syncLogStaffSelect(items) {
        var $sel = $('#lx-log-staff');
        if (!$sel.length || !Array.isArray(items)) {
            return;
        }
        var cur = String($sel.val() || '0');
        var html = '<option value="0">Tất cả nhân viên</option>';
        items.forEach(function (it) {
            html += '<option value="' + it.id + '"' + (String(it.id) === cur ? ' selected' : '') + '>' + esc(it.fullName) + '</option>';
        });
        $sel.html(html);
    }

    function renderStaffRows(items) {
        var $tbody = $('#lx-stf-tbody');
        if (!Array.isArray(items) || !items.length) {
            $tbody.html('<tr><td colspan="7" class="lx-stf-empty">' + esc(cfg.i18n.empty) + '</td></tr>');
            return;
        }

        var html = '';
        items.forEach(function (item) {
            html += '<tr' + (item.isLocked ? ' class="is-locked-row"' : '') + '>';
            html += '<td><div class="lx-stf-user-cell">';
            html += '<img class="lx-stf-avatar" src="' + esc(item.avatar) + '" alt="" loading="lazy">';
            html += '<div>';
            html += '<button type="button" class="lx-stf-name-btn lx-stf-open-detail" data-user-id="' + item.id + '">' + esc(item.fullName) + '</button>';
            if (item.isLocked) {
                html += ' <span class="lx-stf-badge is-locked">Đang khóa</span>';
            }
            html += '<div class="lx-stf-sub">#' + item.id + ' · @' + esc(item.username) + ' · ' + esc(item.title) + '</div>';
            html += '</div></div></td>';

            html += '<td>';
            if (item.phone) {
                html += '<div><strong>' + esc(item.phone) + '</strong></div>';
            }
            html += '<div class="lx-stf-sub">' + esc(item.email) + '</div>';
            html += '</td>';

            html += '<td class="lx-stf-num"><a href="' + esc(cfg.customersUrl) + '">' + item.customersCount + ' khách</a></td>';

            html += '<td class="lx-stf-num">';
            html += '<div><strong>' + item.openOrders + '</strong> đơn đang xử lý</div>';
            html += '<div class="lx-stf-sub">' + item.handledOrders + ' đơn đã xử lý · ' + item.careLogsCount + ' lượt chăm sóc</div>';
            html += '</td>';

            html += '<td>';
            html += '<button type="button" class="lx-stf-toggle-accept ' + (item.accepting ? 'is-on' : 'is-off') + '" data-user-id="' + item.id + '" data-accept="' + (item.accepting ? '0' : '1') + '">';
            html += item.accepting ? 'Đang nhận khách' : 'Tạm dừng';
            html += '</button>';
            html += '</td>';

            html += '<td class="lx-stf-num"><div><strong>' + esc(item.regDate) + '</strong></div><div class="lx-stf-sub">' + esc(item.regTime) + '</div></td>';

            html += '<td class="col-actions"><div class="lx-stf-act-row">';
            html += '<button type="button" class="lx-stf-act-btn is-primary lx-stf-open-detail" data-user-id="' + item.id + '"><span class="dashicons dashicons-visibility"></span><span>Chi tiết</span></button>';
            html += '<button type="button" class="lx-stf-act-btn is-danger lx-stf-row-del" data-user-id="' + item.id + '" title="Xóa nhân viên"><span class="dashicons dashicons-trash"></span></button>';
            html += '</div></td>';

            html += '</tr>';
        });

        $tbody.html(html);
        syncLogStaffSelect(items);
    }

    function fetchStaff() {
        $.post(cfg.ajaxUrl, {
            action: 'lx_staff_list',
            security: cfg.nonce,
            search: state.search,
            filter: state.filter
        }).done(function (res) {
            if (res && res.success && res.data) {
                updateKpis(res.data.kpis);
                renderStaffRows(res.data.items);
            }
        });
    }

    function fetchCareLogs() {
        $.post(cfg.ajaxUrl, {
            action: 'lx_staff_care_logs',
            security: cfg.nonce,
            search: state.logSearch,
            staff_id: state.logStaffId,
            action_type: state.logType,
            paged: state.logPage
        }).done(function (res) {
            if (!res || !res.success || !res.data) {
                return;
            }
            var data = res.data;
            var items = Array.isArray(data.items) ? data.items : [];
            var $tbody = $('#lx-log-tbody');
            if (!items.length) {
                $tbody.html('<tr><td colspan="5" class="lx-stf-empty">' + esc(cfg.i18n.emptyLogs) + '</td></tr>');
                $('#lx-log-showing').text('0 bản ghi');
                $('#lx-log-pagination').empty();
                return;
            }

            var html = '';
            items.forEach(function (r) {
                html += '<tr>';
                html += '<td class="lx-stf-num">' + esc(r.time) + '</td>';
                html += '<td>' + (r.orderId ? '<a href="' + esc(r.orderUrl) + '" target="_blank"><strong>#' + r.orderId + '</strong></a>' : '—') + (r.customerName ? '<div class="lx-stf-sub">' + esc(r.customerName) + '</div>' : '') + '</td>';
                html += '<td><strong>' + esc(r.staffName) + '</strong></td>';
                html += '<td><span class="lx-stf-badge is-type-' + esc(r.actionType) + '">' + esc(r.actionLabel) + '</span></td>';
                html += '<td>' + esc(r.note) + '</td>';
                html += '</tr>';
            });
            $tbody.html(html);
            $('#lx-log-showing').text('Tổng ' + Number(data.total || 0).toLocaleString('vi-VN') + ' lượt ghi nhận');

            var $pag = $('#lx-log-pagination').empty();
            var tp = Number(data.totalPages || 1);
            var cp = Number(data.paged || 1);
            if (tp > 1) {
                for (var p = Math.max(1, cp - 2); p <= Math.min(tp, cp + 2); p++) {
                    $pag.append('<button type="button" class="lx-stf-page-btn' + (p === cp ? ' is-active' : '') + '" data-page="' + p + '">' + p + '</button>');
                }
            }
        });
    }

    function openDrawer(userId) {
        state.activeUserId = userId;
        $('#lx-stf-drawer-backdrop').addClass('is-open');
        $('#lx-stf-drawer').addClass('is-open').attr('aria-hidden', 'false');

        $.post(cfg.ajaxUrl, {
            action: 'lx_staff_detail',
            security: cfg.nonce,
            user_id: userId
        }).done(function (res) {
            if (!res || !res.success || !res.data) {
                showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                closeDrawer();
                return;
            }
            var s = res.data.staff || {};
            state.activeLocked = !!s.isLocked;
            $('#lx-stf-dr-avatar').attr('src', s.avatar || '');
            $('#lx-stf-dr-name').text(s.fullName || '');
            $('#lx-stf-dr-sub').text('#' + s.id + ' · @' + (s.username || '') + ' · ' + (s.title || 'Nhân viên CSKH'));

            $('#lx-stf-dr-id').val(s.id);
            $('#lx-stf-dr-fullname').val(s.fullName || '');
            $('#lx-stf-dr-phone').val(s.phone || '');
            $('#lx-stf-dr-email').val(s.email || '');
            $('#lx-stf-dr-title').val(s.title || '');
            $('#lx-stf-dr-accepting').prop('checked', !!s.accepting);
            $('#lx-stf-dr-password').val('');
            $('#lx-stf-dr-note').val(s.adminNote || '');
            $('#lx-stf-dr-lock').text(s.isLocked ? 'Mở khóa tài khoản' : 'Tạm khóa tài khoản');

            var custs = Array.isArray(res.data.customers) ? res.data.customers : [];
            var cHtml = custs.length ? '' : '<div class="lx-stf-sub">Chưa phụ trách khách hàng nào.</div>';
            custs.forEach(function (c) {
                cHtml += '<div class="lx-stf-dr-item"><strong>#' + c.id + ' ' + esc(c.name) + '</strong><div class="lx-stf-sub">' + esc(c.phone || '') + (c.phone && c.email ? ' · ' : '') + esc(c.email || '') + '</div></div>';
            });
            $('#lx-stf-dr-customers-list').html(cHtml);

            var logs = Array.isArray(res.data.logs) ? res.data.logs : [];
            var lHtml = logs.length ? '' : '<div class="lx-stf-sub">Chưa có log xử lý đơn hàng nào.</div>';
            logs.forEach(function (l) {
                lHtml += '<div class="lx-stf-dr-item"><strong>Đơn #' + l.orderId + '</strong> · <span class="lx-stf-badge is-type-' + esc(l.actionType) + '">' + esc(l.actionLabel) + '</span><div style="margin-top:4px;">' + esc(l.note) + '</div><div class="lx-stf-sub">' + esc(l.time) + '</div></div>';
            });
            $('#lx-stf-dr-logs-list').html(lHtml);
        });
    }

    function closeDrawer() {
        $('#lx-stf-drawer-backdrop').removeClass('is-open');
        $('#lx-stf-drawer').removeClass('is-open').attr('aria-hidden', 'true');
        state.activeUserId = 0;
    }

    $(function () {
        var $app = $('#lx-staff-app');
        if (!$app.length) {
            return;
        }

        try {
            var initial = JSON.parse($app.attr('data-initial') || '{}');
            updateKpis(initial.kpis);
            renderStaffRows(initial.items || []);
        } catch (err) {
            fetchStaff();
        }

        // Main tabs
        $(document).on('click', '.lx-stf-tab', function () {
            var tab = $(this).data('tab');
            $('.lx-stf-tab').removeClass('is-active');
            $(this).addClass('is-active');
            $('.lx-stf-panel').hide();
            $('.lx-stf-panel[data-panel="' + tab + '"]').show();
            if (tab === 'logs') {
                fetchCareLogs();
            }
        });

        // Search & filter staff
        $('#lx-stf-search').on('input', function () {
            var v = $(this).val();
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                state.search = v;
                fetchStaff();
            }, 250);
        });

        $('#lx-stf-filter').on('change', function () {
            state.filter = $(this).val();
            fetchStaff();
        });

        $('#lx-stf-refresh').on('click', fetchStaff);

        // Toggle accepting
        $(document).on('click', '.lx-stf-toggle-accept', function () {
            var uid = $(this).data('user-id');
            var accept = $(this).data('accept');
            $.post(cfg.ajaxUrl, {
                action: 'lx_staff_toggle_accepting',
                security: cfg.nonce,
                user_id: uid,
                accepting: accept
            }).done(function (res) {
                if (res && res.success) {
                    showToast('Đã cập nhật trạng thái nhận phân công.', 'success');
                    fetchStaff();
                }
            });
        });

        // Save rules
        $('#lx-stf-rules-form').on('submit', function (e) {
            e.preventDefault();
            $.post(cfg.ajaxUrl, {
                action: 'lx_staff_save_rules',
                security: cfg.nonce,
                enabled: $('#lx-rule-enabled').is(':checked') ? 1 : 0,
                mode: $('#lx-rule-mode').val(),
                assign_on_register: $('#lx-rule-on-reg').is(':checked') ? 1 : 0,
                assign_on_order: $('#lx-rule-on-order').is(':checked') ? 1 : 0
            }).done(function (res) {
                if (res && res.success) {
                    showToast(cfg.i18n.rulesSaved, 'success');
                } else {
                    showToast(cfg.i18n.errorGeneric, 'error');
                }
            });
        });

        // Batch auto-assign
        $('#lx-stf-batch-assign-btn').on('click', function () {
            var $btn = $(this).prop('disabled', true);
            $.post(cfg.ajaxUrl, {
                action: 'lx_staff_batch_auto_assign',
                security: cfg.nonce
            }).done(function (res) {
                if (res && res.success) {
                    showToast('Đã phân công tự động ' + (res.data.assigned || 0) + ' khách hàng.', 'success');
                    fetchStaff();
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            }).always(function () {
                $btn.prop('disabled', false);
            });
        });

        // Add Staff Modal
        $(document).on('click', '#lx-stf-open-add', function () {
            $('#lx-stf-add-form')[0].reset();
            $('#lx-stf-add-accepting').prop('checked', true);
            $('#lx-stf-add-modal').addClass('is-open').attr('aria-hidden', 'false');
        });

        $('#lx-stf-add-close, #lx-stf-add-cancel').on('click', function () {
            $('#lx-stf-add-modal').removeClass('is-open').attr('aria-hidden', 'true');
        });

        $('#lx-stf-add-form').on('submit', function (e) {
            e.preventDefault();
            var $btn = $('#lx-stf-add-submit').prop('disabled', true);
            $.post(cfg.ajaxUrl, {
                action: 'lx_staff_save',
                security: cfg.nonce,
                user_id: 0,
                full_name: $('#lx-stf-add-fullname').val(),
                phone: $('#lx-stf-add-phone').val(),
                email: $('#lx-stf-add-email').val(),
                title: $('#lx-stf-add-title').val(),
                password: $('#lx-stf-add-password').val(),
                accepting: $('#lx-stf-add-accepting').is(':checked') ? 1 : 0
            }).done(function (res) {
                if (res && res.success) {
                    $('#lx-stf-add-modal').removeClass('is-open').attr('aria-hidden', 'true');
                    showToast(cfg.i18n.created, 'success');
                    fetchStaff();
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            }).always(function () {
                $btn.prop('disabled', false);
            });
        });

        // Drawer
        $(document).on('click', '.lx-stf-open-detail', function () {
            openDrawer(parseInt($(this).data('user-id'), 10));
        });

        $('#lx-stf-dr-close, #lx-stf-drawer-backdrop').on('click', closeDrawer);

        $(document).on('click', '.lx-stf-dr-tab', function () {
            var tab = $(this).data('tab');
            $('.lx-stf-dr-tab').removeClass('is-active');
            $(this).addClass('is-active');
            $('.lx-stf-dr-panel').hide();
            $('.lx-stf-dr-panel[data-panel="' + tab + '"]').show();
        });

        $('#lx-stf-dr-form').on('submit', function (e) {
            e.preventDefault();
            $.post(cfg.ajaxUrl, {
                action: 'lx_staff_save',
                security: cfg.nonce,
                user_id: $('#lx-stf-dr-id').val(),
                full_name: $('#lx-stf-dr-fullname').val(),
                phone: $('#lx-stf-dr-phone').val(),
                email: $('#lx-stf-dr-email').val(),
                title: $('#lx-stf-dr-title').val(),
                accepting: $('#lx-stf-dr-accepting').is(':checked') ? 1 : 0,
                password: $('#lx-stf-dr-password').val(),
                admin_note: $('#lx-stf-dr-note').val()
            }).done(function (res) {
                if (res && res.success) {
                    showToast(cfg.i18n.saved, 'success');
                    fetchStaff();
                    openDrawer(parseInt($('#lx-stf-dr-id').val(), 10));
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            });
        });

        $('#lx-stf-dr-lock').on('click', function () {
            if (!state.activeUserId) {
                return;
            }
            var lock = state.activeLocked ? 0 : 1;
            $.post(cfg.ajaxUrl, {
                action: 'lx_staff_toggle_lock',
                security: cfg.nonce,
                user_id: state.activeUserId,
                lock: lock
            }).done(function (res) {
                if (res && res.success) {
                    showToast(lock ? 'Đã tạm khóa nhân viên.' : 'Đã mở khóa nhân viên.', 'success');
                    fetchStaff();
                    openDrawer(state.activeUserId);
                }
            });
        });

        $(document).on('click', '.lx-stf-row-del, #lx-stf-dr-delete', function () {
            var uid = $(this).is('#lx-stf-dr-delete') ? state.activeUserId : parseInt($(this).data('user-id'), 10);
            if (!uid || !window.confirm(cfg.i18n.confirmDelete)) {
                return;
            }
            $.post(cfg.ajaxUrl, {
                action: 'lx_staff_delete',
                security: cfg.nonce,
                user_id: uid
            }).done(function (res) {
                if (res && res.success) {
                    if (state.activeUserId === uid) {
                        closeDrawer();
                    }
                    showToast(cfg.i18n.deleted, 'success');
                    fetchStaff();
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            });
        });

        // Care Logs tab controls
        $('#lx-log-search').on('input', function () {
            var v = $(this).val();
            clearTimeout(logSearchTimer);
            logSearchTimer = setTimeout(function () {
                state.logSearch = v;
                state.logPage = 1;
                fetchCareLogs();
            }, 250);
        });

        $('#lx-log-staff').on('change', function () {
            state.logStaffId = parseInt($(this).val(), 10) || 0;
            state.logPage = 1;
            fetchCareLogs();
        });

        $('#lx-log-type').on('change', function () {
            state.logType = $(this).val();
            state.logPage = 1;
            fetchCareLogs();
        });

        $('#lx-log-refresh').on('click', fetchCareLogs);

        $(document).on('click', '.lx-stf-page-btn', function () {
            state.logPage = parseInt($(this).data('page'), 10) || 1;
            fetchCareLogs();
        });
    });
})(jQuery);
