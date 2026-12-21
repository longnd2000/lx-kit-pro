<?php

/**
 * Custom Code Management
 * 
 * Allows embedding custom scripts in header, body, and footer.
 * Also provides an admin settings page mimicking 'wp-headers-and-footers'.
 * 
 * @package lx-landing
 */

/**
 * Output header code.
 */
function lx_output_header_code()
{
    $code = get_option('options_lx_header_code');
    if ($code) {
        echo "<!-- Theme Custom Header Code -->\n";
        echo $code . "\n";
    }
}
add_action('wp_head', 'lx_output_header_code', 1);

/**
 * Output body open code.
 */
function lx_output_body_code()
{
    $code = get_option('options_lx_body_code');
    if ($code) {
        echo "<!-- Theme Custom Body Code -->\n";
        echo $code . "\n";
    }
}
add_action('wp_body_open', 'lx_output_body_code', 100);

/**
 * Output footer code.
 */
function lx_output_footer_code()
{
    $code = get_option('options_lx_footer_code');
    if ($code) {
        echo "<!-- Theme Custom Footer Code -->\n";
        echo $code . "\n";
    }
}
add_action('wp_footer', 'lx_output_footer_code', 9999);

/**
 * Register administrative page under the Custom slug wp-headers-and-footers
 */
add_action('admin_menu', 'lx_custom_code_add_admin_menu', 30);
function lx_custom_code_add_admin_menu()
{
    add_submenu_page(
        'lx-kit-pro',
        __('Insert Headers and Footers', 'lx-landing'),
        __('Headers & Footers', 'lx-landing'),
        'manage_options',
        'wp-headers-and-footers',
        'lx_custom_code_admin_page_render',
        11
    );
}

/**
 * Enqueue native WordPress CodeMirror assets for the settings page.
 */
add_action('admin_enqueue_scripts', 'lx_custom_code_enqueue_assets');
function lx_custom_code_enqueue_assets($hook)
{
    if (substr((string) $hook, -29) === '_page_wp-headers-and-footers' || (isset($_GET['page']) && $_GET['page'] === 'wp-headers-and-footers')) {
        // Enqueue WP's native code editor settings
        wp_enqueue_code_editor(array('type' => 'text/html'));
        
        // Add custom styles for the admin page to make it look premium
        wp_add_inline_style('code-editor', "
            .lx-custom-code-wrap {
                max-width: 1000px;
                margin: 20px 20px 20px 0;
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen-Sans, Ubuntu, Cantarell, 'Helvetica Neue', sans-serif;
            }
            .lx-custom-code-header {
                margin-bottom: 25px;
                border-bottom: 1px solid #e2e8f0;
                padding-bottom: 15px;
            }
            .lx-custom-code-header .notice {
                margin: 15px 0 0 0 !important;
            }
            .lx-custom-code-header h1 {
                font-size: 24px;
                font-weight: 600;
                color: #1e293b;
                margin: 0;
                display: flex;
                align-items: center;
                gap: 10px;
            }
            .lx-custom-code-header .dashicons {
                font-size: 28px;
                width: 28px;
                height: 28px;
                color: #3b82f6;
                margin-top: 4px;
            }
            .lx-custom-code-card {
                background: #ffffff;
                border: 1px solid #e2e8f0;
                border-radius: 8px;
                box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05), 0 2px 4px -1px rgba(0,0,0,0.03);
                padding: 24px;
                margin-bottom: 24px;
                transition: all 0.3s ease;
            }
            .lx-custom-code-card:hover {
                box-shadow: 0 10px 15px -3px rgba(0,0,0,0.05), 0 4px 6px -2px rgba(0,0,0,0.02);
            }
            .lx-custom-code-card h2 {
                font-size: 16px;
                font-weight: 600;
                color: #0f172a;
                margin-top: 0;
                margin-bottom: 8px;
                display: flex;
                align-items: center;
                gap: 8px;
            }
            .lx-custom-code-card h2 .dashicons {
                color: #64748b;
            }
            .lx-custom-code-card p.description {
                color: #64748b;
                font-size: 13px;
                margin-bottom: 16px;
                line-height: 1.5;
            }
            .lx-custom-code-wrap .CodeMirror {
                border: 1px solid #cbd5e1 !important;
                border-radius: 6px;
                height: 220px;
                min-height: 180px;
                resize: vertical;
                font-family: 'Fira Code', 'Courier New', Courier, monospace;
                font-size: 13px;
                line-height: 1.5;
                box-shadow: inset 0 1px 2px rgba(0,0,0,0.05);
            }
            .lx-custom-code-wrap .CodeMirror-focused {
                border-color: #3b82f6 !important;
                box-shadow: 0 0 0 1px #3b82f6, inset 0 1px 2px rgba(0,0,0,0.05) !important;
            }
            .lx-submit-container {
                margin-top: 20px;
            }
            .lx-submit-btn {
                background: #3b82f6 !important;
                border-color: #3b82f6 !important;
                box-shadow: 0 1px 3px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06) !important;
                text-shadow: none !important;
                font-weight: 500 !important;
                padding: 6px 20px !important;
                height: auto !important;
                font-size: 14px !important;
                border-radius: 6px !important;
                transition: all 0.2s ease !important;
            }
            .lx-submit-btn:hover {
                background: #2563eb !important;
                border-color: #2563eb !important;
                transform: translateY(-1px);
            }
            .lx-submit-btn:active {
                transform: translateY(0);
            }
        ");
    }
}

