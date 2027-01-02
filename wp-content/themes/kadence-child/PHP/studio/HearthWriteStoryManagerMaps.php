<?php
/**
 * Story Manager maps.
 *
 * A map is an entity. A pin, region, or route is a map_marker whose parent is that map.
 * Coordinates are 0–100. Link roles used by the desk are an allowlist.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_story_manager_link_roles')) {
    /**
     * Roles the desk sets on purpose. A relationship label is a separate case.
     *
     * @return string[]
     */
    function hw_story_manager_link_roles(): array {
        return ['related', 'appears', 'timeline', 'timeline_flow', 'flow', 'plot', 'chapter_note', 'drafted', 'pin_of', 'placed'];
    }
}

if (!function_exists('hw_story_manager_link_role_allowed')) {
    /**
     * System roles, or a short relationship label such as Brother.
     */
    function hw_story_manager_link_role_allowed(string $role): bool {
        if (in_array($role, hw_story_manager_link_roles(), true)) {
            return true;
        }
        return (bool) preg_match("/^[\\p{L}][\\p{L}\\p{N} '\\-]{0,31}$/u", $role);
    }
}

if (!function_exists('hw_story_manager_attach_error_status')) {
    function hw_story_manager_attach_error_status(object $error, string $code, int $status): void {
        if (method_exists($error, 'add_data')) {
            $error->add_data(['status' => $status], $code);
        }
    }
}

if (!function_exists('hw_story_manager_make_error')) {
    function hw_story_manager_make_error(string $code, string $message, int $status = 400): WP_Error {
        $error = new WP_Error($code, $message);
        hw_story_manager_attach_error_status($error, $code, $status);
        return $error;
    }
}

if (!function_exists('hw_story_manager_error_status')) {
    function hw_story_manager_error_status(object $error): int {
        $data = method_exists($error, 'get_error_data') ? $error->get_error_data() : null;
        return (is_array($data) && isset($data['status'])) ? (int) $data['status'] : 400;
    }
}

if (!function_exists('hw_story_manager_clamp_number')) {
    /** One decimal on the 0–100 map axis. */
    function hw_story_manager_clamp_number(mixed $value): float {
        $n = is_numeric($value) ? (float) $value : 0.0;
        return round(max(0.0, min(100.0, $n)), 1);
    }
}

if (!function_exists('hw_story_manager_encode_points')) {
    /**
     * At most 200 points. Stored as a JSON string inside attrs.
     *
     * @param mixed $value
     */
    function hw_story_manager_encode_points($value): string {
        $rows = hw_story_manager_decode_json_array($value);
        if ($rows === null) {
            return '[]';
        }
        $points = [];
        foreach ($rows as $point) {
            if (count($points) >= 200) {
                break;
            }
            if (is_array($point) && isset($point[0], $point[1])) {
                $points[] = [hw_story_manager_clamp_number($point[0]), hw_story_manager_clamp_number($point[1])];
            }
        }
        return wp_json_encode($points) ?: '[]';
    }
}

if (!function_exists('hw_story_manager_swatch_key')) {
    function hw_story_manager_swatch_key(mixed $value): string {
        $swatch = sanitize_key((string) $value);
        return in_array($swatch, ['accent', 'ok', 'gold', 'info'], true) ? $swatch : 'accent';
    }
}

if (!function_exists('hw_story_manager_encode_sketch')) {
    /**
     * Compact sketch shapes: polygon, line, or label. At most 40.
     *
     * @param mixed $value
     */
    function hw_story_manager_encode_sketch($value): string {
        $rows = hw_story_manager_decode_json_array($value);
        if ($rows === null) {
            return '[]';
        }
        $shapes = [];
        foreach ($rows as $shape) {
            if (count($shapes) >= 40 || !is_array($shape)) {
                continue;
            }
            $type = sanitize_key((string) ($shape['type'] ?? ''));
            if (!in_array($type, ['polygon', 'line', 'label'], true)) {
                continue;
            }
            $swatch = hw_story_manager_swatch_key($shape['swatch'] ?? 'accent');
            if ($type === 'label') {
                $text = sanitize_text_field((string) ($shape['text'] ?? ''));
                $text = function_exists('mb_substr') ? mb_substr($text, 0, 80) : substr($text, 0, 80);
                $shapes[] = ['type' => 'label', 'x' => hw_story_manager_clamp_number($shape['x'] ?? 0), 'y' => hw_story_manager_clamp_number($shape['y'] ?? 0), 'text' => $text, 'swatch' => $swatch];
                continue;
            }
            $points = json_decode(hw_story_manager_encode_points($shape['points'] ?? []), true);
            $shapes[] = ['type' => $type, 'points' => is_array($points) ? $points : [], 'swatch' => $swatch];
        }
        return wp_json_encode($shapes) ?: '[]';
    }
}

