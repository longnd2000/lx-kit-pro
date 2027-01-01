<?php
/**
 * LX Woo My Account Hooks
 * 
 * Custom layout and content for the WooCommerce My Account page.
 * 
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Remove default page title on My Account
 */
add_filter('woocommerce_show_page_title', function($show) {
    if (is_account_page()) {
        return false;
    }
    return $show;
});

/**
 * The wrappers for My Account layout have been moved to 
 * /woocommerce/myaccount/my-account.php to ensure consistency
 * across all endpoints (Dashboard, Orders, etc.)
 */

/**
 * Custom Dashboard Content
 * Replace the default welcome message with a premium dashboard.
 */
add_action('init', function() {
    remove_action('woocommerce_account_dashboard', 'woocommerce_account_dashboard');
});

function lx_woo_custom_account_dashboard() {
    $current_user = wp_get_current_user();
    $user_id = $current_user->ID;
    $total_spent = 0;
    
    if ( class_exists( 'LX_Wallet_Core' ) ) {
        $total_spent = LX_Wallet_Core::get_user_total_spent( $user_id );
        $rank = LX_Wallet_Core::get_user_shopping_rank( $user_id );
    } else {
        if ( class_exists( 'WC_Customer' ) ) {
            $customer = new WC_Customer( $user_id );
            $total_spent = $customer ? floatval( $customer->get_total_spent() ) : 0;
        }
        if ( $total_spent >= 10000000 ) {
            $rank = array( 'id' => 'diamond', 'name' => 'Kim Cương', 'class' => 'lx-rank-diamond' );
        } elseif ( $total_spent >= 5000000 ) {
            $rank = array( 'id' => 'gold', 'name' => 'Vàng', 'class' => 'lx-rank-gold' );
        } elseif ( $total_spent >= 1000000 ) {
            $rank = array( 'id' => 'silver', 'name' => 'Bạc', 'class' => 'lx-rank-silver' );
        } else {
            $rank = array( 'id' => 'bronze', 'name' => 'Đồng', 'class' => 'lx-rank-bronze' );
        }
    }

    $next_rank_name = '';
    $needed = 0;
    $percent = 0;
    
    if ( $rank['id'] === 'bronze' ) {
        $next_rank_name = 'Bạc';
        $needed = 1000000 - $total_spent;
        $percent = ( $total_spent / 1000000 ) * 33.33;
    } elseif ( $rank['id'] === 'silver' ) {
        $next_rank_name = 'Vàng';
        $needed = 5000000 - $total_spent;
        $percent = 33.33 + ( ( $total_spent - 1000000 ) / 4000000 ) * 33.33;
    } elseif ( $rank['id'] === 'gold' ) {
        $next_rank_name = 'Kim Cương';
        $needed = 10000000 - $total_spent;
        $percent = 66.66 + ( ( $total_spent - 5000000 ) / 5000000 ) * 33.34;
    } else { // diamond
        $next_rank_name = '';
        $needed = 0;
        $percent = 100;
    }
    
    $percent = min( max( $percent, 0 ), 100 );
    
    // START EMAIL VERIFICATION BANNER
    $is_email_verified = get_user_meta( $current_user->ID, 'lx_email_verified', true );
    if ( ! $is_email_verified ) :
    ?>
    <div class="lx-email-verification-banner" id="lx_email_verify_banner">
        <div class="lx-verify-content">
            <i class="fa-solid fa-triangle-exclamation"></i>
            <span><?php _e('Tài khoản của bạn chưa xác thực email. Vui lòng xác thực để nhận các thông báo và ưu đãi quan trọng.', 'lx-landing'); ?></span>
        </div>
        <button type="button" id="lx_btn_trigger_verify" class="lx-btn-verify"><?php _e('Xác nhận ngay', 'lx-landing'); ?></button>
    </div>
    
    <div id="lx_email_verify_popup" class="lx-verify-popup-overlay" style="display: none;">
        <div class="lx-verify-popup-box">
            <div class="lx-verify-popup-close" id="lx_btn_close_verify"><i class="fa-solid fa-xmark"></i></div>
            <div class="lx-verify-icon-top"><i class="fa-regular fa-envelope-open"></i></div>
            <h3><?php _e('Xác thực Email', 'lx-landing'); ?></h3>
            <p class="lx-verify-desc"><?php _e('Vui lòng nhập mã gồm 6 chữ số vừa được gửi đến email:', 'lx-landing'); ?> <br><strong><?php echo esc_html($current_user->user_email); ?></strong></p>
            
            <div class="lx-verify-inputs-wrap" id="lx_verify_inputs_wrap">
                <input type="text" class="lx-verify-digit" maxlength="1" pattern="\d*" autocomplete="one-time-code">
                <input type="text" class="lx-verify-digit" maxlength="1" pattern="\d*">
                <input type="text" class="lx-verify-digit" maxlength="1" pattern="\d*">
                <input type="text" class="lx-verify-digit" maxlength="1" pattern="\d*">
                <input type="text" class="lx-verify-digit" maxlength="1" pattern="\d*">
                <input type="text" class="lx-verify-digit" maxlength="1" pattern="\d*">
            </div>
            <div class="lx-verify-countdown-wrap" id="lx_verify_countdown_wrap">
                <span class="lx-verify-countdown-badge">
                    <i class="fa-regular fa-clock" aria-hidden="true"></i>
                    <span id="lx_verify_countdown_text"><?php _e('Mã có hiệu lực trong', 'lx-landing'); ?> <strong id="lx_verify_countdown_sec">60s</strong></span>
                </span>
            </div>
            <div class="lx-verify-error" id="lx_verify_error_msg" style="display:none;"></div>
            
            <button type="button" id="lx_btn_submit_verify" class="lx-btn-submit-verify" disabled><?php _e('Xác minh', 'lx-landing'); ?></button>
            <p class="lx-verify-resend" id="lx_verify_resend_wrap" style="display:none;"><?php _e('Hết thời gian?', 'lx-landing'); ?> <a href="#" id="lx_btn_resend_verify"><?php _e('Gửi lại mã', 'lx-landing'); ?></a></p>
        </div>
    </div>
    <?php endif;
    // END EMAIL VERIFICATION BANNER
    ?>
    
    <div class="lx_account_dashboard">
        <div class="lx_dashboard_header">
            <div class="lx_user_info">
                <div class="lx_user_avatar">
                    <?php echo get_avatar($current_user->ID, 80); ?>
                </div>
                <div class="lx_user_text">
                    <h2 class="lx-shopee-welcome-title">
                        <span><?php echo __('Xin chào,', 'lx-landing') . ' ' . esc_html($current_user->display_name) . '!'; ?></span>
                        <?php $lx_loyalty_enabled = function_exists('lx_get_field') ? lx_get_field('lx_woo_enable_loyalty', 'option') : (function_exists('get_field') ? get_field('lx_woo_enable_loyalty', 'option') : get_option('options_lx_woo_enable_loyalty', 0)); ?>
                        <?php if ( $lx_loyalty_enabled ) : ?>
                            <span class="lx-shopee-small-badge <?php echo esc_attr($rank['class']); ?>"><?php echo esc_html($rank['name']); ?></span>
                        <?php endif; ?>
                    </h2>
                    <p><?php _e('Quản lý đơn hàng và thông tin tài khoản của bạn.', 'lx-landing'); ?></p>
                </div>
            </div>
        </div>

        <!-- Shopee Loyalty Member Card -->
        <?php if ( $lx_loyalty_enabled ) : ?>
        <div class="lx-shopee-loyalty-container <?php echo esc_attr($rank['class']); ?>">
            <div class="lx-shopee-loyalty-card">
                <div class="lx-shopee-card-header">
                    <div class="lx-shopee-tier-info">
                        <span class="lx-shopee-tier-label"><?php _e('Hạng thành viên mua sắm', 'lx-landing'); ?></span>
                        <h3 class="lx-shopee-tier-name">
                            <span><?php echo esc_html($rank['name']); ?></span>
                        </h3>
                    </div>
                    <div class="lx-shopee-spend-summary">
                        <span class="lx-shopee-spend-label"><?php _e('Đã chi tiêu tích lũy', 'lx-landing'); ?></span>
                        <span class="lx-shopee-spend-amount"><?php echo number_format($total_spent, 0, ',', '.') . ' ' . get_woocommerce_currency_symbol(); ?></span>
                    </div>
                </div>

                <div class="lx-shopee-progress-section">
                    <div class="lx-shopee-progress-bar-wrapper">
                        <div class="lx-shopee-progress-bar-track">
                            <div class="lx-shopee-progress-bar-fill" style="width: <?php echo esc_attr( number_format( $percent, 2, '.', '' ) ); ?>%;"></div>
                        </div>
                        <!-- Milestones -->
                        <div class="lx-shopee-milestone lx-shopee-milestone-0 <?php echo $total_spent >= 0 ? 'achieved' : ''; ?>">
                            <div class="lx-shopee-milestone-dot"></div>
                            <div class="lx-shopee-milestone-label"><?php _e('Đồng', 'lx-landing'); ?></div>
                        </div>
                        <div class="lx-shopee-milestone lx-shopee-milestone-33 <?php echo $total_spent >= 1000000 ? 'achieved' : ''; ?>">
                            <div class="lx-shopee-milestone-dot"></div>
                            <div class="lx-shopee-milestone-label"><?php _e('Bạc (1Tr)', 'lx-landing'); ?></div>
                        </div>
                        <div class="lx-shopee-milestone lx-shopee-milestone-66 <?php echo $total_spent >= 5000000 ? 'achieved' : ''; ?>">
                            <div class="lx-shopee-milestone-dot"></div>
                            <div class="lx-shopee-milestone-label"><?php _e('Vàng (5Tr)', 'lx-landing'); ?></div>
                        </div>
                        <div class="lx-shopee-milestone lx-shopee-milestone-100 <?php echo $total_spent >= 10000000 ? 'achieved' : ''; ?>">
                            <div class="lx-shopee-milestone-dot"></div>
                            <div class="lx-shopee-milestone-label"><?php _e('K.Cương (10Tr)', 'lx-landing'); ?></div>
                        </div>
                    </div>
                </div>

                <div class="lx-shopee-card-footer">

                    <p class="lx-shopee-next-tier-msg">
                        <?php if ($rank['id'] === 'diamond') : ?>
                            <strong><?php _e('Bạn đã đạt hạng thành viên cao nhất (Kim Cương).', 'lx-landing'); ?></strong>
                        <?php else : ?>
                            <?php printf(__('Chi tiêu thêm <strong>%s</strong> để lên hạng <strong>%s</strong>.', 'lx-landing'), number_format($needed, 0, ',', '.') . ' ' . get_woocommerce_currency_symbol(), $next_rank_name); ?>
                        <?php endif; ?>
                    </p>
                    <p class="lx-shopee-loyalty-desc">
                        <?php _e('Tính theo tổng đơn mua hàng hoàn thành (không gồm nạp/rút ví).', 'lx-landing'); ?>
                    </p>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="lx_dashboard_cards">
            <?php
            $menu_items = function_exists('wc_get_account_menu_items') ? wc_get_account_menu_items() : array();
            $dashboard_cards = array();

            if (isset($menu_items['orders'])) {
                $dashboard_cards[] = array(
                    'url'   => wc_get_endpoint_url('orders'),
                    'icon'  => 'fa-solid fa-box-open',
                    'title' => __('Đơn hàng', 'lx-landing'),
                    'desc'  => __('Xem lịch sử mua hàng', 'lx-landing'),
                    'class' => '',
                );
            }

            if (isset($menu_items['lx-wallet'])) {
                $dashboard_cards[] = array(
                    'url'   => wc_get_endpoint_url('lx-wallet'),
                    'icon'  => 'fa-solid fa-wallet',
                    'title' => __('Ví của tôi', 'lx-landing'),
                    'desc'  => __('Quản lý số dư & nạp rút', 'lx-landing'),
                    'class' => '',
                );
            }

            if (isset($menu_items['edit-account'])) {
                $dashboard_cards[] = array(
                    'url'   => wc_get_endpoint_url('edit-account'),
                    'icon'  => 'fa-solid fa-user-gear',
                    'title' => __('Tài khoản', 'lx-landing'),
                    'desc'  => __('Cập nhật thông tin cá nhân', 'lx-landing'),
                    'class' => '',
                );
            }

            if (isset($menu_items['change-password'])) {
                $dashboard_cards[] = array(
                    'url'   => wc_get_endpoint_url('change-password'),
                    'icon'  => 'fa-solid fa-lock',
                    'title' => __('Đổi mật khẩu', 'lx-landing'),
                    'desc'  => __('Thay đổi mật khẩu bảo mật', 'lx-landing'),
                    'class' => '',
                );
            }

            if (isset($menu_items['affiliate'])) {
                $dashboard_cards[] = array(
                    'url'   => wc_get_endpoint_url('affiliate'),
                    'icon'  => 'fa-solid fa-share-nodes',
                    'title' => __('Chương trình AFF', 'lx-landing'),
                    'desc'  => __('Theo dõi hoa hồng & mã giới thiệu', 'lx-landing'),
                    'class' => '',
                );
            }

            if (isset($menu_items['support-tickets']) && function_exists('lx_woo_is_tickets_enabled') && lx_woo_is_tickets_enabled()) {
                $dashboard_cards[] = array(
                    'url'   => wc_get_endpoint_url('support-tickets'),
                    'icon'  => 'fa-solid fa-comments',
                    'title' => __('Hỗ trợ Ticket', 'lx-landing'),
                    'desc'  => __('Gửi & theo dõi yêu cầu', 'lx-landing'),
                    'class' => '',
                );
            }

            $dashboard_cards[] = array(
                'url'   => wp_logout_url(get_permalink(get_option('woocommerce_myaccount_page_id'))),
                'icon'  => 'fa-solid fa-right-from-bracket',
                'title' => __('Đăng xuất', 'lx-landing'),
                'desc'  => __('Đăng xuất khỏi hệ thống', 'lx-landing'),
                'class' => 'logout',
            );

            foreach ($dashboard_cards as $card) :
                $card_cls = 'lx_dashboard_card' . (!empty($card['class']) ? ' ' . $card['class'] : '');
                ?>
                <a href="<?php echo htmlspecialchars($card['url'], ENT_QUOTES, 'UTF-8'); ?>" class="<?php echo htmlspecialchars($card_cls, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="lx_card_icon"><i class="<?php echo htmlspecialchars($card['icon'], ENT_QUOTES, 'UTF-8'); ?>" aria-hidden="true"></i></div>
                    <div class="lx_card_content">
                        <h3><?php echo htmlspecialchars($card['title'], ENT_QUOTES, 'UTF-8'); ?></h3>
                        <p><?php echo htmlspecialchars($card['desc'], ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}
add_action('woocommerce_account_dashboard', 'lx_woo_custom_account_dashboard', 5);

/**
 * Change Order Date Format to d/m/Y in View Order Page
 */
add_filter('woocommerce_date_format', function($format) {
    if (is_account_page() && is_wc_endpoint_url('view-order')) {
        return 'd/m/Y';
    }
    return $format;
}, 100);

/**
 * Add status slug class to order status mark in View Order Page
 */
add_filter('woocommerce_order_details_status', function($status_text, $order) {
    if (!$order instanceof WC_Order) {
        return $status_text;
    }
    $status_slug = $order->get_status();
    if (strpos($status_text, 'status-' . $status_slug) === false) {
        $status_text = str_replace(
            'class="order-status"',
            'class="order-status status-' . esc_attr($status_slug) . '"',
            $status_text
        );
        $status_text = str_replace(
            "class='order-status'",
            "class='order-status status-" . esc_attr($status_slug) . "'",
            $status_text
        );
    }
    return $status_text;
}, 20, 2);

/**
 * Validate registration passwords match
 */
add_action('woocommerce_register_post', function($username, $email, $errors) {
    if (isset($_POST['password']) && isset($_POST['password_confirm']) && $_POST['password'] !== $_POST['password_confirm']) {
        $errors->add('password_mismatch', __('<strong>Lỗi:</strong> Mật khẩu xác nhận không khớp.', 'lx-landing'));
    }
}, 10, 3);

/**
 * Prevent auto-login after registration and show success message
 */
add_filter('woocommerce_registration_auth_new_customer', 'lx_disable_auto_login_after_reg', 10, 1);
function lx_disable_auto_login_after_reg($auth) {
    if (isset($_POST['register'])) {
        return false;
    }
    return $auth;
}

/**
 * Tùy chỉnh URL chuyển hướng sau khi đăng ký để hiển thị đúng 1 thông báo và clear form
 */
add_filter('woocommerce_registration_redirect', 'lx_custom_registration_redirect', 99, 1);
function lx_custom_registration_redirect($redirect) {
    if (isset($_POST['register'])) {
        // Xóa thông báo mặc định của WooCommerce
        wc_clear_notices();
        // Thêm thông báo tùy chỉnh duy nhất
        wc_add_notice(__('Đăng ký tài khoản thành công! Vui lòng đăng nhập để tiếp tục.', 'lx-landing'), 'success');
        // Clear POST để đảm bảo form trống nếu không redirect
        $_POST = array();
        // Chuyển hướng về trang tài khoản sạch (bỏ qua referer có thể chứa query string)
        return wc_get_page_permalink('myaccount');
    }
    return $redirect;
}

/**
 * Tùy chỉnh các mục trên menu trang Tài khoản (My Account)
 */
function lx_customize_my_account_menus($items) {
    unset($items['edit-address']); // Ẩn menu Địa chỉ
    unset($items['downloads']);    // Ẩn menu Tải xuống
    
    $new_items = array();
    foreach ($items as $key => $item) {
        $new_items[$key] = $item;
    }
    if (!function_exists('lx_woo_is_tickets_enabled') || !lx_woo_is_tickets_enabled()) {
        unset($new_items['support-tickets']);
    }
    return $new_items;
}
add_filter('woocommerce_account_menu_items', 'lx_customize_my_account_menus', 999);

/**
 * Override global password reset blocking for WooCommerce lost password requests.
 */
add_filter('allow_password_reset', function($allow, $user_id) {
    if (
        (function_exists('is_lost_password_page') && is_lost_password_page()) ||
        isset($_POST['woocommerce-lost-password-nonce']) ||
        (isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], 'lost-password') !== false)
    ) {
        return true;
    }
    return $allow;
}, 9999, 2);

