(function () {
  'use strict';
  var root = document.querySelector('[data-hw-suggestions]');
  if (!root) return;

  requestAnimationFrame(function () {
    root.classList.add('is-mounted');
  });

  var composer = root.querySelector('[data-hw-suggestions-composer]') || root.querySelector('[data-hw-community-topic]');
  var focusBtn = root.querySelector('[data-hw-suggestions-focus-composer]');
  var phone = window.matchMedia('(max-width: 720px), (max-height: 500px) and (max-width: 960px) and (hover: none)');
  var composerToggle;

  function toggleComposer(open) {
    composerToggle.setAttribute('aria-expanded', String(open));
    composer.classList.toggle('is-collapsed', !open);
  }

  if (composer && composer.querySelector('.hw-suggestions__composer-title')) {
    composer.id = 'hw-suggestions-form';
    composerToggle = document.createElement('button');
    composerToggle.type = 'button';
    composerToggle.className = 'hw-suggestions__mobile-action hw-btn hw-btn--primary';
    composerToggle.textContent = '+ ' + composer.querySelector('.hw-suggestions__composer-title').textContent.trim();
    composerToggle.setAttribute('aria-controls', composer.id);
    toggleComposer(false);
    composerToggle.addEventListener('click', function () {
      toggleComposer(composerToggle.getAttribute('aria-expanded') !== 'true');
    });
    function syncComposerToggle() {
      if (phone.matches) composer.before(composerToggle);
      else composerToggle.remove();
    }
    phone.addEventListener('change', syncComposerToggle);
    syncComposerToggle();
  }

  function setPressed(pill, pressed) {
    pill.classList.toggle('is-active', pressed);
    pill.setAttribute('aria-pressed', pressed ? 'true' : 'false');
  }

  function setPressed(pill, pressed) {
    pill.classList.toggle('is-active', pressed);
    pill.setAttribute('aria-pressed', pressed ? 'true' : 'false');
  }

  if (focusBtn && composer) {
    focusBtn.addEventListener('click', function () {
      if (phone.matches && composerToggle) toggleComposer(true);
      composer.scrollIntoView({ behavior: 'smooth', block: 'center' });
      window.setTimeout(function () {
        var body = composer.querySelector('textarea[name="body"]');
        if (body) body.focus();
      }, 320);
    });
  }

  if (composer) {
    composer.addEventListener('focusin', function () {
      composer.classList.add('is-focused');
    });
    composer.addEventListener('focusout', function () {
      composer.classList.remove('is-focused');
    });

    var tagInput = composer.querySelector('[data-hw-suggestions-tag]');
    var categoryPills = composer.querySelectorAll('[data-hw-suggestions-cat]');
    categoryPills.forEach(function (pill) {
      pill.addEventListener('click', function () {
        var slug = pill.getAttribute('data-hw-suggestions-cat') || '';
        if (!slug || !tagInput) return;
        tagInput.value = slug;
        categoryPills.forEach(function (p) {
          setPressed(p, p === pill);
        });
      });
    });
  }

  var board = root.querySelector('[data-hw-suggestions-board]');
  if (!board) return;

  var list = board.querySelector('[data-hw-suggestions-list]');
  var filterEmpty = board.querySelector('[data-hw-suggestions-filter-empty]');
  var searchInput = board.querySelector('[data-hw-suggestions-search]');
  var sortBtns = board.querySelectorAll('[data-hw-suggestions-sort]');
  var filterBtns = board.querySelectorAll('[data-hw-suggestions-filter]');
  var tagBtns = board.querySelectorAll('[data-hw-suggestions-tag-filter]');
  var tagBadges = board.querySelectorAll('[data-hw-suggestions-tag-badge]');
  var toolbar = board.querySelector('.hw-suggestions__toolbar');
  var filterGroups = Array.from(toolbar.querySelectorAll('.hw-suggestions__status-tabs, .hw-suggestions__sort, .hw-suggestions__tag-filters'));
  var labels = window.HWSuggestionsLabels || { filters: 'Filters', done: 'Done' };
  var filterToggle = document.createElement('button');
  filterToggle.type = 'button';
  filterToggle.className = 'hw-suggestions__mobile-action hw-btn hw-btn--secondary';
  filterToggle.textContent = labels.filters;
  filterToggle.setAttribute('aria-haspopup', 'dialog');
  filterToggle.setAttribute('aria-controls', 'hw-suggestions-filters');

  var sheet = document.createElement('dialog');
  sheet.id = 'hw-suggestions-filters';
  sheet.className = 'hw-suggestions__sheet';
  sheet.setAttribute('aria-label', labels.filters);
  var done = document.createElement('button');
  done.type = 'button';
  done.className = 'hw-btn hw-btn--primary';
  done.textContent = labels.done;
  sheet.append(done);

  var anchors = filterGroups.map(function (group) {
    var anchor = document.createComment('');
    group.before(anchor);
    return anchor;
  });
  function syncResponsiveFilters() {
    if (phone.matches) {
      toolbar.append(filterToggle);
      board.append(sheet);
      filterGroups.forEach(function (group) { sheet.insertBefore(group, done); });
    } else {
      if (sheet.open) sheet.close();
      filterGroups.forEach(function (group, i) { anchors[i].after(group); });
      filterToggle.remove();
      sheet.remove();
    }
  }
  filterToggle.addEventListener('click', function () { sheet.showModal(); });
  done.addEventListener('click', function () { sheet.close(); });
  phone.addEventListener('change', syncResponsiveFilters);
  syncResponsiveFilters();

  var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  var state = {
    roadmap: '',
    tag: board.getAttribute('data-hw-suggestions-initial-tag') || '',
    query: '',
    sort: 'top',
  };

  function readUrlState() {
    var params = new URLSearchParams(window.location.search);
    var roadmap = (params.get('hw_roadmap') || '').toLowerCase();
    if (roadmap === 'open') roadmap = 'under_review';
    if (Array.from(filterBtns).some(function (btn) {
      return btn.getAttribute('data-hw-suggestions-filter') === roadmap;
    })) {
      state.roadmap = roadmap;
    }
    state.sort = (params.get('hw_sort') || '').toLowerCase() === 'new' ? 'new' : 'top';
    state.query = (params.get('hw_q') || '').trim();
  }

  function writeUrlState() {
    var url = new URL(window.location.href);
    if (state.roadmap) url.searchParams.set('hw_roadmap', state.roadmap);
    else url.searchParams.delete('hw_roadmap');
    if (state.tag) url.searchParams.set('hw_cat', state.tag);
    else url.searchParams.delete('hw_cat');
    url.searchParams.delete('hw_tag');
    if (state.sort !== 'top') url.searchParams.set('hw_sort', state.sort);
    else url.searchParams.delete('hw_sort');
    if (state.query) url.searchParams.set('hw_q', state.query);
    else url.searchParams.delete('hw_q');
    if (url.href !== window.location.href) window.history.replaceState(window.history.state, '', url);
  }

  function syncFilterUi() {
    filterBtns.forEach(function (btn) {
      setPressed(btn, btn.getAttribute('data-hw-suggestions-filter') === state.roadmap);
    });
    sortBtns.forEach(function (btn) {
      setPressed(btn, btn.getAttribute('data-hw-suggestions-sort') === state.sort);
    });
    tagBtns.forEach(function (btn) {
      setPressed(btn, btn.getAttribute('data-hw-suggestions-tag-filter') === state.tag);
    });
    tagBadges.forEach(function (badge) {
      setPressed(badge, badge.getAttribute('data-hw-suggestions-tag-badge') === state.tag);
    });
    if (searchInput && searchInput.value !== state.query) {
      searchInput.value = state.query;
    }
  }

  function cardMatches(card) {
    if (state.tag && card.getAttribute('data-sug-cat') !== state.tag) return false;
    if (state.roadmap) {
      var road = card.getAttribute('data-roadmap') || 'under_review';
      if (road !== state.roadmap) return false;
    }
    if (!state.query) return true;
    var hay = (card.getAttribute('data-search') || '').toLowerCase();
    var parts = state.query.toLowerCase().split(/\s+/).filter(Boolean);
    for (var i = 0; i < parts.length; i++) {
      if (hay.indexOf(parts[i]) === -1) return false;
    }
    return true;
  }

  function sortCards() {
    if (!list) return;
    var cards = Array.prototype.slice.call(list.querySelectorAll('.hw-suggestions__card'));
    cards.sort(function (a, b) {
      if (state.sort === 'new') {
        return (parseInt(b.getAttribute('data-created'), 10) || 0) - (parseInt(a.getAttribute('data-created'), 10) || 0);
      }
      var scoreDiff = (parseInt(b.getAttribute('data-score'), 10) || 0) - (parseInt(a.getAttribute('data-score'), 10) || 0);
      if (scoreDiff !== 0) return scoreDiff;
      return (parseInt(b.getAttribute('data-created'), 10) || 0) - (parseInt(a.getAttribute('data-created'), 10) || 0);
    });
    cards.forEach(function (card) {
      list.appendChild(card);
    });
  }

  function applyBoard() {
    if (!list) return;
    var cards = list.querySelectorAll('.hw-suggestions__card');
    var visible = 0;
    cards.forEach(function (card) {
      var show = cardMatches(card);
      card.hidden = !show;
      card.classList.toggle('is-filtered-out', !show);
      if (show) {
        card.style.setProperty('--hw-sug-i', String(visible));
        visible += 1;
      }
    });
    if (filterEmpty) {
      filterEmpty.hidden = visible > 0;
    }
    list.hidden = visible === 0;
  }

  function refresh(writeUrl, animate) {
    syncFilterUi();
    if (list) list.classList.remove('is-animating');
    applyBoard();
    if (animate && list && !list.hidden && !reducedMotion.matches) {
      // Flush the old animation before restarting it, even on rapid clicks.
      void list.offsetWidth;
      list.classList.add('is-animating');
    }
    if (writeUrl !== false) writeUrlState();
    var clearBtn = board.querySelector('[data-hw-suggestions-search-clear]');
    if (clearBtn && searchInput) {
      clearBtn.hidden = !(searchInput.value || '').trim();
    }
  }

  readUrlState();
  sortCards();
  refresh(false);

  filterBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var roadmap = btn.getAttribute('data-hw-suggestions-filter');
      if (roadmap === state.roadmap) return;
      state.roadmap = roadmap;
      refresh(true, true);
    });
  });

  tagBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var tag = btn.getAttribute('data-hw-suggestions-tag-filter');
      if (tag === state.tag) return;
      state.tag = tag;
      refresh(true, true);
    });
  });

  tagBadges.forEach(function (badge) {
    badge.addEventListener('click', function () {
      var tag = badge.getAttribute('data-hw-suggestions-tag-badge');
      state.tag = state.tag === tag ? '' : tag;
      refresh(true, true);
    });
  });

  sortBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var sort = btn.getAttribute('data-hw-suggestions-sort');
      if (sort === state.sort) return;
      state.sort = sort;
      sortCards();
      refresh(true, true);
    });
  });

  if (searchInput) {
    var searchTimer = null;
    var clearBtn = board.querySelector('[data-hw-suggestions-search-clear]');
    var focusBtn = board.querySelector('[data-hw-suggestions-search-focus]');

    function syncClearBtn() {
      if (!clearBtn) return;
      var hasQuery = !!(searchInput.value || '').trim();
      clearBtn.hidden = !hasQuery;
    }

    function onSearchChange() {
      window.clearTimeout(searchTimer);
      searchTimer = window.setTimeout(function () {
        state.query = (searchInput.value || '').trim();
        syncClearBtn();
        refresh(true);
      }, 120);
    }

    searchInput.addEventListener('input', onSearchChange);
    searchInput.addEventListener('search', onSearchChange);
    searchInput.addEventListener('change', onSearchChange);
    searchInput.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && searchInput.value) {
        searchInput.value = '';
        state.query = '';
        syncClearBtn();
        refresh(true);
      }
    });

    if (focusBtn) {
      focusBtn.addEventListener('click', function () {
        searchInput.focus();
      });
    }

    if (clearBtn) {
      clearBtn.addEventListener('click', function () {
        searchInput.value = '';
        state.query = '';
        syncClearBtn();
        refresh(true);
        searchInput.focus();
      });
    }

    syncClearBtn();
  }
})();
