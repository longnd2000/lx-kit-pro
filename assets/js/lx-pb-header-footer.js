/**
 * LX Page Builder — Standalone Header & Footer Interactions (Vanilla JS, zero jQuery)
 *
 * - Mobile offcanvas menu (open / close / backdrop / Escape)
 * - Submenu accordion toggle inside offcanvas
 * - Header search dropdown toggle & click-outside dismiss
 * - Smooth back-to-top button
 * - Sticky header scroll shadow state
 */
(function () {
    'use strict';

    function initOffcanvas() {
        var navs = document.querySelectorAll('.lx_woo_mobile_nav');
        for (var i = 0; i < navs.length; i++) {
            (function (container) {
                var toggler = container.querySelector('.lx_menu_toggler');
                var closeBtn = container.querySelector('.lx_menu_close');
                var backdrop = container.querySelector('.lx_menu_backdrop');
                var offcanvas = container.querySelector('.lx_menu_offcanvas');

                function setOpen(open) {
                    container.classList.toggle('is-open', open);
                    if (toggler) toggler.setAttribute('aria-expanded', open ? 'true' : 'false');
                    if (offcanvas) offcanvas.setAttribute('aria-hidden', open ? 'false' : 'true');
                    document.body.style.overflow = open ? 'hidden' : '';
                }

                if (toggler) {
                    toggler.addEventListener('click', function () {
                        setOpen(!container.classList.contains('is-open'));
                    });
                }
                if (closeBtn) {
                    closeBtn.addEventListener('click', function () { setOpen(false); });
                }
                if (backdrop) {
                    backdrop.addEventListener('click', function () { setOpen(false); });
                }

                // Inject accordion toggles for submenu parents on mobile
                var parents = container.querySelectorAll('.lx_menu_offcanvas li.menu-item-has-children');
                for (var p = 0; p < parents.length; p++) {
                    (function (li) {
                        if (li.querySelector(':scope > .lx_submenu_toggle')) return;
                        var btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'lx_submenu_toggle';
                        btn.setAttribute('aria-label', 'Mở menu con');
                        btn.addEventListener('click', function (e) {
                            e.preventDefault();
                            e.stopPropagation();
                            li.classList.toggle('is-open');
                        });
                        li.appendChild(btn);
                    })(parents[p]);
                }

                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape' && container.classList.contains('is-open')) {
                        setOpen(false);
                    }
                });
            })(navs[i]);
        }
    }

    function initSearchDropdowns() {
        var toggles = document.querySelectorAll('.lx_search_toggle');
        for (var i = 0; i < toggles.length; i++) {
            (function (btn) {
                btn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    var wrap = btn.closest('.lx_woo_search_wrap');
                    if (!wrap) return;
                    var isOpen = wrap.classList.toggle('is-open');
                    btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                    if (isOpen) {
                        var input = wrap.querySelector('.search-field');
                        if (input) setTimeout(function () { input.focus(); }, 30);
                    }
                });
            })(toggles[i]);
        }
        document.addEventListener('click', function (e) {
            var opens = document.querySelectorAll('.lx_woo_search_wrap.is-open');
            for (var i = 0; i < opens.length; i++) {
                if (!opens[i].contains(e.target)) {
                    opens[i].classList.remove('is-open');
                    var t = opens[i].querySelector('.lx_search_toggle');
                    if (t) t.setAttribute('aria-expanded', 'false');
                }
            }
        });
    }

    function initBackToTop() {
        var btns = document.querySelectorAll('.lx_footer_back_to_top');
        for (var i = 0; i < btns.length; i++) {
            btns[i].addEventListener('click', function () {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        }
    }

    function initStickyHeader() {
        var headers = document.querySelectorAll('.lx_site_header.lx_sticky_header');
        if (!headers.length) return;
        function onScroll() {
            var scrolled = window.scrollY > 12;
            for (var i = 0; i < headers.length; i++) {
                headers[i].classList.toggle('is-scrolled', scrolled);
            }
        }
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
    }

    function boot() {
        initOffcanvas();
        initSearchDropdowns();
        initBackToTop();
        initStickyHeader();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
