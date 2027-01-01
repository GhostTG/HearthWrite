<?php
/**
 * Platform suggestions API, paginated SQL queries, notifications, duplicate merge,
 * and staff inline controls.
 * Loaded by HearthWriteSuggestions.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_suggestions_collect_notification_recipients')) {
    /**
     * Collect deduplicated user IDs of the submitter and all upvoters for a suggestion.
     *
     * @param int $topic_id
     * @param int $submitter_id
     * @return list<int>
     */
    function hw_suggestions_collect_notification_recipients($topic_id, $submitter_id = 0) {
        $topic_id = absint($topic_id);
        $ids = [];
        if (absint($submitter_id) > 0) {
            $ids[] = absint($submitter_id);
        }
        if ($topic_id > 0 && function_exists('hw_community_table')) {
            global $wpdb;
            $votes_t = hw_community_table('hw_community_votes');
            $votes_ok = function_exists('hw_table_exists')
                ? (bool) hw_table_exists($votes_t)
                : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $votes_t)) === $votes_t);
            if ($votes_ok) {
                $voters = $wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT user_id FROM %i WHERE target_type='topic' AND target_id=%d AND vote=1 AND user_id > 0 LIMIT 2000",
                    $votes_t,
                    $topic_id
                ));
                foreach ($voters ?: [] as $uid) {
                    $uid = absint($uid);
                    if ($uid > 0) {
                        $ids[] = $uid;
                    }
                }
            }
        }
        return array_values(array_unique($ids));
    }
}

if (!function_exists('hw_suggestions_notify_status_change')) {
    /**
     * Notify submitter + all upvoters when a suggestion enters planned, in_progress, or shipped.
     *
     * @param int    $topic_id
     * @param string $new_status
     * @param string $staff_note
     * @return int Number of notifications inserted.
     */
    function hw_suggestions_notify_status_change($topic_id, $new_status, $staff_note = '') {
        if (!function_exists('hw_notifications_insert') || !function_exists('hw_community_get_topic')) {
            return 0;
        }
        $topic_id = absint($topic_id);
        $new_status = hw_suggestions_normalize_roadmap_status($new_status, false);
        if ($topic_id <= 0 || !in_array($new_status, hw_suggestions_notifiable_statuses(), true)) {
            return 0;
        }
        $topic = hw_community_get_topic($topic_id);
        if (!$topic || (string) ($topic['scope_type'] ?? '') !== HW_SUGGESTIONS_SCOPE_TYPE) {
            return 0;
        }
        $recipients = hw_suggestions_collect_notification_recipients(
            $topic_id,
            (int) ($topic['author_user_id'] ?? 0)
        );
        if (!$recipients) {
            return 0;
        }
        $statuses = hw_suggestions_roadmap_statuses();
        $status_label = (string) ($statuses[$new_status] ?? $new_status);
        $topic_title = trim((string) ($topic['title'] ?? sprintf(__('Suggestion #%d', 'default'), $topic_id)));
        $url = hw_suggestions_topic_url($topic_id);
        $note_excerpt = trim($staff_note) !== ''
            ? wp_html_excerpt(wp_strip_all_tags($staff_note), 140, '…')
            : __('Suggestions roadmap update', 'default');

        $sent = 0;
        foreach ($recipients as $uid) {
            $inserted = hw_notifications_insert(
                'user_' . $uid,
                'suggestion_status',
                0,
                0,
                [
                    'url' => $url,
                    'title' => sprintf(
                        /* translators: 1: roadmap status label (e.g. Planned), 2: suggestion title */
                        __('Suggestion %1$s: “%2$s”', 'default'),
                        $status_label,
                        $topic_title
                    ),
                    'story_title' => $note_excerpt,
                    'topic_id' => $topic_id,
                    'roadmap_status' => $new_status,
                    'roadmap_label' => $status_label,
                ]
            );
            if ($inserted > 0) {
                $sent++;
            }
        }
        return $sent;
    }
}

