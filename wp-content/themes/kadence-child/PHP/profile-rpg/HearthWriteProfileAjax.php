<?php
/**
 * Profile AJAX write handlers: bio/digest save, featured showcase, display mode,
 * and avatar/banner upload plus removal.
 *
 * Split out of HearthWriteProfile.php. Every action here is described in
 * hw_ajax_action_registry(), which enforces auth and rate limits pre-dispatch.
 *
 * @see docs/module-split-plan-phase2.md
 * @see docs/ajax-endpoints.md
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_ajax_hw_save_reader_genres', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    $genres = isset($_POST['genres']) ? array_map('sanitize_key', (array) wp_unslash($_POST['genres'])) : [];
    $genres = array_slice(array_values(array_filter($genres)), 0, 3);
    update_user_meta(get_current_user_id(), 'hw_reader_genre_prefs', $genres);
    wp_send_json_success(['genres' => $genres]);
});

// Canonical profile save (identity + bio + digest). Featured fields use hw_profile_save_featured.
add_action('wp_ajax_hw_profile_save', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('profile_save', 20, 300);
    }
    $uid = get_current_user_id();
    if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned($uid)) {
        wp_send_json_error(['message' => __('Your account is restricted from editing public profile fields.', 'default')], 403);
    }
    $bio = isset($_POST['bio']) ? sanitize_textarea_field(wp_unslash((string) $_POST['bio'])) : '';
    if (strlen($bio) > 600) {
        $bio = substr($bio, 0, 600);
    }
    $user_update = ['ID' => $uid];
    if (isset($_POST['display_name'])) {
        $display_name = mb_substr(sanitize_text_field(wp_unslash((string) $_POST['display_name'])), 0, 80);
        if ($display_name === '') {
            wp_send_json_error(['message' => __('Display name is required.', 'default')], 400);
        }
        $user_update['display_name'] = $display_name;
    }
    if (isset($_POST['handle'])) {
        $handle = mb_substr(sanitize_title(sanitize_text_field(wp_unslash((string) $_POST['handle']))), 0, 50);
        if ($handle === '') {
            wp_send_json_error(['message' => __('Handle is required.', 'default')], 400);
        }
        $existing_handle = get_user_by('slug', $handle);
        if ($existing_handle && (int) $existing_handle->ID !== $uid) {
            wp_send_json_error(['message' => __('That handle is already in use.', 'default')], 400);
        }
        $user_update['user_nicename'] = $handle;
    }
    if (count($user_update) > 1) {
        $updated_user = wp_update_user($user_update);
        if (is_wp_error($updated_user)) {
            wp_send_json_error(['message' => $updated_user->get_error_message()], 400);
        }
    }
    update_user_meta($uid, 'hw_profile_bio', $bio);

    if (isset($_POST['author_genres'])) {
        $taxonomy = taxonomy_exists('genre')
            ? 'genre'
            : (taxonomy_exists('story_genre') ? 'story_genre' : '');
        if ($taxonomy !== '') {
            $selected_terms = [];
            foreach (array_slice(array_map('absint', (array) wp_unslash($_POST['author_genres'])), 0, 3) as $term_id) {
                $term = $term_id > 0 ? get_term($term_id, $taxonomy) : null;
                if ($term && !is_wp_error($term)) {
                    $selected_terms[$term->term_id] = $term;
                }
            }
            $all_terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false]);
            $genre_names = [];
            foreach (is_array($all_terms) ? $all_terms : [] as $term) {
                $genre_names[strtolower((string) $term->name)] = true;
                $genre_names[strtolower((string) $term->slug)] = true;
            }
            $existing_tags = get_user_meta($uid, 'hw_profile_identity_tags', true);
            $other_tags = array_values(array_filter(array_map('sanitize_text_field', is_array($existing_tags) ? $existing_tags : []), static function ($tag) use ($genre_names) {
                return !isset($genre_names[strtolower($tag)]) && !isset($genre_names[strtolower(sanitize_title($tag))]);
            }));
            $profile_tags = array_slice(array_merge(
                array_map(static function ($term) {
                    return (string) $term->name;
                }, array_values($selected_terms)),
                $other_tags
            ), 0, 5);
            update_user_meta($uid, 'hw_profile_identity_tags', $profile_tags);
        }
    }

    $digest = isset($_POST['digest']) && sanitize_key(wp_unslash((string) $_POST['digest'])) === '1' ? '1' : '0';
    update_user_meta($uid, 'hw_email_community_digest', $digest);
    $user = get_userdata($uid);
    wp_send_json_success([
        'ok' => true,
        'bio' => $bio,
        'digest' => $digest,
        'display_name' => $user ? (string) $user->display_name : '',
        'handle' => $user ? (string) $user->user_nicename : '',
    ]);
});

add_action('wp_ajax_hw_profile_save_featured', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    $uid = get_current_user_id();
    if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned($uid)) {
        wp_send_json_error(['message' => __('Your account is restricted from editing public profile fields.', 'default')], 403);
    }
    $bio = isset($_POST['bio']) ? sanitize_textarea_field(wp_unslash((string) $_POST['bio'])) : '';
    $bio = mb_substr($bio, 0, 600);
    update_user_meta($uid, 'hw_profile_bio', $bio);
    $digest = !empty($_POST['digest']) ? '1' : '0';
    update_user_meta($uid, 'hw_email_community_digest', $digest);

    $tagline = isset($_POST['tagline']) ? sanitize_text_field(wp_unslash((string) $_POST['tagline'])) : '';
    update_user_meta($uid, 'hw_profile_tagline', mb_substr($tagline, 0, 120));
    $location = isset($_POST['location']) ? sanitize_text_field(wp_unslash((string) $_POST['location'])) : '';
    update_user_meta($uid, 'hw_profile_location', mb_substr($location, 0, 80));
    $currently = isset($_POST['currently_writing']) ? sanitize_text_field(wp_unslash((string) $_POST['currently_writing'])) : '';
    update_user_meta($uid, 'hw_profile_currently_writing', mb_substr($currently, 0, 120));

    $theme = isset($_POST['theme']) ? sanitize_key(wp_unslash((string) $_POST['theme'])) : 'ember';
    if (!in_array($theme, ['ember', 'ink', 'night', 'hearth'], true)) {
        $theme = 'ember';
    }
    update_user_meta($uid, 'hw_profile_theme', $theme);

    $accent = isset($_POST['accent']) ? sanitize_key(wp_unslash((string) $_POST['accent'])) : 'flame';
    if (!in_array($accent, ['flame', 'gold', 'rose', 'jade'], true)) {
        $accent = 'flame';
    }
    update_user_meta($uid, 'hw_profile_accent', $accent);

    $frame = isset($_POST['frame']) ? sanitize_key(wp_unslash((string) $_POST['frame'])) : 'gold';
    if (!in_array($frame, ['gold', 'silver', 'ember', 'none'], true)) {
        $frame = 'gold';
    }
    update_user_meta($uid, 'hw_profile_frame', $frame);

    if (function_exists('hw_cosmetic_pack_set') && isset($_POST['cosmetic_pack'])) {
        $pack_id = sanitize_key((string) wp_unslash($_POST['cosmetic_pack']));
        if ($pack_id !== '' && function_exists('hw_cosmetic_pack_user_owns') && !hw_cosmetic_pack_user_owns($uid, $pack_id)) {
            wp_send_json_error(['message' => __('That cosmetic pack is locked.', 'default')], 403);
        }
        hw_cosmetic_pack_set($uid, $pack_id);
    }

    if (function_exists('hw_profile_banner_config_save')) {
        hw_profile_banner_config_save($uid, [
            'source' => isset($_POST['banner_source']) ? sanitize_key((string) wp_unslash($_POST['banner_source'])) : 'none',
            'preset' => isset($_POST['banner_preset']) ? sanitize_key((string) wp_unslash($_POST['banner_preset'])) : '',
            'focal_y' => isset($_POST['banner_focal_y']) ? intval(wp_unslash($_POST['banner_focal_y'])) : 40,
            'veil' => isset($_POST['banner_veil']) ? sanitize_key((string) wp_unslash($_POST['banner_veil'])) : 'medium',
        ]);
    } elseif (isset($_POST['banner'])) {
        $banner = esc_url_raw(wp_unslash((string) $_POST['banner']));
        update_user_meta($uid, 'hw_profile_banner_url', $banner);
    }

    update_user_meta($uid, 'hw_profile_show_writing', !empty($_POST['show_writing']) ? '1' : '0');
    update_user_meta($uid, 'hw_profile_show_reading', !empty($_POST['show_reading']) ? '1' : '0');
    update_user_meta($uid, 'hw_profile_show_location', !empty($_POST['show_location']) ? '1' : '0');
    update_user_meta($uid, 'hw_profile_show_social', !empty($_POST['show_social']) ? '1' : '0');
    update_user_meta($uid, 'hw_profile_show_shelf', !empty($_POST['show_shelf']) ? '1' : '0');

    update_user_meta($uid, 'hw_profile_show_progression_title', !empty($_POST['show_progression_title']) ? '1' : '0');
    $title_source = isset($_POST['progression_title_source']) ? sanitize_key(wp_unslash((string) $_POST['progression_title_source'])) : 'display';
    if (!in_array($title_source, ['display', 'reader', 'author'], true)) {
        $title_source = 'display';
    }
    update_user_meta($uid, 'hw_profile_progression_title_source', $title_source);

    $social = [
        'twitter' => isset($_POST['social_twitter']) ? sanitize_text_field(wp_unslash((string) $_POST['social_twitter'])) : '',
        'instagram' => isset($_POST['social_instagram']) ? sanitize_text_field(wp_unslash((string) $_POST['social_instagram'])) : '',
        'website' => isset($_POST['social_website']) ? esc_url_raw(wp_unslash((string) $_POST['social_website'])) : '',
    ];
    update_user_meta($uid, 'hw_profile_social_json', $social);

    $featured = [];
    if (isset($_POST['featured']) && is_array($_POST['featured'])) {
        $featured = array_map('sanitize_key', wp_unslash($_POST['featured']));
    } elseif (isset($_POST['featured_csv'])) {
        $featured = array_filter(array_map('sanitize_key', explode(',', sanitize_text_field(wp_unslash((string) $_POST['featured_csv'])))));
    }
    if (function_exists('hw_progression_featured_set')) {
        $highest = function_exists('hw_progression_highest_tiers') ? hw_progression_highest_tiers($uid) : [];
        $featured = array_values(array_filter($featured, static function ($f) use ($highest) {
            return !empty($highest[$f]);
        }));
        hw_progression_featured_set($uid, $featured);
    }

    if (isset($_POST['profile_loves'])) {
        $loves_raw = sanitize_textarea_field(wp_unslash((string) $_POST['profile_loves']));
        $loves = array_slice(
            array_values(array_filter(array_map('sanitize_text_field', preg_split('/\r\n|\r|\n/', $loves_raw) ?: []))),
            0,
            8
        );
        update_user_meta($uid, 'hw_profile_loves', $loves);
    }
    if (isset($_POST['profile_obsessed'])) {
        update_user_meta($uid, 'hw_profile_obsessed', mb_substr(sanitize_text_field(wp_unslash((string) $_POST['profile_obsessed'])), 0, 120));
    }
    if (isset($_POST['identity_tags'])) {
        $tags = array_slice(
            array_values(array_filter(array_map('sanitize_text_field', array_map('trim', explode(',', sanitize_text_field(wp_unslash((string) $_POST['identity_tags']))))))),
            0,
            5
        );
        update_user_meta($uid, 'hw_profile_identity_tags', $tags);
    }
    if (isset($_POST['recommend_story_id'])) {
        $rec = max(0, absint($_POST['recommend_story_id']));
        if ($rec > 0 && get_post_type($rec) !== 'story') {
            $rec = 0;
        }
        update_user_meta($uid, 'hw_profile_recommend_story_id', $rec);
    }
    if (isset($_POST['featured_story_id'])) {
        $feat = max(0, absint($_POST['featured_story_id']));
        if ($feat > 0 && ((int) get_post_field('post_author', $feat) !== $uid || get_post_type($feat) !== 'story')) {
            $feat = 0;
        }
        update_user_meta($uid, 'hw_profile_featured_story_id', $feat);
    }
    update_user_meta($uid, 'hw_profile_show_guestbook', !empty($_POST['show_guestbook']) ? '1' : '0');
    update_user_meta($uid, 'hw_profile_show_shelf_public', !empty($_POST['show_shelf_public']) ? '1' : '0');

    if (function_exists('hw_profile_hero_stats_save')) {
        hw_profile_hero_stats_save($uid, [
            'reader_0' => isset($_POST['hero_stats_reader_0']) ? sanitize_key((string) wp_unslash($_POST['hero_stats_reader_0'])) : '',
            'reader_1' => isset($_POST['hero_stats_reader_1']) ? sanitize_key((string) wp_unslash($_POST['hero_stats_reader_1'])) : '',
            'reader_2' => isset($_POST['hero_stats_reader_2']) ? sanitize_key((string) wp_unslash($_POST['hero_stats_reader_2'])) : '',
            'author_0' => isset($_POST['hero_stats_author_0']) ? sanitize_key((string) wp_unslash($_POST['hero_stats_author_0'])) : '',
            'author_1' => isset($_POST['hero_stats_author_1']) ? sanitize_key((string) wp_unslash($_POST['hero_stats_author_1'])) : '',
            'author_2' => isset($_POST['hero_stats_author_2']) ? sanitize_key((string) wp_unslash($_POST['hero_stats_author_2'])) : '',
        ]);
    }

    if (isset($_POST['footer_quote'])) {
        $quote = sanitize_text_field(wp_unslash((string) $_POST['footer_quote']));
        $quote = mb_substr($quote, 0, 160);
        if ($quote === '') {
            delete_user_meta($uid, 'hw_profile_footer_quote');
        } else {
            update_user_meta($uid, 'hw_profile_footer_quote', $quote);
        }
    }

    $reader_allowed = ['featured', 'streak', 'genres', 'favorites', 'quote', 'seals', 'reading'];
    $author_allowed = ['featured', 'streak', 'latest', 'published', 'note', 'seals', 'prompts'];
    if (isset($_POST['box_order_reader'])) {
        $raw_r = array_map('sanitize_key', explode(',', sanitize_text_field(wp_unslash((string) $_POST['box_order_reader']))));
        $clean_r = array_values(array_unique(array_intersect($raw_r, $reader_allowed)));
        foreach ($reader_allowed as $k) {
            if (!in_array($k, $clean_r, true)) {
                $clean_r[] = $k;
            }
        }
        update_user_meta($uid, 'hw_profile_box_order_reader', $clean_r);
    }
    if (isset($_POST['box_order_author'])) {
        $raw_a = array_map('sanitize_key', explode(',', sanitize_text_field(wp_unslash((string) $_POST['box_order_author']))));
        $clean_a = array_values(array_unique(array_intersect($raw_a, $author_allowed)));
        foreach ($author_allowed as $k) {
            if (!in_array($k, $clean_a, true)) {
                $clean_a[] = $k;
            }
        }
        update_user_meta($uid, 'hw_profile_box_order_author', $clean_a);
    }
    if (isset($_POST['hidden_boxes'])) {
        $raw_h = array_filter(array_map('sanitize_key', explode(',', sanitize_text_field(wp_unslash((string) $_POST['hidden_boxes'])))));
        $valid_h = [];
        foreach ($raw_h as $item) {
            if (preg_match('/^(reader|author)_[a-z_]+$/', $item)) {
                $valid_h[] = $item;
            }
        }
        update_user_meta($uid, 'hw_profile_hidden_boxes', array_values(array_unique($valid_h)));
    }

    if (isset($_POST['avatar_frame_id'])) {
        $frame_item_id = absint($_POST['avatar_frame_id']);
        if ($frame_item_id === 0) {
            if (function_exists('hw_cosmetics_unequip')) {
                hw_cosmetics_unequip($uid, 'avatar_frame');
            }
        } elseif (function_exists('hw_cosmetics_equip')) {
            hw_cosmetics_equip($uid, $frame_item_id);
        }
    }

    if (function_exists('hw_profile_user_stats_save')) {
        if (isset($_POST['selected_stats']) && is_array($_POST['selected_stats'])) {
            $sel_stats = array_map('sanitize_key', wp_unslash($_POST['selected_stats']));
            hw_profile_user_stats_save($uid, $sel_stats);
        } elseif (isset($_POST['selected_stats_csv'])) {
            $sel_stats = array_filter(array_map('sanitize_key', explode(',', sanitize_text_field(wp_unslash((string) $_POST['selected_stats_csv'])))));
            if (!empty($sel_stats)) {
                hw_profile_user_stats_save($uid, $sel_stats);
            }
        }
    }

    wp_send_json_success([
        'bio' => $bio,
        'tagline' => $tagline,
        'featured' => $featured,
        'reload' => true,
    ]);
});

add_action('wp_ajax_hw_profile_save_layout', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    $uid = get_current_user_id();
    $reader_allowed = ['featured', 'streak', 'genres', 'favorites', 'quote', 'seals', 'reading'];
    $author_allowed = ['featured', 'streak', 'latest', 'published', 'note', 'seals', 'prompts'];

    if (isset($_POST['box_order_reader'])) {
        $raw_r = array_map('sanitize_key', explode(',', sanitize_text_field(wp_unslash((string) $_POST['box_order_reader']))));
        $clean_r = array_values(array_unique(array_intersect($raw_r, $reader_allowed)));
        foreach ($reader_allowed as $k) {
            if (!in_array($k, $clean_r, true)) {
                $clean_r[] = $k;
            }
        }
        update_user_meta($uid, 'hw_profile_box_order_reader', $clean_r);
    }
    if (isset($_POST['box_order_author'])) {
        $raw_a = array_map('sanitize_key', explode(',', sanitize_text_field(wp_unslash((string) $_POST['box_order_author']))));
        $clean_a = array_values(array_unique(array_intersect($raw_a, $author_allowed)));
        foreach ($author_allowed as $k) {
            if (!in_array($k, $clean_a, true)) {
                $clean_a[] = $k;
            }
        }
        update_user_meta($uid, 'hw_profile_box_order_author', $clean_a);
    }
    if (isset($_POST['hidden_boxes'])) {
        $raw_h = array_filter(array_map('sanitize_key', explode(',', sanitize_text_field(wp_unslash((string) $_POST['hidden_boxes'])))));
        $valid_h = [];
        foreach ($raw_h as $item) {
            if (preg_match('/^(reader|author)_[a-z_]+$/', $item)) {
                $valid_h[] = $item;
            }
        }
        update_user_meta($uid, 'hw_profile_hidden_boxes', array_values(array_unique($valid_h)));
    }
    if (isset($_POST['box_spans'])) {
        $raw_spans = sanitize_text_field(wp_unslash((string) $_POST['box_spans']));
        $decoded = json_decode($raw_spans, true);
        $clean_spans = ['reader' => [], 'author' => []];
        $allowed_map = [
            'reader' => $reader_allowed,
            'author' => $author_allowed,
        ];
        if (is_array($decoded)) {
            foreach (['reader', 'author'] as $mode) {
                if (!empty($decoded[$mode]) && is_array($decoded[$mode])) {
                    foreach ($decoded[$mode] as $k => $v) {
                        $k = sanitize_key((string) $k);
                        $n = absint($v);
                        if (in_array($k, $allowed_map[$mode], true) && in_array($n, [1, 2, 3], true)) {
                            $clean_spans[$mode][$k] = $n;
                        }
                    }
                }
            }
        }
        update_user_meta($uid, 'hw_profile_box_spans', $clean_spans);
    }
    wp_send_json_success(['ok' => true]);
});

add_filter('hw_ajax_action_registry', static function (array $registry): array {
    $registry['hw_profile_save_selected_stats'] = ['limit' => 30];
    return $registry;
});

add_action('wp_ajax_hw_profile_save_selected_stats', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('profile_save_selected_stats', 30, 300);
    }
    if (!function_exists('hw_profile_user_stats_save') || !function_exists('hw_profile_user_stats_catalog')) {
        wp_send_json_error(['message' => __('Stats customization unavailable.', 'default')], 500);
    }
    $uid = get_current_user_id();
    $raw = [];
    if (isset($_POST['stats']) && is_array($_POST['stats'])) {
        $raw = array_map('sanitize_key', wp_unslash($_POST['stats']));
    } elseif (isset($_POST['stats_csv'])) {
        $raw = array_filter(array_map('sanitize_key', explode(',', sanitize_text_field(wp_unslash((string) $_POST['stats_csv'])))));
    }
    $catalog = hw_profile_user_stats_catalog();
    $valid = [];
    foreach ($raw as $k) {
        if (isset($catalog[$k]) && !in_array($k, $valid, true)) {
            $valid[] = $k;
        }
    }
    if (count($valid) < 3 || count($valid) > 6) {
        wp_send_json_error(['message' => __('Choose between 3 and 6 stats to display.', 'default')], 400);
    }
    $saved = hw_profile_user_stats_save($uid, $valid);
    wp_send_json_success([
        'ok' => true,
        'stats' => $saved,
        'message' => __('Stats updated.', 'default'),
    ]);
});

add_action('wp_ajax_hw_profile_set_display_mode', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash((string) $_POST['mode'])) : '';
    if (!hw_profile_display_mode_set(get_current_user_id(), $mode)) {
        wp_send_json_error(['message' => 'Invalid mode'], 400);
    }
    wp_send_json_success(['mode' => $mode, 'reload' => false]);
});

add_action('wp_ajax_hw_profile_upload_avatar', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('profile_avatar_upload', 10, 300);
    }
    $uid = get_current_user_id();
    if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned($uid)) {
        wp_send_json_error(['message' => __('Your account cannot change profile media right now.', 'default')], 403);
    }
    if (function_exists('hw_moderation_ugc_gate_ok')) {
        $gate = hw_moderation_ugc_gate_ok($uid, 'avatar');
        if (empty($gate['ok'])) {
            wp_send_json_error(['message' => $gate['message'] ?: __('Not allowed.', 'default')], 403);
        }
    }
    $upload = hw_profile_handle_avatar_upload();
    if (empty($upload['ok'])) {
        wp_send_json_error(['message' => (string) ($upload['error'] ?? __('Could not upload photo.', 'default'))]);
    }
    $attachment_id = (int) ($upload['attachment_id'] ?? 0);
    $prev = hw_profile_avatar_attachment_id($uid);
    update_user_meta($uid, 'hw_profile_avatar_attachment_id', $attachment_id);
    if ($prev > 0 && $prev !== $attachment_id) {
        wp_delete_attachment($prev, true);
    }
    wp_send_json_success([
        'attachment_id' => $attachment_id,
        'url' => hw_profile_avatar_url($uid, 128),
        'message' => __('Profile photo updated.', 'default'),
    ]);
});

add_action('wp_ajax_hw_profile_upload_banner', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    if (!function_exists('hw_profile_handle_banner_upload')) {
        wp_send_json_error(['message' => __('Banner upload unavailable.', 'default')]);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('profile_banner_upload', 8, 300);
    }
    $uid = get_current_user_id();
    if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned($uid)) {
        wp_send_json_error(['message' => __('Your account cannot change profile media right now.', 'default')], 403);
    }
    if (function_exists('hw_moderation_ugc_gate_ok')) {
        $gate = hw_moderation_ugc_gate_ok($uid, 'banner');
        if (empty($gate['ok'])) {
            wp_send_json_error(['message' => $gate['message'] ?: __('Not allowed.', 'default')], 403);
        }
    }
    $upload = hw_profile_handle_banner_upload();
    if (empty($upload['ok'])) {
        wp_send_json_error([
            'message' => (string) ($upload['error'] ?? __('Could not upload banner.', 'default')),
            'held' => !empty($upload['held']),
        ]);
    }
    $attachment_id = (int) ($upload['attachment_id'] ?? 0);
    $prev = hw_profile_banner_attachment_id($uid);
    update_user_meta($uid, 'hw_profile_banner_attachment_id', $attachment_id);
    if ($prev > 0 && $prev !== $attachment_id) {
        wp_delete_attachment($prev, true);
    }
    if (function_exists('hw_profile_banner_config_save')) {
        hw_profile_banner_config_save($uid, [
            'source' => 'upload',
            'preset' => '',
            'focal_y' => isset($_POST['banner_focal_y']) ? intval(wp_unslash($_POST['banner_focal_y'])) : 40,
            'veil' => isset($_POST['banner_veil']) ? sanitize_key((string) wp_unslash($_POST['banner_veil'])) : 'medium',
        ]);
    }
    delete_user_meta($uid, 'hw_profile_banner_url');
    wp_send_json_success([
        'attachment_id' => $attachment_id,
        'url' => (string) ($upload['url'] ?? ''),
        'approved' => !empty($upload['approved']),
        'message' => (string) ($upload['message'] ?? __('Banner approved and applied.', 'default')),
    ]);
});

add_action('wp_ajax_hw_profile_remove_banner', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    $uid = get_current_user_id();
    $prev = hw_profile_banner_attachment_id($uid);
    delete_user_meta($uid, 'hw_profile_banner_attachment_id');
    delete_user_meta($uid, 'hw_profile_banner_url');
    if (function_exists('hw_profile_banner_config_save')) {
        hw_profile_banner_config_save($uid, ['source' => 'none', 'preset' => '']);
    }
    if ($prev > 0) {
        wp_delete_attachment($prev, true);
    }
    wp_send_json_success([
        'message' => __('Banner removed.', 'default'),
    ]);
});

add_action('wp_ajax_hw_profile_remove_avatar', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    $uid = get_current_user_id();
    $prev = hw_profile_avatar_attachment_id($uid);
    delete_user_meta($uid, 'hw_profile_avatar_attachment_id');
    if ($prev > 0) {
        wp_delete_attachment($prev, true);
    }
    wp_send_json_success([
        'url' => get_avatar_url($uid, ['size' => 128]),
        'message' => __('Profile photo removed.', 'default'),
    ]);
});
