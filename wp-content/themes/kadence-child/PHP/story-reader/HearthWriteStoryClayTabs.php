<?php
/**
 * Story page (clay S5): About, Stats and Reviews tab panels.
 *
 * Called from hw_story_hero_shortcode_html() (HearthWriteStoryHeroRender.php).
 * Panels keep the data-panel ids ("overview", "stats", "reviews") and every
 * data-hw-action hook the story JS already binds (review vote, review sort,
 * review form + star sliders). Nothing here writes data; it only renders.
 *
 * Context array ($m) is built once by the hero renderer:
 *   chapter_count, words, avg_words, minutes, status_label, rating,
 *   rating_count, total_views, follows, tag_terms (html), recommend_percent,
 *   bar_rows (category => score), author_id.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_story_clay_volume_chapter_count')) {
    /**
     * Chapters under a volume (arcs + volume-only).
     *
     * @param array<string, mixed> $volume Structure volume row.
     * @return int
     */
    function hw_story_clay_volume_chapter_count($volume) {
        $count = count($volume['volume_only'] ?? []);
        foreach ($volume['arcs'] ?? [] as $arc) {
            $count += count($arc['chapters'] ?? []);
        }
        return $count;
    }
}

if (!function_exists('hw_story_clay_build_toc')) {
    /**
     * Chapter TOC rows + volume grouping for the Contents tab.
     *
     * @param int $story_id
     * @param int $last_read_chapter_id
     * @return array{
     *   chapter_rows: array<int, array<string, mixed>>,
     *   volumes: array<int, array<string, mixed>>,
     *   ungrouped: array<int, array<string, mixed>>,
     *   has_volume_groups: bool,
     *   has_arc_groups: bool,
     *   read_state_by_id: array<int, string>,
     *   toc_total_chapters: int
     * }
     */
    function hw_story_clay_build_toc($story_id, $last_read_chapter_id) {
        $story_id = (int) $story_id;
        $last_read_chapter_id = (int) $last_read_chapter_id;
        $chapter_rows = [];
        $meta_rows = function_exists('hw_story_get_chapter_meta_rows')
            ? hw_story_get_chapter_meta_rows($story_id)
            : [];
        $date_format = (string) get_option('date_format');
        $now_ts = time();
        $chapter_number = 1;
        foreach ($meta_rows as $mr) {
            $chapter_id = (int) ($mr['ID'] ?? 0);
            if ($chapter_id <= 0) {
                continue;
            }
            $chapter_title = (string) apply_filters('the_title', (string) ($mr['post_title'] ?? ''), $chapter_id);
            $chapter_likes = (int) get_post_meta($chapter_id, 'hw_chapter_like_count', true);
            $chapter_words = function_exists('hw_chapter_word_count')
                ? hw_chapter_word_count($chapter_id)
                : 0;
            $chapter_minutes = max(1, (int) ceil($chapter_words / 225));
            $date_u = !empty($mr['post_date_gmt']) && $mr['post_date_gmt'] !== '0000-00-00 00:00:00'
                ? (int) strtotime($mr['post_date_gmt'] . ' UTC')
                : (int) strtotime((string) ($mr['post_date'] ?? ''));
            $post_ref = isset($mr['post_obj']) && $mr['post_obj'] instanceof WP_Post ? $mr['post_obj'] : $chapter_id;
            $chapter_rows[] = [
                'id' => $chapter_id,
                'number' => $chapter_number,
                'title' => $chapter_title,
                'title_search' => strtolower($chapter_title),
                'date_u' => $date_u,
                'date_human' => $date_u > 0 ? wp_date($date_format, $date_u) : '',
                'likes' => $chapter_likes,
                'url' => (string) get_permalink($post_ref),
                'is_new' => $date_u > 0 && ($now_ts - $date_u) <= WEEK_IN_SECONDS,
                'is_last_read' => $last_read_chapter_id > 0 && $last_read_chapter_id === $chapter_id,
                'minutes' => $chapter_minutes,
                'volume_id' => function_exists('hw_story_chapter_volume_id')
                    ? hw_story_chapter_volume_id($chapter_id)
                    : (function_exists('hw_hero_get_chapter_volume_id') ? hw_hero_get_chapter_volume_id($chapter_id) : 0),
                'arc_id' => function_exists('hw_story_chapter_arc_id') ? hw_story_chapter_arc_id($chapter_id) : 0,
            ];
            $chapter_number++;
        }

        $structure = function_exists('hw_story_structure_for_story')
            ? hw_story_structure_for_story($story_id, $chapter_rows, 'publish')
            : ['volumes' => [], 'ungrouped' => $chapter_rows, 'has_volumes' => false, 'has_arcs' => false];
        $volumes = is_array($structure['volumes'] ?? null) ? $structure['volumes'] : [];
        $ungrouped = is_array($structure['ungrouped'] ?? null) ? $structure['ungrouped'] : $chapter_rows;
        $has_volume_groups = false;
        foreach ($volumes as $volume) {
            if (hw_story_clay_volume_chapter_count($volume) > 0) {
                $has_volume_groups = true;
                break;
            }
        }

        $reader_key_for_progress = function_exists('hw_tracking_reader_key')
            ? hw_tracking_reader_key()
            : (function_exists('hw_hero_get_reader_key_safe') ? hw_hero_get_reader_key_safe() : '');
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
            $chapter_id_for_state = (int) $row['id'];
            if (!empty($row['is_last_read'])) {
                $row['read_state'] = 'last_read';
            } elseif (!empty($read_chapter_lookup[$chapter_id_for_state])) {
                $row['read_state'] = 'read';
            } else {
                $row['read_state'] = 'unread';
            }
        }
        unset($row);

        return [
            'chapter_rows' => $chapter_rows,
            'volumes' => $volumes,
            'ungrouped' => $ungrouped,
            'has_volume_groups' => $has_volume_groups,
            'has_arc_groups' => !empty($structure['has_arcs']),
            'read_state_by_id' => array_column($chapter_rows, 'read_state', 'id'),
            'toc_total_chapters' => count($chapter_rows),
        ];
    }
}