if (!function_exists('hw_story_manager_encode_keyframes')) {
    function hw_story_manager_encode_keyframes(mixed $value): string {
        $rows = is_string($value) ? json_decode($value, true) : $value;
        if (!is_array($rows) || !array_is_list($rows)) {
            return '[]';
        }
        $frames = [];
        foreach (array_slice($rows, 0, 24) as $row) {
            $t = is_array($row) ? ($row['t'] ?? null) : null;
            if ((!is_int($t) && !is_float($t)) || !is_finite($t) || $t < 0 || $t > 100) {
                continue;
            }
            $t = round($t, 1);
            $frame = ['t' => $t];
            foreach (['x', 'y'] as $axis) {
                $n = $row[$axis] ?? null;
                if ((is_int($n) || is_float($n)) && is_finite($n)) {
                    $frame[$axis] = hw_story_manager_clamp_number($n);
                }
            }
            if (is_string($row['swatch'] ?? null)) {
                $frame['swatch'] = hw_story_manager_swatch_key($row['swatch']);
            }
            if (is_string($row['label'] ?? null)) {
                $label = sanitize_text_field($row['label']);
                $frame['label'] = function_exists('mb_substr') ? mb_substr($label, 0, 80) : substr($label, 0, 80);
            }
            if (is_bool($row['hidden'] ?? null)) {
                $frame['hidden'] = $row['hidden'];
            }
            if (is_array($row['points'] ?? null)) {
                $pts = json_decode(hw_story_manager_encode_points($row['points']), true);
                if (is_array($pts) && count($pts) >= 2) {
                    $frame['points'] = $pts;
                }
            }
            $frames[(string) $t] = $frame;
        }
        ksort($frames, SORT_NUMERIC);
        return wp_json_encode(array_values($frames)) ?: '[]';
    }
}

if (!function_exists('hw_story_manager_max_attrs_bytes')) {
    /** Max serialized JSON size for a single entity's attrs payload (256 KB). */
    function hw_story_manager_max_attrs_bytes(): int {
        return 262144;
    }
}

