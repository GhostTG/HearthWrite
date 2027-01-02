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

require_once __DIR__ . '/HearthWriteReaderBookmarks.php';
if (is_readable(__DIR__ . '/HearthWriteReaderCodex.php')) {
    require_once __DIR__ . '/HearthWriteReaderCodex.php';
}

/* -------------------------------------------------------------------------
 * Chapter layout v1 (clay reader shell: progress strip, stream, bottom pill).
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
        $meta_rows = function_exists('hw_story_get_chapter_meta_rows')
            ? hw_story_get_chapter_meta_rows($story_id)
            : [];
        $rows = [];
        $idx = 0;
        foreach ($meta_rows as $mr) {
            $cid = absint($mr['ID'] ?? 0);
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
            $post_ref = isset($mr['post_obj']) && $mr['post_obj'] instanceof WP_Post ? $mr['post_obj'] : $cid;
            $rows[] = [
                'id' => $cid,
                'index' => $idx,
                'title' => (string) apply_filters('the_title', (string) ($mr['post_title'] ?? ''), $cid),
                'url' => (string) get_permalink($post_ref),
                'active' => $cid === $current_chapter_id,
                'structure_label' => $structure_label,
            ];
        }
        return $rows;
    }
}

if (!function_exists('hw_chapter_author_note_html')) {
    /**
     * Render pre-chapter or post-chapter author's note callout when non-empty.
     *
     * @param int    $chapter_id
     * @param string $position 'pre'|'post'
     * @return string
     */
    function hw_chapter_author_note_html($chapter_id, $position = 'pre') {
        $chapter_id = absint($chapter_id);
        if ($chapter_id <= 0) {
            return '';
        }
        $pos = $position === 'post' ? 'post' : 'pre';
        $meta_key = $pos === 'post' ? 'hw_chapter_post_note' : 'hw_chapter_pre_note';
        $note = trim((string) get_post_meta($chapter_id, $meta_key, true));
        $atlas = ($pos === 'pre' && function_exists('hw_chapter_atlas_map_embed_html')) ? hw_chapter_atlas_map_embed_html($chapter_id) : '';
        if ($note === '') {
            return $atlas;
        }
        $body_html = function_exists('hw_format_inline_spoilers_html')
            ? hw_format_inline_spoilers_html($note, false)
            : nl2br(esc_html($note));
        $label = $pos === 'post' ? __("Author's afterword", 'default') : __("Author's note", 'default');
        return '<aside class="hw-rd-author-note hw-rd-author-note--' . esc_attr($pos) . '" data-hw-author-note="' . esc_attr($pos) . '" aria-label="' . esc_attr($label) . '">'
            . '<span class="hw-rd-author-note__k">' . esc_html($label) . '</span>'
            . '<div class="hw-rd-author-note__body">' . $body_html . '</div>'
            . '</aside>' . $atlas;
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
                        <button type="button" class="hw-discussion-composer__ibtn" data-discussion-spoiler title="<?php echo esc_attr__('Wrap spoiler ||text||', 'default'); ?>" aria-label="<?php echo esc_attr__('Insert spoiler tag', 'default'); ?>">
                            <span class="hw-icon hw-icon-spoiler" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3l18 18"/><path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A10.6 10.6 0 0 1 12 5c5.2 0 9.3 3.6 10.5 7-0.5 1.4-1.4 2.8-2.6 3.9"/><path d="M6.2 6.3C4.3 7.6 2.9 9.6 2 12c1.2 3.4 5.3 7 10.5 7 1.8 0 3.5-0.4 5-1.2"/></svg></span>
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
                    <div class="hw-chapter-discussion-empty"><?php echo esc_html__('No comments yet.', 'default'); ?></div>
                </div>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_chapter_layout_v1_render')) {
    /**
     * Chapter reader shell: top progress strip, the chapter stream, and the
     * bottom pill with its Contents / Display sheets (PHP/HearthWriteReaderChrome.php).
     *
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

        $rows = hw_chapter_layout_v1_get_toc_rows($story_id, $chapter_id);
        $total_chapters = count($rows);
        $prev_url = '';
        $next_url = '';
        $next_title = '';
        $prev_id = 0;
        $next_id = 0;
        $chapter_ord = 1;
        foreach ($rows as $i => $r) {
            if (!empty($r['active'])) {
                $chapter_ord = max(1, (int) $r['index']);
                if ($i > 0) {
                    $prev_url = (string) ($rows[$i - 1]['url'] ?? '');
                    $prev_id = (int) ($rows[$i - 1]['id'] ?? 0);
                }
                if ($i < ($total_chapters - 1)) {
                    $next_url = (string) ($rows[$i + 1]['url'] ?? '');
                    $next_id = (int) ($rows[$i + 1]['id'] ?? 0);
                    $next_title = (string) ($rows[$i + 1]['title'] ?? '');
                }
                break;
            }
        }
        $chapter_number = (string) get_post_meta($chapter_id, 'chapter_number', true);
        if ($chapter_number === '') {
            $chapter_number = (string) $chapter_ord;
        }
        $structure_label = function_exists('hw_story_chapter_structure_label')
            ? hw_story_chapter_structure_label($chapter_id, $chapter_number)
            : '';
        if ($structure_label === '') {
            $structure_label = sprintf(/* translators: %s: chapter number */ __('Chapter %s', 'default'), $chapter_number);
        }
        $book_progress = max(0, min(100, hw_progress_book_pct(max(1, $chapter_ord), $total_chapters))); // shared rule: PHP/HearthWriteProgress.php

        $mins = [];
        foreach ($rows as $toc_row) {
            $toc_cid = (int) ($toc_row['id'] ?? 0);
            if ($toc_cid <= 0) {
                continue;
            }
            $wc = function_exists('hw_chapter_word_count')
                ? hw_chapter_word_count($toc_cid)
                : str_word_count(wp_strip_all_tags((string) get_post_field('post_content', $toc_cid)));
            $mins[$toc_cid] = max(1, (int) ceil($wc / 225));
        }

        $word_count = function_exists('hw_chapter_word_count')
            ? hw_chapter_word_count($chapter_id, $chapter_content)
            : str_word_count(wp_strip_all_tags((string) $chapter_content));
        $read_min = max(1, (int) ceil($word_count / 225));
        $date = get_the_date(get_option('date_format'), $chapter_id);
        $kicker_parts = array_filter([
            $story_title,
            sprintf(/* translators: %d: chapter ordinal */ __('Chapter %d', 'default'), $chapter_ord),
            preg_match('/^chapter\b/i', $structure_label) ? '' : $structure_label,
        ], static function ($part) {
            return (string) $part !== '';
        });
        $kicker = implode(' · ', $kicker_parts);
        $comment_count = function_exists('hw_chapter_discussion_comment_count')
            ? (int) hw_chapter_discussion_comment_count($chapter_id)
            : (int) get_comments_number($chapter_id);
        $para_counts = function_exists('hw_chapter_discussion_paragraph_counts')
            ? hw_chapter_discussion_paragraph_counts($chapter_id)
            : [];
        $para_counts_json = wp_json_encode((object) $para_counts);
        $chapter_likes = (int) get_post_meta($chapter_id, 'hw_chapter_like_count', true);
        $chapter_liked = function_exists('hw_find_chapter_like') ? (bool) hw_find_chapter_like($chapter_id) : false;

        $css_path = hw_chapter_reader_resolve_theme_asset_path('CSS/HearthWriteChapterReader.css');
        $child_css_enqueued = wp_style_is('kchw-hw-chapter-reader', 'enqueued') || wp_style_is('kchw-hw-chapter-reader', 'queue');
        $css = '';
        if (!$child_css_enqueued && $css_path !== '' && is_readable($css_path)) {
            $css = (string) file_get_contents($css_path);
        }

        /* The story page cuts one section out of this markup; the next-chapter card belongs to the chapter page only. */
        $is_chapter_page = is_singular('chapter');

        $icon_chat = function_exists('hw_icon') ? hw_icon('comment', 'hw-chapter-main__meta-icon') : '💬';
        $icon_heart = function_exists('hw_icon') ? hw_icon('heart', 'hw-chapter-main__meta-icon') : '♡';
        $rk = function_exists('hw_cosmetics_reader_kit_context')
            ? (array) hw_cosmetics_reader_kit_context(get_current_user_id())
            : [];
        $rk_class = !empty($rk['active']) && !empty($rk['wrapper_class']) ? (' ' . trim((string) $rk['wrapper_class'])) : '';
        $rk_attrs = !empty($rk['active']) && !empty($rk['wrapper_attrs']) ? (' ' . trim((string) $rk['wrapper_attrs'])) : '';
        $rk_divider = !empty($rk['active']) && !empty($rk['divider_html']) ? (string) $rk['divider_html'] : '';

        $server_bm = hw_reader_bookmark_get_for_story($story_id);
        $is_bm_here = is_array($server_bm) && (int) ($server_bm['chapter_id'] ?? 0) === $chapter_id;
        $server_bm_json = wp_json_encode($server_bm ?: null);

        ob_start();
        ?>
