(function () {
  'use strict';

  var cfg = window.hwFeaturePromo || {};
  var prefix = cfg.storagePrefix || 'hw_feature_promo_dismiss_';
  var dismissDays = Math.max(1, parseInt(cfg.dismissDays, 10) || 14);
  var ttlMs = dismissDays * 24 * 60 * 60 * 1000;

  function readDismissed(id) {
    try {
      var raw = localStorage.getItem(prefix + id);
      if (!raw) {
        return false;
      }
      var ts = parseInt(raw, 10);
      if (!ts || Number.isNaN(ts)) {
        return false;
      }
      return Date.now() - ts < ttlMs;
    } catch (e) {
      return false;
    }
  }

  function writeDismissed(id) {
    try {
      localStorage.setItem(prefix + id, String(Date.now()));
    } catch (e) {
      /* ignore quota / private mode */
    }
  }

  function hideStrip(strip) {
    strip.classList.add('is-dismissed');
    strip.classList.remove('is-ready');
    document.body.classList.remove('hw-feature-promo-active');
    document.documentElement.style.removeProperty('--hw-feature-promo-h');
  }

  function initStrip(strip) {
    var id = strip.getAttribute('data-hw-feature-promo-id') || 'feature';
    if (readDismissed(id)) {
      hideStrip(strip);
      return;
    }

    strip.classList.add('is-ready');

    function updateHeight() {
      if (strip.classList.contains('is-dismissed')) {
        return;
      }
      if (window.matchMedia('(max-width: 720px)').matches) {
        document.documentElement.style.setProperty('--hw-feature-promo-h', strip.getBoundingClientRect().height + 'px');
      } else {
        document.documentElement.style.removeProperty('--hw-feature-promo-h');
      }
    }

    updateHeight();
    window.addEventListener('resize', updateHeight);
    if (window.ResizeObserver) {
      new ResizeObserver(function () {
        if (!strip.classList.contains('is-dismissed')) {
          updateHeight();
        }
      }).observe(strip);
    }

    var btn = strip.querySelector('[data-hw-feature-promo-dismiss]');
    if (!btn) {
      return;
    }

    btn.addEventListener('click', function () {
      writeDismissed(id);
      hideStrip(strip);
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    var strip = document.querySelector('[data-hw-feature-promo-strip]');
    if (strip) {
      initStrip(strip);
    }
  });
})();
