<?php
/**
 * Admin Customization
 *
 * Customizes the WordPress admin area, editor, and dashboards.
 *
 * @package Child_Theme
 */

/**
 * Add auto-translate feature to Contact Form 7 Messages tab
 *
 * Injects a language selector and auto-translate button on the CF7 edit page.
 */
function child_theme_cf7_auto_translate_script() {
    // Kiểm tra công tắc bật/tắt trong LX Kit Pro > Cài đặt chung
    $opt_cf7_tr = get_option('options_lx_enable_cf7_auto_translate', null);
    if ($opt_cf7_tr !== null && $opt_cf7_tr !== '' && empty($opt_cf7_tr)) {
        return;
    }

    // Only load on CF7 edit page
    if ( ! isset( $_GET['page'] ) || $_GET['page'] !== 'wpcf7' || empty( $_GET['post'] ) ) {
        return;
    }
    ?>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // The Messages tab is typically #messages-panel
        var messagesPanel = document.getElementById('messages-panel');
        if (!messagesPanel) return;

        // Find the heading to append the controls to (usually an <h2> or <h3> inside the panel)
        var heading = messagesPanel.querySelector('h2, h3, h4');
        if (!heading) return;

        // Create UI container
        var container = document.createElement('span');
        container.style.marginLeft = '20px';
        container.style.display = 'inline-flex';
        container.style.alignItems = 'center';
        container.style.gap = '10px';
        container.style.fontWeight = 'normal';
        container.style.fontSize = '14px';

        // Create select for languages
        var select = document.createElement('select');
        select.id = 'cf7-auto-translate-lang';
        select.style.minHeight = '30px';
        
        var langs = {
            'en': 'English (Tiếng Anh)',
            'vi': 'Vietnamese (Tiếng Việt)',
            'ko': 'Korean (Tiếng Hàn)',
            'ja': 'Japanese (Tiếng Nhật)',
            'zh-CN': 'Chinese Simplified (Tiếng Trung giản thể)',
            'zh-TW': 'Chinese Traditional (Tiếng Trung phồn thể)',
            'km': 'Khmer (Tiếng Campuchia)',
            'lo': 'Lao (Tiếng Lào)',
            'th': 'Thai (Tiếng Thái)',
            'id': 'Indonesian (Tiếng Indonesia)',
            'ms': 'Malay (Tiếng Mã Lai)',
            'fr': 'French (Tiếng Pháp)',
            'de': 'German (Tiếng Đức)',
            'ru': 'Russian (Tiếng Nga)',
            'es': 'Spanish (Tiếng Tây Ban Nha)',
            'it': 'Italian (Tiếng Ý)',
            'pt': 'Portuguese (Tiếng Bồ Đào Nha)',
            'nl': 'Dutch (Tiếng Hà Lan)',
            'ar': 'Arabic (Tiếng Ả Rập)',
            'hi': 'Hindi (Tiếng Ấn Độ)'
        };
        
        var defaultOption = document.createElement('option');
        defaultOption.value = '';
        defaultOption.textContent = '-- Chọn ngôn ngữ dịch --';
        select.appendChild(defaultOption);

        for (var code in langs) {
            var option = document.createElement('option');
            option.value = code;
            option.textContent = langs[code];
            select.appendChild(option);
        }

        // Create button
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'button button-primary';
        btn.textContent = 'Dịch Auto';
        btn.style.minHeight = '30px';
        btn.style.padding = '0 12px';

        // Status text
        var status = document.createElement('span');
        status.style.color = '#2271b1';
        status.style.fontStyle = 'italic';

        container.appendChild(select);
        container.appendChild(btn);
        container.appendChild(status);

        // Append next to heading
        heading.appendChild(container);

        btn.addEventListener('click', async function(e) {
            e.preventDefault();
            
            var targetLang = select.value;
            if (!targetLang) {
                alert('Vui lòng chọn ngôn ngữ đích để dịch.');
                return;
            }

            var inputs = messagesPanel.querySelectorAll('input[type="text"]');
            if (!inputs.length) return;

            if (!confirm('Hành động này sẽ dịch và ghi đè toàn bộ tin nhắn hiện tại sang ngôn ngữ đã chọn. Bạn có chắc chắn?')) {
                return;
            }

            btn.disabled = true;
            select.disabled = true;
            status.textContent = 'Đang dịch... (0/' + inputs.length + ')';

            var count = 0;

            // Free Google Translate API fetch
            async function translateText(text, targetLang) {
                if (!text || !text.trim()) return text;
                var url = 'https://translate.googleapis.com/translate_a/single?client=gtx&sl=auto&tl=' + targetLang + '&dt=t&q=' + encodeURIComponent(text);
                try {
                    var response = await fetch(url);
                    var result = await response.json();
                    if (result && result[0]) {
                        return result[0].map(item => item[0]).join('');
                    }
                } catch (err) {
                    console.error('Translation error:', err);
                }
                return text; // Return original on failure
            }

            for (var i = 0; i < inputs.length; i++) {
                var input = inputs[i];
                var originalText = input.value;
                if (originalText && originalText.trim() !== '') {
                    var translatedText = await translateText(originalText, targetLang);
                    input.value = translatedText;
                }
                count++;
                status.textContent = 'Đang dịch... (' + count + '/' + inputs.length + ')';
                
                // Small delay to prevent hitting rate limits too fast
                await new Promise(r => setTimeout(r, 100));
            }

            status.textContent = 'Hoàn tất!';
            status.style.color = '#00a32a';
            btn.disabled = false;
            select.disabled = false;
            
            setTimeout(() => {
                status.textContent = '';
                status.style.color = '#2271b1';
            }, 3000);
        });
    });
    </script>
    <?php
}
add_action( 'admin_footer', 'child_theme_cf7_auto_translate_script' );

/**
 * Add QR Code Metabox for Posts and Pages
 */
add_action('add_meta_boxes', function () {
    // QR cho Post
    add_meta_box(
        'post_qr_code',
        'Mã QR Trực Tuyến',
        'child_theme_render_qr_metabox',
        'post',
        'side',
        'high'
    );

    // QR cho Page
    add_meta_box(
        'page_qr_code',
        'Mã QR Trực Tuyến',
        'child_theme_render_qr_metabox',
        'page',
        'side',
        'high'
    );
});

function child_theme_render_qr_metabox($post) {
    $permalink = get_permalink($post->ID);
    if (!$permalink) {
        echo '<p style="color:#d63638;">Vui lòng lưu nháp hoặc xuất bản để tạo mã QR.</p>';
        return;
    }

    // QuickChart QR – FREE – ỔN ĐỊNH
    $qr_url = 'https://quickchart.io/qr?size=300&text=' . urlencode($permalink);

    echo '<div style="text-align:center; padding: 10px 0;">';
    echo '<img src="' . esc_url($qr_url) . '" width="150" height="150" style="max-width: 150px; border-radius: 8px; box-shadow: 0 0 5px rgba(0,0,0,0.1);" loading="lazy" decoding="async" />';
    echo '<p style="margin-top: 10px; font-size: 12px; color: #666; font-style: italic;">Quét mã này để xem trước URL trên điện thoại.</p>';
    echo '</div>';
}

// Cài đặt mặc định cho hình ảnh trong trình soạn thảo nội dung (Content Editor)
function lx_set_default_image_settings_on_login($user_login, $user = null)
{
    if (!$user) {
        $user = get_user_by('login', $user_login);
    }

    if (!$user || !is_a($user, 'WP_User')) {
        return;
    }

    global $wpdb;

    $user_id = $user->ID;
    $prefix = $wpdb->prefix;
    $meta_key = $prefix . 'user-settings';
    
    // Lấy cài đặt hiện tại của người dùng
    $current_settings = get_user_meta($user_id, $meta_key, true);
    
    // Đảm bảo biến luôn là dạng chuỗi
    if (!is_string($current_settings)) {
        $current_settings = '';
    }

    // Xử lý căn giữa hình ảnh (align=center)
    if (strpos($current_settings, 'align=') !== false) {
        $current_settings = preg_replace('/align=[^&]*/', 'align=center', $current_settings);
    } else {
        $current_settings .= (empty($current_settings) ? '' : '&') . 'align=center';
    }

    // Xử lý kích thước ảnh gốc (imgsize=full)
    if (strpos($current_settings, 'imgsize=') !== false) {
        $current_settings = preg_replace('/imgsize=[^&]*/', 'imgsize=full', $current_settings);
    } else {
        $current_settings .= '&imgsize=full';
    }

    // Cập nhật lại vào user meta
    update_user_meta($user_id, $meta_key, $current_settings);
}
add_action('wp_login', 'lx_set_default_image_settings_on_login', 10, 2);

