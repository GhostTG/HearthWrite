<?php
/**
 * Explore diagnostics, backfill tools, and WP-Admin tools screen.
 * Loaded by HearthWriteExplore.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * @param mixed $emit_logs
 * @return mixed
 */
function hw_explore_run_diagnostics($emit_logs = true) {
    global $wpdb;
    $report = [
        'story_post_type' => hw_explore_get_story_post_type(),
        'genre_source' => hw_explore_get_genre_source(),
        'tag_source' => hw_explore_get_tag_source(),
        'post_types' => [],
        'taxonomies' => [],
        'story_pod_fields' => [],
        'story_samples' => [],
        'candidate_sources' => [],
    ];
    foreach (get_post_types(['public' => true], 'objects') as $pt) {
        $pub = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type=%s AND post_status='publish'", $pt->name));
        $draft = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type=%s AND post_status='draft'", $pt->name));
        $report['post_types'][] = [
            'slug' => (string) $pt->name,
            'label' => (string) $pt->label,
            'publish' => $pub,
            'draft' => $draft,
        ];
    }
    foreach (get_taxonomies([], 'objects') as $tax) {
        $terms = get_terms(['taxonomy' => $tax->name, 'hide_empty' => false, 'number' => 20]);
        $samples = [];
        if (!is_wp_error($terms)) {
            foreach ((array) $terms as $t) {
                if ($t instanceof WP_Term) $samples[] = (string) $t->name;
            }
        }
        $report['taxonomies'][] = [
            'slug' => (string) $tax->name,
            'object_types' => array_values((array) $tax->object_type),
            'term_count' => (int) wp_count_terms(['taxonomy' => $tax->name, 'hide_empty' => false]),
            'public' => !empty($tax->public),
            'show_ui' => !empty($tax->show_ui),
            'show_in_rest' => !empty($tax->show_in_rest),
            'sample_terms' => $samples,
        ];
    }
    if (function_exists('pods')) {
        $story_pod = pods($report['story_post_type']);
        if ($story_pod && method_exists($story_pod, 'fields')) {
            foreach ((array) $story_pod->fields() as $name => $def) {
                $report['story_pod_fields'][] = [
                    'name' => (string) $name,
                    'type' => (string) ($def['type'] ?? ''),
                    'pick_object' => (string) ($def['pick_object'] ?? ''),
                    'pick_val' => (string) ($def['pick_val'] ?? ''),
                ];
            }
        }
    }
    $story_ids = get_posts([
        'post_type' => (string) $report['story_post_type'],
        'post_status' => ['publish', 'draft'],
        'numberposts' => 10,
        'orderby' => 'date',
        'order' => 'DESC',
        'fields' => 'ids',
    ]);
    $genre_tax = (string) (($report['genre_source']['taxonomy'] ?? ''));
    $tag_tax = (string) (($report['tag_source']['taxonomy'] ?? ''));
    foreach ((array) $story_ids as $sid_raw) {
        $sid = absint($sid_raw);
        $p = get_post($sid);
        if (!$p instanceof WP_Post) continue;
        $taxes = [];
        foreach (array_filter([$genre_tax, $tag_tax, 'story_status', 'story_category']) as $tax_slug) {
            $terms = wp_get_post_terms($sid, $tax_slug, ['fields' => 'names']);
            $taxes[$tax_slug] = is_wp_error($terms) ? [] : array_values((array) $terms);
        }
        $report['story_samples'][] = [
            'id' => $sid,
            'post_title' => (string) $p->post_title,
            'post_status' => (string) $p->post_status,
            'post_type' => (string) $p->post_type,
            'taxonomies' => $taxes,
        ];
    }
    $needles = ['Fantasy', 'Romance', 'Sci-Fi', 'Progression', 'LitRPG', 'Adventure', 'Mystery', 'Dark Fantasy'];
    foreach ($needles as $needle) {
        $like = '%' . $wpdb->esc_like($needle) . '%';
        $term_rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT t.name, t.slug, tt.taxonomy
             FROM {$wpdb->terms} t
             JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id
             WHERE t.name LIKE %s
             ORDER BY tt.taxonomy, t.name
             LIMIT 20",
            $like
        ), ARRAY_A);
        $meta_rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT meta_key, COUNT(*) AS hits
             FROM {$wpdb->postmeta}
             WHERE meta_value LIKE %s
             GROUP BY meta_key
             ORDER BY hits DESC
             LIMIT 10",
            $like
        ), ARRAY_A);
        $report['candidate_sources'][] = [
            'needle' => $needle,
            'term_matches' => $term_rows,
            'postmeta_key_hits' => $meta_rows,
        ];
    }
    if ($emit_logs && defined('WP_DEBUG') && WP_DEBUG) {
        error_log('[HW Explore Diagnostic] post types: ' . wp_json_encode($report['post_types']));
        error_log('[HW Explore Diagnostic] taxonomies: ' . wp_json_encode($report['taxonomies']));
        error_log('[HW Explore Diagnostic] story pod fields: ' . wp_json_encode($report['story_pod_fields']));
        error_log('[HW Explore Diagnostic] story samples: ' . wp_json_encode($report['story_samples']));
        error_log('[HW Explore Diagnostic] genre/tag candidate sources: ' . wp_json_encode($report['candidate_sources']));
    }
    return $report;
}

