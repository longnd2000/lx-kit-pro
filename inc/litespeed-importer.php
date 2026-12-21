<?php
/**
 * LiteSpeed Cache Config Importer Module
 *
 * Thêm nút "Nhập từ theme" vào trang Quản trị LiteSpeed Toolbox (Xuất / Nhập cài đặt)
 * Tự động đưa tệp LSCWP_cfg.data từ theme vào ô chọn tệp và tiến hành nhập cài đặt.
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lấy đường dẫn tệp cấu hình LSCWP_cfg.data trong theme.
 *
 * @return string Đường dẫn tệp nếu tồn tại, rỗng nếu không tìm thấy.
 */
function lx_get_lscwp_theme_config_path() {
    $file_path = get_stylesheet_directory() . '/LSCWP_cfg.data';
    if (!file_exists($file_path)) {
        $file_path = get_template_directory() . '/LSCWP_cfg.data';
    }
    if (!file_exists($file_path)) {
        $file_path = LX_KIT_PRO_PATH . 'LSCWP_cfg.data';
    }

    if (file_exists($file_path) && is_readable($file_path)) {
        return $file_path;
    }

    return '';
}

/**
 * AJAX Handler: Nhập cấu hình LiteSpeed trực tiếp từ theme (dự phòng khi trình duyệt không hỗ trợ DataTransfer).
 */
function lx_ajax_direct_import_lscwp_theme() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error([
            'message' => __('Bạn không có quyền thực hiện thao tác này.', 'lx-landing'),
        ]);
    }

    check_ajax_referer('lx_lscwp_import_nonce', 'nonce');

    $file_path = lx_get_lscwp_theme_config_path();
    if (empty($file_path)) {
        wp_send_json_error([
            'message' => __('Không tìm thấy tệp LSCWP_cfg.data trong theme.', 'lx-landing'),
        ]);
    }

    if (!class_exists('\\LiteSpeed\\Import')) {
        wp_send_json_error([
            'message' => __('Plugin LiteSpeed Cache chưa được kích hoạt hoặc không khả dụng.', 'lx-landing'),
        ]);
    }

    try {
        $imported = \LiteSpeed\Import::cls()->import($file_path);
        if ($imported) {
            wp_send_json_success([
                'message' => __('Đã nhập cấu hình LiteSpeed từ theme thành công!', 'lx-landing'),
            ]);
        } else {
            wp_send_json_error([
                'message' => __('LiteSpeed báo lỗi khi phân tích dữ liệu tệp cấu hình.', 'lx-landing'),
            ]);
        }
    } catch (\Exception $e) {
        wp_send_json_error([
            'message' => sprintf(__('Lỗi ngoại lệ: %s', 'lx-landing'), $e->getMessage()),
        ]);
    }
}
add_action('wp_ajax_lx_direct_import_lscwp_theme', 'lx_ajax_direct_import_lscwp_theme');

/**
 * Hiển thị nút "Nhập từ theme" và xử lý đưa LSCWP_cfg.data vào ô nhập trên trang LiteSpeed Toolbox.
 */
