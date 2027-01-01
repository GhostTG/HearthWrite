<?php
/**
 * Weekly Prompt — admin CPT metaboxes, queue, config.
 */
if (!defined('ABSPATH')) {
    exit;
}

add_action('add_meta_boxes', static function () {
    add_meta_box(
        'hw_arena_prompt_meta',
        __('Weekly Prompt schedule & flags', 'default'),
        'hw_arena_render_prompt_metabox',
        HW_ARENA_CPT,
        'side',
        'high'
    );
});

function hw_arena_render_prompt_metabox($post) {
    wp_nonce_field('hw_arena_prompt_meta', 'hw_arena_prompt_meta_nonce');
    $meta = hw_arena_get_prompt_meta((int) $post->ID);
    $status = $meta['status'] ?: 'draft';
    $statuses = ['draft', 'scheduled', 'active', 'closed', 'archived'];
    ?>
    <p>
        <label for="hw_prompt_status"><strong><?php esc_html_e('Status', 'default'); ?></strong></label><br>
        <select name="hw_prompt_status" id="hw_prompt_status">
            <?php foreach ($statuses as $s): ?>
                <option value="<?php echo esc_attr($s); ?>" <?php selected($status, $s); ?>><?php echo esc_html($s); ?></option>
            <?php endforeach; ?>
        </select>
    </p>
    <p>
        <label for="hw_prompt_starts_at"><strong><?php esc_html_e('Starts at', 'default'); ?></strong></label><br>
        <input type="datetime-local" class="widefat" name="hw_prompt_starts_at" id="hw_prompt_starts_at"
               value="<?php echo esc_attr(hw_arena_datetime_local_value($meta['starts_at'])); ?>">
    </p>
    <p>
        <label for="hw_prompt_ends_at"><strong><?php esc_html_e('Ends at', 'default'); ?></strong></label><br>
        <input type="datetime-local" class="widefat" name="hw_prompt_ends_at" id="hw_prompt_ends_at"
               value="<?php echo esc_attr(hw_arena_datetime_local_value($meta['ends_at'])); ?>">
    </p>
    <p>
        <label for="hw_prompt_theme"><strong><?php esc_html_e('Theme', 'default'); ?></strong></label><br>
        <input type="text" class="widefat" name="hw_prompt_theme" id="hw_prompt_theme"
               value="<?php echo esc_attr($meta['theme']); ?>">
    </p>
    <p>
        <label><input type="checkbox" name="hw_prompt_voting_enabled" value="1" <?php checked(!empty($meta['voting_enabled'])); ?>>
            <?php esc_html_e('Voting enabled', 'default'); ?></label><br>
        <label><input type="checkbox" name="hw_prompt_leaderboard_enabled" value="1" <?php checked(!empty($meta['leaderboard_enabled'])); ?>>
            <?php esc_html_e('Leaderboard enabled', 'default'); ?></label><br>
        <label><input type="checkbox" name="hw_prompt_points_enabled" value="1" <?php checked(!empty($meta['points_enabled'])); ?>>
            <?php esc_html_e('Points / XP enabled', 'default'); ?></label>
    </p>
    <p class="description">
        <?php esc_html_e('Submissions:', 'default'); ?>
        <?php echo esc_html((string) $meta['submission_count']); ?>
        · <?php esc_html_e('Votes:', 'default'); ?>
        <?php echo esc_html((string) $meta['vote_total']); ?>
    </p>
    <p>
        <button type="submit" name="hw_arena_force_activate" value="1" class="button"><?php esc_html_e('Activate now', 'default'); ?></button>
        <button type="submit" name="hw_arena_force_close" value="1" class="button"><?php esc_html_e('Close now', 'default'); ?></button>
    </p>
    <?php
}

