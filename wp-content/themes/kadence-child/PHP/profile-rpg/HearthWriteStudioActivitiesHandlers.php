<?php
/**
 * Split module from HearthWriteStudioActivities.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_studio_leaderboards')) {
    /**
     * Read-only All-Time Solo Studio leaderboards (Writing Sprint, Tighten Up, Scene Remix).
     *
     * @param int $current_user_id
     * @param int $limit
     * @return array<string, array{rows:list<array<string,mixed>>,me:array<string,mixed>|null}>
     */
    function hw_studio_leaderboards($current_user_id, $limit = 6) {
        $current_user_id = absint($current_user_id);
        $limit = max(1, min(20, absint($limit)));
        $empty = ['rows' => [], 'me' => null];
        $boards = [
            'writing_sprint' => $empty,
            'tighten_up' => $empty,
            'scene_remix' => $empty,
        ];

        global $wpdb;
        $tbl = hw_studio_outputs_table();
        if (!isset($wpdb) || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return $boards;
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT user_id, activity_slug, payload_json
             FROM %i
             WHERE activity_slug IN ('flow_sprint','cut_room','remix_room')
             ORDER BY id DESC
             LIMIT 1000",
            $tbl
        ), ARRAY_A);

        $sprint_best = [];
        $trim_best = [];
        $remix_counts = [];
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $uid = (int) ($r['user_id'] ?? 0);
                if ($uid <= 0) continue;
                $slug = (string) ($r['activity_slug'] ?? '');
                $p = json_decode((string) ($r['payload_json'] ?? ''), true);
                if (!is_array($p)) continue;

                if ($slug === 'flow_sprint') {
                    $wpm = (int) ($p['peakWpm'] ?? $p['avgWpm'] ?? 0);
                    if (!isset($sprint_best[$uid])) {
                        $sprint_best[$uid] = ['val' => 0, 'sessions' => 0];
                    }
                    $sprint_best[$uid]['sessions'] += 1;
                    if ($wpm > $sprint_best[$uid]['val']) {
                        $sprint_best[$uid]['val'] = $wpm;
                    }
                } elseif ($slug === 'cut_room') {
                    $orig = (int) ($p['originalWords'] ?? 0);
                    $fin = (int) ($p['finalWords'] ?? 0);
                    $pct = ($orig > 0 && $fin > 0 && $fin < $orig) ? (int) round((($orig - $fin) / $orig) * 100) : 0;
                    if (!isset($trim_best[$uid])) {
                        $trim_best[$uid] = ['val' => 0, 'sessions' => 0];
                    }
                    $trim_best[$uid]['sessions'] += 1;
                    if ($pct > $trim_best[$uid]['val']) {
                        $trim_best[$uid]['val'] = $pct;
                    }
                } elseif ($slug === 'remix_room') {
                    $remix_counts[$uid] = ($remix_counts[$uid] ?? 0) + 1;
                }
            }
        }

        $build = static function (array $map, string $unit, string $subFmt, string $sealSym) use ($current_user_id, $limit) {
            uasort($map, static function ($a, $b) {
                return ($b['val'] ?? 0) <=> ($a['val'] ?? 0);
            });
            $list = [];
            $me = null;
            $rank = 0;
            foreach ($map as $uid => $info) {
                $val = (int) ($info['val'] ?? 0);
                if ($val <= 0) continue;
                if (function_exists('hw_progression_is_leaderboard_opted_out') && hw_progression_is_leaderboard_opted_out((int) $uid)) {
                    continue;
                }
                $rank += 1;
                $u = get_userdata($uid);
                $name = ($u && !empty($u->display_name)) ? (string) $u->display_name : ('Writer #' . $uid);
                $tier = $rank === 1 ? 4 : ($rank <= 3 ? 3 : 2);
                $entry = [
                    'rank' => $rank,
                    'userId' => $uid,
                    'name' => $uid === $current_user_id ? __('You', 'default') : $name,
                    'sub' => sprintf($subFmt, (int) ($info['sessions'] ?? 1)),
                    'score' => $unit === '%' ? ('-' . $val . '%') : ($val . ' ' . $unit),
                    'sealSymbol' => $sealSym,
                    'sealTier' => $tier,
                    'isMe' => ($uid === $current_user_id),
                ];
                if ($rank <= $limit) {
                    $list[] = $entry;
                }
                if ($uid === $current_user_id) {
                    $me = $entry;
                }
            }
            return ['rows' => $list, 'me' => $me];
        };

        $boards['writing_sprint'] = $build($sprint_best, 'WPM', '%d Sprints', 'author_writing_streak');
        $boards['tighten_up'] = $build($trim_best, '%', '%d Trims', 'lds_revision');

        $remix_map = [];
        foreach ($remix_counts as $uid => $cnt) {
            $remix_map[$uid] = ['val' => $cnt, 'sessions' => $cnt];
        }
        $boards['scene_remix'] = $build($remix_map, 'Rules', '%d Remixes', 'lds_form');

        return $boards;
    }
}

