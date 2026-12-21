<?php
/**
 * LX Kit Pro — Thông báo Tele (Telegram Order & Lead Notifications)
 *
 * Gửi thông báo tức thời qua Telegram Bot khi có đơn hàng WooCommerce mới
 * hoặc Lead tư vấn từ Chatbot/Form (ACF-Free, tương thích mọi theme).
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Helper chính gửi tin nhắn Telegram Bot từ LX Kit Pro.
 *
 * @param string $message Nội dung HTML cần gửi.
 * @return bool
 */
function lx_kit_send_telegram_message($message)
{
    if (empty($message)) {
        return false;
    }

    $token  = function_exists('lx_kit_get_field') ? (string) lx_kit_get_field('telegram_key', 'option') : (string) get_option('options_telegram_key', '');
    $chatID = function_exists('lx_kit_get_field') ? (string) lx_kit_get_field('chat_channel_id', 'option') : (string) get_option('options_chat_channel_id', '');

    $token  = trim($token);
    $chatID = trim($chatID);

    if ($token === '' || $chatID === '') {
        return false;
    }

    $url = 'https://api.telegram.org/bot' . $token . '/sendMessage';

    $response = wp_remote_post($url, [
        'body'    => [
            'chat_id'    => $chatID,
            'text'       => $message,
            'parse_mode' => 'HTML',
        ],
        'timeout' => 10,
    ]);

    if (is_wp_error($response)) {
        return false;
    }

    $response_code = wp_remote_retrieve_response_code($response);
    if ($response_code !== 200) {
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (isset($body['description']) && strpos((string) $body['description'], 'chat not found') !== false && strpos($chatID, '-') !== 0) {
            $retry_id       = '-' . $chatID;
            $retry_response = wp_remote_post($url, [
                'body'    => [
                    'chat_id'    => $retry_id,
                    'text'       => $message,
                    'parse_mode' => 'HTML',
                ],
                'timeout' => 10,
            ]);

            if (!is_wp_error($retry_response) && wp_remote_retrieve_response_code($retry_response) === 200) {
                $option_key = 'chat_channel_id';
                if (function_exists('pll_current_language') && function_exists('pll_default_language')) {
                    $current_lang = pll_current_language();
                    $default_lang = pll_default_language();
                    if ($current_lang && $current_lang !== $default_lang) {
                        $option_key = 'chat_channel_id_' . $current_lang;
                    }
                }
                if (function_exists('lx_kit_update_field')) {
                    lx_kit_update_field($option_key, $retry_id, 'option');
                } else {
                    update_option('options_' . $option_key, $retry_id);
                }
                return true;
            }
        }
        return false;
    }

    return true;
}

// Khai báo alias lx_send_telegram_message() sau theme để tương thích theme không có hàm này
add_action('after_setup_theme', function () {
    if (!function_exists('lx_send_telegram_message')) {
        function lx_send_telegram_message($message)
        {
            return lx_kit_send_telegram_message($message);
        }
    }
}, 5);

/**
 * Tự động gửi thông báo Telegram khi có đơn hàng WooCommerce mới.
 */
