<?php
/**
 * Vietnamese Phone Validation, Carrier Detection & Silent Lead Scoring (0đ).
 *
 * Lớp 1: Kiểm tra đầu số nhà mạng thật tại Việt Nam, chuẩn hóa SĐT và chặn số rác/ảo.
 * Lớp 2: Honeypot, kiểm tra thời gian submit, rate-limit chống spam và chấm điểm chất lượng
 *         lead dựa trên lịch sử đơn hàng theo SĐT (tương thích cả HPOS & Legacy CPT).
 *
 * @package LXLanding
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Helper: Escape UTF-8 text/attribute safely.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function lx_woo_lead_esc($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Check whether Vietnam phone validation mode is enabled in LX Woo Options.
 *
 * @return bool
 */
function lx_woo_is_vn_phone_mode_enabled()
{
    return true;
}

/**
 * Active 3-digit mobile prefixes by Vietnamese carrier.
 *
 * @return array<string, string>
 */
function lx_woo_get_vn_carrier_prefixes()
{
    return [
        // Viettel
        '086' => 'Viettel',
        '096' => 'Viettel',
        '097' => 'Viettel',
        '098' => 'Viettel',
        '032' => 'Viettel',
        '033' => 'Viettel',
        '034' => 'Viettel',
        '035' => 'Viettel',
        '036' => 'Viettel',
        '037' => 'Viettel',
        '038' => 'Viettel',
        '039' => 'Viettel',
        // MobiFone
        '089' => 'MobiFone',
        '090' => 'MobiFone',
        '093' => 'MobiFone',
        '070' => 'MobiFone',
        '079' => 'MobiFone',
        '077' => 'MobiFone',
        '076' => 'MobiFone',
        '078' => 'MobiFone',
        // VinaPhone
        '088' => 'VinaPhone',
        '091' => 'VinaPhone',
        '094' => 'VinaPhone',
        '083' => 'VinaPhone',
        '084' => 'VinaPhone',
        '085' => 'VinaPhone',
        '081' => 'VinaPhone',
        '082' => 'VinaPhone',
        // Vietnamobile
        '092' => 'Vietnamobile',
        '056' => 'Vietnamobile',
        '058' => 'Vietnamobile',
        // Gmobile
        '099' => 'Gmobile',
        '059' => 'Gmobile',
        // iTel & Wintel
        '087' => 'iTel',
        '055' => 'Wintel',
    ];
}

/**
 * Normalize a Vietnamese phone number to 10-digit `0xxxxxxxxx` format when possible.
 *
 * @param string $phone Raw phone input.
 * @return string Digits-only normalized string.
 */
function lx_woo_normalize_vn_phone($phone)
{
    $raw = preg_replace('/[^0-9\+]/', '', trim((string) $phone));
    if ($raw === '') {
        return '';
    }

    if (strpos($raw, '+84') === 0) {
        $raw = '0' . substr($raw, 3);
    } elseif (strpos($raw, '0084') === 0) {
        $raw = '0' . substr($raw, 4);
    }

    $digits = preg_replace('/[^0-9]/', '', $raw);
    if (preg_match('/^84([35789][0-9]{8})$/', $digits, $m)) {
        return '0' . $m[1];
    }

    return $digits;
}

/**
 * Format phone digits cleanly for `https://zalo.me/{phone}` links.
 *
 * @param string $phone Raw or normalized phone.
 * @return string
 */
function lx_woo_format_zalo_phone($phone)
{
    $normalized = lx_woo_normalize_vn_phone($phone);
    if ($normalized !== '') {
        return $normalized;
    }
    return preg_replace('/[^0-9]/', '', (string) $phone);
}

/**
 * Detect Vietnamese mobile carrier name from phone number.
 *
 * @param string $phone Raw or normalized phone.
 * @return string Carrier name or empty string if unrecognized.
 */
