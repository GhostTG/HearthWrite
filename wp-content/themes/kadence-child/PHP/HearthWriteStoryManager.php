<?php
/**
 * Story Manager — planning records for one story inside Author Studio.
 *
 * Characters, locations, plot threads, notes, and the links between them.
 * Chapter bodies stay on the chapter CPT.
 */
if (!defined('ABSPATH')) {
    exit;
}

$hw_story_manager_workspace = __DIR__ . '/HearthWriteStoryManagerWorkspace.php';
if (is_readable($hw_story_manager_workspace)) {
    require_once $hw_story_manager_workspace;
}

if (!defined('HW_STORY_MANAGER_DB_VERSION')) {
    define('HW_STORY_MANAGER_DB_VERSION', '1');
}

if (!function_exists('hw_story_manager_react_enabled')) {
    /**
     * On by default. QA: ?hw_ui=php|react. Constant: HW_STORY_MANAGER_REACT.
     */
    function hw_story_manager_react_enabled() {
        if (function_exists('hw_react_flag_enabled')) {
            return hw_react_flag_enabled('HW_STORY_MANAGER_REACT', 'hw_story_manager_react_enabled');
        }
        return true;
    }
}

if (!function_exists('hw_story_manager_focus_enabled')) {
    /**
     * Focus writing shell (dedicated /studio/write/ route). Default ON for develop/smoke.
     * Override: define('HW_STORY_MANAGER_FOCUS', false) or filter hw_story_manager_focus_enabled.
     * QA: ?hw_sm_focus=0|1
     */
    function hw_story_manager_focus_enabled() {
        if (isset($_GET['hw_sm_focus'])) {
            $v = sanitize_key((string) wp_unslash($_GET['hw_sm_focus']));
            if ($v === '0' || $v === 'off' || $v === 'false') {
                return false;
            }
            if ($v === '1' || $v === 'on' || $v === 'true') {
                return true;
            }
        }
        if (defined('HW_STORY_MANAGER_FOCUS')) {
            return (bool) HW_STORY_MANAGER_FOCUS;
        }
        return (bool) apply_filters('hw_story_manager_focus_enabled', true);
    }
}

if (!function_exists('hw_story_manager_manage_url')) {
    function hw_story_manager_manage_url($story_id) {
        $story_id = (int) $story_id;
        $query = $story_id > 0 ? ['story_id' => $story_id] : [];
        if (function_exists('hw_author_dashboard_panel_url')) {
            return hw_author_dashboard_panel_url('manage', $query);
        }
        return add_query_arg(array_merge(['hw_dashboard' => 'manage'], $query), home_url('/studio/'));
    }
}

if (!function_exists('hw_story_manager_focus_url')) {
    function hw_story_manager_focus_url($story_id) {
        $story_id = (int) $story_id;
        $base = function_exists('hw_get_page_url_by_path')
            ? (string) hw_get_page_url_by_path('studio/write', '/studio/write/')
            : '';
        if ($base === '') {
            $base = home_url('/studio/write/');
        }
        return $story_id > 0 ? add_query_arg(['story_id' => $story_id], $base) : $base;
    }
}

if (!function_exists('hw_story_manager_is_write_page')) {
    function hw_story_manager_is_write_page() {
        if (is_admin()) {
            return false;
        }
        if (!is_page()) {
            return false;
        }
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return false;
        }
        if (has_shortcode((string) $post->post_content, 'hearthwrite_story_focus')) {
            return true;
        }
        return $post->post_name === 'write' && $post->post_parent > 0;
    }
}

if (!function_exists('hw_story_manager_table')) {
    function hw_story_manager_table($suffix) {
        return hw_table_name($suffix);
    }
}

if (!function_exists('hw_story_manager_install')) {
    function hw_story_manager_install() {
        if (get_option('hw_story_manager_db_v') === HW_STORY_MANAGER_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        $entities = hw_story_manager_table('hw_story_manager_entities');
        dbDelta("CREATE TABLE {$entities} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            entity_type VARCHAR(32) NOT NULL DEFAULT '',
            parent_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            name VARCHAR(191) NOT NULL DEFAULT '',
            summary TEXT NULL,
            body LONGTEXT NULL,
            media_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(32) NOT NULL DEFAULT '',
            sort_order INT NOT NULL DEFAULT 0,
            attrs LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_story_type_status (story_id, entity_type, status),
            KEY idx_parent (parent_id)
        ) {$charset};");

        $notes = hw_story_manager_table('hw_story_manager_notes');
        dbDelta("CREATE TABLE {$notes} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            title VARCHAR(191) NOT NULL DEFAULT '',
            body LONGTEXT NULL,
            category VARCHAR(32) NOT NULL DEFAULT 'general',
            note_state VARCHAR(16) NOT NULL DEFAULT 'open',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_story_state (story_id, note_state)
        ) {$charset};");

        $links = hw_story_manager_table('hw_story_manager_links');
        dbDelta("CREATE TABLE {$links} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            from_kind VARCHAR(16) NOT NULL DEFAULT '',
            from_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            to_kind VARCHAR(16) NOT NULL DEFAULT '',
            to_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            link_role VARCHAR(32) NOT NULL DEFAULT '',
            PRIMARY KEY (id),
            UNIQUE KEY uniq_link (story_id, from_kind, from_id, to_kind, to_id, link_role),
            KEY idx_story_from (story_id, from_kind, from_id),
            KEY idx_story_to (story_id, to_kind, to_id)
        ) {$charset};");

        update_option('hw_story_manager_db_v', HW_STORY_MANAGER_DB_VERSION, false);
    }
}

if (!function_exists('hw_story_manager_require_author')) {
    function hw_story_manager_require_author() {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Login required.'], 401);
        }
        if (!function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => 'Creators only.'], 403);
        }
        check_ajax_referer('hw_story_manager', 'nonce');
    }
}

if (!function_exists('hw_story_manager_story_id')) {
    function hw_story_manager_story_id() {
        hw_story_manager_require_author();
        $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
        if (!function_exists('hw_ad_chapter_user_can_edit_story') || !hw_ad_chapter_user_can_edit_story($story_id)) {
            wp_send_json_error(['message' => 'Invalid story.'], 403);
        }
        return $story_id;
    }
}

if (!function_exists('hw_story_manager_kinds')) {
    function hw_story_manager_kinds() {
        return ['chapter', 'volume', 'arc', 'entity', 'note'];
    }
}

if (!function_exists('hw_story_manager_entity_types')) {
    function hw_story_manager_entity_types() {
        return ['character', 'location', 'plot_thread', 'outline_stage', 'outline_item', 'world_entry', 'timeline_event'];
    }
}

if (!function_exists('hw_story_manager_note_categories')) {
    function hw_story_manager_note_categories() {
        return ['character_idea', 'plot_idea', 'dialogue', 'research', 'scene', 'general'];
    }
}

if (!function_exists('hw_story_manager_note_states')) {
    function hw_story_manager_note_states() {
        return ['open', 'used', 'discarded'];
    }
}

if (!function_exists('hw_story_manager_thread_statuses')) {
    function hw_story_manager_thread_statuses() {
        return ['open', 'developing', 'resolved'];
    }
}

