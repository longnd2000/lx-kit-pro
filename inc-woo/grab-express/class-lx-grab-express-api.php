<?php
/**
 * LX Kit Pro — GrabExpress REST API & Geocoding Client
 *
 * Tuân thủ đặc tả chính thức GrabExpress API (https://developer.grab.com/docs/grab-express):
 * - OAuth 2.0 Client Credentials: POST /grabid/v1/oauth2/token (scope: grab_express.partner_deliveries)
 * - Get Delivery Quotes: POST /v1/deliveries/quotes
 * - Create Delivery Request: POST /v1/deliveries
 * - Get Delivery Details: GET /v1/deliveries/{deliveryID}
 * - Cancel Delivery: DELETE /v1/deliveries/{deliveryID}
 * - Tracking Webhook: POST /wp-json/lx-kit/v1/grab-express/webhook
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Grab_Express_API
{
    const OAUTH_TOKEN_URL = 'https://partner-api.grab.com/grabid/v1/oauth2/token';
    const SANDBOX_BASE    = 'https://partner-api.grab.com/grab-express-sandbox';
    const PROD_BASE       = 'https://partner-api.grab.com/grab-express';
    const OAUTH_SCOPE     = 'grab_express.partner_deliveries';
    const OPTION_LOGS     = 'lx_grab_express_logs';

    /**
     * Khởi tạo REST webhook route.
     */
    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'register_webhook_route']);
    }

    /**
     * Lấy Base URL theo môi trường đang chọn (sandbox hoặc production).
     *
     * @return string
     */
    public static function get_base_url()
    {
        $env = (string) lx_grab_get_opt('lx_woo_grab_env', 'sandbox');
        return $env === 'production' ? self::PROD_BASE : self::SANDBOX_BASE;
    }

    /**
     * Kiểm tra chế độ Giả lập / Demo (không cần tài khoản Sandbox / API key).
     *
     * @return bool
     */
    public static function is_mock_mode()
    {
        return (string) lx_grab_get_opt('lx_woo_grab_env', 'sandbox') === 'mock';
    }

    /**
     * Kiểm tra đã cấu hình đủ Client ID & Client Secret chưa (hoặc đang chạy Mock/Demo).
     *
     * @return bool
     */
    public static function has_credentials()
    {
        if (self::is_mock_mode()) {
            return true;
        }
        $cid = trim((string) lx_grab_get_opt('lx_woo_grab_client_id', ''));
        $sec = trim((string) lx_grab_get_opt('lx_woo_grab_client_secret', ''));
        return $cid !== '' && $sec !== '';
    }

    /**
     * Lấy OAuth 2.0 Access Token (cache theo expires_in - 300s).
     *
     * @param bool $force_refresh
     * @return array|WP_Error ['access_token' => string, 'expires_in' => int, 'cached' => bool]
     */
    public static function get_access_token($force_refresh = false)
    {
        if (self::is_mock_mode()) {
            self::log('[MOCK] Cấp OAuth2 token giả lập để test nội bộ.', true);
            return [
                'access_token' => 'mock_grab_token_' . md5(home_url('/')),
                'expires_in'   => 604799,
                'cached'       => false,
                'is_mock'      => true,
            ];
        }

        $client_id     = trim((string) lx_grab_get_opt('lx_woo_grab_client_id', ''));
        $client_secret = trim((string) lx_grab_get_opt('lx_woo_grab_client_secret', ''));
        $env           = (string) lx_grab_get_opt('lx_woo_grab_env', 'sandbox');

        if ($client_id === '' || $client_secret === '') {
            return new WP_Error('grab_missing_creds', __('Chưa cấu hình GrabExpress Client ID hoặc Client Secret.', 'lx-landing'));
        }

        $cache_key = 'lx_grab_token_' . md5($env . '|' . $client_id);
        if (!$force_refresh) {
            $cached = get_transient($cache_key);
            if (is_array($cached) && !empty($cached['access_token'])) {
                $cached['cached'] = true;
                return $cached;
            }
        }

        $response = wp_remote_post(self::OAUTH_TOKEN_URL, [
            'headers' => [
                'Cache-Control' => 'no-cache',
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode([
                'client_id'     => $client_id,
                'client_secret' => $client_secret,
                'grant_type'    => 'client_credentials',
                'scope'         => self::OAUTH_SCOPE,
            ]),
            'timeout' => 15,
        ]);

        if (is_wp_error($response)) {
            self::log('OAuth Token Error: ' . $response->get_error_message());
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);
        $raw  = wp_remote_retrieve_body($response);
        $data = json_decode($raw, true);

        if ($code < 200 || $code >= 300 || empty($data['access_token'])) {
            $msg = is_array($data) && !empty($data['error_description'])
                ? $data['error_description']
                : (is_array($data) && !empty($data['message']) ? $data['message'] : ('HTTP ' . $code));
            self::log('OAuth Token HTTP ' . $code . ': ' . $raw);
            return new WP_Error('grab_oauth_failed', sprintf(__('Xác thực GrabExpress OAuth thất bại: %s', 'lx-landing'), $msg));
        }

        $expires_in = isset($data['expires_in']) ? (int) $data['expires_in'] : 604799;
        $ttl        = max(60, $expires_in - 300);

        $token_payload = [
            'access_token' => (string) $data['access_token'],
            'expires_in'   => $expires_in,
            'cached'       => false,
        ];
        set_transient($cache_key, $token_payload, $ttl);

        return $token_payload;
    }

    /**
     * Gửi HTTP request đã xác thực tới GrabExpress API (tự retry 1 lần nếu 401).
     *
     * @param string $method GET|POST|DELETE
     * @param string $path   VD: /v1/deliveries/quotes
     * @param array|null $body
     * @return array|WP_Error
     */
    public static function request($method, $path, $body = null)
    {
        $token_res = self::get_access_token(false);
        if (is_wp_error($token_res)) {
            return $token_res;
        }

        $url = rtrim(self::get_base_url(), '/') . '/' . ltrim($path, '/');

        $do_call = static function ($access_token) use ($method, $url, $body) {
            $args = [
                'method'  => strtoupper($method),
                'headers' => [
                    'Content-Type'  => 'application/json',
                    'Authorization' => 'Bearer ' . $access_token,
                    'Cache-Control' => 'no-cache',
                ],
                'timeout' => 18,
            ];
            if ($body !== null && $method !== 'GET') {
                $args['body'] = wp_json_encode($body, JSON_UNESCAPED_UNICODE);
            }
            return wp_remote_request($url, $args);
        };

        $response = $do_call($token_res['access_token']);
        if (!is_wp_error($response) && (int) wp_remote_retrieve_response_code($response) === 401) {
            $fresh = self::get_access_token(true);
            if (!is_wp_error($fresh)) {
                $response = $do_call($fresh['access_token']);
            }
        }

        if (is_wp_error($response)) {
            self::log($method . ' ' . $path . ' WP_Error: ' . $response->get_error_message());
            return $response;
        }

        $code       = (int) wp_remote_retrieve_response_code($response);
        $raw        = wp_remote_retrieve_body($response);
        $req_id     = wp_remote_retrieve_header($response, 'x-grabkit-grab-requestid');
        if (!$req_id) {
            $req_id = wp_remote_retrieve_header($response, 'x-request-id');
        }
        $decoded    = $raw !== '' ? json_decode($raw, true) : [];

        if ($code < 200 || $code >= 300) {
            $err_msg = '';
            if (is_array($decoded)) {
                $err_msg = $decoded['message'] ?? ($decoded['error'] ?? ($decoded['reason'] ?? ''));
            }
            if ($err_msg === '') {
                $err_msg = 'HTTP ' . $code;
            }
            self::log(sprintf('%s %s -> HTTP %d (ReqID: %s): %s', $method, $path, $code, (string) $req_id, $raw));
            return new WP_Error('grab_api_error', $err_msg, ['status' => $code, 'request_id' => $req_id, 'body' => $decoded]);
        }

        self::log(sprintf('%s %s -> HTTP %d (ReqID: %s)', $method, $path, $code, (string) $req_id), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Lấy tọa độ từ địa chỉ (Google Maps Geocoding API nếu có key, mặc định OpenStreetMap Nominatim).
     *
     * @param string $province
     * @param string $ward
     * @param string $street
     * @return array|WP_Error ['latitude' => float, 'longitude' => float, 'precision' => string, 'source' => string]
     */
    public static function geocode_address($province, $ward = '', $street = '')
    {
        $province = trim((string) $province);
        $ward     = trim((string) $ward);
        $street   = trim((string) $street);

        if ($province === '' && $ward === '' && $street === '') {
            return new WP_Error('grab_empty_addr', __('Địa chỉ trống, không thể xác định tọa độ.', 'lx-landing'));
        }

        $cache_key = 'lx_grab_geo_' . md5(mb_strtolower($street . '|' . $ward . '|' . $province));
        $cached    = get_transient($cache_key);
        if (is_array($cached) && isset($cached['latitude'], $cached['longitude'])) {
            return $cached;
        }

        $queries = [];
        if ($street !== '' && $ward !== '' && $province !== '') {
            $queries[] = ['q' => "{$street}, {$ward}, {$province}, Vietnam", 'precision' => 'street'];
        }
        if ($ward !== '' && $province !== '') {
            $queries[] = ['q' => "{$ward}, {$province}, Vietnam", 'precision' => 'ward'];
        }
        if ($province !== '') {
            $queries[] = ['q' => "{$province}, Vietnam", 'precision' => 'province'];
        } elseif ($street !== '') {
            $queries[] = ['q' => "{$street}, Vietnam", 'precision' => 'street'];
        }

        $gmaps_key = trim((string) lx_grab_get_opt('lx_woo_grab_google_maps_key', ''));
        $result    = null;

        foreach ($queries as $item) {
            if ($gmaps_key !== '') {
                $coords = self::geocode_via_google($item['q'], $gmaps_key);
                if ($coords) {
                    $result = [
                        'latitude'  => round((float) $coords['lat'], 7),
                        'longitude' => round((float) $coords['lng'], 7),
                        'precision' => $item['precision'],
                        'source'    => 'google',
                    ];
                    break;
                }
            }

            $coords = self::geocode_via_nominatim($item['q']);
            if ($coords) {
                $result = [
                    'latitude'  => round((float) $coords['lat'], 7),
                    'longitude' => round((float) $coords['lng'], 7),
                    'precision' => $item['precision'],
                    'source'    => 'nominatim',
                ];
                break;
            }
        }

        if (!$result) {
            return new WP_Error('grab_geocode_failed', __('Không thể xác định tọa độ bản đồ cho địa chỉ này.', 'lx-landing'));
        }

        set_transient($cache_key, $result, DAY_IN_SECONDS);
        return $result;
    }

    /**
     * Tách tọa độ (latitude, longitude) từ URL Google Maps (hỗ trợ cả link đầy đủ lẫn link rút gọn maps.app.goo.gl).
     *
     * @param string $url
     * @return array|WP_Error ['latitude' => float, 'longitude' => float, 'resolved_url' => string]
     */
    public static function extract_coords_from_google_maps_url($url)
    {
        $url = trim((string) $url);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return new WP_Error('grab_invalid_gmaps_url', __('Link Google Maps không hợp lệ.', 'lx-landing'));
        }

        // Nếu là link rút gọn -> follow redirect để lấy URL đầy đủ
        $host = (string) wp_parse_url($url, PHP_URL_HOST);
        if (preg_match('/(^|\.)(goo\.gl|maps\.app\.goo\.gl)$/i', $host)) {
            $resp = wp_remote_get($url, [
                'timeout'     => 10,
                'redirection' => 5,
                'headers'     => ['User-Agent' => 'Mozilla/5.0'],
            ]);
            if (!is_wp_error($resp)) {
                $http_obj = $resp['http_response'] ?? null;
                if ($http_obj && method_exists($http_obj, 'get_response_object')) {
                    $req_url = $http_obj->get_response_object()->url ?? '';
                    if ($req_url !== '') {
                        $url = $req_url;
                    }
                }
            }
        }

        $lat = null;
        $lng = null;

        // 1. Ưu tiên cặp !3d{lat}!4d{lng} cuối cùng (tọa độ ghim chính xác của Place)
        if (preg_match_all('/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/', $url, $matches, PREG_SET_ORDER)) {
            $last = end($matches);
            $lat  = (float) $last[1];
            $lng  = (float) $last[2];
        } elseif (preg_match('/@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/', $url, $m)) {
            // 2. Fallback sang /@{lat},{lng}
            $lat = (float) $m[1];
            $lng = (float) $m[2];
        } elseif (preg_match('/[?&](?:q|ll|center)=(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/', $url, $m)) {
            // 3. Fallback sang ?q=lat,lng / ?ll=lat,lng
            $lat = (float) $m[1];
            $lng = (float) $m[2];
        }

        if ($lat === null || $lng === null || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return new WP_Error('grab_gmaps_no_coords', __('Không tìm thấy tọa độ trong link Google Maps này.', 'lx-landing'));
        }

        $place_name = '';
        if (preg_match('#/maps/place/([^/@]+)#i', $url, $pm)) {
            $decoded_name = trim(urldecode(str_replace('+', ' ', $pm[1])));
            // Bỏ qua nếu /place/ chỉ là chuỗi tọa độ (VD: 21°01'17.8"N 105°45'59.4"E hoặc 21.01,105.78)
            if ($decoded_name !== '' && !preg_match('/^\d+[°\d\.\'\"]+[NS][,\s]+\d+/i', $decoded_name) && !preg_match('/^-?\d+\.\d+,\s*-?\d+\.\d+$/', $decoded_name)) {
                $place_name = $decoded_name;
            }
        }

        return [
            'latitude'     => round($lat, 7),
            'longitude'    => round($lng, 7),
            'place_name'   => $place_name,
            'resolved_url' => $url,
        ];
    }

    /**
     * Geocode qua Google Maps Geocoding API.
     */
    private static function geocode_via_google($query, $api_key)
    {
        $url = add_query_arg([
            'address'  => $query,
            'region'   => 'vn',
            'language' => 'vi',
            'key'      => $api_key,
        ], 'https://maps.googleapis.com/maps/api/geocode/json');

        $resp = wp_remote_get($url, ['timeout' => 8]);
        if (is_wp_error($resp)) {
            return null;
        }
        $data = json_decode(wp_remote_retrieve_body($resp), true);
        if (!empty($data['results'][0]['geometry']['location']['lat']) && !empty($data['results'][0]['geometry']['location']['lng'])) {
            return [
                'lat' => (float) $data['results'][0]['geometry']['location']['lat'],
                'lng' => (float) $data['results'][0]['geometry']['location']['lng'],
            ];
        }
        return null;
    }

    /**
     * Geocode qua OpenStreetMap Nominatim (miễn phí).
     */
    private static function geocode_via_nominatim($query)
    {
        $url = add_query_arg([
            'q'            => $query,
            'format'       => 'jsonv2',
            'limit'        => 1,
            'countrycodes' => 'vn',
        ], 'https://nominatim.openstreetmap.org/search');

        $resp = wp_remote_get($url, [
            'timeout' => 8,
            'headers' => [
                'User-Agent'      => 'LXKitPro-GrabExpress/1.0 (' . home_url('/') . ')',
                'Accept-Language' => 'vi,en',
            ],
        ]);
        if (is_wp_error($resp)) {
            return null;
        }
        $data = json_decode(wp_remote_retrieve_body($resp), true);
        if (is_array($data) && !empty($data[0]['lat']) && !empty($data[0]['lon'])) {
            return [
                'lat' => (float) $data[0]['lat'],
                'lng' => (float) $data[0]['lon'],
            ];
        }
        return null;
    }

    /**
     * Lấy tọa độ & thông tin điểm lấy hàng (Origin) của cửa hàng.
     *
     * @return array|WP_Error
     */
    public static function get_origin_info()
    {
        $province = trim((string) lx_grab_get_opt('lx_woo_grab_origin_province', ''));
        if ($province === '') {
            $store_state = (string) get_option('woocommerce_default_country', 'VN:Hà Nội');
            if (strpos($store_state, ':') !== false) {
                [, $province] = explode(':', $store_state, 2);
            }
        }
        $ward     = trim((string) lx_grab_get_opt('lx_woo_grab_origin_ward', ''));
        $address  = trim((string) lx_grab_get_opt('lx_woo_grab_origin_address', (string) get_option('woocommerce_store_address', '')));
        $keywords = trim((string) lx_grab_get_opt('lx_woo_grab_sender_name', get_bloginfo('name')));
        $cityCode = trim((string) lx_grab_get_opt('lx_woo_grab_origin_city_code', ''));
        if ($cityCode === '') {
            $cityCode = self::infer_city_code($province);
        }

        $lat = (float) lx_grab_get_opt('lx_woo_grab_origin_lat', 0);
        $lng = (float) lx_grab_get_opt('lx_woo_grab_origin_lng', 0);

        if ($lat == 0.0 || $lng == 0.0) {
            $geo = self::geocode_address($province, $ward, $address);
            if (is_wp_error($geo)) {
                return $geo;
            }
            $lat = $geo['latitude'];
            $lng = $geo['longitude'];
        }

        $full_address = implode(', ', array_filter([$address, $ward, $province, 'Vietnam']));

        $origin = [
            'address'     => $full_address !== '' ? $full_address : 'Vietnam',
            'keywords'    => $keywords,
            'coordinates' => [
                'latitude'  => round($lat, 7),
                'longitude' => round($lng, 7),
            ],
        ];
        if ($cityCode !== '') {
            $origin['cityCode'] = $cityCode;
        }
        if ($province !== '') {
            $origin['address_L1'] = $province;
        }
        if ($ward !== '') {
            $origin['address_L3'] = $ward;
        }

        return $origin;
    }

    /**
     * Danh sách 5 thành phố lớn hỗ trợ GrabExpress (BIKE / INSTANT).
     */
    public static function get_supported_provinces()
    {
        return [
            'Hà Nội'      => 'HAN',
            'Hồ Chí Minh' => 'SGN',
            'Hải Phòng'   => 'HPH',
            'Đà Nẵng'     => 'DAD',
            'Cần Thơ'     => 'VCA',
        ];
    }

    /**
     * Chuẩn hóa tên tỉnh/TP để so khớp (bỏ tiền tố "Thành phố ", "TP.", "Tỉnh ").
     */
    public static function normalize_province_key($province)
    {
        $p = mb_strtolower(trim((string) $province));
        $p = preg_replace('/^(thành phố|tp\.?|tỉnh)\s+/u', '', $p);
        $aliases = [
            'ha noi'      => 'hà nội',
            'ho chi minh' => 'hồ chí minh',
            'hcm'         => 'hồ chí minh',
            'hai phong'   => 'hải phòng',
            'da nang'     => 'đà nẵng',
            'can tho'     => 'cần thơ',
        ];
        return $aliases[$p] ?? $p;
    }

    /**
     * Kiểm tra tỉnh/TP có thuộc danh sách hỗ trợ GrabExpress không (ngoại tỉnh -> false).
     */
    public static function is_supported_province($province)
    {
        $norm = self::normalize_province_key($province);
        if ($norm === '') {
            return false;
        }
        foreach (self::get_supported_provinces() as $name => $code) {
            if (self::normalize_province_key($name) === $norm) {
                return true;
            }
        }
        return false;
    }

    /**
     * Suy luận mã sân bay/thành phố Grab (`cityCode`) cho các tỉnh/TP hỗ trợ tại Việt Nam.
     */
    public static function infer_city_code($province)
    {
        $norm = self::normalize_province_key($province);
        foreach (self::get_supported_provinces() as $name => $code) {
            if (self::normalize_province_key($name) === $norm) {
                return $code;
            }
        }
        return '';
    }

    /**
     * Tính phí ship trực tiếp qua GrabExpress API (`POST /v1/deliveries/quotes`).
     * Không tự tính/fallback phí tạm ngoài Grab API.
     *
     * @param array $package WooCommerce shipping package.
     * @return array|WP_Error
     */
    public static function calculate_checkout_quote(array $package)
    {
        $dest     = $package['destination'] ?? [];
        $province = trim((string) ($dest['state'] ?? ''));
        $is_3l    = function_exists('lx_kit_is_3level_address_active') && lx_kit_is_3level_address_active();
        $district = $is_3l ? trim((string) ($dest['city'] ?? '')) : '';
        $ward     = $is_3l
            ? (function_exists('lx_kit_vn3_get_package_ward') ? lx_kit_vn3_get_package_ward($package) : '')
            : trim((string) ($dest['city'] ?? ''));
        $street   = trim((string) ($dest['address'] ?? ($dest['address_1'] ?? '')));

        if ($province === '' || $street === '' || ($ward === '' && $district === '')) {
            return new WP_Error('grab_incomplete_address', __('Vui lòng chọn Tỉnh/TP, Xã/Phường và nhập Địa chỉ cụ thể.', 'lx-landing'));
        }

        if (!self::is_supported_province($province)) {
            return new WP_Error(
                'grab_unsupported_province',
                __('Hiện tại cửa hàng chỉ hỗ trợ giao hàng qua GrabExpress tại Hà Nội, TP. Hồ Chí Minh, Hải Phòng, Đà Nẵng và Cần Thơ (không hỗ trợ ngoại tỉnh).', 'lx-landing')
            );
        }

        if (!self::has_credentials()) {
            return new WP_Error(
                'grab_missing_creds',
                __('Chưa cấu hình GrabExpress Client ID & Client Secret để tính phí vận chuyển.', 'lx-landing')
            );
        }

        $origin = self::get_origin_info();
        if (is_wp_error($origin)) {
            return $origin;
        }

        $origin_prov = trim((string) ($origin['address_L1'] ?? ''));
        if ($origin_prov !== '' && self::normalize_province_key($origin_prov) !== self::normalize_province_key($province)) {
            return new WP_Error(
                'grab_cross_province',
                sprintf(__('GrabExpress chỉ hỗ trợ giao nội thành trong cùng thành phố với cửa hàng (%s).', 'lx-landing'), $origin_prov)
            );
        }

        $ward_for_geo = trim(implode(', ', array_filter([$ward, $district])));
        $dest_geo = self::geocode_address($province, $ward_for_geo, $street);
        if (is_wp_error($dest_geo)) {
            return $dest_geo;
        }

        $full_dest_address = implode(', ', array_filter([$street, $ward, $district, $province, 'Vietnam']));
        $dest_city_code    = self::infer_city_code($province);

        $destination = [
            'address'     => $full_dest_address,
            'coordinates' => [
                'latitude'  => $dest_geo['latitude'],
                'longitude' => $dest_geo['longitude'],
            ],
            'address_L1'  => $province,
            'address_L3'  => $ward !== '' ? $ward : $district,
        ];
        if ($district !== '') {
            $destination['address_L2'] = $district;
        }
        if ($dest_city_code !== '') {
            $destination['cityCode'] = $dest_city_code;
        }

        $packages     = self::build_packages_from_wc_contents($package['contents'] ?? []);
        $service_type = (string) lx_grab_get_opt('lx_woo_grab_service_type', 'INSTANT');
        $vehicle_type = (string) lx_grab_get_opt('lx_woo_grab_vehicle_type', 'BIKE');
        $chosen_pm    = (function_exists('WC') && WC()->session) ? (string) WC()->session->get('chosen_payment_method') : '';
        $is_cod       = ($chosen_pm === 'cod');

        // Chế độ Giả lập / Demo: tính phí thực tế theo khoảng cách (không gọi Grab API)
        if (self::is_mock_mode()) {
            $dist_m = 0;
            $olat   = (float) ($origin['coordinates']['latitude'] ?? 0);
            $olng   = (float) ($origin['coordinates']['longitude'] ?? 0);
            $dlat   = (float) ($destination['coordinates']['latitude'] ?? 0);
            $dlng   = (float) ($destination['coordinates']['longitude'] ?? 0);
            if ($olat != 0.0 && $olng != 0.0 && $dlat != 0.0 && $dlng != 0.0) {
                $dist_m = (int) round(self::calculate_haversine_distance_meters($olat, $olng, $dlat, $dlng) * 1.25);
            }
            if ($dist_m < 800) {
                // Deterministic pseudo-distance 3.2 - 10.8 km dựa theo chuỗi địa chỉ nếu chưa có tọa độ
                $hash   = abs(crc32(mb_strtolower($full_dest_address, 'UTF-8')));
                $dist_m = 3200 + ($hash % 7600);
            }
            $km     = $dist_m / 1000;
            $amount = $km <= 2 ? 16000 : (16000 + ceil($km - 2) * 5000);
            $amount = (float) (round($amount / 1000) * 1000);

            self::log(sprintf('[MOCK] Quote GrabExpress %.1f km -> %s VND (%s)', $km, number_format($amount, 0, ',', '.'), $full_dest_address), true);

            return [
                'amount'      => $amount,
                'currency'    => 'VND',
                'distance_m'  => $dist_m,
                'service'     => ['type' => $service_type, 'name' => 'GrabExpress (Demo)'],
                'eta'         => ['pickup' => wp_date(DATE_RFC3339, time() + 900), 'dropoff' => wp_date(DATE_RFC3339, time() + 2700)],
                'origin'      => $origin,
                'destination' => $destination,
                'precision'   => $dest_geo['precision'] ?? 'mock',
                'source'      => 'grab_mock',
                'is_mock'     => true,
            ];
        }

        $payload = [
            'serviceType'   => $service_type,
            'vehicleType'   => $vehicle_type,
            'packages'      => $packages,
            'origin'        => $origin,
            'destination'   => $destination,
            'paymentMethod' => $is_cod ? 'CASH' : 'CASHLESS',
        ];
        if ($is_cod && !empty($package['contents_cost'])) {
            $payload['codType'] = 'REGULAR';
            $payload['cashOnDelivery'] = ['amount' => (int) round((float) $package['contents_cost'])];
        }

        $quote_cache_key = 'lx_grab_quote_' . md5(wp_json_encode($payload));
        $cached_quote    = get_transient($quote_cache_key);
        if (is_array($cached_quote) && isset($cached_quote['amount'])) {
            return $cached_quote;
        }

        $api_res = self::request('POST', '/v1/deliveries/quotes', $payload);
        if (is_wp_error($api_res)) {
            return $api_res;
        }
        if (empty($api_res['quotes'][0])) {
            return new WP_Error('grab_no_quote', __('GrabExpress không trả về báo giá cho địa chỉ này.', 'lx-landing'));
        }

        $q          = $api_res['quotes'][0];
        $amount     = isset($q['amount']) ? (float) $q['amount'] : 0.0;
        $distance_m = isset($q['distance']) ? (int) $q['distance'] : 0;

        $result = [
            'amount'      => $amount,
            'currency'    => $q['currency']['code'] ?? 'VND',
            'distance_m'  => $distance_m,
            'service'     => $q['service'] ?? ['type' => $service_type, 'name' => 'GrabExpress'],
            'eta'         => $q['estimatedTimeline'] ?? null,
            'origin'      => $origin,
            'destination' => $destination,
            'precision'   => $dest_geo['precision'],
            'source'      => 'grab_api',
        ];
        set_transient($quote_cache_key, $result, 5 * MINUTE_IN_SECONDS);
        return $result;
    }

    /**
     * Tạo danh sách `packages[]` chuẩn GrabExpress từ giỏ hàng WooCommerce.
     */
    public static function build_packages_from_wc_contents(array $contents)
    {
        $def_weight = max(100, (int) lx_grab_get_opt('lx_woo_grab_default_weight_g', 500));
        $def_l      = max(1, (int) lx_grab_get_opt('lx_woo_grab_default_length_cm', 20));
        $def_w      = max(1, (int) lx_grab_get_opt('lx_woo_grab_default_width_cm', 15));
        $def_h      = max(1, (int) lx_grab_get_opt('lx_woo_grab_default_height_cm', 10));

        $packages = [];
        foreach ($contents as $item) {
            if (empty($item['data']) || !($item['data'] instanceof WC_Product)) {
                continue;
            }
            $product = $item['data'];
            if (!$product->needs_shipping()) {
                continue;
            }

            $qty = max(1, (int) ($item['quantity'] ?? 1));
            $w_raw = (float) $product->get_weight();
            // Chuyển sang gram dựa theo đơn vị cân nặng của WooCommerce
            $weight_unit = get_option('woocommerce_weight_unit', 'kg');
            $weight_g = $def_weight;
            if ($w_raw > 0) {
                $weight_g = ($weight_unit === 'g') ? (int) round($w_raw) : (int) round($w_raw * 1000);
            }

            $dim_l = (int) round((float) $product->get_length());
            $dim_w = (int) round((float) $product->get_width());
            $dim_h = (int) round((float) $product->get_height());

            $name = wp_strip_all_tags($product->get_name());
            if (function_exists('mb_substr')) {
                $name = mb_substr($name, 0, 480);
            }

            $packages[] = [
                'name'        => $name !== '' ? $name : 'San pham',
                'description' => $name !== '' ? $name : 'San pham don hang',
                'quantity'    => $qty,
                'price'       => (float) $product->get_price(),
                'dimensions'  => [
                    'height' => $dim_h > 0 ? $dim_h : $def_h,
                    'width'  => $dim_w > 0 ? $dim_w : $def_w,
                    'depth'  => $dim_l > 0 ? $dim_l : $def_l,
                    'weight' => max(1, $weight_g),
                ],
            ];
        }

        if (empty($packages)) {
            $packages[] = [
                'name'        => 'Don hang WooCommerce',
                'description' => 'Kien hang giao qua GrabExpress',
                'quantity'    => 1,
                'price'       => 0,
                'dimensions'  => [
                    'height' => $def_h,
                    'width'  => $def_w,
                    'depth'  => $def_l,
                    'weight' => $def_weight,
                ],
            ];
        }

        return $packages;
    }

    /**
     * Gọi GrabExpress Create Delivery Request (`POST /v1/deliveries`) cho một WC_Order.
     *
     * @param WC_Order $order
     * @return array|WP_Error
     */
    public static function create_delivery_for_order(WC_Order $order)
    {
        if (!self::has_credentials()) {
            return new WP_Error('grab_missing_creds', __('Chưa cấu hình GrabExpress Client ID & Secret.', 'lx-landing'));
        }

        $origin = self::get_origin_info();
        if (is_wp_error($origin)) {
            return $origin;
        }

        $province = $order->get_shipping_state() ?: $order->get_billing_state();
        $is_3l    = function_exists('lx_kit_is_3level_address_active') && lx_kit_is_3level_address_active();
        $district = $is_3l ? ($order->get_shipping_city() ?: $order->get_billing_city()) : '';
        $ward     = ($is_3l && function_exists('lx_kit_vn3_get_order_ward'))
            ? lx_kit_vn3_get_order_ward($order, 'shipping')
            : ($order->get_shipping_city() ?: $order->get_billing_city());
        $street   = $order->get_shipping_address_1() ?: $order->get_billing_address_1();

        $ward_for_geo = trim(implode(', ', array_filter([$ward, $district])));
        $dest_geo = self::geocode_address($province, $ward_for_geo, $street);
        if (is_wp_error($dest_geo)) {
            return $dest_geo;
        }

        $full_dest = implode(', ', array_filter([$street, $ward, $district, $province, 'Vietnam']));
        $destination = [
            'address'     => $full_dest,
            'coordinates' => [
                'latitude'  => $dest_geo['latitude'],
                'longitude' => $dest_geo['longitude'],
            ],
            'address_L1'  => (string) $province,
            'address_L3'  => (string) ($ward !== '' ? $ward : $district),
        ];
        if ($district !== '') {
            $destination['address_L2'] = (string) $district;
        }
        $dest_code = self::infer_city_code($province);
        if ($dest_code !== '') {
            $destination['cityCode'] = $dest_code;
        }

        $packages = [];
        $def_weight = max(100, (int) lx_grab_get_opt('lx_woo_grab_default_weight_g', 500));
        $def_l      = max(1, (int) lx_grab_get_opt('lx_woo_grab_default_length_cm', 20));
        $def_w      = max(1, (int) lx_grab_get_opt('lx_woo_grab_default_width_cm', 15));
        $def_h      = max(1, (int) lx_grab_get_opt('lx_woo_grab_default_height_cm', 10));

        foreach ($order->get_items() as $item) {
            if (!$item instanceof WC_Order_Item_Product) {
                continue;
            }
            $product = $item->get_product();
            if ($product && !$product->needs_shipping()) {
                continue;
            }
            $qty = max(1, (int) $item->get_quantity());
            $name = wp_strip_all_tags($item->get_name());
            $weight_g = $def_weight;
            if ($product && (float) $product->get_weight() > 0) {
                $unit = get_option('woocommerce_weight_unit', 'kg');
                $weight_g = ($unit === 'g') ? (int) round((float) $product->get_weight()) : (int) round((float) $product->get_weight() * 1000);
            }
            $packages[] = [
                'name'        => mb_substr($name ?: 'San pham', 0, 480),
                'description' => mb_substr($name ?: 'San pham don hang', 0, 480),
                'quantity'    => $qty,
                'price'       => round((float) $item->get_total(), 0),
                'dimensions'  => [
                    'height' => $product && (int) $product->get_height() > 0 ? (int) $product->get_height() : $def_h,
                    'width'  => $product && (int) $product->get_width() > 0 ? (int) $product->get_width() : $def_w,
                    'depth'  => $product && (int) $product->get_length() > 0 ? (int) $product->get_length() : $def_l,
                    'weight' => max(1, $weight_g),
                ],
            ];
        }

        if (empty($packages)) {
            return new WP_Error('grab_no_packages', __('Đơn hàng không có sản phẩm cần giao.', 'lx-landing'));
        }

        $sender_name  = trim((string) lx_grab_get_opt('lx_woo_grab_sender_name', get_bloginfo('name')));
        $sender_phone = self::format_e164_no_plus(lx_grab_get_opt('lx_woo_grab_sender_phone', ''));
        $sender_email = trim((string) lx_grab_get_opt('lx_woo_grab_sender_email', get_option('admin_email')));

        $rec_name  = trim($order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name());
        if ($rec_name === '') {
            $rec_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
        }
        $rec_phone = self::format_e164_no_plus($order->get_shipping_phone() ?: $order->get_billing_phone());
        $rec_email = trim((string) $order->get_billing_email());

        $is_cod         = ($order->get_payment_method() === 'cod');
        $service_type   = (string) lx_grab_get_opt('lx_woo_grab_service_type', 'INSTANT');
        $vehicle_type   = (string) lx_grab_get_opt('lx_woo_grab_vehicle_type', 'BIKE');
        $merchant_oid   = 'WC-' . $order->get_id() . '-' . time();

        $body = [
            'merchantOrderID' => $merchant_oid,
            'serviceType'     => $service_type,
            'vehicleType'     => $vehicle_type,
            'paymentMethod'   => $is_cod ? 'CASH' : 'CASHLESS',
            'payer'           => 'SENDER',
            'packages'        => $packages,
            'origin'          => $origin,
            'destination'     => $destination,
            'sender'          => [
                'firstName'  => $sender_name !== '' ? $sender_name : 'Shop',
                'email'      => is_email($sender_email) ? $sender_email : 'shop@example.com',
                'phone'      => $sender_phone,
                'smsEnabled' => false,
            ],
            'recipient'       => [
                'firstName'   => $rec_name !== '' ? $rec_name : 'Khách hàng',
                'email'       => is_email($rec_email) ? $rec_email : 'customer@example.com',
                'phone'       => $rec_phone,
                'smsEnabled'  => true,
                'instruction' => mb_substr((string) $order->get_customer_note(), 0, 950),
            ],
        ];

        if ($is_cod) {
            $body['codType'] = 'REGULAR';
            $body['cashOnDelivery'] = ['amount' => (int) round((float) $order->get_total())];
        }

        // Gắn lịch giao hàng nếu đơn hàng có chọn ngày + khung giờ
        $deliv_date = (string) $order->get_meta('_lx_grab_delivery_date');
        $deliv_slot = (string) $order->get_meta('_lx_grab_delivery_slot');
        if ($deliv_date !== '' && $deliv_slot !== '') {
            $sched = LX_Grab_Express_Schedule::build_grab_schedule_payload($deliv_date, $deliv_slot);
            if ($sched) {
                $body['schedule'] = $sched;
            }
        }

        if (self::is_mock_mode()) {
            $mock_id  = 'MOCK-GRAB-' . $order->get_id() . '-' . wp_rand(100, 999);
            $mock_url = 'https://express.grab.com/tracking/' . rawurlencode($mock_id);
            $res = [
                'deliveryID'  => $mock_id,
                'status'      => 'ALLOCATING',
                'trackingURL' => $mock_url,
                'pickupPin'   => (string) wp_rand(1000, 9999),
                'is_mock'     => true,
            ];
            $order->update_meta_data('_lx_grab_delivery_id', $mock_id);
            $order->update_meta_data('_lx_grab_merchant_order_id', $merchant_oid);
            $order->update_meta_data('_lx_grab_status', 'ALLOCATING');
            $order->update_meta_data('_lx_grab_tracking_url', $mock_url);
            $order->update_meta_data('_lx_grab_is_mock', '1');
            $order->save();
            $order->add_order_note(sprintf(__('[GIẢ LẬP] Đã tạo vận đơn GrabExpress Demo: %s (Trạng thái: ALLOCATING)', 'lx-landing'), $mock_id));
            self::log('[MOCK] Create delivery ' . $mock_id . ' for WC Order #' . $order->get_id(), true);
            return $res;
        }

        $res = self::request('POST', '/v1/deliveries', $body);
        if (is_wp_error($res)) {
            return $res;
        }

        if (!empty($res['deliveryID'])) {
            $order->update_meta_data('_lx_grab_delivery_id', sanitize_text_field($res['deliveryID']));
            $order->update_meta_data('_lx_grab_merchant_order_id', $merchant_oid);
            $order->update_meta_data('_lx_grab_status', sanitize_text_field($res['status'] ?? 'ALLOCATING'));
            if (!empty($res['trackingURL'])) {
                $order->update_meta_data('_lx_grab_tracking_url', esc_url_raw($res['trackingURL']));
            }
            if (!empty($res['pickupPin'])) {
                $order->update_meta_data('_lx_grab_pickup_pin', sanitize_text_field($res['pickupPin']));
            }
            $order->save();
            $order->add_order_note(sprintf(
                __('Đã tạo vận đơn GrabExpress: %1$s (Trạng thái: %2$s)', 'lx-landing'),
                $res['deliveryID'],
                $res['status'] ?? 'ALLOCATING'
            ));
        }

        return $res;
    }

    /**
     * Lấy chi tiết đơn GrabExpress (`GET /v1/deliveries/{deliveryID}`).
     */
    public static function get_delivery($delivery_id)
    {
        if (self::is_mock_mode() || strpos((string) $delivery_id, 'MOCK-GRAB-') === 0) {
            self::log('[MOCK] Get delivery ' . $delivery_id . ' -> IN_DELIVERY', true);
            return [
                'deliveryID'  => (string) $delivery_id,
                'status'      => 'IN_DELIVERY',
                'trackingURL' => 'https://express.grab.com/tracking/' . rawurlencode((string) $delivery_id),
                'is_mock'     => true,
            ];
        }
        return self::request('GET', '/v1/deliveries/' . rawurlencode($delivery_id));
    }

    /**
     * Hủy đơn GrabExpress (`DELETE /v1/deliveries/{deliveryID}`).
     */
    public static function cancel_delivery($delivery_id)
    {
        if (self::is_mock_mode() || strpos((string) $delivery_id, 'MOCK-GRAB-') === 0) {
            self::log('[MOCK] Cancel delivery ' . $delivery_id . ' -> CANCELED', true);
            return ['deliveryID' => (string) $delivery_id, 'status' => 'CANCELED', 'is_mock' => true];
        }
        return self::request('DELETE', '/v1/deliveries/' . rawurlencode($delivery_id));
    }

    /**
     * Đăng ký Tracking Webhook endpoint cho GrabExpress.
     */
    public static function register_webhook_route()
    {
        register_rest_route('lx-kit/v1', '/grab-express/webhook', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_webhook'],
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * Lấy hoặc tự khởi tạo Webhook Authorization Token mặc định cho website.
     */
    public static function get_webhook_token()
    {
        $token = trim((string) lx_grab_get_opt('lx_woo_grab_webhook_secret', ''));
        if ($token === '') {
            $token = 'lxgrab_' . bin2hex(random_bytes(16));
            update_option('options_lx_woo_grab_webhook_secret', $token, false);
        }
        return $token;
    }

    /**
     * Xử lý callback Tracking Webhook từ GrabExpress.
     */
    public static function handle_webhook(WP_REST_Request $request)
    {
        $expected_secret = self::get_webhook_token();
        $auth            = trim((string) $request->get_header('authorization'));
        $auth_id         = trim((string) $request->get_header('authorization-id'));
        $client_id       = trim((string) lx_grab_get_opt('lx_woo_grab_client_id', ''));
        $client_secret   = trim((string) lx_grab_get_opt('lx_woo_grab_client_secret', ''));

        $token_ok = ($auth !== '' && (hash_equals($expected_secret, $auth) || hash_equals('Bearer ' . $expected_secret, $auth)));
        $oauth_ok = ($client_id !== '' && $client_secret !== '' && hash_equals($client_id, $auth_id) && hash_equals($client_secret, $auth));

        if (!$token_ok && !$oauth_ok) {
            return new WP_REST_Response(['error' => 'Unauthorized'], 401);
        }

        $payload = $request->get_json_params();
        if (!is_array($payload) || empty($payload['deliveryID'])) {
            return new WP_REST_Response(['error' => 'Invalid payload'], 400);
        }

        $delivery_id = sanitize_text_field($payload['deliveryID']);
        $status      = sanitize_text_field($payload['status'] ?? '');
        $track_url   = !empty($payload['trackURL']) ? esc_url_raw($payload['trackURL']) : '';

        $orders = wc_get_orders([
            'limit'      => 1,
            'meta_key'   => '_lx_grab_delivery_id',
            'meta_value' => $delivery_id,
        ]);

        if (!empty($orders[0])) {
            /** @var WC_Order $order */
            $order = $orders[0];
            if ($status !== '') {
                $order->update_meta_data('_lx_grab_status', $status);
            }
            if ($track_url !== '') {
                $order->update_meta_data('_lx_grab_tracking_url', $track_url);
            }
            if (!empty($payload['driver']) && is_array($payload['driver'])) {
                $order->update_meta_data('_lx_grab_driver', wp_json_encode($payload['driver'], JSON_UNESCAPED_UNICODE));
            }
            if (!empty($payload['failedReason'])) {
                $order->update_meta_data('_lx_grab_failed_reason', sanitize_text_field($payload['failedReason']));
            }
            $order->save();

            $note = sprintf(__('GrabExpress Webhook [%1$s]: Trạng thái -> %2$s', 'lx-landing'), $delivery_id, $status);
            if (!empty($payload['driver']['name'])) {
                $note .= sprintf(' | Tài xế: %s (%s)', $payload['driver']['name'], $payload['driver']['phone'] ?? '');
            }
            $order->add_order_note($note);

            if ($status !== '') {
                self::sync_wc_order_status_from_grab($order, strtoupper($status), (string) ($payload['failedReason'] ?? ''));
            }
        }

        return new WP_REST_Response(['ok' => true], 200);
    }

    /**
     * Đồng bộ trạng thái đơn hàng WooCommerce theo trạng thái GrabExpress:
     * - COMPLETED -> Giao hàng thành công (grab-delivered)
     * - FAILED / CANCELED / CANCELLED / RETURNED -> Giao hàng thất bại (grab-failed)
     */
    public static function sync_wc_order_status_from_grab(WC_Order $order, $grab_status, $failed_reason = '')
    {
        $grab_status = strtoupper(trim((string) $grab_status));
        $current     = $order->get_status();

        if ($grab_status === 'COMPLETED' && $current !== 'grab-delivered') {
            $order->update_status('grab-delivered', __('GrabExpress xác nhận giao hàng thành công.', 'lx-landing'));
            return;
        }

        if (in_array($grab_status, ['FAILED', 'CANCELED', 'CANCELLED', 'RETURNED'], true) && $current !== 'grab-failed') {
            $msg = sprintf(__('GrabExpress báo %s.', 'lx-landing'), $grab_status);
            if ($failed_reason !== '') {
                $msg .= ' ' . __('Lý do:', 'lx-landing') . ' ' . $failed_reason;
            }
            $order->update_status('grab-failed', $msg);
        }
    }

    /**
     * Chuẩn hóa SĐT sang E.164 không dấu '+' (VD: 0912345678 -> 84912345678).
     */
    public static function format_e164_no_plus($phone)
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return '';
        }
        if (strpos($digits, '0') === 0) {
            return '84' . substr($digits, 1);
        }
        return $digits;
    }

    /**
     * Tính khoảng cách chim bay (mét) theo công thức Haversine.
     */
    public static function calculate_haversine_distance_meters($lat1, $lon1, $lat2, $lon2)
    {
        $earth_radius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLon / 2) * sin($dLon / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $earth_radius * $c;
    }

    /**
     * Ghi nhật ký API (mặc định luôn ghi, tối đa 30 dòng gần nhất).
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
