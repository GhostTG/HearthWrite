<?php
/**
 * Homepage & Collections personalization helpers:
 * - Onboarding `hw_reader_genre_prefs` integration
 * - Co-read collaborative filtering (`hw_coread_related_ids`)
 * - Tag affinity + negative signals (`dropped` + 1-click "Not interested" mutes)
 * - "Because you read [Story X]" rail builder
 * - REST endpoints for "Not interested" mute/undo
 *
 * Loaded by HearthWriteHomepageData.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_home_reader_onboarding_genre_prefs')) {
    /**
     * Saved onboarding genre slugs for a user (`hw_reader_genre_prefs`).
     *
     * @param int $user_id
     * @return list<string>
     */
    function hw_home_reader_onboarding_genre_prefs(int $user_id = 0): array {
        $uid = $user_id > 0 ? absint($user_id) : (function_exists('get_current_user_id') ? (int) get_current_user_id() : 0);
        if ($uid <= 0) {
            return [];
        }
        if (function_exists('hw_profile_reader_genre_prefs')) {
            return array_values(array_unique(array_filter(array_map('sanitize_title', hw_profile_reader_genre_prefs($uid)))));
        }
        $raw = get_user_meta($uid, 'hw_reader_genre_prefs', true);
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $slug) {
            $s = sanitize_title((string) $slug);
            if ($s !== '') {
                $out[$s] = $s;
            }
        }
        return array_values($out);
    }
}

if (!function_exists('hw_home_reader_muted_story_ids')) {
    /**
     * Story IDs the reader explicitly muted via "Not interested".
     *
     * @param int $user_id
     * @return list<int>
     */
    function hw_home_reader_muted_story_ids(int $user_id = 0): array {
        $uid = $user_id > 0 ? absint($user_id) : (function_exists('get_current_user_id') ? (int) get_current_user_id() : 0);
        if ($uid <= 0) {
            return [];
        }
        $raw = get_user_meta($uid, 'hw_reader_muted_story_ids', true);
        if (!is_array($raw)) {
            return [];
        }
        return array_values(array_unique(array_filter(array_map('absint', $raw))));
    }
}

if (!function_exists('hw_home_reader_dropped_story_ids')) {
    /**
     * Story IDs marked `dropped` by this reader.
     *
     * @param string $reader_key
     * @return list<int>
     */
    function hw_home_reader_dropped_story_ids(string $reader_key = ''): array {
        if ($reader_key === '') {
            if (function_exists('hw_peek_user_or_guest_key')) {
                $reader_key = sanitize_text_field((string) hw_peek_user_or_guest_key());
            } elseif ((is_user_logged_in() || !empty($_COOKIE['hw_guest_key'])) && function_exists('hw_current_user_or_guest_key')) {
                $reader_key = sanitize_text_field((string) hw_current_user_or_guest_key());
            }
        }
        if ($reader_key === '' || !function_exists('hw_table_name')) {
            return [];
        }
        static $memo = [];
        if (isset($memo[$reader_key])) {
            return $memo[$reader_key];
        }
        global $wpdb;
        $table = hw_table_name('hw_reader_interactions');
        $exists = function_exists('hw_table_exists')
            ? hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        if (!$exists) {
            $memo[$reader_key] = [];
            return [];
        }
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT story_id FROM %i
             WHERE reader_key = %s AND interaction_type = 'reader_status' AND interaction_value = 'dropped' AND story_id > 0
             LIMIT 500",
            $table,
            $reader_key
        ));
        $memo[$reader_key] = array_values(array_unique(array_filter(array_map('absint', is_array($ids) ? $ids : []))));
        return $memo[$reader_key];
    }
}