if (!function_exists('hw_story_manager_endpoint_belongs')) {
    /**
     * True when the post or table row belongs to this story.
     */
    function hw_story_manager_endpoint_belongs($story_id, $kind, $id) {
        $story_id = (int) $story_id;
        $id = (int) $id;
        $kind = sanitize_key((string) $kind);
        if ($story_id <= 0 || $id <= 0 || !in_array($kind, hw_story_manager_kinds(), true)) {
            return false;
        }
        if ($kind === 'chapter') {
            $post = get_post($id);
            return $post && $post->post_type === 'chapter' && (int) get_post_meta($id, 'story', true) === $story_id;
        }
        if ($kind === 'volume' && function_exists('hw_story_volume_belongs_to_story')) {
            return hw_story_volume_belongs_to_story($id, $story_id);
        }
        if ($kind === 'arc' && function_exists('hw_story_arc_belongs_to_story')) {
            return hw_story_arc_belongs_to_story($id, $story_id);
        }
        global $wpdb;
        if ($kind === 'entity') {
            $table = hw_story_manager_table('hw_story_manager_entities');
            $found = (int) $wpdb->get_var($wpdb->prepare("SELECT story_id FROM %i WHERE id = %d", $table, $id));
            return $found === $story_id;
        }
        if ($kind === 'note') {
            $table = hw_story_manager_table('hw_story_manager_notes');
            $found = (int) $wpdb->get_var($wpdb->prepare("SELECT story_id FROM %i WHERE id = %d", $table, $id));
            return $found === $story_id;
        }
        return false;
    }
}

if (!function_exists('hw_story_manager_format_entity')) {
    function hw_story_manager_format_entity($row) {
        if (!is_array($row)) {
            return null;
        }
        $attrs = [];
        if (!empty($row['attrs'])) {
            $decoded = json_decode((string) $row['attrs'], true);
            if (is_array($decoded)) {
                $attrs = $decoded;
            }
        }
        $media_id = (int) $row['media_id'];
        $media_url = '';
        if ($media_id > 0) {
            $media_url = (string) wp_get_attachment_image_url($media_id, 'medium');
        }
        return [
            'id' => (int) $row['id'],
            'story_id' => (int) $row['story_id'],
            'entity_type' => (string) $row['entity_type'],
            'parent_id' => (int) $row['parent_id'],
            'name' => (string) $row['name'],
            'summary' => (string) ($row['summary'] ?? ''),
            'body' => (string) ($row['body'] ?? ''),
            'media_id' => $media_id,
            'media_url' => $media_url,
            'status' => (string) $row['status'],
            'sort_order' => (int) $row['sort_order'],
            'attrs' => $attrs,
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        ];
    }
}

if (!function_exists('hw_story_manager_format_note')) {
    function hw_story_manager_format_note($row) {
        if (!is_array($row)) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'story_id' => (int) $row['story_id'],
            'title' => (string) $row['title'],
            'body' => (string) ($row['body'] ?? ''),
            'category' => (string) $row['category'],
            'note_state' => (string) $row['note_state'],
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        ];
    }
}

if (!function_exists('hw_story_manager_entities_for_story')) {
    function hw_story_manager_entities_for_story($story_id, $type = '') {
        global $wpdb;
        $story_id = (int) $story_id;
        $table = hw_story_manager_table('hw_story_manager_entities');
        $type = sanitize_key((string) $type);
        if ($type !== '' && in_array($type, hw_story_manager_entity_types(), true)) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i WHERE story_id = %d AND entity_type = %s ORDER BY sort_order ASC, name ASC",
                $table,
                $story_id,
                $type
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i WHERE story_id = %d ORDER BY entity_type ASC, sort_order ASC, name ASC",
                $table,
                $story_id
            ), ARRAY_A);
        }
        $out = [];
        foreach ($rows ?: [] as $row) {
            $formatted = hw_story_manager_format_entity($row);
            if ($formatted) {
                $out[] = $formatted;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_story_manager_notes_for_story')) {
    function hw_story_manager_notes_for_story($story_id, $state = '') {
        global $wpdb;
        $story_id = (int) $story_id;
        $table = hw_story_manager_table('hw_story_manager_notes');
        $state = sanitize_key((string) $state);
        if ($state !== '' && in_array($state, hw_story_manager_note_states(), true)) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i WHERE story_id = %d AND note_state = %s ORDER BY updated_at DESC",
                $table,
                $story_id,
                $state
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i WHERE story_id = %d ORDER BY updated_at DESC",
                $table,
                $story_id
            ), ARRAY_A);
        }
        $out = [];
        foreach ($rows ?: [] as $row) {
            $formatted = hw_story_manager_format_note($row);
            if ($formatted) {
                $out[] = $formatted;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_story_manager_links_for_story')) {
    function hw_story_manager_links_for_story($story_id) {
        global $wpdb;
        $table = hw_story_manager_table('hw_story_manager_links');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, story_id, from_kind, from_id, to_kind, to_id, link_role FROM %i WHERE story_id = %d",
            $table,
            (int) $story_id
        ), ARRAY_A);
        $out = [];
        foreach ($rows ?: [] as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'story_id' => (int) $row['story_id'],
                'from_kind' => (string) $row['from_kind'],
                'from_id' => (int) $row['from_id'],
                'to_kind' => (string) $row['to_kind'],
                'to_id' => (int) $row['to_id'],
                'link_role' => (string) $row['link_role'],
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_story_manager_read_brief')) {
    function hw_story_manager_read_brief($story_id) {
        $raw = get_post_meta((int) $story_id, 'hw_story_manager_brief', true);
        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : []);
        if (!is_array($decoded)) {
            $decoded = [];
        }
        return [
            'premise' => isset($decoded['premise']) ? (string) $decoded['premise'] : '',
            'promise' => isset($decoded['promise']) ? (string) $decoded['promise'] : '',
            'ending' => isset($decoded['ending']) ? (string) $decoded['ending'] : '',
        ];
    }
}

if (!function_exists('hw_story_manager_publish_strip')) {
    function hw_story_manager_publish_strip($story_id) {
        $story_id = (int) $story_id;
        $post = get_post($story_id);
        $checklist = function_exists('hw_ad_manage_launch_checklist') ? hw_ad_manage_launch_checklist($story_id) : [];
        $done = 0;
        foreach ($checklist as $item) {
            if (!empty($item['done'])) {
                $done++;
            }
        }
        $health = function_exists('hw_publish_gate_story') ? hw_publish_gate_story($story_id) : null;
        $attention = function_exists('hw_ad_story_card_attention') ? hw_ad_story_card_attention($story_id) : null;
        $reasons = (is_array($attention) && !empty($attention['reasons']) && is_array($attention['reasons']))
            ? array_values(array_filter(array_map('strval', $attention['reasons'])))
            : [];
        $import = function_exists('hw_story_is_import') && hw_story_is_import($story_id);
        return [
            'status' => $post ? (string) $post->post_status : '',
            'checklist_done' => $done,
            'checklist_total' => count($checklist),
            'blockers' => (is_array($health) && !empty($health['blockers'])) ? array_values(array_map('strval', $health['blockers'])) : [],
            'warnings' => (is_array($health) && !empty($health['warnings'])) ? array_values(array_map('strval', $health['warnings'])) : [],
            'care' => $reasons,
            'is_import' => $import,
            'support_url' => function_exists('hw_story_support_url') ? (string) hw_story_support_url($story_id) : '',
        ];
    }
}

