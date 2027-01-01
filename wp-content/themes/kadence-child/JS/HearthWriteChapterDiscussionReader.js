(function () {
  'use strict';

  var VOTE_GLYPH_UP =
    '<span class="hw-icon hw-icon-chevron-up hw-review-votes__icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><path d="m6 14 6-6 6 6"/></svg></span>';
  var VOTE_GLYPH_DOWN =
    '<span class="hw-icon hw-icon-chevron-down hw-review-votes__icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><path d="m6 10 6 6 6-6"/></svg></span>';

  function notifyDiscussion(message, tone) {
    if (typeof window.hwToast === 'function') {
      window.hwToast(message, { tone: tone || 'err' });
      return;
    }
    // eslint-disable-next-line no-console
    console.warn('[HW Discussion]', message);
  }

  function cfgActions(cfg) {
    var d = (cfg && cfg.discussionActions) || {};
    return {
      getComments: d.getComments || 'hw_get_chapter_comments',
      submitComment: d.submitComment || 'hw_submit_chapter_comment',
      voteComment: d.voteComment || 'hw_vote_chapter_comment',
      moderateComment: d.moderateComment || 'hw_author_moderate_chapter_comment',
      pinComment: d.pinComment || 'hw_author_pin_chapter_comment',
      muteCommenter: d.muteCommenter || 'hw_author_mute_story_commenter'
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
      '<textarea class="hw-input" name="comment" rows="3" maxlength="5000" placeholder="Join the discussion..."></textarea>' +
      '<button type="submit" class="hw-btn hw-btn--primary hw-btn--small">Post</button>' +
      '</form>' +
      '<div class="hw-chapter-comments" data-chapter-comments></div>' +
      '</section>'
    );
  }

  function renderDiscussionComments(host, comments, chapterId, canModerate, storyId) {
    if (!host) return;
    host.innerHTML = '';
    var sid = String(storyId || '');
    (comments || []).forEach(function (c) {
      var net = c.score != null ? c.score : (Number(c.up_count || 0) - Number(c.down_count || 0));
      var upOn = Number(c.my_vote) === 1;
      var downOn = Number(c.my_vote) === -1;
      var pinned = Boolean(c.is_pinned);
      var authorUid = Number(c.author_user_id || 0);
      var art = document.createElement('article');
      art.className = 'hw-chapter-comment' + (pinned ? ' is-pinned' : '');
      art.setAttribute('data-comment-id', String(c.id));
      var modHtml = '';
      if (canModerate) {
        modHtml =
          '<div class="hw-chapter-comment__mod" role="group" aria-label="Author moderation">' +
          '<button type="button" class="cbtn sm" data-comment-pin data-comment-id="' +
          String(c.id) +
          '" data-chapter-id="' +
          String(chapterId) +
          '">' +
          (pinned ? 'Unpin' : 'Pin') +
          '</button>' +
          '<button type="button" class="cbtn sm" data-comment-moderate data-comment-id="' +
          String(c.id) +
          '" data-chapter-id="' +
          String(chapterId) +
          '">Hide</button>' +
          (authorUid > 0 && !c.is_mine && sid
            ? '<button type="button" class="cbtn sm" data-comment-mute data-user-id="' +
              String(authorUid) +
              '" data-story-id="' +
              sid +
              '" data-chapter-id="' +
              String(chapterId) +
              '">Mute</button>'
            : '') +
          '</div>';
      }
      art.innerHTML =
        (pinned ? '<span class="md-chip hw-chapter-comment__pinned">Pinned</span>' : '') +
        '<div class="hw-chapter-comment__body">' +
        escHtml(String(c.content || '')) +
        '</div>' +
        '<div class="hw-review-votes hw-chapter-comment__votes" role="group" aria-label="Comment votes">' +
        '<button type="button" class="hw-review-votes__btn' +
        (upOn ? ' is-active' : '') +
        '" data-comment-vote="1" data-comment-id="' +
        String(c.id) +
        '" data-chapter-id="' +
        String(chapterId) +
        '" aria-label="Upvote">' +
        VOTE_GLYPH_UP +
        '</button>' +
        '<strong class="hw-review-votes__score" data-comment-score>' +
        String(net) +
        '</strong>' +
        '<button type="button" class="hw-review-votes__btn' +
        (downOn ? ' is-active' : '') +
        '" data-comment-vote="-1" data-comment-id="' +
        String(c.id) +
        '" data-chapter-id="' +
        String(chapterId) +
        '" aria-label="Downvote">' +
        VOTE_GLYPH_DOWN +
        '</button>' +
        '</div>' +
        modHtml;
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
      var canModerate = Boolean(res.data && res.data.can_moderate);
      var storyId = (res.data && res.data.story_id) || section.getAttribute('data-story-id') || '';
      var host = disc.querySelector('[data-chapter-comments]');
      renderDiscussionComments(host, list, chapterId, canModerate, storyId);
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
    return el && el.closest ? el.closest('.hw-chapter-reader[data-hw-chapter-layout-v1], [data-hw-reader-embed][data-hw-chapter-layout-v1]') : null;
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
      return;
    }

    var modBtn = event.target.closest('[data-comment-moderate]');
    if (modBtn) {
      var rootMod = findReaderRoot(modBtn);
      if (!rootMod) return;
      event.preventDefault();
      var cfgMod = readerCfg();
      var actMod = cfgActions(cfgMod);
      var modCid = modBtn.getAttribute('data-comment-id');
      var modChId = modBtn.getAttribute('data-chapter-id');
      postDiscussionAjax(cfgMod, actMod.moderateComment, {
        comment_id: modCid
      }).then(function (res) {
        if (!res || !res.success) {
          notifyDiscussion((res && res.data && res.data.message) || 'Could not update comment.', 'err');
          return;
        }
        var secMod = rootMod.querySelector('[data-hw-stream-chapter][data-chapter-id="' + modChId + '"]');
        if (secMod) refreshDiscussionFromServer(secMod, cfgMod);
      });
      return;
    }

    var pinBtn = event.target.closest('[data-comment-pin]');
    if (pinBtn) {
      var rootPin = findReaderRoot(pinBtn);
      if (!rootPin) return;
      event.preventDefault();
      var cfgPin = readerCfg();
      var actPin = cfgActions(cfgPin);
      var pinCid = pinBtn.getAttribute('data-comment-id');
      var pinChId = pinBtn.getAttribute('data-chapter-id');
      postDiscussionAjax(cfgPin, actPin.pinComment, {
        comment_id: pinCid
      }).then(function (res) {
        if (!res || !res.success) {
          notifyDiscussion((res && res.data && res.data.message) || 'Could not pin comment.', 'err');
          return;
        }
        var secPin = rootPin.querySelector('[data-hw-stream-chapter][data-chapter-id="' + pinChId + '"]');
        if (secPin) refreshDiscussionFromServer(secPin, cfgPin);
      });
      return;
    }

    var muteBtn = event.target.closest('[data-comment-mute]');
    if (muteBtn) {
      var rootMute = findReaderRoot(muteBtn);
      if (!rootMute) return;
      event.preventDefault();
      var cfgMute = readerCfg();
      var actMute = cfgActions(cfgMute);
      var muteUid = muteBtn.getAttribute('data-user-id');
      var muteSid = muteBtn.getAttribute('data-story-id');
      var muteChId = muteBtn.getAttribute('data-chapter-id');
      postDiscussionAjax(cfgMute, actMute.muteCommenter, {
        story_id: muteSid,
        user_id: muteUid,
        mute: '1'
      }).then(function (res) {
        if (!res || !res.success) {
          notifyDiscussion((res && res.data && res.data.message) || 'Could not mute commenter.', 'err');
          return;
        }
        notifyDiscussion('Commenter muted for this story.', 'ok');
        var secMute = rootMute.querySelector('[data-hw-stream-chapter][data-chapter-id="' + muteChId + '"]');
        if (secMute) refreshDiscussionFromServer(secMute, cfgMute);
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
      if (!res || !res.success) {
        notifyDiscussion(
          (res && res.data && res.data.message) || 'Could not post comment.',
          'err'
        );
        return;
      }
      if (ta) ta.value = '';
      var sec = root.querySelector(
        '[data-hw-stream-chapter][data-chapter-id="' + form.getAttribute('data-chapter-id') + '"]'
      );
      if (sec) refreshDiscussionFromServer(sec, cfg);
    }).catch(function () {
      notifyDiscussion('Could not post comment.', 'err');
    });
  });

  window.HearthWriteChapterDiscussionReader = {
    mountDiscussionInDrawer: mountDiscussionInDrawer,
    mountAllDiscussions: mountAllDiscussions,
    refreshDiscussionFromServer: refreshDiscussionFromServer
  };
})();
