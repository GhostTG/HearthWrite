/**
 * HearthWrite Guidebook — light client polish (sidebar focus, search UX).
 */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState !== 'loading') {
      fn();
    } else {
      document.addEventListener('DOMContentLoaded', fn);
    }
  }

  ready(function () {
    var root = document.querySelector('[data-hw-guidebook]');
    if (!root) {
      return;
    }

    var active = root.querySelector('.hw-gb-sidebar a.is-active');
    if (active && typeof active.scrollIntoView === 'function') {
      try {
        active.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      } catch (e) {
        active.scrollIntoView(false);
      }
    }

    var input = root.querySelector('#hw-gb-q');
    if (input && !input.value) {
      // Prefer keyboard users who land on the hub.
      if (window.matchMedia && window.matchMedia('(min-width: 900px)').matches) {
        // Soft focus only when no other field is active.
        if (document.activeElement === document.body || document.activeElement === null) {
          input.focus({ preventScroll: true });
        }
      }
    }
  });
})();
