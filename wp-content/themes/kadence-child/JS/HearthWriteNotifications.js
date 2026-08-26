/**
 * Notifications inbox interactions — filter chips + mark all read.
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
  var activeFilter = 'all';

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
      // Keep the static "no notifications" empty visible when the feed is absent.
      empty.hidden = list.length > 0 ? visible > 0 : false;
    }
    filters.forEach(function (btn) {
      btn.classList.toggle('is-active', (btn.getAttribute('data-hw-notif-filter') || '') === activeFilter);
    });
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
            items().forEach(function (li) { li.classList.remove('is-unread'); });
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

  updateUnreadChrome();
  applyFilter('all');
})();