if (!function_exists('hw_suggestions_merge_topic')) {
    /**
     * Merge a duplicate suggestion into an existing target suggestion:
     * transfers unique upvotes to target, recounts target score, marks source as merged.
     *
     * @param int    $source_id
     * @param int    $target_id
     * @param string $staff_note
     * @return array<string,mixed>|WP_Error
     */
    function hw_suggestions_merge_topic($source_id, $target_id, $staff_note = '') {
        if (!hw_suggestions_can_manage()) {
            return new WP_Error('forbidden', __('Forbidden', 'default'), ['status' => 403]);
        }
        $source_id = absint($source_id);
        $target_id = absint($target_id);
        if ($source_id <= 0 || $target_id <= 0 || $source_id === $target_id) {
            return new WP_Error('invalid_merge', __('Choose a different target suggestion ID to merge into.', 'default'), ['status' => 400]);
        }
        if (!function_exists('hw_community_get_topic') || !function_exists('hw_community_table')) {
            return new WP_Error('unavailable', __('Community board is unavailable.', 'default'), ['status' => 500]);
        }
        $source = hw_community_get_topic($source_id);
        $target = hw_community_get_topic($target_id);
        if (!$source || (string) ($source['scope_type'] ?? '') !== HW_SUGGESTIONS_SCOPE_TYPE) {
            return new WP_Error('missing_source', __('Source suggestion not found.', 'default'), ['status' => 404]);
        }
        if (!$target || (string) ($target['scope_type'] ?? '') !== HW_SUGGESTIONS_SCOPE_TYPE) {
            return new WP_Error('missing_target', __('Target suggestion not found.', 'default'), ['status' => 404]);
        }
        $source_meta = hw_suggestions_get_meta($source_id);
        if ((string) ($source_meta['roadmap_status'] ?? '') === 'merged') {
            return new WP_Error(
                'source_merged',
                __('This suggestion has already been merged.', 'default'),
                ['status' => 400]
            );
        }
        $target_meta = hw_suggestions_get_meta($target_id);
        if ((string) ($target_meta['roadmap_status'] ?? '') === 'merged' && absint($target_meta['merged_into_id'] ?? 0) > 0) {
            return new WP_Error(
                'target_merged',
                sprintf(
                    /* translators: %d: canonical target suggestion ID */
                    __('That target was already merged into #%d. Merge into the canonical suggestion instead.', 'default'),
                    absint($target_meta['merged_into_id'])
                ),
                ['status' => 400]
            );
        }

        global $wpdb;
        $votes_t = hw_community_table('hw_community_votes');
        $transferred = 0;
        $votes_ok = function_exists('hw_table_exists')
            ? (bool) hw_table_exists($votes_t)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $votes_t)) === $votes_t);
        if ($votes_ok) {
            $now = current_time('mysql');
            $res = $wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO %i (target_type, target_id, user_id, vote, created_at, updated_at)
                 SELECT 'topic', %d, user_id, 1, created_at, %s
                 FROM %i
                 WHERE target_type = 'topic' AND target_id = %d AND vote = 1",
                $votes_t,
                $target_id,
                $now,
                $votes_t,
                $source_id
            ));
            if (is_int($res) && $res > 0) {
                $transferred = $res;
            }
        }
        if (function_exists('hw_community_recount_votes')) {
            hw_community_recount_votes('topic', $target_id);
        }

        $note = trim(sanitize_textarea_field((string) $staff_note));
        if ($note === '') {
            $note = sprintf(
                /* translators: 1: target suggestion ID, 2: target suggestion title */
                __('Merged into #%1$d — %2$s', 'default'),
                $target_id,
                (string) ($target['title'] ?? '')
            );
        }

        hw_suggestions_set_roadmap_status($source_id, 'merged', $note, [
            'merged_into_id' => $target_id,
            'skip_notify' => true,
        ]);

        $target_fresh = hw_community_get_topic($target_id);
        return [
            'source_id' => $source_id,
            'target_id' => $target_id,
            'target_title' => (string) ($target['title'] ?? ''),
            'target_url' => hw_suggestions_topic_url($target_id),
            'target_score' => (int) ($target_fresh['score'] ?? ($target['score'] ?? 0)),
            'transferred_votes' => $transferred,
            'roadmap_status' => 'merged',
            'roadmap_label' => (string) (hw_suggestions_roadmap_statuses()['merged'] ?? __('Merged', 'default')),
            'staff_note' => $note,
        ];
    }
}

