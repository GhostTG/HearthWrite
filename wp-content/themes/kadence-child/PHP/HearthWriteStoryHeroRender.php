<?php
/**
 * Story hero + chapter layout HTML (lazy).
 *
 * Helpers, word-count catalog, REST registration, and enqueue stay in
 * HearthWriteStoryHeroShortcode.php. Load via hw_story_hero_load_php_render()
 * on singular story/chapter (or the chapter-reader REST callback).
 */

if (!defined('ABSPATH')) {
    exit;
}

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
        $cover_url = 'https://via.placeholder.com/520x780?text=Hearthwrite';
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
    $progress_percent = $chapter_count > 0 ? (int) round(($completed_for_progress / $chapter_count) * 100) : 0;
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

    ob_start();
?>
<section
    class="hw-story-page hw-story-page--quiet-stage"
    data-story-id="<?php echo esc_attr($story_id); ?>"
    data-hw-story-root
>
    <div class="hw-hero hw-hero--dye-void" style="--hw-cover-image:url('<?php echo esc_url($cover_url); ?>');">
        <div class="hw-hero-bg"></div>
        <div class="hw-hero-overlay"></div>

        <div class="hw-hero-inner">

            <aside class="hw-cover-column">

                <button
                    type="button"
                    class="hw-cover-wrap hw-cover-zoom-trigger"
                    data-hw-action="open-cover-modal"
                >
                    <img
                        class="hw-cover"
                        src="<?php echo esc_url($cover_url); ?>"
                        alt="<?php echo esc_attr($title); ?> cover"
                    >
                </button>

            </aside>

            <div class="hw-hero-content">

                <div class="hw-kicker">Hearthwrite Story</div>

                <div class="hw-title-row">
                    <h1 class="hw-story-title">
                        <?php echo esc_html($title); ?>
                    </h1>

                    <div class="hw-title-meta">
                        <span class="hw-story-year">
                            <?php echo esc_html($published_year); ?>
                        </span>

                        <?php if ($story_status_label): ?>
                            <span class="hw-story-status-pill">
                                <?php echo esc_html($story_status_label); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="hw-story-author">
                    by
                    <a href="<?php echo esc_url($author_url); ?>">
                        <?php echo esc_html($author_name); ?>
                    </a>
                </div>

                <div class="hw-tax-row">
                    <?php echo $genre_terms; ?>
                </div>

                <div class="hw-story-summary-wrap">
                    <?php if ($summary_full !== '') : ?>
                        <p class="hw-story-summary<?php echo $summary_is_long ? ' hw-story-summary--clamped' : ''; ?>">
                            <?php echo esc_html($summary_full); ?>
                        </p>

                        <?php if ($summary_is_long) : ?>
                            <button
                                type="button"
                                class="hw-story-summary-more"
                                data-hw-action="open-description-modal"
                            >
                                <?php esc_html_e('Read full description', 'default'); ?>
                            </button>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <div class="hw-action-row">

                    <a
                        class="hw-primary-btn"
                        href="<?php echo esc_url($read_url); ?>"
                    >
                        Continue Reading
                    </a>

                    <div class="hw-action-dock" aria-label="<?php echo esc_attr__('Story actions', 'default'); ?>">

                    <button
                        class="hw-action-btn <?php echo $is_following ? 'is-active' : ''; ?>"
                        type="button"
                        data-hw-action="toggle-interaction"
                        data-type="follow"
                    >
                        <span class="hw-action-icon">
                            <?php echo hw_story_hero_safe_icon('follow'); ?>
                        </span>

                        <span class="hw-action-label">
                            <?php echo $is_following ? 'Following' : 'Follow'; ?>
                        </span>
                    </button>

                    <?php
                    $hw_support_html = function_exists('hw_story_support_link_html')
                        ? hw_story_support_link_html((int) $story_id, 'hw-action-btn hw-support-link')
                        : '';
                    if ($hw_support_html !== '') {
                        echo $hw_support_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper
                    }
                    if (function_exists('hw_ad_campaign_boost_panel_html')) {
                        echo hw_ad_campaign_boost_panel_html((int) $story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper
                    }
                    ?>

                    <details class="hw-trust-report hw-trust-report--action" data-hw-trust-report>
                        <summary class="hw-action-btn">
                            <span class="hw-action-label"><?php esc_html_e('Report', 'default'); ?></span>
                        </summary>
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

                    <div class="hw-list-dropdown" data-hw-custom-lists>

                        <button
                            class="hw-action-btn"
                            type="button"
                            data-hw-action="toggle-custom-list-menu"
                        >
                            <span class="hw-action-icon">
                                <?php echo hw_story_hero_safe_icon('add-to-list'); ?>
                            </span>

                            <span class="hw-action-label">
                                Add to List
                            </span>
                        </button>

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

                    <div class="hw-reader-status" data-hw-reader-status>

                        <button
                            class="hw-status-btn"
                            type="button"
                            data-hw-action="toggle-status-menu"
                        >
                            <span data-hw-status-label data-status="<?php echo esc_attr($reader_status ? $reader_status : 'none'); ?>">
                                <?php echo esc_html(hw_hero_status_label($reader_status)); ?>
                            </span>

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

                    </div>

                </div>

            </div>

            <aside class="hw-hero-side">

                <div class="hw-side-card hw-side-card--hero-rating">

                    <div class="hw-side-rating-stack">
                        <strong class="hw-side-rating-score">
                            <?php echo esc_html(hw_hero_clean_score($rating_weighted)); ?>
                        </strong>

                        <div class="hw-side-rating-stars">
                            <?php echo hw_hero_star_text($rating_weighted); ?>
                        </div>

                        <span class="hw-rating-review-count<?php echo !empty($hw_rating_public['is_low_confidence']) ? ' is-low-confidence' : ''; ?>">
                            <?php
                            echo esc_html(
                                sprintf(
                                    /* translators: %s: formatted rating count */
                                    _n('%s rating', '%s ratings', $rating_count, 'default'),
                                    number_format_i18n($rating_count)
                                )
                            );
                            ?>
                        </span>
                    </div>

                    <div class="hw-side-card-divider" aria-hidden="true"></div>

                    <div class="hw-side-recommend-stack">
                        <strong class="hw-side-recommend-pct">
                            <?php
                            echo esc_html(
                                sprintf(
                                    /* translators: %s: recommend percentage */
                                    __('%s%% recommend', 'default'),
                                    hw_hero_clean_score($recommend_percent, 1)
                                )
                            );
                            ?>
                        </strong>

                        <p class="hw-side-recommend-copy">
                            <?php esc_html_e('Readers who finished would suggest it', 'default'); ?>
                        </p>
                    </div>

                    <button
                        type="button"
                        class="hw-side-card-footnote"
                        data-hw-action="open-rating-modal"
                    >
                        <?php esc_html_e('View full breakdown', 'default'); ?>
                    </button>

                </div>

            </aside>

        </div>
    </div>

    <div class="hw-hero-progress">
        <div class="hw-hero-progress-head">
            <span>Reader Completion</span>
            <strong><?php echo esc_html($progress_percent); ?>%</strong>
        </div>

        <div class="hw-hero-progress-track">
            <span class="hw-hero-progress-fill" style="width: <?php echo esc_attr($progress_percent); ?>%;"></span>
        </div>

        <div class="hw-hero-progress-meta">
            <span>
                <?php echo hw_story_hero_safe_icon('clock'); ?>
                Estimated total: <?php echo esc_html(hw_format_minutes_label($estimated_minutes)); ?>
            </span>

            <span>
                <?php echo hw_story_hero_safe_icon('history'); ?>
                Time left: <?php echo esc_html(hw_format_minutes_label($minutes_left)); ?>
            </span>
        </div>
    </div>

    <div class="hw-story-ledger" aria-label="<?php echo esc_attr__('Story ledger', 'default'); ?>">
        <div>
            <span><?php esc_html_e('Views', 'default'); ?></span>
            <strong><?php echo esc_html($total_views); ?></strong>
        </div>
        <div>
            <span><?php esc_html_e('Followers', 'default'); ?></span>
            <strong><?php echo esc_html($follow_count); ?></strong>
        </div>
        <div class="hw-story-ledger__cell hw-story-ledger__cell--reviews">
            <span><?php esc_html_e('Reviews', 'default'); ?></span>
            <strong><?php echo esc_html(number_format_i18n($rating_count)); ?></strong>
        </div>
        <div>
            <span><?php esc_html_e('Chapters', 'default'); ?></span>
            <strong><?php echo esc_html(number_format_i18n($chapter_count)); ?></strong>
        </div>
        <div>
            <span><?php esc_html_e('Words', 'default'); ?></span>
            <strong><?php echo esc_html(number_format_i18n($story_words_for_time)); ?></strong>
        </div>
        <div>
            <span><?php esc_html_e('Avg / ch', 'default'); ?></span>
            <strong><?php echo esc_html(number_format_i18n($avg_words_per_chapter)); ?></strong>
        </div>
        <div>
            <span><?php esc_html_e('Updated', 'default'); ?></span>
            <strong><?php echo esc_html($updated_short); ?></strong>
        </div>
    </div>

    <div class="hw-cover-modal" data-hw-cover-modal aria-hidden="true">
        <div class="hw-cover-modal-backdrop" data-hw-action="close-cover-modal"></div>

        <div class="hw-cover-modal-panel">
            <button type="button" class="hw-cover-modal-close" data-hw-action="close-cover-modal">
                <?php echo hw_story_hero_safe_icon('close'); ?>
            </button>

            <img src="<?php echo esc_url($cover_url); ?>" alt="<?php echo esc_attr($title); ?> cover enlarged">
        </div>
    </div>

    <?php if ($summary_is_long) : ?>
    <div class="hw-review-modal" data-hw-description-modal aria-hidden="true">
        <div class="hw-review-modal-backdrop" data-hw-action="close-description-modal"></div>

        <div class="hw-review-modal-panel hw-story-detail-modal-panel">
            <div class="hw-review-modal-head">
                <h2><?php esc_html_e('About this story', 'default'); ?></h2>

                <button type="button" data-hw-action="close-description-modal" aria-label="<?php esc_attr_e('Close', 'default'); ?>">
                    <?php echo hw_story_hero_safe_icon('close'); ?>
                </button>
            </div>

            <div class="hw-story-detail-modal-body">
                <p><?php echo esc_html($summary_full); ?></p>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="hw-review-modal" data-hw-rating-modal aria-hidden="true">
        <div class="hw-review-modal-backdrop" data-hw-action="close-rating-modal"></div>

        <div class="hw-review-modal-panel hw-story-detail-modal-panel">
            <div class="hw-review-modal-head">
                <h2><?php esc_html_e('Rating breakdown', 'default'); ?></h2>

                <button type="button" data-hw-action="close-rating-modal" aria-label="<?php esc_attr_e('Close', 'default'); ?>">
                    <?php echo hw_story_hero_safe_icon('close'); ?>
                </button>
            </div>

            <div class="hw-story-detail-modal-body">
                <div class="hw-rating-modal-summary">
                    <strong><?php echo esc_html(hw_hero_clean_score($rating_weighted)); ?></strong>
                    <?php echo hw_hero_star_text($rating_weighted); ?>
                    <span class="hw-rating-review-count<?php echo !empty($hw_rating_public['is_low_confidence']) ? ' is-low-confidence' : ''; ?>">
                        <?php
                        if ($rating_subtitle !== '') {
                            echo esc_html($rating_subtitle);
                        } else {
                            echo esc_html(
                                sprintf(
                                    _n('Based on %d rating', 'Based on %d ratings', $rating_count, 'default'),
                                    $rating_count
                                )
                            );
                        }
                        ?>
                    </span>
                </div>

                <div class="hw-rating-bars">
                    <?php if (!$any_bar_score) : ?>
                        <p class="hw-rating-bars__empty"><?php esc_html_e('Not enough ratings yet', 'default'); ?></p>
                    <?php endif; ?>

                    <?php
                    foreach ($bar_rows as $label => $score) :
                        $score = (float) $score;
                        $has_score = $score > 0;
                        $display_score = $has_score ? $score : 0;
                        $percent = max(0, min(100, ($display_score / 5) * 100));
                        ?>

                        <div class="hw-rating-bar-row<?php echo $has_score ? '' : ' is-muted'; ?>">
                            <span><?php echo esc_html($label); ?></span>

                            <div class="hw-rating-bar">
                                <i style="width: <?php echo esc_attr($percent); ?>%;"></i>
                            </div>

                            <strong>
                                <?php
                                if ($has_score) {
                                    echo esc_html(hw_hero_clean_score($display_score));
                                } else {
                                    echo '—';
                                }
                                ?>
                            </strong>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="hw-recommend-meter">
                    <div class="hw-recommend-head">
                        <span>
                            <?php echo hw_story_hero_safe_icon('thumbs-up'); ?>
                            Recommended
                        </span>

                        <strong>
                            <?php echo esc_html(hw_hero_clean_score($recommend_percent, 1)); ?>%
                        </strong>
                    </div>

                    <div class="hw-recommend-bar">
                        <i style="width: <?php echo esc_attr($recommend_percent); ?>%;"></i>
                    </div>

                    <small>
                        <?php echo esc_html(hw_hero_number($story_id, 'recommend_count')); ?>
                        recommend /
                        <?php echo esc_html(hw_hero_number($story_id, 'not_recommend_count')); ?>
                        do not
                    </small>
                </div>
            </div>
        </div>
    </div>

    <!-- TABS -->
    <div class="hw-story-stage">
    <nav class="hw-tabs" data-hw-tabs>

        <button class="is-active" type="button" data-tab="chapters">
            Chapters
        </button>

        <button type="button" data-tab="overview">
            About
        </button>

        <button type="button" data-tab="stats">
            Stats
        </button>

        <button type="button" data-tab="reviews">
            Reviews
        </button>

        <?php if (function_exists('hw_story_art_tab_enabled') ? hw_story_art_tab_enabled() : apply_filters('hw_story_art_tab_enabled', true)) : ?>
        <button type="button" data-tab="art">
            Art
        </button>
        <?php endif; ?>

        <button type="button" data-tab="community">
            Community
        </button>

    </nav>

    <div class="hw-tab-panels">

        <!-- ABOUT -->
        <section class="hw-tab-panel" data-panel="overview">

            <div class="hw-overview-grid">

                <div class="hw-card hw-synopsis-card">

                    <h2>Author Notes</h2>

                    <div class="hw-content">
                        <?php
                        echo wpautop(
                            wp_kses_post(
                                get_post_field('post_content', $story_id)
                            )
                        );
                        ?>
                    </div>

                    <div class="hw-about-stats" aria-label="<?php echo esc_attr__('Story metrics', 'default'); ?>">

                        <div class="hw-about-stat">
                            <span class="hw-about-stat__icon" aria-hidden="true"><?php echo hw_story_hero_safe_icon('book'); ?></span>
                            <strong class="hw-about-stat__value"><?php echo esc_html($chapter_count); ?></strong>
                            <span class="hw-about-stat__label"><?php esc_html_e('Chapters', 'default'); ?></span>
                        </div>

                        <div class="hw-about-stat">
                            <span class="hw-about-stat__icon" aria-hidden="true"><?php echo hw_story_hero_safe_icon('document'); ?></span>
                            <strong class="hw-about-stat__value"><?php echo esc_html(number_format_i18n($story_words_for_time)); ?></strong>
                            <span class="hw-about-stat__label"><?php esc_html_e('Words', 'default'); ?></span>
                        </div>

                        <div class="hw-about-stat">
                            <span class="hw-about-stat__icon" aria-hidden="true"><?php echo hw_story_hero_safe_icon('chart'); ?></span>
                            <strong class="hw-about-stat__value">
                                <?php
                                echo esc_html(
                                    $chapter_count > 0
                                    ? number_format_i18n(round($story_words_for_time / $chapter_count))
                                    : 0
                                );
                                ?>
                            </strong>
                            <span class="hw-about-stat__label"><?php esc_html_e('Avg words / chapter', 'default'); ?></span>
                        </div>

                        <div class="hw-about-stat">
                            <span class="hw-about-stat__icon" aria-hidden="true"><?php echo hw_story_hero_safe_icon('calendar'); ?></span>
                            <strong class="hw-about-stat__value"><?php echo esc_html(get_the_modified_date('M j', $story_id)); ?></strong>
                            <span class="hw-about-stat__label"><?php esc_html_e('Updated', 'default'); ?></span>
                        </div>

                    </div>

                    <?php
                    $top_fans = hw_hero_top_fans($story_id, 3);
                    ?>

                    <?php if (!empty($top_fans)): ?>
                        <div class="hw-top-fans-row">
                            <h3>Top Fans</h3>

                            <div class="hw-top-fans-grid">
                                <?php foreach ($top_fans as $fan): ?>
                                    <?php
                                    $fan_user_id = (int) $fan['user_id'];
                                    $fan_score = $fan['score'];

                                    $fan_name = $fan_user_id ? get_the_author_meta('display_name', $fan_user_id) : 'Hearthwrite Reader';
                                    $fan_avatar = $fan_user_id ? get_avatar_url($fan_user_id, ['size' => 80]) : '';
                                    ?>

                                    <div class="hw-top-fan-card">
                                        <?php if ($fan_avatar): ?>
                                            <img src="<?php echo esc_url($fan_avatar); ?>" alt="<?php echo esc_attr($fan_name); ?>">
                                        <?php else: ?>
                                            <span class="hw-top-fan-fallback"><?php echo hw_story_hero_safe_icon('top-fans'); ?></span>
                                        <?php endif; ?>

                                        <div>
                                            <strong><?php echo esc_html($fan_name); ?></strong>
                                            <small><?php echo esc_html(hw_hero_clean_score($fan_score, 1)); ?> fan strength</small>
                                        </div>
                                    </div>

                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                </div>

                <div class="hw-about-side-stack">

                    <div class="hw-card hw-tropes-card">

                        <h2>Tags</h2>

                        <?php if ($tag_terms): ?>
                            <div class="hw-tag-row">
                                <?php echo $tag_terms; ?>
                            </div>
                        <?php else: ?>
                            <p class="hw-empty">No tags yet.</p>
                        <?php endif; ?>

                    </div>

                    <div class="hw-card hw-about-achievements">
                        <h2>Achievements</h2>

                        <div class="hw-achievement-slim-list">
                            <?php if (!empty($achievement_badges)): ?>
                                <?php foreach ($achievement_badges as $badge): ?>
                                    <div class="hw-achievement-slim-row">
                                        <span class="hw-achievement-slim-row__icon" aria-hidden="true"><?php echo hw_story_hero_safe_icon('trophy'); ?></span>
                                        <strong><?php echo esc_html($badge['title']); ?></strong>
                                        <em><?php echo esc_html($badge['subtitle']); ?></em>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="hw-empty">No benchmark-backed achievements yet.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>

            </div>

        </section>
		
		        <!-- STATS -->
        <section class="hw-tab-panel" data-panel="stats">

            <div class="hw-stats-layout">

                <div class="hw-stats-main">

                    <div class="hw-stat-card">
                        <span class="hw-stat-icon">
                            <?php echo hw_story_hero_safe_icon('eye'); ?>
                        </span>
                        <span class="hw-stat-label">Views</span>
                        <strong><?php echo esc_html($total_views); ?></strong>
                        <small>Total Reads</small>
                    </div>

                    <div class="hw-stat-card">
                        <span class="hw-stat-icon">
                            <?php echo hw_story_hero_safe_icon('follow'); ?>
                        </span>
                        <span class="hw-stat-label">Followers</span>
                        <strong><?php echo esc_html($follow_count); ?></strong>
                        <small>Tracking Story</small>
                    </div>

                    <div class="hw-stat-card">
                        <span class="hw-stat-icon">
                            <?php echo hw_story_hero_safe_icon('clock'); ?>
                        </span>
                        <span class="hw-stat-label">Update Frequency</span>
                        <strong>
                            <?php echo $update_frequency !== null && $update_frequency > 0 ? esc_html($update_frequency) : '&mdash;'; ?>
                        </strong>
                        <small><?php echo esc_html($update_frequency_label); ?></small>
                    </div>

                    <div class="hw-fan-metrics">

                        <h3>Fan Metrics</h3>

                        <div class="hw-fan-grid">

                            <div>
                                <span class="hw-stat-icon">
                                    <?php echo hw_story_hero_safe_icon('fan-strength'); ?>
                                </span>
                                <strong>Fan Strength</strong>
                                <span><?php echo esc_html(hw_hero_float($story_id, 'hw_fan_strength_score', 1)); ?></span>
                                <small>Avg: <?php echo esc_html(hw_hero_float($story_id, 'hw_avg_fan_strength', 1)); ?></small>
                            </div>

                            <div>
                                <span class="hw-stat-icon">
                                    <?php echo hw_story_hero_safe_icon('heart'); ?>
                                </span>
                                <strong>Fan Loyalty</strong>
                                <span><?php echo esc_html(hw_hero_float($story_id, 'hw_fan_loyalty_score', 1)); ?></span>
                                <small>Avg: <?php echo esc_html(hw_hero_float($story_id, 'hw_avg_fan_loyalty', 1)); ?></small>
                            </div>

                            <div>
                                <span class="hw-stat-icon">
                                    <?php echo hw_story_hero_safe_icon('top-fans'); ?>
                                </span>
                                <strong>Fan Counter</strong>
                                <span><?php echo esc_html(hw_hero_number($story_id, 'hw_fan_counter')); ?></span>
                                <small>Total active fans</small>
                            </div>

                            <div>
                                <span class="hw-stat-icon">
                                    <?php echo hw_story_hero_safe_icon('comment'); ?>
                                </span>
                                <strong>Community Activity</strong>
                                <span><?php echo esc_html(hw_hero_float($story_id, 'hw_community_activity_score', 1)); ?></span>
                                <small>Comments, reviews, and engagement</small>
                            </div>

                            <div>
                                <span class="hw-stat-icon">
                                    <?php echo hw_story_hero_safe_icon('diamond'); ?>
                                </span>
                                <strong>Hidden Gem Score</strong>
                                <span><?php echo esc_html(hw_hero_float($story_id, 'hw_hidden_gem_score', 1)); ?></span>
                                <small>Quality vs visibility</small>
                            </div>

                            <div>
                                <span class="hw-stat-icon">
                                    <?php echo hw_story_hero_safe_icon('fire'); ?>
                                </span>
                                <strong>Bingeability</strong>
                                <span><?php echo esc_html(hw_hero_float($story_id, 'hw_bingeability_score', 1)); ?></span>
                                <small>How quickly readers consume chapters</small>
                            </div>

                        </div>

                    </div>

                </div><!-- .hw-stats-main -->

                <aside class="hw-stats-side">

                    <div class="hw-card hw-reader-breakdown">

                        <h3>Reader Status Breakdown</h3>

                        <?php
                        $status_rows = [
                            'want_to_read_count' => 'Want to Read',
                            'currently_reading_count' => 'Currently Reading',
                            'on_hold_count' => 'On Hold',
                            'dropped_count' => 'Dropped',
                            'completed_count' => 'Completed',
                        ];

                        $reader_total = 0;

                        foreach ($status_rows as $key => $label) {
                            $reader_total += (int) hw_hero_meta($story_id, $key, 0);
                        }

                        foreach ($status_rows as $key => $label):
                            $count = (int) hw_hero_meta($story_id, $key, 0);
                            $percent = $reader_total > 0 ? ($count / $reader_total) * 100 : 0;
                        ?>

                            <div class="hw-reader-row">

                                <div>
                                    <span><?php echo esc_html($label); ?></span>
                                    <strong data-hw-status-count="<?php echo esc_attr($key); ?>">
                                        <?php echo esc_html($count); ?>
                                    </strong>
                                </div>

                                <div class="hw-reader-bar">
                                    <span style="width: <?php echo esc_attr($percent); ?>%;"></span>
                                </div>

                            </div>

                        <?php endforeach; ?>

                        <div class="hw-reader-total">
                            <span>Total Readers Tracked</span>
                            <strong><?php echo esc_html($reader_total); ?></strong>
                        </div>

                    </div>

                </aside>

            </div><!-- .hw-stats-layout -->

        </section>

        <!-- CHAPTERS -->
        <section class="hw-tab-panel is-active" data-panel="chapters">

            <div class="hw-card">

                <div class="hw-section-head">
                    <div>
                        <h2>Table of Contents</h2>
                        <p>Search, sort, and like chapters.</p>
                    </div>

                    <div class="hw-chapter-tools">
                        <input
                            type="search"
                            placeholder="Search chapters..."
                            data-hw-chapter-search
                        >

                        <div class="hw-sort-dropdown" data-hw-sort-dropdown>
                            <button type="button" class="hw-sort-button" data-hw-action="toggle-sort-menu">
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

                <?php if ($chapters->have_posts()): ?>

                    <?php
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

                    $toc_total_chapters = count($chapter_rows);
                    ?>
                    <p class="hw-toc-total-line"><strong data-hw-toc-chapter-total><?php echo esc_html(number_format_i18n($toc_total_chapters)); ?></strong> <?php echo esc_html(_n('chapter', 'chapters', $toc_total_chapters, 'default')); ?></p>
                    <?php

                    $render_chapter = function ($row) { ?>
                        <article
                            class="hw-chapter-item"
                            data-title="<?php echo esc_attr($row['title_search']); ?>"
                            data-date="<?php echo esc_attr($row['date_u']); ?>"
                            data-likes="<?php echo esc_attr($row['likes']); ?>"
                            data-number="<?php echo esc_attr($row['number']); ?>"
                            <?php echo $row['is_last_read'] ? 'data-last-read="1"' : ''; ?>
                        >
                            <a class="hw-chapter-main" href="<?php echo esc_url($row['url']); ?>">
                                <span class="hw-chapter-number"><?php echo esc_html($row['number']); ?></span>
                                <span class="hw-chapter-copy">
                                    <?php if ($row['is_new']): ?><span class="hw-chapter-badge hw-chapter-badge-new">New</span><?php endif; ?>
                                    <strong class="hw-chapter-title"><?php echo esc_html($row['title']); ?></strong>
                                    <span class="hw-chapter-meta">
                                        <span class="hw-chapter-meta__item"><?php echo hw_story_hero_safe_icon('calendar'); ?> <?php echo esc_html($row['date_human']); ?></span>
                                        <span class="hw-chapter-meta__item"><?php echo hw_story_hero_safe_icon('clock'); ?> <?php echo esc_html(hw_format_minutes_label($row['minutes'])); ?> read</span>
                                    </span>
                                </span>
                            </a>
                            <span class="hw-chapter-read-state hw-chapter-read-state-<?php echo esc_attr($row['read_state']); ?>">
                                <?php
                                echo $row['read_state'] === 'last_read'
                                    ? 'Last Read'
                                    : ($row['read_state'] === 'read' ? 'Read' : 'Unread');
                                ?>
                            </span>
                            <span
                                class="hw-chapter-heart-count"
                                title="<?php echo esc_attr__('Chapter likes', 'default'); ?>"
                                aria-label="<?php echo esc_attr(sprintf(__('%s chapter likes', 'default'), (string) $row['likes'])); ?>"
                            >
                                <?php echo hw_story_hero_safe_icon('heart'); ?>
                                <span data-hw-chapter-like-count="<?php echo esc_attr($row['id']); ?>"><?php echo esc_html($row['likes']); ?></span>
                            </span>
                            <span class="hw-chapter-go" aria-hidden="true">&rsaquo;</span>
                        </article>
                    <?php };
                    ?>

                    <?php if ($has_volume_groups): ?>
                        <div class="hw-toc-volumes" data-hw-toc-volumes>
                            <div class="hw-toc-volume-tabs" role="tablist" aria-label="<?php echo esc_attr__('Volumes', 'default'); ?>">
                                <button type="button" class="hw-toc-volume-tab is-active" role="tab" aria-selected="true" data-hw-toc-volume-tab="all">
                                    <?php echo esc_html__('All Chapters', 'default'); ?>
                                    <span class="hw-toc-tab-count">(<?php echo esc_html(number_format_i18n($toc_total_chapters)); ?>)</span>
                                </button>
                                <?php foreach ($volumes as $volume) :
                                    $volume_rows_count = $hw_story_volume_chapter_count($volume);
                                    if ($volume_rows_count <= 0) {
                                        continue;
                                    }
                                    $vn = (int) ($volume['number'] ?? 0);
                                    ?>
                                    <button type="button" class="hw-toc-volume-tab" role="tab" aria-selected="false" data-hw-toc-volume-tab="<?php echo esc_attr((string) (int) $volume['id']); ?>">
                                        <?php echo esc_html(function_exists('hw_story_volume_public_name') ? hw_story_volume_public_name((string) ($volume['title'] ?? ''), $vn > 0 ? $vn : 1) : (string) ($volume['title'] ?? '')); ?>
                                        <span class="hw-toc-tab-count">(<?php echo esc_html(number_format_i18n($volume_rows_count)); ?>)</span>
                                    </button>
                                <?php endforeach; ?>
                                <?php if (!empty($ungrouped)) : ?>
                                    <button type="button" class="hw-toc-volume-tab" role="tab" aria-selected="false" data-hw-toc-volume-tab="ungrouped">
                                        <?php echo esc_html__('Uncollected', 'default'); ?>
                                        <span class="hw-toc-tab-count">(<?php echo esc_html(number_format_i18n(count($ungrouped))); ?>)</span>
                                    </button>
                                <?php endif; ?>
                            </div>
                            <div class="hw-chapter-list hw-chapter-list-volumes" data-hw-chapter-list data-volume-grouped="1" data-arc-grouped="<?php echo $has_arc_groups ? '1' : '0'; ?>">
                                <?php foreach ($volumes as $volume) : ?>
                                    <?php
                                    $volume_rows_count = $hw_story_volume_chapter_count($volume);
                                    if ($volume_rows_count <= 0) {
                                        continue;
                                    }
                                    ?>
                                    <details class="hw-volume-group" data-hw-volume-group data-hw-toc-volume-slug="<?php echo esc_attr((string) (int) $volume['id']); ?>" open>
                                        <summary class="hw-volume-head">
                                            <strong><?php echo esc_html(function_exists('hw_story_volume_public_name') ? hw_story_volume_public_name((string) ($volume['title'] ?? ''), (int) ($volume['number'] ?: 0) ?: 1) : (string) ($volume['title'] ?? '')); ?></strong>
                                            <em><?php echo esc_html(sprintf(_n('%d chapter', '%d chapters', $volume_rows_count, 'default'), $volume_rows_count)); ?></em>
                                        </summary>
                                        <?php if (!empty($volume['description'])): ?>
                                            <p class="hw-volume-description"><?php echo esc_html($volume['description']); ?></p>
                                        <?php endif; ?>
                                        <div class="hw-volume-chapter-list" data-hw-volume-chapter-list>
                                            <?php if ($has_arc_groups) : ?>
                                                <?php foreach ($volume['arcs'] ?? [] as $arc) :
                                                    $arc_rows = $arc['chapters'] ?? [];
                                                    if (empty($arc_rows)) {
                                                        continue;
                                                    }
                                                    $arc_count = count($arc_rows);
                                                    ?>
                                                    <details class="hw-arc-group" data-hw-arc-group data-hw-toc-arc-slug="<?php echo esc_attr((string) (int) $arc['id']); ?>" open>
                                                        <summary class="hw-arc-head">
                                                            <span class="hw-arc-pill"><?php echo esc_html((string) $arc['title']); ?></span>
                                                            <em><?php echo esc_html(sprintf(_n('%d chapter', '%d chapters', $arc_count, 'default'), $arc_count)); ?></em>
                                                        </summary>
                                                        <?php if (!empty($arc['description'])) : ?>
                                                            <p class="hw-arc-description"><?php echo esc_html($arc['description']); ?></p>
                                                        <?php endif; ?>
                                                        <div class="hw-arc-chapter-list" data-hw-arc-chapter-list>
                                                            <?php foreach ($arc_rows as $row) { $render_chapter($row); } ?>
                                                        </div>
                                                    </details>
                                                <?php endforeach; ?>
                                                <?php if (!empty($volume['volume_only'])) : ?>
                                                    <details class="hw-arc-group hw-arc-group--interlude" data-hw-arc-group data-hw-toc-arc-slug="interlude-<?php echo esc_attr((string) (int) $volume['id']); ?>" open>
                                                        <summary class="hw-arc-head">
                                                            <span class="hw-arc-pill"><?php echo esc_html__('Interludes', 'default'); ?></span>
                                                            <em><?php echo esc_html(sprintf(_n('%d chapter', '%d chapters', count($volume['volume_only']), 'default'), count($volume['volume_only']))); ?></em>
                                                        </summary>
                                                        <div class="hw-arc-chapter-list" data-hw-arc-chapter-list>
                                                            <?php foreach ($volume['volume_only'] as $row) { $render_chapter($row); } ?>
                                                        </div>
                                                    </details>
                                                <?php endif; ?>
                                            <?php else : ?>
                                                <?php foreach ($volume['volume_only'] as $row) { $render_chapter($row); } ?>
                                            <?php endif; ?>
                                        </div>
                                    </details>
                                <?php endforeach; ?>

                                <?php if (!empty($ungrouped)): ?>
                                    <details class="hw-volume-group hw-volume-group-ungrouped" data-hw-volume-group data-hw-toc-volume-slug="ungrouped" open>
                                        <summary class="hw-volume-head">
                                            <span class="hw-volume-pill"><?php echo esc_html__('Uncollected', 'default'); ?></span>
                                            <strong><?php echo esc_html__('Standalone chapters', 'default'); ?></strong>
                                            <em><?php echo esc_html(sprintf(_n('%d chapter', '%d chapters', count($ungrouped), 'default'), count($ungrouped))); ?></em>
                                        </summary>
                                        <div class="hw-volume-chapter-list" data-hw-volume-chapter-list>
                                            <?php foreach ($ungrouped as $row) { $render_chapter($row); } ?>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="hw-chapter-list" data-hw-chapter-list>
                            <?php foreach ($chapter_rows as $row) { $render_chapter($row); } ?>
                        </div>
                    <?php endif; ?>

                <?php else: ?>

                    <p class="hw-empty">No chapters have been published yet.</p>

                <?php endif; ?>

            </div>

        </section>

        <!-- REVIEWS -->
        <section class="hw-tab-panel" data-panel="reviews">

            <?php
            $top_reviews = hw_review_cards($story_id, 5, 'score');
            $featured_review_ids = wp_list_pluck($top_reviews, 'review_id');
            ?>

            <?php if (!empty($top_reviews)) : ?>
                <section class="hw-featured-reviews hw-featured-reviews--in-tab" data-hw-featured-reviews>
                    <div class="hw-featured-reviews-inner">

                        <div class="hw-featured-head">
                            <span><?php echo hw_story_hero_safe_icon('comment'); ?></span>

                            <div>
                                <h2>Top Reader Reviews</h2>
                                <p>Reviews ranked by reader votes.</p>
                            </div>
                        </div>

                        <div class="hw-featured-review-track">

                            <?php
                            $review_index = 0;

                            foreach ($top_reviews as $featured_review) :
                                $review_id = (int) $featured_review['review_id'];
                                $overall = (float) $featured_review['overall'];
                                $rating_story = (float) $featured_review['story'];
                                $rating_characters = (float) $featured_review['characters'];
                                $rating_worldbuilding = (float) $featured_review['worldbuilding'];
                                $rating_writing = (float) $featured_review['writing'];
                                $rating_pacing = (float) $featured_review['pacing'];
                                $review_text = (string) $featured_review['text'];
                                $net_score = (int) $featured_review['net_score'];
                                $reader_vote = function_exists('hw_find_review_vote') ? (int) hw_find_review_vote($review_id) : 0;
                                $user_id = (int) $featured_review['user_id'];
                                $review_date_label = (string) $featured_review['date_label'];

                                $reviewer_name = $user_id ? get_the_author_meta('display_name', $user_id) : 'Hearthwrite Reader';
                                $avatar_url = $user_id ? get_avatar_url($user_id, ['size' => 96]) : '';
                                $reviewer_stats = hw_hero_user_review_stats($user_id);
                                ?>

                                <article class="hw-featured-review-card <?php echo $review_index === 0 ? 'is-active' : ''; ?>" data-featured-review-card>
                                    <div class="hw-featured-kicker">
                                        <?php echo hw_story_hero_safe_icon('star'); ?>
                                        <span>Featured Review</span>
                                    </div>

                                    <div class="hw-featured-layout">
                                        <aside class="hw-featured-profile">
                                            <?php if ($user_id && function_exists('hw_cosmetics_flair_avatar_html') && $avatar_url) : ?>
                                                <?php echo hw_cosmetics_flair_avatar_html($user_id, $avatar_url, ['class' => 'hw-flair-avatar', 'alt' => $reviewer_name, 'size' => 84]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                            <?php elseif ($avatar_url) : ?>
                                                <img src="<?php echo esc_url($avatar_url); ?>" alt="<?php echo esc_attr($reviewer_name); ?>">
                                            <?php else : ?>
                                                <span class="hw-featured-profile-fallback"><?php echo hw_story_hero_safe_icon('top-fans'); ?></span>
                                            <?php endif; ?>

                                            <strong><?php
                                            $review_effect = ($user_id && function_exists('hw_cosmetics_username_effect'))
                                                ? hw_cosmetics_username_effect($user_id)
                                                : '';
                                            $review_name_class = $review_effect !== '' ? 'hw-uname--' . sanitize_html_class($review_effect) : '';
                                            if ($review_name_class !== '') {
                                                echo '<span class="' . esc_attr($review_name_class) . '">' . esc_html($reviewer_name) . '</span>';
                                            } else {
                                                echo esc_html($reviewer_name);
                                            }
                                            if ($user_id && function_exists('hw_cosmetics_render_badge')) {
                                                echo hw_cosmetics_render_badge($user_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                            }
                                            ?></strong>
                                            <em>
                                                <?php echo esc_html(number_format_i18n($reviewer_stats['count'])); ?> reviews
                                                &middot;
                                                <?php echo esc_html(number_format_i18n($reviewer_stats['helpful'])); ?> helpful votes
                                            </em>
                                            <?php if ($review_date_label !== '') : ?>
                                                <small>Reviewed <?php echo esc_html($review_date_label); ?></small>
                                            <?php endif; ?>
                                        </aside>

                                        <div class="hw-featured-main">
                                            <div class="hw-featured-stars"><?php echo hw_hero_star_text($overall); ?></div>
                                            <p class="hw-featured-quote">
                                                <?php
                                                echo $review_text
                                                    ? wp_kses_post(wp_trim_words($review_text, 44))
                                                    : 'This reader left a rating without a written review.';
                                                ?>
                                            </p>
                                            <p class="hw-featured-detail">
                                                <?php
                                                echo $review_text
                                                    ? wp_kses_post(wp_trim_words($review_text, 72))
                                                    : 'No additional written feedback was provided.';
                                                ?>
                                            </p>
                                        </div>

                                        <aside class="hw-featured-breakdown">
                                            <h4>Rating Breakdown</h4>
                                            <div><span>Story</span><?php echo hw_hero_star_text($rating_story); ?></div>
                                            <div><span>Characters</span><?php echo hw_hero_star_text($rating_characters); ?></div>
                                            <div><span>Worldbuilding</span><?php echo hw_hero_star_text($rating_worldbuilding); ?></div>
                                            <div><span>Writing</span><?php echo hw_hero_star_text($rating_writing); ?></div>
                                            <div><span>Pacing</span><?php echo hw_hero_star_text($rating_pacing); ?></div>
                                        </aside>
                                    </div>

                                    <footer class="hw-featured-review-footer">
                                        <div class="hw-featured-helpful">
                                            <span>Was this review helpful?</span>
                                            <div class="hw-review-votes" role="group" aria-label="<?php echo esc_attr__('Review votes', 'default'); ?>">
                                                <button
                                                    type="button"
                                                    class="hw-review-votes__btn<?php echo $reader_vote === 1 ? ' is-active' : ''; ?>"
                                                    data-hw-action="vote-review"
                                                    data-review-id="<?php echo (int) $review_id; ?>"
                                                    data-vote-value="1"
                                                    aria-label="<?php echo esc_attr__('Upvote', 'default'); ?>"
                                                >▲</button>
                                                <strong class="hw-review-votes__score" data-hw-review-net-score="<?php echo (int) $review_id; ?>">
                                                    <?php echo esc_html($net_score); ?>
                                                </strong>
                                                <button
                                                    type="button"
                                                    class="hw-review-votes__btn<?php echo $reader_vote === -1 ? ' is-active' : ''; ?>"
                                                    data-hw-action="vote-review"
                                                    data-review-id="<?php echo (int) $review_id; ?>"
                                                    data-vote-value="-1"
                                                    aria-label="<?php echo esc_attr__('Downvote', 'default'); ?>"
                                                >▼</button>
                                            </div>
                                        </div>
                                    </footer>
                                </article>

                                <?php
                                $review_index++;
                            endforeach;
                            ?>

                        </div>

                        <div class="hw-featured-dots" data-hw-featured-dots></div>

                    </div>
                </section>
            <?php endif; ?>

            <div class="hw-card">

                <div class="hw-section-head">
                    <div>
                        <h2>Ratings & Reviews</h2>
                        <p>Share your rating, recommendation, and review.</p>
                    </div>

                    <button
                        type="button"
                        class="hw-primary-btn"
                        data-hw-action="open-review-modal"
                    >
                        <?php echo hw_story_hero_safe_icon('quill'); ?>
                        Write a Review
                    </button>
                </div>

                <div class="hw-review-controls">
                    <div class="hw-review-dropdown" data-hw-review-filter-dropdown>
                        <button type="button" class="hw-review-dropdown-btn" data-hw-action="toggle-review-filter-menu">
                            Filter:
                            <span data-hw-review-filter-label>All Reviews</span>
                        </button>
                        <div class="hw-review-dropdown-menu" data-hw-review-filter-menu>
                            <button type="button" class="is-active" data-hw-action="set-review-filter" data-review-filter="all">All Reviews</button>
                            <button type="button" data-hw-action="set-review-filter" data-review-filter="written">Written Only</button>
                            <button type="button" data-hw-action="set-review-filter" data-review-filter="positive">Positive (4+)</button>
                        </div>
                    </div>
                    <div class="hw-review-dropdown" data-hw-review-sort-dropdown>
                        <button type="button" class="hw-review-dropdown-btn" data-hw-action="toggle-review-sort-menu">
                            Sort by:
                            <span data-hw-review-sort-label>Most Helpful</span>
                        </button>
                        <div class="hw-review-dropdown-menu" data-hw-review-sort-menu>
                            <button type="button" class="is-active" data-hw-action="set-review-sort" data-review-sort="helpful">Most Helpful</button>
                            <button type="button" data-hw-action="set-review-sort" data-review-sort="recent">Most Recent</button>
                            <button type="button" data-hw-action="set-review-sort" data-review-sort="rating">Highest Rating</button>
                        </div>
                    </div>
                </div>

                <div class="hw-review-list">

                    <?php
                    $reviews = hw_review_cards($story_id, 10);
                    $has_list_reviews = false;

                    if (!empty($reviews)) :
                        foreach ($reviews as $review_card) :
                            $review_id = (int) $review_card['review_id'];

                            if (in_array($review_id, $featured_review_ids, true)) {
                                continue;
                            }

                            $has_list_reviews = true;

                            $overall = (float) $review_card['overall'];
                            $review_text = (string) $review_card['text'];
                            $net_score = (int) $review_card['net_score'];
                            $reader_vote = function_exists('hw_find_review_vote') ? (int) hw_find_review_vote($review_id) : 0;
                            $user_id = (int) $review_card['user_id'];
                            $review_sort_ts = (string) strtotime((string) $review_card['updated_at']);

                            $reviewer_name = $user_id ? get_the_author_meta('display_name', $user_id) : 'Hearthwrite Reader';
                            $avatar_url = $user_id ? get_avatar_url($user_id, ['size' => 80]) : '';
                            $reviewer_stats = hw_hero_user_review_stats($user_id);
                            $chapters_read_by_user = hw_hero_user_chapters_read_for_story($story_id, $user_id);
                    ?>

                            <article
                                class="hw-review-card"
                                data-review-score="<?php echo esc_attr($overall); ?>"
                                data-review-date="<?php echo esc_attr($review_sort_ts); ?>"
                                data-review-helpful="<?php echo (int) $net_score; ?>"
                                data-review-written="<?php echo !empty($review_text) ? '1' : '0'; ?>"
                            >
                                <div class="hw-review-head">
                                    <div class="hw-reviewer-mini">
                                        <?php if ($user_id && function_exists('hw_cosmetics_flair_avatar_html') && $avatar_url): ?>
                                            <?php echo hw_cosmetics_flair_avatar_html($user_id, $avatar_url, ['class' => 'hw-flair-avatar', 'alt' => $reviewer_name, 'size' => 42]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        <?php elseif ($avatar_url): ?>
                                            <img src="<?php echo esc_url($avatar_url); ?>" alt="<?php echo esc_attr($reviewer_name); ?>">
                                        <?php else: ?>
                                            <span><?php echo hw_story_hero_safe_icon('top-fans'); ?></span>
                                        <?php endif; ?>

                                        <div>
                                            <strong><?php
                                            $review_effect = ($user_id && function_exists('hw_cosmetics_username_effect'))
                                                ? hw_cosmetics_username_effect($user_id)
                                                : '';
                                            $review_name_class = $review_effect !== '' ? 'hw-uname--' . sanitize_html_class($review_effect) : '';
                                            if ($review_name_class !== '') {
                                                echo '<span class="' . esc_attr($review_name_class) . '">' . esc_html($reviewer_name) . '</span>';
                                            } else {
                                                echo esc_html($reviewer_name);
                                            }
                                            if ($user_id && function_exists('hw_cosmetics_render_badge')) {
                                                echo hw_cosmetics_render_badge($user_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                            }
                                            ?></strong>
                                            <em>
                                                <?php echo esc_html(number_format_i18n($reviewer_stats['count'])); ?> reviews
                                                &middot;
                                                <?php echo esc_html(number_format_i18n($reviewer_stats['helpful'])); ?> helpful votes
                                            </em>
                                            <small><?php echo esc_html($review_card["date_label"]); ?> &middot; <?php echo esc_html(number_format_i18n($chapters_read_by_user)); ?> chapters read</small>
                                        </div>
                                    </div>

                                    <div class="hw-review-score">
                                        <?php echo hw_hero_star_text($overall); ?>
                                        <strong><?php echo esc_html(hw_hero_clean_score($overall)); ?></strong>
                                    </div>
                                </div>

                                <?php if ($review_text): ?>
                                    <p><?php echo wp_kses_post($review_text); ?></p>
                                <?php else: ?>
                                    <p class="hw-empty">This reader left a rating without a written review.</p>
                                <?php endif; ?>

                                <div class="hw-review-footer">
                                    <span>Was this review helpful?</span>
                                    <div class="hw-review-votes" role="group" aria-label="<?php echo esc_attr__('Review votes', 'default'); ?>">
                                        <button
                                            type="button"
                                            class="hw-review-votes__btn<?php echo $reader_vote === 1 ? ' is-active' : ''; ?>"
                                            data-hw-action="vote-review"
                                            data-review-id="<?php echo (int) $review_id; ?>"
                                            data-vote-value="1"
                                            aria-label="<?php echo esc_attr__('Upvote', 'default'); ?>"
                                        >▲</button>
                                        <strong class="hw-review-votes__score" data-hw-review-net-score="<?php echo (int) $review_id; ?>">
                                            <?php echo esc_html($net_score); ?>
                                        </strong>
                                        <button
                                            type="button"
                                            class="hw-review-votes__btn<?php echo $reader_vote === -1 ? ' is-active' : ''; ?>"
                                            data-hw-action="vote-review"
                                            data-review-id="<?php echo (int) $review_id; ?>"
                                            data-vote-value="-1"
                                            aria-label="<?php echo esc_attr__('Downvote', 'default'); ?>"
                                        >▼</button>
                                    </div>
                                </div>
                            </article>

                    <?php
                        endforeach;
                    endif;

                    if (!$has_list_reviews) :
                        if (!empty($featured_review_ids)) :
                    ?>

                        <p class="hw-empty">No other reviews yet.</p>

                    <?php
                        else :
                    ?>

                        <p class="hw-empty">No reviews yet.</p>

                    <?php
                        endif;
                    endif;
                    ?>

                </div>

            </div>

            <div class="hw-review-modal" data-hw-review-modal aria-hidden="true">

                <div class="hw-review-modal-backdrop" data-hw-action="close-review-modal"></div>

                <div class="hw-review-modal-panel">

                    <div class="hw-review-modal-head">
                        <h2>Write a Review</h2>

                        <button type="button" data-hw-action="close-review-modal">
                            <?php echo hw_story_hero_safe_icon('close'); ?>
                        </button>
                    </div>

                    <form class="hw-review-form hw-review-form-modal" data-hw-review-form>

                        <input type="hidden" name="story_id" value="<?php echo esc_attr($story_id); ?>">

                        <div class="hw-star-slider-group">
                            <label>Overall Rating</label>

                            <input
                                type="hidden"
                                name="interaction_rating_overall"
                                value="5"
                                data-hw-star-input="overall"
                            >

                            <div class="hw-star-slider" data-hw-star-slider data-target="overall" data-value="5">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <button type="button" data-star="<?php echo esc_attr($i); ?>">
                                        &#9733;
                                    </button>
                                <?php endfor; ?>

                                <strong data-hw-star-value="overall">5</strong>
                            </div>
                        </div>

                        <div class="hw-recommend-choice">
                            <label>
                                <input type="radio" name="interaction_recommend" value="1">
                                <span class="hw-recommend-option">
                                    <?php echo hw_story_hero_safe_icon('thumbs-up'); ?>
                                    Recommend
                                </span>
                            </label>

                            <label>
                                <input type="radio" name="interaction_recommend" value="0">
                                <span class="hw-recommend-option">
                                    <?php echo hw_story_hero_safe_icon('thumbs-down'); ?>
                                    Do Not Recommend
                                </span>
                            </label>
                        </div>

                        <details class="hw-advanced-review">
                            <summary>Advanced Review</summary>

                            <div class="hw-advanced-star-grid">

                                <?php
                                $advanced_ratings = [
                                    'interaction_rating_story' => 'Story',
                                    'interaction_rating_characters' => 'Characters',
                                    'interaction_rating_worldbuilding' => 'Worldbuilding',
                                    'interaction_rating_writing' => 'Writing',
                                    'interaction_rating_pacing' => 'Pacing',
                                ];

                                foreach ($advanced_ratings as $field => $label):
                                    $target = str_replace('interaction_rating_', '', $field);
                                ?>

                                    <div class="hw-star-slider-group hw-star-slider-group-small">
                                        <label><?php echo esc_html($label); ?></label>

                                        <input
                                            type="hidden"
                                            name="<?php echo esc_attr($field); ?>"
                                            value="5"
                                            data-hw-star-input="<?php echo esc_attr($target); ?>"
                                        >

                                        <div
                                            class="hw-star-slider hw-star-slider-small"
                                            data-hw-star-slider
                                            data-target="<?php echo esc_attr($target); ?>"
                                            data-value="5"
                                        >
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <button type="button" data-star="<?php echo esc_attr($i); ?>">
                                                    &#9733;
                                                </button>
                                            <?php endfor; ?>

                                            <strong data-hw-star-value="<?php echo esc_attr($target); ?>">5</strong>
                                        </div>
                                    </div>

                                <?php endforeach; ?>

                            </div>
                        </details>

                        <textarea name="interaction_review" placeholder="Write your review..."></textarea>

                        <button class="hw-primary-btn" type="submit">
                            Submit Review
                        </button>

                        <p class="hw-form-message" data-hw-review-message></p>

                    </form>

                </div>

            </div>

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
                    echo '<h2>' . esc_html__('Community', 'default') . '</h2>';
                    echo '<p class="hw-empty">' . esc_html__('Community discussion will appear here.', 'default') . '</p>';
                }
                ?>
            </div>

        </section>

    </div><!-- .hw-tab-panels -->
    </div><!-- .hw-story-stage -->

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