function lx_woo_detect_vn_carrier($phone)
{
    $normalized = lx_woo_normalize_vn_phone($phone);
    if (!preg_match('/^0[35789][0-9]{8}$/', $normalized)) {
        return '';
    }

    $prefix   = substr($normalized, 0, 3);
    $prefixes = lx_woo_get_vn_carrier_prefixes();

    return isset($prefixes[$prefix]) ? $prefixes[$prefix] : '';
}

/**
 * Check whether a normalized 10-digit VN phone looks like fake/test garbage.
 *
 * @param string $normalized 10-digit `0xxxxxxxxx` phone.
 * @return string Reason message if garbage, empty string if acceptable.
 */
function lx_woo_is_garbage_vn_phone($normalized)
{
    if (!preg_match('/^0[35789][0-9]{8}$/', $normalized)) {
        return '';
    }

    $tail = substr($normalized, 1);

    // 7+ consecutive identical digits (e.g. 0999999999, 0900000000, 0911111111)
    if (preg_match('/(\d)\1{6,}/', $normalized)) {
        return __('Số điện thoại chứa quá nhiều chữ số lặp giống nhau.', 'lx-landing');
    }

    // Sequential test numbers (e.g. 0123456789, 0987654321, 0912345678)
    $sequences = [
        '0123456',
        '1234567',
        '2345678',
        '3456789',
        '9876543',
        '8765432',
        '7654321',
        '6543210',
    ];
    foreach ($sequences as $seq) {
        if (strpos($tail, $seq) !== false) {
            return __('Số điện thoại không hợp lệ (dãy số thử nghiệm).', 'lx-landing');
        }
    }

    return '';
}

/**
 * Validate Vietnamese mobile phone number (standard VN format check).
 *
 * @param string $phone Raw phone string.
 * @return array{valid:bool,normalized:string,carrier:string,message:string}
 */
function lx_woo_validate_vn_phone($phone)
{
    $clean_phone = preg_replace('/[^0-9\+]/', '', (string) $phone);
    $normalized  = lx_woo_normalize_vn_phone($phone);

    if (!preg_match('/^(0|\+84)(3|5|7|8|9)[0-9]{8}$/', $clean_phone)) {
        return [
            'valid'      => false,
            'normalized' => $normalized,
            'carrier'    => '',
            'message'    => __('Số điện thoại không hợp lệ. Vui lòng nhập đúng số điện thoại Việt Nam (ví dụ: 0987654321).', 'lx-landing'),
        ];
    }

    return [
        'valid'      => true,
        'normalized' => $normalized,
        'carrier'    => lx_woo_detect_vn_carrier($normalized),
        'message'    => '',
    ];
}

/**
 * Resolve client IP address safely.
 *
 * @return string
 */
function lx_woo_get_lead_client_ip()
{
    if (class_exists('WC_Geolocation') && method_exists('WC_Geolocation', 'get_ip_address')) {
        $ip = WC_Geolocation::get_ip_address();
        if (!empty($ip)) {
            return (string) $ip;
        }
    }
    return isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '0.0.0.0';
}

/**
 * Render hidden Honeypot + signed timestamp fields inside checkout forms.
 */
function lx_woo_render_lead_guard_fields()
{
    $ts  = time();
    $sig = wp_hash('lx_lead_ts_' . $ts);
    ?>
    <div style="position:absolute;left:-9999px;top:-9999px;width:1px;height:1px;overflow:hidden;opacity:0;pointer-events:none;" aria-hidden="true">
        <label for="lx_hp_website_field"><?php echo lx_woo_lead_esc(__('Trang web', 'lx-landing')); ?></label>
        <input type="text" name="lx_hp_website" id="lx_hp_website_field" value="" tabindex="-1" autocomplete="off" />
    </div>
    <input type="hidden" name="lx_form_ts" value="<?php echo (int) $ts; ?>" />
    <input type="hidden" name="lx_form_sig" value="<?php echo lx_woo_lead_esc($sig); ?>" />
    <?php
}
add_action('woocommerce_after_order_notes', 'lx_woo_render_lead_guard_fields', 99);

