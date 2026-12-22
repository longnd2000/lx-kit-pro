<?php
/**
 * LX Woo My Account Wallet Module
 *
 * Implements deposit, payment, refund, admin adjustments, transaction logging,
 * custom VietQR code generation, and custom WooCommerce Payment Gateway.
 *
 * @package Child_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

// Define Constants
define( 'LX_WALLET_VERSION', '1.0.0' );

/**
 * Helper to check if the wallet module is enabled.
 */
function lx_is_wallet_enabled() {
    $is_enabled = get_option('options_lx_woo_enable_wallet');
    if ( $is_enabled === null || $is_enabled === false || $is_enabled === '' ) {
        $is_enabled = (get_option( 'lx_wallet_enabled', 'no' ) === 'yes');
    }
    return (bool) $is_enabled;
}

// ==========================================
// 1. DATABASE CLASS (LX_Wallet_DB)
// ==========================================
class LX_Wallet_DB {

    public static function create_tables() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'lx_wallet_transactions';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) NOT NULL,
            type varchar(50) NOT NULL, /* deposit, payment, refund, admin_adjustment */
            amount decimal(19,4) NOT NULL,
            status varchar(50) NOT NULL, /* pending, approved, rejected, completed */
            note text,
            reference_id bigint(20) DEFAULT NULL, /* Order ID if payment/refund */
            created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
            PRIMARY KEY  (id),
            KEY user_id (user_id)
        ) $charset_collate;";

        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
        dbDelta( $sql );
    }
}

// ==========================================
// 2. CORE CLASS (LX_Wallet_Core)
// ==========================================
class LX_Wallet_Core {

    /**
     * Get user wallet balance
     */
    public static function get_balance( $user_id ) {
        $balance = get_user_meta( $user_id, '_lx_wallet_balance', true );
        return empty( $balance ) ? 0 : floatval( $balance );
    }

    /**
     * Update user wallet balance directly
     */
    public static function update_balance( $user_id, $new_balance ) {
        update_user_meta( $user_id, '_lx_wallet_balance', $new_balance );
    }

    /**
     * Add a transaction log
     */
    public static function add_transaction( $data ) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'lx_wallet_transactions';

        $defaults = array(
            'user_id'      => get_current_user_id(),
            'type'         => '',
            'amount'       => 0,
            'status'       => 'completed',
            'note'         => '',
            'reference_id' => null,
            'created_at'   => current_time( 'mysql' ),
        );

        $data = wp_parse_args( $data, $defaults );

        $wpdb->insert(
            $table_name,
            $data,
            array( '%d', '%s', '%f', '%s', '%s', '%d', '%s' )
        );

        return $wpdb->insert_id;
    }

    /**
     * Format VietQR deposit transfer code: NAPVI {user_id} {tx_id}
     */
    public static function format_deposit_code( $user_id, $tx_id ) {
        return 'NAPVI ' . intval( $user_id ) . ' ' . intval( $tx_id );
    }

    /**
     * Format a WooCommerce price into clean UTF-8 plain text (no HTML tags or leftover entities).
     */
    public static function format_plain_price( $val ) {
        $text = wp_strip_all_tags( wc_price( $val ) );
        for ( $i = 0; $i < 2; $i++ ) {
            $decoded = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            if ( $decoded === $text ) {
                break;
            }
            $text = $decoded;
        }
        return trim( str_replace( array( "\xc2\xa0", '&nbsp;' ), ' ', $text ) );
    }

    /**
     * Decode a stored transaction note into clean UTF-8 plain text while preserving line breaks.
     */
    public static function decode_plain_note( $raw ) {
        $text = (string) $raw;
        $text = preg_replace( '/<br\s*\/?>/i', "\n", $text );
        $text = wp_strip_all_tags( $text );
        for ( $i = 0; $i < 2; $i++ ) {
            $decoded = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            if ( $decoded === $text ) {
                break;
            }
            $text = $decoded;
        }
        $text = str_replace( array( "\xc2\xa0", '&nbsp;' ), ' ', $text );
        return trim( $text );
    }

    /**
     * Format a transaction note for WP Admin tables with safe escaping and #order_id links.
     */
    public static function format_admin_note_html( $raw ) {
        $safe = htmlspecialchars( self::decode_plain_note( $raw ), ENT_QUOTES, 'UTF-8' );
        $safe = preg_replace_callback( '/(?<!&)#(\d+)/', function( $matches ) {
            $order_id = $matches[1];
            $url = admin_url( 'post.php?post=' . absint( $order_id ) . '&action=edit' );
            return '<a href="' . htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' ) . '" target="_blank" style="font-weight:bold; color:#007cba;" title="Xem chi tiết đơn hàng">#' . $order_id . '</a>';
        }, $safe );
        return nl2br( $safe );
    }

    /**
     * Update transaction note
     */
    public static function update_transaction_note( $transaction_id, $note ) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'lx_wallet_transactions';

        $wpdb->update(
            $table_name,
            array( 'note' => $note ),
            array( 'id' => intval( $transaction_id ) ),
            array( '%s' ),
            array( '%d' )
        );
    }

    /**
     * Update transaction status
     */
    public static function update_transaction_status( $transaction_id, $status ) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'lx_wallet_transactions';

        $wpdb->update(
            $table_name,
            array( 'status' => $status ),
            array( 'id' => $transaction_id ),
            array( '%s' ),
            array( '%d' )
        );
    }

    /**
     * Get transaction by ID
     */
    public static function get_transaction( $transaction_id ) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'lx_wallet_transactions';
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_name WHERE id = %d", $transaction_id ) );
    }

    /**
     * Deposit/Add Funds (Complete)
     */
    public static function add_funds( $user_id, $amount, $note = '', $reference_id = null ) {
        $current_balance = self::get_balance( $user_id );
        $new_balance = $current_balance + floatval( $amount );
        self::update_balance( $user_id, $new_balance );

        self::add_transaction( array(
            'user_id'      => $user_id,
            'type'         => 'deposit',
            'amount'       => floatval( $amount ),
            'status'       => 'completed',
            'note'         => $note,
            'reference_id' => $reference_id
        ) );
    }

    /**
     * Deduct Funds (Payment)
     */
    public static function deduct_funds( $user_id, $amount, $note = '', $reference_id = null ) {
        $current_balance = self::get_balance( $user_id );
        if ( $current_balance < floatval( $amount ) ) {
            return false; // Insufficient funds
        }

        $new_balance = $current_balance - floatval( $amount );
        self::update_balance( $user_id, $new_balance );

        self::add_transaction( array(
            'user_id'      => $user_id,
            'type'         => 'payment',
            'amount'       => -floatval( $amount ), // Store as negative for UI clarity, or just keep type=payment
            'status'       => 'completed',
            'note'         => $note,
            'reference_id' => $reference_id
        ) );

        return true;
    }

    /**
     * Admin Manual Adjustment
     */
    public static function adjust_funds_admin( $user_id, $amount, $action_type, $note = '' ) {
        $current_balance = self::get_balance( $user_id );
        $amount = floatval( $amount );
        if ( $amount <= 0 ) {
            return false;
        }

        if ( $action_type === 'add' ) {
            $new_balance = $current_balance + $amount;
            self::update_balance( $user_id, $new_balance );
            self::add_transaction( array(
                'user_id'      => $user_id,
                'type'         => 'admin_adjustment',
                'amount'       => $amount,
                'status'       => 'completed',
                'note'         => $note ? $note : 'Điều chỉnh admin: Cộng tiền',
            ) );
            return true;
        } elseif ( $action_type === 'deduct' ) {
            if ( $current_balance < $amount ) {
                return false;
            }
            $new_balance = $current_balance - $amount;
            self::update_balance( $user_id, $new_balance );
            self::add_transaction( array(
                'user_id'      => $user_id,
                'type'         => 'admin_adjustment',
                'amount'       => -$amount,
                'status'       => 'completed',
                'note'         => $note ? $note : 'Điều chỉnh admin: Trừ tiền',
            ) );
            return true;
        }
        return false;
    }

    /**
     * Get user total spent (Wallet payments)
     */
    public static function get_user_total_spent( $user_id ) {
        if ( ! class_exists( 'WC_Customer' ) ) {
            return 0;
        }
        $customer = new WC_Customer( $user_id );
        if ( ! $customer ) {
            return 0;
        }
        return floatval( $customer->get_total_spent() );
    }

    /**
     * Get user shopping rank based on total spent
     */
    public static function get_user_shopping_rank( $user_id ) {
        $total_spent = self::get_user_total_spent( $user_id );
        if ( $total_spent >= 10000000 ) {
            return array( 'id' => 'diamond', 'name' => 'Kim Cương', 'class' => 'lx-rank-diamond' );
        } elseif ( $total_spent >= 5000000 ) {
            return array( 'id' => 'gold', 'name' => 'Vàng', 'class' => 'lx-rank-gold' );
        } elseif ( $total_spent >= 1000000 ) {
            return array( 'id' => 'silver', 'name' => 'Bạc', 'class' => 'lx-rank-silver' );
        } else {
            return array( 'id' => 'bronze', 'name' => 'Đồng', 'class' => 'lx-rank-bronze' );
        }
    }

}

// ==========================================
// 3. GATEWAY CLASS (LX_Wallet_Gateway)
// ==========================================
class LX_Wallet_Gateway {

    public static function init() {
        $is_enabled = get_option('options_lx_woo_enable_wallet');
        if ( $is_enabled === null || $is_enabled === false || $is_enabled === '' ) {
            $is_enabled = (get_option( 'lx_wallet_enabled', 'no' ) === 'yes');
        }
        if ( ! $is_enabled ) {
            return; // Disable gateway if toggled off
        }

        add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'add_gateway' ) );
        add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'process_refund' ), 10, 2 );
        add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'process_refund' ), 10, 2 );
    }

    public static function add_gateway( $gateways ) {
        $gateways[] = 'WC_Gateway_LX_Wallet';
        return $gateways;
    }

    public static function process_refund( $order_id, $order = null ) {
        if ( ! $order instanceof WC_Order ) {
            $order = wc_get_order( $order_id );
        }
        if ( ! $order ) {
            return;
        }

        if ( $order->get_payment_method() !== 'lx_wallet' ) {
            return; // Chỉ xử lý đơn dùng ví
        }

        // Bỏ qua đơn nạp/rút ví nội bộ
        if ( $order->get_meta( '_is_wallet_deposit' ) === 'yes' || $order->get_meta( '_is_wallet_withdrawal' ) === 'yes' ) {
            return;
        }

        // Kiểm tra xem đã hoàn tiền chưa để tránh duplicate (HPOS + postmeta compatibility)
        if ( $order->get_meta( '_lx_wallet_refunded' ) === 'yes' || get_post_meta( $order_id, '_lx_wallet_refunded', true ) ) {
            return;
        }

        $user_id = $order->get_user_id();
        $total = $order->get_total();

        if ( $user_id && $total > 0 ) {
            // Add funds back
            $current_balance = LX_Wallet_Core::get_balance( $user_id );
            $new_balance = $current_balance + floatval( $total );
            LX_Wallet_Core::update_balance( $user_id, $new_balance );

            LX_Wallet_Core::add_transaction( array(
                'user_id'      => $user_id,
                'type'         => 'refund',
                'amount'       => floatval( $total ),
                'status'       => 'completed',
                'note'         => 'Hoàn tiền đơn hàng #' . $order_id,
                'reference_id' => $order_id
            ) );

            $order->update_meta_data( '_lx_wallet_refunded', 'yes' );
            $order->save();
            update_post_meta( $order_id, '_lx_wallet_refunded', 'yes' );
            $order->add_order_note( 'Đã tự động hoàn ' . LX_Wallet_Core::format_plain_price( $total ) . ' vào Ví Điện Tử do đơn hàng bị hủy/hoàn.' );
        }
    }
}

if ( class_exists( 'WC_Payment_Gateway' ) ) {
    class WC_Gateway_LX_Wallet extends WC_Payment_Gateway {

        public function __construct() {
            $this->id                 = 'lx_wallet';
            $this->icon               = '';
            $this->has_fields         = false;
            $this->method_title       = 'Thanh toán qua Ví';
            $this->method_description = 'Cho phép khách hàng thanh toán bằng số dư Ví Điện Tử.';

            $this->init_form_fields();
            $this->init_settings();

            $this->title        = $this->get_option( 'title' );
            $this->description  = $this->get_option( 'description' );

            add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
        }

        public function init_form_fields() {
            $this->form_fields = array(
                'enabled' => array(
                    'title'   => 'Bật/Tắt',
                    'type'    => 'checkbox',
                    'label'   => 'Bật tính năng Thanh toán qua Ví',
                    'default' => 'yes'
                ),
                'title' => array(
                    'title'       => 'Tiêu đề',
                    'type'        => 'text',
                    'description' => 'Tên phương thức thanh toán hiển thị cho khách hàng.',
                    'default'     => 'Thanh toán qua Ví Điện Tử',
                    'desc_tip'    => true,
                ),
                'description' => array(
                    'title'       => 'Mô tả',
                    'type'        => 'textarea',
                    'description' => 'Mô tả phương thức thanh toán.',
                    'default'     => 'Sử dụng số dư trong ví để thanh toán đơn hàng này.',
                )
            );
        }

        public function is_available() {
            // Only available for logged in users
            if ( ! is_user_logged_in() ) {
                return false;
            }
            return parent::is_available();
        }

        public function process_payment( $order_id ) {
            $order = wc_get_order( $order_id );
            $user_id = $order->get_user_id();
            
            if ( ! $user_id ) {
                wc_add_notice( 'Bạn cần đăng nhập để sử dụng tính năng này.', 'error' );
                return;
            }

            $total = $order->get_total();
            $balance = LX_Wallet_Core::get_balance( $user_id );

            if ( $balance < $total ) {
                wc_add_notice( 'Số dư ví không đủ (' . wc_price($balance) . '). Vui lòng nạp thêm tiền hoặc chọn phương thức thanh toán khác.', 'error' );
                return;
            }

            // Deduct funds
            $deducted = LX_Wallet_Core::deduct_funds( $user_id, $total, 'Thanh toán đơn hàng #' . $order_id, $order_id );
            
            if ( $deducted ) {
                $order->payment_complete();
                $order->add_order_note( 'Thanh toán thành công qua Ví Điện Tử. Số tiền trừ: ' . LX_Wallet_Core::format_plain_price( $total ) );
                
                WC()->cart->empty_cart();

                return array(
                    'result'   => 'success',
                    'redirect' => $this->get_return_url( $order )
                );
            } else {
                wc_add_notice( 'Đã xảy ra lỗi khi trừ tiền.', 'error' );
                return;
            }
        }
    }
}

// ==========================================
// 4. FRONTEND CLASS (LX_Wallet_Frontend)
// ==========================================
class LX_Wallet_Frontend {

    public static $syncing_order_ids = array();

