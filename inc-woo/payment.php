<?php
/**
 * LX Kit Pro — Shared Payment Management Module Loader
 *
 * Initializes the centralized Payment Status Manager, Gateway Adapter Registry,
 * Transaction Store, WooCommerce Order Bridge, Payment Service, Mock Adapter,
 * REST webhook/return routes, and Admin UI.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

$lx_payment_dir = __DIR__ . '/payment/';

require_once $lx_payment_dir . 'class-lx-payment-status-manager.php';
require_once $lx_payment_dir . 'class-lx-payment-order-statuses.php';
require_once $lx_payment_dir . 'interface-lx-payment-gateway-adapter.php';
require_once $lx_payment_dir . 'class-lx-payment-transaction-store.php';
require_once $lx_payment_dir . 'class-lx-payment-order-bridge.php';
require_once $lx_payment_dir . 'class-lx-payment-service.php';
require_once $lx_payment_dir . 'class-lx-payment-adapter-mock.php';
require_once $lx_payment_dir . 'class-lx-payment-rest.php';
require_once $lx_payment_dir . 'class-lx-payment-admin.php';

LX_Payment_Order_Statuses::init();
LX_Payment_REST::init();
LX_Payment_Admin::init();
