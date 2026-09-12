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
      el.textContent = 'Votes used: ' + used + ' / ' + budget;
    }
    var layout = root.querySelector('[data-hw-arena-votes-budget]');
    if (layout) {
      layout.setAttribute('data-hw-arena-votes-used', String(used));
    }
  }

  function lbLimit(card) {
    return card && card.classList.contains('hw-arena-lb-page') ? 25 : 5;
  }

  function renderWeekLeaderboard(rows) {
    var card = root.querySelector('[data-hw-arena-leaderboard]');
    if (!card) return;
    var pane = card.querySelector('[data-hw-arena-lb-pane="week"]');
    var body = pane && pane.querySelector('[data-hw-arena-lb-body]');
    if (!body) return;
    if (!rows || !rows.length) {
      body.innerHTML =
        '<div class="hw-arena-empty-state hw-arena-empty-state--compact"><p>The leaderboard fills in as votes arrive this week.</p></div>';
      return;
    }
    var html = '<ol class="hw-arena-lb">';
    rows.slice(0, lbLimit(card)).forEach(function (row) {
      var sid = row.submission_id || 0;
      var title = row.title || 'Untitled';
      var name = row.display_name || '';
      var votes = row.vote_count || 0;
      var rank = row.rank || '';
      html +=
        '<li>' +
        '<span class="hw-arena-lb__rank">#' +
        String(rank) +
        '</span>' +
        '<a class="hw-arena-lb__title" href="' +
        entryUrl(sid) +
        '">' +
        escapeHtml(title) +
        '</a>' +
        '<span class="hw-arena-lb__by">' +
        escapeHtml(name) +
        '</span>' +
        '<span class="hw-arena-lb__votes">' +
        String(votes) +
        '</span>' +
        '</li>';
    });
    html += '</ol>';
    body.innerHTML = html;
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

  function bindVotes() {
    root.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-hw-arena-vote]');
      if (!btn) return;
      e.preventDefault();
      if (!cfg.isLoggedIn) {
        window.location.href = cfg.loginUrl || '/wp-login.php';
        return;
      }
      var sid = btn.getAttribute('data-hw-arena-vote');
      btn.disabled = true;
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
          btn.classList.toggle('is-active', active);
          btn.textContent = active ? 'Voted' : 'Vote';
          var card = btn.closest('.hw-arena-card, .hw-arena-entry');
          var meta =
            (card && card.querySelector('[data-hw-arena-vote-count]')) ||
            (card && card.querySelector('.hw-arena-card__meta, .hw-arena-entry__meta'));
          if (meta && json.data && typeof json.data.vote_count !== 'undefined') {
            var c = json.data.vote_count;
            if (meta.classList.contains('hw-arena-entry__meta')) {
              var wordsMatch = meta.textContent.match(/·\s*.+$/);
              meta.textContent =
                c +
                (c === 1 ? ' vote' : ' votes') +
                (wordsMatch ? ' ' + wordsMatch[0].replace(/^\s*/, '') : '');
            } else {
              meta.textContent = c + (c === 1 ? ' vote' : ' votes');
            }
          }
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
          btn.disabled = false;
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

  bindWrite();
  bindVotes();
  bindReports();
  bindLeaderboardTabs();

  if (root.querySelector('[data-hw-arena-leaderboard]')) {
    setInterval(function () {
      refreshLeaderboard('week');
    }, 45000);
  }
})();
