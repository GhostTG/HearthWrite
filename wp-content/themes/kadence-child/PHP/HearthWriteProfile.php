<?php
/**
 * HearthWrite dual-track RPG profile — /profile/ · [hearthwrite_profile]
 * Sitewide URL/avatar/title helpers: HearthWriteProfileHelpers.php
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_profile_library_snapshot')) {
    /** @return array{continue:int,shelves:array<string,int>,library_url:string} */
    function hw_profile_library_snapshot($user_id) {
        $rk = 'user_' . absint($user_id);
        $shelves = [
            'currently_reading' => 0,
            'want_to_read' => 0,
            'completed' => 0,
            'on_hold' => 0,
            'dropped' => 0,
        ];
        $continue = 0;
        if (function_exists('hw_library_shelf_groups')) {
            $groups = hw_library_shelf_groups($rk);
            foreach ($shelves as $k => $_) {
                if (!empty($groups[$k]) && is_array($groups[$k])) {
                    $shelves[$k] = count($groups[$k]);
                }
            }
        }
        if (function_exists('hw_library_continue_items')) {
            $continue = count(hw_library_continue_items($rk, 12));
        }
        $lib = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('library', '/library/')
            : home_url('/library/');
        return [
            'continue' => $continue,
            'shelves' => $shelves,
            'library_url' => $lib,
        ];
    }
}

