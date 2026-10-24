<?php
/**
 * Chapter reader rendering: table of contents, discussion section, page layout,
 * and the payload behind the hearthwrite/v1/chapter-reader REST route.
 *
 * Split out of HearthWriteStoryHeroRender.php. The story hero and the chapter
 * reader are different pages that had grown into one file; separating them makes
 * the REST route's dependencies legible.
 *
 * @see docs/module-split-plan-phase2.md
 * @see docs/chapter-reader.md
 */

if (!defined('ABSPATH')) {
    exit;
}

/* -------------------------------------------------------------------------
 * Chapter layout-only v1 (cinematic 3-column shell, no JS / no tools).
 * ------------------------------------------------------------------------- */

if (!function_exists('hw_chapter_layout_v1_get_story_id')) {
    /**
     * @param int $chapter_id
     */
    function hw_chapter_layout_v1_get_story_id($chapter_id) {
        $chapter_id = absint($chapter_id);
        if ($chapter_id <= 0) {
            return 0;
        }
        $story = get_post_meta($chapter_id, 'story', true);
        if (is_array($story)) {
            $story = reset($story);
        } elseif (is_object($story) && isset($story->ID)) {
            $story = (int) $story->ID;
        }
        return absint($story);
    }
}

if (!function_exists('hw_chapter_layout_v1_get_toc_rows')) {
    /**
     * @param int $story_id
     * @param int $current_chapter_id
     * @return array<int, array{id:int, index:int, title:string, url:string, active:bool}>
     */
    function hw_chapter_layout_v1_get_toc_rows($story_id, $current_chapter_id) {
        $story_id = absint($story_id);
        $current_chapter_id = absint($current_chapter_id);
        if ($story_id <= 0) {
            return [];
        }
        $posts = [];
        $cached_ids = function_exists('hw_story_get_published_chapter_ids')
            ? hw_story_get_published_chapter_ids($story_id)
            : [];
        if (!empty($cached_ids)) {
            $posts = get_posts([
                'post_type' => 'chapter',
                'post_status' => 'publish',
                'post__in' => $cached_ids,
                'orderby' => 'post__in',
                'numberposts' => count($cached_ids),
                'suppress_filters' => false,
            ]);
        }
        if (empty($posts)) {
            $story_match = '"' . (string) $story_id . '"';
            $chapter_query = new WP_Query([
                'post_type' => 'chapter',
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'orderby' => [
                    'meta_value_num' => 'ASC',
                    'date' => 'ASC',
                    'ID' => 'ASC',
                ],
                'meta_key' => 'chapter_number',
                'meta_query' => [
                    'relation' => 'OR',
                    [
                        'key' => 'story',
                        'value' => $story_id,
                        'compare' => '=',
                    ],
                    [
                        'key' => 'story',
                        'value' => (string) $story_id,
                        'compare' => '=',
                    ],
                    [
                        'key' => 'story',
                        'value' => $story_match,
                        'compare' => 'LIKE',
                    ],
                ],
            ]);
            if ($chapter_query instanceof WP_Query && !empty($chapter_query->posts)) {
                $posts = (array) $chapter_query->posts;
            }
        }
        if (empty($posts) && function_exists('hw_hero_get_chapters')) {
            $fallback_query = hw_hero_get_chapters($story_id);
            if ($fallback_query instanceof WP_Query && !empty($fallback_query->posts)) {
                $posts = (array) $fallback_query->posts;
            }
        }
        $rows = [];
        $idx = 0;
        foreach ($posts as $chapter_post) {
            $cid = 0;
            if ($chapter_post instanceof WP_Post) {
                $cid = absint($chapter_post->ID);
            } elseif (is_object($chapter_post) && isset($chapter_post->ID)) {
                $cid = absint($chapter_post->ID);
            } else {
                $cid = absint($chapter_post);
            }
            if ($cid <= 0) {
                continue;
            }
            $idx++;
            $display_number = (string) get_post_meta($cid, 'chapter_number', true);
            if ($display_number === '') {
                $display_number = (string) $idx;
            }
            $structure_label = function_exists('hw_story_chapter_structure_label')
                ? hw_story_chapter_structure_label($cid, $display_number)
                : '';
            $rows[] = [
                'id' => $cid,
                'index' => $idx,
                'title' => get_the_title($cid),
                'url' => get_permalink($cid),
                'active' => $cid === $current_chapter_id,
                'structure_label' => $structure_label,
            ];
        }
        return $rows;
    }
}

