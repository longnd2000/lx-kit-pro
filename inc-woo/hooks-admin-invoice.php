<?php
/**
 * LX Woo Admin Invoice Module
 * 
 * Injects invoice options (PDF, Print) into the WooCommerce Order admin interface
 * and handles secure template rendering for printing/saving invoices.
 * 
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check if Order Invoice Export is enabled in LX Woo Settings
 *
 * @return bool
 */
function lx_is_order_invoice_enabled() {
    $opt = get_option('options_lx_woo_enable_order_invoice', null);
    if ($opt !== null) {
        return ($opt === '1' || $opt === 1 || $opt === true);
    }
    if (function_exists('lx_kit_get_field')) {
        $val = lx_kit_get_field('lx_woo_enable_order_invoice', 'option');
        if ($val !== null && $val !== '') {
            return !empty($val);
        }
    }
    return true;
}

/**
 * Register Invoice Metabox on Order Edit Screens (CPT & HPOS)
 */
function lx_add_order_invoice_metabox() {
    if (!lx_is_order_invoice_enabled()) {
        return;
    }

    $screens = array('shop_order', 'woocommerce_page_wc-orders');
    foreach ($screens as $screen) {
        add_meta_box(
            'lx_order_invoice_box',
            __('Xuất Hóa Đơn', 'lx-landing'),
            'lx_render_order_invoice_metabox',
            $screen,
            'side',
            'high'
        );
    }
}
add_action('add_meta_boxes', 'lx_add_order_invoice_metabox');

/**
 * Render Invoice Metabox content in Admin Order detail page
 */
function lx_render_order_invoice_metabox($post_or_order) {
    // Safely retrieve the order object across legacy and HPOS environments
    if ($post_or_order instanceof WP_Post) {
        $order = wc_get_order($post_or_order->ID);
    } elseif ($post_or_order instanceof WC_Order) {
        $order = $post_or_order;
    } else {
        global $post;
        $order = $post ? wc_get_order($post->ID) : null;
    }

    if (!$order) {
        echo '<p style="color: #ef4444; font-size: 13px;">' . esc_html__('Không tìm thấy thông tin đơn hàng.', 'lx-landing') . '</p>';
        return;
    }

    $order_id = $order->get_id();
    
    // Generate secure links using WordPress nonces for strict authorization checks
    $print_url = wp_nonce_url(
        admin_url('admin-ajax.php?action=lx_print_order&order_id=' . $order_id . '&format=print'),
        'lx_print_order_' . $order_id,
        'security'
    );
    
    ?>
    <div class="lx-invoice-actions" style="padding: 5px 0;">
        <p style="margin: 0 0 12px 0; color: #64748b; font-size: 13px; line-height: 1.4;">
            <?php esc_html_e('Hành động xuất hóa đơn cho đơn hàng này:', 'lx-landing'); ?>
        </p>
        <div style="display: flex; flex-direction: column;">
            <a href="<?php echo esc_url($print_url); ?>" target="_blank" class="button button-primary" style="display: flex; align-items: center; justify-content: center; gap: 8px; padding: 7px 14px; height: auto; font-weight: 700; background-color: #000000; border-color: #000000; color: #ffffff; border-radius: 4px; box-shadow: none;">
                <span class="dashicons dashicons-printer" style="margin: 0; font-size: 18px; width: 18px; height: 18px; color: #ffffff;"></span>
                <?php esc_html_e('In hóa đơn', 'lx-landing'); ?>
            </a>
        </div>
    </div>
    <?php
}

/**
 * Handle Secure AJAX Invoice Request
 */
function lx_ajax_print_order() {
    if (!lx_is_order_invoice_enabled()) {
        wp_die(__('Tính năng xuất hóa đơn hiện đang tắt trong cài đặt.', 'lx-landing'));
    }

    $order_id = isset($_GET['order_id']) ? intval($_GET['order_id']) : 0;
    if (!$order_id) {
        wp_die(esc_html__('Không tìm thấy mã đơn hàng.', 'lx-landing'));
    }

    // Security Nonce Verification
    if (!isset($_GET['security']) || !wp_verify_nonce($_GET['security'], 'lx_print_order_' . $order_id)) {
        wp_die(esc_html__('Yêu cầu bảo mật không hợp lệ hoặc phiên làm việc đã hết hạn.', 'lx-landing'));
    }

    // Role-based Access Control Check
    if (!current_user_can('edit_shop_orders')) {
        wp_die(esc_html__('Bạn không có quyền xem thông tin hóa đơn này.', 'lx-landing'));
    }

    $order = wc_get_order($order_id);
    if (!$order) {
        wp_die(esc_html__('Đơn hàng không tồn tại.', 'lx-landing'));
    }

    $format = isset($_GET['format']) ? sanitize_key($_GET['format']) : 'print';

    lx_render_invoice_html($order, $format);
    exit;
}
add_action('wp_ajax_lx_print_order', 'lx_ajax_print_order');

