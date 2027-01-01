<?php
/**
 * Split module from HearthWriteLdsStudies.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   AJAX HANDLERS & [hw_craft_studies] SHORTCODE
============================================================ */

add_action('wp_ajax_hw_lds_submit_attempt', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'hw_lds_nonce') && !wp_verify_nonce($nonce, 'hw_story_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'default')], 403);
    }
    $slug = isset($_POST['study_slug']) ? sanitize_key(wp_unslash($_POST['study_slug'])) : '';
    // JSON (or array) body: decoded and shape-checked below, stored via wp_json_encode().
    $raw_answers = isset($_POST['answers'])
        ? filter_var(wp_unslash($_POST['answers']), FILTER_UNSAFE_RAW, is_array($_POST['answers']) ? FILTER_REQUIRE_ARRAY : 0)
        : '';
    $answers = is_string($raw_answers) ? json_decode($raw_answers, true) : (is_array($raw_answers) ? $raw_answers : []);
    if (!is_array($answers)) {
        $answers = [];
    }
    $res = hw_lds_submit_attempt(get_current_user_id(), $slug, $answers);
    if (empty($res['ok'])) {
        wp_send_json_error($res, 400);
    }
    wp_send_json_success($res);
});

add_action('wp_ajax_hw_lds_sync_manuscript_proofs', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'hw_lds_nonce') && !wp_verify_nonce($nonce, 'hw_story_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'default')], 403);
    }
    $res = hw_lds_verify_manuscript_proofs(get_current_user_id());
    wp_send_json_success($res);
});

add_action('wp_ajax_hw_lds_toggle_evidence_public', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'hw_lds_nonce') && !wp_verify_nonce($nonce, 'hw_story_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'default')], 403);
    }
    $ev_id = isset($_POST['evidence_id']) ? absint($_POST['evidence_id']) : 0;
    $is_public = !empty($_POST['is_public']) ? 1 : 0;
    if ($ev_id <= 0) {
        wp_send_json_error(['message' => __('Invalid evidence ID.', 'default')], 400);
    }
    global $wpdb;
    $wpdb->update(
        hw_lds_evidence_table(),
        ['is_public' => $is_public],
        ['id' => $ev_id, 'user_id' => get_current_user_id()],
        ['%d'],
        ['%d', '%d']
    );
    wp_send_json_success(['evidence_id' => $ev_id, 'is_public' => (bool) $is_public]);
});

if (!function_exists('hw_lds_user_stats')) {
    /**
     * Read-only Craft Studies personal stats (All-Time & Averages) for Stats & Leaderboard.
     *
     * @param int $user_id
     * @return array<string, mixed>
     */
    function hw_lds_user_stats($user_id) {
        $user_id = absint($user_id);
        $counts = hw_lds_user_evidence_counts($user_id);
        $verified_total = 0;
        $active_seals = 0;
        foreach (['lds_pov', 'lds_continuity', 'lds_revision', 'lds_dialogue', 'lds_form'] as $fam) {
            $c = (int) ($counts[$fam] ?? 0);
            $verified_total += min(4, $c);
            if ($c > 0) {
                $active_seals += 1;
            }
        }

        $total_attempts = 0;
        $total_correct = 0;
        $total_max = 0;
        $passed_attempts = 0;
        $best_streak = 0;
        $cur_streak = 0;

        if ($user_id > 0) {
            global $wpdb;
            $att_tbl = hw_lds_attempts_table();
            if (isset($wpdb) && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $att_tbl)) === $att_tbl) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    'SELECT score, max_score, passed FROM %i WHERE user_id=%d ORDER BY id ASC LIMIT 500',
                    $att_tbl,
                    $user_id
                ), ARRAY_A);
                if (is_array($rows)) {
                    foreach ($rows as $r) {
                        $total_attempts += 1;
                        $sc = (int) ($r['score'] ?? 0);
                        $mx = (int) ($r['max_score'] ?? 0);
                        $total_correct += $sc;
                        $total_max += $mx;
                        if (!empty($r['passed'])) {
                            $passed_attempts += 1;
                            $cur_streak += max(1, $sc);
                            if ($cur_streak > $best_streak) {
                                $best_streak = $cur_streak;
                            }
                        } else {
                            $cur_streak = 0;
                        }
                    }
                }
            }
        }

        $accuracy = $total_max > 0 ? (int) round(($total_correct / $total_max) * 100) : 0;
        $pass_rate = $total_attempts > 0 ? (int) round(($passed_attempts / $total_attempts) * 100) : 0;
        $avg_score = $total_attempts > 0 ? round($total_correct / $total_attempts, 1) : 0;

        return [
            'allTime' => [
                'accuracy' => $accuracy,
                'bestStreak' => $best_streak,
                'passedStudies' => $passed_attempts,
                'verifiedTotal' => $verified_total,
                'verifiedMax' => 20,
                'activeSeals' => $active_seals,
            ],
            'averages' => [
                'accuracy' => $accuracy,
                'passRate' => $pass_rate,
                'avgScore' => $avg_score,
                'totalAttempts' => $total_attempts,
            ],
        ];
    }
}

