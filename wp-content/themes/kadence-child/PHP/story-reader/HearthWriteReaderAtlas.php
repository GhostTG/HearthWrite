<?php
/**
 * Reader-facing interactive Atlas payload & story-page helpers.
 *
 * Exposes read-only AJAX endpoint `hw_reader_atlas_payload` (logged-in + guest)
 * for maps marked `attrs['reader_visible'] === '1'` on a story. Enforces strict
 * server-side spoiler stripping so future/unpublished chapters, future pins,
 * future keyframes, and private author notes are never sent to the client.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_reader_atlas_table_name')) {
    /**
     * Resolve a Story Manager table name safely.
     */
    function hw_reader_atlas_table_name(string $suffix): string {
        if (function_exists('hw_story_manager_table')) {
            return (string) hw_story_manager_table($suffix);
        }
        if (function_exists('hw_table_name')) {
            return (string) hw_table_name($suffix);
        }
        global $wpdb;
        return $wpdb->prefix . ltrim($suffix, '_');
    }
}

if (!function_exists('hw_reader_atlas_table_exists')) {
    /**
     * Memoized check that the Story Manager entities table exists.
     */
    function hw_reader_atlas_table_exists(string $table): bool {
        static $cache = [];
        if (array_key_exists($table, $cache)) {
            return $cache[$table];
        }
        global $wpdb;
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        $cache[$table] = ($found === $table);
        return $cache[$table];
    }
}