/**
 * Remove registration privacy policy text from WooCommerce register form
 */
remove_action('woocommerce_register_form', 'wc_registration_privacy_policy_text', 20);

/**
 * Add Change Password Endpoint to My Account
 */
add_action('init', function() {
    add_rewrite_endpoint('change-password', EP_ROOT | EP_PAGES);
    
    // Tự động flush rewrite rules 1 lần để tránh lỗi 404
    if (!get_option('lx_flushed_change_password_endpoint')) {
        flush_rewrite_rules(false);
        update_option('lx_flushed_change_password_endpoint', 1);
    }
});

// Đăng ký query var cho WooCommerce endpoint
add_filter('woocommerce_get_query_vars', function($vars) {
    $vars['change-password'] = 'change-password';
    return $vars;
});

add_filter('woocommerce_account_menu_items', function($items) {
    // Insert 'change-password' right after 'edit-account'
    $new_items = array();
    foreach ($items as $key => $item) {
        $new_items[$key] = $item;
        if ($key === 'edit-account') {
            $new_items['change-password'] = __('Đổi mật khẩu', 'lx-landing');
        }
    }
    return $new_items;
}, 100);

add_action('woocommerce_account_change-password_endpoint', function() {
    echo '<h2 class="lx-account-section-title">' . esc_html__('Đổi mật khẩu', 'lx-landing') . '</h2>';
    // We reuse the standard edit-account template, but CSS will hide non-password fields
    wc_get_template('myaccount/form-edit-account.php', array(
        'user' => wp_get_current_user()
    ));
});