if (!function_exists('hw_suggestions_query_topics')) {
    /**
     * Paginated, server-searchable query for Suggestions (no 40-item ceiling).
     *
     * @param array<string,mixed> $args
     * @return array{items:list<array<string,mixed>>,total:int,page:int,per_page:int,total_pages:int,has_more:bool}
     */
    function hw_suggestions_query_topics(array $args = []) {
        $page = max(1, absint($args['page'] ?? 1));
        $per_page = max(1, min(50, absint($args['per_page'] ?? 20)));
        $search = substr(trim(sanitize_text_field((string) ($args['search'] ?? ''))), 0, 120);
        $category = hw_suggestions_sanitize_category((string) ($args['category'] ?? ''));
        $raw_status = sanitize_key((string) ($args['status'] ?? ''));
        if ($raw_status === 'open') {
            $raw_status = 'under_review';
        }
        $status = $raw_status !== '' ? hw_suggestions_normalize_roadmap_status($raw_status, false) : '';
        $sort_raw = sanitize_key((string) ($args['sort'] ?? 'top'));
        $sort = in_array($sort_raw, ['top', 'new', 'discussed'], true) ? $sort_raw : 'top';
        $exclude_merged = !empty($args['exclude_merged']);
        $exclude_id = absint($args['exclude_id'] ?? 0);

        $empty = [
            'items' => [],
            'total' => 0,
            'page' => $page,
            'per_page' => $per_page,
            'total_pages' => 0,
            'has_more' => false,
        ];

        global $wpdb;
        if (!function_exists('hw_community_table')) {
            return $empty;
        }
        $t = hw_community_table('hw_community_topics');
        $t_ok = function_exists('hw_table_exists')
            ? (bool) hw_table_exists($t)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t);
        if (!$t_ok) {
            return $empty;
        }

        $has_meta = hw_suggestions_meta_table_exists();
        if (!$has_meta && ($status !== '' || $exclude_merged)) {
            $has_meta = hw_suggestions_ensure_meta_table();
        }
        $meta_t = hw_suggestions_meta_table();

        $viewer = get_current_user_id();
        $can_mod = hw_suggestions_can_manage($viewer);

        $joins = " LEFT JOIN {$wpdb->users} u ON u.ID = t.author_user_id";
        $join_params = [];
        if ($has_meta) {
            $joins .= ' LEFT JOIN %i sm ON sm.topic_id = t.id';
            $join_params[] = $meta_t;
        }

        $where = 't.scope_type = %s AND t.scope_id = 0';
        $where_params = [HW_SUGGESTIONS_SCOPE_TYPE];

        if ($category !== '') {
            $where .= ' AND t.tag = %s';
            $where_params[] = $category;
        }
        if ($exclude_id > 0) {
            $where .= ' AND t.id <> %d';
            $where_params[] = $exclude_id;
        }
        if ($status !== '' && $has_meta) {
            if ($status === 'under_review') {
                $where .= " AND (sm.roadmap_status IS NULL OR sm.roadmap_status = '' OR sm.roadmap_status = 'under_review')";
            } else {
                $where .= ' AND sm.roadmap_status = %s';
                $where_params[] = $status;
            }
        } elseif ($exclude_merged && $has_meta) {
            $where .= " AND (sm.roadmap_status IS NULL OR sm.roadmap_status <> 'merged')";
        }
        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where .= ' AND (t.title LIKE %s OR t.body LIKE %s OR t.tag LIKE %s OR u.display_name LIKE %s)';
            $where_params[] = $like;
            $where_params[] = $like;
            $where_params[] = $like;
            $where_params[] = $like;
        }
        if (!$can_mod) {
            if ($viewer > 0) {
                $where .= " AND (t.status = 'visible' OR t.status = '' OR t.status IS NULL OR t.author_user_id = %d)";
                $where_params[] = $viewer;
            } else {
                $where .= " AND (t.status = 'visible' OR t.status = '' OR t.status IS NULL)";
            }
        }

        $count_params = array_merge([$t], $join_params, $where_params);
        $count_sql = "SELECT COUNT(*) FROM %i t{$joins} WHERE {$where}";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- static clauses with prepared params.
        $total = (int) $wpdb->get_var($wpdb->prepare($count_sql, ...$count_params));
        $total_pages = $total > 0 ? (int) ceil($total / $per_page) : 0;
        if ($total_pages > 0 && $page > $total_pages) {
            $page = $total_pages;
        }
        $offset = ($page - 1) * $per_page;

        if ($sort === 'new') {
            $order = 't.created_at DESC, t.id DESC';
        } elseif ($sort === 'discussed') {
            $order = 't.reply_count DESC, t.score DESC, t.id DESC';
        } else {
            $order = 't.score DESC, t.last_activity_at DESC, t.id DESC';
        }

        $select_params = array_merge([$t], $join_params, $where_params, [$per_page, $offset]);
        $select_sql = "SELECT t.*, u.display_name AS author_display_name FROM %i t{$joins} WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- static clauses with prepared params.
        $rows = $wpdb->get_results($wpdb->prepare($select_sql, ...$select_params), ARRAY_A) ?: [];

        $topic_ids = array_map(static function ($r) {
            return absint($r['id'] ?? 0);
        }, $rows);
        $meta_map = hw_suggestions_get_meta_batch($topic_ids);

        $viewer_votes = [];
        if ($viewer > 0 && $topic_ids) {
            $votes_t = hw_community_table('hw_community_votes');
            $votes_ok = function_exists('hw_table_exists')
                ? (bool) hw_table_exists($votes_t)
                : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $votes_t)) === $votes_t);
            if ($votes_ok) {
                $ph = implode(',', array_fill(0, count($topic_ids), '%d'));
                $vparams = array_merge([$votes_t, $viewer], $topic_ids);
                // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- integer placeholders bound via $vparams.
                $vrows = $wpdb->get_results(
                    $wpdb->prepare("SELECT target_id, vote FROM %i WHERE target_type='topic' AND user_id=%d AND target_id IN ({$ph})", ...$vparams),
                    ARRAY_A
                );
                // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
                foreach ($vrows ?: [] as $vr) {
                    $viewer_votes[absint($vr['target_id'] ?? 0)] = (int) ($vr['vote'] ?? 0);
                }
            }
        }

        $merged_targets = [];
        $target_ids = [];
        foreach ($meta_map as $m) {
            $mid = absint($m['merged_into_id'] ?? 0);
            if ($mid > 0) {
                $target_ids[] = $mid;
            }
        }
        $target_ids = array_values(array_unique($target_ids));
        if ($target_ids) {
            $ph = implode(',', array_fill(0, count($target_ids), '%d'));
            $tparams = array_merge([$t], $target_ids);
            // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- integer placeholders bound via $tparams.
            $trows = $wpdb->get_results(
                $wpdb->prepare("SELECT id, title FROM %i WHERE id IN ({$ph})", ...$tparams),
                ARRAY_A
            );
            // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            foreach ($trows ?: [] as $tr) {
                $merged_targets[absint($tr['id'] ?? 0)] = (string) ($tr['title'] ?? '');
            }
        }

        $statuses = hw_suggestions_roadmap_statuses();
        $catalog = hw_suggestions_category_catalog();
        $out = [];
        foreach ($rows as $row) {
            $tid = (int) $row['id'];
            $uid = (int) ($row['author_user_id'] ?? 0);
            $row_tag = hw_suggestions_sanitize_category((string) ($row['tag'] ?? ''));
            if ($row_tag === '') {
                $row_tag = 'general';
            }
            $meta = $meta_map[$tid] ?? hw_suggestions_default_meta($tid);
            $roadmap_status = (string) ($meta['roadmap_status'] ?? 'under_review');
            $merged_into_id = absint($meta['merged_into_id'] ?? 0);
            $author_name = trim((string) ($row['author_display_name'] ?? ''));
            if ($author_name === '' && $uid > 0) {
                $author_name = (string) get_the_author_meta('display_name', $uid);
            }
            if ($author_name === '') {
                $author_name = __('Reader', 'default');
            }
            $author_url = $uid > 0
                ? (function_exists('hw_profile_url_for_user') ? hw_profile_url_for_user($uid) : get_author_posts_url($uid))
                : '';
            $body_text = (string) ($row['body'] ?? '');
            $preview = wp_html_excerpt(wp_strip_all_tags($body_text), 180, '…');
            $can_modify = function_exists('hw_community_can_author_modify_topic')
                ? hw_community_can_author_modify_topic($row, $viewer)
                : ($viewer > 0 && $uid === $viewer && (int) ($row['reply_count'] ?? 0) === 0);

            $out[] = [
                'id' => $tid,
                'title' => (string) $row['title'],
                'body' => $body_text,
                'preview' => $preview,
                'url' => hw_suggestions_topic_url($tid),
                'reply_count' => (int) $row['reply_count'],
                'up_count' => (int) ($row['up_count'] ?? 0),
                'down_count' => (int) ($row['down_count'] ?? 0),
                'score' => (int) ($row['score'] ?? 0),
                'viewer_vote' => (int) ($viewer_votes[$tid] ?? 0),
                'status' => (string) ($row['status'] ?? 'visible'),
                'roadmap_status' => $roadmap_status,
                'roadmap_label' => (string) ($statuses[$roadmap_status] ?? ''),
                'staff_note' => (string) ($meta['staff_note'] ?? ''),
                'staff_author_name' => (string) ($meta['staff_author_name'] ?? ''),
                'staff_updated_at' => (string) ($meta['staff_updated_at'] ?? ''),
                'merged_into_id' => $merged_into_id,
                'merged_into_title' => $merged_into_id > 0 ? (string) ($merged_targets[$merged_into_id] ?? '') : '',
                'merged_into_url' => $merged_into_id > 0 ? hw_suggestions_topic_url($merged_into_id) : '',
                'tag' => $row_tag,
                'tag_label' => hw_suggestions_category_label($row_tag) ?: (string) ($catalog[$row_tag] ?? $row_tag),
                'author_user_id' => $uid,
                'author_name' => $author_name,
                'author_url' => (string) $author_url,
                'author_rep' => 0,
                'dedication_label' => '',
                'dedication_tier' => '',
                'dedication_value' => null,
                'created_at' => (string) $row['created_at'],
                'created_ts' => !empty($row['created_at']) ? (int) strtotime((string) $row['created_at']) : 0,
                'last_activity_at' => (string) $row['last_activity_at'],
                'created_relative' => hw_suggestions_relative_time((string) $row['created_at']),
                'can_edit' => $can_modify,
                'can_delete' => $can_modify,
            ];
        }

        return [
            'items' => $out,
            'total' => $total,
            'page' => $page,
            'per_page' => $per_page,
            'total_pages' => $total_pages,
            'has_more' => $page < $total_pages,
        ];
    }
}

