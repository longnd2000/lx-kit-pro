(function ($) {
    'use strict';

    if (typeof window.lxStoreDashConfig === 'undefined') {
        return;
    }

    var cfg = window.lxStoreDashConfig;
    var state = {
        data: null,
        period: '30days',
        dateFrom: '',
        dateTo: '',
        chartMetric: 'revenue'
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

    function fmtNum(val) {
        return (Number(val) || 0).toLocaleString('vi-VN');
    }

    function fmtShortMoney(val) {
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

    function showToast(msg, type) {
        var $wrap = $('#lx-sd-toast-wrap');
        if (!$wrap.length) {
            return;
        }
        var cls = type === 'error' ? 'is-error' : (type === 'success' ? 'is-success' : '');
        var icon = type === 'error' ? 'dashicons-warning' : 'dashicons-yes-alt';
        var $t = $('<div class="lx-sd-toast ' + cls + '"><span class="dashicons ' + icon + '"></span><span>' + escHtml(msg) + '</span></div>');
        $wrap.append($t);
        setTimeout(function () {
            $t.fadeOut(200, function () { $(this).remove(); });
        }, 2500);
    }

    function updateExportHref() {
        var url = cfg.exportBase + '&period=' + encodeURIComponent(state.period);
        if (state.period === 'custom' && state.dateFrom && state.dateTo) {
            url += '&date_from=' + encodeURIComponent(state.dateFrom) + '&date_to=' + encodeURIComponent(state.dateTo);
        }
        $('#lx-sd-export-csv').attr('href', url);
    }

    function setDelta($el, delta) {
        if (!delta || !delta.text) {
            $el.text('').removeClass('is-up is-down');
            return;
        }
        $el.text(delta.text)
            .removeClass('is-up is-down')
            .addClass(delta.direction === 'up' ? 'is-up' : 'is-down');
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
        var $box = $('#lx-sd-svg-chart');
        $box.empty();

        if (!series || !series.length) {
            $box.html('<div class="lx-sd-empty">' + escHtml(cfg.i18n.noData) + '</div>');
            $('#lx-sd-chart-peak').text('');
            $('#lx-sd-chart-avg').text('');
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
        $('#lx-sd-chart-peak').text(
            'Đỉnh (' + (peakRow.label || '') + '): ' + (metric === 'orders' ? (fmtNum(maxVal) + ' đơn') : fmtShortMoney(maxVal))
        );
        $('#lx-sd-chart-avg').text(
            'TB/ngày: ' + (metric === 'orders' ? (avgVal.toFixed(1) + ' đơn') : fmtShortMoney(avgVal))
        );

        if (maxVal <= 0) {
            maxVal = 1;
        }
        if (maxOrders <= 0) {
            maxOrders = 1;
        }

        var w = Math.max(360, $box.width() || 680);
        var h = 216;
        var padL = 54;
        var padR = 16;
        var padT = 16;
        var padB = 26;
        var plotW = w - padL - padR;
        var plotH = h - padT - padB;
        var count = series.length;

        var pts = series.map(function (d, idx) {
            var v = metric === 'orders' ? Number(d.orders || 0) : Number(d.revenue || 0);
            var x = count === 1 ? (padL + plotW / 2) : (padL + (idx / (count - 1)) * plotW);
            var y = padT + plotH - (v / maxVal) * plotH;
            return { x: x, y: y, raw: d, isPeak: idx === peakIdx && v > 0 };
        });

        var svg = [
            '<svg viewBox="0 0 ' + w + ' ' + h + '" width="' + w + '" height="' + h + '" role="img" aria-label="Biểu đồ cửa hàng">',
            '<defs><linearGradient id="lxSdGrad" x1="0" y1="0" x2="0" y2="1">',
            '<stop offset="0%" stop-color="#0066cc" stop-opacity="0.22"/>',
            '<stop offset="100%" stop-color="#0f2d59" stop-opacity="0.02"/>',
            '</linearGradient></defs>'
        ];

        [0, 0.25, 0.5, 0.75, 1].forEach(function (ratio) {
            var gy = padT + plotH * (1 - ratio);
            var gv = maxVal * ratio;
            var lbl = metric === 'orders' ? Math.round(gv) : fmtShortMoney(gv);
            svg.push('<line x1="' + padL + '" y1="' + gy.toFixed(1) + '" x2="' + (w - padR) + '" y2="' + gy.toFixed(1) + '" stroke="#e2e8f0" stroke-width="1"' + (ratio > 0 && ratio < 1 ? ' stroke-dasharray="2 3"' : '') + '/>');
            svg.push('<text x="' + (padL - 8) + '" y="' + (gy + 3.5).toFixed(1) + '" text-anchor="end" font-size="10.5" fill="#475569" font-weight="600" font-family="Inter, sans-serif">' + escHtml(lbl) + '</text>');
        });

        // Secondary subtle order-volume bars for dual visual density
        var slotW = count > 1 ? (plotW / (count - 1)) : plotW;
        var barW = Math.max(4, Math.min(18, slotW * 0.42));
        pts.forEach(function (pt) {
            var ordCount = Number(pt.raw.orders || 0);
            if (ordCount > 0) {
                var bh = metric === 'orders' ? ((ordCount / maxVal) * plotH) : ((ordCount / maxOrders) * (plotH * 0.55));
                var by = padT + plotH - bh;
                svg.push('<rect x="' + (pt.x - barW / 2).toFixed(1) + '" y="' + by.toFixed(1) + '" width="' + barW.toFixed(1) + '" height="' + bh.toFixed(1) + '" rx="2" fill="' + (metric === 'orders' ? '#bfdbfe' : '#e0edff') + '"/>');
            }
        });

        if (pts.length > 1) {
            var linePath = buildSmoothPath(pts);
            var baseY = (padT + plotH).toFixed(1);
            var areaPath = linePath + ' L' + pts[pts.length - 1].x.toFixed(1) + ',' + baseY + ' L' + pts[0].x.toFixed(1) + ',' + baseY + ' Z';
            svg.push('<path d="' + areaPath + '" fill="url(#lxSdGrad)"/>');
            svg.push('<path d="' + linePath + '" fill="none" stroke="#0f2d59" stroke-width="2.4" stroke-linecap="round"/>');
        }

        var labelStep = count > 16 ? Math.ceil(count / 8) : (count > 9 ? 2 : 1);

        pts.forEach(function (pt, idx) {
            var d = pt.raw;
            var hitX = count === 1 ? padL : Math.max(padL - 8, pt.x - slotW / 2);
            var hitW = count === 1 ? plotW : slotW;

            svg.push('<g class="lx-sd-chart-group' + (count === 1 || pt.isPeak ? ' is-active' : '') + '">');
            svg.push('<line class="lx-sd-chart-guide" x1="' + pt.x.toFixed(1) + '" y1="' + padT + '" x2="' + pt.x.toFixed(1) + '" y2="' + (padT + plotH) + '"/>');
            if (pt.isPeak) {
                svg.push('<circle cx="' + pt.x.toFixed(1) + '" cy="' + pt.y.toFixed(1) + '" r="6" fill="#ffcf33" stroke="#0f2d59" stroke-width="2"/>');
            } else {
                svg.push('<circle class="lx-sd-chart-dot" cx="' + pt.x.toFixed(1) + '" cy="' + pt.y.toFixed(1) + '" r="4.5"/>');
            }
            svg.push(
                '<rect class="lx-sd-chart-hit" x="' + hitX.toFixed(1) + '" y="' + padT + '" width="' + hitW.toFixed(1) + '" height="' + plotH + '" ' +
                'data-px="' + pt.x.toFixed(1) + '" data-py="' + pt.y.toFixed(1) + '" ' +
                'data-date="' + escHtml(d.label) + '" data-orders="' + escHtml(d.orders) + '" data-revenue="' + escHtml(fmtNum(d.revenue) + ' ' + cfg.currency) + '"/>'
            );
            svg.push('</g>');

            if (idx % labelStep === 0 || idx === count - 1) {
                svg.push('<text x="' + pt.x.toFixed(1) + '" y="' + (h - 6) + '" text-anchor="middle" font-size="10.5" fill="#475569" font-weight="600" font-family="Inter, sans-serif">' + escHtml(d.label) + '</text>');
            }
        });

        svg.push('</svg><div class="lx-sd-chart-tooltip"></div>');
        $box.html(svg.join(''));
    }

    function renderStackedBar(segments) {
        if (!segments || !segments.length) {
            return '';
        }
        var active = segments.filter(function (s) { return Number(s.percent || 0) > 0; });
        if (!active.length) {
            return '';
        }
        return '<div class="lx-sd-stacked-wrap">' +
            '<div class="lx-sd-stacked-bar">' +
            active.map(function (s) {
                return '<span class="lx-sd-stacked-seg ' + escHtml(s.cls || '') + '" style="width:' + Math.max(2, Number(s.percent || 0)) + '%" title="' + escHtml(s.label + ': ' + s.percent + '%') + '"></span>';
            }).join('') +
            '</div>' +
            '<div class="lx-sd-stacked-legend">' +
            active.slice(0, 4).map(function (s) {
                return '<span class="lx-sd-leg-item"><i class="lx-sd-leg-dot ' + escHtml(s.cls || '') + '"></i>' + escHtml(s.label) + ' <strong>' + escHtml(s.percent) + '%</strong></span>';
            }).join('') +
            '</div>' +
        '</div>';
    }

    function renderBarList(items, options) {
        var opts = options || {};
        if (!items || !items.length) {
            return '<div class="lx-sd-empty">' + escHtml(cfg.i18n.noData) + '</div>';
        }
        return '<div class="lx-sd-bar-list">' + items.map(function (it) {
            var tag = it.url ? 'a' : 'div';
            var href = it.url ? ' href="' + escHtml(it.url) + '"' : '';
            var fillCls = opts.fillClassFn ? (' ' + opts.fillClassFn(it)) : (it.cls ? (' ' + it.cls) : '');
            var pct = Math.min(100, Math.max(0, Number(it.percent || 0)));
            return '<' + tag + href + ' class="lx-sd-bar-row">' +
                '<div class="lx-sd-bar-top">' +
                    '<span class="lx-sd-bar-name">' + escHtml(it.label) + '</span>' +
                    '<span class="lx-sd-bar-val"><strong>' + escHtml(it.valText) + '</strong> (' + escHtml(pct) + '%)</span>' +
                '</div>' +
                '<div class="lx-sd-bar-track"><div class="lx-sd-bar-fill' + fillCls + '" style="width:' + pct + '%;"></div></div>' +
            '</' + tag + '>';
        }).join('') + '</div>';
    }

    function rankCls(idx) {
        if (idx === 0) return ' is-r1';
        if (idx === 1) return ' is-r2';
        if (idx === 2) return ' is-r3';
        return '';
    }

    function renderAlerts(alerts) {
        var $strip = $('#lx-sd-alerts-strip');
        if (!alerts || !alerts.length) {
            $strip.hide().empty();
            return;
        }
        var html = '<span class="lx-sd-alert-title">Cần chú ý:</span>' +
            alerts.map(function (a) {
                return '<a href="' + escHtml(a.url) + '" class="lx-sd-alert-chip is-' + escHtml(a.level || 'warn') + '">' + escHtml(a.label) + '</a>';
            }).join('');
        $strip.html(html).css('display', 'flex');
    }

    function renderDashboard(data) {
        if (!data || !data.orders) {
            return;
        }
        state.data = data;

        var ok = data.orders.kpis || {};
        var pk = data.products || {};
        var inv = pk.inventory || {};
        var vw = pk.views || {};
        var ck = data.customers || {};
        var gw = data.gateway || {};
        var eco = data.ecosystem || {};

        $('#lx-sd-period-badge').text(data.periodLabel || '');
        $('#lx-sd-generated-at').text(data.generatedAt || '');
        $('#lx-sd-chart-sub').text(data.periodLabel || '');

        renderAlerts(data.alerts || []);

        // Instant Operations Pulse Strip
        $('#lx-sd-pulse-aov').text(ok.aovFmt || '0');
        $('#lx-sd-pulse-rate').text((ok.completionRate || 0) + '% (' + fmtNum(ok.completedCount) + '/' + fmtNum(ok.totalOrders) + ')');
        $('#lx-sd-pulse-paid').text((ok.paidRate || 0) + '% (' + fmtNum(ok.paidCount) + ' đơn)');
        $('#lx-sd-pulse-ship').text((ok.shippingFmt || '0') + ' / ' + (ok.taxFmt || '0'));
        $('#lx-sd-pulse-vat').text(fmtNum(ok.vatCount) + ' đơn');

        // Band 1: 6 Executive KPIs
        $('#lx-sd-kpi-rev').text(ok.grossRevenueFmt || '0');
        setDelta($('#lx-sd-rev-delta'), ok.revenueDelta);
        $('#lx-sd-kpi-rev-sub').html('Hoàn thành: <strong>' + escHtml(ok.completedRevenueFmt) + '</strong> · Giảm: <strong>' + escHtml(ok.discountFmt) + '</strong>');

        $('#lx-sd-kpi-orders').text(fmtNum(ok.totalOrders));
        setDelta($('#lx-sd-ord-delta'), ok.ordersDelta);
        $('#lx-sd-kpi-orders-sub').html('Hôm nay: <strong>' + fmtNum(ok.todayOrders) + '</strong> · TB: <strong>' + escHtml(ok.aovFmt) + '</strong> · HT: <strong>' + escHtml(ok.completionRate) + '%</strong>');

        $('#lx-sd-kpi-products').text(fmtNum(inv.published) + ' / ' + fmtNum(inv.total));
        var $stockPill = $('#lx-sd-stock-pill').removeClass('is-ok is-warn is-danger');
        if (inv.outofstock > 0) {
            $stockPill.addClass('is-danger').text(inv.outofstock + ' hết hàng');
        } else if (inv.lowStock > 0) {
            $stockPill.addClass('is-warn').text(inv.lowStock + ' sắp hết');
        } else if (inv.total > 0) {
            $stockPill.addClass('is-ok').text('Kho ổn định');
        } else {
            $stockPill.text('');
        }
        $('#lx-sd-kpi-products-sub').html('Còn hàng: <strong>' + fmtNum(inv.instock) + '</strong> · Tồn kho: <strong>' + fmtNum(inv.totalUnits) + ' sp</strong>');

        $('#lx-sd-kpi-views').text(fmtNum(vw.total_views));
        var $vDelta = $('#lx-sd-views-delta').removeClass('is-up is-down');
        if (vw.month_badge && vw.month_trend !== 'flat') {
            $vDelta.addClass(vw.month_trend === 'up' ? 'is-up' : 'is-down').text(vw.month_badge);
        } else {
            $vDelta.text('');
        }
        $('#lx-sd-kpi-views-sub').html('Hôm nay: <strong>' + fmtNum(vw.views_today) + '</strong> · 7 ngày: <strong>' + fmtNum(vw.views_7d) + '</strong> · Tháng: <strong>' + fmtNum(vw.views_this_month) + '</strong>');

        $('#lx-sd-kpi-custs').text(fmtNum(ck.totalCustomers));
        $('#lx-sd-vip-pill').removeClass('is-info').addClass(ck.vipCount > 0 ? 'is-info' : '').text(ck.vipCount > 0 ? (ck.vipCount + ' VIP') : '');
        $('#lx-sd-kpi-custs-sub').html('Mới: <strong>' + fmtNum(ck.newInPeriod) + '</strong> · Đã mua: <strong>' + fmtNum(ck.buyersCount) + '</strong> · Quay lại: <strong>' + fmtNum(ck.repeatCount) + '</strong>');

        if (eco.wallet && eco.wallet.enabled) {
            $('#lx-sd-kpi-extra-label').text('Tổng số dư Ví khách');
            $('#lx-sd-extra-pill').removeClass('is-warn is-ok').addClass(eco.wallet.pendingRequests > 0 ? 'is-warn' : 'is-ok').text(eco.wallet.pendingRequests > 0 ? (eco.wallet.pendingRequests + ' chờ duyệt') : (fmtNum(eco.wallet.txCount) + ' GD'));
            $('#lx-sd-kpi-extra').text(eco.wallet.totalBalanceFmt);
            $('#lx-sd-kpi-extra-sub').html('Nạp kỳ: <strong>' + escHtml(eco.wallet.depositFmt) + '</strong> · Chi ví: <strong>' + escHtml(eco.wallet.spentFmt) + '</strong>');
        } else {
            $('#lx-sd-kpi-extra-label').text('Doanh thu tích lũy');
            $('#lx-sd-extra-pill').removeClass('is-warn is-ok').addClass('is-info').text(fmtNum(ok.allTimeOrders) + ' đơn');
            $('#lx-sd-kpi-extra').text(ok.allTimeRevenueFmt || '0');
            $('#lx-sd-kpi-extra-sub').html('Chờ TT: <strong>' + escHtml(ok.pendingAmountFmt) + '</strong> · VAT: <strong>' + fmtNum(ok.vatCount) + ' đơn</strong>');
        }

        // Band 2: Chart + Order Statuses & Channels
        renderSvgChart(data.orders.chart || []);
        $('#lx-sd-chart-foot').html(
            '<div class="lx-sd-cf-item"><span><i class="lx-sd-cf-dot is-green"></i>Hoàn thành (' + fmtNum(ok.completedCount) + ')</span><strong>' + escHtml(ok.completedRevenueFmt) + '</strong></div>' +
            '<div class="lx-sd-cf-item"><span><i class="lx-sd-cf-dot is-blue"></i>Đang giao (' + fmtNum(ok.deliveringCount) + ')</span><strong>' + escHtml(ok.deliveringAmountFmt) + '</strong></div>' +
            '<div class="lx-sd-cf-item"><span><i class="lx-sd-cf-dot is-orange"></i>Chờ xử lý (' + fmtNum(ok.pendingCount) + ')</span><strong>' + escHtml(ok.pendingAmountFmt) + '</strong></div>' +
            '<div class="lx-sd-cf-item"><span><i class="lx-sd-cf-dot is-red"></i>Hủy / Hoàn (' + fmtNum(ok.cancelledCount) + ')</span><strong>' + escHtml(ok.cancelledAmountFmt) + '</strong></div>'
        );

        function statusCls(slug) {
            if (slug === 'completed' || slug === 'grab-delivered') return 'is-green';
            if (slug === 'cancelled' || slug === 'failed' || slug === 'grab-failed') return 'is-red';
            if (slug === 'on-hold' || slug === 'pending') return 'is-orange';
            if (slug === 'processing' || slug === 'delivering' || slug === 'grab-shipping') return 'is-blue';
            return '';
        }

        var stItems = (data.orders.statuses || []).map(function (s) {
            return {
                slug: s.slug,
                cls: statusCls(s.slug),
                label: s.label,
                percent: s.percent,
                valText: fmtNum(s.count) + ' đơn · ' + s.amountFmt,
                url: s.url
            };
        });
        $('#lx-sd-statuses-bar').html(renderStackedBar(stItems));
        $('#lx-sd-statuses-list').html(renderBarList(stItems));

        var chPalette = ['is-blue', 'is-green', 'is-cyan', 'is-orange', ''];
        var chItems = (data.orders.channels || []).map(function (c, i) {
            return {
                cls: chPalette[i % chPalette.length],
                label: c.label,
                percent: c.percent,
                valText: fmtNum(c.orders) + ' đơn · ' + c.revenueFmt
            };
        });
        $('#lx-sd-channels-bar').html(renderStackedBar(chItems));
        $('#lx-sd-channels-list').html(renderBarList(chItems));

        // Band 3: Products, Categories/Coupons, Payments/Gateway
        var topSell = pk.topSelling || [];
        $('#lx-sd-prod-selling').html(topSell.length ? '<div class="lx-sd-list-rows">' + topSell.map(function (p, i) {
            return '<a href="' + escHtml(p.ordersUrl || p.editUrl || '#') + '" class="lx-sd-row-item">' +
                '<div class="lx-sd-row-left"><span class="lx-sd-rank' + rankCls(i) + '">' + (i + 1) + '</span>' +
                '<div class="lx-sd-row-main"><div class="lx-sd-row-title">' + escHtml(p.name) + '</div>' +
                '<div class="lx-sd-row-sub">Đã bán: <strong>' + fmtNum(p.qty) + ' sp</strong></div></div></div>' +
                '<div class="lx-sd-row-right"><div class="lx-sd-row-num">' + escHtml(p.revenueFmt) + '</div></div>' +
            '</a>';
        }).join('') + '</div>' : '<div class="lx-sd-empty">' + escHtml(cfg.i18n.noData) + '</div>');

        var topView = pk.topViewed || [];
        $('#lx-sd-prod-viewed').html(topView.length ? '<div class="lx-sd-list-rows">' + topView.map(function (p, i) {
            return '<a href="' + escHtml(p.editUrl || p.viewUrl || '#') + '" class="lx-sd-row-item">' +
                '<div class="lx-sd-row-left"><span class="lx-sd-rank' + rankCls(i) + '">' + (i + 1) + '</span>' +
                '<div class="lx-sd-row-main"><div class="lx-sd-row-title">' + escHtml(p.name) + '</div>' +
                '<div class="lx-sd-row-sub">Đã bán: ' + fmtNum(p.totalSales) + ' sp</div></div></div>' +
                '<div class="lx-sd-row-right"><div class="lx-sd-row-num">' + fmtNum(p.views) + '</div><div class="lx-sd-row-meta">lượt xem</div></div>' +
            '</a>';
        }).join('') + '</div>' : '<div class="lx-sd-empty">Chưa ghi nhận lượt xem sản phẩm.</div>');

        var lowList = pk.lowStockItems || [];
        $('#lx-sd-prod-stock').html(lowList.length ? '<div class="lx-sd-list-rows">' + lowList.map(function (p) {
            var isOut = p.stockStatus === 'outofstock';
            return '<a href="' + escHtml(p.editUrl || '#') + '" class="lx-sd-row-item">' +
                '<div class="lx-sd-row-left"><div class="lx-sd-row-main">' +
                '<div class="lx-sd-row-title">' + escHtml(p.name) + '</div>' +
                '<div class="lx-sd-row-sub">' + (p.sku ? ('SKU: ' + escHtml(p.sku)) : 'Chưa có SKU') + '</div>' +
                '</div></div>' +
                '<div class="lx-sd-row-right"><span class="lx-sd-tag ' + (isOut ? 'is-red' : 'is-orange') + '">' + (isOut ? 'Hết hàng' : ('Còn ' + fmtNum(p.stockQty))) + '</span></div>' +
            '</a>';
        }).join('') + '</div>' : '<div class="lx-sd-empty">Tất cả sản phẩm đều còn tồn kho ổn định.</div>');

        // Categories (Kakaku 2-Column Tiles) & Coupons
        var cats = pk.categories || [];
        var catHtml = '<div class="lx-sd-subhead"><span>Danh mục sản phẩm</span><span>' + fmtNum(cats.length) + ' nhóm</span></div>';
        if (cats.length) {
            catHtml += '<div class="lx-sd-cat-grid">' + cats.map(function (c) {
                return '<a href="' + escHtml(c.listUrl) + '" class="lx-sd-cat-tile">' +
                    '<div class="lx-sd-cat-name">' + escHtml(c.name) + '</div>' +
                    '<div class="lx-sd-cat-meta"><span><strong>' + fmtNum(c.count) + '</strong> SP</span><span>' + fmtNum(c.views) + ' xem</span></div>' +
                '</a>';
            }).join('') + '</div>';
        } else {
            catHtml += '<div class="lx-sd-empty">Chưa có danh mục sản phẩm.</div>';
        }
        $('#lx-sd-categories-list').html(catHtml);

        var cpn = data.orders.coupons || {};
        $('#lx-sd-coupon-total').text(cpn.totalDiscountFmt ? ('Tổng giảm: ' + cpn.totalDiscountFmt) : '');
        var cpnItems = cpn.items || [];
        var cpnHtml = '<div class="lx-sd-subhead"><span>Mã giảm giá sử dụng trong kỳ</span><span>Lượt · Giảm</span></div>';
        if (cpnItems.length) {
            cpnHtml += '<div class="lx-sd-list-rows">' + cpnItems.map(function (cp) {
                return '<div class="lx-sd-row-item">' +
                    '<div class="lx-sd-row-left"><span class="lx-sd-tag is-blue">' + escHtml(cp.code) + '</span></div>' +
                    '<div class="lx-sd-row-right"><div class="lx-sd-row-num">' + escHtml(cp.discountFmt) + '</div><div class="lx-sd-row-meta">' + fmtNum(cp.uses) + ' lượt</div></div>' +
                '</div>';
            }).join('') + '</div>';
        } else {
            cpnHtml += '<div class="lx-sd-empty">Không có mã giảm giá nào được dùng trong kỳ.</div>';
        }
        $('#lx-sd-coupons-list').html(cpnHtml);

        // Payments & Gateway
        $('#lx-sd-paid-summary').text('Đã TT: ' + fmtNum(ok.paidCount) + '/' + fmtNum(ok.totalOrders) + ' (' + ok.paidRate + '%)');
        var payPalette = ['is-green', 'is-blue', 'is-orange', 'is-cyan', ''];
        var payItems = (data.orders.payments || []).map(function (pm, i) {
            return {
                cls: payPalette[i % payPalette.length],
                label: pm.label,
                percent: pm.percent,
                valText: fmtNum(pm.orders) + ' đơn · ' + pm.revenueFmt
            };
        });
        $('#lx-sd-payments-bar').html(renderStackedBar(payItems));
        $('#lx-sd-payments-list').html('<div class="lx-sd-subhead"><span>Phương thức thanh toán</span><span>Đơn · Doanh thu</span></div>' + renderBarList(payItems));

        var gwHtml = '<div class="lx-sd-subhead"><span>Giao dịch Payment Gateway</span><span>' + (gw.enabled ? (fmtNum(gw.total) + ' GD · Thu: ' + escHtml(gw.paidAmountFmt)) : 'Chưa kích hoạt') + '</span></div>';
        if (gw.enabled && gw.byStatus && gw.byStatus.length) {
            gwHtml += '<div class="lx-sd-gw-grid">' + gw.byStatus.map(function (gs) {
                return '<span class="lx-sd-gw-chip"><span class="lx-sd-gw-dot" style="background:' + escHtml(gs.color) + ';"></span><strong>' + escHtml(gs.label) + ':</strong> ' + fmtNum(gs.count) + ' (' + escHtml(gs.amountFmt) + ')</span>';
            }).join('') + '</div>';
        } else {
            gwHtml += '<div class="lx-sd-empty" style="padding:10px;">Chưa phát sinh giao dịch cổng thanh toán online trong kỳ.</div>';
        }
        $('#lx-sd-gateway-summary').html(gwHtml);

        // Band 4: Top Customers + Recent Orders (jp-info-table) + Ecosystem (Portal Grid)
        $('#lx-sd-cust-segments').html(
            '<div class="lx-sd-seg-box is-vip"><strong>' + fmtNum(ck.vipCount) + '</strong><span>VIP</span></div>' +
            '<div class="lx-sd-seg-box is-repeat"><strong>' + fmtNum(ck.repeatCount) + '</strong><span>Quay lại</span></div>' +
            '<div class="lx-sd-seg-box is-once"><strong>' + fmtNum(ck.oneTimeCount) + '</strong><span>1 đơn</span></div>' +
            '<div class="lx-sd-seg-box"><strong>' + fmtNum(ck.noOrdersCount) + '</strong><span>Chưa mua</span></div>'
        );

        var renderCustList = function (list) {
            if (!list || !list.length) {
                return '<div class="lx-sd-empty">' + escHtml(cfg.i18n.noData) + '</div>';
            }
            return '<div class="lx-sd-list-rows">' + list.map(function (c, i) {
                return '<a href="' + escHtml(c.url || '#') + '" class="lx-sd-row-item">' +
                    '<div class="lx-sd-row-left"><span class="lx-sd-rank' + rankCls(i) + '">' + (i + 1) + '</span>' +
                    '<div class="lx-sd-row-main"><div class="lx-sd-row-title">' + escHtml(c.name) + '</div>' +
                    '<div class="lx-sd-row-sub">' + escHtml(c.phone || c.email || 'Khách vãng lai') + '</div></div></div>' +
                    '<div class="lx-sd-row-right"><div class="lx-sd-row-num">' + escHtml(c.spentFmt) + '</div><div class="lx-sd-row-meta">' + fmtNum(c.orders) + ' đơn</div></div>' +
                '</a>';
            }).join('') + '</div>';
        };
        $('#lx-sd-cust-period').html(renderCustList(ck.topPeriod || []));
        $('#lx-sd-cust-lifetime').html(renderCustList(ck.topLifetime || []));

        var rec = data.orders.recentOrders || [];
        $('#lx-sd-recent-orders').html(rec.length
            ? '<table class="lx-sd-orders-table"><thead><tr><th>Đơn hàng &amp; Khách</th><th>Trạng thái</th><th>Tổng tiền</th></tr></thead><tbody>' + rec.map(function (o) {
                var stCls = (o.status === 'completed' || o.status === 'grab-delivered') ? 'is-green' : ((o.status === 'cancelled' || o.status === 'failed' || o.status === 'grab-failed') ? 'is-red' : ((o.status === 'on-hold' || o.status === 'pending') ? 'is-orange' : 'is-blue'));
                return '<tr>' +
                    '<td><a href="' + escHtml(o.editUrl || '#') + '" class="lx-sd-ord-link">#' + escHtml(o.id) + ' · ' + escHtml(o.buyer) + '</a>' +
                    '<div class="lx-sd-ord-sub">' + escHtml(o.date) + ' · ' + escHtml(o.payment) + '</div></td>' +
                    '<td><span class="lx-sd-tag ' + stCls + '">' + escHtml(o.statusLabel) + '</span></td>' +
                    '<td><div class="lx-sd-row-num">' + escHtml(o.totalFmt) + '</div></td>' +
                '</tr>';
            }).join('') + '</tbody></table>'
            : '<div class="lx-sd-empty">' + escHtml(cfg.i18n.noData) + '</div>'
        );

        // Ecosystem Summary (Yahoo-style Color-Coded Portal Cards)
        var ecoCards = [];
        if (eco.staff && eco.staff.enabled) {
            var topStfTxt = (eco.staff.topStaff && eco.staff.topStaff.length)
                ? eco.staff.topStaff.map(function (s) { return escHtml(s.name) + ' (' + fmtNum(s.count) + ')'; }).join(', ')
                : 'Chưa có lượt chăm sóc';
            ecoCards.push(
                '<div class="lx-sd-eco-card is-eco-blue">' +
                    '<div class="lx-sd-eco-head"><span class="lx-sd-eco-title"><span class="dashicons dashicons-businessperson"></span>Nhân viên</span><span class="lx-sd-eco-val">' + fmtNum(eco.staff.accepting) + '/' + fmtNum(eco.staff.total) + ' nhận đơn</span></div>' +
                    '<div class="lx-sd-eco-meta">Xử lý kỳ: <strong>' + fmtNum(eco.staff.careLogs) + ' lượt</strong><br>Top: ' + topStfTxt + '</div>' +
                '</div>'
            );
        }
        if (eco.wallet && eco.wallet.enabled) {
            ecoCards.push(
                '<div class="lx-sd-eco-card is-eco-green">' +
                    '<div class="lx-sd-eco-head"><span class="lx-sd-eco-title"><span class="dashicons dashicons-money-alt"></span>Ví điện tử</span><span class="lx-sd-eco-val">' + escHtml(eco.wallet.totalBalanceFmt) + '</span></div>' +
                    '<div class="lx-sd-eco-meta">Nạp: <strong>' + escHtml(eco.wallet.depositFmt) + '</strong><br>Chi: <strong>' + escHtml(eco.wallet.spentFmt) + '</strong> · Duyệt: <strong>' + fmtNum(eco.wallet.pendingRequests) + '</strong></div>' +
                '</div>'
            );
        }
        if (eco.affiliate && eco.affiliate.enabled) {
            ecoCards.push(
                '<div class="lx-sd-eco-card is-eco-amber">' +
                    '<div class="lx-sd-eco-head"><span class="lx-sd-eco-title"><span class="dashicons dashicons-share"></span>Affiliate</span><span class="lx-sd-eco-val">' + fmtNum(eco.affiliate.partners) + ' CTV</span></div>' +
                    '<div class="lx-sd-eco-meta">Click: <strong>' + fmtNum(eco.affiliate.clicks) + '</strong> · Đơn GT: <strong>' + fmtNum(eco.affiliate.referredOrders) + '</strong><br>Khả dụng: <strong>' + escHtml(eco.affiliate.balanceFmt) + '</strong></div>' +
                '</div>'
            );
        }
        if (eco.tickets && eco.tickets.enabled) {
            ecoCards.push(
                '<div class="lx-sd-eco-card is-eco-red">' +
                    '<div class="lx-sd-eco-head"><span class="lx-sd-eco-title"><span class="dashicons dashicons-sos"></span>Ticket</span><span class="lx-sd-eco-val">' + fmtNum(eco.tickets.open) + ' mở</span></div>' +
                    '<div class="lx-sd-eco-meta">Tổng: <strong>' + fmtNum(eco.tickets.total) + '</strong> · Đóng: <strong>' + fmtNum(eco.tickets.closed) + '</strong><br>Chưa đọc: <strong>' + fmtNum(eco.tickets.unreadAdmin) + '</strong></div>' +
                '</div>'
            );
        }
        if (eco.leads && eco.leads.enabled) {
            ecoCards.push(
                '<div class="lx-sd-eco-card is-eco-cyan">' +
                    '<div class="lx-sd-eco-head"><span class="lx-sd-eco-title"><span class="dashicons dashicons-email-alt"></span>Lead Inbox</span><span class="lx-sd-eco-val">' + fmtNum(eco.leads.total) + '</span></div>' +
                    '<div class="lx-sd-eco-meta">Liên hệ chưa đọc:<br><strong>' + fmtNum(eco.leads.unread) + ' form</strong></div>' +
                '</div>'
            );
        }
        if (eco.flashSale && eco.flashSale.enabled) {
            ecoCards.push(
                '<div class="lx-sd-eco-card is-eco-amber">' +
                    '<div class="lx-sd-eco-head"><span class="lx-sd-eco-title"><span class="dashicons dashicons-megaphone"></span>Flash Sale</span><span class="lx-sd-eco-val">' + (eco.flashSale.running ? 'Đang chạy' : 'Chờ') + '</span></div>' +
                    '<div class="lx-sd-eco-meta">Sản phẩm khung giờ:<br><strong>' + fmtNum(eco.flashSale.itemCount) + ' SP</strong></div>' +
                '</div>'
            );
        }

        $('#lx-sd-ecosystem').html(ecoCards.length ? '<div class="lx-sd-eco-grid">' + ecoCards.join('') + '</div>' : '<div class="lx-sd-empty">Không có module mở rộng nào đang bật.</div>');
        updateExportHref();
    }

    function fetchDashboard(period, dateFrom, dateTo, showSuccessToast) {
        state.period = period || '30days';
        state.dateFrom = dateFrom || '';
        state.dateTo = dateTo || '';

        $('#lx-sd-body').addClass('is-loading');
        $('#lx-sd-refresh').addClass('is-spinning');

        $.post(cfg.ajaxUrl, {
            action: 'lx_store_dashboard_data',
            security: cfg.nonce,
            period: state.period,
            date_from: state.dateFrom,
            date_to: state.dateTo
        }).done(function (res) {
            if (res && res.success && res.data) {
                renderDashboard(res.data);
                if (showSuccessToast) {
                    showToast(cfg.i18n.refreshed, 'success');
                }
            } else {
                showToast((res && res.data && res.data.message) || cfg.i18n.errorGeneric, 'error');
            }
        }).fail(function () {
            showToast(cfg.i18n.errorGeneric, 'error');
        }).always(function () {
            $('#lx-sd-body').removeClass('is-loading');
            $('#lx-sd-refresh').removeClass('is-spinning');
        });
    }

    $(document).ready(function () {
        var $app = $('#lx-store-dashboard-app');
        if (!$app.length) {
            return;
        }

        try {
            var raw = $app.attr('data-initial');
            if (raw) {
                renderDashboard(JSON.parse(raw));
            }
        } catch (err) {
            fetchDashboard('30days');
        }

        $(document).on('click', '.lx-sd-period-btn', function () {
            var period = $(this).data('period');
            $('.lx-sd-period-btn').removeClass('is-active');
            $(this).addClass('is-active');
            if (period === 'custom') {
                $('#lx-sd-custom-range').css('display', 'inline-flex');
                return;
            }
            $('#lx-sd-custom-range').hide();
            fetchDashboard(period);
        });

        $('#lx-sd-apply-custom').on('click', function () {
            var from = $('#lx-sd-date-from').val();
            var to = $('#lx-sd-date-to').val();
            if (!from || !to) {
                showToast(cfg.i18n.selectDates, 'error');
                return;
            }
            fetchDashboard('custom', from, to);
        });

        $('#lx-sd-refresh').on('click', function () {
            fetchDashboard(state.period, state.dateFrom, state.dateTo, true);
        });

        $('#lx-sd-print').on('click', function () {
            window.print();
        });

        // Chart metric switcher
        $(document).on('click', '[data-chart-metric]', function () {
            $('[data-chart-metric]').removeClass('is-active');
            $(this).addClass('is-active');
            state.chartMetric = $(this).data('chart-metric');
            if (state.data && state.data.orders) {
                renderSvgChart(state.data.orders.chart || []);
            }
        });

        // Panel inner tab switchers
        function bindTabGroup(attrName, paneAttr) {
            $(document).on('click', '[' + attrName + ']', function () {
                var val = $(this).attr(attrName);
                var $panel = $(this).closest('.lx-sd-panel');
                $panel.find('[' + attrName + ']').removeClass('is-active');
                $(this).addClass('is-active');
                $panel.find('[' + paneAttr + ']').removeClass('is-active');
                $panel.find('[' + paneAttr + '="' + val + '"]').addClass('is-active');
            });
        }
        bindTabGroup('data-ord-tab', 'data-ord-pane');
        bindTabGroup('data-prod-tab', 'data-prod-pane');
        bindTabGroup('data-cust-tab', 'data-cust-pane');

        // Chart hover tooltip
        $(document).on('mouseenter', '.lx-sd-chart-hit', function () {
            var $hit = $(this);
            var $box = $('#lx-sd-svg-chart');
            var $tip = $box.find('.lx-sd-chart-tooltip');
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
            var top = Math.max(4, py - tipH - 12);
            $tip.css({ left: left + 'px', top: top + 'px' });
        }).on('mouseleave', '.lx-sd-chart-hit', function () {
            $('#lx-sd-svg-chart .lx-sd-chart-tooltip').hide();
        });

        // Debounced SVG redraw on resize
        var resizeTimer = null;
        $(window).on('resize', function () {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function () {
                if (state.data && state.data.orders) {
                    renderSvgChart(state.data.orders.chart || []);
                }
            }, 150);
        });
    });
})(jQuery);
