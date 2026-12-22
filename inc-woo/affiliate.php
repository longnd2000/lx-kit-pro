<?php
/**
 * LX Woo My Account Affiliate Program
 *
 * Implements referral link generation, clicks & registration tracking, 
 * WooCommerce purchase tracking, and a withdrawal management system.
 *
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check if the affiliate program is enabled.
 */
function lx_is_affiliate_enabled() {
    $opt = get_option('options_lx_aff_enable', null);
    if ($opt !== null && $opt !== '') {
        return !empty($opt);
    }
    if (function_exists('lx_get_field')) {
        return (bool) lx_get_field('lx_aff_enable', 'option');
    }
    return false;
}

/**
 * Get or generate a user's referral code.
 */
function lx_get_user_referral_code($user_id) {
    $code = get_user_meta($user_id, '_lx_aff_code', true);
    if (!$code) {
        $code = lx_generate_unique_referral_code();
        update_user_meta($user_id, '_lx_aff_code', $code);
    }
    return $code;
}

/**
 * Generate a unique referral code.
 */
function lx_generate_unique_referral_code() {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $code = '';
    
    // Generate 12 character code
    for ($i = 0; $i < 12; $i++) {
        $code .= $chars[rand(0, strlen($chars) - 1)];
    }
    
    // Ensure uniqueness
    if (lx_get_user_by_referral_code($code)) {
        return lx_generate_unique_referral_code();
    }
    
    return $code;
}

/**
 * Find user by referral code.
 */
function lx_get_user_by_referral_code($code) {
    if (empty($code)) {
        return false;
    }
    
    $users = get_users([
        'meta_key'   => '_lx_aff_code',
        'meta_value' => $code,
        'number'     => 1,
    ]);
    
    return !empty($users) ? $users[0] : false;
}

/**
 * Register Affiliate Query Vars and Rewrite Rules
 */
add_filter('query_vars', function($vars) {
    $vars[] = 'lx_ref_code';
    $vars[] = 'affiliate';
    return $vars;
});

add_filter('woocommerce_get_query_vars', function($vars) {
    $vars['affiliate'] = 'affiliate';
    return $vars;
});

add_action('init', function() {
    // Register custom join link: /join/CODE
    add_rewrite_rule('^join/([^/]+)/?', 'index.php?lx_ref_code=$matches[1]', 'top');
    
    // Register custom WooCommerce My Account endpoint
    add_rewrite_endpoint('affiliate', EP_ROOT | EP_PAGES);
    
    // Flush rewrite rules once on activation or change
    if (get_option('lx_aff_flush_rules_v2') !== 'yes') {
        flush_rewrite_rules(false);
        update_option('lx_aff_flush_rules_v2', 'yes');
    }
}, 5);

/**
 * Handle Referral Link Click /join/{code}
 * Supports dynamic cross-site redirections using ?to=... and passes the referral code.
 */
add_action('template_redirect', function() {
    $ref_code = get_query_var('lx_ref_code');
    if ($ref_code) {
        if (lx_is_affiliate_enabled()) {
            $referrer = lx_get_user_by_referral_code($ref_code);
            if ($referrer) {
                $referrer_id = $referrer->ID;
                
                // Set cookie for 30 days
                setcookie('lx_referred_by', $referrer_id, time() + (86400 * 30), COOKIEPATH, COOKIE_DOMAIN);
                
                // Log click (with anti-spam verification: 1 click per code per day per session)
                $cookie_name = 'lx_tracked_clicks';
                $tracked = isset($_COOKIE[$cookie_name]) ? explode(',', $_COOKIE[$cookie_name]) : [];
                
                if (!in_array($ref_code, $tracked)) {
                    $clicks = (int) get_user_meta($referrer_id, '_lx_aff_clicks', true);
                    $clicks++;
                    update_user_meta($referrer_id, '_lx_aff_clicks', $clicks);
                    
                    $tracked[] = $ref_code;
                    setcookie($cookie_name, implode(',', $tracked), time() + 86400, COOKIEPATH, COOKIE_DOMAIN);
                }
            }
        }
        
        // Support cross-domain tracking by appending referral code to the target URL
        $redirect_to = isset($_GET['to']) ? esc_url_raw($_GET['to']) : '';
        
        if (!empty($redirect_to)) {
            $redirect_to = add_query_arg('ref', $ref_code, $redirect_to);
            wp_redirect($redirect_to);
        } else {
            wp_redirect(home_url('/'));
        }
        exit;
    }
});

/**
 * Handle commission withdrawal request to wallet
 */
add_action('template_redirect', function() {
    if (isset($_POST['lx_aff_withdraw']) && is_user_logged_in()) {
        if (!isset($_POST['lx_aff_withdraw_nonce']) || !wp_verify_nonce($_POST['lx_aff_withdraw_nonce'], 'lx_aff_withdraw_to_wallet')) {
            wc_add_notice(__('Xác thực không hợp lệ. Vui lòng thử lại.', 'lx-landing'), 'error');
            return;
        }

        if (function_exists('lx_is_wallet_enabled') && !lx_is_wallet_enabled()) {
            wc_add_notice(__('Tính năng ví điện tử hiện đang bị tắt.', 'lx-landing'), 'error');
            return;
        }

        $user_id = get_current_user_id();
        $balance = (float) get_user_meta($user_id, '_lx_aff_balance', true);
        if ($balance <= 0) {
            wc_add_notice(__('Số dư hoa hồng không đủ để rút.', 'lx-landing'), 'error');
            return;
        }

        // Deduct affiliate balance and accumulate withdrawn total
        $withdrawn = (float) get_user_meta($user_id, '_lx_aff_withdrawn', true);
        update_user_meta($user_id, '_lx_aff_withdrawn', $withdrawn + $balance);
        update_user_meta($user_id, '_lx_aff_balance', 0.0);

        // Add funds to wallet
        if (class_exists('LX_Wallet_Core')) {
            LX_Wallet_Core::add_funds($user_id, $balance, __('Nhận tiền hoa hồng affiliate', 'lx-landing'));
        }

        // Log transaction in affiliate logs
        $logs = get_user_meta($user_id, '_lx_aff_transactions', true);
        if (!is_array($logs)) {
            $logs = [];
        }
        $logs[] = [
            'date'        => current_time('mysql'),
            'referred_id' => $user_id, // Self-referred since it's a withdrawal
            'order_id'    => 0,
            'amount'      => -$balance,
            'commission'  => -$balance,
            'type'        => 'withdrawal',
        ];
        update_user_meta($user_id, '_lx_aff_transactions', $logs);

        wc_add_notice(__('Đã rút thành công ', 'lx-landing') . wc_price($balance) . __(' hoa hồng về ví thanh toán.', 'lx-landing'), 'success');
        wp_safe_redirect(wc_get_endpoint_url('affiliate', '', wc_get_page_permalink('myaccount')));
        exit;
    }
});

/**
 * Track user registration via referral
 */
add_action('user_register', function($user_id) {
    if (!lx_is_affiliate_enabled()) {
        return;
    }
    if (isset($_COOKIE['lx_referred_by'])) {
        $referrer_id = (int) $_COOKIE['lx_referred_by'];
        if ($referrer_id > 0 && $referrer_id !== (int) $user_id && get_userdata($referrer_id)) {
            // Save referrer ID on referred user
            update_user_meta($user_id, '_lx_referred_by', $referrer_id);
            
            // Increment referrer's "Đã Giới Thiệu"
            $referred_count = (int) get_user_meta($referrer_id, '_lx_aff_referred_count', true);
            $referred_count++;
            update_user_meta($referrer_id, '_lx_aff_referred_count', $referred_count);
            
            // Increment referrer's "Lượt Đăng Ký"
            $register_count = (int) get_user_meta($referrer_id, '_lx_aff_register_count', true);
            $register_count++;
            update_user_meta($referrer_id, '_lx_aff_register_count', $register_count);
        }
    }
});

/**
 * Helper to check categories
 */
function lx_product_has_category($product_id, $needles) {
    $categories = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'slugs']);
    if (empty($categories) || is_wp_error($categories)) {
        return false;
    }
    foreach ($needles as $needle) {
        if (in_array($needle, $categories)) {
            return true;
        }
    }
    return false;
}

/**
 * Log referral commission transaction
 */
function lx_log_aff_transaction($referrer_id, $referred_id, $order_id, $amount, $commission, $type) {
    $logs = get_user_meta($referrer_id, '_lx_aff_transactions', true);
    if (!is_array($logs)) {
        $logs = [];
    }
    $logs[] = [
        'date'        => current_time('mysql'),
        'referred_id' => $referred_id,
        'order_id'    => $order_id,
        'amount'      => $amount,
        'commission'  => $commission,
        'type'        => $type,
    ];
    update_user_meta($referrer_id, '_lx_aff_transactions', $logs);
}

