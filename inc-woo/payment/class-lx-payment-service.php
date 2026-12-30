<?php
/**
 * LX Kit Pro — Shared Payment Service (Core Business Logic)
 *
 * Orchestrates all payment gateways strictly through canonical LX Kit Pro statuses.
 * Zero gateway-specific response parsing lives here: adapters normalize everything.
 * PHP 7.4+ compatible.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Payment_Service
{
    const AMOUNT_EPSILON = 0.01;

    /**
     * @var LX_Payment_Gateway_Registry
     */
    private $registry;

    /**
     * @var LX_Payment_Transaction_Store_Interface
     */
    private $store;

    /**
     * @var LX_Payment_Order_Bridge_Interface
     */
    private $order_bridge;

    /**
     * Shared default singleton instance for WordPress runtime.
     *
     * @var LX_Payment_Service|null
     */
    private static $instance = null;

    /**
     * @param LX_Payment_Gateway_Registry            $registry
     * @param LX_Payment_Transaction_Store_Interface $store
     * @param LX_Payment_Order_Bridge_Interface      $order_bridge
     */
    public function __construct(
        LX_Payment_Gateway_Registry $registry,
        LX_Payment_Transaction_Store_Interface $store,
        LX_Payment_Order_Bridge_Interface $order_bridge
    ) {
        $this->registry     = $registry;
        $this->store        = $store;
        $this->order_bridge = $order_bridge;
    }

    /**
     * Singleton factory for WordPress runtime.
     *
     * @return LX_Payment_Service
     */
    public static function instance()
    {
        if (self::$instance === null) {
            $registry = new LX_Payment_Gateway_Registry();
            if (class_exists('LX_Payment_Adapter_Mock')) {
                $registry->register(new LX_Payment_Adapter_Mock());
            }
            if (function_exists('do_action')) {
                do_action('lx_payment_register_gateways', $registry);
            }

            $store        = new LX_Payment_Transaction_Store_WPDB();
            $order_bridge = new LX_Payment_Order_Bridge_WC();
            self::$instance = new self($registry, $store, $order_bridge);
        }
        return self::$instance;
    }

    /**
     * @return LX_Payment_Gateway_Registry
     */
    public function get_registry()
    {
        return $this->registry;
    }

    /**
     * @return LX_Payment_Transaction_Store_Interface
     */
    public function get_store()
    {
        return $this->store;
    }

    /**
     * @return LX_Payment_Order_Bridge_Interface
     */
    public function get_order_bridge()
    {
        return $this->order_bridge;
    }

    /**
     * Classify payment_type using both static rules and registered adapters.
     *
     * @param string $payment_method
     * @return string
     */
    public function classify_payment_type($payment_method)
    {
        return LX_Payment_Status_Manager::classify_payment_type(
            $payment_method,
            $this->registry->get_type_map()
        );
    }

    /**
     * Generate a unique internal transaction ID.
     *
     * @param int $order_id
     * @return string
     */
    public function generate_transaction_id($order_id)
    {
        try {
            $rand = strtoupper(bin2hex(random_bytes(5)));
        } catch (Exception $e) {
            $rand = strtoupper(substr(md5(uniqid((string) mt_rand(), true)), 0, 10));
        }
        return 'TXN-' . (int) $order_id . '-' . gmdate('YmdHis') . '-' . $rand;
    }

    /**
     * Initiate a new payment transaction for an order.
     * ALWAYS creates a new transaction record (never overwrites previous failed/cancelled attempts).
     *
     * @param int    $order_id
     * @param string $gateway_id
     * @param array  $options Optional keys: amount, currency, return_url, notify_url, expired_at, meta, initial_only.
     * @return array{
     *   success: bool,
     *   code: string,
     *   message: string,
     *   transaction: array|null,
     *   redirect_url: string
     * }
     */
    public function initiate_payment($order_id, $gateway_id, array $options = array())
    {
        $order_id   = (int) $order_id;
        $gateway_id = strtolower(trim((string) $gateway_id));

        $order = $this->order_bridge->get_order_snapshot($order_id);
        if ($order === null) {
            return $this->fail('order_not_found', 'Đơn hàng không tồn tại.');
        }

        $adapter = $this->registry->get($gateway_id);
        if ($adapter === null) {
            return $this->fail('gateway_not_registered', sprintf('Cổng thanh toán chưa được đăng ký adapter: %s', $gateway_id));
        }

        $payment_type = $adapter->get_payment_type();
        if ($payment_type !== LX_Payment_Status_Manager::TYPE_ONLINE) {
            return $this->fail('non_online_gateway', 'Phương thức thanh toán này không phải cổng thanh toán online.');
        }

        $amount   = isset($options['amount']) ? (float) $options['amount'] : (float) $order['total'];
        $currency = isset($options['currency']) ? strtoupper(trim((string) $options['currency'])) : strtoupper((string) $order['currency']);
        if ($currency === '') {
            $currency = 'VND';
        }
        if ($amount <= 0) {
            return $this->fail('invalid_amount', 'Số tiền giao dịch phải lớn hơn 0.');
        }

        $tx_id = $this->generate_transaction_id($order_id);
        $now   = $this->now();

        // Step 1: Always record transaction in canonical 'initiated' state first.
        $tx = $this->store->create(array(
            'transaction_id'         => $tx_id,
            'order_id'               => $order_id,
            'payment_type'           => $payment_type,
            'gateway'                => $gateway_id,
            'gateway_transaction_id' => '',
            'payment_status'         => LX_Payment_Status_Manager::STATUS_INITIATED,
            'amount'                 => $amount,
            'refunded_amount'        => 0.0,
            'currency'               => $currency,
            'created_at'             => $now,
            'updated_at'             => $now,
            'paid_at'                => null,
            'expired_at'             => isset($options['expired_at']) ? (string) $options['expired_at'] : null,
            'gateway_response'       => array(),
            'failure_reason'         => '',
            'meta'                   => isset($options['meta']) && is_array($options['meta']) ? $options['meta'] : array(),
        ));

        $this->store->record_event(array(
            'gateway'         => $gateway_id,
            'event_id'        => 'init_' . $tx_id,
            'transaction_id'  => $tx_id,
            'order_id'        => $order_id,
            'event_type'      => LX_Payment_Status_Manager::EVENT_STATUS_UPDATE,
            'from_status'     => null,
            'to_status'       => LX_Payment_Status_Manager::STATUS_INITIATED,
            'amount'          => $amount,
            'currency'        => $currency,
            'signature_valid' => true,
            'source'          => LX_Payment_Status_Manager::SOURCE_SYSTEM,
            'payload'         => array('action' => 'initiate'),
            'created_at'      => $now,
        ));

        if (!empty($options['initial_only'])) {
            $this->sync_order($order_id, $tx, false, sprintf('Khởi tạo giao dịch %s (%s).', $tx_id, strtoupper($gateway_id)));
            return array(
                'success'      => true,
                'code'         => 'initiated',
                'message'      => 'Đã khởi tạo giao dịch.',
                'transaction'  => $tx,
                'redirect_url' => '',
            );
        }

        // Step 2: Ask gateway adapter to initialize remote session.
        $adapter_result = $adapter->initiate_payment($order, $tx, $options);
        $raw_status     = isset($adapter_result['status']) ? (string) $adapter_result['status'] : '';
        $target_status  = LX_Payment_Status_Manager::normalize($raw_status);

        if (empty($adapter_result['success'])) {
            $fail_status = ($target_status !== null && in_array($target_status, array(
                LX_Payment_Status_Manager::STATUS_FAILED,
                LX_Payment_Status_Manager::STATUS_CANCELLED,
                LX_Payment_Status_Manager::STATUS_EXPIRED,
            ), true)) ? $target_status : LX_Payment_Status_Manager::STATUS_FAILED;

            $reason = isset($adapter_result['message']) ? (string) $adapter_result['message'] : 'Khởi tạo giao dịch thất bại tại cổng.';
            $tx     = $this->store->update($tx_id, array(
                'payment_status'         => $fail_status,
                'gateway_transaction_id' => isset($adapter_result['gateway_transaction_id']) ? (string) $adapter_result['gateway_transaction_id'] : '',
                'gateway_response'       => isset($adapter_result['raw_response']) && is_array($adapter_result['raw_response']) ? $adapter_result['raw_response'] : array(),
                'failure_reason'         => $reason,
            ));

            $this->store->record_event(array(
                'gateway'         => $gateway_id,
                'event_id'        => 'init_fail_' . $tx_id,
                'transaction_id'  => $tx_id,
                'order_id'        => $order_id,
                'event_type'      => LX_Payment_Status_Manager::EVENT_STATUS_UPDATE,
                'from_status'     => LX_Payment_Status_Manager::STATUS_INITIATED,
                'to_status'       => $fail_status,
                'amount'          => $amount,
                'currency'        => $currency,
                'signature_valid' => true,
                'source'          => LX_Payment_Status_Manager::SOURCE_SYSTEM,
                'payload'         => isset($adapter_result['raw_response']) && is_array($adapter_result['raw_response']) ? $adapter_result['raw_response'] : array(),
                'created_at'      => $this->now(),
            ));

            $this->sync_order($order_id, $tx, false, sprintf('Giao dịch %s (%s) thất bại khi khởi tạo: %s', $tx_id, strtoupper($gateway_id), $reason));

            return array(
                'success'      => false,
                'code'         => 'gateway_init_failed',
                'message'      => $reason,
                'transaction'  => $tx,
                'redirect_url' => '',
            );
        }

        // Initiation alone may move to 'pending' or 'processing' (never directly mark 'paid'!).
        $next_status = ($target_status !== null && in_array($target_status, array(
            LX_Payment_Status_Manager::STATUS_INITIATED,
            LX_Payment_Status_Manager::STATUS_PENDING,
            LX_Payment_Status_Manager::STATUS_PROCESSING,
        ), true)) ? $target_status : LX_Payment_Status_Manager::STATUS_PENDING;

        $update_fields = array(
            'payment_status'         => $next_status,
            'gateway_transaction_id' => isset($adapter_result['gateway_transaction_id']) ? (string) $adapter_result['gateway_transaction_id'] : '',
            'gateway_response'       => isset($adapter_result['raw_response']) && is_array($adapter_result['raw_response']) ? $adapter_result['raw_response'] : array(),
        );
        if (!empty($adapter_result['expired_at'])) {
            $update_fields['expired_at'] = (string) $adapter_result['expired_at'];
        }

        $tx = $this->store->update($tx_id, $update_fields);

        if ($next_status !== LX_Payment_Status_Manager::STATUS_INITIATED) {
            $this->store->record_event(array(
                'gateway'         => $gateway_id,
                'event_id'        => 'init_state_' . $tx_id . '_' . $next_status,
                'transaction_id'  => $tx_id,
                'order_id'        => $order_id,
                'event_type'      => LX_Payment_Status_Manager::EVENT_STATUS_UPDATE,
                'from_status'     => LX_Payment_Status_Manager::STATUS_INITIATED,
                'to_status'       => $next_status,
                'amount'          => $amount,
                'currency'        => $currency,
                'signature_valid' => true,
                'source'          => LX_Payment_Status_Manager::SOURCE_SYSTEM,
                'payload'         => isset($adapter_result['raw_response']) && is_array($adapter_result['raw_response']) ? $adapter_result['raw_response'] : array(),
                'created_at'      => $this->now(),
            ));
        }

        $this->sync_order(
            $order_id,
            $tx,
            false,
            sprintf('Khởi tạo thanh toán %s (%s) — trạng thái: %s.', $tx_id, strtoupper($gateway_id), LX_Payment_Status_Manager::get_label($next_status))
        );

        $this->fire_action('lx_payment_initiated', $tx, $order);

        return array(
            'success'      => true,
            'code'         => $next_status,
            'message'      => isset($adapter_result['message']) ? (string) $adapter_result['message'] : 'Khởi tạo giao dịch thành công.',
            'transaction'  => $tx,
            'redirect_url' => isset($adapter_result['redirect_url']) ? (string) $adapter_result['redirect_url'] : '',
        );
    }

    /**
     * Process an incoming server-to-server callback/webhook from any payment gateway.
     *
     * Enforces:
     * 1. Adapter exists.
     * 2. Cryptographic signature verification.
     * 3. Transaction lookup & gateway matching.
     * 4. Order ID, amount (or refund bounds), and currency verification.
     * 5. Atomic idempotency (duplicate callbacks ignored safely).
     * 6. Payment Status Manager transition rules.
     * 7. Dedicated refund event handling.
     * 8. Winning paid transaction resolution across multiple attempts.
     *
     * @param string $gateway_id
     * @param array  $payload
     * @param array  $headers
     * @param string $source Default 'webhook'. Use 'verified_mock' for mock simulator callbacks.
     * @return array
     */
    public function process_callback($gateway_id, array $payload, array $headers = array(), $source = LX_Payment_Status_Manager::SOURCE_WEBHOOK)
    {
        $gateway_id = strtolower(trim((string) $gateway_id));
        $adapter    = $this->registry->get($gateway_id);
        if ($adapter === null) {
            return $this->fail('gateway_not_registered', sprintf('Cổng thanh toán chưa được đăng ký: %s', $gateway_id));
        }

        // Security rule: never allow browser redirect source through verified callback path.
        if (in_array(strtolower((string) $source), array(LX_Payment_Status_Manager::SOURCE_REDIRECT, LX_Payment_Status_Manager::SOURCE_BROWSER), true)) {
            return $this->handle_redirect_return($gateway_id, $payload, $headers);
        }

        // Step 1: Verify signature first.
        $sig_valid = (bool) $adapter->verify_signature($payload, $headers);
        $parsed    = $adapter->parse_callback($payload, $headers);
        $event_id  = $adapter->build_event_id($parsed);

        $tx_id    = isset($parsed['transaction_id']) ? trim((string) $parsed['transaction_id']) : '';
        $gw_tx_id = isset($parsed['gateway_transaction_id']) ? trim((string) $parsed['gateway_transaction_id']) : '';
        $order_id = isset($parsed['order_id']) ? (int) $parsed['order_id'] : 0;

        if (!$sig_valid) {
            $this->log_rejected_event($gateway_id, $event_id, $tx_id, $order_id, 'invalid_signature', $parsed, $source, false);
            return $this->fail('invalid_signature', 'Chữ ký callback không hợp lệ.');
        }

        // Step 2: Normalize canonical payment status (never trust raw gateway strings).
        $target_status = isset($parsed['payment_status']) ? LX_Payment_Status_Manager::normalize($parsed['payment_status']) : null;
        if ($target_status === null && isset($parsed['raw_status'])) {
            $target_status = LX_Payment_Status_Manager::normalize($adapter->normalize_status((string) $parsed['raw_status'], $payload));
        }
        if ($target_status === null) {
            $this->log_rejected_event($gateway_id, $event_id, $tx_id, $order_id, 'unmapped_status', $parsed, $source, true);
            return $this->fail('unmapped_status', 'Không thể chuẩn hóa trạng thái giao dịch từ cổng thanh toán.');
        }

        // Step 3: Duplicate callback idempotency check (BEFORE mutating anything).
        if ($this->store->has_event($gateway_id, $event_id)) {
            $existing_tx = $this->locate_transaction($gateway_id, $tx_id, $gw_tx_id);
            return array(
                'success'     => true,
                'duplicate'   => true,
                'code'        => 'duplicate_callback',
                'message'     => 'Callback trùng lặp đã được bỏ qua.',
                'status'      => $existing_tx !== null ? $existing_tx['payment_status'] : $target_status,
                'transaction' => $existing_tx,
            );
        }

        // Step 4: Locate internal transaction.
        $tx = $this->locate_transaction($gateway_id, $tx_id, $gw_tx_id);
        if ($tx === null) {
            $this->log_rejected_event($gateway_id, $event_id, $tx_id, $order_id, 'transaction_not_found', $parsed, $source, true);
            return $this->fail('transaction_not_found', 'Không tìm thấy giao dịch nội bộ tương ứng.');
        }

        if ($tx['gateway'] !== $gateway_id) {
            $this->log_rejected_event($gateway_id, $event_id, $tx['transaction_id'], $tx['order_id'], 'gateway_mismatch', $parsed, $source, true);
            return $this->fail('gateway_mismatch', 'Cổng thanh toán không khớp với giao dịch.');
        }

        // Step 5: Verify order_id, currency, and amount.
        if ($order_id > 0 && $order_id !== (int) $tx['order_id']) {
            $this->log_rejected_event($gateway_id, $event_id, $tx['transaction_id'], $tx['order_id'], 'order_mismatch', $parsed, $source, true);
            return $this->fail('order_mismatch', 'Mã đơn hàng trong callback không khớp với giao dịch.');
        }

        $cb_currency = isset($parsed['currency']) ? strtoupper(trim((string) $parsed['currency'])) : '';
        if ($cb_currency !== '' && $cb_currency !== strtoupper((string) $tx['currency'])) {
            $this->log_rejected_event($gateway_id, $event_id, $tx['transaction_id'], $tx['order_id'], 'currency_mismatch', $parsed, $source, true);
            return $this->fail('currency_mismatch', 'Đơn vị tiền tệ trong callback không khớp.');
        }

        $event_type = isset($parsed['event_type']) ? strtolower(trim((string) $parsed['event_type'])) : LX_Payment_Status_Manager::EVENT_PAYMENT;
        $is_refund_event = in_array($event_type, array(
            LX_Payment_Status_Manager::EVENT_REFUND,
            LX_Payment_Status_Manager::EVENT_PARTIAL_REFUND,
        ), true) || in_array($target_status, array(
            LX_Payment_Status_Manager::STATUS_REFUNDED,
            LX_Payment_Status_Manager::STATUS_PARTIALLY_REFUNDED,
        ), true);

        $cb_amount = isset($parsed['amount']) ? (float) $parsed['amount'] : 0.0;

        if ($is_refund_event) {
            return $this->apply_refund_event(
                $tx,
                $cb_amount > 0 ? $cb_amount : ((float) $tx['amount'] - (float) $tx['refunded_amount']),
                array(
                    'gateway'                => $gateway_id,
                    'event_id'               => $event_id,
                    'event_type'             => in_array($event_type, array(LX_Payment_Status_Manager::EVENT_REFUND, LX_Payment_Status_Manager::EVENT_PARTIAL_REFUND), true)
                        ? $event_type
                        : LX_Payment_Status_Manager::EVENT_REFUND,
                    'source'                 => $source,
                    'verified'               => true,
                    'gateway_transaction_id' => $gw_tx_id,
                    'raw_response'           => isset($parsed['raw_response']) && is_array($parsed['raw_response']) ? $parsed['raw_response'] : $payload,
                    'reason'                 => isset($parsed['failure_reason']) ? (string) $parsed['failure_reason'] : '',
                )
            );
        }

        // Non-refund callback must match original transaction amount strictly.
        if (!isset($parsed['amount']) || abs($cb_amount - (float) $tx['amount']) > self::AMOUNT_EPSILON) {
            $this->log_rejected_event($gateway_id, $event_id, $tx['transaction_id'], $tx['order_id'], 'amount_mismatch', $parsed, $source, true);
            return $this->fail('amount_mismatch', 'Số tiền trong callback không khớp với giao dịch.');
        }

        // Step 6: Evaluate status transition via centralized Payment Status Manager.
        $transition_context = array(
            'verified'             => true,
            'source'               => $source,
            'event_type'           => $event_type,
            'is_new_payment_event' => !empty($parsed['is_new_payment_event']),
            'event_id'             => $event_id,
        );

        $eval = LX_Payment_Status_Manager::evaluate_transition($tx['payment_status'], $target_status, $transition_context);
        if (!$eval['allowed']) {
            // If gateway repeats exact same status with a different event_id, treat as safe no-op for same_status only.
            $this->log_rejected_event($gateway_id, $event_id, $tx['transaction_id'], $tx['order_id'], $eval['code'], $parsed, $source, true);
            return array(
                'success'     => false,
                'duplicate'   => false,
                'code'        => $eval['code'],
                'message'     => $eval['message'],
                'status'      => $tx['payment_status'],
                'transaction' => $tx,
            );
        }

        // Step 7: Atomically claim event_id BEFORE applying side effects (race-safe idempotency).
        $claimed = $this->store->record_event(array(
            'gateway'         => $gateway_id,
            'event_id'        => $event_id,
            'transaction_id'  => $tx['transaction_id'],
            'order_id'        => $tx['order_id'],
            'event_type'      => $event_type,
            'from_status'     => $tx['payment_status'],
            'to_status'       => $target_status,
            'amount'          => $cb_amount,
            'currency'        => $cb_currency !== '' ? $cb_currency : $tx['currency'],
            'signature_valid' => true,
            'source'          => $source,
            'payload'         => isset($parsed['raw_response']) && is_array($parsed['raw_response']) ? $parsed['raw_response'] : $payload,
            'created_at'      => $this->now(),
        ));

        if (!$claimed) {
            return array(
                'success'     => true,
                'duplicate'   => true,
                'code'        => 'duplicate_callback',
                'message'     => 'Callback trùng lặp đã được bỏ qua.',
                'status'      => $tx['payment_status'],
                'transaction' => $tx,
            );
        }

        // Step 8: Persist transaction state update.
        $update = array(
            'payment_status'   => $target_status,
            'gateway_response' => isset($parsed['raw_response']) && is_array($parsed['raw_response']) ? $parsed['raw_response'] : $payload,
        );
        if ($gw_tx_id !== '') {
            $update['gateway_transaction_id'] = $gw_tx_id;
        }
        if ($target_status === LX_Payment_Status_Manager::STATUS_PAID && empty($tx['paid_at'])) {
            $update['paid_at'] = !empty($parsed['paid_at']) ? (string) $parsed['paid_at'] : $this->now();
        }
        if (!empty($parsed['expired_at'])) {
            $update['expired_at'] = (string) $parsed['expired_at'];
        }
        if (isset($parsed['failure_reason']) && $parsed['failure_reason'] !== '') {
            $update['failure_reason'] = (string) $parsed['failure_reason'];
        }

        $existing_paid = $this->get_paid_transaction($tx['order_id']);
        $updated_tx    = $this->store->update($tx['transaction_id'], $update);

        // Step 9: Synchronize order summary while preserving original winning paid transaction.
        $overpayment_conflict = false;
        $mark_wc_paid         = false;
        $note                 = sprintf(
            'Cập nhật giao dịch %s (%s): %s → %s.',
            $updated_tx['transaction_id'],
            strtoupper($gateway_id),
            $tx['payment_status'],
            $target_status
        );

        if ($target_status === LX_Payment_Status_Manager::STATUS_PAID) {
            if ($existing_paid !== null && $existing_paid['transaction_id'] !== $updated_tx['transaction_id']) {
                $overpayment_conflict = true;
                $note .= sprintf(
                    ' [CẢNH BÁO] Đơn hàng đã được thanh toán bởi giao dịch %s trước đó!',
                    $existing_paid['transaction_id']
                );
                $this->fire_action('lx_payment_duplicate_order_paid', $updated_tx['order_id'], $existing_paid, $updated_tx);
            } else {
                $mark_wc_paid = true;
                $note = sprintf(
                    'Đã xác thực thanh toán thành công qua %s (Mã GD: %s, Mã cổng: %s).',
                    strtoupper($gateway_id),
                    $updated_tx['transaction_id'],
                    $updated_tx['gateway_transaction_id']
                );
                $this->fire_action('lx_payment_order_paid', $updated_tx['order_id'], $updated_tx);
            }
        }

        $this->sync_order($updated_tx['order_id'], $updated_tx, $mark_wc_paid, $note);
        $this->fire_action('lx_payment_status_changed', $updated_tx, $tx['payment_status'], $target_status);

        return array(
            'success'              => true,
            'duplicate'            => false,
            'overpayment_conflict' => $overpayment_conflict,
            'code'                 => 'updated',
            'message'              => $note,
            'status'               => $updated_tx['payment_status'],
            'transaction'          => $updated_tx,
        );
    }

    /**
     * Handle browser redirect return URL.
     * STRICT RULE: A browser redirect can NEVER mark an order or transaction as paid/refunded.
     *
     * @param string $gateway_id
     * @param array  $query_params
     * @param array  $headers
     * @return array
     */
    public function handle_redirect_return($gateway_id, array $query_params, array $headers = array())
    {
        $gateway_id = strtolower(trim((string) $gateway_id));
        $adapter    = $this->registry->get($gateway_id);
        if ($adapter === null) {
            return $this->fail('gateway_not_registered', sprintf('Cổng thanh toán chưa được đăng ký: %s', $gateway_id));
        }

        $parsed   = $adapter->parse_callback($query_params, $headers);
        $tx_id    = isset($parsed['transaction_id']) ? trim((string) $parsed['transaction_id']) : '';
        $gw_tx_id = isset($parsed['gateway_transaction_id']) ? trim((string) $parsed['gateway_transaction_id']) : '';
        $tx       = $this->locate_transaction($gateway_id, $tx_id, $gw_tx_id);

        if ($tx === null) {
            return $this->fail('transaction_not_found', 'Không tìm thấy giao dịch tương ứng với đường dẫn quay về.');
        }

        $claimed_status = isset($parsed['payment_status']) ? LX_Payment_Status_Manager::normalize($parsed['payment_status']) : null;
        if ($claimed_status === null && isset($parsed['raw_status'])) {
            $claimed_status = LX_Payment_Status_Manager::normalize($adapter->normalize_status((string) $parsed['raw_status'], $query_params));
        }

        // Log redirect attempt for traceability without ever mutating paid status.
        $this->store->record_event(array(
            'gateway'         => $gateway_id,
            'event_id'        => 'redirect_' . $tx['transaction_id'] . '_' . substr(hash('sha256', json_encode($query_params) . microtime(true)), 0, 12),
            'transaction_id'  => $tx['transaction_id'],
            'order_id'        => $tx['order_id'],
            'event_type'      => 'redirect',
            'from_status'     => $tx['payment_status'],
            'to_status'       => $tx['payment_status'],
            'amount'          => isset($parsed['amount']) ? (float) $parsed['amount'] : null,
            'currency'        => isset($parsed['currency']) ? (string) $parsed['currency'] : $tx['currency'],
            'signature_valid' => false,
            'source'          => LX_Payment_Status_Manager::SOURCE_REDIRECT,
            'payload'         => array(
                'claimed_status' => $claimed_status,
                'query'          => $query_params,
            ),
            'created_at'      => $this->now(),
        ));

        $waiting_confirm = (
            in_array($claimed_status, array(
                LX_Payment_Status_Manager::STATUS_PAID,
                LX_Payment_Status_Manager::STATUS_REFUNDED,
                LX_Payment_Status_Manager::STATUS_PARTIALLY_REFUNDED,
            ), true)
            && !LX_Payment_Status_Manager::is_paid_status($tx['payment_status'])
        );

        return array(
            'success'               => true,
            'verified'              => false,
            'marked_paid'           => false,
            'awaiting_confirmation' => $waiting_confirm,
            'code'                  => $waiting_confirm ? 'awaiting_verified_callback' : 'redirect_received',
            'message'               => $waiting_confirm
                ? 'Đang chờ xác nhận giao dịch chính thức (IPN/Webhook) từ cổng thanh toán. Không tự đánh dấu đã thanh toán từ redirect.'
                : 'Đã tiếp nhận điều hướng quay về từ cổng thanh toán.',
            'status'                => $tx['payment_status'],
            'transaction'           => $tx,
        );
    }

    /**
     * Record a dedicated refund or partial refund event on a settled transaction.
     *
     * @param string $transaction_id
     * @param float  $refund_amount
     * @param array  $options Keys: event_id, reason, source, verified, gateway_transaction_id, raw_response.
     * @return array
     */
    public function record_refund($transaction_id, $refund_amount, array $options = array())
    {
        $tx = $this->store->find_by_id((string) $transaction_id);
        if ($tx === null) {
            return $this->fail('transaction_not_found', 'Không tìm thấy giao dịch để hoàn tiền.');
        }

        $options['gateway'] = $tx['gateway'];
        if (!isset($options['event_id']) || trim((string) $options['event_id']) === '') {
            $options['event_id'] = 'refund_' . $tx['transaction_id'] . '_' . substr(hash('sha256', $refund_amount . '|' . microtime(true)), 0, 12);
        }
        if (!isset($options['source'])) {
            $options['source'] = LX_Payment_Status_Manager::SOURCE_ADMIN;
        }
        if (!isset($options['verified'])) {
            $options['verified'] = true;
        }

        return $this->apply_refund_event($tx, (float) $refund_amount, $options);
    }

    /**
     * Internal handler enforcing refund invariants, idempotency, and partial vs full calculation.
     *
     * @param array $tx
     * @param float $refund_amount
     * @param array $options
     * @return array
     */
    private function apply_refund_event(array $tx, $refund_amount, array $options)
    {
        $gateway_id = strtolower(trim((string) ($options['gateway'] ?? $tx['gateway'])));
        $event_id   = trim((string) ($options['event_id'] ?? ''));
        $source     = strtolower(trim((string) ($options['source'] ?? LX_Payment_Status_Manager::SOURCE_ADMIN)));
        $verified   = !empty($options['verified']);
        $reason     = isset($options['reason']) ? (string) $options['reason'] : '';

        if ($event_id === '') {
            return $this->fail('missing_event_id', 'Sự kiện hoàn tiền phải có event_id để chống xử lý trùng.');
        }

        if ($this->store->has_event($gateway_id, $event_id)) {
            return array(
                'success'     => true,
                'duplicate'   => true,
                'code'        => 'duplicate_refund_event',
                'message'     => 'Sự kiện hoàn tiền trùng lặp đã được bỏ qua.',
                'status'      => $tx['payment_status'],
                'transaction' => $tx,
            );
        }

        if (!LX_Payment_Status_Manager::is_refundable_status($tx['payment_status'])) {
            return $this->fail(
                'transaction_not_refundable',
                sprintf('Chỉ có thể hoàn tiền giao dịch ở trạng thái paid hoặc partially_refunded (hiện tại: %s).', $tx['payment_status'])
            );
        }

        $refund_amount = (float) $refund_amount;
        if ($refund_amount <= 0) {
            return $this->fail('invalid_refund_amount', 'Số tiền hoàn phải lớn hơn 0.');
        }

        $new_total_refunded = (float) $tx['refunded_amount'] + $refund_amount;
        if ($new_total_refunded > (float) $tx['amount'] + self::AMOUNT_EPSILON) {
            return $this->fail('refund_exceeds_amount', 'Tổng số tiền hoàn vượt quá số tiền giao dịch gốc.');
        }

        $is_full_refund = abs($new_total_refunded - (float) $tx['amount']) <= self::AMOUNT_EPSILON
            || $new_total_refunded >= (float) $tx['amount'];
        $target_status = $is_full_refund
            ? LX_Payment_Status_Manager::STATUS_REFUNDED
            : LX_Payment_Status_Manager::STATUS_PARTIALLY_REFUNDED;
        $event_type = $is_full_refund
            ? LX_Payment_Status_Manager::EVENT_REFUND
            : LX_Payment_Status_Manager::EVENT_PARTIAL_REFUND;

        $eval = LX_Payment_Status_Manager::evaluate_transition($tx['payment_status'], $target_status, array(
            'verified'   => $verified,
            'source'     => $source,
            'event_type' => $event_type,
            'event_id'   => $event_id,
        ));
        if (!$eval['allowed']) {
            return array(
                'success'     => false,
                'duplicate'   => false,
                'code'        => $eval['code'],
                'message'     => $eval['message'],
                'status'      => $tx['payment_status'],
                'transaction' => $tx,
            );
        }

        $claimed = $this->store->record_event(array(
            'gateway'         => $gateway_id,
            'event_id'        => $event_id,
            'transaction_id'  => $tx['transaction_id'],
            'order_id'        => $tx['order_id'],
            'event_type'      => $event_type,
            'from_status'     => $tx['payment_status'],
            'to_status'       => $target_status,
            'amount'          => $refund_amount,
            'currency'        => $tx['currency'],
            'signature_valid' => $verified,
            'source'          => $source,
            'payload'         => array(
                'reason'             => $reason,
                'refund_amount'      => $refund_amount,
                'total_refunded'     => $new_total_refunded,
                'raw_response'       => isset($options['raw_response']) ? $options['raw_response'] : array(),
            ),
            'created_at'      => $this->now(),
        ));

        if (!$claimed) {
            return array(
                'success'     => true,
                'duplicate'   => true,
                'code'        => 'duplicate_refund_event',
                'message'     => 'Sự kiện hoàn tiền trùng lặp đã được bỏ qua.',
                'status'      => $tx['payment_status'],
                'transaction' => $tx,
            );
        }

        $update = array(
            'payment_status'  => $target_status,
            'refunded_amount' => min((float) $tx['amount'], $new_total_refunded),
        );
        if (!empty($options['gateway_transaction_id'])) {
            $update['gateway_transaction_id'] = (string) $options['gateway_transaction_id'];
        }
        if (isset($options['raw_response']) && is_array($options['raw_response'])) {
            $update['gateway_response'] = $options['raw_response'];
        }

        $updated_tx = $this->store->update($tx['transaction_id'], $update);
        $note       = sprintf(
            'Ghi nhận %s cho giao dịch %s: %.2f %s (Tổng đã hoàn: %.2f / %.2f %s).',
            $is_full_refund ? 'hoàn tiền toàn bộ' : 'hoàn tiền một phần',
            $updated_tx['transaction_id'],
            $refund_amount,
            $updated_tx['currency'],
            $updated_tx['refunded_amount'],
            $updated_tx['amount'],
            $updated_tx['currency']
        );
        if ($reason !== '') {
            $note .= ' Lý do: ' . $reason;
        }

        $this->sync_order($updated_tx['order_id'], $updated_tx, false, $note);
        $this->fire_action('lx_payment_refunded', $updated_tx, $refund_amount, $target_status);

        return array(
            'success'     => true,
            'duplicate'   => false,
            'code'        => $target_status,
            'message'     => $note,
            'status'      => $updated_tx['payment_status'],
            'transaction' => $updated_tx,
        );
    }

    /**
     * Identify which transaction actually paid an order among potentially many attempts.
     * Prefers an active 'paid' transaction, then 'partially_refunded', then 'refunded'.
     *
     * @param int $order_id
     * @return array|null
     */
    public function get_paid_transaction($order_id)
    {
        $txs = $this->store->find_by_order_id((int) $order_id, 'ASC');

        $partial_match  = null;
        $refunded_match = null;

        foreach ($txs as $tx) {
            $status = $tx['payment_status'];
            if ($status === LX_Payment_Status_Manager::STATUS_PAID) {
                return $tx;
            }
            if ($status === LX_Payment_Status_Manager::STATUS_PARTIALLY_REFUNDED && $partial_match === null) {
                $partial_match = $tx;
            }
            if ($status === LX_Payment_Status_Manager::STATUS_REFUNDED && $refunded_match === null) {
                $refunded_match = $tx;
            }
        }

        return $partial_match !== null ? $partial_match : $refunded_match;
    }

    /**
     * Return a complete standardized payment summary for an order,
     * clearly separating payment_type, payment_method, payment_status, and transaction history.
     *
     * @param int $order_id
     * @return array
     */
    public function get_order_payment_summary($order_id)
    {
        $order_id = (int) $order_id;
        $order    = $this->order_bridge->get_order_snapshot($order_id);
        $txs      = $this->store->find_by_order_id($order_id, 'DESC');
        $paid_tx  = $this->get_paid_transaction($order_id);
        $last_tx  = !empty($txs) ? $txs[0] : null;

        if ($order !== null) {
            $payment_method = $order['payment_method'];
            $payment_type   = $this->classify_payment_type($payment_method);
        } elseif ($last_tx !== null) {
            $payment_method = $last_tx['gateway'];
            $payment_type   = $last_tx['payment_type'];
        } else {
            $payment_method = '';
            $payment_type   = LX_Payment_Status_Manager::TYPE_OFFLINE;
        }

        if ($paid_tx !== null) {
            $payment_status = $paid_tx['payment_status'];
            $payment_method = $paid_tx['gateway'];
            $payment_type   = $paid_tx['payment_type'];
        } elseif ($last_tx !== null) {
            $payment_status = $last_tx['payment_status'];
            if ($payment_type === LX_Payment_Status_Manager::TYPE_ONLINE) {
                $payment_method = $last_tx['gateway'];
            }
        } elseif ($order !== null && !empty($order['is_paid'])) {
            $payment_status = LX_Payment_Status_Manager::STATUS_PAID;
        } else {
            $payment_status = LX_Payment_Status_Manager::STATUS_PENDING;
        }

        return array(
            'order_id'            => $order_id,
            'payment_type'        => $payment_type,
            'payment_method'      => $payment_method,
            'payment_status'      => $payment_status,
            'payment_status_label'=> LX_Payment_Status_Manager::get_label($payment_status),
            'paid_transaction_id' => $paid_tx !== null ? $paid_tx['transaction_id'] : '',
            'last_transaction_id' => $last_tx !== null ? $last_tx['transaction_id'] : '',
            'total_attempts'      => count($txs),
            'paid_transaction'    => $paid_tx,
            'transactions'        => $txs,
        );
    }

    /**
     * Find a transaction by internal ID first, falling back to gateway + gateway_transaction_id.
     *
     * @param string $gateway_id
     * @param string $tx_id
     * @param string $gw_tx_id
     * @return array|null
     */
    private function locate_transaction($gateway_id, $tx_id, $gw_tx_id)
    {
        if ($tx_id !== '') {
            $found = $this->store->find_by_id($tx_id);
            if ($found !== null) {
                return $found;
            }
        }
        if ($gw_tx_id !== '') {
            return $this->store->find_by_gateway_transaction_id($gateway_id, $gw_tx_id);
        }
        return null;
    }

    /**
     * Sync standardized descriptor back to the order without overwriting winning paid TX ID.
     *
     * @param int    $order_id
     * @param array  $tx
     * @param bool   $mark_wc_paid
     * @param string $note
     * @return void
     */
    private function sync_order($order_id, array $tx, $mark_wc_paid, $note = '')
    {
        $paid_tx        = $this->get_paid_transaction($order_id);
        $summary_status = $paid_tx !== null ? $paid_tx['payment_status'] : $tx['payment_status'];

        $this->order_bridge->sync_order_payment_state($order_id, array(
            'payment_type'           => $tx['payment_type'],
            'payment_method'         => $tx['gateway'],
            'payment_status'         => $summary_status,
            'transaction_id'         => $tx['transaction_id'],
            'gateway_transaction_id' => $tx['gateway_transaction_id'],
            'paid_transaction_id'    => $paid_tx !== null ? $paid_tx['transaction_id'] : '',
            'mark_wc_paid'           => (bool) $mark_wc_paid,
            'note'                   => $note,
        ));
    }

    /**
     * Log rejected callback events under a non-colliding key so forged callbacks
     * cannot poison legitimate gateway event IDs.
     *
     * @param string $gateway_id
     * @param string $event_id
     * @param string $tx_id
     * @param int    $order_id
     * @param string $reason_code
     * @param array  $parsed
     * @param string $source
     * @param bool   $sig_valid
     * @return void
     */
    private function log_rejected_event($gateway_id, $event_id, $tx_id, $order_id, $reason_code, array $parsed, $source, $sig_valid)
    {
        $nonce = substr(hash('sha256', $reason_code . '|' . $event_id . '|' . microtime(true) . '|' . mt_rand()), 0, 12);
        $this->store->record_event(array(
            'gateway'         => $gateway_id,
            'event_id'        => 'rejected_' . $reason_code . '_' . $nonce,
            'transaction_id'  => $tx_id,
            'order_id'        => (int) $order_id,
            'event_type'      => 'rejected_callback',
            'from_status'     => null,
            'to_status'       => (string) ($parsed['payment_status'] ?? 'rejected'),
            'amount'          => isset($parsed['amount']) ? (float) $parsed['amount'] : null,
            'currency'        => isset($parsed['currency']) ? (string) $parsed['currency'] : null,
            'signature_valid' => (bool) $sig_valid,
            'source'          => (string) $source,
            'payload'         => array(
                'reason_code'     => $reason_code,
                'original_event'  => $event_id,
                'raw'             => isset($parsed['raw_response']) ? $parsed['raw_response'] : array(),
            ),
            'created_at'      => $this->now(),
        ));
    }

    /**
     * Helper failure response.
     *
     * @param string $code
     * @param string $message
     * @return array
     */
    private function fail($code, $message)
    {
        return array(
            'success'     => false,
            'duplicate'   => false,
            'code'        => (string) $code,
            'message'     => (string) $message,
            'status'      => null,
            'transaction' => null,
        );
    }

    /**
     * Safe current timestamp helper.
     *
     * @return string
     */
    private function now()
    {
        if (function_exists('current_time')) {
            return (string) current_time('mysql');
        }
        return gmdate('Y-m-d H:i:s');
    }

    /**
     * Safe action hook helper for standalone CLI tests.
     *
     * @param string $hook
     * @param mixed  ...$args
     * @return void
     */
    private function fire_action($hook)
    {
        if (function_exists('do_action')) {
            $args = func_get_args();
            call_user_func_array('do_action', $args);
        }
    }
}