/**
 * Render the settings page HTML.
 */
function lx_custom_code_admin_page_render()
{
    // Check user capabilities
    if (!current_user_can('manage_options')) {
        wp_die(__('You do not have sufficient permissions to access this page.', 'lx-landing'));
    }

    // Process POST request
    $saved = false;
    if (isset($_POST['lx_custom_code_nonce']) && wp_verify_nonce($_POST['lx_custom_code_nonce'], 'lx_save_custom_code')) {
        // We get raw options from post, unslash them to prevent backslash buildup
        $header_code = isset($_POST['options_lx_header_code']) ? wp_unslash($_POST['options_lx_header_code']) : '';
        $body_code   = isset($_POST['options_lx_body_code']) ? wp_unslash($_POST['options_lx_body_code']) : '';
        $footer_code = isset($_POST['options_lx_footer_code']) ? wp_unslash($_POST['options_lx_footer_code']) : '';

        // Save options
        update_option('options_lx_header_code', $header_code);
        update_option('options_lx_body_code', $body_code);
        update_option('options_lx_footer_code', $footer_code);
        
        $saved = true;
    }

    // Retrieve saved options
    $header_code = get_option('options_lx_header_code', '');
    $body_code   = get_option('options_lx_body_code', '');
    $footer_code = get_option('options_lx_footer_code', '');
    
    // Get WP code editor settings
    $settings = wp_enqueue_code_editor(array('type' => 'text/html'));
    ?>
    <div class="wrap lx-custom-code-wrap">
        <div class="lx-custom-code-header">
            <h1>
                <span class="dashicons dashicons-code-standards"></span>
                <?php _e('Insert Headers and Footers', 'lx-landing'); ?>
            </h1>
        </div>

        <?php if ($saved): ?>
            <div class="notice notice-success is-dismissible">
                <p><strong><?php _e('Settings saved successfully.', 'lx-landing'); ?></strong></p>
            </div>
        <?php endif; ?>

        <form method="post" action="">
            <?php wp_nonce_field('lx_save_custom_code', 'lx_custom_code_nonce'); ?>

            <!-- Card 1: Header Code -->
            <div class="lx-custom-code-card">
                <h2>
                    <span class="dashicons dashicons-editor-code"></span>
                    <?php _e('Scripts in Header', 'lx-landing'); ?>
                </h2>
                <p class="description">
                    <?php _e('These scripts will be printed in the <code>&lt;head&gt;</code> section. e.g. Google Analytics, Facebook Pixel, Custom CSS styles.', 'lx-landing'); ?>
                </p>
                <textarea id="options_lx_header_code" name="options_lx_header_code" class="lx-code-textarea"><?php echo esc_textarea($header_code); ?></textarea>
            </div>

            <!-- Card 2: Body Code -->
            <div class="lx-custom-code-card">
                <h2>
                    <span class="dashicons dashicons-editor-insertmore"></span>
                    <?php _e('Scripts in Body', 'lx-landing'); ?>
                </h2>
                <p class="description">
                    <?php _e('These scripts will be printed right after the opening <code>&lt;body&gt;</code> tag. e.g. Google Tag Manager noscript code.', 'lx-landing'); ?>
                </p>
                <textarea id="options_lx_body_code" name="options_lx_body_code" class="lx-code-textarea"><?php echo esc_textarea($body_code); ?></textarea>
            </div>

            <!-- Card 3: Footer Code -->
            <div class="lx-custom-code-card">
                <h2>
                    <span class="dashicons dashicons-editor-justify"></span>
                    <?php _e('Scripts in Footer', 'lx-landing'); ?>
                </h2>
                <p class="description">
                    <?php _e('These scripts will be printed before the closing <code>&lt;/body&gt;</code> tag. e.g. Chat widgets, Custom JS scripts.', 'lx-landing'); ?>
                </p>
                <textarea id="options_lx_footer_code" name="options_lx_footer_code" class="lx-code-textarea"><?php echo esc_textarea($footer_code); ?></textarea>
            </div>

            <div class="lx-submit-container">
                <input type="submit" name="submit" id="submit" class="button button-primary lx-submit-btn" value="<?php esc_attr_e('Save Settings', 'lx-landing'); ?>">
            </div>
        </form>
    </div>

    <script type="text/javascript">
        jQuery(document).ready(function($) {
            var settings = <?php echo wp_json_encode($settings); ?>;
            if (typeof wp !== 'undefined' && wp.codeEditor && settings) {
                $('.lx-code-textarea').each(function() {
                    var instance = wp.codeEditor.initialize($(this).attr('id'), settings);
                    if (instance && instance.codemirror) {
                        setTimeout(function() {
                            instance.codemirror.refresh();
                        }, 50);
                    }
                });
            }
        });
    </script>
    <?php
}