if (!function_exists('hw_chapter_reader_render_discussion_section')) {
    /**
     * Full chapter discussion block (matches HearthWriteChapterReader.js markup).
     *
     * @param int $chapter_id
     * @param int $comment_count
     */
    function hw_chapter_reader_render_discussion_section($chapter_id, $comment_count = 0) {
        $chapter_id = absint($chapter_id);
        $comment_count = max(0, (int) $comment_count);
        $discussion_cta = __('Join the conversation', 'default');
        ob_start();
        ?>
        <section class="hw-reader-discussion hw-reader-discussion--hearth" data-reader-discussion data-chapter-id="<?php echo esc_attr((string) $chapter_id); ?>">
            <div class="hw-discussion-header">
                <button type="button" class="hw-discussion-toggle" data-discussion-toggle aria-expanded="false">
                    <span class="hw-discussion-title-wrap">
                        <span class="hw-discussion-icon" aria-hidden="true"><?php echo function_exists('hw_icon') ? hw_icon('comment', 'hw-chapter-main__meta-icon') : '💬'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                        <strong><?php echo esc_html__('Discussion', 'default'); ?></strong>
                        <span class="hw-discussion-count" data-discussion-count><?php echo esc_html(number_format_i18n($comment_count)); ?></span>
                    </span>
                    <span class="hw-discussion-cta"><?php echo esc_html($discussion_cta); ?></span>
                </button>
                <button type="button" class="hw-discussion-chevron-toggle" data-discussion-toggle aria-expanded="false" aria-label="<?php echo esc_attr__('Show or hide discussion', 'default'); ?>">
                    <span class="hw-discussion-chevron" aria-hidden="true"><?php echo function_exists('hw_icon') ? hw_icon('chevron-down', 'hw-discussion-chevron__icon') : '⌄'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                </button>
            </div>
            <div class="hw-discussion-panel" data-discussion-panel hidden>
                <form class="hw-discussion-form hw-discussion-composer" data-discussion-form data-compose-max="2000">
                    <label class="screen-reader-text" for="hw-discussion-compose-<?php echo esc_attr((string) $chapter_id); ?>"><?php echo esc_html__('Write a comment', 'default'); ?></label>
                    <textarea
                        id="hw-discussion-compose-<?php echo esc_attr((string) $chapter_id); ?>"
                        name="comment"
                        rows="1"
                        maxlength="2000"
                        data-discussion-compose
                        placeholder="<?php echo esc_attr__('Write a message…', 'default'); ?>"
                    ></textarea>
                    <div class="hw-discussion-composer__bar">
                        <button type="button" class="hw-discussion-composer__ibtn" data-discussion-attach disabled aria-disabled="true" title="<?php echo esc_attr__('Attachments coming soon', 'default'); ?>" aria-label="<?php echo esc_attr__('Attach', 'default'); ?>">
                            <span class="hw-icon hw-icon-attach" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><path d="m21 12-8.5 8.5a5 5 0 0 1-7-7L14 5a3.3 3.3 0 0 1 4.7 4.7L10.5 18a1.6 1.6 0 0 1-2.3-2.3L16 8"/></svg></span>
                        </button>
                        <button type="button" class="hw-discussion-composer__ibtn" data-discussion-emoji aria-label="<?php echo esc_attr__('Insert emoji', 'default'); ?>">
                            <span class="hw-icon hw-icon-emoji" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><circle cx="12" cy="12" r="8.5"/><path d="M8.5 14.5a4.5 4.5 0 0 0 7 0M9 10h.01M15 10h.01"/></svg></span>
                        </button>
                        <span class="hw-discussion-composer__sp" aria-hidden="true"></span>
                        <span class="hw-discussion-composer__count" data-discussion-char-count>0 / 2000</span>
                        <button type="submit" class="hw-discussion-composer__send" aria-label="<?php echo esc_attr__('Send comment', 'default'); ?>" disabled>
                            <span class="hw-icon hw-icon-send" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img"><path d="M5 12h13M12 6l6 6-6 6"/></svg></span>
                        </button>
                    </div>
                </form>
                <div class="hw-discussion-toolbar">
                    <p class="hw-discussion-toolbar__hint"><?php echo esc_html__('Chapter thread', 'default'); ?></p>
                    <label class="hw-discussion-sort">
                        <span class="hw-discussion-sort-label"><?php echo esc_html__('Sort', 'default'); ?></span>
                        <span class="hw-discussion-sort-shell">
                            <select data-discussion-sort>
                                <option value="newest"><?php echo esc_html__('Newest', 'default'); ?></option>
                                <option value="top"><?php echo esc_html__('Top', 'default'); ?></option>
                                <option value="oldest"><?php echo esc_html__('Oldest', 'default'); ?></option>
                            </select>
                            <span class="hw-discussion-sort-arrow" aria-hidden="true"><?php echo function_exists('hw_icon') ? hw_icon('chevron-down', 'hw-discussion-sort-arrow__icon') : '⌄'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                        </span>
                    </label>
                </div>
                <div class="hw-discussion-comments" data-discussion-comments>
                    <div class="hw-chapter-discussion-empty"><?php echo esc_html__('No comments yet. Be the first spark in this chapter.', 'default'); ?></div>
                </div>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_chapter_layout_v1_render')) {
    /**
     * @param int    $chapter_id
     * @param string $chapter_content
     */
    function hw_chapter_layout_v1_render($chapter_id, $chapter_content) {
        $chapter_id = absint($chapter_id);
        if ($chapter_id <= 0) {
            return (string) $chapter_content;
        }

        $story_id = hw_chapter_layout_v1_get_story_id($chapter_id);
        $story_title = $story_id > 0 ? get_the_title($story_id) : '';
        $story_url = $story_id > 0 ? get_permalink($story_id) : '';
        $author_name = $story_id > 0 ? get_the_author_meta('display_name', (int) get_post_field('post_author', $story_id)) : '';
        $cover = $story_id > 0 ? (string) get_the_post_thumbnail_url($story_id, 'medium') : '';
        if ($cover === '') {
            $cover = 'https://placehold.co/480x720/1a120d/f5e6d4?text=Hearthwrite';
        }

        $rows = hw_chapter_layout_v1_get_toc_rows($story_id, $chapter_id);
        $total_chapters = count($rows);
        $prev_url = '';
        $next_url = '';
        $prev_id = 0;
        $next_id = 0;
        $chapter_ord = 1;
        foreach ($rows as $i => $r) {
            if (!empty($r['active'])) {
                $chapter_ord = (int) $r['index'];
                if ($chapter_ord < 1) {
                    $chapter_ord = 1;
                }
                if ($i > 0) {
                    $prev_url = (string) ($rows[$i - 1]['url'] ?? '');
                    $prev_id = (int) ($rows[$i - 1]['id'] ?? 0);
                }
                if ($i < ($total_chapters - 1)) {
                    $next_url = (string) ($rows[$i + 1]['url'] ?? '');
                    $next_id = (int) ($rows[$i + 1]['id'] ?? 0);
                }
                break;
            }
        }
        $chapter_number = (string) get_post_meta($chapter_id, 'chapter_number', true);
        if ($chapter_number === '') {
            foreach ($rows as $i => $r) {
                if (!empty($r['active'])) {
                    $chapter_number = (string) $r['index'];
                    break;
                }
            }
            if ($chapter_number === '') {
                $chapter_number = (string) $chapter_ord;
            }
        }
        $structure_label = function_exists('hw_story_chapter_structure_label')
            ? hw_story_chapter_structure_label($chapter_id, $chapter_number)
            : sprintf(/* translators: %s: chapter number */ __('Chapter %s', 'default'), $chapter_number);
        if ($structure_label === '') {
            $structure_label = sprintf(/* translators: %s: chapter number */ __('Chapter %s', 'default'), $chapter_number);
        }
        $book_progress = $total_chapters > 0 ? (int) round((max(0, $chapter_ord - 1) / $total_chapters) * 100) : 0;
        $book_progress = max(0, min(100, $book_progress));

        $story_chapter_count = $total_chapters;
        $story_total_read_min = 0;
        $hw_rr_mins = [];
        foreach ($rows as $toc_row) {
            $toc_cid = (int) ($toc_row['id'] ?? 0);
            if ($toc_cid <= 0) {
                continue;
            }
            $wc = function_exists('hw_chapter_word_count')
                ? hw_chapter_word_count($toc_cid)
                : str_word_count(wp_strip_all_tags((string) get_post_field('post_content', $toc_cid)));
            $story_total_read_min += max(1, (int) ceil($wc / 225));
            $hw_rr_mins[$toc_cid] = max(1, (int) ceil($wc / 225));
        }

        $toc_slice = $rows;

        $word_count = function_exists('hw_chapter_word_count')
            ? hw_chapter_word_count($chapter_id, $chapter_content)
            : str_word_count(wp_strip_all_tags((string) $chapter_content));
        $read_min = max(1, (int) ceil($word_count / 225));
        $date = get_the_date(get_option('date_format'), $chapter_id);
        $comment_count = function_exists('hw_chapter_discussion_comment_count')
            ? (int) hw_chapter_discussion_comment_count($chapter_id)
            : (int) get_comments_number($chapter_id);
        $chapter_likes = (int) get_post_meta($chapter_id, 'hw_chapter_like_count', true);
        $chapter_liked = function_exists('hw_find_chapter_like') ? (bool) hw_find_chapter_like($chapter_id) : false;

        $css_path = hw_chapter_reader_resolve_theme_asset_path('CSS/HearthWriteChapterReader.css');
        $child_css_enqueued = wp_style_is('kchw-hw-chapter-reader', 'enqueued') || wp_style_is('kchw-hw-chapter-reader', 'queue');
        $css = '';
        if (!$child_css_enqueued && $css_path !== '' && is_readable($css_path)) {
            $css = (string) file_get_contents($css_path);
        }

        $icon_clock = function_exists('hw_icon') ? hw_icon('clock', 'hw-chapter-main__meta-icon') : '◷';
        $icon_cal = function_exists('hw_icon') ? hw_icon('calendar', 'hw-chapter-main__meta-icon') : '◉';
        $icon_chat = function_exists('hw_icon') ? hw_icon('comment', 'hw-chapter-main__meta-icon') : '💬';
        $icon_heart = function_exists('hw_icon') ? hw_icon('heart', 'hw-chapter-main__meta-icon') : '♡';
        $svg_line_compact = '<svg class="hw-reader-tool-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 7h16M4 11h16M4 15h16"/></svg>';
        $svg_line_comfort = '<svg class="hw-reader-tool-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 5.5h16M4 10h16M4 14.5h16M4 19h16"/></svg>';
        $svg_line_spacious = '<svg class="hw-reader-tool-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 4.5h16M4 9h16M4 13.5h16M4 18h16M4 21.5h16"/></svg>';
        $svg_col_narrow = '<svg class="hw-reader-tool-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="10" y="4" width="4" height="16" rx="1.5"/><path d="M6.5 12h2.5M15 12h2.5"/><path d="M8 10.3 6.2 12 8 13.7M16 10.3 17.8 12 16 13.7"/></svg>';
        $svg_col_standard = '<svg class="hw-reader-tool-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="7" y="4" width="10" height="16" rx="1.5"/><path d="M10 8h4M10 12h4M10 16h4"/></svg>';
        $svg_col_wide = '<svg class="hw-reader-tool-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="5" y="4" width="14" height="16" rx="1.5"/><path d="M3 12h2M19 12h2"/><path d="M3.6 10.3 2 12l1.6 1.7M20.4 10.3 22 12l-1.6 1.7"/></svg>';

        /* Room reader ("Margins"). Every addition below is gated, so flag-off output is unchanged. */
        $hw_rr = function_exists('hw_room_reader_enabled') && hw_room_reader_enabled();
        $hw_rr_tint = ($hw_rr && function_exists('hw_room_card_tint_value')) ? (string) hw_room_card_tint_value($story_id) : '';

        ob_start();
        ?>
<div class="hw-chapter-reader<?php echo $hw_rr ? ' hw-chapter-reader--room' : ''; ?>"<?php echo $hw_rr_tint !== '' ? ' style="--hw-rr-tint:' . esc_attr($hw_rr_tint) . '"' : ''; ?> id="hw-chapter-layout-top" data-hw-chapter-layout-v1 data-hw-chapter-id="<?php echo esc_attr((string) $chapter_id); ?>" data-hw-story-id="<?php echo esc_attr((string) $story_id); ?>" data-hw-total-chapters="<?php echo esc_attr((string) max(1, $total_chapters)); ?>" data-hw-next-chapter-id="<?php echo esc_attr((string) $next_id); ?>" data-hw-next-chapter-url="<?php echo esc_url($next_url); ?>">
        <?php if ($css !== ''): ?>
<style id="hw-chapter-reader-css"><?php echo $css; ?></style>
        <?php endif; ?>
        <div class="hw-chapter-progress-chrome hw-reader-top-progress" data-reader-top-progress role="region" aria-label="<?php echo esc_attr__('Chapter reading progress', 'default'); ?>">
            <div class="hw-chapter-progress-chrome__inner">
                <div class="hw-chapter-progress-chrome__head">
                    <?php
                    $hw_home_url = home_url('/');
                    ?>
                    <a class="hw-chapter-progress-chrome__leave" href="<?php echo esc_url($hw_home_url); ?>" data-hw-reader-leave data-hw-reader-home aria-label="<?php echo esc_attr__('Back to home', 'default'); ?>">
                        <span class="hw-chapter-progress-chrome__leave-chevron" aria-hidden="true">&lsaquo;</span>
                        <span class="hw-chapter-progress-chrome__leave-label"><?php echo esc_html__('Home', 'default'); ?></span>
                    </a>
                    <?php if ($story_url !== ''): ?>
                    <a class="hw-chapter-progress-chrome__story" href="<?php echo esc_url($story_url); ?>" data-hw-reader-story-leave aria-label="<?php echo esc_attr__('Back to story page', 'default'); ?>"><?php echo esc_html__('Story', 'default'); ?></a>
                    <?php endif; ?>
<?php if ($hw_rr) : ?>
                    <span class="hw-rr-bar__title"><span class="hw-rr-bar__story"><?php echo esc_html($story_title); ?></span><span class="hw-rr-bar__dot" aria-hidden="true">&middot;</span><em class="hw-rr-bar__chapter" data-hw-rr-bar-chapter><?php echo esc_html(sprintf(/* translators: %d: chapter ordinal */ __('Chapter %d', 'default'), $chapter_ord)); ?></em></span>
<?php endif; ?>
                    <span class="hw-chapter-progress-chrome__status">
                        <span class="hw-chapter-progress-chrome__label"><?php echo esc_html__('READING PROGRESS', 'default'); ?></span>
                        <span class="hw-chapter-progress-chrome__pct-wrap">
                            <span class="hw-chapter-progress-chrome__pct" data-hw-chapter-progress-percent data-reader-chapter-progress-percent aria-live="polite">0%</span>
                            <span class="hw-chapter-progress-chrome__check" data-hw-chapter-progress-check hidden aria-hidden="true">✓</span>
                        </span>
                    </span>
                </div>
                <span class="hw-chapter-progress-chrome__label hw-sr-compat" data-hw-chapter-progress-label aria-live="polite" hidden><?php echo esc_html__('0% through chapter', 'default'); ?></span>
                <div class="hw-chapter-progress-chrome__track" aria-hidden="true">
                    <span class="hw-chapter-progress-chrome__fill" data-hw-chapter-progress-fill data-reader-chapter-progress-fill style="width:0%;"></span>
                </div>
                <span class="hw-chapter-progress-chrome__note" data-hw-chapter-progress-note hidden></span>
            </div>
        </div>
        <button type="button" class="hw-reader-phone-sheet-backdrop" data-hw-phone-sheet-dismiss aria-label="<?php echo esc_attr__('Close panel', 'default'); ?>" hidden></button>
        <div class="hw-reader-phone-toolbar" role="group" aria-label="<?php echo esc_attr__('Reader tools', 'default'); ?>">
            <button type="button" class="hw-reader-phone-toolbar__btn" data-hw-phone-toc-toggle aria-expanded="false" aria-label="<?php echo esc_attr__('Table of contents', 'default'); ?>">
                <span class="hw-reader-phone-toolbar__glyph" aria-hidden="true">☰</span>
                <span class="hw-reader-phone-toolbar__label"><?php echo esc_html__('Contents', 'default'); ?></span>
            </button>
            <button type="button" class="hw-reader-phone-toolbar__btn" data-hw-phone-tools-toggle aria-expanded="false" aria-label="<?php echo esc_attr__('Reading settings', 'default'); ?>">
                <span class="hw-reader-phone-toolbar__glyph hw-reader-phone-toolbar__glyph--aa" aria-hidden="true">Aa</span>
                <span class="hw-reader-phone-toolbar__label"><?php echo esc_html__('Type', 'default'); ?></span>
            </button>
        </div>
        <div class="hw-reader-focus-chrome" data-hw-focus-chrome data-hw-focus-toolbar hidden>
            <button type="button" class="hw-reader-focus-exit" data-hw-distraction-toggle data-hw-distraction-exit aria-label="<?php echo esc_attr__('Exit distraction-free mode', 'default'); ?>"><span class="hw-reader-focus-exit__label"><?php echo esc_html__('Exit', 'default'); ?></span><svg class="hw-reader-focus-exit__icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg></button>
            <div class="hw-reader-focus-toolbar" role="toolbar" aria-label="<?php echo esc_attr__('Quick reading controls', 'default'); ?>">
                <div class="hw-reader-focus-group" role="group" aria-label="<?php echo esc_attr__('Font size', 'default'); ?>">
                    <button type="button" class="hw-reader-focus-quick-btn" data-hw-focus-font-down title="<?php echo esc_attr__('Smaller text', 'default'); ?>">A-</button>
                    <button type="button" class="hw-reader-focus-quick-btn" data-hw-focus-font-reset title="<?php echo esc_attr__('Default text size', 'default'); ?>">A</button>
                    <button type="button" class="hw-reader-focus-quick-btn" data-hw-focus-font-up title="<?php echo esc_attr__('Larger text', 'default'); ?>">A+</button>
                </div>
                <div class="hw-reader-focus-group" role="group" aria-label="<?php echo esc_attr__('Reading width', 'default'); ?>">
                    <button type="button" class="hw-reader-focus-quick-btn" data-hw-focus-width="narrow" title="<?php echo esc_attr__('Narrow', 'default'); ?>">‖</button>
                    <button type="button" class="hw-reader-focus-quick-btn is-active" data-hw-focus-width="comfortable" title="<?php echo esc_attr__('Comfortable', 'default'); ?>">≡</button>
                    <button type="button" class="hw-reader-focus-quick-btn" data-hw-focus-width="wide" title="<?php echo esc_attr__('Wide', 'default'); ?>">☰</button>
                </div>
                <button type="button" class="hw-reader-focus-quick-btn hw-reader-focus-quick-btn--theme" data-hw-focus-theme title="<?php echo esc_attr__('Theme', 'default'); ?>">☽</button>
            </div>
            <button type="button" class="hw-reader-focus-quick-btn hw-reader-focus-pill-toggle" data-hw-focus-pill-toggle aria-pressed="false" aria-label="<?php echo esc_attr__('Hide progress', 'default'); ?>" title="<?php echo esc_attr__('Hide progress', 'default'); ?>"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><rect x="3.5" y="8.5" width="17" height="7" rx="3.5" fill="none" stroke="currentColor" stroke-width="1.6"/><rect x="6" y="11" width="6.5" height="2" rx="1" fill="currentColor"/><path class="hw-reader-focus-pill-toggle__slash" d="M4 20L20 4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button>
        </div>
        <div class="hw-reader-focus-foot" data-hw-focus-foot hidden>
            <span data-hw-focus-progress-status><?php echo esc_html__('0% through chapter', 'default'); ?></span>
        </div>
        <div class="hw-chapter-layout">
            <aside class="hw-chapter-sidebar hw-chapter-sidebar--left" aria-label="<?php echo esc_attr__('Story and chapters', 'default'); ?>">
                <div class="hw-reader-panel">
                    <img class="hw-chapter-sidebar__cover" src="<?php echo esc_url($cover); ?>" alt="">
                    <p class="hw-chapter-sidebar__vol"><?php echo esc_html($structure_label); ?></p>
                    <h2 class="hw-chapter-sidebar__story-title"><?php echo esc_html($story_title !== '' ? $story_title : __('Untitled story', 'default')); ?></h2>
                    <p class="hw-chapter-sidebar__author"><?php echo esc_html($author_name !== '' ? $author_name : __('Unknown author', 'default')); ?></p>
                    <p class="hw-chapter-sidebar__stats">
                        <span><?php echo esc_html(sprintf(_n('%d chapter', '%d chapters', $story_chapter_count, 'default'), $story_chapter_count)); ?></span>
                        <span class="hw-chapter-sidebar__stats-dot" aria-hidden="true">·</span>
                        <span><?php echo esc_html(sprintf(__('%d min total', 'default'), max(1, $story_total_read_min))); ?></span>
                    </p>
                    <?php if ($story_url !== ''): ?>
                        <a class="hw-chapter-sidebar__story-link" href="<?php echo esc_url($story_url); ?>"><?php echo esc_html($hw_rr ? __('View story page', 'default') : __('View Story Page', 'default')); ?><?php echo $hw_rr ? hw_room_reader_icon('chevron') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
                    <?php endif; ?>
                    <button type="button" class="hw-reader-phone-sheet-close" data-hw-phone-sheet-dismiss aria-label="<?php echo esc_attr__('Close table of contents', 'default'); ?>">×</button>
<?php if ($hw_rr) : ?>
                    <h3 class="hw-chapter-sidebar__toc-head"><?php echo esc_html__('Contents', 'default'); ?></h3>
                    <?php echo hw_room_reader_toc_html($story_id, $rows, $chapter_ord, $hw_rr_mins); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <div class="hw-reader-book-progress hw-rr-progress" data-hw-book-progress data-hw-total-chapters="<?php echo esc_attr((string) max(1, $total_chapters)); ?>" data-hw-current-chapter-index="<?php echo esc_attr((string) max(1, $chapter_ord)); ?>">
                        <div class="hw-reader-book-progress__head">
                            <h3 class="hw-reader-panel__sub"><?php echo esc_html__('Your progress', 'default'); ?></h3>
                            <span class="hw-reader-book-progress__pct" data-hw-book-progress-pct><?php echo esc_html((string) $book_progress); ?>%</span>
                        </div>
                        <div class="hw-reader-book-progress__track" role="presentation"><span class="hw-reader-book-progress__fill" data-hw-book-progress-fill style="width:<?php echo esc_attr((string) $book_progress); ?>%;"></span></div>
                        <p class="hw-reader-book-progress__session"><span class="hw-reader-book-progress__title"><?php echo esc_html__('Book progress', 'default'); ?></span> <span aria-hidden="true">&middot;</span> <span data-hw-time-spent aria-live="polite"><?php echo esc_html__('Session time tracking…', 'default'); ?></span></p>
                    </div>
<?php else : ?>
                    <h3 class="hw-chapter-sidebar__toc-head"><?php echo esc_html__('Table of Contents', 'default'); ?></h3>
                    <ul class="hw-chapter-sidebar__toc-list">
                        <?php if (!empty($toc_slice)) : ?>
                            <?php foreach ($toc_slice as $r) : ?>
                                <?php
                                $toc_index = (int) ($r['index'] ?? 0);
                                $toc_classes = 'hw-chapter-sidebar__toc-item';
                                if (!empty($r['active'])) {
                                    $toc_classes .= ' is-active is-current';
                                } elseif ($toc_index > 0 && $toc_index < $chapter_ord) {
                                    $toc_classes .= ' is-completed';
                                }
                                ?>
                                <li class="<?php echo esc_attr($toc_classes); ?>" data-chapter-index="<?php echo esc_attr((string) $toc_index); ?>">
                                    <a data-hw-toc-link data-chapter-id="<?php echo esc_attr((string) ($r['id'] ?? 0)); ?>" href="<?php echo esc_url((string) $r['url']); ?>">
                                        <span class="hw-toc-item__label"><?php echo esc_html((string) $r['index'] . '. ' . $r['title']); ?></span>
                                        <?php if (!empty($r['structure_label'])) : ?>
                                            <span class="hw-toc-item__structure"><?php echo esc_html((string) $r['structure_label']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($r['active'])) : ?>
                                            <span class="hw-toc-item__status"><?php echo esc_html__('Current', 'default'); ?></span>
                                        <?php elseif ($toc_index > 0 && $toc_index < $chapter_ord) : ?>
                                            <span class="hw-toc-item__status"><?php echo esc_html__('Completed', 'default'); ?></span>
                                        <?php endif; ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        <?php else : ?>
                            <li class="hw-chapter-sidebar__toc-item"><span><?php echo esc_html__('No published chapters yet.', 'default'); ?></span></li>
                        <?php endif; ?>
                    </ul>
<?php endif; ?>
                </div>
            </aside>

            <main class="hw-chapter-main">
                <div class="hw-reader-stream" data-hw-reader-stream>
                <section class="hw-reader-chapter" data-hw-stream-chapter data-chapter-id="<?php echo esc_attr((string) $chapter_id); ?>" data-chapter-index="<?php echo esc_attr((string) max(1, $chapter_ord)); ?>" data-prev-chapter-id="<?php echo esc_attr((string) $prev_id); ?>" data-next-chapter-id="<?php echo esc_attr((string) $next_id); ?>" data-prev-permalink="<?php echo esc_url($prev_url); ?>" data-next-permalink="<?php echo esc_url($next_url); ?>" data-permalink="<?php echo esc_url(get_permalink($chapter_id)); ?>" data-chapter-url="<?php echo esc_url(get_permalink($chapter_id)); ?>" data-chapter-title="<?php echo esc_attr((string) get_the_title($chapter_id)); ?>" data-comment-count="<?php echo esc_attr((string) $comment_count); ?>" data-like-count="<?php echo esc_attr((string) $chapter_likes); ?>" data-liked="<?php echo $chapter_liked ? '1' : '0'; ?>" data-read-time="<?php echo esc_attr((string) $read_min); ?>" data-publish-date="<?php echo esc_attr((string) $date); ?>" data-story-id="<?php echo esc_attr((string) $story_id); ?>" data-total-chapters="<?php echo esc_attr((string) max(1, $total_chapters)); ?>" data-progress-percent="0" data-bookmark-state="0">
                <p class="hw-chapter-main__kicker"><?php echo esc_html(sprintf(/* translators: %d: chapter ordinal */ __('CHAPTER %d', 'default'), $chapter_ord)); ?></p>
                <h1 class="hw-chapter-main__title"><?php echo esc_html(get_the_title($chapter_id)); ?></h1>
                <div class="hw-chapter-main__meta">
                    <span><?php echo $icon_clock; ?><?php echo esc_html(sprintf(__('%d min read', 'default'), $read_min)); ?></span>
                    <span><?php echo $icon_cal; ?><?php echo esc_html($date); ?></span>
                </div>
                <div class="hw-chapter-main__ornament" aria-hidden="true"><span></span><span class="hw-chapter-main__ornament-icon">✦</span><span></span></div>
                <div class="hw-chapter-body hw-reader-content" data-hw-reader-article>
                    <?php echo $chapter_content; ?>
                </div>
                <div class="hw-chapter-end-actions">
                    <span class="hw-chapter-main__meta-like-wrap">
                        <button type="button" class="hw-chapter-main__meta-like hw-chapter-like-button<?php echo $chapter_liked ? ' is-active' : ''; ?>" data-chapter-like-button data-chapter-id="<?php echo esc_attr((string) $chapter_id); ?>" aria-pressed="<?php echo $chapter_liked ? 'true' : 'false'; ?>" title="<?php echo esc_attr__('Like chapter', 'default'); ?>" aria-label="<?php echo esc_attr__('Like chapter', 'default'); ?>">
                            <?php echo $icon_heart; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <span class="hw-chapter-like-button__label"><?php echo esc_html__('Like', 'default'); ?></span>
                            <span class="hw-chapter-like-button__count" data-chapter-like-count><?php echo esc_html(number_format_i18n($chapter_likes)); ?></span>
                        </button>
                    </span>
                    <span class="hw-chapter-main__meta-comments"><?php echo $icon_chat; ?><span data-chapter-comment-count><?php echo esc_html(number_format_i18n($comment_count)); ?></span></span>
                </div>
                <?php echo hw_chapter_reader_render_discussion_section($chapter_id, $comment_count); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <span class="hw-reader-chapter-sentinel" data-hw-chapter-sentinel aria-hidden="true"></span>
                </section>
                </div>
            </main>

            <aside class="hw-chapter-sidebar hw-chapter-sidebar--right" aria-label="<?php echo esc_attr__('Reading tools', 'default'); ?>">
                <div class="hw-reader-panel hw-reader-panel--tools">
                    <button type="button" class="hw-reader-phone-sheet-close" data-hw-phone-sheet-dismiss aria-label="<?php echo esc_attr__('Close reading settings', 'default'); ?>">×</button>
                    <div class="hw-reader-tools hw-reader-tools--hearth">
                        <h3><?php echo esc_html__('Reading tools', 'default'); ?></h3>
                        <div class="hw-reader-tools__block">
                            <div class="hw-reader-tools__legend"><?php echo esc_html($hw_rr ? __('Text size', 'default') : __('Typography', 'default')); ?></div>
                            <div class="hw-reader-tools__group" role="group" aria-label="<?php echo esc_attr__('Font size', 'default'); ?>">
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--text" data-reader-font="decrease" aria-pressed="false"><span class="hw-reader-tool-btn__text">A−</span></button>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--text is-selected" data-reader-font="default" aria-pressed="true"><span class="hw-reader-tool-btn__text">A</span></button>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--text" data-reader-font="increase" aria-pressed="false"><span class="hw-reader-tool-btn__text">A+</span></button>
                            </div>
                        </div>
<?php if ($hw_rr) : ?>
                        <?php echo hw_room_reader_tool_font_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<?php endif; ?>
                        <div class="hw-reader-tools__block">
                            <div class="hw-reader-tools__legend"><?php echo esc_html__('Theme', 'default'); ?></div>
                            <div class="hw-reader-tools__group" role="group" aria-label="<?php echo esc_attr__('Theme', 'default'); ?>">
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon is-selected" data-hw-reader-theme="" aria-pressed="true" title="<?php echo esc_attr__('Dark', 'default'); ?>"><span class="hw-reader-tool-btn__glyph" aria-hidden="true">☽</span><?php if ($hw_rr) : ?><?php echo hw_room_reader_icon('moon'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span class="hw-rr-seg-label"><?php echo esc_html__('Dark', 'default'); ?></span><?php endif; ?></button>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon" data-hw-reader-theme="hw-reader-theme-ember" aria-pressed="false" title="<?php echo esc_attr__('Ember', 'default'); ?>"><span class="hw-reader-tool-btn__glyph" aria-hidden="true">✦</span><?php if ($hw_rr) : ?><?php echo hw_room_reader_icon('ember'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span class="hw-rr-seg-label"><?php echo esc_html__('Ember', 'default'); ?></span><?php endif; ?></button>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon" data-hw-reader-theme="hw-reader-theme-light" aria-pressed="false" title="<?php echo esc_attr__('Light', 'default'); ?>"><span class="hw-reader-tool-btn__glyph" aria-hidden="true">☀</span><?php if ($hw_rr) : ?><?php echo hw_room_reader_icon('sun'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span class="hw-rr-seg-label"><?php echo esc_html__('Light', 'default'); ?></span><?php endif; ?></button>
<?php if ($hw_rr) : ?>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon hw-rr-paper-btn" data-hw-rr-paper="sepia" aria-pressed="false" title="<?php echo esc_attr__('Sepia', 'default'); ?>"><?php echo hw_room_reader_icon('sepia'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span class="hw-rr-seg-label"><?php echo esc_html__('Sepia', 'default'); ?></span></button>
<?php endif; ?>
                            </div>
                        </div>
                        <div class="hw-reader-tools__block">
                            <div class="hw-reader-tools__legend"><?php echo esc_html__('Line spacing', 'default'); ?></div>
                            <div class="hw-reader-tools__group" role="group" aria-label="<?php echo esc_attr__('Line spacing', 'default'); ?>">
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon" data-reader-line-height="decrease" aria-pressed="false" title="<?php echo esc_attr__('Compact', 'default'); ?>"><?php echo $svg_line_compact; ?></button>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon is-selected" data-reader-line-height="default" aria-pressed="true" title="<?php echo esc_attr__('Comfortable', 'default'); ?>"><?php echo $svg_line_comfort; ?></button>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon" data-reader-line-height="increase" aria-pressed="false" title="<?php echo esc_attr__('Spacious', 'default'); ?>"><?php echo $svg_line_spacious; ?></button>
                            </div>
                        </div>
<?php if ($hw_rr) : ?>
                        <?php echo hw_room_reader_tool_para_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<?php endif; ?>
                        <div class="hw-reader-tools__block">
                            <div class="hw-reader-tools__legend"><?php echo esc_html__('Reading width', 'default'); ?></div>
                            <div class="hw-reader-tools__group" role="group" aria-label="<?php echo esc_attr__('Reading width', 'default'); ?>">
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon" data-hw-reader-width-preset="narrow" aria-pressed="false" title="<?php echo esc_attr__('Narrow', 'default'); ?>"><?php echo $svg_col_narrow; ?></button>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon is-selected" data-hw-reader-width-preset="comfortable" aria-pressed="true" title="<?php echo esc_attr__('Standard', 'default'); ?>"><?php echo $svg_col_standard; ?></button>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon" data-hw-reader-width-preset="wide" aria-pressed="false" title="<?php echo esc_attr__('Wide', 'default'); ?>"><?php echo $svg_col_wide; ?></button>
                            </div>
                        </div>
<?php if ($hw_rr) : ?>
                        <?php echo hw_room_reader_tool_align_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<?php endif; ?>
                        <div class="hw-reader-tools__block hw-reader-tools__block--switch">
                            <div class="hw-reader-tools__legend"><?php echo esc_html__('Reading Behavior', 'default'); ?></div>
                            <p class="hw-reader-tools__hint"><?php echo esc_html__('Auto-advance', 'default'); ?></p>
<?php if ($hw_rr) : ?>
                            <p class="hw-rr-switch-sub"><?php echo esc_html__('Open the next chapter at the end', 'default'); ?></p>
<?php endif; ?>
                            <button type="button" class="hw-reader-switch hw-reader-switch--off" data-hw-auto-advance-toggle aria-pressed="false">
                                <span class="hw-reader-switch__label hw-reader-switch__label--active"><?php echo esc_html__('OFF', 'default'); ?></span>
                                <span class="hw-reader-switch__rail" role="presentation"><span class="hw-reader-switch__thumb"></span></span>
                                <span class="hw-reader-switch__label"><?php echo esc_html__('ON', 'default'); ?></span>
                            </button>
                        </div>
                        <div class="hw-reader-tools__block hw-reader-tools__block--distraction">
                            <button type="button" class="hw-reader-distraction-btn" data-hw-distraction-toggle aria-pressed="false">
                                <?php echo esc_html__('Distraction-free reading', 'default'); ?>
                            </button>
                        </div>
<?php if ($hw_rr) : ?>
                        <?php echo hw_room_reader_tool_readers_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<?php endif; ?>
                    </div>
<?php if (!$hw_rr) : ?>
                    <div class="hw-reader-book-progress" data-hw-book-progress data-hw-total-chapters="<?php echo esc_attr((string) max(1, $total_chapters)); ?>" data-hw-current-chapter-index="<?php echo esc_attr((string) max(1, $chapter_ord)); ?>">
                        <h3 class="hw-reader-panel__sub"><?php echo esc_html__('YOUR PROGRESS', 'default'); ?></h3>
                        <div class="hw-reader-book-progress__head">
                            <span class="hw-reader-book-progress__title"><?php echo esc_html__('Book progress', 'default'); ?></span>
                            <span class="hw-reader-book-progress__pct" data-hw-book-progress-pct><?php echo esc_html((string) $book_progress); ?>%</span>
                        </div>
                        <div class="hw-reader-book-progress__track" role="presentation"><span class="hw-reader-book-progress__fill" data-hw-book-progress-fill style="width:<?php echo esc_attr((string) $book_progress); ?>%;"></span></div>
                        <p class="hw-reader-book-progress__session" data-hw-time-spent aria-live="polite"><?php echo esc_html__('Session time tracking…', 'default'); ?></p>
                    </div>
<?php endif; ?>
                </div>
            </aside>
        </div>

        <div class="hw-reader-bottom-nav">
        <nav class="hw-chapter-bottom" aria-label="<?php echo esc_attr__('Chapter navigation', 'default'); ?>">
            <a data-hw-footer-prev aria-label="<?php echo esc_attr__('Previous chapter', 'default'); ?>" href="<?php echo esc_url($prev_url !== '' ? $prev_url : '#'); ?>"<?php echo $prev_url === '' ? ' aria-disabled="true"' : ''; ?>><?php echo esc_html__('Prev', 'default'); ?></a>
            <a href="#hw-chapter-layout-top"><?php echo esc_html__('Top', 'default'); ?></a>
            <a class="hw-chapter-bottom__home" href="<?php echo esc_url(home_url('/')); ?>" data-hw-reader-home aria-label="<?php echo esc_attr__('Back to home', 'default'); ?>">
                <?php echo esc_html__('Home', 'default'); ?>
            </a>
            <span class="hw-chapter-bottom__likes">
                <button type="button" class="hw-reader-bottom-action hw-reader-bottom-like-action" data-reader-bottom-like aria-pressed="<?php echo $chapter_liked ? 'true' : 'false'; ?>" title="<?php echo esc_attr__('Like this chapter', 'default'); ?>">
                    <?php echo $icon_heart; ?>
                    <span class="hw-reader-bottom-like-label"><?php echo esc_html__('Like chapter', 'default'); ?></span>
                    <span class="hw-reader-bottom-heart-count" data-reader-bottom-like-count><?php echo esc_html(number_format_i18n($chapter_likes)); ?></span>
                </button>
            </span>
            <a data-hw-footer-next class="hw-chapter-bottom__primary" href="<?php echo esc_url($next_url !== '' ? $next_url : '#'); ?>"<?php echo $next_url === '' ? ' aria-disabled="true"' : ''; ?>><?php echo esc_html__('Continue', 'default'); ?></a>
        </nav>
        </div>
</div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_chapter_reader_payload_for_id')) {
    /**
     * Build sanitized chapter payload for stream loading.
     *
     * @param int $chapter_id
     * @return array<string,mixed>|WP_Error
     */
    function hw_chapter_reader_payload_for_id($chapter_id) {
        $chapter_id = absint($chapter_id);
        if ($chapter_id <= 0 || get_post_type($chapter_id) !== 'chapter' || get_post_status($chapter_id) !== 'publish') {
            return new WP_Error('invalid_chapter', __('Chapter not found.', 'default'), ['status' => 404]);
        }
        $story_id = hw_chapter_layout_v1_get_story_id($chapter_id);
        if ($story_id <= 0) {
            return new WP_Error('missing_story', __('Chapter is missing story relation.', 'default'), ['status' => 400]);
        }
        $rows = hw_chapter_layout_v1_get_toc_rows($story_id, $chapter_id);
        if (empty($rows)) {
            return new WP_Error('empty_story_chapters', __('No published chapters available for this story.', 'default'), ['status' => 404]);
        }

        $chapter_index = 1;
        $total_chapters = count($rows);
        $prev_id = 0;
        $next_id = 0;
        $prev_permalink = '';
        $next_permalink = '';
        foreach ($rows as $i => $row) {
            if ((int) ($row['id'] ?? 0) !== $chapter_id) {
                continue;
            }
            $chapter_index = (int) ($row['index'] ?? ($i + 1));
            if ($i > 0) {
                $prev_id = (int) ($rows[$i - 1]['id'] ?? 0);
                $prev_permalink = (string) ($rows[$i - 1]['url'] ?? '');
            }
            if ($i < ($total_chapters - 1)) {
                $next_id = (int) ($rows[$i + 1]['id'] ?? 0);
                $next_permalink = (string) ($rows[$i + 1]['url'] ?? '');
            }
            break;
        }

        $chapter_number = (string) get_post_meta($chapter_id, 'chapter_number', true);
        if ($chapter_number === '') {
            $chapter_number = (string) $chapter_index;
        }
        $raw_content = (string) get_post_field('post_content', $chapter_id);
        $chapter_html = wp_kses_post((string) apply_filters('the_content', $raw_content));
        $word_count = function_exists('hw_chapter_word_count')
            ? hw_chapter_word_count($chapter_id, $raw_content)
            : str_word_count(wp_strip_all_tags($raw_content));
        $read_min = max(1, (int) ceil($word_count / 225));
        $comment_count = function_exists('hw_chapter_discussion_comment_count')
            ? (int) hw_chapter_discussion_comment_count($chapter_id)
            : (int) get_comments_number($chapter_id);
        $like_count = (int) get_post_meta($chapter_id, 'hw_chapter_like_count', true);
        $liked = function_exists('hw_find_chapter_like') ? (bool) hw_find_chapter_like($chapter_id) : false;

        $payload = [
            'chapter_id' => $chapter_id,
            'story_id' => $story_id,
            'title' => (string) get_the_title($chapter_id),
            'chapter_number' => $chapter_number,
            'permalink' => (string) get_permalink($chapter_id),
            'prev_chapter_id' => $prev_id,
            'next_chapter_id' => $next_id,
            'prev_permalink' => $prev_permalink,
            'next_permalink' => $next_permalink,
            'read_time' => $read_min,
            'publish_date' => (string) get_the_date(get_option('date_format'), $chapter_id),
            'like_count' => $like_count,
            'liked' => $liked,
            'comment_count' => $comment_count,
            'bookmark_state' => false,
            'chapter_html' => $chapter_html,
            'toc_items' => array_map(static function ($r) use ($chapter_id) {
                $id = (int) ($r['id'] ?? 0);
                return [
                    'chapter_id' => $id,
                    'index' => (int) ($r['index'] ?? 0),
                    'title' => (string) ($r['title'] ?? ''),
                    'permalink' => (string) ($r['url'] ?? ''),
                    'active' => $id === $chapter_id,
                ];
            }, $rows),
            'total_chapters' => $total_chapters,
            'current_chapter_index' => max(1, $chapter_index),
        ];

        /**
         * Annotate the payload with access decisions.
         *
         * The monetization module has registered a handler on this filter since
         * the gates were scaffolded, but nothing ever applied it, so
         * `hw_can_read_chapter()` was unreachable from the request path and the
         * paid-chapter gate did nothing. This is where it is consulted.
         *
         * @param array<string,mixed> $payload
         * @param int                 $chapter_id
         */
        $payload = (array) apply_filters('hw_chapter_reader_payload', $payload, $chapter_id);

        // Enforced here rather than left to each consumer. The REST route is
        // public by design, so a payload that says `can_read => false` while
        // still carrying `chapter_html` is the whole paywall bypassed by
        // reading the JSON instead of the page.
        if (array_key_exists('can_read', $payload) && !$payload['can_read']) {
            $payload['chapter_html'] = '';
            $payload['word_count'] = 0;
        }

        return $payload;
    }
}
