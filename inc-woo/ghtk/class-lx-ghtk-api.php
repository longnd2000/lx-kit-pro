<?php
/**
 * LX Kit Pro — GHTK (Giao Hàng Tiết Kiệm) REST API Client
 *
 * Tuân thủ tài liệu chính thức: https://api.ghtk.vn/docs/submit-order/calculate-shipping-fee
 * - Staging:    https://services-staging.ghtklab.com
 * - Production: https://services.giaohangtietkiem.vn
 * - Headers:    Token, X-Client-Source
 * - Calculate:  GET  /services/shipment/fee (weight: gram)
 * - Pick List:  GET  /services/shipment/list_pick_add
 * - Submit:     POST /services/shipment/order/?ver=1.5 (products[].weight: kg)
 * - Status:     GET  /services/shipment/v2/{tracking_order}
 * - Cancel:     POST /services/shipment/cancel/{tracking_order}
 * - Webhook:    POST /wp-json/lx-kit/v1/ghtk/webhook
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_GHTK_API
{
    const STAGING_BASE = 'https://services-staging.ghtklab.com';
    const PROD_BASE    = 'https://services.giaohangtietkiem.vn';
    const OPTION_LOGS  = 'lx_ghtk_api_logs';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'register_webhook_route']);
    }

    /**
     * Lấy Base URL theo môi trường đang chọn (sandbox/staging hoặc production).
     */
    public static function get_base_url()
    {
        $env = (string) lx_ghtk_get_opt('lx_woo_ghtk_env', 'production');
        return ($env === 'staging' || $env === 'sandbox') ? self::STAGING_BASE : self::PROD_BASE;
    }

    /**
     * Kiểm tra chế độ Giả lập / Demo (không cần tài khoản Staging/Production).
     */
    public static function is_mock_mode()
    {
        return (string) lx_ghtk_get_opt('lx_woo_ghtk_env', 'production') === 'mock';
    }

    /**
     * Kiểm tra đã cấu hình API Token chưa (hoặc đang chạy Mock/Demo).
     */
    public static function has_credentials()
    {
        if (self::is_mock_mode()) {
            return true;
        }
        return trim((string) lx_ghtk_get_opt('lx_woo_ghtk_token', '')) !== '';
    }

    /**
     * Headers xác thực chuẩn GHTK.
     */
    private static function get_headers($json = false)
    {
        $token        = trim((string) lx_ghtk_get_opt('lx_woo_ghtk_token', ''));
        $partner_code = trim((string) lx_ghtk_get_opt('lx_woo_ghtk_partner_code', ''));
        $headers      = [
            'Token' => $token,
        ];
        if ($partner_code !== '') {
            $headers['X-Client-Source'] = $partner_code;
        }
        if ($json) {
            $headers['Content-Type'] = 'application/json';
        }
        return $headers;
    }

    /**
     * Gửi HTTP request tới GHTK API.
     *
     * @param string     $method GET|POST
     * @param string     $path   VD: /services/shipment/fee
     * @param array|null $data   Query params (GET) hoặc JSON body (POST)
     * @return array|WP_Error
     */
    public static function request($method, $path, $data = null)
    {
        if (!self::has_credentials()) {
            return new WP_Error('ghtk_missing_token', __('Chưa cấu hình GHTK API Token.', 'lx-landing'));
        }

        $method = strtoupper($method);
        $url    = rtrim(self::get_base_url(), '/') . '/' . ltrim($path, '/');

        $args = [
            'method'  => $method,
            'headers' => self::get_headers($method === 'POST' && $data !== null),
            'timeout' => 18,
        ];

        if ($method === 'GET' && is_array($data) && !empty($data)) {
            $url = add_query_arg($data, $url);
        } elseif ($method === 'POST' && $data !== null) {
            $args['body'] = wp_json_encode($data, JSON_UNESCAPED_UNICODE);
        }

        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            self::log($method . ' ' . $path . ' WP_Error: ' . $response->get_error_message());
            return $response;
        }

        $code    = (int) wp_remote_retrieve_response_code($response);
        $raw     = wp_remote_retrieve_body($response);
        $decoded = $raw !== '' ? json_decode($raw, true) : [];

        if ($code < 200 || $code >= 300 || !is_array($decoded)) {
            $msg = is_array($decoded) && !empty($decoded['message']) ? $decoded['message'] : ('HTTP ' . $code);
            self::log(sprintf('%s %s -> HTTP %d: %s', $method, $path, $code, mb_substr($raw, 0, 500)));
            return new WP_Error('ghtk_http_error', sprintf(__('Lỗi GHTK (%1$d): %2$s', 'lx-landing'), $code, $msg), [
                'status' => $code,
                'body'   => $decoded,
            ]);
        }

        if (isset($decoded['success']) && $decoded['success'] === false) {
            $msg = !empty($decoded['message']) ? (string) $decoded['message'] : __('GHTK trả về lỗi không xác định.', 'lx-landing');
            self::log(sprintf('%s %s -> success=false: %s', $method, $path, mb_substr($raw, 0, 500)));
            return new WP_Error('ghtk_api_error', $msg, ['body' => $decoded]);
        }

        self::log(sprintf('%s %s -> HTTP %d OK', $method, $path, $code), true);
        return $decoded;
    }

    /**
     * Lấy danh sách kho lấy hàng từ tài khoản GHTK (`GET /services/shipment/list_pick_add`).
     *
     * @return array|WP_Error
     */
    public static function get_pick_addresses()
    {
        if (self::is_mock_mode()) {
            self::log('[MOCK] Trả về 2 kho lấy hàng GHTK giả lập.', true);
            return [
                [
                    'pick_address_id' => 'MOCK-PICK-1',
                    'pick_name'       => 'Kho Hà Nội (Demo)',
                    'address'         => 'Số 8 Phạm Hùng, Quận Cầu Giấy, Thành phố Hà Nội',
                    'pick_tel'        => '0912345678',
                ],
                [
                    'pick_address_id' => 'MOCK-PICK-2',
                    'pick_name'       => 'Kho TP. Hồ Chí Minh (Demo)',
                    'address'         => '123 Nam Kỳ Khởi Nghĩa, Quận 1, Thành phố Hồ Chí Minh',
                    'pick_tel'        => '0987654321',
                ],
            ];
        }
        $res = self::request('GET', '/services/shipment/list_pick_add');
        if (is_wp_error($res)) {
            return $res;
        }
        return isset($res['data']) && is_array($res['data']) ? $res['data'] : [];
    }

    /**
     * Lấy thông tin kho lấy hàng hiện tại từ cấu hình.
     * Nếu có `pick_address_id` thì ưu tiên theo chuẩn GHTK API.
     */
    public static function get_origin_config()
    {
        return [
            'pick_address_id' => trim((string) lx_ghtk_get_opt('lx_woo_ghtk_pick_address_id', '')),
            'pick_name'       => trim((string) lx_ghtk_get_opt('lx_woo_ghtk_pick_name', get_bloginfo('name'))),
            'pick_tel'        => trim((string) lx_ghtk_get_opt('lx_woo_ghtk_pick_tel', '')),
            'pick_province'   => trim((string) lx_ghtk_get_opt('lx_woo_ghtk_pick_province', '')),
            'pick_district'   => trim((string) lx_ghtk_get_opt('lx_woo_ghtk_pick_district', '')),
            'pick_ward'       => trim((string) lx_ghtk_get_opt('lx_woo_ghtk_pick_ward', '')),
            'pick_address'    => trim((string) lx_ghtk_get_opt('lx_woo_ghtk_pick_address', (string) get_option('woocommerce_store_address', ''))),
        ];
    }

    /**
     * Tính phí ship trực tiếp qua GHTK (`GET /services/shipment/fee`).
     *
     * @param array $params
     * @return array|WP_Error
     */
    public static function calculate_fee(array $params)
    {
        if (isset($params['value']) && (int) $params['value'] <= 0) {
            unset($params['value']);
        }
        if (self::is_mock_mode()) {
            return self::calculate_mock_fee($params);
        }
        $res = self::request('GET', '/services/shipment/fee', $params);
        if (is_wp_error($res)) {
            return $res;
        }
        if (empty($res['fee']) || !is_array($res['fee'])) {
            return new WP_Error('ghtk_no_fee', __('GHTK không trả về thông tin phí vận chuyển.', 'lx-landing'));
        }
        $fee = $res['fee'];
        if (isset($fee['delivery']) && !$fee['delivery']) {
            return new WP_Error('ghtk_not_supported', __('GHTK hiện không hỗ trợ giao tuyến địa chỉ này.', 'lx-landing'));
        }
        return $fee;
    }

    /**
     * Tính phí GHTK giả lập sát thực tế (nội thành / liên tỉnh / đường bay / cân nặng / bảo hiểm).
     */
    private static function calculate_mock_fee(array $params)
    {
        $origin_prov = (string) ($params['pick_province'] ?? 'Thành phố Hà Nội');
        $dest_prov   = (string) ($params['province'] ?? '');
        $weight_g    = max(100, (int) ($params['weight'] ?? 500));
        $value       = max(0, (int) ($params['value'] ?? 0));
        $transport   = ($params['transport'] ?? 'road') === 'fly' ? 'fly' : 'road';

        $norm = static function ($p) {
            if (function_exists('lx_kit_vn3_normalize_province')) {
                return lx_kit_vn3_normalize_province($p);
            }
            return mb_strtolower(trim((string) $p), 'UTF-8');
        };
        $same_prov = ($dest_prov !== '' && $norm($origin_prov) === $norm($dest_prov));
        $north = ['hà nội','hải phòng','bắc ninh','hưng yên','quảng ninh','hải dương','vĩnh phúc','phú thọ','thái nguyên','nam định','ninh bình','thái bình','hà nam','bắc giang','lạng sơn','cao bằng','bắc kạn','tuyên quang','lào cai','yên bái','hà giang','điện biên','lai châu','sơn la','hòa bình'];
        $same_region = $same_prov || (in_array($norm($origin_prov), $north, true) === in_array($norm($dest_prov), $north, true));

        if ($same_prov) {
            $base  = 16500;
            $route = ($dest_prov ?: $origin_prov) . ' - Nội thành (Demo)';
        } elseif ($same_region) {
            $base  = 25000;
            $route = 'Liên tỉnh nội miền (Demo)';
        } else {
            $base  = 32000;
            $route = 'Liên miền (Demo)';
        }

        $extra_steps   = $weight_g > 500 ? (int) ceil(($weight_g - 500) / 500) : 0;
        $weight_fee    = $extra_steps * 5000;
        $fly_surcharge = ($transport === 'fly' && !$same_prov) ? 12000 : 0;
        $insurance_fee = $value >= 1000000 ? (int) round(($value * 0.005) / 500) * 500 : 0;
        $ship_only     = $base + $weight_fee + $fly_surcharge;
        $total         = $ship_only + $insurance_fee;

        self::log(sprintf('[MOCK] Fee GHTK (%s, %dg, %s) -> %s đ', $route, $weight_g, $transport, number_format($total, 0, ',', '.')), true);

        return [
            'name'          => $route,
            'fee'           => $total,
            'ship_fee_only' => $ship_only,
            'insurance_fee' => $insurance_fee,
            'extFees'       => [],
            'delivery'      => true,
            'is_mock'       => true,
        ];
    }

    /**
     * Tính tổng khối lượng giỏ hàng (gram) theo đơn vị cân nặng WooCommerce.
     */
    public static function calculate_package_weight_grams(array $contents)
    {
        $def_item_g = max(50, (int) lx_ghtk_get_opt('lx_woo_ghtk_default_weight_g', 500));
        $unit       = strtolower((string) get_option('woocommerce_weight_unit', 'kg'));
        $total_g    = 0;

        foreach ($contents as $item) {
            if (empty($item['data']) || !($item['data'] instanceof WC_Product)) {
                continue;
            }
            $product = $item['data'];
            if (!$product->needs_shipping()) {
                continue;
            }
            $qty   = max(1, (int) ($item['quantity'] ?? 1));
            $w_raw = (float) $product->get_weight();
            if ($w_raw > 0) {
                switch ($unit) {
                    case 'g':
                        $item_g = $w_raw;
                        break;
                    case 'lbs':
                        $item_g = $w_raw * 453.592;
                        break;
                    case 'oz':
                        $item_g = $w_raw * 28.3495;
                        break;
                    default: // kg
                        $item_g = $w_raw * 1000;
                        break;
                }
            } else {
                $item_g = $def_item_g;
            }
            $total_g += $item_g * $qty;
        }

        return max(100, (int) round($total_g));
    }

    /**
     * Tính phí ship GHTK cho WooCommerce shipping package.
     *
     * @param array  $package
     * @param string $transport 'road'|'fly'
     * @return array|WP_Error
     */
    public static function calculate_checkout_quote(array $package, $transport = 'road')
    {
        if (!self::has_credentials()) {
            return new WP_Error('ghtk_missing_token', __('Chưa cấu hình GHTK API Token để tính phí vận chuyển.', 'lx-landing'));
        }

        $dest     = $package['destination'] ?? [];
        $province = trim((string) ($dest['state'] ?? ''));
        $district = trim((string) ($dest['city'] ?? ''));
        $ward     = function_exists('lx_kit_vn3_get_package_ward') ? lx_kit_vn3_get_package_ward($package) : '';
        $street   = trim((string) ($dest['address'] ?? ($dest['address_1'] ?? '')));

        if ($province === '' || $district === '') {
            return new WP_Error('ghtk_incomplete_address', __('Vui lòng chọn Tỉnh/TP và Quận/Huyện để tính phí GHTK.', 'lx-landing'));
        }

        $origin = self::get_origin_config();
        $params = [
            'province'  => $province,
            'district'  => $district,
            'weight'    => self::calculate_package_weight_grams($package['contents'] ?? []),
            'transport' => in_array($transport, ['road', 'fly'], true) ? $transport : 'road',
        ];

        if ($ward !== '') {
            $params['ward'] = $ward;
        }
        if ($street !== '') {
            $params['address'] = $street;
        }

        if ($origin['pick_address_id'] !== '') {
            $params['pick_address_id'] = $origin['pick_address_id'];
        } else {
            if ($origin['pick_province'] === '' || $origin['pick_district'] === '') {
                if (self::is_mock_mode()) {
                    $params['pick_province'] = $origin['pick_province'] !== '' ? $origin['pick_province'] : 'Thành phố Hà Nội';
                    $params['pick_district'] = $origin['pick_district'] !== '' ? $origin['pick_district'] : 'Quận Cầu Giấy';
                } else {
                    return new WP_Error('ghtk_missing_origin', __('Chưa cấu hình địa chỉ lấy hàng (pick_address_id hoặc Tỉnh/Quận kho) trong Vận chuyển → GHTK.', 'lx-landing'));
                }
            } else {
                $params['pick_province'] = $origin['pick_province'];
                $params['pick_district'] = $origin['pick_district'];
            }
            if ($origin['pick_ward'] !== '') {
                $params['pick_ward'] = $origin['pick_ward'];
            }
            if ($origin['pick_address'] !== '') {
                $params['pick_address'] = $origin['pick_address'];
            }
        }

        $insurance_on = !empty(lx_ghtk_get_opt('lx_woo_ghtk_insurance_enable', 1));
        $cart_value   = isset($package['contents_cost']) ? (int) round((float) $package['contents_cost']) : 0;
        if ($insurance_on && $cart_value > 0) {
            $params['value'] = $cart_value;
        }

        $cache_key = 'lx_ghtk_fee_' . md5(self::get_base_url() . '|' . wp_json_encode($params));
        $cached    = get_transient($cache_key);
        if (is_array($cached) && isset($cached['amount'])) {
            return $cached;
        }

        $fee = self::calculate_fee($params);
        if (is_wp_error($fee)) {
            return $fee;
        }

        $is_freeship = !empty(lx_ghtk_get_opt('lx_woo_ghtk_is_freeship', 0));
        $total_fee   = $is_freeship ? 0.0 : (float) ($fee['fee'] ?? 0);

        $result = [
            'amount'        => max(0.0, $total_fee),
            'raw_fee'       => (float) ($fee['fee'] ?? 0),
            'ship_fee_only' => (float) ($fee['ship_fee_only'] ?? ($fee['fee'] ?? 0)),
            'insurance_fee' => (float) ($fee['insurance_fee'] ?? 0),
            'ext_fees'      => isset($fee['extFees']) && is_array($fee['extFees']) ? $fee['extFees'] : [],
            'route_name'    => (string) ($fee['name'] ?? ''),
            'transport'     => $params['transport'],
            'weight_g'      => $params['weight'],
            'delivery'      => true,
            'is_mock'       => !empty($fee['is_mock']),
        ];

        set_transient($cache_key, $result, 5 * MINUTE_IN_SECONDS);
        return $result;
    }

    /**
     * Đẩy đơn hàng lên GHTK (`POST /services/shipment/order/?ver=1.5`).
     * Lưu ý: products[].weight dùng đơn vị KG (khác với API tính phí dùng GRAM).
     *
     * @param WC_Order $order
     * @return array|WP_Error
     */
    public static function create_order_for_wc_order(WC_Order $order)
    {
        if (!self::has_credentials()) {
            return new WP_Error('ghtk_missing_token', __('Chưa cấu hình GHTK API Token.', 'lx-landing'));
        }

        $origin     = self::get_origin_config();
        $def_item_g = max(50, (int) lx_ghtk_get_opt('lx_woo_ghtk_default_weight_g', 500));
        $unit       = strtolower((string) get_option('woocommerce_weight_unit', 'kg'));

        $products = [];
        foreach ($order->get_items() as $item) {
            if (!$item instanceof WC_Order_Item_Product) {
                continue;
            }
            $product = $item->get_product();
            if ($product && !$product->needs_shipping()) {
                continue;
            }
            $qty = max(1, (int) $item->get_quantity());
            $w_kg = $def_item_g / 1000;
            if ($product && (float) $product->get_weight() > 0) {
                $w_raw = (float) $product->get_weight();
                switch ($unit) {
                    case 'g':
                        $w_kg = $w_raw / 1000;
                        break;
                    case 'lbs':
                        $w_kg = $w_raw * 0.453592;
                        break;
                    case 'oz':
                        $w_kg = $w_raw * 0.0283495;
                        break;
                    default:
                        $w_kg = $w_raw;
                        break;
                }
            }
            $p_row = [
                'name'     => mb_substr(wp_strip_all_tags($item->get_name()) ?: 'San pham', 0, 200),
                'weight'   => max(0.05, round($w_kg, 2)),
                'quantity' => $qty,
            ];
            if ($product && $product->get_sku() !== '') {
                $p_row['product_code'] = $product->get_sku();
            }
            $products[] = $p_row;
        }

        if (empty($products)) {
            return new WP_Error('ghtk_no_products', __('Đơn hàng không có sản phẩm cần giao.', 'lx-landing'));
        }

        $province = trim((string) ($order->get_shipping_state() ?: $order->get_billing_state()));
        $district = trim((string) ($order->get_shipping_city() ?: $order->get_billing_city()));
        $ward     = function_exists('lx_kit_vn3_get_order_ward') ? lx_kit_vn3_get_order_ward($order, 'shipping') : '';
        $street   = trim((string) ($order->get_shipping_address_1() ?: $order->get_billing_address_1()));

        if ($province === '' || $district === '' || $street === '') {
            return new WP_Error('ghtk_incomplete_order_addr', __('Đơn hàng thiếu Tỉnh/TP, Quận/Huyện hoặc Địa chỉ cụ thể.', 'lx-landing'));
        }

        $rec_name = trim($order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name());
        if ($rec_name === '') {
            $rec_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
        }
        $rec_tel = self::sanitize_vn_phone($order->get_shipping_phone() ?: $order->get_billing_phone());
        if ($rec_tel === '') {
            return new WP_Error('ghtk_missing_phone', __('Đơn hàng thiếu số điện thoại người nhận.', 'lx-landing'));
        }

        $is_cod      = ($order->get_payment_method() === 'cod');
        $is_freeship = !empty(lx_ghtk_get_opt('lx_woo_ghtk_is_freeship', 0)) ? 1 : 0;

        // Xác định hình thức vận chuyển (road/fly) theo lựa chọn của khách trên đơn
        $transport = (string) $order->get_meta('_lx_ghtk_transport');
        if (!in_array($transport, ['road', 'fly'], true)) {
            $cfg_t = (string) lx_ghtk_get_opt('lx_woo_ghtk_transport', 'road');
            $transport = ($cfg_t === 'fly') ? 'fly' : 'road';
        }

        $partner_id = 'LX-' . $order->get_id() . '-' . time();
        $order_data = [
            'id'          => $partner_id,
            'name'        => $rec_name !== '' ? $rec_name : 'Khách hàng',
            'tel'         => $rec_tel,
            'address'     => $street,
            'province'    => $province,
            'district'    => $district,
            'hamlet'      => 'Khác',
            'is_freeship' => $is_freeship,
            'pick_money'  => $is_cod ? (int) round((float) $order->get_total()) : 0,
            'value'       => (int) round((float) $order->get_subtotal()),
            'note'        => mb_substr((string) $order->get_customer_note(), 0, 120),
            'transport'   => $transport,
        ];
        if ($ward !== '') {
            $order_data['ward'] = $ward;
        }

        if ($origin['pick_address_id'] !== '') {
            $order_data['pick_address_id'] = $origin['pick_address_id'];
        } else {
            if ($origin['pick_province'] === '' || $origin['pick_district'] === '') {
                return new WP_Error('ghtk_missing_origin', __('Chưa cấu hình kho lấy hàng GHTK.', 'lx-landing'));
            }
            $order_data['pick_province'] = $origin['pick_province'];
            $order_data['pick_district'] = $origin['pick_district'];
            if ($origin['pick_ward'] !== '') {
                $order_data['pick_ward'] = $origin['pick_ward'];
            }
            if ($origin['pick_address'] !== '') {
                $order_data['pick_address'] = $origin['pick_address'];
            }
        }
        $order_data['pick_name'] = $origin['pick_name'] !== '' ? $origin['pick_name'] : get_bloginfo('name');
        $pick_tel = self::sanitize_vn_phone($origin['pick_tel']);
        if ($pick_tel !== '') {
            $order_data['pick_tel'] = $pick_tel;
        }

        $payload = [
            'products' => $products,
            'order'    => $order_data,
        ];

        if (self::is_mock_mode()) {
            $mock_label = 'MOCK-GHTK-S1.' . $order->get_id() . '.' . wp_rand(1000, 9999);
            $mock_fee   = (float) $order->get_shipping_total() ?: 25000;
            $est_pick   = wp_date('d/m/Y', time() + DAY_IN_SECONDS) . ' (Ca sáng)';
            $est_deliv  = wp_date('d/m/Y', time() + 2 * DAY_IN_SECONDS) . ' (Ca chiều)';

            $order->update_meta_data('_lx_ghtk_label', $mock_label);
            $order->update_meta_data('_lx_ghtk_partner_id', $partner_id);
            $order->update_meta_data('_lx_ghtk_status_id', '2');
            $order->update_meta_data('_lx_ghtk_status_text', self::get_status_label(2) . ' (Demo)');
            $order->update_meta_data('_lx_ghtk_actual_fee', $mock_fee);
            $order->update_meta_data('_lx_ghtk_est_pick_time', $est_pick);
            $order->update_meta_data('_lx_ghtk_est_deliver_time', $est_deliv);
            $order->update_meta_data('_lx_ghtk_is_mock', '1');
            $order->save();
            $order->add_order_note(sprintf(__('[GIẢ LẬP] Đã tạo vận đơn GHTK Demo: %s', 'lx-landing'), $mock_label));
            self::log('[MOCK] Create GHTK order ' . $mock_label . ' for WC #' . $order->get_id(), true);

            return [
                'success' => true,
                'order'   => [
                    'label'                  => $mock_label,
                    'partner_id'             => $partner_id,
                    'status_id'              => 2,
                    'fee'                    => $mock_fee,
                    'estimated_pick_time'    => $est_pick,
                    'estimated_deliver_time' => $est_deliv,
                ],
                'is_mock' => true,
            ];
        }

        $res = self::request('POST', '/services/shipment/order/?ver=1.5', $payload);
        if (is_wp_error($res)) {
            $data = $res->get_error_data();
            $body = is_array($data) && isset($data['body']) ? $data['body'] : [];
            if (!empty($body['error']['code']) && $body['error']['code'] === 'ORDER_ID_EXIST' && !empty($body['error']['ghtk_label'])) {
                $existing_label = sanitize_text_field($body['error']['ghtk_label']);
                $order->update_meta_data('_lx_ghtk_label', $existing_label);
                $order->save();
                return ['order' => ['label' => $existing_label, 'partner_id' => $partner_id]];
            }
            return $res;
        }

        if (!empty($res['order']['label'])) {
            $label = sanitize_text_field($res['order']['label']);
            $order->update_meta_data('_lx_ghtk_label', $label);
            $order->update_meta_data('_lx_ghtk_partner_id', $partner_id);
            $order->update_meta_data('_lx_ghtk_status_id', (string) ($res['order']['status_id'] ?? '1'));
            $order->update_meta_data('_lx_ghtk_status_text', self::get_status_label((int) ($res['order']['status_id'] ?? 1)));
            if (isset($res['order']['fee'])) {
                $order->update_meta_data('_lx_ghtk_actual_fee', (float) $res['order']['fee']);
            }
            if (!empty($res['order']['estimated_pick_time'])) {
                $order->update_meta_data('_lx_ghtk_est_pick_time', sanitize_text_field($res['order']['estimated_pick_time']));
            }
            if (!empty($res['order']['estimated_deliver_time'])) {
                $order->update_meta_data('_lx_ghtk_est_deliver_time', sanitize_text_field($res['order']['estimated_deliver_time']));
            }
            $order->save();
            $order->add_order_note(sprintf(
                __('Đã tạo vận đơn GHTK: %1$s (Phí GHTK: %2$s)', 'lx-landing'),
                $label,
                isset($res['order']['fee']) ? wc_price((float) $res['order']['fee']) : '—'
            ));
        }

        return $res;
    }

    /**
     * Kiểm tra trạng thái đơn hàng GHTK (`GET /services/shipment/v2/{tracking_order}`).
     */
    public static function get_order_status($label)
    {
        if (self::is_mock_mode() || strpos((string) $label, 'MOCK-GHTK-') === 0) {
            self::log('[MOCK] Check status ' . $label . ' -> 4 (Đang giao hàng)', true);
            return [
                'success' => true,
                'order'   => [
                    'label_id'    => (string) $label,
                    'status'      => 4,
                    'status_text' => self::get_status_label(4) . ' (Demo)',
                ],
                'is_mock' => true,
            ];
        }
        return self::request('GET', '/services/shipment/v2/' . rawurlencode((string) $label));
    }

    /**
     * Hủy đơn hàng GHTK (`POST /services/shipment/cancel/{tracking_order}`).
     */
    public static function cancel_order($label)
    {
        if (self::is_mock_mode() || strpos((string) $label, 'MOCK-GHTK-') === 0) {
            self::log('[MOCK] Cancel GHTK order ' . $label, true);
            return ['success' => true, 'message' => 'Canceled (Demo)', 'is_mock' => true];
        }
        return self::request('POST', '/services/shipment/cancel/' . rawurlencode((string) $label));
    }

    /**
     * Bảng nhãn trạng thái GHTK theo status_id.
     */
    public static function get_status_label($status_id)
    {
        $map = [
            -1  => __('Đã hủy đơn hàng', 'lx-landing'),
            1   => __('Chưa tiếp nhận', 'lx-landing'),
            2   => __('Đã tiếp nhận', 'lx-landing'),
            3   => __('Đã lấy hàng / Nhập kho', 'lx-landing'),
            4   => __('Đang giao hàng', 'lx-landing'),
            5   => __('Đã giao hàng / Chưa đối soát', 'lx-landing'),
            6   => __('Đã đối soát', 'lx-landing'),
            7   => __('Không lấy được hàng', 'lx-landing'),
            8   => __('Hoãn lấy hàng', 'lx-landing'),
            9   => __('Không giao được hàng', 'lx-landing'),
            10  => __('Delay giao hàng', 'lx-landing'),
            11  => __('Đã đối soát công nợ trả hàng', 'lx-landing'),
            12  => __('Đã điều phối lấy hàng', 'lx-landing'),
            13  => __('Đơn hàng bồi hoàn', 'lx-landing'),
            20  => __('Đang trả hàng', 'lx-landing'),
            21  => __('Đã trả hàng', 'lx-landing'),
            45  => __('Shipper báo đã giao hàng', 'lx-landing'),
            49  => __('Shipper báo không giao được', 'lx-landing'),
            123 => __('Shipper báo đã lấy hàng', 'lx-landing'),
            127 => __('Shipper báo không lấy được hàng', 'lx-landing'),
            128 => __('Shipper báo delay lấy hàng', 'lx-landing'),
            410 => __('Shipper báo delay giao hàng', 'lx-landing'),
        ];
        $id = (int) $status_id;
        return $map[$id] ?? ('Status ' . $id);
    }

    /**
     * Đồng bộ trạng thái đơn hàng WooCommerce từ GHTK status_id.
     */
    public static function sync_wc_order_status_from_ghtk(WC_Order $order, $status_id, $reason = '')
    {
        $id      = (int) $status_id;
        $current = $order->get_status();

        if (in_array($id, [5, 6], true) && $current !== 'ghtk-delivered') {
            $order->update_status('ghtk-delivered', sprintf(__('GHTK xác nhận giao hàng thành công (%s).', 'lx-landing'), self::get_status_label($id)));
            return;
        }

        if (in_array($id, [-1, 7, 9, 20, 21], true) && $current !== 'ghtk-failed') {
            $msg = sprintf(__('GHTK cập nhật: %s.', 'lx-landing'), self::get_status_label($id));
            if ($reason !== '') {
                $msg .= ' ' . __('Lý do:', 'lx-landing') . ' ' . $reason;
            }
            $order->update_status('ghtk-failed', $msg);
        }
    }

    /**
     * Lấy hoặc khởi tạo token bảo vệ Webhook GHTK.
     */
    public static function get_webhook_token()
    {
        $token = trim((string) lx_ghtk_get_opt('lx_woo_ghtk_webhook_secret', ''));
        if ($token === '') {
            $token = 'lxghtk_' . bin2hex(random_bytes(16));
            update_option('options_lx_woo_ghtk_webhook_secret', $token, false);
        }
        return $token;
    }

    /**
     * Đăng ký Webhook URL nhận callback trạng thái từ GHTK.
     */
    public static function register_webhook_route()
    {
        register_rest_route('lx-kit/v1', '/ghtk/webhook', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_webhook'],
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * Xử lý callback Webhook từ GHTK.
     */
    public static function handle_webhook(WP_REST_Request $request)
    {
        $expected = self::get_webhook_token();
        $provided = trim((string) $request->get_param('token'));
        if ($provided === '') {
            $provided = trim((string) $request->get_header('x-ghtk-token'));
        }
        if ($provided === '') {
            $auth = trim((string) $request->get_header('authorization'));
            if (stripos($auth, 'Bearer ') === 0) {
                $provided = trim(substr($auth, 7));
            } elseif ($auth !== '') {
                $provided = $auth;
            }
        }

        if ($provided === '' || !hash_equals($expected, $provided)) {
            return new WP_REST_Response(['error' => 'Unauthorized'], 401);
        }

        $payload = $request->get_json_params();
        if (!is_array($payload) || empty($payload)) {
            $payload = $request->get_body_params();
        }
        if (!is_array($payload) || empty($payload['label_id'])) {
            return new WP_REST_Response(['error' => 'Invalid payload'], 400);
        }

        $label_id  = sanitize_text_field($payload['label_id']);
        $status_id = isset($payload['status_id']) ? (int) $payload['status_id'] : 0;
        $reason    = sanitize_text_field($payload['reason'] ?? '');

        $orders = wc_get_orders([
            'limit'      => 1,
            'meta_key'   => '_lx_ghtk_label',
            'meta_value' => $label_id,
        ]);

        if (!empty($orders[0])) {
            /** @var WC_Order $order */
            $order = $orders[0];
            $label_text = self::get_status_label($status_id);
            $order->update_meta_data('_lx_ghtk_status_id', (string) $status_id);
            $order->update_meta_data('_lx_ghtk_status_text', $label_text);
            if ($reason !== '') {
                $order->update_meta_data('_lx_ghtk_last_reason', $reason);
            }
            if (isset($payload['fee'])) {
                $order->update_meta_data('_lx_ghtk_actual_fee', (float) $payload['fee']);
            }
            $order->save();

            $note = sprintf(__('GHTK Webhook [%1$s]: %2$s (mã %3$d)', 'lx-landing'), $label_id, $label_text, $status_id);
            if ($reason !== '') {
                $note .= ' — ' . $reason;
            }
            $order->add_order_note($note);

            self::sync_wc_order_status_from_ghtk($order, $status_id, $reason);
        }

        return new WP_REST_Response(['ok' => true], 200);
    }

    /**
     * Chuẩn hóa SĐT VN (giữ dạng 0xxxxxxxxx).
     */
    public static function sanitize_vn_phone($phone)
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return '';
        }
        if (strpos($digits, '84') === 0 && strlen($digits) >= 11) {
            return '0' . substr($digits, 2);
        }
        return $digits;
    }

    /**
     * Ghi nhật ký GHTK API (30 dòng gần nhất).
     */
    public static function log($message, $is_info = false)
    {
        $logs = get_option(self::OPTION_LOGS, []);
        if (!is_array($logs)) {
            $logs = [];
        }
        array_unshift($logs, '[' . wp_date('Y-m-d H:i:s') . '] ' . $message);
        $logs = array_slice($logs, 0, 30);
        update_option(self::OPTION_LOGS, $logs, false);
    }
}