add_action('woocommerce_checkout_order_processed', 'lx_kit_woo_telegram_new_order_notification', 10, 1);
add_action('woocommerce_order_status_pending_to_processing', 'lx_kit_woo_telegram_new_order_notification', 10, 1);
add_action('woocommerce_order_status_pending_to_on-hold', 'lx_kit_woo_telegram_new_order_notification', 10, 1);
add_action('woocommerce_order_status_auto-draft_to_processing', 'lx_kit_woo_telegram_new_order_notification', 10, 1);
add_action('woocommerce_order_status_auto-draft_to_on-hold', 'lx_kit_woo_telegram_new_order_notification', 10, 1);
function lx_kit_woo_telegram_new_order_notification($order_id)
{
    if (!$order_id) {
        return;
    }

    $telegram_enabled = function_exists('lx_kit_get_field')
        ? (bool) lx_kit_get_field('lx_woo_enable_telegram_new_order', 'option')
        : (bool) get_option('options_lx_woo_enable_telegram_new_order', false);

    if (!$telegram_enabled) {
        return;
    }

    if (get_post_meta($order_id, '_telegram_noti_sent', true)) {
        return;
    }

    $order = wc_get_order($order_id);
    if (!$order) {
        return;
    }

    $billing_name   = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
    $billing_phone  = (string) $order->get_billing_phone();
    $billing_email  = (string) $order->get_billing_email();
    $total          = str_replace('&nbsp;', ' ', wp_strip_all_tags(wc_price($order->get_total(), ['currency' => $order->get_currency()])));
    $payment_method = (string) $order->get_payment_method_title();
    $status         = (string) wc_get_order_status_name($order->get_status());
    $order_url      = admin_url('post.php?post=' . $order_id . '&action=edit');

    $lead_quality = (string) $order->get_meta('_lx_lead_quality');
    $lead_label   = (string) $order->get_meta('_lx_lead_label');
    $lead_score   = (string) $order->get_meta('_lx_lead_score');
    $lead_reasons = (string) $order->get_meta('_lx_lead_reasons');
    $carrier      = (string) $order->get_meta('_lx_phone_carrier');
    if ($carrier === '' && $billing_phone !== '' && function_exists('lx_woo_detect_vn_carrier')) {
        $carrier = (string) lx_woo_detect_vn_carrier($billing_phone);
    }
    $zalo_phone = ($billing_phone !== '' && function_exists('lx_woo_format_zalo_phone'))
        ? (string) lx_woo_format_zalo_phone($billing_phone)
        : preg_replace('/[^0-9]/', '', $billing_phone);

    $message  = "<b>🛍 ĐƠN HÀNG MỚI #" . htmlspecialchars((string) $order->get_order_number(), ENT_QUOTES, 'UTF-8') . "</b>\n\n";
    $message .= "👤 <b>Khách hàng:</b> " . htmlspecialchars($billing_name, ENT_QUOTES, 'UTF-8') . "\n";
    if ($billing_phone !== '') {
        $phone_line = htmlspecialchars($billing_phone, ENT_QUOTES, 'UTF-8');
        if ($carrier !== '') {
            $phone_line .= ' (' . htmlspecialchars($carrier, ENT_QUOTES, 'UTF-8') . ')';
        }
        if (strlen($zalo_phone) >= 9) {
            $phone_line .= ' · <a href="https://zalo.me/' . htmlspecialchars($zalo_phone, ENT_QUOTES, 'UTF-8') . '">Mở Zalo</a>';
        }
        $message .= "📞 <b>SĐT:</b> " . $phone_line . "\n";
    }
    if ($lead_label !== '') {
        $lead_icon = ($lead_quality === 'trusted') ? '⭐' : (($lead_quality === 'suspect') ? '⚠️' : '✅');
        $lead_line = $lead_icon . ' ' . htmlspecialchars($lead_label, ENT_QUOTES, 'UTF-8');
        if ($lead_score !== '') {
            $lead_line .= ' (' . intval($lead_score) . '/100)';
        }
        if ($lead_reasons !== '') {
            $lead_line .= ' — ' . htmlspecialchars($lead_reasons, ENT_QUOTES, 'UTF-8');
        }
        $message .= "🛡 <b>Lọc Lead:</b> " . $lead_line . "\n";
    }
    if ($billing_email !== '') {
        $message .= "📧 <b>Email:</b> " . htmlspecialchars($billing_email, ENT_QUOTES, 'UTF-8') . "\n";
    }
    $message .= "💰 <b>Tổng tiền:</b> " . htmlspecialchars($total, ENT_QUOTES, 'UTF-8') . "\n";
    $message .= "💳 <b>Thanh toán:</b> " . htmlspecialchars($payment_method, ENT_QUOTES, 'UTF-8') . "\n";
    $message .= "📌 <b>Trạng thái:</b> " . htmlspecialchars($status, ENT_QUOTES, 'UTF-8') . "\n\n";

    $message .= "📦 <b>Chi tiết sản phẩm:</b>\n";
    foreach ($order->get_items() as $item) {
        $product_name = (string) $item->get_name();
        $qty          = (int) $item->get_quantity();
        $subtotal     = str_replace('&nbsp;', ' ', wp_strip_all_tags(wc_price($order->get_line_total($item, true, true))));
        $message     .= '- ' . htmlspecialchars($product_name, ENT_QUOTES, 'UTF-8') . ' (x' . $qty . '): ' . htmlspecialchars($subtotal, ENT_QUOTES, 'UTF-8') . "\n";
    }

    $message .= "\n🔗 <b>Link đơn hàng:</b>\n<a href=\"" . htmlspecialchars($order_url, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($order_url, ENT_QUOTES, 'UTF-8') . '</a>';

    $sent = lx_kit_send_telegram_message($message);
    if ($sent) {
        update_post_meta($order_id, '_telegram_noti_sent', 1);
    }
}
