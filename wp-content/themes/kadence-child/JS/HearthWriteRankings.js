(function () {
  'use strict';
  var root = document.querySelector('[data-hw-rankings]');
  if (!root) return;

  var tabs = root.querySelectorAll('[data-hw-rk-tab]');
  var panels = root.querySelectorAll('[data-hw-rk-panel]');

  function replay(el) {
    if (!el) return;
    el.style.animation = 'none';
    void el.offsetWidth;
    el.style.animation = '';
  }

  function activate(id, pushUrl) {
    id = String(id || 'momentum');
    root.setAttribute('data-active', id);

    Array.prototype.forEach.call(tabs, function (tab) {
      var on = tab.getAttribute('data-hw-rk-tab') === id;
      tab.classList.toggle('is-active', on);
      tab.setAttribute('aria-selected', on ? 'true' : 'false');
    });

    Array.prototype.forEach.call(panels, function (panel) {
      var on = panel.getAttribute('data-hw-rk-panel') === id;
      panel.hidden = !on;
      panel.classList.toggle('is-active', on);
      if (on) {
        Array.prototype.forEach.call(
          panel.querySelectorAll('.hw-rk__card'),
          replay
        );
      }
    });

    if (pushUrl) {
      try {
        var url = new URL(window.location.href);
        url.searchParams.set('hw_rank', id);
        window.history.replaceState({}, '', url.toString());
      } catch (e) {}
    }
  }

  Array.prototype.forEach.call(tabs, function (tab) {
    tab.addEventListener('click', function () {
      activate(tab.getAttribute('data-hw-rk-tab'), true);
    });
  });

  var bar = root.querySelector('.hw-rk__bar');
  if (bar) {
    bar.addEventListener('keydown', function (e) {
      if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
      var list = Array.prototype.slice.call(tabs);
      var idx = list.findIndex(function (t) {
        return t.classList.contains('is-active');
      });
      if (idx < 0) return;
      e.preventDefault();
      var next = e.key === 'ArrowRight' ? (idx + 1) % list.length : (idx - 1 + list.length) % list.length;
      list[next].focus();
      activate(list[next].getAttribute('data-hw-rk-tab'), true);
    });
  }

  activate(root.getAttribute('data-active') || 'momentum', false);
})();