add_action('save_post_' . HW_ARENA_CPT, static function ($post_id) {
    if (!isset($_POST['hw_arena_prompt_meta_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash((string) $_POST['hw_arena_prompt_meta_nonce'])), 'hw_arena_prompt_meta')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_others_posts')) {
        return;
    }

    $status = isset($_POST['hw_prompt_status']) ? sanitize_key(wp_unslash((string) $_POST['hw_prompt_status'])) : 'draft';
    if (!in_array($status, ['draft', 'scheduled', 'active', 'closed', 'archived'], true)) {
        $status = 'draft';
    }
    update_post_meta($post_id, 'hw_prompt_status', $status);
    update_post_meta($post_id, 'hw_prompt_starts_at', hw_arena_normalize_datetime_input(sanitize_text_field(wp_unslash((string) ($_POST['hw_prompt_starts_at'] ?? '')))));
    update_post_meta($post_id, 'hw_prompt_ends_at', hw_arena_normalize_datetime_input(sanitize_text_field(wp_unslash((string) ($_POST['hw_prompt_ends_at'] ?? '')))));
    update_post_meta($post_id, 'hw_prompt_theme', sanitize_text_field(wp_unslash((string) ($_POST['hw_prompt_theme'] ?? ''))));
    update_post_meta($post_id, 'hw_prompt_voting_enabled', empty($_POST['hw_prompt_voting_enabled']) ? 0 : 1);
    update_post_meta($post_id, 'hw_prompt_leaderboard_enabled', empty($_POST['hw_prompt_leaderboard_enabled']) ? 0 : 1);
    update_post_meta($post_id, 'hw_prompt_points_enabled', empty($_POST['hw_prompt_points_enabled']) ? 0 : 1);

    if (!empty($_POST['hw_arena_force_activate'])) {
        hw_arena_activate_prompt($post_id);
    } elseif (!empty($_POST['hw_arena_force_close'])) {
        hw_arena_close_prompt($post_id);
    } elseif ($status === 'active') {
        hw_arena_activate_prompt($post_id);
    }
    if (function_exists('hw_arena_bust_home_card_cache')) {
        hw_arena_bust_home_card_cache();
    } else {
        delete_transient('hw_arena_home_card_v5');
        delete_transient('hw_arena_home_card');
    }
});

add_filter('manage_' . HW_ARENA_CPT . '_posts_columns', static function ($cols) {
    $cols['hw_status'] = __('Status', 'default');
    $cols['hw_window'] = __('Window', 'default');
    $cols['hw_counts'] = __('Subs / Votes', 'default');
    return $cols;
});

add_action('manage_' . HW_ARENA_CPT . '_posts_custom_column', static function ($col, $post_id) {
    $meta = hw_arena_get_prompt_meta((int) $post_id);
    if ($col === 'hw_status') {
        echo esc_html($meta['status']);
    } elseif ($col === 'hw_window') {
        echo esc_html(trim($meta['starts_at'] . ' → ' . $meta['ends_at']));
    } elseif ($col === 'hw_counts') {
        echo esc_html($meta['submission_count'] . ' / ' . $meta['vote_total']);
    }
}, 10, 2);

add_action('restrict_manage_posts', static function () {
    global $typenow;
    if ($typenow !== HW_ARENA_CPT) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin list filter query param.
    $cur = isset($_GET['hw_prompt_status_filter']) ? sanitize_key(wp_unslash((string) $_GET['hw_prompt_status_filter'])) : '';
    echo '<select name="hw_prompt_status_filter"><option value="">' . esc_html__('All statuses', 'default') . '</option>';
    foreach (['draft', 'scheduled', 'active', 'closed', 'archived'] as $s) {
        printf('<option value="%s" %s>%s</option>', esc_attr($s), selected($cur, $s, false), esc_html($s));
    }
    echo '</select>';
});

add_filter('parse_query', static function ($query) {
    if (!is_admin() || !$query->is_main_query()) {
        return;
    }
    if (($query->get('post_type') ?: '') !== HW_ARENA_CPT) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin list filter query param.
    $f = isset($_GET['hw_prompt_status_filter']) ? sanitize_key(wp_unslash((string) $_GET['hw_prompt_status_filter'])) : '';
    if ($f !== '') {
        $query->set('meta_key', 'hw_prompt_status');
        $query->set('meta_value', $f);
    }
});

add_action('admin_menu', static function () {
    add_submenu_page(
        'edit.php?post_type=' . HW_ARENA_CPT,
        __('Weekly Prompt submissions', 'default'),
        __('Submissions', 'default'),
        'edit_others_posts',
        'hw-arena-submissions',
        'hw_arena_admin_render_submissions_page'
    );
    add_submenu_page(
        'edit.php?post_type=' . HW_ARENA_CPT,
        __('Weekly Prompt settings', 'default'),
        __('Settings', 'default'),
        'manage_options',
        'hw-arena-settings',
        'hw_arena_admin_render_settings_page'
    );
});

function hw_arena_admin_render_submissions_page() {
    if (!current_user_can('edit_others_posts')) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin filter query param.
    $status = isset($_GET['hw_status']) ? sanitize_key(wp_unslash((string) $_GET['hw_status'])) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin filter query param.
    $prompt_id = isset($_GET['hw_prompt_id']) ? absint($_GET['hw_prompt_id']) : 0;
    $subs = hw_arena_admin_list_submissions([
        'status' => $status,
        'prompt_id' => $prompt_id,
        'limit' => 50,
    ]);
    $reports = hw_arena_list_open_reports(40);
    $nonce = wp_create_nonce('hw_arena_nonce');
    $ajax = admin_url('admin-ajax.php');
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Weekly Prompt submissions', 'default'); ?></h1>
        <p>
            <a class="button<?php echo $status === '' ? ' button-primary' : ''; ?>" href="<?php echo esc_url(admin_url('edit.php?post_type=' . HW_ARENA_CPT . '&page=hw-arena-submissions')); ?>"><?php esc_html_e('All', 'default'); ?></a>
            <a class="button<?php echo $status === 'published' ? ' button-primary' : ''; ?>" href="<?php echo esc_url(admin_url('edit.php?post_type=' . HW_ARENA_CPT . '&page=hw-arena-submissions&hw_status=published')); ?>"><?php esc_html_e('Published', 'default'); ?></a>
            <a class="button<?php echo $status === 'hidden' ? ' button-primary' : ''; ?>" href="<?php echo esc_url(admin_url('edit.php?post_type=' . HW_ARENA_CPT . '&page=hw-arena-submissions&hw_status=hidden')); ?>"><?php esc_html_e('Hidden', 'default'); ?></a>
        </p>

        <h2><?php esc_html_e('Open reports', 'default'); ?></h2>
        <?php if (!$reports): ?>
            <p><?php esc_html_e('No open reports.', 'default'); ?></p>
        <?php else: ?>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Entry', 'default'); ?></th>
                        <th><?php esc_html_e('Reason', 'default'); ?></th>
                        <th><?php esc_html_e('Reporter', 'default'); ?></th>
                        <th><?php esc_html_e('Actions', 'default'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reports as $r):
                        $sid = (int) ($r['submission_id'] ?? 0);
                        $sub = hw_arena_get_submission($sid);
                        $reporter = get_userdata((int) ($r['reporter_user_id'] ?? 0));
                        ?>
                        <tr data-report-id="<?php echo esc_attr((string) (int) $r['id']); ?>">
                            <td>
                                <?php if ($sub): ?>
                                    <a href="<?php echo esc_url(hw_arena_entry_url($sid)); ?>" target="_blank" rel="noopener noreferrer">
                                        <?php echo esc_html((string) ($sub['title'] ?: __('Untitled', 'default'))); ?>
                                    </a>
                                    <div class="description">#<?php echo esc_html((string) $sid); ?> · <?php echo esc_html((string) ($sub['status'] ?? '')); ?></div>
                                <?php else: ?>
                                    #<?php echo esc_html((string) $sid); ?>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html((string) ($r['reason'] ?? '')); ?></td>
                            <td><?php echo esc_html($reporter ? $reporter->display_name : '—'); ?></td>
                            <td>
                                <button type="button" class="button button-small" data-hw-arena-admin-mod data-op="hide" data-submission-id="<?php echo esc_attr((string) $sid); ?>" data-report-id="<?php echo esc_attr((string) (int) $r['id']); ?>"><?php esc_html_e('Hide + resolve', 'default'); ?></button>
                                <button type="button" class="button button-small" data-hw-arena-admin-mod data-op="dismiss_report" data-report-id="<?php echo esc_attr((string) (int) $r['id']); ?>"><?php esc_html_e('Dismiss', 'default'); ?></button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h2 style="margin-top:2rem;"><?php esc_html_e('Submissions', 'default'); ?></h2>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Title', 'default'); ?></th>
                    <th><?php esc_html_e('Author', 'default'); ?></th>
                    <th><?php esc_html_e('Status', 'default'); ?></th>
                    <th><?php esc_html_e('Votes', 'default'); ?></th>
                    <th><?php esc_html_e('Actions', 'default'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$subs): ?>
                    <tr><td colspan="5"><?php esc_html_e('No submissions.', 'default'); ?></td></tr>
                <?php else: ?>
                    <?php foreach ($subs as $sub):
                        $sid = (int) ($sub['id'] ?? 0);
                        $author = get_userdata((int) ($sub['user_id'] ?? 0));
                        $st = (string) ($sub['status'] ?? '');
                        ?>
                        <tr>
                            <td>
                                <a href="<?php echo esc_url(hw_arena_entry_url($sid)); ?>" target="_blank" rel="noopener noreferrer">
                                    <?php echo esc_html((string) ($sub['title'] ?: __('Untitled', 'default'))); ?>
                                </a>
                            </td>
                            <td><?php echo esc_html($author ? $author->display_name : '—'); ?></td>
                            <td><?php echo esc_html($st); ?><?php echo !empty($sub['featured']) ? ' · ' . esc_html__('featured', 'default') : ''; ?></td>
                            <td><?php echo esc_html((string) (int) ($sub['vote_count'] ?? 0)); ?></td>
                            <td>
                                <?php if ($st === 'published'): ?>
                                    <button type="button" class="button button-small" data-hw-arena-admin-mod data-op="hide" data-submission-id="<?php echo esc_attr((string) $sid); ?>"><?php esc_html_e('Hide', 'default'); ?></button>
                                    <?php if (empty($sub['featured'])): ?>
                                        <button type="button" class="button button-small" data-hw-arena-admin-mod data-op="feature" data-submission-id="<?php echo esc_attr((string) $sid); ?>"><?php esc_html_e('Feature', 'default'); ?></button>
                                    <?php else: ?>
                                        <button type="button" class="button button-small" data-hw-arena-admin-mod data-op="unfeature" data-submission-id="<?php echo esc_attr((string) $sid); ?>"><?php esc_html_e('Unfeature', 'default'); ?></button>
                                    <?php endif; ?>
                                <?php elseif ($st === 'hidden'): ?>
                                    <button type="button" class="button button-small" data-hw-arena-admin-mod data-op="unhide" data-submission-id="<?php echo esc_attr((string) $sid); ?>"><?php esc_html_e('Restore', 'default'); ?></button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <script>
    (function () {
      var ajaxUrl = <?php echo wp_json_encode($ajax); ?>;
      var nonce = <?php echo wp_json_encode($nonce); ?>;
      document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-hw-arena-admin-mod]');
        if (!btn) return;
        e.preventDefault();
        btn.disabled = true;
        var body = new FormData();
        body.append('action', 'hw_arena_admin_mod');
        body.append('nonce', nonce);
        body.append('op', btn.getAttribute('data-op') || '');
        body.append('submission_id', btn.getAttribute('data-submission-id') || '0');
        body.append('report_id', btn.getAttribute('data-report-id') || '0');
        fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
          .then(function (r) { return r.json(); })
          .then(function (json) {
            if (json && json.success) {
              window.location.reload();
            } else {
              alert((json && json.data && json.data.message) || 'Failed');
              btn.disabled = false;
            }
          })
          .catch(function () {
            alert('Failed');
            btn.disabled = false;
          });
      });
    })();
    </script>
    <?php
}

