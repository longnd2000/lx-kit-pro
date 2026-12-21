<?php
/**
 * Module: WooCommerce Product Views Stats & Classic Admin Column
 *
 * Dùng lại meta key lượt xem sản phẩm có sẵn (`lx_product_views` từ hooks-single-product.php),
 * cung cấp dữ liệu thống kê tổng lượt xem / hôm nay / 7 ngày / so sánh tháng này với tháng trước
 * cho Modern Product Dashboard và bảng WP Cổ điển (edit.php?post_type=product&lx_classic=1).
 *
 * @package LXLanding
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('LX_PRODUCT_VIEWS_META_KEY')) {
    define('LX_PRODUCT_VIEWS_META_KEY', 'lx_product_views');
}

if (!defined('LX_PRODUCT_VIEWS_DAILY_OPTION')) {
    define('LX_PRODUCT_VIEWS_DAILY_OPTION', 'lx_product_views_daily');
}

if (!defined('LX_PRODUCT_VIEWS_MONTHLY_OPTION')) {
    define('LX_PRODUCT_VIEWS_MONTHLY_OPTION', 'lx_product_views_monthly');
}

/**
 * Lấy số lượt xem của một sản phẩm (từ meta `lx_product_views` có sẵn).
 *
 * @param int $product_id ID sản phẩm (0 = sản phẩm hiện tại).
 * @return int
 */
function lx_get_product_views($product_id = 0)
{
    $product_id = (int) $product_id;
    if ($product_id <= 0) {
        $product_id = (int) get_the_ID();
    }
    if ($product_id <= 0) {
        return 0;
    }

    $views = get_post_meta($product_id, LX_PRODUCT_VIEWS_META_KEY, true);
    return max(0, (int) $views);
}

/**
 * Định dạng số lượt xem sản phẩm theo chuẩn tiếng Việt.
 *
 * @param int $views Số lượt xem.
 * @return string
 */
function lx_format_product_views($views)
{
    return number_format(max(0, (int) $views), 0, ',', '.');
}

/**
 * Ghi nhận +1 lượt xem vào bộ đếm theo ngày (65 ngày) & tháng (24 tháng)
 * khi tracker `lx_track_product_views()` tăng `lx_product_views`.
 *
 * @param int $delta Số lượt tăng thêm (mặc định 1).
 */
function lx_record_product_views_period_stats($delta = 1)
{
    $delta = max(1, (int) $delta);

    // Bộ đếm theo ngày (65 ngày gần nhất)
    $today = current_time('Y-m-d');
    $daily = get_option(LX_PRODUCT_VIEWS_DAILY_OPTION, []);
    if (!is_array($daily)) {
        $daily = [];
    }
    $daily[$today] = isset($daily[$today]) ? ((int) $daily[$today] + $delta) : $delta;
    if (count($daily) > 65) {
        ksort($daily);
        $daily = array_slice($daily, -65, null, true);
    }
    update_option(LX_PRODUCT_VIEWS_DAILY_OPTION, $daily, false);

    // Bộ đếm theo tháng (24 tháng gần nhất) để so sánh với tháng trước
    $this_month = current_time('Y-m');
    $monthly    = get_option(LX_PRODUCT_VIEWS_MONTHLY_OPTION, []);
    if (!is_array($monthly)) {
        $monthly = [];
    }
    $monthly[$this_month] = isset($monthly[$this_month]) ? ((int) $monthly[$this_month] + $delta) : $delta;
    if (count($monthly) > 24) {
        ksort($monthly);
        $monthly = array_slice($monthly, -24, null, true);
    }
    update_option(LX_PRODUCT_VIEWS_MONTHLY_OPTION, $monthly, false);
}

/**
 * Lấy dữ liệu thống kê nhanh lượt xem sản phẩm (dùng chung cho Modern Dashboard & WP Classic).
 *
 * @return array
 */