// Ẩn menu các plugin không cần thiết ở thanh bên trái để đỡ rối mắt (Buy Now Button, GetWooPlugins)
function lx_hide_unused_plugin_menus() {
    remove_menu_page('getwooplugins');
    
    // Đối với Buy Now Button, slug của nó là link tuyệt đối (chứa domain động)
    $buy_now_slug = esc_url( add_query_arg(
        array(
            'page' => 'wc-settings',
            'tab'  => 'woo-buy-now-button',
        ),
        admin_url( 'admin.php' )
    ) );
    remove_menu_page( $buy_now_slug );
}
add_action('admin_menu', 'lx_hide_unused_plugin_menus', 999);

/**
 * Add WYSIWYG Editor to Term Descriptions (Category, Post Tag, Product Category, etc.)
 */
// 1. Hook and initialize (Only if Yoast SEO is NOT active to avoid conflicts)
function lx_init_wysiwyg_term_editor() {
    if ( ! defined( 'WPSEO_VERSION' ) ) {
        // Prevent WordPress from stripping HTML tags in term descriptions
        remove_filter('pre_term_description', 'wp_filter_kses');
        remove_filter('term_description', 'wp_kses_data');
        
        $taxonomies = get_taxonomies(array('public' => true));
        if (!empty($taxonomies)) {
            foreach ($taxonomies as $taxonomy) {
                add_action("{$taxonomy}_edit_form_fields", 'lx_render_term_description_wysiwyg', 10, 2);
            }
        }
    }
}
add_action('admin_init', 'lx_init_wysiwyg_term_editor');

/**
 * Render the WP Editor instead of standard textarea
 */
function lx_render_term_description_wysiwyg($term, $taxonomy) {
    ?>
    <tr class="form-field term-description-wrap-custom">
        <th scope="row"><label for="description"><?php _e('Mô tả', 'lx-landing'); ?></label></th>
        <td>
            <?php
            $settings = array(
                'textarea_name' => 'description',
                'textarea_rows' => 12,
                'media_buttons' => true,
                'quicktags'     => true,
            );
            wp_editor(html_entity_decode($term->description, ENT_QUOTES, 'UTF-8'), 'cat_description', $settings);
            ?>
            <span class="description"><?php _e('Mô tả cho phân loại này. Có hỗ trợ soạn thảo nâng cao và chèn đa phương tiện.', 'lx-landing'); ?></span>
            <script>
                jQuery(document).ready(function($) {
                    // Remove the default description textarea row
                    $('.term-description-wrap').remove();
                });
            </script>
        </td>
    </tr>
    <?php
}

/**
 * Đẩy metabox của các plugin SEO (Yoast SEO, Rank Math) xuống cuối trang
 * để ưu tiên các ô nhập ACF hiển thị ngay sát sau ô tiêu đề.
 */
add_filter('wpseo_metabox_prio', function() {
    return 'low';
});

add_filter('rank_math/metabox/priority', function() {
    return 'low';
});

/**
 * Xác định slug trang Đơn hàng mặc định của WooCommerce (HPOS hoặc Legacy CPT).
 */
function lx_get_default_orders_menu_slug() {
    if (class_exists('Automattic\WooCommerce\Utilities\OrderUtil') && method_exists('Automattic\WooCommerce\Utilities\OrderUtil', 'custom_orders_table_usage_is_enabled')) {
        if (\Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            return 'admin.php?page=wc-orders';
        }
    }
    return 'edit.php?post_type=shop_order';
}

/**
 * Đếm số lượng tin nhắn CF7 chưa xem trong bảng CFDB7 ({prefix}db7_forms).
 */
function lx_get_cfdb7_unread_count() {
    if (!class_exists('CFDB7_Wp_Main_Page')) {
        return 0;
    }

    global $wpdb;
    $cfdb       = apply_filters('cfdb7_database', $wpdb);
    $table_name = $cfdb->prefix . 'db7_forms';

    $table_exists = $cfdb->get_var($cfdb->prepare('SHOW TABLES LIKE %s', $table_name));
    if ($table_exists !== $table_name) {
        return 0;
    }

    $read_pattern = '%s:12:"cfdb7_status";s:4:"read";%';
    if ($cfdb === $wpdb) {
        $sql = $wpdb->prepare(
            "SELECT COUNT(*) FROM {$table_name} f
            INNER JOIN {$wpdb->posts} p ON p.ID = f.form_post_id
            WHERE p.post_type = %s
            AND p.post_status = %s
            AND f.form_value NOT LIKE %s",
            'wpcf7_contact_form',
            'publish',
            $read_pattern
        );
    } else {
        $sql = $cfdb->prepare(
            "SELECT COUNT(*) FROM {$table_name} WHERE form_value NOT LIKE %s",
            $read_pattern
        );
    }

    return max(0, intval($cfdb->get_var($sql)));
}

/**
 * Danh sách các Custom Post Type mở rộng được gom vào menu "Mở rộng".
 */
function lx_get_extension_post_types() {
    return array(
        'lx_form',
        'lx_service',
        'lx_project',
        'lx_event',
        'lx_career',
        'lx_pricing',
        'lx_testimonial',
        'lx_faq',
        'lx_partner',
        'lx_team',
        'lx_branch',
    );
}

/**
 * Xác định Custom Post Type mở rộng đang xem/sửa hiện tại (nếu có).
 */
function lx_get_current_extension_post_type() {
    global $pagenow, $typenow, $post, $taxnow;

    $ext_cpts = lx_get_extension_post_types();

    if (!empty($typenow) && in_array($typenow, $ext_cpts, true)) {
        return $typenow;
    }
    if (isset($_GET['post_type']) && in_array($_GET['post_type'], $ext_cpts, true)) {
        return sanitize_key($_GET['post_type']);
    }
    if ($pagenow === 'post.php' && is_object($post) && isset($post->post_type) && in_array($post->post_type, $ext_cpts, true)) {
        return $post->post_type;
    }
    if (!empty($taxnow)) {
        $tax_obj = get_taxonomy($taxnow);
        if ($tax_obj && !empty($tax_obj->object_type)) {
            foreach ((array) $tax_obj->object_type as $obj_pt) {
                if (in_array($obj_pt, $ext_cpts, true)) {
                    return $obj_pt;
                }
            }
        }
    }

    return '';
}

/**
 * Danh sách trạng thái đơn hàng được tính vào thông báo chưa xem trên menu Đơn hàng.
 */
function lx_get_orders_unread_statuses() {
    return array('wc-pending', 'wc-on-hold', 'wc-processing');
}

/**
 * Kiểm tra 1 đơn hàng có đang ở trạng thái chưa xem bởi admin hay không.
 */
function lx_is_order_unseen($order) {
    if (is_numeric($order) && function_exists('wc_get_order')) {
        $order = wc_get_order(absint($order));
    }
    if (!$order || !($order instanceof WC_Order)) {
        return false;
    }
    $status_slug = 'wc-' . $order->get_status();
    if (!in_array($status_slug, lx_get_orders_unread_statuses(), true)) {
        return false;
    }
    return $order->get_meta('_lx_admin_seen') !== 'yes';
}

/**
 * Đánh dấu 1 đơn hàng đã được admin xem/tương tác.
 */
function lx_mark_order_as_seen($order_id) {
    $order_id = absint($order_id);
    if (!$order_id || !function_exists('wc_get_order')) {
        return false;
    }
    $order = wc_get_order($order_id);
    if (!$order || !($order instanceof WC_Order)) {
        return false;
    }
    if ($order->get_meta('_lx_admin_seen') !== 'yes') {
        $order->update_meta_data('_lx_admin_seen', 'yes');
        $order->save_meta_data();
    }
    return true;
}

/**
 * Đánh dấu tất cả đơn hàng đang chờ xử lý là đã xem.
 */