function hw_arena_admin_render_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $cfg = hw_arena_config();
    $saved = false;
    if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hw_arena_settings_nonce'])
        && wp_verify_nonce(sanitize_text_field(wp_unslash((string) $_POST['hw_arena_settings_nonce'])), 'hw_arena_settings')) {
        $next = [
            'xp_submit' => absint($_POST['xp_submit'] ?? $cfg['xp_submit']),
            'xp_vote_cast' => absint($_POST['xp_vote_cast'] ?? $cfg['xp_vote_cast']),
            'xp_votes_received_batch' => absint($_POST['xp_votes_received_batch'] ?? $cfg['xp_votes_received_batch']),
            'votes_received_batch_size' => max(1, absint($_POST['votes_received_batch_size'] ?? $cfg['votes_received_batch_size'])),
            'xp_top10' => absint($_POST['xp_top10'] ?? $cfg['xp_top10']),
            'xp_top3' => absint($_POST['xp_top3'] ?? $cfg['xp_top3']),
            'xp_first' => absint($_POST['xp_first'] ?? $cfg['xp_first']),
            'xp_streak_bonus' => absint($_POST['xp_streak_bonus'] ?? $cfg['xp_streak_bonus']),
            'min_words' => max(1, absint($_POST['min_words'] ?? $cfg['min_words'])),
            'max_words' => max(1, absint($_POST['max_words'] ?? $cfg['max_words'])),
            'max_title' => max(20, absint($_POST['max_title'] ?? $cfg['max_title'])),
            'edit_grace_minutes' => absint($_POST['edit_grace_minutes'] ?? $cfg['edit_grace_minutes']),
            'votes_per_user_per_prompt' => absint($_POST['votes_per_user_per_prompt'] ?? $cfg['votes_per_user_per_prompt']),
            'require_published_to_vote' => empty($_POST['require_published_to_vote']) ? 0 : 1,
            'vote_while_active_only' => empty($_POST['vote_while_active_only']) ? 0 : 1,
            'archive_after_days' => max(7, absint($_POST['archive_after_days'] ?? $cfg['archive_after_days'])),
            'homepage_card_ttl' => max(60, absint($_POST['homepage_card_ttl'] ?? $cfg['homepage_card_ttl'])),
            'leaderboard_active_ttl' => max(30, absint($_POST['leaderboard_active_ttl'] ?? $cfg['leaderboard_active_ttl'])),
        ];
        update_option('hw_arena_config', $next, false);
        $cfg = hw_arena_config();
        $saved = true;
    }
    $fields = [
        'min_words' => __('Min words', 'default'),
        'max_words' => __('Max words', 'default'),
        'edit_grace_minutes' => __('Typo edit grace window (minutes)', 'default'),
        'votes_per_user_per_prompt' => __('Votes per user per prompt (0 = unlimited)', 'default'),
        'archive_after_days' => __('Archive closed prompts after (days)', 'default'),
        'xp_submit' => __('XP: submit', 'default'),
        'xp_vote_cast' => __('XP: vote cast', 'default'),
        'xp_votes_received_batch' => __('XP: votes received batch', 'default'),
        'votes_received_batch_size' => __('Votes per batch', 'default'),
        'xp_first' => __('XP: 1st place', 'default'),
        'xp_top3' => __('XP: top 3', 'default'),
        'xp_top10' => __('XP: top 10', 'default'),
        'xp_streak_bonus' => __('XP: streak milestone', 'default'),
        'homepage_card_ttl' => __('Homepage card TTL (seconds)', 'default'),
        'leaderboard_active_ttl' => __('Leaderboard TTL (seconds)', 'default'),
    ];
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Weekly Prompt settings', 'default'); ?></h1>
        <?php if ($saved): ?>
            <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Saved.', 'default'); ?></p></div>
        <?php endif; ?>
        <form method="post">
            <?php wp_nonce_field('hw_arena_settings', 'hw_arena_settings_nonce'); ?>
            <table class="form-table" role="presentation">
                <?php foreach ($fields as $key => $label): ?>
                    <tr>
                        <th scope="row"><label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
                        <td><input name="<?php echo esc_attr($key); ?>" id="<?php echo esc_attr($key); ?>" type="number" class="regular-text" value="<?php echo esc_attr((string) (int) ($cfg[$key] ?? 0)); ?>"></td>
                    </tr>
                <?php endforeach; ?>
                <tr>
                    <th scope="row"><?php esc_html_e('Gates', 'default'); ?></th>
                    <td>
                        <label><input type="checkbox" name="vote_while_active_only" value="1" <?php checked(!empty($cfg['vote_while_active_only'])); ?>> <?php esc_html_e('Vote only while prompt is active', 'default'); ?></label><br>
                        <label><input type="checkbox" name="require_published_to_vote" value="1" <?php checked(!empty($cfg['require_published_to_vote'])); ?>> <?php esc_html_e('Require published entry before voting', 'default'); ?></label>
                    </td>
                </tr>
            </table>
            <?php submit_button(__('Save settings', 'default')); ?>
        </form>
        <p class="description"><?php echo esc_html(sprintf(__('DB version: %s', 'default'), HW_ARENA_DB_VERSION)); ?></p>
    </div>
    <?php
}

