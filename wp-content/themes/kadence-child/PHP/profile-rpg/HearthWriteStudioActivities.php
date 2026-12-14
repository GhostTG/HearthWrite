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
    function hw_studio_outputs_table() {
        global $wpdb;
        return function_exists('hw_table_name') ? hw_table_name('hw_activity_outputs') : $wpdb->prefix . 'hw_activity_outputs';
    }
}

if (!function_exists('hw_studio_activities_install')) {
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
                'title' => __('Piece Distiller', 'default'),
                'export_default' => 'note',
            ],
            'remix_room' => [
                'slug' => 'remix_room',
                'title' => __('Remix Room', 'default'),
                'export_default' => 'chapter',
            ],
            'character_crucible' => [
                'slug' => 'character_crucible',
                'title' => __('Character Crucible', 'default'),
                'export_default' => 'note',
            ],
            'cut_room' => [
                'slug' => 'cut_room',
                'title' => __('The Cut Room', 'default'),
                'export_default' => 'chapter',
            ],
            'epistolary_desk' => [
                'slug' => 'epistolary_desk',
                'title' => __('Epistolary Desk', 'default'),
                'export_default' => 'note',
            ],
            'flow_sprint' => [
                'slug' => 'flow_sprint',
                'title' => __('Flow Sprint', 'default'),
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
    $raw = isset($_POST['payload']) ? wp_unslash($_POST['payload']) : '';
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

add_shortcode('hw_solo_studio', static function () {
    if (!is_user_logged_in()) {
        return '<div class="hw-studio-desk"><p>' . esc_html__('Sign in to open the Solo Writing Studio.', 'default') . '</p></div>';
    }
    $uid = get_current_user_id();
    $css_path = get_stylesheet_directory() . '/CSS/HearthWriteStudioActivities.css';
    if (is_readable($css_path)) {
        wp_enqueue_style(
            'hw-studio-activities',
            get_stylesheet_directory_uri() . '/CSS/HearthWriteStudioActivities.css',
            [],
            (string) filemtime($css_path)
        );
    }

    $catalog = hw_studio_activity_catalog();
    $rounds = hw_studio_distiller_rounds();
    $lenses = hw_studio_remix_lenses();
    $cards = hw_studio_crucible_cards();
    $nonce = wp_create_nonce('hw_studio_nonce');

    $stories = get_posts([
        'post_type' => 'story',
        'post_status' => ['publish', 'draft', 'private'],
        'author' => $uid,
        'posts_per_page' => 50,
    ]);

    global $wpdb;
    $tbl = hw_studio_outputs_table();
    $saved = [];
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl) {
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT id, activity_slug, title, payload_json, exported_story_id, created_at FROM %i WHERE user_id=%d ORDER BY id DESC LIMIT 20',
            $tbl,
            $uid
        ), ARRAY_A);
        $saved = is_array($rows) ? $rows : [];
    }

    ob_start();
    ?>
    <section class="hw-studio-desk" data-hw-studio-desk data-nonce="<?php echo esc_attr($nonce); ?>">
        <header class="hw-studio-desk__head">
            <h2><?php esc_html_e('The Writing Studio', 'default'); ?></h2>
            <nav class="hw-studio-tabs" role="tablist">
                <?php $first = true; foreach ($catalog as $slug => $meta) : ?>
                    <button type="button" class="hw-studio-tab<?php echo $first ? ' is-active' : ''; ?>" role="tab" data-studio-tab="<?php echo esc_attr($slug); ?>">
                        <?php echo esc_html($meta['title']); ?>
                    </button>
                <?php $first = false; endforeach; ?>
            </nav>
        </header>

        <!-- 1. Piece Distiller -->
        <div class="hw-studio-pane is-active" data-studio-pane="piece_distiller">
            <div class="hw-studio-row">
                <input type="text" class="hw-studio-input" data-distiller-name placeholder="<?php esc_attr_e('Component name (e.g. Mara Vance, The Ash Harbor)', 'default'); ?>" />
                <select class="hw-studio-select" data-distiller-type>
                    <option value="character"><?php esc_html_e('Character', 'default'); ?></option>
                    <option value="place"><?php esc_html_e('Place', 'default'); ?></option>
                    <option value="thread"><?php esc_html_e('Thread', 'default'); ?></option>
                    <option value="story"><?php esc_html_e('Story', 'default'); ?></option>
                </select>
            </div>
            <div class="hw-studio-distiller-rounds">
                <?php foreach ($rounds as $r) : ?>
                    <div class="hw-studio-round" data-round-key="<?php echo esc_attr($r['key']); ?>">
                        <span class="hw-studio-round__label"><?php echo esc_html($r['label']); ?></span>
                        <div class="hw-studio-chips">
                            <?php foreach ($r['terms'] as $term) : ?>
                                <button type="button" class="hw-studio-chip" data-term="<?php echo esc_attr($term); ?>"><?php echo esc_html($term); ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="hw-studio-preview" data-distiller-preview></div>
            <button type="button" class="hw-studio-primary" data-studio-save="piece_distiller"><?php esc_html_e('Save Definition Card', 'default'); ?></button>
        </div>

        <!-- 2. Remix Room -->
        <div class="hw-studio-pane" data-studio-pane="remix_room">
            <select class="hw-studio-select" data-remix-lens>
                <?php foreach ($lenses as $lens) : ?>
                    <option value="<?php echo esc_attr($lens); ?>"><?php echo esc_html($lens); ?></option>
                <?php endforeach; ?>
            </select>
            <textarea class="hw-studio-textarea" rows="8" data-studio-text="remix_room" placeholder="<?php esc_attr_e('Paste a paragraph and transform it through the lens above...', 'default'); ?>"></textarea>
            <button type="button" class="hw-studio-primary" data-studio-save="remix_room"><?php esc_html_e('Save Remix', 'default'); ?></button>
        </div>

        <!-- 3. Character Crucible -->
        <div class="hw-studio-pane" data-studio-pane="character_crucible">
            <select class="hw-studio-select" data-crucible-card>
                <?php foreach ($cards as $card) : ?>
                    <option value="<?php echo esc_attr($card); ?>"><?php echo esc_html($card); ?></option>
                <?php endforeach; ?>
            </select>
            <textarea class="hw-studio-textarea" rows="8" data-studio-text="character_crucible" placeholder="<?php esc_attr_e('Write how your character reacts under this pressure...', 'default'); ?>"></textarea>
            <button type="button" class="hw-studio-primary" data-studio-save="character_crucible"><?php esc_html_e('Save Reaction', 'default'); ?></button>
        </div>

        <!-- 4. The Cut Room -->
        <div class="hw-studio-pane" data-studio-pane="cut_room">
            <div class="hw-studio-row">
                <label class="hw-studio-budget"><span><?php esc_html_e('Word ceiling', 'default'); ?></span><input type="number" class="hw-studio-input" data-cut-ceiling value="120" min="20" max="2000" /></label>
                <span class="hw-studio-counter" data-cut-counter>0 / 120</span>
            </div>
            <textarea class="hw-studio-textarea" rows="8" data-studio-text="cut_room" placeholder="<?php esc_attr_e('Distill your scene beneath the word ceiling...', 'default'); ?>"></textarea>
            <button type="button" class="hw-studio-primary" data-studio-save="cut_room"><?php esc_html_e('Save Cut', 'default'); ?></button>
        </div>

        <!-- 5. Epistolary Desk -->
        <div class="hw-studio-pane" data-studio-pane="epistolary_desk">
            <textarea class="hw-studio-textarea" rows="8" data-studio-text="epistolary_desk" placeholder="<?php esc_attr_e('Draft a 2-3 message exchange between two characters...', 'default'); ?>"></textarea>
            <button type="button" class="hw-studio-primary" data-studio-save="epistolary_desk"><?php esc_html_e('Save Exchange', 'default'); ?></button>
        </div>

        <!-- 6. Flow Sprint -->
        <div class="hw-studio-pane" data-studio-pane="flow_sprint">
            <div class="hw-studio-row">
                <button type="button" class="hw-studio-chip" data-sprint-start="600">10m</button>
                <button type="button" class="hw-studio-chip" data-sprint-start="900">15m</button>
                <button type="button" class="hw-studio-chip" data-sprint-start="1500">25m</button>
                <label class="hw-studio-toggle"><input type="checkbox" data-sprint-forward /> <?php esc_html_e('Forward Only', 'default'); ?></label>
                <span class="hw-studio-counter" data-sprint-timer>10:00</span>
            </div>
            <textarea class="hw-studio-textarea" rows="10" data-studio-text="flow_sprint" placeholder="<?php esc_attr_e('Keep moving forward...', 'default'); ?>"></textarea>
            <button type="button" class="hw-studio-primary" data-studio-save="flow_sprint"><?php esc_html_e('Save Sprint Draft', 'default'); ?></button>
        </div>

        <p class="hw-studio-status" data-studio-status aria-live="polite"></p>

        <?php if (!empty($saved)) : ?>
            <div class="hw-studio-archive">
                <h3><?php esc_html_e('Saved Outputs', 'default'); ?></h3>
                <div class="hw-studio-archive__list">
                    <?php foreach ($saved as $s) : ?>
                        <article class="hw-studio-saved" data-output-id="<?php echo (int) $s['id']; ?>">
                            <div>
                                <strong><?php echo esc_html((string) $s['title']); ?></strong>
                                <span class="hw-studio-saved__meta"><?php echo esc_html((string) ($catalog[$s['activity_slug']]['title'] ?? $s['activity_slug'])); ?></span>
                            </div>
                            <?php if (!empty($stories)) : ?>
                                <div class="hw-studio-saved__export">
                                    <select class="hw-studio-select" data-export-story>
                                        <?php foreach ($stories as $st) : ?>
                                            <option value="<?php echo (int) $st->ID; ?>"><?php echo esc_html((string) $st->post_title); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="button" class="hw-studio-chip" data-studio-export="<?php echo (int) $s['id']; ?>"><?php esc_html_e('Export to Story Manager', 'default'); ?></button>
                                </div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <script>
        (function () {
          var desk = document.querySelector('[data-hw-studio-desk]');
          if (!desk || desk.dataset.bound) return;
          desk.dataset.bound = '1';
          var picks = {};
          var sprintId = null;

          desk.addEventListener('click', function (ev) {
            var tab = ev.target && ev.target.closest('[data-studio-tab]');
            if (tab) {
              var slug = tab.getAttribute('data-studio-tab');
              desk.querySelectorAll('[data-studio-tab]').forEach(function (t) { t.classList.toggle('is-active', t === tab); });
              desk.querySelectorAll('[data-studio-pane]').forEach(function (p) { p.classList.toggle('is-active', p.getAttribute('data-studio-pane') === slug); });
              return;
            }
            var chip = ev.target && ev.target.closest('[data-round-key] [data-term]');
            if (chip) {
              var round = chip.closest('[data-round-key]');
              var key = round.getAttribute('data-round-key');
              picks[key] = chip.getAttribute('data-term');
              round.querySelectorAll('[data-term]').forEach(function (c) { c.classList.toggle('is-selected', c === chip); });
              var prev = desk.querySelector('[data-distiller-preview]');
              if (prev) {
                prev.textContent = Object.keys(picks).map(function (k) { return k.charAt(0).toUpperCase() + k.slice(1) + ': ' + picks[k]; }).join(' · ');
              }
              return;
            }
            var sp = ev.target && ev.target.closest('[data-sprint-start]');
            if (sp) {
              if (sprintId) clearInterval(sprintId);
              var secs = parseInt(sp.getAttribute('data-sprint-start'), 10) || 600;
              var tm = desk.querySelector('[data-sprint-timer]');
              sprintId = setInterval(function () {
                secs = Math.max(0, secs - 1);
                var m = String(Math.floor(secs / 60)).padStart(2, '0');
                var s = String(secs % 60).padStart(2, '0');
                if (tm) tm.textContent = m + ':' + s;
                if (secs <= 0) clearInterval(sprintId);
              }, 1000);
              return;
            }
            var saveBtn = ev.target && ev.target.closest('[data-studio-save]');
            if (saveBtn) {
              var act = saveBtn.getAttribute('data-studio-save');
              var status = desk.querySelector('[data-studio-status]');
              var payload = {};
              var title = '';
              if (act === 'piece_distiller') {
                var nm = desk.querySelector('[data-distiller-name]');
                var tp = desk.querySelector('[data-distiller-type]');
                title = (nm && nm.value ? nm.value.trim() : 'Piece Definition');
                payload = { component_type: tp ? tp.value : 'character', picks: picks, summary: Object.keys(picks).map(function (k) { return k + ': ' + picks[k]; }).join(' · ') };
              } else {
                var ta = desk.querySelector('[data-studio-text="' + act + '"]');
                payload = { text: ta ? ta.value : '' };
              }
              var fd = new FormData();
              fd.append('action', 'hw_studio_activity_save');
              fd.append('activity_slug', act);
              fd.append('title', title);
              fd.append('payload', JSON.stringify(payload));
              fd.append('nonce', desk.getAttribute('data-nonce') || '');
              fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, { method: 'POST', credentials: 'same-origin', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                  if (status) status.textContent = (j && j.success) ? ('Saved' + (j.data.xp_granted ? ' · +' + j.data.xp_granted + ' XP' : '')) : 'Unable to save.';
                });
              return;
            }
            var expBtn = ev.target && ev.target.closest('[data-studio-export]');
            if (expBtn) {
              var card = expBtn.closest('[data-output-id]');
              var sel = card ? card.querySelector('[data-export-story]') : null;
              var fd2 = new FormData();
              fd2.append('action', 'hw_studio_activity_export');
              fd2.append('output_id', expBtn.getAttribute('data-studio-export'));
              fd2.append('story_id', sel ? sel.value : '0');
              fd2.append('nonce', desk.getAttribute('data-nonce') || '');
              fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, { method: 'POST', credentials: 'same-origin', body: fd2 })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                  expBtn.textContent = (j && j.success) ? 'Exported' : 'Error';
                });
            }
          });

          var cutTa = desk.querySelector('[data-studio-text="cut_room"]');
          if (cutTa) {
            cutTa.addEventListener('input', function () {
              var ceil = parseInt((desk.querySelector('[data-cut-ceiling]') || {}).value, 10) || 120;
              var words = cutTa.value.trim() ? cutTa.value.trim().split(/\s+/).length : 0;
              var ctr = desk.querySelector('[data-cut-counter]');
              if (ctr) ctr.textContent = words + ' / ' + ceil;
            });
          }

          var spTa = desk.querySelector('[data-studio-text="flow_sprint"]');
          if (spTa) {
            spTa.addEventListener('keydown', function (ev) {
              var fwd = desk.querySelector('[data-sprint-forward]');
              if (fwd && fwd.checked && (ev.key === 'Backspace' || ev.key === 'Delete')) {
                ev.preventDefault();
              }
            });
          }
        })();
        </script>
    </section>
    <?php
    return (string) ob_get_clean();
});
