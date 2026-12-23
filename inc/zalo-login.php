<?php
/**
 * LX Kit Pro — Zalo Social Login (OAuth 2.0 v4 + PKCE)
 *
 * Module đăng nhập & liên kết tài khoản WordPress / WooCommerce bằng Zalo.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

$zalo_dir = __DIR__ . '/zalo-login/';

require_once $zalo_dir . 'class-lx-zalo-logger.php';
require_once $zalo_dir . 'class-lx-zalo-api.php';
require_once $zalo_dir . 'class-lx-zalo-user-mapper.php';
require_once $zalo_dir . 'class-lx-zalo-oauth.php';
require_once $zalo_dir . 'class-lx-zalo-admin.php';
require_once $zalo_dir . 'class-lx-zalo-ui.php';

LX_Zalo_User_Mapper::register_privacy_hooks();
LX_Zalo_OAuth_Controller::init();
LX_Zalo_Admin::init();
LX_Zalo_UI::init();