if (!function_exists('hw_story_manager_decode_json_array')) {
    /**
     * Decode a JSON string or pass through an array; returns null if empty/invalid.
     *
     * @param mixed $value
     * @return array<int|string,mixed>|null
     */
    function hw_story_manager_decode_json_array($value, int $depth = 16): ?array {
        if ($value === '' || $value === null) {
            return null;
        }
        if (is_string($value)) {
            $decoded = json_decode($value, true, $depth);
            return (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : null;
        }
        return is_array($value) ? $value : null;
    }
}

if (!function_exists('hw_story_manager_encode_layers')) {
    /**
     * Validate and encode map layer visibility/opacity settings.
     *
     * @param mixed $value
     */
    function hw_story_manager_encode_layers($value): string {
        $rows = hw_story_manager_decode_json_array($value);
        if ($rows === null) {
            return '';
        }
        $out = [];
        foreach (['terrain', 'grid', 'water', 'realms', 'routes', 'pins', 'labels'] as $layer_id) {
            $entry = $rows[$layer_id] ?? null;
            if (!is_array($entry)) {
                continue;
            }
            $op = (isset($entry['opacity']) && is_numeric($entry['opacity']) && is_finite((float) $entry['opacity']))
                ? round(max(0.0, min(1.0, (float) $entry['opacity'])), 3)
                : 1.0;
            $out[$layer_id] = ['visible' => array_key_exists('visible', $entry) ? (bool) $entry['visible'] : true, 'opacity' => $op];
        }
        return $out === [] ? '' : (wp_json_encode($out) ?: '');
    }
}

if (!function_exists('hw_story_manager_encode_features')) {
    /**
     * Validate and encode procedural map feature toggle flags.
     *
     * @param mixed $value
     */
    function hw_story_manager_encode_features($value): string {
        $rows = hw_story_manager_decode_json_array($value);
        if ($rows === null) {
            return '';
        }
        $out = [];
        foreach (['contours', 'rivers', 'borders', 'relief', 'grid', 'piers', 'districts', 'transit'] as $feat_id) {
            if (!array_key_exists($feat_id, $rows)) {
                continue;
            }
            $raw = $rows[$feat_id];
            $out[$feat_id] = ($raw === true || $raw === 1 || $raw === '1' || $raw === 'true');
        }
        return $out === [] ? '' : (wp_json_encode($out) ?: '');
    }
}

if (!function_exists('hw_story_manager_encode_sculpt_ops')) {
    /**
     * Validate and encode non-destructive map sculpt operations.
     *
     * @param mixed $value
     */
    function hw_story_manager_encode_sculpt_ops($value): string {
        $rows = hw_story_manager_decode_json_array($value);
        if ($rows === null) {
            return '';
        }
        $ops = [];
        foreach ($rows as $op) {
            if (count($ops) >= 2000) {
                break;
            }
            if (!is_array($op)) {
                continue;
            }
            $kind = isset($op['k']) && is_string($op['k']) ? substr(sanitize_key($op['k']), 0, 40) : '';
            if (
                $kind === '' || !isset($op['x'], $op['y'], $op['r'])
                || !is_numeric($op['x']) || !is_finite((float) $op['x'])
                || !is_numeric($op['y']) || !is_finite((float) $op['y'])
                || !is_numeric($op['r']) || !is_finite((float) $op['r'])
            ) {
                continue;
            }
            $clean = [
                'k' => $kind,
                'x' => round(max(-0.5, min(1.5, (float) $op['x'])), 3),
                'y' => round(max(-0.5, min(1.5, (float) $op['y'])), 3),
                'r' => round(max(0.0, min(1.0, (float) $op['r'])), 3),
                's' => (isset($op['s']) && is_numeric($op['s']) && is_finite((float) $op['s']))
                    ? round(max(0.0, min(2.0, (float) $op['s'])), 2)
                    : 0.65,
            ];
            foreach (['id', 'gid'] as $id_key) {
                if (isset($op[$id_key]) && is_string($op[$id_key])) {
                    $safe_id = substr((string) preg_replace('/[^a-zA-Z0-9_.:-]/', '', $op[$id_key]), 0, 64);
                    if ($safe_id !== '') {
                        $clean[$id_key] = $safe_id;
                    }
                }
            }
            if (isset($op['rot']) && is_numeric($op['rot']) && is_finite((float) $op['rot'])) {
                $rot = (int) round(max(-360.0, min(360.0, (float) $op['rot'])));
                if ($rot !== 0) {
                    $clean['rot'] = $rot;
                }
            }
            foreach (['w', 'h'] as $dim_key) {
                if (isset($op[$dim_key]) && is_numeric($op[$dim_key]) && is_finite((float) $op[$dim_key]) && (float) $op[$dim_key] > 0.0) {
                    $clean[$dim_key] = round(max(0.001, min(2.0, (float) $op[$dim_key])), 3);
                }
            }
            if (isset($op['pts']) && is_array($op['pts'])) {
                $pts = [];
                foreach ($op['pts'] as $pt) {
                    if (count($pts) >= 500) {
                        break;
                    }
                    if (!is_array($pt) || !isset($pt[0], $pt[1]) || !is_numeric($pt[0]) || !is_numeric($pt[1])) {
                        continue;
                    }
                    $px = (float) $pt[0];
                    $py = (float) $pt[1];
                    if (is_finite($px) && is_finite($py)) {
                        $pts[] = [round(max(-0.5, min(1.5, $px)), 3), round(max(-0.5, min(1.5, $py)), 3)];
                    }
                }
                if (count($pts) >= 2) {
                    $clean['pts'] = $pts;
                }
            }
            if (isset($op['b']) && is_numeric($op['b']) && is_finite((float) $op['b'])) {
                $clean['b'] = max(-1, min(32, (int) $op['b']));
            }
            foreach (['st' => 40, 'a' => 64] as $str_key => $max_len) {
                if (isset($op[$str_key]) && is_string($op[$str_key])) {
                    $val = substr(sanitize_key($op[$str_key]), 0, $max_len);
                    if ($val !== '') {
                        $clean[$str_key] = $val;
                    }
                }
            }
            $ops[] = $clean;
        }
        return $ops === [] ? '' : (wp_json_encode($ops) ?: '');
    }
}

if (!function_exists('hw_story_manager_sanitize_attrs')) {
    /**
     * @param mixed $raw
     * @return array<string,string>
     */
    function hw_story_manager_sanitize_attrs($raw): array {
        $raw = hw_story_manager_decode_json_array($raw, 32);
        if ($raw === null) {
            return [];
        }
        $out = [];
        foreach ($raw as $key => $value) {
            if (count($out) >= 40) {
                break;
            }
            $key = sanitize_key((string) $key);
            if ($key === '') {
                continue;
            }
            if ($key === 'x' || $key === 'y') {
                $out[$key] = (string) hw_story_manager_clamp_number($value);
            } elseif ($key === 'w' || $key === 'h') {
                $out[$key] = (string) min(20000, absint($value));
            } elseif ($key === 'points') {
                $out[$key] = hw_story_manager_encode_points($value);
            } elseif ($key === 'sketch') {
                $out[$key] = hw_story_manager_encode_sketch($value);
            } elseif ($key === 'keyframes') {
                $out[$key] = hw_story_manager_encode_keyframes($value);
            } elseif ($key === 'lifespan_start' || $key === 'lifespan_end') {
                $out[$key] = is_numeric($value) && is_finite((float) $value) ? (string) hw_story_manager_clamp_number($value) : '';
            } elseif ($key === 'swatch') {
                $out[$key] = hw_story_manager_swatch_key($value);
            } elseif ($key === 'custom_color') {
                $hex = trim((string) $value);
                $out[$key] = preg_match('/^#[0-9a-fA-F]{6}$/', $hex) ? strtolower($hex) : '';
            } elseif ($key === 'pin_presets') {
                $valid = [];
                foreach (array_filter(array_map('trim', explode(',', (string) $value))) as $hex) {
                    if (preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
                        $valid[] = strtolower($hex);
                    }
                    if (count($valid) >= 12) {
                        break;
                    }
                }
                $out[$key] = implode(',', array_values(array_unique($valid)));
            } elseif ($key === 'scale_km') {
                $km = absint($value);
                $out[$key] = $km > 0 ? (string) min(1000000, $km) : '';
            } elseif ($key === 'sculpt_ops') {
                $out[$key] = hw_story_manager_encode_sculpt_ops($value);
            } elseif ($key === 'layers') {
                $out[$key] = hw_story_manager_encode_layers($value);
            } elseif ($key === 'features') {
                $out[$key] = hw_story_manager_encode_features($value);
            } elseif (is_scalar($value) || $value === null) {
                $out[$key] = sanitize_text_field((string) $value);
            }
        }
        return $out;
    }
}

if (!function_exists('hw_story_manager_entity_parent_ok')) {
    /**
     * Markers and nested maps belong to a map in the same story.
     *
     * @return true|WP_Error
     */
    function hw_story_manager_entity_parent_ok(int $story_id, string $type, int $parent_id, int $id = 0) {
        if ($type === 'map_marker' && $parent_id <= 0) {
            return hw_story_manager_make_error('parent', 'A marker belongs on a map.', 403);
        }
        if ($parent_id > 0 && ($type === 'map_marker' || $type === 'map')) {
            global $wpdb;
            $table = hw_story_manager_table('hw_story_manager_entities');
            $seen = [$id => true];
            do {
                if (isset($seen[$parent_id])) {
                    return new WP_Error('parent', 'A map cannot be its own ancestor.');
                }
                $seen[$parent_id] = true;
                $parent = $wpdb->get_row($wpdb->prepare(
                    'SELECT parent_id FROM %i WHERE id = %d AND story_id = %d AND entity_type = %s',
                    $table, $parent_id, $story_id, 'map'
                ), ARRAY_A);
                if (!is_array($parent)) {
                    return hw_story_manager_make_error('parent', 'Invalid parent map.', 403);
                }
                $parent_id = (int) $parent['parent_id'];
            } while ($type === 'map' && $parent_id > 0);
            return true;
        }
        if ($parent_id > 0 && !hw_story_manager_endpoint_belongs($story_id, 'entity', $parent_id)) {
            return hw_story_manager_make_error('parent', 'Invalid parent.', 403);
        }
        return true;
    }
}

if (!function_exists('hw_story_manager_prepare_entity')) {
    /**
     * Validate one entity write. Nothing is stored yet, so a batch can reject a conflict first.
     *
     * @param array<string,mixed> $input
     * @return array{id:int,data:array<string,mixed>}|WP_Error
     */
    function hw_story_manager_prepare_entity(int $story_id, array $input) {
        global $wpdb;
        $table = hw_story_manager_table('hw_story_manager_entities');
        $id = isset($input['id']) ? absint($input['id']) : 0;
        $type = isset($input['entity_type']) ? sanitize_key((string) $input['entity_type']) : '';
        if (!in_array($type, hw_story_manager_entity_types(), true)) {
            return new WP_Error('type', 'Invalid entity type.');
        }
        $existing = null;
        if ($id > 0) {
            if (!hw_story_manager_endpoint_belongs($story_id, 'entity', $id)) {
                return hw_story_manager_make_error('entity', 'Invalid entity.', 403);
            }
            $existing = $wpdb->get_row($wpdb->prepare(
                'SELECT updated_at, entity_type, attrs FROM %i WHERE id = %d',
                $table,
                $id
            ), ARRAY_A);
            $type = (string) ($existing['entity_type'] ?? $type);
            if (array_key_exists('base_updated_at', $input) && $input['base_updated_at'] !== null) {
                $check = hw_story_manager_conflict(
                    sanitize_text_field((string) $input['base_updated_at']),
                    (string) ($existing['updated_at'] ?? '')
                );
                if (is_wp_error($check)) {
                    return $check;
                }
            }
        }
        $status = isset($input['status']) ? sanitize_key((string) $input['status']) : '';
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
        $parent_id = isset($input['parent_id']) ? absint($input['parent_id']) : 0;
        $parent = hw_story_manager_entity_parent_ok($story_id, $type, $parent_id, $id);
        if (is_wp_error($parent)) {
            return $parent;
        }
        $max_bytes = hw_story_manager_max_attrs_bytes();
        $too_large_msg = __('Map data exceeds the 256 KB limit. Simplify or clear older sculpt strokes and try again.', 'default');
        $raw_attrs = $input['attrs'] ?? [];
        if (is_string($raw_attrs)) {
            if (strlen($raw_attrs) > $max_bytes) {
                return hw_story_manager_make_error('payload_too_large', $too_large_msg, 413);
            }
            if (trim($raw_attrs) !== '') {
                $decoded_attrs = hw_story_manager_decode_json_array($raw_attrs, 32);
                if ($decoded_attrs === null) {
                    return hw_story_manager_make_error('invalid_json', __('Invalid attributes JSON payload.', 'default'), 400);
                }
                $raw_attrs = $decoded_attrs;
            } else {
                $raw_attrs = [];
            }
        } elseif (is_array($raw_attrs)) {
            $raw_json = wp_json_encode($raw_attrs);
            if (is_string($raw_json) && strlen($raw_json) > $max_bytes) {
                return hw_story_manager_make_error('payload_too_large', $too_large_msg, 413);
            }
        } else {
            $raw_attrs = [];
        }
        foreach (['sculpt_ops', 'layers', 'features'] as $json_field) {
            if (!array_key_exists($json_field, $raw_attrs) || $raw_attrs[$json_field] === null || $raw_attrs[$json_field] === '') {
                continue;
            }
            $fv = $raw_attrs[$json_field];
            if (is_string($fv) && strlen($fv) > $max_bytes) {
                return hw_story_manager_make_error('payload_too_large', $too_large_msg, 413);
            }
            if (hw_story_manager_decode_json_array($fv, 16) === null) {
                return hw_story_manager_make_error('invalid_json', __('Invalid map data JSON format.', 'default'), 400);
            }
        }
        $attrs = hw_story_manager_sanitize_attrs($raw_attrs);
        if ($type === 'map') {
            $uid = get_current_user_id();
            $req_setting = sanitize_key((string) ($attrs['map_setting'] ?? 'fantasy')) ?: 'fantasy';
            $req_preset = sanitize_key((string) ($attrs['preset'] ?? 'world')) ?: 'world';
            $prev_attrs = ($id > 0 && is_array($existing)) ? hw_story_manager_decode_json_array($existing['attrs'] ?? null, 32) : null;
            $prev_setting = is_array($prev_attrs) ? sanitize_key((string) ($prev_attrs['map_setting'] ?? '')) : '';
            $prev_preset = is_array($prev_attrs) ? sanitize_key((string) ($prev_attrs['preset'] ?? '')) : '';
            if (($id === 0 || $req_setting !== $prev_setting) && function_exists('hw_atlas_packs_setting_unlocked') && !hw_atlas_packs_setting_unlocked($uid, $req_setting)) {
                return hw_story_manager_make_error('atlas_pack_locked', __('Unlock this genre Atlas Expansion Pack or Author Premium to use this map setting.', 'default'), 403);
            }
            if (($id === 0 || $req_preset !== $prev_preset) && function_exists('hw_atlas_packs_preset_unlocked') && !hw_atlas_packs_preset_unlocked($uid, $req_preset)) {
                return hw_story_manager_make_error('atlas_pack_locked', __('Unlock the Dungeon & Cavern Atlas Expansion Pack or Author Premium to use dungeon maps.', 'default'), 403);
            }
        }
        if ($type === 'map_marker') {
            $kind = $attrs['kind'] ?? 'pin';
            $attrs['kind'] = in_array($kind, ['region', 'route', 'label'], true) ? $kind : 'pin';
            if ($kind === 'route') {
                $attrs['style'] = ($attrs['style'] ?? '') === 'dashed' ? 'dashed' : 'solid';
            }
            if (!isset($attrs['x'])) {
                $attrs['x'] = '50';
            }
            if (!isset($attrs['y'])) {
                $attrs['y'] = '50';
            }
            $attrs['swatch'] = hw_story_manager_swatch_key($attrs['swatch'] ?? 'accent');
        }
        if ($type === 'map') {
            $attrs['base'] = (($attrs['base'] ?? '') === 'image') ? 'image' : 'sketch';
        }
        $name = isset($input['name']) ? sanitize_text_field((string) $input['name']) : '';
        if ($name === '') {
            return new WP_Error('name', 'Name is required.');
        }
        $encoded = wp_json_encode($attrs);
        if (!is_string($encoded)) {
            return hw_story_manager_make_error('invalid_json', __('Could not encode entity attributes.', 'default'), 400);
        }
        if (strlen($encoded) > $max_bytes) {
            return hw_story_manager_make_error('payload_too_large', $too_large_msg, 413);
        }
        return [
            'id' => $id,
            'data' => [
                'story_id' => $story_id,
                'entity_type' => $type,
                'parent_id' => $parent_id,
                'name' => $name,
                'summary' => isset($input['summary']) ? sanitize_textarea_field((string) $input['summary']) : '',
                'body' => isset($input['body']) ? wp_kses_post((string) $input['body']) : '',
                'media_id' => isset($input['media_id']) ? absint($input['media_id']) : 0,
                'status' => $status,
                'sort_order' => isset($input['sort_order']) ? (int) $input['sort_order'] : 0,
                'attrs' => $encoded,
                'updated_at' => current_time('mysql'),
            ],
        ];
    }
}

if (!function_exists('hw_story_manager_commit_entity')) {
    /**
     * @param array{id:int,data:array<string,mixed>} $prepared
     * @return array<string,mixed>|null
     */
    function hw_story_manager_commit_entity(array $prepared): ?array {
        global $wpdb;
        $table = hw_story_manager_table('hw_story_manager_entities');
        $id = (int) $prepared['id'];
        $data = $prepared['data'];
        if ($id > 0) {
            $ok = $wpdb->update($table, $data, ['id' => $id]);
            if ($ok === false) {
                return null;
            }
        } else {
            $data['created_at'] = $data['updated_at'];
            $ok = $wpdb->insert($table, $data);
            if ($ok === false) {
                return null;
            }
            $id = (int) $wpdb->insert_id;
        }
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $table, $id), ARRAY_A);
        $entity = hw_story_manager_format_entity($row);
        if (is_array($entity) && function_exists('hw_reader_atlas_invalidate_cache')) {
            $etype = (string) ($data['entity_type'] ?? '');
            if (in_array($etype, ['map', 'map_marker', 'location', 'timeline_event'], true)) {
                hw_reader_atlas_invalidate_cache((int) ($data['story_id'] ?? 0));
            }
        }
        return is_array($entity) ? $entity : null;
    }
}

