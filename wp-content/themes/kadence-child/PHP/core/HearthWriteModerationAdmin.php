<?php
/**
 * Operator review queue — single inbox for screening, pattern flags, and reports.
 */
if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', static function () {
    add_menu_page(
        __('Moderation', 'default'),
        __('Moderation', 'default'),
        'manage_options',
        'hw-moderation',
        'hw_moderation_admin_render_queue',
        'dashicons-shield',
        58
    );
});

add_action('wp_ajax_hw_moderation_resolve', static function () {
    check_ajax_referer('hw_moderation_admin', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Forbidden', 'default')], 403);
    }
    $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
    $decision = isset($_POST['decision']) ? sanitize_key(wp_unslash((string) $_POST['decision'])) : '';
    $res = hw_moderation_resolve($id, $decision, get_current_user_id());
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => $res['message'] ?: __('Failed', 'default')], 400);
    }
    wp_send_json_success(['ok' => true]);
});

add_action('wp_ajax_hw_moderation_resolve_bulk', static function () {
    check_ajax_referer('hw_moderation_admin', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Forbidden', 'default')], 403);
    }
    $decision = isset($_POST['decision']) ? sanitize_key(wp_unslash((string) $_POST['decision'])) : '';
    $ids_raw = isset($_POST['ids'])
        ? (is_array($_POST['ids']) ? array_map('absint', wp_unslash($_POST['ids'])) : sanitize_text_field(wp_unslash((string) $_POST['ids'])))
        : [];
    if (is_string($ids_raw)) {
        $ids_raw = array_filter(array_map('trim', explode(',', $ids_raw)));
    }
    if (!is_array($ids_raw)) {
        $ids_raw = [];
    }
    $ids = array_values(array_unique(array_map('absint', $ids_raw)));
    $ids = array_filter($ids);
    if (!$ids) {
        wp_send_json_error(['message' => __('No items selected.', 'default')], 400);
    }
    if (!in_array($decision, ['approve', 'remove', 'dismiss'], true)) {
        wp_send_json_error(['message' => __('Invalid bulk decision.', 'default')], 400);
    }
    $stats = hw_moderation_resolve_bulk($ids, $decision, get_current_user_id());
    wp_send_json_success($stats);
});

add_action('wp_ajax_hw_moderation_resolve_appeal', static function () {
    check_ajax_referer('hw_moderation_admin', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Forbidden', 'default')], 403);
    }
    $appeal_id = isset($_POST['appeal_id']) ? absint($_POST['appeal_id']) : (isset($_POST['id']) ? absint($_POST['id']) : 0);
    $decision = isset($_POST['decision']) ? sanitize_key(wp_unslash((string) $_POST['decision'])) : '';
    $admin_note = isset($_POST['admin_note']) ? sanitize_textarea_field(wp_unslash((string) $_POST['admin_note'])) : '';
    $res = hw_moderation_resolve_appeal($appeal_id, $decision, get_current_user_id(), $admin_note);
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => $res['message'] ?: __('Failed', 'default')], 400);
    }
    wp_send_json_success(['ok' => true, 'status' => (string) ($res['status'] ?? '')]);
});

/**
 * Render priority weight badge HTML for the wp-admin moderation queue.
 *
 * @param int $weight
 * @return string
 */
