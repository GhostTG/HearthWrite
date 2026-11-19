/**
 * Room story page, Band A with scroll-to-read (r8).
 *
 * Loaded after HearthWriteRoomStory.js and HearthWriteChapterReader.js on Room
 * story pages that render .hw-story-page--band.
 *
 * 1. Scroll morph. The band collapses into a fixed reader bar (58px, 50px on
 *    phone), the cover docks into the bar, and the band progress becomes the
 *    bar's full-width track. Geometry (band layer, cover, track) is measured
 *    here every frame. Opacity work (copy fade, bar fade, side handoff) runs
 *    on CSS scroll / view timelines when the browser has them (html.hw-rs-tl);
 *    otherwise this script sets the same values. Fully reversible.
 * 2. Reading state. When the embedded chapter reaches eye level the reader
 *    root gets data-hw-reading="1": the chapter stream may then update the URL
 *    and title. The story page renders ONE chapter (no prefetch or append);
 *    its end hands off to the custom reader with a "Next chapter" pill.
 *    Scrolling back up restores the story URL and title.
 * 3. Reading milestones for streamed chapters: open, 25/50/75/90, complete and
 *    time, per chapter section, through the same AJAX actions and session key
 *    as the chapter page tracker.
 * 4. Contents preview (rows around the reader's place), All chapters, hash
 *    links to tabs, Continue / Story scroll links, cover overhang.
 *
 * Reduced motion: every step snaps to its end state.
 */
