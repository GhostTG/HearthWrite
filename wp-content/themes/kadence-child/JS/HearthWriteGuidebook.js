/**
 * HearthWrite Guidebook — live catalog filter as you type.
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

  function formatSummary(count, query) {
    var i18n = cfg().i18n || {};
    if (count === 1 && i18n.summaryOne) {
      return String(i18n.summaryOne).replace('%s', query);
    }
    if (i18n.summaryMany) {
      return String(i18n.summaryMany)
        .replace('%d', String(count))
        .replace('%s', query);
    }
    return count + (count === 1 ? ' guide for “' : ' guides for “') + query + '”';
  }

  function syncUrl(homeUrl, query) {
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
      var next = url.pathname + url.search + url.hash;
      var cur = window.location.pathname + window.location.search + window.location.hash;
      if (next !== cur) {
        window.history.replaceState({ hwGbQ: query || '' }, '', next);
      }
    } catch (e) {
      /* ignore */
    }
  }

  function bindLiveSearch(root) {
    var form = root.querySelector('[data-hw-gb-search]');
    var input = root.querySelector('[data-hw-gb-q]') || root.querySelector('#hw-gb-q');
    var catalog = root.querySelector('[data-hw-gb-catalog]');
    if (!form || !input || !catalog) {
      return;
    }

    var ssr = root.querySelector('[data-hw-gb-ssr]');
    var summary = root.querySelector('[data-hw-gb-summary]');
    var empty = root.querySelector('[data-hw-gb-empty]');
    var homeUrl = root.getAttribute('data-hw-gb-home') || cfg().homeUrl || form.getAttribute('action') || '';
    var folios = Array.prototype.slice.call(catalog.querySelectorAll('.hw-gb-folio[data-search]'));
    var urlTimer = null;
    var liveReady = false;

    function setLiveMode(on) {
      if (on && !liveReady) {
        if (ssr) {
          ssr.hidden = true;
        }
        catalog.hidden = false;
        catalog.setAttribute('aria-live', 'polite');
        root.classList.add('hw-gb--live-search');
        liveReady = true;
      }
    }

    function apply(query, opts) {
      opts = opts || {};
      var needle = normalize(query);
      setLiveMode(true);

      if (!needle) {
        folios.forEach(function (folio) {
          folio.hidden = false;
          if (folio.tagName === 'DETAILS') {
            folio.open = false;
          }
          var countEl = folio.querySelector('.hw-gb-count');
          var full = folio.getAttribute('data-count');
          if (countEl && full != null) {
            countEl.textContent = full;
          }
          Array.prototype.forEach.call(folio.querySelectorAll('[data-hw-gb-item]'), function (item) {
            item.hidden = false;
          });
        });
        if (summary) {
          summary.hidden = true;
          summary.textContent = '';
        }
        if (empty) {
          empty.hidden = true;
        }
        root.classList.remove('is-filtering');
        if (opts.syncUrl !== false) {
          syncUrl(homeUrl, '');
        }
        return;
      }

      root.classList.add('is-filtering');
      var total = 0;

      folios.forEach(function (folio) {
        var secHay = folio.getAttribute('data-search') || '';
        var sectionHit = secHay.indexOf(needle) !== -1;
        var shown = 0;

        Array.prototype.forEach.call(folio.querySelectorAll('[data-hw-gb-item]'), function (item) {
          var hay = item.getAttribute('data-search') || '';
          var hit = sectionHit || hay.indexOf(needle) !== -1;
          item.hidden = !hit;
          if (hit) {
            shown += 1;
          }
        });

        folio.hidden = shown === 0;
        if (folio.tagName === 'DETAILS') {
          folio.open = shown > 0;
        }
        var countEl = folio.querySelector('.hw-gb-count');
        if (countEl) {
          countEl.textContent = String(shown);
        }
        total += shown;
      });

      if (summary) {
        summary.hidden = false;
        summary.textContent = formatSummary(total, query.trim());
      }
      if (empty) {
        empty.hidden = total > 0;
        if (total === 0 && cfg().i18n && cfg().i18n.empty) {
          empty.textContent = cfg().i18n.empty;
        }
      }

      if (opts.syncUrl !== false) {
        if (urlTimer) {
          window.clearTimeout(urlTimer);
        }
        urlTimer = window.setTimeout(function () {
          syncUrl(homeUrl, query.trim());
        }, 280);
      }
    }

    // Take over immediately when JS is available (incl. deep-linked ?hw_gb_q=).
    apply(input.value || '', { syncUrl: false });

    input.addEventListener('input', function () {
      apply(input.value || '');
    });

    input.addEventListener('search', function () {
      // Native clear (x) on type=search.
      apply(input.value || '');
    });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      apply(input.value || '', { syncUrl: true });
      if (urlTimer) {
        window.clearTimeout(urlTimer);
        urlTimer = null;
      }
      syncUrl(homeUrl, normalize(input.value) ? String(input.value).trim() : '');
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
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) {
          mark(en.target.id);
        }
      });
    }, { rootMargin: '-96px 0px -65% 0px' });
    heads.forEach(function (h) {
      io.observe(h);
    });
  }

  ready(function () {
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

    // Desktop keeps the topic slab open; phones collapse it and scroll to the active topic on expand.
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

    bindLiveSearch(root);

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