/**
 * Inspect Honeypot, Form Timing, and Rate-Limit counters before order creation.
 *
 * @param string $normalized_phone Normalized phone digits.
 * @return array{blocked:bool,error:string,fast_submit:bool,phone_recent_count:int}
 */
function lx_woo_check_lead_anti_spam($normalized_phone)
{
    $honeypot = isset($_POST['lx_hp_website']) ? trim((string) wp_unslash($_POST['lx_hp_website'])) : '';
    if ($honeypot !== '') {
        return [
            'blocked'            => true,
            'error'              => __('Yêu cầu đặt hàng không hợp lệ. Vui lòng tải lại trang và thử lại.', 'lx-landing'),
            'fast_submit'        => true,
            'phone_recent_count' => 0,
        ];
    }

    $fast_submit = false;
    $form_ts     = isset($_POST['lx_form_ts']) ? (int) $_POST['lx_form_ts'] : 0;
    $form_sig    = isset($_POST['lx_form_sig']) ? sanitize_text_field(wp_unslash($_POST['lx_form_sig'])) : '';
    if ($form_ts > 0 && $form_sig !== '' && hash_equals(wp_hash('lx_lead_ts_' . $form_ts), $form_sig)) {
        $elapsed = time() - $form_ts;
        if ($elapsed >= 0 && $elapsed < 2) {
            $fast_submit = true;
        }
    }

    $ip        = lx_woo_get_lead_client_ip();
    $ip_key    = 'lx_lead_rl_ip_' . md5($ip);
    $ip_count  = (int) get_transient($ip_key);
    $is_admin  = current_user_can('manage_woocommerce');

    if (!$is_admin && $ip_count >= 8) {
        return [
            'blocked'            => true,
            'error'              => __('Hệ thống ghi nhận bạn thao tác quá nhanh. Vui lòng thử lại sau ít phút.', 'lx-landing'),
            'fast_submit'        => $fast_submit,
            'phone_recent_count' => 0,
        ];
    }

    $phone_recent_count = 0;
    if ($normalized_phone !== '') {
        $phone_key          = 'lx_lead_rl_ph_' . md5($normalized_phone);
        $phone_recent_count = (int) get_transient($phone_key);
        if (!$is_admin && $phone_recent_count >= 4) {
            return [
                'blocked'            => true,
                'error'              => __('Số điện thoại này vừa tạo nhiều đơn hàng liên tiếp. Vui lòng chờ ít phút hoặc liên hệ hotline.', 'lx-landing'),
                'fast_submit'        => $fast_submit,
                'phone_recent_count' => $phone_recent_count,
            ];
        }
    }

    return [
        'blocked'            => false,
        'error'              => '',
        'fast_submit'        => $fast_submit,
        'phone_recent_count' => $phone_recent_count,
    ];
}

/**
 * Increment rate-limit counters after an order is created.
 *
 * @param string $normalized_phone Normalized phone digits.
 */
function lx_woo_record_lead_rate_limit($normalized_phone)
{
    $ttl    = 15 * MINUTE_IN_SECONDS;
    $ip     = lx_woo_get_lead_client_ip();
    $ip_key = 'lx_lead_rl_ip_' . md5($ip);
    $ip_cnt = (int) get_transient($ip_key);
    set_transient($ip_key, $ip_cnt + 1, $ttl);

    if ($normalized_phone !== '') {
        $phone_key = 'lx_lead_rl_ph_' . md5($normalized_phone);
        $ph_cnt    = (int) get_transient($phone_key);
        set_transient($phone_key, $ph_cnt + 1, $ttl);
    }
}

/**
 * Allowed major consumer email provider domains (prevent disposable/fake domains).
 *
 * @return array<int, string>
 */
