<?php
/**
 * Weekly Prompt auto-rotation — catalog + ensure-active when the schedule queue is empty.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Tre-locked Weekly Prompt texts used when the site auto-starts the next week.
 *
 * Each auto-start creates a **new** prompt post (same title is fine) so prior
 * weeks’ submissions and votes stay attached to their original prompt_id.
 *
 * @return list<array{title:string,content:string,excerpt:string,theme:string}>
 */
function hw_arena_rotation_catalog() {
    $catalog = [
        [
            'title'   => 'The Last Message',
            'content' => "You receive a message from someone you haven't heard from in years.\n\nThe message contains only three words:\n\n\"Don't come home.\"\n\nWrite what happens next.",
            'excerpt' => "You receive a message from someone you haven't heard from in years. The message contains only three words: \"Don't come home.\"",
            'theme'   => 'Mystery / suspense',
        ],
        [
            'title'   => 'The Thing They Left Behind',
            'content' => "Someone you know has disappeared.\n\nThey left behind one object that makes no sense.\n\nWhy did they leave it, and what does it mean?",
            'excerpt' => 'Someone you know has disappeared. They left behind one object that makes no sense.',
            'theme'   => 'Mystery',
        ],
        [
            'title'   => 'An Ordinary Day',
            'content' => 'Write about an ordinary day in the life of someone whose life is anything but ordinary.',
            'excerpt' => 'Write about an ordinary day in the life of someone whose life is anything but ordinary.',
            'theme'   => 'Character study',
        ],
        [
            'title'   => 'The Wrong Door',
            'content' => "You've lived in the same place for years.\n\nToday, you discover a door you've never seen before.\n\nIt is unlocked.",
            'excerpt' => "You've lived in the same place for years. Today, you discover a door you've never seen before. It is unlocked.",
            'theme'   => 'Suspense',
        ],
    ];

    /**
     * @param list<array{title:string,content:string,excerpt:string,theme:string}> $catalog
     */
    $filtered = apply_filters('hw_arena_rotation_catalog', $catalog);
    if (!is_array($filtered) || $filtered === []) {
        return $catalog;
    }
    $out = [];
    foreach ($filtered as $row) {
        if (!is_array($row)) {
            continue;
        }
        $title = trim((string) ($row['title'] ?? ''));
        $content = trim((string) ($row['content'] ?? ''));
        if ($title === '' || $content === '') {
            continue;
        }
        $out[] = [
            'title'   => $title,
            'content' => $content,
            'excerpt' => trim((string) ($row['excerpt'] ?? '')),
            'theme'   => trim((string) ($row['theme'] ?? '')),
        ];
    }
    return $out !== [] ? $out : $catalog;
}

/**
 * Index of the next catalog entry after $last_title (wraps). Unknown title → 0.
 *
 * @param list<array{title:string,content?:string,excerpt?:string,theme?:string}> $catalog
 * @param string                                                                   $last_title
 * @return int
 */
function hw_arena_rotation_next_index(array $catalog, $last_title) {
    $n = count($catalog);
    if ($n === 0) {
        return 0;
    }
    $last_title = (string) $last_title;
    foreach ($catalog as $i => $row) {
        if (!is_array($row)) {
            continue;
        }
        if ((string) ($row['title'] ?? '') === $last_title) {
            return ((int) $i + 1) % $n;
        }
    }
    return 0;
}

/**
 * True when any published prompt is still in `scheduled` (future or due).
 * Admin-scheduled rows must win over auto-rotation.
 *
 * @phpstan-impure
 */
function hw_arena_has_scheduled_prompt(): bool {
    if (!defined('HW_ARENA_CPT')) {
        return false;
    }
    $ids = get_posts([
        'post_type' => HW_ARENA_CPT,
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'meta_key' => 'hw_prompt_status',
        'meta_value' => 'scheduled',
        'fields' => 'ids',
    ]);
    return !empty($ids);
}

/**
 * Most recently started prompt among active/closed/archived (for rotation order).
 *
 * @return WP_Post|null
 */
function hw_arena_latest_started_prompt() {
    if (!defined('HW_ARENA_CPT')) {
        return null;
    }
    $posts = get_posts([
        'post_type' => HW_ARENA_CPT,
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'meta_query' => [
            [
                'key' => 'hw_prompt_status',
                'value' => ['active', 'closed', 'archived'],
                'compare' => 'IN',
            ],
        ],
        'meta_key' => 'hw_prompt_starts_at',
        'orderby' => 'meta_value',
        'meta_type' => 'DATETIME',
        'order' => 'DESC',
    ]);
    return !empty($posts[0]) && $posts[0] instanceof WP_Post ? $posts[0] : null;
}

