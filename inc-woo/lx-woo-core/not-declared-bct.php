<?php
/**
 * LX WooCommerce - Chế độ Không khai báo BCT (Việt Nam)
 *
 * Biến website thành trang giới thiệu sản phẩm thuần túy:
 * - Loại bỏ 100% chức năng giỏ hàng, thanh toán, tài khoản, nút đặt hàng/mua ngay.
 * - Giữ nguyên hiển thị giá và biến thể/tùy chọn trên trang chi tiết sản phẩm.
 * - Đặt 2 nút CTA chính: Zalo và "Nhận báo giá" (mở Bootstrap Modal).
 * - Tạo ngầm đơn hàng WooCommerce (wc_create_order), gửi email New Order cho Admin.
 * - Chặn 100% email WooCommerce mặc định gửi cho khách; gửi Email Báo Giá HTML riêng kèm VietQR.
 *
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Kiểm tra chế độ "Không khai báo BCT (việt nam)" có đang bật không.
 *
 * @return bool
 */
function lx_woo_is_not_declared_bct_mode()
{
    if (!class_exists('WooCommerce')) {
        return false;
    }
    $mode = function_exists('lx_get_field')
        ? lx_get_field('lx_woo_site_mode', 'option')
        : (function_exists('get_field') ? get_field('lx_woo_site_mode', 'option') : get_option('options_lx_woo_site_mode', 'b2c'));
    return ($mode === 'not_declared_bct');
}

/**
 * Thêm body class nhận diện chế độ not_declared_bct.
 */
add_filter('body_class', 'lx_bct_add_body_class', 20);
function lx_bct_add_body_class($classes)
{
    if (lx_woo_is_not_declared_bct_mode()) {
        $classes[] = 'lx_woo_not_declared_bct_mode';
    }
    return $classes;
}

/**
 * 1. CHẶN & CHUYỂN HƯỚNG TRANG TMĐT (/cart, /checkout, /my-account, endpoints)
 */
add_action('template_redirect', 'lx_bct_redirect_ecommerce_pages', 5);
function lx_bct_redirect_ecommerce_pages()
{
    if (!lx_woo_is_not_declared_bct_mode() || is_admin()) {
        return;
    }

    if (is_cart() || is_checkout() || is_account_page() || is_wc_endpoint_url()) {
        wp_safe_redirect(home_url('/'), 302);
        exit;
    }
}

/**
 * Cấu hình noindex, nofollow cho các endpoint mặc định của WooCommerce.
 */
add_filter('wp_robots', 'lx_bct_noindex_wc_endpoints', 99);
function lx_bct_noindex_wc_endpoints($robots)
{
    if (!lx_woo_is_not_declared_bct_mode()) {
        return $robots;
    }

    if (is_cart() || is_checkout() || is_account_page() || is_wc_endpoint_url()) {
        $robots['noindex']  = true;
        $robots['nofollow'] = true;
    }
    return $robots;
}

add_filter('wpseo_robots', 'lx_bct_seo_plugin_noindex', 99);
add_filter('rank_math/frontend/robots', 'lx_bct_seo_plugin_noindex', 99);
function lx_bct_seo_plugin_noindex($robots)
{
    if (!lx_woo_is_not_declared_bct_mode()) {
        return $robots;
    }

    if (is_cart() || is_checkout() || is_account_page() || is_wc_endpoint_url()) {
        if (is_array($robots)) {
            $robots['index']  = 'noindex';
            $robots['follow'] = 'nofollow';
            return $robots;
        }
        return 'noindex, nofollow';
    }
    return $robots;
}

/**
 * Gỡ bỏ nút Add to Cart ở vòng lặp sản phẩm & chặn tham số ?add-to-cart=
 */
add_filter('woocommerce_loop_add_to_cart_link', 'lx_bct_remove_loop_add_to_cart', 999, 3);
function lx_bct_remove_loop_add_to_cart($html, $product, $args = [])
{
    if (lx_woo_is_not_declared_bct_mode()) {
        return '';
    }
    return $html;
}

add_action('init', 'lx_bct_block_add_to_cart_request', 5);
function lx_bct_block_add_to_cart_request()
{
    if (!lx_woo_is_not_declared_bct_mode() || is_admin()) {
        return;
    }
    if (isset($_REQUEST['add-to-cart'])) {
        unset($_REQUEST['add-to-cart']);
    }
    if (isset($_GET['add-to-cart'])) {
        unset($_GET['add-to-cart']);
    }
    if (isset($_POST['add-to-cart'])) {
        unset($_POST['add-to-cart']);
    }
}

