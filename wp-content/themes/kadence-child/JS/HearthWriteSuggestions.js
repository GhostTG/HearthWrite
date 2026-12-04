(function () {
  'use strict';
  var root = document.querySelector('[data-hw-suggestions]');
  if (!root) return;

  requestAnimationFrame(function () {
    root.classList.add('is-mounted');
  });

  var composer = root.querySelector('[data-hw-suggestions-composer]') || root.querySelector('[data-hw-community-topic]');
  var focusBtn = root.querySelector('[data-hw-suggestions-focus-composer]');

  if (focusBtn && composer) {
    focusBtn.addEventListener('click', function () {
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
    composer.querySelectorAll('[data-hw-suggestions-cat]').forEach(function (pill) {
      pill.addEventListener('click', function () {
        var slug = pill.getAttribute('data-hw-suggestions-cat') || '';
        if (!slug || !tagInput) return;
        tagInput.value = slug;
        composer.querySelectorAll('[data-hw-suggestions-cat]').forEach(function (p) {
          var on = p === pill;
          p.classList.toggle('is-active', on);
          p.setAttribute('aria-pressed', on ? 'true' : 'false');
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
  var state = {
    roadmap: '',
    query: '',
    sort: 'top',
  };

  function readUrlState() {
    try {
      var params = new URLSearchParams(window.location.search);
      var roadmap = (params.get('hw_roadmap') || '').toLowerCase();
      if (roadmap === 'open') roadmap = 'under_review';
      var allowed = { under_review: 1, planned: 1, in_progress: 1, shipped: 1 };
      state.roadmap = allowed[roadmap] ? roadmap : '';
      var sort = (params.get('hw_sort') || state.sort || 'top').toLowerCase();
      state.sort = sort === 'new' ? 'new' : 'top';
      state.query = (params.get('hw_q') || '').trim();
    } catch (e) {
      /* ignore */
    }
  }

  function writeUrlState() {
    try {
      var url = new URL(window.location.href);
      if (state.roadmap) url.searchParams.set('hw_roadmap', state.roadmap);
      else url.searchParams.delete('hw_roadmap');
      if (state.sort && state.sort !== 'top') url.searchParams.set('hw_sort', state.sort);
      else url.searchParams.delete('hw_sort');
      if (state.query) url.searchParams.set('hw_q', state.query);
      else url.searchParams.delete('hw_q');
      window.history.replaceState({}, '', url.pathname + url.search + url.hash);
    } catch (e) {
      /* ignore */
    }
  }

  function syncFilterUi() {
    filterBtns.forEach(function (btn) {
      var on = (btn.getAttribute('data-hw-suggestions-filter') || '') === state.roadmap;
      btn.classList.toggle('is-active', on);
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    sortBtns.forEach(function (btn) {
      var on = (btn.getAttribute('data-hw-suggestions-sort') || 'top') === state.sort;
      btn.classList.toggle('is-active', on);
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    if (searchInput && searchInput.value !== state.query) {
      searchInput.value = state.query;
    }
  }

  function cardMatches(card) {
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
    cards.forEach(function (card, i) {
      card.style.setProperty('--hw-sug-i', String(i));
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
      if (show) visible += 1;
    });
    if (filterEmpty) {
      filterEmpty.hidden = visible > 0;
    }
    list.hidden = visible === 0;
  }

  function refresh(writeUrl) {
    syncFilterUi();
    sortCards();
    applyBoard();
    if (writeUrl !== false) writeUrlState();
    var clearBtn = board.querySelector('[data-hw-suggestions-search-clear]');
    if (clearBtn && searchInput) {
      clearBtn.hidden = !(searchInput.value || '').trim();
    }
  }

  readUrlState();
  refresh(false);

  filterBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      state.roadmap = btn.getAttribute('data-hw-suggestions-filter') || '';
      refresh(true);
    });
  });

  sortBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      state.sort = btn.getAttribute('data-hw-suggestions-sort') === 'new' ? 'new' : 'top';
      refresh(true);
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
