(function($) {
            var custom_lx_floating_button_v1 = function($scope, $) {
                // ── Floating: Back to Top ──────────────────────────────────────────────
                var $backToTop = $scope.find('#lx_back_to_top');
                var $header    = $('#header, .header, header').first();

                if ($backToTop.length) {
                    $(window).on('scroll.lxBackToTop', function() {
                        var headerHeight = $header.length ? $header.outerHeight() : 300;
                        
                        if ($(this).scrollTop() > headerHeight) {
                            $backToTop.addClass('is-visible');
                        } else {
                            $backToTop.removeClass('is-visible');
                        }
                    });

                    $backToTop.on('click', function() {
                        $('html, body').animate({ scrollTop: 0 }, 500, 'swing');
                    });
                }

                // ── Floating: Contact List Toggle ─────────────────────────────────────
                var $fcToggle = $scope.find('#lx_fc_toggle');
                var $fcList   = $scope.find('#lx_fc_list');

                if ($fcToggle.length && $fcList.length) {
                    $fcToggle.on('click', function() {
                        var isOpen = $(this).attr('aria-expanded') === 'true';

                        if (isOpen) {
                            $(this).attr('aria-expanded', 'false');
                            $fcList.removeClass('is-open').attr('aria-hidden', 'true');
                            $fcList.find('.lx_fc_item').attr('tabindex', '-1');
                        } else {
                            $(this).attr('aria-expanded', 'true');
                            $fcList.addClass('is-open').attr('aria-hidden', 'false');
                            $fcList.find('.lx_fc_item').attr('tabindex', '0');
                            $fcList.find('.lx_fc_item').each(function(index) {
                                $(this).css({
                                    'animation-delay': (index * 60) + 'ms',
                                    'animation-name': 'none'
                                });
                                var el = this;
                                setTimeout(function() {
                                    $(el).css('animation-name', '');
                                }, 10);
                            });
                        }
                    });

                    $(document).on('click.lxContactList', function(e) {
                        if (!$(e.target).closest('#lx_floating_contacts').length) {
                            $fcToggle.attr('aria-expanded', 'false');
                            $fcList.removeClass('is-open').attr('aria-hidden', 'true');
                            $fcList.find('.lx_fc_item').attr('tabindex', '-1');
                        }
                    });
                }
            };

            $(function() {
                custom_lx_floating_button_v1($(document), $);
            });
        })(jQuery);