/**
 * Hearthwrite shared toast + confirm sheet (Controls kit v2).
 *
 * window.hwToast(message, { tone?: 'ok'|'err'|'neutral', duration?: ms })
 * window.hwConfirm(message, { title?, confirmLabel?, cancelLabel?, danger? }) → Promise<boolean>
 *
 * Safe no-op if DOM is unavailable. Does not change AJAX contracts.
 */
(function (global) {
  'use strict';

  var TOAST_HOST_ID = 'hw-toast-host';
  var CONFIRM_HOST_ID = 'hw-confirm-host';
  var reduceMotion =
    typeof global.matchMedia === 'function' &&
    global.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function ensureToastHost() {
    var host = document.getElementById(TOAST_HOST_ID);
    if (host) return host;
    host = document.createElement('div');
    host.id = TOAST_HOST_ID;
    host.className = 'hw-toast-host';
    host.setAttribute('aria-live', 'polite');
    host.setAttribute('aria-relevant', 'additions');
    document.body.appendChild(host);
    return host;
  }

  function hwToast(message, opts) {
    if (!message || !document.body) return;
    opts = opts || {};
    var tone = opts.tone === 'err' || opts.tone === 'error' ? 'err' : opts.tone === 'neutral' ? 'neutral' : 'ok';
    var duration = typeof opts.duration === 'number' ? opts.duration : tone === 'err' ? 4200 : 3200;
    var host = ensureToastHost();
    var el = document.createElement('div');
    el.className = 'hw-toast hw-toast--' + tone;
    el.setAttribute('role', 'status');
    el.textContent = String(message);
    host.appendChild(el);

    // Force layout so enter transition runs.
    void el.offsetWidth;
    el.classList.add('is-in');

    var hide = function () {
      el.classList.remove('is-in');
      el.classList.add('is-out');
      var remove = function () {
        if (el.parentNode) el.parentNode.removeChild(el);
      };
      if (reduceMotion) {
        remove();
        return;
      }
      global.setTimeout(remove, 220);
    };

    var timer = global.setTimeout(hide, duration);
    el.addEventListener('click', function () {
      global.clearTimeout(timer);
      hide();
    });
  }

  function ensureConfirmHost() {
    var host = document.getElementById(CONFIRM_HOST_ID);
    if (host) return host;
    host = document.createElement('div');
    host.id = CONFIRM_HOST_ID;
    host.className = 'hw-confirm-host';
    host.hidden = true;
    host.innerHTML =
      '<div class="hw-confirm" role="dialog" aria-modal="true" aria-labelledby="hw-confirm-title">' +
      '<div class="hw-confirm__panel">' +
      '<h2 class="hw-confirm__title" id="hw-confirm-title"></h2>' +
      '<p class="hw-confirm__body"></p>' +
      '<div class="hw-confirm__actions">' +
      '<button type="button" class="hw-btn hw-btn--quiet" data-hw-confirm-cancel></button>' +
      '<button type="button" class="hw-btn hw-btn--primary" data-hw-confirm-ok></button>' +
      '</div></div></div>';
    document.body.appendChild(host);
    return host;
  }

  function hwConfirm(message, opts) {
    opts = opts || {};
    if (!document.body) {
      return Promise.resolve(false);
    }
    var host = ensureConfirmHost();
    var panel = host.querySelector('.hw-confirm');
    var titleEl = host.querySelector('.hw-confirm__title');
    var bodyEl = host.querySelector('.hw-confirm__body');
    var okBtn = host.querySelector('[data-hw-confirm-ok]');
    var cancelBtn = host.querySelector('[data-hw-confirm-cancel]');
    if (!panel || !titleEl || !bodyEl || !okBtn || !cancelBtn) {
      return Promise.resolve(false);
    }

    titleEl.textContent = opts.title || 'Confirm';
    bodyEl.textContent = String(message || '');
    okBtn.textContent = opts.confirmLabel || 'Confirm';
    cancelBtn.textContent = opts.cancelLabel || 'Cancel';
    okBtn.classList.toggle('hw-btn--danger', !!opts.danger);
    okBtn.classList.toggle('hw-btn--primary', !opts.danger);

    host.hidden = false;
    document.documentElement.classList.add('hw-confirm-open');
    okBtn.focus();

    return new Promise(function (resolve) {
      var settled = false;
      function finish(value) {
        if (settled) return;
        settled = true;
        host.hidden = true;
        document.documentElement.classList.remove('hw-confirm-open');
        host.removeEventListener('click', onBackdrop);
        document.removeEventListener('keydown', onKey);
        okBtn.removeEventListener('click', onOk);
        cancelBtn.removeEventListener('click', onCancel);
        resolve(value);
      }
      function onOk() {
        finish(true);
      }
      function onCancel() {
        finish(false);
      }
      function onBackdrop(e) {
        if (e.target === host || e.target === panel) finish(false);
      }
      function onKey(e) {
        if (e.key === 'Escape') finish(false);
      }
      okBtn.addEventListener('click', onOk);
      cancelBtn.addEventListener('click', onCancel);
      host.addEventListener('click', onBackdrop);
      document.addEventListener('keydown', onKey);
    });
  }

  global.hwToast = hwToast;
  global.hwConfirm = hwConfirm;
})(typeof window !== 'undefined' ? window : this);
