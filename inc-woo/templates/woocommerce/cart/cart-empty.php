<?php
/**
 * Empty Cart Page Template Override
 *
 * Standardized WooCommerce Master Framework for LX Landing Theme.
 *
 * @package LXLanding
 * @version 7.0.1
 */

defined('ABSPATH') || exit;

$shop_id  = wc_get_page_id('shop');
$shop_url = $shop_id > 0 ? apply_filters('woocommerce_return_to_shop_redirect', wc_get_page_permalink('shop')) : home_url('/shop/');
$btn_text = apply_filters('woocommerce_replace_empty_cart_button_text', __('Khám phá cửa hàng ngay', 'lx-landing'));
?>

<section class="lx_section lx_cart_section py-5">
    <div class="container">
        <div class="row justify-content-center lx_cart_empty_row">
            <div class="col-12 col-md-9 col-xl-7 text-center">
                <div class="lx_empty_cart_bento bg-white p-4 p-md-5 rounded-lg border shadow-sm">
                    <div class="lx_empty_icon mb-3">
                        <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
                    </div>

                    <h1 class="lx_empty_cart_title font-weight-bold mb-2">
                        <?php echo htmlspecialchars(__('Giỏ hàng của bạn đang trống', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                    </h1>

                    <p class="lx_empty_cart_desc text-muted mb-4">
                        <?php echo htmlspecialchars(__('Hãy khám phá thêm các sản phẩm tuyệt vời của chúng tôi để chọn được món đồ ưng ý nhất!', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                    </p>

                    <?php
                    /**
                     * Giữ nguyên hook chuẩn WooCommerce (hiển thị cả notice vừa xóa/khôi phục
                     * lẫn thông báo giỏ trống, đồng thời đảm bảo WooCommerce AJAX JS hoạt động).
                     */
                    do_action('woocommerce_cart_is_empty');
                    ?>

                    <?php if ($shop_id > 0) : ?>
                        <div class="return-to-shop mt-3">
                            <a class="btn btn-primary lx_btn lx_btn_primary font-weight-bold px-4 py-2 rounded-pill shadow-sm d-inline-flex align-items-center justify-content-center" href="<?php echo htmlspecialchars($shop_url, ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fa-solid fa-bag-shopping mr-2" aria-hidden="true"></i>
                                <span><?php echo htmlspecialchars((string) $btn_text, ENT_QUOTES, 'UTF-8'); ?></span>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>