    public static function init() {
        $is_enabled = get_option('options_lx_woo_enable_wallet');
        if ( $is_enabled === null || $is_enabled === false || $is_enabled === '' ) {
            $is_enabled = (get_option( 'lx_wallet_enabled', 'no' ) === 'yes');
        }
        if ( ! $is_enabled ) {
            return; // Hide from frontend if disabled
        }

        // Add My Account endpoint
        add_action( 'init', array( __CLASS__, 'add_endpoints' ) );
        add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'add_query_vars' ) );
        add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'add_menu_items' ) );
        add_action( 'woocommerce_account_lx-wallet_endpoint', array( __CLASS__, 'wallet_endpoint_content' ) );
        
        // Handle deposit form submission
        add_action( 'template_redirect', array( __CLASS__, 'handle_deposit_submission' ) );
        add_action( 'template_redirect', array( __CLASS__, 'handle_withdrawal_submission' ) );

        // AJAX handlers for frontend transaction history pagination
        add_action( 'wp_ajax_lx_load_more_transactions', array( __CLASS__, 'ajax_load_more_transactions' ) );
        add_action( 'wp_ajax_lx_check_pending_status', array( __CLASS__, 'ajax_check_pending_status' ) );

        // Process wallet deposit orders upon completion
        add_action( 'woocommerce_payment_complete', array( __CLASS__, 'process_wallet_deposit_order' ) );
        add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'process_wallet_deposit_order' ) );

        // Two-way sync when admin updates wallet deposit/withdrawal order status from WooCommerce Orders
        add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'sync_wallet_tx_from_order_status' ), 20, 4 );

        // Hide cancel button for wallet orders
        add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'remove_cancel_button' ), 10, 2 );

        // Hide wallet orders from customer account frontend orders list
        add_filter( 'woocommerce_my_account_my_orders_query', array( __CLASS__, 'filter_my_account_orders' ) );
    }

    public static function filter_my_account_orders( $args ) {
        global $wpdb;

        $exclude_ids = array();
        if (
            class_exists( 'Automattic\\WooCommerce\\Utilities\\OrderUtil' )
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
        ) {
            $meta_table = $wpdb->prefix . 'wc_orders_meta';
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $meta_table ) ) === $meta_table ) {
                $exclude_ids = $wpdb->get_col(
                    "SELECT DISTINCT order_id FROM {$meta_table} WHERE meta_key IN ('_is_wallet_deposit', '_is_wallet_withdrawal')"
                );
            }
        } else {
            $exclude_ids = $wpdb->get_col(
                "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('_is_wallet_deposit', '_is_wallet_withdrawal')"
            );
        }

        if ( ! empty( $exclude_ids ) ) {
            $existing = isset( $args['exclude'] ) && is_array( $args['exclude'] ) ? $args['exclude'] : array();
            $args['exclude'] = array_values( array_unique( array_merge( $existing, array_map( 'absint', $exclude_ids ) ) ) );
        }

        return $args;
    }

    public static function process_wallet_deposit_order( $order_id ) {
        $order = wc_get_order( $order_id );
        if ( ! $order ) return;

        // Check if it's a wallet deposit
        if ( $order->get_meta( '_is_wallet_deposit' ) !== 'yes' ) return;

        // Prevent double processing
        if ( $order->get_meta( '_wallet_deposit_processed' ) === 'yes' ) return;

        $user_id = $order->get_user_id();
        $total = $order->get_total();

        // Update pending transaction status
        global $wpdb;
        $table_name = $wpdb->prefix . 'lx_wallet_transactions';
        $pending_tx = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM $table_name WHERE user_id = %d AND type = 'deposit' AND status = 'pending' AND reference_id = %d LIMIT 1",
            $user_id, $order_id
        ) );

        if ( $pending_tx ) {
            LX_Wallet_Core::update_transaction_status( $pending_tx->id, 'completed' );
        }

        $current_balance = LX_Wallet_Core::get_balance( $user_id );
        LX_Wallet_Core::update_balance( $user_id, $current_balance + $total );
        
        if ( ! $pending_tx ) {
            // Failsafe: if no pending tx, create a completed one
            LX_Wallet_Core::add_transaction( array(
                'user_id' => $user_id,
                'type'    => 'deposit',
                'amount'  => $total,
                'status'  => 'completed',
                'note'    => 'Nạp tiền qua Đơn hàng #' . $order_id,
                'reference_id' => $order_id
            ) );
        }

        $order->update_meta_data( '_wallet_deposit_processed', 'yes' );
        $order->save();
        $order->add_order_note( 'Đã tự động cộng ' . LX_Wallet_Core::format_plain_price( $total ) . ' vào Ví Điện Tử của khách.' );
    }

    /**
     * Sync a withdrawal wallet transaction row with a WooCommerce order status (completed / rejected / pending).
     */
    public static function apply_withdrawal_order_status( $tx, $order_status, $order = null ) {
        if ( ! $tx || $tx->type !== 'withdrawal' ) {
            return $tx;
        }

        if ( $order_status === 'completed' ) {
            $target_status = 'completed';
        } elseif ( in_array( $order_status, array( 'cancelled', 'failed', 'refunded' ), true ) ) {
            $target_status = 'rejected';
        } elseif ( in_array( $order_status, array( 'on-hold', 'pending', 'processing' ), true ) ) {
            $target_status = 'pending';
        } else {
            return $tx;
        }

        if ( $tx->status === $target_status ) {
            return $tx;
        }

        $old_status      = $tx->status;
        $user_id         = intval( $tx->user_id );
        $amount          = floatval( $tx->amount ); // Negative value stored for withdrawal
        $current_balance = LX_Wallet_Core::get_balance( $user_id );

        if ( $old_status !== 'rejected' && $target_status === 'rejected' ) {
            // Refund withheld amount when withdrawal order is cancelled/rejected
            LX_Wallet_Core::update_balance( $user_id, $current_balance - $amount );
            if ( $order instanceof WC_Order ) {
                $order->add_order_note( 'Đã hoàn lại ' . LX_Wallet_Core::format_plain_price( abs( $amount ) ) . ' vào Ví Điện Tử do yêu cầu rút tiền bị hủy/từ chối.' );
            }
        } elseif ( $old_status === 'rejected' && $target_status !== 'rejected' ) {
            // Re-deduct if re-opened from rejected back to pending/completed
            LX_Wallet_Core::update_balance( $user_id, $current_balance + $amount );
        }

        LX_Wallet_Core::update_transaction_status( $tx->id, $target_status );
        $tx->status = $target_status;

        if ( $target_status === 'completed' && $order instanceof WC_Order ) {
            $order->add_order_note( 'Đã xác nhận hoàn thành giao dịch rút ví #' . intval( $tx->id ) . ' trên giao diện tài khoản.' );
        }

        return $tx;
    }

    /**
     * Sync wallet transactions whenever a WooCommerce deposit/withdrawal order status changes.
     */
    public static function sync_wallet_tx_from_order_status( $order_id, $from_status, $to_status, $order = null ) {
        $order_id = intval( $order_id );
        if ( ! $order_id || ! empty( self::$syncing_order_ids[ $order_id ] ) ) {
            return;
        }

        if ( ! $order instanceof WC_Order ) {
            $order = wc_get_order( $order_id );
        }
        if ( ! $order ) {
            return;
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'lx_wallet_transactions';

        if ( $order->get_meta( '_is_wallet_withdrawal' ) === 'yes' ) {
            $tx = $wpdb->get_row( $wpdb->prepare(
                "SELECT * FROM $table_name WHERE reference_id = %d AND type = 'withdrawal' LIMIT 1",
                $order_id
            ) );
            if ( $tx ) {
                self::apply_withdrawal_order_status( $tx, $to_status, $order );
            }
            return;
        }

        if ( $order->get_meta( '_is_wallet_deposit' ) === 'yes' && in_array( $to_status, array( 'cancelled', 'failed' ), true ) ) {
            $pending_tx = $wpdb->get_row( $wpdb->prepare(
                "SELECT * FROM $table_name WHERE reference_id = %d AND type = 'deposit' AND status = 'pending' LIMIT 1",
                $order_id
            ) );
            if ( $pending_tx ) {
                LX_Wallet_Core::update_transaction_status( $pending_tx->id, 'rejected' );
            }
        }
    }

    /**
     * Lazy reconcile for existing pending transactions whose WooCommerce order was already completed/cancelled.
     */
    public static function reconcile_tx_with_order( $tx ) {
        if ( ! $tx || $tx->status !== 'pending' || empty( $tx->reference_id ) ) {
            return $tx;
        }
        $order = wc_get_order( intval( $tx->reference_id ) );
        if ( ! $order ) {
            return $tx;
        }
        $wc_status = $order->get_status();
        if ( $tx->type === 'withdrawal' && $order->get_meta( '_is_wallet_withdrawal' ) === 'yes' ) {
            return self::apply_withdrawal_order_status( $tx, $wc_status, $order );
        }
        if ( $tx->type === 'deposit' && $order->get_meta( '_is_wallet_deposit' ) === 'yes' ) {
            if ( $wc_status === 'completed' ) {
                self::process_wallet_deposit_order( $order->get_id() );
                $tx->status = 'completed';
            } elseif ( in_array( $wc_status, array( 'cancelled', 'failed' ), true ) ) {
                LX_Wallet_Core::update_transaction_status( $tx->id, 'rejected' );
                $tx->status = 'rejected';
            }
        }
        return $tx;
    }

    public static function remove_cancel_button( $actions, $order ) {
        if ( $order->get_payment_method() === 'lx_wallet' ) {
            unset( $actions['cancel'] );
        }
        return $actions;
    }

    public static function add_endpoints() {
        add_rewrite_endpoint( 'lx-wallet', EP_ROOT | EP_PAGES );
    }

    public static function add_query_vars( $vars ) {
        $vars['lx-wallet'] = 'lx-wallet';
        return $vars;
    }

    public static function add_menu_items( $items ) {
        $new_items = array();
        foreach ( $items as $key => $value ) {
            $new_items[$key] = $value;
            if ( 'orders' === $key ) {
                $new_items['lx-wallet'] = __( 'Ví của tôi', 'lx-landing' );
            }
        }
        return $new_items;
    }

    public static function wallet_endpoint_content() {
        $user_id = get_current_user_id();
        $balance = LX_Wallet_Core::get_balance( $user_id );
        
        ?>
        <?php self::render_deposit_form( $balance ); ?>
        <?php

        // Transaction History
        ?>
        <div class="lx-wallet-premium-card">
            <?php self::render_transaction_history( $user_id ); ?>
        </div>
        <?php
    }

    private static function render_deposit_form( $balance = 0 ) {
        $user_id = get_current_user_id();

        global $wpdb;
        $table_name = $wpdb->prefix . 'lx_wallet_transactions';
        $pending_transactions = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM $table_name WHERE user_id = %d AND type = 'deposit' AND status = 'pending'",
            $user_id
        ) );

        $available_gateways = WC()->payment_gateways->get_available_payment_gateways();
        // Keep only Sepay gateways
        foreach ( $available_gateways as $id => $gw ) {
            if ( strpos( $id, 'sepay' ) === false ) {
                unset( $available_gateways[ $id ] );
            }
        }

        // VietQR từ Thông tin Doanh nghiệp (Theme Settings > Thông tin Doanh nghiệp > Mục 4)
        $company_info  = function_exists( 'lx_get_company_info' ) ? lx_get_company_info() : array();
        $vietqr_base   = function_exists( 'lx_generate_vietqr_url' ) ? lx_generate_vietqr_url( 0, '', 'compact2' ) : '';
        $has_vietqr    = ( $vietqr_base !== '' );

        $active_qr_tx_id = isset( $_GET['lx_qr_tx'] ) ? intval( $_GET['lx_qr_tx'] ) : 0;
        $active_qr_tx    = null;
        if ( $active_qr_tx_id > 0 ) {
            $candidate_tx = LX_Wallet_Core::get_transaction( $active_qr_tx_id );
            if ( $candidate_tx && intval( $candidate_tx->user_id ) === intval( $user_id ) && $candidate_tx->type === 'deposit' && $candidate_tx->status === 'pending' ) {
                $active_qr_tx = $candidate_tx;
            }
        }

        if ( $active_qr_tx ) {
            $active_qr_amount = intval( round( floatval( $active_qr_tx->amount ) ) );
            $transfer_note    = LX_Wallet_Core::format_deposit_code( $user_id, $active_qr_tx->id );
        } else {
            $active_qr_amount = 0;
            $next_tx_id       = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s",
                DB_NAME,
                $table_name
            ) );
            if ( $next_tx_id <= 0 ) {
                $next_tx_id = (int) $wpdb->get_var( "SELECT MAX(id) FROM $table_name" ) + 1;
            }
            $transfer_note = LX_Wallet_Core::format_deposit_code( $user_id, max( 1, $next_tx_id ) );
        }
        $vietqr_init = $has_vietqr ? lx_generate_vietqr_url( $active_qr_amount, $transfer_note, 'compact2' ) : '';

        $deposit_methods = array();
        if ( $has_vietqr ) {
            $deposit_methods['vietqr_bank'] = array(
                'id'    => 'vietqr_bank',
                'title' => __( 'Chuyển khoản ngân hàng (Quét mã VietQR)', 'lx-landing' ),
            );
        }
        foreach ( $available_gateways as $gateway ) {
            $deposit_methods[ $gateway->id ] = array(
                'id'    => $gateway->id,
                'title' => $gateway->get_title(),
            );
        }

        $used_gateways = array();
        ?>

        <div class="lx-wallet-balance-wrap">
            <div class="lx-wallet-balance-header">
                <div>
                    <div class="title">
                        <?php _e( 'Số dư hiện tại', 'lx-landing' ); ?>
                    </div>
                    <div class="amount"><?php echo wc_price( $balance ); ?></div>
                </div>
                <div class="icon">
                    <i class="fas fa-wallet lx-wallet-header-icon"></i>
                </div>
            </div>
        </div>

        <div class="lx-wallet-premium-card">
            <div class="lx-wallet-action-tabs">
                <button class="lx-action-tab active" data-target="lx-deposit-section"><?php _e( 'Nạp tiền', 'lx-landing' ); ?></button>
                <button class="lx-action-tab" data-target="lx-withdraw-section"><?php _e( 'Rút tiền', 'lx-landing' ); ?></button>
            </div>
            <div id="lx-deposit-section" class="lx-wallet-action-section">
                <h3 class="section-title"><?php _e( 'Nạp tiền vào ví', 'lx-landing' ); ?></h3>
                <p class="section-desc"><?php _e( 'Vui lòng chọn số tiền và phương thức thanh toán để tạo lệnh nạp tiền.', 'lx-landing' ); ?></p>

                <?php if ( ! empty( $used_gateways ) ) : ?>
                    <div class="lx-wallet-pending-orders">
                        <div class="title">
                            <i class="fas fa-exclamation-triangle lx-wallet-btn-icon lx-pending-warn-icon" style="color: #d97706; margin-right: 8px;"></i>
                            <span><?php _e( 'Bạn đang có các đơn hàng chờ thanh toán:', 'lx-landing' ); ?></span>
                        </div>
                        <ul>
                            <?php foreach ( $used_gateways as $gw_id => $data ) : ?>
                                <li>Đơn hàng #<?php echo $data['order_id']; ?> (<?php echo esc_html(isset($available_gateways[$gw_id]) ? $available_gateways[$gw_id]->get_title() : $gw_id); ?>) - <a href="<?php echo esc_url($data['url']); ?>">Thanh toán ngay</a></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="post" action="">
                    <?php wp_nonce_field( 'lx_wallet_deposit', 'lx_wallet_nonce' ); ?>
                    
                    <div class="lx-wallet-form-group">
                        <label for="lx_deposit_amount"><?php _e( 'Chọn số tiền cần nạp', 'lx-landing' ); ?> <span class="lx-required-star">*</span></label>
                        <select name="lx_deposit_amount" id="lx_deposit_amount" required>
                            <option value=""><?php _e( '-- Chọn mệnh giá --', 'lx-landing' ); ?></option>
                            <?php
                            $deposit_presets = array( 10000, 20000, 50000, 100000, 200000, 500000, 1000000, 2000000, 5000000 );
                            foreach ( $deposit_presets as $preset ) :
                                ?>
                                <option value="<?php echo $preset; ?>" <?php selected( $active_qr_amount, $preset ); ?>><?php echo htmlspecialchars( LX_Wallet_Core::format_plain_price( $preset ), ENT_QUOTES, 'UTF-8' ); ?></option>
                                <?php
                            endforeach;
                            ?>
                        </select>
                    </div>

                    <div class="lx-wallet-form-group">
                        <label><?php _e( 'Chọn phương thức thanh toán', 'lx-landing' ); ?> <span class="lx-required-star">*</span></label>
                        <div class="lx-wallet-payment-methods">
                            <?php
                            if ( empty( $deposit_methods ) ) {
                                echo '<p class="lx-deposit-error-msg">' . __( 'Chưa cấu hình phương thức thanh toán nạp ví.', 'lx-landing' ) . '</p>';
                            } else {
                                $first = true;
                                foreach ( $deposit_methods as $method ) {
                                    $method_id = $method['id'];
                                    $is_used   = isset( $used_gateways[ $method_id ] );
                                    ?>
                                    <label class="lx-wallet-method-card <?php echo $is_used ? 'is-disabled' : ''; ?>">
                                        <input type="radio" name="lx_payment_method" value="<?php echo htmlspecialchars( $method_id, ENT_QUOTES, 'UTF-8' ); ?>" <?php checked( $first && ! $is_used, true ); ?> <?php echo $is_used ? 'disabled' : 'required'; ?>>
                                        <div class="method-content">
                                            <div class="radio-custom"></div>
                                            <span><?php echo htmlspecialchars( $method['title'], ENT_QUOTES, 'UTF-8' ); ?></span>
                                            <?php if ( $is_used ) : ?>
                                                <span class="badge-warning"><?php _e( 'Đã có lệnh nạp', 'lx-landing' ); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </label>
                                    <?php
                                    if ( ! $is_used ) {
                                        $first = false;
                                    }
                                }
                            }
                            ?>
                        </div>

                        <?php if ( $has_vietqr ) :
                            $bank_label  = ! empty( $company_info['bank_name'] ) ? $company_info['bank_name'] : ( ! empty( $company_info['bank_code'] ) ? $company_info['bank_code'] : '' );
                            $bank_acc    = ! empty( $company_info['bank_account'] ) ? $company_info['bank_account'] : '';
                            $bank_owner  = ! empty( $company_info['bank_owner'] ) ? $company_info['bank_owner'] : '';
                            ?>
                            <div id="lx_wallet_vietqr_box" class="lx-wallet-vietqr-box" data-base-qr="<?php echo htmlspecialchars( $vietqr_base, ENT_QUOTES, 'UTF-8' ); ?>" data-transfer-note="<?php echo htmlspecialchars( $transfer_note, ENT_QUOTES, 'UTF-8' ); ?>">
                                <div class="row align-items-center">
                                    <div class="col-md-5 text-center mb-3 mb-md-0">
                                        <div class="lx-wallet-vietqr-img-wrap d-inline-block">
                                            <img id="lx_wallet_vietqr_img" class="lx-wallet-vietqr-img" src="<?php echo htmlspecialchars( $vietqr_init, ENT_QUOTES, 'UTF-8' ); ?>" alt="VietQR">
                                        </div>
                                        <div class="lx-wallet-qr-caption"><?php _e( 'Quét mã QR bằng ứng dụng Ngân hàng / Ví điện tử', 'lx-landing' ); ?></div>
                                    </div>
                                    <div class="col-md-7">
                                        <div class="lx-wallet-vietqr-info">
                                            <div class="lx-wallet-vietqr-row">
                                                <span class="text-muted"><?php _e( 'Ngân hàng:', 'lx-landing' ); ?></span>
                                                <strong><?php echo htmlspecialchars( $bank_label, ENT_QUOTES, 'UTF-8' ); ?></strong>
                                            </div>
                                            <div class="lx-wallet-vietqr-row">
                                                <span class="text-muted"><?php _e( 'Số tài khoản:', 'lx-landing' ); ?></span>
                                                <strong id="lx_wallet_qr_acc"><?php echo htmlspecialchars( $bank_acc, ENT_QUOTES, 'UTF-8' ); ?></strong>
                                                <button type="button" class="lx-wallet-copy-inline" data-copy="<?php echo htmlspecialchars( $bank_acc, ENT_QUOTES, 'UTF-8' ); ?>">
                                                    <i class="fa-regular fa-copy"></i> <?php _e( 'Sao chép', 'lx-landing' ); ?>
                                                </button>
                                            </div>
                                            <?php if ( $bank_owner !== '' ) : ?>
                                                <div class="lx-wallet-vietqr-row">
                                                    <span class="text-muted"><?php _e( 'Chủ tài khoản:', 'lx-landing' ); ?></span>
                                                    <strong><?php echo htmlspecialchars( $bank_owner, ENT_QUOTES, 'UTF-8' ); ?></strong>
                                                </div>
                                            <?php endif; ?>
                                            <div class="lx-wallet-vietqr-row">
                                                <span class="text-muted"><?php _e( 'Số tiền nạp:', 'lx-landing' ); ?></span>
                                                <strong id="lx_wallet_qr_amount" class="lx-wallet-qr-amount-val"><?php _e( 'Chưa chọn mệnh giá', 'lx-landing' ); ?></strong>
                                            </div>
                                            <div class="lx-wallet-vietqr-row">
                                                <span class="text-muted"><?php _e( 'Nội dung CK:', 'lx-landing' ); ?></span>
                                                <strong id="lx_wallet_qr_note" class="text-danger"><?php echo htmlspecialchars( $transfer_note, ENT_QUOTES, 'UTF-8' ); ?></strong>
                                                <button type="button" class="lx-wallet-copy-inline" data-copy="<?php echo htmlspecialchars( $transfer_note, ENT_QUOTES, 'UTF-8' ); ?>">
                                                    <i class="fa-regular fa-copy"></i> <?php _e( 'Sao chép', 'lx-landing' ); ?>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <button type="submit" class="lx-wallet-submit-btn" name="lx_submit_deposit" id="lx_submit_deposit_btn">
                        <span class="lx-submit-btn-text"><?php echo $has_vietqr ? __( 'Xác nhận tạo lệnh nạp', 'lx-landing' ) : __( 'Thanh toán ngay', 'lx-landing' ); ?></span>
                        <i class="fas fa-arrow-right lx-wallet-btn-icon"></i>
                    </button>
                </form>
            </div>

            <div id="lx-withdraw-section" class="lx-wallet-action-section" style="display:none;">
                <h3 class="section-title"><?php _e( 'Rút tiền về thẻ', 'lx-landing' ); ?></h3>
                <p class="section-desc"><?php printf( __( 'Nhập thông tin thẻ/tài khoản ngân hàng để yêu cầu rút tiền. Số tiền rút là bội số của 1000 và tối thiểu là 100,000 %s.', 'lx-landing' ), get_woocommerce_currency_symbol() ); ?></p>
                <form method="post" action="">
                    <?php wp_nonce_field( 'lx_wallet_withdraw', 'lx_wallet_withdraw_nonce' ); ?>
                    <div class="lx-wallet-form-group">
                        <label><?php _e( 'Số tiền rút', 'lx-landing' ); ?> <span class="lx-required-star">*</span></label>
                        <select name="lx_withdraw_amount" id="lx_withdraw_amount" required class="lx-withdraw-input">
                            <option value="">-- Chọn mệnh giá --</option>
                            <option value="100000">100,000 <?php echo get_woocommerce_currency_symbol(); ?></option>
                            <option value="150000">150,000 <?php echo get_woocommerce_currency_symbol(); ?></option>
                            <option value="200000">200,000 <?php echo get_woocommerce_currency_symbol(); ?></option>
                            <option value="300000">300,000 <?php echo get_woocommerce_currency_symbol(); ?></option>
                            <option value="500000">500,000 <?php echo get_woocommerce_currency_symbol(); ?></option>
                        </select>
                    </div>
                    <div class="lx-wallet-form-group">
                        <label><?php _e( 'Ngân hàng', 'lx-landing' ); ?> <span class="lx-required-star">*</span></label>
                        <select name="lx_withdraw_bank" id="lx_withdraw_bank" required class="lx-withdraw-input">
                            <option value="">Ví dụ: Vietcombank, Techcombank...</option>
                            <?php
                            $vietnamese_banks = array(
                                'Vietcombank' => 'Vietcombank (VCB)',
                                'Techcombank' => 'Techcombank (TCB)',
                                'MBBank' => 'MBBank (MB)',
                                'BIDV' => 'BIDV',
                                'VietinBank' => 'VietinBank (CTG)',
                                'Agribank' => 'Agribank (VBA)',
                                'VPBank' => 'VPBank (VPB)',
                                'Sacombank' => 'Sacombank (STB)',
                                'ACB' => 'ACB',
                                'TPBank' => 'TPBank (TPB)',
                                'VIB' => 'VIB',
                                'HDBank' => 'HDBank (HDB)',
                                'SHB' => 'SHB',
                                'MSB' => 'MSB',
                                'SeABank' => 'SeABank',
                                'LienVietPostBank' => 'LPBank (LPB)',
                                'Eximbank' => 'Eximbank (EIB)',
                                'OCB' => 'OCB',
                                'BAC A BANK' => 'Bac A Bank',
                                'Kienlongbank' => 'Kienlongbank',
                                'Nam A Bank' => 'Nam A Bank',
                                'NCB' => 'NCB',
                                'PG Bank' => 'PG Bank',
                                'PVcomBank' => 'PVcomBank',
                                'Saigonbank' => 'Saigonbank',
                                'VietABank' => 'VietABank',
                                'Vietbank' => 'Vietbank',
                                'DongA Bank' => 'DongA Bank',
                                'ABBANK' => 'ABBANK',
                                'OceanBank' => 'OceanBank',
                                'GPBank' => 'GPBank'
                            );
                            foreach ( $vietnamese_banks as $code => $name ) : ?>
                                <option value="<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="lx-wallet-form-group">
                        <label><?php _e( 'Số thẻ / Số tài khoản', 'lx-landing' ); ?> <span class="lx-required-star">*</span></label>
                        <input type="text" name="lx_withdraw_account_no" required class="lx-withdraw-input" inputmode="numeric" oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                    </div>
                    <div class="lx-wallet-form-group">
                        <label><?php _e( 'Tên chủ thẻ', 'lx-landing' ); ?> <span class="lx-required-star">*</span></label>
                        <input type="text" name="lx_withdraw_account_name" required placeholder="VIET HOA KHONG DAU" class="lx-withdraw-input" style="text-transform: uppercase;" oninput="this.value = this.value.toUpperCase()">
                    </div>
                    <div class="lx-wallet-form-group">
                        <label><?php _e( 'Hình thức rút tiền', 'lx-landing' ); ?> <span class="lx-required-star">*</span></label>
                        <div class="lx-withdraw-speed-options">
                            <label>
                                <input type="radio" name="lx_withdraw_speed" value="fast" required checked> 
                                <div class="lx-speed-content">
                                    <strong>Rút nhanh (Nhận ngay)</strong>
                                    <span class="lx-speed-fee">Phí 10%</span>
                                </div>
                            </label>
                            <label>
                                <input type="radio" name="lx_withdraw_speed" value="slow" required> 
                                <div class="lx-speed-content">
                                    <strong>Rút thường (5-7 ngày)</strong>
                                    <span class="lx-speed-fee">Phí 3%</span>
                                </div>
                            </label>
                        </div>
                    </div>
                    <button type="submit" class="lx-wallet-submit-btn" name="lx_submit_withdraw">
                        <?php _e( 'Yêu cầu rút tiền', 'lx-landing' ); ?>
                    </button>
                </form>
            </div>
        </div>
        
        <script>
        jQuery(document).ready(function($) {
            $('.lx-action-tab').on('click', function(e) {
                e.preventDefault();
                $('.lx-action-tab').removeClass('active');
                $(this).addClass('active');
                var target = $(this).data('target');
                $('.lx-wallet-action-section').hide();
                $('#' + target).show();
            });

            function updateDepositVietQr() {
                var $box = $('#lx_wallet_vietqr_box');
                if (!$box.length) return;
                var selectedMethod = $('input[name="lx_payment_method"]:checked').val() || '';
                var $submitText = $('#lx_submit_deposit_btn .lx-submit-btn-text');

                if (selectedMethod === 'vietqr_bank') {
                    $box.show();
                    if ($submitText.length) {
                        $submitText.text('<?php _e( 'Xác nhận tạo lệnh nạp', 'lx-landing' ); ?>');
                    }
                } else {
                    $box.hide();
                    if ($submitText.length) {
                        $submitText.text('<?php _e( 'Thanh toán ngay', 'lx-landing' ); ?>');
                    }
                    return;
                }

                var baseQr = $box.attr('data-base-qr') || '';
                var transferNote = $box.attr('data-transfer-note') || '';
                var rawAmount = parseInt($('#lx_deposit_amount').val(), 10) || 0;
                var $amtLabel = $('#lx_wallet_qr_amount');
                var $img = $('#lx_wallet_vietqr_img');

                if (rawAmount > 0) {
                    $amtLabel.text(rawAmount.toLocaleString('vi-VN') + ' <?php echo html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ); ?>');
                } else {
                    $amtLabel.text('<?php _e( 'Chưa chọn mệnh giá', 'lx-landing' ); ?>');
                }

                if (baseQr) {
                    try {
                        var qrUrl = new URL(baseQr);
                        if (rawAmount > 0) {
                            qrUrl.searchParams.set('amount', String(rawAmount));
                        } else {
                            qrUrl.searchParams.delete('amount');
                        }
                        if (transferNote) {
                            qrUrl.searchParams.set('addInfo', transferNote);
                        }
                        $img.attr('src', qrUrl.toString());
                    } catch (err) {}
                }
            }

            $('#lx_deposit_amount').on('change', updateDepositVietQr);
            $(document).on('change', 'input[name="lx_payment_method"]', updateDepositVietQr);
            updateDepositVietQr();

            $(document).on('click', '.lx-wallet-copy-inline', function(e) {
                e.preventDefault();
                var $btn = $(this);
                var val = String($btn.attr('data-copy') || '');
                if (!val) return;
                var origHtml = $btn.html();
                function markCopied() {
                    $btn.html('<i class="fa-solid fa-check"></i> <?php _e( 'Đã chép!', 'lx-landing' ); ?>');
                    setTimeout(function() { $btn.html(origHtml); }, 1500);
                }
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(val).then(markCopied).catch(function() {});
                } else {
                    var $tmp = $('<input>').val(val).appendTo('body').select();
                    try {
                        if (document.execCommand('copy')) markCopied();
                    } catch (err) {}
                    $tmp.remove();
                }
            });
        });
        </script>
        <?php
    }

    public static function render_transaction_row( $t ) {
        $t = self::reconcile_tx_with_order( $t );

        $type_label = $t->type ;
        if ( $t->type === 'deposit' ) {
            $type_label = '<span class="lx-tx-deposit">' . __('Nạp tiền', 'lx-landing') . '</span>';
        } elseif ( $t->type === 'payment' ) {
            $type_label = '<span class="lx-tx-payment">' . __('Thanh toán', 'lx-landing') . '</span>';
        } elseif ( $t->type === 'withdrawal' ) {
            $type_label = '<span class="lx-tx-payment" style="color:#f56e28;">' . __('Rút tiền', 'lx-landing') . '</span>';
        } elseif ( $t->type === 'refund' ) {
            $type_label = '<span class="lx-tx-refund">' . __('Hoàn tiền', 'lx-landing') . '</span>';
        } elseif ( $t->type === 'admin_adjustment' ) {
            if ( $t->amount > 0 ) {
                $type_label = '<span class="lx-tx-refund">' . __('Cộng tiền', 'lx-landing') . '</span>';
            } else {
                $type_label = '<span class="lx-tx-payment">' . __('Trừ tiền', 'lx-landing') . '</span>';
            }
        }

        $status_label = $t->status ;
        if ( $t->status === 'pending' ) $status_label = '<mark class="order-status on-hold">' . __('Chờ duyệt', 'lx-landing') . '</mark>';
        if ( $t->status === 'completed' ) $status_label = '<mark class="order-status completed">' . __('Hoàn thành', 'lx-landing') . '</mark>';
        if ( $t->status === 'rejected' ) $status_label = '<mark class="order-status cancelled">' . __('Từ chối', 'lx-landing') . '</mark>';

        $amount_display = $t->amount > 0 ? '<span style="color:#2e7d32; font-weight:700;">+' . wc_price($t->amount) . '</span>' : '<span style="color:#c62828; font-weight:700;">' . wc_price($t->amount) . '</span>';

        $raw_note = LX_Wallet_Core::decode_plain_note( $t->note );

        // Replace order IDs like #123 with a link, avoiding numeric entities
        $format_order_links = function( $text ) {
            return preg_replace_callback('/(?<!&)#(\d+)/', function($matches) {
                $order_id = $matches[1];
                $url = wc_get_endpoint_url( 'view-order', $order_id, wc_get_page_permalink( 'myaccount' ) );
                return '<a href="' . htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' ) . '" class="lx-wallet-order-ref">#' . $order_id . '</a>';
            }, $text);
        };

        $lines = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw_note ) ), function( $line ) {
            return $line !== '';
        } ) );

        if ( count( $lines ) > 1 ) {
            $note_html = '<div class="lx-wallet-note-list">';
            foreach ( $lines as $line ) {
                $safe_line = htmlspecialchars( $line, ENT_QUOTES, 'UTF-8' );
                if ( preg_match( '/^([^:]{1,50}):\s+(.+)$/u', $safe_line, $m ) ) {
                    $note_html .= '<div class="lx-wallet-note-item"><span class="text-muted">' . trim( $m[1] ) . ':</span> <strong>' . $format_order_links( trim( $m[2] ) ) . '</strong></div>';
                } else {
                    $note_html .= '<div class="lx-wallet-note-item font-weight-bold">' . $format_order_links( $safe_line ) . '</div>';
                }
            }
            $note_html .= '</div>';
        } else {
            $safe_line = htmlspecialchars( $raw_note, ENT_QUOTES, 'UTF-8' );
            $note_html = '<div class="lx-wallet-note-single">' . $format_order_links( $safe_line ) . '</div>';
        }

        if ( $t->type === 'deposit' && $t->status === 'pending' ) {
            $qr_link    = add_query_arg( 'lx_qr_tx', intval( $t->id ), wc_get_endpoint_url( 'lx-wallet', '', wc_get_page_permalink( 'myaccount' ) ) );
            $note_html .= '<div class="mt-1"><a href="' . htmlspecialchars( $qr_link, ENT_QUOTES, 'UTF-8' ) . '" class="lx-wallet-qr-view-link"><i class="fa-solid fa-qrcode"></i> ' . __( 'Xem mã QR', 'lx-landing' ) . '</a></div>';
        }

        $date_str = wp_date( 'd/m/Y H:i', strtotime( $t->created_at ) );

        echo '<tr class="woocommerce-orders-table__row">';
        echo '<td class="woocommerce-orders-table__cell-order-number text-nowrap align-top"><strong>#' . intval( $t->id ) . '</strong></td>';
        echo '<td class="woocommerce-orders-table__cell-order-date text-nowrap align-top"><time>' . htmlspecialchars( $date_str, ENT_QUOTES, 'UTF-8' ) . '</time></td>';
        echo '<td class="woocommerce-orders-table__cell-order-total text-nowrap align-top">' . $amount_display . '</td>';
        echo '<td class="woocommerce-orders-table__cell-order-status text-nowrap align-top">' . $status_label . '</td>';
        echo '<td class="lx-wallet-col-note align-top">' . $note_html . '</td>';
        echo '</tr>';
    }

    private static function render_transaction_history( $user_id ) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'lx_wallet_transactions';

        // Load first 5 deposits
        $deposits = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM $table_name WHERE user_id = %d AND (type IN ('deposit', 'refund') OR (type = 'admin_adjustment' AND amount > 0)) ORDER BY created_at DESC LIMIT 5",
            $user_id
        ) );
        $total_deposits = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE user_id = %d AND (type IN ('deposit', 'refund') OR (type = 'admin_adjustment' AND amount > 0))",
            $user_id
        ) );

        // Load first 5 withdrawals
        $withdrawals = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM $table_name WHERE user_id = %d AND type = 'withdrawal' ORDER BY created_at DESC LIMIT 5",
            $user_id
        ) );
        $total_withdrawals = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE user_id = %d AND type = 'withdrawal'",
            $user_id
        ) );

        echo '<h3 style="margin-top:0;">' . __( 'Lịch sử giao dịch', 'lx-landing' ) . '</h3>';
        ?>
        <div class="lx-transaction-history-wrapper">
            <div class="lx-history-tabs">
                <button type="button" class="lx-history-tab-btn active" data-tab="deposit">
                    <?php _e( 'Lịch sử nạp tiền', 'lx-landing' ); ?> (<?php echo intval($total_deposits); ?>)
                </button>
                <button type="button" class="lx-history-tab-btn" data-tab="withdrawal">
                    <?php _e( 'Lịch sử rút tiền', 'lx-landing' ); ?> (<?php echo intval($total_withdrawals); ?>)
                </button>
            </div>

            <!-- Deposit Tab -->
            <div class="lx-history-tab-content active" id="lx-tab-deposit-content">
                <?php if ( empty( $deposits ) ) : ?>
                    <p class="lx-no-transactions"><?php _e( 'Chưa có giao dịch nạp tiền nào.', 'lx-landing' ); ?></p>
                <?php else : ?>
                    <div class="table-responsive lx-wallet-table-scroll">
                        <table class="woocommerce-orders-table woocommerce-MyAccount-orders shop_table shop_table_responsive my_account_orders account-orders-table">
                            <thead>
                                <tr>
                                    <th class="woocommerce-orders-table__header-order-number text-nowrap"><?php _e('Mã GD', 'lx-landing'); ?></th>
                                    <th class="woocommerce-orders-table__header-order-date text-nowrap"><?php _e('Ngày', 'lx-landing'); ?></th>
                                    <th class="woocommerce-orders-table__header-order-total text-nowrap"><?php _e('Số tiền', 'lx-landing'); ?></th>
                                    <th class="woocommerce-orders-table__header-order-status text-nowrap"><?php _e('Trạng thái', 'lx-landing'); ?></th>
                                    <th class="lx-wallet-col-note"><?php _e('Ghi chú', 'lx-landing'); ?></th>
                                </tr>
                            </thead>
                            <tbody class="lx-transactions-tbody">
                                <?php foreach ( $deposits as $t ) { self::render_transaction_row( $t ); } ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ( $total_deposits > 5 ) : ?>
                        <div class="lx-load-more-container">
                            <button type="button" class="lx-load-more-btn" data-tab="deposit" data-offset="5"><?php _e( 'Xem thêm', 'lx-landing' ); ?></button>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- Withdrawal Tab -->
            <div class="lx-history-tab-content" id="lx-tab-withdrawal-content">
                <?php if ( empty( $withdrawals ) ) : ?>
                    <p class="lx-no-transactions"><?php _e( 'Chưa có giao dịch rút tiền nào.', 'lx-landing' ); ?></p>
                <?php else : ?>
                    <div class="table-responsive lx-wallet-table-scroll">
                        <table class="woocommerce-orders-table woocommerce-MyAccount-orders shop_table shop_table_responsive my_account_orders account-orders-table">
                            <thead>
                                <tr>
                                    <th class="woocommerce-orders-table__header-order-number text-nowrap"><?php _e('Mã GD', 'lx-landing'); ?></th>
                                    <th class="woocommerce-orders-table__header-order-date text-nowrap"><?php _e('Ngày', 'lx-landing'); ?></th>
                                    <th class="woocommerce-orders-table__header-order-total text-nowrap"><?php _e('Số tiền', 'lx-landing'); ?></th>
                                    <th class="woocommerce-orders-table__header-order-status text-nowrap"><?php _e('Trạng thái', 'lx-landing'); ?></th>
                                    <th class="lx-wallet-col-note"><?php _e('Ghi chú', 'lx-landing'); ?></th>
                                </tr>
                            </thead>
                            <tbody class="lx-transactions-tbody">
                                <?php foreach ( $withdrawals as $t ) { self::render_transaction_row( $t ); } ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ( $total_withdrawals > 5 ) : ?>
                        <div class="lx-load-more-container">
                            <button type="button" class="lx-load-more-btn" data-tab="withdrawal" data-offset="5"><?php _e( 'Xem thêm', 'lx-landing' ); ?></button>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <script>
        jQuery(document).ready(function($) {
            // Tab switching
            $('.lx-history-tab-btn').on('click', function(e) {
                e.preventDefault();
                var tab = $(this).data('tab');
                $('.lx-history-tab-btn').removeClass('active');
                $(this).addClass('active');
                
                $('.lx-history-tab-content').removeClass('active');
                if (tab === 'deposit') {
                    $('#lx-tab-deposit-content').addClass('active');
                } else {
                    $('#lx-tab-withdrawal-content').addClass('active');
                }
            });

            // Load more transactions via AJAX
            $('.lx-load-more-btn').off('click').on('click', function(e) {
                e.preventDefault();
                var $btn = $(this);
                var tab = $btn.data('tab');
                var offset = parseInt($btn.data('offset'));
                
                $btn.prop('disabled', true).text('<?php _e( 'Đang tải...', 'lx-landing' ); ?>');
                
                $.ajax({
                    url: '<?php echo admin_url( "admin-ajax.php" ); ?>',
                    type: 'POST',
                    data: {
                        action: 'lx_load_more_transactions',
                        tab: tab,
                        offset: offset
                    },
                    success: function(response) {
                        if (response.success) {
                            var $tbody = $btn.closest('.lx-history-tab-content').find('.lx-transactions-tbody');
                            $tbody.append(response.data.html);
                            
                            if (response.data.has_more) {
                                $btn.data('offset', offset + response.data.count);
                                $btn.prop('disabled', false).text('<?php _e( 'Xem thêm', 'lx-landing' ); ?>');
                            } else {
                                $btn.parent().remove(); // Remove load more button if no more items
                            }
                        } else {
                            alert(response.data.message || '<?php _e( 'Đã xảy ra lỗi.', 'lx-landing' ); ?>');
                            $btn.prop('disabled', false).text('<?php _e( 'Xem thêm', 'lx-landing' ); ?>');
                        }
                    },
                    error: function() {
                        alert('<?php _e( 'Lỗi kết nối máy chủ.', 'lx-landing' ); ?>');
                        $btn.prop('disabled', false).text('<?php _e( 'Xem thêm', 'lx-landing' ); ?>');
                    }
                });
            });
        });
        </script>
        <?php
    }

    public static function ajax_load_more_transactions() {
        if ( ! is_user_logged_in() ) {
            wp_send_json_error( array( 'message' => __( 'Bạn chưa đăng nhập.', 'lx-landing' ) ) );
        }

        $user_id = get_current_user_id();
        $tab = isset( $_POST['tab'] ) ? sanitize_key( $_POST['tab'] ) : 'deposit';
        $offset = isset( $_POST['offset'] ) ? intval( $_POST['offset'] ) : 0;
        $limit = 5;

        global $wpdb;
        $table_name = $wpdb->prefix . 'lx_wallet_transactions';

        if ( $tab === 'withdrawal' ) {
            $transactions = $wpdb->get_results( $wpdb->prepare(
                "SELECT * FROM $table_name WHERE user_id = %d AND type = 'withdrawal' ORDER BY created_at DESC LIMIT %d OFFSET %d",
                $user_id, $limit, $offset
            ) );

            $total_count = $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM $table_name WHERE user_id = %d AND type = 'withdrawal'",
                $user_id
            ) );
        } else {
            $transactions = $wpdb->get_results( $wpdb->prepare(
                "SELECT * FROM $table_name WHERE user_id = %d AND (type IN ('deposit', 'refund') OR (type = 'admin_adjustment' AND amount > 0)) ORDER BY created_at DESC LIMIT %d OFFSET %d",
                $user_id, $limit, $offset
            ) );

            $total_count = $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM $table_name WHERE user_id = %d AND (type IN ('deposit', 'refund') OR (type = 'admin_adjustment' AND amount > 0))",
                $user_id
            ) );
        }

        ob_start();
        if ( ! empty( $transactions ) ) {
            foreach ( $transactions as $t ) {
                self::render_transaction_row( $t );
            }
        }
        $html = ob_get_clean();

        $has_more = ( $offset + count( $transactions ) ) < $total_count;

        wp_send_json_success( array(
            'html'     => $html,
            'has_more' => $has_more,
            'count'    => count( $transactions )
        ) );
    }

    public static function handle_deposit_submission() {
        if ( isset( $_POST['lx_submit_deposit'] ) && isset( $_POST['lx_wallet_nonce'] ) ) {
            if ( ! wp_verify_nonce( $_POST['lx_wallet_nonce'], 'lx_wallet_deposit' ) ) {
                wc_add_notice( __( 'Xác thực bảo mật không thành công.', 'lx-landing' ), 'error' );
                wp_safe_redirect( wc_get_endpoint_url( 'lx-wallet', '', wc_get_page_permalink( 'myaccount' ) ) );
                exit;
            }

            $user_id = get_current_user_id();

            // Tạm tắt chống spam lock
            /*
            $lock_key = 'lx_wallet_deposit_lock_' . $user_id;
            if ( get_transient( $lock_key ) ) {
                wc_add_notice( __( 'Hệ thống đang xử lý, vui lòng không thao tác quá nhanh.', 'lx-landing' ), 'error' );
                wp_safe_redirect( wc_get_endpoint_url( 'lx-wallet', '', wc_get_page_permalink( 'myaccount' ) ) );
                exit;
            }
            set_transient( $lock_key, 1, 10 ); // Lock for 10 seconds
            */

            $amount = isset( $_POST['lx_deposit_amount'] ) ? floatval( $_POST['lx_deposit_amount'] ) : 0;
            $payment_method = isset( $_POST['lx_payment_method'] ) ? sanitize_text_field( $_POST['lx_payment_method'] ) : '';

            // Tạm tắt chống spam cho cùng 1 cổng thanh toán
            /*
            global $wpdb;
            $table_name = $wpdb->prefix . 'lx_wallet_transactions';
            $pending_transactions = $wpdb->get_results( $wpdb->prepare(
                "SELECT * FROM $table_name WHERE user_id = %d AND type = 'deposit' AND status = 'pending'",
                $user_id
            ) );

            foreach ( $pending_transactions as $tx ) {
                if ( ! empty( $tx->reference_id ) ) {
                    $order = wc_get_order( $tx->reference_id );
                    if ( $order && $order->needs_payment() && $order->get_payment_method() === $payment_method ) {
                        wc_add_notice( __( 'Bạn đang có một lệnh nạp tiền chờ thanh toán qua cổng này. Vui lòng thanh toán đơn hàng cũ trước khi tạo lệnh mới.', 'lx-landing' ), 'error' );
                        wp_safe_redirect( wc_get_endpoint_url( 'lx-wallet', '', wc_get_page_permalink( 'myaccount' ) ) );
                        exit;
                    }
                }
            }
            */

            if ( $amount <= 0 ) {
                wc_add_notice( __( 'Vui lòng chọn số tiền hợp lệ.', 'lx-landing' ), 'error' );
                wp_safe_redirect( wc_get_endpoint_url( 'lx-wallet', '', wc_get_page_permalink( 'myaccount' ) ) );
                exit;
            }

            $available_gateways = WC()->payment_gateways->get_available_payment_gateways();
            foreach ( $available_gateways as $id => $gw ) {
                if ( strpos( $id, 'sepay' ) === false ) {
                    unset( $available_gateways[ $id ] );
                }
            }

            $vietqr_base = function_exists( 'lx_generate_vietqr_url' ) ? lx_generate_vietqr_url( 0, '', 'compact2' ) : '';
            $is_vietqr   = ( $payment_method === 'vietqr_bank' && $vietqr_base !== '' );

            if ( ! $is_vietqr && ! isset( $available_gateways[ $payment_method ] ) ) {
                wc_add_notice( __( 'Phương thức thanh toán không hợp lệ.', 'lx-landing' ), 'error' );
                wp_safe_redirect( wc_get_endpoint_url( 'lx-wallet', '', wc_get_page_permalink( 'myaccount' ) ) );
                exit;
            }

            // Create a WooCommerce Order programmatically
            $order = wc_create_order( array( 'customer_id' => $user_id ) );
            
            $user_info = get_userdata( $user_id );
            if ( $user_info ) {
                $order->set_billing_first_name( $user_info->first_name ? $user_info->first_name : $user_info->display_name );
                $order->set_billing_last_name( $user_info->last_name );
                $order->set_billing_email( $user_info->user_email );
                $order->set_billing_phone( get_user_meta( $user_id, 'billing_phone', true ) );
            }

            // Add a virtual fee/item
            $item = new WC_Order_Item_Fee();
            $item->set_name( 'Nạp tiền vào Ví điện tử' );
            $item->set_amount( $amount );
            $item->set_total( $amount );
            $order->add_item( $item );

            $order->set_created_via( 'my_account_wallet' );
            $order->set_payment_method( $payment_method );
            if ( $is_vietqr ) {
                $order->set_payment_method_title( 'nạp ví (VietQR)' );
                $order->set_status( 'on-hold', 'Khách hàng tạo lệnh nạp ví qua VietQR (Nguồn: Trang cá nhân).' );
            } else {
                $order->set_payment_method_title( 'nạp ví (' . mb_strtolower( $available_gateways[ $payment_method ]->get_title(), 'UTF-8' ) . ')' );
            }
            $order->calculate_totals();

            // Mark this order as a wallet deposit from Trang cá nhân
            $order->update_meta_data( '_is_wallet_deposit', 'yes' );
            $order->update_meta_data( '_lx_deposit_source', 'Trang cá nhân' );
            $order->save();

            // Insert pending transaction linked to this order first to obtain real transaction ID
            $tx_id = LX_Wallet_Core::add_transaction( array(
                'user_id'      => $user_id,
                'type'         => 'deposit',
                'amount'       => $amount,
                'status'       => 'pending',
                'note'         => 'Nạp tiền qua Đơn hàng #' . $order->get_id() . ' (Nguồn: Trang cá nhân)',
                'reference_id' => $order->get_id()
            ) );

            if ( $is_vietqr ) {
                $transfer_note = LX_Wallet_Core::format_deposit_code( $user_id, $tx_id );
                LX_Wallet_Core::update_transaction_note(
                    $tx_id,
                    'Nạp tiền VietQR qua Đơn hàng #' . $order->get_id() . ' (Nguồn: Trang cá nhân | Nội dung CK: ' . $transfer_note . ')'
                );
                $order->update_meta_data( '_lx_wallet_transfer_code', $transfer_note );
                $order->save();
                $order->add_order_note( 'Nội dung chuyển khoản VietQR: ' . $transfer_note );

                wc_add_notice( __( 'Đã tạo lệnh nạp tiền thành công. Nội dung chuyển khoản: ', 'lx-landing' ) . '<strong>' . htmlspecialchars( $transfer_note, ENT_QUOTES, 'UTF-8' ) . '</strong>', 'success' );
                $redirect_url = add_query_arg( 'lx_qr_tx', intval( $tx_id ), wc_get_endpoint_url( 'lx-wallet', '', wc_get_page_permalink( 'myaccount' ) ) );
                wp_safe_redirect( $redirect_url );
                exit;
            }

            // Process payment to get the redirect URL
            $result = $available_gateways[ $payment_method ]->process_payment( $order->get_id() );

            if ( isset( $result['result'] ) && $result['result'] === 'success' && isset( $result['redirect'] ) ) {
                wp_redirect( $result['redirect'] );
                exit;
            } else {
                // Fallback to order pay page
                wp_redirect( $order->get_checkout_payment_url() );
                exit;
            }
        }
    }

    public static function handle_withdrawal_submission() {
        if ( isset( $_POST['lx_submit_withdraw'] ) && isset( $_POST['lx_wallet_withdraw_nonce'] ) ) {
            if ( ! wp_verify_nonce( $_POST['lx_wallet_withdraw_nonce'], 'lx_wallet_withdraw' ) ) {
                wc_add_notice( __( 'Xác thực bảo mật không thành công.', 'lx-landing' ), 'error' );
                wp_safe_redirect( wc_get_endpoint_url( 'lx-wallet', '', wc_get_page_permalink( 'myaccount' ) ) );
                exit;
            }

            $user_id = get_current_user_id();
            $amount = floatval( $_POST['lx_withdraw_amount'] );
            $bank = sanitize_text_field( $_POST['lx_withdraw_bank'] );
            $account_no = sanitize_text_field( $_POST['lx_withdraw_account_no'] );
            $account_name = sanitize_text_field( $_POST['lx_withdraw_account_name'] );
            $speed = isset( $_POST['lx_withdraw_speed'] ) ? sanitize_text_field( $_POST['lx_withdraw_speed'] ) : 'slow';

            if ( $amount < 100000 ) {
                wc_add_notice( __( 'Số tiền rút tối thiểu là 100,000 đ.', 'lx-landing' ), 'error' );
                wp_safe_redirect( wc_get_endpoint_url( 'lx-wallet', '', wc_get_page_permalink( 'myaccount' ) ) );
                exit;
            }

            $balance = LX_Wallet_Core::get_balance( $user_id );
            if ( $balance < $amount ) {
                wc_add_notice( __( 'Số dư ví không đủ để rút số tiền này.', 'lx-landing' ), 'error' );
                wp_safe_redirect( wc_get_endpoint_url( 'lx-wallet', '', wc_get_page_permalink( 'myaccount' ) ) );
                exit;
            }

            // Deduct funds immediately for pending withdrawal
            $new_balance = $balance - $amount;
            LX_Wallet_Core::update_balance( $user_id, $new_balance );

            $fee_percentage = ( $speed === 'fast' ) ? 10 : 3;
            $fee_amount = $amount * ( $fee_percentage / 100 );
            $net_amount = $amount - $fee_amount;
            $speed_text = ( $speed === 'fast' ) ? 'Rút nhanh (Nhận ngay)' : 'Rút thường (5-7 ngày)';

            $fee_price_text = LX_Wallet_Core::format_plain_price( $fee_amount );
            $net_price_text = LX_Wallet_Core::format_plain_price( $net_amount );

            $note = "Rút tiền về thẻ\n"
                . "Ngân hàng: " . $bank . "\n"
                . "Số thẻ: " . $account_no . "\n"
                . "Tên chủ thẻ: " . $account_name . "\n"
                . "Hình thức: " . $speed_text . "\n"
                . "Phí (" . $fee_percentage . "%): " . $fee_price_text . "\n"
                . "Thực nhận: " . $net_price_text;

            // Create a WooCommerce Order programmatically for withdrawal
            $order = wc_create_order( array( 'customer_id' => $user_id ) );
            $order_id = null;
            if ( ! is_wp_error( $order ) ) {
                $user_info = get_userdata( $user_id );
                if ( $user_info ) {
                    $order->set_billing_first_name( $user_info->first_name ? $user_info->first_name : $user_info->display_name );
                    $order->set_billing_last_name( $user_info->last_name );
                    $order->set_billing_email( $user_info->user_email );
                    $order->set_billing_phone( get_user_meta( $user_id, 'billing_phone', true ) );
                }

                // Add a virtual fee/item representing withdrawal (negative amount)
                $item = new WC_Order_Item_Fee();
                $item->set_name( 'Rút tiền từ Ví điện tử' );
                $item->set_amount( -$amount );
                $item->set_total( -$amount );
                $order->add_item( $item );

                $amount_price_text = LX_Wallet_Core::format_plain_price( $amount );
                $order_note_text   = 'Cần thanh toán cho khách: ' . $net_price_text
                    . ' (Rút ' . $amount_price_text . ' - Chiết khấu ' . $fee_percentage . '%: ' . $fee_price_text . ')'
                    . ' | ' . $bank . ' - STK: ' . $account_no . ' - Chủ TK: ' . $account_name;

                $order->set_created_via( 'my_account_wallet' );
                $order->set_payment_method( 'lx_wallet' );
                $order->set_payment_method_title( 'rút ví' );
                $order->set_customer_note( $order_note_text );
                $order->calculate_totals();
                $order->set_status( 'on-hold', 'Yêu cầu rút tiền đang chờ xử lý. ' . $order_note_text );

                // Mark this order as a wallet withdrawal & record payout breakdown
                $order->update_meta_data( '_is_wallet_withdrawal', 'yes' );
                $order->update_meta_data( '_lx_deposit_source', 'Trang cá nhân' );
                $order->update_meta_data( '_lx_withdraw_fee_pct', $fee_percentage );
                $order->update_meta_data( '_lx_withdraw_fee_amount', $fee_amount );
                $order->update_meta_data( '_lx_withdraw_net_amount', $net_amount );
                $order->update_meta_data( '_lx_withdraw_bank', $bank );
                $order->update_meta_data( '_lx_withdraw_account_no', $account_no );
                $order->update_meta_data( '_lx_withdraw_account_name', $account_name );
                $order->save();
                
                $order_id = $order->get_id();
            }

            global $wpdb;
            $table_name = $wpdb->prefix . 'lx_wallet_transactions';
            LX_Wallet_Core::add_transaction( array(
                'user_id'      => $user_id,
                'type'         => 'withdrawal',
                'amount'       => -$amount,
                'status'       => 'pending',
                'note'         => $note,
                'reference_id' => $order_id
            ) );

            wc_add_notice( __( 'Yêu cầu rút tiền đã được gửi thành công và đang chờ xử lý.', 'lx-landing' ), 'success' );
            wp_safe_redirect( wc_get_endpoint_url( 'lx-wallet', '', wc_get_page_permalink( 'myaccount' ) ) );
            exit;
        }
    }

    public static function ajax_check_pending_status() {
        if ( ! is_user_logged_in() ) {
            wp_send_json_error();
        }
        $user_id = get_current_user_id();
        global $wpdb;
        $table_name = $wpdb->prefix . 'lx_wallet_transactions';
        $pending_count = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE user_id = %d AND type = 'deposit' AND status = 'pending'",
            $user_id
        ) );

        wp_send_json_success( array(
            'is_pending' => ( intval( $pending_count ) > 0 )
        ) );
    }
}

