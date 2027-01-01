<?php
/**
 * LX Kit Pro — LX Page Builder Module Loader
 *
 * Trình dựng trang WordPress độc lập theo khối Block code sẵn (không cần ACF Pro,
 * không phụ thuộc theme bên thứ ba).
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('LX_PB_VERSION')) {
    define('LX_PB_VERSION', '1.0.0');
}

if (!defined('LX_PB_DIR')) {
    define('LX_PB_DIR', __DIR__ . '/page-builder/');
}

require_once LX_PB_DIR . 'class-lx-pb-registry.php';
require_once LX_PB_DIR . 'class-lx-pb-storage.php';
require_once LX_PB_DIR . 'class-lx-pb-blocks.php';
require_once LX_PB_DIR . 'class-lx-pb-renderer.php';
require_once LX_PB_DIR . 'class-lx-pb-header-footer.php';
require_once LX_PB_DIR . 'class-lx-pb-admin.php';

LX_PB_Registry::init();
LX_PB_Blocks::init();
LX_PB_Renderer::init();
LX_PB_Header_Footer::init();
LX_PB_Admin::init();