if (!function_exists('hw_profile_author_stories')) {
    /**
     * @return list<array{id:int,title:string,url:string,thumb:string,chapters:int,status:string}>
     */
    function hw_profile_author_stories($user_id, $limit = 8) {
        $posts = get_posts([
            'post_type' => 'story',
            'author' => absint($user_id),
            'post_status' => ['publish', 'draft', 'private'],
            'posts_per_page' => max(1, min(24, (int) $limit)),
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);
        $out = [];
        foreach ($posts as $p) {
            $thumb = get_the_post_thumbnail_url($p->ID, 'medium');
            $chapters = 0;
            if (function_exists('hw_home_get_story_chapter_count')) {
                $chapters = (int) hw_home_get_story_chapter_count((int) $p->ID);
            } elseif (function_exists('hw_story_refresh_chapter_catalog')) {
                $catalog = hw_story_refresh_chapter_catalog((int) $p->ID);
                $chapters = max(0, (int) ($catalog['count'] ?? 0));
            } elseif (metadata_exists('post', $p->ID, 'hw_story_published_chapter_count')) {
                $chapters = max(0, (int) get_post_meta($p->ID, 'hw_story_published_chapter_count', true));
            }
            $out[] = [
                'id' => (int) $p->ID,
                'title' => get_the_title($p),
                'url' => get_permalink($p),
                'thumb' => $thumb ? (string) $thumb : '',
                'chapters' => $chapters,
                'status' => (string) $p->post_status,
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_profile_public_stats')) {
    /**
     * @return array{stories:int,reads:int,followers:int,following:int,rating:float,rating_count:int}
     */
    function hw_profile_public_stats($user_id) {
        $user_id = absint($user_id);
        $stories = get_posts([
            'post_type' => 'story',
            'author' => $user_id,
            'post_status' => 'publish',
            'posts_per_page' => 200,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        $stories = array_map('intval', $stories ?: []);
        $reads = 0;
        $followers = 0;
        $rating_sum = 0.0;
        $rating_n = 0;
        foreach ($stories as $sid) {
            $reads += (int) get_post_meta($sid, 'hw_story_unique_reader_count', true);
            if ($reads <= 0) {
                $reads += (int) get_post_meta($sid, 'total_views', true);
            }
            $followers += (int) get_post_meta($sid, 'follow_count', true);
            $rc = (int) get_post_meta($sid, 'hw_rating_count', true);
            if ($rc <= 0) {
                $rc = (int) get_post_meta($sid, 'rating_count', true);
            }
            $rw = (float) get_post_meta($sid, 'rating_weighted', true);
            if ($rc > 0 && $rw > 0) {
                $rating_sum += $rw * $rc;
                $rating_n += $rc;
            }
        }
        $following = 0;
        if (function_exists('hw_table_name')) {
            global $wpdb;
            $tbl = hw_table_name('hw_reader_interactions');
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from helper
            $following = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tbl} WHERE reader_key=%s AND interaction_type=%s",
                'user_' . $user_id,
                'follow'
            ));
        }
        return [
            'stories' => count($stories),
            'reads' => max(0, $reads),
            'followers' => max(0, $followers),
            'following' => max(0, $following),
            'rating' => $rating_n > 0 ? round($rating_sum / $rating_n, 1) : 0.0,
            'rating_count' => $rating_n,
        ];
    }
}

if (!function_exists('hw_profile_author_genres')) {
    /** @return list<string> */
    function hw_profile_author_genres($user_id, $limit = 8) {
        $ids = get_posts([
            'post_type' => 'story',
            'author' => absint($user_id),
            'post_status' => 'publish',
            'posts_per_page' => 40,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        $names = [];
        foreach ($ids ?: [] as $sid) {
            $terms = get_the_terms((int) $sid, 'genre');
            if (is_wp_error($terms) || !$terms) {
                $terms = get_the_terms((int) $sid, 'story_genre');
            }
            if (is_wp_error($terms) || !$terms) {
                continue;
            }
            foreach ($terms as $t) {
                $names[$t->name] = true;
            }
        }
        return array_slice(array_keys($names), 0, max(1, (int) $limit));
    }
}

if (!function_exists('hw_profile_display_mode_set')) {
    function hw_profile_display_mode_set($user_id, $mode) {
        $user_id = absint($user_id);
        $mode = sanitize_key((string) $mode);
        if ($mode !== 'reader' && $mode !== 'author') {
            return false;
        }
        update_user_meta($user_id, 'hw_profile_display_mode', $mode);
        return true;
    }
}

if (!function_exists('hw_profile_handle_avatar_upload')) {
    /**
     * @return array{ok:bool,attachment_id?:int,url?:string,error?:string}
     */
    function hw_profile_handle_avatar_upload() {
        if (empty($_FILES['avatar']) || !isset($_FILES['avatar']['tmp_name']) || !is_uploaded_file($_FILES['avatar']['tmp_name'])) {
            return ['ok' => false, 'error' => __('No photo received.', 'default')];
        }

        $file = $_FILES['avatar'];
        $max_bytes = 2 * 1024 * 1024;
        if ((int) ($file['size'] ?? 0) > $max_bytes) {
            return ['ok' => false, 'error' => __('Photo must be 2MB or smaller.', 'default')];
        }

        $allowed = ['image/jpeg', 'image/png', 'image/webp'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        if (!in_array($mime, $allowed, true)) {
            return ['ok' => false, 'error' => __('Photo must be JPG, PNG, or WebP.', 'default')];
        }

        $screen = function_exists('hw_media_screen_file')
            ? hw_media_screen_file((string) $file['tmp_name'], 'avatar')
            : ['pass' => true, 'flagged' => false, 'held' => false, 'reason' => '', 'provider' => 'none'];
        $held = function_exists('hw_media_screen_failed') && hw_media_screen_failed($screen);

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $attachment_id = media_handle_upload('avatar', 0);
        if (is_wp_error($attachment_id)) {
            return ['ok' => false, 'error' => $attachment_id->get_error_message()];
        }

        if ($held) {
            $uid = get_current_user_id();
            if (function_exists('hw_moderation_hold_attachment')) {
                hw_moderation_hold_attachment((int) $attachment_id, (string) ($screen['reason'] ?? ''));
            }
            if (function_exists('hw_moderation_enqueue_screening')) {
                hw_moderation_enqueue_screening('avatar', 'attachment:' . (int) $attachment_id, $uid, $screen, [
                    'title' => __('Profile photo', 'default'),
                    'thumb' => (string) wp_get_attachment_image_url((int) $attachment_id, 'thumbnail'),
                ], ['attachment_id' => (int) $attachment_id]);
            }
            return [
                'ok' => false,
                'held' => true,
                'attachment_id' => (int) $attachment_id,
                'error' => __('Photo held for platform review and was not applied.', 'default'),
            ];
        }

        return [
            'ok' => true,
            'attachment_id' => (int) $attachment_id,
            'url' => (string) wp_get_attachment_url($attachment_id),
        ];
    }
}

if (!function_exists('hw_profile_showcase_slots_for_mode')) {
    /**
     * @param list<string> $featured
     * @param array<string,int> $highest
     * @param array<string,array> $catalog
     * @param string $mode reader|author
     * @return list<string>
     */
    function hw_profile_showcase_slots_for_mode(array $featured, array $highest, array $catalog, $mode) {
        $mode = ($mode === 'author') ? 'author' : 'reader';
        $is_reader = ($mode === 'reader');
        $showcase_slots = $featured;
        if (!$showcase_slots) {
            $ranked = $highest;
            arsort($ranked);
            $showcase_slots = array_slice(array_keys($ranked), 0, 4);
        }
        if ($is_reader && $catalog) {
            $reader_first = [];
            foreach ($showcase_slots as $fam) {
                if (!empty($catalog[$fam]['track']) && $catalog[$fam]['track'] === 'reader') {
                    $reader_first[] = $fam;
                }
            }
            if ($reader_first) {
                $showcase_slots = array_values(array_unique(array_merge($reader_first, $showcase_slots)));
            }
        }
        $showcase_target = 4;
        if (count($showcase_slots) < $showcase_target && $highest) {
            $ranked = $highest;
            arsort($ranked);
            foreach (array_keys($ranked) as $fam) {
                if (in_array($fam, $showcase_slots, true)) {
                    continue;
                }
                if ($is_reader && !empty($catalog[$fam]['track']) && $catalog[$fam]['track'] === 'author') {
                    continue;
                }
                $showcase_slots[] = $fam;
                if (count($showcase_slots) >= $showcase_target) {
                    break;
                }
            }
        }
        return array_values(array_slice($showcase_slots, 0, 4));
    }
}

if (!function_exists('hw_profile_render_showcase_for_mode')) {
    /**
     * @param list<string> $slots
     * @param array<string,array> $catalog
     * @param array<string,int> $highest
     * @param string $mode
     * @param bool $prog_v2
     */
    function hw_profile_render_showcase_for_mode(array $slots, array $catalog, array $highest, $mode, $prog_v2) {
        $mode = ($mode === 'author') ? 'author' : 'reader';
        $is_reader = ($mode === 'reader');
        $limit = 4;
        $shown = 0;
        ob_start();
        echo '<div class="hw-profile__badge-showcase' . ($prog_v2 ? ' hw-prog-showcase' : '') . '" data-hw-mode-pane="' . esc_attr($mode) . '">';
        foreach ($slots as $fam) {
            if (empty($catalog[$fam]) || empty($highest[$fam])) {
                continue;
            }
            $def = $catalog[$fam];
            if ($is_reader && ($def['track'] ?? '') === 'author') {
                continue;
            }
            $t = (int) $highest[$fam];
            if ($prog_v2 && function_exists('hw_progression_render_showcase_medal')) {
                echo hw_progression_render_showcase_medal([ // phpcs:ignore
                    'family' => $fam,
                    'title' => (string) $def['title'],
                    'blurb' => hw_profile_badge_blurb($def, $t),
                    'icon' => (string) ($def['icon'] ?? 'star'),
                    'tier' => $t,
                    'metal' => function_exists('hw_progression_tier_metal') ? hw_progression_tier_metal($t) : '',
                    'locked' => false,
                ]);
            } else {
                ?>
            <div class="hw-profile__badge-chip hw-profile__badge-chip--<?php echo esc_attr((string) $def['track']); ?>">
                <span class="hw-profile__badge-chip-icon" aria-hidden="true"><?php echo hw_profile_icon((string) ($def['icon'] ?? 'star')); // phpcs:ignore ?></span>
                <span class="hw-profile__badge-chip-title"><?php echo esc_html((string) $def['title']); ?></span>
                <span class="hw-profile__badge-chip-metal"><?php echo esc_html(function_exists('hw_progression_tier_metal') ? hw_progression_tier_metal($t) : ''); ?></span>
                <span class="hw-profile__badge-chip-desc"><?php echo esc_html(hw_profile_badge_blurb($def, $t)); ?></span>
            </div>
                <?php
            }
            $shown++;
            if ($shown >= $limit) {
                break;
            }
        }
        if ($shown === 0) {
            echo '<p class="hw-profile__hint">' . esc_html__('Earn badges to fill this showcase.', 'default') . '</p>';
        }
        echo '</div>';
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_profile_default_banner_url')) {
    /**
     * Default profile cinema banner. Watercolor / abstract atmosphere plates
     * are retired — empty means canvas + veil only. Custom user banners still win.
     *
     * @param string $mode reader|author
     * @return string
     */
    function hw_profile_default_banner_url($mode = 'reader') {
        unset($mode);
        return '';
    }
}

if (!function_exists('hw_profile_reader_stats')) {
    /**
     * @return array{chapters:int,finished:int,streak:int,trust:int,following:int,ratings:int}
     */
    function hw_profile_reader_stats($user_id) {
        $user_id = absint($user_id);
        $signals = function_exists('hw_reader_milestones_gather_signals')
            ? hw_reader_milestones_gather_signals($user_id)
            : [];
        $following = 0;
        if (function_exists('hw_table_name')) {
            global $wpdb;
            $tbl = hw_table_name('hw_reader_interactions');
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $following = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tbl} WHERE reader_key=%s AND interaction_type=%s",
                'user_' . $user_id,
                'follow'
            ));
        }
        $trust = function_exists('hw_community_user_rep_total')
            ? (int) hw_community_user_rep_total($user_id)
            : max(0, (int) get_user_meta($user_id, 'hw_community_reputation', true));
        return [
            'chapters' => (int) ($signals['chapters_completed'] ?? 0),
            'finished' => (int) ($signals['stories_completed'] ?? 0),
            'streak' => (int) ($signals['streak_days'] ?? 0),
            'trust' => $trust,
            'following' => $following,
            'ratings' => (int) ($signals['ratings_given'] ?? 0),
        ];
    }
}

if (!function_exists('hw_profile_default_footer_quote')) {
    function hw_profile_default_footer_quote() {
        return __('“A reader lives a thousand lives before they die.”', 'default');
    }
}

if (!function_exists('hw_profile_footer_quote_get')) {
    function hw_profile_footer_quote_get($user_id) {
        $user_id = absint($user_id);
        $custom = sanitize_text_field((string) get_user_meta($user_id, 'hw_profile_footer_quote', true));
        $custom = mb_substr($custom, 0, 160);
        return $custom !== '' ? $custom : hw_profile_default_footer_quote();
    }
}

if (!function_exists('hw_profile_hero_stats_catalog')) {
    /**
     * @return array{reader:array<string,array{label:string,icon:string}>,author:array<string,array{label:string,icon:string}>}
     */
    function hw_profile_hero_stats_catalog() {
        return [
            'reader' => [
                'embers' => ['label' => __('Embers', 'default'), 'icon' => 'fire'],
                'finished' => ['label' => __('Stories read', 'default'), 'icon' => 'book'],
                'trust' => ['label' => __('Reputation', 'default'), 'icon' => 'users'],
                'chapters' => ['label' => __('Chapters read', 'default'), 'icon' => 'book'],
                'streak' => ['label' => __('Day streak', 'default'), 'icon' => 'fire'],
                'following' => ['label' => __('Following', 'default'), 'icon' => 'users'],
                'ratings' => ['label' => __('Ratings given', 'default'), 'icon' => 'star'],
            ],
            'author' => [
                'stories' => ['label' => __('Stories', 'default'), 'icon' => 'book'],
                'reads' => ['label' => __('Total reads', 'default'), 'icon' => 'eye'],
                'followers' => ['label' => __('Followers', 'default'), 'icon' => 'users'],
                'rating' => ['label' => __('Avg rating', 'default'), 'icon' => 'star'],
                'following' => ['label' => __('Following', 'default'), 'icon' => 'users'],
            ],
        ];
    }
}

if (!function_exists('hw_profile_hero_stats_defaults')) {
    /** @return array{reader:list<string>,author:list<string>} */
    function hw_profile_hero_stats_defaults() {
        return [
            'reader' => ['embers', 'finished', 'trust'],
            'author' => ['stories', 'reads', 'followers'],
        ];
    }
}

if (!function_exists('hw_profile_hero_stats_get')) {
    /** @return array{reader:list<string>,author:list<string>} */
    function hw_profile_hero_stats_get($user_id) {
        $user_id = absint($user_id);
        $defaults = hw_profile_hero_stats_defaults();
        $catalog = hw_profile_hero_stats_catalog();
        $raw = get_user_meta($user_id, 'hw_profile_hero_stats_json', true);
        $out = $defaults;
        if (!is_array($raw)) {
            return $out;
        }
        foreach (['reader', 'author'] as $mode) {
            $keys = isset($raw[$mode]) && is_array($raw[$mode]) ? $raw[$mode] : [];
            $clean = [];
            foreach ($keys as $key) {
                $key = sanitize_key((string) $key);
                if ($key === '' || !isset($catalog[$mode][$key]) || in_array($key, $clean, true)) {
                    continue;
                }
                $clean[] = $key;
                if (count($clean) >= 3) {
                    break;
                }
            }
            if (count($clean) < 3) {
                foreach ($defaults[$mode] as $fallback) {
                    if (!in_array($fallback, $clean, true)) {
                        $clean[] = $fallback;
                    }
                    if (count($clean) >= 3) {
                        break;
                    }
                }
            }
            $out[$mode] = array_slice($clean, 0, 3);
        }
        return $out;
    }
}

if (!function_exists('hw_profile_hero_stats_save')) {
    /**
     * @param array<string,mixed> $input
     * @return array{reader:list<string>,author:list<string>}
     */
    function hw_profile_hero_stats_save($user_id, array $input) {
        $user_id = absint($user_id);
        $catalog = hw_profile_hero_stats_catalog();
        $defaults = hw_profile_hero_stats_defaults();
        $out = $defaults;
        foreach (['reader', 'author'] as $mode) {
            $keys = [];
            if (isset($input[$mode]) && is_array($input[$mode])) {
                $keys = $input[$mode];
            } elseif (isset($input[$mode . '_0'])) {
                $keys = [
                    $input[$mode . '_0'] ?? '',
                    $input[$mode . '_1'] ?? '',
                    $input[$mode . '_2'] ?? '',
                ];
            }
            $clean = [];
            foreach ($keys as $key) {
                $key = sanitize_key((string) $key);
                if ($key === '' || !isset($catalog[$mode][$key]) || in_array($key, $clean, true)) {
                    continue;
                }
                $clean[] = $key;
                if (count($clean) >= 3) {
                    break;
                }
            }
            if (count($clean) < 3) {
                foreach ($defaults[$mode] as $fallback) {
                    if (!in_array($fallback, $clean, true)) {
                        $clean[] = $fallback;
                    }
                    if (count($clean) >= 3) {
                        break;
                    }
                }
            }
            $out[$mode] = array_slice($clean, 0, 3);
        }
        update_user_meta($user_id, 'hw_profile_hero_stats_json', $out);
        return $out;
    }
}

if (!function_exists('hw_profile_hero_stat_value')) {
    /**
     * @param array<string,mixed> $ctx
     * @return array{display:string,raw:int|float|string,mod:string}
     */
    function hw_profile_hero_stat_value($mode, $key, array $ctx) {
        $mode = $mode === 'author' ? 'author' : 'reader';
        $key = sanitize_key((string) $key);
        $reader = is_array($ctx['reader_stats'] ?? null) ? $ctx['reader_stats'] : [];
        $author = is_array($ctx['author_stats'] ?? null) ? $ctx['author_stats'] : [];
        $embers = (int) ($ctx['embers_balance'] ?? 0);

        if ($mode === 'reader') {
            switch ($key) {
                case 'embers':
                    return ['display' => hw_profile_format_count($embers), 'raw' => $embers, 'mod' => 'embers'];
                case 'finished':
                    $n = (int) ($reader['finished'] ?? 0);
                    return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
                case 'trust':
                    $n = (int) ($reader['trust'] ?? 0);
                    return ['display' => number_format_i18n($n), 'raw' => $n, 'mod' => 'trust'];
                case 'chapters':
                    $n = (int) ($reader['chapters'] ?? 0);
                    return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
                case 'streak':
                    $n = (int) ($reader['streak'] ?? 0);
                    return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
                case 'following':
                    $n = (int) ($reader['following'] ?? 0);
                    return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
                case 'ratings':
                    $n = (int) ($reader['ratings'] ?? 0);
                    return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
            }
        }

        switch ($key) {
            case 'stories':
                $n = (int) ($author['stories'] ?? 0);
                return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
            case 'reads':
                $n = (int) ($author['reads'] ?? 0);
                return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
            case 'followers':
                $n = (int) ($author['followers'] ?? 0);
                return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
            case 'rating':
                $r = (float) ($author['rating'] ?? 0);
                return [
                    'display' => $r > 0 ? number_format_i18n($r, 1) . ' ★' : '—',
                    'raw' => $r,
                    'mod' => '',
                ];
            case 'following':
                $n = (int) ($author['following'] ?? 0);
                return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
        }

        return ['display' => '—', 'raw' => 0, 'mod' => ''];
    }
}

if (!function_exists('hw_profile_render_hero_stats_strip')) {
    /**
     * @param list<string> $keys
     * @param array<string,mixed> $ctx
     */
    function hw_profile_render_hero_stats_strip($mode, array $keys, array $ctx) {
        $mode = $mode === 'author' ? 'author' : 'reader';
        $catalog = hw_profile_hero_stats_catalog();
        $mode_catalog = $catalog[$mode] ?? [];
        $defaults = hw_profile_hero_stats_defaults()[$mode];
        if (count($keys) < 3) {
            $keys = $defaults;
        }
        $keys = array_slice(array_values($keys), 0, 3);
        echo '<div class="hw-profile__stats hw-profile__stats--' . esc_attr($mode) . ' hw-profile__stats--hearth hw-profile__stats-strip hw-profile__hero-stats" role="list" data-hw-mode-pane="' . esc_attr($mode) . '">';
        foreach ($keys as $key) {
            if (!isset($mode_catalog[$key])) {
                continue;
            }
            $meta = $mode_catalog[$key];
            $value = hw_profile_hero_stat_value($mode, $key, $ctx);
            $mod = (string) ($value['mod'] ?? '');
            $item_class = 'hw-profile__stats-strip-item';
            if ($mod !== '') {
                $item_class .= ' hw-profile__stats-strip-item--' . sanitize_html_class($mod);
            }
            echo '<div class="' . esc_attr($item_class) . '" role="listitem">';
            echo '<span class="hw-profile__stats-strip-icon" aria-hidden="true">' . hw_profile_icon((string) $meta['icon']) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo '<strong class="hw-profile__stats-strip-value">' . esc_html((string) $value['display']) . '</strong>';
            echo '<span class="hw-profile__stats-strip-label">' . esc_html((string) $meta['label']) . '</span>';
            echo '</div>';
        }
        echo '</div>';
    }
}

if (!function_exists('hw_profile_reading_card_from_story')) {
    /**
     * Build a continue-style card for a specific story (recommend override).
     *
     * @return array{story_id:int,title:string,url:string,thumb:string,progress:int,author:string}|null
     */
    function hw_profile_reading_card_from_story($user_id, $story_id, $allow_private = false) {
        $user_id = absint($user_id);
        $story_id = absint($story_id);
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            return null;
        }
        $status = get_post_status($story_id);
        if ($status !== 'publish' && !$allow_private) {
            return null;
        }
        $progress = 0;
        if ($user_id > 0 && function_exists('hw_tracking_table')) {
            global $wpdb;
            $tbl = hw_tracking_table('hw_tracking_state');
            $mil = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT MAX(milestone_reached) FROM {$tbl} WHERE reader_key=%s AND story_id=%d",
                'user_' . $user_id,
                $story_id
            ));
            $done = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT MAX(completed) FROM {$tbl} WHERE reader_key=%s AND story_id=%d",
                'user_' . $user_id,
                $story_id
            ));
            $progress = $done ? 100 : max(0, min(99, $mil));
        }
        $thumb = get_the_post_thumbnail_url($story_id, 'medium');
        $author_name = '';
        $author_id = (int) get_post_field('post_author', $story_id);
        if ($author_id > 0) {
            $author_name = (string) get_the_author_meta('display_name', $author_id);
        }
        return [
            'story_id' => $story_id,
            'title' => (string) get_the_title($story_id),
            'url' => (string) get_permalink($story_id),
            'thumb' => $thumb ? (string) $thumb : '',
            'progress' => $progress,
            'author' => $author_name,
        ];
    }
}