// ==========================================
// 5. ADMIN CLASS (LX_Wallet_Admin)
// ==========================================
class LX_Wallet_Admin {

    public static function init() {
        add_action( 'admin_menu', array( __CLASS__, 'add_admin_menu' ) );
        add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_styles' ) );
        add_action( 'wp_ajax_lx_get_user_info', array( __CLASS__, 'ajax_get_user_info' ) );
        add_action( 'wp_ajax_lx_update_transaction_status', array( __CLASS__, 'ajax_update_transaction_status' ) );
        add_action( 'wp_ajax_lx_get_wallet_stats_content', array( __CLASS__, 'ajax_get_wallet_stats_content' ) );
        add_action( 'wp_ajax_lx_admin_load_more_transactions', array( __CLASS__, 'ajax_load_more_transactions' ) );
        add_action( 'wp_ajax_lx_admin_adjust_balance', array( __CLASS__, 'ajax_admin_adjust_balance' ) );
        add_action( 'wp_ajax_lx_load_more_users', array( __CLASS__, 'ajax_load_more_users' ) );

        // Hide wallet deposit orders from WooCommerce admin order list
        add_action( 'pre_get_posts', array( __CLASS__, 'hide_wallet_orders' ) );
        add_filter( 'woocommerce_order_list_table_prepare_items_args', array( __CLASS__, 'hide_wallet_orders_hpos' ) );

        // Hide wallet orders from WooCommerce Analytics reports
        add_filter( 'woocommerce_analytics_clauses_where', array( __CLASS__, 'exclude_wallet_orders_analytics' ), 10, 3 );
    }