if (!function_exists('hw_story_clay_detail_cell')) {
    /**
     * @param string $label
     * @param string $value Already escaped text.
     * @return string
     */
    function hw_story_clay_detail_cell($label, $value) {
        if ($value === '') {
            return '';
        }
        return '<div class="hw-story-detail"><dt>' . esc_html($label) . '</dt><dd>' . $value . '</dd></div>';
    }
}

if (!function_exists('hw_story_clay_content_warnings')) {
    /**
     * Content warning labels from the story meta (labels first, term IDs as fallback).
     *
     * @param int $story_id
     * @return string[]
     */
    function hw_story_clay_content_warnings($story_id) {
        $labels = [];
        $raw = get_post_meta($story_id, 'hw_story_content_warnings', true);
        foreach ((array) $raw as $item) {
            if (is_scalar($item) && trim((string) $item) !== '') {
                $labels[] = trim((string) $item);
            }
        }
        if (empty($labels)) {
            $term_ids = array_filter(array_map('absint', (array) get_post_meta($story_id, 'hw_content_warning_term_ids', true)));
            foreach ($term_ids as $term_id) {
                $term = get_term($term_id, 'story_tag');
                if ($term instanceof WP_Term) {
                    $labels[] = $term->name;
                }
            }
        }
        return array_values(array_unique($labels));
    }
}

if (!function_exists('hw_story_clay_badge_seal_spec')) {
    /**
     * Map story achievement keys to Gamification v5 Unified Satin-Heirloom 3D Badge Seals.
     * Mirrors STORY_BADGE_SEALS in frontend/src/shared/story-modal/StoryModalM1c.tsx.
     *
     * @param string $badge_key
     * @return array{label:string,family:string,shape:string,tier:int}|null
     */
    function hw_story_clay_badge_seal_spec($badge_key) {
        static $map = [
            'badge-chapter-10' => ['label' => 'Chapter 10', 'family' => 'author_chapters', 'shape' => 'circle', 'tier' => 2],
            'badge-chapter-100' => ['label' => 'Chapter 100', 'family' => 'author_chapters', 'shape' => 'oct', 'tier' => 4],
            'badge-wordsmith' => ['label' => 'Wordsmith', 'family' => 'author_prompts', 'shape' => 'hex', 'tier' => 3],
            'badge-first-follow' => ['label' => 'First Follow', 'family' => 'author_followers', 'shape' => 'circle', 'tier' => 1],
            'badge-hearth-keeper' => ['label' => 'Hearth Keeper', 'family' => 'reader_community', 'shape' => 'circle', 'tier' => 3],
            'badge-streak-7' => ['label' => '7-Day Streak', 'family' => 'author_writing_streak', 'shape' => 'circle', 'tier' => 2],
            'badge-streak-30' => ['label' => '30-Day Streak', 'family' => 'author_writing_streak', 'shape' => 'oct', 'tier' => 4],
            'badge-genre-hopper' => ['label' => 'Genre Hopper', 'family' => 'reader_explorer', 'shape' => 'circle', 'tier' => 2],
            'badge-early-ember' => ['label' => 'Early Ember', 'family' => 'reader_streak', 'shape' => 'circle', 'tier' => 3],
            'badge-night-owl' => ['label' => 'Night Owl', 'family' => 'author_readers', 'shape' => 'circle', 'tier' => 2],
        ];
        $key = sanitize_key((string) $badge_key);
        return $map[$key] ?? null;
    }
}

if (!function_exists('hw_story_clay_achievements_html')) {
    /**
     * Gamification v5 Satin-Heirloom achievements earned from real story meta.
     * Empty when none are earned.
     *
     * @param int      $story_id
     * @param int|null $chapter_count
     * @return string
     */
    function hw_story_clay_achievements_html($story_id, $chapter_count = null) {
        if (!function_exists('hw_home_pack_badge_keys') || !function_exists('hw_progression_render_faceted_seal')) {
            return '';
        }
        $keys = hw_home_pack_badge_keys((int) $story_id, $chapter_count);
        if (empty($keys)) {
            return '';
        }
        $items = '';
        foreach ($keys as $badge_key) {
            $spec = hw_story_clay_badge_seal_spec((string) $badge_key);
            if ($spec === null) {
                continue;
            }
            $seal = hw_progression_render_faceted_seal($spec['family'], $spec['shape'], $spec['tier'], false, 44);
            $items .= '<li><span class="hw-story-badge__token" tabindex="0">' . $seal . '<span class="screen-reader-text">' . esc_html($spec['label']) . '</span><span class="hw-story-badge__name" aria-hidden="true">' . esc_html($spec['label']) . '</span></span></li>';
        }
        if ($items === '') {
            return '';
        }
        return '<div class="hw-story-achievements"><h3 class="hw-story-about__sub">' . esc_html__('Achievements', 'default') . '</h3><ul class="hw-story-badges" aria-label="' . esc_attr__('Achievements', 'default') . '">' . $items . '</ul></div>';
    }
}