if (!function_exists('hw_home_reader_negative_story_ids')) {
    /**
     * Union of `dropped` stories and "Not interested" muted stories.
     *
     * @param string $reader_key
     * @param int    $user_id
     * @return list<int>
     */
    function hw_home_reader_negative_story_ids(string $reader_key = '', int $user_id = 0): array {
        $dropped = hw_home_reader_dropped_story_ids($reader_key);
        $muted = hw_home_reader_muted_story_ids($user_id);
        return array_values(array_unique(array_filter(array_merge($dropped, $muted))));
    }
}

if (!function_exists('hw_home_reader_engaged_story_ids')) {
    /**
     * Reader's top engaged stories (completed or Ch.3+ marks first, then followed/favorited).
     * Excludes dropped/muted stories.
     *
     * @param string $reader_key
     * @param int    $limit
     * @return list<int>
     */
    function hw_home_reader_engaged_story_ids(string $reader_key = '', int $limit = 16): array {
        $limit = max(1, min(32, $limit));
        if ($reader_key === '') {
            if (function_exists('hw_peek_user_or_guest_key')) {
                $reader_key = sanitize_text_field((string) hw_peek_user_or_guest_key());
            } elseif ((is_user_logged_in() || !empty($_COOKIE['hw_guest_key'])) && function_exists('hw_current_user_or_guest_key')) {
                $reader_key = sanitize_text_field((string) hw_current_user_or_guest_key());
            }
        }
        if ($reader_key === '') {
            return [];
        }
        $neg = array_fill_keys(hw_home_reader_negative_story_ids($reader_key), true);
        $out = [];
        global $wpdb;

        if (function_exists('hw_tracking_table')) {
            $marks = hw_tracking_table('hw_tracking_marks');
            $marks_ok = function_exists('hw_table_exists')
                ? hw_table_exists($marks)
                : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $marks)) === $marks);
            if ($marks_ok) {
                $rows = $wpdb->get_col($wpdb->prepare(
                    "SELECT story_id FROM %i
                     WHERE reader_key = %s
                       AND mark_type IN ('hw_story_completed_reader_keys', 'hw_retention_chapter_3_reader_keys')
                       AND story_id > 0
                     ORDER BY created_at DESC
                     LIMIT %d",
                    $marks,
                    $reader_key,
                    $limit * 2
                ));
                foreach ((array) $rows as $sid) {
                    $sid = absint($sid);
                    if ($sid > 0 && !isset($neg[$sid]) && !in_array($sid, $out, true)) {
                        $out[] = $sid;
                    }
                }
            }
        }

        if (count($out) < $limit && function_exists('hw_home_reader_affinity_story_ids')) {
            foreach (hw_home_reader_affinity_story_ids($limit * 2) as $sid) {
                $sid = absint($sid);
                if ($sid > 0 && !isset($neg[$sid]) && !in_array($sid, $out, true)) {
                    $out[] = $sid;
                }
            }
        }

        return array_slice($out, 0, $limit);
    }
}

if (!function_exists('hw_home_reader_affinity_tags')) {
    /**
     * Most common story_tag slugs across a reader's engaged stories.
     *
     * @param list<int> $story_ids
     * @param int       $limit
     * @return list<string>
     */
    function hw_home_reader_affinity_tags(array $story_ids, int $limit = 10): array {
        $ids = array_values(array_unique(array_filter(array_map('absint', $story_ids))));
        if (empty($ids) || !taxonomy_exists('story_tag')) {
            return [];
        }
        if (function_exists('update_object_term_cache')) {
            update_object_term_cache($ids, 'story');
        }
        $counts = [];
        foreach ($ids as $sid) {
            $terms = get_the_terms($sid, 'story_tag');
            if (empty($terms) || is_wp_error($terms)) {
                continue;
            }
            foreach ($terms as $term) {
                if (!$term instanceof WP_Term || $term->slug === '') {
                    continue;
                }
                $counts[$term->slug] = ($counts[$term->slug] ?? 0) + 1;
            }
        }
        if (empty($counts)) {
            return [];
        }
        arsort($counts, SORT_NUMERIC);
        return array_slice(array_keys($counts), 0, max(1, $limit));
    }
}