/**
 * Handle password change manually on change-password endpoint to bypass general account validation
 */
add_action( 'template_redirect', function() {
    global $wp;
    if ( isset( $wp->query_vars['change-password'] ) && isset( $_POST['action'] ) && 'save_account_details' === $_POST['action'] ) {
        
        // Remove action so WooCommerce core does not process it
        unset( $_POST['action'] );
        
        $nonce_value = wc_get_var( $_REQUEST['save-account-details-nonce'], wc_get_var( $_REQUEST['_wpnonce'], '' ) );
        if ( ! wp_verify_nonce( $nonce_value, 'save_account_details' ) ) {
            return;
        }

        $user_id = get_current_user_id();
        if ( $user_id <= 0 ) return;
        
        $pass_cur = ! empty( $_POST['password_current'] ) ? $_POST['password_current'] : '';
        $pass1    = ! empty( $_POST['password_1'] ) ? $_POST['password_1'] : '';
        $pass2    = ! empty( $_POST['password_2'] ) ? $_POST['password_2'] : '';
        
        $user = get_user_by( 'id', $user_id );
        
        if ( ! empty( $pass1 ) && empty( $pass_cur ) ) {
            wc_add_notice( __( 'Vui lòng nhập mật khẩu hiện tại.', 'lx-landing' ), 'error' );
        } elseif ( ! empty( $pass_cur ) && empty( $pass1 ) ) {
            wc_add_notice( __( 'Vui lòng nhập mật khẩu mới.', 'lx-landing' ), 'error' );
        } elseif ( ! empty( $pass1 ) && empty( $pass2 ) ) {
            wc_add_notice( __( 'Vui lòng xác nhận lại mật khẩu mới.', 'lx-landing' ), 'error' );
        } elseif ( ! empty( $pass1 ) && ! empty( $pass_cur ) ) {
            if ( ! wp_check_password( $pass_cur, $user->user_pass, $user->ID ) ) {
                wc_add_notice( __( 'Mật khẩu hiện tại không chính xác.', 'lx-landing' ), 'error' );
            } elseif ( $pass1 !== $pass2 ) {
                wc_add_notice( __( 'Mật khẩu mới không khớp.', 'lx-landing' ), 'error' );
            } else {
                wp_set_password( $pass1, $user->ID );
                wp_set_auth_cookie( $user->ID, true );
                wc_add_notice( __( 'Mật khẩu đã được thay đổi thành công.', 'lx-landing' ) );
                wp_safe_redirect( wc_get_endpoint_url( 'change-password' ) );
                exit;
            }
        } elseif ( empty( $pass_cur ) && empty( $pass1 ) && empty( $pass2 ) ) {
            wc_add_notice( __( 'Vui lòng nhập đầy đủ thông tin mật khẩu.', 'lx-landing' ), 'error' );
        }
    }
}, 9 );

