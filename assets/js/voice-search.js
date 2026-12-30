(function ($) {
  'use strict';

  if (window.__lxVoiceSearchInit) {
    return;
  }
  window.__lxVoiceSearchInit = true;

  var SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;

  function resolveSpeechLang() {
    var htmlLang = (document.documentElement && document.documentElement.lang) ? String(document.documentElement.lang).trim() : '';
    if (!htmlLang) {
      return 'vi-VN';
    }
    var lower = htmlLang.toLowerCase();
    var shortCode = lower.split(/[-_]/)[0];
    var map = {
      vi: 'vi-VN',
      en: 'en-US',
      ja: 'ja-JP',
      ko: 'ko-KR',
      zh: 'zh-CN',
      fr: 'fr-FR',
      de: 'de-DE',
      th: 'th-TH',
      id: 'id-ID',
      ms: 'ms-MY'
    };
    if (htmlLang.indexOf('-') !== -1 && map[shortCode]) {
      return htmlLang.replace('_', '-');
    }
    return map[shortCode] || 'vi-VN';
  }

  function cleanTranscript(text) {
    return String(text || '')
      .replace(/[\s]+/g, ' ')
      .trim()
      .replace(/[.。,，!?]+$/u, '')
      .trim();
  }

  $(function () {
    if (!SpeechRecognition) {
      $('body').addClass('lx_voice_unsupported');
      return;
    }

    $('body').addClass('lx_voice_supported');

    var recognition = null;
    var activeBtn = null;
    var statusTimer = null;

    function clearStatus($host) {
      if (statusTimer) {
        clearTimeout(statusTimer);
        statusTimer = null;
      }
      if ($host && $host.length) {
        $host.find('.lx_voice_search_status').remove();
      } else {
        $('.lx_voice_search_status').remove();
      }
    }

    function resolveHost($form) {
      var $host = $form.closest('.lx_ai_cart_footer, .lx-chatbot-footer, .lx_search_dropdown, .lx_search_box, .lx_search_form, .lx_404_search_form');
      return $host.length ? $host : $form;
    }

    function showStatus($form, text, isError) {
      var $host = resolveHost($form);
      var isChatFooter = $host.is('.lx_ai_cart_footer, .lx-chatbot-footer');
      clearStatus($host);
      var $badge = $('<div class="lx_voice_search_status' + (isChatFooter ? ' lx_voice_search_status--top' : '') + (isError ? ' is-error' : '') + '" role="status" aria-live="polite"></div>');
      $badge.text(text);
      if (isChatFooter) {
        $form.before($badge);
      } else {
        $host.append($badge);
      }

      if (isError) {
        statusTimer = setTimeout(function () {
          $badge.fadeOut(200, function () {
            $(this).remove();
          });
        }, 3200);
      }
    }

    function stopListening(keepError) {
      if (activeBtn) {
        var $btn = $(activeBtn);
        var $form = $btn.closest('form');
        $btn.removeClass('is-listening').attr('aria-pressed', 'false');
        $form.removeClass('lx_is_voice_listening');
        if (!keepError) {
          clearStatus(resolveHost($form));
        }
        activeBtn = null;
      }
      if (recognition) {
        try {
          recognition.onresult = null;
          recognition.onerror = null;
          recognition.onend = null;
          recognition.stop();
        } catch (e) {}
        recognition = null;
      }
    }

    $(document).on('click', '.lx_voice_search_btn', function (e) {
      e.preventDefault();
      e.stopPropagation();

      var btn = this;
      var $btn = $(btn);
      var $form = $btn.closest('form');
      var $input = $form.find('input[name="s"], input[type="search"], input[type="text"], textarea').first();

      if (!$form.length || !$input.length || $input.prop('disabled')) {
        return;
      }

      // Toggle off if already listening on this button
      if (activeBtn === btn) {
        stopListening(false);
        return;
      }

      stopListening(false);

      if (!window.isSecureContext) {
        showStatus($form, 'Cần kết nối HTTPS để dùng tìm kiếm giọng nói.', true);
        return;
      }

      try {
        recognition = new SpeechRecognition();
      } catch (err) {
        showStatus($form, 'Trình duyệt không hỗ trợ nhận diện giọng nói.', true);
        return;
      }

      var isAiForm = $form.hasClass('lx_ai_cart_form') || $form.hasClass('lx-chatbot-form');
      activeBtn = btn;
      $btn.addClass('is-listening').attr('aria-pressed', 'true');
      $form.addClass('lx_is_voice_listening');
      $input.focus();
      showStatus($form, isAiForm ? 'Đang nghe... Hãy nói nhu cầu của bạn' : 'Đang nghe... Hãy nói từ khóa cần tìm', false);

      recognition.lang = resolveSpeechLang();
      recognition.interimResults = true;
      recognition.continuous = false;
      recognition.maxAlternatives = 1;

      var gotFinal = false;

      recognition.onresult = function (event) {
        if (!event || !event.results) {
          return;
        }
        var interim = '';
        var finalText = '';

        for (var i = event.resultIndex; i < event.results.length; i++) {
          var res = event.results[i];
          var transcript = (res[0] && res[0].transcript) ? res[0].transcript : '';
          if (res.isFinal) {
            finalText += transcript;
          } else {
            interim += transcript;
          }
        }

        var currentText = cleanTranscript(finalText || interim);
        if (currentText) {
          $input.val(currentText);
          if ($input.hasClass('lx_live_search_input') || isAiForm) {
            $input.trigger('input');
          }
        }

        if (finalText) {
          gotFinal = true;
          var cleanedFinal = cleanTranscript(finalText);
          $input.val(cleanedFinal);
          if (isAiForm) {
            $input.trigger('input');
          }

          if ($input.hasClass('lx_live_search_input') && $form.closest('.lx_woo_search_wrap, .lx_search_box').length) {
            $input.trigger('input');
            stopListening(false);
          } else if (isAiForm) {
            stopListening(false);
            if (cleanedFinal !== '') {
              setTimeout(function () {
                $form.trigger('submit');
              }, 220);
            }
          } else {
            stopListening(false);
            if (cleanedFinal !== '') {
              setTimeout(function () {
                $form[0].submit();
              }, 220);
            }
          }
        }
      };

      recognition.onerror = function (event) {
        var code = event && event.error ? event.error : '';
        var msg = 'Không nhận diện được giọng nói. Vui lòng thử lại.';
        if (code === 'not-allowed' || code === 'service-not-allowed') {
          msg = 'Vui lòng cấp quyền Micro cho trình duyệt để tìm bằng giọng nói.';
        } else if (code === 'no-speech') {
          msg = 'Không nghe thấy giọng nói, bạn vui lòng nói lại nhé.';
        } else if (code === 'audio-capture') {
          msg = 'Không tìm thấy thiết bị Micro.';
        } else if (code === 'network') {
          msg = 'Lỗi kết nối mạng khi nhận diện giọng nói.';
        }
        stopListening(true);
        showStatus($form, msg, true);
      };

      recognition.onend = function () {
        if (!gotFinal && activeBtn === btn) {
          stopListening(false);
        }
      };

      try {
        recognition.start();
      } catch (startErr) {
        stopListening(true);
        showStatus($form, 'Không thể khởi động Micro. Vui lòng thử lại.', true);
      }
    });
  });
})(jQuery);
