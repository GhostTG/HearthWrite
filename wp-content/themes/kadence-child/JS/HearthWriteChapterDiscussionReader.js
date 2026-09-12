(function () {
  'use strict';

  var VOTE_SVG_UP =
    '<span class="hw-icon hw-icon-arrow-up" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><circle cx="12" cy="12" r="9"/><path d="M12 17V7M8 11l4-4 4 4"/></svg></span>';
  var VOTE_SVG_DOWN =
    '<span class="hw-icon hw-icon-arrow-down" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><circle cx="12" cy="12" r="9"/><path d="M12 7v10M8 13l4 4 4-4"/></svg></span>';

  function cfgActions(cfg) {
    var d = (cfg && cfg.discussionActions) || {};
    return {
      getComments: d.getComments || 'hw_get_chapter_comments',
      submitComment: d.submitComment || 'hw_submit_chapter_comment',
      voteComment: d.voteComment || 'hw_vote_chapter_comment'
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

  function refreshDiscussionFromServer(section, cfg) {
    var disc = section.querySelector('[data-chapter-discussion]');
    if (!disc) return;
    var chapterId = disc.getAttribute('data-chapter-id');
    var act = cfgActions(cfg);
    postDiscussionAjax(cfg, act.getComments, { chapter_id: chapterId }).then(function (res) {
      if (!res || !res.success) return;
      var list = res.data && res.data.comments ? res.data.comments : [];
      var host = disc.querySelector('[data-chapter-comments]');
      renderDiscussionComments(host, list, chapterId);
    });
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

  document.addEventListener('click', function (event) {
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

  window.HearthWriteChapterDiscussionReader = {
    mountDiscussionInDrawer: mountDiscussionInDrawer,
    mountAllDiscussions: mountAllDiscussions,
    refreshDiscussionFromServer: refreshDiscussionFromServer
  };
})();