if (!function_exists('hw_home_build_because_you_read_rail')) {
    /**
     * Build a personalized "Because you read [Story X]" rail backed by `hw_coread_related_ids`
     * (with shared genre/tag fallback when co-reads are still sparse).
     *
     * @param string    $reader_key
     * @param int       $user_id
     * @param list<int> $exclude_ids
     * @param int       $limit
     * @return array<string,mixed>|null
     */
    function hw_home_build_because_you_read_rail(
        string $reader_key = '',
        int $user_id = 0,
        array $exclude_ids = [],
        int $limit = 8
    ): ?array {
        $limit = max(2, min(12, $limit));
        $engaged = hw_home_reader_engaged_story_ids($reader_key, 10);
        if (empty($engaged)) {
            return null;
        }
        $exclude = [];
        foreach (array_merge($exclude_ids, $engaged, hw_home_reader_negative_story_ids($reader_key, $user_id)) as $eid) {
            $eid = absint($eid);
            if ($eid > 0) {
                $exclude[$eid] = true;
            }
        }
        if (function_exists('hw_home_reader_affinity_story_ids')) {
            foreach (hw_home_reader_affinity_story_ids(32) as $aid) {
                $aid = absint($aid);
                if ($aid > 0) {
                    $exclude[$aid] = true;
                }
            }
        }

        $filter_cands = static function (array $ids) use ($exclude): array {
            $clean = [];
            foreach ($ids as $cid) {
                $cid = absint($cid);
                if ($cid <= 0 || isset($exclude[$cid])) {
                    continue;
                }
                if (get_post_status($cid) !== 'publish') {
                    continue;
                }
                if (function_exists('hw_story_discovery_eligible_bool') && !hw_story_discovery_eligible_bool($cid)) {
                    continue;
                }
                $clean[$cid] = $cid;
            }
            return array_values($clean);
        };

        // Pass 1: Look for an engaged story with real co-read neighbors.
        $chosen_source = 0;
        $chosen_ids = [];
        $signal = 'coreads';
        foreach ($engaged as $src_id) {
            if (get_post_status($src_id) !== 'publish') {
                continue;
            }
            $coreads = function_exists('hw_coreads_get_for_story')
                ? hw_coreads_get_for_story($src_id, 16)
                : [];
            $filtered = $filter_cands($coreads);
            if (count($filtered) >= 2) {
                $chosen_source = $src_id;
                $chosen_ids = array_slice($filtered, 0, $limit);
                $signal = 'coreads';
                break;
            }
        }

        // Pass 2: Fallback to related genre/tag pool for the most recently engaged story.
        if ($chosen_source <= 0) {
            foreach ($engaged as $src_id) {
                if (get_post_status($src_id) !== 'publish') {
                    continue;
                }
                $rel = function_exists('hw_story_related_ids') ? hw_story_related_ids($src_id, 12) : [];
                $filtered = $filter_cands((array) $rel);
                if (count($filtered) >= 2) {
                    $chosen_source = $src_id;
                    $chosen_ids = array_slice($filtered, 0, $limit);
                    $signal = 'genre_tags';
                    break;
                }
            }
        }

        if ($chosen_source <= 0 || count($chosen_ids) < 2) {
            return null;
        }

        $stories = function_exists('hw_home_hydrate_snapshot_ids')
            ? hw_home_hydrate_snapshot_ids($chosen_ids, $limit)
            : [];
        if (function_exists('hw_home_o3_skip_story')) {
            $stories = array_values(array_filter($stories, static function ($c) {
                return !hw_home_o3_skip_story($c);
            }));
        }
        if (count($stories) < 2) {
            return null;
        }

        $src_title = html_entity_decode((string) get_the_title($chosen_source), ENT_QUOTES, 'UTF-8');
        $src_url = (string) get_permalink($chosen_source);
        $reason = $signal === 'coreads'
            ? sprintf(/* translators: %s: story title */ __('Readers who enjoyed %s also read these', 'default'), $src_title)
            : sprintf(/* translators: %s: story title */ __('Picked for fans of %s', 'default'), $src_title);

        return [
            'source_story_id' => $chosen_source,
            'source_story_title' => $src_title,
            'source_story_url' => $src_url,
            'reason' => $reason,
            'signal' => $signal,
            'stories' => $stories,
        ];
    }
}

