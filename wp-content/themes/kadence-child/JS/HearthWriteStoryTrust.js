/**
 * Story trust — ownership re-verify + story report UI.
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

  function syncEvidenceRequirement(form) {
    var reason = form.querySelector('[data-hw-trust-report-reason]');
    var evidence = form.querySelector('[data-hw-trust-evidence-url]');
    var hint = form.querySelector('[data-hw-trust-evidence-hint]');
    var notesLabel = form.querySelector('[data-hw-trust-notes-label]');
    var key = reason ? reason.value : 'stolen_work';
    var needsEvidence = key === 'stolen_work';
    var needsNotes = key === 'other';

    if (evidence) {
      evidence.required = needsEvidence;
      evidence.setAttribute('aria-required', needsEvidence ? 'true' : 'false');
    }
    if (hint) {
      hint.textContent = needsEvidence
        ? 'Link to the original work (required for stolen-work reports).'
        : 'Optional link that helps moderators review this report.';
    }
    if (notesLabel) {
      notesLabel.textContent = needsNotes ? 'Notes (required)' : 'Notes (optional)';
    }
  }

  function placeReportPanel(details, form) {
    var summary = details.querySelector('summary');
    if (!summary) return;
    var rect = summary.getBoundingClientRect();
    var width = Math.max(320, Math.min(360, window.innerWidth - 24));
    var left = rect.left;
    if (left + width > window.innerWidth - 12) {
      left = window.innerWidth - width - 12;
    }

    document.body.appendChild(form);
    form.classList.add('hw-trust-report-panel--portal', 'is-open');
    form.style.top = (rect.bottom + 10) + 'px';
    form.style.left = Math.max(12, left) + 'px';
    form.style.minWidth = width + 'px';
    form.style.width = width + 'px';
  }

  function restoreReportPanel(details, form) {
    form.classList.remove('hw-trust-report-panel--portal', 'is-open');
    form.removeAttribute('style');
    details.appendChild(form);
  }

  function bindReport(form) {
    if (!form || form.dataset.hwTrustBound === '1') return;
    form.dataset.hwTrustBound = '1';

    var details = form.closest('[data-hw-trust-report]');
    var nonce = (window.hwStoryTrust && window.hwStoryTrust.nonce) || '';
    var reason = form.querySelector('[data-hw-trust-report-reason]');

    syncEvidenceRequirement(form);
    if (reason) {
      reason.addEventListener('change', function () {
        syncEvidenceRequirement(form);
      });
    }

    if (details) {
      details.addEventListener('toggle', function () {
        if (details.open) {
          placeReportPanel(details, form);
          syncEvidenceRequirement(form);
        } else {
          restoreReportPanel(details, form);
        }
      });

      window.addEventListener('resize', function () {
        if (details.open && form.parentNode === document.body) {
          placeReportPanel(details, form);
        }
      });

      // Match list/status menus: close on scroll so fixed panels do not drift.
      window.addEventListener('scroll', function () {
        if (details.open) {
          details.open = false;
        }
      }, true);

      document.addEventListener('click', function (e) {
        if (!details.open) return;
        var t = e.target;
        if (details.contains(t) || form.contains(t)) return;
        details.open = false;
      });

      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && details.open) {
          details.open = false;
        }
      });
    }

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var storyId = form.getAttribute('data-story-id') || '0';
      var evidence = form.querySelector('[name="evidence_url"]');
      var notes = form.querySelector('[name="notes"]');
      var reasonEl = form.querySelector('[name="reason"]');
      var msg = form.querySelector('[data-hw-trust-report-msg]');
      var submitBtn = form.querySelector('[type="submit"]');
      if (submitBtn) submitBtn.disabled = true;

      post('hw_story_trust_report', {
        story_id: storyId,
        reason: reasonEl ? reasonEl.value : 'stolen_work',
        evidence_url: evidence ? evidence.value : '',
        notes: notes ? notes.value : '',
      }, nonce).then(function (res) {
        var text = (res && res.data && res.data.message) || (res && res.success ? 'Submitted.' : 'Could not submit.');
        if (msg) {
          msg.hidden = false;
          msg.textContent = text;
          msg.classList.toggle('is-error', !(res && res.success));
        }
        if (res && res.success) {
          form.reset();
          syncEvidenceRequirement(form);
          if (details) {
            window.setTimeout(function () {
              details.open = false;
            }, 900);
          }
        }
      }).finally(function () {
        if (submitBtn) submitBtn.disabled = false;
      });
    });
  }

  Array.prototype.forEach.call(document.querySelectorAll('[data-hw-story-reverify]'), bindReverify);
  Array.prototype.forEach.call(document.querySelectorAll('[data-hw-trust-report-form]'), bindReport);
})();
