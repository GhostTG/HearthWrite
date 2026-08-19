(function () {
  'use strict';

  window.HearthWriteChapterReader = Object.assign(
    {},
    window.HearthWriteChapterReader || {},
    { assetVersion: '2026_05_15_reader_polish_v3' }
  );

  function debugLog() {
    if (!window.HW_READER_DEBUG) return;
    var args = Array.prototype.slice.call(arguments);
    console.log.apply(console, args);
  }

  debugLog('HW stream JS loaded');

  var AUTO_ADVANCE_KEY = 'hw_reader_auto_advance';
  var DISTRACTION_KEY = 'hw:readerDistractionFree';
  var READER_THEME_KEY = 'hw:readerTheme';
  var READER_THEMES = ['', 'hw-reader-theme-ember', 'hw-reader-theme-light'];
  var COMPLETE_THRESHOLD = 99.4;
  var PREFETCH_THRESHOLD = 76;
  /** Next chapter body loads once current chapter scroll reaches this % (0–100). */
  var PRELOAD_NEXT_AT = 90;
  var preloadRequested = new Set();

  var state = {
    activeChapterId: 0,
    loadedChapters: {},
    prefetchedPayloads: {},
    autoAdvanceEnabled: false,
    currentChapterProgress: 0,
    sectionState: {},
    visibleRatios: {},
    pendingRaf: 0
  };
  var HW_LIKE_DEBUG = false;

  /** Blocks duplicate vote POSTs per comment until the prior request settles. */
  var pendingCommentVotes = new Set();

  var VOTE_SVG_UP =
    '<span class="hw-icon hw-icon-arrow-up" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><circle cx="12" cy="12" r="9"/><path d="M12 17V7M8 11l4-4 4 4"/></svg></span>';
  var VOTE_SVG_DOWN =
    '<span class="hw-icon hw-icon-arrow-down" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><circle cx="12" cy="12" r="9"/><path d="M12 7v10M8 13l4 4 4-4"/></svg></span>';

  var TOOL_DEFAULTS = {
    fontScale: 1,
    lineHeight: 1.75,
    width: 820
  };
  var STORAGE_KEYS = {
    fontScale: 'hw:readerFontScale',
    lineHeight: 'hw:readerLineHeight',
    width: 'hw:readerWidth',
    widthPreset: 'hw:readerWidthPreset'
  };
  var WIDTH_PRESETS = { narrow: 720, comfortable: 820, wide: 980 };
  var FOCUS_WIDTH_PRESETS = { narrow: 900, comfortable: 1000, wide: 1100 };
  var WIDTH_PRESET_DEFAULT = 'comfortable';

  /** Reading width: incremental steps (px). Default 820 is included between step rungs. */
  var READER_WIDTH_MIN = 560;
  var READER_WIDTH_MAX = 1100;
  var READER_WIDTH_DEFAULT = 820;
  var READER_WIDTH_STEP = 80;

  /** Line height: incremental steps. */
  var READER_LH_MIN = 1.35;
  var READER_LH_MAX = 2.35;
  var READER_LH_DEFAULT = 1.75;
  var READER_LH_STEP = 0.1;

  function discreteReaderWidthsList() {
    var out = [];
    var w;
    for (w = READER_WIDTH_MIN; w <= READER_WIDTH_MAX; w += READER_WIDTH_STEP) {
      out.push(w);
    }
    if (out.indexOf(READER_WIDTH_DEFAULT) === -1) {
      out.push(READER_WIDTH_DEFAULT);
      out.sort(function (a, b) {
        return a - b;
      });
    }
    return out;
  }

  function snapReaderWidth(px) {
    var list = discreteReaderWidthsList();
    var n = Number(px);
    if (!isFinite(n)) n = READER_WIDTH_DEFAULT;
    n = Math.max(READER_WIDTH_MIN, Math.min(READER_WIDTH_MAX, n));
    var best = list[0];
    var bd = Math.abs(best - n);
    list.forEach(function (x) {
      var d = Math.abs(x - n);
      if (d < bd) {
        best = x;
        bd = d;
      }
    });
    return best;
  }

  function stepReaderWidth(current, delta) {
    var list = discreteReaderWidthsList();
    var cur = snapReaderWidth(current);
    var i = list.indexOf(cur);
    if (i < 0) i = list.indexOf(READER_WIDTH_DEFAULT);
    if (i < 0) i = 0;
    var j = Math.max(0, Math.min(list.length - 1, i + delta));
    return list[j];
  }

  function discreteReaderLineHeightsList() {
    var out = [];
    var x;
    for (x = READER_LH_MIN; x <= READER_LH_MAX + 1e-6; x += READER_LH_STEP) {
      out.push(Math.round(x * 100) / 100);
    }
    return out;
  }

  function snapReaderLineHeight(lh) {
    var list = discreteReaderLineHeightsList();
    var n = Math.round(Number(lh) * 100) / 100;
    if (!isFinite(n)) n = READER_LH_DEFAULT;
    n = Math.max(READER_LH_MIN, Math.min(READER_LH_MAX, n));
    var best = list[0];
    var bd = Math.abs(best - n);
    list.forEach(function (x) {
      var d = Math.abs(x - n);
      if (d < bd) {
        best = x;
        bd = d;
      }
    });
    return best;
  }

  function stepReaderLineHeight(current, delta) {
    var list = discreteReaderLineHeightsList();
    var cur = snapReaderLineHeight(current);
    var i = list.indexOf(cur);
    if (i < 0) i = list.indexOf(READER_LH_DEFAULT);
    if (i < 0) i = 0;
    var j = Math.max(0, Math.min(list.length - 1, i + delta));
    return list[j];
  }

  function setTripletControlAttrs(group, attrName, values) {
    if (!group) return;
    var buttons = group.querySelectorAll('.hw-reader-tool-btn');
    if (buttons.length < 3) return;
    for (var i = 0; i < 3; i++) {
      buttons[i].setAttribute(attrName, values[i]);
    }
  }

  /** Shortcode markup omits data-* hooks; wire first font row + line/width rows by block order. */
  function wireReaderToolControlAttributes(root) {
    var toolRoot = root.querySelector('.hw-reader-panel--tools .hw-reader-tools');
    if (!toolRoot || toolRoot.getAttribute('data-hw-reader-tools-wired') === '1') return;
    var blocks = toolRoot.querySelectorAll('.hw-reader-tools__block:not(.hw-reader-tools__block--switch)');
    var groups = [];
    blocks.forEach(function (b) {
      var g = b.querySelector('.hw-reader-tools__group');
      if (g) groups.push(g);
    });
    if (groups.length >= 4) {
      setTripletControlAttrs(groups[0], 'data-reader-font', ['decrease', 'default', 'increase']);
      setTripletControlAttrs(groups[2], 'data-reader-line-height', ['decrease', 'default', 'increase']);
      setTripletControlAttrs(groups[3], 'data-reader-width', ['decrease', 'default', 'increase']);
    }
    toolRoot.setAttribute('data-hw-reader-tools-wired', '1');
  }

  function clampPct(v) {
    var n = Number(v);
    if (!isFinite(n)) return 0;
    return Math.max(0, Math.min(100, n));
  }

  function labelText(pct) {
    var cfg = window.HearthWriteChapterReader || {};
    var tail = typeof cfg.afterNumber === 'string' ? cfg.afterNumber : 'through chapter';
    return String(Math.round(pct)) + '% ' + tail;
  }

  function readAutoAdvance() {
    try {
      return window.localStorage.getItem(AUTO_ADVANCE_KEY) === '1';
    } catch (_e) {
      return false;
    }
  }

  function writeAutoAdvance(v) {
    try {
      window.localStorage.setItem(AUTO_ADVANCE_KEY, v ? '1' : '0');
    } catch (_e) {
      // ignore storage failure
    }
  }

  function readDistraction() {
    try {
      return window.localStorage.getItem(DISTRACTION_KEY) === '1';
    } catch (_e) {
      return false;
    }
  }

  function writeDistraction(v) {
    try {
      window.localStorage.setItem(DISTRACTION_KEY, v ? '1' : '0');
    } catch (_e) {
      // ignore storage failure
    }
  }

  function readReaderTheme() {
    try {
      return String(window.localStorage.getItem(READER_THEME_KEY) || '');
    } catch (_e) {
      return '';
    }
  }

  function writeReaderTheme(cls) {
    try {
      window.localStorage.setItem(READER_THEME_KEY, cls || '');
    } catch (_e) {
      // ignore storage failure
    }
  }

  function applyReaderTheme(root, themeClass) {
    READER_THEMES.forEach(function (cls) {
      if (cls) root.classList.remove(cls);
    });
    if (themeClass) root.classList.add(themeClass);
    writeReaderTheme(themeClass);
  }

  function cycleReaderTheme(root) {
    var current = readReaderTheme();
    var idx = READER_THEMES.indexOf(current);
    var next = READER_THEMES[(idx + 1) % READER_THEMES.length];
    applyReaderTheme(root, next);
  }

  function readWidthPreset() {
    var preset = String(window.localStorage.getItem(STORAGE_KEYS.widthPreset) || WIDTH_PRESET_DEFAULT);
    if (!WIDTH_PRESETS[preset]) preset = WIDTH_PRESET_DEFAULT;
    return preset;
  }

  function widthPxForPreset(preset, inFocus) {
    var map = inFocus ? FOCUS_WIDTH_PRESETS : WIDTH_PRESETS;
    return map[preset] || WIDTH_PRESETS.comfortable;
  }

  function applyWidthPreset(root, vals, preset) {
    var p = preset || readWidthPreset();
    var inFocus = document.body.classList.contains('hw-distraction-free');
    vals.width = widthPxForPreset(p, inFocus);
    window.localStorage.setItem(STORAGE_KEYS.widthPreset, p);
    applyReaderVars(root, vals);
    saveToolSettings(vals);
    syncFocusWidthButtons(root, p);
    syncToolButtonState(root, vals);
  }

  function syncFocusWidthButtons(root, preset) {
    root.querySelectorAll('[data-hw-focus-width]').forEach(function (btn) {
      var mode = String(btn.getAttribute('data-hw-focus-width') || '');
      var active = mode === preset;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
  }

  function applyDistractionMode(root, on, toolSettings) {
    document.body.classList.toggle('hw-distraction-free', !!on);
    root.classList.toggle('hw-reader--focus-mode', !!on);
    var chrome = root.querySelector('[data-hw-focus-chrome]');
    var foot = root.querySelector('[data-hw-focus-foot]');
    var topProgress = root.querySelector('[data-reader-top-progress], .hw-chapter-progress-chrome');
    if (chrome) {
      chrome.hidden = !on;
      if (on) {
        chrome.classList.add('hw-focus-toolbar-visible');
        chrome.classList.remove('hw-focus-toolbar-hidden');
      }
    }
    if (foot) foot.hidden = !on;
    if (topProgress) topProgress.hidden = !!on;
    root.querySelectorAll('[data-hw-distraction-toggle]').forEach(function (btn) {
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    if (toolSettings) applyWidthPreset(root, toolSettings, readWidthPreset());
    if (on) initFocusToolbarAutoHide(root);
  }

  function initFocusToolbarAutoHide(root) {
    var chrome = root.querySelector('[data-hw-focus-chrome]');
    if (!chrome || chrome._hwFocusToolbarWired) return;
    chrome._hwFocusToolbarWired = true;
    var lastScrollY = window.scrollY || 0;
    var ticking = false;

    function showToolbar() {
      chrome.classList.add('hw-focus-toolbar-visible');
      chrome.classList.remove('hw-focus-toolbar-hidden');
    }

    function hideToolbar() {
      if ((window.scrollY || 0) < 100) return;
      chrome.classList.add('hw-focus-toolbar-hidden');
      chrome.classList.remove('hw-focus-toolbar-visible');
    }

    function onScroll() {
      if (ticking) return;
      ticking = true;
      window.requestAnimationFrame(function () {
        var y = window.scrollY || 0;
        var delta = y - lastScrollY;
        if (y < 100) showToolbar();
        else if (delta > 8) hideToolbar();
        else if (delta < -8) showToolbar();
        lastScrollY = y;
        ticking = false;
      });
    }

    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('mousemove', function (event) {
      if (event && event.clientY < 90) showToolbar();
    }, { passive: true });
    window.addEventListener(
      'touchstart',
      function (event) {
        var touch = event.touches && event.touches[0];
        if (touch && touch.clientY < 120) showToolbar();
      },
      { passive: true }
    );
  }

  function initDistractionMode(root, toolSettings) {
    applyDistractionMode(root, readDistraction(), toolSettings);
    applyReaderTheme(root, readReaderTheme());
  }

  function initSessionTimeSpent(root) {
    var el = root.querySelector('[data-hw-time-spent]');
    if (!el) return;
    var key = 'hw:readerSessionStart:' + String(root.getAttribute('data-hw-story-id') || 'default');
    var start = 0;
    try {
      start = Number(window.sessionStorage.getItem(key) || 0) || 0;
      if (!start) {
        start = Date.now();
        window.sessionStorage.setItem(key, String(start));
      }
    } catch (_e) {
      start = Date.now();
    }
    function tick() {
      var mins = Math.max(0, Math.floor((Date.now() - start) / 60000));
      el.textContent = mins < 1 ? 'Just started this session' : mins + ' min this session';
    }
    tick();
    window.setInterval(tick, 30000);
  }

  function createChapterSeparator() {
    var sep = document.createElement('div');
    sep.className = 'hw-reader-chapter-separator';
    sep.setAttribute('aria-hidden', 'true');
    sep.innerHTML = '<span></span><span class="hw-reader-chapter-separator__icon">✦</span><span></span>';
    return sep;
  }

  function getSectionByChapterId(stream, chapterId) {
    return stream.querySelector('[data-hw-stream-chapter][data-chapter-id="' + String(chapterId) + '"]');
  }

  function sectionProgressPct(section) {
    var article = section.querySelector('[data-hw-reader-article], .hw-reader-chapter-body, .hw-chapter-body');
    if (!article) return 0;
    var st = window.scrollY || document.documentElement.scrollTop || 0;
    var vh = window.innerHeight || 1;
    var rect = article.getBoundingClientRect();
    var topDoc = st + rect.top;
    var h = article.scrollHeight || rect.height || 1;
    var bottomDoc = topDoc + h;
    var readY = st + vh * 0.32;
    var span = (bottomDoc - vh * 0.12) - topDoc;
    if (span <= 8) return 0;
    return clampPct(((readY - topDoc) / span) * 100);
  }

  function meaningfulScrollChapter(section) {
    var article = section.querySelector('[data-hw-reader-article], .hw-reader-chapter-body, .hw-chapter-body');
    if (!article) return false;
    var doc = document.documentElement;
    var body = document.body;
    var winH = window.innerHeight || 1;
    var docH = Math.max(doc.scrollHeight, body ? body.scrollHeight : 0);
    var scrollRange = docH - winH;
    var ah = article.scrollHeight || 0;
    if (scrollRange <= 48) return false;
    if (ah <= winH * 0.42) return false;
    return true;
  }

  function getChapterState(chapterId) {
    var key = String(chapterId);
    if (!state.sectionState[key]) {
      state.sectionState[key] = {
        completed: false,
        dwellTimer: null,
        prefetching: false
      };
    }
    return state.sectionState[key];
  }

  function updateTocHighlight(chapterId, root) {
    updateReaderTocActive(chapterId, root);
  }

  function ensureTocStatus(link) {
    if (!link) return null;
    var status = link.querySelector('.hw-toc-item__status');
    if (!status) {
      status = document.createElement('span');
      status.className = 'hw-toc-item__status';
      link.appendChild(status);
    }
    return status;
  }

  function updateTocCompletedStates(root, storyId, activeChapterId) {
    var progress = getReadingProgress(storyId);
    var farthestIndex = progress ? Number(progress.index) || 0 : 0;
    var activeOrd = 0;
    root.querySelectorAll('.hw-chapter-sidebar__toc-item').forEach(function (li) {
      var link = li.querySelector('[data-hw-toc-link]');
      var idx = Number(li.getAttribute('data-chapter-index') || 0) || 0;
      var linkId = link ? String(link.getAttribute('data-chapter-id') || '') : '';
      if (linkId && linkId === String(activeChapterId || '')) activeOrd = idx;
    });
    var progressIndex = Math.max(farthestIndex, activeOrd);
    root.querySelectorAll('.hw-chapter-sidebar__toc-item').forEach(function (li) {
      if (li.classList.contains('is-current') || li.classList.contains('is-active')) return;
      var idx = Number(li.getAttribute('data-chapter-index') || 0) || 0;
      var link = li.querySelector('[data-hw-toc-link]');
      li.classList.remove('is-completed');
      if (idx > 0 && idx < progressIndex) li.classList.add('is-completed');
      var status = link ? link.querySelector('.hw-toc-item__status') : null;
      if (li.classList.contains('is-completed')) {
        status = ensureTocStatus(link);
        if (status) status.textContent = 'Completed';
      } else if (status) {
        status.remove();
      }
    });
  }

  function updateReaderTocActive(chapterId, root) {
    var id = String(chapterId || '');
    var tocSelectors = '.hw-reader-toc a, .hw-reader-toc-item, [data-reader-toc-item], [data-reader-toc-chapter-id], [data-hw-toc-link]';
    var items = Array.prototype.slice.call(root.querySelectorAll(tocSelectors));

    root.querySelectorAll('.hw-chapter-sidebar__toc-item').forEach(function (li) {
      li.classList.remove('is-active', 'active', 'current', 'current-chapter', 'current-menu-item', 'is-current');
    });
    items.forEach(function (item) {
      item.classList.remove('is-active', 'active', 'current', 'current-chapter', 'current-menu-item', 'is-current');
      item.removeAttribute('aria-current');
      var status = item.querySelector('.hw-toc-item__status');
      if (status) status.remove();
    });

    var matched = 0;
    items.forEach(function (item) {
      var itemId = String(
        item.getAttribute('data-chapter-id') ||
        item.getAttribute('data-reader-toc-chapter-id') ||
        ''
      );
      if (itemId === id && id) {
        matched++;
        item.classList.add('is-active');
        item.setAttribute('aria-current', 'true');
        var li = item.closest('.hw-chapter-sidebar__toc-item');
        if (li) {
          li.classList.add('is-active', 'is-current');
          var status = ensureTocStatus(item);
          if (status) status.textContent = 'Current';
        }
      }
    });
    var storyId = Number(root.getAttribute('data-hw-story-id') || 0) || 0;
    updateTocCompletedStates(root, storyId, id);
    debugLog('[HW Reader] TOC active update', { chapterId: id, matched: matched });
  }

  function getVisiblePixels(el) {
    if (!el) return 0;
    var rect = el.getBoundingClientRect();
    var top = Math.max(rect.top, 0);
    var bottom = Math.min(rect.bottom, window.innerHeight || 0);
    return Math.max(0, bottom - top);
  }

  function getChapters(stream) {
    return Array.prototype.slice.call(stream.querySelectorAll('.hw-reader-chapter[data-chapter-id]'));
  }

  function getActiveChapterByViewport(chapters) {
    var best = null;
    var bestPx = -1;
    chapters.forEach(function (ch) {
      var px = getVisiblePixels(ch);
      if (px > bestPx) {
        bestPx = px;
        best = ch;
      }
    });
    return best;
  }

  function getChapterAtViewportCenter(chapters) {
    var y = (window.innerHeight || 0) * 0.45;
    var best = null;
    var bestDistance = Infinity;
    chapters.forEach(function (chapter) {
      var rect = chapter.getBoundingClientRect();
      if (rect.top <= y && rect.bottom >= y) {
        best = chapter;
        bestDistance = 0;
        return;
      }
      var distance = Math.min(
        Math.abs(rect.top - y),
        Math.abs(rect.bottom - y)
      );
      if (distance < bestDistance) {
        best = chapter;
        bestDistance = distance;
      }
    });
    return best;
  }

  /** Mutable list of chapter sections; refreshed by collectReaderChapters (seamless append). */
  var chapters = [];

  function collectReaderChapters(stream) {
    if (!stream) {
      chapters = [];
      return chapters;
    }
    chapters = Array.prototype.slice.call(stream.querySelectorAll('.hw-reader-chapter[data-chapter-id]'));
    chapters.forEach(function (chapter, index) {
      if (!chapter.getAttribute('data-chapter-index')) {
        chapter.setAttribute('data-chapter-index', String(index + 1));
      }
    });
    return chapters;
  }

  /**
   * Reading progress through the current chapter block (0–1) from viewport vs chapter rect.
   * Used for progress chrome on every scroll tick so short chapters and seamless loads stay in sync.
   */
  function getChapterProgress(chapter) {
    if (!chapter) return 0;
    var rect = chapter.getBoundingClientRect();
    var viewportH = window.innerHeight || document.documentElement.clientHeight || 1;
    var scrollable = Math.max(1, rect.height - viewportH);
    var scrolled = Math.min(Math.max(-rect.top, 0), scrollable);

    if (rect.height <= viewportH) {
      var center = viewportH * 0.45;
      return rect.top <= center ? 1 : 0;
    }

    return scrolled / scrollable;
  }

  function getCurrentActiveChapter(stream) {
    if (!stream) return null;
    collectReaderChapters(stream);
    var a = null;
    if (state.activeChapterId && state.loadedChapters[state.activeChapterId]) {
      a = state.loadedChapters[state.activeChapterId];
    }
    if (!a) {
      a = getChapterAtViewportCenter(chapters) || getActiveChapterByViewport(chapters) || resolveDominantChapterSection(stream);
    }
    if (a) return a;
    return stream.querySelector('.hw-reader-chapter[data-chapter-id]');
  }

  function updateAllReaderProgress(root, stream) {
    if (!root || !stream) return;
    collectReaderChapters(stream);
    var chapter =
      getChapterAtViewportCenter(chapters) ||
      getActiveChapterByViewport(chapters) ||
      resolveDominantChapterSection(stream);
    if (!chapter) return;
    var chapterProgress = getChapterProgress(chapter);
    updateReaderProgressUI(root, chapter, chapterProgress);
  }

  var chapterLikeState = new Map();

  /** Fallback bottom heart markup when cfg.icons.heart is not custom HTML. */
  var READER_BOTTOM_HEART_ICON = '<span class="hw-reader-bottom-heart-icon" aria-hidden="true">♡</span>';

  function getReaderTotalChapters(root, stream) {
    var r = Number(root.getAttribute('data-hw-total-chapters') || 0) || 0;
    if (r >= 1) return Math.max(1, r);
    var sec = stream && stream.querySelector('[data-hw-stream-chapter][data-total-chapters]');
    var fromSec = sec ? Number(sec.getAttribute('data-total-chapters') || 0) || 0 : 0;
    return Math.max(1, fromSec, getChapters(stream).length);
  }

  /**
   * Sidebar + reader progress mirrors (book vs chapter), using story total chapters
   * from data-hw-total-chapters on the reader shell — not only loaded chapter count.
   * @param {number} chapterProgressFraction 0..1
   */
  function updateReaderProgressUI(root, activeChapter, chapterProgressFraction) {
    if (!root || !activeChapter) return;
    var stream = root.querySelector('[data-hw-reader-stream]');
    if (!stream) return;
    var total = getReaderTotalChapters(root, stream);
    var ord = Math.max(1, Number(activeChapter.getAttribute('data-chapter-index') || 1) || 1);
    var safeFraction = Math.max(0, Math.min(1, Number(chapterProgressFraction) || 0));
    var bookProgress = (((ord - 1) + safeFraction) / total) * 100;
    var chapterPercent = safeFraction * 100;
    var bookText = String(Math.round(bookProgress)) + '%';
    var chapterText = String(Math.round(chapterPercent)) + '%';

    root.querySelectorAll(
      '[data-reader-book-progress-fill], .hw-reader-book-progress-fill, .hw-reader-sidebar-progress-fill, [data-hw-book-progress-fill]'
    ).forEach(function (el) {
      el.style.width = String(bookProgress) + '%';
      if (el.getAttribute('role') === 'progressbar' || el.hasAttribute('aria-valuenow')) {
        el.setAttribute('aria-valuenow', String(Math.round(bookProgress)));
      }
    });
    root.querySelectorAll(
      '[data-reader-book-progress-percent], .hw-reader-book-progress-percent, .hw-reader-sidebar-progress-percent, [data-hw-book-progress-pct]'
    ).forEach(function (el) {
      el.textContent = bookText;
    });
    root.querySelectorAll(
      '[data-reader-chapter-progress-fill], .hw-reader-chapter-progress-fill, [data-hw-chapter-progress-fill], .hw-reader-progress-fill'
    ).forEach(function (el) {
      el.style.width = String(chapterPercent) + '%';
    });
    root.querySelectorAll(
      '[data-reader-chapter-progress-percent], .hw-reader-chapter-progress-percent, [data-hw-chapter-progress-percent], .hw-reader-progress-percent'
    ).forEach(function (el) {
      el.textContent = chapterText;
    });
    root.querySelectorAll('[data-hw-chapter-progress-label]').forEach(function (el) {
      el.textContent = labelText(chapterPercent);
    });
    root.querySelectorAll('[data-hw-focus-progress-status]').forEach(function (el) {
      el.textContent = labelText(chapterPercent);
    });
    var chapterDone = Math.round(chapterPercent) >= 99;
    root.querySelectorAll('[data-hw-chapter-progress-check]').forEach(function (el) {
      el.hidden = !chapterDone;
      el.setAttribute('aria-hidden', chapterDone ? 'false' : 'true');
    });
  }

  function computeChapterVisibleRatio(section) {
    if (!section) return 0;
    var rect = section.getBoundingClientRect();
    var vh = window.innerHeight || document.documentElement.clientHeight || 1;
    if (rect.bottom <= 0 || rect.top >= vh) return 0;
    var visible = Math.min(rect.bottom, vh) - Math.max(rect.top, 0);
    var base = Math.max(1, Math.min(rect.height || vh, vh));
    return clampPct((visible / base) * 100) / 100;
  }

  function resolveDominantChapterSection(stream) {
    var sections = stream.querySelectorAll('[data-hw-stream-chapter]');
    var best = null;
    var bestScore = 0;
    sections.forEach(function (section) {
      var id = Number(section.getAttribute('data-chapter-id') || 0) || 0;
      if (!id) return;
      var ratio = Math.max(
        Number(state.visibleRatios[id] || 0),
        computeChapterVisibleRatio(section)
      );
      if (ratio > bestScore) {
        bestScore = ratio;
        best = section;
      }
    });
    return best;
  }

  function setFooterTargets(section, root) {
    var prev = root.querySelector('[data-hw-footer-prev]');
    var next = root.querySelector('[data-hw-footer-next]');
    if (!section) return;
    var prevPermalink = section.getAttribute('data-prev-permalink') || '';
    var nextPermalink = section.getAttribute('data-next-permalink') || '';
    if (prev) {
      prev.setAttribute('href', prevPermalink || '#');
      if (prevPermalink) prev.removeAttribute('aria-disabled');
      else prev.setAttribute('aria-disabled', 'true');
    }
    if (next) {
      next.setAttribute('href', nextPermalink || '#');
      if (nextPermalink) next.removeAttribute('aria-disabled');
      else next.setAttribute('aria-disabled', 'true');
    }
  }

  function flashChrome(root) {
    var el = root.querySelector('[data-reader-top-progress], .hw-reader-top-progress, .hw-chapter-progress-chrome');
    if (!el) return;
    el.classList.remove('is-hidden');
    setTimeout(function () {
      el.classList.remove('is-hidden');
    }, 1200);
  }

  function updateActiveChapter(chapterSection, root) {
    if (!chapterSection) return;
    var chapterId = Number(chapterSection.getAttribute('data-chapter-id') || 0) || 0;
    var chapterIndex = Math.max(1, Number(chapterSection.getAttribute('data-chapter-index') || 1) || 1);
    if (!chapterId) return;
    state.activeChapterId = chapterId;
    updateTocHighlight(chapterId, root);
    setFooterTargets(chapterSection, root);

    var streamEl = root.querySelector('[data-hw-reader-stream]');
    var sid = Number(root.getAttribute('data-hw-story-id') || 0) || 0;
    updateReadingProgress(chapterSection, streamEl, sid);
    updateAllReaderProgress(root, streamEl);
    syncLikeUIForChapter(root, chapterSection);

    var permalink = chapterSection.getAttribute('data-chapter-url') || chapterSection.getAttribute('data-permalink') || '';
    if (permalink && window.location.pathname + window.location.search + window.location.hash !== permalink) {
      history.replaceState({ chapterId: chapterId }, '', permalink);
    }
    root.setAttribute('data-hw-active-chapter-id', String(chapterId));
    window.HearthWriteChapterReader.activeChapterId = chapterId;
    var titleEl = chapterSection.querySelector('.hw-chapter-main__title');
    if (titleEl && titleEl.textContent) document.title = titleEl.textContent + ' | Hearthwrite';
    flashChrome(root);
  }

  function setActiveChapter(chapter, root) {
    if (!chapter) return false;
    var chapterId = String(chapter.getAttribute('data-chapter-id') || '');
    var chapterUrl = String(chapter.getAttribute('data-chapter-url') || chapter.getAttribute('data-permalink') || '');
    if (!chapterId) return false;
    var idNum = Number(chapterId) || 0;
    if (!idNum) return false;
    if (chapterUrl) {
      try {
        var nextUrl = new URL(chapterUrl, window.location.origin);
        if (window.location.href !== nextUrl.href) {
          history.replaceState({ chapterId: chapterId }, '', nextUrl.pathname + nextUrl.search + nextUrl.hash);
        }
      } catch (_err) {
        console.log('[HW Reader] replaceState skipped invalid URL', chapterUrl);
      }
    } else {
      console.log('[HW Reader] replaceState skipped missing chapterUrl', chapterId);
    }
    updateActiveChapter(chapter, root);
    return true;
  }

  function refreshEndActions(root) {
    var sections = root.querySelectorAll('[data-hw-stream-chapter]');
    sections.forEach(function (section) {
      var chapterId = Number(section.getAttribute('data-chapter-id') || 0) || 0;
      var actions = section.querySelector('[data-hw-chapter-end-actions]');
      if (!actions || !chapterId) return;
      var nextId = Number(section.getAttribute('data-next-chapter-id') || 0) || 0;
      var nextAlreadyLoaded = !!(nextId && state.loadedChapters[nextId]);
      if (state.autoAdvanceEnabled) {
        actions.hidden = true;
        return;
      }
      var st = getChapterState(chapterId);
      actions.hidden = !st.completed || nextAlreadyLoaded;
    });
  }

  function refreshAutoToggle(root) {
    var autoToggle = root.querySelector('[data-hw-auto-advance-toggle]');
    if (!autoToggle) return;
    state.autoAdvanceEnabled = readAutoAdvance();
    autoToggle.classList.toggle('hw-reader-switch--on', state.autoAdvanceEnabled);
    autoToggle.classList.toggle('hw-reader-switch--off', !state.autoAdvanceEnabled);
    autoToggle.setAttribute('aria-pressed', state.autoAdvanceEnabled ? 'true' : 'false');
    var labels = autoToggle.querySelectorAll('.hw-reader-switch__label');
    if (labels.length >= 2) {
      labels[0].classList.toggle('hw-reader-switch__label--active', !state.autoAdvanceEnabled);
      labels[1].classList.toggle('hw-reader-switch__label--active', state.autoAdvanceEnabled);
    }
    refreshEndActions(root);
  }

  function toggleDiscussion(section) {
    var toggles = section ? section.querySelectorAll('[data-discussion-toggle]') : [];
    var panel = section.querySelector('[data-discussion-panel]');
    if (!toggles.length || !panel) return;
    var toggle0 = toggles[0];
    var willOpen = toggle0.getAttribute('aria-expanded') !== 'true';
    Array.prototype.forEach.call(toggles, function (t) {
      t.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });
    section.classList.toggle('is-open', willOpen);
    panel.classList.add('is-animating');
    if (willOpen) {
      panel.hidden = false;
      panel.style.maxHeight = '0px';
      panel.style.opacity = '0';
      requestAnimationFrame(function () {
        panel.style.maxHeight = panel.scrollHeight + 'px';
        panel.style.opacity = '1';
      });
      window.setTimeout(function () {
        if (toggle0.getAttribute('aria-expanded') === 'true') {
          panel.style.maxHeight = 'none';
        }
      }, 240);
      var cfgOpen = window.HearthWriteChapterReader || {};
      hydrateDiscussionOnOpen(section, cfgOpen);
    } else {
      if (panel.style.maxHeight === 'none' || !panel.style.maxHeight) {
        panel.style.maxHeight = panel.scrollHeight + 'px';
      }
      panel.style.opacity = '1';
      requestAnimationFrame(function () {
        panel.style.maxHeight = '0px';
        panel.style.opacity = '0';
      });
      window.setTimeout(function () {
        if (toggle0.getAttribute('aria-expanded') === 'false') {
          panel.hidden = true;
        }
      }, 220);
    }
  }

  function revealDiscussion(section) {
    // Keep discussion closed by default; no forced auto-open.
    if (!section) return;
  }

  function makeSectionHtml(payload, cfg) {
    var chapterNo = String(payload.current_chapter_index || payload.chapter_number || 1);
    var readTime = String(payload.read_time || 1);
    var publishDate = String(payload.publish_date || '');
    var likeCount = String(payload.like_count || 0);
    var likedOn = !!payload.liked;
    var commentCount = String(payload.comment_count || 0);
    var discussionLabel = String(cfg.discussionLabel || 'Discussion');
    var discussionCta = String(cfg.discussionCta || 'Join the conversation');
    var nextLabel = String(cfg.nextLabel || 'Continue to Next Chapter');
    var icons = (cfg && cfg.icons) || {};
    var iconClock = String(icons.clock || '◷');
    var iconCalendar = String(icons.calendar || '◉');
    var iconHeart = String(icons.heart || '♡');
    var iconComment = String(icons.comment || '💬');
    var iconBookmark = String(icons.bookmark || '⟡');
    var bookmarkOn = !!payload.bookmark_state;
    var bookmarkClass = bookmarkOn ? ' is-active' : '';
    var placeLabel = String(cfg.bookmarkPlaceLabel || 'Place bookmark here');
    return (
      '<p class="hw-chapter-main__kicker">CHAPTER ' + chapterNo + '</p>' +
      '<h1 class="hw-chapter-main__title"></h1>' +
      '<div class="hw-chapter-main__meta">' +
      '  <span>' + metaIconHtml(iconClock) + readTime + ' min read</span>' +
      '  <span>' + metaIconHtml(iconCalendar) + publishDate + '</span>' +
      '  <span class="hw-chapter-main__meta-like-wrap">' +
      '    <button type="button" class="hw-chapter-main__meta-like hw-chapter-like-button' + (likedOn ? ' is-active' : '') + '" data-chapter-like-button data-chapter-id="' + String(payload.chapter_id || 0) + '" aria-pressed="' + (likedOn ? 'true' : 'false') + '" title="Like chapter">' +
      '      <span class="hw-chapter-main__meta-icon" aria-hidden="true">' + iconHeart + '</span></button>' +
      '    <span data-chapter-like-count>' + likeCount + '</span></span>' +
      '  <span>' + metaIconHtml(iconComment) + commentCount + '</span>' +
      '  <button type="button" class="hw-chapter-main__meta-bookmark' + bookmarkClass + '" data-chapter-scroll-bookmark data-chapter-id="' + String(payload.chapter_id || 0) + '" aria-pressed="' + (bookmarkOn ? 'true' : 'false') + '" title="' + placeLabel + '">' + metaIconHtml(iconBookmark) + '</button>' +
      '</div>' +
      '<div class="hw-chapter-main__ornament" aria-hidden="true"><span></span><span class="hw-chapter-main__ornament-icon">✦</span><span></span></div>' +
      '<article class="hw-reader-chapter-body hw-chapter-body hw-reader-content" data-hw-reader-article></article>' +
      '<section class="hw-reader-discussion" data-reader-discussion data-chapter-id="' + String(payload.chapter_id || 0) + '">' +
      '  <div class="hw-discussion-header">' +
      '    <button type="button" class="hw-discussion-toggle" data-discussion-toggle aria-expanded="false">' +
      '      <span class="hw-discussion-title-wrap">' +
      '        <span class="hw-discussion-icon" aria-hidden="true">' + iconComment + '</span>' +
      '        <strong>Discussion</strong>' +
      '        <span class="hw-discussion-count" data-discussion-count>' + commentCount + '</span>' +
      '      </span>' +
      '    </button>' +
      '    <div class="hw-discussion-reaction-strip" data-discussion-reaction-summary role="group" aria-label="Chapter reactions">' +
      '      <span class="hw-discussion-summary-pills" data-discussion-summary-pills></span>' +
      '      <button type="button" class="hw-reaction-pill hw-reaction-more" data-emoji-more aria-label="All reactions">…</button>' +
      '      <button type="button" class="hw-reaction-pill hw-reaction-add" data-open-reaction-picker title="Add reaction">' +
      '        <span aria-hidden="true">＋</span>' +
      '        <span>React</span>' +
      '      </button>' +
      '    </div>' +
      '    <button type="button" class="hw-discussion-chevron-toggle" data-discussion-toggle aria-expanded="false" aria-label="Show or hide discussion">' +
      '      <span class="hw-discussion-chevron" aria-hidden="true">⌄</span>' +
      '    </button>' +
      '  </div>' +
      '  <div class="hw-discussion-panel" data-discussion-panel hidden>' +
      '    <form class="hw-discussion-form" data-discussion-form>' +
      '      <div class="hw-discussion-composer">' +
      '        <div class="hw-discussion-form-avatar"><img src="https://www.gravatar.com/avatar/?d=mp&s=64" alt=""></div>' +
      '        <div class="hw-discussion-composer-main">' +
      '          <textarea name="comment" placeholder="Join the conversation..."></textarea>' +
      '          <div class="hw-discussion-form-actions">' +
      '            <button type="submit" class="hw-discussion-submit">Post Comment</button>' +
      '          </div>' +
      '        </div>' +
      '      </div>' +
      '    </form>' +
      '    <label class="hw-discussion-sort">' +
      '      <span class="hw-discussion-sort-label">Sort by</span>' +
      '      <span class="hw-discussion-sort-shell">' +
      '        <select data-discussion-sort>' +
      '          <option value="newest">Newest</option>' +
      '          <option value="top">Top</option>' +
      '          <option value="oldest">Oldest</option>' +
      '        </select>' +
      '        <span class="hw-discussion-sort-arrow" aria-hidden="true">⌄</span>' +
      '      </span>' +
      '    </label>' +
      '    <div class="hw-discussion-comments" data-discussion-comments>' +
      '      <div class="hw-chapter-discussion-empty">No comments yet. Be the first to start the discussion.</div>' +
      '    </div>' +
      '  </div>' +
      '</section>' +
      '<span class="hw-reader-chapter-sentinel" data-hw-chapter-sentinel aria-hidden="true"></span>'
    );
  }

  function makeChapterSection(payload, cfg) {
    var section = document.createElement('section');
    section.className = 'hw-reader-chapter';
    section.setAttribute('data-hw-stream-chapter', '');
    section.setAttribute('data-chapter-id', String(payload.chapter_id || 0));
    section.setAttribute('data-chapter-index', String(payload.current_chapter_index || 1));
    section.setAttribute('data-prev-chapter-id', String(payload.prev_chapter_id || 0));
    section.setAttribute('data-next-chapter-id', String(payload.next_chapter_id || 0));
    section.setAttribute('data-prev-permalink', String(payload.prev_permalink || ''));
    section.setAttribute('data-next-permalink', String(payload.next_permalink || ''));
    section.setAttribute('data-permalink', String(payload.permalink || ''));
    section.setAttribute('data-chapter-url', String(payload.permalink || ''));
    section.setAttribute('data-chapter-title', String(payload.title || ''));
    section.setAttribute('data-comment-count', String(payload.comment_count || 0));
    section.setAttribute('data-like-count', String(payload.like_count || 0));
    section.setAttribute('data-read-time', String(payload.read_time || 1));
    section.setAttribute('data-publish-date', String(payload.publish_date || ''));
    section.setAttribute('data-story-id', String(payload.story_id || 0));
    section.setAttribute('data-total-chapters', String(payload.total_chapters || 1));
    section.setAttribute('data-bookmark-state', payload.bookmark_state ? '1' : '0');
    section.setAttribute('data-progress-percent', String(payload.progress_percent || 0));
    section.setAttribute('data-liked', payload.liked ? '1' : '0');
    section.innerHTML = makeSectionHtml(payload, cfg);
    var titleEl = section.querySelector('.hw-chapter-main__title');
    var articleEl = section.querySelector('[data-hw-reader-article]');
    if (titleEl) titleEl.textContent = String(payload.title || '');
    if (articleEl) articleEl.innerHTML = String(payload.chapter_html || '');
    refreshLikeStateFromSection(section);
    var discInit = section.querySelector('[data-reader-discussion]');
    if (discInit) renderDiscussionSummaryPills(discInit, {});
    return section;
  }

  function renderChapterSection(section, payload, cfg, preserveArticle) {
    if (!section) return section;
    var currentArticle = section.querySelector('[data-hw-reader-article], .hw-reader-chapter-body, .hw-chapter-body');
    if (preserveArticle && !payload.chapter_html && currentArticle) {
      payload.chapter_html = currentArticle.innerHTML;
    }
    var rendered = makeChapterSection(payload, cfg);
    section.replaceWith(rendered);
    return rendered;
  }

  function fetchChapterPayload(chapterId, restBase, storyId) {
    if (!chapterId || chapterId <= 0) return Promise.resolve(null);
    if (state.prefetchedPayloads[chapterId]) return Promise.resolve(state.prefetchedPayloads[chapterId]);
    return fetch(restBase + String(chapterId), { credentials: 'same-origin' })
      .then(function (res) { return res.ok ? res.json() : null; })
      .then(function (payload) {
        if (!payload || Number(payload.story_id || 0) !== storyId) return null;
        state.prefetchedPayloads[chapterId] = payload;
        return payload;
      })
      .catch(function () { return null; });
  }

  function appendChapter(payload, stream, cfg, observer) {
    if (!payload) return null;
    var chapterId = Number(payload.chapter_id || 0) || 0;
    if (!chapterId || state.loadedChapters[chapterId]) return null;
    var sections = stream.querySelectorAll('[data-hw-stream-chapter]');
    var afterSection = sections.length ? sections[sections.length - 1] : null;
    if (!afterSection) return null;
    var section = makeChapterSection(payload, cfg);
    afterSection.insertAdjacentElement('afterend', section);
    observer.observe(section);
    state.loadedChapters[chapterId] = section;
    debugLog('HW stream appended chapter', payload);
    var rootReader = stream.closest('.hw-chapter-reader[data-hw-chapter-layout-v1]');
    if (rootReader && typeof rootReader._hwRequestProgressTick === 'function') {
      rootReader._hwRequestProgressTick();
    }
    if (rootReader && Number(section.getAttribute('data-chapter-id') || 0) === state.activeChapterId) {
      syncLikeUIForChapter(rootReader, section);
    }
    if (window.HearthWriteChapterDiscussionReader && typeof window.HearthWriteChapterDiscussionReader.mountDiscussionInDrawer === 'function') {
      window.HearthWriteChapterDiscussionReader.mountDiscussionInDrawer(section, cfg);
    }
    return section;
  }

  function maybePreloadNextChapter(activeSection, chapterProgressPct, stream, restBase, storyId, cfg, observer) {
    if (!activeSection || chapterProgressPct < PRELOAD_NEXT_AT) return;
    var nextId = Number(activeSection.getAttribute('data-next-chapter-id') || 0) || 0;
    if (!nextId || state.loadedChapters[nextId]) return;
    var key = String(nextId);
    if (preloadRequested.has(key)) return;
    preloadRequested.add(key);
    fetchChapterPayload(nextId, restBase, storyId).then(function (payload) {
      if (payload && !state.loadedChapters[nextId]) {
        appendChapter(payload, stream, cfg, observer);
      }
    });
  }

  function updateProgress(root, stream, restBase, storyId, cfg, observer) {
    var activeSection = state.loadedChapters[state.activeChapterId] || resolveDominantChapterSection(stream);
    if (!activeSection) return;
    var chapterId = state.activeChapterId;
    var chapterIndex = Math.max(1, Number(activeSection.getAttribute('data-chapter-index') || 1) || 1);
    var chapterState = getChapterState(chapterId);
    var pct = sectionProgressPct(activeSection);

    if (meaningfulScrollChapter(activeSection)) {
      if (chapterState.dwellTimer) {
        clearTimeout(chapterState.dwellTimer);
        chapterState.dwellTimer = null;
      }
      state.currentChapterProgress = pct;
    } else {
      if (!chapterState.completed && !chapterState.dwellTimer) {
        state.currentChapterProgress = 0;
        chapterState.dwellTimer = setTimeout(function () {
          chapterState.dwellTimer = null;
          chapterState.completed = true;
          state.currentChapterProgress = 100;
          revealDiscussion(activeSection);
          refreshEndActions(root);
          if (state.autoAdvanceEnabled) {
            var nextIdForDwell = Number(activeSection.getAttribute('data-next-chapter-id') || 0) || 0;
            if (nextIdForDwell && !state.loadedChapters[nextIdForDwell]) {
              fetchChapterPayload(nextIdForDwell, restBase, storyId).then(function (payload) {
                appendChapter(payload, stream, cfg, observer);
              });
            }
          }
          if (state.pendingRaf) return;
          state.pendingRaf = requestAnimationFrame(function () {
            state.pendingRaf = 0;
            updateActiveChapter(activeSection, root);
          });
        }, 8000 + Math.floor(Math.random() * 7000));
      }
    }

    if (state.currentChapterProgress >= PREFETCH_THRESHOLD) {
      var nextIdPrefetch = Number(activeSection.getAttribute('data-next-chapter-id') || 0) || 0;
      if (nextIdPrefetch && !state.prefetchedPayloads[nextIdPrefetch]) {
        fetchChapterPayload(nextIdPrefetch, restBase, storyId);
      }
    }

    maybePreloadNextChapter(activeSection, state.currentChapterProgress, stream, restBase, storyId, cfg, observer);

    if (state.currentChapterProgress >= COMPLETE_THRESHOLD && !chapterState.completed) {
      chapterState.completed = true;
      revealDiscussion(activeSection);
      refreshEndActions(root);
    }

    var chapters = getChapters(stream);
    var sid = Number(root.getAttribute('data-hw-story-id') || 0) || 0;
    if (clampPct(state.currentChapterProgress) / 100 >= 0.1) {
      updateReadingProgress(activeSection, stream, sid);
    }
    updateAllReaderProgress(root, stream);
  }

  function applyReaderVars(root, vals) {
    root.style.setProperty('--hw-reader-font-scale', String(vals.fontScale));
    root.style.setProperty('--hw-reader-line-height', String(vals.lineHeight));
    root.style.setProperty('--hw-reader-width', String(vals.width) + 'px');
  }

  function readToolSettings() {
    var fontScale = Number(window.localStorage.getItem(STORAGE_KEYS.fontScale) || TOOL_DEFAULTS.fontScale);
    var lineHeight = Number(window.localStorage.getItem(STORAGE_KEYS.lineHeight) || TOOL_DEFAULTS.lineHeight);
    var preset = readWidthPreset();
    var inFocus = document.body.classList.contains('hw-distraction-free');
    var width = widthPxForPreset(preset, inFocus);
    var storedWidth = Number(window.localStorage.getItem(STORAGE_KEYS.width) || 0);
    if (!window.localStorage.getItem(STORAGE_KEYS.widthPreset) && storedWidth) {
      width = snapReaderWidth(storedWidth);
    }
    return {
      fontScale: Math.min(1.25, Math.max(0.85, isFinite(fontScale) ? fontScale : TOOL_DEFAULTS.fontScale)),
      lineHeight: snapReaderLineHeight(lineHeight),
      width: width
    };
  }

  function saveToolSettings(vals) {
    window.localStorage.setItem(STORAGE_KEYS.fontScale, String(vals.fontScale));
    window.localStorage.setItem(STORAGE_KEYS.lineHeight, String(vals.lineHeight));
    window.localStorage.setItem(STORAGE_KEYS.width, String(vals.width));
  }

  function syncToolButtonState(root, vals) {
    root.querySelectorAll('[data-reader-font],[data-reader-line-height],[data-reader-width]').forEach(function (btn) {
      var active = false;
      var fontMode = btn.getAttribute('data-reader-font');
      var lineMode = btn.getAttribute('data-reader-line-height');
      var widthMode = btn.getAttribute('data-reader-width');
      if (fontMode === 'default' && vals.fontScale === 1) active = true;
      if (lineMode === 'default' && vals.lineHeight === READER_LH_DEFAULT) active = true;
      if (lineMode === 'decrease' && vals.lineHeight < READER_LH_DEFAULT) active = true;
      if (lineMode === 'increase' && vals.lineHeight > READER_LH_DEFAULT) active = true;
      if (widthMode === 'default' && vals.width === READER_WIDTH_DEFAULT) active = true;
      if (widthMode === 'decrease' && vals.width < READER_WIDTH_DEFAULT) active = true;
      if (widthMode === 'increase' && vals.width > READER_WIDTH_DEFAULT) active = true;
      btn.classList.toggle('is-active', active);
      btn.classList.toggle('is-selected', active);
      btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
  }

  function scrollBookmarkKey(storyId) {
    return 'hw:scrollBookmark:' + String(storyId || 'default');
  }

  function readingProgressKey(storyId) {
    return 'hw:readingProgress:' + String(storyId || 'default');
  }

  function getScrollBookmark(storyId) {
    try {
      return JSON.parse(window.localStorage.getItem(scrollBookmarkKey(storyId)) || 'null');
    } catch (_e) {
      return null;
    }
  }

  function getReadingProgress(storyId) {
    try {
      return JSON.parse(window.localStorage.getItem(readingProgressKey(storyId)) || 'null');
    } catch (_e) {
      return null;
    }
  }

  function chapterOrdinalForStore(chapter, stream) {
    var idx = Number(chapter.getAttribute('data-chapter-index'));
    if (isFinite(idx) && idx > 0) return idx;
    var ch = getChapters(stream);
    var i = ch.indexOf(chapter);
    return i >= 0 ? i + 1 : 0;
  }

  function updateReadingProgress(chapter, stream, storyId) {
    if (!chapter) return;
    var id = String(chapter.getAttribute('data-chapter-id') || '');
    var index = chapterOrdinalForStore(chapter, stream);
    if (!id || !index) return;
    var current = getReadingProgress(storyId);
    if (current && Number(current.index) > index) return;
    window.localStorage.setItem(readingProgressKey(storyId), JSON.stringify({ id: id, index: index }));
    var root = document.querySelector('.hw-chapter-reader[data-hw-chapter-layout-v1]');
    if (root) updateTocCompletedStates(root, storyId, id);
  }

  function metaIconHtml(iconHtml) {
    var html = String(iconHtml || '');
    if (html.indexOf('hw-chapter-main__meta-icon') !== -1) return html;
    return '<span class="hw-chapter-main__meta-icon" aria-hidden="true">' + html + '</span>';
  }

  function updateScrollBookmarkUI(storyId) {
    var stored = getScrollBookmark(storyId);
    var id = stored && stored.chapterId ? String(stored.chapterId) : '';
    document.querySelectorAll('[data-chapter-scroll-bookmark]').forEach(function (btn) {
      var active = id && String(btn.getAttribute('data-chapter-id') || '') === id;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
  }

  function showBookmarkToast(root, message) {
    var toast = root.querySelector('[data-hw-bookmark-toast]');
    if (!toast) {
      toast = document.createElement('div');
      toast.className = 'hw-chapter-bookmark-toast';
      toast.setAttribute('data-hw-bookmark-toast', '');
      toast.setAttribute('role', 'status');
      root.appendChild(toast);
    }
    toast.textContent = message;
    toast.classList.add('is-visible');
    window.clearTimeout(toast._hwHideTimer);
    toast._hwHideTimer = window.setTimeout(function () {
      toast.classList.remove('is-visible');
    }, 2400);
  }

  function getActiveChapterForBookmark(stream) {
    var chapters = getChapters(stream);
    return getChapterAtViewportCenter(chapters) || getActiveChapterByViewport(chapters) || chapters[0] || null;
  }

  function placeScrollBookmark(root, stream, storyId, cfg) {
    var chapter = getActiveChapterForBookmark(stream);
    if (!chapter) return;
    var chapterId = String(chapter.getAttribute('data-chapter-id') || '');
    if (!chapterId) return;
    var payload = {
      chapterId: chapterId,
      scrollY: window.scrollY || document.documentElement.scrollTop || 0,
      index: chapterOrdinalForStore(chapter, stream),
      savedAt: Date.now()
    };
    window.localStorage.setItem(scrollBookmarkKey(storyId), JSON.stringify(payload));
    try {
      window.sessionStorage.removeItem('hw:bookmarkResumeDismiss:' + scrollBookmarkKey(storyId));
    } catch (_e) {}
    updateScrollBookmarkUI(storyId);
    showBookmarkToast(root, String(cfg.bookmarkSavedLabel || 'Bookmark saved'));
  }

  function resumeScrollBookmark(root, stream, storyId) {
    var stored = getScrollBookmark(storyId);
    if (!stored || !stored.chapterId) return;
    var section = stream.querySelector('[data-chapter-id="' + escapeChapterIdForSelector(stored.chapterId) + '"]');
    if (section) {
      section.scrollIntoView({ behavior: 'auto', block: 'start' });
    }
    window.requestAnimationFrame(function () {
      window.scrollTo({ top: Number(stored.scrollY) || 0, behavior: 'smooth' });
    });
    var resume = root.querySelector('[data-hw-bookmark-resume]');
    if (resume) resume.hidden = true;
  }

  function initScrollBookmarkResume(root, stream, storyId, cfg) {
    updateScrollBookmarkUI(storyId);
    var stored = getScrollBookmark(storyId);
    if (!stored || !stored.chapterId) return;
    var dismissKey = 'hw:bookmarkResumeDismiss:' + scrollBookmarkKey(storyId);
    try {
      if (window.sessionStorage.getItem(dismissKey) === String(stored.savedAt || '')) return;
    } catch (_e) {}
    var resume = root.querySelector('[data-hw-bookmark-resume]');
    if (!resume) return;
    var text = resume.querySelector('[data-hw-bookmark-resume-text]');
    if (text) text.textContent = String(cfg.bookmarkResumePrompt || 'Resume from bookmarked location?');
    resume.hidden = false;
    resume._hwStored = stored;
    resume._hwDismissKey = dismissKey;
  }

  function escapeChapterIdForSelector(id) {
    if (typeof CSS !== 'undefined' && typeof CSS.escape === 'function') {
      return CSS.escape(id);
    }
    return String(id).replace(/\\/g, '\\\\').replace(/"/g, '\\"');
  }

  /** Map from server-rendered section data-liked / data-like-count (source of truth on load). */
  function refreshLikeStateFromSection(section) {
    var id = String(section.getAttribute('data-chapter-id') || '');
    if (!id) return;
    chapterLikeState.set(id, {
      liked: section.getAttribute('data-liked') === '1',
      count: Number(section.getAttribute('data-like-count') || 0) || 0
    });
  }

  function populateChapterLikeMapFromDom(stream) {
    getChapters(stream).forEach(function (section) {
      refreshLikeStateFromSection(section);
    });
  }

  function syncLikeUIForChapter(root, chapter) {
    if (!chapter || !root) return;
    var id = String(chapter.getAttribute('data-chapter-id') || '');
    if (!id) return;
    var st = chapterLikeState.get(id);
    if (!st) {
      refreshLikeStateFromSection(chapter);
      st = chapterLikeState.get(id);
    }
    if (!st) return;

    var bottomBtn = root.querySelector('[data-reader-bottom-like], .hw-reader-bottom-heart');
    var bottomCount = root.querySelector('[data-reader-bottom-like-count], .hw-reader-bottom-heart-count');

    if (bottomBtn) {
      bottomBtn.classList.toggle('is-active', !!st.liked);
      bottomBtn.setAttribute('aria-pressed', st.liked ? 'true' : 'false');
      bottomBtn.dataset.activeChapterId = id;
    }
    if (bottomCount) {
      bottomCount.textContent = String(st.count || 0);
    }

    var esc = escapeChapterIdForSelector(id);
    root.querySelectorAll(
      '.hw-reader-chapter[data-chapter-id="' + esc + '"] [data-chapter-like-count], .hw-reader-chapter[data-chapter-id="' + esc + '"] .hw-chapter-like-count'
    ).forEach(function (el) {
      el.textContent = String(st.count || 0);
    });

    root.querySelectorAll(
      '.hw-reader-chapter[data-chapter-id="' + esc + '"] [data-chapter-like-button], .hw-reader-chapter[data-chapter-id="' + esc + '"] .hw-chapter-like-button'
    ).forEach(function (btn) {
      btn.classList.toggle('is-active', !!st.liked);
      btn.setAttribute('aria-pressed', st.liked ? 'true' : 'false');
    });
  }

  function bottomHeartIconHtml(cfg) {
    var icons = (cfg && cfg.icons) || {};
    var h = String(icons.heart || '');
    if (h && h.indexOf('<') !== -1) return h;
    return READER_BOTTOM_HEART_ICON;
  }

  function hydrateBottomLikeBar(root, cfg) {
    var nav = root.querySelector('.hw-chapter-bottom');
    if (!nav) return;
    var existing = nav.querySelector('[data-reader-bottom-like]');
    if (existing) {
      existing.classList.add('hw-reader-bottom-action', 'hw-reader-bottom-like-action');
      existing.classList.remove('hw-reader-bottom-heart');
      existing.setAttribute('title', 'Like this chapter');
      var innerCnt = existing.querySelector('[data-reader-bottom-like-count], .hw-reader-bottom-heart-count');
      if (!innerCnt) {
        innerCnt = document.createElement('span');
        innerCnt.className = 'hw-reader-bottom-heart-count';
        innerCnt.setAttribute('data-reader-bottom-like-count', '');
        innerCnt.textContent = '0';
      } else {
        innerCnt.classList.add('hw-reader-bottom-heart-count');
        innerCnt.setAttribute('data-reader-bottom-like-count', '');
      }
      existing.innerHTML = bottomHeartIconHtml(cfg);
      existing.appendChild(innerCnt);
      return;
    }
    var statics = nav.querySelectorAll('.hw-chapter-bottom__static');
    statics.forEach(function (span) {
      var t = (span.textContent || '').trim();
      if (!/^Like/i.test(t)) return;
      var m = t.match(/([\d,]+)\s*$/);
      var n = m ? parseInt(String(m[1]).replace(/,/g, ''), 10) : 0;
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'hw-reader-bottom-action hw-reader-bottom-like-action';
      btn.setAttribute('data-reader-bottom-like', '');
      btn.setAttribute('aria-pressed', 'false');
      btn.setAttribute('title', 'Like this chapter');
      btn.innerHTML = bottomHeartIconHtml(cfg);
      var cnt = document.createElement('span');
      cnt.className = 'hw-reader-bottom-heart-count';
      cnt.setAttribute('data-reader-bottom-like-count', '');
      cnt.textContent = String(isNaN(n) ? 0 : n);
      btn.appendChild(cnt);
      span.parentNode.replaceChild(btn, span);
    });
  }

  function postToggleChapterLike(cfg, chapterId) {
    var core = window.HearthwriteCore || {};
    var ajaxUrl = String(cfg.ajaxUrl || core.ajaxUrl || (typeof window.ajaxurl === 'string' ? window.ajaxurl : '') || '');
    var nonce = String(cfg.likeNonce || cfg.nonce || core.nonce || '');
    if (!ajaxUrl || !nonce) return Promise.resolve({ success: false, error: 'missing_ajax_or_nonce' });
    var body = new URLSearchParams();
    body.set('action', 'hw_toggle_chapter_like');
    body.set('nonce', nonce);
    body.set('chapter_id', String(chapterId));
    return fetch(ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body
    })
      .then(function (r) {
        return r.text().then(function (t) {
          try {
            return JSON.parse(t);
          } catch (_e) {
            return { success: false, parseError: true, _raw: t, httpStatus: r.status };
          }
        });
      })
      .catch(function (err) {
        return { success: false, network: String(err && err.message ? err.message : err) };
      });
  }

  function applyToggleLikeResponse(section, res) {
    if (!res || !section) return;
    if (res.success === false) return;
    var id = String(section.getAttribute('data-chapter-id') || '');
    var d = res.data != null ? res.data : res;
    var liked = !!(d.active === true || d.active === 1 || d.liked === true || d.liked === 1);
    var countRaw = d.like_count != null ? d.like_count : d.count;
    var count = countRaw != null ? Number(countRaw) : NaN;
    var cur = chapterLikeState.get(id) || { liked: false, count: 0 };
    if (!isNaN(count)) {
      chapterLikeState.set(id, { liked: liked, count: count });
      section.setAttribute('data-like-count', String(count));
    } else {
      chapterLikeState.set(id, { liked: liked, count: cur.count });
    }
    section.setAttribute('data-liked', liked ? '1' : '0');
  }

  function toggleChapterLikeForReader(root, stream, cfg, chapterId) {
    var cid = String(chapterId || '');
    if (!cid) return;
    var section = state.loadedChapters[cid] || stream.querySelector('[data-hw-stream-chapter][data-chapter-id="' + cid + '"]');
    if (!section) return;
    refreshLikeStateFromSection(section);
    var cur = chapterLikeState.get(cid) || {
      liked: section.getAttribute('data-liked') === '1',
      count: Number(section.getAttribute('data-like-count') || 0) || 0
    };
    var prev = { liked: cur.liked, count: cur.count };
    var nextLiked = !cur.liked;
    var nextCount = Math.max(0, cur.count + (nextLiked ? 1 : -1));
    chapterLikeState.set(cid, { liked: nextLiked, count: nextCount });
    section.setAttribute('data-liked', nextLiked ? '1' : '0');
    section.setAttribute('data-like-count', String(nextCount));
    syncLikeUIForChapter(root, section);
    postToggleChapterLike(cfg, cid).then(function (res) {
      if (res && res.success) {
        applyToggleLikeResponse(section, res);
        syncLikeUIForChapter(root, section);
      } else {
        chapterLikeState.set(cid, { liked: prev.liked, count: prev.count });
        section.setAttribute('data-liked', prev.liked ? '1' : '0');
        section.setAttribute('data-like-count', String(prev.count));
        syncLikeUIForChapter(root, section);
        var coreCfg = window.HearthwriteCore || {};
        var resolvedAjax = String(cfg.ajaxUrl || coreCfg.ajaxUrl || (typeof window.ajaxurl === 'string' ? window.ajaxurl : '') || '');
        var resolvedNonce = String(cfg.likeNonce || cfg.nonce || coreCfg.nonce || '');
        if (!resolvedAjax || !resolvedNonce) {
          console.warn('[HW Reader] Chapter like requires ajaxUrl + likeNonce; reverted to server snapshot.');
        } else if (HW_LIKE_DEBUG || window.HW_LIKE_DEBUG) {
          console.warn('[HW Like] request failed or non-JSON response', res);
        }
      }
    });
  }

  function toggleChapterLike(chapter, root, stream, cfg) {
    if (!chapter) return;
    var chapterId = String(chapter.getAttribute('data-chapter-id') || '');
    if (!chapterId) return;
    toggleChapterLikeForReader(root, stream, cfg, chapterId);
  }

  function discussionAjaxConfig(cfg) {
    var core = window.HearthwriteCore || {};
    return {
      ajaxUrl: String(cfg.ajaxUrl || core.ajaxUrl || (typeof window.ajaxurl === 'string' ? window.ajaxurl : '') || ''),
      nonce: String(cfg.discussionNonce || cfg.likeNonce || cfg.nonce || core.nonce || '')
    };
  }

  function postDiscussionAction(cfg, action, fields) {
    var ajaxCfg = discussionAjaxConfig(cfg);
    if (!ajaxCfg.ajaxUrl || !ajaxCfg.nonce) {
      return Promise.resolve({ success: false, missing: 'ajax_or_nonce' });
    }
    var body = new URLSearchParams();
    body.set('action', action);
    body.set('nonce', ajaxCfg.nonce);
    Object.keys(fields || {}).forEach(function (k) {
      if (fields[k] != null && fields[k] !== '') body.set(k, String(fields[k]));
    });
    return fetch(ajaxCfg.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body
    }).then(function (r) {
      return r.text().then(function (t) {
        try {
          return JSON.parse(t);
        } catch (_e) {
          return { success: false, parseError: true, raw: t };
        }
      });
    }).catch(function (err) {
      return { success: false, network: String(err && err.message ? err.message : err) };
    });
  }

  function discussionStoryIdForSection(section) {
    var wrap = section && section.closest ? section.closest('.hw-reader-chapter[data-story-id]') : null;
    if (wrap) return String(wrap.getAttribute('data-story-id') || '0');
    var root = document.querySelector('.hw-chapter-reader[data-hw-story-id]');
    return root ? String(root.getAttribute('data-hw-story-id') || '0') : '0';
  }

  /** Preset order to fill summary pill slots when fewer than four emojis have counts. */
  var DISCUSSION_REACTION_PRESET = ['🔥', '❤️', '💡', '👏', '😂', '👀', '😮', '😭'];

  function computeTopFourChapterReactionEmojis(map) {
    var rows = Object.keys(map || {}).map(function (em) {
      return { emoji: em, count: Number(map[em]) || 0 };
    });
    rows.sort(function (a, b) {
      if (b.count !== a.count) return b.count - a.count;
      return a.emoji > b.emoji ? 1 : -1;
    });
    var chosen = [];
    var used = {};
    rows.forEach(function (r) {
      if (chosen.length >= 4) return;
      if (r.count <= 0) return;
      if (used[r.emoji]) return;
      used[r.emoji] = true;
      chosen.push(r.emoji);
    });
    var pi = 0;
    while (chosen.length < 4 && pi < DISCUSSION_REACTION_PRESET.length) {
      var em = DISCUSSION_REACTION_PRESET[pi++];
      if (!used[em]) {
        used[em] = true;
        chosen.push(em);
      }
    }
    return chosen;
  }

  function renderDiscussionSummaryPills(section, map) {
    var wrap = section.querySelector('[data-discussion-summary-pills]');
    if (!wrap) return;
    var mine = String(section.getAttribute('data-my-chapter-emoji') || '');
    var four = computeTopFourChapterReactionEmojis(map || {});
    wrap.textContent = '';
    four.forEach(function (em) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'hw-reaction-pill' + (mine && mine === em ? ' is-active' : '');
      btn.setAttribute('data-emoji-choice', '');
      btn.setAttribute('data-emoji', em);
      btn.appendChild(document.createTextNode(em + ' '));
      var span = document.createElement('span');
      span.setAttribute('data-emoji-count', '');
      span.textContent = String(Number(map && map[em] != null ? map[em] : 0) || 0);
      btn.appendChild(span);
      wrap.appendChild(btn);
    });
  }

  function applyEmojiPayloadToSection(section, payload) {
    if (!section || !payload) return;
    var map = {};
    (payload.counts || []).forEach(function (row) {
      if (row && row.emoji) map[row.emoji] = Number(row.count) || 0;
    });
    section._hwEmojiCounts = map;
    var mine = String(payload.mine || '');
    section.setAttribute('data-my-chapter-emoji', mine);
    renderDiscussionSummaryPills(section, map);
    var four = computeTopFourChapterReactionEmojis(map);
    var picker = section.querySelector('[data-open-reaction-picker]');
    if (picker) {
      var onPill = four.indexOf(mine) !== -1;
      picker.classList.toggle('is-active', !!(mine && !onPill));
    }
  }

  function updateDiscussionCommentCount(section) {
    if (!section) return;
    var list = section.querySelector('[data-discussion-comments]');
    var n = list ? list.querySelectorAll('.hw-discussion-comment').length : 0;
    var el = section.querySelector('[data-discussion-count]');
    if (el) el.textContent = String(n);
  }

  function discussionCommentSortCmp(a, b, sortMode) {
    var aScore = Number(a.score || 0) || 0;
    var bScore = Number(b.score || 0) || 0;
    var aTs = Date.parse(String(a.created_at || '')) || 0;
    var bTs = Date.parse(String(b.created_at || '')) || 0;
    if (sortMode === 'top') return bScore - aScore || bTs - aTs;
    if (sortMode === 'oldest') return aTs - bTs;
    return bTs - aTs;
  }

  function authorNameFromComment(c) {
    var a = c && c.author ? c.author : {};
    return String(a.name || 'Reader');
  }

  function createDiscussionCommentEl(data, contentFallback, opts) {
    opts = opts || {};
    var item = document.createElement('article');
    item.className = 'hw-discussion-comment';
    if (opts.isParent) item.classList.add('is-parent');
    if (opts.isReply) item.classList.add('is-reply');
    var dataObj = data || {};
    var nowIso = dataObj.created_at ? String(dataObj.created_at) : new Date().toISOString();
    var author = dataObj.author || {};
    var authorName = String(author.name || 'Reader');
    var fanLabel = String(author.fan_label || 'New Reader');
    var timeAgo = String(author.time_ago || 'Just now');
    var avatar = String(author.avatar || 'https://www.gravatar.com/avatar/?d=mp&s=64');
    var commentId = dataObj.id != null && dataObj.id !== '' ? String(dataObj.id) : 'local_' + String(Date.now());
    var score = Number(dataObj.score || 0) || 0;
    var myVote = Number(dataObj.my_vote || 0) || 0;
    var pid = dataObj.parent_id != null && dataObj.parent_id !== '' ? String(dataObj.parent_id) : '';
    if (pid && pid !== '0') item.setAttribute('data-parent-id', pid);
    if (opts.isReply && opts.replyingTo) {
      item.setAttribute('data-parent-author', String(opts.replyingTo));
    }
    var replyOuter = '';
    if (opts.isReply && opts.replyingTo) {
      replyOuter =
        '<div class="hw-discussion-reply-context">Replying to @' +
        String(opts.replyingTo).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;') +
        '</div>';
    }
    item.innerHTML =
      replyOuter +
      '<div class="hw-discussion-comment-main">' +
      '<header class="hw-discussion-comment-meta">' +
      '<img class="hw-discussion-avatar" src="' + avatar + '" alt="">' +
      '<div class="hw-discussion-author-block"><div class="hw-discussion-author-line">' +
      '<strong class="hw-discussion-author">' + authorName + '</strong>' +
      '<span class="hw-discussion-fan-score" data-fan-score>' + fanLabel + '</span>' +
      '<time datetime="' + nowIso + '">' + timeAgo + '</time>' +
      '</div></div>' +
      '</header>' +
      '<div class="hw-discussion-comment-body"></div>' +
      '<footer class="hw-discussion-comment-actions">' +
      '<button type="button" class="hw-discussion-reply" data-comment-reply>Reply</button>' +
      '<div class="hw-discussion-comment-votes hw-review-votes" data-comment-vote-box>' +
      '<button type="button" class="hw-review-vote hw-discussion-vote" data-comment-vote="1" aria-pressed="false">' + VOTE_SVG_UP + '</button>' +
      '<span class="hw-discussion-comment-score" data-comment-score>' + String(score) + '</span>' +
      '<button type="button" class="hw-review-vote hw-discussion-vote" data-comment-vote="-1" aria-pressed="false">' + VOTE_SVG_DOWN + '</button>' +
      '</div>' +
      '</footer>' +
      '<div class="hw-discussion-reply-slot" data-reply-slot hidden></div>' +
      '</div>' +
      '<div class="hw-discussion-replies" data-replies></div>';
    var bodyEl = item.querySelector('.hw-discussion-comment-body');
    if (bodyEl) bodyEl.textContent = String(dataObj.content != null ? dataObj.content : contentFallback || '');
    item.setAttribute('data-comment-id', commentId);
    item.setAttribute('data-my-vote', String(myVote));
    setDiscussionCommentVoteUI(item, myVote, score);
    return item;
  }

  function computeVoteTransition(prevVote, clickedVote, prevScore) {
    var v = clickedVote;
    var pv = Number(prevVote) || 0;
    var ps = Number(prevScore) || 0;
    var newVote;
    var newScore;
    if (pv === v) {
      newVote = 0;
      newScore = ps + (v === 1 ? -1 : 1);
    } else if (pv === 0) {
      newVote = v;
      newScore = ps + (v === 1 ? 1 : -1);
    } else {
      newVote = v;
      newScore = ps + (v === 1 ? 2 : -2);
    }
    return { myVote: newVote, score: newScore };
  }

  function applyLocalDiscussionVoteToggle(commentEl, nextVote) {
    var prevVote = Number(commentEl.getAttribute('data-my-vote') || 0) || 0;
    var prevScore = Number((commentEl.querySelector('[data-comment-score]') || {}).textContent || 0) || 0;
    var opt = computeVoteTransition(prevVote, nextVote, prevScore);
    setDiscussionCommentVoteUI(commentEl, opt.myVote, opt.score);
  }

  function closeAllReplySlotsExcept(exceptCommentEl) {
    document.querySelectorAll('.hw-discussion-comment [data-reply-slot]').forEach(function (slot) {
      var parent = slot.closest('.hw-discussion-comment');
      if (parent && parent !== exceptCommentEl) {
        slot.innerHTML = '';
        slot.hidden = true;
        slot.removeAttribute('data-reply-open');
      }
    });
  }

  function toggleReplyComposer(commentEl) {
    if (!commentEl) return;
    var slot = commentEl.querySelector('[data-reply-slot]');
    if (!slot) return;
    var existing = slot.querySelector('[data-reply-form]');
    if (existing) {
      slot.innerHTML = '';
      slot.hidden = true;
      slot.removeAttribute('data-reply-open');
      return;
    }
    closeAllReplySlotsExcept(commentEl);
    var authorEl = commentEl.querySelector('.hw-discussion-author');
    var authorName = authorEl ? authorEl.textContent.trim() : 'Reader';
    var parentId = String(commentEl.getAttribute('data-comment-id') || '');
    var form = document.createElement('form');
    form.className = 'hw-discussion-reply-form';
    form.setAttribute('data-reply-form', '');
    form.setAttribute('data-parent-id', parentId);
    var ta = document.createElement('textarea');
    ta.name = 'reply';
    ta.rows = 2;
    ta.placeholder = 'Reply to ' + authorName + '…';
    var actions = document.createElement('div');
    actions.className = 'hw-discussion-reply-actions';
    var cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.setAttribute('data-reply-cancel', '');
    cancel.textContent = 'Cancel';
    var submit = document.createElement('button');
    submit.type = 'submit';
    submit.textContent = 'Reply';
    actions.appendChild(cancel);
    actions.appendChild(submit);
    form.appendChild(ta);
    form.appendChild(actions);
    slot.appendChild(form);
    slot.hidden = false;
    slot.setAttribute('data-reply-open', '1');
    ta.focus();
  }

  function openAllEmojiModal(section) {
    if (section) openDiscussionEmojiModal(section, 'summary');
  }

  function openEmojiPickerModal(section) {
    if (section) openDiscussionEmojiModal(section, 'react');
  }

  function emojiCountsArrayFromMap(map) {
    return Object.keys(map || {}).map(function (k) {
      return { emoji: k, count: Number(map[k]) || 0 };
    });
  }

  function snapshotEmojiPayload(section) {
    return {
      counts: emojiCountsArrayFromMap(section._hwEmojiCounts || {}),
      mine: String(section.getAttribute('data-my-chapter-emoji') || '')
    };
  }

  function applyOptimisticEmojiToggle(section, emoji) {
    var em = String(emoji || '');
    var prevMine = String(section.getAttribute('data-my-chapter-emoji') || '');
    var map = Object.assign({}, section._hwEmojiCounts || {});
    if (prevMine === em) {
      map[em] = Math.max(0, (Number(map[em]) || 0) - 1);
      if (map[em] <= 0) delete map[em];
      applyEmojiPayloadToSection(section, { counts: emojiCountsArrayFromMap(map), mine: '' });
      return;
    }
    if (prevMine) {
      map[prevMine] = Math.max(0, (Number(map[prevMine]) || 0) - 1);
      if (map[prevMine] <= 0) delete map[prevMine];
    }
    map[em] = (Number(map[em]) || 0) + 1;
    applyEmojiPayloadToSection(section, { counts: emojiCountsArrayFromMap(map), mine: em });
  }

  function setChapterEmojiReaction(chapterId, emoji, sectionOptional) {
    var sid = String(chapterId || '');
    var em = String(emoji || '');
    var section =
      sectionOptional ||
      (sid ? document.querySelector('[data-reader-discussion][data-chapter-id="' + sid + '"]') : null);
    if (!sid || !em || !section) {
      console.warn('[HW Reaction] missing emoji or chapterId', { chapterId: sid, emoji: em, section: !!section });
      return Promise.resolve({ success: false });
    }
    var cfgEm = window.HearthWriteChapterReader || {};
    var ajaxCfg = discussionAjaxConfig(cfgEm);
    var storyId = discussionStoryIdForSection(section);
    console.log('[HW Reaction] request', {
      ajaxUrl: ajaxCfg.ajaxUrl,
      nonce: ajaxCfg.nonce ? '(set)' : '(missing)',
      action: 'hw_set_chapter_emoji_reaction',
      chapterId: sid,
      storyId: storyId,
      emoji: em
    });
    var prevPayload = snapshotEmojiPayload(section);
    applyOptimisticEmojiToggle(section, em);
    return postDiscussionSetEmojiReaction(cfgEm, sid, storyId, em).then(function (res) {
      console.log('[HW Reaction] response', res);
      if (res && res.success && res.data) {
        applyEmojiPayloadToSection(section, res.data);
      } else {
        applyEmojiPayloadToSection(section, prevPayload);
        console.warn('[HW Reaction] failed; reverted UI', res);
      }
      return res;
    }).catch(function (err) {
      applyEmojiPayloadToSection(section, prevPayload);
      console.warn('[HW Reaction] network error; reverted UI', err);
      return { success: false, network: true };
    });
  }

  function appendCommentNodeToDiscussion(section, newEl, data) {
    var list = section.querySelector('[data-discussion-comments]');
    if (!list || !newEl) return;
    var empty = list.querySelector('.hw-chapter-discussion-empty');
    if (empty) empty.remove();
    var pid = Number(data.parent_id || 0) || 0;
    if (!pid) {
      var thread = document.createElement('div');
      thread.className = 'hw-discussion-thread';
      thread.setAttribute('data-thread-root-id', String(data.id || newEl.getAttribute('data-comment-id') || ''));
      thread.appendChild(newEl);
      list.insertBefore(thread, list.firstChild);
      return;
    }
    var parentArticle = list.querySelector('.hw-discussion-comment[data-comment-id="' + String(pid) + '"]');
    var repliesBox = parentArticle ? parentArticle.querySelector(':scope > .hw-discussion-replies[data-replies]') : null;
    if (parentArticle && repliesBox) {
      repliesBox.insertBefore(newEl, repliesBox.firstChild);
      return;
    }
    var tid = String(data.id || newEl.getAttribute('data-comment-id') || '');
    var fb = document.createElement('div');
    fb.className = 'hw-discussion-thread';
    fb.setAttribute('data-thread-root-id', tid);
    newEl.classList.add('is-parent');
    newEl.classList.remove('is-reply');
    fb.appendChild(newEl);
    list.insertBefore(fb, list.firstChild);
  }

  function renderThreadedCommentsIntoList(list, comments, sortMode) {
    list.querySelectorAll('.hw-discussion-thread').forEach(function (t) {
      t.remove();
    });
    list.querySelectorAll('.hw-discussion-comment').forEach(function (c) {
      c.remove();
    });
    if (!comments.length) {
      if (!list.querySelector('.hw-chapter-discussion-empty')) {
        var empty = document.createElement('div');
        empty.className = 'hw-chapter-discussion-empty';
        empty.textContent = 'No comments yet. Be the first to start the discussion.';
        list.appendChild(empty);
      }
      return;
    }
    var emptyEl = list.querySelector('.hw-chapter-discussion-empty');
    if (emptyEl) emptyEl.remove();
    var byId = {};
    comments.forEach(function (c) {
      byId[c.id] = c;
    });
    var roots = comments.filter(function (c) {
      return !c.parent_id || Number(c.parent_id) === 0;
    });
    roots.sort(function (a, b) {
      return discussionCommentSortCmp(a, b, sortMode);
    });
    function directChildren(parentId) {
      return comments
        .filter(function (c) {
          return Number(c.parent_id || 0) === Number(parentId);
        })
        .sort(function (a, b) {
          return discussionCommentSortCmp(a, b, sortMode);
        });
    }
    function appendRepliesRecursive(parentId, repliesEl, parentDisplayName) {
      if (!repliesEl) return;
      directChildren(parentId).forEach(function (ch) {
        var pname = parentDisplayName || 'Reader';
        var el = createDiscussionCommentEl(ch, '', { isReply: true, replyingTo: pname });
        repliesEl.appendChild(el);
        var nested = el.querySelector(':scope > .hw-discussion-replies[data-replies]');
        appendRepliesRecursive(ch.id, nested, authorNameFromComment(ch));
      });
    }
    roots.forEach(function (root) {
      var thread = document.createElement('div');
      thread.className = 'hw-discussion-thread';
      thread.setAttribute('data-thread-root-id', String(root.id));
      var rootEl = createDiscussionCommentEl(root, '', { isParent: true });
      thread.appendChild(rootEl);
      var rootReplies = rootEl.querySelector(':scope > .hw-discussion-replies[data-replies]');
      appendRepliesRecursive(root.id, rootReplies, authorNameFromComment(root));
      list.appendChild(thread);
    });
  }

  function reloadDiscussionCommentsList(section, cfg) {
    var chapterId = section && section.dataset ? String(section.dataset.chapterId || '') : '';
    if (!chapterId) return Promise.resolve();
    var list = section.querySelector('[data-discussion-comments]');
    if (!list) return Promise.resolve();
    return postDiscussionAction(cfg, 'hw_get_chapter_comments', { chapter_id: chapterId }).then(function (res) {
      if (!res || !res.success || !res.data || !Array.isArray(res.data.comments)) return;
      var sortVal = String((section.querySelector('[data-discussion-sort]') || {}).value || 'newest');
      renderThreadedCommentsIntoList(list, res.data.comments, sortVal);
      updateDiscussionCommentCount(section);
      var select = section.querySelector('[data-discussion-sort]');
      if (select) select.dispatchEvent(new Event('change', { bubbles: true }));
    });
  }

  function hydrateDiscussionOnOpen(section, cfg) {
    if (!section) return;
    var chapterId = section.dataset ? String(section.dataset.chapterId || '') : '';
    if (!chapterId) return;
    postDiscussionAction(cfg, 'hw_get_chapter_emoji_reactions', { chapter_id: chapterId }).then(function (emRes) {
      if (emRes && emRes.success && emRes.data) applyEmojiPayloadToSection(section, emRes.data);
    });
    reloadDiscussionCommentsList(section, cfg);
  }

  function discussionEmojiCatalog() {
    var raw = [
      { emoji: '🔥', label: 'fire lit hot flame' },
      { emoji: '❤️', label: 'red heart love romance' },
      { emoji: '🧡', label: 'orange heart' },
      { emoji: '💛', label: 'yellow heart' },
      { emoji: '💚', label: 'green heart' },
      { emoji: '💙', label: 'blue heart' },
      { emoji: '💜', label: 'purple heart' },
      { emoji: '🖤', label: 'black heart' },
      { emoji: '🤍', label: 'white heart' },
      { emoji: '😂', label: 'laugh cry tears joy smiley' },
      { emoji: '😭', label: 'sob cry sad tears smiley' },
      { emoji: '😮', label: 'open mouth surprised wow smiley' },
      { emoji: '😱', label: 'scream fear shock face smiley' },
      { emoji: '👀', label: 'eyes look see watch gesture' },
      { emoji: '👏', label: 'clap applause hands gesture' },
      { emoji: '🙌', label: 'raising hands celebrate gesture' },
      { emoji: '🙏', label: 'pray thanks please gesture' },
      { emoji: '🤯', label: 'mind blown explode head reaction' },
      { emoji: '😡', label: 'angry rage pout face smiley' },
      { emoji: '😢', label: 'tear sad cry face smiley' },
      { emoji: '🥰', label: 'love hearts smile face smiley' },
      { emoji: '😍', label: 'star eyes heart face smiley' },
      { emoji: '😎', label: 'cool sunglasses face smiley' },
      { emoji: '🤔', label: 'thinking hmm face smiley' },
      { emoji: '💀', label: 'skull death dead reaction' },
      { emoji: '✨', label: 'sparkles magic shine stars' },
      { emoji: '⭐', label: 'star favorite night' },
      { emoji: '🌙', label: 'moon night crescent sky' },
      { emoji: '☀️', label: 'sun day bright sky' },
      { emoji: '⚔️', label: 'crossed swords battle fantasy weapon' },
      { emoji: '🐉', label: 'dragon fantasy creature' },
      { emoji: '📚', label: 'books reading stack story' },
      { emoji: '🖋️', label: 'fountain pen writing ink story' },
      { emoji: '🕯️', label: 'candle light flame object' },
      { emoji: '👑', label: 'crown royalty king queen fantasy' },
      { emoji: '💎', label: 'diamond gem jewel treasure' },
      { emoji: '🎉', label: 'party popper celebrate confetti' },
      { emoji: '🫡', label: 'salute respect military gesture' },
      { emoji: '😤', label: 'triumph nose steam face smiley' },
      { emoji: '😬', label: 'grimace awkward nervous smiley' },
      { emoji: '🫠', label: 'melting face hot smiley' },
      { emoji: '🤌', label: 'pinched fingers italian gesture' },
      { emoji: '💡', label: 'lightbulb idea bright object' },
      { emoji: '🧠', label: 'brain think smart mind' },
      { emoji: '🧙‍♂️', label: 'wizard mage fantasy spell' },
      { emoji: '🧛‍♂️', label: 'vampire fantasy cape fangs' },
      { emoji: '🧟‍♂️', label: 'zombie undead horror fantasy' },
      { emoji: '🧚‍♀️', label: 'fairy fantasy wings magic' },
      { emoji: '🐺', label: 'wolf animal forest fantasy' },
      { emoji: '🦊', label: 'fox clever animal' },
      { emoji: '🦉', label: 'owl wise bird night' },
      { emoji: '🗡️', label: 'dagger sword blade weapon fantasy' },
      { emoji: '🛡️', label: 'shield armor defend fantasy' },
      { emoji: '🏰', label: 'castle medieval fortress fantasy' },
      { emoji: '🌲', label: 'evergreen tree forest nature' },
      { emoji: '🌊', label: 'wave water ocean sea' },
      { emoji: '⛈️', label: 'cloud lightning storm weather' }
    ];
    var seen = {};
    var out = [];
    raw.forEach(function (it) {
      if (!it || !it.emoji || seen[it.emoji]) return;
      seen[it.emoji] = true;
      out.push(it);
    });
    return out;
  }

  function ensureDiscussionModal() {
    var modal = document.querySelector('[data-discussion-emoji-modal]');
    if (modal) return modal;
    modal = document.createElement('div');
    modal.className = 'hw-emoji-modal';
    modal.setAttribute('data-discussion-emoji-modal', '');
    modal.setAttribute('data-emoji-modal', '');
    modal.hidden = true;
    modal.innerHTML =
      '<div class="hw-emoji-modal-backdrop" data-emoji-modal-close></div>' +
      '<div class="hw-emoji-modal-card">' +
      '<header class="hw-emoji-modal-head"><h3 data-emoji-modal-title>React to this chapter</h3><button type="button" class="hw-emoji-modal-close-btn" data-emoji-modal-close aria-label="Close">×</button></header>' +
      '<input type="search" class="hw-emoji-search" data-emoji-search placeholder="Search emojis…">' +
      '<div class="hw-emoji-modal-body"><div class="hw-emoji-grid" data-emoji-modal-grid></div></div>' +
      '</div>';
    document.body.appendChild(modal);
    return modal;
  }

  function renderDiscussionEmojiGrid(section, mode, query) {
    var modal = ensureDiscussionModal();
    var grid = modal.querySelector('[data-emoji-modal-grid]');
    var title = modal.querySelector('[data-emoji-modal-title]');
    if (!grid || !title) return;
    var catalog = discussionEmojiCatalog();
    var chapterId = section && section.dataset ? String(section.dataset.chapterId || '') : '';
    var summaryCounts = {};
    var selectedEmoji = '';
    if (section) {
      var sumStrip = section.querySelector('[data-discussion-summary-pills]');
      var sumPills = sumStrip ? sumStrip.querySelectorAll('[data-emoji-choice][data-emoji]') : [];
      Array.prototype.forEach.call(sumPills, function (pill) {
        var em = String(pill.getAttribute('data-emoji') || '');
        var cnt = Number((pill.querySelector('span') || {}).textContent || 0) || 0;
        if (em) summaryCounts[em] = cnt;
        if (pill.classList.contains('is-active')) selectedEmoji = em;
      });
      if (!selectedEmoji) selectedEmoji = String(section.getAttribute('data-my-chapter-emoji') || '');
    }
    var serverMap = section && section._hwEmojiCounts ? section._hwEmojiCounts : {};
    var list = catalog.slice();
    var q = String(query || '').toLowerCase().trim();
    if (q) {
      list = list.filter(function (it) {
        return it.label.indexOf(q) !== -1 || it.emoji.indexOf(q) !== -1;
      });
    }
    title.textContent = mode === 'summary' ? 'All reactions' : 'React to this chapter';
    grid.innerHTML = '';
    list.forEach(function (it) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'hw-emoji-choice';
      btn.setAttribute('data-emoji-choice', '');
      btn.setAttribute('data-emoji', it.emoji);
      var count = Number(serverMap[it.emoji] != null ? serverMap[it.emoji] : summaryCounts[it.emoji]) || 0;
      var countHtml = mode === 'summary' || count > 0 ? '<small>' + String(count) + '</small>' : '';
      btn.innerHTML = '<span>' + it.emoji + '</span>' + countHtml;
      if (selectedEmoji && selectedEmoji === it.emoji) btn.classList.add('is-active');
      grid.appendChild(btn);
    });
  }

  function openDiscussionEmojiModal(section, mode) {
    var modal = ensureDiscussionModal();
    var search = modal.querySelector('[data-emoji-search]');
    modal.setAttribute('data-modal-mode', mode);
    modal.setAttribute('data-modal-chapter-id', section && section.dataset ? String(section.dataset.chapterId || '') : '');
    modal.setAttribute('data-chapter-id', section && section.dataset ? String(section.dataset.chapterId || '') : '');
    if (search) search.value = '';
    var cfg = window.HearthWriteChapterReader || {};
    function show() {
      renderDiscussionEmojiGrid(section, mode, '');
      modal.hidden = false;
    }
    if (mode === 'summary' && section) {
      var cid = String(section.dataset.chapterId || '');
      postDiscussionAction(cfg, 'hw_get_chapter_emoji_reactions', { chapter_id: cid }).then(function (res) {
        if (res && res.success && res.data) applyEmojiPayloadToSection(section, res.data);
        show();
      });
      return;
    }
    show();
  }

  function appendLocalDiscussionComment(section, content, persisted, commentData) {
    var list = section.querySelector('[data-discussion-comments]');
    if (!list) return;
    var data = commentData || {};
    if (!persisted || !commentData) {
      data = {
        id: 'local_' + String(Date.now()),
        content: content,
        score: 0,
        my_vote: 0,
        parent_id: 0,
        created_at: new Date().toISOString(),
        author: { name: 'Reader', fan_label: 'New Reader', time_ago: 'Just now', avatar: 'https://www.gravatar.com/avatar/?d=mp&s=64' }
      };
    }
    var pid = Number(data.parent_id || 0) || 0;
    var opts = {};
    if (pid) {
      opts.isReply = true;
      var pa = list.querySelector('.hw-discussion-comment[data-comment-id="' + String(pid) + '"]');
      opts.replyingTo = pa && pa.querySelector('.hw-discussion-author') ? pa.querySelector('.hw-discussion-author').textContent.trim() : 'Reader';
    } else {
      opts.isParent = true;
    }
    var item = createDiscussionCommentEl(data, content, opts);
    if (!persisted) item.setAttribute('data-comment-local-only', '1');
    appendCommentNodeToDiscussion(section, item, data);
    updateDiscussionCommentCount(section);
  }

  function setDiscussionCommentVoteUI(commentEl, myVote, score) {
    if (!commentEl) return;
    commentEl.setAttribute('data-my-vote', String(myVote || 0));
    var scoreEl = commentEl.querySelector('[data-comment-score]');
    if (scoreEl && score != null) scoreEl.textContent = String(score);
    var up = commentEl.querySelector('[data-comment-vote="1"]');
    var down = commentEl.querySelector('[data-comment-vote="-1"]');
    if (up) {
      up.classList.toggle('is-active', Number(myVote) === 1);
      up.setAttribute('aria-pressed', Number(myVote) === 1 ? 'true' : 'false');
    }
    if (down) {
      down.classList.toggle('is-active', Number(myVote) === -1);
      down.setAttribute('aria-pressed', Number(myVote) === -1 ? 'true' : 'false');
    }
  }

  function postDiscussionVote(cfg, chapterId, commentId, voteValue) {
    return postDiscussionAction(cfg, 'hw_vote_chapter_comment', {
      chapter_id: chapterId,
      comment_id: commentId,
      vote_value: voteValue
    });
  }

  function postDiscussionSetEmojiReaction(cfg, chapterId, storyId, emoji) {
    return postDiscussionAction(cfg, 'hw_set_chapter_emoji_reaction', {
      chapter_id: chapterId,
      story_id: storyId,
      emoji: emoji
    });
  }

  function initTopProgressChrome(_root, topProgress) {
    if (!topProgress) return;
    var lastScrollY = window.scrollY || 0;
    var tickingProgressChrome = false;

    function showTopProgress() {
      if (!topProgress) return;
      topProgress.classList.remove('is-hidden');
    }

    function hideTopProgress() {
      if (!topProgress) return;
      if ((window.scrollY || 0) < 140) return;
      topProgress.classList.add('is-hidden');
    }

    function updateTopProgressVisibility() {
      var y = window.scrollY || 0;
      var delta = y - lastScrollY;

      if (y < 140) {
        showTopProgress();
      } else if (delta > 6) {
        hideTopProgress();
      } else if (delta < -6) {
        showTopProgress();
      }

      lastScrollY = y;
      tickingProgressChrome = false;
    }

    window.addEventListener('scroll', function () {
      if (tickingProgressChrome) return;
      tickingProgressChrome = true;
      window.requestAnimationFrame(updateTopProgressVisibility);
    }, { passive: true });

    window.addEventListener('mousemove', function (event) {
      if (event && event.clientY < 90) showTopProgress();
    }, { passive: true });
  }

  document.addEventListener('click', async function (event) {
    var btn = event.target.closest('[data-reader-bottom-like]');
    if (!btn) return;
    event.preventDefault();
    console.log('[HW Like] click detected');
    var root =
      btn.closest('.hw-chapter-reader[data-hw-chapter-layout-v1]') ||
      document.querySelector('.hw-chapter-reader[data-hw-chapter-layout-v1]');
    if (!root) return;
    var stream = root.querySelector('[data-hw-reader-stream]');
    if (!stream) return;
    var cfg = window.HearthWriteChapterReader || {};
    var core = window.HearthwriteCore || {};
    var resolvedAjaxUrl = String(cfg.ajaxUrl || core.ajaxUrl || (typeof window.ajaxurl === 'string' ? window.ajaxurl : '') || '');
    var resolvedNonce = String(cfg.likeNonce || cfg.nonce || core.nonce || '');
    var activeChapter = getCurrentActiveChapter(stream);
    console.log('[HW Like] active chapter', activeChapter ? activeChapter.getAttribute('data-chapter-id') : undefined);
    console.log('[HW Like] ajax URL', resolvedAjaxUrl);
    console.log('[HW Like] nonce exists', !!resolvedNonce);
    if (!activeChapter) {
      console.warn('[HW Like] no active chapter');
      return;
    }
    await toggleChapterLike(activeChapter, root, stream, cfg);
  });

  document.addEventListener('submit', async function (event) {
    var replyForm = event.target.closest('[data-reply-form]');
    if (replyForm) {
      event.preventDefault();
      var section = replyForm.closest('[data-reader-discussion]');
      var ta = replyForm.querySelector('textarea[name="reply"]');
      var content = ta && ta.value ? ta.value.trim() : '';
      var parentId = String(replyForm.getAttribute('data-parent-id') || '');
      if (!section || !content) return;
      var chapterId = section.dataset ? String(section.dataset.chapterId || '') : '';
      var chapterWrap = section.closest('.hw-reader-chapter[data-story-id]');
      var storyId = chapterWrap ? String(chapterWrap.getAttribute('data-story-id') || '') : '';
      if (!storyId || storyId === '0') {
        var rootStoryR = document.querySelector('.hw-chapter-reader[data-hw-story-id]');
        if (rootStoryR) storyId = String(rootStoryR.getAttribute('data-hw-story-id') || '');
      }
      var cfgR = window.HearthWriteChapterReader || {};
      var ajaxCfgR = discussionAjaxConfig(cfgR);
      if (!/^\d+$/.test(parentId)) {
        console.warn('[HW Discussion] reply submit skipped (parent comment not persisted)', { parentId: parentId });
        return;
      }
      if (ajaxCfgR.ajaxUrl && ajaxCfgR.nonce) {
        try {
          var bodyR = new URLSearchParams();
          bodyR.set('action', 'hw_submit_chapter_comment');
          bodyR.set('nonce', ajaxCfgR.nonce);
          bodyR.set('chapter_id', String(chapterId));
          bodyR.set('story_id', String(storyId || 0));
          bodyR.set('parent_id', parentId);
          bodyR.set('content', content);
          var resR = await fetch(ajaxCfgR.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: bodyR
          });
          var txtR = await resR.text();
          var jsonR = null;
          try {
            jsonR = JSON.parse(txtR);
          } catch (_e2) {
            jsonR = null;
          }
          if (jsonR && jsonR.success && jsonR.data && jsonR.data.comment) {
            console.log('[HW Discussion] reply submitted', { parentId: parentId, commentId: jsonR.data.comment.id });
            var slot = replyForm.closest('[data-reply-slot]');
            if (slot) {
              slot.innerHTML = '';
              slot.hidden = true;
              slot.removeAttribute('data-reply-open');
            }
            appendLocalDiscussionComment(section, '', true, jsonR.data.comment);
            var sortTrigR = section.querySelector('[data-discussion-sort]');
            if (sortTrigR) sortTrigR.dispatchEvent(new Event('change', { bubbles: true }));
          } else {
            console.warn('[HW Discussion] reply submit failed', jsonR || txtR);
          }
        } catch (errR) {
          console.warn('[HW Discussion] reply submit error', errR);
        }
      } else {
        console.warn('[HW Discussion] reply submit missing ajax/nonce');
      }
      return;
    }

    var form = event.target.closest('[data-discussion-form]');
    if (!form) return;
    event.preventDefault();
    var section = form.closest('[data-reader-discussion]');
    var chapterId = section && section.dataset ? section.dataset.chapterId : '';
    var chapterWrap = form.closest('.hw-reader-chapter[data-story-id]');
    var storyId = chapterWrap ? String(chapterWrap.getAttribute('data-story-id') || '') : '';
    if (!storyId || storyId === '0') {
      var rootStory = document.querySelector('.hw-chapter-reader[data-hw-story-id]');
      if (rootStory) storyId = String(rootStory.getAttribute('data-hw-story-id') || '');
    }
    var textarea = form.querySelector('textarea[name="comment"]');
    var content = textarea && textarea.value ? textarea.value.trim() : '';
    if (!chapterId || !content) return;
    console.log('[HW Discussion Submit]', { chapterId: chapterId, content: content });
    var cfg = window.HearthWriteChapterReader || {};
    var ajaxCfg = discussionAjaxConfig(cfg);
    var persisted = false;
    var persistedComment = null;

    if (ajaxCfg.ajaxUrl && ajaxCfg.nonce) {
      try {
        var body = new URLSearchParams();
        body.set('action', 'hw_submit_chapter_comment');
        body.set('nonce', ajaxCfg.nonce);
        body.set('chapter_id', String(chapterId));
        body.set('story_id', String(storyId || 0));
        body.set('content', content);
        var res = await fetch(ajaxCfg.ajaxUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body
        });
        var txt = await res.text();
        var json = null;
        try {
          json = JSON.parse(txt);
        } catch (_e) {
          json = null;
        }
        if (json && json.success) {
          persisted = true;
          persistedComment = json.data && json.data.comment ? json.data.comment : null;
        } else {
          console.warn('[HW Discussion] backend unavailable or returned non-success; rendering local-only comment', json || txt);
        }
      } catch (err) {
        console.warn('[HW Discussion] submit request failed; rendering local-only comment', err);
      }
    } else {
      console.warn('[HW Discussion] missing ajax endpoint or nonce; rendering local-only comment');
    }

    appendLocalDiscussionComment(section, content, persisted, persistedComment || null);
    textarea.value = '';
    var sortTrig = section.querySelector('[data-discussion-sort]');
    if (sortTrig) sortTrig.dispatchEvent(new Event('change', { bubbles: true }));
  });

  document.addEventListener('click', function (event) {
    var moreBtn = event.target.closest('[data-emoji-more]');
    if (moreBtn) {
      var moreSection = moreBtn.closest('[data-reader-discussion]');
      if (!moreSection) return;
      event.preventDefault();
      event.stopPropagation();
      console.log('[HW Discussion] all emoji modal clicked');
      openAllEmojiModal(moreSection);
      return;
    }

    var addBtn = event.target.closest('[data-open-reaction-picker]');
    if (addBtn) {
      var addSection = addBtn.closest('[data-reader-discussion]');
      if (!addSection) return;
      event.preventDefault();
      event.stopPropagation();
      console.log('[HW Discussion] add reaction clicked');
      openEmojiPickerModal(addSection);
      return;
    }

    var toggle = event.target.closest('[data-discussion-toggle]');
    if (toggle) {
      console.log('[HW Discussion] toggle clicked');
      var section = toggle.closest('[data-reader-discussion]');
      if (!section) return;
      toggleDiscussion(section);
      return;
    }

    var vote = event.target.closest('[data-comment-vote]');
    if (vote) {
      event.preventDefault();
      var voteValue = Number(vote.getAttribute('data-comment-vote') || 0) || 0;
      console.log(voteValue === 1 ? '[HW Discussion] comment upvote clicked' : '[HW Discussion] comment downvote clicked');
      var commentEl = vote.closest('.hw-discussion-comment');
      if (!commentEl) return;
      var chapterSection = vote.closest('[data-reader-discussion]');
      var chapterId = chapterSection && chapterSection.dataset ? String(chapterSection.dataset.chapterId || '') : '';
      var commentId = String(commentEl.getAttribute('data-comment-id') || '');
      var nextVote = voteValue;

      if (commentEl.hasAttribute('data-comment-local-only') || commentId.indexOf('local_') === 0 || !/^\d+$/.test(commentId)) {
        applyLocalDiscussionVoteToggle(commentEl, nextVote);
        return;
      }

      if (!chapterId) {
        console.warn('[HW Discussion Vote] missing chapter id');
        return;
      }
      if (pendingCommentVotes.has(commentId)) {
        return;
      }
      pendingCommentVotes.add(commentId);
      var cfgVote = window.HearthWriteChapterReader || {};
      var prevVote = Number(commentEl.getAttribute('data-my-vote') || 0) || 0;
      var prevScore = Number((commentEl.querySelector('[data-comment-score]') || {}).textContent || 0) || 0;
      var optimistic = computeVoteTransition(prevVote, nextVote, prevScore);
      setDiscussionCommentVoteUI(commentEl, optimistic.myVote, optimistic.score);
      postDiscussionVote(cfgVote, chapterId, commentId, nextVote).then(function (res) {
        pendingCommentVotes.delete(commentId);
        var d = res && res.data ? res.data : {};
        var myVote = Number(d.my_vote != null ? d.my_vote : d.active) || 0;
        var scoreRaw = d.score != null ? d.score : d.net_score;
        var score = Number(scoreRaw);
        if (res && res.success && d && Number.isFinite(score)) {
          setDiscussionCommentVoteUI(commentEl, myVote, score);
        } else {
          setDiscussionCommentVoteUI(commentEl, prevVote, prevScore);
          console.warn('[HW Discussion Vote] backend failed; reverted UI', res);
        }
      }).catch(function () {
        pendingCommentVotes.delete(commentId);
        setDiscussionCommentVoteUI(commentEl, prevVote, prevScore);
      });
      return;
    }

    var replyCancel = event.target.closest('[data-reply-cancel]');
    if (replyCancel) {
      var slotC = replyCancel.closest('[data-reply-slot]');
      if (slotC) {
        slotC.innerHTML = '';
        slotC.hidden = true;
        slotC.removeAttribute('data-reply-open');
      }
      return;
    }

    var replyBtn = event.target.closest('[data-comment-reply]');
    if (replyBtn) {
      event.preventDefault();
      var commentElR = replyBtn.closest('.hw-discussion-comment');
      console.log('[HW Discussion] reply clicked');
      if (commentElR) toggleReplyComposer(commentElR);
      return;
    }

    var modalClose = event.target.closest('[data-emoji-modal-close]');
    if (modalClose) {
      var modal = document.querySelector('[data-discussion-emoji-modal]');
      if (modal) modal.hidden = true;
      return;
    }
  });

  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Enter' && event.key !== ' ') return;
    var pill = event.target.closest('[data-emoji-more], [data-open-reaction-picker], .hw-discussion-chevron-toggle');
    if (!pill) return;
    event.preventDefault();
    pill.click();
  });

  document.addEventListener('change', function (event) {
    var select = event.target.closest('[data-discussion-sort]');
    if (!select) return;
    console.log('[HW Discussion] sort changed', select.value);
    var section = select.closest('[data-reader-discussion]');
    if (!section) return;
    var list = section.querySelector('[data-discussion-comments]');
    if (!list) return;
    var threads = Array.prototype.slice.call(list.querySelectorAll('.hw-discussion-thread'));
    threads.sort(function (ta, tb) {
      var a = ta.querySelector('.hw-discussion-comment');
      var b = tb.querySelector('.hw-discussion-comment');
      if (!a || !b) return 0;
      var aScore = Number((a.querySelector('[data-comment-score]') || {}).textContent || 0) || 0;
      var bScore = Number((b.querySelector('[data-comment-score]') || {}).textContent || 0) || 0;
      var aTs = Date.parse((a.querySelector('time') || {}).getAttribute('datetime') || '') || 0;
      var bTs = Date.parse((b.querySelector('time') || {}).getAttribute('datetime') || '') || 0;
      if (select.value === 'top') return bScore - aScore || bTs - aTs;
      if (select.value === 'oldest') return aTs - bTs;
      return bTs - aTs;
    });
    threads.forEach(function (item) {
      list.appendChild(item);
    });
  });

  document.addEventListener('input', function (event) {
    var search = event.target.closest('[data-emoji-search]');
    if (!search) return;
    var modal = search.closest('[data-discussion-emoji-modal], [data-emoji-modal]');
    if (!modal) return;
    var chapterId = String(modal.getAttribute('data-modal-chapter-id') || '');
    var mode = String(modal.getAttribute('data-modal-mode') || 'react');
    var section = chapterId ? document.querySelector('[data-reader-discussion][data-chapter-id="' + chapterId + '"]') : null;
    renderDiscussionEmojiGrid(section, mode, search.value || '');
  });

  function init() {
    var root = document.querySelector('.hw-chapter-reader[data-hw-chapter-layout-v1]');
    if (!root) return;
    var cfg = window.HearthWriteChapterReader || {};
    var stream = root.querySelector('[data-hw-reader-stream]');
    if (!stream) return;
    var storyId = Number(root.getAttribute('data-hw-story-id') || 0) || 0;
    var restBase = String(cfg.restBase || '');
    if (!restBase) return;
    var topProgress = root.querySelector('[data-reader-top-progress], .hw-reader-top-progress') || root.querySelector('.hw-chapter-progress-chrome');
    state.autoAdvanceEnabled = readAutoAdvance();
    wireReaderToolControlAttributes(root);
    var toolSettings = readToolSettings();
    applyWidthPreset(root, toolSettings, readWidthPreset());
    initTopProgressChrome(root, topProgress);
    if (topProgress) topProgress.classList.add('hw-reader-progress-sticky');
    hydrateBottomLikeBar(root, cfg);
    initScrollBookmarkResume(root, stream, storyId, cfg);
    initDistractionMode(root, toolSettings);
    initSessionTimeSpent(root);
    var progressStored = getReadingProgress(storyId);
    updateTocCompletedStates(root, storyId, progressStored ? String(progressStored.id || '') : '');

    stream.querySelectorAll('[data-hw-stream-chapter]').forEach(function (section) {
      var id = Number(section.getAttribute('data-chapter-id') || 0) || 0;
      if (id) state.loadedChapters[id] = section;
    });

    var initial = stream.querySelector('[data-hw-stream-chapter]');
    if (initial) {
      var article = initial.querySelector('.hw-chapter-body, [data-hw-reader-article], .hw-chapter-main__article, article');
      var hasServerHtml = !!(article && String(article.innerHTML || '').replace(/\s+/g, '').length > 40);
      var initialId = Number(initial.getAttribute('data-chapter-id') || 0) || 0;
      if (hasServerHtml) {
        state.activeChapterId = initialId;
        state.currentChapterProgress = 0;
        setActiveChapter(initial, root);
        populateChapterLikeMapFromDom(stream);
        syncLikeUIForChapter(root, initial);
      } else {
        var initialPayload = {
          chapter_id: initialId,
          current_chapter_index: Number(initial.getAttribute('data-chapter-index') || 1) || 1,
          prev_chapter_id: Number(initial.getAttribute('data-prev-chapter-id') || 0) || 0,
          next_chapter_id: Number(initial.getAttribute('data-next-chapter-id') || 0) || 0,
          prev_permalink: String(initial.getAttribute('data-prev-permalink') || ''),
          next_permalink: String(initial.getAttribute('data-next-permalink') || ''),
          permalink: String(initial.getAttribute('data-permalink') || ''),
          comment_count: Number(initial.getAttribute('data-comment-count') || 0) || 0,
          like_count: Number(initial.getAttribute('data-like-count') || 0) || 0,
          liked: initial.getAttribute('data-liked') === '1',
          read_time: Number(initial.getAttribute('data-read-time') || 1) || 1,
          publish_date: String(initial.getAttribute('data-publish-date') || ''),
          story_id: Number(initial.getAttribute('data-story-id') || 0) || 0,
          total_chapters: Number(initial.getAttribute('data-total-chapters') || 1) || 1,
          bookmark_state: initial.getAttribute('data-bookmark-state') === '1',
          title: (initial.querySelector('.hw-chapter-main__title') || {}).textContent || '',
          chapter_html: ''
        };
        var replacedInitial = renderChapterSection(initial, initialPayload, cfg, true);
        var oldId = initialPayload.chapter_id;
        if (oldId) {
          delete state.loadedChapters[oldId];
          state.loadedChapters[oldId] = replacedInitial;
        }
        state.activeChapterId = Number(replacedInitial.getAttribute('data-chapter-id') || 0) || initialId;
        state.currentChapterProgress = 0;
        setActiveChapter(replacedInitial, root);
        populateChapterLikeMapFromDom(stream);
        syncLikeUIForChapter(root, replacedInitial);
      }
    } else {
      populateChapterLikeMapFromDom(stream);
    }

    refreshAutoToggle(root);

    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        var section = entry.target;
        var id = Number(section.getAttribute('data-chapter-id') || 0) || 0;
        if (!id) return;
        state.visibleRatios[id] = entry.isIntersecting ? entry.intersectionRatio : 0;
      });
      collectReaderChapters(stream);
      var section = getChapterAtViewportCenter(chapters) || getActiveChapterByViewport(chapters) || resolveDominantChapterSection(stream);
      if (!section) return;
      var bestId = Number(section.getAttribute('data-chapter-id') || 0) || 0;
      if (!bestId) return;
      if (state.activeChapterId !== bestId) {
        state.currentChapterProgress = 0;
        setActiveChapter(section, root);
      }
      if (state.pendingRaf) return;
      state.pendingRaf = requestAnimationFrame(function () {
        state.pendingRaf = 0;
        updateProgress(root, stream, restBase, storyId, cfg, observer);
      });
    }, { threshold: [0.1, 0.25, 0.4, 0.6, 0.8] });

    Object.keys(state.loadedChapters).forEach(function (key) {
      observer.observe(state.loadedChapters[key]);
    });

    root.addEventListener('click', function (event) {
      var metaLike = event.target.closest('[data-chapter-like-button], .hw-chapter-like-button');
      if (metaLike && root.contains(metaLike)) {
        event.preventDefault();
        var metaId = String(metaLike.getAttribute('data-chapter-id') || '');
        if (!metaId) {
          var ch = metaLike.closest('.hw-reader-chapter[data-chapter-id]');
          if (ch) metaId = String(ch.getAttribute('data-chapter-id') || '');
        }
        if (!metaId) return;
        toggleChapterLikeForReader(root, stream, cfg, metaId);
        return;
      }

      var fontBtn = event.target.closest('[data-reader-font]');
      if (fontBtn) {
        var mode = String(fontBtn.getAttribute('data-reader-font') || '');
        if (mode === 'decrease') toolSettings.fontScale = Math.max(0.85, Math.round((toolSettings.fontScale - 0.05) * 100) / 100);
        if (mode === 'default') toolSettings.fontScale = 1;
        if (mode === 'increase') toolSettings.fontScale = Math.min(1.25, Math.round((toolSettings.fontScale + 0.05) * 100) / 100);
        applyReaderVars(root, toolSettings);
        saveToolSettings(toolSettings);
        syncToolButtonState(root, toolSettings);
        return;
      }

      var lineBtn = event.target.closest('[data-reader-line-height]');
      if (lineBtn) {
        var l = String(lineBtn.getAttribute('data-reader-line-height') || '');
        if (l === 'decrease') toolSettings.lineHeight = stepReaderLineHeight(toolSettings.lineHeight, -1);
        if (l === 'default') toolSettings.lineHeight = READER_LH_DEFAULT;
        if (l === 'increase') toolSettings.lineHeight = stepReaderLineHeight(toolSettings.lineHeight, 1);
        applyReaderVars(root, toolSettings);
        saveToolSettings(toolSettings);
        syncToolButtonState(root, toolSettings);
        return;
      }

      var widthBtn = event.target.closest('[data-reader-width]');
      if (widthBtn) {
        var w = String(widthBtn.getAttribute('data-reader-width') || '');
        if (w === 'decrease') toolSettings.width = stepReaderWidth(toolSettings.width, -1);
        if (w === 'default') toolSettings.width = READER_WIDTH_DEFAULT;
        if (w === 'increase') toolSettings.width = stepReaderWidth(toolSettings.width, 1);
        applyReaderVars(root, toolSettings);
        saveToolSettings(toolSettings);
        syncToolButtonState(root, toolSettings);
        return;
      }

      var autoToggle = event.target.closest('[data-hw-auto-advance-toggle]');
      if (autoToggle) {
        writeAutoAdvance(!state.autoAdvanceEnabled);
        refreshAutoToggle(root);
        return;
      }

      var scrollBookmarkBtn = event.target.closest('[data-chapter-scroll-bookmark]');
      if (scrollBookmarkBtn) {
        event.preventDefault();
        placeScrollBookmark(root, stream, storyId, cfg);
        return;
      }

      var resumeGo = event.target.closest('[data-hw-bookmark-resume-go]');
      if (resumeGo) {
        event.preventDefault();
        resumeScrollBookmark(root, stream, storyId);
        return;
      }

      var resumeDismiss = event.target.closest('[data-hw-bookmark-resume-dismiss]');
      if (resumeDismiss) {
        event.preventDefault();
        var resumeEl = root.querySelector('[data-hw-bookmark-resume]');
        if (resumeEl && resumeEl._hwStored && resumeEl._hwDismissKey) {
          try {
            window.sessionStorage.setItem(resumeEl._hwDismissKey, String(resumeEl._hwStored.savedAt || ''));
          } catch (_e) {}
          resumeEl.hidden = true;
        }
        return;
      }

      var distractionToggle = event.target.closest('[data-hw-distraction-toggle]');
      if (distractionToggle) {
        var nextDistraction = !readDistraction();
        writeDistraction(nextDistraction);
        applyDistractionMode(root, nextDistraction, toolSettings);
        return;
      }

      var focusFontDown = event.target.closest('[data-hw-focus-font-down]');
      if (focusFontDown) {
        toolSettings.fontScale = Math.max(0.85, Math.round((toolSettings.fontScale - 0.05) * 100) / 100);
        applyReaderVars(root, toolSettings);
        saveToolSettings(toolSettings);
        syncToolButtonState(root, toolSettings);
        return;
      }

      var focusFontReset = event.target.closest('[data-hw-focus-font-reset]');
      if (focusFontReset) {
        toolSettings.fontScale = 1;
        applyReaderVars(root, toolSettings);
        saveToolSettings(toolSettings);
        syncToolButtonState(root, toolSettings);
        return;
      }

      var focusFontUp = event.target.closest('[data-hw-focus-font-up]');
      if (focusFontUp) {
        toolSettings.fontScale = Math.min(1.25, Math.round((toolSettings.fontScale + 0.05) * 100) / 100);
        applyReaderVars(root, toolSettings);
        saveToolSettings(toolSettings);
        syncToolButtonState(root, toolSettings);
        return;
      }

      var focusWidth = event.target.closest('[data-hw-focus-width]');
      if (focusWidth) {
        var preset = String(focusWidth.getAttribute('data-hw-focus-width') || WIDTH_PRESET_DEFAULT);
        applyWidthPreset(root, toolSettings, preset);
        return;
      }

      var focusTheme = event.target.closest('[data-hw-focus-theme]');
      if (focusTheme) {
        cycleReaderTheme(root);
        return;
      }

      var tocLink = event.target.closest('[data-hw-toc-link]');
      if (tocLink) {
        var tocId = Number(tocLink.getAttribute('data-chapter-id') || 0) || 0;
        if (tocId && state.loadedChapters[tocId]) {
          event.preventDefault();
          state.loadedChapters[tocId].scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        return;
      }

      var continueBtn = event.target.closest('[data-hw-stream-continue]');
      if (continueBtn) {
        var section = continueBtn.closest('[data-hw-stream-chapter]');
        if (!section) return;
        var nextId = Number(section.getAttribute('data-next-chapter-id') || 0) || 0;
        if (!nextId || state.loadedChapters[nextId]) return;
        var cached = state.prefetchedPayloads[nextId];
        if (cached) appendChapter(cached, stream, cfg, observer);
        else fetchChapterPayload(nextId, restBase, storyId).then(function (payload) {
          appendChapter(payload, stream, cfg, observer);
        });
      }
    });

    function requestProgressTick() {
      if (state.pendingRaf) return;
      state.pendingRaf = requestAnimationFrame(function () {
        state.pendingRaf = 0;
        collectReaderChapters(stream);
        var dominant = getChapterAtViewportCenter(chapters) || getActiveChapterByViewport(chapters) || resolveDominantChapterSection(stream);
        if (dominant) {
          var dominantId = Number(dominant.getAttribute('data-chapter-id') || 0) || 0;
          if (dominantId && dominantId !== state.activeChapterId) {
            state.currentChapterProgress = 0;
            setActiveChapter(dominant, root);
          }
        }
        updateProgress(root, stream, restBase, storyId, cfg, observer);
      });
    }

    window.addEventListener('scroll', requestProgressTick, { passive: true });
    window.addEventListener('resize', requestProgressTick, { passive: true });
    window.addEventListener('load', function () {
      if (typeof root._hwRequestProgressTick === 'function') {
        root._hwRequestProgressTick();
      }
    });

    root._hwRequestProgressTick = requestProgressTick;

    if (window.HearthWriteChapterDiscussionReader && typeof window.HearthWriteChapterDiscussionReader.mountAllDiscussions === 'function') {
      window.HearthWriteChapterDiscussionReader.mountAllDiscussions(root, cfg);
    }

    requestProgressTick();
  }

  document.addEventListener(
    'click',
    function (event) {
      var probe = event.target.closest('[data-emoji-choice], [data-emoji], .hw-reaction-pill');
      if (!probe) return;
      var discussion = probe.closest('[data-reader-discussion]');
      if (!discussion) return;
      console.log('[HW Reaction Click]', {
        target: event.target,
        button: probe,
        emoji: probe.dataset.emoji || probe.getAttribute('data-emoji'),
        chapterId: discussion.dataset.chapterId
      });
    },
    true
  );

  document.addEventListener('click', async function (event) {
    var btn = event.target.closest('[data-emoji-choice]');
    if (!btn) return;
    var discussion = btn.closest('[data-reader-discussion]');
    if (!discussion) return;

    event.preventDefault();
    event.stopPropagation();

    var emoji = btn.dataset.emoji || btn.getAttribute('data-emoji');
    var chapter = discussion.closest('.hw-reader-chapter');
    var chapterId = discussion.dataset.chapterId || (chapter && chapter.dataset.chapterId);

    console.log('[HW Reaction] selected', { emoji: emoji, chapterId: chapterId });

    if (!emoji || !chapterId) {
      console.warn('[HW Reaction] missing emoji or chapterId');
      return;
    }

    var modalEl = btn.closest('[data-emoji-modal], [data-discussion-emoji-modal]');
    if (modalEl) modalEl.hidden = true;

    await setChapterEmojiReaction(chapterId, emoji, discussion);
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
