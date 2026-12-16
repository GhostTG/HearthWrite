<?php
/**
 * HearthWrite Profile — community, library, author stories, reading shelves, avatar/banner, and customization helpers.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_profile_library_snapshot')) {
    /**
     * @return array{continue:int,shelves:array<string,int>,library_url:string}
     * @param mixed $user_id
     */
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
     * @param mixed $limit
     * @param mixed $user_id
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
     * @param mixed $user_id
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
            $following = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE reader_key=%s AND interaction_type=%s",
                $tbl,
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
    /**
     * @return list<string>
     * @param mixed $limit
     * @param mixed $user_id
     */
    function hw_profile_author_genres($user_id, $limit = 8) {
        $user_id = absint($user_id);
        $names = [];
        $genre_taxonomy = taxonomy_exists('genre')
            ? 'genre'
            : (taxonomy_exists('story_genre') ? 'story_genre' : '');
        if ($genre_taxonomy !== '') {
            $identity_tags = get_user_meta($user_id, 'hw_profile_identity_tags', true);
            foreach (is_array($identity_tags) ? $identity_tags : [] as $identity_tag) {
                $identity_tag = sanitize_text_field((string) $identity_tag);
                $term = $identity_tag !== '' ? get_term_by('name', $identity_tag, $genre_taxonomy) : false;
                if (!$term && $identity_tag !== '') {
                    $term = get_term_by('slug', sanitize_title($identity_tag), $genre_taxonomy);
                }
                if ($term && !is_wp_error($term)) {
                    $names[$term->name] = true;
                }
            }
        }

        $ids = get_posts([
            'post_type' => 'story',
            'author' => $user_id,
            'post_status' => 'publish',
            'posts_per_page' => 40,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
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
    /**
     * @param mixed $mode
     * @param mixed $user_id
     * @return mixed
     */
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
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified by AJAX caller; upload validated via is_uploaded_file and finfo_file.
        if (empty($_FILES['avatar']) || !isset($_FILES['avatar']['tmp_name']) || !is_uploaded_file($_FILES['avatar']['tmp_name'])) {
            return ['ok' => false, 'error' => __('No photo received.', 'default')];
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified by AJAX caller; validated below before wp_handle_upload.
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
     * @param mixed $user_id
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
            $following = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE reader_key=%s AND interaction_type=%s",
                $tbl,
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
    /**
     * @return mixed
     */
    function hw_profile_default_footer_quote() {
        return __('“A reader lives a thousand lives before they die.”', 'default');
    }
}

if (!function_exists('hw_profile_footer_quote_get')) {
    /**
     * @param mixed $user_id
     * @return mixed
     */
    function hw_profile_footer_quote_get($user_id) {
        $user_id = absint($user_id);
        $custom = sanitize_text_field((string) get_user_meta($user_id, 'hw_profile_footer_quote', true));
        $custom = mb_substr($custom, 0, 160);
        return $custom !== '' ? $custom : hw_profile_default_footer_quote();
    }
}

if (!function_exists('hw_profile_reading_card_from_story')) {
    /**
     * Build a continue-style card for a specific story (recommend override).
     *
     * @return array{story_id:int,title:string,url:string,thumb:string,progress:int,author:string}|null
     * @param mixed $allow_private
     * @param mixed $story_id
     * @param mixed $user_id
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
                "SELECT MAX(milestone_reached) FROM %i WHERE reader_key=%s AND story_id=%d",
                $tbl,
                'user_' . $user_id,
                $story_id
            ));
            $done = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT MAX(completed) FROM %i WHERE reader_key=%s AND story_id=%d",
                $tbl,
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
     * @param mixed $user_id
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
     * @param mixed $limit
     * @param mixed $user_id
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
                    "SELECT MAX(milestone_reached) FROM %i WHERE reader_key=%s AND story_id=%d",
                    $tbl,
                    'user_' . $user_id,
                    $sid
                ));
                $done = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT MAX(completed) FROM %i WHERE reader_key=%s AND story_id=%d",
                    $tbl,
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

if (!function_exists('hw_profile_favorite_genres')) {
    /**
     * @return list<string>
     * @param mixed $limit
     * @param mixed $user_id
     */
    function hw_profile_favorite_genres($user_id, $limit = 6) {
        $user_id = absint($user_id);
        $limit = max(1, min(12, (int) $limit));
        if ($user_id <= 0 || !function_exists('hw_tracking_table')) {
            return [];
        }
        global $wpdb;
        $tbl = hw_tracking_table('hw_tracking_state');
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT story_id FROM %i
             WHERE reader_key=%s AND story_id>0
             GROUP BY story_id
             ORDER BY MAX(COALESCE(last_opened_at, updated_at)) DESC
             LIMIT 40",
            $tbl,
            'user_' . $user_id
        ));
        if (!$ids) {
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT story_id FROM %i WHERE reader_key=%s AND story_id>0 LIMIT 40",
                $tbl,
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
    /**
     * @return array<string,mixed>
     * @param mixed $user_id
     */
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
            'show_location' => false, /* Tre lock 2026-09-28: location feature removed */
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
    /**
     * @param mixed $n
     * @return mixed
     */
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
