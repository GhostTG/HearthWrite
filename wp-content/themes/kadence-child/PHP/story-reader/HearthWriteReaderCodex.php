<?php
/**
 * Spoiler-Safe Reader Codex & Returning-Reader "Previously On…" Recaps.
 *
 * Enforces strict server-side spoiler stripping on Story Manager entities
 * (allowlisted public fields only, unlock_chapter_num <= server-derived reader
 * progress) and renders quiet dismissible recaps for readers returning after
 * more than 14 days away.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_READER_CODEX_DB_VERSION')) define('HW_READER_CODEX_DB_VERSION', '1.0.0');
if (!defined('HW_READER_RECAP_GAP_DAYS')) define('HW_READER_RECAP_GAP_DAYS', 14);
if (!defined('HW_READER_RECAP_MAX_CHARS')) define('HW_READER_RECAP_MAX_CHARS', 1500);

if (!function_exists('hw_reader_codex_table')) {
    function hw_reader_codex_table(string $suffix): string {
        if (function_exists('hw_table_name')) {
            return (string) hw_table_name($suffix);
        }
        global $wpdb;
        $prefix = (isset($wpdb) && is_object($wpdb) && isset($wpdb->prefix)) ? (string) $wpdb->prefix : 'wp_';
        return $prefix . ltrim($suffix, '_');
    }
}

if (!function_exists('hw_reader_codex_table_exists')) {
    function hw_reader_codex_table_exists(string $table): bool {
        if ($table === '') return false;
        if (function_exists('hw_table_exists')) return (bool) hw_table_exists($table);
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return false;
        static $cache = [];
        $key = spl_object_id($wpdb) . ':' . $table;
        if (array_key_exists($key, $cache)) return $cache[$key];
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        return $cache[$key] = ($found === $table);
    }
}

if (!function_exists('hw_reader_codex_install')) {
    function hw_reader_codex_install(): void {
        if ((string) get_option('hw_reader_codex_db_v', '') === HW_READER_CODEX_DB_VERSION) return;
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $table = hw_reader_codex_table('hw_story_arc_recaps');
        dbDelta("CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            story_id BIGINT UNSIGNED NOT NULL,
            scope_type VARCHAR(16) NOT NULL DEFAULT 'arc',
            scope_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            recap_text TEXT NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_scope (story_id, scope_type, scope_id),
            KEY idx_story (story_id)
        ) {$charset};");
        update_option('hw_reader_codex_db_v', HW_READER_CODEX_DB_VERSION, false);
    }
}

if (!function_exists('hw_reader_codex_decode_attrs')) {
    /** @param mixed $raw @return array<string,mixed> */
    function hw_reader_codex_decode_attrs($raw): array {
        if (is_array($raw)) return $raw;
        if (!is_string($raw) || $raw === '') return [];
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}