if (!function_exists('hw_lds_leaderboard')) {
    /**
     * Read-only All-Time Craft Studies leaderboard (by Verified Proofs).
     *
     * @param int $current_user_id
     * @param int $limit
     * @return array{rows:list<array<string,mixed>>,me:array<string,mixed>|null}
     */
    function hw_lds_leaderboard($current_user_id, $limit = 6) {
        $current_user_id = absint($current_user_id);
        $limit = max(1, min(20, absint($limit)));
        global $wpdb;
        $ev_tbl = hw_lds_evidence_table();
        if (!isset($wpdb) || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ev_tbl)) !== $ev_tbl) {
            return ['rows' => [], 'me' => null];
        }

        $all = $wpdb->get_results($wpdb->prepare(
            "SELECT user_id, COUNT(*) AS proofs
             FROM %i
             WHERE is_public = 1
               AND verification_mode IN ('automated_drill','manuscript_proof','peer_curated')
             GROUP BY user_id
             ORDER BY proofs DESC, MIN(id) ASC
             LIMIT 100",
            $ev_tbl
        ), ARRAY_A);

        $rows = [];
        $me = null;
        if (is_array($all)) {
            $rank = 0;
            foreach ($all as $r) {
                $uid = (int) ($r['user_id'] ?? 0);
                if ($uid <= 0) {
                    continue;
                }
                if (function_exists('hw_progression_is_leaderboard_opted_out') && hw_progression_is_leaderboard_opted_out($uid)) {
                    continue;
                }
                $rank += 1;
                $proofs = min(20, (int) ($r['proofs'] ?? 0));
                $u = get_userdata($uid);
                $name = ($u && !empty($u->display_name)) ? (string) $u->display_name : ('Writer #' . $uid);
                $tier = $proofs >= 12 ? 4 : ($proofs >= 6 ? 3 : ($proofs >= 3 ? 2 : 1));
                $entry = [
                    'rank' => $rank,
                    'userId' => $uid,
                    'name' => $uid === $current_user_id ? __('You', 'default') : $name,
                    'sub' => sprintf(__('%d / 20 Proofs', 'default'), $proofs),
                    'score' => sprintf(__('%d Proofs', 'default'), $proofs),
                    'sealSymbol' => 'lds_revision',
                    'sealTier' => $tier,
                    'isMe' => ($uid === $current_user_id),
                ];
                if ($rank <= $limit) {
                    $rows[] = $entry;
                }
                if ($uid === $current_user_id) {
                    $me = $entry;
                }
            }
        }
        return ['rows' => $rows, 'me' => $me];
    }
}

