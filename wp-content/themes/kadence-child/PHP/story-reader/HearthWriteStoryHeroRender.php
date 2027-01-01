<?php
/**
 * Story hero + chapter layout HTML (lazy).
 *
 * Clay S5 story page: one raised hero slab, tab slab (Contents, Reviews, About,
 * Stats, Art, Community) and a Related rail. About / Stats / Reviews panels and
 * the Related rail live in HearthWriteStoryClayTabs.php and
 * HearthWriteStoryRelated.php. The Room story composer is no longer used.
 *
 * Helpers, word-count catalog, REST registration, and enqueue stay in
 * HearthWriteStoryHeroShortcode.php. Load via hw_story_hero_load_php_render()
 * on singular story/chapter (or the chapter-reader REST callback).
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteStoryRelated.php';
require_once __DIR__ . '/HearthWriteStoryClayTabs.php';
require_once __DIR__ . '/HearthWriteStoryClayCommunity.php';

/* ============================================================
   SHORTCODE START
============================================================ */

if (!function_exists('hw_story_hero_resolve_cover')) {
    /**
     * Resolve a valid, readable cover image for a story page.
     * Priority: featured image (_thumbnail_id) -> Pods/custom meta via hw_ad_resolve_story_cover().
     * Rejects PG auto-covers, explicit placeholders, and missing local files on disk.
     *
     * @param int $story_id
     * @return array{url:string,width:int,height:int,attachment_id:int}
     */
    function hw_story_hero_resolve_cover(int $story_id): array {
        $empty = ['url' => '', 'width' => 520, 'height' => 780, 'attachment_id' => 0];
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return $empty;
        }

        $upload = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : [];
        $baseurl = isset($upload['baseurl']) ? rtrim((string) $upload['baseurl'], '/') : '';
        $basedir = isset($upload['basedir']) ? rtrim((string) $upload['basedir'], '/\\') : '';

        $url_is_readable = static function (string $url) use ($baseurl, $basedir): bool {
            if ($url === '') {
                return false;
            }
            if ($baseurl !== '' && $basedir !== '' && strpos($url, $baseurl . '/') === 0) {
                $rel = ltrim(substr($url, strlen($baseurl)), '/');
                $rel = strtok($rel, '?#') ?: $rel;
                $disk = $basedir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                return is_readable($disk);
            }
            return true;
        };

        $try_attachment = static function (int $att_id) use ($url_is_readable): ?array {
            if ($att_id <= 0) {
                return null;
            }
            if (function_exists('hw_attachment_is_pg_auto_cover') && hw_attachment_is_pg_auto_cover($att_id)) {
                return null;
            }
            if (function_exists('hw_ad_attachment_is_explicit_placeholder') && hw_ad_attachment_is_explicit_placeholder($att_id)) {
                return null;
            }
            foreach (['large', 'medium_large', 'full', 'medium'] as $size) {
                $src = wp_get_attachment_image_src($att_id, $size);
                if (is_array($src) && !empty($src[0]) && $url_is_readable((string) $src[0])) {
                    return [
                        'url' => (string) $src[0],
                        'width' => !empty($src[1]) ? (int) $src[1] : 520,
                        'height' => !empty($src[2]) ? (int) $src[2] : 780,
                        'attachment_id' => $att_id,
                    ];
                }
            }
            $direct = (string) wp_get_attachment_url($att_id);
            if ($direct !== '' && $url_is_readable($direct)) {
                return [
                    'url' => $direct,
                    'width' => 520,
                    'height' => 780,
                    'attachment_id' => $att_id,
                ];
            }
            return null;
        };

        $thumb_id = (int) get_post_thumbnail_id($story_id);
        if ($thumb_id > 0) {
            $hit = $try_attachment($thumb_id);
            if ($hit !== null) {
                return $hit;
            }
        }

        if (function_exists('hw_ad_resolve_story_cover')) {
            $resolved = hw_ad_resolve_story_cover($story_id);
            $ad_id = (int) ($resolved['attachment_id'] ?? 0);
            if ($ad_id > 0 && $ad_id !== $thumb_id) {
                $hit = $try_attachment($ad_id);
                if ($hit !== null) {
                    return $hit;
                }
            }
            $ad_url = (string) ($resolved['url'] ?? '');
            if ($ad_url !== '' && $url_is_readable($ad_url)) {
                return [
                    'url' => $ad_url,
                    'width' => 520,
                    'height' => 780,
                    'attachment_id' => $ad_id,
                ];
            }
        }

        return $empty;
    }
}

