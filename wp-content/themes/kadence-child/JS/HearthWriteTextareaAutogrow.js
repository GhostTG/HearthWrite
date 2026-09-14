/**
 * Auto-grow Hearthwrite response textareas (no manual resize handle).
 * Grows only when content exceeds the current box height.
 */
(function () {
  'use strict';

  var SELECTOR = [
    '.hw-story-page .hw-review-form textarea',
    '.hw-story-page .hw-story-art__form textarea',
    '.hw-story-page .hw-community textarea',
    '.hw-discussion-form textarea',
    '.hw-discussion-reply-form textarea',
    '.hw-suggestions textarea',
    '.hw-community__new-topic textarea',
    '.hw-community__reply-form textarea',
    '.hw-arena textarea',
    '.hw-profile__customize textarea',
    '.hw-profile-guestbook textarea',
    '.hw-qb__post-card textarea',
    '.hw-messages textarea',
    'textarea.hw-autogrow'
  ].join(',');

  function maxHeight(el) {
    var attr = parseInt(el.getAttribute('data-hw-max-h') || '', 10);
    if (attr > 0) return attr;
    return 480;
  }

  function grow(el) {
    if (!el || el.tagName !== 'TEXTAREA') return;
    var minH = 0;
    try {
      minH = parseFloat(window.getComputedStyle(el).minHeight) || 0;
    } catch (e) {
      minH = 0;
    }
    el.style.height = 'auto';
    var next = Math.max(minH, el.scrollHeight);
    var cap = maxHeight(el);
    if (next > cap) {
      el.style.height = cap + 'px';
      el.style.overflowY = 'auto';
    } else {
      el.style.height = next + 'px';
      el.style.overflowY = 'hidden';
    }
  }

  function bindAll(root) {
    var scope = root && root.querySelectorAll ? root : document;
    scope.querySelectorAll(SELECTOR).forEach(function (el) {
      grow(el);
    });
  }

  document.addEventListener(
    'input',
    function (e) {
      var t = e.target;
      if (!t || t.tagName !== 'TEXTAREA') return;
      if (t.matches(SELECTOR)) grow(t);
    },
    true
  );

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      bindAll(document);
    });
  } else {
    bindAll(document);
  }

  // Late-mounted composers (modals / tabs).
  document.addEventListener(
    'focusin',
    function (e) {
      var t = e.target;
      if (t && t.tagName === 'TEXTAREA' && t.matches(SELECTOR)) grow(t);
    },
    true
  );

  window.hwTextareaAutogrow = { grow: grow, bindAll: bindAll };
})();
