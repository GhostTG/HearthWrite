/**
 * Chapter reader chrome: bottom pill sheets (Contents, Display), the Display
 * accordion, display settings the stream controller does not own (font family,
 * paragraph spacing, alignment, brightness), Reset to defaults, and theme sync
 * to the account.
 *
 * Streaming, tracking, theme application, size / line / width and auto-advance
 * stay in JS/HearthWriteChapterReader.js (window.HearthWriteChapterReader).
 * Markup: PHP/HearthWriteReaderChrome.php. Paint: CSS/HearthWriteReaderClay.css.
 */
(function () {
  'use strict';

  var root = document.querySelector('.hw-chapter-reader.hw-rd[data-hw-chapter-layout-v1]');
  if (!root || root.hasAttribute('data-hw-reader-embed')) return;

  var BOOT = window.HWReaderChromeBoot || {};
  var DISPLAY_KEY = 'hw:readerDisplay:v1';
  var LEGACY_DISPLAY_KEY = 'hw:roomReader:v1';
  var FONTS = { hearth: 1, lora: 1, source: 1, georgia: 1, sans: 1, clear: 1 };
  var PARAS = { book: 1, tight: 1, normal: 1, airy: 1 };
  var DEFAULTS = { font: 'lora', para: 'normal', align: 'left', bright: 100 };
  var THEME_PREF = {
    'hw-reader-theme-ember': 'ember',
    'hw-reader-theme-dark': 'dark',
    'hw-reader-theme-light': 'light',
    'hw-reader-theme-sepia': 'sepia'
  };

  var dock = root.querySelector('[data-hw-rd-dock]');
  var scrim = root.querySelector('[data-hw-rd-scrim]');
  var openTrigger = null;
  var openName = '';

  function api() {
    return window.HearthWriteChapterReader || {};
  }

  function loadJSON(key) {
    try {
      return JSON.parse(window.localStorage.getItem(key) || 'null');
    } catch (_e) {
      return null;
    }
  }

  function saveJSON(key, value) {
    try {
      window.localStorage.setItem(key, JSON.stringify(value));
    } catch (_e) {
      /* storage unavailable */
    }
  }

  /* ---------- Sheets ---------- */
  function sheet(name) {
    return root.querySelector('[data-hw-rd-sheet="' + name + '"]');
  }

  function syncOpenState() {
    root.classList.toggle('hw-rd--sheet-open', !!openName);
    if (scrim) scrim.hidden = !openName;
    root.querySelectorAll('[data-hw-rd-open]').forEach(function (btn) {
      btn.setAttribute('aria-expanded', btn.getAttribute('data-hw-rd-open') === openName ? 'true' : 'false');
    });
  }

  function closeSheet(restoreFocus) {
    if (!openName) return;
    var el = sheet(openName);
    if (el) el.hidden = true;
    openName = '';
    syncOpenState();
    if (restoreFocus && openTrigger && typeof openTrigger.focus === 'function') openTrigger.focus();
    openTrigger = null;
  }

  function openSheet(name, trigger) {
    var el = sheet(name);
    if (!el) return;
    if (openName && openName !== name) {
      var prev = sheet(openName);
      if (prev) prev.hidden = true;
    }
    el.hidden = false;
    openName = name;
    openTrigger = trigger || null;
    syncOpenState();
    if (name === 'contents') {
      syncTocGroups();
      var current = el.querySelector('.hw-chapter-sidebar__toc-item.is-current');
      if (current && typeof current.scrollIntoView === 'function') current.scrollIntoView({ block: 'nearest' });
    }
    if (!el.hasAttribute('tabindex')) el.setAttribute('tabindex', '-1');
    el.focus({ preventScroll: true });
  }

  function toggleSheet(name, trigger) {
    if (openName === name) closeSheet(true);
    else openSheet(name, trigger);
  }

  /* ---------- Accordion (one open at a time) ---------- */
  function setAccordion(head, open) {
    var item = head.closest('[data-hw-rd-acc-item]');
    var body = document.getElementById(head.getAttribute('aria-controls') || '');
    head.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (item) item.classList.toggle('is-open', open);
    if (body) body.hidden = !open;
  }

  function toggleAccordion(head) {
    var open = head.getAttribute('aria-expanded') !== 'true';
    root.querySelectorAll('[data-hw-rd-acc]').forEach(function (other) {
      if (other !== head) setAccordion(other, false);
    });
    setAccordion(head, open);
  }

  /* ---------- Display settings owned here ---------- */
  var display = (function () {
    var saved = loadJSON(DISPLAY_KEY) || loadJSON(LEGACY_DISPLAY_KEY) || {};
    var out = {
      font: FONTS[saved.font] ? saved.font : DEFAULTS.font,
      para: PARAS[saved.para] ? saved.para : DEFAULTS.para,
      align: saved.align === 'justify' ? 'justify' : DEFAULTS.align,
      bright: Math.max(60, Math.min(100, Number(saved.bright) || DEFAULTS.bright))
    };
    return out;
  })();

  function setPressed(selector, attr, value) {
    root.querySelectorAll(selector).forEach(function (btn) {
      btn.setAttribute('aria-pressed', btn.getAttribute(attr) === value ? 'true' : 'false');
    });
  }

  function applyDisplay() {
    root.setAttribute('data-hw-rd-font', display.font);
    root.setAttribute('data-hw-rd-para', display.para);
    root.setAttribute('data-hw-rd-align', display.align);
    root.style.setProperty('--rd-bright', String(display.bright / 100));
    setPressed('button[data-hw-rd-font]', 'data-hw-rd-font', display.font);
    setPressed('button[data-hw-rd-para]', 'data-hw-rd-para', display.para);
    setPressed('button[data-hw-rd-align]', 'data-hw-rd-align', display.align);
    var range = root.querySelector('[data-hw-rd-brightness]');
    if (range && String(range.value) !== String(display.bright)) range.value = String(display.bright);
    var out = root.querySelector('[data-hw-rd-brightness-out]');
    if (out) out.textContent = display.bright + '%';
  }

  function commitDisplay() {
    applyDisplay();
    saveJSON(DISPLAY_KEY, display);
  }

  /* ---------- Account sync (theme, size, line height) ---------- */
  var syncTimer = 0;

  function queueAccountSync() {
    if (!BOOT.loggedIn || !BOOT.ajaxUrl || !BOOT.nonce) return;
    window.clearTimeout(syncTimer);
    syncTimer = window.setTimeout(function () {
      var reader = api();
      var tools = typeof reader.getToolSettings === 'function' ? reader.getToolSettings() : {};
      var theme = typeof reader.readReaderTheme === 'function' ? THEME_PREF[reader.readReaderTheme()] : '';
      var prefs = { theme: theme || 'ember' };
      if (tools.fontScale) prefs.fontScale = tools.fontScale;
      if (tools.lineHeight) prefs.lineHeight = tools.lineHeight;
      var body = new URLSearchParams();
      body.set('action', 'hw_save_reader_prefs');
      body.set('nonce', BOOT.nonce);
      body.set('prefs', JSON.stringify(prefs));
      fetch(BOOT.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body }).catch(function () {});
    }, 600);
  }

  function adoptAccountTheme() {
    var prefs = BOOT.prefs || {};
    var reader = api();
    if (!prefs.theme || typeof reader.applyReaderTheme !== 'function') return;
    var stored = null;
    try {
      stored = window.localStorage.getItem('hw:readerTheme');
    } catch (_e) {
      stored = null;
    }
    if (stored) return;
    Object.keys(THEME_PREF).forEach(function (cls) {
      if (THEME_PREF[cls] === prefs.theme) reader.applyReaderTheme(root, cls);
    });
  }

  /* ---------- Reset to defaults ---------- */
  function resetFoot() {
    return root.querySelector('[data-hw-rd-reset-foot]');
  }

  function setResetState(state) {
    var foot = resetFoot();
    if (!foot) return;
    foot.classList.toggle('is-confirm', state === 'confirm');
    foot.classList.toggle('is-done', state === 'done');
    var confirm = foot.querySelector('[data-hw-rd-reset-confirm]');
    var done = foot.querySelector('[data-hw-rd-reset-done]');
    if (confirm) confirm.hidden = state !== 'confirm';
    if (done) done.hidden = state !== 'done';
  }

  function resetDefaults() {
    var reader = api();
    if (typeof reader.getToolDefaults === 'function' && typeof reader.setToolSettings === 'function') {
      reader.setToolSettings(reader.getToolDefaults());
    }
    if (typeof reader.applyReaderTheme === 'function') reader.applyReaderTheme(root, 'hw-reader-theme-ember');
    if (typeof reader.setAutoAdvance === 'function') reader.setAutoAdvance(false);
    display.font = DEFAULTS.font;
    display.para = DEFAULTS.para;
    display.align = DEFAULTS.align;
    display.bright = DEFAULTS.bright;
    commitDisplay();
    queueAccountSync();
    setResetState('done');
    window.setTimeout(function () {
      setResetState('');
    }, 2400);
  }

  /* ---------- Contents: group progress follows the stream ---------- */
  var groupQueued = false;

  function syncTocGroups() {
    root.querySelectorAll('[data-hw-rd-group]').forEach(function (group) {
      var items = group.querySelectorAll('.hw-chapter-sidebar__toc-item');
      var done = 0;
      var current = false;
      items.forEach(function (li) {
        if (li.classList.contains('is-completed')) done++;
        if (li.classList.contains('is-current')) current = true;
      });
      var count = group.querySelector('[data-hw-rd-group-count]');
      var text = done + '/' + items.length;
      if (count && count.textContent !== text) count.textContent = text;
      var fill = group.querySelector('[data-hw-rd-group-fill]');
      var pct = items.length && window.HWProgress ? window.HWProgress.pct((done * 100) / items.length) : 0;
      if (fill && fill.style.width !== pct + '%') fill.style.width = pct + '%';
      if (group.classList.contains('is-current') !== current) group.classList.toggle('is-current', current);
    });
  }

  function queueTocGroups() {
    if (groupQueued) return;
    groupQueued = true;
    window.requestAnimationFrame(function () {
      groupQueued = false;
      syncTocGroups();
    });
  }

  /* ---------- Events ---------- */
  root.addEventListener('click', function (event) {
    var target = event.target;
    if (!target || !target.closest) return;

    var opener = target.closest('[data-hw-rd-open]');
    if (opener) {
      toggleSheet(String(opener.getAttribute('data-hw-rd-open') || ''), opener);
      return;
    }
    if (target.closest('[data-hw-rd-close]')) {
      closeSheet(true);
      return;
    }
    if (target.closest('[data-hw-rd-scrim]')) {
      closeSheet(false);
      return;
    }
    var acc = target.closest('[data-hw-rd-acc]');
    if (acc) {
      toggleAccordion(acc);
      return;
    }
    if (target.closest('[data-hw-toc-link]') && openName === 'contents') {
      closeSheet(false);
      return;
    }

    var font = target.closest('button[data-hw-rd-font]');
    if (font) {
      display.font = String(font.getAttribute('data-hw-rd-font'));
      commitDisplay();
      return;
    }
    var para = target.closest('button[data-hw-rd-para]');
    if (para) {
      display.para = String(para.getAttribute('data-hw-rd-para'));
      commitDisplay();
      return;
    }
    var align = target.closest('button[data-hw-rd-align]');
    if (align) {
      display.align = String(align.getAttribute('data-hw-rd-align')) === 'justify' ? 'justify' : 'left';
      commitDisplay();
      return;
    }

    if (target.closest('[data-hw-reader-theme], [data-reader-font], [data-reader-line-height]')) {
      /* Applied by the stream controller's own handler; sync after it ran. */
      window.setTimeout(queueAccountSync, 0);
      return;
    }

    if (target.closest('[data-hw-rd-reset]')) {
      setResetState('confirm');
      return;
    }
    if (target.closest('[data-hw-rd-reset-cancel]')) {
      setResetState('');
      return;
    }
    if (target.closest('[data-hw-rd-reset-go]')) {
      resetDefaults();
    }
  });

  root.addEventListener('input', function (event) {
    var range = event.target && event.target.closest ? event.target.closest('[data-hw-rd-brightness]') : null;
    if (!range) return;
    display.bright = Math.max(60, Math.min(100, Number(range.value) || DEFAULTS.bright));
    commitDisplay();
  });

  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    if (openName) {
      closeSheet(true);
      return;
    }
    if (document.body.classList.contains('hw-distraction-free')) {
      var exit = root.querySelector('[data-hw-distraction-toggle]');
      if (exit) exit.click();
    }
  });

  var toc = root.querySelector('[data-hw-rd-sheet="contents"]');
  if (toc && window.MutationObserver) {
    new MutationObserver(queueTocGroups).observe(toc, { subtree: true, attributes: true, attributeFilter: ['class'] });
  }

  /* ---------- Distraction-free exit reveal (click around or scroll up) ---------- */
  var dfExitBtn = dock ? dock.querySelector('[data-hw-df-exit]') : null;
  if (dock && !dfExitBtn) {
    dfExitBtn = document.createElement('button');
    dfExitBtn.type = 'button';
    dfExitBtn.className = 'hw-rd-df-exit';
    dfExitBtn.setAttribute('data-hw-distraction-toggle', '');
    dfExitBtn.setAttribute('data-hw-df-exit', '');
    dfExitBtn.setAttribute('aria-label', 'Exit distraction-free mode');
    dfExitBtn.innerHTML =
      '<svg class="hw-rd-icon hw-rd-icon--focus" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg>' +
      '<span>Exit distraction-free</span>';
    dock.appendChild(dfExitBtn);
  }

  var dfRevealTimer = 0;
  var dfLastScrollY = window.scrollY || window.pageYOffset || 0;

  function hideDfExit() {
    window.clearTimeout(dfRevealTimer);
    document.body.classList.remove('hw-df-reveal');
  }

  function revealDfExit() {
    if (!document.body.classList.contains('hw-distraction-free')) return;
    document.body.classList.add('hw-df-reveal');
    window.clearTimeout(dfRevealTimer);
    dfRevealTimer = window.setTimeout(function () {
      if (dfExitBtn && (dfExitBtn.matches(':hover') || document.activeElement === dfExitBtn)) return;
      document.body.classList.remove('hw-df-reveal');
    }, 3500);
  }

  if (dfExitBtn) {
    dfExitBtn.addEventListener('mouseenter', function () {
      window.clearTimeout(dfRevealTimer);
    });
    dfExitBtn.addEventListener('mouseleave', function () {
      if (document.body.classList.contains('hw-distraction-free')) revealDfExit();
    });
  }

  document.addEventListener('click', function (event) {
    var target = event.target;
    if (!target || !target.closest) return;
    if (target.closest('[data-hw-distraction-toggle]')) {
      /* Close any open sheet when entering/exiting distraction-free and reset reveal state. */
      if (openName) closeSheet(false);
      hideDfExit();
      return;
    }
    if (!document.body.classList.contains('hw-distraction-free')) return;
    if (target.closest('a, button, input, textarea, select, [data-reader-discussion]')) return;
    if (document.body.classList.contains('hw-df-reveal')) {
      hideDfExit();
    } else {
      revealDfExit();
    }
  });

  window.addEventListener('scroll', function () {
    var y = window.scrollY || window.pageYOffset || 0;
    var delta = y - dfLastScrollY;
    dfLastScrollY = y;
    if (!document.body.classList.contains('hw-distraction-free')) {
      hideDfExit();
      return;
    }
    if (delta < -12) {
      revealDfExit();
    } else if (delta > 12) {
      hideDfExit();
    }
  }, { passive: true });

  /* iOS only exposes safe-area insets to pages that opt in with viewport-fit=cover. */
  try {
    var viewport = document.querySelector('meta[name="viewport"]');
    var content = viewport ? viewport.getAttribute('content') || '' : '';
    if (viewport && content.indexOf('viewport-fit') === -1) {
      viewport.setAttribute('content', content.replace(/\s+$/, '') + ', viewport-fit=cover');
    }
  } catch (_e) {
    /* ignore */
  }

  /* Discussion starts collapsed; reopen only if left open earlier in this tab. */
  var DISC_OPEN_KEY = 'hw:readerDiscussionOpen';
  function discussionRemembered() {
    try {
      return window.sessionStorage.getItem(DISC_OPEN_KEY) === '1';
    } catch (_e) {
      return false;
    }
  }
  function rememberDiscussion(e) {
    var t = e.target && e.target.closest ? e.target.closest('[data-discussion-toggle]') : null;
    if (!t) return;
    window.setTimeout(function () {
      try {
        window.sessionStorage.setItem(
          DISC_OPEN_KEY,
          t.getAttribute('aria-expanded') === 'true' ? '1' : '0'
        );
      } catch (_err) {
        /* storage unavailable */
      }
    }, 0);
  }
  root.addEventListener('click', rememberDiscussion);
  var discToggle = root.querySelector('.hw-discussion-toggle[aria-expanded="false"]');
  if (discToggle && discussionRemembered()) {
    window.setTimeout(function () {
      if (discToggle.getAttribute('aria-expanded') === 'false') discToggle.click();
    }, 0);
  }

  applyDisplay();
  syncOpenState();
  adoptAccountTheme();
  // Wave 4A: Sentence-chunked Web Speech TTS Companion + Styled PWA Offline Cache.
  var ttsRates = [1.0, 1.25, 1.5, 1.75, 0.85];
  var ttsRateIdx = 0;
  var ttsBtn = document.querySelector('[data-hw-tts-toggle]');
  var ttsPauseBtn = document.querySelector('[data-hw-tts-pause]');
  var ttsStopBtn = document.querySelector('[data-hw-tts-stop]');
  var ttsRateBtn = document.querySelector('[data-hw-tts-rate]');
  var ttsVoiceSel = document.querySelector('[data-hw-tts-voice]');

  if (ttsBtn && typeof window.speechSynthesis !== 'undefined') {
    var ttsQueue = [];
    var ttsPos = 0;
    var ttsSpeaking = false;
    var ttsPaused = false;
    var ttsKeepAlive = null;
    var ttsActiveEl = null;

    var clearHighlight = function () {
      if (ttsActiveEl) {
        ttsActiveEl.classList.remove('hw-tts-active');
        ttsActiveEl = null;
      }
    };

    var stopKeepAlive = function () {
      if (ttsKeepAlive) {
        window.clearInterval(ttsKeepAlive);
        ttsKeepAlive = null;
      }
    };

    var startKeepAlive = function () {
      stopKeepAlive();
      // Chrome pauses long utterances after ~15s; periodic pause/resume keeps synthesis alive.
      ttsKeepAlive = window.setInterval(function () {
        if (!ttsSpeaking || ttsPaused) return;
        try {
          if (window.speechSynthesis.speaking && !window.speechSynthesis.paused) {
            window.speechSynthesis.pause();
            window.speechSynthesis.resume();
          }
        } catch (e) {}
      }, 10000);
    };

    var populateVoices = function () {
      if (!ttsVoiceSel) return;
      var voices = [];
      try { voices = window.speechSynthesis.getVoices() || []; } catch (e) {}
      if (!voices.length) return;
      var prev = ttsVoiceSel.value;
      ttsVoiceSel.innerHTML = '<option value="">Default voice</option>';
      voices.slice(0, 60).forEach(function (v) {
        var opt = document.createElement('option');
        opt.value = v.name;
        opt.textContent = v.name + (v.lang ? ' (' + v.lang + ')' : '');
        ttsVoiceSel.appendChild(opt);
      });
      if (prev) ttsVoiceSel.value = prev;
    };
    populateVoices();
    if ('onvoiceschanged' in window.speechSynthesis) {
      window.speechSynthesis.onvoiceschanged = populateVoices;
    }

    var ttsLabel = ttsBtn.querySelector('[data-hw-tts-label]') || ttsBtn;
    var syncTtsUi = function () {
      var state = !ttsSpeaking ? 'idle' : (ttsPaused ? 'paused' : 'playing');
      ttsBtn.setAttribute('data-state', state);
      ttsBtn.setAttribute('aria-pressed', ttsSpeaking && !ttsPaused ? 'true' : 'false');
      ttsLabel.textContent = state === 'playing' ? 'Pause' : (state === 'paused' ? 'Resume' : 'Play');
      if (ttsPauseBtn) {
        ttsPauseBtn.hidden = !ttsSpeaking;
        ttsPauseBtn.textContent = ttsPaused ? 'Resume' : 'Pause';
      }
      if (ttsStopBtn) {
        ttsStopBtn.hidden = !ttsSpeaking;
      }
    };

    var stopTts = function () {
      ttsSpeaking = false;
      ttsPaused = false;
      ttsQueue = [];
      ttsPos = 0;
      stopKeepAlive();
      clearHighlight();
      try { window.speechSynthesis.cancel(); } catch (e) {}
      syncTtsUi();
    };

    var buildQueue = function () {
      var bodyEl = document.querySelector('.hw-chapter-body');
      if (!bodyEl) return [];
      var nodes = bodyEl.querySelectorAll('p, h2, h3, blockquote');
      var items = [];
      if (!nodes.length) {
        var raw = String(bodyEl.innerText || bodyEl.textContent || '').trim();
        if (raw) items.push({ el: bodyEl, text: raw.slice(0, 1200) });
        return items;
      }
      nodes.forEach(function (el) {
        var txt = String(el.innerText || el.textContent || '').replace(/\s+/g, ' ').trim();
        if (!txt) return;
        var sentences = txt.match(/[^.!?]+[.!?]+|[^.!?]+$/g) || [txt];
        sentences.forEach(function (s) {
          var clean = s.trim();
          if (clean) items.push({ el: el, text: clean });
        });
      });
      return items;
    };

    var speakCurrent = function () {
      if (!ttsSpeaking || ttsPos >= ttsQueue.length) {
        stopTts();
        return;
      }
      var item = ttsQueue[ttsPos];
      if (ttsActiveEl !== item.el) {
        clearHighlight();
        ttsActiveEl = item.el;
        ttsActiveEl.classList.add('hw-tts-active');
        try { ttsActiveEl.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) {}
      }
      var utt = new SpeechSynthesisUtterance(item.text);
      utt.rate = ttsRates[ttsRateIdx] || 1.0;
      if (ttsVoiceSel && ttsVoiceSel.value) {
        var voices = window.speechSynthesis.getVoices() || [];
        for (var i = 0; i < voices.length; i++) {
          if (voices[i].name === ttsVoiceSel.value) {
            utt.voice = voices[i];
            break;
          }
        }
      }
      utt.onend = function () {
        if (!ttsSpeaking || ttsPaused) return;
        ttsPos += 1;
        speakCurrent();
      };
      utt.onerror = function (ev) {
        if (ev && (ev.error === 'interrupted' || ev.error === 'canceled')) return;
        stopTts();
      };
      window.speechSynthesis.speak(utt);
    };

    ttsBtn.addEventListener('click', function () {
      if (ttsSpeaking) {
        if (!ttsPaused) {
          ttsPaused = true;
          try { window.speechSynthesis.pause(); } catch (e) {}
        } else {
          ttsPaused = false;
          try { window.speechSynthesis.resume(); } catch (e) {}
        }
        syncTtsUi();
        return;
      }
      var q = buildQueue();
      if (!q.length) return;
      try { window.speechSynthesis.cancel(); } catch (e) {}
      ttsQueue = q;
      ttsPos = 0;
      ttsSpeaking = true;
      ttsPaused = false;
      syncTtsUi();
      startKeepAlive();
      speakCurrent();
    });

    if (ttsPauseBtn) {
      ttsPauseBtn.addEventListener('click', function () {
        if (!ttsSpeaking) return;
        if (!ttsPaused) {
          ttsPaused = true;
          try { window.speechSynthesis.pause(); } catch (e) {}
        } else {
          ttsPaused = false;
          try { window.speechSynthesis.resume(); } catch (e) {}
        }
        syncTtsUi();
      });
    }

    if (ttsStopBtn) {
      ttsStopBtn.addEventListener('click', stopTts);
    }

    if (ttsRateBtn) {
      ttsRateBtn.addEventListener('change', function () {
        var chosen = parseFloat(ttsRateBtn.value) || 1.0;
        var idx = ttsRates.indexOf(chosen);
        ttsRateIdx = idx >= 0 ? idx : 0;
        if (ttsSpeaking && !ttsPaused) {
          try { window.speechSynthesis.cancel(); } catch (e) {}
          speakCurrent();
        }
      });
    }

    window.addEventListener('beforeunload', stopTts);
  }

  // Offline reading (single chapter + Save next 10 + asset pre-cache + count indicator)
  var offlineBadge = document.querySelector('[data-hw-offline-count]');
  var updateOfflineCount = function (explicitCount) {
    if (!offlineBadge) return;
    if (typeof explicitCount === 'number') {
      offlineBadge.textContent = explicitCount > 0 ? (explicitCount === 1 ? '1 chapter saved' : explicitCount + ' chapters saved') : '';
      return;
    }
    if (!('caches' in window)) return;
    caches.open('hw-offline-chapters-v2').then(function (c) { return c.keys(); }).then(function (keys) {
      offlineBadge.textContent = keys.length > 0 ? (keys.length === 1 ? '1 chapter saved' : keys.length + ' chapters saved') : '';
    }).catch(function () {});
  };
  updateOfflineCount();

  var collectPageAssets = function () {
    var out = [];
    var seen = {};
    var add = function (u) {
      if (!u || seen[u]) return;
      seen[u] = true;
      out.push(u);
    };
    document.querySelectorAll('link[rel="stylesheet"][href]').forEach(function (el) {
      add(el.href);
    });
    var walkSheet = function (sheet) {
      if (!sheet) return;
      if (sheet.href) add(sheet.href);
      try {
        var rules = sheet.cssRules || [];
        for (var i = 0; i < rules.length; i++) {
          if (rules[i] && rules[i].styleSheet) walkSheet(rules[i].styleSheet);
        }
      } catch (e) {}
    };
    try {
      for (var s = 0; s < document.styleSheets.length; s++) {
        walkSheet(document.styleSheets[s]);
      }
    } catch (e) {}
    document.querySelectorAll('script[src]').forEach(function (el) {
      try {
        if (new URL(el.src, window.location.href).origin === window.location.origin) {
          add(el.src);
        }
      } catch (e) {}
    });
    return out;
  };

  var cacheOfflineUrls = function (btn, swUrl, urls, doneLabel) {
    if (!swUrl || !('serviceWorker' in navigator)) return;
    btn.disabled = true;
    var orig = btn.textContent;
    btn.textContent = 'Saving…';
    navigator.serviceWorker.register(swUrl, { scope: '/' })
      .then(function () { return navigator.serviceWorker.ready; })
      .then(function (reg) {
        var sw = reg.active || reg.waiting || reg.installing;
        if (!sw) throw new Error('no sw');
        return new Promise(function (resolve) {
          var timer = window.setTimeout(function () { resolve(null); }, 4000);
          var onMsg = function (ev) {
            if (ev.data && ev.data.type === 'HW_CACHE_DONE') {
              window.clearTimeout(timer);
              navigator.serviceWorker.removeEventListener('message', onMsg);
              resolve(ev.data.count);
            }
          };
          navigator.serviceWorker.addEventListener('message', onMsg);
          sw.postMessage({ type: 'HW_CACHE_URLS', urls: urls, assets: collectPageAssets() });
        });
      })
      .then(function (count) {
        btn.textContent = doneLabel;
        updateOfflineCount(typeof count === 'number' ? count : undefined);
      })
      .catch(function () {
        btn.textContent = orig || 'Unavailable';
      })
      .finally(function () {
        btn.disabled = false;
      });
  };

  var offlineBtn = document.querySelector('[data-hw-offline-save]');
  if (offlineBtn && 'serviceWorker' in navigator) {
    offlineBtn.addEventListener('click', function () {
      var swUrl = String(offlineBtn.getAttribute('data-sw-url') || '');
      var urls = [window.location.href];
      cacheOfflineUrls(offlineBtn, swUrl, urls, 'Saved offline');
    });
  }

  var offlineBatchBtn = document.querySelector('[data-hw-offline-save-batch]');
  if (offlineBatchBtn && 'serviceWorker' in navigator) {
    offlineBatchBtn.addEventListener('click', function () {
      var swUrl = String(offlineBatchBtn.getAttribute('data-sw-url') || '');
      var urls = [window.location.href];
      try {
        var parsed = JSON.parse(String(offlineBatchBtn.getAttribute('data-hw-offline-urls') || '[]'));
        if (Array.isArray(parsed) && parsed.length) urls = parsed;
      } catch (e) {}
      cacheOfflineUrls(offlineBatchBtn, swUrl, urls, 'Saved');
    });
  }

  // PWA Install prompt
  var installBtn = document.querySelector('[data-hw-pwa-install]');
  var deferredInstall = null;
  window.addEventListener('beforeinstallprompt', function (ev) {
    ev.preventDefault();
    deferredInstall = ev;
    if (installBtn) installBtn.hidden = false;
  });
  if (installBtn) {
    installBtn.addEventListener('click', function () {
      if (!deferredInstall) return;
      deferredInstall.prompt();
      deferredInstall.userChoice.finally(function () {
        deferredInstall = null;
        installBtn.hidden = true;
      });
    });
  }

  if (dock) dock.hidden = false;
})();