function lx_mark_all_orders_as_seen() {
    if (!class_exists('WooCommerce') || !function_exists('wc_get_order')) {
        return 0;
    }

    global $wpdb;
    $statuses      = lx_get_orders_unread_statuses();
    $placeholders  = implode(',', array_fill(0, count($statuses), '%s'));
    $use_hpos      = class_exists('Automattic\WooCommerce\Utilities\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

    if ($use_hpos) {
        $orders_table = $wpdb->prefix . 'wc_orders';
        $meta_table   = $wpdb->prefix . 'wc_orders_meta';
        $sql = $wpdb->prepare(
            "SELECT DISTINCT o.id
            FROM {$orders_table} o
            LEFT JOIN {$meta_table} m ON m.order_id = o.id AND m.meta_key = %s
            WHERE o.type = 'shop_order'
            AND o.status IN ({$placeholders})
            AND COALESCE(m.meta_value, '') <> 'yes'",
            array_merge(array('_lx_admin_seen'), $statuses)
        );
    } else {
        $sql = $wpdb->prepare(
            "SELECT DISTINCT p.ID
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
            WHERE p.post_type = 'shop_order'
            AND p.post_status IN ({$placeholders})
            AND COALESCE(pm.meta_value, '') <> 'yes'",
            array_merge(array('_lx_admin_seen'), $statuses)
        );
    }

    $ids   = $wpdb->get_col($sql);
    $count = 0;
    if (!empty($ids)) {
        foreach ($ids as $oid) {
            if (lx_mark_order_as_seen($oid)) {
                $count++;
            }
        }
    }
    return $count;
}

/**
 * Đếm số lượng đơn hàng cần xử lý (pending + on-hold + processing) chưa được admin xem/tương tác.
 */
function lx_get_orders_unread_count() {
    if (!class_exists('WooCommerce')) {
        return 0;
    }

    global $wpdb;
    $statuses     = lx_get_orders_unread_statuses();
    $placeholders = implode(',', array_fill(0, count($statuses), '%s'));
    $use_hpos     = class_exists('Automattic\WooCommerce\Utilities\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

    if ($use_hpos) {
        $orders_table = $wpdb->prefix . 'wc_orders';
        $meta_table   = $wpdb->prefix . 'wc_orders_meta';
        $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $orders_table));
        if ($table_exists !== $orders_table) {
            return 0;
        }
        $sql = $wpdb->prepare(
            "SELECT COUNT(DISTINCT o.id)
            FROM {$orders_table} o
            LEFT JOIN {$meta_table} m ON m.order_id = o.id AND m.meta_key = %s
            WHERE o.type = 'shop_order'
            AND o.status IN ({$placeholders})
            AND COALESCE(m.meta_value, '') <> 'yes'",
            array_merge(array('_lx_admin_seen'), $statuses)
        );
    } else {
        $sql = $wpdb->prepare(
            "SELECT COUNT(DISTINCT p.ID)
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
            WHERE p.post_type = 'shop_order'
            AND p.post_status IN ({$placeholders})
            AND COALESCE(pm.meta_value, '') <> 'yes'",
            array_merge(array('_lx_admin_seen'), $statuses)
        );
    }

    return max(0, intval($wpdb->get_var($sql)));
}

/**
 * Kiểm tra tính năng Menu Admin Nổi Bật của LX Kit Pro có đang bật hay không.
 *
 * @return bool
 */
function lx_kit_is_highlighted_menu_enabled() {
    $val = get_option('options_lx_enable_highlighted_admin_menu', null);
    if ($val === null || $val === '') {
        return true;
    }
    return ($val === '1' || $val === 1 || $val === true);
}

/**
 * Kiểm tra tính năng gom nhóm menu "Mở rộng" có đang bật hay không.
 *
 * @return bool
 */
function lx_kit_is_extensions_group_enabled() {
    if (!lx_kit_is_highlighted_menu_enabled()) {
        return false;
    }
    $val = get_option('options_lx_enable_extensions_group_menu', null);
    if ($val === null || $val === '') {
        return true;
    }
    return ($val === '1' || $val === 1 || $val === true);
}

/**
 * Thêm menu "Đơn hàng" ngay dưới "Sản phẩm", "Menu Settings", tinh chỉnh menu "Inbox" (CFDB7),
 * gom nhóm CPT mở rộng vào menu "Mở rộng" và gắn class nổi bật cho nhóm menu cốt lõi (quản lý bởi LX Kit Pro).
 */
function lx_register_highlighted_core_menus() {
    global $menu, $submenu;

    if (!is_array($menu) || !lx_kit_is_highlighted_menu_enabled()) {
        return;
    }

    if (class_exists('WooCommerce') && current_user_can('edit_shop_orders')) {
        $orders_slug = lx_get_default_orders_menu_slug();

        // Đếm số đơn cần xử lý chưa xem (pending + on-hold + processing chưa có _lx_admin_seen)
        $order_count = lx_get_orders_unread_count();

        $badge_html = '';
        if ($order_count > 0) {
            $badge_html = ' <span class="awaiting-mod lx-orders-menu-badge count-' . $order_count . '"><span class="pending-count">' . $order_count . '</span></span>';
        }

        $exists = false;
        foreach ($menu as $item) {
            if (isset($item[2]) && $item[2] === $orders_slug) {
                $exists = true;
                break;
            }
        }

        if (!$exists) {
            add_menu_page(
                __('Đơn hàng', 'lx-landing'),
                __('Đơn hàng', 'lx-landing') . $badge_html,
                'edit_shop_orders',
                $orders_slug,
                '',
                'dashicons-clipboard',
                56
            );
        }

        // Đồng bộ badge menu con WooCommerce > Đơn hàng theo số đơn chưa xem
        if (isset($submenu['woocommerce']) && is_array($submenu['woocommerce'])) {
            foreach ($submenu['woocommerce'] as $sk => $sub_item) {
                if (isset($sub_item[2]) && in_array($sub_item[2], array('wc-orders', 'edit.php?post_type=shop_order'), true)) {
                    $sub_title = __('Đơn hàng', 'lx-landing');
                    if ($order_count > 0) {
                        $sub_title .= ' <span class="awaiting-mod update-plugins lx-orders-submenu-badge count-' . $order_count . '"><span class="processing-count">' . $order_count . '</span></span>';
                    }
                    $submenu['woocommerce'][$sk][0] = $sub_title;
                    break;
                }
            }
        }
    }

    if (class_exists('WooCommerce') && post_type_exists('shop_coupon') && current_user_can('edit_shop_coupons')) {
        $coupons_slug = 'edit.php?post_type=shop_coupon';
        $coupons_exists = false;
        foreach ($menu as $item) {
            if (isset($item[2]) && $item[2] === $coupons_slug) {
                $coupons_exists = true;
                break;
            }
        }

        if (!$coupons_exists) {
            add_menu_page(
                __('Mã giảm giá', 'lx-landing'),
                __('Mã giảm giá', 'lx-landing'),
                'edit_shop_coupons',
                $coupons_slug,
                '',
                'dashicons-tickets-alt',
                57
            );
        }
    }

    // Tinh chỉnh menu Inbox (CFDB7) hiển thị danh sách thông tin thu về từ Contact Form 7 + badge chưa xem
    $cfdb7_cap = current_user_can('cfdb7_access') ? 'cfdb7_access' : 'manage_options';
    $can_view_inbox = class_exists('CFDB7_Wp_Main_Page') && current_user_can($cfdb7_cap);
    $inbox_badge_html = '';
    if ($can_view_inbox) {
        $unread_inbox_count = lx_get_cfdb7_unread_count();
        if ($unread_inbox_count > 0) {
            $inbox_badge_html = ' <span class="awaiting-mod lx-inbox-menu-badge"><span class="pending-count">' . $unread_inbox_count . '</span></span>';
        }
        // Gỡ bỏ các submenu thừa (Addons, Settings) để click Inbox mở thẳng danh sách dữ liệu form
        if (isset($submenu['cfdb7-list.php'])) {
            unset($submenu['cfdb7-list.php']);
        }
    }

    // Gom nhóm các Custom Post Type mở rộng vào một menu nổi bật duy nhất "Mở rộng"
    $ext_slug         = 'lx-extensions-menu';
    $ext_cpts         = lx_get_extension_post_types();
    $ext_submenus     = array();
    $ext_target_slugs = array();
    $ext_parent_cap   = 'edit_posts';

    if (lx_kit_is_extensions_group_enabled()) {
        foreach ($ext_cpts as $cpt) {
        if (!post_type_exists($cpt)) {
            continue;
        }
        $pto = get_post_type_object($cpt);
        if (!$pto || empty($pto->show_ui) || !current_user_can($pto->cap->edit_posts)) {
            continue;
        }
        if (empty($ext_submenus)) {
            $ext_parent_cap = $pto->cap->edit_posts;
        }
        $cpt_menu_slug = 'edit.php?post_type=' . $cpt;
        $cpt_label     = !empty($pto->labels->menu_name) ? $pto->labels->menu_name : $pto->label;
        $ext_submenus[] = array(
            $cpt_label,
            $pto->cap->edit_posts,
            $cpt_menu_slug,
        );
        $ext_target_slugs[$cpt_menu_slug] = true;
    }

    // Thêm mục "Tài khoản" (users.php / profile.php) vào nhóm "Mở rộng"
    foreach ($menu as $item) {
        if (isset($item[2]) && in_array($item[2], array('users.php', 'profile.php'), true)) {
            $user_cap = !empty($item[1]) ? $item[1] : 'read';
            if (current_user_can($user_cap)) {
                if (empty($ext_submenus)) {
                    $ext_parent_cap = $user_cap;
                }
                $ext_submenus[] = array(
                    !empty($item[0]) ? $item[0] : __('Tài khoản', 'lx-landing'),
                    $user_cap,
                    $item[2],
                );
                $ext_target_slugs[$item[2]] = true;
            }
            break;
        }
    }

    // Thêm mục "Menu Settings" (nav-menus.php) vào nhóm "Mở rộng"
    if (current_user_can('edit_theme_options')) {
        if (empty($ext_submenus)) {
            $ext_parent_cap = 'edit_theme_options';
        }
        $ext_submenus[] = array(
            __('Menu Settings', 'lx-landing'),
            'edit_theme_options',
            'nav-menus.php',
        );
        $ext_target_slugs['nav-menus.php'] = true;
    }

    // Thêm lối tắt "Tổng quan" (options-general.php) vào nhóm "Mở rộng" (không xóa menu Cài đặt gốc và các menu con)
    if (current_user_can('manage_options')) {
        if (empty($ext_submenus)) {
            $ext_parent_cap = 'manage_options';
        }
        $ext_submenus[] = array(
            __('Tổng quan', 'lx-landing'),
            'manage_options',
            'options-general.php',
        );
    }

    if (!empty($ext_submenus)) {
        foreach ($menu as $k => $item) {
            if (isset($item[2]) && isset($ext_target_slugs[$item[2]])) {
                unset($menu[$k]);
                if (isset($submenu[$item[2]])) {
                    unset($submenu[$item[2]]);
                }
            }
        }

        $ext_exists = false;
        foreach ($menu as $item) {
            if (isset($item[2]) && $item[2] === $ext_slug) {
                $ext_exists = true;
                break;
            }
        }

        if (!$ext_exists) {
            add_menu_page(
                __('Mở rộng', 'lx-landing'),
                __('Mở rộng', 'lx-landing'),
                $ext_parent_cap,
                $ext_slug,
                '',
                'dashicons-screenoptions',
                null
            );
        }

        $submenu[$ext_slug] = $ext_submenus;
    }
    } // end lx_kit_is_extensions_group_enabled()

    $orders_slug = class_exists('WooCommerce') ? lx_get_default_orders_menu_slug() : '';
    $core_class_map = array(
        'index.php'                 => 'lx-menu-core-dashboard',
        'edit.php'                  => 'lx-menu-core-post',
        'edit.php?post_type=page'   => 'lx-menu-core-page',
        'upload.php'                => 'lx-menu-core-media',
        'edit.php?post_type=product'=> 'lx-menu-core-product',
        'theme-settings-general'    => 'lx-menu-core-theme-settings',
        'theme-settings'            => 'lx-menu-core-theme-settings',
        'lx-kit-pro'                => 'lx-menu-core-kit-pro',
        'lx-woo-settings-general'   => 'lx-menu-core-woo-settings',
        'lx-woo-settings'           => 'lx-menu-core-woo-settings',
        'googlesitekit-dashboard'   => 'lx-menu-core-sitekit',
        'googlesitekit-splash'      => 'lx-menu-core-sitekit',
    );
    if ($orders_slug !== '') {
        $core_class_map[$orders_slug] = 'lx-menu-core-orders';
    }
    if (class_exists('WooCommerce') && current_user_can('manage_woocommerce')) {
        $core_class_map['lx-support-tickets'] = 'lx-menu-core-tickets';
    }
    if (class_exists('WooCommerce') && post_type_exists('shop_coupon')) {
        $core_class_map['edit.php?post_type=shop_coupon'] = 'lx-menu-core-coupons';
    }
    if ($can_view_inbox) {
        $core_class_map['cfdb7-list.php'] = 'lx-menu-core-inbox';
    }
    if (!empty($ext_submenus)) {
        $core_class_map[$ext_slug] = 'lx-menu-core-extensions';
    }

    foreach ($menu as $k => $item) {
        $slug = isset($item[2]) ? $item[2] : '';
        if (isset($core_class_map[$slug])) {
            $menu[$k][4] = (isset($menu[$k][4]) ? $menu[$k][4] : '') . ' lx-menu-core-highlight ' . $core_class_map[$slug];
            if ($orders_slug !== '' && $slug === $orders_slug) {
                $menu[$k][5] = 'lx-menu-orders';
            } elseif ($slug === 'lx-support-tickets') {
                $menu[$k][5] = 'lx-menu-tickets';
            } elseif ($slug === 'edit.php?post_type=shop_coupon') {
                $menu[$k][5] = 'lx-menu-coupons';
            } elseif ($slug === 'cfdb7-list.php') {
                $menu[$k][0] = __('Inbox', 'lx-landing') . $inbox_badge_html;
                $menu[$k][3] = __('Inbox', 'lx-landing');
                $menu[$k][6] = 'dashicons-email-alt';
            }
        }
    }
}
add_action('admin_menu', 'lx_register_highlighted_core_menus', 1000);