if (!function_exists('hw_story_manager_commit_batch')) {
    /**
     * Save up to 50 rows. A conflict rejects the whole batch before any write.
     *
     * @param array<int,mixed> $items
     * @return array<int,array<string,mixed>>|WP_Error
     */
    function hw_story_manager_commit_batch(int $story_id, array $items) {
        if ($items === []) {
            return new WP_Error('batch', 'Nothing to save.');
        }
        if (count($items) > 50) {
            return new WP_Error('batch', 'Save up to 50 rows at a time.');
        }
        $prepared = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                return new WP_Error('batch', 'Invalid row.');
            }
            $row = hw_story_manager_prepare_entity($story_id, $item);
            if (is_wp_error($row)) {
                return $row;
            }
            $prepared[] = $row;
        }
        global $wpdb;
        $tx_active = (is_object($wpdb) && method_exists($wpdb, 'query')) && ($wpdb->query('START TRANSACTION') !== false);
        $saved = [];
        try {
            foreach ($prepared as $row) {
                $entity = hw_story_manager_commit_entity($row);
                if (!is_array($entity)) {
                    if ($tx_active) {
                        $wpdb->query('ROLLBACK');
                    }
                    return hw_story_manager_make_error('batch_write_failed', __('Could not save all rows; changes were rolled back.', 'default'), 500);
                }
                $saved[] = $entity;
            }
            if ($tx_active && $wpdb->query('COMMIT') === false) {
                $wpdb->query('ROLLBACK');
                return hw_story_manager_make_error('batch_write_failed', __('Could not commit batch changes.', 'default'), 500);
            }
        } catch (\Throwable $e) {
            if ($tx_active) {
                $wpdb->query('ROLLBACK');
            }
            return hw_story_manager_make_error('batch_write_failed', __('Could not save all rows; changes were rolled back.', 'default'), 500);
        }
        if (function_exists('hw_reader_atlas_invalidate_cache')) {
            hw_reader_atlas_invalidate_cache($story_id);
        }
        return $saved;
    }
}

