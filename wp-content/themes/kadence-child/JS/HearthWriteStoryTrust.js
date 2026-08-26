/**
 * Story trust — ownership re-verify + stolen-work report UI.
 */
(function () {
  'use strict';

  function post(action, data, nonce) {
    var body = new FormData();
    body.append('action', action);
    body.append('nonce', nonce || '');
    Object.keys(data || {}).forEach(function (k) {
      body.append(k, data[k] == null ? '' : String(data[k]));
    });
    var url = (window.hwStoryTrust && window.hwStoryTrust.ajaxUrl) || (window.hwAdChapters && window.hwAdChapters.ajaxUrl) || '/wp-admin/admin-ajax.php';
    return fetch(url, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) {
      return r.json();
    });
  }

  function bindReverify(root) {
    if (!root) return;
    var storyId = root.getAttribute('data-story-id') || '0';
    var startBtn = root.querySelector('[data-hw-reverify-start]');
    var checkBtn = root.querySelector('[data-hw-reverify-check]');
    var platform = root.querySelector('[data-hw-reverify-platform]');
    var urlInput = root.querySelector('[data-hw-reverify-url]');
    var tokenWrap = root.querySelector('[data-hw-reverify-token-wrap]');
    var tokenEl = root.querySelector('[data-hw-reverify-token]');
    var msg = root.querySelector('[data-hw-reverify-msg]');
    var challengeId = '';
    var nonce = (window.hwStoryTrust && window.hwStoryTrust.nonce) || (window.hwAdChapters && window.hwAdChapters.nonce) || '';

    function showMsg(text, ok) {
      if (!msg) return;
      msg.hidden = !text;
      msg.textContent = text || '';
      msg.classList.toggle('is-error', !ok);
    }

    if (startBtn) {
      startBtn.addEventListener('click', function () {
        post('hw_story_reverify_start', {
          story_id: storyId,
          platform: platform ? platform.value : 'royalroad',
          evidence_url: urlInput ? urlInput.value : '',
        }, nonce).then(function (res) {
          if (!res || !res.success) {
            showMsg((res && res.data && res.data.message) || 'Could not start verification.', false);
            return;
          }
          challengeId = res.data.challenge_id || '';
          if (tokenEl) tokenEl.textContent = res.data.token_text || '';
          if (tokenWrap) tokenWrap.hidden = false;
          if (checkBtn) checkBtn.disabled = false;
          showMsg('Token ready — place it on the source page, then check.', true);
        });
      });
    }
    if (checkBtn) {
      checkBtn.addEventListener('click', function () {
        post('hw_story_reverify_check', {
          story_id: storyId,
          challenge_id: challengeId,
        }, nonce).then(function (res) {
          if (!res || !res.success) {
            showMsg((res && res.data && res.data.message) || 'Not verified yet.', false);
            return;
          }
          showMsg('Ownership verified. You can publish chapters.', true);
          if (checkBtn) checkBtn.disabled = true;
          if (startBtn) startBtn.disabled = true;
        });
      });
    }
  }

  function bindReport(form) {
    if (!form) return;
    var nonce = (window.hwStoryTrust && window.hwStoryTrust.nonce) || '';
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var storyId = form.getAttribute('data-story-id') || '0';
      var evidence = form.querySelector('[name="evidence_url"]');
      var notes = form.querySelector('[name="notes"]');
      var msg = form.querySelector('[data-hw-trust-report-msg]');
      post('hw_story_trust_report', {
        story_id: storyId,
        evidence_url: evidence ? evidence.value : '',
        notes: notes ? notes.value : '',
      }, nonce).then(function (res) {
        var text = (res && res.data && res.data.message) || (res && res.success ? 'Submitted.' : 'Could not submit.');
        if (msg) {
          msg.hidden = false;
          msg.textContent = text;
        }
        if (res && res.success) form.reset();
      });
    });
  }

  Array.prototype.forEach.call(document.querySelectorAll('[data-hw-story-reverify]'), bindReverify);
  Array.prototype.forEach.call(document.querySelectorAll('[data-hw-trust-report-form]'), bindReport);
})();