(function () {
  'use strict';

  var page = document.querySelector('.hw-story-page--band');
  if (!page) return;

  var docEl = document.documentElement;
  var shell = page.querySelector('.hw-rs--band');
  var band = page.querySelector('[data-hw-rs-band]');
  var read = page.querySelector('[data-hw-rs-read]');
  var stream = read ? read.querySelector('[data-hw-reader-stream]') : null;
  var bg = page.querySelector('[data-hw-rs-bandbg]');
  var dock = page.querySelector('[data-hw-rs-dock]');
  var rbar = page.querySelector('[data-hw-rs-rbar]');
  var rbarIn = rbar ? rbar.querySelector('.hw-rs-rbar__in') : null;
  var slot = rbar ? rbar.querySelector('[data-hw-rs-slot]') : null;
  var track = rbar ? rbar.querySelector('.hw-rs-rbar__track') : null;
  var rbarCh = rbar ? rbar.querySelector('[data-hw-rs-rbar-ch]') : null;
  var cover = band ? band.querySelector('.hw-rs-band__cover > *') : null;
  var bandTrack = band ? band.querySelector('[data-hw-rs-band-track]') : null;
  var copy = band ? band.querySelector('.hw-rs-band__copy') : null;
  var storySides = [].slice.call(page.querySelectorAll('.hw-rs-side--story'));
  var readerSides = [].slice.call(page.querySelectorAll('.hw-rs-side--reader'));
  var cfg = window.HWRoomStoryBand || {};
  var reduceMq = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : { matches: false };
  var storyUrl = shell ? String(shell.getAttribute('data-hw-story-url') || '') : '';
  var storyTitle = document.title;

  var supportsTimeline = !!(window.CSS && CSS.supports && CSS.supports('animation-timeline: scroll()') && CSS.supports('timeline-scope: --hw-rs-read'));
  var morph = !!(shell && band && read && stream && bg && rbar && rbarIn);

  function clamp(v) { return v < 0 ? 0 : v > 1 ? 1 : v; }
  function ease(t) { return t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2; }
  function lerp(a, b, t) { return a + (b - a) * t; }
  function reduced() { return !!reduceMq.matches; }

  /* ---------------- geometry ---------------- */
  var NAV = 68;
  var BH = 58;
  var H = 0;
  var SPAN = 1;
  var OFF = 0;
  var COVW = 260;
  var phone = false;
  var header = document.querySelector('.hw-site-header, .hw-global-nav');

  var adminBar = document.getElementById('wpadminbar');

  // WP admin bar: fixed at 32px (46px at <=782px) but static below 600px, where it
  // scrolls away. Read its live box so the bar never tucks underneath it.
  function adminBottom() {
    if (!adminBar || !document.body.classList.contains('admin-bar')) return 0;
    var cs = window.getComputedStyle(adminBar);
    if (cs.display === 'none' || cs.position !== 'fixed') return 0;
    return Math.max(0, adminBar.getBoundingClientRect().bottom);
  }

  function navBottom() {
    var ab = adminBottom();
    if (!header) return Math.max(NAV, ab);
    var r = header.getBoundingClientRect();
    if (r.height <= 0) return ab;
    return Math.max(ab, r.bottom);
  }

  function measure() {
    if (!band) return;
    phone = window.innerWidth <= 720;
    BH = phone ? 50 : 58;
    NAV = navBottom();
    H = band.offsetHeight;
    var bandDocTop = band.getBoundingClientRect().top + window.scrollY;
    OFF = Math.max(0, bandDocTop - NAV);
    SPAN = Math.max(1, H - BH);
    page.style.setProperty('--hw-rs-span', SPAN + 'px');
    page.style.setProperty('--hw-rs-off', OFF + 'px');
    if (cover) {
      var cr = cover.getBoundingClientRect();
      COVW = cr.width || COVW;
      if (dock) dock.style.width = COVW + 'px';
      // Cover overhang below the band: the left column starts under it.
      var br = band.getBoundingClientRect();
      var hang = phone ? 0 : Math.max(0, Math.round(cr.bottom - br.bottom));
      page.style.setProperty('--hw-rs-hang', hang + 'px');
    }
  }

  /* ---------------- reading state ---------------- */
  var reading = false;

  function activeSection() {
    if (!stream) return null;
    var list = stream.querySelectorAll('[data-hw-stream-chapter]');
    var mid = window.innerHeight * 0.4;
    var best = null;
    for (var i = 0; i < list.length; i++) {
      var r = list[i].getBoundingClientRect();
      if (r.top <= mid && r.bottom > mid) return list[i];
      if (r.top <= mid) best = list[i];
    }
    return best || list[0] || null;
  }

  function sectionTitle(section) {
    var t = section ? section.querySelector('.hw-chapter-main__title') : null;
    return t ? String(t.textContent || '').trim() : '';
  }

  function setReading(on) {
    if (on === reading) return;
    reading = on;
    shell.setAttribute('data-hw-reading', on ? '1' : '0');
    page.classList.toggle('is-reading', on);
    var section = activeSection();
    try {
      if (on && section) {
        var url = String(section.getAttribute('data-chapter-url') || section.getAttribute('data-permalink') || '');
        if (url) window.history.replaceState(window.history.state, '', url);
        var title = sectionTitle(section);
        if (title) document.title = title + ' | Hearthwrite';
      } else if (!on && storyUrl) {
        window.history.replaceState(window.history.state, '', storyUrl);
        document.title = storyTitle;
      }
    } catch (_e) {
      // replaceState can fail on file:// previews; the page still works.
    }
    if (typeof shell._hwRequestProgressTick === 'function') shell._hwRequestProgressTick();
    if (on) {
      tracker.start();
    } else {
      tracker.pause();
      window.requestAnimationFrame(mirrorBand);
    }
  }

  // Until reading starts the bar mirrors the band's book % so the carried track does not jump.
  function mirrorBand() {
    if (!bandTrack || !rbar) return;
    var bandFill = bandTrack.querySelector('i');
    var bandPct = bandFill ? parseFloat(bandFill.style.width) : NaN;
    if (!isFinite(bandPct)) return;
    page.querySelectorAll('[data-hw-book-progress-fill]').forEach(function (el) { el.style.width = bandPct + '%'; });
    page.querySelectorAll('[data-hw-book-progress-pct]').forEach(function (el) { el.textContent = window.HWProgress.text(bandPct); });
  }

  /* ---------------- frame ---------------- */
  var lastBarOn = null;
  var lastDocking = null;

  function frame() {
    if (!morph) return;
    var vh = window.innerHeight;
    var vw = docEl.clientWidth || window.innerWidth;
    NAV = navBottom();
    // The global nav tucks away on scroll down; the bar and sticky sides follow it.
    rbar.style.top = NAV + 'px';
    page.style.setProperty('--hw-rs-navnow', NAV + 'px');
    var y = window.scrollY - OFF;
    // Collapse progress from geometry: 0 with the band at rest, 1 when its
    // bottom meets the bar's bottom edge. Stays right while the nav tucks.
    var br = band.getBoundingClientRect();
    var p = clamp(1 - (br.bottom - (NAV + BH)) / SPAN);
    if (y <= 0) p = 0;
    var snap = reduced();
    if (snap) p = p >= 0.5 ? 1 : 0;
    var e = snap ? p : ease(p);

    // Band colour: follows the band until it reaches bar height, then holds as the bar.
    /* At rest the tint runs up behind the clear nav. Once the band reaches the bar, it follows the bar. */
    var navTop = Math.max(0, NAV - ((header && header.offsetHeight) || 68));
    var t = br.top > NAV ? navTop : Math.max(NAV, br.top);
    var b = Math.max(NAV + BH, br.bottom);
    bg.style.top = t + 'px';
    bg.style.height = Math.max(0, b - t) + 'px';

    // Copy fades first so nothing sits under the bar.
    var co = snap ? (p >= 1 ? 0 : 1) : 1 - clamp(p / 0.62);
    if (!supportsTimeline || snap) {
      for (var i = 0; i < copy.children.length; i++) copy.children[i].style.opacity = String(co);
    }

    // Cover docks into the bar slot.
    var docking = y > 0.5;
    if (docking !== lastDocking) {
      page.classList.toggle('is-docking', docking);
      lastDocking = docking;
    }
    if (dock && cover && slot && docking) {
      var r = cover.getBoundingClientRect();
      var s = slot.getBoundingClientRect();
      var x = lerp(r.left, s.left, e);
      var yy = lerp(r.top, s.top, e);
      var w = lerp(r.width, s.width, e);
      yy = Math.max(yy, NAV + ((BH - s.height) / 2) * e);
      dock.style.transform = 'translate(' + x.toFixed(2) + 'px,' + yy.toFixed(2) + 'px) scale(' + (w / COVW).toFixed(4) + ')';
    }

    // Progress carries from the band to a full-width track on the bar's lower edge.
    if (track) {
      var floorY = NAV + BH - 6;
      if (bandTrack && docking) {
        var q = bandTrack.getBoundingClientRect();
        var tx = lerp(q.left, 0, e);
        var ty = Math.max(lerp(q.top, floorY, e), floorY);
        var tw = lerp(q.width, vw, e);
        track.style.transform = 'translate(' + tx.toFixed(2) + 'px,' + ty.toFixed(2) + 'px)';
        track.style.width = tw.toFixed(2) + 'px';
        track.style.borderRadius = lerp(3, 0, e).toFixed(2) + 'px';
        track.style.opacity = '1';
      } else if (bandTrack) {
        track.style.opacity = '0';
      } else {
        track.style.transform = 'translate(0px,' + floorY + 'px)';
        track.style.width = vw + 'px';
        track.style.borderRadius = '0px';
        track.style.opacity = String(clamp((p - 0.7) / 0.3));
      }
    }

    // Bar content fades in at the end of the collapse.
    var bo = clamp((p - 0.72) / 0.28);
    // JS-driven (not a scroll() timeline) so it lands exactly as the band meets the bar.
    rbarIn.style.opacity = String(bo);
    var barOn = bo > 0.5;
    if (barOn !== lastBarOn) {
      page.classList.toggle('is-bar', barOn);
      lastBarOn = barOn;
    }

    // Side columns hand over from story to reader as the chapter reaches eye level.
    var rt = read.getBoundingClientRect().top;
    var k = clamp((vh * 0.8 - rt) / (vh * 0.55));
    if (snap) k = k >= 0.5 ? 1 : 0;
    var ke = snap ? k : ease(k);
    // r6: the inline chapter is one column below the story columns; with no reader sides
    // there is nothing to hand over to, so the story sides simply scroll away.
    if ((!supportsTimeline || snap) && readerSides.length) {
      storySides.forEach(function (el) {
        var dir = el.closest('.hw-rs-left') ? -1 : 1;
        el.style.opacity = String(1 - ke);
        el.style.transform = snap ? '' : 'translateX(' + (dir * 28 * ke).toFixed(2) + 'px)';
      });
      readerSides.forEach(function (el) {
        el.style.opacity = String(ke);
        el.style.transform = snap ? '' : 'translateY(' + (16 * (1 - ke)).toFixed(2) + 'px)';
      });
    }
    setReading(k > 0.5);
  }

  var queued = false;
  function tick() {
    if (queued) return;
    queued = true;
    window.requestAnimationFrame(function () {
      queued = false;
      frame();
      tracker.check();
    });
  }

  /* ---------------- reading milestones (streamed chapters) ---------------- */
  var tracker = (function () {
    var storyId = shell ? String(shell.getAttribute('data-hw-story-id') || '0') : '0';
    var ajaxUrl = String(cfg.ajaxUrl || '');
    var nonce = String(cfg.nonce || '');
    var TIMEOUT = 30 * 60 * 1000;
    var key = 'hw_story_session_' + storyId;
    var per = {};
    var timer = 0;
    var active = false;

    function now() { return Date.now(); }
    function makeId() { return 'hw_' + now().toString(36) + '_' + Math.random().toString(36).slice(2, 10); }

    function session(openedId, seconds) {
      var s = null;
      try {
        var raw = window.localStorage.getItem(key);
        s = raw ? JSON.parse(raw) : null;
      } catch (_e) { s = null; }
      if (!s || !s.id || !s.last_activity || now() - Number(s.last_activity) > TIMEOUT) {
        s = { id: makeId(), session_start: now(), last_activity: now(), chapters_opened_this_session: {}, seconds_spent_this_session: 0 };
      }
      if (openedId) {
        s.chapters_opened_this_session = s.chapters_opened_this_session || {};
        s.chapters_opened_this_session[String(openedId)] = 1;
      }
      if (seconds > 0) s.seconds_spent_this_session = Number(s.seconds_spent_this_session || 0) + seconds;
      s.last_activity = now();
      try { window.localStorage.setItem(key, JSON.stringify(s)); } catch (_e2) {}
      return s;
    }

    function post(action, chapterId, data) {
      if (!ajaxUrl || !nonce || !chapterId) return Promise.resolve(null);
      var s = session(0, 0);
      var body = new FormData();
      body.append('action', action);
      body.append('nonce', nonce);
      body.append('chapter_id', String(chapterId));
      body.append('story_id', storyId);
      body.append('session_id', s.id);
      Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
      return fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body, keepalive: true })
        .then(function (r) { return r.json(); })
        .catch(function () { return null; });
    }

    function stateFor(id) {
      if (!per[id]) per[id] = { opened: false, m: {}, done: false, pending: 0, flushing: false };
      return per[id];
    }

    function sectionProgress(section) {
      var r = section.getBoundingClientRect();
      if (r.height <= 0) return 0;
      return clamp((window.innerHeight - r.top) / r.height);
    }

    function check() {
      if (!active || document.hidden || !stream) return;
      stream.querySelectorAll('[data-hw-stream-chapter]').forEach(function (section) {
        var id = Number(section.getAttribute('data-chapter-id') || 0) || 0;
        if (!id) return;
        var r = section.getBoundingClientRect();
        var st = stateFor(id);
        // A chapter is opened once its text is on screen while reading.
        if (!st.opened && r.top < window.innerHeight * 0.75 && r.bottom > 0) {
          st.opened = true;
          var s = session(id, 0);
          post('hw_track_chapter_open', id, { session_id: s.id });
        }
        if (!st.opened) return;
        var p = sectionProgress(section);
        [25, 50, 75, 90].forEach(function (m) {
          if (st.m[m] || p < m / 100) return;
          st.m[m] = true;
          post('hw_track_scroll_milestone', id, { milestone: m });
          if (m === 90 && !st.done) {
            st.done = true;
            post('hw_complete_chapter', id, {});
          }
        });
      });
    }

    function flush(id) {
      var st = per[id];
      if (!st || st.flushing || st.pending <= 0) return;
      st.flushing = true;
      var send = Math.min(300, st.pending);
      st.pending -= send;
      var s = session(0, send);
      post('hw_track_chapter_time', id, { seconds: send, session_id: s.id }).then(function () { st.flushing = false; });
    }

    function flushAll() {
      Object.keys(per).forEach(function (id) { flush(Number(id)); });
    }

    function everyFive() {
      if (!active || document.hidden || !document.hasFocus()) return;
      var section = activeSection();
      var id = section ? Number(section.getAttribute('data-chapter-id') || 0) || 0 : 0;
      if (!id) return;
      var st = stateFor(id);
      if (!st.opened) return;
      st.pending += 5;
      if (st.pending >= 15) flush(id);
    }

    document.addEventListener('visibilitychange', function () { if (document.hidden) flushAll(); });
    window.addEventListener('pagehide', flushAll);

    return {
      start: function () {
        active = true;
        if (!timer) timer = window.setInterval(everyFive, 5000);
        check();
      },
      pause: function () {
        active = false;
        flushAll();
      },
      check: check
    };
  })();

  /* ---------------- bar chapter label ---------------- */
  function syncBarChapter() {
    if (!rbarCh || !stream) return;
    var section = activeSection();
    if (!section) return;
    var idx = Number(section.getAttribute('data-chapter-index') || 0) || 0;
    var label = idx ? 'Chapter ' + idx : sectionTitle(section);
    if (rbarCh.textContent !== label) rbarCh.textContent = label;
    var yp = page.querySelector('[data-hw-rs-yp-ch]');
    var total = Number(shell.getAttribute('data-hw-total-chapters') || 0) || 0;
    if (yp && idx && total) yp.textContent = 'Chapter ' + idx + ' of ' + total;
    page.querySelectorAll('.hw-rs-rtoc [data-hw-toc-link]').forEach(function (a) {
      var on = Number(a.getAttribute('data-chapter-id') || 0) === Number(section.getAttribute('data-chapter-id') || 0);
      if (on) a.setAttribute('aria-current', 'true');
      else a.removeAttribute('aria-current');
    });
  }

  /* ---------------- scroll links ---------------- */
  function readTop() {
    return read.getBoundingClientRect().top + window.scrollY - (navBottom() + BH + 28);
  }

  function scrollToY(y) {
    window.scrollTo({ top: Math.max(0, y), behavior: reduced() ? 'auto' : 'smooth' });
  }

  page.addEventListener('click', function (ev) {
    var go = ev.target.closest('[data-hw-rs-go]');
    if (go && morph && page.contains(go)) {
      ev.preventDefault();
      scrollToY(readTop());
      return;
    }
    var top = ev.target.closest('[data-hw-rs-top]');
    if (top && page.contains(top)) {
      ev.preventDefault();
      scrollToY(0);
      return;
    }
    var all = ev.target.closest('[data-hw-rs-all]');
    if (all && page.contains(all)) {
      ev.preventDefault();
      showAllChapters();
    }
  });

  /* ---------------- Contents preview ---------------- */
  var contents = page.querySelector('.hw-rs-sec--contents');
  var PREVIEW = 6;

  function showAllChapters() {
    if (!contents) return;
    contents.classList.remove('is-preview');
    contents.querySelectorAll('.hw-chapter-item.hw-rs-out').forEach(function (it) { it.classList.remove('hw-rs-out'); });
    window.requestAnimationFrame(function () { measure(); frame(); });
  }

  function previewWindow() {
    if (!contents || !contents.classList.contains('is-preview')) return;
    var items = [].slice.call(contents.querySelectorAll('.hw-chapter-item'));
    if (items.length <= PREVIEW + 1) {
      showAllChapters();
      return;
    }
    var at = 0;
    for (var i = 0; i < items.length; i++) {
      var it = items[i];
      if (it.classList.contains('is-current') || it.classList.contains('is-last-read') || it.hasAttribute('data-last-read') ||
          it.querySelector('.hw-chapter-read-state-reading, .hw-chapter-read-state-current')) {
        at = i;
        break;
      }
    }
    var start = Math.max(0, Math.min(at - 2, items.length - PREVIEW));
    items.forEach(function (it, idx) {
      it.classList.toggle('hw-rs-out', idx < start || idx >= start + PREVIEW);
    });
  }

  if (contents) {
    previewWindow();
    // Any search or sort turns the preview off so results are complete.
    contents.addEventListener('input', function (ev) {
      if (ev.target && ev.target.matches('[data-hw-chapter-search]')) showAllChapters();
    });
    contents.addEventListener('click', function (ev) {
      if (ev.target.closest('[data-hw-action="set-chapter-sort"]')) showAllChapters();
    });
  }

  /* ---------------- hash links to tabs ---------------- */
  var HASH_TABS = { contents: 'contents', chapters: 'contents', reviews: 'reviews', art: 'art', stats: 'stats', community: 'community' };
  function openHashTab() {
    var h = String(window.location.hash || '').replace(/^#(hw-rs-)?/, '');
    var name = HASH_TABS[h];
    if (!name) return;
    var group = page.querySelector('[data-hw-rs-group="story"]');
    if (!group || !window.HWRoomStory || typeof window.HWRoomStory.showPane !== 'function') return;
    window.HWRoomStory.showPane(name, group);
    group.scrollIntoView({ block: 'start', behavior: 'auto' });
  }
  openHashTab();
  window.addEventListener('hashchange', openHashTab);

  // Tab changes reflow the page: re-measure the morph.
  page.addEventListener('hw-rs-tab', function () {
    window.requestAnimationFrame(function () { measure(); frame(); });
  });

  /* ---------------- boot ---------------- */
  mirrorBand();
  measure();
  if (morph) {
    page.classList.add('is-band-js');
    page.classList.toggle('is-new-reader', !bandTrack);
    if (supportsTimeline) docEl.classList.add('hw-rs-tl');
    measure();
    frame();
    window.addEventListener('scroll', tick, { passive: true });
    // Follow the nav while it tucks / untucks (class change + CSS transition, no scroll event).
    if (header && window.MutationObserver) {
      var follow = 0;
      var followUntil = 0;
      var followLoop = function () {
        frame();
        if (Date.now() < followUntil) follow = window.requestAnimationFrame(followLoop);
        else follow = 0;
      };
      new MutationObserver(function () {
        followUntil = Date.now() + 500;
        if (!follow) follow = window.requestAnimationFrame(followLoop);
      }).observe(header, { attributes: true, attributeFilter: ['class', 'style'] });
    }
    window.addEventListener('resize', function () { measure(); frame(); }, { passive: true });
    if (reduceMq.addEventListener) reduceMq.addEventListener('change', function () { frame(); });
    // Streamed chapters change the page height; keep the label and side panel in step.
    var mo = new MutationObserver(function () { syncBarChapter(); });
    mo.observe(stream, { childList: true });
    window.addEventListener('scroll', function () {
      if (reading) syncBarChapter();
    }, { passive: true });
    syncBarChapter();
    var cur = page.querySelector('.hw-rs-rtoc [aria-current]');
    var list = cur ? cur.closest('.hw-rs-rtoc') : null;
    if (list) list.scrollTop = Math.max(0, cur.offsetTop - list.offsetTop - 120);
  }
  if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(function () { measure(); frame(); });
  }
  window.addEventListener('load', function () { measure(); frame(); });

  window.HWRoomStoryBand = Object.assign(window.HWRoomStoryBand || {}, {
    measure: measure,
    frame: frame,
    readTop: readTop
  });
})();
