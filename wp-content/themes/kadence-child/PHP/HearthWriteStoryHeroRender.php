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

/* ============================================================
   SHORTCODE START
============================================================ */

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

    $cover_url = get_the_post_thumbnail_url($story_id, 'large');
    if (!$cover_url) {
        $legacy = 'https://via.placeholder.com/520x780?text=Hearthwrite';
        $cover_url = function_exists('hw_room_nocover_url')
            ? hw_room_nocover_url((int) $story_id, 'hero', 'story', $legacy)
            : $legacy;
    }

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

    $chapters = hw_hero_get_chapters($story_id);
    $chapter_count = (int) $chapters->found_posts;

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
    $achievement_badges = hw_hero_build_achievements($story_id);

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

    $chapter_rows = [];
    $volumes = [];
    $ungrouped = [];
    $has_volume_groups = false;
    $has_arc_groups = false;
    $toc_total_chapters = 0;
    $read_state_by_id = [];
    if ($chapters->have_posts()) {
        $chapter_rows = [];
        $chapter_number = 1;
        while ($chapters->have_posts()):
            $chapters->the_post();

            $chapter_id = get_the_ID();
            $chapter_title = get_the_title();
            $chapter_likes = (int) get_post_meta($chapter_id, 'hw_chapter_like_count', true);
            $chapter_words = function_exists('hw_chapter_word_count')
                ? hw_chapter_word_count($chapter_id)
                : str_word_count(wp_strip_all_tags((string) get_post_field('post_content', $chapter_id)));
            $chapter_minutes = max(1, (int) ceil($chapter_words / 225));
            $chapter_rows[] = [
                'id' => $chapter_id,
                'number' => $chapter_number,
                'title' => $chapter_title,
                'title_search' => strtolower($chapter_title),
                'date_u' => (int) get_the_date('U'),
                'date_human' => get_the_date(),
                'likes' => $chapter_likes,
                'url' => get_permalink(),
                'is_new' => (time() - (int) get_the_time('U', $chapter_id)) <= WEEK_IN_SECONDS,
                'is_last_read' => $last_read_chapter_id > 0 && $last_read_chapter_id === $chapter_id,
                'minutes' => $chapter_minutes,
                'volume_id' => function_exists('hw_story_chapter_volume_id') ? hw_story_chapter_volume_id($chapter_id) : hw_hero_get_chapter_volume_id($chapter_id),
                'arc_id' => function_exists('hw_story_chapter_arc_id') ? hw_story_chapter_arc_id($chapter_id) : 0,
            ];
            $chapter_number++;
        endwhile;
        wp_reset_postdata();

        $structure = function_exists('hw_story_structure_for_story')
            ? hw_story_structure_for_story($story_id, $chapter_rows, 'publish')
            : ['volumes' => [], 'ungrouped' => $chapter_rows, 'has_volumes' => false, 'has_arcs' => false];
        $volumes = $structure['volumes'];
        $ungrouped = $structure['ungrouped'];
        $hw_story_volume_chapter_count = static function ($volume) {
            $count = count($volume['volume_only'] ?? []);
            foreach ($volume['arcs'] ?? [] as $arc) {
                $count += count($arc['chapters'] ?? []);
            }
            return $count;
        };
        $has_volume_groups = false;
        foreach ($volumes as $volume) {
            if ($hw_story_volume_chapter_count($volume) > 0) {
                $has_volume_groups = true;
                break;
            }
        }
        $has_arc_groups = !empty($structure['has_arcs']);

        $reader_key_for_progress = function_exists('hw_tracking_reader_key')
            ? hw_tracking_reader_key()
            : hw_hero_get_reader_key_safe();
        $opened_chapter_ids = function_exists('hw_get_reader_opened_chapter_ids')
            ? hw_get_reader_opened_chapter_ids($story_id, $reader_key_for_progress)
            : [];
        $completed_chapter_ids = function_exists('hw_get_reader_completed_chapter_ids')
            ? hw_get_reader_completed_chapter_ids($story_id, $reader_key_for_progress)
            : [];
        $read_chapter_lookup = array_fill_keys(
            array_map('absint', array_merge($opened_chapter_ids, $completed_chapter_ids)),
            true
        );
        foreach ($chapter_rows as &$row) {
            $chapter_id_for_state = (int) ($row['id'] ?? 0);
            if (!empty($row['is_last_read'])) {
                $row['read_state'] = 'last_read';
            } elseif (!empty($read_chapter_lookup[$chapter_id_for_state])) {
                $row['read_state'] = 'read';
            } else {
                $row['read_state'] = 'unread';
            }
        }
        unset($row);
        $read_state_by_id = array_column($chapter_rows, 'read_state', 'id');

        $toc_total_chapters = count($chapter_rows);
    }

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

    $genre_chips = '';
    $genre_objects = get_the_terms($story_id, 'genre');
    if (!empty($genre_objects) && !is_wp_error($genre_objects)) {
        foreach ($genre_objects as $genre_object) {
            $genre_chips .= '<a class="md-chip ember hw-story-genre" href="' . esc_url(get_term_link($genre_object)) . '">' . esc_html($genre_object->name) . '</a>';
        }
    }
    $story_type_label = get_post_meta($story_id, 'hw_story_is_short_story', true) ? __('Short story', 'default') : __('Novel', 'default');
    $status_line = $story_status_label !== '' ? $story_status_label . ' · ' . $story_type_label : $story_type_label;

    $badge_icons = ['Hidden Gem' => 'diamond', 'Rising Flame' => 'fire', 'Binge Worthy' => 'book', 'Reader Magnet' => 'top-fans', 'Crowd Favorite' => 'star', 'Fresh Momentum' => 'fire'];
    $badges_shown = array_slice($achievement_badges, 0, 4);
    $badges_extra = max(0, count($achievement_badges) - count($badges_shown));

    $tip_bps = function_exists('hw_monetization_fee_bps_tips') ? (int) hw_monetization_fee_bps_tips() : 2000;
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
        <div class="hw-story-hero__cover md-well">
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
                >
            </button>
            <?php echo hw_story_clay_capstats_html($rating_weighted, (int) $clay_m['total_views'], $chapter_count, 'hw-story-capstats hw-story-hero__stats'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>

        <div class="hw-story-hero__main">
            <h1 class="hw-story-title"><?php echo esc_html($title); ?></h1>

            <p class="hw-story-author"><a href="<?php echo esc_url($author_url); ?>"><?php echo esc_html($author_name); ?></a></p>

            <div class="hw-story-hero__meta">
                <?php echo $genre_chips; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <span class="hw-story-status-pill"><?php echo esc_html($status_line); ?></span>
            </div>

            <?php if (!empty($badges_shown)) : ?>
                <ul class="hw-story-badges" aria-label="<?php echo esc_attr__('Story badges', 'default'); ?>">
                    <?php foreach ($badges_shown as $badge) : ?>
                        <li class="hw-story-badge" title="<?php echo esc_attr($badge['title'] . ' — ' . $badge['subtitle']); ?>">
                            <span class="hw-story-badge__icon" aria-hidden="true"><?php echo hw_story_hero_safe_icon($badge_icons[$badge['title']] ?? 'trophy'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <span class="screen-reader-text"><?php echo esc_html($badge['title']); ?></span>
                        </li>
                    <?php endforeach; ?>
                    <?php if ($badges_extra > 0) : ?>
                        <li class="md-chip hw-story-badges__more">+<?php echo esc_html((string) $badges_extra); ?></li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>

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
                            <span data-hw-status-label data-status="<?php echo esc_attr($reader_status ? $reader_status : 'none'); ?>"><?php echo esc_html($reader_status ? hw_hero_status_label($reader_status) : '+ ' . hw_hero_status_label('want_to_read')); ?></span>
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

            <div class="hw-story-hero__links hw-action-row" aria-label="<?php echo esc_attr__('Story actions', 'default'); ?>">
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
                            <span data-hw-status-label data-status="<?php echo esc_attr($reader_status ? $reader_status : 'none'); ?>"><?php echo esc_html($reader_status ? hw_hero_status_label($reader_status) : __('Set status', 'default')); ?></span>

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
                if (function_exists('hw_ad_campaign_boost_panel_html')) {
                    echo hw_ad_campaign_boost_panel_html((int) $story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper
                }
                ?>
                <details class="hw-story-tip" data-hw-story-tip>
                    <summary class="hw-story-link"><?php esc_html_e('Tip', 'default'); ?></summary>
                    <div class="hw-story-tip__panel">
                        <p class="hw-story-tip__lead"><?php echo esc_html(sprintf(__('Tip %1$s · %2$d%% goes to the author', 'default'), $author_name !== '' ? $author_name : __('the author', 'default'), $tip_author_pct)); ?></p>
                        <?php if (is_user_logged_in()) : ?>
                            <form class="hw-story-tip__form" data-hw-story-tip-form data-story-id="<?php echo esc_attr((string) $story_id); ?>" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>">
                                <label><span><?php esc_html_e('Embers', 'default'); ?></span><input type="number" name="amount" min="1" step="1" value="25" required></label>
                                <label><span><?php esc_html_e('Note (optional)', 'default'); ?></span><textarea name="note" rows="2" maxlength="280"></textarea></label>
                                <button type="submit" class="cbtn pri"><?php esc_html_e('Send Embers', 'default'); ?></button>
                                <p class="hw-story-tip__msg" data-hw-story-tip-msg hidden></p>
                            </form>
                        <?php else : ?>
                            <p class="hw-story-tip__hint"><a href="<?php echo esc_url(wp_login_url(is_string($story_permalink) ? $story_permalink : home_url('/'))); ?>"><?php esc_html_e('Log in to send Embers.', 'default'); ?></a></p>
                        <?php endif; ?>
                        <p class="hw-story-tip__hint"><a href="<?php echo esc_url(home_url('/wallet/')); ?>"><?php esc_html_e('Buy Embers', 'default'); ?></a></p>
                    </div>
                </details>
            </div>
        </div>
    </header>

    <div class="hw-cover-modal" data-hw-cover-modal aria-hidden="true">
        <div class="hw-cover-modal-backdrop" data-hw-action="close-cover-modal"></div>

        <div class="hw-cover-modal-panel">
            <button type="button" class="hw-cover-modal-close" data-hw-action="close-cover-modal" aria-label="<?php esc_attr_e('Close', 'default'); ?>">
                <?php echo hw_story_hero_safe_icon('close'); ?>
            </button>

            <img src="<?php echo esc_url($cover_url); ?>" alt="<?php echo esc_attr($title); ?> cover enlarged">
        </div>
    </div>

    <div class="hw-story-stage lib-slab">
    <nav class="hw-tabs" data-hw-tabs role="tablist" aria-label="<?php echo esc_attr__('Story sections', 'default'); ?>">
        <button class="is-active" type="button" role="tab" data-tab="chapters"><?php esc_html_e('Contents', 'default'); ?></button>
        <button type="button" role="tab" data-tab="reviews"><?php esc_html_e('Reviews', 'default'); ?></button>
        <button type="button" role="tab" data-tab="overview"><?php esc_html_e('About', 'default'); ?></button>
        <button type="button" role="tab" data-tab="stats"><?php esc_html_e('Stats', 'default'); ?></button>
        <?php if (function_exists('hw_story_art_tab_enabled') ? hw_story_art_tab_enabled() : apply_filters('hw_story_art_tab_enabled', true)) : ?>
        <button type="button" role="tab" data-tab="art"><?php esc_html_e('Art', 'default'); ?></button>
        <?php endif; ?>
        <button type="button" role="tab" data-tab="community"><?php esc_html_e('Community', 'default'); ?></button>
    </nav>

    <div class="hw-tab-panels">

        <!-- CONTENTS -->
        <section class="hw-tab-panel is-active" data-panel="chapters">
            <div class="hw-story-contents">
                <div class="hw-story-contents__head">
                    <h2 class="hw-story-panel__title"><?php esc_html_e('Contents', 'default'); ?></h2>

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
                                    $volume_rows_count = $hw_story_volume_chapter_count($volume);
                                    if ($volume_rows_count <= 0) {
                                        continue;
                                    }
                                    $vn = (int) ($volume['number'] ?? 0);
                                    ?>
                                    <section class="hw-volume-group" data-hw-volume-group data-hw-toc-volume-slug="<?php echo esc_attr((string) (int) $volume['id']); ?>">
                                        <h3 class="hw-volume-head">
                                            <?php if ($vn > 0) : ?><span class="hw-volume-part"><?php echo esc_html(sprintf(__('Part %s', 'default'), hw_story_clay_roman($vn))); ?></span><?php endif; ?>
                                            <strong><?php echo esc_html(hw_story_volume_public_name((string) ($volume['title'] ?? ''), $vn > 0 ? $vn : 1)); ?></strong>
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

        <!-- REVIEWS -->
        <section class="hw-tab-panel" data-panel="reviews">
            <?php echo hw_story_clay_reviews_panel($story_id, $clay_m); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </section>

        <!-- ABOUT -->
        <section class="hw-tab-panel" data-panel="overview">
            <?php echo hw_story_clay_about_panel($story_id, $clay_m); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </section>

        <!-- STATS -->
        <section class="hw-tab-panel" data-panel="stats">
            <?php echo hw_story_clay_stats_panel($story_id, $clay_m); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </section>

        <!-- ART -->
        <?php if (function_exists('hw_story_art_tab_enabled') ? hw_story_art_tab_enabled() : apply_filters('hw_story_art_tab_enabled', true)) : ?>
        <section class="hw-tab-panel" data-panel="art">
            <?php
            if (function_exists('hw_story_art_render_tab')) {
                echo hw_story_art_render_tab((int) $story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
            ?>
        </section>
        <?php endif; ?>

        <!-- COMMUNITY -->
        <section class="hw-tab-panel" data-panel="community">

            <div class="hw-community-host">
                <?php
                if (function_exists('hw_community_load_php_render')) {
                    hw_community_load_php_render();
                }
                if (function_exists('hw_community_render_topics_panel')) {
                    echo hw_community_render_topics_panel('story', (int) $story_id, ['compact' => true]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                } else {
                    echo '<h2 class="hw-story-panel__title">' . esc_html__('Community', 'default') . '</h2>';
                    echo '<p class="hw-empty">' . esc_html__('Community discussion will appear here.', 'default') . '</p>';
                }
                ?>
            </div>

        </section>

    </div><!-- .hw-tab-panels -->
    </div><!-- .hw-story-stage -->

    <?php echo hw_story_clay_related_html($story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

</section>

<script id="hw-inline-polish-v2-script">
<?php echo <<<'HWINLINE_POLISH_SCRIPT'
document.addEventListener("DOMContentLoaded",function(){
  const root=document.querySelector("[data-hw-story-root]"); if(!root) return;
  function pulse(el,msg){ if(!el) return; el.classList.remove("hw-action-pulse-inline"); void el.offsetWidth; el.classList.add("hw-action-pulse-inline"); setTimeout(()=>el.classList.remove("hw-action-pulse-inline"),220); if(msg){ const old=el.parentElement&&el.parentElement.querySelector(".hw-inline-feedback"); if(old) old.remove(); const n=document.createElement("span"); n.className="hw-inline-feedback"; n.textContent=msg; el.insertAdjacentElement("afterend",n); setTimeout(()=>n.remove(),1200);} }
  root.addEventListener("click",function(e){
    const btn=e.target.closest("[data-hw-action]"); if(!btn) return;
    const a=btn.dataset.hwAction;
    if(["set-reader-status","toggle-interaction","toggle-chapter-like","vote-review","toggle-custom-list-story"].includes(a)){ setTimeout(()=>pulse(btn),60); }
  });
  const list=root.querySelector(".hw-tab-panel[data-panel='reviews'] .hw-review-list");
  const filter=root.querySelector("[data-hw-review-filter]");
  const sort=root.querySelector("[data-hw-review-sort]");
  function applyReviewControls(){
    if(!list) return;
    const cards=[...list.querySelectorAll(".hw-review-card")];
    const fv=filter?filter.value:"all"; const sv=sort?sort.value:"helpful";
    cards.forEach(c=>{const score=Number(c.dataset.reviewScore||0);const written=c.dataset.reviewWritten==="1"; let vis=true; if(fv==="written") vis=written; if(fv==="positive") vis=score>=4; c.hidden=!vis;});
    const visible=cards.filter(c=>!c.hidden);
    visible.sort((a,b)=>{if(sv==="recent") return Number(b.dataset.reviewDate||0)-Number(a.dataset.reviewDate||0); if(sv==="rating") return Number(b.dataset.reviewScore||0)-Number(a.dataset.reviewScore||0); return Number(b.dataset.reviewHelpful||0)-Number(a.dataset.reviewHelpful||0);});
    visible.forEach(c=>list.appendChild(c));
  }
  if(filter) filter.addEventListener("change",applyReviewControls);
  if(sort) sort.addEventListener("change",applyReviewControls);
  applyReviewControls();
});
HWINLINE_POLISH_SCRIPT;
?>
</script>

<?php
    return ob_get_clean();
}
}