function lx_woo_get_allowed_major_email_domains()
{
    $domains = [
        // Google
        'gmail.com',
        'googlemail.com',
        // Microsoft
        'outlook.com',
        'outlook.com.vn',
        'hotmail.com',
        'live.com',
        'msn.com',
        // Yahoo
        'yahoo.com',
        'yahoo.com.vn',
        'ymail.com',
        'rocketmail.com',
        // Apple
        'icloud.com',
        'me.com',
        'mac.com',
        // Zoho, Proton, AOL
        'zoho.com',
        'zohomail.com',
        'proton.me',
        'protonmail.com',
        'pm.me',
        'aol.com',
    ];

    if (function_exists('apply_filters')) {
        $domains = apply_filters('lx_woo_allowed_major_email_domains', $domains);
    }

    return is_array($domains) ? $domains : [];
}

/**
 * Common email domain typo map for helpful error suggestions.
 *
 * @return array<string, string>
 */
function lx_woo_get_email_typo_map()
{
    return [
        'gamil.com'    => 'gmail.com',
        'gmial.com'    => 'gmail.com',
        'gnail.com'    => 'gmail.com',
        'gmai.com'     => 'gmail.com',
        'gmail.con'    => 'gmail.com',
        'gmail.co'     => 'gmail.com',
        'gmail.vn'     => 'gmail.com',
        'ggmail.com'   => 'gmail.com',
        'gimail.com'   => 'gmail.com',
        'yahooo.com'   => 'yahoo.com',
        'yaho.com'     => 'yahoo.com',
        'yahoo.con'    => 'yahoo.com',
        'yhoo.com'     => 'yahoo.com',
        'hotnail.com'  => 'hotmail.com',
        'hotmai.com'   => 'hotmail.com',
        'hotmail.con'  => 'hotmail.com',
        'outlok.com'   => 'outlook.com',
        'outloo.com'   => 'outlook.com',
        'outlook.con'  => 'outlook.com',
        'icloud.con'   => 'icloud.com',
        'iclould.com'  => 'icloud.com',
        'icoud.com'    => 'icloud.com',
    ];
}

/**
 * Validate email against major email providers and detect common domain typos.
 *
 * @param string $email Raw email input.
 * @return array{valid:bool,normalized:string,domain:string,message:string}
 */
function lx_woo_validate_major_email($email)
{
    $normalized = strtolower(trim((string) $email));
    $valid_fmt  = function_exists('is_email')
        ? (bool) is_email($normalized)
        : (bool) filter_var($normalized, FILTER_VALIDATE_EMAIL);

    if ($normalized === '' || !$valid_fmt || strpos($normalized, '@') === false) {
        return [
            'valid'      => false,
            'normalized' => $normalized,
            'domain'     => '',
            'message'    => __('Địa chỉ email không hợp lệ. Vui lòng kiểm tra lại.', 'lx-landing'),
        ];
    }

    $parts  = explode('@', $normalized, 2);
    $local  = isset($parts[0]) ? $parts[0] : '';
    $domain = isset($parts[1]) ? trim($parts[1]) : '';

    if ($local === '' || $domain === '') {
        return [
            'valid'      => false,
            'normalized' => $normalized,
            'domain'     => $domain,
            'message'    => __('Địa chỉ email không hợp lệ. Vui lòng kiểm tra lại.', 'lx-landing'),
        ];
    }

    $typos = lx_woo_get_email_typo_map();
    if (isset($typos[$domain])) {
        return [
            'valid'      => false,
            'normalized' => $normalized,
            'domain'     => $domain,
            'message'    => __('Email có thể bị gõ nhầm tên miền (', 'lx-landing') . $domain . ' → ' . $typos[$domain] . __('). Vui lòng kiểm tra lại.', 'lx-landing'),
        ];
    }

    $allowed = lx_woo_get_allowed_major_email_domains();
    if (!in_array($domain, $allowed, true)) {
        return [
            'valid'      => false,
            'normalized' => $normalized,
            'domain'     => $domain,
            'message'    => __('Vui lòng sử dụng email của các hãng phổ biến (Gmail, Outlook, Hotmail, Yahoo, iCloud, Proton, Zoho).', 'lx-landing'),
        ];
    }

    return [
        'valid'      => true,
        'normalized' => $normalized,
        'domain'     => $domain,
        'message'    => '',
    ];
}