/**
 * @return mixed
 */
function hw_explore_diag_enabled() {
    return current_user_can('manage_options')
        && defined('WP_DEBUG')
        && WP_DEBUG
        && !empty($_GET['hw_explore_diag']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        && (string) $_GET['hw_explore_diag'] === '1'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
}

/**
 * @return mixed
 */
function hw_explore_backfill_story_metrics_and_flags() {
    $ids = get_posts([
        'post_type' => 'story',
        'post_status' => 'publish',
        'fields' => 'ids',
        'posts_per_page' => -1,
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);
    $report = [
        'processed' => 0,
        'updated' => 0,
        'missing_chapter_timestamps' => [],
        'no_primary_category' => [],
        'invalid_original_fanfiction_conflict' => [],
        'total_views_tracking_meta_detected' => false,
        'total_views_nonzero_stories' => 0,
        'tag_category_seed_report' => get_option('hw_story_tag_category_report', []),
        'checked_at' => current_time('mysql'),
    ];
    foreach ((array) $ids as $sid_raw) {
        $sid = absint($sid_raw);
        if ($sid <= 0) continue;
        $report['processed']++;
        $before_updates = (float) get_post_meta($sid, 'hw_updates_per_week', true);
        $before_last_ts = (int) get_post_meta($sid, 'hw_last_updated_ts', true);
        $before_short = (int) get_post_meta($sid, 'hw_story_is_short_story', true);
        $terms = wp_get_post_terms($sid, 'story_category');
        $keep_primary = 0;
        $is_short = 0;
        $primary_slugs = [];
        if (!is_wp_error($terms)) {
            foreach ((array) $terms as $term) {
                if (!$term instanceof WP_Term) continue;
                $slug = (string) $term->slug;
                if ($slug === 'short-story') {
                    $is_short = 1;
                    continue;
                }
                if (in_array($slug, ['original', 'fanfiction'], true)) {
                    $primary_slugs[] = $slug;
                    if ($keep_primary <= 0) {
                        $keep_primary = (int) $term->term_id;
                    }
                }
            }
        }
        $primary_slugs = array_values(array_unique($primary_slugs));
        if (count($primary_slugs) > 1) {
            $report['invalid_original_fanfiction_conflict'][] = $sid;
        }
        if ($keep_primary <= 0) {
            $report['no_primary_category'][] = $sid;
        }
        wp_set_post_terms($sid, $keep_primary > 0 ? [$keep_primary] : [], 'story_category', false);
        update_post_meta($sid, 'hw_story_is_short_story', $is_short ? 1 : 0);
        hw_story_sync_update_frequency_meta($sid);
        $after_updates = (float) get_post_meta($sid, 'hw_updates_per_week', true);
        $after_last_ts = (int) get_post_meta($sid, 'hw_last_updated_ts', true);
        $after_short = (int) get_post_meta($sid, 'hw_story_is_short_story', true);
        if ($after_last_ts <= 0) {
            $report['missing_chapter_timestamps'][] = $sid;
        }
        if (metadata_exists('post', $sid, 'total_views')) {
            $report['total_views_tracking_meta_detected'] = true;
        }
        if ((int) get_post_meta($sid, 'total_views', true) > 0) {
            $report['total_views_nonzero_stories']++;
        }
        if ($before_updates !== $after_updates || $before_last_ts !== $after_last_ts || $before_short !== $after_short) {
            $report['updated']++;
        }
    }
    $report['missing_chapter_timestamps'] = array_values(array_unique(array_map('absint', $report['missing_chapter_timestamps'])));
    $report['no_primary_category'] = array_values(array_unique(array_map('absint', $report['no_primary_category'])));
    $report['invalid_original_fanfiction_conflict'] = array_values(array_unique(array_map('absint', $report['invalid_original_fanfiction_conflict'])));
    return $report;
}

/**
 * @return mixed
 */
function hw_explore_run_rest_verification_checks() {
    $checks = [
        'filters_grouped' => false,
        'stories_returns_results' => false,
        'original_fanfiction_conflict_400' => false,
        'short_story_plus_original' => false,
        'short_story_plus_fanfiction' => false,
        'updates_per_week_range_filter' => false,
        'sorts_supported' => [],
    ];
    $req_filters = new WP_REST_Request('GET', '/hw/v1/explore/filters');
    $res_filters = rest_do_request($req_filters);
    if ($res_filters instanceof WP_REST_Response && $res_filters->get_status() === 200) {
        $d = $res_filters->get_data();
        $checks['filters_grouped'] = is_array($d)
            && !empty($d['core_filters'])
            && !empty($d['discovery_filters'])
            && !empty($d['advanced_filters']);
    }
    $req_stories = new WP_REST_Request('GET', '/hw/v1/explore/stories');
    $req_stories->set_param('per_page', 5);
    $res_stories = rest_do_request($req_stories);
    if ($res_stories instanceof WP_REST_Response && $res_stories->get_status() === 200) {
        $d = $res_stories->get_data();
        $checks['stories_returns_results'] = is_array($d) && isset($d['items']) && is_array($d['items']);
    }
    $req_conflict = new WP_REST_Request('GET', '/hw/v1/explore/stories');
    $req_conflict->set_param('story_category', 'original,fanfiction');
    $res_conflict = rest_do_request($req_conflict);
    $checks['original_fanfiction_conflict_400'] = ($res_conflict instanceof WP_REST_Response && $res_conflict->get_status() === 400);
    $req_so = new WP_REST_Request('GET', '/hw/v1/explore/stories');
    $req_so->set_param('story_category', 'original');
    $req_so->set_param('short_story', '1');
    $res_so = rest_do_request($req_so);
    $checks['short_story_plus_original'] = ($res_so instanceof WP_REST_Response) && ($res_so->get_status() === 200);
    $req_sf = new WP_REST_Request('GET', '/hw/v1/explore/stories');
    $req_sf->set_param('story_category', 'fanfiction');
    $req_sf->set_param('short_story', '1');
    $res_sf = rest_do_request($req_sf);
    $checks['short_story_plus_fanfiction'] = ($res_sf instanceof WP_REST_Response) && ($res_sf->get_status() === 200);
    $req_upd = new WP_REST_Request('GET', '/hw/v1/explore/stories');
    $req_upd->set_param('updates_per_week_min', '0.5');
    $req_upd->set_param('updates_per_week_max', '8');
    $res_upd = rest_do_request($req_upd);
    $checks['updates_per_week_range_filter'] = ($res_upd instanceof WP_REST_Response) && ($res_upd->get_status() === 200);
    $sorts = ['most_readers','most_views','highest_rated','most_followed','recently_updated','new','strongest_fandom'];
    foreach ($sorts as $sort_slug) {
        $rq = new WP_REST_Request('GET', '/hw/v1/explore/stories');
        $rq->set_param('sort_by', $sort_slug);
        $rq->set_param('per_page', 3);
        $rs = rest_do_request($rq);
        $checks['sorts_supported'][$sort_slug] = ($rs instanceof WP_REST_Response && $rs->get_status() === 200);
    }
    return $checks;
}

/**
 * @return void
 */
function hw_explore_admin_backfill_action() {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden');
    }
    check_admin_referer('hw_explore_backfill');
    $report = hw_explore_backfill_story_metrics_and_flags();
    $report['rest_checks'] = hw_explore_run_rest_verification_checks();
    set_transient('hw_explore_last_backfill_report', $report, 20 * MINUTE_IN_SECONDS);
    $redirect = add_query_arg('hw_explore_backfill', '1', admin_url('tools.php?page=hw-explore-tools'));
    wp_safe_redirect($redirect);
    exit;
}

/**
 * @param mixed $default_primary_slug
 * @return mixed
 */
function hw_explore_assign_default_primary_category_to_missing($default_primary_slug = 'original') {
    $default_primary_slug = sanitize_key((string) $default_primary_slug);
    if (!in_array($default_primary_slug, ['original', 'fanfiction'], true)) {
        $default_primary_slug = 'original';
    }
    if (!taxonomy_exists('story_category')) {
        return [
            'default_primary' => $default_primary_slug,
            'eligible_missing' => 0,
            'assigned' => 0,
            'taxonomy_missing' => true,
            'assigned_story_ids' => [],
        ];
    }
    $default_term = get_term_by('slug', $default_primary_slug, 'story_category');
    if (!$default_term instanceof WP_Term) {
        return [
            'default_primary' => $default_primary_slug,
            'eligible_missing' => 0,
            'assigned' => 0,
            'taxonomy_missing' => false,
            'default_term_missing' => true,
            'assigned_story_ids' => [],
        ];
    }
    $ids = get_posts([
        'post_type' => 'story',
        'post_status' => 'publish',
        'fields' => 'ids',
        'posts_per_page' => -1,
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);
    $report = [
        'default_primary' => $default_primary_slug,
        'eligible_missing' => 0,
        'assigned' => 0,
        'taxonomy_missing' => false,
        'default_term_missing' => false,
        'assigned_story_ids' => [],
    ];
    foreach ((array) $ids as $sid_raw) {
        $sid = absint($sid_raw);
        if ($sid <= 0) {
            continue;
        }
        $terms = wp_get_post_terms($sid, 'story_category');
        if (is_wp_error($terms)) {
            continue;
        }
        $has_primary = false;
        foreach ((array) $terms as $term) {
            if (!$term instanceof WP_Term) {
                continue;
            }
            if (in_array((string) $term->slug, ['original', 'fanfiction'], true)) {
                $has_primary = true;
                break;
            }
        }
        if ($has_primary) {
            continue;
        }
        $report['eligible_missing']++;
        wp_set_post_terms($sid, [(int) $default_term->term_id], 'story_category', false);
        $report['assigned']++;
        $report['assigned_story_ids'][] = $sid;
    }
    return $report;
}

/**
 * @return void
 */
function hw_explore_admin_assign_missing_primary_action() {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden');
    }
    check_admin_referer('hw_explore_assign_missing_primary');
    $default_primary = isset($_POST['default_primary']) ? sanitize_key((string) wp_unslash($_POST['default_primary'])) : 'original';
    $assign_report = hw_explore_assign_default_primary_category_to_missing($default_primary);
    $report = hw_explore_backfill_story_metrics_and_flags();
    $report['assignment'] = $assign_report;
    $report['rest_checks'] = hw_explore_run_rest_verification_checks();
    set_transient('hw_explore_last_backfill_report', $report, 20 * MINUTE_IN_SECONDS);
    $redirect = add_query_arg(
        [
            'page' => 'hw-explore-tools',
            'hw_explore_assigned' => '1',
            'default_primary' => $assign_report['default_primary'] ?? 'original',
            'assigned' => (int) ($assign_report['assigned'] ?? 0),
        ],
        admin_url('tools.php')
    );
    wp_safe_redirect($redirect);
    exit;
}

/**
 * @return void
 */
function hw_explore_admin_menu() {
    add_management_page(
        __('HearthWrite Explore tools', 'default'),
        __('HW Explore tools', 'default'),
        'manage_options',
        'hw-explore-tools',
        'hw_explore_admin_screen'
    );
}

/**
 * @return void
 */
function hw_explore_admin_screen() {
    if (!current_user_can('manage_options')) {
        return;
    }
    if (isset($_GET['hw_explore_backfill'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Explore backfill completed.', 'default') . '</p></div>';
    }
    if (isset($_GET['hw_explore_assigned'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        $assigned = isset($_GET['assigned']) ? max(0, (int) $_GET['assigned']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        $default_primary = isset($_GET['default_primary']) ? sanitize_key((string) wp_unslash($_GET['default_primary'])) : 'original'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        $label = $default_primary === 'fanfiction' ? __('Fanfiction', 'default') : __('Original', 'default');
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(__('Assigned default %1$s to %2$d stories missing a primary category, then reran backfill.', 'default'), $label, $assigned)) . '</p></div>';
    }
    $run_url = wp_nonce_url(admin_url('admin-post.php?action=hw_explore_backfill'), 'hw_explore_backfill');
    $assign_url = admin_url('admin-post.php?action=hw_explore_assign_missing_primary');
    $report = get_transient('hw_explore_last_backfill_report');
    echo '<div class="wrap"><h1>' . esc_html__('HearthWrite Explore tools', 'default') . '</h1>';
    echo '<p>' . esc_html__('Backend-only maintenance for Explore metrics, story category consistency, and REST filter diagnostics. Ranking/snapshot systems are untouched.', 'default') . '</p>';
    echo '<p><a class="button button-primary" href="' . esc_url($run_url) . '">' . esc_html__('Run full backfill + REST checks', 'default') . '</a></p>';
    echo '<form method="post" action="' . esc_url($assign_url) . '" style="margin:14px 0 18px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">';
    wp_nonce_field('hw_explore_assign_missing_primary');
    echo '<label for="hw-default-primary"><strong>' . esc_html__('Assign missing primary category as:', 'default') . '</strong></label>';
    echo '<select id="hw-default-primary" name="default_primary">';
    echo '<option value="original">' . esc_html__('Original', 'default') . '</option>';
    echo '<option value="fanfiction">' . esc_html__('Fanfiction', 'default') . '</option>';
    echo '</select>';
    echo '<button type="submit" class="button">' . esc_html__('Assign to stories with no primary + rerun backfill', 'default') . '</button>';
    echo '</form>';
    if (!is_array($report) || empty($report)) {
        echo '<p>' . esc_html__('No report yet. Run the backfill action.', 'default') . '</p></div>';
        return;
    }
    echo '<h2>' . esc_html__('Backfill report', 'default') . '</h2>';
    echo '<table class="widefat striped"><tbody>';
    echo '<tr><th>' . esc_html__('checked_at', 'default') . '</th><td>' . esc_html((string) ($report['checked_at'] ?? '')) . '</td></tr>';
    echo '<tr><th>' . esc_html__('stories processed', 'default') . '</th><td>' . esc_html((string) ((int) ($report['processed'] ?? 0))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('stories updated', 'default') . '</th><td>' . esc_html((string) ((int) ($report['updated'] ?? 0))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('missing chapter timestamps', 'default') . '</th><td>' . esc_html((string) count((array) ($report['missing_chapter_timestamps'] ?? []))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('no primary category', 'default') . '</th><td>' . esc_html((string) count((array) ($report['no_primary_category'] ?? []))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('invalid Original/Fanfiction conflict', 'default') . '</th><td>' . esc_html((string) count((array) ($report['invalid_original_fanfiction_conflict'] ?? []))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('total_views meta detected', 'default') . '</th><td>' . esc_html(!empty($report['total_views_tracking_meta_detected']) ? 'yes' : 'no') . '</td></tr>';
    echo '<tr><th>' . esc_html__('stories with total_views > 0', 'default') . '</th><td>' . esc_html((string) ((int) ($report['total_views_nonzero_stories'] ?? 0))) . '</td></tr>';
    echo '</tbody></table>';
    echo '<h2>' . esc_html__('REST verification', 'default') . '</h2>';
    echo '<pre style="max-height:320px;overflow:auto;background:#f6f7f7;padding:12px;">' . esc_html(wp_json_encode((array) ($report['rest_checks'] ?? []), JSON_PRETTY_PRINT)) . '</pre>';
    if (!empty($report['assignment']) && is_array($report['assignment'])) {
        echo '<h2>' . esc_html__('Primary assignment run', 'default') . '</h2>';
        echo '<pre style="max-height:320px;overflow:auto;background:#f6f7f7;padding:12px;">' . esc_html(wp_json_encode((array) $report['assignment'], JSON_PRETTY_PRINT)) . '</pre>';
    }
    echo '<h2>' . esc_html__('Tag category seed report', 'default') . '</h2>';
    echo '<pre style="max-height:320px;overflow:auto;background:#f6f7f7;padding:12px;">' . esc_html(wp_json_encode((array) ($report['tag_category_seed_report'] ?? []), JSON_PRETTY_PRINT)) . '</pre>';
    echo '</div>';
}