if (!function_exists('hw_story_manager_attach_link_names')) {
    /**
     * Cap linked names onto each chapter row inside the structure tree.
     *
     * @param array<string,mixed> $tree
     * @return array<string,mixed>
     */
    function hw_story_manager_attach_link_names($story_id, array $tree) {
        $entities = hw_story_manager_entities_for_story($story_id);
        $notes = hw_story_manager_notes_for_story($story_id);
        $by_entity = [];
        foreach ($entities as $entity) {
            $by_entity[(int) $entity['id']] = $entity;
        }
        $by_note = [];
        foreach ($notes as $note) {
            $by_note[(int) $note['id']] = $note;
        }
        $by_chapter = [];
        foreach (hw_story_manager_links_for_story($story_id) as $link) {
            $chapter_id = 0;
            $other_kind = '';
            $other_id = 0;
            if ($link['from_kind'] === 'chapter') {
                $chapter_id = $link['from_id'];
                $other_kind = $link['to_kind'];
                $other_id = $link['to_id'];
            } elseif ($link['to_kind'] === 'chapter') {
                $chapter_id = $link['to_id'];
                $other_kind = $link['from_kind'];
                $other_id = $link['from_id'];
            }
            if ($chapter_id <= 0) {
                continue;
            }
            $label = '';
            $type = $other_kind;
            if ($other_kind === 'entity' && isset($by_entity[$other_id])) {
                $label = (string) $by_entity[$other_id]['name'];
                $type = (string) $by_entity[$other_id]['entity_type'];
            } elseif ($other_kind === 'note' && isset($by_note[$other_id])) {
                $label = (string) $by_note[$other_id]['title'];
                $type = 'note';
            }
            if ($label === '') {
                continue;
            }
            if (!isset($by_chapter[$chapter_id])) {
                $by_chapter[$chapter_id] = [];
            }
            if (count($by_chapter[$chapter_id]) >= 8) {
                continue;
            }
            $by_chapter[$chapter_id][] = [
                'kind' => $type,
                'id' => $other_id,
                'name' => $label,
            ];
        }

        $decorate = static function (array $chapter) use ($by_chapter) {
            $id = (int) ($chapter['id'] ?? 0);
            $chapter['links'] = $by_chapter[$id] ?? [];
            $chapter['summary'] = (string) get_post_meta($id, 'hw_chapter_summary', true);
            $chapter['purpose'] = (string) get_post_meta($id, 'hw_chapter_purpose', true);
            return $chapter;
        };
        $walk = static function (array $chapters) use ($decorate) {
            $out = [];
            foreach ($chapters as $chapter) {
                if (is_array($chapter)) {
                    $out[] = $decorate($chapter);
                }
            }
            return $out;
        };
        if (!empty($tree['ungrouped']) && is_array($tree['ungrouped'])) {
            $tree['ungrouped'] = $walk($tree['ungrouped']);
        }
        if (!empty($tree['volumes']) && is_array($tree['volumes'])) {
            foreach ($tree['volumes'] as $vi => $vol) {
                if (!empty($vol['volume_only']) && is_array($vol['volume_only'])) {
                    $tree['volumes'][$vi]['volume_only'] = $walk($vol['volume_only']);
                }
                if (!empty($vol['arcs']) && is_array($vol['arcs'])) {
                    foreach ($vol['arcs'] as $ai => $arc) {
                        if (!empty($arc['chapters']) && is_array($arc['chapters'])) {
                            $tree['volumes'][$vi]['arcs'][$ai]['chapters'] = $walk($arc['chapters']);
                        }
                    }
                }
            }
        }
        return $tree;
    }
}

if (!function_exists('hw_story_manager_bootstrap_payload')) {
    function hw_story_manager_bootstrap_payload($story_id) {
        $story_id = (int) $story_id;
        $post = get_post($story_id);
        $genres = [];
        $genre_source = function_exists('hw_explore_get_genre_source') ? hw_explore_get_genre_source() : ['taxonomy' => 'genre'];
        $genre_tax = (string) ($genre_source['taxonomy'] ?? 'genre');
        if ($genre_tax !== '' && taxonomy_exists($genre_tax)) {
            $terms = get_the_terms($story_id, $genre_tax);
            if (!is_wp_error($terms) && $terms) {
                foreach ($terms as $term) {
                    if ($term instanceof WP_Term) {
                        $genres[] = (string) $term->name;
                    }
                }
            }
        }
        $cover = function_exists('hw_ad_resolve_story_cover') ? hw_ad_resolve_story_cover($story_id) : [];
        $tree = function_exists('hw_story_structure_tree_for_studio')
            ? hw_story_structure_tree_for_studio($story_id)
            : ['volumes' => [], 'ungrouped' => []];
        $tree = hw_story_manager_attach_link_names($story_id, is_array($tree) ? $tree : []);
        $chapters = function_exists('hw_ad_chapter_list_for_story') ? hw_ad_chapter_list_for_story($story_id) : [];
        $entities = hw_story_manager_entities_for_story($story_id);
        $notes = hw_story_manager_notes_for_story($story_id);
        $links = hw_story_manager_links_for_story($story_id);
        $workspace = function_exists('hw_story_manager_workspace_fields')
            ? hw_story_manager_workspace_fields($story_id, $post, is_array($cover) ? $cover : [], $chapters, $entities, $notes, $links)
            : [];
        $panel = static function ($slug, array $query = []) use ($story_id) {
            $query['story_id'] = $story_id;
            if ($slug === 'analytics') {
                $query['hw_story'] = $story_id;
                unset($query['story_id']);
                return function_exists('hw_ad_analytics_panel_url')
                    ? hw_ad_analytics_panel_url($query)
                    : (function_exists('hw_author_dashboard_panel_url') ? hw_author_dashboard_panel_url('analytics', $query) : '');
            }
            return function_exists('hw_author_dashboard_panel_url')
                ? hw_author_dashboard_panel_url($slug, $query)
                : '';
        };
        $details = function_exists('hw_author_dashboard_create_story_url')
            ? hw_author_dashboard_create_story_url([
                'hw_cs_flow' => 'fresh',
                'hw_cs_step' => 'identity',
                'story_id' => $story_id,
            ])
            : '';
        return [
            'story' => [
                'id' => $story_id,
                'title' => $post ? get_the_title($post) : '',
                'status' => $post ? (string) $post->post_status : '',
                'author' => (string) ($workspace['author'] ?? ''),
                'story_status' => (string) ($workspace['story_status'] ?? ''),
                'chapter_count' => (int) ($workspace['chapter_count'] ?? count($chapters)),
                'genres' => $genres,
                'cover_url' => (string) ($cover['url'] ?? ''),
                'permalink' => $post ? (string) get_permalink($post) : '',
                'synopsis' => (string) (($workspace['details']['synopsis'] ?? '') !== ''
                    ? $workspace['details']['synopsis']
                    : ($post ? wp_trim_words(wp_strip_all_tags((string) (has_excerpt($story_id) ? get_the_excerpt($story_id) : $post->post_content)), 40) : '')),
            ],
            'brief' => hw_story_manager_read_brief($story_id),
            'strip' => hw_story_manager_publish_strip($story_id),
            'tree' => $tree,
            'continue_chapter' => $workspace['continue_chapter'] ?? null,
            'progress' => $workspace['progress'] ?? [
                'published' => 0,
                'draft' => 0,
                'scheduled' => 0,
                'unpublished' => 0,
                'planned' => 0,
                'words' => 0,
                'total_chapters' => count($chapters),
            ],
            'attention' => $workspace['attention'] ?? [],
            'recent' => $workspace['recent'] ?? [],
            'details' => $workspace['details'] ?? [],
            'world_categories' => $workspace['world_categories'] ?? [],
            'index_categories' => hw_story_manager_index_categories($story_id),
            'release' => [
                'every_days' => max(0, (int) get_post_meta($story_id, 'hw_story_release_every_days', true)),
                'time' => (string) (get_post_meta($story_id, 'hw_story_release_time', true) ?: '09:00'),
            ],
            'entities' => $entities,
            'notes' => $notes,
            'links' => $links,
            'exits' => [
                'stories' => function_exists('hw_author_dashboard_panel_url') ? hw_author_dashboard_panel_url('stories') : '',
                'analytics' => $panel('analytics'),
                'chapter_performance' => function_exists('hw_ad_analytics_panel_url')
                    ? hw_ad_analytics_panel_url(['hw_story' => $story_id, 'hw_analytics_tab' => 'chapters'])
                    : $panel('analytics', ['hw_analytics_tab' => 'chapters']),
                'community' => function_exists('hw_author_dashboard_panel_url') ? hw_author_dashboard_panel_url('community', ['story_id' => $story_id]) : '',
                'details' => $details,
                'chapters' => function_exists('hw_author_dashboard_panel_url') ? hw_author_dashboard_panel_url('chapters', ['story_id' => $story_id]) : '',
                'public' => $post ? (string) get_permalink($post) : '',
                'manage' => function_exists('hw_story_manager_manage_url') ? hw_story_manager_manage_url($story_id) : '',
                'focus' => function_exists('hw_story_manager_focus_url') ? hw_story_manager_focus_url($story_id) : '',
            ],
        ];
    }
}