if (!function_exists('hw_discovery_rest_not_interested')) {
    /**
     * Record or undo a 1-click "Not interested" negative personalization signal.
     */
    function hw_discovery_rest_not_interested(WP_REST_Request $request) {
        $uid = get_current_user_id();
        if ($uid <= 0) {
            return new WP_REST_Response(['ok' => false, 'message' => __('Sign in to tune your recommendations.', 'default')], 401);
        }
        $body = $request->get_json_params();
        if (!is_array($body)) {
            $body = $request->get_params();
        }
        $story_id = absint($body['story_id'] ?? $request->get_param('story_id'));
        if ($story_id <= 0 || get_post_type($story_id) !== 'story' || get_post_status($story_id) !== 'publish') {
            return new WP_REST_Response(['ok' => false, 'message' => __('Invalid story.', 'default')], 400);
        }
        $muted = hw_home_reader_muted_story_ids($uid);
        $method = strtoupper((string) $request->get_method());
        if ($method === 'DELETE' || !empty($body['undo'])) {
            $muted = array_values(array_filter($muted, static function ($id) use ($story_id) {
                return (int) $id !== $story_id;
            }));
            update_user_meta($uid, 'hw_reader_muted_story_ids', $muted);
            return rest_ensure_response(['ok' => true, 'story_id' => $story_id, 'muted' => false, 'count' => count($muted)]);
        }
        array_unshift($muted, $story_id);
        $muted = array_slice(array_values(array_unique($muted)), 0, 200);
        update_user_meta($uid, 'hw_reader_muted_story_ids', $muted);
        return rest_ensure_response(['ok' => true, 'story_id' => $story_id, 'muted' => true, 'count' => count($muted)]);
    }
}

add_action('rest_api_init', static function () {
    register_rest_route('hw/v1', '/discovery/not-interested', [
        [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => 'hw_discovery_rest_not_interested',
            'permission_callback' => static function () {
                return is_user_logged_in();
            },
        ],
        [
            'methods' => WP_REST_Server::DELETABLE,
            'callback' => 'hw_discovery_rest_not_interested',
            'permission_callback' => static function () {
                return is_user_logged_in();
            },
        ],
    ]);
});

