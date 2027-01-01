(function () {
  'use strict';

  var root = document.querySelector('[data-hw-profile]');
  if (!root || root.getAttribute('data-bound') === '1') return;
  root.setAttribute('data-bound', '1');

  function activateTab(id) {
    if (id === 'posts') id = 'activity';
    if (id === 'people') id = 'communities';
    if (id === 'library') id = 'overview';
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

  try {
    var tabParam = new URLSearchParams(window.location.search).get('tab');
    if (tabParam) {
      activateTab(tabParam);
    }
  } catch (e) {
    /* ignore */
  }

  root.addEventListener('click', function (e) {
    var jump = e.target.closest('[data-tab-jump]');
    if (jump) {
      e.preventDefault();
      activateTab(jump.getAttribute('data-tab-jump'));
      return;
    }
    var share = e.target.closest('[data-hw-profile-share]');
    if (!share || !root.contains(share)) return;
    e.preventDefault();
    var url = share.getAttribute('data-profile-url') || window.location.href;
    if (navigator.share) {
      navigator.share({ title: document.title, url: url }).catch(function () {});
      return;
    }
    function copied() {
      showToast('Profile link copied');
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(url).then(copied).catch(function () {
        var field = document.createElement('textarea');
        field.value = url;
        field.setAttribute('readonly', '');
        field.style.position = 'fixed';
        field.style.opacity = '0';
        document.body.appendChild(field);
        field.select();
        try {
          if (document.execCommand('copy')) copied();
          else showToast('Could not copy profile link');
        } finally {
          field.remove();
        }
      });
      return;
    }
    var field = document.createElement('textarea');
    field.value = url;
    field.setAttribute('readonly', '');
    field.style.position = 'fixed';
    field.style.opacity = '0';
    document.body.appendChild(field);
    field.select();
    try {
      if (document.execCommand('copy')) copied();
      else showToast('Could not copy profile link');
    } finally {
      field.remove();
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
        if (p.classList.contains('hw-prog-seal')) return;
        var on = p.getAttribute('data-track') === id;
        p.classList.toggle('is-active', on);
        if (on) p.removeAttribute('hidden');
        else p.setAttribute('hidden', '');
      });
      syncTrackSeals(id);
    });
  }

  (function bindPathModal() {
    var openers = root.querySelectorAll('[data-hw-path-open]');
    if (!openers.length) return;
    var lastFocus = null;
    function modalFor(track) {
      return document.querySelector('[data-hw-path-modal="' + track + '"]');
    }
    function closeAll() {
      document.querySelectorAll('[data-hw-path-modal]').forEach(function (m) {
        m.hidden = true;
        m.classList.remove('is-open');
      });
      document.body.classList.remove('hw-modal-open');
      if (lastFocus && typeof lastFocus.focus === 'function') {
        lastFocus.focus();
      }
    }
    function openTrack(track, from) {
      var modal = modalFor(track);
      if (!modal) return;
      lastFocus = from || document.activeElement;
      if (modal.parentElement !== document.body) {
        document.body.appendChild(modal);
      }
      document.querySelectorAll('[data-hw-path-modal]').forEach(function (m) {
        m.hidden = true;
        m.classList.remove('is-open');
      });
      modal.hidden = false;
      modal.classList.add('is-open');
      document.body.classList.add('hw-modal-open');
      var currentBtn = modal.querySelector('[data-hw-path-rank][aria-pressed="true"]')
        || modal.querySelector('[data-hw-path-rank]');
      if (currentBtn) {
        applyRankPreview(modal, currentBtn);
      }
      var closeBtn = modal.querySelector('[data-hw-path-close].hw-prog-path-modal__close');
      if (closeBtn) closeBtn.focus();
    }
    function applyRankPreview(modal, btn) {
      if (!modal || !btn) return;
      var preview = modal.querySelector('[data-hw-path-rank-preview]');
      if (!preview) return;
      modal.querySelectorAll('[data-hw-path-rank]').forEach(function (b) {
        var on = b === btn;
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
        b.classList.toggle('is-previewing', on);
      });
      var state = btn.getAttribute('data-rank-state') || '';
      preview.setAttribute('data-state', state);
      var statusEl = preview.querySelector('[data-rank-preview-status]');
      var nameEl = preview.querySelector('[data-rank-preview-name]');
      var xpEl = preview.querySelector('[data-rank-preview-xp]');
      var blurbEl = preview.querySelector('[data-rank-preview-blurb]');
      var nextEl = preview.querySelector('[data-rank-preview-next]');
      if (statusEl) statusEl.textContent = btn.getAttribute('data-rank-status') || '';
      if (nameEl) nameEl.textContent = btn.getAttribute('data-rank-name') || '';
      if (xpEl) xpEl.textContent = btn.getAttribute('data-rank-xp') || '';
      if (blurbEl) blurbEl.textContent = btn.getAttribute('data-rank-blurb') || '';
      if (nextEl) {
        var next = btn.getAttribute('data-rank-next') || '';
        nextEl.textContent = (next && next !== '—') ? ('Leads to ' + next) : '';
      }
    }
    root.addEventListener('click', function (e) {
      var opener = e.target.closest('[data-hw-path-open]');
      if (opener && root.contains(opener)) {
        e.preventDefault();
        openTrack(opener.getAttribute('data-hw-path-open') || '', opener);
        return;
      }
    });
    document.addEventListener('click', function (e) {
      var rankBtn = e.target.closest('[data-hw-path-rank]');
      if (rankBtn) {
        var modal = rankBtn.closest('[data-hw-path-modal]');
        if (modal && modal.classList.contains('is-open')) {
          e.preventDefault();
          applyRankPreview(modal, rankBtn);
          return;
        }
      }
      if (!e.target.closest('[data-hw-path-close]')) return;
      if (!document.querySelector('[data-hw-path-modal].is-open')) return;
      e.preventDefault();
      closeAll();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape') return;
      var open = document.querySelector('[data-hw-path-modal].is-open');
      if (!open) return;
      e.preventDefault();
      closeAll();
    });
  })();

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
      if (window.hwProgressionCelebration && typeof window.hwProgressionCelebration.enqueue === 'function') {
        window.hwProgressionCelebration.enqueue(pending);
      } else {
        var idx = 0;
        var ackList = [];
        var playNext = function () {
          if (idx >= pending.length) return;
          var item = pending[idx++];
          var label = (item.title || 'Badge') + (item.metal ? ' · ' + item.metal : '');
          showToast('Unlocked: ' + label, { unlock: true });
          if (item.key) ackList.push(item.key);
          if (idx < pending.length) {
            window.setTimeout(playNext, 4400);
          }
        };
        playNext();
        var fdAck = new FormData();
        fdAck.append('action', 'hw_progression_ack_unlocks');
        fdAck.append('nonce', root.getAttribute('data-nonce') || '');
        fdAck.append('keys', JSON.stringify(ackList));
        fetch(root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php', {
          method: 'POST',
          credentials: 'same-origin',
          body: fdAck
        }).catch(function () {});
      }
    }
  } catch (err) {
    /* ignore */
  }

  function applyProfileMode(next) {
    root.setAttribute('data-display-mode', next);
    root.classList.toggle('hw-profile--author', next === 'author');
    root.classList.toggle('hw-profile--reader', next === 'reader');

    root.querySelectorAll('[data-hw-profile-mode]').forEach(function (b) {
      var on = b.getAttribute('data-hw-profile-mode') === next;
      b.classList.toggle('is-active', on);
      b.classList.toggle('on', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
      b.disabled = false;
    });

    var pill = root.querySelector('[data-hw-role-pill]');
    if (pill) {
      pill.textContent = next === 'author' ? 'AUTHOR' : 'READER';
      pill.classList.toggle('hw-profile__role-pill--author', next === 'author');
      pill.classList.toggle('hw-profile__role-pill--reader', next === 'reader');
    }

    var grid = root.querySelector('[data-hw-overview-grid]');
    if (grid) {
      grid.classList.toggle('hw-profile__overview-grid--author', next === 'author');
      grid.classList.toggle('hw-profile__overview-grid--reader', next === 'reader');
    }

    // Leaving author mode while on Stories → Overview.
    if (next === 'reader') {
      var storiesPanel = root.querySelector('[data-panel="stories"].is-active');
      if (storiesPanel) {
        activateTab('overview');
      }
    }
  }

  // Reader/Author switch: visitors toggle the subject's dual panes client-side;
  // only the profile owner persists preference via AJAX.
  root.querySelectorAll('.rail-arrow').forEach(function (button) {
    button.addEventListener('click', function () {
      var rail = button.parentElement && button.parentElement.querySelector('[data-rail-scroll]');
      if (!rail) return;
      var items = rail.querySelectorAll('.rail-item');
      var dir = button.classList.contains('is-next') ? 1 : -1;
      var step = 160;
      if (items.length > 1) {
        step = items[1].getBoundingClientRect().left - items[0].getBoundingClientRect().left;
      }
      rail.scrollBy(dir * (step || 160), 0);
    });
  });

  root.querySelectorAll('.rail-wrap').forEach(function (wrap) {
    var scroller = wrap.querySelector('[data-rail-scroll]');
    var prev = wrap.querySelector('.rail-arrow.is-prev');
    var next = wrap.querySelector('.rail-arrow.is-next');
    if (!scroller || !prev || !next) return;
    function syncArrows() {
      var max = scroller.scrollWidth - scroller.clientWidth;
      var more = max > 4;
      prev.hidden = !more || scroller.scrollLeft <= 4;
      next.hidden = !more || scroller.scrollLeft >= max - 4;
    }
    scroller.addEventListener('scroll', syncArrows, { passive: true });
    window.addEventListener('resize', syncArrows);
    syncArrows();
  });

  root.querySelectorAll('[data-hw-profile-mode]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var mode = btn.getAttribute('data-hw-profile-mode');
      if (!mode || mode === root.getAttribute('data-display-mode')) return;
      var isSelf = root.getAttribute('data-self') === '1';

      if (root.getAttribute('data-dual-mode') === '1') {
        applyProfileMode(mode);
        if (!isSelf) return;
        var fdFast = new FormData();
        fdFast.append('action', 'hw_profile_set_display_mode');
        fdFast.append('nonce', root.getAttribute('data-nonce') || '');
        fdFast.append('mode', mode);
        fetch(root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php', {
          method: 'POST',
          credentials: 'same-origin',
          body: fdFast
        }).catch(function () {});
        return;
      }

      if (!isSelf) return;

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

  (function bindFavShelfMode() {
    var shelves = root.querySelectorAll('[data-hw-fav-shelf]');
    if (!shelves.length) return;
    var saved = 'covers';
    try {
      var raw = window.localStorage.getItem('hw_profile_fav_mode');
      if (raw === 'spines' || raw === 'covers') saved = raw;
    } catch (e) {}
    function applyMode(shelf, mode) {
      shelf.setAttribute('data-fav-mode', mode);
      shelf.querySelectorAll('[data-hw-fav-mode]').forEach(function (b) {
        var on = b.getAttribute('data-hw-fav-mode') === mode;
        b.classList.toggle('is-on', on);
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
    }
    shelves.forEach(function (shelf) {
      applyMode(shelf, saved);
      shelf.querySelectorAll('[data-hw-fav-mode]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var mode = btn.getAttribute('data-hw-fav-mode') === 'spines' ? 'spines' : 'covers';
          applyMode(shelf, mode);
          try { window.localStorage.setItem('hw_profile_fav_mode', mode); } catch (e) {}
        });
      });
    });
  })();

  if (root.getAttribute('data-self') !== '1') return;

  var customize = root.querySelector('[data-hw-profile-customize]');
  var customizeBackdrop = root.querySelector('[data-hw-profile-customize-backdrop]');
  function portalCustomizeToBody() {
    /* Escape .hw-profile-shell isolation so the drawer clears the fixed global nav. */
    if (customizeBackdrop && customizeBackdrop.parentElement !== document.body) {
      document.body.appendChild(customizeBackdrop);
    }
    if (customize && customize.parentElement !== document.body) {
      document.body.appendChild(customize);
    }
  }
  function syncCustomizeTheme() {
    if (!customize) return;
    var cStyle = root.getAttribute('data-cos-container') || '';
    if (cStyle) customize.setAttribute('data-cos-container', cStyle);
    else customize.removeAttribute('data-cos-container');
  }
  function openCustomize(sectionId) {
    if (!customize) return;
    portalCustomizeToBody();
    syncCustomizeTheme();
    customize.hidden = false;
    if (customizeBackdrop) customizeBackdrop.hidden = false;
    root.classList.add('is-customizing');
    document.documentElement.classList.add('hw-profile-customize-open');
    document.body.classList.add('hw-profile-customize-open');
    if (sectionId) {
      activateCustomizeSection(sectionId);
    } else {
      var first = customize.querySelector('input, textarea, select, button');
      if (first) first.focus();
    }
  }
  function closeCustomize() {
    if (customize) customize.hidden = true;
    if (customizeBackdrop) customizeBackdrop.hidden = true;
    root.classList.remove('is-customizing');
    document.documentElement.classList.remove('hw-profile-customize-open');
    document.body.classList.remove('hw-profile-customize-open');
  }
  function activateCustomizeSection(id) {
    if (!customize) return;
    customize.querySelectorAll('[data-hw-customize-section]').forEach(function (btn) {
      var active = btn.getAttribute('data-hw-customize-section') === id;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    if (customize.classList.contains('pf-customize-modal')) {
      customize.querySelectorAll('[data-hw-customize-panel]').forEach(function (panel) {
        panel.hidden = panel.getAttribute('data-hw-customize-panel') !== id;
      });
      return;
    }
    var panel = customize.querySelector('[data-hw-customize-panel="' + id + '"]');
    if (panel && typeof panel.scrollIntoView === 'function') {
      panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }

  root.querySelectorAll('[data-hw-profile-toggle-customize]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (customize) {
        if (customize.hidden) openCustomize();
        else closeCustomize();
        return;
      }
      var bannerDetails = root.querySelector('details.pf-banner-edit');
      if (bannerDetails) {
        bannerDetails.open = !bannerDetails.open;
        if (bannerDetails.open) {
          bannerDetails.scrollIntoView({ behavior: 'smooth', block: 'center' });
          var focusEl = bannerDetails.querySelector('button, input, textarea, select');
          if (focusEl) focusEl.focus({ preventScroll: true });
        }
      }
    });
  });
  root.querySelectorAll('[data-hw-profile-customize-close]').forEach(function (btn) {
    btn.addEventListener('click', closeCustomize);
  });
  if (customizeBackdrop) {
    customizeBackdrop.addEventListener('click', closeCustomize);
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && root.classList.contains('is-customizing')) {
      closeCustomize();
    }
  });

  if (customize) {
    customize.querySelectorAll('[data-hw-customize-section]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        activateCustomizeSection(btn.getAttribute('data-hw-customize-section') || 'identity');
      });
    });

    /* Scroll-spy: highlight nav for the section currently in the form viewport. */
    var formScroll = customize.querySelector('.hw-profile__customize-form');
    var sectionNodes = customize.querySelectorAll('[data-hw-customize-panel]');
    if (formScroll && sectionNodes.length && 'IntersectionObserver' in window) {
      var spyLock = false;
      var spyObserver = new IntersectionObserver(
        function (entries) {
          if (spyLock) return;
          var best = null;
          entries.forEach(function (entry) {
            if (!entry.isIntersecting) return;
            if (!best || entry.intersectionRatio > best.intersectionRatio) {
              best = entry;
            }
          });
          if (!best || !best.target) return;
          var id = best.target.getAttribute('data-hw-customize-panel');
          if (!id) return;
          customize.querySelectorAll('[data-hw-customize-section]').forEach(function (btn) {
            btn.classList.toggle('is-active', btn.getAttribute('data-hw-customize-section') === id);
          });
        },
        {
          root: formScroll,
          threshold: [0.15, 0.35, 0.55],
          rootMargin: '-8% 0px -55% 0px'
        }
      );
      sectionNodes.forEach(function (sec) {
        spyObserver.observe(sec);
      });
      var origActivate = activateCustomizeSection;
      activateCustomizeSection = function (id) {
        spyLock = true;
        origActivate(id);
        window.setTimeout(function () {
          spyLock = false;
        }, 450);
      };
    }
  }

  if (window.location.hash === '#customize' && customize && root.getAttribute('data-self') === '1') {
    openCustomize();
  }
  if (window.location.hash === '#customize-appearance') {
    window.location.replace((function () {
      var base = '/settings/#appearance';
      try {
        var a = document.querySelector('a[href*="/settings/"]');
        if (a && a.href) return a.href.indexOf('#') >= 0 ? a.href : a.href.replace(/\/?$/, '/') + '#appearance';
      } catch (err) {}
      return base;
    })());
  }

  var customizeForm = customize ? customize.querySelector('form') : null;
  if (customizeForm) {
    customizeForm.addEventListener('change', function (e) {
      var t = e.target;
      if (!t) return;
      if (t.name === 'featured[]' && t.checked) {
        var checked = customizeForm.querySelectorAll('input[name="featured[]"]:checked');
        if (checked.length > 4) {
          t.checked = false;
          if (typeof showToast === 'function') {
            showToast('Choose up to 4 featured badges');
          }
        }
        return;
      }
      if (t.name === 'selected_stats[]') {
        var checkedStats = customizeForm.querySelectorAll('input[name="selected_stats[]"]:checked');
        if (t.checked && checkedStats.length > 6) {
          t.checked = false;
          if (typeof showToast === 'function') {
            showToast('Choose up to 6 stats');
          }
        } else if (!t.checked && checkedStats.length < 3) {
          t.checked = true;
          if (typeof showToast === 'function') {
            showToast('Keep at least 3 stats');
          }
        }
      }
    });
  }

  var modalScope = customize || root;
  var form = modalScope.querySelector('[data-hw-profile-bio]');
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
    fd.append('currently_writing', val('currently_writing'));
    fd.append('banner_source', val('banner_source') || 'none');
    fd.append('banner_preset', val('banner_preset') || '');
    fd.append('banner_focal_y', val('banner_focal_y') || '40');
    fd.append('banner_veil', radio('banner_veil') || 'medium');
    var themeMatch = (root.className || '').match(/\btheme-([a-z0-9_-]+)\b/);
    var accentMatch = (root.className || '').match(/\baccent-([a-z0-9_-]+)\b/);
    var frameMatch = (root.className || '').match(/\bframe-([a-z0-9_-]+)\b/);
    fd.append('theme', radio('theme') || (themeMatch ? themeMatch[1] : 'ember'));
    fd.append('accent', radio('accent') || (accentMatch ? accentMatch[1] : 'flame'));
    fd.append('frame', radio('frame') || (frameMatch ? frameMatch[1] : 'gold'));
    fd.append('cosmetic_pack', radio('cosmetic_pack') || '');
    fd.append('show_writing', checked('show_writing'));
    fd.append('show_reading', checked('show_reading'));
    fd.append('show_social', checked('show_social'));
    fd.append('show_shelf', checked('show_shelf'));
    fd.append('show_progression_title', checked('show_progression_title'));
    fd.append('progression_title_source', val('progression_title_source') || radio('progression_title_source') || 'display');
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

    var lovesEl = form.querySelector('[name="profile_loves"]');
    if (lovesEl) {
      fd.append('profile_loves', lovesEl.value || '');
      fd.append('profile_obsessed', val('profile_obsessed'));
      fd.append('identity_tags', val('identity_tags'));
      if (form.querySelector('[name="recommend_story_id"]')) {
        fd.append('recommend_story_id', val('recommend_story_id') || '0');
      }
      if (form.querySelector('[name="featured_story_id"]')) {
        fd.append('featured_story_id', val('featured_story_id') || '0');
      }
      fd.append('show_guestbook', checked('show_guestbook'));
      fd.append('show_shelf_public', checked('show_shelf_public'));
    }

    ['reader', 'author'].forEach(function (mode) {
      for (var i = 0; i < 3; i++) {
        var name = 'hero_stats_' + mode + '_' + i;
        if (form.querySelector('[name="' + name + '"]')) {
          fd.append(name, val(name));
        }
      }
    });
    if (form.querySelector('[name="footer_quote"]')) {
      fd.append('footer_quote', val('footer_quote'));
    }
    if (form.querySelector('[name="box_order_reader"]')) {
      fd.append('box_order_reader', val('box_order_reader'));
    }
    if (form.querySelector('[name="box_order_author"]')) {
      fd.append('box_order_author', val('box_order_author'));
    }
    if (form.querySelector('[name="hidden_boxes"]')) {
      fd.append('hidden_boxes', val('hidden_boxes'));
    }
    var borderRadio = form.querySelector('input[name="avatar_frame_id"]:checked');
    if (borderRadio) {
      fd.append('avatar_frame_id', borderRadio.value || '0');
    }
    var selectedStatsInputs = form.querySelectorAll('input[name="selected_stats[]"]:checked');
    if (selectedStatsInputs.length) {
      var selStats = [];
      selectedStatsInputs.forEach(function (cb) {
        selStats.push(cb.value);
        fd.append('selected_stats[]', cb.value);
      });
      fd.append('selected_stats_csv', selStats.join(','));
    }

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

  function refreshEmbersWallet(wallet) {
    if (!wallet) return;
    var bal = root.querySelector('[data-hw-embers-balance]');
    var wispsBal = root.querySelector('[data-hw-wisps-balance]');
    var earn = root.querySelector('[data-hw-embers-earn-remaining]');
    var navBal = document.querySelector('[data-hw-nav-embers-balance]');
    var navWisps = document.querySelector('[data-hw-nav-wisps-balance]');
    var embers = Number(wallet.balance || 0);
    var wisps = Number(wallet.wisps != null ? wallet.wisps : 0);
    if (bal) bal.textContent = String(embers);
    if (wispsBal) wispsBal.textContent = String(wisps);
    if (navBal) navBal.textContent = String(embers);
    if (navWisps) navWisps.textContent = String(wisps);
    if (earn && wallet.earn_cap) earn.textContent = String(wallet.earn_cap.remaining || 0);
    var amountInput = root.querySelector('[data-hw-wisps-amount]');
    if (amountInput) {
      amountInput.disabled = wisps < 1;
      var max = Math.max(1, Math.min(500, wisps || 1));
      amountInput.max = String(max);
      if (Number(amountInput.value || 0) > max) amountInput.value = String(max);
    }
    syncWispsSendEnabled();
  }

  var transferRecipientId = 0;
  var lookupTimer = null;

  function syncWispsSendEnabled() {
    var sendBtn = root.querySelector('[data-hw-wisps-send]');
    var tos = root.querySelector('[data-hw-wisps-tos]');
    var amountInput = root.querySelector('[data-hw-wisps-amount]');
    if (!sendBtn) return;
    var amount = amountInput ? parseInt(amountInput.value || '0', 10) : 0;
    var wispsBal = root.querySelector('[data-hw-wisps-balance]');
    var wisps = wispsBal ? parseInt(wispsBal.textContent || '0', 10) : 0;
    sendBtn.disabled = !(
      transferRecipientId > 0 &&
      amount >= 1 &&
      amount <= wisps &&
      tos &&
      tos.checked
    );
  }

  function escapeHtml(str) {
    return String(str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function renderWispsLookup(user) {
    var host = root.querySelector('[data-hw-wisps-lookup]');
    if (!host) return;
    if (!user) {
      host.hidden = true;
      host.innerHTML = '';
      transferRecipientId = 0;
      syncWispsSendEnabled();
      return;
    }
    transferRecipientId = Number(user.id || 0);
    var stories = Number(user.story_count || 0);
    var storiesLabel = stories === 1 ? '1 story' : stories + ' stories';
    var joined = user.joined ? ('Joined ' + String(user.joined)) : '';
    var avatar = escapeHtml(user.avatar || '');
    host.hidden = false;
    host.innerHTML =
      '<div class="hw-embers-wallet__recipient">' +
      '<img class="hw-embers-wallet__recipient-avatar" src="' + avatar + '" alt="" width="48" height="48" />' +
      '<div class="hw-embers-wallet__recipient-meta">' +
      '<strong>' + escapeHtml(user.display_name) + '</strong>' +
      '<span>@' + escapeHtml(user.login) + '</span>' +
      '<small>' + escapeHtml(storiesLabel + (joined ? ' · ' + joined : '')) + '</small>' +
      '</div></div>';
    syncWispsSendEnabled();
  }

  function lookupWispsUser(username) {
    var msg = root.querySelector('[data-hw-embers-msg]');
    var q = String(username || '').replace(/^@/, '').trim();
    if (q.length < 2) {
      renderWispsLookup(null);
      return;
    }
    var fd = new FormData();
    fd.append('action', 'hw_wisps_lookup_user');
    fd.append('nonce', root.getAttribute('data-nonce') || '');
    fd.append('username', q);
    fetch(root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php', {
      method: 'POST',
      credentials: 'same-origin',
      body: fd
    })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (json && json.success && json.data && json.data.user) {
          if (msg) msg.hidden = true;
          renderWispsLookup(json.data.user);
        } else {
          renderWispsLookup(null);
          if (msg) {
            msg.hidden = false;
            msg.textContent = (json && json.data && json.data.message) || 'User not found.';
          }
        }
      })
      .catch(function () {
        renderWispsLookup(null);
      });
  }

  var embersWallet = root.querySelector('[data-hw-embers-wallet]');
  if (embersWallet && root.getAttribute('data-self') === '1') {
    var transferForm = embersWallet.querySelector('[data-hw-wisps-transfer]');
    var usernameInput = embersWallet.querySelector('[data-hw-wisps-username]');
    var amountInput = embersWallet.querySelector('[data-hw-wisps-amount]');
    var tosInput = embersWallet.querySelector('[data-hw-wisps-tos]');

    if (usernameInput) {
      usernameInput.addEventListener('input', function () {
        transferRecipientId = 0;
        syncWispsSendEnabled();
        clearTimeout(lookupTimer);
        lookupTimer = setTimeout(function () {
          lookupWispsUser(usernameInput.value);
        }, 350);
      });
      usernameInput.addEventListener('blur', function () {
        clearTimeout(lookupTimer);
        lookupWispsUser(usernameInput.value);
      });
    }
    if (amountInput) {
      amountInput.addEventListener('input', syncWispsSendEnabled);
    }
    if (tosInput) {
      tosInput.addEventListener('change', syncWispsSendEnabled);
    }

    if (transferForm) {
      transferForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var sendBtn = transferForm.querySelector('[data-hw-wisps-send]');
        var msg = embersWallet.querySelector('[data-hw-embers-msg]');
        if (!sendBtn || sendBtn.disabled || transferRecipientId <= 0) return;
        var amount = amountInput ? parseInt(amountInput.value || '0', 10) : 0;
        if (amount < 1) return;
        var fd = new FormData();
        fd.append('action', 'hw_wisps_transfer');
        fd.append('nonce', root.getAttribute('data-nonce') || '');
        fd.append('to_user_id', String(transferRecipientId));
        fd.append('amount', String(amount));
        fd.append('tos_accepted', '1');
        sendBtn.disabled = true;
        fetch(root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php', {
          method: 'POST',
          credentials: 'same-origin',
          body: fd
        })
          .then(function (r) { return r.json(); })
          .then(function (json) {
            if (msg) {
              msg.hidden = false;
              msg.textContent = json && json.success
                ? ((json.data && json.data.message) || 'Sent.')
                : ((json && json.data && json.data.message) || 'Transfer failed.');
            }
            if (json && json.data && json.data.wallet) {
              refreshEmbersWallet(json.data.wallet);
            }
            if (json && json.success) {
              if (tosInput) tosInput.checked = false;
              if (usernameInput) usernameInput.value = '';
              renderWispsLookup(null);
            }
            syncWispsSendEnabled();
          })
          .catch(function () {
            if (msg) {
              msg.hidden = false;
              msg.textContent = 'Transfer failed.';
            }
            syncWispsSendEnabled();
          });
      });
    }
  }

  root.querySelectorAll('[data-hw-hearth-shelf]').forEach(function (shelf) {
    shelf.addEventListener('click', function (e) {
      var tab = e.target.closest('[data-hw-shelf-tab]');
      if (!tab || !shelf.contains(tab)) return;
      var key = tab.getAttribute('data-hw-shelf-tab');
      shelf.querySelectorAll('[data-hw-shelf-tab]').forEach(function (btn) {
        var on = btn === tab;
        btn.classList.toggle('is-active', on);
        btn.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      shelf.querySelectorAll('[data-hw-shelf-panel]').forEach(function (panel) {
        var on = panel.getAttribute('data-hw-shelf-panel') === key;
        panel.classList.toggle('is-active', on);
        if (on) panel.removeAttribute('hidden');
        else panel.setAttribute('hidden', '');
      });
    });
  });

  var guestbook = root.querySelector('[data-hw-guestbook]');
  if (guestbook) {
    var gbForm = guestbook.querySelector('[data-hw-guestbook-form]');
    if (gbForm) {
      gbForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var bodyEl = gbForm.querySelector('textarea[name="body"]');
        var body = bodyEl ? (bodyEl.value || '').trim() : '';
        if (!body) return;
        var fd = new FormData();
        fd.append('action', 'hw_profile_guestbook_post');
        fd.append('nonce', root.getAttribute('data-nonce') || '');
        fd.append('profile_user_id', guestbook.getAttribute('data-profile-user') || '');
        fd.append('body', body);
        var submit = gbForm.querySelector('[type="submit"]');
        if (submit) submit.disabled = true;
        fetch(root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php', {
          method: 'POST',
          credentials: 'same-origin',
          body: fd
        })
          .then(function (r) { return r.json(); })
          .then(function (json) {
            if (json && json.success) {
              window.location.reload();
            } else {
              showToast((json && json.data && json.data.message) || 'Could not post note');
              if (submit) submit.disabled = false;
            }
          })
          .catch(function () {
            showToast('Could not post note');
            if (submit) submit.disabled = false;
          });
      });
    }
    guestbook.addEventListener('click', function (e) {
      var del = e.target.closest('[data-hw-guestbook-delete]');
      if (!del) return;
      e.preventDefault();
      var noteId = del.getAttribute('data-hw-guestbook-delete');
      if (!noteId || !window.confirm('Remove this note?')) return;
      var fd = new FormData();
      fd.append('action', 'hw_profile_guestbook_delete');
      fd.append('nonce', root.getAttribute('data-nonce') || '');
      fd.append('note_id', noteId);
      del.disabled = true;
      fetch(root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php', {
        method: 'POST',
        credentials: 'same-origin',
        body: fd
      })
        .then(function (r) { return r.json(); })
        .then(function (json) {
          if (json && json.success) {
            var note = del.closest('.hw-profile__guestbook-note');
            if (note) note.remove();
          } else {
            del.disabled = false;
            showToast((json && json.data && json.data.message) || 'Could not remove');
          }
        })
        .catch(function () {
          del.disabled = false;
          showToast('Could not remove');
        });
    });
  }

  (function bindAvatarUpload() {
    var pick = modalScope.querySelector('[data-hw-avatar-pick]');
    var fileInput = modalScope.querySelector('[data-hw-avatar-file]');
    if (!pick || !fileInput) return;
    var msgEl = modalScope.querySelector('[data-hw-avatar-msg]');
    var previewImg = modalScope.querySelector('[data-hw-avatar-preview-img]');
    var previewInit = modalScope.querySelector('[data-hw-avatar-preview-initials]');

    function setAvatarMsg(text, isError) {
      if (!msgEl) return;
      if (!text) {
        msgEl.hidden = true;
        msgEl.textContent = '';
        return;
      }
      msgEl.hidden = false;
      msgEl.textContent = text;
      msgEl.classList.toggle('is-error', !!isError);
    }

    pick.addEventListener('click', function () {
      fileInput.click();
    });
    fileInput.addEventListener('change', function () {
      if (!fileInput.files || !fileInput.files[0]) return;
      var fd = new FormData();
      fd.append('action', 'hw_profile_upload_avatar');
      fd.append('nonce', root.getAttribute('data-nonce') || '');
      fd.append('avatar', fileInput.files[0]);
      setAvatarMsg('Uploading…', false);
      pick.disabled = true;
      fetch(root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php', {
        method: 'POST',
        credentials: 'same-origin',
        body: fd
      })
        .then(function (r) { return r.json(); })
        .then(function (json) {
          pick.disabled = false;
          fileInput.value = '';
          if (json && json.success && json.data && json.data.url) {
            var nextUrl = json.data.url;
            if (previewImg) {
              previewImg.src = nextUrl;
              previewImg.hidden = false;
            }
            if (previewInit) previewInit.hidden = true;
            var headAv = root.querySelector('.pf-av-in');
            if (headAv) {
              var img = headAv.querySelector('img');
              if (!img) {
                headAv.textContent = '';
                img = document.createElement('img');
                img.alt = '';
                headAv.appendChild(img);
              }
              img.src = nextUrl;
            }
            setAvatarMsg('Profile picture updated.', false);
            showToast('Profile picture updated');
          } else {
            setAvatarMsg((json && json.data && json.data.message) || 'Could not upload picture.', true);
          }
        })
        .catch(function () {
          pick.disabled = false;
          fileInput.value = '';
          setAvatarMsg('Could not upload picture.', true);
        });
    });
  })();

  (function bindBorderPicker() {
    var borderRadios = modalScope.querySelectorAll('[data-hw-border-opt]');
    if (!borderRadios.length) return;
    borderRadios.forEach(function (radio) {
      radio.addEventListener('change', function () {
        borderRadios.forEach(function (r) {
          var lbl = r.closest('.pf-border-opt');
          if (lbl) lbl.classList.toggle('is-selected', r.checked);
        });
      });
    });
  })();

  (function bindInlineLayoutEditor() {
    var toggleBtn = root.querySelector('[data-hw-profile-edit-layout]');
    var bar = root.querySelector('[data-hw-layout-bar]');
    var saveBtn = root.querySelector('[data-hw-layout-save]');
    var cancelBtn = root.querySelector('[data-hw-layout-cancel]');
    var resetBtn = root.querySelector('[data-hw-layout-reset]');
    if (!toggleBtn || !bar) return;

    var editing = false;
    var snapshot = null;
    var dragTile = null;

    function getGrids() {
      return Array.prototype.slice.call(root.querySelectorAll('[data-hw-bento-grid]'));
    }

    function getTileSpan(tile) {
      var raw = parseInt(tile.getAttribute('data-hw-box-span') || '0', 10);
      if (raw === 1 || raw === 2 || raw === 3) return raw;
      if (tile.classList.contains('span-3')) return 3;
      if (tile.classList.contains('span-2')) return 2;
      return 1;
    }

    function applyTileSpan(tile, span) {
      var n = (span === 1 || span === 2 || span === 3) ? span : 1;
      tile.setAttribute('data-hw-box-span', String(n));
      tile.classList.remove('span-1', 'span-2', 'span-3');
      tile.classList.add('span-' + n);
      var boxKey = tile.getAttribute('data-hw-box') || '';
      if (boxKey === 'featured') {
        tile.classList.toggle('row-2', n >= 2);
      } else if (boxKey === 'quote' || boxKey === 'note') {
        tile.classList.toggle('row-2', n === 1);
      }
      tile.querySelectorAll('[data-hw-tile-span]').forEach(function (btn) {
        var bSpan = parseInt(btn.getAttribute('data-hw-tile-span') || '1', 10);
        var active = bSpan === n;
        btn.classList.toggle('is-active', active);
        btn.setAttribute('aria-pressed', active ? 'true' : 'false');
      });
    }

    function captureSnapshot() {
      var snap = {};
      getGrids().forEach(function (grid) {
        var mode = grid.getAttribute('data-hw-bento-grid');
        snap[mode] = Array.prototype.slice.call(grid.querySelectorAll('.bento-tile[data-hw-box]')).map(function (tile) {
          return {
            el: tile,
            hidden: tile.classList.contains('is-layout-hidden'),
            span: getTileSpan(tile)
          };
        });
      });
      return snap;
    }

    function restoreSnapshot(snap) {
      if (!snap) return;
      getGrids().forEach(function (grid) {
        var mode = grid.getAttribute('data-hw-bento-grid');
        var list = snap[mode];
        if (!list) return;
        var trailing = Array.prototype.slice.call(grid.children).filter(function (ch) {
          return !ch.hasAttribute('data-hw-box');
        });
        list.forEach(function (entry) {
          grid.appendChild(entry.el);
          entry.el.classList.toggle('is-layout-hidden', entry.hidden);
          if (entry.hidden) entry.el.setAttribute('data-hw-box-hidden', '1');
          else entry.el.removeAttribute('data-hw-box-hidden');
          applyTileSpan(entry.el, entry.span);
          updateTileHandle(entry.el);
        });
        trailing.forEach(function (el) {
          grid.appendChild(el);
        });
      });
    }

    function updateTileHandle(tile) {
      var btn = tile.querySelector('[data-hw-tile-toggle-vis]');
      if (btn) {
        var isHidden = tile.classList.contains('is-layout-hidden');
        btn.textContent = isHidden ? 'Show' : 'Hide';
      }
      var curSpan = getTileSpan(tile);
      tile.querySelectorAll('[data-hw-tile-span]').forEach(function (sBtn) {
        var bSpan = parseInt(sBtn.getAttribute('data-hw-tile-span') || '1', 10);
        var active = bSpan === curSpan;
        sBtn.classList.toggle('is-active', active);
        sBtn.setAttribute('aria-pressed', active ? 'true' : 'false');
      });
    }

    function ensureHandles() {
      getGrids().forEach(function (grid) {
        if (!grid.getAttribute('data-hw-grid-drop-bound')) {
          grid.setAttribute('data-hw-grid-drop-bound', '1');
          grid.addEventListener('dragover', function (e) {
            if (!editing || !dragTile || dragTile.parentElement !== grid) return;
            if (e.target === grid) {
              e.preventDefault();
              if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
            }
          });
          grid.addEventListener('drop', function (e) {
            if (!editing || !dragTile || dragTile.parentElement !== grid) return;
            if (e.target !== grid) return;
            e.preventDefault();
            var tiles = Array.prototype.slice.call(grid.querySelectorAll('.bento-tile[data-hw-box]'));
            var lastTile = tiles[tiles.length - 1];
            if (lastTile && lastTile !== dragTile) {
              grid.insertBefore(dragTile, lastTile.nextSibling);
            }
          });
        }

        grid.querySelectorAll('.bento-tile[data-hw-box]').forEach(function (tile) {
          if (tile.querySelector('.pf-edit-handle-bar')) {
            updateTileHandle(tile);
            return;
          }
          var handle = document.createElement('div');
          handle.className = 'pf-edit-handle-bar';
          var label = tile.getAttribute('aria-label') || tile.getAttribute('data-hw-box') || 'Box';
          handle.innerHTML =
            '<span class="pf-edit-grip" aria-hidden="true">⋮⋮</span>' +
            '<span class="pf-edit-title"></span>' +
            '<div class="pf-edit-btns">' +
              '<span class="pf-edit-size-group" role="group" aria-label="Tile width">' +
                '<button type="button" class="pf-edit-mini" data-hw-tile-span="1" title="Compact (1 column)" aria-pressed="false">1×</button>' +
                '<button type="button" class="pf-edit-mini" data-hw-tile-span="2" title="Wide (2 columns)" aria-pressed="false">2×</button>' +
                '<button type="button" class="pf-edit-mini" data-hw-tile-span="3" title="Full width" aria-pressed="false">Full</button>' +
              '</span>' +
              '<button type="button" class="pf-edit-mini" data-hw-tile-nudge="prev" aria-label="Move earlier">←</button>' +
              '<button type="button" class="pf-edit-mini" data-hw-tile-nudge="next" aria-label="Move later">→</button>' +
              '<button type="button" class="pf-edit-mini" data-hw-tile-toggle-vis>Hide</button>' +
            '</div>';
          handle.querySelector('.pf-edit-title').textContent = label;
          tile.insertBefore(handle, tile.firstChild);
          updateTileHandle(tile);

          handle.addEventListener('click', function (e) {
            var spanBtn = e.target.closest('[data-hw-tile-span]');
            if (spanBtn) {
              e.preventDefault();
              e.stopPropagation();
              var nextSpan = parseInt(spanBtn.getAttribute('data-hw-tile-span') || '1', 10);
              applyTileSpan(tile, nextSpan);
              return;
            }
            var nudge = e.target.closest('[data-hw-tile-nudge]');
            if (nudge) {
              e.preventDefault();
              e.stopPropagation();
              var dir = nudge.getAttribute('data-hw-tile-nudge');
              var tiles = Array.prototype.slice.call(grid.querySelectorAll('.bento-tile[data-hw-box]'));
              var idx = tiles.indexOf(tile);
              if (dir === 'prev' && idx > 0) {
                grid.insertBefore(tile, tiles[idx - 1]);
              } else if (dir === 'next' && idx >= 0 && idx < tiles.length - 1) {
                grid.insertBefore(tiles[idx + 1], tile);
              }
              return;
            }
            var visBtn = e.target.closest('[data-hw-tile-toggle-vis]');
            if (visBtn) {
              e.preventDefault();
              e.stopPropagation();
              var nowHidden = !tile.classList.contains('is-layout-hidden');
              tile.classList.toggle('is-layout-hidden', nowHidden);
              if (nowHidden) tile.setAttribute('data-hw-box-hidden', '1');
              else tile.removeAttribute('data-hw-box-hidden');
              updateTileHandle(tile);
            }
          });

          tile.addEventListener('dragstart', function (e) {
            if (!editing) { e.preventDefault(); return; }
            dragTile = tile;
            tile.classList.add('is-dragging');
            if (e.dataTransfer) {
              e.dataTransfer.effectAllowed = 'move';
              e.dataTransfer.setData('text/plain', tile.getAttribute('data-hw-box') || '');
            }
          });
          tile.addEventListener('dragend', function () {
            if (dragTile) dragTile.classList.remove('is-dragging');
            dragTile = null;
            root.querySelectorAll('.bento-tile.is-drop-target').forEach(function (el) {
              el.classList.remove('is-drop-target');
            });
          });
          tile.addEventListener('dragover', function (e) {
            if (!editing || !dragTile || dragTile === tile || dragTile.parentElement !== tile.parentElement) return;
            e.preventDefault();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
            tile.classList.add('is-drop-target');
          });
          tile.addEventListener('dragleave', function () {
            tile.classList.remove('is-drop-target');
          });
          tile.addEventListener('drop', function (e) {
            if (!editing || !dragTile || dragTile === tile || dragTile.parentElement !== tile.parentElement) return;
            e.preventDefault();
            tile.classList.remove('is-drop-target');
            var parent = tile.parentElement;
            var rect = tile.getBoundingClientRect();
            var insertAfter = (e.clientX - rect.left) > (rect.width / 2);
            if (insertAfter) {
              parent.insertBefore(dragTile, tile.nextSibling);
            } else {
              parent.insertBefore(dragTile, tile);
            }
          });
        });
      });
    }

    function setEditMode(on) {
      editing = !!on;
      root.classList.toggle('is-editing-layout', editing);
      bar.hidden = !editing;
      toggleBtn.setAttribute('aria-pressed', editing ? 'true' : 'false');
      toggleBtn.classList.toggle('is-active', editing);
      if (editing) {
        snapshot = captureSnapshot();
        ensureHandles();
      }
      getGrids().forEach(function (grid) {
        grid.querySelectorAll('.bento-tile[data-hw-box]').forEach(function (tile) {
          tile.setAttribute('draggable', editing ? 'true' : 'false');
        });
      });
    }

    toggleBtn.addEventListener('click', function () {
      if (editing) {
        restoreSnapshot(snapshot);
        setEditMode(false);
      } else {
        setEditMode(true);
      }
    });

    if (cancelBtn) {
      cancelBtn.addEventListener('click', function () {
        restoreSnapshot(snapshot);
        setEditMode(false);
      });
    }

    if (resetBtn) {
      resetBtn.addEventListener('click', function () {
        var activeMode = root.getAttribute('data-display-mode') || 'reader';
        var grid = root.querySelector('[data-hw-bento-grid="' + activeMode + '"]');
        if (!grid) return;
        grid.querySelectorAll('.bento-tile[data-hw-box]').forEach(function (tile) {
          var defSpan = parseInt(tile.getAttribute('data-hw-box-default-span') || '1', 10);
          tile.classList.remove('is-layout-hidden');
          tile.removeAttribute('data-hw-box-hidden');
          applyTileSpan(tile, defSpan);
          updateTileHandle(tile);
        });
        showToast('Tile widths reset — click Save layout to keep');
      });
    }

    if (saveBtn) {
      saveBtn.addEventListener('click', function () {
        var fd = new FormData();
        fd.append('action', 'hw_profile_save_layout');
        fd.append('nonce', root.getAttribute('data-nonce') || '');
        var hiddenTokens = [];
        var spansPayload = { reader: {}, author: {} };
        getGrids().forEach(function (grid) {
          var mode = grid.getAttribute('data-hw-bento-grid');
          var keys = [];
          grid.querySelectorAll('.bento-tile[data-hw-box]').forEach(function (tile) {
            var k = tile.getAttribute('data-hw-box');
            if (!k) return;
            keys.push(k);
            if (spansPayload[mode]) {
              spansPayload[mode][k] = getTileSpan(tile);
            }
            if (tile.classList.contains('is-layout-hidden')) {
              hiddenTokens.push(mode + '_' + k);
            }
          });
          fd.append('box_order_' + mode, keys.join(','));
          var hiddenInputOrder = form ? form.querySelector('[data-hw-box-order-input="' + mode + '"]') : null;
          if (hiddenInputOrder) hiddenInputOrder.value = keys.join(',');
        });
        fd.append('hidden_boxes', hiddenTokens.join(','));
        fd.append('box_spans', JSON.stringify(spansPayload));
        var hiddenBoxesInput = form ? form.querySelector('[data-hw-hidden-boxes-input]') : null;
        if (hiddenBoxesInput) hiddenBoxesInput.value = hiddenTokens.join(',');

        saveBtn.disabled = true;
        fetch(root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php', {
          method: 'POST',
          credentials: 'same-origin',
          body: fd
        })
          .then(function (r) { return r.json(); })
          .then(function (json) {
            saveBtn.disabled = false;
            if (json && json.success) {
              snapshot = captureSnapshot();
              setEditMode(false);
              showToast('Layout saved');
            } else {
              showToast((json && json.data && json.data.message) || 'Could not save layout');
            }
          })
          .catch(function () {
            saveBtn.disabled = false;
            showToast('Could not save layout');
          });
      });
    }
  })();

  (function bindUserStatsPicker() {
    var card = root.querySelector('[data-hw-user-stats-card]');
    if (!card) return;
    var toggle = card.querySelector('[data-hw-stats-edit-toggle]');
    var picker = card.querySelector('[data-hw-stats-picker]');
    var rowsHost = card.querySelector('[data-hw-user-stats-rows]');
    var countEl = card.querySelector('[data-hw-stats-count]');
    var cancelBtn = card.querySelector('[data-hw-stats-cancel]');
    var saveBtn = card.querySelector('[data-hw-stats-save]');
    if (!toggle || !picker || !rowsHost) return;

    var statsMap = {};
    try {
      statsMap = JSON.parse(card.getAttribute('data-hw-stats-map') || '{}') || {};
    } catch (err) {
      statsMap = {};
    }

    function getInlineInputs() {
      return Array.prototype.slice.call(picker.querySelectorAll('[data-hw-inline-stat-opt]'));
    }

    function currentDisplayedKeys() {
      return Array.prototype.slice.call(rowsHost.querySelectorAll('[data-hw-stat-key]')).map(function (el) {
        return el.getAttribute('data-hw-stat-key') || '';
      }).filter(Boolean);
    }

    function syncCount() {
      var checkedCount = getInlineInputs().filter(function (cb) { return cb.checked; }).length;
      if (countEl) countEl.textContent = checkedCount + '/6';
      if (saveBtn) saveBtn.disabled = checkedCount < 3 || checkedCount > 6;
    }

    function setOpen(open) {
      picker.hidden = !open;
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      toggle.classList.toggle('is-active', open);
      if (open) {
        var activeKeys = currentDisplayedKeys();
        getInlineInputs().forEach(function (cb) {
          cb.checked = activeKeys.indexOf(cb.value) >= 0;
        });
        syncCount();
      }
    }

    toggle.addEventListener('click', function () {
      setOpen(picker.hidden);
    });

    if (cancelBtn) {
      cancelBtn.addEventListener('click', function () {
        setOpen(false);
      });
    }

    picker.addEventListener('change', function (e) {
      var cb = e.target;
      if (!cb || !cb.matches('[data-hw-inline-stat-opt]')) return;
      var checked = getInlineInputs().filter(function (el) { return el.checked; });
      if (cb.checked && checked.length > 6) {
        cb.checked = false;
        showToast('Choose up to 6 stats');
      } else if (!cb.checked && checked.length < 3) {
        cb.checked = true;
        showToast('Keep at least 3 stats');
      }
      syncCount();
    });

    if (saveBtn) {
      saveBtn.addEventListener('click', function () {
        var chosen = getInlineInputs().filter(function (el) { return el.checked; }).map(function (el) { return el.value; });
        if (chosen.length < 3 || chosen.length > 6) {
          showToast('Choose between 3 and 6 stats');
          return;
        }
        var fd = new FormData();
        fd.append('action', 'hw_profile_save_selected_stats');
        fd.append('nonce', root.getAttribute('data-nonce') || '');
        chosen.forEach(function (k) {
          fd.append('stats[]', k);
        });
        saveBtn.disabled = true;
        fetch(root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php', {
          method: 'POST',
          credentials: 'same-origin',
          body: fd
        })
          .then(function (r) { return r.json(); })
          .then(function (json) {
            saveBtn.disabled = false;
            if (!json || !json.success) {
              showToast((json && json.data && json.data.message) || 'Could not update stats');
              return;
            }
            var saved = (json.data && Array.isArray(json.data.stats)) ? json.data.stats : chosen;
            rowsHost.textContent = '';
            saved.forEach(function (k) {
              var info = statsMap[k];
              if (!info) return;
              var row = document.createElement('div');
              row.className = 'side-row';
              row.setAttribute('data-hw-stat-key', k);
              var labelEl = document.createElement('span');
              labelEl.textContent = info.label || k;
              var valEl = document.createElement('b');
              valEl.textContent = info.value || '0';
              row.appendChild(labelEl);
              row.appendChild(valEl);
              rowsHost.appendChild(row);
            });
            if (form) {
              form.querySelectorAll('input[name="selected_stats[]"]').forEach(function (mcb) {
                mcb.checked = saved.indexOf(mcb.value) >= 0;
              });
            }
            setOpen(false);
            showToast((json.data && json.data.message) || 'Stats updated');
          })
          .catch(function () {
            saveBtn.disabled = false;
            showToast('Could not update stats');
          });
      });
    }
  })();

  (function bindBoxLayoutControls() {
    var lists = modalScope.querySelectorAll('[data-hw-box-list]');
    if (!lists.length) return;
    var hiddenInput = form.querySelector('[data-hw-hidden-boxes-input]');

    function syncBoxInputs() {
      lists.forEach(function (list) {
        var modeKey = list.getAttribute('data-hw-box-list');
        var orderInput = form.querySelector('[data-hw-box-order-input="' + modeKey + '"]');
        var keys = [];
        list.querySelectorAll('[data-hw-box-key]').forEach(function (li) {
          var k = li.getAttribute('data-hw-box-key');
          if (k) keys.push(k);
        });
        if (orderInput) orderInput.value = keys.join(',');
      });
      if (hiddenInput) {
        var hiddenKeys = [];
        modalScope.querySelectorAll('[data-hw-box-visible]').forEach(function (cb) {
          if (!cb.checked) {
            var tok = cb.getAttribute('data-hw-box-visible');
            if (tok) hiddenKeys.push(tok);
          }
        });
        hiddenInput.value = hiddenKeys.join(',');
      }
    }

    lists.forEach(function (list) {
      list.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-hw-box-move]');
        if (!btn || !list.contains(btn)) return;
        var item = btn.closest('[data-hw-box-key]');
        if (!item) return;
        var dir = btn.getAttribute('data-hw-box-move');
        if (dir === 'up' && item.previousElementSibling) {
          list.insertBefore(item, item.previousElementSibling);
          syncBoxInputs();
        } else if (dir === 'down' && item.nextElementSibling) {
          list.insertBefore(item.nextElementSibling, item);
          syncBoxInputs();
        }
      });
      list.addEventListener('change', function (e) {
        if (e.target && e.target.matches('[data-hw-box-visible]')) {
          syncBoxInputs();
        }
      });
    });
    syncBoxInputs();
  })();

  (function bindBannerCustomize() {
    var fieldset = modalScope.querySelector('[data-hw-profile-banner-customize]');
    if (!fieldset) return;

    var hero = root.querySelector('[data-hw-profile-hero]');
    var sourceInput = fieldset.querySelector('[data-hw-banner-source]');
    var presetInput = fieldset.querySelector('[data-hw-banner-preset]');
    var attachmentInput = fieldset.querySelector('[data-hw-banner-attachment-id]');
    var previewWrap = fieldset.querySelector('[data-hw-banner-preview]');
    var previewImg = fieldset.querySelector('[data-hw-banner-preview-img]');
    var focalInput = fieldset.querySelector('[data-hw-banner-focal]');
    var focalLabel = fieldset.querySelector('[data-hw-banner-focal-label]');
    var fileInput = fieldset.querySelector('[data-hw-banner-file]');
    var uploadPick = fieldset.querySelector('[data-hw-banner-upload-pick]');
    var uploadRemove = fieldset.querySelector('[data-hw-banner-upload-remove]');
    var msgEl = fieldset.querySelector('[data-hw-banner-msg]');

    function currentVeil() {
      var checked = fieldset.querySelector('[name="banner_veil"]:checked');
      return checked ? checked.value : 'medium';
    }

    function currentFocal() {
      return focalInput ? parseInt(focalInput.value || '40', 10) : 40;
    }

    function setMsg(text, isError) {
      if (!msgEl) return;
      if (!text) {
        msgEl.hidden = true;
        msgEl.textContent = '';
        return;
      }
      msgEl.hidden = false;
      msgEl.textContent = text;
      msgEl.classList.toggle('is-error', !!isError);
    }

    function setPresetActive(btn) {
      fieldset.querySelectorAll('[data-hw-banner-pick]').forEach(function (b) {
        var on = b === btn;
        b.classList.toggle('is-active', on);
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
    }

    function applyVeilClasses(veil) {
      if (hero) {
        hero.classList.remove('hw-profile__hero--veil-low', 'hw-profile__hero--veil-medium', 'hw-profile__hero--veil-high');
        hero.classList.add('hw-profile__hero--veil-' + veil);
        hero.setAttribute('data-banner-veil', veil);
      }
      fieldset.setAttribute('data-banner-veil-preview', veil);
    }

    function applyPreview(url, preset) {
      var focal = currentFocal();
      var veil = currentVeil();
      preset = preset || 'walnut';
      if (previewWrap && previewImg) {
        previewWrap.hidden = !url && !preset;
        previewWrap.setAttribute('data-banner-preset', preset);
        var hasValidUrl = !!url && (url.indexOf('http') === 0 || url.indexOf('/') === 0 || url.indexOf('data:') === 0) && sourceInput && sourceInput.value === 'upload';
        if (hasValidUrl) {
          previewImg.onerror = function () { previewImg.hidden = true; };
          previewImg.src = url;
          previewImg.hidden = false;
          previewImg.style.objectPosition = 'center ' + focal + '%';
        } else {
          previewImg.removeAttribute('src');
          previewImg.hidden = true;
        }
      }
      if (hero) {
        var cleanPreset = preset.replace(/[^a-z0-9_-]/g, '') || 'walnut';
        Array.prototype.slice.call(hero.classList).forEach(function (name) {
          if (name.indexOf('hw-profile__hero--preset-') === 0 || name.indexOf('steam-backdrop--') === 0) {
            hero.classList.remove(name);
          }
        });
        hero.classList.add('hw-profile__hero--preset-' + cleanPreset);
        hero.classList.add('steam-backdrop--' + cleanPreset);
        hero.setAttribute('data-banner-preset', cleanPreset);
        var bgMedia = hero.querySelector('.steam-bg-media');
        var bgArt = hero.querySelector('.steam-bg-art');
        if (url && sourceInput && sourceInput.value === 'upload') {
          hero.classList.add('has-media');
          hero.style.setProperty('--hw-banner-image', 'url("' + url.replace(/"/g, '\\"') + '")');
          hero.style.backgroundImage = '';
          if (bgMedia) {
            bgMedia.src = url;
            bgMedia.hidden = false;
            bgMedia.style.objectPosition = 'center ' + focal + '%';
          }
          if (bgArt) bgArt.hidden = true;
        } else {
          hero.classList.remove('has-media');
          hero.style.removeProperty('--hw-banner-image');
          hero.style.backgroundImage = '';
          if (bgMedia) {
            bgMedia.removeAttribute('src');
            bgMedia.hidden = true;
          }
          if (bgArt) bgArt.hidden = false;
        }
        hero.style.setProperty('--hw-banner-focal', focal + '%');
        hero.setAttribute('data-banner-focal', String(focal));
        applyVeilClasses(veil);
      }
    }

    fieldset.addEventListener('click', function (e) {
      var pick = e.target.closest('[data-hw-banner-pick]');
      if (!pick || !fieldset.contains(pick)) return;
      e.preventDefault();
      setPresetActive(pick);
      if (pick.getAttribute('data-hw-banner-pick') === 'none') {
        if (sourceInput) sourceInput.value = 'none';
        if (presetInput) presetInput.value = '';
        if (uploadRemove) uploadRemove.hidden = true;
        applyPreview('', 'walnut');
        return;
      }
      var key = pick.getAttribute('data-hw-banner-preset-key') || '';
      var url = pick.getAttribute('data-hw-banner-preset-url') || '';
      if (sourceInput) sourceInput.value = 'preset';
      if (presetInput) presetInput.value = key;
      if (uploadRemove) uploadRemove.hidden = true;
      applyPreview(url, key);
    });

    if (focalInput) {
      focalInput.addEventListener('input', function () {
        var focal = currentFocal();
        if (focalLabel) {
          focalLabel.textContent = focal + '% from top';
        }
        if (previewImg) {
          previewImg.style.objectPosition = 'center ' + focal + '%';
        }
        if (hero) {
          hero.style.setProperty('--hw-banner-focal', focal + '%');
          hero.setAttribute('data-banner-focal', String(focal));
          var bgMediaEl = hero.querySelector('.steam-bg-media');
          if (bgMediaEl) bgMediaEl.style.objectPosition = 'center ' + focal + '%';
        }
      });
    }

    fieldset.querySelectorAll('[data-hw-banner-veil]').forEach(function (radio) {
      radio.addEventListener('change', function () {
        applyVeilClasses(currentVeil());
      });
    });

    if (uploadPick && fileInput) {
      uploadPick.addEventListener('click', function () {
        fileInput.click();
      });
      fileInput.addEventListener('change', function () {
        if (!fileInput.files || !fileInput.files[0]) return;
        var fd = new FormData();
        fd.append('action', 'hw_profile_upload_banner');
        fd.append('nonce', root.getAttribute('data-nonce') || '');
        fd.append('banner', fileInput.files[0]);
        fd.append('banner_focal_y', String(currentFocal()));
        fd.append('banner_veil', currentVeil());
        setMsg('Uploading…', false);
        uploadPick.disabled = true;
        fetch(root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php', {
          method: 'POST',
          credentials: 'same-origin',
          body: fd
        })
          .then(function (r) { return r.json(); })
          .then(function (json) {
            uploadPick.disabled = false;
            fileInput.value = '';
            if (!json || !json.success) {
              var errMsg = (json && json.data && json.data.message) || 'Upload failed';
              setMsg(errMsg, true);
              if (typeof showToast === 'function') {
                showToast(errMsg);
              }
              return;
            }
            var okMsg = (json.data && json.data.message) || 'Banner approved and applied.';
            setMsg(okMsg, false);
            if (sourceInput) sourceInput.value = 'upload';
            if (presetInput) presetInput.value = '';
            if (attachmentInput && json.data && json.data.attachment_id) {
              attachmentInput.value = String(json.data.attachment_id);
            }
            if (uploadRemove) uploadRemove.hidden = false;
            fieldset.querySelectorAll('[data-hw-banner-pick]').forEach(function (b) {
              b.classList.remove('is-active');
              b.setAttribute('aria-pressed', 'false');
            });
            applyPreview((json.data && json.data.url) || '', 'upload');
            if (typeof showToast === 'function') {
              showToast(okMsg);
            }
          })
          .catch(function () {
            uploadPick.disabled = false;
            fileInput.value = '';
            setMsg('Upload failed', true);
          });
      });
    }

    if (uploadRemove) {
      uploadRemove.addEventListener('click', function () {
        var fd = new FormData();
        fd.append('action', 'hw_profile_remove_banner');
        fd.append('nonce', root.getAttribute('data-nonce') || '');
        uploadRemove.disabled = true;
        fetch(root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php', {
          method: 'POST',
          credentials: 'same-origin',
          body: fd
        })
          .then(function (r) { return r.json(); })
          .then(function (json) {
            uploadRemove.disabled = false;
            if (!json || !json.success) {
              setMsg((json && json.data && json.data.message) || 'Could not remove', true);
              return;
            }
            if (sourceInput) sourceInput.value = 'none';
            if (presetInput) presetInput.value = '';
            if (attachmentInput) attachmentInput.value = '0';
            uploadRemove.hidden = true;
            setPresetActive(fieldset.querySelector('[data-hw-banner-preset-key="walnut"]'));
            applyPreview('', 'walnut');
          })
          .catch(function () {
            uploadRemove.disabled = false;
            setMsg('Could not remove', true);
          });
      });
    }

    applyVeilClasses(currentVeil());
  })();

  (function bindAvatarUpload() {
    var wrap = root.querySelector('[data-hw-profile-avatar-upload]');
    if (!wrap) return;
    var fileInput = wrap.querySelector('[data-hw-profile-avatar-input]');
    var pickBtn = wrap.querySelector('[data-hw-profile-avatar-pick]');
    var removeBtn = wrap.querySelector('[data-hw-profile-avatar-remove]');
    var msgEl = wrap.querySelector('[data-hw-profile-avatar-msg]');
    var previewImg = wrap.querySelector('.hw-profile__avatar-upload-img');
    var heroAvatar = root.querySelector('.hw-profile__avatar');

    function setMsg(text) {
      if (!msgEl) return;
      msgEl.hidden = !text;
      msgEl.textContent = text || '';
    }

    if (pickBtn && fileInput) {
      pickBtn.addEventListener('click', function () { fileInput.click(); });
      fileInput.addEventListener('change', function () {
        if (!fileInput.files || !fileInput.files[0]) return;
        var fd = new FormData();
        fd.append('action', 'hw_profile_upload_avatar');
        fd.append('nonce', root.getAttribute('data-nonce') || '');
        fd.append('avatar', fileInput.files[0]);
        pickBtn.disabled = true;
        fetch(root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php', {
          method: 'POST',
          credentials: 'same-origin',
          body: fd
        })
          .then(function (r) { return r.json(); })
          .then(function (json) {
            pickBtn.disabled = false;
            fileInput.value = '';
            if (!json || !json.success) {
              setMsg((json && json.data && json.data.message) || 'Upload failed');
              return;
            }
            setMsg('');
            var url = json.data && json.data.url;
            if (url) {
              if (previewImg) previewImg.src = url;
              if (heroAvatar) heroAvatar.src = url;
            }
            if (removeBtn) removeBtn.hidden = false;
            if (typeof showToast === 'function') showToast('Profile photo updated');
          })
          .catch(function () {
            pickBtn.disabled = false;
            fileInput.value = '';
            setMsg('Upload failed');
          });
      });
    }

    if (removeBtn) {
      removeBtn.addEventListener('click', function () {
        var fd = new FormData();
        fd.append('action', 'hw_profile_remove_avatar');
        fd.append('nonce', root.getAttribute('data-nonce') || '');
        removeBtn.disabled = true;
        fetch(root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php', {
          method: 'POST',
          credentials: 'same-origin',
          body: fd
        })
          .then(function (r) { return r.json(); })
          .then(function (json) {
            removeBtn.disabled = false;
            if (!json || !json.success) {
              setMsg((json && json.data && json.data.message) || 'Could not remove');
              return;
            }
            var url = json.data && json.data.url;
            if (url) {
              if (previewImg) previewImg.src = url;
              if (heroAvatar) heroAvatar.src = url;
            }
            removeBtn.hidden = true;
          })
          .catch(function () {
            removeBtn.disabled = false;
            setMsg('Could not remove');
          });
      });
    }

    root.querySelectorAll('[data-hw-profile-avatar-trigger]').forEach(function (trigger) {
      trigger.addEventListener('click', function () {
        if (customize && customize.hidden) openCustomize();
        if (pickBtn) pickBtn.focus();
      });
      trigger.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          trigger.click();
        }
      });
    });
  })();

  /* Profile Customize Modal — Full Cosmetics v3 Live Wardrobe (delegates cursor FX to global HearthWriteCursorFx.js) */
  (function () {
    function applyLiveCursor(url, styleKey) {
      if (url) {
        root.setAttribute('data-cos-cursor', url);
        root.setAttribute('data-cos-cursor-style', styleKey || 'cozy');
      } else {
        root.removeAttribute('data-cos-cursor');
      }
      window.dispatchEvent(new CustomEvent('hw:cursor-cosmetic-change', {
        detail: { url: url || '', style: styleKey || '' }
      }));
    }

    function isReducedMotion() {
      return document.documentElement.getAttribute('data-hw-motion') === 'reduced' ||
        (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    }

    function syncCosmeticVideos() {
      var reduced = isReducedMotion();
      var hidden = document.hidden === true;
      root.querySelectorAll('video[data-hw-cos-video="1"], video.steam-bg-media').forEach(function (vid) {
        if (reduced || hidden) {
          vid.pause();
          if (reduced) vid.removeAttribute('autoplay');
        } else if (!vid.hidden && typeof vid.play === 'function') {
          vid.play().catch(function () {});
        }
      });
    }

    syncCosmeticVideos();
    document.addEventListener('visibilitychange', syncCosmeticVideos);
    if (window.matchMedia) {
      var mq = window.matchMedia('(prefers-reduced-motion: reduce)');
      if (typeof mq.addEventListener === 'function') mq.addEventListener('change', syncCosmeticVideos);
      else if (typeof mq.addListener === 'function') mq.addListener(syncCosmeticVideos);
    }

    var cosPanel = document.querySelector('[data-hw-customize-panel="cosmetics"]');
    if (!cosPanel) return;
    var ajaxUrl = root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php';
    var cosNonce = cosPanel.getAttribute('data-cosmetics-nonce') || root.getAttribute('data-nonce') || '';

    function postCos(action, params) {
      var fd = new FormData();
      fd.append('action', action);
      fd.append('nonce', cosNonce);
      Object.keys(params || {}).forEach(function (k) { fd.append(k, params[k]); });
      return fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); });
    }

    function createCosmeticVideo(sources, opts) {
      var o = opts || {};
      var vid = document.createElement('video');
      vid.className = o.className || 'hw-cos-video';
      vid.muted = true;
      vid.loop = true;
      vid.autoplay = !isReducedMotion();
      vid.playsInline = true;
      vid.setAttribute('muted', '');
      vid.setAttribute('loop', '');
      if (!isReducedMotion()) vid.setAttribute('autoplay', '');
      vid.setAttribute('playsinline', '');
      vid.setAttribute('disableRemotePlayback', '');
      vid.setAttribute('data-hw-cos-video', '1');
      if (o.alpha) vid.setAttribute('data-hw-cos-alpha', '1');
      vid.setAttribute('aria-hidden', 'true');
      if (o.width) vid.width = o.width;
      if (o.height) vid.height = o.height;
      if (sources.poster) vid.poster = sources.poster;
      if (o.alpha) {
        if (sources.mov) {
          var sMov = document.createElement('source');
          sMov.src = sources.mov;
          sMov.type = 'video/mp4; codecs="hvc1"';
          vid.appendChild(sMov);
        }
        if (sources.webm) {
          var sWebmA = document.createElement('source');
          sWebmA.src = sources.webm;
          sWebmA.type = 'video/webm; codecs="vp9"';
          vid.appendChild(sWebmA);
        }
      } else {
        if (sources.webm) {
          var sWebm = document.createElement('source');
          sWebm.src = sources.webm;
          sWebm.type = 'video/webm';
          vid.appendChild(sWebm);
        }
        if (sources.mp4) {
          var sMp4 = document.createElement('source');
          sMp4.src = sources.mp4;
          sMp4.type = 'video/mp4';
          vid.appendChild(sMp4);
        }
      }
      return vid;
    }

    function applyBackdrop(url, mediaOpts) {
      var opts = mediaOpts || {};
      var hero = root.querySelector('[data-hw-profile-hero]');
      var bgMedia = hero ? hero.querySelector('.steam-bg-media') : null;
      if (url) {
        root.setAttribute('data-cos-backdrop', '1');
        var bgKey = opts.key || '';
        if (!bgKey && /backdrops\/first-hearth\.(webp|mp4|webm)/i.test(url)) {
          bgKey = 'first-hearth';
        }
        if (bgKey) {
          root.setAttribute('data-cos-backdrop-key', bgKey);
        } else {
          root.removeAttribute('data-cos-backdrop-key');
        }
        if (hero) hero.classList.add('has-media');
        var mp4 = opts.mp4 || (/\.mp4(\?.*)?$/i.test(url) ? url : '');
        var webm = opts.webm || (/\.webm(\?.*)?$/i.test(url) ? url : '');
        if ((mp4 || webm) && !isReducedMotion() && hero) {
          var vid = createCosmeticVideo(
            { poster: url, mp4: mp4, webm: webm },
            { className: 'steam-bg-media steam-bg-media--video hw-cos-video', width: 1920, height: 1080, alpha: false }
          );
          if (bgMedia) bgMedia.replaceWith(vid);
          else hero.insertBefore(vid, hero.firstChild);
          if (!document.hidden && typeof vid.play === 'function') vid.play().catch(function () {});
        } else if (hero) {
          var img = bgMedia && bgMedia.tagName === 'IMG' ? bgMedia : document.createElement('img');
          img.className = 'steam-bg-media';
          img.alt = '';
          img.hidden = false;
          img.src = url;
          if (bgMedia && bgMedia !== img) bgMedia.replaceWith(img);
          else if (!bgMedia) hero.insertBefore(img, hero.firstChild);
        }
      } else {
        root.removeAttribute('data-cos-backdrop');
        root.removeAttribute('data-cos-backdrop-key');
        if (bgMedia) {
          if (bgMedia.tagName === 'VIDEO') {
            bgMedia.pause();
            bgMedia.innerHTML = '';
            bgMedia.removeAttribute('src');
            bgMedia.removeAttribute('poster');
          } else {
            bgMedia.src = '';
          }
          bgMedia.hidden = true;
        }
      }
    }

    function applyAttr(attr, val) {
      if (val) root.setAttribute(attr, val);
      else root.removeAttribute(attr);
      if (attr === 'data-cos-container') syncCustomizeTheme();
    }

    function applyEpithet(ep) {
      var pill = root.querySelector('[data-hw-cos-epithet]');
      if (!pill) return;
      if (ep) {
        pill.textContent = ep;
        pill.hidden = false;
      } else {
        pill.textContent = '';
        pill.hidden = true;
      }
    }

    function applyFrame(url, mediaOpts) {
      var opts = mediaOpts || {};
      var av = root.querySelector('.steam-av');
      if (!av) return;
      av.querySelectorAll('.hw-cosmetic-frame').forEach(function (el) { el.remove(); });
      if (url) {
        av.classList.add('has-cosmetic-frame');
        var span = document.createElement('span');
        span.className = 'hw-cosmetic-frame';
        span.setAttribute('aria-hidden', 'true');
        span.style.setProperty('--hw-frame-scale', opts.scale || '1.72');
        var mov = opts.mov || '';
        var webm = opts.webm || '';
        if ((mov || webm) && !isReducedMotion()) {
          var fvid = createCosmeticVideo(
            { poster: url, mov: mov, webm: webm },
            { className: 'hw-cosmetic-frame__img hw-cosmetic-frame__video hw-cos-video hw-cos-video--alpha', width: 160, height: 160, alpha: true }
          );
          span.appendChild(fvid);
          av.appendChild(span);
          if (!document.hidden && typeof fvid.play === 'function') fvid.play().catch(function () {});
        } else {
          var im = document.createElement('img');
          im.className = 'hw-cosmetic-frame__img';
          im.src = url;
          im.alt = '';
          span.appendChild(im);
          av.appendChild(span);
        }
      } else {
        av.classList.remove('has-cosmetic-frame');
      }
    }

    cosPanel.querySelectorAll('[data-hw-pf-equip-pack]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var packId = btn.getAttribute('data-hw-pf-equip-pack') || '';
        var style = btn.getAttribute('data-pack-style') || '';
        var bg = btn.getAttribute('data-pack-bg') || '';
        var bgMp4 = btn.getAttribute('data-pack-bg-mp4') || '';
        var bgWebm = btn.getAttribute('data-pack-bg-webm') || '';
        var frame = btn.getAttribute('data-pack-frame') || '';
        var frameMov = btn.getAttribute('data-pack-frame-mov') || '';
        var frameWebm = btn.getAttribute('data-pack-frame-webm') || '';
        var cursorUrl = btn.getAttribute('data-pack-cursor') || '';
        var title = btn.getAttribute('data-pack-title') || '';
        var req = packId
          ? postCos('hw_cosmetics_equip_pack', { pack_id: packId })
          : postCos('hw_cosmetics_unequip', { category: 'pack' });
        req.then(function (res) {
          if (!res || !res.success) return;
          cosPanel.querySelectorAll('[data-hw-pf-equip-pack]').forEach(function (b) {
            b.classList.toggle('is-active', b === btn);
          });
          var summary = cosPanel.querySelector('[data-hw-pf-cos-summary] strong');
          if (summary) summary.textContent = packId ? ('Active Bundle: ' + title) : 'Custom Mix-and-Match Loadout';
          cosPanel.querySelectorAll('[data-cos-default-label]').forEach(function (lbl) {
            lbl.textContent = packId ? 'Bundle default' : 'None';
          });
          cosPanel.querySelectorAll('[data-hw-pf-cos-equip]').forEach(function (cBtn) {
            cBtn.classList.toggle('is-active', cBtn.getAttribute('data-hw-pf-cos-equip') === '0');
          });
          applyBackdrop(bg, { key: packId, mp4: bgMp4, webm: bgWebm });
          applyAttr('data-cos-container', style);
          applyAttr('data-cos-nameplate', style);
          applyEpithet('');
          applyAttr('data-cos-shelf', style);
          applyAttr('data-cos-spotlight', style);
          applyLiveCursor(cursorUrl, style);
          applyFrame(frame, { mov: frameMov, webm: frameWebm, scale: packId === 'first-hearth' ? '1.92' : '1.76' });
          if (typeof toast === 'function') toast(packId ? 'Bundle equipped' : 'Bundle removed');
        });
      });
    });

    cosPanel.querySelectorAll('[data-hw-pf-cos-equip]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var id = Number(btn.getAttribute('data-hw-pf-cos-equip') || '0');
        var cat = btn.getAttribute('data-cos-cat') || '';
        var key = btn.getAttribute('data-cos-key') || '';
        var style = btn.getAttribute('data-cos-style') || '';
        var img = btn.getAttribute('data-cos-img') || '';
        var mp4 = btn.getAttribute('data-cos-mp4') || '';
        var webm = btn.getAttribute('data-cos-webm') || '';
        var ep = btn.getAttribute('data-cos-epithet') || '';
        var req = id > 0
          ? postCos('hw_cosmetics_equip', { item_id: String(id) })
          : postCos('hw_cosmetics_unequip', { category: cat });
        req.then(function (res) {
          if (!res || !res.success) return;
          cosPanel.querySelectorAll('[data-hw-pf-cos-equip][data-cos-cat="' + cat + '"]').forEach(function (b) {
            b.classList.toggle('is-active', b === btn);
          });
          if (cat === 'profile_backdrop') applyBackdrop(img, { key: key, mp4: mp4, webm: webm });
          else if (cat === 'container_style') applyAttr('data-cos-container', style);
          else if (cat === 'nameplate_kit') { applyAttr('data-cos-nameplate', style); applyEpithet(ep); }
          else if (cat === 'shelf_style') applyAttr('data-cos-shelf', style);
          else if (cat === 'spotlight_fx') applyAttr('data-cos-spotlight', style);
          else if (cat === 'interaction_fx') applyLiveCursor(img, style);
          if (typeof toast === 'function') toast(id > 0 ? 'Cosmetic equipped' : 'Cosmetic removed');
        });
      });
    });
  })();
})();