/**
 * Gom 9 menu quản trị cốt lõi (Bài viết, Trang, Thư viện, Sản phẩm, Đơn hàng, Tài khoản,
 * Theme Settings, LX Woo Settings, Menu Settings) lên trên cùng ngay dưới Trang quản trị.
 */
add_filter('custom_menu_order', '__return_true', 9999);
function lx_group_core_menus_at_top($menu_order) {
    if (!is_array($menu_order)) {
        return $menu_order;
    }

    // Nếu tắt Menu Nổi Bật: vẫn luôn giữ LX Kit Pro ở trên cùng ngay dưới Trang quản trị (index.php)
    if (!lx_kit_is_highlighted_menu_enabled()) {
        if (in_array('lx-kit-pro', $menu_order, true)) {
            $menu_order = array_values(array_diff($menu_order, array('lx-kit-pro')));
            $dash_idx   = array_search('index.php', $menu_order, true);
            if ($dash_idx !== false) {
                array_splice($menu_order, $dash_idx + 1, 0, array('lx-kit-pro'));
            } else {
                array_unshift($menu_order, 'lx-kit-pro');
            }
        }
        return $menu_order;
    }

    $candidates = array(
        'lx-kit-pro',
        'edit.php',
        'edit.php?post_type=page',
        'upload.php',
    );

    if (class_exists('WooCommerce')) {
        $candidates[] = 'edit.php?post_type=product';
        if (current_user_can('edit_shop_orders')) {
            $candidates[] = lx_get_default_orders_menu_slug();
        }
        if (current_user_can('manage_woocommerce')) {
            $candidates[] = 'lx-support-tickets';
        }
        if (post_type_exists('shop_coupon') && current_user_can('edit_shop_coupons')) {
            $candidates[] = 'edit.php?post_type=shop_coupon';
        }
    }

    $candidates[] = 'cfdb7-list.php';
    $candidates[] = 'googlesitekit-dashboard';
    $candidates[] = 'googlesitekit-splash';
    $candidates[] = 'theme-settings-general';
    $candidates[] = 'theme-settings';
    $candidates[] = 'lx-woo-settings-general';
    $candidates[] = 'lx-woo-settings';
    $candidates[] = 'lx-extensions-menu';

    // Chỉ giữ các mục thực sự đang tồn tại trong menu hiện tại (theo thứ tự ưu tiên trên)
    $core_items = array();
    foreach ($candidates as $slug) {
        if (in_array($slug, $menu_order, true) && !in_array($slug, $core_items, true)) {
            $core_items[] = $slug;
        }
    }

    $menu_order = array_values(array_diff($menu_order, $core_items));

    // Đặt lx-kit-pro ngay dưới Trang quản trị (index.php) và các mục cốt lõi ngay sau đó
    $anchor_idx = array_search('index.php', $menu_order, true);

    if ($anchor_idx !== false) {
        array_splice($menu_order, $anchor_idx + 1, 0, $core_items);
    } else {
        $menu_order = array_merge($core_items, $menu_order);
    }

    return $menu_order;
}
add_filter('menu_order', 'lx_group_core_menus_at_top', 9999);

/**
 * Giữ trạng thái active trên menu top-level "Mã giảm giá" khi thêm/sửa/xem danh sách coupon.
 */
function lx_coupons_highlight_parent_menu($parent_file) {
    global $pagenow, $typenow, $post;

    if (!class_exists('WooCommerce') || !post_type_exists('shop_coupon')) {
        return $parent_file;
    }

    $is_coupon_screen = ($typenow === 'shop_coupon')
        || (isset($_GET['post_type']) && $_GET['post_type'] === 'shop_coupon')
        || ($pagenow === 'post.php' && is_object($post) && isset($post->post_type) && $post->post_type === 'shop_coupon');

    if ($is_coupon_screen) {
        return 'edit.php?post_type=shop_coupon';
    }

    return $parent_file;
}
add_filter('parent_file', 'lx_coupons_highlight_parent_menu', 999);

/**
 * Giữ trạng thái mở & active trên menu "Mở rộng" khi đang thao tác với các CPT bên trong.
 */
function lx_extensions_highlight_parent_menu($parent_file) {
    global $pagenow;

    if (lx_get_current_extension_post_type() !== '') {
        return 'lx-extensions-menu';
    }

    if (in_array($pagenow, array('users.php', 'user-new.php', 'user-edit.php', 'profile.php', 'nav-menus.php'), true)) {
        return 'lx-extensions-menu';
    }

    return $parent_file;
}
add_filter('parent_file', 'lx_extensions_highlight_parent_menu', 999);

/**
 * Highlight đúng mục con bên trong menu "Mở rộng".
 */
