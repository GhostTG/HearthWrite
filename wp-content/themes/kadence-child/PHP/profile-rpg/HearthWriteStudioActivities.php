<?php
/**
 * Gamification v4 Phase 4 — Solo Writing Activities ("The Studio").
 *
 * Launch MVP 6 (100% solo, zero AI-generated stories, zero RPG/performance grading):
 * 1. Piece Distiller    — 6-round curated literary term selection -> Definition Card
 * 2. Remix Room         — Transform a paragraph through a chosen craft lens
 * 3. Character Crucible — Draw a human-authored pressure card & write a concrete reaction
 * 4. The Cut Room       — Trim prose under a live word-ceiling budget bar
 * 5. Epistolary Desk    — 2-3 message voice-contrast exchange between two characters
 * 6. Flow Sprint        — Calm timed draft with optional Forward-Only (no-backspace) mode
 *
 * Firewall rules:
 * - Saves privately to hw_activity_outputs with 1-click Story Manager export.
 * - Awards capped discovery XP only: studio_activity_first (+10 lifetime once per slug)
 *   and studio_activity_weekly (+8 activity once per ISO week).
 * - Never writes to craft-study evidence tables or grants verified proof medallions.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_STUDIO_ACTIVITIES_DB_VERSION')) {
    define('HW_STUDIO_ACTIVITIES_DB_VERSION', 1);
}

/* ============================================================
   TABLE & SCHEMA INSTALLER
============================================================ */

if (!function_exists('hw_studio_outputs_table')) {
    /**
     * @return mixed
     */
    function hw_studio_outputs_table() {
        global $wpdb;
        return function_exists('hw_table_name') ? hw_table_name('hw_activity_outputs') : $wpdb->prefix . 'hw_activity_outputs';
    }
}

