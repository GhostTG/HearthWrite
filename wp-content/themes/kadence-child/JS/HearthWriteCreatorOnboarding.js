(function () {
  'use strict';

  var form = document.querySelector('[data-hw-creator-profile-form]');
  if (!form) return;

  var bio = form.querySelector('[name="bio"]');
  var status = form.querySelector('[data-hw-creator-profile-status]');
  var preview = document.querySelector('[data-hw-creator-profile-preview-bio]');
  var submit = form.querySelector('[type="submit"]');

  if (!bio || !status || !submit) return;

  bio.addEventListener('input', function () {
    if (preview) preview.textContent = bio.value;
  });

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    status.textContent = '';
    submit.disabled = true;

    var data = new FormData();
    data.append('action', 'hw_profile_save');
    data.append('nonce', form.getAttribute('data-nonce') || '');
    data.append('bio', bio.value);
    data.append('digest', form.getAttribute('data-digest') === '1' ? '1' : '0');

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