function lx_extensions_highlight_submenu($submenu_file, $parent_file) {
    global $pagenow;

    if ($parent_file !== 'lx-extensions-menu') {
        return $submenu_file;
    }

    $current_pt = lx_get_current_extension_post_type();
    if ($current_pt !== '') {
        return 'edit.php?post_type=' . $current_pt;
    }

    if ($pagenow === 'nav-menus.php') {
        return 'nav-menus.php';
    }

    if (in_array($pagenow, array('users.php', 'user-new.php', 'user-edit.php', 'profile.php'), true)) {
        return current_user_can('list_users') ? 'users.php' : 'profile.php';
    }

    return $submenu_file;
}
add_filter('submenu_file', 'lx_extensions_highlight_submenu', 999, 2);

/**
 * CSS làm nổi bật các menu quản trị chính (Trang quản trị và nhóm 9 menu cốt lõi).
 */
function lx_highlight_core_admin_menus_css() {
    if (!lx_kit_is_highlighted_menu_enabled()) {
        return;
    }
    ?>
    <style id="lx-core-admin-menu-highlight">
        #adminmenu li.lx-menu-core-highlight {
            margin: 4px 8px !important;
            border-radius: 8px !important;
            border-left: 4px solid transparent !important;
            transition: box-shadow 0.15s ease, background 0.15s ease;
        }
        #adminmenu li.lx-menu-core-highlight > a.menu-top {
            display: flex !important;
            align-items: center !important;
            gap: 6px;
            border-radius: 6px !important;
            padding: 7px 8px !important;
            min-height: 36px;
            background: transparent !important;
            box-shadow: none !important;
            box-sizing: border-box;
            overflow: hidden;
        }
        ul#adminmenu li.lx-menu-core-highlight > a.wp-has-current-submenu::after,
        ul#adminmenu li.lx-menu-core-highlight > a.current::after {
            display: none !important;
        }
        #adminmenu li.lx-menu-core-highlight .wp-menu-image {
            float: none !important;
            width: 20px !important;
            height: 20px !important;
            margin: 0 !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        #adminmenu li.lx-menu-core-highlight .wp-menu-image::before {
            padding: 0 !important;
            width: 18px !important;
            height: 18px !important;
            font-size: 17px !important;
            line-height: 18px !important;
        }
        #adminmenu li.lx-menu-core-highlight .wp-menu-name {
            flex: 1 1 auto !important;
            min-width: 0;
            padding: 0 !important;
            margin: 0 !important;
            font-weight: 600 !important;
            font-size: 12px !important;
            line-height: 1.35 !important;
            letter-spacing: 0.01em;
            color: #ffffff !important;
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 6px;
            white-space: nowrap !important;
            text-align: left !important;
        }
        #adminmenu li.lx-menu-core-highlight:hover {
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.28);
        }

        /* Khớp chiều rộng submenu xổ dọc vào đúng trong khung card (không thòi 160px ra ngoài) */
        @media screen and (min-width: 961px) {
            body:not(.folded) #adminmenu li.lx-menu-core-highlight.wp-has-current-submenu .wp-submenu,
            body:not(.folded) #adminmenu li.lx-menu-core-highlight.wp-menu-open .wp-submenu {
                width: 100% !important;
                min-width: 0 !important;
                max-width: 100% !important;
                left: 0 !important;
                margin: 0 !important;
                padding: 6px 0 !important;
                box-sizing: border-box !important;
                border-radius: 0 0 6px 6px !important;
                background-color: rgba(15, 23, 42, 0.92) !important;
            }
            body:not(.folded) #adminmenu li.lx-menu-core-highlight.wp-has-current-submenu .wp-submenu a,
            body:not(.folded) #adminmenu li.lx-menu-core-highlight.wp-menu-open .wp-submenu a {
                padding: 5px 10px !important;
            }
            body:not(.folded) #adminmenu li.lx-menu-core-highlight.wp-not-current-submenu:not(.lx-ext-open) .wp-submenu {
                left: 100% !important;
            }
        }
        @media screen and (max-width: 782px) {
            #adminmenu li.lx-menu-core-highlight.wp-menu-open .wp-submenu {
                width: 100% !important;
                min-width: 0 !important;
                left: 0 !important;
                margin: 0 !important;
                box-sizing: border-box !important;
                border-radius: 0 0 6px 6px !important;
            }
        }

        /* 0. Trang quản trị (Dashboard) - Slate ánh kim & viền Vàng Gold nổi bật */
        #adminmenu li.lx-menu-core-dashboard {
            background: linear-gradient(90deg, rgba(51, 65, 85, 0.88) 0%, rgba(30, 41, 59, 0.55) 100%) !important;
            border-left-color: #facc15 !important;
            box-shadow: inset 0 0 0 1px rgba(250, 204, 21, 0.34);
        }
        #adminmenu li.lx-menu-core-dashboard .wp-menu-image::before {
            color: #fde047 !important;
        }
        #adminmenu li.lx-menu-core-dashboard:hover,
        #adminmenu li.lx-menu-core-dashboard.wp-has-current-submenu,
        #adminmenu li.lx-menu-core-dashboard.current {
            background: linear-gradient(90deg, #334155 0%, #1e293b 100%) !important;
            border-left-color: #ffffff !important;
        }

        /* 1. Bài viết (Post) - Xanh dương nổi bật */
        #adminmenu li.lx-menu-core-post {
            background: linear-gradient(90deg, rgba(37, 99, 235, 0.42) 0%, rgba(30, 64, 175, 0.22) 100%) !important;
            border-left-color: #38bdf8 !important;
            box-shadow: inset 0 0 0 1px rgba(56, 189, 248, 0.30);
        }
        #adminmenu li.lx-menu-core-post .wp-menu-image::before {
            color: #7dd3fc !important;
        }
        #adminmenu li.lx-menu-core-post:hover,
        #adminmenu li.lx-menu-core-post.wp-has-current-submenu,
        #adminmenu li.lx-menu-core-post.current {
            background: linear-gradient(90deg, #0284c7 0%, #1d4ed8 100%) !important;
            border-left-color: #ffffff !important;
        }

        /* 2. Trang (Page) - Xanh chàm (Indigo) */
        #adminmenu li.lx-menu-core-page {
            background: linear-gradient(90deg, rgba(99, 102, 241, 0.42) 0%, rgba(79, 70, 229, 0.22) 100%) !important;
            border-left-color: #818cf8 !important;
            box-shadow: inset 0 0 0 1px rgba(129, 140, 248, 0.30);
        }
        #adminmenu li.lx-menu-core-page .wp-menu-image::before {
            color: #a5b4fc !important;
        }
        #adminmenu li.lx-menu-core-page:hover,
        #adminmenu li.lx-menu-core-page.wp-has-current-submenu,
        #adminmenu li.lx-menu-core-page.current {
            background: linear-gradient(90deg, #4f46e5 0%, #4338ca 100%) !important;
            border-left-color: #ffffff !important;
        }

        /* 3. Sản phẩm (Product) - Vàng cam nổi bật */
        #adminmenu li.lx-menu-core-product {
            background: linear-gradient(90deg, rgba(217, 119, 6, 0.44) 0%, rgba(180, 83, 9, 0.22) 100%) !important;
            border-left-color: #fbbf24 !important;
            box-shadow: inset 0 0 0 1px rgba(251, 191, 36, 0.32);
        }
        #adminmenu li.lx-menu-core-product .wp-menu-image::before {
            color: #fcd34d !important;
        }
        #adminmenu li.lx-menu-core-product:hover,
        #adminmenu li.lx-menu-core-product.wp-has-current-submenu,
        #adminmenu li.lx-menu-core-product.current {
            background: linear-gradient(90deg, #d97706 0%, #b45309 100%) !important;
            border-left-color: #ffffff !important;
        }

        /* 4. Đơn hàng (Orders) - Xanh ngọc nổi bật */
        #adminmenu li.lx-menu-core-orders {
            background: linear-gradient(90deg, rgba(5, 150, 105, 0.48) 0%, rgba(4, 120, 87, 0.24) 100%) !important;
            border-left-color: #34d399 !important;
            box-shadow: inset 0 0 0 1px rgba(52, 211, 153, 0.35);
        }
        #adminmenu li.lx-menu-core-orders .wp-menu-image::before {
            color: #6ee7b7 !important;
        }
        #adminmenu li.lx-menu-core-orders:hover,
        body.woocommerce_page_wc-orders #adminmenu li.lx-menu-core-orders,
        body.post-type-shop_order #adminmenu li.lx-menu-core-orders,
        #adminmenu li.lx-menu-core-orders.current {
            background: linear-gradient(90deg, #059669 0%, #047857 100%) !important;
            border-left-color: #ffffff !important;
        }
        #adminmenu li.lx-menu-core-orders .lx-orders-menu-badge {
            background-color: #ef4444 !important;
            color: #ffffff !important;
            font-weight: 700 !important;
            margin: 0 !important;
            flex-shrink: 0;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.3);
        }

        /* 4a. Hỗ trợ Ticket (Tickets) - Xanh dương lam nổi bật ngay dưới Đơn hàng & trên Mã giảm giá */
        #adminmenu li.lx-menu-core-tickets {
            background: linear-gradient(90deg, rgba(14, 165, 233, 0.46) 0%, rgba(2, 132, 199, 0.24) 100%) !important;
            border-left-color: #38bdf8 !important;
            box-shadow: inset 0 0 0 1px rgba(56, 189, 248, 0.34);
        }
        #adminmenu li.lx-menu-core-tickets .wp-menu-image::before {
            color: #7dd3fc !important;
        }
        #adminmenu li.lx-menu-core-tickets:hover,
        body.toplevel_page_lx-support-tickets #adminmenu li.lx-menu-core-tickets,
        #adminmenu li.lx-menu-core-tickets.current {
            background: linear-gradient(90deg, #0284c7 0%, #0369a1 100%) !important;
            border-left-color: #ffffff !important;
        }
        #adminmenu li.lx-menu-core-tickets .lx-tickets-menu-badge {
            background-color: #ef4444 !important;
            color: #ffffff !important;
            font-weight: 700 !important;
            margin: 0 !important;
            flex-shrink: 0;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.3);
        }

        /* 4b. Mã giảm giá (Coupons) - Hồng đậm nổi bật ngay dưới Đơn hàng */
        #adminmenu li.lx-menu-core-coupons {
            background: linear-gradient(90deg, rgba(219, 39, 119, 0.44) 0%, rgba(190, 24, 93, 0.22) 100%) !important;
            border-left-color: #f472b6 !important;
            box-shadow: inset 0 0 0 1px rgba(244, 114, 182, 0.32);
        }
        #adminmenu li.lx-menu-core-coupons .wp-menu-image::before {
            color: #f9a8d4 !important;
        }
        #adminmenu li.lx-menu-core-coupons:hover,
        body.post-type-shop_coupon #adminmenu li.lx-menu-core-coupons,
        #adminmenu li.lx-menu-core-coupons.current {
            background: linear-gradient(90deg, #db2777 0%, #be185d 100%) !important;
            border-left-color: #ffffff !important;
        }

        /* 5. Theme Settings - Tím nổi bật */
        #adminmenu li.lx-menu-core-theme-settings {
            background: linear-gradient(90deg, rgba(147, 51, 234, 0.42) 0%, rgba(126, 34, 206, 0.22) 100%) !important;
            border-left-color: #c084fc !important;
            box-shadow: inset 0 0 0 1px rgba(192, 132, 252, 0.32);
        }
        #adminmenu li.lx-menu-core-theme-settings .wp-menu-image::before {
            color: #d8b4fe !important;
        }
        #adminmenu li.lx-menu-core-theme-settings:hover,
        #adminmenu li.lx-menu-core-theme-settings.wp-has-current-submenu,
        #adminmenu li.lx-menu-core-theme-settings.current {
            background: linear-gradient(90deg, #9333ea 0%, #7e22ce 100%) !important;
            border-left-color: #ffffff !important;
        }

        /* 5b. LX Kit Pro — Luôn nổi bật ở đầu sidebar (cũng tự động áp dụng khi tắt Menu Admin Nổi Bật) */

        /* 6. LX Woo Settings - Hồng cam nổi bật */
        #adminmenu li.lx-menu-core-woo-settings {
            background: linear-gradient(90deg, rgba(225, 29, 72, 0.42) 0%, rgba(190, 18, 60, 0.22) 100%) !important;
            border-left-color: #fb7185 !important;
            box-shadow: inset 0 0 0 1px rgba(251, 113, 133, 0.32);
        }
        #adminmenu li.lx-menu-core-woo-settings .wp-menu-image::before {
            color: #fda4af !important;
        }
        #adminmenu li.lx-menu-core-woo-settings:hover,
        #adminmenu li.lx-menu-core-woo-settings.wp-has-current-submenu,
        #adminmenu li.lx-menu-core-woo-settings.current {
            background: linear-gradient(90deg, #e11d48 0%, #be123c 100%) !important;
            border-left-color: #ffffff !important;
        }

        /* 7. Menu Settings (nav-menus.php) - Xanh ngọc lam (Teal) nổi bật */
        #adminmenu li.lx-menu-core-menu-settings {
            background: linear-gradient(90deg, rgba(13, 148, 136, 0.44) 0%, rgba(15, 118, 110, 0.22) 100%) !important;
            border-left-color: #2dd4bf !important;
            box-shadow: inset 0 0 0 1px rgba(45, 212, 191, 0.32);
        }
        #adminmenu li.lx-menu-core-menu-settings .wp-menu-image::before {
            color: #5eead4 !important;
        }
        #adminmenu li.lx-menu-core-menu-settings:hover,
        body.nav-menus-php #adminmenu li.lx-menu-core-menu-settings,
        #adminmenu li.lx-menu-core-menu-settings.current {
            background: linear-gradient(90deg, #0d9488 0%, #0f766e 100%) !important;
            border-left-color: #ffffff !important;
        }

        /* 8. Thư viện (Media) - Xanh Cyan sáng nổi bật */
        #adminmenu li.lx-menu-core-media {
            background: linear-gradient(90deg, rgba(6, 182, 212, 0.42) 0%, rgba(8, 145, 178, 0.22) 100%) !important;
            border-left-color: #22d3ee !important;
            box-shadow: inset 0 0 0 1px rgba(34, 211, 238, 0.32);
        }
        #adminmenu li.lx-menu-core-media .wp-menu-image::before {
            color: #67e8f9 !important;
        }
        #adminmenu li.lx-menu-core-media:hover,
        #adminmenu li.lx-menu-core-media.wp-has-current-submenu,
        #adminmenu li.lx-menu-core-media.current {
            background: linear-gradient(90deg, #0891b2 0%, #0e7490 100%) !important;
            border-left-color: #ffffff !important;
        }

        /* 9. Tài khoản (Users) - Tím hồng (Fuchsia) nổi bật */
        #adminmenu li.lx-menu-core-users {
            background: linear-gradient(90deg, rgba(192, 38, 211, 0.42) 0%, rgba(162, 28, 175, 0.22) 100%) !important;
            border-left-color: #e879f9 !important;
            box-shadow: inset 0 0 0 1px rgba(232, 121, 249, 0.32);
        }
        #adminmenu li.lx-menu-core-users .wp-menu-image::before {
            color: #f0abfc !important;
        }
        #adminmenu li.lx-menu-core-users:hover,
        #adminmenu li.lx-menu-core-users.wp-has-current-submenu,
        #adminmenu li.lx-menu-core-users.current {
            background: linear-gradient(90deg, #c026d3 0%, #a21caf 100%) !important;
            border-left-color: #ffffff !important;
        }

        /* 10. Inbox (CFDB7 - Dữ liệu Contact Form 7) - Cam nổi bật */
        #adminmenu li.lx-menu-core-inbox {
            background: linear-gradient(90deg, rgba(234, 88, 12, 0.46) 0%, rgba(194, 65, 12, 0.24) 100%) !important;
            border-left-color: #fb923c !important;
            box-shadow: inset 0 0 0 1px rgba(251, 146, 60, 0.34);
        }
        #adminmenu li.lx-menu-core-inbox .wp-menu-image::before {
            color: #fdba74 !important;
        }
        #adminmenu li.lx-menu-core-inbox:hover,
        body.toplevel_page_cfdb7-list #adminmenu li.lx-menu-core-inbox,
        #adminmenu li.lx-menu-core-inbox.wp-has-current-submenu,
        #adminmenu li.lx-menu-core-inbox.current {
            background: linear-gradient(90deg, #ea580c 0%, #c2410c 100%) !important;
            border-left-color: #ffffff !important;
        }
        #adminmenu li.lx-menu-core-inbox .lx-inbox-menu-badge {
            background-color: #ef4444 !important;
            color: #ffffff !important;
            font-weight: 700 !important;
            margin: 0 !important;
            flex-shrink: 0;
            box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.35), 0 1px 4px rgba(0, 0, 0, 0.3);
        }

        /* 11. Site Kit by Google - Xanh dương Google nổi bật */
        #adminmenu li.lx-menu-core-sitekit {
            background: linear-gradient(90deg, rgba(26, 115, 232, 0.46) 0%, rgba(25, 103, 210, 0.24) 100%) !important;
            border-left-color: #60a5fa !important;
            box-shadow: inset 0 0 0 1px rgba(96, 165, 250, 0.34);
        }
        #adminmenu li.lx-menu-core-sitekit .wp-menu-image.svg {
            background-position: center center !important;
            background-size: 16px 16px !important;
            background-repeat: no-repeat !important;
            filter: brightness(0) invert(1);
            opacity: 0.92;
        }
        #adminmenu li.lx-menu-core-sitekit .wp-menu-image::before {
            color: #93c5fd !important;
        }
        #adminmenu li.lx-menu-core-sitekit:hover,
        body.toplevel_page_googlesitekit-dashboard #adminmenu li.lx-menu-core-sitekit,
        body.toplevel_page_googlesitekit-splash #adminmenu li.lx-menu-core-sitekit,
        #adminmenu li.lx-menu-core-sitekit.wp-has-current-submenu,
        #adminmenu li.lx-menu-core-sitekit.current {
            background: linear-gradient(90deg, #1a73e8 0%, #1557b0 100%) !important;
            border-left-color: #ffffff !important;
        }
        #adminmenu li.lx-menu-core-sitekit:hover .wp-menu-image.svg,
        body.toplevel_page_googlesitekit-dashboard #adminmenu li.lx-menu-core-sitekit .wp-menu-image.svg,
        body.toplevel_page_googlesitekit-splash #adminmenu li.lx-menu-core-sitekit .wp-menu-image.svg,
        #adminmenu li.lx-menu-core-sitekit.wp-has-current-submenu .wp-menu-image.svg,
        #adminmenu li.lx-menu-core-sitekit.current .wp-menu-image.svg {
            opacity: 1;
        }

        /* 12. Mở rộng (Extensions CPT Group) - Xanh lá nổi bật */
        #adminmenu li.lx-menu-core-extensions {
            background: linear-gradient(90deg, rgba(22, 163, 74, 0.44) 0%, rgba(21, 128, 61, 0.22) 100%) !important;
            border-left-color: #4ade80 !important;
            box-shadow: inset 0 0 0 1px rgba(74, 222, 128, 0.32);
        }
        #adminmenu li.lx-menu-core-extensions .wp-menu-image::before {
            color: #86efac !important;
        }
        #adminmenu li.lx-menu-core-extensions:hover,
        #adminmenu li.lx-menu-core-extensions.lx-ext-open,
        #adminmenu li.lx-menu-core-extensions.wp-has-current-submenu,
        #adminmenu li.lx-menu-core-extensions.current {
            background: linear-gradient(90deg, #16a34a 0%, #15803d 100%) !important;
            border-left-color: #ffffff !important;
        }
        #adminmenu li.lx-menu-core-extensions.lx-ext-open .wp-menu-image::before,
        #adminmenu li.lx-menu-core-extensions.wp-has-current-submenu .wp-menu-image::before {
            color: #ffffff !important;
        }
        #adminmenu li.lx-menu-core-extensions > a.menu-top .wp-menu-name::after {
            content: "";
            width: 6px;
            height: 6px;
            border-right: 2px solid rgba(255, 255, 255, 0.85);
            border-bottom: 2px solid rgba(255, 255, 255, 0.85);
            transform: rotate(45deg);
            transition: transform 0.15s ease;
            flex-shrink: 0;
            margin-right: 2px;
            margin-top: -2px;
        }
        #adminmenu li.lx-menu-core-extensions.lx-ext-open > a.menu-top .wp-menu-name::after,
        #adminmenu li.lx-menu-core-extensions.wp-has-current-submenu:not(.lx-ext-closed) > a.menu-top .wp-menu-name::after {
            transform: rotate(-135deg);
            margin-top: 2px;
        }
        ul#adminmenu li.lx-menu-core-extensions.lx-ext-open > a.menu-top::after,
        ul#adminmenu li.lx-menu-core-extensions.wp-has-current-submenu:not(.lx-ext-closed) > a.menu-top::after {
            display: none !important;
        }
        @media screen and (min-width: 961px) {
            body:not(.folded) #adminmenu li.lx-menu-core-extensions.lx-ext-open .wp-submenu,
            body:not(.folded) #adminmenu li.lx-menu-core-extensions.wp-has-current-submenu:not(.lx-ext-closed) .wp-submenu {
                position: relative !important;
                top: auto !important;
                left: 0 !important;
                right: auto !important;
                bottom: auto !important;
                width: 100% !important;
                min-width: 0 !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 6px 0 !important;
                border: 0 none !important;
                box-shadow: none !important;
                box-sizing: border-box !important;
                border-radius: 0 0 6px 6px !important;
                background-color: rgba(15, 23, 42, 0.92) !important;
                display: block !important;
                z-index: 3;
            }
            body:not(.folded) #adminmenu li.lx-menu-core-extensions.lx-ext-open .wp-submenu a,
            body:not(.folded) #adminmenu li.lx-menu-core-extensions.wp-has-current-submenu:not(.lx-ext-closed) .wp-submenu a {
                padding: 5px 10px !important;
            }
            body:not(.folded) #adminmenu li.lx-menu-core-extensions.wp-has-current-submenu.lx-ext-closed .wp-submenu {
                position: absolute !important;
                top: -1000em !important;
                display: none !important;
            }
        }
        @media screen and (max-width: 782px) {
            #adminmenu li.lx-menu-core-extensions.lx-ext-open .wp-submenu {
                position: relative !important;
                top: auto !important;
                left: 0 !important;
                width: 100% !important;
                min-width: 0 !important;
                margin: 0 !important;
                padding: 6px 0 !important;
                box-sizing: border-box !important;
                border-radius: 0 0 6px 6px !important;
                background-color: rgba(15, 23, 42, 0.92) !important;
                display: block !important;
            }
            #adminmenu li.lx-menu-core-extensions.wp-has-current-submenu.lx-ext-closed .wp-submenu {
                display: none !important;
            }
        }

        /* Tự động tạo khoảng cách tách nhóm ngay sau menu cốt lõi cuối cùng */
        #adminmenu li.lx-menu-core-highlight + li:not(.lx-menu-core-highlight) {
            margin-top: 10px !important;
        }
        #adminmenu li.lx-menu-core-highlight.wp-has-current-submenu .wp-menu-image::before,
        #adminmenu li.lx-menu-core-highlight.current .wp-menu-image::before,
        #adminmenu li.lx-menu-core-highlight:hover .wp-menu-image::before,
        body.woocommerce_page_wc-orders #adminmenu li.lx-menu-core-orders .wp-menu-image::before,
        body.toplevel_page_lx-support-tickets #adminmenu li.lx-menu-core-tickets .wp-menu-image::before,
        body.post-type-shop_coupon #adminmenu li.lx-menu-core-coupons .wp-menu-image::before,
        body.nav-menus-php #adminmenu li.lx-menu-core-menu-settings .wp-menu-image::before,
        body.toplevel_page_cfdb7-list #adminmenu li.lx-menu-core-inbox .wp-menu-image::before {
            color: #ffffff !important;
        }

        /* Hỗ trợ sidebar khi thu gọn (Folded mode) */
        body.folded #adminmenu li.lx-menu-core-highlight {
            margin: 3px 0 !important;
            border-radius: 0 !important;
        }
        body.folded #adminmenu li.lx-menu-core-highlight > a.menu-top {
            justify-content: center;
            padding: 7px 0 !important;
        }
        body.folded #adminmenu li.lx-menu-core-highlight .wp-menu-name {
            display: none !important;
        }
        <?php
        $lx_compact_menu = !empty(get_option('options_lx_compact_admin_menu', false));
        if (!$lx_compact_menu && function_exists('lx_get_field')) {
            $lx_compact_menu = !empty(lx_get_field('lx_compact_admin_menu', 'option'));
        }
        if ($lx_compact_menu) {
            $full_menu_users = get_option('options_lx_compact_menu_full_users', []);
            if ((!is_array($full_menu_users) || empty($full_menu_users)) && function_exists('lx_get_field')) {
                $acf_full_users = lx_get_field('lx_compact_menu_full_users', 'option');
                if (is_array($acf_full_users)) {
                    $full_menu_users = $acf_full_users;
                }
            }

            $allowed_full_ids = [];
            if (is_array($full_menu_users)) {
                foreach ($full_menu_users as $u) {
                    if (is_numeric($u)) {
                        $allowed_full_ids[] = (int) $u;
                    } elseif (is_object($u) && isset($u->ID)) {
                        $allowed_full_ids[] = (int) $u->ID;
                    } elseif (is_array($u) && isset($u['ID'])) {
                        $allowed_full_ids[] = (int) $u['ID'];
                    }
                }
            }

            $current_uid = get_current_user_id();
            if ($current_uid > 0 && in_array($current_uid, $allowed_full_ids, true) && current_user_can('manage_options')) {
                $lx_compact_menu = false;
            }
        }
        if ($lx_compact_menu) :
        ?>
        /* Chế độ Menu Admin Rút Gọn: Ẩn toàn bộ menu phụ bằng CSS, vẫn truy cập URL trực tiếp bình thường */
        #adminmenu > li:not(#menu-dashboard):not(.lx-menu-core-highlight):not(#collapse-menu):not(.wp-menu-separator) {
            display: none !important;
        }
        #adminmenu > li.wp-menu-separator:not(:nth-child(2)) {
            display: none !important;
        }
        <?php endif; ?>
    </style>
    <?php
}
add_action('admin_head', 'lx_highlight_core_admin_menus_css', 99);