if (!function_exists('hw_reader_codex_is_truthy')) {
    /** @param mixed $value */
    function hw_reader_codex_is_truthy($value): bool {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}

if (!function_exists('hw_reader_codex_current_reader_key')) {
    function hw_reader_codex_current_reader_key(string $reader_key = ''): string {
        $reader_key = trim($reader_key);
        if ($reader_key !== '') return sanitize_text_field($reader_key);
        if (function_exists('hw_current_user_or_guest_key')) {
            return sanitize_text_field((string) hw_current_user_or_guest_key());
        }
        if (function_exists('is_user_logged_in') && is_user_logged_in() && function_exists('get_current_user_id')) {
            $uid = (int) get_current_user_id();
            return $uid > 0 ? ('user_' . $uid) : '';
        }
        return '';
    }
}

if (!function_exists('hw_reader_codex_user_can_manage_story')) {
    function hw_reader_codex_user_can_manage_story(int $story_id, int $user_id = 0): bool {
        $uid = $user_id > 0 ? $user_id : (int) get_current_user_id();
        if ($story_id <= 0 || $uid <= 0) return false;
        $post = get_post($story_id);
        if (!is_object($post) || (string) ($post->post_type ?? '') !== 'story') return false;
        if ((int) ($post->post_author ?? 0) === $uid) return true;
        if (function_exists('current_user_can') && (current_user_can('edit_post', $story_id) || current_user_can('manage_options'))) {
            return true;
        }
        if (function_exists('hw_story_list_collaborators')) {
            foreach (hw_story_list_collaborators($story_id, 'accepted') as $collab) {
                if ((int) ($collab['user_id'] ?? 0) === $uid) return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_reader_codex_can_view_story')) {
    function hw_reader_codex_can_view_story(int $story_id): bool {
        if ($story_id <= 0) return false;
        $post = get_post($story_id);
        if (!is_object($post) || (string) ($post->post_type ?? '') !== 'story') return false;
        if ((string) ($post->post_status ?? '') === 'publish' && (!function_exists('post_password_required') || !post_password_required($post))) {
            return true;
        }
        return is_user_logged_in() && hw_reader_codex_user_can_manage_story($story_id, (int) get_current_user_id());
    }
}

if (!function_exists('hw_reader_codex_published_chapter_orders')) {
    /** @return array<int,int> */
    function hw_reader_codex_published_chapter_orders(int $story_id): array {
        if ($story_id <= 0) return [];
        $map = [];
        $ord = 0;
        if (function_exists('hw_story_get_chapter_meta_rows')) {
            foreach ((array) hw_story_get_chapter_meta_rows($story_id) as $r) {
                $cid = absint($r['ID'] ?? 0);
                if ($cid > 0) $map[$cid] = ++$ord;
            }
            return $map;
        }
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return [];
        $ids = (array) $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'story' AND pm.meta_value = %s
             WHERE p.post_type = 'chapter' AND p.post_status = 'publish' AND p.post_password = ''
             ORDER BY p.menu_order ASC, p.post_date ASC, p.ID ASC",
            (string) $story_id
        ));
        foreach ($ids as $cid) {
            $cid = absint($cid);
            if ($cid > 0) $map[$cid] = ++$ord;
        }
        return $map;
    }
}

if (!function_exists('hw_reader_codex_reader_max_chapter')) {
    /**
     * Derive highest unlocked chapter strictly server-side from hw_tracking_marks and
     * hw_tracking_state. Returns 0 for guests with no progress; never trusts client > server.
     */
    function hw_reader_codex_reader_max_chapter(int $story_id, string $reader_key = '', ?int $requested_max = null): int {
        if ($story_id <= 0) return 0;
        $rk = hw_reader_codex_current_reader_key($reader_key);
        if ($rk === '') return 0;
        $order_by_id = hw_reader_codex_published_chapter_orders($story_id);
        if ($order_by_id === []) return 0;

        global $wpdb;
        $chapter_ids = [];
        if (isset($wpdb) && is_object($wpdb)) {
            foreach (['hw_tracking_state', 'hw_tracking_marks'] as $suffix) {
                $tbl = function_exists('hw_tracking_table')
                    ? (string) hw_tracking_table($suffix)
                    : hw_reader_codex_table($suffix);
                if (!hw_reader_codex_table_exists($tbl)) continue;
                $ids = (array) $wpdb->get_col($wpdb->prepare(
                    'SELECT DISTINCT chapter_id FROM %i WHERE story_id = %d AND reader_key = %s AND chapter_id > 0',
                    $tbl,
                    $story_id,
                    $rk
                ));
                $chapter_ids = array_merge($chapter_ids, array_map('absint', $ids));
            }
        }
        if (function_exists('hw_get_reader_opened_chapter_ids')) {
            $chapter_ids = array_merge($chapter_ids, array_map('absint', (array) hw_get_reader_opened_chapter_ids($story_id, $rk)));
        }
        if (function_exists('hw_get_reader_completed_chapter_ids')) {
            $chapter_ids = array_merge($chapter_ids, array_map('absint', (array) hw_get_reader_completed_chapter_ids($story_id, $rk)));
        }

        $server_max = 0;
        foreach (array_unique($chapter_ids) as $cid) {
            if (isset($order_by_id[$cid])) $server_max = max($server_max, $order_by_id[$cid]);
        }
        return $requested_max !== null ? min($server_max, max(0, $requested_max)) : $server_max;
    }
}

if (!function_exists('hw_reader_codex_filter_entity_row')) {
    /**
     * Strict allowlist + spoiler filter for a single hw_story_manager_entities row.
     * Strips body, author_notes, private_notes, secrets, and any future facts/appearances.
     *
     * @param array<string,mixed> $row
     * @return array<string,mixed>|null
     */
    function hw_reader_codex_filter_entity_row(array $row, int $max_chapter_num): ?array {
        $max_chapter_num = max(0, $max_chapter_num);
        $attrs = hw_reader_codex_decode_attrs($row['attrs'] ?? null);
        if (!hw_reader_codex_is_truthy($attrs['reader_visible'] ?? false)) return null;

        $entity_unlock = isset($attrs['unlock_chapter_num'])
            ? max(0, (int) $attrs['unlock_chapter_num'])
            : (isset($attrs['unlock_chapter']) ? max(0, (int) $attrs['unlock_chapter']) : 0);
        if ($entity_unlock > $max_chapter_num) return null;

        $facts = [];
        foreach ((is_array($attrs['facts'] ?? null) ? $attrs['facts'] : []) as $fact) {
            if (!is_array($fact)) continue;
            if (hw_reader_codex_is_truthy($fact['private'] ?? false)
                || hw_reader_codex_is_truthy($fact['internal'] ?? false)
                || (array_key_exists('reader_visible', $fact) && !hw_reader_codex_is_truthy($fact['reader_visible']))) {
                continue;
            }
            $fact_unlock = isset($fact['unlock_chapter_num'])
                ? max(0, (int) $fact['unlock_chapter_num'])
                : (isset($fact['chapter_num']) ? max(0, (int) $fact['chapter_num']) : $entity_unlock);
            if ($fact_unlock > $max_chapter_num) continue;

            $label = sanitize_text_field((string) ($fact['label'] ?? ''));
            $raw_text = $fact['text'] ?? ($fact['content'] ?? ($fact['fact'] ?? ($fact['value'] ?? '')));
            $text = sanitize_text_field(wp_strip_all_tags((string) $raw_text));
            if ($label === '' && $text === '') continue;
            $facts[] = ['label' => $label, 'text' => $text, 'unlock_chapter_num' => $fact_unlock];
        }

        $appearances = [];
        foreach ((is_array($attrs['appearances'] ?? null) ? $attrs['appearances'] : []) as $app) {
            if (is_numeric($app)) {
                $ch_num = max(0, (int) $app);
                if ($ch_num <= $max_chapter_num) {
                    $appearances[] = ['chapter_num' => $ch_num, 'chapter_id' => 0, 'label' => ''];
                }
                continue;
            }
            if (!is_array($app)
                || hw_reader_codex_is_truthy($app['private'] ?? false)
                || (array_key_exists('reader_visible', $app) && !hw_reader_codex_is_truthy($app['reader_visible']))) {
                continue;
            }
            $ch_num = isset($app['unlock_chapter_num'])
                ? max(0, (int) $app['unlock_chapter_num'])
                : (isset($app['chapter_num']) ? max(0, (int) $app['chapter_num']) : max(0, (int) ($app['chapter'] ?? 0)));
            if ($ch_num > $max_chapter_num) continue;
            $appearances[] = [
                'chapter_num' => $ch_num,
                'chapter_id' => absint($app['chapter_id'] ?? 0),
                'label' => sanitize_text_field((string) ($app['label'] ?? '')),
            ];
        }

        $summary_src = (isset($attrs['public_summary']) && is_string($attrs['public_summary']) && trim($attrs['public_summary']) !== '')
            ? $attrs['public_summary']
            : (string) ($row['summary'] ?? '');

        return [
            'id' => absint($row['id'] ?? 0),
            'entity_type' => sanitize_key((string) ($row['entity_type'] ?? 'world_entry')),
            'name' => sanitize_text_field((string) ($row['name'] ?? '')),
            'summary' => sanitize_text_field(wp_strip_all_tags($summary_src)),
            'role' => sanitize_text_field((string) ($attrs['role'] ?? '')),
            'unlock_chapter_num' => $entity_unlock,
            'facts' => $facts,
            'appearances' => $appearances,
        ];
    }
}

if (!function_exists('hw_reader_codex_entries_for_reader')) {
    /** @return list<array<string,mixed>> */
    function hw_reader_codex_entries_for_reader(int $story_id, int $max_chapter_num = 0): array {
        $story_id = absint($story_id);
        $max_chapter_num = max(0, $max_chapter_num);
        if ($story_id <= 0) return [];
        $table = hw_reader_codex_table('hw_story_manager_entities');
        if (!hw_reader_codex_table_exists($table)) return [];
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return [];
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            'SELECT id, story_id, entity_type, name, summary, sort_order, attrs FROM %i WHERE story_id = %d ORDER BY entity_type ASC, sort_order ASC, name ASC, id ASC',
            $table,
            $story_id
        ), ARRAY_A);
        $entries = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $clean = hw_reader_codex_filter_entity_row($row, $max_chapter_num);
            if ($clean !== null) $entries[] = $clean;
        }
        return $entries;
    }
}