add_action('wp_ajax_hw_studio_story_excerpt', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'hw_studio_nonce') && !wp_verify_nonce($nonce, 'hw_story_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'default')], 403);
    }
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $uid = get_current_user_id();
    $story = get_post($story_id);
    if (!$story || $story->post_type !== 'story' || (int) $story->post_author !== $uid) {
        wp_send_json_error(['message' => __('Story not found.', 'default')], 404);
    }
    $chapters = get_posts([
        'post_type' => 'chapter',
        'post_status' => ['publish', 'draft', 'private'],
        'author' => $uid,
        'posts_per_page' => 5,
        'meta_key' => 'story',
        'meta_value' => (string) $story_id,
    ]);
    foreach ($chapters as $ch) {
        $plain = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $ch->post_content)));
        $words = preg_split('/\s+/', $plain);
        if (is_array($words) && count($words) >= 45) {
            $slice = array_slice($words, 0, min(140, count($words)));
            $text = implode(' ', $slice);
            $wc = count($slice);
            wp_send_json_success([
                'id' => 'story_ch_' . (int) $ch->ID,
                'title' => (string) get_the_title($ch),
                'text' => $text,
                'targetWords' => max(30, (int) round($wc * 0.65)),
            ]);
        }
    }
    wp_send_json_error(['message' => __('No chapter with enough prose found in this story.', 'default')], 404);
});

if (!function_exists('hw_studio_build_bootstrap')) {
    /**
     * Build the Solo Studio bootstrap payload for a logged-in user.
     *
     * @param int $uid
     * @return array<string, mixed>
     */
    function hw_studio_build_bootstrap($uid) {
        $uid = absint($uid);
        $nonce = wp_create_nonce('hw_studio_nonce');

        $stories = get_posts([
            'post_type' => 'story',
            'post_status' => ['publish', 'draft', 'private'],
            'author' => $uid,
            'posts_per_page' => 50,
        ]);

        $stories_payload = [];
        $components_payload = [];
        foreach ($stories as $st) {
            if (!$st instanceof WP_Post) {
                continue;
            }
            $sid = (int) $st->ID;
            $stitle = (string) get_the_title($st);
            $stories_payload[] = [
                'id' => $sid,
                'title' => $stitle,
            ];
            if (function_exists('hw_story_manager_entities_for_story')) {
                $ents = hw_story_manager_entities_for_story($sid);
                if (is_array($ents)) {
                    foreach ($ents as $ent) {
                        $name = trim((string) ($ent['name'] ?? $ent['title'] ?? ''));
                        if ($name === '') {
                            continue;
                        }
                        $components_payload[] = [
                            'id' => (int) ($ent['id'] ?? 0),
                            'storyId' => $sid,
                            'storyTitle' => $stitle,
                            'type' => ucfirst((string) ($ent['entity_type'] ?? $ent['type'] ?? 'Component')),
                            'name' => $name,
                            'summary' => wp_strip_all_tags((string) ($ent['summary'] ?? $ent['description'] ?? '')),
                        ];
                    }
                }
            }
        }

        global $wpdb;
        $tbl = hw_studio_outputs_table();
        $saved_count = 0;
        if (isset($wpdb) && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl) {
            $saved_count = (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE user_id=%d',
                $tbl,
                $uid
            ));
        }

        return [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => $nonce,
            'savedCount' => $saved_count,
            'stories' => $stories_payload,
            'components' => array_slice($components_payload, 0, 40),
            'records' => hw_studio_user_records($uid),
            'leaderboards' => hw_studio_leaderboards($uid),
        ];
    }
}

if (function_exists('add_action')) {
    $hw_studio_register_shortcode = static function () {
        if (!function_exists('add_shortcode')) {
            return;
        }
        add_shortcode('hw_solo_studio', static function () {
            if (!is_user_logged_in()) {
                return '<div class="hw-studio-desk"><p>' . esc_html__('Sign in to open the Solo Writing Studio.', 'default') . '</p></div>';
            }
            if (function_exists('hw_frontend_enqueue_island')) {
                hw_frontend_enqueue_island('solo-studio');
            }
            $uid = get_current_user_id();
            $boot = hw_studio_build_bootstrap($uid);
            $boot['initialTab'] = 'studio';
            $boot['assetBase'] = trailingslashit(get_stylesheet_directory_uri()) . 'assets/studio-instruments/';
            wp_enqueue_script('hw-studio-cue', $boot['assetBase'] . 'studio-cue.js', array(), '1', true);
            $lex_file = trailingslashit(get_stylesheet_directory()) . 'assets/studio-instruments/lexicon.json';
            if (is_readable($lex_file)) { $lex = json_decode((string) file_get_contents($lex_file), true); if (is_array($lex)) { $boot['lexicon'] = $lex; } }
            if (function_exists('hw_lds_build_bootstrap')) {
                $boot['craftStudies'] = hw_lds_build_bootstrap($uid);
            }

            return '<div id="hw-solo-studio-root" data-hw-island="solo-studio"></div>'
                . '<script>window.__HW_SOLO_STUDIO__=' . wp_json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>';
        });
    };
    if (function_exists('did_action') && did_action('init')) {
        $hw_studio_register_shortcode();
    } else {
        add_action('init', $hw_studio_register_shortcode, 20);
    }
}