/**
 * Render Print-friendly HTML Invoice Template
 */
function lx_render_invoice_html($order, $format) {
    $order_id = $order->get_id();
    // Ưu tiên lấy dữ liệu tập trung từ Theme Settings > Thông tin Doanh nghiệp (fallback sang option Woo cũ nếu có)
    $company_info      = function_exists('lx_get_company_info') ? lx_get_company_info() : [];
    $company_logo      = !empty($company_info['logo_url']) ? $company_info['logo_url'] : (function_exists('lx_kit_get_field') ? lx_kit_get_field('lx_woo_company_logo', 'option') : '');
    $company_name      = !empty($company_info['legal_name']) ? $company_info['legal_name'] : (!empty($company_info['name']) ? $company_info['name'] : (function_exists('lx_kit_get_field') ? lx_kit_get_field('lx_woo_company_name', 'option') : ''));
    $company_address   = !empty($company_info['address']) ? $company_info['address'] : (function_exists('lx_kit_get_field') ? lx_kit_get_field('lx_woo_company_address', 'option') : '');
    $company_phone     = !empty($company_info['hotline']) ? $company_info['hotline'] : (function_exists('lx_kit_get_field') ? lx_kit_get_field('lx_woo_company_phone', 'option') : '');
    $company_tax       = !empty($company_info['tax_id']) ? $company_info['tax_id'] : (function_exists('lx_kit_get_field') ? lx_kit_get_field('lx_woo_company_tax_code', 'option') : '');
    $company_bank_num  = !empty($company_info['bank_account']) ? $company_info['bank_account'] : (function_exists('lx_kit_get_field') ? lx_kit_get_field('lx_woo_company_bank_number', 'option') : '');
    $company_bank_hold = !empty($company_info['bank_owner']) ? $company_info['bank_owner'] : (function_exists('lx_kit_get_field') ? lx_kit_get_field('lx_woo_company_bank_holder', 'option') : '');
    $company_bank_name = !empty($company_info['bank_name']) ? $company_info['bank_name'] : (function_exists('lx_kit_get_field') ? lx_kit_get_field('lx_woo_company_bank_name', 'option') : '');

    $logo_url = '';
    if (!empty($company_logo)) {
        $logo_url = $company_logo;
    } else {
        $custom_logo_id = get_theme_mod('custom_logo');
        if ($custom_logo_id) {
            $logo_img = wp_get_attachment_image_src($custom_logo_id, 'full');
            if ($logo_img) {
                $logo_url = $logo_img[0];
            }
        }
    }

    $shop_name = !empty($company_name) ? $company_name : get_bloginfo('name');

    if (!empty($company_address)) {
        $shop_address = $company_address;
    } else {
        $store_address   = get_option('woocommerce_store_address');
        $store_address_2 = get_option('woocommerce_store_address_2');
        $store_city      = get_option('woocommerce_store_city');
        $store_address_parts = array_filter(array($store_address, $store_address_2, $store_city));
        $shop_address = implode(', ', $store_address_parts);
        if (empty($shop_address)) {
            $shop_address = __('Địa chỉ cửa hàng chưa thiết lập', 'lx-landing');
        }
    }
    
    $shop_email = !empty($company_info['email']) ? $company_info['email'] : get_option('admin_email');
    
    if (!empty($company_phone)) {
        $shop_phone = $company_phone;
    } else {
        $shop_phone = get_option('woocommerce_store_phone');
        if (empty($shop_phone)) {
            $shop_phone = get_option('lx_woo_store_phone');
        }
    }
    
    // Check if red VAT invoice is requested
    $invoice_enable = lx_get_order_invoice_meta($order, 'invoice_enable');
    $is_vat = ($invoice_enable === '1');

    // Customer Billing Info
    $billing_first_name = $order->get_billing_first_name();
    $billing_last_name  = $order->get_billing_last_name();
    $billing_fullname   = trim($billing_first_name . ' ' . $billing_last_name);
    if (empty($billing_fullname)) {
        $billing_fullname = __('Khách vãng lai', 'lx-landing');
    }
    
    $billing_phone = $order->get_billing_phone();
    $billing_email = $order->get_billing_email();
    $formatted_address = $order->get_formatted_billing_address();
    // Strip HTML tags from formatted address for clean plain text or styled render
    $clean_address = wp_strip_all_tags(str_replace('<br/>', ', ', $formatted_address));
    $clean_address = str_replace(array('<br>', '<br />'), ', ', $clean_address);
    $clean_address = preg_replace('/(,\s*)+/', ', ', $clean_address);

    ?>
    <!DOCTYPE html>
    <html <?php language_attributes(); ?>>
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <?php echo '<' . 'title' . '>'; printf(esc_html__('HoaDon_%s_%s', 'lx-landing'), esc_attr($order_id), esc_attr($format)); echo '</' . 'title' . '>'; ?>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
        <style>
            :root {
                --primary: #000000;
                --primary-hover: #000000;
                --slate-50: #ffffff;
                --slate-100: #ffffff;
                --slate-200: #000000;
                --slate-300: #000000;
                --slate-400: #000000;
                --slate-600: #000000;
                --slate-800: #000000;
                --slate-950: #000000;
            }
            * {
                box-sizing: border-box;
                margin: 0;
                padding: 0;
            }
            body {
                font-family: 'Inter', sans-serif;
                color: #000000;
                background-color: #ffffff;
                line-height: 1.5;
                font-size: 14px;
                -webkit-font-smoothing: antialiased;
            }
            
            /* Floating Action Bar (Hidden in Print) */
            .control-bar {
                background: #1e293b;
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                padding: 12px 24px;
                display: flex;
                align-items: center;
                justify-content: space-between;
                z-index: 1000;
                box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
                border-bottom: 1px solid #000000;
            }
            .control-left {
                display: flex;
                align-items: center;
                gap: 16px;
            }
            .btn-back {
                color: #cbd5e1;
                text-decoration: none;
                font-size: 13px;
                display: inline-flex;
                align-items: center;
                gap: 6px;
                transition: color 0.2s;
            }
            .btn-back:hover {
                color: #ffffff;
            }
            .control-right {
                display: flex;
                align-items: center;
                gap: 12px;
            }
            .btn-action {
                padding: 8px 18px;
                border-radius: 8px;
                font-weight: 600;
                font-size: 13px;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                gap: 8px;
                text-decoration: none;
                border: 1px solid #ffffff;
                transition: all 0.2s ease;
            }
            .btn-print {
                background-color: #ffffff;
                color: #000000;
                border-color: #ffffff;
            }
            .btn-print:hover {
                background-color: #f1f5f9;
                transform: translateY(-1px);
            }
            .btn-pdf {
                background-color: transparent;
                color: #ffffff;
            }
            .btn-pdf:hover {
                background-color: rgba(255, 255, 255, 0.1);
                transform: translateY(-1px);
            }
            .tooltip {
                font-size: 12px;
                color: #cbd5e1;
                display: inline-flex;
                align-items: center;
                gap: 6px;
                background: rgba(255, 255, 255, 0.05);
                padding: 6px 12px;
                border-radius: 6px;
            }
            
            /* Invoice Paper Styling */
            .invoice-wrapper {
                max-width: 800px;
                margin: 90px auto 40px auto;
                padding: 40px;
                background: #ffffff;
                border: 1px solid #000000;
                position: relative;
            }
            
            /* Header Section */
            .invoice-header {
                display: flex;
                justify-content: space-between;
                align-items: flex-start;
                border-bottom: 2px solid #000000;
                padding-bottom: 25px;
                margin-bottom: 25px;
            }
            .shop-info {
                max-width: 55%;
            }
            .shop-logo {
                max-height: 55px;
                max-width: 180px;
                object-fit: contain;
                margin-bottom: 12px;
                display: block;
                filter: grayscale(100%);
            }
            .shop-name-txt {
                font-size: 20px;
                font-weight: 800;
                color: #000000;
                letter-spacing: -0.5px;
                margin-bottom: 6px;
            }
            .shop-detail {
                font-size: 12px;
                color: #000000;
                margin-bottom: 3px;
                line-height: 1.4;
            }
            .invoice-title-sec {
                text-align: right;
            }
            .invoice-title {
                font-size: 22px;
                font-weight: 800;
                color: #000000;
                text-transform: uppercase;
                margin-bottom: 8px;
                letter-spacing: 0.5px;
            }
            .invoice-meta {
                font-size: 13px;
                color: #000000;
                line-height: 1.5;
            }
            .invoice-meta span {
                font-weight: 700;
                color: #000000;
            }
            
            /* Info Section Columns */
            .info-grid {
                display: grid;
                grid-template-columns: 1fr;
                gap: 20px;
                margin-bottom: 25px;
            }
            .info-card {
                background: #ffffff;
                border: 1px solid #000000;
                border-radius: 0;
                padding: 15px 20px;
            }
            .info-card-vat {
                background: #ffffff;
                border: 1px solid #000000;
            }
            .card-title {
                font-size: 13px;
                font-weight: 800;
                text-transform: uppercase;
                color: #000000;
                margin-bottom: 10px;
                border-bottom: 1px solid #000000;
                padding-bottom: 6px;
                letter-spacing: 0.5px;
            }
            .info-card-vat .card-title {
                color: #000000;
                border-bottom-color: #000000;
            }
            .card-item {
                font-size: 13px;
                margin-bottom: 6px;
                color: #000000;
            }
            .card-item:last-child {
                margin-bottom: 0;
            }
            .card-item strong {
                color: #000000;
                font-weight: 600;
                display: inline-block;
                width: 125px;
            }
            .info-card-vat .card-item strong {
                color: #000000;
            }
            
            /* Items Table */
            .items-table {
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 25px;
            }
            .items-table th {
                background: #ffffff;
                color: #000000;
                font-size: 12px;
                font-weight: 700;
                text-transform: uppercase;
                padding: 10px 12px;
                text-align: left;
                letter-spacing: 0.5px;
                border-top: 1px solid #000000;
                border-bottom: 2px solid #000000;
            }
            .items-table td {
                padding: 12px;
                border-bottom: 1px solid #000000;
                font-size: 13px;
                color: #000000;
                vertical-align: top;
            }
            .items-table tr:last-child td {
                border-bottom: 2px solid #000000;
            }
            .items-table td.col-center {
                text-align: center;
            }
            .items-table td.col-right {
                text-align: right;
            }
            .item-meta {
                font-size: 11px;
                color: #000000;
                margin-top: 4px;
            }
            
            /* Summary Grid */
            .summary-section {
                display: flex;
                justify-content: flex-end;
                margin-bottom: 30px;
            }
            .summary-table {
                width: 320px;
                border-collapse: collapse;
            }
            .summary-table td {
                padding: 6px 12px;
                font-size: 13px;
                color: #000000;
            }
            .summary-table td.val {
                text-align: right;
                font-weight: 600;
                color: #000000;
            }
            .summary-table tr.total-row td {
                padding-top: 12px;
                border-top: 2px solid #000000;
                font-size: 15px;
                font-weight: 800;
                color: #000000;
            }
            .summary-table tr.total-row td.val {
                color: #000000;
                font-size: 17px;
            }
            
            /* Customer Note */
            .customer-note {
                background: #ffffff;
                border: 1px solid #000000;
                border-left-width: 4px;
                padding: 12px 18px;
                border-radius: 0;
                font-size: 13px;
                margin-bottom: 30px;
                font-style: italic;
                color: #000000;
            }
            
            /* Signatures */
            .signatures-section {
                display: flex;
                justify-content: space-between;
                margin-top: 40px;
                padding: 0 40px;
            }
            .signature-col {
                text-align: center;
                width: 200px;
            }
            .signature-title {
                font-size: 14px;
                font-weight: 700;
                color: #000000;
                margin-bottom: 6px;
            }
            .signature-sub {
                font-size: 12px;
                color: #000000;
                margin-bottom: 50px;
                font-style: italic;
            }
            .signature-line {
                border-top: 1px dashed #000000;
                width: 100%;
                margin: 0 auto;
            }
            
            /* Print Specific Styles */
            @media print {
                body {
                    background: #ffffff;
                    color: #000000;
                    font-size: 11pt;
                }
                .control-bar {
                    display: none !important;
                }
                @page {
                    size: A4 portrait;
                    margin: 12mm 15mm;
                }
                body {
                    background: #ffffff;
                    color: #000000;
                    font-size: 10pt;
                    line-height: 1.4;
                }
                .invoice-wrapper {
                    margin: 0 !important;
                    padding: 0 !important;
                    box-shadow: none !important;
                    border: none !important;
                    border-radius: 0 !important;
                    max-width: 100% !important;
                    width: 100% !important;
                }
                .invoice-header {
                    padding-bottom: 15px !important;
                    margin-bottom: 15px !important;
                    border-bottom-width: 1.5px !important;
                }
                .shop-name-txt {
                    font-size: 16pt !important;
                }
                .invoice-title {
                    font-size: 18pt !important;
                }
                .info-grid {
                    gap: 12px !important;
                    margin-bottom: 15px !important;
                }
                .info-card, .info-card-vat {
                    border: 1px solid #000000 !important;
                    background: #ffffff !important;
                    padding: 10px 15px !important;
                }
                .card-title {
                    margin-bottom: 6px !important;
                    padding-bottom: 4px !important;
                }
                .card-item {
                    margin-bottom: 4px !important;
                }
                .items-table {
                    margin-bottom: 15px !important;
                }
                .items-table th {
                    background: #ffffff !important;
                    color: #000000 !important;
                    border-top: 1px solid #000000 !important;
                    border-bottom: 2px solid #000000 !important;
                    padding: 8px 10px !important;
                    font-size: 10pt !important;
                    -webkit-print-color-adjust: exact;
                    print-color-adjust: exact;
                }
                .items-table td {
                    padding: 8px 10px !important;
                    font-size: 10pt !important;
                    border-bottom: 1px solid #000000 !important;
                }
                .items-table tr:last-child td {
                    border-bottom: 2px solid #000000 !important;
                }
                .summary-section {
                    margin-bottom: 15px !important;
                }
                .summary-table td {
                    padding: 4px 8px !important;
                    font-size: 10pt !important;
                }
                .summary-table tr.total-row td {
                    padding-top: 8px !important;
                }
                .summary-table tr.total-row td.val {
                    color: #000000 !important;
                    font-size: 12pt !important;
                }
                .customer-note {
                    padding: 8px 12px !important;
                    margin-bottom: 15px !important;
                    font-size: 10pt !important;
                }
                .signatures-section {
                    margin-top: 25px !important;
                    padding: 0 20px !important;
                    page-break-inside: avoid;
                }
                .signature-sub {
                    margin-bottom: 40px !important;
                }
            }
        </style>
    </head>
    <body>

        <!-- Control Header (Hidden on print) -->
        <div class="control-bar no-print">
            <div class="control-left">
                <a href="<?php echo esc_url(admin_url(sprintf('post.php?post=%d&action=edit', $order_id))); ?>" class="btn-back">
                    <span class="dashicons dashicons-arrow-left-alt" style="margin:0; font-size: 16px; width:16px; height:16px; vertical-align:middle;"></span>
                    <?php esc_html_e('Quay lại Đơn Hàng', 'lx-landing'); ?>
                </a>
            </div>
            
            <div class="control-right">
                <button type="button" onclick="window.print();" class="btn-action btn-print">
                    <span class="dashicons dashicons-printer" style="margin: 0; font-size:16px; width:16px; height:16px;"></span>
                    <?php esc_html_e('In Hóa Đơn', 'lx-landing'); ?>
                </button>
            </div>
        </div>

        <!-- Invoice Paper Content -->
        <div class="invoice-wrapper">
            
            <!-- Logo & Business Header -->
            <div class="invoice-header">
                <div class="shop-info">
                    <?php if (!empty($logo_url)) : ?>
                        <img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr($shop_name); ?>" class="shop-logo">
                    <?php else : ?>
                        <div class="shop-name-txt"><?php echo esc_html($shop_name); ?></div>
                    <?php endif; ?>
                    <div class="shop-detail"><strong><?php esc_html_e('Địa chỉ:', 'lx-landing'); ?></strong> <?php echo esc_html($shop_address); ?></div>
                    <div class="shop-detail"><strong><?php esc_html_e('Email:', 'lx-landing'); ?></strong> <?php echo esc_html($shop_email); ?></div>
                    <?php if (!empty($shop_phone)) : ?>
                        <div class="shop-detail"><strong><?php esc_html_e('Hotline:', 'lx-landing'); ?></strong> <?php echo esc_html($shop_phone); ?></div>
                    <?php endif; ?>
                    <?php if (!empty($company_tax)) : ?>
                        <div class="shop-detail"><strong><?php esc_html_e('MST:', 'lx-landing'); ?></strong> <?php echo esc_html($company_tax); ?></div>
                    <?php endif; ?>
                    <?php if (!empty($company_bank_num)) : ?>
                        <div class="shop-detail"><strong><?php esc_html_e('Số tài khoản:', 'lx-landing'); ?></strong> <?php echo esc_html($company_bank_num); ?></div>
                    <?php endif; ?>
                    <?php if (!empty($company_bank_hold)) : ?>
                        <div class="shop-detail"><strong><?php esc_html_e('Chủ tài khoản:', 'lx-landing'); ?></strong> <?php echo esc_html($company_bank_hold); ?></div>
                    <?php endif; ?>
                    <?php if (!empty($company_bank_name)) : ?>
                        <div class="shop-detail"><strong><?php esc_html_e('Ngân hàng:', 'lx-landing'); ?></strong> <?php echo esc_html($company_bank_name); ?></div>
                    <?php endif; ?>
                </div>
                
                <div class="invoice-title-sec">
                    <h1 class="invoice-title">
                        <?php 
                        if ($is_vat) {
                            esc_html_e('Hóa Đơn Giá Trị Gia Tăng', 'lx-landing');
                        } else {
                            esc_html_e('Hóa Đơn Bán Lẻ', 'lx-landing');
                        }
                        ?>
                    </h1>
                    <div class="invoice-meta">
                        <div><?php esc_html_e('Mã hóa đơn:', 'lx-landing'); ?> <span>#<?php echo esc_html($order_id); ?></span></div>
                        <div><?php esc_html_e('Ngày xuất:', 'lx-landing'); ?> <span><?php echo esc_html(date_i18n('d/m/Y H:i:s', strtotime($order->get_date_created()))); ?></span></div>
                        <div><?php esc_html_e('Hình thức TT:', 'lx-landing'); ?> <span><?php echo esc_html($order->get_payment_method_title()); ?></span></div>
                    </div>
                </div>
            </div>

            <!-- Customer / Company Information Card -->
            <div class="info-grid">
                <?php if ($is_vat) : ?>
                    <!-- Red VAT Invoice Info -->
                    <div class="info-card info-card-vat">
                        <h2 class="card-title"><?php esc_html_e('Đơn Vị Nhận Hóa Đơn (VAT)', 'lx-landing'); ?></h2>
                        <div class="card-item"><strong><?php esc_html_e('Tên công ty:', 'lx-landing'); ?></strong> <?php echo esc_html(lx_get_order_invoice_meta($order, 'company_name')); ?></div>
                        <div class="card-item"><strong><?php esc_html_e('Mã số thuế:', 'lx-landing'); ?></strong> <?php echo esc_html(lx_get_order_invoice_meta($order, 'tax_code')); ?></div>
                        <div class="card-item"><strong><?php esc_html_e('Địa chỉ:', 'lx-landing'); ?></strong> <?php echo esc_html(lx_get_order_invoice_meta($order, 'company_address')); ?></div>
                        <div class="card-item"><strong><?php esc_html_e('Email HĐ:', 'lx-landing'); ?></strong> <?php echo esc_html(lx_get_order_invoice_meta($order, 'company_email')); ?></div>
                        <div class="card-item"><strong><?php esc_html_e('Số điện thoại:', 'lx-landing'); ?></strong> <?php echo esc_html(lx_get_order_invoice_meta($order, 'company_phone')); ?></div>
                        
                        <!-- Reference billing contact -->
                        <div style="margin-top: 10px; padding-top: 8px; border-top: 1px dashed #000000; font-size: 11px; color: #000000;">
                            <strong><?php esc_html_e('Người liên hệ nhận hàng:', 'lx-landing'); ?></strong> <?php echo esc_html($billing_fullname); ?> (<?php echo esc_html($billing_phone); ?>)
                        </div>
                    </div>
                <?php else : ?>
                    <!-- Retail Invoice Info -->
                    <div class="info-card">
                        <h2 class="card-title"><?php esc_html_e('Thông Tin Khách Hàng', 'lx-landing'); ?></h2>
                        <div class="card-item"><strong><?php esc_html_e('Họ và tên:', 'lx-landing'); ?></strong> <?php echo esc_html($billing_fullname); ?></div>
                        <div class="card-item"><strong><?php esc_html_e('Số điện thoại:', 'lx-landing'); ?></strong> <?php echo esc_html($billing_phone); ?></div>
                        <div class="card-item"><strong><?php esc_html_e('Địa chỉ:', 'lx-landing'); ?></strong> <?php echo esc_html($clean_address); ?></div>
                        <div class="card-item"><strong><?php esc_html_e('Email:', 'lx-landing'); ?></strong> <?php echo esc_html($billing_email); ?></div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Invoice Items Table -->
            <table class="items-table">
                <thead>
                    <tr>
                        <th style="width: 8%; text-align: center;"><?php esc_html_e('STT', 'lx-landing'); ?></th>
                        <th style="width: 52%;"><?php esc_html_e('Tên sản phẩm', 'lx-landing'); ?></th>
                        <th style="width: 10%; text-align: center;"><?php esc_html_e('SL', 'lx-landing'); ?></th>
                        <th style="width: 15%; text-align: right;"><?php esc_html_e('Đơn giá', 'lx-landing'); ?></th>
                        <th style="width: 15%; text-align: right;"><?php esc_html_e('Thành tiền', 'lx-landing'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $items = $order->get_items();
                    $stt = 1;
                    foreach ($items as $item_id => $item) {
                        $product = $item->get_product();
                        $product_name = $item->get_name();
                        $quantity = $item->get_quantity();
                        $subtotal = $item->get_subtotal();
                        $total = $item->get_total();
                        $price = $quantity > 0 ? ($subtotal / $quantity) : 0;

                        // Check structured Global Services data for invoice reconciliation
                        $services_data   = $item->get_meta('_lx_services_data', true);
                        $base_unit_price = $item->get_meta('_lx_base_unit_price', true);
                        $has_services_breakdown = (!empty($services_data) && is_array($services_data));

                        $services_display = '';
                        if ($has_services_breakdown) {
                            $srv_lines = array();
                            if ($base_unit_price !== '' && is_numeric($base_unit_price)) {
                                $srv_lines[] = '<div>' . htmlspecialchars(__('Giá gốc sản phẩm:', 'lx-landing'), ENT_QUOTES, 'UTF-8') . ' ' . wc_price((float) $base_unit_price, array('currency' => $order->get_currency())) . '</div>';
                            }
                            foreach ($services_data as $srv) {
                                $grp_t = isset($srv['group_title']) ? (string) $srv['group_title'] : '';
                                $itm_n = isset($srv['item_name']) ? (string) $srv['item_name'] : '';
                                $itm_p = isset($srv['item_price']) ? (float) $srv['item_price'] : 0.0;
                                $srv_label = $grp_t !== '' ? ($grp_t . ' — ' . $itm_n) : $itm_n;
                                $srv_price_html = $itm_p > 0
                                    ? ('+' . wc_price($itm_p, array('currency' => $order->get_currency())))
                                    : htmlspecialchars(__('Miễn phí', 'lx-landing'), ENT_QUOTES, 'UTF-8');
                                $srv_lines[] = '<div>+ ' . htmlspecialchars($srv_label, ENT_QUOTES, 'UTF-8') . ': <strong>' . $srv_price_html . '</strong></div>';
                            }
                            if (!empty($srv_lines)) {
                                $services_display = '<div class="item-meta item-services-meta" style="margin-top: 6px; line-height: 1.5;">' . implode('', $srv_lines) . '</div>';
                            }
                        }

                        // Render other meta data (skip duplicated service meta keys if structured breakdown is shown)
                        $meta_display = '';
                        $meta_data = $item->get_formatted_meta_data('');
                        if (!empty($meta_data)) {
                            $meta_items = array();
                            $base_price_label = __('Giá gốc sản phẩm', 'lx-landing');
                            foreach ($meta_data as $meta) {
                                if ($has_services_breakdown && ($meta->display_key === $base_price_label || strpos((string) $meta->display_key, '+ ') === 0)) {
                                    continue;
                                }
                                $meta_items[] = htmlspecialchars((string) $meta->display_key, ENT_QUOTES, 'UTF-8') . ': ' . htmlspecialchars(wp_strip_all_tags((string) $meta->display_value), ENT_QUOTES, 'UTF-8');
                            }
                            if (!empty($meta_items)) {
                                $meta_display = '<div class="item-meta">' . implode(', ', $meta_items) . '</div>';
                            }
                        }
                        
                        ?>
                        <tr>
                            <td class="col-center"><?php echo esc_html($stt++); ?></td>
                            <td>
                                <strong><?php echo esc_html($product_name); ?></strong>
                                <?php echo $services_display; ?>
                                <?php echo $meta_display; ?>
                            </td>
                            <td class="col-center"><?php echo esc_html($quantity); ?></td>
                            <td class="col-right"><?php echo wc_price($price, array('currency' => $order->get_currency())); ?></td>
                            <td class="col-right"><?php echo wc_price($total, array('currency' => $order->get_currency())); ?></td>
                        </tr>
                        <?php
                    }
                    ?>
                </tbody>
            </table>

            <!-- Summary Table and Note -->
            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 20px;">
                <!-- Customer Note -->
                <div style="flex: 1;">
                    <?php 
                    $customer_note = $order->get_customer_note();
                    if (!empty($customer_note)) : ?>
                        <div class="customer-note">
                            <strong><?php esc_html_e('Ghi chú khách hàng:', 'lx-landing'); ?></strong><br>
                            <?php echo esc_html($customer_note); ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Financial Totals -->
                <div class="summary-section">
                    <table class="summary-table">
                        <tr>
                            <td><?php esc_html_e('Cộng tiền hàng:', 'lx-landing'); ?></td>
                            <td class="val"><?php echo wc_price($order->get_subtotal(), array('currency' => $order->get_currency())); ?></td>
                        </tr>
                        <?php 
                        $discount = $order->get_discount_total();
                        if ($discount > 0) : ?>
                            <tr>
                                <td><?php esc_html_e('Chiết khấu/Giảm giá:', 'lx-landing'); ?></td>
                                <td class="val">-<?php echo wc_price($discount, array('currency' => $order->get_currency())); ?></td>
                            </tr>
                        <?php endif; ?>
                        <?php 
                        $shipping = $order->get_shipping_total();
                        if ($shipping > 0) : ?>
                            <tr>
                                <td><?php esc_html_e('Phí vận chuyển:', 'lx-landing'); ?></td>
                                <td class="val"><?php echo wc_price($shipping, array('currency' => $order->get_currency())); ?></td>
                            </tr>
                        <?php endif; ?>
                        <?php 
                        $tax = $order->get_total_tax();
                        if ($tax > 0) : ?>
                            <tr>
                                <td><?php esc_html_e('Thuế:', 'lx-landing'); ?></td>
                                <td class="val"><?php echo wc_price($tax, array('currency' => $order->get_currency())); ?></td>
                            </tr>
                        <?php endif; ?>
                        <tr class="total-row">
                            <td><?php esc_html_e('Tổng cộng thanh toán:', 'lx-landing'); ?></td>
                            <td class="val"><?php echo wc_price($order->get_total(), array('currency' => $order->get_currency())); ?></td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Signatures Section -->
            <div class="signatures-section">
                <div class="signature-col">
                    <div class="signature-title"><?php esc_html_e('Người Mua Hàng', 'lx-landing'); ?></div>
                    <div class="signature-sub"><?php esc_html_e('(Ký, ghi rõ họ tên)', 'lx-landing'); ?></div>
                    <div class="signature-line"></div>
                </div>
                
                <div class="signature-col">
                    <div class="signature-title"><?php esc_html_e('Người Lập Phiếu', 'lx-landing'); ?></div>
                    <div class="signature-sub"><?php esc_html_e('(Ký, đóng dấu)', 'lx-landing'); ?></div>
                    <div class="signature-line"></div>
                </div>
            </div>

        </div>

        <script>
            window.addEventListener('load', function() {
                // Ensure browser styles & assets are fully loaded before triggering print dialog
                setTimeout(function() {
                    <?php if (in_array($format, array('print', 'pdf'), true)) : ?>
                        window.print();
                    <?php endif; ?>
                }, 400);
            });
        </script>
    </body>
    </html>
    <?php
}
