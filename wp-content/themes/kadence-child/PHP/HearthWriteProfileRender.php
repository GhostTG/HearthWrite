<?php
/**
 * The hearthwrite_profile shortcode renderer.
 *
 * Data helpers, stat catalogs, and activity queries stay in HearthWriteProfile.php;
 * this file is the markup for the profile page.
 *
 * @see docs/module-split-plan-phase2.md
 * @see docs/progression-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_profile_rpg_shortcode')) {
    function hw_profile_rpg_shortcode($atts = []) {
        $atts = shortcode_atts(['user' => 0], (array) $atts, 'hearthwrite_profile');
        $uid = function_exists('hw_profile_resolve_user_id')
            ? hw_profile_resolve_user_id($atts)
            : absint($atts['user']);
        if ($uid <= 0 && is_user_logged_in()) {
            $uid = get_current_user_id();
        }
        if ($uid <= 0) {
            return '<p class="hw-profile__hint">' . esc_html__('Log in to view your profile, or pass ?user=ID.', 'default') . '</p>';
        }
        $user = get_userdata($uid);
        if (!$user) {
            return '<p class="hw-profile__hint">' . esc_html__('Profile not found.', 'default') . '</p>';
        }

        $viewer_id = get_current_user_id();
        $is_self = $viewer_id === $uid;
        if (
            !$is_self
            && function_exists('hw_account_profile_visible_to_viewer')
            && !hw_account_profile_visible_to_viewer($uid, $viewer_id)
        ) {
            return '<p class="hw-profile__hint">' . esc_html__('This profile is private.', 'default') . '</p>';
        }
        if (function_exists('hw_account_is_orphan_author') && hw_account_is_orphan_author($uid) && !$is_self) {
            return '<p class="hw-profile__hint">' . esc_html__('This is a system account for stories kept online after an author left.', 'default') . '</p>';
        }
        $bio = function_exists('hw_profile_get_bio') ? hw_profile_get_bio($uid) : (string) get_user_meta($uid, 'hw_profile_bio', true);
        $digest_on = $is_self && ((string) get_user_meta($uid, 'hw_email_community_digest', true) === '1');
        $commons_trust = function_exists('hw_community_user_rep_total')
            ? (int) hw_community_user_rep_total($uid)
            : max(0, (int) get_user_meta($uid, 'hw_community_reputation', true));
        $cx = hw_profile_customize_get($uid);
        if (function_exists('hw_cosmetics_equipped_item')) {
            $eq_theme = hw_cosmetics_equipped_item($uid, 'theme');
            if ($eq_theme && !empty($eq_theme['asset_key'])) {
                $shell = sanitize_key((string) $eq_theme['asset_key']);
                if (in_array($shell, ['ember', 'ink', 'night', 'hearth'], true)) {
                    $cx['theme'] = $shell;
                }
            }
        }
        $stats = hw_profile_public_stats($uid);
        $reader_stats = hw_profile_reader_stats($uid);
        $author_genres = hw_profile_author_genres($uid, 6);
        $reader_genres = hw_profile_favorite_genres($uid, 6);

        $reader_tier = function_exists('hw_reader_milestones_tier_card')
            ? hw_reader_milestones_tier_card($uid)
            : ['name' => __('Kindling', 'default'), 'xp' => 0, 'xp_max' => 1000, 'xp_min' => 0, 'next' => '', 'slug' => 'kindling', 'blurb' => '', 'progress_pct' => 0];
        $author_tier = function_exists('hw_author_milestones_tier_card')
            ? hw_author_milestones_tier_card($uid)
            : ['name' => __('Ember Spark', 'default'), 'xp' => 0, 'xp_max' => 1000, 'xp_min' => 0, 'next' => '', 'slug' => 'ember-spark', 'blurb' => '', 'progress_pct' => 0];

        $reader_signals = function_exists('hw_reader_milestones_gather_signals')
            ? hw_reader_milestones_gather_signals($uid)
            : [];
        $author_signals = function_exists('hw_author_milestones_gather_signals')
            ? hw_author_milestones_gather_signals($uid)
            : [];

        $reader_badges = function_exists('hw_progression_badge_wall_rows')
            ? hw_progression_badge_wall_rows($uid, 'reader', $reader_signals)
            : [];
        $author_badges = function_exists('hw_progression_badge_wall_rows')
            ? hw_progression_badge_wall_rows($uid, 'author', $author_signals)
            : [];

        $featured = function_exists('hw_progression_featured_get') ? hw_progression_featured_get($uid) : [];
        $catalog = function_exists('hw_progression_badge_catalog') ? hw_progression_badge_catalog() : [];
        $highest = function_exists('hw_progression_highest_tiers') ? hw_progression_highest_tiers($uid) : [];
        $prog_v2 = function_exists('hw_progression_visual_v2_enabled') && hw_progression_visual_v2_enabled($uid);

        $genre_onboard_html = $is_self ? hw_profile_render_genre_onboarding($uid) : '';
        $lib = $is_self ? hw_profile_library_snapshot($uid) : null;
        $hide_reading = !$is_self
            && function_exists('hw_account_privacy_get')
            && !empty(hw_account_privacy_get($uid)['hide_reading']);
        $continue_cards = $hide_reading ? [] : hw_profile_continue_cards($uid, $is_self ? 4 : 1);
        $joined_spaces = [];
        if (!function_exists('hw_communities_user_joined_spaces')) {
            $explore = __DIR__ . '/HearthWriteCommunitiesExplore.php';
            if (is_readable($explore)) {
                require_once $explore;
            }
        }
        if (function_exists('hw_communities_user_joined_spaces')) {
            $joined_spaces = hw_communities_user_joined_spaces($uid, 6);
        }
        $first_class_communities = function_exists('hw_social_user_first_class_communities')
            ? hw_social_user_first_class_communities($uid, 8)
            : [];
        if ($first_class_communities) {
            foreach ($first_class_communities as $fc) {
                $joined_spaces[] = [
                    'label' => (string) ($fc['label'] ?? ''),
                    'url' => (string) ($fc['url'] ?? ''),
                    'cover' => (string) ($fc['cover'] ?? ''),
                    'icon' => (string) ($fc['icon'] ?? ''),
                    'joined_at' => '',
                    'scope_type' => 'community',
                    'scope_id' => 0,
                ];
            }
        }
        $profile_posts = function_exists('hw_social_user_posts_list')
            ? hw_social_user_posts_list($uid, $viewer_id, 20)
            : [];
        $stories = hw_profile_author_stories($uid, 12);
        $pub_stories = array_values(array_filter($stories, static function ($s) {
            return ($s['status'] ?? '') === 'publish';
        }));
        $has_stories = count($pub_stories) > 0 || ((int) ($author_signals['stories'] ?? 0)) > 0;
        $can_author = hw_profile_can_author_display($uid) || $has_stories;
        $display_mode = hw_profile_display_mode_get($uid);
        $is_author_view = ($display_mode === 'author');
        $is_reader_view = !$is_author_view;
        // Dual panes + Reader/Author switch:
        // - Self always (even with zero author signal); AJAX persist stays self-only in JS.
        // - Visitors always get both sides so they can inspect Reader + Author chrome
        //   (client-toggle only via data-dual-mode). Previously gated on $can_author
        //   (published story OR hw_author_xp>0), which hid the switch while the AUTHOR
        //   pill could still show from stored display_mode — e.g. https-joss.
        $dual_mode = true;
        $is_hybrid = $can_author || $dual_mode;

        $reader_streak = (int) ($reader_signals['streak_days'] ?? get_user_meta($uid, 'hw_reader_streak_days', true));
        $author_streak = (int) get_user_meta($uid, 'hw_author_streak_days', true);

        $quests = ($is_self && function_exists('hw_progression_quest_state')) ? hw_progression_quest_state($uid) : null;
        $pending = ($is_self && function_exists('hw_progression_consume_pending_unlocks'))
            ? hw_progression_consume_pending_unlocks($uid)
            : [];

        $nonce = wp_create_nonce('hw_story_nonce');
        $embers_enabled = $is_self && function_exists('hw_embers_enabled') && hw_embers_enabled();
        if ($embers_enabled && function_exists('hw_embers_try_daily_visit_grant')) {
            hw_embers_try_daily_visit_grant($uid);
        }
        $studio = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('studio', '/studio/')
            : home_url('/studio/');
        if ($is_self && function_exists('hw_user_is_creator') && !hw_user_is_creator($uid)) {
            $studio = function_exists('hw_get_page_url_by_path')
                ? hw_get_page_url_by_path('creator-onboarding', '/creator-onboarding/')
                : home_url('/creator-onboarding/');
        }
        $joined = mysql2date('F Y', $user->user_registered);
        $banner_hero = function_exists('hw_profile_banner_hero_attrs')
            ? hw_profile_banner_hero_attrs($uid, $display_mode)
            : ['class' => 'hw-profile__hero hw-profile__hero--p2d', 'style' => '', 'data' => ['hw-profile-hero' => '1']];
        $profile_url = function_exists('hw_profile_url_for_user')
            ? hw_profile_url_for_user($uid)
            : get_author_posts_url($uid);

        $showcase_slots = hw_profile_showcase_slots_for_mode($featured, $highest, $catalog ?: [], $display_mode);
        $showcase_slots_reader = $dual_mode
            ? hw_profile_showcase_slots_for_mode($featured, $highest, $catalog ?: [], 'reader')
            : $showcase_slots;
        $showcase_slots_author = $dual_mode
            ? hw_profile_showcase_slots_for_mode($featured, $highest, $catalog ?: [], 'author')
            : $showcase_slots;

        $currently = $cx['currently_writing'];
        if ($currently === '' && !empty($pub_stories[0])) {
            $currently = (string) $pub_stories[0]['title'];
        }
        $hearth_fields_early = function_exists('hw_profile_hearth_fields_get')
            ? hw_profile_hearth_fields_get($uid)
            : [];
        $currently_reading = !empty($continue_cards[0]) ? $continue_cards[0] : null;
        $recommend_id = max(0, (int) ($hearth_fields_early['recommend_story_id'] ?? 0));
        if ($recommend_id > 0 && function_exists('hw_profile_reading_card_from_story')) {
            $override = hw_profile_reading_card_from_story($uid, $recommend_id, $is_self);
            if ($override) {
                $currently_reading = $override;
            }
        }
        $show_currently_reading = $currently_reading && ($is_self || !empty($cx['show_reading']));
        $genres = $is_author_view ? $author_genres : ($reader_genres ?: $author_genres);
        $genres_reader = $reader_genres ?: $author_genres;
        $genres_author = $author_genres ?: $reader_genres;
        $viewer_for_activity = is_user_logged_in() ? get_current_user_id() : 0;
        $overview_activity_items = hw_profile_activity_feed($uid, [], 4, $viewer_for_activity);
        $activity_feed_full = hw_profile_activity_feed($uid, [], 30, $viewer_for_activity);
        $activity_filter_groups = hw_profile_activity_filter_groups($is_self);
        $arena_progress = function_exists('hw_arena_user_progress_summary')
            ? hw_arena_user_progress_summary($uid)
            : null;

        $hearth_layout = (
            (($dual_mode || $is_reader_view) && function_exists('hw_profile_render_hearth_overview'))
            || (($dual_mode || ($is_author_view && $can_author)) && function_exists('hw_profile_render_hearth_author_overview'))
        );
        $embers_balance = 0;
        if ($hearth_layout && function_exists('hw_embers_balance')) {
            $embers_balance = (int) hw_embers_balance($uid);
        }
                $hearth_fields = $hearth_layout ? $hearth_fields_early : [];
        $hero_stats_picks = ($hearth_layout && function_exists('hw_profile_hero_stats_get'))
            ? hw_profile_hero_stats_get($uid)
            : hw_profile_hero_stats_defaults();
        $hero_stats_ctx = [
            'reader_stats' => $reader_stats,
            'author_stats' => $stats,
            'embers_balance' => $embers_balance,
        ];
        $footer_quote = ($hearth_layout && function_exists('hw_profile_footer_quote_get'))
            ? hw_profile_footer_quote_get($uid)
            : hw_profile_default_footer_quote();
        $reading_picker_options = ($is_self && $hearth_layout && function_exists('hw_profile_reading_picker_options'))
            ? hw_profile_reading_picker_options($uid)
            : [];
        $project_picker_options = ($is_self && $hearth_layout && $can_author)
            ? $stories
            : [];

        $daily_done = 0;
        $daily_total = 0;
        if ($is_self && is_array($quests) && !empty($quests['daily'])) {
            $daily_total = count($quests['daily']);
            foreach ($quests['daily'] as $q) {
                if (!empty($q['done'])) {
                    $daily_done++;
                }
            }
        }

        $icon_base = trailingslashit(get_stylesheet_directory_uri()) . 'assets/hw-icons/';
        $chev = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"/></svg>';
        $followers = max(0, (int) get_user_meta($uid, 'hw_social_follower_count', true));
        $following_n = max(0, (int) get_user_meta($uid, 'hw_social_following_count', true));
        if ($following_n <= 0) {
            $following_n = (int) ($reader_stats['following'] ?? 0);
        }
        $stories_read = (int) ($reader_stats['finished'] ?? 0);
        $embers_n = function_exists('hw_embers_balance') ? (int) hw_embers_balance($uid) : (int) $embers_balance;
        $favorites = function_exists('hw_profile_favorite_books') ? hw_profile_favorite_books($uid, 8) : [];
        $reading_cards = $hide_reading ? [] : hw_profile_continue_cards($uid, 2);
        $note = trim((string) get_user_meta($uid, 'hw_profile_author_note', true));
        if ($note === '') {
            $custom_quote = trim((string) get_user_meta($uid, 'hw_profile_footer_quote', true));
            if ($custom_quote !== '' && $custom_quote !== hw_profile_default_footer_quote()) {
                $note = $custom_quote;
            }
        }
        $banner = function_exists('hw_profile_banner_resolve')
            ? hw_profile_banner_resolve($uid, $display_mode)
            : ['url' => '', 'has_media' => false, 'preset' => 'walnut'];
        $preset = sanitize_html_class((string) ($banner['preset'] ?? 'walnut'));
        $frame = sanitize_html_class((string) ($cx['frame'] ?? 'ember'));
        $name_parts = preg_split('/\s+/', trim((string) $user->display_name)) ?: [];
        $initials = '';
        foreach (array_slice($name_parts, 0, 2) as $part) {
            $initials .= strtoupper(substr((string) $part, 0, 1));
        }
        $avatar = get_avatar_url($uid, ['size' => 264]);
        $social_state = function_exists('hw_social_profile_state') ? hw_social_profile_state($uid, $viewer_id) : ['visible' => false];
        $messages_url = function_exists('hw_messages_url') ? hw_messages_url() : home_url('/messages/');
        $story_ids = [];
        foreach ($pub_stories as $ps) {
            $story_ids[] = (int) ($ps['id'] ?? 0);
        }
        $story_ids = array_values(array_filter($story_ids));
        $chapters = $story_ids ? get_posts([
            'post_type' => 'chapter',
            'post_status' => 'publish',
            'posts_per_page' => 4,
            'orderby' => 'date',
            'order' => 'DESC',
            'no_found_rows' => true,
            'meta_query' => [[
                'key' => 'story',
                'value' => $story_ids,
                'compare' => 'IN',
            ]],
        ]) : [];
        $prompts = [];
        if (function_exists('hw_table_name')) {
            global $wpdb;
            $ptbl = hw_table_name('hw_prompt_submissions');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ptbl)) === $ptbl) {
                $prompts = $wpdb->get_results($wpdb->prepare(
                    "SELECT id, title, word_count, submitted_at, created_at FROM {$ptbl} WHERE user_id=%d AND status=%s ORDER BY id DESC LIMIT 4",
                    $uid,
                    'published'
                ), ARRAY_A) ?: [];
            }
        }
        $cap_html = static function ($story_id) use ($icon_base): string {
            $story_id = (int) $story_id;
            $rating = (float) get_post_meta($story_id, 'rating_weighted', true);
            $views = (int) get_post_meta($story_id, 'total_views', true);
            if ($views <= 0) {
                $views = (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true);
            }
            $chapters_n = function_exists('hw_home_get_story_chapter_count')
                ? (int) hw_home_get_story_chapter_count($story_id)
                : 0;
            $fmt = static function ($n) {
                $n = (int) $n;
                if ($n >= 1000000) {
                    return rtrim(rtrim(number_format($n / 1000000, 1), '0'), '.') . 'M';
                }
                if ($n >= 1000) {
                    return rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'k';
                }
                return (string) $n;
            };
            $bits = '';
            if ($rating > 0) {
                $bits .= '<span class="cap-stat" title="' . esc_attr__('Rating', 'default') . '"><img class="cap-stat__icon hw-pack-icon" src="' . esc_url($icon_base . 'stat-rating.svg') . '" alt=""><span class="cap-stat__val">' . esc_html(number_format_i18n($rating, 1)) . '</span></span>';
            }
            $bits .= '<span class="cap-stat" title="' . esc_attr__('Views', 'default') . '"><img class="cap-stat__icon hw-pack-icon" src="' . esc_url($icon_base . 'stat-readers.svg') . '" alt=""><span class="cap-stat__val">' . esc_html($fmt($views)) . '</span></span>';
            $bits .= '<span class="cap-stat" title="' . esc_attr__('Chapters', 'default') . '"><img class="cap-stat__icon hw-pack-icon" src="' . esc_url($icon_base . 'stat-chapters.svg') . '" alt=""><span class="cap-stat__val">' . esc_html((string) $chapters_n) . '</span></span>';
            return '<div class="cap-stats" aria-label="' . esc_attr__('Story stats', 'default') . '">' . $bits . '</div>';
        };
        $cover_url = static function (int $story_id, string $thumb = ''): string {
            if ($thumb !== '') {
                return $thumb;
            }
            if ($story_id > 0 && function_exists('hw_library_story_book')) {
                $book = hw_library_story_book($story_id);
                $thumb = (string) ($book['cover'] ?? '');
            }
            if ($thumb === '' && $story_id > 0) {
                $aid = (int) get_post_thumbnail_id($story_id);
                if ($aid > 0) {
                    $thumb = (string) (wp_get_attachment_url($aid) ?: '');
                }
            }
            return $thumb;
        };
        $cover_html = static function ($url): string {
            $url = (string) $url;
            if ($url === '') {
                return '<div class="ccv cov"></div>';
            }
            return '<div class="ccv cov"><img src="' . esc_url($url) . '" alt=""></div>';
        };
        $ach_html = static function (array $rows) {
            $earned = 0;
            foreach ($rows as $row) {
                if (empty($row['locked'])) {
                    $earned++;
                }
            }
            ob_start();
            ?>
            <section class="p2c-achs-sec" aria-label="<?php esc_attr_e('Achievements', 'default'); ?>">
                <header class="csh"><h2 class="cst"><?php esc_html_e('Achievements', 'default'); ?></h2>
                    <div class="cshr"><span class="clay-pill lib-total"><b><?php echo esc_html((string) $earned); ?></b> <?php echo esc_html(sprintf(__('of %d', 'default'), count($rows))); ?></span></div>
                </header>
                <div class="md-well p2c-achs">
                    <?php if (!$rows) : ?>
                        <p class="pf-empty"><?php esc_html_e('No achievements yet.', 'default'); ?></p>
                    <?php else : foreach ($rows as $row) : ?>
                        <div class="p2c-ach<?php echo !empty($row['locked']) ? ' locked' : ''; ?>">
                            <?php
                            if (function_exists('hw_progression_render_icon')) {
                                echo hw_progression_render_icon((string) ($row['icon'] ?? 'star')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            }
                            ?>
                            <span><?php echo esc_html((string) ($row['title'] ?? '')); ?></span>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </section>
            <?php
            return (string) ob_get_clean();
        };
        $stat = static function ($n, $label) {
            echo '<div class="e-stat"><b>' . esc_html(hw_profile_format_count($n)) . '</b><span>' . esc_html($label) . '</span></div>';
        };
        ob_start();
        ?>
        <div class="hw-profile-p2d hw-profile--<?php echo esc_attr($is_author_view ? 'author' : 'reader'); ?>" data-hw-profile data-display-mode="<?php echo esc_attr($display_mode); ?>" data-dual-mode="1" data-nonce="<?php echo esc_attr($nonce); ?>" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-self="<?php echo $is_self ? '1' : '0'; ?>" data-profile-user="<?php echo esc_attr((string) $uid); ?>" data-pending="[]">
        <main class="lib md md-p2b md-p2c md-p2d" id="profile">
            <section class="pf3-hero" aria-label="<?php esc_attr_e('Banner', 'default'); ?>">
                <div class="pf-banner pf3-banner"><div class="pf-scene pf-scene--<?php echo esc_attr($preset); ?>">
                    <?php if (!empty($banner['has_media']) && !empty($banner['url'])) : ?>
                        <img class="pf-art" src="<?php echo esc_url((string) $banner['url']); ?>" alt="">
                    <?php endif; ?>
                </div></div>
            </section>
            <div class="pf-cols2 pf3-cols">
                <aside class="lib-slab pf-rail pf3-rail" aria-label="<?php esc_attr_e('Profile', 'default'); ?>">
                    <div class="pf-av" data-frame="<?php echo esc_attr($frame); ?>" style="--av:132px"><span class="pf-av-in"><?php if ($avatar) : ?><img src="<?php echo esc_url($avatar); ?>" alt=""><?php else : echo esc_html($initials); endif; ?></span></div>
                    <nav class="p2c-seg" role="group" aria-label="<?php esc_attr_e('Profile side', 'default'); ?>">
                        <button type="button" class="p2c-sg<?php echo $is_reader_view ? ' on' : ''; ?>" data-hw-profile-mode="reader" aria-pressed="<?php echo $is_reader_view ? 'true' : 'false'; ?>"><?php esc_html_e('Reader', 'default'); ?></button>
                        <button type="button" class="p2c-sg<?php echo $is_author_view ? ' on' : ''; ?>" data-hw-profile-mode="author" aria-pressed="<?php echo $is_author_view ? 'true' : 'false'; ?>"><?php esc_html_e('Author', 'default'); ?></button>
                    </nav>
                    <div class="pf3-rid">
                        <h1 class="pf-name"><?php echo esc_html((string) $user->display_name); ?></h1>
                        <div class="md-meta pf-handle"><span>@<?php echo esc_html((string) $user->user_nicename); ?></span><span class="md-dot"><?php echo esc_html(sprintf(__('Joined %s', 'default'), $joined)); ?></span></div>
                        <div class="pf-seals">
                            <?php if ((int) ($reader_tier['xp'] ?? 0) > 0 && !empty($reader_tier['name'])) : ?><span class="clay-pill pf-seal"><?php echo esc_html((string) $reader_tier['name']); ?></span><?php endif; ?>
                            <?php if ((int) ($author_tier['xp'] ?? 0) > 0 && !empty($author_tier['name'])) : ?><span class="clay-pill pf-seal"><?php echo esc_html((string) $author_tier['name']); ?></span><?php endif; ?>
                        </div>
                        <?php if ($bio !== '') : ?><div class="pf-bio"><?php echo wp_kses_post(wpautop(esc_html($bio))); ?></div><?php endif; ?>
                    </div>
                    <div class="pf-act" data-hw-social-actions data-profile-user="<?php echo esc_attr((string) $uid); ?>">
                        <?php if (!empty($social_state['visible']) && empty($social_state['blocked_by_viewer']) && empty($social_state['blocked_by_profile'])) : ?>
                            <button type="button" class="cbtn pri<?php echo !empty($social_state['following']) ? ' is-active' : ''; ?>" data-hw-social-follow><?php echo !empty($social_state['following']) ? esc_html__('Following', 'default') : esc_html__('Follow', 'default'); ?></button>
                            <?php if (!empty($social_state['can_message'])) : ?><a class="cbtn" href="<?php echo esc_url(add_query_arg('u', $uid, $messages_url)); ?>"><?php esc_html_e('Message', 'default'); ?></a><?php endif; ?>
                        <?php endif; ?>
                        <button type="button" class="cbtn pf-share" data-hw-profile-share data-profile-url="<?php echo esc_url($profile_url); ?>" aria-label="<?php esc_attr_e('Share profile', 'default'); ?>"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M8 2v8M5 5l3-3 3 3"/><path d="M3 9v4h10V9"/></svg></button>
                    </div>
                    <div class="e-stats pf-r2stats" data-hw-mode-pane="reader">
                        <?php $stat($followers, __('Followers', 'default')); $stat($following_n, __('Following', 'default')); $stat($stories_read, __('Stories read', 'default')); $stat($embers_n, __('Embers', 'default')); ?>
                    </div>
                    <div class="e-stats pf-r2stats" data-hw-mode-pane="author">
                        <?php $stat($followers, __('Followers', 'default')); $stat($following_n, __('Following', 'default')); $stat((int) ($stats['stories'] ?? 0), __('Stories', 'default')); $stat((int) ($stats['reads'] ?? 0), __('Total reads', 'default')); ?>
                    </div>
                    <div data-hw-mode-pane="reader"><?php echo $ach_html($reader_badges); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
                    <div data-hw-mode-pane="author"><?php echo $ach_html($author_badges); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
                </aside>
                <div class="pf-stage">
                    <div data-hw-mode-pane="reader" class="pf-grid2">
                        <section class="lib-slab pf-blk pf-wide pf-b-fav" aria-label="<?php esc_attr_e('Favorite stories', 'default'); ?>">
                            <header class="csh"><h2 class="cst"><?php esc_html_e('Favorite stories', 'default'); ?></h2><div class="cshr"><span class="clay-pill lib-count"><?php echo esc_html((string) count($favorites)); ?></span></div></header>
                            <?php if (!$favorites) : ?><div class="md-well"><p class="pf-empty"><?php esc_html_e('No favorite stories yet.', 'default'); ?></p></div>
                            <?php else : ?>
                            <div class="rail-wrap lib-rail lib-face-rail" style="--n:<?php echo (int) max(1, count($favorites)); ?>">
                                <button type="button" class="rail-arrow is-prev" aria-label="<?php esc_attr_e('Previous', 'default'); ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M19 12H5m6-6-6 6 6 6"/></svg></button>
                                <div class="rail-frame"><div class="rail-scroll" data-rail-scroll tabindex="0"><div class="rail-track"><div class="plank cplank full"><div class="top"></div><div class="lip"></div></div>
                                <?php foreach ($favorites as $book) : $sid = (int) ($book['story_id'] ?? 0); ?>
                                    <article class="rail-item lib-face"><a class="ccv cov rail-cover" href="<?php echo esc_url((string) ($book['permalink'] ?? $book['url'] ?? '#')); ?>"><?php if (!empty($book['cover'])) : ?><img src="<?php echo esc_url((string) $book['cover']); ?>" alt=""><?php endif; ?></a><div class="ccap"><h3 class="t"><?php echo esc_html((string) ($book['title'] ?? '')); ?></h3><?php echo $cap_html($sid); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div></article>
                                <?php endforeach; ?>
                                </div></div></div>
                                <button type="button" class="rail-arrow is-next" aria-label="<?php esc_attr_e('Next', 'default'); ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></button>
                            </div>
                            <?php endif; ?>
                        </section>
                        <section class="lib-slab pf-blk pf-half pf-b-reading" aria-label="<?php esc_attr_e('Currently reading', 'default'); ?>">
                            <header class="csh"><h2 class="cst"><?php esc_html_e('Currently reading', 'default'); ?></h2><div class="cshr"><span class="clay-pill lib-count"><?php echo esc_html((string) count($reading_cards)); ?></span></div></header>
                            <?php if (!$reading_cards) : ?><div class="md-well"><p class="pf-empty"><?php esc_html_e('Nothing in progress.', 'default'); ?></p></div>
                            <?php else : ?><div class="lib-minis"><?php foreach ($reading_cards as $card) :
                                $sid = (int) ($card['story_id'] ?? 0);
                                $pct = (int) ($card['progress'] ?? 0);
                                $ch_total = function_exists('hw_home_get_story_chapter_count') ? (int) hw_home_get_story_chapter_count($sid) : 0;
                                ?>
                                <article class="pcard mini"><div class="pc-well"><?php echo $cover_html($cover_url($sid, (string) ($card['thumb'] ?? ''))); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div><div class="pc-body"><h3 class="pc-t"><?php echo esc_html((string) ($card['title'] ?? '')); ?></h3><?php echo $cap_html($sid); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><div class="pc-meter"><?php if ($ch_total > 0) : ?><span class="pc-ch"><?php echo esc_html(sprintf(__('%d chapters', 'default'), $ch_total)); ?></span><?php endif; ?><b class="pc-pct"><?php echo esc_html((string) $pct); ?>%</b></div><div class="lib-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) $pct); ?>"><i style="width:<?php echo esc_attr((string) max(0, min(100, $pct))); ?>%"></i></div><div class="pc-act"><a class="cbtn pri" href="<?php echo esc_url((string) ($card['url'] ?? '#')); ?>"><?php esc_html_e('Continue', 'default'); ?></a></div></div></article>
                            <?php endforeach; ?></div><?php endif; ?>
                        </section>
                        <section class="lib-slab pf-blk pf-half pf-b-rstats" aria-label="<?php esc_attr_e('Reading stats', 'default'); ?>">
                            <header class="csh"><h2 class="cst"><?php esc_html_e('Reading stats', 'default'); ?></h2></header>
                            <div class="e-stats pf-stats4">
                                <?php $stat((int) ($reader_stats['chapters'] ?? 0), __('Chapters read', 'default')); $stat((int) ($reader_stats['streak'] ?? 0), __('Day streak', 'default')); $stat((int) ($reader_stats['ratings'] ?? 0), __('Reviews', 'default')); ?>
                            </div>
                            <div class="md-well pf-genres">
                                <?php if (!$reader_genres) : ?><p class="pf-empty"><?php esc_html_e('No genre stats yet.', 'default'); ?></p>
                                <?php else : foreach ($reader_genres as $gname) : ?><div class="pf-gen"><span><?php echo esc_html((string) $gname); ?></span></div><?php endforeach; endif; ?>
                            </div>
                        </section>
                        <section class="lib-slab pf-blk pf-half pf-b-list" aria-label="<?php esc_attr_e('Lists', 'default'); ?>">
                            <header class="csh"><h2 class="cst"><?php esc_html_e('Lists', 'default'); ?></h2></header>
                            <div class="md-well pf-list"><p class="pf-empty"><?php esc_html_e('No lists yet.', 'default'); ?></p></div>
                        </section>
                        <section class="lib-slab pf-blk pf-half pf-b-comm" aria-label="<?php esc_attr_e('Communities', 'default'); ?>">
                            <header class="csh"><h2 class="cst"><?php esc_html_e('Communities', 'default'); ?></h2><div class="cshr"><span class="clay-pill lib-count"><?php echo esc_html((string) count($joined_spaces)); ?></span></div></header>
                            <?php if (!$joined_spaces) : ?><div class="md-well"><p class="pf-empty"><?php esc_html_e('No communities yet.', 'default'); ?></p></div>
                            <?php else : ?><div class="md-well pf-comm"><?php foreach ($joined_spaces as $space) :
                                $label = (string) ($space['label'] ?? '');
                                $ini = strtoupper(substr($label, 0, 2));
                                ?><div class="hrow"><span class="md-ini" aria-hidden="true"><?php echo esc_html($ini); ?></span><div class="hmeta"><h3 class="hname"><?php echo esc_html($label); ?></h3></div><a class="cbtn sm" href="<?php echo esc_url((string) ($space['url'] ?? '#')); ?>"><?php esc_html_e('Joined', 'default'); ?></a></div><?php endforeach; ?></div><?php endif; ?>
                        </section>
                    </div>
                    <div data-hw-mode-pane="author" class="pf-grid2">
                        <?php $featured_story = $pub_stories[0] ?? null; $fid = (int) ($featured_story['id'] ?? 0); ?>
                        <section class="lib-slab pf-blk pf-wide pf-b-featured" aria-label="<?php esc_attr_e('Featured work', 'default'); ?>">
                            <header class="csh"><h2 class="cst"><?php esc_html_e('Featured work', 'default'); ?></h2><?php if ($fid > 0) : ?><div class="cshr"><a class="clay-pill section-link" href="<?php echo esc_url((string) ($featured_story['url'] ?? '#')); ?>"><?php esc_html_e('Story page', 'default'); ?><?php echo $chev; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a></div><?php endif; ?></header>
                            <?php if ($fid <= 0) : ?><div class="md-well"><p class="pf-empty"><?php esc_html_e('No published stories yet.', 'default'); ?></p></div>
                            <?php else :
                                $excerpt = trim((string) get_the_excerpt($fid));
                                if ($excerpt === '') {
                                    $excerpt = wp_trim_words(wp_strip_all_tags((string) get_post_field('post_content', $fid)), 40);
                                }
                                $genre_tax = taxonomy_exists('genre') ? 'genre' : (taxonomy_exists('story_genre') ? 'story_genre' : '');
                                $genre_name = '';
                                if ($genre_tax !== '') {
                                    $terms = get_the_terms($fid, $genre_tax);
                                    if (!is_wp_error($terms) && !empty($terms)) {
                                        $genre_name = (string) $terms[0]->name;
                                    }
                                }
                                ?>
                            <div class="pf-feat"><div class="jd-cover pf-fcover"><div class="jd-frame"><?php echo $cover_html($cover_url($fid, (string) ($featured_story['thumb'] ?? ''))); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div><?php echo $cap_html($fid); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div><div class="pf-fbody"><h3 class="pf-ftitle"><?php echo esc_html((string) ($featured_story['title'] ?? '')); ?></h3><div class="md-meta"><?php if ($genre_name !== '') : ?><span class="md-chip"><?php echo esc_html($genre_name); ?></span><?php endif; ?><span><?php echo esc_html(sprintf(__('Updated %s', 'default'), get_the_modified_date('', $fid))); ?></span></div><?php if ($excerpt !== '') : ?><p class="pf-blurb"><?php echo esc_html($excerpt); ?></p><?php endif; ?><div class="pf-fact"><a class="cbtn pri" href="<?php echo esc_url((string) ($featured_story['url'] ?? '#')); ?>"><?php esc_html_e('Read', 'default'); ?></a><a class="cbtn" href="<?php echo esc_url((string) ($featured_story['url'] ?? '#')); ?>"><?php esc_html_e('Follow', 'default'); ?></a></div></div></div>
                            <?php endif; ?>
                        </section>
                        <section class="lib-slab pf-blk pf-half pf-b-latest" aria-label="<?php esc_attr_e('Latest chapter', 'default'); ?>">
                            <header class="csh"><h2 class="cst"><?php esc_html_e('Latest chapter', 'default'); ?></h2></header>
                            <?php if (!$chapters) : ?><div class="md-well"><p class="pf-empty"><?php esc_html_e('No chapters yet.', 'default'); ?></p></div>
                            <?php else : $latest = $chapters[0]; $lnum = (int) get_post_meta($latest->ID, 'hw_chapter_number', true); if ($lnum <= 0 && function_exists('hw_tracking_chapter_order')) { $lnum = (int) hw_tracking_chapter_order($latest->ID); } $words = (int) get_post_meta($latest->ID, 'hw_chapter_word_count', true); if ($words <= 0) { $words = str_word_count(wp_strip_all_tags((string) $latest->post_content)); } $reads = (int) get_post_meta($latest->ID, 'hw_chapter_unique_reader_count', true); ?>
                            <div class="md-well pf-latest"><?php if ($lnum > 0) : ?><span class="pf-chn"><?php echo esc_html(sprintf(__('Chapter %d', 'default'), $lnum)); ?></span><?php endif; ?><h3 class="pf-chtitle"><?php echo esc_html(get_the_title($latest)); ?></h3><div class="md-meta"><span><?php echo esc_html(get_the_date('', $latest)); ?></span><?php if ($words > 0) : ?><span class="md-dot"><?php echo esc_html(sprintf(__('%s words', 'default'), number_format_i18n($words))); ?></span><?php endif; ?><span class="md-dot"><b><?php echo esc_html(hw_profile_format_count($reads)); ?></b> <?php esc_html_e('reads', 'default'); ?></span></div><div><a class="cbtn pri" href="<?php echo esc_url(get_permalink($latest)); ?>"><?php esc_html_e('Read', 'default'); ?></a></div>
                            <?php if (count($chapters) > 1) : ?><ol class="pf-prev"><?php foreach (array_slice($chapters, 1) as $prev) : $pn = (int) get_post_meta($prev->ID, 'hw_chapter_number', true); if ($pn <= 0 && function_exists('hw_tracking_chapter_order')) { $pn = (int) hw_tracking_chapter_order($prev->ID); } ?><li><b><?php echo esc_html($pn > 0 ? (string) $pn : '–'); ?></b><span><?php echo esc_html(get_the_title($prev)); ?></span><time><?php echo esc_html(get_the_date('M j', $prev)); ?></time></li><?php endforeach; ?></ol><?php endif; ?></div>
                            <?php endif; ?>
                        </section>
                        <section class="lib-slab pf-blk pf-half pf-b-note" aria-label="<?php esc_attr_e('Author’s note', 'default'); ?>">
                            <header class="csh"><h2 class="cst"><?php esc_html_e('Author’s note', 'default'); ?></h2></header>
                            <div class="md-well p2c-note"><?php if ($note === '') : ?><p class="pf-empty"><?php esc_html_e('No author’s note yet.', 'default'); ?></p><?php else : ?><p><?php echo esc_html($note); ?></p><?php endif; ?></div>
                        </section>
                        <section class="lib-slab pf-blk pf-half pf-b-badges" aria-label="<?php esc_attr_e('Badges', 'default'); ?>">
                            <header class="csh"><h2 class="cst"><?php esc_html_e('Badges', 'default'); ?></h2><div class="cshr"><span class="clay-pill lib-count"><?php
                                $earned_author = 0;
                                foreach ($author_badges as $brow) { if (empty($brow['locked'])) { $earned_author++; } }
                                echo esc_html((string) $earned_author);
                            ?></span></div></header>
                            <div class="md-well pf-badges">
                                <?php if ($earned_author === 0) : ?><p class="pf-empty"><?php esc_html_e('No badges yet.', 'default'); ?></p>
                                <?php else : foreach ($author_badges as $brow) : if (!empty($brow['locked'])) { continue; } ?>
                                    <div class="pf-badge"><?php if (function_exists('hw_progression_render_icon')) { echo hw_progression_render_icon((string) ($brow['icon'] ?? 'star')); } ?><span><?php echo esc_html((string) ($brow['title'] ?? '')); ?></span></div>
                                <?php endforeach; endif; ?>
                            </div>
                        </section>
                        <section class="lib-slab pf-blk pf-half pf-b-prompts" aria-label="<?php esc_attr_e('Weekly Prompt entries', 'default'); ?>">
                            <header class="csh"><h2 class="cst"><?php esc_html_e('Weekly Prompt entries', 'default'); ?></h2><div class="cshr"><span class="clay-pill lib-count"><?php echo esc_html((string) count($prompts)); ?></span></div></header>
                            <?php if (!$prompts) : ?><div class="md-well"><p class="pf-empty"><?php esc_html_e('No prompt entries yet.', 'default'); ?></p></div>
                            <?php else : ?><div class="pf-entries"><?php foreach ($prompts as $entry) :
                                $when = (string) ($entry['submitted_at'] ?: $entry['created_at']);
                                ?><article class="e-entry"><div class="e-entry-main"><h3><?php echo esc_html((string) ($entry['title'] ?? '')); ?></h3><div class="e-meta"><span><?php echo esc_html($when !== '' ? mysql2date('M j', $when) : ''); ?></span><?php if ((int) ($entry['word_count'] ?? 0) > 0) : ?><span><b><?php echo esc_html(number_format_i18n((int) $entry['word_count'])); ?></b> <?php esc_html_e('words', 'default'); ?></span><?php endif; ?></div></div></article>
                            <?php endforeach; ?></div><?php endif; ?>
                        </section>
                    </div>
                </div>
            </div>
        </main>
        <div class="hw-profile__toast" data-hw-profile-toast hidden role="status"></div>
        </div>
        <?php
        echo $genre_onboard_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        return ob_get_clean();
    }
}

if (!function_exists('hw_profile_render_imported_author_notice')) {
    /**
     * Attribution card for imported / classic authors (not member accounts).
     * Keeps the byline name and lists their published works; no social,
     * progression, or member chrome.
     *
     * @param WP_User $user
     * @return string
     */
    function hw_profile_render_imported_author_notice(WP_User $user): string {
        $uid = (int) $user->ID;
        $story_ids = get_posts([
            'post_type' => 'story',
            'post_status' => 'publish',
            'author' => $uid,
            'posts_per_page' => 50,
            'orderby' => 'title',
            'order' => 'ASC',
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        ob_start();
        ?>
        <section class="hw-profile__card hw-profile--attribution" data-hw-profile-attribution>
            <div class="hw-profile__card-head">
                <h2><?php echo esc_html((string) $user->display_name); ?></h2>
                <p class="hw-profile__hint">
                    <?php esc_html_e('Classic author. These public-domain works were imported to Hearthwrite for reading; this is an attribution page, not a member account.', 'default'); ?>
                </p>
            </div>
            <?php if ($story_ids) : ?>
                <ul class="hw-profile__attribution-works">
                    <?php foreach ($story_ids as $sid) : ?>
                        <li><a href="<?php echo esc_url(get_permalink((int) $sid)); ?>"><?php echo esc_html(get_the_title((int) $sid)); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
