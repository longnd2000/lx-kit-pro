<?php
/**
 * LX Kit Pro — WooCommerce Order Status Registration for Standardized Payment Gateway Statuses
 *
 * Registers the 9 canonical LX Kit Pro Payment Gateway statuses into WooCommerce
 * (following the same register_post_status + wc_order_statuses convention as GrabExpress)
 * so they appear inside the Orders status dropdown popover, WC Order edit screen,
 * Quick Detail Drawer, and status tabs.
 *
 * NOTE: Every slug is <= 18 characters to fit WordPress wp_posts.post_status (varchar(20)).
 *   - wc-pay-initiated     -> initiated
 *   - wc-pay-pending       -> pending
 *   - wc-pay-processing    -> processing
 *   - wc-pay-paid          -> paid
 *   - wc-pay-failed        -> failed
 *   - wc-pay-cancelled     -> cancelled
 *   - wc-pay-expired       -> expired
 *   - wc-pay-part-refund   -> partially_refunded
 *   - wc-pay-refunded      -> refunded
 *
 * PHP 7.4+ compatible.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Payment_Order_Statuses
{
    /**
     * Map canonical payment_status => WC status slug (without 'wc-' prefix).
     *
     * @return array<string, string>
     */
    public static function get_wc_slug_map()
    {
        return array(
            LX_Payment_Status_Manager::STATUS_INITIATED          => 'pay-initiated',
            LX_Payment_Status_Manager::STATUS_PENDING            => 'pay-pending',
            LX_Payment_Status_Manager::STATUS_PROCESSING         => 'pay-processing',
            LX_Payment_Status_Manager::STATUS_PAID               => 'pay-paid',
            LX_Payment_Status_Manager::STATUS_FAILED             => 'pay-failed',
            LX_Payment_Status_Manager::STATUS_CANCELLED          => 'pay-cancelled',
            LX_Payment_Status_Manager::STATUS_EXPIRED            => 'pay-expired',
            LX_Payment_Status_Manager::STATUS_PARTIALLY_REFUNDED => 'pay-part-refund',
            LX_Payment_Status_Manager::STATUS_REFUNDED           => 'pay-refunded',
        );
    }

    /**
     * Map WC status slug (with or without 'wc-') => canonical payment_status.
     *
     * @param string $wc_status
     * @return string|null
     */
    public static function wc_slug_to_payment_status($wc_status)
    {
        $clean = strtolower(trim((string) $wc_status));
        if (strpos($clean, 'wc-') === 0) {
            $clean = substr($clean, 3);
        }
        $flip = array_flip(self::get_wc_slug_map());
        return isset($flip[$clean]) ? $flip[$clean] : null;
    }

    /**
     * Whether a WC status slug is one of our 9 dedicated Payment Gateway statuses.
     *
     * @param string $wc_status
     * @return bool
     */
    public static function is_payment_wc_status($wc_status)
    {
        return self::wc_slug_to_payment_status($wc_status) !== null;
    }

    /**
     * Register WordPress/WooCommerce hooks.
     *
     * @return void
     */
    public static function init()
    {
        add_action('init', array(__CLASS__, 'register_post_statuses'), 25);
        add_filter('wc_order_statuses', array(__CLASS__, 'add_to_wc_order_statuses'), 25);
        add_filter('woocommerce_order_is_paid_statuses', array(__CLASS__, 'include_in_paid_statuses'));
        add_filter('woocommerce_reports_order_statuses', array(__CLASS__, 'include_in_report_statuses'));
    }

    /**
     * Labels for the WC order status dropdown (prefixed clearly as "Pay:").
     *
     * @return array<string, string>
     */
    public static function get_wc_status_labels()
    {
        return array(
            'wc-pay-initiated'   => __('Pay: Khởi tạo giao dịch', 'lx-landing'),
            'wc-pay-pending'     => __('Pay: Chờ thanh toán', 'lx-landing'),
            'wc-pay-processing'  => __('Pay: Đang xử lý giao dịch', 'lx-landing'),
            'wc-pay-paid'        => __('Pay: Đã thanh toán thành công', 'lx-landing'),
            'wc-pay-failed'      => __('Pay: Thanh toán thất bại', 'lx-landing'),
            'wc-pay-cancelled'   => __('Pay: Giao dịch bị hủy', 'lx-landing'),
            'wc-pay-expired'     => __('Pay: Giao dịch hết hạn', 'lx-landing'),
            'wc-pay-part-refund' => __('Pay: Hoàn tiền một phần', 'lx-landing'),
            'wc-pay-refunded'    => __('Pay: Đã hoàn tiền', 'lx-landing'),
        );
    }

    /**
     * Register all 9 post statuses with WordPress.
     *
     * @return void
     */
    public static function register_post_statuses()
    {
        foreach (self::get_wc_status_labels() as $slug => $label) {
            register_post_status($slug, array(
                'label'                     => $label,
                'public'                    => true,
                'exclude_from_search'       => false,
                'show_in_admin_all_list'    => true,
                'show_in_admin_status_list' => true,
                'label_count'               => _n_noop(
                    $label . ' <span class="count">(%s)</span>',
                    $label . ' <span class="count">(%s)</span>',
                    'lx-landing'
                ),
            ));
        }
    }

    /**
     * Inject all 9 Payment Gateway statuses into WooCommerce order statuses list.
     *
     * @param array $order_statuses
     * @return array
     */
    public static function add_to_wc_order_statuses($order_statuses)
    {
        if (!is_array($order_statuses)) {
            return $order_statuses;
        }
        foreach (self::get_wc_status_labels() as $slug => $label) {
            $order_statuses[$slug] = $label;
        }
        return $order_statuses;
    }

    /**
     * Treat 'pay-paid' and 'pay-part-refund' as paid order statuses in WooCommerce.
     *
     * @param array $statuses
     * @return array
     */
    public static function include_in_paid_statuses($statuses)
    {
        if (!is_array($statuses)) {
            $statuses = array();
        }
        $statuses[] = 'pay-paid';
        $statuses[] = 'pay-part-refund';
        return array_values(array_unique($statuses));
    }

    /**
     * Include 'pay-paid' in WooCommerce sales reports.
     *
     * @param array $statuses
     * @return array
     */
    public static function include_in_report_statuses($statuses)
    {
        if (is_array($statuses)) {
            $statuses[] = 'pay-paid';
        }
        return $statuses;
    }
}