if (!function_exists('hw_profile_reading_picker_options')) {
    /**
     * Deduped continue + currently-reading shelf options for Customize.
     *
     * @return list<array{story_id:int,title:string,thumb:string}>
     */
    function hw_profile_reading_picker_options($user_id) {
        $user_id = absint($user_id);
        $seen = [];
        $out = [];
        $push = static function ($sid, $title, $thumb) use (&$seen, &$out) {
            $sid = absint($sid);
            if ($sid <= 0 || isset($seen[$sid])) {
                return;
            }
            $seen[$sid] = true;
            $out[] = [
                'story_id' => $sid,
                'title' => $title !== '' ? $title : (string) get_the_title($sid),
                'thumb' => $thumb,
            ];
        };
        foreach (hw_profile_continue_cards($user_id, 8) as $card) {
            $push((int) ($card['story_id'] ?? 0), (string) ($card['title'] ?? ''), (string) ($card['thumb'] ?? ''));
        }
        if (function_exists('hw_profile_shelf_books')) {
            foreach (hw_profile_shelf_books($user_id, 'currently_reading', 12) as $book) {
                $sid = (int) ($book['story_id'] ?? 0);
                $thumb = (string) ($book['thumb'] ?? '');
                if ($thumb === '' && $sid > 0) {
                    $t = get_the_post_thumbnail_url($sid, 'medium');
                    $thumb = $t ? (string) $t : '';
                }
                $push($sid, (string) ($book['title'] ?? ''), $thumb);
            }
        }
        return $out;
    }
}

