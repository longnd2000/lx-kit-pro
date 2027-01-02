(function ($) {
  'use strict';

  $(function () {

    // WooCommerce Search Toggle Logic
    $(document).on('click', '.lx_search_toggle', function(e) {
      e.preventDefault();
      var $dropdown = $(this).siblings('.lx_search_dropdown');
      $dropdown.toggleClass('is-active');
      if ($dropdown.hasClass('is-active')) {
        $dropdown.find('input[type="search"]').focus();
      }
    });

    $(document).on('click', function(e) {
      if (!$(e.target).closest('.lx_woo_search_wrap').length) {
        $('.lx_search_dropdown').removeClass('is-active');
      }
    });

    // Prevent form submission on Live Search Dropdown and Box
    $(document).on('submit', '.lx_woo_search_wrap form, .lx_search_box form', function(e) {
      e.preventDefault();
    });

    // Live AJAX Search Logic
    var searchTimeout = null;
    $(document).on('input', '.lx_live_search_input', function() {
      var $input = $(this);
      var query = $input.val().trim();
      var $resultsContainer = $input.closest('.lx_search_dropdown, .lx_search_box').find('.lx_search_results_container');
      
      clearTimeout(searchTimeout);
      
      if (query.length < 3) {
        $resultsContainer.fadeOut(200).html('');
        return;
      }
      
      searchTimeout = setTimeout(function() {
        $resultsContainer.fadeIn(200).html('<div class="lx_search_loading"><i class="fa-solid fa-spinner fa-spin"></i> Đang tìm kiếm...</div>');
        
        $.ajax({
          url: lxMainData.ajaxUrl,
          type: 'POST',
          data: {
            action: 'lx_ajax_search_products',
            query: query
          },
          success: function(response) {
            if (response.success && response.data.length > 0) {
              var html = '<ul class="lx_live_search_results">';
              $.each(response.data, function(index, item) {
                html += '<li>';
                html += '  <a href="' + item.url + '" class="lx_search_item_link">';
                html += '    <img src="' + item.image + '" alt="' + item.title + '" />';
                html += '    <div class="lx_search_info">';
                html += '      <span class="lx_search_title">' + item.title + '</span>';
                html += '      <span class="lx_search_price">' + item.price + '</span>';
                html += '    </div>';
                html += '  </a>';
                
                if (item.is_purchasable) {
                  var btnClass = 'lx_search_add_to_cart add_to_cart_button';
                  var btnUrl = '?add-to-cart=' + item.id;
                  
                  if (item.type === 'simple') {
                    btnClass += ' ajax_add_to_cart';
                  } else {
                    btnUrl = item.url;
                  }
                  
                  html += '  <a href="' + btnUrl + '" data-quantity="1" class="' + btnClass + '" data-product_id="' + item.id + '" aria-label="Thêm vào giỏ hàng" rel="nofollow"><i class="fa-solid fa-plus"></i></a>';
                }
                
                html += '</li>';
              });
              html += '</ul>';
              $resultsContainer.html(html);
            } else {
              $resultsContainer.html('<div class="lx_search_no_results">Không tìm thấy sản phẩm phù hợp.</div>');
            }
          },
          error: function() {
            $resultsContainer.html('<div class="lx_search_error">Lỗi truy vấn tìm kiếm.</div>');
          }
        });
      }, 300); // 300ms debounce
    });

    // Custom AJAX Add To Cart for Search Dropdown
    $(document).on('click', '.lx_search_add_to_cart.ajax_add_to_cart', function(e) {
      e.preventDefault();
      var $thisbutton = $(this);
      var product_id = $thisbutton.data('product_id');
      var quantity = $thisbutton.data('quantity') || 1;

      if (!product_id) return;

      $thisbutton.removeClass('added').addClass('loading');
      
      var data = {
        action: 'woocommerce_add_to_cart',
        product_id: product_id,
        product_sku: '',
        quantity: quantity
      };

      $(document.body).trigger('adding_to_cart', [$thisbutton, data]);

      var ajaxUrl = (typeof wc_add_to_cart_params !== 'undefined' && wc_add_to_cart_params.ajax_url) ? wc_add_to_cart_params.ajax_url : lxMainData.ajaxUrl;

      $.ajax({
        type: 'POST',
        url: ajaxUrl,
        data: data,
        success: function(response) {
          if (!response) {
            return;
          }

          if (response.error && response.product_url) {
            window.location = response.product_url;
            return;
          }

          $(document.body).trigger('added_to_cart', [response.fragments, response.cart_hash, $thisbutton]);
        },
        complete: function() {
          $thisbutton.removeClass('loading').addClass('added');
        }
      });
    });

    // AJAX Update Mini Cart Quantity
    $(document).on('click', '.lx_qty_btn', function(e) {
      if ($(this).closest('.lx_woo_cart_v1_wrap').length > 0) {
        return; // Let the widget handle its own cart logic
      }
      
      e.preventDefault();
      var $button = $(this);
      var $wrapper = $button.closest('.lx_mini_cart_qty_wrapper');
      var $input = $wrapper.find('.lx_qty_input');
      var currentVal = parseInt($input.val()) || 1;
      var newVal = currentVal;
      
      if ($button.hasClass('lx_qty_plus')) {
        newVal = currentVal + 1;
      } else if ($button.hasClass('lx_qty_minus')) {
        newVal = currentVal - 1;
      }
      
      if (newVal < 1) {
        return; // Prevent going below 1
      }
      
      var $item = $button.closest('.lx_mini_cart_item');
      var cartItemKey = $item.data('cart-item-key');
      
      if (!cartItemKey) {
        return;
      }
      
      // Disable buttons to prevent double click
      var $buttons = $wrapper.find('.lx_qty_btn');
      $buttons.prop('disabled', true);
      $input.css('opacity', '0.5');
      
      var $dropdown = $button.closest('.lx_mini_cart_dropdown');
      $dropdown.addClass('is-loading');
      
      $.ajax({
        url: lxMainData.ajaxUrl,
        type: 'POST',
        data: {
          action: 'lx_ajax_update_cart_qty',
          cart_item_key: cartItemKey,
          qty: newVal
        },
        success: function(response) {
          if (response && response.fragments) {
            $.each(response.fragments, function(selector, html) {
              $(selector).replaceWith(html);
            });
            $(document.body).trigger('wc_fragments_refreshed');
          }
        },
        complete: function() {
          $buttons.prop('disabled', false);
          $input.css('opacity', '1');
          $dropdown.removeClass('is-loading');
        }
      });
    });

    // 1. Account Details Tabs Logic (Removed, handled by separate endpoints now)

    // 3. Related Images Slider
    if ($('.lx_related_images_slider').length > 0) {
      $('.lx_related_images_slider').slick({
          slidesToShow: 4,
          slidesToScroll: 1,
          dots: false,
          arrows: true,
          infinite: true,
          autoplay: true,
          autoplaySpeed: 3000,
          prevArrow: '<button type="button" class="slick-prev"></button>',
          nextArrow: '<button type="button" class="slick-next"></button>',
          responsive: [
              {
                  breakpoint: 1200,
                  settings: {
                      slidesToShow: 3
                  }
              },
              {
                  breakpoint: 768,
                  settings: {
                      slidesToShow: 2
                  }
              },
              {
                  breakpoint: 480,
                  settings: {
                      slidesToShow: 1.3,
                      infinite: false
                  }
              }
          ]
      });
    }

    // 2. Product Gallery Slider
    if ($('.lx_product_gallery').length > 0) {
      const $mainSlider = $('.lx_main_slider');
      const $thumbSlider = $('.lx_thumb_slider');
      const hasThumbs = $thumbSlider.length > 0 && $thumbSlider.children().length > 0;

      $mainSlider.slick({
          slidesToShow: 1,
          slidesToScroll: 1,
          arrows: hasThumbs,
          prevArrow: hasThumbs ? $('.lx_prev') : null,
          nextArrow: hasThumbs ? $('.lx_next') : null,
          fade: true,
          asNavFor: hasThumbs ? '.lx_thumb_slider' : null,
          infinite: false
      });

      $('.lx_product_gallery').on('woocommerce_gallery_reset_slide_position', function() {
          var $slider = $(this).find('.lx_main_slider');
          if ($slider.length && $slider.hasClass('slick-initialized')) {
              var targetIndex = $slider.find('.lx_slide_video').length ? 1 : 0;
              $slider.slick('slickGoTo', targetIndex);
          }
      });

      if (hasThumbs) {
          $thumbSlider.slick({
              slidesToShow: 5,
              slidesToScroll: 1,
              asNavFor: '.lx_main_slider',
              dots: false,
              arrows: false,
              focusOnSelect: true,
              infinite: false,
              responsive: [
                  {
                      breakpoint: 768,
                      settings: {
                          slidesToShow: 3
                      }
                  },
                  {
                      breakpoint: 480,
                      settings: {
                          slidesToShow: 4
                      }
                  }
              ]
          });
      }

      // Custom Modal for Video and Magnifier
      const $galleryModal = $('.lx_gallery_custom_modal');
      const $galleryModalBody = $('.lx_gallery_custom_modal_body');

      function openGalleryModal(contentHtml) {
          $galleryModalBody.html(contentHtml);
          $galleryModal.fadeIn(200).css('display', 'flex');
          $('body').css('overflow', 'hidden');
      }

      function closeGalleryModal() {
          $galleryModal.fadeOut(200, function() {
              $galleryModalBody.empty();
              $('body').css('overflow', '');
          });
      }

      // 1. Video Play Button Click
      $(document).on('click', '.lx_gallery_play_btn', function(e) {
          e.preventDefault();
          e.stopPropagation();
          const iframeCode = $(this).closest('.lx_slide_video').data('iframe');

          if (iframeCode) {
              openGalleryModal(iframeCode);
              
              // Try to auto-play if it's YouTube/Vimeo
              const $iframe = $galleryModalBody.find('iframe');
              if ($iframe.length) {
                  let src = $iframe.attr('src') || '';
                  if (src.indexOf('youtube.com') > -1 || src.indexOf('vimeo.com') > -1) {
                      if (src.indexOf('?') > -1) {
                          src += '&autoplay=1'; // Popup can autoplay with sound usually, but if blocked, might need mute
                      } else {
                          src += '?autoplay=1';
                      }
                      $iframe.attr('src', src);
                  }
              }
          }
      });
      
      // 2. Close Modal
      $(document).on('click', '.lx_gallery_custom_modal_close, .lx_gallery_custom_modal_overlay', function(e) {
          e.preventDefault();
          closeGalleryModal();
      });
    }

    // 3. Custom WooCommerce Shop Product Filter Drawer
    function lxOpenFilterDrawer() {
      const $drawer = $('.lx_shop_filter_drawer, .lx_filter_drawer');
      $drawer.addClass('is-open');
      $('.lx_filter_backdrop').addClass('is-open');
      $('.lx_filter_toggle_btn').attr('aria-expanded', 'true');
      $('body').addClass('is-menu-open');
      const $firstInput = $drawer.find('.lx_filter_drawer_close').first();
      if ($firstInput.length) {
        setTimeout(() => $firstInput.trigger('focus'), 60);
      }
    }

    function lxCloseFilterDrawer() {
      const $drawer = $('.lx_shop_filter_drawer, .lx_filter_drawer');
      if (!$drawer.hasClass('is-open')) return;
      $drawer.removeClass('is-open');
      $('.lx_filter_backdrop').removeClass('is-open');
      $('.lx_filter_toggle_btn').attr('aria-expanded', 'false');
      $('body').removeClass('is-menu-open');
    }

    $(document).on('click', '.lx_filter_toggle_btn', function(e) {
      e.preventDefault();
      lxOpenFilterDrawer();
    });

    $(document).on('click', '.lx_filter_drawer_close, .lx_filter_backdrop', function(e) {
      e.preventDefault();
      lxCloseFilterDrawer();
    });

    $(document).on('keydown', function(e) {
      if (e.key === 'Escape') {
        lxCloseFilterDrawer();
      }
    });

    // Price input thousand-separator helpers (e.g. 1000000 -> 1.000.000)
    function lxPriceRawDigits(val) {
      return String(val || '').replace(/[^\d]/g, '').replace(/^0+(?=\d)/, '');
    }

    function lxFormatPriceInput(val) {
      const digits = lxPriceRawDigits(val);
      if (!digits) return '';
      return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    // Price preset quick-select buttons & checked state styling
    $(document).on('click', '.lx_price_preset_btn', function() {
      const $btn = $(this);
      const $form = $btn.closest('.lx_filter_form');
      const min = $btn.attr('data-min') || '';
      const max = $btn.attr('data-max') || '';
      $form.find('.lx_price_preset_btn').removeClass('active');
      $btn.addClass('active');
      $form.find('#lx_min_price_input').val(lxFormatPriceInput(min));
      $form.find('#lx_max_price_input').val(lxFormatPriceInput(max));
    });

    $(document).on('input', '#lx_min_price_input, #lx_max_price_input', function() {
      const $input = $(this);
      const formatted = lxFormatPriceInput($input.val());
      if ($input.val() !== formatted) {
        $input.val(formatted);
      }

      const $form = $input.closest('.lx_filter_form');
      const minVal = lxPriceRawDigits($form.find('#lx_min_price_input').val());
      const maxVal = lxPriceRawDigits($form.find('#lx_max_price_input').val());
      $form.find('.lx_price_preset_btn').each(function() {
        const $p = $(this);
        const match = (($p.attr('data-min') || '') === minVal) && (($p.attr('data-max') || '') === maxVal);
        $p.toggleClass('active', match);
      });
    });

    $(document).on('change', '.lx_cat_radio_label input', function() {
      const $input = $(this);
      if ($input.attr('type') === 'radio') {
        const name = $input.attr('name');
        $input.closest('.lx_filter_group').find('input[name="' + name + '"]').each(function() {
          $(this).closest('.lx_cat_radio_label').toggleClass('is-checked', this.checked);
        });
      } else {
        $input.closest('.lx_cat_radio_label').toggleClass('is-checked', this.checked);
      }
    });

    // Keep URLs clean on filter form submit (strip thousand-separator dots & disable empty inputs)
    $(document).on('submit', '.lx_filter_form', function() {
      const $form = $(this);
      $form.find('input[name="min_price"], input[name="max_price"]').each(function() {
        const digits = lxPriceRawDigits($(this).val());
        if (!digits || Number(digits) <= 0) {
          $(this).prop('disabled', true);
        } else {
          $(this).val(digits);
        }
      });
      $form.find('input[name="key"]').each(function() {
        if (($(this).val() || '').trim() === '') {
          $(this).prop('disabled', true);
        }
      });
      $form.find('input[type="radio"]:checked').each(function() {
        if ($(this).val() === '') {
          $(this).prop('disabled', true);
        }
      });
    });

    // Dual Price Slider Sync Logic
    const $minSlider = $('.lx_price_min_slider');
    const $maxSlider = $('.lx_price_max_slider');
    const $minInput = $('#lx_min_price_input');
    const $maxInput = $('#lx_max_price_input');
    const $track = $('.lx_price_slider_track');

    if ($minSlider.length && $maxSlider.length) {
      const minVal = parseInt($minSlider.attr('min')) || 0;
      const maxVal = parseInt($maxSlider.attr('max')) || 1000000;

      function setTrack() {
        const val1 = parseInt($minSlider.val());
        const val2 = parseInt($maxSlider.val());
        const percent1 = ((val1 - minVal) / (maxVal - minVal)) * 100;
        const percent2 = ((val2 - minVal) / (maxVal - minVal)) * 100;
        $track.css({
          left: percent1 + '%',
          width: (percent2 - percent1) + '%'
        });
      }

      function updateMin() {
        let val1 = parseInt($minSlider.val());
        let val2 = parseInt($maxSlider.val());
        if (val1 > val2 - 1000) {
          $minSlider.val(val2 - 1000);
          val1 = val2 - 1000;
        }
        $minInput.val(val1);
        setTrack();
      }

      function updateMax() {
        let val1 = parseInt($minSlider.val());
        let val2 = parseInt($maxSlider.val());
        if (val2 < val1 + 1000) {
          $maxSlider.val(val1 + 1000);
          val2 = val1 + 1000;
        }
        $maxInput.val(val2);
        setTrack();
      }

      $minSlider.on('input', updateMin);
      $maxSlider.on('input', updateMax);

      $minInput.on('change input', function() {
        let val = parseInt($(this).val());
        if (isNaN(val)) return;
        if (val < minVal) val = minVal;
        let maxValSelected = parseInt($maxSlider.val());
        if (val > maxValSelected - 1000) val = maxValSelected - 1000;
        $minSlider.val(val);
        setTrack();
      });

      $maxInput.on('change input', function() {
        let val = parseInt($(this).val());
        if (isNaN(val)) return;
        if (val > maxVal) val = maxVal;
        let minValSelected = parseInt($minSlider.val());
        if (val < minValSelected + 1000) val = minValSelected + 1000;
        $maxSlider.val(val);
        setTrack();
      });

      // Initial track rendering
      setTrack();
    }
    // 4. Clean up empty filter inputs before form submit
    $(document).on('submit', '.lx_filter_form', function() {
      $(this).find('input, select').each(function() {
        var $input = $(this);
        // Remove empty inputs so they don't appear in URL
        if (!$input.val() || $input.val() === '') {
          $input.attr('disabled', true);
        }
      });
    });

    // 5. Detailed Description Read More/Collapse Toggle (Multi-instance support)
    var collapsedHeight = 700; // must match SCSS max-height

    function checkAllDescHeights() {
      $('.lx_description_collapse_wrapper').each(function() {
        var $wrapper = $(this);
        var $btnWrap = $wrapper.siblings('.lx_description_toggle_btn_wrap');
        if ($btnWrap.length === 0) {
          $btnWrap = $wrapper.find('.lx_description_toggle_btn_wrap');
        }
        var $descContent = $wrapper.find('.lx_description_content');
        if ($descContent.length > 0) {
          var scrollHeight = $descContent[0].scrollHeight;
          if (scrollHeight <= collapsedHeight) {
            $btnWrap.hide();
            $wrapper.css('max-height', 'none');
            $wrapper.find('.lx_description_fade_overlay').hide();
          } else {
            $btnWrap.show();
            if (!$wrapper.hasClass('expanded')) {
              $wrapper.css('max-height', collapsedHeight + 'px');
              $wrapper.find('.lx_description_fade_overlay').show();
            }
          }
        }
      });
    }

    if ($('.lx_description_collapse_wrapper').length > 0) {
      checkAllDescHeights();
      $(window).on('resize.lxDesc', checkAllDescHeights);

      $(document).on('click', '.lx_description_toggle_btn', function(e) {
        e.preventDefault();
        var $btn = $(this);
        var $btnWrap = $btn.closest('.lx_description_toggle_btn_wrap');
        var $wrapper = $btnWrap.siblings('.lx_description_collapse_wrapper');
        if ($wrapper.length === 0) {
          $wrapper = $btnWrap.closest('.lx_tab_content_pane').find('.lx_description_collapse_wrapper');
        }
        if ($wrapper.length === 0) {
          $wrapper = $btnWrap.closest('.lx_single_product_section_inner').find('.lx_description_collapse_wrapper');
        }

        var $descContent = $wrapper.find('.lx_description_content');
        if ($wrapper.length === 0 || $descContent.length === 0) return;

        var isExpanded = $wrapper.hasClass('expanded');
        var readMoreText = $btn.attr('data-readmore') || 'Xem thêm';
        var readLessText = $btn.attr('data-readless') || 'Rút gọn';
        var $icon = $btn.find('i');
        var $text = $btn.find('span');

        if (isExpanded) {
          $wrapper.removeClass('expanded');
          $wrapper.css('max-height', collapsedHeight + 'px');
          $wrapper.find('.lx_description_fade_overlay').show();
          $text.text(readMoreText);
          if ($icon.length) {
            $icon.attr('class', 'fa-solid fa-chevron-down');
          }

          var $target = $wrapper.closest('.lx_single_product_section_inner');
          if ($target.length > 0) {
            $('html, body').animate({
              scrollTop: $target.offset().top - 100
            }, 400);
          }
        } else {
          $wrapper.addClass('expanded');
          var scrollHeight = $descContent[0].scrollHeight;
          $wrapper.css('max-height', scrollHeight + 'px');
          $wrapper.find('.lx_description_fade_overlay').hide();
          $text.text(readLessText);
          if ($icon.length) {
            $icon.attr('class', 'fa-solid fa-chevron-up');
          }
        }
      });

      $(document).on('transitionend webkitTransitionEnd oTransitionEnd', '.lx_description_collapse_wrapper', function() {
        var $wrapper = $(this);
        if ($wrapper.hasClass('expanded')) {
          $wrapper.css('max-height', 'none');
        }
      });
    }

    // ── WooCommerce Invoice Toggle ──────────────────────────────────────────
    function toggleCheckoutInvoiceFields() {
      var $checkbox = $('#billing_lx_invoice_enable');
      var $form = $('form.checkout');
      var $fields = $('#billing_lx_company_name_field, #billing_lx_tax_code_field, #billing_lx_company_address_field, #billing_lx_company_email_field, #billing_lx_company_phone_field');
      
      if ($checkbox.length && $form.length) {
        if ($checkbox.is(':checked')) {
          $form.addClass('lx-show-invoice-fields');
          $fields.addClass('validate-required');
          $fields.find('input').prop('required', true);
        } else {
          $form.removeClass('lx-show-invoice-fields');
          $fields.removeClass('validate-required woocommerce-invalid woocommerce-invalid-required-field');
          $fields.find('input').prop('required', false);
          $fields.find('.checkout-inline-error-message, .error, label.error, span.error').remove();
        }
      }
    }

    $(document.body).on('change', '#billing_lx_invoice_enable', function() {
      toggleCheckoutInvoiceFields();
    });

    $(document.body).on('updated_checkout', function() {
      toggleCheckoutInvoiceFields();
    });

    setTimeout(toggleCheckoutInvoiceFields, 300);

    // 6. Auto-update Cart Page on Quantity Change
    var autoUpdateCartTimeout;
    
    function triggerCartUpdate($form) {
      var $btn = $form.find('button[name="update_cart"]');
      if ($btn.length) {
        $btn.prop('disabled', false);
        clearTimeout(autoUpdateCartTimeout);
        autoUpdateCartTimeout = setTimeout(function() {
          $btn.trigger('click');
        }, 600);
      }
    }

    $(document.body).on('change', 'form.woocommerce-cart-form .qty', function() {
      triggerCartUpdate($(this).closest('form.woocommerce-cart-form'));
    });

    $(document.body).on('click', 'form.woocommerce-cart-form .plus, form.woocommerce-cart-form .minus, form.woocommerce-cart-form .lx_qty_plus, form.woocommerce-cart-form .lx_qty_minus', function() {
      triggerCartUpdate($(this).closest('form.woocommerce-cart-form'));
    });

    // 8. Email Verification in My Account
    var $verifyBanner = $('#lx_email_verify_banner');
    var $verifyPopup = $('#lx_email_verify_popup');
    var $btnTriggerVerify = $('#lx_btn_trigger_verify');
    var $btnCloseVerify = $('#lx_btn_close_verify');
    var $btnSubmitVerify = $('#lx_btn_submit_verify');
    var $btnResendVerify = $('#lx_btn_resend_verify');
    var $verifyErrorMsg = $('#lx_verify_error_msg');
    var $inputsWrap = $('#lx_verify_inputs_wrap');
    var $digits = $inputsWrap.find('.lx-verify-digit');
    
    if ($verifyBanner.length) {
        var ajaxurl = '/wp-admin/admin-ajax.php'; 
        if (typeof wc_add_to_cart_params !== 'undefined') {
            ajaxurl = wc_add_to_cart_params.ajax_url;
        }

        var verifyTimer = null;
        var $countdownWrap = $('#lx_verify_countdown_wrap');
        var $countdownText = $('#lx_verify_countdown_text');
        var $resendWrap = $('#lx_verify_resend_wrap');

        function stopVerifyCountdown() {
            if (verifyTimer) {
                clearInterval(verifyTimer);
                verifyTimer = null;
            }
        }

        function startVerifyCountdown() {
            stopVerifyCountdown();
            var remaining = 60;
            $digits.prop('disabled', false).val('').removeClass('has-value');
            $btnSubmitVerify.prop('disabled', true).text('Xác minh');
            $verifyErrorMsg.hide();
            $resendWrap.hide();
            $countdownWrap.removeClass('is-expired').show();
            $countdownText.html('Mã có hiệu lực trong <strong id="lx_verify_countdown_sec">' + remaining + 's</strong>');

            verifyTimer = setInterval(function() {
                remaining--;
                if (remaining > 0) {
                    $('#lx_verify_countdown_sec').text(remaining + 's');
                } else {
                    stopVerifyCountdown();
                    $digits.prop('disabled', true);
                    $btnSubmitVerify.prop('disabled', true);
                    $countdownWrap.addClass('is-expired');
                    $countdownText.text('Mã đã hết hạn. Vui lòng gửi lại mã mới.');
                    $resendWrap.fadeIn(200);
                }
            }, 1000);
        }

        // Send Email Code
        function sendVerifyEmail(resend) {
            var $btn = resend ? $btnResendVerify : $btnTriggerVerify;
            var originalText = $btn.text();
            
            if (resend) {
                $btn.addClass('disabled').text('Đang gửi...');
            } else {
                $btn.prop('disabled', true).text('Đang xử lý...');
            }
            $verifyErrorMsg.hide();

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: { action: 'lx_send_verify_code' },
                success: function(response) {
                    if (response.success) {
                        if (response.data && response.data.message && response.data.message.includes('Localhost Mode')) {
                            alert(response.data.message);
                        }
                        if (resend) {
                            $btn.removeClass('disabled').text(originalText);
                        } else {
                            $btn.prop('disabled', false).text(originalText);
                            $verifyPopup.fadeIn(300);
                        }
                        startVerifyCountdown();
                        setTimeout(function() { $digits.first().focus(); }, 100);
                    } else {
                        if (resend) {
                            $btn.removeClass('disabled').text(originalText);
                        } else {
                            $btn.prop('disabled', false).text(originalText);
                        }
                        alert(response.data.message || 'Lỗi khi gửi thư. Vui lòng thử lại.');
                    }
                },
                error: function() {
                    if (resend) {
                        $btn.removeClass('disabled').text(originalText);
                    } else {
                        $btn.prop('disabled', false).text(originalText);
                    }
                    alert('Lỗi kết nối. Vui lòng thử lại sau.');
                }
            });
        }

        $btnTriggerVerify.on('click', function() {
            sendVerifyEmail(false);
        });

        $btnResendVerify.on('click', function(e) {
            e.preventDefault();
            if (!$(this).hasClass('disabled')) {
                sendVerifyEmail(true);
            }
        });

        $btnCloseVerify.on('click', function() {
            stopVerifyCountdown();
            $verifyPopup.fadeOut(200);
            $digits.prop('disabled', false).val('').removeClass('has-value');
            $verifyErrorMsg.hide();
            $btnSubmitVerify.prop('disabled', true);
        });

        // 6 Digit UX
        $digits.on('input', function() {
            var val = $(this).val();
            if (val.match(/[^0-9]/)) {
                $(this).val(val.replace(/[^0-9]/g, ''));
                return;
            }
            if (val !== '') {
                $(this).addClass('has-value');
                $(this).next('.lx-verify-digit').focus();
            } else {
                $(this).removeClass('has-value');
            }
            checkInputsFilled();
        });

        $digits.on('keydown', function(e) {
            if (e.key === 'Backspace' && $(this).val() === '') {
                $(this).prev('.lx-verify-digit').focus();
            }
        });

        $digits.on('paste', function(e) {
            e.preventDefault();
            var pastedData = e.originalEvent.clipboardData.getData('text').replace(/[^0-9]/g, '');
            if (pastedData) {
                var chars = pastedData.split('');
                $digits.each(function(i) {
                    if (chars[i]) {
                        $(this).val(chars[i]).addClass('has-value');
                    }
                });
                var lastIndex = Math.min(chars.length, 6) - 1;
                $digits.eq(lastIndex).focus();
                checkInputsFilled();
            }
        });

        function checkInputsFilled() {
            var filled = 0;
            $digits.each(function() {
                if ($(this).val() !== '') filled++;
            });
            $btnSubmitVerify.prop('disabled', filled !== 6);
        }

        // Submit Verify
        function submitVerifyCode() {
            var code = '';
            $digits.each(function() { code += $(this).val(); });
            
            if (code.length !== 6) return;
            
            $btnSubmitVerify.prop('disabled', true).text('Đang xác minh...');
            $verifyErrorMsg.hide();

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'lx_check_verify_code',
                    code: code
                },
                success: function(response) {
                    if (response.success) {
                        stopVerifyCountdown();
                        $verifyPopup.fadeOut(300, function() {
                            $verifyBanner.slideUp(300);
                        });
                        alert('Xác thực email thành công!');
                    } else {
                        $verifyErrorMsg.text(response.data.message || 'Mã không hợp lệ.').show();
                        $btnSubmitVerify.prop('disabled', false).text('Xác minh');
                        $digits.val('').removeClass('has-value').first().focus();
                    }
                },
                error: function() {
                    $verifyErrorMsg.text('Lỗi kết nối. Vui lòng thử lại.').show();
                    $btnSubmitVerify.prop('disabled', false).text('Xác minh');
                }
            });
        }

        $btnSubmitVerify.on('click', function() {
            submitVerifyCode();
        });
    }

    // 6. Single Product Custom Tabs Switching
    $(document).on('click', '.lx_tab_title_item', function() {
        var $this = $(this);
        if ($this.hasClass('active')) return;

        var tabId = $this.attr('data-tab');
        var $wrapper = $this.closest('.lx_tabs_wrapper');

        // Update active nav item
        $wrapper.find('.lx_tab_title_item').removeClass('active');
        $this.addClass('active');

        // Show the active content pane, hide others
        $wrapper.find('.lx_tab_content_pane').removeClass('active');
        $wrapper.find('#' + tabId).addClass('active');

        // Re-evaluate description collapse wrapper height for active tab
        setTimeout(function() {
            if (typeof checkAllDescHeights === 'function') {
                checkAllDescHeights();
            }
        }, 50);
    });

    // 7. Single Product Tabs Horizontal Scroll Navigation Arrows
    function updateTabArrows() {
      $('.lx_tabs_nav_wrapper').each(function() {
        var $wrapper = $(this);
        var $nav = $wrapper.find('.lx_tabs_nav');
        var $prevBtn = $wrapper.find('.lx_tab_nav_arrow.prev');
        var $nextBtn = $wrapper.find('.lx_tab_nav_arrow.next');
        
        if ($nav.length === 0) return;
        
        var navEl = $nav[0];
        var scrollWidth = navEl.scrollWidth;
        var clientWidth = navEl.clientWidth;
        var scrollLeft = navEl.scrollLeft;
        
        if (scrollWidth > clientWidth + 5) {
          $wrapper.addClass('has-arrows');
          
          if (scrollLeft > 5) {
            $prevBtn.fadeIn(150);
          } else {
            $prevBtn.fadeOut(150);
          }
          
          if (scrollLeft + clientWidth < scrollWidth - 5) {
            $nextBtn.fadeIn(150);
          } else {
            $nextBtn.fadeOut(150);
          }
        } else {
          $wrapper.removeClass('has-arrows');
          $prevBtn.fadeOut(150);
          $nextBtn.fadeOut(150);
        }
      });
    }

    // Trigger update on page load and window resize
    setTimeout(updateTabArrows, 100);
    $(window).on('resize.lxTabs', updateTabArrows);

    // Trigger update on horizontal scrolling (using capture phase for delegation)
    document.addEventListener('scroll', function(e) {
      if (e.target && e.target.classList && e.target.classList.contains('lx_tabs_nav')) {
        updateTabArrows();
      }
    }, true);

    // Arrow click handlers
    $(document).on('click', '.lx_tab_nav_arrow.next', function(e) {
      e.preventDefault();
      var $nav = $(this).siblings('.lx_tabs_nav');
      if ($nav.length > 0) {
        $nav.animate({ scrollLeft: '+=150' }, 200, function() {
          updateTabArrows();
        });
      }
    });

    $(document).on('click', '.lx_tab_nav_arrow.prev', function(e) {
      e.preventDefault();
      var $nav = $(this).siblings('.lx_tabs_nav');
      if ($nav.length > 0) {
        $nav.animate({ scrollLeft: '-=150' }, 200, function() {
          updateTabArrows();
        });
      }
    });

    // Smooth scroll for B2B buttons / anchor links pointing to content
    $(document).on('click', 'a[href^="#"]', function(e) {
      if (!$('body').hasClass('single-product')) {
        return;
      }
      
      var targetId = $(this).attr('href');
      if (targetId && targetId !== '#') {
        try {
          var $target = $(targetId);
          
          // If targeting #content or #lx-detailed-description, redirect to the description section
          // because header.php already has <main id="content"> at the top of the page.
          if (targetId === '#content' || targetId === '#lx-detailed-description') {
            $target = $('.lx_product_detailed_description');
          }
          
          if ($target.length > 0) {
            e.preventDefault();
            
            // Auto-expand the description if collapsed
            var $wrapper = $target.find('.lx_description_collapse_wrapper');
            var $btn = $target.find('.lx_description_toggle_btn');
            if ($wrapper.length > 0 && !$wrapper.hasClass('expanded') && $btn.length > 0) {
              $btn.trigger('click');
            }
            
            $('html, body').animate({
              scrollTop: $target.offset().top - 100
            }, 500);
          }
        } catch (err) {
          console.error('Invalid selector:', targetId, err);
        }
      }
    });

    // Sync product title height per row so prices align horizontally
    function lxSyncProductTitleHeights() {
      if (typeof $.fn.matchHeight === 'function') {
        $('ul.products').each(function() {
          $(this).find('li.product .woocommerce-loop-product__title').matchHeight({
            byRow: true,
            property: 'min-height'
          });
        });
      }
    }

    lxSyncProductTitleHeights();
    $(window).on('load', lxSyncProductTitleHeights);
    $(document).ajaxComplete(function() {
      setTimeout(lxSyncProductTitleHeights, 50);
    });

  });
})(jQuery);