/**
 * Hiển thị toàn bộ các trường Billing (giống y hệt checkout) trên trang Tài khoản
 */
add_action( 'woocommerce_edit_account_form', function() {
    global $wp;
    if ( isset( $wp->query_vars['change-password'] ) ) return;

    $user_id = get_current_user_id();
    // Lấy các trường từ checkout (sẽ bao gồm custom fields, email, phone)
    $fields = WC()->checkout()->get_checkout_fields( 'billing' );

    echo '<div class="lx-checkout-fields-wrapper">';
    echo '<h3 class="lx-account-section-title">' . __( 'Thông tin tài khoản', 'lx-landing' ) . '</h3>';

    foreach ( $fields as $key => $field ) {
        // Lấy giá trị hiện tại từ user meta
        $field['value'] = get_user_meta( $user_id, $key, true );
        
        // Nếu là email, thử lấy từ wp_users nếu rỗng
        if ( $key === 'billing_email' && empty( $field['value'] ) ) {
            $user = get_user_by( 'id', $user_id );
            $field['value'] = $user->user_email;
        }
        
        // Nếu là first_name, last_name, lấy từ user nếu rỗng
        if ( $key === 'billing_first_name' && empty( $field['value'] ) ) {
            $user = get_user_by( 'id', $user_id );
            $field['value'] = $user->first_name;
        }
        if ( $key === 'billing_last_name' && empty( $field['value'] ) ) {
            $user = get_user_by( 'id', $user_id );
            $field['value'] = $user->last_name;
        }

        woocommerce_form_field( $key, $field, $field['value'] );
    }
    echo '</div>';
    echo '<div class="clear"></div>';
} );