if (!function_exists('hw_profile_continue_cards')) {
    /**
     * @return list<array{story_id:int,title:string,url:string,thumb:string,progress:int,author:string}>
     */
    function hw_profile_continue_cards($user_id, $limit = 4) {
        $user_id = absint($user_id);
        $limit = max(1, min(8, (int) $limit));
        if ($user_id <= 0 || !function_exists('hw_library_continue_items')) {
            return [];
        }
        $raw = hw_library_continue_items('user_' . $user_id, $limit);
        $out = [];
        foreach ($raw as $row) {
            $sid = (int) ($row['story_id'] ?? 0);
            if ($sid <= 0) {
                continue;
            }
            $progress = 0;
            if (function_exists('hw_tracking_table')) {
                global $wpdb;
                $tbl = hw_tracking_table('hw_tracking_state');
                $mil = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT MAX(milestone_reached) FROM {$tbl} WHERE reader_key=%s AND story_id=%d",
                    'user_' . $user_id,
                    $sid
                ));
                $done = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT MAX(completed) FROM {$tbl} WHERE reader_key=%s AND story_id=%d",
                    'user_' . $user_id,
                    $sid
                ));
                $progress = $done ? 100 : max(0, min(99, $mil));
            }
            $thumb = get_the_post_thumbnail_url($sid, 'medium');
            $author_name = '';
            $author_id = (int) get_post_field('post_author', $sid);
            if ($author_id > 0) {
                $author_name = (string) get_the_author_meta('display_name', $author_id);
            }
            $out[] = [
                'story_id' => $sid,
                'title' => (string) ($row['title'] ?? get_the_title($sid)),
                'url' => (string) ($row['url'] ?? get_permalink($sid)),
                'thumb' => $thumb ? (string) $thumb : '',
                'progress' => $progress,
                'author' => $author_name,
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_profile_activity_track_label')) {
    function hw_profile_activity_track_label($track) {
        return sanitize_key((string) $track) === 'author'
            ? __('Emberwright', 'default')
            : __('Wanderer', 'default');
    }
}

if (!function_exists('hw_profile_activity_reason_label')) {
    function hw_profile_activity_reason_label($reason) {
        $reason = sanitize_key((string) $reason);
        if ($reason === '') {
            return __('Progression reward', 'default');
        }

        if (strpos($reason, 'quest_') === 0) {
            $quest_id = substr($reason, 6);
            $quest_labels = [
                'read_chapter' => __('Daily quest — Read a chapter', 'default'),
                'community_react' => __('Daily quest — React in community', 'default'),
                'chapter_comment' => __('Daily quest — Leave a chapter comment', 'default'),
                'community_post' => __('Daily quest — Post in community', 'default'),
                'finish_story' => __('Weekly quest — Finish a story', 'default'),
                'publish_chapter' => __('Weekly quest — Publish a chapter', 'default'),
                'leave_review' => __('Weekly quest — Leave a rating', 'default'),
                'arena_response' => __('Weekly quest — Submit a Weekly Prompt response', 'default'),
                'follow_story' => __('Weekly quest — Follow a story', 'default'),
            ];
            if (isset($quest_labels[$quest_id])) {
                return $quest_labels[$quest_id];
            }
        }

        if (strpos($reason, 'badge_') === 0) {
            $family = substr($reason, 6);
            if (function_exists('hw_progression_badge_catalog')) {
                $def = hw_progression_badge_catalog()[$family] ?? [];
                $badge_title = trim((string) ($def['title'] ?? ''));
                if ($badge_title !== '') {
                    return sprintf(
                        /* translators: %s: badge name */
                        __('Badge milestone — %s', 'default'),
                        $badge_title
                    );
                }
            }
        }

        $labels = [
            'chapter_complete' => __('Finished a chapter', 'default'),
            'streak_tick' => __('Reading streak', 'default'),
            'chapter_publish' => __('Published a chapter', 'default'),
            'author_publish' => __('Published a story', 'default'),
            'behavior_reconcile' => __('Progress synced', 'default'),
            'community_post' => __('Posted in community', 'default'),
            'community_react' => __('Reacted in community', 'default'),
            'review' => __('Left a rating', 'default'),
            'shelf_status' => __('Updated reading shelf', 'default'),
            'arena_submit' => __('Published a Weekly Prompt response', 'default'),
            'arena_vote_cast' => __('Voted in Weekly Prompts', 'default'),
            'arena_votes_received' => __('Weekly Prompt votes received', 'default'),
            'arena_streak' => __('Weekly Prompt streak milestone', 'default'),
            'arena_placement' => __('Weekly Prompt leaderboard placement', 'default'),
            'grant' => __('Progression reward', 'default'),
        ];

        if (isset($labels[$reason])) {
            return $labels[$reason];
        }

        return ucwords(str_replace('_', ' ', $reason));
    }
}

