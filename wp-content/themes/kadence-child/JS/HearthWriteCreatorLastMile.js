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

  function showMsg(root, text) {
    var el = root && root.querySelector('[data-hw-clm-msg]');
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
        }
      });
      return;
    }

    // 2. Author Subscribers CSV Export
    var csvBtn = e.target.closest('[data-hw-clm-export-csv]');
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
          showMsg(cp, 'Exported ' + (res.data.count || 0) + ' subscriber rows.');
        } else {
          showMsg(cp, (res && res.data && res.data.message) || 'Could not export CSV.');
        }
      }).catch(function () {
        csvBtn.disabled = false;
        showMsg(cp, 'Network error exporting CSV.');
      });
    }
  });

  // 3. Reader Digest Cadence (/settings/ & Story Hero Follow Popover)
  document.addEventListener('change', function (e) {
    var sel = e.target.closest('[data-hw-clm-digest-select]');
    if (!sel) return;
    var root = sel.closest('[data-hw-clm-digest-root]');
    post('hw_reader_set_digest_cadence', { cadence: sel.value }, 'nonce').then(function (res) {
      showMsg(root, res && res.success ? 'Digest preference saved (' + sel.value + ').' : 'Could not update digest cadence.');
    });
  });

  // 4. Author Announcement Composer
  document.addEventListener('submit', function (e) {
    var form = e.target.closest('[data-hw-clm-announce-form]');
    if (!form) return;
    e.preventDefault();
    var btn = form.querySelector('button[type="submit"]');
    if (btn) btn.disabled = true;
    post('hw_author_send_announcement', {
      story_id: form.story_id ? form.story_id.value : 0,
      subject: form.subject ? form.subject.value : '',
      body: form.body ? form.body.value : ''
    }, 'nonce').then(function (res) {
      if (btn) btn.disabled = false;
      showMsg(form, (res && res.data && res.data.message) || (res && res.success ? 'Announcement queued.' : 'Could not send announcement.'));
    }).catch(function () {
      if (btn) btn.disabled = false;
      showMsg(form, 'Network error sending announcement.');
    });
  });

  // 5. KU Stub Volume Form (Studio -> Chapters)
  document.addEventListener('submit', function (e) {
    var form = e.target.closest('[data-hw-clm-stub-form]');
    if (!form) return;
    e.preventDefault();
    post('hw_story_set_volume_stub', {
      story_id: form.story_id ? form.story_id.value : 0,
      volume_id: form.volume_id ? form.volume_id.value : 1,
      stubbed: form.stubbed && form.stubbed.checked ? 1 : 0,
      retail_url: form.retail_url ? form.retail_url.value : ''
    }, 'nonce').then(function (res) {
      showMsg(form, res && res.success ? 'Saved.' : ((res && res.data && res.data.message) || 'Could not save.'));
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

// Keep the "Sold in stores only" switch in sync with the chosen volume.
(function () {
  var stubForm = document.querySelector('[data-hw-clm-stub-form]');
  if (!stubForm || !stubForm.volume_id || !stubForm.stubbed || stubForm.volume_id.tagName !== 'SELECT') return;
  var storeOnly = {};
  Array.prototype.forEach.call(stubForm.volume_id.options, function (o) {
    storeOnly[o.value] = /\u2014\s*In stores\s*$/.test(o.textContent || '');
  });
  stubForm.volume_id.addEventListener('change', function () {
    stubForm.stubbed.checked = !!storeOnly[stubForm.volume_id.value];
  });
  stubForm.addEventListener('submit', function () {
    window.setTimeout(function () {
      var opt = stubForm.volume_id.options[stubForm.volume_id.selectedIndex];
      if (!opt) return;
      var base = (opt.textContent || '').replace(/\s*\u2014\s*In stores\s*$/, '');
      opt.textContent = stubForm.stubbed.checked ? base + ' \u2014 In stores' : base;
      storeOnly[opt.value] = !!stubForm.stubbed.checked;
    }, 600);
  });
})();
