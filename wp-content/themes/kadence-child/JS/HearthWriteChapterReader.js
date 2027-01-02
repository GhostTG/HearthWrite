(function () {
  'use strict';

  window.HearthWriteChapterReader = Object.assign(
    {},
    window.HearthWriteChapterReader || {},
    { assetVersion: '2026_09_10_reader_polish_v1' }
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
  var READER_THEMES = [
    'hw-reader-theme-ember',
    'hw-reader-theme-dark',
    'hw-reader-theme-light',
    'hw-reader-theme-sepia'
  ];
  var READER_THEME_DEFAULT = 'hw-reader-theme-ember';
  var COMPLETE_THRESHOLD = 99.4;
  /** Prefetch payload early so append is instant when the reader nears the end. */
  var PREFETCH_THRESHOLD = 42;
  /** Append next chapter into the stream well before the end for seamless scroll. */
  var PRELOAD_NEXT_AT = 58;
  var preloadRequested = new Set();
  /** Short chapters: brief dwell then append (was 15s — felt like a stall). */
  var SHORT_CHAPTER_DWELL_MS = 2800;

  /**
   * Reader root. The chapter page uses .hw-chapter-reader. The
   * data-hw-reader-embed wrapper was the retired Room story band; no live
   * template emits it today.
   */
  var READER_ROOT_SEL = '.hw-chapter-reader[data-hw-chapter-layout-v1], [data-hw-reader-embed][data-hw-chapter-layout-v1]';

  /**
   * Embedded on the story page and the reader has not reached the chapter yet.
   * While idle the stream does not touch the URL or title, does not prefetch,
   * append or run the short-chapter dwell. The embed owner flips
   * data-hw-reading to "1" when the chapter reaches eye level and back to "0"
   * when the reader scrolls up to the story.
   */
  function embedIdle(root) {
    return !!root && root.hasAttribute('data-hw-reader-embed') && root.getAttribute('data-hw-reading') !== '1';
  }

  function isEmbedded(root) {
    return !!root && root.hasAttribute('data-hw-reader-embed');
  }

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

  /**
   * Sliding-window stream virtualization store:
   * chapterId (number) -> preserved section innerHTML string.
   */
  var VIRTUALIZE_MAX_LOADED = 5;
  var VIRTUALIZE_WINDOW_RADIUS = 2;
  var virtualizedSections = new Map();

  /**
   * Unified section-aware chapter tracker for [data-hw-reader-stream].
   * Coordinates hw_track_chapter_open, 25/50/75/90 scroll milestones,
   * hw_complete_chapter, and active-chapter hw_track_chapter_time flushes.
   */
  var streamTracker = (function () {
    var SESSION_TIMEOUT_MS = 30 * 60 * 1000;
    var FLUSH_INTERVAL_SEC = 45;
    var MAX_PING_SECONDS = 300;
    var MAX_DROPOFF_DWELL_MS = 300000;
    var ATTR_STORAGE_KEY = 'hw:analytics_attr:v1';
    var openedChapters = new Set();
    var milestonesSent = Object.create(null);
    var completedChapters = new Set();
    var dropoffByChapter = Object.create(null);
    var fallbackSession = null;
    var dwell = {
      chapterId: 0,
      storyId: 0,
      pendingSeconds: 0,
      flushInFlight: false,
      timerStarted: false
    };

    function captureAttribution() {
      var found = null;
      try {
        if (typeof window !== 'undefined' && window.location && window.location.search && typeof URLSearchParams === 'function') {
          var params = new URLSearchParams(window.location.search);
          var src = String(params.get('utm_source') || '').trim().slice(0, 64);
          var med = String(params.get('utm_medium') || '').trim().slice(0, 64);
          var camp = String(params.get('utm_campaign') || '').trim().slice(0, 80);
          var promo = Math.max(0, parseInt(params.get('hw_promo') || '0', 10) || 0);
          if (src || med || camp || promo > 0) {
            found = {
              utm_source: src,
              utm_medium: med,
              utm_campaign: camp,
              promo_campaign_id: promo
            };
            try {
              window.sessionStorage.setItem(ATTR_STORAGE_KEY, JSON.stringify(found));
            } catch (_sErr) {
              /* ignore storage errors */
            }
          }
        }
      } catch (_uErr) {
        /* ignore URL parsing errors */
      }
      if (found) return found;
      try {
        var stored = window.sessionStorage.getItem(ATTR_STORAGE_KEY);
        if (stored) {
          var parsed = JSON.parse(stored);
          if (parsed && typeof parsed === 'object') return parsed;
        }
      } catch (_rErr) {
        /* ignore storage errors */
      }
      return null;
    }

    var cachedAttribution = captureAttribution();

    function pctToBucket(pct) {
      var p = Number(pct || 0);
      if (!isFinite(p) || p < 0) p = 0;
      if (p >= 100) return 9;
      return Math.max(0, Math.min(9, Math.floor(p / 10)));
    }

    function ensureDropoffEntry(chapterId, storyId) {
      var key = String(chapterId);
      if (!dropoffByChapter[key]) {
        dropoffByChapter[key] = {
          storyId: storyId,
          maxBucket: 0,
          lastBucket: 0,
          enteredAt: Date.now(),
          sent: false
        };
      } else if (storyId && !dropoffByChapter[key].storyId) {
        dropoffByChapter[key].storyId = storyId;
      }
      return dropoffByChapter[key];
    }

    function recordDropoffProgress(chapterId, storyId, sectionPct) {
      chapterId = Number(chapterId || 0) || 0;
      storyId = Number(storyId || 0) || 0;
      if (!chapterId || !storyId) return;
      var entry = ensureDropoffEntry(chapterId, storyId);
      if (entry.sent) return;
      var b = pctToBucket(sectionPct);
      entry.lastBucket = b;
      if (b > entry.maxBucket) entry.maxBucket = b;
    }

    function flushDropoff(targetChapterId, targetStoryId) {
      var cid = Number(targetChapterId || dwell.chapterId || state.activeChapterId || 0) || 0;
      if (!cid) return;
      var entry = dropoffByChapter[String(cid)];
      if (!entry || entry.sent) return;
      var sid = Number(targetStoryId || entry.storyId || dwell.storyId || 0) || 0;
      if (!sid) return;
      var cfg = resolveTrackingConfig();
      if (!cfg.ajaxUrl || !cfg.nonce) return;
      entry.sent = true;
      var dwellMs = Math.max(0, Math.min(MAX_DROPOFF_DWELL_MS, Date.now() - Number(entry.enteredAt || Date.now())));
      var body = new FormData();
      body.append('action', 'hw_track_chapter_dropoff');
      body.append('nonce', cfg.nonce);
      body.append('story_id', String(sid));
      body.append('chapter_id', String(cid));
      body.append('max_bucket', String(entry.maxBucket));
      body.append('exit_bucket', String(entry.lastBucket));
      body.append('dwell_ms', String(dwellMs));
      body.append('session_id', getSessionId(sid));
      var attr = cachedAttribution || captureAttribution();
      if (attr) {
        if (attr.utm_source) body.append('utm_source', String(attr.utm_source));
        if (attr.utm_medium) body.append('utm_medium', String(attr.utm_medium));
        if (attr.utm_campaign) body.append('utm_campaign', String(attr.utm_campaign));
        if (attr.promo_campaign_id > 0) body.append('promo_campaign_id', String(attr.promo_campaign_id));
      }
      if (typeof navigator !== 'undefined' && typeof navigator.sendBeacon === 'function') {
        try {
          if (navigator.sendBeacon(cfg.ajaxUrl, body)) return;
        } catch (_bErr) {
          /* fall back to keepalive fetch */
        }
      }
      if (typeof fetch === 'function') {
        fetch(cfg.ajaxUrl, {
          method: 'POST',
          credentials: 'same-origin',
          body: body,
          keepalive: true
        }).catch(function () { return null; });
      }
    }

    function resolveTrackingConfig() {
      var hc = window.HearthwriteChapter || {};
      var readerCfg = window.HearthWriteChapterReader || {};
      var core = window.HearthwriteCore || {};
      return {
        hc: hc,
        ajaxUrl: String(
          hc.ajaxUrl ||
          readerCfg.ajaxUrl ||
          core.ajaxUrl ||
          (typeof window.ajaxurl === 'string' ? window.ajaxurl : '') ||
          ''
        ),
        nonce: String(
          hc.nonce ||
          readerCfg.likeNonce ||
          readerCfg.discussionNonce ||
          readerCfg.nonce ||
          core.nonce ||
          ''
        )
      };
    }

    function getSessionId(storyId) {
      var hc = window.HearthwriteChapter || {};
      if (typeof hc.getSessionId === 'function') {
        try {
          var sid = hc.getSessionId();
          if (sid) return String(sid);
        } catch (_e) {
          /* fall through */
        }
      }
      if (typeof hc.sessionId === 'string' && hc.sessionId) {
        return hc.sessionId;
      }
      var now = Date.now();
      var key = 'hw_story_session_' + String(storyId || hc.storyId || '0');
      if (fallbackSession && fallbackSession.id && (now - Number(fallbackSession.last_activity || 0)) <= SESSION_TIMEOUT_MS) {
        fallbackSession.last_activity = now;
        return fallbackSession.id;
      }
      var makeId = function () {
        return 'hw_' + now.toString(36) + '_' + Math.random().toString(36).slice(2, 10);
      };
      try {
        var raw = window.localStorage.getItem(key);
        var parsed = raw ? JSON.parse(raw) : null;
        if (!parsed || !parsed.id || !parsed.last_activity || (now - Number(parsed.last_activity)) > SESSION_TIMEOUT_MS) {
          parsed = {
            id: makeId(),
            session_start: now,
            last_activity: now,
            chapters_opened_this_session: {},
            seconds_spent_this_session: 0
          };
        }
        parsed.last_activity = now;
        fallbackSession = parsed;
        window.localStorage.setItem(key, JSON.stringify(parsed));
        return parsed.id;
      } catch (_err) {
        fallbackSession = {
          id: makeId(),
          session_start: now,
          last_activity: now,
          chapters_opened_this_session: {},
          seconds_spent_this_session: 0
        };
        return fallbackSession.id;
      }
    }

    function postEvent(action, chapterId, storyId, extra, useBeacon) {
      chapterId = Number(chapterId || 0) || 0;
      storyId = Number(storyId || 0) || 0;
      if (!chapterId || !storyId) return Promise.resolve(null);
      var cfg = resolveTrackingConfig();
      if (cfg.hc && typeof cfg.hc.postTracking === 'function') {
        try {
          return cfg.hc.postTracking(action, chapterId, storyId, extra || {}, !!useBeacon);
        } catch (_e) {
          /* fall back to direct fetch */
        }
      }
      if (!cfg.ajaxUrl || !cfg.nonce) return Promise.resolve(null);
      var sid = getSessionId(storyId);
      var body = new FormData();
      body.append('action', action);
      body.append('nonce', cfg.nonce);
      body.append('chapter_id', String(chapterId));
      body.append('story_id', String(storyId));
      body.append('session_id', sid);
      Object.keys(extra || {}).forEach(function (k) {
        if (k === 'session_id') return;
        body.append(k, String(extra[k]));
      });
      if (useBeacon && typeof navigator !== 'undefined' && typeof navigator.sendBeacon === 'function') {
        try {
          if (navigator.sendBeacon(cfg.ajaxUrl, body)) return Promise.resolve(null);
        } catch (_bErr) {
          /* fall through to fetch */
        }
      }
      return fetch(cfg.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        body: body,
        keepalive: true
      })
        .then(function (r) { return r.json(); })
        .catch(function () { return null; });
    }

    function trackOpen(chapterId, storyId) {
      chapterId = Number(chapterId || 0) || 0;
      storyId = Number(storyId || 0) || 0;
      if (!chapterId || !storyId || openedChapters.has(chapterId)) return;
      if (document.prerendering) {
        document.addEventListener('prerenderingchange', function () {
          trackOpen(chapterId, storyId);
        }, { once: true });
        return;
      }
      openedChapters.add(chapterId);
      postEvent('hw_track_chapter_open', chapterId, storyId, {}, false);
    }

    function trackComplete(chapterId, storyId) {
      chapterId = Number(chapterId || 0) || 0;
      storyId = Number(storyId || 0) || 0;
      if (!chapterId || !storyId || completedChapters.has(chapterId)) return;
      completedChapters.add(chapterId);
      postEvent('hw_complete_chapter', chapterId, storyId, {}, false);
    }

    function checkMilestones(chapterId, storyId, sectionPct) {
      chapterId = Number(chapterId || 0) || 0;
      storyId = Number(storyId || 0) || 0;
      if (!chapterId || !storyId || document.hidden) return;
      var pct = Number(sectionPct || 0);
      if (!isFinite(pct) || pct < 0) return;
      recordDropoffProgress(chapterId, storyId, pct);
      if (pct <= 0) return;
      var key = String(chapterId);
      if (!milestonesSent[key]) {
        milestonesSent[key] = { 25: false, 50: false, 75: false, 90: false };
      }
      var sent = milestonesSent[key];
      [25, 50, 75, 90].forEach(function (m) {
        if (sent[m] || pct < m) return;
        sent[m] = true;
        postEvent('hw_track_scroll_milestone', chapterId, storyId, { milestone: m }, false);
        if (m === 90) {
          trackComplete(chapterId, storyId);
        }
      });
    }

    function flushTime(force, targetChapterId, targetStoryId) {
      var cid = Number(targetChapterId || dwell.chapterId || state.activeChapterId || 0) || 0;
      var sid = Number(targetStoryId || dwell.storyId || 0) || 0;
      if (!cid || !sid || dwell.pendingSeconds <= 0) return;
      if (!force && (dwell.flushInFlight || document.hidden)) return;
      var send = Math.min(MAX_PING_SECONDS, Math.max(1, Math.round(dwell.pendingSeconds)));
      dwell.pendingSeconds = 0;
      dwell.flushInFlight = true;
      var p = postEvent('hw_track_chapter_time', cid, sid, { seconds: send }, !!force);
      if (p && typeof p.then === 'function') {
        p.then(function () { dwell.flushInFlight = false; }, function () { dwell.flushInFlight = false; });
      } else {
        dwell.flushInFlight = false;
      }
    }

    function onChapterActivated(chapterId, storyId, isIdle) {
      chapterId = Number(chapterId || 0) || 0;
      storyId = Number(storyId || 0) || 0;
      if (!chapterId || !storyId || isIdle) return;
      if (dwell.chapterId && dwell.chapterId !== chapterId) {
        if (dwell.pendingSeconds > 0) {
          flushTime(true, dwell.chapterId, dwell.storyId || storyId);
        }
        flushDropoff(dwell.chapterId, dwell.storyId || storyId);
      }
      dwell.chapterId = chapterId;
      dwell.storyId = storyId;
      ensureDropoffEntry(chapterId, storyId);
      trackOpen(chapterId, storyId);
    }

    function startDwellLoop(root, storyId) {
      if (dwell.timerStarted) return;
      dwell.timerStarted = true;
      dwell.storyId = Number(storyId || 0) || 0;
      window.setInterval(function () {
        if (document.hidden || !document.hasFocus()) return;
        if (embedIdle(root)) return;
        var activeId = Number(state.activeChapterId || 0) || 0;
        var sid = Number(root.getAttribute('data-hw-story-id') || storyId || 0) || 0;
        if (!activeId || !sid) return;
        if (dwell.chapterId && dwell.chapterId !== activeId && dwell.pendingSeconds > 0) {
          flushTime(true, dwell.chapterId, dwell.storyId || sid);
        }
        dwell.chapterId = activeId;
        dwell.storyId = sid;
        dwell.pendingSeconds += 5;
        if (dwell.pendingSeconds >= FLUSH_INTERVAL_SEC) {
          flushTime(false, activeId, sid);
        }
      }, 5000);
      document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
          flushTime(true);
          flushDropoff();
        }
      });
      window.addEventListener('pagehide', function () {
        flushTime(true);
        flushDropoff();
      });
    }

    return {
      trackOpen: trackOpen,
      trackComplete: trackComplete,
      checkMilestones: checkMilestones,
      flushTime: flushTime,
      flushDropoff: flushDropoff,
      onChapterActivated: onChapterActivated,
      startDwellLoop: startDwellLoop
    };
  })();

  function restoreVirtualizedSection(section, observer, adjustScrollIfAbove) {
    if (!section || section.getAttribute('data-hw-virtualized') !== '1') return false;
    var cid = Number(section.getAttribute('data-chapter-id') || 0) || 0;
    if (!cid || !virtualizedSections.has(cid)) {
      section.style.minHeight = '';
      section.removeAttribute('data-hw-virtualized');
      return false;
    }
    var beforeHeight = section.offsetHeight || 0;
    var rectBefore = section.getBoundingClientRect();
    section.innerHTML = virtualizedSections.get(cid);
    virtualizedSections.delete(cid);
    section.style.minHeight = '';
    section.removeAttribute('data-hw-virtualized');
    if (adjustScrollIfAbove && rectBefore.top < 0) {
      var afterHeight = section.offsetHeight || 0;
      var delta = afterHeight - beforeHeight;
      if (delta !== 0) {
        window.scrollBy(0, delta);
      }
    }
    if (observer && typeof observer.observe === 'function') {
      if (typeof observer.unobserve === 'function') {
        observer.unobserve(section);
      }
      observer.observe(section);
    }
    refreshLikeStateFromSection(section);
    var rootReader = section.closest(READER_ROOT_SEL);
    if (rootReader) {
      syncLikeUIForChapter(rootReader, section);
    }
    return true;
  }

  function collapseVirtualizedSection(section, adjustScrollIfAbove) {
    if (!section || section.getAttribute('data-hw-virtualized') === '1') return false;
    var cid = Number(section.getAttribute('data-chapter-id') || 0) || 0;
    if (!cid) return false;
    var beforeHeight = section.offsetHeight || Math.round(section.getBoundingClientRect().height || 0);
    var rectBefore = section.getBoundingClientRect();
    virtualizedSections.set(cid, section.innerHTML);
    section.style.minHeight = String(Math.max(1, Math.round(beforeHeight))) + 'px';
    section.setAttribute('data-hw-virtualized', '1');
    section.textContent = '';
    if (adjustScrollIfAbove && rectBefore.top < 0) {
      var afterHeight = section.offsetHeight || 0;
      var delta = afterHeight - beforeHeight;
      if (delta !== 0) {
        window.scrollBy(0, delta);
      }
    }
    return true;
  }

  function reconcileStreamVirtualization(stream, activeSection, observer) {
    if (!stream) return;
    var ordered = getChapters(stream);
    var loadedCount = Math.max(ordered.length, Object.keys(state.loadedChapters).length);
    if (loadedCount <= VIRTUALIZE_MAX_LOADED) {
      if (virtualizedSections.size > 0) {
        ordered.forEach(function (sec) {
          if (sec.getAttribute('data-hw-virtualized') === '1') {
            restoreVirtualizedSection(sec, observer, true);
          }
        });
      }
      return;
    }
    var activeIdx = -1;
    if (activeSection) {
      activeIdx = ordered.indexOf(activeSection);
    }
    if (activeIdx < 0 && state.activeChapterId) {
      for (var i = 0; i < ordered.length; i++) {
        if (Number(ordered[i].getAttribute('data-chapter-id') || 0) === state.activeChapterId) {
          activeIdx = i;
          break;
        }
      }
    }
    if (activeIdx < 0) return;
    var minIdx = Math.max(0, activeIdx - VIRTUALIZE_WINDOW_RADIUS);
    var maxIdx = Math.min(ordered.length - 1, activeIdx + VIRTUALIZE_WINDOW_RADIUS);
    for (var j = 0; j < ordered.length; j++) {
      var sec = ordered[j];
      var inWindow = j >= minIdx && j <= maxIdx;
      var isVirt = sec.getAttribute('data-hw-virtualized') === '1';
      if (inWindow && isVirt) {
        restoreVirtualizedSection(sec, observer, j < activeIdx);
      } else if (!inWindow && !isVirt) {
        collapseVirtualizedSection(sec, j < activeIdx);
      }
    }
  }

  /** Blocks duplicate vote POSTs per comment until the prior request settles. */
  var pendingCommentVotes = new Set();

  var VOTE_GLYPH_UP =
    '<span class="hw-icon hw-icon-arrow-up hw-review-votes__icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><path d="M12 19V5M5 12l7-7 7 7"/></svg></span>';
  var VOTE_GLYPH_DOWN =
    '<span class="hw-icon hw-icon-arrow-down hw-review-votes__icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><path d="M12 5v14M5 12l7 7 7-7"/></svg></span>';
  var CHEVRON_DOWN =
    '<span class="hw-icon hw-icon-chevron-down" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><path d="m6 10 6 6 6-6"/></svg></span>';
  var REPLY_GLYPH =
    '<span class="hw-icon hw-icon-reply" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><path d="M9 17H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-6l-5 4z"/></svg></span>';
  var MORE_GLYPH =
    '<span class="hw-icon hw-icon-more" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><circle cx="5" cy="12" r="1.35"/><circle cx="12" cy="12" r="1.35"/><circle cx="19" cy="12" r="1.35"/></svg></span>';
  var FLAG_GLYPH =
    '<span class="hw-icon hw-icon-flag" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><path d="M6 21V4"/><path d="M6 4c4-2 7 2 12 0v10c-5 2-8-2-12 0"/></svg></span>';
  var DELETE_GLYPH =
    '<span class="hw-icon hw-icon-delete" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 14h10l1-14"/><path d="M10 11v6M14 11v6"/></svg></span>';
  var ATTACH_GLYPH =
    '<span class="hw-icon hw-icon-attach" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><path d="m21 12-8.5 8.5a5 5 0 0 1-7-7L14 5a3.3 3.3 0 0 1 4.7 4.7L10.5 18a1.6 1.6 0 0 1-2.3-2.3L16 8"/></svg></span>';
  var EMOJI_GLYPH =
    '<span class="hw-icon hw-icon-emoji" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><circle cx="12" cy="12" r="8.5"/><path d="M8.5 14.5a4.5 4.5 0 0 0 7 0M9 10h.01M15 10h.01"/></svg></span>';
  var SEND_GLYPH =
    '<span class="hw-icon hw-icon-send" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><path d="M5 12h13M12 6l6 6-6 6"/></svg></span>';
  var NEXT_ARROW_GLYPH =
    '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
  var DISCUSSION_COMPOSE_MAX = 2000;

  function escapeHtml(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;');
  }

  function escapeAttr(value) {
    return escapeHtml(value).replace(/"/g, '&quot;');
  }

  function notifyDiscussion(message, tone) {
    if (typeof window.hwToast === 'function') {
      window.hwToast(message, { tone: tone || 'err' });
      return;
    }
    // eslint-disable-next-line no-console
    console.warn('[HW Discussion]', message);
  }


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
  var WIDTH_PRESET_DEFAULT = 'comfortable';

  /** Reading width: named presets (center column tracks --hw-reader-width). */
  var READER_WIDTH_MIN = 520;
  var READER_WIDTH_MAX = 1400;
  var READER_WIDTH_DEFAULT = 820;
  var READER_WIDTH_STEP = 100;
  var READER_WIDTH_PRESETS = {
    narrow: 640,
    comfortable: 820,
    wide: 1200
  };

  /** Typography scale: incremental steps. */
  var READER_FONT_MIN = 0.75;
  var READER_FONT_MAX = 1.65;
  var READER_FONT_STEP = 0.1;
  var READER_FONT_DEFAULT = 1;

  /** Line height: compact / default / spacious presets (larger steps). */
  var READER_LH_MIN = 1.15;
  var READER_LH_MAX = 2.4;
  var READER_LH_DEFAULT = 1.75;
  var READER_LH_STEP = 0.2;
  var READER_LH_PRESETS = {
    decrease: 1.2,
    default: 1.75,
    increase: 2.25
  };

  function discreteReaderWidthsList() {
    var out = [];
    var w;
    for (w = READER_WIDTH_MIN; w <= READER_WIDTH_MAX; w += READER_WIDTH_STEP) {
      out.push(w);
    }
    /* Named presets must snap exactly (not nearest 80px neighbor). */
    Object.keys(READER_WIDTH_PRESETS).forEach(function (key) {
      var px = READER_WIDTH_PRESETS[key];
      if (out.indexOf(px) === -1) out.push(px);
    });
    if (out.indexOf(READER_WIDTH_DEFAULT) === -1) {
      out.push(READER_WIDTH_DEFAULT);
    }
    out.sort(function (a, b) {
      return a - b;
    });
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

  function stepReaderFontScale(current, delta) {
    var n = Math.round((Number(current) + delta * READER_FONT_STEP) * 100) / 100;
    if (!isFinite(n)) n = READER_FONT_DEFAULT;
    return Math.max(READER_FONT_MIN, Math.min(READER_FONT_MAX, n));
  }

  function widthStepForPresetButton(preset, currentWidth) {
    var p = String(preset || '');
    if (READER_WIDTH_PRESETS[p]) {
      return snapReaderWidth(READER_WIDTH_PRESETS[p]);
    }
    /* Focus chrome ± may still pass decrease/increase semantics via aliases */
    if (p === 'narrow') return snapReaderWidth(READER_WIDTH_PRESETS.narrow);
    if (p === 'wide') return snapReaderWidth(READER_WIDTH_PRESETS.wide);
    return snapReaderWidth(currentWidth > 0 ? currentWidth : READER_WIDTH_DEFAULT);
  }

  function widthPresetForPx(widthPx) {
    var w = snapReaderWidth(widthPx);
    if (w <= (READER_WIDTH_PRESETS.narrow + READER_WIDTH_PRESETS.comfortable) / 2) return 'narrow';
    if (w >= (READER_WIDTH_PRESETS.comfortable + READER_WIDTH_PRESETS.wide) / 2) return 'wide';
    return 'comfortable';
  }

  function clampPct(v) {
    var n = Number(v);
    if (!isFinite(n)) return 0;
    return Math.max(0, Math.min(100, n));
  }

  function labelText(pct) {
    var cfg = window.HearthWriteChapterReader || {};
    var tail = typeof cfg.afterNumber === 'string' ? cfg.afterNumber : 'through chapter';
    return window.HWProgress.text(pct) + ' ' + tail;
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

  function normalizeReaderTheme(cls) {
    return READER_THEMES.indexOf(cls) !== -1 ? cls : READER_THEME_DEFAULT;
  }

  function readReaderTheme() {
    try {
      return normalizeReaderTheme(String(window.localStorage.getItem(READER_THEME_KEY) || ''));
    } catch (_e) {
      return READER_THEME_DEFAULT;
    }
  }

  function writeReaderTheme(cls) {
    try {
      window.localStorage.setItem(READER_THEME_KEY, cls || READER_THEME_DEFAULT);
    } catch (_e) {
      // ignore storage failure
    }
  }

  function syncSiteSchemeChrome(scheme) {
    var html = document.documentElement;
    var pack = html.getAttribute('data-hw-theme') || 'ember';
    if (pack === 'cinder') pack = 'ember';
    var mode = scheme === 'light' ? 'light' : 'dark';
    html.setAttribute('data-hw-theme', pack);
    html.setAttribute('data-hw-scheme', mode);
    html.setAttribute('data-hw-palette', mode);
    html.setAttribute('data-theme', mode);
    var themeMode = document.querySelector('[data-hw-theme-mode]');
    if (!themeMode) return;
    var dark = mode !== 'light';
    themeMode.setAttribute('aria-checked', dark ? 'true' : 'false');
    themeMode.setAttribute(
      'aria-label',
      dark ? 'Dark mode on. Switch to light.' : 'Light mode on. Switch to dark.'
    );
    var sr = themeMode.querySelector('.screen-reader-text');
    if (sr) sr.textContent = dark ? 'Dark' : 'Light';
  }

  /** Ember and Dark sit on the dark clay scheme; Light and Sepia on the light one. */
  function applyReaderTheme(root, themeClass, opts) {
    if (!root) root = document.querySelector(READER_ROOT_SEL);
    if (!root) return;
    opts = opts || {};
    themeClass = normalizeReaderTheme(themeClass);
    READER_THEMES.forEach(function (cls) {
      root.classList.remove(cls);
    });
    root.classList.add(themeClass);
    writeReaderTheme(themeClass);
    var slug = themeClass.replace('hw-reader-theme-', '');
    var isLight = slug === 'light' || slug === 'sepia';
    document.documentElement.setAttribute('data-hw-reader-scheme', slug);
    syncReaderThemeButtons(root);
    if (!opts.fromSite) {
      syncSiteSchemeChrome(isLight ? 'light' : 'dark');
    }
  }

  function setThemeFromSiteScheme(scheme) {
    var root = document.querySelector(READER_ROOT_SEL);
    if (!root || isEmbedded(root)) return;
    var current = readReaderTheme();
    var currentLight = current === 'hw-reader-theme-light' || current === 'hw-reader-theme-sepia';
    if (scheme === 'light') {
      applyReaderTheme(root, currentLight ? current : 'hw-reader-theme-light', { fromSite: true });
    } else {
      applyReaderTheme(root, currentLight ? READER_THEME_DEFAULT : current, { fromSite: true });
    }
  }

  function syncReaderThemeButtons(root) {
    if (!root) return;
    var current = readReaderTheme();
    root.querySelectorAll('[data-hw-reader-theme]').forEach(function (btn) {
      var cls = String(btn.getAttribute('data-hw-reader-theme') || '');
      var active = cls === current;
      btn.classList.toggle('is-selected', active);
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
  }

  window.HearthWriteChapterReader = Object.assign(window.HearthWriteChapterReader || {}, {
    setThemeFromSiteScheme: setThemeFromSiteScheme,
    applyReaderTheme: applyReaderTheme,
    readReaderTheme: readReaderTheme
  });

  function readWidthPreset() {
    return WIDTH_PRESET_DEFAULT;
  }

  function applyReaderWidth(root, vals, presetHint) {
    vals.width = snapReaderWidth(vals.width);
    if (presetHint) {
      window.localStorage.setItem(STORAGE_KEYS.widthPreset, String(presetHint));
    }
    applyReaderVars(root, vals);
    saveToolSettings(vals);
    syncWidthButtonHints(root, vals.width);
    syncToolButtonState(root, vals);
  }

  function syncWidthButtonHints(root, widthPx) {
    var w = snapReaderWidth(widthPx);
    var activePreset = widthPresetForPx(w);
    root.querySelectorAll('[data-hw-reader-width-preset]').forEach(function (btn) {
      var mode = String(btn.getAttribute('data-hw-reader-width-preset') || '');
      var active = mode === activePreset;
      btn.classList.toggle('is-active', active);
      btn.classList.toggle('is-selected', active);
      btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
  }

  function applyDistractionMode(root, on, toolSettings) {
    document.body.classList.toggle('hw-distraction-free', !!on);
    root.classList.toggle('hw-reader--focus-mode', !!on);
    root.querySelectorAll('[data-hw-distraction-toggle]').forEach(function (btn) {
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    if (toolSettings) applyReaderWidth(root, toolSettings, null);
  }

  function initDistractionMode(root, toolSettings) {
    applyDistractionMode(root, readDistraction(), toolSettings);
    applyReaderTheme(root, readReaderTheme());
  }

  /** Reader UI session ends after this idle gap away from the chapter page. */
  var READER_SESSION_IDLE_MS = 5 * 60 * 1000;

  function initSessionTimeSpent(root) {
    var el = root.querySelector('[data-hw-time-spent]');
    if (!el) return;
    var storyId = String(root.getAttribute('data-hw-story-id') || 'default');
    var keyStart = 'hw:readerSessionStart:' + storyId;
    var keyActive = 'hw:readerSessionLastActive:' + storyId;
    var start = Date.now();

    function store(key, value) {
      try {
        window.sessionStorage.setItem(key, String(value));
      } catch (_e) {
        // ignore
      }
    }

    function readNum(key) {
      try {
        return Number(window.sessionStorage.getItem(key) || 0) || 0;
      } catch (_e) {
        return 0;
      }
    }

    function ensureSession(forceNew) {
      var now = Date.now();
      var last = readNum(keyActive);
      var existing = readNum(keyStart);
      if (forceNew || !existing || !last || now - last > READER_SESSION_IDLE_MS) {
        start = now;
        store(keyStart, start);
      } else {
        start = existing;
      }
      store(keyActive, now);
      return start;
    }

    function markActive() {
      var now = Date.now();
      var last = readNum(keyActive);
      if (last && now - last > READER_SESSION_IDLE_MS) {
        start = now;
        store(keyStart, start);
      }
      store(keyActive, now);
    }

    start = ensureSession(false);

    function tick() {
      if (document.visibilityState === 'hidden') return;
      markActive();
      var mins = Math.max(0, Math.floor((Date.now() - start) / 60000));
      el.textContent = mins < 1 ? 'Just started this session' : mins + ' min this session';
    }

    function onLeave() {
      store(keyActive, Date.now());
    }

    tick();
    window.setInterval(tick, 15000);
    window.addEventListener('pagehide', onLeave);
    window.addEventListener('beforeunload', onLeave);
    document.addEventListener('visibilitychange', function () {
      if (document.visibilityState === 'hidden') onLeave();
      else {
        start = ensureSession(false);
        tick();
      }
    });
  }

  function getSectionByChapterId(stream, chapterId) {
    return stream.querySelector('[data-hw-stream-chapter][data-chapter-id="' + String(chapterId) + '"]');
  }

  function sectionProgressPct(section) {
    return clampPct(getChapterProgress(section) * 100);
  }

  function meaningfulScrollChapter(section) {
    var article = section.querySelector('[data-hw-reader-article], .hw-reader-chapter-body, .hw-chapter-body');
    if (!article) return false;
    var winH = window.innerHeight || 1;
    var ah = article.scrollHeight || article.getBoundingClientRect().height || 0;
    return ah > winH * 0.55;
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
    var activeLink = null;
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
        activeLink = item;
        var li = item.closest('.hw-chapter-sidebar__toc-item');
        if (li) {
          li.classList.add('is-active', 'is-current');
          li.classList.remove('is-completed');
          var status = ensureTocStatus(item);
          if (status) status.textContent = 'Current';
        }
      }
    });
    var storyId = Number(root.getAttribute('data-hw-story-id') || 0) || 0;
    updateTocCompletedStates(root, storyId, id);
    if (activeLink) {
      try {
        var list = activeLink.closest('.hw-chapter-sidebar__toc-list');
        if (list && typeof activeLink.scrollIntoView === 'function') {
          var linkRect = activeLink.getBoundingClientRect();
          var listRect = list.getBoundingClientRect();
          if (linkRect.top < listRect.top || linkRect.bottom > listRect.bottom) {
            activeLink.scrollIntoView({ block: 'nearest', inline: 'nearest' });
          }
        }
      } catch (_e) {
        /* ignore */
      }
    }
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
    if (!chapters || !chapters.length) return null;
    /*
     * Pure scrollspy: current chapter = last chapter whose title crossed the
     * reading line (mid-viewport). Auto-append must NOT change active chapter —
     * the user scrolls into the next chapter. Scroll back past a prior title and
     * it becomes current again. No discussion-panel dependency.
     */
    var line = getReadingLineY();
    var active = chapters[0];
    var i;
    for (i = 0; i < chapters.length; i++) {
      if (getChapterStartTop(chapters[i]) <= line) {
        active = chapters[i];
      }
    }
    return active;
  }

  /** Top edge used to decide when a chapter becomes current (title, else article, else section). */
  function getChapterStartTop(chapter) {
    if (!chapter) return 0;
    var el =
      chapter.querySelector('.hw-chapter-main__title') ||
      chapter.querySelector('.hw-chapter-main__kicker') ||
      chapter.querySelector('[data-hw-reader-article]') ||
      chapter.querySelector('.hw-chapter-body, .hw-reader-chapter-body') ||
      chapter;
    return el.getBoundingClientRect().top;
  }

  /** Rect used for in-chapter progress (article body only — excludes discussion). */
  function getChapterSenseRect(chapter) {
    if (!chapter) return { top: 0, bottom: 0, height: 0 };
    var sense =
      chapter.querySelector('[data-hw-reader-article]') ||
      chapter.querySelector('.hw-chapter-body, .hw-reader-chapter-body') ||
      chapter.querySelector('.hw-chapter-main__title') ||
      chapter;
    return sense.getBoundingClientRect();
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

  function getDocumentScrollY() {
    return (
      window.scrollY ||
      window.pageYOffset ||
      (document.documentElement && document.documentElement.scrollTop) ||
      (document.body && document.body.scrollTop) ||
      0
    );
  }

  function getReadingLineY() {
    /* Mid-screen: chapter is "in main view" when its title has crossed this line. */
    return (window.innerHeight || 0) * 0.5;
  }

  function getFinishLineY() {
    /*
     * Where a chapter counts as finished. Near the bottom of the viewport so
     * short chapters complete without opening discussion to create fake height.
     */
    return (window.innerHeight || 0) * 0.88;
  }

  function isNearDocumentEnd() {
    var vh = window.innerHeight || 1;
    var max = Math.max(
      0,
      (document.documentElement.scrollHeight || 0) - vh
    );
    return getDocumentScrollY() >= max - 12;
  }

  function getReaderViewHeight() {
    return window.innerHeight || document.documentElement.clientHeight || 1;
  }

  function scrollElementIntoReaderView(el, behavior) {
    if (!el || typeof el.scrollIntoView !== 'function') return;
    el.scrollIntoView({ behavior: behavior || 'smooth', block: 'start' });
  }

  /**
   * How far through this chapter's article (0–1).
   * Completes when the article bottom reaches the finish line (lower viewport),
   * not the mid-screen reading line — that mid-line was unreachable at page end
   * unless discussion was opened to add scroll height.
   */
  function getChapterProgress(chapter) {
    if (!chapter) return 0;
    var article =
      chapter.querySelector('[data-hw-reader-article]') ||
      chapter.querySelector('.hw-chapter-body, .hw-reader-chapter-body') ||
      chapter;
    var rect = article.getBoundingClientRect();
    var vh = getReaderViewHeight();
    var finish = getFinishLineY();
    var height = Math.max(article.scrollHeight || rect.height || 0, 1);

    if (getDocumentScrollY() <= 2 && rect.top >= -4) return 0;
    if (rect.bottom <= finish) return 1;
    if (rect.top >= finish) return 0;

    /* Can't scroll further and this article is on screen → treat as finished. */
    if (isNearDocumentEnd() && rect.top < vh && rect.bottom > 0) return 1;

    var span = Math.max(1, height - Math.min(vh * 0.12, height * 0.1));
    return Math.max(0, Math.min(1, (finish - rect.top) / span));
  }

  function getCurrentActiveChapter(stream) {
    if (!stream) return null;
    collectReaderChapters(stream);
    return (
      getChapterAtViewportCenter(chapters) ||
      (state.activeChapterId && state.loadedChapters[state.activeChapterId]) ||
      stream.querySelector('.hw-reader-chapter[data-chapter-id]') ||
      null
    );
  }

  function resolveActiveChapterSection(stream) {
    collectReaderChapters(stream);
    return (
      getChapterAtViewportCenter(chapters) ||
      (state.activeChapterId ? state.loadedChapters[state.activeChapterId] : null) ||
      null
    );
  }

  function updateAllReaderProgress(root, stream) {
    if (!root || !stream) return;
    var chapter = resolveActiveChapterSection(stream);
    if (!chapter) return;
    var chapterProgress = getChapterProgress(chapter);
    updateReaderProgressUI(root, chapter, chapterProgress);
  }

  var chapterLikeState = new Map();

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
    /* Story page embed: until reading starts the bar shows the band's book %. */
    if (embedIdle(root)) return;
    var stream = root.querySelector('[data-hw-reader-stream]');
    if (!stream) return;
    var total = getReaderTotalChapters(root, stream);
    var ord = Math.max(1, Number(activeChapter.getAttribute('data-chapter-index') || 1) || 1);
    var safeFraction = Math.max(0, Math.min(1, Number(chapterProgressFraction) || 0));
    var bookProgress = (((ord - 1) + safeFraction) / total) * 100;
    var chapterPercent = safeFraction * 100;
    // Displayed numbers use the shared rule (JS/HearthWriteProgress.js, floor); fills keep the exact width.
    var bookText = window.HWProgress.text(bookProgress);
    var chapterText = window.HWProgress.text(chapterPercent);

    root.querySelectorAll(
      '[data-reader-book-progress-fill], .hw-reader-book-progress-fill, .hw-reader-sidebar-progress-fill, [data-hw-book-progress-fill]'
    ).forEach(function (el) {
      el.style.width = String(bookProgress) + '%';
      if (el.getAttribute('role') === 'progressbar' || el.hasAttribute('aria-valuenow')) {
        el.setAttribute('aria-valuenow', String(window.HWProgress.pct(bookProgress)));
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
    root.querySelectorAll('[data-hw-rd-top-ch]').forEach(function (el) {
      el.textContent = 'Chapter ' + ord + ' of ' + total;
    });
    root.querySelectorAll('[data-hw-chapter-progress-label]').forEach(function (el) {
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

  function syncSidebarChapterChrome(root, chapterSection) {
    if (!root || !chapterSection) return;
    var chapterId = String(chapterSection.getAttribute('data-chapter-id') || '');
    var tocLink = chapterId
      ? root.querySelector('[data-hw-toc-link][data-chapter-id="' + chapterId + '"]')
      : null;
    var structure = tocLink ? tocLink.querySelector('.hw-toc-item__structure') : null;
    var vol = root.querySelector('.hw-chapter-sidebar__vol');
    if (vol && structure && String(structure.textContent || '').trim()) {
      vol.textContent = String(structure.textContent || '').trim();
    }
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

  function updateActiveChapter(chapterSection, root) {
    if (!chapterSection) return;
    var chapterId = Number(chapterSection.getAttribute('data-chapter-id') || 0) || 0;
    var chapterIndex = Math.max(1, Number(chapterSection.getAttribute('data-chapter-index') || 1) || 1);
    if (!chapterId) return;
    state.activeChapterId = chapterId;
    updateTocHighlight(chapterId, root);
    syncSidebarChapterChrome(root, chapterSection);
    setFooterTargets(chapterSection, root);

    var streamEl = root.querySelector('[data-hw-reader-stream]');
    var sid = Number(root.getAttribute('data-hw-story-id') || 0) || 0;
    var embedQuiet = embedIdle(root);
    if (chapterSection.getAttribute('data-hw-virtualized') === '1') {
      restoreVirtualizedSection(chapterSection, root._hwStreamObserver, false);
    }
    if (streamEl) {
      reconcileStreamVirtualization(streamEl, chapterSection, root._hwStreamObserver);
    }
    streamTracker.onChapterActivated(chapterId, sid, embedQuiet);
    updateReadingProgress(chapterSection, streamEl, sid);
    updateAllReaderProgress(root, streamEl);
    syncLikeUIForChapter(root, chapterSection);

    var permalink = chapterSection.getAttribute('data-chapter-url') || chapterSection.getAttribute('data-permalink') || '';
    if (permalink && !embedQuiet) {
      try {
        var next = new URL(permalink, window.location.origin);
        var curPath = window.location.pathname + window.location.search + window.location.hash;
        var nextPath = next.pathname + next.search + next.hash;
        if (curPath !== nextPath) {
          history.replaceState({ chapterId: chapterId }, '', nextPath);
        }
      } catch (_err) {
        /* ignore invalid permalink */
      }
    }
    root.setAttribute('data-hw-active-chapter-id', String(chapterId));
    window.HearthWriteChapterReader.activeChapterId = chapterId;
    var titleEl = chapterSection.querySelector('.hw-chapter-main__title');
    if (titleEl && titleEl.textContent && !embedQuiet) document.title = titleEl.textContent + ' | Hearthwrite';
  }

  function setActiveChapter(chapter, root) {
    if (!chapter) return false;
    var chapterId = String(chapter.getAttribute('data-chapter-id') || '');
    var chapterUrl = String(chapter.getAttribute('data-chapter-url') || chapter.getAttribute('data-permalink') || '');
    if (!chapterId) return false;
    var idNum = Number(chapterId) || 0;
    if (!idNum) return false;
    if (chapterUrl && !embedIdle(root)) {
      try {
        var nextUrl = new URL(chapterUrl, window.location.origin);
        if (window.location.href !== nextUrl.href) {
          history.replaceState({ chapterId: chapterId }, '', nextUrl.pathname + nextUrl.search + nextUrl.hash);
        }
      } catch (_err) {
        console.log('[HW Reader] replaceState skipped invalid URL', chapterUrl);
      }
    } else if (!chapterUrl) {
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
    autoToggle.setAttribute('aria-pressed', state.autoAdvanceEnabled ? 'true' : 'false');
    autoToggle.setAttribute('aria-checked', state.autoAdvanceEnabled ? 'true' : 'false');
    /* The Next chapter card is hidden by CSS while auto-advance is on. */
    var autoState = state.autoAdvanceEnabled ? 'on' : 'off';
    root.setAttribute('data-autoadvance', autoState);
    document.documentElement.setAttribute('data-hw-autoadvance', autoState);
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

  function makeDiscussionHtml(payload, cfg) {
    var commentCount = String(payload.comment_count || 0);
    var discussionLabel = String(cfg.discussionLabel || 'Discussion');
    var icons = (cfg && cfg.icons) || {};
    var iconComment = String(icons.comment || '💬');
    var chapterId = String(payload.chapter_id || 0);
    var composeId = 'hw-discussion-compose-' + chapterId;
    return (
      '<section class="hw-reader-discussion hw-reader-discussion--hearth" data-reader-discussion data-chapter-id="' + chapterId + '">' +
      '  <div class="hw-discussion-header">' +
      '    <button type="button" class="hw-discussion-toggle" data-discussion-toggle aria-expanded="false">' +
      '      <span class="hw-discussion-title-wrap">' +
      '        <span class="hw-discussion-icon" aria-hidden="true">' + iconComment + '</span>' +
      '        <strong>' + discussionLabel + '</strong>' +
      '        <span class="hw-discussion-count" data-discussion-count>' + commentCount + '</span>' +
      '      </span>' +
      '    </button>' +
      '    <button type="button" class="hw-discussion-chevron-toggle" data-discussion-toggle aria-expanded="false" aria-label="Show or hide discussion">' +
      '      <span class="hw-discussion-chevron" aria-hidden="true">' + CHEVRON_DOWN + '</span>' +
      '    </button>' +
      '  </div>' +
      '  <div class="hw-discussion-panel" data-discussion-panel hidden>' +
      '    <form class="hw-discussion-form hw-discussion-composer" data-discussion-form data-compose-max="' + DISCUSSION_COMPOSE_MAX + '">' +
      '      <label class="screen-reader-text" for="' + composeId + '">Write a comment</label>' +
      '      <textarea id="' + composeId + '" name="comment" rows="1" maxlength="' + DISCUSSION_COMPOSE_MAX + '" data-discussion-compose placeholder="Write a message…"></textarea>' +
      '      <div class="hw-discussion-composer__bar">' +
      '        <button type="button" class="hw-discussion-composer__ibtn" data-discussion-attach disabled aria-disabled="true" title="Attachments coming soon" aria-label="Attach">' + ATTACH_GLYPH + '</button>' +
      '        <button type="button" class="hw-discussion-composer__ibtn" data-discussion-emoji aria-label="Insert emoji">' + EMOJI_GLYPH + '</button>' +
      '        <button type="button" class="hw-discussion-composer__ibtn" data-discussion-spoiler title="Wrap spoiler ||text||" aria-label="Insert spoiler tag"><span class="hw-icon hw-icon-spoiler" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3l18 18"/><path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A10.6 10.6 0 0 1 12 5c5.2 0 9.3 3.6 10.5 7-0.5 1.4-1.4 2.8-2.6 3.9"/><path d="M6.2 6.3C4.3 7.6 2.9 9.6 2 12c1.2 3.4 5.3 7 10.5 7 1.8 0 3.5-0.4 5-1.2"/></svg></span></button>' +
      '        <span class="hw-discussion-composer__sp" aria-hidden="true"></span>' +
      '        <span class="hw-discussion-composer__count" data-discussion-char-count>0 / ' + DISCUSSION_COMPOSE_MAX + '</span>' +
      '        <button type="submit" class="hw-discussion-composer__send" aria-label="Send comment" disabled>' + SEND_GLYPH + '</button>' +
      '      </div>' +
      '    </form>' +
      '    <div class="hw-discussion-toolbar">' +
      '      <p class="hw-discussion-toolbar__hint">Chapter thread</p>' +
      '      <label class="hw-discussion-sort">' +
      '        <span class="hw-discussion-sort-label">Sort</span>' +
      '        <span class="hw-discussion-sort-shell">' +
      '          <select data-discussion-sort>' +
      '            <option value="newest">Newest</option>' +
      '            <option value="top">Top</option>' +
      '            <option value="oldest">Oldest</option>' +
      '          </select>' +
      '          <span class="hw-discussion-sort-arrow" aria-hidden="true">' + CHEVRON_DOWN + '</span>' +
      '        </span>' +
      '      </label>' +
      '    </div>' +
      '    <div class="hw-discussion-comments" data-discussion-comments>' +
      '      <div class="hw-chapter-discussion-empty">No comments yet.</div>' +
      '    </div>' +
      '  </div>' +
      '</section>'
    );
  }

  function ensureSectionDiscussion(section, cfg) {
    if (!section) return;
    if (section.querySelector('[data-reader-discussion]')) return;
    var legacyTab = section.querySelector('[data-hw-discussion-tab]');
    if (legacyTab) legacyTab.remove();
    var payload = {
      chapter_id: Number(section.getAttribute('data-chapter-id') || 0) || 0,
      comment_count: Number(section.getAttribute('data-comment-count') || 0) || 0
    };
    var wrap = document.createElement('div');
    wrap.innerHTML = makeDiscussionHtml(payload, cfg);
    var disc = wrap.firstElementChild;
    if (!disc) return;
    var sentinel = section.querySelector('[data-hw-chapter-sentinel]');
    if (sentinel) section.insertBefore(disc, sentinel);
    else section.appendChild(disc);
  }

  function tocTitleFor(payload, chapterId) {
    var items = Array.isArray(payload.toc_items) ? payload.toc_items : [];
    for (var i = 0; i < items.length; i++) {
      if (Number(items[i].chapter_id || 0) === chapterId) return String(items[i].title || '');
    }
    return '';
  }

  function makeNextCardHtml(payload) {
    var nextId = Number(payload.next_chapter_id || 0) || 0;
    var nextUrl = String(payload.next_permalink || '');
    if (!nextId || !nextUrl) {
      return payload.caught_up_html ? String(payload.caught_up_html) : '';
    }
    var title = tocTitleFor(payload, nextId);
    return (
      '<a class="hw-rd-next" data-hw-rd-next data-hw-stream-continue data-next-chapter-id="' + nextId + '" href="' + escapeAttr(nextUrl) + '">' +
      '<span class="hw-rd-next__k">Next chapter</span>' +
      '<span class="hw-rd-next__t" data-hw-rd-next-title>' + escapeHtml(title) + '</span>' +
      '<span class="hw-rd-next__go" aria-hidden="true">' + NEXT_ARROW_GLYPH + '</span>' +
      '</a>'
    );
  }

  function resolveReaderKitDividerHtml(payload, readerRoot) {
    if (payload && payload.reader_kit && payload.reader_kit.active && payload.reader_kit.divider_html) {
      return String(payload.reader_kit.divider_html);
    }
    if (readerRoot) {
      var tpl = readerRoot.querySelector('template[data-hw-rk-divider]');
      if (tpl && tpl.innerHTML && tpl.innerHTML.trim()) return tpl.innerHTML.trim();
      var existing = readerRoot.querySelector('.hw-rd-kit-divider');
      if (existing) return existing.outerHTML;
    }
    return '';
  }

  function makeSectionHtml(payload, cfg) {
    var chapterNo = String(payload.current_chapter_index || payload.chapter_number || 1);
    var readTime = String(payload.read_time || 1);
    var publishDate = String(payload.publish_date || '');
    var wordCount = Number(payload.word_count || 0) || 0;
    var likeCount = String(payload.like_count || 0);
    var likedOn = !!payload.liked;
    var commentCount = String(payload.comment_count || 0);
    var icons = (cfg && cfg.icons) || {};
    var iconHeart = String(icons.heart || '♡');
    var iconComment = String(icons.comment || '💬');
    var readerRoot = document.querySelector(READER_ROOT_SEL);
    var storyTitle = readerRoot ? String(readerRoot.getAttribute('data-hw-story-title') || '') : '';
    var rkDivider = resolveReaderKitDividerHtml(payload, readerRoot);
    return (
      '<header class="hw-rd-head">' +
      '<p class="hw-chapter-main__kicker hw-rd-kicker" data-hw-rd-kicker-story="' + escapeAttr(storyTitle) + '"></p>' +
      '<h1 class="hw-chapter-main__title hw-rd-title"></h1>' +
      '<p class="hw-chapter-main__meta hw-rd-meta">' +
      (wordCount > 0 ? '<span>' + wordCount.toLocaleString() + ' words</span>' : '') +
      '<span>' + readTime + ' min read</span>' +
      '<span>' + escapeHtml(publishDate) + '</span>' +
      '</p>' +
      '</header>' +
      (rkDivider ? '<div class="hw-rd-divider-slot hw-rd-divider-slot--head">' + rkDivider + '</div>' : '') +
      (payload.chapter_top_ad_html ? String(payload.chapter_top_ad_html) : '') +
      (payload.pre_note_html ? String(payload.pre_note_html) : '') +
      '<article class="hw-reader-chapter-body hw-chapter-body hw-reader-content" data-hw-reader-article></article>' +
      (payload.post_note_html ? String(payload.post_note_html) : '') +
      (payload.poll_html ? String(payload.poll_html) : '') +
      (rkDivider ? '<div class="hw-rd-divider-slot hw-rd-divider-slot--end">' + rkDivider + '</div>' : '') +
      '<div class="hw-chapter-end-actions hw-rd-foot">' +
      '  <span class="hw-chapter-main__meta-like-wrap">' +
      '    <button type="button" class="hw-chapter-main__meta-like hw-chapter-like-button' + (likedOn ? ' is-active' : '') + '" data-chapter-like-button data-chapter-id="' + String(payload.chapter_id || 0) + '" aria-pressed="' + (likedOn ? 'true' : 'false') + '" title="Like chapter" aria-label="Like chapter">' +
      '      <span class="hw-chapter-main__meta-icon" aria-hidden="true">' + iconHeart + '</span>' +
      '      <span class="hw-chapter-like-button__label">Like</span>' +
      '      <span class="hw-chapter-like-button__count" data-chapter-like-count>' + likeCount + '</span>' +
      '    </button></span>' +
      '</div>' +
      (payload.chapter_bottom_ad_html ? String(payload.chapter_bottom_ad_html) : '') +
      makeDiscussionHtml(payload, cfg) +
      makeNextCardHtml(payload) +
      '<span class="hw-reader-chapter-sentinel" data-hw-chapter-sentinel aria-hidden="true"></span>'
    );
  }

  function applyPollStateToSection(section, pollState) {
    if (!section || !pollState || !Array.isArray(pollState.options)) return;
    var pollRoot = section.querySelector('[data-hw-chapter-poll]');
    if (!pollRoot) return;
    var myVote = Number(pollState.my_vote != null ? pollState.my_vote : -1);
    var hasVoted = myVote >= 0;
    pollRoot.classList.toggle('has-voted', hasVoted);
    pollState.options.forEach(function (o) {
      var b = pollRoot.querySelector('[data-hw-poll-vote="' + String(o.index) + '"]');
      if (!b) return;
      var mine = hasVoted && myVote === Number(o.index);
      var pct = hasVoted ? Number(o.pct || 0) : 0;
      b.classList.toggle('is-selected', mine);
      b.setAttribute('aria-pressed', mine ? 'true' : 'false');
      b.style.setProperty('--poll-pct', String(pct) + '%');
      var pctEl = b.querySelector('[data-hw-poll-pct]');
      if (pctEl) pctEl.textContent = hasVoted ? (String(pct) + '%') : '';
    });
    var metaEl = pollRoot.querySelector('[data-hw-poll-meta]');
    if (metaEl && pollState.total_votes != null) {
      var tv = Number(pollState.total_votes || 0);
      metaEl.textContent = tv.toLocaleString() + (tv === 1 ? ' vote' : ' votes');
    }
  }

  function overlayChapterState(payload, dynamicState) {
    if (!payload || !dynamicState || typeof dynamicState !== 'object') return payload;
    if (Number(dynamicState.chapter_id || 0) !== Number(payload.chapter_id || 0)) return payload;
    if (typeof dynamicState.liked === 'boolean') {
      payload.liked = dynamicState.liked;
    }
    if (typeof dynamicState.like_count === 'number' && isFinite(dynamicState.like_count)) {
      payload.like_count = dynamicState.like_count;
    }
    if ('bookmark' in dynamicState) {
      payload.bookmark = dynamicState.bookmark;
      payload.bookmark_state = !!(
        dynamicState.bookmark &&
        Number(dynamicState.bookmark.chapter_id || 0) === Number(payload.chapter_id || 0)
      );
    }
    if ('poll_state' in dynamicState) {
      payload.poll_state = dynamicState.poll_state;
    }
    if (typeof dynamicState.can_read === 'boolean') {
      payload.can_read = dynamicState.can_read;
      if (!dynamicState.can_read) {
        payload.chapter_html = '';
        payload.word_count = 0;
        payload.chapter_top_ad_html = '';
        payload.chapter_bottom_ad_html = '';
      }
    }
    return payload;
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
    section.setAttribute('data-paragraph-counts', JSON.stringify(payload.paragraph_counts || {}));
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
    var kickerEl = section.querySelector('.hw-rd-kicker');
    if (kickerEl) {
      var kickerParts = [String(kickerEl.getAttribute('data-hw-rd-kicker-story') || ''), 'Chapter ' + String(payload.current_chapter_index || payload.chapter_number || 1)];
      kickerEl.removeAttribute('data-hw-rd-kicker-story');
      kickerEl.textContent = kickerParts.filter(Boolean).join(' · ');
    }
    var nextTitleEl = section.querySelector('[data-hw-rd-next-title]');
    if (nextTitleEl) nextTitleEl.textContent = tocTitleFor(payload, Number(payload.next_chapter_id || 0) || 0);
    if (titleEl) titleEl.textContent = String(payload.title || '');
    if (articleEl) articleEl.innerHTML = String(payload.chapter_html || '');
    if (payload.poll_state) {
      applyPollStateToSection(section, payload.poll_state);
    }
    mountParagraphCommentsForSection(section);
    refreshLikeStateFromSection(section);
    hydrateAdSenseUnits(section);
    var discInit = section.querySelector('[data-reader-discussion]');
    if (discInit) { /* emoji reactions removed */ }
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
    /* Story page embed: one chapter only, no prefetch (the handoff opens the custom reader). */
    if (state.singleChapter) return Promise.resolve(null);
    if (!chapterId || chapterId <= 0) return Promise.resolve(null);
    if (state.prefetchedPayloads[chapterId]) return Promise.resolve(state.prefetchedPayloads[chapterId]);
    /* Per-chapter retry cap + exponential backoff so 403/429/5xx stop hammering REST. */
    if (!state.failedPayloads) state.failedPayloads = {};
    var failInfo = state.failedPayloads[chapterId];
    if (failInfo && (failInfo.count >= 3 || Date.now() < failInfo.retryAfter)) {
      return Promise.resolve(null);
    }
    /* One request per chapter: progress ticks past 42% used to refetch until the first reply landed. */
    if (!state.inflightPayloads) state.inflightPayloads = {};
    if (state.inflightPayloads[chapterId]) return state.inflightPayloads[chapterId];
    var recordFailure = function (status) {
      var prev = state.failedPayloads[chapterId] || { count: 0, retryAfter: 0 };
      var terminal = status === 401 || status === 403 || status === 404;
      var count = terminal ? 3 : prev.count + 1;
      var delayMs = status === 429 ? Math.min(60000, 15000 * count) : Math.min(45000, 5000 * Math.pow(3, count - 1));
      state.failedPayloads[chapterId] = { count: count, retryAfter: Date.now() + delayMs };
    };
    var baseUrl = restBase + String(chapterId);
    var staticUrl = baseUrl + (baseUrl.indexOf('?') === -1 ? '?static=1' : '&static=1');
    var stateUrl = baseUrl.replace(/\?.*$/, '').replace(/\/$/, '') + '/state';

    var staticReq = fetch(staticUrl, { credentials: 'same-origin' })
      .then(function (res) {
        if (!res.ok) {
          recordFailure(res.status);
          return null;
        }
        return res.json();
      })
      .catch(function () {
        recordFailure(0);
        return null;
      });

    var stateReq = fetch(stateUrl, { credentials: 'same-origin' })
      .then(function (res) {
        if (!res.ok) return null;
        return res.json();
      })
      .catch(function () {
        return null;
      });

    var req = Promise.all([staticReq, stateReq])
      .then(function (pair) {
        var payload = pair[0];
        var dynamicState = pair[1];
        if (!payload || Number(payload.story_id || 0) !== storyId) return null;
        if (dynamicState) {
          overlayChapterState(payload, dynamicState);
        }
        delete state.failedPayloads[chapterId];
        state.prefetchedPayloads[chapterId] = payload;
        return payload;
      })
      .catch(function () {
        recordFailure(0);
        return null;
      })
      .then(function (payload) {
        delete state.inflightPayloads[chapterId];
        return payload;
      });
    state.inflightPayloads[chapterId] = req;
    return req;
  }

  function appendChapter(payload, stream, cfg, observer) {
    if (state.singleChapter) return null;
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
    var rootReader = stream.closest(READER_ROOT_SEL);
    reconcileStreamVirtualization(stream, resolveActiveChapterSection(stream), observer);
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

  function goToStreamChapter(chapterId, stream, cfg, observer, restBase, storyId) {
    if (state.singleChapter) return false;
    chapterId = Number(chapterId || 0) || 0;
    if (!chapterId) return false;
    var existing = state.loadedChapters[chapterId];
    if (existing) {
      if (existing.getAttribute('data-hw-virtualized') === '1') {
        restoreVirtualizedSection(existing, observer, false);
      }
      scrollElementIntoReaderView(existing, 'smooth');
      return true;
    }
    var sections = stream.querySelectorAll('[data-hw-stream-chapter]');
    var last = sections.length ? sections[sections.length - 1] : null;
    var sequentialNext = last && Number(last.getAttribute('data-next-chapter-id') || 0) === chapterId;
    if (!sequentialNext || !restBase) return false;
    var cached = state.prefetchedPayloads[chapterId];
    var apply = function (payload) {
      var section = appendChapter(payload, stream, cfg, observer);
      if (section) scrollElementIntoReaderView(section, 'smooth');
    };
    if (cached) apply(cached);
    else fetchChapterPayload(chapterId, restBase, storyId).then(apply);
    return true;
  }

  function maybePreloadNextChapter(activeSection, chapterProgressPct, stream, restBase, storyId, cfg, observer) {
    if (!activeSection || !restBase) return;
    if (chapterProgressPct < PRELOAD_NEXT_AT) return;
    var nextId = Number(activeSection.getAttribute('data-next-chapter-id') || 0) || 0;
    if (!nextId || state.loadedChapters[nextId]) return;
    var key = String(nextId);
    /* The payload is always warmed; it only streams in by itself while Auto-advance is on.
       With it off, the Next chapter card (or Contents) opens the next chapter. */
    if (preloadRequested.has(key)) {
      var warm = state.prefetchedPayloads[nextId];
      if (warm && state.autoAdvanceEnabled && !state.loadedChapters[nextId]) {
        appendChapter(warm, stream, cfg, observer);
      }
      return;
    }
    preloadRequested.add(key);
    fetchChapterPayload(nextId, restBase, storyId).then(function (payload) {
      if (payload && state.autoAdvanceEnabled && !state.loadedChapters[nextId]) {
        appendChapter(payload, stream, cfg, observer);
      }
    });
  }

  function updateProgress(root, stream, restBase, storyId, cfg, observer) {
    if (embedIdle(root)) return;
    var activeSection = resolveActiveChapterSection(stream);
    if (!activeSection) return;
    var chapterId = Number(activeSection.getAttribute('data-chapter-id') || 0) || 0;
    if (!chapterId) return;
    if (chapterId !== state.activeChapterId) {
      // Cancel dwell timers on chapters we leave so short-chapter reveal does not fire late.
      if (state.activeChapterId) {
        var prevState = getChapterState(state.activeChapterId);
        if (prevState.dwellTimer) {
          clearTimeout(prevState.dwellTimer);
          prevState.dwellTimer = null;
        }
      }
      state.currentChapterProgress = 0;
      setActiveChapter(activeSection, root);
    }
    var chapterIndex = Math.max(1, Number(activeSection.getAttribute('data-chapter-index') || 1) || 1);
    var chapterState = getChapterState(chapterId);
    var pct = sectionProgressPct(activeSection);
    var activeStoryId = Number(activeSection.getAttribute('data-story-id') || storyId || 0) || 0;
    streamTracker.checkMilestones(chapterId, activeStoryId, pct);

    if (meaningfulScrollChapter(activeSection)) {
      if (chapterState.dwellTimer) {
        clearTimeout(chapterState.dwellTimer);
        chapterState.dwellTimer = null;
      }
      state.currentChapterProgress = pct;
    } else {
      /* Short chapter: start fetching next immediately; append after a short dwell. */
      var nextIdShort = Number(activeSection.getAttribute('data-next-chapter-id') || 0) || 0;
      if (nextIdShort && !state.prefetchedPayloads[nextIdShort] && !state.loadedChapters[nextIdShort]) {
        fetchChapterPayload(nextIdShort, restBase, storyId);
      }
      if (!chapterState.completed && !chapterState.dwellTimer) {
        state.currentChapterProgress = 0;
        chapterState.dwellTimer = setTimeout(function () {
          chapterState.dwellTimer = null;
          chapterState.completed = true;
          state.currentChapterProgress = 100;
          streamTracker.trackComplete(chapterId, activeStoryId);
          revealDiscussion(activeSection);
          refreshEndActions(root);
          var nextIdForDwell = Number(activeSection.getAttribute('data-next-chapter-id') || 0) || 0;
          if (nextIdForDwell && !state.loadedChapters[nextIdForDwell] && state.autoAdvanceEnabled) {
            fetchChapterPayload(nextIdForDwell, restBase, storyId).then(function (payload) {
              appendChapter(payload, stream, cfg, observer);
            });
          }
          if (state.pendingRaf) return;
          state.pendingRaf = requestAnimationFrame(function () {
            state.pendingRaf = 0;
            updateActiveChapter(activeSection, root);
          });
        }, SHORT_CHAPTER_DWELL_MS);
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
      streamTracker.trackComplete(chapterId, activeStoryId);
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

  /**
   * Hold-to-repeat for typography / width step buttons (decrease / increase).
   * First step fires on pointerdown; after a short delay, repeats while held.
   */
  function bindReaderHoldRepeatControls(root, toolSettings) {
    if (!root || root._hwHoldRepeatWired) return;
    root._hwHoldRepeatWired = true;

    var holdDelayTimer = null;
    var holdInterval = null;
    var activeBtn = null;

    function clearHold() {
      if (holdDelayTimer) {
        clearTimeout(holdDelayTimer);
        holdDelayTimer = null;
      }
      if (holdInterval) {
        clearInterval(holdInterval);
        holdInterval = null;
      }
      if (activeBtn) {
        activeBtn = null;
      }
    }

    function applyStepFromButton(btn) {
      if (!btn) return false;
      var fontMode = btn.getAttribute('data-reader-font');
      if (fontMode === 'decrease') {
        toolSettings.fontScale = stepReaderFontScale(toolSettings.fontScale, -1);
      } else if (fontMode === 'increase') {
        toolSettings.fontScale = stepReaderFontScale(toolSettings.fontScale, 1);
      } else {
        var widthMode = btn.getAttribute('data-reader-width');
        if (widthMode === 'decrease') {
          toolSettings.width = stepReaderWidth(toolSettings.width, -1);
        } else if (widthMode === 'increase') {
          toolSettings.width = stepReaderWidth(toolSettings.width, 1);
        } else {
          return false;
        }
      }
      applyReaderVars(root, toolSettings);
      saveToolSettings(toolSettings);
      syncToolButtonState(root, toolSettings);
      return true;
    }

    function isHoldableControl(btn) {
      if (!btn || !root.contains(btn)) return false;
      var fontMode = btn.getAttribute('data-reader-font');
      if (fontMode === 'decrease' || fontMode === 'increase') return true;
      var widthMode = btn.getAttribute('data-reader-width');
      if (widthMode === 'decrease' || widthMode === 'increase') return true;
      return false;
    }

    root.addEventListener('pointerdown', function (event) {
      if (event.button != null && event.button !== 0) return;
      var btn = event.target.closest(
        '[data-reader-font], [data-reader-width]'
      );
      if (!isHoldableControl(btn)) return;
      clearHold();
      activeBtn = btn;
      applyStepFromButton(btn);
      holdDelayTimer = setTimeout(function () {
        holdDelayTimer = null;
        holdInterval = setInterval(function () {
          applyStepFromButton(btn);
        }, 70);
      }, 360);
      function onBtnLeave() {
        clearHold();
        btn.removeEventListener('pointerleave', onBtnLeave);
        btn.removeEventListener('pointerup', onBtnLeave);
        btn.removeEventListener('pointercancel', onBtnLeave);
      }
      btn.addEventListener('pointerleave', onBtnLeave);
      btn.addEventListener('pointerup', onBtnLeave);
      btn.addEventListener('pointercancel', onBtnLeave);
    });

    window.addEventListener('pointerup', clearHold, true);
    window.addEventListener('blur', clearHold);
  }

  function readToolSettings() {
    var fontScale = Number(window.localStorage.getItem(STORAGE_KEYS.fontScale) || TOOL_DEFAULTS.fontScale);
    var lineHeight = Number(window.localStorage.getItem(STORAGE_KEYS.lineHeight) || TOOL_DEFAULTS.lineHeight);
    var storedWidth = Number(window.localStorage.getItem(STORAGE_KEYS.width) || 0);
    var width = storedWidth > 0 ? snapReaderWidth(storedWidth) : READER_WIDTH_DEFAULT;
    return {
      fontScale: Math.max(READER_FONT_MIN, Math.min(READER_FONT_MAX, isFinite(fontScale) ? fontScale : READER_FONT_DEFAULT)),
      lineHeight: snapReaderLineHeight(lineHeight),
      width: width
    };
  }

  function saveToolSettings(vals) {
    window.localStorage.setItem(STORAGE_KEYS.fontScale, String(vals.fontScale));
    window.localStorage.setItem(STORAGE_KEYS.lineHeight, String(vals.lineHeight));
    window.localStorage.setItem(STORAGE_KEYS.width, String(vals.width));
  }

  function lineHeightPresetForValue(lh) {
    var n = snapReaderLineHeight(lh);
    var best = 'default';
    var bestDist = Infinity;
    Object.keys(READER_LH_PRESETS).forEach(function (key) {
      var dist = Math.abs(Number(READER_LH_PRESETS[key]) - n);
      if (dist < bestDist) {
        bestDist = dist;
        best = key;
      }
    });
    return best;
  }

  function syncToolButtonState(root, vals) {
    var linePreset = lineHeightPresetForValue(vals.lineHeight);
    root.querySelectorAll('[data-reader-font],[data-reader-line-height],[data-reader-width]').forEach(function (btn) {
      var active = false;
      var fontMode = btn.getAttribute('data-reader-font');
      var lineMode = btn.getAttribute('data-reader-line-height');
      var widthMode = btn.getAttribute('data-reader-width');
      if (fontMode === 'default' && vals.fontScale === READER_FONT_DEFAULT) active = true;
      if (fontMode === 'decrease' && vals.fontScale < READER_FONT_DEFAULT) active = true;
      if (fontMode === 'increase' && vals.fontScale > READER_FONT_DEFAULT) active = true;
      if (lineMode) active = lineMode === linePreset;
      if (widthMode === 'default' && vals.width === READER_WIDTH_DEFAULT) active = true;
      if (widthMode === 'decrease' && vals.width < READER_WIDTH_DEFAULT) active = true;
      if (widthMode === 'increase' && vals.width > READER_WIDTH_DEFAULT) active = true;
      btn.classList.toggle('is-active', active);
      btn.classList.toggle('is-selected', active);
      btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    syncWidthButtonHints(root, vals.width);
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
    var root = document.querySelector(READER_ROOT_SEL);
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

  function resolveBookmarkRestUrl(root, cfg) {
    var fromAttr = root && root.getAttribute ? String(root.getAttribute('data-hw-bookmark-rest') || '') : '';
    if (fromAttr) return fromAttr;
    var restBase = String((cfg && cfg.restBase) || '');
    if (restBase) {
      return restBase.replace(/chapter-reader\/?$/, 'reader/bookmark');
    }
    return '/wp-json/hearthwrite/v1/reader/bookmark';
  }

  function resolveBookmarkNonce(cfg) {
    var core = window.HearthwriteCore || {};
    return String((cfg && (cfg.likeNonce || cfg.nonce)) || core.nonce || '');
  }

  function findActiveParagraphIndex(chapter) {
    if (!chapter) return -1;
    var paras = chapter.querySelectorAll('[data-hw-reader-article] p, .hw-chapter-body p');
    if (!paras || !paras.length) return -1;
    var anchorY = (window.innerHeight || 720) * 0.28;
    var bestIdx = 0;
    var bestDist = Infinity;
    for (var i = 0; i < paras.length; i++) {
      var rect = paras[i].getBoundingClientRect();
      var dist = Math.abs(rect.top - anchorY);
      if (dist < bestDist) {
        bestDist = dist;
        bestIdx = i;
      }
    }
    return bestIdx;
  }

  function syncBookmarkToServer(root, storyId, payload, cfg) {
    var url = resolveBookmarkRestUrl(root, cfg);
    var nonce = resolveBookmarkNonce(cfg);
    if (!url || !nonce || !storyId || !payload || !payload.chapterId) return;
    try {
      fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'X-HW-Nonce': nonce
        },
        body: JSON.stringify({
          story_id: Number(storyId) || 0,
          chapter_id: Number(payload.chapterId) || 0,
          scroll_y: Math.max(0, Math.round(Number(payload.scrollY) || 0)),
          para_idx: typeof payload.paraIdx === 'number' ? payload.paraIdx : -1,
          nonce: nonce
        })
      }).catch(function () {});
    } catch (_e) {}
  }

  function hydrateServerScrollBookmark(root, storyId, cfg) {
    if (!root || !storyId) return;
    var serverRaw = root.getAttribute ? root.getAttribute('data-hw-server-bookmark') : '';
    var serverBm = null;
    if (serverRaw && serverRaw !== 'null') {
      try {
        serverBm = JSON.parse(serverRaw);
      } catch (_e) {
        serverBm = null;
      }
    }
    var localBm = getScrollBookmark(storyId);
    var serverTs = serverBm && serverBm.chapter_id ? (Number(serverBm.saved_ts) || Date.parse(String(serverBm.saved_at || '')) || 1) : 0;
    var localTs = localBm && localBm.chapterId ? (Number(localBm.savedAt) || 0) : 0;

    if (serverBm && serverBm.chapter_id && serverTs >= localTs) {
      var merged = {
        chapterId: String(serverBm.chapter_id),
        scrollY: Number(serverBm.scroll_y) || 0,
        paraIdx: typeof serverBm.para_idx === 'number' ? serverBm.para_idx : -1,
        chapterUrl: String(serverBm.chapter_url || ''),
        chapterTitle: String(serverBm.chapter_title || ''),
        savedAt: serverTs
      };
      try {
        window.localStorage.setItem(scrollBookmarkKey(storyId), JSON.stringify(merged));
      } catch (_e) {}
      return;
    }
    if (localBm && localBm.chapterId && localTs > serverTs) {
      syncBookmarkToServer(root, storyId, localBm, cfg);
    }
  }

  function placeScrollBookmark(root, stream, storyId, cfg) {
    var chapter = getActiveChapterForBookmark(stream);
    if (!chapter) return;
    var chapterId = String(chapter.getAttribute('data-chapter-id') || '');
    if (!chapterId) return;
    var payload = {
      chapterId: chapterId,
      scrollY: getDocumentScrollY(),
      paraIdx: findActiveParagraphIndex(chapter),
      chapterUrl: String(chapter.getAttribute('data-chapter-url') || chapter.getAttribute('data-permalink') || ''),
      chapterTitle: String(chapter.getAttribute('data-chapter-title') || ''),
      index: chapterOrdinalForStore(chapter, stream),
      savedAt: Date.now()
    };
    window.localStorage.setItem(scrollBookmarkKey(storyId), JSON.stringify(payload));
    try {
      window.sessionStorage.removeItem('hw:bookmarkResumeDismiss:' + scrollBookmarkKey(storyId));
    } catch (_e) {}
    chapter.setAttribute('data-bookmark-state', '1');
    updateScrollBookmarkUI(storyId);
    syncBookmarkToServer(root, storyId, payload, cfg);
    showBookmarkToast(root, String(cfg.bookmarkSavedLabel || 'Bookmark saved'));
  }

  function resumeScrollBookmark(root, stream, storyId) {
    var stored = getScrollBookmark(storyId);
    if (!stored || !stored.chapterId) return;
    var section = stream.querySelector('[data-chapter-id="' + escapeChapterIdForSelector(stored.chapterId) + '"]');
    if (!section && stored.chapterUrl) {
      window.location.href = stored.chapterUrl + '#hw-resume-bookmark';
      return;
    }
    if (section) {
      var paras = section.querySelectorAll('[data-hw-reader-article] p, .hw-chapter-body p');
      if (typeof stored.paraIdx === 'number' && stored.paraIdx >= 0 && paras && paras[stored.paraIdx]) {
        paras[stored.paraIdx].scrollIntoView({ behavior: 'smooth', block: 'center' });
      } else {
        scrollElementIntoReaderView(section, 'auto');
        window.requestAnimationFrame(function () {
          window.scrollTo({ top: Number(stored.scrollY) || 0, behavior: 'smooth' });
        });
      }
    }
    var resume = root.querySelector('[data-hw-bookmark-resume]');
    if (resume) resume.hidden = true;
  }

  function initScrollBookmarkResume(root, stream, storyId, cfg) {
    hydrateServerScrollBookmark(root, storyId, cfg);
    updateScrollBookmarkUI(storyId);
    var stored = getScrollBookmark(storyId);
    if (!stored || !stored.chapterId) return;
    if (window.location.hash === '#hw-resume-bookmark') {
      window.setTimeout(function () {
        resumeScrollBookmark(root, stream, storyId);
      }, 120);
      return;
    }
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

  function renderDiscussionSummaryPills() {}

  function applyEmojiPayloadToSection() {}

  function updateDiscussionCommentCount(section) {
    if (!section) return;
    var disc = section.matches && section.matches('[data-reader-discussion]')
      ? section
      : section.querySelector('[data-reader-discussion]');
    var chapter = resolveStreamChapterFromNode(section);
    var list = disc ? disc.querySelector('[data-discussion-comments]') : null;
    var n = list ? list.querySelectorAll('.hw-discussion-comment').length : 0;
    if (!n && chapter) {
      n = Number(chapter.getAttribute('data-comment-count') || 0) || 0;
    }
    if (disc) {
      var el = disc.querySelector('[data-discussion-count]');
      if (el) el.textContent = String(n);
    }
    if (chapter) {
      chapter.setAttribute('data-comment-count', String(n));
      var metaCnt = chapter.querySelector('[data-chapter-comment-count]');
      if (metaCnt) metaCnt.textContent = String(n);
    }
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
    var unameEffect = String(author.username_effect || '').replace(/[^a-z0-9_-]/gi, '');
    var badgeHtml = author.cosmetic_badge_html ? String(author.cosmetic_badge_html) : '';
    var packId = String(author.cosmetic_pack || '').replace(/[^a-z0-9_-]/gi, '');
    var frameHtml = author.frame_html ? String(author.frame_html) : '';
    var packClass = packId ? ' hw-cosmetic-pack hw-cosmetic-pack--' + packId : '';
    var avatarWrap =
      '<span class="hw-discussion-avatar hw-flair-avatar' +
      packClass +
      '"><img class="hw-profile__avatar" src="' +
      avatar.replace(/"/g, '&quot;') +
      '" alt="">' +
      frameHtml +
      '</span>';
    var authorStrongClass = 'hw-discussion-author' + (unameEffect ? ' hw-uname--' + unameEffect : '');
    var safeName = authorName
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/"/g, '&quot;');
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
    var paraIdx = dataObj.paragraph_index != null ? Number(dataObj.paragraph_index) : -1;
    var paraQuote = String(dataObj.paragraph_quote || '');
    var paraBadgeHtml = '';
    if (!opts.hideParaTag && Number.isFinite(paraIdx) && paraIdx >= 0) {
      var safeQuoteAttr = paraQuote
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/"/g, '&quot;');
      paraBadgeHtml =
        '<button type="button" class="hw-discussion-para-tag" data-jump-para="' +
        String(paraIdx) +
        '"' +
        (safeQuoteAttr ? ' title="' + safeQuoteAttr + '"' : '') +
        ' aria-label="Jump to paragraph ' +
        String(paraIdx + 1) +
        '">\u00b6 ' +
        String(paraIdx + 1) +
        '</button>';
    }
    item.innerHTML =
      replyOuter +
      '<div class="hw-discussion-comment-main">' +
      '<header class="hw-discussion-comment-meta">' +
      avatarWrap +
      '<div class="hw-discussion-author-block"><div class="hw-discussion-author-line">' +
      '<strong class="' + authorStrongClass + '">' + safeName + '</strong>' +
      badgeHtml +
      '<span class="hw-discussion-fan-score" data-fan-score>' + fanLabel + '</span>' +
      paraBadgeHtml +
      '<time datetime="' + nowIso + '">' + timeAgo + '</time>' +
      '</div></div>' +
      '</header>' +
      '<div class="hw-discussion-comment-body"></div>' +
      '<footer class="hw-discussion-comment-actions">' +
      '<div class="hw-discussion-comment-acts">' +
      '<div class="hw-discussion-comment-votes hw-review-votes hw-discussion-vote-rail" data-comment-vote-box role="group" aria-label="Comment votes">' +
      '<button type="button" class="hw-review-vote hw-discussion-vote hw-review-votes__btn" data-comment-vote="1" aria-pressed="false" aria-label="Upvote">' + VOTE_GLYPH_UP + '</button>' +
      '<span class="hw-discussion-comment-score hw-review-votes__score" data-comment-score>' + String(score) + '</span>' +
      '<button type="button" class="hw-review-vote hw-discussion-vote hw-review-votes__btn" data-comment-vote="-1" aria-pressed="false" aria-label="Downvote">' + VOTE_GLYPH_DOWN + '</button>' +
      '</div>' +
      '<button type="button" class="hw-discussion-reply" data-comment-reply>' + REPLY_GLYPH + '<span>Reply</span></button>' +
      '<div class="hw-discussion-more">' +
      '<button type="button" class="hw-discussion-more__btn" data-comment-more aria-haspopup="menu" aria-expanded="false" aria-label="More comment actions">' + MORE_GLYPH + '</button>' +
      '<div class="hw-discussion-more__menu" data-comment-more-menu hidden role="menu">' +
      '<button type="button" role="menuitem" data-comment-report>' + FLAG_GLYPH + '<span>Report</span></button>' +
      (dataObj.is_mine
        ? '<button type="button" role="menuitem" class="is-danger" data-comment-delete>' + DELETE_GLYPH + '<span>Delete</span></button>'
        : '') +
      '</div>' +
      '</div>' +
      '</div>' +
      '</footer>' +
      '<div class="hw-discussion-reply-slot" data-reply-slot hidden></div>' +
      '</div>' +
      '<div class="hw-discussion-replies" data-replies></div>';
    var bodyEl = item.querySelector('.hw-discussion-comment-body');
    if (bodyEl) {
      renderRichCommentBody(bodyEl, String(dataObj.content != null ? dataObj.content : contentFallback || ''));
    }
    if (Number.isFinite(paraIdx) && paraIdx >= 0) {
      item.setAttribute('data-paragraph-index', String(paraIdx));
    }
    item.setAttribute('data-comment-id', commentId);
    item.setAttribute('data-my-vote', String(myVote));
    if (dataObj.is_mine) item.setAttribute('data-comment-mine', '1');
    var authorUid =
      dataObj.author_user_id != null
        ? dataObj.author_user_id
        : author.user_id != null
          ? author.user_id
          : '';
    if (authorUid !== '' && authorUid != null) item.setAttribute('data-author-user-id', String(authorUid));
    setDiscussionCommentVoteUI(item, myVote, score);
    return item;
  }

  function closeDiscussionMoreMenus(exceptRoot) {
    document.querySelectorAll('.hw-discussion-more.is-open').forEach(function (root) {
      if (exceptRoot && root === exceptRoot) return;
      root.classList.remove('is-open');
      var btn = root.querySelector('[data-comment-more]');
      var menu = root.querySelector('[data-comment-more-menu]');
      if (btn) btn.setAttribute('aria-expanded', 'false');
      if (menu) menu.hidden = true;
    });
  }

  function discussionActionName(cfg, key, fallback) {
    var map = (cfg && cfg.discussionActions) || {};
    return String(map[key] || fallback || '');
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

  function composeMaxFromForm(form) {
    var raw = form && form.getAttribute('data-compose-max');
    var n = Number(raw);
    return Number.isFinite(n) && n > 0 ? n : DISCUSSION_COMPOSE_MAX;
  }

  function syncDiscussionCharCount(form) {
    if (!form) return;
    var ta = form.querySelector('textarea');
    var countEl = form.querySelector('[data-discussion-char-count]');
    if (!ta || !countEl) return;
    var max = composeMaxFromForm(form);
    var len = String(ta.value || '').length;
    countEl.textContent = String(len) + ' / ' + String(max);
    countEl.classList.toggle('is-near-limit', len >= max - 40);
    countEl.classList.toggle('is-at-limit', len >= max);
    var send = form.querySelector('.hw-discussion-composer__send, [type="submit"]');
    if (send) send.disabled = len === 0;
  }

  function insertTextAtCursor(ta, text) {
    if (!ta) return;
    var start = typeof ta.selectionStart === 'number' ? ta.selectionStart : ta.value.length;
    var end = typeof ta.selectionEnd === 'number' ? ta.selectionEnd : start;
    var before = String(ta.value || '').slice(0, start);
    var after = String(ta.value || '').slice(end);
    var max = Number(ta.getAttribute('maxlength') || DISCUSSION_COMPOSE_MAX) || DISCUSSION_COMPOSE_MAX;
    var next = before + text + after;
    if (next.length > max) {
      next = next.slice(0, max);
    }
    ta.value = next;
    var caret = Math.min(before.length + text.length, next.length);
    ta.focus();
    try {
      ta.setSelectionRange(caret, caret);
    } catch (_e) { /* ignore */ }
    ta.dispatchEvent(new Event('input', { bubbles: true }));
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
    form.className = 'hw-discussion-form hw-discussion-composer hw-discussion-reply-form';
    form.setAttribute('data-reply-form', '');
    form.setAttribute('data-parent-id', parentId);
    form.setAttribute('data-compose-max', String(DISCUSSION_COMPOSE_MAX));
    form.innerHTML =
      '<label class="screen-reader-text">Reply</label>' +
      '<textarea name="reply" rows="1" maxlength="' +
      DISCUSSION_COMPOSE_MAX +
      '" data-discussion-compose placeholder="Reply to ' +
      authorName.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;') +
      '…"></textarea>' +
      '<div class="hw-discussion-composer__bar">' +
      '<button type="button" class="hw-discussion-composer__ibtn" data-discussion-attach disabled aria-disabled="true" title="Attachments coming soon" aria-label="Attach">' +
      ATTACH_GLYPH +
      '</button>' +
      '<button type="button" class="hw-discussion-composer__ibtn" data-discussion-emoji aria-label="Insert emoji">' +
      EMOJI_GLYPH +
      '</button>' +
      '<button type="button" class="hw-discussion-composer__cancel" data-reply-cancel>Cancel</button>' +
      '<span class="hw-discussion-composer__sp" aria-hidden="true"></span>' +
      '<span class="hw-discussion-composer__count" data-discussion-char-count>0 / ' +
      DISCUSSION_COMPOSE_MAX +
      '</span>' +
      '<button type="submit" class="hw-discussion-composer__send" aria-label="Send reply" disabled>' +
      SEND_GLYPH +
      '</button>' +
      '</div>';
    slot.appendChild(form);
    slot.hidden = false;
    slot.setAttribute('data-reply-open', '1');
    var ta = form.querySelector('textarea');
    syncDiscussionCharCount(form);
    if (ta) ta.focus();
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
      var existingEmpty = list.querySelector('.hw-chapter-discussion-empty');
      if (existingEmpty) {
        existingEmpty.textContent = 'No comments yet.';
      } else {
        var empty = document.createElement('div');
        empty.className = 'hw-chapter-discussion-empty';
        empty.textContent = 'No comments yet.';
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
      var chapter = resolveStreamChapterFromNode(section);
      if (chapter && Array.isArray(res.data.comments)) {
        chapter._hwCommentsCache = res.data.comments.slice();
        chapter.setAttribute('data-comment-count', String(res.data.comments.length));
        if (res.data.paragraph_counts) {
          applyParagraphCountsToChapter(chapter, res.data.paragraph_counts);
        } else {
          recomputeParagraphCountsFromCache(chapter);
        }
        refreshOpenParagraphBox(chapter);
      }
      updateDiscussionCommentCount(section);
      var select = section.querySelector('[data-discussion-sort]');
      if (select) select.dispatchEvent(new Event('change', { bubbles: true }));
    });
  }

  function hydrateDiscussionOnOpen(section, cfg) {
    if (!section) return;
    section.querySelectorAll('.hw-discussion-composer').forEach(function (form) {
      syncDiscussionCharCount(form);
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
        is_mine: true,
        created_at: new Date().toISOString(),
        author: { name: 'Reader', fan_label: 'New Reader', time_ago: 'Just now', avatar: 'https://www.gravatar.com/avatar/?d=mp&s=64' }
      };
    } else if (data.is_mine == null) {
      data.is_mine = true;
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
    var chapterWrapLocal = resolveStreamChapterFromNode(section);
    if (chapterWrapLocal) {
      if (Array.isArray(chapterWrapLocal._hwCommentsCache)) {
        chapterWrapLocal._hwCommentsCache.push(data);
      }
      recomputeParagraphCountsFromCache(chapterWrapLocal, data);
      refreshOpenParagraphBox(chapterWrapLocal);
    }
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
            notifyDiscussion(
              (jsonR && jsonR.data && jsonR.data.message) || 'Could not post reply.',
              'err'
            );
          }
        } catch (errR) {
          console.warn('[HW Discussion] reply submit error', errR);
          notifyDiscussion('Could not post reply.', 'err');
        }
      } else {
        console.warn('[HW Discussion] reply submit missing ajax/nonce');
        notifyDiscussion('Could not post reply.', 'err');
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
          notifyDiscussion(
            (json && json.data && json.data.message) || 'Comment saved locally — could not reach the server.',
            'err'
          );
        }
      } catch (err) {
        console.warn('[HW Discussion] submit request failed; rendering local-only comment', err);
        notifyDiscussion('Comment saved locally — could not reach the server.', 'err');
      }
    } else {
      console.warn('[HW Discussion] missing ajax endpoint or nonce; rendering local-only comment');
      notifyDiscussion('Comment saved locally — could not reach the server.', 'err');
    }

    appendLocalDiscussionComment(section, content, persisted, persistedComment || null);
    textarea.value = '';
    syncDiscussionCharCount(form);
    var sortTrig = section.querySelector('[data-discussion-sort]');
    if (sortTrig) sortTrig.dispatchEvent(new Event('change', { bubbles: true }));
  });

  document.addEventListener('click', function (event) {
    var toggle = event.target.closest('[data-discussion-toggle]');
    if (toggle) {
      console.log('[HW Discussion] toggle clicked');
      var section = toggle.closest('[data-reader-discussion]');
      if (!section) return;
      toggleDiscussion(section);
      return;
    }

    var emojiBtn = event.target.closest('[data-discussion-emoji]');
    if (emojiBtn) {
      event.preventDefault();
      var formEmoji = emojiBtn.closest('form');
      var taEmoji = formEmoji ? formEmoji.querySelector('textarea') : null;
      insertTextAtCursor(taEmoji, '🙂');
      return;
    }

    var spoilerBtn = event.target.closest('[data-discussion-spoiler]');
    if (spoilerBtn) {
      event.preventDefault();
      var formSp = spoilerBtn.closest('form');
      var taSp = formSp ? formSp.querySelector('textarea') : null;
      wrapSelectionWithSpoiler(taSp);
      return;
    }

    var spoilerSpan = event.target.closest('[data-hw-spoiler]');
    if (spoilerSpan) {
      event.preventDefault();
      event.stopPropagation();
      var rev = !spoilerSpan.classList.contains('is-revealed');
      spoilerSpan.classList.toggle('is-revealed', rev);
      spoilerSpan.setAttribute('aria-expanded', rev ? 'true' : 'false');
      return;
    }

    var jumpParaBtn = event.target.closest('[data-jump-para]');
    if (jumpParaBtn) {
      event.preventDefault();
      var targetIdx = Number(jumpParaBtn.getAttribute('data-jump-para'));
      var chWrapJump = resolveStreamChapterFromNode(jumpParaBtn);
      if (chWrapJump && Number.isFinite(targetIdx) && targetIdx >= 0) {
        var targetP = chWrapJump.querySelector('[data-hw-reader-article] [data-hw-para-idx="' + String(targetIdx) + '"]');
        if (targetP) {
          targetP.scrollIntoView({ behavior: 'smooth', block: 'center' });
          targetP.classList.remove('is-para-highlighted');
          void targetP.offsetWidth;
          targetP.classList.add('is-para-highlighted');
          window.setTimeout(function () {
            targetP.classList.remove('is-para-highlighted');
          }, 1800);
        }
      }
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
          notifyDiscussion(
            (res && res.data && res.data.message) || 'Could not save vote.',
            'err'
          );
        }
      }).catch(function () {
        pendingCommentVotes.delete(commentId);
        setDiscussionCommentVoteUI(commentEl, prevVote, prevScore);
        notifyDiscussion('Could not save vote.', 'err');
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
      closeDiscussionMoreMenus(null);
      var commentElR = replyBtn.closest('.hw-discussion-comment');
      console.log('[HW Discussion] reply clicked');
      if (commentElR) toggleReplyComposer(commentElR);
      return;
    }

    var moreBtn = event.target.closest('[data-comment-more]');
    if (moreBtn) {
      event.preventDefault();
      var moreRoot = moreBtn.closest('.hw-discussion-more');
      if (!moreRoot) return;
      var menu = moreRoot.querySelector('[data-comment-more-menu]');
      var willOpen = !moreRoot.classList.contains('is-open');
      closeDiscussionMoreMenus(willOpen ? moreRoot : null);
      moreRoot.classList.toggle('is-open', willOpen);
      moreBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      if (menu) menu.hidden = !willOpen;
      return;
    }

    var reportBtn = event.target.closest('[data-comment-report]');
    if (reportBtn) {
      event.preventDefault();
      var commentElRep = reportBtn.closest('.hw-discussion-comment');
      var sectionRep = reportBtn.closest('[data-reader-discussion]');
      closeDiscussionMoreMenus(null);
      if (!commentElRep || !sectionRep) return;
      var cfgRep = window.HearthWriteChapterReader || {};
      var ajaxRep = discussionAjaxConfig(cfgRep);
      var commentIdRep = String(commentElRep.getAttribute('data-comment-id') || '');
      if (!ajaxRep.ajaxUrl || !ajaxRep.nonce || !/^\d+$/.test(commentIdRep)) {
        notifyDiscussion('Sign in to report a comment.', 'err');
        return;
      }
      var reason = window.prompt('Why are you reporting this comment? (spam, harassment, other)', 'spam');
      if (reason == null) return;
      reason = String(reason).trim();
      if (!reason) {
        notifyDiscussion('Report cancelled — a reason is required.', 'err');
        return;
      }
      var reportAction = discussionActionName(cfgRep, 'reportComment', 'hw_moderation_report');
      var subjectUid = String(commentElRep.getAttribute('data-author-user-id') || '0');
      postDiscussionAction(cfgRep, reportAction, {
        content_type: 'comment',
        content_ref: 'chapter_comment:' + commentIdRep,
        reason: reason,
        subject_user_id: subjectUid,
        note: 'Chapter discussion comment'
      }).then(function (res) {
        if (res && res.success) {
          notifyDiscussion('Report submitted. Thanks for helping keep the hearth safe.', 'ok');
        } else {
          notifyDiscussion(
            (res && res.data && res.data.message) || 'Could not submit report. You may need to sign in.',
            'err'
          );
        }
      }).catch(function () {
        notifyDiscussion('Could not submit report.', 'err');
      });
      return;
    }

    var deleteBtn = event.target.closest('[data-comment-delete]');
    if (deleteBtn) {
      event.preventDefault();
      var commentElDel = deleteBtn.closest('.hw-discussion-comment');
      var sectionDel = deleteBtn.closest('[data-reader-discussion]');
      closeDiscussionMoreMenus(null);
      if (!commentElDel || !sectionDel) return;
      if (!window.confirm('Delete this comment? This cannot be undone.')) return;
      var commentIdDel = String(commentElDel.getAttribute('data-comment-id') || '');
      var chapterIdDel = sectionDel.dataset ? String(sectionDel.dataset.chapterId || '') : '';
      var cfgDel = window.HearthWriteChapterReader || {};

      function removeCommentFromDom() {
        var thread = commentElDel.closest('.hw-discussion-thread');
        var repliesHost = commentElDel.parentElement;
        commentElDel.remove();
        if (thread && !thread.querySelector('.hw-discussion-comment')) {
          thread.remove();
        } else if (repliesHost && repliesHost.hasAttribute('data-replies') && !repliesHost.querySelector('.hw-discussion-comment')) {
          repliesHost.innerHTML = '';
        }
        updateDiscussionCommentCount(sectionDel);
        var listDel = sectionDel.querySelector('[data-discussion-comments]');
        if (listDel && !listDel.querySelector('.hw-discussion-comment')) {
          listDel.innerHTML = '<div class="hw-chapter-discussion-empty">No comments yet.</div>';
        }
      }

      if (commentElDel.hasAttribute('data-comment-local-only') || commentIdDel.indexOf('local_') === 0 || !/^\d+$/.test(commentIdDel)) {
        removeCommentFromDom();
        notifyDiscussion('Comment deleted.', 'ok');
        return;
      }

      var deleteAction = discussionActionName(cfgDel, 'deleteComment', 'hw_delete_chapter_comment');
      postDiscussionAction(cfgDel, deleteAction, {
        comment_id: commentIdDel,
        chapter_id: chapterIdDel
      }).then(function (res) {
        if (res && res.success) {
          removeCommentFromDom();
          if (res.data && res.data.comment_count != null) {
            var countEl = sectionDel.querySelector('[data-discussion-count]');
            if (countEl) countEl.textContent = String(res.data.comment_count);
          }
          notifyDiscussion('Comment deleted.', 'ok');
        } else {
          notifyDiscussion((res && res.data && res.data.message) || 'Could not delete comment.', 'err');
        }
      }).catch(function () {
        notifyDiscussion('Could not delete comment.', 'err');
      });
      return;
    }

    if (!event.target.closest('.hw-discussion-more')) {
      closeDiscussionMoreMenus(null);
    }
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      closeDiscussionMoreMenus(null);
    }
    if (event.key !== 'Enter' && event.key !== ' ') return;
    var pill = event.target.closest('.hw-discussion-chevron-toggle');
    if (!pill) return;
    event.preventDefault();
    pill.click();
  });

  document.addEventListener('input', function (event) {
    var ta = event.target.closest('[data-discussion-compose], .hw-discussion-composer textarea, .hw-discussion-reply-form textarea');
    if (!ta) return;
    var form = ta.closest('form');
    if (form) syncDiscussionCharCount(form);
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

  function init() {
    var root = document.querySelector(READER_ROOT_SEL);
    if (!root) return;
    var cfg = window.HearthWriteChapterReader || {};
    var stream = root.querySelector('[data-hw-reader-stream]');
    if (!stream) return;
    var storyId = Number(root.getAttribute('data-hw-story-id') || 0) || 0;
    var restBase = String(cfg.restBase || '');
    /*
     * Story page (Band A) embed renders ONE chapter: the continue chapter. No 42% prefetch,
     * no 58% append, no short-chapter dwell append; a "Next chapter" pill hands off to the
     * custom reader. The custom reader (.hw-chapter-reader) keeps streaming as before.
     */
    state.singleChapter = isEmbedded(root);
    /* Progress / TOC must still run even if REST base is missing (streaming disabled). */
    state.autoAdvanceEnabled = readAutoAdvance();
    var toolSettings = readToolSettings();
    applyReaderWidth(root, toolSettings, null);
    refreshAutoToggle(root);
    /* Story page embed: never apply distraction-free or the stored reader theme to the story page. */
    if (!isEmbedded(root)) initDistractionMode(root, toolSettings);
    /* The Display sheet (ReaderChrome.js) sets size / line height / width / auto-advance through here. */
    window.HearthWriteChapterReader = Object.assign(window.HearthWriteChapterReader || {}, {
      getToolSettings: function () {
        return { fontScale: toolSettings.fontScale, lineHeight: toolSettings.lineHeight, width: toolSettings.width };
      },
      setToolSettings: function (next) {
        next = next || {};
        if (next.fontScale != null && isFinite(Number(next.fontScale))) {
          toolSettings.fontScale = Math.max(READER_FONT_MIN, Math.min(READER_FONT_MAX, Number(next.fontScale)));
        }
        if (next.lineHeight != null) toolSettings.lineHeight = snapReaderLineHeight(next.lineHeight);
        if (next.width != null) toolSettings.width = snapReaderWidth(next.width);
        applyReaderWidth(root, toolSettings, widthPresetForPx(toolSettings.width));
      },
      getToolDefaults: function () {
        return { fontScale: READER_FONT_DEFAULT, lineHeight: READER_LH_DEFAULT, width: READER_WIDTH_DEFAULT };
      },
      setAutoAdvance: function (on) {
        writeAutoAdvance(!!on);
        refreshAutoToggle(root);
      },
      placeBookmark: function () {
        placeScrollBookmark(root, stream, storyId, cfg);
      }
    });
    initSessionTimeSpent(root);
    initScrollBookmarkResume(root, stream, storyId, cfg);
    var progressStored = getReadingProgress(storyId);
    updateTocCompletedStates(root, storyId, progressStored ? String(progressStored.id || '') : '');

    stream.querySelectorAll('[data-hw-stream-chapter]').forEach(function (section) {
      var id = Number(section.getAttribute('data-chapter-id') || 0) || 0;
      if (id) state.loadedChapters[id] = section;
      ensureSectionDiscussion(section, cfg);
      var disc = section.querySelector('[data-reader-discussion]');
      if (disc) reloadDiscussionCommentsList(disc, cfg);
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

    var observer = null;
    try {
      observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          var section = entry.target;
          var id = Number(section.getAttribute('data-chapter-id') || 0) || 0;
          if (!id) return;
          state.visibleRatios[id] = entry.isIntersecting ? entry.intersectionRatio : 0;
        });
        requestProgressTick();
      }, {
        threshold: [0, 0.1, 0.25, 0.4, 0.6, 0.8, 1]
      });
    } catch (_ioErr) {
      observer = { observe: function () {}, unobserve: function () {}, disconnect: function () {} };
    }

    root._hwStreamObserver = observer;
    streamTracker.startDwellLoop(root, storyId);

    Object.keys(state.loadedChapters).forEach(function (key) {
      observer.observe(state.loadedChapters[key]);
    });

    /* Warm the next chapter payload immediately so seamless append is not gated on progress. */
    if (restBase && initial) {
      var warmNextId = Number(initial.getAttribute('data-next-chapter-id') || 0) || 0;
      if (warmNextId && !state.prefetchedPayloads[warmNextId] && !state.loadedChapters[warmNextId]) {
        fetchChapterPayload(warmNextId, restBase, storyId);
      }
    }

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
        if (mode === 'decrease' || mode === 'increase') return; /* handled by hold-repeat */
        if (mode === 'default') toolSettings.fontScale = READER_FONT_DEFAULT;
        applyReaderVars(root, toolSettings);
        saveToolSettings(toolSettings);
        syncToolButtonState(root, toolSettings);
        return;
      }

      var lineBtn = event.target.closest('[data-reader-line-height]');
      if (lineBtn) {
        var l = String(lineBtn.getAttribute('data-reader-line-height') || '');
        if (READER_LH_PRESETS[l] != null) {
          toolSettings.lineHeight = snapReaderLineHeight(READER_LH_PRESETS[l]);
        } else if (l === 'default') {
          toolSettings.lineHeight = READER_LH_DEFAULT;
        }
        applyReaderVars(root, toolSettings);
        saveToolSettings(toolSettings);
        syncToolButtonState(root, toolSettings);
        return;
      }

      var widthBtn = event.target.closest('[data-reader-width]');
      if (widthBtn) {
        var w = String(widthBtn.getAttribute('data-reader-width') || '');
        if (w === 'decrease' || w === 'increase') return; /* handled by hold-repeat */
        if (w === 'default') toolSettings.width = READER_WIDTH_DEFAULT;
        applyReaderVars(root, toolSettings);
        saveToolSettings(toolSettings);
        syncToolButtonState(root, toolSettings);
        return;
      }

      var widthPresetBtn = event.target.closest('[data-hw-reader-width-preset]');
      if (widthPresetBtn) {
        var widthPreset = String(widthPresetBtn.getAttribute('data-hw-reader-width-preset') || WIDTH_PRESET_DEFAULT);
        toolSettings.width = widthStepForPresetButton(widthPreset, toolSettings.width);
        applyReaderWidth(root, toolSettings, widthPreset);
        return;
      }

      var themeBtn = event.target.closest('[data-hw-reader-theme]');
      if (themeBtn) {
        applyReaderTheme(root, String(themeBtn.getAttribute('data-hw-reader-theme') || ''));
        return;
      }

      var autoToggle = event.target.closest('[data-hw-auto-advance-toggle]');
      if (autoToggle) {
        writeAutoAdvance(!state.autoAdvanceEnabled);
        refreshAutoToggle(root);
        return;
      }

      var addLibraryBtn = event.target.closest('[data-hw-add-to-library]');
      if (addLibraryBtn) {
        event.preventDefault();
        var libStoryId = Number(addLibraryBtn.getAttribute('data-story-id') || storyId || 0) || 0;
        if (!libStoryId) return;
        var core = window.HearthwriteCore || {};
        var ajaxUrl = String(cfg.ajaxUrl || core.ajaxUrl || (typeof window.ajaxurl === 'string' ? window.ajaxurl : '') || '');
        var nonce = String(cfg.likeNonce || cfg.nonce || core.nonce || '');
        if (!ajaxUrl || !nonce) return;
        var body = new URLSearchParams();
        body.set('action', 'hw_set_reader_status');
        body.set('nonce', nonce);
        body.set('story_id', String(libStoryId));
        body.set('status', 'currently_reading');
        addLibraryBtn.disabled = true;
        fetch(ajaxUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body
        })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            if (res && res.success) {
              addLibraryBtn.setAttribute('aria-pressed', 'true');
              addLibraryBtn.textContent = String(cfg.libraryInLabel || 'In Library');
            }
          })
          .catch(function () {})
          .then(function () {
            addLibraryBtn.disabled = false;
          });
        return;
      }

      var distractionToggle = event.target.closest('[data-hw-distraction-toggle]');
      if (distractionToggle) {
        var nextDistraction = !readDistraction();
        writeDistraction(nextDistraction);
        applyDistractionMode(root, nextDistraction, toolSettings);
        return;
      }

      var footerLink = event.target.closest('[data-hw-footer-next], [data-hw-footer-prev]');
      if (footerLink) {
        var isNext = footerLink.hasAttribute('data-hw-footer-next');
        var from = state.loadedChapters[state.activeChapterId] || stream.querySelector('[data-hw-stream-chapter]');
        var targetId = from
          ? Number(from.getAttribute(isNext ? 'data-next-chapter-id' : 'data-prev-chapter-id') || 0) || 0
          : 0;
        if (targetId && goToStreamChapter(targetId, stream, cfg, observer, restBase, storyId)) {
          event.preventDefault();
        }
        return;
      }

      var tocLink = event.target.closest('[data-hw-toc-link]');
      if (tocLink) {
        var tocId = Number(tocLink.getAttribute('data-chapter-id') || 0) || 0;
        if (tocId && goToStreamChapter(tocId, stream, cfg, observer, restBase, storyId)) {
          event.preventDefault();
        }
        return;
      }

      var continueBtn = event.target.closest('[data-hw-stream-continue]');
      if (continueBtn) {
        var section = continueBtn.closest('[data-hw-stream-chapter]');
        if (!section) return;
        var nextId = Number(section.getAttribute('data-next-chapter-id') || 0) || 0;
        if (!nextId) return;
        var loadedNext = state.loadedChapters[nextId];
        if (loadedNext) {
          event.preventDefault();
          scrollElementIntoReaderView(loadedNext, 'smooth');
          return;
        }
        /* No stream endpoint (or embed): let the card's href open the chapter. */
        if (!restBase || state.singleChapter) return;
        event.preventDefault();
        var revealNext = function (payload) {
          var appended = appendChapter(payload, stream, cfg, observer);
          if (appended) scrollElementIntoReaderView(appended, 'smooth');
          else if (continueBtn.getAttribute('href')) window.location.href = continueBtn.getAttribute('href');
        };
        var cached = state.prefetchedPayloads[nextId];
        if (cached) revealNext(cached);
        else fetchChapterPayload(nextId, restBase, storyId).then(revealNext);
      }
    });

    bindReaderHoldRepeatControls(root, toolSettings);

    function requestProgressTick() {
      if (state.pendingRaf) return;
      state.pendingRaf = requestAnimationFrame(function () {
        state.pendingRaf = 0;
        collectReaderChapters(stream);
        var dominant = resolveActiveChapterSection(stream);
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

    function bindProgressScrollListeners() {
      // Single passive capture listener catches window, document, body, and nested scrollports.
      window.addEventListener('scroll', requestProgressTick, { passive: true, capture: true });
      window.addEventListener('resize', requestProgressTick, { passive: true });
      if (typeof window.ResizeObserver === 'function' && stream) {
        var ro = new window.ResizeObserver(requestProgressTick);
        ro.observe(stream);
      }
    }

    bindProgressScrollListeners();

    window.addEventListener('load', function () {
      if (typeof root._hwRequestProgressTick === 'function') {
        root._hwRequestProgressTick();
      }
    });

    root._hwRequestProgressTick = requestProgressTick;

    if (window.HearthWriteChapterDiscussionReader && typeof window.HearthWriteChapterDiscussionReader.mountAllDiscussions === 'function') {
      window.HearthWriteChapterDiscussionReader.mountAllDiscussions(root, cfg);
    }

    stream.querySelectorAll('[data-hw-stream-chapter]').forEach(function (sec) {
      mountParagraphCommentsForSection(sec);
    });
    refreshReleaseCountdowns();

    requestProgressTick();
  }

  var PARA_BUBBLE_SVG =
    '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
    '<path d="M3.5 4.5h13a1 1 0 0 1 1 1v8a1 1 0 0 1-1 1H8.5l-3.8 2.8v-2.8H3.5a1 1 0 0 1-1-1v-8a1 1 0 0 1 1-1z"/>' +
    '</svg>';

  function wrapSelectionWithSpoiler(ta) {
    if (!ta) return;
    var start = typeof ta.selectionStart === 'number' ? ta.selectionStart : ta.value.length;
    var end = typeof ta.selectionEnd === 'number' ? ta.selectionEnd : start;
    var selected = String(ta.value || '').slice(start, end) || 'spoiler';
    var before = String(ta.value || '').slice(0, start);
    var after = String(ta.value || '').slice(end);
    ta.value = before + '||' + selected + '||' + after;
    ta.focus();
    if (typeof ta.setSelectionRange === 'function') {
      ta.setSelectionRange(start + 2, start + 2 + selected.length);
    }
    ta.dispatchEvent(new Event('input', { bubbles: true }));
  }

  function renderRichCommentBody(container, rawText) {
    container.textContent = '';
    var str = String(rawText || '');
    if (!str) return;
    var re = /(\|\|[^|\r\n]{1,600}?\|\||>![^\r\n]{1,600}?!<)/g;
    var last = 0;
    var m;
    while ((m = re.exec(str)) !== null) {
      if (m.index > last) {
        container.appendChild(document.createTextNode(str.slice(last, m.index)));
      }
      var token = m[0];
      var inner = token.slice(2, -2);
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'hw-spoiler-inline';
      btn.setAttribute('data-hw-spoiler', '');
      btn.setAttribute('aria-expanded', 'false');
      btn.setAttribute('aria-label', 'Reveal spoiler');
      var span = document.createElement('span');
      span.className = 'hw-spoiler-inline__text';
      span.textContent = inner;
      btn.appendChild(span);
      container.appendChild(btn);
      last = m.index + token.length;
    }
    if (last < str.length) {
      container.appendChild(document.createTextNode(str.slice(last)));
    }
  }

  function parseParagraphCounts(chapterSection) {
    var raw = chapterSection.getAttribute('data-paragraph-counts') || '{}';
    try {
      var parsed = JSON.parse(raw);
      return parsed && typeof parsed === 'object' ? parsed : {};
    } catch (_e) {
      return {};
    }
  }

  function applyParagraphCountsToChapter(chapterSection, countsMap) {
    if (!chapterSection) return;
    var clean = countsMap && typeof countsMap === 'object' ? countsMap : {};
    chapterSection.setAttribute('data-paragraph-counts', JSON.stringify(clean));
    var article = chapterSection.querySelector('[data-hw-reader-article]');
    if (!article) return;
    article.querySelectorAll('[data-hw-para-pill]').forEach(function (pill) {
      var idx = String(pill.getAttribute('data-hw-para-pill') || '');
      var n = Number(clean[idx] || 0) || 0;
      var numEl = pill.querySelector('.hw-para-comment-pill__n');
      if (numEl) numEl.textContent = n > 0 ? String(n) : '+';
      pill.classList.toggle('has-comments', n > 0);
      pill.classList.toggle('is-zero', n <= 0);
      pill.setAttribute(
        'aria-label',
        n > 0 ? n + (n === 1 ? ' comment on paragraph ' : ' comments on paragraph ') + (Number(idx) + 1) : 'Comment on paragraph ' + (Number(idx) + 1)
      );
    });
  }

  function recomputeParagraphCountsFromCache(chapterSection, addedComment) {
    var counts = parseParagraphCounts(chapterSection);
    if (Array.isArray(chapterSection._hwCommentsCache)) {
      counts = {};
      chapterSection._hwCommentsCache.forEach(function (c) {
        var pi = c && c.paragraph_index != null ? Number(c.paragraph_index) : -1;
        if (Number.isFinite(pi) && pi >= 0) {
          counts[String(pi)] = (Number(counts[String(pi)]) || 0) + 1;
        }
      });
    } else if (addedComment && Number(addedComment.paragraph_index) >= 0) {
      var k = String(Number(addedComment.paragraph_index));
      counts[k] = (Number(counts[k]) || 0) + 1;
    }
    applyParagraphCountsToChapter(chapterSection, counts);
  }

  function paragraphSnippet(pEl) {
    var clone = pEl.cloneNode(true);
    clone.querySelectorAll('[data-hw-para-pill], .hw-ap-decoy, [data-hw-ap-wm]').forEach(function (el) {
      el.remove();
    });
    var text = String(clone.textContent || '').replace(/\s+/g, ' ').trim();
    return text.length > 140 ? text.slice(0, 137) + '…' : text;
  }

  function mountParagraphCommentsForSection(chapterSection) {
    if (!chapterSection) return;
    var article = chapterSection.querySelector('[data-hw-reader-article]');
    if (!article || article.getAttribute('data-hw-paras-mounted') === '1') return;
    article.setAttribute('data-hw-paras-mounted', '1');
    var counts = parseParagraphCounts(chapterSection);
    var pIdx = 0;
    Array.prototype.slice.call(article.querySelectorAll('p')).forEach(function (p) {
      if (p.closest('.hw-para-thread-box, .hw-rd-author-note, blockquote > cite')) return;
      var txt = String(p.textContent || '').replace(/\s+/g, '');
      if (txt.length < 2) return;
      var myIdx = pIdx++;
      p.classList.add('hw-rd-para');
      p.setAttribute('data-hw-para-idx', String(myIdx));
      var n = Number(counts[String(myIdx)] || 0) || 0;
      var pill = document.createElement('button');
      pill.type = 'button';
      pill.className = 'hw-para-comment-pill ' + (n > 0 ? 'has-comments' : 'is-zero');
      pill.setAttribute('data-hw-para-pill', String(myIdx));
      pill.setAttribute('aria-expanded', 'false');
      pill.setAttribute(
        'aria-label',
        n > 0 ? n + (n === 1 ? ' comment on paragraph ' : ' comments on paragraph ') + (myIdx + 1) : 'Comment on paragraph ' + (myIdx + 1)
      );
      pill.innerHTML = PARA_BUBBLE_SVG + '<span class="hw-para-comment-pill__n">' + (n > 0 ? String(n) : '+') + '</span>';
      p.appendChild(pill);
    });
  }

  function ensureChapterCommentsLoaded(chapterSection) {
    if (Array.isArray(chapterSection._hwCommentsCache)) {
      return Promise.resolve(chapterSection._hwCommentsCache);
    }
    var cfg = window.HearthWriteChapterReader || {};
    var cid = String(chapterSection.getAttribute('data-chapter-id') || '');
    if (!cid) return Promise.resolve([]);
    return postDiscussionAction(cfg, 'hw_get_chapter_comments', { chapter_id: cid }).then(function (res) {
      var rows = res && res.success && res.data && Array.isArray(res.data.comments) ? res.data.comments : [];
      chapterSection._hwCommentsCache = rows.slice();
      if (res && res.data && res.data.paragraph_counts) {
        applyParagraphCountsToChapter(chapterSection, res.data.paragraph_counts);
      } else {
        recomputeParagraphCountsFromCache(chapterSection);
      }
      var disc = chapterSection.querySelector('[data-reader-discussion]');
      var list = disc ? disc.querySelector('[data-discussion-comments]') : null;
      if (list) {
        renderThreadedCommentsIntoList(list, rows, 'newest');
        updateDiscussionCommentCount(disc);
      }
      return chapterSection._hwCommentsCache;
    }).catch(function () {
      chapterSection._hwCommentsCache = [];
      return [];
    });
  }

  function resolveStreamChapterFromNode(node) {
    if (!node) return null;
    if (node.matches && node.matches('[data-hw-stream-chapter]')) return node;
    var direct = node.closest ? node.closest('[data-hw-stream-chapter]') : null;
    if (direct) return direct;
    var box = (node.matches && node.matches('.hw-para-thread-box'))
      ? node
      : (node.closest ? node.closest('.hw-para-thread-box') : null);
    if (box) {
      if (box._hwChapterSection && box._hwChapterSection.isConnected) return box._hwChapterSection;
      var cid = String(box.getAttribute('data-chapter-id') || '');
      if (cid) return document.querySelector('[data-hw-stream-chapter][data-chapter-id="' + cid + '"]');
    }
    return null;
  }

  function findOpenParagraphBox(chapterSection, paraIdx) {
    if (!chapterSection) return null;
    var cid = String(chapterSection.getAttribute('data-chapter-id') || '');
    var sel = '.hw-para-thread-box';
    if (cid) sel += '[data-chapter-id="' + cid + '"]';
    if (paraIdx != null) sel += '[data-para-box-idx="' + String(paraIdx) + '"]';
    return chapterSection.querySelector(sel) || document.querySelector(sel);
  }

  function closeAllParagraphBoxes(exceptBox) {
    document.querySelectorAll('.hw-para-thread-box').forEach(function (box) {
      if (exceptBox && box === exceptBox) return;
      var prevIdx = box.getAttribute('data-para-box-idx');
      var ch = resolveStreamChapterFromNode(box);
      if (ch && prevIdx != null) {
        var p = ch.querySelector('[data-hw-para-idx="' + prevIdx + '"]');
        if (p) p.classList.remove('is-para-open');
        var pill = ch.querySelector('[data-hw-para-pill="' + prevIdx + '"]');
        if (pill) pill.setAttribute('aria-expanded', 'false');
      }
      box.remove();
    });
  }

  function renderCommentsIntoParagraphBox(box, chapterSection, paraIdx) {
    var listEl = box.querySelector('[data-para-comments-list]');
    if (!listEl) return;
    var all = Array.isArray(chapterSection._hwCommentsCache) ? chapterSection._hwCommentsCache : [];
    var matchingIds = new Set();
    all.forEach(function (c) {
      if (Number(c.paragraph_index) === paraIdx) matchingIds.add(Number(c.id));
    });
    // Include replies whose parent belongs to this paragraph
    var added = true;
    while (added) {
      added = false;
      all.forEach(function (c) {
        if (!matchingIds.has(Number(c.id)) && c.parent_id && matchingIds.has(Number(c.parent_id))) {
          matchingIds.add(Number(c.id));
          added = true;
        }
      });
    }
    var subset = all.filter(function (c) {
      return matchingIds.has(Number(c.id)) || Number(c.paragraph_index) === paraIdx;
    });
    var titleCount = box.querySelector('[data-para-box-count]');
    if (titleCount) titleCount.textContent = String(subset.length);
    renderThreadedCommentsIntoList(listEl, subset, 'oldest');
  }

  function refreshOpenParagraphBox(chapterSection) {
    if (!chapterSection) return;
    var box = findOpenParagraphBox(chapterSection);
    if (!box) return;
    var idx = Number(box.getAttribute('data-para-box-idx'));
    if (Number.isFinite(idx) && idx >= 0) {
      renderCommentsIntoParagraphBox(box, chapterSection, idx);
    }
  }

  function isDistractionFreeActive() {
    return (
      document.body.classList.contains('hw-distraction-free') ||
      Boolean(document.querySelector('.hw-chapter-reader.is-distraction-free'))
    );
  }

  function openParagraphThreadBox(chapterSection, pEl, paraIdx) {
    if (isDistractionFreeActive() || document.body.classList.contains('hw-distraction-free')) return;
    var existing = findOpenParagraphBox(chapterSection, paraIdx);
    if (existing) {
      closeAllParagraphBoxes();
      return;
    }
    closeAllParagraphBoxes();
    pEl.classList.add('is-para-open');
    var pill = pEl.querySelector('[data-hw-para-pill]');
    if (pill) pill.setAttribute('aria-expanded', 'true');

    var chapterId = String(chapterSection.getAttribute('data-chapter-id') || '');
    var pClone = pEl.cloneNode(true);
    pClone.querySelectorAll('[data-hw-para-pill], .hw-ap-decoy, [data-hw-ap-wm]').forEach(function (n) { n.remove(); });
    var excerptRaw = String(pClone.textContent || '').replace(/\s+/g, ' ').trim();
    var excerpt = excerptRaw.length > 140 ? excerptRaw.slice(0, 137) + '\u2026' : excerptRaw;
    var box = document.createElement('aside');
    box.className = 'hw-para-thread-box hw-reader-discussion hw-reader-discussion--hearth';
    box.setAttribute('data-para-box-idx', String(paraIdx));
    box.setAttribute('data-reader-discussion', '');
    box.setAttribute('data-chapter-id', chapterId);
    box.innerHTML =
      '<header class="hw-para-thread-box__head">' +
        '<span class="hw-para-thread-box__tag">\u00b6 Paragraph ' + String(paraIdx + 1) + '</span>' +
        '<span class="hw-para-thread-box__count" data-para-box-count>0</span>' +
        '<button type="button" class="hw-para-thread-box__close" data-para-box-close aria-label="Close paragraph comments">\u00d7</button>' +
      '</header>' +
      (excerpt ? '<blockquote class="hw-para-thread-box__quote">' + escapeHtml(excerpt) + '</blockquote>' : '') +
      '<div class="hw-para-thread-box__list hw-discussion-comments" data-para-comments-list>' +
        '<div class="hw-chapter-discussion-empty">Loading comments…</div>' +
      '</div>' +
      '<form class="hw-para-thread-box__form hw-discussion-composer" data-para-comment-form data-para-idx="' + String(paraIdx) + '" data-compose-max="2000">' +
        '<textarea name="para_comment" rows="2" maxlength="2000" data-discussion-compose data-para-input placeholder="Leave a comment on paragraph ' + String(paraIdx + 1) + '…"></textarea>' +
        '<div class="hw-discussion-composer__bar">' +
          '<button type="button" class="hw-discussion-composer__ibtn" data-discussion-spoiler title="Wrap spoiler ||text||" aria-label="Insert spoiler tag">' +
            '<span class="hw-icon hw-icon-spoiler" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3l18 18"/><path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A10.6 10.6 0 0 1 12 5c5.2 0 9.3 3.6 10.5 7-0.5 1.4-1.4 2.8-2.6 3.9"/><path d="M6.2 6.3C4.3 7.6 2.9 9.6 2 12c1.2 3.4 5.3 7 10.5 7 1.8 0 3.5-0.4 5-1.2"/></svg></span>' +
          '</button>' +
          '<span class="hw-discussion-composer__sp" aria-hidden="true"></span>' +
          '<span class="hw-discussion-composer__count" data-discussion-char-count>0 / 2000</span>' +
          '<button type="submit" class="hw-discussion-composer__send" aria-label="Post paragraph comment" disabled>' + SEND_GLYPH + '</button>' +
        '</div>' +
      '</form>';

    box._hwChapterSection = chapterSection;
    if (window.innerWidth >= 1024) {
      // Mount outside .hw-reader-stream (whose filter: brightness(...) traps position: fixed)
      var readerHost = chapterSection.closest('.hw-chapter-reader') || document.body;
      readerHost.appendChild(box);
    } else {
      pEl.insertAdjacentElement('afterend', box);
    }
    ensureChapterCommentsLoaded(chapterSection).then(function () {
      if (!box.isConnected) return;
      renderCommentsIntoParagraphBox(box, chapterSection, paraIdx);
    });
    var ta = box.querySelector('textarea');
    if (ta) ta.focus({ preventScroll: true });
  }

  function refreshReleaseCountdowns() {
    var nowSec = Math.floor(Date.now() / 1000);
    document.querySelectorAll('[data-hw-release-ts]').forEach(function (el) {
      var ts = Number(el.getAttribute('data-hw-release-ts') || 0);
      if (!ts || ts <= nowSec) return;
      var diff = Math.max(60, ts - nowSec);
      var d = Math.floor(diff / 86400);
      var h = Math.floor((diff % 86400) / 3600);
      var m = Math.max(1, Math.floor((diff % 3600) / 60));
      var rel = d > 0 ? (h > 0 ? d + 'd ' + h + 'h' : d + 'd') : (h > 0 ? h + 'h ' + m + 'm' : m + 'm');
      var cur = String(el.textContent || '');
      var replaced = cur.replace(/\(in [^)]+\)/, '(in ' + rel + ')');
      if (replaced !== cur) el.textContent = replaced;
    });
  }

  document.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-hw-distraction-toggle]')) {
      window.setTimeout(function () {
        if (isDistractionFreeActive() || document.body.classList.contains('hw-distraction-free')) {
          closeAllParagraphBoxes();
        }
      }, 20);
      return;
    }

    var closePara = ev.target.closest('[data-para-box-close]');
    if (closePara) {
      ev.preventDefault();
      closeAllParagraphBoxes();
      return;
    }

    var pill = ev.target.closest('[data-hw-para-pill]');
    if (pill) {
      ev.preventDefault();
      ev.stopPropagation();
      var pFromPill = pill.closest('[data-hw-para-idx]');
      var chFromPill = pill.closest('[data-hw-stream-chapter]');
      if (pFromPill && chFromPill) {
        openParagraphThreadBox(chFromPill, pFromPill, Number(pill.getAttribute('data-hw-para-pill') || 0));
      }
      return;
    }

    // Click directly on a paragraph in reader prose to view/leave a paragraph comment
    var para = ev.target.closest('[data-hw-reader-article] p[data-hw-para-idx]');
    if (para && !ev.target.closest('a, button, input, textarea, [data-hw-spoiler], .hw-para-thread-box')) {
      if (isDistractionFreeActive() || document.body.classList.contains('hw-distraction-free')) return;
      var sel = window.getSelection ? String(window.getSelection().toString() || '').trim() : '';
      if (sel.length > 0) return;
      var chWrap = para.closest('[data-hw-stream-chapter]');
      if (chWrap) {
        openParagraphThreadBox(chWrap, para, Number(para.getAttribute('data-hw-para-idx') || 0));
      }
      return;
    }

    // Poll option vote
    var pollOpt = ev.target.closest('[data-hw-poll-vote]');
    if (pollOpt) {
      ev.preventDefault();
      var pollRoot = pollOpt.closest('[data-hw-chapter-poll]');
      if (!pollRoot || pollRoot.getAttribute('data-busy') === '1') return;
      var cidPoll = Number(pollRoot.getAttribute('data-chapter-id') || 0);
      var optIdx = Number(pollOpt.getAttribute('data-hw-poll-vote') || 0);
      var restUrl = String(pollRoot.getAttribute('data-rest-url') || '');
      var pollCfg = window.HearthWriteChapterReader || {};
      var pollTracking = window.HearthwriteChapter || {};
      var pollCore = window.HearthwriteCore || {};
      var noncePoll = String(
        pollRoot.getAttribute('data-nonce') ||
        pollTracking.nonce ||
        pollCfg.likeNonce ||
        pollCfg.discussionNonce ||
        pollCfg.nonce ||
        pollCore.nonce ||
        ''
      );
      var restNoncePoll = String(pollRoot.getAttribute('data-rest-nonce') || '');
      if (!cidPoll || !restUrl || (!noncePoll && !restNoncePoll)) return;
      pollRoot.setAttribute('data-busy', '1');
      var pollHeaders = { 'Content-Type': 'application/json' };
      if (noncePoll) pollHeaders['X-HW-Nonce'] = noncePoll;
      if (restNoncePoll) pollHeaders['X-WP-Nonce'] = restNoncePoll;
      fetch(restUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: pollHeaders,
        body: JSON.stringify({ chapter_id: cidPoll, option_index: optIdx, nonce: noncePoll })
      })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          var st = data && data.poll;
          if (!st || !Array.isArray(st.options)) return;
          pollRoot.classList.add('has-voted');
          st.options.forEach(function (o) {
            var b = pollRoot.querySelector('[data-hw-poll-vote="' + String(o.index) + '"]');
            if (!b) return;
            var mine = Number(st.my_vote) === Number(o.index);
            b.classList.toggle('is-selected', mine);
            b.setAttribute('aria-pressed', mine ? 'true' : 'false');
            b.style.setProperty('--poll-pct', String(o.pct || 0) + '%');
            var pctEl = b.querySelector('[data-hw-poll-pct]');
            if (pctEl) pctEl.textContent = String(o.pct || 0) + '%';
          });
          var metaEl = pollRoot.querySelector('[data-hw-poll-meta]');
          if (metaEl) {
            var tv = Number(st.total_votes || 0);
            metaEl.textContent = tv.toLocaleString() + (tv === 1 ? ' vote' : ' votes');
          }
        })
        .catch(function () {})
        .finally(function () {
          pollRoot.removeAttribute('data-busy');
        });
      return;
    }

    // Caught-up card: Follow story toggle
    var cuFollow = ev.target.closest('[data-hw-caughtup-follow]');
    if (cuFollow) {
      ev.preventDefault();
      var sidCu = Number(cuFollow.getAttribute('data-story-id') || 0);
      var cfgCu = window.HearthWriteChapterReader || {};
      var ajaxCu = discussionAjaxConfig(cfgCu);
      if (!sidCu || !ajaxCu.ajaxUrl || !ajaxCu.nonce) return;
      cuFollow.disabled = true;
      var fd = new URLSearchParams();
      fd.set('action', 'hw_toggle_interaction');
      fd.set('nonce', ajaxCu.nonce);
      fd.set('story_id', String(sidCu));
      fd.set('type', 'follow');
      fetch(ajaxCu.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: fd
      })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res || res.success === false) return;
          var active = !!(res.data ? res.data.active : !cuFollow.classList.contains('is-active'));
          cuFollow.classList.toggle('is-active', active);
          cuFollow.setAttribute('aria-pressed', active ? 'true' : 'false');
          var lbl = cuFollow.querySelector('[data-hw-caughtup-follow-label]');
          if (lbl) lbl.textContent = active ? 'Following for updates' : 'Follow for next chapter';
        })
        .catch(function () {})
        .finally(function () {
          cuFollow.disabled = false;
        });
      return;
    }

    // Caught-up card: Open chapter discussion
    var cuDiscuss = ev.target.closest('[data-hw-caughtup-discuss]');
    if (cuDiscuss) {
      ev.preventDefault();
      var chCu = cuDiscuss.closest('[data-hw-stream-chapter]');
      var discSec = chCu ? chCu.querySelector('[data-reader-discussion]:not(.hw-para-thread-box)') : null;
      if (discSec) {
        var tog = discSec.querySelector('[data-discussion-toggle]');
        if (tog && tog.getAttribute('aria-expanded') === 'false') {
          toggleDiscussion(discSec);
        }
        discSec.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
      return;
    }

    // Caught-up card: Share story link (?ref=chapter_end)
    var cuShare = ev.target.closest('[data-hw-caughtup-share]');
    if (cuShare) {
      ev.preventDefault();
      var shareUrl = String(cuShare.getAttribute('data-share-url') || window.location.href);
      var lbl = cuShare.querySelector('[data-hw-caughtup-share-label]');
      var prev = lbl ? lbl.textContent : '';
      var done = function () {
        if (lbl) {
          lbl.textContent = 'Link copied';
          window.setTimeout(function () {
            lbl.textContent = prev || 'Share story';
          }, 2200);
        }
      };
      if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        navigator.clipboard.writeText(shareUrl).then(done).catch(function () {});
      } else {
        try {
          var tmp = document.createElement('input');
          tmp.value = shareUrl;
          document.body.appendChild(tmp);
          tmp.select();
          document.execCommand('copy');
          document.body.removeChild(tmp);
          done();
        } catch (e) {}
      }
      return;
    }
  });

  document.addEventListener('submit', async function (ev) {
    var paraForm = ev.target.closest('[data-para-comment-form]');
    if (!paraForm) return;
    ev.preventDefault();
    var box = paraForm.closest('.hw-para-thread-box');
    var chSection = resolveStreamChapterFromNode(box || paraForm);
    var ta = paraForm.querySelector('textarea[name="para_comment"]');
    var content = ta && ta.value ? ta.value.trim() : '';
    var paraIdx = Number(paraForm.getAttribute('data-para-idx'));
    if (!box || !chSection || !content || !Number.isFinite(paraIdx) || paraIdx < 0) return;

    var chapterId = String(chSection.getAttribute('data-chapter-id') || '');
    var storyId = String(chSection.getAttribute('data-story-id') || '');
    if (!storyId || storyId === '0') {
      var rootEl = document.querySelector('.hw-chapter-reader[data-hw-story-id]');
      if (rootEl) storyId = String(rootEl.getAttribute('data-hw-story-id') || '');
    }
    var pEl = chSection.querySelector('[data-hw-para-idx="' + String(paraIdx) + '"]');
    var quote = pEl ? paragraphSnippet(pEl) : '';
    var cfg = window.HearthWriteChapterReader || {};
    var ajaxCfg = discussionAjaxConfig(cfg);
    if (!ajaxCfg.ajaxUrl || !ajaxCfg.nonce) return;

    var sendBtn = paraForm.querySelector('[type="submit"]');
    if (sendBtn) sendBtn.disabled = true;

    try {
      var body = new URLSearchParams();
      body.set('action', 'hw_submit_chapter_comment');
      body.set('nonce', ajaxCfg.nonce);
      body.set('chapter_id', chapterId);
      body.set('story_id', storyId || '0');
      body.set('paragraph_index', String(paraIdx));
      body.set('paragraph_quote', quote);
      body.set('content', content);

      var res = await fetch(ajaxCfg.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body
      });
      var json = await res.json();
      if (json && json.success && json.data && json.data.comment) {
        var savedComment = json.data.comment;
        var bottomDisc = chSection.querySelector('[data-reader-discussion]:not(.hw-para-thread-box)');
        if (bottomDisc) {
          appendLocalDiscussionComment(bottomDisc, content, true, savedComment);
        }
        if (!Array.isArray(chSection._hwCommentsCache)) chSection._hwCommentsCache = [];
        var alreadyCached = chSection._hwCommentsCache.some(function (c) {
          return Number(c.id) === Number(savedComment.id);
        });
        if (!alreadyCached) {
          chSection._hwCommentsCache.push(savedComment);
        }
        if (json.data.paragraph_counts) {
          applyParagraphCountsToChapter(chSection, json.data.paragraph_counts);
        } else {
          recomputeParagraphCountsFromCache(chSection);
        }
        ta.value = '';
        syncDiscussionCharCount(paraForm);
        renderCommentsIntoParagraphBox(box, chSection, paraIdx);
      } else {
        notifyDiscussion((json && json.data && json.data.message) || 'Could not post comment.', 'err');
      }
    } catch (_err) {
      notifyDiscussion('Could not post comment.', 'err');
    } finally {
      if (sendBtn && ta && ta.value.trim().length > 0) sendBtn.disabled = false;
    }
  });

  function hydrateAdSenseUnits(scope) {
    var rootEl = scope || document;
    var units = rootEl.querySelectorAll('ins.adsbygoogle[data-hw-adsense-unit]');
    if (!units || !units.length) return;
    units.forEach(function (ins) {
      if (ins.getAttribute('data-hw-adsense-pushed') === '1' || ins.getAttribute('data-adsbygoogle-status')) {
        return;
      }
      ins.setAttribute('data-hw-adsense-pushed', '1');
      var container = ins.closest ? ins.closest('[data-hw-adsense-container]') : null;
      var collapseIfUnfilled = function () {
        if (container && ins.getAttribute('data-ad-status') === 'unfilled') {
          container.classList.add('is-unfilled');
        }
      };
      if (typeof MutationObserver !== 'undefined' && container) {
        var obs = new MutationObserver(function () {
          if (ins.getAttribute('data-ad-status') === 'unfilled') {
            container.classList.add('is-unfilled');
            obs.disconnect();
          } else if (ins.getAttribute('data-ad-status') === 'filled') {
            container.classList.remove('is-unfilled');
            obs.disconnect();
          }
        });
        obs.observe(ins, { attributes: true, attributeFilter: ['data-ad-status'] });
      }
      try {
        (window.adsbygoogle = window.adsbygoogle || []).push({});
      } catch (_e) {
        if (container) container.classList.add('is-unfilled');
      }
      collapseIfUnfilled();
    });
  }

  function initMobileReaderChrome() {
    var mq = window.matchMedia('(max-width: 767px), (max-height: 500px) and (max-width: 960px) and (hover: none)');
    var lastY = window.scrollY || 0;
    var ticking = false;
    var sync = function () {
      ticking = false;
      if (!mq.matches) {
        document.body.classList.remove('hw-rd-chrome-tucked');
        return;
      }
      var y = Math.max(0, window.scrollY || 0);
      var sheetOpen = !!document.querySelector('.hw-rd-sheet:not([hidden])');
      if (sheetOpen || y < 64) {
        document.body.classList.remove('hw-rd-chrome-tucked');
      } else if (y - lastY > 14) {
        document.body.classList.add('hw-rd-chrome-tucked');
      } else if (lastY - y > 10) {
        document.body.classList.remove('hw-rd-chrome-tucked');
      }
      lastY = y;
    };
    window.addEventListener('scroll', function () {
      if (!ticking) {
        ticking = true;
        window.requestAnimationFrame(sync);
      }
    }, { passive: true });
    if (mq.addEventListener) mq.addEventListener('change', sync);
  }

  function bootReaderAndAds() {
    init();
    initMobileReaderChrome();
    hydrateAdSenseUnits(document);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootReaderAndAds);
  } else {
    bootReaderAndAds();
  }
})();