if (!function_exists('hw_reader_codex_has_public_entries')) {
    function hw_reader_codex_has_public_entries(int $story_id): bool {
        $story_id = absint($story_id);
        if ($story_id <= 0) return false;
        $table = hw_reader_codex_table('hw_story_manager_entities');
        if (!hw_reader_codex_table_exists($table)) return false;
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return false;
        foreach ((array) $wpdb->get_col($wpdb->prepare('SELECT attrs FROM %i WHERE story_id = %d', $table, $story_id)) as $raw) {
            $attrs = hw_reader_codex_decode_attrs($raw);
            if (hw_reader_codex_is_truthy($attrs['reader_visible'] ?? false)) return true;
        }
        return false;
    }
}

if (!function_exists('hw_reader_codex_entries_list_html')) {
    /** @param list<array<string,mixed>> $entries */
    function hw_reader_codex_entries_list_html(array $entries): string {
        if ($entries === []) return '';
        $html = '<ul class="hw-codex-list">';
        foreach ($entries as $entry) {
            $name = (string) ($entry['name'] ?? '');
            if ($name === '') continue;
            $type_label = ucwords(str_replace('_', ' ', (string) ($entry['entity_type'] ?? '')));
            $role = (string) ($entry['role'] ?? '');
            $summary = (string) ($entry['summary'] ?? '');
            $facts = is_array($entry['facts'] ?? null) ? $entry['facts'] : [];
            $html .= '<li class="hw-codex-item" data-entity-id="' . esc_attr((string) (int) ($entry['id'] ?? 0)) . '">';
            $html .= '<div class="hw-codex-item__head"><strong class="hw-codex-item__name">' . esc_html($name) . '</strong>';
            if ($type_label !== '') $html .= '<span class="hw-codex-item__type md-chip">' . esc_html($type_label) . '</span>';
            if ($role !== '') $html .= '<span class="hw-codex-item__role">' . esc_html($role) . '</span>';
            $html .= '</div>';
            if ($summary !== '') $html .= '<p class="hw-codex-item__summary">' . esc_html($summary) . '</p>';
            if ($facts !== []) {
                $html .= '<ul class="hw-codex-facts">';
                foreach ($facts as $fact) {
                    $fl = (string) ($fact['label'] ?? '');
                    $ft = (string) ($fact['text'] ?? '');
                    $html .= '<li class="hw-codex-facts__row">' . ($fl !== '' ? '<span class="hw-codex-facts__k">' . esc_html($fl) . '</span> ' : '') . '<span class="hw-codex-facts__v">' . esc_html($ft) . '</span></li>';
                }
                $html .= '</ul>';
            }
            $html .= '</li>';
        }
        return $html . '</ul>';
    }
}

