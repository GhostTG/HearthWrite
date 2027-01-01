/**
 * HearthWrite Guidebook — REST full-text search with <mark> snippets,
 * async zero-hit miss logging, audience filter pills, helpfulness footer,
 * TOC scrollspy, and global slide-over contextual Help Drawer.
 */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState !== 'loading') {
      fn();
    } else {
      document.addEventListener('DOMContentLoaded', fn);
    }
  }

  function normalize(value) {
    return String(value || '')
      .toLowerCase()
      .replace(/\s+/g, ' ')
      .trim();
  }

  function cfg() {
    return window.hwGuidebook || {};
  }

  function restBase() {
    return String(cfg().restBase || '/wp-json/hw/v1/guidebook').replace(/\/+$/, '');
  }

  function i18n(key, fallback) {
    var dict = cfg().i18n || {};
    return dict[key] || fallback;
  }

  function formatSummary(count, query) {
    if (count === 1) {
      return i18n('summaryOne', '1 guide for “%s”').replace('%s', query);
    }
    return i18n('summaryMany', '%d guides for “%s”')
      .replace('%d', String(count))
      .replace('%s', query);
  }

  function audienceMatches(itemAudience, filterAudience) {
    var filter = normalize(filterAudience);
    if (!filter || filter === 'everyone' || filter === 'all') {
      return true;
    }
    var aud = normalize(itemAudience) || 'everyone';
    if (filter === 'reader') {
      return aud === 'reader' || aud === 'everyone' || aud === 'community';
    }
    if (filter === 'author') {
      return aud === 'author';
    }
    return aud === filter;
  }

  function syncUrl(homeUrl, query, audience) {
    if (!window.history || !window.history.replaceState) {
      return;
    }
    try {
      var url = new URL(homeUrl || window.location.href, window.location.origin);
      if (query) {
        url.searchParams.set('hw_gb_q', query);
      } else {
        url.searchParams.delete('hw_gb_q');
      }
      if (audience && audience !== 'everyone') {
        url.searchParams.set('hw_gb_aud', audience);
      } else {
        url.searchParams.delete('hw_gb_aud');
      }
      var next = url.pathname + url.search + url.hash;
      var cur = window.location.pathname + window.location.search + window.location.hash;
      if (next !== cur) {
        window.history.replaceState({ hwGbQ: query || '', hwGbAud: audience || 'everyone' }, '', next);
      }
    } catch (e) {
      /* ignore */
    }
  }

  var loggedMisses = {};
  var missTimer = null;

  function scheduleZeroHitLog(query, audience) {
    var norm = normalize(query);
    if (norm.length < 2) {
      return;
    }
    var key = norm + '|' + normalize(audience);
    if (loggedMisses[key]) {
      return;
    }
    window.clearTimeout(missTimer);
    missTimer = window.setTimeout(function () {
      if (loggedMisses[key]) {
        return;
      }
      loggedMisses[key] = true;
      fetch(restBase() + '/search-log', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          query: String(query || '').trim().slice(0, 120),
          result_count: 0,
          audience: normalize(audience) || '',
        }),
      }).catch(function () {
        /* non-blocking telemetry */
      });
    }, 900);
  }

  function bindCatalogAndSearch(root) {
    var form = root.querySelector('[data-hw-gb-search]');
    var input = root.querySelector('[data-hw-gb-q]') || root.querySelector('#hw-gb-q');
    var catalog = root.querySelector('[data-hw-gb-catalog]');
    if (!form || !input || !catalog) {
      return;
    }

    var ssr = root.querySelector('[data-hw-gb-ssr]');
    var liveBox = root.querySelector('[data-hw-gb-live-results]');
    var summary = root.querySelector('[data-hw-gb-summary]');
    var empty = root.querySelector('[data-hw-gb-empty]');
    var audPills = Array.prototype.slice.call(root.querySelectorAll('[data-hw-gb-aud-pill]'));
    var homeUrl = root.getAttribute('data-hw-gb-home') || cfg().homeUrl || form.getAttribute('action') || '';
    var folios = Array.prototype.slice.call(catalog.querySelectorAll('.hw-gb-folio[data-search]'));
    var activeAudience = normalize(root.getAttribute('data-hw-gb-audience') || 'everyone') || 'everyone';
    var searchTimer = null;
    var urlTimer = null;
    var searchCtrl = null;
    var liveReady = false;

    function setLiveMode(on) {
      if (on && !liveReady) {
        if (ssr) {
          ssr.hidden = true;
        }
        root.classList.add('hw-gb--live-search');
        liveReady = true;
      }
    }

    function applyAudienceToCatalog() {
      var totalShown = 0;
      folios.forEach(function (folio) {
        var shown = 0;
        Array.prototype.forEach.call(folio.querySelectorAll('[data-hw-gb-item]'), function (item) {
          var itemAud = item.getAttribute('data-audience') || 'everyone';
          var match = audienceMatches(itemAud, activeAudience);
          item.hidden = !match;
          if (match) {
            shown += 1;
          }
        });
        folio.hidden = shown === 0;
        var countEl = folio.querySelector('.hw-gb-count');
        if (countEl) {
          countEl.textContent = String(shown);
        }
        totalShown += shown;
      });
      if (empty) {
        empty.hidden = totalShown > 0;
      }
    }

    function renderLiveHits(items, query) {
      if (!liveBox) {
        return;
      }
      liveBox.innerHTML = '';
      if (!items.length) {
        liveBox.hidden = true;
        if (summary) {
          summary.hidden = false;
          summary.textContent = formatSummary(0, query);
        }
        if (empty) {
          empty.hidden = false;
          empty.textContent = i18n(
            'empty',
            'No guides match. Try a section name like “Ledger”, or terms like “momentum”, “fan score”, or “confidence”.'
          );
        }
        scheduleZeroHitLog(query, activeAudience);
        return;
      }

      if (empty) {
        empty.hidden = true;
      }
      if (summary) {
        summary.hidden = false;
        summary.textContent = formatSummary(items.length, query);
      }

      var grid = document.createElement('div');
      grid.className = 'hw-gb-hit-grid';

      items.forEach(function (item) {
        var card = document.createElement('article');
        card.className = 'hw-gb-hit md-slab';

        var link = document.createElement('a');
        link.className = 'hw-gb-hit__link';
        link.href = item.url || '#';

        var meta = document.createElement('div');
        meta.className = 'hw-gb-hit__meta';
        if (item.section_title) {
          var sec = document.createElement('span');
          sec.className = 'hw-gb-hit__section';
          sec.textContent = item.section_title;
          meta.appendChild(sec);
        }
        if (item.audience_label) {
          var aud = document.createElement('span');
          aud.className = 'hw-gb-hit__aud';
          aud.textContent = item.audience_label;
          meta.appendChild(aud);
        }
        link.appendChild(meta);

        var title = document.createElement('h3');
        title.className = 'hw-gb-hit__title';
        if (item.title_html) {
          title.innerHTML = item.title_html;
        } else {
          title.textContent = item.title || '';
        }
        link.appendChild(title);

        if (item.snippet_html) {
          var snippet = document.createElement('p');
          snippet.className = 'hw-gb-hit__snippet';
          snippet.innerHTML = item.snippet_html;
          link.appendChild(snippet);
        }

        if (Array.isArray(item.tags) && item.tags.length) {
          var tagRow = document.createElement('div');
          tagRow.className = 'hw-gb-hit__tags';
          item.tags.slice(0, 4).forEach(function (tagName) {
            var span = document.createElement('span');
            span.className = 'hw-gb-tag-chip';
            span.textContent = '#' + String(tagName);
            tagRow.appendChild(span);
          });
          link.appendChild(tagRow);
        }

        card.appendChild(link);
        grid.appendChild(card);
      });

      liveBox.appendChild(grid);
      liveBox.hidden = false;
    }

    function runRestSearch(rawQuery, syncNow) {
      var trimmed = String(rawQuery || '').trim();
      var needle = normalize(trimmed);
      setLiveMode(true);

      if (!needle) {
        if (searchCtrl && typeof searchCtrl.abort === 'function') {
          searchCtrl.abort();
        }
        window.clearTimeout(missTimer);
        if (liveBox) {
          liveBox.hidden = true;
          liveBox.innerHTML = '';
        }
        if (summary) {
          summary.hidden = true;
          summary.textContent = '';
        }
        catalog.hidden = false;
        root.classList.remove('is-filtering');
        applyAudienceToCatalog();
        syncUrl(homeUrl, '', activeAudience);
        return;
      }

      catalog.hidden = true;
      root.classList.add('is-filtering');
      if (summary) {
        summary.hidden = false;
        summary.textContent = i18n('searching', 'Searching the Guidebook…');
      }

      if (searchCtrl && typeof searchCtrl.abort === 'function') {
        searchCtrl.abort();
      }
      searchCtrl = typeof AbortController !== 'undefined' ? new AbortController() : null;

      var url = new URL(restBase() + '/search', window.location.origin);
      url.searchParams.set('q', trimmed);
      if (activeAudience && activeAudience !== 'everyone') {
        url.searchParams.set('audience', activeAudience);
      }
      url.searchParams.set('limit', '40');

      fetch(url.toString(), {
        credentials: 'same-origin',
        signal: searchCtrl ? searchCtrl.signal : undefined,
      })
        .then(function (r) {
          return r.json();
        })
        .then(function (data) {
          if (normalize(input.value) !== needle) {
            return;
          }
          var items = data && Array.isArray(data.items) ? data.items : [];
          renderLiveHits(items, trimmed);
        })
        .catch(function (err) {
          if (err && err.name === 'AbortError') {
            return;
          }
          // Fallback to client catalog filter if REST is unreachable.
          catalog.hidden = false;
          if (liveBox) liveBox.hidden = true;
          var total = 0;
          folios.forEach(function (folio) {
            var secHay = folio.getAttribute('data-search') || '';
            var sectionHit = secHay.indexOf(needle) !== -1;
            var shown = 0;
            Array.prototype.forEach.call(folio.querySelectorAll('[data-hw-gb-item]'), function (item) {
              var audOk = audienceMatches(item.getAttribute('data-audience') || 'everyone', activeAudience);
              var hay = item.getAttribute('data-search') || '';
              var hit = audOk && (sectionHit || hay.indexOf(needle) !== -1);
              item.hidden = !hit;
              if (hit) shown += 1;
            });
            folio.hidden = shown === 0;
            var countEl = folio.querySelector('.hw-gb-count');
            if (countEl) countEl.textContent = String(shown);
            total += shown;
          });
          if (summary) {
            summary.hidden = false;
            summary.textContent = formatSummary(total, trimmed);
          }
          if (empty) empty.hidden = total > 0;
        });

      if (syncNow) {
        syncUrl(homeUrl, trimmed, activeAudience);
      } else {
        window.clearTimeout(urlTimer);
        urlTimer = window.setTimeout(function () {
          syncUrl(homeUrl, trimmed, activeAudience);
        }, 280);
      }
    }

    // Preserve SSR full-text search results on initial ?hw_gb_q= loads!
    // Never wipe [data-hw-gb-ssr] before the user interacts.
    var initialQ = normalize(input.value || '');
    if (ssr && initialQ) {
      var ssrCount = parseInt(ssr.getAttribute('data-hw-gb-ssr-count') || '-1', 10);
      if (ssrCount === 0) {
        scheduleZeroHitLog(input.value, activeAudience);
      }
    } else if (!initialQ) {
      applyAudienceToCatalog();
    }

    input.addEventListener('input', function () {
      window.clearTimeout(searchTimer);
      var q = input.value || '';
      if (!normalize(q)) {
        runRestSearch('', true);
        return;
      }
      searchTimer = window.setTimeout(function () {
        runRestSearch(q, false);
      }, 220);
    });

    input.addEventListener('search', function () {
      window.clearTimeout(searchTimer);
      runRestSearch(input.value || '', true);
    });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      window.clearTimeout(searchTimer);
      runRestSearch(input.value || '', true);
    });

    audPills.forEach(function (pill) {
      pill.addEventListener('click', function () {
        var nextAud = normalize(pill.getAttribute('data-hw-gb-aud-pill') || 'everyone') || 'everyone';
        if (nextAud === activeAudience) {
          return;
        }
        activeAudience = nextAud;
        root.setAttribute('data-hw-gb-audience', activeAudience);
        audPills.forEach(function (p) {
          var on = normalize(p.getAttribute('data-hw-gb-aud-pill') || '') === activeAudience;
          p.classList.toggle('is-active', on);
          p.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        if (normalize(input.value || '')) {
          runRestSearch(input.value || '', true);
        } else {
          setLiveMode(true);
          if (liveBox) liveBox.hidden = true;
          catalog.hidden = false;
          applyAudienceToCatalog();
          syncUrl(homeUrl, '', activeAudience);
        }
      });
    });
  }

  function bindHelpfulFooter(root) {
    var box = root.querySelector('[data-hw-gb-helpful]');
    if (!box) {
      return;
    }
    var postId = parseInt(box.getAttribute('data-post-id') || '0', 10);
    if (!postId) {
      return;
    }
    var btns = Array.prototype.slice.call(box.querySelectorAll('[data-hw-gb-helpful-vote]'));
    var statusEl = box.querySelector('[data-hw-gb-helpful-status]');
    var followup = box.querySelector('[data-hw-gb-helpful-followup]');
    var storageKey = 'hw:gb:helpful:' + String(postId);

    function paintChoice(vote) {
      btns.forEach(function (b) {
        var on = b.getAttribute('data-hw-gb-helpful-vote') === vote;
        b.classList.toggle('is-active', on);
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
      if (statusEl) {
        statusEl.hidden = false;
        statusEl.textContent = i18n('helpfulThanks', 'Thanks for the feedback!');
      }
      if (followup) {
        followup.hidden = vote !== 'no';
      }
    }

    try {
      var prev = window.sessionStorage.getItem(storageKey);
      if (prev === 'yes' || prev === 'no') {
        paintChoice(prev);
      }
    } catch (e) {
      /* ignore */
    }

    btns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var vote = btn.getAttribute('data-hw-gb-helpful-vote');
        if (vote !== 'yes' && vote !== 'no') {
          return;
        }
        btns.forEach(function (b) {
          b.disabled = true;
        });
        var helpfulHeaders = { 'Content-Type': 'application/json' };
        if (cfg.restNonce) {
          helpfulHeaders['X-WP-Nonce'] = cfg.restNonce;
        }
        fetch(restBase() + '/helpful', {
          method: 'POST',
          credentials: 'same-origin',
          headers: helpfulHeaders,
          body: JSON.stringify({ post_id: postId, helpful: vote }),
        })
          .then(function (r) {
            return r.json();
          })
          .then(function (data) {
            btns.forEach(function (b) {
              b.disabled = false;
            });
            if (data && data.ok) {
              var yesCount = box.querySelector('[data-hw-gb-helpful-count="yes"]');
              var noCount = box.querySelector('[data-hw-gb-helpful-count="no"]');
              if (yesCount && typeof data.helpful_yes === 'number') {
                yesCount.textContent = String(data.helpful_yes);
              }
              if (noCount && typeof data.helpful_no === 'number') {
                noCount.textContent = String(data.helpful_no);
              }
              try {
                window.sessionStorage.setItem(storageKey, vote);
              } catch (e) {
                /* ignore */
              }
              paintChoice(vote);
            } else if (statusEl) {
              statusEl.hidden = false;
              statusEl.textContent = i18n('helpfulError', 'Could not save your vote. Please try again.');
            }
          })
          .catch(function () {
            btns.forEach(function (b) {
              b.disabled = false;
            });
            if (statusEl) {
              statusEl.hidden = false;
              statusEl.textContent = i18n('helpfulError', 'Could not save your vote. Please try again.');
            }
          });
      });
    });
  }

  function bindToc(root) {
    var list = root.querySelector('[data-hw-gb-toc]');
    if (!list || !('IntersectionObserver' in window)) {
      return;
    }
    var links = Array.prototype.slice.call(list.querySelectorAll('a[href^="#"]'));
    var map = {};
    var heads = [];
    links.forEach(function (a) {
      var h = document.getElementById(decodeURIComponent(a.getAttribute('href').slice(1)));
      if (h) {
        map[h.id] = a;
        heads.push(h);
      }
    });
    function mark(id) {
      links.forEach(function (a) {
        var on = a === map[id];
        a.classList.toggle('is-active', on);
        if (on) {
          a.setAttribute('aria-current', 'location');
        } else {
          a.removeAttribute('aria-current');
        }
      });
    }
    var io = new IntersectionObserver(
      function (entries) {
        entries.forEach(function (en) {
          if (en.isIntersecting) {
            mark(en.target.id);
          }
        });
      },
      { rootMargin: '-96px 0px -65% 0px' }
    );
    heads.forEach(function (h) {
      io.observe(h);
    });
  }

  /* ============================================================
     GLOBAL SLIDE-OVER HELP DRAWER (contextual help & Almanac terms)
  ============================================================ */

  var drawerCache = {};
  var drawerEl = null;
  var drawerOpener = null;

  function ensureDrawer() {
    if (drawerEl) {
      return drawerEl;
    }
    drawerEl = document.createElement('div');
    drawerEl.className = 'hw-gb-drawer';
    drawerEl.hidden = true;
    drawerEl.setAttribute('aria-hidden', 'true');
    drawerEl.innerHTML =
      '<div class="hw-gb-drawer__backdrop" data-hw-gb-drawer-close tabindex="-1"></div>' +
      '<aside class="hw-gb-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="hw-gb-drawer-title">' +
      '  <header class="hw-gb-drawer__head">' +
      '    <div class="hw-gb-drawer__head-meta">' +
      '      <span class="hw-gb-drawer__eyebrow" data-hw-gb-drawer-eyebrow></span>' +
      '      <h2 id="hw-gb-drawer-title" class="hw-gb-drawer__title" data-hw-gb-drawer-title></h2>' +
      '    </div>' +
      '    <button type="button" class="hw-gb-drawer__close cbtn" data-hw-gb-drawer-close aria-label="' +
      String(i18n('drawerClose', 'Close help drawer')).replace(/"/g, '&quot;') +
      '">&times;</button>' +
      '  </header>' +
      '  <p class="hw-gb-drawer__subtitle" data-hw-gb-drawer-subtitle hidden></p>' +
      '  <div class="hw-gb-drawer__body prose" data-hw-gb-drawer-body></div>' +
      '  <footer class="hw-gb-drawer__foot">' +
      '    <a class="cbtn pri" data-hw-gb-drawer-full href="#" target="_self">' +
      String(i18n('drawerOpenFull', 'Open full guide')) +
      '</a>' +
      '    <button type="button" class="cbtn" data-hw-gb-drawer-close>' +
      String(i18n('drawerClose', 'Close')) +
      '</button>' +
      '  </footer>' +
      '</aside>';
    document.body.appendChild(drawerEl);

    drawerEl.addEventListener('click', function (e) {
      if (e.target.closest('[data-hw-gb-drawer-close]')) {
        e.preventDefault();
        closeDrawer();
      }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && drawerEl && !drawerEl.hidden) {
        closeDrawer();
      }
    });
    return drawerEl;
  }

  function closeDrawer() {
    if (!drawerEl || drawerEl.hidden) {
      return;
    }
    drawerEl.classList.remove('is-open');
    drawerEl.hidden = true;
    drawerEl.setAttribute('aria-hidden', 'true');
    document.documentElement.classList.remove('hw-gb-drawer-open');
    if (drawerOpener && typeof drawerOpener.focus === 'function') {
      drawerOpener.focus();
    }
    drawerOpener = null;
  }

  function paintDrawerArticle(data, fallbackUrl) {
    var d = ensureDrawer();
    var eyebrow = d.querySelector('[data-hw-gb-drawer-eyebrow]');
    var title = d.querySelector('[data-hw-gb-drawer-title]');
    var sub = d.querySelector('[data-hw-gb-drawer-subtitle]');
    var body = d.querySelector('[data-hw-gb-drawer-body]');
    var full = d.querySelector('[data-hw-gb-drawer-full]');

    var metaBits = [];
    if (data.section) metaBits.push(data.section);
    if (data.audience_label) metaBits.push(data.audience_label);
    if (eyebrow) eyebrow.textContent = metaBits.join(' · ') || i18n('drawerTitle', 'Guidebook help');
    if (title) title.textContent = data.title || i18n('drawerTitle', 'Guidebook help');
    if (sub) {
      sub.textContent = data.subtitle || '';
      sub.hidden = !data.subtitle;
    }
    if (body) body.innerHTML = data.body_html || '';
    if (full) {
      full.href = data.url || fallbackUrl || cfg().homeUrl || '/guidebook/';
      full.hidden = !full.href;
    }
  }

  function openHelpDrawer(slug, fallbackUrl, opener) {
    var cleanSlug = String(slug || '')
      .toLowerCase()
      .replace(/[^a-z0-9-]/g, '');
    if (!cleanSlug) {
      return;
    }
    drawerOpener = opener || null;
    var d = ensureDrawer();
    var title = d.querySelector('[data-hw-gb-drawer-title]');
    var eyebrow = d.querySelector('[data-hw-gb-drawer-eyebrow]');
    var sub = d.querySelector('[data-hw-gb-drawer-subtitle]');
    var body = d.querySelector('[data-hw-gb-drawer-body]');
    var full = d.querySelector('[data-hw-gb-drawer-full]');

    d.hidden = false;
    d.setAttribute('aria-hidden', 'false');
    document.documentElement.classList.add('hw-gb-drawer-open');
    requestAnimationFrame(function () {
      d.classList.add('is-open');
    });

    if (drawerCache[cleanSlug]) {
      paintDrawerArticle(drawerCache[cleanSlug], fallbackUrl);
      var closeBtnCached = d.querySelector('.hw-gb-drawer__close');
      if (closeBtnCached) closeBtnCached.focus();
      return;
    }

    if (eyebrow) eyebrow.textContent = i18n('drawerTitle', 'Guidebook help');
    if (title) title.textContent = (opener && opener.textContent ? opener.textContent.trim() : '') || i18n('drawerTitle', 'Guidebook help');
    if (sub) sub.hidden = true;
    if (body) body.innerHTML = '<p class="hw-gb-drawer__loading">' + i18n('drawerLoading', 'Loading guide…') + '</p>';
    if (full) full.href = fallbackUrl || cfg().homeUrl || '/guidebook/';

    var closeBtn = d.querySelector('.hw-gb-drawer__close');
    if (closeBtn) closeBtn.focus();

    fetch(restBase() + '/article/' + encodeURIComponent(cleanSlug), { credentials: 'same-origin' })
      .then(function (r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      })
      .then(function (data) {
        if (!data || !data.title) throw new Error('Empty');
        drawerCache[cleanSlug] = data;
        paintDrawerArticle(data, fallbackUrl);
      })
      .catch(function () {
        if (body) {
          body.innerHTML = '<p class="hw-gb-drawer__error">' + i18n('drawerError', 'Could not load this guide right now.') + '</p>';
        }
      });
  }

  function bindGlobalHelpDrawer() {
    if (document.documentElement.getAttribute('data-hw-gb-drawer-bound') === '1') {
      return;
    }
    document.documentElement.setAttribute('data-hw-gb-drawer-bound', '1');
    document.addEventListener('click', function (e) {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
        return;
      }
      var trigger = e.target.closest('a[data-hw-help-drawer][data-hw-guide-slug]');
      if (!trigger) {
        return;
      }
      var slug = trigger.getAttribute('data-hw-guide-slug') || '';
      if (!slug) {
        return;
      }
      e.preventDefault();
      openHelpDrawer(slug, trigger.getAttribute('href') || '', trigger);
    });
    window.hwGuidebookOpenDrawer = openHelpDrawer;
  }

  ready(function () {
    bindGlobalHelpDrawer();

    var root = document.querySelector('[data-hw-guidebook]');
    if (!root) {
      return;
    }

    var active = root.querySelector('.hw-gb-sidebar a.is-active');
    var navDrawer = root.querySelector('[data-hw-gb-nav-drawer]');

    function scrollActiveIntoView() {
      if (!active || typeof active.scrollIntoView !== 'function') {
        return;
      }
      try {
        active.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      } catch (e) {
        active.scrollIntoView(false);
      }
    }

    var narrow = window.matchMedia ? window.matchMedia('(max-width: 860px)') : null;
    if (navDrawer && narrow && narrow.matches) {
      navDrawer.open = false;
    }
    if (navDrawer && active) {
      navDrawer.addEventListener('toggle', function () {
        if (navDrawer.open && narrow && narrow.matches) {
          scrollActiveIntoView();
        }
      });
    }

    bindToc(root);
    bindCatalogAndSearch(root);
    bindHelpfulFooter(root);

    var input = root.querySelector('[data-hw-gb-q]') || root.querySelector('#hw-gb-q');
    if (input && !input.value) {
      if (window.matchMedia && window.matchMedia('(min-width: 900px)').matches) {
        if (document.activeElement === document.body || document.activeElement === null) {
          input.focus({ preventScroll: true });
        }
      }
    }
  });
})();
