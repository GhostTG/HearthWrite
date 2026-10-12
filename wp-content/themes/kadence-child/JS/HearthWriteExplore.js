(function () {
  'use strict';

  function bootExplore() {
    var cfg = window.HearthwriteExplore || {};
    var polishEnabled = !!cfg.polishEnabled;
    var defaultSort = String(cfg.defaultSort || 'most_readers');
    var root = document.querySelector('[data-hw-explore]');
    if (!root) return;
    if (root.getAttribute('data-hw-explore-booted') === '1') return;
    root.setAttribute('data-hw-explore-booted', '1');

    function esc(s) {
      return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function clone(v) { return JSON.parse(JSON.stringify(v)); }
    function toNum(v, fallback) {
      var n = parseFloat(v);
      return isNaN(n) ? fallback : n;
    }
    function apiUrl(kind) {
      if (kind === 'stories' && cfg.storiesEndpoint) return cfg.storiesEndpoint;
      if (kind === 'filters' && cfg.filtersEndpoint) return cfg.filtersEndpoint;
      var base = (window.wpApiSettings && window.wpApiSettings.root) ? window.wpApiSettings.root : '/wp-json/';
      if (base.slice(-1) !== '/') base += '/';
      return base + 'hw/v1/explore/' + (kind === 'stories' ? 'stories' : 'filters');
    }

    var storiesUrl = apiUrl('stories');
    var filtersUrl = apiUrl('filters');

    var els = {
      results: root.querySelector('[data-hw-results]'),
      loading: root.querySelector('[data-hw-loading]'),
      empty: root.querySelector('[data-hw-empty]'),
      pagination: root.querySelector('[data-hw-pagination]'),
      perPage: root.querySelector('[data-hw-per-page]'),
      chips: root.querySelector('[data-hw-active-chips]'),
      clearAll: root.querySelector('[data-hw-clear-all]'),
      editFilters: root.querySelector('[data-hw-edit-filters]'),
      resultsCount: root.querySelector('[data-hw-results-count]'),
      resultsCountSidebar: root.querySelector('[data-hw-results-count-sidebar]'),
      ratingOut: root.querySelector('[data-hw-rating-out]'),
      starsFill: root.querySelector('[data-hw-stars-fill]'),
      ratingSlider: root.querySelector('[data-hw-rating-slider]'),
      ratingEdit: root.querySelector('[data-hw-rating-edit]'),
      updatesSlider: root.querySelector('[data-hw-updates-slider]'),
      updatesSliderLabel: null,
      updatesEdit: root.querySelector('[data-hw-updates-edit]'),
      tagPreview: root.querySelector('[data-hw-tag-preview]'),
      genrePreview: root.querySelector('[data-hw-genre-preview]'),
      tagsModal: root.querySelector('[data-hw-tags-modal]'),
      tagsSelected: root.querySelector('[data-hw-tags-selected]'),
      tagsSearch: root.querySelector('[data-hw-tags-search]'),
      tagsCount: root.querySelector('[data-hw-tags-count]'),
      genresModal: root.querySelector('[data-hw-genres-modal]'),
      genresSelected: root.querySelector('[data-hw-genres-selected]'),
      genresSearch: root.querySelector('[data-hw-genres-search]'),
      keyword: root.querySelector('[data-hw-keyword]'),
      filterCount: root.querySelector('[data-hw-filter-count]'),
      filtersModal: root.querySelector('[data-hw-filters-modal]'),
      filterSidebar: root.querySelector('[data-hw-filter-sidebar]'),
      filtersBackdrop: root.querySelector('[data-hw-filters-backdrop]')
    };
    if (!els.results) return;

    function defaultFilters() {
      return {
        genre: [],
        exclude_genre: [],
        genre_match_mode: 'any',
        story_category: [],
        short_story: false,
        status: [],
        tone: [],
        exclude_tone: [],
        trope: [],
        exclude_trope: [],
        setting: [],
        exclude_setting: [],
        protagonist: [],
        exclude_protagonist: [],
        theme: [],
        exclude_theme: [],
        narrative_style: [],
        exclude_narrative_style: [],
        mechanic: [],
        exclude_mechanic: [],
        content_flag: [],
        exclude_content_flag: [],
        tag_match_mode: 'any',
        length_presets: [],
        rating_min: '0',
        updates_per_week_min: ''
      };
    }

    var allowedPerPage = [24, 30, 36, 42, 48];
    function normalizePerPage(v) {
      var n = parseInt(v, 10);
      if (allowedPerPage.indexOf(n) >= 0) return n;
      return 24;
    }

    var CATALOG_SORTS = {
      title: 1,
      word_count: 1,
      chapters: 1,
      published: 1,
      recently_updated: 1,
      most_followed: 1,
      most_readers: 1,
      most_views: 1,
      title_az: 1,
      title_za: 1,
      word_count_asc: 1,
      oldest: 1
    };

    var SORT_ALIASES = {
      title_az: { sort: 'title', dir: 'asc' },
      title_za: { sort: 'title', dir: 'desc' },
      word_count_asc: { sort: 'word_count', dir: 'asc' },
      oldest: { sort: 'published', dir: 'asc' }
    };

    var DEFAULT_SORT_DIR = {
      title: 'asc',
      word_count: 'desc',
      chapters: 'desc',
      published: 'desc',
      recently_updated: 'desc',
      most_followed: 'desc',
      most_readers: 'desc',
      most_views: 'desc'
    };

    function isCatalogSort(key) {
      return !!CATALOG_SORTS[String(key || '')];
    }

    function defaultSortDir(key) {
      var alias = SORT_ALIASES[key];
      var canonical = alias ? alias.sort : key;
      return DEFAULT_SORT_DIR[canonical] || 'desc';
    }

    function normalizeSort(sortKey, sortDir) {
      var key = String(sortKey || '').replace(/-/g, '_');
      var alias = SORT_ALIASES[key];
      var canonical = alias ? alias.sort : key;
      var dir = String(sortDir || '').toLowerCase();
      if (dir === 'asc' || dir === 'desc') return { sort: canonical, dir: dir };
      if (alias) return { sort: canonical, dir: alias.dir };
      return { sort: canonical, dir: defaultSortDir(canonical) };
    }

    var state = {
      draft: defaultFilters(),
      applied: defaultFilters(),
      lane: defaultSort,
      sortBy: defaultSort,
      sortDir: 'desc',
      searchQuery: '',
      page: 1,
      perPage: 24,
      totalPages: 1,
      totalItems: 0,
      view: 'grid',
      loading: false,
      schema: {}
    };

    function normalizeSlug(s) {
      s = String(s || '').trim().toLowerCase();
      if (!s) return '';
      s = s.replace(/\s+/g, '-').replace(/_+/g, '-');
      s = s.replace(/-+/g, '-');
      s = s.replace(/^-|-$/g, '');
      if (s === 'sci-fi' || s === 'scifi' || s === 'science_fiction' || s === 'sciencefiction') return 'science-fiction';
      return s;
    }

    function parseUrlGenres() {
      var out = [];
      try {
        var u = new URL(String(location.href || ''), String(location.origin || 'http://localhost'));
        var sp = u.searchParams;
        var vals = [];
        if (sp.has('genre')) vals = vals.concat(sp.getAll('genre'));
        // Back-compat for older internal param if present.
        if (!vals.length && sp.has('hw_genre')) vals = vals.concat(sp.getAll('hw_genre'));
        vals.forEach(function (v) {
          String(v || '').split(',').forEach(function (part) {
            var slug = normalizeSlug(part);
            if (!slug) return;
            if (out.indexOf(slug) < 0) out.push(slug);
          });
        });
      } catch (e) {}
      return out;
    }

    // Seed URL genres into draft+applied, and apply immediately on first load.
    (function seedGenresFromUrl() {
      var gs = parseUrlGenres();
      if (!gs.length) return;
      state.draft.genre = gs.slice();
      state.applied.genre = gs.slice();
      state.page = 1;
    })();

    function parseUrlSort() {
      try {
        var u = new URL(String(location.href || ''), String(location.origin || 'http://localhost'));
        var s = String(u.searchParams.get('sort_by') || u.searchParams.get('sort') || '').trim();
        return s.replace(/-/g, '_');
      } catch (e) {
        return '';
      }
    }

    function parseUrlLane() {
      try {
        var u = new URL(String(location.href || ''), String(location.origin || 'http://localhost'));
        return String(u.searchParams.get('lane') || '').trim().replace(/-/g, '_');
      } catch (e) {
        return '';
      }
    }

    function parseUrlSortDir() {
      try {
        var u = new URL(String(location.href || ''), String(location.origin || 'http://localhost'));
        return String(u.searchParams.get('sort_dir') || '').trim().toLowerCase();
      } catch (e) {
        return '';
      }
    }

    (function seedSortFromUrl() {
      var s = parseUrlSort();
      var lane = parseUrlLane();
      var dir = parseUrlSortDir();
      var norm = normalizeSort(s || defaultSort, dir);
      state.sortBy = norm.sort;
      state.sortDir = norm.dir;
      if (lane) state.lane = lane;
      else if (s && !isCatalogSort(s) && !isCatalogSort(norm.sort)) state.lane = norm.sort;
      else if (!s) { /* keep defaults */ }
      else state.lane = defaultSort;
    })();

    function parseUrlSearch() {
      try {
        var u = new URL(String(location.href || ''), String(location.origin || 'http://localhost'));
        return String(u.searchParams.get('search') || u.searchParams.get('q') || '').trim();
      } catch (e) {
        return '';
      }
    }

    (function seedSearchFromUrl() {
      var q = parseUrlSearch();
      if (!q) return;
      state.searchQuery = q;
      if (els.keyword) els.keyword.value = q;
    })();

    function sortLabel(key) {
      var labels = (state.schema && state.schema.sort_labels) ? state.schema.sort_labels : {};
      return labels[key] || String(key || '').replace(/_/g, ' ');
    }

    function parseJson(r) {
      return r.text().then(function (t) {
        try { return { ok: r.ok, status: r.status, data: JSON.parse(t) }; }
        catch (e) { return { ok: false, status: r.status, data: { message: t || 'Invalid JSON' } }; }
      });
    }

    function restNonce() {
      if (cfg.restNonce) return String(cfg.restNonce);
      if (window.wpApiSettings && window.wpApiSettings.nonce) return String(window.wpApiSettings.nonce);
      return '';
    }

    function restFetchOptions() {
      var opts = { credentials: 'same-origin' };
      var nonce = restNonce();
      if (nonce) opts.headers = { 'X-WP-Nonce': nonce };
      return opts;
    }

    function setLoading(v) {
      state.loading = !!v;
      if (els.loading) els.loading.hidden = !v;
    }

    function setSliderFill(slider, min, max, value) {
      if (!slider) return;
      var pct = ((value - min) / (max - min)) * 100;
      pct = Math.max(0, Math.min(100, pct));
      slider.style.setProperty('--hw-fill', pct + '%');
    }

    function lengthBounds(selected) {
      selected = selected || [];
      var hasS = selected.indexOf('short') >= 0;
      var hasM = selected.indexOf('medium') >= 0;
      var hasL = selected.indexOf('long') >= 0;
      if (!hasS && !hasM && !hasL) return { min: '', max: '' };
      if (hasS && hasM && hasL) return { min: '', max: '' };
      if (hasS && hasM && !hasL) return { min: '', max: '200000' };
      if (!hasS && hasM && hasL) return { min: '50000', max: '' };
      if (hasS && !hasM && hasL) return { min: '', max: '' };
      if (hasS) return { min: '', max: '49999' };
      if (hasM) return { min: '50000', max: '200000' };
      if (hasL) return { min: '200001', max: '' };
      return { min: '', max: '' };
    }

    function buildParams(page) {
      var p = new URLSearchParams();
      var f = state.applied;
      p.set('page', String(page || 1));
      p.set('per_page', String(state.perPage || 24));
      p.set('sort_by', state.sortBy || defaultSort);
      if (isCatalogSort(state.sortBy)) {
        p.set('sort_dir', state.sortDir || defaultSortDir(state.sortBy));
        /* Keep the selected ranking list when catalog-sorting. */
        if (state.lane) p.set('lane', state.lane);
      }
      if (state.searchQuery && String(state.searchQuery).trim()) {
        p.set('search', String(state.searchQuery).trim());
      }
      if (f.genre.length) p.set('genre', f.genre.join(','));
      if (f.exclude_genre.length) p.set('exclude_genre', f.exclude_genre.join(','));
      if (f.genre_match_mode === 'all') p.set('genre_match_mode', 'all');
      if (f.story_category.length) p.set('story_category', f.story_category.join(','));
      if (f.short_story) p.set('short_story', '1');
      if (f.status.length) p.set('status', f.status.join(','));
      if (f.tone.length) p.set('tone', f.tone.join(','));
      if (f.exclude_tone.length) p.set('exclude_tone', f.exclude_tone.join(','));
      if (f.trope.length) p.set('trope', f.trope.join(','));
      if (f.exclude_trope.length) p.set('exclude_trope', f.exclude_trope.join(','));
      if (f.setting.length) p.set('setting', f.setting.join(','));
      if (f.exclude_setting.length) p.set('exclude_setting', f.exclude_setting.join(','));
      if (f.protagonist.length) p.set('protagonist', f.protagonist.join(','));
      if (f.exclude_protagonist.length) p.set('exclude_protagonist', f.exclude_protagonist.join(','));
      if (f.theme.length) p.set('theme', f.theme.join(','));
      if (f.exclude_theme.length) p.set('exclude_theme', f.exclude_theme.join(','));
      if (f.narrative_style.length) p.set('narrative_style', f.narrative_style.join(','));
      if (f.exclude_narrative_style.length) p.set('exclude_narrative_style', f.exclude_narrative_style.join(','));
      if (f.mechanic.length) p.set('mechanic', f.mechanic.join(','));
      if (f.exclude_mechanic.length) p.set('exclude_mechanic', f.exclude_mechanic.join(','));
      if (f.content_flag.length) p.set('content_flag', f.content_flag.join(','));
      if (f.exclude_content_flag.length) p.set('exclude_content_flag', f.exclude_content_flag.join(','));
      if (f.tag_match_mode === 'all') p.set('tag_match_mode', 'all');

      var lb = lengthBounds(f.length_presets);
      if (lb.min !== '') p.set('length_words_min', lb.min);
      if (lb.max !== '') p.set('length_words_max', lb.max);

      if (parseFloat(f.rating_min) > 0) p.set('rating_min', String(f.rating_min));
      if (f.updates_per_week_min !== '') p.set('updates_per_week_min', String(f.updates_per_week_min));
      return p;
    }

    var seoCfg = cfg.seo || {};

    function seoFullTitle(part) {
      part = String(part || '').trim();
      var site = String(seoCfg.siteName || '').trim();
      var sep = String(seoCfg.sep || '-').trim() || '-';
      if (!part) return site;
      if (!site) return part;
      return part + ' ' + sep + ' ' + site;
    }

    function exploreTitlePart() {
      var search = state.searchQuery ? String(state.searchQuery).trim() : '';
      if (search) {
        var prefix = String(seoCfg.searchPrefix || 'Search: %s');
        return prefix.indexOf('%s') >= 0 ? prefix.replace('%s', search) : ('Search: ' + search);
      }
      var genreSlug = (state.applied.genre && state.applied.genre[0]) ? String(state.applied.genre[0]) : '';
      var genreName = genreSlug ? getTermName('genre', genreSlug) : '';
      var sort = String(state.sortBy || defaultSort);
      var sortLabels = seoCfg.titles || {};
      var sortLabel = sortLabels[sort] || '';
      var webSerials = String(seoCfg.webSerials || 'Web Serials');
      var base = String(seoCfg.baseTitle || 'Explore Web Serials');

      if (!genreName && (!sort || sort === defaultSort)) {
        return base;
      }
      if (genreName && sortLabel && sort === 'momentum') {
        return genreName + ' Trending ' + webSerials;
      }
      if (genreName && sortLabel && sort !== defaultSort) {
        return genreName + ' ' + sortLabel + ' ' + webSerials;
      }
      if (genreName) {
        return genreName + ' ' + webSerials;
      }
      if (sortLabel) {
        return sortLabel + ' ' + webSerials;
      }
      return base;
    }

    function syncShareableUrlAndTitle() {
      try {
        var url = new URL(window.location.href);
        ['genre', 'hw_genre', 'sort_by', 'sort', 'search', 'q', 'lane', 'sort_dir'].forEach(function (k) {
          url.searchParams.delete(k);
        });
        var sort = String(state.sortBy || defaultSort);
        if (sort) {
          url.searchParams.set('sort_by', sort);
        }
        if (state.lane) {
          url.searchParams.set('lane', state.lane);
        }
        if (isCatalogSort(sort)) {
          url.searchParams.set('sort_dir', state.sortDir || defaultSortDir(sort));
        }
        if (state.applied.genre && state.applied.genre.length) {
          url.searchParams.set('genre', state.applied.genre.join(','));
        }
        if (state.searchQuery && String(state.searchQuery).trim()) {
          url.searchParams.set('search', String(state.searchQuery).trim());
        }
        var next = url.pathname + url.search + url.hash;
        var cur = window.location.pathname + window.location.search + window.location.hash;
        if (next !== cur) {
          window.history.replaceState({}, '', next);
        }
      } catch (e) { /* ignore */ }
      document.title = seoFullTitle(exploreTitlePart());
    }

    function getTermName(cat, slug) {
      function pick(list) {
        list = list || [];
        for (var i = 0; i < list.length; i++) if (list[i].slug === slug) return list[i].name || slug;
        return slug;
      }
      if (cat === 'genre') return pick(state.schema.genre_terms);
      if (cat === 'status') return pick(state.schema.status_terms);
      if (cat === 'story_category') return pick(state.schema.story_category_terms);
      return pick((state.schema.tag_categories && state.schema.tag_categories[cat]) || []);
    }

    function bookmarkLabel(isActive) {
      return isActive ? 'Remove from Want to Read' : 'Add to Want to Read';
    }

    function setBookmarkUi(btn, isActive) {
      if (!btn) return;
      btn.classList.toggle('is-active', !!isActive);
      btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
      btn.setAttribute('aria-label', bookmarkLabel(!!isActive));
    }

    function roomPaintOn() {
      return document.documentElement.getAttribute('data-hw-room') === '1';
    }

    function roomVesselMarkup() {
      return '<div class="hw-card-vessel" role="img" aria-label="Open slot">'
        + '<svg class="hw-card-vessel__mark" viewBox="0 0 80 80" aria-hidden="true" focusable="false">'
        + '<path d="M40 10 L66 40 L40 70 L14 40 Z" fill="none" stroke="currentColor" stroke-width="1.3"></path>'
        + '<path d="M40 24 L54 40 L40 56 L26 40 Z" fill="currentColor" opacity="0.22"></path>'
        + '</svg></div>';
    }

    function cardMarkup(item) {
      if (item && item._promo) {
        return '<div class="hw-explore-card-wrap hw-explore-card-wrap--promo" role="listitem">'
          + (item.card_html || '')
          + '</div>';
      }
      if (item._dummy) {
        var dummyHtml = roomPaintOn() ? roomVesselMarkup() : (item.card_html || '');
        return '<div class="hw-explore-card-wrap hw-explore-card-wrap--dummy">' + dummyHtml + '</div>';
      }
      var isActive = !!(item.is_want_to_read || item.reader_status === 'want_to_read');
      var active = isActive ? ' is-active' : '';
      var pressed = isActive ? 'true' : 'false';
      return '<article class="hw-explore-card-wrap" data-hw-story-id="' + item.id + '">' 
        + '<span class="hw-explore-rank">#' + item.rank + '</span>'
        + '<button type="button" class="hw-explore-bookmark' + active + '" aria-label="' + esc(bookmarkLabel(isActive)) + '" aria-pressed="' + pressed + '" data-hw-bookmark="' + item.id + '">'
        + '<svg class="hw-explore-bookmark__svg" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M6 2h12a2 2 0 0 1 2 2v18l-8-4-8 4V4a2 2 0 0 1 2-2z"/></svg>'
        + '</button>'
        + (item.card_html || '')
        + '</article>';
    }

    /** Controlled promo insertion — mirrors hw_explore_insert_promo_slots / insertPromoSlots.ts */
    function insertPromoSlots(organics, promos, rules) {
      var every = Math.max(1, parseInt((rules && rules.every) || 6, 10) || 6);
      var offset = Math.max(0, parseInt((rules && rules.offset) || 2, 10) || 0);
      var max = Math.max(0, parseInt((rules && rules.max) || 3, 10) || 0);
      var list = (organics || []).slice();
      var promoList = (promos || []).slice();
      if (!list.length) return [];
      if (!promoList.length || max === 0) return list;

      var out = [];
      var promoCursor = 0;
      var sinceLast = 0;
      var organicsSeen = 0;
      var cap = Math.min(max, promoList.length);

      for (var i = 0; i < list.length; i++) {
        out.push(list[i]);
        organicsSeen += 1;
        sinceLast += 1;
        if (promoCursor < cap && organicsSeen >= offset && sinceLast >= every) {
          var p = promoList[promoCursor] || {};
          out.push({
            _promo: true,
            id: p.id || ('promo-' + promoCursor),
            card_html: p.card_html || ''
          });
          promoCursor += 1;
          sinceLast = 0;
        }
      }
      return out;
    }

    function renderResults(items, promos, promoRules) {
      var arr = insertPromoSlots((items || []).slice(), promos || [], promoRules || {});
      var html = arr.map(cardMarkup).join('');
      els.results.innerHTML = html;
      els.results.classList.toggle('hw-explore-results--list', state.view === 'list');
      bindBookmarks();
    }

    function renderStorySkeletons(count) {
      if (!els.results) return;
      var n = Math.max(3, parseInt(count || 12, 10) || 12);
      var html = '';
      for (var i = 0; i < n; i++) {
        html += '<article class="hw-explore-skel-card" aria-hidden="true">'
          + '<div class="hw-explore-skel hw-explore-skel--cover"></div>'
          + '<div class="hw-explore-skel-row"><div class="hw-explore-skel hw-explore-skel--line"></div></div>'
          + '<div class="hw-explore-skel-row"><div class="hw-explore-skel hw-explore-skel--line short"></div></div>'
          + '<div class="hw-explore-skel-row stats"><div class="hw-explore-skel hw-explore-skel--dot"></div><div class="hw-explore-skel hw-explore-skel--dot"></div><div class="hw-explore-skel hw-explore-skel--dot"></div></div>'
          + '</article>';
      }
      els.results.innerHTML = html;
    }

    function bindBookmarks() {
      els.results.querySelectorAll('[data-hw-bookmark]').forEach(function (btn) {
        if (btn.getAttribute('data-hw-bound') === '1') return;
        btn.setAttribute('data-hw-bound', '1');
        btn.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          if (btn.disabled || btn.getAttribute('data-hw-bookmark-busy') === '1') return;
          var storyId = btn.getAttribute('data-hw-bookmark') || '0';
          var nextStatus = btn.classList.contains('is-active') ? 'none' : 'want_to_read';
          btn.setAttribute('data-hw-bookmark-busy', '1');
          btn.disabled = true;
          var body = new URLSearchParams();
          body.set('action', 'hw_set_reader_status');
          body.set('nonce', cfg.nonce || '');
          body.set('story_id', storyId);
          body.set('status', nextStatus);
          fetch(cfg.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: body.toString()
          }).then(parseJson).then(function (res) {
            if (res.data && res.data.success) {
              var saved = (res.data.data && res.data.data.status) ? String(res.data.data.status) : nextStatus;
              setBookmarkUi(btn, saved === 'want_to_read');
            }
          }).finally(function () {
            btn.disabled = false;
            btn.removeAttribute('data-hw-bookmark-busy');
          });
        });
      });
    }

    function updateCounts(total) {
      var n = Math.max(0, parseInt(total || 0, 10) || 0).toLocaleString();
      if (els.resultsCount) els.resultsCount.textContent = n;
      if (els.resultsCountSidebar) els.resultsCountSidebar.textContent = n;
    }

    function pageListWindow(cur, total) {
      var out = [];
      var t = Math.max(1, total);
      var c = Math.min(Math.max(1, cur), t);
      if (t <= 9) {
        for (var i = 1; i <= t; i++) out.push(i);
        return out;
      }
      out.push(1);
      var start = Math.max(2, c - 2);
      var end = Math.min(t - 1, c + 2);
      if (start > 2) out.push('\u2026');
      for (var j = start; j <= end; j++) out.push(j);
      if (end < t - 1) out.push('\u2026');
      out.push(t);
      return out;
    }

    function renderPagination(pg) {
      if (!els.pagination) return;
      var totalPages = Math.max(1, parseInt((pg && pg.total_pages) || state.totalPages, 10) || 1);
      var cur = Math.min(Math.max(1, parseInt((pg && pg.page) || state.page, 10) || 1), totalPages);
      state.page = cur;
      state.totalPages = totalPages;
      if (totalPages <= 1) {
        els.pagination.innerHTML = '';
        els.pagination.hidden = true;
        return;
      }
      els.pagination.hidden = false;
      function btn(label, page, disabled, active) {
        var d = disabled ? ' disabled' : '';
        var a = active ? ' is-active' : '';
        return '<button type="button" class="hw-explore-page-btn' + a + '" data-hw-page="' + esc(String(page)) + '"' + d + '>' + label + '</button>';
      }
      var parts = [];
      parts.push(btn('Prev', 'prev', cur <= 1, false));
      pageListWindow(cur, totalPages).forEach(function (p) {
        if (p === '\u2026') parts.push('<span class="hw-explore-page-ellipsis" aria-hidden="true">\u2026</span>');
        else parts.push(btn(String(p), p, false, p === cur));
      });
      parts.push(btn('Next', 'next', cur >= totalPages, false));
      els.pagination.innerHTML = parts.join('');
    }

    function renderFilterGroupSkeleton(selector, cards) {
      var container = root.querySelector(selector);
      if (!container) return;
      var count = Math.max(4, parseInt(cards || 8, 10) || 8);
      var html = '<div class="hw-explore-tag-grid hw-explore-tag-grid--skeleton">';
      for (var i = 0; i < count; i++) {
        html += '<span class="hw-explore-tag-card hw-explore-tag-card--skeleton" aria-hidden="true"><span class="hw-explore-skel hw-explore-skel--chip"></span></span>';
      }
      html += '</div>';
      container.innerHTML = html;
    }

    function renderFilterSkeletons() {
      renderFilterGroupSkeleton('[data-hw-filter-group="genre"]', 12);
      renderFilterGroupSkeleton('[data-hw-filter-group="trope"]', 10);
      renderFilterGroupSkeleton('[data-hw-filter-group="setting"]', 8);
      renderFilterGroupSkeleton('[data-hw-filter-group="protagonist"]', 8);
      renderFilterGroupSkeleton('[data-hw-filter-group="theme"]', 8);
      renderFilterGroupSkeleton('[data-hw-filter-group="tone"]', 8);
      renderFilterGroupSkeleton('[data-hw-filter-group="narrative_style"]', 6);
      renderFilterGroupSkeleton('[data-hw-filter-group="content_flag"]', 6);
      renderFilterGroupSkeleton('[data-hw-filter-group="mechanic"]', 6);
    }

    function fetchStories() {
      if (state.loading) return;
      setLoading(true);
      renderStorySkeletons(state.perPage || 12);
      if (els.empty) els.empty.hidden = true;
      var url = storiesUrl + (storiesUrl.indexOf('?') >= 0 ? '&' : '?') + buildParams(state.page).toString();
      fetch(url, restFetchOptions())
        .then(parseJson)
        .then(function (res) {
          if (!res.ok) throw new Error((res.data && (res.data.message || res.data.code)) || ('HTTP ' + res.status));
          var data = res.data && res.data.data && Array.isArray(res.data.data.items) ? res.data.data : (res.data || {});
          var items = Array.isArray(data.items) ? data.items : [];
          var pg = data.pagination || {};
          var total = parseInt(pg.total, 10);
          if (isNaN(total)) total = items.length;
          var totalPages = Math.max(1, parseInt(pg.total_pages, 10) || 1);
          var respPage = parseInt(pg.page, 10) || state.page;
          if (items.length === 0 && state.page > 1 && total > 0) {
            state.page = totalPages;
            setTimeout(function () { fetchStories(); }, 0);
            return;
          }
          renderResults(items, data.promos || [], data.promo_rules || {});
          updateCounts(total);
          state.totalItems = total;
          state.totalPages = totalPages;
          state.page = respPage;
          renderPagination(pg);
          if (els.empty) {
            var emptyP = els.empty.querySelector('p');
            if (items.length === 0 && data.empty_message && emptyP) {
              emptyP.textContent = String(data.empty_message);
            } else if (emptyP) {
              emptyP.textContent = polishEnabled
                ? 'No stories match your filters'
                : 'No stories match your filters';
            }
            var emptyHint = els.empty.querySelector('.hw-explore-empty__hint');
            if (emptyHint && items.length === 0 && state.searchQuery) {
              emptyHint.textContent = 'Try a shorter title, fewer tags, or reset filters.';
            } else if (emptyHint && items.length === 0) {
              emptyHint.textContent = 'Try removing a tag or widening length.';
            }
            els.empty.hidden = (els.results.children.length > 0);
          }
        })
        .catch(function () {
          els.results.innerHTML = '';
          if (els.empty) els.empty.hidden = false;
          updateCounts(0);
          state.totalPages = 1;
          state.totalItems = 0;
          renderPagination({ page: 1, total_pages: 1, total: 0 });
        })
        .finally(function () {
          setLoading(false);
          syncShareableUrlAndTitle();
        });
    }

    function renderTagGroup(container, key, options, emptyMessage) {
      if (!container) return;
      options = Array.isArray(options) ? options : [];
      if (!options.length) {
        container.innerHTML = '<p class="hw-explore-empty-inline">' + esc(emptyMessage || 'No options available yet.') + '</p>';
        return;
      }
      var chipClass = 'hw-explore-tag-card';
      if (key === 'genre') chipClass += ' hw-explore-genre-chip';
      else chipClass += ' hw-explore-tag-chip';
      var html = '<div class="hw-explore-tag-grid">';
      options.forEach(function (o) {
        html += '<button type="button" class="' + chipClass + '" data-hw-tri-key="' + esc(key) + '" data-hw-tri-value="' + esc(o.slug) + '" data-state="neutral">'
          + '<span class="hw-explore-tag-card__label">' + esc(o.name) + '</span>'
          + '<span class="hw-explore-tag-card__state" aria-hidden="true"></span>'
          + '</button>';
      });
      html += '</div>';
      container.innerHTML = html;
    }

    function renderStatus(schema) {
      var holder = root.querySelector('[data-hw-status-pills]');
      if (!holder) return;
      var by = {};
      (schema.status_terms || []).forEach(function (t) { by[t.slug] = t.name; });
      var statuses = ['ongoing', 'completed', 'hiatus', 'dropped', 'stubbed'];
      function statusIcon(slug) {
        if (slug === 'ongoing') return '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 3a9 9 0 1 0 9 9h-2a7 7 0 1 1-7-7V3z"/><path fill="currentColor" d="M10 8l6 4-6 4z"/></svg>';
        if (slug === 'completed') return '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2zm-1 14-4-4 1.4-1.4L11 13.2l4.6-4.6L17 10z"/></svg>';
        if (slug === 'hiatus') return '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2zM9 16H7V8h2zm8 0h-2V8h2z"/></svg>';
        if (slug === 'dropped') return '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2zm4.3 12.9L14.9 16 12 13.1 9.1 16 7.7 14.6 10.6 11.7 7.7 8.8l1.4-1.4 2.9 2.9 2.9-2.9 1.4 1.4-2.9 2.9z"/></svg>';
        return '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M9 4h2v7L8 14l1.4 1.4L12 12.8l2.6 2.6L16 14l-3-3V4h2v2h3V3H6v3h3zm-4 9h14v8H5z"/></svg>';
      }
      var html = '<div class="hw-explore-filter-group"><div class="hw-explore-filter-label">Status</div><div class="hw-explore-pill-row hw-explore-pill-row--status">';
      statuses.forEach(function (slug) {
        var label = by[slug] || (slug.charAt(0).toUpperCase() + slug.slice(1));
        html += '<button type="button" class="hw-explore-pill" data-hw-status-pill="' + esc(slug) + '" aria-pressed="false"><span class="hw-explore-pill-icon">' + statusIcon(slug) + '</span><span>' + esc(label) + '</span></button>';
      });
      html += '</div><p class="hw-explore-filter-preview" data-hw-status-preview>Any status</p></div>';
      holder.innerHTML = html;
    }

    function renderStoryCategory(schema) {
      var holder = root.querySelector('[data-hw-story-category]');
      if (!holder) return;
      function nm(slug) {
        var list = schema.story_category_terms || [];
        for (var i = 0; i < list.length; i++) if (list[i].slug === slug) return list[i].name || slug;
        return slug;
      }
      holder.innerHTML = '<div class="hw-explore-filter-group"><div class="hw-explore-filter-label">Story category</div>'
        + '<div class="hw-explore-pill-row hw-explore-pill-row--wrap">'
        + '<button type="button" class="hw-explore-pill" data-hw-type-pill="original" aria-pressed="false">' + esc(nm('original')) + '</button>'
        + '<button type="button" class="hw-explore-pill" data-hw-type-pill="fanfiction" aria-pressed="false">' + esc(nm('fanfiction')) + '</button>'
        + '<button type="button" class="hw-explore-pill" data-hw-short-pill="1" aria-pressed="false">Short Story</button>'
        + '</div>'
        + '<p class="hw-explore-filter-preview" data-hw-category-preview>All categories</p></div>';
    }

    function initFilters(schema) {
      state.schema = schema || {};
      var labels = schema.sort_labels || {};
      var sorts = schema.catalog_sort_options || schema.simple_sort_options || schema.sort_options || ['title_az', 'word_count', 'recently_updated', 'most_followed'];
      if (Array.isArray(schema.catalog_sort_options)) {
        schema.catalog_sort_options.forEach(function (k) { CATALOG_SORTS[k] = 1; });
      }
      // Keep current discovery ranking even when it is not in the catalog Sort by list.
      if (sorts.indexOf(state.sortBy) < 0 && (schema.simple_sort_options || []).indexOf(state.sortBy) < 0) {
        state.sortBy = state.lane || defaultSort;
      }
      if (!state.lane) state.lane = isCatalogSort(state.sortBy) ? defaultSort : state.sortBy;
      var sortHtml = '<option value="">List order · ' + esc(labels[state.lane] || state.lane || 'Trending') + '</option>';
      sortHtml += sorts.map(function (s) { return '<option value="' + esc(s) + '">' + esc(labels[s] || s.replace(/_/g, ' ')) + '</option>'; }).join('');
      root.querySelectorAll('[data-hw-sort]').forEach(function (sel) {
        sel.innerHTML = sortHtml;
        sel.value = isCatalogSort(state.sortBy) ? state.sortBy : '';
        ensureSortDirControl(sel);
      });
      syncSortDirControl();

      renderStatus(schema);
      renderStoryCategory(schema);
      renderTagGroup(root.querySelector('[data-hw-filter-group="genre"]'), 'genre', schema.genre_terms || [], 'No curated genres found.');
      renderTagGroup(root.querySelector('[data-hw-filter-group="trope"]'), 'trope', (schema.tag_categories && schema.tag_categories.trope) || [], 'No tags found yet.');
      renderTagGroup(root.querySelector('[data-hw-filter-group="setting"]'), 'setting', (schema.tag_categories && schema.tag_categories.setting) || [], 'No tags found yet.');
      renderTagGroup(root.querySelector('[data-hw-filter-group="protagonist"]'), 'protagonist', (schema.tag_categories && schema.tag_categories.protagonist) || [], 'No tags found yet.');
      renderTagGroup(root.querySelector('[data-hw-filter-group="theme"]'), 'theme', (schema.tag_categories && schema.tag_categories.theme) || [], 'No tags found yet.');
      renderTagGroup(root.querySelector('[data-hw-filter-group="tone"]'), 'tone', (schema.tag_categories && schema.tag_categories.tone) || [], 'No tags found yet.');
      renderTagGroup(root.querySelector('[data-hw-filter-group="narrative_style"]'), 'narrative_style', (schema.tag_categories && schema.tag_categories.narrative_style) || [], 'No tags found yet.');
      renderTagGroup(root.querySelector('[data-hw-filter-group="content_flag"]'), 'content_flag', (schema.tag_categories && schema.tag_categories.content_flag) || [], 'No tags found yet.');
      renderTagGroup(root.querySelector('[data-hw-filter-group="mechanic"]'), 'mechanic', (schema.tag_categories && schema.tag_categories.mechanic) || [], 'No tags found yet.');
      syncControls();
      updatePreviews();
    }

    function syncControls() {
      forEachExplore('[data-hw-length]', function (btn) {
        var slug = btn.getAttribute('data-hw-length') || '';
        var presets = state.draft.length_presets || [];
        var isActive = slug === '' ? presets.length === 0 : presets.indexOf(slug) >= 0;
        btn.classList.toggle('is-active', isActive);
        btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
      });
      forEachExplore('[data-hw-status-pill]', function (btn) {
        var slug = btn.getAttribute('data-hw-status-pill') || '';
        var isActive = state.draft.status.indexOf(slug) >= 0;
        btn.classList.toggle('is-active', isActive);
        btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
      });
      forEachExplore('[data-hw-type-pill]', function (btn) {
        var slug = btn.getAttribute('data-hw-type-pill') || '';
        var isActive = state.draft.story_category.indexOf(slug) >= 0;
        btn.classList.toggle('is-active', isActive);
        btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
      });
      forEachExplore('[data-hw-short-pill]', function (sp) {
        var shortOn = !!state.draft.short_story;
        sp.classList.toggle('is-active', shortOn);
        sp.setAttribute('aria-pressed', shortOn ? 'true' : 'false');
      });

      var rv = Math.max(0, Math.min(5, toNum(state.draft.rating_min, 0)));
      state.draft.rating_min = String(rv);
      if (els.ratingSlider) { els.ratingSlider.value = String(rv); setSliderFill(els.ratingSlider, 0, 5, rv); }
      if (els.ratingOut) els.ratingOut.textContent = rv > 0 ? rv.toFixed(1) + '+' : 'Any';
      if (els.ratingEdit) els.ratingEdit.textContent = rv > 0 ? rv.toFixed(1) + '+' : 'Any';
      if (els.starsFill) els.starsFill.style.width = (rv / 5 * 100) + '%';

      var uvRaw = String(state.draft.updates_per_week_min || '').trim();
      var uv = uvRaw === '' ? NaN : parseFloat(uvRaw);
      if (els.updatesSlider) {
        var sliderVal = (isNaN(uv) || uv <= 0 || uv > 14 || Math.round(uv) !== uv) ? 0 : uv;
        els.updatesSlider.value = String(sliderVal);
        setSliderFill(els.updatesSlider, 0, 14, sliderVal);
      }
      if (els.updatesEdit) els.updatesEdit.textContent = (!uvRaw || isNaN(uv)) ? 'Any' : (uv >= 14 ? '14+' : String(uv));

      forEachExplore('[data-hw-tri-key]', function (el) {
        var k = el.getAttribute('data-hw-tri-key') || '';
        var v = el.getAttribute('data-hw-tri-value') || '';
        var stateName = 'neutral';
        if ((state.draft[k] || []).indexOf(v) >= 0) stateName = 'include';
        else if ((state.draft['exclude_' + k] || []).indexOf(v) >= 0) stateName = 'exclude';
        el.setAttribute('data-state', stateName);
      });
      root.querySelectorAll('[data-hw-sort]').forEach(function (sel) { sel.value = state.sortBy; });
      forEachExplore('[data-hw-genre-match]', function (btn) {
        btn.classList.toggle('is-active', (btn.getAttribute('data-hw-genre-match') || 'any') === (state.draft.genre_match_mode || 'any'));
      });
      forEachExplore('[data-hw-tag-match]', function (btn) {
        btn.classList.toggle('is-active', (btn.getAttribute('data-hw-tag-match') || 'any') === (state.draft.tag_match_mode || 'any'));
      });
    }

    function updatePreviews() {
      if (els.genrePreview) {
        var genreTotal = (state.draft.genre || []).length + (state.draft.exclude_genre || []).length;
        els.genrePreview.textContent = genreTotal + ' ' + (genreTotal === 1 ? 'genre selected' : 'genres selected');
      }
      var includeCount = 0;
      var excludeCount = 0;
      ['trope', 'setting', 'protagonist', 'theme', 'tone', 'narrative_style', 'content_flag', 'mechanic'].forEach(function (k) {
        includeCount += (state.draft[k] || []).length;
        excludeCount += (state.draft['exclude_' + k] || []).length;
      });
      var totalTags = includeCount + excludeCount;
      if (els.tagsSelected) {
        els.tagsSelected.innerHTML = '<span class="hw-explore-mini-chip' + (totalTags ? '' : ' hw-explore-mini-chip--muted') + '">'
          + includeCount + ' included \u00b7 ' + excludeCount + ' excluded</span>';
      }
      if (els.tagPreview) {
        els.tagPreview.textContent = totalTags + ' ' + (totalTags === 1 ? 'tag filter selected' : 'tag filters selected');
      }
      if (els.tagsCount) els.tagsCount.textContent = String(totalTags);
      if (els.genresSelected) {
        var gi = (state.draft.genre || []).length;
        var ge = (state.draft.exclude_genre || []).length;
        els.genresSelected.innerHTML = '<span class="hw-explore-mini-chip' + ((gi + ge) ? '' : ' hw-explore-mini-chip--muted') + '">'
          + gi + ' included \u00b7 ' + ge + ' excluded</span>';
      }
      updateBasicsPreviews();
    }

    function filterPanelScope() {
      return els.filterSidebar || els.filtersModal || root;
    }

    function updateBasicsPreviews() {
      var panel = filterPanelScope();
      var categoryEl = panel.querySelector('[data-hw-category-preview]');
      if (categoryEl) {
        var catParts = (state.draft.story_category || []).map(function (slug) {
          return getTermName('story_category', slug);
        });
        if (state.draft.short_story) catParts.push('Short Story');
        var catText = catParts.length ? 'Selected: ' + catParts.join(', ') : 'All categories';
        categoryEl.textContent = catText;
        categoryEl.classList.toggle('is-selected', catParts.length > 0);
      }
      var statusEl = panel.querySelector('[data-hw-status-preview]');
      if (statusEl) {
        var statusParts = (state.draft.status || []).map(function (slug) {
          return getTermName('status', slug);
        });
        var statusText = statusParts.length ? 'Selected: ' + statusParts.join(', ') : 'Any status';
        statusEl.textContent = statusText;
        statusEl.classList.toggle('is-selected', statusParts.length > 0);
      }
      var lengthEl = panel.querySelector('[data-hw-length-preview]');
      if (lengthEl) {
        var lenMap = { short: 'Short', medium: 'Medium', long: 'Long' };
        var presets = state.draft.length_presets || [];
        var lenParts = presets.map(function (slug) { return lenMap[slug] || slug; });
        var lenText = lenParts.length ? 'Selected: ' + lenParts.join(', ') : 'Any length';
        lengthEl.textContent = lenText;
        lengthEl.classList.toggle('is-selected', lenParts.length > 0);
      }
    }

    function renderAppliedChips() {
      if (!els.chips) return;
      var f = state.applied;
      var defs = [];
      function addArr(k, prefix) { (f[k] || []).forEach(function (slug) { defs.push({ key: k, slug: slug, label: prefix + getTermName(k, slug) }); }); }
      function addExcludedArr(k, prefix) { (f['exclude_' + k] || []).forEach(function (slug) { defs.push({ key: 'exclude_' + k, slug: slug, label: prefix + getTermName(k, slug) }); }); }
      addArr('genre', 'Genre: ');
      addExcludedArr('genre', 'Exclude Genre: ');
      if ((f.genre || []).length > 1) defs.push({ key: 'genre_match_mode', slug: '', label: 'Genres: match ' + (f.genre_match_mode === 'all' ? 'all' : 'any') });
      addArr('story_category', 'Type: ');
      if (f.short_story) defs.push({ key: 'short_story', slug: '1', label: 'Short Story' });
      addArr('status', 'Status: ');
      addArr('tone', 'Tone: ');
      addExcludedArr('tone', 'Exclude Tone: ');
      ['trope', 'setting', 'protagonist', 'theme', 'narrative_style', 'content_flag', 'mechanic'].forEach(function (k) { addArr(k, ''); addExcludedArr(k, 'Exclude '); });
      var tagIncCount = 0;
      ['tone', 'trope', 'setting', 'protagonist', 'theme', 'narrative_style', 'content_flag', 'mechanic'].forEach(function (k) { tagIncCount += (f[k] || []).length; });
      if (tagIncCount > 1) defs.push({ key: 'tag_match_mode', slug: '', label: 'Tags: match ' + (f.tag_match_mode === 'all' ? 'all' : 'any') });
      if (f.length_presets && f.length_presets.length) defs.push({ key: 'length_presets', slug: '', label: 'Length: ' + f.length_presets.join(', ') });
      if (parseFloat(f.rating_min) > 0) defs.push({ key: 'rating_min', slug: '', label: 'Rating: ' + parseFloat(f.rating_min).toFixed(1) + '+' });
      if (f.updates_per_week_min !== '') defs.push({ key: 'updates_per_week_min', slug: '', label: 'Updates: ' + f.updates_per_week_min + '+' });
      if (state.searchQuery) defs.push({ key: 'search', slug: '', label: 'Search: ' + state.searchQuery });
      if (els.clearAll) els.clearAll.hidden = defs.length === 0;
      if (els.editFilters) els.editFilters.hidden = defs.length === 0;
      els.chips.innerHTML = defs.map(function (d) {
        return '<span class="hw-explore-chip" data-hw-chip-key="' + esc(d.key) + '" data-hw-chip-slug="' + esc(d.slug) + '">' + esc(d.label)
          + '<button type="button" class="hw-explore-chip-remove" aria-label="Remove">\u00d7</button></span>';
      }).join('') + '<span class="hw-explore-chip hw-explore-chip--sort">Sort: ' + esc(sortLabel(state.sortBy)) + '</span>';
      updateFilterCountBadge();
      syncRankLanes();
    }

    function countActiveFilters() {
      var f = state.applied;
      var n = 0;
      function addLen(arr) { n += (arr && arr.length) ? arr.length : 0; }
      addLen(f.genre); addLen(f.exclude_genre);
      addLen(f.story_category); addLen(f.status);
      addLen(f.length_presets);
      ['tone', 'trope', 'setting', 'protagonist', 'theme', 'narrative_style', 'content_flag', 'mechanic'].forEach(function (k) {
        addLen(f[k]);
        addLen(f['exclude_' + k]);
      });
      if (f.short_story) n += 1;
      if (parseFloat(f.rating_min) > 0) n += 1;
      if (f.updates_per_week_min !== '') n += 1;
      if (state.searchQuery) n += 1;
      return n;
    }

    function updateFilterCountBadge() {
      if (!els.filterCount) return;
      var n = countActiveFilters();
      if (n > 0) {
        els.filterCount.hidden = false;
        els.filterCount.textContent = String(n);
      } else {
        els.filterCount.hidden = true;
        els.filterCount.textContent = '0';
      }
    }

    function syncRankLanes() {
      var key = String(state.lane || state.sortBy || '');
      if (key === 'acclaim') key = 'critical';
      root.querySelectorAll('[data-hw-rank-lane]').forEach(function (btn) {
        var lane = String(btn.getAttribute('data-hw-rank-lane') || '');
        var on = lane === key || (lane === 'critical' && key === 'acclaim');
        btn.classList.toggle('is-active', on);
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
      var labels = (state.schema && state.schema.sort_labels) || {};
      root.querySelectorAll('[data-hw-sort]').forEach(function (sel) {
        var rankingOpt = sel.querySelector('option[value=""]');
        if (rankingOpt) {
          rankingOpt.textContent = 'List order · ' + (labels[state.lane] || state.lane || 'Trending');
        }
        sel.value = isCatalogSort(state.sortBy) ? state.sortBy : '';
        ensureSortDirControl(sel);
      });
      syncSortDirControl();
    }

    function parkOverlay(modal, homeRef) {
      if (!modal || !homeRef) return;
      if (!homeRef.parent) {
        homeRef.parent = modal.parentNode;
        homeRef.next = modal.nextSibling;
      }
      document.body.appendChild(modal);
    }

    function restoreOverlay(modal, homeRef) {
      if (!modal || !homeRef || !homeRef.parent) return;
      if (homeRef.next && homeRef.next.parentNode === homeRef.parent) {
        homeRef.parent.insertBefore(modal, homeRef.next);
      } else {
        homeRef.parent.appendChild(modal);
      }
    }

    function isExploreEventTarget(t) {
      if (!t) return false;
      if (t.nodeType !== 1) t = t.parentElement;
      if (!t || typeof t.closest !== 'function') return false;
      if (root.contains(t)) return true;
      if (els.filtersModal && els.filtersModal.contains(t)) return true;
      if (els.tagsModal && els.tagsModal.contains(t)) return true;
      if (els.genresModal && els.genresModal.contains(t)) return true;
      return false;
    }

    function forEachExplore(selector, fn) {
      var seen = [];
      function walk(scope) {
        if (!scope) return;
        scope.querySelectorAll(selector).forEach(function (el) {
          if (seen.indexOf(el) !== -1) return;
          seen.push(el);
          fn(el);
        });
      }
      walk(root);
      walk(els.filtersModal);
      walk(els.tagsModal);
      walk(els.genresModal);
    }

    function syncOverlayOpenClass() {
      var filtersOpen = els.filtersModal && !els.filtersModal.hidden;
      var tagsOpen = els.tagsModal && !els.tagsModal.hidden;
      var genresOpen = els.genresModal && !els.genresModal.hidden;
      document.documentElement.classList.toggle('hw-explore-overlay-open', !!(filtersOpen || tagsOpen || genresOpen));
      document.body.classList.toggle('hw-explore-filters-open', !!filtersOpen);
    }

    var tagsModalHome = { parent: null, next: null };
    var genresModalHome = { parent: null, next: null };
    var filtersModalHome = { parent: null, next: null };

    function setTagsModalOpen(open) {
      if (!els.tagsModal) return;
      if (open) {
        parkOverlay(els.tagsModal, tagsModalHome);
        els.tagsModal.hidden = false;
      } else {
        els.tagsModal.hidden = true;
        restoreOverlay(els.tagsModal, tagsModalHome);
      }
      syncOverlayOpenClass();
    }

    function setGenresModalOpen(open) {
      if (!els.genresModal) return;
      if (open) {
        parkOverlay(els.genresModal, genresModalHome);
        els.genresModal.hidden = false;
      } else {
        els.genresModal.hidden = true;
        restoreOverlay(els.genresModal, genresModalHome);
      }
      syncOverlayOpenClass();
    }

    function setFiltersOpen(open) {
      if (!els.filtersModal) return;
      open = !!open;
      if (open) {
        parkOverlay(els.filtersModal, filtersModalHome);
        els.filtersModal.hidden = false;
        syncControls();
        updatePreviews();
      } else {
        els.filtersModal.hidden = true;
        restoreOverlay(els.filtersModal, filtersModalHome);
      }
      root.classList.toggle('is-filters-open', open);
      var btn = root.querySelector('[data-hw-open-filters]');
      if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (els.filterSidebar) {
        els.filterSidebar.setAttribute('aria-hidden', open ? 'false' : 'true');
      }
      syncOverlayOpenClass();
    }

    function ensureSortDirControl(sel) {
      if (!sel || !sel.parentNode) return;
      var wrap = sel.parentNode.querySelector('[data-hw-sort-dir]');
      if (wrap) return;
      wrap = document.createElement('div');
      wrap.className = 'hw-explore-toolbar__dir';
      wrap.setAttribute('data-hw-sort-dir', '1');
      wrap.setAttribute('role', 'group');
      wrap.setAttribute('aria-label', 'Sort direction');
      wrap.innerHTML = '<button type="button" class="hw-explore-toolbar__dir-btn" data-hw-sort-dir-btn="asc">Asc</button>'
        + '<button type="button" class="hw-explore-toolbar__dir-btn" data-hw-sort-dir-btn="desc">Desc</button>';
      if (sel.nextSibling) sel.parentNode.insertBefore(wrap, sel.nextSibling);
      else sel.parentNode.appendChild(wrap);
    }

    function syncSortDirControl() {
      var show = isCatalogSort(state.sortBy);
      root.querySelectorAll('[data-hw-sort-dir]').forEach(function (wrap) {
        wrap.hidden = !show;
        var dir = state.sortDir || defaultSortDir(state.sortBy);
        wrap.querySelectorAll('[data-hw-sort-dir-btn]').forEach(function (btn) {
          var on = (btn.getAttribute('data-hw-sort-dir-btn') || '') === dir;
          btn.classList.toggle('is-active', on);
          btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
      });
    }

    function applyLane(laneKey, fetchNow) {
      var s = String(laneKey || '').replace(/-/g, '_');
      if (!s) return;
      state.lane = s;
      /* Keep catalog Sort by when set; otherwise order by the new list. */
      if (!isCatalogSort(state.sortBy)) {
        state.sortBy = s;
        state.sortDir = 'desc';
      }
      syncRankLanes();
      syncSortDirControl();
      renderAppliedChips();
      state.page = 1;
      if (fetchNow !== false) fetchStories();
    }

    function applyCatalogSort(sortKey, fetchNow) {
      var s = String(sortKey || '').replace(/-/g, '_');
      if (!s) {
        state.sortBy = state.lane || defaultSort;
        state.sortDir = 'desc';
      } else {
        var norm = normalizeSort(s, '');
        state.sortBy = norm.sort;
        state.sortDir = norm.dir;
      }
      syncRankLanes();
      syncSortDirControl();
      renderAppliedChips();
      state.page = 1;
      if (fetchNow !== false) fetchStories();
    }

    function applySortDir(dir, fetchNow) {
      var d = String(dir || '').toLowerCase();
      if (d !== 'asc' && d !== 'desc') return;
      state.sortDir = d;
      syncSortDirControl();
      state.page = 1;
      if (fetchNow !== false) fetchStories();
    }

    function applySortBy(sortKey, fetchNow) {
      var s = String(sortKey || '').replace(/-/g, '_');
      if (!s) {
        applyCatalogSort('', fetchNow);
        return;
      }
      if (isCatalogSort(s)) applyCatalogSort(s, fetchNow);
      else applyLane(s, fetchNow);
    }

    function runKeywordSearch() {
      state.searchQuery = els.keyword ? String(els.keyword.value || '').trim() : '';
      state.page = 1;
      renderAppliedChips();
      fetchStories();
    }

    function removeAppliedChip(key, slug) {
      function drop(obj, k) { obj[k] = (obj[k] || []).filter(function (x) { return x !== slug; }); }
      if (key === 'short_story') { state.applied.short_story = false; state.draft.short_story = false; }
      else if (key === 'length_presets') { state.applied.length_presets = []; state.draft.length_presets = []; }
      else if (key === 'rating_min') { state.applied.rating_min = '0'; state.draft.rating_min = '0'; }
      else if (key === 'updates_per_week_min') { state.applied.updates_per_week_min = ''; state.draft.updates_per_week_min = ''; }
      else if (key === 'genre_match_mode') { state.applied.genre_match_mode = 'any'; state.draft.genre_match_mode = 'any'; }
      else if (key === 'tag_match_mode') { state.applied.tag_match_mode = 'any'; state.draft.tag_match_mode = 'any'; }
      else if (key === 'search') { state.searchQuery = ''; if (els.keyword) els.keyword.value = ''; }
      else if (key.indexOf('exclude_') === 0) { drop(state.applied, key); drop(state.draft, key); }
      else { drop(state.applied, key); drop(state.draft, key); }
      syncControls();
      updatePreviews();
      renderAppliedChips();
      state.page = 1;
      fetchStories();
    }

    function applyDraftToResults() {
      state.applied = clone(state.draft);
      state.page = 1;
      renderAppliedChips();
      fetchStories();
    }

    function parseEditableValue(text, type) {
      var raw = String(text || '').trim().toLowerCase();
      if (!raw || raw === 'any') return '';
      raw = raw.replace(/\+/g, '').replace(/[^0-9.]/g, '');
      var n = parseFloat(raw);
      if (isNaN(n)) return '';
      if (type === 'rating') return String(Math.max(0, Math.min(5, n)).toFixed(1));
      if (type === 'updates') return String(Math.max(0, n));
      return '';
    }

    document.addEventListener('click', function (e) {
      if (!isExploreEventTarget(e.target)) return;
      var chipBtn = e.target.closest('.hw-explore-chip-remove');
      if (chipBtn) {
        var chip = chipBtn.closest('[data-hw-chip-key]');
        if (chip) removeAppliedChip(chip.getAttribute('data-hw-chip-key') || '', chip.getAttribute('data-hw-chip-slug') || '');
        return;
      }
      if (e.target.closest('[data-hw-search-stories]')) { applyDraftToResults(); setFiltersOpen(false); return; }
      if (e.target.closest('[data-hw-run-search]')) { runKeywordSearch(); return; }
      if (e.target.closest('[data-hw-open-filters]') || e.target.closest('[data-hw-edit-filters]')) {
        setFiltersOpen(!root.classList.contains('is-filters-open'));
        return;
      }
      if (e.target.closest('[data-hw-close-filters]') || e.target.closest('[data-hw-filters-backdrop]')) {
        setFiltersOpen(false);
        return;
      }
      var dirBtn = e.target.closest('[data-hw-sort-dir-btn]');
      if (dirBtn) {
        applySortDir(dirBtn.getAttribute('data-hw-sort-dir-btn') || '');
        return;
      }
      var laneBtn = e.target.closest('[data-hw-rank-lane]');
      if (laneBtn) {
        applyLane(laneBtn.getAttribute('data-hw-rank-lane') || '');
        return;
      }
      if (e.target.closest('[data-hw-clear-all]')) {
        state.draft = defaultFilters();
        state.applied = defaultFilters();
        state.searchQuery = '';
        if (els.keyword) els.keyword.value = '';
        state.page = 1;
        syncControls();
        updatePreviews();
        renderAppliedChips();
        fetchStories();
        return;
      }
      var pageBtn = e.target.closest('[data-hw-page]');
      if (pageBtn && els.pagination && els.pagination.contains(pageBtn) && !pageBtn.disabled) {
        var rawP = pageBtn.getAttribute('data-hw-page') || '';
        if (rawP === 'prev') state.page = Math.max(1, state.page - 1);
        else if (rawP === 'next') state.page = Math.min(state.totalPages, state.page + 1);
        else {
          var np = parseInt(rawP, 10);
          if (!isNaN(np)) state.page = np;
        }
        fetchStories();
        return;
      }
      if (e.target.closest('[data-hw-open-tags]') && els.tagsModal) { setTagsModalOpen(true); return; }
      if (e.target.closest('[data-hw-close-tags]') && els.tagsModal) { setTagsModalOpen(false); return; }
      if (e.target.closest('[data-hw-apply-tags]') && els.tagsModal) { setTagsModalOpen(false); updatePreviews(); return; }
      var tagMatchBtn = e.target.closest('[data-hw-tag-match]');
      if (tagMatchBtn) {
        state.draft.tag_match_mode = (tagMatchBtn.getAttribute('data-hw-tag-match') || 'any') === 'all' ? 'all' : 'any';
        syncControls();
        updatePreviews();
        return;
      }
      if (e.target.closest('[data-hw-clear-tags]')) {
        ['trope', 'setting', 'protagonist', 'theme', 'tone', 'narrative_style', 'content_flag', 'mechanic'].forEach(function (k) { state.draft[k] = []; state.draft['exclude_' + k] = []; });
        state.draft.tag_match_mode = 'any';
        syncControls(); updatePreviews(); return;
      }
      if (e.target.closest('[data-hw-open-genres]') && els.genresModal) { setGenresModalOpen(true); return; }
      if (e.target.closest('[data-hw-close-genres]') && els.genresModal) { setGenresModalOpen(false); return; }
      if (e.target.closest('[data-hw-apply-genres]') && els.genresModal) { setGenresModalOpen(false); updatePreviews(); return; }
      var genreMatchBtn = e.target.closest('[data-hw-genre-match]');
      if (genreMatchBtn) {
        state.draft.genre_match_mode = (genreMatchBtn.getAttribute('data-hw-genre-match') || 'any') === 'all' ? 'all' : 'any';
        syncControls();
        updatePreviews();
        return;
      }
      if (e.target.closest('[data-hw-clear-genres]')) { state.draft.genre = []; state.draft.exclude_genre = []; state.draft.genre_match_mode = 'any'; syncControls(); updatePreviews(); return; }

      var tri = e.target.closest('[data-hw-tri-key]');
      if (tri) {
        var tk = tri.getAttribute('data-hw-tri-key') || '';
        var tv = tri.getAttribute('data-hw-tri-value') || '';
        if (tk && tv) {
          var inc = state.draft[tk] || [];
          var excKey = 'exclude_' + tk;
          var exc = state.draft[excKey] || [];
          var iInc = inc.indexOf(tv);
          var iExc = exc.indexOf(tv);
          if (iInc >= 0) {
            inc.splice(iInc, 1);
            if (iExc < 0) exc.push(tv);
          } else if (iExc >= 0) {
            exc.splice(iExc, 1);
          } else {
            inc.push(tv);
          }
          state.draft[tk] = inc;
          state.draft[excKey] = exc;
          syncControls();
          updatePreviews();
        }
        return;
      }

      var statusBtn = e.target.closest('[data-hw-status-pill]');
      if (statusBtn) {
        var s = statusBtn.getAttribute('data-hw-status-pill') || '';
        var arr = state.draft.status;
        var i = arr.indexOf(s);
        if (i >= 0) arr.splice(i, 1); else arr.push(s);
        syncControls();
        updatePreviews();
        return;
      }

      var typeBtn = e.target.closest('[data-hw-type-pill]');
      if (typeBtn) {
        var slug = typeBtn.getAttribute('data-hw-type-pill') || '';
        var arr2 = state.draft.story_category;
        var has = arr2.indexOf(slug) >= 0;
        if (has) state.draft.story_category = arr2.filter(function (x) { return x !== slug; });
        else {
          var other = slug === 'original' ? 'fanfiction' : 'original';
          state.draft.story_category = arr2.filter(function (x) { return x !== other; }).concat([slug]);
        }
        syncControls();
        updatePreviews();
        return;
      }
      if (e.target.closest('[data-hw-short-pill]')) {
        state.draft.short_story = !state.draft.short_story;
        syncControls();
        updatePreviews();
        return;
      }

      var lenBtn = e.target.closest('[data-hw-length]');
      if (lenBtn) {
        var lv = lenBtn.getAttribute('data-hw-length') || '';
        var la = state.draft.length_presets;
        if (lv === '') {
          state.draft.length_presets = [];
        } else {
          var li = la.indexOf(lv);
          if (li >= 0) la.splice(li, 1);
          else state.draft.length_presets = la.filter(function (x) { return x !== ''; }).concat([lv]);
        }
        syncControls();
        updatePreviews();
        return;
      }

      var jump = e.target.closest('[data-hw-tags-jump]');
      if (jump) {
        var tagsRoot = els.tagsModal || root;
        tagsRoot.querySelectorAll('[data-hw-tags-jump]').forEach(function (b) { b.classList.remove('is-active'); });
        jump.classList.add('is-active');
        var k = jump.getAttribute('data-hw-tags-jump');
        tagsRoot.querySelectorAll('[data-hw-tags-section]').forEach(function (sec) {
          if (!k || k === 'all') sec.hidden = false;
          else sec.hidden = (sec.getAttribute('data-hw-tags-section') !== k);
        });
      }
    });

    root.addEventListener('change', function (e) {
      var t = e.target;
      if (t.matches('[data-hw-sort]')) {
        applyCatalogSort(t.value || '');
        return;
      }
      if (t.matches('[data-hw-per-page]')) {
        state.perPage = normalizePerPage(t.value);
        if (els.perPage) els.perPage.value = String(state.perPage);
        state.page = 1;
        fetchStories();
        return;
      }
      if (t.matches('input[data-hw-check]')) return;
    });

    document.addEventListener('input', function (e) {
      if (!isExploreEventTarget(e.target)) return;
      var t = e.target;
      if (t.matches('[data-hw-rating-slider]')) {
        state.draft.rating_min = String(Math.max(0, Math.min(5, toNum(t.value, 0))).toFixed(1));
        syncControls();
        return;
      }
      if (t.matches('[data-hw-updates-slider]')) {
        var v = parseInt(t.value, 10);
        state.draft.updates_per_week_min = (v > 0 ? String(v) : '');
        syncControls();
        return;
      }
      if (t.matches('[data-hw-tags-search]')) {
        var q = String(t.value || '').trim().toLowerCase();
        (els.tagsModal || root).querySelectorAll('.hw-explore-tag-card').forEach(function (card) {
          card.style.display = card.textContent.toLowerCase().indexOf(q) >= 0 ? '' : 'none';
        });
        return;
      }
      if (t.matches('[data-hw-genres-search]')) {
        var qg = String(t.value || '').trim().toLowerCase();
        (els.genresModal || root).querySelectorAll('.hw-explore-tag-card').forEach(function (card) {
          card.style.display = card.textContent.toLowerCase().indexOf(qg) >= 0 ? '' : 'none';
        });
        return;
      }
      if (t.matches('[data-hw-rating-edit], [data-hw-updates-edit]')) {
        var clean = String(t.textContent || '').replace(/[^0-9.+]/g, '');
        if (clean !== t.textContent) t.textContent = clean;
        if (t.matches('[data-hw-rating-edit]')) {
          var rv = parseEditableValue(clean, 'rating');
          if (rv !== '') {
            state.draft.rating_min = rv;
            if (els.ratingSlider) {
              var rNum = Math.max(0, Math.min(5, toNum(rv, 0)));
              els.ratingSlider.value = String(rNum);
              setSliderFill(els.ratingSlider, 0, 5, rNum);
            }
          }
        } else {
          var uv = parseEditableValue(clean, 'updates');
          if (uv !== '') {
            state.draft.updates_per_week_min = uv;
            if (els.updatesSlider) {
              var uNum = Math.max(0, Math.min(14, parseInt(uv, 10) || 0));
              els.updatesSlider.value = String(uNum);
              setSliderFill(els.updatesSlider, 0, 14, uNum);
            }
          }
        }
      }
    });

    root.addEventListener('focusin', function (e) {
      var t = e.target;
      if (!t.matches('[data-hw-rating-edit], [data-hw-updates-edit]')) return;
      var raw = String(t.textContent || '').trim().toLowerCase();
      if (raw === 'any') t.textContent = '';
    });

    root.addEventListener('focusout', function (e) {
      var t = e.target;
      if (t.matches('[data-hw-rating-edit]')) {
        state.draft.rating_min = parseEditableValue(t.textContent, 'rating') || '0';
        syncControls();
      }
      if (t.matches('[data-hw-updates-edit]')) {
        state.draft.updates_per_week_min = parseEditableValue(t.textContent, 'updates');
        syncControls();
      }
    });

    root.addEventListener('keydown', function (e) {
      if ((e.target.matches('[data-hw-rating-edit]') || e.target.matches('[data-hw-updates-edit]')) && e.key === 'Enter') {
        e.preventDefault();
        e.target.blur();
      }
    });

    root.querySelectorAll('[data-hw-view]').forEach(function (btn) {
      var mode = btn.getAttribute('data-hw-view') || 'grid';
      if (mode === 'list') {
        btn.disabled = true;
        btn.title = 'List view temporarily disabled';
        btn.classList.add('is-disabled');
        return;
      }
      btn.addEventListener('click', function () {
        root.querySelectorAll('[data-hw-view]').forEach(function (b) { b.classList.remove('is-active'); });
        btn.classList.add('is-active');
        state.view = 'grid';
        els.results.classList.remove('hw-explore-results--list');
      });
    });

    root.querySelectorAll('.hw-explore-filter-block').forEach(function (block) {
      var title = block.querySelector('h3');
      if (!title) return;
      var toggle = document.createElement('button');
      toggle.type = 'button';
      toggle.className = 'hw-explore-section-toggle';
      toggle.setAttribute('aria-expanded', 'true');
      toggle.innerHTML = '<svg class="hw-explore-section-toggle__icon" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>';
      title.appendChild(toggle);
      toggle.addEventListener('click', function (ev) {
        ev.preventDefault();
        ev.stopPropagation();
        block.classList.toggle('is-collapsed');
        var isCollapsed = block.classList.contains('is-collapsed');
        toggle.setAttribute('aria-expanded', isCollapsed ? 'false' : 'true');
      });
    });

    root.querySelectorAll('[data-hw-reset]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        state.draft = defaultFilters();
        state.applied = defaultFilters();
        state.searchQuery = '';
        if (els.keyword) els.keyword.value = '';
        state.page = 1;
        syncControls();
        updatePreviews();
        renderAppliedChips();
        setFiltersOpen(false);
        fetchStories();
      });
    });

    var advToggle = root.querySelector('[data-hw-toggle-advanced]');
    var advPanel = root.querySelector('[data-hw-advanced-filters]');
    if (advToggle && advPanel) {
      advToggle.addEventListener('click', function () {
        var open = advPanel.hidden;
        advPanel.hidden = !open;
        advToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        advToggle.textContent = open ? 'Hide advanced filters' : 'Show advanced filters';
      });
    }

    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape') return;
      if (els.tagsModal && !els.tagsModal.hidden) {
        setTagsModalOpen(false);
        return;
      }
      if (els.genresModal && !els.genresModal.hidden) {
        setGenresModalOpen(false);
        return;
      }
      if (els.filtersModal && !els.filtersModal.hidden) {
        setFiltersOpen(false);
      }
    });

    syncRankLanes();
    updateFilterCountBadge();

    var keywordTimer = null;
    function applyKeywordSearch() {
      if (!els.keyword) return;
      state.searchQuery = String(els.keyword.value || '').trim();
      state.page = 1;
      renderAppliedChips();
      fetchStories();
    }
    if (els.keyword) {
      els.keyword.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
          e.preventDefault();
          applyKeywordSearch();
        }
      });
      els.keyword.addEventListener('input', function () {
        if (!polishEnabled) return;
        clearTimeout(keywordTimer);
        keywordTimer = setTimeout(applyKeywordSearch, 420);
      });
    }

    if (els.perPage) els.perPage.value = String(state.perPage);

    renderFilterSkeletons();
    fetch(filtersUrl, restFetchOptions())
      .then(parseJson)
      .then(function (res) {
        if (!res.ok) throw new Error('filters');
        initFilters(res.data || {});
        renderAppliedChips();
        fetchStories();
      })
      .catch(function () {
        initFilters({});
        renderAppliedChips();
        fetchStories();
      });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bootExplore);
  else bootExplore();
})();