if (!function_exists('hw_home_reader_affinity_genres')) {
    /**
     * Top genres blending reading affinity AND onboarding `hw_reader_genre_prefs`.
     *
     * @param mixed $limit
     * @return list<array{slug:string,name:string,count:int}>
     */
    function hw_home_reader_affinity_genres($limit = 3) {
        $limit = max(1, min(6, (int) $limit));
        $ids = function_exists('hw_home_reader_affinity_story_ids') ? hw_home_reader_affinity_story_ids(16) : [];
        $neg = array_fill_keys(hw_home_reader_negative_story_ids(), true);
        $ids = array_values(array_filter($ids, static function ($sid) use ($neg) {
            return !isset($neg[(int) $sid]);
        }));

        $counts = [];
        if (!empty($ids) && taxonomy_exists('genre')) {
            if (function_exists('update_object_term_cache')) {
                update_object_term_cache($ids, 'story');
            }
            foreach ($ids as $sid) {
                $terms = get_the_terms($sid, 'genre');
                if (empty($terms) || is_wp_error($terms)) {
                    continue;
                }
                foreach ($terms as $term) {
                    if (!$term instanceof WP_Term || $term->slug === '') {
                        continue;
                    }
                    $slug = (string) $term->slug;
                    if (!isset($counts[$slug])) {
                        $counts[$slug] = ['slug' => $slug, 'name' => (string) $term->name, 'count' => 0];
                    }
                    $counts[$slug]['count'] += 2;
                }
            }
        }

        foreach (hw_home_reader_onboarding_genre_prefs() as $pref_slug) {
            $norm = ($pref_slug === 'sci-fi' || $pref_slug === 'sci_fi') ? 'science-fiction' : $pref_slug;
            $label = ucwords(str_replace(['-', '_'], ' ', $norm));
            if (taxonomy_exists('genre')) {
                $term = get_term_by('slug', $pref_slug, 'genre');
                if (!$term instanceof WP_Term && $norm !== $pref_slug) {
                    $term = get_term_by('slug', $norm, 'genre');
                }
                if ($term instanceof WP_Term) {
                    $norm = (string) $term->slug;
                    $label = (string) $term->name;
                }
            }
            if (!isset($counts[$norm])) {
                $counts[$norm] = ['slug' => $norm, 'name' => $label, 'count' => 0];
            }
            $counts[$norm]['count'] += 3;
        }

        if (empty($counts)) {
            return [];
        }
        usort($counts, static function ($a, $b) {
            return (int) $b['count'] <=> (int) $a['count'];
        });
        return array_slice($counts, 0, $limit);
    }
}

