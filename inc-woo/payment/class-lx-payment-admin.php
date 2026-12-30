<?php
/**
 * LX Kit Pro — WooCommerce Order Payment Meta Box
 *
 * Displays standardized payment_type, payment_method, payment_status,
 * winning paid transaction_id, and full multi-transaction history
 * directly on the WooCommerce Order edit screen (HPOS-safe).
 * No separate standalone admin submenu page is registered.
 * PHP 7.4+ compatible.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Payment_Admin
{
    /**
     * Register Order meta box hook.
     *
     * @return void
     */
    public static function init()
    {
        if (!is_admin()) {
            return;
        }
        add_action('add_meta_boxes', array(__CLASS__, 'register_order_meta_box'));
    }

    /**
     * Register HPOS-compatible Order meta box showing standardized payment history.
     *
     * @return void
     */
    public static function register_order_meta_box()
    {
        $screens = array('shop_order');
        if (function_exists('wc_get_page_screen_id')) {
            $hpos_screen = wc_get_page_screen_id('shop-order');
            if ($hpos_screen) {
                $screens[] = $hpos_screen;
            }
        }
        $screens = array_unique($screens);

        foreach ($screens as $screen) {
            add_meta_box(
                'lx_payment_transactions_box',
                __('LX Payment — Trạng thái & Lịch sử giao dịch', 'lx-landing'),
                array(__CLASS__, 'render_order_meta_box'),
                $screen,
                'normal',
                'default'
            );
        }
    }

    /**
     * Render standardized payment summary and multi-transaction history on the WC Order screen.
     *
     * @param WP_Post|WC_Order $post_or_order
     * @return void
     */
    public static function render_order_meta_box($post_or_order)
    {
        $order_id = ($post_or_order instanceof WC_Order) ? $post_or_order->get_id() : (isset($post_or_order->ID) ? (int) $post_or_order->ID : 0);
        if ($order_id <= 0) {
            return;
        }

        $summary = LX_Payment_Service::instance()->get_order_payment_summary($order_id);
        $color   = LX_Payment_Status_Manager::get_badge_color($summary['payment_status']);
        ?>
        <div style="display:flex;gap:20px;flex-wrap:wrap;margin-bottom:12px;">
            <div><strong><?php echo esc_html__('payment_type:', 'lx-landing'); ?></strong> <code><?php echo esc_html($summary['payment_type']); ?></code></div>
            <div><strong><?php echo esc_html__('payment_method:', 'lx-landing'); ?></strong> <code><?php echo esc_html($summary['payment_method'] ?: '—'); ?></code></div>
            <div>
                <strong><?php echo esc_html__('payment_status:', 'lx-landing'); ?></strong>
                <span style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;color:#fff;background:<?php echo esc_attr($color); ?>;">
                    <?php echo esc_html($summary['payment_status']); ?>
                </span>
            </div>
            <div><strong><?php echo esc_html__('Winning Paid TX:', 'lx-landing'); ?></strong> <code><?php echo esc_html($summary['paid_transaction_id'] ?: '—'); ?></code></div>
            <div><strong><?php echo esc_html__('Tổng lần thử:', 'lx-landing'); ?></strong> <?php echo (int) $summary['total_attempts']; ?></div>
        </div>

        <?php if (!empty($summary['transactions'])) : ?>
            <table class="widefat striped" style="font-size:12px;">
                <thead>
                    <tr>
                        <th><?php echo esc_html__('Transaction ID', 'lx-landing'); ?></th>
                        <th><?php echo esc_html__('Gateway', 'lx-landing'); ?></th>
                        <th><?php echo esc_html__('Gateway TX ID', 'lx-landing'); ?></th>
                        <th><?php echo esc_html__('Status', 'lx-landing'); ?></th>
                        <th><?php echo esc_html__('Amount', 'lx-landing'); ?></th>
                        <th><?php echo esc_html__('Paid At', 'lx-landing'); ?></th>
                        <th><?php echo esc_html__('Reason', 'lx-landing'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($summary['transactions'] as $tx) : ?>
                        <tr>
                            <td>
                                <code><?php echo esc_html($tx['transaction_id']); ?></code>
                                <?php if ($tx['transaction_id'] === $summary['paid_transaction_id']) : ?>
                                    <strong style="color:#16a34a;"> ★</strong>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html($tx['gateway']); ?></td>
                            <td><code><?php echo esc_html($tx['gateway_transaction_id'] ?: '—'); ?></code></td>
                            <td><code><?php echo esc_html($tx['payment_status']); ?></code></td>
                            <td><?php echo esc_html(number_format((float) $tx['amount'], 0, ',', '.')); ?> <?php echo esc_html($tx['currency']); ?></td>
                            <td><?php echo esc_html($tx['paid_at'] ?: '—'); ?></td>
                            <td><?php echo esc_html($tx['failure_reason'] ?: '—'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else : ?>
            <p style="margin:0;color:#646970;"><?php echo esc_html__('Chưa có bản ghi giao dịch thanh toán online riêng cho đơn hàng này.', 'lx-landing'); ?></p>
        <?php endif;
    }
}
