/**
 * HearthWrite Community & Suggestions interactive board controller.
 * Extracted from HearthWriteCommunityRender.php inline script.
 */
(function () {
  'use strict';

  function cfg() {
    return window.hwCommunityBoard || {};
  }

  function msg(key, fallback) {
    var i18n = cfg().i18n || {};
    return i18n[key] || fallback;
  }

  function notify(text, tone) {
    if (typeof window.hwToast === 'function') {
      window.hwToast(text, { tone: tone || 'err' });
      return;
    }
    window.alert(text);
  }

  function bindBoard(root) {
    if (!root || root.getAttribute('data-bound') === '1') {
      return;
    }
    root.setAttribute('data-bound', '1');

    var ajax = root.getAttribute('data-ajax') || cfg().ajaxUrl || '/wp-admin/admin-ajax.php';
    var nonce = root.getAttribute('data-nonce') || cfg().nonce || '';
    var loggedIn = root.getAttribute('data-logged-in') === '1';

    var membersModal = root.querySelector('[data-hw-community-members-modal]');
    var membersFull = root.querySelector('[data-hw-community-members-full]');
    var membersMore = root.querySelector('[data-hw-community-members-more]');
    var membersEmpty = root.querySelector('[data-hw-community-members-empty]');
    var membersOffset = 0;
    var membersPageSize = 40;
    var membersLoading = false;

    var reportModal = root.querySelector('[data-hw-community-report-modal]');
    var reportForm = root.querySelector('[data-hw-community-report-form]');
    var reportOpener = null;

    function post(action, fields) {
      var fd = new FormData();
      fd.append('action', action);
      fd.append('nonce', nonce);
      fd.append('scope_type', root.getAttribute('data-scope-type') || '');
      fd.append('scope_id', root.getAttribute('data-scope-id') || '0');
      Object.keys(fields || {}).forEach(function (k) {
        if (fields[k] !== undefined && fields[k] !== null) {
          fd.append(k, String(fields[k]));
        }
      });
      return fetch(ajax, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) {
        return r.json();
      });
    }

    function needLogin() {
      if (loggedIn) {
        return false;
      }
      notify(msg('loginRequired', 'Log in to vote or react.'), 'neutral');
      return true;
    }

    function memberLi(m) {
      var name = m && m.display_name ? String(m.display_name) : 'Reader';
      var url = m && m.profile_url ? String(m.profile_url) : '';
      var avatar = m && m.avatar ? String(m.avatar) : '';
      var rep = m && parseInt(m.rep, 10) > 0 ? parseInt(m.rep, 10) : 0;
      var li = document.createElement('li');
      li.className = 'hw-community__member';
      var wrap = document.createElement(url ? 'a' : 'span');
      wrap.className = 'hw-community__member-link';
      if (url) {
        wrap.href = url;
      }
      if (avatar) {
        var img = document.createElement('img');
        img.className = 'hw-community__member-avatar';
        img.src = avatar;
        img.alt = '';
        img.width = 32;
        img.height = 32;
        img.loading = 'lazy';
        img.decoding = 'async';
        wrap.appendChild(img);
      } else {
        var fb = document.createElement('span');
        fb.className = 'hw-community__member-avatar hw-community__member-avatar--fallback';
        fb.setAttribute('aria-hidden', 'true');
        fb.textContent = name.charAt(0).toUpperCase();
        wrap.appendChild(fb);
      }
      var meta = document.createElement('span');
      meta.className = 'hw-community__member-meta';
      var strong = document.createElement('strong');
      strong.className = 'hw-community__member-name';
      strong.textContent = name;
      meta.appendChild(strong);
      if (rep > 0) {
        var em = document.createElement('em');
        em.className = 'hw-community__member-rep';
        em.textContent = 'Rep ' + rep;
        meta.appendChild(em);
      }
      wrap.appendChild(meta);
      li.appendChild(wrap);
      return li;
    }

    function openMembersModal() {
      if (!membersModal || !membersFull) return;
      membersModal.hidden = false;
      membersModal.setAttribute('aria-hidden', 'false');
      document.documentElement.classList.add('hw-community-members-open');
      membersOffset = 0;
      membersFull.innerHTML = '';
      if (membersEmpty) membersEmpty.hidden = true;
      if (membersMore) membersMore.hidden = true;
      loadMembersPage(true);
    }

    function closeMembersModal() {
      if (!membersModal) return;
      membersModal.hidden = true;
      membersModal.setAttribute('aria-hidden', 'true');
      document.documentElement.classList.remove('hw-community-members-open');
    }

    function loadMembersPage(reset) {
      if (!membersFull || membersLoading) return;
      membersLoading = true;
      if (membersMore) membersMore.disabled = true;
      post('hw_community_list_members', {
        limit: String(membersPageSize),
        offset: String(reset ? 0 : membersOffset),
      })
        .then(function (res) {
          membersLoading = false;
          if (membersMore) membersMore.disabled = false;
          if (!res || !res.success || !res.data) return;
          var list = Array.isArray(res.data.members) ? res.data.members : [];
          if (reset) membersFull.innerHTML = '';
          list.forEach(function (m) {
            membersFull.appendChild(memberLi(m));
          });
          membersOffset = (reset ? 0 : membersOffset) + list.length;
          var total = parseInt(res.data.total, 10) || 0;
          var hasMore = !!res.data.has_more;
          if (membersEmpty) membersEmpty.hidden = membersFull.children.length > 0;
          if (membersMore) membersMore.hidden = !hasMore;
          var countEl = root.querySelector('[data-hw-community-member-count]');
          if (countEl && total >= 0) countEl.textContent = String(total);
        })
        .catch(function () {
          membersLoading = false;
          if (membersMore) membersMore.disabled = false;
        });
    }

    function openReportModal(targetType, targetId, opener) {
      if (!reportModal || !reportForm) {
        return;
      }
      reportOpener = opener || null;
      var tInput = reportForm.querySelector('[data-hw-report-target-type]');
      var idInput = reportForm.querySelector('[data-hw-report-target-id]');
      var details = reportForm.querySelector('textarea[name="report_details"]');
      if (tInput) tInput.value = targetType;
      if (idInput) idInput.value = String(targetId);
      if (details) details.value = '';
      var firstRadio = reportForm.querySelector('input[name="report_preset"]');
      if (firstRadio) firstRadio.checked = true;

      if (typeof reportModal.showModal === 'function') {
        if (!reportModal.open) {
          reportModal.showModal();
        }
      } else {
        reportModal.setAttribute('open', 'open');
      }
      if (firstRadio) {
        firstRadio.focus();
      }
    }

    function closeReportModal() {
      if (!reportModal) return;
      if (typeof reportModal.close === 'function' && reportModal.open) {
        reportModal.close();
      } else {
        reportModal.removeAttribute('open');
      }
      if (reportOpener && typeof reportOpener.focus === 'function') {
        reportOpener.focus();
      }
      reportOpener = null;
    }

    if (reportModal) {
      reportModal.addEventListener('click', function (e) {
        if (e.target === reportModal) {
          closeReportModal();
        }
      });
      reportModal.addEventListener('cancel', function () {
        if (reportOpener && typeof reportOpener.focus === 'function') {
          window.setTimeout(function () {
            if (reportOpener) reportOpener.focus();
          }, 0);
        }
      });
    }

    if (reportForm) {
      reportForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var tInput = reportForm.querySelector('[data-hw-report-target-type]');
        var idInput = reportForm.querySelector('[data-hw-report-target-id]');
        var checked = reportForm.querySelector('input[name="report_preset"]:checked');
        var detailsEl = reportForm.querySelector('textarea[name="report_details"]');
        var preset = checked ? String(checked.value || '').trim() : '';
        var details = detailsEl ? String(detailsEl.value || '').trim() : '';
        var reason = preset;
        if (preset === 'Other' && details) {
          reason = details;
        } else if (details) {
          reason = preset ? preset + ': ' + details : details;
        }
        if (!reason) {
          notify(msg('reportNeedReason', 'Choose or enter a reason for your report.'), 'neutral');
          return;
        }
        var submitBtn = reportForm.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;
        post('hw_community_report', {
          target_type: tInput ? tInput.value : '',
          target_id: idInput ? idInput.value : '0',
          reason: reason.slice(0, 191),
        })
          .then(function (json) {
            if (submitBtn) submitBtn.disabled = false;
            if (json && json.success) {
              closeReportModal();
              notify(msg('reportSuccess', 'Report submitted. Moderators will review it.'), 'ok');
            } else {
              notify((json && json.data && json.data.message) || msg('reportFailed', 'Report failed'));
            }
          })
          .catch(function () {
            if (submitBtn) submitBtn.disabled = false;
            notify(msg('reportFailed', 'Report failed'));
          });
      });
    }

    function paintReactions(box, reactions) {
      if (!box || !Array.isArray(reactions)) return;
      var map = {};
      reactions.forEach(function (r) {
        map[r.emoji] = r;
      });
      box.querySelectorAll('[data-emoji]').forEach(function (btn) {
        var emoji = btn.getAttribute('data-emoji') || '';
        var data = map[emoji] || { count: 0, mine: false };
        btn.classList.toggle('is-active', !!data.mine);
        var em = btn.querySelector('em');
        var count = parseInt(data.count, 10) || 0;
        if (count > 0) {
          if (!em) {
            em = document.createElement('em');
            btn.appendChild(em);
          }
          em.textContent = String(count);
        } else if (em) {
          em.remove();
        }
      });
    }

    function updateStatusBadges(topicId, statusSlug, statusLabel) {
      var selector = '[data-hw-sug-status-badge="' + String(topicId) + '"]';
      root.querySelectorAll(selector).forEach(function (badge) {
        badge.className = 'hw-suggestions__status hw-suggestions__status--' + statusSlug;
        badge.textContent = statusLabel;
      });
      var card = root.querySelector('.hw-suggestions__card[data-topic-id="' + String(topicId) + '"]');
      if (card) {
        card.setAttribute('data-roadmap', statusSlug);
      }
    }

    function updateStaffNoteDisplay(topicId, staffNote, authorName) {
      var noteBox = root.querySelector('[data-hw-sug-staff-note="' + String(topicId) + '"]');
      if (noteBox) {
        var copy = noteBox.querySelector('[data-hw-sug-staff-note-copy]');
        var meta = noteBox.querySelector('[data-hw-sug-staff-note-meta]');
        if (copy) copy.textContent = staffNote;
        if (meta && authorName) meta.textContent = authorName;
        noteBox.hidden = !staffNote;
      }
      var card = root.querySelector('.hw-suggestions__card[data-topic-id="' + String(topicId) + '"]');
      if (card) {
        var snippet = card.querySelector('[data-hw-sug-card-note="' + String(topicId) + '"]');
        if (staffNote) {
          if (!snippet) {
            snippet = document.createElement('p');
            snippet.className = 'hw-suggestions__card-staff-snippet';
            snippet.setAttribute('data-hw-sug-card-note', String(topicId));
            var main = card.querySelector('.hw-suggestions__card-main');
            var metaRow = main ? main.querySelector('.hw-suggestions__card-meta') : null;
            if (main && metaRow) main.insertBefore(snippet, metaRow);
          }
          snippet.innerHTML = '';
          var strong = document.createElement('strong');
          strong.textContent = msg('officialResponse', 'Official response') + ': ';
          var span = document.createElement('span');
          span.textContent = staffNote.length > 120 ? staffNote.slice(0, 120) + '…' : staffNote;
          snippet.appendChild(strong);
          snippet.appendChild(span);
        } else if (snippet) {
          snippet.remove();
        }
      }
    }

    var replyForm = root.querySelector('[data-hw-community-reply]');
    var parentInput = root.querySelector('[data-hw-community-parent-reply]');
    var replyTarget = root.querySelector('[data-hw-community-reply-target]');
    var replyCancel = root.querySelector('[data-hw-community-reply-cancel]');

    function clearReplyTarget() {
      if (parentInput) parentInput.value = '0';
      if (replyTarget) {
        replyTarget.hidden = true;
        replyTarget.textContent = '';
      }
      if (replyCancel) replyCancel.hidden = true;
    }

    root.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && membersModal && !membersModal.hidden) {
        closeMembersModal();
      }
    });

    root.addEventListener('click', function (e) {
      var spEl = e.target.closest('[data-hw-spoiler]');
      if (spEl) {
        e.preventDefault();
        var nextRev = !spEl.classList.contains('is-revealed');
        spEl.classList.toggle('is-revealed', nextRev);
        spEl.setAttribute('aria-expanded', nextRev ? 'true' : 'false');
        return;
      }

      var insSp = e.target.closest('[data-hw-insert-spoiler]');
      if (insSp) {
        e.preventDefault();
        var formEl = insSp.closest('form');
        var taSp = formEl ? formEl.querySelector('textarea') : null;
        if (!taSp) return;
        var s0 = typeof taSp.selectionStart === 'number' ? taSp.selectionStart : taSp.value.length;
        var s1 = typeof taSp.selectionEnd === 'number' ? taSp.selectionEnd : s0;
        var sel = taSp.value.slice(s0, s1) || 'spoiler';
        taSp.value = taSp.value.slice(0, s0) + '||' + sel + '||' + taSp.value.slice(s1);
        taSp.focus();
        taSp.setSelectionRange(s0 + 2, s0 + 2 + sel.length);
        return;
      }

      if (e.target.closest('[data-hw-community-members-open]')) {
        e.preventDefault();
        openMembersModal();
        return;
      }
      if (e.target.closest('[data-hw-community-members-close]')) {
        e.preventDefault();
        closeMembersModal();
        return;
      }
      if (e.target.closest('[data-hw-community-members-more]')) {
        e.preventDefault();
        loadMembersPage(false);
        return;
      }
      if (e.target.closest('[data-hw-community-report-close]')) {
        e.preventDefault();
        closeReportModal();
        return;
      }

      var replyTo = e.target.closest('[data-hw-community-reply-to]');
      if (replyTo) {
        e.preventDefault();
        if (!replyForm || !parentInput) return;
        parentInput.value = replyTo.getAttribute('data-hw-community-reply-to') || '0';
        if (replyTarget) {
          replyTarget.hidden = false;
          replyTarget.textContent = msg('replyingTo', 'Replying to %s').replace(
            '%s',
            replyTo.getAttribute('data-author') || 'comment'
          );
        }
        if (replyCancel) replyCancel.hidden = false;
        replyForm.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        var ta = replyForm.querySelector('textarea');
        if (ta) ta.focus();
        return;
      }
      if (e.target.closest('[data-hw-community-reply-cancel]')) {
        e.preventDefault();
        clearReplyTarget();
        return;
      }

      var editOpenBtn = e.target.closest('[data-hw-community-edit-open]');
      if (editOpenBtn) {
        e.preventDefault();
        var editType = editOpenBtn.getAttribute('data-target-type') || '';
        var editId = editOpenBtn.getAttribute('data-target-id') || '0';
        var editForm = root.querySelector(
          '[data-hw-community-edit-form="' + editType + '"][data-target-id="' + editId + '"]'
        );
        var copyEl = root.querySelector(
          '[data-hw-community-copy="' + editType + '"][data-target-id="' + editId + '"]'
        );
        if (editForm) {
          var willShow = editForm.hidden;
          editForm.hidden = !willShow;
          if (copyEl) copyEl.hidden = willShow;
          if (willShow) {
            var firstInput = editForm.querySelector('input[type="text"], textarea');
            if (firstInput) firstInput.focus();
          }
        }
        return;
      }

      var editCancelBtn = e.target.closest('[data-hw-community-edit-cancel]');
      if (editCancelBtn) {
        e.preventDefault();
        var activeEditForm = editCancelBtn.closest('[data-hw-community-edit-form]');
        if (activeEditForm) {
          var t = activeEditForm.getAttribute('data-hw-community-edit-form') || '';
          var id = activeEditForm.getAttribute('data-target-id') || '0';
          activeEditForm.hidden = true;
          var copyNode = root.querySelector('[data-hw-community-copy="' + t + '"][data-target-id="' + id + '"]');
          if (copyNode) copyNode.hidden = false;
        }
        return;
      }

      var delBtn = e.target.closest('[data-hw-community-delete]');
      if (delBtn) {
        e.preventDefault();
        if (needLogin()) return;
        var delType = delBtn.getAttribute('data-target-type') || '';
        var delId = delBtn.getAttribute('data-target-id') || '0';
        var confirmText =
          delType === 'topic'
            ? msg('deleteTopicConfirm', 'Delete this post permanently? This cannot be undone.')
            : msg('deleteReplyConfirm', 'Delete this reply?');
        if (!window.confirm(confirmText)) return;
        var delAction = delType === 'topic' ? 'hw_community_delete_topic' : 'hw_community_delete_reply';
        var delPayload = delType === 'topic' ? { topic_id: delId } : { reply_id: delId };
        post(delAction, delPayload).then(function (json) {
          if (json && json.success) {
            if (delType === 'topic') {
              if (json.data && json.data.redirect_url) {
                window.location.href = json.data.redirect_url;
              } else {
                window.location.reload();
              }
              return;
            }
            var replyLi = delBtn.closest('.hw-community__reply');
            if (json.data && json.data.soft_deleted && replyLi) {
              var rc = replyLi.querySelector('[data-hw-community-copy="reply"]');
              if (rc) rc.textContent = msg('deletedByAuthor', '[Deleted by author]');
              notify(msg('deleteSuccess', 'Deleted.'), 'ok');
            } else if (replyLi) {
              replyLi.remove();
              notify(msg('deleteSuccess', 'Deleted.'), 'ok');
            } else {
              window.location.reload();
            }
          } else {
            notify((json && json.data && json.data.message) || msg('deleteFailed', 'Could not delete.'));
          }
        });
        return;
      }

      var voteBtn = e.target.closest('[data-hw-community-votes] [data-vote]');
      if (voteBtn) {
        e.preventDefault();
        if (needLogin()) return;
        var rail = voteBtn.closest('[data-hw-community-votes]');
        post('hw_community_vote', {
          target_type: rail.getAttribute('data-target-type') || '',
          target_id: rail.getAttribute('data-target-id') || '0',
          vote: voteBtn.getAttribute('data-vote') || '0',
        }).then(function (json) {
          if (!(json && json.success && json.data)) {
            notify((json && json.data && json.data.message) || msg('voteFailed', 'Vote failed'));
            return;
          }
          var scoreEl = rail.querySelector('[data-hw-community-score]');
          if (scoreEl) scoreEl.textContent = String(json.data.score);
          var card = rail.closest('.hw-suggestions__card');
          if (card) card.setAttribute('data-score', String(json.data.score));
          rail.querySelectorAll('[data-vote]').forEach(function (b) {
            b.classList.toggle('is-active', String(b.getAttribute('data-vote')) === String(json.data.mine));
          });
        });
        return;
      }

      var reactBtn = e.target.closest('[data-hw-community-react] [data-emoji]');
      if (reactBtn) {
        e.preventDefault();
        if (needLogin()) return;
        var box = reactBtn.closest('[data-hw-community-react]');
        post('hw_community_react', {
          target_type: box.getAttribute('data-target-type') || '',
          target_id: box.getAttribute('data-target-id') || '0',
          emoji: reactBtn.getAttribute('data-emoji') || '',
        }).then(function (json) {
          if (json && json.success && json.data) {
            paintReactions(box, json.data.reactions || []);
          } else {
            notify((json && json.data && json.data.message) || msg('reactFailed', 'Reaction failed'));
          }
        });
        return;
      }

      var reportBtn = e.target.closest('[data-hw-community-report]');
      if (reportBtn) {
        e.preventDefault();
        if (needLogin()) return;
        openReportModal(
          reportBtn.getAttribute('data-target-type') || '',
          reportBtn.getAttribute('data-target-id') || '0',
          reportBtn
        );
        return;
      }

      var modBtn = e.target.closest('[data-hw-community-mod]');
      if (modBtn) {
        e.preventDefault();
        if (needLogin()) return;
        post('hw_community_moderate', {
          target_type: modBtn.getAttribute('data-target-type') || '',
          target_id: modBtn.getAttribute('data-target-id') || '0',
          status: modBtn.getAttribute('data-status') || 'hidden',
        }).then(function (json) {
          if (json && json.success) {
            window.location.reload();
          } else {
            notify((json && json.data && json.data.message) || msg('modFailed', 'Moderation failed'));
          }
        });
      }
    });

    // Delegated submit for inline author edit forms, staff roadmap status, and staff merge forms.
    root.addEventListener('submit', function (e) {
      var editForm = e.target.closest('[data-hw-community-edit-form]');
      if (editForm) {
        e.preventDefault();
        var editType = editForm.getAttribute('data-hw-community-edit-form') || '';
        var editId = editForm.getAttribute('data-target-id') || '0';
        var submitBtn = editForm.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;

        var fields = {};
        if (editType === 'topic') {
          fields.topic_id = editId;
          fields.title = ((editForm.querySelector('[name="title"]') || {}).value || '').trim();
          fields.body = ((editForm.querySelector('[name="body"]') || {}).value || '').trim();
        } else {
          fields.reply_id = editId;
          fields.body = ((editForm.querySelector('[name="body"]') || {}).value || '').trim();
        }

        post(editType === 'topic' ? 'hw_community_edit_topic' : 'hw_community_edit_reply', fields)
          .then(function (json) {
            if (submitBtn) submitBtn.disabled = false;
            if (!(json && json.success && json.data)) {
              notify((json && json.data && json.data.message) || msg('editFailed', 'Could not save changes.'));
              return;
            }
            var copyEl = root.querySelector(
              '[data-hw-community-copy="' + editType + '"][data-target-id="' + editId + '"]'
            );
            if (copyEl) {
              if (json.data.body_html) {
                copyEl.innerHTML = json.data.body_html;
              } else {
                copyEl.textContent = json.data.body || '';
              }
              copyEl.hidden = false;
            }
            if (editType === 'topic' && json.data.title) {
              var heading = root.querySelector('[data-hw-community-topic-heading]');
              var crumb = root.querySelector('[data-hw-community-crumb-title]');
              if (heading) heading.textContent = json.data.title;
              if (crumb) crumb.textContent = json.data.title;
            }
            editForm.hidden = true;
            notify(msg('editSaved', 'Changes saved.'), 'ok');
          })
          .catch(function () {
            if (submitBtn) submitBtn.disabled = false;
            notify(msg('editFailed', 'Could not save changes.'));
          });
        return;
      }

      var staffForm = e.target.closest('[data-hw-sug-staff-form]');
      if (staffForm) {
        e.preventDefault();
        var topicId = staffForm.getAttribute('data-topic-id') || '0';
        var statusVal = (staffForm.querySelector('[name="roadmap_status"]') || {}).value || 'under_review';
        var noteVal = (staffForm.querySelector('[name="staff_note"]') || {}).value || '';
        var btn = staffForm.querySelector('button[type="submit"]');
        var fb = staffForm.querySelector('[data-hw-sug-staff-feedback]');
        if (btn) btn.disabled = true;
        if (fb) fb.textContent = '';

        post('hw_suggestions_set_roadmap_status', {
          topic_id: topicId,
          roadmap_status: statusVal,
          staff_note: noteVal,
        })
          .then(function (json) {
            if (btn) btn.disabled = false;
            if (!(json && json.success && json.data)) {
              notify((json && json.data && json.data.message) || msg('statusFailed', 'Could not update roadmap status.'));
              return;
            }
            updateStatusBadges(topicId, json.data.roadmap_status || statusVal, json.data.roadmap_label || statusVal);
            updateStaffNoteDisplay(topicId, json.data.staff_note || '', json.data.staff_author_name || '');
            if (fb) fb.textContent = msg('statusSaved', 'Saved');
            notify(msg('statusSaved', 'Roadmap status and official response saved.'), 'ok');
          })
          .catch(function () {
            if (btn) btn.disabled = false;
            notify(msg('statusFailed', 'Could not update roadmap status.'));
          });
        return;
      }

      var mergeForm = e.target.closest('[data-hw-sug-merge-form]');
      if (mergeForm) {
        e.preventDefault();
        var sourceId = parseInt(mergeForm.getAttribute('data-source-id') || '0', 10);
        var targetInput = mergeForm.querySelector('[name="target_id"]');
        var targetId = parseInt((targetInput && targetInput.value) || '0', 10);
        if (!sourceId || !targetId || sourceId === targetId) {
          notify(msg('mergeNeedTarget', 'Enter a valid target suggestion #ID to merge into.'), 'neutral');
          return;
        }
        var confirmMsg = msg('mergeConfirm', 'Merge #%1$d into #%2$d? Unique upvotes will transfer to #%2$d.')
          .replace('%1$d', String(sourceId))
          .replace(/%2\$d/g, String(targetId));
        if (!window.confirm(confirmMsg)) {
          return;
        }
        var mBtn = mergeForm.querySelector('button[type="submit"]');
        if (mBtn) mBtn.disabled = true;
        post('hw_suggestions_merge', {
          source_id: String(sourceId),
          target_id: String(targetId),
        })
          .then(function (json) {
            if (mBtn) mBtn.disabled = false;
            if (!(json && json.success && json.data)) {
              notify((json && json.data && json.data.message) || msg('mergeFailed', 'Could not merge suggestions.'));
              return;
            }
            notify(msg('mergeSuccess', 'Merged into #%d.').replace('%d', String(targetId)), 'ok');
            window.location.reload();
          })
          .catch(function () {
            if (mBtn) mBtn.disabled = false;
            notify(msg('mergeFailed', 'Could not merge suggestions.'));
          });
      }
    });

    var topicForm = root.querySelector('[data-hw-community-topic]');
    if (topicForm) {
      topicForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var title = (topicForm.querySelector('[name=title]') || {}).value || '';
        var body = (topicForm.querySelector('[name=body]') || {}).value || '';
        var tag = (topicForm.querySelector('[name=tag]') || {}).value || '';
        var spoilerChapter = (topicForm.querySelector('[name=spoiler_chapter]') || {}).value || '0';
        title = String(title).trim();
        body = String(body).trim();
        if (!title && body) {
          title = body.split(/\r?\n/)[0].trim().slice(0, 100);
        }
        if (!title) {
          notify(msg('topicNeedTitle', 'Add a short title or a first line for your post.'), 'neutral');
          return;
        }
        post('hw_community_create_topic', {
          title: title,
          body: body,
          tag: tag,
          spoiler_chapter: spoilerChapter,
        }).then(function (json) {
          if (json && json.success && json.data && json.data.url) {
            window.location.href = json.data.url;
          } else {
            notify((json && json.data && json.data.message) || msg('topicFailed', 'Could not create topic'));
          }
        });
      });
    }

    if (replyForm) {
      replyForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var body = (replyForm.querySelector('[name=body]') || {}).value || '';
        var topicId = (replyForm.querySelector('[name=topic_id]') || {}).value || '0';
        var parentId = parentInput ? parentInput.value : '0';
        post('hw_community_create_reply', {
          body: body,
          topic_id: topicId,
          parent_reply_id: parentId,
        }).then(function (json) {
          if (json && json.success) {
            window.location.reload();
          } else {
            notify((json && json.data && json.data.message) || msg('replyFailed', 'Could not post reply'));
          }
        });
      });
    }
  }

  function initAll() {
    document.querySelectorAll('[data-hw-community]').forEach(bindBoard);
  }

  window.hwCommunityBoardBind = bindBoard;

  if (document.readyState !== 'loading') {
    initAll();
  } else {
    document.addEventListener('DOMContentLoaded', initAll);
  }
})();
