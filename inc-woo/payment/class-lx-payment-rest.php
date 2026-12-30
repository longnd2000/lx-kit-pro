<?php
/**
 * LX Kit Pro — Payment REST Webhook & Return Endpoints
 *
 * Routes:
 * - POST /wp-json/lx-kit/v1/payments/webhook/{gateway}  (verified server-to-server callback)
 * - GET|POST /wp-json/lx-kit/v1/payments/return/{gateway} (browser redirect; NEVER marks paid)
 * PHP 7.4+ compatible.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Payment_REST
{
    const NAMESPACE_SLUG = 'lx-kit/v1';

    /**
     * Register WordPress REST API hook.
     *
     * @return void
     */
    public static function init()
    {
        add_action('rest_api_init', array(__CLASS__, 'register_routes'));
    }

    /**
     * Register shared gateway webhook and redirect return routes.
     *
     * @return void
     */
    public static function register_routes()
    {
        register_rest_route(
            self::NAMESPACE_SLUG,
            '/payments/webhook/(?P<gateway>[a-zA-Z0-9_-]+)',
            array(
                'methods'             => array('POST', 'GET'),
                'callback'            => array(__CLASS__, 'handle_webhook'),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            self::NAMESPACE_SLUG,
            '/payments/return/(?P<gateway>[a-zA-Z0-9_-]+)',
            array(
                'methods'             => array('GET', 'POST'),
                'callback'            => array(__CLASS__, 'handle_return'),
                'permission_callback' => '__return_true',
            )
        );
    }

    /**
     * Receive server-to-server gateway webhook/IPN.
     * Security is enforced by adapter signature verification + amount/order/tx checks inside LX_Payment_Service.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public static function handle_webhook($request)
    {
        $gateway = strtolower(sanitize_key((string) $request->get_param('gateway')));
        if ($gateway === LX_Payment_Adapter_Mock::GATEWAY_ID && !LX_Payment_Adapter_Mock::is_enabled()) {
            return new WP_REST_Response(array(
                'success' => false,
                'code'    => 'mock_disabled',
                'message' => __('Mock Payment đang tắt.', 'lx-landing'),
            ), 403);
        }

        $payload = self::extract_payload($request);
        $headers = self::extract_headers($request);
        $source  = ($gateway === LX_Payment_Adapter_Mock::GATEWAY_ID)
            ? LX_Payment_Status_Manager::SOURCE_VERIFIED_MOCK
            : LX_Payment_Status_Manager::SOURCE_WEBHOOK;

        $result = LX_Payment_Service::instance()->process_callback($gateway, $payload, $headers, $source);
        $code   = 200;

        if (empty($result['success'])) {
            $err_code = isset($result['code']) ? (string) $result['code'] : '';
            if ($err_code === 'invalid_signature') {
                $code = 401;
            } elseif ($err_code === 'gateway_not_registered' || $err_code === 'transaction_not_found') {
                $code = 404;
            } else {
                $code = 422;
            }
        }

        return new WP_REST_Response($result, $code);
    }

    /**
     * Receive browser redirect return URL.
     * STRICT: Never confirms paid status regardless of query parameters.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public static function handle_return($request)
    {
        $gateway = strtolower(sanitize_key((string) $request->get_param('gateway')));
        $payload = self::extract_payload($request);
        $headers = self::extract_headers($request);

        $result = LX_Payment_Service::instance()->handle_redirect_return($gateway, $payload, $headers);
        $code   = !empty($result['success']) ? 200 : 400;

        return new WP_REST_Response($result, $code);
    }

    /**
     * Merge JSON body, form params, and query params into one array.
     *
     * @param WP_REST_Request $request
     * @return array
     */
    private static function extract_payload($request)
    {
        $json   = $request->get_json_params();
        $body   = $request->get_body_params();
        $query  = $request->get_query_params();
        $merged = array();

        if (is_array($query)) {
            $merged = array_merge($merged, $query);
        }
        if (is_array($body)) {
            $merged = array_merge($merged, $body);
        }
        if (is_array($json)) {
            $merged = array_merge($merged, $json);
        }

        return $merged;
    }

    /**
     * Normalize request headers to lowercase key => string value.
     *
     * @param WP_REST_Request $request
     * @return array<string, string>
     */
    private static function extract_headers($request)
    {
        $raw        = $request->get_headers();
        $normalized = array();
        if (is_array($raw)) {
            foreach ($raw as $key => $values) {
                $k = strtolower(str_replace('_', '-', (string) $key));
                $normalized[$k] = is_array($values) ? (string) reset($values) : (string) $values;
            }
        }
        return $normalized;
    }
}
