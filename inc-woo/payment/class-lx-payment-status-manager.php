<?php
/**
 * LX Kit Pro — Centralized Payment Status Manager & Method Classifier
 *
 * Single source of truth for all standardized online payment statuses,
 * valid transition rules, and payment_type/payment_method classification.
 * PHP 7.4+ compatible.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Payment_Status_Manager
{
    const STATUS_INITIATED          = 'initiated';
    const STATUS_PENDING            = 'pending';
    const STATUS_PROCESSING         = 'processing';
    const STATUS_PAID               = 'paid';
    const STATUS_FAILED             = 'failed';
    const STATUS_CANCELLED          = 'cancelled';
    const STATUS_EXPIRED            = 'expired';
    const STATUS_REFUNDED           = 'refunded';
    const STATUS_PARTIALLY_REFUNDED = 'partially_refunded';

    const TYPE_ONLINE  = 'online';
    const TYPE_COD     = 'cod';
    const TYPE_OFFLINE = 'offline';

    const EVENT_PAYMENT        = 'payment';
    const EVENT_STATUS_UPDATE  = 'status_update';
    const EVENT_REFUND         = 'refund';
    const EVENT_PARTIAL_REFUND = 'partial_refund';

    const SOURCE_WEBHOOK       = 'webhook';
    const SOURCE_CALLBACK      = 'callback';
    const SOURCE_VERIFIED_MOCK = 'verified_mock';
    const SOURCE_ADMIN         = 'admin_verified';
    const SOURCE_REDIRECT      = 'redirect';
    const SOURCE_BROWSER       = 'browser';
    const SOURCE_SYSTEM        = 'system';

    /**
     * Full catalog of standardized payment statuses.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_statuses()
    {
        return array(
            self::STATUS_INITIATED => array(
                'code'          => self::STATUS_INITIATED,
                'label'         => self::translate('Khởi tạo giao dịch'),
                'description'   => self::translate('Giao dịch vừa được tạo nội bộ, chưa gửi hoặc chưa chờ khách thanh toán.'),
                'badge_color'   => '#64748b',
                'is_terminal'   => false,
                'is_paid'       => false,
                'is_refundable' => false,
            ),
            self::STATUS_PENDING => array(
                'code'          => self::STATUS_PENDING,
                'label'         => self::translate('Chờ thanh toán'),
                'description'   => self::translate('Đã khởi tạo phiên thanh toán ở cổng, đang chờ khách hàng hoàn tất.'),
                'badge_color'   => '#d97706',
                'is_terminal'   => false,
                'is_paid'       => false,
                'is_refundable' => false,
            ),
            self::STATUS_PROCESSING => array(
                'code'          => self::STATUS_PROCESSING,
                'label'         => self::translate('Đang xử lý giao dịch'),
                'description'   => self::translate('Cổng thanh toán đã tiếp nhận và đang xử lý xác nhận giao dịch.'),
                'badge_color'   => '#2563eb',
                'is_terminal'   => false,
                'is_paid'       => false,
                'is_refundable' => false,
            ),
            self::STATUS_PAID => array(
                'code'          => self::STATUS_PAID,
                'label'         => self::translate('Đã thanh toán thành công'),
                'description'   => self::translate('Giao dịch đã được cổng xác thực thanh toán thành công.'),
                'badge_color'   => '#16a34a',
                'is_terminal'   => false,
                'is_paid'       => true,
                'is_refundable' => true,
            ),
            self::STATUS_FAILED => array(
                'code'          => self::STATUS_FAILED,
                'label'         => self::translate('Thanh toán thất bại'),
                'description'   => self::translate('Giao dịch bị từ chối hoặc lỗi trong quá trình thanh toán.'),
                'badge_color'   => '#dc2626',
                'is_terminal'   => true,
                'is_paid'       => false,
                'is_refundable' => false,
            ),
            self::STATUS_CANCELLED => array(
                'code'          => self::STATUS_CANCELLED,
                'label'         => self::translate('Giao dịch bị hủy'),
                'description'   => self::translate('Khách hàng hoặc hệ thống đã hủy phiên thanh toán.'),
                'badge_color'   => '#6b7280',
                'is_terminal'   => true,
                'is_paid'       => false,
                'is_refundable' => false,
            ),
            self::STATUS_EXPIRED => array(
                'code'          => self::STATUS_EXPIRED,
                'label'         => self::translate('Giao dịch hết hạn'),
                'description'   => self::translate('Phiên thanh toán đã quá thời hạn cho phép.'),
                'badge_color'   => '#9ca3af',
                'is_terminal'   => true,
                'is_paid'       => false,
                'is_refundable' => false,
            ),
            self::STATUS_REFUNDED => array(
                'code'          => self::STATUS_REFUNDED,
                'label'         => self::translate('Đã hoàn tiền'),
                'description'   => self::translate('Toàn bộ số tiền của giao dịch đã được hoàn trả.'),
                'badge_color'   => '#7c3aed',
                'is_terminal'   => true,
                'is_paid'       => false,
                'is_refundable' => false,
            ),
            self::STATUS_PARTIALLY_REFUNDED => array(
                'code'          => self::STATUS_PARTIALLY_REFUNDED,
                'label'         => self::translate('Hoàn tiền một phần'),
                'description'   => self::translate('Một phần số tiền của giao dịch đã được hoàn trả.'),
                'badge_color'   => '#9333ea',
                'is_terminal'   => false,
                'is_paid'       => true,
                'is_refundable' => true,
            ),
        );
    }

    /**
     * List of canonical status codes.
     *
     * @return string[]
     */
    public static function get_status_codes()
    {
        return array_keys(self::get_statuses());
    }

    /**
     * List of valid payment types.
     *
     * @return string[]
     */
    public static function get_payment_types()
    {
        return array(
            self::TYPE_ONLINE,
            self::TYPE_COD,
            self::TYPE_OFFLINE,
        );
    }

    /**
     * Check whether a status code belongs to the canonical set.
     *
     * @param mixed $status
     * @return bool
     */
    public static function is_valid($status)
    {
        if (!is_string($status)) {
            return false;
        }
        $normalized = strtolower(trim($status));
        $statuses   = self::get_statuses();
        return isset($statuses[$normalized]);
    }

    /**
     * Strictly normalize a canonical status code (does NOT accept gateway names or payment methods).
     *
     * @param mixed $status
     * @return string|null
     */
    public static function normalize($status)
    {
        if (!is_string($status)) {
            return null;
        }
        $normalized = strtolower(trim($status));
        return self::is_valid($normalized) ? $normalized : null;
    }

    /**
     * Human-readable Vietnamese label for a canonical status.
     *
     * @param string $status
     * @return string
     */
    public static function get_label($status)
    {
        $code     = self::normalize($status);
        $statuses = self::get_statuses();
        if ($code === null || !isset($statuses[$code])) {
            return self::translate('Không xác định');
        }
        return (string) $statuses[$code]['label'];
    }

    /**
     * Color hex for UI badges.
     *
     * @param string $status
     * @return string
     */
    public static function get_badge_color($status)
    {
        $code     = self::normalize($status);
        $statuses = self::get_statuses();
        if ($code === null || !isset($statuses[$code])) {
            return '#64748b';
        }
        return (string) $statuses[$code]['badge_color'];
    }

    /**
     * Whether a status counts as settled/paid (paid or partially_refunded).
     *
     * @param string $status
     * @return bool
     */
    public static function is_paid_status($status)
    {
        $code     = self::normalize($status);
        $statuses = self::get_statuses();
        return $code !== null && !empty($statuses[$code]['is_paid']);
    }

    /**
     * Whether a status represents a payment that can still receive refunds.
     *
     * @param string $status
     * @return bool
     */
    public static function is_refundable_status($status)
    {
        $code     = self::normalize($status);
        $statuses = self::get_statuses();
        return $code !== null && !empty($statuses[$code]['is_refundable']);
    }

    /**
     * Whether a status is considered a settled history entry for identifying paid transactions.
     *
     * @param string $status
     * @return bool
     */
    public static function is_settled_history_status($status)
    {
        return in_array(
            self::normalize($status),
            array(self::STATUS_PAID, self::STATUS_PARTIALLY_REFUNDED, self::STATUS_REFUNDED),
            true
        );
    }

    /**
     * Standard transition matrix (without special recovery overrides).
     *
     * @return array<string, string[]>
     */
    public static function get_transition_map()
    {
        return array(
            self::STATUS_INITIATED => array(
                self::STATUS_PENDING,
                self::STATUS_PROCESSING,
                self::STATUS_PAID,
                self::STATUS_FAILED,
                self::STATUS_CANCELLED,
                self::STATUS_EXPIRED,
            ),
            self::STATUS_PENDING => array(
                self::STATUS_PROCESSING,
                self::STATUS_PAID,
                self::STATUS_FAILED,
                self::STATUS_CANCELLED,
                self::STATUS_EXPIRED,
            ),
            self::STATUS_PROCESSING => array(
                self::STATUS_PAID,
                self::STATUS_FAILED,
                self::STATUS_CANCELLED,
                self::STATUS_EXPIRED,
            ),
            self::STATUS_PAID => array(
                self::STATUS_PARTIALLY_REFUNDED,
                self::STATUS_REFUNDED,
            ),
            self::STATUS_PARTIALLY_REFUNDED => array(
                self::STATUS_PARTIALLY_REFUNDED,
                self::STATUS_REFUNDED,
            ),
            self::STATUS_FAILED => array(),
            self::STATUS_CANCELLED => array(),
            self::STATUS_EXPIRED => array(),
            self::STATUS_REFUNDED => array(),
        );
    }

    /**
     * Get allowed standard target statuses from a given status.
     *
     * @param string $from_status
     * @return string[]
     */
    public static function get_allowed_transitions($from_status)
    {
        $from = self::normalize($from_status);
        $map  = self::get_transition_map();
        if ($from === null || !isset($map[$from])) {
            return array();
        }
        return $map[$from];
    }

    /**
     * Validate a status transition against all business rules in Section 7.
     *
     * Supported $context keys:
     * - verified (bool): whether the event passed signature/backend verification.
     * - source (string): webhook|callback|verified_mock|admin_verified|redirect|browser|system.
     * - event_type (string): payment|status_update|refund|partial_refund.
     * - is_new_payment_event (bool): explicit newly verified gateway payment event (for late recovery).
     * - event_id (string): unique event identifier from gateway.
     *
     * @param string $from_status
     * @param string $to_status
     * @param array  $context
     * @return array{allowed: bool, code: string, message: string}
     */
    public static function evaluate_transition($from_status, $to_status, array $context = array())
    {
        $from = self::normalize($from_status);
        $to   = self::normalize($to_status);

        if ($from === null) {
            return array(
                'allowed' => false,
                'code'    => 'invalid_from_status',
                'message' => sprintf(self::translate('Trạng thái hiện tại không hợp lệ: %s'), (string) $from_status),
            );
        }

        if ($to === null) {
            return array(
                'allowed' => false,
                'code'    => 'invalid_to_status',
                'message' => sprintf(self::translate('Trạng thái đích không hợp lệ: %s'), (string) $to_status),
            );
        }

        $source               = isset($context['source']) ? strtolower(trim((string) $context['source'])) : self::SOURCE_SYSTEM;
        $verified             = !empty($context['verified']);
        $event_type           = isset($context['event_type']) ? strtolower(trim((string) $context['event_type'])) : self::EVENT_STATUS_UPDATE;
        $is_new_payment_event = !empty($context['is_new_payment_event']);
        $event_id             = isset($context['event_id']) ? trim((string) $context['event_id']) : '';

        $is_browser_source = in_array($source, array(self::SOURCE_REDIRECT, self::SOURCE_BROWSER), true);
        $is_trusted_source = in_array(
            $source,
            array(self::SOURCE_WEBHOOK, self::SOURCE_CALLBACK, self::SOURCE_VERIFIED_MOCK, self::SOURCE_ADMIN),
            true
        );

        // Rule: Browser redirect can NEVER confirm paid or refund statuses.
        if ($is_browser_source && in_array($to, array(self::STATUS_PAID, self::STATUS_REFUNDED, self::STATUS_PARTIALLY_REFUNDED), true)) {
            return array(
                'allowed' => false,
                'code'    => 'redirect_cannot_confirm_payment',
                'message' => self::translate('Không được xác nhận thanh toán hoặc hoàn tiền từ trang redirect của trình duyệt.'),
            );
        }

        // Rule: Idempotent same-status check (except repeated partial refunds).
        if ($from === $to) {
            if ($from === self::STATUS_PARTIALLY_REFUNDED && in_array($event_type, array(self::EVENT_PARTIAL_REFUND, self::EVENT_REFUND), true)) {
                if (!$verified || !$is_trusted_source) {
                    return array(
                        'allowed' => false,
                        'code'    => 'unverified_refund_event',
                        'message' => self::translate('Sự kiện hoàn tiền một phần phải được xác thực.'),
                    );
                }
                return array(
                    'allowed' => true,
                    'code'    => 'ok',
                    'message' => self::translate('Cho phép ghi nhận hoàn tiền một phần bổ sung.'),
                );
            }

            return array(
                'allowed' => false,
                'code'    => 'same_status',
                'message' => sprintf(self::translate('Giao dịch đã ở trạng thái %s.'), $from),
            );
        }

        // Rule: Paid can NEVER revert to initiated/pending/processing/failed/cancelled/expired.
        if (
            in_array($from, array(self::STATUS_PAID, self::STATUS_PARTIALLY_REFUNDED), true)
            && !in_array($to, array(self::STATUS_PARTIALLY_REFUNDED, self::STATUS_REFUNDED), true)
        ) {
            return array(
                'allowed' => false,
                'code'    => 'cannot_revert_paid',
                'message' => sprintf(self::translate('Không thể chuyển trạng thái từ %s ngược về %s.'), $from, $to),
            );
        }

        // Rule: Paid transition ALWAYS requires a verified trusted backend source.
        if ($to === self::STATUS_PAID && (!$verified || !$is_trusted_source)) {
            return array(
                'allowed' => false,
                'code'    => 'unverified_paid_event',
                'message' => self::translate('Chỉ xác nhận paid khi kết quả giao dịch đã được xác thực từ nguồn tin cậy.'),
            );
        }

        // Rule: Refund transitions ALWAYS require a dedicated verified refund event.
        if (in_array($to, array(self::STATUS_REFUNDED, self::STATUS_PARTIALLY_REFUNDED), true)) {
            if (!in_array($event_type, array(self::EVENT_REFUND, self::EVENT_PARTIAL_REFUND), true)) {
                return array(
                    'allowed' => false,
                    'code'    => 'refund_requires_event',
                    'message' => self::translate('Hoàn tiền phải được ghi nhận bằng sự kiện hoàn tiền riêng.'),
                );
            }
            if (!$verified || !$is_trusted_source) {
                return array(
                    'allowed' => false,
                    'code'    => 'unverified_refund_event',
                    'message' => self::translate('Sự kiện hoàn tiền phải được xác thực.'),
                );
            }
        }

        // Rule: failed/cancelled/expired -> paid ONLY allowed with a brand-new verified payment event.
        if (
            in_array($from, array(self::STATUS_FAILED, self::STATUS_CANCELLED, self::STATUS_EXPIRED), true)
            && $to === self::STATUS_PAID
        ) {
            if ($verified && $is_trusted_source && $is_new_payment_event && $event_id !== '') {
                return array(
                    'allowed' => true,
                    'code'    => 'ok_new_payment_event',
                    'message' => self::translate('Cho phép chuyển sang paid từ sự kiện thanh toán hợp lệ mới.'),
                );
            }

            return array(
                'allowed' => false,
                'code'    => 'terminal_requires_new_payment_event',
                'message' => sprintf(
                    self::translate('Không cho phép giao dịch %s tự động chuyển thành paid nếu không có sự kiện thanh toán hợp lệ mới.'),
                    $from
                ),
            );
        }

        $allowed = self::get_allowed_transitions($from);
        if (!in_array($to, $allowed, true)) {
            return array(
                'allowed' => false,
                'code'    => 'transition_not_allowed',
                'message' => sprintf(self::translate('Không thể chuyển trạng thái từ %s sang %s.'), $from, $to),
            );
        }

        return array(
            'allowed' => true,
            'code'    => 'ok',
            'message' => self::translate('Chuyển trạng thái hợp lệ.'),
        );
    }

    /**
     * Boolean shortcut for evaluate_transition().
     *
     * @param string $from_status
     * @param string $to_status
     * @param array  $context
     * @return bool
     */
    public static function can_transition($from_status, $to_status, array $context = array())
    {
        $result = self::evaluate_transition($from_status, $to_status, $context);
        return !empty($result['allowed']);
    }

    /**
     * Classify a payment_method into payment_type: online, cod, or offline.
     * Ensures COD and offline methods are never confused with online gateways.
     *
     * @param string $payment_method
     * @param array  $registered_online_gateways Optional list of gateway IDs registered as online adapters.
     * @return string
     */
    public static function classify_payment_type($payment_method, array $registered_online_gateways = array())
    {
        $method = strtolower(trim((string) $payment_method));
        if ($method === '') {
            return self::TYPE_OFFLINE;
        }

        $default_map = array(
            // COD
            'cod'           => self::TYPE_COD,
            'cash_on_delivery' => self::TYPE_COD,

            // Offline
            'bacs'          => self::TYPE_OFFLINE,
            'cheque'        => self::TYPE_OFFLINE,
            'bank_transfer' => self::TYPE_OFFLINE,
            'offline'       => self::TYPE_OFFLINE,
            'cash'          => self::TYPE_OFFLINE,
            'vietqr_bank'   => self::TYPE_OFFLINE,

            // Online gateways
            'vnpay'         => self::TYPE_ONLINE,
            'momo'          => self::TYPE_ONLINE,
            'zalopay'       => self::TYPE_ONLINE,
            'stripe'        => self::TYPE_ONLINE,
            'mock'          => self::TYPE_ONLINE,
            'lx_wallet'     => self::TYPE_ONLINE,
            'onepay'        => self::TYPE_ONLINE,
            'paypal'        => self::TYPE_ONLINE,
            'payos'         => self::TYPE_ONLINE,
            'sepay'         => self::TYPE_ONLINE,
        );

        foreach ($registered_online_gateways as $gw_id => $gw_type) {
            if (is_int($gw_id)) {
                $id   = strtolower(trim((string) $gw_type));
                $type = self::TYPE_ONLINE;
            } else {
                $id   = strtolower(trim((string) $gw_id));
                $type = strtolower(trim((string) $gw_type));
            }
            if ($id !== '' && in_array($type, self::get_payment_types(), true)) {
                $default_map[$id] = $type;
            }
        }

        if (function_exists('apply_filters')) {
            $default_map = apply_filters('lx_payment_method_type_map', $default_map, $method);
        }

        if (isset($default_map[$method]) && in_array($default_map[$method], self::get_payment_types(), true)) {
            return $default_map[$method];
        }

        return self::TYPE_OFFLINE;
    }

    /**
     * Build a structured payment descriptor ensuring payment_type, payment_method,
     * and payment_status are strictly separated.
     *
     * @param string $payment_method
     * @param string $payment_status
     * @param string $payment_type Optional explicit type; auto-classified if empty.
     * @return array{payment_type: string, payment_method: string, payment_status: string}
     */
    public static function build_descriptor($payment_method, $payment_status, $payment_type = '')
    {
        $method = strtolower(trim((string) $payment_method));
        $status = self::normalize($payment_status);

        if ($status === null) {
            throw new InvalidArgumentException(
                sprintf('Invalid canonical payment_status: %s. Do not use payment_method as payment_status.', (string) $payment_status)
            );
        }

        $type = strtolower(trim((string) $payment_type));
        if (!in_array($type, self::get_payment_types(), true)) {
            $type = self::classify_payment_type($method);
        }

        return array(
            'payment_type'   => $type,
            'payment_method' => $method,
            'payment_status' => $status,
        );
    }

    /**
     * Translation helper safe for standalone CLI tests without WordPress loaded.
     *
     * @param string $text
     * @return string
     */
    private static function translate($text)
    {
        if (function_exists('__')) {
            return __($text, 'lx-landing');
        }
        return $text;
    }
}
