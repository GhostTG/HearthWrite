<?php
/**
 * Studio Overview — Your top stories.
 *
 * Payload builder and mount for the studio-shelf island (shared clay kit:
 * ShelfRail, Book, Cap, Plank). The island reads the JSON in the mount.
 * A title list stays in the mount until that script runs.
 *
 * Data contract — list of story rows:
 *   id        int
 *   title     string
 *   url       string   Studio manage view, or the story URL when manage is unavailable
 *   cover     string   uncropped `large` attachment URL (same source as the
 *                      Collections shelf). Empty when the story has no real cover.
 *   status    string   post status
 *   readers   int|null unique readers when hw_story_unique_reader_count exists
 *   follows   int|null follow_count when that meta exists
 *   momentum  string   Surging, Strong, Rising, Building, Quiet, or empty
 *   rating    float    present only when the source row has a rating above 0
 *   chapters  int      present only when the source row has chapter_count
 *
 * Island payload: { mode: "top"|"wall", stories: rows }.
 * Counts use document.documentElement.lang, the same locale WordPress
 * prints on <html> (get_locale with the underscore turned into a hyphen).
 * mode "top" is one fitted row (Overview). mode "wall" is the Stories page:
 * as many fixed-size covers as fit, each row on its own plank. Wall rows may
 * also carry rating and chapters. A status value on the payload is the
 * initial Stories filter (for example draft).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_studio_top_story_meta_count')) {
    /**
     * @param int $post_id
     * @param string $key
     * @return int|null
     */
    function hw_studio_top_story_meta_count(int $post_id, string $key): ?int {
        $post_id = absint($post_id);
        $key = (string) $key;
        if ($post_id <= 0 || $key === '' || !metadata_exists('post', $post_id, $key)) {
            return null;
        }
        return max(0, (int) get_post_meta($post_id, $key, true));
    }
}

if (!function_exists('hw_studio_top_story_cover')) {
    /**
     * Portrait cover URL. Collections resolves this in hw_home_get_story_card_data
     * (`large`, not the square `thumbnail` crop) and then drops it when
     * hw_spine_cover_attachment() is 0 so the kit paints cloth.
     *
     * @param int $story_id
     */
    function hw_studio_top_story_cover(int $story_id): string {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return '';
        }
        $att = function_exists('hw_spine_cover_attachment')
            ? hw_spine_cover_attachment($story_id)
            : (int) get_post_thumbnail_id($story_id);
        if ($att <= 0) {
            return '';
        }
        $url = wp_get_attachment_image_url($att, 'large');
        return is_string($url) ? $url : '';
    }
}