/**
 * CSS luôn làm nổi bật menu "LX Kit Pro" trên mọi theme (kể cả khi tắt Menu Admin Nổi Bật).
 */
function lx_kit_pro_always_highlight_menu_css() {
    ?>
    <style id="lx-kit-pro-menu-standout">
        #adminmenu li.toplevel_page_lx-kit-pro {
            margin: 6px 8px !important;
            border-radius: 8px !important;
            border-left: 4px solid #fde047 !important;
            background: linear-gradient(135deg, #059669 0%, #0d9488 55%, #0284c7 100%) !important;
            box-shadow: 0 4px 14px rgba(5, 150, 105, 0.38), inset 0 0 0 1px rgba(167, 243, 208, 0.45) !important;
            transition: box-shadow 0.2s ease, filter 0.2s ease;
        }
        #adminmenu li.toplevel_page_lx-kit-pro > a.menu-top {
            display: flex !important;
            align-items: center !important;
            gap: 6px;
            border-radius: 6px !important;
            padding: 8px 8px !important;
            min-height: 38px;
            background: transparent !important;
            box-shadow: none !important;
            box-sizing: border-box;
            color: #ffffff !important;
        }
        ul#adminmenu li.toplevel_page_lx-kit-pro > a.wp-has-current-submenu::after,
        ul#adminmenu li.toplevel_page_lx-kit-pro > a.current::after {
            display: none !important;
        }
        #adminmenu li.toplevel_page_lx-kit-pro .wp-menu-image {
            float: none !important;
            width: 22px !important;
            height: 22px !important;
            margin: 0 !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        #adminmenu li.toplevel_page_lx-kit-pro .wp-menu-image::before {
            color: #fde047 !important;
            padding: 0 !important;
            width: 18px !important;
            height: 18px !important;
            font-size: 18px !important;
            line-height: 18px !important;
            filter: drop-shadow(0 1px 4px rgba(250, 204, 21, 0.45));
        }
        #adminmenu li.toplevel_page_lx-kit-pro .wp-menu-name {
            flex: 1 1 auto !important;
            min-width: 0;
            padding: 0 !important;
            margin: 0 !important;
            font-weight: 700 !important;
            font-size: 12.5px !important;
            line-height: 1.35 !important;
            letter-spacing: 0.02em;
            color: #ffffff !important;
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 6px;
            white-space: nowrap !important;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.25);
        }
        #adminmenu li.toplevel_page_lx-kit-pro .wp-menu-name::after {
            content: "PRO";
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 2px 6px;
            border-radius: 999px;
            background: #fde047;
            color: #064e3b;
            font-size: 9px;
            font-weight: 800;
            line-height: 1;
            letter-spacing: 0.06em;
            flex-shrink: 0;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.22);
        }
        #adminmenu li.toplevel_page_lx-kit-pro:hover,
        #adminmenu li.toplevel_page_lx-kit-pro.wp-has-current-submenu,
        #adminmenu li.toplevel_page_lx-kit-pro.current {
            background: linear-gradient(135deg, #10b981 0%, #0ea5e9 100%) !important;
            border-left-color: #ffffff !important;
            box-shadow: 0 6px 18px rgba(14, 165, 233, 0.42), inset 0 0 0 1px rgba(255, 255, 255, 0.55) !important;
        }
        #adminmenu li.toplevel_page_lx-kit-pro:hover .wp-menu-image::before,
        #adminmenu li.toplevel_page_lx-kit-pro.wp-has-current-submenu .wp-menu-image::before,
        #adminmenu li.toplevel_page_lx-kit-pro.current .wp-menu-image::before {
            color: #ffffff !important;
        }
        @media screen and (min-width: 961px) {
            body:not(.folded) #adminmenu li.toplevel_page_lx-kit-pro.wp-has-current-submenu .wp-submenu,
            body:not(.folded) #adminmenu li.toplevel_page_lx-kit-pro.wp-menu-open .wp-submenu {
                width: 100% !important;
                min-width: 0 !important;
                max-width: 100% !important;
                left: 0 !important;
                margin: 0 !important;
                padding: 6px 0 !important;
                box-sizing: border-box !important;
                border-radius: 0 0 6px 6px !important;
                background-color: rgba(15, 23, 42, 0.94) !important;
            }
            body:not(.folded) #adminmenu li.toplevel_page_lx-kit-pro.wp-has-current-submenu .wp-submenu a,
            body:not(.folded) #adminmenu li.toplevel_page_lx-kit-pro.wp-menu-open .wp-submenu a {
                padding: 5px 10px !important;
            }
        }
        body.folded #adminmenu li.toplevel_page_lx-kit-pro {
            margin: 4px 0 !important;
            border-radius: 0 !important;
        }
        body.folded #adminmenu li.toplevel_page_lx-kit-pro > a.menu-top {
            justify-content: center;
            padding: 8px 0 !important;
        }
        body.folded #adminmenu li.toplevel_page_lx-kit-pro .wp-menu-name,
        body.folded #adminmenu li.toplevel_page_lx-kit-pro .wp-menu-name::after {
            display: none !important;
        }
    </style>
    <?php
}
add_action('admin_head', 'lx_kit_pro_always_highlight_menu_css', 100);