if (!function_exists('hw_arena_list_open_reports')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_arena_list_open_reports($limit = 50) {
        global $wpdb;
        if (!function_exists('hw_table_name')) {
            return [];
        }
        $t = hw_table_name('hw_prompt_reports');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return [];
        }
        $limit = max(1, min(100, (int) $limit));
        $rows = $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM %i WHERE status = 'open' ORDER BY created_at DESC LIMIT %d", $t, $limit),
            ARRAY_A
        );
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_arena_admin_list_submissions')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_arena_admin_list_submissions($args = []) {
        global $wpdb;
        if (!function_exists('hw_table_name')) {
            return [];
        }
        $t = hw_table_name('hw_prompt_submissions');
        $status = sanitize_key((string) ($args['status'] ?? ''));
        $prompt_id = (int) ($args['prompt_id'] ?? 0);
        $limit = max(1, min(100, (int) ($args['limit'] ?? 40)));
        $where = ['1=1'];
        $params = [];
        if ($status !== '' && in_array($status, ['draft', 'published', 'hidden', 'withdrawn'], true)) {
            $where[] = 'status=%s';
            $params[] = $status;
        } else {
            $where[] = "status IN ('published','hidden')";
        }
        if ($prompt_id > 0) {
            $where[] = 'prompt_id=%d';
            $params[] = $prompt_id;
        }
        $sql = 'SELECT * FROM ' . $t . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY updated_at DESC, id DESC LIMIT %d';
        $params[] = $limit;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_arena_normalize_datetime_input')) {
    function hw_arena_normalize_datetime_input($raw) {
        $raw = trim(str_replace('T', ' ', (string) $raw));
        if ($raw === '') {
            return '';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $raw)) {
            $raw .= ':00';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $raw)) {
            return $raw;
        }
        $ts = strtotime($raw);
        return $ts ? wp_date('Y-m-d H:i:s', $ts) : '';
    }
}

if (!function_exists('hw_arena_datetime_local_value')) {
    function hw_arena_datetime_local_value($mysql) {
        $mysql = trim((string) $mysql);
        if ($mysql === '') {
            return '';
        }
        $ts = strtotime($mysql);
        return $ts ? date_i18n('Y-m-d\TH:i', $ts) : '';
    }
}
