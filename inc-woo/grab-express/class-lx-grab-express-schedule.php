<?php
/**
 * LX Kit Pro — GrabExpress Delivery Schedule & Time-Slot Rules
 *
 * Quy tắc khung giờ giao hàng:
 * - Sáng: 08:00 - 11:00
 * - Chiều: 14:00 - 17:00
 * - Quá giờ sáng (>= 11:00) trong ngày hôm nay -> ẩn lựa chọn Sáng, chỉ còn Chiều.
 * - Quá giờ chiều (>= 17:00) -> ẩn ngày hôm nay, chỉ cho chọn từ ngày tiếp theo trở đi (vẫn có cả Sáng & Chiều).
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Grab_Express_Schedule
{
    const SLOT_MORNING   = 'morning';
    const SLOT_AFTERNOON = 'afternoon';

    /**
     * Đọc cấu hình khung giờ từ options (mặc định 08:00-11:00 và 14:00-17:00).
     *
     * @return array
     */
    public static function get_settings()
    {
        $morning_start   = self::sanitize_hhmm(lx_grab_get_opt('lx_woo_grab_morning_start', '08:00'), '08:00');
        $morning_end     = self::sanitize_hhmm(lx_grab_get_opt('lx_woo_grab_morning_end', '11:00'), '11:00');
        $afternoon_start = self::sanitize_hhmm(lx_grab_get_opt('lx_woo_grab_afternoon_start', '14:00'), '14:00');
        $afternoon_end   = self::sanitize_hhmm(lx_grab_get_opt('lx_woo_grab_afternoon_end', '17:00'), '17:00');
        $advance_days    = max(1, min(7, (int) lx_grab_get_opt('lx_woo_grab_advance_days', 2)));

        return [
            'morning_start'   => $morning_start,
            'morning_end'     => $morning_end,
            'afternoon_start' => $afternoon_start,
            'afternoon_end'   => $afternoon_end,
            'advance_days'    => $advance_days,
        ];
    }

    /**
     * Chuẩn hóa chuỗi giờ HH:MM.
     */
    private static function sanitize_hhmm($val, $fallback)
    {
        $val = trim((string) $val);
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $val, $m)) {
            return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        }
        return $fallback;
    }

    /**
     * Định nghĩa 2 khung giờ chuẩn.
     *
     * @return array
     */
    public static function get_slot_definitions()
    {
        $cfg = self::get_settings();
        return [
            self::SLOT_MORNING => [
                'key'   => self::SLOT_MORNING,
                'start' => $cfg['morning_start'],
                'end'   => $cfg['morning_end'],
                'label' => sprintf(
                    __('Sáng (%s - %s)', 'lx-landing'),
                    self::format_short_hour($cfg['morning_start']),
                    self::format_short_hour($cfg['morning_end'])
                ),
            ],
            self::SLOT_AFTERNOON => [
                'key'   => self::SLOT_AFTERNOON,
                'start' => $cfg['afternoon_start'],
                'end'   => $cfg['afternoon_end'],
                'label' => sprintf(
                    __('Chiều (%s - %s)', 'lx-landing'),
                    self::format_short_hour($cfg['afternoon_start']),
                    self::format_short_hour($cfg['afternoon_end'])
                ),
            ],
        ];
    }

    /**
     * Format gọn "08:00" -> "8h" hoặc "08:30" -> "8h30".
     */
    private static function format_short_hour($hhmm)
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));
        return $m === 0 ? ($h . 'h') : sprintf('%dh%02d', $h, $m);
    }

    /**
     * Lấy thời gian hiện tại theo timezone của WordPress.
     *
     * @param DateTimeInterface|null $now
     * @return DateTimeImmutable
     */
    public static function get_now($now = null)
    {
        $tz = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('Asia/Ho_Chi_Minh');
        if ($now instanceof DateTimeImmutable) {
            return $now->setTimezone($tz);
        }
        if ($now instanceof DateTime) {
            return DateTimeImmutable::createFromMutable($now)->setTimezone($tz);
        }
        return new DateTimeImmutable('now', $tz);
    }

    /**
     * Kiểm tra hôm nay đã quá giờ chiều chưa (mặc định >= 17:00).
     *
     * @param DateTimeInterface|null $now
     * @return bool
     */
    public static function is_past_afternoon_today($now = null)
    {
        $nowDt = self::get_now($now);
        $cfg   = self::get_settings();
        $cutoff = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $nowDt->format('Y-m-d') . ' ' . $cfg['afternoon_end'] . ':00',
            $nowDt->getTimezone()
        );
        return $cutoff && $nowDt >= $cutoff;
    }

    /**
     * Kiểm tra hôm nay đã quá giờ sáng chưa (mặc định >= 11:00).
     *
     * @param DateTimeInterface|null $now
     * @return bool
     */
    public static function is_past_morning_today($now = null)
    {
        $nowDt = self::get_now($now);
        $cfg   = self::get_settings();
        $cutoff = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $nowDt->format('Y-m-d') . ' ' . $cfg['morning_end'] . ':00',
            $nowDt->getTimezone()
        );
        return $cutoff && $nowDt >= $cutoff;
    }

    /**
     * Lấy các khung giờ khả dụng cho một ngày cụ thể (Y-m-d).
     *
     * @param string                 $date_ymd
     * @param DateTimeInterface|null $now
     * @return array
     */
    public static function get_available_slots_for_date($date_ymd, $now = null)
    {
        $nowDt    = self::get_now($now);
        $todayYmd = $nowDt->format('Y-m-d');
        $defs     = self::get_slot_definitions();

        if ($date_ymd < $todayYmd) {
            return [];
        }

        if ($date_ymd === $todayYmd) {
            if (self::is_past_afternoon_today($nowDt)) {
                return [];
            }
            if (self::is_past_morning_today($nowDt)) {
                return [
                    self::SLOT_AFTERNOON => $defs[self::SLOT_AFTERNOON],
                ];
            }
        }

        return $defs;
    }

    /**
     * Lấy danh sách các ngày có thể chọn giao hàng kèm khung giờ tương ứng.
     *
     * @param DateTimeInterface|null $now
     * @return array
     */
    public static function get_available_dates($now = null)
    {
        $nowDt = self::get_now($now);
        $cfg   = self::get_settings();

        $todayYmd    = $nowDt->format('Y-m-d');
        $tomorrowYmd = $nowDt->modify('+1 day')->format('Y-m-d');
        $startOffset = self::is_past_afternoon_today($nowDt) ? 1 : 0;

        $dates = [];
        for ($i = $startOffset; $i < $startOffset + $cfg['advance_days']; $i++) {
            $dt   = $nowDt->modify('+' . $i . ' day');
            $ymd  = $dt->format('Y-m-d');
            $slots = self::get_available_slots_for_date($ymd, $nowDt);
            if (empty($slots)) {
                continue;
            }

            if ($ymd === $todayYmd) {
                $prefix = __('Hôm nay', 'lx-landing');
            } elseif ($ymd === $tomorrowYmd) {
                $prefix = __('Ngày mai', 'lx-landing');
            } else {
                $prefix = self::get_vietnamese_weekday($dt);
            }

            $dates[$ymd] = [
                'date'  => $ymd,
                'label' => sprintf('%s (%s)', $prefix, $dt->format('d/m/Y')),
                'slots' => $slots,
            ];
        }

        return $dates;
    }

    /**
     * Tên thứ tiếng Việt.
     */
    private static function get_vietnamese_weekday(DateTimeImmutable $dt)
    {
        $map = [
            '0' => __('Chủ nhật', 'lx-landing'),
            '1' => __('Thứ 2', 'lx-landing'),
            '2' => __('Thứ 3', 'lx-landing'),
            '3' => __('Thứ 4', 'lx-landing'),
            '4' => __('Thứ 5', 'lx-landing'),
            '5' => __('Thứ 6', 'lx-landing'),
            '6' => __('Thứ 7', 'lx-landing'),
        ];
        $w = $dt->format('w');
        return $map[$w] ?? $dt->format('l');
    }

    /**
     * Kiểm tra cặp (ngày, khung giờ) có hợp lệ tại thời điểm hiện tại hay không.
     *
     * @param string                 $date_ymd
     * @param string                 $slot_key
     * @param DateTimeInterface|null $now
     * @return bool
     */
    public static function is_valid_selection($date_ymd, $slot_key, $now = null)
    {
        $dates = self::get_available_dates($now);
        if (!isset($dates[$date_ymd])) {
            return false;
        }
        return isset($dates[$date_ymd]['slots'][$slot_key]);
    }

    /**
     * Tạo object `schedule` chuẩn RFC 3339 cho GrabExpress Create Delivery API.
     * Đảm bảo `pickupTimeFrom` luôn ở tương lai và nhỏ hơn `pickupTimeTo`.
     *
     * @param string                 $date_ymd
     * @param string                 $slot_key
     * @param DateTimeInterface|null $now
     * @return array|null
     */
    public static function build_grab_schedule_payload($date_ymd, $slot_key, $now = null)
    {
        $defs = self::get_slot_definitions();
        if (!isset($defs[$slot_key]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date_ymd)) {
            return null;
        }

        $nowDt = self::get_now($now);
        $tz    = $nowDt->getTimezone();
        $slot  = $defs[$slot_key];

        $from = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $date_ymd . ' ' . $slot['start'] . ':00', $tz);
        $to   = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $date_ymd . ' ' . $slot['end'] . ':00', $tz);
        if (!$from || !$to) {
            return null;
        }

        // Nếu đặt ngay trong khung giờ hiện tại đang diễn ra -> đẩy pickupTimeFrom lên now + 5 phút
        $minFuture = $nowDt->modify('+5 minutes');
        if ($from < $minFuture) {
            $from = $minFuture;
        }
        if ($from >= $to) {
            // Đã sát cuối khung giờ -> trả null để GrabExpress đặt INSTANT ngay lập tức
            return null;
        }

        return [
            'pickupTimeFrom' => $from->format(DATE_RFC3339),
            'pickupTimeTo'   => $to->format(DATE_RFC3339),
        ];
    }

    /**
     * Xuất dữ liệu lịch giao hàng cho JavaScript frontend.
     *
     * @param DateTimeInterface|null $now
     * @return array
     */
    public static function get_frontend_config($now = null)
    {
        $nowDt = self::get_now($now);
        $cfg   = self::get_settings();
        $defs  = self::get_slot_definitions();
        $dates = self::get_available_dates($nowDt);

        return [
            'serverNowTs'     => $nowDt->getTimestamp(),
            'serverMinutes'   => ((int) $nowDt->format('H') * 60) + (int) $nowDt->format('i'),
            'serverSeconds'   => (int) $nowDt->format('s'),
            'todayYmd'        => $nowDt->format('Y-m-d'),
            'morningEnd'      => $cfg['morning_end'],
            'afternoonEnd'    => $cfg['afternoon_end'],
            'advanceDays'     => $cfg['advance_days'],
            'pastMorning'     => self::is_past_morning_today($nowDt),
            'pastAfternoon'   => self::is_past_afternoon_today($nowDt),
            'slotDefs'        => $defs,
            'dates'           => array_values($dates),
        ];
    }
}
