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
  var structureRail = root.querySelector('[data-hw-ad-structure-rail]');
  var structureModal = root.querySelector('[data-hw-ad-structure-modal]');
  var volumeSelect = form ? form.querySelector('[data-hw-ad-chapter-volume]') : null;
  var arcSelect = form ? form.querySelector('[data-hw-ad-chapter-arc]') : null;
  var structure = { volumes: [], ungrouped: [], has_volumes: false, has_arcs: false };
  var dropTargetArcId = 0;
  var dropTargetVolumeId = 0;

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

  function chapterRowHtml(ch, activeId) {
    var title = ch.title || 'Untitled';
    var created = ch.created
      ? '<span class="hw-ad-chapters__pick-date">' +
        String((cfg.i18n && cfg.i18n.created) || 'Created %s').replace('%s', ch.created) +
        '</span>'
      : '';
    var li = document.createElement('li');
    li.className = 'hw-ad-chapters__item';
    li.setAttribute('data-id', String(ch.id));
    li.setAttribute('data-volume-id', String(ch.volume_id || 0));
    li.setAttribute('data-arc-id', String(ch.arc_id || 0));
    li.setAttribute('draggable', 'true');
    if (activeId && String(ch.id) === String(activeId)) li.classList.add('is-active');
    li.innerHTML =
      '<span class="hw-ad-chapters__drag" aria-hidden="true">⋮⋮</span>' +
      '<span class="hw-ad-chapters__num">CH ' + String(ch.chapter_number || '') + '</span>' +
      '<button type="button" class="hw-ad-chapters__pick" data-hw-ad-chapter-pick="' + String(ch.id) + '">' +
      '<span class="hw-ad-chapters__pick-title"></span>' +
      '<span class="hw-ad-chapters__pick-meta">' +
      '<em class="hw-ad-chapters__pick-status hw-ad-chapters__pick-status--' + String(ch.status || 'draft') + '"></em>' +
      created +
      '</span></button>';
    li.querySelector('.hw-ad-chapters__pick-title').textContent = title;
    li.querySelector('.hw-ad-chapters__pick-status').textContent = statusLabel(ch.status);
    return li;
  }

  function syncStructureSelects() {
    if (!volumeSelect || !arcSelect) return;
    var currentVol = volumeSelect.value || '0';
    var currentArc = arcSelect.value || '0';
    volumeSelect.innerHTML = '<option value="0">' + ((cfg.i18n && cfg.i18n.uncollected) || 'Uncollected') + '</option>';
    (structure.volumes || []).forEach(function (vol) {
      var opt = document.createElement('option');
      opt.value = String(vol.id);
      opt.textContent = 'Vol ' + String(vol.number || 1) + ' — ' + (vol.title || 'Untitled');
      volumeSelect.appendChild(opt);
    });
    volumeSelect.value = currentVol;
    refreshArcSelect(parseInt(currentVol, 10) || 0, currentArc);
  }

  function refreshArcSelect(volumeId, selectedArcId) {
    if (!arcSelect) return;
    arcSelect.innerHTML = '<option value="0">' + ((cfg.i18n && cfg.i18n.noArc) || 'No arc') + '</option>';
    if (!volumeId) {
      arcSelect.disabled = true;
      arcSelect.value = '0';
      return;
    }
    arcSelect.disabled = false;
    var vol = (structure.volumes || []).find(function (v) {
      return String(v.id) === String(volumeId);
    });
    (vol && vol.arcs ? vol.arcs : []).forEach(function (arc) {
      var opt = document.createElement('option');
      opt.value = String(arc.id);
      opt.textContent = (arc.title || 'Arc') + ' (Arc ' + String(arc.number || 1) + ')';
      arcSelect.appendChild(opt);
    });
    arcSelect.value = selectedArcId ? String(selectedArcId) : '0';
  }

  function renderStructureRail(activeId) {
    if (!structureRail) return;
    structureRail.innerHTML = '';
    if (!structure.volumes || !structure.volumes.length) {
      var flat = document.createElement('ol');
      flat.className = 'hw-ad-chapters__list hw-ad-chapters__list--flat';
      flat.setAttribute('data-hw-ad-chapter-list', '');
      var shown = 0;
      var q = search && search.value ? String(search.value).toLowerCase().trim() : '';
      chapters.forEach(function (ch) {
        var title = ch.title || 'Untitled';
        if (q && title.toLowerCase().indexOf(q) === -1 && String(ch.chapter_number || '').indexOf(q) === -1) return;
        shown++;
        flat.appendChild(chapterRowHtml(ch, activeId));
      });
      if (!shown) {
        var empty = document.createElement('li');
        empty.className = 'hw-ad-chapters__list-empty';
        empty.textContent = q ? 'No chapters match your search.' : 'No chapters yet — create or import your first.';
        flat.appendChild(empty);
      }
      structureRail.appendChild(flat);
      list = flat;
      bindChapterList(flat);
      return;
    }

    var tree = document.createElement('ol');
    tree.className = 'hw-ad-chapters__structure-tree';
    tree.setAttribute('data-hw-ad-chapter-list', '');

    (structure.volumes || []).forEach(function (vol) {
      var vli = document.createElement('li');
      vli.className = 'hw-ad-structure-volume';
      vli.setAttribute('data-volume-id', String(vol.id));
      var vn = vol.number || 1;
      vli.innerHTML =
        '<div class="hw-ad-structure-head">' +
        '<strong>Volume ' + String(vn) + ' — <span class="hw-ad-structure-title"></span></strong>' +
        '<span class="hw-ad-structure-actions">' +
        '<button type="button" class="hw-ad-chapters__btn hw-ad-chapters__btn--text" data-hw-ad-arc-new data-volume-id="' + String(vol.id) + '">+ Arc</button>' +
        '<button type="button" class="hw-ad-chapters__btn hw-ad-chapters__btn--text" data-hw-ad-volume-edit data-volume-id="' + String(vol.id) + '">Edit</button>' +
        '</span></div>';
      vli.querySelector('.hw-ad-structure-title').textContent = vol.title || 'Untitled';

      var inner = document.createElement('ol');
      inner.className = 'hw-ad-structure-arc-list';

      (vol.arcs || []).forEach(function (arc) {
        var ali = document.createElement('li');
        ali.className = 'hw-ad-structure-arc';
        ali.setAttribute('data-arc-id', String(arc.id));
        ali.setAttribute('data-volume-id', String(vol.id));
        ali.innerHTML =
          '<div class="hw-ad-structure-head hw-ad-structure-head--arc">' +
          '<span>Arc ' + String(arc.number || 1) + ' — <span class="hw-ad-structure-title"></span></span>' +
          '<button type="button" class="hw-ad-chapters__btn hw-ad-chapters__btn--text" data-hw-ad-arc-edit data-arc-id="' + String(arc.id) + '">Edit</button>' +
          '</div>';
        ali.querySelector('.hw-ad-structure-title').textContent = arc.title || 'Untitled';
        var chol = document.createElement('ol');
        chol.className = 'hw-ad-chapters__list hw-ad-chapters__list--nested';
        (arc.chapters || []).forEach(function (ch) {
          chol.appendChild(chapterRowHtml(ch, activeId));
        });
        ali.appendChild(chol);
        inner.appendChild(ali);
      });

      if (vol.volume_only && vol.volume_only.length) {
        var oli = document.createElement('li');
        oli.className = 'hw-ad-structure-arc hw-ad-structure-arc--loose';
        oli.setAttribute('data-volume-id', String(vol.id));
        oli.innerHTML = '<div class="hw-ad-structure-head hw-ad-structure-head--arc"><span>No arc</span></div>';
        var chol2 = document.createElement('ol');
        chol2.className = 'hw-ad-chapters__list hw-ad-chapters__list--nested';
        vol.volume_only.forEach(function (ch) {
          chol2.appendChild(chapterRowHtml(ch, activeId));
        });
        oli.appendChild(chol2);
        inner.appendChild(oli);
      }

      vli.appendChild(inner);
      tree.appendChild(vli);
    });

    if (structure.ungrouped && structure.ungrouped.length) {
      var uli = document.createElement('li');
      uli.className = 'hw-ad-structure-ungrouped';
      uli.innerHTML = '<div class="hw-ad-structure-head"><strong>Uncollected</strong></div>';
      var uol = document.createElement('ol');
      uol.className = 'hw-ad-chapters__list hw-ad-chapters__list--nested';
      structure.ungrouped.forEach(function (ch) {
        uol.appendChild(chapterRowHtml(ch, activeId));
      });
      uli.appendChild(uol);
      tree.appendChild(uli);
    }

    structureRail.appendChild(tree);
    list = tree;
    bindChapterList(tree);
  }

  function bindChapterList(listEl) {
    if (!listEl || listEl.dataset.hwAdListBound === '1') return;
    listEl.dataset.hwAdListBound = '1';
  }

  function openStructureModal(kind, data) {
    if (!structureModal) return;
    data = data || {};
    structureModal.hidden = false;
    var titleEl = structureModal.querySelector('[data-hw-ad-structure-modal-title]');
    var kindEl = structureModal.querySelector('[data-hw-ad-structure-kind]');
    var idEl = structureModal.querySelector('[data-hw-ad-structure-id]');
    var volEl = structureModal.querySelector('[data-hw-ad-structure-volume-id]');
    var nameEl = structureModal.querySelector('[data-hw-ad-structure-title]');
    var numEl = structureModal.querySelector('[data-hw-ad-structure-number]');
    var descEl = structureModal.querySelector('[data-hw-ad-structure-description]');
    var delBtn = structureModal.querySelector('[data-hw-ad-structure-delete]');
    if (kindEl) kindEl.value = kind;
    if (idEl) idEl.value = String(data.id || 0);
    if (volEl) volEl.value = String(data.volume_id || 0);
    if (nameEl) nameEl.value = data.title || '';
    if (numEl) numEl.value = String(data.number || 1);
    if (descEl) descEl.value = data.description || '';
    if (titleEl) {
      titleEl.textContent =
        kind === 'volume'
          ? (data.id ? 'Edit volume' : 'New volume')
          : (data.id ? 'Edit arc' : 'New arc');
    }
    if (delBtn) delBtn.hidden = !(data.id > 0);
  }

  function closeStructureModal() {
    if (structureModal) structureModal.hidden = true;
  }

  function loadStructure(activeId) {
    if (!cfg.actions.structureList) {
      renderStructureRail(activeId);
      syncStructureSelects();
      return Promise.resolve();
    }
    return post(cfg.actions.structureList, {}).then(function (res) {
      if (res && res.success && res.data) {
        if (res.data.structure) structure = res.data.structure;
        if (res.data.chapters) {
          chapters = (res.data.chapters || []).map(function (ch, idx) {
            var copy = Object.assign({}, ch);
            copy.chapter_number = idx + 1;
            return copy;
          });
          updatePulse(chapters);
        }
      }
      renderStructureRail(activeId);
      syncStructureSelects();
    });
  }

  function renderList(items, activeId) {
    chapters = (items || []).map(function (ch, idx) {
      var copy = Object.assign({}, ch);
      // Prefer list order as the visible chapter number.
      copy.chapter_number = idx + 1;
      return copy;
    });
    updatePulse(chapters);
    renderStructureRail(activeId);
    syncStructureSelects();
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
    if (volumeSelect) {
      volumeSelect.value = ch && ch.volume_id ? String(ch.volume_id) : '0';
      refreshArcSelect(ch ? parseInt(ch.volume_id, 10) || 0 : 0, ch ? ch.arc_id || 0 : 0);
    }
    setCurrent(ch || null);
    updateWordCount();
    if (structureRail) {
      structureRail.querySelectorAll('.hw-ad-chapters__item').forEach(function (li) {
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
        renderStructureRail(data.id);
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
      volume_id: volumeSelect ? volumeSelect.value : '0',
      arc_id: arcSelect ? arcSelect.value : '0',
    }).then(function (res) {
      if (!res || !res.success) {
        showMsg(msg, (res && res.data && res.data.message) || cfg.i18n.error, false);
        return;
      }
      showMsg(msg, cfg.i18n.saved, true);
      if (res.data.chapters) renderList(res.data.chapters || [], res.data.chapter_id);
      else loadStructure(res.data.chapter_id);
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
    var order = Array.prototype.map.call(list.querySelectorAll('li.hw-ad-chapters__item[data-id]'), function (li) {
      return li.getAttribute('data-id');
    });
    post(cfg.actions.reorder, { order: order }).then(function (res) {
      if (res && res.success) {
        loadStructure(form && form.querySelector('[data-hw-ad-chapter-id]').value);
        showMsg(msg, 'Order saved.', true);
      }
    });
  }

  function assignChapterToTarget(chapterId, volumeId, arcId) {
    if (!cfg.actions.assignStructure) return;
    post(cfg.actions.assignStructure, {
      chapter_id: chapterId,
      volume_id: String(volumeId || 0),
      arc_id: String(arcId || 0),
    }).then(function (res) {
      if (res && res.success) {
        loadStructure(chapterId);
        showMsg(msg, 'Structure updated.', true);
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

  if (structureRail) {
    structureRail.addEventListener('click', function (e) {
      var pick = e.target.closest('[data-hw-ad-chapter-pick]');
      if (pick) {
        loadFull(pick.getAttribute('data-hw-ad-chapter-pick'));
        return;
      }
      var volEdit = e.target.closest('[data-hw-ad-volume-edit]');
      if (volEdit) {
        var vid = parseInt(volEdit.getAttribute('data-volume-id'), 10);
        var vol = (structure.volumes || []).find(function (v) { return String(v.id) === String(vid); });
        openStructureModal('volume', vol || { id: vid });
        return;
      }
      var arcEdit = e.target.closest('[data-hw-ad-arc-edit]');
      if (arcEdit) {
        var aid = parseInt(arcEdit.getAttribute('data-arc-id'), 10);
        var foundArc = null;
        (structure.volumes || []).forEach(function (v) {
          (v.arcs || []).forEach(function (a) {
            if (String(a.id) === String(aid)) foundArc = a;
          });
        });
        openStructureModal('arc', foundArc || { id: aid });
        return;
      }
      var arcNew = e.target.closest('[data-hw-ad-arc-new]');
      if (arcNew) {
        openStructureModal('arc', {
          volume_id: parseInt(arcNew.getAttribute('data-volume-id'), 10) || 0,
          number: 1,
        });
      }
    });

    structureRail.addEventListener('dragstart', function (e) {
      var li = e.target.closest('li.hw-ad-chapters__item[data-id]');
      if (!li) return;
      dragId = li.getAttribute('data-id');
      li.classList.add('is-dragging');
      e.dataTransfer.effectAllowed = 'move';
    });
    structureRail.addEventListener('dragend', function () {
      structureRail.querySelectorAll('.hw-ad-chapters__item.is-dragging').forEach(function (el) {
        el.classList.remove('is-dragging');
      });
      dropTargetArcId = 0;
      dropTargetVolumeId = 0;
      dragId = '';
      structureRail.querySelectorAll('.is-drop-target').forEach(function (el) {
        el.classList.remove('is-drop-target');
      });
    });
    structureRail.addEventListener('dragover', function (e) {
      var arcZone = e.target.closest('.hw-ad-structure-arc');
      if (arcZone && dragId) {
        e.preventDefault();
        dropTargetArcId = parseInt(arcZone.getAttribute('data-arc-id'), 10) || 0;
        dropTargetVolumeId = parseInt(arcZone.getAttribute('data-volume-id'), 10) || 0;
        structureRail.querySelectorAll('.is-drop-target').forEach(function (el) {
          el.classList.remove('is-drop-target');
        });
        arcZone.classList.add('is-drop-target');
        return;
      }
      e.preventDefault();
      var over = e.target.closest('li.hw-ad-chapters__item[data-id]');
      if (!over || !dragId || over.getAttribute('data-id') === dragId) return;
      var dragging = structureRail.querySelector('li.hw-ad-chapters__item[data-id="' + dragId + '"]');
      if (!dragging) return;
      var parentList = over.parentElement;
      if (parentList && dragging.parentElement === parentList) {
        var rect = over.getBoundingClientRect();
        var before = e.clientY < rect.top + rect.height / 2;
        parentList.insertBefore(dragging, before ? over : over.nextSibling);
      }
    });
    structureRail.addEventListener('drop', function (e) {
      e.preventDefault();
      if (!dragId) return;
      if (dropTargetVolumeId || dropTargetArcId) {
        assignChapterToTarget(dragId, dropTargetVolumeId, dropTargetArcId);
        return;
      }
      persistOrder();
    });
  }

  if (volumeSelect) {
    volumeSelect.addEventListener('change', function () {
      refreshArcSelect(parseInt(volumeSelect.value, 10) || 0, 0);
    });
  }

  var volNewBtn = root.querySelector('[data-hw-ad-volume-new]');
  if (volNewBtn) {
    volNewBtn.addEventListener('click', function () {
      openStructureModal('volume', { number: (structure.volumes || []).length + 1 });
    });
  }

  if (structureModal) {
    var closeModalBtn = structureModal.querySelector('[data-hw-ad-structure-modal-close]');
    if (closeModalBtn) closeModalBtn.addEventListener('click', closeStructureModal);
    structureModal.addEventListener('click', function (e) {
      if (e.target === structureModal) closeStructureModal();
    });
    var saveStructBtn = structureModal.querySelector('[data-hw-ad-structure-save]');
    if (saveStructBtn) {
      saveStructBtn.addEventListener('click', function () {
        var kind = structureModal.querySelector('[data-hw-ad-structure-kind]').value;
        var id = parseInt(structureModal.querySelector('[data-hw-ad-structure-id]').value, 10) || 0;
        var volumeId = parseInt(structureModal.querySelector('[data-hw-ad-structure-volume-id]').value, 10) || 0;
        var payload = {
          title: structureModal.querySelector('[data-hw-ad-structure-title]').value,
          number: structureModal.querySelector('[data-hw-ad-structure-number]').value,
          description: structureModal.querySelector('[data-hw-ad-structure-description]').value,
        };
        var action = kind === 'volume' ? cfg.actions.volumeSave : cfg.actions.arcSave;
        if (kind === 'volume') {
          payload.volume_id = id;
        } else {
          payload.arc_id = id;
          payload.volume_id = volumeId;
        }
        post(action, payload).then(function (res) {
          var structMsg = structureModal.querySelector('[data-hw-ad-structure-msg]');
          if (!res || !res.success) {
            showMsg(structMsg, (res && res.data && res.data.message) || cfg.i18n.error, false);
            return;
          }
          closeStructureModal();
          loadStructure(form && form.querySelector('[data-hw-ad-chapter-id]').value);
          showMsg(msg, 'Saved.', true);
        });
      });
    }
    var delStructBtn = structureModal.querySelector('[data-hw-ad-structure-delete]');
    if (delStructBtn) {
      delStructBtn.addEventListener('click', function () {
        var kind = structureModal.querySelector('[data-hw-ad-structure-kind]').value;
        var id = parseInt(structureModal.querySelector('[data-hw-ad-structure-id]').value, 10) || 0;
        if (!id || !window.confirm('Delete this ' + kind + '? Chapters will move to Uncollected.')) return;
        var action = kind === 'volume' ? cfg.actions.volumeDelete : cfg.actions.arcDelete;
        var payload = kind === 'volume' ? { volume_id: id } : { arc_id: id };
        post(action, payload).then(function (res) {
          if (res && res.success) {
            closeStructureModal();
            loadStructure();
            showMsg(msg, 'Deleted.', true);
          }
        });
      });
    }
  }

  if (search) {
    search.addEventListener('input', function () {
      var active = form ? form.querySelector('[data-hw-ad-chapter-id]').value : '';
      renderStructureRail(active);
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
          loadStructure();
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
        loadStructure();
        showMsg(msg, res.data.message || cfg.i18n.importOk, true);
        openImport(false);
      });
    });
  }

  loadStructure().then(function () {
    setStatus('draft');
    setCurrent(null);
    updateWordCount();
  });
})();
