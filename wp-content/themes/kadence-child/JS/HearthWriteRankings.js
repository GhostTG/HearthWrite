(function () {
  'use strict';
  var root = document.querySelector('[data-hw-rankings]');
  if (!root) return;

  var tabs = root.querySelectorAll('[data-hw-rk-tab]');
  var periodBtns = root.querySelectorAll('[data-hw-rk-period]');
  var periodBlurb = root.querySelector('.hw-rk__period-blurb');
  var seo = window.hwRankingsSeo || {};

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

  function currentPeriod() {
    return root.getAttribute('data-period') || 'current';
  }

  function findPanel(catId, period) {
    return root.querySelector(
      '[data-hw-rk-panel="' + catId + '"][data-hw-rk-period="' + period + '"]'
    );
  }

  function syncUrl(catId, period, pushUrl) {
    if (!pushUrl) return;
    try {
      var url = new URL(window.location.href);
      url.searchParams.set('hw_rank', catId);
      url.searchParams.set('hw_period', period);
      window.history.replaceState({}, '', url.toString());
    } catch (e) {}
    setDocumentTitle(catId);
  }

  function activate(catId, period, pushUrl) {
    catId = String(catId || 'momentum');
    period = String(period || 'current') === 'all_time' ? 'all_time' : 'current';
    var nextPanel = findPanel(catId, period);
    var currentPanel = root.querySelector('.hw-rk__panel.is-active');

    root.setAttribute('data-active', catId);
    root.setAttribute('data-period', period);

    Array.prototype.forEach.call(tabs, function (tab) {
      var on = tab.getAttribute('data-hw-rk-tab') === catId;
      tab.classList.toggle('is-active', on);
      tab.setAttribute('aria-selected', on ? 'true' : 'false');
      if (on) {
        tab.setAttribute('aria-controls', 'hw-rk-panel-' + catId + '-' + period);
      }
    });

    Array.prototype.forEach.call(periodBtns, function (btn) {
      var on = btn.getAttribute('data-hw-rk-period') === period;
      btn.classList.toggle('is-active', on);
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    });

    if (periodBlurb) {
      var activePeriodBtn = root.querySelector('.hw-rk__period-btn[data-hw-rk-period="' + period + '"]');
      var nextBlurb = activePeriodBtn ? activePeriodBtn.getAttribute('data-hw-rk-period-blurb') : '';
      if (nextBlurb) {
        periodBlurb.textContent = nextBlurb;
      }
    }

    if (!nextPanel) {
      return;
    }

    // Instant exclusive show — never leave two panels in the stacked grid cell.
    Array.prototype.forEach.call(root.querySelectorAll('[data-hw-rk-panel]'), function (panel) {
      panel.classList.remove('is-active', 'is-leaving');
      if (panel === nextPanel) {
        panel.removeAttribute('hidden');
        panel.classList.add('is-active');
      } else {
        panel.setAttribute('hidden', '');
      }
    });

    if (currentPanel !== nextPanel) {
      replayPanel(nextPanel);
    }

    syncUrl(catId, period, pushUrl);
  }

  Array.prototype.forEach.call(tabs, function (tab, i) {
    tab.style.setProperty('--hw-rk-tab-i', String(i));
    tab.addEventListener('click', function () {
      activate(tab.getAttribute('data-hw-rk-tab'), currentPeriod(), true);
    });
  });

  Array.prototype.forEach.call(periodBtns, function (btn) {
    btn.addEventListener('click', function () {
      activate(root.getAttribute('data-active') || 'momentum', btn.getAttribute('data-hw-rk-period'), true);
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
      activate(list[next].getAttribute('data-hw-rk-tab'), currentPeriod(), true);
    });
  }

  requestAnimationFrame(function () {
    root.classList.add('is-mounted');
  });

  activate(root.getAttribute('data-active') || 'momentum', currentPeriod(), false);
})();