<div class="hw-chapter-reader hw-rd hw-reader-theme-ember<?php echo esc_attr($rk_class); ?>"<?php echo $rk_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized attrs from hw_cosmetics_reader_kit_context ?> id="hw-chapter-layout-top" data-autoadvance="off" data-hw-chapter-layout-v1 data-hw-chapter-id="<?php echo esc_attr((string) $chapter_id); ?>" data-hw-story-id="<?php echo esc_attr((string) $story_id); ?>" data-hw-story-title="<?php echo esc_attr((string) $story_title); ?>" data-hw-total-chapters="<?php echo esc_attr((string) max(1, $total_chapters)); ?>" data-hw-next-chapter-id="<?php echo esc_attr((string) $next_id); ?>" data-hw-next-chapter-url="<?php echo esc_url($next_url); ?>" data-hw-bookmark-rest="<?php echo esc_url(rest_url('hearthwrite/v1/reader/bookmark')); ?>" data-hw-server-bookmark="<?php echo esc_attr(is_string($server_bm_json) ? $server_bm_json : 'null'); ?>">
        <?php if ($css !== ''): ?>
<style id="hw-chapter-reader-css"><?php echo wp_strip_all_tags($css); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted local stylesheet ?></style>
        <?php endif; ?>
        <?php if ($rk_divider !== ''): ?>