/**
 * Ánh xạ dữ liệu từ form checkout vào form edit-account mặc định
 */
add_action( 'template_redirect', function() {
    global $wp;
    if ( isset( $wp->query_vars['edit-account'] ) && isset( $_POST['action'] ) && 'save_account_details' === $_POST['action'] ) {
        // Ánh xạ Họ và Tên từ field tuỳ chỉnh (billing_first_name) sang account_first_name và account_last_name
        if ( isset( $_POST['billing_first_name'] ) ) {
            $full_name = trim( wc_clean( wp_unslash( $_POST['billing_first_name'] ) ) );
            $name_parts = explode( ' ', $full_name );
            
            if ( count( $name_parts ) > 1 ) {
                $_POST['account_last_name'] = array_shift( $name_parts ); // Họ
                $_POST['account_first_name'] = implode( ' ', $name_parts ); // Tên
            } else {
                $_POST['account_first_name'] = $full_name;
                $_POST['account_last_name'] = '-'; // Không được rỗng
            }
            
            // Set lại billing_last_name để hàm lưu meta hoạt động đúng
            $_POST['billing_last_name'] = $_POST['account_last_name'];
        }

        if ( isset( $_POST['billing_email'] ) ) {
            $_POST['account_email'] = $_POST['billing_email'];
        }
        
        // Tên hiển thị (nếu trống)
        if ( empty( $_POST['account_display_name'] ) ) {
            $_POST['account_display_name'] = trim( (isset($_POST['account_last_name']) && $_POST['account_last_name'] !== '-' ? $_POST['account_last_name'] : '') . ' ' . (isset($_POST['account_first_name']) ? $_POST['account_first_name'] : '') );
            if ( empty( trim( $_POST['account_display_name'] ) ) ) {
                $user = wp_get_current_user();
                $_POST['account_display_name'] = $user->display_name;
            }
        }
    }
}, 9 );

/**
 * Lưu các trường custom từ Checkout khi submit form Tài khoản
 */
add_action( 'woocommerce_save_account_details', function( $user_id ) {
    $fields = WC()->checkout()->get_checkout_fields( 'billing' );

    foreach ( $fields as $key => $field ) {
        if ( isset( $_POST[ $key ] ) ) {
            update_user_meta( $user_id, $key, wc_clean( $_POST[ $key ] ) );
        }
    }
} );

/**
 * Validate các trường từ Checkout nếu bắt buộc
 */
