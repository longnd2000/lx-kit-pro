<?php
/**
 * LX Kit Pro — WooCommerce Order Bridge (HPOS-safe)
 *
 * Keeps Order meta synchronized with canonical payment_type, payment_method,
 * payment_status, and the winning paid transaction_id without coupling
 * Payment Business Logic directly to WC_Order internals.
 * PHP 7.4+ compatible.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

interface LX_Payment_Order_Bridge_Interface
{
    /**
     * Fetch normalized order snapshot needed for payment verification.
     *
     * @param int $order_id
     * @return array|null{
     *   order_id: int,
     *   total: float,
     *   currency: string,
     *   payment_method: string,
     *   payment_type: string,
     *   is_paid: bool,
     *   status: string
     * }
     */
    public function get_order_snapshot($order_id);

    /**
     * Sync standardized payment state metadata and notes onto the order.
     *
     * @param int   $order_id
     * @param array $state {
     *   payment_type: string,
     *   payment_method: string,
     *   payment_status: string,
     *   transaction_id: string,
     *   gateway_transaction_id: string,
     *   paid_transaction_id: string,
     *   mark_wc_paid: bool,
     *   note: string
     * }
     * @return void
     */
    public function sync_order_payment_state($order_id, array $state);
}

/**
 * WooCommerce HPOS-compatible order bridge implementation.
 */
class LX_Payment_Order_Bridge_WC implements LX_Payment_Order_Bridge_Interface
{
    const META_PAYMENT_TYPE        = '_lx_payment_type';
    const META_PAYMENT_METHOD      = '_lx_payment_method';
    const META_PAYMENT_STATUS      = '_lx_payment_status';
    const META_PAID_TRANSACTION_ID = '_lx_paid_transaction_id';
    const META_LAST_TRANSACTION_ID = '_lx_last_transaction_id';

    /**
     * {@inheritdoc}
     */
    public function get_order_snapshot($order_id)
    {
        if (!function_exists('wc_get_order')) {
            return null;
        }
        $order = wc_get_order((int) $order_id);
        if (!$order) {
            return null;
        }

        $method = strtolower(trim((string) $order->get_payment_method()));
        $type   = (string) $order->get_meta(self::META_PAYMENT_TYPE, true);
        if (!in_array($type, LX_Payment_Status_Manager::get_payment_types(), true)) {
            $type = LX_Payment_Status_Manager::classify_payment_type($method);
        }

        return array(
            'order_id'       => (int) $order->get_id(),
            'total'          => (float) $order->get_total(),
            'currency'       => strtoupper((string) $order->get_currency()),
            'payment_method' => $method,
            'payment_type'   => $type,
            'is_paid'        => (bool) $order->is_paid(),
            'status'         => (string) $order->get_status(),
        );
    }

    /**
     * {@inheritdoc}
     */
    public function sync_order_payment_state($order_id, array $state)
    {
        if (!function_exists('wc_get_order')) {
            return;
        }
        $order = wc_get_order((int) $order_id);
        if (!$order) {
            return;
        }

        $payment_type   = isset($state['payment_type']) ? (string) $state['payment_type'] : LX_Payment_Status_Manager::TYPE_ONLINE;
        $payment_method = isset($state['payment_method']) ? (string) $state['payment_method'] : '';
        $payment_status = isset($state['payment_status']) ? (string) $state['payment_status'] : '';
        $tx_id          = isset($state['transaction_id']) ? (string) $state['transaction_id'] : '';
        $gw_tx_id       = isset($state['gateway_transaction_id']) ? (string) $state['gateway_transaction_id'] : '';
        $paid_tx_id     = isset($state['paid_transaction_id']) ? (string) $state['paid_transaction_id'] : '';
        $mark_wc_paid   = !empty($state['mark_wc_paid']);
        $note           = isset($state['note']) ? trim((string) $state['note']) : '';

        $order->update_meta_data(self::META_PAYMENT_TYPE, $payment_type);
        if ($payment_method !== '') {
            $order->update_meta_data(self::META_PAYMENT_METHOD, $payment_method);
        }
        if (LX_Payment_Status_Manager::is_valid($payment_status)) {
            $order->update_meta_data(self::META_PAYMENT_STATUS, $payment_status);
        }
        if ($tx_id !== '') {
            $order->update_meta_data(self::META_LAST_TRANSACTION_ID, $tx_id);
        }
        if ($paid_tx_id !== '') {
            $order->update_meta_data(self::META_PAID_TRANSACTION_ID, $paid_tx_id);
        }

        // Only mark WooCommerce order paid when explicitly authorized by verified payment service.
        if ($mark_wc_paid && $payment_status === LX_Payment_Status_Manager::STATUS_PAID && !$order->is_paid()) {
            if ($gw_tx_id !== '') {
                $order->set_transaction_id($gw_tx_id);
            }
            $order->payment_complete($gw_tx_id !== '' ? $gw_tx_id : $tx_id);
        }

        $order->save();

        if ($note !== '') {
            $order->add_order_note($note, 0, false);
        }
    }
}