if (!function_exists('hw_story_manager_conflict')) {
    /**
     * @return true|WP_Error
     */
    function hw_story_manager_conflict($base, $server) {
        $base = (string) $base;
        $server = (string) $server;
        if ($base === '' || $base !== $server) {
            return new WP_Error('conflict', __('Someone saved a newer copy. Reload before overwriting.', 'default'), [
                'status' => 409,
                'updated_at' => $server,
            ]);
        }
        return true;
    }
}

if (!function_exists('hw_ad_chapter_modified_conflict')) {
    /**
     * @return true|WP_Error
     */
    function hw_ad_chapter_modified_conflict($chapter_id, $base_gmt) {
        $server = (string) get_post_field('post_modified_gmt', (int) $chapter_id);
        $check = hw_story_manager_conflict($base_gmt, $server);
        if (is_wp_error($check)) {
            $check->add_data(['modified_gmt' => $server]);
        }
        return $check;
    }
}

if (!function_exists('hw_story_manager_preview_html')) {
    /**
     * Public chapter HTML only. Omits brief, summary, and purpose.
     */
    function hw_story_manager_preview_html($chapter_id, $story_id) {
        $chapter_id = (int) $chapter_id;
        $story_id = (int) $story_id;
        if (!hw_story_manager_endpoint_belongs($story_id, 'chapter', $chapter_id)) {
            return new WP_Error('invalid_chapter', __('Invalid chapter.', 'default'));
        }
        $post = get_post($chapter_id);
        if (!$post) {
            return new WP_Error('invalid_chapter', __('Invalid chapter.', 'default'));
        }
        $html = apply_filters('the_content', $post->post_content);
        return [
            'title' => get_the_title($post),
            'story_title' => get_the_title($story_id),
            'html' => $html,
        ];
    }
}

if (!function_exists('hw_story_manager_ajax_bootstrap')) {
    function hw_story_manager_ajax_bootstrap() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        wp_send_json_success(hw_story_manager_bootstrap_payload($story_id));
    }
}

if (!function_exists('hw_story_manager_ajax_brief_save')) {
    function hw_story_manager_ajax_brief_save() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $brief = [
            'premise' => isset($_POST['premise']) ? sanitize_textarea_field(wp_unslash((string) $_POST['premise'])) : '',
            'promise' => isset($_POST['promise']) ? sanitize_textarea_field(wp_unslash((string) $_POST['promise'])) : '',
            'ending' => isset($_POST['ending']) ? sanitize_textarea_field(wp_unslash((string) $_POST['ending'])) : '',
        ];
        update_post_meta($story_id, 'hw_story_manager_brief', wp_json_encode($brief));
        wp_send_json_success(['brief' => $brief]);
    }
}

if (!function_exists('hw_story_manager_ajax_entity_list')) {
    function hw_story_manager_ajax_entity_list() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $type = isset($_POST['entity_type']) ? sanitize_key((string) $_POST['entity_type']) : '';
        wp_send_json_success(['entities' => hw_story_manager_entities_for_story($story_id, $type)]);
    }
}

if (!function_exists('hw_story_manager_ajax_entity_get')) {
    function hw_story_manager_ajax_entity_get() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        if (!hw_story_manager_endpoint_belongs($story_id, 'entity', $id)) {
            wp_send_json_error(['message' => 'Invalid entity.'], 403);
        }
        global $wpdb;
        $table = hw_story_manager_table('hw_story_manager_entities');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $table, $id), ARRAY_A);
        wp_send_json_success(['entity' => hw_story_manager_format_entity($row)]);
    }
}

if (!function_exists('hw_story_manager_ajax_entity_save')) {
    function hw_story_manager_ajax_entity_save() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        global $wpdb;
        $table = hw_story_manager_table('hw_story_manager_entities');
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $type = isset($_POST['entity_type']) ? sanitize_key((string) $_POST['entity_type']) : '';
        if (!in_array($type, hw_story_manager_entity_types(), true)) {
            wp_send_json_error(['message' => 'Invalid entity type.']);
        }
        $status = isset($_POST['status']) ? sanitize_key((string) $_POST['status']) : '';
        if ($type === 'plot_thread') {
            if (!in_array($status, hw_story_manager_thread_statuses(), true)) {
                $status = 'open';
            }
        } elseif ($type === 'outline_item') {
            $allowed = function_exists('hw_story_manager_outline_statuses') ? hw_story_manager_outline_statuses() : ['planned', 'drafting', 'complete'];
            if (!in_array($status, $allowed, true)) {
                $status = 'planned';
            }
        } else {
            $status = $status !== '' ? substr($status, 0, 32) : '';
        }
        $parent_id = isset($_POST['parent_id']) ? absint($_POST['parent_id']) : 0;
        if ($parent_id > 0 && !hw_story_manager_endpoint_belongs($story_id, 'entity', $parent_id)) {
            wp_send_json_error(['message' => 'Invalid parent.'], 403);
        }
        $attrs = [];
        if (isset($_POST['attrs'])) {
            $decoded = json_decode(sanitize_textarea_field(wp_unslash((string) $_POST['attrs'])), true);
            if (is_array($decoded)) {
                foreach ($decoded as $key => $value) {
                    $key = sanitize_key((string) $key);
                    if ($key === '') {
                        continue;
                    }
                    $attrs[$key] = is_scalar($value) ? sanitize_text_field((string) $value) : '';
                }
            }
        }
        $now = current_time('mysql');
        $data = [
            'story_id' => $story_id,
            'entity_type' => $type,
            'parent_id' => $parent_id,
            'name' => isset($_POST['name']) ? sanitize_text_field(wp_unslash((string) $_POST['name'])) : '',
            'summary' => isset($_POST['summary']) ? sanitize_textarea_field(wp_unslash((string) $_POST['summary'])) : '',
            'body' => isset($_POST['body']) ? wp_kses_post(wp_unslash((string) $_POST['body'])) : '',
            'media_id' => isset($_POST['media_id']) ? absint($_POST['media_id']) : 0,
            'status' => $status,
            'sort_order' => isset($_POST['sort_order']) ? (int) $_POST['sort_order'] : 0,
            'attrs' => wp_json_encode($attrs),
            'updated_at' => $now,
        ];
        if ($data['name'] === '') {
            wp_send_json_error(['message' => 'Name is required.']);
        }
        if ($id > 0) {
            if (!hw_story_manager_endpoint_belongs($story_id, 'entity', $id)) {
                wp_send_json_error(['message' => 'Invalid entity.'], 403);
            }
            $existing = $wpdb->get_row($wpdb->prepare("SELECT updated_at, entity_type FROM %i WHERE id = %d", $table, $id), ARRAY_A);
            if (isset($_POST['base_updated_at'])) {
                $check = hw_story_manager_conflict(sanitize_text_field(wp_unslash((string) $_POST['base_updated_at'])), (string) ($existing['updated_at'] ?? ''));
                if (is_wp_error($check)) {
                    wp_send_json_error(['message' => $check->get_error_message(), 'code' => 'conflict', 'updated_at' => (string) ($existing['updated_at'] ?? '')], 409);
                }
            }
            $data['entity_type'] = (string) ($existing['entity_type'] ?? $type);
            $wpdb->update($table, $data, ['id' => $id]);
        } else {
            $data['created_at'] = $now;
            $wpdb->insert($table, $data);
            $id = (int) $wpdb->insert_id;
        }
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $table, $id), ARRAY_A);
        wp_send_json_success(['entity' => hw_story_manager_format_entity($row)]);
    }
}