add_action( 'woocommerce_save_account_details_errors', function( $args, $user ) {
    global $wp;
    if ( isset( $wp->query_vars['change-password'] ) ) return;

    $fields = WC()->checkout()->get_checkout_fields( 'billing' );
    
    foreach ( $fields as $key => $field ) {
        // Skip default ones because WooCommerce already validates them
        if ( in_array( $key, array( 'billing_first_name', 'billing_last_name', 'billing_email' ) ) ) {
            continue;
        }

        if ( isset( $field['required'] ) && $field['required'] && empty( $_POST[ $key ] ) ) {
            $args->add( $key . '_error', sprintf( __( '<strong>%s</strong> là mục bắt buộc.', 'lx-landing' ), esc_html( $field['label'] ) ) );
        }
    }
}, 10, 2 );

/**
 * Script riêng cho trang Edit Account (để xử lý Tỉnh/Thành phố, Xã/Phường và Invoice)
 * Tránh can thiệp vào mã nguồn gốc của trang Checkout
 */
add_action( 'wp_footer', function() {
    global $wp;
    if ( !is_account_page() || !isset( $wp->query_vars['edit-account'] ) ) return;
    if ( function_exists('lx_kit_is_3level_address_active') && lx_kit_is_3level_address_active() ) return;

    $province_file = LX_KIT_PRO_PATH . 'inc-woo/json/province.json';
    $province_map = array();
    if ( file_exists( $province_file ) ) {
        $provinces = json_decode( file_get_contents( $province_file ), true );
        if ( is_array( $provinces ) ) {
            foreach ( $provinces as $p ) {
                $province_map[$p['name']] = $p['code'];
            }
        }
    }
    
    $ward_json_url = LX_KIT_PRO_URL . 'inc-woo/json/ward.json';
    $current_user_id = get_current_user_id();
    $saved_province = get_user_meta( $current_user_id, 'billing_state', true );
    $saved_ward = get_user_meta( $current_user_id, 'billing_city', true );
    ?>

    <script>
    jQuery(document).ready(function($) {
        var provinceMap = <?php echo json_encode($province_map); ?>;
        var wardJsonUrl = '<?php echo esc_url($ward_json_url); ?>';
        var savedProvince = <?php echo json_encode($saved_province); ?>;
        var savedWard = <?php echo json_encode($saved_ward); ?>;
        var allWards = null;

        function initSelect2() {
            var opts = { width: '100%' };
            var $state = $('#billing_state');
            var $city = $('#billing_city');
            if ($.fn.selectWoo) {
                if (!$state.hasClass('select2-hidden-accessible')) $state.selectWoo(opts);
                if (!$city.hasClass('select2-hidden-accessible')) $city.selectWoo(opts);
            } else if ($.fn.select2) {
                if (!$state.hasClass('select2-hidden-accessible')) $state.select2(opts);
                if (!$city.hasClass('select2-hidden-accessible')) $city.select2(opts);
            }
        }

        function populateWards(provinceVal, provinceText) {
            var $ward = $('#billing_city');
            var currentWard = savedWard || $ward.val() || $ward.attr('data-saved-value') || '';
            $ward.empty().append('<option value="">Chọn Xã, phường...</option>');
            
            var provinceCode = provinceMap[provinceVal];
            if (!provinceCode && provinceText) {
                $.each(provinceMap, function(name, code) {
                    if (name.toLowerCase() === provinceText.toLowerCase()) provinceCode = code;
                });
            }
            if (!provinceCode && provinceVal) {
                $.each(provinceMap, function(name, code) {
                    if (name.toLowerCase() === provinceVal.toLowerCase()) provinceCode = code;
                });
            }

            if (!provinceCode) {
                $ward.val('').trigger('change', ['lx_auto']);
                return;
            }

            function renderOptions() {
                var options = '';
                var found = false;
                $.each(allWards, function(key, w) {
                    if (w.parent_code == provinceCode) {
                        options += '<option value="' + w.name + '">' + w.name + '</option>';
                        if (currentWard && currentWard.toLowerCase() === w.name.toLowerCase()) found = true;
                    }
                });
                $ward.append(options);
                
                setTimeout(function() {
                    if (currentWard && found) {
                        $ward.val(currentWard).trigger('change', ['lx_auto']);
                    } else {
                        $ward.val('').trigger('change', ['lx_auto']);
                    }
                }, 100);
            }

            if (allWards === null) {
                $ward.prop('disabled', true);
                $.getJSON(wardJsonUrl, function(data) {
                    allWards = data;
                    renderOptions();
                    $ward.prop('disabled', false);
                });
            } else {
                renderOptions();
            }
        }

        $(document.body).on('change', '#billing_state', function(e, source) {
            if (source !== 'lx_auto') {
                savedWard = '';
                $('#billing_city').removeAttr('data-saved-value');
            }
            var val = $(this).val() || '';
            var text = $(this).find('option:selected').text() || '';
            populateWards(val, text.trim());
        });

        $(document.body).on('change', '#billing_city', function(e, source) {
            if ($(this).val()) {
                $(this).attr('data-saved-value', $(this).val());
                if (source !== 'lx_auto') savedWard = $(this).val();
            }
        });

        function forceAutofill() {
            var $province = $('#billing_state');
            var valToSet = $province.val() || savedProvince || $province.attr('data-saved-value');
            if (valToSet) {
                var foundVal = '';
                $province.find('option').each(function() {
                    if ($(this).val().toLowerCase() === valToSet.toLowerCase() || $(this).text().toLowerCase() === valToSet.toLowerCase()) {
                        foundVal = $(this).val();
                        return false; // break loop
                    }
                });
                
                if (foundVal !== '') {
                    $province.val(foundVal).trigger('change', ['lx_auto']);
                } else {
                    $province.append(new Option(valToSet, valToSet, true, true)).trigger('change', ['lx_auto']);
                }
            }
        }

        setTimeout(function() {
            initSelect2();
            forceAutofill();
        }, 500);

        // Invoice Logic
        $('#billing_lx_invoice_enable').on('change', function() {
            var $form = $('form.woocommerce-EditAccountForm');
            var $fields = $('#billing_lx_company_name_field, #billing_lx_tax_code_field, #billing_lx_company_address_field, #billing_lx_company_email_field, #billing_lx_company_phone_field');
            if ($(this).is(':checked')) {
                $form.addClass('lx-show-invoice-fields');
                $fields.addClass('validate-required');
                $fields.find('input').prop('required', true);
            } else {
                $form.removeClass('lx-show-invoice-fields');
                $fields.removeClass('validate-required woocommerce-invalid woocommerce-invalid-required-field');
                $fields.find('input').prop('required', false);
            }
        });
        
        if ($('#billing_lx_invoice_enable').is(':checked')) {
            $('#billing_lx_invoice_enable').trigger('change');
        }
    });
    </script>
    <?php
}, 9999 );