/**
 * Click vào menu "Mở rộng" để đóng/mở danh sách CPT con ngay trong sidebar
 * và đồng bộ lại trạng thái sticky/pin menu của WordPress để không bị kẹt màn hình.
 */
function lx_extensions_admin_menu_toggle_script() {
    ?>
    <script id="lx-extensions-menu-toggle">
    jQuery(function($) {
        var $extItem = $('#adminmenu li.lx-menu-core-extensions');
        if (!$extItem.length) {
            return;
        }

        var $doc    = $(document);
        var $win    = $(window);
        var $body   = $('body');
        var $wrap   = $('#adminmenuwrap');
        var $topLink = $extItem.children('a.menu-top');
        var isCurrentParent = $extItem.hasClass('wp-has-current-submenu');
        $topLink.attr('aria-expanded', isCurrentParent ? 'true' : 'false');

        function isDesktopFoldedView() {
            return ($body.hasClass('folded') && window.innerWidth > 782)
                || ($body.hasClass('auto-fold') && window.innerWidth > 782 && window.innerWidth <= 960);
        }

        function syncAdminMenuScroll(ensureVisible) {
            if (!$wrap.length || window.innerWidth <= 782 || isDesktopFoldedView()) {
                return;
            }

            var adminBarH = $('#wpadminbar').outerHeight() || 32;
            var menuHeight = $wrap.outerHeight(true) || 0;

            // Gỡ sticky-menu trước để WP resetHeights() đo đúng chiều cao #wpwrap thật.
            if (menuHeight + adminBarH > window.innerHeight) {
                $body.removeClass('sticky-menu');
                $wrap.css({ position: '', top: '', bottom: '' });
            }

            $doc.trigger('wp-pin-menu');
            $win.trigger('scroll.pin-menu');

            if (!ensureVisible) {
                return;
            }

            var $submenu = $extItem.children('.wp-submenu');
            var targetEl = ($submenu.length && $submenu.is(':visible')) ? $submenu[0] : $extItem[0];
            if (!targetEl) {
                return;
            }

            var rect = targetEl.getBoundingClientRect();
            if (rect.bottom > window.innerHeight) {
                var extraScroll = Math.ceil(rect.bottom - window.innerHeight + 24);
                var maxScroll   = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
                var nextY       = Math.min(maxScroll, window.scrollY + extraScroll);
                if (nextY > window.scrollY) {
                    window.scrollTo({ top: nextY, behavior: 'smooth' });
                }
            }
        }

        if (isCurrentParent && !$extItem.hasClass('lx-ext-closed')) {
            syncAdminMenuScroll(false);
            $win.on('load.lxExtMenuPin', function() {
                syncAdminMenuScroll(false);
            });
        }

        $topLink.on('click', function(e) {
            if (isDesktopFoldedView()) {
                return;
            }

            e.preventDefault();
            e.stopPropagation();

            $extItem.removeClass('opensub');
            $extItem.children('.wp-submenu').css('margin-top', '');

            var isNowOpen = false;
            if ($extItem.hasClass('wp-has-current-submenu')) {
                var isClosed = $extItem.toggleClass('lx-ext-closed').hasClass('lx-ext-closed');
                $extItem.toggleClass('wp-menu-open', !isClosed);
                $topLink.attr('aria-expanded', isClosed ? 'false' : 'true');
                isNowOpen = !isClosed;
            } else {
                isNowOpen = $extItem.toggleClass('lx-ext-open').hasClass('lx-ext-open');
                $extItem.toggleClass('wp-menu-open', isNowOpen);
                $topLink.attr('aria-expanded', isNowOpen ? 'true' : 'false');
            }

            syncAdminMenuScroll(isNowOpen);
        });
    });
    </script>
    <?php
}
add_action('admin_footer', 'lx_extensions_admin_menu_toggle_script', 99);

/**
 * Tắt hoàn toàn tính năng Link Manager (wp_links / link-manager.php) cũ của WordPress.
 */
add_filter('pre_option_link_manager_enabled', '__return_false', 999);
add_action('admin_menu', 'lx_disable_legacy_link_manager_menu', 999);
function lx_disable_legacy_link_manager_menu()
{
    remove_menu_page('link-manager.php');
}


