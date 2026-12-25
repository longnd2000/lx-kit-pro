<?php
/**
 * LX Kit Pro — WooCommerce Extension Submenus & Schemas (Zero ACF Pro)
 *
 * Chỉ hiển thị khi WooCommerce được cài đặt & kích hoạt.
 * Các submenu trực thuộc LX Kit Pro:
 * - Đăng nhập Google (lx-kit-woo-google-login)
 * - Flash Sale (lx-kit-woo-flash-sale)
 * - Thông báo Tele (lx-kit-woo-telegram) [đổi tên từ Send noti Social]
 * - Add-on service (lx-kit-woo-global-services)
 * - Giỏ hàng AI (lx-kit-woo-ai-cart)
 * - Woo Mở rộng (lx-kit-woo-extended) [Smart Product, Smart Order, Ví điện tử, Affiliate, Ticket hỗ trợ, Địa chỉ cấp 2 VN]
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('lx_kit/init', 'lx_kit_woo_register_submenus_and_fields', 30);
function lx_kit_woo_register_submenus_and_fields()
{
    if (!class_exists('WooCommerce')) {
        return;
    }
    if (!function_exists('lx_kit_register_options_sub_page') || !function_exists('lx_kit_register_field_group') || !function_exists('lx_kit_is_module_enabled')) {
        return;
    }

    $parsed_home = wp_parse_url(home_url());
    $js_origin   = ($parsed_home['scheme'] ?? 'http') . '://' . ($parsed_home['host'] ?? 'localhost');
    if (!empty($parsed_home['port'])) {
        $js_origin .= ':' . $parsed_home['port'];
    }

    $woo_subpages = [
        'lx-kit-woo-google-login'    => ['label' => __('Đăng nhập Google', 'lx-landing'), 'pos' => 7, 'module' => 'woo_google_login'],
        'lx-kit-woo-flash-sale'      => ['label' => __('Flash Sale', 'lx-landing'), 'pos' => 8, 'module' => 'woo_flash_sale'],
        'lx-kit-woo-telegram'        => ['label' => __('Thông báo Tele', 'lx-landing'), 'pos' => 9, 'module' => 'woo_telegram'],
        'lx-kit-woo-global-services' => ['label' => __('Add-on service', 'lx-landing'), 'pos' => 10, 'module' => 'woo_global_services'],
        'lx-kit-woo-ai-cart'         => ['label' => __('Giỏ hàng AI', 'lx-landing'), 'pos' => 11, 'module' => 'woo_ai_cart'],
    ];

    foreach ($woo_subpages as $slug => $item) {
        if (!lx_kit_is_module_enabled($item['module'])) {
            continue;
        }
        lx_kit_register_options_sub_page([
            'page_title'  => $item['label'],
            'menu_title'  => $item['label'],
            'parent_slug' => 'lx-kit-pro',
            'menu_slug'   => $slug,
            'capability'  => 'manage_options',
            'position'    => $item['pos'],
        ]);
    }

    // ── 1. Đăng nhập Google ─────────────────────────────────────────────
    if (lx_kit_is_module_enabled('woo_google_login')) {
    lx_kit_register_field_group([
        'key'      => 'group_lx_kit_woo_google_login',
        'title'    => __('Đăng nhập Google (One Tap & OAuth)', 'lx-landing'),
        'location' => [[['param' => 'options_page', 'operator' => '==', 'value' => 'lx-kit-woo-google-login']]],
        'fields'   => [
            [
                'key'           => 'field_lx_woo_enable_google_login',
                'label'         => __('Bật đăng nhập Google', 'lx-landing'),
                'name'          => 'lx_woo_enable_google_login',
                'type'          => 'true_false',
                'ui'            => 1,
                'default_value' => 0,
                'message'       => __('Hiển thị nút "Tiếp tục với Google" trên form Đăng nhập / Đăng ký WooCommerce và bật Google One Tap.', 'lx-landing'),
            ],
            [
                'key'               => 'field_lx_woo_google_client_id',
                'label'             => __('Google Client ID', 'lx-landing'),
                'name'              => 'lx_woo_google_client_id',
                'type'              => 'text',
                'conditional_logic' => [[['field' => 'field_lx_woo_enable_google_login', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_woo_google_client_secret',
                'label'             => __('Google Client Secret', 'lx-landing'),
                'name'              => 'lx_woo_google_client_secret',
                'type'              => 'text',
                'conditional_logic' => [[['field' => 'field_lx_woo_enable_google_login', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_woo_hide_default_login_form',
                'label'             => __('Ẩn form đăng nhập mặc định của WooCommerce', 'lx-landing'),
                'name'              => 'lx_woo_hide_default_login_form',
                'type'              => 'true_false',
                'ui'                => 1,
                'default_value'     => 0,
                'message'           => __('Ẩn ô nhập tài khoản/mật khẩu và form đăng ký mặc định của WooCommerce, chỉ giữ lại nút đăng nhập Google / Zalo.', 'lx-landing'),
                'conditional_logic' => [[['field' => 'field_lx_woo_enable_google_login', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_woo_google_login_instructions',
                'label'             => __('Hướng dẫn lấy thông tin cấu hình', 'lx-landing'),
                'name'              => '',
                'type'              => 'message',
                'message'           => '<ol style="margin-top:0;padding-left:18px;">'
                    . '<li>Truy cập <a href="https://console.cloud.google.com/" target="_blank">Google Cloud Console</a>.</li>'
                    . '<li>Tạo <strong>OAuth client ID</strong> (Web application).</li>'
                    . '<li>Tại mục <strong>Authorized JavaScript origins</strong>, dán:<br><code style="display:inline-block;margin:6px 0;background:#fff;border:1px solid #ddd;padding:4px 8px;border-radius:4px;color:#2271b1;font-weight:600;">' . htmlspecialchars($js_origin, ENT_QUOTES, 'UTF-8') . '</code></li>'
                    . '<li>Tại mục <strong>Authorized redirect URIs</strong>, dán chính xác:<br><code style="display:inline-block;margin:6px 0;background:#fff;border:1px solid #ddd;padding:4px 8px;border-radius:4px;color:#d63638;font-weight:600;">' . htmlspecialchars(home_url('/google-login'), ENT_QUOTES, 'UTF-8') . '</code></li>'
                    . '<li>Copy <strong>Client ID</strong> và <strong>Client Secret</strong> dán vào bên trên.</li>'
                    . '</ol>',
                'conditional_logic' => [[['field' => 'field_lx_woo_enable_google_login', 'operator' => '==', 'value' => '1']]],
            ],
        ],
    ]);
    }

    // ── 2. Flash Sale ───────────────────────────────────────────────────
    if (lx_kit_is_module_enabled('woo_flash_sale')) {
    lx_kit_register_field_group([
        'key'        => 'group_lx_kit_woo_flash_sale',
        'title'      => __('Cấu hình Chiến dịch Flash Sale', 'lx-landing'),
        'menu_order' => 10,
        'location'   => [[['param' => 'options_page', 'operator' => '==', 'value' => 'lx-kit-woo-flash-sale']]],
        'fields'   => [
            [
                'key'           => 'field_lx_fs_enable',
                'label'         => __('Sử dụng Flash Sale', 'lx-landing'),
                'name'          => 'lx_fs_enable',
                'type'          => 'true_false',
                'ui'            => 1,
                'default_value' => 0,
                'message'       => __('Nếu tắt thì ngừng chương trình Flash Sale và ẩn đồng hồ đếm ngược ngoài frontend.', 'lx-landing'),
            ],
            [
                'key'               => 'field_lx_fs_campaigns',
                'label'             => __('Các chiến dịch Flash Sale', 'lx-landing'),
                'instructions'      => __('Shortcode nhúng mặc định: [lx_flash_sale] (hoặc [lx_products], [lx_product_card id="..."]).', 'lx-landing'),
                'name'              => 'lx_fs_campaigns',
                'type'              => 'repeater',
                'layout'            => 'row',
                'button_label'      => __('Thêm chiến dịch', 'lx-landing'),
                'conditional_logic' => [[['field' => 'field_lx_fs_enable', 'operator' => '==', 'value' => '1']]],
                'sub_fields'        => [
                    [
                        'key'      => 'field_lx_fs_campaign_name',
                        'label'    => __('Tên chiến dịch', 'lx-landing'),
                        'name'     => 'campaign_name',
                        'type'     => 'text',
                        'required' => 1,
                    ],
                    [
                        'key'          => 'field_lx_fs_start_time',
                        'label'        => __('Thời gian bắt đầu', 'lx-landing'),
                        'name'         => 'lx_fs_start_time',
                        'type'         => 'date_time_picker',
                    ],
                    [
                        'key'          => 'field_lx_fs_end_time',
                        'label'        => __('Thời gian kết thúc', 'lx-landing'),
                        'name'         => 'lx_fs_end_time',
                        'type'         => 'date_time_picker',
                    ],
                    [
                        'key'          => 'field_lx_fs_quick_group',
                        'label'        => __('Thêm nhanh hàng loạt', 'lx-landing'),
                        'instructions' => __('Chọn nhiều sản phẩm & thông số rồi bấm "Thêm hàng loạt xuống bảng bên dưới" để render ngay thành danh sách dạng bảng.', 'lx-landing'),
                        'name'         => '_quick_group',
                        'type'         => 'group',
                        'sub_fields'   => [
                            [
                                'key'           => 'field_lx_fs_quick_products',
                                'label'         => __('Chọn các sản phẩm muốn thêm', 'lx-landing'),
                                'name'          => '_quick_products',
                                'type'          => 'relationship',
                                'post_type'     => ['product'],
                                'return_format' => 'id',
                            ],
                            [
                                'key'   => 'field_lx_fs_quick_discount',
                                'label' => __('% giảm giá (1-99%)', 'lx-landing'),
                                'name'  => '_quick_discount',
                                'type'  => 'number',
                                'min'   => 1,
                                'max'   => 99,
                            ],
                            [
                                'key'   => 'field_lx_fs_quick_qty',
                                'label' => __('Số lượng giảm giá', 'lx-landing'),
                                'name'  => '_quick_qty',
                                'type'  => 'number',
                                'min'   => 1,
                            ],
                            [
                                'key'   => 'field_lx_fs_quick_limit',
                                'label' => __('Số lượng tối đa 1 lần mua', 'lx-landing'),
                                'name'  => '_quick_limit',
                                'type'  => 'number',
                                'min'   => 1,
                            ],
                            [
                                'key'     => 'field_lx_fs_quick_render_btn',
                                'label'   => '',
                                'name'    => '',
                                'type'    => 'message',
                                'message' => '<div class="lx-fs-quick-actions">'
                                    . '<button type="button" class="button button-primary lx-fs-quick-render-btn">'
                                    . '<span class="dashicons dashicons-arrow-down-alt"></span> '
                                    . __('Thêm hàng loạt xuống bảng bên dưới', 'lx-landing')
                                    . '</button>'
                                    . '<span class="lx-fs-quick-msg" aria-live="polite"></span>'
                                    . '</div>',
                            ],
                        ],
                    ],
                    [
                        'key'          => 'field_lx_fs_items',
                        'label'        => __('Danh sách sản phẩm tham gia', 'lx-landing'),
                        'name'         => 'lx_fs_items',
                        'type'         => 'repeater',
                        'layout'       => 'table',
                        'button_label' => __('Thêm sản phẩm', 'lx-landing'),
                        'sub_fields'   => [
                            [
                                'key'           => 'field_lx_fs_product',
                                'label'         => __('Sản phẩm (Bắt buộc)', 'lx-landing'),
                                'name'          => 'product_id',
                                'type'          => 'post_object',
                                'post_type'     => ['product'],
                                'return_format' => 'id',
                                'required'      => 1,
                            ],
                            [
                                'key'      => 'field_lx_fs_discount',
                                'label'    => __('% giảm giá (1-99%)', 'lx-landing'),
                                'name'     => 'discount_percent',
                                'type'     => 'number',
                                'min'      => 1,
                                'max'      => 99,
                                'required' => 1,
                            ],
                            [
                                'key'      => 'field_lx_fs_qty',
                                'label'    => __('Số lượng giảm giá', 'lx-landing'),
                                'name'     => 'total_qty',
                                'type'     => 'number',
                                'min'      => 1,
                                'required' => 1,
                            ],
                            [
                                'key'      => 'field_lx_fs_limit',
                                'label'    => __('Số lượng tối đa 1 lần mua', 'lx-landing'),
                                'name'     => 'limit_per_user',
                                'type'     => 'number',
                                'min'      => 1,
                                'required' => 1,
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]);
    }

    // ── 3. Thông báo Tele (đổi tên từ Send noti Social) ──────────────────
    if (lx_kit_is_module_enabled('woo_telegram')) {
    lx_kit_register_field_group([
        'key'      => 'group_lx_kit_woo_telegram',
        'title'    => __('Thông báo Tele (Telegram Bot)', 'lx-landing'),
        'location' => [[['param' => 'options_page', 'operator' => '==', 'value' => 'lx-kit-woo-telegram']]],
        'fields'   => [
            [
                'key'           => 'field_lx_woo_enable_telegram_new_order',
                'label'         => __('Tự động thông báo đơn hàng (Telegram)', 'lx-landing'),
                'name'          => 'lx_woo_enable_telegram_new_order',
                'type'          => 'true_false',
                'ui'            => 1,
                'default_value' => 0,
                'message'       => __('Gửi tin nhắn Telegram tự động mỗi khi có khách đặt hàng thành công hoặc tạo Lead từ Chatbot/Form.', 'lx-landing'),
            ],
            [
                'key'               => 'field_telegram_tutorial_message',
                'label'             => __('Hướng dẫn tạo Bot & lấy thông tin', 'lx-landing'),
                'name'              => '',
                'type'              => 'message',
                'message'           => '<b>HƯỚNG DẪN TẠO BOT VÀ THÊM VÀO NHÓM TELEGRAM</b><br><br>'
                    . '<b>Bước 1 (Tạo Bot):</b> Mở Telegram, tìm <code>@BotFather</code> &gt; Gõ lệnh <code>/newbot</code> &gt; Đặt Tên bot và Username (kết thúc bằng <code>bot</code>). BotFather sẽ cấp <b>Bot Token</b>.<br><br>'
                    . '<b>Bước 2 (Tạo Nhóm):</b> Tạo Group trên Telegram, thêm nhân viên nhận đơn vào nhóm.<br><br>'
                    . '<b>Bước 3 (Thêm Bot):</b> Bấm <b>Add Members</b> trong nhóm, tìm chính xác username bot vừa tạo rồi thêm vào nhóm.<br><br>'
                    . '<b>Bước 4 (Lấy Chat ID):</b> Thêm bot <code>@MissRose_bot</code> vào nhóm &gt; gõ lệnh <code>/id</code> để lấy dãy ID nhóm (VD: <code>-100123456789</code>).',
                'conditional_logic' => [[['field' => 'field_lx_woo_enable_telegram_new_order', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_telegram_key',
                'label'             => __('Telegram Bot Token', 'lx-landing'),
                'name'              => 'telegram_key',
                'type'              => 'text',
                'instructions'      => __('Nhập Bot Token lấy từ BotFather (VD: 123456789:ABCDefghIJKLmnop...).', 'lx-landing'),
                'conditional_logic' => [[['field' => 'field_lx_woo_enable_telegram_new_order', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_chat_channel_id',
                'label'             => __('Telegram Chat ID', 'lx-landing'),
                'name'              => 'chat_channel_id',
                'type'              => 'text',
                'instructions'      => __('Nhập ID của Group/Channel hoặc User nhận thông báo (VD: -100123456789).', 'lx-landing'),
                'conditional_logic' => [[['field' => 'field_lx_woo_enable_telegram_new_order', 'operator' => '==', 'value' => '1']]],
            ],
        ],
    ]);
    }

    // ── 4. Add-on service ────────────────────────────────────────────────
    if (lx_kit_is_module_enabled('woo_global_services')) {
    $currency_symbol = function_exists('get_woocommerce_currency_symbol')
        ? html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8')
        : '₫';

    lx_kit_register_field_group([
        'key'      => 'group_lx_kit_woo_global_services',
        'title'    => __('Cấu hình Dịch vụ & Add-on dùng chung', 'lx-landing'),
        'location' => [[['param' => 'options_page', 'operator' => '==', 'value' => 'lx-kit-woo-global-services']]],
        'fields'   => [
            [
                'key'           => 'field_lx_woo_enable_global_services',
                'label'         => __('Kích hoạt Dịch vụ dùng chung', 'lx-landing'),
                'name'          => 'lx_woo_enable_global_services',
                'type'          => 'true_false',
                'ui'            => 1,
                'ui_on_text'    => __('Bật', 'lx-landing'),
                'ui_off_text'   => __('Tắt', 'lx-landing'),
                'default_value' => 0,
                'message'       => __('Tự động chèn bảng tùy chọn Add-on vào trang sản phẩm WooCommerce và cộng vào tổng tiền giỏ hàng.', 'lx-landing'),
            ],
            [
                'key'               => 'field_lx_woo_apply_simple_product',
                'label'             => __('Áp dụng Simple Product', 'lx-landing'),
                'name'              => 'lx_woo_apply_simple_product',
                'type'              => 'true_false',
                'ui'                => 1,
                'ui_on_text'        => __('Bật', 'lx-landing'),
                'ui_off_text'       => __('Tắt', 'lx-landing'),
                'default_value'     => 1,
                'conditional_logic' => [[['field' => 'field_lx_woo_enable_global_services', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_woo_apply_variable_product',
                'label'             => __('Áp dụng Variable Product', 'lx-landing'),
                'name'              => 'lx_woo_apply_variable_product',
                'type'              => 'true_false',
                'ui'                => 1,
                'ui_on_text'        => __('Bật', 'lx-landing'),
                'ui_off_text'       => __('Tắt', 'lx-landing'),
                'default_value'     => 0,
                'conditional_logic' => [[['field' => 'field_lx_woo_enable_global_services', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_woo_services_box_title',
                'label'             => __('Tiêu đề khối dịch vụ', 'lx-landing'),
                'name'              => 'lx_woo_services_box_title',
                'type'              => 'text',
                'default_value'     => __('Tùy chọn dịch vụ kèm theo', 'lx-landing'),
                'conditional_logic' => [[['field' => 'field_lx_woo_enable_global_services', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_woo_service_groups',
                'label'             => __('Nhóm tính năng & Dịch vụ Add-on', 'lx-landing'),
                'name'              => 'lx_woo_service_groups',
                'type'              => 'repeater',
                'layout'            => 'row',
                'button_label'      => __('Thêm nhóm dịch vụ', 'lx-landing'),
                'conditional_logic' => [[['field' => 'field_lx_woo_enable_global_services', 'operator' => '==', 'value' => '1']]],
                'sub_fields'        => [
                    [
                        'key'           => 'field_lx_woo_sg_enabled',
                        'label'         => __('Kích hoạt nhóm', 'lx-landing'),
                        'name'          => 'group_enabled',
                        'type'          => 'true_false',
                        'ui'            => 1,
                        'default_value' => 1,
                    ],
                    [
                        'key'   => 'field_lx_woo_sg_code',
                        'label' => __('Mã nhóm (Tự động)', 'lx-landing'),
                        'name'  => 'group_code',
                        'type'  => 'text',
                    ],
                    [
                        'key'      => 'field_lx_woo_sg_title',
                        'label'    => __('Tên nhóm tính năng / dịch vụ', 'lx-landing'),
                        'name'     => 'group_title',
                        'type'     => 'text',
                        'required' => 1,
                    ],
                    [
                        'key'           => 'field_lx_woo_sg_type',
                        'label'         => __('Loại nhóm (Hoặc / Và)', 'lx-landing'),
                        'name'          => 'group_type',
                        'type'          => 'select',
                        'choices'       => [
                            'or'  => __('Hoặc (Chỉ chọn 1 trong tất cả)', 'lx-landing'),
                            'and' => __('Và (Có thể thêm nhiều)', 'lx-landing'),
                        ],
                        'default_value' => 'and',
                    ],
                    [
                        'key'           => 'field_lx_woo_sg_required',
                        'label'         => __('Bắt buộc chọn?', 'lx-landing'),
                        'name'          => 'group_required',
                        'type'          => 'true_false',
                        'ui'            => 1,
                        'default_value' => 0,
                    ],
                    [
                        'key'          => 'field_lx_woo_sg_items',
                        'label'        => __('Danh sách dịch vụ / Add-on', 'lx-landing'),
                        'name'         => 'group_items',
                        'type'         => 'repeater',
                        'layout'       => 'row',
                        'button_label' => __('Thêm dịch vụ / Add-on', 'lx-landing'),
                        'sub_fields'   => [
                            [
                                'key'           => 'field_lx_woo_si_enabled',
                                'label'         => __('Hiển thị', 'lx-landing'),
                                'name'          => 'item_enabled',
                                'type'          => 'true_false',
                                'ui'            => 1,
                                'default_value' => 1,
                            ],
                            [
                                'key'   => 'field_lx_woo_si_code',
                                'label' => __('Mã dịch vụ (Tự động)', 'lx-landing'),
                                'name'  => 'item_code',
                                'type'  => 'text',
                            ],
                            [
                                'key'      => 'field_lx_woo_si_name',
                                'label'    => __('Tên dịch vụ / Add-on', 'lx-landing'),
                                'name'     => 'item_name',
                                'type'     => 'text',
                                'required' => 1,
                            ],
                            [
                                'key'           => 'field_lx_woo_si_price',
                                'label'         => __('Giá cộng thêm', 'lx-landing'),
                                'name'          => 'item_price',
                                'type'          => 'number',
                                'min'           => 0,
                                'step'          => 'any',
                                'default_value' => 0,
                                'required'      => 1,
                                'append'        => $currency_symbol,
                            ],
                            [
                                'key'           => 'field_lx_woo_si_default',
                                'label'         => __('Chọn sẵn mặc định?', 'lx-landing'),
                                'name'          => 'item_default',
                                'type'          => 'true_false',
                                'ui'            => 1,
                                'default_value' => 0,
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]);
    }

    // ── 5. Giỏ hàng AI ───────────────────────────────────────────────────
    if (lx_kit_is_module_enabled('woo_ai_cart')) {
    $ai_cart_meta = get_option('lx_woo_ai_cart_knowledge_meta', []);
    $ai_cart_msg  = (is_array($ai_cart_meta) && !empty($ai_cart_meta['updated_at']))
        ? __('Đã đồng bộ ', 'lx-landing') . (int) ($ai_cart_meta['count'] ?? 0) . __(' sản phẩm lúc ', 'lx-landing') . htmlspecialchars((string) $ai_cart_meta['updated_at'], ENT_QUOTES, 'UTF-8') . '.'
        : __('Bấm nút để nạp ngầm ID, Tên, Giá và Mô tả ngắn của sản phẩm đang bán vào bộ nhớ AI.', 'lx-landing');

    lx_kit_register_field_group([
        'key'      => 'group_lx_kit_woo_ai_cart',
        'title'    => __('Cấu hình Giỏ hàng AI (AI Cart Assistant)', 'lx-landing'),
        'location' => [[['param' => 'options_page', 'operator' => '==', 'value' => 'lx-kit-woo-ai-cart']]],
        'fields'   => [
            [
                'key'           => 'field_lx_woo_ai_cart_enable',
                'label'         => __('Kích hoạt Giỏ hàng AI', 'lx-landing'),
                'name'          => 'lx_woo_ai_cart_enable',
                'type'          => 'true_false',
                'ui'            => 1,
                'ui_on_text'    => __('Bật', 'lx-landing'),
                'ui_off_text'   => __('Tắt', 'lx-landing'),
                'default_value' => 0,
                'message'       => __('Cho phép khách hàng dán mô tả nhu cầu vào hộp chat để AI tự gợi ý sản phẩm WooCommerce và thêm trực tiếp vào giỏ hàng.', 'lx-landing'),
            ],
            [
                'key'               => 'field_lx_woo_ai_cart_title',
                'label'             => __('Tiêu đề hộp chat AI', 'lx-landing'),
                'name'              => 'lx_woo_ai_cart_title',
                'type'              => 'text',
                'default_value'     => __('Giỏ hàng AI', 'lx-landing'),
                'placeholder'       => __('Giỏ hàng AI', 'lx-landing'),
                'conditional_logic' => [[['field' => 'field_lx_woo_ai_cart_enable', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_woo_ai_cart_welcome_msg',
                'label'             => __('Lời chào mở đầu', 'lx-landing'),
                'name'              => 'lx_woo_ai_cart_welcome_msg',
                'type'              => 'textarea',
                'rows'              => 2,
                'default_value'     => __('Xin chào! Hãy mô tả nhu cầu hoặc dán danh sách sản phẩm bạn đang tìm, tôi sẽ gợi ý đúng món phù hợp để bạn thêm vào giỏ ngay.', 'lx-landing'),
                'conditional_logic' => [[['field' => 'field_lx_woo_ai_cart_enable', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_woo_ai_cart_placeholder',
                'label'             => __('Placeholder ô nhập nhu cầu', 'lx-landing'),
                'name'              => 'lx_woo_ai_cart_placeholder',
                'type'              => 'text',
                'default_value'     => __('Dán mong muốn của bạn (VD: Cần tìm 2 món quà tặng sinh nhật dưới 500k...)', 'lx-landing'),
                'conditional_logic' => [[['field' => 'field_lx_woo_ai_cart_enable', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_woo_ai_cart_max_results',
                'label'             => __('Số lượng sản phẩm gợi ý tối đa', 'lx-landing'),
                'name'              => 'lx_woo_ai_cart_max_results',
                'type'              => 'number',
                'min'               => 1,
                'max'               => 8,
                'default_value'     => 3,
                'conditional_logic' => [[['field' => 'field_lx_woo_ai_cart_enable', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_woo_ai_cart_sync_box',
                'label'             => __('Đồng bộ Kiến thức Sản phẩm', 'lx-landing'),
                'name'              => '',
                'type'              => 'message',
                'message'           => '<button type="button" id="lx_woo_ai_cart_sync_btn" class="button button-primary" style="height:36px;font-weight:600;">' . __('Đồng bộ Kiến thức Sản phẩm ngay', 'lx-landing') . '</button>'
                    . '<span class="spinner" style="float:none;margin:0 8px;vertical-align:middle;"></span>'
                    . '<span class="lx-ai-cart-sync-status" style="display:block;margin-top:8px;font-size:13px;color:#475569;">' . $ai_cart_msg . '</span>',
                'conditional_logic' => [[['field' => 'field_lx_woo_ai_cart_enable', 'operator' => '==', 'value' => '1']]],
            ],
        ],
    ]);
    }

    // ── 6. Tính năng WooCommerce Mở rộng (quản lý trực tiếp trong LX Kit Pro) ──
    $woo_pro_fields = [];

    if (lx_kit_is_module_enabled('woo_smart_product')) {
        $woo_pro_fields[] = [
            'key'           => 'field_lx_woo_smart_product_enable',
            'label'         => __('Smart Product — Quản lý Sản phẩm Thông minh', 'lx-landing'),
            'name'          => 'lx_woo_smart_product_enable',
            'type'          => 'true_false',
            'ui'            => 1,
            'ui_on_text'    => __('Bật', 'lx-landing'),
            'ui_off_text'   => __('Tắt', 'lx-landing'),
            'default_value' => 1,
            'instructions'  => __('Kích hoạt giao diện quản lý sản phẩm nâng cao (KPI thống kê, tìm kiếm đa trường, sửa nhanh inline, sửa biến thể trong drawer, Mini POS). Khi tắt sẽ dùng giao diện mặc định của WooCommerce.', 'lx-landing'),
        ];
    }

    if (lx_kit_is_module_enabled('woo_smart_order')) {
        $woo_pro_fields[] = [
            'key'           => 'field_lx_woo_smart_order_enable',
            'label'         => __('Smart Order — Quản lý Đơn hàng Thông minh', 'lx-landing'),
            'name'          => 'lx_woo_smart_order_enable',
            'type'          => 'true_false',
            'ui'            => 1,
            'ui_on_text'    => __('Bật', 'lx-landing'),
            'ui_off_text'   => __('Tắt', 'lx-landing'),
            'default_value' => 1,
            'instructions'  => __('Kích hoạt giao diện quản lý đơn hàng nâng cao (bảng đơn hàng hiện đại, đổi trạng thái 1 chạm, xem chi tiết nhanh, xuất CSV). Khi tắt sẽ dùng giao diện mặc định của WooCommerce.', 'lx-landing'),
        ];
        $woo_pro_fields[] = [
            'key'               => 'field_lx_woo_smart_order_stats_enable',
            'label'             => __('Smart Order: Thống kê & Báo cáo', 'lx-landing'),
            'name'              => 'lx_woo_smart_order_stats_enable',
            'type'              => 'true_false',
            'ui'                => 1,
            'ui_on_text'        => __('Bật', 'lx-landing'),
            'ui_off_text'       => __('Tắt', 'lx-landing'),
            'default_value'     => 1,
            'instructions'      => __('Hiển thị thanh KPI doanh thu, bộ lọc theo khoảng thời gian và biểu đồ phân tích trực quan trên trang Đơn hàng.', 'lx-landing'),
            'conditional_logic' => [[['field' => 'field_lx_woo_smart_order_enable', 'operator' => '==', 'value' => '1']]],
        ];
        $woo_pro_fields[] = [
            'key'               => 'field_lx_woo_smart_order_live_enable',
            'label'             => __('Smart Order: Live Order (Cập nhật đơn mới)', 'lx-landing'),
            'name'              => 'lx_woo_smart_order_live_enable',
            'type'              => 'true_false',
            'ui'                => 1,
            'ui_on_text'        => __('Bật', 'lx-landing'),
            'ui_off_text'       => __('Tắt', 'lx-landing'),
            'default_value'     => 1,
            'instructions'      => __('Tự động kiểm tra và cập nhật đơn hàng mới mỗi 10 giây (không cần F5) kèm chuông thông báo.', 'lx-landing'),
            'conditional_logic' => [[['field' => 'field_lx_woo_smart_order_enable', 'operator' => '==', 'value' => '1']]],
        ];
    }

    if (lx_kit_is_module_enabled('woo_wallet')) {
        $woo_pro_fields[] = [
            'key'           => 'field_lx_woo_enable_wallet',
            'label'         => __('Ví điện tử (My Account Wallet)', 'lx-landing'),
            'name'          => 'lx_woo_enable_wallet',
            'type'          => 'true_false',
            'ui'            => 1,
            'ui_on_text'    => __('Bật', 'lx-landing'),
            'ui_off_text'   => __('Tắt', 'lx-landing'),
            'default_value' => 0,
            'instructions'  => __('Cho phép khách hàng nạp tiền, quản lý số dư và thanh toán bằng Ví điện tử tại Tài khoản & Thanh toán WooCommerce.', 'lx-landing'),
        ];
    }

    if (lx_kit_is_module_enabled('woo_affiliate')) {
        $woo_pro_fields[] = [
            'key'           => 'field_lx_aff_enable',
            'label'         => __('Affiliate — Tiếp thị liên kết', 'lx-landing'),
            'name'          => 'lx_aff_enable',
            'type'          => 'true_false',
            'ui'            => 1,
            'ui_on_text'    => __('Bật', 'lx-landing'),
            'ui_off_text'   => __('Tắt', 'lx-landing'),
            'default_value' => 0,
            'instructions'  => __('Kích hoạt chương trình giới thiệu nhận hoa hồng (Affiliate) tại Tài khoản của tôi.', 'lx-landing'),
        ];
        $woo_pro_fields[] = [
            'key'               => 'field_lx_aff_commission_rate',
            'label'             => __('Affiliate: Tỷ lệ hoa hồng (%)', 'lx-landing'),
            'name'              => 'lx_aff_commission_rate',
            'type'              => 'number',
            'min'               => 0,
            'max'               => 100,
            'default_value'     => 0,
            'instructions'      => __('Nhập phần trăm hoa hồng mặc định cho người giới thiệu khi có đơn hàng/nạp tiền thành công (ví dụ: 10).', 'lx-landing'),
            'conditional_logic' => [[['field' => 'field_lx_aff_enable', 'operator' => '==', 'value' => '1']]],
        ];
    }

    if (lx_kit_is_module_enabled('woo_support_tickets')) {
        $woo_pro_fields[] = [
            'key'           => 'field_lx_woo_enable_tickets',
            'label'         => __('Ticket hỗ trợ khách hàng', 'lx-landing'),
            'name'          => 'lx_woo_enable_tickets',
            'type'          => 'true_false',
            'ui'            => 1,
            'ui_on_text'    => __('Bật', 'lx-landing'),
            'ui_off_text'   => __('Tắt', 'lx-landing'),
            'default_value' => 0,
            'instructions'  => __('Kích hoạt hệ thống Ticket hỗ trợ khách hàng trong Tài khoản của tôi (My Account) và hộp thư Admin.', 'lx-landing'),
        ];
    }

    if (lx_kit_is_module_enabled('woo_vn_enhance')) {
        $woo_pro_fields[] = [
            'key'           => 'field_lx_woo_vn_address_2level_enable',
            'label'         => __('Địa chỉ cấp 2 Việt Nam (Tỉnh/TP - Xã/Phường)', 'lx-landing'),
            'name'          => 'lx_woo_vn_address_2level_enable',
            'type'          => 'true_false',
            'ui'            => 1,
            'ui_on_text'    => __('Bật', 'lx-landing'),
            'ui_off_text'   => __('Tắt', 'lx-landing'),
            'default_value' => 1,
            'instructions'  => __('Tự động chuyển trường địa chỉ WooCommerce (Thanh toán & Sổ địa chỉ Tài khoản) sang dữ liệu hành chính cấp 2 mới của Việt Nam (Tỉnh/Thành phố → Xã/Phường → Địa chỉ cụ thể). Tương thích ngay với Flatsome, Elementor và mọi theme.', 'lx-landing'),
        ];
    }

    if (!empty($woo_pro_fields)) {
        lx_kit_register_options_sub_page([
            'page_title'  => __('Woo Mở rộng', 'lx-landing'),
            'menu_title'  => __('Woo Mở rộng', 'lx-landing'),
            'parent_slug' => 'lx-kit-pro',
            'menu_slug'   => 'lx-kit-woo-extended',
            'capability'  => 'manage_options',
            'position'    => 12,
        ]);

        lx_kit_register_field_group([
            'key'        => 'group_lx_kit_woo_pro_features',
            'title'      => __('Tính năng WooCommerce Mở rộng (Smart & Pro)', 'lx-landing'),
            'menu_order' => 10,
            'location'   => [[['param' => 'options_page', 'operator' => '==', 'value' => 'lx-kit-woo-extended']]],
            'fields'     => $woo_pro_fields,
        ]);

        lx_kit_register_field_group([
            'key'        => 'group_lx_kit_woo_ui_switcher',
            'title'      => __('Giao diện WooCommerce LX Kit', 'lx-landing'),
            'menu_order' => 20,
            'location'   => [[['param' => 'options_page', 'operator' => '==', 'value' => 'lx-kit-woo-extended']]],
            'fields'     => [
                [
                    'key'     => 'field_lx_woo_ui_switcher_panel',
                    'label'   => __('Sử dụng UI Woo LX Kit', 'lx-landing'),
                    'name'    => '',
                    'type'    => 'message',
                    'message' => function_exists('lx_woo_ui_get_admin_panel_html') ? lx_woo_ui_get_admin_panel_html() : '',
                ],
            ],
        ]);
    }
}

// JS xử lý nút Đồng bộ Kiến thức Sản phẩm cho Giỏ hàng AI
add_action('admin_footer', 'lx_kit_woo_ai_cart_admin_js');
function lx_kit_woo_ai_cart_admin_js()
{
    if (!isset($_GET['page']) || $_GET['page'] !== 'lx-kit-woo-ai-cart') {
        return;
    }
    ?>
    <script type="text/javascript">
        jQuery(document).ready(function($) {
            $(document).on('click', '#lx_woo_ai_cart_sync_btn', function(e) {
                e.preventDefault();
                var $btn = $(this);
                var $spinner = $btn.parent().find('.spinner');
                var $status = $btn.parent().find('.lx-ai-cart-sync-status');

                if ($btn.hasClass('disabled')) {
                    return;
                }

                $btn.addClass('disabled').prop('disabled', true);
                $spinner.addClass('is-active');
                $status.css('color', '#64748b').text('<?php echo esc_js(__('Đang quét sản phẩm WooCommerce và tạo kiến thức cho AI...', 'lx-landing')); ?>');

                $.post(ajaxurl, {
                    action: 'lx_woo_ai_cart_sync_knowledge',
                    nonce: '<?php echo wp_create_nonce('lx_woo_ai_cart_sync_nonce'); ?>'
                }, function(response) {
                    $spinner.removeClass('is-active');
                    $btn.removeClass('disabled').prop('disabled', false);

                    if (response && response.success && response.data) {
                        $status.css('color', '#16a34a').text(response.data.message);
                    } else {
                        var errMsg = (response && response.data && response.data.message) ? response.data.message : '<?php echo esc_js(__('Đồng bộ thất bại.', 'lx-landing')); ?>';
                        $status.css('color', '#dc2626').text(errMsg);
                    }
                }).fail(function() {
                    $spinner.removeClass('is-active');
                    $btn.removeClass('disabled').prop('disabled', false);
                    $status.css('color', '#dc2626').text('<?php echo esc_js(__('Không thể kết nối máy chủ.', 'lx-landing')); ?>');
                });
            });
        });
    </script>
    <?php
}

// Tự động flush rewrite rules khi bật/tắt Ví điện tử, Affiliate hoặc Ticket hỗ trợ
foreach (['options_lx_woo_enable_wallet', 'options_lx_aff_enable', 'options_lx_woo_enable_tickets'] as $lx_rw_opt) {
    add_action("add_option_{$lx_rw_opt}", function () {
        update_option('lx_kit_pro_flush_rewrite', 1);
    });
    add_action("update_option_{$lx_rw_opt}", function () {
        update_option('lx_kit_pro_flush_rewrite', 1);
    });
}
