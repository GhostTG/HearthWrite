(function () {
  'use strict';

  var cfg = window.hwProgressionRuntime || null;
  if (!cfg || !cfg.uid) return;

  var ajaxUrl = cfg.ajaxUrl || '/wp-admin/admin-ajax.php';
  var restBase = cfg.restBase || '/wp-json/hw/v1/progression';
  var nonce = cfg.nonce || '';
  var restNonce = cfg.restNonce || '';
  var quietMode = !!cfg.quietMode;
  var profileUrl = cfg.profileUrl || '/profile/';

  /* ------------------------------------------------------------
   * 1. Once-per-day POST daily visit Wisp beacon (zero GET writes)
   * ---------------------------------------------------------- */
  (function sendDailyVisitBeacon() {
    if (!cfg.dailyVisitEnabled || !cfg.dailyVisitDay) return;
    var lsKey = 'hw:dailyVisit:' + String(cfg.uid) + ':' + String(cfg.dailyVisitDay);
    try {
      if (window.localStorage.getItem(lsKey) === '1') return;
      window.localStorage.setItem(lsKey, '1');
    } catch (e) {
      /* continue with server-idempotent POST */
    }
    var fd = new FormData();
    fd.append('action', 'hw_progression_daily_visit');
    fd.append('nonce', nonce);
    fetch(ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: fd,
      keepalive: true
    }).catch(function () {
      try {
        window.localStorage.removeItem(lsKey);
      } catch (e) {}
    });
  })();

  /* ------------------------------------------------------------
   * 2. Global sequential badge & rank-up celebration toast loop
   * ---------------------------------------------------------- */
  var seenKeys = {};
  var queue = [];
  var showing = false;
  var stackEl = null;

  function ensureStack() {
    if (stackEl && document.body.contains(stackEl)) return stackEl;
    stackEl = document.createElement('div');
    stackEl.className = 'hw-prog-toast-stack';
    stackEl.setAttribute('aria-live', 'polite');
    stackEl.setAttribute('aria-atomic', 'false');
    document.body.appendChild(stackEl);
    return stackEl;
  }

  function ackKeys(keys) {
    if (!keys || !keys.length) return;
    var fd = new FormData();
    fd.append('action', 'hw_progression_ack_unlocks');
    fd.append('nonce', nonce);
    fd.append('keys', JSON.stringify(keys));
    fetch(ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: fd,
      keepalive: true
    }).catch(function () {});
  }

  function renderNextToast() {
    if (quietMode || showing || !queue.length) return;
    showing = true;
    var item = queue.shift();
    var stack = ensureStack();

    var card = document.createElement('div');
    card.className = 'hw-prog-toast hw-prog-toast--' + (item.track === 'author' ? 'author' : 'reader');
    if (item.type === 'rank_up') {
      card.classList.add('hw-prog-toast--rank');
    }
    card.setAttribute('role', 'status');

    var icon = document.createElement('span');
    icon.className = 'hw-prog-toast__emblem';
    icon.setAttribute('aria-hidden', 'true');
    icon.textContent = item.type === 'rank_up' ? '✦' : '★';

    var body = document.createElement('div');
    body.className = 'hw-prog-toast__body';

    var kicker = document.createElement('div');
    kicker.className = 'hw-prog-toast__kicker';
    kicker.textContent = item.type === 'rank_up'
      ? ((item.track_label || 'Path') + ' · Rank Up')
      : ((item.track_label || 'Path') + ' · Badge Unlocked');

    var title = document.createElement('div');
    title.className = 'hw-prog-toast__title';
    title.textContent = item.title || 'Milestone unlocked';

    var meta = document.createElement('div');
    meta.className = 'hw-prog-toast__meta';
    if (item.metal) {
      var pill = document.createElement('span');
      pill.className = 'hw-prog-toast__pill';
      pill.textContent = item.metal;
      meta.appendChild(pill);
    }
    var link = document.createElement('a');
    link.className = 'hw-prog-toast__link';
    link.href = profileUrl;
    link.textContent = 'View on Profile';
    meta.appendChild(link);

    body.appendChild(kicker);
    body.appendChild(title);
    body.appendChild(meta);

    var closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'hw-prog-toast__close';
    closeBtn.setAttribute('aria-label', 'Dismiss celebration');
    closeBtn.textContent = '×';

    card.appendChild(icon);
    card.appendChild(body);
    card.appendChild(closeBtn);
    stack.appendChild(card);

    window.requestAnimationFrame(function () {
      card.classList.add('is-visible');
    });

    if (item.key) {
      ackKeys([item.key]);
    }

    var closed = false;
    var timer = null;
    function dismiss() {
      if (closed) return;
      closed = true;
      if (timer) window.clearTimeout(timer);
      card.classList.remove('is-visible');
      window.setTimeout(function () {
        if (card.parentNode) card.parentNode.removeChild(card);
        showing = false;
        renderNextToast();
      }, 220);
    }

    closeBtn.addEventListener('click', dismiss);
    timer = window.setTimeout(dismiss, 4800);
  }

  function enqueue(items) {
    if (quietMode || !Array.isArray(items) || !items.length) return;
    items.forEach(function (item) {
      if (!item || !item.title) return;
      var k = item.key || ((item.type || 'badge') + ':' + (item.family || '') + ':' + String(item.tier || 0));
      if (seenKeys[k]) return;
      seenKeys[k] = true;
      item.key = k;
      queue.push(item);
    });
    renderNextToast();
  }

  var pollTimer = null;
  function checkPendingNow() {
    if (quietMode) return;
    var headers = {};
    if (restNonce) headers['X-WP-Nonce'] = restNonce;
    fetch(restBase + '/pending', {
      method: 'GET',
      credentials: 'same-origin',
      headers: headers
    })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (data) {
        if (data && !data.quiet_mode && Array.isArray(data.pending) && data.pending.length) {
          enqueue(data.pending);
        }
      })
      .catch(function () {});
  }

  function scheduleCheck() {
    if (quietMode) return;
    if (pollTimer) window.clearTimeout(pollTimer);
    pollTimer = window.setTimeout(checkPendingNow, 480);
  }

  window.hwProgressionCelebration = {
    enqueue: enqueue,
    checkNow: checkPendingNow
  };

  if (!quietMode && Array.isArray(cfg.pending) && cfg.pending.length) {
    enqueue(cfg.pending);
  }

  window.addEventListener('hw:progression-check', scheduleCheck);

  /* Observe same-origin fetch calls to progression-triggering actions so
     badges earned in Chapter Reader, Library, or Studio pop immediately. */
  var triggerActions = [
    'hw_complete_chapter',
    'hw_set_reader_status',
    'hw_submit_review',
    'hw_submit_chapter_comment',
    'hw_community_create_reply',
    'hw_community_react',
    'hw_ad_chapter_release',
    'hw_arena_submit',
    'hw_arena_vote',
    'hw_lds_submit_attempt',
    'hw_studio_activity_save'
  ];

  if (!quietMode && typeof window.fetch === 'function') {
    var nativeFetch = window.fetch;
    window.fetch = function (input, init) {
      var shouldWatch = false;
      try {
        var url = typeof input === 'string' ? input : (input && input.url) || '';
        if (url.indexOf('admin-ajax.php') !== -1 && init && init.body) {
          if (typeof FormData !== 'undefined' && init.body instanceof FormData) {
            var act = String(init.body.get('action') || '');
            if (triggerActions.indexOf(act) !== -1) shouldWatch = true;
          } else if (typeof init.body === 'string') {
            for (var i = 0; i < triggerActions.length; i++) {
              if (init.body.indexOf('action=' + triggerActions[i]) !== -1) {
                shouldWatch = true;
                break;
              }
            }
          }
        }
      } catch (e) {
        /* non-blocking */
      }
      var res = nativeFetch.apply(this, arguments);
      if (shouldWatch && res && typeof res.then === 'function') {
        res.then(function (r) {
          if (r && r.ok) scheduleCheck();
        }).catch(function () {});
      }
      return res;
    };
  }

  /* ------------------------------------------------------------
   * 3. Today's Jobs slide-over drawer, dismiss-for-today, countdowns & chest
   * ---------------------------------------------------------- */
  var dismissKey = 'hw:jobsFabDismissed:' + String(cfg.uid) + ':' + String(cfg.dailyVisitDay || 'today');
  var lastDrawerFocus = null;
  var closeDrawerTimer = null;

  function getQuestShellEls() {
    var shell = document.querySelector('[data-hw-quest-shell]');
    if (!shell) return null;
    return {
      shell: shell,
      fabWrap: shell.querySelector('[data-hw-quest-fab-wrap]'),
      openBtn: shell.querySelector('[data-hw-quest-drawer-open]'),
      drawer: shell.querySelector('[data-hw-quest-drawer]'),
      backdrop: shell.querySelector('[data-hw-quest-drawer-close].hw-prog-quest-backdrop')
    };
  }

  function applyDismissedState() {
    var els = getQuestShellEls();
    if (!els || !els.fabWrap) return;
    try {
      if (window.localStorage.getItem(dismissKey) === '1') {
        els.fabWrap.hidden = true;
      }
    } catch (e) {}
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', applyDismissedState);
  } else {
    applyDismissedState();
  }

  function openQuestDrawer() {
    var els = getQuestShellEls();
    if (!els || !els.drawer) return;
    if (closeDrawerTimer) {
      window.clearTimeout(closeDrawerTimer);
      closeDrawerTimer = null;
    }
    lastDrawerFocus = document.activeElement;
    els.drawer.hidden = false;
    if (els.backdrop) els.backdrop.hidden = false;
    document.documentElement.classList.add('hw-jobs-modal-open');
    if (els.openBtn) els.openBtn.setAttribute('aria-expanded', 'true');
    /* Force layout so slide-in transition from translateX(100%) always runs */
    void els.drawer.offsetWidth;
    window.requestAnimationFrame(function () {
      els.drawer.classList.add('is-open');
      if (els.backdrop) els.backdrop.classList.add('is-open');
    });
    var closeBtn = els.drawer.querySelector('.hw-prog-quest-drawer__close');
    if (closeBtn) closeBtn.focus();
  }

  function closeQuestDrawer() {
    var els = getQuestShellEls();
    if (!els || !els.drawer) return;
    if (closeDrawerTimer) {
      window.clearTimeout(closeDrawerTimer);
      closeDrawerTimer = null;
    }
    els.drawer.classList.remove('is-open');
    if (els.backdrop) els.backdrop.classList.remove('is-open');
    document.documentElement.classList.remove('hw-jobs-modal-open');
    if (els.openBtn) els.openBtn.setAttribute('aria-expanded', 'false');
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var hideNow = function () {
      els.drawer.hidden = true;
      if (els.backdrop) els.backdrop.hidden = true;
      closeDrawerTimer = null;
    };
    if (reduceMotion) {
      hideNow();
    } else {
      closeDrawerTimer = window.setTimeout(hideNow, 250);
    }
    if (lastDrawerFocus && typeof lastDrawerFocus.focus === 'function') {
      lastDrawerFocus.focus();
    }
  }

  document.addEventListener('click', function (ev) {
    if (!ev.target || typeof ev.target.closest !== 'function') return;

    var dismissBtn = ev.target.closest('[data-hw-quest-fab-dismiss]');
    if (dismissBtn) {
      ev.preventDefault();
      ev.stopPropagation();
      var els = getQuestShellEls();
      if (els && els.fabWrap) {
        els.fabWrap.hidden = true;
      }
      try {
        window.localStorage.setItem(dismissKey, '1');
      } catch (e) {}
      return;
    }

    var openTrigger = ev.target.closest('[data-hw-quest-drawer-open]');
    if (openTrigger) {
      ev.preventDefault();
      openQuestDrawer();
      return;
    }

    var closeTrigger = ev.target.closest('[data-hw-quest-drawer-close]');
    if (closeTrigger) {
      ev.preventDefault();
      closeQuestDrawer();
    }
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') {
      var els = getQuestShellEls();
      if (els && els.drawer && !els.drawer.hidden) {
        closeQuestDrawer();
      }
    }
  });

  /* Weekly 100% Wisp chest claim (Profile inline + Library/Studio drawer) */
  document.addEventListener('click', function (ev) {
    var btn = ev.target && ev.target.closest('[data-hw-claim-weekly-chest]');
    if (!btn || btn.disabled) return;
    btn.disabled = true;
    var wrap = btn.closest('[data-hw-weekly-chest]');
    var msgEl = wrap ? wrap.querySelector('[data-hw-weekly-chest-msg]') : null;
    var fd = new FormData();
    fd.append('action', 'hw_progression_claim_weekly_chest');
    fd.append('nonce', nonce);
    fetch(ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: fd
    })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (json && json.success) {
          btn.textContent = 'Claimed ✓';
          btn.classList.add('is-claimed');
          if (wrap) wrap.classList.add('is-claimed');
          if (msgEl) {
            msgEl.hidden = false;
            msgEl.textContent = (json.data && json.data.message) || 'Weekly Wisp chest claimed!';
          }
          var fab = document.querySelector('[data-hw-quest-drawer-open]');
          if (fab) fab.classList.remove('has-chest');
          var fabWrap = document.querySelector('[data-hw-quest-fab-wrap]');
          if (fabWrap) fabWrap.classList.remove('has-chest');
        } else {
          btn.disabled = false;
          if (msgEl) {
            msgEl.hidden = false;
            msgEl.textContent = (json && json.data && json.data.message) || 'Unable to claim chest.';
          }
        }
      })
      .catch(function () {
        btn.disabled = false;
        if (msgEl) {
          msgEl.hidden = false;
          msgEl.textContent = 'Network error. Try again.';
        }
      });
  });

  /* Live countdown updater for quest reset labels */
  function formatCountdown(secs) {
    secs = Math.max(0, Math.floor(secs));
    var hours = Math.floor(secs / 3600);
    var mins = Math.floor((secs % 3600) / 60);
    if (hours > 48) {
      var days = Math.ceil(hours / 24);
      return 'Resets in ' + days + (days === 1 ? ' day' : ' days');
    }
    return 'Resets in ' + hours + 'h ' + mins + 'm';
  }

  var resetNodes = document.querySelectorAll('[data-hw-quest-reset-secs]');
  if (resetNodes.length) {
    window.setInterval(function () {
      resetNodes.forEach(function (node) {
        var cur = parseInt(node.getAttribute('data-hw-quest-reset-secs') || '0', 10);
        if (cur > 0) {
          var next = Math.max(0, cur - 60);
          node.setAttribute('data-hw-quest-reset-secs', String(next));
          node.textContent = formatCountdown(next);
        }
      });
    }, 60000);
  }
})();