function hw_moderation_admin_priority_badge_html($weight) {
    $weight = max(1, (int) $weight);
    $mult = $weight >= 10 ? ($weight / 100.0) : 1.0;
    if ($weight >= 200) {
        $tier = __('High', 'default');
        $bg = '#fcf0f1';
        $fg = '#8a2424';
        $bd = '#d63638';
    } elseif ($weight >= 140) {
        $tier = __('Elevated', 'default');
        $bg = '#fcf9e8';
        $fg = '#7a5200';
        $bd = '#dba617';
    } else {
        $tier = __('Standard', 'default');
        $bg = '#f0f0f1';
        $fg = '#3c434a';
        $bd = '#c3c4c7';
    }
    $label = sprintf('%s · %.2f×', $tier, $mult);
    return sprintf(
        '<span class="hw-mod-priority-badge" title="%s" style="display:inline-block;padding:2px 8px;border-radius:10px;border:1px solid %s;background:%s;color:%s;font-weight:600;font-size:12px;white-space:nowrap;">%s</span>',
        esc_attr(sprintf('weight=%d', $weight)),
        esc_attr($bd),
        esc_attr($bg),
        esc_attr($fg),
        esc_html($label)
    );
}

/**
 * @param array<string,mixed> $row
 */
function hw_moderation_admin_preview_html(array $row) {
    $preview = [];
    if (!empty($row['preview_json'])) {
        $decoded = json_decode((string) $row['preview_json'], true);
        if (is_array($decoded)) {
            $preview = $decoded;
        }
    }
    $title = (string) ($preview['title'] ?? $row['content_ref'] ?? '');
    $excerpt = (string) ($preview['excerpt'] ?? '');
    $url = (string) ($preview['url'] ?? '');
    $thumb = (string) ($preview['thumb'] ?? '');
    ob_start();
    if ($thumb !== '') {
        echo '<div style="margin-bottom:6px"><img src="' . esc_url($thumb) . '" alt="" style="max-width:120px;max-height:90px;border-radius:6px"></div>';
    }
    if ($url !== '') {
        echo '<a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html($title !== '' ? $title : $url) . '</a>';
    } else {
        echo esc_html($title !== '' ? $title : '—');
    }
    if ($excerpt !== '') {
        echo '<div class="description" style="max-width:28rem">' . esc_html(wp_html_excerpt($excerpt, 160, '…')) . '</div>';
    }
    return (string) ob_get_clean();
}