function lx_get_product_views_stats()
{
    global $wpdb;

    $summary_sql = $wpdb->prepare(
        "SELECT
            COUNT(p.ID) AS total_products,
            COALESCE(SUM(CAST(pm.meta_value AS UNSIGNED)), 0) AS total_views,
            COALESCE(SUM(CASE WHEN CAST(pm.meta_value AS UNSIGNED) > 0 THEN 1 ELSE 0 END), 0) AS viewed_products
         FROM {$wpdb->posts} p
         LEFT JOIN {$wpdb->postmeta} pm ON (p.ID = pm.post_id AND pm.meta_key = %s)
         WHERE p.post_type = 'product'
           AND p.post_status IN ('publish', 'draft', 'pending', 'private', 'future')",
        LX_PRODUCT_VIEWS_META_KEY
    );
    $summary = $wpdb->get_row($summary_sql);

    $total_products  = $summary ? (int) $summary->total_products : 0;
    $total_views     = $summary ? (int) $summary->total_views : 0;
    $viewed_products = $summary ? (int) $summary->viewed_products : 0;
    $avg_views       = $total_products > 0 ? round($total_views / $total_products, 1) : 0;

    $top_sql = $wpdb->prepare(
        "SELECT p.ID, p.post_title, CAST(pm.meta_value AS UNSIGNED) AS views
         FROM {$wpdb->posts} p
         INNER JOIN {$wpdb->postmeta} pm ON (p.ID = pm.post_id AND pm.meta_key = %s)
         WHERE p.post_type = 'product'
           AND p.post_status IN ('publish', 'draft', 'pending', 'private', 'future')
           AND CAST(pm.meta_value AS UNSIGNED) > 0
         ORDER BY views DESC, p.post_date DESC
         LIMIT 1",
        LX_PRODUCT_VIEWS_META_KEY
    );
    $top_row = $wpdb->get_row($top_sql);

    $top_product = null;
    if ($top_row && !empty($top_row->ID)) {
        $top_product = [
            'id'       => (int) $top_row->ID,
            'title'    => html_entity_decode((string) $top_row->post_title, ENT_QUOTES, 'UTF-8'),
            'views'    => (int) $top_row->views,
            'edit_url' => (string) get_edit_post_link((int) $top_row->ID, 'raw'),
            'view_url' => (string) get_permalink((int) $top_row->ID),
        ];
    }

    // Lượt xem hôm nay & 7 ngày gần nhất
    $daily = get_option(LX_PRODUCT_VIEWS_DAILY_OPTION, []);
    if (!is_array($daily)) {
        $daily = [];
    }

    $today_ts    = current_time('timestamp');
    $today_key   = date('Y-m-d', $today_ts);
    $views_today = isset($daily[$today_key]) ? max(0, (int) $daily[$today_key]) : 0;

    $views_7d = 0;
    for ($i = 0; $i < 7; $i++) {
        $day_key = date('Y-m-d', $today_ts - ($i * DAY_IN_SECONDS));
        if (isset($daily[$day_key])) {
            $views_7d += max(0, (int) $daily[$day_key]);
        }
    }

    // Lượt xem tháng này & so sánh với tháng trước
    $monthly = get_option(LX_PRODUCT_VIEWS_MONTHLY_OPTION, []);
    if (!is_array($monthly)) {
        $monthly = [];
    }

    $this_month_key = date('Y-m', $today_ts);
    $prev_month_ts  = strtotime('first day of last month', $today_ts);
    $prev_month_key = $prev_month_ts ? date('Y-m', $prev_month_ts) : date('Y-m', $today_ts - (30 * DAY_IN_SECONDS));

    $sum_daily_for_month = function ($ym_prefix) use ($daily) {
        $sum    = 0;
        $prefix = $ym_prefix . '-';
        foreach ($daily as $d_key => $d_val) {
            if (strpos((string) $d_key, $prefix) === 0) {
                $sum += max(0, (int) $d_val);
            }
        }
        return $sum;
    };

    $views_this_month = isset($monthly[$this_month_key])
        ? max(0, (int) $monthly[$this_month_key])
        : $sum_daily_for_month($this_month_key);

    $views_prev_month = isset($monthly[$prev_month_key])
        ? max(0, (int) $monthly[$prev_month_key])
        : $sum_daily_for_month($prev_month_key);

    $month_diff  = $views_this_month - $views_prev_month;
    $month_trend = 'flat';
    $month_badge = '0%';

    if ($views_prev_month > 0) {
        $pct     = round(($month_diff / $views_prev_month) * 100, 1);
        $pct_abs = abs($pct);
        $pct_fmt = ($pct_abs == (int) $pct_abs)
            ? number_format((int) $pct_abs, 0, ',', '.')
            : number_format((float) $pct_abs, 1, ',', '.');
        if ($month_diff > 0) {
            $month_trend = 'up';
            $month_badge = '▲ +' . $pct_fmt . '%';
        } elseif ($month_diff < 0) {
            $month_trend = 'down';
            $month_badge = '▼ -' . $pct_fmt . '%';
        }
    } elseif ($views_this_month > 0) {
        $month_trend = 'up';
        $month_badge = '▲ +' . lx_format_product_views($views_this_month);
    }

    return [
        'total_products'   => $total_products,
        'total_views'      => $total_views,
        'viewed_products'  => $viewed_products,
        'avg_views'        => $avg_views,
        'views_today'      => $views_today,
        'views_7d'         => $views_7d,
        'views_this_month' => $views_this_month,
        'views_prev_month' => $views_prev_month,
        'month_diff'       => $month_diff,
        'month_trend'      => $month_trend,
        'month_badge'      => $month_badge,
        'top_product'      => $top_product,
    ];
}

