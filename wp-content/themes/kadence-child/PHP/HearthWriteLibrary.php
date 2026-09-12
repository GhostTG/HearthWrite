<?php
/**
 * Reader library: continue reading, shelf statuses, custom lists, recent history.
 * Shortcode: [hearthwrite_library]
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_library_continue_items')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_library_continue_items($reader_key, $limit = 12) {
        $limit = max(1, min(40, (int) $limit));
        $items = [];
        $seen = [];
        $reader_key = sanitize_text_field((string) $reader_key);
        if ($reader_key === '') {
            return $items;
        }
        global $wpdb;

        // Prefer chapter_progress interactions (same signal as homepage continue card).
        if (function_exists('hw_table_name')) {
            $tbl = hw_table_name('hw_reader_interactions');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT story_id, updated_at FROM {$tbl}
                     WHERE reader_key=%s AND interaction_type='chapter_progress' AND story_id>0
                     ORDER BY updated_at DESC LIMIT %d",
                    $reader_key,
                    $limit
                ), ARRAY_A);
                foreach ($rows ?: [] as $row) {
                    $sid = (int) $row['story_id'];
                    if ($sid <= 0 || isset($seen[$sid]) || get_post_type($sid) !== 'story') {
                        continue;
                    }
                    $seen[$sid] = true;
                    $items[] = [
                        'story_id' => $sid,
                        'title' => get_the_title($sid),
                        'url' => function_exists('hw_get_continue_reading_url') ? hw_get_continue_reading_url($sid) : get_permalink($sid),
                        'permalink' => get_permalink($sid),
                        'last_at' => (string) ($row['updated_at'] ?? ''),
                    ];
                }
            }
        }

        if (count($items) >= $limit) {
            return array_slice($items, 0, $limit);
        }

        // Fallback: recent tracking state rows for this reader.
        if (!function_exists('hw_tracking_table') || !function_exists('hw_get_continue_reading_url')) {
            return $items;
        }
        $tbl = hw_tracking_table('hw_tracking_state');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return $items;
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT story_id, MAX(last_opened_at) AS last_at FROM {$tbl}
             WHERE reader_key=%s AND story_id>0
             GROUP BY story_id ORDER BY last_at DESC LIMIT %d",
            $reader_key,
            $limit
        ), ARRAY_A);
        foreach ($rows ?: [] as $row) {
            $sid = (int) $row['story_id'];
            if ($sid <= 0 || isset($seen[$sid]) || get_post_type($sid) !== 'story') {
                continue;
            }
            $seen[$sid] = true;
            $items[] = [
                'story_id' => $sid,
                'title' => get_the_title($sid),
                'url' => hw_get_continue_reading_url($sid),
                'permalink' => get_permalink($sid),
                'last_at' => (string) ($row['last_at'] ?? ''),
            ];
            if (count($items) >= $limit) {
                break;
            }
        }
        return $items;
    }
}

if (!function_exists('hw_library_history_items')) {
    function hw_library_history_items($reader_key, $limit = 20) {
        $limit = max(1, min(50, (int) $limit));
        if (!function_exists('hw_tracking_table')) {
            return [];
        }
        global $wpdb;
        $tbl = hw_tracking_table('hw_tracking_events');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return [];
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT story_id, MAX(created_at) AS last_at FROM {$tbl}
             WHERE reader_key=%s AND event_type='open' AND story_id>0
             GROUP BY story_id ORDER BY last_at DESC LIMIT %d",
            $reader_key,
            $limit
        ), ARRAY_A);
        $out = [];
        foreach ($rows ?: [] as $row) {
            $sid = (int) $row['story_id'];
            if ($sid <= 0 || get_post_type($sid) !== 'story') {
                continue;
            }
            $out[] = [
                'story_id' => $sid,
                'title' => get_the_title($sid),
                'permalink' => get_permalink($sid),
                'continue_url' => function_exists('hw_get_continue_reading_url') ? hw_get_continue_reading_url($sid) : get_permalink($sid),
                'last_at' => (string) ($row['last_at'] ?? ''),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_library_shelf_groups')) {
    function hw_library_shelf_groups($reader_key) {
        $statuses = ['currently_reading', 'want_to_read', 'completed', 'on_hold', 'dropped'];
        $groups = [];
        foreach ($statuses as $st) {
            $groups[$st] = [];
        }
        if (!function_exists('hw_table_name')) {
            return $groups;
        }
        global $wpdb;
        $tbl = hw_table_name('hw_reader_interactions');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return $groups;
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT story_id, interaction_value FROM {$tbl}
             WHERE reader_key=%s AND interaction_type='reader_status' LIMIT 500",
            $reader_key
        ), ARRAY_A);
        foreach ($rows ?: [] as $row) {
            $st = sanitize_key((string) $row['interaction_value']);
            $sid = (int) $row['story_id'];
            if (!isset($groups[$st]) || $sid <= 0 || get_post_type($sid) !== 'story') {
                continue;
            }
            $groups[$st][] = hw_library_story_book($sid);
        }
        return $groups;
    }
}

if (!function_exists('hw_library_cover_is_generic')) {
    /**
     * Treat empty URLs and platform stock book icons as missing covers.
     * (Stock red-book PNGs read as broken art once cropped/zoomed.)
     */
    function hw_library_cover_is_generic($url) {
        $url = strtolower((string) $url);
        if ($url === '') {
            return true;
        }
        $needles = [
            'generic-book-placeholder',
            'generic-book',
            'book-placeholder',
            'via.placeholder.com',
            'placehold.co',
            'placekitten.com',
            'picsum.photos',
        ];
        foreach ($needles as $needle) {
            if (strpos($url, $needle) !== false) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_library_story_initials')) {
    function hw_library_story_initials($title) {
        $title = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $title)) ?? '');
        if ($title === '') {
            return 'HW';
        }
        $parts = preg_split('/\s+/', $title) ?: [];
        $letters = '';
        foreach ($parts as $part) {
            $ch = function_exists('mb_substr') ? mb_substr($part, 0, 1) : substr($part, 0, 1);
            $letters .= $ch;
            if (strlen($letters) >= 2) {
                break;
            }
        }
        return strtoupper($letters !== '' ? $letters : 'HW');
    }
}

