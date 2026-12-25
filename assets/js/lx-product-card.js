(function ($) {
    'use strict';

    var i18n = (window.lxKitPcardData && window.lxKitPcardData.i18n) ? window.lxKitPcardData.i18n : {};

    function pad2(n) {
        return n < 10 ? '0' + n : String(n);
    }

    function initCountdowns() {
        $('.lx-kit-fs-countdown').each(function () {
            var $wrap = $(this);
            if ($wrap.data('lxTimerInit')) {
                return;
            }
            $wrap.data('lxTimerInit', true);

            var endTime = parseInt($wrap.attr('data-endtime'), 10) || 0;
            if (!endTime) {
                return;
            }

            var $daysBox = $wrap.find('[data-unit="days"]');
            var $daysSep = $wrap.find('[data-sep="days"]');
            var $hoursBox = $wrap.find('[data-unit="hours"]');
            var $minsBox = $wrap.find('[data-unit="mins"]');
            var $secsBox = $wrap.find('[data-unit="secs"]');
            var intervalId = null;

            function tick() {
                var diff = endTime - Date.now();
                if (diff <= 0) {
                    $wrap.addClass('is-ended');
                    $wrap.find('.lx-kit-fs-countdown__boxes').html(
                        '<span class="lx-kit-fs-ended-text">' + (i18n.ended || 'Đã kết thúc') + '</span>'
                    );
                    if (intervalId) {
                        clearInterval(intervalId);
                    }
                    return;
                }

                var days = Math.floor(diff / 86400000);
                var hours = Math.floor((diff % 86400000) / 3600000);
                var mins = Math.floor((diff % 3600000) / 60000);
                var secs = Math.floor((diff % 60000) / 1000);

                if (days > 0) {
                    $daysBox.text(pad2(days)).show();
                    $daysSep.show();
                } else {
                    $daysBox.hide();
                    $daysSep.hide();
                }
                $hoursBox.text(pad2(hours));
                $minsBox.text(pad2(mins));
                $secsBox.text(pad2(secs));
            }

            tick();
            intervalId = setInterval(tick, 1000);
        });
    }

    function initCarouselNav() {
        $(document).on('click', '.lx-kit-pgrid-nav', function () {
            var $btn = $(this);
            var $outer = $btn.closest('.lx-kit-pgrid-outer');
            var track = $outer.find('.lx-kit-pgrid--carousel').get(0);
            if (!track) {
                return;
            }
            var step = Math.max(240, Math.floor(track.clientWidth * 0.8));
            var dir = $btn.hasClass('is-prev') ? -1 : 1;
            track.scrollBy({ left: dir * step, behavior: 'smooth' });
        });
    }

    function initAddToCart() {
        $(document).on('click', '.lx-kit-add-to-cart-btn', function (e) {
            e.preventDefault();

            var $btn = $(this);
            if ($btn.hasClass('is-loading')) {
                return;
            }

            var productId = parseInt($btn.attr('data-product-id'), 10) || 0;
            var qty = parseInt($btn.attr('data-quantity'), 10) || 1;
            if (!productId || !window.lxKitPcardData) {
                return;
            }

            var $label = $btn.find('.lx-kit-pcard__btn-label');
            var $cartLink = $btn.siblings('.lx-kit-pcard__cart-link');

            $btn.addClass('is-loading').removeClass('is-added');
            $label.text(i18n.adding || 'Đang thêm...');

            $.post(window.lxKitPcardData.ajaxUrl, {
                action: 'lx_kit_pcard_add_to_cart',
                nonce: window.lxKitPcardData.nonce,
                product_id: productId,
                quantity: qty
            }, function (res) {
                $btn.removeClass('is-loading');

                if (res && res.success) {
                    $btn.addClass('is-added');
                    $label.text(i18n.added || 'Đã thêm');
                    if ($cartLink.length) {
                        if (res.data && res.data.cart_url) {
                            $cartLink.attr('href', res.data.cart_url);
                        }
                        $cartLink.show();
                    }

                    if (res.data && res.data.fragments) {
                        $.each(res.data.fragments, function (selector, html) {
                            $(selector).replaceWith(html);
                        });
                        // Không truyền $btn để WooCommerce không chèn thêm link "Xem giỏ hàng" mặc định bị trùng
                        $(document.body).trigger('added_to_cart', [res.data.fragments, res.data.cart_hash || '']);
                    } else {
                        $(document.body).trigger('wc_fragment_refresh');
                    }
                    $btn.siblings('.added_to_cart').remove();

                    setTimeout(function () {
                        $btn.removeClass('is-added');
                        $label.text(i18n.add || 'Thêm vào giỏ');
                    }, 2200);
                } else {
                    $label.text(i18n.add || 'Thêm vào giỏ');
                    var errMsg = (res && res.data && res.data.message) ? res.data.message : (i18n.error || 'Không thể thêm vào giỏ.');
                    window.alert(errMsg);
                }
            }).fail(function () {
                $btn.removeClass('is-loading');
                $label.text(i18n.add || 'Thêm vào giỏ');
                window.alert(i18n.error || 'Không thể thêm vào giỏ.');
            });
        });
    }

    $(document).ready(function () {
        initCountdowns();
        initCarouselNav();
        initAddToCart();
    });
})(jQuery);
