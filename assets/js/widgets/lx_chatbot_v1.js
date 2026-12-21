(function($) {
    var custom_lx_chatbot_v1 = function($scope, $) {
        var $wrapper = $scope.find('.lx-chatbot-container-wrapper');
        if (!$wrapper.length) return;

        var $toggle = $wrapper.find('.lx-chatbot-toggle');
        var $window = $wrapper.find('.lx-chatbot-window');
        var $messages = $wrapper.find('.lx-chatbot-messages');
        var $form = $wrapper.find('.lx-chatbot-form');
        var $input = $wrapper.find('.lx-chatbot-input');
        var $voiceBtn = $wrapper.find('.lx_voice_search_btn');
        var $btnSubmit = $wrapper.find('.lx-chatbot-send');

        var $leadTrigger = $wrapper.find('.lx-chatbot-lead-trigger');
        var $leadModal = $wrapper.find('.lx-chatbot-lead-modal');
        var $leadOverlay = $leadModal.find('.lx-chatbot-lead-overlay');
        var $leadClose = $leadModal.find('.lx-chatbot-lead-close');
        var $cf7Wrap = $leadModal.find('.lx-chatbot-cf7-wrap');

        // Move modal to body so parent z-index/transform never clips centered screen modal
        if ($leadModal.length && !$leadModal.parent().is('body')) {
            $leadModal.appendTo('body');
        }

        var ajaxCfg = window.lx_chatbot_ajax || {};
        var isSending = false;
        var chatHistory = [];
        var maxQuestions = 20;
        var SESSION_KEY = 'lx_chatbot_lead_session_v1';
        var leadState = {
            name: (ajaxCfg.prefillUser && ajaxCfg.prefillUser.name) || '',
            phone: (ajaxCfg.prefillUser && ajaxCfg.prefillUser.phone) || '',
            email: (ajaxCfg.prefillUser && ajaxCfg.prefillUser.email) || '',
            need: ''
        };

        function escapeHtml(str) {
            return String(str || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function loadSession() {
            try {
                var raw = window.sessionStorage ? window.sessionStorage.getItem(SESSION_KEY) : null;
                if (!raw) return null;
                var parsed = JSON.parse(raw);
                return (parsed && typeof parsed === 'object') ? parsed : null;
            } catch (e) {
                return null;
            }
        }

        function saveSession(patch) {
            try {
                if (!window.sessionStorage) return;
                var current = loadSession() || {};
                $.extend(current, patch);
                window.sessionStorage.setItem(SESSION_KEY, JSON.stringify(current));
            } catch (e) {
                // Ignore storage quota errors
            }
        }

        function persistMessages() {
            var $clone = $messages.clone();
            $clone.find('.typing').remove();
            saveSession({
                history: chatHistory,
                messagesHtml: $clone.html(),
                leadState: leadState
            });
        }

        // Restore session across page navigations
        var savedSession = loadSession();
        if (savedSession) {
            if (Array.isArray(savedSession.history)) {
                chatHistory = savedSession.history;
            }
            if (typeof savedSession.messagesHtml === 'string' && savedSession.messagesHtml !== '') {
                $messages.html(savedSession.messagesHtml);
                $messages.scrollTop($messages[0].scrollHeight);
            }
            if (savedSession.leadState && typeof savedSession.leadState === 'object') {
                $.extend(leadState, savedSession.leadState);
            }
            if (savedSession.isOpen) {
                $window.addClass('is-open');
            }
        }

        // 24-hour rate limit checking
        var ONE_DAY = 24 * 60 * 60 * 1000;
        var chatData = { count: 0, startTime: Date.now() };
        try {
            chatData = JSON.parse(localStorage.getItem('lx_chatbot_limit')) || { count: 0, startTime: Date.now() };
        } catch (e) {
            chatData = { count: 0, startTime: Date.now() };
        }

        if (Date.now() - chatData.startTime > ONE_DAY) {
            chatData = { count: 0, startTime: Date.now() };
            try {
                localStorage.setItem('lx_chatbot_limit', JSON.stringify(chatData));
            } catch (e) {}
        }

        if (chatData.count >= maxQuestions) {
            $input.prop('disabled', true).attr('placeholder', 'Vui lòng quay lại sau 24h');
            $voiceBtn.prop('disabled', true);
            $btnSubmit.prop('disabled', true);
        }

        function buildTranscriptText() {
            if (!chatHistory.length) return '';
            var recent = chatHistory.slice(-6);
            var lines = [];
            for (var i = 0; i < recent.length; i++) {
                var item = recent[i];
                if (!item || !item.content) continue;
                var speaker = item.role === 'bot' ? 'AI' : 'Khách';
                var cleanText = $('<div>').html(item.content).text().replace(/\s+/g, ' ').trim();
                if (cleanText.length > 220) {
                    cleanText = cleanText.substring(0, 220) + '...';
                }
                if (cleanText) {
                    lines.push(speaker + ': ' + cleanText);
                }
            }
            return lines.join('\n');
        }

        function setHiddenField($cf7Form, name, val) {
            var $field = $cf7Form.find('input[name="' + name + '"]');
            if (!$field.length) {
                $field = $('<input>', { type: 'hidden', name: name });
                $cf7Form.append($field);
            }
            $field.val(val);
        }

        function disablePopupAndRedirectOnChatbotForm() {
            if (!$cf7Wrap.length) return;
            var $cf7Form = $cf7Wrap.find('form.wpcf7-form');
            if (!$cf7Form.length) return;
            $cf7Form.find('input.lx_show_success_popup').val('no');
            $cf7Form.find('input.lx_redirect_url').remove();
        }

        function syncLeadFormFields() {
            if (!$cf7Wrap.length) return;
            var $cf7Form = $cf7Wrap.find('form.wpcf7-form');
            if (!$cf7Form.length) return;

            disablePopupAndRedirectOnChatbotForm();

            if (!$cf7Form.data('lxEditBound')) {
                $cf7Form.data('lxEditBound', true);
                $cf7Form.on('input change', 'input, textarea, select', function() {
                    $(this).data('lxUserEdited', true);
                });
            }

            var assignIfAuto = function($el, val) {
                if (!$el.length || !val) return;
                var $target = $el.first();
                if ($target.data('lxUserEdited') && String($target.val() || '').trim() !== '') {
                    return;
                }
                $target.val(val);
            };

            assignIfAuto(
                $cf7Form.find('input[name*="ho-va-ten"], input[name*="hoten"], input[name*="ho-ten"], input[name="your-name"], input[name*="name"]').not('[type="hidden"], [name^="lx_page_"], [name^="lx_chatbot_"]'),
                leadState.name
            );
            assignIfAuto(
                $cf7Form.find('input[type="tel"], input[name*="so-dien-thoai"], input[name*="sdt"], input[name*="phone"], input[name*="tel"]'),
                leadState.phone
            );
            assignIfAuto(
                $cf7Form.find('input[type="email"], input[name*="email"], input[name*="mail"]'),
                leadState.email
            );

            var needText = leadState.need || '';
            if (!needText && chatHistory.length) {
                for (var i = chatHistory.length - 1; i >= 0; i--) {
                    if (chatHistory[i].role === 'user' && chatHistory[i].content) {
                        needText = chatHistory[i].content;
                        break;
                    }
                }
            }
            if (needText) {
                var $needEl = $cf7Form.find('textarea').first();
                if (!$needEl.length) {
                    $needEl = $cf7Form.find('input[name*="nhu-cau"], input[name*="mo-ta"], input[name*="noi-dung"], input[name*="subject"]').first();
                }
                assignIfAuto($needEl, needText);
            }

            // Tự chọn option hợp lệ đầu tiên nếu form có <select> bắt buộc
            $cf7Form.find('select[aria-required="true"], select.wpcf7-validates-as-required').each(function() {
                var $sel = $(this);
                if (String($sel.val() || '').trim() === '') {
                    var $firstValid = $sel.find('option').filter(function() {
                        return String($(this).attr('value') || '').trim() !== '';
                    }).first();
                    if ($firstValid.length) {
                        $sel.val($firstValid.attr('value'));
                    }
                }
            });

            setHiddenField($cf7Form, 'lx_chatbot_source', 'ai_chatbot');
            setHiddenField($cf7Form, 'lx_chatbot_transcript', buildTranscriptText());

            var pageTitle = ajaxCfg.pageTitle || document.title || '';
            var pageUrl = window.location.href || '';
            var pageId = ajaxCfg.pageId || '';
            $cf7Form.find('input[name="lx_page_title"]').val(pageTitle);
            $cf7Form.find('input[name="lx_page_url"]').val(pageUrl);
            $cf7Form.find('input[name="lx_page_id"]').val(pageId);
        }

        function openLeadModal() {
            if (!$leadModal.length) return;
            syncLeadFormFields();
            $leadModal.addClass('is-open').attr('aria-hidden', 'false');
            $('body').addClass('lx-chatbot-modal-open');
            setTimeout(function() {
                var $firstEmpty = $cf7Wrap.find('input[type="text"], input[type="tel"]').filter(function() {
                    return String($(this).val() || '').trim() === '';
                }).first();
                if ($firstEmpty.length) {
                    $firstEmpty.focus();
                }
            }, 220);
        }

        function closeLeadModal() {
            if (!$leadModal.length) return;
            $leadModal.removeClass('is-open').attr('aria-hidden', 'true');
            $('body').removeClass('lx-chatbot-modal-open');
        }

        disablePopupAndRedirectOnChatbotForm();

        // Toggle Chat Window
        $toggle.off('click').on('click', function(e) {
            e.preventDefault();
            $window.toggleClass('is-open');
            var openNow = $window.hasClass('is-open');
            saveSession({ isOpen: openNow });
            if (openNow && chatData.count < maxQuestions) {
                setTimeout(function() { $input.focus(); }, 300);
            }
        });

        $wrapper.find('.lx-chatbot-close').off('click').on('click', function(e) {
            e.preventDefault();
            $window.removeClass('is-open');
            saveSession({ isOpen: false });
        });

        $leadTrigger.off('click').on('click', function(e) {
            e.preventDefault();
            openLeadModal();
        });

        $leadClose.off('click').on('click', function(e) {
            e.preventDefault();
            closeLeadModal();
        });

        $leadOverlay.off('click').on('click', function(e) {
            e.preventDefault();
            closeLeadModal();
        });

        $(document).off('keydown.lxChatbotLead').on('keydown.lxChatbotLead', function(e) {
            if (e.key === 'Escape' && $leadModal.hasClass('is-open')) {
                closeLeadModal();
            }
        });

        // Close chat window when clicking outside (ignore clicks inside centered lead modal)
        $(document).off('mousedown.lxChatbot').on('mousedown.lxChatbot', function(e) {
            if ($leadModal.hasClass('is-open')) {
                return;
            }
            if ($window.hasClass('is-open') &&
                !$window.is(e.target) && $window.has(e.target).length === 0 &&
                !$toggle.is(e.target) && $toggle.has(e.target).length === 0) {
                $window.removeClass('is-open');
                saveSession({ isOpen: false });
            }
        });

        // Quick suggestion chips
        $wrapper.on('click', '.lx-suggestion-chip, .lx-chatbot-qr-btn', function(e) {
            e.preventDefault();
            var promptText = $(this).data('prompt') || $(this).text().trim();
            if (!promptText) return;

            var lower = promptText.toLowerCase();
            if ($leadModal.length && (lower.indexOf('đăng ký tư vấn') !== -1 || lower.indexOf('tư vấn ngay') !== -1 || lower.indexOf('để lại thông tin') !== -1)) {
                openLeadModal();
                return;
            }

            if (isSending) return;
            $input.val(promptText);
            $form.trigger('submit');
        });

        // Open centered popup CTA button inside bot message
        $messages.on('click', '.lx-chatbot-msg-lead-cta', function(e) {
            e.preventDefault();
            openLeadModal();
        });

        // Ensure hidden fields are fresh on CF7 submit & handle success
        if ($cf7Wrap.length) {
            $cf7Wrap.on('click', 'input[type="submit"], button[type="submit"]', function() {
                syncLeadFormFields();
            });

            $cf7Wrap[0].addEventListener('wpcf7mailsent', function() {
                closeLeadModal();

                var $cf7Form = $cf7Wrap.find('form.wpcf7-form');
                if ($cf7Form.length) {
                    $cf7Form.find('input, textarea, select').not('[type="hidden"], [type="submit"]').data('lxUserEdited', false);
                    $cf7Form[0].reset();
                    $cf7Form.find('.wpcf7-response-output').hide();
                }

                var confirmHtml = '<div class="lx-chatbot-lead-confirmed">'
                    + '<i class="fa-solid fa-circle-check"></i> '
                    + '<strong>Đã gửi thông tin tư vấn thành công!</strong> Chuyên viên của chúng tôi đã tiếp nhận nhu cầu và sẽ liên hệ hỗ trợ bạn trong ít phút ạ!'
                    + '</div>';

                addBotPayload({ reply: confirmHtml }, true);
            });
        }

        // Handle Chat Input Form Submit
        $form.off('submit').on('submit', function(e) {
            e.preventDefault();
            if (isSending) return;

            if (chatData.count >= maxQuestions) {
                addBotPayload({
                    reply: 'Bạn đã đạt giới hạn ' + maxQuestions + ' câu hỏi miễn phí trong 24h qua. Bạn vui lòng bấm nút <strong>Tư vấn ngay</strong> để điền thông tin hoặc liên hệ trực tiếp qua Zalo/Hotline nhé!'
                }, false);
                $input.prop('disabled', true).attr('placeholder', 'Vui lòng quay lại sau 24h');
                $voiceBtn.prop('disabled', true);
                $btnSubmit.prop('disabled', true);
                return;
            }

            var text = $input.val().trim();
            if (!text) return;

            $input.val('');
            chatData.count++;
            try {
                localStorage.setItem('lx_chatbot_limit', JSON.stringify(chatData));
            } catch (err) {}

            addUserMessage(text);
            processResponse();
        });

        function parseMarkdown(text) {
            if (!text) return '';
            var html = text.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
            html = html.replace(/\*([^\*<]+)\*/g, '<em>$1</em>');
            html = html.replace(/_([^_<]+)_/g, '<em>$1</em>');
            html = html.replace(/\[([^\]]+)\]\(([^)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer" style="color:inherit; text-decoration:underline; font-weight:600;">$1</a>');
            html = html.replace(/(?:\r\n|\r|\n)/g, '<br>');
            html = html.replace(/(>)\s*<br>\s*(<)/g, '$1$2');
            return html;
        }

        function addUserMessage(text) {
            var $msg = $('<div class="lx-chatbot-msg user"><div class="lx-chatbot-msg-content"></div></div>');
            $msg.find('.lx-chatbot-msg-content').html(parseMarkdown(escapeHtml(text)));
            $messages.append($msg);
            $messages.scrollTop($messages[0].scrollHeight);

            chatHistory.push({ role: 'user', content: text });
            if (chatHistory.length > 10) {
                chatHistory = chatHistory.slice(chatHistory.length - 10);
            }
            persistMessages();
        }

        function addBotPayload(payload, saveHistory) {
            var data = (typeof payload === 'string') ? { reply: payload } : (payload || {});
            var replyHtml = parseMarkdown(data.reply || '');
            var $msg = $('<div class="lx-chatbot-msg bot"><div class="lx-chatbot-msg-content"></div></div>');
            var $content = $msg.find('.lx-chatbot-msg-content');
            $content.html(replyHtml);

            if (data.show_lead_popup && $leadModal.length) {
                $content.append('<div class="lx-chatbot-msg-cta-wrap"><button type="button" class="lx-chatbot-msg-lead-cta"><i class="fa-solid fa-paper-plane"></i> Mở form đăng ký tư vấn</button></div>');
            }

            if (Array.isArray(data.quick_replies) && data.quick_replies.length) {
                var qrHtml = '<div class="lx-chatbot-inline-replies">';
                for (var q = 0; q < data.quick_replies.length; q++) {
                    var qr = data.quick_replies[q];
                    qrHtml += '<button type="button" class="lx-chatbot-qr-btn" data-prompt="' + escapeHtml(qr) + '">' + escapeHtml(qr) + '</button>';
                }
                qrHtml += '</div>';
                $content.append(qrHtml);
            }

            $messages.append($msg);
            $messages.scrollTop($messages[0].scrollHeight);

            if (data.extracted_lead && typeof data.extracted_lead === 'object') {
                var el = data.extracted_lead;
                if (el.name) leadState.name = el.name;
                if (el.phone) leadState.phone = el.phone;
                if (el.email) leadState.email = el.email;
                if (el.need) leadState.need = el.need;
            }

            if (saveHistory) {
                chatHistory.push({ role: 'bot', content: data.reply || '' });
                if (chatHistory.length > 10) {
                    chatHistory = chatHistory.slice(chatHistory.length - 10);
                }
            }

            persistMessages();

            // Chủ động mở Popup Form giữa màn hình khi AI phát hiện Lead / nhu cầu tư vấn
            if (data.show_lead_popup && $leadModal.length) {
                setTimeout(function() {
                    openLeadModal();
                }, 350);
            }
        }

        function processResponse() {
            isSending = true;
            $btnSubmit.prop('disabled', true);
            $voiceBtn.prop('disabled', true);
            $input.prop('disabled', true);

            var $typing = $('<div class="lx-chatbot-msg bot typing"><div class="lx-chatbot-msg-content"><span class="dot"></span><span class="dot"></span><span class="dot"></span></div></div>');
            $messages.append($typing);
            $messages.scrollTop($messages[0].scrollHeight);

            if (!ajaxCfg.url) {
                $typing.remove();
                addBotPayload({ reply: 'Lỗi cấu hình. Vui lòng thử lại sau.' }, false);
                resetForm();
                return;
            }

            $.ajax({
                url: ajaxCfg.url,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'lx_chatbot_send',
                    nonce: ajaxCfg.nonce,
                    history: JSON.stringify(chatHistory)
                },
                success: function(response) {
                    $typing.remove();
                    if (response && response.success) {
                        addBotPayload(response.data, true);
                    } else {
                        addBotPayload({ reply: (response && response.data) ? response.data : 'Đã có lỗi xảy ra.' }, false);
                    }
                    resetForm();
                },
                error: function() {
                    $typing.remove();
                    addBotPayload({ reply: 'Dạ, hiện tại hệ thống AI đang bận. Bạn vui lòng bấm nút <strong>Tư vấn ngay</strong> để lại thông tin hoặc liên hệ Zalo nhé!' }, false);
                    resetForm();
                }
            });
        }

        function resetForm() {
            isSending = false;
            $btnSubmit.prop('disabled', false);
            $voiceBtn.prop('disabled', false);
            $input.prop('disabled', false).focus();
        }
    };

    $(function() {
        custom_lx_chatbot_v1($(document), $);
    });
})(jQuery);