/**
 * Resolve and validate a referral code (blocks invalid codes and self-referral).
 *
 * @param string $code            Raw referral code.
 * @param int    $current_user_id Current logged-in customer ID.
 * @return WP_User|WP_Error|null
 */
function lx_aff_resolve_referrer_from_code($code, $current_user_id = 0) {
    $code = sanitize_text_field(trim((string) $code));
    if ($code === '') {
        return null;
    }

    $referrer = lx_get_user_by_referral_code($code);
    if (!$referrer) {
        return new WP_Error('invalid_ref_code', __('Mã giới thiệu không tồn tại. Vui lòng kiểm tra lại.', 'lx-landing'));
    }

    if ($current_user_id > 0 && (int) $referrer->ID === (int) $current_user_id) {
        return new WP_Error('self_ref_code', __('Bạn không thể sử dụng mã giới thiệu của chính mình.', 'lx-landing'));
    }

    return $referrer;
}

/**
 * Validate explicit referral code on Checkout submission.
 */
add_action('woocommerce_checkout_process', function() {
    if (!lx_is_affiliate_enabled()) {
        return;
    }

    $raw_code = isset($_POST['lx_aff_ref_code']) ? sanitize_text_field(wp_unslash($_POST['lx_aff_ref_code'])) : '';
    $raw_code = trim($raw_code);
    if ($raw_code === '') {
        return;
    }

    $res = lx_aff_resolve_referrer_from_code($raw_code, get_current_user_id());
    if (is_wp_error($res)) {
        wc_add_notice($res->get_error_message(), 'error');
        return;
    }

    if ($res instanceof WP_User) {
        $billing_email = isset($_POST['billing_email']) ? sanitize_email(wp_unslash($_POST['billing_email'])) : '';
        if ($billing_email !== '' && strtolower($billing_email) === strtolower((string) $res->user_email)) {
            wc_add_notice(__('Bạn không thể sử dụng mã giới thiệu của chính mình.', 'lx-landing'), 'error');
        }
    }
});

/**
 * Persist referral code or cookie onto checkout orders.
 */
add_action('woocommerce_checkout_create_order', function($order, $data) {
    if (!lx_is_affiliate_enabled() || !($order instanceof WC_Order)) {
        return;
    }
    if ($order->get_meta('_is_wallet_deposit') === 'yes' || $order->get_meta('_is_wallet_withdrawal') === 'yes') {
        return;
    }
    $customer_id   = (int) $order->get_customer_id();
    $billing_email = strtolower(trim((string) $order->get_billing_email()));
    $referrer_id   = 0;

    $explicit_code = isset($_POST['lx_aff_ref_code']) ? sanitize_text_field(wp_unslash($_POST['lx_aff_ref_code'])) : null;
    if ($explicit_code === null && function_exists('WC') && WC()->session) {
        $session_code = WC()->session->get('lx_checkout_ref_code');
        $explicit_code = is_string($session_code) ? $session_code : '';
    }
    $explicit_code = trim((string) $explicit_code);

    if ($explicit_code !== '') {
        $resolved = lx_aff_resolve_referrer_from_code($explicit_code, $customer_id);
        if ($resolved instanceof WP_User) {
            if ($billing_email === '' || $billing_email !== strtolower((string) $resolved->user_email)) {
                $referrer_id = (int) $resolved->ID;
                $order->update_meta_data('_lx_aff_code_used', (string) get_user_meta($referrer_id, '_lx_aff_code', true));
            }
        }
    }

    if (!$referrer_id) {
        $referrer_id = $customer_id ? (int) get_user_meta($customer_id, '_lx_referred_by', true) : 0;
    }
    if (!$referrer_id && isset($_COOKIE['lx_referred_by'])) {
        $cookie_ref = (int) $_COOKIE['lx_referred_by'];
        if ($cookie_ref > 0 && $cookie_ref !== $customer_id && get_userdata($cookie_ref)) {
            $referrer_id = $cookie_ref;
        }
    }
    if ($referrer_id > 0 && $referrer_id !== $customer_id) {
        $order->update_meta_data('_lx_aff_referrer_id', $referrer_id);
    }

    if (function_exists('WC') && WC()->session) {
        WC()->session->set('lx_checkout_ref_code', null);
    }
}, 10, 2);

/**
 * Hook into WooCommerce Completed Order to track general store purchases and award commission.
 * Awards commission based on the entire order total and updates general sales statistics.
 */
add_action('woocommerce_order_status_completed', function($order_id) {
    if (!lx_is_affiliate_enabled()) {
        return;
    }
    $order = wc_get_order($order_id);
    if (!$order) {
        return;
    }

    $customer_id = (int) $order->get_customer_id();
    $referrer_id = (int) $order->get_meta('_lx_aff_referrer_id');
    if (!$referrer_id && $customer_id > 0) {
        $referrer_id = (int) get_user_meta($customer_id, '_lx_referred_by', true);
    }
    if (!$referrer_id || $referrer_id === $customer_id || !get_userdata($referrer_id)) {
        return; // No valid referrer linked
    }
    
    // Skip internal wallet deposit/withdrawal orders
    if ($order->get_meta('_is_wallet_deposit') === 'yes' || $order->get_meta('_is_wallet_withdrawal') === 'yes') {
        return;
    }

    // Prevent duplicate processing (HPOS + legacy postmeta fallback)
    if ($order->get_meta('_lx_aff_processed') === 'yes' || get_post_meta($order_id, '_lx_aff_processed', true)) {
        return;
    }
    
    $order_total = (float) $order->get_total();
    $items_count = 0;
    
    foreach ($order->get_items() as $item_id => $item) {
        $items_count += $item->get_quantity();
    }
    
    // Process commission (applied to the entire order total)
    $commission_rate = (float) get_option('options_lx_aff_commission_rate', '');
    if ($commission_rate <= 0 && function_exists('lx_get_field')) {
        $commission_rate = (float) lx_get_field('lx_aff_commission_rate', 'option');
    }
    if ($commission_rate <= 0) {
        $commission_rate = (float) get_option('lx_aff_commission_rate', 0);
    }
    $commission = $order_total * ($commission_rate / 100);
    
    if ($commission > 0) {
        $balance = (float) get_user_meta($referrer_id, '_lx_aff_balance', true);
        update_user_meta($referrer_id, '_lx_aff_balance', $balance + $commission);
        
        // Log transaction
        lx_log_aff_transaction($referrer_id, $customer_id, $order_id, $order_total, $commission, 'sale');
    }
    
    // Update general affiliate stats for referrer
    $total_sales = (float) get_user_meta($referrer_id, '_lx_aff_total_sales', true);
    update_user_meta($referrer_id, '_lx_aff_total_sales', $total_sales + $order_total);
    
    $total_orders = (int) get_user_meta($referrer_id, '_lx_aff_total_orders', true);
    update_user_meta($referrer_id, '_lx_aff_total_orders', $total_orders + 1);
    
    $successful_orders = (int) get_user_meta($referrer_id, '_lx_aff_successful_orders', true);
    update_user_meta($referrer_id, '_lx_aff_successful_orders', $successful_orders + 1);
    
    $total_items = (int) get_user_meta($referrer_id, '_lx_aff_items_purchased', true);
    update_user_meta($referrer_id, '_lx_aff_items_purchased', $total_items + $items_count);
    
    // Mark order as processed (HPOS + postmeta compatibility)
    $order->update_meta_data('_lx_aff_processed', 'yes');
    if ($commission > 0) {
        $order->update_meta_data('_lx_aff_referrer_id', $referrer_id);
        $order->update_meta_data('_lx_aff_commission_awarded', $commission);
    }
    $order->save();
    update_post_meta($order_id, '_lx_aff_processed', 'yes');
});

/**
 * Claw back affiliate commission and stats if a processed order is cancelled or refunded.
 */
function lx_aff_clawback_order_commission($order_id) {
    $order = wc_get_order($order_id);
    if (!$order) {
        return;
    }
    if ($order->get_meta('_is_wallet_deposit') === 'yes' || $order->get_meta('_is_wallet_withdrawal') === 'yes') {
        return;
    }
    $is_processed = ($order->get_meta('_lx_aff_processed') === 'yes' || get_post_meta($order_id, '_lx_aff_processed', true));
    if (!$is_processed || $order->get_meta('_lx_aff_clawed_back') === 'yes') {
        return;
    }

    $referrer_id = (int) $order->get_meta('_lx_aff_referrer_id');
    if (!$referrer_id) {
        $customer_id = $order->get_customer_id();
        $referrer_id = $customer_id ? (int) get_user_meta($customer_id, '_lx_referred_by', true) : 0;
    }
    if (!$referrer_id || !get_userdata($referrer_id)) {
        return;
    }

    $commission = (float) $order->get_meta('_lx_aff_commission_awarded');
    $order_total = (float) $order->get_total();
    $items_count = 0;
    foreach ($order->get_items() as $item) {
        $items_count += $item->get_quantity();
    }

    if ($commission > 0) {
        $balance = (float) get_user_meta($referrer_id, '_lx_aff_balance', true);
        update_user_meta($referrer_id, '_lx_aff_balance', max(0.0, $balance - $commission));
        lx_log_aff_transaction($referrer_id, $order->get_customer_id(), $order_id, -$order_total, -$commission, 'clawback');
    }

    $total_sales = (float) get_user_meta($referrer_id, '_lx_aff_total_sales', true);
    update_user_meta($referrer_id, '_lx_aff_total_sales', max(0.0, $total_sales - $order_total));

    $successful_orders = (int) get_user_meta($referrer_id, '_lx_aff_successful_orders', true);
    update_user_meta($referrer_id, '_lx_aff_successful_orders', max(0, $successful_orders - 1));

    $total_items = (int) get_user_meta($referrer_id, '_lx_aff_items_purchased', true);
    update_user_meta($referrer_id, '_lx_aff_items_purchased', max(0, $total_items - $items_count));

    $order->update_meta_data('_lx_aff_clawed_back', 'yes');
    $order->save();
}
add_action('woocommerce_order_status_cancelled', 'lx_aff_clawback_order_commission', 10, 1);
add_action('woocommerce_order_status_refunded', 'lx_aff_clawback_order_commission', 10, 1);