if (!function_exists('hw_profile_activity_notification_copy')) {
    /**
     * @param array<string,mixed> $payload
     * @return array{title:string,detail:string}
     */
    function hw_profile_activity_notification_copy($type, array $payload) {
        $type = sanitize_key((string) $type);
        $title = trim((string) ($payload['title'] ?? ''));
        $story_title = trim((string) ($payload['story_title'] ?? ''));

        if ($type === 'community_reply' || $type === 'community_report') {
            if ($title === '') {
                $title = $type === 'community_report'
                    ? __('Community report', 'default')
                    : __('Community reply', 'default');
            }
            $detail = ($story_title !== '' && stripos($title, $story_title) === false) ? $story_title : '';
            return ['title' => $title, 'detail' => $detail];
        }

        if ($title === '') {
            $fallbacks = [
                'arena_placement' => __('Weekly Prompt leaderboard update', 'default'),
                'arena_prompt_live' => __('New Weekly Prompt', 'default'),
                'arena_badge' => __('New Weekly Prompt badge', 'default'),
                'arena_streak' => __('Weekly Prompt streak milestone', 'default'),
                'arena_vote_received' => __('Weekly Prompt votes received', 'default'),
                'chapter_publish' => __('New chapter published', 'default'),
                'progression_badge' => __('Badge unlocked', 'default'),
                'calling_complete' => __('Job complete', 'default'),
                'calling_payout' => __('Job reward paid', 'default'),
                'dm_message' => __('New direct message', 'default'),
                'friend_request' => __('Friend request', 'default'),
                'friend_accepted' => __('Friend request accepted', 'default'),
                'story_art_pending' => __('New artwork to review', 'default'),
                'story_art_decision' => __('Artwork review update', 'default'),
            ];
            $title = $fallbacks[$type] ?? __('Notification', 'default');
        }

        $detail = '';
        if ($story_title !== '' && stripos($title, $story_title) === false) {
            $detail = $story_title;
        }

        return ['title' => $title, 'detail' => $detail];
    }
}

if (!function_exists('hw_profile_activity_xp_filter_group')) {
    function hw_profile_activity_xp_filter_group($reason) {
        $reason = sanitize_key((string) $reason);
        if ($reason === '') {
            return 'achievements';
        }
        if (strpos($reason, 'quest_') === 0) {
            return 'quests';
        }
        if (in_array($reason, ['chapter_complete', 'streak_tick'], true)) {
            return 'reading';
        }
        if (in_array($reason, ['community_post', 'community_react'], true)) {
            return 'community';
        }
        if (strpos($reason, 'prompt') !== false || strpos($reason, 'arena') !== false) {
            return 'arena';
        }
        if (in_array($reason, ['chapter_publish', 'author_publish', 'behavior_reconcile'], true)) {
            return 'writing';
        }
        return 'achievements';
    }
}

if (!function_exists('hw_profile_activity_filter_groups')) {
    /** @return array<string, string> */
    function hw_profile_activity_filter_groups($include_notifications = false) {
        $groups = [
            'all' => __('All', 'default'),
            'reading' => __('Reading', 'default'),
            'writing' => __('Writing', 'default'),
            'community' => __('Community', 'default'),
            'arena' => __('Weekly Prompts', 'default'),
            'achievements' => __('Achievements', 'default'),
            'quests' => __('Quests', 'default'),
        ];
        if ($include_notifications) {
            $groups['notifications'] = __('Notifications', 'default');
        }
        return $groups;
    }
}

if (!function_exists('hw_profile_format_activity_time')) {
    function hw_profile_format_activity_time($at) {
        $at = (int) $at;
        if ($at <= 0) {
            return '';
        }
        return human_time_diff($at, current_time('timestamp')) . ' ' . __('ago', 'default');
    }
}

if (!function_exists('hw_profile_render_activity_items')) {
    /**
     * @param list<array<string,mixed>> $items
     * @param array{layout?:string,linkable?:bool,show_time?:bool,show_kind?:bool} $args
     */
    function hw_profile_render_activity_items(array $items, array $args = []) {
        if (!$items) {
            return '';
        }
        if (function_exists('hw_notifications_load_php_render')) {
            hw_notifications_load_php_render();
        }
        if (function_exists('hw_notifications_enqueue_card_styles')) {
            hw_notifications_enqueue_card_styles();
        }
        $layout_raw = (string) ($args['layout'] ?? 'grid');
        $layout = in_array($layout_raw, ['timeline', 'compact'], true) ? $layout_raw : 'grid';
        $linkable = !array_key_exists('linkable', $args) || !empty($args['linkable']);
        $show_time = !array_key_exists('show_time', $args) || !empty($args['show_time']);
        $max_items = isset($args['max_items']) ? max(1, (int) $args['max_items']) : 0;
        if ($max_items > 0) {
            $items = array_slice($items, 0, $max_items);
        }

        ob_start();
        $feed_classes = [
            'hw-notifications__feed',
            'hw-notifications__feed--activity',
            'hw-profile__activity-feed',
            'hw-profile__activity-feed--' . $layout,
        ];
        $feed_attrs = 'class="' . esc_attr(implode(' ', $feed_classes)) . '"';
        if ($layout === 'timeline') {
            $feed_attrs .= ' data-hw-activity-feed';
        }
        echo '<ul ' . $feed_attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        foreach ($items as $row) {
            if (!$linkable) {
                $row['url'] = '';
            }
            if (function_exists('hw_notifications_card_args_from_row') && function_exists('hw_notifications_render_feed_item')) {
                $card_args = hw_notifications_card_args_from_row($row, [
                    'show_time' => $show_time,
                    'activity' => true,
                ]);
                echo hw_notifications_render_feed_item($card_args); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
        }
        echo '</ul>';
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_profile_activity_cache_bust')) {
    function hw_profile_activity_cache_bust($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return;
        }
        global $wpdb;
        $like = '_transient_hw_prof_act_' . $user_id . '_%';
        $like_to = '_transient_timeout_hw_prof_act_' . $user_id . '_%';
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $like,
            $like_to
        ));
    }
}