if (!function_exists('hw_story_clay_about_panel')) {
    /**
     * About: Author's Note (dominant, left) + Details rail (right).
     * No synopsis block and no schedule block by design.
     *
     * @param int                  $story_id
     * @param array<string, mixed> $m
     * @return string
     */
    function hw_story_clay_about_panel($story_id, array $m) {
        $note = trim((string) get_post_field('post_content', $story_id));
        $author_id = (int) ($m['author_id'] ?? 0);
        $author_name = $author_id ? get_the_author_meta('display_name', $author_id) : '';
        $author_bio = $author_id ? trim((string) get_the_author_meta('description', $author_id)) : '';
        $author_url = function_exists('hw_profile_url_for_user') ? hw_profile_url_for_user($author_id) : get_author_posts_url($author_id);
        $name_parts = preg_split('/\s+/', trim((string) $author_name)) ?: [];
        $author_initials = strtoupper(mb_substr((string) reset($name_parts), 0, 1));
        if (count($name_parts) > 1) {
            $author_initials .= strtoupper(mb_substr((string) end($name_parts), 0, 1));
        }
        $language = trim((string) get_post_meta($story_id, 'hw_story_language', true));
        $warnings = hw_story_clay_content_warnings($story_id);
        $rating = (float) ($m['rating'] ?? 0);

        $others = $author_id ? get_posts([
            'post_type' => 'story',
            'post_status' => 'publish',
            'author' => $author_id,
            'post__not_in' => [(int) $story_id],
            'posts_per_page' => 2,
            'fields' => 'ids',
            'no_found_rows' => true,
            'orderby' => 'date',
            'order' => 'DESC',
        ]) : [];

        ob_start();
        ?>
        <div class="hw-story-about">
            <div class="hw-story-about__note">
                <h2 class="hw-story-panel__title"><?php esc_html_e('About', 'default'); ?></h2>
                <h3 class="hw-story-about__sub"><?php esc_html_e('Author’s Note', 'default'); ?></h3>
                <?php if ($note !== '') : ?>
                    <div class="hw-content hw-story-about__body"><?php echo wpautop(wp_kses_post($note)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
                <?php else : ?>
                    <p class="hw-empty"><?php esc_html_e('The author has not added a note yet.', 'default'); ?></p>
                <?php endif; ?>
                <?php echo hw_story_clay_achievements_html((int) $story_id, isset($m['chapter_count']) ? (int) $m['chapter_count'] : null); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php if (!empty($warnings)) : ?>
                    <h3 class="hw-story-about__sub"><?php esc_html_e('Content warnings', 'default'); ?></h3>
                    <div class="hw-story-about__chips">
                        <?php foreach ($warnings as $warning) : ?>
                            <span class="md-chip"><?php echo esc_html($warning); ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if (function_exists('hw_reader_codex_story_panel_html')) : echo hw_reader_codex_story_panel_html((int) $story_id); endif; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php if (function_exists('hw_shoutout_render_card_html')) : echo hw_shoutout_render_card_html((int) $story_id, 'story_page'); endif; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php if (function_exists('hw_public_shelves_featured_row_html')) : echo hw_public_shelves_featured_row_html((int) $story_id); endif; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>

            <aside class="hw-story-about__rail" aria-label="<?php echo esc_attr__('Story details', 'default'); ?>">
                <h3 class="hw-story-about__railhead"><?php esc_html_e('Details', 'default'); ?></h3>
                <dl class="hw-story-details">
                    <?php
                    echo hw_story_clay_detail_cell(__('Status', 'default'), esc_html((string) ($m['status_label'] ?? ''))); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo hw_story_clay_detail_cell(__('Language', 'default'), esc_html($language)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo hw_story_clay_detail_cell(__('Chapters', 'default'), esc_html(number_format_i18n((int) $m['chapter_count']))); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo hw_story_clay_detail_cell(__('Words', 'default'), esc_html(number_format_i18n((int) $m['words']))); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo hw_story_clay_detail_cell(__('Avg / ch', 'default'), (int) $m['chapter_count'] > 0 ? esc_html(number_format_i18n((int) $m['avg_words'])) : ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo hw_story_clay_detail_cell(__('Reading time', 'default'), esc_html(hw_format_minutes_label((int) $m['minutes']))); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo hw_story_clay_detail_cell(__('Rating', 'default'), $rating > 0 ? esc_html(hw_hero_clean_score($rating, 1)) : ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo hw_story_clay_detail_cell(__('Started', 'default'), esc_html(get_the_date('j M Y', $story_id))); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo hw_story_clay_detail_cell(__('Updated', 'default'), esc_html(get_the_modified_date('j M Y', $story_id))); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo hw_story_clay_detail_cell(__('Views', 'default'), esc_html(hw_story_clay_compact_count((int) $m['total_views']))); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo hw_story_clay_detail_cell(__('Followers', 'default'), esc_html(number_format_i18n((int) $m['follows']))); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    ?>
                </dl>

                <?php if (!empty($m['tag_terms'])) : ?>
                    <h3 class="hw-story-about__railhead"><?php esc_html_e('Tags', 'default'); ?></h3>
                    <div class="hw-tag-row"><?php echo $m['tag_terms']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
                <?php endif; ?>

                <?php if ($author_name !== '') : ?>
                    <h3 class="hw-story-about__railhead"><?php esc_html_e('The author', 'default'); ?></h3>
                    <div class="hw-story-about__author">
                        <a class="hw-story-about__who" href="<?php echo esc_url($author_url); ?>">
                            <span class="hw-story-about__av" aria-hidden="true"><?php echo esc_html($author_initials); ?></span>
                            <strong><?php echo esc_html($author_name); ?></strong>
                        </a>
                        <?php if ($author_bio !== '') : ?>
                            <p class="hw-story-about__bio"><?php echo esc_html(wp_trim_words($author_bio, 40)); ?></p>
                        <?php endif; ?>
                        <?php foreach ($others as $other_id) : ?>
                            <a class="lnk hw-story-about__more" href="<?php echo esc_url(get_permalink($other_id)); ?>"><?php echo esc_html(get_the_title($other_id)); ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </aside>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_story_clay_score_row')) {
    /**
     * @param string $label
     * @param float  $value 0-100
     * @return string
     */
    function hw_story_clay_score_row($label, $value) {
        $value = max(0, min(100, (float) $value));
        $has = $value > 0;
        return '<div class="hw-story-score' . ($has ? '' : ' is-empty') . '">'
            . '<div class="hw-story-score__row"><span>' . esc_html($label) . '</span><strong>' . ($has ? esc_html((string) round($value)) . '<small>/100</small>' : '&mdash;') . '</strong></div>'
            . '<span class="hw-story-score__bar" aria-hidden="true"><i style="width:' . esc_attr((string) round($value)) . '%"></i></span>'
            . '</div>';
    }
}

if (!function_exists('hw_story_clay_stat_cell')) {
    /**
     * @param string $label
     * @param string $value
     * @param string $sub
     * @return string
     */
    function hw_story_clay_stat_cell($label, $value, $sub = '') {
        return '<div class="hw-story-stat"><span class="hw-story-stat__label">' . esc_html($label) . '</span>'
            . '<strong class="hw-story-stat__value">' . esc_html($value) . '</strong>'
            . ($sub !== '' ? '<span class="hw-story-stat__sub">' . esc_html($sub) . '</span>' : '')
            . '</div>';
    }
}

if (!function_exists('hw_story_clay_stats_panel')) {
    /**
     * Stats: recommend banner, six reader facts, public score family.
     *
     * @param int                  $story_id
     * @param array<string, mixed> $m
     * @return string
     */
    function hw_story_clay_stats_panel($story_id, array $m) {
        $recommend_votes = (int) get_post_meta($story_id, 'recommend_count', true) + (int) get_post_meta($story_id, 'not_recommend_count', true);
        $unique_readers = (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true);
        $unique_week = (int) get_post_meta($story_id, 'hw_recent_unique_reader_count_7d', true);
        $completion = (float) get_post_meta($story_id, 'hw_story_completion_rate', true);
        $wtr = (int) get_post_meta($story_id, 'want_to_read_count', true);
        $rating = (float) $m['rating'];
        $summary = function_exists('hw_stats_public_summary') ? hw_stats_public_summary($story_id) : ['scores' => [], 'rising_alias' => []];
        $rows = [];
        foreach ((array) $summary['scores'] as $score) {
            $rows[] = hw_story_clay_score_row((string) $score['label'], (float) $score['value']);
        }
        if (!empty($summary['rising_alias'])) {
            $rows[] = hw_story_clay_score_row((string) $summary['rising_alias']['label'], (float) $summary['rising_alias']['value']);
        }

        ob_start();
        ?>
        <div class="hw-story-stats">
            <h2 class="hw-story-panel__title"><?php esc_html_e('Stats', 'default'); ?></h2>
            <div class="hw-story-recommend md-well">
                <strong class="hw-story-recommend__pct"><?php echo (float) $m['recommend_percent'] > 0 ? esc_html(hw_hero_clean_score((float) $m['recommend_percent'], 0) . '%') : '&mdash;'; ?></strong>
                <div class="hw-story-recommend__copy">
                    <strong><?php esc_html_e('recommend', 'default'); ?></strong>
                    <span><?php echo esc_html($recommend_votes > 0 ? sprintf(_n('From %s reader recommendation', 'From %s reader recommendations', $recommend_votes, 'default'), number_format_i18n($recommend_votes)) : __('No recommendations yet', 'default')); ?></span>
                </div>
            </div>

            <div class="hw-story-stat-grid md-well">
                <?php
                echo hw_story_clay_stat_cell(__('Average rating', 'default'), $rating > 0 ? hw_hero_clean_score($rating, 1) : '—', (int) $m['rating_count'] > 0 ? sprintf(_n('%s rating', '%s ratings', (int) $m['rating_count'], 'default'), number_format_i18n((int) $m['rating_count'])) : ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo hw_story_clay_stat_cell(__('Unique readers', 'default'), $unique_readers > 0 ? number_format_i18n($unique_readers) : '—', $unique_week > 0 ? sprintf(__('+%s this week', 'default'), number_format_i18n($unique_week)) : ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo hw_story_clay_stat_cell(__('Follows', 'default'), number_format_i18n((int) $m['follows'])); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo hw_story_clay_stat_cell(__('Want to Read saves', 'default'), number_format_i18n($wtr)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo hw_story_clay_stat_cell(__('Completion rate', 'default'), $completion > 0 ? round($completion * 100) . '%' : '—', $completion > 0 ? __('Finished the story', 'default') : ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo hw_story_clay_stat_cell(__('Average reading time', 'default'), hw_format_minutes_label((int) $m['minutes']), sprintf(__('%s total words', 'default'), number_format_i18n((int) $m['words']))); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                ?>
            </div>

            <?php if (!empty($rows)) : ?>
                <h3 class="hw-story-stats__sub"><?php esc_html_e('Public scores', 'default'); ?></h3>
                <div class="hw-story-scores md-well"><?php echo implode('', $rows); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_story_clay_vote_html')) {
    /**
     * Up / net score / down review vote control (same hooks as before).
     *
     * @param int $review_id
     * @param int $net_score
     * @param int $reader_vote
     * @return string
     */
    function hw_story_clay_vote_html($review_id, $net_score, $reader_vote) {
        $up = function_exists('hw_icon') ? hw_icon('chevron-up', 'hw-review-votes__icon') : '▲';
        $down = function_exists('hw_icon') ? hw_icon('chevron-down', 'hw-review-votes__icon') : '▼';
        $btn = static function ($value, $label, $icon, $active) use ($review_id) {
            return '<button type="button" class="hw-review-votes__btn' . ($active ? ' is-active' : '') . '" data-hw-action="vote-review" data-review-id="' . (int) $review_id . '" data-vote-value="' . (int) $value . '" aria-label="' . esc_attr($label) . '">' . $icon . '</button>';
        };
        return '<div class="hw-review-votes" role="group" aria-label="' . esc_attr__('Review votes', 'default') . '">'
            . $btn(1, __('Upvote', 'default'), $up, $reader_vote === 1)
            . '<strong class="hw-review-votes__score" data-hw-review-net-score="' . (int) $review_id . '">' . esc_html((string) (int) $net_score) . '</strong>'
            . $btn(-1, __('Downvote', 'default'), $down, $reader_vote === -1)
            . '</div>';
    }
}

if (!function_exists('hw_story_clay_review_card')) {
    /**
     * @param int                  $story_id
     * @param array<string, mixed> $card    hw_review_cards() row.
     * @param array<string, mixed> $context Optional batch-fetched lookups (reader_vote, chapters_read).
     * @return string
     */
    function hw_story_clay_review_card($story_id, array $card, array $context = []) {
        $review_id = (int) $card['review_id'];
        $overall = (float) $card['overall'];
        $text = (string) $card['text'];
        $user_id = (int) $card['user_id'];
        $name = $user_id ? get_the_author_meta('display_name', $user_id) : __('Hearthwrite Reader', 'default');
        $avatar_url = $user_id ? get_avatar_url($user_id, ['size' => 84]) : '';
        $reader_vote = array_key_exists('reader_vote', $context)
            ? (int) $context['reader_vote']
            : (function_exists('hw_find_review_vote') ? (int) hw_find_review_vote($review_id) : 0);
        $read = array_key_exists('chapters_read', $context)
            ? (int) $context['chapters_read']
            : ($user_id ? (int) hw_hero_user_chapters_read_for_story($story_id, $user_id) : 0);
        $effect = ($user_id && function_exists('hw_cosmetics_username_effect')) ? hw_cosmetics_username_effect($user_id) : '';

        ob_start();
        ?>
        <article class="hw-review-card"
            data-review-id="<?php echo (int) $review_id; ?>"
            data-review-score="<?php echo esc_attr((string) $overall); ?>"
            data-review-date="<?php echo esc_attr((string) strtotime((string) $card['updated_at'])); ?>"
            data-review-helpful="<?php echo (int) $card['net_score']; ?>"
            data-review-written="<?php echo $text !== '' ? '1' : '0'; ?>">
            <header class="hw-review-head">
                <div class="hw-reviewer-mini">
                    <?php if ($user_id && $avatar_url && function_exists('hw_cosmetics_flair_avatar_html')) : ?>
                        <?php echo hw_cosmetics_flair_avatar_html($user_id, $avatar_url, ['class' => 'hw-flair-avatar', 'alt' => $name, 'size' => 42]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php elseif ($avatar_url) : ?>
                        <img src="<?php echo esc_url($avatar_url); ?>" alt="<?php echo esc_attr($name); ?>" loading="lazy">
                    <?php else : ?>
                        <span class="hw-reviewer-mini__fallback" aria-hidden="true"><?php echo esc_html(strtoupper(mb_substr($name, 0, 1))); ?></span>
                    <?php endif; ?>
                    <div>
                        <strong<?php echo $effect !== '' ? ' class="hw-uname--' . esc_attr(sanitize_html_class($effect)) . '"' : ''; ?>><?php echo esc_html($name); ?></strong>
                        <?php
                        if ($user_id && function_exists('hw_cosmetics_render_badge')) {
                            echo hw_cosmetics_render_badge($user_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        }
                        ?>
                        <small><?php echo esc_html((string) $card['date_label']); ?><?php echo $read > 0 ? ' &middot; ' . esc_html(sprintf(_n('%s chapter read', '%s chapters read', $read, 'default'), number_format_i18n($read))) : ''; ?></small>
                    </div>
                </div>
                <div class="hw-review-score" aria-label="<?php echo esc_attr(sprintf(__('%s out of 5', 'default'), hw_hero_clean_score($overall))); ?>"><?php echo hw_hero_star_text($overall); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
            </header>
            <?php if ($text !== '') :
                $safe_review_html = wp_kses_post($text);
                if (function_exists('hw_format_inline_spoilers_html')) {
                    $safe_review_html = hw_format_inline_spoilers_html($safe_review_html, true);
                }
                ?>
                <p class="hw-review-text"><?php echo $safe_review_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized via wp_kses_post + escaped spoiler button wrapper ?></p>
            <?php else : ?>
                <p class="hw-review-text hw-empty"><?php esc_html_e('This reader left a rating without a written review.', 'default'); ?></p>
            <?php endif; ?>
            <?php
            $author_reply_html = trim((string) ($card['author_reply_html'] ?? ''));
            $author_reply_date = (string) ($card['author_reply_date_label'] ?? '');
            if ($author_reply_html !== '') :
                ?>
                <div class="hw-review-author-reply md-well" data-hw-author-reply>
                    <header class="hw-review-author-reply__head">
                        <strong><?php esc_html_e('Author response', 'default'); ?></strong>
                        <?php if ($author_reply_date !== '') : ?>
                            <small><?php echo esc_html($author_reply_date); ?></small>
                        <?php endif; ?>
                    </header>
                    <div class="hw-review-author-reply__body"><?php echo wpautop(wp_kses_post($author_reply_html)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized via wp_kses_post ?></div>
                </div>
            <?php endif; ?>
            <footer class="hw-review-footer"><?php echo hw_story_clay_vote_html($review_id, (int) $card['net_score'], $reader_vote); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></footer>
        </article>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_story_clay_star_slider')) {
    /**
     * Star slider (initStars() binds [data-hw-star-slider]).
     *
     * @param string $target overall|story|characters|worldbuilding|writing|pacing
     * @param bool   $small
     * @return string
     */
    function hw_story_clay_star_slider($target, $small = false) {
        $buttons = '';
        for ($i = 1; $i <= 5; $i++) {
            $buttons .= '<button type="button" data-star="' . $i . '" aria-label="' . esc_attr(sprintf(_n('%d star', '%d stars', $i, 'default'), $i)) . '">' . "\u{2605}" . '</button>';
        }
        return '<div class="hw-star-slider' . ($small ? ' hw-star-slider-small' : '') . '" data-hw-star-slider data-target="' . esc_attr($target) . '" data-value="5">'
            . $buttons . '<strong data-hw-star-value="' . esc_attr($target) . '">5</strong></div>';
    }
}

if (!function_exists('hw_story_clay_review_form')) {
    /**
     * Inline composer (replaces the review modal; same form hooks and fields).
     *
     * @param int $story_id
     * @return string
     */
    function hw_story_clay_review_form($story_id) {
        $advanced = [
            'story' => __('Story', 'default'),
            'characters' => __('Characters', 'default'),
            'worldbuilding' => __('Worldbuilding', 'default'),
            'writing' => __('Writing', 'default'),
            'pacing' => __('Pacing', 'default'),
        ];
        ob_start();
        ?>
        <form class="hw-review-form hw-story-composer md-well" data-hw-review-form>
            <h3 class="hw-story-composer__title"><?php esc_html_e('Write your own review', 'default'); ?></h3>
            <input type="hidden" name="story_id" value="<?php echo esc_attr((string) $story_id); ?>">
            <div class="hw-story-composer__row">
                <span class="hw-story-composer__label"><?php esc_html_e('Your rating', 'default'); ?></span>
                <input type="hidden" name="interaction_rating_overall" value="5" data-hw-star-input="overall">
                <?php echo hw_story_clay_star_slider('overall'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
            <div class="hw-story-composer__row">
                <span class="hw-story-composer__label"><?php esc_html_e('Would you recommend it?', 'default'); ?></span>
                <div class="hw-recommend-choice lib-seg">
                    <label><input type="radio" name="interaction_recommend" value="1"><span class="hw-recommend-option"><?php esc_html_e('Yes', 'default'); ?></span></label>
                    <label><input type="radio" name="interaction_recommend" value="0"><span class="hw-recommend-option"><?php esc_html_e('No', 'default'); ?></span></label>
                </div>
            </div>
            <label class="hw-story-composer__field">
                <span class="hw-story-composer__label"><?php esc_html_e('Your review', 'default'); ?></span>
                <textarea name="interaction_review" rows="4" placeholder="<?php echo esc_attr__('What stayed with you after reading? Tell other readers what to expect, without spoilers.', 'default'); ?>"></textarea>
            </label>
            <details class="hw-advanced-review">
                <summary><?php esc_html_e('Rate in detail', 'default'); ?></summary>
                <div class="hw-advanced-star-grid">
                    <?php foreach ($advanced as $slug => $label) : ?>
                        <div class="hw-star-slider-group hw-star-slider-group-small">
                            <label><?php echo esc_html($label); ?></label>
                            <input type="hidden" name="interaction_rating_<?php echo esc_attr($slug); ?>" value="5" data-hw-star-input="<?php echo esc_attr($slug); ?>">
                            <?php echo hw_story_clay_star_slider($slug, true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </details>
            <div class="hw-story-composer__foot">
                <button class="cbtn sm" type="button" data-hw-insert-spoiler><?php esc_html_e('Spoiler tag', 'default'); ?></button>
                <button class="cbtn pri" type="submit"><?php esc_html_e('Write a review', 'default'); ?></button>
                <p class="hw-form-message" data-hw-review-message></p>
            </div>
        </form>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_story_clay_query_reviews')) {
    /**
     * Paginated, sorted, and filtered story review cards using hw_review_cards().
     *
     * @param int    $story_id
     * @param int    $page
     * @param int    $per_page Default 10, max 25.
     * @param string $sort     helpful|recent|critical|rating
     * @param string $filter   all|written|positive
     * @return array{
     *   cards: array<int, array<string, mixed>>,
     *   page: int,
     *   per_page: int,
     *   sort: string,
     *   filter: string,
     *   total: int,
     *   has_more: bool,
     *   next_page: int|null
     * }
     */
    function hw_story_clay_query_reviews($story_id, $page = 1, $per_page = 10, $sort = 'helpful', $filter = 'all') {
        $story_id = absint($story_id);
        $page = max(1, (int) $page);
        $per_page = (int) $per_page;
        if ($per_page <= 0) {
            $per_page = 10;
        }
        $per_page = max(1, min(25, $per_page));

        $sort = sanitize_key((string) $sort);
        if (!in_array($sort, ['helpful', 'recent', 'critical', 'rating'], true)) {
            $sort = 'helpful';
        }
        $filter = sanitize_key((string) $filter);
        if (!in_array($filter, ['all', 'written', 'positive'], true)) {
            $filter = 'all';
        }

        $all = ($story_id > 0 && function_exists('hw_review_cards'))
            ? hw_review_cards($story_id, PHP_INT_MAX, $sort === 'recent' ? 'recent' : 'score')
            : [];

        $filtered = [];
        foreach ($all as $card) {
            if ($filter === 'written' && trim((string) ($card['text'] ?? '')) === '') {
                continue;
            }
            if ($filter === 'positive' && (float) ($card['overall'] ?? 0) < 4.0) {
                continue;
            }
            $filtered[] = $card;
        }

        if ($sort === 'recent') {
            usort($filtered, static function ($a, $b) {
                return strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? ''));
            });
        } elseif ($sort === 'critical') {
            usort($filtered, static function ($a, $b) {
                $cmp = ((float) ($a['overall'] ?? 0)) <=> ((float) ($b['overall'] ?? 0));
                if ($cmp !== 0) {
                    return $cmp;
                }
                return strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? ''));
            });
        } elseif ($sort === 'rating') {
            usort($filtered, static function ($a, $b) {
                $cmp = ((float) ($b['overall'] ?? 0)) <=> ((float) ($a['overall'] ?? 0));
                if ($cmp !== 0) {
                    return $cmp;
                }
                return strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? ''));
            });
        } else {
            usort($filtered, static function ($a, $b) {
                return [(int) ($b['net_score'] ?? 0), (string) ($b['updated_at'] ?? '')]
                    <=> [(int) ($a['net_score'] ?? 0), (string) ($a['updated_at'] ?? '')];
            });
        }

        $total = count($filtered);
        $offset = ($page - 1) * $per_page;
        $slice = array_slice($filtered, $offset, $per_page);
        $has_more = ($offset + count($slice)) < $total;

        return [
            'cards' => $slice,
            'page' => $page,
            'per_page' => $per_page,
            'sort' => $sort,
            'filter' => $filter,
            'total' => $total,
            'has_more' => $has_more,
            'next_page' => $has_more ? ($page + 1) : null,
        ];
    }
}

if (!function_exists('hw_story_clay_render_review_cards_batch')) {
    /**
     * Batch-prefetch votes and chapters-read counts, then render Clay review cards
     * through hw_story_clay_review_card().
     *
     * @param int                              $story_id
     * @param array<int, array<string, mixed>> $cards
     * @return array{html:string,cards_html:list<string>}
     */
    function hw_story_clay_render_review_cards_batch($story_id, array $cards) {
        $story_id = absint($story_id);
        $votes_by_review = [];
        $chapters_read_by_user = [];
        if (!empty($cards)) {
            global $wpdb;
            $review_ids = array_values(array_unique(array_filter(array_map('absint', array_column($cards, 'review_id')))));
            $reviewer_uids = array_values(array_unique(array_filter(array_map('absint', array_column($cards, 'user_id')))));
            if (!empty($reviewer_uids) && function_exists('cache_users')) {
                cache_users($reviewer_uids);
            }
            // Batch-fetch current reader's review votes in one IN (...) query (skip cookieless guests).
            $reader_key = is_user_logged_in()
                ? ('user_' . get_current_user_id())
                : (!empty($_COOKIE['hw_guest_key']) ? sanitize_text_field(wp_unslash((string) $_COOKIE['hw_guest_key'])) : '');
            if ($reader_key !== '' && !empty($review_ids) && isset($wpdb)) {
                $votes_tbl = function_exists('hw_table_name') ? hw_table_name('hw_review_votes') : ($wpdb->prefix . 'hw_review_votes');
                $ph = implode(',', array_fill(0, count($review_ids), '%d'));
                $params = array_merge([$votes_tbl, $reader_key], $review_ids);
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic IN (...) placeholders bound via $params.
                $vrows = $wpdb->get_results($wpdb->prepare("SELECT review_id, vote_value FROM %i WHERE reader_key = %s AND review_id IN ({$ph})", $params), ARRAY_A);
                foreach ($vrows ?: [] as $vr) {
                    $votes_by_review[(int) $vr['review_id']] = (int) $vr['vote_value'];
                }
            }
            // Batch-fetch reviewer chapters-read counts from hw_tracking_state in one GROUP BY query.
            if (!empty($reviewer_uids) && isset($wpdb)) {
                $state_tbl = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_state') : ($wpdb->prefix . 'hw_tracking_state');
                $reader_keys = array_map(static function ($u) { return 'user_' . (int) $u; }, $reviewer_uids);
                $ph = implode(',', array_fill(0, count($reader_keys), '%s'));
                $params = array_merge([$state_tbl, $story_id], $reader_keys);
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic IN (...) placeholders bound via $params.
                $rrows = $wpdb->get_results($wpdb->prepare("SELECT reader_key, COUNT(DISTINCT chapter_id) AS cnt FROM %i WHERE story_id = %d AND chapter_id > 0 AND (opened_at IS NOT NULL OR completed = 1) AND reader_key IN ({$ph}) GROUP BY reader_key", $params), ARRAY_A);
                foreach ($rrows ?: [] as $rr) {
                    $rk = (string) ($rr['reader_key'] ?? '');
                    if (strpos($rk, 'user_') === 0) {
                        $chapters_read_by_user[(int) substr($rk, 5)] = (int) ($rr['cnt'] ?? 0);
                    }
                }
            }
        }

        $cards_html = [];
        foreach ($cards as $card) {
            $rid = (int) ($card['review_id'] ?? 0);
            $ruid = (int) ($card['user_id'] ?? 0);
            $cards_html[] = hw_story_clay_review_card($story_id, $card, [
                'reader_vote' => $votes_by_review[$rid] ?? 0,
                'chapters_read' => $ruid > 0 ? ($chapters_read_by_user[$ruid] ?? 0) : 0,
            ]);
        }

        return [
            'html' => implode('', $cards_html),
            'cards_html' => $cards_html,
        ];
    }
}

if (!function_exists('hw_ajax_get_story_reviews')) {
    /**
     * Paginated story reviews AJAX endpoint returning rendered Clay review cards.
     *
     * @return void
     */
    function hw_ajax_get_story_reviews() {
        check_ajax_referer('hw_story_nonce', 'nonce');

        $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
        if ($story_id <= 0 || get_post_type($story_id) !== 'story' || get_post_status($story_id) !== 'publish') {
            wp_send_json_error(['message' => __('Invalid story.', 'default')], 400);
        }

        $page = isset($_POST['page']) ? absint($_POST['page']) : 1;
        $per_page = isset($_POST['per_page']) ? absint($_POST['per_page']) : 10;
        $sort = isset($_POST['sort']) ? sanitize_key(wp_unslash((string) $_POST['sort'])) : 'helpful';
        $filter = isset($_POST['filter']) ? sanitize_key(wp_unslash((string) $_POST['filter'])) : 'all';

        $result = hw_story_clay_query_reviews($story_id, $page, $per_page, $sort, $filter);
        $rendered = hw_story_clay_render_review_cards_batch($story_id, $result['cards']);

        wp_send_json_success([
            'html' => $rendered['html'],
            'cards_html' => $rendered['cards_html'],
            'page' => $result['page'],
            'per_page' => $result['per_page'],
            'sort' => $result['sort'],
            'filter' => $result['filter'],
            'has_more' => $result['has_more'],
            'next_page' => $result['next_page'],
            'total' => $result['total'],
        ]);
    }
}
add_action('wp_ajax_hw_get_story_reviews', 'hw_ajax_get_story_reviews');
add_action('wp_ajax_nopriv_hw_get_story_reviews', 'hw_ajax_get_story_reviews');

if (!function_exists('hw_story_clay_reviews_panel')) {
    /**
     * Reviews: rating block, composer, written reviews with up/down + net score.
     *
     * @param int                  $story_id
     * @param array<string, mixed> $m
     * @return string
     */
    function hw_story_clay_reviews_panel($story_id, array $m) {
        $initial_page = hw_story_clay_query_reviews((int) $story_id, 1, 10, 'helpful', 'all');
        $cards = $initial_page['cards'];
        $total_reviews = (int) $initial_page['total'];
        $has_more_reviews = !empty($initial_page['has_more']);
        $next_reviews_page = $initial_page['next_page'] ?? 2;
        $rating = (float) $m['rating'];
        $count = (int) $m['rating_count'];
        $star_counts = function_exists('hw_review_store_star_counts')
            ? hw_review_store_star_counts((int) $story_id)
            : [];
        $star_total = array_sum($star_counts);
        $bars = array_filter((array) ($m['bar_rows'] ?? []), static function ($score, $label) {
            return $label !== 'Overall' && (float) $score > 0;
        }, ARRAY_FILTER_USE_BOTH);
        $sorts = ['helpful' => __('Helpful', 'default'), 'recent' => __('Newest', 'default'), 'critical' => __('Critical', 'default')];

        ob_start();
        ?>
        <div class="hw-story-reviews">
            <h2 class="hw-story-panel__title"><?php esc_html_e('Reviews', 'default'); ?></h2>
            <div class="hw-story-reviews__top">
                <section class="hw-story-rating" aria-label="<?php echo esc_attr__('Reader rating', 'default'); ?>">
                    <h3 class="hw-story-reviews__sub"><?php esc_html_e('Reader rating', 'default'); ?></h3>
                    <div class="hw-story-rating__head">
                        <strong class="hw-story-rating__score"><?php echo $rating > 0 ? esc_html(hw_hero_clean_score($rating, 1)) : '&mdash;'; ?></strong>
                        <div class="hw-story-rating__meta">
                            <?php echo hw_hero_star_text($rating); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <span><?php echo esc_html(sprintf(_n('%s rating', '%s ratings', $count, 'default'), number_format_i18n($count))); ?></span>
                        </div>
                    </div>
                    <?php if ($star_total > 0) : ?>
                        <div class="hw-rating-bars hw-rating-bars--stars" aria-label="<?php echo esc_attr__('Rating distribution', 'default'); ?>">
                            <?php foreach ($star_counts as $stars => $star_n) :
                                $pct = $star_total > 0 ? (($star_n / $star_total) * 100) : 0;
                                ?>
                                <div class="hw-rating-bar-row">
                                    <span><?php echo esc_html(sprintf(
                                        /* translators: %d: star rating 5–1 */
                                        _n('%d star', '%d stars', (int) $stars, 'default'),
                                        (int) $stars
                                    )); ?></span>
                                    <span class="hw-rating-bar"><i style="width:<?php echo esc_attr((string) max(0, min(100, $pct))); ?>%"></i></span>
                                    <strong><?php echo esc_html(number_format_i18n($star_n)); ?></strong>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php elseif (!empty($bars)) : ?>
                        <div class="hw-rating-bars">
                            <?php foreach ($bars as $label => $score) : ?>
                                <div class="hw-rating-bar-row">
                                    <span><?php echo esc_html($label); ?></span>
                                    <span class="hw-rating-bar"><i style="width:<?php echo esc_attr((string) max(0, min(100, ((float) $score / 5) * 100))); ?>%"></i></span>
                                    <strong><?php echo esc_html(hw_hero_clean_score((float) $score, 1)); ?></strong>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
                <?php echo hw_story_clay_review_form($story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>

            <div class="hw-story-reviews__bar">
                <h3 class="hw-story-reviews__sub"><?php esc_html_e('Written reviews', 'default'); ?></h3>
                <div class="hw-story-reviews__sort lib-seg" role="group" aria-label="<?php echo esc_attr__('Sort reviews', 'default'); ?>">
                    <?php foreach ($sorts as $key => $label) : ?>
                        <button type="button" class="<?php echo $key === 'helpful' ? 'is-active' : ''; ?>" data-hw-action="set-review-sort" data-review-sort="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="hw-review-list" data-hw-review-list data-review-page="1" data-review-per-page="10" data-review-total="<?php echo esc_attr((string) $total_reviews); ?>">
                <?php
                if (!empty($cards)) {
                    $rendered = hw_story_clay_render_review_cards_batch((int) $story_id, $cards);
                    echo $rendered['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                } else {
                    ?>
                    <p class="hw-empty"><?php esc_html_e('No reviews yet.', 'default'); ?></p>
                    <?php
                }
                ?>
            </div>
            <div class="hw-review-list__more" data-hw-reviews-more<?php echo $has_more_reviews ? '' : ' hidden'; ?>>
                <button
                    type="button"
                    class="cbtn"
                    data-hw-action="load-more-reviews"
                    data-next-page="<?php echo esc_attr((string) $next_reviews_page); ?>"
                ><?php esc_html_e('Load more reviews', 'default'); ?></button>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_story_clay_enqueue')) {
    /**
     * Story page behaviors that are not part of the legacy story script:
     * chapter pager, Share, Tip. Loads after the story frontend script.
     *
     * @return void
     */
    function hw_story_clay_enqueue() {
        if (!function_exists('is_singular') || !is_singular('story') || !function_exists('kchw_hw_child_asset_uri')) {
            return;
        }
        wp_enqueue_script(
            'kchw-hw-story-clay',
            kchw_hw_child_asset_uri('JS/HearthWriteStoryClay.js'),
            wp_script_is('kchw-hw-story-frontend', 'registered') ? ['kchw-hw-story-frontend'] : [],
            kchw_hw_child_asset_ver('JS/HearthWriteStoryClay.js'),
            true
        );
    }
}
add_action('wp_enqueue_scripts', 'hw_story_clay_enqueue', 102);
