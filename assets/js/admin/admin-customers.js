/* global jQuery, lxCustomersConfig */
(function ($) {
    'use strict';

    var cfg = window.lxCustomersConfig || {};
    var state = {
        search: '',
        segment: 'all',
        source: 'all',
        staff_id: 'all',
        sort: 'newest',
        paged: 1,
        selectedIds: {},
        activeUserId: 0,
        activeLocked: false,
        loading: false
    };

    var searchTimer = null;

    function esc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function showToast(message, type) {
        var $wrap = $('#lx-cust-toast-wrap');
        if (!$wrap.length) {
            return;
        }
        var cls = type === 'error' ? 'is-error' : 'is-success';
        var $toast = $('<div class="lx-cust-toast ' + cls + '"></div>').text(message);
        $wrap.append($toast);
        setTimeout(function () {
            $toast.fadeOut(220, function () {
                $(this).remove();
            });
        }, 3000);
    }

    function getColspan() {
        return (cfg.hasWallet || cfg.hasTickets || cfg.hasAffiliate) ? 7 : 6;
    }

    function updateKpis(kpis) {
        if (!kpis) {
            return;
        }
        $('#lx-kpi-total').text(Number(kpis.totalCustomers || 0).toLocaleString('vi-VN'));
        $('#lx-kpi-new-month').text(Number(kpis.newThisMonth || 0).toLocaleString('vi-VN'));
        $('#lx-kpi-buyers').text(Number(kpis.buyersCount || 0).toLocaleString('vi-VN'));
        $('#lx-kpi-repeat').text(Number(kpis.repeatCount || 0).toLocaleString('vi-VN'));
        $('#lx-kpi-revenue').text(kpis.totalRevenueFmt || '0đ');
        if (kpis.totalWalletFmt) {
            $('#lx-kpi-wallet').text(kpis.totalWalletFmt);
        }
    }

    function syncSelectedBar() {
        var ids = Object.keys(state.selectedIds).filter(function (k) {
            return !!state.selectedIds[k];
        });
        $('#lx-cust-selected-num').text(ids.length);
        if (ids.length > 0) {
            $('#lx-cust-bulk-wrap').show();
        } else {
            $('#lx-cust-bulk-wrap').hide();
        }
        return ids;
    }

    function renderRows(listData) {
        var $tbody = $('#lx-cust-tbody');
        var items = (listData && Array.isArray(listData.items)) ? listData.items : [];
        var hasEco = !!(cfg.hasWallet || cfg.hasTickets || cfg.hasAffiliate);

        if (!items.length) {
            $tbody.html('<tr><td colspan="' + getColspan() + '" class="lx-cust-empty">' + esc(cfg.i18n.empty) + '</td></tr>');
            $('#lx-cust-showing').text('0 khách hàng');
            $('#lx-cust-pagination').empty();
            return;
        }

        var html = '';
        items.forEach(function (item) {
            var checked = state.selectedIds[item.id] ? ' checked' : '';
            var rowCls = item.isLocked ? ' class="is-locked-row"' : '';
            var srcCls = 'is-src-' + esc(item.sourceKey || 'website');
            var tierCls = 'is-' + esc(item.tierKey || 'no_orders');

            html += '<tr' + rowCls + ' data-user-id="' + item.id + '">';
            html += '<td class="col-cb"><input type="checkbox" class="lx-cust-row-cb" value="' + item.id + '"' + checked + '></td>';

            // Customer Identity
            html += '<td><div class="lx-cust-user-cell">';
            html += '<img class="lx-cust-avatar" src="' + esc(item.avatar) + '" alt="" loading="lazy">';
            html += '<div>';
            html += '<div class="lx-cust-name-row">';
            html += '<button type="button" class="lx-cust-name-btn lx-cust-open-detail" data-user-id="' + item.id + '">' + esc(item.fullName) + '</button>';
            html += '<span class="lx-cust-badge ' + tierCls + '">' + esc(item.tierLabel) + '</span>';
            if (item.isLocked) {
                html += '<span class="lx-cust-badge is-locked">Đang khóa</span>';
            }
            html += '</div>';
            html += '<div class="lx-cust-meta-row">';
            html += '<span>#' + item.id + '</span>';
            html += '<span>@' + esc(item.username) + '</span>';
            html += '<span class="lx-cust-badge ' + srcCls + '">' + esc(item.sourceLabel) + '</span>';
            if (item.assignedStaffName) {
                html += '<span class="lx-cust-badge is-staff">NV: ' + esc(item.assignedStaffName) + '</span>';
            } else {
                html += '<span class="lx-cust-badge is-unassigned">Chưa phân công</span>';
            }
            html += '</div>';
            if (item.hasAdminNote && item.adminNoteSnippet) {
                html += '<div class="lx-cust-note-chip" title="' + esc(item.adminNoteSnippet) + '">Ghi chú: ' + esc(item.adminNoteSnippet) + '</div>';
            }
            html += '</div></div></td>';

            // Contact & Address
            html += '<td><div class="lx-cust-contact-cell">';
            if (item.phone) {
                html += '<div class="lx-cust-phone-row">';
                html += '<a href="tel:' + esc(item.zaloPhone || item.phone) + '" class="lx-cust-phone-link">' + esc(item.phone) + '</a>';
                html += '<button type="button" class="lx-cust-micro-btn lx-cust-copy" data-copy="' + esc(item.phone) + '" title="Sao chép SĐT"><span class="dashicons dashicons-admin-page"></span></button>';
                if (item.zaloPhone && item.zaloPhone.length >= 9) {
                    html += '<a href="https://zalo.me/' + esc(item.zaloPhone) + '" target="_blank" rel="noopener noreferrer" class="lx-cust-zalo-btn">Zalo</a>';
                }
                html += '</div>';
            } else {
                html += '<span class="lx-cust-muted">Chưa có SĐT</span>';
            }
            html += '<a href="mailto:' + esc(item.email) + '" class="lx-cust-email-link">' + esc(item.email) + '</a>';
            if (item.address) {
                html += '<div class="lx-cust-addr-line">' + esc(item.address) + '</div>';
            }
            html += '</div></td>';

            // Orders & Spent
            html += '<td class="lx-cust-col-num"><div class="lx-cust-orders-cell">';
            html += '<div class="lx-cust-spent">' + esc(item.totalSpentFmt) + '</div>';
            if (item.ordersCount > 0) {
                html += '<a href="' + esc(item.ordersUrl) + '" class="lx-cust-orders-link">' + item.ordersCount + ' đơn hàng &rarr;</a>';
                if (item.lastOrderDate) {
                    html += '<span class="lx-cust-muted">Gần nhất: ' + esc(item.lastOrderDate) + '</span>';
                }
            } else {
                html += '<span class="lx-cust-muted">0 đơn hàng</span>';
            }
            html += '</div></td>';

            // Ecosystem (Wallet / Tickets / Affiliate)
            if (hasEco) {
                html += '<td><div class="lx-cust-eco-cell">';
                if (cfg.hasWallet) {
                    html += '<div class="lx-cust-eco-row"><span class="lx-cust-eco-tag is-wallet">Ví: ' + esc(item.walletBalanceFmt) + '</span></div>';
                }
                if (cfg.hasTickets) {
                    var tkCls = item.ticketsOpen > 0 ? 'is-ticket-alert' : '';
                    var tkText = item.ticketsTotal > 0 ? (item.ticketsTotal + ' ticket' + (item.ticketsOpen > 0 ? ' (' + item.ticketsOpen + ' mở)' : '')) : '0 ticket';
                    html += '<div class="lx-cust-eco-row"><span class="lx-cust-eco-tag ' + tkCls + '">' + esc(tkText) + '</span></div>';
                }
                if (cfg.hasAffiliate && item.affCode) {
                    html += '<div class="lx-cust-eco-row"><span class="lx-cust-eco-tag is-aff">AFF: ' + esc(item.affCode) + '</span></div>';
                }
                html += '</div></td>';
            }

            // Registered Date
            html += '<td class="lx-cust-col-num">';
            html += '<div><strong>' + esc(item.regDate) + '</strong> <span class="lx-cust-muted">' + esc(item.regTime) + '</span></div>';
            if (item.regRel) {
                html += '<div class="lx-cust-muted">' + esc(item.regRel) + '</div>';
            }
            html += '</td>';

            // Actions
            html += '<td class="col-actions"><div class="lx-cust-actions-cell">';
            html += '<button type="button" class="lx-cust-act-btn is-primary lx-cust-open-detail" data-user-id="' + item.id + '" title="Xem chi tiết & sửa nhanh"><span class="dashicons dashicons-visibility"></span><span>Chi tiết</span></button>';
            html += '<button type="button" class="lx-cust-act-btn lx-cust-more-toggle" title="Thao tác khác">&#8943;</button>';
            html += '<div class="lx-cust-more-menu">';
            html += '<a href="' + esc(item.ordersUrl) + '" class="lx-cust-more-item"><span class="dashicons dashicons-clipboard"></span> Xem đơn hàng</a>';
            html += '<button type="button" class="lx-cust-more-item lx-cust-row-reset" data-user-id="' + item.id + '"><span class="dashicons dashicons-email"></span> Gửi email đặt lại MK</button>';
            html += '<button type="button" class="lx-cust-more-item lx-cust-row-lock" data-user-id="' + item.id + '" data-lock="' + (item.isLocked ? '0' : '1') + '"><span class="dashicons dashicons-' + (item.isLocked ? 'unlock' : 'lock') + '"></span> ' + (item.isLocked ? 'Mở khóa tài khoản' : 'Tạm khóa tài khoản') + '</button>';
            html += '<button type="button" class="lx-cust-more-item is-danger lx-cust-row-delete" data-user-id="' + item.id + '"><span class="dashicons dashicons-trash"></span> Xóa khách hàng</button>';
            html += '</div>';
            html += '</div></td>';

            html += '</tr>';
        });

        $tbody.html(html);
        renderPagination(listData);
        syncHeaderCheckbox();
    }

    function renderPagination(listData) {
        var total = Number(listData.total || 0);
        var paged = Number(listData.paged || 1);
        var perPage = Number(listData.perPage || 20);
        var totalPages = Number(listData.totalPages || 1);

        var start = total === 0 ? 0 : ((paged - 1) * perPage + 1);
        var end = Math.min(total, paged * perPage);
        $('#lx-cust-showing').text('Hiển thị ' + start + '–' + end + ' / ' + total.toLocaleString('vi-VN') + ' khách hàng');

        var $pag = $('#lx-cust-pagination').empty();
        if (totalPages <= 1) {
            return;
        }

        $pag.append('<button type="button" class="lx-cust-page-btn" data-page="' + (paged - 1) + '"' + (paged <= 1 ? ' disabled' : '') + '>&lsaquo;</button>');

        var from = Math.max(1, paged - 2);
        var to = Math.min(totalPages, paged + 2);
        for (var p = from; p <= to; p++) {
            var act = p === paged ? ' is-active' : '';
            $pag.append('<button type="button" class="lx-cust-page-btn' + act + '" data-page="' + p + '">' + p + '</button>');
        }

        $pag.append('<button type="button" class="lx-cust-page-btn" data-page="' + (paged + 1) + '"' + (paged >= totalPages ? ' disabled' : '') + '>&rsaquo;</button>');
    }

    function syncHeaderCheckbox() {
        var $rows = $('.lx-cust-row-cb');
        var total = $rows.length;
        var checked = $rows.filter(':checked').length;
        $('#lx-cust-check-all').prop('checked', total > 0 && total === checked);
    }

    function fetchCustomers() {
        if (state.loading) {
            return;
        }
        state.loading = true;
        $('#lx-cust-refresh').addClass('is-spinning');

        $.post(cfg.ajaxUrl, {
            action: 'lx_customers_list',
            security: cfg.nonce,
            search: state.search,
            segment: state.segment,
            source: state.source,
            staff_id: state.staff_id,
            sort: state.sort,
            paged: state.paged
        }).done(function (res) {
            if (res && res.success && res.data) {
                updateKpis(res.data.kpis);
                renderRows(res.data.list);
            } else {
                showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
            }
        }).fail(function () {
            showToast(cfg.i18n.errorGeneric, 'error');
        }).always(function () {
            state.loading = false;
            $('#lx-cust-refresh').removeClass('is-spinning');
        });
    }

    function openDrawer(userId) {
        state.activeUserId = userId;
        $('#lx-cust-drawer-backdrop').addClass('is-open');
        $('#lx-cust-drawer').addClass('is-open').attr('aria-hidden', 'false');
        $('#lx-dr-loading').show();
        $('.lx-cust-dr-panel').hide();
        $('.lx-cust-dr-tab').removeClass('is-active').first().addClass('is-active');

        $.post(cfg.ajaxUrl, {
            action: 'lx_customers_detail',
            security: cfg.nonce,
            user_id: userId
        }).done(function (res) {
            $('#lx-dr-loading').hide();
            if (!res || !res.success || !res.data) {
                showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                closeDrawer();
                return;
            }
            populateDrawer(res.data);
        }).fail(function () {
            $('#lx-dr-loading').hide();
            showToast(cfg.i18n.errorGeneric, 'error');
            closeDrawer();
        });
    }

    function populateDrawer(data) {
        var c = data.customer || {};
        state.activeLocked = !!c.isLocked;

        $('#lx-dr-avatar').attr('src', c.avatar || '');
        $('#lx-dr-name').text(c.fullName || '');
        $('#lx-dr-sub').text('#' + c.id + ' · @' + (c.username || '') + ' · Tham gia ' + (c.registeredAt || ''));

        $('#lx-dr-stat-orders').text(c.ordersCount || 0);
        $('#lx-dr-stat-spent').text(c.totalSpentFmt || '0đ');
        $('#lx-dr-stat-status').text(c.isLocked ? 'Đang tạm khóa' : 'Đang hoạt động')
            .css('color', c.isLocked ? '#dc2626' : '#059669');

        $('#lx-dr-user-id').val(c.id);
        $('#lx-dr-fullname').val(c.fullName || '');
        $('#lx-dr-phone').val(c.phone || '');
        $('#lx-dr-email').val(c.email || '');
        $('#lx-dr-state').val(c.state || '');
        $('#lx-dr-city').val(c.city || '');
        $('#lx-dr-address1').val(c.address1 || '');
        $('#lx-dr-staff').val(String(c.assignedStaffId || 0));
        $('#lx-dr-password').val('');
        $('#lx-dr-note').val(c.adminNote || '');

        $('#lx-dr-lock-btn').text(c.isLocked ? 'Mở khóa tài khoản' : 'Tạm khóa tài khoản');

        // Orders tab
        var orders = Array.isArray(data.orders) ? data.orders : [];
        $('#lx-dr-orders-cnt').text(c.ordersCount || orders.length);
        $('#lx-dr-all-orders-link').attr('href', c.ordersUrl || cfg.ordersBase);
        var oHtml = '';
        if (!orders.length) {
            oHtml = '<div class="lx-cust-muted">Khách hàng chưa có đơn hàng nào.</div>';
        } else {
            orders.forEach(function (o) {
                oHtml += '<div class="lx-cust-order-row">';
                oHtml += '<div><strong><a href="' + esc(o.editUrl) + '" target="_blank">#' + esc(o.orderNumber) + '</a></strong>';
                oHtml += '<div class="lx-cust-order-meta">' + esc(o.date) + ' · ' + esc(o.statusLabel) + (o.payment ? ' · ' + esc(o.payment) : '') + '</div></div>';
                oHtml += '<strong>' + esc(o.total) + '</strong>';
                oHtml += '</div>';
            });
        }
        $('#lx-dr-orders-list').html(oHtml);

        // Ecosystem tab
        var $eco = $('#lx-dr-ecosystem-body');
        if ($eco.length) {
            var eHtml = '';
            if (data.wallet) {
                eHtml += '<div class="lx-cust-eco-section">';
                eHtml += '<h4><span>Ví điện tử</span><strong>' + esc(data.wallet.balanceFmt) + '</strong></h4>';
                if (data.wallet.txs && data.wallet.txs.length) {
                    data.wallet.txs.forEach(function (tx) {
                        eHtml += '<div class="lx-cust-order-row"><div><strong>#' + tx.id + ' (' + esc(tx.type) + ')</strong><div class="lx-cust-order-meta">' + esc(tx.date) + ' · ' + esc(tx.status) + '</div></div><strong>' + esc(tx.amountFmt) + '</strong></div>';
                    });
                } else {
                    eHtml += '<div class="lx-cust-muted">Chưa có giao dịch ví.</div>';
                }
                eHtml += '</div>';
            }
            if (cfg.hasTickets) {
                var tickets = Array.isArray(data.tickets) ? data.tickets : [];
                eHtml += '<div class="lx-cust-eco-section">';
                eHtml += '<h4><span>Ticket hỗ trợ</span><a href="' + esc(cfg.ticketsUrl) + '" class="button button-small">Mở Hộp thư Ticket</a></h4>';
                if (tickets.length) {
                    tickets.forEach(function (tk) {
                        eHtml += '<div class="lx-cust-order-row"><div><strong>' + esc(tk.code) + '</strong> — ' + esc(tk.subject) + '<div class="lx-cust-order-meta">' + esc(tk.updatedAt) + ' · ' + esc(tk.statusLabel) + '</div></div></div>';
                    });
                } else {
                    eHtml += '<div class="lx-cust-muted">Khách hàng chưa gửi ticket nào.</div>';
                }
                eHtml += '</div>';
            }
            if (data.affiliate) {
                eHtml += '<div class="lx-cust-eco-section">';
                eHtml += '<h4><span>Affiliate</span><span>Mã: <strong>' + esc(data.affiliate.code || 'Chưa tạo') + '</strong></span></h4>';
                eHtml += '<div class="lx-cust-order-meta">Hoa hồng hiện có: <strong>' + esc(data.affiliate.balanceFmt) + '</strong> · Doanh số giới thiệu: <strong>' + esc(data.affiliate.totalSalesFmt) + '</strong> (' + Number(data.affiliate.successfulOrders || 0) + ' đơn)</div>';
                eHtml += '</div>';
            }
            $eco.html(eHtml);
        }

        $('.lx-cust-dr-panel').removeClass('is-active').hide();
        $('.lx-cust-dr-panel[data-panel="profile"]').addClass('is-active').show();
    }

    function closeDrawer() {
        $('#lx-cust-drawer-backdrop').removeClass('is-open');
        $('#lx-cust-drawer').removeClass('is-open').attr('aria-hidden', 'true');
        state.activeUserId = 0;
    }

    function buildExportUrl(selectedOnly) {
        var params = {
            search: state.search,
            segment: state.segment,
            source: state.source,
            staff_id: state.staff_id,
            sort: state.sort
        };
        if (selectedOnly) {
            var ids = syncSelectedBar();
            if (ids.length) {
                params.ids = ids.join(',');
            }
        }
        var sep = cfg.exportBase.indexOf('?') === -1 ? '?' : '&';
        return cfg.exportBase + sep + $.param(params);
    }

    function populateProvincesDatalist() {
        var $dl = $('#lx-cust-provinces-datalist');
        if (!$dl.length || !Array.isArray(cfg.provinces)) {
            return;
        }
        var opts = '';
        cfg.provinces.forEach(function (name) {
            opts += '<option value="' + esc(name) + '"></option>';
        });
        $dl.html(opts);
    }

    $(function () {
        var $app = $('#lx-customers-app');
        if (!$app.length) {
            return;
        }

        populateProvincesDatalist();

        try {
            var initial = JSON.parse($app.attr('data-initial') || '{}');
            if (initial.kpis) {
                updateKpis(initial.kpis);
            }
            if (initial.list) {
                renderRows(initial.list);
            }
        } catch (err) {
            fetchCustomers();
        }

        // KPI click filter
        $(document).on('click', '.lx-cust-kpi-card[data-segment]', function () {
            var seg = $(this).data('segment');
            $('.lx-cust-kpi-card[data-segment]').removeClass('is-active');
            $(this).addClass('is-active');
            state.segment = seg;
            state.paged = 1;
            $('#lx-cust-segment').val(seg);
            fetchCustomers();
        });

        // Search input debounced
        $('#lx-cust-search').on('input', function () {
            var val = $(this).val();
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                state.search = val;
                state.paged = 1;
                fetchCustomers();
            }, 300);
        });

        $('#lx-cust-segment').on('change', function () {
            state.segment = $(this).val();
            state.paged = 1;
            $('.lx-cust-kpi-card[data-segment]').removeClass('is-active');
            $('.lx-cust-kpi-card[data-segment="' + state.segment + '"]').addClass('is-active');
            fetchCustomers();
        });

        $('#lx-cust-source').on('change', function () {
            state.source = $(this).val();
            state.paged = 1;
            fetchCustomers();
        });

        $('#lx-cust-staff-filter').on('change', function () {
            state.staff_id = $(this).val();
            state.paged = 1;
            fetchCustomers();
        });

        $('#lx-cust-bulk-action').on('change', function () {
            if ($(this).val() === 'assign_staff') {
                $('#lx-cust-bulk-staff').show();
            } else {
                $('#lx-cust-bulk-staff').hide();
            }
        });

        $('#lx-cust-sort').on('change', function () {
            state.sort = $(this).val();
            state.paged = 1;
            fetchCustomers();
        });

        $('#lx-cust-refresh').on('click', function () {
            fetchCustomers();
        });

        $('#lx-cust-export-csv').on('click', function (e) {
            e.preventDefault();
            window.location.href = buildExportUrl(false);
        });

        // Pagination
        $(document).on('click', '.lx-cust-page-btn', function () {
            if ($(this).prop('disabled')) {
                return;
            }
            var page = parseInt($(this).data('page'), 10);
            if (page > 0 && page !== state.paged) {
                state.paged = page;
                fetchCustomers();
            }
        });

        // Checkboxes
        $('#lx-cust-check-all').on('change', function () {
            var checked = $(this).is(':checked');
            $('.lx-cust-row-cb').each(function () {
                var id = $(this).val();
                $(this).prop('checked', checked);
                if (checked) {
                    state.selectedIds[id] = true;
                } else {
                    delete state.selectedIds[id];
                }
            });
            syncSelectedBar();
        });

        $(document).on('change', '.lx-cust-row-cb', function () {
            var id = $(this).val();
            if ($(this).is(':checked')) {
                state.selectedIds[id] = true;
            } else {
                delete state.selectedIds[id];
            }
            syncHeaderCheckbox();
            syncSelectedBar();
        });

        // Bulk actions
        $('#lx-cust-bulk-apply').on('click', function () {
            var action = $('#lx-cust-bulk-action').val();
            var ids = syncSelectedBar();
            if (!ids.length) {
                showToast(cfg.i18n.selectRowsFirst, 'error');
                return;
            }
            if (!action) {
                return;
            }
            if (action === 'export') {
                window.location.href = buildExportUrl(true);
                return;
            }
            if (action === 'delete' && !window.confirm(cfg.i18n.confirmBulkDel)) {
                return;
            }
            $.post(cfg.ajaxUrl, {
                action: 'lx_customers_bulk',
                security: cfg.nonce,
                bulk_action: action,
                staff_id: action === 'assign_staff' ? $('#lx-cust-bulk-staff').val() : 0,
                user_ids: ids
            }).done(function (res) {
                if (res && res.success) {
                    state.selectedIds = {};
                    syncSelectedBar();
                    showToast('Đã xử lý ' + (res.data.processed || 0) + ' khách hàng.', 'success');
                    fetchCustomers();
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            }).fail(function () {
                showToast(cfg.i18n.errorGeneric, 'error');
            });
        });

        // Copy text
        $(document).on('click', '.lx-cust-copy', function () {
            var text = String($(this).data('copy') || '');
            if (!text) {
                return;
            }
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(function () {
                    showToast(cfg.i18n.copied, 'success');
                });
            } else {
                var $tmp = $('<input>').val(text).appendTo('body').select();
                document.execCommand('copy');
                $tmp.remove();
                showToast(cfg.i18n.copied, 'success');
            }
        });

        // Row more menu toggle
        $(document).on('click', '.lx-cust-more-toggle', function (e) {
            e.stopPropagation();
            var $menu = $(this).siblings('.lx-cust-more-menu');
            $('.lx-cust-more-menu').not($menu).removeClass('is-open');
            $menu.toggleClass('is-open');
        });

        $(document).on('click', function () {
            $('.lx-cust-more-menu').removeClass('is-open');
        });

        // Row actions
        $(document).on('click', '.lx-cust-open-detail', function () {
            openDrawer(parseInt($(this).data('user-id'), 10));
        });

        $(document).on('click', '.lx-cust-row-reset', function () {
            var uid = parseInt($(this).data('user-id'), 10);
            if (!window.confirm(cfg.i18n.confirmReset)) {
                return;
            }
            $.post(cfg.ajaxUrl, {
                action: 'lx_customers_send_reset',
                security: cfg.nonce,
                user_id: uid
            }).done(function (res) {
                if (res && res.success) {
                    showToast(cfg.i18n.resetSent, 'success');
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            }).fail(function () {
                showToast(cfg.i18n.errorGeneric, 'error');
            });
        });

        $(document).on('click', '.lx-cust-row-lock', function () {
            var uid = parseInt($(this).data('user-id'), 10);
            var lock = parseInt($(this).data('lock'), 10) === 1 ? 1 : 0;
            $.post(cfg.ajaxUrl, {
                action: 'lx_customers_toggle_lock',
                security: cfg.nonce,
                user_id: uid,
                lock: lock
            }).done(function (res) {
                if (res && res.success) {
                    showToast(lock ? cfg.i18n.lockedMsg : cfg.i18n.unlockedMsg, 'success');
                    fetchCustomers();
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            }).fail(function () {
                showToast(cfg.i18n.errorGeneric, 'error');
            });
        });

        $(document).on('click', '.lx-cust-row-delete', function () {
            var uid = parseInt($(this).data('user-id'), 10);
            if (!window.confirm(cfg.i18n.confirmDelete)) {
                return;
            }
            $.post(cfg.ajaxUrl, {
                action: 'lx_customers_delete',
                security: cfg.nonce,
                user_id: uid
            }).done(function (res) {
                if (res && res.success) {
                    delete state.selectedIds[uid];
                    syncSelectedBar();
                    showToast(cfg.i18n.deleted, 'success');
                    fetchCustomers();
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            }).fail(function () {
                showToast(cfg.i18n.errorGeneric, 'error');
            });
        });

        // Drawer controls
        $('#lx-dr-close, #lx-cust-drawer-backdrop').on('click', closeDrawer);

        $(document).on('click', '.lx-cust-dr-tab', function () {
            var tab = $(this).data('tab');
            $('.lx-cust-dr-tab').removeClass('is-active');
            $(this).addClass('is-active');
            $('.lx-cust-dr-panel').removeClass('is-active').hide();
            $('.lx-cust-dr-panel[data-panel="' + tab + '"]').addClass('is-active').show();
        });

        $('#lx-dr-edit-form').on('submit', function (e) {
            e.preventDefault();
            var $btn = $('#lx-dr-save-btn').prop('disabled', true);
            $.post(cfg.ajaxUrl, {
                action: 'lx_customers_save',
                security: cfg.nonce,
                user_id: $('#lx-dr-user-id').val(),
                full_name: $('#lx-dr-fullname').val(),
                phone: $('#lx-dr-phone').val(),
                email: $('#lx-dr-email').val(),
                state: $('#lx-dr-state').val(),
                city: $('#lx-dr-city').val(),
                address_1: $('#lx-dr-address1').val(),
                assigned_staff_id: $('#lx-dr-staff').val(),
                password: $('#lx-dr-password').val(),
                admin_note: $('#lx-dr-note').val()
            }).done(function (res) {
                if (res && res.success) {
                    showToast(cfg.i18n.saved, 'success');
                    $('#lx-dr-password').val('');
                    fetchCustomers();
                    openDrawer(parseInt($('#lx-dr-user-id').val(), 10));
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            }).fail(function () {
                showToast(cfg.i18n.errorGeneric, 'error');
            }).always(function () {
                $btn.prop('disabled', false);
            });
        });

        $('#lx-dr-reset-pw-btn').on('click', function () {
            if (!state.activeUserId || !window.confirm(cfg.i18n.confirmReset)) {
                return;
            }
            $.post(cfg.ajaxUrl, {
                action: 'lx_customers_send_reset',
                security: cfg.nonce,
                user_id: state.activeUserId
            }).done(function (res) {
                if (res && res.success) {
                    showToast(cfg.i18n.resetSent, 'success');
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            });
        });

        $('#lx-dr-lock-btn').on('click', function () {
            if (!state.activeUserId) {
                return;
            }
            var nextLock = state.activeLocked ? 0 : 1;
            $.post(cfg.ajaxUrl, {
                action: 'lx_customers_toggle_lock',
                security: cfg.nonce,
                user_id: state.activeUserId,
                lock: nextLock
            }).done(function (res) {
                if (res && res.success) {
                    showToast(nextLock ? cfg.i18n.lockedMsg : cfg.i18n.unlockedMsg, 'success');
                    fetchCustomers();
                    openDrawer(state.activeUserId);
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            });
        });

        $('#lx-dr-delete-btn').on('click', function () {
            if (!state.activeUserId || !window.confirm(cfg.i18n.confirmDelete)) {
                return;
            }
            var uid = state.activeUserId;
            $.post(cfg.ajaxUrl, {
                action: 'lx_customers_delete',
                security: cfg.nonce,
                user_id: uid
            }).done(function (res) {
                if (res && res.success) {
                    closeDrawer();
                    showToast(cfg.i18n.deleted, 'success');
                    fetchCustomers();
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            });
        });

        // Add Customer Modal
        $(document).on('click', '#lx-cust-open-add', function () {
            $('#lx-cust-add-form')[0].reset();
            $('#lx-cust-add-modal').addClass('is-open').attr('aria-hidden', 'false');
        });

        $('#lx-cust-add-close, #lx-cust-add-cancel').on('click', function () {
            $('#lx-cust-add-modal').removeClass('is-open').attr('aria-hidden', 'true');
        });

        $('#lx-cust-add-modal').on('click', function (e) {
            if (e.target === this) {
                $(this).removeClass('is-open').attr('aria-hidden', 'true');
            }
        });

        $('#lx-cust-add-form').on('submit', function (e) {
            e.preventDefault();
            var $btn = $('#lx-cust-add-submit').prop('disabled', true);
            $.post(cfg.ajaxUrl, {
                action: 'lx_customers_save',
                security: cfg.nonce,
                user_id: 0,
                full_name: $('#lx-add-fullname').val(),
                phone: $('#lx-add-phone').val(),
                email: $('#lx-add-email').val(),
                state: $('#lx-add-state').val(),
                city: $('#lx-add-city').val(),
                address_1: $('#lx-add-address1').val(),
                assigned_staff_id: $('#lx-add-staff').val(),
                password: $('#lx-add-password').val(),
                admin_note: $('#lx-add-note').val()
            }).done(function (res) {
                if (res && res.success) {
                    $('#lx-cust-add-modal').removeClass('is-open').attr('aria-hidden', 'true');
                    showToast(cfg.i18n.created, 'success');
                    state.paged = 1;
                    fetchCustomers();
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            }).fail(function () {
                showToast(cfg.i18n.errorGeneric, 'error');
            }).always(function () {
                $btn.prop('disabled', false);
            });
        });
    });
})(jQuery);