if (!function_exists('hw_story_hero_shortcode_html')) {
function hw_story_hero_shortcode_html($atts = []) {
    $story_id = hw_hero_get_story_id($atts);

    if (!$story_id) {
        return '<div class="hw-error">Hearthwrite story hero could not load. This shortcode must be used on a Story post.</div>';
    }

    $title = get_the_title($story_id);
    $published_year = get_the_date('Y', $story_id);

    $author_id = (int) get_post_field('post_author', $story_id);
    $author_name = get_the_author_meta('display_name', $author_id);
    $author_url = function_exists('hw_profile_url_for_user')
        ? hw_profile_url_for_user((int) $author_id)
        : get_author_posts_url($author_id);

    $excerpt = has_excerpt($story_id)
        ? get_the_excerpt($story_id)
        : wp_trim_words(wp_strip_all_tags(get_post_field('post_content', $story_id)), 55);
    $summary_full = trim(wp_strip_all_tags($excerpt));
    $summary_is_long = mb_strlen($summary_full) > 160;

    $resolved_cover = hw_story_hero_resolve_cover((int) $story_id);
    $thumb_id = (int) $resolved_cover['attachment_id'];
    $cover_url = (string) $resolved_cover['url'];
    $has_cover = ($cover_url !== '');
    $cover_w = (int) $resolved_cover['width'];
    $cover_h = (int) $resolved_cover['height'];
    $latest_chapter = hw_hero_get_latest_chapter($story_id);
    $first_chapter = hw_hero_get_first_chapter($story_id);

    if (function_exists('hw_get_continue_reading_url')) {
        $read_url = hw_get_continue_reading_url($story_id);
    } else {
        $read_url = $latest_chapter ? get_permalink($latest_chapter) : ($first_chapter ? get_permalink($first_chapter) : '#');
    }
    $last_read_chapter_id = function_exists('hw_get_last_read_chapter_id')
        ? (int) hw_get_last_read_chapter_id($story_id)
        : 0;

    $chapter_meta_rows = function_exists('hw_story_get_chapter_meta_rows')
        ? hw_story_get_chapter_meta_rows((int) $story_id)
        : [];
    $chapter_count = count($chapter_meta_rows);

    $is_following = function_exists('hw_reader_follows_story')
        ? hw_reader_follows_story($story_id)
        : (hw_hero_find_interaction_safe($story_id, 'follow') || hw_hero_find_interaction_safe($story_id, 'favorite'));
    $reader_status = hw_hero_reader_status($story_id);

    $hw_rating_public = hw_hero_ratings_public($story_id);
    $rating_weighted = (float) ($hw_rating_public['score'] ?? hw_hero_meta($story_id, 'rating_weighted', 0));
    $rating_count = (int) ($hw_rating_public['count'] ?? hw_hero_meta($story_id, 'rating_count', 0));
    $rating_subtitle = (string) ($hw_rating_public['subtitle'] ?? '');
    $rating_breakdown = is_array($hw_rating_public['breakdown'] ?? null) ? $hw_rating_public['breakdown'] : [];
    $recommend_percent = (float) hw_hero_meta($story_id, 'recommend_percent', 0);

    $follow_count = function_exists('hw_story_public_follow_count')
        ? (int) hw_story_public_follow_count($story_id)
        : hw_hero_number($story_id, 'follow_count');
    $total_views = hw_hero_number($story_id, 'total_views');
    $unique_views = hw_hero_number($story_id, 'unique_views');

    $genre_terms = hw_hero_get_terms_list($story_id, 'genre');
    $tag_terms = hw_hero_get_terms_list($story_id, 'story_tag');

    $status_names = [];
    $status_objects = get_the_terms($story_id, 'story_status');

    if (!empty($status_objects) && !is_wp_error($status_objects)) {
        foreach ($status_objects as $status_object) {
            $status_names[] = $status_object->name;
        }
    }

    $story_status_label = !empty($status_names) ? implode(', ', $status_names) : '';

    $completed_for_progress = hw_hero_reader_completed_chapters_for_story($story_id);
    $progress_percent = $chapter_count > 0 ? (function_exists('hw_progress_pct') ? hw_progress_pct(($completed_for_progress / $chapter_count) * 100) : (int) floor(($completed_for_progress / $chapter_count) * 100)) : 0; // shared rule: PHP/HearthWriteProgress.php
    $progress_percent = max(0, min(100, $progress_percent));
    if (function_exists('hw_tracking_debug_log')) {
        hw_tracking_debug_log(sprintf(
            '[HW hero progress] story_id=%d reader_completed=%d total_chapters=%d progress_percent=%d',
            (int) $story_id,
            (int) $completed_for_progress,
            (int) $chapter_count,
            (int) $progress_percent
        ));
    }

    $story_words_for_time = (int) get_post_meta($story_id, 'hw_story_word_count_cached', true);
    if ($story_words_for_time <= 0) {
        $story_words_for_time = hw_story_recalculate_cached_word_count($story_id);
    }
    $estimated_minutes = max(1, ceil($story_words_for_time / 225));
    $minutes_left = max(0, ceil($estimated_minutes * (100 - $progress_percent) / 100));

    $update_frequency = hw_hero_update_frequency_days($story_id);
    $update_frequency_label = hw_hero_update_frequency_label($story_id, $update_frequency);
    $avg_words_per_chapter = $chapter_count > 0 ? (int) round($story_words_for_time / $chapter_count) : 0;
    $updated_short = get_the_modified_date('M j', $story_id);
    $bar_rows = [
        'Overall' => hw_hero_rating_category_score($story_id, 'overall', $rating_breakdown),
        'Story' => hw_hero_rating_category_score($story_id, 'story', $rating_breakdown),
        'Characters' => hw_hero_rating_category_score($story_id, 'characters', $rating_breakdown),
        'Worldbuilding' => hw_hero_rating_category_score($story_id, 'worldbuilding', $rating_breakdown),
        'Writing' => hw_hero_rating_category_score($story_id, 'writing', $rating_breakdown),
        'Pacing' => hw_hero_rating_category_score($story_id, 'pacing', $rating_breakdown),
    ];
    $any_bar_score = false;
    foreach ($bar_rows as $score_check) {
        if ((float) $score_check > 0) {
            $any_bar_score = true;
            break;
        }
    }

    $toc = function_exists('hw_story_clay_build_toc')
        ? hw_story_clay_build_toc((int) $story_id, (int) $last_read_chapter_id)
        : [
            'chapter_rows' => [],
            'volumes' => [],
            'ungrouped' => [],
            'has_volume_groups' => false,
            'has_arc_groups' => false,
            'read_state_by_id' => [],
            'toc_total_chapters' => 0,
        ];
    $chapter_rows = $toc['chapter_rows'];
    $volumes = $toc['volumes'];
    $ungrouped = $toc['ungrouped'];
    $has_volume_groups = !empty($toc['has_volume_groups']);
    $has_arc_groups = !empty($toc['has_arc_groups']);
    $toc_total_chapters = (int) $toc['toc_total_chapters'];
    $read_state_by_id = $toc['read_state_by_id'];

    $is_reader = $last_read_chapter_id > 0 || $completed_for_progress > 0;
    $continue_number = 0;
    foreach ($chapter_rows as $row_probe) {
        if (!empty($row_probe['is_last_read'])) {
            $continue_number = (int) $row_probe['number'];
            break;
        }
    }
    if ($continue_number <= 0 && $chapter_count > 0) {
        $continue_number = max(1, min($chapter_count, (int) $completed_for_progress + 1));
    }
    $liked_chapter_ids = function_exists('hw_story_clay_liked_chapter_ids')
        ? hw_story_clay_liked_chapter_ids(wp_list_pluck($chapter_rows, 'id'))
        : [];

    $icon_base = trailingslashit(get_stylesheet_directory_uri()) . 'assets/hw-icons/';
    $icon_dir = trailingslashit(get_stylesheet_directory()) . 'assets/hw-icons/';
    $genre_chips = '';
    $genre_objects = get_the_terms($story_id, 'genre');
    if (!empty($genre_objects) && !is_wp_error($genre_objects)) {
        foreach ($genre_objects as $genre_object) {
            $bucket = function_exists('hw_collections_genre_bucket_key')
                ? hw_collections_genre_bucket_key((string) $genre_object->slug)
                : '';
            $icon_name = function_exists('hw_collections_genre_icon_name')
                ? hw_collections_genre_icon_name($bucket !== '' ? $bucket : sanitize_title((string) $genre_object->slug))
                : 'genre-fantasy';
            $icon_html = '';
            if (function_exists('hw_pack_icon_html')) {
                $icon_html = hw_pack_icon_html($icon_name, 'hw-story-genre__icon', 16);
            } elseif (is_readable($icon_dir . $icon_name . '.svg')) {
                $icon_html = '<img class="hw-story-genre__icon hw-pack-icon" src="' . esc_url($icon_base . $icon_name . '.svg') . '" alt="" width="16" height="16">';
            }
            $genre_href = function_exists('hw_explore_genre_url')
                ? hw_explore_genre_url((string) $genre_object->slug)
                : get_term_link($genre_object);
            $genre_chips .= '<a class="hw-story-genre" href="' . esc_url(is_wp_error($genre_href) ? home_url('/explore/') : (string) $genre_href) . '">' . $icon_html . esc_html($genre_object->name) . '</a>';
        }
    }
    $story_type_label = get_post_meta($story_id, 'hw_story_is_short_story', true) ? __('Short story', 'default') : __('Novel', 'default');
    $hw_sentence = static function ($text) {
        $text = trim((string) $text);
        if ($text === '') {
            return '';
        }
        $letters = preg_replace('/[^\p{L}]+/u', '', $text);
        if (!is_string($letters) || $letters === '' || mb_strtoupper($letters, 'UTF-8') !== $letters) {
            return $text;
        }
        $lower = mb_strtolower($text, 'UTF-8');
        return mb_strtoupper(mb_substr($lower, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($lower, 1, null, 'UTF-8');
    };
    $status_bits = array_values(array_filter([
        $hw_sentence($story_status_label),
        $hw_sentence($story_type_label),
    ]));
    $status_line = implode(' · ', $status_bits);
    $story_status_slug = function_exists('hw_home_pack_story_status')
        ? hw_home_pack_story_status((int) $story_id)
        : sanitize_key((string) $story_status_label);
    $status_icon_key = in_array($story_status_slug, ['ongoing', 'completed', 'hiatus'], true)
        ? ('status-' . $story_status_slug)
        : '';
    $status_icon_html = ($status_icon_key !== '' && function_exists('hw_pack_icon_html'))
        ? hw_pack_icon_html($status_icon_key, 'hw-story-status__icon', 16)
        : '';
    $updated_7d_label = '';
    $updated_7d_icon = '';
    $now_u = (int) current_time('timestamp', true);
    $mod_u = (int) get_post_modified_time('U', true, $story_id);
    foreach (['hw_last_chapter_at', 'last_chapter_date'] as $meta_k) {
        $mv = get_post_meta($story_id, $meta_k, true);
        if ($mv !== '' && $mv !== null) {
            $ts_m = is_numeric($mv) ? (int) $mv : (int) strtotime((string) $mv);
            if ($ts_m > $mod_u && $ts_m <= $now_u + DAY_IN_SECONDS) {
                $mod_u = $ts_m;
            }
        }
    }
    if ($mod_u > 0 && ($now_u - $mod_u) <= (7 * DAY_IN_SECONDS) && $mod_u <= $now_u + DAY_IN_SECONDS) {
        $days_ago = max(0, (int) floor(($now_u - $mod_u) / DAY_IN_SECONDS));
        $updated_7d_label = $days_ago === 0
            ? __('Updated today', 'default')
            : sprintf(__('Updated %dd ago', 'default'), $days_ago);
        $updated_7d_icon = function_exists('hw_pack_icon_html')
            ? hw_pack_icon_html('status-updated-7d', 'hw-story-updated__icon', 15)
            : '';
    }

    $tip_bps = function_exists('hw_monetization_fee_bps_tips') ? (int) hw_monetization_fee_bps_tips() : 1000;
    $tip_author_pct = (int) round((10000 - max(0, min(10000, $tip_bps))) / 100);
    $story_permalink = get_permalink($story_id);

    $clay_m = [
        'chapter_count' => $chapter_count,
        'words' => $story_words_for_time,
        'avg_words' => $avg_words_per_chapter,
        'minutes' => $estimated_minutes,
        'status_label' => $story_status_label,
        'rating' => $rating_weighted,
        'rating_count' => $rating_count,
        'total_views' => (int) hw_hero_meta($story_id, 'total_views', 0),
        'follows' => $follow_count,
        'tag_terms' => $tag_terms,
        'recommend_percent' => $recommend_percent,
        'bar_rows' => $bar_rows,
        'author_id' => $author_id,
    ];

    ob_start();
?>
<section
    class="hw-story-page hw-story-page--clay"
    data-story-id="<?php echo esc_attr($story_id); ?>"
    data-hw-story-root
>
    <header class="hw-story-hero lib-slab">
        <div class="hw-story-hero__side">
            <div class="hw-story-hero__cover md-well">
                <?php if ($has_cover) : ?>
                <button
                    type="button"
                    class="hw-cover-wrap hw-cover-zoom-trigger"
                    data-hw-action="open-cover-modal"
                    aria-label="<?php echo esc_attr(sprintf(__('Enlarge cover of %s', 'default'), $title)); ?>"
                >
                    <img
                        class="hw-cover"
                        src="<?php echo esc_url($cover_url); ?>"
                        alt="<?php echo esc_attr($title); ?> cover"
                        width="<?php echo esc_attr((string) $cover_w); ?>"
                        height="<?php echo esc_attr((string) $cover_h); ?>"
                        loading="eager"
                        fetchpriority="high"
                        decoding="async"
                    >
                </button>
                <?php else :
                    $story_slug = (string) get_post_field('post_name', $story_id);
                    $cloth_pair = function_exists('hw_home_h3_cloth')
                        ? hw_home_h3_cloth($story_slug !== '' ? $story_slug : (string) $story_id)
                        : null;
                    $cloth_style = (is_array($cloth_pair) && !empty($cloth_pair[0]) && !empty($cloth_pair[1]))
                        ? sprintf('--hw-cloth-bg:%s;--hw-cloth-fg:%s;--hw-cover-glow:%s;', $cloth_pair[0], $cloth_pair[1], $cloth_pair[0])
                        : '';
                    ?>
                <div
                    class="hw-cover-wrap hw-cover-wrap--cloth"
                    <?php echo $cloth_style !== '' ? 'style="' . esc_attr($cloth_style) . '"' : ''; ?>
                    role="img"
                    aria-label="<?php echo esc_attr(sprintf(__('%s cover', 'default'), $title)); ?>"
                >
                    <span class="hw-cover-cloth">
                        <span class="hw-cover-cloth__spine" aria-hidden="true"></span>
                        <span class="hw-cover-cloth__frame" aria-hidden="true"></span>
                        <strong class="hw-cover-cloth__title"><?php echo esc_html($title); ?></strong>
                        <?php if ($author_name !== '') : ?>
                            <em class="hw-cover-cloth__author"><?php echo esc_html($author_name); ?></em>
                        <?php endif; ?>
                    </span>
                </div>
                <?php endif; ?>
            </div>
            <?php echo hw_story_clay_capstats_html($rating_weighted, (int) $clay_m['total_views'], $chapter_count, 'hw-story-capstats hw-story-hero__stats', 'hero'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>

        <div class="hw-story-hero__main">
            <div class="hw-story-hero__id">
                <h1 class="hw-story-title"><?php echo esc_html($title); ?></h1>
                <p class="hw-story-author">
                    <a href="<?php echo esc_url($author_url); ?>"><?php echo esc_html($author_name); ?></a>
                    <?php
                    if (function_exists('hw_story_accepted_coauthors')) {
                        $coauthors = hw_story_accepted_coauthors((int) $story_id);
                        foreach ($coauthors as $ca) {
                            $ca_name = trim((string) ($ca['display_name'] ?? ''));
                            $ca_url = (string) ($ca['profile_url'] ?? '');
                            if ($ca_name === '') {
                                continue;
                            }
                            echo ' <span class="hw-story-author__sep" aria-hidden="true">&amp;</span> ';
                            if ($ca_url !== '') {
                                echo '<a href="' . esc_url($ca_url) . '">' . esc_html($ca_name) . '</a>';
                            } else {
                                echo '<span>' . esc_html($ca_name) . '</span>';
                            }
                        }
                    }
                    ?>
                </p>
                <?php
                if (function_exists('hw_series_story_hero_strip_html')) {
                    echo hw_series_story_hero_strip_html((int) $story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper
                }
                ?>
            </div>

            <div class="hw-story-hero__meta">
                <?php echo $genre_chips; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php if ($status_line !== '') : ?>
                    <span class="hw-story-status<?php echo $story_status_slug !== '' ? ' hw-story-status--' . esc_attr($story_status_slug) : ''; ?>"><?php echo $status_icon_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html($status_line); ?></span>
                <?php endif; ?>
                <?php if ($updated_7d_label !== '') : ?>
                    <span class="hw-story-updated"><?php echo $updated_7d_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html($updated_7d_label); ?></span>
                <?php endif; ?>
                <?php
                if (function_exists('hw_reader_atlas_badge_html')) {
                    echo hw_reader_atlas_badge_html((int) $story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper
                }
                if (function_exists('hw_story_hero_trust_badges_html')) {
                    echo hw_story_hero_trust_badges_html((int) $story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper
                }
                ?>
            </div>

            <?php if ($summary_full !== '') : ?>
                <p class="hw-story-summary"><?php echo esc_html($summary_full); ?></p>
            <?php endif; ?>

            <?php if ($is_reader) : ?>
                <div class="hw-story-progress" aria-label="<?php echo esc_attr__('Your progress', 'default'); ?>">
                    <span class="hw-story-progress__label"><?php echo esc_html(sprintf(__('Chapter %1$s of %2$s', 'default'), number_format_i18n($continue_number), number_format_i18n($chapter_count))); ?></span>
                    <span class="hw-story-progress__track"><i style="width: <?php echo esc_attr((string) $progress_percent); ?>%;"></i></span>
                    <span class="hw-story-progress__pct"><?php echo esc_html($progress_percent); ?>%</span>
                </div>
            <?php endif; ?>

            <?php $hw_hero_status_set = is_string($reader_status) && $reader_status !== '' && $reader_status !== 'none'; ?>
            <div class="hw-story-hero__cta">
                <?php if ($is_reader) : ?>
                    <a class="cbtn pri" href="<?php echo esc_url($read_url); ?>">
                        <?php echo hw_story_clay_icon('book'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <?php echo esc_html(sprintf(__('Continue · Ch. %s', 'default'), number_format_i18n($continue_number))); ?>
                    </a>
                    <button
                        class="cfol hw-story-follow<?php echo $is_following ? ' is-active' : ''; ?>"
                        type="button"
                        data-hw-action="toggle-interaction"
                        data-type="follow"
                        aria-pressed="<?php echo $is_following ? 'true' : 'false'; ?>"
                    >
                        <?php echo hw_story_clay_icon('bookmark'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <span class="hw-action-label"><?php echo $is_following ? 'Following' : 'Follow'; ?></span>
                    </button>
                <?php else : ?>
                    <a class="cbtn pri" href="<?php echo esc_url($read_url); ?>">
                        <?php echo hw_story_clay_icon('book'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <?php esc_html_e('Start reading', 'default'); ?>
                    </a>
                    <div class="hw-reader-status" data-hw-reader-status>

                        <button
                            class="cbtn hw-status-btn"
                            type="button"
                            data-hw-action="toggle-status-menu"
                        >
                            <span data-hw-status-label data-status="<?php echo esc_attr($hw_hero_status_set ? $reader_status : 'none'); ?>"><?php echo esc_html($hw_hero_status_set ? hw_hero_status_label($reader_status) : '+ ' . hw_hero_status_label('want_to_read')); ?></span>
                        </button>

                        <div class="hw-status-menu">

                            <button type="button" data-hw-action="set-reader-status" data-status="want_to_read">
                                Want to Read
                            </button>

                            <button type="button" data-hw-action="set-reader-status" data-status="currently_reading">
                                Currently Reading
                            </button>

                            <button type="button" data-hw-action="set-reader-status" data-status="on_hold">
                                On Hold
                            </button>

                            <button type="button" data-hw-action="set-reader-status" data-status="dropped">
                                Dropped
                            </button>

                            <button type="button" data-hw-action="set-reader-status" data-status="completed">
                                Completed
                            </button>

                            <button type="button" data-hw-action="set-reader-status" data-status="none">
                                Clear Status
                            </button>

                        </div>

                    </div>
                <?php endif; ?>
            </div>

            <div class="hw-story-hero__links lib-seg hw-action-row" aria-label="<?php echo esc_attr__('Story actions', 'default'); ?>">
                <button type="button" class="hw-story-link" data-hw-story-share data-share-title="<?php echo esc_attr($title); ?>"><?php esc_html_e('Share', 'default'); ?></button>
                    <div class="hw-list-dropdown" data-hw-custom-lists>

                        <button class="hw-story-link" type="button" data-hw-action="toggle-custom-list-menu"><?php esc_html_e('Add to list', 'default'); ?></button>

                        <div class="hw-list-menu" data-hw-custom-list-menu>

                            <div
                                class="hw-list-menu-inner"
                                data-hw-custom-list-items
                            >
                                <p class="hw-list-empty">Loading lists...</p>
                            </div>

                            <div class="hw-create-list-row">

                                <input
                                    type="text"
                                    placeholder="New list name"
                                    data-hw-new-list-name
                                >

                                <button
                                    type="button"
                                    data-hw-action="create-custom-list"
                                >
                                    Create
                                </button>

                            </div>

                        </div>

                    </div>
                    <details class="hw-trust-report hw-trust-report--action" data-hw-trust-report>
                        <summary class="hw-story-link"><?php esc_html_e('Report', 'default'); ?></summary>
                        <form class="hw-trust-report-panel" data-hw-trust-report-form data-story-id="<?php echo esc_attr((string) $story_id); ?>">
                            <p class="hw-trust-report-panel__lead"><?php esc_html_e('Tell us what is wrong with this story.', 'default'); ?></p>
                            <label class="hw-trust-report-panel__field">
                                <span><?php esc_html_e('Reason', 'default'); ?></span>
                                <select name="reason" required data-hw-trust-report-reason>
                                    <?php
                                    $hw_report_reasons = function_exists('hw_story_trust_report_reasons')
                                        ? hw_story_trust_report_reasons()
                                        : ['stolen_work' => __('Stolen or plagiarized work', 'default')];
                                    foreach ($hw_report_reasons as $reason_key => $reason_label) :
                                        ?>
                                        <option value="<?php echo esc_attr($reason_key); ?>"<?php selected($reason_key, 'stolen_work'); ?>>
                                            <?php echo esc_html($reason_label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="hw-trust-report-panel__field" data-hw-trust-evidence-wrap>
                                <span><?php esc_html_e('Evidence URL', 'default'); ?></span>
                                <input type="url" name="evidence_url" data-hw-trust-evidence-url placeholder="https://" />
                                <small class="hw-trust-report-panel__hint" data-hw-trust-evidence-hint>
                                    <?php esc_html_e('Link to the original work (required for stolen-work reports).', 'default'); ?>
                                </small>
                            </label>
                            <label class="hw-trust-report-panel__field">
                                <span data-hw-trust-notes-label><?php esc_html_e('Notes (optional)', 'default'); ?></span>
                                <textarea class="hw-autogrow" name="notes" rows="3" maxlength="2000" data-hw-trust-notes></textarea>
                            </label>
                            <button type="submit" class="hw-trust-report__submit"><?php esc_html_e('Submit report', 'default'); ?></button>
                            <p class="hw-trust-report-panel__msg" data-hw-trust-report-msg hidden></p>
                        </form>
                    </details>
                <?php if ($is_reader) : ?>
                    <div class="hw-reader-status" data-hw-reader-status>

                        <button
                            class="hw-story-link hw-status-btn"
                            type="button"
                            data-hw-action="toggle-status-menu"
                        >
                            <span data-hw-status-label data-status="<?php echo esc_attr($hw_hero_status_set ? $reader_status : 'none'); ?>"><?php echo esc_html($hw_hero_status_set ? hw_hero_status_label($reader_status) : '+ ' . hw_hero_status_label('want_to_read')); ?></span>

                            <span class="hw-status-arrow">&#x2304;</span>
                        </button>

                        <div class="hw-status-menu">

                            <button type="button" data-hw-action="set-reader-status" data-status="want_to_read">
                                Want to Read
                            </button>

                            <button type="button" data-hw-action="set-reader-status" data-status="currently_reading">
                                Currently Reading
                            </button>

                            <button type="button" data-hw-action="set-reader-status" data-status="on_hold">
                                On Hold
                            </button>

                            <button type="button" data-hw-action="set-reader-status" data-status="dropped">
                                Dropped
                            </button>

                            <button type="button" data-hw-action="set-reader-status" data-status="completed">
                                Completed
                            </button>

                            <button type="button" data-hw-action="set-reader-status" data-status="none">
                                Clear Status
                            </button>

                        </div>

                    </div>
                <?php else : ?>
                    <button
                        class="hw-story-link hw-story-follow<?php echo $is_following ? ' is-active' : ''; ?>"
                        type="button"
                        data-hw-action="toggle-interaction"
                        data-type="follow"
                        aria-pressed="<?php echo $is_following ? 'true' : 'false'; ?>"
                    >
                        <span class="hw-action-label"><?php echo $is_following ? 'Following' : 'Follow'; ?></span>
                    </button>
                <?php endif; ?>
                <?php
                $hw_support_html = function_exists('hw_story_support_link_html')
                    ? hw_story_support_link_html((int) $story_id, 'hw-story-link hw-support-link')
                    : '';
                if ($hw_support_html !== '') {
                    echo $hw_support_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper
                }
                ?>
            </div>
        </div>
    </header>

    <section class="hw-story-support" aria-label="<?php echo esc_attr__('Support this story', 'default'); ?>">
        <?php
        $hw_story_author_id = (int) get_post_field('post_author', (int) $story_id);
        if ($hw_story_author_id > 0 && function_exists('hw_render_author_membership_widget')) {
            echo hw_render_author_membership_widget($hw_story_author_id, (int) $story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper
        }
        if (function_exists('hw_render_story_arc_card')) {
            echo hw_render_story_arc_card((int) $story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper
        }
        if (function_exists('hw_author_cosmetic_story_shelf_html')) {
            echo hw_author_cosmetic_story_shelf_html((int) $story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper
        }
        ?>
        <?php
        $hw_boost_html = function_exists('hw_ad_campaign_boost_panel_html')
            ? hw_ad_campaign_boost_panel_html((int) $story_id)
            : '';
        if ($hw_boost_html !== '') :
            ?>
            <div class="hw-story-support__card">
                <button type="button" class="hw-story-support__open" data-hw-action="open-boost-modal">
                    <span class="hw-story-support__mark" aria-hidden="true"><?php echo hw_story_clay_icon('rise'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                    <span class="hw-story-support__copy">
                        <span class="hw-action-label"><?php esc_html_e('Boost', 'default'); ?></span>
                        <span class="hw-story-support__blurb"><?php esc_html_e("Boost this story's visibility with Embers.", 'default'); ?></span>
                    </span>
                    <span class="hw-story-support__cta"><?php esc_html_e('Contribute', 'default'); ?></span>
                </button>
            </div>
            <?php echo $hw_boost_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper ?>
        <?php endif; ?>
        <div class="hw-story-support__card">
            <button type="button" class="hw-story-support__open" data-hw-action="open-tip-modal">
                <span class="hw-story-support__mark" aria-hidden="true"><?php echo hw_story_clay_icon('heart'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                <span class="hw-story-support__copy">
                    <span class="hw-action-label"><?php esc_html_e('Tip', 'default'); ?></span>
                    <span class="hw-story-support__blurb"><?php esc_html_e('Send Embers directly to the author.', 'default'); ?></span>
                </span>
                <span class="hw-story-support__cta"><?php esc_html_e('Send tip', 'default'); ?></span>
            </button>
        </div>
        <?php
        $hw_tip_logged_in = is_user_logged_in();
        $hw_tip_balance = ($hw_tip_logged_in && function_exists('hw_embers_balance')) ? (int) hw_embers_balance(get_current_user_id()) : 0;
        $hw_tip_presets = [25, 50, 100, 250, 500];
        $hw_tip_default = 50;
        $hw_tip_recipient = $author_name !== '' ? $author_name : __('the author', 'default');
        ?>
        <div class="hw-review-modal hw-story-tip hw-story-ember-modal" data-hw-tip-modal data-hw-story-tip aria-hidden="true">
            <div class="hw-review-modal-backdrop" data-hw-action="close-tip-modal"></div>
            <div class="hw-review-modal-panel hw-story-ember-modal__panel" role="dialog" aria-modal="true" aria-labelledby="hw-story-tip-title">
                <div class="hw-review-modal-head hw-story-ember-modal__head">
                    <div class="hw-story-ember-modal__title-wrap">
                        <h2 id="hw-story-tip-title"><?php esc_html_e('Tip', 'default'); ?></h2>
                        <?php if ($hw_tip_logged_in) : ?>
                            <span class="hw-story-ember-modal__bal" data-hw-tip-balance>
                                <?php echo esc_html(sprintf(__('%s Embers', 'default'), number_format_i18n($hw_tip_balance))); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <button type="button" data-hw-action="close-tip-modal" aria-label="<?php esc_attr_e('Close', 'default'); ?>"><?php echo function_exists('hw_story_hero_safe_icon') ? hw_story_hero_safe_icon('close') : '×'; ?></button>
                </div>
                <div class="hw-story-tip__panel hw-story-ember-modal__body">
                    <p class="hw-story-tip__lead hw-story-ember-modal__lead">
                        <?php echo esc_html(sprintf(__('Send Embers directly to %1$s to support their writing. %2$d%% goes straight to the author.', 'default'), $hw_tip_recipient, $tip_author_pct)); ?>
                    </p>
                    <div class="hw-story-ember-modal__tray">
                        <div class="hw-story-ember-modal__stat">
                            <span><?php esc_html_e('Recipient', 'default'); ?></span>
                            <strong><?php echo esc_html($hw_tip_recipient); ?></strong>
                        </div>
                        <div class="hw-story-ember-modal__stat">
                            <span><?php esc_html_e('Author share', 'default'); ?></span>
                            <strong><?php echo esc_html(sprintf('%d%%', $tip_author_pct)); ?></strong>
                        </div>
                    </div>
                    <?php if ($hw_tip_logged_in) : ?>
                        <form class="hw-story-tip__form hw-story-ember-modal__form" data-hw-story-tip-form data-story-id="<?php echo esc_attr((string) $story_id); ?>" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>">
                            <div class="hw-story-ember-modal__presets" role="group" aria-label="<?php esc_attr_e('Quick Ember amounts', 'default'); ?>">
                                <?php foreach ($hw_tip_presets as $hw_tip_preset) : ?>
                                    <button type="button" class="hw-story-ember-modal__preset<?php echo $hw_tip_preset === $hw_tip_default ? ' is-selected' : ''; ?>" data-hw-ember-preset="<?php echo esc_attr((string) $hw_tip_preset); ?>"><?php echo esc_html(number_format_i18n($hw_tip_preset)); ?></button>
                                <?php endforeach; ?>
                            </div>
                            <label class="hw-story-ember-modal__field">
                                <span class="hw-story-ember-modal__field-top">
                                    <span><?php esc_html_e('Embers', 'default'); ?></span>
                                    <em class="hw-story-ember-modal__usd" data-hw-ember-usd><?php echo esc_html(sprintf('≈ $%s', number_format($hw_tip_default / 100, 2))); ?></em>
                                </span>
                                <span class="hw-story-ember-modal__input-wrap">
                                    <input type="number" name="amount" min="1" step="1" value="<?php echo esc_attr((string) $hw_tip_default); ?>" required>
                                    <span class="hw-story-ember-modal__unit" aria-hidden="true"><?php esc_html_e('EMB', 'default'); ?></span>
                                </span>
                            </label>
                            <label class="hw-story-ember-modal__field">
                                <span class="hw-story-ember-modal__field-top">
                                    <span><?php esc_html_e('Note (optional)', 'default'); ?></span>
                                </span>
                                <textarea name="note" rows="2" maxlength="280" placeholder="<?php esc_attr_e('Add a short note for the author…', 'default'); ?>"></textarea>
                            </label>
                            <div class="hw-story-ember-modal__actions">
                                <button type="submit" class="cbtn pri hw-story-ember-modal__submit"><?php esc_html_e('Send Embers', 'default'); ?></button>
                                <a class="hw-story-ember-modal__wallet" href="<?php echo esc_url(home_url('/wallet/#buy')); ?>"><?php esc_html_e('Buy Embers', 'default'); ?></a>
                            </div>
                            <p class="hw-story-tip__msg hw-story-ember-modal__msg" data-hw-story-tip-msg hidden></p>
                        </form>
                    <?php else : ?>
                        <div class="hw-story-ember-modal__actions">
                            <a class="hw-story-ember-modal__submit" href="<?php echo esc_url(wp_login_url(is_string($story_permalink) ? $story_permalink : home_url('/'))); ?>"><?php esc_html_e('Log in to tip', 'default'); ?></a>
                            <a class="hw-story-ember-modal__wallet" href="<?php echo esc_url(home_url('/wallet/#buy')); ?>"><?php esc_html_e('Buy Embers', 'default'); ?></a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <?php if ($has_cover) : ?>
    <div class="hw-cover-modal" data-hw-cover-modal aria-hidden="true">
        <div class="hw-cover-modal-backdrop" data-hw-action="close-cover-modal"></div>

        <div class="hw-cover-modal-panel">
            <button type="button" class="hw-cover-modal-close" data-hw-action="close-cover-modal" aria-label="<?php esc_attr_e('Close', 'default'); ?>">
                <?php echo hw_story_hero_safe_icon('close'); ?>
            </button>

            <img src="<?php echo esc_url($cover_url); ?>" alt="<?php echo esc_attr($title); ?> cover enlarged" width="<?php echo esc_attr((string) $cover_w); ?>" height="<?php echo esc_attr((string) $cover_h); ?>" loading="lazy" decoding="async">
        </div>
    </div>
    <?php endif; ?>

    <?php $hw_has_lore_map = function_exists('hw_story_has_reader_atlas') && hw_story_has_reader_atlas((int) $story_id); ?>
    <div class="hw-story-stage lib-slab">
    <nav class="hw-tabs" data-hw-tabs role="tablist" aria-label="<?php echo esc_attr__('Story sections', 'default'); ?>">
        <button class="is-active" type="button" role="tab" aria-selected="true" data-tab="overview"><?php esc_html_e('About', 'default'); ?></button>
        <button type="button" role="tab" aria-selected="false" data-tab="chapters"><?php esc_html_e('Contents', 'default'); ?></button>
        <button type="button" role="tab" aria-selected="false" data-tab="reviews"><?php esc_html_e('Reviews', 'default'); ?></button>
        <button type="button" role="tab" aria-selected="false" data-tab="stats"><?php esc_html_e('Stats', 'default'); ?></button>
        <?php if (function_exists('hw_story_art_tab_enabled') ? hw_story_art_tab_enabled() : apply_filters('hw_story_art_tab_enabled', true)) : ?>
        <button type="button" role="tab" aria-selected="false" data-tab="art"><?php esc_html_e('Art', 'default'); ?></button>
        <?php endif; ?>
        <?php if ($hw_has_lore_map) : ?>
        <button type="button" role="tab" aria-selected="false" data-tab="lore"><?php esc_html_e('Lore', 'default'); ?></button>
        <?php endif; ?>
        <button type="button" role="tab" aria-selected="false" data-tab="community"><?php esc_html_e('Community', 'default'); ?></button>
    </nav>

    <div class="hw-tab-panels">

        <!-- CONTENTS -->
        <?php $hw_next_sched = hw_story_next_scheduled_chapter_info((int) $story_id); ?>
        <section class="hw-tab-panel" data-panel="chapters">
            <div class="hw-story-contents">
                <div class="hw-story-contents__head">
                    <div class="hw-story-contents__title-row">
                        <h2 class="hw-story-panel__title"><?php esc_html_e('Contents', 'default'); ?></h2>
                        <?php if (function_exists('hw_story_toc_stub_badge_html')) { echo hw_story_toc_stub_badge_html((int) $story_id, 0); /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ } ?>
                        <?php if ($hw_next_sched) : ?>
                            <span
                                class="hw-story-contents__sched"
                                data-hw-release-ts="<?php echo esc_attr((string) $hw_next_sched['timestamp_gmt']); ?>"
                            >
                                <?php
                                echo esc_html(sprintf(
                                    /* translators: 1: short date, 2: relative countdown */
                                    __('Next chapter · %1$s (in %2$s)', 'default'),
                                    $hw_next_sched['date_label'],
                                    $hw_next_sched['countdown_label']
                                ));
                                ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="hw-chapter-tools">
                        <label class="hw-story-search md-well">
                            <?php echo hw_story_clay_icon('search'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <input
                                type="search"
                                placeholder="<?php echo esc_attr__('Search chapters', 'default'); ?>"
                                aria-label="<?php echo esc_attr__('Search chapters', 'default'); ?>"
                                data-hw-chapter-search
                            >
                        </label>

                        <div class="hw-sort-dropdown" data-hw-sort-dropdown>
                            <button type="button" class="hw-sort-button" data-hw-action="toggle-sort-menu" aria-label="<?php echo esc_attr__('Sort chapters', 'default'); ?>">
                                <?php echo hw_story_hero_safe_icon('sort'); ?>
                            </button>

                            <div class="hw-sort-menu" data-hw-sort-menu>
                                <button type="button" class="is-active" data-hw-action="set-chapter-sort" data-sort="asc">Oldest First</button>
                                <button type="button" data-hw-action="set-chapter-sort" data-sort="desc">Newest First</button>
                                <button type="button" data-hw-action="set-chapter-sort" data-sort="chapter-asc">Chapter 1 &rarr; Last</button>
                                <button type="button" data-hw-action="set-chapter-sort" data-sort="chapter-desc">Chapter Last &rarr; 1</button>
                                <button type="button" data-hw-action="set-chapter-sort" data-sort="title">Title A&ndash;Z</button>
                                <button type="button" data-hw-action="set-chapter-sort" data-sort="likes">Most Liked</button>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (!empty($chapter_rows)) : ?>
                    <?php
                    $render_chapter = function ($row) use ($liked_chapter_ids, $read_state_by_id) {
                        $state = $read_state_by_id[(int) $row['id']] ?? ($row['read_state'] ?? 'unread');
                        $liked = !empty($liked_chapter_ids[(int) $row['id']]);
                        ?>
                        <article
                            class="hw-chapter-item"
                            data-title="<?php echo esc_attr($row['title_search']); ?>"
                            data-date="<?php echo esc_attr($row['date_u']); ?>"
                            data-likes="<?php echo esc_attr($row['likes']); ?>"
                            data-number="<?php echo esc_attr($row['number']); ?>"
                            <?php echo $row['is_last_read'] ? 'data-last-read="1"' : ''; ?>
                        >
                            <a class="hw-chapter-main" href="<?php echo esc_url($row['url']); ?>">
                                <span class="hw-chapter-number"><?php echo esc_html(sprintf('%02d', (int) $row['number'])); ?></span>
                                <strong class="hw-chapter-title"><?php echo esc_html($row['title']); ?></strong>
                                <?php if ($row['is_new']) : ?><span class="hw-chapter-badge hw-chapter-badge-new">New</span><?php endif; ?>
                                <?php if ($state !== 'unread') : ?>
                                    <span class="hw-chapter-read-state hw-chapter-read-state-<?php echo esc_attr($state); ?>"><?php echo $state === 'last_read' ? esc_html__('Last read', 'default') : esc_html__('Read', 'default'); ?></span>
                                <?php endif; ?>
                            </a>
                            <span class="hw-chapter-date"><?php echo esc_html(wp_date('j M Y', (int) $row['date_u'])); ?></span>
                            <span class="hw-chapter-time"><?php echo esc_html(hw_format_minutes_label($row['minutes'])); ?></span>
                            <button
                                type="button"
                                class="hw-chapter-heart-count<?php echo $liked ? ' is-active' : ''; ?>"
                                data-hw-action="toggle-chapter-like"
                                data-chapter-id="<?php echo esc_attr($row['id']); ?>"
                                title="<?php echo esc_attr__('Like this chapter', 'default'); ?>"
                                aria-label="<?php echo esc_attr(sprintf(__('%s chapter likes', 'default'), (string) $row['likes'])); ?>"
                            >
                                <?php echo hw_story_clay_icon('heart'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <span data-hw-chapter-like-count="<?php echo esc_attr($row['id']); ?>"><?php echo esc_html($row['likes']); ?></span>
                            </button>
                        </article>
                    <?php };
                    ?>

                    <?php if ($has_volume_groups) : ?>
                        <div class="hw-toc-volumes" data-hw-toc-volumes>
                            <div class="hw-chapter-list hw-chapter-list-volumes md-well" data-hw-chapter-list data-volume-grouped="1" data-arc-grouped="<?php echo $has_arc_groups ? '1' : '0'; ?>">
                                <?php foreach ($volumes as $volume) : ?>
                                    <?php
                                    $volume_rows_count = hw_story_clay_volume_chapter_count($volume);
                                    if ($volume_rows_count <= 0) {
                                        continue;
                                    }
                                    $vn = (int) ($volume['number'] ?? 0);
                                    ?>
                                    <section class="hw-volume-group" data-hw-volume-group data-hw-toc-volume-slug="<?php echo esc_attr((string) (int) $volume['id']); ?>">
                                        <h3 class="hw-volume-head">
                                            <?php if ($vn > 0) : ?><span class="hw-volume-part"><?php echo esc_html(sprintf(__('Part %s', 'default'), hw_story_clay_roman($vn))); ?></span><?php endif; ?>
                                            <strong><?php echo esc_html(hw_story_volume_public_name((string) ($volume['title'] ?? ''), $vn > 0 ? $vn : 1)); ?></strong>
                                            <?php if (function_exists('hw_story_toc_stub_badge_html')) { echo hw_story_toc_stub_badge_html((int) $story_id, $vn > 0 ? $vn : (int) ($volume['id'] ?? 1)); /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ } ?>
                                        </h3>
                                        <?php if (!empty($volume['description'])) : ?>
                                            <p class="hw-volume-description"><?php echo esc_html($volume['description']); ?></p>
                                        <?php endif; ?>
                                        <div class="hw-volume-chapter-list" data-hw-volume-chapter-list>
                                            <?php if ($has_arc_groups) : ?>
                                                <?php foreach ($volume['arcs'] ?? [] as $arc) :
                                                    $arc_rows = $arc['chapters'] ?? [];
                                                    if (empty($arc_rows)) {
                                                        continue;
                                                    }
                                                    ?>
                                                    <div class="hw-arc-group" data-hw-arc-group data-hw-toc-arc-slug="<?php echo esc_attr((string) (int) $arc['id']); ?>">
                                                        <h4 class="hw-arc-head"><?php echo esc_html((string) $arc['title']); ?></h4>
                                                        <?php if (!empty($arc['description'])) : ?>
                                                            <p class="hw-arc-description"><?php echo esc_html($arc['description']); ?></p>
                                                        <?php endif; ?>
                                                        <div class="hw-arc-chapter-list" data-hw-arc-chapter-list>
                                                            <?php foreach ($arc_rows as $row) { $render_chapter($row); } ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                                <?php if (!empty($volume['volume_only'])) : ?>
                                                    <div class="hw-arc-group hw-arc-group--interlude" data-hw-arc-group data-hw-toc-arc-slug="interlude-<?php echo esc_attr((string) (int) $volume['id']); ?>">
                                                        <h4 class="hw-arc-head"><?php esc_html_e('Interludes', 'default'); ?></h4>
                                                        <div class="hw-arc-chapter-list" data-hw-arc-chapter-list>
                                                            <?php foreach ($volume['volume_only'] as $row) { $render_chapter($row); } ?>
                                                        </div>
                                                    </div>
                                                <?php endif; ?>
                                            <?php else : ?>
                                                <?php foreach ($volume['volume_only'] as $row) { $render_chapter($row); } ?>
                                            <?php endif; ?>
                                        </div>
                                    </section>
                                <?php endforeach; ?>

                                <?php if (!empty($ungrouped)) : ?>
                                    <section class="hw-volume-group hw-volume-group-ungrouped" data-hw-volume-group data-hw-toc-volume-slug="ungrouped">
                                        <h3 class="hw-volume-head"><strong><?php esc_html_e('Standalone chapters', 'default'); ?></strong></h3>
                                        <div class="hw-volume-chapter-list" data-hw-volume-chapter-list>
                                            <?php foreach ($ungrouped as $row) { $render_chapter($row); } ?>
                                        </div>
                                    </section>
                                <?php endif; ?>
                            </div>
                            <nav class="hw-story-pager" data-hw-chapter-pager data-page-size="20" aria-label="<?php echo esc_attr__('Chapter pages', 'default'); ?>" hidden></nav>
                        </div>
                    <?php else : ?>
                        <div class="hw-toc-volumes" data-hw-toc-volumes>
                            <div class="hw-chapter-list md-well" data-hw-chapter-list>
                                <?php foreach ($chapter_rows as $row) { $render_chapter($row); } ?>
                            </div>
                            <nav class="hw-story-pager" data-hw-chapter-pager data-page-size="20" aria-label="<?php echo esc_attr__('Chapter pages', 'default'); ?>" hidden></nav>
                        </div>
                    <?php endif; ?>
                <?php else : ?>
                    <p class="hw-empty"><?php esc_html_e('No chapters have been published yet.', 'default'); ?></p>
                <?php endif; ?>
            </div>
        </section>

        <?php
        if (function_exists('hw_story_hero_render_secondary_tabs_and_script')) {
            hw_story_hero_render_secondary_tabs_and_script((int) $story_id, $clay_m, (bool) $hw_has_lore_map, (int) $chapter_count);
        }
        if (function_exists('hw_creator_ui_follow_digest_popup')) {
            echo hw_creator_ui_follow_digest_popup((int) $story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        ?>

<?php
    return ob_get_clean();
}
}


require_once __DIR__ . '/HearthWriteStoryHeroParts.php';