/**
 * Validate Checkout submission: anti-spam + Vietnam phone prefix/garbage check + major email provider.
 */
function lx_woo_checkout_lead_guard_validate()
{
    $raw_phone  = isset($_POST['billing_phone']) ? sanitize_text_field(wp_unslash($_POST['billing_phone'])) : '';
    $normalized = lx_woo_normalize_vn_phone($raw_phone);

    $spam_check = lx_woo_check_lead_anti_spam($normalized);
    if ($spam_check['blocked']) {
        wc_add_notice($spam_check['error'], 'error');
        return;
    }

    if (lx_woo_is_vn_phone_mode_enabled() && $raw_phone !== '') {
        $check = lx_woo_validate_vn_phone($raw_phone);
        if (!$check['valid']) {
            wc_add_notice($check['message'], 'error');
        }
    }

    $raw_email = isset($_POST['billing_email']) ? trim((string) wp_unslash($_POST['billing_email'])) : '';
    if ($raw_email !== '') {
        $email_check = lx_woo_validate_major_email($raw_email);
        if (!$email_check['valid']) {
            wc_add_notice($email_check['message'], 'error');
        }
    }
}
add_action('woocommerce_checkout_process', 'lx_woo_checkout_lead_guard_validate', 10);

/**
 * Normalize valid email on posted checkout data.
 *
 * @param array $data Posted checkout data.
 * @return array
 */
function lx_woo_normalize_checkout_posted_phone($data)
{
    if (!empty($data['billing_email'])) {
        $email_check = lx_woo_validate_major_email($data['billing_email']);
        if ($email_check['valid']) {
            $data['billing_email'] = $email_check['normalized'];
        }
    }

    return $data;
}
add_filter('woocommerce_checkout_posted_data', 'lx_woo_normalize_checkout_posted_phone', 10);

/**
 * Query previous WooCommerce orders matching a phone number (HPOS & Legacy CPT safe).
 *
 * @param string $normalized_phone Normalized 10-digit phone.
 * @param int    $exclude_order_id Current order ID to exclude.
 * @return array{total:int,completed:int,active:int,cancelled:int}
 */
function lx_woo_get_phone_order_history($normalized_phone, $exclude_order_id = 0)
{
    $stats = [
        'total'     => 0,
        'completed' => 0,
        'active'    => 0,
        'cancelled' => 0,
    ];

    if ($normalized_phone === '' || strlen($normalized_phone) < 9) {
        return $stats;
    }

    global $wpdb;

    // Match 0xxxxxxxxx, +84xxxxxxxxx, and 84xxxxxxxxx formats
    $variants = [$normalized_phone];
    if (strpos($normalized_phone, '0') === 0) {
        $tail       = substr($normalized_phone, 1);
        $variants[] = '+84' . $tail;
        $variants[] = '84' . $tail;
    }
    $variants     = array_values(array_unique($variants));
    $placeholders = implode(', ', array_fill(0, count($variants), '%s'));

    $use_hpos = class_exists('Automattic\\WooCommerce\\Utilities\\OrderUtil')
        && Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

    $rows = [];
    if ($use_hpos) {
        $orders_table = $wpdb->prefix . 'wc_orders';
        $addr_table   = $wpdb->prefix . 'wc_order_addresses';
        $params       = array_merge($variants, [(int) $exclude_order_id]);
        $sql          = "SELECT DISTINCT o.id, o.status
                         FROM {$orders_table} o
                         INNER JOIN {$addr_table} a ON a.order_id = o.id AND a.address_type = 'billing'
                         WHERE o.type = 'shop_order'
                           AND o.status NOT IN ('trash', 'auto-draft', 'wc-checkout-draft')
                           AND a.phone IN ({$placeholders})
                           AND o.id != %d
                         ORDER BY o.id DESC
                         LIMIT 50";
        $rows         = $wpdb->get_results($wpdb->prepare($sql, $params));
    } else {
        $params = array_merge($variants, [(int) $exclude_order_id]);
        $sql    = "SELECT DISTINCT p.ID AS id, p.post_status AS status
                   FROM {$wpdb->posts} p
                   INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_billing_phone'
                   WHERE p.post_type = 'shop_order'
                     AND p.post_status NOT IN ('trash', 'auto-draft', 'wc-checkout-draft')
                     AND pm.meta_value IN ({$placeholders})
                     AND p.ID != %d
                   ORDER BY p.ID DESC
                   LIMIT 50";
        $rows   = $wpdb->get_results($wpdb->prepare($sql, $params));
    }

    if (!is_array($rows)) {
        return $stats;
    }

    foreach ($rows as $row) {
        $st = str_replace('wc-', '', (string) $row->status);
        $stats['total']++;
        if ($st === 'completed') {
            $stats['completed']++;
        } elseif (in_array($st, ['cancelled', 'failed', 'refunded'], true)) {
            $stats['cancelled']++;
        } elseif (in_array($st, ['processing', 'on-hold', 'pending', 'delivering'], true)) {
            $stats['active']++;
        }
    }

    return $stats;
}

