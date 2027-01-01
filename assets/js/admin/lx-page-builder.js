/**
 * LX Page Builder — Split-Screen Visual Studio Engine (Vanilla JS, zero dependencies)
 */
(function () {
    'use strict';

    var cfg = window.lxPbStudioConfig;
    if (!cfg || !document.getElementById('lx-pb-studio')) {
        return;
    }

    var origin = window.location.origin;

    /* ── Utilities ───────────────────────────────────────────────────── */
    function clone(obj) {
        return JSON.parse(JSON.stringify(obj));
    }

    function esc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function stripTags(html) {
        if (window.DOMParser) {
            var doc = new window.DOMParser().parseFromString(String(html || ''), 'text/html');
            return (doc.body && doc.body.textContent ? doc.body.textContent : '').trim();
        }
        return String(html || '').replace(/<[^>]*>/g, '').trim();
    }

    function uid() {
        return 'blk_' + Math.random().toString(36).slice(2, 10) + Date.now().toString(36).slice(-3);
    }

    function sanitizeHex(val, fallback) {
        var s = String(val || '').trim();
        return /^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/.test(s) ? s.toLowerCase() : (fallback || '#1d3f78');
    }

    function sanitizeIcon(val) {
        var s = String(val || '').trim();
        return /^dashicons-[a-z0-9-]+$/.test(s) ? s : 'dashicons-star-filled';
    }

    function getPath(obj, path) {
        var cur = obj;
        for (var i = 0; i < path.length; i++) {
            if (cur == null) return undefined;
            cur = cur[path[i]];
        }
        return cur;
    }

    function setPath(obj, path, value) {
        var cur = obj;
        for (var i = 0; i < path.length - 1; i++) {
            var k = path[i];
            if (cur[k] == null || typeof cur[k] !== 'object') {
                cur[k] = typeof path[i + 1] === 'number' ? [] : {};
            }
            cur = cur[k];
        }
        cur[path[path.length - 1]] = value;
    }

    function pathToKey(path) {
        var out = '';
        for (var i = 0; i < path.length; i++) {
            if (typeof path[i] === 'number') {
                out += '[' + path[i] + ']';
            } else {
                out += (out ? '.' : '') + path[i];
            }
        }
        return out;
    }

    function formatDate(mysql) {
        if (!mysql) return '';
        var m = String(mysql).match(/^(\d{4})-(\d{2})-(\d{2})\s+(\d{2}):(\d{2})/);
        return m ? (m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] + ':' + m[5]) : String(mysql);
    }

    /* ── State ───────────────────────────────────────────────────────── */
    var state = {
        doc: clone(cfg.document || { version: 1, updated_at: '', settings: {}, blocks: [] }),
        selectedId: null,
        activeTab: 'library',
        inspectorSubTab: 'content',
        libSearch: '',
        libCategory: 'all',
        device: 'desktop',
        dirty: false,
        hasDraft: !!cfg.hasDraft,
        saving: false,
        iframeReady: false,
        revisions: Array.isArray(cfg.revisions) ? cfg.revisions : [],
        validation: Array.isArray(cfg.validation) ? cfg.validation : [],
        history: [],
        historyIndex: -1,
        lastEditKey: '',
        lastEditTime: 0,
        openRepeaterMap: {},
        previewSeq: 0,
        previewAbort: null,
        previewTimer: null,
        iconCallback: null,
        dragSourceId: null
    };

    if (!Array.isArray(state.doc.blocks)) {
        state.doc.blocks = [];
    }
    if (!state.doc.settings || typeof state.doc.settings !== 'object') {
        state.doc.settings = {};
    }

    function pushHistory(coalesceKey) {
        var now = Date.now();
        var snap = JSON.stringify(state.doc);
        if (coalesceKey && coalesceKey === state.lastEditKey && (now - state.lastEditTime) < 600 && state.historyIndex >= 0) {
            state.history[state.historyIndex] = snap;
            state.lastEditTime = now;
            updateUndoRedoButtons();
            return;
        }
        if (state.historyIndex < state.history.length - 1) {
            state.history = state.history.slice(0, state.historyIndex + 1);
        }
        state.history.push(snap);
        if (state.history.length > 50) {
            state.history.shift();
        }
        state.historyIndex = state.history.length - 1;
        state.lastEditKey = coalesceKey || '';
        state.lastEditTime = now;
        updateUndoRedoButtons();
    }

    /* ── DOM References ──────────────────────────────────────────────── */
    var el = {
        studio: document.getElementById('lx-pb-studio'),
        workspace: document.getElementById('lx-pb-workspace'),
        sidebar: document.getElementById('lx-pb-sidebar'),
        splitter: document.getElementById('lx-pb-splitter'),
        statusPill: document.getElementById('lx-pb-status-pill'),
        undoBtn: document.getElementById('lx-pb-undo-btn'),
        redoBtn: document.getElementById('lx-pb-redo-btn'),
        saveBtn: document.getElementById('lx-pb-save-draft-btn'),
        publishBtn: document.getElementById('lx-pb-publish-btn'),
        layersCount: document.getElementById('lx-pb-layers-count'),
        paneLibrary: document.getElementById('lx-pb-pane-library'),
        paneLayers: document.getElementById('lx-pb-pane-layers'),
        paneInspector: document.getElementById('lx-pb-pane-inspector'),
        paneSettings: document.getElementById('lx-pb-pane-settings'),
        valBar: document.getElementById('lx-pb-validation-bar'),
        valToggle: document.getElementById('lx-pb-validation-toggle'),
        valSummary: document.getElementById('lx-pb-validation-summary'),
        valList: document.getElementById('lx-pb-validation-list'),
        iframe: document.getElementById('lx-pb-preview-iframe'),
        iframeShell: document.getElementById('lx-pb-iframe-shell'),
        iframeLoader: document.getElementById('lx-pb-iframe-loader'),
        viewportLabel: document.getElementById('lx-pb-viewport-label'),
        syncIndicator: document.getElementById('lx-pb-sync-indicator'),
        syncText: document.getElementById('lx-pb-sync-text'),
        pageSwitchBtn: document.getElementById('lx-pb-page-switcher-btn'),
        pageDropdown: document.getElementById('lx-pb-page-dropdown'),
        toolsBtn: document.getElementById('lx-pb-tools-btn'),
        toolsDropdown: document.getElementById('lx-pb-tools-dropdown'),
        exportBtn: document.getElementById('lx-pb-export-btn'),
        importBtn: document.getElementById('lx-pb-import-btn'),
        importFile: document.getElementById('lx-pb-import-file'),
        iconModal: document.getElementById('lx-pb-icon-modal'),
        iconSearch: document.getElementById('lx-pb-icon-search'),
        iconGrid: document.getElementById('lx-pb-icon-grid'),
        toastWrap: document.getElementById('lx-pb-toast-wrap')
    };

    /* ── Toast & Status Helpers ──────────────────────────────────────── */
    function toast(message, kind) {
        var t = document.createElement('div');
        t.className = 'lx-pb-toast' + (kind ? ' is-' + kind : '');
        t.textContent = message;
        el.toastWrap.appendChild(t);
        setTimeout(function () {
            if (t.parentNode) t.parentNode.removeChild(t);
        }, 3200);
    }

    function setSyncState(isSyncing, label) {
        el.syncIndicator.classList.toggle('is-syncing', !!isSyncing);
        el.syncText.textContent = label || (isSyncing ? 'Đang cập nhật...' : 'Đã đồng bộ');
    }

    function updateStatusPill() {
        var pill = el.statusPill;
        if (state.saving) {
            pill.setAttribute('data-state', 'saving');
            pill.textContent = 'Đang lưu...';
        } else if (state.validation.length > 0) {
            pill.setAttribute('data-state', 'error');
            pill.textContent = state.validation.length + ' lỗi nhập liệu';
        } else if (state.dirty) {
            pill.setAttribute('data-state', 'dirty');
            pill.textContent = 'Chưa lưu nháp';
        } else if (state.hasDraft) {
            pill.setAttribute('data-state', 'draft');
            pill.textContent = 'Có bản nháp';
        } else if (cfg.enabled) {
            pill.setAttribute('data-state', 'saved');
            pill.textContent = 'Đã xuất bản';
        } else {
            pill.setAttribute('data-state', 'draft');
            pill.textContent = 'Chưa xuất bản';
        }
    }

    function updateUndoRedoButtons() {
        if (!el || !el.undoBtn || !el.redoBtn) return;
        el.undoBtn.disabled = state.historyIndex <= 0;
        el.redoBtn.disabled = state.historyIndex >= state.history.length - 1;
    }

    function markDirty(coalesceKey) {
        state.dirty = true;
        state.hasDraft = true;
        pushHistory(coalesceKey || '');
        runClientValidation();
        updateStatusPill();
    }

    /* ── Block & Field Helpers ───────────────────────────────────────── */
    function getBlockDef(type) {
        return (cfg.blocks && cfg.blocks[type]) ? cfg.blocks[type] : null;
    }

    function getBlockIndex(id) {
        for (var i = 0; i < state.doc.blocks.length; i++) {
            if (state.doc.blocks[i].id === id) return i;
        }
        return -1;
    }

    function getSelectedBlock() {
        var idx = getBlockIndex(state.selectedId);
        return idx >= 0 ? state.doc.blocks[idx] : null;
    }

    function getBlockDisplayTitle(block) {
        var def = getBlockDef(block.type);
        if (block.label) return block.label;
        if (def) return def.label;
        return block.type;
    }

    function getBlockSnippet(block) {
        var d = block.data || {};
        var cand = d.title || d.eyebrow || d.badge || '';
        if (!cand && block.style) {
            var def = getBlockDef(block.type);
            if (def && def.styles && def.styles[block.style]) {
                return def.styles[block.style];
            }
        }
        return String(cand || '');
    }

    function emptyValueForField(field) {
        switch (field.type) {
            case 'toggle': return false;
            case 'number':
            case 'range': return typeof field.default === 'number' ? field.default : 0;
            case 'image': return { id: 0, url: '', alt: '' };
            case 'gallery':
            case 'repeater': return [];
            case 'link': return { text: '', url: '', new_tab: false };
            case 'select':
                if (field.default !== undefined && field.default !== '') return field.default;
                if (field.choices) return Object.keys(field.choices)[0] || '';
                return '';
            default: return field.default !== undefined ? clone(field.default) : '';
        }
    }

    function createBlockInstance(type) {
        var def = getBlockDef(type);
        if (!def) return null;
        return {
            id: uid(),
            type: def.slug,
            style: def.default_style,
            enabled: true,
            label: '',
            design: clone(def.default_design || {
                bg: 'default', bg_custom: '', padding_top: 'lg', padding_bottom: 'lg', anchor_id: '', css_class: ''
            }),
            data: clone(def.default_data || {})
        };
    }

    /* ── Client-Side Rule Validation (Mirrors PHP 1:1) ───────────────── */
    function isFieldEmpty(val, type) {
        if (val == null) return true;
        switch (type) {
            case 'text':
            case 'textarea':
            case 'url':
            case 'email':
            case 'color':
            case 'select':
            case 'icon':
                return String(val).trim() === '';
            case 'wysiwyg':
                return stripTags(val) === '';
            case 'image':
                return !val || (!val.url && !val.id);
            case 'link':
                return !val || String(val.text || '').trim() === '' || String(val.url || '').trim() === '';
            case 'gallery':
            case 'repeater':
                return !Array.isArray(val) || val.length === 0;
            default:
                return false;
        }
    }

    function validateFields(blockId, blockLabel, data, fields, prefix, out) {
        for (var i = 0; i < fields.length; i++) {
            var f = fields[i];
            if (f.type === 'heading') continue;
            var path = prefix ? (prefix + '.' + f.name) : f.name;
            var val = data ? data[f.name] : undefined;
            var empty = isFieldEmpty(val, f.type);

            if (f.required && empty) {
                out.push({
                    block_id: blockId,
                    block_label: blockLabel,
                    field: path,
                    label: f.label,
                    message: 'Trường "' + f.label + '" là bắt buộc.'
                });
                continue;
            }
            if (empty && !f.min_items) continue;

            if ((f.type === 'text' || f.type === 'textarea') && typeof val === 'string') {
                var len = val.trim().length;
                if (f.min_length && len < f.min_length) {
                    out.push({ block_id: blockId, block_label: blockLabel, field: path, label: f.label, message: '"' + f.label + '" cần tối thiểu ' + f.min_length + ' ký tự.' });
                }
                if (f.max_length && len > f.max_length) {
                    out.push({ block_id: blockId, block_label: blockLabel, field: path, label: f.label, message: '"' + f.label + '" không vượt quá ' + f.max_length + ' ký tự.' });
                }
                if (f.pattern) {
                    try {
                        var rx = new RegExp(f.pattern, 'u');
                        if (!rx.test(val)) {
                            out.push({ block_id: blockId, block_label: blockLabel, field: path, label: f.label, message: f.pattern_message || ('"' + f.label + '" chưa đúng định dạng.') });
                        }
                    } catch (e) {}
                }
            }

            if (f.type === 'email' && typeof val === 'string' && val.trim() !== '') {
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val.trim())) {
                    out.push({ block_id: blockId, block_label: blockLabel, field: path, label: f.label, message: '"' + f.label + '" không phải email hợp lệ.' });
                }
            }

            if ((f.type === 'number' || f.type === 'range') && val !== '' && !isNaN(Number(val))) {
                var n = Number(val);
                if (f.min !== undefined && n < f.min) {
                    out.push({ block_id: blockId, block_label: blockLabel, field: path, label: f.label, message: '"' + f.label + '" phải >= ' + f.min + '.' });
                }
                if (f.max !== undefined && n > f.max) {
                    out.push({ block_id: blockId, block_label: blockLabel, field: path, label: f.label, message: '"' + f.label + '" phải <= ' + f.max + '.' });
                }
            }

            if (f.type === 'repeater' || f.type === 'gallery') {
                var rows = Array.isArray(val) ? val : [];
                if (f.min_items && rows.length < f.min_items) {
                    out.push({ block_id: blockId, block_label: blockLabel, field: path, label: f.label, message: '"' + f.label + '" cần tối thiểu ' + f.min_items + ' mục.' });
                }
                if (f.max_items && rows.length > f.max_items) {
                    out.push({ block_id: blockId, block_label: blockLabel, field: path, label: f.label, message: '"' + f.label + '" tối đa ' + f.max_items + ' mục.' });
                }
                if (f.type === 'repeater' && Array.isArray(f.fields)) {
                    for (var r = 0; r < rows.length; r++) {
                        validateFields(blockId, blockLabel, rows[r], f.fields, path + '[' + r + ']', out);
                    }
                }
            }
        }
    }

    function runClientValidation() {
        var errs = [];
        for (var i = 0; i < state.doc.blocks.length; i++) {
            var b = state.doc.blocks[i];
            if (!b.enabled) continue;
            var def = getBlockDef(b.type);
            if (!def) continue;
            validateFields(b.id, getBlockDisplayTitle(b), b.data || {}, def.fields || [], '', errs);
        }
        state.validation = errs;
        renderValidationBar();
        updateLayerErrorDots();
        return errs;
    }

    function getErrorMapForBlock(blockId) {
        var map = {};
        for (var i = 0; i < state.validation.length; i++) {
            var v = state.validation[i];
            if (v.block_id === blockId) {
                map[v.field] = v.message;
            }
        }
        return map;
    }

    function renderValidationBar() {
        if (!state.validation.length) {
            el.valBar.setAttribute('hidden', '');
            el.valList.setAttribute('hidden', '');
            return;
        }
        el.valBar.removeAttribute('hidden');
        el.valSummary.textContent = 'Có ' + state.validation.length + ' quy tắc chưa đạt trước khi Xuất bản';
        var html = '';
        for (var i = 0; i < state.validation.length; i++) {
            var e = state.validation[i];
            html += '<li><button type="button" data-jump-block="' + esc(e.block_id) + '">'
                + '<strong>' + esc(e.block_label) + ':</strong> ' + esc(e.message)
                + '</button></li>';
        }
        el.valList.innerHTML = html;
    }

    function updateLayerErrorDots() {
        var invalidSet = {};
        for (var i = 0; i < state.validation.length; i++) {
            invalidSet[state.validation[i].block_id] = true;
        }
        var items = el.paneLayers.querySelectorAll('.lx-pb-layer-item[data-block-id]');
        for (var j = 0; j < items.length; j++) {
            var id = items[j].getAttribute('data-block-id');
            var invalid = !!invalidSet[id];
            items[j].classList.toggle('is-invalid', invalid);
            var dot = items[j].querySelector('.lx-pb-layer-err-dot');
            if (dot) dot.style.display = invalid ? '' : 'none';
        }
    }

    function refreshFieldErrorInline(blockId, fieldKey) {
        var errMap = getErrorMapForBlock(blockId);
        var wrap = el.paneInspector.querySelector('[data-field-key="' + cssEsc(fieldKey) + '"]');
        if (!wrap) return;
        var msg = errMap[fieldKey] || '';
        wrap.classList.toggle('has-error', !!msg);
        var errEl = wrap.querySelector('.lx-pb-err-msg');
        if (msg) {
            if (!errEl) {
                errEl = document.createElement('div');
                errEl.className = 'lx-pb-err-msg';
                wrap.appendChild(errEl);
            }
            errEl.textContent = msg;
        } else if (errEl) {
            errEl.parentNode.removeChild(errEl);
        }
    }

    function cssEsc(str) {
        if (window.CSS && typeof window.CSS.escape === 'function') {
            return window.CSS.escape(str);
        }
        return String(str).replace(/["\\]/g, '\\$&');
    }

    /* ── AJAX & Dual-Channel Preview Sync ────────────────────────────── */
    function ajaxPost(action, params, signal) {
        var fd = new FormData();
        fd.append('action', action);
        fd.append('nonce', cfg.nonce);
        fd.append('page_id', cfg.pageId);
        Object.keys(params || {}).forEach(function (k) {
            fd.append(k, params[k]);
        });
        return fetch(cfg.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: fd,
            signal: signal
        }).then(function (r) {
            return r.json().then(function (json) {
                return { ok: r.ok, status: r.status, json: json };
            });
        });
    }

    function postToIframe(payload) {
        if (!state.iframeReady || !el.iframe || !el.iframe.contentWindow) return;
        payload.source = 'lx-pb-studio';
        el.iframe.contentWindow.postMessage(payload, origin);
    }

    function syncSettingsInstant() {
        postToIframe({ type: 'settings', settings: state.doc.settings });
    }

    function schedulePreviewSync(mode, blockId, scrollToSelected) {
        if (state.previewTimer) {
            clearTimeout(state.previewTimer);
        }
        setSyncState(true, 'Đang cập nhật...');
        state.previewTimer = setTimeout(function () {
            executePreviewSync(mode || 'all', blockId || '', !!scrollToSelected);
        }, mode === 'block' ? 140 : 40);
    }

    function executePreviewSync(mode, blockId, scrollToSelected) {
        if (state.previewAbort && typeof state.previewAbort.abort === 'function') {
            state.previewAbort.abort();
        }
        var seq = ++state.previewSeq;
        var controller = typeof AbortController === 'function' ? new AbortController() : null;
        state.previewAbort = controller;

        if (mode === 'block' && blockId) {
            var idx = getBlockIndex(blockId);
            if (idx >= 0) {
                ajaxPost('lx_pb_render_preview', {
                    mode: 'block',
                    index: idx,
                    block: JSON.stringify(state.doc.blocks[idx])
                }, controller ? controller.signal : undefined).then(function (res) {
                    if (seq !== state.previewSeq) return;
                    if (res.json && res.json.success && res.json.data) {
                        postToIframe({
                            type: 'patch-block',
                            blockId: res.json.data.block_id,
                            html: res.json.data.html
                        });
                        setSyncState(false, 'Đã đồng bộ');
                    } else {
                        setSyncState(false, 'Lỗi xem trước');
                    }
                }).catch(function (err) {
                    if (err && err.name === 'AbortError') return;
                    setSyncState(false, 'Lỗi kết nối');
                });
                return;
            }
        }

        ajaxPost('lx_pb_render_preview', {
            mode: 'all',
            document: JSON.stringify(state.doc)
        }, controller ? controller.signal : undefined).then(function (res) {
            if (seq !== state.previewSeq) return;
            if (res.json && res.json.success && res.json.data) {
                postToIframe({
                    type: 'render-all',
                    html: res.json.data.html,
                    settings: state.doc.settings,
                    selectedId: state.selectedId || '',
                    scrollToSelected: scrollToSelected
                });
                setSyncState(false, 'Đã đồng bộ');
            } else {
                setSyncState(false, 'Lỗi xem trước');
            }
        }).catch(function (err) {
            if (err && err.name === 'AbortError') return;
            setSyncState(false, 'Lỗi kết nối');
        });
    }

    /* ── Tabs & Selection ────────────────────────────────────────────── */
    function switchTab(tab) {
        state.activeTab = tab;
        var btns = el.studio.querySelectorAll('.lx-pb-tab[data-tab]');
        for (var i = 0; i < btns.length; i++) {
            var active = btns[i].getAttribute('data-tab') === tab;
            btns[i].classList.toggle('is-active', active);
            btns[i].setAttribute('aria-selected', active ? 'true' : 'false');
        }
        var panes = el.studio.querySelectorAll('.lx-pb-pane[data-pane]');
        for (var j = 0; j < panes.length; j++) {
            panes[j].classList.toggle('is-active', panes[j].getAttribute('data-pane') === tab);
        }
        if (tab === 'inspector') renderInspector();
        if (tab === 'layers') renderLayers();
        if (tab === 'settings') renderSettings();
    }

    function selectBlock(blockId, opts) {
        opts = opts || {};
        state.selectedId = blockId || null;
        postToIframe({ type: 'select', blockId: state.selectedId || '', scroll: !!opts.scroll });
        renderLayers();
        if (opts.openInspector !== false && state.selectedId) {
            switchTab('inspector');
        } else if (state.activeTab === 'inspector') {
            renderInspector();
        }
    }

    /* ── Block Operations ────────────────────────────────────────────── */
    function addBlock(type) {
        var inst = createBlockInstance(type);
        if (!inst) return;
        var insertAt = state.doc.blocks.length;
        if (state.selectedId) {
            var curIdx = getBlockIndex(state.selectedId);
            if (curIdx >= 0) insertAt = curIdx + 1;
        }
        state.doc.blocks.splice(insertAt, 0, inst);
        state.selectedId = inst.id;
        markDirty('');
        renderLayers();
        switchTab('inspector');
        executePreviewSync('all', inst.id, true);
        toast('Đã thêm block "' + getBlockDisplayTitle(inst) + '".', 'success');
    }

    function duplicateBlock(blockId) {
        var idx = getBlockIndex(blockId);
        if (idx < 0) return;
        var copy = clone(state.doc.blocks[idx]);
        copy.id = uid();
        state.doc.blocks.splice(idx + 1, 0, copy);
        state.selectedId = copy.id;
        markDirty('');
        renderLayers();
        if (state.activeTab === 'inspector') renderInspector();
        executePreviewSync('all', copy.id, true);
        toast('Đã nhân bản block.', 'success');
    }

    function deleteBlock(blockId) {
        var idx = getBlockIndex(blockId);
        if (idx < 0) return;
        var removed = state.doc.blocks.splice(idx, 1)[0];
        if (state.selectedId === blockId) {
            state.selectedId = state.doc.blocks[Math.min(idx, state.doc.blocks.length - 1)]
                ? state.doc.blocks[Math.min(idx, state.doc.blocks.length - 1)].id
                : null;
        }
        markDirty('');
        renderLayers();
        if (state.activeTab === 'inspector') renderInspector();
        executePreviewSync('all', '', false);
        toast('Đã xóa "' + getBlockDisplayTitle(removed) + '" (bấm Ctrl+Z để hoàn tác).', 'warn');
    }

    function toggleBlockVisibility(blockId) {
        var idx = getBlockIndex(blockId);
        if (idx < 0) return;
        var b = state.doc.blocks[idx];
        b.enabled = !b.enabled;
        markDirty('');
        postToIframe({ type: 'toggle-hidden', blockId: b.id, enabled: b.enabled });
        renderLayers();
        if (state.selectedId === b.id && state.activeTab === 'inspector') {
            renderInspector();
        }
    }

    function moveBlock(blockId, direction) {
        var idx = getBlockIndex(blockId);
        if (idx < 0) return;
        var target = idx + direction;
        if (target < 0 || target >= state.doc.blocks.length) return;
        var item = state.doc.blocks.splice(idx, 1)[0];
        state.doc.blocks.splice(target, 0, item);
        markDirty('');
        postToIframe({ type: 'reorder', order: state.doc.blocks.map(function (b) { return b.id; }) });
        renderLayers();
    }

    function moveBlockTo(sourceId, targetId) {
        if (!sourceId || !targetId || sourceId === targetId) return;
        var srcIdx = getBlockIndex(sourceId);
        var tgtIdx = getBlockIndex(targetId);
        if (srcIdx < 0 || tgtIdx < 0) return;
        var item = state.doc.blocks.splice(srcIdx, 1)[0];
        if (srcIdx < tgtIdx) tgtIdx--;
        state.doc.blocks.splice(tgtIdx, 0, item);
        markDirty('');
        postToIframe({ type: 'reorder', order: state.doc.blocks.map(function (b) { return b.id; }) });
        renderLayers();
    }

    function applyStarterLayout(key) {
        var layout = cfg.starterLayouts && cfg.starterLayouts[key];
        if (!layout || !Array.isArray(layout.blocks)) return;
        if (state.doc.blocks.length > 0 && !window.confirm('Áp dụng bố cục mẫu "' + layout.label + '" sẽ thay thế các block hiện tại trong bản nháp. Tiếp tục?')) {
            return;
        }
        var nextBlocks = [];
        layout.blocks.forEach(function (slug) {
            var inst = createBlockInstance(slug);
            if (inst) nextBlocks.push(inst);
        });
        state.doc.blocks = nextBlocks;
        state.selectedId = nextBlocks.length ? nextBlocks[0].id : null;
        markDirty('');
        renderLayers();
        executePreviewSync('all', state.selectedId || '', false);
        toast('Đã nạp bố cục "' + layout.label + '".', 'success');
    }

    function undo() {
        if (state.historyIndex <= 0) return;
        state.historyIndex--;
        state.doc = JSON.parse(state.history[state.historyIndex]);
        state.dirty = true;
        state.hasDraft = true;
        runClientValidation();
        updateStatusPill();
        updateUndoRedoButtons();
        renderLayers();
        if (state.activeTab === 'inspector') renderInspector();
        if (state.activeTab === 'settings') renderSettings();
        executePreviewSync('all', state.selectedId || '', false);
    }

    function redo() {
        if (state.historyIndex >= state.history.length - 1) return;
        state.historyIndex++;
        state.doc = JSON.parse(state.history[state.historyIndex]);
        state.dirty = true;
        state.hasDraft = true;
        runClientValidation();
        updateStatusPill();
        updateUndoRedoButtons();
        renderLayers();
        if (state.activeTab === 'inspector') renderInspector();
        if (state.activeTab === 'settings') renderSettings();
        executePreviewSync('all', state.selectedId || '', false);
    }

    /* ── Render: Library Pane ────────────────────────────────────────── */
    function renderLibrary() {
        var cats = cfg.categories || {};
        var q = state.libSearch.trim().toLowerCase();
        var catKeys = Object.keys(cats);

        var html = '<input type="search" class="lx-pb-search-input" id="lx-pb-lib-search" placeholder="Tìm nhanh block..." value="' + esc(state.libSearch) + '" />';
        html += '<div class="lx-pb-cat-pills">';
        html += '<button type="button" class="lx-pb-cat-pill' + (state.libCategory === 'all' ? ' is-active' : '') + '" data-cat="all">Tất cả</button>';
        for (var c = 0; c < catKeys.length; c++) {
            var ck = catKeys[c];
            html += '<button type="button" class="lx-pb-cat-pill' + (state.libCategory === ck ? ' is-active' : '') + '" data-cat="' + esc(ck) + '">' + esc(cats[ck]) + '</button>';
        }
        html += '</div>';

        var keys = Object.keys(cfg.blocks || {});
        var matched = [];
        for (var i = 0; i < keys.length; i++) {
            var b = cfg.blocks[keys[i]];
            if (state.libCategory !== 'all' && b.category !== state.libCategory) continue;
            if (q && (b.label + ' ' + b.description + ' ' + b.slug).toLowerCase().indexOf(q) === -1) continue;
            matched.push(b);
        }

        if (!matched.length) {
            html += '<div class="lx-pb-empty-note">Không tìm thấy block phù hợp.</div>';
        } else {
            html += '<div class="lx-pb-lib-grid">';
            for (var m = 0; m < matched.length; m++) {
                var blk = matched[m];
                var sc = blk.styles ? Object.keys(blk.styles).length : 1;
                html += '<button type="button" class="lx-pb-lib-card" data-add-block="' + esc(blk.slug) + '">'
                    + '<span class="lx-pb-lib-icon"><span class="dashicons ' + esc(sanitizeIcon(blk.icon)) + '"></span></span>'
                    + '<span class="lx-pb-lib-copy">'
                    + '<strong>' + esc(blk.label) + '</strong>'
                    + '<p>' + esc(blk.description || '') + '</p>'
                    + '<span class="lx-pb-lib-meta">' + sc + ' kiểu giao diện</span>'
                    + '</span>'
                    + '<span class="lx-pb-lib-add">+ Thêm</span>'
                    + '</button>';
            }
            html += '</div>';
        }

        var starters = cfg.starterLayouts || {};
        var starterKeys = Object.keys(starters);
        if (starterKeys.length) {
            html += '<div class="lx-pb-starter-box"><h4>Bố cục mẫu nhanh (1 chạm)</h4>';
            for (var s = 0; s < starterKeys.length; s++) {
                var sk = starterKeys[s];
                var st = starters[sk];
                html += '<button type="button" class="lx-pb-starter-item" data-apply-starter="' + esc(sk) + '">'
                    + '<strong>' + esc(st.label) + '</strong>'
                    + '<span>' + esc(st.desc) + '</span>'
                    + '</button>';
            }
            html += '</div>';
        }

        el.paneLibrary.innerHTML = html;

        var searchInput = document.getElementById('lx-pb-lib-search');
        if (searchInput) {
            searchInput.addEventListener('input', function () {
                var pos = searchInput.selectionStart;
                state.libSearch = searchInput.value;
                renderLibrary();
                var next = document.getElementById('lx-pb-lib-search');
                if (next) {
                    next.focus();
                    try { next.setSelectionRange(pos, pos); } catch (e) {}
                }
            });
        }
    }

    /* ── Render: Layers Pane ─────────────────────────────────────────── */
    function renderLayers() {
        el.layersCount.textContent = String(state.doc.blocks.length);

        if (!state.doc.blocks.length) {
            el.paneLayers.innerHTML = '<div class="lx-pb-empty-note">'
                + 'Chưa có block nào trên trang.<br/><br/>'
                + '<button type="button" class="lx-pb-btn-sm lx-pb-btn-sm--primary" data-go-library>+ Thêm Block từ thư viện</button>'
                + '</div>';
            return;
        }

        var invalidSet = {};
        for (var v = 0; v < state.validation.length; v++) {
            invalidSet[state.validation[v].block_id] = true;
        }

        var html = '<div class="lx-pb-layers-list">';
        for (var i = 0; i < state.doc.blocks.length; i++) {
            var b = state.doc.blocks[i];
            var isSel = b.id === state.selectedId;
            var isInv = !!invalidSet[b.id];
            html += '<div class="lx-pb-layer-item'
                + (isSel ? ' is-selected' : '')
                + (!b.enabled ? ' is-hidden' : '')
                + (isInv ? ' is-invalid' : '')
                + '" draggable="true" data-block-id="' + esc(b.id) + '">'
                + '<span class="dashicons dashicons-menu lx-pb-drag-handle" title="Kéo để sắp xếp"></span>'
                + '<span class="lx-pb-layer-num">' + String(i + 1).padStart(2, '0') + '</span>'
                + '<div class="lx-pb-layer-info">'
                + '<div class="lx-pb-layer-title">'
                + '<span class="lx-pb-layer-err-dot" style="' + (isInv ? '' : 'display:none') + '"></span>'
                + '<span>' + esc(getBlockDisplayTitle(b)) + '</span>'
                + '</div>'
                + '<div class="lx-pb-layer-sub">' + esc(getBlockSnippet(b)) + '</div>'
                + '</div>'
                + '<div class="lx-pb-layer-actions">'
                + '<button type="button" class="lx-pb-mini-btn" data-layer-act="up" title="Đưa lên"><span class="dashicons dashicons-arrow-up-alt2"></span></button>'
                + '<button type="button" class="lx-pb-mini-btn" data-layer-act="down" title="Đưa xuống"><span class="dashicons dashicons-arrow-down-alt2"></span></button>'
                + '<button type="button" class="lx-pb-mini-btn" data-layer-act="toggle" title="' + (b.enabled ? 'Ẩn block' : 'Hiện block') + '"><span class="dashicons ' + (b.enabled ? 'dashicons-visibility' : 'dashicons-hidden') + '"></span></button>'
                + '<button type="button" class="lx-pb-mini-btn" data-layer-act="dup" title="Nhân bản"><span class="dashicons dashicons-admin-page"></span></button>'
                + '<button type="button" class="lx-pb-mini-btn is-danger" data-layer-act="del" title="Xóa"><span class="dashicons dashicons-trash"></span></button>'
                + '</div>'
                + '</div>';
        }
        html += '</div>';
        html += '<div style="margin-top:12px;"><button type="button" class="lx-pb-btn-sm lx-pb-btn-sm--full" data-go-library>+ Thêm Block khác</button></div>';

        el.paneLayers.innerHTML = html;
    }

    /* ── Render: Inspector Pane (Dynamic Schema Form) ────────────────── */
    function renderInspector() {
        var block = getSelectedBlock();
        if (!block) {
            el.paneInspector.innerHTML = '<div class="lx-pb-empty-note">'
                + 'Chọn 1 block ở khung bên phải hoặc tab <strong>Cấu trúc</strong> để chỉnh sửa nội dung.'
                + '</div>';
            return;
        }
        var def = getBlockDef(block.type);
        if (!def) {
            el.paneInspector.innerHTML = '<div class="lx-pb-empty-note">Block "' + esc(block.type) + '" chưa được đăng ký trong hệ thống.</div>';
            return;
        }

        var html = '<div class="lx-pb-insp-head">'
            + '<div class="lx-pb-insp-title">'
            + '<button type="button" class="lx-pb-mini-btn" data-go-layers title="Về Cấu trúc"><span class="dashicons dashicons-arrow-left-alt2"></span></button>'
            + '<span class="dashicons ' + esc(sanitizeIcon(def.icon)) + '"></span>'
            + '<strong id="lx-pb-insp-heading">' + esc(getBlockDisplayTitle(block)) + '</strong>'
            + '</div>'
            + '<div class="lx-pb-layer-actions">'
            + '<button type="button" class="lx-pb-mini-btn" data-insp-act="toggle" title="' + (block.enabled ? 'Ẩn' : 'Hiện') + '"><span class="dashicons ' + (block.enabled ? 'dashicons-visibility' : 'dashicons-hidden') + '"></span></button>'
            + '<button type="button" class="lx-pb-mini-btn" data-insp-act="dup" title="Nhân bản"><span class="dashicons dashicons-admin-page"></span></button>'
            + '<button type="button" class="lx-pb-mini-btn is-danger" data-insp-act="del" title="Xóa"><span class="dashicons dashicons-trash"></span></button>'
            + '</div></div>';

        html += '<div class="lx-pb-subtabs">'
            + '<button type="button" class="lx-pb-subtab' + (state.inspectorSubTab === 'content' ? ' is-active' : '') + '" data-subtab="content">Nội dung</button>'
            + '<button type="button" class="lx-pb-subtab' + (state.inspectorSubTab === 'design' ? ' is-active' : '') + '" data-subtab="design">Giao diện &amp; Kiểu</button>'
            + '</div>';

        var container = document.createElement('div');
        container.innerHTML = html;

        var fieldsHost = document.createElement('div');
        if (state.inspectorSubTab === 'content') {
            var styleKeys = Object.keys(def.styles || {});
            if (styleKeys.length > 1) {
                fieldsHost.appendChild(buildStyleSelector(block, def));
            }
            var errMap = getErrorMapForBlock(block.id);
            (def.fields || []).forEach(function (field) {
                if (!shouldShowField(field, block.data)) return;
                fieldsHost.appendChild(buildFieldControl(block, field, [field.name], block.data[field.name], errMap));
            });
        } else {
            fieldsHost.appendChild(buildDesignPane(block, def));
        }

        container.appendChild(fieldsHost);
        el.paneInspector.innerHTML = '';
        el.paneInspector.appendChild(container);
    }

    function shouldShowField(field, scopeData) {
        if (!field.show_if || !field.show_if.field) return true;
        return String(scopeData ? scopeData[field.show_if.field] : '') === String(field.show_if.value);
    }

    function buildStyleSelector(block, def) {
        var wrap = document.createElement('div');
        wrap.className = 'lx-pb-field';
        var label = document.createElement('div');
        label.className = 'lx-pb-field-label';
        label.textContent = 'Kiểu giao diện (Style)';
        wrap.appendChild(label);

        var sel = document.createElement('select');
        sel.className = 'lx-pb-select';
        Object.keys(def.styles || {}).forEach(function (k) {
            var opt = document.createElement('option');
            opt.value = k;
            opt.textContent = def.styles[k];
            if (k === block.style) opt.selected = true;
            sel.appendChild(opt);
        });
        sel.addEventListener('change', function () {
            block.style = sel.value;
            markDirty('');
            schedulePreviewSync('block', block.id, false);
        });
        wrap.appendChild(sel);
        return wrap;
    }

    function buildDesignPane(block, def) {
        var frag = document.createDocumentFragment();
        block.design = block.design || {};

        // Custom label
        var lblWrap = makeSimpleInputField('Tên gợi nhớ (trong Cấu trúc)', block.label || '', 'text', def.label, function (val) {
            block.label = val;
            markDirty('label_' + block.id);
            var h = document.getElementById('lx-pb-insp-heading');
            if (h) h.textContent = getBlockDisplayTitle(block);
            renderLayers();
        });
        frag.appendChild(lblWrap);

        // Background preset
        frag.appendChild(makeSelectField('Màu nền Section', block.design.bg || 'default', {
            default: 'Mặc định (trong suốt)',
            white: 'Trắng (#ffffff)',
            muted: 'Nền nhạt theo trang',
            primary: 'Màu chính thương hiệu',
            dark: 'Nền tối (#0f172a)',
            custom: 'Tự chọn mã màu'
        }, function (val) {
            block.design.bg = val;
            markDirty('');
            renderInspector();
            schedulePreviewSync('block', block.id, false);
        }));

        if (block.design.bg === 'custom') {
            frag.appendChild(makeColorField('Mã màu nền tùy chọn', block.design.bg_custom || '#f1f5f9', function (val) {
                block.design.bg_custom = val;
                markDirty('bgc_' + block.id);
                schedulePreviewSync('block', block.id, false);
            }));
        }

        // Padding row
        var padRow = document.createElement('div');
        padRow.className = 'lx-pb-row-2';
        var padChoices = { none: 'Không (0px)', sm: 'Nhỏ (32px)', md: 'Vừa (56px)', lg: 'Lớn (76px)', xl: 'Rất lớn (104px)' };
        padRow.appendChild(makeSelectField('Khoảng đệm trên', block.design.padding_top || 'lg', padChoices, function (val) {
            block.design.padding_top = val;
            markDirty('');
            schedulePreviewSync('block', block.id, false);
        }));
        padRow.appendChild(makeSelectField('Khoảng đệm dưới', block.design.padding_bottom || 'lg', padChoices, function (val) {
            block.design.padding_bottom = val;
            markDirty('');
            schedulePreviewSync('block', block.id, false);
        }));
        frag.appendChild(padRow);

        frag.appendChild(makeSimpleInputField('Anchor ID (VD: pricing để tạo link #pricing)', block.design.anchor_id || '', 'text', 'pricing', function (val) {
            block.design.anchor_id = val.replace(/[^a-zA-Z0-9_-]/g, '');
            markDirty('anc_' + block.id);
            schedulePreviewSync('block', block.id, false);
        }));

        frag.appendChild(makeSimpleInputField('CSS Class bổ sung', block.design.css_class || '', 'text', 'my-custom-section', function (val) {
            block.design.css_class = val;
            markDirty('cls_' + block.id);
            schedulePreviewSync('block', block.id, false);
        }));

        return frag;
    }

    function makeSimpleInputField(labelText, value, type, placeholder, onChange) {
        var wrap = document.createElement('div');
        wrap.className = 'lx-pb-field';
        var lbl = document.createElement('div');
        lbl.className = 'lx-pb-field-label';
        lbl.textContent = labelText;
        wrap.appendChild(lbl);
        var inp = document.createElement('input');
        inp.type = type || 'text';
        inp.className = 'lx-pb-input';
        inp.value = value;
        if (placeholder) inp.placeholder = placeholder;
        inp.addEventListener('input', function () { onChange(inp.value); });
        wrap.appendChild(inp);
        return wrap;
    }

    function makeSelectField(labelText, value, choices, onChange) {
        var wrap = document.createElement('div');
        wrap.className = 'lx-pb-field';
        var lbl = document.createElement('div');
        lbl.className = 'lx-pb-field-label';
        lbl.textContent = labelText;
        wrap.appendChild(lbl);
        var sel = document.createElement('select');
        sel.className = 'lx-pb-select';
        Object.keys(choices).forEach(function (k) {
            var opt = document.createElement('option');
            opt.value = k;
            opt.textContent = choices[k];
            if (String(k) === String(value)) opt.selected = true;
            sel.appendChild(opt);
        });
        sel.addEventListener('change', function () { onChange(sel.value); });
        wrap.appendChild(sel);
        return wrap;
    }

    function makeColorField(labelText, value, onChange) {
        var wrap = document.createElement('div');
        wrap.className = 'lx-pb-field';
        var lbl = document.createElement('div');
        lbl.className = 'lx-pb-field-label';
        lbl.textContent = labelText;
        wrap.appendChild(lbl);

        var row = document.createElement('div');
        row.className = 'lx-pb-color-row';
        var pick = document.createElement('input');
        pick.type = 'color';
        pick.value = sanitizeHex(value, '#1d3f78');
        var txt = document.createElement('input');
        txt.type = 'text';
        txt.className = 'lx-pb-input';
        txt.value = value || '';
        txt.placeholder = '#1d3f78';

        pick.addEventListener('input', function () {
            txt.value = pick.value;
            onChange(pick.value);
        });
        txt.addEventListener('input', function () {
            var v = txt.value.trim();
            if (/^#[0-9a-fA-F]{6}$/.test(v)) pick.value = v;
            onChange(v);
        });
        row.appendChild(pick);
        row.appendChild(txt);
        wrap.appendChild(row);
        return wrap;
    }

    function buildFieldControl(block, field, path, value, errMap) {
        if (field.type === 'heading') {
            var hd = document.createElement('h4');
            hd.className = 'lx-pb-field-heading';
            hd.textContent = field.label;
            return hd;
        }

        var key = pathToKey(path);
        var wrap = document.createElement('div');
        wrap.className = 'lx-pb-field' + (errMap[key] ? ' has-error' : '');
        wrap.setAttribute('data-field-key', key);

        var updateVal = function (nextVal, rebuildInspector) {
            setPath(block.data, path, nextVal);
            markDirty(block.id + ':' + key);
            refreshFieldErrorInline(block.id, key);
            if (rebuildInspector) {
                renderInspector();
            } else {
                var layerItem = el.paneLayers.querySelector('.lx-pb-layer-item[data-block-id="' + cssEsc(block.id) + '"] .lx-pb-layer-sub');
                if (layerItem) layerItem.textContent = getBlockSnippet(block);
            }
            schedulePreviewSync('block', block.id, false);
        };

        var charCounterEl = null;
        if (field.type !== 'toggle') {
            var lblRow = document.createElement('div');
            lblRow.className = 'lx-pb-field-label';
            var lblSpan = document.createElement('span');
            lblSpan.innerHTML = esc(field.label) + (field.required ? '<span class="lx-pb-req">*</span>' : '');
            lblRow.appendChild(lblSpan);

            if (field.max_length && (field.type === 'text' || field.type === 'textarea')) {
                charCounterEl = document.createElement('span');
                var curLen = String(value || '').length;
                charCounterEl.className = 'lx-pb-char-count' + (curLen > field.max_length ? ' is-over' : '');
                charCounterEl.textContent = curLen + '/' + field.max_length;
                lblRow.appendChild(charCounterEl);
            }
            wrap.appendChild(lblRow);
        }

        var updateCharCounter = function (str) {
            if (!charCounterEl || !field.max_length) return;
            var l = String(str || '').length;
            charCounterEl.textContent = l + '/' + field.max_length;
            charCounterEl.classList.toggle('is-over', l > field.max_length);
        };

        switch (field.type) {
            case 'text':
            case 'url':
            case 'email':
            case 'number': {
                var inp = document.createElement('input');
                inp.type = field.type;
                inp.className = 'lx-pb-input';
                inp.value = value == null ? '' : String(value);
                if (field.placeholder) inp.placeholder = field.placeholder;
                if (field.min !== undefined) inp.min = String(field.min);
                if (field.max !== undefined) inp.max = String(field.max);
                if (field.step !== undefined) inp.step = String(field.step);
                inp.addEventListener('input', function () {
                    updateCharCounter(inp.value);
                    updateVal(field.type === 'number' ? (inp.value === '' ? '' : Number(inp.value)) : inp.value, false);
                });
                wrap.appendChild(inp);
                break;
            }

            case 'textarea': {
                var ta = document.createElement('textarea');
                ta.className = 'lx-pb-textarea';
                ta.rows = field.rows || 3;
                ta.value = value == null ? '' : String(value);
                if (field.placeholder) ta.placeholder = field.placeholder;
                ta.addEventListener('input', function () {
                    updateCharCounter(ta.value);
                    updateVal(ta.value, false);
                });
                wrap.appendChild(ta);
                break;
            }

            case 'wysiwyg': {
                var box = document.createElement('div');
                box.className = 'lx-pb-wysiwyg-wrap';
                var bar = document.createElement('div');
                bar.className = 'lx-pb-wysiwyg-bar';
                var cmds = [
                    { cmd: 'bold', label: 'B' },
                    { cmd: 'italic', label: 'I' },
                    { cmd: 'insertUnorderedList', label: '• List' },
                    { cmd: 'createLink', label: 'Link' },
                    { cmd: 'removeFormat', label: '✕' }
                ];
                var ed = document.createElement('div');
                ed.className = 'lx-pb-wysiwyg-editor';
                ed.contentEditable = 'true';
                ed.innerHTML = String(value || '');

                cmds.forEach(function (c) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.textContent = c.label;
                    b.addEventListener('mousedown', function (ev) {
                        ev.preventDefault();
                        ed.focus();
                        if (c.cmd === 'createLink') {
                            var u = window.prompt('Nhập URL liên kết (https://...):', 'https://');
                            if (u) document.execCommand('createLink', false, u);
                        } else {
                            document.execCommand(c.cmd, false, null);
                        }
                        updateVal(ed.innerHTML, false);
                    });
                    bar.appendChild(b);
                });

                ed.addEventListener('input', function () {
                    updateVal(ed.innerHTML, false);
                });
                box.appendChild(bar);
                box.appendChild(ed);
                wrap.appendChild(box);
                break;
            }

            case 'range': {
                var rrow = document.createElement('div');
                rrow.className = 'lx-pb-range-row';
                var rinp = document.createElement('input');
                rinp.type = 'range';
                rinp.min = String(field.min !== undefined ? field.min : 0);
                rinp.max = String(field.max !== undefined ? field.max : 100);
                rinp.step = String(field.step !== undefined ? field.step : 1);
                rinp.value = String(value !== undefined && value !== '' ? value : (field.default || 0));
                var rval = document.createElement('span');
                rval.className = 'lx-pb-range-val';
                rval.textContent = rinp.value + (field.unit ? ' ' + field.unit : '');
                rinp.addEventListener('input', function () {
                    rval.textContent = rinp.value + (field.unit ? ' ' + field.unit : '');
                    updateVal(Number(rinp.value), false);
                });
                rrow.appendChild(rinp);
                rrow.appendChild(rval);
                wrap.appendChild(rrow);
                break;
            }

            case 'color': {
                var crow = document.createElement('div');
                crow.className = 'lx-pb-color-row';
                var cp = document.createElement('input');
                cp.type = 'color';
                cp.value = sanitizeHex(value, '#1d3f78');
                var ct = document.createElement('input');
                ct.type = 'text';
                ct.className = 'lx-pb-input';
                ct.value = value || '';
                cp.addEventListener('input', function () {
                    ct.value = cp.value;
                    updateVal(cp.value, false);
                });
                ct.addEventListener('input', function () {
                    if (/^#[0-9a-fA-F]{6}$/.test(ct.value.trim())) cp.value = ct.value.trim();
                    updateVal(ct.value.trim(), false);
                });
                crow.appendChild(cp);
                crow.appendChild(ct);
                wrap.appendChild(crow);
                break;
            }

            case 'select': {
                var sel = document.createElement('select');
                sel.className = 'lx-pb-select';
                Object.keys(field.choices || {}).forEach(function (k) {
                    var opt = document.createElement('option');
                    opt.value = k;
                    opt.textContent = field.choices[k];
                    if (String(k) === String(value)) opt.selected = true;
                    sel.appendChild(opt);
                });
                sel.addEventListener('change', function () {
                    updateVal(sel.value, false);
                });
                wrap.appendChild(sel);
                break;
            }

            case 'toggle': {
                var trow = document.createElement('label');
                trow.className = 'lx-pb-toggle-row';
                var tspan = document.createElement('span');
                tspan.textContent = field.label;
                var chk = document.createElement('input');
                chk.type = 'checkbox';
                chk.checked = !!value;
                chk.addEventListener('change', function () {
                    updateVal(chk.checked, false);
                });
                trow.appendChild(tspan);
                trow.appendChild(chk);
                wrap.appendChild(trow);
                break;
            }

            case 'image': {
                var imgVal = (value && typeof value === 'object') ? value : { id: 0, url: '', alt: '' };
                var ictrl = document.createElement('div');
                ictrl.className = 'lx-pb-img-control';
                if (imgVal.url) {
                    var thumb = document.createElement('img');
                    thumb.src = imgVal.url;
                    thumb.className = 'lx-pb-img-thumb';
                    thumb.alt = imgVal.alt || '';
                    ictrl.appendChild(thumb);
                }
                var btns = document.createElement('div');
                btns.className = 'lx-pb-img-btns';
                var pickBtn = document.createElement('button');
                pickBtn.type = 'button';
                pickBtn.className = 'lx-pb-btn-sm lx-pb-btn-sm--primary';
                pickBtn.textContent = imgVal.url ? 'Đổi ảnh' : 'Chọn ảnh';
                pickBtn.addEventListener('click', function () {
                    openMediaPicker(false, function (picked) {
                        updateVal({ id: picked.id, url: picked.url, alt: imgVal.alt || picked.alt || '' }, true);
                    });
                });
                btns.appendChild(pickBtn);
                if (imgVal.url) {
                    var rmBtn = document.createElement('button');
                    rmBtn.type = 'button';
                    rmBtn.className = 'lx-pb-btn-sm lx-pb-btn-sm--danger';
                    rmBtn.textContent = 'Gỡ';
                    rmBtn.addEventListener('click', function () {
                        updateVal({ id: 0, url: '', alt: '' }, true);
                    });
                    btns.appendChild(rmBtn);
                }
                ictrl.appendChild(btns);

                if (imgVal.url) {
                    var altInp = document.createElement('input');
                    altInp.type = 'text';
                    altInp.className = 'lx-pb-input';
                    altInp.style.marginTop = '7px';
                    altInp.placeholder = 'Mô tả SEO (Alt text)';
                    altInp.value = imgVal.alt || '';
                    altInp.addEventListener('input', function () {
                        imgVal.alt = altInp.value;
                        updateVal({ id: imgVal.id || 0, url: imgVal.url || '', alt: altInp.value }, false);
                    });
                    ictrl.appendChild(altInp);
                }
                wrap.appendChild(ictrl);
                break;
            }

            case 'gallery': {
                var gal = Array.isArray(value) ? value : [];
                var gwrap = document.createElement('div');
                gwrap.className = 'lx-pb-img-control';
                if (gal.length) {
                    var grid = document.createElement('div');
                    grid.className = 'lx-pb-gal-grid';
                    gal.forEach(function (gItem, gIdx) {
                        var cell = document.createElement('div');
                        cell.className = 'lx-pb-gal-cell';
                        var img = document.createElement('img');
                        img.src = gItem.url || '';
                        img.className = 'lx-pb-gal-img';
                        var x = document.createElement('button');
                        x.type = 'button';
                        x.textContent = '×';
                        x.className = 'lx-pb-gal-remove';
                        x.addEventListener('click', function () {
                            var next = gal.slice();
                            next.splice(gIdx, 1);
                            updateVal(next, true);
                        });
                        cell.appendChild(img);
                        cell.appendChild(x);
                        grid.appendChild(cell);
                    });
                    gwrap.appendChild(grid);
                }
                var addGalBtn = document.createElement('button');
                addGalBtn.type = 'button';
                addGalBtn.className = 'lx-pb-btn-sm lx-pb-btn-sm--full';
                addGalBtn.textContent = '+ Thêm ảnh vào bộ sưu tập';
                addGalBtn.addEventListener('click', function () {
                    openMediaPicker(true, function (pickedList) {
                        var max = field.max_items || 24;
                        var next = gal.concat(pickedList).slice(0, max);
                        updateVal(next, true);
                    });
                });
                gwrap.appendChild(addGalBtn);
                wrap.appendChild(gwrap);
                break;
            }

            case 'link': {
                var lv = (value && typeof value === 'object') ? value : { text: '', url: '', new_tab: false };
                var lbox = document.createElement('div');
                lbox.className = 'lx-pb-link-box';
                var lText = document.createElement('input');
                lText.type = 'text';
                lText.className = 'lx-pb-input';
                lText.placeholder = 'Nhãn nút (VD: Nhận tư vấn)';
                lText.value = lv.text || '';
                var lUrl = document.createElement('input');
                lUrl.type = 'text';
                lUrl.className = 'lx-pb-input';
                lUrl.placeholder = 'URL (https://..., #pricing, tel:...)';
                lUrl.value = lv.url || '';
                var lTabLbl = document.createElement('label');
                lTabLbl.className = 'lx-pb-link-check';
                var lTab = document.createElement('input');
                lTab.type = 'checkbox';
                lTab.checked = !!lv.new_tab;
                lTabLbl.appendChild(lTab);
                lTabLbl.appendChild(document.createTextNode('Mở ở tab mới'));

                var emitLink = function () {
                    updateVal({ text: lText.value, url: lUrl.value, new_tab: lTab.checked }, false);
                };
                lText.addEventListener('input', emitLink);
                lUrl.addEventListener('input', emitLink);
                lTab.addEventListener('change', emitLink);

                lbox.appendChild(lText);
                lbox.appendChild(lUrl);
                lbox.appendChild(lTabLbl);
                wrap.appendChild(lbox);
                break;
            }

            case 'icon': {
                var curIcon = sanitizeIcon(value);
                var ibtn = document.createElement('button');
                ibtn.type = 'button';
                ibtn.className = 'lx-pb-icon-btn';
                ibtn.innerHTML = '<span class="dashicons ' + esc(curIcon) + '"></span><span>' + esc(curIcon) + '</span>';
                ibtn.addEventListener('click', function () {
                    openIconModal(function (pickedIcon) {
                        updateVal(pickedIcon, true);
                    });
                });
                wrap.appendChild(ibtn);
                break;
            }

            case 'repeater': {
                var rows = Array.isArray(value) ? value : [];
                var repList = document.createElement('div');
                repList.className = 'lx-pb-rep-list';
                var repKey = block.id + ':' + key;

                rows.forEach(function (rowObj, idx) {
                    var itemBox = document.createElement('div');
                    itemBox.className = 'lx-pb-rep-item';
                    var itemKey = repKey + ':' + idx;
                    var isOpen = !!state.openRepeaterMap[itemKey];

                    var head = document.createElement('div');
                    head.className = 'lx-pb-rep-head';
                    var titleFld = field.item_title_field || (field.fields && field.fields[0] ? field.fields[0].name : '');
                    var headTitle = (titleFld && rowObj && rowObj[titleFld]) ? String(rowObj[titleFld]) : ('Mục #' + (idx + 1));

                    var tSpan = document.createElement('span');
                    tSpan.className = 'lx-pb-rep-head-title';
                    tSpan.textContent = (idx + 1) + '. ' + headTitle;

                    var acts = document.createElement('div');
                    acts.className = 'lx-pb-layer-actions';

                    var makeAct = function (iconCls, titleTxt, fn, danger) {
                        var ab = document.createElement('button');
                        ab.type = 'button';
                        ab.className = 'lx-pb-mini-btn' + (danger ? ' is-danger' : '');
                        ab.title = titleTxt;
                        ab.innerHTML = '<span class="dashicons ' + iconCls + '"></span>';
                        ab.addEventListener('click', function (ev) {
                            ev.stopPropagation();
                            fn();
                        });
                        return ab;
                    };

                    if (idx > 0) {
                        acts.appendChild(makeAct('dashicons-arrow-up-alt2', 'Lên', function () {
                            var next = clone(rows);
                            var tmp = next.splice(idx, 1)[0];
                            next.splice(idx - 1, 0, tmp);
                            updateVal(next, true);
                        }));
                    }
                    if (idx < rows.length - 1) {
                        acts.appendChild(makeAct('dashicons-arrow-down-alt2', 'Xuống', function () {
                            var next = clone(rows);
                            var tmp = next.splice(idx, 1)[0];
                            next.splice(idx + 1, 0, tmp);
                            updateVal(next, true);
                        }));
                    }
                    if (!field.min_items || rows.length > field.min_items) {
                        acts.appendChild(makeAct('dashicons-trash', 'Xóa mục', function () {
                            var next = clone(rows);
                            next.splice(idx, 1);
                            updateVal(next, true);
                        }, true));
                    }

                    head.appendChild(tSpan);
                    head.appendChild(acts);

                    var body = document.createElement('div');
                    body.className = 'lx-pb-rep-body';
                    if (!isOpen) body.setAttribute('hidden', '');

                    head.addEventListener('click', function () {
                        var nowOpen = body.hasAttribute('hidden');
                        state.openRepeaterMap[itemKey] = nowOpen;
                        if (nowOpen) body.removeAttribute('hidden');
                        else body.setAttribute('hidden', '');
                    });

                    (field.fields || []).forEach(function (sf) {
                        var sfPath = path.concat([idx, sf.name]);
                        body.appendChild(buildFieldControl(block, sf, sfPath, rowObj ? rowObj[sf.name] : undefined, errMap));
                    });

                    itemBox.appendChild(head);
                    itemBox.appendChild(body);
                    repList.appendChild(itemBox);
                });

                wrap.appendChild(repList);

                if (!field.max_items || rows.length < field.max_items) {
                    var addRowBtn = document.createElement('button');
                    addRowBtn.type = 'button';
                    addRowBtn.className = 'lx-pb-btn-sm lx-pb-btn-sm--full';
                    addRowBtn.textContent = field.button_label || '+ Thêm mục';
                    addRowBtn.addEventListener('click', function () {
                        var newRow = {};
                        (field.fields || []).forEach(function (sf) {
                            if (sf.type !== 'heading') {
                                newRow[sf.name] = emptyValueForField(sf);
                            }
                        });
                        var next = clone(rows);
                        next.push(newRow);
                        state.openRepeaterMap[repKey + ':' + (next.length - 1)] = true;
                        updateVal(next, true);
                    });
                    wrap.appendChild(addRowBtn);
                }
                break;
            }
        }

        if (field.help) {
            var help = document.createElement('div');
            help.className = 'lx-pb-help';
            help.textContent = field.help;
            wrap.appendChild(help);
        }

        if (errMap[key]) {
            var errEl = document.createElement('div');
            errEl.className = 'lx-pb-err-msg';
            errEl.textContent = errMap[key];
            wrap.appendChild(errEl);
        }

        return wrap;
    }

    /* ── Render: Settings Pane (Global Colors, Google Fonts, Layout, Revisions) ── */
    function loadStudioGoogleFont(fontName) {
        var catalog = cfg.googleFonts || {};
        var entry = catalog[fontName];
        if (!entry || !entry.family || !/^[A-Za-z0-9 ]+$/.test(entry.family)) return;
        var id = 'lx-pb-studio-gf-' + entry.family.toLowerCase().replace(/\s+/g, '-');
        if (document.getElementById(id)) return;
        var link = document.createElement('link');
        link.id = id;
        link.rel = 'stylesheet';
        link.href = 'https://fonts.googleapis.com/css2?family=' + encodeURIComponent(entry.family).replace(/%20/g, '+') + ':wght@' + entry.weights + '&display=swap';
        document.head.appendChild(link);
    }

    function renderSettings() {
        if (!el.paneSettings) return;
        var s = state.doc.settings || {};
        var frag = document.createDocumentFragment();
        var fontCatalog = cfg.googleFonts || {};
        var presets = Array.isArray(cfg.colorPresets) ? cfg.colorPresets : [];

        // ── Card 1: Màu sắc chung (LUÔN hiển thị rõ ràng) ──
        var colorCard = document.createElement('div');
        colorCard.className = 'lx-pb-settings-card';

        var colorHead = document.createElement('div');
        colorHead.className = 'lx-pb-settings-head';
        var colorTitle = document.createElement('h4');
        colorTitle.textContent = 'Màu sắc chung';
        var colorBadge = document.createElement('span');
        colorBadge.className = 'lx-pb-settings-badge' + (s.use_custom_colors ? ' is-custom' : '');
        colorBadge.textContent = s.use_custom_colors ? 'Đang tùy chỉnh' : 'Theo WooCommerce';
        colorHead.appendChild(colorTitle);
        colorHead.appendChild(colorBadge);
        colorCard.appendChild(colorHead);

        if (presets.length) {
            var presetRow = document.createElement('div');
            presetRow.className = 'lx-pb-preset-row';
            presets.forEach(function (pr) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'lx-pb-preset-btn';
                var dots = document.createElement('span');
                dots.className = 'lx-pb-preset-dots';
                [pr.primary, pr.accent].forEach(function (hex) {
                    var dot = document.createElement('span');
                    dot.className = 'lx-pb-preset-dot';
                    dot.style.backgroundColor = hex;
                    dots.appendChild(dot);
                });
                btn.appendChild(dots);
                btn.appendChild(document.createTextNode(pr.label));
                btn.addEventListener('click', function () {
                    s.use_custom_colors = true;
                    s.primary_color = pr.primary;
                    s.accent_color = pr.accent;
                    s.surface_color = pr.surface;
                    s.text_color = pr.text;
                    markDirty('');
                    syncSettingsInstant();
                    renderSettings();
                    toast('Đã áp dụng bảng màu "' + pr.label + '".', 'success');
                });
                presetRow.appendChild(btn);
            });
            colorCard.appendChild(presetRow);
        }

        var markCustomColor = function () {
            if (!s.use_custom_colors) {
                s.use_custom_colors = true;
                colorBadge.className = 'lx-pb-settings-badge is-custom';
                colorBadge.textContent = 'Đang tùy chỉnh';
            }
        };

        var colorGrid = document.createElement('div');
        colorGrid.className = 'lx-pb-row-2';
        colorGrid.appendChild(makeColorField('Màu chính (Primary)', s.primary_color || '#1d3f78', function (val) {
            s.primary_color = val;
            markCustomColor();
            markDirty('sc_primary');
            syncSettingsInstant();
        }));
        colorGrid.appendChild(makeColorField('Màu nhấn (Accent)', s.accent_color || '#0284c7', function (val) {
            s.accent_color = val;
            markCustomColor();
            markDirty('sc_accent');
            syncSettingsInstant();
        }));
        colorCard.appendChild(colorGrid);

        var colorGrid2 = document.createElement('div');
        colorGrid2.className = 'lx-pb-row-2';
        colorGrid2.appendChild(makeColorField('Nền phụ (Surface)', s.surface_color || '#f8fafc', function (val) {
            s.surface_color = val;
            markCustomColor();
            markDirty('sc_surface');
            syncSettingsInstant();
        }));
        colorGrid2.appendChild(makeColorField('Màu chữ chính', s.text_color || '#0f172a', function (val) {
            s.text_color = val;
            markCustomColor();
            markDirty('sc_text');
            syncSettingsInstant();
        }));
        colorCard.appendChild(colorGrid2);

        if (s.use_custom_colors) {
            var resetColorBtn = document.createElement('button');
            resetColorBtn.type = 'button';
            resetColorBtn.className = 'lx-pb-btn-sm lx-pb-btn-sm--full';
            resetColorBtn.textContent = '↺ Dùng lại màu mặc định WooCommerce / Theme';
            resetColorBtn.addEventListener('click', function () {
                s.use_custom_colors = false;
                s.primary_color = '#1d3f78';
                s.accent_color = '#0284c7';
                s.surface_color = '#f8fafc';
                s.text_color = '#0f172a';
                s.border_radius = 8;
                markDirty('');
                syncSettingsInstant();
                renderSettings();
                toast('Đã khôi phục kế thừa màu từ WooCommerce / Theme.', 'success');
            });
            colorCard.appendChild(resetColorBtn);
        }
        frag.appendChild(colorCard);

        // ── Card 2: Font chữ (Google Fonts ưu tiên tiếng Việt) ──
        var fontCard = document.createElement('div');
        fontCard.className = 'lx-pb-settings-card';

        var fontHead = document.createElement('div');
        fontHead.className = 'lx-pb-settings-head';
        var fontTitle = document.createElement('h4');
        fontTitle.textContent = 'Font chữ (Google Fonts)';
        var fontBadge = document.createElement('span');
        var hasCustomFont = !!(s.body_font || s.heading_font);
        fontBadge.className = 'lx-pb-settings-badge' + (hasCustomFont ? ' is-custom' : '');
        fontBadge.textContent = hasCustomFont ? 'Google Fonts' : 'Theo WooCommerce';
        fontHead.appendChild(fontTitle);
        fontHead.appendChild(fontBadge);
        fontCard.appendChild(fontHead);

        var fontChoices = {};
        Object.keys(fontCatalog).forEach(function (k) {
            var fc = fontCatalog[k];
            fontChoices[k] = fc.note && k !== '' ? (fc.label + ' — ' + fc.note) : fc.label;
        });

        var sampleBox = document.createElement('div');
        sampleBox.className = 'lx-pb-font-preview';
        var sampleHead = document.createElement('div');
        sampleHead.className = 'lx-pb-font-preview-head';
        sampleHead.textContent = 'Tiêu đề mẫu tiếng Việt 2027';
        var sampleBody = document.createElement('div');
        sampleBody.className = 'lx-pb-font-preview-body';
        sampleBody.textContent = 'Nội dung mượt mà, rõ dấu tiếng Việt trên Desktop & Mobile.';
        sampleBox.appendChild(sampleHead);
        sampleBox.appendChild(sampleBody);

        var refreshSample = function () {
            if (s.body_font && fontCatalog[s.body_font]) {
                loadStudioGoogleFont(s.body_font);
                sampleBody.style.fontFamily = "'" + fontCatalog[s.body_font].family + "', " + fontCatalog[s.body_font].fallback;
            } else {
                sampleBody.style.fontFamily = '';
            }
            var hf = s.heading_font || s.body_font;
            if (hf && fontCatalog[hf]) {
                loadStudioGoogleFont(hf);
                sampleHead.style.fontFamily = "'" + fontCatalog[hf].family + "', " + fontCatalog[hf].fallback;
            } else {
                sampleHead.style.fontFamily = '';
            }
            sampleHead.style.fontWeight = s.heading_weight || '700';
            sampleBody.style.fontSize = s.base_font_size ? (Math.max(12, Math.min(18, parseInt(s.base_font_size, 10) - 2)) + 'px') : '';
            var activeGf = !!(s.body_font || s.heading_font);
            fontBadge.className = 'lx-pb-settings-badge' + (activeGf ? ' is-custom' : '');
            fontBadge.textContent = activeGf ? 'Google Fonts' : 'Theo WooCommerce';
        };

        fontCard.appendChild(makeSelectField('Font nội dung (Body)', s.body_font || '', fontChoices, function (val) {
            s.body_font = val;
            markDirty('');
            refreshSample();
            syncSettingsInstant();
        }));

        var headingChoices = Object.assign({}, fontChoices);
        if (headingChoices[''] !== undefined) {
            headingChoices[''] = 'Giống Font nội dung / Mặc định';
        }
        fontCard.appendChild(makeSelectField('Font tiêu đề (H1–H3)', s.heading_font || '', headingChoices, function (val) {
            s.heading_font = val;
            markDirty('');
            refreshSample();
            syncSettingsInstant();
        }));

        var typoRow = document.createElement('div');
        typoRow.className = 'lx-pb-row-2';
        typoRow.appendChild(makeSelectField('Cỡ chữ cơ bản', String(s.base_font_size || 0), {
            '0': 'Mặc định (16px)',
            '14': 'Nhỏ (14px)',
            '15': 'Gọn (15px)',
            '16': 'Chuẩn (16px)',
            '17': 'Thoáng (17px)',
            '18': 'Lớn (18px)'
        }, function (val) {
            s.base_font_size = parseInt(val, 10) || 0;
            markDirty('');
            refreshSample();
            syncSettingsInstant();
        }));
        typoRow.appendChild(makeSelectField('Độ đậm tiêu đề', s.heading_weight || '700', {
            '600': 'Vừa (600)',
            '700': 'Đậm (700)',
            '800': 'Rất đậm (800)'
        }, function (val) {
            s.heading_weight = val;
            markDirty('');
            refreshSample();
            syncSettingsInstant();
        }));
        fontCard.appendChild(typoRow);
        refreshSample();
        fontCard.appendChild(sampleBox);
        frag.appendChild(fontCard);

        // ── Card 3: Bố cục & Hiển thị ──
        var layoutCard = document.createElement('div');
        layoutCard.className = 'lx-pb-settings-card';
        var layoutHead = document.createElement('div');
        layoutHead.className = 'lx-pb-settings-head';
        var layoutTitle = document.createElement('h4');
        layoutTitle.textContent = 'Bố cục & Hiển thị';
        layoutHead.appendChild(layoutTitle);
        layoutCard.appendChild(layoutHead);

        layoutCard.appendChild(makeSelectField('Chế độ hiển thị ngoài frontend', s.render_mode || 'canvas', {
            canvas: 'Full-width Canvas (giữ Header/Footer, ẩn title/sidebar)',
            content: 'Trong the_content (giữ bố cục page.php của theme)'
        }, function (val) {
            s.render_mode = val;
            markDirty('');
            syncSettingsInstant();
        }));

        var layoutRow = document.createElement('div');
        layoutRow.className = 'lx-pb-row-2';
        layoutRow.appendChild(makeSimpleInputField('Độ rộng tối đa (px)', String(s.max_width || 1200), 'number', '1200', function (val) {
            var n = Math.max(840, Math.min(1600, parseInt(val, 10) || 1200));
            s.max_width = n;
            markDirty('sc_mw');
            syncSettingsInstant();
        }));
        layoutRow.appendChild(makeSimpleInputField('Bo góc nút (px)', String(s.border_radius !== undefined ? s.border_radius : 8), 'number', '8', function (val) {
            var n = Math.max(0, Math.min(28, parseInt(val, 10) || 0));
            s.border_radius = n;
            markCustomColor();
            markDirty('sc_rad');
            syncSettingsInstant();
        }));
        layoutCard.appendChild(layoutRow);
        frag.appendChild(layoutCard);

        // Custom CSS
        var cssWrap = document.createElement('div');
        cssWrap.className = 'lx-pb-field';
        var cssLbl = document.createElement('div');
        cssLbl.className = 'lx-pb-field-label';
        cssLbl.textContent = 'Custom CSS riêng cho trang này';
        cssWrap.appendChild(cssLbl);
        var cssTa = document.createElement('textarea');
        cssTa.className = 'lx-pb-textarea';
        cssTa.rows = 5;
        cssTa.style.fontFamily = 'ui-monospace, Consolas, monospace';
        cssTa.style.fontSize = '11.5px';
        cssTa.value = s.custom_css || '';
        cssTa.placeholder = '.lx-pb-block-hero .lx-pb-h1 { letter-spacing: -0.03em; }';
        if (!cfg.canCustomCss) {
            cssTa.disabled = true;
            var cssNote = document.createElement('div');
            cssNote.className = 'lx-pb-help';
            cssNote.textContent = 'Chỉ tài khoản có quyền unfiltered_html mới chỉnh sửa được Custom CSS.';
            cssWrap.appendChild(cssTa);
            cssWrap.appendChild(cssNote);
        } else {
            cssTa.addEventListener('input', function () {
                s.custom_css = cssTa.value;
                markDirty('sc_css');
                syncSettingsInstant();
            });
            cssWrap.appendChild(cssTa);
        }
        frag.appendChild(cssWrap);

        // Revisions
        var revBox = document.createElement('div');
        revBox.className = 'lx-pb-starter-box';
        var revTitle = document.createElement('h4');
        revTitle.textContent = 'Lịch sử phiên bản đã xuất bản (' + state.revisions.length + ')';
        revBox.appendChild(revTitle);

        if (!state.revisions.length) {
            var emptyRev = document.createElement('div');
            emptyRev.className = 'lx-pb-help';
            emptyRev.textContent = 'Lịch sử sẽ tự động lưu mỗi khi bạn Xuất bản trang từ lần thứ 2 trở đi.';
            revBox.appendChild(emptyRev);
        } else {
            var list = document.createElement('div');
            list.className = 'lx-pb-rev-list';
            state.revisions.forEach(function (rev) {
                var row = document.createElement('div');
                row.className = 'lx-pb-rev-item';
                var info = document.createElement('div');
                info.innerHTML = '<strong>' + esc(formatDate(rev.saved_at)) + '</strong>'
                    + '<span>' + esc(rev.author || 'Admin') + ' · ' + esc(String(rev.block_count || 0)) + ' block</span>';
                var rbtn = document.createElement('button');
                rbtn.type = 'button';
                rbtn.className = 'lx-pb-btn-sm';
                rbtn.textContent = 'Khôi phục';
                rbtn.addEventListener('click', function () {
                    restoreRevision(rev.id);
                });
                row.appendChild(info);
                row.appendChild(rbtn);
                list.appendChild(row);
            });
            revBox.appendChild(list);
        }
        frag.appendChild(revBox);

        el.paneSettings.innerHTML = '';
        el.paneSettings.appendChild(frag);
    }

    /* ── Media Library & Icon Modal ──────────────────────────────────── */
    function openMediaPicker(multiple, callback) {
        if (!window.wp || !window.wp.media) {
            toast('Không tìm thấy WordPress Media Library.', 'error');
            return;
        }
        var frame = window.wp.media({
            title: multiple ? 'Chọn nhiều ảnh' : 'Chọn hình ảnh',
            button: { text: 'Sử dụng ảnh này' },
            multiple: !!multiple,
            library: { type: 'image' }
        });
        frame.on('select', function () {
            var selection = frame.state().get('selection');
            if (multiple) {
                var list = selection.toJSON().map(function (att) {
                    var sz = att.sizes && (att.sizes.large || att.sizes.medium || att.sizes.full);
                    return { id: att.id || 0, url: (sz ? sz.url : att.url) || '', alt: att.alt || '' };
                });
                callback(list);
            } else {
                var att = selection.first().toJSON();
                var sz = att.sizes && (att.sizes.large || att.sizes.medium || att.sizes.full);
                callback({ id: att.id || 0, url: (sz ? sz.url : att.url) || '', alt: att.alt || '' });
            }
        });
        frame.open();
    }

    function renderIconGrid(query) {
        var q = String(query || '').trim().toLowerCase();
        var icons = cfg.icons || [];
        var html = '';
        icons.forEach(function (ic) {
            if (q && (ic.label + ' ' + ic.value).toLowerCase().indexOf(q) === -1) return;
            html += '<button type="button" class="lx-pb-icon-choice" data-pick-icon="' + esc(ic.value) + '">'
                + '<span class="dashicons ' + esc(ic.value) + '"></span>'
                + '<span>' + esc(ic.label) + '</span>'
                + '</button>';
        });
        el.iconGrid.innerHTML = html || '<div class="lx-pb-icon-empty">Không có icon phù hợp.</div>';
    }

    function openIconModal(cb) {
        state.iconCallback = cb;
        el.iconSearch.value = '';
        renderIconGrid('');
        el.iconModal.removeAttribute('hidden');
        setTimeout(function () { el.iconSearch.focus(); }, 30);
    }

    function closeIconModal() {
        el.iconModal.setAttribute('hidden', '');
        state.iconCallback = null;
    }

    /* ── Save Draft / Publish / Revision / Export / Import ───────────── */
    function saveDraft() {
        if (state.saving) return;
        state.saving = true;
        el.saveBtn.disabled = true;
        updateStatusPill();

        ajaxPost('lx_pb_save_draft', { document: JSON.stringify(state.doc) })
            .then(function (res) {
                state.saving = false;
                el.saveBtn.disabled = false;
                if (res.json && res.json.success && res.json.data) {
                    state.doc = res.json.data.document;
                    state.dirty = false;
                    state.hasDraft = !!res.json.data.has_draft;
                    state.validation = res.json.data.validation || [];
                    renderValidationBar();
                    updateLayerErrorDots();
                    updateStatusPill();
                    toast(res.json.data.message || 'Đã lưu nháp.', 'success');
                } else {
                    updateStatusPill();
                    toast((res.json && res.json.data && res.json.data.message) || 'Lưu nháp thất bại.', 'error');
                }
            })
            .catch(function () {
                state.saving = false;
                el.saveBtn.disabled = false;
                updateStatusPill();
                toast('Lỗi kết nối khi lưu nháp.', 'error');
            });
    }

    function publishPage() {
        if (state.saving) return;
        var clientErrs = runClientValidation();
        if (clientErrs.length > 0) {
            el.valList.removeAttribute('hidden');
            selectBlock(clientErrs[0].block_id, { scroll: true, openInspector: true });
            toast('Chưa thể xuất bản: vui lòng sửa ' + clientErrs.length + ' lỗi nhập liệu.', 'error');
            return;
        }

        state.saving = true;
        el.publishBtn.disabled = true;
        updateStatusPill();

        ajaxPost('lx_pb_publish', { document: JSON.stringify(state.doc) })
            .then(function (res) {
                state.saving = false;
                el.publishBtn.disabled = false;
                if (res.json && res.json.success && res.json.data) {
                    state.doc = res.json.data.document;
                    state.dirty = false;
                    state.hasDraft = false;
                    cfg.enabled = true;
                    state.revisions = res.json.data.revisions || state.revisions;
                    state.validation = [];
                    renderValidationBar();
                    updateLayerErrorDots();
                    if (state.activeTab === 'settings') renderSettings();
                    updateStatusPill();
                    toast(res.json.data.message || 'Đã xuất bản thành công!', 'success');
                } else {
                    if (res.json && res.json.data && Array.isArray(res.json.data.validation)) {
                        state.validation = res.json.data.validation;
                        renderValidationBar();
                        el.valList.removeAttribute('hidden');
                        updateLayerErrorDots();
                    }
                    updateStatusPill();
                    toast((res.json && res.json.data && res.json.data.message) || 'Xuất bản thất bại.', 'error');
                }
            })
            .catch(function () {
                state.saving = false;
                el.publishBtn.disabled = false;
                updateStatusPill();
                toast('Lỗi kết nối khi xuất bản.', 'error');
            });
    }

    function restoreRevision(revId) {
        if (!window.confirm('Khôi phục phiên bản này về bản Nháp hiện tại?')) return;
        ajaxPost('lx_pb_restore_revision', { revision_id: revId }).then(function (res) {
            if (res.json && res.json.success && res.json.data) {
                state.doc = res.json.data.document;
                state.dirty = false;
                state.hasDraft = !!res.json.data.has_draft;
                state.validation = res.json.data.validation || [];
                state.selectedId = state.doc.blocks[0] ? state.doc.blocks[0].id : null;
                pushHistory('');
                renderValidationBar();
                renderLayers();
                renderSettings();
                postToIframe({ type: 'render-all', html: res.json.data.html, settings: state.doc.settings, selectedId: state.selectedId || '' });
                updateStatusPill();
                toast(res.json.data.message || 'Đã khôi phục về bản nháp.', 'success');
            } else {
                toast((res.json && res.json.data && res.json.data.message) || 'Không thể khôi phục phiên bản.', 'error');
            }
        });
    }

    function exportJson() {
        ajaxPost('lx_pb_export_json', {}).then(function (res) {
            if (res.json && res.json.success && res.json.data) {
                var blob = new Blob([JSON.stringify(res.json.data.payload, null, 2)], { type: 'application/json;charset=utf-8' });
                var url = URL.createObjectURL(blob);
                var a = document.createElement('a');
                a.href = url;
                a.download = res.json.data.filename || ('lx-builder-page-' + cfg.pageId + '.json');
                document.body.appendChild(a);
                a.click();
                a.parentNode.removeChild(a);
                URL.revokeObjectURL(url);
                toast('Đã xuất file JSON.', 'success');
            } else {
                toast('Xuất JSON thất bại.', 'error');
            }
        });
    }

    function importJsonFile(file) {
        if (!file) return;
        if (file.size > 2 * 1024 * 1024) {
            toast('File JSON vượt quá 2 MB.', 'error');
            return;
        }
        var reader = new FileReader();
        reader.onload = function () {
            ajaxPost('lx_pb_import_json', { json: String(reader.result || '') }).then(function (res) {
                if (res.json && res.json.success && res.json.data) {
                    state.doc = res.json.data.document;
                    state.dirty = false;
                    state.hasDraft = !!res.json.data.has_draft;
                    state.validation = res.json.data.validation || [];
                    state.selectedId = state.doc.blocks[0] ? state.doc.blocks[0].id : null;
                    pushHistory('');
                    renderValidationBar();
                    renderLayers();
                    if (state.activeTab === 'inspector') renderInspector();
                    if (state.activeTab === 'settings') renderSettings();
                    postToIframe({ type: 'render-all', html: res.json.data.html, settings: state.doc.settings, selectedId: state.selectedId || '' });
                    updateStatusPill();
                    var msg = res.json.data.message || 'Đã nhập JSON vào bản Nháp.';
                    if (res.json.data.skipped && res.json.data.skipped.length) {
                        msg += ' (Bỏ qua block chưa đăng ký: ' + res.json.data.skipped.join(', ') + ')';
                    }
                    toast(msg, 'success');
                } else {
                    toast((res.json && res.json.data && res.json.data.message) || 'Import JSON thất bại.', 'error');
                }
            });
        };
        reader.readAsText(file, 'utf-8');
    }

    /* ── Page Switcher Dropdown ──────────────────────────────────────── */
    function renderPageSwitcher() {
        var list = cfg.allPages || [];
        var html = '';
        list.forEach(function (p) {
            html += '<a class="lx-pb-dropdown-item' + (p.id === cfg.pageId ? ' is-current' : '') + '" href="' + esc(p.edit_url) + '">'
                + '<span class="dashicons ' + (p.enabled ? 'dashicons-layout' : 'dashicons-admin-page') + '"></span>'
                + '<span>' + esc(p.title) + '</span>'
                + '</a>';
        });
        el.pageDropdown.innerHTML = html;
    }

    /* ── Event Bindings ──────────────────────────────────────────────── */
    // Topbar tabs
    el.studio.addEventListener('click', function (e) {
        var tabBtn = e.target.closest('.lx-pb-tab[data-tab]');
        if (tabBtn) {
            switchTab(tabBtn.getAttribute('data-tab'));
            return;
        }

        var devBtn = e.target.closest('.lx-pb-device-btn[data-device]');
        if (devBtn) {
            var dev = devBtn.getAttribute('data-device');
            state.device = dev;
            var all = el.studio.querySelectorAll('.lx-pb-device-btn');
            for (var i = 0; i < all.length; i++) {
                all[i].classList.toggle('is-active', all[i] === devBtn);
            }
            el.iframeShell.setAttribute('data-device', dev);
            el.viewportLabel.textContent = dev === 'mobile' ? 'Mobile · 390px' : (dev === 'tablet' ? 'Tablet · 768px' : 'Desktop · 100%');
            return;
        }

        var catBtn = e.target.closest('.lx-pb-cat-pill[data-cat]');
        if (catBtn) {
            state.libCategory = catBtn.getAttribute('data-cat');
            renderLibrary();
            return;
        }

        var addBtn = e.target.closest('[data-add-block]');
        if (addBtn) {
            addBlock(addBtn.getAttribute('data-add-block'));
            return;
        }

        var starterBtn = e.target.closest('[data-apply-starter]');
        if (starterBtn) {
            applyStarterLayout(starterBtn.getAttribute('data-apply-starter'));
            return;
        }

        if (e.target.closest('[data-go-library]')) {
            switchTab('library');
            return;
        }

        if (e.target.closest('[data-go-layers]')) {
            switchTab('layers');
            return;
        }

        var subBtn = e.target.closest('.lx-pb-subtab[data-subtab]');
        if (subBtn) {
            state.inspectorSubTab = subBtn.getAttribute('data-subtab');
            renderInspector();
            return;
        }

        var inspAct = e.target.closest('[data-insp-act]');
        if (inspAct && state.selectedId) {
            var ia = inspAct.getAttribute('data-insp-act');
            if (ia === 'toggle') toggleBlockVisibility(state.selectedId);
            else if (ia === 'dup') duplicateBlock(state.selectedId);
            else if (ia === 'del') deleteBlock(state.selectedId);
            return;
        }

        var jumpBtn = e.target.closest('[data-jump-block]');
        if (jumpBtn) {
            selectBlock(jumpBtn.getAttribute('data-jump-block'), { scroll: true, openInspector: true });
            return;
        }

        var pickIcon = e.target.closest('[data-pick-icon]');
        if (pickIcon && state.iconCallback) {
            var cb = state.iconCallback;
            var icVal = pickIcon.getAttribute('data-pick-icon');
            closeIconModal();
            cb(icVal);
            return;
        }

        if (e.target.closest('[data-close-icon-modal]')) {
            closeIconModal();
            return;
        }

        // Layer actions / selection
        var layerItem = e.target.closest('.lx-pb-layer-item[data-block-id]');
        if (layerItem) {
            var lid = layerItem.getAttribute('data-block-id');
            var lAct = e.target.closest('[data-layer-act]');
            if (lAct) {
                e.stopPropagation();
                var act = lAct.getAttribute('data-layer-act');
                if (act === 'up') moveBlock(lid, -1);
                else if (act === 'down') moveBlock(lid, 1);
                else if (act === 'toggle') toggleBlockVisibility(lid);
                else if (act === 'dup') duplicateBlock(lid);
                else if (act === 'del') deleteBlock(lid);
            } else {
                selectBlock(lid, { scroll: true, openInspector: true });
            }
            return;
        }

        // Close dropdowns on outside click
        if (!e.target.closest('.lx-pb-page-switcher')) el.pageDropdown.setAttribute('hidden', '');
        if (!e.target.closest('.lx-pb-more-wrap')) el.toolsDropdown.setAttribute('hidden', '');
    });

    // Layers Drag & Drop
    el.paneLayers.addEventListener('dragstart', function (e) {
        var item = e.target.closest('.lx-pb-layer-item[data-block-id]');
        if (!item) return;
        state.dragSourceId = item.getAttribute('data-block-id');
        item.classList.add('is-dragging');
        if (e.dataTransfer) {
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', state.dragSourceId);
        }
    });
    el.paneLayers.addEventListener('dragover', function (e) {
        var item = e.target.closest('.lx-pb-layer-item[data-block-id]');
        if (!item || !state.dragSourceId) return;
        e.preventDefault();
        var all = el.paneLayers.querySelectorAll('.is-drag-over');
        for (var i = 0; i < all.length; i++) all[i].classList.remove('is-drag-over');
        if (item.getAttribute('data-block-id') !== state.dragSourceId) {
            item.classList.add('is-drag-over');
        }
    });
    el.paneLayers.addEventListener('drop', function (e) {
        var item = e.target.closest('.lx-pb-layer-item[data-block-id]');
        if (!item || !state.dragSourceId) return;
        e.preventDefault();
        var tgtId = item.getAttribute('data-block-id');
        var srcId = state.dragSourceId;
        state.dragSourceId = null;
        moveBlockTo(srcId, tgtId);
    });
    el.paneLayers.addEventListener('dragend', function () {
        state.dragSourceId = null;
        var all = el.paneLayers.querySelectorAll('.is-dragging, .is-drag-over');
        for (var i = 0; i < all.length; i++) all[i].classList.remove('is-dragging', 'is-drag-over');
    });

    // Dropdown toggles
    el.pageSwitchBtn.addEventListener('click', function () {
        var isHidden = el.pageDropdown.hasAttribute('hidden');
        el.toolsDropdown.setAttribute('hidden', '');
        if (isHidden) {
            renderPageSwitcher();
            el.pageDropdown.removeAttribute('hidden');
        } else {
            el.pageDropdown.setAttribute('hidden', '');
        }
    });

    el.toolsBtn.addEventListener('click', function () {
        var isHidden = el.toolsDropdown.hasAttribute('hidden');
        el.pageDropdown.setAttribute('hidden', '');
        if (isHidden) el.toolsDropdown.removeAttribute('hidden');
        else el.toolsDropdown.setAttribute('hidden', '');
    });

    el.valToggle.addEventListener('click', function () {
        if (el.valList.hasAttribute('hidden')) el.valList.removeAttribute('hidden');
        else el.valList.setAttribute('hidden', '');
    });

    el.undoBtn.addEventListener('click', undo);
    el.redoBtn.addEventListener('click', redo);
    el.saveBtn.addEventListener('click', saveDraft);
    el.publishBtn.addEventListener('click', publishPage);
    el.exportBtn.addEventListener('click', function () {
        el.toolsDropdown.setAttribute('hidden', '');
        exportJson();
    });
    el.importBtn.addEventListener('click', function () {
        el.toolsDropdown.setAttribute('hidden', '');
        el.importFile.value = '';
        el.importFile.click();
    });
    el.importFile.addEventListener('change', function () {
        if (el.importFile.files && el.importFile.files[0]) {
            importJsonFile(el.importFile.files[0]);
        }
    });
    el.iconSearch.addEventListener('input', function () {
        renderIconGrid(el.iconSearch.value);
    });

    // Resizable Splitter
    (function initSplitter() {
        var savedW = parseInt(localStorage.getItem('lx_pb_sidebar_w') || '', 10);
        if (savedW >= 320 && savedW <= 580) {
            el.studio.style.setProperty('--pb-sidebar-w', savedW + 'px');
        }
        var dragging = false;
        el.splitter.addEventListener('pointerdown', function (e) {
            dragging = true;
            el.splitter.classList.add('is-resizing');
            el.iframe.style.pointerEvents = 'none';
            el.splitter.setPointerCapture(e.pointerId);
        });
        el.splitter.addEventListener('pointermove', function (e) {
            if (!dragging) return;
            var w = Math.max(320, Math.min(580, e.clientX));
            el.studio.style.setProperty('--pb-sidebar-w', w + 'px');
        });
        var stop = function () {
            if (!dragging) return;
            dragging = false;
            el.splitter.classList.remove('is-resizing');
            el.iframe.style.pointerEvents = '';
            var cur = el.sidebar.getBoundingClientRect().width;
            if (cur >= 320 && cur <= 580) {
                localStorage.setItem('lx_pb_sidebar_w', String(Math.round(cur)));
            }
        };
        el.splitter.addEventListener('pointerup', stop);
        el.splitter.addEventListener('pointercancel', stop);
    })();

    // Keyboard shortcuts
    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
            e.preventDefault();
            saveDraft();
        } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z' && !e.shiftKey) {
            if (e.target.tagName !== 'INPUT' && e.target.tagName !== 'TEXTAREA' && !e.target.isContentEditable) {
                e.preventDefault();
                undo();
            }
        } else if ((e.ctrlKey || e.metaKey) && ((e.key.toLowerCase() === 'z' && e.shiftKey) || e.key.toLowerCase() === 'y')) {
            if (e.target.tagName !== 'INPUT' && e.target.tagName !== 'TEXTAREA' && !e.target.isContentEditable) {
                e.preventDefault();
                redo();
            }
        } else if (e.key === 'Escape' && !el.iconModal.hasAttribute('hidden')) {
            closeIconModal();
        }
    });

    // Unsaved changes guard
    window.addEventListener('beforeunload', function (e) {
        if (!state.dirty) return;
        e.preventDefault();
        e.returnValue = '';
    });

    // Iframe postMessage listener
    window.addEventListener('message', function (event) {
        if (event.origin !== origin) return;
        var msg = event.data;
        if (!msg || typeof msg !== 'object' || msg.source !== 'lx-pb-iframe') return;

        if (msg.type === 'ready') {
            state.iframeReady = true;
            el.iframeLoader.classList.add('is-hidden');
            setSyncState(false, 'Đã đồng bộ');
            if (state.selectedId) {
                postToIframe({ type: 'select', blockId: state.selectedId, scroll: false });
            }
        } else if (msg.type === 'block-click' && msg.blockId) {
            selectBlock(msg.blockId, { scroll: false, openInspector: true });
        } else if (msg.type === 'block-action' && msg.blockId) {
            if (msg.action === 'move-up') moveBlock(msg.blockId, -1);
            else if (msg.action === 'move-down') moveBlock(msg.blockId, 1);
            else if (msg.action === 'duplicate') duplicateBlock(msg.blockId);
            else if (msg.action === 'delete') deleteBlock(msg.blockId);
        } else if (msg.type === 'open-library') {
            switchTab('library');
        }
    });

    // Fallback: hide loader after iframe load even if theme script delayed ready event
    el.iframe.addEventListener('load', function () {
        setTimeout(function () {
            el.iframeLoader.classList.add('is-hidden');
        }, 800);
    });

    /* ── Boot ────────────────────────────────────────────────────────── */
    pushHistory('');
    renderLibrary();
    renderLayers();
    renderSettings();
    renderValidationBar();
    updateStatusPill();
    updateUndoRedoButtons();
})();
