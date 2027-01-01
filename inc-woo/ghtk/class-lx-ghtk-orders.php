<?php
/**
 * LX Kit Pro — GHTK Order Statuses, Meta & Admin Actions
 *
 * - Đăng ký 3 trạng thái đơn hàng `ghtk-shipping`, `ghtk-delivered`, `ghtk-failed`
 *   (tự động được nhóm vào "Vận chuyển" trong admin-orders-dashboard.php).
 * - Lưu thông tin vận chuyển GHTK khi tạo đơn.
 * - Hiển thị panel đẩy đơn / cập nhật trạng thái / hủy đơn trong Admin Order.
 * - Hiển thị mã vận đơn GHTK cho khách hàng trên Thank You / Chi tiết đơn / Email.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_GHTK_Orders
{
    public static function init()
    {
        add_action('init', [__CLASS__, 'register_order_statuses'], 21);
        add_filter('wc_order_statuses', [__CLASS__, 'add_order_statuses'], 21);
        add_filter('woocommerce_reports_order_statuses', [__CLASS__, 'include_in_reports']);
        add_action('admin_head', [__CLASS__, 'admin_order_status_badge_css']);

        add_action('woocommerce_checkout_create_order', [__CLASS__, 'save_order_shipping_meta'], 21, 2);
        add_action('woocommerce_order_status_ghtk-shipping', [__CLASS__, 'handle_status_ghtk_shipping'], 20, 2);

        add_action('woocommerce_order_details_after_order_table', [__CLASS__, 'render_customer_order_details'], 21);
        add_action('woocommerce_email_after_order_table', [__CLASS__, 'render_email_order_details'], 21, 4);
        add_action('woocommerce_admin_order_data_after_shipping_address', [__CLASS__, 'render_admin_order_panel'], 21);

        add_action('wp_ajax_lx_ghtk_admin_book', [__CLASS__, 'ajax_admin_book']);
        add_action('wp_ajax_lx_ghtk_admin_refresh', [__CLASS__, 'ajax_admin_refresh']);
        add_action('wp_ajax_lx_ghtk_admin_cancel', [__CLASS__, 'ajax_admin_cancel']);
    }

    public static function register_order_statuses()
    {
        if (empty(lx_ghtk_get_opt('lx_woo_ghtk_enable', 0))) {
            return;
        }

        $statuses = [
            'wc-ghtk-shipping' => [
                'label'       => __('Chuyển GHTK', 'lx-landing'),
                'label_count' => _n_noop('Chuyển GHTK <span class="count">(%s)</span>', 'Chuyển GHTK <span class="count">(%s)</span>', 'lx-landing'),
            ],
            'wc-ghtk-delivered' => [
                'label'       => __('GHTK đã giao', 'lx-landing'),
                'label_count' => _n_noop('GHTK đã giao <span class="count">(%s)</span>', 'GHTK đã giao <span class="count">(%s)</span>', 'lx-landing'),
            ],
            'wc-ghtk-failed' => [
                'label'       => __('GHTK giao thất bại / Hủy', 'lx-landing'),
                'label_count' => _n_noop('GHTK giao thất bại / Hủy <span class="count">(%s)</span>', 'GHTK giao thất bại / Hủy <span class="count">(%s)</span>', 'lx-landing'),
            ],
        ];

        foreach ($statuses as $slug => $cfg) {
            register_post_status($slug, [
                'label'                     => $cfg['label'],
                'public'                    => true,
                'exclude_from_search'       => false,
                'show_in_admin_all_list'    => true,
                'show_in_admin_status_list' => true,
                'label_count'               => $cfg['label_count'],
            ]);
        }
    }

    public static function add_order_statuses($order_statuses)
    {
        if (empty(lx_ghtk_get_opt('lx_woo_ghtk_enable', 0)) || !is_array($order_statuses)) {
            return $order_statuses;
        }

        $new = [];
        $inserted = false;
        foreach ($order_statuses as $key => $label) {
            $new[$key] = $label;
            if ($key === 'wc-processing') {
                $new['wc-ghtk-shipping']  = __('Chuyển GHTK', 'lx-landing');
                $new['wc-ghtk-delivered'] = __('GHTK đã giao', 'lx-landing');
                $new['wc-ghtk-failed']    = __('GHTK giao thất bại / Hủy', 'lx-landing');
                $inserted = true;
            }
        }
        if (!$inserted) {
            $new['wc-ghtk-shipping']  = __('Chuyển GHTK', 'lx-landing');
            $new['wc-ghtk-delivered'] = __('GHTK đã giao', 'lx-landing');
            $new['wc-ghtk-failed']    = __('GHTK giao thất bại / Hủy', 'lx-landing');
        }
        return $new;
    }

    public static function include_in_reports($statuses)
    {
        if (!empty(lx_ghtk_get_opt('lx_woo_ghtk_enable', 0)) && is_array($statuses)) {
            $statuses[] = 'ghtk-delivered';
        }
        return $statuses;
    }

    public static function admin_order_status_badge_css()
    {
        if (empty(lx_ghtk_get_opt('lx_woo_ghtk_enable', 0))) {
            return;
        }
        ?>
        <style>
            mark.order-status.status-ghtk-shipping {
                background: #ffedd5;
                color: #c2410c;
            }
            mark.order-status.status-ghtk-delivered {
                background: #dcfce7;
                color: #15803d;
            }
            mark.order-status.status-ghtk-failed {
                background: #fee2e2;
                color: #b91c1c;
            }
        </style>
        <?php
    }

    public static function save_order_shipping_meta(WC_Order $order, $data)
    {
        $chosen = '';
        if (isset($_POST['shipping_method'][0])) {
            $chosen = sanitize_text_field(wp_unslash($_POST['shipping_method'][0]));
        } elseif (function_exists('WC') && WC()->session) {
            $arr = (array) WC()->session->get('chosen_shipping_methods', []);
            $chosen = (string) ($arr[0] ?? '');
        }
        if (strpos($chosen, 'lx_ghtk') !== 0) {
            return;
        }
        $transport = strpos($chosen, ':fly') !== false ? 'fly' : 'road';
        $order->update_meta_data('_lx_ghtk_transport', $transport);
    }

    public static function handle_status_ghtk_shipping($order_id, $order = null)
    {
        if (empty(lx_ghtk_get_opt('lx_woo_ghtk_enable', 0))) {
            return;
        }
        if (!$order instanceof WC_Order) {
            $order = wc_get_order($order_id);
        }
        if (!$order || $order->get_meta('_lx_ghtk_label') !== '') {
            return;
        }
        // Không đẩy sang GHTK nếu đơn này được đặt bằng GrabExpress
        if ($order->has_shipping_method('lx_grab_express') && !$order->has_shipping_method('lx_ghtk')) {
            return;
        }

        $res = LX_GHTK_API::create_order_for_wc_order($order);
        if (is_wp_error($res)) {
            $err = $res->get_error_message();
            $order->update_meta_data('_lx_ghtk_last_reason', $err);
            $order->save();
            $order->update_status('ghtk-failed', __('Đẩy đơn GHTK thất bại: ', 'lx-landing') . $err);
        }
    }

    public static function render_customer_order_details($order)
    {
        if (!$order instanceof WC_Order) {
            return;
        }
        $label       = (string) $order->get_meta('_lx_ghtk_label');
        $status_text = (string) $order->get_meta('_lx_ghtk_status_text');
        $est_deliv   = (string) $order->get_meta('_lx_ghtk_est_deliver_time');

        if ($label === '') {
            return;
        }
        ?>
        <section class="lx-ghtk-order-summary" style="margin:20px 0;padding:16px 18px;border:1px solid #fed7aa;border-radius:10px;background:#fff7ed;">
            <h2 style="margin:0 0 10px;font-size:16px;color:#c2410c;">
                <?php echo esc_html__('Thông tin giao hàng GHTK', 'lx-landing'); ?>
            </h2>
            <table class="shop_table" style="width:100%;margin:0;background:transparent;">
                <tbody>
                    <tr>
                        <th style="width:40%;text-align:left;"><?php echo esc_html__('Mã vận đơn GHTK:', 'lx-landing'); ?></th>
                        <td><code><?php echo esc_html($label); ?></code></td>
                    </tr>
                    <?php if ($status_text !== '') : ?>
                        <tr>
                            <th style="text-align:left;"><?php echo esc_html__('Trạng thái:', 'lx-landing'); ?></th>
                            <td><strong><?php echo esc_html($status_text); ?></strong></td>
                        </tr>
                    <?php endif; ?>
                    <?php if ($est_deliv !== '') : ?>
                        <tr>
                            <th style="text-align:left;"><?php echo esc_html__('Dự kiến giao:', 'lx-landing'); ?></th>
                            <td><?php echo esc_html($est_deliv); ?></td>
                        </tr>
                    <?php endif; ?>
                    <tr>
                        <th style="text-align:left;"><?php echo esc_html__('Tra cứu hành trình:', 'lx-landing'); ?></th>
                        <td><a href="<?php echo esc_url('https://i.ghtk.vn/' . rawurlencode($label)); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Theo dõi đơn trên GHTK →', 'lx-landing'); ?></a></td>
                    </tr>
                </tbody>
            </table>
        </section>
        <?php
    }

    public static function render_email_order_details($order, $sent_to_admin, $plain_text, $email)
    {
        if (!$order instanceof WC_Order) {
            return;
        }
        $label = (string) $order->get_meta('_lx_ghtk_label');
        if ($label === '') {
            return;
        }
        if ($plain_text) {
            echo "\n" . __('Mã vận đơn GHTK:', 'lx-landing') . ' ' . $label . "\n";
            return;
        }
        echo '<div style="margin:16px 0;padding:12px 16px;border:1px solid #fed7aa;border-radius:8px;background:#fff7ed;">';
        echo '<strong style="color:#c2410c;">' . esc_html__('Mã vận đơn GHTK:', 'lx-landing') . '</strong> ';
        echo '<code>' . esc_html($label) . '</code>';
        echo '</div>';
    }

    public static function render_admin_order_panel($order)
    {
        if (!$order instanceof WC_Order) {
            return;
        }
        $label       = (string) $order->get_meta('_lx_ghtk_label');
        $status_text = (string) $order->get_meta('_lx_ghtk_status_text');
        $transport   = (string) $order->get_meta('_lx_ghtk_transport');
        $actual_fee  = $order->get_meta('_lx_ghtk_actual_fee');

        if ($label === '' && !$order->has_shipping_method('lx_ghtk')) {
            return;
        }

        $nonce = wp_create_nonce('lx_ghtk_admin_order_' . $order->get_id());
        ?>
        <div class="lx-ghtk-admin-box" style="margin-top:14px;padding:12px 14px;border:1px solid #fdba74;border-radius:8px;background:#fff7ed;">
            <h4 style="margin:0 0 8px;color:#9a3412;">📦 <?php echo esc_html__('Giao Hàng Tiết Kiệm (GHTK)', 'lx-landing'); ?></h4>
            <?php if ($transport !== '') : ?>
                <p style="margin:0 0 6px;">
                    <strong><?php echo esc_html__('Hình thức:', 'lx-landing'); ?></strong> <?php echo esc_html($transport === 'fly' ? __('Đường bay', 'lx-landing') : __('Đường bộ', 'lx-landing')); ?>
                </p>
            <?php endif; ?>
            <?php if ($label !== '') : ?>
                <p style="margin:6px 0;">
                    <strong><?php echo esc_html__('Mã vận đơn:', 'lx-landing'); ?></strong> <code><?php echo esc_html($label); ?></code><br>
                    <strong><?php echo esc_html__('Trạng thái:', 'lx-landing'); ?></strong> <span><?php echo esc_html($status_text ?: '—'); ?></span>
                    <?php if ($actual_fee !== '') : ?>
                        <br><strong><?php echo esc_html__('Phí GHTK:', 'lx-landing'); ?></strong> <?php echo wp_kses_post(wc_price((float) $actual_fee)); ?>
                    <?php endif; ?>
                    <br><a href="<?php echo esc_url('https://i.ghtk.vn/' . rawurlencode($label)); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Tra cứu trên GHTK ↗', 'lx-landing'); ?></a>
                </p>
                <p style="margin:8px 0 0;display:flex;gap:6px;flex-wrap:wrap;">
                    <button type="button" class="button button-small lx-ghtk-admin-action" data-action="refresh" data-order="<?php echo (int) $order->get_id(); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
                        <?php echo esc_html__('Cập nhật trạng thái', 'lx-landing'); ?>
                    </button>
                    <button type="button" class="button button-small lx-ghtk-admin-action" data-action="cancel" data-order="<?php echo (int) $order->get_id(); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
                        <?php echo esc_html__('Hủy đơn GHTK', 'lx-landing'); ?>
                    </button>
                </p>
            <?php else : ?>
                <p style="margin:8px 0 0;">
                    <button type="button" class="button button-primary button-small lx-ghtk-admin-action" data-action="book" data-order="<?php echo (int) $order->get_id(); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
                        <?php echo esc_html__('Đẩy đơn sang GHTK', 'lx-landing'); ?>
                    </button>
                </p>
            <?php endif; ?>
            <div class="lx-ghtk-admin-msg" style="margin-top:6px;font-size:12px;"></div>
        </div>
        <script>
        (function($){
            $(document).off('click.lxGhtkAdmin').on('click.lxGhtkAdmin', '.lx-ghtk-admin-action', function(e){
                e.preventDefault();
                var $btn = $(this);
                var act = $btn.data('action');
                if (act === 'cancel' && !confirm('<?php echo esc_js(__('Bạn chắc chắn muốn hủy vận đơn GHTK này?', 'lx-landing')); ?>')) {
                    return;
                }
                var $box = $btn.closest('.lx-ghtk-admin-box');
                var $msg = $box.find('.lx-ghtk-admin-msg');
                $box.find('.lx-ghtk-admin-action').prop('disabled', true);
                $msg.css('color', '#475569').text('<?php echo esc_js(__('Đang kết nối GHTK...', 'lx-landing')); ?>');

                $.post(ajaxurl, {
                    action: 'lx_ghtk_admin_' + act,
                    order_id: $btn.data('order'),
                    nonce: $btn.data('nonce')
                }, function(res){
                    if (res && res.success) {
                        $msg.css('color', '#15803d').text(res.data.message || 'OK');
                        setTimeout(function(){ window.location.reload(); }, 900);
                    } else {
                        $box.find('.lx-ghtk-admin-action').prop('disabled', false);
                        $msg.css('color', '#dc2626').text((res && res.data && res.data.message) ? res.data.message : 'Thất bại');
                    }
                }).fail(function(){
                    $box.find('.lx-ghtk-admin-action').prop('disabled', false);
                    $msg.css('color', '#dc2626').text('<?php echo esc_js(__('Lỗi kết nối máy chủ.', 'lx-landing')); ?>');
                });
            });
        })(jQuery);
        </script>
        <?php
    }

    private static function verify_admin_ajax()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Không có quyền thực hiện.', 'lx-landing')]);
        }
        $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        $nonce    = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!$order_id || !wp_verify_nonce($nonce, 'lx_ghtk_admin_order_' . $order_id)) {
            wp_send_json_error(['message' => __('Phiên làm việc không hợp lệ.', 'lx-landing')]);
        }
        $order = wc_get_order($order_id);
        if (!$order) {
            wp_send_json_error(['message' => __('Không tìm thấy đơn hàng.', 'lx-landing')]);
        }
        return $order;
    }

    public static function ajax_admin_book()
    {
        $order = self::verify_admin_ajax();
        $res   = LX_GHTK_API::create_order_for_wc_order($order);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()]);
        }
        wp_send_json_success(['message' => sprintf(__('Đã tạo vận đơn GHTK: %s', 'lx-landing'), $res['order']['label'] ?? '')]);
    }

    public static function ajax_admin_refresh()
    {
        $order = self::verify_admin_ajax();
        $label = (string) $order->get_meta('_lx_ghtk_label');
        if ($label === '') {
            wp_send_json_error(['message' => __('Đơn hàng chưa có mã vận đơn GHTK.', 'lx-landing')]);
        }
        $res = LX_GHTK_API::get_order_status($label);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()]);
        }
        $status_id = 0;
        if (isset($res['order']['status'])) {
            $status_id = (int) $res['order']['status'];
        } elseif (isset($res['order']['status_id'])) {
            $status_id = (int) $res['order']['status_id'];
        }
        $text = !empty($res['order']['status_text'])
            ? sanitize_text_field((string) $res['order']['status_text'])
            : LX_GHTK_API::get_status_label($status_id);
        $order->update_meta_data('_lx_ghtk_status_id', (string) $status_id);
        $order->update_meta_data('_lx_ghtk_status_text', $text);
        $order->save();
        LX_GHTK_API::sync_wc_order_status_from_ghtk($order, $status_id);
        wp_send_json_success(['message' => sprintf(__('Trạng thái mới nhất: %s', 'lx-landing'), $text)]);
    }

    public static function ajax_admin_cancel()
    {
        $order = self::verify_admin_ajax();
        $label = (string) $order->get_meta('_lx_ghtk_label');
        if ($label === '') {
            wp_send_json_error(['message' => __('Đơn hàng chưa có mã vận đơn GHTK.', 'lx-landing')]);
        }
        $res = LX_GHTK_API::cancel_order($label);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()]);
        }
        $order->update_meta_data('_lx_ghtk_status_id', '-1');
        $order->update_meta_data('_lx_ghtk_status_text', LX_GHTK_API::get_status_label(-1));
        $order->save();
        $order->add_order_note(sprintf(__('Đã hủy vận đơn GHTK: %s', 'lx-landing'), $label));
        wp_send_json_success(['message' => __('Đã hủy vận đơn GHTK thành công.', 'lx-landing')]);
    }
}