if (!function_exists('hw_profile_activity_feed')) {
    /**
     * Composed activity timeline from existing stores (no activity table).
     *
     * @param array<string,mixed> $filters track, type keys (optional)
     * @return list<array{icon:string,title:string,detail:string,url:string,at:int,kind:string}>
     */
    function hw_profile_activity_feed($user_id, array $filters = [], $limit = 20, $viewer_id = 0) {
        $user_id = absint($user_id);
        $limit = max(1, min(40, (int) $limit));
        $viewer_id = absint($viewer_id);
        $is_owner = $viewer_id > 0 && $viewer_id === $user_id;

        $cache_key = 'hw_prof_act_v3_' . $user_id . '_' . md5(wp_json_encode($filters)) . '_' . $limit . '_' . ($is_owner ? 'self' : 'public');
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        $items = [];
        global $wpdb;

        if (function_exists('hw_progression_recent_log')) {
            foreach (hw_progression_recent_log($user_id, min(12, $limit), (string) ($filters['track'] ?? '')) as $row) {
                $amount = (int) ($row['amount'] ?? 0);
                if ($amount === 0) {
                    continue;
                }
                $track = (string) ($row['track'] ?? 'reader');
                $reason = sanitize_key((string) ($row['reason'] ?? ''));
                $items[] = [
                    'icon' => $track === 'author' ? 'quill' : 'spark',
                    'title' => hw_profile_activity_reason_label($reason),
                    'detail' => sprintf(
                        /* translators: 1: XP amount 2: track label */
                        __('+%1$d %2$s XP', 'default'),
                        $amount,
                        hw_profile_activity_track_label($track)
                    ),
                    'url' => home_url('/profile/'),
                    'at' => strtotime((string) ($row['created_at'] ?? '')) ?: 0,
                    'kind' => 'xp',
                    'filter_group' => hw_profile_activity_xp_filter_group($reason),
                    'reason' => $reason,
                ];
            }
        }

        if (function_exists('hw_progression_user_badges')) {
            foreach (hw_progression_user_badges($user_id, (string) ($filters['track'] ?? '')) as $badge) {
                $family = (string) ($badge['family'] ?? '');
                $catalog = function_exists('hw_progression_badge_catalog') ? hw_progression_badge_catalog() : [];
                $def = $catalog[$family] ?? [];
                $items[] = [
                    'icon' => (string) ($def['icon'] ?? 'medal'),
                    'title' => sprintf(
                        __('Badge unlocked — %s', 'default'),
                        (string) ($def['title'] ?? $family)
                    ),
                    'detail' => sprintf(__('Tier %d', 'default'), (int) ($badge['tier'] ?? 0)),
                    'url' => home_url('/profile/'),
                    'at' => strtotime((string) ($badge['unlocked_at'] ?? '')) ?: 0,
                    'kind' => 'badge',
                    'filter_group' => 'achievements',
                ];
            }
        }

        if ($is_owner && function_exists('hw_notifications_table')) {
            $nt = hw_notifications_table();
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $nt)) === $nt) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT type, story_id, payload, read_at, created_at FROM {$nt} WHERE reader_key=%s ORDER BY created_at DESC LIMIT %d",
                    'user_' . $user_id,
                    min(10, $limit)
                ), ARRAY_A) ?: [];
                foreach ($rows as $row) {
                    $payload = json_decode((string) ($row['payload'] ?? ''), true);
                    if (!is_array($payload)) {
                        $payload = [];
                    }
                    $type = sanitize_key((string) ($row['type'] ?? ''));
                    $copy = hw_profile_activity_notification_copy($type, $payload);
                    $items[] = [
                        'icon' => 'bell',
                        'title' => (string) ($copy['title'] ?? __('Notification', 'default')),
                        'detail' => (string) ($copy['detail'] ?? ''),
                        'url' => (string) ($payload['url'] ?? home_url('/notifications/')),
                        'at' => strtotime((string) ($row['created_at'] ?? '')) ?: 0,
                        'kind' => 'notification',
                        'filter_group' => 'notifications',
                        'notification_type' => $type,
                        'notification_payload' => $payload,
                        'story_id' => (int) ($row['story_id'] ?? 0),
                        'unread' => empty($row['read_at']),
                    ];
                }
            }
        }

        if (function_exists('hw_community_table')) {
            $topics_t = hw_community_table('hw_community_topics');
            $replies_t = hw_community_table('hw_community_replies');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $topics_t)) === $topics_t) {
                $topics = $wpdb->get_results($wpdb->prepare(
                    "SELECT id, title, scope_type, scope_id, created_at FROM {$topics_t}
                     WHERE author_user_id=%d AND status<>'hidden' ORDER BY created_at DESC LIMIT %d",
                    $user_id,
                    min(8, $limit)
                ), ARRAY_A) ?: [];
                foreach ($topics as $topic) {
                    $items[] = [
                        'icon' => 'chat',
                        'title' => __('Community topic', 'default'),
                        'detail' => (string) ($topic['title'] ?? ''),
                        'url' => home_url('/communities/'),
                        'at' => strtotime((string) ($topic['created_at'] ?? '')) ?: 0,
                        'kind' => 'community',
                        'filter_group' => 'community',
                    ];
                }
            }
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $replies_t)) === $replies_t) {
                $replies = $wpdb->get_results($wpdb->prepare(
                    "SELECT r.id, r.body, r.created_at FROM {$replies_t} r
                     WHERE r.author_user_id=%d AND r.status<>'hidden' ORDER BY r.created_at DESC LIMIT %d",
                    $user_id,
                    min(8, $limit)
                ), ARRAY_A) ?: [];
                foreach ($replies as $reply) {
                    $body = wp_trim_words(wp_strip_all_tags((string) ($reply['body'] ?? '')), 12, '…');
                    $items[] = [
                        'icon' => 'chat',
                        'title' => __('Community reply', 'default'),
                        'detail' => $body,
                        'url' => home_url('/communities/'),
                        'at' => strtotime((string) ($reply['created_at'] ?? '')) ?: 0,
                        'kind' => 'community',
                        'filter_group' => 'community',
                    ];
                }
            }
        }

        $chapters = get_posts([
            'post_type' => 'chapter',
            'author' => $user_id,
            'post_status' => $is_owner ? ['publish', 'draft', 'pending', 'private'] : 'publish',
            'posts_per_page' => min(6, $limit),
            'orderby' => 'date',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);
        foreach ($chapters as $chapter) {
            if (!$is_owner && get_post_status($chapter) !== 'publish') {
                continue;
            }
            $items[] = [
                'icon' => 'quill',
                'title' => __('Chapter published', 'default'),
                'detail' => get_the_title($chapter),
                'url' => (string) get_permalink($chapter),
                'at' => strtotime((string) $chapter->post_date_gmt) ?: 0,
                'kind' => 'writing',
                'filter_group' => 'writing',
            ];
        }

        if (function_exists('hw_table_name')) {
            $subs_t = hw_table_name('hw_prompt_submissions');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $subs_t)) === $subs_t) {
                $subs = $wpdb->get_results($wpdb->prepare(
                    "SELECT prompt_id, created_at FROM {$subs_t} WHERE user_id=%d ORDER BY created_at DESC LIMIT %d",
                    $user_id,
                    min(6, $limit)
                ), ARRAY_A) ?: [];
                foreach ($subs as $sub) {
                    $pid = (int) ($sub['prompt_id'] ?? 0);
                    $items[] = [
                        'icon' => 'trophy',
                        'title' => __('Weekly Prompt response', 'default'),
                        'detail' => $pid > 0 ? get_the_title($pid) : __('Weekly Prompt', 'default'),
                        'url' => home_url('/writing-arena/'),
                        'at' => strtotime((string) ($sub['created_at'] ?? '')) ?: 0,
                        'kind' => 'arena',
                        'filter_group' => 'arena',
                    ];
                }
            }
        }

        usort($items, static function ($a, $b) {
            return ((int) ($b['at'] ?? 0)) <=> ((int) ($a['at'] ?? 0));
        });

        if (!$is_owner) {
            $items = array_values(array_filter($items, static function ($row) {
                if (($row['kind'] ?? '') === 'notification') {
                    return false;
                }
                if (($row['kind'] ?? '') === 'xp' && sanitize_key((string) ($row['reason'] ?? '')) === 'behavior_reconcile') {
                    return false;
                }
                return true;
            }));
        }

        if (!empty($filters['filter_group']) && (string) $filters['filter_group'] !== 'all') {
            $want = sanitize_key((string) $filters['filter_group']);
            $items = array_values(array_filter($items, static function ($row) use ($want) {
                return ($row['filter_group'] ?? '') === $want;
            }));
        } elseif (!empty($filters['kind'])) {
            $want = sanitize_key((string) $filters['kind']);
            $items = array_values(array_filter($items, static function ($row) use ($want) {
                return ($row['kind'] ?? '') === $want;
            }));
        }

        $items = array_slice($items, 0, $limit);
        set_transient($cache_key, $items, 60);
        return $items;
    }
}