if (!function_exists('hw_story_manager_ajax_entity_delete')) {
    function hw_story_manager_ajax_entity_delete() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        if (!hw_story_manager_endpoint_belongs($story_id, 'entity', $id)) {
            wp_send_json_error(['message' => 'Invalid entity.'], 403);
        }
        global $wpdb;
        $wpdb->delete(hw_story_manager_table('hw_story_manager_entities'), ['id' => $id]);
        $links = hw_story_manager_table('hw_story_manager_links');
        $wpdb->query($wpdb->prepare(
            "DELETE FROM %i WHERE story_id = %d AND ((from_kind = 'entity' AND from_id = %d) OR (to_kind = 'entity' AND to_id = %d))",
            $links,
            $story_id,
            $id,
            $id
        ));
        wp_send_json_success(['deleted' => $id]);
    }
}

if (!function_exists('hw_story_manager_ajax_note_list')) {
    function hw_story_manager_ajax_note_list() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $state = isset($_POST['note_state']) ? sanitize_key((string) $_POST['note_state']) : '';
        wp_send_json_success(['notes' => hw_story_manager_notes_for_story($story_id, $state)]);
    }
}

if (!function_exists('hw_story_manager_ajax_note_get')) {
    function hw_story_manager_ajax_note_get() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        if (!hw_story_manager_endpoint_belongs($story_id, 'note', $id)) {
            wp_send_json_error(['message' => 'Invalid note.'], 403);
        }
        global $wpdb;
        $table = hw_story_manager_table('hw_story_manager_notes');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $table, $id), ARRAY_A);
        wp_send_json_success(['note' => hw_story_manager_format_note($row)]);
    }
}

if (!function_exists('hw_story_manager_ajax_note_save')) {
    function hw_story_manager_ajax_note_save() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        global $wpdb;
        $table = hw_story_manager_table('hw_story_manager_notes');
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $category = isset($_POST['category']) ? sanitize_key((string) $_POST['category']) : 'general';
        if (!in_array($category, hw_story_manager_note_categories(), true)) {
            $category = 'general';
        }
        $state = isset($_POST['note_state']) ? sanitize_key((string) $_POST['note_state']) : 'open';
        if (!in_array($state, hw_story_manager_note_states(), true)) {
            $state = 'open';
        }
        $now = current_time('mysql');
        $data = [
            'story_id' => $story_id,
            'title' => isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '',
            'body' => isset($_POST['body']) ? wp_kses_post(wp_unslash((string) $_POST['body'])) : '',
            'category' => $category,
            'note_state' => $state,
            'updated_at' => $now,
        ];
        // Desk notes: the title is optional, but an empty note is not saved.
        if ($data['title'] === '' && trim(wp_strip_all_tags($data['body'])) === '') {
            wp_send_json_error(['message' => 'Write something in the note first.']);
        }
        if ($id > 0) {
            if (!hw_story_manager_endpoint_belongs($story_id, 'note', $id)) {
                wp_send_json_error(['message' => 'Invalid note.'], 403);
            }
            $existing = (string) $wpdb->get_var($wpdb->prepare("SELECT updated_at FROM %i WHERE id = %d", $table, $id));
            if (isset($_POST['base_updated_at'])) {
                $check = hw_story_manager_conflict(sanitize_text_field(wp_unslash((string) $_POST['base_updated_at'])), $existing);
                if (is_wp_error($check)) {
                    wp_send_json_error(['message' => $check->get_error_message(), 'code' => 'conflict', 'updated_at' => $existing], 409);
                }
            }
            $wpdb->update($table, $data, ['id' => $id]);
        } else {
            $data['created_at'] = $now;
            $wpdb->insert($table, $data);
            $id = (int) $wpdb->insert_id;
        }
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $table, $id), ARRAY_A);
        wp_send_json_success(['note' => hw_story_manager_format_note($row)]);
    }
}

if (!function_exists('hw_story_manager_ajax_note_delete')) {
    function hw_story_manager_ajax_note_delete() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        if (!hw_story_manager_endpoint_belongs($story_id, 'note', $id)) {
            wp_send_json_error(['message' => 'Invalid note.'], 403);
        }
        global $wpdb;
        $wpdb->delete(hw_story_manager_table('hw_story_manager_notes'), ['id' => $id]);
        $links = hw_story_manager_table('hw_story_manager_links');
        $wpdb->query($wpdb->prepare(
            "DELETE FROM %i WHERE story_id = %d AND ((from_kind = 'note' AND from_id = %d) OR (to_kind = 'note' AND to_id = %d))",
            $links,
            $story_id,
            $id,
            $id
        ));
        wp_send_json_success(['deleted' => $id]);
    }
}

