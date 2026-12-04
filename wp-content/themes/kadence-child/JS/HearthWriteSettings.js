(function () {
  'use strict';

  var root = document.querySelector('[data-hw-settings]');
  if (!root) return;

  var cfg = window.hwSettings || {};
  var ajax = cfg.ajax || '/wp-admin/admin-ajax.php';
  var nonce = root.getAttribute('data-nonce') || cfg.nonce || '';
  var i18n = cfg.i18n || {};

  function setMsg(key, text, ok) {
    var msg = root.querySelector('[data-hw-settings-msg="' + key + '"]');
    if (!msg) return;
    msg.hidden = !text;
    msg.textContent = text || '';
    msg.classList.toggle('is-error', !ok);
    msg.classList.toggle('is-ok', !!ok);
  }

  function post(action, fields, url) {
    var fd = new FormData();
    fd.append('action', action);
    fd.append('nonce', nonce);
    Object.keys(fields || {}).forEach(function (k) {
      fd.append(k, fields[k]);
    });
    return fetch(url || ajax, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) {
      return r.json();
    });
  }

  /* ---- Panel nav ---- */
  var navLinks = root.querySelectorAll('[data-hw-settings-nav]');
  var panels = root.querySelectorAll('[data-hw-settings-panel]');

  function showPanel(id) {
    var target = id || 'appearance';
    panels.forEach(function (p) {
      var on = p.getAttribute('data-hw-settings-panel') === target;
      p.hidden = !on;
    });
    navLinks.forEach(function (a) {
      var on = a.getAttribute('data-hw-settings-nav') === target;
      a.classList.toggle('is-active', on);
      if (on && typeof a.scrollIntoView === 'function') {
        try {
          a.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
        } catch (err) {
          a.scrollIntoView(false);
        }
      }
    });
  }

  navLinks.forEach(function (a) {
    a.addEventListener('click', function (e) {
      var id = a.getAttribute('data-hw-settings-nav');
      if (!id) return;
      e.preventDefault();
      if (history.replaceState) {
        history.replaceState(null, '', '#' + id);
      } else {
        location.hash = id;
      }
      showPanel(id);
    });
  });

  var hash = (location.hash || '').replace(/^#/, '');
  if (hash && root.querySelector('[data-hw-settings-panel="' + hash + '"]')) {
    showPanel(hash);
  } else {
    showPanel('appearance');
  }

  /* ---- Appearance ---- */
  var appearanceForm = root.querySelector('[data-hw-settings-appearance]');
  if (appearanceForm) {
    function roomOn() {
      return document.documentElement.getAttribute('data-hw-room') === '1';
    }

    function lampBounds() {
      var node = appearanceForm.querySelector('[data-hw-settings-lamp]');
      function hour(name, fallback) {
        var n = node ? parseInt(node.getAttribute(name), 10) : NaN;
        return n === n ? n : fallback;
      }
      return {
        day: hour('data-hw-day', 6),
        dusk: hour('data-hw-dusk', 17),
        night: hour('data-hw-night', 21),
        scene: !!(node && node.getAttribute('data-hw-scene') === '1'),
      };
    }

    function resolveLampTime(pref, bounds) {
      if (pref === 'day' || pref === 'dusk' || pref === 'night') return pref;
      var hr = (new Date()).getHours();
      if (hr >= bounds.day && hr < bounds.dusk) return 'day';
      if ((hr >= bounds.dusk && hr < bounds.night) || (bounds.day > 0 && hr === bounds.day - 1)) return 'dusk';
      return 'night';
    }

    function paintNavLamp(pref, scheme) {
      var btn = document.querySelector('[data-hw-theme-mode]');
      if (!btn || !btn.hasAttribute('data-hw-room-time')) return;
      var names = { auto: 'Auto', day: 'Day', dusk: 'Dusk', night: 'Night' };
      var nextName = { auto: 'Day', day: 'Dusk', dusk: 'Night', night: 'Auto' };
      var name = names[pref] || 'Auto';
      var label = 'Lamp: ' + name + '. Next is ' + (nextName[pref] || 'Day') + '.';
      btn.setAttribute('data-hw-room-time', pref);
      btn.setAttribute('data-hw-lamp-dark', scheme === 'dark' ? '1' : '0');
      btn.setAttribute('aria-label', label);
      var sr = btn.querySelector('[data-hw-lamp-name]');
      if (sr) sr.textContent = name;
      var badge = btn.querySelector('[data-hw-lamp-badge]');
      if (badge) badge.hidden = pref !== 'auto';
    }

    function paintRoom(pack, pref) {
      var html = document.documentElement;
      var bounds = lampBounds();
      var time = resolveLampTime(pref, bounds);
      var scheme = pack === 'ember' && time === 'day' ? 'light' : 'dark';
      html.setAttribute('data-hw-theme', pack);
      html.setAttribute('data-hw-scheme', scheme);
      if (bounds.scene) html.setAttribute('data-hw-time', time);
      else html.removeAttribute('data-hw-time');
      if (scheme === 'dark') {
        var ivory = document.getElementById('hw-ivory-hub-canvas');
        if (ivory && ivory.parentNode) ivory.parentNode.removeChild(ivory);
      }
      paintNavLamp(pref, scheme);
      return scheme;
    }

    function selectedLamp() {
      var el = appearanceForm.querySelector('[name="room_time"]:checked');
      return el && el.value ? el.value : 'auto';
    }

    function picked() {
      var el = appearanceForm.querySelector('[name="theme"]:checked');
      return {
        pack: (el && (el.getAttribute('data-pack') || el.value)) || 'ember',
        scheme: (el && el.getAttribute('data-scheme')) || '',
      };
    }

    function paintSite(pack, scheme) {
      var html = document.documentElement;
      html.setAttribute('data-hw-theme', pack === 'cinder' ? 'ember' : pack);
      if (scheme !== 'dark' && scheme !== 'light') return;
      html.setAttribute('data-hw-scheme', scheme);
      html.setAttribute('data-hw-palette', scheme);
      html.setAttribute('data-theme', scheme);
      try {
        window.localStorage.setItem('hw:sitePalette', scheme);
      } catch (err) {}
      var sw = document.querySelector('[data-hw-wnav-switch]');
      if (sw) {
        sw.classList.toggle('is-night', scheme === 'dark');
        sw.classList.toggle('is-day', scheme !== 'dark');
        sw.setAttribute('aria-checked', scheme === 'dark' ? 'true' : 'false');
      }
    }

    // One in-flight save; coalesce further changes and send only the latest
    // after it finishes so user meta cannot land out of order.
    var saveInFlight = false;
    var saveQueued = false;

    function saveAppearance() {
      if (saveInFlight) {
        saveQueued = true;
        return;
      }
      saveInFlight = true;
      saveQueued = false;
      var choice = picked();
      var fields = { theme: choice.pack };
      var saveUrl = ajax;
      if (roomOn()) {
        fields.room_time = selectedLamp();
        saveUrl += (saveUrl.indexOf('?') === -1 ? '?' : '&') + 'hw_room=1';
      } else if (choice.scheme) {
        fields.scheme = choice.scheme;
      }
      var navBtn = document.querySelector('[data-hw-theme-mode]');
      if (roomOn() && navBtn) navBtn.disabled = true;
      setMsg('appearance', 'Saving…', true);
      post('hw_ui_theme_save', fields, saveUrl)
        .then(function (json) {
          saveInFlight = false;
          if (saveQueued) {
            if (navBtn) navBtn.disabled = false;
            saveAppearance();
            return;
          }
          if (navBtn) navBtn.disabled = false;
          if (json && json.success) {
            var saved = (json.data && json.data.theme) || choice.pack;
            if (roomOn()) {
              var pref = (json.data && json.data.room_time) || fields.room_time || 'auto';
              paintRoom(saved, pref);
              if (window.history && window.history.replaceState && window.URL) {
                var url = new URL(window.location.href);
                if (url.searchParams.has('hw_room_time')) {
                  url.searchParams.delete('hw_room_time');
                  window.history.replaceState(null, '', url.pathname + url.search + url.hash);
                }
              }
            } else {
              paintSite(saved, (json.data && json.data.scheme) || choice.scheme);
            }
            setMsg('appearance', 'Saved', true);
            return;
          }
          setMsg('appearance', (json && json.data && json.data.message) || i18n.error || 'Could not save.', false);
        })
        .catch(function () {
          saveInFlight = false;
          if (saveQueued) {
            if (navBtn) navBtn.disabled = false;
            saveAppearance();
            return;
          }
          if (navBtn) navBtn.disabled = false;
          setMsg('appearance', i18n.error || 'Could not save.', false);
        });
    }

    appearanceForm.addEventListener('change', function (e) {
      var t = e.target;
      if (!t || (t.name !== 'theme' && t.name !== 'room_time')) return;
      var choice = picked();
      if (roomOn()) paintRoom(choice.pack, selectedLamp());
      else if (t.name === 'theme' && t.checked) paintSite(choice.pack, choice.scheme);
      saveAppearance();
    });

    appearanceForm.addEventListener('submit', function (e) {
      e.preventDefault();
      saveAppearance();
    });
  }

  /* ---- Password ---- */
  var pwForm = root.querySelector('[data-hw-settings-password]');
  if (pwForm) {
    pwForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = pwForm.querySelector('button[type="submit"]');
      if (btn) btn.disabled = true;
      setMsg('password', 'Updating…', true);
      post('hw_settings_change_password', {
        current_password: (pwForm.current_password && pwForm.current_password.value) || '',
        new_password: (pwForm.new_password && pwForm.new_password.value) || '',
        confirm_password: (pwForm.confirm_password && pwForm.confirm_password.value) || '',
      })
        .then(function (json) {
          if (btn) btn.disabled = false;
          if (json && json.success) {
            pwForm.reset();
            setMsg('password', (json.data && json.data.message) || 'Password updated.', true);
            return;
          }
          setMsg('password', (json && json.data && json.data.message) || i18n.error || 'Could not save.', false);
        })
        .catch(function () {
          if (btn) btn.disabled = false;
          setMsg('password', i18n.error || 'Could not save.', false);
        });
    });
  }

  /* ---- Email ---- */
  var emailForm = root.querySelector('[data-hw-settings-email]');
  if (emailForm) {
    emailForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = emailForm.querySelector('button[type="submit"]');
      if (btn) btn.disabled = true;
      setMsg('email', 'Sending…', true);
      post('hw_settings_request_email_change', {
        email: (emailForm.email && emailForm.email.value) || '',
        password: (emailForm.password && emailForm.password.value) || '',
      })
        .then(function (json) {
          if (btn) btn.disabled = false;
          if (json && json.success) {
            emailForm.reset();
            setMsg('email', (json.data && json.data.message) || 'Check your inbox.', true);
            return;
          }
          setMsg('email', (json && json.data && json.data.message) || i18n.error || 'Could not save.', false);
        })
        .catch(function () {
          if (btn) btn.disabled = false;
          setMsg('email', i18n.error || 'Could not save.', false);
        });
    });
  }

  /* ---- Privacy ---- */
  var privacyForm = root.querySelector('[data-hw-settings-privacy]');
  if (privacyForm) {
    privacyForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var vis = privacyForm.querySelector('[name="visibility"]:checked');
      var hide = privacyForm.querySelector('[name="hide_reading"]');
      var btn = privacyForm.querySelector('button[type="submit"]');
      if (btn) btn.disabled = true;
      setMsg('privacy', 'Saving…', true);
      post('hw_settings_save_privacy', {
        visibility: vis ? vis.value : 'public',
        hide_reading: hide && hide.checked ? '1' : '',
        dm_policy: (function () {
          var dm = privacyForm.querySelector('[name="dm_policy"]:checked');
          return dm ? dm.value : 'friends';
        })(),
      })
        .then(function (json) {
          if (btn) btn.disabled = false;
          if (json && json.success) {
            setMsg('privacy', (json.data && json.data.message) || i18n.saved || 'Saved.', true);
            return;
          }
          setMsg('privacy', (json && json.data && json.data.message) || i18n.error || 'Could not save.', false);
        })
        .catch(function () {
          if (btn) btn.disabled = false;
          setMsg('privacy', i18n.error || 'Could not save.', false);
        });
    });
  }

  /* ---- Pause / unpause ---- */
  var pauseBtn = root.querySelector('[data-hw-settings-pause]');
  if (pauseBtn) {
    pauseBtn.addEventListener('click', function () {
      pauseBtn.disabled = true;
      setMsg('pause', 'Pausing…', true);
      post('hw_settings_pause_account', {})
        .then(function (json) {
          if (json && json.success) {
            setMsg('pause', (json.data && json.data.message) || 'Paused.', true);
            window.location.reload();
            return;
          }
          pauseBtn.disabled = false;
          setMsg('pause', (json && json.data && json.data.message) || i18n.error || 'Could not save.', false);
        })
        .catch(function () {
          pauseBtn.disabled = false;
          setMsg('pause', i18n.error || 'Could not save.', false);
        });
    });
  }

  var unpauseBtn = root.querySelector('[data-hw-settings-unpause]');
  if (unpauseBtn) {
    unpauseBtn.addEventListener('click', function () {
      unpauseBtn.disabled = true;
      setMsg('pause', 'Resuming…', true);
      post('hw_settings_unpause_account', {})
        .then(function (json) {
          if (json && json.success) {
            window.location.reload();
            return;
          }
          unpauseBtn.disabled = false;
          setMsg('pause', (json && json.data && json.data.message) || i18n.error || 'Could not save.', false);
        })
        .catch(function () {
          unpauseBtn.disabled = false;
          setMsg('pause', i18n.error || 'Could not save.', false);
        });
    });
  }

  /* ---- Delete ---- */
  var deleteForm = root.querySelector('[data-hw-settings-delete]');
  if (deleteForm) {
    deleteForm.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!window.confirm(i18n.confirmDelete || 'Schedule permanent account deletion?')) {
        return;
      }
      var stories = deleteForm.querySelector('[name="stories"]:checked');
      var btn = deleteForm.querySelector('button[type="submit"]');
      if (btn) btn.disabled = true;
      setMsg('delete', 'Scheduling…', true);
      post('hw_settings_request_delete', {
        password: (deleteForm.password && deleteForm.password.value) || '',
        confirm_phrase: (deleteForm.confirm_phrase && deleteForm.confirm_phrase.value) || '',
        stories: stories ? stories.value : 'keep',
      })
        .then(function (json) {
          if (json && json.success) {
            setMsg('delete', (json.data && json.data.message) || 'Scheduled.', true);
            window.location.reload();
            return;
          }
          if (btn) btn.disabled = false;
          setMsg('delete', (json && json.data && json.data.message) || i18n.error || 'Could not save.', false);
        })
        .catch(function () {
          if (btn) btn.disabled = false;
          setMsg('delete', i18n.error || 'Could not save.', false);
        });
    });
  }

  var cancelDeleteBtn = root.querySelector('[data-hw-settings-cancel-delete]');
  if (cancelDeleteBtn) {
    cancelDeleteBtn.addEventListener('click', function () {
      cancelDeleteBtn.disabled = true;
      setMsg('delete', 'Cancelling…', true);
      post('hw_settings_cancel_delete', {})
        .then(function (json) {
          if (json && json.success) {
            window.location.reload();
            return;
          }
          cancelDeleteBtn.disabled = false;
          setMsg('delete', (json && json.data && json.data.message) || i18n.error || 'Could not save.', false);
        })
        .catch(function () {
          cancelDeleteBtn.disabled = false;
          setMsg('delete', i18n.error || 'Could not save.', false);
        });
    });
  }

  /* ---- Content prefs ---- */
  var contentForm = root.querySelector('[data-hw-settings-content]');
  if (contentForm) {
    contentForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = contentForm.querySelector('button[type="submit"]');
      if (btn) btn.disabled = true;
      setMsg('content', 'Saving…', true);
      post('hw_settings_save_content_prefs', {
        show_mature: contentForm.show_mature && contentForm.show_mature.checked ? '1' : '',
        show_explicit: contentForm.show_explicit && contentForm.show_explicit.checked ? '1' : '',
        blur_mature_covers: contentForm.blur_mature_covers && contentForm.blur_mature_covers.checked ? '1' : '',
      })
        .then(function (json) {
          if (btn) btn.disabled = false;
          if (json && json.success) {
            setMsg('content', (json.data && json.data.message) || i18n.saved || 'Saved.', true);
            return;
          }
          setMsg('content', (json && json.data && json.data.message) || i18n.error || 'Could not save.', false);
        })
        .catch(function () {
          if (btn) btn.disabled = false;
          setMsg('content', i18n.error || 'Could not save.', false);
        });
    });
  }

  /* ---- Resend email verify ---- */
  root.querySelectorAll('[data-hw-settings-resend-verify]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      btn.disabled = true;
      setMsg('verify', 'Sending…', true);
      post('hw_settings_resend_email_verify', {})
        .then(function (json) {
          btn.disabled = false;
          var key = root.querySelector('[data-hw-settings-msg="verify"]') ? 'verify' : 'email';
          if (json && json.success) {
            setMsg(key, (json.data && json.data.message) || 'Sent.', true);
            return;
          }
          setMsg(key, (json && json.data && json.data.message) || i18n.error || 'Could not save.', false);
        })
        .catch(function () {
          btn.disabled = false;
          setMsg('verify', i18n.error || 'Could not save.', false);
        });
    });
  });

  /* ---- Notification prefs (shared form markup) ---- */
  var notifForm = root.querySelector('[data-hw-notif-settings-form]');
  if (notifForm) {
    var notifStatus = notifForm.querySelector('[data-hw-notif-settings-status]');
    var notifTimer = null;
    function collectNotifPrefs() {
      var prefs = {};
      notifForm.querySelectorAll('[data-hw-notif-pref]').forEach(function (input) {
        var key = input.getAttribute('data-hw-notif-pref') || input.name;
        if (!key) return;
        prefs[key] = !!input.checked;
      });
      return prefs;
    }
    function saveNotifPrefs() {
      if (notifStatus) {
        notifStatus.textContent = 'Saving…';
        notifStatus.classList.add('is-saving');
      }
      post('hw_notifications_save_prefs', { prefs: JSON.stringify(collectNotifPrefs()) })
        .then(function (json) {
          if (!notifStatus) return;
          notifStatus.classList.remove('is-saving');
          if (json && json.success) {
            notifStatus.textContent = 'Preferences saved';
            notifStatus.classList.add('is-saved');
            window.setTimeout(function () {
              if (notifStatus.classList.contains('is-saved')) {
                notifStatus.textContent = '';
                notifStatus.classList.remove('is-saved');
              }
            }, 2200);
          } else {
            notifStatus.textContent = (json && json.data && json.data.message) || 'Could not save preferences';
            notifStatus.classList.add('is-error');
          }
        })
        .catch(function () {
          if (!notifStatus) return;
          notifStatus.textContent = 'Could not save preferences';
          notifStatus.classList.add('is-error');
        });
    }
    notifForm.addEventListener('change', function (e) {
      if (!e.target || !e.target.getAttribute('data-hw-notif-pref')) return;
      window.clearTimeout(notifTimer);
      notifTimer = window.setTimeout(saveNotifPrefs, 320);
    });
  }

  /* ---- Export ---- */
  var exportBtn = root.querySelector('[data-hw-settings-export]');
  if (exportBtn) {
    exportBtn.addEventListener('click', function () {
      exportBtn.disabled = true;
      setMsg('export', 'Preparing…', true);
      post('hw_settings_export_data', {})
        .then(function (json) {
          exportBtn.disabled = false;
          if (!(json && json.success && json.data && json.data.export)) {
            setMsg('export', (json && json.data && json.data.message) || i18n.error || 'Could not export.', false);
            return;
          }
          var blob = new Blob([JSON.stringify(json.data.export, null, 2)], { type: 'application/json' });
          var url = URL.createObjectURL(blob);
          var a = document.createElement('a');
          a.href = url;
          a.download = json.data.filename || 'hearthwrite-export.json';
          document.body.appendChild(a);
          a.click();
          a.remove();
          URL.revokeObjectURL(url);
          setMsg('export', 'Download started.', true);
        })
        .catch(function () {
          exportBtn.disabled = false;
          setMsg('export', i18n.error || 'Could not export.', false);
        });
    });
  }

  var blockedList = root.querySelector('[data-hw-settings-blocked-list]');
  if (blockedList) {
    blockedList.addEventListener('click', function (e) {
      var t = e.target;
      if (!t || !t.matches('[data-hw-unblock-user]')) return;
      var id = t.getAttribute('data-hw-unblock-user');
      if (!id) return;
      t.disabled = true;
      post('hw_user_block_toggle', { user_id: id })
        .then(function (json) {
          if (json && json.success) {
            var li = t.closest('li');
            if (li) li.remove();
            return;
          }
          t.disabled = false;
        })
        .catch(function () {
          t.disabled = false;
        });
    });
  }

  /* ---- Genre preferences ---- */
  var genreRoot = root.querySelector('[data-hw-settings-genres]');
  if (genreRoot) {
    var genreMax = parseInt(genreRoot.getAttribute('data-hw-genre-max') || '3', 10) || 3;
    var genreBtns = [].slice.call(genreRoot.querySelectorAll('[data-hw-settings-genre]'));
    var genreCount = genreRoot.querySelector('[data-hw-settings-genre-count]');
    var genreSave = genreRoot.querySelector('[data-hw-settings-genre-save]');
    var genreReset = genreRoot.querySelector('[data-hw-settings-genre-reset]');

    function selectedGenres() {
      return genreBtns.filter(function (b) { return b.getAttribute('aria-pressed') === 'true'; })
        .map(function (b) { return b.getAttribute('data-hw-settings-genre') || ''; })
        .filter(Boolean);
    }

    function syncGenres() {
      var picks = selectedGenres();
      if (genreCount) genreCount.textContent = picks.length + ' of ' + genreMax + ' selected';
      genreBtns.forEach(function (b) {
        var on = b.getAttribute('aria-pressed') === 'true';
        var lock = !on && picks.length >= genreMax;
        b.disabled = lock;
        b.classList.toggle('is-selected', on);
      });
      if (genreSave) genreSave.disabled = false;
    }

    genreBtns.forEach(function (b) {
      b.addEventListener('click', function () {
        var on = b.getAttribute('aria-pressed') === 'true';
        if (!on && selectedGenres().length >= genreMax) return;
        b.setAttribute('aria-pressed', on ? 'false' : 'true');
        syncGenres();
      });
    });
    syncGenres();

    function saveGenres(list, doneLabel) {
      var fd = new FormData();
      fd.append('action', 'hw_save_reader_genres');
      fd.append('nonce', nonce);
      list.forEach(function (g) { fd.append('genres[]', g); });
      if (genreSave) genreSave.disabled = true;
      if (genreReset) genreReset.disabled = true;
      fetch(ajax, { method: 'POST', credentials: 'same-origin', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (json) {
          if (genreSave) genreSave.disabled = false;
          if (genreReset) genreReset.disabled = false;
          if (!json || !json.success) {
            setMsg('genres', (json && json.data && json.data.message) || i18n.error || 'Could not save.', false);
            return;
          }
          var saved = (json.data && json.data.genres) || [];
          genreBtns.forEach(function (b) {
            var on = saved.indexOf(b.getAttribute('data-hw-settings-genre')) !== -1;
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
          });
          syncGenres();
          setMsg('genres', doneLabel || i18n.saved || 'Saved.', true);
        })
        .catch(function () {
          if (genreSave) genreSave.disabled = false;
          if (genreReset) genreReset.disabled = false;
          setMsg('genres', i18n.error || 'Could not save.', false);
        });
    }

    if (genreSave) {
      genreSave.addEventListener('click', function () {
        var picks = selectedGenres();
        if (!picks.length) {
          setMsg('genres', 'Pick at least one shelf, or use Reset to clear.', false);
          return;
        }
        saveGenres(picks, 'Genre preferences saved.');
      });
    }
    if (genreReset) {
      genreReset.addEventListener('click', function () {
        genreBtns.forEach(function (b) { b.setAttribute('aria-pressed', 'false'); });
        syncGenres();
        saveGenres([], 'Genre preferences reset.');
      });
    }
  }
})();