if (!function_exists('hw_story_manager_delete_entity')) {
    /**
     * Deleting a map deletes its markers and detaches its child maps.
     *
     * @return array{deleted:int,deleted_ids:int[]}|WP_Error
     */
    function hw_story_manager_delete_entity(int $story_id, int $id) {
        if (!hw_story_manager_endpoint_belongs($story_id, 'entity', $id)) {
            return hw_story_manager_make_error('entity', 'Invalid entity.', 403);
        }
        global $wpdb;
        $table = hw_story_manager_table('hw_story_manager_entities');
        $type = (string) $wpdb->get_var($wpdb->prepare(
            'SELECT entity_type FROM %i WHERE id = %d',
            $table,
            $id
        ));
        $ids = [$id];
        if ($type === 'map') {
            $detached = $wpdb->update($table, ['parent_id' => 0], ['story_id' => $story_id, 'entity_type' => 'map', 'parent_id' => $id]);
            if ($detached === false) {
                return hw_story_manager_make_error('map_children', 'Child maps could not be detached.', 500);
            }
            $children = $wpdb->get_col($wpdb->prepare(
                'SELECT id FROM %i WHERE story_id = %d AND entity_type = %s AND parent_id = %d',
                $table,
                $story_id,
                'map_marker',
                $id
            ));
            foreach ((array) $children as $child) {
                $ids[] = (int) $child;
            }
        }
        $links = hw_story_manager_table('hw_story_manager_links');
        foreach ($ids as $entity_id) {
            $wpdb->query($wpdb->prepare(
                "DELETE FROM %i WHERE story_id = %d AND ((from_kind = 'entity' AND from_id = %d) OR (to_kind = 'entity' AND to_id = %d))",
                $links,
                $story_id,
                $entity_id,
                $entity_id
            ));
            $wpdb->delete($table, ['id' => $entity_id]);
        }
        if (function_exists('hw_reader_atlas_invalidate_cache') && in_array($type, ['map', 'map_marker', 'location', 'timeline_event'], true)) {
            hw_reader_atlas_invalidate_cache($story_id);
        }
        return ['deleted' => $id, 'deleted_ids' => $ids];
    }
}

