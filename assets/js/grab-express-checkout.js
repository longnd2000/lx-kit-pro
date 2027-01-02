/**
 * LX Kit Pro — GrabExpress Checkout Script
 *
 * 1. Tự động tính lại phí ship khi chọn Tỉnh -> Xã/Phường -> Địa chỉ.
 * 2. Điều khiển khung giờ Sáng (8h-11h) / Chiều (14h-17h) và Ngày giao hàng theo thời gian thực.
 */
(function ($) {
    'use strict';

    var cfg = (window.lxGrabCheckoutData && window.lxGrabCheckoutData.schedule) || null;
    var i18n = (window.lxGrabCheckoutData && window.lxGrabCheckoutData.i18n) || {};
    var clientLoadedTs = Date.now();

    var addressTimer = null;
    var triggerTimer = null;

    function triggerCheckoutUpdate(delayMs) {
        if (triggerTimer) {
            clearTimeout(triggerTimer);
        }
        triggerTimer = setTimeout(function () {
            $(document.body).trigger('update_checkout');
        }, delayMs || 80);
    }

    function getServerSyncedNowDate() {
        if (!cfg || !cfg.serverNowTs) {
            return new Date();
        }
        var elapsedMs = Date.now() - clientLoadedTs;
        return new Date((cfg.serverNowTs * 1000) + elapsedMs);
    }

    function formatYmdFromDate(dt) {
        // Lưu ý: Dùng chênh lệch từ serverNowTs + todayYmd để khớp chính xác timezone của WordPress
        if (!cfg || !cfg.todayYmd || !cfg.serverNowTs) {
            var y = dt.getFullYear();
            var m = String(dt.getMonth() + 1).padStart(2, '0');
            var d = String(dt.getDate()).padStart(2, '0');
            return y + '-' + m + '-' + d;
        }
        return cfg.todayYmd;
    }

    function hhmmToMinutes(hhmm) {
        var parts = String(hhmm || '').split(':');
        if (parts.length < 2) return 0;
        return (parseInt(parts[0], 10) * 60) + parseInt(parts[1], 10);
    }

    /**
     * Tính trạng thái quá giờ sáng / quá giờ chiều dựa theo đồng hồ đồng bộ timezone của WordPress server.
     */
    function getRealtimeCutoffs() {
        if (!cfg || typeof cfg.serverMinutes !== 'number') {
            var now = getServerSyncedNowDate();
            var mins = now.getHours() * 60 + now.getMinutes();
            return {
                todayYmd: formatYmdFromDate(now),
                pastMorning: mins >= 11 * 60,
                pastAfternoon: mins >= 17 * 60
            };
        }

        var elapsedSec = Math.max(0, Math.floor((Date.now() - clientLoadedTs) / 1000));
        var totalSeconds = (cfg.serverMinutes * 60) + (cfg.serverSeconds || 0) + elapsedSec;
        var currentDayMinutes = Math.floor(totalSeconds / 60);
        var morningEndMin = hhmmToMinutes(cfg.morningEnd || '11:00');
        var afternoonEndMin = hhmmToMinutes(cfg.afternoonEnd || '17:00');

        return {
            todayYmd: cfg.todayYmd,
            pastMorning: !!cfg.pastMorning || currentDayMinutes >= morningEndMin,
            pastAfternoon: !!cfg.pastAfternoon || currentDayMinutes >= afternoonEndMin
        };
    }

    function addDaysYmd(ymd, days) {
        var p = String(ymd || '').split('-');
        if (p.length !== 3) return ymd;
        var dt = new Date(Date.UTC(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10) + days));
        var y = dt.getUTCFullYear();
        var m = String(dt.getUTCMonth() + 1).padStart(2, '0');
        var d = String(dt.getUTCDate()).padStart(2, '0');
        return y + '-' + m + '-' + d;
    }

    function renderSlotsForSelectedDate() {
        if (!cfg) return;

        var $dateInput = $('#lx_grab_delivery_date');
        var $pillsWrap = $('#lx_grab_slot_pills');
        var $notice = $('#lx-grab-schedule-notice');
        if (!$dateInput.length || !$pillsWrap.length) return;

        var rt = getRealtimeCutoffs();
        var minDate = rt.pastAfternoon ? addDaysYmd(rt.todayYmd, 1) : rt.todayYmd;
        var maxOffset = Math.max(0, (cfg.advanceDays || 2) - 1);
        var maxDate = $dateInput.attr('max') || addDaysYmd(minDate, maxOffset);

        $dateInput.attr('min', minDate);
        if (maxDate < minDate) {
            maxDate = addDaysYmd(minDate, maxOffset);
            $dateInput.attr('max', maxDate);
        }

        var selectedDate = $dateInput.val() || '';
        if (!selectedDate || selectedDate < minDate) {
            selectedDate = minDate;
            $dateInput.val(selectedDate);
        } else if (maxDate && selectedDate > maxDate) {
            selectedDate = maxDate;
            $dateInput.val(selectedDate);
        }

        var isToday = (selectedDate === rt.todayYmd);
        var hideMorning = isToday && rt.pastMorning;
        var prevSlot = $pillsWrap.find('input[name="lx_grab_delivery_slot"]:checked').val() || '';

        var slotsToShow = [];
        if (!hideMorning) {
            slotsToShow.push({
                key: 'morning',
                label: (cfg.slotDefs && cfg.slotDefs.morning && cfg.slotDefs.morning.label) || i18n.morningLabel || 'Sáng (8h - 11h)'
            });
        }
        slotsToShow.push({
            key: 'afternoon',
            label: (cfg.slotDefs && cfg.slotDefs.afternoon && cfg.slotDefs.afternoon.label) || i18n.afternoonLabel || 'Chiều (14h - 17h)'
        });

        // Kiểm tra lựa chọn hiện tại có còn trong danh sách hợp lệ không
        var validPrev = slotsToShow.some(function (s) { return s.key === prevSlot; });
        var activeSlot = validPrev ? prevSlot : (slotsToShow[0] ? slotsToShow[0].key : '');

        var html = '';
        slotsToShow.forEach(function (s) {
            var checked = (s.key === activeSlot) ? ' checked="checked"' : '';
            var cls = (s.key === activeSlot) ? ' is-active' : '';
            html += '<label class="lx-grab-slot-pill' + cls + '" data-slot="' + s.key + '">' +
                '<input type="radio" name="lx_grab_delivery_slot" value="' + s.key + '"' + checked + ' />' +
                '<span class="lx-grab-slot-text">' + $('<div/>').text(s.label).html() + '</span>' +
                '</label>';
        });
        $pillsWrap.html(html);

        if ($notice.length) {
            if (rt.pastAfternoon) {
                $notice.text(i18n.pastDayTip || 'Đã qua giờ nhận đơn trong ngày hôm nay, vui lòng chọn ngày tiếp theo.').show();
            } else if (hideMorning) {
                $notice.text(i18n.pastMorningTip || 'Đã qua khung giờ sáng hôm nay, hệ thống chỉ hiển thị khung giờ chiều.').show();
            } else {
                $notice.hide();
            }
        }
    }

    function bindAddressShippingTriggers() {
        var isShippingDiff = function () {
            return $('#ship-to-different-address-checkbox').is(':checked');
        };

        // Khi chọn Tỉnh, Quận/Huyện hoặc Xã/Phường -> tính lại phí ship ngay
        $(document.body).on('change', '#billing_state, #billing_city, #billing_lx_ward', function () {
            if (!isShippingDiff()) {
                triggerCheckoutUpdate(120);
            }
        });

        $(document.body).on('change', '#shipping_state, #shipping_city, #shipping_lx_ward', function () {
            if (isShippingDiff()) {
                triggerCheckoutUpdate(120);
            }
        });

        // Khi gõ Địa chỉ cụ thể -> debounce 700ms rồi tính lại phí ship; hoặc khi rời ô nhập (change)
        $(document.body).on('input', '#billing_address_1, #shipping_address_1', function () {
            var id = $(this).attr('id');
            if (id === 'billing_address_1' && isShippingDiff()) return;
            if (id === 'shipping_address_1' && !isShippingDiff()) return;

            if (addressTimer) clearTimeout(addressTimer);
            var val = $.trim($(this).val() || '');
            if (val.length >= 4) {
                addressTimer = setTimeout(function () {
                    triggerCheckoutUpdate(50);
                }, 700);
            }
        });

        $(document.body).on('change', '#billing_address_1, #shipping_address_1', function () {
            if (addressTimer) clearTimeout(addressTimer);
            triggerCheckoutUpdate(80);
        });

        $(document.body).on('change', '#ship-to-different-address-checkbox', function () {
            triggerCheckoutUpdate(120);
        });

        // Khi đổi phương thức thanh toán (COD vs Chuyển khoản) -> cập nhật quote nếu cần
        $(document.body).on('change', 'input[name="payment_method"]', function () {
            triggerCheckoutUpdate(100);
        });
    }

    function bindScheduleEvents() {
        $(document.body).on('change', '#lx_grab_delivery_date', function () {
            renderSlotsForSelectedDate();
        });

        $(document.body).on('change', 'input[name="lx_grab_delivery_slot"]', function () {
            var val = $(this).val();
            $('#lx_grab_slot_pills .lx-grab-slot-pill').removeClass('is-active');
            $('#lx_grab_slot_pills .lx-grab-slot-pill[data-slot="' + val + '"]').addClass('is-active');
        });
    }

    function isGrabShippingSelected() {
        var data = window.lxGrabCheckoutData || {};
        if (!data.grabEnabled) {
            return false;
        }
        var $inputs = $('input[name^="shipping_method"]');
        if (!$inputs.length) {
            return !data.ghtkEnabled;
        }
        var $checked = $inputs.filter(':checked');
        var val = '';
        if ($checked.length) {
            val = String($checked.first().val() || '');
        } else {
            val = String($inputs.first().val() || '');
        }
        return val.indexOf('lx_grab_express') === 0;
    }

    function toggleGrabScheduleBox() {
        var $box = $('#lx-grab-schedule-box');
        if (!$box.length) return;
        if (isGrabShippingSelected()) {
            $box.stop(true, true).slideDown(150);
            renderSlotsForSelectedDate();
        } else {
            $box.stop(true, true).slideUp(150);
        }
    }

    $(document).ready(function () {
        bindAddressShippingTriggers();
        bindScheduleEvents();
        toggleGrabScheduleBox();

        var didInitialWardRefresh = false;

        function maybeRefreshStaleShippingQuote() {
            if (didInitialWardRefresh) return;
            var $shipCell = $('.woocommerce-shipping-totals td');
            if (!$shipCell.length || $shipCell.find('input[name^="shipping_method"], .woocommerce-Price-amount').length) {
                return;
            }
            var diff = $('#ship-to-different-address-checkbox').is(':checked');
            var stateVal = $.trim($(diff ? '#shipping_state' : '#billing_state').val() || '');
            var cityVal = $.trim($(diff ? '#shipping_city' : '#billing_city').val() || '');
            var addrVal = $.trim($(diff ? '#shipping_address_1' : '#billing_address_1').val() || '');
            if (stateVal && cityVal && addrVal) {
                didInitialWardRefresh = true;
                triggerCheckoutUpdate(80);
            }
        }

        $(document.body).on('change', 'input[name^="shipping_method"]', function () {
            toggleGrabScheduleBox();
        });
        $(document.body).on('updated_checkout', function () {
            toggleGrabScheduleBox();
            maybeRefreshStaleShippingQuote();
        });

        // Cập nhật lại mỗi 30 giây phòng trường hợp khách mở trang qua mốc 11:00 hoặc 17:00
        setInterval(function () {
            if (isGrabShippingSelected()) {
                renderSlotsForSelectedDate();
            }
        }, 30000);
    });
})(jQuery);