if (!function_exists('hw_story_manager_ajax_link_set')) {
    function hw_story_manager_ajax_link_set() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $from_kind = isset($_POST['from_kind']) ? sanitize_key((string) $_POST['from_kind']) : '';
        $to_kind = isset($_POST['to_kind']) ? sanitize_key((string) $_POST['to_kind']) : '';
        $from_id = isset($_POST['from_id']) ? absint($_POST['from_id']) : 0;
        $to_id = isset($_POST['to_id']) ? absint($_POST['to_id']) : 0;
        $role = isset($_POST['link_role']) ? sanitize_text_field(wp_unslash((string) $_POST['link_role'])) : 'related';
        $role = substr($role, 0, 32);
        if ($role === '') {
            $role = 'related';
        }
        if (!hw_story_manager_endpoint_belongs($story_id, $from_kind, $from_id) || !hw_story_manager_endpoint_belongs($story_id, $to_kind, $to_id)) {
            wp_send_json_error(['message' => 'Those records do not belong to this story.'], 403);
        }
        global $wpdb;
        $table = hw_story_manager_table('hw_story_manager_links');
        $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO %i (story_id, from_kind, from_id, to_kind, to_id, link_role) VALUES (%d, %s, %d, %s, %d, %s)",
            $table,
            $story_id,
            $from_kind,
            $from_id,
            $to_kind,
            $to_id,
            $role
        ));
        wp_send_json_success(['links' => hw_story_manager_links_for_story($story_id)]);
    }
}

if (!function_exists('hw_story_manager_ajax_link_unset')) {
    function hw_story_manager_ajax_link_unset() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        global $wpdb;
        $table = hw_story_manager_table('hw_story_manager_links');
        $owned = (int) $wpdb->get_var($wpdb->prepare("SELECT story_id FROM %i WHERE id = %d", $table, $id));
        if ($owned !== $story_id) {
            wp_send_json_error(['message' => 'Invalid link.'], 403);
        }
        $wpdb->delete($table, ['id' => $id]);
        wp_send_json_success(['links' => hw_story_manager_links_for_story($story_id)]);
    }
}

if (!function_exists('hw_story_manager_ajax_search')) {
    function hw_story_manager_ajax_search() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $q = isset($_POST['q']) ? sanitize_text_field(wp_unslash((string) $_POST['q'])) : '';
        $filter = isset($_POST['kind']) ? sanitize_key((string) $_POST['kind']) : '';
        if (strlen($q) < 2) {
            wp_send_json_success(['results' => []]);
        }
        global $wpdb;
        $like = '%' . $wpdb->esc_like($q) . '%';
        $results = [];
        if ($filter === '' || $filter === 'chapter') {
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT p.ID FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'story' AND m.meta_value = %s
                 WHERE p.post_type = 'chapter' AND p.post_status IN ('publish','draft','future','private')
                 AND (p.post_title LIKE %s OR p.post_content LIKE %s)
                 LIMIT 20",
                (string) $story_id,
                $like,
                $like
            ));
            foreach ($ids ?: [] as $cid) {
                $results[] = [
                    'kind' => 'chapter',
                    'id' => (int) $cid,
                    'title' => get_the_title((int) $cid),
                    'snippet' => wp_trim_words(wp_strip_all_tags((string) get_post_field('post_content', (int) $cid)), 18),
                ];
            }
            $meta_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta}
                 WHERE meta_key IN ('hw_chapter_summary','hw_chapter_purpose') AND meta_value LIKE %s
                 LIMIT 20",
                $like
            ));
            foreach ($meta_ids ?: [] as $cid) {
                $cid = (int) $cid;
                if ((int) get_post_meta($cid, 'story', true) !== $story_id) {
                    continue;
                }
                $results[] = [
                    'kind' => 'chapter',
                    'id' => $cid,
                    'title' => get_the_title($cid),
                    'snippet' => (string) get_post_meta($cid, 'hw_chapter_summary', true),
                ];
            }
        }
        if ($filter === '' || $filter === 'entity' || in_array($filter, hw_story_manager_entity_types(), true)) {
            $table = hw_story_manager_table('hw_story_manager_entities');
            if (in_array($filter, hw_story_manager_entity_types(), true)) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    'SELECT id, entity_type, name, summary FROM %i WHERE story_id = %d AND (name LIKE %s OR summary LIKE %s OR body LIKE %s) AND entity_type = %s LIMIT 20',
                    $table,
                    $story_id,
                    $like,
                    $like,
                    $like,
                    $filter
                ), ARRAY_A);
            } else {
                $rows = $wpdb->get_results($wpdb->prepare(
                    'SELECT id, entity_type, name, summary FROM %i WHERE story_id = %d AND (name LIKE %s OR summary LIKE %s OR body LIKE %s) LIMIT 20',
                    $table,
                    $story_id,
                    $like,
                    $like,
                    $like
                ), ARRAY_A);
            }
            foreach ($rows ?: [] as $row) {
                $results[] = [
                    'kind' => (string) $row['entity_type'],
                    'id' => (int) $row['id'],
                    'title' => (string) $row['name'],
                    'snippet' => (string) $row['summary'],
                ];
            }
        }
        if ($filter === '' || $filter === 'note') {
            $table = hw_story_manager_table('hw_story_manager_notes');
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, title, body FROM %i WHERE story_id = %d AND (title LIKE %s OR body LIKE %s) LIMIT 20",
                $table,
                $story_id,
                $like,
                $like
            ), ARRAY_A);
            foreach ($rows ?: [] as $row) {
                $results[] = [
                    'kind' => 'note',
                    'id' => (int) $row['id'],
                    'title' => (string) $row['title'],
                    'snippet' => wp_trim_words(wp_strip_all_tags((string) $row['body']), 18),
                ];
            }
        }
        wp_send_json_success(['results' => $results]);
    }
}

if (!function_exists('hw_story_manager_ajax_preview')) {
    function hw_story_manager_ajax_preview() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
        $preview = hw_story_manager_preview_html($chapter_id, $story_id);
        if (is_wp_error($preview)) {
            wp_send_json_error(['message' => $preview->get_error_message()], 403);
        }
        wp_send_json_success($preview);
    }
}

if (!function_exists('hw_story_manager_normalize_shell')) {
    /**
     * @return 'embedded'|'focus'
     */
    function hw_story_manager_normalize_shell($shell) {
        $shell = sanitize_key((string) $shell);
        // Legacy "modal" maps to focus (Expand/modal UI removed; focus route only).
        if ($shell === 'focus' || $shell === 'modal') {
            return 'focus';
        }
        return 'embedded';
    }
}