if (!function_exists('hw_library_render_cover_face')) {
    /**
     * Shared portrait face: real cover or profile-style typographic placeholder.
     *
     * @param array<string,mixed> $book
     */
    function hw_library_render_cover_face(array $book, $size = 'md', $opts = []) {
        $title = (string) ($book['title'] ?? __('Story', 'default'));
        $author = (string) ($book['author'] ?? '');
        $cover = (string) ($book['cover'] ?? '');
        $has_cover = $cover !== '' && !preg_match('#(via\\.placeholder\\.com|placehold\\.co|placekitten\\.com|picsum\\.photos)#i', $cover);
        if (!$has_cover && !empty($book['has_cover']) && !empty($book['cover'])) {
            $cover = (string) $book['cover'];
            $has_cover = $cover !== '';
        }
        $quiet = !empty($opts['quiet']); // no title/author text on face (side/gallery cards)
        $initials = (string) ($book['initials'] ?? hw_library_story_initials($title));
        $w = $size === 'lg' ? 220 : ($size === 'sm' ? 140 : 168);
        $h = (int) round($w * 1.5);
        $is_stock = $has_cover && hw_library_cover_is_generic($cover);
        $palette = [18, 28, 38, 52, 72, 145, 168, 198, 220, 268, 312, 345];
        $tone = $palette[abs(crc32(strtolower($title))) % count($palette)];
        ob_start();
        if ($has_cover) {
            printf(
                '<img class="hw-lib-cover-img%4$s" src="%1$s" alt="" loading="lazy" width="%2$d" height="%3$d" />',
                esc_url($cover),
                $w,
                $h,
                $is_stock ? ' is-stock' : ''
            );
        } else {
            ?>
            <span class="hw-lib-cover-face hw-lib-cover-face--<?php echo esc_attr($size); ?><?php echo $quiet ? ' hw-lib-cover-face--quiet' : ''; ?>" style="--hw-lib-face-hue:<?php echo esc_attr((string) $tone); ?>" aria-hidden="true">
                <span class="hw-lib-cover-face__wash"></span>
                <span class="hw-lib-cover-face__spine"></span>
                <span class="hw-lib-cover-face__initials"><?php echo esc_html($initials); ?></span>
                <?php if (!$quiet) : ?>
                    <span class="hw-lib-cover-face__title"><?php echo esc_html(wp_html_excerpt($title, 36, '…')); ?></span>
                    <?php if ($author !== '') : ?>
                        <span class="hw-lib-cover-face__author"><?php echo esc_html($author); ?></span>
                    <?php endif; ?>
                <?php endif; ?>
            </span>
            <?php
        }
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_library_story_book')) {
    /**
     * @return array{story_id:int,title:string,permalink:string,url:string,cover:string,has_cover:bool,views_label:string,rating_label:string,readers_label:string,initials:string}
     */
    function hw_library_story_book($story_id, $url = '') {
        $story_id = (int) $story_id;
        $permalink = get_permalink($story_id) ?: '#';
        $continue = $url !== '' ? $url : (
            function_exists('hw_get_continue_reading_url') ? hw_get_continue_reading_url($story_id) : $permalink
        );
        $cover = '';
        if (function_exists('hw_ad_resolve_story_cover')) {
            $resolved = hw_ad_resolve_story_cover($story_id);
            $cover = (string) ($resolved['url'] ?? '');
        }
        if ($cover === '') {
            $cover = (string) (get_the_post_thumbnail_url($story_id, 'medium_large') ?: get_the_post_thumbnail_url($story_id, 'medium') ?: get_the_post_thumbnail_url($story_id, 'full') ?: '');
        }
        // Prefer the story's assigned cover (featured / resolved). Only treat empty / remote
        // placeholder hosts as missing — never invent a typographic face over author art.
        if ($cover !== '' && preg_match('#(via\\.placeholder\\.com|placehold\\.co|placekitten\\.com|picsum\\.photos)#i', $cover)) {
            $cover = '';
        }

        $views = (int) get_post_meta($story_id, 'total_views', true);
        if ($views <= 0) {
            $views = (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true);
        }
        $rating = (float) get_post_meta($story_id, 'rating_weighted', true);
        if ($rating <= 0) {
            $rating = (float) get_post_meta($story_id, 'hw_rating_avg', true);
        }
        $readers = (int) get_post_meta($story_id, 'follow_count', true);
        if ($readers <= 0) {
            $readers = (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true);
        }

        $fmt = static function ($n) {
            $n = (int) $n;
            if ($n <= 0) {
                return __('N/A', 'default');
            }
            if ($n >= 1000) {
                return rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'K';
            }
            return number_format_i18n($n);
        };

        $author_id = (int) get_post_field('post_author', $story_id);
        $author = $author_id > 0 ? (string) get_the_author_meta('display_name', $author_id) : '';
        $title = get_the_title($story_id) ?: __('Story', 'default');

        return [
            'story_id' => $story_id,
            'title' => $title,
            'author' => $author,
            'permalink' => $permalink,
            'url' => $continue ?: $permalink,
            'cover' => $cover,
            'has_cover' => $cover !== '',
            'views_label' => $fmt($views),
            'rating_label' => $rating > 0 ? number_format_i18n($rating, 1) : __('N/A', 'default'),
            'readers_label' => $fmt($readers),
            'initials' => hw_library_story_initials($title),
        ];
    }
}

if (!function_exists('hw_library_progress_meta')) {
    /**
     * Best-effort chapter label + progress for continue cards.
     *
     * @return array{chapter_id:int,chapter_label:string,progress_pct:int}
     */
    function hw_library_progress_meta($story_id) {
        $story_id = (int) $story_id;
        $chapter_id = function_exists('hw_get_last_read_chapter_id') ? (int) hw_get_last_read_chapter_id($story_id) : 0;
        $chapter_label = '';
        $pct = 0;
        if ($chapter_id > 0 && get_post_status($chapter_id) === 'publish') {
            $chapter_label = (string) get_the_title($chapter_id);
        }
        $chapter_ids = get_posts([
            'post_type' => 'chapter',
            'post_status' => 'publish',
            'posts_per_page' => 200,
            'orderby' => 'menu_order date',
            'order' => 'ASC',
            'fields' => 'ids',
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'meta_query' => [
                [
                    'key' => 'story',
                    'value' => $story_id,
                    'compare' => '=',
                ],
            ],
        ]);
        $chapter_ids = array_map('intval', (array) $chapter_ids);
        $total = count($chapter_ids);
        if ($total > 0 && $chapter_id > 0) {
            $idx = array_search($chapter_id, $chapter_ids, true);
            if ($idx !== false) {
                $pct = (int) max(1, min(100, round((($idx + 1) / $total) * 100)));
            }
        }
        if ($chapter_label === '' && $total > 0) {
            $chapter_label = sprintf(
                /* translators: %d: chapter count */
                _n('%d chapter', '%d chapters', $total, 'default'),
                $total
            );
        }
        return [
            'chapter_id' => $chapter_id,
            'chapter_label' => $chapter_label,
            'progress_pct' => $pct,
            'chapters_read' => ($total > 0 && $chapter_id > 0 && ($idx = array_search($chapter_id, $chapter_ids, true)) !== false)
                ? (int) ($idx + 1)
                : 0,
        ];
    }
}

if (!function_exists('hw_library_relative_time')) {
    function hw_library_relative_time($mysql_datetime) {
        $mysql_datetime = trim((string) $mysql_datetime);
        if ($mysql_datetime === '') {
            return '';
        }
        $ts = strtotime($mysql_datetime);
        if (!$ts) {
            return '';
        }
        return sprintf(
            /* translators: %s: human time diff */
            __('Last read %s ago', 'default'),
            human_time_diff($ts, current_time('timestamp'))
        );
    }
}

if (!function_exists('hw_library_hero_atmosphere_url')) {
    /**
     * Default library cinema atmosphere. Watercolor plates retired —
     * canvas + veil only unless the user set a custom profile banner.
     *
     * @return string
     */
    function hw_library_hero_atmosphere_url() {
        return '';
    }
}

if (!function_exists('hw_library_render_cover_card')) {
    /**
     * Modern portrait cover tile (Design A grid).
     *
     * @param array<string,mixed> $book
     */
    function hw_library_render_cover_card(array $book, $badge = '', $show_progress = false) {
        $title = (string) ($book['title'] ?? __('Story', 'default'));
        $author = (string) ($book['author'] ?? '');
        $href = (string) ($book['url'] ?? $book['permalink'] ?? '#');
        $cover = (string) ($book['cover'] ?? '');
        $has_cover = !empty($book['has_cover']) && $cover !== '';
        $pct = (int) ($book['progress_pct'] ?? 0);
        $done = !empty($book['is_complete']) || $pct >= 100;
        ob_start();
        ?>
        <a class="hw-lib-cover-card<?php echo $done ? ' is-complete' : ''; ?>" href="<?php echo esc_url($href); ?>">
            <span class="hw-lib-cover-card__art frame-ring">
                <?php echo hw_library_render_cover_face($book, 'md', ['quiet' => true]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php if ($badge !== '') : ?>
                    <span class="hw-lib-cover-card__badge"><?php echo esc_html($badge); ?></span>
                <?php endif; ?>
                <?php if ($done) : ?>
                    <span class="hw-lib-cover-card__check" aria-hidden="true">✓</span>
                <?php endif; ?>
            </span>
            <span class="hw-lib-cover-card__meta">
                <span class="hw-lib-cover-card__title"><?php echo esc_html($title); ?></span>
                <?php if ($author !== '') : ?>
                    <span class="hw-lib-cover-card__author"><?php echo esc_html($author); ?></span>
                <?php endif; ?>
                <?php if ($show_progress && $pct > 0) : ?>
                    <span class="hw-lib-cover-card__bar" aria-hidden="true"><span style="width:<?php echo esc_attr((string) $pct); ?>%"></span></span>
                <?php endif; ?>
            </span>
        </a>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_library_render_continue_featured')) {
    function hw_library_render_continue_featured(array $book) {
        $title = (string) ($book['title'] ?? __('Story', 'default'));
        $author = (string) ($book['author'] ?? '');
        $href = (string) ($book['url'] ?? $book['permalink'] ?? '#');
        $pct = (int) ($book['progress_pct'] ?? 0);
        $chapter = (string) ($book['chapter_label'] ?? '');
        $when = (string) ($book['last_read_label'] ?? '');
        $chapters_read = max(0, (int) ($book['chapters_read'] ?? 0));
        $reading_streak = max(0, (int) ($book['reading_streak'] ?? 0));
        $readers = (string) ($book['readers_label'] ?? '—');
        $excerpt = '';
        $sid = (int) ($book['story_id'] ?? 0);
        if ($sid > 0) {
            $excerpt = wp_trim_words(wp_strip_all_tags((string) get_post_field('post_excerpt', $sid) ?: (string) get_post_field('post_content', $sid)), 12, '…');
        }
        $story_url = (string) ($book['permalink'] ?? $href);
        ob_start();
        ?>
        <article class="hw-lib-continue-featured">
            <div class="hw-lib-continue-featured__top">
                <a class="hw-lib-continue-featured__cover frame-ring" href="<?php echo esc_url($href); ?>">
                    <?php echo hw_library_render_cover_face($book, 'lg', ['quiet' => true]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <span class="hw-lib-continue-featured__chip"><?php esc_html_e('In progress', 'default'); ?></span>
                </a>
                <div class="hw-lib-continue-featured__body">
                    <h3 class="hw-lib-continue-featured__title">
                        <a href="<?php echo esc_url($href); ?>"><?php echo esc_html($title); ?></a>
                    </h3>
                    <?php if ($author !== '') : ?>
                        <p class="hw-lib-continue-featured__author"><?php echo esc_html($author); ?></p>
                    <?php endif; ?>
                    <?php if ($chapter !== '') : ?>
                        <p class="hw-lib-continue-featured__chapter"><?php echo esc_html($chapter); ?></p>
                    <?php endif; ?>
                    <?php if ($pct > 0) : ?>
                        <div class="hw-lib-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) $pct); ?>">
                            <span class="hw-lib-progress__track"><span class="hw-lib-progress__fill" style="width:<?php echo esc_attr((string) $pct); ?>%"></span></span>
                            <span class="hw-lib-progress__label"><?php echo esc_html($pct . '%'); ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if ($when !== '') : ?>
                        <p class="hw-lib-continue-featured__when"><?php echo esc_html($when); ?></p>
                    <?php endif; ?>
                    <?php if ($excerpt !== '') : ?>
                        <p class="hw-lib-continue-featured__blurb"><?php echo esc_html($excerpt); ?></p>
                    <?php endif; ?>
                    <div class="hw-lib-continue-featured__actions">
                        <a class="hw-lib-btn hw-lib-btn--primary" href="<?php echo esc_url($href); ?>"><?php esc_html_e('Continue reading', 'default'); ?></a>
                        <a class="hw-lib-btn hw-lib-btn--icon" href="<?php echo esc_url($story_url); ?>" aria-label="<?php esc_attr_e('Bookmark story', 'default'); ?>" title="<?php esc_attr_e('Bookmark story', 'default'); ?>">
                            <span aria-hidden="true"><?php echo hw_library_icon('bookmark'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                        </a>
                        <a class="hw-lib-btn hw-lib-btn--icon" href="<?php echo esc_url($story_url); ?>" aria-label="<?php esc_attr_e('More', 'default'); ?>" title="<?php esc_attr_e('More', 'default'); ?>">
                            <span aria-hidden="true"><?php echo hw_library_icon('more'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                        </a>
                    </div>
                </div>
            </div>
            <ul class="hw-lib-continue-featured__stats" aria-label="<?php esc_attr_e('Reading stats', 'default'); ?>">
                <li>
                    <span aria-hidden="true"><?php echo hw_library_icon('book'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                    <span><?php
                        echo esc_html(sprintf(
                            /* translators: %d: chapters read */
                            _n('%d chapter read', '%d chapters read', $chapters_read, 'default'),
                            $chapters_read
                        ));
                    ?></span>
                </li>
                <li>
                    <span aria-hidden="true"><?php echo hw_library_icon('fire'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                    <span><?php
                        echo esc_html(sprintf(
                            /* translators: %d: streak days */
                            _n('%d day streak', '%d day streak', $reading_streak, 'default'),
                            $reading_streak
                        ));
                    ?></span>
                </li>
                <li>
                    <span aria-hidden="true"><?php echo hw_library_icon('users'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                    <span><?php echo esc_html(sprintf(
                        /* translators: %s: reader count label */
                        __('%s readers', 'default'),
                        $readers
                    )); ?></span>
                </li>
            </ul>
        </article>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_library_render_continue_side')) {
    function hw_library_render_continue_side(array $book) {
        $title = (string) ($book['title'] ?? __('Story', 'default'));
        $author = (string) ($book['author'] ?? '');
        $href = (string) ($book['url'] ?? $book['permalink'] ?? '#');
        $pct = (int) ($book['progress_pct'] ?? 0);
        $chapter = (string) ($book['chapter_label'] ?? '');
        $when = (string) ($book['last_read_label'] ?? '');
        ob_start();
        ?>
        <article class="hw-lib-continue-side">
            <a class="hw-lib-continue-side__cover frame-ring" href="<?php echo esc_url($href); ?>">
                <?php echo hw_library_render_cover_face($book, 'sm', ['quiet' => true]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <span class="hw-lib-continue-side__chip"><?php esc_html_e('In progress', 'default'); ?></span>
            </a>
            <div class="hw-lib-continue-side__body">
                <h3 class="hw-lib-continue-side__title"><a href="<?php echo esc_url($href); ?>"><?php echo esc_html($title); ?></a></h3>
                <?php if ($author !== '') : ?>
                    <p class="hw-lib-continue-side__author"><?php echo esc_html($author); ?></p>
                <?php endif; ?>
                <?php if ($chapter !== '') : ?>
                    <p class="hw-lib-continue-side__chapter"><?php echo esc_html($chapter); ?></p>
                <?php endif; ?>
                <?php if ($pct > 0) : ?>
                    <div class="hw-lib-progress hw-lib-progress--compact" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) $pct); ?>">
                        <span class="hw-lib-progress__track"><span class="hw-lib-progress__fill" style="width:<?php echo esc_attr((string) $pct); ?>%"></span></span>
                        <span class="hw-lib-progress__label"><?php echo esc_html($pct . '%'); ?></span>
                    </div>
                <?php endif; ?>
                <?php if ($when !== '') : ?>
                    <p class="hw-lib-continue-side__when"><?php echo esc_html($when); ?></p>
                <?php endif; ?>
                <a class="hw-lib-btn hw-lib-btn--quiet" href="<?php echo esc_url($href); ?>"><?php esc_html_e('Continue', 'default'); ?></a>
            </div>
        </article>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_library_shelf_theme')) {
    /**
     * Color theme tokens per shelf list.
     *
     * @return array{accent:string,accent_soft:string,wood_hi:string,wood_mid:string,wood_lo:string,label:string}
     */
    function hw_library_shelf_theme($shelf_id) {
        $map = [
            'continue' => [
                'accent' => '#f97316',
                'accent_soft' => 'rgba(249, 115, 22, 0.35)',
                'wood_hi' => '#c2410c',
                'wood_mid' => '#7c2d12',
                'wood_lo' => '#1c0a04',
                'label' => __('Continue', 'default'),
            ],
            'currently_reading' => [
                'accent' => '#f59e0b',
                'accent_soft' => 'rgba(245, 158, 11, 0.35)',
                'wood_hi' => '#d97706',
                'wood_mid' => '#92400e',
                'wood_lo' => '#1c1004',
                'label' => __('Reading', 'default'),
            ],
            'want_to_read' => [
                'accent' => '#34d399',
                'accent_soft' => 'rgba(52, 211, 153, 0.32)',
                'wood_hi' => '#059669',
                'wood_mid' => '#065f46',
                'wood_lo' => '#041411',
                'label' => __('Want', 'default'),
            ],
            'completed' => [
                'accent' => '#eab308',
                'accent_soft' => 'rgba(234, 179, 8, 0.35)',
                'wood_hi' => '#ca8a04',
                'wood_mid' => '#854d0e',
                'wood_lo' => '#1a1204',
                'label' => __('Done', 'default'),
            ],
            'on_hold' => [
                'accent' => '#60a5fa',
                'accent_soft' => 'rgba(96, 165, 250, 0.32)',
                'wood_hi' => '#3b82f6',
                'wood_mid' => '#1e3a8a',
                'wood_lo' => '#060a16',
                'label' => __('On hold', 'default'),
            ],
            'dropped' => [
                'accent' => '#fb7185',
                'accent_soft' => 'rgba(251, 113, 133, 0.32)',
                'wood_hi' => '#e11d48',
                'wood_mid' => '#9f1239',
                'wood_lo' => '#16050a',
                'label' => __('Dropped', 'default'),
            ],
            'history' => [
                'accent' => '#a8a29e',
                'accent_soft' => 'rgba(168, 162, 158, 0.3)',
                'wood_hi' => '#78716c',
                'wood_mid' => '#44403c',
                'wood_lo' => '#0c0a09',
                'label' => __('Recent', 'default'),
            ],
        ];
        $shelf_id = sanitize_key((string) $shelf_id);
        return $map[$shelf_id] ?? $map['continue'];
    }
}

if (!function_exists('hw_library_icon')) {
    function hw_library_icon($name) {
        if (function_exists('hw_icon')) {
            return hw_icon($name, 'hw-lib-ico');
        }
        if (function_exists('hw_author_dashboard_icon')) {
            return hw_author_dashboard_icon($name);
        }
        return '';
    }
}

if (!function_exists('hw_library_render_book')) {
    /**
     * Studio-identical 3D book model for the reader library.
     *
     * @param array<string,mixed> $book
     * @param array<string,string> $theme
     */
    function hw_library_render_book(array $book, array $theme, $cta_label = '') {
        $title = (string) ($book['title'] ?? __('Story', 'default'));
        $href = (string) ($book['url'] ?? $book['permalink'] ?? '#');
        $cover = (string) ($book['cover'] ?? '');
        $has_cover = !empty($book['has_cover']) && $cover !== '';
        $badge = (string) ($theme['label'] ?? '');
        if ($cta_label === '') {
            $cta_label = __('Open', 'default');
        }
        ob_start();
        ?>
        <article class="hw-story-book" data-hw-lib-book>
            <div class="hw-story-book-shadow" aria-hidden="true"></div>
            <div class="hw-story-book-body">
                <div class="hw-story-book-spine" aria-hidden="true">
                    <span class="hw-story-book-spine__line" aria-hidden="true"></span>
                </div>
                <a class="hw-story-book-cover" href="<?php echo esc_url($href); ?>" title="<?php echo esc_attr($cta_label . ': ' . $title); ?>">
                    <?php if ($has_cover) : ?>
                        <img
                            class="hw-story-book-image"
                            src="<?php echo esc_url($cover); ?>"
                            alt=""
                            loading="lazy"
                            width="400"
                            height="600"
                        />
                    <?php else : ?>
                        <div class="hw-story-book-placeholder" aria-hidden="true">
                            <span class="hw-story-book-placeholder__icon"><?php echo hw_library_icon('fire'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <span class="hw-story-book-placeholder__label"><?php esc_html_e('No Cover', 'default'); ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if ($badge !== '') : ?>
                        <span class="hw-story-book-status"><?php echo esc_html($badge); ?></span>
                    <?php endif; ?>

                    <span class="hw-story-book-overlay" aria-hidden="true"></span>
                    <span class="hw-story-book-frame" aria-hidden="true"></span>
                    <h2 class="hw-story-book-title"><?php echo esc_html($title); ?></h2>

                    <div class="hw-story-book-stats">
                        <span class="hw-story-book-stat" title="<?php esc_attr_e('Views', 'default'); ?>">
                            <span class="hw-story-book-stat__icon" aria-hidden="true"><?php echo hw_library_icon('eye'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <span class="hw-story-book-stat__value"><?php echo esc_html((string) ($book['views_label'] ?? __('N/A', 'default'))); ?></span>
                        </span>
                        <span class="hw-story-book-stat" title="<?php esc_attr_e('Rating', 'default'); ?>">
                            <span class="hw-story-book-stat__icon" aria-hidden="true"><?php echo hw_library_icon('star'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <span class="hw-story-book-stat__value"><?php echo esc_html((string) ($book['rating_label'] ?? __('N/A', 'default'))); ?></span>
                        </span>
                        <span class="hw-story-book-stat" title="<?php esc_attr_e('Readers', 'default'); ?>">
                            <span class="hw-story-book-stat__icon" aria-hidden="true"><?php echo hw_library_icon('users'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <span class="hw-story-book-stat__value"><?php echo esc_html((string) ($book['readers_label'] ?? __('N/A', 'default'))); ?></span>
                        </span>
                    </div>

                    <div class="hw-story-book-hover-actions">
                        <span class="hw-story-book-hover-actions__btn hw-story-book-hover-actions__btn--primary"><?php echo esc_html($cta_label); ?></span>
                    </div>
                </a>
                <div class="hw-story-book-pages" aria-hidden="true"></div>
            </div>
        </article>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_library_render_shelf')) {
    /**
     * Studio shelf deck + carousel when full.
     *
     * @param list<array<string,mixed>> $books
     */
    function hw_library_render_shelf($shelf_id, $label, array $books, $empty_msg, $cta_label = '') {
        $count = count($books);
        $theme = hw_library_shelf_theme($shelf_id);
        $style = sprintf(
            '--hw-lib-accent:%1$s;--hw-lib-accent-soft:%2$s;--hw-lib-wood-hi:%3$s;--hw-lib-wood-mid:%4$s;--hw-lib-wood-lo:%5$s;',
            esc_attr($theme['accent']),
            esc_attr($theme['accent_soft']),
            esc_attr($theme['wood_hi']),
            esc_attr($theme['wood_mid']),
            esc_attr($theme['wood_lo'])
        );
        ob_start();
        ?>
        <section
            class="hw-lib-shelf hw-lib-shelf--<?php echo esc_attr(sanitize_key((string) $shelf_id)); ?>"
            data-hw-lib-shelf
            data-shelf="<?php echo esc_attr($shelf_id); ?>"
            data-count="<?php echo esc_attr((string) $count); ?>"
            style="<?php echo esc_attr($style); ?>"
        >
            <header class="hw-lib-shelf__head">
                <div class="hw-lib-shelf__head-main">
                    <span class="hw-lib-shelf__swatch" aria-hidden="true"></span>
                    <h2 class="hw-lib-shelf__title"><?php echo esc_html($label); ?></h2>
                </div>
                <span class="hw-lib-shelf__count"><?php echo esc_html(sprintf(_n('%d story', '%d stories', $count, 'default'), $count)); ?></span>
            </header>

            <?php if ($count === 0) : ?>
                <div class="hw-stories-shelf-row hw-lib-shelf__empty-row">
                    <p class="hw-lib-shelf__empty-copy"><?php echo esc_html($empty_msg); ?></p>
                    <div class="hw-stories-shelf-contact" aria-hidden="true"></div>
                    <div class="hw-stories-shelf-top" aria-hidden="true"></div>
                    <div class="hw-stories-shelf-front" aria-hidden="true"></div>
                    <div class="hw-stories-shelf-shadow" aria-hidden="true"></div>
                </div>
            <?php else : ?>
                <div class="hw-lib-shelf__carousel" data-hw-lib-shelf-row>
                    <button type="button" class="hw-lib-shelf__nav hw-lib-shelf__nav--prev" data-hw-lib-prev hidden aria-label="<?php esc_attr_e('Previous books', 'default'); ?>">‹</button>
                    <div class="hw-lib-shelf__viewport" data-hw-lib-viewport>
                        <div class="hw-stories-shelf-row">
                            <div class="hw-stories-shelf-books" data-hw-lib-track>
                                <?php foreach ($books as $book) {
                                    echo hw_library_render_book($book, $theme, $cta_label); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                } ?>
                            </div>
                            <div class="hw-stories-shelf-contact" aria-hidden="true"></div>
                            <div class="hw-stories-shelf-top" aria-hidden="true"></div>
                            <div class="hw-stories-shelf-front" aria-hidden="true"></div>
                            <div class="hw-stories-shelf-shadow" aria-hidden="true"></div>
                        </div>
                    </div>
                    <button type="button" class="hw-lib-shelf__nav hw-lib-shelf__nav--next" data-hw-lib-next hidden aria-label="<?php esc_attr_e('Next books', 'default'); ?>">›</button>
                </div>
            <?php endif; ?>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_library_enqueue_assets')) {
    function hw_library_enqueue_assets() {
        if (is_admin()) {
            return;
        }
        $load = false;
        if (is_singular('page')) {
            $post = get_queried_object();
            if ($post instanceof WP_Post && (
                $post->post_name === 'library'
                || has_shortcode((string) $post->post_content, 'hearthwrite_library')
            )) {
                $load = true;
            }
        }
        if (!$load) {
            return;
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = $dir . '/CSS/HearthWriteLibrary.css';
        $js = $dir . '/JS/HearthWriteLibrary.js';
        if (is_readable($css)) {
            $deps = [];
            if (wp_style_is('kchw-hw-design-tokens', 'registered') || wp_style_is('kchw-hw-design-tokens', 'enqueued')) {
                $deps[] = 'kchw-hw-design-tokens';
            }
            if (wp_style_is('kchw-hw-fonts', 'registered') || wp_style_is('kchw-hw-fonts', 'enqueued')) {
                $deps[] = 'kchw-hw-fonts';
            }
            wp_enqueue_style('hw-library', $uri . '/CSS/HearthWriteLibrary.css', $deps, (string) filemtime($css));
        }
        if (is_readable($js)) {
            wp_enqueue_script('hw-library', $uri . '/JS/HearthWriteLibrary.js', [], (string) filemtime($js), true);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_library_enqueue_assets', 45);

add_filter('body_class', static function ($classes) {
    if (is_singular('page')) {
        $post = get_queried_object();
        if ($post instanceof WP_Post && (
            $post->post_name === 'library'
            || has_shortcode((string) $post->post_content, 'hearthwrite_library')
        )) {
            $classes[] = 'hw-library-page';
            $classes[] = 'hw-hide-entry-title';
        }
    }
    return $classes;
});

if (!function_exists('hw_library_enrich_continue_book')) {
    /**
     * @param array<string,mixed> $book
     * @param array<string,mixed> $raw
     * @return array<string,mixed>
     */
    function hw_library_enrich_continue_book(array $book, array $raw = []) {
        $sid = (int) ($book['story_id'] ?? 0);
        $progress = $sid > 0 ? hw_library_progress_meta($sid) : ['chapter_label' => '', 'progress_pct' => 0, 'chapters_read' => 0];
        $book['chapter_label'] = (string) ($progress['chapter_label'] ?? '');
        $book['progress_pct'] = (int) ($progress['progress_pct'] ?? 0);
        $book['last_read_label'] = hw_library_relative_time((string) ($raw['last_at'] ?? ''));

        $uid = get_current_user_id();
        $chapters_read = (int) ($progress['chapters_read'] ?? 0);
        if ($sid > 0 && $uid > 0 && function_exists('hw_hero_user_chapters_read_for_story')) {
            $chapters_read = max($chapters_read, (int) hw_hero_user_chapters_read_for_story($sid, $uid));
        }
        $book['chapters_read'] = max(0, $chapters_read);
        $book['reading_streak'] = $uid > 0
            ? max(0, (int) get_user_meta($uid, 'hw_reader_streak_days', true))
            : 0;

        return $book;
    }
}

if (!function_exists('hw_library_render_gallery_rail')) {
    /**
     * Horizontal cover gallery for one shelf.
     *
     * @param list<array<string,mixed>> $books
     */
    function hw_library_render_gallery_rail($shelf_id, $label, array $books, $empty_msg, $badge = '', $show_progress = false) {
        $count = count($books);
        $shelf_id = sanitize_key((string) $shelf_id);
        ob_start();
        ?>
        <section class="hw-lib-rail" id="hw-lib-rail-<?php echo esc_attr($shelf_id); ?>" data-hw-lib-rail="<?php echo esc_attr($shelf_id); ?>" aria-labelledby="hw-lib-rail-<?php echo esc_attr($shelf_id); ?>-heading">
            <div class="hw-lib-section-head">
                <h2 id="hw-lib-rail-<?php echo esc_attr($shelf_id); ?>-heading"><?php echo esc_html($label); ?></h2>
                <span class="hw-lib-section-head__meta"><?php echo esc_html(sprintf(_n('%d title', '%d titles', $count, 'default'), $count)); ?></span>
            </div>
            <?php if ($count === 0) : ?>
                <p class="hw-lib-empty"><?php echo esc_html($empty_msg); ?></p>
            <?php else : ?>
                <div class="hw-lib-rail__carousel">
                    <button type="button" class="hw-lib-rail__nav hw-lib-rail__nav--prev" data-hw-lib-rail-prev aria-label="<?php esc_attr_e('Scroll left', 'default'); ?>">‹</button>
                    <div class="hw-lib-rail__viewport" data-hw-lib-rail-viewport>
                        <div class="hw-lib-rail__track" data-hw-lib-rail-track>
                            <?php foreach ($books as $book) {
                                $b = $badge;
                                if ($b === '' && !empty($book['is_complete'])) {
                                    $b = __('Finished', 'default');
                                }
                                echo hw_library_render_cover_card($book, $b, $show_progress); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            } ?>
                        </div>
                    </div>
                    <button type="button" class="hw-lib-rail__nav hw-lib-rail__nav--next" data-hw-lib-rail-next aria-label="<?php esc_attr_e('Scroll right', 'default'); ?>">›</button>
                </div>
            <?php endif; ?>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_library_shortcode')) {
    function hw_library_shortcode() {
        $reader = function_exists('hw_current_user_or_guest_key') ? hw_current_user_or_guest_key() : '';
        $uid = get_current_user_id();
        $cx = [
            'theme' => 'ember',
            'accent' => 'flame',
            'frame' => 'gold',
            'banner' => '',
        ];
        if ($uid > 0 && function_exists('hw_profile_customize_get')) {
            $got = hw_profile_customize_get($uid);
            $cx['theme'] = sanitize_key((string) ($got['theme'] ?? 'ember')) ?: 'ember';
            $cx['accent'] = sanitize_key((string) ($got['accent'] ?? 'flame')) ?: 'flame';
            $cx['frame'] = sanitize_key((string) ($got['frame'] ?? 'gold')) ?: 'gold';
            $cx['banner'] = esc_url_raw((string) ($got['banner'] ?? ''));
        }

        $continue_raw = hw_library_continue_items($reader, 12);
        $continue = [];
        foreach ($continue_raw as $it) {
            $sid = (int) ($it['story_id'] ?? 0);
            if ($sid <= 0) {
                continue;
            }
            $book = hw_library_story_book($sid, (string) ($it['url'] ?? ''));
            $continue[] = hw_library_enrich_continue_book($book, $it);
        }

        $shelves = hw_library_shelf_groups($reader);
        $history_raw = hw_library_history_items($reader, 80);
        $history = [];
        foreach ($history_raw as $it) {
            $sid = (int) ($it['story_id'] ?? 0);
            if ($sid <= 0) {
                continue;
            }
            $book = hw_library_story_book($sid, (string) ($it['continue_url'] ?? $it['url'] ?? ''));
            $book['last_read_label'] = hw_library_relative_time((string) ($it['last_at'] ?? ''));
            $history[] = $book;
        }

        $shelf_defs = [
            'currently_reading' => [
                'label' => __('Reading', 'default'),
                'empty' => __('Nothing on your reading shelf yet.', 'default'),
                'progress' => true,
                'badge' => '',
            ],
            'want_to_read' => [
                'label' => __('Want to read', 'default'),
                'empty' => __('Your want-to-read list is empty.', 'default'),
                'progress' => false,
                'badge' => '',
            ],
            'completed' => [
                'label' => __('Finished', 'default'),
                'empty' => __('No finished stories yet.', 'default'),
                'progress' => false,
                'badge' => __('Finished', 'default'),
            ],
            'on_hold' => [
                'label' => __('On hold', 'default'),
                'empty' => __('Nothing on hold.', 'default'),
                'progress' => false,
                'badge' => '',
            ],
            'dropped' => [
                'label' => __('Dropped', 'default'),
                'empty' => __('No dropped stories.', 'default'),
                'progress' => false,
                'badge' => '',
            ],
        ];

        $counts = [];
        foreach ($shelf_defs as $key => $_def) {
            $rows = $shelves[$key] ?? [];
            if ($key === 'completed') {
                foreach ($rows as &$row) {
                    $row['is_complete'] = true;
                }
                unset($row);
                $shelves[$key] = $rows;
            }
            $counts[$key] = count($rows);
        }
        $counts['history'] = count($history);

        $all_shelf_books = [];
        $all_seen = [];
        foreach (array_keys($shelf_defs) as $shelf_key) {
            foreach ($shelves[$shelf_key] ?? [] as $book) {
                $sid = (int) ($book['story_id'] ?? 0);
                if ($sid <= 0 || isset($all_seen[$sid])) {
                    continue;
                }
                $all_seen[$sid] = true;
                $all_shelf_books[] = $book;
            }
        }
        $counts['all'] = count($all_shelf_books);

        $featured = $continue[0] ?? null;
        $side = array_slice($continue, 1, 2);
        $hero_url = $cx['banner'] !== '' ? $cx['banner'] : hw_library_hero_atmosphere_url();
        $history_preview = array_slice($history, 0, 12);
        $history_has_more = count($history) > 0;

        $shell_class = sprintf(
            'hw-library hw-library--v2 theme-%1$s accent-%2$s frame-%3$s',
            $cx['theme'],
            $cx['accent'],
            $cx['frame']
        );

        ob_start();
        ?>
        <div class="<?php echo esc_attr($shell_class); ?>" data-hw-library data-hw-profile-theme="<?php echo esc_attr($cx['theme']); ?>">
            <header class="hw-library__hero hw-library__hero--cinema<?php echo $hero_url !== '' ? ' has-media' : ''; ?>">
                <?php if ($hero_url !== '') : ?>
                    <div class="hw-library__hero-media" aria-hidden="true" style="background-image:url('<?php echo esc_url($hero_url); ?>')"></div>
                <?php endif; ?>
                <div class="hw-library__hero-veil" aria-hidden="true"></div>
                <div class="hw-library__hero-copy">
                    <h1 class="hw-library__title"><?php esc_html_e('Your library', 'default'); ?></h1>
                    <p class="hw-library__lede"><?php esc_html_e('Stories are places we carry with us.', 'default'); ?></p>
                </div>
            </header>

            <div class="hw-library__shell">
                <section class="hw-lib-continue" aria-labelledby="hw-lib-continue-heading">
                    <div class="hw-lib-section-head">
                        <h2 id="hw-lib-continue-heading"><?php esc_html_e('Continue reading', 'default'); ?> <span class="hw-lib-section-head__chev" aria-hidden="true">›</span></h2>
                    </div>
                    <?php if ($featured) : ?>
                        <div class="hw-lib-continue__row">
                            <div class="hw-lib-continue__main">
                                <?php echo hw_library_render_continue_featured($featured); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <div class="hw-lib-continue__side">
                                    <?php
                                    if ($side) {
                                        foreach ($side as $book) {
                                            echo hw_library_render_continue_side($book); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                        }
                                    }
                                    ?>
                                </div>
                            </div>
                            <nav class="hw-lib-shelves-nav" aria-label="<?php esc_attr_e('Shelves', 'default'); ?>">
                                <div class="hw-lib-shelves-nav__scroll">
                                    <button type="button" class="hw-lib-shelves-nav__item is-active" data-hw-lib-shelf-tab="all">
                                        <span><?php esc_html_e('All', 'default'); ?></span>
                                        <em><?php echo esc_html((string) (int) $counts['all']); ?></em>
                                    </button>
                                    <?php
                                    $nav_primary = ['currently_reading', 'want_to_read', 'completed', 'on_hold'];
                                    foreach ($nav_primary as $key) :
                                        if (!isset($shelf_defs[$key])) {
                                            continue;
                                        }
                                        $def = $shelf_defs[$key];
                                        ?>
                                        <button type="button" class="hw-lib-shelves-nav__item" data-hw-lib-shelf-tab="<?php echo esc_attr($key); ?>">
                                            <span><?php echo esc_html($def['label']); ?></span>
                                            <em><?php echo esc_html((string) (int) ($counts[$key] ?? 0)); ?></em>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                                <div class="hw-lib-shelves-nav__lists">
                                    <button type="button" class="hw-lib-shelves-nav__item" data-hw-lib-shelf-tab="history">
                                        <span><?php esc_html_e('History', 'default'); ?></span>
                                        <em><?php echo esc_html((string) (int) $counts['history']); ?></em>
                                    </button>
                                    <button type="button" class="hw-lib-shelves-nav__item" data-hw-lib-shelf-tab="lists">
                                        <span><?php esc_html_e('My lists', 'default'); ?></span>
                                        <span aria-hidden="true">›</span>
                                    </button>
                                </div>
                            </nav>
                        </div>
                    <?php else : ?>
                        <?php
                        if (function_exists('hw_feature_promo_render_contextual')) {
                            echo hw_feature_promo_render_contextual('library_continue_empty'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        } else {
                            ?>
                            <p class="hw-lib-empty"><?php esc_html_e('Nothing in progress yet — open a chapter to light this shelf.', 'default'); ?></p>
                            <?php
                        }
                        ?>
                    <?php endif; ?>
                </section>


                <div class="hw-lib-gallery" data-hw-lib-gallery>
                    <div class="hw-lib-gallery__head">
                        <h2 class="hw-lib-gallery__title" data-hw-lib-gallery-title><?php esc_html_e('All stories', 'default'); ?></h2>
                        <span class="hw-lib-gallery__meta" data-hw-lib-gallery-meta></span>
                    </div>
                    <?php
                    $gallery_panels = [
                        'all' => [
                            'label' => __('All stories', 'default'),
                            'empty' => __('Nothing on your shelves yet.', 'default'),
                            'books' => $all_shelf_books,
                            'badge' => '',
                            'progress' => true,
                        ],
                    ];
                    foreach ($shelf_defs as $key => $def) {
                        $gallery_panels[$key] = [
                            'label' => $def['label'],
                            'empty' => $def['empty'],
                            'books' => $shelves[$key] ?? [],
                            'badge' => $def['badge'] ?? '',
                            'progress' => !empty($def['progress']),
                        ];
                    }
                    $gallery_panels['history'] = [
                        'label' => __('History', 'default'),
                        'empty' => __('No recent opens tracked yet.', 'default'),
                        'books' => $history,
                        'badge' => '',
                        'progress' => false,
                    ];
                    $first_key = 'all';
                    foreach ($gallery_panels as $key => $panel) :
                        $books = $panel['books'];
                        $count = count($books);
                        $active = ($key === $first_key);
                        ?>
                        <section
                            class="hw-lib-gallery__panel<?php echo $active ? ' is-active' : ''; ?>"
                            id="hw-lib-rail-<?php echo esc_attr($key); ?>"
                            data-hw-lib-gallery-panel="<?php echo esc_attr($key); ?>"
                            data-label="<?php echo esc_attr($panel['label']); ?>"
                            data-count="<?php echo esc_attr((string) $count); ?>"
                            <?php echo $active ? '' : 'hidden'; ?>
                            aria-label="<?php echo esc_attr($panel['label']); ?>"
                        >
                            <?php if ($count === 0) : ?>
                                <?php
                                if ($key === 'all' && function_exists('hw_feature_promo_render_contextual')) {
                                    echo hw_feature_promo_render_contextual('library_gallery_empty'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                } else {
                                    ?>
                                    <p class="hw-lib-empty"><?php echo esc_html($panel['empty']); ?></p>
                                    <?php
                                }
                                ?>
                            <?php else : ?>
                                <div class="hw-lib-rail__carousel">
                                    <button type="button" class="hw-lib-rail__nav hw-lib-rail__nav--prev" data-hw-lib-rail-prev aria-label="<?php esc_attr_e('Scroll left', 'default'); ?>">‹</button>
                                    <div class="hw-lib-rail__viewport" data-hw-lib-rail-viewport>
                                        <div class="hw-lib-rail__track" data-hw-lib-rail-track>
                                            <?php foreach ($books as $book) {
                                                $b = (string) ($panel['badge'] ?? '');
                                                if ($b === '' && !empty($book['is_complete'])) {
                                                    $b = __('Finished', 'default');
                                                }
                                                echo hw_library_render_cover_card($book, $b, !empty($panel['progress'])); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                            } ?>
                                        </div>
                                    </div>
                                    <button type="button" class="hw-lib-rail__nav hw-lib-rail__nav--next" data-hw-lib-rail-next aria-label="<?php esc_attr_e('Scroll right', 'default'); ?>">›</button>
                                </div>
                            <?php endif; ?>
                        </section>
                    <?php endforeach; ?>

                    <section class="hw-lib-gallery__panel hw-lib-gallery__lists" id="hw-lib-rail-lists" data-hw-lib-gallery-panel="lists" data-label="<?php echo esc_attr__('My lists', 'default'); ?>" data-count="0" hidden>
                        <?php if (shortcode_exists('hw_custom_library')) : ?>
                            <div class="hw-library__lists">
                                <?php echo do_shortcode('[hw_custom_library]'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            </div>
                        <?php else : ?>
                            <p class="hw-lib-empty"><?php esc_html_e('Custom lists are not available yet.', 'default'); ?></p>
                        <?php endif; ?>
                    </section>
                </div>

            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_library', 'hw_library_shortcode');



if (!function_exists('hw_library_ensure_page')) {
    function hw_library_ensure_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $stored_id = (int) get_option('hw_library_page_id', 0);
        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_status === 'publish') {
                return;
            }
        }
        $existing = get_page_by_path('library', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if ($existing->post_status !== 'publish') {
                wp_update_post(['ID' => $existing->ID, 'post_status' => 'publish']);
            }
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_library')) {
                wp_update_post(['ID' => $existing->ID, 'post_content' => '[hearthwrite_library]']);
            }
            update_option('hw_library_page_id', $existing->ID);
            return;
        }
        $page_id = wp_insert_post([
            'post_title' => 'Library',
            'post_name' => 'library',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_library]',
        ], true);
        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_library_page_id', (int) $page_id);
        }
    }
}
add_action('init', 'hw_library_ensure_page', 13);

add_action('rest_api_init', static function () {
    register_rest_route('hearthwrite/v1', '/library/continue', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'callback' => static function () {
            $reader = function_exists('hw_current_user_or_guest_key') ? hw_current_user_or_guest_key() : '';
            return rest_ensure_response([
                'items' => hw_library_continue_items($reader, 20),
            ]);
        },
    ]);
});

// Guest→login merge smoke helper (CLI / debug only).
if (!function_exists('hw_library_merge_smoke_note')) {
    function hw_library_merge_smoke_note() {
        return 'Verify: browse as guest with hw_guest_key cookie, open chapters, log in; continue list + shelf should use user_* key via hw_merge_reader_identity.';
    }
}

if (!function_exists('hw_library_guest_merge_smoke')) {
    /**
     * Static readiness check (no DB mutation). Returns ok + checklist.
     *
     * @return array{ok:bool,checks:array<string,bool>,note:string}
     */
    function hw_library_guest_merge_smoke() {
        $checks = [
            'merge_fn' => function_exists('hw_merge_reader_identity'),
            'reader_key_fn' => function_exists('hw_current_user_or_guest_key'),
            'continue_fn' => function_exists('hw_get_continue_reading_url'),
            'library_shortcode' => shortcode_exists('hearthwrite_library'),
            'interactions_table_helper' => function_exists('hw_table_name'),
        ];
        $ok = !in_array(false, $checks, true);
        return [
            'ok' => $ok,
            'checks' => $checks,
            'note' => hw_library_merge_smoke_note(),
        ];
    }
}