add_filter('woocommerce_add_to_cart_validation', 'lx_bct_block_add_to_cart_validation', 999);
function lx_bct_block_add_to_cart_validation($passed)
{
    if (lx_woo_is_not_declared_bct_mode() && !is_admin()) {
        return false;
    }
    return $passed;
}

/**
 * Tắt script giỏ hàng trên Frontend; đảm bảo script biến thể hoạt động trên trang sản phẩm.
 */
add_action('wp_enqueue_scripts', 'lx_bct_manage_scripts', 999);
function lx_bct_manage_scripts()
{
    if (!lx_woo_is_not_declared_bct_mode() || is_admin()) {
        return;
    }

    wp_dequeue_script('wc-cart-fragments');
    wp_dequeue_script('wc-add-to-cart');

    if (is_product()) {
        wp_enqueue_script('wc-add-to-cart-variation');
    }
}

/**
 * Tự động loại bỏ các link Giỏ hàng / Thanh toán / Tài khoản khỏi WP Menu.
 */
add_filter('wp_nav_menu_objects', 'lx_bct_filter_nav_menu_items', 99, 2);
function lx_bct_filter_nav_menu_items($items, $args)
{
    if (!lx_woo_is_not_declared_bct_mode() || is_admin() || empty($items) || !is_array($items)) {
        return $items;
    }

    $blocked_urls = [];
    if (function_exists('wc_get_cart_url')) {
        $blocked_urls[] = untrailingslashit(strtolower((string) wc_get_cart_url()));
    }
    if (function_exists('wc_get_checkout_url')) {
        $blocked_urls[] = untrailingslashit(strtolower((string) wc_get_checkout_url()));
    }
    if (function_exists('wc_get_page_permalink')) {
        $blocked_urls[] = untrailingslashit(strtolower((string) wc_get_page_permalink('myaccount')));
    }

    $blocked_keywords = [
        '/cart',
        '/checkout',
        '/my-account',
        'gio-hang',
        'thanh-toan',
        'tai-khoan',
        'giỏ hàng',
        'thanh toán',
        'đặt hàng',
        'chính sách đổi trả',
        'chính sách vận chuyển',
    ];

    $filtered = [];
    foreach ($items as $item) {
        $url_lower   = untrailingslashit(strtolower((string) ($item->url ?? '')));
        $title_lower = mb_strtolower((string) ($item->title ?? ''), 'UTF-8');

        $is_blocked = false;
        if ($url_lower !== '' && in_array($url_lower, $blocked_urls, true)) {
            $is_blocked = true;
        }
        if (!$is_blocked) {
            foreach ($blocked_keywords as $kw) {
                if (($url_lower !== '' && strpos($url_lower, $kw) !== false) || ($title_lower !== '' && mb_strpos($title_lower, $kw, 0, 'UTF-8') !== false)) {
                    $is_blocked = true;
                    break;
                }
            }
        }

        if (!$is_blocked) {
            $filtered[] = $item;
        }
    }

    return $filtered;
}

/**
 * 2. TRANG CHI TIẾT SẢN PHẨM: GIỮ BIẾN THỂ/TÙY CHỌN + HIỂN THỊ 2 NÚT ZALO & NHẬN BÁO GIÁ
 */
add_action('wp', 'lx_bct_setup_single_product_hooks', 25);
function lx_bct_setup_single_product_hooks()
{
    if (!lx_woo_is_not_declared_bct_mode() || is_admin()) {
        return;
    }

    remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30);
    remove_action('woocommerce_simple_add_to_cart', 'woocommerce_simple_add_to_cart', 30);
    remove_action('woocommerce_variable_add_to_cart', 'woocommerce_variable_add_to_cart', 30);
    remove_action('woocommerce_grouped_add_to_cart', 'woocommerce_grouped_add_to_cart', 30);
    remove_action('woocommerce_external_add_to_cart', 'woocommerce_external_add_to_cart', 30);

    add_action('woocommerce_single_product_summary', 'lx_bct_render_single_product_quote_box', 30);
}

/**
 * Render khu vực chọn biến thể (nếu là sản phẩm có biến thể) và 2 nút CTA: Zalo + Nhận báo giá.
 */