if (!function_exists('hw_story_manager_render_root')) {
    /**
     * @param int    $user_id
     * @param int    $story_id
     * @param string $shell embedded|focus
     */
    function hw_story_manager_render_root($user_id, $story_id, $shell = 'embedded') {
        unset($user_id);
        $story_id = (int) $story_id;
        $shell = hw_story_manager_normalize_shell($shell);
        $focus_on = function_exists('hw_story_manager_focus_enabled') ? hw_story_manager_focus_enabled() : true;
        if (!$focus_on && $shell === 'focus') {
            $shell = 'embedded';
        }
        if (function_exists('hw_frontend_enqueue_island')) {
            hw_frontend_enqueue_island('story-manager');
        }
        $boot = [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hw_ad_chapters'),
            'storyManagerNonce' => wp_create_nonce('hw_story_manager'),
            'storyNonce' => wp_create_nonce('hw_story_nonce'),
            'storyId' => $story_id,
            'shell' => $shell,
            'focusEnabled' => $focus_on,
            'focusUrl' => function_exists('hw_story_manager_focus_url') ? hw_story_manager_focus_url($story_id) : '',
            'manageUrl' => function_exists('hw_story_manager_manage_url') ? hw_story_manager_manage_url($story_id) : '',
        ];
        ob_start();
        ?>
        <div
            id="hw-story-manager-root"
            class="hw-story-manager-mount hw-story-manager-mount--<?php echo esc_attr($shell); ?>"
            data-story-id="<?php echo esc_attr((string) $story_id); ?>"
            data-shell="<?php echo esc_attr($shell); ?>"
        ></div>
        <script>
        window.HearthwriteStoryManager = <?php echo wp_json_encode($boot); ?>;
        </script>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_story_manager_ensure_write_page')) {
    /**
     * Ensure /studio/write/ exists as a child of Studio with the focus shortcode.
     */
    function hw_story_manager_ensure_write_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $stored_id = (int) get_option('hw_studio_write_page_id', 0);
        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_type === 'page' && $stored->post_status === 'publish') {
                return;
            }
        }
        $existing = get_page_by_path('studio/write', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if ($existing->post_status !== 'publish') {
                wp_update_post(['ID' => $existing->ID, 'post_status' => 'publish']);
            }
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_story_focus')) {
                wp_update_post([
                    'ID' => $existing->ID,
                    'post_content' => '[hearthwrite_story_focus]',
                ]);
            }
            update_option('hw_studio_write_page_id', $existing->ID);
            return;
        }
        $parent = get_page_by_path('studio', OBJECT, 'page');
        $parent_id = $parent instanceof WP_Post ? (int) $parent->ID : 0;
        $page_id = wp_insert_post([
            'post_title' => 'Write',
            'post_name' => 'write',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_parent' => $parent_id,
            'post_content' => '[hearthwrite_story_focus]',
        ], true);
        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_studio_write_page_id', (int) $page_id);
            flush_rewrite_rules(false);
        }
    }
}
add_action('init', 'hw_story_manager_ensure_write_page', 13);

if (!function_exists('hw_story_manager_body_class_focus')) {
    function hw_story_manager_body_class_focus($classes) {
        if (function_exists('hw_story_manager_is_write_page') && hw_story_manager_is_write_page()) {
            $classes[] = 'hw-story-focus-page';
            $classes[] = 'hw-author-dashboard-page';
        }
        return $classes;
    }
}
add_filter('body_class', 'hw_story_manager_body_class_focus');

add_filter('hw_global_nav_should_render', static function ($should) {
    if (function_exists('hw_story_manager_is_write_page') && hw_story_manager_is_write_page()) {
        return false;
    }
    return $should;
});

add_action('template_redirect', static function () {
    if (!function_exists('hw_story_manager_is_write_page') || !hw_story_manager_is_write_page()) {
        return;
    }
    if (!is_user_logged_in()) {
        $login = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('login', '/login/')
            : wp_login_url(home_url(isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '/studio/write/'));
        wp_safe_redirect($login);
        exit;
    }
    if (!function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
        $onboarding = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('creator-onboarding', '/creator-onboarding/')
            : home_url('/creator-onboarding/');
        wp_safe_redirect($onboarding);
        exit;
    }
    if (function_exists('hw_story_manager_focus_enabled') && !hw_story_manager_focus_enabled()) {
        $story_id = isset($_GET['story_id']) ? absint($_GET['story_id']) : 0;
        $dest = function_exists('hw_story_manager_manage_url')
            ? hw_story_manager_manage_url($story_id)
            : home_url('/studio/?hw_dashboard=manage');
        wp_safe_redirect($dest);
        exit;
    }
}, 4);

if (!function_exists('hw_story_manager_enqueue_focus_chrome')) {
    function hw_story_manager_enqueue_focus_chrome() {
        if (!function_exists('hw_story_manager_is_write_page') || !hw_story_manager_is_write_page()) {
            return;
        }
        $css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteStoryFocus.css';
        if (is_readable($css)) {
            $uri = trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteStoryFocus.css';
            $ver = (string) filemtime($css);
            wp_enqueue_style('kchw-hw-story-focus', $uri, ['kchw-hw-design-tokens'], $ver);
        }
        // Enqueue island in head (shortcode render can be too late for CSS).
        if (function_exists('hw_frontend_enqueue_island')) {
            hw_frontend_enqueue_island('story-manager');
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_story_manager_enqueue_focus_chrome', 40);

if (!function_exists('hw_story_manager_shortcode_focus')) {
    function hw_story_manager_shortcode_focus($atts = []) {
        $atts = shortcode_atts(['shell' => 'focus'], (array) $atts, 'hearthwrite_story_focus');
        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            return '';
        }
        $story_id = isset($_GET['story_id']) ? absint($_GET['story_id']) : 0;
        if ($story_id <= 0 || !function_exists('hw_ad_chapter_user_can_edit_story') || !hw_ad_chapter_user_can_edit_story($story_id)) {
            $stories = function_exists('hw_author_dashboard_panel_url')
                ? hw_author_dashboard_panel_url('stories')
                : home_url('/studio/?hw_dashboard=stories');
            ob_start();
            ?>
            <section class="hw-sm-focus-empty">
                <p class="hw-sm-kicker"><?php esc_html_e('Focus write', 'default'); ?></p>
                <h1><?php esc_html_e('Pick a story to write', 'default'); ?></h1>
                <p><?php esc_html_e('Open Focus from Manage Story, or choose a title in Studio.', 'default'); ?></p>
                <a class="hw-sm-btn" href="<?php echo esc_url($stories); ?>"><?php esc_html_e('My stories', 'default'); ?></a>
            </section>
            <?php
            return (string) ob_get_clean();
        }
        $shell = function_exists('hw_story_manager_normalize_shell')
            ? hw_story_manager_normalize_shell($atts['shell'])
            : 'focus';
        if ($shell === 'embedded') {
            $shell = 'focus';
        }
        return function_exists('hw_story_manager_render_root')
            ? hw_story_manager_render_root(get_current_user_id(), $story_id, $shell)
            : '';
    }
}
add_shortcode('hearthwrite_story_focus', 'hw_story_manager_shortcode_focus');


add_action('init', static function () {
    if (function_exists('hw_story_manager_install')) {
        hw_story_manager_install();
    }
}, 6);

if (!function_exists('hw_story_manager_index_categories')) {
    function hw_story_manager_index_categories($story_id) {
        $raw = get_post_meta((int) $story_id, 'hw_story_manager_index_categories', true);
        return is_array($raw) ? array_values($raw) : [];
    }
}

if (!function_exists('hw_story_manager_index_category_lock_name')) {
    function hw_story_manager_index_category_lock_name($story_id) {
        global $wpdb;
        return 'hw_sm_index_' . md5($wpdb->prefix . ':' . (int) $story_id);
    }
}

if (!function_exists('hw_story_manager_mutate_index_categories')) {
    function hw_story_manager_mutate_index_categories($story_id, callable $mutate, $timeout = 5) {
        global $wpdb;
        $lock = hw_story_manager_index_category_lock_name($story_id);
        $acquired = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, $timeout));
        if ((string) $acquired !== '1') {
            return new WP_Error('index_busy', 'The Index is busy. Please try again.', ['status' => 503]);
        }
        try {
            // A request may have cached this story's meta while waiting for the lock.
            wp_cache_delete((int) $story_id, 'post_meta');
            $current = hw_story_manager_index_categories($story_id);
            $categories = $mutate($current);
            if (is_wp_error($categories)) {
                return $categories;
            }
            if ($categories !== $current && !update_post_meta($story_id, 'hw_story_manager_index_categories', wp_slash($categories))) {
                return new WP_Error('index_save_failed', 'The Index could not be saved. Please try again.', ['status' => 500]);
            }
            return $categories;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }
}

if (!function_exists('hw_story_manager_ajax_index_category')) {
    function hw_story_manager_ajax_index_category() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $op = isset($_POST['op']) ? sanitize_key((string) $_POST['op']) : '';
        $id = isset($_POST['category_id']) ? sanitize_key((string) $_POST['category_id']) : '';
        $result = hw_story_manager_mutate_index_categories($story_id, static function ($categories) use ($story_id, $op, $id) {
            if ($op === 'add') {
                $name = isset($_POST['name']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['name']))) : '';
                $name = function_exists('mb_substr') ? mb_substr($name, 0, 80) : substr($name, 0, 80);
                $type = isset($_POST['feature_type']) ? sanitize_key((string) $_POST['feature_type']) : '';
                if ($name === '' || !in_array($type, ['character', 'location', 'note'], true)) {
                    return new WP_Error('invalid_category', 'Choose a name and feature type.');
                }
                foreach ($categories as $category) {
                    if (strcasecmp((string) ($category['name'] ?? ''), $name) === 0) {
                        return new WP_Error('duplicate_category', 'That Index category already exists.');
                    }
                }
                if (in_array(strtolower($name), ['characters', 'places', 'notes', 'threads', 'world', 'outline notes'], true)) {
                    return new WP_Error('duplicate_category', 'That name is already used in the Index.');
                }
                $categories[] = ['id' => wp_generate_uuid4(), 'name' => $name, 'feature_type' => $type, 'items' => []];
            } else {
                $index = null;
                foreach ($categories as $key => $category) {
                    if (($category['id'] ?? '') === $id) {
                        $index = $key;
                        break;
                    }
                }
                if ($index === null || !in_array($op, ['delete', 'include', 'exclude'], true)) {
                    return new WP_Error('invalid_category', 'Invalid Index category.');
                }
                if ($op === 'delete') {
                    array_splice($categories, $index, 1);
                } else {
                    $item_id = isset($_POST['item_id']) ? absint($_POST['item_id']) : 0;
                    $type = (string) ($categories[$index]['feature_type'] ?? '');
                    $kind = $type === 'note' ? 'note' : 'entity';
                    if (!$item_id || !in_array($type, ['character', 'location', 'note'], true)
                        || !hw_story_manager_endpoint_belongs($story_id, $kind, $item_id)) {
                        return new WP_Error('invalid_record', 'Invalid record.', ['status' => 403]);
                    }
                    if ($kind === 'entity') {
                        global $wpdb;
                        $table = hw_story_manager_table('hw_story_manager_entities');
                        $actual = $wpdb->get_var($wpdb->prepare("SELECT entity_type FROM %i WHERE id = %d AND story_id = %d", $table, $item_id, $story_id));
                        if ($actual !== $type) {
                            return new WP_Error('invalid_type', 'Record type does not match this category.');
                        }
                    }
                    $items = array_values(array_filter(array_map('absint', (array) ($categories[$index]['items'] ?? [])), static function ($item) use ($item_id) {
                        return $item && $item !== $item_id;
                    }));
                    if ($op === 'include') {
                        $items[] = $item_id;
                    }
                    $categories[$index]['items'] = $items;
                }
            }
            return $categories;
        });
        if (is_wp_error($result)) {
            $data = $result->get_error_data();
            wp_send_json_error(['message' => $result->get_error_message()], is_array($data) ? ($data['status'] ?? 200) : 200);
        }
        wp_send_json_success(['categories' => $result]);
    }
}

