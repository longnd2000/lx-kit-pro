<?php
/**
 * LX Kit Pro — Shared Payment Gateway Adapter Contract & Registry
 *
 * Every payment gateway (VNPay, MoMo, ZaloPay, Stripe, Mock, future gateways)
 * implements this adapter interface so business logic only interacts with
 * standardized LX Kit Pro payment statuses.
 * PHP 7.4+ compatible.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

interface LX_Payment_Gateway_Adapter_Interface
{
    /**
     * Unique gateway identifier matching payment_method (e.g. 'vnpay', 'momo', 'zalopay', 'stripe', 'mock').
     *
     * @return string
     */
    public function get_gateway_id();

    /**
     * Human-readable gateway display name.
     *
     * @return string
     */
    public function get_gateway_name();

    /**
     * Payment type classification ('online', 'cod', or 'offline').
     *
     * @return string
     */
    public function get_payment_type();

    /**
     * Initiate a payment session for an internal transaction record.
     *
     * @param array $order_context Normalized order info (order_id, total, currency, return_url, notify_url, ...).
     * @param array $transaction   Internal transaction record.
     * @param array $options       Optional adapter-specific options.
     * @return array{
     *   success: bool,
     *   status: string,
     *   gateway_transaction_id: string,
     *   redirect_url: string,
     *   message: string,
     *   raw_response: array
     * }
     */
    public function initiate_payment(array $order_context, array $transaction, array $options = array());

    /**
     * Verify cryptographic signature/authenticity of an incoming callback/webhook payload.
     *
     * @param array $payload Incoming body/query payload.
     * @param array $headers Incoming HTTP headers (lowercase keys recommended).
     * @return bool
     */
    public function verify_signature(array $payload, array $headers = array());

    /**
     * Parse a gateway-specific callback/webhook payload into a normalized event array.
     *
     * @param array $payload Incoming body/query payload.
     * @param array $headers Incoming HTTP headers.
     * @return array{
     *   event_id: string,
     *   event_type: string,
     *   transaction_id: string,
     *   order_id: int,
     *   gateway: string,
     *   gateway_transaction_id: string,
     *   amount: float,
     *   currency: string,
     *   raw_status: string,
     *   payment_status: string|null,
     *   failure_reason: string,
     *   paid_at: string|null,
     *   expired_at: string|null,
     *   is_new_payment_event: bool,
     *   raw_response: array
     * }
     */
    public function parse_callback(array $payload, array $headers = array());

    /**
     * Map a gateway-specific status code/string to a canonical LX Kit Pro payment status.
     *
     * @param string $raw_status
     * @param array  $payload
     * @return string|null Canonical status or null if unmapped.
     */
    public function normalize_status($raw_status, array $payload = array());

    /**
     * Build a deterministic callback event ID for idempotency / deduplication.
     *
     * @param array $parsed_event
     * @return string
     */
    public function build_event_id(array $parsed_event);
}

/**
 * Convenience base class providing default helpers for payment adapters.
 */
abstract class LX_Payment_Gateway_Adapter_Base implements LX_Payment_Gateway_Adapter_Interface
{
    /**
     * Default payment type for adapters is 'online'.
     *
     * @return string
     */
    public function get_payment_type()
    {
        return LX_Payment_Status_Manager::TYPE_ONLINE;
    }

    /**
     * Deterministic fallback event ID if gateway payload does not provide a native event ID.
     *
     * @param array $parsed_event
     * @return string
     */
    public function build_event_id(array $parsed_event)
    {
        $native = isset($parsed_event['event_id']) ? trim((string) $parsed_event['event_id']) : '';
        if ($native !== '') {
            return $native;
        }

        $parts = array(
            $this->get_gateway_id(),
            isset($parsed_event['transaction_id']) ? (string) $parsed_event['transaction_id'] : '',
            isset($parsed_event['gateway_transaction_id']) ? (string) $parsed_event['gateway_transaction_id'] : '',
            isset($parsed_event['event_type']) ? (string) $parsed_event['event_type'] : LX_Payment_Status_Manager::EVENT_PAYMENT,
            isset($parsed_event['payment_status']) ? (string) $parsed_event['payment_status'] : '',
            isset($parsed_event['raw_status']) ? (string) $parsed_event['raw_status'] : '',
            isset($parsed_event['amount']) ? number_format((float) $parsed_event['amount'], 4, '.', '') : '0.0000',
        );

        return 'evt_' . hash('sha256', implode('|', $parts));
    }

    /**
     * Helper to normalize an HTTP header lookup (case-insensitive).
     *
     * @param array  $headers
     * @param string $name
     * @return string
     */
    protected function get_header(array $headers, $name)
    {
        $target = strtolower((string) $name);
        foreach ($headers as $k => $v) {
            if (strtolower((string) $k) === $target) {
                if (is_array($v)) {
                    return (string) reset($v);
                }
                return (string) $v;
            }
        }
        return '';
    }
}

/**
 * Central registry of payment gateway adapters.
 */
class LX_Payment_Gateway_Registry
{
    /**
     * @var array<string, LX_Payment_Gateway_Adapter_Interface>
     */
    private $adapters = array();

    /**
     * Register a gateway adapter.
     *
     * @param LX_Payment_Gateway_Adapter_Interface $adapter
     * @return void
     */
    public function register(LX_Payment_Gateway_Adapter_Interface $adapter)
    {
        $id = strtolower(trim((string) $adapter->get_gateway_id()));
        if ($id === '') {
            throw new InvalidArgumentException('Gateway adapter ID must not be empty.');
        }
        $this->adapters[$id] = $adapter;
    }

    /**
     * Retrieve a registered adapter by gateway ID.
     *
     * @param string $gateway_id
     * @return LX_Payment_Gateway_Adapter_Interface|null
     */
    public function get($gateway_id)
    {
        $id = strtolower(trim((string) $gateway_id));
        return isset($this->adapters[$id]) ? $this->adapters[$id] : null;
    }

    /**
     * Check whether a gateway adapter is registered.
     *
     * @param string $gateway_id
     * @return bool
     */
    public function has($gateway_id)
    {
        $id = strtolower(trim((string) $gateway_id));
        return isset($this->adapters[$id]);
    }

    /**
     * Return all registered adapters keyed by gateway ID.
     *
     * @return array<string, LX_Payment_Gateway_Adapter_Interface>
     */
    public function all()
    {
        return $this->adapters;
    }

    /**
     * Return map of registered gateway ID => payment_type for classification.
     *
     * @return array<string, string>
     */
    public function get_type_map()
    {
        $map = array();
        foreach ($this->adapters as $id => $adapter) {
            $map[$id] = $adapter->get_payment_type();
        }
        return $map;
    }
}