if (!function_exists('hw_suggestions_list_topics')) {
    /**
     * Backwards-compatible wrapper around hw_suggestions_query_topics().
     *
     * @return list<array<string,mixed>>
     */
    function hw_suggestions_list_topics($sort = 'top', $category = '', $limit = 20, $page = 1) {
        $res = hw_suggestions_query_topics([
            'sort' => $sort,
            'category' => $category,
            'per_page' => max(1, min(50, (int) $limit)),
            'page' => max(1, (int) $page),
        ]);
        return $res['items'];
    }
}

if (!function_exists('hw_suggestions_count_topics')) {
    function hw_suggestions_count_topics($category = '') {
        global $wpdb;
        $t = hw_community_table('hw_community_topics');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return 0;
        }
        $category = hw_suggestions_sanitize_category($category);
        $viewer = get_current_user_id();
        $can_mod = hw_suggestions_can_manage($viewer);
        $where = 'scope_type=%s AND scope_id=0';
        $params = [HW_SUGGESTIONS_SCOPE_TYPE];
        if ($category !== '') {
            $where .= ' AND tag=%s';
            $params[] = $category;
        }
        if (!$can_mod) {
            if ($viewer > 0) {
                $where .= " AND (status='visible' OR status='' OR status IS NULL OR author_user_id=%d)";
                $params[] = $viewer;
            } else {
                $where .= " AND (status='visible' OR status='' OR status IS NULL)";
            }
        }
        $params = array_merge([$t], $params);
        $sql = "SELECT COUNT(*) FROM %i WHERE {$where}";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- dynamic WHERE built from static clauses; all values bound via $params.
        return (int) $wpdb->get_var($wpdb->prepare($sql, ...$params));
    }
}

