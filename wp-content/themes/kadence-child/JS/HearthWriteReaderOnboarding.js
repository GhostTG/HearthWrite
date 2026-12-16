(function () {
  'use strict';

  var root = document.querySelector('[data-hw-reader-onboard]');
  if (!root) return;

  var ajax = root.getAttribute('data-ajax') || '';
  var nonce = root.getAttribute('data-nonce') || '';
  var max = parseInt(root.getAttribute('data-hw-genre-max') || '3', 10) || 3;
  var labels = {
    follow: root.getAttribute('data-label-follow') || 'Follow',
    following: root.getAttribute('data-label-following') || 'Following',
    add: root.getAttribute('data-label-add') || 'Add',
    added: root.getAttribute('data-label-added') || 'Added'
  };

  function post(action, fields) {
    var body = new FormData();
    body.append('action', action);
    body.append('nonce', nonce);
    Object.keys(fields || {}).forEach(function (key) {
      var value = fields[key];
      if (Array.isArray(value)) {
        value.forEach(function (item) { body.append(key, item); });
      } else if (value !== undefined && value !== null) {
        body.append(key, value);
      }
    });
    return fetch(ajax, { method: 'POST', credentials: 'same-origin', body: body }).then(function (res) {
      return res.json();
    });
  }

  function currentStep() {
    var open = root.querySelector('[data-hw-reader-onboard-step]:not([hidden])');
    return parseInt((open && open.getAttribute('data-hw-reader-onboard-step')) || root.getAttribute('data-step') || '1', 10) || 1;
  }

  function showStep(step, moveFocus) {
    step = Math.max(1, Math.min(4, step));
    root.setAttribute('data-step', String(step));
    root.querySelectorAll('[data-hw-reader-onboard-step]').forEach(function (panel) {
      var on = parseInt(panel.getAttribute('data-hw-reader-onboard-step') || '0', 10) === step;
      if (on) panel.removeAttribute('hidden');
      else panel.setAttribute('hidden', '');
    });
    root.querySelectorAll('[data-hw-reader-step-target]').forEach(function (item) {
      var n = parseInt(item.getAttribute('data-hw-reader-step-target') || '0', 10);
      item.classList.toggle('on', n === step);
      item.classList.toggle('done', n < step);
      if (n === step) item.setAttribute('aria-current', 'step');
      else item.removeAttribute('aria-current');
    });
    var count = root.querySelector('[data-hw-reader-step-count]');
    if (count) {
      var num = count.querySelector('b');
      if (num) num.textContent = String(step);
    }
    root.querySelectorAll('[data-hw-reader-step-back]').forEach(function (btn) {
      btn.disabled = step <= 1;
    });
    if (moveFocus !== false) {
      var panel = root.querySelector('[data-hw-reader-onboard-step="' + step + '"]');
      var heading = panel ? panel.querySelector('.m2o-main h2') : null;
      if (heading && typeof heading.focus === 'function') heading.focus();
    }
    if (window.history && window.history.replaceState) {
      var url = new URL(window.location.href);
      url.searchParams.set('hw_reader_step', String(step));
      window.history.replaceState({}, '', url.toString());
    }
  }

  function genreButtons() {
    return Array.prototype.slice.call(root.querySelectorAll('[data-hw-genre-tile]'));
  }

  function selectedGenres() {
    return genreButtons().filter(function (btn) {
      return btn.getAttribute('aria-pressed') === 'true';
    }).map(function (btn) {
      return btn.getAttribute('data-genre') || '';
    }).filter(Boolean).slice(0, max);
  }

  function syncGenres() {
    var picks = selectedGenres();
    var count = root.querySelector('[data-hw-genre-count]');
    if (count) count.textContent = picks.length + ' of ' + max + ' selected';
    var save = root.querySelector('[data-hw-save-genres]');
    if (save) save.disabled = picks.length < 1;
    genreButtons().forEach(function (btn) {
      var on = btn.getAttribute('aria-pressed') === 'true';
      var locked = !on && picks.length >= max;
      btn.classList.toggle('on', on);
      btn.disabled = locked;
    });
    root.querySelectorAll('[data-hw-explore-cover]').forEach(function (cover) {
      if (!picks.length) {
        cover.removeAttribute('hidden');
        return;
      }
      var genres = (cover.getAttribute('data-genres') || '').split(/\s+/).filter(Boolean);
      var hit = genres.some(function (slug) { return picks.indexOf(slug) !== -1; });
      if (hit) cover.removeAttribute('hidden');
      else cover.setAttribute('hidden', '');
    });
  }

  genreButtons().forEach(function (btn) {
    btn.addEventListener('click', function () {
      var on = btn.getAttribute('aria-pressed') === 'true';
      if (!on && selectedGenres().length >= max) return;
      btn.setAttribute('aria-pressed', on ? 'false' : 'true');
      syncGenres();
    });
  });

  var saveBtn = root.querySelector('[data-hw-save-genres]');
  if (saveBtn) {
    saveBtn.addEventListener('click', function () {
      var genres = selectedGenres();
      if (!genres.length) return;
      saveBtn.disabled = true;
      post('hw_save_reader_genres', { 'genres[]': genres }).then(function (json) {
        saveBtn.disabled = false;
        if (json && json.success) showStep(2);
      }).catch(function () {
        saveBtn.disabled = false;
      });
    });
  }

  root.querySelectorAll('[data-hw-reader-step-target]').forEach(function (item) {
    var btn = item.querySelector('button') || item;
    btn.addEventListener('click', function () {
      showStep(parseInt(item.getAttribute('data-hw-reader-step-target') || '1', 10));
    });
  });
  root.querySelectorAll('[data-hw-reader-step-next]').forEach(function (btn) {
    btn.addEventListener('click', function () { showStep(currentStep() + 1); });
  });
  root.querySelectorAll('[data-hw-reader-step-back]').forEach(function (btn) {
    btn.addEventListener('click', function () { showStep(currentStep() - 1); });
  });

  function syncWriterCount() {
    var n = root.querySelectorAll('[data-hw-reader-follow][aria-pressed="true"]').length;
    var pill = root.querySelector('[data-hw-writer-following]');
    if (pill) pill.textContent = n + ' following';
  }

  function syncFollowingList(id, name, initials, on) {
    var list = root.querySelector('[data-hw-following-list]');
    var pill = root.querySelector('[data-hw-following-count]');
    if (!list) return;
    var row = list.querySelector('[data-hw-following-user="' + id + '"]');
    if (on && !row) {
      row = document.createElement('div');
      row.className = 'm2o-ck';
      row.setAttribute('data-hw-following-user', id);
      row.innerHTML = '<span class="md-ini sm" aria-hidden="true"></span><span></span>';
      var mark = row.querySelector('.md-ini');
      var label = row.querySelector('span:not(.md-ini)');
      if (mark) mark.textContent = initials || '';
      if (label) label.textContent = name || '';
      list.appendChild(row);
    } else if (!on && row) {
      row.remove();
    }
    if (pill) pill.textContent = String(list.querySelectorAll('[data-hw-following-user]').length);
  }

  root.querySelectorAll('[data-hw-reader-follow]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = btn.getAttribute('data-user-id') || '';
      if (!id) return;
      btn.disabled = true;
      post('hw_social_follow_toggle', { user_id: id }).then(function (json) {
        btn.disabled = false;
        if (!json || !json.success) return;
        var on = !!(json.data && json.data.following);
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        btn.classList.toggle('is-active', on);
        btn.textContent = on ? labels.following : labels.follow;
        syncWriterCount();
        syncFollowingList(id, btn.getAttribute('data-name') || '', btn.getAttribute('data-initials') || '', on);
      }).catch(function () {
        btn.disabled = false;
      });
    });
  });

  root.addEventListener('click', function (event) {
    var more = event.target.closest('[data-hw-tag-more]');
    if (!more || !root.contains(more)) return;
    var group = more.closest('[data-hw-tag-group]');
    if (group) {
      group.querySelectorAll('[data-hw-tag-extra]').forEach(function (el) {
        el.removeAttribute('data-hw-tag-extra');
        el.removeAttribute('hidden');
      });
    }
    more.remove();
  });

  var search = root.querySelector('[data-hw-tag-search]');
  var filter = 'all';
  function applyTagFilter() {
    var q = search ? search.value.trim().toLowerCase() : '';
    root.querySelectorAll('[data-hw-tag-filter]').forEach(function (btn) {
      var on = (btn.getAttribute('data-hw-tag-filter') || '') === filter;
      btn.classList.toggle('on', on);
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    root.querySelectorAll('[data-hw-tag-group]').forEach(function (group) {
      var slug = group.getAttribute('data-hw-tag-group') || '';
      var groupOn = filter === 'all' || filter === slug;
      var any = false;
      group.querySelectorAll('[data-hw-tag-name]').forEach(function (el) {
        var name = (el.getAttribute('data-name') || '').toLowerCase();
        var match = !q || name.indexOf(q) !== -1;
        var extra = el.getAttribute('data-hw-tag-extra') === '1' && !q;
        if (groupOn && match && !extra) {
          el.removeAttribute('hidden');
          any = true;
        } else {
          el.setAttribute('hidden', '');
        }
      });
      var moreBtn = group.querySelector('[data-hw-tag-more]');
      if (moreBtn) {
        if (groupOn && !q) moreBtn.removeAttribute('hidden');
        else moreBtn.setAttribute('hidden', '');
      }
      if (groupOn && (any || !q)) group.removeAttribute('hidden');
      else group.setAttribute('hidden', '');
    });
  }
  root.querySelectorAll('[data-hw-tag-filter]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      filter = btn.getAttribute('data-hw-tag-filter') || 'all';
      applyTagFilter();
    });
  });
  if (search) search.addEventListener('input', applyTagFilter);

  function paintMature(active) {
    root.querySelectorAll('[data-hw-mature-choice]').forEach(function (item) {
      var on = active && item === active;
      item.classList.toggle('on', on);
      item.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
  }

  root.querySelectorAll('[data-hw-mature-choice]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var choice = btn.getAttribute('data-hw-mature-choice') || 'blur';
      var previous = null;
      root.querySelectorAll('[data-hw-mature-choice]').forEach(function (item) {
        if (item.getAttribute('aria-pressed') === 'true') previous = item;
      });
      paintMature(btn);
      var fields = { show_mature: '', blur_mature_covers: '' };
      if (choice === 'blur' || choice === 'show') fields.show_mature = '1';
      if (choice === 'blur') fields.blur_mature_covers = '1';
      if (root.getAttribute('data-explicit') === '1') fields.show_explicit = '1';
      post('hw_settings_save_content_prefs', fields).then(function (json) {
        if (!json || json.success !== true) paintMature(previous);
      }).catch(function () {
        paintMature(previous);
      });
    });
  });

  root.querySelectorAll('[data-hw-reader-add]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = btn.getAttribute('data-story-id') || '';
      if (!id || btn.disabled) return;
      btn.disabled = true;
      post('hw_set_reader_status', { story_id: id, status: 'want_to_read' }).then(function (json) {
        if (!json || !json.success) {
          btn.disabled = false;
          return;
        }
        var label = btn.querySelector('[data-hw-add-label]');
        if (label) label.textContent = labels.added;
        var shelf = root.querySelector('[data-hw-shelf-count="want_to_read"]');
        if (shelf) shelf.textContent = String((parseInt(shelf.textContent || '0', 10) || 0) + 1);
      }).catch(function () {
        btn.disabled = false;
      });
    });
  });

  syncGenres();
  showStep(parseInt(root.getAttribute('data-step') || '1', 10) || 1, false);
})();
