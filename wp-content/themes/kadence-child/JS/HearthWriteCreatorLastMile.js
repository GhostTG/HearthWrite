(function () {
  'use strict';
  var cfg = window.HWCreatorLastMile || {};
  var ajaxUrl = cfg.ajaxUrl || window.ajaxurl || '/wp-admin/admin-ajax.php';

  function post(action, payload, nonceKey) {
    var fd = new FormData();
    fd.append('action', action);
    fd.append('nonce', (nonceKey && cfg[nonceKey]) || cfg.nonce || '');
    Object.keys(payload || {}).forEach(function (k) {
      if (payload[k] !== undefined && payload[k] !== null) {
        fd.append(k, String(payload[k]));
      }
    });
    return fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) {
      return r.json();
    });
  }

  function showMsg(root, text, selector) {
    var el = root && root.querySelector(selector || '[data-hw-clm-msg]');
    if (!el && selector) {
      el = root && root.querySelector('[data-hw-clm-msg]');
    }
    if (!el) return;
    el.textContent = text;
    el.hidden = false;
  }

  // 0. Searchable Story Picker (Hearth Recs)
  var picker = document.querySelector('[data-hw-clm-picker]');
  if (picker) {
    var searchIn = picker.querySelector('[data-hw-clm-story-search]');
    var hiddenId = picker.querySelector('[data-hw-clm-story-id]');
    var menu = picker.querySelector('[data-hw-clm-story-results]');
    var srcSelect = document.querySelector('[data-hw-clm-source-story]');
    var timer = null;
    var runSearch = function (q) {
      var excludeId = srcSelect ? srcSelect.value : '0';
      post('hw_story_rec_search', { q: q, exclude_id: excludeId }, 'recsNonce').then(function (r) {
        var items = (r && r.success && r.data && Array.isArray(r.data.items)) ? r.data.items : [];
        menu.innerHTML = '';
        if (!items.length) {
          var empty = document.createElement('div');
          empty.className = 'hw-clm-picker-item';
          empty.textContent = 'No matching stories';
          menu.appendChild(empty);
          menu.hidden = false;
          return;
        }
        items.forEach(function (it) {
          var btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'hw-clm-picker-item';
          btn.setAttribute('role', 'option');
          btn.innerHTML = '<span></span><em></em>';
          btn.querySelector('span').textContent = it.title || '';
          btn.querySelector('em').textContent = 'by ' + (it.author || 'Author');
          btn.addEventListener('click', function () {
            hiddenId.value = String(it.id);
            searchIn.value = (it.title || '') + ' — ' + (it.author || '');
            menu.hidden = true;
          });
          menu.appendChild(btn);
        });
        menu.hidden = false;
      });
    };
    if (searchIn && menu && hiddenId) {
      searchIn.addEventListener('input', function () {
        hiddenId.value = '0';
        window.clearTimeout(timer);
        timer = window.setTimeout(function () {
          runSearch(searchIn.value.trim());
        }, 180);
      });
      searchIn.addEventListener('focus', function () {
        if (menu.children.length === 0) runSearch(searchIn.value.trim());
        else menu.hidden = false;
      });
      document.addEventListener('click', function (ev) {
        if (!picker.contains(ev.target)) menu.hidden = true;
      });
    }
  }

  // 1. Hearth Recs / Author Swaps (Studio -> Promotions)
  document.addEventListener('submit', function (e) {
    var form = e.target.closest('[data-hw-clm-rec-form]');
    if (!form) return;
    e.preventDefault();
    var btn = form.querySelector('button[type="submit"]');
    if (btn) btn.disabled = true;
    post('hw_story_rec_save', {
      from_story_id: form.from_story_id ? form.from_story_id.value : 0,
      to_story_id: form.to_story_id ? form.to_story_id.value : 0,
      blurb: form.blurb ? form.blurb.value : '',
      request_mutual: form.request_mutual && form.request_mutual.checked ? 1 : 0
    }, 'storyNonce').then(function (res) {
      if (btn) btn.disabled = false;
      showMsg(form, res && res.success ? 'Recommendation saved.' : ((res && res.data && res.data.message) || 'Could not save recommendation.'));
    }).catch(function () {
      if (btn) btn.disabled = false;
      showMsg(form, 'Network error saving recommendation.');
    });
  });

  document.addEventListener('click', function (e) {
    var rem = e.target.closest('[data-hw-clm-rec-remove]');
    if (rem) {
      var panel = rem.closest('.hw-clm-panel');
      post('hw_story_rec_remove', {
        from_story_id: rem.getAttribute('data-from-story'),
        to_story_id: rem.getAttribute('data-to-story')
      }, 'storyNonce').then(function (res) {
        if (res && res.success) {
          var row = rem.closest('.hw-clm-row');
          if (row) row.remove();
          showMsg(panel, 'Recommendation removed.');
        }
      });
      return;
    }

    var swap = e.target.closest('[data-hw-clm-swap-decision]');
    if (swap) {
      var sp = swap.closest('.hw-clm-panel');
      post('hw_story_rec_respond_swap', {
        rec_id: swap.getAttribute('data-rec-id'),
        decision: swap.getAttribute('data-hw-clm-swap-decision')
      }, 'storyNonce').then(function (res) {
        if (res && res.success) {
          var row = swap.closest('.hw-clm-row');
          if (row) row.remove();
          showMsg(sp, 'Swap response saved.');
        } else {
          showMsg(sp, (res && res.data && res.data.message) || 'Could not save swap response.');
        }
      });
      return;
    }

    // 2. Author Subscribers CSV Export
    var csvBtn = e.target.closest('[data-hw-clm-csv-export]');
    if (csvBtn) {
      var cp = csvBtn.closest('.hw-clm-panel');
      csvBtn.disabled = true;
      post('hw_author_export_subscribers_csv', {}, 'nonce').then(function (res) {
        csvBtn.disabled = false;
        if (res && res.success && res.data && typeof res.data.csv === 'string') {
          var blob = new Blob([res.data.csv], { type: 'text/csv;charset=utf-8' });
          var url = URL.createObjectURL(blob);
          var a = document.createElement('a');
          a.href = url;
          a.download = res.data.filename || 'hearthwrite-subscribers.csv';
          document.body.appendChild(a);
          a.click();
          a.remove();
          setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
          showMsg(cp, 'Exported ' + (res.data.count || 0) + ' subscriber rows.', '[data-hw-clm-csv-msg]');
        } else {
          showMsg(cp, (res && res.data && res.data.message) || 'Could not export CSV.', '[data-hw-clm-csv-msg]');
        }
      }).catch(function () {
        csvBtn.disabled = false;
        showMsg(cp, 'Network error exporting CSV.', '[data-hw-clm-csv-msg]');
      });
      return;
    }

    // 3a. Reader Digest Save Button (/settings/)
    var digestSave = e.target.closest('[data-hw-clm-digest-save]');
    if (digestSave) {
      var card = digestSave.closest('[data-hw-clm-digest-card]') || digestSave.closest('[data-hw-clm-digest-root]');
      var sel = card && card.querySelector('[data-hw-clm-digest-cadence]');
      if (!sel) return;
      digestSave.disabled = true;
      var payload = { cadence: sel.value };
      var optIn = card && card.querySelector('[data-hw-clm-email-export-toggle]');
      if (optIn) {
        payload.allow_author_email_export = optIn.checked ? '1' : '0';
      }
      post('hw_save_chapter_digest_pref', payload, 'storyNonce').then(function (res) {
        digestSave.disabled = false;
        showMsg(card, res && res.success ? 'Saved.' : ((res && res.data && res.data.message) || 'Could not save.'));
      }).catch(function () {
        digestSave.disabled = false;
        showMsg(card, 'Network error saving digest preference.');
      });
      return;
    }

    // 3b. Two-Stage Non-Blocking Story Digest Popover (Expand, Save, Dismiss)
    var popupExpand = e.target.closest('[data-hw-clm-popup-expand]');
    if (popupExpand) {
      var pop = popupExpand.closest('[data-hw-clm-digest-popup]');
      if (pop) {
        pop.setAttribute('data-stage', 'expanded');
        var compactStage = pop.querySelector('[data-hw-clm-stage-compact]');
        var expandedStage = pop.querySelector('[data-hw-clm-stage-expanded]');
        if (compactStage) compactStage.hidden = true;
        if (expandedStage) expandedStage.hidden = false;
        if (typeof positionDigestPopup === 'function') {
          positionDigestPopup();
        }
      }
      return;
    }

    var popupSave = e.target.closest('[data-hw-clm-popup-save]');
    if (popupSave) {
      var popCard = popupSave.closest('[data-hw-clm-digest-popup]');
      var picked = popCard && popCard.querySelector('input[name="hw_clm_digest_interval"]:checked');
      var cadence = picked ? picked.value : 'weekly';
      popupSave.disabled = true;
      post('hw_save_chapter_digest_pref', { cadence: cadence }, 'storyNonce').then(function (res) {
        popupSave.disabled = false;
        if (res && res.success) {
          showMsg(popCard, 'Saved');
          window.setTimeout(function () {
            if (popCard) popCard.hidden = true;
          }, 450);
        } else {
          showMsg(popCard, (res && res.data && res.data.message) || 'Could not save.');
        }
      }).catch(function () {
        popupSave.disabled = false;
        showMsg(popCard, 'Network error saving digest preference.');
      });
      return;
    }

    var popupClose = e.target.closest('[data-hw-clm-popup-close]');
    if (popupClose) {
      var pc = popupClose.closest('[data-hw-clm-digest-popup]');
      if (pc) pc.hidden = true;
      return;
    }
  });

  // 3c. Post-Follow Story Digest Popover Trigger (anchored directly beneath .hw-story-follow)
  var digestPopup = document.querySelector('[data-hw-clm-digest-popup]');
  var digestAnchorBtn = null;
  var positionDigestPopup = function () {
    if (!digestPopup || digestPopup.hidden || !digestAnchorBtn) return;
    var rect = digestAnchorBtn.getBoundingClientRect();
    var popRect = digestPopup.getBoundingClientRect();
    var maxLeft = Math.max(12, window.innerWidth - popRect.width - 12);
    var left = Math.max(12, Math.min(rect.left, maxLeft));
    var top = rect.bottom + 8;
    if (top + popRect.height > window.innerHeight - 12 && rect.top - popRect.height - 8 >= 12) {
      top = rect.top - popRect.height - 8;
    }
    digestPopup.style.left = Math.round(left) + 'px';
    digestPopup.style.top = Math.round(top) + 'px';
  };
  if (digestPopup) {
    var storyRoot = document.querySelector('[data-hw-story-root]') || document;
    var openDigestPopup = function (anchorEl) {
      digestAnchorBtn = anchorEl || storyRoot.querySelector('.hw-story-follow');
      if (digestPopup.parentNode !== document.body && document.body) {
        document.body.appendChild(digestPopup);
      }
      digestPopup.setAttribute('data-stage', 'compact');
      var compactStage = digestPopup.querySelector('[data-hw-clm-stage-compact]');
      var expandedStage = digestPopup.querySelector('[data-hw-clm-stage-expanded]');
      if (compactStage) compactStage.hidden = false;
      if (expandedStage) expandedStage.hidden = true;
      var msgEl = digestPopup.querySelector('[data-hw-clm-msg]');
      if (msgEl) {
        msgEl.textContent = '';
        msgEl.hidden = true;
      }
      digestPopup.hidden = false;
      positionDigestPopup();
    };
    storyRoot.querySelectorAll('.hw-story-follow').forEach(function (fb) {
      var isFollowActive = function () {
        return fb.classList.contains('is-active') || fb.getAttribute('aria-pressed') === 'true';
      };
      var wasActive = isFollowActive();
      if (typeof MutationObserver === 'function') {
        new MutationObserver(function () {
          var nowActive = isFollowActive();
          if (!wasActive && nowActive) {
            openDigestPopup(fb);
          }
          wasActive = nowActive;
        }).observe(fb, { attributes: true, attributeFilter: ['class', 'aria-pressed'] });
      }
    });
    window.addEventListener('scroll', positionDigestPopup, { capture: true, passive: true });
    window.addEventListener('resize', positionDigestPopup, { passive: true });
    document.addEventListener('click', function (ev) {
      if (digestPopup.hidden) return;
      if (digestPopup.contains(ev.target)) return;
      if (digestAnchorBtn && digestAnchorBtn.contains(ev.target)) return;
      if (ev.target && ev.target.closest && ev.target.closest('.hw-story-follow')) return;
      digestPopup.hidden = true;
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && !digestPopup.hidden) {
        digestPopup.hidden = true;
      }
    });
  }

  // 3d. Opt-In Email Export Toggle
  document.addEventListener('change', function (e) {
    var exportToggle = e.target.closest('[data-hw-clm-email-export-toggle]');
    if (exportToggle) {
      var checked = !!exportToggle.checked;
      document.querySelectorAll('[data-hw-clm-email-export-toggle]').forEach(function (cb) {
        if (cb !== exportToggle) cb.checked = checked;
      });
      var rootEl = exportToggle.closest('[data-hw-clm-digest-root]') || exportToggle.closest('form');
      post('hw_save_chapter_digest_pref', { allow_author_email_export: checked ? '1' : '0' }, 'storyNonce').then(function (res) {
        if (rootEl) {
          showMsg(rootEl, res && res.success ? 'Saved.' : ((res && res.data && res.data.message) || 'Could not save.'));
        }
      });
    }
  });

  // 4. Author Announcement Composer (unified on hw_author_announcement_publish)
  document.addEventListener('submit', function (e) {
    var form = e.target.closest('[data-hw-clm-announce-form]');
    if (!form) return;
    e.preventDefault();
    var btn = form.querySelector('button[type="submit"]');
    if (btn) btn.disabled = true;
    post('hw_author_announcement_publish', {
      story_id: form.story_id ? form.story_id.value : 0,
      subject: form.subject ? form.subject.value : '',
      body: form.body ? form.body.value : ''
    }, 'storyNonce').then(function (res) {
      if (btn) btn.disabled = false;
      if (res && res.success) {
        if (form.subject) form.subject.value = '';
        if (form.body) form.body.value = '';
      }
      showMsg(form, (res && res.data && res.data.message) || (res && res.success ? 'Announcement published.' : 'Could not publish announcement.'));
    }).catch(function () {
      if (btn) btn.disabled = false;
      showMsg(form, 'Network error publishing announcement.');
    });
  });

  // 5. KU Stub Volume Form (Studio -> Chapters, unified on hw_story_volume_set_stub)
  var stubForm = document.querySelector('[data-hw-clm-stub-form]');
  if (stubForm && stubForm.volume_id && stubForm.volume_id.tagName === 'SELECT') {
    var syncStubFields = function () {
      var opt = stubForm.volume_id.options[stubForm.volume_id.selectedIndex];
      if (!opt) return;
      if (stubForm.stubbed) stubForm.stubbed.checked = opt.getAttribute('data-stubbed') === '1';
      if (stubForm.sample_chapters) stubForm.sample_chapters.value = opt.getAttribute('data-sample-chapters') || '3';
      if (stubForm.store_url) stubForm.store_url.value = opt.getAttribute('data-store-url') || '';
      if (stubForm.store_label) stubForm.store_label.value = opt.getAttribute('data-store-label') || '';
    };
    stubForm.volume_id.addEventListener('change', syncStubFields);
  }

  document.addEventListener('submit', function (e) {
    var form = e.target.closest('[data-hw-clm-stub-form]');
    if (!form) return;
    e.preventDefault();
    var btn = form.querySelector('button[type="submit"]');
    if (btn) btn.disabled = true;
    var sampleVal = form.sample_chapters ? parseInt(form.sample_chapters.value, 10) : 3;
    if (isNaN(sampleVal)) sampleVal = 3;
    sampleVal = Math.max(0, Math.min(20, sampleVal));
    post('hw_story_volume_set_stub', {
      story_id: form.story_id ? form.story_id.value : 0,
      volume_id: form.volume_id ? form.volume_id.value : 0,
      stubbed: form.stubbed && form.stubbed.checked ? 1 : 0,
      sample_chapters: sampleVal,
      store_url: form.store_url ? form.store_url.value : '',
      store_label: form.store_label ? form.store_label.value : ''
    }, 'storyNonce').then(function (res) {
      if (btn) btn.disabled = false;
      if (res && res.success && res.data && form.volume_id && form.volume_id.tagName === 'SELECT') {
        var opt = form.volume_id.options[form.volume_id.selectedIndex];
        if (opt) {
          var isStubbed = !!res.data.stubbed;
          var base = (opt.textContent || '').replace(/\s*\u2014\s*In stores\s*$/, '');
          opt.textContent = isStubbed ? base + ' \u2014 In stores' : base;
          opt.setAttribute('data-stubbed', isStubbed ? '1' : '0');
          opt.setAttribute('data-sample-chapters', String(res.data.sample_chapters !== undefined ? res.data.sample_chapters : sampleVal));
          opt.setAttribute('data-store-url', String(res.data.store_url || ''));
          opt.setAttribute('data-store-label', String(res.data.store_label || ''));
        }
      }
      showMsg(form, res && res.success ? 'Saved.' : ((res && res.data && res.data.message) || 'Could not save.'));
    }).catch(function () {
      if (btn) btn.disabled = false;
      showMsg(form, 'Network error saving volume settings.');
    });
  });

  // 6. Interactive Chapter Atlas Map Form (Studio -> Chapters)
  document.addEventListener('submit', function (e) {
    var form = e.target.closest('[data-hw-clm-atlas-form]');
    if (!form) return;
    e.preventDefault();
    post('hw_chapter_set_atlas_map', {
      chapter_id: form.chapter_id ? form.chapter_id.value : 0,
      map_id: form.map_id ? form.map_id.value : 0,
      spoiler_safe: form.spoiler_safe && form.spoiler_safe.checked ? 1 : 0
    }, 'nonce').then(function (res) {
      showMsg(form, res && res.success ? 'Map saved.' : ((res && res.data && res.data.message) || 'Could not save map.'));
    });
  });
})();
