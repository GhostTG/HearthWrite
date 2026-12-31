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
  var cursorOptions = root.querySelectorAll('[data-hw-settings-cursor-fx]');
  var cursorScope = document.documentElement.getAttribute('data-hw-cursor-fx') || 'activities';
  var savedCursorScope = cursorScope;
  var savingCursor = false;

  function paintCursor(scope) {
    document.documentElement.setAttribute('data-hw-cursor-fx', scope);
    try {
      window.localStorage.setItem('hw:cursorFx', scope);
    } catch (err) {
      // User meta still persists the preference when storage is unavailable.
    }
    window.dispatchEvent(new CustomEvent('hw:cursor-fx-change', { detail: { scope: scope } }));
  }

  function finishCursorSave(scope, json) {
    savingCursor = false;
    var ok = json && json.success && json.data && json.data.scope === scope;
    if (ok) savedCursorScope = scope;
    if (cursorScope !== scope) {
      saveCursor();
      return;
    }
    if (!ok) {
      cursorScope = savedCursorScope;
      cursorOptions.forEach(function (radio) { radio.checked = radio.value === cursorScope; });
      paintCursor(cursorScope);
    }
    setMsg('cursor-fx', ok ? 'Saved' : (json && json.data && json.data.message) || i18n.error || 'Could not save.', ok);
  }

  function saveCursor() {
    if (savingCursor) return;
    savingCursor = true;
    var scope = cursorScope;
    setMsg('cursor-fx', 'Saving…', true);
    post('hw_cursor_fx_save', { scope: scope }).then(function (json) {
      finishCursorSave(scope, json);
    }, function () {
      finishCursorSave(scope, null);
    });
  }

  cursorOptions.forEach(function (radio) {
    radio.checked = radio.value === cursorScope;
    radio.addEventListener('change', function () {
      if (!radio.checked) return;
      cursorScope = radio.value;
      paintCursor(cursorScope);
      saveCursor();
    });
  });

  var appearanceForm = root.querySelector('[data-hw-settings-appearance]');
  if (appearanceForm) {
    function picked() {
      var el = appearanceForm.querySelector('[name="theme"]:checked');
      var m = appearanceForm.querySelector('[name="motion"]:checked');
      return {
        pack: (el && (el.getAttribute('data-pack') || el.value)) || 'ember',
        scheme: (el && el.getAttribute('data-scheme')) || '',
        motion: (m && m.value === 'reduced') ? 'reduced' : 'on',
      };
    }

    function paintSite(pack, scheme, motion, resolvedParts) {
      var html = document.documentElement;
      var normalized = pack === 'cinder' ? 'ember' : (pack || 'ember');
      html.setAttribute('data-hw-theme', normalized);
      ['palette', 'pattern', 'shelf', 'window', 'prop'].forEach(function (pk) {
        html.setAttribute('data-hw-theme-' + pk, (resolvedParts && resolvedParts[pk]) || normalized);
      });
      if (motion === 'on' || motion === 'reduced') {
        html.setAttribute('data-hw-motion', motion);
      }
      if (scheme === 'dark' || scheme === 'light') {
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
      if (typeof window.__hwSyncThemeColor === 'function') {
        window.requestAnimationFrame(function () {
          window.__hwSyncThemeColor();
        });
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
      var fields = { theme: choice.pack, motion: choice.motion };
      var saveUrl = ajax;
      if (choice.scheme) fields.scheme = choice.scheme;
      var navBtn = document.querySelector('[data-hw-theme-mode]');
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
            paintSite(saved, (json.data && json.data.scheme) || choice.scheme, (json.data && json.data.motion) || choice.motion);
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

    function saveCursorFx(scope) {
      var html = document.documentElement;
      html.setAttribute('data-hw-cursor-fx', scope);
      window.dispatchEvent(new Event('hw:cursor-fx-change'));
      setMsg('appearance', 'Saving…', true);
      post('hw_cursor_fx_save', { scope: scope }, ajax)
        .then(function (json) {
          if (json && json.success) {
            var saved = (json.data && json.data.scope) || scope;
            html.setAttribute('data-hw-cursor-fx', saved);
            window.dispatchEvent(new Event('hw:cursor-fx-change'));
            setMsg('appearance', 'Saved', true);
            return;
          }
          setMsg('appearance', (json && json.data && json.data.message) || i18n.error || 'Could not save.', false);
        })
        .catch(function () {
          setMsg('appearance', i18n.error || 'Could not save.', false);
        });
    }

    appearanceForm.addEventListener('change', function (e) {
      var t = e.target;
      if (!t || !t.checked) return;
      if (t.name === 'cursor_fx') {
        saveCursorFx(t.value || 'activities');
        return;
      }
      if (t.name !== 'theme' && t.name !== 'motion') return;
      var choice = picked();
      paintSite(choice.pack, choice.scheme, choice.motion);
      saveAppearance();
    });

    appearanceForm.addEventListener('submit', function (e) {
      e.preventDefault();
      saveAppearance();
    });

    /* Owned themes + active theme parts */
    root.querySelectorAll('[data-hw-settings-equip-theme]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var key = btn.getAttribute('data-hw-settings-equip-theme') || 'ember';
        var html = document.documentElement;
        var prevTheme = html.getAttribute('data-hw-theme') || 'ember';
        var prevScheme = html.getAttribute('data-hw-scheme') || '';
        var prevParts = {};
        ['palette', 'pattern', 'shelf', 'window', 'prop'].forEach(function (pk) {
          prevParts[pk] = html.getAttribute('data-hw-theme-' + pk) || prevTheme;
        });

        // Apply immediately on click so the page switches theme live without reloading
        var forcedScheme = key === 'obsidian' ? 'dark' : (key === 'alabaster' ? 'light' : '');
        paintSite(key, forcedScheme, '');

        var payload = { theme: key };
        if (forcedScheme) {
          payload.scheme = forcedScheme;
        }
        btn.disabled = true;
        setMsg('appearance', 'Saving…', true);
        post('hw_ui_theme_save', payload)
          .then(function (json) {
            if (!json || !json.success) {
              paintSite(prevTheme, prevScheme, '', prevParts);
              btn.disabled = false;
              setMsg('appearance', (json && json.data && json.data.message) || i18n.error || 'Could not save.', false);
              return;
            }
            var savedTheme = (json.data && json.data.theme) || key;
            var nextScheme = forcedScheme || ((json.data && json.data.scheme) || '');
            paintSite(savedTheme, nextScheme, '', json.data && json.data.resolved);

            /* Keep site theme radio tiles synced with the newly equipped theme pack */
            appearanceForm.querySelectorAll('[data-hw-settings-theme]').forEach(function (radio) {
              var pack = radio.getAttribute('data-pack') || radio.value;
              radio.checked = (pack === savedTheme);
            });

            root.querySelectorAll('[data-hw-settings-equip-theme]').forEach(function (b) {
              var on = b.getAttribute('data-hw-settings-equip-theme') === savedTheme;
              b.disabled = on;
              b.classList.toggle('is-equipped', on);
              b.textContent = on ? 'Equipped' : 'Equip theme';
              var card = b.closest('[data-hw-settings-theme-card]');
              if (card) {
                card.classList.toggle('is-equipped', on);
                var badge = card.querySelector('[data-hw-settings-theme-badge]');
                if (badge) badge.textContent = on ? 'Active' : 'Owned';
              }
            });
            setMsg('appearance', 'Saved', true);
          })
          .catch(function () {
            btn.disabled = false;
            setMsg('appearance', i18n.error || 'Could not save.', false);
          });
      });
    });

    root.querySelectorAll('[data-hw-settings-part-toggle]').forEach(function (input) {
      input.addEventListener('change', function () {
        var part = input.getAttribute('data-hw-settings-part-toggle');
        if (!part) return;
        var val = input.checked ? '1' : '0';
        var curTheme = document.documentElement.getAttribute('data-hw-theme') || 'ember';
        document.documentElement.setAttribute('data-hw-theme-' + part, input.checked ? curTheme : 'ember');
        var payload = {};
        payload[part] = val;
        post('hw_ui_theme_parts_save', payload).then(function (res) {
          if (!res || !res.success) {
            setMsg('appearance', (res && res.data && res.data.message) || i18n.error || 'Could not save.', false);
          } else if (res.data && res.data.resolved && res.data.resolved[part]) {
            document.documentElement.setAttribute('data-hw-theme-' + part, res.data.resolved[part]);
          }
        });
      });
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

  /* ---- Timezone, Quiet Mode, Leaderboard Opt-Out & Weekly Prompt alerts ---- */
  var tzForm = root.querySelector('[data-hw-settings-timezone]');
  if (tzForm) {
    var tzSelect = tzForm.querySelector('[data-hw-tz-select]');
    var tzDetect = tzForm.querySelector('[data-hw-tz-detect]');
    if (tzDetect && tzSelect) {
      tzDetect.addEventListener('click', function () {
        try {
          var detected = Intl.DateTimeFormat().resolvedOptions().timeZone;
          if (!detected) return;
          if (!tzSelect.querySelector('option[value="' + detected.replace(/"/g, '') + '"]')) {
            var opt = document.createElement('option');
            opt.value = detected;
            opt.textContent = detected;
            tzSelect.insertBefore(opt, tzSelect.firstChild);
          }
          tzSelect.value = detected;
        } catch (err) {}
      });
    }
    tzForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = tzForm.querySelector('button[type="submit"]');
      if (btn) btn.disabled = true;
      setMsg('timezone', 'Saving…', true);
      post('hw_streak_set_timezone', { timezone: tzSelect ? tzSelect.value : 'UTC' })
        .then(function (j) {
          if (btn) btn.disabled = false;
          setMsg('timezone', (j && j.data && j.data.message) || (j && j.success ? 'Timezone saved.' : (i18n.error || 'Could not save.')), !!(j && j.success));
        })
        .catch(function () { if (btn) btn.disabled = false; setMsg('timezone', i18n.error || 'Could not save.', false); });
    });
  }

  function bindProgForm(sel, msgKey, buildFields) {
    var f = root.querySelector(sel);
    if (!f) return;
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = f.querySelector('button[type="submit"]');
      if (btn) btn.disabled = true;
      setMsg(msgKey, 'Saving…', true);
      post('hw_settings_save_progression_prefs', buildFields(f))
        .then(function (j) {
          if (btn) btn.disabled = false;
          var ok = !!(j && j.success);
          if (ok && f.quiet_mode) document.body.classList.toggle('hw-quiet-mode', !!f.quiet_mode.checked);
          setMsg(msgKey, (j && j.data && j.data.message) || (ok ? (i18n.saved || 'Saved.') : (i18n.error || 'Could not save.')), ok);
        })
        .catch(function () { if (btn) btn.disabled = false; setMsg(msgKey, i18n.error || 'Could not save.', false); });
    });
  }
  bindProgForm('[data-hw-settings-progression]', 'progression', function (f) {
    return {
      quiet_mode: f.quiet_mode && f.quiet_mode.checked ? '1' : '0',
      leaderboard_opt_out: f.leaderboard_opt_out && f.leaderboard_opt_out.checked ? '1' : '0'
    };
  });
  bindProgForm('[data-hw-settings-arena-alerts]', 'arena_alerts', function (f) {
    return { arena_prompt_alerts: f.arena_prompt_alerts && f.arena_prompt_alerts.checked ? '1' : '0' };
  });
})();