if (!function_exists('hw_studio_activities_install')) {
    /**
     * @return void
     */
    function hw_studio_activities_install() {
        $ver = (int) get_option('hw_studio_activities_db_version', 0);
        if ($ver >= HW_STUDIO_ACTIVITIES_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $tbl = hw_studio_outputs_table();

        dbDelta("CREATE TABLE {$tbl} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            activity_slug VARCHAR(48) NOT NULL,
            title VARCHAR(180) NOT NULL DEFAULT '',
            payload_json LONGTEXT NOT NULL,
            exported_story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            exported_ref VARCHAR(64) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY user_created (user_id, created_at),
            KEY user_activity (user_id, activity_slug)
        ) {$charset};");

        update_option('hw_studio_activities_db_version', HW_STUDIO_ACTIVITIES_DB_VERSION, false);
    }
}

/* ============================================================
   MVP 6 CATALOG, PIECE DISTILLER ROUNDS & PURE HELPERS
============================================================ */

if (!function_exists('hw_studio_activity_catalog')) {
    /**
     * Canonical MVP 6 launch activities.
     *
     * @return array<string, array{slug:string,title:string,export_default:'note'|'chapter'}>
     */
    function hw_studio_activity_catalog() {
        return [
            'piece_distiller' => [
                'slug' => 'piece_distiller',
                'title' => __('Word Match', 'default'),
                'export_default' => 'note',
            ],
            'remix_room' => [
                'slug' => 'remix_room',
                'title' => __('Scene Remix', 'default'),
                'export_default' => 'chapter',
            ],
            'character_crucible' => [
                'slug' => 'character_crucible',
                'title' => __('Tough Spot', 'default'),
                'export_default' => 'note',
            ],
            'cut_room' => [
                'slug' => 'cut_room',
                'title' => __('Tighten Up', 'default'),
                'export_default' => 'chapter',
            ],
            'epistolary_desk' => [
                'slug' => 'epistolary_desk',
                'title' => __('Back & Forth', 'default'),
                'export_default' => 'note',
            ],
            'flow_sprint' => [
                'slug' => 'flow_sprint',
                'title' => __('Writing Sprint', 'default'),
                'export_default' => 'chapter',
            ],
        ];
    }
}

if (!function_exists('hw_studio_distiller_rounds')) {
    /**
     * 6 curated literary definition rounds for Piece Distiller.
     *
     * @return list<array{key:string,label:string,terms:list<string>}>
     */
    function hw_studio_distiller_rounds() {
        return [
            [
                'key' => 'presence',
                'label' => __('Presence', 'default'),
                'terms' => ['Commanding', 'Elusive', 'Weathered', 'Luminous', 'Guarded', 'Volatile'],
            ],
            [
                'key' => 'undercurrent',
                'label' => __('Undercurrent', 'default'),
                'terms' => ['Quiet dread', 'Buried devotion', 'Restless ambition', 'Old guilt', 'Dry irony', 'Defiant hope'],
            ],
            [
                'key' => 'cadence',
                'label' => __('Cadence', 'default'),
                'terms' => ['Measured', 'Clipped', 'Languid', 'Staccato', 'Tidal', 'Relentless'],
            ],
            [
                'key' => 'fracture',
                'label' => __('Fracture', 'default'),
                'terms' => ['Split loyalty', 'Unspoken debt', 'Eroding trust', 'Borrowed identity', 'Fading authority', 'Unfinished vow'],
            ],
            [
                'key' => 'atmosphere',
                'label' => __('Atmosphere', 'default'),
                'terms' => ['Salt & iron', 'Candlelit hush', 'Dust & parchment', 'Rain-slick stone', 'Kiln warmth', 'Cold glass'],
            ],
            [
                'key' => 'anchor',
                'label' => __('Anchor', 'default'),
                'terms' => ['Kept promise', 'Inherited key', 'Marked map', 'Single witness', 'Unopened letter', 'Tended hearth'],
            ],
        ];
    }
}

if (!function_exists('hw_studio_remix_lenses')) {
    /** @return list<string> */
    function hw_studio_remix_lenses() {
        return [
            'Cut 35% of the words without losing tension',
            'Shift into close first-person POV',
            'Strip every adjective and rely on verbs & nouns',
            'Rewrite with hidden hostility beneath polite speech',
            'Carry the entire scene through physical action beats',
        ];
    }
}

if (!function_exists('hw_studio_crucible_cards')) {
    /** @return list<string> */
    function hw_studio_crucible_cards() {
        return [
            'Someone they trust asks them to cover up a small lie that will hurt a stranger.',
            'They discover an object that proves their proudest memory is false.',
            'A rival offers the exact help they need—on the condition nobody ever learns who gave it.',
            'They have ten minutes to choose what single item to save before abandoning a familiar place.',
            'An old ally returns asking for a debt to be repaid at the worst possible moment.',
            'They overhear someone defending them using a version of events that never happened.',
        ];
    }
}

if (!function_exists('hw_studio_build_distiller_card')) {
    /**
     * Synthesize a crisp Piece Distiller Definition Card from selected round terms.
     *
     * @param string              $component_name
     * @param string              $component_type 'character'|'place'|'thread'|'story'
     * @param array<string,string> $picks         Map of round_key => chosen term
     * @return array{title:string,summary:string,picks:array<string,string>,rounds_completed:int}
     */
    function hw_studio_build_distiller_card($component_name, $component_type, array $picks) {
        $name = trim((string) $component_name);
        if ($name === '') {
            $name = __('Untitled Piece', 'default');
        }
        $type = sanitize_key((string) $component_type);
        if (!in_array($type, ['character', 'place', 'thread', 'story'], true)) {
            $type = 'character';
        }

        $clean_picks = [];
        $lines = [];
        foreach (hw_studio_distiller_rounds() as $r) {
            $k = $r['key'];
            $val = isset($picks[$k]) ? trim((string) $picks[$k]) : '';
            if ($val !== '') {
                $clean_picks[$k] = $val;
                $lines[] = $r['label'] . ': ' . $val;
            }
        }

        return [
            'title' => $name . ' (' . ucfirst($type) . ')',
            'summary' => implode(' · ', $lines),
            'picks' => $clean_picks,
            'rounds_completed' => count($clean_picks),
        ];
    }
}

if (!function_exists('hw_studio_output_is_meaningful')) {
    /**
     * Anti-spam gate for capped discovery XP.
     * Piece Distiller requires >= 4 chosen rounds; prose activities require >= 30 words.
     *
     * @param string              $activity_slug
     * @param array<string,mixed> $payload
     * @return mixed
     */
    function hw_studio_output_is_meaningful($activity_slug, array $payload) {
        $slug = sanitize_key((string) $activity_slug);
        if ($slug === 'piece_distiller') {
            $picks = isset($payload['picks']) && is_array($payload['picks']) ? $payload['picks'] : [];
            $filled = 0;
            foreach ($picks as $v) {
                if (trim((string) $v) !== '') {
                    $filled += 1;
                }
            }
            return $filled >= 4;
        }
        $text = trim((string) ($payload['text'] ?? ''));
        if ($text === '' && !empty($payload['messages']) && is_array($payload['messages'])) {
            $text = trim(implode(' ', array_map('strval', $payload['messages'])));
        }
        return str_word_count(strip_tags($text)) >= 30;
    }
}

/* ============================================================
   PERSISTENCE, DISCOVERY XP & 1-CLICK STORY MANAGER EXPORT
============================================================ */

if (!function_exists('hw_studio_activity_save')) {
    /**
     * Save a private Solo Studio output and award capped discovery XP if meaningful.
     *
     * @param array<string,mixed> $payload
     * @return array{ok:bool,id?:int,xp_granted?:int,message?:string}
     * @param mixed $activity_slug
     * @param mixed $title
     * @param mixed $user_id
     */
    function hw_studio_activity_save($user_id, $activity_slug, $title, array $payload) {
        $user_id = absint($user_id);
        $slug = sanitize_key((string) $activity_slug);
        $catalog = hw_studio_activity_catalog();
        if ($user_id <= 0 || !isset($catalog[$slug])) {
            return ['ok' => false, 'message' => __('Invalid studio activity.', 'default')];
        }

        $clean_title = sanitize_text_field((string) $title);
        if ($clean_title === '') {
            $clean_title = (string) $catalog[$slug]['title'];
        }

        global $wpdb;
        $tbl = hw_studio_outputs_table();
        $ok = $wpdb->insert(
            $tbl,
            [
                'user_id' => $user_id,
                'activity_slug' => $slug,
                'title' => $clean_title,
                'payload_json' => wp_json_encode($payload),
                'exported_story_id' => 0,
                'exported_ref' => '',
                'created_at' => current_time('mysql'),
            ],
            ['%d', '%s', '%s', '%s', '%d', '%s', '%s']
        );
        if ($ok === false) {
            return ['ok' => false, 'message' => __('Could not save output.', 'default')];
        }
        $output_id = (int) $wpdb->insert_id;

        $xp_granted = 0;
        if (hw_studio_output_is_meaningful($slug, $payload) && function_exists('hw_gam_award')) {
            $first = hw_gam_award($user_id, 'author', 'studio_activity_first', 'act_first_' . $slug);
            $xp_granted += (int) ($first['granted'] ?? 0);

            $iso_week = current_time('oW');
            $weekly = hw_gam_award($user_id, 'author', 'studio_activity_weekly', 'act_wk_' . $iso_week);
            $xp_granted += (int) ($weekly['granted'] ?? 0);
        }

        return [
            'ok' => true,
            'id' => $output_id,
            'xp_granted' => $xp_granted,
        ];
    }
}

if (!function_exists('hw_studio_activity_export_to_story_manager')) {
    /**
     * 1-click Export of a saved Studio output into the author's Story Manager story
     * (either as a draft Chapter or as a Story Manager Note).
     *
     * @return array{ok:bool,exported_ref?:string,message?:string}
     * @param mixed $mode
     * @param mixed $output_id
     * @param mixed $story_id
     * @param mixed $user_id
     */
    function hw_studio_activity_export_to_story_manager($user_id, $output_id, $story_id, $mode = '') {
        $user_id = absint($user_id);
        $output_id = absint($output_id);
        $story_id = absint($story_id);
        if ($user_id <= 0 || $output_id <= 0 || $story_id <= 0) {
            return ['ok' => false, 'message' => __('Select a story to export into.', 'default')];
        }

        $story = get_post($story_id);
        if (!$story || $story->post_type !== 'story' || (int) $story->post_author !== $user_id) {
            return ['ok' => false, 'message' => __('You do not own that story.', 'default')];
        }

        global $wpdb;
        $tbl = hw_studio_outputs_table();
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE id=%d AND user_id=%d LIMIT 1',
            $tbl,
            $output_id,
            $user_id
        ), ARRAY_A);
        if (!is_array($row)) {
            return ['ok' => false, 'message' => __('Saved output not found.', 'default')];
        }

        $catalog = hw_studio_activity_catalog();
        $slug = (string) $row['activity_slug'];
        $export_mode = in_array($mode, ['note', 'chapter'], true)
            ? $mode
            : (string) ($catalog[$slug]['export_default'] ?? 'note');

        $payload = json_decode((string) $row['payload_json'], true);
        $payload = is_array($payload) ? $payload : [];
        $body = trim((string) ($payload['summary'] ?? $payload['text'] ?? ''));
        if ($body === '' && !empty($payload['messages']) && is_array($payload['messages'])) {
            $body = implode("\n\n", array_map('strval', $payload['messages']));
        }
        $title = (string) ($row['title'] ?: ($catalog[$slug]['title'] ?? 'Studio Note'));

        $exported_ref = '';
        if ($export_mode === 'chapter') {
            $ch_id = wp_insert_post([
                'post_type' => 'chapter',
                'post_status' => 'draft',
                'post_author' => $user_id,
                'post_title' => $title,
                'post_content' => wp_kses_post(wpautop($body)),
            ], true);
            if (is_wp_error($ch_id)) {
                return ['ok' => false, 'message' => __('Could not create draft chapter.', 'default')];
            }
            update_post_meta((int) $ch_id, 'story', $story_id);
            $exported_ref = 'chapter:' . (int) $ch_id;
        } else {
            $notes_tbl = function_exists('hw_table_name') ? hw_table_name('hw_sm_notes') : ($wpdb->prefix . 'hw_sm_notes');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $notes_tbl)) === $notes_tbl) {
                $wpdb->insert(
                    $notes_tbl,
                    [
                        'story_id' => $story_id,
                        'author_id' => $user_id,
                        'title' => $title,
                        'body' => $body,
                        'created_at' => current_time('mysql'),
                        'updated_at' => current_time('mysql'),
                    ],
                    ['%d', '%d', '%s', '%s', '%s', '%s']
                );
                $exported_ref = 'note:' . (int) $wpdb->insert_id;
            } else {
                $exported_ref = 'story_meta:' . $story_id;
                add_post_meta($story_id, 'hw_studio_exported_note', ['title' => $title, 'body' => $body, 'at' => time()]);
            }
        }

        $wpdb->update(
            $tbl,
            ['exported_story_id' => $story_id, 'exported_ref' => $exported_ref],
            ['id' => $output_id, 'user_id' => $user_id],
            ['%d', '%s'],
            ['%d', '%d']
        );

        return ['ok' => true, 'exported_ref' => $exported_ref];
    }
}