/**
 * Kiểm tra màn hình hiện tại có phải danh sách Sản phẩm chế độ WP Cổ điển hay không.
 *
 * @return bool
 */
function lx_is_classic_product_list_screen()
{
    if (!is_admin()) {
        return false;
    }

    global $pagenow;
    $post_type = isset($_GET['post_type']) ? sanitize_key(wp_unslash($_GET['post_type'])) : '';
    if ($pagenow !== 'edit.php' || $post_type !== 'product') {
        return false;
    }

    // Nếu Modern Product Dashboard đang bật thì chỉ render thanh classic khi người dùng bật lx_classic=1
    if (class_exists('LX_Admin_Products_Dashboard') && !(isset($_GET['lx_classic']) && $_GET['lx_classic'] === '1')) {
        return false;
    }

    return true;
}

/**
 * Thêm cột "Lượt xem" vào bảng danh sách Sản phẩm WP Cổ điển.
 *
 * @param array $columns Danh sách cột hiện có.
 * @return array
 */
function lx_add_product_views_classic_column($columns)
{
    $new_columns = [];
    $inserted    = false;

    foreach ($columns as $key => $label) {
        if ($key === 'date') {
            $new_columns['lx_product_views'] = __('Lượt xem', 'lx-landing');
            $new_columns['lx_product_sales'] = __('Lượt đã bán', 'lx-landing');
            $inserted = true;
        }
        $new_columns[$key] = $label;
    }

    if (!$inserted) {
        $new_columns['lx_product_views'] = __('Lượt xem', 'lx-landing');
        $new_columns['lx_product_sales'] = __('Lượt đã bán', 'lx-landing');
    }

    return $new_columns;
}
add_filter('manage_edit-product_columns', 'lx_add_product_views_classic_column', 20);

/**
 * Hiển thị nội dung cột "Lượt xem" trong bảng danh sách Sản phẩm WP Cổ điển.
 *
 * @param string $column_name Tên cột.
 * @param int    $post_id     ID sản phẩm.
 */
