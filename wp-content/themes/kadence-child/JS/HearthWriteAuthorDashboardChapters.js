(function () {
  'use strict';
  var cfg = window.hwAdChapters || null;
  var root = document.querySelector('[data-hw-ad-chapters]');
  if (!cfg || !root) return;

  var storyId = parseInt(root.getAttribute('data-story-id') || '0', 10);
  var form = root.querySelector('[data-hw-ad-chapter-form]');
  var list = root.querySelector('[data-hw-ad-chapter-list]');
  var msg = root.querySelector('[data-hw-ad-chapter-msg]');
  var search = root.querySelector('[data-hw-ad-chapter-search]');
  var currentLabel = root.querySelector('[data-hw-ad-chapter-current]');
  var currentNum = root.querySelector('[data-hw-ad-chapter-current-num]');
  var wordsEl = root.querySelector('[data-hw-ad-chapter-words]');
  var schedulePanel = root.querySelector('[data-hw-ad-schedule-panel]');
  var dateInput = root.querySelector('[data-hw-ad-chapter-date]');
  var timeInput = root.querySelector('[data-hw-ad-chapter-time]');
  var importRoot = root.querySelector('[data-hw-ad-chapter-import]');
  var importToken = '';
  var chapters = [];
  var dragId = '';

  function statusLabel(st) {
    st = String(st || '');
    if (st === 'publish') return (cfg.i18n && cfg.i18n.live) || 'Live';
    if (st === 'future') return (cfg.i18n && cfg.i18n.scheduled) || 'Scheduled';
    return (cfg.i18n && cfg.i18n.draft) || 'Draft';
  }

  function post(action, data) {
    var body = new FormData();
    body.append('action', action);
    body.append('nonce', cfg.nonce);
    body.append('story_id', String(storyId));
    Object.keys(data || {}).forEach(function (k) {
      var v = data[k];
      if (v instanceof File) {
        body.append(k, v);
        return;
      }
      if (Array.isArray(v)) {
        v.forEach(function (item) {
          body.append(k + '[]', String(item));
        });
      } else {
        body.append(k, v == null ? '' : String(v));
      }
    });
    return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) {
      return r.json();
    });
  }

  function showMsg(el, text, ok) {
    if (!el) return;
    el.hidden = !text;
    el.textContent = text || '';
    el.classList.toggle('is-error', !ok);
  }

  function countWords(text) {
    var t = String(text || '').trim();
    if (!t) return 0;
    return t.split(/\s+/).filter(Boolean).length;
  }

  function updateWordCount() {
    if (!form || !wordsEl) return;
    var n = countWords(form.querySelector('[data-hw-ad-chapter-content]').value);
    wordsEl.textContent = String(n) + ' ' + ((cfg.i18n && cfg.i18n.words) || 'words');
  }

  function updatePulse(items) {
    var total = items.length;
    var live = 0;
    var scheduled = 0;
    var drafts = 0;
    items.forEach(function (ch) {
      if (ch.status === 'publish') live++;
      else if (ch.status === 'future') scheduled++;
      else drafts++;
    });
    var map = { total: total, live: live, scheduled: scheduled, drafts: drafts };
    Object.keys(map).forEach(function (k) {
      var el = root.querySelector('[data-hw-ad-pulse="' + k + '"]');
      if (el) el.textContent = String(map[k]);
    });
  }

  function nextChapterNumber() {
    var max = 0;
    chapters.forEach(function (ch) {
      var n = parseInt(ch.chapter_number, 10) || 0;
      if (n > max) max = n;
    });
    return max + 1 || chapters.length + 1;
  }

  function chapterPosition(id) {
    for (var i = 0; i < chapters.length; i++) {
      if (String(chapters[i].id) === String(id)) return i + 1;
    }
    return 0;
  }

  function setBadge(num) {
    if (!currentNum) return;
    if (!num) {
      currentNum.textContent = 'CH —';
      return;
    }
    currentNum.textContent = 'CH ' + String(num);
  }

  function setCurrent(ch) {
    if (currentLabel) {
      if (!ch) {
        currentLabel.textContent = (cfg.i18n && cfg.i18n.currentNew) || 'Current: New chapter';
      } else {
        currentLabel.textContent =
          ((cfg.i18n && cfg.i18n.currentPrefix) || 'Current:') +
          ' Chapter ' +
          String(ch.chapter_number || chapterPosition(ch.id) || '') +
          ' — ' +
          (ch.title || 'Untitled');
      }
    }
    var num = ch
      ? ch.chapter_number || chapterPosition(ch.id)
      : nextChapterNumber();
    setBadge(num);
    if (form) {
      form.querySelector('[data-hw-ad-chapter-number]').value = String(num || '');
    }
  }

  function syncScheduleHidden() {
    if (!form) return;
    var status = form.querySelector('[data-hw-ad-chapter-status]').value;
    var scheduleEl = form.querySelector('[data-hw-ad-chapter-schedule]');
    if (status !== 'future') {
      scheduleEl.value = '';
      return;
    }
    var d = dateInput && dateInput.value ? dateInput.value : '';
    var t = timeInput && timeInput.value ? timeInput.value : '09:00';
    scheduleEl.value = d ? d + 'T' + t : '';
  }

  function setStatus(status, scheduledIso) {
    if (!form) return;
    status = status === 'future' ? 'future' : status === 'publish' ? 'publish' : 'draft';
    form.querySelector('[data-hw-ad-chapter-status]').value = status;
    Array.prototype.forEach.call(root.querySelectorAll('[data-hw-ad-status-pill]'), function (btn) {
      btn.classList.toggle('is-active', btn.getAttribute('data-hw-ad-status-pill') === status);
    });
    if (schedulePanel) {
      schedulePanel.hidden = status !== 'future';
    }
    if (status === 'future' && scheduledIso && dateInput && timeInput) {
      // Accept ISO or datetime-local-ish strings.
      var m = String(scheduledIso).match(/^(\d{4}-\d{2}-\d{2})[T\s](\d{2}:\d{2})/);
      if (m) {
        dateInput.value = m[1];
        timeInput.value = m[2];
      }
    }
    if (status === 'future' && dateInput && !dateInput.value) {
      var now = new Date();
      now.setDate(now.getDate() + 1);
      dateInput.value = now.toISOString().slice(0, 10);
      if (timeInput && !timeInput.value) timeInput.value = '09:00';
    }
    syncScheduleHidden();
  }

  function renderList(items, activeId) {
    chapters = (items || []).map(function (ch, idx) {
      var copy = Object.assign({}, ch);
      // Prefer list order as the visible chapter number.
      copy.chapter_number = idx + 1;
      return copy;
    });
    updatePulse(chapters);
    if (!list) return;
    var q = search && search.value ? String(search.value).toLowerCase().trim() : '';
    list.innerHTML = '';
    var shown = 0;
    chapters.forEach(function (ch) {
      var title = ch.title || 'Untitled';
      if (q && title.toLowerCase().indexOf(q) === -1 && String(ch.chapter_number || '').indexOf(q) === -1) {
        return;
      }
      shown++;
      var li = document.createElement('li');
      li.className = 'hw-ad-chapters__item';
      li.setAttribute('data-id', String(ch.id));
      li.setAttribute('draggable', 'true');
      if (activeId && String(ch.id) === String(activeId)) li.classList.add('is-active');
      var created = ch.created
        ? '<span class="hw-ad-chapters__pick-date">' +
          String((cfg.i18n && cfg.i18n.created) || 'Created %s').replace('%s', ch.created) +
          '</span>'
        : '';
      li.innerHTML =
        '<span class="hw-ad-chapters__drag" aria-hidden="true">⋮⋮</span>' +
        '<span class="hw-ad-chapters__num">CH ' +
        String(ch.chapter_number || '') +
        '</span>' +
        '<button type="button" class="hw-ad-chapters__pick" data-hw-ad-chapter-pick="' +
        String(ch.id) +
        '">' +
        '<span class="hw-ad-chapters__pick-title"></span>' +
        '<span class="hw-ad-chapters__pick-meta">' +
        '<em class="hw-ad-chapters__pick-status hw-ad-chapters__pick-status--' +
        String(ch.status || 'draft') +
        '"></em>' +
        created +
        '</span></button>';
      li.querySelector('.hw-ad-chapters__pick-title').textContent = title;
      li.querySelector('.hw-ad-chapters__pick-status').textContent = statusLabel(ch.status);
      list.appendChild(li);
    });
    if (!shown) {
      var empty = document.createElement('li');
      empty.className = 'hw-ad-chapters__list-empty';
      empty.textContent = q ? 'No chapters match your search.' : 'No chapters yet — create or import your first.';
      list.appendChild(empty);
    }

    // Keep badge in sync with active chapter after renumber.
    if (form) {
      var active = form.querySelector('[data-hw-ad-chapter-id]').value;
      if (active && active !== '0') {
        var found = chapters.find(function (c) {
          return String(c.id) === String(active);
        });
        if (found) {
          setBadge(found.chapter_number);
          form.querySelector('[data-hw-ad-chapter-number]').value = String(found.chapter_number);
        }
      } else if (!active || active === '0') {
        setBadge(nextChapterNumber());
        form.querySelector('[data-hw-ad-chapter-number]').value = String(nextChapterNumber());
      }
    }
  }

  function fillForm(ch) {
    if (!form) return;
    form.querySelector('[data-hw-ad-chapter-id]').value = ch ? String(ch.id) : '0';
    form.querySelector('[data-hw-ad-chapter-title]').value = ch ? ch.title || '' : '';
    form.querySelector('[data-hw-ad-chapter-content]').value = ch && ch.content != null ? ch.content : '';
    var st = ch ? (ch.status === 'future' ? 'future' : ch.status === 'publish' ? 'publish' : 'draft') : 'draft';
    setStatus(st, ch && ch.scheduled ? ch.scheduled : '');
    setCurrent(ch || null);
    updateWordCount();
    if (list) {
      Array.prototype.forEach.call(list.querySelectorAll('.hw-ad-chapters__item'), function (li) {
        li.classList.toggle('is-active', !!(ch && String(li.getAttribute('data-id')) === String(ch.id)));
      });
    }
  }

  function loadFull(id) {
    var ch = chapters.find(function (c) {
      return String(c.id) === String(id);
    });
    fillForm(ch || { id: id });
    post(cfg.actions.get, { chapter_id: id }).then(function (res) {
      if (res && res.success && res.data && form) {
        var data = res.data;
        // Preserve list-order number over stored meta if present.
        var pos = chapterPosition(data.id);
        if (pos) data.chapter_number = pos;
        fillForm(data);
        renderList(chapters, data.id);
      }
    });
  }

  function saveChapter(forceStatus) {
    if (!form || !storyId) return;
    if (forceStatus) setStatus(forceStatus);
    syncScheduleHidden();
    var id = form.querySelector('[data-hw-ad-chapter-id]').value;
    var num = id && id !== '0' ? chapterPosition(id) || nextChapterNumber() : nextChapterNumber();
    form.querySelector('[data-hw-ad-chapter-number]').value = String(num);
    post(cfg.actions.save, {
      chapter_id: id,
      title: form.querySelector('[data-hw-ad-chapter-title]').value,
      content: form.querySelector('[data-hw-ad-chapter-content]').value,
      status: form.querySelector('[data-hw-ad-chapter-status]').value,
      schedule: form.querySelector('[data-hw-ad-chapter-schedule]').value,
      chapter_number: String(num),
    }).then(function (res) {
      if (!res || !res.success) {
        showMsg(msg, (res && res.data && res.data.message) || cfg.i18n.error, false);
        return;
      }
      showMsg(msg, cfg.i18n.saved, true);
      renderList(res.data.chapters || [], res.data.chapter_id);
      form.querySelector('[data-hw-ad-chapter-id]').value = String(res.data.chapter_id || 0);
      var active = (res.data.chapters || []).find(function (c) {
        return String(c.id) === String(res.data.chapter_id);
      });
      if (active) {
        active.chapter_number = chapterPosition(active.id) || active.chapter_number;
        setCurrent(active);
      }
    });
  }

  function persistOrder() {
    if (!list || !storyId) return;
    var order = Array.prototype.map.call(list.querySelectorAll('li[data-id]'), function (li) {
      return li.getAttribute('data-id');
    });
    post(cfg.actions.reorder, { order: order }).then(function (res) {
      if (res && res.success) {
        renderList(res.data.chapters || [], form && form.querySelector('[data-hw-ad-chapter-id]').value);
        showMsg(msg, 'Order saved.', true);
      }
    });
  }

  Array.prototype.forEach.call(root.querySelectorAll('[data-hw-ad-status-pill]'), function (btn) {
    btn.addEventListener('click', function () {
      setStatus(btn.getAttribute('data-hw-ad-status-pill'));
    });
  });
  if (dateInput) dateInput.addEventListener('change', syncScheduleHidden);
  if (timeInput) timeInput.addEventListener('change', syncScheduleHidden);

  if (list) {
    list.addEventListener('click', function (e) {
      var t = e.target.closest('[data-hw-ad-chapter-pick]');
      if (!t) return;
      loadFull(t.getAttribute('data-hw-ad-chapter-pick'));
    });

    list.addEventListener('dragstart', function (e) {
      var li = e.target.closest('li[data-id]');
      if (!li) return;
      dragId = li.getAttribute('data-id');
      li.classList.add('is-dragging');
      e.dataTransfer.effectAllowed = 'move';
    });
    list.addEventListener('dragend', function (e) {
      var li = e.target.closest('li[data-id]');
      if (li) li.classList.remove('is-dragging');
      dragId = '';
    });
    list.addEventListener('dragover', function (e) {
      e.preventDefault();
      var over = e.target.closest('li[data-id]');
      if (!over || !dragId || over.getAttribute('data-id') === dragId) return;
      var dragging = list.querySelector('li[data-id="' + dragId + '"]');
      if (!dragging) return;
      var rect = over.getBoundingClientRect();
      var before = e.clientY < rect.top + rect.height / 2;
      list.insertBefore(dragging, before ? over : over.nextSibling);
    });
    list.addEventListener('drop', function (e) {
      e.preventDefault();
      persistOrder();
    });
  }

  if (search) {
    search.addEventListener('input', function () {
      var active = form ? form.querySelector('[data-hw-ad-chapter-id]').value : '';
      renderList(chapters, active);
    });
  }

  if (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      saveChapter();
    });
    var content = form.querySelector('[data-hw-ad-chapter-content]');
    if (content) content.addEventListener('input', updateWordCount);
  }

  Array.prototype.forEach.call(root.querySelectorAll('[data-hw-ad-chapter-new]'), function (btn) {
    btn.addEventListener('click', function () {
      fillForm(null);
      if (form) form.querySelector('[data-hw-ad-chapter-content]').value = '';
      setStatus('draft');
      setCurrent(null);
      updateWordCount();
    });
  });

  var draftBtn = root.querySelector('[data-hw-ad-chapter-draft]');
  if (draftBtn) {
    draftBtn.addEventListener('click', function () {
      saveChapter('draft');
    });
  }

  Array.prototype.forEach.call(root.querySelectorAll('[data-hw-ad-chapter-delete]'), function (btnDel) {
    btnDel.addEventListener('click', function () {
      var id = form.querySelector('[data-hw-ad-chapter-id]').value;
      if (!id || id === '0') return;
      if (!window.confirm('Trash this chapter?')) return;
      post(cfg.actions.delete, { chapter_id: id }).then(function (res) {
        if (res && res.success) {
          renderList(res.data.chapters || []);
          fillForm(null);
          showMsg(msg, 'Trashed.', true);
        }
      });
    });
  });

  var btnOrder = root.querySelector('[data-hw-ad-chapter-reorder]');
  if (btnOrder) btnOrder.addEventListener('click', persistOrder);

  function openImport(open) {
    if (!importRoot) return;
    importRoot.hidden = !open;
    if (open) {
      importToken = '';
      var commit = importRoot.querySelector('[data-hw-ad-chapter-import-commit]');
      if (commit) commit.disabled = true;
      var preview = importRoot.querySelector('[data-hw-ad-chapter-import-preview]');
      if (preview) preview.hidden = true;
    }
  }

  var openBtn = root.querySelector('[data-hw-ad-chapter-import-open]');
  if (openBtn) openBtn.addEventListener('click', function () { openImport(true); });
  var closeBtn = root.querySelector('[data-hw-ad-chapter-import-close]');
  if (closeBtn) closeBtn.addEventListener('click', function () { openImport(false); });
  if (importRoot) {
    importRoot.addEventListener('click', function (e) {
      if (e.target === importRoot) openImport(false);
    });
  }

  var parseBtn = root.querySelector('[data-hw-ad-chapter-import-parse]');
  if (parseBtn && importRoot) {
    function renderImportPreview(data) {
      var preview = importRoot.querySelector('[data-hw-ad-chapter-import-preview]');
      var summary = importRoot.querySelector('[data-hw-ad-chapter-import-summary]');
      var ul = importRoot.querySelector('[data-hw-ad-chapter-import-list]');
      if (preview) preview.hidden = false;
      var count = data.count != null ? data.count : (data.chapters || []).length;
      var plat = data.platform ? (' · ' + String(data.platform)) : '';
      if (summary) summary.textContent = String(count || 0) + ' chapters detected' + plat + '.';
      if (ul) {
        ul.innerHTML = '';
        (data.chapters || []).forEach(function (ch) {
          var li = document.createElement('li');
          var flag = ch.needs_review ? ' ⚠' : '';
          li.textContent = (ch.title || 'Untitled') + ' · ' + String(ch.word_count || 0) + ' words' + flag;
          ul.appendChild(li);
        });
      }
      var commit = importRoot.querySelector('[data-hw-ad-chapter-import-commit]');
      if (commit) commit.disabled = !importToken;
    }

    function fetchImportChunks(token) {
      var progress = importRoot.querySelector('[data-hw-ad-chapter-import-progress]');
      var action = cfg.actions.importFetchChunk;
      if (!action) return Promise.resolve({ complete: true });
      var lastDone = -1;
      function step(tokenInner) {
        return post(action, { token: tokenInner }).then(function (res) {
          if (!res || !res.success) {
            // Soft-fail: allow commit with titles / partial bodies.
            if (progress) {
              progress.hidden = false;
              progress.textContent = (res && res.data && res.data.message) || 'Stopped downloading bodies — you can still add detected chapters.';
            }
            return { complete: true, soft_error: true };
          }
          var data = res.data || {};
          var pending = Number(data.bodies_pending || 0);
          var total = Number(data.bodies_total || 0);
          var done = Number(data.bodies_done != null ? data.bodies_done : (total - pending));
          if (progress) {
            progress.hidden = false;
            progress.textContent = 'Fetching chapter bodies… ' + done + ' / ' + total;
          }
          renderImportPreview(data);
          if (data.complete || pending <= 0) {
            if (progress) progress.hidden = true;
            return data;
          }
          if (done <= lastDone) {
            if (progress) {
              progress.hidden = false;
              progress.textContent = 'Download stalled — continuing with titles for remaining chapters.';
            }
            return Object.assign({}, data, { complete: true });
          }
          lastDone = done;
          return step(tokenInner);
        }).catch(function () {
          if (progress) {
            progress.hidden = false;
            progress.textContent = 'Network error downloading bodies — you can still add detected chapters.';
          }
          return { complete: true, soft_error: true };
        });
      }
      return step(token);
    }

    parseBtn.addEventListener('click', function () {
      var paste = importRoot.querySelector('[data-hw-ad-chapter-import-paste]');
      var fileInput = importRoot.querySelector('[data-hw-ad-chapter-import-file]');
      var urlInput = importRoot.querySelector('[data-hw-ad-chapter-import-url]');
      var importMsg = importRoot.querySelector('[data-hw-ad-chapter-import-msg]');
      var progress = importRoot.querySelector('[data-hw-ad-chapter-import-progress]');
      if (progress) progress.hidden = true;
      var data = {};
      var url = urlInput ? String(urlInput.value || '').trim() : '';
      if (url && /^https?:\/\//i.test(url)) {
        data.url = url;
      } else if (fileInput && fileInput.files && fileInput.files[0]) {
        data.file = fileInput.files[0];
      } else {
        data.text = paste ? paste.value : '';
      }
      parseBtn.disabled = true;
      post(cfg.actions.importParse, data).then(function (res) {
        if (!res || !res.success) {
          parseBtn.disabled = false;
          showMsg(importMsg, (res && res.data && res.data.message) || cfg.i18n.importNone || 'No chapters detected.', false);
          return null;
        }
        importToken = res.data.token || '';
        renderImportPreview(res.data);
        var pending = Number(res.data.bodies_pending || 0);
        if (pending > 0 && cfg.actions.importFetchChunk) {
          if (progress) {
            progress.hidden = false;
            progress.textContent = 'Fetching chapter bodies…';
          }
          return fetchImportChunks(importToken).then(function () {
            return res.data;
          });
        }
        return res.data;
      }).then(function (data) {
        parseBtn.disabled = false;
        if (!data) return;
        showMsg(importMsg, '', true);
      }).catch(function (err) {
        parseBtn.disabled = false;
        showMsg(importMsg, typeof err === 'string' ? err : (cfg.i18n.error || 'Error'), false);
        if (progress) progress.hidden = true;
      });
    });
  }

  var commitBtn = root.querySelector('[data-hw-ad-chapter-import-commit]');
  if (commitBtn && importRoot) {
    commitBtn.addEventListener('click', function () {
      if (!importToken) return;
      commitBtn.disabled = true;
      var importMsg = importRoot.querySelector('[data-hw-ad-chapter-import-msg]');
      post(cfg.actions.importCommit, { token: importToken }).then(function (res) {
        commitBtn.disabled = false;
        if (!res || !res.success) {
          showMsg(importMsg, (res && res.data && res.data.message) || cfg.i18n.error, false);
          return;
        }
        renderList(res.data.chapters || []);
        showMsg(msg, res.data.message || cfg.i18n.importOk, true);
        openImport(false);
      });
    });
  }

  var seeded = Array.prototype.map.call(list ? list.querySelectorAll('li[data-id]') : [], function (li) {
    var stEl = li.querySelector('.hw-ad-chapters__pick-status');
    var stClass = stEl ? String(stEl.className) : '';
    var status = 'draft';
    if (stClass.indexOf('--publish') !== -1) status = 'publish';
    else if (stClass.indexOf('--future') !== -1) status = 'future';
    var numText = (li.querySelector('.hw-ad-chapters__num') || {}).textContent || '';
    var num = parseInt(String(numText).replace(/\D+/g, ''), 10) || 0;
    var dateEl = li.querySelector('.hw-ad-chapters__pick-date');
    var created = '';
    if (dateEl) {
      created = String(dateEl.textContent || '').replace(/^Created\s+/i, '').trim();
    }
    return {
      id: li.getAttribute('data-id'),
      title: ((li.querySelector('.hw-ad-chapters__pick-title') || {}).textContent || '').trim(),
      status: status,
      chapter_number: num,
      created: created,
    };
  });
  renderList(seeded);
  setStatus('draft');
  setCurrent(null);
  updateWordCount();
})();
