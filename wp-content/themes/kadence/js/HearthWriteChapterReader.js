(function () {
  'use strict';

  window.HearthWriteChapterReader = Object.assign(
    {},
    window.HearthWriteChapterReader || {},
    { assetVersion: '2026_05_08_reader_phase1_clean_3' }
  );
  console.log('ACTIVE READER JS FILE LOADED');

  function debugLog() {
    if (!window.HW_READER_DEBUG) return;
    var args = Array.prototype.slice.call(arguments);
    console.log.apply(console, args);
  }

  debugLog('HW stream JS loaded');

  var AUTO_ADVANCE_KEY = 'hw_reader_auto_advance';
  var COMPLETE_THRESHOLD = 99.4;
  var PREFETCH_THRESHOLD = 76;
  var APPEND_THRESHOLD = 98;

  var state = {
    activeChapterId: 0,
    loadedChapters: {},
    prefetchedPayloads: {},
    autoAdvanceEnabled: false,
    currentChapterProgress: 0,
    sectionState: {},
    visibleRatios: {},
    pendingRaf: 0,
    lastScrollY: 0
  };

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
    var links = root.querySelectorAll('[data-hw-toc-link]');
    links.forEach(function (a) {
      var id = Number(a.getAttribute('data-chapter-id') || 0);
      var li = a.closest('.hw-chapter-sidebar__toc-item');
      if (li) li.classList.toggle('is-active', id === chapterId);
    });
    debugLog('HW TOC highlight update', chapterId);
  }

  function updateBookProgress(chapterIndex, chapterProgress, root) {
    var pctEl = root.querySelector('[data-hw-book-progress-pct]');
    var fillEl = root.querySelector('[data-hw-book-progress-fill]');
    if (!pctEl || !fillEl) return;
    var total = Math.max(1, Number(root.getAttribute('data-hw-total-chapters') || 1) || 1);
    var completedBefore = Math.max(0, chapterIndex - 1);
    var fraction = clampPct(chapterProgress) / 100;
    var book = ((completedBefore + fraction) / total) * 100;
    var clamped = clampPct(book);
    var rounded = Math.round(clamped * 10) / 10;
    var label = Number.isInteger(rounded) ? String(rounded) : rounded.toFixed(1);
    pctEl.textContent = label + '%';
    fillEl.style.width = String(clamped) + '%';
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
    var chrome = root.querySelector('.hw-chapter-progress-chrome');
    if (!chrome) return;
    chrome.classList.remove('is-hidden');
    setTimeout(function () {
      chrome.classList.remove('is-hidden');
    }, 1200);
  }

  function updateActiveChapter(chapterSection, root) {
    if (!chapterSection) return;
    var chapterId = Number(chapterSection.getAttribute('data-chapter-id') || 0) || 0;
    var chapterIndex = Math.max(1, Number(chapterSection.getAttribute('data-chapter-index') || 1) || 1);
    if (!chapterId) return;
    state.activeChapterId = chapterId;
    updateTocHighlight(chapterId, root);
    updateBookProgress(chapterIndex, state.currentChapterProgress, root);
    setFooterTargets(chapterSection, root);

    var labelEl = root.querySelector('[data-hw-chapter-progress-label]');
    var fillEl = root.querySelector('[data-hw-chapter-progress-fill]');
    if (labelEl) labelEl.textContent = labelText(state.currentChapterProgress);
    if (fillEl) fillEl.style.width = String(state.currentChapterProgress) + '%';

    var permalink = chapterSection.getAttribute('data-permalink') || '';
    if (permalink && window.location.pathname + window.location.search + window.location.hash !== permalink) {
      history.pushState({ chapterId: chapterId }, '', permalink);
    }
    var titleEl = chapterSection.querySelector('.hw-chapter-main__title');
    if (titleEl && titleEl.textContent) document.title = titleEl.textContent + ' | Hearthwrite';
    flashChrome(root);
    debugLog('HW active chapter changed', chapterId);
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
    var tab = section.querySelector('[data-hw-discussion-tab]');
    var btn = section.querySelector('[data-hw-discussion-toggle]');
    if (!tab || !btn) return;
    var open = tab.classList.toggle('is-open');
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  function revealDiscussion(section) {
    var tab = section.querySelector('[data-hw-discussion-tab]');
    if (!tab) return;
    tab.hidden = false;
  }

  function makeSectionHtml(payload, cfg) {
    var chapterNo = String(payload.current_chapter_index || payload.chapter_number || 1);
    var readTime = String(payload.read_time || 1);
    var publishDate = String(payload.publish_date || '');
    var likeCount = String(payload.like_count || 0);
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
    var bookmarkClass = bookmarkOn ? ' hw-chapter-main__meta-bookmark--active' : '';
    var versionMarker = 'phase1-clean-3';
    return (
      '<div data-hw-reader-version-marker>READER JS VERSION: ' + versionMarker + '</div>' +
      '<p class="hw-chapter-main__kicker">CHAPTER ' + chapterNo + '</p>' +
      '<h1 class="hw-chapter-main__title"></h1>' +
      '<div class="hw-chapter-main__meta">' +
      '  <span><span class="hw-chapter-main__meta-icon" aria-hidden="true">' + iconClock + '</span>' + readTime + ' min read</span>' +
      '  <span><span class="hw-chapter-main__meta-icon" aria-hidden="true">' + iconCalendar + '</span>' + publishDate + '</span>' +
      '  <span><span class="hw-chapter-main__meta-icon" aria-hidden="true">' + iconHeart + '</span>' + likeCount + '</span>' +
      '  <span><span class="hw-chapter-main__meta-icon" aria-hidden="true">' + iconComment + '</span>' + commentCount + '</span>' +
      '  <span class="hw-chapter-main__meta-bookmark' + bookmarkClass + '" role="img" aria-label="Bookmark" data-hw-bookmark-state="' + (bookmarkOn ? '1' : '0') + '"><span class="hw-chapter-main__meta-icon" aria-hidden="true">' + iconBookmark + '</span></span>' +
      '</div>' +
      '<article class="hw-reader-chapter-body hw-chapter-body hw-reader-content" data-hw-reader-article></article>' +
      '<section class="hw-chapter-discussion-tab" data-hw-discussion-tab hidden>' +
      '  <button type="button" class="hw-chapter-discussion-tab__toggle" data-hw-discussion-toggle aria-expanded="false">' +
      '    <span class="hw-chapter-discussion-tab__meta">' +
      '      <span class="hw-chapter-discussion-tab__icon" aria-hidden="true">' + iconComment + '</span>' +
      '      <span class="hw-chapter-discussion-tab__label">' + discussionLabel + '</span>' +
      '      <span class="hw-chapter-discussion-tab__count">' + commentCount + '</span>' +
      '    </span>' +
      '    <span class="hw-chapter-discussion-tab__hint">' + discussionCta + '</span>' +
      '    <span class="hw-chapter-discussion-tab__chevron" aria-hidden="true">▾</span>' +
      '  </button>' +
      '  <div class="hw-chapter-discussion-tab__drawer" data-hw-discussion-drawer><p>Discussion unlocks after chapter completion. Full comments integration arrives in a future pass.</p></div>' +
      '</section>' +
      '<div class="hw-reader-chapter-end-actions" data-hw-chapter-end-actions hidden>' +
      '  <button type="button" class="hw-chapter-bottom__primary" data-hw-stream-continue>' + nextLabel + '</button>' +
      '</div>' +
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
    section.setAttribute('data-comment-count', String(payload.comment_count || 0));
    section.setAttribute('data-like-count', String(payload.like_count || 0));
    section.setAttribute('data-read-time', String(payload.read_time || 1));
    section.setAttribute('data-publish-date', String(payload.publish_date || ''));
    section.setAttribute('data-story-id', String(payload.story_id || 0));
    section.setAttribute('data-total-chapters', String(payload.total_chapters || 1));
    section.setAttribute('data-bookmark-state', payload.bookmark_state ? '1' : '0');
    section.innerHTML = makeSectionHtml(payload, cfg);
    var titleEl = section.querySelector('.hw-chapter-main__title');
    var articleEl = section.querySelector('[data-hw-reader-article]');
    if (titleEl) titleEl.textContent = String(payload.title || '');
    if (articleEl) articleEl.innerHTML = String(payload.chapter_html || '');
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
    return section;
  }

  function updateProgress(root, stream, restBase, storyId, cfg, observer) {
    var activeSection = state.loadedChapters[state.activeChapterId];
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

    if (state.currentChapterProgress >= COMPLETE_THRESHOLD && !chapterState.completed) {
      chapterState.completed = true;
      revealDiscussion(activeSection);
      refreshEndActions(root);
      if (state.autoAdvanceEnabled) {
        var nextIdComplete = Number(activeSection.getAttribute('data-next-chapter-id') || 0) || 0;
        if (nextIdComplete && !state.loadedChapters[nextIdComplete]) {
          var cachedComplete = state.prefetchedPayloads[nextIdComplete];
          if (cachedComplete) appendChapter(cachedComplete, stream, cfg, observer);
          else fetchChapterPayload(nextIdComplete, restBase, storyId).then(function (payload) {
            appendChapter(payload, stream, cfg, observer);
          });
        }
      }
    }

    if (state.currentChapterProgress >= APPEND_THRESHOLD && state.autoAdvanceEnabled) {
      var nextIdAppend = Number(activeSection.getAttribute('data-next-chapter-id') || 0) || 0;
      if (nextIdAppend && !state.loadedChapters[nextIdAppend]) {
        var cachedAppend = state.prefetchedPayloads[nextIdAppend];
        if (cachedAppend) appendChapter(cachedAppend, stream, cfg, observer);
        else fetchChapterPayload(nextIdAppend, restBase, storyId).then(function (payload) {
          appendChapter(payload, stream, cfg, observer);
        });
      }
    }

    updateBookProgress(chapterIndex, state.currentChapterProgress, root);
    var labelEl = root.querySelector('[data-hw-chapter-progress-label]');
    var fillEl = root.querySelector('[data-hw-chapter-progress-fill]');
    if (labelEl) labelEl.textContent = labelText(state.currentChapterProgress);
    if (fillEl) fillEl.style.width = String(state.currentChapterProgress) + '%';
    debugLog('HW progress update', state.currentChapterProgress);
  }

  function init() {
    var root = document.querySelector('.hw-chapter-reader[data-hw-chapter-layout-v1]');
    if (!root) return;
    var cfg = window.HearthWriteChapterReader || {};
    var stream = root.querySelector('[data-hw-reader-stream]');
    if (!stream) return;
    var storyId = Number(root.getAttribute('data-hw-story-id') || 0) || 0;
    var restBase = String(cfg.restBase || '');
    if (!restBase) return;
    var chrome = root.querySelector('.hw-chapter-progress-chrome');
    state.lastScrollY = window.scrollY || 0;
    state.autoAdvanceEnabled = readAutoAdvance();

    stream.querySelectorAll('[data-hw-stream-chapter]').forEach(function (section) {
      var id = Number(section.getAttribute('data-chapter-id') || 0) || 0;
      if (id) state.loadedChapters[id] = section;
    });

    var initial = stream.querySelector('[data-hw-stream-chapter]');
    if (initial) {
      var initialPayload = {
        chapter_id: Number(initial.getAttribute('data-chapter-id') || 0) || 0,
        current_chapter_index: Number(initial.getAttribute('data-chapter-index') || 1) || 1,
        prev_chapter_id: Number(initial.getAttribute('data-prev-chapter-id') || 0) || 0,
        next_chapter_id: Number(initial.getAttribute('data-next-chapter-id') || 0) || 0,
        prev_permalink: String(initial.getAttribute('data-prev-permalink') || ''),
        next_permalink: String(initial.getAttribute('data-next-permalink') || ''),
        permalink: String(initial.getAttribute('data-permalink') || ''),
        comment_count: Number(initial.getAttribute('data-comment-count') || 0) || 0,
        like_count: Number(initial.getAttribute('data-like-count') || 0) || 0,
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
      var initialId = Number(initial.getAttribute('data-chapter-id') || 0) || 0;
      state.activeChapterId = initialId;
      state.currentChapterProgress = 0;
      updateActiveChapter(replacedInitial, root);
    }

    refreshAutoToggle(root);

    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        var section = entry.target;
        var id = Number(section.getAttribute('data-chapter-id') || 0) || 0;
        if (!id) return;
        state.visibleRatios[id] = entry.isIntersecting ? entry.intersectionRatio : 0;
      });
      var bestId = 0;
      var bestRatio = 0;
      Object.keys(state.visibleRatios).forEach(function (key) {
        var ratio = state.visibleRatios[key];
        if (ratio > bestRatio) {
          bestRatio = ratio;
          bestId = Number(key) || 0;
        }
      });
      if (!bestId) return;
      var section = state.loadedChapters[bestId];
      if (!section) return;
      if (state.activeChapterId !== bestId) {
        state.currentChapterProgress = 0;
        updateActiveChapter(section, root);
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
      var autoToggle = event.target.closest('[data-hw-auto-advance-toggle]');
      if (autoToggle) {
        writeAutoAdvance(!state.autoAdvanceEnabled);
        refreshAutoToggle(root);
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

      var discussionToggle = event.target.closest('[data-hw-discussion-toggle]');
      if (discussionToggle) {
        var discussionSection = discussionToggle.closest('[data-hw-stream-chapter]');
        if (discussionSection) toggleDiscussion(discussionSection);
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
        var y = window.scrollY || 0;
        if (chrome) {
          var down = y > state.lastScrollY;
          if (y <= 42 || !down) chrome.classList.remove('is-hidden');
          else if (y > 120) chrome.classList.add('is-hidden');
        }
        state.lastScrollY = y;
        updateProgress(root, stream, restBase, storyId, cfg, observer);
      });
    }

    window.addEventListener('scroll', requestProgressTick, { passive: true });
    window.addEventListener('resize', requestProgressTick, { passive: true });
    window.addEventListener('mousemove', function (event) {
      if (!chrome) return;
      if ((event && event.clientY <= 54) || (window.scrollY || 0) <= 42) chrome.classList.remove('is-hidden');
    }, { passive: true });

    requestProgressTick();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