function lx_render_product_views_classic_column($column_name, $post_id)
{
    if ($column_name === 'lx_product_views') {
        $views     = lx_get_product_views($post_id);
        $formatted = lx_format_product_views($views);
        $state_cls = 'is-zero';
        if ($views >= 100) {
            $state_cls = 'is-hot';
        } elseif ($views > 0) {
            $state_cls = 'is-active';
        }

        echo '<span class="lx-views-badge ' . $state_cls . '" title="' . htmlspecialchars($formatted . ' ' . __('lượt xem', 'lx-landing'), ENT_QUOTES, 'UTF-8') . '">';
        echo '<span class="dashicons dashicons-visibility" aria-hidden="true"></span>';
        echo '<span class="lx-views-badge-num">' . htmlspecialchars($formatted, ENT_QUOTES, 'UTF-8') . '</span>';
        echo '</span>';
        return;
    }

    if ($column_name === 'lx_product_sales') {
        $sales     = max(0, (int) get_post_meta($post_id, 'total_sales', true));
        $formatted = lx_format_product_views($sales);

        echo '<span class="lx-views-badge is-sales" title="' . htmlspecialchars($formatted . ' ' . __('lượt đã bán', 'lx-landing'), ENT_QUOTES, 'UTF-8') . '">';
        echo '<span class="dashicons dashicons-cart" aria-hidden="true"></span>';
        echo '<span class="lx-views-badge-num">' . htmlspecialchars($formatted, ENT_QUOTES, 'UTF-8') . '</span>';
        echo '</span>';
    }
}
add_action('manage_product_posts_custom_column', 'lx_render_product_views_classic_column', 10, 2);

/**
 * Cho phép sắp xếp cột "Lượt xem" trên danh sách Sản phẩm WP Cổ điển.
 *
 * @param array $columns Danh sách cột có thể sắp xếp.
 * @return array
 */
function lx_register_product_views_sortable_column($columns)
{
    $columns['lx_product_views'] = 'lx_product_views';
    $columns['lx_product_sales'] = 'lx_product_sales';
    return $columns;
}
add_filter('manage_edit-product_sortable_columns', 'lx_register_product_views_sortable_column');

/**
 * Xử lý sắp xếp theo cột "Lượt xem" trên danh sách Sản phẩm WP Cổ điển bằng LEFT JOIN.
 *
 * @param array    $clauses Các mệnh đề SQL của WP_Query.
 * @param WP_Query $query   Đối tượng truy vấn hiện tại.
 * @return array
 */
function lx_sort_admin_products_by_views_clauses($clauses, $query)
{
    if (!is_admin() || !$query->is_main_query()) {
        return $clauses;
    }

    $orderby = $query->get('orderby');
    if ($query->get('post_type') !== 'product' || !in_array($orderby, ['lx_product_views', 'lx_product_sales'], true)) {
        return $clauses;
    }

    global $wpdb;
    $order    = strtoupper((string) $query->get('order')) === 'ASC' ? 'ASC' : 'DESC';
    $meta_key = ($orderby === 'lx_product_sales') ? 'total_sales' : LX_PRODUCT_VIEWS_META_KEY;

    $join_sql = $wpdb->prepare(
        " LEFT JOIN {$wpdb->postmeta} AS lx_prdv ON ({$wpdb->posts}.ID = lx_prdv.post_id AND lx_prdv.meta_key = %s) ",
        $meta_key
    );

    if (strpos($clauses['join'], 'AS lx_prdv') === false) {
        $clauses['join'] .= $join_sql;
    }

    $clauses['orderby'] = "COALESCE(CAST(lx_prdv.meta_value AS UNSIGNED), 0) {$order}, {$wpdb->posts}.post_date DESC";

    return $clauses;
}
add_filter('posts_clauses', 'lx_sort_admin_products_by_views_clauses', 20, 2);

