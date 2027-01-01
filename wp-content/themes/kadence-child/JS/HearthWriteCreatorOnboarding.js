(function () {
  'use strict';

  /* Step 1: Interactive Writing Studio preview tabs */
  var studioTabs = Array.prototype.slice.call(document.querySelectorAll('[data-hw-co-tab]'));
  var studioPanes = Array.prototype.slice.call(document.querySelectorAll('[data-hw-co-pane]'));
  var deskStatus = document.querySelector('[data-hw-co-desk-status]');

  function activateStudioTab(key) {
    studioTabs.forEach(function (tab) {
      var active = tab.getAttribute('data-hw-co-tab') === key;
      tab.classList.toggle('is-active', active);
      tab.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    studioPanes.forEach(function (pane) {
      var match = pane.getAttribute('data-hw-co-pane') === key;
      pane.hidden = !match;
      if (match && deskStatus) {
        var label = pane.getAttribute('data-status-label');
        if (label) {
          deskStatus.textContent = label;
        }
      }
    });
  }

  studioTabs.forEach(function (tab, index) {
    tab.addEventListener('click', function () {
      var key = tab.getAttribute('data-hw-co-tab');
      if (key) activateStudioTab(key);
    });
    tab.addEventListener('keydown', function (event) {
      if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return;
      event.preventDefault();
      var delta = event.key === 'ArrowRight' ? 1 : -1;
      var nextIndex = (index + delta + studioTabs.length) % studioTabs.length;
      var nextTab = studioTabs[nextIndex];
      if (nextTab) {
        nextTab.focus();
        var nextKey = nextTab.getAttribute('data-hw-co-tab');
        if (nextKey) activateStudioTab(nextKey);
      }
    });
  });

  /* Step 2: Author Profile form & Live Profile Card Preview */
  var form = document.querySelector('[data-hw-creator-profile-form]');
  if (!form) return;

  var bio = form.querySelector('[name="bio"]');
  var displayName = form.querySelector('[name="display_name"]');
  var handle = form.querySelector('[name="handle"]');
  var status = form.querySelector('[data-hw-creator-profile-status]');
  var bioCount = form.querySelector('[data-hw-creator-bio-count]');
  var genreCount = form.querySelector('[data-hw-creator-genre-count]');
  var preview = document.querySelector('[data-hw-creator-profile-preview-bio]');
  var previewName = document.querySelector('[data-hw-creator-profile-preview-name]');
  var previewHandle = document.querySelector('[data-hw-creator-profile-preview-handle]');
  var previewGenres = document.querySelector('[data-hw-creator-profile-preview-genres]');
  var submit = form.querySelector('[type="submit"]');

  if (!bio || !displayName || !handle || !status || !submit) return;

  function syncBio() {
    if (bioCount) {
      bioCount.textContent = bio.value.length + ' / 600';
    }
    if (preview) {
      var trimmed = bio.value.trim();
      var placeholder = preview.getAttribute('data-placeholder') || '';
      preview.textContent = trimmed !== '' ? bio.value : placeholder;
      preview.classList.toggle('is-placeholder', trimmed === '');
    }
  }

  bio.addEventListener('input', syncBio);
  syncBio();

  displayName.addEventListener('input', function () {
    if (previewName) {
      previewName.textContent = displayName.value.trim() !== '' ? displayName.value : 'Author';
    }
  });

  handle.addEventListener('input', function () {
    if (previewHandle) {
      previewHandle.textContent = handle.value.trim() !== '' ? handle.value : 'handle';
    }
  });

  var genreInputs = Array.prototype.slice.call(form.querySelectorAll('[name="author_genres[]"]'));
  function updateGenres() {
    var selected = genreInputs.filter(function (genre) {
      return genre.checked;
    });
    genreInputs.forEach(function (genre) {
      genre.disabled = selected.length >= 3 && !genre.checked;
      if (genre.parentNode && genre.parentNode.classList) {
        genre.parentNode.classList.toggle('ember', genre.checked);
        genre.parentNode.classList.toggle('is-selected', genre.checked);
      }
    });
    if (genreCount) {
      genreCount.textContent = selected.length + ' of 3 selected';
    }
    if (previewGenres) {
      previewGenres.textContent = '';
      if (!selected.length) {
        var empty = document.createElement('span');
        empty.className = 'm2o-pv-genres-empty';
        empty.textContent = previewGenres.getAttribute('data-empty-label') || 'Select up to 3 genres';
        previewGenres.appendChild(empty);
        return;
      }
      selected.forEach(function (genre) {
        var chip = genre.parentNode;
        var item = document.createElement('span');
        item.className = 'md-chip m2o-co-pv-genre';
        var iconNode = chip ? chip.querySelector('.m2o-co-genre-ico') : null;
        if (iconNode) {
          var clonedIcon = iconNode.cloneNode(true);
          var idMap = {};
          Array.prototype.forEach.call(clonedIcon.querySelectorAll('[id]'), function (el) {
            var oldId = el.getAttribute('id');
            if (oldId) {
              var newId = oldId + '-pv';
              idMap[oldId] = newId;
              el.setAttribute('id', newId);
            }
          });
          Array.prototype.forEach.call(clonedIcon.querySelectorAll('[fill],[stroke]'), function (el) {
            ['fill', 'stroke'].forEach(function (attr) {
              var val = el.getAttribute(attr);
              if (val && val.indexOf('url(#') === 0) {
                var ref = val.slice(5, -1);
                if (idMap[ref]) {
                  el.setAttribute(attr, 'url(#' + idMap[ref] + ')');
                }
              }
            });
          });
          item.appendChild(clonedIcon);
        }
        var labelNode = chip ? chip.querySelector('[data-hw-genre-label]') : null;
        var textSpan = document.createElement('span');
        textSpan.textContent = labelNode ? labelNode.textContent : '';
        item.appendChild(textSpan);
        previewGenres.appendChild(item);
      });
    }
  }
  genreInputs.forEach(function (genre) {
    genre.addEventListener('change', updateGenres);
  });
  updateGenres();

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    status.textContent = '';
    submit.disabled = true;

    var data = new FormData();
    data.append('action', 'hw_profile_save');
    data.append('nonce', form.getAttribute('data-nonce') || '');
    data.append('bio', bio.value);
    data.append('display_name', displayName.value);
    data.append('handle', handle.value);
    data.append('digest', form.getAttribute('data-digest') === '1' ? '1' : '0');
    data.append('author_genres[]', '');
    form.querySelectorAll('[name="author_genres[]"]:checked').forEach(function (genre) {
      data.append('author_genres[]', genre.value);
    });

    fetch(form.getAttribute('data-ajax-url') || '', {
      method: 'POST',
      credentials: 'same-origin',
      body: data
    })
      .then(function (response) {
        return response.json().then(function (payload) {
          if (!response.ok || !payload || !payload.success) {
            throw new Error(payload && payload.data && payload.data.message ? payload.data.message : 'Profile could not be saved.');
          }
          status.textContent = 'Profile saved.';
          updateGenres();
          var host = form.closest('[data-hw-creator-continue]');
          var next = host ? host.getAttribute('data-hw-creator-continue') : '';
          if (next) {
            window.location.assign(next);
          }
        });
      })
      .catch(function (error) {
        status.textContent = error.message || 'Profile could not be saved.';
      })
      .finally(function () {
        submit.disabled = false;
      });
  });

  var avatarInput = document.querySelector('[data-hw-creator-avatar-input]');
  var avatarSlots = document.querySelectorAll('[data-hw-creator-avatar]');
  if (avatarInput && avatarSlots.length) {
    avatarInput.addEventListener('change', function () {
      if (!avatarInput.files || !avatarInput.files[0]) return;
      var body = new FormData();
      body.append('action', 'hw_profile_upload_avatar');
      body.append('nonce', form.getAttribute('data-nonce') || '');
      body.append('avatar', avatarInput.files[0]);
      fetch(form.getAttribute('data-ajax-url') || '', {
        method: 'POST',
        credentials: 'same-origin',
        body: body
      })
        .then(function (response) {
          return response.json().then(function (payload) {
            if (!response.ok || !payload || !payload.success || !payload.data || !payload.data.url) {
              throw new Error(payload && payload.data && payload.data.message ? payload.data.message : 'Portrait could not be uploaded.');
            }
            Array.prototype.forEach.call(avatarSlots, function (avatarSlot) {
              avatarSlot.textContent = '';
              var img = document.createElement('img');
              img.alt = '';
              img.src = payload.data.url;
              avatarSlot.appendChild(img);
            });
          });
        })
        .catch(function (error) {
          status.textContent = error.message || 'Portrait could not be uploaded.';
        });
    });
  }

  var bannerButtons = Array.prototype.slice.call(document.querySelectorAll('[data-hw-banner-preset]'));
  var previewBanner = document.querySelector('[data-hw-creator-preview-banner]');
  var previewPresetLabel = document.querySelector('[data-hw-creator-preview-preset-label]');
  bannerButtons.forEach(function (button) {
    button.addEventListener('click', function () {
      var preset = button.getAttribute('data-hw-banner-preset') || 'ember';
      var label = button.getAttribute('data-hw-banner-label') || preset;
      bannerButtons.forEach(function (other) {
        var on = other === button;
        other.classList.toggle('on', on);
        other.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
      if (previewBanner) {
        previewBanner.setAttribute('data-preset', preset);
      }
      if (previewPresetLabel) {
        previewPresetLabel.textContent = label;
      }
    });
  });
})();
