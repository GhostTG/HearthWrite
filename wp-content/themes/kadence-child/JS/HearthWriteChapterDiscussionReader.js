(function () {
  'use strict';

  var DISCUSSION_EMOJI_ALL = ['🔥', '❤️', '😂', '😮', '😢', '👀', '😡', '🤯', '👏', '💀'];
  var VOTE_SVG_UP =
    '<span class="hw-icon hw-icon-arrow-up" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><circle cx="12" cy="12" r="9"/><path d="M12 17V7M8 11l4-4 4 4"/></svg></span>';
  var VOTE_SVG_DOWN =
    '<span class="hw-icon hw-icon-arrow-down" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><circle cx="12" cy="12" r="9"/><path d="M12 7v10M8 13l4 4 4-4"/></svg></span>';

  function cfgActions(cfg) {
    var d = (cfg && cfg.discussionActions) || {};
    return {
      getComments: d.getComments || 'hw_get_chapter_comments',
      submitComment: d.submitComment || 'hw_submit_chapter_comment',
      voteComment: d.voteComment || 'hw_vote_chapter_comment',
      getEmoji: d.getEmoji || 'hw_get_chapter_emoji_reactions',
      setEmoji: d.setEmoji || 'hw_set_chapter_emoji_reaction'
    };
  }

  function postDiscussionAjax(cfg, action, fields) {
    var ajaxUrl = String((cfg && cfg.ajaxUrl) || '');
    var nonce = String((cfg && cfg.discussionNonce) || (cfg && cfg.likeNonce) || '');
    if (!ajaxUrl || !nonce) return Promise.resolve(null);
    var b = new URLSearchParams();
    b.set('action', action);
    b.set('nonce', nonce);
    Object.keys(fields || {}).forEach(function (k) {
      if (fields[k] != null && fields[k] !== '') b.set(k, String(fields[k]));
    });
    return fetch(ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: b
    }).then(function (r) {
      return r.text().then(function (t) {
        try {
          return JSON.parse(t);
        } catch (_e) {
          return { success: false, _raw: t, httpStatus: r.status };
        }
      });
    });
  }

  function escHtml(s) {
    var d = document.createElement('div');
    d.textContent = s;
    return d.innerHTML.replace(/\n/g, '<br/>');
  }

  function pickInlineEmojis(counts, mine) {
    var sorted = (counts || []).slice().sort(function (a, b) {
      return (b.count - a.count) || (a.emoji > b.emoji ? 1 : -1);
    });
    var out = sorted.slice(0, 4).map(function (x) {
      return x.emoji;
    });
    if (mine && out.indexOf(mine) === -1) {
      if (out.length >= 4) out[3] = mine;
      else out.push(mine);
    }
    return out.slice(0, 4);
  }

  function buildDiscussionPanelHtml(chapterId, storyId, cfg) {
    var cid = String(parseInt(String(chapterId), 10) || 0);
    var sid = String(parseInt(String(storyId), 10) || 0);
    var label = String((cfg && cfg.discussionLabel) || 'Discussion');
    return (
      '<section class="hw-chapter-discussion" data-chapter-discussion data-chapter-id="' +
      cid +
      '">' +
      '<header class="hw-chapter-discussion-head">' +
      '<h3>' +
      escHtml(label) +
      '</h3>' +
      '<div class="hw-chapter-emoji-row" data-chapter-emoji-row></div>' +
      '</header>' +
      '<form class="hw-chapter-comment-form" data-chapter-comment-form data-chapter-id="' +
      cid +
      '" data-story-id="' +
      sid +
      '">' +
      '<textarea name="comment" rows="3" maxlength="5000" placeholder="Join the discussion..."></textarea>' +
      '<button type="submit">Post</button>' +
      '</form>' +
      '<div class="hw-chapter-comments" data-chapter-comments></div>' +
      '</section>'
    );
  }

  function renderDiscussionComments(host, comments, chapterId) {
    if (!host) return;
    host.innerHTML = '';
    (comments || []).forEach(function (c) {
      var net = c.score != null ? c.score : (Number(c.up_count || 0) - Number(c.down_count || 0));
      var upOn = Number(c.my_vote) === 1;
      var downOn = Number(c.my_vote) === -1;
      var art = document.createElement('article');
      art.className = 'hw-chapter-comment';
      art.setAttribute('data-comment-id', String(c.id));
      art.innerHTML =
        '<div class="hw-chapter-comment__body">' +
        escHtml(String(c.content || '')) +
        '</div>' +
        '<div class="hw-review-votes hw-chapter-comment__votes">' +
        '<button type="button"' +
        (upOn ? ' class="is-active"' : '') +
        ' data-comment-vote="1" data-comment-id="' +
        String(c.id) +
        '" data-chapter-id="' +
        String(chapterId) +
        '">' +
        VOTE_SVG_UP +
        '</button>' +
        '<strong data-comment-score>' +
        String(net) +
        '</strong>' +
        '<button type="button"' +
        (downOn ? ' class="is-active"' : '') +
        ' data-comment-vote="-1" data-comment-id="' +
        String(c.id) +
        '" data-chapter-id="' +
        String(chapterId) +
        '">' +
        VOTE_SVG_DOWN +
        '</button>' +
        '</div>';
      host.appendChild(art);
    });
  }

  function hydrateDiscussionEmojiRow(row, payload, chapterId, storyId, cfg) {
    if (!row) return;
    var counts = (payload && payload.counts) || [];
    var mine = (payload && payload.mine) || '';
    var show = pickInlineEmojis(counts, mine);
    row.innerHTML = '';
    show.forEach(function (em) {
      var c = 0;
      counts.forEach(function (x) {
        if (x.emoji === em) c = x.count;
      });
      var b = document.createElement('button');
      b.type = 'button';
      b.setAttribute('data-emoji-choice', '');
      b.setAttribute('data-emoji', em);
      b.setAttribute('data-chapter-id', String(chapterId));
      b.setAttribute('data-story-id', String(storyId));
      if (mine === em) b.classList.add('is-active');
      b.innerHTML = em + ' <span data-emoji-count>' + c + '</span>';
      row.appendChild(b);
    });
    var more = document.createElement('button');
    more.type = 'button';
    more.setAttribute('data-emoji-more', '');
    more.setAttribute('data-chapter-id', String(chapterId));
    more.setAttribute('data-story-id', String(storyId));
    more.setAttribute('aria-label', 'More reactions');
    more.textContent = '…';
    row.appendChild(more);
  }

  function refreshDiscussionFromServer(section, cfg) {
    var disc = section.querySelector('[data-chapter-discussion]');
    if (!disc) return;
    var chapterId = disc.getAttribute('data-chapter-id');
    var storyId = section.getAttribute('data-story-id') || '';
    var act = cfgActions(cfg);
    postDiscussionAjax(cfg, act.getComments, { chapter_id: chapterId }).then(function (res) {
      if (!res || !res.success) return;
      var list = res.data && res.data.comments ? res.data.comments : [];
      var host = disc.querySelector('[data-chapter-comments]');
      renderDiscussionComments(host, list, chapterId);
    });
    postDiscussionAjax(cfg, act.getEmoji, { chapter_id: chapterId }).then(function (res) {
      if (!res || !res.success) return;
      var row = disc.querySelector('[data-chapter-emoji-row]');
      hydrateDiscussionEmojiRow(row, res.data, chapterId, storyId, cfg);
    });
  }

  function ensureEmojiModal() {
    if (document.querySelector('[data-emoji-modal]')) return;
    var m = document.createElement('div');
    m.className = 'hw-emoji-modal';
    m.setAttribute('data-emoji-modal', '');
    m.setAttribute('hidden', '');
    m.innerHTML =
      '<div class="hw-emoji-modal__backdrop" data-emoji-modal-close tabindex="-1"></div>' +
      '<div class="hw-emoji-modal__dialog" role="dialog" aria-modal="true" aria-label="Emoji reactions">' +
      '<div class="hw-emoji-modal__head">' +
      '<span>Reactions</span>' +
      '<button type="button" class="hw-emoji-modal__x" data-emoji-modal-close aria-label="Close">×</button>' +
      '</div>' +
      '<div class="hw-emoji-modal__grid" data-emoji-modal-grid></div>' +
      '</div>';
    document.body.appendChild(m);
  }

  function openEmojiModal(chapterId, storyId, cfg) {
    ensureEmojiModal();
    var modal = document.querySelector('[data-emoji-modal]');
    var grid = modal.querySelector('[data-emoji-modal-grid]');
    if (!modal || !grid) return;
    modal.dataset.activeChapterId = String(chapterId);
    modal.dataset.activeStoryId = String(storyId);
    grid.innerHTML = '';
    DISCUSSION_EMOJI_ALL.forEach(function (em) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'hw-emoji-modal__choice';
      b.setAttribute('data-emoji-choice', '');
      b.setAttribute('data-emoji', em);
      b.setAttribute('data-chapter-id', String(chapterId));
      b.setAttribute('data-story-id', String(storyId));
      b.textContent = em + ' —';
      grid.appendChild(b);
    });
    var act = cfgActions(cfg);
    postDiscussionAjax(cfg, act.getEmoji, { chapter_id: chapterId }).then(function (res) {
      if (!res || !res.success) return;
      var counts = res.data.counts || [];
      var mine = res.data.mine || '';
      var map = {};
      counts.forEach(function (x) {
        map[x.emoji] = x.count;
      });
      grid.querySelectorAll('.hw-emoji-modal__choice').forEach(function (btn) {
        var em = btn.getAttribute('data-emoji');
        var c = map[em] != null ? map[em] : 0;
        btn.textContent = em + ' ' + c;
        if (mine === em) btn.classList.add('is-active');
      });
    });
    modal.removeAttribute('hidden');
  }

  function closeEmojiModal() {
    var modal = document.querySelector('[data-emoji-modal]');
    if (!modal) return;
    modal.setAttribute('hidden', '');
    delete modal.dataset.activeChapterId;
    delete modal.dataset.activeStoryId;
  }

  function mountDiscussionInDrawer(section, cfg) {
    var drawer = section.querySelector('[data-hw-discussion-drawer]');
    if (!drawer || drawer.querySelector('[data-chapter-discussion]')) return;
    var chapterId = String(section.getAttribute('data-chapter-id') || '');
    var storyId = String(section.getAttribute('data-story-id') || '');
    if (!chapterId) return;
    drawer.innerHTML = buildDiscussionPanelHtml(chapterId, storyId, cfg);
    refreshDiscussionFromServer(section, cfg);
  }

  function mountAllDiscussions(root, cfg) {
    var stream = root.querySelector('[data-hw-reader-stream]');
    if (!stream) return;
    stream.querySelectorAll('[data-hw-stream-chapter]').forEach(function (sec) {
      mountDiscussionInDrawer(sec, cfg);
    });
  }

  function readerCfg() {
    return window.HearthWriteChapterReader || {};
  }

  function findReaderRoot(el) {
    return el && el.closest ? el.closest('.hw-chapter-reader[data-hw-chapter-layout-v1]') : null;
  }

  ensureEmojiModal();

  document.addEventListener('click', function (event) {
    if (event.target.closest('[data-reader-discussion] [data-emoji-choice]')) {
      return;
    }
    var modalClose = event.target.closest('[data-emoji-modal-close], .hw-emoji-modal__backdrop');
    if (modalClose) {
      event.preventDefault();
      closeEmojiModal();
      return;
    }
    var more = event.target.closest('[data-emoji-more]');
    if (more) {
      if (more.closest('[data-reader-discussion]')) return;
      var root = findReaderRoot(more);
      if (!root) return;
      event.preventDefault();
      openEmojiModal(more.getAttribute('data-chapter-id'), more.getAttribute('data-story-id'), readerCfg());
      return;
    }
    var emBtn = event.target.closest('[data-emoji-modal] [data-emoji]');
    if (emBtn && emBtn.closest('[data-discussion-emoji-modal], [data-reader-discussion]')) {
      return;
    }
    if (emBtn && emBtn.closest('[data-emoji-modal]')) {
      event.preventDefault();
      var modal = document.querySelector('[data-emoji-modal]');
      var cfg = readerCfg();
      var act = cfgActions(cfg);
      var cid = emBtn.getAttribute('data-chapter-id');
      var sid = emBtn.getAttribute('data-story-id');
      var emoji = emBtn.getAttribute('data-emoji');
      postDiscussionAjax(cfg, act.setEmoji, {
        chapter_id: cid,
        story_id: sid,
        emoji: emoji
      }).then(function () {
        closeEmojiModal();
        var readerRoot = document.querySelector('.hw-chapter-reader[data-hw-chapter-layout-v1]');
        var sec = readerRoot ? readerRoot.querySelector('[data-hw-stream-chapter][data-chapter-id="' + cid + '"]') : null;
        if (sec) refreshDiscussionFromServer(sec, cfg);
      });
      return;
    }
    var rowEm = event.target.closest('[data-chapter-emoji-row] [data-emoji]');
    if (rowEm) {
      var root2 = findReaderRoot(rowEm);
      if (!root2) return;
      event.preventDefault();
      var cfg2 = readerCfg();
      var act2 = cfgActions(cfg2);
      postDiscussionAjax(cfg2, act2.setEmoji, {
        chapter_id: rowEm.getAttribute('data-chapter-id'),
        story_id: rowEm.getAttribute('data-story-id'),
        emoji: rowEm.getAttribute('data-emoji')
      }).then(function () {
        var sec2 = root2.querySelector(
          '[data-hw-stream-chapter][data-chapter-id="' + rowEm.getAttribute('data-chapter-id') + '"]'
        );
        if (sec2) refreshDiscussionFromServer(sec2, cfg2);
      });
      return;
    }
    var voteBtn = event.target.closest('[data-comment-vote]');
    if (voteBtn) {
      if (voteBtn.closest('[data-reader-discussion]')) return;
      var root3 = findReaderRoot(voteBtn);
      if (!root3) return;
      event.preventDefault();
      var cfg3 = readerCfg();
      var act3 = cfgActions(cfg3);
      var commentId = voteBtn.getAttribute('data-comment-id');
      var chapterId3 = voteBtn.getAttribute('data-chapter-id');
      var val = Number(voteBtn.getAttribute('data-comment-vote') || 0) || 0;
      postDiscussionAjax(cfg3, act3.voteComment, {
        comment_id: commentId,
        chapter_id: chapterId3,
        vote_value: String(val)
      }).then(function (res) {
        if (!res || !res.success) return;
        var sec3 = root3.querySelector('[data-hw-stream-chapter][data-chapter-id="' + chapterId3 + '"]');
        if (sec3) refreshDiscussionFromServer(sec3, cfg3);
      });
    }
  });

  document.addEventListener('submit', function (event) {
    var form = event.target.closest('[data-chapter-comment-form]');
    if (!form) return;
    var root = findReaderRoot(form);
    if (!root) return;
    event.preventDefault();
    var cfg = readerCfg();
    var act = cfgActions(cfg);
    var ta = form.querySelector('textarea[name="comment"]');
    var content = ta ? String(ta.value || '').trim() : '';
    if (!content) return;
    postDiscussionAjax(cfg, act.submitComment, {
      chapter_id: form.getAttribute('data-chapter-id'),
      story_id: form.getAttribute('data-story-id'),
      content: content
    }).then(function (res) {
      if (!res || !res.success) return;
      if (ta) ta.value = '';
      var sec = root.querySelector(
        '[data-hw-stream-chapter][data-chapter-id="' + form.getAttribute('data-chapter-id') + '"]'
      );
      if (sec) refreshDiscussionFromServer(sec, cfg);
    });
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeEmojiModal();
  });

  window.HearthWriteChapterDiscussionReader = {
    mountDiscussionInDrawer: mountDiscussionInDrawer,
    mountAllDiscussions: mountAllDiscussions,
    refreshDiscussionFromServer: refreshDiscussionFromServer
  };
})();