if (!function_exists('hw_reader_codex_story_panel_html')) {
    function hw_reader_codex_story_panel_html(int $story_id): string {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !hw_reader_codex_has_public_entries($story_id)) return '';
        $unlocked = hw_reader_codex_reader_max_chapter($story_id);
        $entries = hw_reader_codex_entries_for_reader($story_id, $unlocked);
        if ($entries === []) return '';
        return '<section class="hw-story-codex" data-hw-reader-codex data-story-id="' . esc_attr((string) $story_id) . '" data-unlocked-chapter="' . esc_attr((string) $unlocked) . '" aria-label="' . esc_attr__('Codex', 'default') . '">'
            . '<h3 class="hw-story-about__sub">' . esc_html__('Codex', 'default') . '</h3>'
            . hw_reader_codex_entries_list_html($entries)
            . '</section>';
    }
}

if (!function_exists('hw_reader_codex_dock_sheet_html')) {
    function hw_reader_codex_dock_sheet_html(int $story_id, int $chapter_id): string {
        $story_id = absint($story_id);
        $chapter_id = absint($chapter_id);
        if ($story_id <= 0 || !hw_reader_codex_has_public_entries($story_id)) return '';
        $unlocked = hw_reader_codex_reader_max_chapter($story_id);
        $entries = hw_reader_codex_entries_for_reader($story_id, $unlocked);
        $close_icon = function_exists('hw_reader_icon') ? hw_reader_icon('close') : '&times;';
        return '<section class="hw-rd-sheet hw-rd-sheet--codex" id="hw-rd-sheet-codex" data-hw-rd-sheet="codex" role="dialog" aria-modal="false" aria-label="' . esc_attr__('Codex', 'default') . '" data-story-id="' . esc_attr((string) $story_id) . '" data-chapter-id="' . esc_attr((string) $chapter_id) . '" data-unlocked-chapter="' . esc_attr((string) $unlocked) . '" data-ajax-url="' . esc_url(admin_url('admin-ajax.php')) . '" data-nonce="' . esc_attr(wp_create_nonce('hw_story_nonce')) . '" hidden>'
            . '<header class="hw-rd-sheet__head"><h2 class="hw-rd-sheet__t">' . esc_html__('Codex', 'default') . '</h2>'
            . '<button type="button" class="hw-rd-sheet__close" data-hw-rd-close aria-label="' . esc_attr__('Close codex', 'default') . '">' . $close_icon . '</button></header>'
            . '<div class="hw-rd-sheet__body" data-hw-codex-body>' . hw_reader_codex_entries_list_html($entries) . '</div></section>';
    }
}