/**
 * Create a new Weekly Prompt post from a rotation catalog row and activate it.
 *
 * @param array{title:string,content:string,excerpt?:string,theme?:string} $entry
 * @return int New prompt post ID, or 0 on failure.
 */
function hw_arena_start_rotation_prompt(array $entry) {
    if (!defined('HW_ARENA_CPT') || !function_exists('hw_arena_activate_prompt')) {
        return 0;
    }
    $title = trim((string) ($entry['title'] ?? ''));
    $content = (string) ($entry['content'] ?? '');
    if ($title === '' || trim($content) === '') {
        return 0;
    }

    $cfg = function_exists('hw_arena_config') ? hw_arena_config() : [];
    $days = max(1, (int) ($cfg['rotation_duration_days'] ?? 7));
    $now_ts = current_time('timestamp');
    $starts = wp_date('Y-m-d H:i:s', $now_ts);
    $ends = wp_date('Y-m-d H:i:s', $now_ts + ($days * DAY_IN_SECONDS));

    $id = wp_insert_post([
        'post_type'    => HW_ARENA_CPT,
        'post_status'  => 'publish',
        'post_title'   => $title,
        'post_content' => $content,
        'post_excerpt' => (string) ($entry['excerpt'] ?? ''),
        'post_author'  => 1,
    ], true);
    if (is_wp_error($id) || (int) $id <= 0) {
        return 0;
    }
    $id = (int) $id;

    update_post_meta($id, 'hw_prompt_starts_at', $starts);
    update_post_meta($id, 'hw_prompt_ends_at', $ends);
    update_post_meta($id, 'hw_prompt_theme', (string) ($entry['theme'] ?? ''));
    update_post_meta($id, 'hw_prompt_voting_enabled', 1);
    update_post_meta($id, 'hw_prompt_leaderboard_enabled', 1);
    update_post_meta($id, 'hw_prompt_points_enabled', 1);
    update_post_meta($id, 'hw_prompt_status', 'scheduled');

    if (!hw_arena_activate_prompt($id)) {
        return 0;
    }
    return $id;
}

/**
 * When nothing is active and nothing is scheduled, start the next rotation week.
 *
 * @return int Active prompt ID after ensure (0 if still none).
 */
function hw_arena_ensure_active_prompt() {
    if (!defined('HW_ARENA_CPT')) {
        return 0;
    }
    $active = function_exists('hw_arena_get_active_prompt')
        ? hw_arena_get_active_prompt()
        : null;
    if ($active instanceof WP_Post) {
        return (int) $active->ID;
    }
    // Prefer any admin-scheduled prompt over inventing a rotation week.
    if (hw_arena_has_scheduled_prompt()) {
        return 0;
    }

    $catalog = hw_arena_rotation_catalog();
    if ($catalog === []) {
        return 0;
    }

    if (get_transient('hw_arena_rotating')) {
        return 0;
    }
    set_transient('hw_arena_rotating', 1, 30);

    // Re-check after the lock — another request may have started a week.
    $active = function_exists('hw_arena_get_active_prompt')
        ? hw_arena_get_active_prompt()
        : null;
    if ($active instanceof WP_Post) {
        delete_transient('hw_arena_rotating');
        return (int) $active->ID;
    }
    if (hw_arena_has_scheduled_prompt()) {
        delete_transient('hw_arena_rotating');
        return 0;
    }

    $last = hw_arena_latest_started_prompt();
    $last_title = $last instanceof WP_Post ? get_the_title($last) : '';
    $idx = hw_arena_rotation_next_index($catalog, $last_title);
    $entry = $catalog[$idx] ?? $catalog[0];
    $new_id = hw_arena_start_rotation_prompt($entry);
    delete_transient('hw_arena_rotating');
    return $new_id > 0 ? $new_id : 0;
}

/**
 * Heal an empty queue on the Weekly Prompt hub / home without waiting for cron.
 */
function hw_arena_maybe_ensure_active_on_front(): void {
    if (is_admin()) {
        return;
    }
    $on_hub = function_exists('hw_arena_is_page') && hw_arena_is_page();
    $on_home = function_exists('is_front_page') && (is_front_page() || is_home());
    if (!$on_hub && !$on_home) {
        return;
    }
    hw_arena_ensure_active_prompt();
}
add_action('wp', 'hw_arena_maybe_ensure_active_on_front', 5);