if (!function_exists('hw_home_pick_score_rail')) {
    /**
     * Personalized "For You" score rail blending onboarding `hw_reader_genre_prefs`,
     * co-reads (`hw_coread_related_ids`), tag affinity, and negative signals (`dropped` + "Not interested").
     *
     * @param list<int> $exclude_ids
     * @param mixed     $limit
     * @return array{mode:string,genre:string,genre_slug:string,reason?:string,stories:list<array<string,mixed>>}
     */
    function hw_home_pick_score_rail(array $exclude_ids, $limit = 6) {
        $limit = max(2, min(8, (int) $limit));
        $exclude = [];
        foreach ($exclude_ids as $id) {
            $id = absint($id);
            if ($id > 0) {
                $exclude[$id] = true;
            }
        }
        if (function_exists('hw_home_reader_affinity_story_ids')) {
            foreach (hw_home_reader_affinity_story_ids(24) as $id) {
                $exclude[$id] = true;
            }
        }
        foreach (hw_home_reader_negative_story_ids() as $id) {
            $exclude[$id] = true;
        }

        $empty = ['mode' => '', 'genre' => '', 'genre_slug' => '', 'reason' => '', 'stories' => []];
        $filter_pool = static function (array $ids) use ($exclude): array {
            $out = [];
            foreach ($ids as $id) {
                $id = absint($id);
                if ($id > 0 && !isset($exclude[$id])) {
                    $out[$id] = $id;
                }
            }
            return array_values($out);
        };

        $genres = hw_home_reader_affinity_genres(4);
        $engaged_ids = hw_home_reader_engaged_story_ids('', 8);
        $coread_boost = [];
        $coread_source_title = [];
        if (!empty($engaged_ids) && function_exists('hw_coreads_get_for_story')) {
            foreach (array_slice($engaged_ids, 0, 5) as $src_id) {
                $src_title = html_entity_decode((string) get_the_title($src_id), ENT_QUOTES, 'UTF-8');
                foreach (hw_coreads_get_for_story($src_id, 10) as $cid) {
                    if (isset($exclude[$cid])) {
                        continue;
                    }
                    $coread_boost[$cid] = ($coread_boost[$cid] ?? 0.0) + 4.0;
                    if (!isset($coread_source_title[$cid]) && $src_title !== '') {
                        $coread_source_title[$cid] = $src_title;
                    }
                }
            }
        }
        $aff_tags = !empty($engaged_ids) ? hw_home_reader_affinity_tags($engaged_ids, 10) : [];

        $top = $genres[0] ?? null;
        if ((is_array($top) && ($top['slug'] ?? '') !== '') || !empty($coread_boost)) {
            $genre_weights = [];
            foreach ($genres as $g) {
                if (!empty($g['slug'])) {
                    $genre_weights[(string) $g['slug']] = max(1, (int) ($g['count'] ?? 1));
                }
            }
            $pool_ids = function_exists('hw_home_discovery_pool_ids')
                ? hw_home_discovery_pool_ids(['consistently_updated_ids', 'bingeable_ids', 'new_noteworthy_ids', 'hidden_gem_ids', 'popular_ids'], 10)
                : [];
            $candidates = $filter_pool(array_merge(array_keys($coread_boost), $pool_ids));
            if (!empty($candidates) && function_exists('update_object_term_cache')) {
                update_object_term_cache($candidates, 'story');
            }
            $scored = [];
            foreach ($candidates as $id) {
                $score = (float) ($coread_boost[$id] ?? 0.0);
                $matched_genre = '';
                $terms = taxonomy_exists('genre') ? get_the_terms($id, 'genre') : [];
                if (!empty($terms) && !is_wp_error($terms)) {
                    foreach ($terms as $term) {
                        if ($term instanceof WP_Term && isset($genre_weights[$term->slug])) {
                            $score += 2.0 + min(2.0, 0.25 * $genre_weights[$term->slug]);
                            if ($matched_genre === '') {
                                $matched_genre = (string) $term->name;
                            }
                        }
                    }
                }
                if (!empty($aff_tags) && taxonomy_exists('story_tag')) {
                    $t_terms = get_the_terms($id, 'story_tag');
                    if (!empty($t_terms) && !is_wp_error($t_terms)) {
                        foreach ($t_terms as $tt) {
                            if ($tt instanceof WP_Term && in_array($tt->slug, $aff_tags, true)) {
                                $score += 0.8;
                            }
                        }
                    }
                }
                $scored[] = [
                    'id' => $id,
                    'score' => $score,
                    'coread_from' => $coread_source_title[$id] ?? '',
                    'matched_genre' => $matched_genre,
                ];
            }
            usort($scored, static function ($a, $b) {
                return ($b['score'] <=> $a['score']) ?: ($b['id'] <=> $a['id']);
            });
            $strong = array_values(array_filter($scored, static function ($row) {
                return $row['score'] > 0;
            }));
            $stories = function_exists('hw_home_hydrate_snapshot_ids')
                ? hw_home_hydrate_snapshot_ids(array_column($scored, 'id'), $limit)
                : [];
            if (count($strong) >= 2 && count($stories) >= 2) {
                $meta_by_id = [];
                foreach ($scored as $row) {
                    $meta_by_id[(int) $row['id']] = $row;
                }
                foreach ($stories as $idx => $st) {
                    $sid = (int) ($st['id'] ?? 0);
                    $info = $meta_by_id[$sid] ?? null;
                    if (is_array($info)) {
                        if ($info['coread_from'] !== '') {
                            $stories[$idx]['rec_reason'] = sprintf(__('Because you read %s', 'default'), $info['coread_from']);
                        } elseif ($info['matched_genre'] !== '') {
                            $stories[$idx]['rec_reason'] = sprintf(__('Matches your %s taste', 'default'), $info['matched_genre']);
                        }
                    }
                }
                return [
                    'mode' => 'for_you',
                    'genre' => is_array($top) ? (string) ($top['name'] ?? '') : '',
                    'genre_slug' => is_array($top) ? (string) ($top['slug'] ?? '') : '',
                    'reason' => is_array($top) && !empty($top['name'])
                        ? sprintf(__('Tuned to your %s reads & picks', 'default'), (string) $top['name'])
                        : __('Picked from your reading history', 'default'),
                    'stories' => $stories,
                ];
            }
        }

        $cons = function_exists('hw_home_discovery_pool_ids')
            ? $filter_pool(hw_home_discovery_pool_ids(['consistently_updated_ids', 'bingeable_ids', 'new_noteworthy_ids'], 8))
            : [];
        $stories = function_exists('hw_home_hydrate_snapshot_ids') ? hw_home_hydrate_snapshot_ids($cons, $limit) : [];
        if (empty($stories)) {
            return $empty;
        }
        return [
            'mode' => 'consistency',
            'genre' => '',
            'genre_slug' => '',
            'reason' => __('Steadily updated stories', 'default'),
            'stories' => $stories,
        ];
    }
}

