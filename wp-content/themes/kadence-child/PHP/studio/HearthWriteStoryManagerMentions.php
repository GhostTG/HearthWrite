<?php
/**
 * Story Manager chapter mentions.
 *
 * The saved span keeps data-hw-mention. Readers see the entry's current name.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_story_manager_mention_allowed_html')) {
    /**
     * Chapter HTML plus the codex mention span. The id is the entity row.
     *
     * @return array<string,mixed>
     */
    function hw_story_manager_mention_allowed_html(): array {
        $allowed = wp_kses_allowed_html('post');
        if (!isset($allowed['span']) || !is_array($allowed['span'])) {
            $allowed['span'] = [];
        }
        $allowed['span']['class'] = true;
        $allowed['span']['data-hw-mention'] = true;
        $allowed['span']['data-hw-kind'] = true;
        foreach (['p', 'h1', 'h2', 'h3', 'h4'] as $block_tag) {
            if (!isset($allowed[$block_tag]) || !is_array($allowed[$block_tag])) {
                $allowed[$block_tag] = [];
            }
            $allowed[$block_tag]['data-indent'] = true;
            $allowed[$block_tag]['data-align'] = true;
            $allowed[$block_tag]['style'] = true;
        }
        if (!isset($allowed['mark']) || !is_array($allowed['mark'])) {
            $allowed['mark'] = [];
        }
        $allowed['mark']['data-hw-hl'] = true;
        $allowed['mark']['class'] = true;
        return $allowed;
    }
}

if (!function_exists('hw_story_manager_kses_chapter')) {
    /**
     * Keep mention spans. Drop script and style elements, including their text.
     */
    function hw_story_manager_kses_chapter(string $html): string {
        $stripped = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $html);
        if (!is_string($stripped)) {
            $stripped = $html;
        }
        return wp_kses($stripped, hw_story_manager_mention_allowed_html());
    }
}

if (!function_exists('hw_story_manager_mention_ids')) {
    /**
     * @return list<int>
     */
    function hw_story_manager_mention_ids(string $html): array {
        $ids = [];
        if (preg_match_all('/data-hw-mention="(\d+)"/', $html, $matches)) {
            foreach ($matches[1] as $id) {
                $ids[(int) $id] = (int) $id;
            }
        }
        return array_values($ids);
    }
}

if (!function_exists('hw_story_manager_mentions_to_text')) {
    /**
     * Public reading text. The chip becomes the entry's current name.
     */
    function hw_story_manager_mentions_to_text(string $html, int $story_id = 0): string {
        if ($html === '' || strpos($html, 'data-hw-mention') === false) {
            return $html;
        }
        $names = [];
        if ($story_id > 0 && !function_exists('hw_story_manager_entities_for_story')) {
            $manager = __DIR__ . '/HearthWriteStoryManager.php';
            if (is_readable($manager)) {
                require_once $manager;
            }
        }
        if ($story_id > 0 && function_exists('hw_story_manager_entities_for_story')) {
            foreach (hw_story_manager_entities_for_story($story_id) as $entity) {
                $id = (int) ($entity['id'] ?? 0);
                $name = trim((string) ($entity['name'] ?? ''));
                if ($id > 0 && $name !== '') {
                    $names[$id] = $name;
                }
            }
        }
        $plain = preg_replace_callback(
            '/<span\b[^>]*\bdata-hw-mention="(\d+)"[^>]*>(.*?)<\/span>/is',
            static function (array $match) use ($names): string {
                $id = (int) $match[1];
                $stored = trim(html_entity_decode(wp_strip_all_tags((string) $match[2]), ENT_QUOTES));
                $stored = ltrim($stored, '@');
                $name = $names[$id] ?? $stored;
                return esc_html($name !== '' ? $name : $stored);
            },
            $html
        );
        return is_string($plain) ? $plain : $html;
    }
}

if (!function_exists('hw_story_manager_sync_chapter_mentions')) {
    /**
     * Appears links for this chapter match the mention ids in the saved HTML.
     *
     * @return list<array<string,mixed>>
     */
    function hw_story_manager_sync_chapter_mentions(int $story_id, int $chapter_id, string $html): array {
        $wanted = [];
        foreach (hw_story_manager_mention_ids($html) as $id) {
            if (hw_story_manager_endpoint_belongs($story_id, 'entity', $id)) {
                $wanted[$id] = $id;
            }
        }
        global $wpdb;
        $table = hw_story_manager_table('hw_story_manager_links');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, from_kind, from_id, to_kind, to_id FROM %i WHERE story_id = %d AND link_role = %s AND ((from_kind = 'chapter' AND from_id = %d AND to_kind = 'entity') OR (to_kind = 'chapter' AND to_id = %d AND from_kind = 'entity'))",
            $table,
            $story_id,
            'appears',
            $chapter_id,
            $chapter_id
        ), ARRAY_A);
        $have = [];
        foreach ($rows ?: [] as $row) {
            $entity_id = ((string) ($row['from_kind'] ?? '')) === 'entity' ? (int) $row['from_id'] : (int) $row['to_id'];
            if (!isset($wanted[$entity_id])) {
                $wpdb->delete($table, ['id' => (int) $row['id']]);
                continue;
            }
            $have[$entity_id] = true;
        }
        foreach ($wanted as $entity_id) {
            if (!empty($have[$entity_id])) {
                continue;
            }
            $wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO %i (story_id, from_kind, from_id, to_kind, to_id, link_role) VALUES (%d, 'chapter', %d, 'entity', %d, 'appears')",
                $table,
                $story_id,
                $chapter_id,
                $entity_id
            ));
        }
        return hw_story_manager_links_for_story($story_id);
    }
}

if (!function_exists('hw_chapter_mentions_plain')) {
    /**
     * Codex mention chips become the entry's current name. Readers never see the chip.
     */
    function hw_chapter_mentions_plain(string $html, int $story_id = 0): string {
        if ($html === '' || strpos($html, 'data-hw-mention') === false) {
            return $html;
        }
        if (function_exists('hw_story_manager_mentions_to_text')) {
            return hw_story_manager_mentions_to_text($html, $story_id);
        }
        $plain = preg_replace('/<span\b[^>]*\bdata-hw-mention="\d+"[^>]*>(.*?)<\/span>/is', '$1', $html);
        return is_string($plain) ? $plain : $html;
    }
}

if (!function_exists('hw_chapter_mentions_plain_filter')) {
    /**
     * @param mixed $content
     * @return mixed
     */
    function hw_chapter_mentions_plain_filter($content) {
        if (!is_string($content) || strpos($content, 'data-hw-mention') === false || is_admin()) {
            return $content;
        }
        $post = get_post();
        if (!$post || $post->post_type !== 'chapter') {
            return $content;
        }
        $story_id = (int) get_post_meta($post->ID, 'story', true);
        return hw_chapter_mentions_plain($content, $story_id);
    }
}

add_filter('the_content', 'hw_chapter_mentions_plain_filter', 8);