/**
 * Chặn truy cập trang Tài khoản khi ở chế độ B2B
 */
add_action('template_redirect', function() {
    if (class_exists('WooCommerce') && is_account_page()) {
        $site_mode = function_exists('get_field') ? get_field('lx_woo_site_mode', 'option') : '';
        if ($site_mode === 'b2b') {
            wp_safe_redirect(home_url());
            exit;
        }
    }
});

// =========================================================================
// EMAIL VERIFICATION AJAX HANDLERS
// =========================================================================

add_action('wp_ajax_nopriv_lx_woo_resend_verification_email', 'lx_woo_resend_verification_email');

/**
 * Add custom checkout fields to WooCommerce Registration Form
 */
add_action('lx_woocommerce_register_form_before_password', 'lx_add_custom_checkout_fields_to_register');
function lx_add_custom_checkout_fields_to_register() {
    if (!function_exists('get_field')) return;
    
    $custom_checkout_fields = get_field('lx_woo_custom_checkout_fields', 'option');
    if (is_array($custom_checkout_fields)) {
        foreach ($custom_checkout_fields as $cf) {
            if (empty($cf['name'])) continue;
            
            $clean_name = sanitize_title($cf['name']);
            $field_key = (strpos($clean_name, 'billing_') === 0) ? $clean_name : 'billing_lx_cf_' . $clean_name;
            $required = !empty($cf['required']);
            $label = !empty($cf['label']) ? esc_html($cf['label']) : '';
            $placeholder = !empty($cf['placeholder']) ? esc_attr($cf['placeholder']) : '';
            $type = !empty($cf['type']) ? $cf['type'] : 'text';
            $value = isset($_POST[$field_key]) ? wc_clean($_POST[$field_key]) : '';
            
            echo '<div class="lx_form_group">';
            echo '<label for="reg_' . esc_attr($field_key) . '">' . $label . ($required ? '&nbsp;<span class="required" aria-hidden="true">*</span>' : '') . '</label>';
            echo '<div class="lx_input_wrapper">';
            echo '<i class="fas fa-pen"></i>';
            
            if ($type === 'select' && !empty($cf['options'])) {
                echo '<select name="' . esc_attr($field_key) . '" id="reg_' . esc_attr($field_key) . '" class="input-text"' . ($required ? ' required' : '') . '>';
                echo '<option value="">' . __('Chọn', 'lx-landing') . ' ' . $label . '...</option>';
                $options_lines = explode("\n", str_replace("\r", "", $cf['options']));
                foreach ($options_lines as $line) {
                    $line = trim($line);
                    if (!empty($line)) {
                        echo '<option value="' . esc_attr($line) . '"' . selected($value, $line, false) . '>' . esc_html($line) . '</option>';
                    }
                }
                echo '</select>';
            } else {
                echo '<input type="' . esc_attr($type) . '" class="input-text" name="' . esc_attr($field_key) . '" id="reg_' . esc_attr($field_key) . '" value="' . esc_attr($value) . '" placeholder="' . $placeholder . '"' . ($required ? ' required' : '') . ' />';
            }
            
            echo '</div>';
            echo '</div>';
        }
    }
}

/**
 * Validate custom checkout fields on registration
 */
add_action('woocommerce_register_post', 'lx_validate_custom_checkout_fields_on_register', 10, 3);
function lx_validate_custom_checkout_fields_on_register($username, $email, $validation_errors) {
    if (!function_exists('get_field')) return;
    
    $custom_checkout_fields = get_field('lx_woo_custom_checkout_fields', 'option');
    if (is_array($custom_checkout_fields)) {
        foreach ($custom_checkout_fields as $cf) {
            if (empty($cf['name']) || empty($cf['required'])) continue;
            
            $clean_name = sanitize_title($cf['name']);
            $field_key = (strpos($clean_name, 'billing_') === 0) ? $clean_name : 'billing_lx_cf_' . $clean_name;
            
            if (empty($_POST[$field_key])) {
                $validation_errors->add($field_key . '_error', sprintf(__('Vui lòng nhập %s.', 'lx-landing'), $cf['label']));
            }
        }
    }
}

/**
 * Save custom checkout fields to user meta upon registration
 */
