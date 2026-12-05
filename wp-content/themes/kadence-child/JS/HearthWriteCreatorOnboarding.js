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
    if (previewGenres) {
      previewGenres.textContent = '';
      selected.forEach(function (genre) {
        var item = document.createElement('li');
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
        });
      })
      .catch(function (error) {
        status.textContent = error.message || 'Profile could not be saved.';
      })
      .finally(function () {
        submit.disabled = false;
      });
  });
})();