if (!function_exists('hw_studio_top_stories_contract')) {
    /**
     * @param array<int,array<string,mixed>> $stories
     * @return list<array{id:int,title:string,url:string,cover:string,status:string,readers:int|null,follows:int|null,momentum:string,rating?:float,chapters?:int}>
     */
    function hw_studio_top_stories_contract(array $stories): array {
        $rows = [];
        foreach ($stories as $story) {
            if (!is_array($story)) {
                continue;
            }
            $id = absint($story['id'] ?? 0);
            $title = trim((string) ($story['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $status = (string) ($story['status'] ?? '');
            if ($status === '' && $id > 0) {
                $status = (string) get_post_status($id);
            }
            $readers = array_key_exists('readers_count', $story)
                ? $story['readers_count']
                : hw_studio_top_story_meta_count($id, 'hw_story_unique_reader_count');
            $follows = array_key_exists('follows_count', $story)
                ? $story['follows_count']
                : hw_studio_top_story_meta_count($id, 'follow_count');
            if ($follows === null && array_key_exists('follows', $story) && is_numeric($story['follows'])) {
                $follows = max(0, (int) $story['follows']);
            }
            $momentum = trim((string) ($story['momentum'] ?? ''));
            if (in_array($momentum, ['N/A', '—', '–', '-'], true)) {
                $momentum = '';
            }
            $url = '';
            if ($id > 0 && function_exists('hw_author_dashboard_panel_url')) {
                $url = (string) hw_author_dashboard_panel_url('manage', ['story_id' => $id]);
            }
            if ($url === '') {
                $url = (string) ($story['url'] ?? '');
            }
            $cover = $id > 0 ? hw_studio_top_story_cover($id) : trim((string) ($story['cover'] ?? ''));
            $row = [
                'id' => $id,
                'title' => $title,
                'url' => $url,
                'cover' => $cover,
                'status' => $status,
                'readers' => is_numeric($readers) ? (int) $readers : null,
                'follows' => is_numeric($follows) ? (int) $follows : null,
                'momentum' => $momentum,
            ];
            if (isset($story['rating']) && is_numeric($story['rating']) && (float) $story['rating'] > 0) {
                $row['rating'] = round((float) $story['rating'], 1);
            }
            if (array_key_exists('chapter_count', $story)) {
                $row['chapters'] = max(0, (int) $story['chapter_count']);
            }
            $rows[] = $row;
        }
        return $rows;
    }
}

if (!function_exists('hw_studio_top_stories_payload')) {
    /**
     * @param array<int,array<string,mixed>> $stories
     * @param string $mode
     * @return array{mode:string,stories:list<array{id:int,title:string,url:string,cover:string,status:string,readers:int|null,follows:int|null,momentum:string,rating?:float,chapters?:int}>}
     */
    function hw_studio_top_stories_payload(array $stories, string $mode = 'top'): array {
        $mode = $mode === 'wall' ? 'wall' : 'top';
        return [
            'mode' => $mode,
            'stories' => hw_studio_top_stories_contract($stories),
        ];
    }
}

if (!function_exists('hw_studio_render_top_stories')) {
    /**
     * @param array<int,array<string,mixed>> $stories Glance rows or contract rows.
     * @param string $stories_url
     * @param string $mode
     */
    function hw_studio_render_top_stories(array $stories, string $stories_url, string $mode = 'top'): string {
        $payload = hw_studio_top_stories_payload($stories, $mode);
        $rows = $payload['stories'];
        $stories_url = (string) $stories_url;
        if ($rows && function_exists('hw_frontend_enqueue_island')) {
            hw_frontend_enqueue_island('studio-shelf');
        }
        $json = wp_json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        if (!is_string($json)) {
            $json = '{"mode":"top","stories":[]}';
        }
        ob_start();
        ?>
        <section class="lib-slab hw-studio-slab" aria-label="<?php esc_attr_e('Your top stories', 'default'); ?>">
            <header class="csh hw-studio-slab__head">
                <h2 class="cst"><?php esc_html_e('Your top stories', 'default'); ?></h2>
                <div class="cshr hw-studio-slab__tools">
                    <?php if ($rows) : ?>
                        <span class="clay-pill lib-count hw-studio-count" aria-label="<?php echo esc_attr(sprintf(
                            /* translators: %s: number of stories on this shelf */
                            _n('%s story', '%s stories', count($rows), 'default'),
                            number_format_i18n(count($rows))
                        )); ?>"><?php echo esc_html(number_format_i18n(count($rows))); ?></span>
                    <?php endif; ?>
                    <a class="cbtn section-link" href="<?php echo esc_url($stories_url); ?>"><?php esc_html_e('All stories', 'default'); ?> →</a>
                </div>
            </header>
            <?php if (!$rows) : ?>
                <p class="hw-studio-empty"><?php esc_html_e('No stories yet.', 'default'); ?></p>
            <?php else : ?>
                <div class="hw-studio-shelf-mount" data-hw-studio-shelf>
                    <ul class="hw-studio-shelf-fallback">
                        <?php foreach ($rows as $story) : ?>
                            <li><a href="<?php echo esc_url((string) $story['url']); ?>"><?php echo esc_html((string) $story['title']); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                    <script type="application/json" class="hw-studio-shelf-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
                </div>
            <?php endif; ?>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
