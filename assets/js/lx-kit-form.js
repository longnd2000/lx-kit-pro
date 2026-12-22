/* LX Kit Pro — Cross-theme LX Form Frontend Script */
(function ($) {
    'use strict';

    $(document).on('change', '.lx_file_upload_box input[type="file"]', function () {
        var $input = $(this);
        var $box = $input.closest('.lx_file_upload_box');
        var $text = $box.find('.lx_file_inner p');
        if (!$text.length) {
            return;
        }
        var originalText = $box.data('original-text');
        if (!originalText) {
            originalText = $text.html();
            $box.data('original-text', originalText);
        }
        if (this.files && this.files.length > 0) {
            var fileName = this.files[0].name;
            $text.html('Đã chọn: <strong style="color: #2196F3;">' + $('<div/>').text(fileName).html() + '</strong>');
            $box.addClass('has-file');
        } else {
            $text.html(originalText);
            $box.removeClass('has-file');
        }
    });

    function initLxFormCountdowns() {
        $('.lx_form_countdown_timer').not('.lx_timer_initialized').each(function () {
            var $timer = $(this);
            $timer.addClass('lx_timer_initialized');

            var minutesVal = parseFloat($timer.data('minutes'));
            if (isNaN(minutesVal) || minutesVal <= 0) {
                var endTimeStr = $timer.data('end');
                if (endTimeStr && String(endTimeStr).indexOf('-') > -1) {
                    var parts = String(endTimeStr).split(/[- :]/);
                    if (parts.length >= 6) {
                        var legacyEnd = new Date(parts[0], parts[1] - 1, parts[2], parts[3], parts[4], parts[5]).getTime();
                        var diffMs = legacyEnd - Date.now();
                        if (diffMs > 0) {
                            minutesVal = diffMs / (60 * 1000);
                        }
                    }
                }
            }
            if (isNaN(minutesVal) || minutesVal <= 0 || minutesVal > 1440) {
                minutesVal = 15;
            }

            var endTime = Date.now() + (minutesVal * 60 * 1000);
            var $days = $timer.find('.days');
            var $hours = $timer.find('.hours');
            var $minutes = $timer.find('.minutes');
            var $seconds = $timer.find('.seconds');

            function pad(n) {
                return n < 10 ? '0' + n : String(n);
            }

            function updateTimer() {
                var distance = endTime - Date.now();
                if (distance < 0) {
                    endTime = Date.now() + (minutesVal * 60 * 1000);
                    return;
                }
                var d = Math.floor(distance / (1000 * 60 * 60 * 24));
                var h = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                var m = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
                var s = Math.floor((distance % (1000 * 60)) / 1000);

                if ($days.length) $days.text(pad(d));
                if ($hours.length) $hours.text(pad(h));
                if ($minutes.length) $minutes.text(pad(m));
                if ($seconds.length) $seconds.text(pad(s));
            }

            setInterval(updateTimer, 1000);
            updateTimer();
        });
    }

    $(document).ready(function () {
        initLxFormCountdowns();
    });
})(jQuery);