if (!function_exists('hw_lds_build_bootstrap')) {
    /**
     * Build the Craft Studies bootstrap payload for a logged-in user.
     *
     * @param int $uid
     * @return array<string, mixed>
     */
    function hw_lds_build_bootstrap($uid) {
        $uid = absint($uid);
        $drills = hw_lds_drill_catalog();
        $counts = hw_lds_user_evidence_counts($uid);
        $nonce = wp_create_nonce('hw_lds_nonce');
        $family_labels = [
            'lds_pov' => __('Point of View', 'default'),
            'lds_continuity' => __('Plot Continuity', 'default'),
            'lds_revision' => __('Sharp Editing', 'default'),
            'lds_dialogue' => __('Natural Dialogue', 'default'),
            'lds_form' => __('Rhythm & Flow', 'default'),
        ];
        $tier_names = [1 => 'Bronze', 2 => 'Silver', 3 => 'Gold', 4 => 'Ember'];

        $families_payload = [];
        $verified_total = 0;
        foreach ($family_labels as $fam => $label) {
            $cnt = (int) ($counts[$fam] ?? 0);
            $verified_total += min(4, $cnt);
            $tier = max(1, min(4, $cnt > 0 ? $cnt : 1));
            $families_payload[] = [
                'slug' => $fam,
                'label' => $label,
                'count' => $cnt,
                'totalDrills' => 4,
                'tier' => $tier,
                'tierName' => $cnt > 0 ? ($tier_names[$tier] ?? 'Bronze') : 'Unranked',
                'locked' => $cnt <= 0,
            ];
        }

        $questions_payload = [];
        foreach ($drills as $d) {
            foreach ((array) ($d['questions'] ?? []) as $q) {
                $questions_payload[] = [
                    'studySlug' => (string) ($d['slug'] ?? ''),
                    'studyTitle' => (string) ($d['title'] ?? ''),
                    'family' => (string) ($d['family'] ?? ''),
                    'qid' => (string) ($q['id'] ?? ''),
                    'excerpt' => (string) ($q['excerpt'] ?? ''),
                    'prompt' => (string) ($q['prompt'] ?? ''),
                    'options' => array_values((array) ($q['options'] ?? [])),
                    'correct' => (int) ($q['correct'] ?? 0),
                    'explanation' => (string) ($q['explanation'] ?? ''),
                ];
            }
        }

        return [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => $nonce,
            'verifiedTotal' => $verified_total,
            'verifiedMax' => 20,
            'families' => $families_payload,
            'questions' => $questions_payload,
            'stats' => hw_lds_user_stats($uid),
            'leaderboard' => hw_lds_leaderboard($uid),
        ];
    }
}

if (function_exists('add_action')) {
    $hw_lds_register_shortcode = static function () {
        if (!function_exists('add_shortcode')) {
            return;
        }
        add_shortcode('hw_craft_studies', static function () {
            wp_enqueue_script('hw-studio-cue', trailingslashit(get_stylesheet_directory_uri()) . 'assets/studio-instruments/studio-cue.js', array(), '1', true);
            if (!is_user_logged_in()) {
                return '<div class="hw-lds-desk"><p>' . esc_html__('Sign in to practice Craft Studies.', 'default') . '</p></div>';
            }
            if (function_exists('hw_frontend_enqueue_island')) {
                hw_frontend_enqueue_island('craft-studies');
            }
            $uid = get_current_user_id();
            $boot = hw_lds_build_bootstrap($uid);
            $boot['initialTab'] = 'craft';
            if (function_exists('hw_studio_build_bootstrap')) {
                $boot['soloStudio'] = hw_studio_build_bootstrap($uid);
            }

            return '<div id="hw-craft-studies-root" data-hw-island="craft-studies"></div>'
                . '<script>window.__HW_CRAFT_STUDIES__=' . wp_json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>';
        });
    };
    if (function_exists('did_action') && did_action('init')) {
        $hw_lds_register_shortcode();
    } else {
        add_action('init', $hw_lds_register_shortcode, 20);
    }
}