function lx_lscwp_render_import_from_theme_script() {
    // Chỉ kích hoạt trên trang LiteSpeed Toolbox
    if (!isset($_GET['page']) || $_GET['page'] !== 'litespeed-toolbox') {
        return;
    }

    // Chỉ áp dụng cho người dùng có quyền quản trị
    if (!current_user_can('manage_options')) {
        return;
    }

    $file_path = lx_get_lscwp_theme_config_path();
    $has_file  = !empty($file_path);
    $content   = '';
    $file_size = 0;

    if ($has_file) {
        $raw_content = file_get_contents($file_path);
        if ($raw_content !== false) {
            $content   = base64_encode($raw_content);
            $file_size = strlen($raw_content);
        } else {
            $has_file = false;
        }
    }

    $data = [
        'hasFile'   => $has_file,
        'fileName'  => 'LSCWP_cfg.data',
        'fileSize'  => $file_size,
        'content'   => $content,
        'ajaxUrl'   => admin_url('admin-ajax.php'),
        'nonce'     => wp_create_nonce('lx_lscwp_import_nonce'),
        'i18n'      => [
            'btnText'       => __('Nhập từ theme', 'lx-landing'),
            'btnLoading'    => __('Đang nạp file...', 'lx-landing'),
            'btnImporting'  => __('Đang nhập cài đặt...', 'lx-landing'),
            'confirm'       => __("Bạn có chắc chắn muốn nạp cấu hình LiteSpeed Cache từ tệp LSCWP_cfg.data của theme không?\n\nThao tác này sẽ đưa dữ liệu cấu hình vào ô nhập và ghi đè toàn bộ cài đặt LiteSpeed hiện tại.", 'lx-landing'),
            'fileNotFound'  => __('Không tìm thấy tệp LSCWP_cfg.data trong thư mục theme lx-landing.', 'lx-landing'),
            'importSuccess' => __('Đã nạp tệp thành công!', 'lx-landing'),
        ],
    ];
    ?>
    <script type="text/javascript">
    (function() {
        var lscwpThemeData = <?php echo json_encode($data); ?>;

        function initLscwpThemeImportButton() {
            // Kiểm tra nút đã được gắn hay chưa
            if (document.getElementById('lx-btn-import-from-theme')) {
                return;
            }

            // Tìm ô input chọn file của LiteSpeed
            var fileInput = document.querySelector('form input[type="file"][name="ls_file"]');
            if (!fileInput) {
                return;
            }

            var form = fileInput.closest('form');
            if (!form) {
                return;
            }

            // Tìm nút submit của form (nút "Nhập")
            var submitBtn = form.querySelector('input[type="submit"][name="litespeed-submit"], input[type="submit"]');
            if (!submitBtn) {
                return;
            }

            // Tạo nút "Nhập từ theme"
            var themeBtn = document.createElement('button');
            themeBtn.type = 'button';
            themeBtn.id = 'lx-btn-import-from-theme';
            themeBtn.className = 'button button-secondary';
            themeBtn.style.marginLeft = '8px';
            themeBtn.style.display = 'inline-flex';
            themeBtn.style.alignItems = 'center';
            themeBtn.style.gap = '4px';
            themeBtn.style.verticalAlign = 'middle';
            themeBtn.innerHTML = '<span class="dashicons dashicons-database-import" style="font-size:16px;width:16px;height:16px;line-height:16px;"></span>' +
                                 '<span>' + lscwpThemeData.i18n.btnText + '</span>';

            // Gắn nút ngay sau nút "Nhập"
            submitBtn.insertAdjacentElement('afterend', themeBtn);

            // Xử lý sự kiện click
            themeBtn.addEventListener('click', function(e) {
                e.preventDefault();

                if (!lscwpThemeData.hasFile || !lscwpThemeData.content) {
                    alert(lscwpThemeData.i18n.fileNotFound);
                    return;
                }

                if (!window.confirm(lscwpThemeData.i18n.confirm)) {
                    return;
                }

                // Cập nhật trạng thái nút
                themeBtn.disabled = true;
                themeBtn.innerHTML = '<span class="spinner is-active" style="float:none;margin:0 4px 0 0;vertical-align:middle;"></span>' +
                                     '<span>' + lscwpThemeData.i18n.btnLoading + '</span>';

                try {
                    // Chuyển đổi Base64 thành Binary File
                    var binaryString = atob(lscwpThemeData.content);
                    var len = binaryString.length;
                    var bytes = new Uint8Array(len);
                    for (var i = 0; i < len; i++) {
                        bytes[i] = binaryString.charCodeAt(i);
                    }

                    var blob = new Blob([bytes], { type: 'application/octet-stream' });
                    var file = new File([blob], lscwpThemeData.fileName || 'LSCWP_cfg.data', { type: 'application/octet-stream' });

                    // Đưa tệp vào ô input file bằng DataTransfer API
                    if (window.DataTransfer) {
                        var dt = new DataTransfer();
                        dt.items.add(file);
                        fileInput.files = dt.files;

                        // Kích hoạt event change trên input để cập nhật giao diện
                        var changeEvent = new Event('change', { bubbles: true });
                        fileInput.dispatchEvent(changeEvent);

                        // Cập nhật nút thông báo đang nhập
                        themeBtn.innerHTML = '<span class="spinner is-active" style="float:none;margin:0 4px 0 0;vertical-align:middle;"></span>' +
                                             '<span>' + lscwpThemeData.i18n.btnImporting + '</span>';

                        // Tự động submit form để LiteSpeed xử lý import tệp
                        setTimeout(function() {
                            try {
                                submitBtn.click();
                            } catch (err) {
                                HTMLFormElement.prototype.submit.call(form);
                            }
                        }, 300);
                    } else {
                        // Fallback: Nếu trình duyệt không hỗ trợ DataTransfer, dùng AJAX direct import
                        runDirectAjaxImport();
                    }
                } catch (err) {
                    console.error('[LX LiteSpeed Importer] Error setting file, falling back to AJAX:', err);
                    runDirectAjaxImport();
                }

                function runDirectAjaxImport() {
                    themeBtn.innerHTML = '<span class="spinner is-active" style="float:none;margin:0 4px 0 0;vertical-align:middle;"></span>' +
                                         '<span>' + lscwpThemeData.i18n.btnImporting + '</span>';

                    var formData = new FormData();
                    formData.append('action', 'lx_direct_import_lscwp_theme');
                    formData.append('nonce', lscwpThemeData.nonce);

                    fetch(lscwpThemeData.ajaxUrl, {
                        method: 'POST',
                        body: formData
                    })
                    .then(function(res) { return res.json(); })
                    .then(function(res) {
                        if (res.success) {
                            alert(res.data.message || lscwpThemeData.i18n.importSuccess);
                            window.location.reload();
                        } else {
                            alert(res.data.message || 'Lỗi không xác định.');
                            resetBtn();
                        }
                    })
                    .catch(function(error) {
                        alert('Lỗi kết nối máy chủ: ' + error.message);
                        resetBtn();
                    });
                }

                function resetBtn() {
                    themeBtn.disabled = false;
                    themeBtn.innerHTML = '<span class="dashicons dashicons-database-import" style="font-size:16px;width:16px;height:16px;line-height:16px;"></span>' +
                                         '<span>' + lscwpThemeData.i18n.btnText + '</span>';
                }
            });
        }

        // Khởi chạy khi DOM sẵn sàng
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initLscwpThemeImportButton);
        } else {
            initLscwpThemeImportButton();
        }

        // Đảm bảo chạy lại nếu LiteSpeed load động hoặc đổi tab hash
        window.addEventListener('hashchange', initLscwpThemeImportButton);
        setTimeout(initLscwpThemeImportButton, 500);
    })();
    </script>
    <?php
}
add_action('admin_footer', 'lx_lscwp_render_import_from_theme_script');