    public static function exclude_wallet_orders_analytics( $where_clause, $args, $context ) {
        // Exclude orders that have _is_wallet_deposit or _is_wallet_withdrawal meta (HPOS + postmeta)
        global $wpdb;
        $is_hpos = class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' )
            && Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        if ( $is_hpos ) {
            $where_clause .= " AND {$wpdb->prefix}wc_order_stats.order_id NOT IN (
                SELECT order_id FROM {$wpdb->prefix}wc_orders_meta WHERE meta_key IN ('_is_wallet_deposit', '_is_wallet_withdrawal')
            ) ";
        } else {
            $where_clause .= " AND {$wpdb->prefix}wc_order_stats.order_id NOT IN (
                SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('_is_wallet_deposit', '_is_wallet_withdrawal')
            ) ";
        }
        return $where_clause;
    }

    public static function hide_wallet_orders( $query ) {
        if ( ! is_admin() || ! $query->is_main_query() ) return;
        
        // Let admin explicitly view them if needed
        if ( isset( $_GET['show_wallet_orders'] ) && $_GET['show_wallet_orders'] === '1' ) return;

        if ( $query->get( 'post_type' ) === 'shop_order' ) {
            $meta_query = $query->get( 'meta_query' );
            if ( ! is_array( $meta_query ) ) {
                $meta_query = array();
            }
            $meta_query[] = array(
                'key'     => '_is_wallet_deposit',
                'compare' => 'NOT EXISTS'
            );
            $meta_query[] = array(
                'key'     => '_is_wallet_withdrawal',
                'compare' => 'NOT EXISTS'
            );
            $query->set( 'meta_query', $meta_query );
        }
    }

    public static function hide_wallet_orders_hpos( $args ) {
        if ( isset( $_GET['show_wallet_orders'] ) && $_GET['show_wallet_orders'] === '1' ) return $args;

        if ( ! isset( $args['meta_query'] ) ) {
            $args['meta_query'] = array();
        }
        $args['meta_query'][] = array(
            'key'     => '_is_wallet_deposit',
            'compare' => 'NOT EXISTS'
        );
        $args['meta_query'][] = array(
            'key'     => '_is_wallet_withdrawal',
            'compare' => 'NOT EXISTS'
        );
        return $args;
    }


    public static function enqueue_admin_styles( $hook ) {
        if ( isset($_GET['page']) && strpos( $_GET['page'], 'lx-wallet' ) !== false ) {
            add_action( 'admin_head', array( __CLASS__, 'print_admin_styles' ) );
        }
    }

    public static function print_admin_styles() {
        ?>
        <style id="lx-wallet-admin-inline-css">
        /* ACF Wallet HTML Settings Form Fixes */
        #submitpost { display: none !important; }
        .acf-field-message[data-name="lx_wallet_html"] .acf-label { display: none !important; }
        .acf-field-message[data-name="lx_wallet_html"] .acf-input { width: 100% !important; padding: 0 !important; }
        .acf-field-message[data-name="lx_wallet_html"] { padding: 0 !important; border: none !important; }

        /* Admin Settings Wrapper */
        .lx_wallet_bank_settings_wrapper {
            padding: 16px; 
            background: #fff; 
            border: 1px solid #ccd0d4; 
            box-shadow: 0 1px 1px rgba(0,0,0,.04);
        }

        /* Admin Transactions Table Styles */
        .wp-list-table th, .wp-list-table td {
            vertical-align: middle !important;
        }

        /* Status Badges */
        .lx-status-pending { background: #f0f0f1; color: #1d2327; padding: 4px 8px; border-radius: 4px; font-weight: 600; font-size: 12px; }
        .lx-status-completed { background: #edfaef; color: #00a32a; padding: 4px 8px; border-radius: 4px; font-weight: 600; font-size: 12px; }
        .lx-status-rejected { background: #fcf0f1; color: #d63638; padding: 4px 8px; border-radius: 4px; font-weight: 600; font-size: 12px; }

        /* Type Badges */
        .lx-type-deposit { color: #007cba; font-weight: 500; }
        .lx-type-payment { color: #d63638; font-weight: 500; }
        .lx-type-refund { color: #00a32a; font-weight: 500; }

        /* Dashboard Grid */
        .lx-dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-top: 24px;
        }
        .lx-dashboard-widget {
            background: #fff;
            border: 1px solid #ccd0d4;
            border-radius: 4px;
            padding: 20px;
            box-shadow: 0 1px 1px rgba(0,0,0,.04);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            overflow: hidden;
        }
        .lx-dashboard-widget::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
        }
        .lx-widget-balance::before { background: #00a32a; }
        .lx-widget-deposit::before { background: #007cba; }
        .lx-widget-payment::before { background: #d63638; }
        .lx-widget-refund::before { background: #f56e28; }
        .lx-widget-pending::before { background: #dba617; }

        .lx-dashboard-widget h3 {
            margin: 0 0 10px 0;
            font-size: 14px;
            color: #50575e;
            font-weight: 600;
        }
        .lx-dashboard-widget .lx-widget-value {
            font-size: 28px;
            font-weight: 700;
            color: #1d2327;
            margin-bottom: 5px;
        }
        .lx-dashboard-widget .lx-widget-desc {
            font-size: 13px;
            color: #8c8f94;
        }
        .lx-dashboard-widget a.lx-widget-link {
            display: inline-block;
            margin-top: 15px;
            font-size: 13px;
            text-decoration: none;
            font-weight: 500;
        }

        /* Status select custom styles */
        .lx-status-select {
            -webkit-appearance: none !important;
            -moz-appearance: none !important;
            appearance: none !important;
            padding-right: 22px !important;
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e") !important;
            background-repeat: no-repeat !important;
            background-position: right 6px center !important;
            background-size: 10px !important;
            cursor: pointer;
            border: 1px solid rgba(0,0,0,0.1) !important;
            transition: opacity 0.15s ease-in-out;
        }
        .lx-status-select:focus {
            outline: none !important;
            box-shadow: none !important;
        }
        .lx-status-select option {
            background-color: #ffffff !important;
            color: #1d2327 !important;
        }

        /* Modern Tabs (Segmented Control) */
        .lx-transactions-tabs {
            display: inline-flex;
            background: #eef2f5;
            padding: 6px;
            border-radius: 10px;
            margin-bottom: 20px;
            gap: 4px;
        }
        .lx-tab-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            border-radius: 8px;
            color: #4a5568 !important;
            text-decoration: none !important;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.2s ease-in-out;
        }
        .lx-tab-btn:hover {
            color: #1a202c !important;
            background: rgba(255, 255, 255, 0.5);
        }
        .lx-tab-btn.active {
            background: #ffffff;
            color: #0f172a !important;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.05);
        }
        .lx-tab-btn .count {
            font-size: 11px;
            background: #cbd5e1;
            color: #475569;
            padding: 2px 8px;
            border-radius: 12px;
            font-weight: 700;
            transition: all 0.2s ease-in-out;
        }
        .lx-tab-btn.active .count {
            background: #3b82f6;
            color: #ffffff;
        }

        /* Modern Filter Pills */
        .lx-filter-container {
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .lx-filter-label {
            font-weight: 600;
            color: #64748b;
            font-size: 13px;
        }
        .lx-filter-pills {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .lx-filter-pill {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            color: #475569;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease-in-out;
        }
        .lx-filter-pill:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
            color: #0f172a;
        }
        .lx-filter-pill.active {
            background: #0f172a;
            border-color: #0f172a;
            color: #ffffff;
            box-shadow: 0 2px 4px rgba(15, 23, 42, 0.15);
        }

        /* User Management Tab styles */
        .lx-users-table th, .lx-users-table td {
            vertical-align: middle !important;
        }
        .lx-user-avatar {
            border-radius: 50%;
            border: 2px solid #fff;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .lx-adjust-balance-btn {
            border-radius: 4px !important;
            font-weight: 600 !important;
            transition: all 0.2s ease-in-out !important;
        }
        .lx-adjust-balance-btn:hover {
            background: #006799 !important;
            border-color: #006799 !important;
            transform: translateY(-1px);
        }
        #lx-adjust-modal {
            transition: all 0.3s ease-in-out;
        }
        #lx-adjust-balance-form input[type="number"]:focus,
        #lx-adjust-balance-form textarea:focus {
            border-color: #007cba !important;
            box-shadow: 0 0 0 1px #007cba !important;
            outline: none !important;
        }

        /* Quick amount suggestion buttons */
        .lx-amount-suggest-btn {
            background: #f1f5f9 !important;
            border: 1px solid #cbd5e1 !important;
            color: #475569 !important;
            padding: 4px 10px !important;
            border-radius: 4px !important;
            font-size: 11px !important;
            font-weight: 600 !important;
            cursor: pointer;
            line-height: 1 !important;
            height: auto !important;
            transition: all 0.15s ease-in-out !important;
        }
        .lx-amount-suggest-btn:hover {
            background: #e2e8f0 !important;
            border-color: #94a3b8 !important;
            color: #0f172a !important;
        }
        .lx-amount-suggest-btn:active {
            transform: scale(0.95) !important;
        }

        /* Fix WordPress footer overlap when AJAX content expands the page height */
        #wpfooter {
            position: relative !important;
            margin-top: 40px !important;
            clear: both !important;
        }

        /* Tab count styles in main navigation */
        .lx-nav-tab .lx-tab-count {
            background: #cbd5e1;
            color: #475569;
            font-size: 11px;
            padding: 2px 8px;
            border-radius: 12px;
            font-weight: 700;
            margin-left: 6px;
            transition: all 0.2s ease-in-out;
        }
        .nav-tab-active .lx-tab-count {
            background: #007cba !important;
            color: #ffffff !important;
        }
        </style>
        <?php
    }

    public static function add_admin_menu() {
        add_submenu_page(
            'woocommerce-marketing',
            'Giao dịch Ví',
            'Giao dịch Ví',
            'manage_woocommerce',
            'lx-wallet-stats',
            array( __CLASS__, 'render_stats_page' )
        );
    }

    public static function render_stats_page() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'lx_wallet_transactions';

        $current_tab = isset( $_GET['tab'] ) ? sanitize_text_field( $_GET['tab'] ) : 'overview';
        $subtab = isset( $_GET['subtab'] ) ? sanitize_text_field( $_GET['subtab'] ) : 'deposits';

        $count_deposits = $wpdb->get_var( "SELECT COUNT(*) FROM $table_name WHERE type = 'deposit'" );
        $count_orders   = $wpdb->get_var( "SELECT COUNT(*) FROM $table_name WHERE type = 'payment'" );
        $count_withdrawals = $wpdb->get_var( "SELECT COUNT(*) FROM $table_name WHERE type = 'withdrawal'" );

        echo '<div class="wrap">';
        echo '<h1>' . __( 'Thống kê Giao dịch Ví Điện Tử', 'lx-landing' ) . '</h1>';

        echo '<h2 class="nav-tab-wrapper">';
        echo '<a href="?page=lx-wallet-stats&tab=overview" data-tab="overview" class="nav-tab lx-nav-tab ' . ( $current_tab == 'overview' ? 'nav-tab-active' : '' ) . '">' . __( 'Tổng quan', 'lx-landing' ) . '</a>';
        echo '<a href="?page=lx-wallet-stats&tab=transactions&subtab=deposits" data-tab="transactions" data-subtab="deposits" class="nav-tab lx-nav-tab ' . ( ( $current_tab == 'transactions' && $subtab == 'deposits' ) ? 'nav-tab-active' : '' ) . '">' . __( 'Giao dịch nạp tiền', 'lx-landing' ) . ' <span class="lx-tab-count">' . intval( $count_deposits ) . '</span></a>';
        echo '<a href="?page=lx-wallet-stats&tab=transactions&subtab=withdrawals" data-tab="transactions" data-subtab="withdrawals" class="nav-tab lx-nav-tab ' . ( ( $current_tab == 'transactions' && $subtab == 'withdrawals' ) ? 'nav-tab-active' : '' ) . '">' . __( 'Giao dịch rút tiền', 'lx-landing' ) . ' <span class="lx-tab-count">' . intval( $count_withdrawals ) . '</span></a>';
        echo '<a href="?page=lx-wallet-stats&tab=transactions&subtab=orders" data-tab="transactions" data-subtab="orders" class="nav-tab lx-nav-tab ' . ( ( $current_tab == 'transactions' && $subtab == 'orders' ) ? 'nav-tab-active' : '' ) . '">' . __( 'Mua hàng', 'lx-landing' ) . ' <span class="lx-tab-count">' . intval( $count_orders ) . '</span></a>';
        echo '<a href="?page=lx-wallet-stats&tab=users" data-tab="users" class="nav-tab lx-nav-tab ' . ( $current_tab == 'users' ? 'nav-tab-active' : '' ) . '">' . __( 'Quản lý User', 'lx-landing' ) . '</a>';
        echo '</h2>';

        if ( isset( $_GET['message'] ) ) {
            if ( $_GET['message'] == 'approved' ) echo '<div class="notice notice-success is-dismissible"><p>' . __( 'Đã duyệt nạp tiền thành công.', 'lx-landing' ) . '</p></div>';
            if ( $_GET['message'] == 'rejected' ) echo '<div class="notice notice-error is-dismissible"><p>' . __( 'Đã từ chối lệnh nạp tiền.', 'lx-landing' ) . '</p></div>';
        }

        echo '<div id="lx-stats-dynamic-content" style="position:relative; min-height: 200px; margin-top:20px;">';
        if ( $current_tab == 'overview' ) {
            self::render_overview_page( $table_name );
        } elseif ( $current_tab == 'users' ) {
            self::render_users_page();
        } else {
            self::render_transactions_page( $table_name );
        }
        echo '</div>';

        echo '</div>';
    }

    private static function render_overview_page( $table_name ) {
        global $wpdb;

        // 1. Tổng số dư lưu hành
        $total_balance = $wpdb->get_var("SELECT SUM(meta_value) FROM {$wpdb->usermeta} WHERE meta_key = '_lx_wallet_balance'");
        
        // 2. Tổng Nạp thành công
        $total_deposit = $wpdb->get_var("SELECT SUM(amount) FROM $table_name WHERE type = 'deposit' AND status = 'completed'");
        
        // 3. Tổng Mua hàng
        $total_payment = $wpdb->get_var("SELECT SUM(amount) FROM $table_name WHERE type = 'payment' AND status = 'completed'");
        
        // 4. Cảnh báo cần xử lý
        $pending_count = $wpdb->get_var("SELECT COUNT(*) FROM $table_name WHERE type = 'deposit' AND status = 'pending'");

        ?>
        <div class="lx-dashboard-grid">
            <div class="lx-dashboard-widget lx-widget-balance">
                <div>
                    <h3><?php _e('Tổng số dư lưu hành', 'lx-landing'); ?></h3>
                    <div class="lx-widget-value"><?php echo wc_price($total_balance ? $total_balance : 0); ?></div>
                    <div class="lx-widget-desc"><?php _e('Tổng tiền trong ví của tất cả user', 'lx-landing'); ?></div>
                </div>
            </div>
            
            <div class="lx-dashboard-widget lx-widget-deposit">
                <div>
                    <h3><?php _e('Tổng nạp thành công', 'lx-landing'); ?></h3>
                    <div class="lx-widget-value"><?php echo wc_price($total_deposit ? $total_deposit : 0); ?></div>
                    <div class="lx-widget-desc"><?php _e('Dòng tiền nạp vào hệ thống', 'lx-landing'); ?></div>
                </div>
                <a href="?page=lx-wallet-stats&tab=transactions&subtab=deposits&filter=completed" class="lx-widget-link"><?php _e('Xem giao dịch &rarr;', 'lx-landing'); ?></a>
            </div>

            <div class="lx-dashboard-widget lx-widget-payment">
                <div>
                    <h3><?php _e('Tổng mua hàng', 'lx-landing'); ?></h3>
                    <div class="lx-widget-value"><?php echo wc_price(abs($total_payment ? $total_payment : 0)); ?></div>
                    <div class="lx-widget-desc"><?php _e('Dòng tiền thanh toán đơn hàng', 'lx-landing'); ?></div>
                </div>
                <a href="?page=lx-wallet-stats&tab=transactions&subtab=orders" class="lx-widget-link"><?php _e('Xem giao dịch &rarr;', 'lx-landing'); ?></a>
            </div>

            <div class="lx-dashboard-widget lx-widget-pending">
                <div>
                    <h3><?php _e('Chờ xử lý', 'lx-landing'); ?></h3>
                    <div class="lx-widget-value" style="color:#dba617;"><?php echo $pending_count ? $pending_count : 0; ?></div>
                    <div class="lx-widget-desc"><?php _e('Lệnh nạp tiền đang chờ duyệt', 'lx-landing'); ?></div>
                </div>
                <a href="?page=lx-wallet-stats&tab=transactions&subtab=deposits&filter=pending" class="lx-widget-link" style="color:#dba617;"><?php _e('Xử lý ngay &rarr;', 'lx-landing'); ?></a>
            </div>
        </div>
        <?php
    }

    private static function render_settings_page() {
        $wallet_enabled = get_option( 'lx_wallet_enabled', 'no' );
        $bank_id = get_option( 'lx_wallet_bank_id', 'vietcombank' );
        $account_no = get_option( 'lx_wallet_account_no', '' );
        $account_name = get_option( 'lx_wallet_account_name', '' );

        ?>
        <div class="lx_wallet_bank_settings_wrapper" style="margin-top: 20px; padding: 20px; background: #fff; border: 1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
            <h3 style="margin-top: 0;"><?php _e( 'Cấu hình chuyển khoản ngân hàng (VietQR)', 'lx-landing' ); ?></h3>
            <form method="post" action="admin.php?page=lx-wallet">
                <?php wp_nonce_field('lx_wallet_save_settings', 'lx_wallet_settings_nonce'); ?>
                <table class="form-table" role="presentation">
                    <tbody>
                        <tr valign="top">
                            <th scope="row"><?php _e( 'Bật/Tắt chức năng ví', 'lx-landing' ); ?></th>
                            <td>
                                <label style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600; cursor: pointer;">
                                    <input type="checkbox" name="lx_wallet_enabled" value="yes" <?php checked( $wallet_enabled, 'yes' ); ?> />
                                    <?php _e( 'Kích hoạt sử dụng Ví Điện Tử trên website (Bật/Tắt)', 'lx-landing' ); ?>
                                </label>
                                <p class="description"><?php _e( 'Nếu tắt, chức năng Ví của tôi trong My Account và cổng thanh toán Ví Điện Tử sẽ bị ẩn.', 'lx-landing' ); ?></p>
                            </td>
                        </tr>
                        <tr valign="top">
                            <th scope="row"><?php _e( 'Ngân hàng / Ví', 'lx-landing' ); ?></th>
                            <td>
                                <select name="lx_wallet_bank_id" id="lx_wallet_bank_id" class="regular-text">
                                    <?php
                                    $banks = array(
                                        'vietcombank' => 'Vietcombank',
                                        'techcombank' => 'Techcombank',
                                        'mbbank'      => 'MBBank',
                                        'acb'         => 'ACB',
                                        'vtp'         => 'ViettelPay',
                                        'momo'        => 'MoMo',
                                        'bidv'        => 'BIDV',
                                        'vtb'         => 'VietinBank'
                                    );
                                    foreach ( $banks as $key => $label ) {
                                        echo '<option value="' . esc_attr($key) . '" ' . selected( $bank_id, $key, false ) . '>' . $label . '</option>';
                                    }
                                    ?>
                                </select>
                                <p class="description"><?php _e( 'Chọn ngân hàng bạn đang sử dụng.', 'lx-landing' ); ?></p>
                            </td>
                        </tr>
                        <tr valign="top">
                            <th scope="row"><?php _e( 'Số tài khoản', 'lx-landing' ); ?></th>
                            <td>
                                <input type="text" name="lx_wallet_account_no" value="<?php echo esc_attr( $account_no ); ?>" class="regular-text" />
                            </td>
                        </tr>
                        <tr valign="top">
                            <th scope="row"><?php _e( 'Tên chủ tài khoản', 'lx-landing' ); ?></th>
                            <td>
                                <input type="text" name="lx_wallet_account_name" value="<?php echo esc_attr( $account_name ); ?>" class="regular-text" />
                                <p class="description"><?php _e( 'Viết HOA KHÔNG DẤU. Ví dụ: NGUYEN VAN A', 'lx-landing' ); ?></p>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p class="submit">
                    <input type="submit" name="lx_submit_wallet_settings" id="submit" class="button button-primary" value="<?php esc_attr_e( 'Lưu cấu hình', 'lx-landing' ); ?>">
                </p>
            </form>
        </div>
        <?php
    }

    private static function render_transactions_page( $table_name ) {
        global $wpdb;
        
        $subtab = isset( $_GET['subtab'] ) ? sanitize_text_field( $_GET['subtab'] ) : 'deposits';
        $filter = isset( $_GET['filter'] ) ? sanitize_text_field( $_GET['filter'] ) : '';
        $paged  = isset( $_GET['paged'] ) ? max( 1, intval( $_GET['paged'] ) ) : 1;
        $per_page = 20;
        
        $where = "1=1";
        if ( $subtab === 'deposits' ) {
            $where .= " AND type = 'deposit'";
            if ( in_array( $filter, array( 'pending', 'completed', 'rejected' ) ) ) {
                $where .= $wpdb->prepare( " AND status = %s", $filter );
            }
        } elseif ( $subtab === 'withdrawals' ) {
            $where .= " AND type = 'withdrawal'";
            if ( in_array( $filter, array( 'pending', 'completed', 'rejected' ) ) ) {
                $where .= $wpdb->prepare( " AND status = %s", $filter );
            }
        } else {
            $where .= " AND type = 'payment'";
        }

        $total_items = $wpdb->get_var( "SELECT COUNT(*) FROM $table_name WHERE $where" );
        $total_pages = ceil( $total_items / $per_page );
        $offset = ( $paged - 1 ) * $per_page;

        $history = $wpdb->get_results( "SELECT * FROM $table_name WHERE $where ORDER BY created_at DESC LIMIT $per_page OFFSET $offset" );

        if ( $subtab === 'deposits' || $subtab === 'withdrawals' ) {
            echo '<div class="lx-filter-container">';
            echo '<span class="lx-filter-label">' . __('Lọc theo:', 'lx-landing') . '</span>';
            echo '<div class="lx-filter-pills">';
            echo '<button type="button" class="lx-filter-pill ' . ( $filter === '' ? 'active' : '' ) . '" data-value="">' . __('Tất cả', 'lx-landing') . '</button>';
            echo '<button type="button" class="lx-filter-pill ' . ( $filter === 'pending' ? 'active' : '' ) . '" data-value="pending">' . __('Chờ duyệt', 'lx-landing') . '</button>';
            echo '<button type="button" class="lx-filter-pill ' . ( $filter === 'completed' ? 'active' : '' ) . '" data-value="completed">' . __('Hoàn thành', 'lx-landing') . '</button>';
            echo '<button type="button" class="lx-filter-pill ' . ( $filter === 'rejected' ? 'active' : '' ) . '" data-value="rejected">' . __('Từ chối', 'lx-landing') . '</button>';
            echo '</div>';
            echo '</div>';
        }

        if ( !empty($history) ) {
            echo '<table class="wp-list-table widefat fixed striped lx-transactions-table">';
            if ( $subtab === 'withdrawals' ) {
                echo '<thead><tr><th>' . __('Mã GD', 'lx-landing') . '</th><th>' . __('Người dùng', 'lx-landing') . '</th><th>' . __('Loại', 'lx-landing') . '</th><th>' . __('Số tiền', 'lx-landing') . '</th><th>' . __('Trạng thái', 'lx-landing') . '</th><th>' . __('Ngân hàng', 'lx-landing') . '</th><th>' . __('Số tài khoản', 'lx-landing') . '</th><th>' . __('Ngày tạo', 'lx-landing') . '</th>';
                echo '</tr></thead><tbody>';
            } else {
                echo '<thead><tr><th>' . __('Mã GD', 'lx-landing') . '</th><th>' . __('Người dùng', 'lx-landing') . '</th><th>' . __('Loại', 'lx-landing') . '</th><th>' . __('Số tiền', 'lx-landing') . '</th><th>' . __('Trạng thái', 'lx-landing') . '</th><th>' . __('Ghi chú', 'lx-landing') . '</th><th>' . __('Ngày tạo', 'lx-landing') . '</th>';
                echo '</tr></thead><tbody>';
            }
            foreach ( $history as $h ) {
                $h = LX_Wallet_Frontend::reconcile_tx_with_order( $h );
                $user_info = get_userdata( $h->user_id );
                $username = $user_info ? $user_info->user_login : 'Unknown';
                
                $user_meta = get_user_meta( $h->user_id );
                $first_name = isset($user_meta['first_name'][0]) ? $user_meta['first_name'][0] : '';
                $last_name = isset($user_meta['last_name'][0]) ? $user_meta['last_name'][0] : '';
                $full_name = trim($last_name . ' ' . $first_name);
                if (empty($full_name)) $full_name = $username;
                $email = $user_info ? $user_info->user_email : '';
                $phone = isset($user_meta['billing_phone'][0]) ? $user_meta['billing_phone'][0] : '';

                $status_badge = $h->status ;
                if ( $subtab === 'deposits' || $subtab === 'withdrawals' ) {
                    $status_badge = '<select class="lx-status-select" data-id="' . $h->id . '" data-nonce="' . wp_create_nonce('lx_wallet_status_' . $h->id) . '" style="border-radius:4px; padding:2px 8px; font-weight:600; font-size:12px; height:auto; line-height:1.5; ' .
                        ($h->status === 'pending' ? 'background:#f0f0f1; color:#1d2327;' : '') .
                        ($h->status === 'completed' ? 'background:#edfaef; color:#00a32a;' : '') .
                        ($h->status === 'rejected' ? 'background:#fcf0f1; color:#d63638;' : '') . '">';
                    $status_badge .= '<option value="pending" ' . selected($h->status, 'pending', false) . '>Chờ duyệt</option>';
                    $status_badge .= '<option value="completed" ' . selected($h->status, 'completed', false) . '>Hoàn thành</option>';
                    $status_badge .= '<option value="rejected" ' . selected($h->status, 'rejected', false) . '>Từ chối</option>';
                    $status_badge .= '</select>';
                } else {
                    if ( $h->status === 'pending' ) $status_badge = '<span class="lx-status-pending">' . __('Chờ duyệt', 'lx-landing') . '</span>';
                    if ( $h->status === 'completed' ) $status_badge = '<span class="lx-status-completed">' . __('Hoàn thành', 'lx-landing') . '</span>';
                    if ( $h->status === 'rejected' ) $status_badge = '<span class="lx-status-rejected">' . __('Từ chối', 'lx-landing') . '</span>';
                }

                $type_badge = $h->type ;
                if ( $h->type === 'deposit' ) $type_badge = '<span class="lx-type-deposit">' . __('Nạp tiền', 'lx-landing') . '</span>';
                if ( $h->type === 'payment' ) $type_badge = '<span class="lx-type-payment">' . __('Thanh toán', 'lx-landing') . '</span>';
                if ( $h->type === 'withdrawal' ) $type_badge = '<span class="lx-type-payment" style="color:#f56e28;">' . __('Rút tiền', 'lx-landing') . '</span>';
                if ( $h->type === 'refund' ) $type_badge = '<span class="lx-type-refund">' . __('Hoàn tiền', 'lx-landing') . '</span>';

                $bank_name = '';
                $account_no = '';
                if ( $subtab === 'withdrawals' ) {
                    if ( preg_match( '/Ngân hàng:\s*(.*?)(?=\s*(?:Số thẻ|Số tài khoản|Tên chủ thẻ|Hình thức|Phí|Thực nhận|$|\n|\r))/i', $h->note, $matches ) ) {
                        $bank_name = trim( $matches[1] );
                    }
                    if ( preg_match( '/Số thẻ:\s*(.*?)(?=\s*(?:Ngân hàng|Tên chủ thẻ|Hình thức|Phí|Thực nhận|$|\n|\r))/i', $h->note, $matches ) ) {
                        $account_no = trim( $matches[1] );
                    }
                    $speed_val = 'slow';
                    if ( preg_match( '/Hình thức:\s*(.*?)(?=\s*(?:Ngân hàng|Số thẻ|Số tài khoản|Tên chủ thẻ|Phí|Thực nhận|$|\n|\r))/i', $h->note, $matches ) ) {
                        $speed_val = ( strpos( $matches[1], 'Rút nhanh' ) !== false ) ? 'fast' : 'slow';
                    }
                    if ( $speed_val === 'fast' ) {
                        $type_badge = '<span class="lx-type-withdrawal fast" style="background:#fee2e2; color:#dc2626; border: 1px solid #fecaca; padding: 4px 8px; border-radius: 4px; font-weight:600; font-size:12px;">Rút nhanh</span>';
                    } else {
                        $type_badge = '<span class="lx-type-withdrawal slow" style="background:#f3f4f6; color:#4b5563; border: 1px solid #e5e7eb; padding: 4px 8px; border-radius: 4px; font-weight:600; font-size:12px;">Rút chậm</span>';
                    }
                }

                $amount_display = $h->amount > 0 ? '<span style="color:#00a32a; font-weight:bold;">+' . wc_price($h->amount) . '</span>' : '<span style="color:#d63638; font-weight:bold;">' . wc_price($h->amount) . '</span>';

                $note_html = LX_Wallet_Core::format_admin_note_html( $h->note );

                echo '<tr>';
                echo '<td><strong>#' . $h->id  . '</strong></td>';
                
                // User Column with Info Toggle
                echo '<td>';
                echo $username ;
                if ( ( $subtab === 'deposits' || $subtab === 'withdrawals' ) && $user_info ) {
                    echo ' <button type="button" class="button button-link lx-user-info-btn" data-user-id="' . $h->user_id . '" style="padding:0; min-height:auto; vertical-align:middle; margin-left:6px;" title="' . esc_attr__('Xem chi tiết', 'lx-landing') . '"><span class="dashicons dashicons-visibility" style="font-size:18px; width:18px; height:18px; color:#007cba;"></span></button>';
                }
                echo '</td>';

                echo '<td>' . $type_badge . '</td>';
                echo '<td>' . $amount_display . '</td>';
                echo '<td>' . $status_badge . '</td>';
                if ( $subtab === 'withdrawals' ) {
                    echo '<td>' . esc_html( $bank_name ) . '</td>';
                    echo '<td>' . esc_html( $account_no ) . ' <span class="lx-copy-btn dashicons dashicons-admin-page" data-copy="' . esc_attr( $account_no ) . '" style="cursor:pointer; margin-left:6px; color:#007cba; font-size:16px; width:16px; height:16px; vertical-align:middle;" title="Copy số tài khoản"></span></td>';
                } else {
                    echo '<td>' . $note_html . '</td>';
                }
                echo '<td>' . esc_html( wp_date( 'd/m/Y H:i:s', strtotime($h->created_at) ) ) . '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';

            // Load more button
            if ( $total_pages > $paged ) {
                echo '<div class="lx-load-more-container" style="text-align:center; margin-top:20px; margin-bottom:20px;">';
                echo '<button type="button" class="button button-large lx-load-more-btn" data-paged="' . ( $paged + 1 ) . '" data-subtab="' . esc_attr($subtab) . '" data-filter="' . esc_attr($filter) . '">' . __('Xem thêm', 'lx-landing') . '</button>';
                echo '</div>';
            }
            ?>
            <!-- Modal Popup -->
            <div id="lx-user-modal" style="display:none; position:fixed; z-index:99999; left:0; top:0; width:100%; height:100%; background:rgba(0,0,0,0.5); align-items:center; justify-content:center;">
                <div style="background:#fff; padding:24px; border-radius:8px; width:90%; max-width:400px; box-shadow:0 4px 20px rgba(0,0,0,0.15); position:relative;">
                    <span id="lx-close-modal" style="color:#aaa; position:absolute; top:12px; right:16px; font-size:24px; font-weight:bold; cursor:pointer;">&times;</span>
                    <h3 style="margin-top:0; margin-bottom:16px; border-bottom:1px solid #eee; padding-bottom:8px; font-size:18px; color:#1d2327;">Thông tin người dùng</h3>
                    <div id="lx-modal-loading" style="text-align:center; padding:16px;">
                        <span class="spinner is-active" style="float:none; margin:0 auto;"></span>
                    </div>
                    <div id="lx-modal-body" style="display:none;">
                        <p style="margin:8px 0; font-size:14px;"><strong>Tên:</strong> <span id="lx-modal-name"></span></p>
                        <p style="margin:8px 0; font-size:14px;"><strong>Email:</strong> <span id="lx-modal-email"></span></p>
                        <p style="margin:8px 0; font-size:14px;"><strong>Số điện thoại:</strong> <span id="lx-modal-phone"></span></p>
                    </div>
                </div>
            </div>

            <!-- Full-screen loading overlay -->
            <div id="lx-loading-screen" style="display:none; position:fixed; z-index:999999; left:0; top:0; width:100%; height:100%; background:rgba(255,255,255,0.7); align-items:center; justify-content:center; flex-direction:column;">
                <span class="spinner is-active" style="float:none; margin:0 0 10px 0; width:30px; height:30px; background-size:30px 30px;"></span>
                <span style="font-weight:600; color:#1d2327; font-size:14px;">Đang xử lý giao dịch...</span>
            </div>

            <script type="text/javascript">
            jQuery(document).ready(function($) {
                $(document).on('click', '.lx-user-info-btn', function(e) {
                    e.preventDefault();
                    var userId = $(this).data('user-id');
                    $('#lx-modal-loading').show();
                    $('#lx-modal-body').hide();
                    $('#lx-user-modal').css('display', 'flex');

                    $.post(ajaxurl, {
                        action: 'lx_get_user_info',
                        user_id: userId
                    }, function(response) {
                        $('#lx-modal-loading').hide();
                        if (response.success) {
                            $('#lx-modal-name').text(response.data.name);
                            $('#lx-modal-email').html('<a href="mailto:' + response.data.email + '">' + response.data.email + '</a>');
                            $('#lx-modal-phone').text(response.data.phone);
                            $('#lx-modal-body').show();
                        } else {
                            alert('Không tìm thấy thông tin người dùng.');
                            $('#lx-user-modal').hide();
                        }
                    });
                });

                $(document).on('click', '#lx-close-modal, #lx-user-modal', function(e) {
                    if (e.target === this || $(this).attr('id') === 'lx-close-modal') {
                        $('#lx-user-modal').hide();
                    }
                });

                // Copy Account Number Handler
                $(document).on('click', '.lx-copy-btn', function(e) {
                    e.preventDefault();
                    var textToCopy = $(this).data('copy');
                    var $icon = $(this);
                    
                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(textToCopy).then(function() {
                            showCopySuccess($icon);
                        }, function() {
                            fallbackCopy(textToCopy, $icon);
                        });
                    } else {
                        fallbackCopy(textToCopy, $icon);
                    }
                });

                function showCopySuccess($icon) {
                    $icon.removeClass('dashicons-admin-page').addClass('dashicons-yes').css('color', '#00a32a');
                    setTimeout(function() {
                        $icon.removeClass('dashicons-yes').addClass('dashicons-admin-page').css('color', '#007cba');
                    }, 1500);
                }

                function fallbackCopy(text, $icon) {
                    var $temp = $('<input>');
                    $('body').append($temp);
                    $temp.val(text).select();
                    try {
                        document.execCommand('copy');
                        showCopySuccess($icon);
                    } catch (err) {
                        alert('Không thể sao chép tự động. Vui lòng sao chép thủ công.');
                    }
                    $temp.remove();
                }

                $(document).on('change', '.lx-status-select', function() {
                    var $select = $(this);
                    var id = $select.data('id');
                    var val = $select.val();
                    var nonce = $select.data('nonce');

                    // Show full-screen loading overlay & disable select
                    $('#lx-loading-screen').css('display', 'flex');
                    $select.prop('disabled', true);

                    $.post(ajaxurl, {
                        action: 'lx_update_transaction_status',
                        id: id,
                        status: val,
                        nonce: nonce
                    }, function(response) {
                        // Hide full-screen loading overlay & enable select
                        $('#lx-loading-screen').hide();
                        $select.prop('disabled', false);

                        if (response.success) {
                            // Show dynamic success banner
                            $('.notice-success-dynamic').remove();
                            $('.wrap > h1').after('<div class="notice notice-success is-dismissible notice-success-dynamic" style="margin-top: 15px;"><p>Cập nhật trạng thái giao dịch thành công.</p></div>');
                            
                            // Adjust colors
                            if (val === 'pending') {
                                $select.css({background: '#f0f0f1', color: '#1d2327'});
                            } else if (val === 'completed') {
                                $select.css({background: '#edfaef', color: '#00a32a'});
                            } else if (val === 'rejected') {
                                $select.css({background: '#fcf0f1', color: '#d63638'});
                            }
                        } else {
                            alert('Lỗi: ' + (response.data || 'Không thể cập nhật trạng thái'));
                            location.reload();
                        }
                    });
                });

                // Helper to get parameters in URL
                function getUrlParameter(url, name) {
                    name = name.replace(/[\[]/, '\\[').replace(/[\]]/, '\\]');
                    var regex = new RegExp('[\\?&]' + name + '=([^&#]*)');
                    var results = regex.exec(url);
                    return results === null ? '' : decodeURIComponent(results[1].replace(/\+/g, ' '));
                }

                // Global Stats Content AJAX Loader
                function loadStatsContent(params) {
                    $('#lx-loading-screen').css('display', 'flex');

                    var data = {
                        action: 'lx_get_wallet_stats_content',
                        tab: params.tab || 'overview',
                        subtab: params.subtab || '',
                        filter: params.filter || '',
                        s: params.s || '',
                        paged: params.paged || 1
                    };

                    $.post(ajaxurl, data, function(response) {
                        $('#lx-loading-screen').hide();
                        if (response.success) {
                            $('#lx-stats-dynamic-content').html(response.data.html);

                            // Update active states on main tabs
                            $('.lx-nav-tab').removeClass('nav-tab-active');
                            if (data.tab === 'transactions') {
                                $('.lx-nav-tab[data-tab="transactions"][data-subtab="' + (data.subtab || 'deposits') + '"]').addClass('nav-tab-active');
                            } else {
                                $('.lx-nav-tab[data-tab="' + data.tab + '"]').addClass('nav-tab-active');
                            }

                            // Update silent browser URL
                            var newUrl = 'admin.php?page=lx-wallet-stats&tab=' + data.tab;
                            if (data.subtab) newUrl += '&subtab=' + data.subtab;
                            if (data.filter) newUrl += '&filter=' + data.filter;
                            if (data.s) newUrl += '&s=' + encodeURIComponent(data.s);
                            if (data.paged && data.paged > 1) newUrl += '&paged=' + data.paged;
                            window.history.pushState({ path: newUrl }, '', newUrl);
                        } else {
                            alert('Lỗi khi tải nội dung: ' + (response.data || ''));
                        }
                    });
                }

                // Main navigation tab AJAX routing
                $(document).on('click', '.lx-nav-tab', function(e) {
                    e.preventDefault();
                    var tab = $(this).data('tab');
                    var subtab = $(this).data('subtab') || '';
                    loadStatsContent({ tab: tab, subtab: subtab });
                });

                // Dashboard stats widget shortcuts AJAX routing
                $(document).on('click', '.lx-widget-link', function(e) {
                    e.preventDefault();
                    var url = $(this).attr('href');
                    var tab = getUrlParameter(url, 'tab') || 'transactions';
                    var subtab = getUrlParameter(url, 'subtab') || 'deposits';
                    var filter = getUrlParameter(url, 'filter') || '';
                    loadStatsContent({ tab: tab, subtab: subtab, filter: filter, paged: 1 });
                });

                // Tab button AJAX routing
                $(document).on('click', '.lx-tab-btn', function(e) {
                    e.preventDefault();
                    var url = $(this).attr('href');
                    var subtab = getUrlParameter(url, 'subtab') || 'deposits';
                    loadStatsContent({ tab: 'transactions', subtab: subtab, filter: '', paged: 1 });
                });

                // Pagination links (No longer needed, but let's keep it clean or route to loading tab 1)
                $(document).on('click', '.pagination-links a', function(e) {
                    e.preventDefault();
                });

                // Status filter pills AJAX routing
                $(document).on('click', '.lx-filter-pill', function(e) {
                    e.preventDefault();
                    var filter = $(this).data('value');
                    var subtab = getUrlParameter(window.location.href, 'subtab') || 'deposits';
                    loadStatsContent({ tab: 'transactions', subtab: subtab, filter: filter, paged: 1 });
                });

                // Load More Button AJAX handler
                $(document).on('click', '.lx-load-more-btn', function(e) {
                    e.preventDefault();
                    var $btn = $(this);
                    var paged = $btn.data('paged');
                    var subtab = $btn.data('subtab') || 'deposits';
                    var filter = $btn.data('filter') || '';

                    // Disable button and show loading text
                    $btn.prop('disabled', true).text('Đang tải...');

                    $.post(ajaxurl, {
                        action: 'lx_admin_load_more_transactions',
                        paged: paged,
                        subtab: subtab,
                        filter: filter
                    }, function(response) {
                        if (response.success) {
                            // Append rows to table
                            $('.lx-transactions-table tbody').append(response.data.html);

                            if (response.data.has_more) {
                                $btn.prop('disabled', false).text('Xem thêm').data('paged', response.data.next_page);
                            } else {
                                $('.lx-load-more-container').remove();
                            }
                        } else {
                            alert('Lỗi: ' + (response.data || 'Không thể tải thêm giao dịch'));
                            $btn.prop('disabled', false).text('Xem thêm');
                        }
                    });
                });
            });
            </script>
            <?php
        } else {
            echo '<div class="notice notice-info inline"><p>' . __('Không tìm thấy giao dịch nào.', 'lx-landing') . '</p></div>';
        }

        echo '</div>';
    }

    public static function handle_actions() {
        if ( isset( $_POST['lx_submit_wallet_settings'] ) && isset( $_POST['lx_wallet_settings_nonce'] ) ) {
            if ( wp_verify_nonce( $_POST['lx_wallet_settings_nonce'], 'lx_wallet_save_settings' ) ) {
                update_option( 'lx_wallet_enabled', isset($_POST['lx_wallet_enabled']) ? 'yes' : 'no' );
                update_option( 'lx_wallet_bank_id', sanitize_text_field( $_POST['lx_wallet_bank_id'] ) );
                update_option( 'lx_wallet_account_no', sanitize_text_field( $_POST['lx_wallet_account_no'] ) );
                update_option( 'lx_wallet_account_name', sanitize_text_field( $_POST['lx_wallet_account_name'] ) );
                wp_redirect( admin_url( 'admin.php?page=lx-wallet&message=settings_saved' ) );
                exit;
            }
        }

        if ( ! isset( $_GET['page'] ) || $_GET['page'] !== 'lx-wallet-stats' ) {
            return;
        }

        if ( isset( $_GET['action'] ) && isset( $_GET['id'] ) ) {
            $transaction_id = intval( $_GET['id'] );
            $action = sanitize_text_field( $_GET['action'] );
            
            if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( $_GET['_wpnonce'], 'lx_wallet_action_' . $transaction_id ) ) {
                wp_die( 'Security check failed' );
            }

            $transaction = LX_Wallet_Core::get_transaction( $transaction_id );
            if ( ! $transaction || ! in_array( $transaction->status, array('pending', 'rejected') ) || $transaction->type !== 'deposit' ) {
                wp_die( 'Giao dịch không hợp lệ hoặc đã được xử lý.' );
            }

            if ( $action === 'approve' ) {
                // Update transaction status
                LX_Wallet_Core::update_transaction_status( $transaction_id, 'completed' );
                // Prevent process_wallet_deposit_order hook from double-crediting or inserting duplicate tx
                if ( ! empty( $transaction->reference_id ) ) {
                    $order = wc_get_order( $transaction->reference_id );
                    if ( $order ) {
                        LX_Wallet_Frontend::$syncing_order_ids[ $order->get_id() ] = true;
                        $order->update_meta_data( '_wallet_deposit_processed', 'yes' );
                        $order->save();
                        $order->update_status( 'completed', 'Nạp tiền vào ví hoàn thành.' );
                        unset( LX_Wallet_Frontend::$syncing_order_ids[ $order->get_id() ] );
                    }
                }
                // Add money to user
                $current_balance = LX_Wallet_Core::get_balance( $transaction->user_id );
                LX_Wallet_Core::update_balance( $transaction->user_id, $current_balance + $transaction->amount );
                
                wp_redirect( admin_url( 'admin.php?page=lx-wallet-stats&tab=transactions&subtab=deposits&message=approved' ) );
                exit;
            } elseif ( $action === 'reject' && $transaction->status === 'pending' ) {
                // Update transaction status
                LX_Wallet_Core::update_transaction_status( $transaction_id, 'rejected' );
                // Update corresponding WooCommerce order status
                if ( ! empty( $transaction->reference_id ) ) {
                    $order = wc_get_order( $transaction->reference_id );
                    if ( $order ) {
                        LX_Wallet_Frontend::$syncing_order_ids[ $order->get_id() ] = true;
                        $order->update_status( 'cancelled', 'Nạp tiền vào ví bị từ chối.' );
                        unset( LX_Wallet_Frontend::$syncing_order_ids[ $order->get_id() ] );
                    }
                }
                wp_redirect( admin_url( 'admin.php?page=lx-wallet-stats&tab=transactions&subtab=deposits&message=rejected' ) );
                exit;
            }
        }
    }

    public static function ajax_get_user_info() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( 'Permission denied' );
        }

        $user_id = isset( $_POST['user_id'] ) ? intval( $_POST['user_id'] ) : 0;
        $user_info = get_userdata( $user_id );
        if ( ! $user_info ) {
            wp_send_json_error( 'User not found' );
        }

        $user_meta = get_user_meta( $user_id );
        $first_name = isset($user_meta['first_name'][0]) ? $user_meta['first_name'][0] : '';
        $last_name = isset($user_meta['last_name'][0]) ? $user_meta['last_name'][0] : '';
        $full_name = trim($last_name . ' ' . $first_name);
        if (empty($full_name)) $full_name = $user_info->user_login;

        $email = $user_info->user_email;
        $phone = isset($user_meta['billing_phone'][0]) ? $user_meta['billing_phone'][0] : 'Trống';

        wp_send_json_success( array(
            'name'  => $full_name,
            'email' => $email,
            'phone' => $phone
        ) );
    }

    public static function ajax_update_transaction_status() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( 'Permission denied' );
        }

        $transaction_id = isset( $_POST['id'] ) ? intval( $_POST['id'] ) : 0;
        $new_status = isset( $_POST['status'] ) ? sanitize_text_field( $_POST['status'] ) : '';
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( $_POST['nonce'] ) : '';

        if ( ! wp_verify_nonce( $nonce, 'lx_wallet_status_' . $transaction_id ) ) {
            wp_send_json_error( 'Security check failed' );
        }

        $transaction = LX_Wallet_Core::get_transaction( $transaction_id );
        if ( ! $transaction || ! in_array( $transaction->type, array( 'deposit', 'withdrawal' ) ) ) {
            wp_send_json_error( 'Giao dịch không hợp lệ.' );
        }

        $old_status = $transaction->status;
        if ( $old_status === $new_status ) {
            wp_send_json_success();
        }

        // Update status
        LX_Wallet_Core::update_transaction_status( $transaction_id, $new_status );

        // Update corresponding WooCommerce order status if reference_id is set
        if ( ! empty( $transaction->reference_id ) ) {
            $order = wc_get_order( $transaction->reference_id );
            if ( $order ) {
                LX_Wallet_Frontend::$syncing_order_ids[ $order->get_id() ] = true;
                if ( $new_status === 'completed' ) {
                    if ( $transaction->type === 'deposit' ) {
                        // Mark processed before updating order status to prevent process_wallet_deposit_order() from double-crediting.
                        $order->update_meta_data( '_wallet_deposit_processed', 'yes' );
                        $order->save();
                    }
                    $order->update_status( 'completed', 'Giao dịch hoàn thành.' );
                } elseif ( $new_status === 'rejected' ) {
                    $order->update_status( 'cancelled', 'Giao dịch bị từ chối.' );
                } elseif ( $new_status === 'pending' ) {
                    if ( $transaction->type === 'deposit' ) {
                        $order->delete_meta_data( '_wallet_deposit_processed' );
                        $order->save();
                    }
                    $order->update_status( 'on-hold', 'Giao dịch đang chờ xử lý.' );
                }
                unset( LX_Wallet_Frontend::$syncing_order_ids[ $order->get_id() ] );
            }
        }

        // Balance adjustment logic
        $user_id = $transaction->user_id;
        $amount = floatval( $transaction->amount );
        $current_balance = LX_Wallet_Core::get_balance( $user_id );

        if ( $transaction->type === 'deposit' ) {
            // Revert old status effect
            if ( $old_status === 'completed' ) {
                $current_balance -= $amount;
            }
            // Apply new status effect
            if ( $new_status === 'completed' ) {
                $current_balance += $amount;
            }
        } elseif ( $transaction->type === 'withdrawal' ) {
            // amount is negative
            // pending: deducted. completed: deducted. rejected: refunded.
            if ( $old_status === 'rejected' ) {
                // was refunded, now moving to pending/completed -> deduct again
                $current_balance += $amount; // amount is negative
            }
            if ( $new_status === 'rejected' ) {
                // moving to rejected -> refund
                $current_balance -= $amount;
            }
        }

        LX_Wallet_Core::update_balance( $user_id, $current_balance );

        wp_send_json_success();
    }

    public static function ajax_get_wallet_stats_content() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( 'Permission denied' );
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'lx_wallet_transactions';

        $tab = isset( $_POST['tab'] ) ? sanitize_text_field( $_POST['tab'] ) : 'overview';
        $_GET['tab'] = $tab;

        if ( isset( $_POST['subtab'] ) ) {
            $_GET['subtab'] = sanitize_text_field( $_POST['subtab'] );
        }
        if ( isset( $_POST['filter'] ) ) {
            $_GET['filter'] = sanitize_text_field( $_POST['filter'] );
        }
        if ( isset( $_POST['s'] ) ) {
            $_GET['s'] = sanitize_text_field( $_POST['s'] );
        }
        if ( isset( $_POST['paged'] ) ) {
            $_GET['paged'] = intval( $_POST['paged'] );
        }

        ob_start();
        if ( $tab === 'overview' ) {
            self::render_overview_page( $table_name );
        } elseif ( $tab === 'users' ) {
            self::render_users_page();
        } else {
            self::render_transactions_page( $table_name );
        }
        $html = ob_get_clean();

        wp_send_json_success( array( 'html' => $html ) );
    }

    public static function ajax_load_more_transactions() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( 'Permission denied' );
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'lx_wallet_transactions';

        $subtab = isset( $_POST['subtab'] ) ? sanitize_text_field( $_POST['subtab'] ) : 'deposits';
        $filter = isset( $_POST['filter'] ) ? sanitize_text_field( $_POST['filter'] ) : '';
        $paged  = isset( $_POST['paged'] ) ? max( 1, intval( $_POST['paged'] ) ) : 1;
        $per_page = 20;

        $where = "1=1";
        if ( $subtab === 'deposits' ) {
            $where .= " AND type = 'deposit'";
            if ( in_array( $filter, array( 'pending', 'completed', 'rejected' ) ) ) {
                $where .= $wpdb->prepare( " AND status = %s", $filter );
            }
        } elseif ( $subtab === 'withdrawals' ) {
            $where .= " AND type = 'withdrawal'";
            if ( in_array( $filter, array( 'pending', 'completed', 'rejected' ) ) ) {
                $where .= $wpdb->prepare( " AND status = %s", $filter );
            }
        } else {
            $where .= " AND type = 'payment'";
        }

        $total_items = $wpdb->get_var( "SELECT COUNT(*) FROM $table_name WHERE $where" );
        $total_pages = ceil( $total_items / $per_page );
        $offset = ( $paged - 1 ) * $per_page;

        $history = $wpdb->get_results( "SELECT * FROM $table_name WHERE $where ORDER BY created_at DESC LIMIT $per_page OFFSET $offset" );

        $html = '';
        if ( !empty($history) ) {
            foreach ( $history as $h ) {
                $h = LX_Wallet_Frontend::reconcile_tx_with_order( $h );
                $user_info = get_userdata( $h->user_id );
                $username = $user_info ? $user_info->user_login : 'Unknown';
                
                $user_meta = get_user_meta( $h->user_id );
                $first_name = isset($user_meta['first_name'][0]) ? $user_meta['first_name'][0] : '';
                $last_name = isset($user_meta['last_name'][0]) ? $user_meta['last_name'][0] : '';
                $full_name = trim($last_name . ' ' . $first_name);
                if (empty($full_name)) $full_name = $username;
                $email = $user_info ? $user_info->user_email : '';
                $phone = isset($user_meta['billing_phone'][0]) ? $user_meta['billing_phone'][0] : '';

                $status_badge = $h->status ;
                if ( $subtab === 'deposits' || $subtab === 'withdrawals' ) {
                    $status_badge = '<select class="lx-status-select" data-id="' . $h->id . '" data-nonce="' . wp_create_nonce('lx_wallet_status_' . $h->id) . '" style="border-radius:4px; padding:2px 8px; font-weight:600; font-size:12px; height:auto; line-height:1.5; ' .
                        ($h->status === 'pending' ? 'background:#f0f0f1; color:#1d2327;' : '') .
                        ($h->status === 'completed' ? 'background:#edfaef; color:#00a32a;' : '') .
                        ($h->status === 'rejected' ? 'background:#fcf0f1; color:#d63638;' : '') . '">';
                    $status_badge .= '<option value="pending" ' . selected($h->status, 'pending', false) . '>Chờ duyệt</option>';
                    $status_badge .= '<option value="completed" ' . selected($h->status, 'completed', false) . '>Hoàn thành</option>';
                    $status_badge .= '<option value="rejected" ' . selected($h->status, 'rejected', false) . '>Từ chối</option>';
                    $status_badge .= '</select>';
                } else {
                    if ( $h->status === 'pending' ) $status_badge = '<span class="lx-status-pending">' . __('Chờ duyệt', 'lx-landing') . '</span>';
                    if ( $h->status === 'completed' ) $status_badge = '<span class="lx-status-completed">' . __('Hoàn thành', 'lx-landing') . '</span>';
                    if ( $h->status === 'rejected' ) $status_badge = '<span class="lx-status-rejected">' . __('Từ chối', 'lx-landing') . '</span>';
                }

                $type_badge = $h->type ;
                if ( $h->type === 'deposit' ) $type_badge = '<span class="lx-type-deposit">' . __('Nạp tiền', 'lx-landing') . '</span>';
                if ( $h->type === 'payment' ) $type_badge = '<span class="lx-type-payment">' . __('Thanh toán', 'lx-landing') . '</span>';
                if ( $h->type === 'withdrawal' ) $type_badge = '<span class="lx-type-payment" style="color:#f56e28;">' . __('Rút tiền', 'lx-landing') . '</span>';
                if ( $h->type === 'refund' ) $type_badge = '<span class="lx-type-refund">' . __('Hoàn tiền', 'lx-landing') . '</span>';

                $bank_name = '';
                $account_no = '';
                if ( $subtab === 'withdrawals' ) {
                    if ( preg_match( '/Ngân hàng:\s*(.*?)(?=\s*(?:Số thẻ|Số tài khoản|Tên chủ thẻ|Hình thức|Phí|Thực nhận|$|\n|\r))/i', $h->note, $matches ) ) {
                        $bank_name = trim( $matches[1] );
                    }
                    if ( preg_match( '/Số thẻ:\s*(.*?)(?=\s*(?:Ngân hàng|Tên chủ thẻ|Hình thức|Phí|Thực nhận|$|\n|\r))/i', $h->note, $matches ) ) {
                        $account_no = trim( $matches[1] );
                    }
                    $speed_val = 'slow';
                    if ( preg_match( '/Hình thức:\s*(.*?)(?=\s*(?:Ngân hàng|Số thẻ|Số tài khoản|Tên chủ thẻ|Phí|Thực nhận|$|\n|\r))/i', $h->note, $matches ) ) {
                        $speed_val = ( strpos( $matches[1], 'Rút nhanh' ) !== false ) ? 'fast' : 'slow';
                    }
                    if ( $speed_val === 'fast' ) {
                        $type_badge = '<span class="lx-type-withdrawal fast" style="background:#fee2e2; color:#dc2626; border: 1px solid #fecaca; padding: 4px 8px; border-radius: 4px; font-weight:600; font-size:12px;">Rút nhanh</span>';
                    } else {
                        $type_badge = '<span class="lx-type-withdrawal slow" style="background:#f3f4f6; color:#4b5563; border: 1px solid #e5e7eb; padding: 4px 8px; border-radius: 4px; font-weight:600; font-size:12px;">Rút chậm</span>';
                    }
                }

                $amount_display = $h->amount > 0 ? '<span style="color:#00a32a; font-weight:bold;">+' . wc_price($h->amount) . '</span>' : '<span style="color:#d63638; font-weight:bold;">' . wc_price($h->amount) . '</span>';

                $note_html = LX_Wallet_Core::format_admin_note_html( $h->note );

                $html .= '<tr>';
                $html .= '<td><strong>#' . $h->id  . '</strong></td>';
                
                $html .= '<td>';
                $html .= $username ;
                if ( ( $subtab === 'deposits' || $subtab === 'withdrawals' ) && $user_info ) {
                    $html .= ' <button type="button" class="button button-link lx-user-info-btn" data-user-id="' . $h->user_id . '" style="padding:0; min-height:auto; vertical-align:middle; margin-left:6px;" title="' . esc_attr__('Xem chi tiết', 'lx-landing') . '"><span class="dashicons dashicons-visibility" style="font-size:18px; width:18px; height:18px; color:#007cba;"></span></button>';
                }
                $html .= '</td>';

                $html .= '<td>' . $type_badge . '</td>';
                $html .= '<td>' . $amount_display . '</td>';
                $html .= '<td>' . $status_badge . '</td>';
                if ( $subtab === 'withdrawals' ) {
                    $html .= '<td>' . esc_html( $bank_name ) . '</td>';
                    $html .= '<td>' . esc_html( $account_no ) . ' <span class="lx-copy-btn dashicons dashicons-admin-page" data-copy="' . esc_attr( $account_no ) . '" style="cursor:pointer; margin-left:6px; color:#007cba; font-size:16px; width:16px; height:16px; vertical-align:middle;" title="Copy số tài khoản"></span></td>';
                } else {
                    $html .= '<td>' . $note_html . '</td>';
                }
                $html .= '<td>' . esc_html( wp_date( 'd/m/Y H:i:s', strtotime($h->created_at) ) ) . '</td>';
                $html .= '</tr>';
            }
        }

        wp_send_json_success( array(
            'html' => $html,
            'has_more' => $total_pages > $paged,
            'next_page' => $paged + 1
        ) );
    }

    private static function render_users_page() {
        $paged = isset( $_GET['paged'] ) ? max( 1, intval( $_GET['paged'] ) ) : 1;
        $s = isset( $_GET['s'] ) ? sanitize_text_field( $_GET['s'] ) : '';
        $per_page = 20;

        $args = array(
            'number' => $per_page,
            'paged'  => $paged,
        );

        if ( ! empty( $s ) ) {
            $args['search'] = '*' . esc_attr( $s ) . '*';
            $args['search_columns'] = array( 'user_login', 'user_email', 'user_nicename', 'display_name' );
        } else {
            $args['orderby'] = 'ID';
            $args['order']   = 'DESC';
        }

        $user_query = new WP_User_Query( $args );
        $users = $user_query->get_results();
        $total_users = $user_query->get_total();
        $total_pages = ceil( $total_users / $per_page );

        echo '<h2 style="margin-top: 24px;">' . __( 'Quản lý User Ví Điện Tử', 'lx-landing' ) . '</h2>';

        // Search Form
        echo '<div class="lx-user-search-container" style="margin-bottom: 20px; display: flex; gap: 8px; align-items: center; clear: both;">';
        echo '<input type="text" id="lx-user-search-input" placeholder="' . esc_attr__('Tìm kiếm theo tên, email, username...', 'lx-landing') . '" value="' . esc_attr($s) . '" style="width: 300px; max-width: 100%; border-radius: 4px; padding: 6px 12px; height: 36px; border: 1px solid #ccc; background:#fff; color:#1d2327;" />';
        echo '<button type="button" id="lx-user-search-submit" class="button button-primary" style="height: 36px; line-height: 34px;">' . __('Tìm kiếm', 'lx-landing') . '</button>';
        if ( ! empty($s) ) {
            echo '<button type="button" id="lx-user-search-clear" class="button" style="height: 36px; line-height: 34px;">' . __('Xóa', 'lx-landing') . '</button>';
        }
        echo '</div>';

        if ( ! empty($users) ) {
            echo '<table class="wp-list-table widefat fixed striped lx-users-table">';
            echo '<thead><tr>';
            echo '<th>' . __('Thành viên', 'lx-landing') . '</th>';
            echo '<th>' . __('Email', 'lx-landing') . '</th>';
            echo '<th>' . __('Số điện thoại', 'lx-landing') . '</th>';
            echo '<th>' . __('Số dư Ví', 'lx-landing') . '</th>';
            echo '<th>' . __('Hành động', 'lx-landing') . '</th>';
            echo '</tr></thead><tbody>';

            foreach ( $users as $user ) {
                $user_id = $user->ID;
                $username = $user->user_login;
                $display_name = $user->display_name;
                $email = $user->user_email;
                $phone = get_user_meta( $user_id, 'billing_phone', true );
                if ( empty($phone) ) {
                    $phone = 'Chưa thiết lập';
                }
                
                $balance = LX_Wallet_Core::get_balance( $user_id );
                $balance_formatted = wc_price($balance);

                echo '<tr id="lx-user-row-' . $user_id . '">';
                echo '<td style="display:flex; align-items:center; gap:10px;">';
                echo get_avatar( $user_id, 32, '', '', array( 'class' => 'lx-user-avatar' ) );
                echo '<div>';
                echo '<strong>' . $display_name . '</strong><br/>';
                echo '<span class="description">@' . $username . '</span>';
                echo '</div>';
                echo '</td>';
                echo '<td><a href="mailto:' . esc_attr($email) . '">' . $email . '</a></td>';
                echo '<td>' . $phone . '</td>';
                echo '<td class="lx-user-balance-col" style="font-weight:bold; color:#00a32a;">' . $balance_formatted . '</td>';
                echo '<td>';
                echo '<button type="button" class="button button-small lx-adjust-balance-btn" data-user-id="' . $user_id . '" data-username="' . esc_attr($display_name . ' (@' . $username . ')') . '" data-balance-formatted="' . htmlspecialchars( LX_Wallet_Core::format_plain_price( $balance ), ENT_QUOTES, 'UTF-8' ) . '" style="background:#007cba; color:#fff; border-color:#007cba;">' . __('Điều chỉnh số dư', 'lx-landing') . '</button>';
                echo '</td>';
                echo '</tr>';
            }

            echo '</tbody></table>';

            if ( $total_pages > $paged ) {
                echo '<div class="lx-load-more-users-container" style="text-align:center; margin-top:20px; margin-bottom:20px;">';
                echo '<button type="button" class="button button-large lx-load-more-users-btn" data-paged="' . ( $paged + 1 ) . '" data-s="' . esc_attr($s) . '">' . __('Xem thêm', 'lx-landing') . '</button>';
                echo '</div>';
            }
        } else {
            echo '<div class="notice notice-info inline"><p>' . __('Không tìm thấy user nào.', 'lx-landing') . '</p></div>';
        }

        ?>
        <!-- Modal Popup for Adjust Balance -->
        <div id="lx-adjust-modal" style="display:none; position:fixed; z-index:99999; left:0; top:0; width:100%; height:100%; background:rgba(0,0,0,0.5); align-items:center; justify-content:center;">
            <div style="background:#fff; padding:24px; border-radius:8px; width:90%; max-width:400px; box-shadow:0 4px 20px rgba(0,0,0,0.15); position:relative;">
                <span id="lx-close-adjust-modal" style="color:#aaa; position:absolute; top:12px; right:16px; font-size:24px; font-weight:bold; cursor:pointer;">&times;</span>
                <h3 style="margin-top:0; margin-bottom:16px; border-bottom:1px solid #eee; padding-bottom:8px; font-size:18px; color:#1d2327;">Điều chỉnh số dư ví</h3>
                <form id="lx-adjust-balance-form">
                    <input type="hidden" id="lx-adjust-user-id" value="" />
                    <p style="margin: 0 0 10px 0; font-size:14px;"><strong>User:</strong> <span id="lx-adjust-username-display" class="lx-tx-deposit"></span></p>
                    <p style="margin: 0 0 15px 0; font-size:14px;"><strong>Số dư hiện tại:</strong> <span id="lx-adjust-balance-display" style="font-weight:600;"></span></p>
                    
                    <div style="margin-bottom: 15px;">
                        <label style="display:block; font-weight:600; margin-bottom: 5px; font-size:13px;">Hành động</label>
                        <label style="margin-right: 15px; font-size:13px;"><input type="radio" name="lx_adjust_type" value="add" checked /> Cộng tiền</label>
                        <label style="font-size:13px;"><input type="radio" name="lx_adjust_type" value="deduct" /> Trừ tiền</label>
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <label for="lx-adjust-amount" style="display:block; font-weight:600; margin-bottom: 5px; font-size:13px;">Số tiền (đ)</label>
                        <input type="number" id="lx-adjust-amount" min="1" step="any" placeholder="Ví dụ: 50000" style="width:100%; padding:6px 10px; border:1px solid #ddd; border-radius:4px; font-size:13px; background:#fff; color:#1d2327;" required />
                        
                        <div class="lx-amount-suggestions" style="margin-top: 8px; display: flex; flex-wrap: wrap; gap: 6px;">
                            <button type="button" class="lx-amount-suggest-btn" data-amount="10000">10k</button>
                            <button type="button" class="lx-amount-suggest-btn" data-amount="20000">20k</button>
                            <button type="button" class="lx-amount-suggest-btn" data-amount="50000">50k</button>
                            <button type="button" class="lx-amount-suggest-btn" data-amount="100000">100k</button>
                            <button type="button" class="lx-amount-suggest-btn" data-amount="200000">200k</button>
                            <button type="button" class="lx-amount-suggest-btn" data-amount="500000">500k</button>
                            <button type="button" class="lx-amount-suggest-btn" data-amount="1000000">1M</button>
                            <button type="button" class="lx-amount-suggest-btn" data-amount="2000000">2M</button>
                            <button type="button" class="lx-amount-suggest-btn" data-amount="5000000">5M</button>
                        </div>
                    </div>
                    
                    <div style="margin-bottom: 20px;">
                        <label for="lx-adjust-note" style="display:block; font-weight:600; margin-bottom: 5px; font-size:13px;">Lý do / Ghi chú</label>
                        <textarea id="lx-adjust-note" placeholder="Nhập lý do điều chỉnh..." style="width:100%; height:60px; padding:6px 10px; border:1px solid #ddd; border-radius:4px; font-size:13px; background:#fff; color:#1d2327;" required></textarea>
                    </div>
                    
                    <div style="text-align: right;">
                        <button type="button" id="lx-adjust-cancel-btn" class="button" style="margin-right: 8px;">Hủy</button>
                        <button type="submit" class="button button-primary">Xác nhận</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Full-screen loading overlay -->
        <div id="lx-loading-screen" style="display:none; position:fixed; z-index:999999; left:0; top:0; width:100%; height:100%; background:rgba(255,255,255,0.7); align-items:center; justify-content:center; flex-direction:column;">
            <span class="spinner is-active" style="float:none; margin:0 0 10px 0; width:30px; height:30px; background-size:30px 30px;"></span>
            <span style="font-weight:600; color:#1d2327; font-size:14px;">Đang xử lý...</span>
        </div>

        <script type="text/javascript">
        jQuery(document).ready(function($) {
            // Unbind and rebind search actions
            $(document).off('click', '#lx-user-search-submit').on('click', '#lx-user-search-submit', function(e) {
                e.preventDefault();
                var s = $('#lx-user-search-input').val();
                loadStatsContent({ tab: 'users', s: s, paged: 1 });
            });
            
            $(document).off('keypress', '#lx-user-search-input').on('keypress', '#lx-user-search-input', function(e) {
                if (e.which == 13) {
                    e.preventDefault();
                    var s = $('#lx-user-search-input').val();
                    loadStatsContent({ tab: 'users', s: s, paged: 1 });
                }
            });

            $(document).off('click', '#lx-user-search-clear').on('click', '#lx-user-search-clear', function(e) {
                e.preventDefault();
                loadStatsContent({ tab: 'users', s: '', paged: 1 });
            });

            // Load more users
            $(document).off('click', '.lx-load-more-users-btn').on('click', '.lx-load-more-users-btn', function(e) {
                e.preventDefault();
                var $btn = $(this);
                var paged = $btn.data('paged');
                var s = $btn.data('s') || '';

                $btn.prop('disabled', true).text('Đang tải...');

                $.post(ajaxurl, {
                    action: 'lx_load_more_users',
                    paged: paged,
                    s: s
                }, function(response) {
                    if (response.success) {
                        $('.lx-users-table tbody').append(response.data.html);

                        if (response.data.has_more) {
                            $btn.prop('disabled', false).text('Xem thêm').data('paged', response.data.next_page);
                        } else {
                            $('.lx-load-more-users-container').remove();
                        }
                    } else {
                        alert('Lỗi: ' + (response.data || 'Không thể tải thêm user'));
                        $btn.prop('disabled', false).text('Xem thêm');
                    }
                });
            });

            // Quick amount selection
            $(document).off('click', '.lx-amount-suggest-btn').on('click', '.lx-amount-suggest-btn', function(e) {
                e.preventDefault();
                var amount = $(this).data('amount');
                $('#lx-adjust-amount').val(amount);
            });

            // Open Adjust Balance Modal
            $(document).off('click', '.lx-adjust-balance-btn').on('click', '.lx-adjust-balance-btn', function(e) {
                e.preventDefault();
                var userId = $(this).data('user-id');
                var username = $(this).data('username');
                var balance = $(this).data('balance-formatted');
                
                $('#lx-adjust-user-id').val(userId);
                $('#lx-adjust-username-display').text(username);
                $('#lx-adjust-balance-display').text(balance);
                $('#lx-adjust-amount').val('');
                $('#lx-adjust-note').val('');
                $('#lx-adjust-modal').css('display', 'flex');
            });

            // Close Adjust Balance Modal
            $(document).off('click', '#lx-close-adjust-modal, #lx-adjust-cancel-btn, #lx-adjust-modal').on('click', '#lx-close-adjust-modal, #lx-adjust-cancel-btn, #lx-adjust-modal', function(e) {
                if (e.target === this || $(this).attr('id') === 'lx-close-adjust-modal' || $(this).attr('id') === 'lx-adjust-cancel-btn') {
                    $('#lx-adjust-modal').hide();
                }
            });

            // Submit Adjust Balance
            $('#lx-adjust-balance-form').off('submit').on('submit', function(e) {
                e.preventDefault();
                
                var userId = $('#lx-adjust-user-id').val();
                var actionType = $('input[name="lx_adjust_type"]:checked').val();
                var amount = $('#lx-adjust-amount').val();
                var note = $('#lx-adjust-note').val();
                
                // Show loading screen
                $('#lx-loading-screen').css('display', 'flex');
                $('#lx-adjust-modal').hide();
                
                $.post(ajaxurl, {
                    action: 'lx_admin_adjust_balance',
                    user_id: userId,
                    action_type: actionType,
                    amount: amount,
                    note: note,
                    nonce: '<?php echo wp_create_nonce("lx_admin_adjust_balance_nonce"); ?>'
                }, function(response) {
                    $('#lx-loading-screen').hide();
                    if (response.success) {
                        // Show dynamic success banner
                        $('.notice-success-dynamic').remove();
                        $('.wrap > h1').after('<div class="notice notice-success is-dismissible notice-success-dynamic" style="margin-top: 15px;"><p>Điều chỉnh số dư ví thành công.</p></div>');
                        
                        // Update balance in table row and button data attributes
                        var $row = $('#lx-user-row-' + userId);
                        $row.find('.lx-user-balance-col').html(response.data.balance_formatted);
                        var $btn = $row.find('.lx-adjust-balance-btn');
                        $btn.data('balance-formatted', stripHtml(response.data.balance_formatted));
                    } else {
                        alert('Lỗi: ' + (response.data || 'Không thể điều chỉnh số dư ví'));
                    }
                });
            });

            function stripHtml(html) {
               var tmp = document.createElement("DIV");
               tmp.innerHTML = html;
               return tmp.textContent || tmp.innerText || "";
            }
        });
        </script>
        <?php
    }

    public static function ajax_admin_adjust_balance() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( 'Permission denied' );
        }

        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( $_POST['nonce'] ) : '';
        if ( ! wp_verify_nonce( $nonce, 'lx_admin_adjust_balance_nonce' ) ) {
            wp_send_json_error( 'Security check failed' );
        }

        $user_id = isset( $_POST['user_id'] ) ? intval( $_POST['user_id'] ) : 0;
        $action_type = isset( $_POST['action_type'] ) ? sanitize_text_field( $_POST['action_type'] ) : '';
        $amount = isset( $_POST['amount'] ) ? floatval( $_POST['amount'] ) : 0;
        $note = isset( $_POST['note'] ) ? sanitize_text_field( $_POST['note'] ) : '';

        if ( ! in_array( $action_type, array( 'add', 'deduct' ) ) || $amount <= 0 || ! $user_id ) {
            wp_send_json_error( 'Dữ liệu không hợp lệ.' );
        }

        $adjusted = LX_Wallet_Core::adjust_funds_admin( $user_id, $amount, $action_type, $note );

        if ( $adjusted ) {
            $new_balance = LX_Wallet_Core::get_balance( $user_id );
            wp_send_json_success( array(
                'balance_formatted' => wc_price( $new_balance )
            ) );
        } else {
            $err_msg = ( $action_type === 'deduct' ) ? 'Số dư ví của user không đủ để trừ.' : 'Không thể điều chỉnh số dư.';
            wp_send_json_error( $err_msg );
        }
    }

    public static function ajax_load_more_users() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( 'Permission denied' );
        }

        $paged = isset( $_POST['paged'] ) ? max( 1, intval( $_POST['paged'] ) ) : 1;
        $s = isset( $_POST['s'] ) ? sanitize_text_field( $_POST['s'] ) : '';
        $per_page = 20;

        $args = array(
            'number' => $per_page,
            'paged'  => $paged,
        );

        if ( ! empty( $s ) ) {
            $args['search'] = '*' . esc_attr( $s ) . '*';
            $args['search_columns'] = array( 'user_login', 'user_email', 'user_nicename', 'display_name' );
        } else {
            $args['orderby'] = 'ID';
            $args['order']   = 'DESC';
        }

        $user_query = new WP_User_Query( $args );
        $users = $user_query->get_results();
        $total_users = $user_query->get_total();
        $total_pages = ceil( $total_users / $per_page );

        $html = '';
        if ( ! empty($users) ) {
            foreach ( $users as $user ) {
                $user_id = $user->ID;
                $username = $user->user_login;
                $display_name = $user->display_name;
                $email = $user->user_email;
                $phone = get_user_meta( $user_id, 'billing_phone', true );
                if ( empty($phone) ) {
                    $phone = 'Chưa thiết lập';
                }
                
                $balance = LX_Wallet_Core::get_balance( $user_id );
                $balance_formatted = wc_price($balance);

                $html .= '<tr id="lx-user-row-' . $user_id . '">';
                $html .= '<td style="display:flex; align-items:center; gap:10px;">';
                $html .= get_avatar( $user_id, 32, '', '', array( 'class' => 'lx-user-avatar' ) );
                $html .= '<div>';
                $html .= '<strong>' . $display_name . '</strong><br/>';
                $html .= '<span class="description">@' . $username . '</span>';
                $html .= '</div>';
                $html .= '</td>';
                $html .= '<td><a href="mailto:' . esc_attr($email) . '">' . $email . '</a></td>';
                $html .= '<td>' . $phone . '</td>';
                $html .= '<td class="lx-user-balance-col" style="font-weight:bold; color:#00a32a;">' . $balance_formatted . '</td>';
                $html .= '<td>';
                $html .= '<button type="button" class="button button-small lx-adjust-balance-btn" data-user-id="' . $user_id . '" data-username="' . esc_attr($display_name . ' (@' . $username . ')') . '" data-balance-formatted="' . htmlspecialchars( LX_Wallet_Core::format_plain_price( $balance ), ENT_QUOTES, 'UTF-8' ) . '" style="background:#007cba; color:#fff; border-color:#007cba;">' . __('Điều chỉnh số dư', 'lx-landing') . '</button>';
                $html .= '</td>';
                $html .= '</tr>';
            }
        }

        wp_send_json_success( array(
            'html' => $html,
            'has_more' => $total_pages > $paged,
            'next_page' => $paged + 1
        ) );
    }
}