add_action('woocommerce_created_customer', 'lx_save_custom_checkout_fields_on_register');
function lx_save_custom_checkout_fields_on_register($customer_id) {
    if (!function_exists('get_field')) return;
    
    $custom_checkout_fields = get_field('lx_woo_custom_checkout_fields', 'option');
    if (is_array($custom_checkout_fields)) {
        foreach ($custom_checkout_fields as $cf) {
            if (empty($cf['name'])) continue;
            
            $clean_name = sanitize_title($cf['name']);
            $field_key = (strpos($clean_name, 'billing_') === 0) ? $clean_name : 'billing_lx_cf_' . $clean_name;
            
            if (isset($_POST[$field_key])) {
                update_user_meta($customer_id, $field_key, wc_clean($_POST[$field_key]));
            }
        }
    }
}

add_action( 'wp_ajax_lx_send_verify_code', 'lx_ajax_send_verify_code' );
function lx_ajax_send_verify_code() {
    if ( ! is_user_logged_in() ) {
        wp_send_json_error( array( 'message' => 'Vui lòng đăng nhập.' ) );
    }

    $user_id = get_current_user_id();
    $user_info = get_userdata( $user_id );
    $user_email = $user_info->user_email;

    // Generate 6 digit code
    $code = sprintf( "%06d", mt_rand( 1, 999999 ) );
    
    // Store in user meta, expires in 60 seconds
    update_user_meta( $user_id, 'lx_email_verification_code', $code );
    update_user_meta( $user_id, 'lx_email_verification_expiry', current_time( 'timestamp' ) + 60 );

    // Send email
    $subject = 'Mã xác thực email tài khoản của bạn';
    $message = '<div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; border: 1px solid #eee; padding: 20px; border-radius: 8px;">';
    $message .= '<h2 style="color: #333; text-align: center;">Xác thực tài khoản</h2>';
    $message .= '<p style="color: #555; font-size: 16px;">Xin chào ' . esc_html( $user_info->display_name ) . ',</p>';
    $message .= '<p style="color: #555; font-size: 16px;">Mã xác nhận email của bạn là:</p>';
    $message .= '<div style="background-color: #f8fafc; padding: 15px; text-align: center; font-size: 32px; font-weight: bold; letter-spacing: 5px; color: #4F46E5; border-radius: 8px; margin: 20px 0;">' . $code . '</div>';
    $message .= '<p style="color: #555; font-size: 14px; text-align: center;">Mã này có hiệu lực trong 60 giây. Nếu bạn không yêu cầu xác thực, vui lòng bỏ qua email này.</p>';
    $message .= '</div>';
    
    $headers = array( 'Content-Type: text/html; charset=UTF-8' );
    
    // Lấy email người gửi từ cấu hình WooCommerce để tránh bị Mailpit/SMTP chặn do lỗi "wordpress@localhost"
    $sender_email = get_option( 'woocommerce_email_from_address' );
    $sender_name  = get_option( 'woocommerce_email_from_name' );
    if ( $sender_email && $sender_name ) {
        $headers[] = 'From: ' . $sender_name . ' <' . $sender_email . '>';
    } elseif ( $sender_email ) {
        $headers[] = 'From: ' . $sender_email;
    }

    $mail_sent = wp_mail( $user_email, $subject, $message, $headers );
    $is_localhost = in_array( $_SERVER['REMOTE_ADDR'], array( '127.0.0.1', '::1' ) );

    if ( $mail_sent || $is_localhost ) {
        $msg = 'Mã xác thực đã được gửi đến email của bạn.';
        if ( $is_localhost && ! $mail_sent ) {
            $msg = 'Localhost Mode: Email chưa được gửi thật do chưa có SMTP. Mã xác minh của bạn là: ' . $code;
        }
        wp_send_json_success( array( 'message' => $msg ) );
    } else {
        wp_send_json_error( array( 'message' => 'Lỗi khi gửi thư. Vui lòng thử lại sau.' ) );
    }
}

add_action( 'wp_ajax_lx_check_verify_code', 'lx_ajax_check_verify_code' );
function lx_ajax_check_verify_code() {
    if ( ! is_user_logged_in() ) {
        wp_send_json_error( array( 'message' => 'Vui lòng đăng nhập.' ) );
    }
    
    $user_id = get_current_user_id();
    $input_code = isset( $_POST['code'] ) ? sanitize_text_field( $_POST['code'] ) : '';
    
    $saved_code = get_user_meta( $user_id, 'lx_email_verification_code', true );
    $expiry = get_user_meta( $user_id, 'lx_email_verification_expiry', true );

    if ( empty( $saved_code ) || empty( $input_code ) ) {
        wp_send_json_error( array( 'message' => 'Mã xác thực không hợp lệ.' ) );
    }

    if ( current_time( 'timestamp' ) > $expiry ) {
        wp_send_json_error( array( 'message' => 'Mã xác thực đã hết hạn. Vui lòng nhận mã mới.' ) );
    }

    if ( $input_code === $saved_code ) {
        // Success
        update_user_meta( $user_id, 'lx_email_verified', '1' );
        delete_user_meta( $user_id, 'lx_email_verification_code' );
        delete_user_meta( $user_id, 'lx_email_verification_expiry' );
        
        wp_send_json_success( array( 'message' => 'Xác thực email thành công!' ) );
    } else {
        wp_send_json_error( array( 'message' => 'Mã xác thực không chính xác.' ) );
    }
}
