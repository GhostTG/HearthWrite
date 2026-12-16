(function () {
  'use strict';

  var form = document.querySelector('[data-hw-creator-profile-form]');
  if (!form) return;

  var bio = form.querySelector('[name="bio"]');
  var displayName = form.querySelector('[name="display_name"]');
  var handle = form.querySelector('[name="handle"]');
  var status = form.querySelector('[data-hw-creator-profile-status]');
  var preview = document.querySelector('[data-hw-creator-profile-preview-bio]');
  var previewName = document.querySelector('[data-hw-creator-profile-preview-name]');
  var previewHandle = document.querySelector('[data-hw-creator-profile-preview-handle]');
  var previewGenres = document.querySelector('[data-hw-creator-profile-preview-genres]');
  var submit = form.querySelector('[type="submit"]');

  if (!bio || !displayName || !handle || !status || !submit) return;

  bio.addEventListener('input', function () {
    if (preview) preview.textContent = bio.value;
  });
  displayName.addEventListener('input', function () {
    if (previewName) previewName.textContent = displayName.value;
  });
  handle.addEventListener('input', function () {
    if (previewHandle) previewHandle.textContent = handle.value;
  });
  var genreInputs = Array.prototype.slice.call(form.querySelectorAll('[name="author_genres[]"]'));
  function updateGenres() {
    var selected = genreInputs.filter(function (genre) {
      return genre.checked;
    });
    genreInputs.forEach(function (genre) {
      genre.disabled = selected.length >= 3 && !genre.checked;
    });
    genreInputs.forEach(function (genre) {
      if (genre.parentNode && genre.parentNode.classList) {
        genre.parentNode.classList.toggle('ember', genre.checked);
      }
    });
    if (previewGenres) {
      previewGenres.textContent = '';
      selected.forEach(function (genre) {
        var item = document.createElement('span');
        item.className = 'md-chip';
        item.textContent = genre.parentNode.querySelector('span').textContent;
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

  var bannerButtons = Array.prototype.slice.call(document.querySelectorAll("[data-hw-banner-preset]"));
  bannerButtons.forEach(function (button) {
    button.addEventListener("click", function () {
      bannerButtons.forEach(function (other) {
        var on = other === button;
        other.classList.toggle("on", on);
        other.setAttribute("aria-pressed", on ? "true" : "false");
      });
    });
  });
})();
