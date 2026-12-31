(function ($) {
    'use strict';

    if (typeof window.lxOrdersConfig === 'undefined') {
        return;
    }

    var cfg = window.lxOrdersConfig;
    var state = {
        reportData: null,
        chartMetric: 'revenue',
        currentPeriod: '30days',
        currentOrderId: 0,
        currentOrderData: null,
        visibleOrderIds: [],
        popoverOrderId: 0,
        morePopoverOrderId: 0,
        activePopover: null,
        liveEnabled: true,
        soundEnabled: true,
        lastKnownMaxOrderId: (cfg.initialSnapshot && Number(cfg.initialSnapshot.maxId)) || 0,
        lastTotalCount: (cfg.initialSnapshot && Number(cfg.initialSnapshot.totalCount)) || 0,
        lastSignature: (cfg.initialSnapshot && cfg.initialSnapshot.signature) || '',
        lastCheckedAtMs: Date.now(),
        pendingTableSync: false,
        pendingNewOrderIds: [],
        isSyncingTable: false,
        isCheckingLive: false,
        pollTimer: null,
        unreadNewCount: 0,
        unreadOrdersCount: Number(cfg.unreadCount || 0),
        markingSeenIds: {},
        updatingStatusIds: {},
        baseDocTitle: document.title || '',
        stickyNewOrders: [],
        stickyAlertShownAt: 0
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

    function formatShortMoney(val) {
        var num = Number(val) || 0;
        if (num >= 1000000000) {
            return (num / 1000000000).toFixed(1).replace(/\.0$/, '') + ' tỷ';
        }
        if (num >= 1000000) {
            return (num / 1000000).toFixed(1).replace(/\.0$/, '') + ' tr';
        }
        if (num >= 1000) {
            return Math.round(num / 1000) + 'k';
        }
        return String(Math.round(num));
    }

    function formatNumber(val) {
        return (Number(val) || 0).toLocaleString('vi-VN');
    }

    function showToast(message, type) {
        var $wrap = $('#lx-orders-toast-wrap');
        if (!$wrap.length) {
            return;
        }
        var cls = type === 'error' ? 'is-error' : (type === 'success' ? 'is-success' : '');
        var icon = type === 'error' ? 'dashicons-warning' : 'dashicons-yes-alt';
        var $toast = $('<div class="lx-ord-toast ' + cls + '"><span class="dashicons ' + icon + '"></span><span>' + escHtml(message) + '</span></div>');
        $wrap.append($toast);
        setTimeout(function () {
            $toast.fadeOut(200, function () {
                $(this).remove();
            });
        }, 2600);
    }

    function copyToClipboard(text) {
        if (!text) {
            return;
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function () {
                showToast(cfg.i18n.copied, 'success');
            }).catch(function () {
                fallbackCopy(text);
            });
        } else {
            fallbackCopy(text);
        }
    }

    function fallbackCopy(text) {
        var $ta = $('<textarea>').css({ position: 'fixed', left: '-9999px', top: '-9999px' }).val(text).appendTo('body');
        $ta[0].select();
        try {
            document.execCommand('copy');
            showToast(cfg.i18n.copied, 'success');
        } catch (err) {
            showToast(cfg.i18n.errorGeneric, 'error');
        }
        $ta.remove();
    }

    /* ======================================================================
       1. Wrap WordPress List Table into Unified Clean Card
       ====================================================================== */
    function enhanceTableContainer() {
        var $wrap = $('#wpbody-content > .wrap');
        if (!$wrap.length || $wrap.find('.lx-ord-table-card').length) {
            return;
        }

        var $views = $wrap.children('ul.subsubsub');
        var $form = $wrap.children('#wc-orders-filter, #posts-filter');

        if ($views.length || $form.length) {
            var $card = $('<div class="lx-ord-table-card"></div>');
            var $headBar = $('<div class="lx-ord-table-head-bar"></div>');

            if ($views.length) {
                $views.find('li').each(function () {
                    var nodes = this.childNodes;
                    for (var i = nodes.length - 1; i >= 0; i--) {
                        if (nodes[i].nodeType === 3) {
                            nodes[i].nodeValue = nodes[i].nodeValue.replace(/\|/g, '');
                        }
                    }
                });
                $views.before($card);
                $headBar.append($views);
            } else {
                $form.before($card);
            }

            // Move search box into the top head bar beside status tabs, keeping all controls linked to the form
            var $searchBox = $form.find('> p.search-box');
            if ($searchBox.length) {
                var formId = $form.attr('id') || 'wc-orders-filter';
                if (!$form.attr('id')) {
                    $form.attr('id', formId);
                }
                $searchBox.find('input, select, button').attr('form', formId);
                $headBar.append($searchBox);
            }

            $card.append($headBar);

            var $quickTags = $('#lx-ord-quick-tags');
            if ($quickTags.length) {
                $headBar.append($quickTags);
            }

            if ($form.length) {
                $card.append($form);

                // Assemble structured filter panel: move WC month select & submit button cleanly inside .lx-jp-filters-panel
                var $topNav = $form.find('.tablenav.top');
                if ($topNav.length) {
                    var $filtersWrap = $topNav.find('#lx-jp-filters-wrap').first();
                    var $filterPanel = $topNav.find('.lx-jp-filters-panel').first();
                    if ($filterPanel.length) {
                        var $monthSel = $topNav.find('select[name="m"]');
                        if ($monthSel.length && !$monthSel.closest('.lx-jp-filter-field').length) {
                            var $mWrap = $('<div class="lx-jp-filter-field"><label class="lx-jp-filter-label" for="filter-by-date">Tháng đặt hàng</label></div>');
                            $mWrap.append($monthSel);
                            $filterPanel.prepend($mWrap);
                        }
                        var $submitBtn = $topNav.find('#order-query-submit, #post-query-submit').first();
                        if ($submitBtn.length) {
                            $submitBtn.val('Áp dụng');
                            $filterPanel.append($submitBtn);
                        }
                        var $resetBtn = $filterPanel.find('.lx-ord-reset-btn');
                        if ($resetBtn.length) {
                            $filterPanel.append($resetBtn);
                        }
                    }

                    // Inject clean collapsible "Bộ lọc" button into the head bar
                    if ($filtersWrap.length && !$('#lx-orders-toggle-filters').length) {
                        var activeCnt = Number($filtersWrap.attr('data-active-count') || 0);
                        var isOpen = $filtersWrap.hasClass('is-open');
                        var $filterToggle = $(
                            '<button type="button" id="lx-orders-toggle-filters" class="lx-ord-ctl-btn lx-jp-filter-toggle' + (isOpen ? ' is-open' : '') + (activeCnt > 0 ? ' has-active' : '') + '" aria-expanded="' + (isOpen ? 'true' : 'false') + '">' +
                                '<span class="dashicons dashicons-filter"></span>' +
                                '<span>Bộ lọc</span>' +
                                (activeCnt > 0 ? '<span class="lx-jp-filter-cnt">' + activeCnt + '</span>' : '') +
                            '</button>'
                        );
                        $headBar.append($filterToggle);
                        $filterToggle.on('click', function () {
                            var nowOpen = $filtersWrap.toggleClass('is-open').hasClass('is-open');
                            $(this).toggleClass('is-open', nowOpen).attr('aria-expanded', nowOpen ? 'true' : 'false');
                        });
                    }

                    // Keep bulk actions left and pagination right on a single crisp row
                    var $bulkBox = $topNav.find('> .alignleft.actions.bulkactions');
                    var $pagesBox = $topNav.find('> .tablenav-pages');
                    if ($bulkBox.length || $pagesBox.length) {
                        var $bpRow = $('<div class="lx-jp-bulk-page-row"></div>');
                        if ($bulkBox.length) {
                            $bpRow.append($bulkBox);
                        }
                        if ($pagesBox.length) {
                            $bpRow.append($pagesBox);
                        }
                        $topNav.append($bpRow);
                    }
                }

                // Wrap table in horizontal scroll container
                var $table = $form.find('table.wp-list-table');
                if ($table.length && !$table.parent().hasClass('lx-ord-table-scroll')) {
                    $table.wrap('<div class="lx-ord-table-scroll"></div>');
                }
                // Show _created_via select only if actively filtered
                var $createdVia = $form.find('select[name="_created_via"]');
                if ($createdVia.length && $createdVia.val()) {
                    $createdVia.addClass('is-active-filter');
                }
            }
        }
    }

    function initCustomerSelect2() {
        var $sel = $('#lx-customer-smart-filter');
        if (!$sel.length) {
            return;
        }
        var initFn = $.fn.selectWoo ? 'selectWoo' : ($.fn.select2 ? 'select2' : '');
        if (!initFn) {
            return;
        }

        $sel[initFn]({
            allowClear: true,
            placeholder: $sel.data('placeholder') || 'Tìm khách (Tên, SĐT, Email)...',
            minimumInputLength: 0,
            dropdownCssClass: 'lx-ord-s2-dropdown',
            width: 'resolve',
            language: {
                searching: function () { return 'Đang tìm khách hàng...'; },
                noResults: function () { return 'Không tìm thấy khách hàng phù hợp'; },
                errorLoading: function () { return 'Không thể tải danh sách khách hàng'; },
                inputTooShort: function () { return 'Nhập tên, SĐT hoặc email khách'; }
            },
            ajax: {
                url: cfg.ajaxUrl,
                dataType: 'json',
                delay: 220,
                data: function (params) {
                    return {
                        action: 'lx_orders_search_customers',
                        security: cfg.nonce,
                        q: params.term || ''
                    };
                },
                processResults: function (data) {
                    return {
                        results: (data && data.results) ? data.results : []
                    };
                },
                cache: true
            },
            templateResult: function (item) {
                if (!item || item.loading || !item.id) {
                    return item ? item.text : '';
                }
                var subParts = [];
                if (item.phone) {
                    subParts.push(escHtml(item.phone));
                }
                if (item.email) {
                    subParts.push(escHtml(item.email));
                }
                var subHtml = subParts.length ? subParts.join(' · ') : 'Khách chưa có SĐT/Email';

                return $(
                    '<div class="lx-ord-s2-option">' +
                        '<div class="lx-ord-s2-item-top">' +
                            '<span>' + escHtml(item.name || item.text) + '</span>' +
                            '<span class="lx-ord-s2-count">' + escHtml(item.orderCount || 1) + ' đơn</span>' +
                        '</div>' +
                        '<div class="lx-ord-s2-item-sub">' + subHtml + '</div>' +
                    '</div>'
                );
            },
            templateSelection: function (item) {
                return (item && item.text) ? item.text : '';
            }
        });

        $sel.on('select2:select', function () {
            $(this).closest('form').trigger('submit');
        });

        $sel.on('select2:clear', function () {
            $(this).empty();
            $(this).closest('form').trigger('submit');
        });
    }

    /* ======================================================================
       2. Report Dashboard & Smooth Area/Line Chart (1:1 Pixel ViewBox)
       ====================================================================== */
    function renderDeltaBadge($el, delta) {
        if (!delta || !delta.text) {
            $el.text('').removeClass('is-up is-down').hide();
            return;
        }
        $el.text(delta.text)
            .removeClass('is-up is-down')
            .addClass(delta.direction === 'up' ? 'is-up' : 'is-down')
            .show();
    }

    function renderReport(data) {
        if (!data || !data.kpis) {
            return;
        }
        state.reportData = data;

        var k = data.kpis;
        $('#lx-kpi-gross-rev').text(k.grossRevenueFmt || '0');
        $('#lx-kpi-comp-rev').text(k.completedRevenueFmt || '0');
        renderDeltaBadge($('#lx-kpi-rev-delta'), k.revenueDelta);

        $('#lx-kpi-total-orders').text(formatNumber(k.totalOrders));
        $('#lx-kpi-today-orders').text(formatNumber(k.todayOrders));
        $('#lx-kpi-aov').text(k.aovFmt || '0');
        renderDeltaBadge($('#lx-kpi-ord-delta'), k.ordersDelta);

        $('#lx-kpi-need-action').text(formatNumber(k.needActionCount));
        $('#lx-kpi-processing').text(formatNumber(k.processingCount));
        $('#lx-kpi-pending').text(formatNumber(k.pendingHoldCount));

        $('#lx-kpi-delivering').text(formatNumber(k.deliveringCount));
        $('#lx-kpi-delivering-amt').text(k.deliveringAmountFmt || '0');

        $('#lx-kpi-completed').text(formatNumber(k.completedCount));
        $('#lx-kpi-comp-rate').text((k.completionRate || 0) + '%');
        $('#lx-kpi-cancelled').text(formatNumber(k.cancelledCount));

        $('#lx-chart-period-label').text(data.periodLabel || '');

        renderSvgChart(data.chart || []);
        renderPaymentsList(data.payments || []);
        renderTopProducts(data.topProducts || []);
    }

    function buildSmoothPath(pts) {
        if (!pts.length) {
            return '';
        }
        if (pts.length === 1) {
            return 'M' + pts[0].x.toFixed(1) + ',' + pts[0].y.toFixed(1);
        }
        var d = 'M' + pts[0].x.toFixed(1) + ',' + pts[0].y.toFixed(1);
        for (var i = 0; i < pts.length - 1; i++) {
            var p0 = pts[i];
            var p1 = pts[i + 1];
            var cx = (p0.x + p1.x) / 2;
            d += ' C' + cx.toFixed(1) + ',' + p0.y.toFixed(1) + ' ' + cx.toFixed(1) + ',' + p1.y.toFixed(1) + ' ' + p1.x.toFixed(1) + ',' + p1.y.toFixed(1);
        }
        return d;
    }

    function renderSvgChart(series) {
        var $container = $('#lx-orders-svg-chart');
        $container.empty();

        if (!series.length) {
            $container.html('<div class="lx-ord-empty-mini">' + escHtml(cfg.i18n.noOrders) + '</div>');
            $('#lx-ord-chart-peak').text('');
            $('#lx-ord-chart-avg').text('');
            return;
        }

        var metric = state.chartMetric;
        var maxVal = 0;
        var maxOrders = 0;
        var sumVal = 0;
        var peakIdx = 0;
        series.forEach(function (d, idx) {
            var v = metric === 'orders' ? Number(d.orders || 0) : Number(d.revenue || 0);
            var o = Number(d.orders || 0);
            sumVal += v;
            if (v > maxVal) {
                maxVal = v;
                peakIdx = idx;
            }
            if (o > maxOrders) {
                maxOrders = o;
            }
        });
        var avgVal = series.length ? (sumVal / series.length) : 0;
        var peakRow = series[peakIdx] || {};
        $('#lx-ord-chart-peak').text(
            'Đỉnh (' + (peakRow.label || '') + '): ' + (metric === 'orders' ? (formatNumber(maxVal) + ' đơn') : formatShortMoney(maxVal))
        );
        $('#lx-ord-chart-avg').text(
            'TB/ngày: ' + (metric === 'orders' ? (avgVal.toFixed(1) + ' đơn') : formatShortMoney(avgVal))
        );

        if (maxVal <= 0) {
            maxVal = 1;
        }
        if (maxOrders <= 0) {
            maxOrders = 1;
        }

        // Exact pixel width avoids text stretching!
        var w = Math.max(360, $container.width() || 560);
        var h = 180;
        var padLeft = 52;
        var padRight = 16;
        var padTop = 14;
        var padBottom = 24;
        var plotW = w - padLeft - padRight;
        var plotH = h - padTop - padBottom;
        var count = series.length;

        var pts = series.map(function (d, idx) {
            var val = metric === 'orders' ? Number(d.orders || 0) : Number(d.revenue || 0);
            var x = count === 1 ? (padLeft + plotW / 2) : (padLeft + (idx / (count - 1)) * plotW);
            var y = padTop + plotH - (val / maxVal) * plotH;
            return {
                x: x,
                y: y,
                val: val,
                raw: d,
                isPeak: idx === peakIdx && val > 0
            };
        });

        var svg = [
            '<svg viewBox="0 0 ' + w + ' ' + h + '" width="' + w + '" height="' + h + '" role="img" aria-label="Biểu đồ xu hướng">',
            '<defs><linearGradient id="lxChartGrad" x1="0" y1="0" x2="0" y2="1">',
            '<stop offset="0%" stop-color="#0066cc" stop-opacity="0.22"/>',
            '<stop offset="100%" stop-color="#0f2d59" stop-opacity="0.02"/>',
            '</linearGradient></defs>'
        ];

        // Horizontal dashed grid + crisp Y labels
        [0, 0.25, 0.5, 0.75, 1].forEach(function (ratio) {
            var gy = padTop + plotH * (1 - ratio);
            var gVal = maxVal * ratio;
            var yLabel = metric === 'orders' ? Math.round(gVal) : formatShortMoney(gVal);
            svg.push('<line x1="' + padLeft + '" y1="' + gy.toFixed(1) + '" x2="' + (w - padRight) + '" y2="' + gy.toFixed(1) + '" stroke="#e2e8f0" stroke-width="1"' + (ratio > 0 && ratio < 1 ? ' stroke-dasharray="2 3"' : '') + '/>');
            svg.push('<text x="' + (padLeft - 8) + '" y="' + (gy + 3.5).toFixed(1) + '" text-anchor="end" font-size="10.5" fill="#475569" font-weight="600" font-family="Inter, sans-serif">' + escHtml(yLabel) + '</text>');
        });

        // Secondary vertical order-volume bars for dual visual density
        var slotW = count > 1 ? (plotW / (count - 1)) : plotW;
        var barW = Math.max(4, Math.min(18, slotW * 0.42));
        pts.forEach(function (pt) {
            var ordCount = Number(pt.raw.orders || 0);
            if (ordCount > 0) {
                var bh = metric === 'orders' ? ((ordCount / maxVal) * plotH) : ((ordCount / maxOrders) * (plotH * 0.55));
                var by = padTop + plotH - bh;
                svg.push('<rect x="' + (pt.x - barW / 2).toFixed(1) + '" y="' + by.toFixed(1) + '" width="' + barW.toFixed(1) + '" height="' + bh.toFixed(1) + '" rx="2" fill="' + (metric === 'orders' ? '#bfdbfe' : '#e0edff') + '"/>');
            }
        });

        // Area + Smooth Line
        if (pts.length > 1) {
            var linePath = buildSmoothPath(pts);
            var baseLineY = (padTop + plotH).toFixed(1);
            var areaPath = linePath + ' L' + pts[pts.length - 1].x.toFixed(1) + ',' + baseLineY + ' L' + pts[0].x.toFixed(1) + ',' + baseLineY + ' Z';
            svg.push('<path d="' + areaPath + '" fill="url(#lxChartGrad)"/>');
            svg.push('<path d="' + linePath + '" fill="none" stroke="#0f2d59" stroke-width="2.4" stroke-linecap="round"/>');
        }

        var labelStep = count > 14 ? Math.ceil(count / 7) : (count > 8 ? 2 : 1);

        pts.forEach(function (pt, idx) {
            var d = pt.raw;
            var hitX = count === 1 ? padLeft : Math.max(padLeft - 8, pt.x - slotW / 2);
            var hitW = count === 1 ? plotW : slotW;

            svg.push('<g class="lx-ord-chart-group' + (count === 1 || pt.isPeak ? ' is-active' : '') + '">');
            svg.push('<line class="lx-ord-chart-guide" x1="' + pt.x.toFixed(1) + '" y1="' + padTop + '" x2="' + pt.x.toFixed(1) + '" y2="' + (padTop + plotH) + '"/>');
            if (pt.isPeak) {
                svg.push('<circle cx="' + pt.x.toFixed(1) + '" cy="' + pt.y.toFixed(1) + '" r="5.5" fill="#ffcf33" stroke="#0f2d59" stroke-width="2"/>');
            } else {
                svg.push('<circle class="lx-ord-chart-dot" cx="' + pt.x.toFixed(1) + '" cy="' + pt.y.toFixed(1) + '" r="4.5"/>');
            }
            svg.push(
                '<rect class="lx-ord-chart-hit" x="' + hitX.toFixed(1) + '" y="' + padTop + '" width="' + hitW.toFixed(1) + '" height="' + plotH + '" ' +
                'data-px="' + pt.x.toFixed(1) + '" data-py="' + pt.y.toFixed(1) + '" ' +
                'data-date="' + escHtml(d.label) + '" data-orders="' + escHtml(d.orders) + '" data-revenue="' + escHtml(formatNumber(d.revenue) + ' ' + cfg.currency) + '"/>'
            );
            svg.push('</g>');

            if (idx % labelStep === 0 || idx === count - 1) {
                svg.push('<text x="' + pt.x.toFixed(1) + '" y="' + (h - 5) + '" text-anchor="middle" font-size="10.5" fill="#475569" font-weight="600" font-family="Inter, sans-serif">' + escHtml(d.label) + '</text>');
            }
        });

        svg.push('</svg><div class="lx-ord-chart-tooltip"></div>');
        $container.html(svg.join(''));
    }

    function renderPaymentsList(payments) {
        var $el = $('#lx-orders-payment-list');
        var $bar = $('#lx-orders-payment-bar');
        if (!payments.length) {
            $bar.empty();
            $el.html('<div class="lx-ord-empty-mini">' + escHtml(cfg.i18n.noOrders) + '</div>');
            return;
        }
        var palette = ['is-green', 'is-blue', 'is-orange', 'is-cyan', ''];
        var active = payments.filter(function (p) { return Number(p.percent || 0) > 0; });
        if (active.length) {
            $bar.html(
                '<div class="lx-ord-stacked-wrap">' +
                '<div class="lx-ord-stacked-bar">' +
                active.map(function (p, i) {
                    return '<span class="lx-ord-stacked-seg ' + palette[i % palette.length] + '" style="width:' + Math.max(2, Number(p.percent || 0)) + '%" title="' + escHtml(p.label + ': ' + p.percent + '%') + '"></span>';
                }).join('') +
                '</div>' +
                '<div class="lx-ord-stacked-legend">' +
                active.slice(0, 3).map(function (p, i) {
                    return '<span class="lx-ord-leg-item"><i class="lx-ord-leg-dot ' + palette[i % palette.length] + '"></i>' + escHtml(p.label) + ' <strong>' + escHtml(p.percent) + '%</strong></span>';
                }).join('') +
                '</div></div>'
            );
        } else {
            $bar.empty();
        }
        var html = payments.map(function (p, i) {
            var cls = palette[i % palette.length];
            return '<div class="lx-ord-pay-row">' +
                '<div class="lx-ord-pay-row-top">' +
                    '<span>' + escHtml(p.label) + '</span>' +
                    '<strong>' + escHtml(p.orders) + ' đơn (' + escHtml(p.percent) + '%)</strong>' +
                '</div>' +
                '<div class="lx-ord-pay-bar-bg"><div class="lx-ord-pay-bar-fill ' + cls + '" style="width:' + Math.min(100, Number(p.percent) || 0) + '%"></div></div>' +
                '<div class="lx-ord-pay-rev">Doanh thu: ' + escHtml(p.revenueFmt) + '</div>' +
            '</div>';
        }).join('');
        $el.html(html);
    }

    function renderTopProducts(items) {
        var $el = $('#lx-orders-top-products');
        if (!items.length) {
            $el.html('<div class="lx-ord-empty-mini">' + escHtml(cfg.i18n.noOrders) + '</div>');
            return;
        }
        var html = items.map(function (item, idx) {
            var rCls = idx === 0 ? ' is-r1' : (idx === 1 ? ' is-r2' : (idx === 2 ? ' is-r3' : ''));
            return '<a href="' + escHtml(item.searchUrl) + '" class="lx-ord-top-row" title="Lọc các đơn chứa sản phẩm này">' +
                '<span class="lx-ord-top-rank' + rCls + '">' + (idx + 1) + '</span>' +
                '<span class="lx-ord-top-name">' + escHtml(item.name) + '</span>' +
                '<span class="lx-ord-top-meta"><strong>' + escHtml(item.qty) + ' sp</strong>' + escHtml(item.revenueFmt) + '</span>' +
            '</a>';
        }).join('');
        $el.html(html);
    }

    function fetchReport(period, dateFrom, dateTo, options) {
        var opts = options || {};
        state.currentPeriod = period;
        var $body = $('#lx-orders-report-body');
        if (!opts.silent) {
            $body.addClass('is-loading');
        }

        $.post(cfg.ajaxUrl, {
            action: 'lx_orders_report_data',
            security: cfg.nonce,
            period: period,
            date_from: dateFrom || '',
            date_to: dateTo || ''
        }).done(function (res) {
            if (res && res.success && res.data) {
                renderReport(res.data);
            } else if (!opts.silent) {
                showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
            }
        }).fail(function () {
            if (!opts.silent) {
                showToast(cfg.i18n.errorGeneric, 'error');
            }
        }).always(function () {
            $body.removeClass('is-loading');
        });
    }

    /* ======================================================================
       2B. Real-Time Order Auto-Sync (No Manual F5 Required)
       ====================================================================== */
    function playNewOrderChime() {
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
            var notes = [880, 1174.66];
            notes.forEach(function (freq, idx) {
                var osc = ctx.createOscillator();
                var gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freq, now + idx * 0.12);
                gain.gain.setValueAtTime(0.001, now + idx * 0.12);
                gain.gain.exponentialRampToValueAtTime(0.08, now + idx * 0.12 + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.12 + 0.22);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(now + idx * 0.12);
                osc.stop(now + idx * 0.12 + 0.24);
            });
            setTimeout(function () {
                if (ctx && typeof ctx.close === 'function') {
                    ctx.close();
                }
            }, 600);
        } catch (err) {
            // Browser autoplay policy blocked before user interaction — ignore safely.
        }
    }

    function updateDocTitleUnread() {
        if (state.unreadNewCount > 0) {
            document.title = '(' + state.unreadNewCount + ' mới) ' + state.baseDocTitle;
        } else if (state.baseDocTitle) {
            document.title = state.baseDocTitle;
        }
    }

    function isTableBusyForAutoRefresh() {
        if ($('#lx-order-drawer').hasClass('is-open')) {
            return true;
        }
        if ($('#lx-status-popover').hasClass('is-open') || $('#lx-more-actions-popover').hasClass('is-open')) {
            return true;
        }
        if ($('#the-list input[type="checkbox"]:checked').length > 0) {
            return true;
        }
        var $active = $(document.activeElement);
        if ($active.length && $active.is('input, textarea, select') && $active.closest('#wc-orders-filter, #posts-filter, .lx-ord-table-head-bar').length) {
            return true;
        }
        return false;
    }

    function showPendingBanner(message) {
        $('#lx-orders-live-banner-msg').text(message);
        $('#lx-orders-live-banner').removeClass('is-hidden');
    }

    function hidePendingBanner() {
        $('#lx-orders-live-banner').addClass('is-hidden');
    }

    function pushStickyNewOrdersAlert(newOrders) {
        if (!Array.isArray(newOrders) || !newOrders.length) {
            return;
        }
        var existingMap = {};
        state.stickyNewOrders.forEach(function (item) {
            existingMap[Number(item.id)] = true;
        });
        for (var i = newOrders.length - 1; i >= 0; i--) {
            var ord = newOrders[i];
            if (ord && ord.id && !existingMap[Number(ord.id)]) {
                state.stickyNewOrders.unshift(ord);
                existingMap[Number(ord.id)] = true;
            }
        }

        var count = state.stickyNewOrders.length;
        if (!count) {
            return;
        }

        $('#lx-sticky-alert-title').text('Có ' + count + ' đơn hàng mới vừa về!');
        $('#lx-sticky-alert-sub').text('Bảng đơn hàng & báo cáo đã tự động đồng bộ không cần F5');

        var preview = state.stickyNewOrders.slice(0, 5);
        var listHtml = preview.map(function (o) {
            var items = Array.isArray(o.items) ? o.items : [];
            var itemsHtml = '';
            if (items.length) {
                itemsHtml = '<table class="lx-sa-items-table"><tbody>' +
                    items.map(function (it) {
                        return '<tr>' +
                            '<td class="lx-sa-item-name">' + escHtml(it.name) + '</td>' +
                            '<td class="lx-sa-item-qty">' + escHtml(it.unitPriceFmt) + ' &times; ' + escHtml(it.qty) + '</td>' +
                            '<td class="lx-sa-item-total">' + escHtml(it.lineTotalFmt) + '</td>' +
                        '</tr>';
                    }).join('') +
                '</tbody></table>';
            } else {
                itemsHtml = '<div class="lx-sa-no-items">Đơn tạo qua ' + escHtml(o.viaLabel || 'hệ thống') + (o.customerNote ? (' — ' + escHtml(o.customerNote)) : '') + '</div>';
            }

            var metaParts = [];
            if (o.customer) {
                metaParts.push('<strong>' + escHtml(o.customer) + '</strong>');
            }
            if (o.phone) {
                metaParts.push(escHtml(o.phone));
            }
            if (o.createdAt) {
                metaParts.push(escHtml(o.createdAt));
            }

            var priceBits = [];
            if (o.subtotalFmt) {
                priceBits.push('<span>Tạm tính: <strong>' + escHtml(o.subtotalFmt) + '</strong></span>');
            }
            if (o.shippingFmt) {
                priceBits.push('<span>Ship: <strong>' + escHtml(o.shippingFmt) + '</strong></span>');
            }
            if (o.discountFmt) {
                priceBits.push('<span class="is-discount">Giảm: <strong>-' + escHtml(o.discountFmt) + '</strong></span>');
            }
            if (o.paymentMethod) {
                priceBits.push('<span>TT: <strong>' + escHtml(o.paymentMethod) + '</strong></span>');
            }

            return '<div class="lx-sa-order-card">' +
                '<div class="lx-sa-order-head">' +
                    '<div class="lx-sa-order-left">' +
                        '<span class="lx-sa-num">#' + escHtml(o.number) + '</span>' +
                        '<span class="lx-ord-status-badge status-' + escHtml(o.status || 'processing') + '">' + escHtml(o.statusLabel) + '</span>' +
                        '<span class="lx-sa-cust-meta">' + metaParts.join(' &middot; ') + '</span>' +
                    '</div>' +
                    '<div class="lx-sa-order-total">' + escHtml(o.totalFmt) + '</div>' +
                '</div>' +
                '<div class="lx-sa-order-items">' + itemsHtml + '</div>' +
                '<div class="lx-sa-order-foot">' +
                    '<div class="lx-sa-pricing-bar">' + priceBits.join('') + '</div>' +
                    '<button type="button" class="lx-sa-open-drawer" data-order-id="' + escHtml(o.id) + '">' +
                        '<span class="dashicons dashicons-visibility"></span>' +
                        '<span>Chi tiết đơn</span>' +
                    '</button>' +
                '</div>' +
            '</div>';
        }).join('');

        if (count > preview.length) {
            listHtml += '<div class="lx-sticky-alert-more">...và ' + (count - preview.length) + ' đơn hàng khác đã được nạp vào bảng bên dưới</div>';
        }
        $('#lx-sticky-alert-list').html(listHtml);

        state.stickyAlertShownAt = Date.now();
        $('#lx-orders-sticky-alert').addClass('is-visible').attr('aria-hidden', 'false');
    }

    function dismissStickyNewOrdersAlert() {
        var $alert = $('#lx-orders-sticky-alert');
        if (!$alert.hasClass('is-visible')) {
            return;
        }
        $alert.removeClass('is-visible').attr('aria-hidden', 'true');
        state.stickyNewOrders = [];
        state.stickyAlertShownAt = 0;
        if (state.unreadNewCount > 0) {
            state.unreadNewCount = 0;
            updateDocTitleUnread();
        }
    }

    function cleanViewsSeparators($views) {
        if (!$views || !$views.length) {
            return;
        }
        $views.find('li').each(function () {
            var nodes = this.childNodes;
            for (var i = nodes.length - 1; i >= 0; i--) {
                if (nodes[i].nodeType === 3) {
                    nodes[i].nodeValue = nodes[i].nodeValue.replace(/\|/g, '');
                }
            }
        });
    }

    function stripOrderNumberRowLinks() {
        $('#the-list td.column-order_number a.order-view, #the-list td.column-lx_order_number a.order-view').each(function () {
            var $a = $(this);
            var $span = $('<span class="lx-ord-number-text no-link"></span>').html($a.html());
            $a.replaceWith($span);
        });
        $('#the-list td:not(.check-column), #the-list th:not(.check-column)').addClass('no-link');
    }

    function highlightNewOrderRows(orderIds) {
        if (!orderIds || !orderIds.length) {
            return;
        }
        orderIds.forEach(function (oid) {
            var $row = $('#order-' + oid + ', #post-' + oid);
            if (!$row.length) {
                return;
            }
            $row.addClass('lx-ord-row-is-new');
            var $numCell = $row.find('td.column-lx_order_number, td.column-order_number').first();
            if ($numCell.length && !$numCell.find('.lx-ord-new-badge').length) {
                $numCell.prepend('<span class="lx-ord-new-badge">MỚI</span>');
            }
            setTimeout(function () {
                $row.removeClass('lx-ord-row-is-new');
            }, 9000);
        });
    }

    function syncOrdersTableNow(newOrderIds, options) {
        if (state.isSyncingTable) {
            return;
        }
        var opts = options || {};
        var highlightIds = Array.isArray(newOrderIds) ? newOrderIds.slice() : [];
        state.isSyncingTable = true;
        state.pendingTableSync = false;
        state.pendingNewOrderIds = [];
        hidePendingBanner();

        var $refreshBtn = $('#lx-orders-manual-refresh');
        $refreshBtn.addClass('is-spinning');

        window.fetch(window.location.href, {
            credentials: 'same-origin',
            cache: 'no-store'
        }).then(function (resp) {
            if (!resp.ok) {
                throw new Error('HTTP ' + resp.status);
            }
            return resp.text();
        }).then(function (html) {
            var parser = new window.DOMParser();
            var doc = parser.parseFromString(html, 'text/html');
            var $newDoc = $(doc);

            var $newTbody = $newDoc.find('#the-list');
            var $curTbody = $('#the-list');
            if ($newTbody.length && $curTbody.length) {
                var $scrollBox = $('.lx-ord-table-scroll');
                var prevScrollLeft = $scrollBox.length ? $scrollBox.scrollLeft() : 0;
                $curTbody.html($newTbody.html());
                if ($scrollBox.length) {
                    $scrollBox.scrollLeft(prevScrollLeft);
                }
            }

            var $newViews = $newDoc.find('ul.subsubsub').first();
            var $curViews = $('.lx-ord-table-head-bar ul.subsubsub').first();
            if (!$curViews.length) {
                $curViews = $('#wpbody-content > .wrap ul.subsubsub').first();
            }
            if ($newViews.length && $curViews.length) {
                cleanViewsSeparators($newViews);
                $curViews.html($newViews.html());
            }

            var $newTopPages = $newDoc.find('.tablenav.top .tablenav-pages').first();
            var $curTopPages = $('.tablenav.top .tablenav-pages').first();
            if ($newTopPages.length && $curTopPages.length) {
                $curTopPages.html($newTopPages.html()).attr('class', $newTopPages.attr('class'));
            }

            var $newBotPages = $newDoc.find('.tablenav.bottom .tablenav-pages').first();
            var $curBotPages = $('.tablenav.bottom .tablenav-pages').first();
            if ($newBotPages.length && $curBotPages.length) {
                $curBotPages.html($newBotPages.html()).attr('class', $newBotPages.attr('class'));
            }

            collectVisibleOrderIds();
            stripOrderNumberRowLinks();
            syncUnseenRowClasses();
            if (highlightIds.length) {
                highlightNewOrderRows(highlightIds);
            }

            if (cfg.statsEnabled !== false) {
                fetchReport(
                    state.currentPeriod,
                    $('#lx-report-date-from').val(),
                    $('#lx-report-date-to').val(),
                    { silent: true }
                );
            }

            if (opts.manualToast) {
                showToast(cfg.i18n.refreshed || 'Đã làm mới danh sách đơn hàng.', 'success');
            }
        }).catch(function () {
            if (opts.manualToast) {
                showToast(cfg.i18n.errorGeneric, 'error');
            }
        }).finally(function () {
            state.isSyncingTable = false;
            $refreshBtn.removeClass('is-spinning');
        });
    }

    function maybeFlushPendingTableSync() {
        if (state.pendingTableSync && !isTableBusyForAutoRefresh()) {
            syncOrdersTableNow(state.pendingNewOrderIds, { silentReport: true });
        }
    }

    function scheduleNextPoll(delayMs) {
        clearTimeout(state.pollTimer);
        if (!state.liveEnabled) {
            return;
        }
        var baseDelay = Number(delayMs || cfg.liveCheckInterval || 10000);
        if (document.hidden) {
            baseDelay = Math.max(baseDelay, 20000);
        }
        state.pollTimer = setTimeout(function () {
            runLiveCheck();
        }, baseDelay);
    }

    function runLiveCheck(forceManualSync) {
        if (state.isCheckingLive) {
            return;
        }
        state.isCheckingLive = true;

        $.post(cfg.ajaxUrl, {
            action: 'lx_orders_live_check',
            security: cfg.nonce,
            since_id: state.lastKnownMaxOrderId
        }).done(function (res) {
            state.lastCheckedAtMs = Date.now();
            if (!res || !res.success || !res.data) {
                return;
            }
            var d = res.data;
            var newOrders = Array.isArray(d.newOrders) ? d.newOrders : [];
            var hasNew = newOrders.length > 0;
            var sigChanged = Boolean(d.signature && state.lastSignature && d.signature !== state.lastSignature);
            var countChanged = typeof d.totalCount === 'number' && d.totalCount !== state.lastTotalCount;

            if (d.maxId && Number(d.maxId) > state.lastKnownMaxOrderId) {
                state.lastKnownMaxOrderId = Number(d.maxId);
            }
            if (typeof d.totalCount === 'number') {
                state.lastTotalCount = d.totalCount;
            }
            if (d.signature) {
                state.lastSignature = d.signature;
            }
            if (typeof d.unreadCount === 'number') {
                syncOrdersMenuBadge(d.unreadCount);
            }

            if (hasNew) {
                var newIds = newOrders.map(function (o) { return Number(o.id); }).filter(Boolean);
                var first = newOrders[0];
                var toastMsg = newOrders.length === 1
                    ? ('Đơn mới #' + first.number + ' — ' + first.customer + ' (' + first.totalFmt + ')')
                    : ('Có ' + newOrders.length + ' đơn hàng mới (mới nhất #' + first.number + ' — ' + first.customer + ')');

                playNewOrderChime();
                if (!$('#lx-order-drawer').hasClass('is-open')) {
                    pushStickyNewOrdersAlert(newOrders);
                }

                if (document.hidden) {
                    state.unreadNewCount += newOrders.length;
                    updateDocTitleUnread();
                }

                if (isTableBusyForAutoRefresh()) {
                    state.pendingTableSync = true;
                    state.pendingNewOrderIds = state.pendingNewOrderIds.concat(newIds);
                    showPendingBanner(toastMsg);
                } else {
                    syncOrdersTableNow(newIds, { silentReport: true });
                }
            } else if (forceManualSync) {
                syncOrdersTableNow([], { manualToast: true });
            } else if (sigChanged || countChanged) {
                if (!isTableBusyForAutoRefresh()) {
                    syncOrdersTableNow([], { silentReport: true });
                } else {
                    state.pendingTableSync = true;
                }
            }
        }).always(function () {
            state.isCheckingLive = false;
            scheduleNextPoll();
        });
    }

    function updateLiveUiState() {
        var $pill = $('#lx-orders-live-toggle');
        var $lbl = $('#lx-orders-live-label');
        if (state.liveEnabled) {
            $pill.addClass('is-on').removeClass('is-paused').attr('aria-pressed', 'true');
            $lbl.text(cfg.i18n.liveActive || 'Live 10s');
        } else {
            $pill.removeClass('is-on').addClass('is-paused').attr('aria-pressed', 'false');
            $lbl.text(cfg.i18n.livePaused || 'Tạm dừng');
        }

        var $soundBtn = $('#lx-orders-sound-toggle');
        $soundBtn.toggleClass('is-active', state.soundEnabled).attr('aria-pressed', state.soundEnabled ? 'true' : 'false');
    }

    function initLiveOrdersSync() {
        state.liveEnabled = window.localStorage.getItem('lx_orders_live_enabled') !== '0';
        state.soundEnabled = window.localStorage.getItem('lx_orders_sound_enabled') !== '0';
        updateLiveUiState();

        $('#lx-orders-live-toggle').on('click', function () {
            state.liveEnabled = !state.liveEnabled;
            window.localStorage.setItem('lx_orders_live_enabled', state.liveEnabled ? '1' : '0');
            updateLiveUiState();
            if (state.liveEnabled) {
                runLiveCheck(false);
            } else {
                clearTimeout(state.pollTimer);
            }
        });

        $('#lx-orders-sound-toggle').on('click', function () {
            state.soundEnabled = !state.soundEnabled;
            window.localStorage.setItem('lx_orders_sound_enabled', state.soundEnabled ? '1' : '0');
            updateLiveUiState();
            if (state.soundEnabled) {
                playNewOrderChime();
            }
        });

        $('#lx-orders-manual-refresh').on('click', function () {
            runLiveCheck(true);
        });

        $('#lx-orders-apply-pending').on('click', function () {
            syncOrdersTableNow(state.pendingNewOrderIds, { manualToast: false });
        });

        $('#lx-orders-dismiss-banner').on('click', function () {
            hidePendingBanner();
        });

        $('#lx-sticky-alert-close, #lx-sticky-alert-done, .lx-sticky-alert-backdrop').on('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            dismissStickyNewOrdersAlert();
        });

        $(document).on('click', '.lx-sa-open-drawer', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var oid = Number($(this).data('order-id'));
            dismissStickyNewOrdersAlert();
            if (oid) {
                openDrawer(oid);
            }
        });

        // Spotlight overlay stays visible until user closes it, clicks outside dark card, refreshes (F5), or presses a key.
        $(document).on('mousedown.lxStickyAlertDismiss keydown.lxStickyAlertDismiss', function (e) {
            var $alert = $('#lx-orders-sticky-alert');
            if (!$alert.hasClass('is-visible')) {
                return;
            }
            if (Date.now() - state.stickyAlertShownAt < 250) {
                return;
            }
            if (e.type === 'mousedown' && $(e.target).closest('.lx-sticky-alert-card').length) {
                return;
            }
            dismissStickyNewOrdersAlert();
        });

        $(document).on('change', '#the-list input[type="checkbox"], #cb-select-all-1, #cb-select-all-2', function () {
            setTimeout(maybeFlushPendingTableSync, 50);
        });

        $(document).on('visibilitychange', function () {
            if (!document.hidden) {
                if (state.unreadNewCount > 0) {
                    state.unreadNewCount = 0;
                    updateDocTitleUnread();
                }
                if (state.liveEnabled && (Date.now() - state.lastCheckedAtMs > 4000)) {
                    clearTimeout(state.pollTimer);
                    setTimeout(function () {
                        runLiveCheck(false);
                    }, 350);
                }
            }
        });

        if (state.liveEnabled) {
            scheduleNextPoll();
        }
    }

    /* ======================================================================
       3. Quick Status Popover & Row Sync
       ====================================================================== */
    function updateTableRowStatus(orderId, payload) {
        var $row = $('#order-' + orderId + ', #post-' + orderId);
        if (!$row.length) {
            return;
        }

        $row.attr('class', function (i, cls) {
            return (cls || '').replace(/\bstatus-[^\s]+/g, '') + ' status-' + payload.status;
        });

        var $mark = $row.find('td.column-order_status mark.order-status');
        if ($mark.length) {
            $mark.attr('class', 'order-status status-' + payload.status)
                .find('span').text(payload.statusLabel);
        }

        var $cell = $row.find('.lx-ord-actions-cell');
        $cell.find('.lx-btn-quick-status').remove();
    }

    function setOrderStatusLoading(orderId, isLoading) {
        var oid = Number(orderId);
        if (!oid) {
            return;
        }
        var $row = $('#order-' + oid + ', #post-' + oid);
        var $mark = $row.find('td.column-order_status mark.order-status');
        var $quickBtns = $row.find('.lx-btn-quick-status');
        var isDrawerMatch = Number(state.currentOrderId) === oid;
        var $drawerSave = $('#lx-drawer-status-save');
        var $drawerSelect = $('#lx-drawer-status-select');
        var $screenLoader = $('#lx-orders-screen-loader');

        if (isLoading) {
            state.updatingStatusIds[oid] = true;
            $row.addClass('is-status-loading');
            $mark.addClass('is-loading').attr('aria-busy', 'true');
            $quickBtns.prop('disabled', true);
            if (isDrawerMatch) {
                $drawerSave.prop('disabled', true).addClass('is-loading');
                $drawerSelect.prop('disabled', true);
            }
            $screenLoader.addClass('is-visible').attr('aria-hidden', 'false');
        } else {
            delete state.updatingStatusIds[oid];
            $row.removeClass('is-status-loading');
            $mark.removeClass('is-loading').removeAttr('aria-busy');
            $quickBtns.prop('disabled', false);
            if (isDrawerMatch) {
                $drawerSave.prop('disabled', false).removeClass('is-loading');
                $drawerSelect.prop('disabled', false);
            }
            if ($.isEmptyObject(state.updatingStatusIds)) {
                $screenLoader.removeClass('is-visible').attr('aria-hidden', 'true');
            }
        }
    }

    function isCriticalStatus(statusSlug) {
        var list = cfg.criticalStatuses || ['cancelled', 'failed', 'refunded', 'grab-failed', 'pay-failed', 'pay-cancelled', 'pay-refunded', 'pay-expired'];
        return list.indexOf(String(statusSlug || '')) !== -1;
    }

    function getStatusLabel(statusSlug) {
        var found = String(statusSlug || '');
        (cfg.statuses || []).forEach(function (st) {
            if (st.slug === statusSlug) {
                found = st.label;
            }
        });
        return found;
    }

    function confirmCriticalStatusChange(orderId, newStatus, onConfirm) {
        var $modal = $('#lx-jp-confirm-modal');
        if (!$modal.length) {
            $modal = $(
                '<div id="lx-jp-confirm-modal" class="lx-jp-confirm-modal" role="dialog" aria-modal="true" aria-hidden="true">' +
                    '<div class="lx-jp-confirm-backdrop"></div>' +
                    '<div class="lx-jp-confirm-dialog">' +
                        '<div class="lx-jp-confirm-head"><span class="dashicons dashicons-warning"></span><span>Xác nhận cập nhật trạng thái quan trọng</span></div>' +
                        '<div class="lx-jp-confirm-body">' +
                            '<p>Vui lòng kiểm tra kỹ trước khi thực hiện thay đổi này để tránh nhầm lẫn dữ liệu đơn hàng.</p>' +
                            '<div class="lx-jp-confirm-summary"></div>' +
                            '<p style="margin:6px 0 0;color:#5b6472;font-size:12px;">Thao tác sẽ được ghi nhận ngay vào lịch sử xử lý đơn hàng.</p>' +
                        '</div>' +
                        '<div class="lx-jp-confirm-foot">' +
                            '<button type="button" class="lx-jp-confirm-cancel">Hủy bỏ</button>' +
                            '<button type="button" class="lx-jp-confirm-ok">Xác nhận đổi trạng thái</button>' +
                        '</div>' +
                    '</div>' +
                '</div>'
            );
            $('body').append($modal);
        }

        var label = getStatusLabel(newStatus);
        $modal.find('.lx-jp-confirm-summary').html(
            'Đơn hàng: <strong>#' + escHtml(orderId) + '</strong><br>' +
            'Trạng thái mới: <strong style="color:#b91c1c;">' + escHtml(label) + '</strong>'
        );

        var closeModal = function () {
            $modal.removeClass('is-open').attr('aria-hidden', 'true');
            $modal.off('click.jpConfirm');
            $(document).off('keydown.jpConfirm');
        };

        $modal.addClass('is-open').attr('aria-hidden', 'false');
        $modal.on('click.jpConfirm', '.lx-jp-confirm-cancel, .lx-jp-confirm-backdrop', function () {
            closeModal();
        });
        $modal.on('click.jpConfirm', '.lx-jp-confirm-ok', function () {
            closeModal();
            if (typeof onConfirm === 'function') {
                onConfirm();
            }
        });
        $(document).on('keydown.jpConfirm', function (e) {
            if (e.key === 'Escape') {
                closeModal();
            }
        });
    }

    function changeOrderStatus(orderId, newStatus, onDone, onAlways, skipConfirm) {
        var oid = Number(orderId);
        if (!oid || !newStatus || state.updatingStatusIds[oid]) {
            return;
        }

        if (!skipConfirm && isCriticalStatus(newStatus)) {
            confirmCriticalStatusChange(oid, newStatus, function () {
                changeOrderStatus(oid, newStatus, onDone, onAlways, true);
            });
            return;
        }

        setOrderStatusLoading(oid, true);

        $.post(cfg.ajaxUrl, {
            action: 'lx_orders_quick_status',
            security: cfg.nonce,
            order_id: oid,
            status: newStatus
        }).done(function (res) {
            if (res && res.success && res.data) {
                updateTableRowStatus(oid, res.data);
                markOrderSeen(oid, true);
                if (typeof res.data.unreadCount === 'number') {
                    syncOrdersMenuBadge(res.data.unreadCount);
                }
                showToast(cfg.i18n.statusUpdated + ' (' + res.data.statusLabel + ')', 'success');
                if (cfg.statsEnabled !== false) {
                    fetchReport(state.currentPeriod, $('#lx-report-date-from').val(), $('#lx-report-date-to').val());
                }
                if (typeof onDone === 'function') {
                    onDone(res.data);
                }
            } else {
                showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
            }
        }).fail(function (xhr) {
            var msg = (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message)
                ? xhr.responseJSON.data.message
                : cfg.i18n.errorGeneric;
            showToast(msg, 'error');
        }).always(function () {
            setOrderStatusLoading(oid, false);
            if (typeof onAlways === 'function') {
                onAlways();
            }
        });
    }

    function placePopover($pop, $trigger, alignRight) {
        if (!$pop.length || !$trigger || !$trigger.length || !$trigger[0]) {
            return;
        }
        if ($pop.parent()[0] !== document.body) {
            $('body').append($pop);
        }

        // Reset coordinates first so we can measure exact viewport origin & cancel any ancestor offset
        $pop.css({
            position: 'fixed',
            top: '0px',
            left: '0px',
            right: 'auto',
            bottom: 'auto',
            transform: 'none'
        });

        var origin = $pop[0].getBoundingClientRect();
        var rect = $trigger[0].getBoundingClientRect();
        var popH = $pop.outerHeight() || 220;
        var popW = $pop.outerWidth() || 205;

        var top = rect.bottom + 6;
        if (top + popH > window.innerHeight - 12) {
            var aboveTop = rect.top - popH - 6;
            top = aboveTop >= 12 ? aboveTop : Math.max(12, window.innerHeight - popH - 12);
        }

        var rawLeft = alignRight ? (rect.right - popW) : rect.left;
        var left = Math.min(window.innerWidth - popW - 12, Math.max(12, rawLeft));

        $pop.css({
            top: Math.round(top - origin.top) + 'px',
            left: Math.round(left - origin.left) + 'px'
        });
    }

    function repositionActivePopover() {
        var ap = state.activePopover;
        if (!ap || !ap.$pop || !ap.$pop.hasClass('is-open') || !ap.$trigger || !ap.$trigger.length || !document.body.contains(ap.$trigger[0])) {
            state.activePopover = null;
            return;
        }
        var rect = ap.$trigger[0].getBoundingClientRect();
        if (rect.bottom < 0 || rect.top > window.innerHeight) {
            closeStatusPopover();
            closeMoreActionsPopover();
            return;
        }
        placePopover(ap.$pop, ap.$trigger, ap.alignRight);
    }

    function openStatusPopover($trigger, orderId, currentStatus) {
        closeMoreActionsPopover();
        $('#tiptip_holder').hide();
        var $pop = $('#lx-status-popover');
        state.popoverOrderId = Number(orderId);

        var html = '';
        var groupLabels = {
            general: 'Trạng thái chung',
            shipping: 'Giao hàng',
            payment: 'Payment Gateway'
        };
        var lastGroup = '';
        (cfg.statuses || []).forEach(function (st) {
            var grp = st.group || (st.slug.indexOf('pay-') === 0 ? 'payment' : 'general');
            if (grp !== lastGroup) {
                lastGroup = grp;
                html += '<div class="lx-ord-pop-group-label' + (html === '' ? ' is-first' : '') + '">' + escHtml(groupLabels[grp] || grp) + '</div>';
            }
            var isCur = st.slug === currentStatus;
            html += '<button type="button" class="lx-ord-pop-item' + (isCur ? ' is-current' : '') + '" data-status="' + escHtml(st.slug) + '">' +
                '<span class="lx-ord-status-badge status-' + escHtml(st.slug) + '">' + escHtml(st.label) + '</span>' +
                (isCur ? '<span class="dashicons dashicons-yes"></span>' : '') +
            '</button>';
        });

        $pop.html(html).addClass('is-open').attr('aria-hidden', 'false');
        placePopover($pop, $trigger, false);
        state.activePopover = { $pop: $pop, $trigger: $trigger, alignRight: false };
    }

    function closeStatusPopover() {
        var $pop = $('#lx-status-popover');
        if ($pop.length && document.activeElement && $pop[0].contains(document.activeElement)) {
            document.activeElement.blur();
        }
        $pop.removeClass('is-open').attr('aria-hidden', 'true');
        state.popoverOrderId = 0;
        if (state.activePopover && state.activePopover.$pop && state.activePopover.$pop.attr('id') === 'lx-status-popover') {
            state.activePopover = null;
        }
        maybeFlushPendingTableSync();
    }

    function openMoreActionsPopover($trigger, orderId) {
        closeStatusPopover();
        var $pop = $('#lx-more-actions-popover');
        if (state.morePopoverOrderId === Number(orderId) && $pop.hasClass('is-open')) {
            closeMoreActionsPopover();
            return;
        }
        state.morePopoverOrderId = Number(orderId);

        var $cell = $('.lx-ord-actions-cell[data-order-id="' + orderId + '"]');
        var printUrl = $cell.attr('data-print-url') || '';
        var editUrl = $cell.attr('data-edit-url') || '';
        var copyText = $cell.attr('data-copy') || '';
        var isPaid = $cell.attr('data-paid') === '1';
        var nextStatus = $cell.attr('data-next-status') || '';
        var nextLabel = $cell.attr('data-next-label') || '';
        var nextIcon = $cell.attr('data-next-icon') || 'dashicons-yes';

        var items = [];
        if (nextStatus && nextLabel) {
            items.push(
                '<button type="button" class="lx-ord-pop-item lx-more-act-next lx-btn-quick-status" data-order-id="' + escHtml(orderId) + '" data-status="' + escHtml(nextStatus) + '">' +
                '<span class="lx-ord-pop-left"><span class="dashicons ' + escHtml(nextIcon) + '" style="color:#008a36;"></span><span style="color:#008a36;font-weight:700;">Chuyển: ' + escHtml(nextLabel) + '</span></span></button>'
            );
            items.push('<div class="lx-ord-pop-divider"></div>');
        }
        items.push(
            '<button type="button" class="lx-ord-pop-item lx-more-act-detail" data-order-id="' + escHtml(orderId) + '">' +
            '<span class="lx-ord-pop-left"><span class="dashicons dashicons-edit-page"></span><span>Xem &amp; Sửa nhanh</span></span></button>'
        );
        items.push(
            '<button type="button" class="lx-ord-pop-item lx-more-act-note" data-order-id="' + escHtml(orderId) + '">' +
            '<span class="lx-ord-pop-left"><span class="dashicons dashicons-format-status"></span><span>Thêm ghi chú nhanh</span></span></button>'
        );
        items.push(
            '<button type="button" class="lx-ord-pop-item lx-more-act-paid" data-order-id="' + escHtml(orderId) + '" data-next-paid="' + (isPaid ? '0' : '1') + '">' +
            '<span class="lx-ord-pop-left"><span class="dashicons dashicons-money-alt"></span><span>' + (isPaid ? 'Đặt chưa thanh toán' : 'Xác nhận đã thanh toán') + '</span></span></button>'
        );
        if (copyText) {
            items.push(
                '<button type="button" class="lx-ord-pop-item lx-more-act-copy" data-order-id="' + escHtml(orderId) + '">' +
                '<span class="lx-ord-pop-left"><span class="dashicons dashicons-clipboard"></span><span>Copy thông tin giao</span></span></button>'
            );
        }
        items.push('<div class="lx-ord-pop-divider"></div>');
        if (printUrl) {
            items.push(
                '<a href="' + escHtml(printUrl) + '" target="_blank" class="lx-ord-pop-item">' +
                '<span class="lx-ord-pop-left"><span class="dashicons dashicons-printer"></span><span>In hóa đơn</span></span></a>'
            );
        }
        if (editUrl) {
            items.push(
                '<a href="' + escHtml(editUrl) + '" class="lx-ord-pop-item">' +
                '<span class="lx-ord-pop-left"><span class="dashicons dashicons-external"></span><span>Trang chi tiết gốc</span></span></a>'
            );
        }

        $pop.html(items.join('')).addClass('is-open').attr('aria-hidden', 'false');
        placePopover($pop, $trigger, true);
        state.activePopover = { $pop: $pop, $trigger: $trigger, alignRight: true };
    }

    function closeMoreActionsPopover() {
        $('#lx-more-actions-popover').removeClass('is-open').attr('aria-hidden', 'true');
        state.morePopoverOrderId = 0;
        if (state.activePopover && state.activePopover.$pop && state.activePopover.$pop.attr('id') === 'lx-more-actions-popover') {
            state.activePopover = null;
        }
        maybeFlushPendingTableSync();
    }

    function toggleOrderPaid(orderId, markPaid, onDone) {
        $.post(cfg.ajaxUrl, {
            action: 'lx_orders_toggle_paid',
            security: cfg.nonce,
            order_id: orderId,
            paid: markPaid ? 1 : 0
        }).done(function (res) {
            if (res && res.success && res.data) {
                var isPaid = !!res.data.isPaid;
                var $btn = $('.lx-btn-toggle-paid[data-order-id="' + orderId + '"]');
                if ($btn.length) {
                    $btn.data('paid', isPaid ? 1 : 0)
                        .attr('data-paid', isPaid ? '1' : '0')
                        .toggleClass('is-paid', isPaid)
                        .toggleClass('is-unpaid', !isPaid)
                        .text(res.data.paidLabel);
                }
                $('.lx-ord-actions-cell[data-order-id="' + orderId + '"]').attr('data-paid', isPaid ? '1' : '0');
                markOrderSeen(orderId, true);
                if (typeof res.data.unreadCount === 'number') {
                    syncOrdersMenuBadge(res.data.unreadCount);
                }
                showToast(isPaid ? 'Đã xác nhận thanh toán.' : 'Đã chuyển về chưa thanh toán.', 'success');
                if (typeof onDone === 'function') {
                    onDone(res.data);
                }
            } else {
                showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
            }
        }).fail(function () {
            showToast(cfg.i18n.errorGeneric, 'error');
        });
    }

    /* ======================================================================
       4. Slide-Over Quick Detail Drawer
       ====================================================================== */
    function collectVisibleOrderIds() {
        var ids = [];
        $('.lx-ord-actions-cell[data-order-id]').each(function () {
            var id = Number($(this).data('order-id'));
            if (id > 0 && ids.indexOf(id) === -1) {
                ids.push(id);
            }
        });
        state.visibleOrderIds = ids;
    }

    function updateDrawerNavButtons() {
        var idx = state.visibleOrderIds.indexOf(Number(state.currentOrderId));
        $('#lx-drawer-prev').prop('disabled', idx <= 0);
        $('#lx-drawer-next').prop('disabled', idx === -1 || idx >= state.visibleOrderIds.length - 1);
    }

    function openDrawer(orderId, initialTab) {
        closeStatusPopover();
        closeMoreActionsPopover();
        state.currentOrderId = Number(orderId);
        collectVisibleOrderIds();
        updateDrawerNavButtons();

        if (initialTab) {
            $('.lx-drawer-tab').removeClass('is-active');
            $('.lx-drawer-tab[data-tab="' + initialTab + '"]').addClass('is-active');
        }

        var $drawer = $('#lx-order-drawer');
        $drawer.addClass('is-open');
        setTimeout(function () {
            $drawer.addClass('is-visible');
        }, 10);
        $drawer.attr('aria-hidden', 'false');
        $('body').css('overflow', 'hidden');

        $('#lx-drawer-title').text('Đơn #' + orderId);
        $('#lx-drawer-subtitle').text(cfg.i18n.loading);
        $('#lx-drawer-status-badge').attr('class', 'lx-ord-status-badge').text('');
        $('#lx-drawer-source-badge').text('');
        $('#lx-drawer-body').html('<div class="lx-ord-drawer-loading"><span class="spinner is-active"></span><span>' + escHtml(cfg.i18n.loading) + '</span></div>');

        $.post(cfg.ajaxUrl, {
            action: 'lx_orders_quick_detail',
            security: cfg.nonce,
            order_id: orderId
        }).done(function (res) {
            if (res && res.success && res.data) {
                markOrderSeen(orderId, true);
                if (typeof res.data.unreadCount === 'number') {
                    syncOrdersMenuBadge(res.data.unreadCount);
                }
                renderDrawerData(res.data);
                if (initialTab === 'notes') {
                    setTimeout(function () {
                        $('#lx-drawer-note-input').trigger('focus');
                    }, 80);
                }
            } else {
                $('#lx-drawer-body').html('<div class="lx-ord-drawer-loading">' + escHtml((res && res.data && res.data.message) || cfg.i18n.errorGeneric) + '</div>');
            }
        }).fail(function () {
            $('#lx-drawer-body').html('<div class="lx-ord-drawer-loading">' + escHtml(cfg.i18n.errorGeneric) + '</div>');
        });
    }

    function closeDrawer() {
        var $drawer = $('#lx-order-drawer');
        $drawer.removeClass('is-visible');
        $drawer.attr('aria-hidden', 'true');
        $('body').css('overflow', '');
        setTimeout(function () {
            $drawer.removeClass('is-open');
            maybeFlushPendingTableSync();
        }, 220);
    }

    function renderDrawerData(d) {
        state.currentOrderData = d;

        $('#lx-drawer-title').text('Đơn #' + d.orderNumber);
        $('#lx-drawer-status-badge')
            .attr('class', 'lx-ord-status-badge status-' + d.status)
            .text(d.statusLabel);
        $('#lx-drawer-source-badge').text(d.viaLabel);

        var subParts = ['Tạo lúc: ' + d.dateCreated];
        if (d.datePaid) {
            subParts.push('Thanh toán: ' + d.datePaid);
        }
        $('#lx-drawer-subtitle').text(subParts.join(' · '));

        var $statusSelect = $('#lx-drawer-status-select').empty();
        var groupNames = {
            general: 'Trạng thái chung',
            shipping: 'Giao hàng',
            payment: 'Payment Gateway'
        };
        var grouped = { general: [], shipping: [], payment: [] };
        (cfg.statuses || []).forEach(function (st) {
            var g = st.group || (st.slug.indexOf('pay-') === 0 ? 'payment' : 'general');
            if (!grouped[g]) {
                grouped[g] = [];
            }
            grouped[g].push(st);
        });
        ['general', 'shipping', 'payment'].forEach(function (gKey) {
            if (!grouped[gKey].length) {
                return;
            }
            var $og = $('<optgroup></optgroup>').attr('label', groupNames[gKey]);
            grouped[gKey].forEach(function (st) {
                $og.append('<option value="' + escHtml(st.slug) + '"' + (st.slug === d.status ? ' selected' : '') + '>' + escHtml(st.label) + '</option>');
            });
            $statusSelect.append($og);
        });

        if (d.printUrl) {
            $('#lx-drawer-print-btn').attr('href', d.printUrl).show();
        } else {
            $('#lx-drawer-print-btn').hide();
        }
        $('#lx-drawer-edit-btn').attr('href', d.editUrl);

        $('#lx-drawer-notes-count').text((d.notes || []).length);
        $('#lx-drawer-history-count').text((d.history || []).length);

        var cust = d.customer || {};
        var totals = d.totals || {};

        var overviewHtml = '<div class="lx-d-grid-2">';

        var zaloPhone = cust.zaloPhone || cust.phoneClean || '';
        var leadBadgeHtml = '';
        if (cust.leadLabel) {
            var leadCls = cust.leadQuality === 'trusted' ? 'is-trusted' : (cust.leadQuality === 'suspect' ? 'is-suspect' : 'is-clean');
            var leadTitle = 'Điểm Lead: ' + (cust.leadScore || '') + '/100' + (cust.leadReasons ? ' — ' + cust.leadReasons : '');
            leadBadgeHtml = '<span class="lx-ord-lead-badge ' + leadCls + '" title="' + escHtml(leadTitle) + '">' + escHtml(cust.leadLabel) + (cust.leadScore ? ' (' + escHtml(cust.leadScore) + ')' : '') + '</span>';
        }

        overviewHtml += '<div class="lx-d-card">' +
            '<h4 class="lx-d-card-title"><span>Khách hàng</span>' +
            '<button type="button" id="lx-d-toggle-quick-edit" class="lx-ord-link-btn">Sửa nhanh</button>' +
            '</h4>' +
            (leadBadgeHtml || cust.ordersCount > 1
                ? '<div class="lx-d-card-badges">' +
                    leadBadgeHtml +
                    (cust.ordersCount > 1 ? '<span class="lx-ord-tag lx-ord-tag-repeat">' + escHtml(cust.ordersCount) + ' đơn · ' + escHtml(cust.totalSpent) + '</span>' : '') +
                  '</div>'
                : '') +
            '<div id="lx-d-customer-readonly" class="lx-d-kv-list">' +
                '<div class="lx-d-kv"><span class="lx-d-k">Người đặt</span><span class="lx-d-v" id="lx-d-val-name">' + escHtml(cust.billingName) + '</span></div>' +
                '<div class="lx-d-kv"><span class="lx-d-k">Điện thoại</span><span class="lx-d-v" id="lx-d-val-phone">' +
                    (cust.phone ? '<a href="tel:' + escHtml(cust.phoneClean) + '" class="lx-jp-phone-link">' + escHtml(cust.phone) + '</a>' +
                    (cust.phoneCarrier ? ' <span class="lx-ord-carrier-tag">' + escHtml(cust.phoneCarrier) + '</span>' : '') +
                    (zaloPhone.length >= 9 ? ' <a href="https://zalo.me/' + escHtml(zaloPhone) + '" target="_blank" rel="noopener noreferrer" class="lx-ord-zalo-link">Zalo</a>' : '') : '<span class="lx-ord-muted">Chưa có</span>') +
                '</span></div>' +
                (cust.leadQuality === 'suspect' && cust.leadReasons ? '<div class="lx-d-kv"><span class="lx-d-k">Cảnh báo</span><span class="lx-d-v" style="color:#b91c1c;">' + escHtml(cust.leadReasons) + '</span></div>' : '') +
                (cust.email ? '<div class="lx-d-kv"><span class="lx-d-k">Email</span><span class="lx-d-v"><a href="mailto:' + escHtml(cust.email) + '" id="lx-d-val-email">' + escHtml(cust.email) + '</a></span></div>' : '') +
                '<div class="lx-d-kv"><span class="lx-d-k">Địa chỉ</span><span class="lx-d-v" id="lx-d-val-addr">' + escHtml(cust.billingAddress || 'Chưa có') + '</span></div>' +
            '</div>' +
            '<div id="lx-d-quick-edit-form" class="lx-d-edit-form">' +
                '<div class="lx-d-form-grid">' +
                    '<div class="lx-d-field"><label>Họ tên khách</label><input type="text" id="lx-qe-name" value="' + escHtml(cust.billingName) + '"></div>' +
                    '<div class="lx-d-field"><label>Số điện thoại</label><input type="text" id="lx-qe-phone" value="' + escHtml(cust.phone || '') + '"></div>' +
                    '<div class="lx-d-field"><label>Email</label><input type="email" id="lx-qe-email" value="' + escHtml(cust.email || '') + '"></div>' +
                    '<div class="lx-d-field"><label>Tỉnh / Thành phố</label><input type="text" id="lx-qe-city" value="' + escHtml(cust.city || '') + '"></div>' +
                '</div>' +
                '<div class="lx-d-field" style="margin-bottom:8px;"><label>Địa chỉ giao hàng</label><input type="text" id="lx-qe-address" value="' + escHtml(cust.addressLine1 || '') + '"></div>' +
                '<div class="lx-d-field"><label>Ghi chú khách hàng</label><textarea id="lx-qe-note" rows="2">' + escHtml(d.customerNote || '') + '</textarea></div>' +
                '<div class="lx-d-edit-actions">' +
                    '<button type="button" id="lx-qe-cancel" class="button button-small">Hủy</button>' +
                    '<button type="button" id="lx-qe-save" class="button button-primary button-small">Lưu thông tin</button>' +
                '</div>' +
            '</div>' +
        '</div>';

        overviewHtml += '<div class="lx-d-card">' +
            '<h4 class="lx-d-card-title"><span>Giao nhận &amp; Thanh toán</span>' +
            '<button type="button" id="lx-d-toggle-paid-btn" class="lx-ord-paid-btn ' + (d.isPaid ? 'is-paid' : 'is-unpaid') + '" data-paid="' + (d.isPaid ? '1' : '0') + '">' +
                (d.isPaid ? '✓ Đã thanh toán' : '○ Chưa thanh toán') +
            '</button>' +
            '</h4>' +
            '<div class="lx-d-kv-list">' +
                '<div class="lx-d-kv"><span class="lx-d-k">Người nhận</span><span class="lx-d-v">' + escHtml(cust.shippingName) + '</span></div>' +
                '<div class="lx-d-kv"><span class="lx-d-k">Giao tới</span><span class="lx-d-v"><span id="lx-d-val-ship-addr">' + escHtml(cust.shippingAddress || 'Chưa có') + '</span>' +
                (cust.mapUrl && cust.shippingAddress ? ' (<a href="' + escHtml(cust.mapUrl) + '" target="_blank" rel="noopener noreferrer">Bản đồ</a>)' : '') +
                '</span></div>' +
                '<div class="lx-d-kv"><span class="lx-d-k">Thanh toán</span><span class="lx-d-v">' + escHtml(totals.paymentMethod) +
                    (d.paymentSummary ? (
                        '<div class="lx-d-pay-tags">' +
                        '<span class="lx-ord-pay-type-tag is-' + escHtml(d.paymentSummary.payment_type || 'offline') + '">' + escHtml((d.paymentSummary.payment_type || '').toUpperCase()) + '</span>' +
                        (d.paymentSummary.payment_type === 'online'
                            ? ('<span class="lx-ord-pay-gw-tag">' + escHtml((d.paymentSummary.payment_method || '').toUpperCase()) + '</span>' +
                               '<span class="lx-ord-pay-status-badge status-pay-' + escHtml(d.paymentSummary.payment_status || 'pending') + '">' + escHtml(d.paymentSummary.payment_status_label || d.paymentSummary.payment_status || '') + '</span>')
                            : ('<span class="lx-ord-pay-simple-state ' + (d.isPaid ? 'is-done' : 'is-wait') + '">' + (d.paymentSummary.payment_type === 'cod' ? (d.isPaid ? 'Đã thu hộ' : 'Chưa thu hộ') : (d.isPaid ? 'Đã xác nhận CK' : 'Chờ xác nhận CK')) + '</span>')
                        ) + '</div>'
                    ) : '') +
                '</span></div>' +
                (d.paymentSummary && d.paymentSummary.paid_transaction_id ? '<div class="lx-d-kv"><span class="lx-d-k">GD TT</span><span class="lx-d-v"><code>' + escHtml(d.paymentSummary.paid_transaction_id) + '</code></span></div>' : '') +
                (totals.shippingMethod ? '<div class="lx-d-kv"><span class="lx-d-k">Vận chuyển</span><span class="lx-d-v">' + escHtml(totals.shippingMethod) + '</span></div>' : '') +
                (totals.transactionId ? '<div class="lx-d-kv"><span class="lx-d-k">Mã GD</span><span class="lx-d-v"><code>' + escHtml(totals.transactionId) + '</code></span></div>' : '') +
            '</div>' +
        '</div>';
        overviewHtml += '</div>';

        if (d.customerNote) {
            overviewHtml += '<div class="lx-d-card lx-d-alert-note">' +
                '<h4 class="lx-d-card-title">Ghi chú từ khách hàng</h4>' +
                '<div class="lx-d-kv" style="white-space:pre-line;">' + escHtml(d.customerNote) + '</div>' +
            '</div>';
        }

        if (d.vatInfo) {
            overviewHtml += '<div class="lx-d-card lx-d-alert-vat">' +
                '<h4 class="lx-d-card-title">Yêu cầu xuất hóa đơn VAT</h4>' +
                '<div class="lx-d-kv"><strong>Công ty:</strong> ' + escHtml(d.vatInfo.companyName) + '</div>' +
                '<div class="lx-d-kv"><strong>MST:</strong> ' + escHtml(d.vatInfo.taxCode) + '</div>' +
                '<div class="lx-d-kv"><strong>Địa chỉ:</strong> ' + escHtml(d.vatInfo.companyAddress) + '</div>' +
                '<div class="lx-d-kv"><strong>Email / SĐT:</strong> ' + escHtml(d.vatInfo.companyEmail) + ' · ' + escHtml(d.vatInfo.companyPhone) + '</div>' +
            '</div>';
        }

        if (d.cf7Info) {
            overviewHtml += '<div class="lx-d-card lx-d-alert-cf7">' +
                '<h4 class="lx-d-card-title">Thông tin từ Contact Form 7</h4>' +
                (d.cf7Info.formTitle ? '<div class="lx-d-kv"><strong>Form:</strong> ' + escHtml(d.cf7Info.formTitle) + ' (#' + escHtml(d.cf7Info.formId) + ')</div>' : '') +
                (d.cf7Info.formNotes ? '<div class="lx-d-kv" style="white-space:pre-line;"><strong>Dữ liệu bổ sung:</strong><br>' + escHtml(d.cf7Info.formNotes) + '</div>' : '') +
            '</div>';
        }

        if (d.customFields && d.customFields.length) {
            overviewHtml += '<div class="lx-d-card"><h4 class="lx-d-card-title">Thông tin bổ sung (Checkout)</h4>';
            d.customFields.forEach(function (cf) {
                overviewHtml += '<div class="lx-d-kv"><strong>' + escHtml(cf.label) + ':</strong> ' + escHtml(cf.value) + '</div>';
            });
            overviewHtml += '</div>';
        }

        if (d.staffAssign) {
            var sa = d.staffAssign;
            var staffOpts = '<option value="0">— Chưa phân công —</option>';
            (sa.staffList || []).forEach(function (st) {
                staffOpts += '<option value="' + escHtml(st.id) + '"' + (Number(st.id) === Number(sa.assignedStaffId) ? ' selected' : '') + '>' + escHtml(st.name) + '</option>';
            });
            overviewHtml += '<div class="lx-d-card lx-d-staff-card">' +
                '<h4 class="lx-d-card-title"><span>Phân công &amp; Người xử lý</span></h4>' +
                '<div class="lx-d-kv-list">' +
                    '<div class="lx-d-kv is-center"><span class="lx-d-k">Phụ trách</span><span class="lx-d-v lx-d-staff-row">' +
                        '<select id="lx-d-staff-select">' + staffOpts + '</select>' +
                        '<button type="button" id="lx-d-staff-save" class="button">Lưu NV</button>' +
                    '</span></div>' +
                    '<div class="lx-d-kv"><span class="lx-d-k">Xử lý gần nhất</span><span class="lx-d-v" id="lx-d-handled-by">' +
                        (sa.handledByName ? ('<strong>' + escHtml(sa.handledByName) + '</strong>' + (sa.handledAt ? ' <span class="lx-ord-muted">(' + escHtml(sa.handledAt) + ')</span>' : '')) : '<span class="lx-ord-muted">Chưa ghi nhận</span>') +
                    '</span></div>' +
                '</div>' +
            '</div>';
        }

        overviewHtml += '<div class="lx-d-card"><h4 class="lx-d-card-title">Chi tiết sản phẩm (' + (d.items || []).length + ')</h4>' +
            '<table class="lx-d-items-table"><thead><tr>' +
            '<th>Sản phẩm</th><th style="text-align:center;">SL</th><th style="text-align:right;">Đơn giá</th><th style="text-align:right;">Thành tiền</th>' +
            '</tr></thead><tbody>';

        (d.items || []).forEach(function (item) {
            overviewHtml += '<tr>' +
                '<td><div class="lx-d-item-wrap">' +
                    (item.thumb ? '<img src="' + escHtml(item.thumb) + '" alt="">' : '') +
                    '<div>' +
                        (item.editUrl ? '<a href="' + escHtml(item.editUrl) + '" target="_blank" style="font-weight:600;text-decoration:none;color:#0f172a;">' + escHtml(item.name) + '</a>' : '<strong>' + escHtml(item.name) + '</strong>') +
                        '<div class="lx-d-item-meta">' +
                            (item.sku ? 'SKU: ' + escHtml(item.sku) + ' · ' : '') +
                            (item.stock ? escHtml(item.stock) : '') +
                        '</div>' +
                        (item.meta ? '<div class="lx-d-item-meta">' + escHtml(item.meta) + '</div>' : '') +
                    '</div>' +
                '</div></td>' +
                '<td style="text-align:center;font-weight:600;">' + escHtml(item.qty) + '</td>' +
                '<td style="text-align:right;">' + escHtml(item.unitPrice) + '</td>' +
                '<td style="text-align:right;font-weight:600;">' + escHtml(item.total) + '</td>' +
            '</tr>';
        });

        overviewHtml += '</tbody></table><div class="lx-d-totals">' +
            '<div class="lx-d-total-row"><span>Tạm tính</span><span>' + escHtml(totals.subtotal) + '</span></div>' +
            (totals.discount ? '<div class="lx-d-total-row"><span>Giảm giá' + (totals.coupons && totals.coupons.length ? ' (' + escHtml(totals.coupons.join(', ')) + ')' : '') + '</span><span>-' + escHtml(totals.discount) + '</span></div>' : '') +
            '<div class="lx-d-total-row"><span>Phí vận chuyển</span><span>' + escHtml(totals.shipping) + '</span></div>' +
            (totals.tax ? '<div class="lx-d-total-row"><span>Thuế</span><span>' + escHtml(totals.tax) + '</span></div>' : '') +
            '<div class="lx-d-total-row is-grand"><span>Tổng cộng</span><span>' + escHtml(totals.total) + '</span></div>' +
        '</div></div>';

        var notesHtml = '<div class="lx-d-card lx-d-note-form">' +
            '<h4 class="lx-d-card-title">Ghi nhận chăm sóc &amp; xử lý đơn</h4>' +
            '<textarea id="lx-drawer-care-input" rows="2" placeholder="VD: Đã gọi khách xác nhận địa chỉ giao, hẹn giao chiều nay..."></textarea>' +
            '<div class="lx-d-note-form-foot">' +
                '<span class="lx-ord-muted" style="font-size:12px;">Tự động ghi nhận người xử lý hiện tại vào nhật ký chăm sóc</span>' +
                '<button type="button" id="lx-drawer-care-submit" class="button button-primary">Ghi nhận xử lý</button>' +
            '</div>' +
        '</div>' +
        '<div class="lx-d-card lx-d-note-form">' +
            '<h4 class="lx-d-card-title">Thêm ghi chú nhanh</h4>' +
            '<textarea id="lx-drawer-note-input" rows="3" placeholder="Nhập ghi chú xử lý nội bộ hoặc tin nhắn gửi khách hàng..."></textarea>' +
            '<div class="lx-d-note-form-foot">' +
                '<label style="font-size:12px;color:#475569;"><input type="checkbox" id="lx-drawer-note-customer"> Gửi email thông báo cho khách hàng</label>' +
                '<button type="button" id="lx-drawer-note-submit" class="button">Lưu ghi chú</button>' +
            '</div>' +
        '</div>' +
        '<div id="lx-drawer-notes-timeline" class="lx-d-timeline">' + buildNotesTimelineHtml(d.notes || []) + '</div>';

        var histHtml = '<div class="lx-d-card"><h4 class="lx-d-card-title">Các đơn hàng khác của khách này</h4>';
        if (d.history && d.history.length) {
            d.history.forEach(function (h) {
                histHtml += '<div class="lx-d-history-item">' +
                    '<div>' +
                        '<button type="button" class="lx-ord-link-btn lx-btn-quick-detail" data-order-id="' + escHtml(h.id) + '" style="font-size:13px;">Đơn #' + escHtml(h.orderNumber) + '</button>' +
                        '<div style="font-size:11px;color:#64748b;">' + escHtml(h.date) + '</div>' +
                    '</div>' +
                    '<span class="lx-ord-status-badge status-' + escHtml(h.status) + '">' + escHtml(h.statusLabel) + '</span>' +
                    '<strong>' + escHtml(h.total) + '</strong>' +
                '</div>';
            });
        } else {
            histHtml += '<div class="lx-ord-empty-mini">Khách chưa có đơn hàng nào khác.</div>';
        }
        histHtml += '</div>';

        histHtml += '<div class="lx-d-card"><h4 class="lx-d-card-title">Thông tin kỹ thuật & Nhật ký</h4>' +
            '<div class="lx-d-kv"><strong>IP khách:</strong> ' + escHtml((d.tech && d.tech.ip) || 'Không ghi nhận') + '</div>' +
            '<div class="lx-d-kv"><strong>Thiết bị:</strong> <span style="font-size:11px;color:#64748b;">' + escHtml((d.tech && d.tech.userAgent) || 'Không ghi nhận') + '</span></div>';

        if (d.activityLogs && d.activityLogs.length) {
            histHtml += '<div style="margin-top:10px;border-top:1px solid #f1f5f9;padding-top:8px;">';
            d.activityLogs.forEach(function (log) {
                histHtml += '<div class="lx-d-kv" style="font-size:12px;">[' + escHtml(log.time) + '] <strong>' + escHtml(log.user) + ':</strong> ' + escHtml(log.message) + '</div>';
            });
            histHtml += '</div>';
        }
        histHtml += '</div>';

        histHtml += '<div class="lx-d-card"><h4 class="lx-d-card-title">Nhật ký người xử lý &amp; Chăm sóc đơn</h4><div id="lx-drawer-care-logs">';
        if (d.careLogs && d.careLogs.length) {
            d.careLogs.forEach(function (cl) {
                histHtml += '<div class="lx-d-kv" style="font-size:12px;padding:4px 0;border-bottom:1px dashed #e2e8f0;">' +
                    '<span class="lx-ord-muted">[' + escHtml(cl.time) + ']</span> ' +
                    '<strong>' + escHtml(cl.staffName) + '</strong> ' +
                    '<span class="lx-ord-tag" style="margin:0 4px;">' + escHtml(cl.actionLabel) + '</span> ' +
                    escHtml(cl.note) +
                '</div>';
            });
        } else {
            histHtml += '<div class="lx-ord-empty-mini">Chưa có log chăm sóc nào cho đơn này.</div>';
        }
        histHtml += '</div></div>';

        var qr = d.vietqr || {};
        var qrHtml = '<div class="lx-d-section" style="text-align:center;">';
        qrHtml += '<h4>QR thanh toán nhanh (VietQR)</h4>';
        if (qr.url) {
            qrHtml += '<div style="margin:12px auto;">' +
                '<img src="' + escHtml(qr.url) + '" alt="Mã QR thanh toán VietQR" style="max-width:260px;width:100%;height:auto;border-radius:8px;border:1px solid #e2e8f0;background:#fff;" />' +
            '</div>';
            qrHtml += '<div style="text-align:left;max-width:340px;margin:12px auto 0 auto;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px 16px;">';
            if (qr.bankName) {
                qrHtml += '<div class="lx-d-kv"><span>Ngân hàng:</span><strong>' + escHtml(qr.bankName) + '</strong></div>';
            }
            if (qr.bankAccount) {
                qrHtml += '<div class="lx-d-kv"><span>Số tài khoản:</span><strong>' + escHtml(qr.bankAccount) + '</strong></div>';
            }
            if (qr.bankOwner) {
                qrHtml += '<div class="lx-d-kv"><span>Chủ tài khoản:</span><strong>' + escHtml(qr.bankOwner) + '</strong></div>';
            }
            qrHtml += '<div class="lx-d-kv"><span>Số tiền:</span><strong style="color:#2563eb;">' + escHtml(qr.amountText || '') + '</strong></div>';
            qrHtml += '<div class="lx-d-kv"><span>Nội dung CK:</span><strong>' + escHtml(qr.addInfo || '') + '</strong> ' +
                '<button type="button" class="lx-ord-micro-action lx-copy-text-btn" data-copy="' + escHtml(qr.addInfo || '') + '" title="Copy nội dung chuyển khoản"><span class="dashicons dashicons-admin-page"></span></button>' +
            '</div>';
            qrHtml += '</div>';
        } else {
            qrHtml += '<div class="lx-ord-empty-mini">Chưa cấu hình tài khoản ngân hàng VietQR trong Theme Settings &gt; Thông tin Doanh nghiệp.</div>';
        }
        qrHtml += '</div>';

        var activeTab = $('.lx-drawer-tab.is-active').data('tab') || 'overview';

        $('#lx-drawer-body').html(
            '<div class="lx-d-tab-pane ' + (activeTab === 'overview' ? 'is-active' : '') + '" data-tab-pane="overview">' + overviewHtml + '</div>' +
            '<div class="lx-d-tab-pane ' + (activeTab === 'notes' ? 'is-active' : '') + '" data-tab-pane="notes">' + notesHtml + '</div>' +
            '<div class="lx-d-tab-pane ' + (activeTab === 'history' ? 'is-active' : '') + '" data-tab-pane="history">' + histHtml + '</div>' +
            '<div class="lx-d-tab-pane ' + (activeTab === 'vietqr' ? 'is-active' : '') + '" data-tab-pane="vietqr">' + qrHtml + '</div>'
        );
    }

    function buildNotesTimelineHtml(notes) {
        if (!notes || !notes.length) {
            return '<div class="lx-ord-empty-mini">Chưa có ghi chú nào cho đơn hàng này.</div>';
        }
        return notes.map(function (n) {
            return '<div class="lx-d-note-item ' + (n.customerNote ? 'is-customer' : '') + '">' +
                '<div class="lx-d-note-meta">' +
                    '<span><strong>' + escHtml(n.author) + '</strong> · ' + (n.customerNote ? 'Gửi cho khách' : 'Ghi chú nội bộ') + '</span>' +
                    '<span>' + escHtml(n.date) + '</span>' +
                '</div>' +
                '<div class="lx-d-note-body">' + escHtml(n.content) + '</div>' +
            '</div>';
        }).join('');
    }

    /* ======================================================================
       4b. Seen / Unseen Order Tracking & Sidebar Badge Sync
       ====================================================================== */
    function getRowOrderId($el) {
        if (!$el || !$el.length) {
            return 0;
        }
        var directId = Number($el.attr('data-order-id') || $el.data('order-id') || 0);
        if (directId > 0) {
            return directId;
        }
        var $row = $el.closest('#the-list tr');
        if ($row.length) {
            var rowId = Number(($row.attr('id') || '').replace(/^(order-|post-)/, ''));
            if (rowId > 0) {
                return rowId;
            }
            var cellId = Number($row.find('.lx-ord-actions-cell').attr('data-order-id') || 0);
            if (cellId > 0) {
                return cellId;
            }
        }
        return 0;
    }

    function syncOrdersMenuBadge(unreadCount) {
        var count = Math.max(0, Number(unreadCount || 0));
        state.unreadOrdersCount = count;

        var $menuLi = $('#adminmenu li.lx-menu-core-orders');
        if ($menuLi.length) {
            var $badge = $menuLi.find('.lx-orders-menu-badge');
            if (count > 0) {
                if ($badge.length) {
                    $badge.attr('class', 'awaiting-mod lx-orders-menu-badge count-' + count);
                    $badge.find('.pending-count').text(count);
                } else {
                    var $nameWrap = $menuLi.find('> a.menu-top .wp-menu-name').first();
                    if (!$nameWrap.length) {
                        $nameWrap = $menuLi.find('> a.menu-top').first();
                    }
                    $nameWrap.append(' <span class="awaiting-mod lx-orders-menu-badge count-' + count + '"><span class="pending-count">' + count + '</span></span>');
                }
            } else {
                $badge.remove();
            }
        }

        var $wooSubLink = $('#adminmenu ul.wp-submenu a[href="admin.php?page=wc-orders"], #adminmenu ul.wp-submenu a[href="edit.php?post_type=shop_order"]');
        if ($wooSubLink.length) {
            var $subBadge = $wooSubLink.find('.awaiting-mod, .update-plugins');
            if (count > 0) {
                if ($subBadge.length) {
                    $subBadge.attr('class', 'awaiting-mod update-plugins lx-orders-submenu-badge count-' + count);
                    $subBadge.find('.processing-count, .pending-count').text(count);
                } else {
                    $wooSubLink.append(' <span class="awaiting-mod update-plugins lx-orders-submenu-badge count-' + count + '"><span class="processing-count">' + count + '</span></span>');
                }
            } else {
                $subBadge.remove();
            }
        }

        $('#lx-orders-unseen-count-pill').text(count);
        $('#lx-orders-mark-all-seen').toggleClass('is-hidden', count <= 0);
    }

    function syncUnseenRowClasses() {
        $('#the-list tr').each(function () {
            var $row = $(this);
            var isUnseen = $row.find('.lx-ord-actions-cell').attr('data-unseen') === '1' ||
                $row.find('.lx-ord-number-cell.is-unseen').length > 0;
            $row.toggleClass('lx-ord-row-unseen', isUnseen);
        });
    }

    function markOrderSeen(orderId, skipAjax) {
        orderId = Number(orderId || 0);
        if (!orderId) {
            return;
        }
        var $row = $('#order-' + orderId + ', #post-' + orderId);
        var $cell = $('.lx-ord-actions-cell[data-order-id="' + orderId + '"]');
        var $numCell = $('.lx-ord-number-cell[data-order-id="' + orderId + '"]');

        var wasUnseen = ($cell.attr('data-unseen') === '1') ||
            ($numCell.attr('data-unseen') === '1') ||
            $numCell.hasClass('is-unseen') ||
            $row.hasClass('lx-ord-row-unseen');

        if (!wasUnseen) {
            return;
        }

        $row.removeClass('lx-ord-row-unseen');
        $cell.attr('data-unseen', '0');
        $numCell.attr('data-unseen', '0').removeClass('is-unseen');
        $row.find('.lx-ord-unseen-badge').remove();

        if (!skipAjax && state.unreadOrdersCount > 0) {
            syncOrdersMenuBadge(state.unreadOrdersCount - 1);
        }

        if (skipAjax || state.markingSeenIds[orderId]) {
            return;
        }
        state.markingSeenIds[orderId] = true;

        var doneMark = function (res) {
            if (res && res.success && res.data && typeof res.data.unreadCount === 'number') {
                syncOrdersMenuBadge(res.data.unreadCount);
            }
            delete state.markingSeenIds[orderId];
        };

        if (window.fetch && window.URLSearchParams) {
            var body = new window.URLSearchParams();
            body.append('action', 'lx_orders_mark_seen');
            body.append('security', cfg.nonce);
            body.append('order_id', String(orderId));
            window.fetch(cfg.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: body.toString()
            }).then(function (r) {
                return r.ok ? r.json() : null;
            }).then(doneMark).catch(function () {
                delete state.markingSeenIds[orderId];
            });
        } else {
            $.post(cfg.ajaxUrl, {
                action: 'lx_orders_mark_seen',
                security: cfg.nonce,
                order_id: orderId
            }).done(doneMark).always(function () {
                delete state.markingSeenIds[orderId];
            });
        }
    }

    /* ======================================================================
       5. Init & Event Bindings
       ====================================================================== */
    $(document).ready(function () {
        var $dash = $('#lx-orders-dashboard');
        if (!$dash.length) {
            return;
        }

        enhanceTableContainer();
        initCustomerSelect2();
        stripOrderNumberRowLinks();
        syncUnseenRowClasses();
        syncOrdersMenuBadge(state.unreadOrdersCount);
        collectVisibleOrderIds();
        if (cfg.liveEnabled !== false) {
            initLiveOrdersSync();
        }

        var $searchInput = $('#orders-search-input-search-input');
        if ($searchInput.length && !$searchInput.attr('placeholder')) {
            $searchInput.attr('placeholder', cfg.searchHint);
        }

        // Normalize search query & reset pagination whenever searching via moved search-box
        function prepareOrderSearchSubmit() {
            var $form = $('#wc-orders-filter, #posts-filter').first();
            var $sInput = $('.lx-ord-table-head-bar input[name="s"], #orders-search-input-search-input').first();
            var $filterSel = $('.lx-ord-table-head-bar select[name="search-filter"], #order-search-filter').first();
            if ($sInput.length) {
                var val = $.trim($sInput.val() || '');
                if ($filterSel.length && $filterSel.val() === 'order_id') {
                    val = val.replace(/^#+/, '');
                }
                $sInput.val(val);
            }
            if ($form.length) {
                $form.find('input[name="paged"]').val('1');
            }
            return $form;
        }

        $(document).on('click', '.lx-ord-table-head-bar #search-submit, #search-submit', function () {
            prepareOrderSearchSubmit();
        });

        $(document).on('keydown', '.lx-ord-table-head-bar input[name="s"], #orders-search-input-search-input', function (e) {
            if (e.key === 'Enter' || e.which === 13) {
                e.preventDefault();
                var $form = prepareOrderSearchSubmit();
                if ($form.length && $form[0]) {
                    if (typeof $form[0].requestSubmit === 'function') {
                        var submitBtn = document.getElementById('search-submit');
                        $form[0].requestSubmit(submitBtn || undefined);
                    } else {
                        $form[0].submit();
                    }
                }
            }
        });

        var currentSearch = window.location.search ? window.location.search.replace(/^\?/, '') : '';
        var exportUrl = cfg.exportBase + (currentSearch ? '&' + currentSearch : '');
        $('#lx-orders-export-csv-btn').attr('href', exportUrl);

        // Default report panel to expanded (Japanese Anshin & Ichimoku Ryouzen: all key info visible upfront).
        var savedCollapsed = window.localStorage.getItem('lx_orders_panel_collapsed');
        if (savedCollapsed === '1') {
            $dash.addClass('is-collapsed');
            $('#lx-orders-toggle-panel').attr('aria-expanded', 'false');
        } else {
            $dash.removeClass('is-collapsed');
            $('#lx-orders-toggle-panel').attr('aria-expanded', 'true');
        }
        if (window.localStorage.getItem('lx_orders_charts_visible') === '1') {
            $('#lx-orders-charts-row').removeClass('is-hidden');
            $('#lx-orders-toggle-charts').attr('aria-expanded', 'true');
        }

        $(document).on('click', '#lx-toggle-adv-filters', function () {
            var $wrap = $('#lx-adv-filters-wrap');
            var open = $wrap.toggleClass('is-open').hasClass('is-open');
            $(this).toggleClass('is-open', open).attr('aria-expanded', open ? 'true' : 'false');
        });

        if (cfg.statsEnabled !== false) {
            try {
                var initialRaw = $dash.attr('data-initial-report');
                if (initialRaw) {
                    var parsedInitial = JSON.parse(initialRaw);
                    if (parsedInitial && parsedInitial.period) {
                        state.currentPeriod = parsedInitial.period;
                    }
                    renderReport(parsedInitial);
                }
            } catch (err) {
                fetchReport('30days');
            }
        }

        // Redraw SVG chart cleanly on resize (debounced) so text stays crisp
        var resizeTimer = null;
        $(window).on('resize', function () {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function () {
                if (state.reportData && state.reportData.chart) {
                    renderSvgChart(state.reportData.chart);
                }
                closeStatusPopover();
            }, 150);
        });

        // Period switching & custom date toggle
        $(document).on('click', '.lx-ord-period-btn', function () {
            var period = $(this).data('period');
            $('.lx-ord-period-btn').removeClass('is-active');
            $(this).addClass('is-active');

            if (period === 'custom') {
                $('#lx-report-custom-wrap').css('display', 'inline-flex');
                return;
            }
            $('#lx-report-custom-wrap').hide();
            fetchReport(period);
        });

        $('#lx-report-apply-custom').on('click', function () {
            var from = $('#lx-report-date-from').val();
            var to   = $('#lx-report-date-to').val();
            if (!from || !to) {
                showToast('Vui lòng chọn đủ Từ ngày và Đến ngày.', 'error');
                return;
            }
            fetchReport('custom', from, to);
        });

        $('#lx-orders-toggle-charts').on('click', function () {
            var $charts = $('#lx-orders-charts-row');
            var hidden = $charts.toggleClass('is-hidden').hasClass('is-hidden');
            $(this).attr('aria-expanded', hidden ? 'false' : 'true');
            window.localStorage.setItem('lx_orders_charts_visible', hidden ? '0' : '1');
            if (!hidden && state.reportData && state.reportData.chart) {
                renderSvgChart(state.reportData.chart);
            }
        });

        $('#lx-orders-toggle-panel').on('click', function () {
            var collapsed = $dash.toggleClass('is-collapsed').hasClass('is-collapsed');
            $(this).attr('aria-expanded', collapsed ? 'false' : 'true');
            window.localStorage.setItem('lx_orders_panel_collapsed', collapsed ? '1' : '0');
        });

        $(document).on('click', '.lx-chart-metric-btn', function () {
            $('.lx-chart-metric-btn').removeClass('is-active');
            $(this).addClass('is-active');
            state.chartMetric = $(this).data('metric');
            if (state.reportData) {
                renderSvgChart(state.reportData.chart || []);
            }
        });

        // Smooth Chart Tooltip Hover
        $(document).on('mouseenter', '.lx-ord-chart-hit', function () {
            var $hit = $(this);
            var $box = $('#lx-orders-svg-chart');
            var $tip = $box.find('.lx-ord-chart-tooltip');
            var px = Number($hit.data('px')) || 0;
            var py = Number($hit.data('py')) || 0;

            $tip.html(
                '<strong>' + escHtml($hit.data('date')) + '</strong><br>' +
                'Đơn hàng: ' + escHtml($hit.data('orders')) + '<br>' +
                'Doanh thu: ' + escHtml($hit.data('revenue'))
            ).show();

            var tipW = $tip.outerWidth() || 140;
            var tipH = $tip.outerHeight() || 54;
            var left = Math.min($box.width() - tipW - 6, Math.max(6, px - tipW / 2));
            var top  = Math.max(4, py - tipH - 12);
            $tip.css({ left: left + 'px', top: top + 'px' });
        }).on('mouseleave', '.lx-ord-chart-hit', function () {
            $('#lx-orders-svg-chart .lx-ord-chart-tooltip').hide();
        });

        // Copy button
        $(document).on('click', '.lx-copy-text-btn', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var oid = getRowOrderId($(this));
            if (oid > 0) {
                markOrderSeen(oid, false);
            }
            copyToClipboard($(this).attr('data-copy'));
        });

        // Next-step quick status button
        $(document).on('click', '.lx-btn-quick-status', function (e) {
            e.preventDefault();
            var $btn = $(this);
            var orderId = Number($btn.data('order-id'));
            var status = $btn.data('status');
            closeMoreActionsPopover();
            if (!orderId || !status || state.updatingStatusIds[orderId]) {
                return;
            }
            changeOrderStatus(orderId, status);
        });

        // Interactive Status Badge Popover
        $(document).on('click', '.wc-orders-list-table td.column-order_status mark.order-status', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var $mark = $(this);
            var $row = $mark.closest('tr');
            var orderId = Number(($row.attr('id') || '').replace(/^(order-|post-)/, ''));
            if (!orderId || state.updatingStatusIds[orderId]) {
                return;
            }
            markOrderSeen(orderId, false);
            if (state.popoverOrderId === orderId && $('#lx-status-popover').hasClass('is-open')) {
                closeStatusPopover();
                return;
            }
            var m = ($mark.attr('class') || '').match(/\bstatus-([^\s]+)/);
            var curStatus = m ? m[1] : '';
            openStatusPopover($mark, orderId, curStatus);
        });

        $(document).on('click', '.lx-ord-pop-item', function (e) {
            e.stopPropagation();
            var $item = $(this);
            var newStatus = $item.data('status');
            var orderId = state.popoverOrderId;
            var isCurrent = $item.hasClass('is-current');
            closeStatusPopover();
            if (orderId && newStatus && !isCurrent && !state.updatingStatusIds[orderId]) {
                changeOrderStatus(orderId, newStatus);
            }
        });

        $(document).on('click', function (e) {
            if (!$(e.target).closest('#lx-status-popover, mark.order-status').length) {
                closeStatusPopover();
            }
            if (!$(e.target).closest('#lx-more-actions-popover, .lx-btn-more-actions').length) {
                closeMoreActionsPopover();
            }
        });

        $(window).on('scroll resize', repositionActivePopover);
        $(document).on('scroll', '.lx-ord-table-scroll', repositionActivePopover);

        // Row 1-click Paid / Unpaid toggle
        $(document).on('click', '.lx-btn-toggle-paid', function (e) {
            e.preventDefault();
            var $btn = $(this);
            var orderId = Number($btn.data('order-id'));
            var nextPaid = Number($btn.attr('data-paid')) !== 1;
            $btn.prop('disabled', true);
            toggleOrderPaid(orderId, nextPaid, function () {
                $btn.prop('disabled', false);
            });
        });

        // Row More Actions Menu (...)
        $(document).on('click', '.lx-btn-more-actions', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var orderId = Number($(this).data('order-id'));
            markOrderSeen(orderId, false);
            openMoreActionsPopover($(this), orderId);
        });

        // Any click anywhere inside an order item row (or on its controls) marks it seen immediately
        var rowPointerDown = null;
        $(document).on('mousedown', '#the-list tr', function (e) {
            rowPointerDown = { x: e.clientX, y: e.clientY };
        });

        $(document).on('click', '#the-list tr', function (e) {
            var $target = $(e.target);
            // Ignore only if user actively dragged on this click (> 12px) to highlight text
            if (rowPointerDown && !$target.closest('a, button, input, select, mark.order-status').length) {
                var dx = Math.abs(e.clientX - rowPointerDown.x);
                var dy = Math.abs(e.clientY - rowPointerDown.y);
                if (dx > 12 || dy > 12) {
                    rowPointerDown = null;
                    return;
                }
            }
            rowPointerDown = null;

            var oid = getRowOrderId($(this));
            if (oid > 0) {
                // Buttons with their own AJAX endpoints will still receive authoritative unreadCount;
                // fire keepalive mark_seen unless the target button triggers an AJAX endpoint that marks it on the server.
                var handledByOwnAjax = $target.closest('.lx-btn-quick-detail, a.order-preview, .lx-btn-quick-status, .lx-btn-toggle-paid').length > 0;
                markOrderSeen(oid, handledByOwnAjax);
            }
        });

        $(document).on('change', '#the-list input[type="checkbox"]', function () {
            var oid = getRowOrderId($(this));
            if (oid > 0) {
                markOrderSeen(oid, false);
            }
        });

        $(document).on('click', '#lx-more-actions-popover a, #lx-more-actions-popover button', function () {
            var oid = Number($(this).data('order-id') || state.morePopoverOrderId || 0);
            if (oid > 0 && !$(this).hasClass('lx-more-act-detail') && !$(this).hasClass('lx-more-act-note') && !$(this).hasClass('lx-more-act-paid')) {
                markOrderSeen(oid, false);
            }
        });

        // Mark all pending/on-hold/processing orders as seen
        $('#lx-orders-mark-all-seen').on('click', function () {
            var $btn = $(this);
            $btn.prop('disabled', true);
            $.post(cfg.ajaxUrl, {
                action: 'lx_orders_mark_seen',
                security: cfg.nonce,
                mode: 'all'
            }).done(function (res) {
                if (res && res.success && res.data) {
                    $('#the-list tr').removeClass('lx-ord-row-unseen');
                    $('#the-list .lx-ord-actions-cell, #the-list .lx-ord-number-cell').attr('data-unseen', '0').removeClass('is-unseen');
                    $('#the-list .lx-ord-unseen-badge').remove();
                    syncOrdersMenuBadge(res.data.unreadCount);
                    showToast('Đã đánh dấu tất cả đơn hàng là đã xem.', 'success');
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            }).fail(function () {
                showToast(cfg.i18n.errorGeneric, 'error');
            }).always(function () {
                $btn.prop('disabled', false);
            });
        });

        $(document).on('click', '.lx-more-act-detail', function () {
            openDrawer($(this).data('order-id'), 'overview');
        });

        $(document).on('click', '.lx-more-act-note', function () {
            openDrawer($(this).data('order-id'), 'notes');
        });

        $(document).on('click', '.lx-more-act-paid', function () {
            var orderId = Number($(this).data('order-id'));
            var nextPaid = Number($(this).data('next-paid')) === 1;
            closeMoreActionsPopover();
            toggleOrderPaid(orderId, nextPaid);
        });

        $(document).on('click', '.lx-more-act-copy', function () {
            var orderId = Number($(this).data('order-id'));
            var text = $('.lx-ord-actions-cell[data-order-id="' + orderId + '"]').attr('data-copy');
            closeMoreActionsPopover();
            copyToClipboard(text);
        });

        // Drawer Paid Toggle
        $(document).on('click', '#lx-d-toggle-paid-btn', function () {
            if (!state.currentOrderId) {
                return;
            }
            var $btn = $(this);
            var nextPaid = Number($btn.attr('data-paid')) !== 1;
            $btn.prop('disabled', true);
            toggleOrderPaid(state.currentOrderId, nextPaid, function (data) {
                $btn.prop('disabled', false)
                    .attr('data-paid', data.isPaid ? '1' : '0')
                    .toggleClass('is-paid', data.isPaid)
                    .toggleClass('is-unpaid', !data.isPaid)
                    .text(data.isPaid ? 'Đã thanh toán' : 'Chưa thanh toán');
            });
        });

        // Drawer Inline Quick-Edit Customer/Address/Note
        $(document).on('click', '#lx-d-toggle-quick-edit', function () {
            $('#lx-d-quick-edit-form').toggleClass('is-open');
        });
        $(document).on('click', '#lx-qe-cancel', function () {
            $('#lx-d-quick-edit-form').removeClass('is-open');
        });
        $(document).on('click', '#lx-qe-save', function () {
            if (!state.currentOrderId) {
                return;
            }
            var $btn = $(this);
            $btn.prop('disabled', true);
            $.post(cfg.ajaxUrl, {
                action: 'lx_orders_quick_update_info',
                security: cfg.nonce,
                order_id: state.currentOrderId,
                full_name: $('#lx-qe-name').val(),
                phone: $('#lx-qe-phone').val(),
                email: $('#lx-qe-email').val(),
                address_1: $('#lx-qe-address').val(),
                city: $('#lx-qe-city').val(),
                customer_note: $('#lx-qe-note').val()
            }).done(function (res) {
                if (res && res.success && res.data) {
                    var d = res.data;
                    markOrderSeen(state.currentOrderId, true);
                    if (typeof d.unreadCount === 'number') {
                        syncOrdersMenuBadge(d.unreadCount);
                    }
                    $('.lx-ord-actions-cell[data-order-id="' + state.currentOrderId + '"]').attr('data-copy', d.copyText || '');
                    showToast('Đã lưu thông tin đơn hàng.', 'success');
                    openDrawer(state.currentOrderId, 'overview');
                    // Update visible table row phone & address immediately
                    var $row = $('#order-' + state.currentOrderId + ', #post-' + state.currentOrderId);
                    if ($row.length) {
                        var $phoneLink = $row.find('.lx-jp-phone-link, .lx-ord-phone-link');
                        if ($phoneLink.length && d.phone) {
                            $phoneLink.attr('href', 'tel:' + d.phoneClean).text(d.phone);
                            $row.find('.lx-ord-zalo-link').attr('href', 'https://zalo.me/' + (d.zaloPhone || d.phoneClean));
                        }
                        if (d.compactAddress) {
                            $row.find('.lx-jp-addr-full, .lx-ord-addr-line').text(d.compactAddress).attr('title', d.compactAddress);
                        }
                    }
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            }).fail(function () {
                showToast(cfg.i18n.errorGeneric, 'error');
            }).always(function () {
                $btn.prop('disabled', false);
            });
        });

        // Open Quick Detail Drawer
        $(document).on('click', '.lx-btn-quick-detail', function (e) {
            e.preventDefault();
            openDrawer($(this).data('order-id'));
        });

        $(document).on('click', '.wc-orders-list-table a.order-preview', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();
            openDrawer($(this).data('order-id'));
        });

        $('#lx-drawer-prev').on('click', function () {
            var idx = state.visibleOrderIds.indexOf(Number(state.currentOrderId));
            if (idx > 0) {
                openDrawer(state.visibleOrderIds[idx - 1]);
            }
        });
        $('#lx-drawer-next').on('click', function () {
            var idx = state.visibleOrderIds.indexOf(Number(state.currentOrderId));
            if (idx !== -1 && idx < state.visibleOrderIds.length - 1) {
                openDrawer(state.visibleOrderIds[idx + 1]);
            }
        });

        $('#lx-drawer-close, .lx-ord-drawer-backdrop').on('click', closeDrawer);
        $(document).on('keydown', function (e) {
            if (e.key === 'Escape') {
                closeStatusPopover();
                closeMoreActionsPopover();
                if ($('#lx-order-drawer').hasClass('is-open')) {
                    closeDrawer();
                }
            }
        });

        $(document).on('click', '.lx-drawer-tab', function () {
            var tab = $(this).data('tab');
            $('.lx-drawer-tab').removeClass('is-active');
            $(this).addClass('is-active');
            $('.lx-d-tab-pane').removeClass('is-active');
            $('.lx-d-tab-pane[data-tab-pane="' + tab + '"]').addClass('is-active');
        });

        $('#lx-drawer-status-save').on('click', function () {
            if (!state.currentOrderId || state.updatingStatusIds[state.currentOrderId]) {
                return;
            }
            var newStatus = $('#lx-drawer-status-select').val();
            changeOrderStatus(state.currentOrderId, newStatus, function (data) {
                $('#lx-drawer-status-badge')
                    .attr('class', 'lx-ord-status-badge status-' + data.status)
                    .text(data.statusLabel);
                if (data.notes) {
                    $('#lx-drawer-notes-count').text(data.notes.length);
                    $('#lx-drawer-notes-timeline').html(buildNotesTimelineHtml(data.notes));
                }
            });
        });

        $('#lx-drawer-copy-btn').on('click', function () {
            if (state.currentOrderData && state.currentOrderData.copyText) {
                copyToClipboard(state.currentOrderData.copyText);
            }
        });

        $(document).on('click', '#lx-d-staff-save', function () {
            var $btn = $(this).prop('disabled', true);
            $.post(cfg.ajaxUrl, {
                action: 'lx_orders_assign_staff',
                security: cfg.nonce,
                order_id: state.currentOrderId,
                staff_id: $('#lx-d-staff-select').val()
            }).done(function (res) {
                if (res && res.success) {
                    showToast('Đã cập nhật nhân viên phụ trách đơn hàng.', 'success');
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            }).fail(function () {
                showToast(cfg.i18n.errorGeneric, 'error');
            }).always(function () {
                $btn.prop('disabled', false);
            });
        });

        $(document).on('click', '#lx-drawer-care-submit', function () {
            var $btn = $(this);
            var note = ($('#lx-drawer-care-input').val() || '').trim();
            if (!note) {
                showToast(cfg.i18n.emptyNote, 'error');
                return;
            }
            $btn.prop('disabled', true);
            $.post(cfg.ajaxUrl, {
                action: 'lx_orders_add_care_log',
                security: cfg.nonce,
                order_id: state.currentOrderId,
                note: note
            }).done(function (res) {
                if (res && res.success && res.data) {
                    $('#lx-drawer-care-input').val('');
                    if (res.data.handledByName) {
                        $('#lx-d-handled-by').html('<strong>' + escHtml(res.data.handledByName) + '</strong>' + (res.data.handledAt ? ' <span class="lx-ord-muted">(' + escHtml(res.data.handledAt) + ')</span>' : ''));
                    }
                    if (Array.isArray(res.data.careLogs)) {
                        var clHtml = '';
                        res.data.careLogs.forEach(function (cl) {
                            clHtml += '<div class="lx-d-kv" style="font-size:12px;padding:4px 0;border-bottom:1px dashed #e2e8f0;"><span class="lx-ord-muted">[' + escHtml(cl.time) + ']</span> <strong>' + escHtml(cl.staffName) + '</strong> <span class="lx-ord-tag" style="margin:0 4px;">' + escHtml(cl.actionLabel) + '</span> ' + escHtml(cl.note) + '</div>';
                        });
                        $('#lx-drawer-care-logs').html(clHtml);
                    }
                    showToast('Đã ghi nhận nhật ký chăm sóc đơn hàng.', 'success');
                } else {
                    showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
                }
            }).fail(function () {
                showToast(cfg.i18n.errorGeneric, 'error');
            }).always(function () {
                $btn.prop('disabled', false);
            });
        });

        $(document).on('click', '#lx-drawer-note-submit', function () {
            var $btn = $(this);
            var note = ($('#lx-drawer-note-input').val() || '').trim();
            if (!note) {
                showToast(cfg.i18n.emptyNote, 'error');
                return;
            }
            $btn.prop('disabled', true);
            $.post(cfg.ajaxUrl, {
                action: 'lx_orders_add_note',
                security: cfg.nonce,
                order_id: state.currentOrderId,
                note: note,
                is_customer_note: $('#lx-drawer-note-customer').is(':checked') ? 1 : 0
            }).done(function (res) {
                if (res && res.success && res.data) {
                    markOrderSeen(state.currentOrderId, true);
                    if (typeof res.data.unreadCount === 'number') {
                        syncOrdersMenuBadge(res.data.unreadCount);
                    }
                    $('#lx-drawer-note-input').val('');
                    $('#lx-drawer-note-customer').prop('checked', false);
                    $('#lx-drawer-notes-count').text((res.data.notes || []).length);
                    $('#lx-drawer-notes-timeline').html(buildNotesTimelineHtml(res.data.notes || []));
                    showToast(cfg.i18n.noteAdded, 'success');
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
