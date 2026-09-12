(function () {
  'use strict';

  var root = document.querySelector('[data-hw-profile]');
  if (!root || root.getAttribute('data-bound') === '1') return;
  root.setAttribute('data-bound', '1');

  function activateTab(id) {
    var tabs = root.querySelector('[data-hw-profile-tabs]');
    if (!tabs || !id) return;
    tabs.querySelectorAll('[role="tab"][data-tab]').forEach(function (b) {
      var on = b.getAttribute('data-tab') === id;
      b.classList.toggle('is-active', on);
      b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    tabs.querySelectorAll('[data-panel]').forEach(function (p) {
      var on = p.getAttribute('data-panel') === id;
      p.classList.toggle('is-active', on);
      if (on) p.removeAttribute('hidden');
      else p.setAttribute('hidden', '');
    });
  }

  var tabs = root.querySelector('[data-hw-profile-tabs]');
  if (tabs) {
    tabs.addEventListener('click', function (e) {
      var btn = e.target.closest('[role="tab"][data-tab]');
      if (!btn || !tabs.contains(btn)) return;
      activateTab(btn.getAttribute('data-tab'));
    });
  }

  root.addEventListener('click', function (e) {
    var jump = e.target.closest('[data-tab-jump]');
    if (jump) {
      e.preventDefault();
      activateTab(jump.getAttribute('data-tab-jump'));
      return;
    }
  });

  var activityPanel = root.querySelector('[data-panel="activity"]');
  if (activityPanel) {
    var activityFilters = activityPanel.querySelector('[data-hw-activity-filters]');
    var activityFeed = activityPanel.querySelector('[data-hw-activity-feed]');
    if (activityFilters && activityFeed) {
      activityFilters.addEventListener('click', function (e) {
        var chip = e.target.closest('[data-activity-filter]');
        if (!chip || !activityFilters.contains(chip)) return;
        e.preventDefault();
        var val = chip.getAttribute('data-activity-filter') || 'all';
        activityFilters.querySelectorAll('[data-activity-filter]').forEach(function (btn) {
          var on = btn === chip;
          btn.classList.toggle('is-active', on);
          btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        var visible = 0;
        activityFeed.querySelectorAll('.hw-notifications__item[data-activity-group]').forEach(function (item) {
          var group = item.getAttribute('data-activity-group') || '';
          var show = val === 'all' || group === val;
          item.classList.toggle('is-filter-hidden', !show);
          if (show) {
            item.removeAttribute('hidden');
            visible += 1;
          } else {
            item.setAttribute('hidden', '');
          }
        });
        var filterEmpty = activityPanel.querySelector('.hw-profile__activity-filter-empty');
        if (filterEmpty) {
          filterEmpty.hidden = visible > 0;
        }
      });
    }
  }

  var trackWrap = root.querySelector('[data-hw-profile-tracks]');
  if (trackWrap) {
    function syncTrackSeals(id) {
      root.querySelectorAll('.hw-prog-seal[data-track]').forEach(function (seal) {
        var track = seal.getAttribute('data-track');
        var active = (id === 'wanderer' && track === 'reader') || (id === 'emberwright' && track === 'author');
        seal.classList.toggle('is-active', active);
        seal.classList.toggle('is-muted', !active);
      });
    }
    trackWrap.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-track-panel]');
      if (!btn) return;
      var id = btn.getAttribute('data-track-panel');
      trackWrap.querySelectorAll('[data-track-panel]').forEach(function (b) {
        var on = b === btn;
        b.classList.toggle('is-active', on);
        if (b.hasAttribute('aria-selected')) {
          b.setAttribute('aria-selected', on ? 'true' : 'false');
        }
      });
      root.querySelectorAll('[data-track]').forEach(function (p) {
        var on = p.getAttribute('data-track') === id;
        p.classList.toggle('is-active', on);
        if (on) p.removeAttribute('hidden');
        else p.setAttribute('hidden', '');
      });
      syncTrackSeals(id);
    });
  }

  function showToast(text, opts) {
    var el = root.querySelector('[data-hw-profile-toast]');
    if (!el || !text) return;
    opts = opts || {};
    el.hidden = false;
    el.classList.remove('hw-profile__toast--unlock');
    el.textContent = '';
    if (opts.unlock && root.classList.contains('hw-progression-v2')) {
      el.classList.add('hw-profile__toast--unlock');
      var medal = document.createElement('span');
      medal.className = 'hw-profile__toast-medal';
      medal.setAttribute('aria-hidden', 'true');
      medal.textContent = '★';
      var copy = document.createElement('span');
      copy.className = 'hw-profile__toast-copy';
      copy.textContent = text;
      el.appendChild(medal);
      el.appendChild(copy);
    } else {
      el.textContent = text;
    }
    window.clearTimeout(showToast._t);
    showToast._t = window.setTimeout(function () {
      el.hidden = true;
    }, 4200);
  }

  try {
    var pending = JSON.parse(root.getAttribute('data-pending') || '[]');
    if (Array.isArray(pending) && pending.length && root.getAttribute('data-self') === '1') {
      var first = pending[0];
      var label = (first.title || 'Badge') + (first.metal ? ' · ' + first.metal : '');
      showToast('Unlocked: ' + label, { unlock: true });
    }
  } catch (err) {
    /* ignore */
  }

  if (root.getAttribute('data-self') !== '1') return;

  root.querySelectorAll('[data-hw-profile-mode]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var mode = btn.getAttribute('data-hw-profile-mode');
      if (!mode || mode === root.getAttribute('data-display-mode')) return;
      var fd = new FormData();
      fd.append('action', 'hw_profile_set_display_mode');
      fd.append('nonce', root.getAttribute('data-nonce') || '');
      fd.append('mode', mode);
      btn.disabled = true;
      fetch(root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php', {
        method: 'POST',
        credentials: 'same-origin',
        body: fd
      })
        .then(function (r) {
          return r.json();
        })
        .then(function (json) {
          if (json && json.success) {
            window.location.reload();
          } else {
            btn.disabled = false;
            showToast((json && json.data && json.data.message) || 'Could not switch view');
          }
        })
        .catch(function () {
          btn.disabled = false;
          showToast('Could not switch view');
        });
    });
  });

  var customize = root.querySelector('[data-hw-profile-customize]');
  function openCustomize() {
    if (!customize) return;
    customize.hidden = false;
    root.classList.add('is-customizing');
    var first = customize.querySelector('input, textarea');
    if (first) first.focus();
  }
  function closeCustomize() {
    if (customize) customize.hidden = true;
    root.classList.remove('is-customizing');
  }

  root.querySelectorAll('[data-hw-profile-toggle-customize]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (customize && customize.hidden) openCustomize();
      else closeCustomize();
    });
  });
  var closeBtn = root.querySelector('[data-hw-profile-customize-close]');
  if (closeBtn) closeBtn.addEventListener('click', closeCustomize);

  var form = root.querySelector('[data-hw-profile-bio]');
  if (!form) return;

  function val(name) {
    var el = form.querySelector('[name="' + name + '"]');
    return el ? el.value || '' : '';
  }
  function checked(name) {
    var el = form.querySelector('[name="' + name + '"]');
    return el && el.checked ? '1' : '0';
  }
  function radio(name) {
    var el = form.querySelector('[name="' + name + '"]:checked');
    return el ? el.value : '';
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var fd = new FormData();
    fd.append('action', 'hw_profile_save_featured');
    fd.append('nonce', root.getAttribute('data-nonce') || '');
    fd.append('bio', val('bio'));
    fd.append('tagline', val('tagline'));
    fd.append('location', val('location'));
    fd.append('currently_writing', val('currently_writing'));
    fd.append('banner', val('banner'));
    fd.append('theme', radio('theme') || 'ember');
    fd.append('accent', radio('accent') || 'flame');
    fd.append('frame', radio('frame') || 'gold');
    fd.append('show_writing', checked('show_writing'));
    fd.append('show_reading', checked('show_reading'));
    fd.append('show_location', checked('show_location'));
    fd.append('show_social', checked('show_social'));
    fd.append('show_shelf', checked('show_shelf'));
    fd.append('social_twitter', val('social_twitter'));
    fd.append('social_instagram', val('social_instagram'));
    fd.append('social_website', val('social_website'));
    fd.append('digest', checked('digest'));

    var featured = [];
    form.querySelectorAll('input[name="featured[]"]:checked').forEach(function (cb) {
      featured.push(cb.value);
    });
    fd.append('featured_csv', featured.join(','));
    featured.forEach(function (f) {
      fd.append('featured[]', f);
    });

    fetch(root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php', {
      method: 'POST',
      credentials: 'same-origin',
      body: fd
    })
      .then(function (r) {
        return r.json();
      })
      .then(function (json) {
        var msg = form.querySelector('[data-hw-profile-msg]');
        if (msg) {
          msg.hidden = false;
          msg.textContent = json && json.success ? 'Saved.' : ((json && json.data && json.data.message) || 'Save failed');
        }
        if (json && json.success) {
          showToast('Profile updated');
          if (json.data && json.data.reload) {
            window.setTimeout(function () {
              window.location.reload();
            }, 450);
          }
        }
      })
      .catch(function () {
        var msg = form.querySelector('[data-hw-profile-msg]');
        if (msg) {
          msg.hidden = false;
          msg.textContent = 'Save failed';
        }
      });
  });
})();