if (!function_exists('hw_story_manager_entity_input_from_post')) {
    /**
     * @return array<string,mixed>
     */
    function hw_story_manager_entity_input_from_post(): array {
        hw_story_manager_require_author();
        $input = [
            'id' => isset($_POST['id']) ? absint($_POST['id']) : 0,
            'entity_type' => isset($_POST['entity_type']) ? sanitize_key(wp_unslash((string) $_POST['entity_type'])) : '',
            'name' => isset($_POST['name']) ? sanitize_text_field(wp_unslash((string) $_POST['name'])) : '',
            'summary' => isset($_POST['summary']) ? sanitize_textarea_field(wp_unslash((string) $_POST['summary'])) : '',
            'body' => isset($_POST['body']) ? wp_kses_post(wp_unslash((string) $_POST['body'])) : '',
            'status' => isset($_POST['status']) ? sanitize_text_field(wp_unslash((string) $_POST['status'])) : '',
            'parent_id' => isset($_POST['parent_id']) ? absint($_POST['parent_id']) : 0,
            'media_id' => isset($_POST['media_id']) ? absint($_POST['media_id']) : 0,
            'sort_order' => isset($_POST['sort_order']) ? absint($_POST['sort_order']) : 0,
            // Decode and sanitize individual attrs; sanitizing the envelope can corrupt nested JSON.
            'attrs' => isset($_POST['attrs']) ? wp_unslash((string) $_POST['attrs']) : [], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        ];
        if (isset($_POST['base_updated_at'])) {
            $input['base_updated_at'] = sanitize_text_field(wp_unslash((string) $_POST['base_updated_at']));
        }
        return $input;
    }
}

