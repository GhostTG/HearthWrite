(function () {
  'use strict';

  var cfg = window.HearthwriteArena || {};
  var i18n = cfg.i18n || {};
  var root = document.querySelector('[data-hw-arena]');
  if (!root) return;

  function words(text) {
    var t = String(text || '')
      .replace(/<[^>]+>/g, ' ')
      .replace(/^\s*(\*{3,}|-{3,})\s*$/gm, ' ')
      .replace(/\*\*([^*\r\n]+?)\*\*/g, '$1')
      .replace(/\*([^*\r\n]+?)\*/g, '$1')
      .trim();
    return t ? t.split(/\s+/).filter(Boolean).length : 0;
  }

  function post(action, data) {
    var body = new FormData();
    body.append('action', action);
    body.append('nonce', cfg.nonce || '');
    Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
    return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); });
  }

  function escapeHtml(s) {
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function setStatus(el, msg, isErr) {
    if (!el) return;
    el.textContent = msg || '';
    el.classList.toggle('is-error', !!isErr);
  }

  function showToast(message, tone) {
    if (!message) return;
    var host = root.querySelector('[data-hw-arena-toasts]');
    if (!host) {
      host = document.createElement('div');
      host.className = 'wp2-toast-host';
      host.setAttribute('data-hw-arena-toasts', '');
      host.setAttribute('aria-live', 'polite');
      root.appendChild(host);
    }
    var item = document.createElement('div');
    item.className = 'wp2-toast' + (tone ? ' wp2-toast--' + tone : '');
    item.setAttribute('role', tone === 'error' ? 'alert' : 'status');
    item.innerHTML = '<span class="wp2-toast__msg">' + escapeHtml(message) + '</span>' +
      '<button type="button" class="wp2-toast__x" aria-label="Dismiss">&times;</button>';
    var timer = null;
    function dismiss() {
      if (timer) clearTimeout(timer);
      if (item.parentNode) item.parentNode.removeChild(item);
    }
    item.querySelector('.wp2-toast__x').addEventListener('click', dismiss);
    host.appendChild(item);
    timer = setTimeout(dismiss, 4500);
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

  function renderPreviewHtml(raw) {
    var clean = escapeHtml(String(raw || '').replace(/\r\n?/g, '\n')).trim();
    if (!clean) return '<p class="meta">' + escapeHtml(i18n.previewEmpty || 'Start writing above to see a formatted preview.') + '</p>';
    return clean.split(/\n{2,}/).map(function (block) {
      var trimmed = block.trim();
      if (/^(\*{3,}|-{3,})$/.test(trimmed)) return '<hr class="wp2-scene-break" />';
      return '<p>' + trimmed
        .replace(/\*\*([^*\n]+?)\*\*/g, '<strong>$1</strong>')
        .replace(/(^|[^*])\*([^*\n]+?)\*(?!\*)/g, '$1<em>$2</em>')
        .replace(/\n/g, '<br>') + '</p>';
    }).join('');
  }

  function applyFormat(ta, kind) {
    if (!ta) return;
    var s = ta.selectionStart || 0;
    var e = ta.selectionEnd || 0;
    var v = ta.value || '';
    var sel = v.slice(s, e);
    var ins = '';
    var cs = s;
    var ce = e;
    if (kind === 'bold') { ins = '**' + (sel || 'bold text') + '**'; cs = s + 2; ce = cs + (sel ? sel.length : 9); }
    else if (kind === 'italic') { ins = '*' + (sel || 'italic text') + '*'; cs = s + 1; ce = cs + (sel ? sel.length : 11); }
    else if (kind === 'scene') { ins = (s > 0 && v.slice(Math.max(0, s - 2), s) !== '\n\n' ? '\n\n' : '') + '***\n\n'; cs = ce = s + ins.length; }
    else return;
    ta.value = v.slice(0, s) + ins + v.slice(e);
    ta.focus();
    try { ta.setSelectionRange(cs, ce); } catch (err) {}
    ta.dispatchEvent(new Event('input', { bubbles: true }));
  }

  function openDialog(opts) {
    var prev = document.activeElement;
    var bd = document.createElement('div');
    bd.className = 'wp2-modal-backdrop';
    var tid = 'wp2-modal-title-' + String(Date.now());
    bd.innerHTML =
      '<div class="wp2-modal" role="dialog" aria-modal="true" aria-labelledby="' + tid + '">' +
      '<div class="wp2-modal__head"><h3 class="wp2-modal__title" id="' + tid + '">' + escapeHtml(opts.title || '') + '</h3>' +
      '<button type="button" class="wp2-modal__close" data-wp2-close aria-label="Close">&times;</button></div>' +
      '<div class="wp2-modal__body">' + (opts.bodyHtml || '') + '</div>' +
      '<div class="wp2-modal__actions">' +
      '<button type="button" class="cbtn" data-wp2-close>' + escapeHtml(i18n.cancel || 'Cancel') + '</button>' +
      '<button type="button" class="cbtn ' + (opts.danger ? 'wp2-btn-danger' : 'pri') + '" data-wp2-confirm>' + escapeHtml(opts.confirmLabel || 'Confirm') + '</button>' +
      '</div></div>';
    function close() {
      document.removeEventListener('keydown', onKey);
      if (bd.parentNode) bd.parentNode.removeChild(bd);
      if (prev && typeof prev.focus === 'function') { try { prev.focus(); } catch (e) {} }
    }
    function onKey(ev) { if (ev.key === 'Escape') { ev.preventDefault(); close(); } }
    bd.addEventListener('click', function (ev) { if (ev.target === bd || ev.target.closest('[data-wp2-close]')) close(); });
    var okBtn = bd.querySelector('[data-wp2-confirm]');
    okBtn.addEventListener('click', function () { if (typeof opts.onConfirm === 'function') opts.onConfirm(bd, okBtn, close); });
    document.addEventListener('keydown', onKey);
    root.appendChild(bd);
    var first = bd.querySelector('input, textarea, button[data-wp2-confirm]');
    if (first) first.focus();
  }

  function bindWrite() {
    var panel = root.querySelector('[data-hw-arena-write]');
    if (!panel || panel.getAttribute('data-frozen') === '1') return;
    var form = panel.querySelector('.hw-arena-write__form');
    if (!form) return;
    var title = form.querySelector('[name="title"]');
    var content = form.querySelector('[name="content"]');
    var linkedStory = form.querySelector('[name="linked_story_id"]');
    var wordsEl = panel.querySelector('[data-hw-arena-words]');
    var statusEl = panel.querySelector('[data-hw-arena-status]');
    var saveBtn = panel.querySelector('[data-hw-arena-save]');
    var previewBtn = panel.querySelector('[data-hw-arena-preview-toggle]');
    var previewBox = panel.querySelector('[data-hw-arena-preview]');
    var isGrace = panel.getAttribute('data-edit-mode') === 'grace';
    var minW = parseInt(panel.getAttribute('data-min-words') || '50', 10);
    var maxW = parseInt(panel.getAttribute('data-max-words') || '2500', 10);
    var autosaveTimer = null;
    var saving = false;

    function refreshWords() {
      var n = words(content && content.value);
      if (wordsEl) wordsEl.textContent = n + ' words (' + minW + '–' + maxW + ')';
      return n;
    }

    function payload() {
      var cw = [];
      form.querySelectorAll('input[name="content_warnings[]"]:checked').forEach(function (cb) { cw.push(cb.value); });
      return {
        prompt_id: panel.getAttribute('data-prompt-id') || '0',
        submission_id: panel.getAttribute('data-submission-id') || '0',
        title: title ? title.value : '',
        content: content ? content.value : '',
        linked_story_id: linkedStory ? linkedStory.value : '0',
        content_warnings: cw.join(','),
      };
    }

    function saveDraft(opts) {
      opts = opts || {};
      if (isGrace) return Promise.resolve();
      if (!cfg.isLoggedIn) { if (!opts.silent) window.location.href = cfg.loginUrl || '/wp-login.php'; return Promise.resolve(); }
      if (saving) return Promise.resolve();
      saving = true;
      if (!opts.silent) { if (saveBtn) saveBtn.disabled = true; setStatus(statusEl, i18n.saving || 'Saving…', false); }
      return post('hw_arena_save_draft', payload())
        .then(function (json) {
          if (json && json.success) {
            panel.setAttribute('data-submission-id', String(json.data.submission_id || ''));
            setStatus(statusEl, i18n.saved || 'Draft saved', false);
          } else {
            setStatus(statusEl, (json && json.data && json.data.message) || 'Save failed', true);
          }
        })
        .catch(function () { setStatus(statusEl, 'Save failed', true); })
        .finally(function () { saving = false; if (saveBtn) saveBtn.disabled = false; });
    }

    function scheduleAutosave() {
      if (isGrace) return;
      if (autosaveTimer) clearTimeout(autosaveTimer);
      autosaveTimer = setTimeout(function () {
        if (!(title && title.value.trim()) && !(content && content.value.trim())) return;
        saveDraft({ silent: true });
      }, 2200);
    }

    panel.querySelectorAll('[data-hw-arena-fmt]').forEach(function (btn) {
      btn.addEventListener('click', function () { applyFormat(content, btn.getAttribute('data-hw-arena-fmt')); });
    });

    if (previewBtn && previewBox && content) {
      previewBtn.addEventListener('click', function () {
        var on = previewBtn.getAttribute('aria-pressed') !== 'true';
        previewBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
        previewBtn.classList.toggle('is-active', on);
        if (on) {
          var tHtml = title && title.value.trim() ? '<h3 class="wp2-write-preview__title">' + escapeHtml(title.value.trim()) + '</h3>' : '';
          previewBox.innerHTML = tHtml + renderPreviewHtml(content.value);
          previewBox.hidden = false;
          content.hidden = true;
        } else {
          previewBox.hidden = true;
          content.hidden = false;
          content.focus();
        }
      });
    }

    if (content) {
      content.addEventListener('input', function () { refreshWords(); scheduleAutosave(); });
      content.addEventListener('keydown', function (ev) {
        if (!(ev.ctrlKey || ev.metaKey) || ev.altKey) return;
        var k = String(ev.key || '').toLowerCase();
        if (k === 'b') { ev.preventDefault(); applyFormat(content, 'bold'); }
        else if (k === 'i') { ev.preventDefault(); applyFormat(content, 'italic'); }
      });
      refreshWords();
    }
    if (title) title.addEventListener('input', scheduleAutosave);
    if (linkedStory) linkedStory.addEventListener('change', scheduleAutosave);
    form.querySelectorAll('input[name="content_warnings[]"]').forEach(function (cb) { cb.addEventListener('change', scheduleAutosave); });
    if (saveBtn) saveBtn.addEventListener('click', function () { saveDraft({ silent: false }); });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!cfg.isLoggedIn) { window.location.href = cfg.loginUrl || '/wp-login.php'; return; }
      var n = refreshWords();
      if (n < minW || n > maxW) {
        var msg = (i18n.wordRange ? i18n.wordRange.replace('%1$d', String(minW)).replace('%2$d', String(maxW)) : '') ||
          'Word count must be between ' + minW + ' and ' + maxW + '.';
        setStatus(statusEl, msg, true);
        showToast(msg, 'error');
        return;
      }
      var btn = form.querySelector('[data-hw-arena-submit]');
      if (btn) btn.disabled = true;
      setStatus(statusEl, '', false);
      post(isGrace ? 'hw_arena_edit_submission' : 'hw_arena_submit', payload())
        .then(function (json) {
          if (json && json.success) {
            setStatus(statusEl, isGrace ? (i18n.savedGrace || 'Typo fixes saved') : (i18n.submitted || 'Submitted'), false);
            if (json.data && json.data.redirect) window.location.href = json.data.redirect;
          } else {
            var err = (json && json.data && json.data.message) || 'Submit failed';
            setStatus(statusEl, err, true);
            showToast(err, 'error');
          }
        })
        .catch(function () { setStatus(statusEl, 'Submit failed', true); showToast('Submit failed', 'error'); })
        .finally(function () { if (btn) btn.disabled = false; });
    });
  }

  function updateVoteBudget(used, budget) {
    if (typeof used === 'undefined' || typeof budget === 'undefined' || budget <= 0) return;
    var el = root.querySelector('[data-hw-arena-vote-budget]');
    if (el) el.textContent = used + ' / ' + budget;
    var pips = root.querySelector('[data-hw-arena-vote-pips]');
    if (pips) pips.querySelectorAll('i').forEach(function (node, idx) { node.classList.toggle('on', idx < used); });
    var layout = root.querySelector('[data-hw-arena-votes-budget]');
    if (layout) layout.setAttribute('data-hw-arena-votes-used', String(used));
  }

  function lbLimit(card) { return card && card.classList.contains('hw-arena-lb-page') ? 25 : 8; }

  function renderLeaderboardRows(scope, rows) {
    var card = root.querySelector('[data-hw-arena-leaderboard]');
    var pane = card && card.querySelector('[data-hw-arena-lb-pane="' + scope + '"]');
    if (!pane) return;
    var body = pane.querySelector('[data-hw-arena-lb-body]');
    if (!body) {
      body = document.createElement('div');
      body.className = 'wp2-list';
      body.setAttribute('data-hw-arena-lb-body', '');
      pane.innerHTML = '';
      pane.appendChild(body);
    }
    if (!rows || !rows.length) {
      body.innerHTML = scope === 'alltime'
        ? '<div class="hw-arena-empty-state hw-arena-empty-state--compact"><p>All-time rankings appear once writers publish responses.</p></div>'
        : '<p class="meta">Votes will fill this board.</p>';
      return;
    }
    var html = '';
    rows.slice(0, lbLimit(card)).forEach(function (row) {
      var rank = parseInt(row.rank || 0, 10) || 0;
      var rk = 'wp2-rk sm' + (rank > 0 && rank <= 3 ? ' top' : '');
      var votes = row.vote_count || 0;
      var mainHtml = scope === 'alltime'
        ? '<div>' + (row.profile_url ? '<a class="nm" href="' + escapeHtml(row.profile_url) + '">' + escapeHtml(row.display_name || '') + '</a>' : '<span class="nm">' + escapeHtml(row.display_name || '') + '</span>') +
          '<div class="rd">' + String(row.responses || 0) + ((row.responses || 0) === 1 ? ' response' : ' responses') + '</div></div>'
        : '<div><a class="nm" href="' + entryUrl(row.submission_id || 0) + '">' + escapeHtml(row.title || 'Untitled') + '</a><div class="rd">' + escapeHtml(row.display_name || '') + '</div></div>';
      html += '<div class="rw"><span class="' + rk + '">' + String(rank) + '</span>' + mainHtml + '<span class="wp2-lv">' + String(votes) + '<small>votes</small></span></div>';
    });
    body.className = 'wp2-list';
    body.innerHTML = html;
  }

  function renderWeekLeaderboard(rows) { renderLeaderboardRows('week', rows); }
  function renderAlltimeLeaderboard(rows) { renderLeaderboardRows('alltime', rows); }

  function refreshLeaderboard(scope) {
    var card = root.querySelector('[data-hw-arena-leaderboard]');
    if (!card) return;
    scope = scope || 'week';
    var url = cfg.ajaxUrl + '?action=hw_arena_leaderboard&nonce=' + encodeURIComponent(cfg.nonce || '') + '&scope=' + encodeURIComponent(scope);
    if (scope === 'week') url += '&prompt_id=' + encodeURIComponent(card.getAttribute('data-prompt-id') || '0');
    fetch(url, { method: 'GET', credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!(json && json.success && json.data && json.data.rows)) return;
        if (scope === 'alltime') renderAlltimeLeaderboard(json.data.rows);
        else renderWeekLeaderboard(json.data.rows);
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
        b.classList.toggle('on', on);
        b.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      card.querySelectorAll('[data-hw-arena-lb-pane]').forEach(function (pane) {
        var on = pane.getAttribute('data-hw-arena-lb-pane') === tab;
        pane.classList.toggle('is-active', on);
        pane.hidden = !on;
      });
      var podium = root.querySelector('.hw-arena-podium');
      if (podium) podium.hidden = tab !== 'week';
      if (tab === 'alltime') refreshLeaderboard('alltime');
    });
  }

  function syncRail(rail, active, count) {
    if (!rail) return;
    rail.classList.toggle('is-voted', active);
    var up = rail.querySelector('[data-hw-arena-dir="up"]');
    var down = rail.querySelector('[data-hw-arena-dir="down"]');
    if (up) { up.classList.toggle('is-active', active); up.setAttribute('aria-pressed', active ? 'true' : 'false'); }
    if (down) down.disabled = !active;
    var n = rail.querySelector('[data-hw-arena-vote-count]');
    if (n && typeof count !== 'undefined') n.textContent = String(count);
  }

  function bindVotes() {
    root.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-hw-arena-vote]');
      if (!btn) return;
      e.preventDefault();
      if (!cfg.isLoggedIn) { window.location.href = cfg.loginUrl || '/wp-login.php'; return; }
      var rail = btn.closest('[data-hw-arena-rail]');
      var dir = btn.getAttribute('data-hw-arena-dir') || '';
      var wasActive = !!(rail && rail.classList.contains('is-voted'));
      if (rail && ((dir === 'up' && wasActive) || (dir === 'down' && !wasActive))) return;
      var sid = btn.getAttribute('data-hw-arena-vote');
      var buttons = rail ? rail.querySelectorAll('button') : [btn];
      buttons.forEach(function (b) { b.disabled = true; });
      post('hw_arena_vote', { submission_id: sid })
        .then(function (json) {
          if (!(json && json.success)) {
            var errMsg = (json && json.data && json.data.message) || i18n.voteError || 'Could not record vote';
            btn.title = errMsg;
            showToast(errMsg, 'error');
            return;
          }
          var active = !!(json.data && json.data.active);
          var count = json.data && typeof json.data.vote_count !== 'undefined' ? json.data.vote_count : undefined;
          syncRail(rail, active, count);
          root.querySelectorAll('[data-hw-arena-rail]').forEach(function (other) {
            var ob = other.querySelector('[data-hw-arena-vote="' + sid + '"]');
            if (ob && other !== rail) syncRail(other, active, count);
          });
          if (json.data) updateVoteBudget(json.data.votes_used, json.data.votes_budget);
          refreshLeaderboard('week');
          var lbCard = root.querySelector('[data-hw-arena-leaderboard]');
          var alltimePane = lbCard && lbCard.querySelector('[data-hw-arena-lb-pane="alltime"]');
          if (alltimePane && !alltimePane.hidden) refreshLeaderboard('alltime');
        })
        .catch(function () {
          var errMsg = i18n.voteError || 'Could not record vote';
          btn.title = errMsg;
          showToast(errMsg, 'error');
        })
        .finally(function () {
          buttons.forEach(function (b) { b.disabled = false; });
          if (rail) { var d = rail.querySelector('[data-hw-arena-dir="down"]'); if (d) d.disabled = !rail.classList.contains('is-voted'); }
        });
    });
  }

  function openReportModal(sid, triggerBtn) {
    var reasons = Array.isArray(i18n.reportReasons) && i18n.reportReasons.length
      ? i18n.reportReasons
      : ['Spam or self-promotion', 'Harassment or hate speech', 'Plagiarism or copied work', 'Untagged mature content', 'Off-topic response', 'Other'];
    var radios = reasons.map(function (r, idx) {
      return '<label class="wp2-modal__opt"><input type="radio" name="wp2_report_reason" value="' + escapeHtml(r) + '"' + (idx === 0 ? ' checked' : '') + '><span>' + escapeHtml(r) + '</span></label>';
    }).join('');
    openDialog({
      title: i18n.reportTitle || 'Report this entry',
      bodyHtml: '<p class="wp2-modal__desc">' + escapeHtml(i18n.reportPrompt || 'Why are you reporting this entry?') + '</p>' +
        '<div class="wp2-modal__reasons">' + radios + '</div>' +
        '<textarea class="wp2-modal__details" name="wp2_report_details" rows="3" maxlength="200" placeholder="' + escapeHtml(i18n.reportDetailsPlaceholder || 'Optional details for moderators…') + '"></textarea>',
      confirmLabel: i18n.reportSubmit || 'Submit report',
      onConfirm: function (bd, okBtn, close) {
        var checked = bd.querySelector('input[name="wp2_report_reason"]:checked');
        var det = bd.querySelector('[name="wp2_report_details"]');
        var reason = (checked ? checked.value : 'Spam or abuse') + (det && det.value.trim() ? ': ' + det.value.trim() : '');
        okBtn.disabled = true;
        post('hw_arena_report', { submission_id: sid, reason: reason })
          .then(function (json) {
            if (json && json.success) {
              close();
              if (triggerBtn) { triggerBtn.disabled = true; triggerBtn.textContent = i18n.reported || 'Reported'; }
              showToast(i18n.reportSuccess || 'Report sent to moderators. Thank you.', 'ok');
            } else {
              okBtn.disabled = false;
              showToast((json && json.data && json.data.message) || 'Report failed', 'error');
            }
          })
          .catch(function () { okBtn.disabled = false; showToast('Report failed', 'error'); });
      },
    });
  }

  function bindArenaActions() {
    root.addEventListener('click', function (e) {
      var reportBtn = e.target.closest('[data-hw-arena-report]');
      if (reportBtn) {
        e.preventDefault();
        if (!cfg.isLoggedIn) { window.location.href = cfg.loginUrl || '/wp-login.php'; return; }
        openReportModal(reportBtn.getAttribute('data-hw-arena-report') || '0', reportBtn);
        return;
      }
      var withdrawBtn = e.target.closest('[data-hw-arena-withdraw]');
      if (withdrawBtn) {
        e.preventDefault();
        if (!cfg.isLoggedIn) { window.location.href = cfg.loginUrl || '/wp-login.php'; return; }
        var wSid = withdrawBtn.getAttribute('data-hw-arena-withdraw') || '0';
        openDialog({
          title: i18n.withdrawTitle || 'Withdraw your entry?',
          bodyHtml: '<p class="wp2-modal__desc">' + escapeHtml(i18n.withdrawBody || 'Withdrawing removes your entry and its votes from this week’s prompt.') + '</p>',
          confirmLabel: i18n.withdrawConfirm || 'Withdraw entry',
          danger: true,
          onConfirm: function (_bd, okBtn, close) {
            okBtn.disabled = true;
            post('hw_arena_withdraw_submission', { submission_id: wSid })
              .then(function (json) {
                if (json && json.success) {
                  close();
                  showToast(i18n.withdrawn || 'Entry withdrawn.', 'ok');
                  window.location.href = (json.data && json.data.redirect) || cfg.baseUrl || '/writing-arena/';
                } else {
                  okBtn.disabled = false;
                  showToast((json && json.data && json.data.message) || 'Could not withdraw entry.', 'error');
                }
              })
              .catch(function () { okBtn.disabled = false; showToast('Could not withdraw entry.', 'error'); });
          },
        });
        return;
      }
      var expandBtn = e.target.closest('[data-hw-arena-expand]');
      if (expandBtn) {
        e.preventDefault();
        if (!cfg.isLoggedIn) { window.location.href = cfg.loginUrl || '/wp-login.php'; return; }
        var origText = expandBtn.textContent;
        expandBtn.disabled = true;
        expandBtn.textContent = i18n.expandBusy || 'Creating draft serial…';
        post('hw_arena_expand_to_serial', { submission_id: expandBtn.getAttribute('data-hw-arena-expand') || '0' })
          .then(function (json) {
            if (json && json.success && json.data && json.data.redirect) window.location.href = json.data.redirect;
            else {
              expandBtn.disabled = false;
              expandBtn.textContent = origText;
              showToast((json && json.data && json.data.message) || i18n.expandFailed || 'Could not create draft serial.', 'error');
            }
          })
          .catch(function () { expandBtn.disabled = false; expandBtn.textContent = origText; showToast(i18n.expandFailed || 'Could not create draft serial.', 'error'); });
        return;
      }
      var alertBtn = e.target.closest('[data-hw-arena-alerts-toggle]');
      if (alertBtn) {
        e.preventDefault();
        if (!cfg.isLoggedIn) { window.location.href = cfg.loginUrl || '/wp-login.php'; return; }
        var next = alertBtn.getAttribute('aria-pressed') !== 'true';
        alertBtn.disabled = true;
        post('hw_arena_toggle_prompt_alerts', { enabled: next ? '1' : '0' })
          .then(function (json) {
            if (json && json.success && json.data) {
              var on = !!json.data.enabled;
              alertBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
              alertBtn.classList.toggle('is-active', on);
              var lbl = alertBtn.querySelector('[data-hw-arena-alerts-label]');
              if (lbl) lbl.textContent = on ? (i18n.alertsOn || 'Weekly alerts on') : (i18n.alertsOff || 'Notify me each week');
              showToast(json.data.message || (on ? 'Weekly alerts on.' : 'Weekly alerts off.'), 'ok');
            } else {
              showToast((json && json.data && json.data.message) || 'Could not update alerts.', 'error');
            }
          })
          .catch(function () { showToast('Could not update alerts.', 'error'); })
          .finally(function () { alertBtn.disabled = false; });
      }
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
        var ok = (!year || row.getAttribute('data-year') === year) && (!q || (row.getAttribute('data-search') || '').indexOf(q) !== -1);
        row.hidden = !ok;
        if (ok) monthShown += 1;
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
      if (input) { var host = input.closest('[data-hw-arena-archive]'); if (host) applyArchiveFilter(host); }
    });
    root.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-hw-arena-archive-year]');
      if (!btn) return;
      var host = btn.closest('[data-hw-arena-archive]');
      if (!host) return;
      host.querySelectorAll('[data-hw-arena-archive-year]').forEach(function (b) { b.classList.toggle('on', b === btn); });
      applyArchiveFilter(host);
    });
  }

  function normalizePath(path) { return String(path || '').replace(/\/+$/, '') || '/'; }
  function arenaBase() { try { return new URL(cfg.baseUrl || window.location.href, window.location.origin); } catch (e) { return new URL(window.location.href); } }

  function parseArenaState(href) {
    try {
      var u = new URL(href, window.location.origin);
      var base = arenaBase();
      if (u.origin !== base.origin || normalizePath(u.pathname) !== normalizePath(base.pathname)) return null;
      var view = u.searchParams.get('hw_arena_view') || 'hub';
      if (['hub', 'write', 'archive', 'entry', 'leaderboard'].indexOf(view) === -1) view = 'hub';
      return {
        view: view,
        sort: u.searchParams.get('hw_arena_sort') || '',
        page: parseInt(u.searchParams.get('hw_arena_page') || '0', 10) || 0,
        prompt_id: parseInt(u.searchParams.get('hw_arena_prompt') || '0', 10) || 0,
        entry_id: parseInt(u.searchParams.get('hw_arena_entry') || '0', 10) || 0,
        url: u.pathname + u.search,
      };
    } catch (e) { return null; }
  }

  function stateFromLink(link) {
    var state = link ? parseArenaState(link.href) : null;
    if (!state) return null;
    if (link.hasAttribute('data-hw-arena-view')) state.view = link.getAttribute('data-hw-arena-view') || state.view;
    if (link.hasAttribute('data-hw-arena-sort')) state.sort = link.getAttribute('data-hw-arena-sort') || state.sort;
    if (link.hasAttribute('data-hw-arena-page')) state.page = parseInt(link.getAttribute('data-hw-arena-page') || '0', 10) || state.page;
    if (link.hasAttribute('data-hw-arena-prompt')) state.prompt_id = parseInt(link.getAttribute('data-hw-arena-prompt') || '0', 10) || state.prompt_id;
    if (link.hasAttribute('data-hw-arena-entry')) state.entry_id = parseInt(link.getAttribute('data-hw-arena-entry') || '0', 10) || state.entry_id;
    return state;
  }

  function updateTabs(view) {
    var tabView = view === 'entry' ? 'hub' : view;
    root.querySelectorAll('.hw-arena__tab').forEach(function (tab) {
      var on = (tab.getAttribute('data-hw-arena-view') || '') === tabView;
      tab.classList.toggle('is-active', on);
      tab.classList.toggle('on', on);
      if (on) tab.setAttribute('aria-current', 'page'); else tab.removeAttribute('aria-current');
    });
    root.setAttribute('data-view', view);
  }

  function activateInlineScripts(host) {
    if (!host) return;
    host.querySelectorAll('script').forEach(function (old) {
      var s = document.createElement('script');
      Array.prototype.forEach.call(old.attributes || [], function (attr) { s.setAttribute(attr.name, attr.value); });
      s.text = old.textContent || '';
      old.parentNode.replaceChild(s, old);
    });
  }

  var navToken = 0;
  var lbPoll = null;
  function stopLbPoll() { if (lbPoll) { clearInterval(lbPoll); lbPoll = null; } }
  function startLbPoll() {
    stopLbPoll();
    if (root.querySelector('[data-hw-arena-leaderboard]')) lbPoll = setInterval(function () { refreshLeaderboard('week'); }, 45000);
  }
  function mountPanel() { bindWrite(); bindLeaderboardTabs(); startLbPoll(); }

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
    if (!panel) { window.location.href = state.url || cfg.baseUrl || '/writing-arena/'; return Promise.resolve(); }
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
        if (!(json && json.success && json.data && typeof json.data.html === 'string')) throw new Error('nav');
        stopLbPoll();
        ensureEntryStyles(json.data.view || state.view);
        panel.innerHTML = json.data.html;
        activateInlineScripts(panel);
        updateTabs(json.data.view || state.view);
        mountPanel();
        if (!opts.replace && !opts.skipHistory && (json.data.url || state.url)) window.history.pushState({ hwArena: true, state: state }, '', json.data.url || state.url);
        else if (opts.replace && json.data.url) window.history.replaceState({ hwArena: true, state: state }, '', json.data.url);
        try { panel.focus({ preventScroll: true }); } catch (e) {}
        if (opts.preserveScrollY) {
          var y = typeof opts.scrollY === 'number' ? opts.scrollY : 0;
          var restore = function () { window.scrollTo(0, y); };
          restore();
          if (typeof window.requestAnimationFrame === 'function') window.requestAnimationFrame(function () { restore(); window.requestAnimationFrame(restore); });
        } else if (opts.scrollTop !== false) {
          var hero = root.querySelector('.wp2-head, .hw-arena__hero');
          if (hero && typeof hero.scrollIntoView === 'function') hero.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      })
      .catch(function () {
        if (token !== navToken) return;
        if (state.url) { window.location.href = state.url; return; }
        panel.textContent = i18n.navError || 'Could not load that section. Try again.';
      })
      .finally(function () {
        if (token !== navToken) return;
        panel.classList.remove('is-loading');
        panel.removeAttribute('aria-busy');
      });
  }

  function bindSoftNav() {
    root.addEventListener('click', function (e) {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      var link = e.target.closest('a[href]');
      if (!link || !root.contains(link)) return;
      if ((link.target && link.target !== '_self') || link.hasAttribute('download')) return;
      var state = link.hasAttribute('data-hw-arena-nav') ? stateFromLink(link) : parseArenaState(link.href);
      if (!state) return;
      e.preventDefault();
      if (link.hasAttribute('data-hw-arena-nav')) navigateArena(state, { scrollTop: false, preserveScrollY: true, scrollY: window.scrollY || window.pageYOffset || 0 });
      else navigateArena(state, { scrollTop: state.view !== 'hub' || !!state.page || !!state.prompt_id || !!state.entry_id });
    });
    window.addEventListener('popstate', function () {
      var state = parseArenaState(window.location.href);
      if (state) navigateArena(state, { skipHistory: true, scrollTop: false });
    });
  }

  bindSoftNav();
  bindVotes();
  bindArenaActions();
  bindArchive();
  mountPanel();

  if (!window.history.state || !window.history.state.hwArena) {
    try { window.history.replaceState({ hwArena: true, state: parseArenaState(window.location.href) }, '', window.location.href); } catch (e) {}
  }
})();
