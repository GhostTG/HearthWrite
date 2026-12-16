<?php
/**
 * Story page (clay S5): Community tab — thread list + side rail matching the
 * s5-tab-community lock shot. Uses only live community topic data (no new
 * endpoints). "From the author" is omitted: there is no dedicated author-note
 * field for the story community rail.
 *
 * @see docs/story-page-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_story_clay_community_initials')) {
    /**
     * Up to three initials from a display name (shot avatar circles).
     *
     * @param string $name
     * @return string
     */
    function hw_story_clay_community_initials($name) {
        $name = trim(wp_strip_all_tags((string) $name));
        if ($name === '') {
            return '?';
        }
        $parts = preg_split('/\s+/u', $name) ?: [];
        $chars = [];
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            $chars[] = function_exists('mb_substr')
                ? mb_strtoupper(mb_substr($part, 0, 1))
                : strtoupper(substr($part, 0, 1));
            if (count($chars) >= 3) {
                break;
            }
        }
        if (!$chars) {
            return '?';
        }
        return implode('', $chars);
    }
}

if (!function_exists('hw_story_clay_community_relative')) {
    /**
     * Relative time label for last reply / activity.
     *
     * @param string $mysql_datetime
     * @return string Empty when unparseable.
     */
    function hw_story_clay_community_relative($mysql_datetime) {
        $mysql_datetime = trim((string) $mysql_datetime);
        if ($mysql_datetime === '' || $mysql_datetime === '0000-00-00 00:00:00') {
            return '';
        }
        $ts = strtotime($mysql_datetime);
        if (!$ts) {
            return '';
        }
        return (string) human_time_diff($ts, current_time('timestamp'));
    }
}

