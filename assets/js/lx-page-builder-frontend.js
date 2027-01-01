/**
 * LX Page Builder — Frontend Interaction (FAQ Accordion) & Live Preview Bridge
 */
(function () {
    'use strict';

    function initAccordions(root) {
        var scope = root || document;
        var buttons = scope.querySelectorAll('[data-lx-pb-accordion] .lx-pb-faq-trigger');
        for (var i = 0; i < buttons.length; i++) {
            (function (btn) {
                if (btn.getAttribute('data-lx-pb-bound') === '1') return;
                btn.setAttribute('data-lx-pb-bound', '1');
                btn.addEventListener('click', function () {
                    var item = btn.closest('.lx-pb-faq-item');
                    var panelId = btn.getAttribute('aria-controls');
                    var panel = panelId ? document.getElementById(panelId) : null;
                    if (!item || !panel) return;
                    var expanded = btn.getAttribute('aria-expanded') === 'true';
                    btn.setAttribute('aria-expanded', expanded ? 'false' : 'true');
                    if (expanded) {
                        item.classList.remove('is-open');
                        panel.setAttribute('hidden', '');
                    } else {
                        item.classList.add('is-open');
                        panel.removeAttribute('hidden');
                    }
                });
            })(buttons[i]);
        }
    }

    initAccordions(document);

    var cfg = window.lxPbPreviewConfig || {};
    if (!cfg.isPreview) {
        return;
    }

    var expectedOrigin = window.location.origin;
    var selectedBlockId = '';

    function postToParent(payload) {
        if (!window.parent || window.parent === window) return;
        payload.source = 'lx-pb-iframe';
        window.parent.postMessage(payload, expectedOrigin);
    }

    function applySelection(blockId, shouldScroll) {
        selectedBlockId = blockId || '';
        var sections = document.querySelectorAll('#lx-pb-preview-mount .lx-pb-section');
        var target = null;
        for (var i = 0; i < sections.length; i++) {
            var isMatch = sections[i].getAttribute('data-pb-id') === selectedBlockId;
            sections[i].classList.toggle('is-pb-selected', isMatch);
            if (isMatch) {
                target = sections[i];
            }
        }
        if (target && shouldScroll) {
            var rect = target.getBoundingClientRect();
            var vh = window.innerHeight || document.documentElement.clientHeight;
            if (rect.top < 20 || rect.bottom > vh - 20) {
                target.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }
    }

    function applySettings(settings) {
        var mount = document.getElementById('lx-pb-preview-mount');
        if (!mount || !settings) return;
        var map = {
            primary_color: '--lx-pb-primary',
            accent_color: '--lx-pb-accent',
            surface_color: '--lx-pb-surface',
            text_color: '--lx-pb-text'
        };
        if (settings.use_custom_colors) {
            Object.keys(map).forEach(function (key) {
                if (typeof settings[key] === 'string' && /^#[0-9a-fA-F]{3,8}$/.test(settings[key])) {
                    mount.style.setProperty(map[key], settings[key]);
                }
            });
            if (typeof settings.border_radius === 'number' || /^\d+$/.test(String(settings.border_radius || ''))) {
                var br = Math.max(0, Math.min(28, parseInt(settings.border_radius, 10) || 8));
                mount.style.setProperty('--lx-pb-radius', br + 'px');
                mount.style.setProperty('--lx-pb-radius-btn', br + 'px');
                mount.style.setProperty('--lx-pb-radius-card', Math.min(24, br + 4) + 'px');
            }
        } else {
            Object.keys(map).forEach(function (key) {
                mount.style.removeProperty(map[key]);
            });
            mount.style.removeProperty('--lx-pb-radius');
            mount.style.removeProperty('--lx-pb-radius-btn');
            mount.style.removeProperty('--lx-pb-radius-card');
        }
        if (typeof settings.max_width === 'number' || /^\d+$/.test(String(settings.max_width || ''))) {
            var mw = Math.max(840, Math.min(1600, parseInt(settings.max_width, 10) || 1200));
            mount.style.setProperty('--lx-pb-max-w', mw + 'px');
        }
        // Google Fonts & Typography live sync
        var bodyFont = typeof settings.body_font === 'string' ? settings.body_font.trim() : '';
        var headFont = typeof settings.heading_font === 'string' ? settings.heading_font.trim() : '';
        var gfParams = [];
        var gfMap = {
            'Be Vietnam Pro': '400;500;600;700;800',
            'Inter': '400;500;600;700;800',
            'Lexend': '400;500;600;700;800',
            'Plus Jakarta Sans': '400;500;600;700;800',
            'Manrope': '400;500;600;700;800',
            'Roboto': '400;500;700',
            'Open Sans': '400;500;600;700',
            'Noto Sans': '400;500;600;700',
            'Montserrat': '400;500;600;700;800',
            'Nunito': '400;500;600;700;800',
            'Quicksand': '400;500;600;700',
            'DM Sans': '400;500;600;700',
            'Source Sans 3': '400;500;600;700',
            'Lora': '400;500;600;700',
            'Merriweather': '400;700',
            'Noto Serif': '400;600;700',
            'Playfair Display': '400;600;700'
        };
        var serifSet = { 'Lora': 1, 'Merriweather': 1, 'Noto Serif': 1, 'Playfair Display': 1 };
        var seen = {};
        [bodyFont, headFont].forEach(function (fn) {
            if (fn && gfMap[fn] && !seen[fn] && /^[A-Za-z0-9 ]+$/.test(fn)) {
                seen[fn] = 1;
                gfParams.push('family=' + encodeURIComponent(fn).replace(/%20/g, '+') + ':wght@' + gfMap[fn]);
            }
        });
        var gfLink = document.getElementById('lx-pb-google-fonts');
        if (gfParams.length) {
            var gfHref = 'https://fonts.googleapis.com/css2?' + gfParams.join('&') + '&display=swap';
            if (!gfLink) {
                gfLink = document.createElement('link');
                gfLink.id = 'lx-pb-google-fonts';
                gfLink.rel = 'stylesheet';
                document.head.appendChild(gfLink);
            }
            if (gfLink.getAttribute('href') !== gfHref) {
                gfLink.setAttribute('href', gfHref);
            }
        } else if (gfLink && gfLink.parentNode) {
            gfLink.parentNode.removeChild(gfLink);
        }
        if (bodyFont && gfMap[bodyFont]) {
            mount.style.setProperty('--lx-pb-font-sans', "'" + bodyFont + "', " + (serifSet[bodyFont] ? 'serif' : 'sans-serif'));
        } else {
            mount.style.removeProperty('--lx-pb-font-sans');
        }
        if (headFont && gfMap[headFont]) {
            mount.style.setProperty('--lx-pb-font-heading', "'" + headFont + "', " + (serifSet[headFont] ? 'serif' : 'sans-serif'));
        } else if (bodyFont && gfMap[bodyFont]) {
            mount.style.setProperty('--lx-pb-font-heading', "'" + bodyFont + "', " + (serifSet[bodyFont] ? 'serif' : 'sans-serif'));
        } else {
            mount.style.removeProperty('--lx-pb-font-heading');
        }
        var bfs = parseInt(settings.base_font_size, 10) || 0;
        if (bfs >= 13 && bfs <= 20) {
            mount.style.setProperty('--lx-pb-base-fs', bfs + 'px');
        } else {
            mount.style.removeProperty('--lx-pb-base-fs');
        }
        var hw = String(settings.heading_weight || '700');
        if (hw === '600' || hw === '700' || hw === '800') {
            mount.style.setProperty('--lx-pb-heading-fw', hw);
        } else {
            mount.style.removeProperty('--lx-pb-heading-fw');
        }
        var mode = settings.render_mode === 'content' ? 'content' : 'canvas';
        mount.classList.remove('lx-pb-root--canvas', 'lx-pb-root--content');
        mount.classList.add('lx-pb-root--' + mode);
        var mainEl = document.getElementById('lx-pb-main');
        if (mainEl) {
            mainEl.classList.remove('lx-pb-main--canvas', 'lx-pb-main--content');
            mainEl.classList.add('lx-pb-main--' + mode);
        }
        if (typeof settings.custom_css === 'string') {
            var styleTag = document.getElementById('lx-pb-custom-css');
            if (!styleTag) {
                styleTag = document.createElement('style');
                styleTag.id = 'lx-pb-custom-css';
                mount.parentNode.insertBefore(styleTag, mount);
            }
            styleTag.textContent = settings.custom_css.replace(/<\/?\s*style\b[^>]*>/gi, '');
        }
    }

    function bindCanvasEvents() {
        var mount = document.getElementById('lx-pb-preview-mount');
        if (!mount || mount.getAttribute('data-lx-pb-canvas-bound') === '1') return;
        mount.setAttribute('data-lx-pb-canvas-bound', '1');

        mount.addEventListener('click', function (e) {
            var openLibBtn = e.target.closest('[data-lx-pb-open-library]');
            if (openLibBtn) {
                e.preventDefault();
                postToParent({ type: 'open-library' });
                return;
            }

            var actBtn = e.target.closest('[data-pb-act]');
            if (actBtn) {
                e.preventDefault();
                e.stopPropagation();
                var actSec = actBtn.closest('.lx-pb-section');
                if (actSec) {
                    postToParent({
                        type: 'block-action',
                        action: actBtn.getAttribute('data-pb-act'),
                        blockId: actSec.getAttribute('data-pb-id')
                    });
                }
                return;
            }

            var section = e.target.closest('.lx-pb-section');
            if (!section) return;

            // Vẫn cho phép bấm mở FAQ Accordion khi xem trước
            if (e.target.closest('.lx-pb-faq-trigger')) {
                postToParent({
                    type: 'block-click',
                    blockId: section.getAttribute('data-pb-id')
                });
                return;
            }

            // Chặn chuyển trang khi bấm link CTA trong khung preview
            if (e.target.closest('a')) {
                e.preventDefault();
            }

            var id = section.getAttribute('data-pb-id');
            applySelection(id, false);
            postToParent({ type: 'block-click', blockId: id });
        });
    }

    function bindPreviewNavigationGuard() {
        if (document.documentElement.getAttribute('data-lx-pb-nav-guard') === '1') return;
        document.documentElement.setAttribute('data-lx-pb-nav-guard', '1');

        // Chặn tuyệt đối mọi điều hướng (Header, Footer, Menu, Woo Account/Cart, link ngoài block)
        // khi đang ở trong khung xem trước của Studio.
        document.addEventListener('click', function (e) {
            var link = e.target && e.target.closest ? e.target.closest('a') : null;
            if (!link) return;
            e.preventDefault();
            if (!e.target.closest('#lx-pb-preview-mount')) {
                e.stopPropagation();
            }
        }, true);

        document.addEventListener('auxclick', function (e) {
            var link = e.target && e.target.closest ? e.target.closest('a') : null;
            if (!link) return;
            e.preventDefault();
            e.stopPropagation();
        }, true);

        document.addEventListener('submit', function (e) {
            e.preventDefault();
            e.stopPropagation();
        }, true);

        // Ngăn JS của theme/plugin khác hoặc trình duyệt điều hướng từ Header/Footer trong khung xem trước
        var links = document.querySelectorAll('a[href]');
        for (var i = 0; i < links.length; i++) {
            var a = links[i];
            if (!a.closest('#lx-pb-preview-mount')) {
                a.setAttribute('data-lx-pb-href', a.getAttribute('href') || '');
                a.removeAttribute('href');
                a.removeAttribute('target');
            }
        }
    }

    bindPreviewNavigationGuard();
    bindCanvasEvents();

    window.addEventListener('message', function (event) {
        if (event.origin !== expectedOrigin) return;
        var msg = event.data;
        if (!msg || typeof msg !== 'object' || msg.source !== 'lx-pb-studio') return;

        var mount = document.getElementById('lx-pb-preview-mount');
        if (!mount) return;

        if (msg.type === 'render-all') {
            var y = window.scrollY;
            if (msg.settings) {
                applySettings(msg.settings);
            }
            if (typeof msg.html === 'string') {
                mount.innerHTML = msg.html;
                initAccordions(mount);
            }
            if (msg.selectedId) {
                applySelection(msg.selectedId, !!msg.scrollToSelected);
            } else if (selectedBlockId) {
                applySelection(selectedBlockId, false);
            }
            window.scrollTo({ top: y, behavior: 'instant' });
        } else if (msg.type === 'patch-block') {
            if (!msg.blockId || typeof msg.html !== 'string') return;
            var existing = mount.querySelector('.lx-pb-section[data-pb-id="' + CSS.escape(msg.blockId) + '"]');
            if (existing) {
                var tpl = document.createElement('template');
                tpl.innerHTML = msg.html.trim();
                var nextEl = tpl.content.firstElementChild;
                if (nextEl) {
                    // Giữ trạng thái FAQ đang mở nếu cùng block
                    existing.replaceWith(nextEl);
                    initAccordions(nextEl);
                    applySelection(selectedBlockId, false);
                }
            }
        } else if (msg.type === 'reorder') {
            if (!Array.isArray(msg.order)) return;
            var frag = document.createDocumentFragment();
            msg.order.forEach(function (id) {
                var el = mount.querySelector('.lx-pb-section[data-pb-id="' + CSS.escape(id) + '"]');
                if (el) frag.appendChild(el);
            });
            mount.appendChild(frag);
            applySelection(selectedBlockId, false);
        } else if (msg.type === 'toggle-hidden') {
            var targetSec = mount.querySelector('.lx-pb-section[data-pb-id="' + CSS.escape(msg.blockId || '') + '"]');
            if (targetSec) {
                targetSec.classList.toggle('lx-pb-is-hidden', !msg.enabled);
                targetSec.setAttribute('data-pb-hidden', msg.enabled ? '0' : '1');
            }
        } else if (msg.type === 'settings') {
            applySettings(msg.settings);
        } else if (msg.type === 'select') {
            applySelection(msg.blockId || '', !!msg.scroll);
        }
    });

    postToParent({ type: 'ready', pageId: cfg.pageId });
})();