if (!function_exists('hw_reader_codex_ajax_payload')) {
    function hw_reader_codex_ajax_payload(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');
        $story_id = isset($_REQUEST['story_id']) ? absint($_REQUEST['story_id']) : 0;
        if ($story_id <= 0 || !hw_reader_codex_can_view_story($story_id)) {
            wp_send_json_error(['message' => 'Invalid story.'], 403);
        }
        $requested = (isset($_REQUEST['max_chapter']) && $_REQUEST['max_chapter'] !== '') ? absint($_REQUEST['max_chapter']) : null;
        $unlocked = hw_reader_codex_reader_max_chapter($story_id, '', $requested);
        wp_send_json_success([
            'story_id' => $story_id,
            'unlocked_chapter' => $unlocked,
            'entries' => hw_reader_codex_entries_for_reader($story_id, $unlocked),
        ]);
    }
}

if (!function_exists('hw_reader_is_returning_after_gap')) {
    function hw_reader_is_returning_after_gap(?string $last_read_mysql, ?int $now_ts = null, int $threshold_days = HW_READER_RECAP_GAP_DAYS): bool {
        if ($last_read_mysql === null || trim($last_read_mysql) === '') return false;
        $last_ts = strtotime($last_read_mysql);
        if ($last_ts === false || $last_ts <= 0) return false;
        $now = $now_ts !== null ? $now_ts : (function_exists('current_time') ? (int) current_time('timestamp') : time());
        return ($now - $last_ts) > (max(1, $threshold_days) * 86400);
    }
}

if (!function_exists('hw_reader_codex_last_read_timestamp')) {
    function hw_reader_codex_last_read_timestamp(int $story_id, int $chapter_id, string $reader_key): ?string {
        global $wpdb;
        if ($story_id <= 0 || $reader_key === '' || !isset($wpdb) || !is_object($wpdb)) return null;
        $state_tbl = function_exists('hw_tracking_table')
            ? (string) hw_tracking_table('hw_tracking_state')
            : hw_reader_codex_table('hw_tracking_state');
        if (!hw_reader_codex_table_exists($state_tbl)) return null;
        $ts = $wpdb->get_var($wpdb->prepare(
            'SELECT MAX(COALESCE(last_read_at, last_completed_at, last_opened_at, opened_at)) FROM %i WHERE story_id = %d AND reader_key = %s AND chapter_id != %d',
            $state_tbl,
            $story_id,
            $reader_key,
            $chapter_id
        ));
        if (is_string($ts) && trim($ts) !== '') return $ts;
        if ($chapter_id > 0) {
            $same_ts = $wpdb->get_var($wpdb->prepare(
                'SELECT MAX(COALESCE(last_read_at, last_completed_at, last_opened_at, opened_at)) FROM %i WHERE story_id = %d AND reader_key = %s AND chapter_id = %d',
                $state_tbl,
                $story_id,
                $reader_key,
                $chapter_id
            ));
            if (is_string($same_ts) && trim($same_ts) !== '') return $same_ts;
        }
        return null;
    }
}