if (!function_exists('hw_reader_atlas_decode_attrs')) {
    /**
     * Decode an entity's JSON attrs column into a flat array.
     *
     * @param mixed $raw
     * @return array<string,mixed>
     */
    function hw_reader_atlas_decode_attrs($raw): array {
        if (is_array($raw)) {
            return $raw;
        }
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}

if (!function_exists('hw_reader_atlas_can_view_story')) {
    /**
     * Verify a story exists and is readable by the current visitor.
     * Published stories are public; unpublished stories are visible only to the
     * story author or users with `manage_options` previewing.
     */
    function hw_reader_atlas_can_view_story(int $story_id): bool {
        if ($story_id <= 0) {
            return false;
        }
        $post = get_post($story_id);
        if (!$post instanceof WP_Post || $post->post_type !== 'story') {
            return false;
        }
        if ($post->post_status === 'publish' && !post_password_required($post)) {
            return true;
        }
        if (!is_user_logged_in()) {
            return false;
        }
        $user_id = (int) get_current_user_id();
        return ((int) $post->post_author === $user_id) || current_user_can('manage_options');
    }
}

if (!function_exists('hw_story_has_reader_atlas')) {
    /**
     * Fast, memoized check: true if the story has at least one map with
     * `attrs['reader_visible'] === '1'`.
     */
    function hw_story_has_reader_atlas(int $story_id): bool {
        static $cache = [];
        if ($story_id <= 0) {
            return false;
        }
        if (array_key_exists($story_id, $cache)) {
            return $cache[$story_id];
        }
        $table = hw_reader_atlas_table_name('hw_story_manager_entities');
        if (!hw_reader_atlas_table_exists($table)) {
            $cache[$story_id] = false;
            return false;
        }
        global $wpdb;
        $rows = $wpdb->get_col($wpdb->prepare(
            'SELECT attrs FROM %i WHERE story_id = %d AND entity_type = %s',
            $table,
            $story_id,
            'map'
        ));
        if (!is_array($rows) || $rows === []) {
            $cache[$story_id] = false;
            return false;
        }
        foreach ($rows as $raw_attrs) {
            $attrs = hw_reader_atlas_decode_attrs($raw_attrs);
            if (($attrs['reader_visible'] ?? '') === '1') {
                $cache[$story_id] = true;
                return true;
            }
        }
        $cache[$story_id] = false;
        return false;
    }
}

if (!function_exists('hw_reader_atlas_published_chapters')) {
    /**
     * Return ordered published chapters for a story (1-based `order`).
     * Never includes draft, scheduled, pending, private, or trashed chapters.
     *
     * @return list<array{id:int,order:int,title:string,url:string}>
     */
    function hw_reader_atlas_published_chapters(int $story_id): array {
        if ($story_id <= 0) {
            return [];
        }
        $query = new WP_Query([
            'post_type' => 'chapter',
            'post_status' => 'publish',
            'has_password' => false,
            'posts_per_page' => -1,
            'orderby' => 'date',
            'order' => 'ASC',
            'no_found_rows' => true,
            'update_post_term_cache' => false,
            'meta_query' => [
                [
                    'key' => 'story',
                    'value' => $story_id,
                    'compare' => '=',
                ],
            ],
        ]);
        $chapters = [];
        $order = 0;
        foreach ($query->posts as $post) {
            if (!$post instanceof WP_Post || $post->post_status !== 'publish') {
                continue;
            }
            $order++;
            $chapters[] = [
                'id' => (int) $post->ID,
                'order' => $order,
                'title' => sanitize_text_field(get_the_title($post)),
                'url' => esc_url_raw((string) get_permalink($post)),
            ];
        }
        return $chapters;
    }
}

if (!function_exists('hw_reader_atlas_reader_max_chapter')) {
    /**
     * Determine the logged-in reader's furthest read published chapter order.
     * Returns 0 for guests or readers with no recorded progress on this story.
     *
     * @param array<int,int> $order_by_id Map of published chapter_id => 1-based order.
     */
    function hw_reader_atlas_reader_max_chapter(int $story_id, array $order_by_id): int {
        if ($story_id <= 0 || $order_by_id === [] || !is_user_logged_in()) {
            return 0;
        }
        $max_order = 0;
        if (function_exists('hw_get_last_read_chapter_id')) {
            $last_id = (int) hw_get_last_read_chapter_id($story_id);
            if ($last_id > 0 && isset($order_by_id[$last_id])) {
                $max_order = max($max_order, $order_by_id[$last_id]);
            }
        }
        if (function_exists('hw_get_reader_opened_chapter_ids')) {
            $reader_key = function_exists('hw_current_user_or_guest_key')
                ? (string) hw_current_user_or_guest_key()
                : ('user_' . (int) get_current_user_id());
            $opened = hw_get_reader_opened_chapter_ids($story_id, $reader_key);
            if (is_array($opened)) {
                foreach ($opened as $cid) {
                    $cid = (int) $cid;
                    if (isset($order_by_id[$cid])) {
                        $max_order = max($max_order, $order_by_id[$cid]);
                    }
                }
            }
        }
        return $max_order;
    }
}

if (!function_exists('hw_reader_atlas_story_progress')) {
    /**
     * Convenience helper for Story Hero mount `data-*` attributes.
     *
     * @return array{max_published:int,reader_progress:int}
     */
    function hw_reader_atlas_story_progress(int $story_id): array {
        $published = hw_reader_atlas_published_chapters($story_id);
        $order_by_id = [];
        foreach ($published as $ch) {
            $order_by_id[$ch['id']] = $ch['order'];
        }
        $max_published = count($published);
        $reader_progress = min($max_published, hw_reader_atlas_reader_max_chapter($story_id, $order_by_id));
        return [
            'max_published' => $max_published,
            'reader_progress' => $reader_progress,
        ];
    }
}

if (!function_exists('hw_reader_atlas_clamp_axis')) {
    /**
     * Clamp a 0–100 coordinate/axis value to 1 decimal place.
     *
     * @param mixed $value
     */
    function hw_reader_atlas_clamp_axis($value, float $default = 0.0): float {
        if (!is_numeric($value) || !is_finite((float) $value)) {
            return $default;
        }
        $n = (float) $value;
        if ($n < 0.0) {
            $n = 0.0;
        } elseif ($n > 100.0) {
            $n = 100.0;
        }
        return round($n, 1);
    }
}

if (!function_exists('hw_reader_atlas_parse_points')) {
    /**
     * Parse and clamp a marker's polyline/polygon points array (0–100 coords).
     *
     * @param mixed $raw
     * @return list<array{0:float,1:float}>
     */
    function hw_reader_atlas_parse_points($raw): array {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $points = [];
        foreach ($raw as $pt) {
            if (count($points) >= 200) {
                break;
            }
            if (!is_array($pt) || !isset($pt[0], $pt[1])) {
                continue;
            }
            $points[] = [
                hw_reader_atlas_clamp_axis($pt[0]),
                hw_reader_atlas_clamp_axis($pt[1]),
            ];
        }
        return $points;
    }
}

if (!function_exists('hw_reader_atlas_parse_keyframes')) {
    /**
     * Parse and sort temporal keyframes for server-side evaluation only.
     *
     * @param mixed $raw
     * @return list<array<string,mixed>>
     */
    function hw_reader_atlas_parse_keyframes($raw): array {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $frames = [];
        foreach (array_slice($raw, 0, 24) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $t = $row['t'] ?? null;
            if (!is_numeric($t) || !is_finite((float) $t)) {
                continue;
            }
            $t_val = (float) $t;
            if ($t_val < 0.0 || $t_val > 100.0) {
                continue;
            }
            $t_val = round($t_val, 1);
            $frame = ['t' => $t_val];
            if (isset($row['x']) && is_numeric($row['x']) && is_finite((float) $row['x'])) {
                $frame['x'] = hw_reader_atlas_clamp_axis($row['x']);
            }
            if (isset($row['y']) && is_numeric($row['y']) && is_finite((float) $row['y'])) {
                $frame['y'] = hw_reader_atlas_clamp_axis($row['y']);
            }
            if (isset($row['swatch']) && is_string($row['swatch'])) {
                $sw = sanitize_key($row['swatch']);
                if (in_array($sw, ['accent', 'ok', 'gold', 'info'], true)) {
                    $frame['swatch'] = $sw;
                }
            }
            if (isset($row['label']) && is_string($row['label'])) {
                $lbl = sanitize_text_field($row['label']);
                $frame['label'] = function_exists('mb_substr') ? mb_substr($lbl, 0, 120) : substr($lbl, 0, 120);
            }
            if (array_key_exists('hidden', $row) && is_bool($row['hidden'])) {
                $frame['hidden'] = $row['hidden'];
            }
            $frames[(string) $t_val] = $frame;
        }
        ksort($frames, SORT_NUMERIC);
        return array_values($frames);
    }
}

if (!function_exists('hw_reader_atlas_sanitize_map_attrs')) {
    /**
     * Extract only safe public visual attrs for a shared map.
     *
     * @param array<string,mixed> $attrs
     * @return array<string,mixed>
     */
    function hw_reader_atlas_sanitize_map_attrs(array $attrs): array {
        $base = (($attrs['base'] ?? '') === 'image') ? 'image' : 'sketch';
        $out = [
            'base' => $base,
        ];
        if (isset($attrs['preset']) && is_scalar($attrs['preset'])) {
            $out['preset'] = sanitize_key((string) $attrs['preset']);
        }
        if (isset($attrs['seed']) && is_scalar($attrs['seed'])) {
            $out['seed'] = sanitize_text_field((string) $attrs['seed']);
        }
        foreach (['map_style', 'map_theme', 'climate', 'sea_level'] as $key) {
            if (isset($attrs[$key]) && is_scalar($attrs[$key]) && (string) $attrs[$key] !== '') {
                $out[$key] = sanitize_key((string) $attrs[$key]);
            }
        }
        if (isset($attrs['floor_level']) && is_numeric($attrs['floor_level'])) {
            $out['floor_level'] = max(-5, min(20, (int) $attrs['floor_level']));
        }
        foreach (['w', 'h'] as $dim) {
            if (isset($attrs[$dim]) && is_numeric($attrs[$dim]) && (int) $attrs[$dim] > 0) {
                $out[$dim] = min(20000, absint($attrs[$dim]));
            }
        }
        $scale_raw = $attrs['width_km'] ?? ($attrs['scale_km'] ?? null);
        if ($scale_raw !== null && is_numeric($scale_raw) && (int) $scale_raw > 0) {
            $out['scale_km'] = min(1000000, absint($scale_raw));
        }
        if (isset($attrs['image_url']) && is_string($attrs['image_url']) && $attrs['image_url'] !== '') {
            $safe_url = esc_url_raw($attrs['image_url'], ['http', 'https']);
            if ($safe_url !== '') {
                $out['image_url'] = $safe_url;
            }
        }
        foreach (['layers', 'features', 'sculpt_ops', 'sketch'] as $json_key) {
            if (isset($attrs[$json_key]) && is_string($attrs[$json_key]) && $attrs[$json_key] !== '') {
                $decoded = json_decode($attrs[$json_key], true);
                if (is_array($decoded)) {
                    $out[$json_key] = $decoded;
                }
            }
        }
        if (($attrs['temporal_enabled'] ?? '') === '1') {
            $out['temporal_enabled'] = true;
        }
        return $out;
    }
}

if (!function_exists('hw_reader_atlas_sanitize_marker_attrs')) {
    /**
     * Extract strictly allowlisted public visual attrs for a revealed marker.
     *
     * @param array<string,mixed> $attrs
     * @return array<string,mixed>
     */
    function hw_reader_atlas_sanitize_marker_attrs(array $attrs, string $resolved_label, string $resolved_swatch): array {
        $icon = isset($attrs['icon']) && is_scalar($attrs['icon'])
            ? sanitize_key((string) $attrs['icon'])
            : '';

        $raw_color = '';
        if (isset($attrs['color']) && is_scalar($attrs['color'])) {
            $raw_color = trim((string) $attrs['color']);
        } elseif (isset($attrs['custom_color']) && is_scalar($attrs['custom_color'])) {
            $raw_color = trim((string) $attrs['custom_color']);
        }
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', $raw_color) ? strtolower($raw_color) : '';

        $curve = '';
        if (isset($attrs['curve']) && is_scalar($attrs['curve'])) {
            $curve = sanitize_text_field((string) $attrs['curve']);
        }

        $raw_line = isset($attrs['line_style']) && is_scalar($attrs['line_style'])
            ? sanitize_key((string) $attrs['line_style'])
            : (isset($attrs['style']) && is_scalar($attrs['style']) ? sanitize_key((string) $attrs['style']) : '');
        $line_style = in_array($raw_line, ['solid', 'dashed', 'dotted'], true) ? $raw_line : 'solid';

        $font_size = '';
        if (isset($attrs['font_size']) && is_scalar($attrs['font_size'])) {
            $fs = sanitize_key((string) $attrs['font_size']);
            if (in_array($fs, ['xs', 'sm', 'md', 'lg', 'xl'], true)) {
                $font_size = $fs;
            } elseif (is_numeric($attrs['font_size'])) {
                $font_size = (string) max(8, min(48, (int) $attrs['font_size']));
            }
        }

        $raw_font_style = isset($attrs['font_style']) && is_scalar($attrs['font_style'])
            ? sanitize_key((string) $attrs['font_style'])
            : '';
        $font_style = in_array($raw_font_style, ['normal', 'italic', 'bold', 'serif', 'caps'], true)
            ? $raw_font_style
            : '';

        $rotation = 0.0;
        if (isset($attrs['rotation']) && is_numeric($attrs['rotation']) && is_finite((float) $attrs['rotation'])) {
            $rot = (float) $attrs['rotation'];
            if ($rot < -360.0) {
                $rot = -360.0;
            } elseif ($rot > 360.0) {
                $rot = 360.0;
            }
            $rotation = round($rot, 1);
        }

        $label = sanitize_text_field($resolved_label);
        $label = function_exists('mb_substr') ? mb_substr($label, 0, 120) : substr($label, 0, 120);

        return [
            'icon' => $icon,
            'color' => $color,
            'swatch' => $resolved_swatch,
            'curve' => $curve,
            'line_style' => $line_style,
            'font_size' => $font_size,
            'font_style' => $font_style,
            'rotation' => $rotation,
            'label' => $label,
        ];
    }
}

if (!function_exists('hw_reader_atlas_build_payload')) {
    /**
     * Build the spoiler-stripped Reader Atlas payload for a story.
     *
     * @param int|null $requested_max_chapter Optional reader-selected scrubber chapter.
     * @return array<string,mixed>
     */
    function hw_reader_atlas_build_payload(int $story_id, ?int $requested_max_chapter = null): array {
        $published_chapters = hw_reader_atlas_published_chapters($story_id);
        $order_by_id = [];
        $chapter_by_id = [];
        foreach ($published_chapters as $ch) {
            $order_by_id[$ch['id']] = $ch['order'];
            $chapter_by_id[$ch['id']] = $ch;
        }
        $max_published = count($published_chapters);
        $reader_max_chapter = min($max_published, hw_reader_atlas_reader_max_chapter($story_id, $order_by_id));

        if ($requested_max_chapter !== null) {
            $effective_max_chapter = min($max_published, max(0, $requested_max_chapter));
        } else {
            $effective_max_chapter = $reader_max_chapter;
        }

        // Only expose published chapters up to effective_max_chapter.
        $revealed_chapters = [];
        foreach ($published_chapters as $ch) {
            if ($ch['order'] <= $effective_max_chapter) {
                $revealed_chapters[] = $ch;
            }
        }

        $effective_t = $max_published > 0
            ? round(($effective_max_chapter / $max_published) * 100.0, 1)
            : 0.0;

        $entities_table = hw_reader_atlas_table_name('hw_story_manager_entities');
        $links_table = hw_reader_atlas_table_name('hw_story_manager_links');

        if (!hw_reader_atlas_table_exists($entities_table)) {
            return [
                'story_id' => $story_id,
                'max_published_chapter' => $max_published,
                'reader_max_chapter' => $reader_max_chapter,
                'effective_max_chapter' => $effective_max_chapter,
                'chapters' => $revealed_chapters,
                'maps' => [],
            ];
        }

        global $wpdb;
        $entity_rows = $wpdb->get_results($wpdb->prepare(
            'SELECT id, entity_type, parent_id, name, summary, media_id, sort_order, attrs FROM %i WHERE story_id = %d AND entity_type IN (%s, %s, %s, %s) ORDER BY sort_order ASC, name ASC',
            $entities_table,
            $story_id,
            'map',
            'map_marker',
            'location',
            'timeline_event'
        ), ARRAY_A);

        $shared_maps = [];
        $shared_map_ids = [];
        $markers_by_map = [];
        $locations_by_id = [];
        $events_by_id = [];

        foreach ($entity_rows ?: [] as $row) {
            $id = (int) ($row['id'] ?? 0);
            $type = (string) ($row['entity_type'] ?? '');
            $attrs = hw_reader_atlas_decode_attrs($row['attrs'] ?? '');
            if ($type === 'map') {
                if (($attrs['reader_visible'] ?? '') === '1') {
                    $shared_maps[$id] = [
                        'row' => $row,
                        'attrs' => $attrs,
                    ];
                    $shared_map_ids[$id] = true;
                }
            } elseif ($type === 'map_marker') {
                $parent_id = (int) ($row['parent_id'] ?? 0);
                if (!isset($markers_by_map[$parent_id])) {
                    $markers_by_map[$parent_id] = [];
                }
                $markers_by_map[$parent_id][] = [
                    'row' => $row,
                    'attrs' => $attrs,
                ];
            } elseif ($type === 'location') {
                $locations_by_id[$id] = [
                    'id' => $id,
                    'name' => sanitize_text_field((string) ($row['name'] ?? '')),
                    'summary' => sanitize_textarea_field((string) ($row['summary'] ?? '')),
                ];
            } elseif ($type === 'timeline_event') {
                $events_by_id[$id] = [
                    'id' => $id,
                    'attrs' => $attrs,
                ];
            }
        }

        if ($shared_maps === []) {
            return [
                'story_id' => $story_id,
                'max_published_chapter' => $max_published,
                'reader_max_chapter' => $reader_max_chapter,
                'effective_max_chapter' => $effective_max_chapter,
                'chapters' => $revealed_chapters,
                'maps' => [],
            ];
        }

        // Load links for this story to resolve marker -> location, marker -> chapter,
        // location -> chapter, and marker/location -> timeline_event -> chapter.
        $entity_to_entities = [];
        $entity_to_chapters = [];
        if (hw_reader_atlas_table_exists($links_table)) {
            $link_rows = $wpdb->get_results($wpdb->prepare(
                'SELECT from_kind, from_id, to_kind, to_id FROM %i WHERE story_id = %d',
                $links_table,
                $story_id
            ), ARRAY_A);
            foreach ($link_rows ?: [] as $link) {
                $fk = (string) ($link['from_kind'] ?? '');
                $fid = (int) ($link['from_id'] ?? 0);
                $tk = (string) ($link['to_kind'] ?? '');
                $tid = (int) ($link['to_id'] ?? 0);
                if ($fid <= 0 || $tid <= 0) {
                    continue;
                }
                if ($fk === 'entity' && $tk === 'entity') {
                    $entity_to_entities[$fid][$tid] = true;
                    $entity_to_entities[$tid][$fid] = true;
                } elseif ($fk === 'entity' && $tk === 'chapter') {
                    $entity_to_chapters[$fid][$tid] = true;
                } elseif ($fk === 'chapter' && $tk === 'entity') {
                    $entity_to_chapters[$tid][$fid] = true;
                }
            }
        }

        $maps_out = [];
        foreach ($shared_maps as $map_id => $map_data) {
            $row = $map_data['row'];
            $attrs = $map_data['attrs'];
            $media_id = (int) ($row['media_id'] ?? 0);
            $media_url = $media_id > 0 ? (string) wp_get_attachment_image_url($media_id, 'large') : '';
            $parent_id = (int) ($row['parent_id'] ?? 0);
            if ($parent_id > 0 && !isset($shared_map_ids[$parent_id])) {
                // Never leak IDs of unshared parent maps.
                $parent_id = 0;
            }

            $revealed_markers = [];
            foreach ($markers_by_map[$map_id] ?? [] as $marker_data) {
                $m_row = $marker_data['row'];
                $m_attrs = $marker_data['attrs'];
                $marker_id = (int) ($m_row['id'] ?? 0);

                // 1. Explicit chapter gating attrs (if author/tool set any).
                $explicit_blocked = false;
                foreach (['reveal_chapter', 'first_chapter', 'min_chapter', 'spoiler_chapter', 'chapter_order'] as $gate_key) {
                    if (isset($m_attrs[$gate_key]) && is_numeric($m_attrs[$gate_key]) && (int) $m_attrs[$gate_key] > $effective_max_chapter) {
                        $explicit_blocked = true;
                        break;
                    }
                }
                if (!$explicit_blocked && isset($m_attrs['first_chapter_id']) && is_numeric($m_attrs['first_chapter_id']) && (int) $m_attrs['first_chapter_id'] > 0) {
                    $fcid = (int) $m_attrs['first_chapter_id'];
                    if (!isset($order_by_id[$fcid]) || $order_by_id[$fcid] > $effective_max_chapter) {
                        $explicit_blocked = true;
                    }
                }
                if ($explicit_blocked) {
                    continue;
                }

                // 2. Temporal lifespan & keyframe gating (server-side evaluation).
                $lifespan_start = (isset($m_attrs['lifespan_start']) && $m_attrs['lifespan_start'] !== '' && is_numeric($m_attrs['lifespan_start']))
                    ? hw_reader_atlas_clamp_axis($m_attrs['lifespan_start'])
                    : null;
                $lifespan_end = (isset($m_attrs['lifespan_end']) && $m_attrs['lifespan_end'] !== '' && is_numeric($m_attrs['lifespan_end']))
                    ? hw_reader_atlas_clamp_axis($m_attrs['lifespan_end'])
                    : null;

                if ($lifespan_start !== null && $effective_t < $lifespan_start) {
                    continue;
                }
                if ($lifespan_end !== null && $effective_t > $lifespan_end) {
                    continue;
                }

                $kind_raw = sanitize_key((string) ($m_attrs['kind'] ?? 'pin'));
                $kind = in_array($kind_raw, ['pin', 'region', 'route'], true) ? $kind_raw : 'pin';
                $base_x = hw_reader_atlas_clamp_axis($m_attrs['x'] ?? 50, 50.0);
                $base_y = hw_reader_atlas_clamp_axis($m_attrs['y'] ?? 50, 50.0);
                $x = $base_x;
                $y = $base_y;
                $swatch_raw = sanitize_key((string) ($m_attrs['swatch'] ?? 'accent'));
                $swatch = in_array($swatch_raw, ['accent', 'ok', 'gold', 'info'], true) ? $swatch_raw : 'accent';
                $label = isset($m_attrs['label']) && is_scalar($m_attrs['label']) ? (string) $m_attrs['label'] : '';
                $hidden = false;

                $keyframes = hw_reader_atlas_parse_keyframes($m_attrs['keyframes'] ?? []);
                foreach ($keyframes as $frame) {
                    if ($frame['t'] > $effective_t) {
                        // Never apply or expose future keyframes.
                        break;
                    }
                    if (isset($frame['x'])) {
                        $x = (float) $frame['x'];
                    }
                    if (isset($frame['y'])) {
                        $y = (float) $frame['y'];
                    }
                    if (isset($frame['swatch'])) {
                        $swatch = (string) $frame['swatch'];
                    }
                    if (isset($frame['label'])) {
                        $label = (string) $frame['label'];
                    }
                    if (array_key_exists('hidden', $frame)) {
                        $hidden = (bool) $frame['hidden'];
                    }
                }
                if ($hidden) {
                    continue;
                }

                // 3. Linked location, timeline events, and chapter gating.
                $linked_location = null;
                $linked_chapter_ids = [];
                foreach (array_keys($entity_to_chapters[$marker_id] ?? []) as $cid) {
                    $linked_chapter_ids[(int) $cid] = true;
                }

                $linked_event_ids = [];
                foreach (array_keys($entity_to_entities[$marker_id] ?? []) as $other_id) {
                    if ($linked_location === null && isset($locations_by_id[$other_id])) {
                        $linked_location = $locations_by_id[$other_id];
                        foreach (array_keys($entity_to_chapters[$other_id] ?? []) as $cid) {
                            $linked_chapter_ids[(int) $cid] = true;
                        }
                        foreach (array_keys($entity_to_entities[$other_id] ?? []) as $loc_other) {
                            if (isset($events_by_id[$loc_other])) {
                                $linked_event_ids[$loc_other] = true;
                            }
                        }
                    } elseif (isset($events_by_id[$other_id])) {
                        $linked_event_ids[$other_id] = true;
                    }
                }

                foreach (array_keys($linked_event_ids) as $event_id) {
                    foreach (array_keys($entity_to_chapters[$event_id] ?? []) as $cid) {
                        $linked_chapter_ids[(int) $cid] = true;
                    }
                }

                // If the marker has any linked chapters/events with chapters, at least
                // one must be published and <= effective_max_chapter; otherwise omit!
                $marker_chapters = [];
                if ($linked_chapter_ids !== []) {
                    foreach (array_keys($linked_chapter_ids) as $cid) {
                        if (isset($order_by_id[$cid]) && $order_by_id[$cid] <= $effective_max_chapter) {
                            $marker_chapters[$order_by_id[$cid]] = [
                                'id' => $chapter_by_id[$cid]['id'],
                                'order' => $chapter_by_id[$cid]['order'],
                                'title' => $chapter_by_id[$cid]['title'],
                                'url' => $chapter_by_id[$cid]['url'],
                            ];
                        }
                    }
                    if ($marker_chapters === []) {
                        continue;
                    }
                    ksort($marker_chapters, SORT_NUMERIC);
                } elseif ($linked_event_ids !== []) {
                    // Check event axis_start gating when linked to timeline events without chapter links.
                    $any_event_revealed = false;
                    $has_event_axis = false;
                    foreach (array_keys($linked_event_ids) as $event_id) {
                        $ev_attrs = $events_by_id[$event_id]['attrs'] ?? [];
                        if (isset($ev_attrs['axis_start']) && $ev_attrs['axis_start'] !== '' && is_numeric($ev_attrs['axis_start'])) {
                            $has_event_axis = true;
                            if (hw_reader_atlas_clamp_axis($ev_attrs['axis_start']) <= $effective_t) {
                                $any_event_revealed = true;
                                break;
                            }
                        } else {
                            $any_event_revealed = true;
                        }
                    }
                    if ($has_event_axis && !$any_event_revealed) {
                        continue;
                    }
                }

                $points = hw_reader_atlas_parse_points($m_attrs['points'] ?? []);
                if ($points !== [] && ($x !== $base_x || $y !== $base_y)) {
                    $dx = $x - $base_x;
                    $dy = $y - $base_y;
                    $shifted = [];
                    foreach ($points as $pt) {
                        $shifted[] = [
                            hw_reader_atlas_clamp_axis($pt[0] + $dx),
                            hw_reader_atlas_clamp_axis($pt[1] + $dy),
                        ];
                    }
                    $points = $shifted;
                }

                $safe_attrs = hw_reader_atlas_sanitize_marker_attrs($m_attrs, $label, $swatch);
                $marker_name = sanitize_text_field((string) ($m_row['name'] ?? ''));
                if ($safe_attrs['label'] !== '') {
                    $marker_name = $safe_attrs['label'];
                }

                $revealed_markers[] = [
                    'id' => $marker_id,
                    'name' => $marker_name,
                    'kind' => $kind,
                    'x' => $x,
                    'y' => $y,
                    'points' => $points,
                    'attrs' => $safe_attrs,
                    'location' => $linked_location,
                    'chapters' => array_values($marker_chapters),
                ];
            }

            $maps_out[] = [
                'id' => $map_id,
                'parent_id' => $parent_id,
                'name' => sanitize_text_field((string) ($row['name'] ?? '')),
                'summary' => sanitize_textarea_field((string) ($row['summary'] ?? '')),
                'media_url' => $media_url !== '' ? esc_url_raw($media_url) : '',
                'sort_order' => (int) ($row['sort_order'] ?? 0),
                'attrs' => hw_reader_atlas_sanitize_map_attrs($attrs),
                'markers' => $revealed_markers,
            ];
        }

        return [
            'story_id' => $story_id,
            'max_published_chapter' => $max_published,
            'reader_max_chapter' => $reader_max_chapter,
            'effective_max_chapter' => $effective_max_chapter,
            'chapters' => $revealed_chapters,
            'maps' => $maps_out,
        ];
    }
}

if (!function_exists('hw_ajax_reader_atlas_payload')) {
    /**
     * Read-only AJAX handler returning the spoiler-stripped Reader Atlas JSON.
     */
    function hw_ajax_reader_atlas_payload(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');

        $story_id = isset($_REQUEST['story_id']) ? absint($_REQUEST['story_id']) : 0;
        if (!hw_reader_atlas_can_view_story($story_id)) {
            wp_send_json_error(['message' => __('Story not found.', 'default')], 404);
        }

        $requested_max = null;
        if (isset($_REQUEST['max_chapter'])) {
            $raw_max = trim(sanitize_text_field(wp_unslash((string) $_REQUEST['max_chapter'])));
            if ($raw_max !== '' && is_numeric($raw_max)) {
                $requested_max = max(0, (int) $raw_max);
            }
        }

        $payload = hw_reader_atlas_build_payload($story_id, $requested_max);
        wp_send_json_success($payload);
    }
}
add_action('wp_ajax_hw_reader_atlas_payload', 'hw_ajax_reader_atlas_payload');
add_action('wp_ajax_nopriv_hw_reader_atlas_payload', 'hw_ajax_reader_atlas_payload');