function lx_bct_render_single_product_quote_box()
{
    global $product;
    if (!is_a($product, 'WC_Product')) {
        return;
    }

    $GLOBALS['lx_bct_quote_modal_needed'] = true;

    $company  = function_exists('lx_get_company_info') ? lx_get_company_info() : [];
    $zalo_url = !empty($company['zalo_url']) ? (string) $company['zalo_url'] : '';
    $hotline  = !empty($company['hotline']) ? (string) $company['hotline'] : '';
    if ($zalo_url === '' && $hotline !== '') {
        $zalo_url = 'tel:' . preg_replace('/[^0-9+]/', '', $hotline);
    }
    if ($zalo_url === '') {
        $zalo_url = '#contact';
    }

    $product_id   = (int) $product->get_id();
    $product_name = (string) $product->get_name();
    $is_variable  = $product->is_type('variable');

    echo '<div class="lx_bct_quote_box">';

    if ($is_variable) {
        $get_variations       = count($product->get_children()) <= apply_filters('woocommerce_ajax_variation_threshold', 30, $product);
        $available_variations = $get_variations ? $product->get_available_variations() : false;
        $attributes           = $product->get_variation_attributes();
        $selected_attributes  = $product->get_default_attributes();
        $attribute_keys       = array_keys($attributes);
        $variations_json      = wp_json_encode($available_variations);
        $variations_attr      = function_exists('wc_esc_json') ? wc_esc_json($variations_json) : htmlspecialchars($variations_json, ENT_QUOTES, 'UTF-8');
        ?>
        <form class="variations_form lx_quote_variations_form" action="#" method="post" enctype="multipart/form-data" data-product_id="<?php echo $product_id; ?>" data-product_variations="<?php echo $variations_attr; ?>">
            <?php if (empty($available_variations) && false !== $available_variations) : ?>
                <p class="stock out-of-stock"><?php echo htmlspecialchars(__('Sản phẩm hiện đang tạm hết tùy chọn.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></p>
            <?php else : ?>
                <table class="variations" cellspacing="0" role="presentation">
                    <tbody>
                        <?php foreach ($attributes as $attribute_name => $options) : ?>
                            <tr>
                                <th class="label">
                                    <label for="<?php echo htmlspecialchars(sanitize_title($attribute_name), ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo wc_attribute_label($attribute_name); ?>
                                    </label>
                                </th>
                                <td class="value">
                                    <?php
                                    wc_dropdown_variation_attribute_options([
                                        'options'   => $options,
                                        'attribute' => $attribute_name,
                                        'product'   => $product,
                                    ]);
                                    echo end($attribute_keys) === $attribute_name
                                        ? '<a class="reset_variations" href="#">' . htmlspecialchars(__('Xóa chọn', 'lx-landing'), ENT_QUOTES, 'UTF-8') . '</a>'
                                        : '';
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="single_variation_wrap">
                    <div class="woocommerce-variation single_variation"></div>
                    <input type="hidden" name="variation_id" class="variation_id" value="0" />
                </div>
            <?php endif; ?>
        <?php
    }
    ?>

    <div class="lx_bct_variation_notice alert alert-warning d-none" role="alert">
        <?php echo htmlspecialchars(__('Vui lòng chọn đầy đủ tùy chọn sản phẩm trước khi nhận báo giá.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
    </div>

    <div class="lx_bct_cta_group">
        <a href="<?php echo htmlspecialchars($zalo_url, ENT_QUOTES, 'UTF-8'); ?>"
           target="<?php echo strpos($zalo_url, 'http') === 0 ? '_blank' : '_self'; ?>"
           rel="noopener noreferrer"
           class="btn lx_bct_btn lx_bct_btn_zalo">
            <i class="fa-solid fa-comment-dots" aria-hidden="true"></i>
            <span><?php echo htmlspecialchars(__('Tư vấn qua Zalo', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
        </a>

        <button type="button"
                id="lxBctOpenQuoteBtn"
                class="btn lx_bct_btn lx_bct_btn_quote"
                data-product-id="<?php echo $product_id; ?>"
                data-product-name="<?php echo htmlspecialchars($product_name, ENT_QUOTES, 'UTF-8'); ?>"
                data-is-variable="<?php echo $is_variable ? '1' : '0'; ?>">
            <i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i>
            <span><?php echo htmlspecialchars(__('Nhận báo giá', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
        </button>
    </div>

    <?php
    if ($is_variable) {
        echo '</form>';
    }
    echo '</div>';
}

/**
 * Render Bootstrap Modal Nhận Báo Giá & Script xử lý ở footer trang sản phẩm.
 */
add_action('wp_footer', 'lx_bct_render_quote_modal_and_script', 50);
function lx_bct_render_quote_modal_and_script()
{
    if (!lx_woo_is_not_declared_bct_mode() || is_admin()) {
        return;
    }
    if (empty($GLOBALS['lx_bct_quote_modal_needed']) && !is_product()) {
        return;
    }

    $ajax_url = admin_url('admin-ajax.php');
    $nonce    = wp_create_nonce('lx_submit_quote_nonce');
    ?>
    <div class="modal fade lx_bct_quote_modal" id="lxQuoteModal" tabindex="-1" role="dialog" aria-labelledby="lxQuoteModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="lxQuoteModalLabel">
                        <?php echo htmlspecialchars(__('Nhận báo giá chi tiết', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                    </h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="<?php echo htmlspecialchars(__('Đóng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>

                <div class="modal-body">
                    <div class="lx_bct_modal_product_summary" id="lxQuoteProductSummary">
                        <strong class="lx_bct_summary_name"></strong>
                        <div class="lx_bct_summary_variant text-muted"></div>
                    </div>

                    <form id="lxQuoteForm" novalidate>
                        <input type="hidden" name="action" value="lx_submit_quote" />
                        <input type="hidden" name="nonce" value="<?php echo htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8'); ?>" />
                        <input type="hidden" name="product_id" id="lxQuoteProductId" value="0" />
                        <input type="hidden" name="variation_id" id="lxQuoteVariationId" value="0" />
                        <input type="hidden" name="variation_data" id="lxQuoteVariationData" value="{}" />
                        <?php
                        if (function_exists('lx_woo_render_lead_guard_fields')) {
                            lx_woo_render_lead_guard_fields();
                        }
                        ?>

                        <div class="form-group">
                            <label for="lxQuoteName"><?php echo htmlspecialchars(__('Họ và tên', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?> <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="lxQuoteName" name="quote_name" placeholder="<?php echo htmlspecialchars(__('Nhập họ và tên của bạn', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>" required />
                        </div>

                        <div class="form-group">
                            <label for="lxQuotePhone"><?php echo htmlspecialchars(__('Số điện thoại', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?> <span class="text-danger">*</span></label>
                            <input type="tel" class="form-control" id="lxQuotePhone" name="quote_phone" placeholder="<?php echo htmlspecialchars(__('Nhập số điện thoại liên hệ', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>" required />
                        </div>

                        <div class="form-group">
                            <label for="lxQuoteEmail"><?php echo htmlspecialchars(__('Email nhận báo giá', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?> <span class="text-danger">*</span></label>
                            <input type="email" class="form-control" id="lxQuoteEmail" name="quote_email" placeholder="<?php echo htmlspecialchars(__('example@domain.com', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>" required />
                        </div>

                        <div class="lx_bct_form_error alert alert-danger d-none" id="lxQuoteError" role="alert"></div>

                        <button type="submit" class="btn btn-primary btn-block lx_bct_submit_btn" id="lxQuoteSubmitBtn">
                            <span class="lx_btn_text"><?php echo htmlspecialchars(__('Gửi yêu cầu', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="lx_btn_loading d-none"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> <?php echo htmlspecialchars(__('Đang gửi...', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                        </button>
                    </form>

                    <div class="lx_bct_form_success d-none text-center" id="lxQuoteSuccess" role="status" aria-live="polite">
                        <div class="lx_bct_success_icon"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></div>
                        <p class="lx_bct_success_msg mb-0">
                            <?php echo htmlspecialchars(__('Đã gửi yêu cầu thành công! Bảng báo giá chi tiết đã được gửi qua Email của bạn.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script type="text/javascript">
    jQuery(function($) {
        var $openBtn = $('#lxBctOpenQuoteBtn');
        var $modal   = $('#lxQuoteModal');
        var $form    = $('#lxQuoteForm');
        var $error   = $('#lxQuoteError');
        var $success = $('#lxQuoteSuccess');
        var $submit  = $('#lxQuoteSubmitBtn');

        $openBtn.on('click', function(e) {
            e.preventDefault();
            var $box       = $(this).closest('.lx_bct_quote_box');
            var $varForm   = $box.find('.lx_quote_variations_form');
            var isVariable = $(this).data('is-variable') === 1 || $(this).data('is-variable') === '1';
            var productId  = $(this).data('product-id') || 0;
            var prodName   = $(this).data('product-name') || '';
            var varId      = 0;
            var varData    = {};
            var varLabels  = [];

            if (isVariable && $varForm.length) {
                varId = parseInt($varForm.find('input.variation_id').val(), 10) || 0;
                if (varId <= 0) {
                    $box.find('.lx_bct_variation_notice').removeClass('d-none');
                    return;
                }
                $box.find('.lx_bct_variation_notice').addClass('d-none');

                $varForm.find('table.variations select').each(function() {
                    var $sel      = $(this);
                    var attrName  = $sel.attr('name') || '';
                    var attrVal   = $sel.val() || '';
                    var labelText = $.trim($sel.closest('tr').find('th.label label').text()) || attrName;
                    var valText   = $.trim($sel.find('option:selected').text()) || attrVal;
                    if (attrName && attrVal) {
                        varData[attrName] = attrVal;
                        varLabels.push(labelText + ': ' + valText);
                    }
                });
            }

            $('#lxQuoteProductId').val(productId);
            $('#lxQuoteVariationId').val(varId);
            $('#lxQuoteVariationData').val(JSON.stringify(varData));

            $('#lxQuoteProductSummary .lx_bct_summary_name').text(prodName);
            if (varLabels.length > 0) {
                $('#lxQuoteProductSummary .lx_bct_summary_variant').text(varLabels.join(' | ')).show();
            } else {
                $('#lxQuoteProductSummary .lx_bct_summary_variant').text('').hide();
            }

            $error.addClass('d-none').text('');
            $success.addClass('d-none');
            $form.removeClass('d-none');
            $modal.modal('show');
        });

        var allowedEmailDomains = <?php
            echo wp_json_encode(
                function_exists('lx_woo_get_allowed_major_email_domains')
                    ? array_values(lx_woo_get_allowed_major_email_domains())
                    : ['gmail.com', 'yahoo.com', 'yahoo.com.vn', 'outlook.com', 'hotmail.com', 'live.com', 'icloud.com']
            );
        ?>;

        $form.on('submit', function(e) {
            e.preventDefault();
            $error.addClass('d-none').text('');

            var name  = $.trim($('#lxQuoteName').val());
            var phone = $.trim($('#lxQuotePhone').val());
            var email = $.trim($('#lxQuoteEmail').val()).toLowerCase();

            if (!name || name.length < 2) {
                $error.removeClass('d-none').text('Vui lòng nhập họ và tên hợp lệ.');
                $('#lxQuoteName').focus();
                return;
            }

            var cleanPhone = phone.replace(/[^0-9\+]/g, '');
            if (!/^(0|\+84)(3|5|7|8|9)[0-9]{8}$/.test(cleanPhone)) {
                $error.removeClass('d-none').text('Số điện thoại không hợp lệ. Vui lòng nhập đúng số điện thoại Việt Nam (ví dụ: 0987654321).');
                $('#lxQuotePhone').focus();
                return;
            }
            var normPhone = cleanPhone.indexOf('+84') === 0 ? '0' + cleanPhone.slice(3) : cleanPhone;
            if (/(\d)\1{6,}/.test(normPhone)) {
                $error.removeClass('d-none').text('Số điện thoại chứa quá nhiều chữ số lặp giống nhau.');
                $('#lxQuotePhone').focus();
                return;
            }

            var emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(email)) {
                $error.removeClass('d-none').text('Địa chỉ Email không hợp lệ. Vui lòng kiểm tra lại.');
                $('#lxQuoteEmail').focus();
                return;
            }
            var emailDomain = email.split('@')[1] || '';
            if (allowedEmailDomains.indexOf(emailDomain) === -1) {
                $error.removeClass('d-none').text('Vui lòng sử dụng Email từ các nhà cung cấp phổ biến (Gmail, Outlook, Yahoo, iCloud...).');
                $('#lxQuoteEmail').focus();
                return;
            }

            $submit.prop('disabled', true);
            $submit.find('.lx_btn_text').addClass('d-none');
            $submit.find('.lx_btn_loading').removeClass('d-none');

            $.ajax({
                url: <?php echo wp_json_encode($ajax_url); ?>,
                type: 'POST',
                dataType: 'json',
                data: $form.serialize(),
                success: function(res) {
                    if (res && res.success) {
                        $form.addClass('d-none');
                        $success.find('.lx_bct_success_msg').text(res.data && res.data.message ? res.data.message : 'Đã gửi yêu cầu thành công! Bảng báo giá chi tiết đã được gửi qua Email của bạn.');
                        $success.removeClass('d-none');
                        $('#lxQuoteName, #lxQuotePhone, #lxQuoteEmail').val('');
                    } else {
                        var msg = (res && res.data && res.data.message) ? res.data.message : 'Không thể gửi yêu cầu lúc này. Vui lòng thử lại.';
                        $error.removeClass('d-none').text(msg);
                    }
                },
                error: function() {
                    $error.removeClass('d-none').text('Lỗi kết nối máy chủ. Vui lòng thử lại sau.');
                },
                complete: function() {
                    $submit.prop('disabled', false);
                    $submit.find('.lx_btn_text').removeClass('d-none');
                    $submit.find('.lx_btn_loading').addClass('d-none');
                }
            });
        });
    });
    </script>
    <?php
}

/**
 * 3. CHẶN 100% EMAIL WOOCOMMERCE MẶC ĐỊNH GỬI CHO KHÁCH HÀNG
 * (Vẫn giữ nguyên WC_Email_New_Order gửi cho Admin)
 */
$lx_bct_customer_email_ids = [
    'customer_on_hold_order',
    'customer_processing_order',
    'customer_completed_order',
    'customer_invoice',
    'customer_note',
    'customer_refunded_order',
    'customer_new_account',
    'customer_reset_password',
];

foreach ($lx_bct_customer_email_ids as $lx_bct_email_id) {
    add_filter('woocommerce_email_recipient_' . $lx_bct_email_id, 'lx_bct_block_customer_email_recipient', 999, 2);
    add_filter('woocommerce_email_enabled_' . $lx_bct_email_id, 'lx_bct_disable_customer_email', 999, 2);
}

function lx_bct_block_customer_email_recipient($recipient, $object = null)
{
    if (lx_woo_is_not_declared_bct_mode()) {
        return '';
    }
    return $recipient;
}

function lx_bct_disable_customer_email($enabled, $object = null)
{
    if (lx_woo_is_not_declared_bct_mode()) {
        return false;
    }
    return $enabled;
}

/**
 * 4. XỬ LÝ AJAX TẠO ĐƠN HÀNG NGẦM & GỬI EMAIL BÁO GIÁ KÈM VIETQR
 */
add_action('wp_ajax_lx_submit_quote', 'lx_bct_ajax_submit_quote');
add_action('wp_ajax_nopriv_lx_submit_quote', 'lx_bct_ajax_submit_quote');

function lx_bct_ajax_submit_quote()
{
    if (!lx_woo_is_not_declared_bct_mode()) {
        wp_send_json_error(['message' => __('Chức năng báo giá hiện không khả dụng.', 'lx-landing')]);
    }

    check_ajax_referer('lx_submit_quote_nonce', 'nonce');

    $name           = isset($_POST['quote_name']) ? sanitize_text_field(wp_unslash($_POST['quote_name'])) : '';
    $phone          = isset($_POST['quote_phone']) ? sanitize_text_field(wp_unslash($_POST['quote_phone'])) : '';
    $email          = isset($_POST['quote_email']) ? sanitize_email(wp_unslash($_POST['quote_email'])) : '';
    $product_id     = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
    $variation_id   = isset($_POST['variation_id']) ? absint($_POST['variation_id']) : 0;
    $variation_raw  = isset($_POST['variation_data']) ? wp_unslash($_POST['variation_data']) : '{}';

    if ($name === '' || mb_strlen($name, 'UTF-8') < 2) {
        wp_send_json_error(['message' => __('Vui lòng nhập họ và tên hợp lệ.', 'lx-landing')]);
    }

    // 1. Validate số điện thoại chuẩn Việt Nam + chặn số rác/ảo
    $normalized_phone = function_exists('lx_woo_normalize_vn_phone')
        ? lx_woo_normalize_vn_phone($phone)
        : preg_replace('/[^0-9]/', '', $phone);

    // Chống spam (Honeypot, thời gian submit quá nhanh, Rate-Limit IP/SĐT)
    if (function_exists('lx_woo_check_lead_anti_spam')) {
        $spam_check = lx_woo_check_lead_anti_spam($normalized_phone);
        if (!empty($spam_check['blocked'])) {
            wp_send_json_error(['message' => $spam_check['error']]);
        }
    }

    // Chặn gửi liên tiếp trong vòng 3 phút (theo IP và SĐT)
    $client_ip     = function_exists('lx_woo_get_lead_client_ip')
        ? lx_woo_get_lead_client_ip()
        : (isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '0.0.0.0');
    $cd_ip_key     = 'lx_bct_cd_ip_' . md5($client_ip);
    $cd_phone_key  = 'lx_bct_cd_ph_' . md5($normalized_phone !== '' ? $normalized_phone : $phone);
    $cd_until      = max((int) get_transient($cd_ip_key), (int) get_transient($cd_phone_key));
    if ($cd_until > time()) {
        $wait_sec = $cd_until - time();
        $wait_min = (int) ceil($wait_sec / 60);
        wp_send_json_error([
            'message' => __('Bạn vừa gửi yêu cầu báo giá. Vui lòng đợi khoảng ', 'lx-landing') . $wait_min . __(' phút nữa để gửi yêu cầu tiếp theo.', 'lx-landing'),
        ]);
    }

    if (function_exists('lx_woo_validate_vn_phone')) {
        $phone_check = lx_woo_validate_vn_phone($phone);
        if (empty($phone_check['valid'])) {
            wp_send_json_error(['message' => $phone_check['message']]);
        }
        $normalized_phone = $phone_check['normalized'];
    } else {
        $clean_phone = preg_replace('/[^0-9\+]/', '', $phone);
        if (!preg_match('/^(0|\+84)(3|5|7|8|9)[0-9]{8}$/', $clean_phone)) {
            wp_send_json_error(['message' => __('Số điện thoại không hợp lệ. Vui lòng nhập đúng số điện thoại Việt Nam (ví dụ: 0987654321).', 'lx-landing')]);
        }
    }

    if (function_exists('lx_woo_is_garbage_vn_phone')) {
        $garbage_msg = lx_woo_is_garbage_vn_phone($normalized_phone);
        if ($garbage_msg !== '') {
            wp_send_json_error(['message' => $garbage_msg]);
        }
    }

    if (function_exists('lx_woo_detect_vn_carrier') && lx_woo_detect_vn_carrier($normalized_phone) === '') {
        wp_send_json_error(['message' => __('Đầu số điện thoại không thuộc nhà mạng hợp lệ tại Việt Nam.', 'lx-landing')]);
    }

    // 2. Validate Email chuẩn các hãng lớn (chống email ảo / gõ nhầm tên miền)
    if (function_exists('lx_woo_validate_major_email')) {
        $email_check = lx_woo_validate_major_email($email);
        if (empty($email_check['valid'])) {
            wp_send_json_error(['message' => $email_check['message']]);
        }
        $email = $email_check['normalized'];
    } elseif (!is_email($email)) {
        wp_send_json_error(['message' => __('Địa chỉ Email không hợp lệ.', 'lx-landing')]);
    }

    $target_id = $variation_id > 0 ? $variation_id : $product_id;
    $product   = wc_get_product($target_id);
    if (!$product) {
        wp_send_json_error(['message' => __('Không tìm thấy thông tin sản phẩm.', 'lx-landing')]);
    }

    $parent_product = $variation_id > 0 ? wc_get_product($product_id) : $product;
    if (!$parent_product) {
        $parent_product = $product;
    }

    $decoded_vars         = json_decode($variation_raw, true);
    $variation_attributes = [];
    $variation_summary    = [];

    if (is_array($decoded_vars)) {
        foreach ($decoded_vars as $attr_key => $attr_val) {
            $clean_key = sanitize_text_field((string) $attr_key);
            $clean_val = sanitize_text_field((string) $attr_val);
            if ($clean_key !== '' && $clean_val !== '') {
                $variation_attributes[$clean_key] = $clean_val;
                $taxonomy_name = str_replace('attribute_', '', $clean_key);
                $label         = wc_attribute_label($taxonomy_name, $parent_product);
                $display_val   = $clean_val;
                if (taxonomy_exists($taxonomy_name)) {
                    $term = get_term_by('slug', $clean_val, $taxonomy_name);
                    if ($term && !is_wp_error($term)) {
                        $display_val = $term->name;
                    }
                }
                $variation_summary[] = $label . ': ' . $display_val;
            }
        }
    }

    // Tạo đơn hàng WooCommerce ngầm
    $order = wc_create_order();
    if (is_wp_error($order)) {
        wp_send_json_error(['message' => __('Không thể khởi tạo yêu cầu báo giá. Vui lòng thử lại.', 'lx-landing')]);
    }

    $item_args = [];
    if (!empty($variation_attributes)) {
        $item_args['variation'] = $variation_attributes;
    }
    $order->add_product($product, 1, $item_args);

    $order->set_created_via('quote_form');
    $order->set_billing_first_name($name);
    $order->set_billing_phone($normalized_phone !== '' ? $normalized_phone : $phone);
    $order->set_billing_email($email);
    $order->update_meta_data('_lx_is_quote_order', 'yes');
    if (function_exists('lx_woo_detect_vn_carrier')) {
        $carrier = lx_woo_detect_vn_carrier($normalized_phone);
        if ($carrier !== '') {
            $order->update_meta_data('_lx_phone_carrier', $carrier);
        }
    }
    if (!empty($variation_summary)) {
        $order->update_meta_data('_lx_quote_variation_summary', implode(' | ', $variation_summary));
    }

    $shipping_fee = 0.0;
    if (function_exists('lx_woo_is_shipping_enabled') && lx_woo_is_shipping_enabled() && function_exists('lx_woo_get_shipping_fee')) {
        $shipping_fee = (float) lx_woo_get_shipping_fee();
        if ($shipping_fee > 0 && class_exists('WC_Order_Item_Shipping')) {
            $shipping_item = new WC_Order_Item_Shipping();
            $shipping_item->set_method_title(__('Phí vận chuyển', 'lx-landing'));
            $shipping_item->set_method_id('lx_shipping');
            $shipping_item->set_total($shipping_fee);
            $order->add_item($shipping_item);
        }
    }

    $order->calculate_totals();
    $order->set_status('on-hold', __('Yêu cầu báo giá từ khách hàng (Không khai báo BCT).', 'lx-landing'));
    $order->save();

    $order_id = (int) $order->get_id();

    // Ghi nhận bộ đếm rate-limit & khóa gửi lại trong 3 phút
    if (function_exists('lx_woo_record_lead_rate_limit')) {
        lx_woo_record_lead_rate_limit($normalized_phone);
    }
    $cooldown_seconds = 3 * MINUTE_IN_SECONDS;
    $cooldown_until   = time() + $cooldown_seconds;
    set_transient($cd_ip_key, $cooldown_until, $cooldown_seconds);
    set_transient($cd_phone_key, $cooldown_until, $cooldown_seconds);

    // Kích hoạt email New Order gửi cho Admin
    if (function_exists('WC') && WC()->mailer()) {
        $emails = WC()->mailer()->get_emails();
        if (!empty($emails['WC_Email_New_Order'])) {
            $emails['WC_Email_New_Order']->trigger($order_id, $order);
        }
    }

    // Chuẩn bị dữ liệu & gửi Email Báo Giá HTML riêng kèm VietQR cho khách
    $company      = function_exists('lx_get_company_info') ? lx_get_company_info() : [];
    $brand_name   = !empty($company['name']) ? (string) $company['name'] : get_bloginfo('name');
    $product_name = (string) $parent_product->get_name();
    $unit_price   = (float) $product->get_price();
    $total_amount = (float) $order->get_total();
    if ($total_amount <= 0 && ($unit_price > 0 || $shipping_fee > 0)) {
        $total_amount = $unit_price + $shipping_fee;
    }

    $transfer_note = 'nhanbaogia ' . $order_id;
    $vietqr_url    = function_exists('lx_generate_vietqr_url')
        ? lx_generate_vietqr_url($total_amount, $transfer_note, 'compact2')
        : '';

    $quote_data = [
        'customer_name'     => $name,
        'product_name'      => $product_name,
        'variation_summary' => implode(' | ', $variation_summary),
        'unit_price'        => $unit_price,
        'shipping_fee'      => $shipping_fee,
        'total_amount'      => $total_amount,
        'transfer_note'     => $transfer_note,
        'vietqr_url'        => $vietqr_url,
        'company'           => $company,
        'brand_name'        => $brand_name,
    ];

    $template_path = get_stylesheet_directory() . '/template-parts/emails/quote-email.php';
    $email_body    = '';
    if (file_exists($template_path)) {
        ob_start();
        include $template_path;
        $email_body = ob_get_clean();
    }

    if ($email_body !== '') {
        $subject = __('Bảng báo giá chi tiết: ', 'lx-landing') . $product_name . ' - ' . $brand_name;
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        wp_mail($email, $subject, $email_body, $headers);
    }

    wp_send_json_success([
        'message' => __('Đã gửi yêu cầu thành công! Bảng báo giá chi tiết đã được gửi qua Email của bạn.', 'lx-landing'),
    ]);
}
