(function () {
  'use strict';

  var cfg = window.HearthwriteArena || {};
  var root = document.querySelector('[data-hw-arena]');
  if (!root) return;

  function words(text) {
    var t = String(text || '').replace(/<[^>]+>/g, ' ').trim();
    if (!t) return 0;
    return t.split(/\s+/).filter(Boolean).length;
  }

  function post(action, data) {
    var body = new FormData();
    body.append('action', action);
    body.append('nonce', cfg.nonce || '');
    Object.keys(data || {}).forEach(function (k) {
      body.append(k, data[k]);
    });
    return fetch(cfg.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: body,
    }).then(function (r) {
      return r.json();
    });
  }

  function setStatus(el, message, isError) {
    if (!el) return;
    el.textContent = message || '';
    el.classList.toggle('is-error', !!isError);
  }

  function entryUrl(submissionId) {
    try {
      var u = new URL(window.location.href);
      u.searchParams.set('hw_arena_view', 'entry');
      u.searchParams.set('hw_arena_entry', String(submissionId));
      u.searchParams.delete('hw_arena_page');
      u.searchParams.delete('hw_arena_sort');
      u.searchParams.delete('hw_arena_prompt');
      return u.pathname + u.search;
    } catch (e) {
      return '?hw_arena_view=entry&hw_arena_entry=' + encodeURIComponent(String(submissionId));
    }
  }

  function escapeHtml(s) {
    return String(s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function bindWrite() {
    var panel = root.querySelector('[data-hw-arena-write]');
    if (!panel) return;
    if (panel.getAttribute('data-frozen') === '1') return;
    var form = panel.querySelector('.hw-arena-write__form');
    var title = form && form.querySelector('[name="title"]');
    var content = form && form.querySelector('[name="content"]');
    var wordsEl = panel.querySelector('[data-hw-arena-words]');
    var statusEl = panel.querySelector('[data-hw-arena-status]');
    var saveBtn = panel.querySelector('[data-hw-arena-save]');
    var minW = parseInt(panel.getAttribute('data-min-words') || '50', 10);
    var maxW = parseInt(panel.getAttribute('data-max-words') || '2500', 10);
    var autosaveTimer = null;
    var saving = false;

    function refreshWords() {
      var n = words(content && content.value);
      if (wordsEl) {
        wordsEl.textContent = n + ' words (' + minW + '–' + maxW + ')';
      }
      return n;
    }

    function payload() {
      return {
        prompt_id: panel.getAttribute('data-prompt-id') || '0',
        submission_id: panel.getAttribute('data-submission-id') || '0',
        title: title ? title.value : '',
        content: content ? content.value : '',
      };
    }

    function saveDraft(opts) {
      opts = opts || {};
      if (!cfg.isLoggedIn) {
        if (!opts.silent) window.location.href = cfg.loginUrl || '/wp-login.php';
        return Promise.resolve();
      }
      if (saving) return Promise.resolve();
      saving = true;
      if (!opts.silent) {
        if (saveBtn) saveBtn.disabled = true;
        setStatus(statusEl, (cfg.i18n && cfg.i18n.saving) || 'Saving…', false);
      }
      return post('hw_arena_save_draft', payload())
        .then(function (json) {
          if (json && json.success) {
            panel.setAttribute('data-submission-id', String(json.data.submission_id || ''));
            setStatus(statusEl, (cfg.i18n && cfg.i18n.saved) || 'Draft saved', false);
          } else {
            setStatus(
              statusEl,
              (json && json.data && json.data.message) || 'Save failed',
              true
            );
          }
        })
        .catch(function () {
          setStatus(statusEl, 'Save failed', true);
        })
        .finally(function () {
          saving = false;
          if (saveBtn) saveBtn.disabled = false;
        });
    }

    function scheduleAutosave() {
      if (autosaveTimer) clearTimeout(autosaveTimer);
      autosaveTimer = setTimeout(function () {
        var t = title ? String(title.value || '').trim() : '';
        var c = content ? String(content.value || '').trim() : '';
        if (!t && !c) return;
        saveDraft({ silent: true });
      }, 2200);
    }

    if (content) {
      content.addEventListener('input', function () {
        refreshWords();
        scheduleAutosave();
      });
      refreshWords();
    }
    if (title) {
      title.addEventListener('input', scheduleAutosave);
    }

    if (saveBtn) {
      saveBtn.addEventListener('click', function () {
        saveDraft({ silent: false });
      });
    }

    if (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!cfg.isLoggedIn) {
          window.location.href = cfg.loginUrl || '/wp-login.php';
          return;
        }
        var n = refreshWords();
        if (n < minW || n > maxW) {
          var msg =
            (cfg.i18n && cfg.i18n.wordRange
              ? cfg.i18n.wordRange.replace('%1$d', String(minW)).replace('%2$d', String(maxW))
              : null) ||
            'Word count must be between ' + minW + ' and ' + maxW + '.';
          setStatus(statusEl, msg, true);
          return;
        }
        var btn = form.querySelector('[data-hw-arena-submit]');
        if (btn) btn.disabled = true;
        setStatus(statusEl, '', false);
        post('hw_arena_submit', payload())
          .then(function (json) {
            if (json && json.success) {
              setStatus(statusEl, (cfg.i18n && cfg.i18n.submitted) || 'Submitted', false);
              if (json.data && json.data.redirect) {
                window.location.href = json.data.redirect;
              }
            } else {
              setStatus(
                statusEl,
                (json && json.data && json.data.message) || 'Submit failed',
                true
              );
            }
          })
          .catch(function () {
            setStatus(statusEl, 'Submit failed', true);
          })
          .finally(function () {
            if (btn) btn.disabled = false;
          });
      });
    }
  }

  function updateVoteBudget(used, budget) {
    if (typeof used === 'undefined' || typeof budget === 'undefined' || budget <= 0) return;
    var el = root.querySelector('[data-hw-arena-vote-budget]');
    if (el) {
      el.textContent = used + ' / ' + budget;
    }
    var pips = root.querySelector('[data-hw-arena-vote-pips]');
    if (pips) {
      var nodes = pips.querySelectorAll('i');
      for (var i = 0; i < nodes.length; i++) {
        if (i < used) nodes[i].classList.add('on');
        else nodes[i].classList.remove('on');
      }
    }
    var layout = root.querySelector('[data-hw-arena-votes-budget]');
    if (layout) {
      layout.setAttribute('data-hw-arena-votes-used', String(used));
    }
  }

  function lbLimit(card) {
    return card && card.classList.contains('hw-arena-lb-page') ? 25 : 8;
  }

  function renderWeekLeaderboard(rows) {
    var card = root.querySelector('[data-hw-arena-leaderboard]');
    if (!card) return;
    var pane = card.querySelector('[data-hw-arena-lb-pane="week"]');
    var body = pane && pane.querySelector('[data-hw-arena-lb-body]');
    if (!body) {
      if (!pane) return;
      body = document.createElement('div');
      body.className = 'wp2-list';
      body.setAttribute('data-hw-arena-lb-body', '');
      pane.innerHTML = '';
      pane.appendChild(body);
    }
    if (!rows || !rows.length) {
      body.innerHTML = '<p class="meta">Votes will fill this board.</p>';
      return;
    }
    var html = '';
    rows.slice(0, lbLimit(card)).forEach(function (row) {
      var sid = row.submission_id || 0;
      var title = row.title || 'Untitled';
      var name = row.display_name || '';
      var votes = row.vote_count || 0;
      var rank = parseInt(row.rank || 0, 10) || 0;
      var rk = 'wp2-rk sm' + (rank > 0 && rank <= 3 ? ' top' : '');
      html +=
        '<div class="rw">' +
        '<span class="' +
        rk +
        '">' +
        String(rank) +
        '</span>' +
        '<div><a class="nm" href="' +
        entryUrl(sid) +
        '">' +
        escapeHtml(title) +
        '</a><div class="rd">' +
        escapeHtml(name) +
        '</div></div>' +
        '<span class="wp2-lv">' +
        String(votes) +
        '<small>votes</small></span>' +
        '</div>';
    });
    body.innerHTML = html;
    body.classList.add('wp2-list');
  }

  function renderAlltimeLeaderboard(rows) {
    var card = root.querySelector('[data-hw-arena-leaderboard]');
    if (!card) return;
    var pane = card.querySelector('[data-hw-arena-lb-pane="alltime"]');
    var body = pane && pane.querySelector('[data-hw-arena-lb-body]');
    if (!body) return;
    if (!rows || !rows.length) {
      body.innerHTML =
        '<div class="hw-arena-empty-state hw-arena-empty-state--compact"><p>All-time rankings appear once writers publish responses.</p></div>';
      return;
    }
    var html = '<ol class="hw-arena-lb">';
    rows.slice(0, lbLimit(card)).forEach(function (row) {
      var name = row.display_name || '';
      var votes = row.vote_count || 0;
      var rank = row.rank || '';
      var responses = row.responses || 0;
      var profile = row.profile_url || '';
      var nameHtml = profile
        ? '<a class="hw-arena-lb__title" href="' + escapeHtml(profile) + '">' + escapeHtml(name) + '</a>'
        : '<span class="hw-arena-lb__title">' + escapeHtml(name) + '</span>';
      html +=
        '<li>' +
        '<span class="hw-arena-lb__rank">#' +
        String(rank) +
        '</span>' +
        nameHtml +
        '<span class="hw-arena-lb__by">' +
        String(responses) +
        (responses === 1 ? ' response' : ' responses') +
        '</span>' +
        '<span class="hw-arena-lb__votes">' +
        String(votes) +
        '</span>' +
        '</li>';
    });
    html += '</ol>';
    body.innerHTML = html;
  }

  function refreshLeaderboard(scope) {
    var card = root.querySelector('[data-hw-arena-leaderboard]');
    if (!card) return;
    scope = scope || 'week';
    var promptId = card.getAttribute('data-prompt-id') || '0';
    var url =
      cfg.ajaxUrl +
      '?action=hw_arena_leaderboard&nonce=' +
      encodeURIComponent(cfg.nonce || '') +
      '&scope=' +
      encodeURIComponent(scope);
    if (scope === 'week') {
      url += '&prompt_id=' + encodeURIComponent(promptId);
    }
    fetch(url, { method: 'GET', credentials: 'same-origin' })
      .then(function (r) {
        return r.json();
      })
      .then(function (json) {
        if (!(json && json.success && json.data && json.data.rows)) return;
        if (scope === 'alltime') {
          renderAlltimeLeaderboard(json.data.rows);
        } else {
          renderWeekLeaderboard(json.data.rows);
        }
      })
      .catch(function () {});
  }

  function bindLeaderboardTabs() {
    var card = root.querySelector('[data-hw-arena-leaderboard]');
    if (!card) return;
    card.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-hw-arena-lb-tab]');
      if (!btn) return;
      var tab = btn.getAttribute('data-hw-arena-lb-tab') || 'week';
      card.querySelectorAll('[data-hw-arena-lb-tab]').forEach(function (b) {
        var on = b === btn;
        b.classList.toggle('is-active', on);
        b.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      card.querySelectorAll('[data-hw-arena-lb-pane]').forEach(function (pane) {
        var on = pane.getAttribute('data-hw-arena-lb-pane') === tab;
        pane.classList.toggle('is-active', on);
        if (on) {
          pane.removeAttribute('hidden');
        } else {
          pane.setAttribute('hidden', 'hidden');
        }
      });
      var podium = root.querySelector('.hw-arena-podium');
      if (podium) {
        podium.hidden = tab !== 'week';
      }
      if (tab === 'alltime') {
        refreshLeaderboard('alltime');
      }
    });
  }

  function syncRail(rail, active, count) {
    if (!rail) return;
    rail.classList.toggle('is-voted', active);
    var up = rail.querySelector('[data-hw-arena-dir="up"]');
    var down = rail.querySelector('[data-hw-arena-dir="down"]');
    if (up) {
      up.classList.toggle('is-active', active);
      up.setAttribute('aria-pressed', active ? 'true' : 'false');
    }
    if (down) {
      down.disabled = !active;
    }
    var n = rail.querySelector('[data-hw-arena-vote-count]');
    if (n && typeof count !== 'undefined') {
      n.textContent = String(count);
    }
  }

  function bindVotes() {
    root.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-hw-arena-vote]');
      if (!btn) return;
      e.preventDefault();
      if (!cfg.isLoggedIn) {
        window.location.href = cfg.loginUrl || '/wp-login.php';
        return;
      }
      var rail = btn.closest('[data-hw-arena-rail]');
      var dir = btn.getAttribute('data-hw-arena-dir') || '';
      var wasActive = !!(rail && rail.classList.contains('is-voted'));
      /* One toggle endpoint: up only casts, down only withdraws. */
      if (rail && ((dir === 'up' && wasActive) || (dir === 'down' && !wasActive))) return;
      var sid = btn.getAttribute('data-hw-arena-vote');
      var buttons = rail ? rail.querySelectorAll('button') : [btn];
      buttons.forEach(function (b) {
        b.disabled = true;
      });
      post('hw_arena_vote', { submission_id: sid })
        .then(function (json) {
          if (!(json && json.success)) {
            btn.title =
              (json && json.data && json.data.message) ||
              (cfg.i18n && cfg.i18n.voteError) ||
              'Vote failed';
            return;
          }
          var active = !!(json.data && json.data.active);
          var count = json.data && typeof json.data.vote_count !== 'undefined' ? json.data.vote_count : undefined;
          syncRail(rail, active, count);
          root.querySelectorAll('[data-hw-arena-rail]').forEach(function (other) {
            var ob = other.querySelector('[data-hw-arena-vote="' + sid + '"]');
            if (ob && other !== rail) syncRail(other, active, count);
          });
          if (json.data) {
            updateVoteBudget(json.data.votes_used, json.data.votes_budget);
          }
          refreshLeaderboard('week');
          var lbCard = root.querySelector('[data-hw-arena-leaderboard]');
          var alltimePane = lbCard && lbCard.querySelector('[data-hw-arena-lb-pane="alltime"]');
          if (alltimePane && !alltimePane.hasAttribute('hidden')) {
            refreshLeaderboard('alltime');
          }
        })
        .catch(function () {
          btn.title = (cfg.i18n && cfg.i18n.voteError) || 'Vote failed';
        })
        .finally(function () {
          buttons.forEach(function (b) {
            b.disabled = false;
          });
          if (rail) {
            var d = rail.querySelector('[data-hw-arena-dir="down"]');
            if (d) d.disabled = !rail.classList.contains('is-voted');
          }
        });
    });
  }

  function bindReports() {
    root.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-hw-arena-report]');
      if (!btn) return;
      e.preventDefault();
      if (!cfg.isLoggedIn) {
        window.location.href = cfg.loginUrl || '/wp-login.php';
        return;
      }
      var reason =
        window.prompt(
          (cfg.i18n && cfg.i18n.reportPrompt) || 'Why are you reporting this entry?',
          'spam or abuse'
        ) || '';
      if (!reason.trim()) return;
      btn.disabled = true;
      post('hw_arena_report', {
        submission_id: btn.getAttribute('data-hw-arena-report') || '0',
        reason: reason,
      })
        .then(function (json) {
          if (json && json.success) {
            btn.textContent = (cfg.i18n && cfg.i18n.reported) || 'Reported';
          } else {
            btn.disabled = false;
            btn.title = (json && json.data && json.data.message) || 'Report failed';
          }
        })
        .catch(function () {
          btn.disabled = false;
        });
    });
  }

  function applyArchiveFilter(host) {
    var search = host.querySelector('[data-hw-arena-archive-search]');
    var q = ((search && search.value) || '').trim().toLowerCase();
    var yearBtn = host.querySelector('[data-hw-arena-archive-year].on');
    var year = yearBtn ? yearBtn.getAttribute('data-hw-arena-archive-year') || '' : '';
    var shown = 0;
    host.querySelectorAll('[data-hw-arena-archive-month]').forEach(function (month) {
      var monthShown = 0;
      month.querySelectorAll('[data-hw-arena-archive-row]').forEach(function (row) {
        var okYear = !year || row.getAttribute('data-year') === year;
        var okText = !q || (row.getAttribute('data-search') || '').indexOf(q) !== -1;
        row.hidden = !(okYear && okText);
        if (!row.hidden) monthShown += 1;
      });
      month.hidden = monthShown === 0;
      shown += monthShown;
    });
    var empty = host.querySelector('[data-hw-arena-archive-empty]');
    if (empty) empty.hidden = shown > 0;
  }

  function bindArchive() {
    root.addEventListener('input', function (e) {
      var input = e.target.closest('[data-hw-arena-archive-search]');
      if (!input) return;
      var host = input.closest('[data-hw-arena-archive]');
      if (host) applyArchiveFilter(host);
    });
    root.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-hw-arena-archive-year]');
      if (!btn) return;
      var host = btn.closest('[data-hw-arena-archive]');
      if (!host) return;
      host.querySelectorAll('[data-hw-arena-archive-year]').forEach(function (b) {
        b.classList.toggle('on', b === btn);
      });
      applyArchiveFilter(host);
    });
  }

  function normalizePath(path) {
    return String(path || '').replace(/\/+$/, '') || '/';
  }

  function arenaBase() {
    try {
      return new URL(cfg.baseUrl || window.location.href, window.location.origin);
    } catch (e) {
      return new URL(window.location.href);
    }
  }

  function parseArenaState(href) {
    try {
      var u = new URL(href, window.location.origin);
      var base = arenaBase();
      if (u.origin !== base.origin) return null;
      if (normalizePath(u.pathname) !== normalizePath(base.pathname)) return null;
      var view = u.searchParams.get('hw_arena_view') || 'hub';
      if (['hub', 'write', 'archive', 'entry', 'leaderboard'].indexOf(view) === -1) {
        view = 'hub';
      }
      return {
        view: view,
        sort: u.searchParams.get('hw_arena_sort') || '',
        page: parseInt(u.searchParams.get('hw_arena_page') || '0', 10) || 0,
        prompt_id: parseInt(u.searchParams.get('hw_arena_prompt') || '0', 10) || 0,
        entry_id: parseInt(u.searchParams.get('hw_arena_entry') || '0', 10) || 0,
        url: u.pathname + u.search,
      };
    } catch (e) {
      return null;
    }
  }

  function stateFromLink(link) {
    if (!link) return null;
    var state = parseArenaState(link.href);
    if (!state) return null;
    if (link.hasAttribute('data-hw-arena-view')) {
      state.view = link.getAttribute('data-hw-arena-view') || state.view;
    }
    if (link.hasAttribute('data-hw-arena-sort')) {
      state.sort = link.getAttribute('data-hw-arena-sort') || state.sort;
    }
    if (link.hasAttribute('data-hw-arena-page')) {
      state.page = parseInt(link.getAttribute('data-hw-arena-page') || '0', 10) || state.page;
    }
    if (link.hasAttribute('data-hw-arena-prompt')) {
      state.prompt_id = parseInt(link.getAttribute('data-hw-arena-prompt') || '0', 10) || state.prompt_id;
    }
    if (link.hasAttribute('data-hw-arena-entry')) {
      state.entry_id = parseInt(link.getAttribute('data-hw-arena-entry') || '0', 10) || state.entry_id;
    }
    return state;
  }

  function updateTabs(view) {
    var tabView = view === 'entry' ? 'hub' : view;
    root.querySelectorAll('.hw-arena__tab').forEach(function (tab) {
      var on = (tab.getAttribute('data-hw-arena-view') || '') === tabView;
      tab.classList.toggle('is-active', on);
      tab.classList.toggle('on', on);
      if (on) {
        tab.setAttribute('aria-current', 'page');
      } else {
        tab.removeAttribute('aria-current');
      }
    });
    root.setAttribute('data-view', view);
  }

  function activateInlineScripts(host) {
    if (!host) return;
    host.querySelectorAll('script').forEach(function (old) {
      var s = document.createElement('script');
      Array.prototype.forEach.call(old.attributes || [], function (attr) {
        s.setAttribute(attr.name, attr.value);
      });
      s.text = old.textContent || '';
      old.parentNode.replaceChild(s, old);
    });
  }

  var navToken = 0;
  var lbPoll = null;

  function stopLbPoll() {
    if (lbPoll) {
      clearInterval(lbPoll);
      lbPoll = null;
    }
  }

  function startLbPoll() {
    stopLbPoll();
    if (!root.querySelector('[data-hw-arena-leaderboard]')) return;
    lbPoll = setInterval(function () {
      refreshLeaderboard('week');
    }, 45000);
  }

  function mountPanel() {
    bindWrite();
    bindLeaderboardTabs();
    startLbPoll();
  }

  // Entry comments use the community sheet; the hub page does not load it.
  function ensureEntryStyles(view) {
    if (view !== 'entry' || !cfg.communityCss || document.getElementById('hw-community-css')) return;
    var link = document.createElement('link');
    link.id = 'hw-community-css';
    link.rel = 'stylesheet';
    link.href = cfg.communityCss;
    document.head.appendChild(link);
  }

  function navigateArena(state, opts) {
    opts = opts || {};
    if (!state || !state.view) return Promise.resolve();
    var panel = root.querySelector('[data-hw-arena-panel]');
    if (!panel) {
      window.location.href = state.url || cfg.baseUrl || '/writing-arena/';
      return Promise.resolve();
    }
    var token = ++navToken;
    panel.classList.add('is-loading');
    panel.setAttribute('aria-busy', 'true');
    return post('hw_arena_fragment', {
      view: state.view,
      sort: state.sort || '',
      page: state.page || 0,
      prompt_id: state.prompt_id || 0,
      entry_id: state.entry_id || 0,
    })
      .then(function (json) {
        if (token !== navToken) return;
        if (!(json && json.success && json.data && typeof json.data.html === 'string')) {
          throw new Error('nav');
        }
        stopLbPoll();
        ensureEntryStyles(json.data.view || state.view);
        panel.innerHTML = json.data.html;
        activateInlineScripts(panel);
        updateTabs(json.data.view || state.view);
        mountPanel();
        if (!opts.replace && !opts.skipHistory) {
          var nextUrl = json.data.url || state.url;
          if (nextUrl) {
            window.history.pushState({ hwArena: true, state: state }, '', nextUrl);
          }
        } else if (opts.replace && json.data.url) {
          window.history.replaceState({ hwArena: true, state: state }, '', json.data.url);
        }
        try {
          panel.focus({ preventScroll: true });
        } catch (e) {}
        if (opts.preserveScrollY) {
          var y = typeof opts.scrollY === 'number' ? opts.scrollY : 0;
          var restore = function () {
            window.scrollTo(0, y);
          };
          restore();
          if (typeof window.requestAnimationFrame === 'function') {
            window.requestAnimationFrame(function () {
              restore();
              window.requestAnimationFrame(restore);
            });
          } else {
            setTimeout(restore, 0);
          }
        } else if (opts.scrollTop !== false) {
          var hero = root.querySelector('.wp2-head, .hw-arena__hero');
          if (hero && typeof hero.scrollIntoView === 'function') {
            hero.scrollIntoView({ behavior: 'smooth', block: 'start' });
          }
        }
      })
      .catch(function () {
        if (token !== navToken) return;
        if (state.url) {
          window.location.href = state.url;
          return;
        }
        panel.textContent = (cfg.i18n && cfg.i18n.navError) || 'Could not load that section. Try again.';
      })
      .finally(function () {
        if (token !== navToken) return;
        panel.classList.remove('is-loading');
        panel.removeAttribute('aria-busy');
      });
  }

  function bindSoftNav() {
    root.addEventListener('click', function (e) {
      if (e.defaultPrevented) return;
      if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      var link = e.target.closest('a[href]');
      if (!link || !root.contains(link)) return;
      if (link.target && link.target !== '' && link.target !== '_self') return;
      if (link.hasAttribute('download')) return;

      var state = null;
      if (link.hasAttribute('data-hw-arena-nav')) {
        state = stateFromLink(link);
      } else {
        state = parseArenaState(link.href);
      }
      if (!state) return;

      e.preventDefault();
      // Tab / soft-nav (data-hw-arena-nav): keep the user's place on the page.
      if (link.hasAttribute('data-hw-arena-nav')) {
        var scrollY = window.scrollY || window.pageYOffset || 0;
        navigateArena(state, { scrollTop: false, preserveScrollY: true, scrollY: scrollY });
      } else {
        var scrollTop = state.view !== 'hub' || !!state.page || !!state.prompt_id || !!state.entry_id;
        navigateArena(state, { scrollTop: scrollTop });
      }
    });

    window.addEventListener('popstate', function () {
      var state = parseArenaState(window.location.href);
      if (!state) return;
      navigateArena(state, { skipHistory: true, scrollTop: false });
    });
  }

  bindSoftNav();
  bindVotes();
  bindReports();
  bindArchive();
  mountPanel();

  if (!window.history.state || !window.history.state.hwArena) {
    try {
      window.history.replaceState(
        { hwArena: true, state: parseArenaState(window.location.href) },
        '',
        window.location.href
      );
    } catch (e) {}
  }
})();
