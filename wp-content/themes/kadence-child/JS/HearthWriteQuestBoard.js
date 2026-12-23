(function () {
  'use strict';

  function cfg() {
    return window.HWQuestBoard || {};
  }

  function notify(message, tone) {
    if (typeof window.hwToast === 'function') {
      window.hwToast(message, { tone: tone || 'err' });
      return;
    }
    window.alert(message);
  }

  function confirmAction(message, opts) {
    if (typeof window.hwConfirm === 'function') {
      return window.hwConfirm(message, opts || {});
    }
    return Promise.resolve(window.confirm(message));
  }

  function onReady(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  function emberAmountHtml(amount) {
    var c = cfg();
    var n = Math.max(0, parseInt(amount, 10) || 0);
    var unit = (c.i18n && c.i18n.embers) || 'Embers';
    var icon = (c.icons && c.icons.fire) || '';
    return '<span class="hw-qb__ember-amt">'
      + '<span class="hw-qb__ember-amt-icon" aria-hidden="true">' + icon + '</span>'
      + '<strong class="hw-qb__ember-amt-num">' + n + '</strong>'
      + '<span class="hw-qb__ember-amt-unit">' + unit + '</span>'
      + '</span>';
  }

  function sortValue(card, key) {
    var raw = card.getAttribute(key) || '0';
    var n = parseInt(raw, 10);
    return isFinite(n) ? n : 0;
  }

  function compareCards(a, b, mode) {
    var oa = sortValue(a, 'data-official');
    var ob = sortValue(b, 'data-official');
    var ca = sortValue(a, 'data-created');
    var cb = sortValue(b, 'data-created');
    var ra = sortValue(a, 'data-reward-pool');
    var rb = sortValue(b, 'data-reward-pool');
    var pa = sortValue(a, 'data-poster-rep');
    var pb = sortValue(b, 'data-poster-rep');
    var titleA = (a.getAttribute('data-title') || '');
    var titleB = (b.getAttribute('data-title') || '');

    if (mode === 'oldest') {
      if (oa !== ob) return ob - oa;
      if (ca !== cb) return ca - cb;
      return titleA < titleB ? -1 : (titleA > titleB ? 1 : 0);
    }
    if (mode === 'reward_high') {
      if (ra !== rb) return rb - ra;
      if (ca !== cb) return cb - ca;
      return titleA < titleB ? -1 : (titleA > titleB ? 1 : 0);
    }
    if (mode === 'reward_low') {
      if (ra !== rb) return ra - rb;
      if (ca !== cb) return cb - ca;
      return titleA < titleB ? -1 : (titleA > titleB ? 1 : 0);
    }
    if (mode === 'rep_high') {
      if (pa !== pb) return pb - pa;
      if (ca !== cb) return cb - ca;
      return titleA < titleB ? -1 : (titleA > titleB ? 1 : 0);
    }
    // newest (default): official first, then newest peer posts
    if (oa !== ob) return ob - oa;
    if (ca !== cb) return cb - ca;
    return titleA < titleB ? -1 : (titleA > titleB ? 1 : 0);
  }

  function applyFilters(root) {
    var active = root.querySelector('.jb-cp.is-active, .lib-tab.is-active, .hw-qb__chip.is-active');
    var filterVal = active ? active.getAttribute('data-hw-qb-filter') || 'all' : 'all';
    var sampleBtn = root.querySelector('[data-hw-qb-sample-toggle]');
    var sampleOnly = sampleBtn && sampleBtn.getAttribute('aria-pressed') === 'true';
    var qEl = root.querySelector('[data-hw-qb-search]');
    var q = qEl ? (qEl.value || '').toLowerCase().trim() : '';
    var sortEl = root.querySelector('[data-hw-qb-sort]');
    var mode = sortEl ? (sortEl.value || 'newest') : 'newest';
    var grid = root.querySelector('[data-hw-qb-grid]');
    var cards = Array.prototype.slice.call(root.querySelectorAll('[data-hw-qb-card]'));
    var expanded = root.getAttribute('data-hw-qb-expanded') === '1';

    var visible = 0;
    cards.forEach(function (card) {
      var cg = card.getAttribute('data-group') || '';
      var ct = card.getAttribute('data-taxonomy') || '';
      var hs = card.getAttribute('data-has-sample') === '1';
      var title = card.getAttribute('data-title') || '';
      var catOk = filterVal === 'all' || cg === filterVal || ct === filterVal;
      var sampleOk = !sampleOnly || hs;
      var qOk = !q || title.indexOf(q) !== -1;
      var show = catOk && sampleOk && qOk;
      card.classList.toggle('is-hidden', !show);
      if (show) visible += 1;
    });

    if (grid && cards.length) {
      cards.sort(function (a, b) { return compareCards(a, b, mode); });
      cards.forEach(function (card) { grid.appendChild(card); });
    }

    var shown = 0;
    var more = 0;
    cards.forEach(function (card) {
      if (card.classList.contains('is-hidden')) {
        card.classList.remove('is-more');
        return;
      }
      shown += 1;
      var extra = !expanded && shown > 10;
      card.classList.toggle('is-more', extra);
      if (extra) more += 1;
    });

    var moreBtn = root.querySelector('[data-hw-qb-more]');
    if (moreBtn) {
      moreBtn.hidden = more === 0;
      if (more > 0) moreBtn.textContent = 'Show ' + more + ' more';
    }

    var empty = root.querySelector('[data-hw-qb-empty]');
    if (empty) {
      empty.hidden = visible > 0;
    }
  }

  function postAjax(action, fields) {
    var c = cfg();
    var body = new FormData();
    body.append('action', action);
    body.append('nonce', c.nonce || '');
    Object.keys(fields || {}).forEach(function (k) {
      body.append(k, fields[k]);
    });
    return fetch(c.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
      .then(function (r) { return r.json(); });
  }

  function claim(btn) {
    var c = cfg();
    if (!c.loggedIn) {
      if (c.loginUrl) window.location.href = c.loginUrl;
      return;
    }
    var key = btn.getAttribute('data-calling-key');
    var peerId = btn.getAttribute('data-calling-id');
    if ((!key && !peerId) || !c.ajaxUrl) return;

    btn.disabled = true;
    var fields = peerId
      ? { calling_id: peerId }
      : { calling_key: key };
    var action = peerId ? 'hw_calling_claim_peer' : 'hw_calling_claim';

    postAjax(action, fields)
      .then(function (json) {
        if (!json || !json.success) {
          var msg = (json && json.data && json.data.message)
            || (c.i18n && c.i18n.error)
            || 'Error';
          notify(msg);
          btn.disabled = false;
          return;
        }
        var redirect = (json.data && json.data.redirect) || '';
        if (redirect) {
          window.location.href = redirect;
          return;
        }
        if (key && c.boardUrl) {
          window.location.href = c.boardUrl + (c.boardUrl.indexOf('?') >= 0 ? '&' : '?') + 'calling=' + encodeURIComponent(key);
          return;
        }
        window.location.reload();
      })
      .catch(function () {
        notify((c.i18n && c.i18n.error) || 'Error');
        btn.disabled = false;
      });
  }

  function updateEscrowPreview(form) {
    if (!form) return;
    var rewardEl = form.querySelector('[data-hw-qb-escrow-reward]');
    var slotsEl = form.querySelector('[data-hw-qb-escrow-slots]');
    var poolEl = form.querySelector('[data-hw-qb-escrow-pool]');
    var feeEl = form.querySelector('[data-hw-qb-escrow-fee]');
    var totalEl = form.querySelector('[data-hw-qb-escrow-total]');
    var errEl = form.querySelector('[data-hw-qb-escrow-error]');
    var submit = form.querySelector('[data-hw-qb-post-submit]');
    var fee = parseInt(form.getAttribute('data-listing-fee') || '0', 10) || 0;
    var min = parseInt(form.getAttribute('data-stake-min') || '0', 10) || 0;
    var max = parseInt(form.getAttribute('data-stake-max') || '0', 10) || 0;
    var daily = parseInt(form.getAttribute('data-budget-daily') || '0', 10) || 0;
    var weekly = parseInt(form.getAttribute('data-budget-weekly') || '0', 10) || 0;
    var balance = parseInt(form.getAttribute('data-balance') || '0', 10) || 0;
    var unit = (cfg().i18n && cfg().i18n.embers) || 'Embers';

    var reward = rewardEl ? parseInt(rewardEl.value || '0', 10) : 0;
    var slots = slotsEl ? parseInt(slotsEl.value || '0', 10) : 0;
    if (!isFinite(reward)) reward = 0;
    if (!isFinite(slots)) slots = 0;

    var pool = Math.max(0, reward) * Math.max(0, slots);
    var total = pool + fee;
    if (poolEl) poolEl.innerHTML = emberAmountHtml(pool);
    if (feeEl) feeEl.innerHTML = emberAmountHtml(fee);
    if (totalEl) totalEl.innerHTML = emberAmountHtml(total);

    var errors = [];
    if (reward < min || reward > max) {
      errors.push('Reward must be between ' + min + ' and ' + max + ' ' + unit + '.');
    }
    if (slots < 1 || slots > 10) {
      errors.push('Slots must be between 1 and 10.');
    }
    if (total > balance) {
      errors.push('Not enough ' + unit + ' in your wallet.');
    }
    if (pool > daily) {
      errors.push('Exceeds remaining daily poster budget.');
    }
    if (pool > weekly) {
      errors.push('Exceeds remaining weekly poster budget.');
    }

    var story = form.querySelector('[name="story_id"]');
    var template = form.querySelector('[name="template_key"]');
    var title = form.querySelector('[name="title"]');
    var brief = form.querySelector('[name="brief"]');
    var filled = story && story.value && template && template.value
      && title && (title.value || '').trim()
      && brief && (brief.value || '').trim();

    if (errEl) {
      if (errors.length) {
        errEl.textContent = errors[0];
        errEl.classList.remove('is-hidden');
      } else {
        errEl.textContent = '';
        errEl.classList.add('is-hidden');
      }
    }
    if (submit) {
      submit.disabled = !filled || errors.length > 0 || !pool;
    }
  }

  function bindTemplateHint(form) {
    var templates = cfg().peerTemplates || {};
    var hiddenInput = form.querySelector('[data-hw-qb-template-input]');
    var select = form.querySelector('select[name="template_key"]');
    var hint = form.querySelector('[data-hw-qb-template-hint]');
    var scopeIn = form.querySelector('[data-hw-qb-scope-input]');
    var turnaroundIn = form.querySelector('[data-hw-qb-turnaround]');
    var revisionsIn = form.querySelector('[data-hw-qb-revisions]');
    var sampleHeading = form.querySelector('[data-hw-qb-sample-heading]');
    var sampleText = form.querySelector('[data-hw-qb-sample-text]');
    var delivIn = form.querySelector('[data-hw-qb-deliverables]');
    var questIn = form.querySelector('[data-hw-qb-questions]');
    var noAiIn = form.querySelector('[data-hw-qb-no-ai]');
    var confIn = form.querySelector('[data-hw-qb-confidential]');
    var commIn = form.querySelector('[data-hw-qb-commercial]');
    var cards = form.querySelectorAll('[data-hw-qb-tpl-pick]');

    function applyTemplate(key, overwriteFields) {
      var tpl = templates[key];
      if (!tpl) return;
      if (hiddenInput) hiddenInput.value = key;
      if (hint) hint.textContent = tpl.brief_hint || '';
      if (scopeIn && tpl.scope_placeholder) scopeIn.placeholder = tpl.scope_placeholder;
      if (sampleHeading && tpl.sample_label) sampleHeading.textContent = tpl.sample_label;
      if (sampleText && tpl.sample_placeholder) sampleText.placeholder = tpl.sample_placeholder;
      if (overwriteFields) {
        if (turnaroundIn && tpl.default_turnaround) turnaroundIn.value = String(tpl.default_turnaround);
        if (revisionsIn && typeof tpl.default_revisions === 'string') revisionsIn.value = tpl.default_revisions;
        if (delivIn && Array.isArray(tpl.default_deliverables)) delivIn.value = tpl.default_deliverables.join('\n');
        if (questIn && Array.isArray(tpl.default_questions)) questIn.value = tpl.default_questions.join('\n');
        if (noAiIn) noAiIn.checked = !!tpl.default_no_ai;
        if (confIn) confIn.checked = !!tpl.default_confidential;
        if (commIn) commIn.checked = !!tpl.default_commercial;
      }
      cards.forEach(function (c) {
        var on = c.getAttribute('data-hw-qb-tpl-pick') === key;
        c.classList.toggle('is-selected', on);
        c.setAttribute('aria-checked', on ? 'true' : 'false');
      });
      updateEscrowPreview(form);
    }

    if (cards.length) {
      cards.forEach(function (btn) {
        btn.addEventListener('click', function () {
          var key = btn.getAttribute('data-hw-qb-tpl-pick') || '';
          applyTemplate(key, true);
        });
      });
      var initial = hiddenInput ? hiddenInput.value : '';
      if (initial) applyTemplate(initial, false);
    } else if (select && hint) {
      select.addEventListener('change', function () { applyTemplate(select.value || '', false); });
      applyTemplate(select.value || '', false);
    }

    var pullBtn = form.querySelector('[data-hw-qb-pull-sample]');
    if (pullBtn) {
      pullBtn.addEventListener('click', function () {
        var storySel = form.querySelector('[data-hw-qb-story-select]');
        var storyId = storySel ? storySel.value : '';
        if (!storyId) {
          notify('Select a linked story first.');
          return;
        }
        pullBtn.disabled = true;
        var prevLabel = pullBtn.textContent;
        pullBtn.textContent = 'Loading…';
        postAjax('hw_calling_story_sample', { story_id: storyId })
          .then(function (json) {
            if (!json || !json.success || !json.data) {
              notify((json && json.data && json.data.message) || 'Could not pull excerpt.');
              return;
            }
            var titleIn = form.querySelector('[data-hw-qb-sample-title]');
            if (titleIn && json.data.sample_title) titleIn.value = json.data.sample_title;
            if (sampleText && json.data.sample_text) sampleText.value = json.data.sample_text;
            notify('Pulled opening excerpt from your story.', 'ok');
          })
          .catch(function () {
            notify('Could not pull excerpt.');
          })
          .finally(function () {
            pullBtn.disabled = false;
            pullBtn.textContent = prevLabel;
          });
      });
    }
  }

  function postCalling(form) {
    var c = cfg();
    if (!c.loggedIn || !c.ajaxUrl) return;
    updateEscrowPreview(form);
    var submit = form.querySelector('[type="submit"]');
    if (submit && submit.disabled) return;
    if (submit) {
      submit.disabled = true;
      submit.textContent = (c.i18n && c.i18n.posting) || 'Posting…';
    }
    var body = new FormData(form);
    body.append('action', 'hw_calling_post_peer');
    body.append('nonce', c.nonce || '');

    fetch(c.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!json || !json.success) {
          var msg = (json && json.data && json.data.message)
            || (c.i18n && c.i18n.error)
            || 'Error';
          notify(msg);
          if (submit) {
            submit.disabled = false;
            submit.textContent = (c.i18n && c.i18n.postCalling) || 'Post a job';
          }
          return;
        }
        var redirect = (json.data && json.data.redirect) || c.mineUrl || '';
        if (redirect) {
          window.location.href = redirect;
          return;
        }
        window.location.reload();
      })
      .catch(function () {
        notify((c.i18n && c.i18n.error) || 'Error');
        if (submit) {
          submit.disabled = false;
          submit.textContent = (c.i18n && c.i18n.postCalling) || 'Post a job';
        }
      });
  }

  function submitEvidence(form) {
    var c = cfg();
    var claimId = form.getAttribute('data-claim-id');
    var ta = form.querySelector('textarea[name="evidence"]');
    if (!claimId || !ta) return;
    var btn = form.querySelector('[type="submit"]');
    if (btn) btn.disabled = true;
    postAjax('hw_calling_submit_peer', {
      claim_id: claimId,
      evidence: ta.value || ''
    }).then(function (json) {
      if (!json || !json.success) {
        notify((json && json.data && json.data.message) || 'Submit failed');
        if (btn) btn.disabled = false;
        return;
      }
      window.location.reload();
    }).catch(function () {
      notify('Network error');
      if (btn) btn.disabled = false;
    });
  }

  function acceptClaim(btn) {
    var claimId = btn.getAttribute('data-claim-id');
    if (!claimId) return;
    btn.disabled = true;
    postAjax('hw_calling_accept_peer', { claim_id: claimId }).then(function (json) {
      if (!json || !json.success) {
        notify((json && json.data && json.data.message) || 'Accept failed');
        btn.disabled = false;
        return;
      }
      window.location.reload();
    }).catch(function () {
      notify('Network error');
      btn.disabled = false;
    });
  }

  function rejectClaim(btn) {
    var claimId = btn.getAttribute('data-claim-id');
    if (!claimId) return;
    var root = btn.closest('.jd-row, .hw-qb__mine-card') || document;
    var sel = root.querySelector('[data-hw-qb-reject-reason][data-claim-id="' + claimId + '"]')
      || root.querySelector('[data-hw-qb-reject-reason]');
    var reason = sel ? sel.value : 'below_min_length';
    btn.disabled = true;
    postAjax('hw_calling_reject_peer', { claim_id: claimId, reason: reason }).then(function (json) {
      if (!json || !json.success) {
        notify((json && json.data && json.data.message) || 'Reject failed');
        btn.disabled = false;
        return;
      }
      window.location.reload();
    }).catch(function () {
      notify('Network error');
      btn.disabled = false;
    });
  }

  function cancelPeer(btn) {
    var callingId = btn.getAttribute('data-calling-id');
    if (!callingId) return;
    confirmAction('Cancel this job? Unused Embers will be refunded. Active claims still settle.', {
      title: 'Cancel job',
      confirmLabel: 'Cancel job',
      cancelLabel: 'Keep job',
      danger: true,
    }).then(function (ok) {
      if (!ok) return;
      btn.disabled = true;
      postAjax('hw_calling_cancel_peer', { calling_id: callingId }).then(function (json) {
        if (!json || !json.success) {
          notify((json && json.data && json.data.message) || 'Cancel failed');
          btn.disabled = false;
          return;
        }
        window.location.reload();
      }).catch(function () {
        notify('Network error');
        btn.disabled = false;
      });
    });
  }

  function openDispute(btn) {
    var claimId = btn.getAttribute('data-claim-id');
    if (!claimId) return;
    var reason = window.prompt('Dispute reason (unfair_reject, non_payment, abuse, other):', 'unfair_reject');
    if (reason === null) return;
    reason = (reason || 'other').trim() || 'other';
    var notes = window.prompt('Optional notes for moderators:', '') || '';
    btn.disabled = true;
    postAjax('hw_calling_open_dispute', {
      claim_id: claimId,
      reason: reason,
      notes: notes
    }).then(function (json) {
      if (!json || !json.success) {
        notify((json && json.data && json.data.message) || 'Could not open dispute');
        btn.disabled = false;
        return;
      }
      notify((json.data && json.data.message) || 'Dispute opened.', 'ok');
      window.location.reload();
    }).catch(function () {
      notify('Network error');
      btn.disabled = false;
    });
  }

  function storyNonce() {
    var c = cfg();
    if (c.storyNonce) return c.storyNonce;
    if (window.HearthwriteCore && window.HearthwriteCore.nonce) return window.HearthwriteCore.nonce;
    return '';
  }

  function reportJob(btn) {
    var c = cfg();
    var ref = btn.getAttribute('data-content-ref') || '';
    if (!ref) return;
    if (!c.loggedIn) {
      if (c.loginUrl) window.location.href = c.loginUrl;
      return;
    }
    var reason = window.prompt('Report reason:', 'other');
    if (reason === null || !(reason || '').trim()) return;
    var body = new FormData();
    body.append('action', 'hw_moderation_report');
    body.append('nonce', storyNonce());
    body.append('content_type', 'calling');
    body.append('content_ref', ref);
    body.append('reason', reason.trim());
    var subject = btn.getAttribute('data-subject-user') || '';
    if (subject && subject !== '0') body.append('subject_user_id', subject);
    btn.disabled = true;
    fetch(c.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        btn.disabled = false;
        if (!json || !json.success) {
          notify((json && json.data && json.data.message) || 'Could not file report');
          return;
        }
        notify('Report filed.', 'ok');
      })
      .catch(function () {
        btn.disabled = false;
        notify('Network error');
      });
  }

  function toggleFollow(btn) {
    var c = cfg();
    var userId = btn.getAttribute('data-user-id') || '';
    if (!userId) return;
    if (!c.loggedIn) {
      if (c.loginUrl) window.location.href = c.loginUrl;
      return;
    }
    btn.disabled = true;
    var body = new FormData();
    body.append('action', 'hw_social_follow_toggle');
    body.append('nonce', storyNonce());
    body.append('user_id', userId);
    fetch(c.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        btn.disabled = false;
        if (!json || !json.success) {
          notify((json && json.data && json.data.message) || 'Could not follow');
          return;
        }
        var on = json.data && json.data.following;
        btn.textContent = on ? 'Following' : 'Follow';
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
      })
      .catch(function () {
        btn.disabled = false;
        notify('Network error');
      });
  }

  onReady(function () {
    var root = document.querySelector('[data-hw-qb]');
    if (!root) return;

    var tonight = root.querySelector('.jc-hero.jd5');
    var openJobs = root.querySelector('[data-hw-qb-grid]');
    if (tonight && openJobs) {
      var openSection = openJobs.closest('.lib-slab');
      var phone = window.matchMedia('(max-width: 720px), (max-height: 500px) and (max-width: 960px) and (hover: none)');
      function placeJobs() {
        if (phone.matches) tonight.before(openSection);
        else tonight.after(openSection);
      }
      phone.addEventListener('change', placeJobs);
      placeJobs();
    }

    root.querySelectorAll('[data-hw-qb-filter]').forEach(function (chip) {
      chip.addEventListener('click', function () {
        root.querySelectorAll('[data-hw-qb-filter]').forEach(function (el) {
          el.classList.remove('is-active', 'on');
          el.setAttribute('aria-selected', 'false');
        });
        chip.classList.add('is-active', 'on');
        chip.setAttribute('aria-selected', 'true');
        root.removeAttribute('data-hw-qb-expanded');
        applyFilters(root);
      });
    });

    var moreBtn = root.querySelector('[data-hw-qb-more]');
    if (moreBtn) {
      moreBtn.addEventListener('click', function () {
        root.setAttribute('data-hw-qb-expanded', '1');
        applyFilters(root);
      });
    }

    var search = root.querySelector('[data-hw-qb-search]');
    if (search) {
      search.addEventListener('input', function () { applyFilters(root); });
    }

    var sort = root.querySelector('[data-hw-qb-sort]');
    if (sort) {
      sort.addEventListener('change', function () { applyFilters(root); });
    }

    var sampleToggle = root.querySelector('[data-hw-qb-sample-toggle]');
    if (sampleToggle) {
      sampleToggle.addEventListener('click', function () {
        var next = sampleToggle.getAttribute('aria-pressed') !== 'true';
        sampleToggle.setAttribute('aria-pressed', next ? 'true' : 'false');
        sampleToggle.classList.toggle('on', next);
        applyFilters(root);
      });
    }

    var expandSample = root.querySelector('[data-hw-qb-sample-expand]');
    if (expandSample) {
      expandSample.addEventListener('click', function () {
        var box = root.querySelector('[data-hw-qb-sample-box]');
        if (!box) return;
        var expanded = box.classList.toggle('is-expanded');
        box.classList.toggle('is-clamped', !expanded);
        expandSample.textContent = expanded ? 'Collapse sample' : 'Expand full sample';
      });
    }

    applyFilters(root);

    root.addEventListener('click', function (e) {
      var claimBtn = e.target.closest('[data-hw-qb-claim], [data-hw-qb-claim-peer]');
      if (claimBtn && root.contains(claimBtn)) {
        e.preventDefault();
        claim(claimBtn);
        return;
      }
      var acceptBtn = e.target.closest('[data-hw-qb-accept-peer]');
      if (acceptBtn && root.contains(acceptBtn)) {
        e.preventDefault();
        acceptClaim(acceptBtn);
        return;
      }
      var rejectBtn = e.target.closest('[data-hw-qb-reject-peer]');
      if (rejectBtn && root.contains(rejectBtn)) {
        e.preventDefault();
        rejectClaim(rejectBtn);
        return;
      }
      var cancelBtn = e.target.closest('[data-hw-qb-cancel-peer]');
      if (cancelBtn && root.contains(cancelBtn)) {
        e.preventDefault();
        cancelPeer(cancelBtn);
        return;
      }
      var disputeBtn = e.target.closest('[data-hw-qb-open-dispute]');
      if (disputeBtn && root.contains(disputeBtn)) {
        e.preventDefault();
        openDispute(disputeBtn);
        return;
      }
      var reportBtn = e.target.closest('[data-hw-qb-report]');
      if (reportBtn && root.contains(reportBtn)) {
        e.preventDefault();
        reportJob(reportBtn);
        return;
      }
      var followBtn = e.target.closest('[data-hw-qb-follow]');
      if (followBtn && root.contains(followBtn)) {
        e.preventDefault();
        toggleFollow(followBtn);
      }
    });

    var postForm = root.querySelector('[data-hw-qb-post-form]');
    if (postForm) {
      bindTemplateHint(postForm);
      postForm.addEventListener('input', function () { updateEscrowPreview(postForm); });
      postForm.addEventListener('change', function () { updateEscrowPreview(postForm); });
      postForm.addEventListener('submit', function (e) {
        e.preventDefault();
        postCalling(postForm);
      });
      updateEscrowPreview(postForm);
    }

    root.querySelectorAll('[data-hw-qb-submit-form]').forEach(function (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        submitEvidence(form);
      });
    });

    var mineTabs = root.querySelector('[data-hw-qb-mine-tabs]');
    if (mineTabs) {
      mineTabs.querySelectorAll('[data-hw-qb-mine-tab]').forEach(function (tab) {
        tab.addEventListener('click', function () {
          var id = tab.getAttribute('data-hw-qb-mine-tab') || '';
          mineTabs.querySelectorAll('[data-hw-qb-mine-tab]').forEach(function (el) {
            var on = el === tab;
            el.classList.toggle('is-active', on);
            el.setAttribute('aria-selected', on ? 'true' : 'false');
          });
          root.querySelectorAll('[data-hw-qb-mine-panel]').forEach(function (panel) {
            var match = panel.getAttribute('data-hw-qb-mine-panel') === id;
            panel.classList.toggle('is-active', match);
            if (match) {
              panel.removeAttribute('hidden');
            } else {
              panel.setAttribute('hidden', 'hidden');
            }
          });
        });
      });
    }
  });
})();