if (!function_exists('hw_profile_overview_activity')) {
    /**
     * Compact activity snippets for the Overview tab.
     *
     * @return list<array{icon:string,title:string,detail:string}>
     */
    function hw_profile_overview_activity($user_id, $is_author_view, array $reader_stats, array $reader_signals, array $author_stats) {
        unset($is_author_view, $reader_stats, $reader_signals, $author_stats);
        if (!function_exists('hw_profile_activity_feed')) {
            return [];
        }
        $viewer_id = is_user_logged_in() ? get_current_user_id() : 0;
        $feed = hw_profile_activity_feed((int) $user_id, [], 4, $viewer_id);
        if (!$feed) {
            return [];
        }
        $out = [];
        foreach ($feed as $row) {
            $out[] = [
                'icon' => (string) ($row['icon'] ?? 'spark'),
                'title' => (string) ($row['title'] ?? ''),
                'detail' => (string) ($row['detail'] ?? ''),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_profile_badge_blurb')) {
    function hw_profile_badge_blurb(array $def, $tier) {
        $title = (string) ($def['title'] ?? '');
        $track = (string) ($def['track'] ?? '');
        $map = [
            'Chapter Path' => __('Chapters finished reading', 'default'),
            'Story Closer' => __('Stories marked completed', 'default'),
            'Ember Streak' => __('Consecutive reading days', 'default'),
            'Thoughtful Critic' => __('Stories you have rated', 'default'),
            'Commons Voice' => __('Community posts and replies', 'default'),
            'Serial Cadence' => __('Chapters published', 'default'),
            'Worldsmith' => __('Stories created', 'default'),
            'Gathered Flames' => __('Unique readers reached', 'default'),
        ];
        if (isset($map[$title])) {
            return $map[$title];
        }
        return $track === 'author'
            ? __('Author milestone unlocked', 'default')
            : __('Reader milestone unlocked', 'default');
    }
}

if (!function_exists('hw_profile_favorite_genres')) {
    /** @return list<string> */
    function hw_profile_favorite_genres($user_id, $limit = 6) {
        $user_id = absint($user_id);
        $limit = max(1, min(12, (int) $limit));
        if ($user_id <= 0 || !function_exists('hw_tracking_table')) {
            return [];
        }
        global $wpdb;
        $tbl = hw_tracking_table('hw_tracking_state');
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT story_id FROM {$tbl}
             WHERE reader_key=%s AND story_id>0
             GROUP BY story_id
             ORDER BY MAX(COALESCE(last_opened_at, updated_at)) DESC
             LIMIT 40",
            'user_' . $user_id
        ));
        if (!$ids) {
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT story_id FROM {$tbl} WHERE reader_key=%s AND story_id>0 LIMIT 40",
                'user_' . $user_id
            ));
        }
        $names = [];
        foreach (array_map('intval', $ids ?: []) as $sid) {
            $terms = get_the_terms($sid, 'genre');
            if (is_wp_error($terms) || !$terms) {
                $terms = get_the_terms($sid, 'story_genre');
            }
            if (is_wp_error($terms) || !$terms) {
                continue;
            }
            foreach ($terms as $t) {
                $names[$t->name] = true;
            }
        }
        return array_slice(array_keys($names), 0, $limit);
    }
}

if (!function_exists('hw_profile_customize_get')) {
    /** @return array<string,mixed> */
    function hw_profile_customize_get($user_id) {
        $user_id = absint($user_id);
        $social = get_user_meta($user_id, 'hw_profile_social_json', true);
        if (!is_array($social)) {
            $social = [];
        }
        $title_source = sanitize_key((string) get_user_meta($user_id, 'hw_profile_progression_title_source', true));
        if (!in_array($title_source, ['display', 'reader', 'author'], true)) {
            $title_source = 'display';
        }
        return [
            'tagline' => (string) get_user_meta($user_id, 'hw_profile_tagline', true),
            'location' => (string) get_user_meta($user_id, 'hw_profile_location', true),
            'theme' => sanitize_key((string) get_user_meta($user_id, 'hw_profile_theme', true) ?: 'ember'),
            'accent' => sanitize_key((string) get_user_meta($user_id, 'hw_profile_accent', true) ?: 'flame'),
            'frame' => sanitize_key((string) get_user_meta($user_id, 'hw_profile_frame', true) ?: 'gold'),
            'cosmetic_pack' => function_exists('hw_cosmetic_pack_get')
                ? hw_cosmetic_pack_get($user_id)
                : '',
            'banner' => function_exists('hw_profile_banner_resolve')
                ? (string) (hw_profile_banner_resolve($user_id)['url'] ?? '')
                : esc_url_raw((string) get_user_meta($user_id, 'hw_profile_banner_url', true)),
            'banner_config' => function_exists('hw_profile_banner_config_get')
                ? hw_profile_banner_config_get($user_id)
                : [],
            'show_writing' => ((string) get_user_meta($user_id, 'hw_profile_show_writing', true) !== '0'),
            'show_reading' => ((string) get_user_meta($user_id, 'hw_profile_show_reading', true) === '1'),
            'show_location' => ((string) get_user_meta($user_id, 'hw_profile_show_location', true) !== '0'),
            'show_social' => ((string) get_user_meta($user_id, 'hw_profile_show_social', true) !== '0'),
            'show_shelf' => ((string) get_user_meta($user_id, 'hw_profile_show_shelf', true) !== '0'),
            'currently_writing' => (string) get_user_meta($user_id, 'hw_profile_currently_writing', true),
            'show_progression_title' => ((string) get_user_meta($user_id, 'hw_profile_show_progression_title', true) !== '0'),
            'progression_title_source' => $title_source,
            'avatar_attachment_id' => hw_profile_avatar_attachment_id($user_id),
            'avatar_url' => hw_profile_avatar_url($user_id, 128),
            'social' => [
                'twitter' => sanitize_text_field((string) ($social['twitter'] ?? '')),
                'instagram' => sanitize_text_field((string) ($social['instagram'] ?? '')),
                'website' => esc_url_raw((string) ($social['website'] ?? '')),
            ],
        ];
    }
}

if (!function_exists('hw_profile_format_count')) {
    function hw_profile_format_count($n) {
        $n = (int) $n;
        if ($n >= 1000000) {
            return rtrim(rtrim(number_format($n / 1000000, 1), '0'), '.') . 'M';
        }
        if ($n >= 1000) {
            return rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'K';
        }
        return number_format_i18n($n);
    }
}

if (!function_exists('hw_profile_reason_label')) {
    function hw_profile_reason_label($reason) {
        $reason = sanitize_key((string) $reason);
        $map = [
            'chapter_complete' => __('Finished a chapter', 'default'),
            'chapter_publish' => __('Published a chapter', 'default'),
            'shelf_status' => __('Updated shelf', 'default'),
            'review' => __('Left a rating', 'default'),
            'streak_tick' => __('Reading streak', 'default'),
            'community_post' => __('Community post', 'default'),
            'community_react' => __('Community reaction', 'default'),
            'quest_read_chapter' => __('Daily quest: read', 'default'),
            'quest_community_react' => __('Daily quest: react', 'default'),
            'quest_chapter_comment' => __('Daily quest: comment', 'default'),
            'quest_community_post' => __('Daily quest: post', 'default'),
            'quest_finish_story' => __('Weekly quest: finish', 'default'),
            'quest_leave_review' => __('Weekly quest: rate', 'default'),
            'quest_publish_chapter' => __('Weekly quest: publish', 'default'),
            'quest_arena_response' => __('Weekly quest: Weekly Prompt', 'default'),
            'quest_follow_story' => __('Weekly quest: follow', 'default'),
        ];
        if (isset($map[$reason])) {
            return $map[$reason];
        }
        if (strpos($reason, 'badge_') === 0) {
            return __('Badge unlocked', 'default');
        }
        if (strpos($reason, 'quest_') === 0) {
            return __('Quest reward', 'default');
        }
        return $reason !== '' ? $reason : __('Progress', 'default');
    }
}

