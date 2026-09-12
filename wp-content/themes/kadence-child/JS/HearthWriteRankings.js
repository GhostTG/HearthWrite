(function () {
  'use strict';
  var root = document.querySelector('[data-hw-rankings]');
  if (!root) return;

  var tabs = root.querySelectorAll('[data-hw-rk-tab]');
  var panels = root.querySelectorAll('[data-hw-rk-panel]');
  var seo = window.hwRankingsSeo || {};
  var PANEL_MS = 340;

  function fullTitle(part) {
    part = String(part || '').trim();
    var site = String(seo.siteName || '').trim();
    var sep = String(seo.sep || '-').trim() || '-';
    if (!part) return site;
    if (!site) return part;
    return part + ' ' + sep + ' ' + site;
  }

  function setDocumentTitle(id) {
    var map = seo.titles || {};
    var part = map[id] || map.momentum || '';
    if (part) {
      document.title = fullTitle(part);
    }
  }

  function replay(el) {
    if (!el) return;
    el.style.animation = 'none';
    void el.offsetWidth;
    el.style.animation = '';
  }

  function replayPanel(panel) {
    if (!panel) return;
    var blurb = panel.querySelector('.hw-rk__panel-blurb');
    if (blurb) replay(blurb);
    Array.prototype.forEach.call(panel.querySelectorAll('.hw-rk__card'), replay);
  }

  function activate(id, pushUrl) {
    id = String(id || 'momentum');
    var currentPanel = root.querySelector('.hw-rk__panel.is-active');
    var nextPanel = root.querySelector('[data-hw-rk-panel="' + id + '"]');

    root.setAttribute('data-active', id);

    Array.prototype.forEach.call(tabs, function (tab) {
      var on = tab.getAttribute('data-hw-rk-tab') === id;
      tab.classList.toggle('is-active', on);
      tab.setAttribute('aria-selected', on ? 'true' : 'false');
    });

    if (!nextPanel) {
      return;
    }

    if (currentPanel === nextPanel) {
      if (pushUrl) {
        try {
          var sameUrl = new URL(window.location.href);
          sameUrl.searchParams.set('hw_rank', id);
          window.history.replaceState({}, '', sameUrl.toString());
        } catch (e) {}
        setDocumentTitle(id);
      }
      return;
    }

    if (currentPanel) {
      currentPanel.classList.remove('is-active');
      currentPanel.classList.add('is-leaving');
      currentPanel.removeAttribute('hidden');
    }

    nextPanel.removeAttribute('hidden');
    void nextPanel.offsetWidth;
    nextPanel.classList.remove('is-leaving');
    nextPanel.classList.add('is-active');
    replayPanel(nextPanel);

    window.setTimeout(function () {
      if (currentPanel && currentPanel !== nextPanel) {
        currentPanel.setAttribute('hidden', '');
        currentPanel.classList.remove('is-leaving');
      }
    }, PANEL_MS);

    if (pushUrl) {
      try {
        var url = new URL(window.location.href);
        url.searchParams.set('hw_rank', id);
        window.history.replaceState({}, '', url.toString());
      } catch (e) {}
      setDocumentTitle(id);
    }
  }

  Array.prototype.forEach.call(tabs, function (tab, i) {
    tab.style.setProperty('--hw-rk-tab-i', String(i));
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

  requestAnimationFrame(function () {
    root.classList.add('is-mounted');
  });

  activate(root.getAttribute('data-active') || 'momentum', false);
})();