/* ============================================================
   AJAX HANDLERS & [hw_solo_studio] SHORTCODE
============================================================ */

add_action('wp_ajax_hw_studio_activity_save', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'hw_studio_nonce') && !wp_verify_nonce($nonce, 'hw_story_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'default')], 403);
    }
    $slug = isset($_POST['activity_slug']) ? sanitize_key(wp_unslash($_POST['activity_slug'])) : '';
    $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
    // JSON (or array) body: decoded and shape-checked below, stored via wp_json_encode().
    $raw = isset($_POST['payload'])
        ? filter_var(wp_unslash($_POST['payload']), FILTER_UNSAFE_RAW, is_array($_POST['payload']) ? FILTER_REQUIRE_ARRAY : 0)
        : '';
    $payload = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : []);
    if (!is_array($payload)) {
        $payload = [];
    }
    $res = hw_studio_activity_save(get_current_user_id(), $slug, $title, $payload);
    if (empty($res['ok'])) {
        wp_send_json_error($res, 400);
    }
    wp_send_json_success($res);
});

add_action('wp_ajax_hw_studio_activity_export', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'hw_studio_nonce') && !wp_verify_nonce($nonce, 'hw_story_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'default')], 403);
    }
    $output_id = isset($_POST['output_id']) ? absint($_POST['output_id']) : 0;
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : '';
    $res = hw_studio_activity_export_to_story_manager(get_current_user_id(), $output_id, $story_id, $mode);
    if (empty($res['ok'])) {
        wp_send_json_error($res, 400);
    }
    wp_send_json_success($res);
});