if (!function_exists('hw_home_overlay_personalization_rails')) {
    /**
     * Attach per-user `for_you` and `because_you_read` rails outside shared homepage cache.
     *
     * @param array<string,mixed> $payload
     * @param string              $reader_key
     * @return array<string,mixed>
     */
    function hw_home_overlay_personalization_rails(array $payload, string $reader_key = ''): array {
        $exclude = array_values(array_unique(array_filter(array_map('absint', array_merge(
            array_column((array) ($payload['new_this_week'] ?? []), 'id'),
            array_column((array) ($payload['trending'] ?? []), 'id')
        )))));
        $for_you = hw_home_pick_score_rail($exclude, 8);
        if (!empty($for_you['stories'])) {
            $payload['for_you'] = $for_you;
        }
        $byr = hw_home_build_because_you_read_rail($reader_key, get_current_user_id(), $exclude, 8);
        if (is_array($byr) && !empty($byr['stories'])) {
            $payload['because_you_read'] = $byr;
        }
        return $payload;
    }
}

if (!function_exists('hw_discovery_payload_has_viewer_ad_tokens')) {
    /**
     * Detect whether a discovery REST payload contains viewer-bound signed ad tokens
     * (`imp_token` / `click_token`) in `promos` or `hero_slides`.
     * When true, responses MUST use `Cache-Control: private, no-store` so CDNs
     * never cache one guest's HMAC tokens and serve them to another guest.
     *
     * @param array<string,mixed> $payload
     * @return bool
     */
    function hw_discovery_payload_has_viewer_ad_tokens(array $payload): bool {
        foreach (['promos', 'hero_slides'] as $key) {
            if (empty($payload[$key]) || !is_array($payload[$key])) {
                continue;
            }
            foreach ($payload[$key] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                foreach (['imp_token', 'impToken', 'click_token', 'clickToken'] as $tk) {
                    if (!empty($item[$tk]) && is_string($item[$tk])) {
                        return true;
                    }
                }
            }
        }
        return false;
    }
}

if (!function_exists('hw_discovery_rest_cache_control')) {
    /**
     * Compute safe Cache-Control header for discovery REST responses.
     *
     * @param bool                $public_eligible True when request is anonymous and unpersonalized.
     * @param array<string,mixed> $payload
     * @return string
     */
    function hw_discovery_rest_cache_control(bool $public_eligible, array $payload): string {
        if (!$public_eligible || hw_discovery_payload_has_viewer_ad_tokens($payload)) {
            return 'private, no-store';
        }
        return 'public, max-age=60, stale-while-revalidate=300';
    }
}

if (!function_exists('hw_home_attach_viewer_promos')) {
    /**
     * Attach viewer-scoped grid promos and sponsored hero slides outside shared cache.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    function hw_home_attach_viewer_promos(array $payload): array {
        $maturity_bucket = function_exists('hw_explore_viewer_maturity_bucket')
            ? hw_explore_viewer_maturity_bucket(get_current_user_id())
            : 'blk_explicit';
        if (function_exists('hw_ad_campaigns_mix_home_hero')) {
            $payload = hw_ad_campaigns_mix_home_hero($payload);
        }
        if (function_exists('hw_discovery_grid_promos')) {
            $payload['promos'] = hw_discovery_grid_promos('home', ['maturity_bucket' => $maturity_bucket]);
        }
        return $payload;
    }
}
