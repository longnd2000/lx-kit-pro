(function ($) {
    'use strict';

    var $app = $('#lx-prd-app');
    if (!$app.length) {
        return;
    }

    var rawConfig = $app.attr('data-config');
    if (!rawConfig) {
        return;
    }

    var cfg;
    try {
        cfg = JSON.parse(rawConfig);
    } catch (e) {
        return;
    }

    var POS_STORAGE_KEY = 'lx_prd_pos_cart_v1';

    var defaultFilters = {
        page: 1,
        per_page: (cfg.userPrefs && cfg.userPrefs.perPage) ? cfg.userPrefs.perPage : 20,
        orderby: 'modified',
        order: 'DESC',
        search: '',
        status: 'all',
        stock_state: 'all',
        featured: '',
        on_sale: '',
        filter_logic: 'AND',
        category: 0,
        brand: 0,
        product_type: '',
        price_min: '',
        price_max: '',
        stock_min: '',
        stock_max: '',
        has_image: '',
        has_desc: '',
        has_sku: '',
        created_from: '',
        created_to: '',
        modified_from: '',
        modified_to: ''
    };

    var state = {
        filters: $.extend({}, defaultFilters, (cfg.initialList && cfg.initialList.query) ? cfg.initialList.query : {}),
        stats: cfg.initialStats || {},
        list: cfg.initialList || { items: [], total: 0, page: 1, perPage: 20, totalPages: 1 },
        prefs: cfg.userPrefs || { viewMode: 'list', perPage: 20, columns: [], savedFilters: [] },
        selectedIds: [],
        lastCheckedIdx: null,
        loading: false,
        error: '',
        searchTimer: null,
        inlineActive: null,
        popoverProductId: 0,
        bulkPreviewPayload: null,
        posCart: loadPosCart(),
        drawer: {
            open: false,
            productId: 0,
            tab: 'general',
            loading: false,
            saving: false,
            data: null
        }
    };

    /* ======================================================================
       Utilities
       ====================================================================== */
    function esc(val) {
        if (val === null || val === undefined) {
            return '';
        }
        return String(val)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatMoney(num) {
        if (num === '' || num === null || num === undefined || isNaN(Number(num))) {
            return '';
        }
        var formatted = Math.round(Number(num)).toLocaleString('vi-VN');
        var sym = cfg.currency || '₫';
        if (cfg.currencyPos === 'left' || cfg.currencyPos === 'left_space') {
            return sym + formatted;
        }
        return formatted + sym;
    }

    function loadPosCart() {
        try {
            var raw = window.localStorage.getItem(POS_STORAGE_KEY);
            if (!raw) {
                return [];
            }
            var parsed = JSON.parse(raw);
            return Array.isArray(parsed) ? parsed : [];
        } catch (err) {
            return [];
        }
    }

    function savePosCart() {
        try {
            window.localStorage.setItem(POS_STORAGE_KEY, JSON.stringify(state.posCart));
        } catch (err) {
            // ignore storage quota errors
        }
        updatePosBadge();
    }

    function updatePosBadge() {
        var totalQty = 0;
        state.posCart.forEach(function (it) {
            totalQty += Number(it.qty || 1);
        });
        $('#lx-prd-pos-count').text(totalQty);
        $('#lx-prd-float-cart-count').text(totalQty);
        $('#lx-prd-float-cart').toggleClass('has-items', totalQty > 0);
    }

    function showToast(message, type) {
        var $wrap = $('#lx-prd-toast-wrap');
        if (!$wrap.length) {
            $wrap = $('<div id="lx-prd-toast-wrap" class="lx-prd-toast-wrap" aria-live="polite"></div>').appendTo('body');
        }
        var cls = type === 'error' ? 'is-error' : (type === 'success' ? 'is-success' : '');
        var icon = type === 'error' ? 'dashicons-warning' : 'dashicons-yes-alt';
        var $toast = $('<div class="lx-prd-toast ' + cls + '"><span class="dashicons ' + icon + '"></span><span>' + esc(message) + '</span></div>');
        $wrap.append($toast);
        setTimeout(function () {
            $toast.fadeOut(200, function () {
                $(this).remove();
            });
        }, 2800);
    }

    function findProductById(id) {
        var pid = Number(id);
        for (var i = 0; i < state.list.items.length; i++) {
            if (Number(state.list.items[i].id) === pid) {
                return state.list.items[i];
            }
        }
        return null;
    }

    function replaceProductInList(updated) {
        if (!updated || !updated.id) {
            return;
        }
        for (var i = 0; i < state.list.items.length; i++) {
            if (Number(state.list.items[i].id) === Number(updated.id)) {
                state.list.items[i] = updated;
                return;
            }
        }
    }

    function closeAllPopovers() {
        $('.lx-prd-popover').removeClass('is-open').attr('aria-hidden', 'true');
        state.popoverProductId = 0;
        state.activePopover = null;
    }

    var $portal = $('#lx-prd-portal');
    if (!$portal.length) {
        $portal = $('<div id="lx-prd-portal" class="lx-prd-app" style="margin:0;"></div>').appendTo('body');
    }

    function positionPopover($pop, anchorEl) {
        if (!$pop.length || !anchorEl) {
            return;
        }
        if ($pop.parent()[0] !== $portal[0]) {
            $portal.append($pop);
        }
        $pop.css({
            position: 'fixed',
            top: '0px',
            left: '0px',
            right: 'auto',
            bottom: 'auto',
            transform: 'none'
        });

        var origin = $pop[0].getBoundingClientRect();
        var rect = anchorEl.getBoundingClientRect();
        var popW = $pop.outerWidth() || 220;
        var popH = $pop.outerHeight() || 220;
        var left = rect.left;
        var top = rect.bottom + 6;

        if (left + popW > window.innerWidth - 12) {
            left = Math.max(12, rect.right - popW);
        }
        if (top + popH > window.innerHeight - 12) {
            var aboveTop = rect.top - popH - 6;
            top = aboveTop >= 12 ? aboveTop : Math.max(12, window.innerHeight - popH - 12);
        }

        $pop.css({
            left: Math.round(left - origin.left) + 'px',
            top: Math.round(top - origin.top) + 'px'
        });
        state.activePopover = { $pop: $pop, anchorEl: anchorEl };
    }

    function saveUserPrefs(partialPrefs, cb) {
        var payload = $.extend({}, state.prefs, partialPrefs || {});
        state.prefs = payload;

        var prefsPayload = {
            viewMode: payload.viewMode,
            perPage: payload.perPage,
            savedFilters: payload.savedFilters || []
        };

        $.post(cfg.ajaxUrl, {
            action: 'lx_prd_save_prefs',
            security: cfg.nonce,
            prefs: prefsPayload
        }).done(function (res) {
            if (res && res.success && res.data && res.data.prefs) {
                state.prefs = res.data.prefs;
            }
            if (typeof cb === 'function') {
                cb(true);
            }
        }).fail(function () {
            if (typeof cb === 'function') {
                cb(false);
            }
        });
    }

    /* ======================================================================
       Server Query & Refresh
       ====================================================================== */
    function fetchProducts(includeStats) {
        state.loading = true;
        state.error = '';
        renderWorkspaceBody();

        $.post(cfg.ajaxUrl, {
            action: 'lx_prd_list',
            security: cfg.nonce,
            filters: state.filters,
            include_stats: includeStats ? 1 : 0
        }).done(function (res) {
            state.loading = false;
            if (res && res.success && res.data) {
                state.list = res.data;
                if (res.data.stats) {
                    state.stats = res.data.stats;
                }
                // Keep only selections still relevant or keep IDs cleanly
                renderKPIs();
                renderFilterChips();
                renderWorkspaceBody();
                renderPagination();
                renderBulkBar();
            } else {
                state.error = (res && res.data && res.data.message) ? res.data.message : cfg.i18n.errorGeneric;
                renderWorkspaceBody();
            }
        }).fail(function () {
            state.loading = false;
            state.error = cfg.i18n.errorGeneric;
            renderWorkspaceBody();
        });
    }

    /* ======================================================================
       Shell HTML Bootstrap
       ====================================================================== */
    function buildShellHtml() {
        var viewModes = [
            { key: 'list', label: 'Danh sách', icon: 'dashicons-list-view' },
            { key: 'grid', label: 'Lưới thẻ', icon: 'dashicons-grid-view' }
        ];

        var viewTabsHtml = viewModes.map(function (v) {
            var active = state.prefs.viewMode === v.key ? ' is-active' : '';
            return '<button type="button" class="lx-prd-view-btn' + active + '" data-view="' + v.key + '">' +
                '<span class="dashicons ' + v.icon + '"></span><span>' + esc(v.label) + '</span></button>';
        }).join('');

        var catOptionsHtml = '<option value="0">Tất cả danh mục</option>' + (cfg.categories || []).map(function (c) {
            var indent = c.depth > 0 ? Array(c.depth + 1).join('— ') : '';
            return '<option value="' + c.id + '">' + esc(indent + c.name) + ' (' + c.count + ')</option>';
        }).join('');

        return '' +
            '<div class="lx-prd-shell-card">' +
                '<div class="lx-prd-top-bar">' +
                    '<div class="lx-prd-top-title">' +
                        '<span>Product Management Dashboard</span>' +
                        '<span class="lx-prd-count-pill tabular-nums" id="lx-prd-top-total">' + esc(state.stats.total || 0) + ' sản phẩm</span>' +
                        '<span class="lx-prd-count-pill lx-prd-views-pill tabular-nums" id="lx-prd-top-views" title="Tổng lượt xem sản phẩm">' +
                            '<span class="dashicons dashicons-visibility" aria-hidden="true"></span>' +
                            '<span id="lx-prd-top-views-num">' + Number(state.stats.total_views || 0).toLocaleString('vi-VN') + '</span> lượt xem' +
                        '</span>' +
                    '</div>' +
                    '<div class="d-flex flex-wrap align-items-center gap-2">' +
                        '<div class="lx-prd-view-tabs" id="lx-prd-view-tabs">' + viewTabsHtml + '</div>' +
                        (cfg.canEditOrders ? (
                            '<button type="button" class="btn btn-sm btn-soft-success" id="lx-prd-open-pos-btn" title="Đơn hàng nhanh / POS">' +
                                '<span class="dashicons dashicons-cart"></span>' +
                                '<span>Đơn nhanh</span>' +
                                '<span class="lx-prd-pos-badge" id="lx-prd-pos-count">0</span>' +
                            '</button>'
                        ) : '') +
                        '<a href="' + esc(cfg.classicUrl) + '" class="btn btn-sm btn-outline-secondary" title="Quay về bảng danh sách WordPress truyền thống">' +
                            '<span class="dashicons dashicons-admin-generic"></span><span>WP Cổ điển</span>' +
                        '</a>' +
                    '</div>' +
                '</div>' +
                '<div class="lx-prd-kpi-wrap"><div class="row g-2" id="lx-prd-kpi-grid"></div></div>' +
                '<div class="lx-prd-views-stats-wrap" id="lx-prd-views-stats-wrap"></div>' +
            '</div>' +

            '<div class="lx-prd-workspace-card">' +
                '<div class="lx-prd-filter-bar">' +
                    '<div class="lx-prd-search-box">' +
                        '<span class="dashicons dashicons-search"></span>' +
                        '<input type="text" id="lx-prd-search-input" class="form-control" placeholder="Tìm tên sản phẩm, SKU, ID (#123), Barcode hoặc từ khóa..." value="' + esc(state.filters.search) + '">' +
                        '<button type="button" id="lx-prd-search-clear" class="lx-prd-search-clear" title="Xóa từ khóa"><span class="dashicons dashicons-no-alt"></span></button>' +
                    '</div>' +
                    '<select id="lx-prd-quick-status" class="form-select lx-prd-quick-select">' +
                        '<option value="all">Tất cả trạng thái</option>' +
                        '<option value="publish">Đang kinh doanh</option>' +
                        '<option value="draft">Bản nháp</option>' +
                        '<option value="pending">Chờ duyệt</option>' +
                        '<option value="private">Riêng tư</option>' +
                        '<option value="trash">Thùng rác</option>' +
                    '</select>' +
                    '<select id="lx-prd-quick-stock" class="form-select lx-prd-quick-select">' +
                        '<option value="all">Kho & Khuyến mãi</option>' +
                        '<option value="instock">Còn hàng</option>' +
                        '<option value="low_stock">Sắp hết hàng</option>' +
                        '<option value="outofstock">Hết hàng</option>' +
                        '<option value="onbackorder">Cho đặt trước</option>' +
                        '<option value="featured">Sản phẩm nổi bật</option>' +
                        '<option value="on_sale">Đang khuyến mãi</option>' +
                    '</select>' +
                    '<select id="lx-prd-quick-cat" class="form-select lx-prd-quick-select">' + catOptionsHtml + '</select>' +
                    '<button type="button" class="btn btn-outline-secondary" id="lx-prd-adv-filter-btn">' +
                        '<span class="dashicons dashicons-filter"></span>' +
                        '<span>Bộ lọc nâng cao</span>' +
                        '<span class="lx-prd-filter-badge" id="lx-prd-adv-count" style="display:none;">0</span>' +
                    '</button>' +
                    '<button type="button" class="btn btn-outline-secondary" id="lx-prd-saved-filters-btn">' +
                        '<span class="dashicons dashicons-star-filled"></span>' +
                        '<span>Bộ lọc đã lưu</span>' +
                    '</button>' +
                '</div>' +

                '<div class="lx-prd-chips-bar" id="lx-prd-chips-bar">' +
                    '<div class="lx-prd-result-meta" id="lx-prd-result-meta"></div>' +
                    '<div class="lx-prd-chips-list" id="lx-prd-chips-list"></div>' +
                    '<div class="d-flex align-items-center gap-2">' +
                        '<span style="font-size:11.5px;color:#64748b;white-space:nowrap;">Sắp xếp:</span>' +
                        '<select id="lx-prd-sort-select" class="form-select" style="width:auto;height:28px;font-size:12px;">' +
                            '<option value="modified:DESC">Mới cập nhật</option>' +
                            '<option value="date:DESC">Mới tạo</option>' +
                            '<option value="title:ASC">Tên A → Z</option>' +
                            '<option value="title:DESC">Tên Z → A</option>' +
                            '<option value="sku:ASC">SKU A → Z</option>' +
                            '<option value="price:ASC">Giá thấp → cao</option>' +
                            '<option value="price:DESC">Giá cao → thấp</option>' +
                            '<option value="stock:ASC">Tồn kho ít → nhiều</option>' +
                            '<option value="stock:DESC">Tồn kho nhiều → ít</option>' +
                            '<option value="views:DESC">Lượt xem nhiều → ít</option>' +
                            '<option value="views:ASC">Lượt xem ít → nhiều</option>' +
                            '<option value="total_sales:DESC">Lượt đã bán nhiều → ít</option>' +
                            '<option value="total_sales:ASC">Lượt đã bán ít → nhiều</option>' +
                        '</select>' +
                    '</div>' +
                '</div>' +

                '<div id="lx-prd-workspace-body"></div>' +
                '<div class="lx-prd-pagination-bar" id="lx-prd-pagination-bar"></div>' +
            '</div>' +

            '<!-- Bulk Sticky Bar -->' +
            '<div class="lx-prd-bulk-bar" id="lx-prd-bulk-bar"></div>' +

            '<!-- Popovers -->' +
            '<div class="lx-prd-popover" id="lx-prd-more-popover" aria-hidden="true"></div>' +
            '<div class="lx-prd-popover" id="lx-prd-status-popover" aria-hidden="true"></div>' +
            '<div class="lx-prd-popover" id="lx-prd-cat-popover" aria-hidden="true"></div>' +
            '<div class="lx-prd-popover" id="lx-prd-saved-popover" aria-hidden="true"></div>' +

            '<!-- Offcanvas: Advanced Filters -->' +
            '<div class="lx-prd-drawer" id="lx-prd-filter-drawer" aria-hidden="true">' +
                '<div class="lx-prd-drawer-backdrop" data-close-drawer="#lx-prd-filter-drawer"></div>' +
                '<div class="lx-prd-drawer-panel is-narrow" role="dialog" aria-modal="true">' +
                    '<div class="lx-prd-drawer-header">' +
                        '<h2>Bộ lọc nâng cao</h2>' +
                        '<button type="button" class="btn btn-sm btn-outline-secondary" data-close-drawer="#lx-prd-filter-drawer"><span class="dashicons dashicons-no-alt"></span></button>' +
                    '</div>' +
                    '<div class="lx-prd-drawer-body" id="lx-prd-adv-body"></div>' +
                    '<div class="lx-prd-drawer-footer">' +
                        '<button type="button" class="btn btn-outline-secondary" id="lx-prd-adv-reset">Đặt lại</button>' +
                        '<div class="d-flex gap-2">' +
                            '<button type="button" class="btn btn-soft-primary" id="lx-prd-adv-save-preset">Lưu bộ lọc</button>' +
                            '<button type="button" class="btn btn-primary" id="lx-prd-adv-apply">Áp dụng bộ lọc</button>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
            '</div>' +

            '<!-- Offcanvas: Quick Edit Product -->' +
            '<div class="lx-prd-drawer" id="lx-prd-edit-drawer" aria-hidden="true">' +
                '<div class="lx-prd-drawer-backdrop" data-close-drawer="#lx-prd-edit-drawer"></div>' +
                '<div class="lx-prd-drawer-panel" role="dialog" aria-modal="true">' +
                    '<div class="lx-prd-drawer-header">' +
                        '<div class="d-flex align-items-center gap-2">' +
                            '<button type="button" class="btn btn-sm btn-outline-secondary" id="lx-prd-drawer-prev" title="Sản phẩm trước"><span class="dashicons dashicons-arrow-left-alt2"></span></button>' +
                            '<button type="button" class="btn btn-sm btn-outline-secondary" id="lx-prd-drawer-next" title="Sản phẩm tiếp"><span class="dashicons dashicons-arrow-right-alt2"></span></button>' +
                            '<h2 id="lx-prd-drawer-title">Sửa nhanh sản phẩm</h2>' +
                        '</div>' +
                        '<button type="button" class="btn btn-sm btn-outline-secondary" data-close-drawer="#lx-prd-edit-drawer"><span class="dashicons dashicons-no-alt"></span></button>' +
                    '</div>' +
                    '<div class="lx-prd-drawer-tabs" id="lx-prd-drawer-tabs"></div>' +
                    '<div class="lx-prd-drawer-body" id="lx-prd-drawer-body"></div>' +
                    '<div class="lx-prd-drawer-footer">' +
                        '<div class="d-flex gap-2" id="lx-prd-drawer-links"></div>' +
                        '<div class="d-flex gap-2">' +
                            '<button type="button" class="btn btn-outline-secondary" data-close-drawer="#lx-prd-edit-drawer">Đóng</button>' +
                            '<button type="button" class="btn btn-primary" id="lx-prd-drawer-save">Lưu thay đổi</button>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
            '</div>' +

            '<!-- Offcanvas: Mini POS / Quick Order -->' +
            '<div class="lx-prd-drawer" id="lx-prd-pos-drawer" aria-hidden="true">' +
                '<div class="lx-prd-drawer-backdrop" data-close-drawer="#lx-prd-pos-drawer"></div>' +
                '<div class="lx-prd-drawer-panel is-narrow" role="dialog" aria-modal="true">' +
                    '<div class="lx-prd-drawer-header">' +
                        '<h2>Tạo đơn hàng nhanh (POS)</h2>' +
                        '<button type="button" class="btn btn-sm btn-outline-secondary" data-close-drawer="#lx-prd-pos-drawer"><span class="dashicons dashicons-no-alt"></span></button>' +
                    '</div>' +
                    '<div class="lx-prd-drawer-body" id="lx-prd-pos-body"></div>' +
                    '<div class="lx-prd-drawer-footer">' +
                        '<button type="button" class="btn btn-outline-secondary" id="lx-prd-pos-clear">Làm trống</button>' +
                        '<button type="button" class="btn btn-primary" id="lx-prd-pos-submit">Tạo đơn hàng WooCommerce</button>' +
                    '</div>' +
                '</div>' +
            '</div>' +

            '<!-- Modal: Bulk Action Preview & Confirm -->' +
            '<div class="lx-prd-modal" id="lx-prd-bulk-modal" aria-hidden="true">' +
                '<div class="lx-prd-drawer-backdrop" data-close-modal="#lx-prd-bulk-modal"></div>' +
                '<div class="lx-prd-modal-panel" role="dialog" aria-modal="true">' +
                    '<div class="lx-prd-drawer-header">' +
                        '<h2 id="lx-prd-bulk-modal-title">Xác nhận thao tác hàng loạt</h2>' +
                        '<button type="button" class="btn btn-sm btn-outline-secondary" data-close-modal="#lx-prd-bulk-modal"><span class="dashicons dashicons-no-alt"></span></button>' +
                    '</div>' +
                    '<div class="lx-prd-drawer-body" id="lx-prd-bulk-modal-body"></div>' +
                    '<div class="lx-prd-drawer-footer">' +
                        '<button type="button" class="btn btn-outline-secondary" data-close-modal="#lx-prd-bulk-modal">Hủy</button>' +
                        '<button type="button" class="btn btn-primary" id="lx-prd-bulk-confirm-btn">Xác nhận áp dụng</button>' +
                    '</div>' +
                '</div>' +
            '</div>' +

            '<!-- Modal: Variation Picker for Quick Cart -->' +
            '<div class="lx-prd-modal" id="lx-prd-var-pick-modal" aria-hidden="true">' +
                '<div class="lx-prd-drawer-backdrop" data-close-modal="#lx-prd-var-pick-modal"></div>' +
                '<div class="lx-prd-modal-panel is-sm" role="dialog" aria-modal="true">' +
                    '<div class="lx-prd-drawer-header">' +
                        '<h2 id="lx-prd-var-pick-title">Chọn biến thể thêm vào đơn</h2>' +
                        '<button type="button" class="btn btn-sm btn-outline-secondary" data-close-modal="#lx-prd-var-pick-modal"><span class="dashicons dashicons-no-alt"></span></button>' +
                    '</div>' +
                    '<div class="lx-prd-drawer-body" id="lx-prd-var-pick-body"></div>' +
                '</div>' +
            '</div>' +

            (cfg.canEditOrders ? (
                '<button type="button" id="lx-prd-float-cart" class="lx-prd-float-cart" title="Mở giỏ đơn hàng nhanh (POS)">' +
                    '<span class="dashicons dashicons-cart"></span>' +
                    '<span class="lx-prd-float-cart-label">Giỏ đơn hàng</span>' +
                    '<span class="lx-prd-float-cart-badge" id="lx-prd-float-cart-count">0</span>' +
                '</button>'
            ) : '') +

            '<div id="lx-prd-toast-wrap" class="lx-prd-toast-wrap" aria-live="polite"></div>';
    }

    /* ======================================================================
       KPI Cards Rendering
       ====================================================================== */
    function renderKPIs() {
        var s = state.stats || {};
        $('#lx-prd-top-total').text((s.total || 0) + ' sản phẩm');

        var f = state.filters;
        var isAllActive = (f.status === 'all' && f.stock_state === 'all' && f.on_sale === '' && f.featured === '');

        var cards = [
            {
                key: 'all',
                label: 'Tổng sản phẩm',
                value: s.total || 0,
                sub: 'Thùng rác: ' + (s.trash || 0),
                dot: '#1D3F78',
                active: isAllActive
            },
            {
                key: 'publish',
                label: 'Đang kinh doanh',
                value: s.publish || 0,
                sub: 'Hiển thị trên cửa hàng',
                dot: '#059669',
                active: f.status === 'publish'
            },
            {
                key: 'draft',
                label: 'Bản nháp',
                value: s.draft || 0,
                sub: 'Chờ duyệt: ' + (s.pending || 0) + ' · Riêng tư: ' + (s.private || 0),
                dot: '#64748b',
                active: f.status === 'draft'
            },
            {
                key: 'low_stock',
                label: 'Sắp hết hàng',
                value: s.low_stock || 0,
                sub: 'Ngưỡng ≤ ' + (cfg.lowStockThreshold || 2),
                dot: '#d97706',
                active: f.stock_state === 'low_stock'
            },
            {
                key: 'outofstock',
                label: 'Hết hàng',
                value: s.outofstock || 0,
                sub: 'Cần nhập thêm kho',
                dot: '#e11d48',
                active: f.stock_state === 'outofstock'
            },
            {
                key: 'on_sale',
                label: 'Đang khuyến mãi',
                value: s.on_sale || 0,
                sub: 'Có giá ưu đãi hiệu lực',
                dot: '#4f46e5',
                active: f.on_sale === '1'
            }
        ];

        var html = cards.map(function (c) {
            return '<div class="col-6 col-md-4 col-xl-2">' +
                '<button type="button" class="lx-prd-kpi-card' + (c.active ? ' is-active' : '') + '" data-kpi="' + c.key + '">' +
                    '<div class="lx-prd-kpi-head">' +
                        '<span class="lx-prd-kpi-label">' + esc(c.label) + '</span>' +
                        '<span class="lx-prd-kpi-dot" style="background:' + c.dot + ';"></span>' +
                    '</div>' +
                    '<div class="lx-prd-kpi-value">' + Number(c.value).toLocaleString('vi-VN') + '</div>' +
                    '<div class="lx-prd-kpi-sub">' + esc(c.sub) + '</div>' +
                '</button>' +
            '</div>';
        }).join('');

        $('#lx-prd-kpi-grid').html(html);

        // Cập nhật pill tổng lượt xem ở thanh tiêu đề & khối thống kê nhanh lượt xem sản phẩm
        var totalViews = Number(s.total_views || 0);
        $('#lx-prd-top-views-num').text(totalViews.toLocaleString('vi-VN'));

        var avgNum = Number(s.avg_views || 0);
        var avgFmt = (avgNum === Math.floor(avgNum))
            ? avgNum.toLocaleString('vi-VN')
            : avgNum.toLocaleString('vi-VN', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

        var trendCls = s.month_trend === 'up' ? 'is-up' : (s.month_trend === 'down' ? 'is-down' : 'is-flat');
        var trendBadge = s.month_badge || '0%';
        var topProd = s.top_product || null;
        var isSortedViews = (f.orderby === 'views');

        var topCardBody = topProd
            ? '<button type="button" class="lx-prd-vs-top-link lx-act-quick-edit" data-id="' + Number(topProd.id) + '" title="' + esc(topProd.title || '') + '">' + esc(topProd.title || '(Không tiêu đề)') + '</button>' +
              '<div class="lx-prd-vs-sub"><strong>' + Number(topProd.views || 0).toLocaleString('vi-VN') + '</strong> lượt xem</div>'
            : '<div class="lx-prd-vs-val">0</div><div class="lx-prd-vs-sub">Chưa có lượt xem nào</div>';

        var viewsStatsHtml = '' +
            '<div class="lx-prd-vs-head">' +
                '<div class="lx-prd-vs-title">' +
                    '<span class="dashicons dashicons-chart-bar" aria-hidden="true"></span>' +
                    '<span>Thống kê nhanh lượt xem sản phẩm</span>' +
                '</div>' +
                '<button type="button" id="lx-prd-sort-most-viewed" class="lx-prd-vs-sort-btn' + (isSortedViews ? ' is-active' : '') + '">' +
                    '<span class="dashicons dashicons-' + (isSortedViews ? 'sort' : 'arrow-down-alt') + '" aria-hidden="true"></span>' +
                    '<span>' + (isSortedViews ? 'Đang xếp theo lượt xem (Bỏ lọc)' : 'Xem nhiều nhất') + '</span>' +
                '</button>' +
            '</div>' +
            '<div class="lx-prd-vs-grid">' +
                '<div class="lx-prd-vs-card">' +
                    '<div class="lx-prd-vs-icon is-blue"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></div>' +
                    '<div class="lx-prd-vs-body">' +
                        '<div class="lx-prd-vs-label">Tổng lượt xem</div>' +
                        '<div class="lx-prd-vs-val">' + totalViews.toLocaleString('vi-VN') + '</div>' +
                        '<div class="lx-prd-vs-sub">Trên ' + Number(s.total || 0).toLocaleString('vi-VN') + ' sản phẩm</div>' +
                    '</div>' +
                '</div>' +
                '<div class="lx-prd-vs-card">' +
                    '<div class="lx-prd-vs-icon is-emerald"><span class="dashicons dashicons-clock" aria-hidden="true"></span></div>' +
                    '<div class="lx-prd-vs-body">' +
                        '<div class="lx-prd-vs-label">Lượt xem hôm nay</div>' +
                        '<div class="lx-prd-vs-val">' + Number(s.views_today || 0).toLocaleString('vi-VN') + '</div>' +
                        '<div class="lx-prd-vs-sub">7 ngày qua: ' + Number(s.views_7d || 0).toLocaleString('vi-VN') + ' lượt</div>' +
                    '</div>' +
                '</div>' +
                '<div class="lx-prd-vs-card">' +
                    '<div class="lx-prd-vs-icon is-violet"><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span></div>' +
                    '<div class="lx-prd-vs-body">' +
                        '<div class="lx-prd-vs-label">Lượt xem tháng này</div>' +
                        '<div class="lx-prd-vs-val-row">' +
                            '<span class="lx-prd-vs-val">' + Number(s.views_this_month || 0).toLocaleString('vi-VN') + '</span>' +
                            '<span class="lx-prd-vs-trend ' + trendCls + '" title="So với tháng trước">' + esc(trendBadge) + '</span>' +
                        '</div>' +
                        '<div class="lx-prd-vs-sub">Tháng trước: ' + Number(s.views_prev_month || 0).toLocaleString('vi-VN') + ' lượt</div>' +
                    '</div>' +
                '</div>' +
                '<div class="lx-prd-vs-card">' +
                    '<div class="lx-prd-vs-icon is-indigo"><span class="dashicons dashicons-chart-line" aria-hidden="true"></span></div>' +
                    '<div class="lx-prd-vs-body">' +
                        '<div class="lx-prd-vs-label">Trung bình / SP</div>' +
                        '<div class="lx-prd-vs-val">' + esc(avgFmt) + '</div>' +
                        '<div class="lx-prd-vs-sub">' + Number(s.viewed_products || 0).toLocaleString('vi-VN') + '/' + Number(s.total || 0).toLocaleString('vi-VN') + ' SP đã có lượt xem</div>' +
                    '</div>' +
                '</div>' +
                '<div class="lx-prd-vs-card">' +
                    '<div class="lx-prd-vs-icon is-amber"><span class="dashicons dashicons-awards" aria-hidden="true"></span></div>' +
                    '<div class="lx-prd-vs-body">' +
                        '<div class="lx-prd-vs-label">Xem nhiều nhất</div>' +
                        topCardBody +
                    '</div>' +
                '</div>' +
            '</div>';

        $('#lx-prd-views-stats-wrap').html(viewsStatsHtml);
    }

    /* ======================================================================
       Filter Chips & Quick Controls Sync
       ====================================================================== */
    function syncQuickControlValues() {
        var f = state.filters;
        $('#lx-prd-search-input').val(f.search || '');
        $('#lx-prd-search-clear').toggleClass('is-visible', Boolean(f.search));
        $('#lx-prd-quick-status').val(f.status || 'all');

        var stockSelectVal = 'all';
        if (f.featured === '1') {
            stockSelectVal = 'featured';
        } else if (f.on_sale === '1') {
            stockSelectVal = 'on_sale';
        } else if (f.stock_state && f.stock_state !== 'all') {
            stockSelectVal = f.stock_state;
        }
        $('#lx-prd-quick-stock').val(stockSelectVal);
        $('#lx-prd-quick-cat').val(String(f.category || 0));
        $('#lx-prd-sort-select').val((f.orderby || 'modified') + ':' + (f.order || 'DESC'));

        var isSortedViews = (f.orderby === 'views');
        var $mostBtn = $('#lx-prd-sort-most-viewed');
        if ($mostBtn.length) {
            $mostBtn.toggleClass('is-active', isSortedViews);
            $mostBtn.find('.dashicons')
                .toggleClass('dashicons-sort', isSortedViews)
                .toggleClass('dashicons-arrow-down-alt', !isSortedViews);
            $mostBtn.find('span:last').text(isSortedViews ? 'Đang xếp theo lượt xem (Bỏ lọc)' : 'Xem nhiều nhất');
        }

        // Count active advanced filters
        var advKeys = ['brand', 'product_type', 'price_min', 'price_max', 'stock_min', 'stock_max', 'has_image', 'has_desc', 'has_sku', 'created_from', 'created_to', 'modified_from', 'modified_to'];
        var advCount = 0;
        advKeys.forEach(function (k) {
            if (f[k] && f[k] !== 0 && f[k] !== '0') {
                advCount++;
            }
        });
        if (f.filter_logic === 'OR') {
            advCount++;
        }
        var $badge = $('#lx-prd-adv-count');
        if (advCount > 0) {
            $badge.text(advCount).show();
        } else {
            $badge.hide();
        }
    }

    function getTermName(list, id) {
        var tid = Number(id);
        for (var i = 0; i < (list || []).length; i++) {
            if (Number(list[i].id) === tid) {
                return list[i].name;
            }
        }
        return '#' + tid;
    }

    function renderFilterChips() {
        syncQuickControlValues();
        var f = state.filters;
        var l = state.list || {};
        var total = Number(l.total || 0);
        var page = Number(l.page || 1);
        var perPage = Number(l.perPage || f.per_page || 20);
        var startIdx = total > 0 ? ((page - 1) * perPage + 1) : 0;
        var endIdx = Math.min(total, page * perPage);

        $('#lx-prd-result-meta').html(
            total > 0
                ? 'Hiển thị <strong>' + startIdx + '–' + endIdx + '</strong> / <strong>' + total.toLocaleString('vi-VN') + '</strong> sản phẩm'
                : '<strong>0</strong> sản phẩm khớp bộ lọc'
        );

        var chips = [];
        if (f.search) {
            chips.push({ key: 'search', label: 'Tìm: "' + f.search + '"' });
        }
        if (f.status && f.status !== 'all') {
            chips.push({ key: 'status', label: 'Trạng thái: ' + (cfg.statuses[f.status] || f.status) });
        }
        if (f.stock_state && f.stock_state !== 'all') {
            var stockMap = { instock: 'Còn hàng', low_stock: 'Sắp hết hàng', outofstock: 'Hết hàng', onbackorder: 'Cho đặt trước' };
            chips.push({ key: 'stock_state', label: 'Kho: ' + (stockMap[f.stock_state] || f.stock_state) });
        }
        if (f.featured === '1') {
            chips.push({ key: 'featured', label: 'Nổi bật: Có' });
        }
        if (f.on_sale === '1') {
            chips.push({ key: 'on_sale', label: 'Đang khuyến mãi' });
        }
        if (Number(f.category) > 0) {
            chips.push({ key: 'category', label: 'Danh mục: ' + getTermName(cfg.categories, f.category) });
        }
        if (Number(f.brand) > 0) {
            chips.push({ key: 'brand', label: 'Thương hiệu: ' + getTermName(cfg.brands, f.brand) });
        }
        if (f.product_type) {
            chips.push({ key: 'product_type', label: 'Loại: ' + (cfg.productTypes[f.product_type] || f.product_type) });
        }
        if (f.price_min !== '' || f.price_max !== '') {
            chips.push({ key: 'price_range', label: 'Giá: ' + (f.price_min !== '' ? formatMoney(f.price_min) : '0') + ' – ' + (f.price_max !== '' ? formatMoney(f.price_max) : '∞') });
        }
        if (f.stock_min !== '' || f.stock_max !== '') {
            chips.push({ key: 'stock_range', label: 'Tồn kho: ' + (f.stock_min !== '' ? f.stock_min : '0') + ' – ' + (f.stock_max !== '' ? f.stock_max : '∞') });
        }
        if (f.has_image) {
            chips.push({ key: 'has_image', label: f.has_image === 'yes' ? 'Đã có ảnh' : 'Chưa có ảnh' });
        }
        if (f.has_desc) {
            chips.push({ key: 'has_desc', label: f.has_desc === 'yes' ? 'Đã có mô tả' : 'Chưa có mô tả' });
        }
        if (f.has_sku) {
            chips.push({ key: 'has_sku', label: f.has_sku === 'yes' ? 'Đã có SKU' : 'Chưa có SKU' });
        }
        if (f.created_from || f.created_to) {
            chips.push({ key: 'created_range', label: 'Ngày tạo: ' + (f.created_from || '...') + ' → ' + (f.created_to || '...') });
        }
        if (f.modified_from || f.modified_to) {
            chips.push({ key: 'modified_range', label: 'Cập nhật: ' + (f.modified_from || '...') + ' → ' + (f.modified_to || '...') });
        }
        if (f.filter_logic === 'OR') {
            chips.push({ key: 'filter_logic', label: 'Kết hợp nâng cao: OR' });
        }

        var html = chips.map(function (ch) {
            return '<span class="lx-prd-chip">' +
                '<span>' + esc(ch.label) + '</span>' +
                '<button type="button" class="lx-prd-remove-chip" data-chip="' + esc(ch.key) + '" title="Xóa điều kiện">&times;</button>' +
            '</span>';
        }).join('');

        if (chips.length > 0) {
            html += '<button type="button" class="lx-prd-clear-all-btn" id="lx-prd-clear-all-filters">Xóa tất cả</button>';
        }

        $('#lx-prd-chips-list').html(html);
    }

    /* ======================================================================
       Workspace Body Rendering (List / Grid)
       ====================================================================== */
    function renderWorkspaceBody() {
        var $body = $('#lx-prd-workspace-body');

        if (state.loading) {
            $body.html(
                '<div class="lx-prd-state-box">' +
                    '<span class="spinner is-active" style="float:none;margin:0 0 8px;"></span>' +
                    '<h3>Đang tải dữ liệu sản phẩm...</h3>' +
                    '<p>Hệ thống đang truy vấn danh sách theo bộ lọc hiện tại.</p>' +
                '</div>'
            );
            return;
        }

        if (state.error) {
            $body.html(
                '<div class="lx-prd-state-box">' +
                    '<span class="dashicons dashicons-warning" style="color:#be123c;"></span>' +
                    '<h3>Không thể tải danh sách sản phẩm</h3>' +
                    '<p>' + esc(state.error) + '</p>' +
                    '<button type="button" class="btn btn-primary btn-sm" id="lx-prd-retry-btn">Thử lại</button>' +
                '</div>'
            );
            return;
        }

        var items = state.list.items || [];
        if (!items.length) {
            $body.html(
                '<div class="lx-prd-state-box">' +
                    '<span class="dashicons dashicons-products"></span>' +
                    '<h3>Không tìm thấy sản phẩm phù hợp</h3>' +
                    '<p>Hãy thử thay đổi từ khóa tìm kiếm, bỏ bớt điều kiện lọc hoặc thêm sản phẩm mới.</p>' +
                    '<div class="d-flex justify-content-between gap-2" style="display:inline-flex;">' +
                        '<button type="button" class="btn btn-outline-secondary btn-sm" id="lx-prd-empty-reset">Xóa bộ lọc</button>' +
                        '<a href="' + esc(cfg.newProductUrl) + '" class="btn btn-primary btn-sm">Thêm sản phẩm mới</a>' +
                    '</div>' +
                '</div>'
            );
            return;
        }

        var mode = state.prefs.viewMode || 'list';
        if (mode === 'grid') {
            $body.html(renderGridView(items));
        } else {
            $body.html(renderListView(items));
        }
    }

    function renderSortHeader(colKey, label, sortKey) {
        if (!sortKey) {
            return '<th>' + esc(label) + '</th>';
        }
        var isSorted = state.filters.orderby === sortKey;
        var arrow = isSorted ? (state.filters.order === 'ASC' ? '↑' : '↓') : '↕';
        return '<th class="is-sortable' + (isSorted ? ' is-sorted' : '') + '" data-sort="' + sortKey + '">' +
            esc(label) + '<span class="lx-prd-sort-ind">' + arrow + '</span></th>';
    }

    function isOutOfStockEntity(obj) {
        if (!obj) {
            return true;
        }
        if (obj.isInStock === false) {
            return true;
        }
        return obj.stockStatus === 'outofstock' || obj.stockBadge === 'out-of-stock';
    }

    function renderRowActionsCell(p) {
        var outOfStock = isOutOfStockEntity(p);
        var primaryBtn = cfg.canEditOrders
            ? '<button type="button" class="lx-prd-act-btn is-pos lx-act-add-pos" data-id="' + p.id + '"' +
                  (outOfStock ? ' disabled style="opacity:0.45;cursor:not-allowed;" title="Sản phẩm đã hết hàng"' : ' title="Thêm nhanh sản phẩm vào giỏ đơn hàng"') + '>' +
                  '<span class="dashicons dashicons-cart"></span><span>' + (outOfStock ? 'Hết hàng' : 'Thêm giỏ') + '</span>' +
              '</button>'
            : '<button type="button" class="lx-prd-act-btn is-primary lx-act-quick-edit" data-id="' + p.id + '" title="Sửa nhanh (Drawer)">' +
                  '<span class="dashicons dashicons-edit"></span><span>Sửa</span>' +
              '</button>';

        return '<div class="lx-prd-actions-cell">' +
            primaryBtn +
            '<button type="button" class="lx-prd-act-btn lx-act-more" data-id="' + p.id + '" title="Sửa nhanh & Thao tác khác">' +
                '<span class="dashicons dashicons-ellipsis"></span>' +
            '</button>' +
        '</div>';
    }

    function renderCellContent(p, colKey) {
        switch (colKey) {
            case 'image':
                return '<img src="' + esc(p.thumbUrl) + '" alt="' + esc(p.name) + '" class="lx-prd-thumb lx-act-quick-edit" data-id="' + p.id + '">';

            case 'name':
                var missingTags = '';
                if (!p.hasImage) {
                    missingTags += '<span class="lx-prd-missing-tag">Thiếu ảnh</span>';
                }
                if (!p.hasDesc) {
                    missingTags += '<span class="lx-prd-missing-tag">Thiếu mô tả</span>';
                }
                var inlineCatsHtml = p.categories.length
                    ? p.categories.slice(0, 3).map(function (c) { return '<span class="lx-prd-cat-tag">' + esc(c.name) + '</span>'; }).join('') +
                      (p.categories.length > 3 ? '<span class="lx-prd-cat-tag">+' + (p.categories.length - 3) + '</span>' : '')
                    : '<span style="color:#94a3b8;font-size:11px;">+ Chọn danh mục</span>';

                return '<div class="lx-prd-name-wrap">' +
                    '<div class="lx-prd-title-row">' +
                        '<span class="lx-prd-inline-trigger" data-inline-field="name" data-id="' + p.id + '" title="Click để sửa tên trực tiếp">' +
                            '<span class="lx-prd-title-link">' + esc(p.name) + '</span>' +
                            '<span class="dashicons dashicons-edit lx-edit-pencil"></span>' +
                        '</span>' +
                    '</div>' +
                    '<div class="lx-prd-field-row">' +
                        '<span class="lx-prd-field-label">Trạng thái:</span>' +
                        '<button type="button" class="lx-prd-badge lx-prd-badge-xs lx-prd-status-' + esc(p.status) + ' lx-act-inline-status" data-id="' + p.id + '" style="cursor:pointer;" title="Click để đổi trạng thái">' +
                            esc(p.statusLabel) +
                        '</button>' +
                    '</div>' +
                    '<div class="lx-prd-field-row">' +
                        '<span class="lx-prd-field-label">SKU:</span>' +
                        '<span class="lx-prd-inline-trigger lx-prd-inline-sku-chip tabular-nums" data-inline-field="sku" data-id="' + p.id + '" title="Click để sửa SKU">' +
                            '<span>' + (p.sku ? esc(p.sku) : '+ Thêm SKU') + '</span>' +
                        '</span>' +
                    '</div>' +
                    '<div class="lx-prd-field-row">' +
                        '<span class="lx-prd-field-label">Loại:</span>' +
                        '<span class="lx-prd-type-pill" style="padding:1px 6px;font-size:10.5px;">' + esc(p.typeLabel) + (p.isVariable ? ' (' + p.variationCount + ')' : '') + '</span>' +
                    '</div>' +
                    '<div class="lx-prd-field-row">' +
                        '<span class="lx-prd-field-label">Danh mục:</span>' +
                        '<div class="lx-prd-inline-trigger lx-act-inline-cats" data-id="' + p.id + '" title="Click để chọn nhanh danh mục" style="margin:0;padding:1px 4px;min-height:20px;">' +
                            '<div class="lx-prd-cat-list">' + inlineCatsHtml + '</div>' +
                        '</div>' +
                    '</div>' +
                    '<div class="lx-prd-field-row" style="font-size:11px;color:#64748b;">' +
                        '<span>ID: #' + p.id + '</span>' +
                        (p.barcode ? '<span>· Barcode: ' + esc(p.barcode) + '</span>' : '') +
                        missingTags +
                    '</div>' +
                '</div>';

            case 'sku':
                return '<span class="lx-prd-inline-trigger lx-prd-sku-cell tabular-nums" data-inline-field="sku" data-id="' + p.id + '" title="Click để sửa SKU">' +
                    '<span>' + (p.sku ? esc(p.sku) : '<span style="color:#94a3b8;">—</span>') + '</span>' +
                    '<span class="dashicons dashicons-edit lx-edit-pencil"></span>' +
                '</span>';

            case 'type':
                return '<span class="lx-prd-type-pill">' + esc(p.typeLabel) + (p.isVariable ? ' (' + p.variationCount + ')' : '') + '</span>';

            case 'price':
                if (p.isVariable) {
                    return '<div class="lx-prd-price-stack">' +
                        '<div class="lx-prd-field-row">' +
                            '<span class="lx-prd-inline-trigger tabular-nums lx-act-quick-var" data-id="' + p.id + '" title="Click để sửa giá biến thể">' +
                                '<span class="lx-prd-price-reg">' + esc(p.regularPriceFmt) + '</span>' +
                            '</span>' +
                        '</div>' +
                        '<div class="lx-prd-field-row" style="font-size:11px;color:#64748b;">Theo ' + p.variationCount + ' biến thể</div>' +
                    '</div>';
                }
                var mRegCls = (p.onSale && p.salePrice !== '') ? 'lx-prd-price-reg has-sale' : 'lx-prd-price-reg';
                return '<div class="lx-prd-price-stack">' +
                    '<div class="lx-prd-field-row">' +
                        '<span class="lx-prd-price-label">Giá bán:</span>' +
                        '<span class="lx-prd-inline-trigger tabular-nums" data-inline-field="regular_price" data-id="' + p.id + '" title="Click để sửa giá bán">' +
                            '<span class="' + mRegCls + '">' + (p.regularPriceFmt ? esc(p.regularPriceFmt) : '<span style="color:#94a3b8;">Chưa đặt</span>') + '</span>' +
                            '<span class="dashicons dashicons-edit lx-edit-pencil"></span>' +
                        '</span>' +
                    '</div>' +
                    '<div class="lx-prd-field-row">' +
                        '<span class="lx-prd-price-label">Giá KM:</span>' +
                        '<span class="lx-prd-inline-trigger tabular-nums" data-inline-field="sale_price" data-id="' + p.id + '" title="Click để sửa giá khuyến mãi">' +
                            (p.salePriceFmt
                                ? '<span class="lx-prd-price-sale">' + esc(p.salePriceFmt) + '</span>'
                                : '<span style="color:#94a3b8;font-size:11.5px;">+ Thêm KM</span>') +
                            '<span class="dashicons dashicons-edit lx-edit-pencil"></span>' +
                        '</span>' +
                    '</div>' +
                    (p.salePercent > 0
                        ? '<div class="lx-prd-field-row"><span class="lx-prd-price-label">Giảm:</span><span class="lx-prd-sale-pct" style="margin-left:0;">-' + p.salePercent + '%</span></div>'
                        : '') +
                '</div>';

            case 'regular_price':
                if (p.isVariable) {
                    return '<span class="lx-prd-inline-trigger tabular-nums lx-act-quick-var" data-id="' + p.id + '" title="Click để sửa giá biến thể">' +
                        '<span class="lx-prd-price-reg">' + esc(p.regularPriceFmt) + '</span>' +
                    '</span>';
                }
                var regCls = (p.onSale && p.salePrice !== '') ? 'lx-prd-price-reg has-sale' : 'lx-prd-price-reg';
                return '<span class="lx-prd-inline-trigger tabular-nums" data-inline-field="regular_price" data-id="' + p.id + '" title="Click để sửa giá bán">' +
                    '<span class="' + regCls + '">' + (p.regularPriceFmt ? esc(p.regularPriceFmt) : '<span style="color:#94a3b8;">Chưa đặt</span>') + '</span>' +
                    '<span class="dashicons dashicons-edit lx-edit-pencil"></span>' +
                '</span>';

            case 'sale_price':
                if (p.isVariable) {
                    return '<span style="color:#94a3b8;font-size:12px;">Theo biến thể</span>';
                }
                return '<span class="lx-prd-inline-trigger tabular-nums" data-inline-field="sale_price" data-id="' + p.id + '" title="Click để sửa giá khuyến mãi">' +
                    (p.salePriceFmt
                        ? '<span class="lx-prd-price-sale">' + esc(p.salePriceFmt) + '</span>' + (p.salePercent > 0 ? '<span class="lx-prd-sale-pct">-' + p.salePercent + '%</span>' : '')
                        : '<span style="color:#94a3b8;">—</span>') +
                    '<span class="dashicons dashicons-edit lx-edit-pencil"></span>' +
                '</span>';

            case 'stock':
                if (p.isVariable) {
                    return '<span class="lx-prd-badge lx-prd-stock-' + esc(p.stockBadge) + ' lx-act-quick-var" data-id="' + p.id + '" style="cursor:pointer;" title="Click để sửa tồn kho biến thể">' +
                        esc(p.stockLabel) + '</span>';
                }
                return '<span class="lx-prd-inline-trigger" data-inline-field="stock_quantity" data-id="' + p.id + '" title="Click để sửa số lượng tồn kho">' +
                    '<span class="lx-prd-badge lx-prd-stock-' + esc(p.stockBadge) + '">' + esc(p.stockLabel) + '</span>' +
                    '<span class="dashicons dashicons-edit lx-edit-pencil"></span>' +
                '</span>';

            case 'categories':
                var catsHtml = p.categories.length
                    ? p.categories.slice(0, 3).map(function (c) { return '<span class="lx-prd-cat-tag">' + esc(c.name) + '</span>'; }).join('') +
                      (p.categories.length > 3 ? '<span class="lx-prd-cat-tag">+' + (p.categories.length - 3) + '</span>' : '')
                    : '<span style="color:#94a3b8;font-size:12px;">Chưa phân loại</span>';
                return '<div class="lx-prd-inline-trigger lx-act-inline-cats" data-id="' + p.id + '" title="Click để chọn nhanh danh mục">' +
                    '<div class="lx-prd-cat-list">' + catsHtml + '</div>' +
                '</div>';

            case 'status':
                return '<button type="button" class="lx-prd-badge lx-prd-status-' + esc(p.status) + ' lx-act-inline-status" data-id="' + p.id + '" style="cursor:pointer;">' +
                    esc(p.statusLabel) + '</button>';

            case 'featured':
                return '<button type="button" class="lx-prd-star-btn lx-act-toggle-featured' + (p.featured ? ' is-featured' : '') + '" data-id="' + p.id + '" title="Bật/tắt sản phẩm nổi bật">' +
                    '<span class="dashicons dashicons-star-' + (p.featured ? 'filled' : 'empty') + '"></span>' +
                '</button>';

            case 'views':
                var vCount = Number(p.views || 0);
                var vCls = vCount >= 100 ? 'is-hot' : (vCount > 0 ? 'is-active' : 'is-zero');
                return '<span class="lx-prd-views-badge ' + vCls + ' tabular-nums" title="' + vCount.toLocaleString('vi-VN') + ' lượt xem">' +
                    '<span class="dashicons dashicons-visibility" aria-hidden="true"></span>' +
                    '<span>' + vCount.toLocaleString('vi-VN') + '</span>' +
                '</span>';

            case 'total_sales':
                var sCount = Number(p.totalSales || 0);
                return '<span class="lx-prd-sales-badge tabular-nums" title="' + sCount.toLocaleString('vi-VN') + ' lượt đã bán">' +
                    '<span class="dashicons dashicons-cart" aria-hidden="true"></span>' +
                    '<span>' + sCount.toLocaleString('vi-VN') + '</span>' +
                '</span>';

            case 'modified':
                return '<span class="tabular-nums" style="color:#64748b;font-size:12px;white-space:nowrap;">' + esc(p.dateModified) + '</span>';
        }
        return '';
    }

    function renderListView(items) {
        var visibleCols = [
            { key: 'image', label: 'Ảnh', sort: '' },
            { key: 'name', label: 'Sản phẩm', sort: 'title' },
            { key: 'price', label: 'Giá', sort: 'price' },
            { key: 'stock', label: 'Tồn kho', sort: 'stock' },
            { key: 'views', label: 'Lượt xem', sort: 'views' },
            { key: 'total_sales', label: 'Lượt đã bán', sort: 'total_sales' }
        ];

        var allChecked = items.length > 0 && items.every(function (it) {
            return state.selectedIds.indexOf(Number(it.id)) !== -1;
        });

        var headHtml = '<tr>' +
            '<th class="lx-prd-col-cb"><input type="checkbox" id="lx-prd-check-all"' + (allChecked ? ' checked' : '') + '></th>' +
            visibleCols.map(function (col) {
                return renderSortHeader(col.key, col.label, col.sort);
            }).join('') +
            '<th class="text-end">Thao tác</th>' +
        '</tr>';

        var rowsHtml = items.map(function (p, idx) {
            var isSel = state.selectedIds.indexOf(Number(p.id)) !== -1;
            var tds = visibleCols.map(function (col) {
                var cls = col.key === 'image' ? ' class="lx-prd-col-image"' : ((col.key === 'views' || col.key === 'total_sales') ? ' class="text-center"' : '');
                return '<td' + cls + '>' + renderCellContent(p, col.key) + '</td>';
            }).join('');

            return '<tr data-id="' + p.id + '" data-idx="' + idx + '" class="' + (isSel ? 'is-selected' : '') + '">' +
                '<td class="lx-prd-col-cb"><input type="checkbox" class="lx-prd-row-cb" value="' + p.id + '" data-idx="' + idx + '"' + (isSel ? ' checked' : '') + '></td>' +
                tds +
                '<td class="text-end">' + renderRowActionsCell(p) + '</td>' +
            '</tr>';
        }).join('');

        return '<div class="lx-prd-table-scroll">' +
            '<table class="lx-prd-table"><thead>' + headHtml + '</thead><tbody>' + rowsHtml + '</tbody></table>' +
        '</div>';
    }

    function renderGridView(items) {
        var html = items.map(function (p, idx) {
            var isSel = state.selectedIds.indexOf(Number(p.id)) !== -1;
            return '<div class="col-12 col-md-6 col-xl-3">' +
                '<div class="lx-prd-grid-card' + (isSel ? ' is-selected' : '') + '" data-id="' + p.id + '">' +
                    '<div class="lx-prd-grid-media">' +
                        '<img src="' + esc(p.thumbUrl) + '" alt="' + esc(p.name) + '" class="lx-act-quick-edit" data-id="' + p.id + '">' +
                        '<div class="lx-prd-grid-top-overlay">' +
                            '<label class="lx-prd-grid-cb-pill"><input type="checkbox" class="lx-prd-row-cb" value="' + p.id + '" data-idx="' + idx + '"' + (isSel ? ' checked' : '') + '></label>' +
                            '<button type="button" class="lx-prd-grid-cb-pill lx-prd-star-btn lx-act-toggle-featured' + (p.featured ? ' is-featured' : '') + '" data-id="' + p.id + '">' +
                                '<span class="dashicons dashicons-star-' + (p.featured ? 'filled' : 'empty') + '"></span>' +
                            '</button>' +
                        '</div>' +
                    '</div>' +
                    '<div class="lx-prd-grid-body">' +
                        '<div class="d-flex align-items-center justify-content-between gap-2">' +
                            '<span class="lx-prd-badge lx-prd-status-' + esc(p.status) + '">' + esc(p.statusLabel) + '</span>' +
                            '<span class="lx-prd-badge lx-prd-stock-' + esc(p.stockBadge) + '">' + esc(p.stockLabel) + '</span>' +
                        '</div>' +
                        '<div class="lx-prd-grid-title lx-act-quick-edit" data-id="' + p.id + '">' + esc(p.name) + '</div>' +
                        '<div style="font-size:11.5px;color:#64748b;" class="tabular-nums">#' + p.id + (p.sku ? ' · SKU: ' + esc(p.sku) : '') + ' · <span class="dashicons dashicons-visibility" style="font-size:13px;width:13px;height:13px;line-height:13px;vertical-align:-2px;"></span> ' + Number(p.views || 0).toLocaleString('vi-VN') + ' · <span class="dashicons dashicons-cart" style="font-size:13px;width:13px;height:13px;line-height:13px;vertical-align:-2px;"></span> ' + Number(p.totalSales || 0).toLocaleString('vi-VN') + '</div>' +
                        '<div class="d-flex align-items-center gap-2 tabular-nums" style="margin-top:auto;padding-top:4px;">' +
                            (p.salePriceFmt
                                ? '<span class="lx-prd-price-sale">' + esc(p.salePriceFmt) + '</span><span class="lx-prd-price-reg has-sale" style="font-size:12px;">' + esc(p.regularPriceFmt) + '</span>'
                                : '<span class="lx-prd-price-reg">' + (p.regularPriceFmt ? esc(p.regularPriceFmt) : 'Chưa đặt giá') + '</span>') +
                        '</div>' +
                    '</div>' +
                    '<div class="lx-prd-grid-foot">' +
                        renderRowActionsCell(p) +
                    '</div>' +
                '</div>' +
            '</div>';
        }).join('');

        return '<div class="lx-prd-grid-wrap"><div class="row g-3">' + html + '</div></div>';
    }

    /* ======================================================================
       Pagination Rendering
       ====================================================================== */
    function renderPagination() {
        var l = state.list || {};
        var page = Number(l.page || 1);
        var totalPages = Number(l.totalPages || 1);
        var perPage = Number(l.perPage || state.filters.per_page || 20);

        var perOptions = [10, 20, 50, 100].map(function (n) {
            return '<option value="' + n + '"' + (perPage === n ? ' selected' : '') + '>' + n + ' / trang</option>';
        }).join('');

        var pageBtns = '<button type="button" class="lx-prd-page-btn" data-page="' + (page - 1) + '"' + (page <= 1 ? ' disabled' : '') + '>&lsaquo;</button>';
        var startP = Math.max(1, page - 2);
        var endP = Math.min(totalPages, page + 2);
        if (startP > 1) {
            pageBtns += '<button type="button" class="lx-prd-page-btn" data-page="1">1</button>';
            if (startP > 2) {
                pageBtns += '<span style="padding:0 4px;color:#94a3b8;">…</span>';
            }
        }
        for (var i = startP; i <= endP; i++) {
            pageBtns += '<button type="button" class="lx-prd-page-btn' + (i === page ? ' is-active' : '') + '" data-page="' + i + '">' + i + '</button>';
        }
        if (endP < totalPages) {
            if (endP < totalPages - 1) {
                pageBtns += '<span style="padding:0 4px;color:#94a3b8;">…</span>';
            }
            pageBtns += '<button type="button" class="lx-prd-page-btn" data-page="' + totalPages + '">' + totalPages + '</button>';
        }
        pageBtns += '<button type="button" class="lx-prd-page-btn" data-page="' + (page + 1) + '"' + (page >= totalPages ? ' disabled' : '') + '>&rsaquo;</button>';

        $('#lx-prd-pagination-bar').html(
            '<div class="d-flex align-items-center gap-2">' +
                '<span style="font-size:12px;color:#64748b;">Hiển thị</span>' +
                '<select id="lx-prd-per-page" class="form-select" style="width:auto;height:30px;font-size:12px;">' + perOptions + '</select>' +
            '</div>' +
            '<div class="d-flex align-items-center gap-2">' +
                '<span style="font-size:12px;color:#64748b;">Trang ' + page + ' / ' + totalPages + '</span>' +
                '<div class="lx-prd-page-btns">' + pageBtns + '</div>' +
            '</div>'
        );
    }

    /* ======================================================================
       Inline Editing Implementation
       ====================================================================== */
    function commitInlineUpdate(productId, field, value, onSuccess, onError) {
        $.post(cfg.ajaxUrl, {
            action: 'lx_prd_inline_update',
            security: cfg.nonce,
            product_id: productId,
            field: field,
            value: value
        }).done(function (res) {
            if (res && res.success && res.data) {
                replaceProductInList(res.data.product);
                if (res.data.stats) {
                    state.stats = res.data.stats;
                    renderKPIs();
                }
                showToast(cfg.i18n.saved, 'success');
                if (typeof onSuccess === 'function') {
                    onSuccess(res.data.product);
                }
            } else {
                var msg = (res && res.data && res.data.message) ? res.data.message : cfg.i18n.errorGeneric;
                showToast(msg, 'error');
                if (typeof onError === 'function') {
                    onError(msg);
                }
            }
        }).fail(function () {
            showToast(cfg.i18n.errorGeneric, 'error');
            if (typeof onError === 'function') {
                onError(cfg.i18n.errorGeneric);
            }
        });
    }

    function startInlineCellEdit($trigger) {
        if (state.inlineActive) {
            return;
        }
        var pid = Number($trigger.attr('data-id'));
        var field = $trigger.attr('data-inline-field');
        var prod = findProductById(pid);
        if (!prod || !prod.canEdit) {
            return;
        }

        var oldHtml = $trigger.html();
        var oldVal = '';
        var inputType = 'text';

        if (field === 'name') {
            oldVal = prod.name || '';
        } else if (field === 'sku') {
            oldVal = prod.sku || '';
        } else if (field === 'regular_price') {
            oldVal = prod.regularPrice || '';
            inputType = 'number';
        } else if (field === 'sale_price') {
            oldVal = prod.salePrice || '';
            inputType = 'number';
        } else if (field === 'stock_quantity') {
            oldVal = prod.stockQuantity !== null ? String(prod.stockQuantity) : '';
            inputType = 'number';
        }

        var $input = $('<input type="' + inputType + '"' + (inputType === 'number' ? ' step="any"' : '') + ' class="lx-prd-inline-input">').val(oldVal);
        $trigger.html('').append($input);
        $input.focus().select();

        var finished = false;
        state.inlineActive = true;

        function cancel() {
            if (finished) {
                return;
            }
            finished = true;
            state.inlineActive = null;
            $trigger.html(oldHtml);
        }

        function save() {
            if (finished) {
                return;
            }
            var newVal = $.trim($input.val());
            if (newVal === $.trim(String(oldVal))) {
                cancel();
                return;
            }
            finished = true;
            state.inlineActive = null;
            $trigger.addClass('lx-prd-cell-saving');

            commitInlineUpdate(pid, field, newVal, function () {
                $trigger.removeClass('lx-prd-cell-saving');
                renderWorkspaceBody();
            }, function () {
                $trigger.removeClass('lx-prd-cell-saving').html(oldHtml);
            });
        }

        $input.on('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                save();
            } else if (e.key === 'Escape') {
                e.preventDefault();
                cancel();
            }
        });

        $input.on('blur', function () {
            setTimeout(save, 80);
        });
    }

    /* ======================================================================
       Bulk Actions Bar + Preview & Execute Modal
       ====================================================================== */
    function renderBulkBar() {
        var $bar = $('#lx-prd-bulk-bar');
        var count = state.selectedIds.length;
        if (!count) {
            $bar.removeClass('is-visible').html('');
            return;
        }

        var isTrashView = state.filters.status === 'trash';
        var optionsHtml = isTrashView
            ? '<option value="">-- Chọn thao tác --</option>' +
              '<option value="restore">Khôi phục sản phẩm</option>' +
              '<option value="delete_perm">Xóa vĩnh viễn</option>'
            : '<option value="">-- Chọn thao tác hàng loạt --</option>' +
              (cfg.canEditOrders ? '<option value="add_to_pos_cart">Thêm vào giỏ hàng</option>' : '') +
              '<option value="set_status">Thay đổi trạng thái</option>' +
              '<option value="set_categories">Thay đổi danh mục</option>' +
              '<option value="set_price">Cập nhật giá cố định</option>' +
              '<option value="adjust_price">Tăng / Giảm giá (% hoặc đ)</option>' +
              '<option value="set_stock">Cập nhật tồn kho</option>' +
              '<option value="set_featured">Đánh dấu / Bỏ nổi bật</option>' +
              '<option value="duplicate">Nhân bản hàng loạt</option>' +
              '<option value="trash">Chuyển vào thùng rác</option>';

        $bar.html(
            '<span class="lx-prd-bulk-count">Đã chọn ' + count + ' sản phẩm</span>' +
            '<select id="lx-prd-bulk-action" class="form-select">' + optionsHtml + '</select>' +
            '<span id="lx-prd-bulk-params" class="d-flex flex-wrap align-items-center gap-2"></span>' +
            '<button type="button" class="btn btn-sm btn-primary" id="lx-prd-bulk-preview-btn" disabled>Xem trước & Áp dụng</button>' +
            '<button type="button" class="btn btn-sm btn-outline-secondary" id="lx-prd-bulk-clear-btn">Bỏ chọn</button>'
        ).addClass('is-visible');
    }

    function renderBulkParams(action) {
        var $params = $('#lx-prd-bulk-params');
        var $btn = $('#lx-prd-bulk-preview-btn');
        if (!action) {
            $params.html('');
            $btn.text('Xem trước & Áp dụng').prop('disabled', true);
            return;
        }
        $btn.prop('disabled', false);
        $btn.text(action === 'add_to_pos_cart' ? 'Thêm vào giỏ hàng' : 'Xem trước & Áp dụng');

        if (action === 'add_to_pos_cart') {
            $params.html('');
            return;
        }

        if (action === 'set_status') {
            $params.html(
                '<select id="lx-bp-status" class="form-select">' +
                    '<option value="publish">Đang kinh doanh</option>' +
                    '<option value="draft">Bản nháp</option>' +
                    '<option value="pending">Chờ duyệt</option>' +
                    '<option value="private">Riêng tư</option>' +
                '</select>'
            );
        } else if (action === 'set_categories') {
            var catOpts = (cfg.categories || []).map(function (c) {
                var indent = c.depth > 0 ? Array(c.depth + 1).join('— ') : '';
                return '<option value="' + c.id + '">' + esc(indent + c.name) + '</option>';
            }).join('');
            $params.html(
                '<select id="lx-bp-cat-mode" class="form-select">' +
                    '<option value="add">Thêm vào danh mục</option>' +
                    '<option value="replace">Thay thế toàn bộ</option>' +
                    '<option value="remove">Gỡ khỏi danh mục</option>' +
                '</select>' +
                '<select id="lx-bp-cat-id" class="form-select">' + catOpts + '</select>'
            );
        } else if (action === 'set_price') {
            $params.html(
                '<select id="lx-bp-price-target" class="form-select">' +
                    '<option value="regular_price">Đặt giá bán mới</option>' +
                    '<option value="sale_price">Đặt giá KM mới</option>' +
                    '<option value="clear_sale">Xóa toàn bộ giá KM</option>' +
                '</select>' +
                '<input type="number" step="any" min="0" id="lx-bp-price-val" class="form-control" placeholder="Nhập số tiền...">'
            );
        } else if (action === 'adjust_price') {
            $params.html(
                '<select id="lx-bp-adj-target" class="form-select"><option value="regular_price">Giá bán</option><option value="sale_price">Giá KM</option></select>' +
                '<select id="lx-bp-adj-dir" class="form-select"><option value="increase">Tăng</option><option value="decrease">Giảm</option></select>' +
                '<input type="number" step="any" min="0" id="lx-bp-adj-val" class="form-control" placeholder="Giá trị..." style="width:95px !important;min-width:95px !important;">' +
                '<select id="lx-bp-adj-unit" class="form-select" style="min-width:85px !important;"><option value="percent">%</option><option value="fixed">VNĐ</option></select>' +
                '<label style="font-size:11.5px;display:inline-flex;align-items:center;gap:4px;"><input type="checkbox" id="lx-bp-adj-round" checked> Làm tròn nghìn</label>'
            );
        } else if (action === 'set_stock') {
            $params.html(
                '<select id="lx-bp-stock-mode" class="form-select">' +
                    '<option value="set_qty">Đặt số lượng</option>' +
                    '<option value="add_qty">Cộng thêm kho</option>' +
                    '<option value="sub_qty">Trừ bớt kho</option>' +
                    '<option value="status_only">Đổi trạng thái kho</option>' +
                '</select>' +
                '<input type="number" min="0" id="lx-bp-stock-qty" class="form-control" placeholder="Số lượng..." style="width:95px !important;min-width:95px !important;">' +
                '<select id="lx-bp-stock-status" class="form-select" style="display:none;">' +
                    '<option value="instock">Còn hàng</option>' +
                    '<option value="outofstock">Hết hàng</option>' +
                    '<option value="onbackorder">Cho đặt trước</option>' +
                '</select>'
            );
        } else if (action === 'set_featured') {
            $params.html(
                '<select id="lx-bp-featured" class="form-select">' +
                    '<option value="1">Đánh dấu nổi bật</option>' +
                    '<option value="0">Bỏ đánh dấu nổi bật</option>' +
                '</select>'
            );
        } else {
            $params.html('');
        }
    }

    function collectBulkPayload(action) {
        if (action === 'set_status') {
            return { status: $('#lx-bp-status').val() };
        }
        if (action === 'set_categories') {
            return { catMode: $('#lx-bp-cat-mode').val(), categoryIds: [Number($('#lx-bp-cat-id').val() || 0)] };
        }
        if (action === 'set_price') {
            return { priceTarget: $('#lx-bp-price-target').val(), priceValue: $('#lx-bp-price-val').val() };
        }
        if (action === 'adjust_price') {
            return {
                adjustTarget: $('#lx-bp-adj-target').val(),
                adjustDir: $('#lx-bp-adj-dir').val(),
                adjustUnit: $('#lx-bp-adj-unit').val(),
                adjustValue: $('#lx-bp-adj-val').val(),
                roundThousand: $('#lx-bp-adj-round').is(':checked') ? 1 : 0
            };
        }
        if (action === 'set_stock') {
            return {
                stockMode: $('#lx-bp-stock-mode').val(),
                stockQty: $('#lx-bp-stock-qty').val(),
                stockStatus: $('#lx-bp-stock-status').val()
            };
        }
        if (action === 'set_featured') {
            return { featured: $('#lx-bp-featured').val() === '1' ? 1 : 0 };
        }
        return {};
    }

    function openBulkPreviewModal() {
        var action = $('#lx-prd-bulk-action').val();
        if (!action || !state.selectedIds.length) {
            return;
        }
        if (action === 'add_to_pos_cart') {
            handleBulkAddToPosCart(state.selectedIds.slice(), true);
            return;
        }
        var payload = collectBulkPayload(action);
        state.bulkPreviewPayload = { action: action, payload: payload, productIds: state.selectedIds.slice() };

        $('#lx-prd-bulk-modal-title').text('Xác nhận thao tác hàng loạt');
        $('#lx-prd-bulk-confirm-btn').text('Xác nhận áp dụng').prop('disabled', true);
        $('#lx-prd-bulk-modal').addClass('is-open').attr('aria-hidden', 'false');
        $('#lx-prd-bulk-modal-body').html('<div class="lx-prd-state-box"><span class="spinner is-active" style="float:none;"></span><p>Đang tính toán phạm vi thay đổi...</p></div>');

        $.post(cfg.ajaxUrl, {
            action: 'lx_prd_bulk_preview',
            security: cfg.nonce,
            product_ids: state.selectedIds,
            bulk_action: action,
            payload: payload
        }).done(function (res) {
            if (!res || !res.success) {
                $('#lx-prd-bulk-modal-body').html('<p style="color:#be123c;">' + esc((res && res.data && res.data.message) ? res.data.message : cfg.i18n.errorGeneric) + '</p>');
                return;
            }
            var d = res.data;
            $('#lx-prd-bulk-confirm-btn').prop('disabled', d.affectedCount === 0);

            var rowsHtml = (d.rows || []).map(function (r) {
                return '<tr>' +
                    '<td><strong>#' + r.id + '</strong> ' + esc(r.name) + (r.sku ? '<div style="font-size:11px;color:#64748b;">SKU: ' + esc(r.sku) + '</div>' : '') + '</td>' +
                    '<td>' + esc(r.before) + '</td>' +
                    '<td>' + (r.willSkip ? '<span style="color:#b45309;">Bỏ qua (' + esc(r.skipReason) + ')</span>' : '<strong style="color:#047857;">' + esc(r.after) + '</strong>') + '</td>' +
                '</tr>';
            }).join('');

            $('#lx-prd-bulk-modal-body').html(
                '<div class="lx-prd-form-card">' +
                    '<div>Tổng sản phẩm chọn: <strong>' + d.totalSelected + '</strong> · Áp dụng hợp lệ: <strong style="color:#047857;">' + d.affectedCount + '</strong> · Bỏ qua: <strong style="color:#b45309;">' + d.skippedCount + '</strong></div>' +
                    (d.totalSelected > 25 ? '<div style="font-size:12px;color:#64748b;margin-top:4px;">Hiển thị xem trước 25 sản phẩm đầu tiên.</div>' : '') +
                '</div>' +
                '<div class="lx-prd-table-scroll" style="max-height:45vh;overflow-y:auto;">' +
                    '<table class="lx-prd-table"><thead><tr><th>Sản phẩm</th><th>Hiện tại</th><th>Sau khi áp dụng</th></tr></thead><tbody>' + rowsHtml + '</tbody></table>' +
                '</div>'
            );
        }).fail(function () {
            $('#lx-prd-bulk-modal-body').html('<p style="color:#be123c;">' + esc(cfg.i18n.errorGeneric) + '</p>');
        });
    }

    function executeConfirmedBulk() {
        var bp = state.bulkPreviewPayload;
        if (!bp) {
            return;
        }
        if (bp.action === 'add_to_pos_cart') {
            executeBulkAddToPosCart(bp);
            return;
        }
        var $btn = $('#lx-prd-bulk-confirm-btn');
        $btn.prop('disabled', true).text('Đang xử lý...');

        $.post(cfg.ajaxUrl, {
            action: 'lx_prd_bulk_execute',
            security: cfg.nonce,
            product_ids: bp.productIds,
            bulk_action: bp.action,
            payload: bp.payload
        }).done(function (res) {
            $btn.prop('disabled', false).text('Xác nhận áp dụng');
            $('#lx-prd-bulk-modal').removeClass('is-open').attr('aria-hidden', 'true');

            if (res && res.success) {
                var d = res.data;
                showToast('Đã cập nhật ' + d.updatedCount + ' sản phẩm' + (d.skippedCount ? ' (bỏ qua ' + d.skippedCount + ')' : '') + '.', 'success');
                state.selectedIds = [];
                if (d.stats) {
                    state.stats = d.stats;
                }
                fetchProducts(true);
            } else {
                showToast((res && res.data && res.data.message) ? res.data.message : cfg.i18n.errorGeneric, 'error');
            }
        }).fail(function () {
            $btn.prop('disabled', false).text('Xác nhận áp dụng');
            showToast(cfg.i18n.errorGeneric, 'error');
        });
    }

    /* ======================================================================
       Advanced Filter Offcanvas + Saved Presets
       ====================================================================== */
    function openAdvancedFiltersDrawer() {
        var f = state.filters;
        var catOpts = '<option value="0">Tất cả danh mục</option>' + (cfg.categories || []).map(function (c) {
            var indent = c.depth > 0 ? Array(c.depth + 1).join('— ') : '';
            return '<option value="' + c.id + '"' + (Number(f.category) === c.id ? ' selected' : '') + '>' + esc(indent + c.name) + '</option>';
        }).join('');

        var brandField = cfg.hasBrands
            ? '<div class="col-12 col-md-6"><label class="lx-prd-form-label">Thương hiệu</label><select id="lx-af-brand" class="form-select"><option value="0">Tất cả thương hiệu</option>' +
              (cfg.brands || []).map(function (b) { return '<option value="' + b.id + '"' + (Number(f.brand) === b.id ? ' selected' : '') + '>' + esc(b.name) + '</option>'; }).join('') +
              '</select></div>'
            : '';

        var typeOpts = '<option value="">Tất cả loại sản phẩm</option>' + Object.keys(cfg.productTypes || {}).map(function (k) {
            return '<option value="' + k + '"' + (f.product_type === k ? ' selected' : '') + '>' + esc(cfg.productTypes[k]) + '</option>';
        }).join('');

        var html = '' +
            '<div class="lx-prd-form-card">' +
                '<label class="lx-prd-form-label">Cách kết hợp điều kiện nâng cao</label>' +
                '<div class="d-flex gap-3">' +
                    '<label><input type="radio" name="lx_af_logic" value="AND"' + (f.filter_logic !== 'OR' ? ' checked' : '') + '> <strong>AND</strong> (Khớp tất cả)</label>' +
                    '<label><input type="radio" name="lx_af_logic" value="OR"' + (f.filter_logic === 'OR' ? ' checked' : '') + '> <strong>OR</strong> (Khớp ít nhất 1)</label>' +
                '</div>' +
            '</div>' +
            '<div class="lx-prd-form-card"><div class="row g-2">' +
                '<div class="col-12 col-md-6"><label class="lx-prd-form-label">Danh mục</label><select id="lx-af-cat" class="form-select">' + catOpts + '</select></div>' +
                brandField +
                '<div class="col-12 col-md-6"><label class="lx-prd-form-label">Loại sản phẩm</label><select id="lx-af-type" class="form-select">' + typeOpts + '</select></div>' +
            '</div></div>' +
            '<div class="lx-prd-form-card"><div class="row g-2">' +
                '<div class="col-6"><label class="lx-prd-form-label">Giá từ</label><input type="number" min="0" id="lx-af-pmin" class="form-control" value="' + esc(f.price_min) + '" placeholder="0"></div>' +
                '<div class="col-6"><label class="lx-prd-form-label">Giá đến</label><input type="number" min="0" id="lx-af-pmax" class="form-control" value="' + esc(f.price_max) + '" placeholder="Không giới hạn"></div>' +
                '<div class="col-6"><label class="lx-prd-form-label">Tồn kho từ</label><input type="number" min="0" id="lx-af-smin" class="form-control" value="' + esc(f.stock_min) + '" placeholder="0"></div>' +
                '<div class="col-6"><label class="lx-prd-form-label">Tồn kho đến</label><input type="number" min="0" id="lx-af-smax" class="form-control" value="' + esc(f.stock_max) + '" placeholder="Không giới hạn"></div>' +
            '</div></div>' +
            '<div class="lx-prd-form-card"><div class="row g-2">' +
                '<div class="col-12 col-md-4"><label class="lx-prd-form-label">Ảnh đại diện</label><select id="lx-af-img" class="form-select"><option value="">Tất cả</option><option value="yes"' + (f.has_image === 'yes' ? ' selected' : '') + '>Đã có ảnh</option><option value="no"' + (f.has_image === 'no' ? ' selected' : '') + '>Chưa có ảnh</option></select></div>' +
                '<div class="col-12 col-md-4"><label class="lx-prd-form-label">Mô tả</label><select id="lx-af-desc" class="form-select"><option value="">Tất cả</option><option value="yes"' + (f.has_desc === 'yes' ? ' selected' : '') + '>Đã có mô tả</option><option value="no"' + (f.has_desc === 'no' ? ' selected' : '') + '>Chưa có mô tả</option></select></div>' +
                '<div class="col-12 col-md-4"><label class="lx-prd-form-label">Mã SKU</label><select id="lx-af-sku" class="form-select"><option value="">Tất cả</option><option value="yes"' + (f.has_sku === 'yes' ? ' selected' : '') + '>Đã có SKU</option><option value="no"' + (f.has_sku === 'no' ? ' selected' : '') + '>Chưa có SKU</option></select></div>' +
            '</div></div>' +
            '<div class="lx-prd-form-card"><div class="row g-2">' +
                '<div class="col-6"><label class="lx-prd-form-label">Ngày tạo từ</label><input type="date" id="lx-af-cfrom" class="form-control" value="' + esc(f.created_from) + '"></div>' +
                '<div class="col-6"><label class="lx-prd-form-label">Ngày tạo đến</label><input type="date" id="lx-af-cto" class="form-control" value="' + esc(f.created_to) + '"></div>' +
                '<div class="col-6"><label class="lx-prd-form-label">Cập nhật từ</label><input type="date" id="lx-af-mfrom" class="form-control" value="' + esc(f.modified_from) + '"></div>' +
                '<div class="col-6"><label class="lx-prd-form-label">Cập nhật đến</label><input type="date" id="lx-af-mto" class="form-control" value="' + esc(f.modified_to) + '"></div>' +
            '</div></div>';

        $('#lx-prd-adv-body').html(html);
        $('#lx-prd-filter-drawer').addClass('is-open').attr('aria-hidden', 'false');
    }

    function applyAdvancedFiltersFromDrawer() {
        state.filters.filter_logic = $('input[name="lx_af_logic"]:checked').val() || 'AND';
        state.filters.category = Number($('#lx-af-cat').val() || 0);
        state.filters.brand = $('#lx-af-brand').length ? Number($('#lx-af-brand').val() || 0) : 0;
        state.filters.product_type = $('#lx-af-type').val() || '';
        state.filters.price_min = $('#lx-af-pmin').val();
        state.filters.price_max = $('#lx-af-pmax').val();
        state.filters.stock_min = $('#lx-af-smin').val();
        state.filters.stock_max = $('#lx-af-smax').val();
        state.filters.has_image = $('#lx-af-img').val();
        state.filters.has_desc = $('#lx-af-desc').val();
        state.filters.has_sku = $('#lx-af-sku').val();
        state.filters.created_from = $('#lx-af-cfrom').val();
        state.filters.created_to = $('#lx-af-cto').val();
        state.filters.modified_from = $('#lx-af-mfrom').val();
        state.filters.modified_to = $('#lx-af-mto').val();
        state.filters.page = 1;

        $('#lx-prd-filter-drawer').removeClass('is-open').attr('aria-hidden', 'true');
        fetchProducts(false);
    }

    /* ======================================================================
       Quick Edit Drawer (General, Pricing & Stock, Variations)
       ====================================================================== */
    function openQuickEditDrawer(productId, initialTab) {
        destroyQuickEditEditors();
        state.drawer.open = true;
        state.drawer.productId = Number(productId);
        state.drawer.tab = initialTab || 'general';
        state.drawer.loading = true;
        state.drawer.data = null;

        $('#lx-prd-edit-drawer').addClass('is-open').attr('aria-hidden', 'false');
        $('#lx-prd-drawer-title').text('Đang tải #' + productId + '...');
        $('#lx-prd-drawer-tabs').html('');
        $('#lx-prd-drawer-body').html('<div class="lx-prd-state-box"><span class="spinner is-active" style="float:none;"></span><p>Đang tải chi tiết sản phẩm...</p></div>');

        updateDrawerPrevNextButtons();

        $.post(cfg.ajaxUrl, {
            action: 'lx_prd_get_detail',
            security: cfg.nonce,
            product_id: productId
        }).done(function (res) {
            state.drawer.loading = false;
            if (!res || !res.success || !res.data || !res.data.product) {
                $('#lx-prd-drawer-body').html('<p style="color:#be123c;">' + esc((res && res.data && res.data.message) ? res.data.message : cfg.i18n.errorGeneric) + '</p>');
                return;
            }
            state.drawer.data = res.data.product;
            renderQuickEditDrawer();
        }).fail(function () {
            state.drawer.loading = false;
            $('#lx-prd-drawer-body').html('<p style="color:#be123c;">' + esc(cfg.i18n.errorGeneric) + '</p>');
        });
    }

    function updateDrawerPrevNextButtons() {
        var idx = -1;
        for (var i = 0; i < state.list.items.length; i++) {
            if (Number(state.list.items[i].id) === Number(state.drawer.productId)) {
                idx = i;
                break;
            }
        }
        $('#lx-prd-drawer-prev').prop('disabled', idx <= 0).attr('data-target-id', idx > 0 ? state.list.items[idx - 1].id : 0);
        $('#lx-prd-drawer-next').prop('disabled', idx < 0 || idx >= state.list.items.length - 1).attr('data-target-id', (idx >= 0 && idx < state.list.items.length - 1) ? state.list.items[idx + 1].id : 0);
    }

    function renderQuickEditDrawer() {
        var d = state.drawer.data;
        if (!d) {
            return;
        }

        $('#lx-prd-drawer-title').text('#' + d.id + ' — ' + d.name);
        $('#lx-prd-drawer-links').html(
            (cfg.canEditOrders ? '<button type="button" class="btn btn-sm btn-soft-success lx-act-sell-now" data-id="' + d.id + '">Bán ngay (POS)</button>' : '') +
            '<a href="' + esc(d.viewUrl) + '" target="_blank" class="btn btn-sm btn-outline-secondary">Xem ngoài web</a>' +
            '<a href="' + esc(d.editUrl) + '" class="btn btn-sm btn-outline-secondary">Sửa đầy đủ</a>'
        );

        var tabs = [
            { key: 'general', label: 'Thông tin chung' },
            { key: 'pricing', label: 'Giá & Kho hàng' }
        ];
        if (d.isVariable) {
            tabs.push({ key: 'variations', label: 'Biến thể (' + (d.variations ? d.variations.length : 0) + ')' });
        }

        $('#lx-prd-drawer-tabs').html(tabs.map(function (t) {
            return '<button type="button" class="lx-prd-drawer-tab' + (state.drawer.tab === t.key ? ' is-active' : '') + '" data-dtab="' + t.key + '">' + esc(t.label) + '</button>';
        }).join(''));

        var catBoxes = (cfg.categories || []).map(function (c) {
            var checked = (d.categoryIds || []).indexOf(c.id) !== -1 ? ' checked' : '';
            var pad = c.depth * 14;
            return '<label class="lx-prd-cat-pop-opt" style="padding-left:' + (6 + pad) + 'px;"><input type="checkbox" class="lx-qd-cat-cb" value="' + c.id + '"' + checked + '> <span>' + esc(c.name) + '</span></label>';
        }).join('');

        var brandSection = cfg.hasBrands
            ? '<div class="lx-prd-form-card"><label class="lx-prd-form-label">Thương hiệu</label><div class="lx-prd-cat-pop-list">' +
              (cfg.brands || []).map(function (b) {
                  var chk = (d.brandIds || []).indexOf(b.id) !== -1 ? ' checked' : '';
                  return '<label class="lx-prd-cat-pop-opt"><input type="checkbox" class="lx-qd-brand-cb" value="' + b.id + '"' + chk + '> <span>' + esc(b.name) + '</span></label>';
              }).join('') +
              '</div></div>'
            : '';

        var generalHtml = '' +
            '<div class="lx-prd-dtab-pane" data-pane="general"' + (state.drawer.tab !== 'general' ? ' style="display:none;"' : '') + '>' +
                '<div class="lx-prd-form-card d-flex align-items-center gap-3">' +
                    '<img src="' + esc(d.thumbUrl) + '" id="lx-qd-thumb-preview" style="width:72px;height:72px;border-radius:10px;object-fit:cover;border:1px solid #e2e8f0;">' +
                    '<input type="hidden" id="lx-qd-image-id" value="' + esc(d.imageId) + '">' +
                    '<div class="d-flex flex-wrap gap-2">' +
                        '<button type="button" class="btn btn-sm btn-soft-primary" id="lx-qd-pick-image">Chọn ảnh đại diện</button>' +
                        '<button type="button" class="btn btn-sm btn-outline-secondary" id="lx-qd-clear-image">Xóa ảnh</button>' +
                    '</div>' +
                '</div>' +
                '<div class="lx-prd-form-card"><div class="row g-2">' +
                    '<div class="col-12"><label class="lx-prd-form-label">Tên sản phẩm</label><input type="text" id="lx-qd-name" class="form-control" value="' + esc(d.name) + '"></div>' +
                    '<div class="col-12 col-md-6"><label class="lx-prd-form-label">Đường dẫn (Slug)</label><input type="text" id="lx-qd-slug" class="form-control" value="' + esc(d.slug) + '"></div>' +
                    '<div class="col-12 col-md-6"><label class="lx-prd-form-label">Trạng thái</label><select id="lx-qd-status" class="form-select">' +
                        '<option value="publish"' + (d.status === 'publish' ? ' selected' : '') + '>Đang kinh doanh</option>' +
                        '<option value="draft"' + (d.status === 'draft' ? ' selected' : '') + '>Bản nháp</option>' +
                        '<option value="pending"' + (d.status === 'pending' ? ' selected' : '') + '>Chờ duyệt</option>' +
                        '<option value="private"' + (d.status === 'private' ? ' selected' : '') + '>Riêng tư</option>' +
                    '</select></div>' +
                    '<div class="col-6"><label class="lx-prd-form-label">Mã SKU</label><input type="text" id="lx-qd-sku" class="form-control" value="' + esc(d.sku) + '"></div>' +
                    '<div class="col-6"><label class="lx-prd-form-label">Barcode / GTIN</label><input type="text" id="lx-qd-barcode" class="form-control" value="' + esc(d.barcode) + '"></div>' +
                    '<div class="col-12"><label style="display:inline-flex;align-items:center;gap:6px;font-weight:600;font-size:12.5px;"><input type="checkbox" id="lx-qd-featured"' + (d.featured ? ' checked' : '') + '> Sản phẩm nổi bật</label></div>' +
                '</div></div>' +
                '<div class="lx-prd-form-card"><label class="lx-prd-form-label">Danh mục sản phẩm</label><div class="lx-prd-cat-pop-list">' + catBoxes + '</div></div>' +
                brandSection +
                '<div class="lx-prd-form-card"><div class="row g-2">' +
                    '<div class="col-12 lx-prd-editor-wrap"><label class="lx-prd-form-label" for="lx-qd-short-desc">Mô tả ngắn</label><textarea id="lx-qd-short-desc" rows="5" class="form-control"></textarea></div>' +
                    '<div class="col-12 lx-prd-editor-wrap"><label class="lx-prd-form-label" for="lx-qd-desc">Mô tả chi tiết</label><textarea id="lx-qd-desc" rows="8" class="form-control"></textarea></div>' +
                '</div></div>' +
            '</div>';

        var pricingHtml = '' +
            '<div class="lx-prd-dtab-pane" data-pane="pricing"' + (state.drawer.tab !== 'pricing' ? ' style="display:none;"' : '') + '>' +
                (!d.isVariable ? (
                    '<div class="lx-prd-form-card"><div class="row g-2">' +
                        '<div class="col-6"><label class="lx-prd-form-label">Giá bán thường</label><input type="number" step="any" min="0" id="lx-qd-reg-price" class="form-control" value="' + esc(d.regularPrice) + '"></div>' +
                        '<div class="col-6"><label class="lx-prd-form-label">Giá khuyến mãi</label><input type="number" step="any" min="0" id="lx-qd-sale-price" class="form-control" value="' + esc(d.salePrice) + '"></div>' +
                        '<div class="col-6"><label class="lx-prd-form-label">Sale từ ngày</label><input type="date" id="lx-qd-sale-from" class="form-control" value="' + esc(d.saleFrom || '') + '"></div>' +
                        '<div class="col-6"><label class="lx-prd-form-label">Sale đến ngày</label><input type="date" id="lx-qd-sale-to" class="form-control" value="' + esc(d.saleTo || '') + '"></div>' +
                    '</div></div>'
                ) : '<div class="lx-prd-form-card"><p style="margin:0;color:#64748b;">Sản phẩm biến thể quản lý giá ở tab <strong>Biến thể</strong>.</p></div>') +
                '<div class="lx-prd-form-card"><div class="row g-2">' +
                    '<div class="col-12"><label style="display:inline-flex;align-items:center;gap:6px;font-weight:600;font-size:12.5px;"><input type="checkbox" id="lx-qd-manage-stock"' + (d.manageStock ? ' checked' : '') + '> Theo dõi số lượng tồn kho</label></div>' +
                    '<div class="col-6"><label class="lx-prd-form-label">Số lượng tồn kho</label><input type="number" id="lx-qd-stock-qty" class="form-control" value="' + (d.stockQuantity !== null ? d.stockQuantity : '') + '"></div>' +
                    '<div class="col-6"><label class="lx-prd-form-label">Ngưỡng báo sắp hết</label><input type="number" min="0" id="lx-qd-low-stock" class="form-control" value="' + esc(d.lowStockAmount || '') + '" placeholder="' + esc(cfg.lowStockThreshold || 2) + '"></div>' +
                    '<div class="col-6"><label class="lx-prd-form-label">Trạng thái kho</label><select id="lx-qd-stock-status" class="form-select">' +
                        '<option value="instock"' + (d.stockStatus === 'instock' ? ' selected' : '') + '>Còn hàng</option>' +
                        '<option value="outofstock"' + (d.stockStatus === 'outofstock' ? ' selected' : '') + '>Hết hàng</option>' +
                        '<option value="onbackorder"' + (d.stockStatus === 'onbackorder' ? ' selected' : '') + '>Cho đặt trước</option>' +
                    '</select></div>' +
                    '<div class="col-6"><label class="lx-prd-form-label">Đặt hàng trước (Backorders)</label><select id="lx-qd-backorders" class="form-select">' +
                        '<option value="no"' + (d.backorders === 'no' ? ' selected' : '') + '>Không cho phép</option>' +
                        '<option value="notify"' + (d.backorders === 'notify' ? ' selected' : '') + '>Cho phép (Thông báo khách)</option>' +
                        '<option value="yes"' + (d.backorders === 'yes' ? ' selected' : '') + '>Cho phép</option>' +
                    '</select></div>' +
                '</div></div>' +
            '</div>';

        var varsHtml = '';
        if (d.isVariable) {
            var vRows = (d.variations || []).map(function (v) {
                return '<div class="lx-prd-form-card lx-qd-var-row" data-var-id="' + v.id + '">' +
                    '<div class="d-flex align-items-center gap-2" style="margin-bottom:8px;">' +
                        '<img src="' + esc(v.thumbUrl) + '" style="width:36px;height:36px;border-radius:6px;object-fit:cover;border:1px solid #e2e8f0;">' +
                        '<div><strong>' + esc(v.label) + '</strong> <span style="font-size:11px;color:#64748b;">#' + v.id + '</span></div>' +
                    '</div>' +
                    '<div class="row g-2">' +
                        '<div class="col-4"><label class="lx-prd-form-label">SKU</label><input type="text" class="form-control lx-var-sku" value="' + esc(v.sku) + '"></div>' +
                        '<div class="col-4"><label class="lx-prd-form-label">Giá bán</label><input type="number" step="any" min="0" class="form-control lx-var-reg" value="' + esc(v.regularPrice) + '"></div>' +
                        '<div class="col-4"><label class="lx-prd-form-label">Giá KM</label><input type="number" step="any" min="0" class="form-control lx-var-sale" value="' + esc(v.salePrice) + '"></div>' +
                        '<div class="col-4"><label class="lx-prd-form-label">Quản lý kho</label><select class="form-select lx-var-ms"><option value="1"' + (v.manageStock ? ' selected' : '') + '>Có</option><option value="0"' + (!v.manageStock ? ' selected' : '') + '>Không</option></select></div>' +
                        '<div class="col-4"><label class="lx-prd-form-label">Số lượng</label><input type="number" class="form-control lx-var-qty" value="' + esc(v.stockQuantity) + '"></div>' +
                        '<div class="col-4"><label class="lx-prd-form-label">Trạng thái</label><select class="form-select lx-var-ss"><option value="instock"' + (v.stockStatus === 'instock' ? ' selected' : '') + '>Còn hàng</option><option value="outofstock"' + (v.stockStatus === 'outofstock' ? ' selected' : '') + '>Hết hàng</option><option value="onbackorder"' + (v.stockStatus === 'onbackorder' ? ' selected' : '') + '>Đặt trước</option></select></div>' +
                    '</div>' +
                '</div>';
            }).join('');
            varsHtml = '<div class="lx-prd-dtab-pane" data-pane="variations"' + (state.drawer.tab !== 'variations' ? ' style="display:none;"' : '') + '>' + (vRows || '<p>Chưa có biến thể.</p>') + '</div>';
        }

        destroyQuickEditEditors();
        $('#lx-prd-drawer-body').html(generalHtml + pricingHtml + varsHtml);
        $('#lx-qd-short-desc').val(d.shortDescription || '');
        $('#lx-qd-desc').val(d.description || '');
        if (state.drawer.tab === 'general') {
            initQuickEditEditors();
        }
    }

    function destroyQuickEditEditors() {
        if (window.wp && window.wp.editor && typeof window.wp.editor.remove === 'function') {
            ['lx-qd-short-desc', 'lx-qd-desc'].forEach(function (id) {
                if (window.tinymce && window.tinymce.get(id)) {
                    window.wp.editor.remove(id);
                } else if ($('#' + id).closest('.wp-editor-wrap').length) {
                    window.wp.editor.remove(id);
                }
            });
        }
    }

    function initQuickEditEditors() {
        if (!window.wp || !window.wp.editor || typeof window.wp.editor.initialize !== 'function') {
            return;
        }
        if ($('#lx-qd-short-desc').length && !(window.tinymce && window.tinymce.get('lx-qd-short-desc'))) {
            window.wp.editor.initialize('lx-qd-short-desc', {
                tinymce: {
                    wpautop: true,
                    height: 150,
                    plugins: 'lists,link,paste,wordpress,wplink,wpview',
                    toolbar1: 'formatselect,bold,italic,underline,bullist,numlist,link,unlink,removeformat'
                },
                quicktags: true,
                mediaButtons: false
            });
        }
        if ($('#lx-qd-desc').length && !(window.tinymce && window.tinymce.get('lx-qd-desc'))) {
            window.wp.editor.initialize('lx-qd-desc', {
                tinymce: {
                    wpautop: true,
                    height: 230,
                    plugins: 'lists,link,paste,wordpress,wplink,wpview',
                    toolbar1: 'formatselect,bold,italic,underline,strikethrough,bullist,numlist,blockquote,alignleft,aligncenter,alignright,link,unlink,removeformat'
                },
                quicktags: true,
                mediaButtons: true
            });
        }
    }

    function getEditorValue(id) {
        if (window.wp && window.wp.editor && typeof window.wp.editor.getContent === 'function' && window.tinymce && window.tinymce.get(id)) {
            return window.wp.editor.getContent(id);
        }
        return $('#' + id).val() || '';
    }

    function saveQuickEditDrawer() {
        var d = state.drawer.data;
        if (!d) {
            return;
        }

        var catIds = [];
        $('.lx-qd-cat-cb:checked').each(function () {
            catIds.push(Number($(this).val()));
        });
        var brandIds = [];
        $('.lx-qd-brand-cb:checked').each(function () {
            brandIds.push(Number($(this).val()));
        });

        var variationsPayload = [];
        $('.lx-qd-var-row').each(function () {
            var $r = $(this);
            variationsPayload.push({
                id: Number($r.attr('data-var-id')),
                sku: $r.find('.lx-var-sku').val(),
                regularPrice: $r.find('.lx-var-reg').val(),
                salePrice: $r.find('.lx-var-sale').val(),
                manageStock: $r.find('.lx-var-ms').val() === '1' ? 1 : 0,
                stockQuantity: $r.find('.lx-var-qty').val(),
                stockStatus: $r.find('.lx-var-ss').val()
            });
        });

        var payload = {
            name: $('#lx-qd-name').val(),
            slug: $('#lx-qd-slug').val(),
            status: $('#lx-qd-status').val(),
            sku: $('#lx-qd-sku').val(),
            barcode: $('#lx-qd-barcode').val(),
            featured: $('#lx-qd-featured').is(':checked') ? 1 : 0,
            imageId: Number($('#lx-qd-image-id').val() || 0),
            categoryIds: catIds,
            brandIds: brandIds,
            shortDescription: getEditorValue('lx-qd-short-desc'),
            description: getEditorValue('lx-qd-desc'),
            manageStock: $('#lx-qd-manage-stock').is(':checked') ? 1 : 0,
            stockQuantity: $('#lx-qd-stock-qty').val(),
            lowStockAmount: $('#lx-qd-low-stock').val(),
            stockStatus: $('#lx-qd-stock-status').val(),
            backorders: $('#lx-qd-backorders').val(),
            variations: variationsPayload
        };

        if (!d.isVariable) {
            payload.regularPrice = $('#lx-qd-reg-price').val();
            payload.salePrice = $('#lx-qd-sale-price').val();
            payload.saleFrom = $('#lx-qd-sale-from').val();
            payload.saleTo = $('#lx-qd-sale-to').val();
        }

        var $btn = $('#lx-prd-drawer-save');
        $btn.prop('disabled', true).text(cfg.i18n.saving);

        $.post(cfg.ajaxUrl, {
            action: 'lx_prd_save_detail',
            security: cfg.nonce,
            product_id: d.id,
            data: payload
        }).done(function (res) {
            $btn.prop('disabled', false).text('Lưu thay đổi');
            if (res && res.success && res.data) {
                replaceProductInList(res.data.product);
                if (res.data.stats) {
                    state.stats = res.data.stats;
                    renderKPIs();
                }
                renderWorkspaceBody();
                showToast(cfg.i18n.saved, 'success');
                destroyQuickEditEditors();
                $('#lx-prd-edit-drawer').removeClass('is-open').attr('aria-hidden', 'true');
            } else {
                showToast((res && res.data && res.data.message) ? res.data.message : cfg.i18n.errorGeneric, 'error');
            }
        }).fail(function () {
            $btn.prop('disabled', false).text('Lưu thay đổi');
            showToast(cfg.i18n.errorGeneric, 'error');
        });
    }

    /* ======================================================================
       Mini POS / Quick Order Drawer
       ====================================================================== */
    function mergeItemIntoPosCart(itemObj, addQty) {
        var qtyDelta = Math.max(1, Number(addQty || 1));
        var key = itemObj.variationId ? (itemObj.productId + ':' + itemObj.variationId) : String(itemObj.productId);
        var found = false;
        for (var i = 0; i < state.posCart.length; i++) {
            var curKey = state.posCart[i].variationId ? (state.posCart[i].productId + ':' + state.posCart[i].variationId) : String(state.posCart[i].productId);
            if (curKey === key) {
                state.posCart[i].qty += qtyDelta;
                found = true;
                break;
            }
        }
        if (!found) {
            state.posCart.push({
                productId: Number(itemObj.productId),
                variationId: itemObj.variationId ? Number(itemObj.variationId) : 0,
                name: itemObj.name,
                sku: itemObj.sku || '',
                thumbUrl: itemObj.thumbUrl || '',
                price: Number(itemObj.price || 0),
                qty: qtyDelta
            });
        }
    }

    function pushItemToPosCart(itemObj, openDrawer) {
        mergeItemIntoPosCart(itemObj, 1);
        savePosCart();
        if (openDrawer) {
            openPosDrawer();
        } else {
            showToast(cfg.i18n.posAdded, 'success');
        }
    }

    function handleBulkAddToPosCart(productIds, openDrawerAfter) {
        var ids = (productIds || []).map(Number).filter(Boolean);
        if (!ids.length) {
            return;
        }

        var localProducts = [];
        var skippedOutOfStock = [];
        var needDetailIds = [];
        ids.forEach(function (pid) {
            var p = findProductById(pid);
            if (p && !p.isVariable) {
                if (isOutOfStockEntity(p)) {
                    skippedOutOfStock.push(p);
                } else {
                    localProducts.push(p);
                }
            } else {
                needDetailIds.push(pid);
            }
        });

        // Fast path: all selected products are simple and visible in memory
        if (!needDetailIds.length) {
            if (!localProducts.length) {
                showToast('Các sản phẩm đã chọn đều đã hết hàng, không thể thêm vào giỏ.', 'error');
                return;
            }
            localProducts.forEach(function (p) {
                mergeItemIntoPosCart({
                    productId: Number(p.id),
                    variationId: 0,
                    name: p.name,
                    sku: p.sku || '',
                    thumbUrl: p.thumbUrl || '',
                    price: Number(p.activePrice || p.regularPrice || 0)
                }, 1);
            });
            savePosCart();
            state.selectedIds = [];
            renderWorkspaceBody();
            renderBulkBar();
            var fastMsg = 'Đã thêm ' + localProducts.length + ' sản phẩm vào giỏ hàng.';
            if (skippedOutOfStock.length) {
                fastMsg += ' (Bỏ qua ' + skippedOutOfStock.length + ' sản phẩm hết hàng)';
            }
            showToast(fastMsg, 'success');
            if (openDrawerAfter) {
                openPosDrawer();
            }
            return;
        }

        // Mixed or Variable products: load variation details in parallel and let admin confirm variants/quantities
        state.bulkPreviewPayload = {
            action: 'add_to_pos_cart',
            openDrawerAfter: Boolean(openDrawerAfter),
            itemsById: {}
        };
        $('#lx-prd-bulk-modal-title').text('Thêm vào giỏ hàng (' + ids.length + ' sản phẩm)');
        $('#lx-prd-bulk-confirm-btn').text('Thêm vào giỏ hàng').prop('disabled', true);
        $('#lx-prd-bulk-modal').addClass('is-open').attr('aria-hidden', 'false');
        $('#lx-prd-bulk-modal-body').html('<div class="lx-prd-state-box"><span class="spinner is-active" style="float:none;"></span><p>Đang tải thông tin sản phẩm &amp; biến thể...</p></div>');

        var detailMap = {};
        localProducts.forEach(function (p) {
            detailMap[Number(p.id)] = p;
        });
        skippedOutOfStock.forEach(function (p) {
            detailMap[Number(p.id)] = p;
        });

        var reqs = needDetailIds.map(function (pid) {
            return $.post(cfg.ajaxUrl, {
                action: 'lx_prd_get_detail',
                security: cfg.nonce,
                product_id: pid
            }).done(function (res) {
                if (res && res.success && res.data && res.data.product) {
                    detailMap[pid] = res.data.product;
                }
            });
        });

        $.when.apply($, reqs).always(function () {
            state.bulkPreviewPayload.itemsById = detailMap;
            var eligibleCount = 0;
            var rowsHtml = ids.map(function (pid) {
                var p = detailMap[pid];
                if (!p) {
                    return '<tr><td colspan="3" style="color:#be123c;">Không thể tải sản phẩm #' + pid + '</td></tr>';
                }
                if (p.isVariable && Array.isArray(p.variations) && p.variations.length) {
                    var inStockVars = p.variations.filter(function (v) { return !isOutOfStockEntity(v); });
                    if (!inStockVars.length) {
                        return '<tr>' +
                            '<td><strong>#' + pid + '</strong> ' + esc(p.name) + '</td>' +
                            '<td colspan="2"><span style="color:#be123c;font-weight:600;font-size:12px;">Tất cả biến thể đã hết hàng — bỏ qua</span></td>' +
                        '</tr>';
                    }
                    var firstValidId = Number(inStockVars[0].id);
                    var varOpts = p.variations.map(function (v) {
                        var vOut = isOutOfStockEntity(v);
                        var effPrice = v.salePrice !== '' ? Number(v.salePrice) : Number(v.regularPrice || 0);
                        var stockTxt = vOut ? 'Hết hàng' : (v.manageStock ? 'Tồn: ' + v.stockQuantity : 'Còn hàng');
                        return '<option value="' + esc(v.id) + '"' +
                            (vOut ? ' disabled' : (Number(v.id) === firstValidId ? ' selected' : '')) + '>' +
                            esc(v.label + ' — ' + formatMoney(effPrice) + ' (' + stockTxt + ')') +
                        '</option>';
                    }).join('');

                    eligibleCount++;
                    return '<tr class="lx-bulk-pos-row" data-pid="' + pid + '">' +
                        '<td><strong>#' + pid + '</strong> ' + esc(p.name) + '</td>' +
                        '<td><select class="form-select lx-bulk-pos-var" style="width:100%;max-width:300px;">' + varOpts + '</select></td>' +
                        '<td><input type="number" min="1" value="1" class="form-control lx-bulk-pos-qty" style="width:76px;min-width:76px;"></td>' +
                    '</tr>';
                }

                if (isOutOfStockEntity(p)) {
                    return '<tr>' +
                        '<td><strong>#' + pid + '</strong> ' + esc(p.name) + '</td>' +
                        '<td colspan="2"><span style="color:#be123c;font-weight:600;font-size:12px;">Đã hết hàng — bỏ qua</span></td>' +
                    '</tr>';
                }

                eligibleCount++;
                var simplePrice = Number(p.activePrice || p.regularPrice || 0);
                return '<tr class="lx-bulk-pos-row" data-pid="' + pid + '">' +
                    '<td><strong>#' + pid + '</strong> ' + esc(p.name) + '</td>' +
                    '<td><span style="font-size:12px;color:#475569;" class="tabular-nums">' + esc(formatMoney(simplePrice)) + ' · Sản phẩm đơn giản</span></td>' +
                    '<td><input type="number" min="1" value="1" class="form-control lx-bulk-pos-qty" style="width:76px;min-width:76px;"></td>' +
                '</tr>';
            }).join('');

            $('#lx-prd-bulk-modal-body').html(
                '<div class="lx-prd-table-scroll" style="max-height:50vh;overflow-y:auto;">' +
                    '<table class="lx-prd-table"><thead><tr><th>Sản phẩm</th><th>Biến thể / Giá</th><th>Số lượng</th></tr></thead><tbody>' + rowsHtml + '</tbody></table>' +
                '</div>'
            );
            $('#lx-prd-bulk-confirm-btn').prop('disabled', eligibleCount === 0);
        });
    }

    function executeBulkAddToPosCart(bp) {
        var addedCount = 0;
        var map = (bp && bp.itemsById) ? bp.itemsById : {};

        $('#lx-prd-bulk-modal-body .lx-bulk-pos-row').each(function () {
            var $row = $(this);
            var pid = Number($row.attr('data-pid'));
            var qty = Math.max(1, Number($row.find('.lx-bulk-pos-qty').val() || 1));
            var p = map[pid];
            if (!p) {
                return;
            }

            var $varSel = $row.find('.lx-bulk-pos-var');
            if ($varSel.length && Array.isArray(p.variations)) {
                var vid = Number($varSel.val() || 0);
                var chosen = null;
                for (var i = 0; i < p.variations.length; i++) {
                    if (Number(p.variations[i].id) === vid) {
                        chosen = p.variations[i];
                        break;
                    }
                }
                if (chosen && !isOutOfStockEntity(chosen)) {
                    var effPrice = chosen.salePrice !== '' ? Number(chosen.salePrice) : Number(chosen.regularPrice || 0);
                    mergeItemIntoPosCart({
                        productId: pid,
                        variationId: Number(chosen.id),
                        name: p.name + ' (' + chosen.label + ')',
                        sku: chosen.sku || p.sku || '',
                        thumbUrl: chosen.thumbUrl || p.thumbUrl || '',
                        price: effPrice
                    }, qty);
                    addedCount++;
                }
                return;
            }

            if (isOutOfStockEntity(p)) {
                return;
            }
            mergeItemIntoPosCart({
                productId: pid,
                variationId: 0,
                name: p.name,
                sku: p.sku || '',
                thumbUrl: p.thumbUrl || '',
                price: Number(p.activePrice || p.regularPrice || 0)
            }, qty);
            addedCount++;
        });

        $('#lx-prd-bulk-modal').removeClass('is-open').attr('aria-hidden', 'true');
        if (addedCount > 0) {
            savePosCart();
            state.selectedIds = [];
            renderWorkspaceBody();
            renderBulkBar();
            showToast('Đã thêm ' + addedCount + ' sản phẩm vào giỏ hàng.', 'success');
            if (bp.openDrawerAfter) {
                openPosDrawer();
            }
        } else {
            showToast('Không có sản phẩm còn hàng nào để thêm vào giỏ.', 'error');
        }
    }

    function openVariationPickerForPos(p, openDrawer) {
        $('#lx-prd-var-pick-title').text('Chọn biến thể — ' + p.name);
        $('#lx-prd-var-pick-body').html('<div class="lx-prd-state-box"><span class="spinner is-active" style="float:none;"></span><p>Đang tải danh sách biến thể...</p></div>');
        $('#lx-prd-var-pick-modal').addClass('is-open').attr('aria-hidden', 'false');

        $.post(cfg.ajaxUrl, {
            action: 'lx_prd_get_detail',
            security: cfg.nonce,
            product_id: p.id
        }).done(function (res) {
            if (!res || !res.success || !res.data || !res.data.product) {
                $('#lx-prd-var-pick-body').html('<p style="color:#be123c;">' + esc(cfg.i18n.errorGeneric) + '</p>');
                return;
            }
            var vars = res.data.product.variations || [];
            if (!vars.length) {
                $('#lx-prd-var-pick-modal').removeClass('is-open').attr('aria-hidden', 'true');
                pushItemToPosCart({
                    productId: p.id,
                    variationId: 0,
                    name: p.name,
                    sku: p.sku,
                    thumbUrl: p.thumbUrl,
                    price: Number(p.activePrice || p.regularPrice || 0)
                }, openDrawer);
                return;
            }
            var rowsHtml = vars.map(function (v) {
                var vOut = isOutOfStockEntity(v);
                var effPrice = v.salePrice !== '' ? Number(v.salePrice) : Number(v.regularPrice || 0);
                var stockTxt = vOut ? 'Hết hàng' : (v.manageStock ? 'Tồn: ' + v.stockQuantity : 'Còn hàng');
                return '<div class="lx-prd-pos-item">' +
                    '<div class="d-flex align-items-center gap-2">' +
                        '<img src="' + esc(v.thumbUrl) + '" alt="">' +
                        '<div>' +
                            '<div style="font-weight:600;font-size:13px;">' + esc(v.label) + '</div>' +
                            '<div style="font-size:11.5px;color:' + (vOut ? '#dc2626' : '#64748b') + ';" class="tabular-nums">' + formatMoney(effPrice) + (v.sku ? ' · ' + esc(v.sku) : '') + ' · ' + esc(stockTxt) + '</div>' +
                        '</div>' +
                    '</div>' +
                    '<button type="button" class="btn btn-sm ' + (vOut ? 'btn-outline-secondary' : 'btn-soft-success') + ' lx-pick-var-add" ' +
                        'data-pid="' + p.id + '" ' +
                        'data-vid="' + v.id + '" ' +
                        'data-in-stock="' + (vOut ? '0' : '1') + '" ' +
                        'data-name="' + esc(p.name + ' (' + v.label + ')') + '" ' +
                        'data-sku="' + esc(v.sku || '') + '" ' +
                        'data-thumb="' + esc(v.thumbUrl || '') + '" ' +
                        'data-price="' + esc(effPrice) + '" ' +
                        'data-open-drawer="' + (openDrawer ? '1' : '0') + '"' +
                        (vOut ? ' disabled title="Biến thể đã hết hàng"' : '') + '>' + (vOut ? 'Hết hàng' : '+ Thêm') + '</button>' +
                '</div>';
            }).join('');
            $('#lx-prd-var-pick-body').html(rowsHtml);
        }).fail(function () {
            $('#lx-prd-var-pick-body').html('<p style="color:#be123c;">' + esc(cfg.i18n.errorGeneric) + '</p>');
        });
    }

    function addProductToPos(productId, openDrawer) {
        var p = findProductById(productId);
        if (!p) {
            return;
        }
        if (isOutOfStockEntity(p)) {
            showToast('Sản phẩm "' + p.name + '" đã hết hàng, không thể thêm vào giỏ.', 'error');
            return;
        }
        if (p.isVariable) {
            openVariationPickerForPos(p, openDrawer);
            return;
        }
        pushItemToPosCart({
            productId: Number(p.id),
            variationId: 0,
            name: p.name,
            sku: p.sku,
            thumbUrl: p.thumbUrl,
            price: Number(p.activePrice || p.regularPrice || 0)
        }, openDrawer);
    }

    function openPosDrawer() {
        renderPosDrawerBody();
        $('#lx-prd-pos-drawer').addClass('is-open').attr('aria-hidden', 'false');
    }

    function renderPosDrawerBody(createdOrder) {
        if (createdOrder) {
            $('#lx-prd-pos-body').html(
                '<div class="lx-prd-form-card" style="border-color:#a7f3d0;background:#ecfdf5;">' +
                    '<h3 style="margin:0 0 6px;color:#065f46;">Đã tạo đơn hàng #' + esc(createdOrder.orderNumber) + '</h3>' +
                    '<p style="margin:0 0 12px;color:#047857;">Tổng thanh toán: <strong>' + esc(createdOrder.totalFmt) + '</strong></p>' +
                    '<div class="d-flex gap-2">' +
                        '<a href="' + esc(createdOrder.editUrl) + '" class="btn btn-sm btn-primary">Mở đơn hàng</a>' +
                        '<a href="' + esc(cfg.ordersUrl) + '" class="btn btn-sm btn-outline-secondary">Danh sách đơn hàng</a>' +
                    '</div>' +
                '</div>'
            );
            return;
        }

        var subtotal = 0;
        var itemsHtml = state.posCart.map(function (it, idx) {
            subtotal += Number(it.price || 0) * Number(it.qty || 1);
            return '<div class="lx-prd-pos-item">' +
                '<div class="d-flex align-items-center gap-2">' +
                    '<img src="' + esc(it.thumbUrl) + '" alt="">' +
                    '<div><div style="font-weight:600;font-size:12.5px;">' + esc(it.name) + '</div><div style="font-size:11px;color:#64748b;" class="tabular-nums">' + formatMoney(it.price) + (it.sku ? ' · ' + esc(it.sku) : '') + '</div></div>' +
                '</div>' +
                '<div class="d-flex align-items-center gap-2">' +
                    '<div class="lx-prd-stepper">' +
                        '<button type="button" class="lx-pos-qty-btn" data-idx="' + idx + '" data-delta="-1">−</button>' +
                        '<input type="number" min="1" class="lx-pos-qty-input" data-idx="' + idx + '" value="' + it.qty + '">' +
                        '<button type="button" class="lx-pos-qty-btn" data-idx="' + idx + '" data-delta="1">+</button>' +
                    '</div>' +
                    '<button type="button" class="btn btn-sm btn-outline-secondary lx-pos-remove-item" data-idx="' + idx + '">&times;</button>' +
                '</div>' +
            '</div>';
        }).join('');

        if (!itemsHtml) {
            itemsHtml = '<div class="lx-prd-form-card text-center" style="color:#64748b;">Chưa có sản phẩm trong đơn. Hãy nhấn <strong>Bán ngay</strong> hoặc <strong>Thêm vào đơn</strong> ở bất kỳ sản phẩm nào.</div>';
        }

        var payOpts = (cfg.paymentGateways || []).map(function (g) {
            return '<option value="' + esc(g.id) + '">' + esc(g.title) + '</option>';
        }).join('');

        var shipFee = (cfg.shippingEnabled && Number(cfg.shippingFee || 0) > 0) ? Number(cfg.shippingFee) : 0;
        var totalWithShip = subtotal + shipFee;
        var shipToggleHtml = '';
        if (shipFee > 0) {
            shipToggleHtml = '<div class="lx-prd-form-card d-flex justify-content-between align-items-center" style="margin-bottom:8px;">' +
                '<label class="d-flex align-items-center gap-2 mb-0" for="lx-pos-include-shipping" style="cursor:pointer;font-size:12.5px;">' +
                    '<input type="checkbox" id="lx-pos-include-shipping" checked style="margin:0;">' +
                    '<span><strong>Tính phí vận chuyển</strong> <span style="color:#64748b;font-weight:400;">(Bỏ tích nếu khách tới quán nhận đồ)</span></span>' +
                '</label>' +
                '<strong id="lx-pos-shipping-fee-display" class="tabular-nums" style="color:#334155;">+' + esc(formatMoney(shipFee)) + '</strong>' +
            '</div>';
        }

        $('#lx-prd-pos-body').html(
            '<div style="margin-bottom:12px;">' + itemsHtml + '</div>' +
            shipToggleHtml +
            '<div class="lx-prd-form-card d-flex justify-content-between align-items-center">' +
                '<strong>Tạm tính đơn hàng</strong>' +
                '<strong id="lx-pos-total-amount" data-subtotal="' + subtotal + '" data-ship-fee="' + shipFee + '" class="tabular-nums" style="font-size:16px;color:#1D3F78;">' + esc(formatMoney(totalWithShip)) + '</strong>' +
            '</div>' +
            '<div class="lx-prd-form-card"><div class="row g-2">' +
                '<div class="col-12">' +
                    '<label class="lx-prd-form-label" for="lx-pos-name">Khách hàng (Tìm có sẵn hoặc nhập mới) <span style="color:#dc2626;">*</span></label>' +
                    '<div class="lx-prd-cust-search-wrap">' +
                        '<input type="hidden" id="lx-pos-customer-id" value="0">' +
                        '<input type="text" id="lx-pos-name" class="form-control" autocomplete="off" required placeholder="Gõ tên, SĐT hoặc email khách hàng...">' +
                        '<div id="lx-pos-cust-dropdown" class="lx-prd-cust-dropdown"></div>' +
                    '</div>' +
                    '<div id="lx-pos-cust-error" style="display:none;color:#dc2626;font-size:11.5px;margin-top:4px;font-weight:500;">Vui lòng nhập hoặc chọn khách hàng.</div>' +
                    '<div id="lx-pos-cust-linked-wrap"></div>' +
                '</div>' +
                '<div class="col-6"><label class="lx-prd-form-label">Số điện thoại</label><input type="text" id="lx-pos-phone" class="form-control" placeholder="09xx..."></div>' +
                '<div class="col-6"><label class="lx-prd-form-label">Email</label><input type="email" id="lx-pos-email" class="form-control" placeholder="email@domain.com"></div>' +
                '<div class="col-12"><label class="lx-prd-form-label">Địa chỉ giao hàng</label><input type="text" id="lx-pos-address" class="form-control" placeholder="Địa chỉ..."></div>' +
                '<div class="col-6"><label class="lx-prd-form-label">Thanh toán</label><select id="lx-pos-payment" class="form-select">' + payOpts + '</select></div>' +
                '<div class="col-6"><label class="lx-prd-form-label">Trạng thái đơn</label><select id="lx-pos-status" class="form-select"><option value="processing">Đang xử lý</option><option value="completed">Hoàn thành (POS)</option><option value="pending">Chờ thanh toán</option></select></div>' +
                '<div class="col-12"><label class="lx-prd-form-label">Ghi chú đơn</label><textarea id="lx-pos-note" rows="2" class="form-control"></textarea></div>' +
            '</div></div>'
        );
    }

    /* ======================================================================
       Event Bindings
       ====================================================================== */
    function bindEvents() {
        var $scope = $app.add($portal);

        $(document).on('click', function (e) {
            if (!$(e.target).closest('.lx-prd-popover, .lx-act-more, .lx-act-inline-status, .lx-act-inline-cats, #lx-prd-saved-filters-btn').length) {
                closeAllPopovers();
            }
        });

        $(window).on('scroll resize', function () {
            if (state.activePopover && state.activePopover.$pop.hasClass('is-open') && document.body.contains(state.activePopover.anchorEl)) {
                var rect = state.activePopover.anchorEl.getBoundingClientRect();
                if (rect.bottom < 0 || rect.top > window.innerHeight) {
                    closeAllPopovers();
                } else {
                    positionPopover(state.activePopover.$pop, state.activePopover.anchorEl);
                }
            }
        });

        // View Mode Switch
        $app.on('click', '.lx-prd-view-btn', function () {
            var mode = $(this).attr('data-view');
            if (!mode || mode === state.prefs.viewMode) {
                return;
            }
            $('.lx-prd-view-btn').removeClass('is-active');
            $(this).addClass('is-active');
            state.prefs.viewMode = mode;
            renderWorkspaceBody();
            saveUserPrefs({ viewMode: mode });
        });

        // Clickable KPI Cards
        $app.on('click', '.lx-prd-kpi-card', function () {
            var key = $(this).attr('data-kpi');
            var f = state.filters;
            if (key === 'all') {
                f.status = 'all';
                f.stock_state = 'all';
                f.on_sale = '';
                f.featured = '';
            } else if (key === 'publish' || key === 'draft') {
                f.status = (f.status === key) ? 'all' : key;
            } else if (key === 'low_stock' || key === 'outofstock') {
                f.stock_state = (f.stock_state === key) ? 'all' : key;
            } else if (key === 'on_sale') {
                f.on_sale = (f.on_sale === '1') ? '' : '1';
            }
            f.page = 1;
            fetchProducts(false);
        });

        // Sort quickly by most viewed products
        $app.on('click', '#lx-prd-sort-most-viewed', function () {
            if (state.filters.orderby === 'views') {
                state.filters.orderby = 'modified';
                state.filters.order = 'DESC';
            } else {
                state.filters.orderby = 'views';
                state.filters.order = 'DESC';
            }
            state.filters.page = 1;
            fetchProducts(false);
        });

        // Search input (debounced + Enter + Clear)
        $app.on('input', '#lx-prd-search-input', function () {
            var val = $(this).val();
            $('#lx-prd-search-clear').toggleClass('is-visible', Boolean(val));
            clearTimeout(state.searchTimer);
            state.searchTimer = setTimeout(function () {
                state.filters.search = $.trim(val);
                state.filters.page = 1;
                fetchProducts(false);
            }, 340);
        });

        $app.on('keydown', '#lx-prd-search-input', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(state.searchTimer);
                state.filters.search = $.trim($(this).val());
                state.filters.page = 1;
                fetchProducts(false);
            }
        });

        $app.on('click', '#lx-prd-search-clear', function () {
            $('#lx-prd-search-input').val('');
            state.filters.search = '';
            state.filters.page = 1;
            fetchProducts(false);
        });

        // Quick Filters
        $app.on('change', '#lx-prd-quick-status', function () {
            state.filters.status = $(this).val();
            state.filters.page = 1;
            state.selectedIds = [];
            fetchProducts(false);
        });

        $app.on('change', '#lx-prd-quick-stock', function () {
            var v = $(this).val();
            state.filters.stock_state = 'all';
            state.filters.featured = '';
            state.filters.on_sale = '';
            if (v === 'featured') {
                state.filters.featured = '1';
            } else if (v === 'on_sale') {
                state.filters.on_sale = '1';
            } else if (v !== 'all') {
                state.filters.stock_state = v;
            }
            state.filters.page = 1;
            fetchProducts(false);
        });

        $app.on('change', '#lx-prd-quick-cat', function () {
            state.filters.category = Number($(this).val() || 0);
            state.filters.page = 1;
            fetchProducts(false);
        });

        // Filter Chips removal
        $app.on('click', '.lx-prd-remove-chip', function () {
            var k = $(this).attr('data-chip');
            var f = state.filters;
            if (k === 'price_range') { f.price_min = ''; f.price_max = ''; }
            else if (k === 'stock_range') { f.stock_min = ''; f.stock_max = ''; }
            else if (k === 'created_range') { f.created_from = ''; f.created_to = ''; }
            else if (k === 'modified_range') { f.modified_from = ''; f.modified_to = ''; }
            else if (k === 'status' || k === 'stock_state') { f[k] = 'all'; }
            else if (k === 'category' || k === 'brand') { f[k] = 0; }
            else if (k === 'filter_logic') { f.filter_logic = 'AND'; }
            else { f[k] = ''; }
            f.page = 1;
            fetchProducts(false);
        });

        // Sort quickly by most viewed products
        $app.on('click', '#lx-prd-sort-most-viewed', function () {
            if (state.filters.orderby === 'views') {
                state.filters.orderby = 'modified';
                state.filters.order = 'DESC';
            } else {
                state.filters.orderby = 'views';
                state.filters.order = 'DESC';
            }
            state.filters.page = 1;
            fetchProducts(false);
        });

        $app.on('click', '#lx-prd-clear-all-filters, #lx-prd-empty-reset', function () {
            var pp = state.filters.per_page;
            state.filters = $.extend({}, defaultFilters, { per_page: pp });
            fetchProducts(false);
        });

        $app.on('click', '#lx-prd-retry-btn', function () {
            fetchProducts(true);
        });

        // Advanced Filter Offcanvas
        $app.on('click', '#lx-prd-adv-filter-btn', openAdvancedFiltersDrawer);
        $app.on('click', '#lx-prd-adv-apply', applyAdvancedFiltersFromDrawer);
        $app.on('click', '#lx-prd-adv-reset', function () {
            var pp = state.filters.per_page;
            state.filters = $.extend({}, defaultFilters, { per_page: pp });
            $('#lx-prd-filter-drawer').removeClass('is-open').attr('aria-hidden', 'true');
            fetchProducts(false);
        });

        $app.on('click', '#lx-prd-adv-save-preset', function () {
            var name = window.prompt('Nhập tên bộ lọc thường dùng:');
            if (!name || !$.trim(name)) {
                return;
            }
            applyAdvancedFiltersFromDrawer();
            var list = (state.prefs.savedFilters || []).slice();
            list.push({
                id: 'flt_' + Date.now(),
                name: $.trim(name),
                filters: $.extend({}, state.filters, { page: 1 })
            });
            saveUserPrefs({ savedFilters: list }, function () {
                showToast('Đã lưu bộ lọc "' + $.trim(name) + '".', 'success');
            });
        });

        // Saved Filters Popover
        $app.on('click', '#lx-prd-saved-filters-btn', function (e) {
            e.stopPropagation();
            var $pop = $('#lx-prd-saved-popover');
            if ($pop.hasClass('is-open')) {
                closeAllPopovers();
                return;
            }
            closeAllPopovers();
            var presets = state.prefs.savedFilters || [];
            var html = presets.length
                ? presets.map(function (sf) {
                    return '<div class="d-flex align-items-center justify-content-between">' +
                        '<button type="button" class="lx-prd-pop-item lx-apply-preset" data-preset-id="' + esc(sf.id) + '">' + esc(sf.name) + '</button>' +
                        '<button type="button" class="lx-prd-pop-item is-danger lx-del-preset" data-preset-id="' + esc(sf.id) + '" style="width:auto;padding:6px;">&times;</button>' +
                    '</div>';
                }).join('')
                : '<div style="padding:8px 10px;font-size:12px;color:#64748b;">Chưa có bộ lọc nào được lưu.</div>';

            $pop.html(html).addClass('is-open').attr('aria-hidden', 'false');
            positionPopover($pop, this);
        });

        $scope.on('click', '.lx-apply-preset', function () {
            var id = $(this).attr('data-preset-id');
            var presets = state.prefs.savedFilters || [];
            for (var i = 0; i < presets.length; i++) {
                if (presets[i].id === id) {
                    state.filters = $.extend({}, defaultFilters, presets[i].filters, { page: 1 });
                    closeAllPopovers();
                    fetchProducts(false);
                    return;
                }
            }
        });

        $scope.on('click', '.lx-del-preset', function (e) {
            e.stopPropagation();
            var id = $(this).attr('data-preset-id');
            var next = (state.prefs.savedFilters || []).filter(function (sf) { return sf.id !== id; });
            saveUserPrefs({ savedFilters: next }, function () {
                closeAllPopovers();
                showToast('Đã xóa bộ lọc đã lưu.', 'success');
            });
        });

        $app.on('change', '#lx-prd-sort-select', function () {
            var parts = String($(this).val() || 'modified:DESC').split(':');
            state.filters.orderby = parts[0] || 'modified';
            state.filters.order = parts[1] || 'DESC';
            state.filters.page = 1;
            fetchProducts(false);
        });

        // Sorting & Pagination
        $app.on('click', 'th.is-sortable', function () {
            var sort = $(this).attr('data-sort');
            if (state.filters.orderby === sort) {
                state.filters.order = (state.filters.order === 'ASC') ? 'DESC' : 'ASC';
            } else {
                state.filters.orderby = sort;
                state.filters.order = 'DESC';
            }
            state.filters.page = 1;
            fetchProducts(false);
        });

        $app.on('click', '.lx-prd-page-btn', function () {
            var p = Number($(this).attr('data-page'));
            if (!p || p === state.filters.page) {
                return;
            }
            state.filters.page = p;
            fetchProducts(false);
        });

        $app.on('change', '#lx-prd-per-page', function () {
            var pp = Number($(this).val() || 20);
            state.filters.per_page = pp;
            state.filters.page = 1;
            saveUserPrefs({ perPage: pp });
            fetchProducts(false);
        });

        // Selection checkboxes (with Shift-click range)
        $app.on('change', '#lx-prd-check-all', function () {
            var checked = $(this).is(':checked');
            var pageIds = (state.list.items || []).map(function (it) { return Number(it.id); });
            if (checked) {
                pageIds.forEach(function (id) {
                    if (state.selectedIds.indexOf(id) === -1) {
                        state.selectedIds.push(id);
                    }
                });
            } else {
                state.selectedIds = state.selectedIds.filter(function (id) {
                    return pageIds.indexOf(id) === -1;
                });
            }
            renderWorkspaceBody();
            renderBulkBar();
        });

        $app.on('click', '.lx-prd-row-cb', function (e) {
            var id = Number($(this).val());
            var idx = Number($(this).attr('data-idx'));
            var checked = $(this).is(':checked');

            if (e.shiftKey && state.lastCheckedIdx !== null && state.list.items.length) {
                var start = Math.min(state.lastCheckedIdx, idx);
                var end = Math.max(state.lastCheckedIdx, idx);
                for (var i = start; i <= end; i++) {
                    var targetId = Number(state.list.items[i].id);
                    if (checked && state.selectedIds.indexOf(targetId) === -1) {
                        state.selectedIds.push(targetId);
                    } else if (!checked) {
                        state.selectedIds = state.selectedIds.filter(function (x) { return x !== targetId; });
                    }
                }
            } else {
                if (checked && state.selectedIds.indexOf(id) === -1) {
                    state.selectedIds.push(id);
                } else if (!checked) {
                    state.selectedIds = state.selectedIds.filter(function (x) { return x !== id; });
                }
            }
            state.lastCheckedIdx = idx;
            renderWorkspaceBody();
            renderBulkBar();
        });

        // Inline Editing (click trigger)
        $app.on('click', '.lx-prd-inline-trigger[data-inline-field]', function (e) {
            e.stopPropagation();
            if ($(e.target).closest('a').length) {
                return;
            }
            startInlineCellEdit($(this));
        });

        // Inline Featured Star Toggle
        $scope.on('click', '.lx-act-toggle-featured', function (e) {
            e.stopPropagation();
            var pid = Number($(this).attr('data-id'));
            var p = findProductById(pid);
            if (!p) {
                return;
            }
            commitInlineUpdate(pid, 'featured', p.featured ? '0' : '1', function () {
                renderWorkspaceBody();
            });
        });

        // Inline Status Popover
        $app.on('click', '.lx-act-inline-status', function (e) {
            e.stopPropagation();
            var pid = Number($(this).attr('data-id'));
            var $pop = $('#lx-prd-status-popover');
            closeAllPopovers();
            var statuses = [
                { key: 'publish', label: 'Đang kinh doanh' },
                { key: 'draft', label: 'Bản nháp' },
                { key: 'pending', label: 'Chờ duyệt' },
                { key: 'private', label: 'Riêng tư' }
            ];
            $pop.html(statuses.map(function (st) {
                return '<button type="button" class="lx-prd-pop-item lx-set-inline-status" data-id="' + pid + '" data-status="' + st.key + '">' + esc(st.label) + '</button>';
            }).join('')).addClass('is-open').attr('aria-hidden', 'false');
            positionPopover($pop, this);
        });

        $scope.on('click', '.lx-set-inline-status', function () {
            var pid = Number($(this).attr('data-id'));
            var st = $(this).attr('data-status');
            closeAllPopovers();
            commitInlineUpdate(pid, 'status', st, function () {
                renderWorkspaceBody();
            });
        });

        // Inline Category Popover
        $app.on('click', '.lx-act-inline-cats', function (e) {
            e.stopPropagation();
            var pid = Number($(this).attr('data-id'));
            var p = findProductById(pid);
            if (!p) {
                return;
            }
            closeAllPopovers();
            var $pop = $('#lx-prd-cat-popover');
            var listHtml = (cfg.categories || []).map(function (c) {
                var chk = (p.categoryIds || []).indexOf(c.id) !== -1 ? ' checked' : '';
                return '<label class="lx-prd-cat-pop-opt" style="padding-left:' + (6 + c.depth * 12) + 'px;"><input type="checkbox" class="lx-ic-cb" value="' + c.id + '"' + chk + '> <span>' + esc(c.name) + '</span></label>';
            }).join('');

            $pop.html(
                '<div style="padding:4px 6px;font-size:12px;font-weight:700;">Chọn danh mục</div>' +
                '<div style="padding:2px 4px;"><input type="text" class="form-control lx-ic-search" placeholder="Lọc nhanh danh mục..." style="height:28px;font-size:12px;"></div>' +
                '<div class="lx-prd-cat-pop-list">' + listHtml + '</div>' +
                '<div class="d-flex justify-content-between gap-2" style="padding:4px;">' +
                    '<button type="button" class="btn btn-sm btn-outline-secondary lx-ic-cancel">Hủy</button>' +
                    '<button type="button" class="btn btn-sm btn-primary lx-ic-save" data-id="' + pid + '">Lưu</button>' +
                '</div>'
            ).addClass('is-open').attr('aria-hidden', 'false');
            positionPopover($pop, this);
        });

        $scope.on('input', '.lx-ic-search', function () {
            var q = $.trim($(this).val()).toLowerCase();
            $('#lx-prd-cat-popover .lx-prd-cat-pop-opt').each(function () {
                var txt = $(this).text().toLowerCase();
                $(this).toggle(!q || txt.indexOf(q) !== -1);
            });
        });

        $scope.on('click', '.lx-ic-cancel', closeAllPopovers);
        $scope.on('click', '.lx-ic-save', function () {
            var pid = Number($(this).attr('data-id'));
            var ids = [];
            $('#lx-prd-cat-popover .lx-ic-cb:checked').each(function () {
                ids.push(Number($(this).val()));
            });
            closeAllPopovers();
            commitInlineUpdate(pid, 'categories', ids, function () {
                renderWorkspaceBody();
            });
        });

        // Quick Edit Drawer & More Actions Popover
        $scope.on('click', '.lx-act-quick-edit', function (e) {
            e.stopPropagation();
            openQuickEditDrawer(Number($(this).attr('data-id')), 'general');
        });

        $app.on('click', '.lx-act-quick-var', function (e) {
            e.stopPropagation();
            openQuickEditDrawer(Number($(this).attr('data-id')), 'variations');
        });

        $app.on('click', '#lx-prd-drawer-prev, #lx-prd-drawer-next', function () {
            var tid = Number($(this).attr('data-target-id'));
            if (tid > 0) {
                openQuickEditDrawer(tid, state.drawer.tab);
            }
        });

        $app.on('click', '.lx-prd-drawer-tab', function () {
            var tab = $(this).attr('data-dtab');
            state.drawer.tab = tab;
            $('.lx-prd-drawer-tab').removeClass('is-active');
            $(this).addClass('is-active');
            $('.lx-prd-dtab-pane').hide();
            $('.lx-prd-dtab-pane[data-pane="' + tab + '"]').show();
            if (tab === 'general') {
                initQuickEditEditors();
            }
        });

        $app.on('click', '#lx-prd-drawer-save', saveQuickEditDrawer);

        // WP Media Picker inside Quick Edit Drawer
        $app.on('click', '#lx-qd-pick-image', function () {
            if (typeof wp === 'undefined' || !wp.media) {
                return;
            }
            var frame = wp.media({
                title: 'Chọn ảnh đại diện sản phẩm',
                button: { text: 'Sử dụng ảnh này' },
                multiple: false
            });
            frame.on('select', function () {
                var att = frame.state().get('selection').first().toJSON();
                $('#lx-qd-image-id').val(att.id);
                $('#lx-qd-thumb-preview').attr('src', (att.sizes && att.sizes.thumbnail) ? att.sizes.thumbnail.url : att.url);
            });
            frame.open();
        });

        $app.on('click', '#lx-qd-clear-image', function () {
            $('#lx-qd-image-id').val('0');
            $('#lx-qd-thumb-preview').attr('src', '');
        });

        // More Actions Popover
        $app.on('click', '.lx-act-more', function (e) {
            e.stopPropagation();
            var pid = Number($(this).attr('data-id'));
            var p = findProductById(pid);
            if (!p) {
                return;
            }
            closeAllPopovers();
            var $pop = $('#lx-prd-more-popover');
            var isTrash = p.status === 'trash';

            var html = isTrash
                ? '<button type="button" class="lx-prd-pop-item lx-act-restore" data-id="' + pid + '"><span class="dashicons dashicons-undo"></span>Khôi phục sản phẩm</button>' +
                  '<button type="button" class="lx-prd-pop-item is-danger lx-act-del-perm" data-id="' + pid + '"><span class="dashicons dashicons-trash"></span>Xóa vĩnh viễn</button>'
                : '<button type="button" class="lx-prd-pop-item lx-act-quick-edit" data-id="' + pid + '"><span class="dashicons dashicons-edit"></span>Sửa nhanh (Drawer)</button>' +
                  '<a href="' + esc(p.editUrl) + '" class="lx-prd-pop-item"><span class="dashicons dashicons-admin-tools"></span>Chỉnh sửa đầy đủ</a>' +
                  '<a href="' + esc(p.viewUrl) + '" target="_blank" class="lx-prd-pop-item"><span class="dashicons dashicons-visibility"></span>Xem trước sản phẩm</a>' +
                  (cfg.canDuplicate ? '<button type="button" class="lx-prd-pop-item lx-act-duplicate" data-id="' + pid + '"><span class="dashicons dashicons-admin-page"></span>Nhân bản sản phẩm</button>' : '') +
                  (cfg.canEditOrders && !isOutOfStockEntity(p) ? '<div class="lx-prd-pop-divider"></div><button type="button" class="lx-prd-pop-item lx-act-add-pos" data-id="' + pid + '"><span class="dashicons dashicons-plus-alt"></span>Thêm vào đơn hàng</button><button type="button" class="lx-prd-pop-item lx-act-sell-now" data-id="' + pid + '"><span class="dashicons dashicons-cart"></span>Bán ngay (POS)</button>' : '') +
                  '<div class="lx-prd-pop-divider"></div>' +
                  '<button type="button" class="lx-prd-pop-item lx-act-toggle-publish" data-id="' + pid + '"><span class="dashicons dashicons-controls-play"></span>' + (p.status === 'publish' ? 'Ngừng bán (Chuyển Nháp)' : 'Bật kinh doanh (Xuất bản)') + '</button>' +
                  '<button type="button" class="lx-prd-pop-item lx-act-toggle-featured" data-id="' + pid + '"><span class="dashicons dashicons-star-filled"></span>' + (p.featured ? 'Bỏ đánh dấu nổi bật' : 'Đánh dấu nổi bật') + '</button>' +
                  (p.canDelete ? '<button type="button" class="lx-prd-pop-item is-danger lx-act-trash" data-id="' + pid + '"><span class="dashicons dashicons-trash"></span>Xóa vào thùng rác</button>' : '');

            $pop.html(html).addClass('is-open').attr('aria-hidden', 'false');
            positionPopover($pop, this);
        });

        // Quick Row Actions
        $scope.on('click', '.lx-act-duplicate', function () {
            var pid = Number($(this).attr('data-id'));
            closeAllPopovers();
            $.post(cfg.ajaxUrl, { action: 'lx_prd_duplicate', security: cfg.nonce, product_id: pid }).done(function (res) {
                if (res && res.success) {
                    showToast(cfg.i18n.duplicated, 'success');
                    fetchProducts(true);
                } else {
                    showToast((res && res.data && res.data.message) ? res.data.message : cfg.i18n.errorGeneric, 'error');
                }
            });
        });

        $scope.on('click', '.lx-act-toggle-publish', function () {
            var pid = Number($(this).attr('data-id'));
            var p = findProductById(pid);
            closeAllPopovers();
            if (!p) {
                return;
            }
            commitInlineUpdate(pid, 'status', p.status === 'publish' ? 'draft' : 'publish', function () {
                renderWorkspaceBody();
            });
        });

        $scope.on('click', '.lx-act-trash, .lx-act-restore, .lx-act-del-perm', function () {
            var $btn = $(this);
            var pid = Number($btn.attr('data-id'));
            var mode = $btn.hasClass('lx-act-restore') ? 'restore' : ($btn.hasClass('lx-act-del-perm') ? 'force' : 'trash');
            closeAllPopovers();

            if (mode === 'force' && !window.confirm('Xóa vĩnh viễn sản phẩm #' + pid + '? Hành động này không thể hoàn tác!')) {
                return;
            }
            $.post(cfg.ajaxUrl, { action: 'lx_prd_delete', security: cfg.nonce, product_id: pid, mode: mode }).done(function (res) {
                if (res && res.success) {
                    showToast(mode === 'restore' ? cfg.i18n.restored : (mode === 'force' ? cfg.i18n.deletedPerm : cfg.i18n.trashed), 'success');
                    fetchProducts(true);
                } else {
                    showToast((res && res.data && res.data.message) ? res.data.message : cfg.i18n.errorGeneric, 'error');
                }
            });
        });

        // POS Quick Order Actions
        $scope.on('click', '.lx-act-add-pos', function () {
            closeAllPopovers();
            addProductToPos(Number($(this).attr('data-id')), false);
        });

        $scope.on('click', '.lx-act-sell-now', function () {
            closeAllPopovers();
            destroyQuickEditEditors();
            $('#lx-prd-edit-drawer').removeClass('is-open').attr('aria-hidden', 'true');
            addProductToPos(Number($(this).attr('data-id')), true);
        });

        $app.on('click', '.lx-pick-var-add', function () {
            var $b = $(this);
            if ($b.is(':disabled') || $b.attr('data-in-stock') === '0') {
                return;
            }
            var openDrawer = $b.attr('data-open-drawer') === '1';
            $('#lx-prd-var-pick-modal').removeClass('is-open').attr('aria-hidden', 'true');
            pushItemToPosCart({
                productId: Number($b.attr('data-pid')),
                variationId: Number($b.attr('data-vid')),
                name: $b.attr('data-name'),
                sku: $b.attr('data-sku'),
                thumbUrl: $b.attr('data-thumb'),
                price: Number($b.attr('data-price') || 0)
            }, openDrawer);
        });

        $app.on('click', '#lx-prd-open-pos-btn, #lx-prd-float-cart', openPosDrawer);
        $app.on('click', '#lx-prd-pos-clear', function () {
            state.posCart = [];
            savePosCart();
            renderPosDrawerBody();
        });

        $app.on('click', '.lx-pos-qty-btn', function () {
            var idx = Number($(this).attr('data-idx'));
            var delta = Number($(this).attr('data-delta'));
            if (state.posCart[idx]) {
                state.posCart[idx].qty = Math.max(1, Number(state.posCart[idx].qty) + delta);
                savePosCart();
                renderPosDrawerBody();
            }
        });

        $app.on('change', '.lx-pos-qty-input', function () {
            var idx = Number($(this).attr('data-idx'));
            if (state.posCart[idx]) {
                state.posCart[idx].qty = Math.max(1, Number($(this).val() || 1));
                savePosCart();
                renderPosDrawerBody();
            }
        });

        $app.on('click', '.lx-pos-remove-item', function () {
            var idx = Number($(this).attr('data-idx'));
            state.posCart.splice(idx, 1);
            savePosCart();
            renderPosDrawerBody();
        });

        // POS Customer Search & Select
        var posCustTimer = null;
        function searchPosCustomers(q) {
            var $dd = $('#lx-pos-cust-dropdown');
            $dd.html('<div style="padding:8px 10px;font-size:12px;color:#64748b;">Đang tìm khách hàng...</div>').addClass('is-open');
            $.post(cfg.ajaxUrl, {
                action: 'lx_prd_pos_search_customers',
                security: cfg.nonce,
                q: q || ''
            }).done(function (res) {
                var list = (res && res.success && res.data && res.data.customers) ? res.data.customers : [];
                if (!list.length) {
                    $dd.html('<div style="padding:8px 10px;font-size:12px;color:#64748b;">Không có khách hàng khớp. Tiếp tục nhập để tạo khách mới.</div>');
                    return;
                }
                var html = list.map(function (c) {
                    var metaParts = [];
                    if (c.phone) metaParts.push(c.phone);
                    if (c.email) metaParts.push(c.email);
                    if (c.address) metaParts.push(c.address);
                    return '<button type="button" class="lx-prd-cust-opt" ' +
                        'data-cid="' + esc(c.customerId || 0) + '" ' +
                        'data-name="' + esc(c.name || '') + '" ' +
                        'data-phone="' + esc(c.phone || '') + '" ' +
                        'data-email="' + esc(c.email || '') + '" ' +
                        'data-address="' + esc(c.address || '') + '">' +
                        '<div style="min-width:0;">' +
                            '<div class="lx-prd-cust-opt-name">' + esc(c.name) + '</div>' +
                            (metaParts.length ? '<div class="lx-prd-cust-opt-meta">' + esc(metaParts.join(' · ')) + '</div>' : '') +
                        '</div>' +
                        (c.orderCount > 0 ? '<span class="lx-prd-count-pill" style="flex-shrink:0;">' + c.orderCount + ' đơn</span>' : '') +
                    '</button>';
                }).join('');
                $dd.html(html).addClass('is-open');
            }).fail(function () {
                $dd.removeClass('is-open');
            });
        }

        $app.on('focus', '#lx-pos-name', function () {
            searchPosCustomers($.trim($(this).val()));
        });

        $app.on('input', '#lx-pos-name', function () {
            var val = $.trim($(this).val());
            $(this).css('border-color', '');
            $('#lx-pos-cust-error').hide();
            $('#lx-pos-customer-id').val('0');
            $('#lx-pos-cust-linked-wrap').html('');
            clearTimeout(posCustTimer);
            posCustTimer = setTimeout(function () {
                searchPosCustomers(val);
            }, 220);
        });

        $app.on('click', '.lx-prd-cust-opt', function () {
            var $opt = $(this);
            var cid = Number($opt.attr('data-cid') || 0);
            var name = $opt.attr('data-name') || '';
            $('#lx-pos-customer-id').val(cid);
            $('#lx-pos-name').val(name).css('border-color', '');
            $('#lx-pos-cust-error').hide();
            $('#lx-pos-phone').val($opt.attr('data-phone') || '');
            $('#lx-pos-email').val($opt.attr('data-email') || '');
            $('#lx-pos-address').val($opt.attr('data-address') || '');
            $('#lx-pos-cust-dropdown').removeClass('is-open');
            if (cid > 0) {
                $('#lx-pos-cust-linked-wrap').html(
                    '<span class="lx-prd-cust-linked">Đã chọn tài khoản #' + cid + ' <button type="button" id="lx-pos-unlink-cust" title="Bỏ liên kết">&times;</button></span>'
                );
            } else {
                $('#lx-pos-cust-linked-wrap').html(
                    '<span class="lx-prd-cust-linked">Đã điền từ lịch sử khách hàng <button type="button" id="lx-pos-unlink-cust" title="Xóa">&times;</button></span>'
                );
            }
        });

        $app.on('click', '#lx-pos-unlink-cust', function () {
            $('#lx-pos-customer-id').val('0');
            $('#lx-pos-cust-linked-wrap').html('');
        });

        $(document).on('click', function (e) {
            if (!$(e.target).closest('.lx-prd-cust-search-wrap').length) {
                $('#lx-pos-cust-dropdown').removeClass('is-open');
            }
        });

        $app.on('change', '#lx-pos-include-shipping', function () {
            var checked = $(this).is(':checked');
            var $totEl = $('#lx-pos-total-amount');
            var sub = Number($totEl.data('subtotal') || 0);
            var fee = Number($totEl.data('ship-fee') || 0);
            var finalTot = sub + (checked ? fee : 0);
            $totEl.text(formatMoney(finalTot));
            $('#lx-pos-shipping-fee-display').text(checked ? ('+' + formatMoney(fee)) : '0đ');
        });

        $app.on('click', '#lx-prd-pos-submit', function () {
            if (!state.posCart.length) {
                showToast('Vui lòng thêm ít nhất 1 sản phẩm vào đơn hàng.', 'error');
                return;
            }
            var custName = $.trim($('#lx-pos-name').val());
            var custId = Number($('#lx-pos-customer-id').val() || 0);
            if (!custName && custId <= 0) {
                $('#lx-pos-name').css('border-color', '#dc2626').trigger('focus');
                $('#lx-pos-cust-error').show();
                showToast('Vui lòng nhập hoặc chọn khách hàng trước khi tạo đơn.', 'error');
                return;
            }
            var $btn = $(this);
            $btn.prop('disabled', true).text('Đang tạo đơn...');
            $.post(cfg.ajaxUrl, {
                action: 'lx_prd_pos_create_order',
                security: cfg.nonce,
                items: state.posCart.map(function (it) { return { productId: it.productId, variationId: it.variationId || 0, qty: it.qty }; }),
                customer_id: $('#lx-pos-customer-id').val(),
                customer_name: $('#lx-pos-name').val(),
                customer_phone: $('#lx-pos-phone').val(),
                customer_email: $('#lx-pos-email').val(),
                address: $('#lx-pos-address').val(),
                payment_method: $('#lx-pos-payment').val(),
                order_status: $('#lx-pos-status').val(),
                note: $('#lx-pos-note').val(),
                include_shipping: ($('#lx-pos-include-shipping').length ? ($('#lx-pos-include-shipping').is(':checked') ? 1 : 0) : 1)
            }).done(function (res) {
                $btn.prop('disabled', false).text('Tạo đơn hàng WooCommerce');
                if (res && res.success && res.data) {
                    state.posCart = [];
                    savePosCart();
                    showToast(cfg.i18n.posOrderCreated, 'success');
                    renderPosDrawerBody(res.data);
                    if (res.data.stats) {
                        state.stats = res.data.stats;
                        renderKPIs();
                    }
                    fetchProducts(false);
                } else {
                    showToast((res && res.data && res.data.message) ? res.data.message : cfg.i18n.errorGeneric, 'error');
                }
            }).fail(function () {
                $btn.prop('disabled', false).text('Tạo đơn hàng WooCommerce');
                showToast(cfg.i18n.errorGeneric, 'error');
            });
        });

        // Bulk Bar events
        $app.on('change', '#lx-prd-bulk-action', function () {
            renderBulkParams($(this).val());
        });

        $app.on('change', '#lx-bp-price-target', function () {
            var isClear = $(this).val() === 'clear_sale';
            $('#lx-bp-price-val').toggle(!isClear);
        });

        $app.on('change', '#lx-bp-stock-mode', function () {
            var isStatus = $(this).val() === 'status_only';
            $('#lx-bp-stock-qty').toggle(!isStatus);
            $('#lx-bp-stock-status').toggle(isStatus);
        });

        $app.on('click', '#lx-prd-bulk-clear-btn', function () {
            state.selectedIds = [];
            renderWorkspaceBody();
            renderBulkBar();
        });

        $app.on('click', '#lx-prd-bulk-preview-btn', openBulkPreviewModal);
        $app.on('click', '#lx-prd-bulk-confirm-btn', executeConfirmedBulk);

        // Close Drawers & Modals
        $app.on('click', '[data-close-drawer]', function () {
            var sel = $(this).attr('data-close-drawer');
            if (sel === '#lx-prd-edit-drawer') {
                destroyQuickEditEditors();
            }
            $(sel).removeClass('is-open').attr('aria-hidden', 'true');
        });
        $app.on('click', '[data-close-modal]', function () {
            var sel = $(this).attr('data-close-modal');
            $(sel).removeClass('is-open').attr('aria-hidden', 'true');
        });
    }

    /* ======================================================================
       Boot Application
       ====================================================================== */
    $app.html(buildShellHtml());
    renderKPIs();
    renderFilterChips();
    renderWorkspaceBody();
    renderPagination();
    updatePosBadge();
    bindEvents();

})(jQuery);
