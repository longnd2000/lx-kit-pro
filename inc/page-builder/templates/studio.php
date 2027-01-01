<?php
/**
 * LX Page Builder — Split-Screen Visual Studio Template
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

$page_id = isset($_GET['page_id']) ? absint($_GET['page_id']) : 0;
$post    = get_post($page_id);
$title   = $post ? (string) $post->post_title : '';
$is_enabled = LX_PB_Storage::is_enabled($page_id);
$has_draft  = LX_PB_Storage::has_unpublished_changes($page_id);
$init_state = ($is_enabled && !$has_draft) ? 'saved' : 'draft';
$init_label = $has_draft
    ? __('Có bản nháp', 'lx-landing')
    : ($is_enabled ? __('Đã xuất bản', 'lx-landing') : __('Chưa xuất bản', 'lx-landing'));
$preview_url = add_query_arg([
    'lx_pb_preview' => '1',
    'page_id'       => $page_id,
    '_wpnonce'      => wp_create_nonce('lx_pb_preview_' . $page_id),
], home_url('/'));
?>
<div id="lx-pb-studio" class="lx-pb-studio" aria-label="<?php echo esc_attr__('LX Page Builder Studio', 'lx-landing'); ?>">
    <!-- Top Command Bar -->
    <header class="lx-pb-topbar">
        <div class="lx-pb-topbar-left">
            <a href="<?php echo esc_url(admin_url('admin.php?page=lx-page-builder')); ?>" class="lx-pb-top-icon-btn" title="<?php echo esc_attr__('Về danh sách LX Page Builder', 'lx-landing'); ?>">
                <span class="dashicons dashicons-arrow-left-alt2"></span>
            </a>
            <span class="lx-pb-logo-pill">LX Builder</span>
            <div class="lx-pb-page-switcher">
                <button type="button" class="lx-pb-page-title-btn" id="lx-pb-page-switcher-btn" aria-haspopup="true" aria-expanded="false">
                    <span id="lx-pb-topbar-page-title"><?php echo esc_html($title !== '' ? $title : __('(Chưa đặt tiêu đề)', 'lx-landing')); ?></span>
                    <span class="dashicons dashicons-arrow-down-alt2"></span>
                </button>
                <div class="lx-pb-dropdown" id="lx-pb-page-dropdown" hidden></div>
            </div>
            <span class="lx-pb-status-pill" id="lx-pb-status-pill" data-state="<?php echo esc_attr($init_state); ?>">
                <?php echo esc_html($init_label); ?>
            </span>
        </div>

        <div class="lx-pb-topbar-center" role="group" aria-label="<?php echo esc_attr__('Kích thước màn hình xem trước', 'lx-landing'); ?>">
            <button type="button" class="lx-pb-device-btn is-active" data-device="desktop" title="Desktop (100%)">
                <span class="dashicons dashicons-desktop"></span>
                <span>Desktop</span>
            </button>
            <button type="button" class="lx-pb-device-btn" data-device="tablet" title="Tablet (768px)">
                <span class="dashicons dashicons-tablet"></span>
                <span>Tablet</span>
            </button>
            <button type="button" class="lx-pb-device-btn" data-device="mobile" title="Mobile (390px)">
                <span class="dashicons dashicons-smartphone"></span>
                <span>Mobile</span>
            </button>
        </div>

        <div class="lx-pb-topbar-right">
            <button type="button" class="lx-pb-top-icon-btn" id="lx-pb-undo-btn" title="<?php echo esc_attr__('Hoàn tác (Ctrl+Z)', 'lx-landing'); ?>" disabled>
                <span class="dashicons dashicons-undo"></span>
            </button>
            <button type="button" class="lx-pb-top-icon-btn" id="lx-pb-redo-btn" title="<?php echo esc_attr__('Làm lại (Ctrl+Shift+Z)', 'lx-landing'); ?>" disabled>
                <span class="dashicons dashicons-redo"></span>
            </button>
            <div class="lx-pb-more-wrap">
                <button type="button" class="lx-pb-top-icon-btn" id="lx-pb-tools-btn" title="<?php echo esc_attr__('Xuất / Nhập JSON & công cụ', 'lx-landing'); ?>" aria-haspopup="true" aria-expanded="false">
                    <span class="dashicons dashicons-ellipsis"></span>
                </button>
                <div class="lx-pb-dropdown lx-pb-dropdown--right" id="lx-pb-tools-dropdown" hidden>
                    <button type="button" class="lx-pb-dropdown-item" id="lx-pb-export-btn">
                        <span class="dashicons dashicons-download"></span>
                        <span><?php echo esc_html__('Xuất file JSON', 'lx-landing'); ?></span>
                    </button>
                    <button type="button" class="lx-pb-dropdown-item" id="lx-pb-import-btn">
                        <span class="dashicons dashicons-upload"></span>
                        <span><?php echo esc_html__('Nhập file JSON vào nháp', 'lx-landing'); ?></span>
                    </button>
                    <a class="lx-pb-dropdown-item" href="<?php echo esc_url($preview_url); ?>" target="_blank" rel="noopener noreferrer">
                        <span class="dashicons dashicons-external"></span>
                        <span><?php echo esc_html__('Mở xem trước tab mới', 'lx-landing'); ?></span>
                    </a>
                    <a class="lx-pb-dropdown-item" href="<?php echo esc_url(get_permalink($page_id)); ?>" target="_blank" rel="noopener noreferrer">
                        <span class="dashicons dashicons-visibility"></span>
                        <span><?php echo esc_html__('Xem trang đang chạy', 'lx-landing'); ?></span>
                    </a>
                    <a class="lx-pb-dropdown-item" href="<?php echo esc_url(get_edit_post_link($page_id, 'raw')); ?>">
                        <span class="dashicons dashicons-wordpress"></span>
                        <span><?php echo esc_html__('Về trình sửa WP', 'lx-landing'); ?></span>
                    </a>
                </div>
            </div>
            <button type="button" class="lx-pb-top-btn lx-pb-top-btn--draft" id="lx-pb-save-draft-btn" title="<?php echo esc_attr__('Lưu bản nháp (Ctrl+S)', 'lx-landing'); ?>">
                <?php echo esc_html__('Lưu nháp', 'lx-landing'); ?>
            </button>
            <button type="button" class="lx-pb-top-btn lx-pb-top-btn--publish" id="lx-pb-publish-btn">
                <span class="dashicons dashicons-cloud-upload"></span>
                <span><?php echo esc_html__('Xuất bản', 'lx-landing'); ?></span>
            </button>
        </div>
    </header>

    <!-- Main Split Workspace -->
    <div class="lx-pb-workspace" id="lx-pb-workspace">
        <!-- Left Sidebar Panel -->
        <aside class="lx-pb-sidebar" id="lx-pb-sidebar">
            <nav class="lx-pb-tabs" role="tablist" aria-label="<?php echo esc_attr__('Điều hướng trình dựng', 'lx-landing'); ?>">
                <button type="button" role="tab" class="lx-pb-tab is-active" data-tab="library" aria-selected="true">
                    <span class="dashicons dashicons-plus-alt"></span>
                    <span><?php echo esc_html__('Khối', 'lx-landing'); ?></span>
                </button>
                <button type="button" role="tab" class="lx-pb-tab" data-tab="layers" aria-selected="false">
                    <span class="dashicons dashicons-list-view"></span>
                    <span><?php echo esc_html__('Cấu trúc', 'lx-landing'); ?></span>
                    <em class="lx-pb-tab-count" id="lx-pb-layers-count">0</em>
                </button>
                <button type="button" role="tab" class="lx-pb-tab" data-tab="inspector" aria-selected="false">
                    <span class="dashicons dashicons-edit"></span>
                    <span><?php echo esc_html__('Chỉnh sửa', 'lx-landing'); ?></span>
                </button>
            </nav>

            <!-- Validation Banner -->
            <div class="lx-pb-validation-bar" id="lx-pb-validation-bar" hidden>
                <button type="button" class="lx-pb-validation-toggle" id="lx-pb-validation-toggle">
                    <span class="dashicons dashicons-warning"></span>
                    <span id="lx-pb-validation-summary"></span>
                    <span class="dashicons dashicons-arrow-down-alt2"></span>
                </button>
                <ul class="lx-pb-validation-list" id="lx-pb-validation-list" hidden></ul>
            </div>

            <div class="lx-pb-sidebar-body">
                <div class="lx-pb-pane is-active" data-pane="library" id="lx-pb-pane-library"></div>
                <div class="lx-pb-pane" data-pane="layers" id="lx-pb-pane-layers"></div>
                <div class="lx-pb-pane" data-pane="inspector" id="lx-pb-pane-inspector"></div>
            </div>
        </aside>

        <!-- Resizable Splitter -->
        <div class="lx-pb-splitter" id="lx-pb-splitter" role="separator" aria-orientation="vertical" aria-label="<?php echo esc_attr__('Kéo để đổi độ rộng bảng điều khiển', 'lx-landing'); ?>" tabindex="0"></div>

        <!-- Right Live Visual Preview Canvas -->
        <section class="lx-pb-canvas-stage" aria-label="<?php echo esc_attr__('Khung xem trước trực tiếp', 'lx-landing'); ?>">
            <div class="lx-pb-canvas-meta">
                <span id="lx-pb-viewport-label">Desktop · 100%</span>
                <span id="lx-pb-sync-indicator" class="lx-pb-sync-pill">
                    <span class="lx-pb-sync-dot"></span>
                    <span id="lx-pb-sync-text"><?php echo esc_html__('Sẵn sàng', 'lx-landing'); ?></span>
                </span>
            </div>
            <div class="lx-pb-canvas-scroll">
                <div class="lx-pb-iframe-shell" id="lx-pb-iframe-shell" data-device="desktop">
                    <div class="lx-pb-iframe-loader" id="lx-pb-iframe-loader">
                        <span class="lx-pb-spinner"></span>
                        <span><?php echo esc_html__('Đang tải khung xem trước thực tế...', 'lx-landing'); ?></span>
                    </div>
                    <iframe
                        id="lx-pb-preview-iframe"
                        class="lx-pb-preview-iframe"
                        src="<?php echo esc_url($preview_url); ?>"
                        title="<?php echo esc_attr__('Xem trước trang LX Builder', 'lx-landing'); ?>"
                    ></iframe>
                </div>
            </div>
        </section>
    </div>

    <!-- Hidden JSON Import Input -->
    <input type="file" id="lx-pb-import-file" accept=".json,application/json" hidden />

    <!-- Icon Picker Modal -->
    <div class="lx-pb-modal" id="lx-pb-icon-modal" hidden>
        <div class="lx-pb-modal-backdrop" data-close-icon-modal></div>
        <div class="lx-pb-modal-card" role="dialog" aria-modal="true" aria-labelledby="lx-pb-icon-title">
            <div class="lx-pb-modal-head">
                <h3 id="lx-pb-icon-title"><?php echo esc_html__('Chọn biểu tượng', 'lx-landing'); ?></h3>
                <button type="button" class="lx-pb-modal-close" data-close-icon-modal aria-label="Đóng">×</button>
            </div>
            <div class="lx-pb-modal-search">
                <input type="search" id="lx-pb-icon-search" placeholder="<?php echo esc_attr__('Tìm biểu tượng...', 'lx-landing'); ?>" />
            </div>
            <div class="lx-pb-icon-grid" id="lx-pb-icon-grid"></div>
        </div>
    </div>

    <!-- Toast Notification Container -->
    <div class="lx-pb-toast-wrap" id="lx-pb-toast-wrap" aria-live="polite" aria-atomic="true"></div>
</div>