if (!function_exists('hw_story_clay_community_panel')) {
    /**
     * Clay Community tab markup for a story.
     *
     * @param int $story_id
     * @return string
     */
    function hw_story_clay_community_panel($story_id) {
        $story_id = (int) $story_id;
        if ($story_id <= 0) {
            return '';
        }

        if (function_exists('hw_community_load_php_render')) {
            hw_community_load_php_render();
        }

        $topics = function_exists('hw_community_list_topics')
            ? hw_community_list_topics('story', $story_id, 30)
            : [];
        $space_url = function_exists('hw_community_space_url')
            ? hw_community_space_url('story', $story_id)
            : get_permalink($story_id);
        $rules = function_exists('hw_community_rules')
            ? hw_community_rules('story', $story_id)
            : [];

        $total_story_chapters = function_exists('hw_home_get_story_chapter_count')
            ? max(0, (int) hw_home_get_story_chapter_count($story_id))
            : 0;
        $viewer_completed_ch = function_exists('hw_hero_reader_completed_chapters_for_story')
            ? max(0, (int) hw_hero_reader_completed_chapters_for_story($story_id))
            : 0;
        $has_spoiler_threads = false;
        foreach ($topics as $t_probe) {
            if (((int) ($t_probe['spoiler_chapter'] ?? 0) > 0) || ((string) ($t_probe['tag'] ?? '') === 'spoiler')) {
                $has_spoiler_threads = true;
                break;
            }
        }
        $guard_default_on = $has_spoiler_threads && ($total_story_chapters === 0 || $viewer_completed_ch < $total_story_chapters);
        $guard_label = $viewer_completed_ch > 0
            ? sprintf(/* translators: %d: reader chapter progress */ __('Hide spoilers past Ch. %d', 'default'), $viewer_completed_ch)
            : __('Hide spoiler threads', 'default');

        ob_start();
        ?>
        <div
            class="hw-story-community"
            data-hw-story-community
            data-reader-chapter="<?php echo esc_attr((string) $viewer_completed_ch); ?>"
            data-spoiler-guard="<?php echo $guard_default_on ? '1' : '0'; ?>"
        >
            <div class="hw-story-community__main">
                <div class="hw-story-community__head">
                    <h2 class="hw-story-panel__title"><?php esc_html_e('Community', 'default'); ?></h2>
                    <?php if ($has_spoiler_threads) : ?>
                        <button
                            type="button"
                            class="cbtn sm hw-story-community__spoiler-guard<?php echo $guard_default_on ? ' is-active' : ''; ?>"
                            data-hw-spoiler-filter
                            aria-pressed="<?php echo $guard_default_on ? 'true' : 'false'; ?>"
                        >
                            <?php echo esc_html($guard_label); ?>
                        </button>
                    <?php endif; ?>
                </div>
                <div class="hw-story-community__sort lib-seg" role="group" aria-label="<?php echo esc_attr__('Sort topics', 'default'); ?>">
                    <button type="button" class="is-active" data-hw-community-sort="active" aria-pressed="true"><?php esc_html_e('Active', 'default'); ?></button>
                    <button type="button" data-hw-community-sort="new" aria-pressed="false"><?php esc_html_e('New', 'default'); ?></button>
                    <button type="button" data-hw-community-sort="top" aria-pressed="false"><?php esc_html_e('Top', 'default'); ?></button>
                </div>

                <?php if (!$topics) : ?>
                    <p class="hw-empty"><?php esc_html_e('No topics yet — start the first Community topic for this story.', 'default'); ?></p>
                <?php else : ?>
                    <ul class="hw-story-community__list" data-hw-community-list>
                        <?php foreach ($topics as $topic) :
                            $tid = (int) ($topic['id'] ?? 0);
                            $url = $tid > 0 ? add_query_arg('hw_topic', $tid, $space_url) : $space_url;
                            $author = (string) ($topic['author_name'] ?? '');
                            $replies = (int) ($topic['reply_count'] ?? 0);
                            $kind = sanitize_key((string) ($topic['topic_kind'] ?? 'discussion'));
                            $pinned = ($kind === 'announcement');
                            $tag_slug = sanitize_key((string) ($topic['tag'] ?? ''));
                            $tag_label = trim((string) ($topic['tag_label'] ?? ''));
                            $spoiler_ch = max(0, (int) ($topic['spoiler_chapter'] ?? 0));
                            $is_spoiler_beyond = ($spoiler_ch > 0 && $spoiler_ch > $viewer_completed_ch)
                                || ($spoiler_ch === 0 && $tag_slug === 'spoiler' && ($total_story_chapters === 0 || $viewer_completed_ch < $total_story_chapters));
                            $masked_init = $guard_default_on && $is_spoiler_beyond;
                            $created_ts = !empty($topic['created_at']) ? (int) strtotime((string) $topic['created_at']) : 0;
                            $active_ts = !empty($topic['last_activity_at']) ? (int) strtotime((string) $topic['last_activity_at']) : 0;
                            $score = (int) ($topic['score'] ?? 0);
                            $last_rel = hw_story_clay_community_relative((string) ($topic['last_activity_at'] ?? ''));
                            $meta_bits = [];
                            if ($author !== '') {
                                $meta_bits[] = sprintf(
                                    /* translators: %s: topic starter display name */
                                    __('Started by %s', 'default'),
                                    $author
                                );
                            }
                            if ($last_rel !== '') {
                                $meta_bits[] = sprintf(
                                    /* translators: %s: human_time_diff string */
                                    __('last reply %s ago', 'default'),
                                    $last_rel
                                );
                            }
                            ?>
                            <li
                                class="hw-story-community__row<?php echo $pinned ? ' is-pinned' : ''; ?><?php echo $masked_init ? ' is-spoiler-masked' : ''; ?>"
                                data-sort-active="<?php echo esc_attr((string) $active_ts); ?>"
                                data-sort-new="<?php echo esc_attr((string) $created_ts); ?>"
                                data-sort-top="<?php echo esc_attr((string) max($score, $replies)); ?>"
                                data-spoiler-chapter="<?php echo esc_attr((string) $spoiler_ch); ?>"
                                data-spoiler-tag="<?php echo $tag_slug === 'spoiler' ? '1' : '0'; ?>"
                            >
                                <span class="hw-story-community__avatar" aria-hidden="true"><?php echo esc_html(hw_story_clay_community_initials($author)); ?></span>
                                <div class="hw-story-community__body">
                                    <div class="hw-story-community__headline">
                                        <a class="hw-story-community__title" href="<?php echo esc_url($url); ?>"><?php echo esc_html((string) ($topic['title'] ?? '')); ?></a>
                                        <?php if ($pinned) : ?>
                                            <span class="hw-story-community__badge"><?php esc_html_e('Pinned', 'default'); ?></span>
                                        <?php endif; ?>
                                        <?php if ($spoiler_ch > 0) : ?>
                                            <span class="hw-story-community__badge hw-story-community__badge--spoiler"><?php echo esc_html(sprintf(__('Ch. %d spoilers', 'default'), $spoiler_ch)); ?></span>
                                        <?php endif; ?>
                                        <?php if ($tag_label !== '' && !($spoiler_ch > 0 && $tag_slug === 'spoiler')) : ?>
                                            <span class="hw-story-community__badge hw-story-community__badge--tag"><?php echo esc_html($tag_label); ?></span>
                                        <?php endif; ?>
                                        <?php if ($is_spoiler_beyond) : ?>
                                            <button type="button" class="hw-story-community__unmask" data-hw-unmask-thread><?php esc_html_e('Show thread', 'default'); ?></button>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($meta_bits) : ?>
                                        <p class="hw-story-community__meta"><?php echo esc_html(implode(' · ', $meta_bits)); ?></p>
                                    <?php endif; ?>
                                </div>
                                <div class="hw-story-community__replies" aria-label="<?php echo esc_attr(sprintf(_n('%d reply', '%d replies', $replies, 'default'), $replies)); ?>">
                                    <strong><?php echo esc_html(number_format_i18n($replies)); ?></strong>
                                    <span><?php echo esc_html(_n('reply', 'replies', $replies, 'default')); ?></span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <aside class="hw-story-community__rail" aria-label="<?php echo esc_attr__('Community actions', 'default'); ?>">
                <a class="hw-story-community__start cbtn" href="<?php echo esc_url($space_url); ?>"><?php esc_html_e('Start a thread', 'default'); ?></a>
                <?php if (!empty($rules)) : ?>
                    <section class="hw-story-community__card">
                        <h3 class="hw-story-community__card-title"><?php esc_html_e('Community guidelines', 'default'); ?></h3>
                        <ul class="hw-story-community__rules">
                            <?php foreach ($rules as $rule) : ?>
                                <li><?php echo esc_html((string) $rule); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endif; ?>
            </aside>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
