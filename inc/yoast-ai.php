<?php
if (!defined('ABSPATH')) exit;

/**
 * Tích hợp AI tạo Title và Meta Description cho Yoast SEO
 */
class LX_Yoast_AI {
    public function __construct() {
        add_action('admin_footer', [$this, 'inject_admin_scripts']);
        add_action('wp_ajax_lx_yoast_ai_generate_all', [$this, 'ajax_generate_all_seo']);
    }

    public function inject_admin_scripts() {
        // Chỉ chạy trên các trang chỉnh sửa bài viết/trang có Yoast SEO
        $screen = get_current_screen();
        if (!$screen || !in_array($screen->base, ['post'])) {
            return;
        }

        // Kiểm tra xem đã cấu hình API Key chưa. Nếu chưa thì ẩn luôn tính năng để tránh lỗi.
        if (function_exists('lx_get_gemini_api_keys')) {
            $api_keys_count = count(lx_get_gemini_api_keys());
        } else {
            $keys = get_option('options_lx_global_ai_keys');
            if (!$keys) $keys = get_option('lx_post_demo_api_key');
            if (!$keys) $keys = get_option('lx_ai_api_key');
            $api_keys_count = $keys ? count(array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', (string) $keys))))) : 0;
        }

        if ($api_keys_count === 0) {
            return;
        }

        ?>
        <style>
            .lx-yoast-ai-btn-all {
                background: #f0f0f1;
                border: 1px solid #2271b1 !important;
                border-radius: 3px;
                color: #2271b1 !important;
                cursor: pointer;
                font-size: 13px;
                line-height: 2.15384615;
                min-height: 30px;
                padding: 0 10px;
                margin-left: 10px;
                transition: all 0.2s;
                display: inline-flex;
                align-items: center;
                gap: 5px;
                font-weight: 500;
            }
            .lx-yoast-ai-btn-all:hover {
                background: #f0f6fc;
                border-color: #135e96 !important;
                color: #135e96 !important;
            }
            .lx-yoast-ai-btn-all:disabled {
                opacity: 0.6;
                cursor: not-allowed;
            }
        </style>
        <script>
        jQuery(document).ready(function($) {
            
            // Hàm chuyển đổi tiếng Việt có dấu thành không dấu (Slugify)
            function createSlug(text) {
                var str = text.toLowerCase();
                str = str.replace(/à|á|ạ|ả|ã|â|ầ|ấ|ậ|ẩ|ẫ|ă|ằ|ắ|ặ|ẳ|ẵ/g, "a");
                str = str.replace(/è|é|ẹ|ẻ|ẽ|ê|ề|ế|ệ|ể|ễ/g, "e");
                str = str.replace(/ì|í|ị|ỉ|ĩ/g, "i");
                str = str.replace(/ò|ó|ọ|ỏ|õ|ô|ồ|ố|ộ|ổ|ỗ|ơ|ờ|ớ|ợ|ở|ỡ/g, "o");
                str = str.replace(/ù|ú|ụ|ủ|ũ|ư|ừ|ứ|ự|ử|ữ/g, "u");
                str = str.replace(/ỳ|ý|ỵ|ỷ|ỹ/g, "y");
                str = str.replace(/đ/g, "d");
                str = str.replace(/[^a-z0-9\s-]/g, '');
                str = str.replace(/\s+/g, '-');
                str = str.replace(/-+/g, '-');
                str = str.replace(/^-+|-+$/g, '');
                return str;
            }

            // Hàm trigger thay đổi dữ liệu của React Input / Textarea
            function setReactInputValue(input, value) {
                if (!input) return;
                try {
                    var proto = input.tagName === 'TEXTAREA' ? window.HTMLTextAreaElement.prototype : window.HTMLInputElement.prototype;
                    var nativeSetter = Object.getOwnPropertyDescriptor(proto, 'value');
                    if (nativeSetter && nativeSetter.set) {
                        nativeSetter.set.call(input, value);
                    } else {
                        input.value = value;
                    }
                } catch(err) {
                    input.value = value;
                }
                var tracker = input._valueTracker;
                if (tracker) {
                    tracker.setValue(input.value);
                }
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }

            // Chờ Yoast SEO load xong để thêm nút vào và duy trì khi chuyển tab
            function ensureYoastAiButton() {
                var keyphraseInput = $('input[id^="focus-keyword-input-"]');
                if (keyphraseInput.length > 0 && $('.lx-yoast-ai-btn-all').length === 0) {
                    injectButton(keyphraseInput);
                }
            }
            setInterval(ensureYoastAiButton, 1000);

            function injectButton(keyphraseInput) {
                if ($('.lx-yoast-ai-btn-all').length > 0) return;

                var $aiBtn = $('<button type="button" class="lx-yoast-ai-btn-all components-button is-secondary" style="margin-left: 10px; border: 1px solid #2271b1; color: #2271b1; border-radius: 3px; padding: 0 10px; height: 32px; font-weight: 500; display: inline-flex; align-items: center;" title="Tự động phân tích nội dung để tạo Từ khóa chính, Tiêu đề SEO, Thẻ mô tả và Slug">✨ Tối ưu SEO (Title, Meta, Slug)</button>');
                
                $aiBtn.on('click', function() {
                    generateAllSEO($(this), keyphraseInput);
                });
                
                // Tìm vị trí để chèn nút (cạnh nút Discover/Get related keyphrases)
                var discoverBtn = keyphraseInput.closest('.yst-root').parent().find('button, a').filter(function() {
                    var txt = $(this).text();
                    return txt.indexOf('Discover related keyphrases') !== -1 || txt.indexOf('Get related keyphrases') !== -1 || txt.indexOf('cụm từ khóa liên quan') !== -1;
                });
                
                if (discoverBtn.length > 0) {
                    discoverBtn.after($aiBtn);
                } else {
                    keyphraseInput.parent().after($aiBtn);
                }

                // Xóa bỏ các nút riêng biệt cũ nếu có (tránh rác)
                $('.lx-yoast-btn-title, .lx-yoast-btn-desc').remove();
            }

            function stripHtmlToText(html) {
                if (!html) return '';
                var div = document.createElement('div');
                div.innerHTML = html;
                return (div.textContent || div.innerText || '').replace(/\s+/g, ' ').trim();
            }

            function extractAcfFlexContent() {
                var $flexField = $('.acf-field[data-name="lx_flex_sections"]').first();
                if (!$flexField.length) return '';

                var parts = [];
                $flexField.find('> .acf-input > .acf-flexible-content > .values > .layout').each(function() {
                    var $layout = $(this);
                    if ($layout.hasClass('acf-clone')) return;

                    var $enabledInput = $layout.find('.acf-field[data-name="enabled"] input[type="checkbox"]').first();
                    if ($enabledInput.length && !$enabledInput.is(':checked')) {
                        return;
                    }

                    var layoutName = $layout.attr('data-layout') || 'section';
                    var secTexts = [];

                    $layout.find('.acf-field').each(function() {
                        var $field = $(this);
                        var fname = ($field.attr('data-name') || '').toLowerCase();
                        if (!fname || /^(style|enabled|section_id|custom_class|css_class|bg_color|text_color|color|image|img|gallery|icon|fa_icon|video_url|video|shortcode|form_id|cf7_id|url|link_url|target|id|post_id|width|height|columns|limit|orderby|order)$/.test(fname) || /(_id|_url|_icon|_image|_img|_color|_style)$/.test(fname)) {
                            return;
                        }

                        // ACF Link field title
                        if ($field.hasClass('acf-field-link')) {
                            var linkTitle = ($field.find('.link-title').text() || '').trim();
                            if (linkTitle && linkTitle.length >= 2) secTexts.push(linkTitle);
                            return;
                        }

                        // ACF WYSIWYG
                        if ($field.hasClass('acf-field-wysiwyg')) {
                            var $area = $field.find('textarea.wp-editor-area').first();
                            var editorId = $area.attr('id');
                            var rawHtml = '';
                            try {
                                if (editorId && typeof tinyMCE !== 'undefined' && tinyMCE.get(editorId) && !tinyMCE.get(editorId).isHidden()) {
                                    rawHtml = tinyMCE.get(editorId).getContent() || '';
                                }
                            } catch (e) {}
                            if (!rawHtml && $area.length) {
                                rawHtml = $area.val() || '';
                            }
                            var cleanWysiwyg = stripHtmlToText(rawHtml);
                            if (cleanWysiwyg && cleanWysiwyg.length >= 2 && !/^\[[^\]]+\]$/.test(cleanWysiwyg)) {
                                secTexts.push(cleanWysiwyg);
                            }
                            return;
                        }

                        // Text & Textarea inputs directly inside this field
                        if ($field.hasClass('acf-field-text') || $field.hasClass('acf-field-textarea')) {
                            $field.find('> .acf-input input[type="text"], > .acf-input textarea').each(function() {
                                var val = ($(this).val() || '').replace(/\s+/g, ' ').trim();
                                if (val && val.length >= 2 && !/^https?:\/\//i.test(val) && !/^#[0-9a-f]{3,8}$/i.test(val) && !/^\[[^\]]+\]$/.test(val) && !/^\d+$/.test(val)) {
                                    secTexts.push(val);
                                }
                            });
                        }
                    });

                    if (secTexts.length > 0) {
                        parts.push('[' + layoutName + '] ' + secTexts.join(' | '));
                    }
                });

                return parts.join('\n');
            }

            function extractExcerptContent() {
                var rawExcerpt = '';
                try {
                    if (typeof tinyMCE !== 'undefined') {
                        var exEditor = tinyMCE.get('excerpt');
                        if (exEditor && !exEditor.isHidden()) {
                            rawExcerpt = exEditor.getContent() || '';
                        }
                    }
                } catch (e) {}
                if (!rawExcerpt && $('#excerpt').length > 0) {
                    rawExcerpt = $('#excerpt').val() || '';
                }
                return stripHtmlToText(rawExcerpt);
            }

            function generateAllSEO($btn, keyphraseInput) {
                if ($btn.prop('disabled')) return;

                if (!keyphraseInput || keyphraseInput.length === 0 || !document.body.contains(keyphraseInput[0])) {
                    keyphraseInput = $('input[id^="focus-keyword-input-"]');
                }
                if (keyphraseInput.length === 0) {
                    keyphraseInput = $('input[name="yoast_wpseo_focuskw"]');
                }
                var focusKeyphrase = (keyphraseInput.length > 0 ? (keyphraseInput.val() || '') : '').trim();

                var postId = parseInt($('#post_ID').val(), 10) || 0;
                var postType = ($('#post_type').val() || '').trim();

                // Lấy tiêu đề bài viết/trang
                var postTitle = '';
                if (typeof wp !== 'undefined' && wp.data) {
                    try {
                        if (wp.data.select('core/editor') && typeof wp.data.select('core/editor').getEditedPostAttribute === 'function') {
                            postTitle = wp.data.select('core/editor').getEditedPostAttribute('title') || '';
                        }
                        if (!postTitle && wp.data.select('yoast-seo/editor') && typeof wp.data.select('yoast-seo/editor').getEditorDataTitle === 'function') {
                            postTitle = wp.data.select('yoast-seo/editor').getEditorDataTitle() || '';
                        }
                    } catch(e) {}
                }
                if (!postTitle) {
                    postTitle = ($('#title').val() || '').trim();
                }

                // Lấy nội dung bài viết (Block Editor, Classic TinyMCE, Textarea)
                var postContent = '';
                if (typeof wp !== 'undefined' && wp.data) {
                    try {
                        if (wp.data.select('core/editor') && typeof wp.data.select('core/editor').getEditedPostAttribute === 'function') {
                            postContent = wp.data.select('core/editor').getEditedPostAttribute('content') || '';
                        }
                        if (!postContent && wp.data.select('yoast-seo/editor') && typeof wp.data.select('yoast-seo/editor').getEditorDataContent === 'function') {
                            postContent = wp.data.select('yoast-seo/editor').getEditorDataContent() || '';
                        }
                    } catch(e) {}
                }
                if (!postContent) {
                    try {
                        if (typeof tinyMCE !== 'undefined') {
                            var mceEditor = tinyMCE.get('content');
                            if (!mceEditor && tinyMCE.activeEditor && tinyMCE.activeEditor.id === 'content') {
                                mceEditor = tinyMCE.activeEditor;
                            }
                            if (mceEditor && !mceEditor.isHidden()) {
                                postContent = mceEditor.getContent() || '';
                            }
                        }
                    } catch(e) {}
                    if (!postContent && $('#content').length > 0) {
                        postContent = $('#content').val() || '';
                    }
                }

                postContent = stripHtmlToText(postContent);

                // Bổ sung nội dung từ ACF Flex Modules & Mô tả ngắn (Product/Post)
                var flexContent = extractAcfFlexContent();
                var excerptContent = extractExcerptContent();
                var combinedParts = [];
                if (flexContent) combinedParts.push(flexContent);
                if (postContent) combinedParts.push(postContent);
                if (excerptContent) combinedParts.push('Mô tả ngắn: ' + excerptContent);

                var finalContent = combinedParts.join('\n').substring(0, 3800);

                // Kiểm tra xem đã có nội dung hoặc tiêu đề bài viết chưa (cho phép chạy nếu có postId đã lưu Flex trên DB)
                if (!postTitle && !finalContent && !focusKeyphrase && !postId) {
                    alert('Vui lòng nhập tiêu đề hoặc nội dung trước khi tối ưu SEO!');
                    if ($('#title').length > 0) $('#title').focus();
                    return;
                }

                $btn.attr('disabled', true).text('⏳ Đang tối ưu SEO...');
                
                var $status = $btn.next('.lx-yoast-ai-status');
                if ($status.length === 0) {
                    $status = $('<span class="lx-yoast-ai-status" style="margin-left: 10px; font-weight: 500; font-size: 13px;"></span>');
                    $btn.after($status);
                }
                
                $status.css('color', '#2271b1').text('Đang phân tích nội dung & kết nối AI...');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'lx_yoast_ai_generate_all',
                        nonce: '<?php echo wp_create_nonce("lx_yoast_ai_nonce"); ?>',
                        post_id: postId,
                        post_type: postType,
                        title: postTitle,
                        content: finalContent,
                        keyphrase: focusKeyphrase
                    },
                    success: function(response) {
                        if (response.success) {
                            $btn.attr('disabled', false).text('✨ Tối ưu SEO (Title, Meta, Slug)');
                            $status.css('color', '#00a32a').text('✅ Đã tối ưu SEO thành công!');
                            setTimeout(function() { $status.text(''); }, 5000);

                            try {
                                var data = typeof response.data === 'string' ? JSON.parse(response.data) : response.data;
                                
                                // Hàm hỗ trợ chèn text an toàn vào contenteditable nếu không có Redux
                                function updateYoastContentEditable($editor, text) {
                                    if ($editor.length === 0) return;
                                    $editor.focus();
                                    try {
                                        var range = document.createRange();
                                        range.selectNodeContents($editor[0]);
                                        var sel = window.getSelection();
                                        sel.removeAllRanges();
                                        sel.addRange(range);
                                        if (!document.execCommand('insertText', false, text)) {
                                            $editor.text(text);
                                            $editor[0].dispatchEvent(new Event('input', { bubbles: true }));
                                        }
                                    } catch(err) {
                                        $editor.text(text);
                                        $editor[0].dispatchEvent(new Event('input', { bubbles: true }));
                                    }
                                }

                                var hasRedux = typeof wp !== 'undefined' && wp.data && wp.data.select('yoast-seo/editor');
                                var yoastDispatch = hasRedux ? wp.data.dispatch('yoast-seo/editor') : null;

                                // 1. CẬP NHẬT TỪ KHÓA CHÍNH (FOCUS KEYPHRASE)
                                var generatedKeyphrase = (data.keyphrase || focusKeyphrase || '').trim();
                                if (generatedKeyphrase) {
                                    if (yoastDispatch && typeof yoastDispatch.setFocusKeyword === 'function') {
                                        yoastDispatch.setFocusKeyword(generatedKeyphrase);
                                    }
                                    $('input[id^="focus-keyword-input-"]').each(function() {
                                        setReactInputValue(this, generatedKeyphrase);
                                    });
                                    $('input[name="yoast_wpseo_focuskw"], #yoast_wpseo_focuskw, #hidden_wpseo_focuskw').val(generatedKeyphrase).trigger('change');
                                }

                                // 2. CẬP NHẬT TIÊU ĐỀ SEO (SEO TITLE)
                                if (data.title) {
                                    if (yoastDispatch && typeof yoastDispatch.updateData === 'function') {
                                        yoastDispatch.updateData({ title: data.title });
                                    } else {
                                        updateYoastContentEditable($('.yst-replacevar__editor').eq(0), data.title);
                                    }
                                    $('#yoast_wpseo_title, #hidden_wpseo_title').val(data.title).trigger('change');
                                    var titleInput = document.getElementById('yoast_wpseo_title') || document.getElementById('hidden_wpseo_title');
                                    if (titleInput) setReactInputValue(titleInput, data.title);
                                }
                                
                                // 3. CẬP NHẬT THẺ MÔ TẢ (META DESCRIPTION)
                                if (data.description) {
                                    if (yoastDispatch && typeof yoastDispatch.updateData === 'function') {
                                        yoastDispatch.updateData({ description: data.description });
                                    } else {
                                        updateYoastContentEditable($('.yst-replacevar__editor').eq(1), data.description);
                                    }
                                    $('#yoast_wpseo_metadesc, #hidden_wpseo_desc').val(data.description).trigger('change');
                                    var descInput = document.getElementById('yoast_wpseo_metadesc') || document.getElementById('hidden_wpseo_desc');
                                    if (descInput) setReactInputValue(descInput, data.description);
                                }

                                // 4. CẬP NHẬT ĐƯỜNG DẪN (SLUG)
                                var finalSlug = data.slug ? createSlug(data.slug) : createSlug(generatedKeyphrase || data.title || '');
                                if (finalSlug) {
                                    if (yoastDispatch && typeof yoastDispatch.updateData === 'function') {
                                        yoastDispatch.updateData({ slug: finalSlug });
                                    }
                                    if (typeof wp !== 'undefined' && wp.data && wp.data.dispatch('core/editor') && typeof wp.data.dispatch('core/editor').editPost === 'function') {
                                        wp.data.dispatch('core/editor').editPost({ slug: finalSlug });
                                    }
                                    $('#yoast_wpseo_slug, #hidden_wpseo_slug').val(finalSlug).trigger('change');
                                    
                                    if ($('#post_name').length > 0) $('#post_name').val(finalSlug);
                                    if ($('#editable-post-name').length > 0) $('#editable-post-name').text(finalSlug);
                                    if ($('#editable-post-name-full').length > 0) $('#editable-post-name-full').text(finalSlug);

                                    var slugLabel2 = $('label').filter(function() { return $(this).text().toLowerCase() === 'slug'; }).first();
                                    if (slugLabel2.length > 0 && slugLabel2.attr('for')) {
                                        var slugInput2 = document.getElementById(slugLabel2.attr('for'));
                                        if (slugInput2 && !hasRedux) setReactInputValue(slugInput2, finalSlug);
                                    } else {
                                        var slugInputAlt2 = $('input[id^="yoast-snippet-slug-"]');
                                        if (slugInputAlt2.length > 0 && !hasRedux) setReactInputValue(slugInputAlt2[0], finalSlug);
                                    }
                                }

                                // 5. YÊU CẦU YOAST CẬP NHẬT LẠI PHÂN TÍCH SEO (ANALYSIS RUN)
                                if (yoastDispatch && typeof yoastDispatch.runAnalysis === 'function') {
                                    setTimeout(function() {
                                        try {
                                            yoastDispatch.runAnalysis();
                                        } catch(err) {}
                                    }, 400);
                                }
                            } catch (e) {
                                handleYoastGenerateError('Lỗi xử lý dữ liệu JSON.');
                            }
                        } else {
                            handleYoastGenerateError(response.data);
                        }
                    },
                    error: function(xhr, status, error) {
                        handleYoastGenerateError(error || 'Lỗi mạng');
                    }
                });

                function handleYoastGenerateError(errorMsg) {
                    $btn.attr('disabled', false).text('✨ Tối ưu SEO (Title, Meta, Slug)');
                    $status.css('color', '#d63638').text('❌ ' + (errorMsg || 'AI chưa tạo được gợi ý SEO.'));
                }
            }
        });
        </script>
        <?php
    }

    public function ajax_generate_all_seo() {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        ob_start();

        if (!check_ajax_referer('lx_yoast_ai_nonce', 'nonce', false)) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            wp_send_json_error('Phiên làm việc đã hết hạn. Vui lòng tải lại trang.');
        }

        if (!current_user_can('edit_posts')) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            wp_send_json_error('Bạn không có quyền thực hiện thao tác này.');
        }

        try {
            $post_id   = isset($_POST['post_id']) ? (int) $_POST['post_id'] : 0;
            $post_type = isset($_POST['post_type']) ? sanitize_key(wp_unslash($_POST['post_type'])) : '';
            if ($post_id > 0 && $post_type === '') {
                $post_type = (string) get_post_type($post_id);
            }

            $title     = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
            $content   = isset($_POST['content']) ? sanitize_textarea_field(wp_unslash($_POST['content'])) : '';
            $keyphrase = isset($_POST['keyphrase']) ? sanitize_text_field(wp_unslash($_POST['keyphrase'])) : '';

            if ($post_id > 0 && $title === '') {
                $title = (string) get_the_title($post_id);
            }

            // Nếu nội dung lấy từ Editor rỗng hoặc ngắn (vd: Page dùng Flex Builder hoặc module đang thu gọn), trích xuất thêm từ DB
            if ($post_id > 0 && mb_strlen(trim($content), 'UTF-8') < 150 && function_exists('lx_extract_post_ai_context')) {
                $db_context = lx_extract_post_ai_context($post_id, [
                    'include_company'         => ($post_type === 'page'),
                    'include_recent_if_empty' => false,
                    'max_chars'               => 3500,
                ]);
                if ($db_context !== '') {
                    $content = $content !== '' ? ($content . "\n" . $db_context) : $db_context;
                    $content = mb_substr($content, 0, 3800, 'UTF-8');
                }
            }

            $api_keys = function_exists('lx_get_gemini_api_keys') ? lx_get_gemini_api_keys() : [];
            if (empty($api_keys) || !function_exists('lx_gemini_generate_text')) {
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
                wp_send_json_error('Chưa cấu hình Gemini API Key tại Theme Settings > Cài đặt chung.');
            }

            $is_front_page = ($post_id > 0 && $post_id === (int) get_option('page_on_front'));
            if ($is_front_page) {
                $object_label = 'Trang chủ website';
            } elseif ($post_type === 'page') {
                $object_label = 'Trang nội dung / Landing Page';
            } elseif ($post_type === 'product') {
                $object_label = 'Trang sản phẩm';
            } else {
                $object_label = 'Bài viết';
            }

            $prompt  = "Bạn là chuyên gia hàng đầu về SEO On-page và Yoast SEO tại Việt Nam.\n";
            $prompt .= "Hãy phân tích dữ liệu {$object_label} dưới đây (kết hợp cùng Kiến thức nền AI toàn hệ thống nếu có) để gợi ý thông tin SEO tối ưu nhất giúp đạt chuẩn và dễ đạt đèn xanh trên Yoast SEO:\n\n";

            if ($title !== '') {
                $prompt .= "- Tiêu đề {$object_label}: \"{$title}\"\n";
            }
            if ($keyphrase !== '') {
                $prompt .= "- Từ khóa người dùng đã nhập trước: \"{$keyphrase}\"\n";
            }
            if ($content !== '') {
                $prompt .= "- Nội dung trích xuất ({$object_label}):\n\"{$content}\"\n\n";
            }

            $prompt .= "YÊU CẦU BẮT BUỘC:\n";
            if ($keyphrase !== '') {
                $prompt .= "1. Cụm từ khóa chính (keyphrase): Sử dụng hoặc tối ưu lại từ khóa \"{$keyphrase}\" sao cho chuẩn SEO (2-5 từ, tiếng Việt có dấu, không dùng ký tự đặc biệt).\n";
            } else {
                $prompt .= "1. Cụm từ khóa chính (keyphrase): Tự động phân tích kỹ tiêu đề và nội dung để chọn ra 1 cụm từ khóa chính tối ưu nhất (2-5 từ, có lượng tìm kiếm cao, thể hiện rõ chủ đề/sản phẩm/dịch vụ cốt lõi, tiếng Việt có dấu chuẩn xác, không chứa ký tự đặc biệt).\n";
            }
            $prompt .= "2. Tiêu đề SEO (title): Độ dài từ 45 đến tối đa 60 ký tự (chuẩn độ dài hiển thị Google, không bị cắt ngắn '...'), BẮT BUỘC chứa cụm từ khóa chính (ưu tiên nằm ngay đầu hoặc gần đầu tiêu đề). Viết hấp dẫn, kích thích tỷ lệ click (CTR), không dùng ký tự kỳ lạ như @, #, *, ~.\n";
            $prompt .= "3. Thẻ mô tả (description): Độ dài từ 130 đến tối đa 155 ký tự (chuẩn Yoast SEO thanh xanh), BẮT BUỘC chứa trọn vẹn cụm từ khóa chính. Nội dung tóm tắt giá trị nổi bật, kết thúc bằng lời kêu gọi hành động tự nhiên.\n";
            $prompt .= "4. Đường dẫn (slug): Tạo đường dẫn ngắn gọn không dấu từ cụm từ khóa chính (chữ thường, ngăn cách bằng dấu '-', ví dụ: 'thiet-ke-website-tron-goi').\n\n";

            $prompt .= "ĐỊNH DẠNG ĐẦU RA:\n";
            $prompt .= "Trả về DUY NHẤT JSON hợp lệ với đủ 4 key: keyphrase, title, description, slug.";

            $gemini_result = lx_gemini_generate_text($api_keys, [
                'contents' => [[
                    'parts' => [['text' => $prompt]],
                ]],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'temperature'      => 0.7,
                ],
            ], [
                'timeout'                  => 35,
                'max_attempts'             => 6,
                'use_global_context'       => true,
                'require_global_knowledge' => false,
            ]);

            if (empty($gemini_result['success'])) {
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
                wp_send_json_error(!empty($gemini_result['error']) ? $gemini_result['error'] : 'AI không trả về kết quả.');
            }

            $result_text = trim((string) $gemini_result['text']);
            $result_text = preg_replace('/^```(?:json)?\s*/i', '', $result_text);
            $result_text = preg_replace('/\s*```$/i', '', $result_text);
            $result_text = trim($result_text);

            $json_data = json_decode($result_text, true);
            if (!is_array($json_data) && preg_match('/\{[\s\S]*\}/', $result_text, $matches)) {
                $json_data = json_decode($matches[0], true);
            }

            if (!is_array($json_data)) {
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
                wp_send_json_error('Kết quả AI không đúng định dạng JSON: ' . $result_text);
            }

            $suggested_keyphrase = !empty($json_data['keyphrase']) ? sanitize_text_field($json_data['keyphrase']) : ($keyphrase !== '' ? $keyphrase : sanitize_text_field($title));
            $suggested_title     = !empty($json_data['title']) ? sanitize_text_field($json_data['title']) : '';
            $suggested_desc      = !empty($json_data['description']) ? sanitize_textarea_field($json_data['description']) : '';
            $suggested_slug      = !empty($json_data['slug']) ? sanitize_title($json_data['slug']) : sanitize_title($suggested_keyphrase);

            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            wp_send_json_success([
                'keyphrase'   => $suggested_keyphrase,
                'title'       => $suggested_title,
                'description' => $suggested_desc,
                'slug'        => $suggested_slug,
            ]);
        } catch (\Throwable $e) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            wp_send_json_error('Lỗi xử lý AI Yoast SEO: ' . $e->getMessage());
        }
    }
}

new LX_Yoast_AI();
