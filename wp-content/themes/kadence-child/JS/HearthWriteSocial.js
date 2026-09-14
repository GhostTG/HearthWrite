(function () {
  'use strict';

  function getAjax(root) {
    return root.getAttribute('data-ajax') || (window.HearthwriteCore && window.HearthwriteCore.ajaxUrl) || '/wp-admin/admin-ajax.php';
  }

  function getNonce(root) {
    return root.getAttribute('data-nonce') || (window.HearthwriteCore && window.HearthwriteCore.nonce) || '';
  }

  function post(root, action, fields) {
    var fd = new FormData();
    fd.append('action', action);
    fd.append('nonce', getNonce(root));
    Object.keys(fields || {}).forEach(function (k) {
      fd.append(k, fields[k]);
    });
    return fetch(getAjax(root), { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) {
      return r.json();
    });
  }

  function profileUserId(actions) {
    return parseInt(actions.getAttribute('data-profile-user') || '0', 10);
  }

  document.querySelectorAll('[data-hw-social-actions]').forEach(function (actions) {
    var uid = profileUserId(actions);
    var profileRoot = actions.closest('[data-hw-profile]') || document.querySelector('[data-hw-profile]');

    function bind(sel, action, extra) {
      var btn = actions.querySelector(sel);
      if (!btn) return;
      btn.addEventListener('click', function () {
        btn.disabled = true;
        var fields = { user_id: uid };
        if (extra) Object.assign(fields, extra);
        post(profileRoot || actions, action, fields)
          .then(function (json) {
            btn.disabled = false;
            if (json && json.success) {
              window.location.reload();
              return;
            }
            alert((json && json.data && json.data.message) || 'Action failed.');
          })
          .catch(function () {
            btn.disabled = false;
          });
      });
    }

    bind('[data-hw-social-follow]', 'hw_social_follow_toggle');
    bind('[data-hw-social-friend-request]', 'hw_friend_request_send');
    bind('[data-hw-social-cancel-request]', 'hw_friend_request_cancel');
    bind('[data-hw-social-accept]', 'hw_friend_request_respond', { accept: '1' });
    bind('[data-hw-social-decline]', 'hw_friend_request_respond', { accept: '' });
    bind('[data-hw-social-unfriend]', 'hw_friend_remove');
    bind('[data-hw-social-block]', 'hw_user_block_toggle');
    bind('[data-hw-social-unblock]', 'hw_user_block_toggle');
  });

  var blockedList = document.querySelector('[data-hw-settings-blocked-list]');
  if (blockedList) {
    var settingsRoot = document.querySelector('[data-hw-settings]');
    blockedList.addEventListener('click', function (e) {
      var t = e.target;
      if (!t || !t.matches('[data-hw-unblock-user]')) return;
      var id = t.getAttribute('data-hw-unblock-user');
      if (!id) return;
      t.disabled = true;
      post(settingsRoot || blockedList, 'hw_user_block_toggle', { user_id: id })
        .then(function (json) {
          if (json && json.success) {
            var li = t.closest('li');
            if (li) li.remove();
            return;
          }
          t.disabled = false;
        })
        .catch(function () {
          t.disabled = false;
        });
    });
  }
})();