<template data-hw-rk-divider><?php echo $rk_divider; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted cosmetic divider HTML ?></template>
        <?php endif; ?>
        <div class="hw-rd-top" data-reader-top-progress role="progressbar" aria-label="<?php echo esc_attr__('Chapter reading progress', 'default'); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
            <span class="hw-rd-top__ch" data-hw-rd-top-ch><?php echo esc_html(sprintf(/* translators: 1: chapter ordinal, 2: chapters in story */ __('Chapter %1$d of %2$d', 'default'), $chapter_ord, max(1, $total_chapters))); ?></span>
            <span class="hw-rd-top__track" aria-hidden="true"><span class="hw-rd-top__fill" data-hw-chapter-progress-fill data-reader-chapter-progress-fill style="width:0%;"></span></span>
            <span class="hw-rd-top__pct" data-hw-chapter-progress-percent data-reader-chapter-progress-percent>0%</span>
            <span class="screen-reader-text" data-hw-chapter-progress-label aria-live="polite"><?php echo esc_html__('0% through chapter', 'default'); ?></span>
            <span data-hw-chapter-progress-check hidden></span>
            <span data-hw-chapter-progress-note hidden></span>
        </div>

        <main class="hw-chapter-main hw-rd-main">
            <div class="hw-reader-stream" data-hw-reader-stream>
            <section class="hw-reader-chapter" data-hw-stream-chapter data-chapter-id="<?php echo esc_attr((string) $chapter_id); ?>" data-chapter-index="<?php echo esc_attr((string) $chapter_ord); ?>" data-prev-chapter-id="<?php echo esc_attr((string) $prev_id); ?>" data-next-chapter-id="<?php echo esc_attr((string) $next_id); ?>" data-prev-permalink="<?php echo esc_url($prev_url); ?>" data-next-permalink="<?php echo esc_url($next_url); ?>" data-permalink="<?php echo esc_url(get_permalink($chapter_id)); ?>" data-chapter-url="<?php echo esc_url(get_permalink($chapter_id)); ?>" data-chapter-title="<?php echo esc_attr((string) get_the_title($chapter_id)); ?>" data-comment-count="<?php echo esc_attr((string) $comment_count); ?>" data-paragraph-counts="<?php echo esc_attr(is_string($para_counts_json) ? $para_counts_json : '{}'); ?>" data-like-count="<?php echo esc_attr((string) $chapter_likes); ?>" data-liked="<?php echo $chapter_liked ? '1' : '0'; ?>" data-read-time="<?php echo esc_attr((string) $read_min); ?>" data-publish-date="<?php echo esc_attr((string) $date); ?>" data-story-id="<?php echo esc_attr((string) $story_id); ?>" data-total-chapters="<?php echo esc_attr((string) max(1, $total_chapters)); ?>" data-progress-percent="0" data-bookmark-state="<?php echo $is_bm_here ? '1' : '0'; ?>">
                <header class="hw-rd-head">
                    <p class="hw-chapter-main__kicker hw-rd-kicker"><?php echo esc_html($kicker); ?></p>
                    <h1 class="hw-chapter-main__title hw-rd-title"><?php echo esc_html(get_the_title($chapter_id)); ?></h1>
                    <p class="hw-chapter-main__meta hw-rd-meta">
                        <span><?php echo esc_html(sprintf(/* translators: %s: word count */ _n('%s word', '%s words', $word_count, 'default'), number_format_i18n($word_count))); ?></span>
                        <span><?php echo esc_html(sprintf(__('%d min read', 'default'), $read_min)); ?></span>
                        <span><?php echo esc_html($date); ?></span>
                    </p>
                </header>
                <?php if ($rk_divider !== '') { echo '<div class="hw-rd-divider-slot hw-rd-divider-slot--head">' . $rk_divider . '</div>'; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted cosmetic divider HTML ?>
                <?php
                if ($is_chapter_page && function_exists('hw_chapter_render_ad_slot')) {
                    echo hw_chapter_render_ad_slot('chapter_top', (int) $word_count, (int) $chapter_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in hw_chapter_render_ad_slot
                }
                ?>
                <?php if (function_exists('hw_reader_returning_recap_html')) { echo hw_reader_returning_recap_html((int) $story_id, (int) $chapter_id); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php echo hw_chapter_author_note_html($chapter_id, 'pre'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <div class="hw-chapter-body hw-reader-content" data-hw-reader-article>
                    <?php
                    $body_with_atlas = function_exists('hw_reader_atlas_linkify_pin_mentions')
                        ? hw_reader_atlas_linkify_pin_mentions((string) $chapter_content, $story_id, $chapter_id)
                        : (string) $chapter_content;
                    $protected_chapter_content = function_exists('hw_anti_piracy_protect_chapter_html')
                        ? hw_anti_piracy_protect_chapter_html($body_with_atlas, $chapter_id, $story_id)
                        : $body_with_atlas;
                    echo $protected_chapter_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- filtered chapter post content
                    ?>
                </div>
                <?php echo hw_chapter_author_note_html($chapter_id, 'post'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php if (function_exists('hw_chapter_poll_html')) { echo hw_chapter_poll_html($chapter_id); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php if ($rk_divider !== '') { echo '<div class="hw-rd-divider-slot hw-rd-divider-slot--end">' . $rk_divider . '</div>'; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted cosmetic divider HTML ?>
                <div class="hw-chapter-end-actions hw-rd-foot">
                    <span class="hw-chapter-main__meta-like-wrap">
                        <button type="button" class="hw-chapter-main__meta-like hw-chapter-like-button<?php echo $chapter_liked ? ' is-active' : ''; ?>" data-chapter-like-button data-chapter-id="<?php echo esc_attr((string) $chapter_id); ?>" aria-pressed="<?php echo $chapter_liked ? 'true' : 'false'; ?>" title="<?php echo esc_attr__('Like chapter', 'default'); ?>" aria-label="<?php echo esc_attr__('Like chapter', 'default'); ?>">
                            <?php echo $icon_heart; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <span class="hw-chapter-like-button__label"><?php echo esc_html__('Like', 'default'); ?></span>
                            <span class="hw-chapter-like-button__count" data-chapter-like-count><?php echo esc_html(number_format_i18n($chapter_likes)); ?></span>
                        </button>
                    </span>
                </div>
                <?php if (function_exists('hw_beta_circle_credit_footer_html')) { echo hw_beta_circle_credit_footer_html((int) $story_id); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php if (function_exists('hw_shoutout_render_card_html')) { echo hw_shoutout_render_card_html((int) $story_id, 'chapter_footer'); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php
                if ($is_chapter_page && function_exists('hw_chapter_render_ad_slot')) {
                    echo hw_chapter_render_ad_slot('chapter_bottom', (int) $word_count, (int) $chapter_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in hw_chapter_render_ad_slot
                }
                ?>
                <?php echo hw_chapter_reader_render_discussion_section($chapter_id, $comment_count); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php
                if ($is_chapter_page) {
                    $hw_reader_tail_card = $next_id > 0
                        ? hw_reader_next_card_html($next_id, $next_url, $next_title)
                        : (function_exists('hw_reader_caught_up_card_html') ? hw_reader_caught_up_card_html($story_id, $chapter_id, $comment_count) : '');
                    echo $hw_reader_tail_card; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- card builders escape their own fields.
                    if ($next_id <= 0 && function_exists('hw_series_continue_card_html')) {
                        echo hw_series_continue_card_html((int) $story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper
                    }
                }
                ?>
                <span class="hw-reader-chapter-sentinel" data-hw-chapter-sentinel aria-hidden="true"></span>
            </section>
            </div>
        </main>

        <?php
        echo hw_reader_dock_html([ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            'story_id' => $story_id,
            'chapter_id' => $chapter_id,
            'story_title' => $story_title,
            'story_url' => $story_url,
            'structure_label' => $structure_label,
            'rows' => $rows,
            'chapter_ord' => $chapter_ord,
            'mins' => $mins,
            'total_chapters' => $total_chapters,
            'book_progress' => $book_progress,
        ]);
        ?>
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
        if (function_exists('hw_chapter_mentions_plain')) {
            $raw_content = hw_chapter_mentions_plain($raw_content, $story_id);
        }
        $chapter_html = wp_kses_post((string) apply_filters('the_content', $raw_content));
        if (function_exists('hw_reader_atlas_linkify_pin_mentions')) {
            $chapter_html = hw_reader_atlas_linkify_pin_mentions($chapter_html, $story_id, $chapter_id);
        }
        if (function_exists('hw_anti_piracy_protect_chapter_html')) {
            $chapter_html = hw_anti_piracy_protect_chapter_html($chapter_html, $chapter_id, $story_id);
        }
        $word_count = function_exists('hw_chapter_word_count')
            ? hw_chapter_word_count($chapter_id, $raw_content)
            : str_word_count(wp_strip_all_tags($raw_content));
        $read_min = max(1, (int) ceil($word_count / 225));
        $comment_count = function_exists('hw_chapter_discussion_comment_count')
            ? (int) hw_chapter_discussion_comment_count($chapter_id)
            : (int) get_comments_number($chapter_id);
        $para_counts = function_exists('hw_chapter_discussion_paragraph_counts')
            ? hw_chapter_discussion_paragraph_counts($chapter_id)
            : [];
        $para_counts_json = wp_json_encode((object) $para_counts);
        $like_count = (int) get_post_meta($chapter_id, 'hw_chapter_like_count', true);
        $liked = function_exists('hw_find_chapter_like') ? (bool) hw_find_chapter_like($chapter_id) : false;

        $para_counts_payload = function_exists('hw_chapter_discussion_paragraph_counts')
            ? hw_chapter_discussion_paragraph_counts($chapter_id)
            : [];
        $server_bm = hw_reader_bookmark_get_for_story($story_id);
        $is_bm_here = is_array($server_bm) && (int) ($server_bm['chapter_id'] ?? 0) === $chapter_id;
        $rk_ctx = function_exists('hw_cosmetics_reader_kit_context')
            ? (array) hw_cosmetics_reader_kit_context(get_current_user_id())
            : ['active' => false];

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
            'word_count' => $word_count,
            'publish_date' => (string) get_the_date(get_option('date_format'), $chapter_id),
            'like_count' => $like_count,
            'liked' => $liked,
            'comment_count' => $comment_count,
            'paragraph_counts' => (object) $para_counts_payload,
            'chapter_top_ad_html' => function_exists('hw_chapter_render_ad_slot')
                ? hw_chapter_render_ad_slot('chapter_top', (int) $word_count, (int) $chapter_id)
                : '',
            'chapter_bottom_ad_html' => function_exists('hw_chapter_render_ad_slot')
                ? hw_chapter_render_ad_slot('chapter_bottom', (int) $word_count, (int) $chapter_id)
                : '',
            'pre_note_html' => hw_chapter_author_note_html($chapter_id, 'pre'),
            'post_note_html' => hw_chapter_author_note_html($chapter_id, 'post'),
            'poll_html' => function_exists('hw_chapter_poll_html') ? hw_chapter_poll_html($chapter_id) : '',
            'caught_up_html' => ($next_id <= 0)
                ? (
                    (function_exists('hw_reader_caught_up_card_html') ? hw_reader_caught_up_card_html($story_id, $chapter_id, $comment_count) : '')
                    . (function_exists('hw_series_continue_card_html') ? hw_series_continue_card_html((int) $story_id) : '')
                )
                : '',
            'bookmark_state' => $is_bm_here,
            'bookmark' => $server_bm,
            'reader_kit' => $rk_ctx,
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
            $payload['chapter_top_ad_html'] = '';
            $payload['chapter_bottom_ad_html'] = '';
        }

        return $payload;
    }
}

if (!function_exists('hw_chapter_reader_is_public_cacheable')) {
    /**
     * Determine whether a chapter-reader payload is safe for public edge caching.
     * Gated/paid chapters are NEVER publicly cacheable even when the current
     * logged-in viewer has entitlement (`can_read === true`).
     *
     * @param array<string,mixed> $payload
     * @param int                 $chapter_id
     * @return bool
     */
    function hw_chapter_reader_is_public_cacheable(array $payload, $chapter_id = 0) {
        $chapter_id = absint($chapter_id);
        if (!empty($payload['gated'])) {
            return false;
        }
        if ($chapter_id > 0 && function_exists('hw_chapter_is_gated') && hw_chapter_is_gated($chapter_id)) {
            return false;
        }
        if (array_key_exists('can_read', $payload) && !$payload['can_read']) {
            return false;
        }
        return true;
    }
}

if (!function_exists('hw_chapter_reader_cache_control_header')) {
    /**
     * Compute the Cache-Control header for GET /hearthwrite/v1/chapter-reader/{id}.
     * Only `?static=1` requests for public, readable chapters emit a public TTL;
     * all other requests (default callers, gated chapters, unreadable chapters)
     * emit `private, no-store`.
     *
     * @param array<string,mixed> $payload
     * @param bool                $is_static
     * @param int                 $chapter_id
     * @return string
     */
    function hw_chapter_reader_cache_control_header(array $payload, $is_static, $chapter_id = 0) {
        if ($is_static && hw_chapter_reader_is_public_cacheable($payload, $chapter_id)) {
            return 'public, max-age=300';
        }
        return 'private, no-store';
    }
}

if (!function_exists('hw_chapter_reader_static_sanitize_payload')) {
    /**
     * Neutralize per-viewer fields on a publicly cacheable `?static=1` payload
     * while preserving every backward-compatible key. Per-user dynamic state is
     * overlaid from GET /hearthwrite/v1/chapter-reader/{id}/state.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    function hw_chapter_reader_static_sanitize_payload(array $payload) {
        $payload['liked'] = false;
        $payload['bookmark_state'] = false;
        $payload['bookmark'] = null;
        $payload['reader_kit'] = ['active' => false];
        if (!empty($payload['poll_html']) && is_string($payload['poll_html'])) {
            $poll = preg_replace('/\bdata-nonce="[^"]*"/', 'data-nonce=""', $payload['poll_html']);
            $poll = preg_replace('/\bdata-rest-nonce="[^"]*"/', 'data-rest-nonce=""', (string) $poll);
            $poll = preg_replace('/\bhas-voted\b/', '', (string) $poll);
            $poll = preg_replace('/\bis-selected\b/', '', (string) $poll);
            $poll = preg_replace('/\baria-pressed="true"/', 'aria-pressed="false"', (string) $poll);
            $payload['poll_html'] = (string) $poll;
        }
        return $payload;
    }
}

if (!function_exists('hw_chapter_reader_state_for_id')) {
    /**
     * Build per-user dynamic chapter state for GET /hearthwrite/v1/chapter-reader/{id}/state.
     *
     * @param int $chapter_id
     * @return array{chapter_id:int,liked:bool,like_count:int,bookmark:array<string,mixed>|null,poll_state:array<string,mixed>|null,can_read:bool}|WP_Error
     */
    function hw_chapter_reader_state_for_id($chapter_id) {
        $chapter_id = absint($chapter_id);
        if ($chapter_id <= 0 || get_post_type($chapter_id) !== 'chapter' || get_post_status($chapter_id) !== 'publish') {
            return new WP_Error('invalid_chapter', __('Chapter not found.', 'default'), ['status' => 404]);
        }
        $story_id = hw_chapter_layout_v1_get_story_id($chapter_id);
        $like_count = (int) get_post_meta($chapter_id, 'hw_chapter_like_count', true);
        $liked = function_exists('hw_find_chapter_like') ? (bool) hw_find_chapter_like($chapter_id) : false;
        $bookmark = ($story_id > 0 && function_exists('hw_reader_bookmark_get_for_story'))
            ? hw_reader_bookmark_get_for_story($story_id)
            : null;
        $poll_state = function_exists('hw_chapter_poll_state')
            ? hw_chapter_poll_state($chapter_id)
            : null;

        $can_read = true;
        if (function_exists('hw_can_read_chapter')) {
            $can_read = (bool) hw_can_read_chapter($chapter_id);
        } else {
            $access = (array) apply_filters('hw_chapter_reader_payload', [
                'chapter_id' => $chapter_id,
                'can_read' => true,
            ], $chapter_id);
            if (array_key_exists('can_read', $access)) {
                $can_read = (bool) $access['can_read'];
            }
        }

        return [
            'chapter_id' => $chapter_id,
            'liked' => $liked,
            'like_count' => $like_count,
            'bookmark' => is_array($bookmark) ? $bookmark : null,
            'poll_state' => is_array($poll_state) ? $poll_state : null,
            'can_read' => $can_read,
        ];
    }
}

if (!function_exists('hw_chapter_reader_rest_response')) {
    /**
     * REST callback for GET /hearthwrite/v1/chapter-reader/{id}.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    function hw_chapter_reader_rest_response(WP_REST_Request $request) {
        $chapter_id = absint($request->get_param('chapter_id'));
        $static_raw = $request->get_param('static');
        $is_static = ($static_raw === '1' || $static_raw === 1 || $static_raw === true || $static_raw === 'true');

        $payload = hw_chapter_reader_payload_for_id($chapter_id);
        if (is_wp_error($payload)) {
            return $payload;
        }

        $cache_control = hw_chapter_reader_cache_control_header($payload, $is_static, $chapter_id);
        if ($is_static && $cache_control === 'public, max-age=300') {
            $payload = hw_chapter_reader_static_sanitize_payload($payload);
        }

        $response = rest_ensure_response($payload);
        if (is_object($response) && method_exists($response, 'header')) {
            $response->header('Cache-Control', $cache_control);
        }
        return $response;
    }
}

if (!function_exists('hw_chapter_reader_state_rest_response')) {
    /**
     * REST callback for GET /hearthwrite/v1/chapter-reader/{id}/state.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    function hw_chapter_reader_state_rest_response(WP_REST_Request $request) {
        $chapter_id = absint($request->get_param('chapter_id'));
        $state = hw_chapter_reader_state_for_id($chapter_id);
        if (is_wp_error($state)) {
            return $state;
        }
        $response = rest_ensure_response($state);
        if (is_object($response) && method_exists($response, 'header')) {
            $response->header('Cache-Control', 'private, no-store');
        }
        return $response;
    }
}