/**
 * Evaluate lead quality score for an order and persist metadata.
 *
 * @param WC_Order $order   Order object.
 * @param array    $context Optional context (`fast_submit`, `phone_recent_count`).
 * @return array{quality:string,label:string,score:int,carrier:string,normalized_phone:string,reasons:array}
 */
function lx_woo_evaluate_and_save_order_lead($order, $context = [])
{
    if (!($order instanceof WC_Order)) {
        return [
            'quality'          => 'clean',
            'label'            => __('Lead sạch', 'lx-landing'),
            'score'            => 80,
            'carrier'          => '',
            'normalized_phone' => '',
            'reasons'          => [],
        ];
    }

    $raw_phone        = trim((string) $order->get_billing_phone());
    $normalized_phone = lx_woo_normalize_vn_phone($raw_phone);
    $carrier          = lx_woo_detect_vn_carrier($normalized_phone);
    $garbage_reason   = lx_woo_is_garbage_vn_phone($normalized_phone);
    $name             = trim((string) $order->get_billing_first_name());
    $email            = trim((string) $order->get_billing_email());
    $address          = trim((string) $order->get_billing_address_1());
    $city             = trim((string) $order->get_billing_city());
    $state            = trim((string) $order->get_billing_state());

    if (empty($context)) {
        $spam_ctx = lx_woo_check_lead_anti_spam($normalized_phone);
    } else {
        $spam_ctx = $context;
    }

    $fast_submit        = !empty($spam_ctx['fast_submit']);
    $phone_recent_count = isset($spam_ctx['phone_recent_count']) ? (int) $spam_ctx['phone_recent_count'] : 0;

    $history = lx_woo_get_phone_order_history($normalized_phone, (int) $order->get_id());

    $score   = 80;
    $reasons = [];

    if ($carrier !== '') {
        $score += 10;
    } elseif ($raw_phone !== '') {
        $score -= 15;
        $reasons[] = __('Đầu số chưa xác định nhà mạng VN', 'lx-landing');
    }

    if ($garbage_reason !== '') {
        $score -= 40;
        $reasons[] = __('SĐT có dấu hiệu số rác/thử nghiệm', 'lx-landing');
    }

    if ($history['completed'] >= 2) {
        $score += 20;
    } elseif ($history['completed'] === 1) {
        $score += 15;
    }

    if ($history['cancelled'] > 0 && $history['completed'] === 0) {
        $penalty   = ($history['cancelled'] >= 2) ? 50 : 35;
        $score    -= $penalty;
        $reasons[] = __('SĐT từng hủy/thất bại', 'lx-landing') . ' ' . $history['cancelled'] . ' ' . __('đơn', 'lx-landing');
    } elseif ($history['cancelled'] > $history['completed'] && $history['cancelled'] >= 2) {
        $score    -= 25;
        $reasons[] = __('Tỷ lệ hủy đơn trước đó cao', 'lx-landing');
    }

    if ($phone_recent_count >= 1) {
        $score    -= 25;
        $reasons[] = __('Đặt lặp lại trong 15 phút', 'lx-landing');
    }

    if ($fast_submit) {
        $score    -= 30;
        $reasons[] = __('Gửi form quá nhanh (<2 giây)', 'lx-landing');
    }

    $clean_name = preg_replace('/\s+/u', '', $name);
    if (mb_strlen($clean_name, 'UTF-8') < 2 || preg_match('/^(test|asdf|qwer|admin|abc)+$/i', $clean_name)) {
        $score    -= 25;
        $reasons[] = __('Tên khách có dấu hiệu test/không rõ', 'lx-landing');
    }

    if ($email !== '' && strpos($email, '@longxemer.vn') === false) {
        $email_check = lx_woo_validate_major_email($email);
        if ($email_check['valid']) {
            $local_part = explode('@', $email_check['normalized'], 2)[0];
            if (preg_match('/^(test|asdf|qwer|fake|demo)[0-9]*$/i', $local_part)) {
                $score    -= 15;
                $reasons[] = __('Email có dấu hiệu thử nghiệm', 'lx-landing');
            } else {
                $score += 5;
            }
        } else {
            $score    -= 15;
            $reasons[] = __('Email không thuộc nhà cung cấp phổ biến', 'lx-landing');
        }
    }

    if ($address !== '' && $address !== 'Đặt mua nhanh' && ($state !== '' || $city !== '')) {
        $score += 5;
    }

    $score = max(0, min(100, (int) $score));

    if ($history['completed'] > 0 && $history['cancelled'] <= $history['completed'] && $score >= 75) {
        $quality = 'trusted';
        $label   = __('Khách uy tín', 'lx-landing');
    } elseif ($score >= 65) {
        $quality = 'clean';
        $label   = __('Lead sạch', 'lx-landing');
    } else {
        $quality = 'suspect';
        $label   = __('Cần kiểm tra', 'lx-landing');
    }

    $reasons_str = implode('; ', $reasons);

    $order->update_meta_data('_lx_phone_normalized', $normalized_phone);
    $order->update_meta_data('_lx_phone_carrier', $carrier);
    $order->update_meta_data('_lx_lead_score', $score);
    $order->update_meta_data('_lx_lead_quality', $quality);
    $order->update_meta_data('_lx_lead_label', $label);
    $order->update_meta_data('_lx_lead_reasons', $reasons_str);
    $order->save();

    lx_woo_record_lead_rate_limit($normalized_phone);

    if ($quality === 'suspect' && $reasons_str !== '') {
        $order->add_order_note(
            __('Cảnh báo lọc Lead', 'lx-landing') . ' (' . $score . '/100): ' . $reasons_str,
            0,
            false
        );
    }

    return [
        'quality'          => $quality,
        'label'            => $label,
        'score'            => $score,
        'carrier'          => $carrier,
        'normalized_phone' => $normalized_phone,
        'reasons'          => $reasons,
    ];
}

/**
 * Evaluate lead quality immediately when standard WooCommerce checkout creates an order
 * (priority 5 runs before Telegram notification at priority 10).
 *
 * @param int      $order_id    Order ID.
 * @param array    $posted_data Posted data.
 * @param WC_Order $order       Order object.
 */
function lx_woo_checkout_evaluate_order_lead($order_id, $posted_data, $order)
{
    if (!($order instanceof WC_Order) && $order_id) {
        $order = wc_get_order($order_id);
    }
    if (!($order instanceof WC_Order)) {
        return;
    }

    lx_woo_evaluate_and_save_order_lead($order);
}
add_action('woocommerce_checkout_order_processed', 'lx_woo_checkout_evaluate_order_lead', 5, 3);
