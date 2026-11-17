/**
 * Room reader (r1 "Margins") — runs after JS/HearthWriteChapterReader.js on
 * chapters with the Room flag on. Adds: font / paragraph / alignment / sepia
 * tools, custom readers (presets), the chapter end block (Follow story,
 * ember reaction, comments, share, next chapter, prev / story links), meta-row
 * bookmark, per-group contents progress, tablet sheets, and the Day default.
 * The legacy reader keeps size, line height, width, theme, auto-advance and
 * distraction-free; this file only drives them through their own buttons or
 * window.HearthWriteChapterReader.setToolSettings().
 */
(function () {
  'use strict';

  var html = document.documentElement;
  if (html.getAttribute('data-hw-room') !== '1') return;

  /* Captured before the legacy reader forces its stored theme. */
  var ORIG_SCHEME = html.getAttribute('data-hw-scheme') || '';
  var ORIG_THEME_KEY = null;
  try { ORIG_THEME_KEY = window.localStorage.getItem('hw:readerTheme'); } catch (e) {}

  var BOOT = window.HWRoomReaderBoot || {};
  var SKEY = 'hw:roomReader:v1';
  var PKEY = 'hw:readerPresets:v1';
  var LIMIT = Number(BOOT.presetLimit || 12) || 12;
  var FONTS = BOOT.fonts || { hearth: 'Hearth', lora: 'Lora', source: 'Source Serif', georgia: 'Georgia', sans: 'DM Sans', clear: 'Clear' };
  var FONT_STACK = {
    hearth: ['"Cormorant Garamond", Lora, Georgia, serif', 23, 500],
    lora: ['Lora, Georgia, serif', 19, 400],
    source: ['"Source Serif 4", "Source Serif Pro", Georgia, serif', 19.5, 400],
    georgia: ['Georgia, "Times New Roman", serif', 19.5, 400],
    sans: ['"DM Sans", "Segoe UI", system-ui, sans-serif', 18, 400],
    clear: ['Verdana, Tahoma, "Segoe UI", sans-serif', 17, 400]
  };
  var PARAS = { book: 'book', tight: 'tight', normal: 'normal', airy: 'airy' };
  var WIDTHS = [640, 820, 1020, 1200];
  var HEX6 = /^#[0-9a-f]{6}$/i;

  var ICONS = {
    ember: '<path d="M12 3c.8 3.2 4.5 5 4.5 9.4A4.5 4.5 0 0 1 12 17a4.5 4.5 0 0 1-4.5-4.6c0-2 1-3.2 2-4.2.2 1.6 1 2.6 2 2.8C11 9 11.2 5.8 12 3z"/><path d="M7 21h10"/>',
    bookmark: '<path class="hw-rr-bm-fill" d="M7 4h10v16l-5-3.6L7 20z"/>',
    comment: '<path d="M5 5.5h14v10H10l-5 4z"/>',
    share: '<path d="M12 4v11M7.5 8.5L12 4l4.5 4.5M5 13.5V19h14v-5.5"/>',
    arrow: '<path d="M5 12h14M13 6l6 6-6 6"/>',
    chevron: '<path d="M9 6l6 6-6 6"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    check: '<path d="M5 12.5l4.2 4.2L19 7"/>',
    pencil: '<path d="M4 20l1-4.5L15.5 5a2.1 2.1 0 0 1 3 3L8 18.5z"/><path d="M13.5 7l3 3"/>'
  };
  function icon(name) {
    return '<svg class="hw-rr-icon hw-rr-icon--' + name + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + (ICONS[name] || '') + '</svg>';
  }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function loadJSON(key) {
    try { return JSON.parse(window.localStorage.getItem(key) || 'null'); } catch (e) { return null; }
  }
  function saveJSON(key, val) {
    try { window.localStorage.setItem(key, JSON.stringify(val)); } catch (e) {}
  }
  function api() { return window.HearthWriteChapterReader || {}; }

  /* ---------- Colour helpers (contrast badge, prefill, on-accent) ---------- */
  function parseColor(str) {
    str = String(str || '').trim();
    var m;
    if (HEX6.test(str)) {
      return [parseInt(str.substr(1, 2), 16), parseInt(str.substr(3, 2), 16), parseInt(str.substr(5, 2), 16)];
    }
    if ((m = str.match(/^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)/i))) {
      return [Number(m[1]), Number(m[2]), Number(m[3])];
    }
    if ((m = str.match(/^color\(\s*srgb\s+([\d.e-]+)\s+([\d.e-]+)\s+([\d.e-]+)/i))) {
      return [Number(m[1]) * 255, Number(m[2]) * 255, Number(m[3]) * 255];
    }
    return null;
  }
  function toHex(rgb) {
    if (!rgb) return '';
    return '#' + rgb.map(function (v) {
      var h = Math.max(0, Math.min(255, Math.round(v))).toString(16);
      return h.length < 2 ? '0' + h : h;
    }).join('');
  }
  function lum(rgb) {
    var a = rgb.map(function (v) {
      v /= 255;
      return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * a[0] + 0.7152 * a[1] + 0.0722 * a[2];
  }
  function ratio(a, b) {
    var la = lum(a), lb = lum(b);
    return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
  }
  function resolveVar(root, name) {
    var probe = document.createElement('span');
    probe.style.color = 'var(' + name + ')';
    probe.style.display = 'none';
    root.appendChild(probe);
    var c = parseColor(window.getComputedStyle(probe).color);
    probe.parentNode.removeChild(probe);
    return c;
  }

  /* ---------- Settings + presets state ---------- */
  var st = loadJSON(SKEY) || {};
  if (!FONT_STACK[st.font]) st.font = 'hearth';
  if (!PARAS[st.para]) st.para = 'normal';
  if (st.align !== 'justify') st.align = 'left';
  if (st.paper !== 'sepia') st.paper = '';

  var presets = [];
  var activePreset = '';
  if (BOOT.loggedIn) {
    presets = Array.isArray(BOOT.presets) ? BOOT.presets.slice(0, LIMIT) : [];
    activePreset = String(BOOT.activePreset || '');
  } else {
    var gp = loadJSON(PKEY) || {};
    presets = Array.isArray(gp.list) ? gp.list.slice(0, LIMIT) : [];
    activePreset = String(gp.active || '');
  }
  presets = presets.filter(validPreset);
  if (activePreset && !findPreset(activePreset)) activePreset = '';

  function validPreset(p) {
    return p && typeof p === 'object' && /^[a-z0-9_-]{1,24}$/.test(String(p.id || '')) && HEX6.test(String(p.bg || '')) && HEX6.test(String(p.text || ''));
  }
  function findPreset(id) {
    for (var i = 0; i < presets.length; i++) if (presets[i].id === id) return presets[i];
    return null;
  }

  var root = null;
  var internalThemeClick = false;
  var saveTimer = 0;

  function storeSettings() {
    saveJSON(SKEY, { font: st.font, para: st.para, align: st.align, paper: st.paper });
  }

  function persistPresets(statusEl) {
    if (!BOOT.loggedIn) {
      saveJSON(PKEY, { list: presets, active: activePreset });
      return Promise.resolve(true);
    }
    window.clearTimeout(saveTimer);
    return new Promise(function (resolve) {
      saveTimer = window.setTimeout(function () {
        var fd = new FormData();
        fd.append('action', 'hw_save_reader_prefs');
        fd.append('nonce', String(BOOT.nonce || ''));
        fd.append('prefs', JSON.stringify({ presets: presets, activePreset: activePreset }));
        fetch(String(BOOT.ajaxUrl || ''), { method: 'POST', credentials: 'same-origin', body: fd })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            var ok = !!(res && res.success);
            if (!ok && statusEl) statusEl.textContent = 'Could not save to your account. Try again in a moment.';
            resolve(ok);
          })
          .catch(function () {
            if (statusEl) statusEl.textContent = 'Could not save to your account. Try again in a moment.';
            resolve(false);
          });
      }, 250);
    });
  }

  /* ---------- Apply ---------- */
  function setPressed(sel, attr, value) {
    root.querySelectorAll(sel).forEach(function (b) {
      b.setAttribute('aria-pressed', b.getAttribute(attr) === value ? 'true' : 'false');
    });
  }

  function applySettings() {
    root.setAttribute('data-hw-rr-font', st.font);
    root.setAttribute('data-hw-rr-para', st.para);
    root.setAttribute('data-hw-rr-align', st.align);
    setPressed('.hw-rr-fonts [data-hw-rr-font]', 'data-hw-rr-font', st.font);
    setPressed('[data-hw-rr-para]', 'data-hw-rr-para', st.para);
    setPressed('[data-hw-rr-align]', 'data-hw-rr-align', st.align);
    applyPaper();
  }

  var PRESET_VARS = ['--hw-rr-bg', '--hw-rr-text', '--hw-rr-accent', '--hw-rr-on-accent', '--hw-rr-glow-c', '--hw-rr-glow-a'];

  function applyPaper() {
    var p = activePreset ? findPreset(activePreset) : null;
    PRESET_VARS.forEach(function (v) { html.style.removeProperty(v); });
    if (p) {
      var acc = HEX6.test(String(p.accent || '')) ? p.accent : p.text;
      var accRgb = parseColor(acc);
      html.style.setProperty('--hw-rr-bg', p.bg);
      html.style.setProperty('--hw-rr-text', p.text);
      html.style.setProperty('--hw-rr-accent', acc);
      html.style.setProperty('--hw-rr-on-accent', accRgb && ratio(accRgb, [0, 0, 0]) >= ratio(accRgb, [255, 255, 255]) ? 'black' : 'white');
      html.style.setProperty('--hw-rr-glow-c', acc);
      html.style.setProperty('--hw-rr-glow-a', '16%');
      html.setAttribute('data-hw-rr-paper', 'custom');
    } else if (st.paper === 'sepia') {
      html.setAttribute('data-hw-rr-paper', 'sepia');
    } else {
      html.removeAttribute('data-hw-rr-paper');
    }
    syncThemeButtons();
  }

  function syncThemeButtons() {
    var paper = html.getAttribute('data-hw-rr-paper') || '';
    var sepia = root.querySelector('[data-hw-rr-paper="sepia"]');
    if (sepia) sepia.setAttribute('aria-pressed', paper === 'sepia' ? 'true' : 'false');
    root.querySelectorAll('[data-hw-reader-theme]').forEach(function (b) {
      if (paper) {
        b.classList.remove('is-selected', 'is-active');
        b.setAttribute('aria-pressed', 'false');
      } else {
        var on = b.getAttribute('data-hw-reader-theme') === currentCoreTheme();
        b.classList.toggle('is-selected', on);
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
      }
    });
  }

  function currentCoreTheme() {
    if (root.classList.contains('hw-reader-theme-light')) return 'hw-reader-theme-light';
    if (root.classList.contains('hw-reader-theme-ember')) return 'hw-reader-theme-ember';
    return '';
  }

  function clickCoreTheme(value) {
    var btn = root.querySelector('[data-hw-reader-theme="' + value + '"]');
    if (!btn) return;
    internalThemeClick = true;
    try { btn.click(); } finally { internalThemeClick = false; }
  }

  function applyPreset(p) {
    if (!p) return;
    var bg = parseColor(p.bg);
    clickCoreTheme(bg && lum(bg) < 0.3 ? '' : 'hw-reader-theme-light');
    activePreset = p.id;
    st.paper = '';
    if (FONT_STACK[p.font]) st.font = p.font;
    if (PARAS[p.para]) st.para = p.para;
    st.align = p.align === 'justify' ? 'justify' : 'left';
    storeSettings();
    applySettings();
    if (typeof api().setToolSettings === 'function') {
      api().setToolSettings({ fontScale: Number(p.fontScale) || 1, lineHeight: Number(p.lineHeight) || 1.75, width: Number(p.width) || 820 });
    }
    renderPresets();
  }

  function useDefault() {
    activePreset = '';
    applySettings();
    renderPresets();
  }

  /* ---------- Presets list ---------- */
  function renderPresets() {
    var list = root.querySelector('[data-hw-rr-preset-list]');
    if (!list) return;
    var out = '<li class="hw-rr-preset"><button type="button" class="hw-rr-preset__use" data-hw-rr-preset-use="" aria-pressed="' + (activePreset ? 'false' : 'true') + '">' +
      '<span class="hw-rr-swatch" aria-hidden="true">Aa</span><span class="hw-rr-preset__name">Default · ' + esc(themeName()) + '</span></button></li>';
    presets.forEach(function (p) {
      var acc = HEX6.test(String(p.accent || '')) ? p.accent : p.text;
      out += '<li class="hw-rr-preset"><button type="button" class="hw-rr-preset__use" data-hw-rr-preset-use="' + esc(p.id) + '" aria-pressed="' + (activePreset === p.id ? 'true' : 'false') + '">' +
        '<span class="hw-rr-swatch" aria-hidden="true" style="background:' + p.bg + ';color:' + p.text + ';--sw-acc:' + acc + '">Aa</span>' +
        '<span class="hw-rr-preset__name">' + esc(p.name || 'My reader') + '</span></button>' +
        '<button type="button" class="hw-rr-preset__edit" data-hw-rr-preset-edit="' + esc(p.id) + '" aria-label="Edit ' + esc(p.name || 'reader') + '">' + icon('pencil') + '</button></li>';
    });
    list.innerHTML = out;
    var nb = root.querySelector('[data-hw-rr-preset-new]');
    if (nb) {
      var full = presets.length >= LIMIT;
      nb.disabled = full;
      nb.title = full ? 'You can keep up to ' + LIMIT + ' readers' : 'Make a new reader';
    }
  }

  function themeName() {
    var paper = html.getAttribute('data-hw-rr-paper') || '';
    if (paper === 'sepia') return 'Sepia';
    var t = currentCoreTheme();
    return t === 'hw-reader-theme-light' ? 'Light' : (t === 'hw-reader-theme-ember' ? 'Ember' : 'Dark');
  }

  /* ---------- Editor ---------- */
  var editor = null;
  var editingId = '';
  var deleteArmed = false;

  function field(name) { return editor ? editor.querySelector('[data-hw-rr-f="' + name + '"]') : null; }
  function out(name) { return editor ? editor.querySelector('[data-hw-rr-out="' + name + '"]') : null; }

  function nearestWidth(px) {
    var n = Number(px) || 820, best = WIDTHS[0];
    WIDTHS.forEach(function (w) { if (Math.abs(w - n) < Math.abs(best - n)) best = w; });
    return best;
  }

  function openEditor(id) {
    editor = root.querySelector('[data-hw-rr-editor]');
    if (!editor) return;
    var p = id ? findPreset(id) : null;
    if (!id && presets.length >= LIMIT) return;
    editingId = p ? p.id : '';
    deleteArmed = false;
    var tools = typeof api().getToolSettings === 'function' ? api().getToolSettings() : { fontScale: 1, lineHeight: 1.75, width: 820 };
    var vals = p ? p : {
      name: 'My reader ' + (presets.length + 1),
      bg: toHex(resolveVar(root, '--hw-rr-bg') || [31, 20, 15]),
      text: toHex(resolveVar(root, '--hw-rr-text') || [255, 244, 232]),
      accent: toHex(resolveVar(root, '--hw-rr-accent') || [184, 92, 58]),
      font: st.font,
      fontScale: tools.fontScale,
      lineHeight: tools.lineHeight,
      para: st.para,
      width: tools.width,
      align: st.align
    };
    field('name').value = String(vals.name || '');
    field('bg').value = vals.bg;
    field('text').value = vals.text;
    field('accent').value = HEX6.test(String(vals.accent || '')) ? vals.accent : vals.text;
    field('font').value = FONT_STACK[vals.font] ? vals.font : 'hearth';
    field('fontScale').value = String(Number(vals.fontScale) || 1);
    field('lineHeight').value = String(Number(vals.lineHeight) || 1.75);
    field('para').value = PARAS[vals.para] ? vals.para : 'normal';
    field('width').value = String(nearestWidth(vals.width));
    field('align').value = vals.align === 'justify' ? 'justify' : 'left';
    var t = editor.querySelector('[data-hw-rr-editor-title]');
    if (t) t.textContent = p ? 'Edit reader' : 'New reader';
    var del = editor.querySelector('[data-hw-rr-editor-delete]');
    if (del) {
      del.hidden = !p;
      var dl = del.querySelector('span');
      if (dl) dl.textContent = 'Delete';
    }
    showError('');
    preview();
    if (typeof editor.showModal === 'function') {
      if (!editor.open) editor.showModal();
    } else {
      editor.setAttribute('open', '');
    }
    window.setTimeout(function () { try { field('name').focus(); field('name').select(); } catch (e) {} }, 30);
  }

  function closeEditor() {
    if (!editor) return;
    if (typeof editor.close === 'function' && editor.open) editor.close();
    else editor.removeAttribute('open');
  }

  function showError(msg) {
    var e = editor && editor.querySelector('[data-hw-rr-editor-error]');
    if (!e) return;
    e.textContent = msg;
    e.hidden = !msg;
  }

  function readEditor() {
    return {
      name: String(field('name').value || '').trim().slice(0, 32) || 'My reader',
      bg: String(field('bg').value || '').toLowerCase(),
      text: String(field('text').value || '').toLowerCase(),
      accent: String(field('accent').value || '').toLowerCase(),
      font: FONT_STACK[field('font').value] ? field('font').value : 'hearth',
      fontScale: Math.max(0.75, Math.min(1.65, Number(field('fontScale').value) || 1)),
      lineHeight: Math.max(1.15, Math.min(2.35, Number(field('lineHeight').value) || 1.75)),
      para: PARAS[field('para').value] ? field('para').value : 'normal',
      width: nearestWidth(field('width').value),
      align: field('align').value === 'justify' ? 'justify' : 'left'
    };
  }

  function preview() {
    var v = readEditor();
    var pv = editor.querySelector('[data-hw-rr-preview]');
    var fs = FONT_STACK[v.font];
    ['bg', 'text', 'accent'].forEach(function (k) { var o = out(k); if (o) o.textContent = v[k].toUpperCase(); });
    var of = out('fontScale'); if (of) of.textContent = Math.round(v.fontScale * 100) + '%';
    var ol = out('lineHeight'); if (ol) ol.textContent = v.lineHeight.toFixed(2);
    if (pv) {
      pv.style.setProperty('--pv-bg', v.bg);
      pv.style.setProperty('--pv-text', v.text);
      pv.style.setProperty('--pv-acc', v.accent);
      pv.style.setProperty('--pv-font', fs[0]);
      pv.style.setProperty('--pv-size', (fs[1] * 0.86 * v.fontScale).toFixed(1) + 'px');
      pv.style.setProperty('--pv-lh', String(v.lineHeight));
      pv.style.setProperty('--pv-para', { book: '0', tight: '.5em', normal: '1.05em', airy: '1.75em' }[v.para]);
      pv.style.setProperty('--pv-indent', v.para === 'book' ? '1.6em' : '0');
      pv.style.setProperty('--pv-align', v.align);
      pv.style.fontWeight = String(fs[2]);
    }
    var c = editor.querySelector('[data-hw-rr-contrast]');
    var a = parseColor(v.bg), b = parseColor(v.text);
    var r = a && b ? ratio(a, b) : 0;
    if (c) {
      c.textContent = 'Text contrast ' + r.toFixed(1) + ':1 · ' + (r >= 7 ? 'AAA' : r >= 4.5 ? 'passes AA' : 'below AA (needs 4.5:1)');
    }
    return r;
  }

  function saveEditor(ev) {
    if (ev) ev.preventDefault();
    var v = readEditor();
    if (!HEX6.test(v.bg) || !HEX6.test(v.text)) { showError('Pick a background and a text colour.'); return; }
    if (preview() < 4.5) { showError('The text needs more contrast with the background to stay readable (at least 4.5:1).'); return; }
    var p = editingId ? findPreset(editingId) : null;
    if (!p) {
      if (presets.length >= LIMIT) { showError('You can keep up to ' + LIMIT + ' readers. Delete one to make room.'); return; }
      p = { id: ('r' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6)).slice(0, 24) };
      presets.push(p);
    }
    Object.keys(v).forEach(function (k) { p[k] = v[k]; });
    closeEditor();
    applyPreset(p);
    persistPresets(root.querySelector('.hw-rr-readers__note'));
  }

  function deletePreset() {
    if (!editingId) return;
    var del = editor.querySelector('[data-hw-rr-editor-delete]');
    if (!deleteArmed) {
      deleteArmed = true;
      var dl = del && del.querySelector('span');
      if (dl) dl.textContent = 'Delete for good?';
      return;
    }
    presets = presets.filter(function (p) { return p.id !== editingId; });
    if (activePreset === editingId) activePreset = '';
    editingId = '';
    closeEditor();
    applySettings();
    renderPresets();
    persistPresets(root.querySelector('.hw-rr-readers__note'));
  }

  /* ---------- Chapter sections ---------- */
  var storyUrl = '';
  var following = !!BOOT.following;
  var toastEl = null;

  function toast(msg) {
    if (!toastEl) {
      toastEl = root.querySelector('[data-hw-bookmark-toast]');
      if (!toastEl) {
        toastEl = document.createElement('div');
        toastEl.className = 'hw-chapter-bookmark-toast';
        toastEl.setAttribute('data-hw-bookmark-toast', '');
        toastEl.setAttribute('role', 'status');
        root.appendChild(toastEl);
      }
    }
    toastEl.textContent = msg;
    toastEl.classList.add('is-visible');
    window.clearTimeout(toastEl._hwRr);
    toastEl._hwRr = window.setTimeout(function () { toastEl.classList.remove('is-visible'); }, 2400);
  }

  function tocLink(id) {
    return id ? root.querySelector('a[data-hw-toc-link][data-chapter-id="' + String(id).replace(/[^0-9]/g, '') + '"]') : null;
  }
  function tocInfo(id) {
    var a = tocLink(id);
    if (!a) return null;
    var li = a.closest('[data-chapter-index]');
    return {
      title: a.getAttribute('data-hw-rr-title') || '',
      min: Number(a.getAttribute('data-hw-rr-min') || 0) || 0,
      index: li ? Number(li.getAttribute('data-chapter-index') || 0) : 0
    };
  }
  function isNumeralTitle(t) { return /^(?:[ivxlcdm]+|\d+)\.?$/i.test(String(t).trim()); }

  function followHtml() {
    return '<button type="button" class="hw-rr-btn' + (following ? ' is-on' : '') + '" data-hw-rr-follow aria-pressed="' + (following ? 'true' : 'false') + '">' +
      icon(following ? 'check' : 'plus') + '<span>' + (following ? 'Following' : 'Follow story') + '</span></button>';
  }

  function syncFollow() {
    root.querySelectorAll('[data-hw-rr-follow]').forEach(function (b) {
      b.outerHTML = followHtml();
    });
  }

  function toggleFollow(btn) {
    if (!BOOT.storyId || btn.disabled) return;
    btn.disabled = true;
    var fd = new FormData();
    fd.append('action', 'hw_toggle_interaction');
    fd.append('nonce', String(BOOT.nonce || ''));
    fd.append('story_id', String(BOOT.storyId));
    fd.append('type', 'follow');
    fetch(String(BOOT.ajaxUrl || ''), { method: 'POST', credentials: 'same-origin', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        var d = res && (res.data || res);
        if (res && res.success !== false && d && typeof d.active !== 'undefined') {
          following = !!d.active;
          syncFollow();
          toast(following ? 'Following this story' : 'Stopped following');
        } else {
          btn.disabled = false;
          toast('Could not update follow. Try again.');
        }
      })
      .catch(function () { btn.disabled = false; toast('Could not update follow. Try again.'); });
  }

  function decorate(section) {
    if (!section || section.hasAttribute('data-hw-rr-dec')) return;
    section.setAttribute('data-hw-rr-dec', '1');
    var cid = String(section.getAttribute('data-chapter-id') || '');
    var idx = Number(section.getAttribute('data-chapter-index') || 0) || 0;
    var total = Number(section.getAttribute('data-total-chapters') || 0) || 0;
    var title = String(section.getAttribute('data-chapter-title') || '');
    var comments = Number(section.getAttribute('data-comment-count') || 0) || 0;
    var likes = Number(section.getAttribute('data-like-count') || 0) || 0;

    var h1 = section.querySelector('.hw-chapter-main__title');
    if (h1 && (h1.textContent || '').trim().length > 26) h1.classList.add('hw-rr-title--long');

    var meta = section.querySelector('.hw-chapter-main__meta');
    if (meta) {
      meta.insertAdjacentHTML('beforeend',
        '<button type="button" class="hw-rr-meta-btn" data-chapter-scroll-bookmark data-chapter-id="' + esc(cid) + '" aria-pressed="false" title="Bookmark your place">' + icon('bookmark') + '<span>Bookmark</span></button>' +
        '<span class="hw-rr-meta-react" title="Embers sent">' + icon('ember') + '<span data-hw-rr-react-count>' + likes + '</span></span>' +
        '<button type="button" class="hw-rr-meta-btn" data-hw-rr-open-disc>' + icon('comment') + '<span data-hw-rr-comment-count>' + comments + '</span></button>');
    }

    var nextId = section.getAttribute('data-next-chapter-id') || '';
    var nextUrl = section.getAttribute('data-next-permalink') || '';
    var prevId = section.getAttribute('data-prev-chapter-id') || '';
    var prevUrl = section.getAttribute('data-prev-permalink') || '';
    var endTitle = 'End of Chapter ' + (isNumeralTitle(title) ? title : (idx || ''));

    var endHtml = '<div class="hw-rr-end" data-hw-rr-end><div class="hw-rr-end__orn" aria-hidden="true">\u2726</div><p class="hw-rr-end__t">' + esc(endTitle) + '</p></div>' +
      '<div class="hw-rr-acts" data-hw-rr-acts>' + followHtml() +
      '<button type="button" class="hw-rr-btn" data-hw-rr-open-disc>' + icon('comment') + '<span><span data-hw-rr-comment-count>' + comments + '</span> ' + (comments === 1 ? 'comment' : 'comments') + '</span></button>' +
      '<button type="button" class="hw-rr-btn hw-rr-btn--ghost" data-hw-rr-share>' + icon('share') + '<span>Share</span></button></div>';

    var ni = nextId && nextId !== '0' ? tocInfo(nextId) : null;
    if (nextUrl) {
      var nIdx = ni && ni.index ? ni.index : idx + 1;
      var nT = ni && ni.title ? ni.title : 'Chapter ' + nIdx;
      var sub = (ni && ni.min ? ni.min + ' min' : '') + (total && nIdx >= total ? (ni && ni.min ? ' · ' : '') + 'the last chapter' : (ni && ni.min ? ' read' : ''));
      endHtml += '<div class="hw-rr-next"><div><p class="hw-rr-next__k">Next · Chapter ' + nIdx + (total ? ' of ' + total : '') + '</p>' +
        '<p class="hw-rr-next__t">' + esc(nT) + '</p>' + (sub ? '<p class="hw-rr-next__s">' + esc(sub) + '</p>' : '') + '</div>' +
        '<a class="hw-rr-btn hw-rr-btn--primary" href="' + esc(nextUrl) + '" data-hw-rr-continue>Continue ' + icon('arrow') + '</a></div>';
    } else {
      endHtml += '<div class="hw-rr-next hw-rr-next--done"><div><p class="hw-rr-next__k">You\u2019re caught up</p>' +
        '<p class="hw-rr-next__t">That\u2019s the latest chapter</p><p class="hw-rr-next__s">Follow the story to hear when the next one is out.</p></div>' +
        (storyUrl ? '<a class="hw-rr-btn" href="' + esc(storyUrl) + '">View story page ' + icon('arrow') + '</a>' : '') + '</div>';
    }
    var pi = prevId && prevId !== '0' ? tocInfo(prevId) : null;
    endHtml += '<div class="hw-rr-prevl">' +
      (prevUrl ? '<a class="hw-rr-prev" href="' + esc(prevUrl) + '">' + icon('chevron') + '<span>Chapter ' + (pi && pi.index ? pi.index : Math.max(1, idx - 1)) + (pi && pi.title && !isNumeralTitle(pi.title) ? ' · ' + esc(pi.title) : (pi && pi.title ? ' · ' + esc(pi.title) : '')) + '</span></a>' : '') +
      (storyUrl ? '<a class="hw-rr-story" href="' + esc(storyUrl) + '"><span>View story page</span>' + icon('chevron') + '</a>' : '') + '</div>';

    var anchor = section.querySelector('[data-reader-discussion]') || section.querySelector('[data-hw-chapter-sentinel]');
    if (anchor) anchor.insertAdjacentHTML('beforebegin', endHtml);
    else section.insertAdjacentHTML('beforeend', endHtml);

    /* The real reaction control moves into the end row as an ember. */
    var like = section.querySelector('.hw-chapter-end-actions [data-chapter-like-button]');
    var acts = section.querySelector('[data-hw-rr-acts]');
    if (like && acts) {
      like.insertAdjacentHTML('afterbegin', icon('ember'));
      acts.insertBefore(like, acts.children[1] || null);
    }
    scrubLike(section);

    /* Discussion starts collapsed (same as the story page); reopen only if the reader
       left it open earlier in this tab's session. */
    var tg = section.querySelector('.hw-discussion-toggle[aria-expanded="false"]');
    if (tg && discussionRemembered()) window.setTimeout(function () { if (tg.getAttribute('aria-expanded') === 'false') tg.click(); }, 0);
    syncBookmarks();
  }

  /* Session memory for the discussion's open state: one global key per tab session. */
  var DISC_OPEN_KEY = 'hw:readerDiscussionOpen';
  function discussionRemembered() {
    try { return window.sessionStorage.getItem(DISC_OPEN_KEY) === '1'; } catch (e) { return false; }
  }
  function rememberDiscussion(e) {
    var t = e.target && e.target.closest ? e.target.closest('[data-discussion-toggle]') : null;
    if (!t) return;
    // Read after the shared toggle handler has flipped aria-expanded.
    window.setTimeout(function () {
      try { window.sessionStorage.setItem(DISC_OPEN_KEY, t.getAttribute('aria-expanded') === 'true' ? '1' : '0'); } catch (err) {}
    }, 0);
  }

  function scrubLike(scope) {
    (scope || root).querySelectorAll('[data-chapter-like-button], [data-reader-bottom-like]').forEach(function (b) {
      if (/like/i.test(b.getAttribute('title') || '')) b.setAttribute('title', 'Send an ember');
      if (/like/i.test(b.getAttribute('aria-label') || '') || !b.hasAttribute('aria-label')) b.setAttribute('aria-label', 'Send an ember');
      if (b.hasAttribute('data-reader-bottom-like') && !b.querySelector('.hw-rr-icon--ember')) {
        b.insertAdjacentHTML('afterbegin', icon('ember'));
      }
    });
  }

  function syncBookmarks() {
    var stored = loadJSON('hw:scrollBookmark:' + String(BOOT.storyId || root.getAttribute('data-hw-story-id') || 'default'));
    var id = stored && stored.chapterId ? String(stored.chapterId) : '';
    root.querySelectorAll('[data-chapter-scroll-bookmark]').forEach(function (b) {
      var on = !!id && b.getAttribute('data-chapter-id') === id;
      b.classList.toggle('is-active', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
      var s = b.querySelector('span');
      if (s) s.textContent = on ? 'Bookmarked' : 'Bookmark';
    });
  }

  function openDiscussion(section) {
    var disc = section && section.querySelector('[data-reader-discussion]');
    if (!disc) return;
    var tg = disc.querySelector('.hw-discussion-toggle');
    if (tg && tg.getAttribute('aria-expanded') !== 'true') tg.click();
    disc.scrollIntoView({ behavior: 'smooth', block: 'start' });
    window.setTimeout(function () {
      var ta = disc.querySelector('textarea');
      if (ta) { try { ta.focus({ preventScroll: true }); } catch (e) {} }
    }, 400);
  }

  function share(section) {
    var url = section.getAttribute('data-permalink') || window.location.href;
    var t = (document.title || '').trim();
    if (navigator.share) {
      navigator.share({ title: t, url: url }).catch(function () {});
      return;
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(url).then(function () { toast('Link copied'); }, function () { toast(url); });
    } else {
      toast(url);
    }
  }

  /* ---------- Live sync: counts, current chapter, groups ---------- */
  var syncQueued = false;
  function queueSync() {
    if (syncQueued) return;
    syncQueued = true;
    window.requestAnimationFrame(function () { syncQueued = false; sync(); });
  }

  function sync() {
    root.querySelectorAll('[data-hw-stream-chapter]').forEach(function (sec) {
      var lc = sec.querySelector('[data-chapter-like-count]');
      var rc = sec.querySelector('[data-hw-rr-react-count]');
      if (lc && rc && rc.textContent !== lc.textContent) rc.textContent = lc.textContent;
      var dc = sec.querySelector('[data-discussion-count]');
      if (dc) {
        sec.querySelectorAll('[data-hw-rr-comment-count]').forEach(function (c) {
          if (c.textContent !== dc.textContent) c.textContent = dc.textContent;
        });
      }
    });
    var bl = root.querySelector('[data-reader-bottom-like]');
    if (bl && !bl.querySelector('.hw-rr-icon--ember')) scrubLike(bl.parentNode || root);
    var cur = root.querySelector('.hw-chapter-sidebar__toc-item.is-current');
    var bar = root.querySelector('[data-hw-rr-bar-chapter]');
    if (cur && bar) {
      var t = 'Chapter ' + (cur.getAttribute('data-chapter-index') || '');
      if (bar.textContent !== t) bar.textContent = t;
    }
    root.querySelectorAll('[data-hw-rr-group]').forEach(function (g) {
      var items = g.querySelectorAll('.hw-chapter-sidebar__toc-item');
      var done = 0, has = false;
      items.forEach(function (li) {
        if (li.classList.contains('is-completed')) done++;
        if (li.classList.contains('is-current')) has = true;
      });
      var n = items.length;
      var c = g.querySelector('[data-hw-rr-group-count]');
      var txt = done + '/' + n;
      if (c && c.textContent !== txt) c.textContent = txt;
      var f = g.querySelector('[data-hw-rr-group-fill]');
      var w = (n ? window.HWProgress.pct(done * 100 / n) : 0) + '%';
      if (f && f.style.width !== w) f.style.width = w;
      if (g.classList.contains('is-current') !== has) g.classList.toggle('is-current', has);
    });
  }

  /* ---------- Tablet sheets (the legacy controller only boots at <=720px) ---------- */
  function sheetsFallback(ev) {
    if (root.getAttribute('data-hw-phone-chrome') === '1') return false;
    var t = ev.target;
    var toc = t.closest('[data-hw-phone-toc-toggle]');
    var tools = t.closest('[data-hw-phone-tools-toggle]');
    var dismiss = t.closest('[data-hw-phone-sheet-dismiss]');
    if (!toc && !tools && !dismiss) return false;
    if (dismiss) {
      root.classList.remove('is-phone-tools', 'is-phone-toc');
    } else if (toc) {
      root.classList.toggle('is-phone-toc');
      root.classList.remove('is-phone-tools');
    } else {
      root.classList.toggle('is-phone-tools');
      root.classList.remove('is-phone-toc');
    }
    var open = root.classList.contains('is-phone-tools') || root.classList.contains('is-phone-toc');
    var bd = root.querySelector('.hw-reader-phone-sheet-backdrop');
    if (bd) bd.hidden = !open;
    var tb = root.querySelector('[data-hw-phone-toc-toggle]');
    var sb = root.querySelector('[data-hw-phone-tools-toggle]');
    if (tb) tb.setAttribute('aria-expanded', root.classList.contains('is-phone-toc') ? 'true' : 'false');
    if (sb) sb.setAttribute('aria-expanded', root.classList.contains('is-phone-tools') ? 'true' : 'false');
    return true;
  }

  /* ---------- Events ---------- */
  function onClick(ev) {
    var t = ev.target;
    if (!t || !t.closest) return;
    var b;

    if (sheetsFallback(ev)) return;

    if ((b = t.closest('[data-hw-reader-theme]')) && !internalThemeClick) {
      st.paper = '';
      activePreset = '';
      storeSettings();
      window.setTimeout(function () { applySettings(); renderPresets(); if (!BOOT.loggedIn) persistPresets(); }, 0);
      return;
    }
    if ((b = t.closest('.hw-rr-paper-btn[data-hw-rr-paper]'))) {
      clickCoreTheme('hw-reader-theme-light');
      st.paper = 'sepia';
      activePreset = '';
      storeSettings();
      applySettings();
      renderPresets();
      if (!BOOT.loggedIn) persistPresets();
      return;
    }
    if ((b = t.closest('.hw-rr-fonts [data-hw-rr-font]'))) {
      st.font = b.getAttribute('data-hw-rr-font');
      storeSettings(); applySettings(); return;
    }
    if ((b = t.closest('button[data-hw-rr-para]'))) {
      st.para = b.getAttribute('data-hw-rr-para');
      storeSettings(); applySettings(); return;
    }
    if ((b = t.closest('button[data-hw-rr-align]'))) {
      st.align = b.getAttribute('data-hw-rr-align');
      storeSettings(); applySettings(); return;
    }
    if ((b = t.closest('[data-hw-rr-preset-use]'))) {
      var id = b.getAttribute('data-hw-rr-preset-use');
      if (id) applyPreset(findPreset(id)); else useDefault();
      persistPresets(root.querySelector('.hw-rr-readers__note'));
      return;
    }
    if ((b = t.closest('[data-hw-rr-preset-edit]'))) { openEditor(b.getAttribute('data-hw-rr-preset-edit')); return; }
    if ((b = t.closest('[data-hw-rr-preset-new]'))) { openEditor(''); return; }
    if ((b = t.closest('[data-hw-rr-editor-cancel]'))) { closeEditor(); return; }
    if ((b = t.closest('[data-hw-rr-editor-delete]'))) { deletePreset(); return; }

    if ((b = t.closest('[data-chapter-scroll-bookmark]'))) {
      ev.preventDefault();
      var sid = String(BOOT.storyId || root.getAttribute('data-hw-story-id') || 'default');
      if (b.getAttribute('aria-pressed') === 'true') {
        try { window.localStorage.removeItem('hw:scrollBookmark:' + sid); } catch (e) {}
        syncBookmarks();
        toast('Bookmark removed');
      } else if (typeof api().placeBookmark === 'function') {
        api().placeBookmark();
        syncBookmarks();
      }
      return;
    }
    if ((b = t.closest('[data-hw-rr-follow]'))) { toggleFollow(b); return; }
    if ((b = t.closest('[data-hw-rr-open-disc]'))) { openDiscussion(b.closest('[data-hw-stream-chapter]')); return; }
    if ((b = t.closest('[data-hw-rr-share]'))) { share(b.closest('[data-hw-stream-chapter]')); return; }
  }

  function init() {
    root = document.querySelector('.hw-chapter-reader.hw-chapter-reader--room');
    if (!root) return;
    var sl = root.querySelector('.hw-chapter-sidebar__story-link, .hw-chapter-progress-chrome__story');
    storyUrl = sl ? sl.getAttribute('href') || '' : '';

    /* Day mode on the site and no reader theme picked yet: start the reader in Light. */
    if (ORIG_THEME_KEY === null && ORIG_SCHEME === 'light' && !activePreset && st.paper !== 'sepia') {
      clickCoreTheme('hw-reader-theme-light');
      try { window.localStorage.removeItem('hw:readerTheme'); } catch (e) {}
    }
    if (st.paper === 'sepia' && !activePreset && currentCoreTheme() !== 'hw-reader-theme-light') {
      clickCoreTheme('hw-reader-theme-light');
    }

    var ap = activePreset ? findPreset(activePreset) : null;
    if (ap) applyPreset(ap); else applySettings();
    renderPresets();

    root.querySelectorAll('[data-hw-stream-chapter]').forEach(decorate);
    scrubLike(root);
    sync();

    root.addEventListener('click', onClick);
    root.addEventListener('click', rememberDiscussion);
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && root.getAttribute('data-hw-phone-chrome') !== '1') {
        root.classList.remove('is-phone-tools', 'is-phone-toc');
        var bd = root.querySelector('.hw-reader-phone-sheet-backdrop');
        if (bd) bd.hidden = true;
      }
    });

    editor = root.querySelector('[data-hw-rr-editor]');
    if (editor) {
      var form = editor.querySelector('[data-hw-rr-editor-form]');
      if (form) {
        form.addEventListener('submit', saveEditor);
        form.addEventListener('input', function () { showError(''); preview(); });
        form.addEventListener('change', function () { preview(); });
      }
      editor.addEventListener('click', function (e) {
        if (e.target === editor) closeEditor();
      });
    }

    var mo = new MutationObserver(function (records) {
      for (var i = 0; i < records.length; i++) {
        var r = records[i];
        if (r.type === 'childList') {
          r.addedNodes.forEach(function (n) {
            if (n.nodeType !== 1) return;
            if (n.matches && n.matches('[data-hw-stream-chapter]')) decorate(n);
            else if (n.querySelectorAll) n.querySelectorAll('[data-hw-stream-chapter]').forEach(decorate);
            if (n.matches && n.matches('[data-chapter-like-button], [data-reader-bottom-like]')) scrubLike(n.parentNode || root);
            else if (n.querySelector && n.querySelector('[data-chapter-like-button], [data-reader-bottom-like]')) scrubLike(n);
          });
        } else if (r.type === 'attributes' && (r.attributeName === 'title' || r.attributeName === 'aria-label')) {
          if (/like/i.test(r.target.getAttribute(r.attributeName) || '')) scrubLike(r.target.parentNode || root);
        }
      }
      queueSync();
    });
    mo.observe(root, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['class', 'title', 'aria-label'] });
    root.setAttribute('data-hw-rr-ready', '1');
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