if (!function_exists('hw_suggestions_register_rest_routes')) {
    function hw_suggestions_register_rest_routes() {
        register_rest_route('hw/v1', '/suggestions', [
            'methods' => 'GET',
            'permission_callback' => '__return_true',
            'args' => [
                'page' => ['type' => 'integer', 'default' => 1],
                'per_page' => ['type' => 'integer', 'default' => 20],
                'search' => ['type' => 'string', 'default' => ''],
                'category' => ['type' => 'string', 'default' => ''],
                'status' => ['type' => 'string', 'default' => ''],
                'sort' => ['type' => 'string', 'default' => 'top'],
                'exclude_merged' => ['type' => 'boolean', 'default' => false],
                'exclude_id' => ['type' => 'integer', 'default' => 0],
            ],
            'callback' => static function (WP_REST_Request $req) {
                if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('suggestions_rest_list', 120, 60)) {
                    return new WP_Error('rate_limited', __('Too many requests; try again shortly.', 'default'), ['status' => 429]);
                }
                $data = hw_suggestions_query_topics([
                    'page' => absint($req->get_param('page')),
                    'per_page' => absint($req->get_param('per_page')),
                    'search' => (string) $req->get_param('search'),
                    'category' => (string) $req->get_param('category'),
                    'status' => (string) $req->get_param('status'),
                    'sort' => (string) $req->get_param('sort'),
                    'exclude_merged' => (bool) $req->get_param('exclude_merged'),
                    'exclude_id' => absint($req->get_param('exclude_id')),
                ]);
                $data['can_manage'] = hw_suggestions_can_manage();
                $data['roadmap_statuses'] = hw_suggestions_roadmap_statuses();
                $data['categories'] = hw_suggestions_category_catalog();
                $resp = rest_ensure_response($data);
                if (get_current_user_id() > 0 && $resp instanceof WP_REST_Response) {
                    $resp->header('Cache-Control', 'private, no-store');
                }
                return $resp;
            },
        ]);
    }
}
add_action('rest_api_init', 'hw_suggestions_register_rest_routes');