add_action('wp_ajax_hw_studio_activity_delete', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'hw_studio_nonce') && !wp_verify_nonce($nonce, 'hw_story_nonce')) {
        wp_send_json_error(['message' => __('Invalid security token.', 'default')], 403);
    }
    $output_id = isset($_POST['output_id']) ? absint($_POST['output_id']) : 0;
    if ($output_id <= 0) {
        wp_send_json_error(['message' => __('Invalid output ID.', 'default')], 400);
    }
    global $wpdb;
    $wpdb->delete(hw_studio_outputs_table(), ['id' => $output_id, 'user_id' => get_current_user_id()], ['%d', '%d']);
    wp_send_json_success(['deleted' => $output_id]);
});

if (function_exists('add_shortcode')) {
add_shortcode('hw_solo_studio', static function () {
    if (!is_user_logged_in()) {
        return '<div class="hw-studio-desk"><p>' . esc_html__('Sign in to open the Solo Writing Studio.', 'default') . '</p></div>';
    }
    if (function_exists('hw_frontend_enqueue_island')) {
        hw_frontend_enqueue_island('solo-studio');
    }
    $uid = get_current_user_id();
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
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl) {
        $saved_count = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE user_id=%d',
            $tbl,
            $uid
        ));
    }

    $boot = [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => $nonce,
        'savedCount' => $saved_count,
        'stories' => $stories_payload,
        'components' => array_slice($components_payload, 0, 40),
    ];

    return '<div id="hw-solo-studio-root" data-hw-island="solo-studio"></div>'
        . '<script>window.__HW_SOLO_STUDIO__=' . wp_json_encode($boot) . ';</script>';
});
}
