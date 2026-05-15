(function () {
  'use strict';

  function initArchive(root) {
    if (!root || root.getAttribute('data-hwca-bound') === '1') return;
    root.setAttribute('data-hwca-bound', '1');

    var form = root.querySelector('.hw-collection-archive__toolbar');
    if (!form) return;

    var sort = form.querySelector('select[name="sort"]');
    if (sort) {
      sort.addEventListener('change', function () {
        var url = new URL(String(window.location.href || ''), String(window.location.origin || 'http://localhost'));
        var value = String(sort.value || 'default');
        if (value && value !== 'default') url.searchParams.set('sort', value);
        else url.searchParams.delete('sort');
        url.searchParams.delete('hwca_page');
        url.searchParams.delete('paged');
        url.searchParams.delete('page');
        window.location.href = url.toString();
      });
    }
  }

  function init() {
    var roots = document.querySelectorAll('[data-hw-collection-archive]');
    Array.prototype.forEach.call(roots, initArchive);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