/**
 * In CSS & thanh thống kê nhanh lượt xem sản phẩm khi đang ở chế độ bảng WP Cổ điển.
 */
function lx_render_product_views_classic_styles()
{
    if (!lx_is_classic_product_list_screen()) {
        return;
    }
    ?>
    <style id="lx-product-views-classic-css">
        .wp-list-table th.column-lx_product_views,
        .wp-list-table td.column-lx_product_views,
        .wp-list-table th.column-lx_product_sales,
        .wp-list-table td.column-lx_product_sales {
            width: 112px;
            text-align: center;
        }
        .wp-list-table th.column-lx_product_views a,
        .wp-list-table th.column-lx_product_sales a {
            justify-content: center;
        }
        .lx-views-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.4;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        .lx-views-badge .dashicons {
            font-size: 14px;
            width: 14px;
            height: 14px;
            line-height: 14px;
        }
        .lx-views-badge.is-zero { background-color: #f1f5f9; color: #64748b; }
        .lx-views-badge.is-active { background-color: #eff6ff; color: #1d4ed8; }
        .lx-views-badge.is-sales { background-color: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; }
        .lx-views-badge.is-hot { background-color: #ecfdf5; color: #047857; }
        #lx-product-views-stats-bar {
            margin: 14px 0 12px;
            padding: 16px;
            background-color: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        }
        .lx-prdv-bar-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 12px;
        }
        .lx-prdv-bar-title {
            margin: 0;
            font-size: 14px;
            font-weight: 700;
            color: #0f172a;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .lx-prdv-bar-title .dashicons {
            color: #2563eb;
            font-size: 17px;
            width: 17px;
            height: 17px;
            line-height: 17px;
        }
        .lx-prdv-action-btn {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 10px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background-color: #ffffff;
            color: #334155;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            line-height: 1.5;
        }
        .lx-prdv-action-btn.is-active {
            background-color: #1d4ed8;
            border-color: #1d4ed8;
            color: #ffffff;
        }
        .lx-prdv-action-btn .dashicons {
            font-size: 14px;
            width: 14px;
            height: 14px;
            line-height: 14px;
        }
        .lx-prdv-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 12px;
        }
        .lx-prdv-card {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 12px 14px;
            border: 1px solid #f1f5f9;
            border-radius: 8px;
            background-color: #f8fafc;
            min-width: 0;
        }
        .lx-prdv-card-icon {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .lx-prdv-card-icon .dashicons {
            font-size: 18px;
            width: 18px;
            height: 18px;
            line-height: 18px;
        }
        .lx-prdv-card-icon.is-blue { background-color: #dbeafe; color: #1d4ed8; }
        .lx-prdv-card-icon.is-emerald { background-color: #d1fae5; color: #047857; }
        .lx-prdv-card-icon.is-violet { background-color: #ede9fe; color: #6d28d9; }
        .lx-prdv-card-icon.is-indigo { background-color: #e0e7ff; color: #4338ca; }
        .lx-prdv-card-icon.is-amber { background-color: #fef3c7; color: #b45309; }
        .lx-prdv-card-body { min-width: 0; flex: 1; }
        .lx-prdv-card-label { font-size: 12px; font-weight: 600; color: #64748b; line-height: 1.3; margin-bottom: 4px; }
        .lx-prdv-card-value-row { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; }
        .lx-prdv-card-value { font-size: 20px; font-weight: 700; color: #0f172a; line-height: 1.25; font-variant-numeric: tabular-nums; }
        .lx-prdv-trend-badge { display: inline-flex; align-items: center; padding: 1px 7px; border-radius: 999px; font-size: 11px; font-weight: 700; line-height: 1.5; white-space: nowrap; }
        .lx-prdv-trend-badge.is-up { background-color: #dcfce7; color: #15803d; }
        .lx-prdv-trend-badge.is-down { background-color: #fee2e2; color: #b91c1c; }
        .lx-prdv-trend-badge.is-flat { background-color: #e2e8f0; color: #475569; }
        .lx-prdv-card-sub { margin-top: 3px; font-size: 11.5px; color: #64748b; line-height: 1.4; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .lx-prdv-top-link { display: block; font-size: 13px; font-weight: 700; color: #0f172a; text-decoration: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; line-height: 1.4; }
        .lx-prdv-top-link:hover { color: #1d4ed8; }
        @media screen and (max-width: 1280px) { .lx-prdv-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media screen and (max-width: 960px) { .lx-prdv-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media screen and (max-width: 600px) { .lx-prdv-grid { grid-template-columns: 1fr; } }
    </style>
    <?php
}
add_action('admin_head-edit.php', 'lx_render_product_views_classic_styles');

/**
 * Render thanh thống kê nhanh lượt xem sản phẩm trên chế độ bảng WP Cổ điển.
 */
function lx_render_product_views_classic_stats_bar()
{
    if (!lx_is_classic_product_list_screen() || !current_user_can('edit_products')) {
        return;
    }

    $stats           = lx_get_product_views_stats();
    $current_orderby = isset($_GET['orderby']) ? sanitize_key(wp_unslash($_GET['orderby'])) : '';
    $is_sorted_views = ($current_orderby === 'lx_product_views');

    $sort_most_url  = add_query_arg(['orderby' => 'lx_product_views', 'order' => 'desc']);
    $sort_reset_url = remove_query_arg(['orderby', 'order']);

    $avg_fmt = ($stats['avg_views'] == (int) $stats['avg_views'])
        ? number_format((int) $stats['avg_views'], 0, ',', '.')
        : number_format((float) $stats['avg_views'], 1, ',', '.');
    ?>
    <div id="lx-product-views-stats-bar" style="display:none;">
        <div class="lx-prdv-bar-head">
            <h2 class="lx-prdv-bar-title">
                <span class="dashicons dashicons-chart-bar" aria-hidden="true"></span>
                <span><?php echo htmlspecialchars(__('Thống kê nhanh lượt xem sản phẩm', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
            </h2>
            <div>
                <?php if ($is_sorted_views) : ?>
                    <a href="<?php echo htmlspecialchars($sort_reset_url, ENT_QUOTES, 'UTF-8'); ?>" class="lx-prdv-action-btn is-active">
                        <span class="dashicons dashicons-sort" aria-hidden="true"></span>
                        <span><?php echo htmlspecialchars(__('Đang xếp theo lượt xem (Bỏ lọc)', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                    </a>
                <?php else : ?>
                    <a href="<?php echo htmlspecialchars($sort_most_url, ENT_QUOTES, 'UTF-8'); ?>" class="lx-prdv-action-btn">
                        <span class="dashicons dashicons-arrow-down-alt" aria-hidden="true"></span>
                        <span><?php echo htmlspecialchars(__('Xem nhiều nhất', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <div class="lx-prdv-grid">
            <div class="lx-prdv-card">
                <div class="lx-prdv-card-icon is-blue"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></div>
                <div class="lx-prdv-card-body">
                    <div class="lx-prdv-card-label"><?php echo htmlspecialchars(__('Tổng lượt xem', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="lx-prdv-card-value"><?php echo htmlspecialchars(lx_format_product_views($stats['total_views']), ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="lx-prdv-card-sub"><?php echo htmlspecialchars(__('Trên ', 'lx-landing') . lx_format_product_views($stats['total_products']) . __(' sản phẩm', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            </div>
            <div class="lx-prdv-card">
                <div class="lx-prdv-card-icon is-emerald"><span class="dashicons dashicons-clock" aria-hidden="true"></span></div>
                <div class="lx-prdv-card-body">
                    <div class="lx-prdv-card-label"><?php echo htmlspecialchars(__('Lượt xem hôm nay', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="lx-prdv-card-value"><?php echo htmlspecialchars(lx_format_product_views($stats['views_today']), ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="lx-prdv-card-sub"><?php echo htmlspecialchars(__('7 ngày qua: ', 'lx-landing') . lx_format_product_views($stats['views_7d']) . __(' lượt', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            </div>
            <div class="lx-prdv-card">
                <div class="lx-prdv-card-icon is-violet"><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span></div>
                <div class="lx-prdv-card-body">
                    <div class="lx-prdv-card-label"><?php echo htmlspecialchars(__('Lượt xem tháng này', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="lx-prdv-card-value-row">
                        <span class="lx-prdv-card-value"><?php echo htmlspecialchars(lx_format_product_views($stats['views_this_month']), ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="lx-prdv-trend-badge is-<?php echo htmlspecialchars($stats['month_trend'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($stats['month_badge'], ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <div class="lx-prdv-card-sub"><?php echo htmlspecialchars(__('Tháng trước: ', 'lx-landing') . lx_format_product_views($stats['views_prev_month']) . __(' lượt', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            </div>
            <div class="lx-prdv-card">
                <div class="lx-prdv-card-icon is-indigo"><span class="dashicons dashicons-chart-line" aria-hidden="true"></span></div>
                <div class="lx-prdv-card-body">
                    <div class="lx-prdv-card-label"><?php echo htmlspecialchars(__('Trung bình / SP', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="lx-prdv-card-value"><?php echo htmlspecialchars($avg_fmt, ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="lx-prdv-card-sub"><?php echo htmlspecialchars(lx_format_product_views($stats['viewed_products']) . '/' . lx_format_product_views($stats['total_products']) . __(' SP đã có lượt xem', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            </div>
            <div class="lx-prdv-card">
                <div class="lx-prdv-card-icon is-amber"><span class="dashicons dashicons-awards" aria-hidden="true"></span></div>
                <div class="lx-prdv-card-body">
                    <div class="lx-prdv-card-label"><?php echo htmlspecialchars(__('Xem nhiều nhất', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php if (!empty($stats['top_product'])) :
                        $top_title = $stats['top_product']['title'] !== '' ? $stats['top_product']['title'] : __('(Không tiêu đề)', 'lx-landing');
                        $top_href  = $stats['top_product']['edit_url'] !== '' ? $stats['top_product']['edit_url'] : $stats['top_product']['view_url'];
                    ?>
                        <a href="<?php echo htmlspecialchars($top_href, ENT_QUOTES, 'UTF-8'); ?>" class="lx-prdv-top-link" title="<?php echo htmlspecialchars($top_title, ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($top_title, ENT_QUOTES, 'UTF-8'); ?>
                        </a>
                        <div class="lx-prdv-card-sub">
                            <strong><?php echo htmlspecialchars(lx_format_product_views($stats['top_product']['views']), ENT_QUOTES, 'UTF-8'); ?></strong>
                            <?php echo htmlspecialchars(' ' . __('lượt xem', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php else : ?>
                        <div class="lx-prdv-card-value">0</div>
                        <div class="lx-prdv-card-sub"><?php echo htmlspecialchars(__('Chưa có lượt xem nào', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <script id="lx-product-views-stats-mount">
    (function() {
        var bar = document.getElementById('lx-product-views-stats-bar');
        if (!bar) { return; }
        var anchor = document.querySelector('#wpbody-content .wrap > hr.wp-header-end')
            || document.querySelector('#wpbody-content .wrap > ul.subsubsub');
        if (anchor && anchor.parentNode) {
            if (anchor.tagName === 'HR') {
                anchor.parentNode.insertBefore(bar, anchor.nextSibling);
            } else {
                anchor.parentNode.insertBefore(bar, anchor);
            }
            bar.style.display = 'block';
        }
    })();
    </script>
    <?php
}
add_action('admin_footer-edit.php', 'lx_render_product_views_classic_stats_bar');