/**
 * Add Affiliate Tab to My Account Menu Navigation
 */
add_filter('woocommerce_account_menu_items', function($items) {
    if (!lx_is_affiliate_enabled()) {
        return $items;
    }
    // Insert before Logout
    $logout = isset($items['customer-logout']) ? $items['customer-logout'] : '';
    if (isset($items['customer-logout'])) {
        unset($items['customer-logout']);
    }
    
    $items['affiliate'] = __('Chương trình AFF', 'lx-landing');
    
    if ($logout) {
        $items['customer-logout'] = $logout;
    }
    return $items;
}, 20);

/**
 * Handle Affiliate Dashboard Rendering
 */
add_action('woocommerce_account_affiliate_endpoint', 'lx_render_affiliate_dashboard');

function lx_render_affiliate_dashboard() {
    if (!lx_is_affiliate_enabled()) {
        echo '<div class="woocommerce-MyAccount-content">' . esc_html__('Chương trình Affiliate hiện đã tạm khóa.', 'lx-landing') . '</div>';
        return;
    }
    $user_id = get_current_user_id();
    if (!$user_id) {
        return;
    }
    
    $ref_code = lx_get_user_referral_code($user_id);
    $ref_link = home_url('/join/' . $ref_code);
    
    // Retrieve stats
    $balance = (float) get_user_meta($user_id, '_lx_aff_balance', true);
    $withdrawn = (float) get_user_meta($user_id, '_lx_aff_withdrawn', true);
    $referred = (int) get_user_meta($user_id, '_lx_aff_referred_count', true);
    $clicks = (int) get_user_meta($user_id, '_lx_aff_clicks', true);
    $registrations = (int) get_user_meta($user_id, '_lx_aff_register_count', true);
    $total_sales = (float) get_user_meta($user_id, '_lx_aff_total_sales', true);
    $total_orders = (int) get_user_meta($user_id, '_lx_aff_total_orders', true);
    $successful_orders = (int) get_user_meta($user_id, '_lx_aff_successful_orders', true);
    $items = (int) get_user_meta($user_id, '_lx_aff_items_purchased', true);
    
    $commission_rate = (float) get_option('options_lx_aff_commission_rate', '');
    if ($commission_rate <= 0 && function_exists('lx_get_field')) {
        $commission_rate = (float) lx_get_field('lx_aff_commission_rate', 'option');
    }
    if ($commission_rate <= 0) {
        $commission_rate = (float) get_option('lx_aff_commission_rate', 0);
    }

    $raw_txs = get_user_meta($user_id, '_lx_aff_transactions', true);
    $sale_txs = array();
    $withdraw_txs = array();
    if (!empty($raw_txs) && is_array($raw_txs)) {
        foreach ($raw_txs as $tx) {
            if (!is_array($tx)) {
                continue;
            }
            $tx_type = isset($tx['type']) ? (string) $tx['type'] : 'sale';
            if ($tx_type === 'withdrawal') {
                $withdraw_txs[] = $tx;
            } else {
                $sale_txs[] = $tx;
            }
        }
        $sort_desc = function($a, $b) {
            $ta = isset($a['date']) ? strtotime($a['date']) : 0;
            $tb = isset($b['date']) ? strtotime($b['date']) : 0;
            return $tb - $ta;
        };
        usort($sale_txs, $sort_desc);
        usort($withdraw_txs, $sort_desc);
    }
    ?>
    <div class="lx_aff_container">
        <!-- Hero Commission Balance Banner -->
        <div class="lx_aff_hero_card">
            <div class="lx_aff_hero_info">
                <div class="lx_aff_hero_label"><?php _e('Số dư hoa hồng khả dụng', 'lx-landing'); ?></div>
                <div class="lx_aff_hero_amount"><?php echo number_format($balance, 0, ',', '.'); ?> ₫</div>
                <div class="lx_aff_hero_meta">
                    <span><?php echo __('Hoa hồng:', 'lx-landing') . ' <strong>' . htmlspecialchars((string) $commission_rate, ENT_QUOTES, 'UTF-8') . '%</strong>'; ?></span>
                    <span class="lx_aff_meta_sep">&middot;</span>
                    <span><?php echo __('Đã rút về ví:', 'lx-landing') . ' <strong>' . number_format($withdrawn, 0, ',', '.') . ' ₫</strong>'; ?></span>
                </div>
            </div>
            <div class="lx_aff_hero_action">
                <?php if ($balance > 0 && function_exists('lx_is_wallet_enabled') && lx_is_wallet_enabled()) : ?>
                    <form method="post" action="" class="lx_aff_withdraw_form">
                        <?php wp_nonce_field('lx_aff_withdraw_to_wallet', 'lx_aff_withdraw_nonce'); ?>
                        <button type="submit" name="lx_aff_withdraw" class="lx_aff_withdraw_btn">
                            <i class="fa-solid fa-wallet"></i>
                            <span><?php _e('Rút về ví', 'lx-landing'); ?></span>
                            <i class="fa-solid fa-arrow-right"></i>
                        </button>
                    </form>
                <?php else : ?>
                    <div class="lx_aff_hero_icon" aria-hidden="true">
                        <i class="fa-solid fa-award"></i>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Stats Grid (6 balanced KPI cards in 3x2 grid) -->
        <div class="lx_aff_stats_grid">
            <div class="lx_aff_stat_card">
                <div class="lx_aff_stat_info">
                    <span class="lx_aff_stat_label"><?php _e('Doanh Số Giới Thiệu', 'lx-landing'); ?></span>
                    <span class="lx_aff_stat_value"><?php echo number_format($total_sales, 0, ',', '.'); ?> ₫</span>
                </div>
                <div class="lx_aff_stat_icon bg-teal">
                    <i class="fa-solid fa-chart-line"></i>
                </div>
            </div>

            <div class="lx_aff_stat_card">
                <div class="lx_aff_stat_info">
                    <span class="lx_aff_stat_label"><?php _e('Đơn Thành Công', 'lx-landing'); ?></span>
                    <span class="lx_aff_stat_value"><?php echo intval($successful_orders); ?></span>
                </div>
                <div class="lx_aff_stat_icon bg-orange">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
            </div>

            <div class="lx_aff_stat_card">
                <div class="lx_aff_stat_info">
                    <span class="lx_aff_stat_label"><?php _e('Đã Giới Thiệu', 'lx-landing'); ?></span>
                    <span class="lx_aff_stat_value"><?php echo intval($referred); ?></span>
                </div>
                <div class="lx_aff_stat_icon bg-emerald">
                    <i class="fa-solid fa-users"></i>
                </div>
            </div>

            <div class="lx_aff_stat_card">
                <div class="lx_aff_stat_info">
                    <span class="lx_aff_stat_label"><?php _e('Lượt Clicks', 'lx-landing'); ?></span>
                    <span class="lx_aff_stat_value"><?php echo intval($clicks); ?></span>
                </div>
                <div class="lx_aff_stat_icon bg-cyan">
                    <i class="fa-solid fa-hand-pointer"></i>
                </div>
            </div>

            <div class="lx_aff_stat_card">
                <div class="lx_aff_stat_info">
                    <span class="lx_aff_stat_label"><?php _e('Sản Phẩm Đã Mua', 'lx-landing'); ?></span>
                    <span class="lx_aff_stat_value"><?php echo intval($items); ?></span>
                </div>
                <div class="lx_aff_stat_icon bg-violet">
                    <i class="fa-solid fa-box-open"></i>
                </div>
            </div>

            <div class="lx_aff_stat_card">
                <div class="lx_aff_stat_info">
                    <span class="lx_aff_stat_label"><?php _e('Đã Rút Về Ví', 'lx-landing'); ?></span>
                    <span class="lx_aff_stat_value"><?php echo number_format($withdrawn, 0, ',', '.'); ?> ₫</span>
                </div>
                <div class="lx_aff_stat_icon bg-blue">
                    <i class="fa-solid fa-wallet"></i>
                </div>
            </div>
        </div>

        <!-- Referral Info Block (Share Block) -->
        <div class="lx_aff_share_block">
            <div class="lx_aff_share_header">
                <div class="lx_aff_share_avatar">
                    <i class="fa-solid fa-share-nodes"></i>
                </div>
                <div class="lx_aff_share_title_box">
                    <h3><?php _e('Liên Kết Giới Thiệu', 'lx-landing'); ?></h3>
                    <p><?php _e('Chia sẻ liên kết để nhận hoa hồng tự động từ đơn hàng thành công', 'lx-landing'); ?></p>
                </div>
            </div>

            <div class="lx_aff_com_box">
                <i class="fa-solid fa-circle-dollar-to-slot"></i>
                <span>
                    <?php
                    echo __('Nhận ', 'lx-landing')
                        . '<strong class="com-pct">' . htmlspecialchars((string) $commission_rate, ENT_QUOTES, 'UTF-8') . '%</strong>'
                        . __(' hoa hồng trên mỗi đơn hàng hoàn thành của người được giới thiệu.', 'lx-landing');
                    ?>
                </span>
            </div>

            <div class="lx_aff_link_box">
                <label for="lx_ref_link_input"><?php _e('Đường dẫn giới thiệu của bạn', 'lx-landing'); ?></label>
                <div class="lx_aff_input_group">
                    <input type="text" id="lx_ref_link_input" value="<?php echo htmlspecialchars($ref_link, ENT_QUOTES, 'UTF-8'); ?>" readonly />
                    <button type="button" class="button button-copy js-lx-copy-aff" id="lx_copy_ref_btn" data-copy-target="#lx_ref_link_input">
                        <i class="fa-solid fa-copy"></i>
                        <span><?php _e('Sao Chép', 'lx-landing'); ?></span>
                    </button>
                </div>
            </div>

            <div class="lx_aff_link_box">
                <label for="lx_ref_code_input"><?php _e('Mã giới thiệu của bạn', 'lx-landing'); ?></label>
                <div class="lx_aff_input_group">
                    <input type="text" id="lx_ref_code_input" value="<?php echo htmlspecialchars($ref_code, ENT_QUOTES, 'UTF-8'); ?>" readonly />
                    <button type="button" class="button button-copy js-lx-copy-aff" id="lx_copy_ref_code_btn" data-copy-target="#lx_ref_code_input">
                        <i class="fa-solid fa-copy"></i>
                        <span><?php _e('Sao Chép', 'lx-landing'); ?></span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Affiliate Transaction History Block -->
        <div class="lx_aff_history_block">
            <div class="lx_aff_history_header">
                <div class="lx_aff_history_icon">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                </div>
                <div>
                    <h3><?php _e('Lịch Sử Affiliate', 'lx-landing'); ?></h3>
                    <p><?php _e('Theo dõi hoa hồng phát sinh và lịch sử rút về ví thanh toán', 'lx-landing'); ?></p>
                </div>
            </div>

            <div class="lx_aff_history_tabs">
                <button type="button" class="lx_aff_history_tab_btn active" data-aff-tab="sales">
                    <?php echo __('Hoa hồng đơn hàng', 'lx-landing') . ' (' . count($sale_txs) . ')'; ?>
                </button>
                <button type="button" class="lx_aff_history_tab_btn" data-aff-tab="withdrawals">
                    <?php echo __('Rút về ví', 'lx-landing') . ' (' . count($withdraw_txs) . ')'; ?>
                </button>
            </div>

            <!-- Tab 1: Commission / Clawback History -->
            <div class="lx_aff_history_pane active" id="lx-aff-tab-sales">
                <?php if (!empty($sale_txs)) : ?>
                    <div class="lx_aff_table_scroll">
                        <table class="woocommerce-orders-table shop_table my_account_orders account-orders-table lx_aff_table">
                            <thead>
                                <tr>
                                    <th><?php _e('Thời gian', 'lx-landing'); ?></th>
                                    <th><?php _e('Đơn hàng / Khách hàng', 'lx-landing'); ?></th>
                                    <th><?php _e('Loại', 'lx-landing'); ?></th>
                                    <th class="lx_aff_col_right"><?php _e('Hoa hồng', 'lx-landing'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($sale_txs as $tx) :
                                    $tx_type   = isset($tx['type']) ? (string) $tx['type'] : 'sale';
                                    $is_claw   = ($tx_type === 'clawback');
                                    $order_id  = isset($tx['order_id']) ? absint($tx['order_id']) : 0;
                                    $ref_uid   = isset($tx['referred_id']) ? absint($tx['referred_id']) : 0;
                                    $ref_user  = $ref_uid ? get_userdata($ref_uid) : false;
                                    $ref_label = $ref_user ? $ref_user->display_name : __('Khách hàng', 'lx-landing');
                                    $comm_val  = isset($tx['commission']) ? (float) $tx['commission'] : 0.0;
                                    $amt_val   = isset($tx['amount']) ? abs((float) $tx['amount']) : 0.0;
                                    $date_str  = !empty($tx['date']) ? wp_date('d/m/Y H:i', strtotime($tx['date'])) : '';
                                    ?>
                                    <tr>
                                        <td class="text-nowrap"><?php echo htmlspecialchars($date_str, ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td>
                                            <div class="lx_aff_tx_detail">
                                                <strong><?php echo ($order_id > 0 ? '#' . $order_id : __('Đơn hàng', 'lx-landing')) . ' &middot; ' . htmlspecialchars($ref_label, ENT_QUOTES, 'UTF-8'); ?></strong>
                                                <span class="lx_aff_tx_sub"><?php echo __('Giá trị đơn:', 'lx-landing') . ' ' . number_format($amt_val, 0, ',', '.') . ' ₫'; ?></span>
                                            </div>
                                        </td>
                                        <td class="text-nowrap">
                                            <?php if ($is_claw) : ?>
                                                <mark class="order-status cancelled"><?php _e('Hoàn trả', 'lx-landing'); ?></mark>
                                            <?php else : ?>
                                                <mark class="order-status completed"><?php _e('Cộng hoa hồng', 'lx-landing'); ?></mark>
                                            <?php endif; ?>
                                        </td>
                                        <td class="lx_aff_col_right text-nowrap">
                                            <span class="<?php echo $is_claw ? 'lx_aff_amount_neg' : 'lx_aff_amount_pos'; ?>">
                                                <?php echo ($is_claw ? '-' : '+') . number_format(abs($comm_val), 0, ',', '.') . ' ₫'; ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else : ?>
                    <p class="lx_aff_empty_msg"><?php _e('Chưa phát sinh hoa hồng từ đơn hàng nào.', 'lx-landing'); ?></p>
                <?php endif; ?>
            </div>

            <!-- Tab 2: Withdrawal History -->
            <div class="lx_aff_history_pane" id="lx-aff-tab-withdrawals">
                <?php if (!empty($withdraw_txs)) : ?>
                    <div class="lx_aff_table_scroll">
                        <table class="woocommerce-orders-table shop_table my_account_orders account-orders-table lx_aff_table">
                            <thead>
                                <tr>
                                    <th><?php _e('Thời gian', 'lx-landing'); ?></th>
                                    <th><?php _e('Chi tiết', 'lx-landing'); ?></th>
                                    <th><?php _e('Trạng thái', 'lx-landing'); ?></th>
                                    <th class="lx_aff_col_right"><?php _e('Số tiền rút', 'lx-landing'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($withdraw_txs as $tx) :
                                    $date_str = !empty($tx['date']) ? wp_date('d/m/Y H:i', strtotime($tx['date'])) : '';
                                    $comm_val = isset($tx['commission']) ? abs((float) $tx['commission']) : 0.0;
                                    ?>
                                    <tr>
                                        <td class="text-nowrap"><?php echo htmlspecialchars($date_str, ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php _e('Rút hoa hồng về ví thanh toán', 'lx-landing'); ?></td>
                                        <td class="text-nowrap"><mark class="order-status completed"><?php _e('Hoàn thành', 'lx-landing'); ?></mark></td>
                                        <td class="lx_aff_col_right text-nowrap">
                                            <span class="lx_aff_amount_pos">+<?php echo number_format($comm_val, 0, ',', '.'); ?> ₫</span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else : ?>
                    <p class="lx_aff_empty_msg"><?php _e('Chưa có lịch sử rút tiền nào.', 'lx-landing'); ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script type="text/javascript">
    jQuery(document).ready(function($) {
        // Switch Affiliate History Tabs
        $('.lx_aff_history_tab_btn').on('click', function() {
            var tab = $(this).data('aff-tab');
            $('.lx_aff_history_tab_btn').removeClass('active');
            $(this).addClass('active');
            $('.lx_aff_history_pane').removeClass('active');
            $('#lx-aff-tab-' + tab).addClass('active');
        });

        // Copy referral link
        $('.js-lx-copy-aff').on('click', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var targetSelector = $btn.attr('data-copy-target') || '#lx_ref_link_input';
            var $input = $(targetSelector);
            var textToCopy = $input.val() || '';

            function showCopied() {
                if ($btn.hasClass('copied')) return;
                var originalText = $btn.find('span').text();
                $btn.addClass('copied');
                $btn.find('span').text('<?php _e('Đã Sao Chép!', 'lx-landing'); ?>');
                $btn.find('i').attr('class', 'fa-solid fa-check');

                setTimeout(function() {
                    $btn.removeClass('copied');
                    $btn.find('span').text(originalText);
                    $btn.find('i').attr('class', 'fa-solid fa-copy');
                }, 2000);
            }

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(textToCopy).then(showCopied).catch(function() {
                    $input.trigger('select');
                    if ($input[0]) $input[0].setSelectionRange(0, 99999);
                    try {
                        if (document.execCommand('copy')) showCopied();
                    } catch (err) {}
                });
            } else {
                $input.trigger('select');
                if ($input[0]) $input[0].setSelectionRange(0, 99999);
                try {
                    if (document.execCommand('copy')) showCopied();
                } catch (err) {}
            }
        });
    });
    </script>
    <?php
}

/**
 * Register Admin Menu for Affiliate Stats under WooCommerce Marketing
 */
add_action('admin_menu', function() {
    if (!lx_is_affiliate_enabled()) {
        return;
    }
    add_submenu_page(
        'woocommerce-marketing',
        __('Thống kê Affiliate', 'lx-landing'),
        __('Thống kê Affiliate', 'lx-landing'),
        'manage_woocommerce',
        'lx-affiliate-stats',
        'lx_render_admin_affiliate_stats'
    );
});

/**
 * Handle AJAX request to view transactions
 */
add_action('wp_ajax_lx_admin_get_aff_transactions', 'lx_admin_get_aff_transactions_handler');

function lx_admin_get_aff_transactions_handler() {
    if (!lx_is_affiliate_enabled()) {
        wp_send_json_error(__('Chương trình Affiliate hiện đang bị tắt.', 'lx-landing'));
    }

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(__('Quyền truy cập bị từ chối.', 'lx-landing'));
    }

    $user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
    if (!$user_id) {
        wp_send_json_error(__('ID người dùng không hợp lệ.', 'lx-landing'));
    }

    $user = get_userdata($user_id);
    if (!$user) {
        wp_send_json_error(__('Người dùng không tồn tại.', 'lx-landing'));
    }

    $transactions = get_user_meta($user_id, '_lx_aff_transactions', true);
    
    // Sort transactions by date descending (newest first)
    if (is_array($transactions)) {
        usort($transactions, function($a, $b) {
            return strtotime($b['date']) - strtotime($a['date']);
        });
    }

    ob_start();
    ?>
    <div class="lx-aff-modal-header">
        <h2>Lịch sử Giao dịch: <?php echo esc_html($user->display_name); ?> (<?php echo esc_html($user->user_login); ?>)</h2>
        <button type="button" class="lx-aff-modal-close-btn">&times;</button>
    </div>
    <div class="lx-aff-modal-body">
        <?php if (empty($transactions) || !is_array($transactions)) : ?>
            <div class="lx-aff-empty-state">
                <span class="dashicons dashicons-clipboard" style="font-size: 48px; width: 48px; height: 48px; color: #ccd0d4;"></span>
                <p><?php _e('Thành viên này chưa có giao dịch affiliate nào.', 'lx-landing'); ?></p>
            </div>
        <?php else : ?>
            <div class="lx-aff-table-wrapper">
                <table class="lx-aff-modal-table">
                    <thead>
                        <tr>
                            <th><?php _e('Thời gian', 'lx-landing'); ?></th>
                            <th><?php _e('Mã đơn hàng', 'lx-landing'); ?></th>
                            <th><?php _e('Người mua', 'lx-landing'); ?></th>
                            <th><?php _e('Giá trị đơn', 'lx-landing'); ?></th>
                            <th><?php _e('Hoa hồng', 'lx-landing'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($transactions as $tx) : 
                            $is_wd = isset($tx['type']) && $tx['type'] === 'withdrawal';
                            $ref_id = $tx['referred_id'];
                            $referred_user = $ref_id ? get_userdata($ref_id) : false;
                            
                            $ref_billing_phone = $ref_id ? get_user_meta($ref_id, 'billing_phone', true) : '';
                            $ref_billing_first_name = $ref_id ? get_user_meta($ref_id, 'billing_first_name', true) : '';
                            $ref_billing_last_name = $ref_id ? get_user_meta($ref_id, 'billing_last_name', true) : '';
                            $ref_billing_email = $ref_id ? (get_user_meta($ref_id, 'billing_email', true) ?: ($referred_user ? $referred_user->user_email : '')) : '';

                            $ref_fullname = trim($ref_billing_first_name . ' ' . $ref_billing_last_name);
                            if (empty($ref_fullname) && $ref_id) {
                                $ref_fullname = $referred_user ? $referred_user->display_name : '#' . $ref_id;
                            }
                            
                            $order_url = admin_url('post.php?post=' . $tx['order_id'] . '&action=edit');
                            ?>
                            <tr>
                                <td class="tx-date"><?php echo date('d/m/Y H:i:s', strtotime($tx['date'])); ?></td>
                                <td class="tx-order">
                                    <?php if ($is_wd) : ?>
                                        -
                                    <?php else : ?>
                                        <a href="<?php echo esc_url($order_url); ?>" target="_blank" title="<?php _e('Xem đơn hàng', 'lx-landing'); ?>">
                                            #<?php echo esc_html($tx['order_id']); ?>
                                        </a>
                                    <?php endif; ?>
                                </td>
                                <td class="tx-user">
                                    <?php if ($is_wd) : ?>
                                        <span class="tx-badge withdrawal" style="background-color: #fee2e2; color: #b91c1c; display: inline-block; padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; text-transform: uppercase;"><?php _e('Rút về ví', 'lx-landing'); ?></span>
                                    <?php else : ?>
                                        <strong><?php echo esc_html($ref_fullname); ?></strong>
                                        <?php if ($referred_user) : ?>
                                            <span style="color: #666; font-weight: normal;">(<?php echo esc_html($referred_user->user_login); ?>)</span>
                                        <?php endif; ?>
                                        <div style="font-size: 12px; color: #666; margin-top: 4px; line-height: 1.4;">
                                            <?php if (!empty($ref_billing_phone)) : ?>
                                                <span class="dashicons dashicons-phone" style="font-size: 14px; width: 14px; height: 14px; vertical-align: middle; margin-right: 2px; color: #888;"></span><?php echo esc_html($ref_billing_phone); ?><br>
                                            <?php endif; ?>
                                            <?php if (!empty($ref_billing_email)) : ?>
                                                <span class="dashicons dashicons-email" style="font-size: 14px; width: 14px; height: 14px; vertical-align: middle; margin-right: 2px; color: #888;"></span><?php echo esc_html($ref_billing_email); ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="tx-amount">
                                    <?php if ($is_wd) : ?>
                                        -
                                    <?php else : ?>
                                        <strong><?php echo number_format($tx['amount'], 0, ',', '.'); ?> đ</strong>
                                    <?php endif; ?>
                                </td>
                                <td class="tx-commission">
                                    <?php if ($is_wd) : ?>
                                        <strong style="color: #ef4444;"><?php echo number_format($tx['commission'], 0, ',', '.'); ?> đ</strong>
                                    <?php else : ?>
                                        <strong style="color: #2ecc71;">+<?php echo number_format($tx['commission'], 0, ',', '.'); ?> đ</strong>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php
    $html = ob_get_clean();
    wp_send_json_success($html);
}

function lx_render_admin_affiliate_stats() {
    global $wpdb;

    $total_clicks = (int) $wpdb->get_var("SELECT SUM(CAST(meta_value AS UNSIGNED)) FROM {$wpdb->usermeta} WHERE meta_key = '_lx_aff_clicks'");
    $total_items = (int) $wpdb->get_var("SELECT SUM(CAST(meta_value AS UNSIGNED)) FROM {$wpdb->usermeta} WHERE meta_key = '_lx_aff_items_purchased'");
    $total_orders = (int) $wpdb->get_var("SELECT SUM(CAST(meta_value AS UNSIGNED)) FROM {$wpdb->usermeta} WHERE meta_key = '_lx_aff_successful_orders'");
    $total_sales = (float) $wpdb->get_var("SELECT SUM(CAST(meta_value AS DECIMAL(15,2))) FROM {$wpdb->usermeta} WHERE meta_key = '_lx_aff_total_sales'");
    $total_balance = (float) $wpdb->get_var("SELECT SUM(CAST(meta_value AS DECIMAL(15,2))) FROM {$wpdb->usermeta} WHERE meta_key = '_lx_aff_balance'");

    // Search and Pagination
    $search = isset($_REQUEST['s']) ? sanitize_text_field($_REQUEST['s']) : '';
    $per_page = 20;
    $paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;

    $args = [
        'meta_query' => [
            'relation' => 'AND',
            [
                'key' => '_lx_aff_code',
                'compare' => 'EXISTS'
            ]
        ],
        'number' => $per_page,
        'offset' => ($paged - 1) * $per_page,
        'count_total' => true
    ];

    if (!empty($search)) {
        // Match either user profile fields OR referral code (_lx_aff_code), then paginate combined IDs.
        $by_profile = new WP_User_Query([
            'fields'         => 'ID',
            'number'         => -1,
            'search'         => '*' . $search . '*',
            'search_columns' => ['user_login', 'user_nicename', 'user_email', 'display_name'],
            'meta_query'     => [
                [
                    'key'     => '_lx_aff_code',
                    'compare' => 'EXISTS',
                ],
            ],
        ]);
        $by_code = new WP_User_Query([
            'fields'     => 'ID',
            'number'     => -1,
            'meta_query' => [
                [
                    'key'     => '_lx_aff_code',
                    'value'   => $search,
                    'compare' => 'LIKE',
                ],
            ],
        ]);
        $matched_ids = array_values(array_unique(array_merge(
            array_map('intval', (array) $by_profile->get_results()),
            array_map('intval', (array) $by_code->get_results())
        )));
        $args['include'] = !empty($matched_ids) ? $matched_ids : [0];
    }

    $user_query = new WP_User_Query($args);
    $users = $user_query->get_results();
    $total_users = $user_query->get_total();
    $total_pages = ceil($total_users / $per_page);
    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline"><?php _e('Thống kê thành viên Affiliate', 'lx-landing'); ?></h1>
        <hr class="wp-header-end">

        <!-- Summary Cards Layout -->
        <style type="text/css">
            .lx-aff-summary-cards {
                display: flex;
                flex-wrap: wrap;
                gap: 20px;
                margin-top: 20px;
                margin-bottom: 20px;
            }
            .lx-aff-card {
                flex: 1 1 200px;
                background: #fff;
                border: 1px solid #ccd0d4;
                border-radius: 6px;
                padding: 20px;
                box-shadow: 0 1px 3px rgba(0,0,0,0.05);
                display: flex;
                align-items: center;
                gap: 15px;
            }
            .lx-aff-card-icon {
                font-size: 32px;
                width: 50px;
                height: 50px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
            }
            .lx-aff-card-content {
                display: flex;
                flex-direction: column;
            }
            .lx-aff-card-val {
                font-size: 22px;
                font-weight: 800;
                color: #23282d;
                line-height: 1.2;
            }
            .lx-aff-card-lbl {
                font-size: 13px;
                color: #72777c;
                margin-top: 4px;
            }
            /* Colors for icons */
            .bg-blue { background: #e1f5fe; color: #0288d1; }
            .bg-emerald { background: #e8f5e9; color: #2e7d32; }
            .bg-orange { background: #fff3e0; color: #ef6c00; }
            .bg-purple { background: #f3e5f5; color: #6a1b9a; }
        </style>

        <div class="lx-aff-summary-cards">
            <div class="lx-aff-card">
                <div class="lx-aff-card-icon bg-blue">
                    <span class="dashicons dashicons-admin-links" style="font-size: 30px; width: 30px; height: 30px; line-height: 30px;"></span>
                </div>
                <div class="lx-aff-card-content">
                    <span class="lx-aff-card-val"><?php echo number_format($total_clicks); ?></span>
                    <span class="lx-aff-card-lbl"><?php _e('Tổng Click Liên Kết', 'lx-landing'); ?></span>
                </div>
            </div>

            <div class="lx-aff-card">
                <div class="lx-aff-card-icon bg-emerald">
                    <span class="dashicons dashicons-archive" style="font-size: 30px; width: 30px; height: 30px; line-height: 30px;"></span>
                </div>
                <div class="lx-aff-card-content">
                    <span class="lx-aff-card-val"><?php echo number_format($total_items); ?></span>
                    <span class="lx-aff-card-lbl"><?php _e('Tổng Số Lượng Sản Phẩm', 'lx-landing'); ?></span>
                </div>
            </div>

            <div class="lx-aff-card">
                <div class="lx-aff-card-icon bg-orange">
                    <span class="dashicons dashicons-cart" style="font-size: 30px; width: 30px; height: 30px; line-height: 30px;"></span>
                </div>
                <div class="lx-aff-card-content">
                    <span class="lx-aff-card-val"><?php echo number_format($total_orders); ?></span>
                    <span class="lx-aff-card-lbl"><?php _e('Đơn Hàng Giới Thiệu', 'lx-landing'); ?></span>
                </div>
            </div>

            <div class="lx-aff-card">
                <div class="lx-aff-card-icon bg-purple">
                    <span class="dashicons dashicons-chart-line" style="font-size: 30px; width: 30px; height: 30px; line-height: 30px;"></span>
                </div>
                <div class="lx-aff-card-content">
                    <span class="lx-aff-card-val"><?php echo number_format($total_sales, 0, ',', '.'); ?> đ</span>
                    <span class="lx-aff-card-lbl"><?php _e('Tổng Doanh Số Giới Thiệu', 'lx-landing'); ?></span>
                </div>
            </div>
        </div>

        <!-- Search Form -->
        <form method="get" style="margin-bottom: 15px;">
            <input type="hidden" name="page" value="lx-affiliate-stats" />
            <p class="search-box">
                <label class="screen-reader-text" for="post-search-input"><?php _e('Tìm kiếm thành viên', 'lx-landing'); ?>:</label>
                <input type="search" id="post-search-input" name="s" value="<?php echo esc_attr($search); ?>" />
                <input type="submit" id="search-submit" class="button" value="<?php _e('Tìm kiếm', 'lx-landing'); ?>" />
            </p>
        </form>

        <!-- List Table -->
        <table class="wp-list-table widefat fixed striped posts">
            <thead>
                <tr>
                    <th scope="col" class="manage-column column-user" style="width: 20%;"><?php _e('Tài khoản / Tên', 'lx-landing'); ?></th>
                    <th scope="col" class="manage-column column-code" style="width: 12%;"><?php _e('Mã AFF', 'lx-landing'); ?></th>
                    <th scope="col" class="manage-column column-orders"><?php _e('Tổng đơn', 'lx-landing'); ?></th>
                    <th scope="col" class="manage-column column-items"><?php _e('Tổng sản phẩm', 'lx-landing'); ?></th>
                    <th scope="col" class="manage-column column-regs"><?php _e('Số người đăng ký', 'lx-landing'); ?></th>
                    <th scope="col" class="manage-column column-sales" style="width: 15%;"><?php _e('Doanh số giới thiệu', 'lx-landing'); ?></th>
                    <th scope="col" class="manage-column column-balance" style="width: 15%;"><?php _e('Số dư hoa hồng', 'lx-landing'); ?></th>
                    <th scope="col" class="manage-column column-action" style="width: 12%;"><?php _e('Hành động', 'lx-landing'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($users)) : ?>
                    <tr>
                        <td colspan="8" style="text-align: center; padding: 20px; color: #777;">
                            <?php _e('Không tìm thấy thành viên affiliate nào.', 'lx-landing'); ?>
                        </td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($users as $user) : 
                        $user_id = $user->ID;
                        $ref_code = get_user_meta($user_id, '_lx_aff_code', true);
                        $orders = (int) get_user_meta($user_id, '_lx_aff_successful_orders', true);
                        $items_purchased = (int) get_user_meta($user_id, '_lx_aff_items_purchased', true);
                        $regs = (int) get_user_meta($user_id, '_lx_aff_register_count', true);
                        $sales = (float) get_user_meta($user_id, '_lx_aff_total_sales', true);
                        $balance = (float) get_user_meta($user_id, '_lx_aff_balance', true);
                        ?>
                        <?php
                        // Fetch WooCommerce billing details for detailed checkout-like info
                        $billing_phone = get_user_meta($user_id, 'billing_phone', true);
                        $billing_first_name = get_user_meta($user_id, 'billing_first_name', true);
                        $billing_last_name = get_user_meta($user_id, 'billing_last_name', true);
                        $billing_email = get_user_meta($user_id, 'billing_email', true) ?: $user->user_email;

                        $fullname = trim($billing_first_name . ' ' . $billing_last_name);
                        if (empty($fullname)) {
                            $fullname = $user->display_name;
                        }

                        $billing_address_1 = get_user_meta($user_id, 'billing_address_1', true);
                        $billing_address_2 = get_user_meta($user_id, 'billing_address_2', true);
                        $billing_city = get_user_meta($user_id, 'billing_city', true);
                        $billing_state = get_user_meta($user_id, 'billing_state', true);

                        $address_parts = [];
                        if (!empty($billing_address_1)) $address_parts[] = $billing_address_1;
                        if (!empty($billing_address_2)) $address_parts[] = $billing_address_2;
                        if (!empty($billing_city)) $address_parts[] = $billing_city;
                        if (!empty($billing_state)) $address_parts[] = $billing_state;
                        $full_address = implode(', ', $address_parts);
                        ?>
                        <tr>
                            <td>
                                <strong><a href="<?php echo get_edit_user_link($user_id); ?>" style="font-size: 14px;"><?php echo esc_html($fullname); ?></a></strong>
                                <span style="color: #666; font-weight: normal;">(<?php echo esc_html($user->user_login); ?>)</span><br>
                                <span style="display: block; margin-top: 4px; font-size: 12px; color: #666; line-height: 1.6;">
                                    <span class="dashicons dashicons-phone" style="font-size: 15px; width: 15px; height: 15px; vertical-align: middle; margin-right: 4px; color: #888;"></span><?php echo esc_html($billing_phone ?: __('Chưa có SĐT', 'lx-landing')); ?><br>
                                    <span class="dashicons dashicons-email" style="font-size: 15px; width: 15px; height: 15px; vertical-align: middle; margin-right: 4px; color: #888;"></span><?php echo esc_html($billing_email); ?>
                                    <?php if (!empty($full_address)) : ?>
                                        <br><span class="dashicons dashicons-admin-home" style="font-size: 15px; width: 15px; height: 15px; vertical-align: middle; margin-right: 4px; color: #888;"></span><span style="font-style: italic;"><?php echo esc_html($full_address); ?></span>
                                    <?php endif; ?>
                                </span>
                            </td>
                            <td>
                                <span style="display: inline-block; background: #fdf2f2; color: #d63638; border: 1px dashed #f8b4b4; padding: 4px 10px; border-radius: 6px; font-family: monospace; font-size: 13px; font-weight: 700;">
                                    <?php echo esc_html($ref_code); ?>
                                </span>
                            </td>
                            <td><?php echo number_format($orders); ?></td>
                            <td><?php echo number_format($items_purchased); ?></td>
                            <td><?php echo number_format($regs); ?></td>
                            <td><strong><?php echo number_format($sales, 0, ',', '.'); ?> đ</strong></td>
                            <td><strong style="color: #2ecc71;"><?php echo number_format($balance, 0, ',', '.'); ?> đ</strong></td>
                            <td>
                                <a href="<?php echo admin_url('admin.php?page=lx-affiliate-stats&user_id=' . $user_id); ?>" class="button button-small lx-view-transactions-btn" data-user-id="<?php echo $user_id; ?>">
                                    <?php _e('Giao dịch', 'lx-landing'); ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Pagination -->
        <?php if ($total_pages > 1) : ?>
            <div class="tablenav bottom">
                <div class="tablenav-pages">
                    <span class="displaying-num"><?php printf(__('%s thành viên', 'lx-landing'), number_format($total_users)); ?></span>
                    <span class="pagination-links">
                        <?php if ($paged > 1) : ?>
                            <a class="prev-page button" href="<?php echo add_query_arg('paged', $paged - 1); ?>">‹</a>
                        <?php endif; ?>
                        <span class="screen-reader-text"><?php _e('Trang hiện tại', 'lx-landing'); ?></span>
                        <span class="paging-input">
                            <span class="tablenav-paging-text"><?php echo $paged; ?> <?php _e('trên', 'lx-landing'); ?> <span class="total-pages"><?php echo $total_pages; ?></span></span>
                        </span>
                        <?php if ($paged < $total_pages) : ?>
                            <a class="next-page button" href="<?php echo add_query_arg('paged', $paged + 1); ?>">›</a>
                        <?php endif; ?>
                    </span>
                </div>
            </div>
        <?php endif; ?>

        <!-- AJAX Transactions Modal Markup -->
        <div id="lx-aff-transactions-modal" class="lx-aff-modal">
            <div class="lx-aff-modal-content">
                <div class="lx-aff-modal-loading">
                    <div class="lx-aff-spinner"></div>
                    <p><?php _e('Đang tải dữ liệu...', 'lx-landing'); ?></p>
                </div>
                <div class="lx-aff-modal-data"></div>
            </div>
        </div>

        <!-- Inline CSS for Admin Modal -->
        <style type="text/css">
            .lx-aff-modal {
                display: none;
                position: fixed;
                z-index: 99999;
                left: 0;
                top: 0;
                width: 100%;
                height: 100%;
                overflow: auto;
                background-color: rgba(0, 0, 0, 0.4);
                backdrop-filter: blur(4px);
                transition: opacity 0.3s ease;
            }
            .lx-aff-modal-content {
                background-color: #fff;
                margin: 5% auto;
                width: 85%;
                max-width: 900px;
                border-radius: 12px;
                box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
                border: 1px solid #e2e8f0;
                position: relative;
                overflow: hidden;
                animation: lxModalSlideIn 0.3s ease-out;
            }
            @keyframes lxModalSlideIn {
                from { transform: translateY(-30px); opacity: 0; }
                to { transform: translateY(0); opacity: 1; }
            }
            .lx-aff-modal-header {
                padding: 16px 24px;
                border-bottom: 1px solid #e2e8f0;
                display: flex;
                justify-content: space-between;
                align-items: center;
                background: #f8fafc;
            }
            .lx-aff-modal-header h2 {
                margin: 0;
                font-size: 18px;
                font-weight: 700;
                color: #1e293b;
                line-height: 1.4;
            }
            .lx-aff-modal-close-btn {
                background: none;
                border: none;
                font-size: 28px;
                font-weight: 600;
                color: #94a3b8;
                cursor: pointer;
                line-height: 1;
                padding: 0;
                transition: color 0.2s;
            }
            .lx-aff-modal-close-btn:hover {
                color: #ef4444;
            }
            .lx-aff-modal-body {
                padding: 24px;
                max-height: 480px;
                overflow-y: auto;
            }
            .lx-aff-modal-body::-webkit-scrollbar {
                width: 8px;
            }
            .lx-aff-modal-body::-webkit-scrollbar-track {
                background: #f1f5f9;
            }
            .lx-aff-modal-body::-webkit-scrollbar-thumb {
                background: #cbd5e1;
                border-radius: 4px;
            }
            .lx-aff-modal-body::-webkit-scrollbar-thumb:hover {
                background: #94a3b8;
            }
            .lx-aff-modal-loading {
                padding: 60px 40px;
                text-align: center;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
            }
            .lx-aff-spinner {
                border: 4px solid #f3f3f3;
                border-top: 4px solid #3b82f6;
                border-radius: 50%;
                width: 40px;
                height: 40px;
                animation: lx-spin 1s linear infinite;
                margin-bottom: 15px;
            }
            @keyframes lx-spin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }
            .lx-aff-table-wrapper {
                overflow-x: auto;
            }
            .lx-aff-modal-table {
                width: 100%;
                border-collapse: collapse;
                margin: 0;
                font-size: 14px;
            }
            .lx-aff-modal-table th, 
            .lx-aff-modal-table td {
                padding: 12px 16px;
                text-align: left;
                border-bottom: 1px solid #f1f5f9;
            }
            .lx-aff-modal-table th {
                background-color: #f8fafc;
                font-weight: 600;
                color: #475569;
            }
            .lx-aff-modal-table tr:hover {
                background-color: #f8fafc;
            }
            .lx-aff-modal-table td.tx-date {
                color: #64748b;
            }
            .lx-aff-modal-table td.tx-order a {
                color: #3b82f6;
                text-decoration: none;
                font-weight: 600;
            }
            .lx-aff-modal-table td.tx-order a:hover {
                text-decoration: underline;
            }
            .lx-aff-modal-table td.tx-user {
                font-weight: 500;
                color: #334155;
            }
            .lx-aff-modal-table td.tx-amount {
                color: #334155;
            }
            .lx-aff-empty-state {
                text-align: center;
                padding: 40px 20px;
            }
            .lx-aff-empty-state p {
                margin: 10px 0 0;
                font-size: 15px;
                color: #94a3b8;
            }
            .tx-badge {
                display: inline-block;
                padding: 3px 8px;
                border-radius: 4px;
                font-size: 11px;
                font-weight: 600;
                text-transform: uppercase;
            }
            .tx-badge.sale {
                background-color: #dcfce7;
                color: #15803d;
            }
        </style>

        <!-- Inline JS for Admin Modal AJAX Trigger -->
        <script type="text/javascript">
            jQuery(document).ready(function($) {
                var $modal = $('#lx-aff-transactions-modal');
                var $modalData = $modal.find('.lx-aff-modal-data');
                var $modalLoading = $modal.find('.lx-aff-modal-loading');

                // Intercept click on "Giao dịch"
                $(document).on('click', '.lx-view-transactions-btn', function(e) {
                    e.preventDefault();
                    var userId = $(this).data('user-id');
                    if (!userId) return;

                    $modalData.html('');
                    $modalLoading.show();
                    $modal.fadeIn(200);

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'lx_admin_get_aff_transactions',
                            user_id: userId
                        },
                        success: function(response) {
                            $modalLoading.hide();
                            if (response.success) {
                                $modalData.html(response.data);
                            } else {
                                $modalData.html('<div class="lx-aff-modal-header"><h2>Lỗi</h2><button type="button" class="lx-aff-modal-close-btn">&times;</button></div><div class="lx-aff-modal-body"><p style="color:red; text-align:center;">' + response.data + '</p></div>');
                            }
                        },
                        error: function() {
                            $modalLoading.hide();
                            $modalData.html('<div class="lx-aff-modal-header"><h2>Lỗi</h2><button type="button" class="lx-aff-modal-close-btn">&times;</button></div><div class="lx-aff-modal-body"><p style="color:red; text-align:center;">Đã có lỗi xảy ra kết nối đến máy chủ.</p></div>');
                        }
                    });
                });

                // Close button trigger
                $(document).on('click', '.lx-aff-modal-close-btn', function() {
                    $modal.fadeOut(200);
                });

                // Window click outside modal to close
                $(window).on('click', function(e) {
                    if ($(e.target).is($modal)) {
                        $modal.fadeOut(200);
                    }
                });
            });
        </script>
    </div>
    <?php
}

/**
 * Render referral code input inside Checkout Order Review when Affiliate is enabled.
 */
function lx_aff_render_checkout_referral_row() {
    if (!lx_is_affiliate_enabled() || !function_exists('WC') || !WC()->cart) {
        return;
    }

    $current_user_id = get_current_user_id();
    $prefill_code    = '';

    if (isset($_POST['lx_aff_ref_code'])) {
        $prefill_code = sanitize_text_field(wp_unslash($_POST['lx_aff_ref_code']));
    } elseif (isset($_POST['post_data'])) {
        $parsed = [];
        parse_str((string) wp_unslash($_POST['post_data']), $parsed);
        if (isset($parsed['lx_aff_ref_code'])) {
            $prefill_code = sanitize_text_field($parsed['lx_aff_ref_code']);
        }
    } elseif (WC()->session && WC()->session->get('lx_checkout_ref_code') !== null) {
        $prefill_code = (string) WC()->session->get('lx_checkout_ref_code');
    } else {
        $ref_id = $current_user_id > 0 ? (int) get_user_meta($current_user_id, '_lx_referred_by', true) : 0;
        if (!$ref_id && isset($_COOKIE['lx_referred_by'])) {
            $ref_id = (int) $_COOKIE['lx_referred_by'];
        }
        if ($ref_id > 0 && $ref_id !== $current_user_id) {
            $prefill_code = (string) get_user_meta($ref_id, '_lx_aff_code', true);
        }
    }

    $prefill_code   = trim($prefill_code);
    $applied_label  = '';
    if ($prefill_code !== '') {
        $resolved = lx_aff_resolve_referrer_from_code($prefill_code, $current_user_id);
        if ($resolved instanceof WP_User) {
            $applied_label = __('Đã áp dụng mã giới thiệu của ', 'lx-landing') . $resolved->display_name;
        }
    }
    ?>
    <tr class="lx_checkout_aff_row">
        <td colspan="2">
            <div class="lx_checkout_aff_wrapper">
                <label for="lx_checkout_ref_code"><?php echo htmlspecialchars(__('Mã giới thiệu', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></label>
                <div class="lx_checkout_aff_form">
                    <input type="text"
                           id="lx_checkout_ref_code"
                           name="lx_aff_ref_code"
                           value="<?php echo htmlspecialchars($prefill_code, ENT_QUOTES, 'UTF-8'); ?>"
                           placeholder="<?php echo htmlspecialchars(__('Nhập mã giới thiệu (nếu có)', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>"
                           autocomplete="off" />
                    <button type="button" class="button" id="lx_apply_checkout_ref_btn">
                        <?php echo htmlspecialchars(__('Áp dụng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                    </button>
                </div>
                <div class="lx_checkout_aff_feedback<?php echo $applied_label !== '' ? ' is-success' : ''; ?>" aria-live="polite">
                    <?php if ($applied_label !== '') : ?>
                        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                        <span><?php echo htmlspecialchars($applied_label, ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </td>
    </tr>
    <?php
}
add_action('woocommerce_review_order_before_order_total', 'lx_aff_render_checkout_referral_row', 15);

/**
 * Validate and store Checkout referral code via AJAX.
 */
function lx_aff_ajax_apply_checkout_ref_code() {
    check_ajax_referer('lx_checkout_ref_nonce', 'security');

    if (!lx_is_affiliate_enabled()) {
        wp_send_json_error(['message' => __('Chương trình Affiliate hiện đang tắt.', 'lx-landing')]);
    }

    $code = isset($_POST['ref_code']) ? sanitize_text_field(wp_unslash($_POST['ref_code'])) : '';
    $code = trim($code);

    if ($code === '') {
        if (function_exists('WC') && WC()->session) {
            WC()->session->set('lx_checkout_ref_code', '');
        }
        wp_send_json_success(['message' => '', 'code' => '']);
    }

    $resolved = lx_aff_resolve_referrer_from_code($code, get_current_user_id());
    if (is_wp_error($resolved)) {
        if (function_exists('WC') && WC()->session) {
            WC()->session->set('lx_checkout_ref_code', '');
        }
        wp_send_json_error(['message' => $resolved->get_error_message()]);
    }

    $canonical_code = (string) get_user_meta($resolved->ID, '_lx_aff_code', true);
    if ($canonical_code === '') {
        $canonical_code = $code;
    }

    if (function_exists('WC') && WC()->session) {
        WC()->session->set('lx_checkout_ref_code', $canonical_code);
    }

    wp_send_json_success([
        'code'    => $canonical_code,
        'message' => __('Đã áp dụng mã giới thiệu của ', 'lx-landing') . $resolved->display_name,
    ]);
}
add_action('wp_ajax_lx_apply_checkout_ref_code', 'lx_aff_ajax_apply_checkout_ref_code');
add_action('wp_ajax_nopriv_lx_apply_checkout_ref_code', 'lx_aff_ajax_apply_checkout_ref_code');

/**
 * Inline JS on Checkout page for applying and validating the Affiliate referral code.
 */
function lx_aff_checkout_referral_script() {
    if (!lx_is_affiliate_enabled() || !function_exists('is_checkout') || !is_checkout() || is_wc_endpoint_url('order-received')) {
        return;
    }

    $nonce = wp_create_nonce('lx_checkout_ref_nonce');
    $ajax_url = admin_url('admin-ajax.php');
    ?>
    <script type="text/javascript">
    jQuery(document).ready(function($) {
        var affAjaxUrl = <?php echo wp_json_encode($ajax_url); ?>;
        var affNonce   = <?php echo wp_json_encode($nonce); ?>;

        function setRefFeedback(type, msg) {
            var $box = $('.lx_checkout_aff_feedback');
            if (!$box.length) return;
            $box.removeClass('is-success is-error').empty();
            if (!msg) return;
            if (type === 'success') {
                $box.addClass('is-success').append('<i class="fa-solid fa-circle-check" aria-hidden="true"></i> ');
            } else {
                $box.addClass('is-error').append('<i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> ');
            }
            $box.append($('<span></span>').text(msg));
        }

        function applyCheckoutRefCode() {
            var $input = $('#lx_checkout_ref_code');
            var $btn   = $('#lx_apply_checkout_ref_btn');
            if (!$input.length) return;

            var code = $.trim($input.val() || '');
            $btn.prop('disabled', true);

            $.ajax({
                url: affAjaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'lx_apply_checkout_ref_code',
                    security: affNonce,
                    ref_code: code
                },
                success: function(res) {
                    if (res && res.success) {
                        if (res.data && typeof res.data.code === 'string') {
                            $input.val(res.data.code);
                        }
                        setRefFeedback('success', (res.data && res.data.message) ? res.data.message : '');
                    } else {
                        $input.val('');
                        var errMsg = (res && res.data && res.data.message) ? res.data.message : 'Mã giới thiệu không hợp lệ.';
                        setRefFeedback('error', errMsg);
                    }
                },
                error: function() {
                    setRefFeedback('error', 'Không thể kiểm tra mã giới thiệu, vui lòng thử lại.');
                },
                complete: function() {
                    $btn.prop('disabled', false);
                }
            });
        }

        $(document).on('click', '#lx_apply_checkout_ref_btn', function(e) {
            e.preventDefault();
            applyCheckoutRefCode();
        });

        $(document).on('keydown', '#lx_checkout_ref_code', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                applyCheckoutRefCode();
            }
        });
    });
    </script>
    <?php
}
add_action('wp_footer', 'lx_aff_checkout_referral_script', 95);
