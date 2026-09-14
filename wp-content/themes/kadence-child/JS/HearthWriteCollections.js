/**
 * Hearthwrite Collections page: carousel strips + genre tabs.
 * Scoped to [data-hw-collections-shell] to avoid double-binding homepage strips.
 */
(function () {
  'use strict';

  var TITLE_MAX_REM = 0.98;
  var TITLE_MIN_REM = 0.72;
  var TITLE_STEP = 0.02;
  var STRIP_GAP_PX = 18;

  function fitCardTitles(root) {
    var scope = root || document;
    var links = scope.querySelectorAll('.hw-collections-ranked-card .hw-home-card-body h3 a');
    Array.prototype.forEach.call(links, function (link) {
      var h3 = link.parentElement;
      if (!h3) return;
      var maxRem = TITLE_MAX_REM;
      if (link.closest('.hw-collections-genre-panel')) {
        maxRem = 1.02;
      }
      h3.style.fontSize = maxRem + 'rem';
      link.style.fontSize = '';
      var size = maxRem;
      var guard = 0;
      while (guard++ < 40 && size > TITLE_MIN_REM && h3.scrollHeight > h3.clientHeight + 1) {
        size = Math.max(TITLE_MIN_REM, size - TITLE_STEP);
        h3.style.fontSize = size.toFixed(2) + 'rem';
      }
    });
  }

  function stepMove(strip, dir) {
    var viewport = strip.querySelector('.hw-home-card-strip-viewport');
    var track = strip.querySelector('.hw-home-card-grid--scroll');
    if (!viewport || !track) return;
    var gap = STRIP_GAP_PX;
    var card = track.querySelector('.hw-home-card');
    var step = 252 + gap;
    if (card) {
      var r = card.getBoundingClientRect();
      step = r.width + gap;
    }
    var maxOff = Math.max(0, track.scrollWidth - viewport.clientWidth);
    var cur = parseFloat(track.getAttribute('data-hw-strip-offset') || '0') || 0;
    cur += dir * step;
    if (cur < 0) cur = 0;
    if (cur > maxOff) cur = maxOff;
    track.setAttribute('data-hw-strip-offset', String(cur));
    track.style.transform = 'translate3d(' + (-cur) + 'px,0,0)';
    var prev = strip.querySelector('[data-hw-strip-prev]');
    var next = strip.querySelector('[data-hw-strip-next]');
    if (prev) prev.disabled = cur <= 0;
    if (next) next.disabled = cur >= maxOff - 0.5;
  }

  function bindStrip(strip) {
    if (strip.getAttribute('data-hw-collections-strip-bound') === '1') return;
    strip.setAttribute('data-hw-collections-strip-bound', '1');
    var track = strip.querySelector('.hw-home-card-grid--scroll');
    var prev = strip.querySelector('[data-hw-strip-prev]');
    var next = strip.querySelector('[data-hw-strip-next]');
    if (!track) return;
    track.setAttribute('data-hw-strip-offset', '0');
    track.style.transform = 'translate3d(0,0,0)';
    function clamp() {
      var viewport = strip.querySelector('.hw-home-card-strip-viewport');
      if (!viewport) return;
      var maxOff = Math.max(0, track.scrollWidth - viewport.clientWidth);
      var cur = parseFloat(track.getAttribute('data-hw-strip-offset') || '0') || 0;
      if (cur > maxOff) {
        cur = maxOff;
        track.setAttribute('data-hw-strip-offset', String(cur));
        track.style.transform = 'translate3d(' + (-cur) + 'px,0,0)';
      }
      if (prev) prev.disabled = cur <= 0;
      if (next) next.disabled = cur >= maxOff - 0.5;
    }
    if (prev) prev.addEventListener('click', function () { stepMove(strip, -1); });
    if (next) next.addEventListener('click', function () { stepMove(strip, 1); });
    window.addEventListener('resize', function () {
      fitCardTitles(strip);
      clamp();
    });
    fitCardTitles(strip);
    clamp();
  }

  function bindGenreTabs(shell) {
    var tabs = shell.querySelectorAll('[data-hw-collections-genre-tab]');
    var panels = shell.querySelectorAll('[data-hw-collections-genre-panel]');
    if (!tabs.length || !panels.length) return;

    function inflateGenrePanel(panel) {
      if (!panel) return;
      var tpl = panel.querySelector('template[data-hw-genre-lazy]');
      if (!tpl) return;
      panel.appendChild(tpl.content.cloneNode(true));
      tpl.remove();
    }

    function show(slug) {
      slug = String(slug || '');
      tabs.forEach(function (el) {
        var s = el.getAttribute('data-hw-collections-genre-tab') || '';
        el.classList.toggle('is-active', s === slug);
        el.setAttribute('aria-selected', s === slug ? 'true' : 'false');
      });
      panels.forEach(function (el) {
        var s = el.getAttribute('data-hw-collections-genre-panel') || '';
        el.classList.toggle('is-active', s === slug);
      });
      var panel = shell.querySelector('[data-hw-collections-genre-panel="' + slug + '"]');
      inflateGenrePanel(panel);
      window.dispatchEvent(new Event('resize'));
      var gstrip = panel ? panel.querySelector('[data-hw-card-strip]') : null;
      if (gstrip) bindStrip(gstrip);
      if (panel) fitCardTitles(panel);
    }

    tabs.forEach(function (el) {
      el.addEventListener('click', function () {
        var slug = el.getAttribute('data-hw-collections-genre-tab') || '';
        show(slug);
      });
    });

    var shuffle = shell.querySelector('[data-hw-collections-genre-shuffle]');
    if (shuffle) {
      shuffle.addEventListener('click', function () {
        var slugs = [];
        for (var i = 0; i < tabs.length; i++) {
          var s = tabs[i].getAttribute('data-hw-collections-genre-tab') || '';
          if (s) slugs.push(s);
        }
        if (slugs.length < 2) return;
        var cur = '';
        for (var j = 0; j < tabs.length; j++) {
          if (tabs[j].classList.contains('is-active')) {
            cur = tabs[j].getAttribute('data-hw-collections-genre-tab') || '';
            break;
          }
        }
        var next = slugs[Math.floor(Math.random() * slugs.length)];
        var guard = 0;
        while (next === cur && guard++ < 16) {
          next = slugs[Math.floor(Math.random() * slugs.length)];
        }
        show(next);
      });
    }

    var initial = shell.querySelector('[data-hw-collections-genre-tab].is-active');
    var slug0 = initial ? (initial.getAttribute('data-hw-collections-genre-tab') || '') : '';
    if (!slug0 && tabs[0]) slug0 = tabs[0].getAttribute('data-hw-collections-genre-tab') || '';
    show(slug0);
  }

  function init() {
    var shell = document.querySelector('[data-hw-collections-shell]');
    if (!shell) return;
    Array.prototype.forEach.call(shell.querySelectorAll('[data-hw-card-strip]'), bindStrip);
    bindGenreTabs(shell);
    fitCardTitles(shell);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