if (!function_exists('hw_suggestions_render_staff_controls')) {
    /**
     * Inline Staff Status, Official Response & Merge into #ID controls for editors/admins.
     *
     * @param int                 $topic_id
     * @param array<string,mixed> $meta
     * @param bool                $compact True inside board list cards (<details>); false on thread page.
     * @return string
     */
    function hw_suggestions_render_staff_controls($topic_id, array $meta, $compact = false) {
        if (!function_exists('hw_suggestions_can_manage') || !hw_suggestions_can_manage()) {
            return '';
        }
        $topic_id = absint($topic_id);
        $statuses = function_exists('hw_suggestions_roadmap_statuses') ? hw_suggestions_roadmap_statuses() : [];
        $current_status = (string) ($meta['roadmap_status'] ?? 'under_review');
        $staff_note = (string) ($meta['staff_note'] ?? '');
        $merged_into = absint($meta['merged_into_id'] ?? 0);
        ob_start();
        if ($compact) : ?>
            <details class="hw-suggestions__staff-drawer" data-hw-sug-staff-box data-topic-id="<?php echo esc_attr((string) $topic_id); ?>">
                <summary class="hw-suggestions__staff-trigger"><?php esc_html_e('Staff status', 'default'); ?></summary>
                <div class="hw-suggestions__staff-body">
        <?php else : ?>
            <section class="hw-suggestions__staff-panel" data-hw-sug-staff-box data-topic-id="<?php echo esc_attr((string) $topic_id); ?>" aria-label="<?php esc_attr_e('Staff roadmap controls', 'default'); ?>">
                <header class="hw-suggestions__staff-head">
                    <h3><?php esc_html_e('Staff status & official response', 'default'); ?></h3>
                    <span class="hw-suggestions__staff-id">#<?php echo esc_html((string) $topic_id); ?></span>
                </header>
                <div class="hw-suggestions__staff-body">
        <?php endif; ?>
                    <form class="hw-suggestions__staff-form" data-hw-sug-staff-form data-topic-id="<?php echo esc_attr((string) $topic_id); ?>">
                        <label class="hw-suggestions__staff-field">
                            <span><?php esc_html_e('Roadmap status', 'default'); ?></span>
                            <select name="roadmap_status">
                                <?php foreach ($statuses as $slug => $label) : ?>
                                    <option value="<?php echo esc_attr($slug); ?>"<?php selected($current_status, $slug); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="hw-suggestions__staff-field">
                            <span><?php esc_html_e('Official staff response', 'default'); ?></span>
                            <textarea name="staff_note" rows="<?php echo $compact ? '2' : '3'; ?>" maxlength="2000" placeholder="<?php esc_attr_e('Share an official update, timeline, or reason with voters…', 'default'); ?>"><?php echo esc_textarea($staff_note); ?></textarea>
                        </label>
                        <div class="hw-suggestions__staff-actions">
                            <button type="submit" class="hw-btn hw-btn--primary hw-btn--small"><?php esc_html_e('Save status', 'default'); ?></button>
                            <span class="hw-suggestions__staff-feedback" data-hw-sug-staff-feedback aria-live="polite"></span>
                        </div>
                    </form>
                    <form class="hw-suggestions__merge-form" data-hw-sug-merge-form data-source-id="<?php echo esc_attr((string) $topic_id); ?>">
                        <label class="hw-suggestions__merge-field">
                            <span><?php esc_html_e('Merge into #ID', 'default'); ?></span>
                            <input type="number" name="target_id" min="1" step="1" value="<?php echo $merged_into > 0 ? esc_attr((string) $merged_into) : ''; ?>" placeholder="<?php esc_attr_e('Target #', 'default'); ?>" />
                        </label>
                        <button type="submit" class="hw-btn hw-btn--quiet hw-btn--small"><?php esc_html_e('Merge', 'default'); ?></button>
                    </form>
                </div>
        <?php if ($compact) : ?>
            </details>
        <?php else : ?>
            </section>
        <?php endif;
        return (string) ob_get_clean();
    }
}