if (!function_exists('hw_reader_codex_find_recap')) {
    /** @return array{scope_type:string,scope_id:int,recap_text:string}|null */
    function hw_reader_codex_find_recap(int $story_id, int $chapter_id): ?array {
        global $wpdb;
        if ($story_id <= 0 || $chapter_id <= 0 || !isset($wpdb) || !is_object($wpdb)) return null;
        $table = hw_reader_codex_table('hw_story_arc_recaps');
        if (!hw_reader_codex_table_exists($table)) return null;
        $arc_id = function_exists('hw_story_chapter_arc_id') ? absint(hw_story_chapter_arc_id($chapter_id)) : absint(get_post_meta($chapter_id, 'chapter_arc_id', true));
        $volume_id = function_exists('hw_story_chapter_volume_id') ? absint(hw_story_chapter_volume_id($chapter_id)) : absint(get_post_meta($chapter_id, 'chapter_volume_id', true));
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT scope_type, scope_id, recap_text FROM %i WHERE story_id = %d AND ((scope_type = 'chapter' AND scope_id = %d) OR (scope_type = 'arc' AND scope_id = %d AND %d > 0) OR (scope_type = 'volume' AND scope_id = %d AND %d > 0))",
            $table, $story_id, $chapter_id, $arc_id, $arc_id, $volume_id, $volume_id
        ), ARRAY_A);
        $by_scope = [];
        foreach ($rows as $row) {
            $stype = (string) ($row['scope_type'] ?? '');
            $text = trim((string) ($row['recap_text'] ?? ''));
            if ($text !== '' && in_array($stype, ['chapter', 'arc', 'volume'], true)) {
                $by_scope[$stype] = ['scope_type' => $stype, 'scope_id' => absint($row['scope_id'] ?? 0), 'recap_text' => $text];
            }
        }
        foreach (['chapter', 'arc', 'volume'] as $p) {
            if (isset($by_scope[$p])) return $by_scope[$p];
        }
        return null;
    }
}

if (!function_exists('hw_reader_returning_recap_html')) {
    function hw_reader_returning_recap_html(int $story_id, int $chapter_id, string $reader_key = ''): string {
        $story_id = absint($story_id);
        $chapter_id = absint($chapter_id);
        if ($story_id <= 0 || $chapter_id <= 0) return '';
        $rk = hw_reader_codex_current_reader_key($reader_key);
        if ($rk === '' || !hw_reader_is_returning_after_gap(hw_reader_codex_last_read_timestamp($story_id, $chapter_id, $rk))) {
            return '';
        }
        $recap = hw_reader_codex_find_recap($story_id, $chapter_id);
        if ($recap === null || $recap['recap_text'] === '') return '';
        return '<aside class="hw-rd-recap" data-hw-rd-recap data-story-id="' . esc_attr((string) $story_id) . '" data-chapter-id="' . esc_attr((string) $chapter_id) . '" data-scope-type="' . esc_attr($recap['scope_type']) . '" aria-label="' . esc_attr__('Previously on…', 'default') . '">'
            . '<div class="hw-rd-recap__head"><span class="hw-rd-recap__k">' . esc_html__('Previously on…', 'default') . '</span>'
            . '<button type="button" class="hw-rd-recap__dismiss" data-hw-rd-recap-dismiss aria-label="' . esc_attr__('Dismiss recap', 'default') . '" onclick="var a=this.closest(\'[data-hw-rd-recap]\');if(a){a.hidden=true;}">&times;</button></div>'
            . '<div class="hw-rd-recap__body">' . nl2br(esc_html($recap['recap_text'])) . '</div></aside>';
    }
}

