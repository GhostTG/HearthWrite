(function () {
  'use strict';
  var root = document.querySelector('[data-hw-communities-explore]');
  if (!root) return;

  var cfg = window.hwCommunitiesExplore || {};
  var seo = cfg.seo || {};
  var search = root.querySelector('[data-hw-cex-search]');
  var grid = root.querySelector('[data-hw-cex-grid]');
  var result = root.querySelector('[data-hw-cex-result]');
  var empty = root.querySelector('[data-hw-cex-empty]');
  var sort = root.querySelector('[data-hw-cex-sort]');
  var filters = root.querySelectorAll('[data-hw-cex-genre]');
  var activeGenre = '';

  function cards() {
    return Array.prototype.slice.call(root.querySelectorAll('[data-hw-cex-card]'));
  }

  function seoFullTitle(part) {
    part = String(part || '').trim();
    var site = String(seo.siteName || '').trim();
    var sep = String(seo.sep || '-').trim() || '-';
    if (!part) return site;
    if (!site) return part;
    return part + ' ' + sep + ' ' + site;
  }

  function genreLabel(slug) {
    if (!slug) return '';
    var btn = root.querySelector('[data-hw-cex-genre="' + slug + '"]');
    if (btn) {
      var t = (btn.textContent || '').replace(/\s+/g, ' ').trim();
      if (t) return t;
    }
    return slug.replace(/-/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); });
  }

  function setDocumentTitleForGenre(genre) {
    var hub = String(seo.hubTitle || 'Communities');
    if (!genre) {
      document.title = seoFullTitle(hub);
      return;
    }
    var name = genreLabel(genre);
    var tpl = String(seo.genreTitle || '%s Communities');
    var part = tpl.indexOf('%s') >= 0 ? tpl.replace('%s', name) : (name + ' Communities');
    document.title = seoFullTitle(part);
  }

  function setGenre(genre) {
    activeGenre = genre || '';
    Array.prototype.forEach.call(filters, function (el) {
      var on = (el.getAttribute('data-hw-cex-genre') || '') === activeGenre;
      el.classList.toggle('is-active', on);
      el.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    apply();
    try {
      var url = new URL(window.location.href);
      if (activeGenre) url.searchParams.set('hw_genre', activeGenre);
      else url.searchParams.delete('hw_genre');
      window.history.replaceState({}, '', url.toString());
    } catch (e) {}
    setDocumentTitleForGenre(activeGenre);
  }

  function apply() {
    var q = search && search.value ? String(search.value).toLowerCase().trim() : '';
    var list = cards();
    var visible = 0;

    list.forEach(function (card) {
      var genres = String(card.getAttribute('data-genres') || '')
        .toLowerCase()
        .split(/\s+/)
        .filter(Boolean);
      var hay = String(card.getAttribute('data-search') || card.getAttribute('data-name') || '');
      var genreOk = !activeGenre || genres.indexOf(activeGenre) !== -1;
      var searchOk = !q || hay.indexOf(q) !== -1;
      var show = genreOk && searchOk;
      card.hidden = !show;
      if (show) visible++;
    });

    if (sort && sort.value === 'name') {
      list.sort(function (a, b) {
        return String(a.getAttribute('data-name') || '').localeCompare(String(b.getAttribute('data-name') || ''));
      });
    } else {
      list.sort(function (a, b) {
        var ta = parseInt(a.getAttribute('data-activity') || '0', 10) || 0;
        var tb = parseInt(b.getAttribute('data-activity') || '0', 10) || 0;
        if (tb !== ta) return tb - ta;
        var ca = parseInt(a.getAttribute('data-topics') || '0', 10) || 0;
        var cb = parseInt(b.getAttribute('data-topics') || '0', 10) || 0;
        return cb - ca;
      });
    }
    if (grid) {
      list.forEach(function (card) {
        grid.appendChild(card);
      });
    }

    if (result) {
      result.textContent =
        visible === 1 ? '1 room lit' : String(visible) + ' rooms lit';
    }
    if (empty) empty.hidden = visible > 0;

    var allCount = root.querySelector('[data-hw-cex-count-all]');
    if (allCount) {
      allCount.textContent = String(cards().length);
    }
  }

  function openCard(card) {
    var href = card && card.getAttribute('data-href');
    if (href) window.location.href = href;
  }

  root.addEventListener('click', function (e) {
    var joinBtn = e.target.closest('[data-hw-cex-join]');
    if (joinBtn && root.contains(joinBtn)) {
      e.preventDefault();
      e.stopPropagation();
      toggleJoin(joinBtn);
      return;
    }
    var storyLink = e.target.closest('.hw-cex__card-link, .hw-cex__card-cta, .hw-cex__door-cta');
    if (storyLink) {
      e.stopPropagation();
      return;
    }
    var card = e.target.closest('[data-hw-cex-card]');
    if (card && root.contains(card)) {
      openCard(card);
    }
  });

  root.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' && e.key !== ' ') return;
    var card = e.target.closest('[data-hw-cex-card]');
    if (!card || e.target.closest('[data-hw-cex-join], .hw-cex__card-link, .hw-cex__card-cta, .hw-cex__door-cta, a, button')) return;
    e.preventDefault();
    openCard(card);
  });

  function formatMembers(n) {
    n = parseInt(n, 10) || 0;
    return n === 1 ? '1 member' : String(n) + ' members';
  }

  function toggleJoin(btn) {
    if (btn.getAttribute('data-busy') === '1') return;
    var joined = btn.getAttribute('data-joined') === '1';
    var fd = new FormData();
    fd.append('action', 'hw_community_join');
    fd.append('nonce', cfg.nonce || '');
    fd.append('scope_type', btn.getAttribute('data-scope-type') || '');
    fd.append('scope_id', btn.getAttribute('data-scope-id') || '');
    if (joined) fd.append('leave', '1');

    btn.setAttribute('data-busy', '1');
    fetch(cfg.ajaxUrl || '/wp-admin/admin-ajax.php', {
      method: 'POST',
      credentials: 'same-origin',
      body: fd
    })
      .then(function (r) {
        return r.json();
      })
      .then(function (json) {
        btn.removeAttribute('data-busy');
        if (!json || !json.success) {
          if (json && json.data && json.data.login && cfg.loginUrl) {
            window.location.href = cfg.loginUrl;
          }
          return;
        }
        var nowJoined = !!(json.data && json.data.joined);
        btn.setAttribute('data-joined', nowJoined ? '1' : '0');
        btn.setAttribute('aria-pressed', nowJoined ? 'true' : 'false');
        btn.classList.toggle('is-joined', nowJoined);
        var i18n = cfg.i18n || {};
        btn.textContent = nowJoined ? i18n.joined || 'Joined' : i18n.join || 'Enter room';
        var card = btn.closest('[data-hw-cex-card]');
        var mem = card && card.querySelector('[data-hw-cex-members]');
        if (mem && json.data && typeof json.data.members !== 'undefined') {
          mem.textContent = formatMembers(json.data.members);
        }
      })
      .catch(function () {
        btn.removeAttribute('data-busy');
      });
  }

  Array.prototype.forEach.call(filters, function (btn) {
    btn.addEventListener('click', function () {
      setGenre(btn.getAttribute('data-hw-cex-genre') || '');
    });
  });

  if (search) {
    search.addEventListener('input', apply);
  }
  if (sort) {
    sort.addEventListener('change', apply);
  }

  var seed = root.querySelector('.hw-cex__filter.is-active');
  if (seed) {
    activeGenre = seed.getAttribute('data-hw-cex-genre') || '';
  }
  apply();
  setDocumentTitleForGenre(activeGenre);
})();
