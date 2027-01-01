/**
 * HearthWrite Suggestions Board — REST pagination/search/filter,
 * live duplicate suggestion lookup, mobile filter sheet, and staff controls.
 */
(function () {
  'use strict';
  var root = document.querySelector('[data-hw-suggestions]');
  if (!root) return;

  requestAnimationFrame(function () {
    root.classList.add('is-mounted');
  });

  var labels = window.HWSuggestionsLabels || { filters: 'Filters', done: 'Done' };
  var i18n = labels.i18n || {};
  var composer = root.querySelector('[data-hw-suggestions-composer]') || root.querySelector('[data-hw-community-topic]');
  var focusBtn = root.querySelector('[data-hw-suggestions-focus-composer]');
  var phone = window.matchMedia('(max-width: 767px), (max-height: 500px) and (max-width: 960px) and (hover: none)');
  var composerToggle;

  function setPressed(pill, pressed) {
    pill.classList.toggle('is-active', pressed);
    pill.setAttribute('aria-pressed', pressed ? 'true' : 'false');
  }

  function toggleComposer(open) {
    if (!composerToggle || !composer) return;
    composerToggle.setAttribute('aria-expanded', String(open));
    composer.classList.toggle('is-collapsed', !open);
  }

  if (composer && composer.querySelector('.hw-suggestions__composer-title')) {
    composer.id = 'hw-suggestions-form';
    composerToggle = document.createElement('button');
    composerToggle.type = 'button';
    composerToggle.className = 'hw-suggestions__mobile-action hw-btn hw-btn--primary';
    composerToggle.textContent = '+ ' + composer.querySelector('.hw-suggestions__composer-title').textContent.trim();
    composerToggle.setAttribute('aria-controls', composer.id);
    toggleComposer(false);
    composerToggle.addEventListener('click', function () {
      toggleComposer(composerToggle.getAttribute('aria-expanded') !== 'true');
    });
    var syncComposerToggle = function () {
      if (phone.matches) composer.before(composerToggle);
      else composerToggle.remove();
    };
    phone.addEventListener('change', syncComposerToggle);
    syncComposerToggle();
  }

  if (focusBtn && composer) {
    focusBtn.addEventListener('click', function () {
      if (phone.matches && composerToggle) toggleComposer(true);
      composer.scrollIntoView({ behavior: 'smooth', block: 'center' });
      window.setTimeout(function () {
        var titleOrBody = composer.querySelector('input[name="title"]') || composer.querySelector('textarea[name="body"]');
        if (titleOrBody) titleOrBody.focus();
      }, 320);
    });
  }

  if (composer) {
    composer.addEventListener('focusin', function () {
      composer.classList.add('is-focused');
    });
    composer.addEventListener('focusout', function () {
      composer.classList.remove('is-focused');
    });

    var tagInput = composer.querySelector('[data-hw-suggestions-tag]');
    var categoryPills = composer.querySelectorAll('[data-hw-suggestions-cat]');
    categoryPills.forEach(function (pill) {
      pill.addEventListener('click', function () {
        var slug = pill.getAttribute('data-hw-suggestions-cat') || '';
        if (!slug || !tagInput) return;
        tagInput.value = slug;
        categoryPills.forEach(function (p) {
          setPressed(p, p === pill);
        });
      });
    });

    // Live debounced "Similar existing suggestions" lookup inside composer title input.
    var titleInput = composer.querySelector('[data-hw-suggestions-title]') || composer.querySelector('input[name="title"]');
    var similarBox = composer.querySelector('[data-hw-suggestions-similar]');
    var boardForRest = root.querySelector('[data-hw-suggestions-board]');
    var restEndpoint = (boardForRest && boardForRest.getAttribute('data-hw-suggestions-rest')) || labels.restUrl || '';
    if (titleInput && similarBox && restEndpoint) {
      var similarTimer = null;
      var similarCtrl = null;
      var lastSimilarQuery = '';

      function renderSimilar(items) {
        similarBox.innerHTML = '';
        if (!items || !items.length) {
          similarBox.hidden = true;
          return;
        }
        var heading = document.createElement('p');
        heading.className = 'hw-suggestions__similar-title';
        heading.textContent = i18n.similarHeading || 'Similar existing suggestions — upvote instead of duplicating:';
        similarBox.appendChild(heading);

        var ul = document.createElement('ul');
        ul.className = 'hw-suggestions__similar-list';
        items.forEach(function (item) {
          var li = document.createElement('li');
          var a = document.createElement('a');
          a.className = 'hw-suggestions__similar-link';
          a.href = item.url || '#';
          var titleSpan = document.createElement('strong');
          titleSpan.textContent = item.title || '';
          var metaSpan = document.createElement('span');
          metaSpan.className = 'hw-suggestions__similar-meta';
          var scoreText = String(item.score || 0) + ' ' + (i18n.votes || 'votes');
          metaSpan.textContent = item.roadmap_label ? scoreText + ' · ' + item.roadmap_label : scoreText;
          a.appendChild(titleSpan);
          a.appendChild(metaSpan);
          li.appendChild(a);
          ul.appendChild(li);
        });
        similarBox.appendChild(ul);
        similarBox.hidden = false;
      }

      titleInput.addEventListener('input', function () {
        var q = String(titleInput.value || '').trim();
        window.clearTimeout(similarTimer);
        if (q.length < 3) {
          lastSimilarQuery = '';
          similarBox.hidden = true;
          similarBox.innerHTML = '';
          return;
        }
        similarTimer = window.setTimeout(function () {
          if (q === lastSimilarQuery) return;
          lastSimilarQuery = q;
          if (similarCtrl && typeof similarCtrl.abort === 'function') {
            similarCtrl.abort();
          }
          similarCtrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
          var url = new URL(restEndpoint, window.location.origin);
          url.searchParams.set('search', q);
          url.searchParams.set('per_page', '5');
          url.searchParams.set('exclude_merged', '1');
          var restNonce = labels.restNonce || '';
          fetch(url.toString(), {
            credentials: 'same-origin',
            headers: restNonce ? { 'X-WP-Nonce': restNonce } : undefined,
            signal: similarCtrl ? similarCtrl.signal : undefined,
          })
            .then(function (r) {
              return r.json();
            })
            .then(function (data) {
              if (String(titleInput.value || '').trim() !== q) return;
              renderSimilar(data && Array.isArray(data.items) ? data.items : []);
            })
            .catch(function () {
              /* ignore aborted/network errors */
            });
        }, 280);
      });
    }
  }

  var board = root.querySelector('[data-hw-suggestions-board]');
  if (!board) return;

  var restUrl = board.getAttribute('data-hw-suggestions-rest') || labels.restUrl || '';
  var list = board.querySelector('[data-hw-suggestions-list]');
  var filterEmpty = board.querySelector('[data-hw-suggestions-filter-empty]');
  var searchInput = board.querySelector('[data-hw-suggestions-search]');
  var sortBtns = board.querySelectorAll('[data-hw-suggestions-sort]');
  var filterBtns = board.querySelectorAll('[data-hw-suggestions-filter]');
  var tagBtns = board.querySelectorAll('[data-hw-suggestions-tag-filter]');
  var pager = board.querySelector('[data-hw-suggestions-pagination]');
  var prevBtn = board.querySelector('[data-hw-suggestions-prev]');
  var nextBtn = board.querySelector('[data-hw-suggestions-next]');
  var pagerMeta = board.querySelector('[data-hw-suggestions-pager-meta]');
  var toolbar = board.querySelector('.hw-suggestions__toolbar');
  var filterGroups = Array.from(
    toolbar.querySelectorAll('.hw-suggestions__status-tabs, .hw-suggestions__sort, .hw-suggestions__tag-filters')
  );

  var filterToggle = document.createElement('button');
  filterToggle.type = 'button';
  filterToggle.className = 'hw-suggestions__mobile-action hw-btn hw-btn--secondary';
  filterToggle.textContent = labels.filters || 'Filters';
  filterToggle.setAttribute('aria-haspopup', 'dialog');
  filterToggle.setAttribute('aria-controls', 'hw-suggestions-filters');

  var sheet = document.createElement('dialog');
  sheet.id = 'hw-suggestions-filters';
  sheet.className = 'hw-suggestions__sheet';
  sheet.setAttribute('aria-label', labels.filters || 'Filters');
  var done = document.createElement('button');
  done.type = 'button';
  done.className = 'hw-btn hw-btn--primary';
  done.textContent = labels.done || 'Done';
  sheet.append(done);

  var anchors = filterGroups.map(function (group) {
    var anchor = document.createComment('');
    group.before(anchor);
    return anchor;
  });

  function syncResponsiveFilters() {
    if (phone.matches) {
      toolbar.append(filterToggle);
      board.append(sheet);
      filterGroups.forEach(function (group) {
        sheet.insertBefore(group, done);
      });
    } else {
      if (sheet.open) sheet.close();
      filterGroups.forEach(function (group, i) {
        anchors[i].after(group);
      });
      filterToggle.remove();
      sheet.remove();
    }
  }
  filterToggle.addEventListener('click', function () {
    sheet.showModal();
  });
  done.addEventListener('click', function () {
    sheet.close();
  });
  phone.addEventListener('change', syncResponsiveFilters);
  syncResponsiveFilters();

  var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  var state = {
    roadmap: board.getAttribute('data-hw-suggestions-initial-roadmap') || '',
    tag: board.getAttribute('data-hw-suggestions-initial-tag') || '',
    query: board.getAttribute('data-hw-suggestions-initial-query') || '',
    sort: board.getAttribute('data-hw-suggestions-initial-sort') || 'top',
    page: Math.max(1, parseInt(board.getAttribute('data-hw-suggestions-page') || '1', 10) || 1),
    perPage: Math.max(1, parseInt(board.getAttribute('data-hw-suggestions-per-page') || '20', 10) || 20),
    total: Math.max(0, parseInt(board.getAttribute('data-hw-suggestions-total') || '0', 10) || 0),
    totalPages: Math.max(0, parseInt(board.getAttribute('data-hw-suggestions-total-pages') || '0', 10) || 0),
  };

  function readUrlState() {
    var params = new URLSearchParams(window.location.search);
    var roadmap = (params.get('hw_roadmap') || '').toLowerCase();
    if (roadmap === 'open') roadmap = 'under_review';
    if (
      roadmap === '' ||
      Array.from(filterBtns).some(function (btn) {
        return btn.getAttribute('data-hw-suggestions-filter') === roadmap;
      })
    ) {
      state.roadmap = roadmap;
    }
    var cat = (params.get('hw_cat') || params.get('hw_tag') || '').toLowerCase();
    if (cat) state.tag = cat;
    var sort = (params.get('hw_sort') || '').toLowerCase();
    if (sort === 'new' || sort === 'top' || sort === 'discussed') state.sort = sort;
    var q = (params.get('hw_q') || '').trim();
    if (q) state.query = q;
    var p = parseInt(params.get('hw_page') || '0', 10);
    if (p > 0) state.page = p;
  }

  function writeUrlState() {
    var url = new URL(window.location.href);
    if (state.roadmap) url.searchParams.set('hw_roadmap', state.roadmap);
    else url.searchParams.delete('hw_roadmap');
    if (state.tag) url.searchParams.set('hw_cat', state.tag);
    else url.searchParams.delete('hw_cat');
    url.searchParams.delete('hw_tag');
    if (state.sort && state.sort !== 'top') url.searchParams.set('hw_sort', state.sort);
    else url.searchParams.delete('hw_sort');
    if (state.query) url.searchParams.set('hw_q', state.query);
    else url.searchParams.delete('hw_q');
    if (state.page > 1) url.searchParams.set('hw_page', String(state.page));
    else url.searchParams.delete('hw_page');
    if (url.href !== window.location.href) {
      window.history.replaceState(window.history.state, '', url);
    }
  }

  function syncFilterUi() {
    filterBtns.forEach(function (btn) {
      setPressed(btn, btn.getAttribute('data-hw-suggestions-filter') === state.roadmap);
    });
    sortBtns.forEach(function (btn) {
      setPressed(btn, btn.getAttribute('data-hw-suggestions-sort') === state.sort);
    });
    tagBtns.forEach(function (btn) {
      setPressed(btn, btn.getAttribute('data-hw-suggestions-tag-filter') === state.tag);
    });
    board.querySelectorAll('[data-hw-suggestions-tag-badge]').forEach(function (badge) {
      setPressed(badge, badge.getAttribute('data-hw-suggestions-tag-badge') === state.tag);
    });
    if (searchInput && searchInput.value !== state.query) {
      searchInput.value = state.query;
    }
    var clearBtn = board.querySelector('[data-hw-suggestions-search-clear]');
    if (clearBtn && searchInput) {
      clearBtn.hidden = !(searchInput.value || '').trim();
    }
  }

  function syncPagerUi() {
    if (!pager) return;
    pager.hidden = state.totalPages <= 1;
    if (pagerMeta) {
      var pageLabel = (i18n.pageOf || 'Page %1$d of %2$d')
        .replace('%1$d', String(state.page))
        .replace('%2$d', String(Math.max(1, state.totalPages)));
      var totalLabel = (i18n.showingCount || '%d suggestions').replace('%d', String(state.total));
      pagerMeta.textContent = pageLabel + ' · ' + totalLabel;
    }
    if (prevBtn) {
      var canPrev = state.page > 1;
      prevBtn.setAttribute('aria-disabled', canPrev ? 'false' : 'true');
      prevBtn.tabIndex = canPrev ? 0 : -1;
    }
    if (nextBtn) {
      var canNext = state.page < state.totalPages;
      nextBtn.setAttribute('aria-disabled', canNext ? 'false' : 'true');
      nextBtn.tabIndex = canNext ? 0 : -1;
    }
  }

  function buildStaffDrawer(item) {
    if (!labels.canManage) return null;
    var statuses = labels.roadmapStatuses || {
      under_review: 'Under review',
      planned: 'Planned',
      in_progress: 'In progress',
      shipped: 'Shipped',
      declined: 'Declined',
      merged: 'Merged',
    };
    var details = document.createElement('details');
    details.className = 'hw-suggestions__staff-drawer';
    details.setAttribute('data-hw-sug-staff-box', '');
    details.setAttribute('data-topic-id', String(item.id));

    var summary = document.createElement('summary');
    summary.className = 'hw-suggestions__staff-trigger';
    summary.textContent = i18n.staffControls || 'Staff status';
    details.appendChild(summary);

    var body = document.createElement('div');
    body.className = 'hw-suggestions__staff-body';

    var form = document.createElement('form');
    form.className = 'hw-suggestions__staff-form';
    form.setAttribute('data-hw-sug-staff-form', '');
    form.setAttribute('data-topic-id', String(item.id));

    var statusLabel = document.createElement('label');
    statusLabel.className = 'hw-suggestions__staff-field';
    var statusSpan = document.createElement('span');
    statusSpan.textContent = i18n.staffControls || 'Roadmap status';
    var select = document.createElement('select');
    select.name = 'roadmap_status';
    Object.keys(statuses).forEach(function (slug) {
      var opt = document.createElement('option');
      opt.value = slug;
      opt.textContent = statuses[slug];
      if (slug === (item.roadmap_status || 'under_review')) opt.selected = true;
      select.appendChild(opt);
    });
    statusLabel.appendChild(statusSpan);
    statusLabel.appendChild(select);
    form.appendChild(statusLabel);

    var noteLabel = document.createElement('label');
    noteLabel.className = 'hw-suggestions__staff-field';
    var noteSpan = document.createElement('span');
    noteSpan.textContent = i18n.staffResponse || 'Official response';
    var ta = document.createElement('textarea');
    ta.name = 'staff_note';
    ta.rows = 2;
    ta.maxLength = 2000;
    ta.value = item.staff_note || '';
    noteLabel.appendChild(noteSpan);
    noteLabel.appendChild(ta);
    form.appendChild(noteLabel);

    var actions = document.createElement('div');
    actions.className = 'hw-suggestions__staff-actions';
    var saveBtn = document.createElement('button');
    saveBtn.type = 'submit';
    saveBtn.className = 'hw-btn hw-btn--primary hw-btn--small';
    saveBtn.textContent = i18n.saveStatus || 'Save status';
    var fb = document.createElement('span');
    fb.className = 'hw-suggestions__staff-feedback';
    fb.setAttribute('data-hw-sug-staff-feedback', '');
    fb.setAttribute('aria-live', 'polite');
    actions.appendChild(saveBtn);
    actions.appendChild(fb);
    form.appendChild(actions);
    body.appendChild(form);

    var mergeForm = document.createElement('form');
    mergeForm.className = 'hw-suggestions__merge-form';
    mergeForm.setAttribute('data-hw-sug-merge-form', '');
    mergeForm.setAttribute('data-source-id', String(item.id));
    var mergeLabel = document.createElement('label');
    mergeLabel.className = 'hw-suggestions__merge-field';
    var mergeSpan = document.createElement('span');
    mergeSpan.textContent = i18n.mergeLabel || 'Merge into #ID';
    var mergeInput = document.createElement('input');
    mergeInput.type = 'number';
    mergeInput.name = 'target_id';
    mergeInput.min = '1';
    mergeInput.step = '1';
    if (item.merged_into_id) mergeInput.value = String(item.merged_into_id);
    mergeLabel.appendChild(mergeSpan);
    mergeLabel.appendChild(mergeInput);
    var mergeBtn = document.createElement('button');
    mergeBtn.type = 'submit';
    mergeBtn.className = 'hw-btn hw-btn--quiet hw-btn--small';
    mergeBtn.textContent = i18n.mergeAction || 'Merge';
    mergeForm.appendChild(mergeLabel);
    mergeForm.appendChild(mergeBtn);
    body.appendChild(mergeForm);

    details.appendChild(body);
    return details;
  }

  function buildCard(item, index) {
    var li = document.createElement('li');
    li.className = 'hw-community__topic-row hw-suggestions__card' + ((item.score || 0) >= 5 ? ' is-rising' : '');
    li.style.setProperty('--hw-sug-i', String(index));
    li.setAttribute('data-topic-id', String(item.id));
    li.setAttribute('data-sug-cat', item.tag || '');
    li.setAttribute('data-roadmap', item.roadmap_status || 'under_review');
    li.setAttribute('data-score', String(item.score || 0));
    li.setAttribute('data-created', String(item.created_ts || 0));

    // Vote rail
    var votes = document.createElement('div');
    votes.className = 'hw-community-votes';
    votes.setAttribute('data-hw-community-votes', '');
    votes.setAttribute('data-target-type', 'topic');
    votes.setAttribute('data-target-id', String(item.id));

    var upBtn = document.createElement('button');
    upBtn.type = 'button';
    upBtn.className = 'hw-community-votes__btn' + (item.viewer_vote === 1 ? ' is-active' : '');
    upBtn.setAttribute('data-vote', '1');
    upBtn.setAttribute('aria-label', i18n.upvote || 'Upvote');
    upBtn.textContent = '▲';

    var scoreEl = document.createElement('span');
    scoreEl.className = 'hw-community-votes__score';
    scoreEl.setAttribute('data-hw-community-score', '');
    scoreEl.textContent = String(item.score || 0);

    var downBtn = document.createElement('button');
    downBtn.type = 'button';
    downBtn.className = 'hw-community-votes__btn' + (item.viewer_vote === -1 ? ' is-active' : '');
    downBtn.setAttribute('data-vote', '-1');
    downBtn.setAttribute('aria-label', i18n.downvote || 'Downvote');
    downBtn.textContent = '▼';

    votes.appendChild(upBtn);
    votes.appendChild(scoreEl);
    votes.appendChild(downBtn);
    li.appendChild(votes);

    // Main column
    var main = document.createElement('div');
    main.className = 'hw-community__topic-main hw-suggestions__card-main';

    var titleLink = document.createElement('a');
    titleLink.className = 'hw-community__topic-title';
    titleLink.href = item.url || '#';
    var titleStrong = document.createElement('strong');
    titleStrong.textContent = item.title || '';
    titleLink.appendChild(titleStrong);
    main.appendChild(titleLink);

    if (item.preview) {
      var preview = document.createElement('p');
      preview.className = 'hw-community__topic-preview';
      preview.textContent = item.preview;
      main.appendChild(preview);
    }

    if (item.roadmap_status === 'merged' && item.merged_into_id && item.merged_into_url) {
      var mergedP = document.createElement('p');
      mergedP.className = 'hw-suggestions__card-merged';
      var mergedA = document.createElement('a');
      mergedA.href = item.merged_into_url;
      mergedA.textContent = (i18n.mergedInto || 'Merged into #%d').replace('%d', String(item.merged_into_id));
      mergedP.appendChild(mergedA);
      main.appendChild(mergedP);
    } else if (item.staff_note) {
      var noteP = document.createElement('p');
      noteP.className = 'hw-suggestions__card-staff-snippet';
      noteP.setAttribute('data-hw-sug-card-note', String(item.id));
      var noteStrong = document.createElement('strong');
      noteStrong.textContent = (i18n.staffResponse || 'Official response') + ': ';
      var noteSpan = document.createElement('span');
      noteSpan.textContent =
        item.staff_note.length > 120 ? item.staff_note.slice(0, 120) + '…' : item.staff_note;
      noteP.appendChild(noteStrong);
      noteP.appendChild(noteSpan);
      main.appendChild(noteP);
    }

    var meta = document.createElement('span');
    meta.className = 'hw-community__topic-meta hw-suggestions__card-meta';
    var submitter = document.createElement('span');
    submitter.className = 'hw-suggestions__submitter';
    var subLbl = document.createElement('span');
    subLbl.className = 'hw-suggestions__submitter-label';
    subLbl.textContent = i18n.submittedBy || 'Submitted by';
    submitter.appendChild(subLbl);

    var authorCluster = document.createElement('span');
    authorCluster.className = 'hw-community__author-cluster';
    var authorEl = document.createElement(item.author_url ? 'a' : 'span');
    authorEl.className = 'hw-community__author-link';
    if (item.author_url) authorEl.href = item.author_url;
    authorEl.textContent = item.author_name || 'Reader';
    authorCluster.appendChild(authorEl);
    submitter.appendChild(authorCluster);
    meta.appendChild(submitter);

    if (item.tag_label) {
      var badge = document.createElement('button');
      badge.type = 'button';
      badge.className =
        'hw-suggestions__cat-label hw-suggestions__cat-label--' +
        String(item.tag || 'general').replace(/[^a-z0-9_-]/gi, '') +
        (state.tag === item.tag ? ' is-active' : '');
      badge.setAttribute('data-hw-suggestions-tag-badge', item.tag || '');
      badge.setAttribute('aria-pressed', state.tag === item.tag ? 'true' : 'false');
      badge.textContent = item.tag_label;
      meta.appendChild(badge);
    }
    main.appendChild(meta);

    var staffDrawer = buildStaffDrawer(item);
    if (staffDrawer) {
      main.appendChild(staffDrawer);
    }
    li.appendChild(main);

    // Aside column
    var aside = document.createElement('div');
    aside.className = 'hw-suggestions__card-aside';
    if (item.roadmap_label) {
      var st = document.createElement('span');
      st.className = 'hw-suggestions__status hw-suggestions__status--' + String(item.roadmap_status || 'under_review');
      st.setAttribute('data-hw-sug-status-badge', String(item.id));
      st.textContent = item.roadmap_label;
      aside.appendChild(st);
    }
    var comments = document.createElement('span');
    comments.className = 'hw-suggestions__comments';
    comments.title = i18n.discussion || 'Discussion';
    var cCount = document.createElement('span');
    cCount.className = 'hw-suggestions__comments-count';
    cCount.textContent = String(item.reply_count || 0);
    comments.appendChild(cCount);
    aside.appendChild(comments);

    if (item.created_relative) {
      var rel = document.createElement('span');
      rel.textContent = item.created_relative;
      aside.appendChild(rel);
    }
    li.appendChild(aside);

    return li;
  }

  var activeController = null;

  function fetchBoard(writeUrl, animate) {
    if (!restUrl || !list) return;
    syncFilterUi();
    if (writeUrl !== false) writeUrlState();

    if (activeController && typeof activeController.abort === 'function') {
      activeController.abort();
    }
    activeController = typeof AbortController !== 'undefined' ? new AbortController() : null;

    board.classList.add('is-loading');
    var url = new URL(restUrl, window.location.origin);
    url.searchParams.set('page', String(state.page));
    url.searchParams.set('per_page', String(state.perPage));
    if (state.sort) url.searchParams.set('sort', state.sort);
    if (state.tag) url.searchParams.set('category', state.tag);
    if (state.roadmap) url.searchParams.set('status', state.roadmap);
    if (state.query) url.searchParams.set('search', state.query);

    var restNonce = labels.restNonce || '';
    fetch(url.toString(), {
      credentials: 'same-origin',
      headers: restNonce ? { 'X-WP-Nonce': restNonce } : undefined,
      signal: activeController ? activeController.signal : undefined,
    })
      .then(function (r) {
        return r.json();
      })
      .then(function (data) {
        board.classList.remove('is-loading');
        if (!data || !Array.isArray(data.items)) return;
        state.total = parseInt(data.total, 10) || 0;
        state.page = Math.max(1, parseInt(data.page, 10) || 1);
        state.totalPages = parseInt(data.total_pages, 10) || 0;

        list.classList.remove('is-animating');
        list.innerHTML = '';
        data.items.forEach(function (item, idx) {
          list.appendChild(buildCard(item, idx));
        });

        var hasItems = data.items.length > 0;
        list.hidden = !hasItems;
        if (filterEmpty) filterEmpty.hidden = hasItems;

        if (animate && hasItems && !reducedMotion.matches) {
          void list.offsetWidth;
          list.classList.add('is-animating');
        }
        syncPagerUi();
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        board.classList.remove('is-loading');
      });
  }

  readUrlState();
  syncFilterUi();
  syncPagerUi();

  filterBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var roadmap = btn.getAttribute('data-hw-suggestions-filter') || '';
      if (roadmap === state.roadmap) return;
      state.roadmap = roadmap;
      state.page = 1;
      fetchBoard(true, true);
    });
  });

  tagBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var tag = btn.getAttribute('data-hw-suggestions-tag-filter') || '';
      if (tag === state.tag) return;
      state.tag = tag;
      state.page = 1;
      fetchBoard(true, true);
    });
  });

  // Event delegation so card category badges keep working after REST re-renders.
  board.addEventListener('click', function (e) {
    var badge = e.target.closest('[data-hw-suggestions-tag-badge]');
    if (!badge) return;
    e.preventDefault();
    var tag = badge.getAttribute('data-hw-suggestions-tag-badge') || '';
    state.tag = state.tag === tag ? '' : tag;
    state.page = 1;
    fetchBoard(true, true);
  });

  sortBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var sort = btn.getAttribute('data-hw-suggestions-sort') || 'top';
      if (sort === state.sort) return;
      state.sort = sort;
      state.page = 1;
      fetchBoard(true, true);
    });
  });

  if (prevBtn) {
    prevBtn.addEventListener('click', function (e) {
      e.preventDefault();
      if (state.page <= 1) return;
      state.page -= 1;
      fetchBoard(true, true);
      board.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }

  if (nextBtn) {
    nextBtn.addEventListener('click', function (e) {
      e.preventDefault();
      if (state.page >= state.totalPages) return;
      state.page += 1;
      fetchBoard(true, true);
      board.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }

  if (searchInput) {
    var searchTimer = null;
    var clearBtn = board.querySelector('[data-hw-suggestions-search-clear]');
    var focusSearchBtn = board.querySelector('[data-hw-suggestions-search-focus]');

    function syncClearBtn() {
      if (!clearBtn) return;
      clearBtn.hidden = !(searchInput.value || '').trim();
    }

    function onSearchChange() {
      syncClearBtn();
      window.clearTimeout(searchTimer);
      searchTimer = window.setTimeout(function () {
        var nextQ = (searchInput.value || '').trim();
        if (nextQ === state.query) return;
        state.query = nextQ;
        state.page = 1;
        fetchBoard(true, false);
      }, 220);
    }

    searchInput.addEventListener('input', onSearchChange);
    searchInput.addEventListener('search', onSearchChange);
    searchInput.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && searchInput.value) {
        searchInput.value = '';
        state.query = '';
        state.page = 1;
        syncClearBtn();
        fetchBoard(true, false);
      }
    });

    if (focusSearchBtn) {
      focusSearchBtn.addEventListener('click', function () {
        searchInput.focus();
      });
    }

    if (clearBtn) {
      clearBtn.addEventListener('click', function () {
        searchInput.value = '';
        state.query = '';
        state.page = 1;
        syncClearBtn();
        fetchBoard(true, false);
        searchInput.focus();
      });
    }

    syncClearBtn();
  }
})();