if (!function_exists('hw_story_manager_ajax_world_category')) {
    function hw_story_manager_ajax_world_category() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $op = isset($_POST['op']) ? sanitize_key((string) $_POST['op']) : '';
        $name = isset($_POST['name']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['name']))) : '';
        $name = function_exists('mb_substr') ? mb_substr($name, 0, 80) : substr($name, 0, 80);
        if ($name === '' || !in_array($op, ['add', 'delete'], true)) {
            wp_send_json_error(['message' => 'Name that category first.']);
        }
        $state = hw_story_manager_world_shelf_state($story_id);
        $starters = array_fill_keys(hw_story_manager_world_categories(), true);
        if ($op === 'delete') {
            $state['hidden'][] = $name;
            $state['custom'] = array_values(array_filter($state['custom'], static function ($item) use ($name) {
                return $item !== $name;
            }));
            global $wpdb;
            $table = hw_story_manager_table('hw_story_manager_entities');
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, attrs FROM %i WHERE story_id = %d AND entity_type = %s",
                $table,
                $story_id,
                'world_entry'
            ), ARRAY_A);
            foreach ((array) $rows as $row) {
                $attrs = json_decode((string) ($row['attrs'] ?? ''), true);
                if (!is_array($attrs) || trim((string) ($attrs['category'] ?? '')) !== $name) {
                    continue;
                }
                $attrs['category'] = '';
                $wpdb->update($table, ['attrs' => wp_json_encode($attrs)], ['id' => (int) $row['id']]);
            }
        } else {
            $state['hidden'] = array_values(array_filter($state['hidden'], static function ($item) use ($name) {
                return $item !== $name;
            }));
            if (!isset($starters[$name]) && !in_array($name, $state['custom'], true)) {
                $state['custom'][] = $name;
            }
        }
        update_post_meta($story_id, 'hw_story_world_shelves', [
            'custom' => array_values(array_unique($state['custom'])),
            'hidden' => array_values(array_unique($state['hidden'])),
        ]);
        wp_send_json_success(['ok' => true]);
    }
}

add_action('wp_ajax_hw_story_manager_bootstrap', 'hw_story_manager_ajax_bootstrap');
add_action('wp_ajax_hw_story_manager_brief_save', 'hw_story_manager_ajax_brief_save');
add_action('wp_ajax_hw_story_manager_entity_list', 'hw_story_manager_ajax_entity_list');
add_action('wp_ajax_hw_story_manager_entity_get', 'hw_story_manager_ajax_entity_get');
add_action('wp_ajax_hw_story_manager_entity_save', 'hw_story_manager_ajax_entity_save');
add_action('wp_ajax_hw_story_manager_entity_delete', 'hw_story_manager_ajax_entity_delete');
add_action('wp_ajax_hw_story_manager_note_list', 'hw_story_manager_ajax_note_list');
add_action('wp_ajax_hw_story_manager_note_get', 'hw_story_manager_ajax_note_get');
add_action('wp_ajax_hw_story_manager_note_save', 'hw_story_manager_ajax_note_save');
add_action('wp_ajax_hw_story_manager_note_delete', 'hw_story_manager_ajax_note_delete');
add_action('wp_ajax_hw_story_manager_link_set', 'hw_story_manager_ajax_link_set');
add_action('wp_ajax_hw_story_manager_link_unset', 'hw_story_manager_ajax_link_unset');
add_action('wp_ajax_hw_story_manager_search', 'hw_story_manager_ajax_search');
add_action('wp_ajax_hw_story_manager_preview', 'hw_story_manager_ajax_preview');
add_action('wp_ajax_hw_story_manager_details_save', 'hw_story_manager_ajax_details_save');
add_action('wp_ajax_hw_story_manager_media_upload', 'hw_story_manager_ajax_media_upload');
add_action('wp_ajax_hw_story_manager_world_category', 'hw_story_manager_ajax_world_category');
add_action('wp_ajax_hw_story_manager_index_category', 'hw_story_manager_ajax_index_category');