if (!function_exists('hw_profile_render_seal')) {
    function hw_profile_render_seal($track, array $tier, $streak = 0) {
        $is_author = $track === 'author';
        $label = $is_author ? __('Emberwright', 'default') : __('Wanderer', 'default');
        $xp = (int) ($tier['xp'] ?? 0);
        $xp_min = (int) ($tier['xp_min'] ?? 0);
        $xp_max = (int) ($tier['xp_max'] ?? 1000);
        $pct = isset($tier['progress_pct'])
            ? (float) $tier['progress_pct']
            : (max(1, $xp_max - $xp_min) > 0 ? min(100, round(100 * max(0, $xp - $xp_min) / max(1, $xp_max - $xp_min), 1)) : 0);
        $name = (string) ($tier['name'] ?? '');
        ob_start();
        ?>
        <div class="hw-profile__seal hw-profile__seal--<?php echo esc_attr($track); ?>" data-track="<?php echo esc_attr($track); ?>">
            <p class="hw-profile__seal-kicker"><?php echo esc_html($label); ?></p>
            <p class="hw-profile__seal-name"><?php echo esc_html($name); ?></p>
            <div class="hw-profile__xp" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) (int) $pct); ?>">
                <span class="hw-profile__xp-fill" style="--hw-xp: <?php echo esc_attr((string) $pct); ?>%"></span>
            </div>
            <p class="hw-profile__seal-meta">
                <?php
                echo esc_html(sprintf(
                    /* translators: 1: xp, 2: next tier name */
                    __('%1$s XP · next %2$s', 'default'),
                    number_format_i18n($xp),
                    (string) ($tier['next'] ?? '—')
                ));
                ?>
            </p>
            <?php if ($streak > 0) : ?>
                <p class="hw-profile__streak">
                    <?php
                    echo esc_html($is_author
                        ? sprintf(
                            /* translators: %d: weeks */
                            _n('%d publish week', '%d publish weeks', $streak, 'default'),
                            $streak
                        )
                        : sprintf(
                            /* translators: %d: days */
                            _n('%d-day streak', '%d-day streak', $streak, 'default'),
                            $streak
                        ));
                    ?>
                </p>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_profile_render_badge_card')) {
    function hw_profile_render_badge_card(array $row, $selectable = false, $featured = false) {
        $tier = (int) ($row['tier'] ?? 0);
        $locked = !empty($row['locked']);
        $family = (string) ($row['family'] ?? '');
        $uid = get_current_user_id();
        $use_v2 = function_exists('hw_progression_visual_v2_enabled')
            && hw_progression_visual_v2_enabled($uid)
            && function_exists('hw_progression_render_badge_medal');

        if ($use_v2) {
            ob_start();
            ?>
            <div class="hw-prog-medal-pick<?php echo $featured ? ' is-featured' : ''; ?><?php echo $selectable ? ' is-selectable' : ''; ?>" data-family="<?php echo esc_attr($family); ?>">
                <?php if ($selectable && !$locked) : ?>
                    <label class="hw-prog-medal-pick__pin">
                        <input type="checkbox" name="featured[]" value="<?php echo esc_attr($family); ?>" <?php checked($featured); ?> />
                        <span class="screen-reader-text"><?php esc_html_e('Feature this badge', 'default'); ?></span>
                    </label>
                <?php endif; ?>
                <?php echo hw_progression_render_badge_medal($row, false); // phpcs:ignore ?>
            </div>
            <?php
            return ob_get_clean();
        }

        ob_start();
        ?>
        <article class="hw-profile__badge<?php echo $locked ? ' is-locked' : ' is-earned'; ?><?php echo $featured ? ' is-featured' : ''; ?>" data-family="<?php echo esc_attr($family); ?>">
            <?php if ($selectable && !$locked) : ?>
                <label class="hw-profile__badge-pin">
                    <input type="checkbox" name="featured[]" value="<?php echo esc_attr($family); ?>" <?php checked($featured); ?> />
                    <span class="screen-reader-text"><?php esc_html_e('Feature this badge', 'default'); ?></span>
                </label>
            <?php endif; ?>
            <div class="hw-profile__badge-icon" aria-hidden="true">
                <?php
                if (function_exists('hw_progression_render_icon')) {
                    echo hw_progression_render_icon((string) ($row['icon'] ?? 'star')); // phpcs:ignore
                } else {
                    echo hw_profile_icon((string) ($row['icon'] ?? 'star')); // phpcs:ignore
                }
                ?>
            </div>
            <h3 class="hw-profile__badge-title"><?php echo esc_html((string) $row['title']); ?></h3>
            <?php if ($tier > 0) : ?>
                <p class="hw-profile__badge-metal"><?php echo esc_html((string) $row['metal']); ?></p>
            <?php endif; ?>
            <p class="hw-profile__badge-blurb"><?php echo esc_html((string) $row['blurb']); ?></p>
            <?php if (!empty($row['next_label'])) : ?>
                <p class="hw-profile__badge-next">
                    <?php
                    echo esc_html(sprintf(
                        /* translators: 1: progress, 2: next label */
                        __('Progress %1$d · Next: %2$s', 'default'),
                        (int) ($row['progress'] ?? 0),
                        (string) $row['next_label']
                    ));
                    ?>
                </p>
            <?php elseif ($tier > 0) : ?>
                <p class="hw-profile__badge-next"><?php esc_html_e('Max tier reached', 'default'); ?></p>
            <?php endif; ?>
        </article>
        <?php
        return ob_get_clean();
    }
}


if (!function_exists('hw_profile_enqueue_assets')) {
    function hw_profile_enqueue_assets() {
        if (is_admin() || !hw_profile_is_page()) {
            return;
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = trailingslashit($dir) . 'CSS/HearthWriteProfile.css';
        $js = trailingslashit($dir) . 'JS/HearthWriteProfile.js';
        $deps = ['kchw-hw-frontend-tokens'];
        if (!wp_style_is('kchw-hw-frontend-tokens', 'registered') && !wp_style_is('kchw-hw-frontend-tokens', 'enqueued')) {
            $fe = trailingslashit($dir) . 'CSS/HearthWriteFrontendTokens.css';
            if (is_readable($fe)) {
                wp_enqueue_style(
                    'kchw-hw-frontend-tokens',
                    trailingslashit($uri) . 'CSS/HearthWriteFrontendTokens.css',
                    wp_style_is('kchw-hw-design-tokens', 'registered') || wp_style_is('kchw-hw-design-tokens', 'enqueued')
                        ? ['kchw-hw-design-tokens']
                        : [],
                    (string) filemtime($fe)
                );
            } else {
                $deps = wp_style_is('kchw-hw-design-tokens', 'registered') || wp_style_is('kchw-hw-design-tokens', 'enqueued')
                    ? ['kchw-hw-design-tokens']
                    : [];
            }
        }
        $uid = get_current_user_id();
        if ($uid <= 0 && isset($_GET['user'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $uid = absint(wp_unslash($_GET['user'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        if (function_exists('hw_progression_visual_v2_enabled') && hw_progression_visual_v2_enabled($uid)) {
            $prog_css = trailingslashit($dir) . 'CSS/HearthWriteProgression.css';
            if (is_readable($prog_css)) {
                wp_enqueue_style(
                    'hw-progression',
                    trailingslashit($uri) . 'CSS/HearthWriteProgression.css',
                    $deps,
                    (string) filemtime($prog_css)
                );
                $deps[] = 'hw-progression';
            }
        }
        if (function_exists('hw_embers_enabled') && hw_embers_enabled()) {
            $emb_css = trailingslashit($dir) . 'CSS/HearthWriteEmbers.css';
            if (is_readable($emb_css)) {
                wp_enqueue_style(
                    'hw-embers',
                    trailingslashit($uri) . 'CSS/HearthWriteEmbers.css',
                    $deps,
                    (string) filemtime($emb_css)
                );
                $deps[] = 'hw-embers';
            }
        }
        if (function_exists('hw_notifications_enqueue_card_styles')) {
            hw_notifications_enqueue_card_styles();
            $deps[] = 'hw-notifications';
        }
        if (is_readable($css)) {
            wp_enqueue_style(
                'hw-profile',
                trailingslashit($uri) . 'CSS/HearthWriteProfile.css',
                $deps,
                (string) filemtime($css)
            );
        }
        if (is_readable($js)) {
            wp_enqueue_script(
                'hw-profile',
                trailingslashit($uri) . 'JS/HearthWriteProfile.js',
                [],
                (string) filemtime($js),
                true
            );
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_profile_enqueue_assets', 45);

add_filter('body_class', static function ($classes) {
    if (hw_profile_is_page()) {
        $classes[] = 'hw-profile-page';
        $classes[] = 'hw-hide-entry-title';
        $uid = get_current_user_id();
        if ($uid <= 0 && isset($_GET['user'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $uid = absint(wp_unslash($_GET['user'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        if (function_exists('hw_progression_visual_v2_enabled') && hw_progression_visual_v2_enabled($uid)) {
            $classes[] = 'hw-progression-v2';
        }
    }
    return $classes;
});

// Register RPG profile shortcode (canonical; Community no longer registers hearthwrite_profile).
add_action('init', static function () {
    add_shortcode('hearthwrite_profile', 'hw_profile_rpg_shortcode');
}, 20);
