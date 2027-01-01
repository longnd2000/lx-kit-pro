<?php
/**
 * LX Kit Pro — GrabExpress Checkout UI, Validation & Order Integration
 *
 * - Hiển thị lựa chọn Ngày giao hàng & Khung giờ (Sáng 8h-11h, Chiều 14h-17h) trên trang Checkout.
 * - Tự động ẩn khung giờ sáng khi quá giờ sáng; ẩn ngày hôm nay khi quá giờ chiều (chỉ còn ngày tiếp theo).
 * - Tự động kích hoạt tính lại phí ship khi chọn Tỉnh -> Xã/Phường -> Địa chỉ.
 * - Lưu thông tin lịch giao hàng vào Order Meta & hiển thị trong Admin Order / Chi tiết đơn / Email.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Grab_Express_Checkout
{
    public static function init()
    {
        // Đồng bộ Tỉnh/TP trên trang Checkout theo đúng thành phố cửa hàng đang đặt GrabExpress
        add_filter('woocommerce_states', [__CLASS__, 'sync_checkout_states_to_origin'], 100000);
        add_filter('woocommerce_checkout_fields', [__CLASS__, 'sync_checkout_state_fields_to_origin'], 100000);
        add_filter('default_checkout_billing_state', [__CLASS__, 'get_origin_province_for_checkout'], 100000);
        add_filter('default_checkout_shipping_state', [__CLASS__, 'get_origin_province_for_checkout'], 100000);
        add_filter('woocommerce_checkout_get_value', [__CLASS__, 'override_checkout_state_value'], 100000, 2);
        add_filter('woocommerce_checkout_posted_data', [__CLASS__, 'force_posted_state_to_origin'], 100000);

        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_checkout_assets']);
        add_action('woocommerce_after_order_notes', [__CLASS__, 'render_delivery_schedule_box']);
        add_action('woocommerce_checkout_update_order_review', [__CLASS__, 'sync_session_from_ajax']);
        add_action('woocommerce_checkout_process', [__CLASS__, 'validate_checkout_schedule']);
        add_action('woocommerce_checkout_create_order', [__CLASS__, 'save_order_meta'], 20, 2);

        // Đăng ký 3 trạng thái đơn hàng GrabExpress khi bật tính năng
        add_action('init', [__CLASS__, 'register_grab_order_statuses'], 20);
        add_filter('wc_order_statuses', [__CLASS__, 'add_grab_order_statuses']);
        add_filter('woocommerce_reports_order_statuses', [__CLASS__, 'include_grab_statuses_in_reports']);
        add_action('admin_head', [__CLASS__, 'admin_order_status_badge_css']);

        // Khi chọn trạng thái "Chuyển giao hàng" -> tự động gọi API GrabExpress đẩy đơn
        add_action('woocommerce_order_status_grab-shipping', [__CLASS__, 'handle_status_grab_shipping'], 20, 2);
        // Nếu bật Auto-book khi đơn sang processing
        add_action('woocommerce_order_status_processing', [__CLASS__, 'maybe_auto_book_on_processing'], 20, 2);

        // Hiển thị thông tin lịch giao & GrabExpress cho khách hàng & Admin
        add_action('woocommerce_order_details_after_order_table', [__CLASS__, 'render_customer_order_details'], 20);
        add_action('woocommerce_email_after_order_table', [__CLASS__, 'render_email_order_details'], 20, 4);
        add_action('woocommerce_admin_order_data_after_shipping_address', [__CLASS__, 'render_admin_order_panel'], 20);

        // AJAX thao tác vận đơn GrabExpress từ màn hình Admin Order
        add_action('wp_ajax_lx_grab_admin_book', [__CLASS__, 'ajax_admin_book']);
        add_action('wp_ajax_lx_grab_admin_refresh', [__CLASS__, 'ajax_admin_refresh']);
        add_action('wp_ajax_lx_grab_admin_cancel', [__CLASS__, 'ajax_admin_cancel']);
    }

    /**
     * Lấy thành phố cửa hàng đang cấu hình GrabExpress (fallback: cấu hình cửa hàng WooCommerce).
     */
    public static function get_origin_province_for_checkout($default = '')
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0))) {
            return $default;
        }
        $province = trim((string) lx_grab_get_opt('lx_woo_grab_origin_province', ''));
        if ($province === '') {
            $store_state = (string) get_option('woocommerce_default_country', 'VN:Hà Nội');
            if (strpos($store_state, ':') !== false) {
                [, $province] = explode(':', $store_state, 2);
            }
        }
        return $province !== '' ? $province : $default;
    }

    /**
     * Kiểm tra GHTK có đang bật song song không.
     */
    public static function is_ghtk_enabled()
    {
        return !empty(get_option('options_lx_woo_ghtk_enable', 0));
    }

    /**
     * Kiểm tra phương thức vận chuyển khách đang chọn có phải GrabExpress không.
     */
    public static function is_grab_method_selected($use_post = false)
    {
        if ($use_post && isset($_POST['shipping_method']) && is_array($_POST['shipping_method'])) {
            $chosen = sanitize_text_field(wp_unslash($_POST['shipping_method'][0] ?? ''));
            return strpos($chosen, 'lx_grab_express') === 0;
        }
        if (function_exists('WC') && WC()->session) {
            $methods = (array) WC()->session->get('chosen_shipping_methods', []);
            if (!empty($methods[0])) {
                return strpos((string) $methods[0], 'lx_grab_express') === 0;
            }
        }
        // Nếu chỉ bật GrabExpress (không bật GHTK) thì mặc định coi là đang chọn Grab
        return !self::is_ghtk_enabled();
    }

    /**
     * Giới hạn danh sách Tỉnh/TP trên Checkout đúng theo thành phố của cửa hàng.
     * Chỉ khóa khi CHỈ bật GrabExpress (tắt GHTK). Khi bật GHTK -> mở toàn quốc 63 tỉnh/thành.
     */
    public static function sync_checkout_states_to_origin($states)
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0)) || self::is_ghtk_enabled()) {
            return $states;
        }
        if (is_admin() && !wp_doing_ajax()) {
            return $states;
        }
        if (!function_exists('is_checkout') || (!is_checkout() && !wp_doing_ajax())) {
            return $states;
        }
        $origin = self::get_origin_province_for_checkout('');
        if ($origin !== '') {
            $states['VN'] = [$origin => $origin];
        }
        return $states;
    }

    /**
     * Đồng bộ option và giá trị mặc định của billing_state / shipping_state trên form Checkout.
     */
    public static function sync_checkout_state_fields_to_origin($fields)
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0)) || self::is_ghtk_enabled()) {
            return $fields;
        }
        $origin = self::get_origin_province_for_checkout('');
        if ($origin === '') {
            return $fields;
        }
        foreach (['billing', 'shipping'] as $section) {
            $key = $section . '_state';
            if (isset($fields[$section][$key])) {
                $fields[$section][$key]['type']     = 'select';
                $fields[$section][$key]['options']  = [$origin => $origin];
                $fields[$section][$key]['default']  = $origin;
                $fields[$section][$key]['required'] = true;
            }
        }
        return $fields;
    }

    /**
     * Ghi đè giá trị state đã lưu cũ của tài khoản thành đúng thành phố cửa hàng trên Checkout (khi chỉ bật Grab).
     */
    public static function override_checkout_state_value($value, $input)
    {
        if ($input !== 'billing_state' && $input !== 'shipping_state') {
            return $value;
        }
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0)) || self::is_ghtk_enabled()) {
            return $value;
        }
        $origin = self::get_origin_province_for_checkout('');
        return $origin !== '' ? $origin : $value;
    }

    /**
     * Ép dữ liệu POST state khi đặt hàng đúng theo thành phố cửa hàng (chỉ khi chỉ bật Grab).
     */
    public static function force_posted_state_to_origin($data)
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0)) || self::is_ghtk_enabled() || !is_array($data)) {
            return $data;
        }
        $origin = self::get_origin_province_for_checkout('');
        if ($origin !== '') {
            $data['billing_state'] = $origin;
            if (isset($data['shipping_state'])) {
                $data['shipping_state'] = $origin;
            }
        }
        return $data;
    }

    /**
     * Nạp CSS & JS trên trang Checkout.
     */
    public static function enqueue_checkout_assets()
    {
        $grab_on = !empty(lx_grab_get_opt('lx_woo_grab_enable', 0));
        $ghtk_on = self::is_ghtk_enabled();
        if (!$grab_on && !$ghtk_on) {
            return;
        }
        if (!function_exists('is_checkout') || !is_checkout() || (function_exists('is_order_received_page') && is_order_received_page())) {
            return;
        }

        $css_path = LX_KIT_PRO_PATH . 'assets/css/grab-express-checkout.css';
        $js_path  = LX_KIT_PRO_PATH . 'assets/js/grab-express-checkout.js';

        if (file_exists($css_path)) {
            wp_enqueue_style(
                'lx-grab-express-checkout',
                LX_KIT_PRO_URL . 'assets/css/grab-express-checkout.css',
                [],
                (string) filemtime($css_path)
            );
        }

        if (file_exists($js_path)) {
            wp_enqueue_script(
                'lx-grab-express-checkout',
                LX_KIT_PRO_URL . 'assets/js/grab-express-checkout.js',
                ['jquery', 'wc-checkout'],
                (string) filemtime($js_path),
                true
            );
            wp_localize_script('lx-grab-express-checkout', 'lxGrabCheckoutData', [
                'grabEnabled'    => $grab_on,
                'ghtkEnabled'    => $ghtk_on,
                'originProvince' => self::get_origin_province_for_checkout(''),
                'schedule'       => $grab_on ? LX_Grab_Express_Schedule::get_frontend_config() : null,
                'i18n'           => [
                    'morningLabel'   => LX_Grab_Express_Schedule::get_slot_definitions()[LX_Grab_Express_Schedule::SLOT_MORNING]['label'],
                    'afternoonLabel' => LX_Grab_Express_Schedule::get_slot_definitions()[LX_Grab_Express_Schedule::SLOT_AFTERNOON]['label'],
                    'pastMorningTip' => __('Đã qua khung giờ sáng hôm nay, hệ thống chỉ hiển thị khung giờ chiều.', 'lx-landing'),
                    'pastDayTip'     => __('Đã qua giờ nhận đơn trong ngày hôm nay, vui lòng chọn ngày tiếp theo.', 'lx-landing'),
                ],
            ]);
        }
    }

    /**
     * Hiển thị khối chọn Ngày & Khung giờ giao hàng trên trang Checkout.
     */
    public static function render_delivery_schedule_box($checkout = null)
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0))) {
            return;
        }
        if (function_exists('WC') && WC()->cart && !WC()->cart->needs_shipping()) {
            return;
        }

        $dates      = LX_Grab_Express_Schedule::get_available_dates();
        $date_keys  = array_keys($dates);
        $first_date = !empty($date_keys) ? $date_keys[0] : '';
        $last_date  = !empty($date_keys) ? end($date_keys) : $first_date;

        $saved_date = (function_exists('WC') && WC()->session) ? (string) WC()->session->get('lx_grab_delivery_date') : '';
        $saved_slot = (function_exists('WC') && WC()->session) ? (string) WC()->session->get('lx_grab_delivery_slot') : '';

        if ($saved_date === '' || !isset($dates[$saved_date])) {
            $saved_date = $first_date;
        }
        $active_slots = ($saved_date !== '' && isset($dates[$saved_date]['slots'])) ? $dates[$saved_date]['slots'] : [];
        if ($saved_slot === '' || !isset($active_slots[$saved_slot])) {
            $saved_slot = !empty($active_slots) ? array_key_first($active_slots) : '';
        }

        $past_morning   = LX_Grab_Express_Schedule::is_past_morning_today();
        $past_afternoon = LX_Grab_Express_Schedule::is_past_afternoon_today();
        $show_box       = self::is_grab_method_selected(false);
        ?>
        <div id="lx-grab-schedule-box" class="lx-grab-schedule-box"<?php echo $show_box ? '' : ' style="display:none;"'; ?>>
            <div class="lx-grab-schedule-header">
                <span class="lx-grab-badge">GrabExpress</span>
                <h3><?php echo esc_html__('Thời gian giao hàng dự kiến', 'lx-landing'); ?></h3>
            </div>

            <div id="lx-grab-schedule-notice" class="lx-grab-schedule-notice"<?php echo (!$past_morning && !$past_afternoon) ? ' style="display:none;"' : ''; ?>>
                <?php
                if ($past_afternoon) {
                    echo esc_html__('Đã qua giờ nhận đơn trong ngày hôm nay, vui lòng chọn ngày tiếp theo.', 'lx-landing');
                } elseif ($past_morning) {
                    echo esc_html__('Đã qua khung giờ sáng hôm nay, hệ thống chỉ hiển thị khung giờ chiều.', 'lx-landing');
                }
                ?>
            </div>

            <div class="lx-grab-schedule-grid">
                <p class="form-row form-row-wide lx-grab-date-row">
                    <label for="lx_grab_delivery_date">
                        <?php echo esc_html__('Ngày giao hàng', 'lx-landing'); ?> <abbr class="required" title="bắt buộc">*</abbr>
                    </label>
                    <input
                        type="date"
                        name="lx_grab_delivery_date"
                        id="lx_grab_delivery_date"
                        class="input-text lx-grab-date-input"
                        value="<?php echo esc_attr($saved_date); ?>"
                        min="<?php echo esc_attr($first_date); ?>"
                        max="<?php echo esc_attr($last_date); ?>"
                        required
                    />
                </p>

                <div class="form-row form-row-wide lx-grab-slot-row">
                    <label>
                        <?php echo esc_html__('Khung giờ giao hàng', 'lx-landing'); ?> <abbr class="required" title="bắt buộc">*</abbr>
                    </label>
                    <div class="lx-grab-slot-pills" id="lx_grab_slot_pills">
                        <?php foreach ($active_slots as $slot_key => $slot_info) : ?>
                            <label class="lx-grab-slot-pill <?php echo ($saved_slot === $slot_key) ? 'is-active' : ''; ?>" data-slot="<?php echo esc_attr($slot_key); ?>">
                                <input type="radio" name="lx_grab_delivery_slot" value="<?php echo esc_attr($slot_key); ?>" <?php checked($saved_slot, $slot_key); ?> />
                                <span class="lx-grab-slot-text"><?php echo esc_html($slot_info['label']); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Đồng bộ ngày & khung giờ đang chọn vào WC Session khi checkout AJAX chạy.
     */
    public static function sync_session_from_ajax($post_data_raw)
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0)) || !function_exists('WC') || !WC()->session) {
            return;
        }
        $parsed = [];
        if (is_string($post_data_raw) && $post_data_raw !== '') {
            parse_str($post_data_raw, $parsed);
        }
        $origin = self::get_origin_province_for_checkout('');
        if (!self::is_ghtk_enabled() && $origin !== '' && function_exists('WC') && WC()->customer) {
            WC()->customer->set_billing_state($origin);
            WC()->customer->set_shipping_state($origin);
        }
        if (isset($parsed['lx_grab_delivery_date'])) {
            WC()->session->set('lx_grab_delivery_date', sanitize_text_field($parsed['lx_grab_delivery_date']));
        }
        if (isset($parsed['lx_grab_delivery_slot'])) {
            WC()->session->set('lx_grab_delivery_slot', sanitize_text_field($parsed['lx_grab_delivery_slot']));
        }
    }

    /**
     * Kiểm tra hợp lệ phía server khi khách bấm Đặt hàng (bao gồm chặn ngoại tỉnh & khung giờ quá hạn).
     */
    public static function validate_checkout_schedule()
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0))) {
            return;
        }
        if (function_exists('WC') && WC()->cart && !WC()->cart->needs_shipping()) {
            return;
        }

        $use_shipping = !empty($_POST['ship_to_different_address']);
        $dest_state   = $use_shipping
            ? (isset($_POST['shipping_state']) ? sanitize_text_field(wp_unslash($_POST['shipping_state'])) : '')
            : (isset($_POST['billing_state']) ? sanitize_text_field(wp_unslash($_POST['billing_state'])) : '');

        // Chỉ chặn ngoại tỉnh khi CHỈ bật GrabExpress (không bật GHTK)
        if (!self::is_ghtk_enabled() && $dest_state !== '' && !LX_Grab_Express_API::is_supported_province($dest_state)) {
            wc_add_notice(
                __('Hiện tại cửa hàng chỉ hỗ trợ giao hàng tại Hà Nội, TP. Hồ Chí Minh, Hải Phòng, Đà Nẵng và Cần Thơ (không hỗ trợ ngoại tỉnh).', 'lx-landing'),
                'error'
            );
            return;
        }

        // Chỉ bắt buộc chọn ngày & khung giờ khi khách chọn phương thức GrabExpress
        if (!self::is_grab_method_selected(true)) {
            return;
        }

        $date = isset($_POST['lx_grab_delivery_date']) ? sanitize_text_field(wp_unslash($_POST['lx_grab_delivery_date'])) : '';
        $slot = isset($_POST['lx_grab_delivery_slot']) ? sanitize_text_field(wp_unslash($_POST['lx_grab_delivery_slot'])) : '';

        if ($date === '' || $slot === '') {
            wc_add_notice(__('Vui lòng chọn ngày và khung giờ giao hàng.', 'lx-landing'), 'error');
            return;
        }

        if (!LX_Grab_Express_Schedule::is_valid_selection($date, $slot)) {
            wc_add_notice(__('Khung giờ hoặc ngày giao hàng đã qua thời hạn nhận đơn, vui lòng chọn lại khung giờ khả dụng.', 'lx-landing'), 'error');
        }
    }

    /**
     * Lưu thông tin GrabExpress & lịch giao hàng vào Order Meta (tương thích HPOS).
     */
    public static function save_order_meta(WC_Order $order, $data)
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0))) {
            return;
        }
        if (!self::is_grab_method_selected(true)) {
            return;
        }

        $date = isset($_POST['lx_grab_delivery_date']) ? sanitize_text_field(wp_unslash($_POST['lx_grab_delivery_date'])) : '';
        $slot = isset($_POST['lx_grab_delivery_slot']) ? sanitize_text_field(wp_unslash($_POST['lx_grab_delivery_slot'])) : '';

        if ($date !== '' && $slot !== '') {
            $defs = LX_Grab_Express_Schedule::get_slot_definitions();
            $slot_label = $defs[$slot]['label'] ?? $slot;
            $sched = LX_Grab_Express_Schedule::build_grab_schedule_payload($date, $slot);

            $order->update_meta_data('_lx_grab_delivery_date', $date);
            $order->update_meta_data('_lx_grab_delivery_slot', $slot);
            $order->update_meta_data('_lx_grab_delivery_slot_label', $slot_label);
            if ($sched) {
                $order->update_meta_data('_lx_grab_pickup_from', $sched['pickupTimeFrom']);
                $order->update_meta_data('_lx_grab_pickup_to', $sched['pickupTimeTo']);
            }
        }

        if (function_exists('WC') && WC()->session) {
            $last = WC()->session->get('lx_grab_last_quote');
            if (is_array($last) && ($last['status'] ?? '') === 'ok' && !empty($last['quote'])) {
                $q = $last['quote'];
                $order->update_meta_data('_lx_grab_quote_distance_m', (int) ($q['distance_m'] ?? 0));
                $order->update_meta_data('_lx_grab_quote_source', (string) ($q['source'] ?? ''));
                if (!empty($q['destination']['coordinates'])) {
                    $order->update_meta_data('_lx_grab_dest_lat', (string) $q['destination']['coordinates']['latitude']);
                    $order->update_meta_data('_lx_grab_dest_lng', (string) $q['destination']['coordinates']['longitude']);
                }
            }
            WC()->session->set('lx_grab_delivery_date', '');
            WC()->session->set('lx_grab_delivery_slot', '');
        }
    }

    /**
     * Đăng ký 3 trạng thái đơn hàng WooCommerce cho GrabExpress (khi bật GrabExpress).
     */
    public static function register_grab_order_statuses()
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0))) {
            return;
        }

        $statuses = [
            'wc-grab-shipping'  => [
                'label'       => __('Chuyển giao hàng', 'lx-landing'),
                'label_count' => _n_noop('Chuyển giao hàng <span class="count">(%s)</span>', 'Chuyển giao hàng <span class="count">(%s)</span>', 'lx-landing'),
            ],
            'wc-grab-delivered' => [
                'label'       => __('Giao hàng thành công', 'lx-landing'),
                'label_count' => _n_noop('Giao hàng thành công <span class="count">(%s)</span>', 'Giao hàng thành công <span class="count">(%s)</span>', 'lx-landing'),
            ],
            'wc-grab-failed'    => [
                'label'       => __('Giao hàng thất bại', 'lx-landing'),
                'label_count' => _n_noop('Giao hàng thất bại <span class="count">(%s)</span>', 'Giao hàng thất bại <span class="count">(%s)</span>', 'lx-landing'),
            ],
        ];

        foreach ($statuses as $slug => $cfg) {
            register_post_status($slug, [
                'label'                     => $cfg['label'],
                'public'                    => true,
                'exclude_from_search'       => false,
                'show_in_admin_all_list'    => true,
                'show_in_admin_status_list' => true,
                'label_count'               => $cfg['label_count'],
            ]);
        }
    }

    /**
     * Chèn 3 trạng thái GrabExpress vào danh sách trạng thái đơn hàng WooCommerce.
     */
    public static function add_grab_order_statuses($order_statuses)
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0)) || !is_array($order_statuses)) {
            return $order_statuses;
        }

        $new_statuses = [];
        $inserted     = false;
        foreach ($order_statuses as $key => $label) {
            $new_statuses[$key] = $label;
            if ($key === 'wc-processing') {
                $new_statuses['wc-grab-shipping']  = __('Chuyển giao hàng', 'lx-landing');
                $new_statuses['wc-grab-delivered'] = __('Giao hàng thành công', 'lx-landing');
                $new_statuses['wc-grab-failed']    = __('Giao hàng thất bại', 'lx-landing');
                $inserted = true;
            }
        }
        if (!$inserted) {
            $new_statuses['wc-grab-shipping']  = __('Chuyển giao hàng', 'lx-landing');
            $new_statuses['wc-grab-delivered'] = __('Giao hàng thành công', 'lx-landing');
            $new_statuses['wc-grab-failed']    = __('Giao hàng thất bại', 'lx-landing');
        }
        return $new_statuses;
    }

    /**
     * Tính "Giao hàng thành công" vào báo cáo doanh thu WooCommerce.
     */
    public static function include_grab_statuses_in_reports($statuses)
    {
        if (!empty(lx_grab_get_opt('lx_woo_grab_enable', 0)) && is_array($statuses)) {
            $statuses[] = 'grab-delivered';
        }
        return $statuses;
    }

    /**
     * CSS màu badge cho 3 trạng thái GrabExpress trong trang Danh sách đơn hàng Admin.
     */
    public static function admin_order_status_badge_css()
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0))) {
            return;
        }
        ?>
        <style>
            mark.order-status.status-grab-shipping {
                background: #dbeafe;
                color: #1d4ed8;
            }
            mark.order-status.status-grab-delivered {
                background: #dcfce7;
                color: #15803d;
            }
            mark.order-status.status-grab-failed {
                background: #fee2e2;
                color: #b91c1c;
            }
        </style>
        <?php
    }

    /**
     * Khi admin chuyển trạng thái đơn hàng sang "Chuyển giao hàng" -> gọi API GrabExpress đẩy đơn.
     * Nếu gọi API thất bại -> tự động chuyển sang "Giao hàng thất bại".
     */
    public static function handle_status_grab_shipping($order_id, $order = null)
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0))) {
            return;
        }
        if (!$order instanceof WC_Order) {
            $order = wc_get_order($order_id);
        }
        if (!$order || $order->get_meta('_lx_grab_delivery_id') !== '') {
            return;
        }
        // Không đẩy sang GrabExpress nếu đơn này được đặt bằng GHTK
        if ($order->has_shipping_method('lx_ghtk') && !$order->has_shipping_method('lx_grab_express')) {
            return;
        }

        $res = LX_Grab_Express_API::create_delivery_for_order($order);
        if (is_wp_error($res)) {
            $err = $res->get_error_message();
            $order->update_meta_data('_lx_grab_failed_reason', $err);
            $order->save();
            $order->update_status('grab-failed', __('Đẩy đơn GrabExpress thất bại: ', 'lx-landing') . $err);
        }
    }

    /**
     * Tự động tạo đơn GrabExpress nếu cấu hình cho phép khi đơn sang processing.
     */
    public static function maybe_auto_book_on_processing($order_id, $order = null)
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0))) {
            return;
        }
        if ((string) lx_grab_get_opt('lx_woo_grab_auto_book_mode', 'status_grab_shipping') !== 'processing') {
            return;
        }
        if (!$order instanceof WC_Order) {
            $order = wc_get_order($order_id);
        }
        if (!$order || $order->get_meta('_lx_grab_delivery_id') !== '') {
            return;
        }
        if (!$order->has_shipping_method('lx_grab_express')) {
            return;
        }

        $res = LX_Grab_Express_API::create_delivery_for_order($order);
        if (is_wp_error($res)) {
            $order->add_order_note(__('GrabExpress tự động tạo vận đơn thất bại: ', 'lx-landing') . $res->get_error_message());
        }
    }

    /**
     * Hiển thị lịch giao hàng trong trang Cảm ơn & Chi tiết đơn hàng của khách.
     */
    public static function render_customer_order_details($order)
    {
        if (!$order instanceof WC_Order) {
            return;
        }
        $date       = (string) $order->get_meta('_lx_grab_delivery_date');
        $slot_label = (string) $order->get_meta('_lx_grab_delivery_slot_label');
        $track_url  = (string) $order->get_meta('_lx_grab_tracking_url');
        $deliv_id   = (string) $order->get_meta('_lx_grab_delivery_id');

        if ($date === '' && $deliv_id === '') {
            return;
        }

        $date_display = $date !== '' ? wp_date('d/m/Y', strtotime($date)) : '';
        ?>
        <section class="lx-grab-order-summary" style="margin:20px 0;padding:16px 18px;border:1px solid #bbf7d0;border-radius:10px;background:#f0fdf4;">
            <h2 style="margin:0 0 10px;font-size:16px;color:#15803d;">
                <?php echo esc_html__('Thông tin giao hàng GrabExpress', 'lx-landing'); ?>
            </h2>
            <table class="shop_table" style="width:100%;margin:0;background:transparent;">
                <tbody>
                    <?php if ($date_display !== '') : ?>
                        <tr>
                            <th style="width:40%;text-align:left;"><?php echo esc_html__('Ngày giao hàng:', 'lx-landing'); ?></th>
                            <td><strong><?php echo esc_html($date_display); ?></strong></td>
                        </tr>
                    <?php endif; ?>
                    <?php if ($slot_label !== '') : ?>
                        <tr>
                            <th style="text-align:left;"><?php echo esc_html__('Khung giờ:', 'lx-landing'); ?></th>
                            <td><strong><?php echo esc_html($slot_label); ?></strong></td>
                        </tr>
                    <?php endif; ?>
                    <?php if ($deliv_id !== '') : ?>
                        <tr>
                            <th style="text-align:left;"><?php echo esc_html__('Mã vận đơn Grab:', 'lx-landing'); ?></th>
                            <td><code><?php echo esc_html($deliv_id); ?></code></td>
                        </tr>
                    <?php endif; ?>
                    <?php if ($track_url !== '') : ?>
                        <tr>
                            <th style="text-align:left;"><?php echo esc_html__('Theo dõi hành trình:', 'lx-landing'); ?></th>
                            <td><a href="<?php echo esc_url($track_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Xem bản đồ giao hàng →', 'lx-landing'); ?></a></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>
        <?php
    }

    /**
     * Hiển thị lịch giao hàng trong Email đơn hàng.
     */
    public static function render_email_order_details($order, $sent_to_admin, $plain_text, $email)
    {
        if (!$order instanceof WC_Order) {
            return;
        }
        $date       = (string) $order->get_meta('_lx_grab_delivery_date');
        $slot_label = (string) $order->get_meta('_lx_grab_delivery_slot_label');
        if ($date === '' && $slot_label === '') {
            return;
        }
        $date_display = $date !== '' ? wp_date('d/m/Y', strtotime($date)) : '';

        if ($plain_text) {
            echo "\n" . __('Lịch giao hàng GrabExpress:', 'lx-landing') . ' ' . $date_display . ' - ' . $slot_label . "\n";
            return;
        }

        echo '<div style="margin:16px 0;padding:12px 16px;border:1px solid #bbf7d0;border-radius:8px;background:#f0fdf4;">';
        echo '<strong style="color:#15803d;">' . esc_html__('Lịch giao hàng GrabExpress:', 'lx-landing') . '</strong> ';
        echo esc_html(trim($date_display . ($slot_label !== '' ? ' | ' . $slot_label : '')));
        echo '</div>';
    }

    /**
     * Hiển thị khối quản lý GrabExpress trong trang chi tiết đơn hàng Admin (hỗ trợ cả HPOS & Classic).
     */
    public static function render_admin_order_panel($order)
    {
        if (!$order instanceof WC_Order) {
            return;
        }

        $date       = (string) $order->get_meta('_lx_grab_delivery_date');
        $slot_label = (string) $order->get_meta('_lx_grab_delivery_slot_label');
        $deliv_id   = (string) $order->get_meta('_lx_grab_delivery_id');
        $status     = (string) $order->get_meta('_lx_grab_status');
        $track_url  = (string) $order->get_meta('_lx_grab_tracking_url');
        $dist_m     = (int) $order->get_meta('_lx_grab_quote_distance_m');

        if ($date === '' && $deliv_id === '' && !$order->has_shipping_method('lx_grab_express')) {
            return;
        }

        $nonce = wp_create_nonce('lx_grab_admin_order_' . $order->get_id());
        $date_display = $date !== '' ? wp_date('d/m/Y', strtotime($date)) : '—';
        ?>
        <div class="lx-grab-admin-box" style="margin-top:14px;padding:12px 14px;border:1px solid #86efac;border-radius:8px;background:#f0fdf4;">
            <h4 style="margin:0 0 8px;color:#166534;">🛵 <?php echo esc_html__('GrabExpress', 'lx-landing'); ?></h4>
            <p style="margin:0 0 6px;">
                <strong><?php echo esc_html__('Ngày giao:', 'lx-landing'); ?></strong> <?php echo esc_html($date_display); ?><br>
                <strong><?php echo esc_html__('Khung giờ:', 'lx-landing'); ?></strong> <?php echo esc_html($slot_label ?: '—'); ?>
                <?php if ($dist_m > 0) : ?>
                    <br><strong><?php echo esc_html__('Khoảng cách ước tính:', 'lx-landing'); ?></strong> <?php echo esc_html(number_format($dist_m / 1000, 1)); ?> km
                <?php endif; ?>
            </p>
            <?php if ($deliv_id !== '') : ?>
                <p style="margin:6px 0;">
                    <strong><?php echo esc_html__('Mã vận đơn:', 'lx-landing'); ?></strong> <code><?php echo esc_html($deliv_id); ?></code><br>
                    <strong><?php echo esc_html__('Trạng thái:', 'lx-landing'); ?></strong> <span class="lx-grab-status-badge"><?php echo esc_html($status ?: 'ALLOCATING'); ?></span>
                    <?php if ($track_url !== '') : ?>
                        <br><a href="<?php echo esc_url($track_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Link theo dõi tài xế ↗', 'lx-landing'); ?></a>
                    <?php endif; ?>
                </p>
                <p style="margin:8px 0 0;display:flex;gap:6px;flex-wrap:wrap;">
                    <button type="button" class="button button-small lx-grab-admin-action" data-action="refresh" data-order="<?php echo (int) $order->get_id(); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
                        <?php echo esc_html__('Cập nhật trạng thái', 'lx-landing'); ?>
                    </button>
                    <button type="button" class="button button-small lx-grab-admin-action" data-action="cancel" data-order="<?php echo (int) $order->get_id(); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
                        <?php echo esc_html__('Hủy đơn Grab', 'lx-landing'); ?>
                    </button>
                </p>
            <?php else : ?>
                <p style="margin:8px 0 0;">
                    <button type="button" class="button button-primary button-small lx-grab-admin-action" data-action="book" data-order="<?php echo (int) $order->get_id(); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
                        <?php echo esc_html__('Đẩy đơn sang GrabExpress', 'lx-landing'); ?>
                    </button>
                </p>
            <?php endif; ?>
            <div class="lx-grab-admin-msg" style="margin-top:6px;font-size:12px;"></div>
        </div>
        <script>
        (function($){
            $(document).off('click.lxGrabAdmin').on('click.lxGrabAdmin', '.lx-grab-admin-action', function(e){
                e.preventDefault();
                var $btn = $(this);
                var act = $btn.data('action');
                if (act === 'cancel' && !confirm('<?php echo esc_js(__('Bạn chắc chắn muốn hủy vận đơn GrabExpress này?', 'lx-landing')); ?>')) {
                    return;
                }
                var $box = $btn.closest('.lx-grab-admin-box');
                var $msg = $box.find('.lx-grab-admin-msg');
                $box.find('.lx-grab-admin-action').prop('disabled', true);
                $msg.css('color', '#475569').text('<?php echo esc_js(__('Đang kết nối GrabExpress...', 'lx-landing')); ?>');

                $.post(ajaxurl, {
                    action: 'lx_grab_admin_' + act,
                    order_id: $btn.data('order'),
                    nonce: $btn.data('nonce')
                }, function(res){
                    if (res && res.success) {
                        $msg.css('color', '#15803d').text(res.data.message || 'OK');
                        setTimeout(function(){ window.location.reload(); }, 900);
                    } else {
                        $box.find('.lx-grab-admin-action').prop('disabled', false);
                        $msg.css('color', '#dc2626').text((res && res.data && res.data.message) ? res.data.message : 'Thất bại');
                    }
                }).fail(function(){
                    $box.find('.lx-grab-admin-action').prop('disabled', false);
                    $msg.css('color', '#dc2626').text('<?php echo esc_js(__('Lỗi kết nối máy chủ.', 'lx-landing')); ?>');
                });
            });
        })(jQuery);
        </script>
        <?php
    }

    private static function verify_admin_ajax()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Không có quyền thực hiện.', 'lx-landing')]);
        }
        $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        $nonce    = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!$order_id || !wp_verify_nonce($nonce, 'lx_grab_admin_order_' . $order_id)) {
            wp_send_json_error(['message' => __('Phiên làm việc không hợp lệ.', 'lx-landing')]);
        }
        $order = wc_get_order($order_id);
        if (!$order) {
            wp_send_json_error(['message' => __('Không tìm thấy đơn hàng.', 'lx-landing')]);
        }
        return $order;
    }

    public static function ajax_admin_book()
    {
        $order = self::verify_admin_ajax();
        $res   = LX_Grab_Express_API::create_delivery_for_order($order);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()]);
        }
        wp_send_json_success(['message' => sprintf(__('Đã tạo vận đơn Grab: %s', 'lx-landing'), $res['deliveryID'] ?? '')]);
    }

    public static function ajax_admin_refresh()
    {
        $order     = self::verify_admin_ajax();
        $deliv_id  = (string) $order->get_meta('_lx_grab_delivery_id');
        if ($deliv_id === '') {
            wp_send_json_error(['message' => __('Đơn hàng chưa có mã vận đơn Grab.', 'lx-landing')]);
        }
        $res = LX_Grab_Express_API::get_delivery($deliv_id);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()]);
        }
        if (!empty($res['status'])) {
            $grab_status = strtoupper(sanitize_text_field($res['status']));
            $order->update_meta_data('_lx_grab_status', $grab_status);
        }
        if (!empty($res['trackingURL'])) {
            $order->update_meta_data('_lx_grab_tracking_url', esc_url_raw($res['trackingURL']));
        }
        $order->save();

        if (!empty($grab_status)) {
            LX_Grab_Express_API::sync_wc_order_status_from_grab($order, $grab_status, $res['advanceInfo']['failedReason'] ?? '');
        }
        wp_send_json_success(['message' => sprintf(__('Trạng thái mới nhất: %s', 'lx-landing'), $res['status'] ?? '—')]);
    }

    public static function ajax_admin_cancel()
    {
        $order    = self::verify_admin_ajax();
        $deliv_id = (string) $order->get_meta('_lx_grab_delivery_id');
        if ($deliv_id === '') {
            wp_send_json_error(['message' => __('Đơn hàng chưa có mã vận đơn Grab.', 'lx-landing')]);
        }
        $res = LX_Grab_Express_API::cancel_delivery($deliv_id);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()]);
        }
        $order->update_meta_data('_lx_grab_status', 'CANCELED');
        $order->save();
        $order->add_order_note(sprintf(__('Đã hủy vận đơn GrabExpress: %s', 'lx-landing'), $deliv_id));
        wp_send_json_success(['message' => __('Đã hủy vận đơn GrabExpress thành công.', 'lx-landing')]);
    }
}
