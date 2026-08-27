(function () {
  'use strict';
  var root = document.querySelector('[data-hw-suggestions]');
  if (!root) return;

  requestAnimationFrame(function () {
    root.classList.add('is-mounted');
  });

  var composer = root.querySelector('[data-hw-community-topic]');
  var focusBtn = root.querySelector('[data-hw-suggestions-focus-composer]');

  if (focusBtn && composer) {
    focusBtn.addEventListener('click', function () {
      composer.scrollIntoView({ behavior: 'smooth', block: 'center' });
      window.setTimeout(function () {
        var title = composer.querySelector('input[name="title"]');
        if (title) title.focus();
      }, 320);
    });
  }

  if (composer) {
    composer.addEventListener('focusin', function () {
      composer.classList.add('is-focused');
    });
    composer.addEventListener('focusout', function () {
      composer.classList.remove('is-focused');
    });
  }
})();
