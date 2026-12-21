<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Thêm menu con vào LX Kit Pro trong trang quản trị (khi WooCommerce đang kích hoạt)
 */
add_action('admin_menu', 'lx_add_woo_lang_tool_menu', 30);
function lx_add_woo_lang_tool_menu() {
    add_submenu_page(
        'lx-kit-pro',
        'Công Cụ Cập Nhật Ngôn Ngữ Cho WooCommerce',
        'Cập Nhật Ngôn Ngữ Woo',
        'manage_options',
        'lx-woo-lang-tool',
        'lx_render_woo_lang_tool_page',
        12
    );
}

/**
 * Giao diện và logic xử lý của trang công cụ
 */
function lx_render_woo_lang_tool_page() {
    // Kiểm tra quyền truy cập
    if (!current_user_can('manage_options')) {
        return;
    }

    $message = '';
    
    // Danh sách các ngôn ngữ có tỷ lệ hỗ trợ dịch (hầu hết 90-100%) tốt nhất cho WooCommerce
    $supported_locales = [
        'vi'    => ['name' => 'Tiếng Việt', 'slug' => 'vi/default'],
        'en_GB' => ['name' => 'Tiếng Anh (UK)', 'slug' => 'en-gb/default'],
        'en_AU' => ['name' => 'Tiếng Anh (Úc)', 'slug' => 'en-au/default'],
        'zh_CN' => ['name' => 'Tiếng Trung (Giản thể)', 'slug' => 'zh-cn/default'],
        'zh_TW' => ['name' => 'Tiếng Trung (Phồn thể)', 'slug' => 'zh-tw/default'],
        'ja'    => ['name' => 'Tiếng Nhật', 'slug' => 'ja/default'],
        'ko_KR' => ['name' => 'Tiếng Hàn', 'slug' => 'ko/default'],
        'th'    => ['name' => 'Tiếng Thái', 'slug' => 'th/default'],
        'id_ID' => ['name' => 'Tiếng Indonesia', 'slug' => 'id/default'],
        'ru_RU' => ['name' => 'Tiếng Nga', 'slug' => 'ru/default'],
        'uk'    => ['name' => 'Tiếng Ukraina', 'slug' => 'uk/default'],
        'fr_FR' => ['name' => 'Tiếng Pháp', 'slug' => 'fr/default'],
        'fr_CA' => ['name' => 'Tiếng Pháp (Canada)', 'slug' => 'fr-ca/default'],
        'de_DE' => ['name' => 'Tiếng Đức', 'slug' => 'de/default'],
        'es_ES' => ['name' => 'Tiếng Tây Ban Nha', 'slug' => 'es/default'],
        'es_MX' => ['name' => 'Tiếng Tây Ban Nha (Mexico)', 'slug' => 'es-mx/default'],
        'it_IT' => ['name' => 'Tiếng Ý', 'slug' => 'it/default'],
        'pt_BR' => ['name' => 'Tiếng Bồ Đào Nha (Brazil)', 'slug' => 'pt-br/default'],
        'pt_PT' => ['name' => 'Tiếng Bồ Đào Nha (Bồ Đào Nha)', 'slug' => 'pt/default'],
        'nl_NL' => ['name' => 'Tiếng Hà Lan', 'slug' => 'nl/default'],
        'pl_PL' => ['name' => 'Tiếng Ba Lan', 'slug' => 'pl/default'],
        'tr_TR' => ['name' => 'Tiếng Thổ Nhĩ Kỳ', 'slug' => 'tr/default'],
        'sv_SE' => ['name' => 'Tiếng Thụy Điển', 'slug' => 'sv/default'],
        'da_DK' => ['name' => 'Tiếng Đan Mạch', 'slug' => 'da/default'],
        'fi'    => ['name' => 'Tiếng Phần Lan', 'slug' => 'fi/default'],
        'ro_RO' => ['name' => 'Tiếng Romania', 'slug' => 'ro/default'],
        'el'    => ['name' => 'Tiếng Hy Lạp', 'slug' => 'el/default'],
        'hu_HU' => ['name' => 'Tiếng Hungary', 'slug' => 'hu/default'],
        'cs_CZ' => ['name' => 'Tiếng Séc', 'slug' => 'cs/default'],
        'sk_SK' => ['name' => 'Tiếng Slovakia', 'slug' => 'sk/default'],
        'bg_BG' => ['name' => 'Tiếng Bulgaria', 'slug' => 'bg/default'],
        'hr'    => ['name' => 'Tiếng Croatia', 'slug' => 'hr/default'],
        'he_IL' => ['name' => 'Tiếng Do Thái (Hebrew)', 'slug' => 'he/default'],
        'ar'    => ['name' => 'Tiếng Ả Rập', 'slug' => 'ar/default'],
    ];

    // Xử lý khi người dùng nhấn nút Tải
    if (isset($_POST['download_woo_lang']) && isset($_POST['woo_lang_code']) && check_admin_referer('lx_woo_lang_tool_action', 'lx_woo_lang_tool_nonce')) {
        $locale_code = sanitize_text_field($_POST['woo_lang_code']);
        
        if (array_key_exists($locale_code, $supported_locales)) {
            require_once(ABSPATH . 'wp-admin/includes/file.php');
            require_once(ABSPATH . 'wp-admin/includes/misc.php');

            $lang_dir = WP_LANG_DIR . '/plugins';
            if (!file_exists($lang_dir)) {
                wp_mkdir_p($lang_dir);
            }

            // Khởi tạo WP_Filesystem để thao tác file an toàn (chuẩn Theme Check)
            global $wp_filesystem;
            if (empty($wp_filesystem)) {
                WP_Filesystem();
            }

            $slug = $supported_locales[$locale_code]['slug'];
            $lang_name = $supported_locales[$locale_code]['name'];
            
            $mo_url = "https://translate.wordpress.org/projects/wp-plugins/woocommerce/stable/{$slug}/export-translations/?format=mo";
            $po_url = "https://translate.wordpress.org/projects/wp-plugins/woocommerce/stable/{$slug}/export-translations/?format=po";

            $mo_file = $lang_dir . '/woocommerce-' . $locale_code . '.mo';
            $po_file = $lang_dir . '/woocommerce-' . $locale_code . '.po';

            // Tải file .MO
            $mo_response = wp_remote_get($mo_url, array('timeout' => 30));
            if (!is_wp_error($mo_response) && wp_remote_retrieve_response_code($mo_response) == 200) {
                $wp_filesystem->put_contents($mo_file, wp_remote_retrieve_body($mo_response), FS_CHMOD_FILE);
                $message .= "<div class='notice notice-success is-dismissible'><p>✅ Đã tải và cài đặt thành công file <strong>woocommerce-{$locale_code}.mo</strong> ({$lang_name})!</p></div>";
            } else {
                $message .= "<div class='notice notice-error is-dismissible'><p>❌ Lỗi khi tải file MO cho {$lang_name}.</p></div>";
            }

            // Tải file .PO
            $po_response = wp_remote_get($po_url, array('timeout' => 30));
            if (!is_wp_error($po_response) && wp_remote_retrieve_response_code($po_response) == 200) {
                $wp_filesystem->put_contents($po_file, wp_remote_retrieve_body($po_response), FS_CHMOD_FILE);
                $message .= "<div class='notice notice-success is-dismissible'><p>✅ Đã tải và cài đặt thành công file <strong>woocommerce-{$locale_code}.po</strong> ({$lang_name})!</p></div>";
            } else {
                $message .= "<div class='notice notice-error is-dismissible'><p>❌ Lỗi khi tải file PO cho {$lang_name}.</p></div>";
            }
        } else {
            $message .= "<div class='notice notice-error is-dismissible'><p>Ngôn ngữ không hợp lệ.</p></div>";
        }
    }
    
    // Hiển thị giao diện HTML
    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline">🛠️ Công Cụ Cập Nhật Ngôn Ngữ Cho WooCommerce</h1>
        <hr class="wp-header-end">
        
        <p>Công cụ này sẽ lấy file dịch (MO/PO) chuẩn và mới nhất từ hệ thống của WordPress.org rồi tự động cài đặt vào hệ thống cho bạn. Hỗ trợ cho các trang web đa ngôn ngữ.</p>
        
        <?php echo $message; ?>
        
        <div class="card" style="max-width: 600px; margin-top: 20px; padding: 20px;">
            <h2 class="title" style="margin-top: 0;">Lựa chọn ngôn ngữ cần tải</h2>
            <p>Chọn ngôn ngữ bạn muốn cập nhật từ danh sách bên dưới và nhấn nút Tải.</p>
            <form method="post">
                <?php wp_nonce_field('lx_woo_lang_tool_action', 'lx_woo_lang_tool_nonce'); ?>
                
                <table class="form-table" role="presentation" style="margin-bottom: 20px;">
                    <tbody>
                        <tr>
                            <th scope="row"><label for="woo_lang_code">Ngôn ngữ</label></th>
                            <td>
                                <select name="woo_lang_code" id="woo_lang_code" style="min-width: 250px;">
                                    <?php foreach ($supported_locales as $code => $data): ?>
                                        <option value="<?php echo esc_attr($code); ?>">
                                            <?php echo esc_html($data['name']) . ' (' . esc_html($code) . ')'; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <p class="submit" style="margin-bottom: 0; padding-bottom: 0;">
                    <button type="submit" name="download_woo_lang" class="button button-primary button-hero">TIẾN HÀNH TẢI VÀ CÀI ĐẶT</button>
                </p>
            </form>
        </div>
    </div>
    <?php
}
