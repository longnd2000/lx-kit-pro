<?php
/**
 * LX Kit Pro — Contact Form 7 Auto-Translate (Messages Tab)
 *
 * Hiển thị thanh chọn ngôn ngữ và nút "Dịch Auto" trong tab Thông báo khi chỉnh sửa Contact Form 7.
 * Chỉ hoạt động khi module 'cf7_auto_translate' được cấp phép và công tắc được bật.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Add auto-translate feature to Contact Form 7 Messages tab
 *
 * Injects a language selector and auto-translate button on the CF7 edit page.
 */
function child_theme_cf7_auto_translate_script()
{
    if (function_exists('lx_kit_is_module_enabled') && !lx_kit_is_module_enabled('cf7_auto_translate')) {
        return;
    }

    // Kiểm tra công tắc bật/tắt trong LX Kit Pro > Cài đặt chung
    $opt_cf7_tr = get_option('options_lx_enable_cf7_auto_translate', null);
    if ($opt_cf7_tr !== null && $opt_cf7_tr !== '' && empty($opt_cf7_tr)) {
        return;
    }

    // Only load on CF7 edit page
    if (!isset($_GET['page']) || $_GET['page'] !== 'wpcf7' || empty($_GET['post'])) {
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
add_action('admin_footer', 'child_theme_cf7_auto_translate_script');
