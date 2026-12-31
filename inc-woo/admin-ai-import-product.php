<?php
/**
 * LX WooCommerce AI Product Importer
 * 
 * Tích hợp nút "Import sản phẩm bằng AI" tại wp-admin/edit.php?post_type=product
 * Sử dụng Google Gemini AI với cấu trúc JSON nghiêm ngặt để tạo sản phẩm chuẩn SEO & đúng cấu trúc WooCommerce.
 * 
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

class LX_Woo_AI_Import_Product
{

    /**
     * Singleton instance
     */
    private static $instance = null;

    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct()
    {
        if (!is_admin()) {
            return;
        }

        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('admin_footer', [$this, 'render_modal_and_scripts']);

        // AJAX handlers
        add_action('wp_ajax_lx_woo_ai_generate_product', [$this, 'ajax_generate_product']);
        add_action('wp_ajax_lx_woo_ai_save_product', [$this, 'ajax_save_product']);
        add_action('wp_ajax_lx_woo_ai_search_web_images', [$this, 'ajax_search_web_images']);
    }

    /**
     * Kiểm tra xem có đang ở trang danh sách sản phẩm không
     */
    private function is_product_list_screen()
    {
        $screen = get_current_screen();
        if (!$screen) {
            return false;
        }
        return ($screen->base === 'edit' && $screen->post_type === 'product');
    }

    /**
     * Lấy danh sách Gemini API Keys đã cấu hình trong Theme Settings
     */
    public static function get_ai_keys()
    {
        $keys_str = get_option('options_lx_global_ai_keys');
        if (empty($keys_str)) {
            $keys_str = get_option('lx_post_demo_api_key');
        }
        if (empty($keys_str)) {
            return [];
        }
        return array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', $keys_str))));
    }

    /**
     * Enqueue WordPress Media Library
     */
    public function enqueue_admin_assets($hook)
    {
        if ($hook === 'edit.php') {
            $screen = get_current_screen();
            if ($screen && $screen->post_type === 'product' && current_user_can('edit_products')) {
                wp_enqueue_media();
            }
        }
    }

    /**
     * Render nút và modal giao diện tại footer của edit.php?post_type=product
     */
    public function render_modal_and_scripts()
    {
        if (!$this->is_product_list_screen() || !current_user_can('edit_products')) {
            return;
        }

        $api_keys = self::get_ai_keys();
        $has_ai_key = !empty($api_keys);

        // Lấy danh sách danh mục sản phẩm WooCommerce hiện có
        $product_cats = get_terms([
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
        ]);
        ?>

        <!-- Modal Style (Japanese Design System: 安心 · 一目瞭然 · Bento · 明確な区切り) -->
        <style>
            .wrap > a.page-title-action.lx-ai-import-btn,
            .lx-ai-import-btn {
                position: relative !important;
                top: -3px !important;
                display: inline-flex !important;
                align-items: center !important;
                justify-content: center !important;
                gap: 6px !important;
                box-sizing: border-box !important;
                height: 32px !important;
                min-height: 32px !important;
                padding: 0 13px !important;
                margin: 0 0 0 6px !important;
                border-radius: 5px !important;
                border: 1px solid #0f2d59 !important;
                background: linear-gradient(90deg, #0f2d59 0%, #19427c 100%) !important;
                color: #ffffff !important;
                font-size: 12px !important;
                font-weight: 700 !important;
                line-height: 1 !important;
                letter-spacing: 0 !important;
                vertical-align: middle !important;
                white-space: nowrap !important;
                cursor: pointer !important;
                text-decoration: none !important;
                box-shadow: 0 1px 3px rgba(15, 45, 89, 0.18) !important;
                transition: background 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease !important;
            }

            .wrap > a.page-title-action.lx-ai-import-btn:hover,
            .wrap > a.page-title-action.lx-ai-import-btn:focus,
            .lx-ai-import-btn:hover,
            .lx-ai-import-btn:focus {
                background: #0066cc !important;
                border-color: #0052a3 !important;
                color: #ffffff !important;
                box-shadow: 0 2px 8px rgba(0, 102, 204, 0.25) !important;
                outline: none !important;
            }

            .lx-ai-import-btn .lx-ai-sparkle-icon {
                width: 14px;
                height: 14px;
                flex-shrink: 0;
                display: block;
                color: #ffcf33;
            }

            /* Modal Overlay */
            .lx-ai-modal-overlay {
                display: none;
                position: fixed;
                inset: 0;
                background: rgba(15, 23, 42, 0.62);
                backdrop-filter: blur(2px);
                z-index: 100050;
                align-items: center;
                justify-content: center;
                padding: 18px;
                box-sizing: border-box;
            }

            .lx-ai-modal-overlay.is-open {
                display: flex !important;
            }

            .lx-ai-modal {
                background: #ffffff;
                width: 100%;
                max-width: 900px;
                max-height: 92vh;
                border: 2px solid #0f2d59;
                border-radius: 6px;
                box-shadow: 0 20px 48px rgba(15, 23, 42, 0.26);
                display: flex;
                flex-direction: column;
                overflow: hidden;
                box-sizing: border-box;
                font-family: "Segoe UI", system-ui, -apple-system, Roboto, "Inter", "Noto Sans", "Hiragino Sans", sans-serif;
                color: #111827;
            }

            .lx-ai-modal *,
            .lx-ai-modal *::before,
            .lx-ai-modal *::after {
                box-sizing: border-box;
                font-style: normal;
            }

            .lx-ai-modal-header {
                padding: 12px 18px;
                background: linear-gradient(90deg, #0f2d59 0%, #19427c 100%);
                color: #ffffff;
                display: flex;
                align-items: center;
                justify-content: space-between;
                border-bottom: 1px solid #091d3b;
                flex-shrink: 0;
            }

            .lx-ai-modal-title-wrap {
                display: flex;
                align-items: center;
                gap: 10px;
                min-width: 0;
            }

            .lx-ai-modal-badge {
                background: #ffcf33;
                border: 1px solid #eab308;
                color: #111827;
                padding: 2px 8px;
                border-radius: 4px;
                font-size: 11px;
                font-weight: 800;
                letter-spacing: 0.01em;
                white-space: nowrap;
            }

            .lx-ai-modal-header h3 {
                margin: 0;
                font-size: 15.5px;
                font-weight: 700;
                color: #ffffff;
                display: flex;
                align-items: center;
                gap: 8px;
            }

            .lx-ai-modal-header h3::before {
                content: "";
                display: inline-block;
                width: 4px;
                height: 16px;
                border-radius: 2px;
                background: #ffcf33;
                flex-shrink: 0;
            }

            .lx-ai-modal-close {
                width: 30px;
                height: 30px;
                border-radius: 4px;
                background: rgba(255, 255, 255, 0.12);
                border: 1px solid rgba(255, 255, 255, 0.28);
                color: #ffffff;
                font-size: 20px;
                cursor: pointer;
                line-height: 1;
                padding: 0;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                transition: background-color 0.15s;
            }

            .lx-ai-modal-close:hover {
                background: rgba(255, 255, 255, 0.24);
                color: #ffffff;
            }

            /* Japanese 3-Step Progress Bar (Show Entire Process Upfront) */
            .lx-ai-jp-steps {
                display: grid;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                background: #ffffff;
                border-bottom: 1px solid #cbd4e1;
                flex-shrink: 0;
            }

            .lx-ai-jp-step-ind {
                display: flex;
                align-items: center;
                gap: 8px;
                padding: 9px 14px;
                font-size: 12px;
                font-weight: 600;
                color: #64748b;
                background: #f8fafc;
                border-right: 1px solid #dce3ec;
                font-variant-numeric: tabular-nums;
            }

            .lx-ai-jp-step-ind:last-child {
                border-right: 0;
            }

            .lx-ai-jp-step-num {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                width: 20px;
                height: 20px;
                border-radius: 4px;
                background: #e2e8f0;
                color: #475569;
                font-size: 11px;
                font-weight: 800;
                flex-shrink: 0;
            }

            .lx-ai-jp-step-ind.is-active {
                background: #eef5fc;
                color: #0f2d59;
                font-weight: 700;
                box-shadow: inset 0 -3px 0 #0066cc;
            }

            .lx-ai-jp-step-ind.is-active .lx-ai-jp-step-num {
                background: #0066cc;
                color: #ffffff;
            }

            .lx-ai-jp-step-ind.is-done {
                background: #ecfdf3;
                color: #008a36;
            }

            .lx-ai-jp-step-ind.is-done .lx-ai-jp-step-num {
                background: #008a36;
                color: #ffffff;
            }

            .lx-ai-modal-body {
                padding: 16px 18px;
                overflow-y: auto;
                flex: 1;
                background: #edf1f6;
            }

            /* Japanese Bento Module Card (明確な区切り) */
            .lx-ai-jp-card {
                background: #ffffff;
                border: 1px solid #cbd4e1;
                border-top: 3px solid #0f2d59;
                border-radius: 5px;
                margin-bottom: 12px;
                overflow: hidden;
            }

            .lx-ai-jp-card.is-accent-blue { border-top-color: #0066cc; }
            .lx-ai-jp-card.is-accent-green { border-top-color: #008a36; }
            .lx-ai-jp-card.is-accent-orange { border-top-color: #c75b00; }

            .lx-ai-jp-card-head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 8px;
                padding: 8px 13px;
                background: #f3f6fa;
                border-bottom: 1px solid #dce3ec;
                font-size: 12.5px;
                font-weight: 700;
                color: #0f2d59;
            }

            .lx-ai-jp-card-body {
                padding: 13px 14px;
            }

            .lx-ai-jp-req {
                display: inline-flex;
                align-items: center;
                padding: 1px 6px;
                border-radius: 3px;
                background: #fff1f2;
                border: 1px solid #f5b3ba;
                color: #d9001b;
                font-size: 10.5px;
                font-weight: 700;
                margin-left: 6px;
                vertical-align: middle;
            }

            .lx-ai-jp-opt {
                display: inline-flex;
                align-items: center;
                padding: 1px 6px;
                border-radius: 3px;
                background: #f1f5f9;
                border: 1px solid #cbd5e1;
                color: #475569;
                font-size: 10.5px;
                font-weight: 600;
                margin-left: 6px;
                vertical-align: middle;
            }

            .lx-ai-jp-char-cnt {
                font-size: 11px;
                font-weight: 700;
                color: #0066cc;
                font-variant-numeric: tabular-nums;
                float: right;
            }

            .lx-ai-jp-char-cnt.is-over {
                color: #d9001b;
            }

            /* Form Elements */
            .lx-ai-form-group {
                margin-bottom: 12px;
            }

            .lx-ai-form-group:last-child {
                margin-bottom: 0;
            }

            .lx-ai-form-group label {
                display: block;
                font-size: 12.5px;
                font-weight: 700;
                color: #111827;
                margin-bottom: 5px;
            }

            .lx-ai-form-group .lx-ai-desc {
                font-size: 12px;
                color: #4b5563;
                margin-top: 5px;
                line-height: 1.5;
            }

            .lx-ai-form-group input[type="text"],
            .lx-ai-form-group input[type="url"],
            .lx-ai-form-group input[type="number"],
            .lx-ai-form-group select,
            .lx-ai-form-group textarea {
                width: 100%;
                padding: 7px 10px;
                border: 1px solid #aebacf;
                border-radius: 4px;
                font-size: 13px;
                font-family: inherit;
                background: #ffffff;
                color: #111827;
                box-sizing: border-box;
                transition: border-color 0.15s, box-shadow 0.15s;
            }

            .lx-ai-form-group input:focus,
            .lx-ai-form-group select:focus,
            .lx-ai-form-group textarea:focus {
                border-color: #0066cc;
                box-shadow: 0 0 0 2px rgba(0, 102, 204, 0.15);
                outline: none;
            }

            .lx-ai-grid-2 {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 12px;
            }

            @media (max-width: 680px) {
                .lx-ai-grid-2,
                .lx-ai-jp-steps {
                    grid-template-columns: 1fr;
                }
            }

            /* Mode Switcher Tabs (Framed Japanese Tabs) */
            .lx-ai-mode-toggle {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 8px;
                margin-bottom: 12px;
            }

            .lx-ai-mode-btn {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 7px;
                padding: 10px 14px;
                font-size: 13px;
                font-weight: 700;
                border: 1px solid #cbd4e1;
                border-radius: 5px;
                background: #ffffff;
                color: #374151;
                cursor: pointer;
                transition: all 0.15s ease;
            }

            .lx-ai-mode-btn:hover {
                border-color: #0066cc;
                background: #eef5fc;
                color: #0f2d59;
            }

            .lx-ai-mode-btn.is-active {
                background: #0f2d59;
                border-color: #0f2d59;
                color: #ffffff;
                box-shadow: 0 2px 5px rgba(15, 45, 89, 0.18);
            }

            .lx-ai-mode-btn .dashicons {
                font-size: 16px;
                width: 16px;
                height: 16px;
                line-height: 16px;
            }

            /* Image Selector */
            .lx-ai-img-preview-wrap {
                display: flex;
                align-items: center;
                gap: 12px;
                margin-top: 8px;
            }

            .lx-ai-img-thumb {
                width: 58px;
                height: 58px;
                border-radius: 4px;
                border: 1px solid #cbd4e1;
                object-fit: cover;
                background: #ffffff;
                display: none;
            }

            /* SERP Box */
            .lx-ai-serp-box {
                background: #ffffff;
                border: 1px solid #cbd4e1;
                border-radius: 4px;
                padding: 11px 14px;
                margin-top: 6px;
            }

            .lx-ai-serp-url {
                font-size: 12px;
                color: #202124;
                margin-bottom: 3px;
                display: flex;
                align-items: center;
                gap: 4px;
            }

            .lx-ai-serp-title {
                font-size: 15.5px;
                color: #1a0dab;
                font-weight: 600;
                margin: 0 0 3px 0;
                line-height: 1.35;
            }

            .lx-ai-serp-desc {
                font-size: 12.5px;
                color: #4d5156;
                line-height: 1.45;
                margin: 0;
            }

            /* Japanese Info-Table for Specs */
            .lx-ai-specs-table {
                width: 100%;
                border-collapse: collapse;
                background: #ffffff;
                border: 1px solid #cbd4e1;
            }

            .lx-ai-specs-table th,
            .lx-ai-specs-table td {
                padding: 7px 11px;
                font-size: 12.5px;
                border-bottom: 1px solid #dce3ec;
                border-right: 1px solid #dce3ec;
                text-align: left;
            }

            .lx-ai-specs-table th:last-child,
            .lx-ai-specs-table td:last-child {
                border-right: 0;
            }

            .lx-ai-specs-table th {
                background: #eef3f9;
                font-weight: 700;
                color: #0f2d59;
                width: 34%;
            }

            .lx-ai-specs-table td:first-child {
                background: #f8fafc;
                font-weight: 600;
                color: #0f2d59;
                width: 34%;
            }

            /* Modal Footer */
            .lx-ai-modal-footer {
                padding: 12px 18px;
                background: #eef3f9;
                border-top: 1px solid #cbd4e1;
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-shrink: 0;
            }

            .lx-ai-btn {
                height: 34px;
                padding: 0 15px;
                border-radius: 5px;
                font-size: 12.5px;
                font-weight: 700;
                cursor: pointer;
                transition: all 0.15s ease;
                border: 1px solid transparent;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 6px;
                text-decoration: none;
                line-height: 1;
            }

            .lx-ai-btn .dashicons {
                font-size: 15px;
                width: 15px;
                height: 15px;
                line-height: 15px;
            }

            .lx-ai-btn-primary {
                background: #0f2d59;
                border-color: #0f2d59;
                color: #ffffff;
            }

            .lx-ai-btn-primary:hover {
                background: #0066cc;
                border-color: #0052a3;
                color: #ffffff;
            }

            .lx-ai-btn-success {
                background: #008a36;
                border-color: #00732d;
                color: #ffffff;
            }

            .lx-ai-btn-success:hover {
                background: #00732d;
                color: #ffffff;
            }

            .lx-ai-btn-secondary {
                background: #ffffff;
                border-color: #aebacf;
                color: #1f2937;
            }

            .lx-ai-btn-secondary:hover {
                background: #eef5fc;
                border-color: #0066cc;
                color: #0f2d59;
            }

            .lx-ai-btn:disabled {
                opacity: 0.6;
                cursor: not-allowed;
            }

            /* Spinner */
            .lx-ai-spinner {
                display: inline-block;
                width: 14px;
                height: 14px;
                border: 2px solid rgba(255, 255, 255, 0.3);
                border-radius: 50%;
                border-top-color: #ffffff;
                animation: lxAiSpin 0.8s linear infinite;
            }

            @keyframes lxAiSpin {
                to {
                    transform: rotate(360deg);
                }
            }

            /* Step containers */
            .lx-ai-step {
                display: none;
            }

            .lx-ai-step.is-active {
                display: block;
            }

            /* Success State */
            .lx-ai-success-box {
                background: #ffffff;
                border: 1px solid #8fd4a9;
                border-top: 4px solid #008a36;
                border-radius: 6px;
                text-align: center;
                padding: 28px 20px;
            }

            .lx-ai-success-icon {
                width: 58px;
                height: 58px;
                background: #ecfdf3;
                border: 2px solid #8fd4a9;
                color: #008a36;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 28px;
                margin: 0 auto 14px;
            }

            /* Web Image Picker Styles (Dense Japanese Thumbnail Grid) */
            .lx-ai-web-img-grid {
                display: grid;
                grid-template-columns: repeat(4, 1fr);
                gap: 10px;
                max-height: 410px;
                overflow-y: auto;
                padding: 4px 2px;
            }

            @media (max-width: 640px) {
                .lx-ai-web-img-grid {
                    grid-template-columns: repeat(2, 1fr);
                }
            }

            .lx-ai-web-img-card {
                border: 1px solid #cbd4e1;
                border-radius: 5px;
                overflow: hidden;
                cursor: pointer;
                background: #ffffff;
                transition: all 0.15s;
                display: flex;
                flex-direction: column;
                position: relative;
            }

            .lx-ai-web-img-card:hover {
                border-color: #0066cc;
                box-shadow: 0 3px 10px rgba(0, 102, 204, 0.16);
            }

            .lx-ai-web-img-card.is-selected {
                border: 2px solid #0066cc;
                box-shadow: 0 0 0 2px rgba(0, 102, 204, 0.18);
            }

            .lx-ai-web-img-thumb-wrap {
                width: 100%;
                padding-bottom: 75%;
                position: relative;
                background: #f1f5f9;
            }

            .lx-ai-web-img-thumb-wrap img {
                position: absolute;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                object-fit: cover;
            }

            .lx-ai-web-img-meta {
                padding: 5px 8px;
                font-size: 11px;
                color: #374151;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
                background: #f8fafc;
                border-top: 1px solid #dce3ec;
            }

            .lx-ai-web-img-badge {
                position: absolute;
                top: 4px;
                right: 4px;
                background: rgba(15, 45, 89, 0.85);
                color: #ffffff;
                font-size: 10px;
                font-weight: 600;
                padding: 1px 6px;
                border-radius: 3px;
                max-width: 82%;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            /* LX AI Mini Rich Editor */
            .lx-ai-editor-wrap {
                border: 1px solid #aebacf;
                border-radius: 5px;
                background: #ffffff;
                overflow: hidden;
                transition: border-color 0.15s, box-shadow 0.15s;
            }

            .lx-ai-editor-wrap:focus-within {
                border-color: #0066cc;
                box-shadow: 0 0 0 2px rgba(0, 102, 204, 0.15);
            }

            .lx-ai-editor-header {
                background: #f3f6fa;
                border-bottom: 1px solid #cbd4e1;
                padding: 6px 10px;
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 8px;
                flex-wrap: wrap;
            }

            .lx-ai-editor-toolbar-tools {
                display: flex;
                align-items: center;
                gap: 4px;
                flex-wrap: wrap;
            }

            .lx-ai-editor-select {
                height: 28px;
                padding: 2px 8px;
                font-size: 12px;
                border: 1px solid #aebacf;
                border-radius: 4px;
                background: #ffffff;
                color: #111827;
                outline: none;
                cursor: pointer;
            }

            .lx-ai-toolbar-btn {
                width: 28px;
                height: 28px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                background: #ffffff;
                border: 1px solid #cbd4e1;
                border-radius: 4px;
                color: #374151;
                font-size: 13px;
                cursor: pointer;
                transition: all 0.14s;
                padding: 0;
            }

            .lx-ai-toolbar-btn:hover {
                background: #eef5fc;
                border-color: #0066cc;
                color: #0f2d59;
            }

            .lx-ai-toolbar-btn .dashicons {
                font-size: 15px;
                width: 15px;
                height: 15px;
                line-height: 15px;
            }

            .lx-ai-toolbar-sep {
                width: 1px;
                height: 18px;
                background: #cbd4e1;
                margin: 0 4px;
            }

            .lx-ai-editor-tabs {
                display: flex;
                gap: 2px;
                background: #dce3ec;
                padding: 2px;
                border-radius: 4px;
            }

            .lx-ai-editor-tab {
                padding: 3px 10px;
                font-size: 11px;
                font-weight: 700;
                border: none;
                background: transparent;
                color: #475569;
                border-radius: 3px;
                cursor: pointer;
                transition: all 0.14s;
            }

            .lx-ai-editor-tab.is-active {
                background: #0f2d59;
                color: #ffffff;
            }

            .lx-ai-editor-content {
                padding: 12px 14px;
                outline: none;
                font-size: 13px;
                line-height: 1.7;
                color: #111827;
                overflow-y: auto;
                background: #ffffff;
                box-sizing: border-box;
            }

            .lx-ai-editor-content p {
                margin: 0 0 10px 0;
            }

            .lx-ai-editor-content p:last-child {
                margin-bottom: 0;
            }

            .lx-ai-editor-content h2 {
                font-size: 16px;
                font-weight: 700;
                color: #0f2d59;
                margin: 14px 0 8px 0;
                padding-bottom: 4px;
                border-bottom: 1px solid #dce3ec;
            }

            .lx-ai-editor-content h3 {
                font-size: 14.5px;
                font-weight: 700;
                color: #111827;
                margin: 12px 0 6px 0;
            }

            .lx-ai-editor-content h4 {
                font-size: 13px;
                font-weight: 700;
                color: #334155;
                margin: 10px 0 4px 0;
            }

            .lx-ai-editor-content ul,
            .lx-ai-editor-content ol {
                margin: 0 0 12px 0;
                padding-left: 22px;
            }

            .lx-ai-editor-content ul {
                list-style-type: disc;
            }

            .lx-ai-editor-content ol {
                list-style-type: decimal;
            }

            .lx-ai-editor-content li {
                margin-bottom: 4px;
            }

            .lx-ai-editor-content table {
                width: 100%;
                border-collapse: collapse;
                margin: 12px 0;
                font-size: 12px;
            }

            .lx-ai-editor-content th,
            .lx-ai-editor-content td {
                border: 1px solid #cbd4e1;
                padding: 6px 10px;
                text-align: left;
            }

            .lx-ai-editor-content th {
                background: #eef3f9;
                font-weight: 700;
                color: #0f2d59;
            }

            .lx-ai-editor-content a {
                color: #0066cc;
                text-decoration: underline;
            }

            .lx-ai-editor-source {
                width: 100%;
                padding: 12px 14px;
                font-family: Consolas, Monaco, "Courier New", Courier, monospace;
                font-size: 12px;
                line-height: 1.5;
                color: #1f2937;
                background: #f8fafc;
                border: none;
                box-sizing: border-box;
                outline: none;
                resize: vertical;
            }
        </style>

        <!-- Modal Structure -->
        <div id="lx-ai-product-modal" class="lx-ai-modal-overlay">
            <div class="lx-ai-modal">
                <!-- Header -->
                <div class="lx-ai-modal-header">
                    <div class="lx-ai-modal-title-wrap">
                        <h3>Import Sản Phẩm Bằng AI</h3>
                        <span class="lx-ai-modal-badge">AI · JSON Chuẩn SEO</span>
                    </div>
                    <button type="button" class="lx-ai-modal-close" id="lx-ai-modal-close-btn" aria-label="Đóng">&times;</button>
                </div>

                <?php if ($has_ai_key): ?>
                <!-- 3-Step Process Strip (安心: Show Entire Process Upfront) -->
                <div class="lx-ai-jp-steps" aria-label="Tiến trình Import sản phẩm bằng AI">
                    <div class="lx-ai-jp-step-ind is-active" data-step-ind="1">
                        <span class="lx-ai-jp-step-num">1</span>
                        <span>Nhập thông tin / URL</span>
                    </div>
                    <div class="lx-ai-jp-step-ind" data-step-ind="2">
                        <span class="lx-ai-jp-step-num">2</span>
                        <span>Kiểm tra &amp; Tinh chỉnh (Xác nhận)</span>
                    </div>
                    <div class="lx-ai-jp-step-ind" data-step-ind="3">
                        <span class="lx-ai-jp-step-num">3</span>
                        <span>Hoàn tất lưu WooCommerce</span>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Body -->
                <div class="lx-ai-modal-body">
                    <?php if (!$has_ai_key): ?>
                        <div class="lx-ai-jp-card" style="border-top-color:#d9001b;">
                            <div class="lx-ai-jp-card-head" style="background:#fff1f2; color:#b91c1c;">
                                <span>Chưa cấu hình Gemini API Key</span>
                            </div>
                            <div class="lx-ai-jp-card-body" style="font-size:13px; color:#374151; line-height:1.6;">
                                Vui lòng cấu hình API Key tại
                                <a href="<?php echo admin_url('admin.php?page=theme-settings-general'); ?>" target="_blank"
                                    style="color:#0066cc; font-weight:700; text-decoration:underline;">Theme Settings &rarr; Cài đặt chung &rarr; Gemini API Keys</a>
                                để sử dụng chức năng Import sản phẩm bằng AI.
                            </div>
                        </div>
                    <?php else: ?>

                        <!-- STEP 1: FORM NHẬP THÔNG TIN -->
                        <div id="lx-ai-step-1" class="lx-ai-step is-active">
                            <!-- Switcher Chế độ nhập -->
                            <div class="lx-ai-mode-toggle">
                                <button type="button" class="lx-ai-mode-btn is-active" data-mode="idea">
                                    <span class="dashicons dashicons-lightbulb"></span> Tạo từ Ý tưởng / Từ khóa
                                </button>
                                <button type="button" class="lx-ai-mode-btn" data-mode="url">
                                    <span class="dashicons dashicons-admin-links"></span> Import từ URL đối thủ
                                </button>
                            </div>

                            <!-- Bento Card 1: Nguồn dữ liệu chính -->
                            <div class="lx-ai-jp-card is-accent-blue">
                                <div class="lx-ai-jp-card-head">
                                    <span>1. Nguồn dữ liệu sản phẩm</span>
                                    <span class="lx-ai-jp-req">Bắt buộc</span>
                                </div>
                                <div class="lx-ai-jp-card-body">
                                    <!-- Chế độ 1: Tên / Ý tưởng sản phẩm -->
                                    <div id="lx-ai-box-mode-idea" class="lx-ai-form-group">
                                        <label for="lx-ai-product-name">Tên hoặc Ý tưởng sản phẩm / Từ khóa chính <span class="lx-ai-jp-req">Bắt buộc</span></label>
                                        <input type="text" id="lx-ai-product-name"
                                            placeholder="Ví dụ: Ống nhựa gân xoắn HDPE 2 lớp phi 110/90 chịu lực, hoặc Serum dưỡng ẩm B5 phục hồi da..." />
                                        <div class="lx-ai-desc">Nhập tên sản phẩm hoặc từ khóa trọng tâm. AI sẽ phân tích và tạo tiêu đề chuẩn SEO, mô tả chi tiết và bảng thông số kỹ thuật đầy đủ.</div>
                                    </div>

                                    <!-- Chế độ 2: Import từ URL đối thủ -->
                                    <div id="lx-ai-box-mode-url" class="lx-ai-form-group" style="display:none;">
                                        <label for="lx-ai-competitor-url">Đường dẫn trang sản phẩm đối thủ (URL) <span class="lx-ai-jp-req">Bắt buộc</span></label>
                                        <div style="display:flex; gap:8px;">
                                            <input type="url" id="lx-ai-competitor-url"
                                                placeholder="https://doithu.com/san-pham/... (Dán link sản phẩm bất kỳ)" style="flex:1;" />
                                            <button type="button" class="lx-ai-btn lx-ai-btn-secondary" id="lx-ai-paste-url-btn"
                                                title="Dán nhanh liên kết từ Clipboard" style="white-space:nowrap;">
                                                <span class="dashicons dashicons-clipboard"></span> Dán link
                                            </button>
                                        </div>
                                        <div class="lx-ai-desc"
                                            style="background:#eef5fc; border:1px solid #9ec5ed; border-left:4px solid #0066cc; border-radius:4px; padding:9px 12px; margin-top:9px; color:#0f2d59; font-size:12px; line-height:1.55;">
                                            <strong>Quy trình xử lý tự động (An toàn &amp; Độc nhất):</strong>
                                            <ul style="margin:4px 0 0 16px; padding:0; list-style-type:disc;">
                                                <li>Tự động lấy ảnh nổi bật của sản phẩm và bóc tách toàn bộ thông số kỹ thuật, giá bán.</li>
                                                <li><strong>Viết lại 100%</strong> nội dung &amp; SEO sang văn phong mới, tránh trùng lặp nội dung Google.</li>
                                                <li><strong>Lược bỏ hoàn toàn</strong> số điện thoại, Zalo, hotline, địa chỉ và thương hiệu đối thủ.</li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Bento Card 2: Cấu hình văn phong & xuất bản -->
                            <div class="lx-ai-jp-card">
                                <div class="lx-ai-jp-card-head">
                                    <span>2. Cấu hình bài viết &amp; Trạng thái xuất bản</span>
                                    <span class="lx-ai-jp-req">Bắt buộc</span>
                                </div>
                                <div class="lx-ai-jp-card-body">
                                    <div class="lx-ai-grid-2">
                                        <div class="lx-ai-form-group">
                                            <label for="lx-ai-tone">Phong cách viết bài (Tone)</label>
                                            <select id="lx-ai-tone">
                                                <option value="professional" selected>Chuyên nghiệp &amp; Chuẩn SEO E-Commerce</option>
                                                <option value="technical">Kỹ thuật chuyên sâu &amp; Thông số chính xác</option>
                                                <option value="high_converting">Bán hàng cuốn hút &amp; Thuyết phục cao (USP)</option>
                                                <option value="luxury">Sang trọng, Tinh tế &amp; Đẳng cấp</option>
                                            </select>
                                        </div>
                                        <div class="lx-ai-form-group">
                                            <label for="lx-ai-status">Trạng thái xuất bản</label>
                                            <select id="lx-ai-status">
                                                <option value="publish" selected>Xuất bản ngay (Publish)</option>
                                                <option value="draft">Lưu bản nháp (Draft)</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Bento Card 3: Thông tin bổ sung (Chỉ hiển thị ở Idea Mode) -->
                            <div id="lx-ai-box-idea-fields" class="lx-ai-jp-card">
                                <div class="lx-ai-jp-card-head">
                                    <span>3. Phân loại, Giá bán &amp; Ảnh đại diện</span>
                                    <span class="lx-ai-jp-opt">Tùy chọn</span>
                                </div>
                                <div class="lx-ai-jp-card-body">
                                    <div class="lx-ai-form-group">
                                        <label for="lx-ai-category-select">Danh mục sản phẩm</label>
                                        <select id="lx-ai-category-select">
                                            <option value="">-- AI tự động gợi ý danh mục --</option>
                                            <?php if (!empty($product_cats) && !is_wp_error($product_cats)): ?>
                                                <?php foreach ($product_cats as $cat): ?>
                                                    <option value="<?php echo esc_attr($cat->term_id); ?>">
                                                        <?php echo esc_html($cat->name); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                            <option value="__new__">+ Nhập tên danh mục mới...</option>
                                        </select>
                                        <input type="text" id="lx-ai-new-category-input" placeholder="Nhập tên danh mục mới..."
                                            style="display:none; margin-top: 6px;" />
                                    </div>

                                    <div class="lx-ai-grid-2">
                                        <div class="lx-ai-form-group">
                                            <label for="lx-ai-regular-price">Giá niêm yết (VNĐ)</label>
                                            <input type="text" inputmode="numeric" class="lx-ai-price-input" id="lx-ai-regular-price"
                                                placeholder="Ví dụ: 250,000 (Để trống: AI tự gợi ý)" />
                                        </div>
                                        <div class="lx-ai-form-group">
                                            <label for="lx-ai-sale-price">Giá khuyến mãi (VNĐ)</label>
                                            <input type="text" inputmode="numeric" class="lx-ai-price-input" id="lx-ai-sale-price"
                                                placeholder="Ví dụ: 199,000 (Tùy chọn)" />
                                        </div>
                                    </div>

                                    <div class="lx-ai-form-group">
                                        <label for="lx-ai-specs-notes">Đặc điểm nổi bật / Thông số kỹ thuật / Cam kết</label>
                                        <textarea id="lx-ai-specs-notes" rows="3"
                                            placeholder="Ghi chú nhanh các đặc tính hoặc thông số kỹ thuật (Ví dụ: Chịu áp suất PN10, chiều dài cuộn 50m, bảo hành 12 tháng, chứng nhận ISO 9001)..."></textarea>
                                    </div>

                                    <div class="lx-ai-form-group">
                                        <label>Ảnh đại diện sản phẩm</label>
                                        <div class="lx-ai-img-source-selector"
                                            style="display:flex; gap:10px; margin-bottom:8px; flex-wrap:wrap;">
                                            <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer; font-weight:600; font-size:12px; color:#0f2d59; background:#f8fafc; border:1px solid #cbd4e1; padding:5px 10px; border-radius:4px; margin:0;">
                                                <input type="radio" name="lx_ai_img_source" value="auto" checked style="margin:0;" />
                                                <span class="dashicons dashicons-admin-site-alt3" style="color:#0066cc; font-size:15px;"></span>
                                                Tự động lấy ảnh trên mạng
                                            </label>
                                            <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer; font-weight:600; font-size:12px; color:#374151; background:#f8fafc; border:1px solid #cbd4e1; padding:5px 10px; border-radius:4px; margin:0;">
                                                <input type="radio" name="lx_ai_img_source" value="media" style="margin:0;" />
                                                <span class="dashicons dashicons-format-image" style="color:#0f2d59; font-size:15px;"></span>
                                                Chọn từ Media
                                            </label>
                                            <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer; font-weight:600; font-size:12px; color:#4b5563; background:#f8fafc; border:1px solid #cbd4e1; padding:5px 10px; border-radius:4px; margin:0;">
                                                <input type="radio" name="lx_ai_img_source" value="none" style="margin:0;" />
                                                <span class="dashicons dashicons-no-alt" style="color:#64748b; font-size:15px;"></span>
                                                Không dùng
                                            </label>
                                        </div>

                                        <input type="hidden" id="lx-ai-thumbnail-id" value="" />
                                        <input type="hidden" id="lx-ai-web-image-url" value="" />

                                        <div id="lx-ai-img-auto-note"
                                            style="font-size:12px; color:#0f2d59; background:#eef5fc; border:1px solid #9ec5ed; border-radius:4px; padding:7px 10px; display:flex; align-items:center; justify-content:space-between; gap:8px;">
                                            <span>AI sẽ tự động tìm ảnh thực tế phù hợp nhất trên Internet.</span>
                                            <button type="button" class="lx-ai-btn lx-ai-btn-secondary"
                                                id="lx-ai-quick-search-web-img-btn"
                                                style="height:28px; font-size:11.5px; padding:0 10px; white-space:nowrap;">
                                                <span class="dashicons dashicons-search" style="font-size:13px;"></span> Chọn ngay
                                            </button>
                                        </div>

                                        <div class="lx-ai-img-preview-wrap" id="lx-ai-img-preview-box" style="display:none;">
                                            <img id="lx-ai-img-thumb" class="lx-ai-img-thumb" src="" alt="Thumbnail"
                                                referrerpolicy="no-referrer" />
                                            <div style="display:flex; flex-direction:column; gap:5px;">
                                                <span id="lx-ai-img-status-badge"
                                                    style="font-size:11.5px; color:#0f2d59; font-weight:700;"></span>
                                                <div style="display:flex; gap:6px;">
                                                    <button type="button" class="lx-ai-btn lx-ai-btn-secondary"
                                                        id="lx-ai-select-img-btn" style="height:28px; font-size:11.5px; padding:0 10px;">
                                                        <span class="dashicons dashicons-format-image"></span> Chọn ảnh từ Media
                                                    </button>
                                                    <button type="button" class="lx-ai-btn lx-ai-btn-secondary"
                                                        id="lx-ai-remove-img-btn"
                                                        style="color:#d9001b; border-color:#f5b3ba; height:28px; font-size:11.5px; padding:0 10px;">
                                                        Xóa
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- STEP 2: XEM TRƯỚC VÀ TINH CHỈNH (確認 - BENTO VERIFICATION) -->
                        <div id="lx-ai-step-2" class="lx-ai-step">
                            <div
                                style="background:#ecfdf3; border:1px solid #8fd4a9; border-left:4px solid #008a36; border-radius:4px; padding:9px 13px; margin-bottom:12px; color:#065f46; display:flex; align-items:center; justify-content:space-between; gap:10px;">
                                <div style="display:flex; align-items:center; gap:8px; font-size:12.5px; font-weight:700;">
                                    <span class="dashicons dashicons-yes-alt" style="font-size:17px; color:#008a36;"></span>
                                    <span>AI đã tạo dữ liệu JSON chuẩn xác. Vui lòng kiểm tra &amp; xác nhận thông tin trước khi lưu vào WooCommerce.</span>
                                </div>
                                <span style="background:#ffffff; color:#008a36; border:1px solid #8fd4a9; padding:2px 8px; border-radius:3px; font-size:11px; font-weight:700; white-space:nowrap;">Hợp lệ</span>
                            </div>

                            <!-- Bento 1: Ảnh & Thông tin định danh, Giá -->
                            <div class="lx-ai-jp-card">
                                <div class="lx-ai-jp-card-head">
                                    <span>1. Hình ảnh, Định danh &amp; Giá bán</span>
                                    <span id="lx-ai-preview-img-source-label"
                                        style="font-size:11px; font-weight:700; color:#0066cc; background:#eef5fc; border:1px solid #9ec5ed; padding:1px 8px; border-radius:3px;">
                                        Ảnh tự động từ Internet
                                    </span>
                                </div>
                                <div class="lx-ai-jp-card-body">
                                    <div style="display:flex; align-items:center; gap:14px; padding-bottom:12px; margin-bottom:12px; border-bottom:1px dashed #cbd4e1;">
                                        <div
                                            style="width:70px; height:70px; border-radius:4px; border:1px solid #cbd4e1; overflow:hidden; background:#f8fafc; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                                            <img id="lx-ai-preview-img-thumb" src="" alt="Thumbnail" referrerpolicy="no-referrer"
                                                style="width:100%; height:100%; object-fit:cover; display:none;" />
                                            <span id="lx-ai-preview-no-img-text"
                                                style="font-size:11px; color:#64748b; text-align:center; padding:4px;">Chưa có ảnh</span>
                                        </div>
                                        <div style="display:flex; flex-direction:column; gap:6px; flex-grow:1;">
                                            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                                <button type="button" class="lx-ai-btn lx-ai-btn-secondary"
                                                    id="lx-ai-step2-search-web-img-btn" style="height:30px; font-size:12px; padding:0 10px;">
                                                    <span class="dashicons dashicons-admin-site-alt3" style="color:#0066cc;"></span> Đổi ảnh trên mạng
                                                </button>
                                                <button type="button" class="lx-ai-btn lx-ai-btn-secondary"
                                                    id="lx-ai-step2-select-media-img-btn" style="height:30px; font-size:12px; padding:0 10px;">
                                                    <span class="dashicons dashicons-format-image" style="color:#0f2d59;"></span> Chọn từ Media
                                                </button>
                                                <button type="button" class="lx-ai-btn lx-ai-btn-secondary"
                                                    id="lx-ai-step2-remove-img-btn"
                                                    style="height:30px; font-size:12px; padding:0 10px; color:#d9001b; border-color:#f5b3ba;">
                                                    <span class="dashicons dashicons-trash"></span> Bỏ ảnh
                                                </button>
                                            </div>
                                            <div id="lx-ai-preview-img-desc" style="font-size:11.5px; color:#4b5563; line-height:1.4;">
                                                Ảnh sẽ được tải về máy chủ và lưu vào Thư viện Media khi bạn bấm "Lưu &amp; Tạo sản phẩm".
                                            </div>
                                        </div>
                                    </div>

                                    <div class="lx-ai-form-group">
                                        <label for="lx-ai-preview-name">Tiêu đề sản phẩm <span class="lx-ai-jp-req">Bắt buộc</span></label>
                                        <input type="text" id="lx-ai-preview-name" />
                                    </div>

                                    <div class="lx-ai-grid-2">
                                        <div class="lx-ai-form-group">
                                            <label for="lx-ai-preview-slug">Đường dẫn Slug</label>
                                            <input type="text" id="lx-ai-preview-slug" />
                                        </div>
                                        <div class="lx-ai-form-group">
                                            <label for="lx-ai-preview-sku">Mã SKU</label>
                                            <input type="text" id="lx-ai-preview-sku" />
                                        </div>
                                    </div>

                                    <div class="lx-ai-grid-2">
                                        <div class="lx-ai-form-group">
                                            <label for="lx-ai-preview-regular-price">Giá niêm yết (VNĐ)</label>
                                            <input type="text" inputmode="numeric" class="lx-ai-price-input"
                                                id="lx-ai-preview-regular-price" placeholder="Để trống giá (tự điều chỉnh sau)" />
                                        </div>
                                        <div class="lx-ai-form-group">
                                            <label for="lx-ai-preview-sale-price">Giá khuyến mãi (VNĐ)</label>
                                            <input type="text" inputmode="numeric" class="lx-ai-price-input" id="lx-ai-preview-sale-price"
                                                placeholder="Để trống nếu không có KM" />
                                        </div>
                                    </div>

                                    <div class="lx-ai-form-group">
                                        <label for="lx-ai-preview-tags">Từ khóa SEO / Thẻ Tags (phân tách bằng dấu phẩy)</label>
                                        <input type="text" id="lx-ai-preview-tags" />
                                    </div>
                                </div>
                            </div>

                            <!-- Bento 2: Cấu hình SEO & Google SERP -->
                            <div class="lx-ai-jp-card is-accent-blue">
                                <div class="lx-ai-jp-card-head">
                                    <span>2. Tối ưu SEO &amp; Xem trước Google Search</span>
                                </div>
                                <div class="lx-ai-jp-card-body">
                                    <div class="lx-ai-form-group">
                                        <label>Xem trước hiển thị Google Search (SEO Snippet)</label>
                                        <div class="lx-ai-serp-box">
                                            <div class="lx-ai-serp-url">
                                                <?php echo home_url('/'); ?> &rsaquo; san-pham &rsaquo; <span
                                                    id="lx-ai-serp-slug-preview">...</span>
                                            </div>
                                            <h4 class="lx-ai-serp-title" id="lx-ai-serp-title-preview">Tiêu đề SEO</h4>
                                            <p class="lx-ai-serp-desc" id="lx-ai-serp-desc-preview">Đoạn mô tả SEO ngắn gọn...</p>
                                        </div>
                                    </div>

                                    <div class="lx-ai-grid-2">
                                        <div class="lx-ai-form-group">
                                            <label for="lx-ai-preview-seo-title">SEO Title <span class="lx-ai-jp-char-cnt" id="lx-ai-seo-title-cnt">0/60</span></label>
                                            <input type="text" id="lx-ai-preview-seo-title" />
                                        </div>
                                        <div class="lx-ai-form-group">
                                            <label for="lx-ai-preview-focus-kw">Từ khóa chính (Focus Keyword)</label>
                                            <input type="text" id="lx-ai-preview-focus-kw" />
                                        </div>
                                    </div>

                                    <div class="lx-ai-form-group">
                                        <label for="lx-ai-preview-meta-desc">Meta Description <span class="lx-ai-jp-char-cnt" id="lx-ai-meta-desc-cnt">0/160</span></label>
                                        <textarea id="lx-ai-preview-meta-desc" rows="2"></textarea>
                                    </div>
                                </div>
                            </div>

                            <!-- Bento 3: Nội dung mô tả & Thông số kỹ thuật -->
                            <div class="lx-ai-jp-card is-accent-green">
                                <div class="lx-ai-jp-card-head">
                                    <span>3. Nội dung mô tả &amp; Thông số kỹ thuật</span>
                                </div>
                                <div class="lx-ai-jp-card-body">
                                    <div class="lx-ai-form-group">
                                        <label>Mô tả ngắn sản phẩm (Short Description) <span
                                                style="font-size:11px; font-weight:700; color:#008a36; background:#ecfdf3; padding:1px 7px; border-radius:3px; border:1px solid #8fd4a9; margin-left:6px;">Danh sách &lt;ul&gt; &gt; &lt;li&gt;</span></label>
                                        <div class="lx-ai-editor-wrap" id="lx-ai-wrap-short-desc">
                                            <div class="lx-ai-editor-header">
                                                <div class="lx-ai-editor-toolbar-tools">
                                                    <select class="lx-ai-editor-select lx-ai-format-select" title="Định dạng">
                                                        <option value="p">Đoạn văn (Paragraph)</option>
                                                        <option value="h2">Tiêu đề 2 (H2)</option>
                                                        <option value="h3">Tiêu đề 3 (H3)</option>
                                                        <option value="h4">Tiêu đề 4 (H4)</option>
                                                    </select>
                                                    <div class="lx-ai-toolbar-sep"></div>
                                                    <button type="button" class="lx-ai-toolbar-btn" data-cmd="bold"
                                                        title="In đậm (Bold)"><b>B</b></button>
                                                    <button type="button" class="lx-ai-toolbar-btn" data-cmd="italic"
                                                        title="In nghiêng (Italic)"><b>I</b></button>
                                                    <button type="button" class="lx-ai-toolbar-btn" data-cmd="underline"
                                                        title="Gạch chân (Underline)"><u>U</u></button>
                                                    <div class="lx-ai-toolbar-sep"></div>
                                                    <button type="button" class="lx-ai-toolbar-btn" data-cmd="insertUnorderedList"
                                                        title="Danh sách chấm (Bullet List)"><span
                                                            class="dashicons dashicons-editor-ul"></span></button>
                                                    <button type="button" class="lx-ai-toolbar-btn" data-cmd="insertOrderedList"
                                                        title="Danh sách số (Numbered List)"><span
                                                            class="dashicons dashicons-editor-ol"></span></button>
                                                    <div class="lx-ai-toolbar-sep"></div>
                                                    <button type="button" class="lx-ai-toolbar-btn" data-cmd="createLink"
                                                        title="Chèn link"><span class="dashicons dashicons-admin-links"></span></button>
                                                    <button type="button" class="lx-ai-toolbar-btn" data-cmd="unlink" title="Gỡ link"><span
                                                            class="dashicons dashicons-editor-unlink"></span></button>
                                                    <button type="button" class="lx-ai-toolbar-btn" data-cmd="removeFormat"
                                                        title="Xóa định dạng"><span
                                                            class="dashicons dashicons-editor-removeformatting"></span></button>
                                                </div>
                                                <div class="lx-ai-editor-tabs">
                                                    <button type="button" class="lx-ai-editor-tab is-active lx-ai-tab-visual">Trực quan</button>
                                                    <button type="button" class="lx-ai-editor-tab lx-ai-tab-html">Mã HTML</button>
                                                </div>
                                            </div>
                                            <div class="lx-ai-editor-content" contenteditable="true" spellcheck="false"
                                                style="min-height: 100px; max-height: 180px;"></div>
                                            <textarea class="lx-ai-editor-source" id="lx-ai-preview-short-desc" rows="4"
                                                style="display:none;"></textarea>
                                        </div>
                                    </div>

                                    <div class="lx-ai-form-group">
                                        <label>Mô tả chi tiết sản phẩm chuẩn SEO (HTML Content)</label>
                                        <div class="lx-ai-editor-wrap" id="lx-ai-wrap-description">
                                            <div class="lx-ai-editor-header">
                                                <div class="lx-ai-editor-toolbar-tools">
                                                    <select class="lx-ai-editor-select lx-ai-format-select" title="Định dạng">
                                                        <option value="p">Đoạn văn (Paragraph)</option>
                                                        <option value="h2">Tiêu đề 2 (H2)</option>
                                                        <option value="h3">Tiêu đề 3 (H3)</option>
                                                        <option value="h4">Tiêu đề 4 (H4)</option>
                                                    </select>
                                                    <div class="lx-ai-toolbar-sep"></div>
                                                    <button type="button" class="lx-ai-toolbar-btn" data-cmd="bold"
                                                        title="In đậm (Bold)"><b>B</b></button>
                                                    <button type="button" class="lx-ai-toolbar-btn" data-cmd="italic"
                                                        title="In nghiêng (Italic)"><b>I</b></button>
                                                    <button type="button" class="lx-ai-toolbar-btn" data-cmd="underline"
                                                        title="Gạch chân (Underline)"><u>U</u></button>
                                                    <div class="lx-ai-toolbar-sep"></div>
                                                    <button type="button" class="lx-ai-toolbar-btn" data-cmd="insertUnorderedList"
                                                        title="Danh sách chấm (Bullet List)"><span
                                                            class="dashicons dashicons-editor-ul"></span></button>
                                                    <button type="button" class="lx-ai-toolbar-btn" data-cmd="insertOrderedList"
                                                        title="Danh sách số (Numbered List)"><span
                                                            class="dashicons dashicons-editor-ol"></span></button>
                                                    <div class="lx-ai-toolbar-sep"></div>
                                                    <button type="button" class="lx-ai-toolbar-btn" data-cmd="createLink"
                                                        title="Chèn link"><span class="dashicons dashicons-admin-links"></span></button>
                                                    <button type="button" class="lx-ai-toolbar-btn" data-cmd="unlink" title="Gỡ link"><span
                                                            class="dashicons dashicons-editor-unlink"></span></button>
                                                    <button type="button" class="lx-ai-toolbar-btn" data-cmd="removeFormat"
                                                        title="Xóa định dạng"><span
                                                            class="dashicons dashicons-editor-removeformatting"></span></button>
                                                </div>
                                                <div class="lx-ai-editor-tabs">
                                                    <button type="button" class="lx-ai-editor-tab is-active lx-ai-tab-visual">Trực quan</button>
                                                    <button type="button" class="lx-ai-editor-tab lx-ai-tab-html">Mã HTML</button>
                                                </div>
                                            </div>
                                            <div class="lx-ai-editor-content" contenteditable="true" spellcheck="false"
                                                style="min-height: 220px; max-height: 380px;"></div>
                                            <textarea class="lx-ai-editor-source" id="lx-ai-preview-description" rows="10"
                                                style="display:none;"></textarea>
                                        </div>
                                    </div>

                                    <!-- Bảng thông số kỹ thuật nếu có -->
                                    <div class="lx-ai-form-group" id="lx-ai-specs-preview-container" style="display:none;">
                                        <label>Bảng thông số kỹ thuật sản phẩm (Specs Repeater)</label>
                                        <table class="lx-ai-specs-table" id="lx-ai-specs-table">
                                            <thead>
                                                <tr>
                                                    <th>Tên thông số</th>
                                                    <th>Giá trị</th>
                                                </tr>
                                            </thead>
                                            <tbody></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- STEP 3: KẾT QUẢ THÀNH CÔNG -->
                        <div id="lx-ai-step-3" class="lx-ai-step">
                            <div class="lx-ai-success-box">
                                <div class="lx-ai-success-icon">
                                    <span class="dashicons dashicons-yes"></span>
                                </div>
                                <h3 style="color:#0f2d59; margin: 0 0 8px 0; font-size: 19px; font-weight:700;">Tạo sản phẩm thành công!</h3>
                                <p style="color:#374151; font-size: 13.5px; margin: 0 0 22px 0; line-height:1.6;" id="lx-ai-success-message">
                                    Sản phẩm đã được lưu vào hệ thống WooCommerce với đầy đủ cấu trúc &amp; chuẩn SEO.
                                </p>
                                <div style="display:flex; justify-content: center; gap: 10px; flex-wrap: wrap;">
                                    <a href="#" target="_blank" class="lx-ai-btn lx-ai-btn-primary" id="lx-ai-success-edit-link">
                                        <span class="dashicons dashicons-edit"></span> Chỉnh sửa sản phẩm
                                    </a>
                                    <a href="#" target="_blank" class="lx-ai-btn lx-ai-btn-secondary" id="lx-ai-success-view-link">
                                        <span class="dashicons dashicons-visibility"></span> Xem sản phẩm trên website
                                    </a>
                                    <button type="button" class="lx-ai-btn lx-ai-btn-success" id="lx-ai-create-another-btn">
                                        <span class="dashicons dashicons-plus-alt2"></span> Tạo tiếp sản phẩm khác
                                    </button>
                                </div>
                            </div>
                        </div>

                    <?php endif; ?>
                </div>

                <!-- Footer -->
                <div class="lx-ai-modal-footer">
                    <?php if ($has_ai_key): ?>
                        <div id="lx-ai-footer-left">
                            <button type="button" class="lx-ai-btn lx-ai-btn-secondary" id="lx-ai-back-to-step1-btn"
                                style="display:none;">
                                &larr; Sửa lại thông tin
                            </button>
                        </div>
                        <div id="lx-ai-footer-right" style="display:flex; gap: 8px;">
                            <button type="button" class="lx-ai-btn lx-ai-btn-secondary" id="lx-ai-cancel-modal-btn">
                                Đóng
                            </button>
                            <!-- Nút ở Step 1 -->
                            <button type="button" class="lx-ai-btn lx-ai-btn-primary" id="lx-ai-generate-btn">
                                <span class="dashicons dashicons-superhero"></span>
                                <span id="lx-ai-generate-btn-text">Bắt đầu tạo bằng AI</span>
                            </button>
                            <!-- Nút ở Step 2 -->
                            <button type="button" class="lx-ai-btn lx-ai-btn-secondary" id="lx-ai-regenerate-btn"
                                style="display:none;">
                                <span class="dashicons dashicons-update"></span> Tạo lại
                            </button>
                            <button type="button" class="lx-ai-btn lx-ai-btn-success" id="lx-ai-save-product-btn"
                                style="display:none;">
                                <span class="dashicons dashicons-saved"></span>
                                <span id="lx-ai-save-btn-text">Lưu &amp; Tạo sản phẩm</span>
                            </button>
                        </div>
                    <?php else: ?>
                        <button type="button" class="lx-ai-btn lx-ai-btn-secondary" id="lx-ai-cancel-modal-btn">Đóng</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- SUB-MODAL: CHỌN ẢNH TRÊN MẠNG (WEB IMAGE PICKER) -->
        <div id="lx-ai-web-img-modal" class="lx-ai-modal-overlay" style="display:none; z-index: 100060;">
            <div class="lx-ai-modal" style="max-width: 700px; max-height: 85vh;">
                <div class="lx-ai-modal-header">
                    <div class="lx-ai-modal-title-wrap">
                        <h3>Tìm &amp; Chọn ảnh sản phẩm từ Internet</h3>
                    </div>
                    <button type="button" class="lx-ai-modal-close" id="lx-ai-web-img-modal-close" aria-label="Đóng">&times;</button>
                </div>
                <div class="lx-ai-modal-body" style="padding: 14px 16px;">
                    <div class="lx-ai-jp-card" style="margin-bottom:12px;">
                        <div class="lx-ai-jp-card-body" style="padding:10px 12px;">
                            <div style="display: flex; gap: 8px;">
                                <input type="text" id="lx-ai-web-img-search-kw" placeholder="Nhập tên sản phẩm để tìm ảnh..."
                                    style="flex:1; height:34px; padding:0 10px; border:1px solid #aebacf; border-radius:4px;" />
                                <button type="button" class="lx-ai-btn lx-ai-btn-primary" id="lx-ai-web-img-search-btn">
                                    <span class="dashicons dashicons-search"></span> Tìm kiếm
                                </button>
                            </div>
                        </div>
                    </div>

                    <div id="lx-ai-web-img-loading" style="display:none; text-align:center; padding: 30px; color:#475569; background:#ffffff; border:1px solid #cbd4e1; border-radius:5px;">
                        <span class="lx-ai-spinner"
                            style="border-top-color:#0f2d59; border-color:rgba(15,45,89,0.2); width:24px; height:24px;"></span>
                        <p style="margin-top:10px; font-size:13px; font-weight:600;">Đang tìm kiếm hình ảnh phù hợp trên Internet...</p>
                    </div>

                    <div id="lx-ai-web-img-empty" style="display:none; text-align:center; padding: 30px; color:#475569; background:#ffffff; border:1px solid #cbd4e1; border-radius:5px;">
                        <span class="dashicons dashicons-format-image"
                            style="font-size:36px; height:36px; width:36px; color:#94a3b8;"></span>
                        <p style="margin-top:8px; font-size:13px;">Không tìm thấy ảnh phù hợp. Vui lòng thử từ khóa khác.</p>
                    </div>

                    <div id="lx-ai-web-img-grid" class="lx-ai-web-img-grid">
                        <!-- Danh sách ảnh từ internet đổ qua JS -->
                    </div>
                </div>
                <div class="lx-ai-modal-footer" style="padding: 10px 16px; justify-content: flex-end;">
                    <button type="button" class="lx-ai-btn lx-ai-btn-secondary" id="lx-ai-web-img-cancel-btn">Đóng</button>
                </div>
            </div>
        </div>

        <!-- Script Logic -->
        <script>
            (function () {
                // 1. Chèn nút "Import sản phẩm bằng AI" lên thanh tiêu đề của edit.php?post_type=product
                function lxInjectProductAiButton() {
                    if (document.getElementById('lx-open-ai-product-modal-btn')) {
                        return;
                    }

                    var btn = document.createElement('a');
                    btn.id = 'lx-open-ai-product-modal-btn';
                    btn.className = 'page-title-action lx-ai-import-btn';
                    btn.href = '#';
                    btn.innerHTML = '<svg class="lx-ai-sparkle-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"/><path d="M19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9L19 15z"/></svg><span>Import sản phẩm bằng AI</span>';

                    var target = document.querySelector('.wrap a.page-title-action')
                        || document.querySelector('.page-title-action')
                        || document.querySelector('.wp-heading-inline')
                        || document.querySelector('.wrap h1');

                    if (target) {
                        if (target.nextSibling) {
                            target.parentNode.insertBefore(btn, target.nextSibling);
                        } else {
                            target.parentNode.appendChild(btn);
                        }
                    }
                }

                lxInjectProductAiButton();
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', lxInjectProductAiButton);
                }
                window.addEventListener('load', lxInjectProductAiButton);
                setTimeout(lxInjectProductAiButton, 200);
                setTimeout(lxInjectProductAiButton, 800);
            })();

            jQuery(document).ready(function ($) {
                var generatedData = null;
                var mediaUploader = null;
                var needReloadTable = false;

                var nonce = '<?php echo wp_create_nonce("lx_woo_ai_import_nonce"); ?>';
                var ajaxUrl = '<?php echo admin_url("admin-ajax.php"); ?>';

                // ── Bộ soạn thảo cơ bản (WYSIWYG Mini Editor) ─────────────────
                function LX_Mini_Editor($wrap) {
                    var self = this;
                    var $header = $wrap.find('.lx-ai-editor-header');
                    var $content = $wrap.find('.lx-ai-editor-content');
                    var $source = $wrap.find('.lx-ai-editor-source');
                    var $tabVisual = $wrap.find('.lx-ai-tab-visual');
                    var $tabHtml = $wrap.find('.lx-ai-tab-html');
                    var $tools = $wrap.find('.lx-ai-editor-toolbar-tools');
                    var isHtmlMode = false;

                    this.setHtml = function (html) {
                        $content.html(html || '');
                        $source.val(html || '');
                    };

                    this.getHtml = function () {
                        if (isHtmlMode) {
                            return $source.val();
                        }
                        return $content.html();
                    };

                    // Đồng bộ nội dung khi gõ ở Visual
                    $content.on('input blur keyup paste', function () {
                        if (!isHtmlMode) {
                            $source.val($content.html());
                        }
                    });

                    // Đồng bộ nội dung khi gõ ở HTML Source
                    $source.on('input blur keyup', function () {
                        if (isHtmlMode) {
                            $content.html($source.val());
                        }
                    });

                    // Chuyển sang tab Trực quan
                    $tabVisual.on('click', function (e) {
                        e.preventDefault();
                        if (isHtmlMode) {
                            isHtmlMode = false;
                            $tabHtml.removeClass('is-active');
                            $tabVisual.addClass('is-active');
                            $content.html($source.val()).show();
                            $source.hide();
                            $tools.show();
                        }
                    });

                    // Chuyển sang tab Mã HTML
                    $tabHtml.on('click', function (e) {
                        e.preventDefault();
                        if (!isHtmlMode) {
                            isHtmlMode = true;
                            $tabVisual.removeClass('is-active');
                            $tabHtml.addClass('is-active');
                            $source.val($content.html()).show();
                            $content.hide();
                            $tools.hide();
                        }
                    });

                    // Các nút công cụ định dạng
                    $wrap.on('click', '.lx-ai-toolbar-btn[data-cmd]', function (e) {
                        e.preventDefault();
                        if (isHtmlMode) return;

                        var cmd = $(this).data('cmd');
                        $content.focus();

                        if (cmd === 'createLink') {
                            var url = prompt('Nhập đường dẫn liên kết (URL):', 'https://');
                            if (url && url !== 'https://') {
                                document.execCommand(cmd, false, url);
                            }
                        } else {
                            document.execCommand(cmd, false, null);
                        }

                        $source.val($content.html());
                    });

                    // Dropdown chọn kiểu đoạn (Paragraph, H2, H3, H4)
                    $wrap.find('.lx-ai-format-select').on('change', function () {
                        if (isHtmlMode) return;
                        var tag = $(this).val();
                        $content.focus();
                        try {
                            document.execCommand('formatBlock', false, '<' + tag + '>');
                        } catch (err) {
                            document.execCommand('formatBlock', false, tag);
                        }
                        $source.val($content.html());
                    });
                }

                var shortDescEditor = new LX_Mini_Editor($('#lx-ai-wrap-short-desc'));
                var descEditor = new LX_Mini_Editor($('#lx-ai-wrap-description'));

                // ── Helpers format số tiền hàng nghìn bằng dấu phẩy ──────────
                function lxFormatPrice(val) {
                    if (val === undefined || val === null || val === '') return '';
                    var numStr = val.toString().replace(/\D/g, '');
                    if (!numStr) return '';
                    return numStr.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                }

                function lxCleanPrice(val) {
                    if (val === undefined || val === null || val === '') return '';
                    return val.toString().replace(/\D/g, '');
                }

                // Tự động tách hàng nghìn bằng dấu phẩy khi gõ giá
                $(document).on('input', '.lx-ai-price-input', function () {
                    var input = this;
                    var originalVal = input.value;
                    var cursorPosition = input.selectionStart;
                    var digitsBeforeCursor = originalVal.slice(0, cursorPosition).replace(/\D/g, '').length;

                    var cleanDigits = originalVal.replace(/\D/g, '');
                    if (!cleanDigits) {
                        input.value = '';
                        return;
                    }

                    var formatted = cleanDigits.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                    input.value = formatted;

                    // Tính toán lại vị trí con trỏ sau khi chèn dấu phẩy
                    var newPos = 0;
                    var digitCount = 0;
                    while (newPos < formatted.length && digitCount < digitsBeforeCursor) {
                        if (/\d/.test(formatted[newPos])) {
                            digitCount++;
                        }
                        newPos++;
                    }
                    input.setSelectionRange(newPos, newPos);
                });

                // ── A. Đóng/Mở Modal ──────────────────────────────────────────
                $(document).on('click', '#lx-open-ai-product-modal-btn', function (e) {
                    e.preventDefault();
                    $('#lx-ai-product-modal').addClass('is-open');
                    resetToStep1();
                });

                $('#lx-ai-modal-close-btn, #lx-ai-cancel-modal-btn').on('click', function () {
                    $('#lx-ai-product-modal').removeClass('is-open');
                    if (needReloadTable) {
                        window.location.reload();
                    }
                });

                $('#lx-ai-product-modal').on('click', function (e) {
                    if (e.target === this) {
                        $(this).removeClass('is-open');
                        if (needReloadTable) {
                            window.location.reload();
                        }
                    }
                });

                // Toggle thêm danh mục mới
                $('#lx-ai-category-select').on('change', function () {
                    if ($(this).val() === '__new__') {
                        $('#lx-ai-new-category-input').show().focus();
                    } else {
                        $('#lx-ai-new-category-input').hide();
                    }
                });

                // ── B. Xử lý Nguồn Ảnh Đại Diện (Auto Web / Media / None) ───
                $('input[name="lx_ai_img_source"]').on('change', function () {
                    var src = $(this).val();
                    if (src === 'auto') {
                        $('#lx-ai-img-auto-note').show();
                        if ($('#lx-ai-web-image-url').val()) {
                            $('#lx-ai-img-preview-box').show();
                            $('#lx-ai-select-img-btn').hide();
                        } else {
                            $('#lx-ai-img-preview-box').hide();
                        }
                    } else if (src === 'media') {
                        $('#lx-ai-img-auto-note').hide();
                        $('#lx-ai-img-preview-box').show();
                        $('#lx-ai-select-img-btn').show();
                    } else { // none
                        clearProductImage();
                    }
                });

                // Chọn ảnh từ WordPress Media Library (dùng chung cho Step 1 & Step 2)
                $('#lx-ai-select-img-btn, #lx-ai-step2-select-media-img-btn').on('click', function (e) {
                    e.preventDefault();
                    if (mediaUploader) {
                        mediaUploader.open();
                        return;
                    }
                    mediaUploader = wp.media({
                        title: 'Chọn ảnh đại diện sản phẩm',
                        button: { text: 'Chọn ảnh này' },
                        multiple: false
                    });
                    mediaUploader.on('select', function () {
                        var attachment = mediaUploader.state().get('selection').first().toJSON();
                        var imgUrl = attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url;
                        selectMediaImage(attachment.id, imgUrl);
                    });
                    mediaUploader.open();
                });

                // Nút xóa / bỏ ảnh
                $('#lx-ai-remove-img-btn, #lx-ai-step2-remove-img-btn').on('click', function () {
                    clearProductImage();
                });

                // ── Web Image Picker Controls ────────────────────────────────
                $('#lx-ai-quick-search-web-img-btn, #lx-ai-step2-search-web-img-btn').on('click', function () {
                    openWebImagePicker();
                });

                $('#lx-ai-web-img-modal-close, #lx-ai-web-img-cancel-btn').on('click', function () {
                    $('#lx-ai-web-img-modal').removeClass('is-open');
                });

                $('#lx-ai-web-img-modal').on('click', function (e) {
                    if (e.target === this) {
                        $(this).removeClass('is-open');
                    }
                });

                $('#lx-ai-web-img-search-btn').on('click', function () {
                    var kw = $('#lx-ai-web-img-search-kw').val().trim();
                    if (kw) {
                        searchWebImages(kw);
                    }
                });

                $('#lx-ai-web-img-search-kw').on('keypress', function (e) {
                    if (e.which === 13) {
                        e.preventDefault();
                        var kw = $(this).val().trim();
                        if (kw) {
                            searchWebImages(kw);
                        }
                    }
                });

                function openWebImagePicker(defaultKeyword) {
                    var kw = defaultKeyword || $('#lx-ai-preview-name').val().trim() || $('#lx-ai-product-name').val().trim();
                    $('#lx-ai-web-img-search-kw').val(kw);
                    $('#lx-ai-web-img-modal').addClass('is-open');

                    if (generatedData && generatedData.web_images_list && generatedData.web_images_list.length > 0 && !defaultKeyword) {
                        renderWebImageGrid(generatedData.web_images_list);
                    } else if (kw) {
                        searchWebImages(kw);
                    } else {
                        $('#lx-ai-web-img-grid').empty();
                        $('#lx-ai-web-img-empty').show();
                    }
                }

                function searchWebImages(keyword) {
                    if (!keyword) return;
                    $('#lx-ai-web-img-loading').show();
                    $('#lx-ai-web-img-empty').hide();
                    $('#lx-ai-web-img-grid').empty();

                    $.ajax({
                        url: ajaxUrl,
                        type: 'POST',
                        data: {
                            action: 'lx_woo_ai_search_web_images',
                            nonce: nonce,
                            query: keyword
                        },
                        success: function (res) {
                            $('#lx-ai-web-img-loading').hide();
                            if (res.success && Array.isArray(res.data) && res.data.length > 0) {
                                renderWebImageGrid(res.data);
                            } else {
                                $('#lx-ai-web-img-empty').show();
                            }
                        },
                        error: function () {
                            $('#lx-ai-web-img-loading').hide();
                            $('#lx-ai-web-img-empty').show();
                        }
                    });
                }

                function renderWebImageGrid(images) {
                    var $grid = $('#lx-ai-web-img-grid').empty();
                    $('#lx-ai-web-img-empty').hide();

                    images.forEach(function (img) {
                        var isCurrent = ($('#lx-ai-web-image-url').val() === img.url);
                        var $card = $(
                            '<div class="lx-ai-web-img-card' + (isCurrent ? ' is-selected' : '') + '">' +
                            '<div class="lx-ai-web-img-thumb-wrap">' +
                            '<img src="' + img.thumb + '" alt="' + img.title + '" loading="lazy" />' +
                            (img.site ? '<span class="lx-ai-web-img-badge">' + img.site + '</span>' : '') +
                            '</div>' +
                            '<div class="lx-ai-web-img-meta" title="' + img.title + '">' + img.title + '</div>' +
                            '</div>'
                        );

                        $card.on('click', function () {
                            selectWebImage(img.url, img.thumb);
                            $('#lx-ai-web-img-modal').removeClass('is-open');
                        });

                        $grid.append($card);
                    });
                }

                function selectWebImage(url, thumbUrl, customLabel) {
                    var displayThumb = thumbUrl || url;
                    $('#lx-ai-web-image-url').val(url);
                    $('#lx-ai-thumbnail-id').val('');

                    var badgeText = customLabel || 'Ảnh tự động lấy từ Internet';

                    // Step 1 UI
                    $('input[name="lx_ai_img_source"][value="auto"]').prop('checked', true);
                    $('#lx-ai-img-thumb').attr('src', displayThumb).show();
                    $('#lx-ai-img-status-badge').text(badgeText);
                    $('#lx-ai-img-preview-box').show();
                    $('#lx-ai-select-img-btn').hide();
                    $('#lx-ai-remove-img-btn').show();

                    // Step 2 UI
                    $('#lx-ai-preview-img-thumb').attr('src', displayThumb).show();
                    $('#lx-ai-preview-no-img-text').hide();
                    $('#lx-ai-preview-img-source-label').text(badgeText).css({
                        'background': (customLabel ? '#ecfdf3' : '#eef5fc'),
                        'color': (customLabel ? '#008a36' : '#0066cc'),
                        'border-color': (customLabel ? '#8fd4a9' : '#9ec5ed')
                    });
                    $('#lx-ai-preview-img-desc').text('Ảnh sẽ tự động được tải về máy chủ và lưu vào Thư viện Media khi bạn bấm "Lưu & Tạo sản phẩm".');
                }

                function selectMediaImage(id, url) {
                    $('#lx-ai-thumbnail-id').val(id);
                    $('#lx-ai-web-image-url').val('');

                    // Step 1 UI
                    $('input[name="lx_ai_img_source"][value="media"]').prop('checked', true);
                    $('#lx-ai-img-thumb').attr('src', url).show();
                    $('#lx-ai-img-status-badge').text('Đã chọn từ Thư viện Media');
                    $('#lx-ai-img-preview-box').show();
                    $('#lx-ai-select-img-btn').show();
                    $('#lx-ai-remove-img-btn').show();
                    $('#lx-ai-img-auto-note').hide();

                    // Step 2 UI
                    $('#lx-ai-preview-img-thumb').attr('src', url).show();
                    $('#lx-ai-preview-no-img-text').hide();
                    $('#lx-ai-preview-img-source-label').text('Ảnh từ Thư viện Media').css({
                        'background': '#eef5fc',
                        'color': '#0f2d59',
                        'border-color': '#9ec5ed'
                    });
                    $('#lx-ai-preview-img-desc').text('Sử dụng ảnh đã có sẵn trong Thư viện Media làm ảnh đại diện sản phẩm.');
                }

                function clearProductImage() {
                    $('#lx-ai-thumbnail-id').val('');
                    $('#lx-ai-web-image-url').val('');

                    // Step 1 UI
                    $('input[name="lx_ai_img_source"][value="none"]').prop('checked', true);
                    $('#lx-ai-img-thumb').attr('src', '').hide();
                    $('#lx-ai-img-status-badge').text('');
                    $('#lx-ai-img-preview-box').hide();
                    $('#lx-ai-img-auto-note').hide();

                    // Step 2 UI
                    $('#lx-ai-preview-img-thumb').attr('src', '').hide();
                    $('#lx-ai-preview-no-img-text').show();
                    $('#lx-ai-preview-img-source-label').text('Chưa có ảnh').css({
                        'background': '#f1f5f9',
                        'color': '#475569',
                        'border-color': '#cbd5e1'
                    });
                    $('#lx-ai-preview-img-desc').text('Sản phẩm sẽ được tạo mà không có ảnh đại diện.');
                }

                // ── B. Chuyển đổi Mode Nhập liệu (Ý tưởng vs URL Đối thủ) ──────
                var currentMode = 'idea';

                $('.lx-ai-mode-btn').on('click', function (e) {
                    e.preventDefault();
                    var mode = $(this).data('mode');
                    currentMode = mode;
                    $('.lx-ai-mode-btn').removeClass('is-active');
                    $(this).addClass('is-active');

                    if (mode === 'url') {
                        $('#lx-ai-box-mode-idea').hide();
                        $('#lx-ai-box-idea-fields').hide();
                        $('#lx-ai-box-mode-url').slideDown(150);
                        $('#lx-ai-generate-btn-text').text('🚀 Cào & Import bằng AI');
                        $('#lx-ai-competitor-url').focus();
                    } else {
                        $('#lx-ai-box-mode-url').hide();
                        $('#lx-ai-box-mode-idea').slideDown(150);
                        $('#lx-ai-box-idea-fields').slideDown(150);
                        $('#lx-ai-generate-btn-text').text('Bắt đầu tạo bằng AI');
                        $('#lx-ai-product-name').focus();
                    }
                });

                // Nút Dán nhanh URL từ clipboard
                $('#lx-ai-paste-url-btn').on('click', function () {
                    if (navigator.clipboard && navigator.clipboard.readText) {
                        navigator.clipboard.readText().then(function (text) {
                            if (text) {
                                $('#lx-ai-competitor-url').val(text.trim()).focus();
                            }
                        }).catch(function () {
                            $('#lx-ai-competitor-url').focus();
                        });
                    } else {
                        $('#lx-ai-competitor-url').focus();
                    }
                });

                // ── C. Xử lý tạo sản phẩm qua AI ──────────────────────────────
                $('#lx-ai-generate-btn').on('click', function () {
                    handleGenerateSingle();
                });

                $('#lx-ai-regenerate-btn').on('click', function () {
                    handleGenerateSingle();
                });

                function handleGenerateSingle() {
                    var competitorUrl = $('#lx-ai-competitor-url').val().trim();
                    var productName = $('#lx-ai-product-name').val().trim();

                    if (currentMode === 'url') {
                        if (!competitorUrl) {
                            alert('Vui lòng nhập hoặc dán đường dẫn (URL) sản phẩm đối thủ cần import!');
                            $('#lx-ai-competitor-url').focus();
                            return;
                        }
                        if (!/^https?:\/\//i.test(competitorUrl)) {
                            alert('Đường dẫn URL không hợp lệ! Vui lòng bắt đầu bằng http:// hoặc https://');
                            $('#lx-ai-competitor-url').focus();
                            return;
                        }
                    } else {
                        if (!productName) {
                            alert('Vui lòng nhập Tên hoặc Ý tưởng sản phẩm!');
                            $('#lx-ai-product-name').focus();
                            return;
                        }
                    }

                    var catId = $('#lx-ai-category-select').val();
                    var newCatName = $('#lx-ai-new-category-input').val().trim();
                    var regularPrice = lxCleanPrice($('#lx-ai-regular-price').val());
                    var salePrice = lxCleanPrice($('#lx-ai-sale-price').val());
                    var specsNotes = $('#lx-ai-specs-notes').val().trim();
                    var tone = $('#lx-ai-tone').val();
                    var imgSource = $('input[name="lx_ai_img_source"]:checked').val() || 'auto';
                    var webImageUrl = $('#lx-ai-web-image-url').val();
                    var thumbnailId = $('#lx-ai-thumbnail-id').val();

                    var loadingMsg = (currentMode === 'url')
                        ? 'Đang cào dữ liệu URL & AI phân tích viết lại...'
                        : 'AI đang phân tích & tạo JSON chuẩn SEO...';

                    setLoadingState(true, loadingMsg);

                    $.ajax({
                        url: ajaxUrl,
                        type: 'POST',
                        data: {
                            action: 'lx_woo_ai_generate_product',
                            nonce: nonce,
                            mode: 'single',
                            input_mode: currentMode,
                            competitor_url: competitorUrl,
                            product_name: productName,
                            category_id: catId,
                            new_category_name: newCatName,
                            regular_price: regularPrice,
                            sale_price: salePrice,
                            specs_notes: specsNotes,
                            tone: tone,
                            img_source: imgSource,
                            web_image_url: webImageUrl,
                            thumbnail_id: thumbnailId
                        },
                        success: function (res) {
                            setLoadingState(false);
                            if (res.success && res.data) {
                                generatedData = res.data;
                                populatePreviewStep(res.data);
                                switchToStep(2);
                            } else {
                                alert('Lỗi tạo sản phẩm: ' + (res.data || 'Không có phản hồi từ máy chủ'));
                            }
                        },
                        error: function (xhr, status, error) {
                            setLoadingState(false);
                            alert('Lỗi kết nối máy chủ: ' + error);
                        }
                    });
                }

                // Điền dữ liệu từ JSON vào Bước 2 (Preview)
                function populatePreviewStep(data) {
                    $('#lx-ai-preview-name').val(data.name || '');
                    $('#lx-ai-preview-slug').val(data.slug || '');
                    $('#lx-ai-preview-sku').val(data.sku || '');
                    $('#lx-ai-preview-regular-price').val(lxFormatPrice(data.regular_price || ''));
                    $('#lx-ai-preview-sale-price').val(lxFormatPrice(data.sale_price || ''));

                    var tagsStr = Array.isArray(data.tags) ? data.tags.join(', ') : (data.tags || '');
                    $('#lx-ai-preview-tags').val(tagsStr);

                    var seoTitle = (data.seo && data.seo.seo_title) ? data.seo.seo_title : data.name;
                    var metaDesc = (data.seo && data.seo.meta_description) ? data.seo.meta_description : '';
                    var focusKw = (data.seo && data.seo.focus_keyword) ? data.seo.focus_keyword : '';

                    $('#lx-ai-preview-seo-title').val(seoTitle);
                    $('#lx-ai-preview-focus-kw').val(focusKw);
                    $('#lx-ai-preview-meta-desc').val(metaDesc);

                    // Cập nhật ảnh đại diện tại Step 2
                    var chosenSource = $('input[name="lx_ai_img_source"]:checked').val() || 'auto';
                    if (chosenSource === 'auto') {
                        if (data.suggested_image_url) {
                            var customLabel = data.is_competitor_image ? 'Ảnh cào từ URL đối thủ' : '';
                            selectWebImage(data.suggested_image_url, data.suggested_thumb_url, customLabel);
                        } else if ($('#lx-ai-web-image-url').val()) {
                            selectWebImage($('#lx-ai-web-image-url').val());
                        } else {
                            clearProductImage();
                        }
                    } else if (chosenSource === 'media' && $('#lx-ai-thumbnail-id').val()) {
                        selectMediaImage($('#lx-ai-thumbnail-id').val(), $('#lx-ai-img-thumb').attr('src'));
                    } else {
                        clearProductImage();
                    }

                    // Live SERP Preview + Char counters
                    $('#lx-ai-serp-slug-preview').text(data.slug || '');
                    $('#lx-ai-serp-title-preview').text(seoTitle);
                    $('#lx-ai-serp-desc-preview').text(metaDesc);
                    updateSeoCharCounters();

                    // Điền nội dung vào 2 bộ soạn thảo
                    if (shortDescEditor) {
                        shortDescEditor.setHtml(data.short_description || '');
                    }
                    if (descEditor) {
                        descEditor.setHtml(data.description || '');
                    }

                    // Specs table
                    if (data.specs && Array.isArray(data.specs) && data.specs.length > 0) {
                        var $tbody = $('#lx-ai-specs-table tbody').empty();
                        data.specs.forEach(function (s) {
                            if (s.label && s.value) {
                                $tbody.append('<tr><td><strong>' + s.label + '</strong></td><td>' + s.value + '</td></tr>');
                            }
                        });
                        $('#lx-ai-specs-preview-container').show();
                    } else {
                        $('#lx-ai-specs-preview-container').hide();
                    }
                }

                function updateSeoCharCounters() {
                    var tLen = ($('#lx-ai-preview-seo-title').val() || '').length;
                    var dLen = ($('#lx-ai-preview-meta-desc').val() || '').length;
                    $('#lx-ai-seo-title-cnt').text(tLen + '/60').toggleClass('is-over', tLen > 60);
                    $('#lx-ai-meta-desc-cnt').text(dLen + '/160').toggleClass('is-over', dLen > 160);
                }

                // Đồng bộ live SERP preview khi gõ
                $('#lx-ai-preview-seo-title').on('input', function () {
                    $('#lx-ai-serp-title-preview').text($(this).val() || 'Tiêu đề SEO');
                    updateSeoCharCounters();
                });
                $('#lx-ai-preview-meta-desc').on('input', function () {
                    $('#lx-ai-serp-desc-preview').text($(this).val() || 'Đoạn mô tả SEO...');
                    updateSeoCharCounters();
                });
                $('#lx-ai-preview-slug').on('input', function () {
                    $('#lx-ai-serp-slug-preview').text($(this).val() || '...');
                });

                // Quay lại Step 1
                $('#lx-ai-back-to-step1-btn').on('click', function () {
                    switchToStep(1);
                });

                // ── E. Lưu sản phẩm WooCommerce (Single Mode) ────────────────
                $('#lx-ai-save-product-btn').on('click', function () {
                    var name = $('#lx-ai-preview-name').val().trim();
                    if (!name) {
                        alert('Tiêu đề sản phẩm không được để trống!');
                        return;
                    }

                    var catId = $('#lx-ai-category-select').val();
                    var newCatName = $('#lx-ai-new-category-input').val().trim();
                    var status = $('#lx-ai-status').val();
                    var thumbnailId = $('#lx-ai-thumbnail-id').val();
                    var webImageUrl = $('#lx-ai-web-image-url').val();

                    var productPayload = {
                        name: name,
                        slug: $('#lx-ai-preview-slug').val().trim(),
                        sku: $('#lx-ai-preview-sku').val().trim(),
                        regular_price: lxCleanPrice($('#lx-ai-preview-regular-price').val()),
                        sale_price: lxCleanPrice($('#lx-ai-preview-sale-price').val()),
                        tags: $('#lx-ai-preview-tags').val().trim(),
                        short_description: shortDescEditor ? shortDescEditor.getHtml() : $('#lx-ai-preview-short-desc').val(),
                        description: descEditor ? descEditor.getHtml() : $('#lx-ai-preview-description').val(),
                        status: status,
                        category_id: (catId && catId !== '__new__') ? catId : 0,
                        category_name: newCatName || (generatedData ? generatedData.suggested_category : ''),
                        thumbnail_id: thumbnailId,
                        web_image_url: webImageUrl,
                        seo: {
                            seo_title: $('#lx-ai-preview-seo-title').val().trim(),
                            focus_keyword: $('#lx-ai-preview-focus-kw').val().trim(),
                            meta_description: $('#lx-ai-preview-meta-desc').val().trim()
                        },
                        specs: (generatedData && generatedData.specs) ? generatedData.specs : []
                    };

                    var $saveBtn = $('#lx-ai-save-product-btn');
                    $saveBtn.prop('disabled', true);
                    $('#lx-ai-save-btn-text').html('<span class="lx-ai-spinner"></span> Đang lưu vào WooCommerce...');

                    $.ajax({
                        url: ajaxUrl,
                        type: 'POST',
                        data: {
                            action: 'lx_woo_ai_save_product',
                            nonce: nonce,
                            product: productPayload
                        },
                        success: function (res) {
                            $saveBtn.prop('disabled', false);
                            $('#lx-ai-save-btn-text').text('Lưu & Tạo sản phẩm');

                            if (res.success && res.data) {
                                needReloadTable = true;
                                $('#lx-ai-success-message').text('Sản phẩm "' + name + '" đã được tạo thành công!');
                                $('#lx-ai-success-edit-link').attr('href', res.data.edit_url);
                                $('#lx-ai-success-view-link').attr('href', res.data.view_url);
                                switchToStep(3);
                            } else {
                                alert('Lỗi lưu sản phẩm: ' + (res.data || 'Không thể tạo sản phẩm'));
                            }
                        },
                        error: function (xhr, status, error) {
                            $saveBtn.prop('disabled', false);
                            $('#lx-ai-save-btn-text').text('Lưu & Tạo sản phẩm');
                            alert('Lỗi máy chủ: ' + error);
                        }
                    });
                });

                // Nút Tạo tiếp sản phẩm khác
                $('#lx-ai-create-another-btn').on('click', function () {
                    resetToStep1();
                });

                // ── F. Điều khiển Bước & UI Helpers ───────────────────────────
                function switchToStep(step) {
                    $('.lx-ai-step').removeClass('is-active');
                    $('#lx-ai-step-' + step).addClass('is-active');

                    $('.lx-ai-jp-step-ind').each(function () {
                        var s = Number($(this).attr('data-step-ind'));
                        $(this).toggleClass('is-active', s === step).toggleClass('is-done', s < step);
                    });

                    if (step === 1) {
                        $('#lx-ai-back-to-step1-btn').hide();
                        $('#lx-ai-generate-btn').show();
                        $('#lx-ai-regenerate-btn').hide();
                        $('#lx-ai-save-product-btn').hide();
                    } else if (step === 2) {
                        $('#lx-ai-back-to-step1-btn').show();
                        $('#lx-ai-generate-btn').hide();
                        $('#lx-ai-regenerate-btn').show();
                        $('#lx-ai-save-product-btn').show();
                    } else if (step === 3) {
                        $('#lx-ai-back-to-step1-btn').hide();
                        $('#lx-ai-generate-btn').hide();
                        $('#lx-ai-regenerate-btn').hide();
                        $('#lx-ai-save-product-btn').hide();
                    }
                }

                function resetToStep1() {
                    generatedData = null;
                    currentMode = 'idea';
                    $('.lx-ai-mode-btn').removeClass('is-active');
                    $('.lx-ai-mode-btn[data-mode="idea"]').addClass('is-active');
                    $('#lx-ai-box-mode-idea').show();
                    $('#lx-ai-box-idea-fields').show();
                    $('#lx-ai-box-mode-url').hide();
                    $('#lx-ai-competitor-url').val('');
                    $('#lx-ai-generate-btn-text').text('Bắt đầu tạo bằng AI');

                    $('#lx-ai-product-name').val('');
                    $('#lx-ai-regular-price').val('');
                    $('#lx-ai-sale-price').val('');
                    $('#lx-ai-specs-notes').val('');
                    $('#lx-ai-new-category-input').val('').hide();
                    $('#lx-ai-category-select').val('');
                    $('#lx-ai-thumbnail-id').val('');
                    $('#lx-ai-web-image-url').val('');
                    $('#lx-ai-img-thumb').attr('src', '').hide();
                    $('#lx-ai-remove-img-btn').hide();
                    $('input[name="lx_ai_img_source"][value="auto"]').prop('checked', true);
                    $('#lx-ai-img-auto-note').show();
                    $('#lx-ai-img-preview-box').hide();
                    if (shortDescEditor) {
                        shortDescEditor.setHtml('');
                    }
                    if (descEditor) {
                        descEditor.setHtml('');
                    }
                    $('#lx-ai-generate-btn').prop('disabled', false).show();
                    switchToStep(1);
                }

                function setLoadingState(loading, text) {
                    var $btn = $('#lx-ai-generate-btn');
                    var $regenBtn = $('#lx-ai-regenerate-btn');

                    if (loading) {
                        $btn.prop('disabled', true);
                        $regenBtn.prop('disabled', true);
                        $('#lx-ai-generate-btn-text').html('<span class="lx-ai-spinner"></span> ' + (text || 'Đang tạo bằng AI...'));
                    } else {
                        $btn.prop('disabled', false);
                        $regenBtn.prop('disabled', false);
                        var normalLabel = (currentMode === 'url') ? '🚀 Cào & Import bằng AI' : 'Bắt đầu tạo bằng AI';
                        $('#lx-ai-generate-btn-text').text(normalLabel);
                    }
                }
            });
        </script>
        <?php
    }

    /**
     * Cào dữ liệu sản phẩm từ URL của đối thủ
     * 
     * @param string $url URL sản phẩm đối thủ
     * @return array [success => bool, data/error]
     */
    public static function scrape_competitor_product_url($url)
    {
        $url = trim($url);
        if (empty($url)) {
            return ['success' => false, 'error' => 'Đường dẫn URL trống.'];
        }

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return ['success' => false, 'error' => 'Đường dẫn URL không hợp lệ (phải bắt đầu bằng http:// hoặc https://).'];
        }

        $parsed = parse_url($url);
        if (empty($parsed['scheme']) || !in_array(strtolower($parsed['scheme']), ['http', 'https'])) {
            return ['success' => false, 'error' => 'Giao thức URL phải là HTTP hoặc HTTPS.'];
        }

        // Chặn SSRF (kiểm tra private/local IP)
        $host = isset($parsed['host']) ? strtolower($parsed['host']) : '';
        if (empty($host) || in_array($host, ['localhost', '127.0.0.1', '::1']) || preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[0-1])\.)/', $host)) {
            return ['success' => false, 'error' => 'Không được phép cào URL từ mạng nội bộ hoặc localhost.'];
        }

        $user_agent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

        $args = [
            'timeout' => 25,
            'redirection' => 5,
            'sslverify' => false,
            'user-agent' => $user_agent,
            'headers' => [
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
                'Accept-Language' => 'vi-VN,vi;q=0.9,en-US;q=0.8,en;q=0.7',
                'Cache-Control' => 'no-cache',
            ],
        ];

        $response = wp_remote_get($url, $args);
        $html = '';

        if (!is_wp_error($response)) {
            $code = wp_remote_retrieve_response_code($response);
            if ($code === 200) {
                $html = wp_remote_retrieve_body($response);
            }
        }

        // Fallback qua cURL nếu wp_remote_get bị lỗi hoặc trả về mã != 200 (nhiều trang đối thủ chặn WP HTTP API)
        if (empty($html) && function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
            curl_setopt($ch, CURLOPT_TIMEOUT, 25);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
            curl_setopt($ch, CURLOPT_USERAGENT, $user_agent);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
                'Accept-Language: vi-VN,vi;q=0.9,en-US;q=0.8,en;q=0.7',
                'Cache-Control: no-cache',
            ]);
            $curl_result = curl_exec($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($http_code === 200 && !empty($curl_result)) {
                $html = $curl_result;
            }
        }

        if (empty($html)) {
            return ['success' => false, 'error' => 'Không thể tải nội dung từ URL này (website đối thủ có thể chặn bot truy cập tự động hoặc yêu cầu captcha/Cloudflare).'];
        }

        // 1. Trích xuất Ảnh nổi bật (Featured Image)
        $featured_image = '';

        // Ưu tiên 1: Thẻ OpenGraph og:image
        if (preg_match('/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)) {
            $featured_image = trim($m[1]);
        } elseif (preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:image["\']/i', $html, $m)) {
            $featured_image = trim($m[1]);
        }

        // Ưu tiên 2: Thẻ Twitter twitter:image
        if (empty($featured_image)) {
            if (preg_match('/<meta[^>]+name=["\']twitter:image["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)) {
                $featured_image = trim($m[1]);
            } elseif (preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+name=["\']twitter:image["\']/i', $html, $m)) {
                $featured_image = trim($m[1]);
            }
        }

        // Ưu tiên 3: Schema JSON-LD
        if (empty($featured_image)) {
            if (preg_match_all('/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $scripts)) {
                foreach ($scripts[1] as $s) {
                    $json = json_decode(trim($s), true);
                    if ($json && is_array($json)) {
                        $items = isset($json['@graph']) && is_array($json['@graph']) ? $json['@graph'] : [$json];
                        foreach ($items as $item) {
                            if (isset($item['@type']) && in_array(strtolower($item['@type']), ['product', 'individualproduct'])) {
                                if (!empty($item['image'])) {
                                    if (is_array($item['image'])) {
                                        $featured_image = is_string($item['image'][0]) ? $item['image'][0] : (isset($item['image'][0]['url']) ? $item['image'][0]['url'] : '');
                                    } elseif (is_string($item['image'])) {
                                        $featured_image = $item['image'];
                                    }
                                    if (!empty($featured_image)) {
                                        break 2;
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        // Ưu tiên 4: <link rel="image_src" href="...">
        if (empty($featured_image)) {
            if (preg_match('/<link[^>]+rel=["\']image_src["\'][^>]+href=["\']([^"\']+)["\']/i', $html, $m)) {
                $featured_image = trim($m[1]);
            }
        }

        // Ưu tiên 5: Tìm thẻ <img> sản phẩm tiêu biểu
        if (empty($featured_image)) {
            if (preg_match('/<img[^>]+class=["\'][^"\']*(?:wp-post-image|woocommerce-product-gallery__image|product-image|main-image|gallery-image)[^"\']*["\'][^>]+src=["\']([^"\']+)["\']/i', $html, $m)) {
                $featured_image = trim($m[1]);
            } elseif (preg_match('/<div[^>]+class=["\'][^"\']*(?:product-gallery|woocommerce-product-gallery)[^"\']*["\'][^>]*>.*?<img[^>]+src=["\']([^"\']+)["\']/is', $html, $m)) {
                $featured_image = trim($m[1]);
            }
        }

        // Chuẩn hóa URL ảnh (nếu là relative path)
        if (!empty($featured_image)) {
            $featured_image = html_entity_decode($featured_image, ENT_QUOTES | ENT_HTML5);
            if (strpos($featured_image, '//') === 0) {
                $featured_image = (isset($parsed['scheme']) ? $parsed['scheme'] : 'https') . ':' . $featured_image;
            } elseif (strpos($featured_image, 'http') !== 0) {
                $base = (isset($parsed['scheme']) ? $parsed['scheme'] : 'https') . '://' . (isset($parsed['host']) ? $parsed['host'] : '');
                $featured_image = rtrim($base, '/') . '/' . ltrim($featured_image, '/');
            }
        }

        // 2. Trích xuất Tiêu đề trang / Sản phẩm (Lấy đúng tên sản phẩm thực tế, không màu mè)
        $title = '';

        // Ưu tiên 1: Thẻ <h1> chuyên biệt cho tên sản phẩm (WooCommerce, Shopify, Haravan, Sapo...)
        if (preg_match('/<h1[^>]+class=["\'][^"\']*(?:product[_-]title|product-name|entry-title|title-product)[^"\']*["\'][^>]*>(.*?)<\/h1>/is', $html, $m)) {
            $title = trim(strip_tags($m[1]));
        } elseif (preg_match('/<(?:article|main|div)[^>]+class=["\'][^"\']*(?:product-detail|single-product|product-summary|product-info)[^"\']*["\'][^>]*>.*?<h1[^>]*>(.*?)<\/h1>/is', $html, $m)) {
            $title = trim(strip_tags($m[1]));
        }

        // Ưu tiên 2: Schema JSON-LD Product 'name'
        if (empty($title) && !empty($scripts[1])) {
            foreach ($scripts[1] as $s) {
                $json = json_decode(trim($s), true);
                if ($json && is_array($json)) {
                    $items = isset($json['@graph']) && is_array($json['@graph']) ? $json['@graph'] : [$json];
                    foreach ($items as $item) {
                        $item_type = isset($item['@type']) ? (array) $item['@type'] : [];
                        if (in_array('Product', $item_type) && !empty($item['name'])) {
                            $title = trim((string) $item['name']);
                            break 2;
                        }
                    }
                }
            }
        }

        // Ưu tiên 3: Thẻ <h1> bất kỳ trong trang
        if (empty($title) && preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $html, $m)) {
            $title = trim(strip_tags($m[1]));
        }

        // Ưu tiên 4: Thẻ meta og:title hoặc <title>
        if (empty($title)) {
            if (preg_match('/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)) {
                $title = trim($m[1]);
            } elseif (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
                $title = trim(strip_tags($m[1]));
            }
        }

        $title = html_entity_decode($title, ENT_QUOTES | ENT_HTML5);

        // Làm sạch triệt để các đuôi thương hiệu shop, tên miền, câu giật tít phía sau (ví dụ: " - Tên Shop", " | Hasaki.vn", " - Chính Hãng Giá Tốt")
        $title = preg_replace('/\s*[-|–•—:]\s*(?:Chính [Hh]ãng|Giá [Rr]ẻ|[Gg]iá [Tt]ốt|Mua [Nn]gay|[Ss]hop|[Ww]ebsite|[Cc]ông [Tt]y|[Đđ]ại [Ll]ý|[Hh]otline|[A-Za-z0-9\.\-]+\.(?:vn|com|net|org|co)).*$/ui', '', $title);
        $title = preg_replace('/\s*[-|–—]\s*[^-\|–—]+$/u', '', $title);
        $title = trim(preg_replace('/\s+/u', ' ', $title));

        // 3. Trích xuất Giá (nếu có trong meta hoặc JSON-LD)
        $price = '';
        if (preg_match('/<meta[^>]+property=["\']product:price:amount["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)) {
            $price = trim($m[1]);
        } elseif (!empty($scripts[1])) {
            foreach ($scripts[1] as $s) {
                $json = json_decode(trim($s), true);
                if ($json && is_array($json)) {
                    $items = isset($json['@graph']) && is_array($json['@graph']) ? $json['@graph'] : [$json];
                    foreach ($items as $item) {
                        if (!empty($item['offers']['price'])) {
                            $price = trim((string) $item['offers']['price']);
                            break 2;
                        }
                    }
                }
            }
        }

        // 4. Làm sạch HTML để lấy nội dung bài viết và bảng thông số
        $clean_html = preg_replace('/<(script|style|svg|noscript|nav|header|footer|aside|form|iframe)[^>]*>.*?<\/\1>/is', ' ', $html);
        $clean_html = preg_replace('/<!--.*?-->/s', ' ', $clean_html);

        $main_content = '';
        if (preg_match('/<(article|main)[^>]*>(.*?)<\/\1>/is', $clean_html, $m)) {
            $main_content = $m[2];
        } elseif (preg_match('/<div[^>]+class=["\'][^"\']*(?:product-detail|entry-content|product-content|single-product|product-summary|detail-content)[^"\']*["\'][^>]*>(.*?)<\/div>/is', $clean_html, $m)) {
            $main_content = $m[1];
        } else {
            if (preg_match('/<body[^>]*>(.*?)<\/body>/is', $clean_html, $m)) {
                $main_content = $m[1];
            } else {
                $main_content = $clean_html;
            }
        }

        // Giữ lại các thẻ cấu trúc quan trọng
        $allowed_tags = '<h1><h2><h3><h4><h5><h6><p><ul><ol><li><table><thead><tbody><tr><th><td><strong><b>';
        $main_content = strip_tags($main_content, $allowed_tags);

        // Rút gọn khoảng trắng
        $main_content = preg_replace('/[ \t\r\n]+/u', ' ', $main_content);
        $main_content = preg_replace('/(<\/(?:p|h[1-6]|li|tr|table)>)/iu', "$1\n", $main_content);
        $main_content = trim(strip_tags($main_content, '<h1><h2><h3><h4><h5><h6><p><ul><ol><li><table><tr><th><td><strong><b>'));

        // Cắt tối đa 7000 ký tự
        if (mb_strlen($main_content, 'UTF-8') > 7000) {
            $main_content = mb_substr($main_content, 0, 7000, 'UTF-8') . '...';
        }

        return [
            'success' => true,
            'url' => $url,
            'title' => $title,
            'price' => $price,
            'featured_image' => $featured_image,
            'content' => $main_content,
        ];
    }

    /**
     * Tìm kiếm hình ảnh sản phẩm thực tế từ Internet (Bing Images)
     *
     * @param string $query Từ khóa sản phẩm
     * @param int $limit Số lượng ảnh tối đa
     * @return array Danh sách ảnh [url, thumb, title, site]
     */
    public static function search_web_images($query, $limit = 12)
    {
        $query = trim($query);
        if (empty($query)) {
            return [];
        }

        $url = 'https://www.bing.com/images/search?q=' . urlencode($query) . '&first=1&scenario=ImageBasicHover';

        $response = wp_remote_get($url, [
            'timeout' => 10,
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            'sslverify' => false,
        ]);

        if (is_wp_error($response)) {
            return [];
        }

        $html = wp_remote_retrieve_body($response);
        if (empty($html)) {
            return [];
        }

        $results = [];
        preg_match_all('/class="iusc"[^>]*m="([^"]+)"/i', $html, $matches);

        if (!empty($matches[1])) {
            foreach ($matches[1] as $m) {
                if (count($results) >= $limit) {
                    break;
                }

                $json_str = html_entity_decode($m, ENT_QUOTES | ENT_HTML5);
                $data = json_decode($json_str, true);

                if (empty($data['murl'])) {
                    continue;
                }

                $img_url = esc_url_raw($data['murl']);
                $thumb_url = !empty($data['turl']) ? esc_url_raw($data['turl']) : $img_url;
                $title = !empty($data['t']) ? sanitize_text_field(strip_tags($data['t'])) : $query;

                $ext = strtolower(pathinfo(parse_url($img_url, PHP_URL_PATH), PATHINFO_EXTENSION));
                if (in_array($ext, ['svg'])) {
                    continue;
                }

                $parsed_host = parse_url($img_url, PHP_URL_HOST);

                $results[] = [
                    'url' => $img_url,
                    'thumb' => $thumb_url,
                    'title' => $title,
                    'site' => $parsed_host ? preg_replace('/^www\./', '', $parsed_host) : '',
                ];
            }
        }

        return $results;
    }

    /**
     * AJAX: Tìm kiếm hình ảnh sản phẩm từ Internet
     */
    public function ajax_search_web_images()
    {
        if (!current_user_can('edit_products')) {
            wp_send_json_error('Bạn không có quyền quản lý sản phẩm.');
        }

        check_ajax_referer('lx_woo_ai_import_nonce', 'nonce');

        $query = isset($_POST['query']) ? sanitize_text_field(wp_unslash($_POST['query'])) : '';
        if (empty($query)) {
            wp_send_json_error('Vui lòng nhập từ khóa tìm kiếm ảnh.');
        }

        $images = self::search_web_images($query, 12);
        wp_send_json_success($images);
    }

    /**
     * AJAX: Tạo dữ liệu sản phẩm chuẩn SEO qua Gemini AI với format JSON bắt buộc
     */
    public function ajax_generate_product()
    {
        if (!current_user_can('edit_products')) {
            wp_send_json_error('Bạn không có quyền quản lý sản phẩm.');
        }

        check_ajax_referer('lx_woo_ai_import_nonce', 'nonce');

        $api_keys = self::get_ai_keys();
        if (empty($api_keys)) {
            wp_send_json_error('Chưa cấu hình Gemini API Key. Vui lòng cấu hình trong Theme Settings.');
        }

        $input_mode = isset($_POST['input_mode']) && $_POST['input_mode'] === 'url' ? 'url' : 'idea';
        $competitor_url = isset($_POST['competitor_url']) ? esc_url_raw(wp_unslash($_POST['competitor_url'])) : '';
        $product_name = isset($_POST['product_name']) ? sanitize_text_field(wp_unslash($_POST['product_name'])) : '';

        $scraped_data = null;
        if ($input_mode === 'url') {
            if (empty($competitor_url)) {
                wp_send_json_error('Vui lòng nhập đường dẫn (URL) sản phẩm đối thủ.');
            }

            $scraped_result = self::scrape_competitor_product_url($competitor_url);
            if (!$scraped_result['success']) {
                wp_send_json_error($scraped_result['error']);
            }
            $scraped_data = $scraped_result;

            if (empty($product_name) && !empty($scraped_data['title'])) {
                $product_name = $scraped_data['title'];
            }
            if (empty($product_name)) {
                $parsed_host = parse_url($competitor_url, PHP_URL_HOST);
                $product_name = 'Sản phẩm từ ' . ($parsed_host ? preg_replace('/^www\./', '', $parsed_host) : 'đối thủ');
            }
        } else {
            if (empty($product_name)) {
                wp_send_json_error('Vui lòng nhập Tên hoặc Ý tưởng sản phẩm.');
            }
        }

        $cat_id = isset($_POST['category_id']) ? intval($_POST['category_id']) : 0;
        $new_cat = isset($_POST['new_category_name']) ? sanitize_text_field(wp_unslash($_POST['new_category_name'])) : '';
        $category_hint = '';

        if (!empty($new_cat)) {
            $category_hint = $new_cat;
        } elseif ($cat_id > 0) {
            $cat_term = get_term($cat_id, 'product_cat');
            if ($cat_term && !is_wp_error($cat_term)) {
                $category_hint = $cat_term->name;
            }
        }

        $regular_price = isset($_POST['regular_price']) ? sanitize_text_field($_POST['regular_price']) : '';
        $sale_price = isset($_POST['sale_price']) ? sanitize_text_field($_POST['sale_price']) : '';
        $specs_notes = isset($_POST['specs_notes']) ? sanitize_textarea_field(wp_unslash($_POST['specs_notes'])) : '';
        $tone = isset($_POST['tone']) ? sanitize_text_field($_POST['tone']) : 'professional';

        // Nếu ở chế độ URL mà người dùng chưa nhập giá nhưng cào được giá từ đối thủ
        if ($input_mode === 'url' && empty($regular_price) && !empty($scraped_data['price'])) {
            $regular_price = preg_replace('/[^0-9]/', '', $scraped_data['price']);
        }

        // Tone instruction
        $tone_guide = 'Phong cách viết: Chuyên nghiệp, khách quan, giàu sức thuyết phục và chuẩn SEO E-commerce.';
        if ($tone === 'technical') {
            $tone_guide = 'Phong cách viết: Kỹ thuật chuyên sâu, tập trung vào thông số kỹ thuật chính xác, độ bền, tiêu chuẩn kiểm định.';
        } elseif ($tone === 'high_converting') {
            $tone_guide = 'Phong cách viết: Bán hàng hấp dẫn, nhấn mạnh vào lợi ích thực tế của khách hàng, giải quyết triệt để nỗi đau của người mua.';
        } elseif ($tone === 'luxury') {
            $tone_guide = 'Phong cách viết: Tinh tế, sang trọng, nâng tầm giá trị thương hiệu và tính thẩm mỹ cao.';
        }

        // Xây dựng System Prompt với STRICT JSON SCHEMA
        if ($input_mode === 'url' && !empty($scraped_data)) {
            $system_prompt = "Bạn là chuyên gia E-Commerce Copywriting & Senior Technical SEO hàng đầu cho WooCommerce.\n";
            $system_prompt .= "Nhiệm vụ: Bạn vừa nhận được nội dung cào từ trang sản phẩm của đối thủ cạnh tranh tại URL: " . $competitor_url . ".\n\n";
            $system_prompt .= "DỮ LIỆU THÔ CÀO ĐƯỢC TỪ TRANG ĐỐI THỦ:\n";
            $system_prompt .= "- Tiêu đề gốc trang đối thủ: \"" . $scraped_data['title'] . "\"\n";
            $system_prompt .= "- Toàn bộ nội dung & thông số kỹ thuật trích xuất từ trang đối thủ:\n\"\"\"\n" . $scraped_data['content'] . "\n\"\"\"\n\n";

            if (!empty($category_hint)) {
                $system_prompt .= "- Định hướng danh mục: \"" . $category_hint . "\"\n";
            }
            if (!empty($specs_notes)) {
                $system_prompt .= "- Ghi chú bổ sung từ người dùng: \"" . $specs_notes . "\"\n";
            }
            $system_prompt .= "- " . $tone_guide . "\n\n";

            $system_prompt .= "CÁC NGUYÊN TẮC XỬ LÝ NỘI DUNG BẮT BUỘC (CRITICAL RULES):\n";
            $system_prompt .= "1. TIÊU ĐỀ / TÊN SẢN PHẨM (name) - KHÔNG MÀU MÈ, LẤY ĐÚNG TÊN ĐỐI THỦ:\n";
            $system_prompt .= "   - LẤY ĐÚNG TÊN SẢN PHẨM THỰC TẾ CỦA ĐỐI THỦ: \"" . $scraped_data['title'] . "\".\n";
            $system_prompt .= "   - TUYỆT ĐỐI KHÔNG sáng tạo thêm từ ngữ màu mè, hoa mỹ, giật tít quảng cáo (như 'Đỉnh cao', 'Siêu cấp', 'Chính hãng', 'Giá tốt nhất', 'Hoàn hảo'...). Giữ đúng tên thương mại và mã model của sản phẩm.\n";
            $system_prompt .= "2. BÀI VIẾT VÀ MÔ TẢ (100% REWRITE - UNIQUE CONTENT):\n";
            $system_prompt .= "   - Viết lại toàn bộ mô tả ngắn (short_description) và bài viết chi tiết (description) bằng văn phong mới mẻ, tự nhiên, cuốn hút và chuẩn SEO để tránh trùng lặp nội dung với đối thủ.\n";
            $system_prompt .= "   - TUYỆT ĐỐI KHÔNG sao chép nguyên văn từng câu chữ để tránh duplicate content của Google.\n";
            $system_prompt .= "   - GIỮ NGUYÊN TOÀN BỘ các thông số kỹ thuật chính xác, tính năng cốt lõi, vật liệu, kích thước, công nghệ, xuất xứ từ sản phẩm đối thủ.\n";
            $system_prompt .= "3. LƯỢC BỎ TRIỆT ĐỂ MỌI THÔNG TIN LIÊN HỆ & THƯƠNG HIỆU CỦA SHOP ĐỐI THỦ:\n";
            $system_prompt .= "   - XÓA SẠCH toàn bộ số điện thoại, Hotline, Zalo, tổng đài, số bàn.\n";
            $system_prompt .= "   - XÓA SẠCH địa chỉ showroom, cửa hàng, chi nhánh, kho hàng của đối thủ.\n";
            $system_prompt .= "   - XÓA SẠCH email, liên kết website đối thủ, link mạng xã hội (Facebook, Fanpage, Youtube...).\n";
            $system_prompt .= "   - XÓA SẠCH tên shop, tên đại lý hoặc thương hiệu bán lẻ của đối thủ (chỉ giữ lại tên nhà sản xuất gốc nếu là thương hiệu quốc tế/chính hãng).\n";
            $system_prompt .= "   - XÓA SẠCH các câu chào mời hoặc chính sách riêng của shop đối thủ.\n";
            $system_prompt .= "4. BÓC TÁCH THÔNG SỐ VÀ CẤU TRÚC DỮ LIỆU:\n";
            $system_prompt .= "   - specs: Bóc tách toàn bộ thông số kỹ thuật thành mảng các cặp [{\"label\": \"...\", \"value\": \"...\"}], tối thiểu 4 - 10 thông số kỹ thuật thực tế.\n";
            $system_prompt .= "   - regular_price & sale_price: BẮT BUỘC ĐỂ TRỐNG (chuỗi rỗng \"\"), tuyệt đối không điền giá bán để khách hàng tự điều chỉnh sau.\n";
            $system_prompt .= "   - short_description: BẮT BUỘC 100% LUÔN LUÔN định dạng ở dạng danh sách <ul><li>...</li></ul> (TUYỆT ĐỐI KHÔNG dùng thẻ <p> hay câu văn tự do ngoài danh sách; bao gồm 4 - 6 gạch đầu dòng <li> nêu bật tính năng cốt lõi, công dụng vượt trội và ưu điểm nổi bật nhất của sản phẩm).\n";
            $system_prompt .= "   - description: Bài viết chi tiết chuẩn SEO (gồm các tiêu đề <h2>, <h3>, các đoạn <p>, bảng <table> trình bày thông số kỹ thuật và <ul><li>).\n";
            $system_prompt .= "   - seo: Tạo focus_keyword, seo_title (lấy theo tên sản phẩm đối thủ), meta_description (140-160 ký tự).\n";
            $system_prompt .= "5. CHỈ TRẢ VỀ DUY NHẤT CHUỖI JSON HỢP LỆ THEO JSON SCHEMA, KHÔNG CÓ BẤT KỲ VĂN BẢN NÀO NGOÀI JSON.\n\n";
        } else {
            $system_prompt = "Bạn là chuyên gia E-Commerce Copywriting & Senior Technical SEO hàng đầu cho WooCommerce.\n";
            $system_prompt .= "Nhiệm vụ: Phân tích thông tin sản phẩm bên dưới và xuất ra DUY NHẤT một chuỗi JSON hợp lệ 100% tuân thủ cấu trúc sản phẩm WooCommerce chuẩn SEO.\n\n";
            $system_prompt .= "THÔNG TIN SẢN PHẨM TỪ NGƯỜI DÙNG:\n";
            $system_prompt .= "- Tên / Ý tưởng / Từ khóa chính: \"" . $product_name . "\"\n";
            if (!empty($category_hint)) {
                $system_prompt .= "- Ngành hàng / Danh mục định hướng: \"" . $category_hint . "\"\n";
            }
            if (!empty($regular_price)) {
                $system_prompt .= "- Mức giá niêm yết người dùng nhập: " . $regular_price . " VNĐ\n";
            }
            if (!empty($sale_price)) {
                $system_prompt .= "- Mức giá khuyến mãi người dùng nhập: " . $sale_price . " VNĐ\n";
            }
            if (!empty($specs_notes)) {
                $system_prompt .= "- Ghi chú thông số / đặc điểm người dùng cung cấp:\n\"" . $specs_notes . "\"\n";
            }
            $system_prompt .= "- " . $tone_guide . "\n\n";

            $system_prompt .= "QUY TẮC BẮT BUỘC:\n";
            $system_prompt .= "1. name: Tên sản phẩm chuẩn SEO (50-70 ký tự), chứa từ khóa chính, viết hoa chữ cái đầu mỗi từ, KHÔNG viết hoa toàn bộ (ALL CAPS), KHÔNG spam ký tự đặc biệt.\n";
            $system_prompt .= "2. slug: Đường dẫn tiếng Việt không dấu, phân tách bằng dấu gạch ngang (ví dụ: ong-nhua-gan-xoan-hdpe-2-lop-d110).\n";
            $system_prompt .= "3. sku: Mã sản phẩm chuyên nghiệp viết hoa, ngắn gọn (ví dụ: HDPE-D110-01, SERUM-B5-PRO).\n";
            $system_prompt .= "4. regular_price: Giá bán niêm yết là số nguyên dương tính theo VNĐ (nếu người dùng chưa cung cấp, hãy tự ước lượng mức giá hợp lý theo thị trường Việt Nam).\n";
            $system_prompt .= "5. sale_price: Giá khuyến mãi (phải nhỏ hơn regular_price, hoặc để chuỗi rỗng \"\" nếu không có khuyến mãi).\n";
            $system_prompt .= "6. short_description: BẮT BUỘC 100% LUÔN LUÔN định dạng ở dạng danh sách <ul><li>...</li></ul> (TUYỆT ĐỐI KHÔNG dùng thẻ <p> hay câu văn tự do ngoài danh sách; bao gồm 4 - 6 gạch đầu dòng <li> nêu bật các đặc điểm, công dụng và ưu điểm bán hàng quan trọng nhất).\n";
            $system_prompt .= "7. description: Bài viết chi tiết sản phẩm cực kỳ bài bản và tối ưu SEO, bọc trong các thẻ HTML chuẩn:\n";
            $system_prompt .= "   - Tiêu đề phụ <h2> cho các phần lớn (Tổng quan, Ưu điểm vượt trội, Ứng dụng thực tế, Hướng dẫn sử dụng & bảo quản, Cam kết chất lượng & Bảo hành).\n";
            $system_prompt .= "   - Tiêu đề phụ <h3> cho các chi tiết nhỏ.\n";
            $system_prompt .= "   - Bảng HTML <table> với các hàng <tr><th>...</th><td>...</td></tr> trình bày thông số kỹ thuật rõ ràng.\n";
            $system_prompt .= "   - Các đoạn văn <p> súc tích, mạch lạc; danh sách <ul><li> nổi bật.\n";
            $system_prompt .= "8. specs: Mảng các object thông số kỹ thuật [{\"label\": \"Tên thông số\", \"value\": \"Giá trị\"}], tối thiểu 4 - 8 thông số thực tế phù hợp với sản phẩm.\n";
            $system_prompt .= "9. tags: Mảng từ 5 - 8 từ khóa SEO liên quan mật thiết.\n";
            $system_prompt .= "10. seo: Object chứa SEO Title (tối đa 60 ký tự, hấp dẫn), Focus Keyword (từ khóa chính), Meta Description (140-160 ký tự, không ngắt câu lửng lơ).\n";
            $system_prompt .= "11. CHỈ TRẢ VỀ DUY NHẤT CHUỖI JSON HỢP LỆ. KHÔNG BAO BỌC BỞI MARKDOWN CODE BLOCK (```json), KHÔNG CÓ BẤT KỲ VĂN BẢN NÀO NGOÀI JSON.\n\n";
        }

        $system_prompt .= "CẤU TRÚC JSON SCHEMA BẮT BUỘC:\n";
        $system_prompt .= "{\n";
        $system_prompt .= "  \"name\": \"Tên sản phẩm chuẩn SEO\",\n";
        $system_prompt .= "  \"slug\": \"slug-san-pham-khong-dau\",\n";
        $system_prompt .= "  \"sku\": \"MA-SKU-CHUAN\",\n";
        $system_prompt .= "  \"regular_price\": 250000,\n";
        $system_prompt .= "  \"sale_price\": 199000,\n";
        $system_prompt .= "  \"short_description\": \"<ul><li>Ưu điểm nổi bật 1...</li><li>Ưu điểm nổi bật 2...</li><li>Ưu điểm nổi bật 3...</li><li>Cam kết chất lượng chính hãng 100%</li></ul>\",\n";
        $system_prompt .= "  \"description\": \"<h2>Giới thiệu chi tiết</h2><p>...</p><h3>Ưu điểm nổi bật</h3><ul><li>...</li></ul><h3>Thông số kỹ thuật</h3><table>...</table><h3>Hướng dẫn sử dụng & Bảo quản</h3><p>...</p><h3>Cam kết chất lượng</h3><p>...</p>\",\n";
        $system_prompt .= "  \"specs\": [\n";
        $system_prompt .= "    {\"label\": \"Chất liệu\", \"value\": \"Nhựa nguyên sinh cao cấp\"},\n";
        $system_prompt .= "    {\"label\": \"Xuất xứ\", \"value\": \"Việt Nam\"}\n";
        $system_prompt .= "  ],\n";
        $system_prompt .= "  \"suggested_category\": \"Tên danh mục phù hợp\",\n";
        $system_prompt .= "  \"tags\": [\"từ khóa 1\", \"từ khóa 2\", \"từ khóa 3\"],\n";
        $system_prompt .= "  \"seo\": {\n";
        $system_prompt .= "    \"focus_keyword\": \"từ khóa chính\",\n";
        $system_prompt .= "    \"seo_title\": \"Tiêu đề SEO chuẩn Yoast/RankMath\",\n";
        $system_prompt .= "    \"meta_description\": \"Thẻ mô tả SEO thu hút click\"\n";
        $system_prompt .= "  }\n";
        $system_prompt .= "}";

        $request_payload = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $system_prompt]
                    ]
                ]
            ],
            'generationConfig' => [
                'response_mime_type' => 'application/json',
                'temperature' => 0.3
            ]
        ];

        if (!function_exists('lx_gemini_generate_text')) {
            wp_send_json_error('Hàm kết nối AI (lx_gemini_generate_text) không khả dụng.');
        }

        $gemini_result = lx_gemini_generate_text($api_keys, $request_payload, [
            'timeout' => 45,
            'max_attempts' => 6,
        ]);

        if (!$gemini_result['success']) {
            wp_send_json_error('AI không thể tạo dữ liệu: ' . $gemini_result['error']);
        }

        $raw_text = trim($gemini_result['text']);
        // Xóa markdown block nếu có
        $clean_json = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $raw_text);

        $json_data = json_decode($clean_json, true);
        if (!$json_data || !is_array($json_data)) {
            wp_send_json_error('Dữ liệu AI trả về không đúng định dạng JSON: ' . substr($clean_json, 0, 300));
        }

        // Đảm bảo tuyệt đối short_description luôn luôn là format ở dạng danh sách <ul><li>...</li></ul>
        if (!empty($json_data['short_description'])) {
            $json_data['short_description'] = self::normalize_short_description_to_ul($json_data['short_description']);
        }

        // Chế độ Import bằng URL:
        if ($input_mode === 'url') {
            // Luôn luôn để trống giá bán để khách hàng tự điều chỉnh sau
            $json_data['regular_price'] = '';
            $json_data['sale_price'] = '';

            // Tiêu đề sản phẩm: lấy đúng tên sản phẩm như đối thủ, không màu mè
            if (!empty($scraped_data['title'])) {
                $clean_title = trim($scraped_data['title']);
                $json_data['name'] = $clean_title;
                $json_data['slug'] = sanitize_title($clean_title);
                if (isset($json_data['seo']) && is_array($json_data['seo'])) {
                    $json_data['seo']['seo_title'] = $clean_title;
                }
            }
        }

        // Tự động tìm kiếm ảnh thực tế phù hợp trên Internet nếu chọn auto
        $img_source = isset($_POST['img_source']) ? sanitize_text_field($_POST['img_source']) : 'auto';
        $web_image_url = isset($_POST['web_image_url']) ? esc_url_raw($_POST['web_image_url']) : '';

        if ($input_mode === 'url' && !empty($scraped_data['featured_image']) && $img_source === 'auto' && empty($web_image_url)) {
            $json_data['suggested_image_url'] = $scraped_data['featured_image'];
            $json_data['suggested_thumb_url'] = $scraped_data['featured_image'];
            $json_data['is_competitor_image'] = true;
        } elseif ($img_source === 'auto' && empty($web_image_url)) {
            $search_kw = !empty($json_data['name']) ? $json_data['name'] : $product_name;
            $web_images = self::search_web_images($search_kw, 12);
            if (!empty($web_images)) {
                $json_data['suggested_image_url'] = $web_images[0]['url'];
                $json_data['suggested_thumb_url'] = $web_images[0]['thumb'];
                $json_data['web_images_list'] = $web_images;
            }
        } elseif (!empty($web_image_url)) {
            $json_data['suggested_image_url'] = $web_image_url;
            $json_data['suggested_thumb_url'] = $web_image_url;
        }

        wp_send_json_success($json_data);
    }

    /**
     * AJAX: Lưu và tạo sản phẩm vào WooCommerce với đầy đủ thuộc tính & SEO
     */
    public function ajax_save_product()
    {
        if (!current_user_can('edit_products')) {
            wp_send_json_error('Bạn không có quyền quản lý sản phẩm.');
        }

        check_ajax_referer('lx_woo_ai_import_nonce', 'nonce');

        $p = isset($_POST['product']) && is_array($_POST['product']) ? $_POST['product'] : [];
        if (empty($p['name'])) {
            wp_send_json_error('Thiếu tên sản phẩm.');
        }

        if (!class_exists('WC_Product_Simple')) {
            wp_send_json_error('WooCommerce không khả dụng.');
        }

        $product = new WC_Product_Simple();

        // 1. Tên & Slug
        $product->set_name(sanitize_text_field(wp_unslash($p['name'])));
        if (!empty($p['slug'])) {
            $product->set_slug(sanitize_title($p['slug']));
        }

        // 2. Trạng thái xuất bản
        $status = (!empty($p['status']) && in_array($p['status'], ['publish', 'draft'])) ? $p['status'] : 'publish';
        $product->set_status($status);

        // 3. Giá bán (nếu để trống thì xóa trắng để khách hàng tự điều chỉnh sau)
        if (isset($p['regular_price']) && trim($p['regular_price']) !== '') {
            $reg_price = floatval(preg_replace('/[^0-9.]/', '', $p['regular_price']));
            if ($reg_price > 0) {
                $product->set_regular_price($reg_price);
            } else {
                $product->set_regular_price('');
                $product->set_price('');
            }
        } else {
            $product->set_regular_price('');
            $product->set_price('');
        }

        if (isset($p['sale_price']) && trim($p['sale_price']) !== '') {
            $sale_price = floatval(preg_replace('/[^0-9.]/', '', $p['sale_price']));
            if ($sale_price > 0) {
                $product->set_sale_price($sale_price);
            } else {
                $product->set_sale_price('');
            }
        } else {
            $product->set_sale_price('');
        }

        // 4. SKU
        if (!empty($p['sku'])) {
            $sku = sanitize_text_field($p['sku']);
            $existing_id = wc_get_product_id_by_sku($sku);
            if ($existing_id && $existing_id !== 0) {
                $sku = $sku . '-' . wp_rand(100, 999);
            }
            $product->set_sku($sku);
        }

        // 5. Nội dung mô tả (đảm bảo short_description luôn luôn là format ul > li)
        if (!empty($p['short_description'])) {
            $short_desc = self::normalize_short_description_to_ul(wp_unslash($p['short_description']));
            $product->set_short_description(wp_kses_post($short_desc));
        }
        if (!empty($p['description'])) {
            $product->set_description(wp_kses_post(wp_unslash($p['description'])));
        }

        // 6. Quản lý kho mặc định
        $product->set_manage_stock(false);
        $product->set_stock_status('instock');

        // 7. Ảnh đại diện sản phẩm (Từ Thư viện Media hoặc Tự động tải từ mạng)
        if (!empty($p['thumbnail_id'])) {
            $thumb_id = intval($p['thumbnail_id']);
            if (wp_attachment_is_image($thumb_id)) {
                $product->set_image_id($thumb_id);
            }
        } elseif (!empty($p['web_image_url'])) {
            $web_img = esc_url_raw($p['web_image_url']);
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';

            $tmp = download_url($web_img, 20);
            if (is_wp_error($tmp)) {
                // Fallback qua cURL nếu download_url bị chặn User-Agent
                $tmp = wp_tempnam(sanitize_title($product->get_name()) . '.jpg');
                $fp = fopen($tmp, 'wb');
                if ($fp) {
                    $ch = curl_init($web_img);
                    curl_setopt($ch, CURLOPT_FILE, $fp);
                    curl_setopt($ch, CURLOPT_HEADER, 0);
                    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
                    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
                    curl_exec($ch);
                    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    fclose($fp);
                    if ($http_code < 200 || $http_code >= 300 || filesize($tmp) === 0) {
                        @unlink($tmp);
                        $tmp = false;
                    }
                } else {
                    $tmp = false;
                }
            }

            if ($tmp && file_exists($tmp)) {
                $url_path = parse_url($web_img, PHP_URL_PATH);
                $ext = pathinfo($url_path, PATHINFO_EXTENSION);
                $ext = strtolower(preg_replace('/[^a-z0-9]/', '', $ext));
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                    $ext = 'jpg';
                }
                $file_name = sanitize_title($product->get_name()) . '-' . time() . '.' . $ext;
                $file_array = [
                    'name' => $file_name,
                    'tmp_name' => $tmp,
                ];

                $attachment_id = media_handle_sideload($file_array, 0, $product->get_name());
                if (!is_wp_error($attachment_id)) {
                    update_post_meta($attachment_id, '_wp_attachment_image_alt', $product->get_name());
                    $product->set_image_id($attachment_id);
                } else {
                    @unlink($tmp);
                }
            }
        }

        // 8. Danh mục sản phẩm (Category)
        $cat_ids = [];
        if (!empty($p['category_id'])) {
            $cat_ids[] = intval($p['category_id']);
        } elseif (!empty($p['category_name'])) {
            $cat_name = sanitize_text_field(wp_unslash($p['category_name']));
            $term = term_exists($cat_name, 'product_cat');
            if (!$term) {
                $term = wp_insert_term($cat_name, 'product_cat');
            }
            if (!is_wp_error($term) && isset($term['term_id'])) {
                $cat_ids[] = intval($term['term_id']);
            }
        }
        if (!empty($cat_ids)) {
            $product->set_category_ids($cat_ids);
        }

        // 9. Thẻ Tags
        if (!empty($p['tags'])) {
            $tags_arr = is_array($p['tags']) ? $p['tags'] : explode(',', $p['tags']);
            $tag_ids = [];
            foreach ($tags_arr as $t_name) {
                $t_name = trim($t_name);
                if (empty($t_name))
                    continue;
                $term = term_exists($t_name, 'product_tag');
                if (!$term) {
                    $term = wp_insert_term($t_name, 'product_tag');
                }
                if (!is_wp_error($term) && isset($term['term_id'])) {
                    $tag_ids[] = intval($term['term_id']);
                }
            }
            if (!empty($tag_ids)) {
                $product->set_tag_ids($tag_ids);
            }
        }

        // Lưu sản phẩm vào DB
        $product_id = $product->save();
        if (!$product_id || is_wp_error($product_id)) {
            wp_send_json_error('Không thể lưu sản phẩm vào cơ sở dữ liệu.');
        }

        // 10. Lưu Bảng thông số kỹ thuật vào ACF repeater `field_lx_product_specs_list`
        if (!empty($p['specs']) && is_array($p['specs']) && function_exists('lx_kit_update_field')) {
            $specs_repeater = [];
            foreach ($p['specs'] as $spec) {
                if (!empty($spec['label']) && !empty($spec['value'])) {
                    $specs_repeater[] = [
                        'spec_name' => sanitize_text_field($spec['label']),
                        'spec_value' => sanitize_text_field($spec['value']),
                    ];
                }
            }
            if (!empty($specs_repeater)) {
                lx_kit_update_field('field_lx_product_specs_list', $specs_repeater, $product_id);
            }
        }

        // 11. Lưu cấu hình SEO (Tương thích Yoast SEO & Rank Math)
        if (!empty($p['seo']) && is_array($p['seo'])) {
            $seo_title = !empty($p['seo']['seo_title']) ? sanitize_text_field($p['seo']['seo_title']) : '';
            $meta_desc = !empty($p['seo']['meta_description']) ? sanitize_text_field($p['seo']['meta_description']) : '';
            $focus_kw = !empty($p['seo']['focus_keyword']) ? sanitize_text_field($p['seo']['focus_keyword']) : '';

            if ($seo_title !== '') {
                update_post_meta($product_id, '_yoast_wpseo_title', $seo_title);
                update_post_meta($product_id, 'rank_math_title', $seo_title);
            }
            if ($meta_desc !== '') {
                update_post_meta($product_id, '_yoast_wpseo_metadesc', $meta_desc);
                update_post_meta($product_id, 'rank_math_description', $meta_desc);
            }
            if ($focus_kw !== '') {
                update_post_meta($product_id, '_yoast_wpseo_focuskw', $focus_kw);
                update_post_meta($product_id, 'rank_math_focus_keyword', $focus_kw);
            }
        }

        wp_send_json_success([
            'product_id' => $product_id,
            'name' => $product->get_name(),
            'edit_url' => get_edit_post_link($product_id, 'raw'),
            'view_url' => get_permalink($product_id),
        ]);
    }

    /**
     * Chuẩn hóa phần mô tả ngắn (short_description) luôn luôn 100% ở định dạng danh sách <ul><li>...</li></ul>
     *
     * @param string $html
     * @return string
     */
    public static function normalize_short_description_to_ul($html)
    {
        $html = trim((string) $html);
        if (empty($html)) {
            return '';
        }

        // 1. Nếu đã có sẵn thẻ <ul>...</ul>, trích xuất và chuẩn hóa
        if (preg_match('/<ul[^>]*>.*?<\/ul>/is', $html, $matches)) {
            return $matches[0];
        }

        // 2. Nếu có các thẻ <li> nhưng chưa bọc <ul>
        if (strpos($html, '<li>') !== false) {
            return '<ul>' . strip_tags($html, '<li><strong><b><em><span class="lx_wow_item">') . '</ul>';
        }

        // 3. Nếu là các đoạn văn bản (<p>, <div>, hoặc ngắt dòng \r\n), tách thành từng dòng và bọc <li>
        $lines = preg_split('/<\/(?:p|div|li|h[1-6])>|[\r\n]+/', $html);
        $clean_lis = '';
        foreach ($lines as $line) {
            $line = trim(strip_tags($line, '<strong><b><em>'));
            // Xóa các ký tự bullet gạch đầu dòng, dấu sao, số thứ tự (vd: "• ", "- ", "* ", "1. ")
            $line = preg_replace('/^[•\-\*\x{2022}\x{2023}\x{25E6}\x{2043}\x{2219}\d+\.]\s*/u', '', $line);
            if (!empty($line)) {
                $clean_lis .= '<li>' . $line . '</li>';
            }
        }

        if (!empty($clean_lis)) {
            return '<ul>' . $clean_lis . '</ul>';
        }

        // 4. Fallback: nếu chỉ là một câu đơn lẻ
        $plain = trim(strip_tags($html, '<strong><b><em>'));
        return !empty($plain) ? '<ul><li>' . $plain . '</li></ul>' : '';
    }
}

// Khởi chạy module
LX_Woo_AI_Import_Product::get_instance();