function hw_moderation_admin_render_queue() {
    if (!current_user_can('manage_options')) {
        return;
    }
    hw_moderation_install();
    $view = isset($_GET['hw_view']) ? sanitize_key(wp_unslash((string) $_GET['hw_view'])) : 'queue'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin tab query argument.
    if (!in_array($view, ['queue', 'appeals'], true)) {
        $view = 'queue';
    }
    $source = isset($_GET['hw_source']) ? sanitize_key(wp_unslash((string) $_GET['hw_source'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin queue filter query argument.
    $ctype = isset($_GET['hw_type']) ? sanitize_key(wp_unslash((string) $_GET['hw_type'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin queue filter query argument.
    $open_queue_count = function_exists('hw_moderation_count_open') ? hw_moderation_count_open() : 0;
    $open_appeals_count = function_exists('hw_moderation_count_open_appeals') ? hw_moderation_count_open_appeals() : 0;
    $nonce = wp_create_nonce('hw_moderation_admin');
    $ajax = admin_url('admin-ajax.php');
    $base = admin_url('admin.php?page=hw-moderation');
    $appeals_url = add_query_arg('hw_view', 'appeals', $base);
    ?>
    <div class="wrap" id="hw-moderation-queue" data-ajax="<?php echo esc_url($ajax); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
        <h1><?php esc_html_e('Operator review queue', 'default'); ?></h1>

        <h2 class="nav-tab-wrapper" style="margin-bottom:14px">
            <a href="<?php echo esc_url($base); ?>" class="nav-tab<?php echo $view === 'queue' ? ' nav-tab-active' : ''; ?>">
                <?php echo esc_html(sprintf(__('Queue (%d)', 'default'), $open_queue_count)); ?>
            </a>
            <a href="<?php echo esc_url($appeals_url); ?>" class="nav-tab<?php echo $view === 'appeals' ? ' nav-tab-active' : ''; ?>">
                <?php echo esc_html(sprintf(__('Appeals (%d)', 'default'), $open_appeals_count)); ?>
            </a>
        </h2>

        <?php if ($view === 'appeals'):
            $appeals = function_exists('hw_moderation_list_appeals')
                ? hw_moderation_list_appeals(['status' => 'open', 'limit' => 80])
                : [];
            ?>
            <p class="description">
                <?php esc_html_e('Subject users of removed or banned decisions may submit one appeal. Uphold keeps the action; Overturn restores content and lifts any UGC ban. Every decision is written to the audit log.', 'default'); ?>
            </p>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th style="width:5rem"><?php esc_html_e('Appeal', 'default'); ?></th>
                        <th><?php esc_html_e('Queue Item', 'default'); ?></th>
                        <th><?php esc_html_e('Appellant', 'default'); ?></th>
                        <th><?php esc_html_e('Reason', 'default'); ?></th>
                        <th><?php esc_html_e('Admin Note', 'default'); ?></th>
                        <th><?php esc_html_e('Submitted', 'default'); ?></th>
                        <th><?php esc_html_e('Actions', 'default'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$appeals): ?>
                        <tr><td colspan="7"><?php esc_html_e('No open appeals.', 'default'); ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($appeals as $ap):
                            $aid = (int) ($ap['id'] ?? 0);
                            $qid = (int) ($ap['queue_id'] ?? 0);
                            $appellant = get_userdata((int) ($ap['user_id'] ?? 0));
                            ?>
                            <tr data-hw-appeal-id="<?php echo esc_attr((string) $aid); ?>">
                                <td>#<?php echo esc_html((string) $aid); ?></td>
                                <td>
                                    <strong>#<?php echo esc_html((string) $qid); ?></strong>
                                    <?php echo esc_html((string) ($ap['content_type'] ?? '')); ?>
                                    <div class="description"><?php echo esc_html((string) ($ap['content_ref'] ?? '')); ?></div>
                                    <?php if (!empty($ap['queue_reason'])): ?>
                                        <div class="description"><?php echo esc_html((string) $ap['queue_reason']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($appellant): ?>
                                        <a href="<?php echo esc_url(get_edit_user_link($appellant->ID)); ?>"><?php echo esc_html($appellant->display_name); ?></a>
                                        <div class="description">#<?php echo esc_html((string) $appellant->ID); ?></div>
                                    <?php else: ?>
                                        #<?php echo esc_html((string) (int) ($ap['user_id'] ?? 0)); ?>
                                    <?php endif; ?>
                                </td>
                                <td style="max-width:26rem"><?php echo esc_html((string) ($ap['reason_text'] ?? '')); ?></td>
                                <td>
                                    <input type="text" class="regular-text" data-hw-appeal-note placeholder="<?php echo esc_attr__('Optional note', 'default'); ?>" style="width:100%;max-width:16rem">
                                </td>
                                <td><?php echo esc_html((string) ($ap['created_at'] ?? '')); ?></td>
                                <td>
                                    <button type="button" class="button button-small" data-hw-appeal-act="uphold" data-appeal-id="<?php echo esc_attr((string) $aid); ?>"><?php esc_html_e('Uphold', 'default'); ?></button>
                                    <button type="button" class="button button-primary button-small" data-hw-appeal-act="overturn" data-appeal-id="<?php echo esc_attr((string) $aid); ?>"><?php esc_html_e('Overturn', 'default'); ?></button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        <?php else:
            $items = hw_moderation_list_open([
                'source' => $source,
                'content_type' => $ctype,
                'limit' => 80,
            ]);
            ?>
            <p class="description">
                <?php esc_html_e('Screening holds, pattern flags, and Commons Trust priority-weighted reports land here. Approve releases content; Remove hides it; Ban blocks the submitter from further UGC.', 'default'); ?>
            </p>

            <p>
                <a class="button<?php echo $source === '' && $ctype === '' ? ' button-primary' : ''; ?>" href="<?php echo esc_url($base); ?>"><?php esc_html_e('All open', 'default'); ?></a>
                <?php foreach (['screening' => 'Screening', 'pattern' => 'Pattern', 'user_report' => 'Reports'] as $k => $label): ?>
                    <a class="button<?php echo $source === $k ? ' button-primary' : ''; ?>" href="<?php echo esc_url(add_query_arg('hw_source', $k, $base)); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </p>
            <p>
                <?php foreach (['support' => 'Support', 'story' => 'Stories', 'chapter' => 'Chapters', 'review' => 'Reviews', 'topic' => 'Topics', 'reply' => 'Replies', 'dm' => 'DMs', 'story_art' => 'Art', 'avatar' => 'Avatar', 'banner' => 'Banner', 'cover' => 'Cover', 'calling' => 'Jobs', 'comment' => 'Comments'] as $k => $label): ?>
                    <a class="button<?php echo $ctype === $k ? ' button-primary' : ''; ?>" href="<?php echo esc_url(add_query_arg('hw_type', $k, $base)); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </p>

            <p>
                <button type="button" class="button button-primary" data-hw-mod-bulk="approve"><?php esc_html_e('Bulk approve', 'default'); ?></button>
                <button type="button" class="button" data-hw-mod-bulk="remove"><?php esc_html_e('Bulk remove', 'default'); ?></button>
                <button type="button" class="button" data-hw-mod-bulk="dismiss"><?php esc_html_e('Bulk dismiss', 'default'); ?></button>
            </p>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th style="width:2rem"><input type="checkbox" id="hw-mod-check-all"></th>
                        <th><?php esc_html_e('Priority', 'default'); ?></th>
                        <th><?php esc_html_e('Preview', 'default'); ?></th>
                        <th><?php esc_html_e('Source', 'default'); ?></th>
                        <th><?php esc_html_e('Type', 'default'); ?></th>
                        <th><?php esc_html_e('Reason', 'default'); ?></th>
                        <th><?php esc_html_e('Submitter', 'default'); ?></th>
                        <th><?php esc_html_e('When', 'default'); ?></th>
                        <th><?php esc_html_e('Actions', 'default'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$items): ?>
                        <tr><td colspan="9"><?php esc_html_e('Queue is clear.', 'default'); ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($items as $row):
                            $id = (int) ($row['id'] ?? 0);
                            $subject = get_userdata((int) ($row['subject_user_id'] ?? 0));
                            $reporter = get_userdata((int) ($row['reporter_user_id'] ?? 0));
                            $weight = (int) ($row['weight'] ?? 100);
                            ?>
                            <tr data-hw-mod-id="<?php echo esc_attr((string) $id); ?>">
                                <td><input type="checkbox" class="hw-mod-check" value="<?php echo esc_attr((string) $id); ?>"></td>
                                <td><?php echo hw_moderation_admin_priority_badge_html($weight); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
                                <td><?php echo hw_moderation_admin_preview_html($row); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
                                <td>
                                    <?php echo esc_html((string) ($row['source'] ?? '')); ?>
                                    <?php if ($reporter): ?>
                                        <div class="description"><?php echo esc_html(sprintf(/* translators: %s: name */ __('via %s', 'default'), $reporter->display_name)); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html((string) ($row['content_type'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($row['reason'] ?? '')); ?></td>
                                <td>
                                    <?php if ($subject): ?>
                                        <a href="<?php echo esc_url(get_edit_user_link($subject->ID)); ?>"><?php echo esc_html($subject->display_name); ?></a>
                                        <div class="description">#<?php echo esc_html((string) $subject->ID); ?></div>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html((string) ($row['created_at'] ?? '')); ?></td>
                                <td>
                                    <button type="button" class="button button-small" data-hw-mod-act="approve" data-id="<?php echo esc_attr((string) $id); ?>"><?php esc_html_e('Approve', 'default'); ?></button>
                                    <button type="button" class="button button-small" data-hw-mod-act="remove" data-id="<?php echo esc_attr((string) $id); ?>"><?php esc_html_e('Remove', 'default'); ?></button>
                                    <button type="button" class="button button-small" data-hw-mod-act="ban" data-id="<?php echo esc_attr((string) $id); ?>"><?php esc_html_e('Ban', 'default'); ?></button>
                                    <button type="button" class="button button-small" data-hw-mod-act="dismiss" data-id="<?php echo esc_attr((string) $id); ?>"><?php esc_html_e('Dismiss', 'default'); ?></button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <script>
    (function () {
      var root = document.getElementById('hw-moderation-queue');
      if (!root) return;
      var ajax = root.getAttribute('data-ajax');
      var nonce = root.getAttribute('data-nonce');
      function post(action, data) {
        var fd = new FormData();
        fd.append('action', action);
        fd.append('nonce', nonce);
        Object.keys(data).forEach(function (k) {
          var v = data[k];
          if (Array.isArray(v)) {
            v.forEach(function (item) { fd.append(k + '[]', item); });
          } else {
            fd.append(k, v);
          }
        });
        return fetch(ajax, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); });
      }
      var all = document.getElementById('hw-mod-check-all');
      if (all) {
        all.addEventListener('change', function () {
          root.querySelectorAll('.hw-mod-check').forEach(function (c) { c.checked = all.checked; });
        });
      }
      root.addEventListener('click', function (e) {
        var appealBtn = e.target.closest('[data-hw-appeal-act]');
        if (appealBtn) {
          var aid = appealBtn.getAttribute('data-appeal-id');
          var adecision = appealBtn.getAttribute('data-hw-appeal-act');
          var row = root.querySelector('tr[data-hw-appeal-id="' + aid + '"]');
          var noteInput = row ? row.querySelector('[data-hw-appeal-note]') : null;
          var noteVal = noteInput ? String(noteInput.value || '').trim() : '';
          appealBtn.disabled = true;
          post('hw_moderation_resolve_appeal', { appeal_id: aid, decision: adecision, admin_note: noteVal }).then(function (json) {
            if (json && json.success) {
              if (row) row.remove();
            } else {
              appealBtn.disabled = false;
              alert((json && json.data && json.data.message) || 'Failed');
            }
          }).catch(function () { appealBtn.disabled = false; });
          return;
        }
        var btn = e.target.closest('[data-hw-mod-act]');
        if (btn) {
          var id = btn.getAttribute('data-id');
          var decision = btn.getAttribute('data-hw-mod-act');
          btn.disabled = true;
          post('hw_moderation_resolve', { id: id, decision: decision }).then(function (json) {
            if (json && json.success) {
              var tr = root.querySelector('tr[data-hw-mod-id="' + id + '"]');
              if (tr) tr.remove();
            } else {
              btn.disabled = false;
              alert((json && json.data && json.data.message) || 'Failed');
            }
          }).catch(function () { btn.disabled = false; });
          return;
        }
        var bulk = e.target.closest('[data-hw-mod-bulk]');
        if (bulk) {
          var ids = [];
          root.querySelectorAll('.hw-mod-check:checked').forEach(function (c) { ids.push(c.value); });
          if (!ids.length) { alert('Select at least one item.'); return; }
          var decision = bulk.getAttribute('data-hw-mod-bulk');
          bulk.disabled = true;
          post('hw_moderation_resolve_bulk', { decision: decision, ids: ids }).then(function (json) {
            bulk.disabled = false;
            if (json && json.success) {
              ids.forEach(function (id) {
                var tr = root.querySelector('tr[data-hw-mod-id="' + id + '"]');
                if (tr) tr.remove();
              });
            } else {
              alert((json && json.data && json.data.message) || 'Bulk failed');
            }
          }).catch(function () { bulk.disabled = false; });
        }
      });
    })();
    </script>
    <?php
}