if (!function_exists('hw_story_manager_send_entity_error')) {
    function hw_story_manager_send_entity_error(WP_Error $error): void {
        $get_data = [$error, 'get_error_data'];
        $data = is_callable($get_data) ? $get_data() : null;
        wp_send_json_error([
            'message' => $error->get_error_message(),
            'code' => $error->get_error_code(),
            'updated_at' => is_array($data) ? (string) ($data['updated_at'] ?? '') : '',
        ], hw_story_manager_error_status($error));
    }
}

if (!function_exists('hw_story_manager_ajax_entity_batch_save')) {
    function hw_story_manager_ajax_entity_batch_save(): void {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        // Row JSON is sanitized per field in prepare_entity. textarea sanitizing would corrupt it.
        $raw = isset($_POST['entities']) ? wp_unslash((string) $_POST['entities']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        if (strlen($raw) > 500000) {
            wp_send_json_error(['message' => 'Save up to 50 rows at a time.', 'code' => 'batch']);
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            wp_send_json_error(['message' => 'Nothing to save.', 'code' => 'batch']);
        }
        $saved = hw_story_manager_commit_batch($story_id, $decoded);
        if (is_wp_error($saved)) {
            hw_story_manager_send_entity_error($saved);
        }
        wp_send_json_success(['entities' => $saved]);
    }
}
add_action('wp_ajax_hw_story_manager_entity_batch_save', 'hw_story_manager_ajax_entity_batch_save');
