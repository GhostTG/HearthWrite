/**
 * Reader Library — single shelf gallery + rail scroll.
 */
(function () {
  'use strict';

  var root = document.querySelector('[data-hw-library]');
  if (!root) return;

  function bindRail(carousel) {
    var viewport = carousel.querySelector('[data-hw-lib-rail-viewport]');
    var prev = carousel.querySelector('[data-hw-lib-rail-prev]');
    var next = carousel.querySelector('[data-hw-lib-rail-next]');
    if (!viewport) return;

    function update() {
      var max = viewport.scrollWidth - viewport.clientWidth;
      var x = viewport.scrollLeft;
      if (prev) prev.hidden = x <= 4;
      if (next) next.hidden = x >= max - 4 || max <= 4;
    }

    function step(dir) {
      viewport.scrollBy({ left: dir * Math.max(180, viewport.clientWidth * 0.7), behavior: 'smooth' });
    }

    if (prev) prev.addEventListener('click', function () { step(-1); });
    if (next) next.addEventListener('click', function () { step(1); });
    viewport.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update);
    update();
  }

  root.querySelectorAll('.hw-lib-rail__carousel').forEach(bindRail);

  var gallery = root.querySelector('[data-hw-lib-gallery]');
  if (gallery) {
    var titleEl = gallery.querySelector('[data-hw-lib-gallery-title]');
    var metaEl = gallery.querySelector('[data-hw-lib-gallery-meta]');
    var panels = gallery.querySelectorAll('[data-hw-lib-gallery-panel]');
    var tabs = root.querySelectorAll('[data-hw-lib-shelf-tab]');

    function activate(id) {
      var active = null;
      panels.forEach(function (panel) {
        var on = panel.getAttribute('data-hw-lib-gallery-panel') === id;
        panel.hidden = !on;
        panel.classList.toggle('is-active', on);
        if (on) active = panel;
      });
      tabs.forEach(function (tab) {
        tab.classList.toggle('is-active', tab.getAttribute('data-hw-lib-shelf-tab') === id);
      });
      if (active) {
        if (titleEl) titleEl.textContent = active.getAttribute('data-label') || '';
        if (metaEl) {
          var n = parseInt(active.getAttribute('data-count') || '0', 10);
          metaEl.textContent = n === 1 ? '1 title' : n + ' titles';
        }
        var car = active.querySelector('.hw-lib-rail__carousel');
        if (car) bindRail(car);
      }
    }

    tabs.forEach(function (tab) {
      tab.addEventListener('click', function () {
        activate(tab.getAttribute('data-hw-lib-shelf-tab') || '');
      });
    });

    var initial = gallery.querySelector('.hw-lib-gallery__panel.is-active') || gallery.querySelector('.hw-lib-gallery__panel:not([hidden])');
    if (initial) activate(initial.getAttribute('data-hw-lib-gallery-panel') || '');
  }
})();
