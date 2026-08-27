/**
 * Notifications inbox — filter chips, mark all read, preference toggles.
 */
(function () {
  var root = document.querySelector('[data-hw-notifications]');
  if (!root || root.getAttribute('data-bound') === '1') return;
  root.setAttribute('data-bound', '1');

  var ajax = root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php';
  var nonce = root.getAttribute('data-nonce') || '';
  var feed = root.querySelector('[data-hw-notif-feed]');
  var empty = root.querySelector('[data-hw-notif-empty]');
  var markBtn = root.querySelector('[data-hw-notif-mark-all]');
  var unreadPill = root.querySelector('[data-hw-notif-unread-pill]');
  var unreadCountEl = root.querySelector('[data-hw-notif-unread-count]');
  var filters = root.querySelectorAll('[data-hw-notif-filter]');
  var settingsForm = root.querySelector('[data-hw-notif-settings-form]');
  var settingsStatus = root.querySelector('[data-hw-notif-settings-status]');
  var prefInputs = root.querySelectorAll('[data-hw-notif-pref]');
  var activeFilter = 'all';
  var saveTimer = null;
  var saveRequest = null;

  function items() {
    return feed ? Array.prototype.slice.call(feed.querySelectorAll('[data-hw-notif-item]')) : [];
  }

  function unreadItems() {
    return items().filter(function (li) {
      return li.classList.contains('is-unread');
    });
  }

  function updateUnreadChrome() {
    var n = unreadItems().length;
    if (unreadCountEl) unreadCountEl.textContent = String(n);
    if (unreadPill) unreadPill.hidden = n <= 0;
    if (markBtn) markBtn.disabled = n <= 0;
  }

  function applyFilter(key) {
    activeFilter = key || 'all';
    var list = items();
    var visible = 0;
    list.forEach(function (li) {
      var group = li.getAttribute('data-group') || '';
      var unread = li.classList.contains('is-unread');
      var show = activeFilter === 'all'
        || (activeFilter === 'unread' && unread)
        || group === activeFilter;
      li.classList.toggle('is-filter-hidden', !show);
      if (show) visible += 1;
    });
    if (empty) {
      empty.hidden = list.length > 0 ? visible > 0 : false;
    }
    filters.forEach(function (btn) {
      btn.classList.toggle('is-active', (btn.getAttribute('data-hw-notif-filter') || '') === activeFilter);
    });
  }

  function setSettingsStatus(text, state) {
    if (!settingsStatus) return;
    settingsStatus.textContent = text || '';
    settingsStatus.classList.remove('is-saving', 'is-saved', 'is-error');
    if (state) settingsStatus.classList.add(state);
  }

  function collectPrefs() {
    var prefs = {};
    prefInputs.forEach(function (input) {
      var key = input.getAttribute('data-hw-notif-pref') || input.name;
      if (!key) return;
      prefs[key] = input.checked;
    });
    return prefs;
  }

  function savePrefs() {
    if (!settingsForm || !prefInputs.length) return;
    if (saveRequest && saveRequest.abort) {
      saveRequest.abort();
    }
    setSettingsStatus('Saving…', 'is-saving');
    var fd = new FormData();
    fd.append('action', 'hw_notifications_save_prefs');
    fd.append('nonce', nonce);
    fd.append('prefs', JSON.stringify(collectPrefs()));
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    saveRequest = controller;
    fetch(ajax, {
      method: 'POST',
      credentials: 'same-origin',
      body: fd,
      signal: controller ? controller.signal : undefined
    })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        saveRequest = null;
        if (json && json.success) {
          setSettingsStatus('Preferences saved', 'is-saved');
          window.setTimeout(function () {
            if (settingsStatus && settingsStatus.classList.contains('is-saved')) {
              setSettingsStatus('');
            }
          }, 2200);
        } else {
          setSettingsStatus('Could not save preferences', 'is-error');
        }
      })
      .catch(function (err) {
        saveRequest = null;
        if (err && err.name === 'AbortError') return;
        setSettingsStatus('Could not save preferences', 'is-error');
      });
  }

  function scheduleSavePrefs() {
    window.clearTimeout(saveTimer);
    saveTimer = window.setTimeout(savePrefs, 320);
  }

  filters.forEach(function (btn) {
    btn.addEventListener('click', function () {
      applyFilter(btn.getAttribute('data-hw-notif-filter') || 'all');
    });
  });

  if (markBtn) {
    markBtn.addEventListener('click', function () {
      if (markBtn.disabled) return;
      markBtn.disabled = true;
      var fd = new FormData();
      fd.append('action', 'hw_notifications_mark_read');
      fd.append('nonce', nonce);
      fetch(ajax, { method: 'POST', credentials: 'same-origin', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (json) {
          if (json && json.success) {
            items().forEach(function (li) {
              li.classList.remove('is-unread');
            });
            updateUnreadChrome();
            applyFilter(activeFilter);
          } else {
            updateUnreadChrome();
          }
        })
        .catch(function () {
          updateUnreadChrome();
        });
    });
  }

  prefInputs.forEach(function (input) {
    input.addEventListener('change', scheduleSavePrefs);
  });

  if (settingsForm) {
    settingsForm.addEventListener('submit', function (e) {
      e.preventDefault();
      window.clearTimeout(saveTimer);
      savePrefs();
    });
  }

  updateUnreadChrome();
  applyFilter('all');
})();