// ==========================================
// 6. MODULE INITIALIZATION
// ==========================================
function lx_wallet_init() {
    // Only load if WooCommerce is active
    if ( class_exists( 'WooCommerce' ) ) {
        // Create DB table if not exists (runs once)
        if ( ! get_option( 'lx_wallet_db_installed' ) ) {
            LX_Wallet_DB::create_tables();
            update_option( 'lx_wallet_db_installed', LX_WALLET_VERSION );
        }

        LX_Wallet_Frontend::init();
        if ( is_admin() ) {
            LX_Wallet_Admin::init();
        }
        LX_Wallet_Gateway::init();

        // Exclude wallet deposit and withdrawal orders from customer total spent
        add_filter( 'woocommerce_customer_get_total_spent', 'lx_filter_customer_total_spent', 10, 2 );
    }
}
// Hook early to ensure WC is loaded but we catch everything needed
add_action( 'init', 'lx_wallet_init', 5 );

/**
 * Filter customer total spent to exclude wallet deposits and withdrawals.
 */
function lx_filter_customer_total_spent( $total_spent, $customer ) {
    $user_id = $customer->get_id();
    if ( ! $user_id ) {
        return $total_spent;
    }
    
    $orders = wc_get_orders( array(
        'customer'   => $user_id,
        'status'     => array( 'completed' ),
        'limit'      => -1,
        'meta_query' => array(
            'relation' => 'AND',
            array(
                'key'     => '_is_wallet_deposit',
                'compare' => 'NOT EXISTS'
            ),
            array(
                'key'     => '_is_wallet_withdrawal',
                'compare' => 'NOT EXISTS'
            )
        )
    ) );
    
    $total = 0;
    foreach ( $orders as $order ) {
        $total += $order->get_total();
    }
    
    return $total;
}
