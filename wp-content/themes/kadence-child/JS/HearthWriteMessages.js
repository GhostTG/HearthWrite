(function () {
  'use strict';

  var root = document.querySelector('[data-hw-messages]');
  if (!root) return;

  var cfg = window.hwMessages || {};
  var ajax = root.getAttribute('data-ajax') || cfg.ajax || '/wp-admin/admin-ajax.php';
  var nonce = root.getAttribute('data-nonce') || '';
  var i18n = cfg.i18n || {};
  var activeConv = parseInt(root.getAttribute('data-active-conv') || '0', 10) || 0;
  var pollTimer = null;
  var GROUP_MS = 5 * 60 * 1000;

  var pane = root.querySelector('[data-hw-messages-pane]');
  var empty = root.querySelector('[data-hw-messages-empty]');
  var convWrap = root.querySelector('[data-hw-messages-conversation]');
  var convIdentity = root.querySelector('[data-hw-messages-conv-identity]');
  var scroll = root.querySelector('[data-hw-messages-scroll]');
  var composer = root.querySelector('[data-hw-messages-composer]');
  var bodyInput = root.querySelector('#hw-messages-body');
  var backBtn = root.querySelector('[data-hw-messages-back]');
  var unreadPill = root.querySelector('[data-hw-messages-unread-pill]');
  var unreadCountEl = root.querySelector('[data-hw-messages-unread-count]');

  function toast(message, tone) {
    if (typeof window.hwToast === 'function') {
      window.hwToast(message, { tone: tone || 'err' });
      return;
    }
    if (tone === 'err' && message) {
      // eslint-disable-next-line no-console
      console.warn('[hw-messages]', message);
    }
  }

  function post(action, fields) {
    var fd = new FormData();
    fd.append('action', action);
    fd.append('nonce', nonce);
    Object.keys(fields || {}).forEach(function (k) {
      fd.append(k, fields[k]);
    });
    return fetch(ajax, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) {
      return r.json();
    });
  }

  function setUnreadCount(count) {
    if (!unreadPill || !unreadCountEl) return;
    unreadCountEl.textContent = String(count);
    unreadPill.hidden = count <= 0;
    var badge = document.querySelector('[data-hw-nav-dm-badge]');
    if (badge) {
      badge.textContent = count > 9 ? '9+' : String(count);
      badge.hidden = count <= 0;
    }
  }

  function parseTs(m) {
    if (m && m.created_at_iso) {
      var iso = Date.parse(m.created_at_iso);
      if (!isNaN(iso)) return iso;
    }
    if (m && m.created_at) {
      var t = Date.parse(String(m.created_at).replace(' ', 'T'));
      if (!isNaN(t)) return t;
    }
    return 0;
  }

  function dayKey(ts) {
    if (!ts) return '';
    var d = new Date(ts);
    return d.getFullYear() + '-' + (d.getMonth() + 1) + '-' + d.getDate();
  }

  function dayLabel(ts) {
    if (!ts) return '';
    var d = new Date(ts);
    var now = new Date();
    var today = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
    var day = new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
    var diff = today - day;
    if (diff === 0) return i18n.today || 'Today';
    if (diff === 86400000) return i18n.yesterday || 'Yesterday';
    try {
      return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
    } catch (e) {
      return dayKey(ts);
    }
  }

  function formatTime(m) {
    if (m && m.created_at_relative) return m.created_at_relative;
    var ts = parseTs(m);
    if (!ts) return m && m.created_at ? String(m.created_at) : '';
    try {
      return new Date(ts).toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
    } catch (e) {
      return String(m.created_at || '');
    }
  }

  function fullTimestamp(m) {
    var ts = parseTs(m);
    if (!ts) return m && m.created_at ? String(m.created_at) : '';
    try {
      return new Date(ts).toLocaleString();
    } catch (e) {
      return String(m.created_at || '');
    }
  }

  function appendDay(label) {
    var day = document.createElement('div');
    day.className = 'hw-messages__day';
    day.textContent = label;
    scroll.appendChild(day);
  }

  function appendBubble(m, opts) {
    opts = opts || {};
    var el = document.createElement('article');
    el.className =
      'hw-messages__bubble' +
      (m.mine ? ' is-mine' : '') +
      (opts.cont ? ' is-cont' : '') +
      (opts.pending ? ' is-pending' : '') +
      (opts.failed ? ' is-failed' : '');
    if (m.id) el.setAttribute('data-message-id', String(m.id));
    if (opts.tempId) el.setAttribute('data-temp-id', opts.tempId);

    var body = document.createElement('p');
    body.textContent = m.deleted ? i18n.deleted || '(message removed)' : m.body || '';
    el.appendChild(body);

    if (!opts.cont || opts.pending || opts.failed) {
      var t = document.createElement('time');
      t.textContent = opts.pending
        ? '…'
        : opts.failed
          ? i18n.sendFailed || 'Could not send.'
          : formatTime(m);
      var full = fullTimestamp(m);
      if (full) t.title = full;
      if (m.created_at_iso) t.dateTime = m.created_at_iso;
      el.appendChild(t);
    }

    scroll.appendChild(el);
    return el;
  }

  function renderMessages(messages) {
    if (!scroll) return;
    scroll.innerHTML = '';
    if (!messages || !messages.length) {
      var emptyMsg = document.createElement('p');
      emptyMsg.className = 'hw-messages__scroll-empty';
      emptyMsg.textContent = i18n.emptyThread || 'Say hello — your first message starts the conversation.';
      scroll.appendChild(emptyMsg);
      return;
    }

    var prev = null;
    var prevDay = '';
    messages.forEach(function (m) {
      var ts = parseTs(m);
      var dk = dayKey(ts);
      if (dk && dk !== prevDay) {
        appendDay(dayLabel(ts));
        prevDay = dk;
        prev = null;
      }
      var cont =
        prev &&
        prev.sender_id === m.sender_id &&
        prev.mine === m.mine &&
        ts &&
        parseTs(prev) &&
        ts - parseTs(prev) <= GROUP_MS;
      appendBubble(m, { cont: !!cont });
      prev = m;
    });
    scroll.scrollTop = scroll.scrollHeight;
  }

  function renderConvHead(btn) {
    if (!convIdentity || !btn) return;
    var name = btn.getAttribute('data-other-name') || '';
    var url = btn.getAttribute('data-other-url') || '';
    var avatar = btn.getAttribute('data-other-avatar') || '';
    convIdentity.innerHTML = '';
    if (avatar) {
      var img = document.createElement('img');
      img.src = avatar;
      img.alt = '';
      img.width = 40;
      img.height = 40;
      convIdentity.appendChild(img);
    }
    var copy = document.createElement('div');
    copy.className = 'hw-messages__conv-identity-copy';
    var strong = document.createElement('strong');
    strong.textContent = name;
    copy.appendChild(strong);
    if (url) {
      var link = document.createElement('a');
      link.href = url;
      link.textContent = 'View profile';
      copy.appendChild(link);
    }
    convIdentity.appendChild(copy);
  }

  function openConversation(id, btn) {
    activeConv = id;
    root.setAttribute('data-active-conv', String(id));
    root.classList.add('hw-messages--conv-open');
    if (pane) pane.classList.add('is-open');
    if (empty) empty.hidden = true;
    if (convWrap) convWrap.hidden = false;
    renderConvHead(btn);
    root.querySelectorAll('[data-hw-messages-thread]').forEach(function (threadBtn) {
      threadBtn.classList.toggle(
        'is-active',
        parseInt(threadBtn.getAttribute('data-hw-messages-thread') || '0', 10) === id
      );
    });
    if (btn) {
      btn.classList.remove('is-unread');
      var dot = btn.querySelector('.hw-messages__avatar-dot');
      if (dot) dot.remove();
      var badge = btn.querySelector('.hw-messages__badge');
      if (badge) badge.remove();
    }
    loadMessages(id);
    if (bodyInput) bodyInput.focus();
  }

  function closeConversationMobile() {
    root.classList.remove('hw-messages--conv-open');
    if (pane) pane.classList.remove('is-open');
    if (convWrap) convWrap.hidden = true;
    if (empty) empty.hidden = false;
  }

  function loadMessages(convId) {
    post('hw_dm_messages', { conversation_id: convId })
      .then(function (json) {
        if (!json || !json.success) {
          toast((json && json.data && json.data.message) || i18n.loadFailed || 'Could not load messages.', 'err');
          return;
        }
        renderMessages(json.data && json.data.messages);
        return post('hw_dm_mark_read', { conversation_id: convId });
      })
      .then(function (json) {
        if (json && json.success && json.data && typeof json.data.unread_total === 'number') {
          setUnreadCount(json.data.unread_total);
        }
      })
      .catch(function () {
        toast(i18n.loadFailed || 'Could not load messages.', 'err');
      });
  }

  root.querySelectorAll('[data-hw-messages-thread]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = parseInt(btn.getAttribute('data-hw-messages-thread') || '0', 10);
      openConversation(id, btn);
    });
  });

  if (backBtn) {
    backBtn.addEventListener('click', closeConversationMobile);
  }

  if (bodyInput) {
    bodyInput.addEventListener('input', function () {
      bodyInput.style.height = 'auto';
      bodyInput.style.height = Math.min(bodyInput.scrollHeight, 128) + 'px';
    });
    bodyInput.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        if (composer) composer.requestSubmit();
      }
    });
  }

  if (composer) {
    composer.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!activeConv || !bodyInput) return;
      var body = (bodyInput.value || '').trim();
      if (!body) return;
      var sendBtn = composer.querySelector('.hw-messages__send');
      var tempId = 'tmp-' + Date.now();
      var emptyMsg = scroll && scroll.querySelector('.hw-messages__scroll-empty');
      if (emptyMsg) emptyMsg.remove();

      var pending = appendBubble(
        {
          body: body,
          mine: true,
          created_at_iso: new Date().toISOString(),
          created_at_relative: '',
        },
        { pending: true, tempId: tempId }
      );
      if (scroll) scroll.scrollTop = scroll.scrollHeight;

      bodyInput.value = '';
      bodyInput.style.height = 'auto';
      bodyInput.disabled = true;
      if (sendBtn) sendBtn.disabled = true;

      post('hw_dm_send', { conversation_id: activeConv, body: body })
        .then(function (json) {
          bodyInput.disabled = false;
          if (sendBtn) sendBtn.disabled = false;
          bodyInput.focus();
          if (json && json.success) {
            // Refresh thread so server ids / relative times land; pending node is replaced.
            loadMessages(activeConv);
            return;
          }
          if (pending) {
            pending.classList.remove('is-pending');
            pending.classList.add('is-failed');
            var t = pending.querySelector('time');
            if (t) t.textContent = i18n.sendFailed || 'Could not send.';
          }
          toast((json && json.data && json.data.message) || i18n.sendFailed || 'Could not send.', 'err');
        })
        .catch(function () {
          bodyInput.disabled = false;
          if (sendBtn) sendBtn.disabled = false;
          bodyInput.focus();
          if (pending) {
            pending.classList.remove('is-pending');
            pending.classList.add('is-failed');
            var t = pending.querySelector('time');
            if (t) t.textContent = i18n.sendFailed || 'Could not send.';
          }
          toast(i18n.sendFailed || 'Could not send.', 'err');
        });
    });
  }

  if (activeConv > 0) {
    var activeBtn = root.querySelector('[data-hw-messages-thread="' + activeConv + '"]');
    openConversation(activeConv, activeBtn);
  }

  function pollUnread() {
    if (document.hidden) return;
    post('hw_dm_unread_count', {})
      .then(function (json) {
        if (!json || !json.success) return;
        setUnreadCount((json.data && json.data.count) || 0);
      })
      .catch(function () {});
  }

  pollTimer = setInterval(pollUnread, 45000);

  root.querySelectorAll('[data-hw-request-accept]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var uid = btn.getAttribute('data-hw-request-accept');
      btn.disabled = true;
      post('hw_friend_request_respond', { user_id: uid, accept: '1' })
        .then(function (json) {
          if (!json || !json.success) {
            btn.disabled = false;
            toast((json && json.data && json.data.message) || 'Could not accept request.', 'err');
            return;
          }
          var card = btn.closest('[data-hw-request-user]');
          if (card) card.remove();
          toast('Friend request accepted.', 'ok');
        })
        .catch(function () {
          btn.disabled = false;
          toast('Could not accept request.', 'err');
        });
    });
  });

  root.querySelectorAll('[data-hw-request-decline]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var uid = btn.getAttribute('data-hw-request-decline');
      btn.disabled = true;
      post('hw_friend_request_respond', { user_id: uid, accept: '' })
        .then(function (json) {
          if (!json || !json.success) {
            btn.disabled = false;
            toast((json && json.data && json.data.message) || 'Could not decline request.', 'err');
            return;
          }
          var card = btn.closest('[data-hw-request-user]');
          if (card) card.remove();
        })
        .catch(function () {
          btn.disabled = false;
          toast('Could not decline request.', 'err');
        });
    });
  });

  var reqBtn = root.querySelector('[data-hw-messages-requests]');
  if (reqBtn) {
    reqBtn.addEventListener('click', function () {
      var strip = root.querySelector('.hw-messages__requests-strip');
      if (strip) strip.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }

  window.addEventListener('beforeunload', function () {
    if (pollTimer) clearInterval(pollTimer);
  });
})();