if (!function_exists('hw_arc_recap_save_record')) {
    /** @return array{story_id:int,scope_type:string,scope_id:int,recap_text:string,updated_at:string}|WP_Error */
    function hw_arc_recap_save_record(int $story_id, string $scope_type, int $scope_id, string $recap_text) {
        $story_id = absint($story_id);
        $scope_type = sanitize_key($scope_type);
        $scope_id = absint($scope_id);
        if ($story_id <= 0 || !in_array($scope_type, ['volume', 'arc', 'chapter'], true)) {
            return new WP_Error('invalid_recap', __('Invalid recap target.', 'default'));
        }
        if ($scope_type === 'chapter' && $scope_id > 0) {
            $ch_story = function_exists('hw_chapter_layout_v1_get_story_id') ? (int) hw_chapter_layout_v1_get_story_id($scope_id) : absint(get_post_meta($scope_id, 'story', true));
            if ($ch_story !== $story_id) return new WP_Error('invalid_scope', __('Chapter does not belong to this story.', 'default'));
        } elseif ($scope_type === 'arc' && $scope_id > 0 && function_exists('hw_story_arc_belongs_to_story') && !hw_story_arc_belongs_to_story($scope_id, $story_id)) {
            return new WP_Error('invalid_scope', __('Arc does not belong to this story.', 'default'));
        } elseif ($scope_type === 'volume' && $scope_id > 0 && function_exists('hw_story_volume_belongs_to_story') && !hw_story_volume_belongs_to_story($scope_id, $story_id)) {
            return new WP_Error('invalid_scope', __('Volume does not belong to this story.', 'default'));
        }
        $clean = trim(sanitize_textarea_field(wp_strip_all_tags($recap_text)));
        $clean = function_exists('mb_substr') ? mb_substr($clean, 0, HW_READER_RECAP_MAX_CHARS) : substr($clean, 0, HW_READER_RECAP_MAX_CHARS);
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return new WP_Error('db_unavailable', __('Database unavailable.', 'default'));
        $table = hw_reader_codex_table('hw_story_arc_recaps');
        $now = function_exists('current_time') ? (string) current_time('mysql') : gmdate('Y-m-d H:i:s');
        if ($clean === '') {
            $wpdb->delete($table, ['story_id' => $story_id, 'scope_type' => $scope_type, 'scope_id' => $scope_id], ['%d', '%s', '%d']);
        } else {
            $wpdb->query($wpdb->prepare(
                'INSERT INTO %i (story_id, scope_type, scope_id, recap_text, updated_at) VALUES (%d, %s, %d, %s, %s) ON DUPLICATE KEY UPDATE recap_text = VALUES(recap_text), updated_at = VALUES(updated_at)',
                $table, $story_id, $scope_type, $scope_id, $clean, $now
            ));
        }
        return ['story_id' => $story_id, 'scope_type' => $scope_type, 'scope_id' => $scope_id, 'recap_text' => $clean, 'updated_at' => $now];
    }
}

if (!function_exists('hw_reader_codex_ajax_arc_recap_save')) {
    function hw_reader_codex_ajax_arc_recap_save(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (!is_user_logged_in()) wp_send_json_error(['message' => 'Login required.'], 401);
        $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
        if (!hw_reader_codex_user_can_manage_story($story_id)) wp_send_json_error(['message' => 'Forbidden.'], 403);
        $scope_type = isset($_POST['scope_type']) ? sanitize_key(wp_unslash((string) $_POST['scope_type'])) : 'arc';
        $scope_id = isset($_POST['scope_id']) ? absint($_POST['scope_id']) : 0;
        $recap_text = isset($_POST['recap_text']) ? sanitize_textarea_field(wp_unslash((string) $_POST['recap_text'])) : '';
        $res = hw_arc_recap_save_record($story_id, $scope_type, $scope_id, $recap_text);
        if (is_wp_error($res)) wp_send_json_error(['message' => $res->get_error_message()], 400);
        wp_send_json_success($res);
    }
}

if (function_exists('add_action')) {
    add_action('wp_ajax_hw_reader_codex_payload', 'hw_reader_codex_ajax_payload');
    add_action('wp_ajax_nopriv_hw_reader_codex_payload', 'hw_reader_codex_ajax_payload');
    add_action('wp_ajax_hw_arc_recap_save', 'hw_reader_codex_ajax_arc_recap_save');
}
