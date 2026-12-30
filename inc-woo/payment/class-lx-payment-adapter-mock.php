<?php
/**
 * LX Kit Pro — Mock Payment Gateway Adapter
 *
 * Uses the EXACT same Adapter interface, HMAC signature verification,
 * Payment Service, and Payment Status Manager as real payment gateways.
 * Supports simulating: initiated, pending, processing, paid, failed,
 * cancelled, expired, refunded (and partially_refunded).
 * PHP 7.4+ compatible.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Payment_Adapter_Mock extends LX_Payment_Gateway_Adapter_Base
{
    const GATEWAY_ID    = 'mock';
    const SECRET_OPTION = 'lx_payment_mock_secret';

    /**
     * @var string
     */
    private $secret;

    /**
     * @param string|null $secret Optional explicit secret (useful in automated tests).
     */
    public function __construct($secret = null)
    {
        if ($secret !== null && $secret !== '') {
            $this->secret = (string) $secret;
        } else {
            $this->secret = self::resolve_secret();
        }
    }

    /**
     * Resolve or auto-generate the mock HMAC signing secret.
     *
     * @return string
     */
    public static function resolve_secret()
    {
        if (function_exists('get_option')) {
            $saved = (string) get_option(self::SECRET_OPTION, '');
            if ($saved !== '') {
                return $saved;
            }
            $generated = function_exists('wp_generate_password')
                ? wp_generate_password(40, false, false)
                : bin2hex(random_bytes(20));
            if (function_exists('update_option')) {
                update_option(self::SECRET_OPTION, $generated, false);
            }
            return $generated;
        }
        return 'lx-mock-default-secret-key';
    }

    /**
     * List of statuses Mock Payment can simulate.
     *
     * @return string[]
     */
    public static function get_supported_simulation_statuses()
    {
        return array(
            LX_Payment_Status_Manager::STATUS_INITIATED,
            LX_Payment_Status_Manager::STATUS_PENDING,
            LX_Payment_Status_Manager::STATUS_PROCESSING,
            LX_Payment_Status_Manager::STATUS_PAID,
            LX_Payment_Status_Manager::STATUS_FAILED,
            LX_Payment_Status_Manager::STATUS_CANCELLED,
            LX_Payment_Status_Manager::STATUS_EXPIRED,
            LX_Payment_Status_Manager::STATUS_REFUNDED,
            LX_Payment_Status_Manager::STATUS_PARTIALLY_REFUNDED,
        );
    }

    /**
     * Check whether Mock Payment mode is enabled in WordPress options.
     *
     * @return bool
     */
    public static function is_enabled()
    {
        if (!function_exists('get_option')) {
            return true;
        }
        return (bool) get_option('options_lx_payment_mock_enable', 0);
    }

    /**
     * {@inheritdoc}
     */
    public function get_gateway_id()
    {
        return self::GATEWAY_ID;
    }

    /**
     * {@inheritdoc}
     */
    public function get_gateway_name()
    {
        return 'Mock Payment (Giả lập dùng chung)';
    }

    /**
     * {@inheritdoc}
     */
    public function initiate_payment(array $order_context, array $transaction, array $options = array())
    {
        $gw_tx_id = 'MOCK-' . strtoupper(substr(hash('sha256', $transaction['transaction_id'] . '|' . microtime(true)), 0, 12));
        $status   = LX_Payment_Status_Manager::STATUS_PENDING;

        if (!empty($options['initial_status'])) {
            $norm = LX_Payment_Status_Manager::normalize($options['initial_status']);
            if ($norm !== null && in_array($norm, array(
                LX_Payment_Status_Manager::STATUS_INITIATED,
                LX_Payment_Status_Manager::STATUS_PENDING,
                LX_Payment_Status_Manager::STATUS_PROCESSING,
            ), true)) {
                $status = $norm;
            }
        }

        $redirect_url = '';
        if (!empty($options['return_url'])) {
            $sep          = strpos($options['return_url'], '?') === false ? '?' : '&';
            $redirect_url = $options['return_url'] . $sep . http_build_query(array(
                'transaction_id'         => $transaction['transaction_id'],
                'gateway_transaction_id' => $gw_tx_id,
                'order_id'               => (int) $order_context['order_id'],
                'mock_status'            => $status,
            ));
        }

        return array(
            'success'                => true,
            'status'                 => $status,
            'gateway_transaction_id' => $gw_tx_id,
            'redirect_url'           => $redirect_url,
            'message'                => 'Đã khởi tạo phiên thanh toán Mock.',
            'expired_at'             => gmdate('Y-m-d H:i:s', time() + 900),
            'raw_response'           => array(
                'gateway'                => self::GATEWAY_ID,
                'mock_transaction_id'    => $gw_tx_id,
                'mock_status'            => $status,
                'amount'                 => (float) $transaction['amount'],
                'currency'               => (string) $transaction['currency'],
            ),
        );
    }

    /**
     * Sign a mock callback payload with HMAC-SHA256 using the exact canonical payload fields.
     *
     * @param array $payload
     * @return string
     */
    public function sign_payload(array $payload)
    {
        $canonical = array(
            'event_id'               => (string) ($payload['event_id'] ?? ''),
            'event_type'             => (string) ($payload['event_type'] ?? LX_Payment_Status_Manager::EVENT_PAYMENT),
            'transaction_id'         => (string) ($payload['transaction_id'] ?? ''),
            'order_id'               => (int) ($payload['order_id'] ?? 0),
            'gateway_transaction_id' => (string) ($payload['gateway_transaction_id'] ?? ''),
            'amount'                 => number_format((float) ($payload['amount'] ?? 0), 4, '.', ''),
            'currency'               => strtoupper((string) ($payload['currency'] ?? 'VND')),
            'mock_status'            => strtolower((string) ($payload['mock_status'] ?? '')),
            'is_new_payment_event'   => !empty($payload['is_new_payment_event']) ? '1' : '0',
        );

        return hash_hmac('sha256', json_encode($canonical), $this->secret);
    }

    /**
     * {@inheritdoc}
     */
    public function verify_signature(array $payload, array $headers = array())
    {
        $provided = $this->get_header($headers, 'X-LX-Mock-Signature');
        if ($provided === '' && isset($payload['signature'])) {
            $provided = (string) $payload['signature'];
        }
        if ($provided === '') {
            return false;
        }
        $expected = $this->sign_payload($payload);
        return hash_equals($expected, $provided);
    }

    /**
     * {@inheritdoc}
     */
    public function normalize_status($raw_status, array $payload = array())
    {
        $map = array(
            'initiated'          => LX_Payment_Status_Manager::STATUS_INITIATED,
            'created'            => LX_Payment_Status_Manager::STATUS_INITIATED,
            'pending'            => LX_Payment_Status_Manager::STATUS_PENDING,
            'waiting'            => LX_Payment_Status_Manager::STATUS_PENDING,
            'processing'         => LX_Payment_Status_Manager::STATUS_PROCESSING,
            'in_progress'        => LX_Payment_Status_Manager::STATUS_PROCESSING,
            'paid'               => LX_Payment_Status_Manager::STATUS_PAID,
            'succeeded'          => LX_Payment_Status_Manager::STATUS_PAID,
            'success'            => LX_Payment_Status_Manager::STATUS_PAID,
            'failed'             => LX_Payment_Status_Manager::STATUS_FAILED,
            'declined'           => LX_Payment_Status_Manager::STATUS_FAILED,
            'cancelled'          => LX_Payment_Status_Manager::STATUS_CANCELLED,
            'canceled'           => LX_Payment_Status_Manager::STATUS_CANCELLED,
            'expired'            => LX_Payment_Status_Manager::STATUS_EXPIRED,
            'timeout'            => LX_Payment_Status_Manager::STATUS_EXPIRED,
            'refunded'           => LX_Payment_Status_Manager::STATUS_REFUNDED,
            'partially_refunded' => LX_Payment_Status_Manager::STATUS_PARTIALLY_REFUNDED,
        );

        $key = strtolower(trim((string) $raw_status));
        return isset($map[$key]) ? $map[$key] : null;
    }

    /**
     * {@inheritdoc}
     */
    public function parse_callback(array $payload, array $headers = array())
    {
        $raw_status = isset($payload['mock_status']) ? (string) $payload['mock_status'] : '';
        $status     = $this->normalize_status($raw_status, $payload);

        $event_type = isset($payload['event_type']) ? strtolower(trim((string) $payload['event_type'])) : '';
        if ($event_type === '') {
            if ($status === LX_Payment_Status_Manager::STATUS_REFUNDED) {
                $event_type = LX_Payment_Status_Manager::EVENT_REFUND;
            } elseif ($status === LX_Payment_Status_Manager::STATUS_PARTIALLY_REFUNDED) {
                $event_type = LX_Payment_Status_Manager::EVENT_PARTIAL_REFUND;
            } elseif ($status === LX_Payment_Status_Manager::STATUS_PAID) {
                $event_type = LX_Payment_Status_Manager::EVENT_PAYMENT;
            } else {
                $event_type = LX_Payment_Status_Manager::EVENT_STATUS_UPDATE;
            }
        }

        return array(
            'event_id'               => isset($payload['event_id']) ? trim((string) $payload['event_id']) : '',
            'event_type'             => $event_type,
            'transaction_id'         => isset($payload['transaction_id']) ? trim((string) $payload['transaction_id']) : '',
            'order_id'               => isset($payload['order_id']) ? (int) $payload['order_id'] : 0,
            'gateway'                => self::GATEWAY_ID,
            'gateway_transaction_id' => isset($payload['gateway_transaction_id']) ? trim((string) $payload['gateway_transaction_id']) : '',
            'amount'                 => isset($payload['amount']) ? (float) $payload['amount'] : 0.0,
            'currency'               => isset($payload['currency']) ? strtoupper(trim((string) $payload['currency'])) : 'VND',
            'raw_status'             => $raw_status,
            'payment_status'         => $status,
            'failure_reason'         => isset($payload['failure_reason']) ? (string) $payload['failure_reason'] : '',
            'paid_at'                => isset($payload['paid_at']) ? (string) $payload['paid_at'] : null,
            'expired_at'             => isset($payload['expired_at']) ? (string) $payload['expired_at'] : null,
            'is_new_payment_event'   => !empty($payload['is_new_payment_event']),
            'raw_response'           => $payload,
        );
    }

    /**
     * Build a signed mock webhook payload ready to be fed directly into
     * LX_Payment_Service::process_callback('mock', ...).
     *
     * @param array  $transaction
     * @param string $target_status
     * @param array  $options Keys: event_id, amount, failure_reason, is_new_payment_event, event_type.
     * @return array{payload: array, headers: array}
     */
    public function build_signed_mock_event(array $transaction, $target_status, array $options = array())
    {
        $normalized = $this->normalize_status($target_status);
        if ($normalized === null) {
            throw new InvalidArgumentException(sprintf('Unsupported mock status: %s', (string) $target_status));
        }

        $event_type = isset($options['event_type']) ? (string) $options['event_type'] : '';
        if ($event_type === '') {
            if ($normalized === LX_Payment_Status_Manager::STATUS_REFUNDED) {
                $event_type = LX_Payment_Status_Manager::EVENT_REFUND;
            } elseif ($normalized === LX_Payment_Status_Manager::STATUS_PARTIALLY_REFUNDED) {
                $event_type = LX_Payment_Status_Manager::EVENT_PARTIAL_REFUND;
            } elseif ($normalized === LX_Payment_Status_Manager::STATUS_PAID) {
                $event_type = LX_Payment_Status_Manager::EVENT_PAYMENT;
            } else {
                $event_type = LX_Payment_Status_Manager::EVENT_STATUS_UPDATE;
            }
        }

        $event_id = isset($options['event_id']) && trim((string) $options['event_id']) !== ''
            ? trim((string) $options['event_id'])
            : 'mock_evt_' . $transaction['transaction_id'] . '_' . $normalized . '_' . substr(bin2hex(random_bytes(4)), 0, 8);

        $default_amount = (float) $transaction['amount'];
        if ($normalized === LX_Payment_Status_Manager::STATUS_REFUNDED) {
            $already_refunded = isset($transaction['refunded_amount']) ? (float) $transaction['refunded_amount'] : 0.0;
            $remaining        = $default_amount - $already_refunded;
            if ($remaining > 0) {
                $default_amount = $remaining;
            }
        }
        $amount = isset($options['amount']) ? (float) $options['amount'] : $default_amount;

        $payload = array(
            'event_id'               => $event_id,
            'event_type'             => $event_type,
            'transaction_id'         => (string) $transaction['transaction_id'],
            'order_id'               => (int) $transaction['order_id'],
            'gateway_transaction_id' => !empty($transaction['gateway_transaction_id'])
                ? (string) $transaction['gateway_transaction_id']
                : 'MOCK-' . strtoupper(substr(md5($transaction['transaction_id']), 0, 10)),
            'amount'                 => $amount,
            'currency'               => (string) $transaction['currency'],
            'mock_status'            => $normalized,
            'failure_reason'         => isset($options['failure_reason']) ? (string) $options['failure_reason'] : '',
            'is_new_payment_event'   => !empty($options['is_new_payment_event']),
        );

        $signature = $this->sign_payload($payload);

        return array(
            'payload' => $payload,
            'headers' => array(
                'X-LX-Mock-Signature' => $signature,
            ),
        );
    }

    /**
     * Convenience helper: simulate a mock transition strictly through LX_Payment_Service.
     * Does NOT bypass status manager, signature check, or idempotency.
     *
     * @param LX_Payment_Service $service
     * @param array              $transaction
     * @param string             $target_status
     * @param array              $options
     * @return array
     */
    public function simulate(LX_Payment_Service $service, array $transaction, $target_status, array $options = array())
    {
        $signed = $this->build_signed_mock_event($transaction, $target_status, $options);
        return $service->process_callback(
            self::GATEWAY_ID,
            $signed['payload'],
            $signed['headers'],
            LX_Payment_Status_Manager::SOURCE_VERIFIED_MOCK
        );
    }
}
