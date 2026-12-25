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

require_once __DIR__ . '/HearthWriteProfileClayExtras.php';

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
            return hw_profile_clay_guest_card();
        }
        if (function_exists('hw_progression_load_render')) {
            hw_progression_load_render();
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
        if ($is_self && function_exists('hw_profile_genre_onboarding_should_show') && hw_profile_genre_onboarding_should_show($uid)) {
            $onboarding = hw_profile_render_genre_onboarding($uid);
            if ($onboarding !== '') {
                return $onboarding;
            }
        }
        $bio = function_exists('hw_profile_get_bio') ? hw_profile_get_bio($uid) : (string) get_user_meta($uid, 'hw_profile_bio', true);
        $digest_on = $is_self && ((string) get_user_meta($uid, 'hw_email_community_digest', true) === '1');
        $commons_trust = function_exists('hw_community_user_rep_total')
            ? (int) hw_community_user_rep_total($uid)
            : max(0, (int) get_user_meta($uid, 'hw_community_reputation', true));
        $cx = hw_profile_customize_get($uid);
        // Equipped shop theme is display-only. Banner save must write the stored theme.
        $profile_theme = (string) ($cx['theme'] ?? 'ember');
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
        $genre_shares = function_exists('hw_profile_clay_genre_shares') ? hw_profile_clay_genre_shares($uid, 4) : [];
        $reader_genres = $genre_shares
            ? []
            : (function_exists('hw_profile_favorite_genres') ? hw_profile_favorite_genres($uid, 6) : []);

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

        $lib = $is_self ? hw_profile_library_snapshot($uid) : null;
        $hide_reading = !$is_self
            && function_exists('hw_account_privacy_get')
            && !empty(hw_account_privacy_get($uid)['hide_reading']);
        $continue_cards = $hide_reading ? [] : hw_profile_continue_cards($uid, $is_self ? 4 : 1);
        $joined_spaces = [];
        if (!function_exists('hw_communities_user_joined_spaces')) {
            $explore = function_exists('kchw_hw_resolve_php_path')
                ? kchw_hw_resolve_php_path('HearthWriteCommunitiesExplore.php')
                : dirname(__DIR__) . '/social/HearthWriteCommunitiesExplore.php';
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
                    'member_count' => (int) ($fc['member_count'] ?? 0),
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
        $followers = (int) ($stats['followers'] ?? 0);
        $following_n = (int) ($stats['following'] ?? 0);
        if ($following_n <= 0) {
            $following_n = (int) ($reader_stats['following'] ?? 0);
        }
        $stories_read = (int) ($reader_stats['finished'] ?? 0);
        $embers_n = function_exists('hw_embers_balance') ? (int) hw_embers_balance($uid) : (int) $embers_balance;
        $favorites = function_exists('hw_profile_favorite_books') ? hw_profile_favorite_books($uid, 12) : [];
        $reader_lists = function_exists('hw_profile_clay_reader_lists') ? hw_profile_clay_reader_lists($uid, 1) : [];
        $reading_cards = $hide_reading ? [] : hw_profile_continue_cards($uid, 2);
        // Author note uses the saved footer quote. The default line is not shown.
        $note = ($footer_quote !== '' && $footer_quote !== hw_profile_default_footer_quote()) ? $footer_quote : '';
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
        $avatar = function_exists('hw_profile_avatar_url') ? hw_profile_avatar_url($uid, 264) : '';
        $messaging_on = function_exists('hw_social_messaging_enabled') && hw_social_messaging_enabled();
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
                $vote_col = $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $ptbl, 'vote_count'));
                $prompts = $vote_col
                    ? $wpdb->get_results($wpdb->prepare(
                        'SELECT id, title, word_count, vote_count, submitted_at, created_at FROM %i WHERE user_id=%d AND status=%s ORDER BY id DESC LIMIT 4',
                        $ptbl,
                        $uid,
                        'published'
                    ), ARRAY_A)
                    : $wpdb->get_results($wpdb->prepare(
                        'SELECT id, title, word_count, submitted_at, created_at FROM %i WHERE user_id=%d AND status=%s ORDER BY id DESC LIMIT 4',
                        $ptbl,
                        $uid,
                        'published'
                    ), ARRAY_A);
                $prompts = $prompts ?: [];
            }
        }
        $cap_html = static function ($story_id, array $known = []) use ($icon_base): string {
            $story_id = (int) $story_id;
            $book = $known !== [] ? $known : (function_exists('hw_library_story_book') ? hw_library_story_book($story_id) : []);
            $na = __('N/A', 'default');
            $rating_label = (string) ($book['rating_label'] ?? '');
            $views_label = (string) ($book['views_label'] ?? '');
            $chapters_n = function_exists('hw_home_get_story_chapter_count')
                ? (int) hw_home_get_story_chapter_count($story_id)
                : 0;
            $stat_ico = static function (string $key) use ($icon_base): string {
                if (function_exists('hw_pack_icon_html')) {
                    return hw_pack_icon_html($key, 'cap-stat__icon', 16);
                }
                return '<img class="cap-stat__icon hw-pack-icon" src="' . esc_url($icon_base . $key . '.svg') . '" alt="">';
            };
            $bits = '';
            if ($rating_label !== '' && $rating_label !== $na) {
                $bits .= '<span class="cap-stat" title="' . esc_attr__('Rating', 'default') . '">' . $stat_ico('stat-rating') . '<span class="cap-stat__val">' . esc_html($rating_label) . '</span></span>';
            }
            $bits .= '<span class="cap-stat" title="' . esc_attr__('Views', 'default') . '">' . $stat_ico('stat-readers') . '<span class="cap-stat__val">' . esc_html($views_label !== '' && $views_label !== $na ? $views_label : '0') . '</span></span>';
            $bits .= '<span class="cap-stat" title="' . esc_attr__('Chapters', 'default') . '">' . $stat_ico('stat-chapters') . '<span class="cap-stat__val">' . esc_html((string) $chapters_n) . '</span></span>';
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
        $ach_html = static function (array $rows, $track) use ($chev, $catalog) {
            $earned = 0;
            foreach ($rows as $row) {
                if (empty($row['locked'])) {
                    $earned++;
                }
            }
            $visible = array_slice(array_values($rows), 0, 9);
            $total = count($rows);
            ob_start();
            ?>
            <section class="p2c-achs-sec" aria-label="<?php esc_attr_e('Achievements', 'default'); ?>">
                <header class="csh"><h2 class="cst"><?php esc_html_e('Achievements', 'default'); ?></h2>
                    <div class="cshr">
                        <span class="clay-pill lib-total"><b><?php echo esc_html((string) $earned); ?></b> <?php echo esc_html(sprintf(__('of %d', 'default'), $total)); ?></span>
                        <?php if ($total > 0) : ?>
                            <button type="button" class="clay-pill section-link" data-hw-path-open="<?php echo esc_attr((string) $track); ?>"><?php esc_html_e('View all', 'default'); ?><?php echo $chev; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
                        <?php endif; ?>
                    </div>
                </header>
                <div class="md-well p2c-achs">
                    <?php if (!$visible) : ?>
                        <p class="pf-empty"><?php esc_html_e('No achievements yet.', 'default'); ?></p>
                    <?php else : foreach ($visible as $row) :
                        $fam = (string) ($row['family'] ?? '');
                        $shape = (string) ($row['shape'] ?? ($catalog[$fam]['shape'] ?? 'circle'));
                        $tier = max(1, (int) ($row['tier'] ?? 1));
                        $is_locked = !empty($row['locked']);
                        ?>
                        <div class="p2c-ach<?php echo $is_locked ? ' locked' : ''; ?>">
                            <?php
                            if (function_exists('hw_progression_render_faceted_seal')) {
                                echo hw_progression_render_faceted_seal($fam, $shape, $tier, $is_locked, 54); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            } elseif (function_exists('hw_progression_render_icon')) {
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
        $bookmark_svg = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M4 2.5h8a.5.5 0 0 1 .5.5v10.5L8 10.6l-4.5 2.9V3a.5.5 0 0 1 .5-.5z"/></svg>';
        $msg_svg = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M2.5 3.5h11a1 1 0 0 1 1 1v7a1 1 0 0 1-1 1H6l-3.5 2v-2h0a1 1 0 0 1-1-1v-7a1 1 0 0 1 1-1z"/></svg>';
        $share_svg = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M8 2v8M5 5l3-3 3 3"/><path d="M3 9v4h10V9"/></svg>';
        $edit_svg = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M11.5 2.5l2 2-7.5 7.5-2.5.5.5-2.5 7.5-7.5z"/></svg>';

        $featured_story = $pub_stories[0] ?? null;
        if (!$featured_story && !empty($favorites[0])) {
            $fav0 = $favorites[0];
            $featured_story = [
                'id' => (int) ($fav0['story_id'] ?? 0),
                'title' => (string) ($fav0['title'] ?? ''),
                'url' => (string) ($fav0['permalink'] ?? $fav0['url'] ?? '#'),
                'thumb' => (string) ($fav0['cover'] ?? ''),
            ];
        }
        $fid = (int) ($featured_story['id'] ?? 0);
        $feat_excerpt = '';
        $feat_genre = '';
        if ($fid > 0) {
            $feat_excerpt = trim((string) get_the_excerpt($fid));
            if ($feat_excerpt === '') {
                $feat_excerpt = wp_trim_words(wp_strip_all_tags((string) get_post_field('post_content', $fid)), 32);
            }
            $genre_tax = taxonomy_exists('genre') ? 'genre' : (taxonomy_exists('story_genre') ? 'story_genre' : '');
            if ($genre_tax !== '') {
                $f_terms = get_the_terms($fid, $genre_tax);
                if (!is_wp_error($f_terms) && !empty($f_terms)) {
                    $feat_genre = (string) $f_terms[0]->name;
                }
            }
        }

        $render_seals_tile = static function (array $rows, string $track, int $span = 2, bool $is_hidden = false) use ($catalog, $chev): void {
            $earned = 0;
            foreach ($rows as $r) {
                if (empty($r['locked'])) {
                    $earned++;
                }
            }
            $total = count($rows);
            $unlocked = array_values(array_filter($rows, static function ($r) {
                return empty($r['locked']);
            }));
            $shown = $unlocked ? array_slice($unlocked, 0, 4) : array_slice(array_values($rows), 0, 4);
            $span = in_array($span, [1, 2, 3], true) ? $span : 2;
            $hide_cls = $is_hidden ? ' is-layout-hidden' : '';
            ?>
            <article class="bento-tile span-<?php echo esc_attr((string) $span); ?><?php echo esc_attr($hide_cls); ?>" data-hw-box="seals" data-hw-box-mode="<?php echo esc_attr($track); ?>" data-hw-box-span="<?php echo esc_attr((string) $span); ?>" data-hw-box-default-span="2"<?php if ($is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Seals', 'default'); ?>">
                <header class="csh">
                    <h2 class="cst"><?php esc_html_e('Seals', 'default'); ?></h2>
                    <div class="cshr">
                        <span class="clay-pill recess"><b><?php echo esc_html((string) $earned); ?></b> <?php echo esc_html(sprintf(__('of %d', 'default'), $total)); ?></span>
                        <?php if ($total > 0) : ?>
                            <button type="button" class="clay-pill section-link" data-hw-path-open="<?php echo esc_attr($track); ?>"><?php esc_html_e('View all', 'default'); ?><?php echo $chev; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
                        <?php endif; ?>
                    </div>
                </header>
                <div class="bento-well bento-seals-grid">
                    <?php if (!$shown) : ?>
                        <p class="pf-empty"><?php esc_html_e('No seals earned yet.', 'default'); ?></p>
                    <?php else : foreach ($shown as $row) :
                        $fam = (string) ($row['family'] ?? '');
                        $shape = (string) ($row['shape'] ?? ($catalog[$fam]['shape'] ?? 'circle'));
                        $tier = max(1, (int) ($row['tier'] ?? 1));
                        $is_locked = !empty($row['locked']);
                        ?>
                        <div class="seal-tile<?php echo $is_locked ? ' is-locked' : ''; ?>">
                            <?php
                            if (function_exists('hw_progression_render_faceted_seal')) {
                                echo hw_progression_render_faceted_seal($fam, $shape, $tier, $is_locked, 58); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            } elseif (function_exists('hw_progression_render_icon')) {
                                echo hw_progression_render_icon((string) ($row['icon'] ?? 'star')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            }
                            ?>
                            <span class="seal-label"><?php echo esc_html((string) ($row['title'] ?? '')); ?></span>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </article>
            <?php
        };

        $active_reading = !empty($reading_cards[0]) ? $reading_cards[0] : null;
        $status_label = $active_reading
            ? __('Currently Reading', 'default')
            : ($currently !== '' ? __('Currently Writing', 'default') : '');
        $status_detail = $active_reading
            ? (string) ($active_reading['title'] ?? '')
            : (string) $currently;
        $best_streak = max($reader_streak, (int) get_user_meta($uid, 'hw_reader_streak_best', true));
        $chapters_read_n = (int) ($reader_stats['chapters'] ?? 0);
        $reviews_n = (int) ($reader_stats['ratings'] ?? 0);
        $published_n = (int) ($stats['stories'] ?? count($pub_stories));
        $words_written_n = function_exists('hw_profile_user_total_words_written')
            ? hw_profile_user_total_words_written($uid, $story_ids)
            : 0;
        $seals_earned_n = 0;
        foreach (array_merge($reader_badges, $author_badges) as $badge_row) {
            if (empty($badge_row['locked'])) {
                $seals_earned_n++;
            }
        }
        $user_stats_catalog = function_exists('hw_profile_user_stats_catalog')
            ? hw_profile_user_stats_catalog()
            : [
                'chapters_read' => __('Chapters read', 'default'),
                'reviews_written' => __('Reviews written', 'default'),
                'published_works' => __('Published works', 'default'),
                'words_written' => __('Words written', 'default'),
                'best_streak' => __('Best streak', 'default'),
                'seals_earned' => __('Seals earned', 'default'),
            ];
        $user_stats_values = [
            'chapters_read' => hw_profile_format_count($chapters_read_n),
            'reviews_written' => hw_profile_format_count($reviews_n),
            'published_works' => hw_profile_format_count($published_n),
            'words_written' => hw_profile_format_count($words_written_n),
            'best_streak' => sprintf(_n('%d day', '%d days', $best_streak, 'default'), $best_streak),
            'seals_earned' => hw_profile_format_count($seals_earned_n),
            'chapters_published' => hw_profile_format_count((int) ($author_signals['chapters_live'] ?? 0)),
            'total_reads' => hw_profile_format_count((int) ($stats['reads'] ?? 0)),
            'favorites_count' => hw_profile_format_count(count($favorites)),
            'prompt_entries' => hw_profile_format_count(count($prompts)),
            'communities_joined' => hw_profile_format_count(count($joined_spaces)),
        ];
        $selected_user_stats = function_exists('hw_profile_user_stats_get')
            ? hw_profile_user_stats_get($uid)
            : array_keys(array_slice($user_stats_catalog, 0, 6, true));
        $user_stats_map = [];
        foreach ($user_stats_catalog as $sk => $slabel) {
            $user_stats_map[$sk] = [
                'label' => $slabel,
                'value' => (string) ($user_stats_values[$sk] ?? '0'),
            ];
        }

        $member_map = [];
        if ($joined_spaces && function_exists('hw_communities_hub_scope_stats_batch')) {
            $scopes = [];
            foreach ($joined_spaces as $space) {
                $stype = (string) ($space['scope_type'] ?? '');
                $sid = (int) ($space['scope_id'] ?? 0);
                if ($sid > 0 && ($stype === 'story' || $stype === 'genre')) {
                    $scopes[] = ['type' => $stype, 'id' => $sid];
                }
            }
            if ($scopes) {
                $batch = hw_communities_hub_scope_stats_batch($scopes);
                $member_map = is_array($batch['members'] ?? null) ? $batch['members'] : [];
            }
        }

        $craft_studies_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('craft-studies')
            : add_query_arg('hw_dashboard', 'craft-studies', $studio);

        $cosmetic_pack = function_exists('hw_cosmetic_pack_resolve') ? hw_cosmetic_pack_resolve($uid) : null;
        $cosmetic_pack_class = function_exists('hw_cosmetic_pack_shell_class') ? hw_cosmetic_pack_shell_class($uid) : '';
        $cosmetic_frame_html = function_exists('hw_cosmetics_render_frame') ? hw_cosmetics_render_frame($uid) : '';
        $cosmetic_badge_html = function_exists('hw_cosmetics_render_badge') ? hw_cosmetics_render_badge($uid) : '';
        $cosmetic_uname_fx = function_exists('hw_cosmetics_username_effect') ? hw_cosmetics_username_effect($uid) : '';
        $cosmetic_exclusive = is_array($cosmetic_pack) ? (string) ($cosmetic_pack['exclusive_label'] ?? '') : '';

        // Resolve live v3 modular cosmetics (individual equipped items override active Grand Bundle)
        $eq_map = function_exists('hw_cosmetics_equipped_map') ? hw_cosmetics_equipped_map($uid) : [];
        $pack_style_map = [
            'cozy-meadow' => 'cozy',
            'pastel-cliffs' => 'pastel',
            'pixel-dusk' => 'pixel',
            'celestial-astrolabe' => 'celestial',
            'botanical-herbarium' => 'botanical',
            'neon-outrun' => 'neon',
            'gothic-ash' => 'gothic',
            'first-hearth' => 'phoenix',
        ];
        $pack_id_cur = is_array($cosmetic_pack) ? (string) ($cosmetic_pack['id'] ?? '') : '';
        $pack_style_default = $pack_style_map[$pack_id_cur] ?? '';

        $cos_backdrop_url = (string) ($eq_map['profile_backdrop']['image_url'] ?? $eq_map['profile_backdrop']['meta']['image_url'] ?? '');
        $cos_backdrop_key = sanitize_key((string) ($eq_map['profile_backdrop']['asset_key'] ?? ''));
        if ($cos_backdrop_url === '' && is_array($cosmetic_pack) && !empty($cosmetic_pack['atmosphere']['url'])) {
            $cos_backdrop_url = (string) $cosmetic_pack['atmosphere']['url'];
            if ($cos_backdrop_key === '') {
                $cos_backdrop_key = sanitize_key($pack_id_cur);
            }
        }
        $cos_container_style = sanitize_key((string) ($eq_map['container_style']['meta']['style'] ?? $pack_style_default));
        $cos_nameplate_style = sanitize_key((string) ($eq_map['nameplate_kit']['meta']['style'] ?? $pack_style_default));
        $cos_epithet = trim((string) ($eq_map['nameplate_kit']['meta']['epithet'] ?? ''));
        $cos_shelf_style = sanitize_key((string) ($eq_map['shelf_style']['meta']['style'] ?? $pack_style_default));
        $cos_spotlight_style = sanitize_key((string) ($eq_map['spotlight_fx']['meta']['style'] ?? $pack_style_default));
        $cos_cursor_url = (string) ($eq_map['interaction_fx']['image_url'] ?? $eq_map['interaction_fx']['meta']['image_url'] ?? '');
        if ($cos_cursor_url === '' && is_array($cosmetic_pack) && !empty($cosmetic_pack['cursor']['url'])) {
            $cos_cursor_url = (string) $cosmetic_pack['cursor']['url'];
        }
        $cos_cursor_style = sanitize_key((string) ($eq_map['interaction_fx']['meta']['style'] ?? $pack_style_default));

        $box_layout = function_exists('hw_profile_box_layout_get')
            ? hw_profile_box_layout_get($uid)
            : [
                'reader' => ['featured', 'streak', 'genres', 'favorites', 'quote', 'seals', 'reading'],
                'author' => ['featured', 'streak', 'latest', 'published', 'note', 'seals', 'prompts'],
                'hidden' => [],
            ];
        $effective_banner_url = $cos_backdrop_url !== '' ? $cos_backdrop_url : (!empty($banner['has_media']) ? (string) ($banner['url'] ?? '') : '');
        $banner_has_media = $effective_banner_url !== '';
        $banner_veil = sanitize_html_class((string) ($banner['veil'] ?? 'medium'));

        ob_start();
        ?>
        <div class="hw-profile-p2d hw-profile-hybrid hw-profile--<?php echo esc_attr($is_author_view ? 'author' : 'reader'); ?><?php echo esc_attr($cosmetic_pack_class); ?>" data-hw-profile data-display-mode="<?php echo esc_attr($display_mode); ?>" data-dual-mode="1" data-nonce="<?php echo esc_attr($nonce); ?>" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-self="<?php echo $is_self ? '1' : '0'; ?>" data-profile-user="<?php echo esc_attr((string) $uid); ?>" data-pending="[]"<?php
            if ($cos_backdrop_url !== '') {
                echo ' data-cos-backdrop="1"';
                if ($cos_backdrop_key !== '') {
                    echo ' data-cos-backdrop-key="' . esc_attr($cos_backdrop_key) . '"';
                }
            }
            if ($cos_container_style !== '') { echo ' data-cos-container="' . esc_attr($cos_container_style) . '"'; }
            if ($cos_nameplate_style !== '') { echo ' data-cos-nameplate="' . esc_attr($cos_nameplate_style) . '"'; }
            if ($cos_shelf_style !== '') { echo ' data-cos-shelf="' . esc_attr($cos_shelf_style) . '"'; }
            if ($cos_spotlight_style !== '') { echo ' data-cos-spotlight="' . esc_attr($cos_spotlight_style) . '"'; }
            if ($cos_cursor_url !== '') { echo ' data-cos-cursor="' . esc_url($cos_cursor_url) . '"'; }
            if ($cos_cursor_style !== '') { echo ' data-cos-cursor-style="' . esc_attr($cos_cursor_style) . '"'; }
        ?>>
        <div class="steam-backdrop steam-backdrop--<?php echo esc_attr($preset); ?><?php echo $banner_has_media ? ' has-media' : ''; ?>" data-hw-profile-hero data-banner-preset="<?php echo esc_attr($preset); ?>" data-banner-veil="<?php echo esc_attr($banner_veil); ?>">
            <?php if ($banner_has_media) : ?>
                <img class="steam-bg-media" src="<?php echo esc_url($effective_banner_url); ?>" alt=""<?php if ($cos_backdrop_url === '') : ?> style="object-position:center <?php echo esc_attr((string) (int) ($banner['focal_y'] ?? 40)); ?>%"<?php endif; ?>>
            <?php else : ?>
                <img class="steam-bg-media" src="" alt="" hidden>
                <div class="steam-bg-art" aria-hidden="true">
                    <svg viewBox="0 0 1440 900" preserveAspectRatio="xMidYMid slice">
                        <g fill="none" stroke="currentColor" stroke-width="0.85">
                            <circle cx="110" cy="240" r="220" opacity="0.28"/>
                            <circle cx="110" cy="240" r="150" stroke-dasharray="4 6" opacity="0.38"/>
                            <circle cx="1330" cy="280" r="250" opacity="0.26"/>
                            <circle cx="1330" cy="280" r="175" stroke-dasharray="3 7" opacity="0.36"/>
                            <path d="M0 120 Q720 250 1440 100" opacity="0.22"/>
                            <path d="M0 700 Q720 540 1440 720" opacity="0.2"/>
                        </g>
                    </svg>
                </div>
            <?php endif; ?>

            <main class="steam-stage" id="profile">
                <div class="steam-panel<?php echo esc_attr($cosmetic_pack_class); ?>">
                    <!-- Unified Steam Header + Ornamental Avatar + Tier Crest -->
                    <header class="steam-head" aria-label="<?php esc_attr_e('Profile header', 'default'); ?>">
                        <div class="pf-av steam-av<?php echo $cosmetic_frame_html !== '' ? ' has-cosmetic-frame' : ''; ?>" data-frame="<?php echo esc_attr($cosmetic_frame_html !== '' ? 'none' : $frame); ?>" style="--av:114px">
                            <span class="pf-av-in"><?php if ($avatar) : ?><img src="<?php echo esc_url($avatar); ?>" alt=""><?php else : echo esc_html($initials); endif; ?></span>
                            <?php echo $cosmetic_frame_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </div>

                        <div class="steam-head__id">
                            <div class="steam-head__title-row">
                                <h1 class="pf-name steam-name<?php echo $cosmetic_uname_fx !== '' ? ' hw-uname--' . esc_attr(sanitize_html_class($cosmetic_uname_fx)) : ''; ?>"><?php echo esc_html((string) $user->display_name); ?></h1>
                                <?php echo $cosmetic_badge_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <?php if ($cos_epithet !== '') : ?>
                                    <span class="hw-cos-epithet-pill" data-hw-cos-epithet><?php echo esc_html($cos_epithet); ?></span>
                                <?php else : ?>
                                    <span class="hw-cos-epithet-pill" data-hw-cos-epithet hidden></span>
                                <?php endif; ?>
                                <?php if ($cosmetic_exclusive !== '') : ?>
                                    <span class="hw-pack-founder-tag">✦ <?php echo esc_html($cosmetic_exclusive); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="steam-head__meta">
                                <span>@<?php echo esc_html((string) $user->user_nicename); ?></span>
                                <span aria-hidden="true">·</span>
                                <span><?php echo esc_html(sprintf(__('Joined %s', 'default'), $joined)); ?></span>
                            </div>
                            <?php if ($bio !== '') : ?>
                                <div class="steam-head__bio"><?php echo wp_kses_post(wpautop(esc_html($bio))); ?></div>
                            <?php endif; ?>
                            <div class="steam-head__stats" aria-label="<?php esc_attr_e('Profile stats', 'default'); ?>">
                                <span class="steam-head__stat">
                                    <b><?php echo esc_html(hw_profile_format_count($followers)); ?></b>
                                    <span><?php esc_html_e('Followers', 'default'); ?></span>
                                </span>
                                <span class="steam-head__stat">
                                    <b><?php echo esc_html(hw_profile_format_count($following_n)); ?></b>
                                    <span><?php esc_html_e('Following', 'default'); ?></span>
                                </span>
                                <span class="steam-head__stat" data-hw-mode-pane="reader">
                                    <b><?php echo esc_html(hw_profile_format_count($stories_read)); ?></b>
                                    <span><?php esc_html_e('Stories read', 'default'); ?></span>
                                </span>
                                <span class="steam-head__stat" data-hw-mode-pane="author">
                                    <b><?php echo esc_html(hw_profile_format_count($published_n)); ?></b>
                                    <span><?php esc_html_e('Stories written', 'default'); ?></span>
                                </span>
                            </div>
                            <div class="steam-head__actions" data-hw-social-actions data-profile-user="<?php echo esc_attr((string) $uid); ?>">
                                <nav class="p2c-seg steam-seg" role="group" aria-label="<?php esc_attr_e('Profile side', 'default'); ?>">
                                    <button type="button" class="p2c-sg<?php echo $is_reader_view ? ' on' : ''; ?>" data-hw-profile-mode="reader" aria-pressed="<?php echo $is_reader_view ? 'true' : 'false'; ?>"><?php esc_html_e('Reader', 'default'); ?></button>
                                    <button type="button" class="p2c-sg<?php echo $is_author_view ? ' on' : ''; ?>" data-hw-profile-mode="author" aria-pressed="<?php echo $is_author_view ? 'true' : 'false'; ?>"><?php esc_html_e('Author', 'default'); ?></button>
                                </nav>
                                <?php if (!empty($social_state['visible']) && empty($social_state['blocked_by_viewer']) && empty($social_state['blocked_by_profile'])) : ?>
                                    <button type="button" class="cbtn pri sm<?php echo !empty($social_state['following']) ? ' is-active' : ''; ?>" data-hw-social-follow><?php echo $bookmark_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo !empty($social_state['following']) ? esc_html__('Following', 'default') : esc_html__('Follow', 'default'); ?></button>
                                    <?php if ($messaging_on) : ?><a class="cbtn sm" href="<?php echo esc_url(add_query_arg('u', $uid, $messages_url)); ?>"><?php echo $msg_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e('Message', 'default'); ?></a><?php endif; ?>
                                <?php endif; ?>
                                <?php if ($is_self) : ?>
                                    <button type="button" class="cbtn sm" data-hw-profile-toggle-customize><?php echo $edit_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e('Customize', 'default'); ?></button>
                                    <button type="button" class="cbtn sm" data-hw-profile-edit-layout aria-pressed="false"><?php esc_html_e('Edit layout', 'default'); ?></button>
                                <?php endif; ?>
                                <button type="button" class="cbtn sm pf-share steam-icon-btn" data-hw-profile-share data-profile-url="<?php echo esc_url($profile_url); ?>" aria-label="<?php esc_attr_e('Share profile', 'default'); ?>"><?php echo $share_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
                            </div>
                        </div>

                        <div class="steam-crest">
                            <div class="steam-crest__row" data-hw-mode-pane="reader">
                                <?php if (function_exists('hw_progression_render_faceted_seal')) : ?>
                                    <div class="steam-crest__seal"><?php echo hw_progression_render_faceted_seal('reader_chapters', 'circle', max(1, min(4, (int) ($reader_tier['tier'] ?? 1))), false, 52); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
                                <?php endif; ?>
                                <div class="steam-crest__copy">
                                    <div class="steam-crest__name"><?php echo esc_html((string) ($reader_tier['name'] ?? __('First Light', 'default'))); ?></div>
                                    <div class="steam-crest__sub"><?php echo esc_html(sprintf(__('Hearthside · %s XP', 'default'), number_format_i18n((int) ($reader_tier['xp'] ?? 0)))); ?></div>
                                </div>
                            </div>
                            <div class="steam-crest__row" data-hw-mode-pane="author">
                                <?php if (function_exists('hw_progression_render_faceted_seal')) : ?>
                                    <div class="steam-crest__seal"><?php echo hw_progression_render_faceted_seal('author_stories', 'circle', max(1, min(4, (int) ($author_tier['tier'] ?? 1))), false, 52); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
                                <?php endif; ?>
                                <div class="steam-crest__copy">
                                    <div class="steam-crest__name"><?php echo esc_html((string) ($author_tier['name'] ?? __('Draftsman', 'default'))); ?></div>
                                    <div class="steam-crest__sub"><?php echo esc_html(sprintf(__('Hearthwright · %s XP', 'default'), number_format_i18n((int) ($author_tier['xp'] ?? 0)))); ?></div>
                                </div>
                            </div>
                            <button type="button" class="cbtn sm steam-crest__btn" data-hw-mode-pane="reader" data-hw-path-open="reader"><?php esc_html_e('Paths & progress', 'default'); ?><?php echo $chev; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
                            <button type="button" class="cbtn sm steam-crest__btn" data-hw-mode-pane="author" data-hw-path-open="author"><?php esc_html_e('Paths & progress', 'default'); ?><?php echo $chev; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
                        </div>
                    </header>

                    <!-- Hybrid Two-Zone Body: 3-Col Bento Mosaic (Left) + Steam Stats Utility Rail (Right) -->
                    <div class="hybrid-cols">
                        <div class="hybrid-main">
                            <?php if ($is_self) : ?>
                                <div class="pf-layout-bar" data-hw-layout-bar hidden>
                                    <span class="pf-layout-bar__label"><?php esc_html_e('Editing layout', 'default'); ?></span>
                                    <div class="pf-layout-bar__actions">
                                        <button type="button" class="cbtn sm" data-hw-layout-reset><?php esc_html_e('Reset', 'default'); ?></button>
                                        <button type="button" class="cbtn sm" data-hw-layout-cancel><?php esc_html_e('Cancel', 'default'); ?></button>
                                        <button type="button" class="cbtn pri sm" data-hw-layout-save><?php esc_html_e('Save layout', 'default'); ?></button>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <!-- READER MODE BENTO CANVAS -->
                            <div class="bento-grid" data-hw-mode-pane="reader" data-hw-bento-grid="reader">
                                <?php
                                $reader_hidden = $box_layout['hidden'] ?? [];
                                $reader_order = $box_layout['reader'] ?? ['featured', 'streak', 'genres', 'favorites', 'quote', 'seals', 'reading'];
                                $default_spans = function_exists('hw_profile_box_default_spans')
                                    ? hw_profile_box_default_spans()
                                    : [
                                        'reader' => ['featured' => 2, 'streak' => 1, 'genres' => 1, 'favorites' => 3, 'quote' => 1, 'seals' => 2, 'reading' => 2],
                                        'author' => ['featured' => 2, 'streak' => 1, 'latest' => 1, 'published' => 3, 'note' => 1, 'seals' => 2, 'prompts' => 2],
                                    ];
                                $reader_spans = $box_layout['spans']['reader'] ?? $default_spans['reader'];
                                foreach ($reader_order as $r_box) :
                                    $r_is_hidden = !empty($reader_hidden['reader_' . $r_box]);
                                    if ($r_is_hidden && !$is_self) {
                                        continue;
                                    }
                                    $r_hide_cls = $r_is_hidden ? ' is-layout-hidden' : '';
                                    $r_def_span = (int) ($default_spans['reader'][$r_box] ?? 1);
                                    $r_span = (int) ($reader_spans[$r_box] ?? $r_def_span);
                                    if (!in_array($r_span, [1, 2, 3], true)) {
                                        $r_span = $r_def_span;
                                    }
                                    if ($r_box === 'featured') : ?>
                                <!-- Featured Spotlight -->
                                <article class="bento-tile is-sunken span-<?php echo esc_attr((string) $r_span); ?><?php echo $r_span >= 2 ? ' row-2' : ''; ?><?php echo esc_attr($r_hide_cls); ?>" data-hw-box="featured" data-hw-box-mode="reader" data-hw-box-span="<?php echo esc_attr((string) $r_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $r_def_span); ?>"<?php if ($r_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Featured spotlight', 'default'); ?>">
                                    <header class="csh">
                                        <h2 class="cst"><?php esc_html_e('Featured spotlight', 'default'); ?></h2>
                                        <?php if ($fid > 0) : ?>
                                            <a class="clay-pill section-link" href="<?php echo esc_url((string) ($featured_story['url'] ?? '#')); ?>"><?php esc_html_e('Story page', 'default'); ?><?php echo $chev; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
                                        <?php endif; ?>
                                    </header>
                                    <?php if ($fid <= 0) : ?>
                                        <p class="pf-empty"><?php esc_html_e('No featured story yet.', 'default'); ?></p>
                                    <?php else : ?>
                                        <div class="bento-feat">
                                            <div class="glow-cover-wrap">
                                                <a class="glow-cover" href="<?php echo esc_url((string) ($featured_story['url'] ?? '#')); ?>">
                                                    <?php $f_img = $cover_url($fid, (string) ($featured_story['thumb'] ?? '')); if ($f_img !== '') : ?>
                                                        <img src="<?php echo esc_url($f_img); ?>" alt="">
                                                    <?php endif; ?>
                                                </a>
                                            </div>
                                            <div class="bento-feat__copy">
                                                <?php if ($feat_genre !== '') : ?><span class="id-tag"><?php echo esc_html($feat_genre); ?></span><?php endif; ?>
                                                <h3 class="bento-feat__title"><a href="<?php echo esc_url((string) ($featured_story['url'] ?? '#')); ?>"><?php echo esc_html((string) ($featured_story['title'] ?? '')); ?></a></h3>
                                                <?php if ($feat_excerpt !== '') : ?><p class="bento-feat__blurb"><?php echo esc_html($feat_excerpt); ?></p><?php endif; ?>
                                                <?php echo $cap_html($fid); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                <div class="bento-feat__acts">
                                                    <a class="cbtn pri sm" href="<?php echo esc_url((string) ($featured_story['url'] ?? '#')); ?>"><?php esc_html_e('Start reading', 'default'); ?></a>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </article>
                                <?php elseif ($r_box === 'streak') : ?>
                                <!-- Read Streak -->
                                <article class="bento-tile bento-tile--between span-<?php echo esc_attr((string) $r_span); ?><?php echo esc_attr($r_hide_cls); ?>" data-hw-box="streak" data-hw-box-mode="reader" data-hw-box-span="<?php echo esc_attr((string) $r_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $r_def_span); ?>"<?php if ($r_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Read streak', 'default'); ?>">
                                    <header class="csh csh--tight">
                                        <h2 class="cst cst--sm"><?php esc_html_e('Read streak', 'default'); ?></h2>
                                    </header>
                                    <div>
                                        <div class="big-num"><?php echo esc_html((string) $reader_streak); ?><span class="big-num__unit"><?php echo esc_html(_n('day', 'days', $reader_streak, 'default')); ?></span></div>
                                        <div class="bento-sub"><?php echo esc_html(sprintf(_n('Best: %d day', 'Best: %d days', $best_streak, 'default'), $best_streak)); ?></div>
                                    </div>
                                </article>
                                <?php elseif ($r_box === 'genres') : ?>
                                <!-- Top Genres -->
                                <article class="bento-tile bento-tile--between span-<?php echo esc_attr((string) $r_span); ?><?php echo esc_attr($r_hide_cls); ?>" data-hw-box="genres" data-hw-box-mode="reader" data-hw-box-span="<?php echo esc_attr((string) $r_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $r_def_span); ?>"<?php if ($r_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Top genres', 'default'); ?>">
                                    <header class="csh csh--tight">
                                        <h2 class="cst cst--sm"><?php esc_html_e('Top genres', 'default'); ?></h2>
                                    </header>
                                    <div class="bento-genres">
                                        <?php if ($genre_shares) : foreach (array_slice($genre_shares, 0, 3) as $share) : ?>
                                            <div class="bento-gen-row">
                                                <div class="bento-gen-head"><span><?php echo esc_html((string) $share['name']); ?></span><b><?php echo esc_html((string) (int) $share['pct']); ?>%</b></div>
                                                <div class="bar-track"><div class="bar-fill" style="width:<?php echo esc_attr((string) max(4, min(100, (int) $share['pct']))); ?>%"></div></div>
                                            </div>
                                        <?php endforeach; elseif ($reader_genres) : ?>
                                            <div class="bento-tag-row"><?php foreach (array_slice($reader_genres, 0, 4) as $gname) : ?><span class="id-tag"><?php echo esc_html((string) $gname); ?></span><?php endforeach; ?></div>
                                        <?php else : ?>
                                            <p class="pf-empty"><?php esc_html_e('No genre stats yet.', 'default'); ?></p>
                                        <?php endif; ?>
                                    </div>
                                </article>
                                <?php elseif ($r_box === 'favorites') : ?>
                                <!-- Favorite Stories Flush-Plank Shelf (Covers / Spines toggle) -->
                                <article class="bento-tile span-<?php echo esc_attr((string) $r_span); ?><?php echo esc_attr($r_hide_cls); ?>" data-hw-box="favorites" data-hw-box-mode="reader" data-hw-box-span="<?php echo esc_attr((string) $r_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $r_def_span); ?>"<?php if ($r_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> data-hw-fav-shelf data-fav-mode="covers" aria-label="<?php esc_attr_e('Favorite stories', 'default'); ?>">
                                    <header class="csh">
                                        <h2 class="cst"><?php esc_html_e('Favorite stories', 'default'); ?></h2>
                                        <div class="fav-head-tools">
                                            <?php if ($favorites) : ?>
                                                <div class="fav-mode-seg" role="group" aria-label="<?php esc_attr_e('Favorite stories display', 'default'); ?>">
                                                    <button type="button" class="fav-mode-btn is-on" data-hw-fav-mode="covers" aria-pressed="true"><?php esc_html_e('Covers', 'default'); ?></button>
                                                    <button type="button" class="fav-mode-btn" data-hw-fav-mode="spines" aria-pressed="false"><?php esc_html_e('Spines', 'default'); ?></button>
                                                </div>
                                            <?php endif; ?>
                                            <span class="clay-pill recess"><b><?php echo esc_html((string) count($favorites)); ?></b></span>
                                        </div>
                                    </header>
                                    <?php if (!$favorites) : ?>
                                        <div class="bento-well"><p class="pf-empty"><?php esc_html_e('No favorite stories yet.', 'default'); ?></p></div>
                                    <?php else : ?>
                                        <div class="shelf-well">
                                            <div class="shelf-covers" data-hw-fav-view="covers">
                                                <?php foreach (array_slice($favorites, 0, 5) as $book) : $sid = (int) ($book['story_id'] ?? 0); ?>
                                                    <a class="ccv" href="<?php echo esc_url((string) ($book['permalink'] ?? $book['url'] ?? '#')); ?>" aria-label="<?php echo esc_attr((string) ($book['title'] ?? '')); ?>">
                                                        <?php $b_cov = $cover_url($sid, (string) ($book['cover'] ?? '')); if ($b_cov !== '') : ?>
                                                            <img src="<?php echo esc_url($b_cov); ?>" alt="">
                                                        <?php endif; ?>
                                                    </a>
                                                <?php endforeach; ?>
                                            </div>
                                            <div class="shelf-spines" data-hw-fav-view="spines" aria-label="<?php esc_attr_e('Favorite stories spines', 'default'); ?>">
                                                <?php foreach (array_slice($favorites, 0, 12) as $idx => $book) :
                                                    $sid = (int) ($book['story_id'] ?? 0);
                                                    $tone = ($sid + $idx) % 5;
                                                    $h_step = 196 + (($sid * 17 + $idx * 13) % 38);
                                                    $b_title = (string) ($book['title'] ?? '');
                                                ?>
                                                    <a class="shelf-spine shelf-spine--t<?php echo esc_attr((string) $tone); ?>" style="--sp-h:<?php echo esc_attr((string) $h_step); ?>px" href="<?php echo esc_url((string) ($book['permalink'] ?? $book['url'] ?? '#')); ?>" title="<?php echo esc_attr($b_title); ?>">
                                                        <span class="shelf-spine__band" aria-hidden="true"></span>
                                                        <span class="shelf-spine__title"><?php echo esc_html($b_title); ?></span>
                                                        <span class="shelf-spine__band" aria-hidden="true"></span>
                                                    </a>
                                                <?php endforeach; ?>
                                            </div>
                                            <div class="shelf-plank" aria-hidden="true"><div class="top"></div><div class="lip"></div></div>
                                            <div class="shelf-meta" data-hw-fav-view="covers">
                                                <?php foreach (array_slice($favorites, 0, 5) as $book) : $sid = (int) ($book['story_id'] ?? 0); ?>
                                                    <div class="ccap">
                                                        <h3 class="t"><a href="<?php echo esc_url((string) ($book['permalink'] ?? $book['url'] ?? '#')); ?>"><?php echo esc_html((string) ($book['title'] ?? '')); ?></a></h3>
                                                        <?php echo $cap_html($sid, $book); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </article>
                                <?php elseif ($r_box === 'quote') : ?>
                                <!-- Pinned Quote / Note -->
                                <article class="bento-tile is-sunken span-<?php echo esc_attr((string) $r_span); ?><?php echo $r_span === 1 ? ' row-2' : ''; ?><?php echo esc_attr($r_hide_cls); ?>" data-hw-box="quote" data-hw-box-mode="reader" data-hw-box-span="<?php echo esc_attr((string) $r_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $r_def_span); ?>"<?php if ($r_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Pinned quote', 'default'); ?>">
                                    <header class="csh"><h2 class="cst cst--sm"><?php esc_html_e('Pinned quote', 'default'); ?></h2></header>
                                    <?php if ($note !== '') : ?>
                                        <div class="quote-tall">
                                            <p>&ldquo;<?php echo esc_html($note); ?>&rdquo;</p>
                                            <?php if ($reader_genres || $genre_shares) : ?>
                                                <div class="bento-tag-row">
                                                    <?php
                                                    $tag_list = $genre_shares
                                                        ? array_map(static function ($s) { return (string) $s['name']; }, array_slice($genre_shares, 0, 3))
                                                        : array_slice($reader_genres, 0, 3);
                                                    foreach ($tag_list as $tl) : ?>
                                                        <span class="id-tag"><?php echo esc_html($tl); ?></span>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php else : ?>
                                        <p class="pf-empty"><?php esc_html_e('No pinned quote yet.', 'default'); ?></p>
                                    <?php endif; ?>
                                </article>
                                <?php elseif ($r_box === 'seals') : ?>
                                <!-- Seals -->
                                <?php $render_seals_tile($reader_badges, 'reader', $r_span, $r_is_hidden); ?>
                                <?php elseif ($r_box === 'reading') : ?>
                                <!-- Currently Reading -->
                                <article class="bento-tile span-<?php echo esc_attr((string) $r_span); ?><?php echo esc_attr($r_hide_cls); ?>" data-hw-box="reading" data-hw-box-mode="reader" data-hw-box-span="<?php echo esc_attr((string) $r_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $r_def_span); ?>"<?php if ($r_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Currently reading', 'default'); ?>">
                                    <header class="csh">
                                        <h2 class="cst cst--sm"><?php esc_html_e('Currently reading', 'default'); ?></h2>
                                        <span class="clay-pill recess"><b><?php echo esc_html((string) count($reading_cards)); ?></b></span>
                                    </header>
                                    <?php if (!$reading_cards) : ?>
                                        <div class="bento-well"><p class="pf-empty"><?php esc_html_e('Nothing in progress.', 'default'); ?></p></div>
                                    <?php else : ?>
                                        <div class="bento-well bento-reads-grid">
                                            <?php foreach (array_slice($reading_cards, 0, 2) as $card) :
                                                $sid = (int) ($card['story_id'] ?? 0);
                                                $pct = max(0, min(100, (int) ($card['progress'] ?? 0)));
                                                $progress_meta = ($sid > 0 && function_exists('hw_library_progress_meta')) ? hw_library_progress_meta($sid) : [];
                                                $ch_label = is_array($progress_meta) ? (string) ($progress_meta['chapter_label'] ?? '') : '';
                                                $r_cov = $cover_url($sid, (string) ($card['thumb'] ?? ''));
                                                ?>
                                                <a class="mini-read" href="<?php echo esc_url((string) ($card['url'] ?? '#')); ?>">
                                                    <span class="mini-read__cov"><?php if ($r_cov !== '') : ?><img src="<?php echo esc_url($r_cov); ?>" alt=""><?php endif; ?></span>
                                                    <div class="mini-read__body">
                                                        <div class="mini-read__title"><?php echo esc_html((string) ($card['title'] ?? '')); ?></div>
                                                        <div class="mini-read__meta"><?php echo esc_html(($ch_label !== '' ? $ch_label . ' · ' : '') . $pct . '%'); ?></div>
                                                        <div class="bar-track"><div class="bar-fill" style="width:<?php echo esc_attr((string) $pct); ?>%"></div></div>
                                                    </div>
                                                </a>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </article>
                                <?php endif; endforeach; ?>

                                <?php if ($is_self && function_exists('hw_progression_render_streak_freezes_card')) : ?>
                                    <article class="bento-tile span-3" aria-label="<?php esc_attr_e('Streak & graces', 'default'); ?>">
                                        <?php echo hw_progression_render_streak_freezes_card($uid, 'read'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    </article>
                                <?php endif; ?>
                            </div>

                            <!-- AUTHOR MODE BENTO CANVAS -->
                            <div class="bento-grid" data-hw-mode-pane="author" data-hw-bento-grid="author">
                                <?php
                                $author_order = $box_layout['author'] ?? ['featured', 'streak', 'latest', 'published', 'note', 'seals', 'prompts'];
                                $author_spans = $box_layout['spans']['author'] ?? $default_spans['author'];
                                foreach ($author_order as $a_box) :
                                    $a_is_hidden = !empty($reader_hidden['author_' . $a_box]);
                                    if ($a_is_hidden && !$is_self) {
                                        continue;
                                    }
                                    $a_hide_cls = $a_is_hidden ? ' is-layout-hidden' : '';
                                    $a_def_span = (int) ($default_spans['author'][$a_box] ?? 1);
                                    $a_span = (int) ($author_spans[$a_box] ?? $a_def_span);
                                    if (!in_array($a_span, [1, 2, 3], true)) {
                                        $a_span = $a_def_span;
                                    }
                                    if ($a_box === 'featured') : ?>
                                <!-- Featured Work -->
                                <article class="bento-tile is-sunken span-<?php echo esc_attr((string) $a_span); ?><?php echo $a_span >= 2 ? ' row-2' : ''; ?><?php echo esc_attr($a_hide_cls); ?>" data-hw-box="featured" data-hw-box-mode="author" data-hw-box-span="<?php echo esc_attr((string) $a_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $a_def_span); ?>"<?php if ($a_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Featured work', 'default'); ?>">
                                    <header class="csh">
                                        <h2 class="cst"><?php esc_html_e('Featured work', 'default'); ?></h2>
                                        <?php if ($fid > 0) : ?>
                                            <a class="clay-pill section-link" href="<?php echo esc_url((string) ($featured_story['url'] ?? '#')); ?>"><?php esc_html_e('Story page', 'default'); ?><?php echo $chev; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
                                        <?php endif; ?>
                                    </header>
                                    <?php if (!$pub_stories) : ?>
                                        <p class="pf-empty"><?php esc_html_e('No published stories yet.', 'default'); ?></p>
                                    <?php else : ?>
                                        <div class="bento-feat">
                                            <div class="glow-cover-wrap">
                                                <a class="glow-cover" href="<?php echo esc_url((string) ($pub_stories[0]['url'] ?? '#')); ?>">
                                                    <?php $p_img = $cover_url((int) ($pub_stories[0]['id'] ?? 0), (string) ($pub_stories[0]['thumb'] ?? '')); if ($p_img !== '') : ?>
                                                        <img src="<?php echo esc_url($p_img); ?>" alt="">
                                                    <?php endif; ?>
                                                </a>
                                            </div>
                                            <div class="bento-feat__copy">
                                                <?php if ($feat_genre !== '') : ?><span class="id-tag"><?php echo esc_html($feat_genre); ?></span><?php endif; ?>
                                                <h3 class="bento-feat__title"><a href="<?php echo esc_url((string) ($pub_stories[0]['url'] ?? '#')); ?>"><?php echo esc_html((string) ($pub_stories[0]['title'] ?? '')); ?></a></h3>
                                                <?php if ($feat_excerpt !== '') : ?><p class="bento-feat__blurb"><?php echo esc_html($feat_excerpt); ?></p><?php endif; ?>
                                                <?php echo $cap_html((int) ($pub_stories[0]['id'] ?? 0)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                <div class="bento-feat__acts">
                                                    <a class="cbtn pri sm" href="<?php echo esc_url((string) ($pub_stories[0]['url'] ?? '#')); ?>"><?php esc_html_e('Start reading', 'default'); ?></a>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </article>
                                <?php elseif ($a_box === 'streak') : ?>
                                <!-- Writing Streak -->
                                <article class="bento-tile bento-tile--between span-<?php echo esc_attr((string) $a_span); ?><?php echo esc_attr($a_hide_cls); ?>" data-hw-box="streak" data-hw-box-mode="author" data-hw-box-span="<?php echo esc_attr((string) $a_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $a_def_span); ?>"<?php if ($a_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Writing streak', 'default'); ?>">
                                    <header class="csh csh--tight">
                                        <h2 class="cst cst--sm"><?php esc_html_e('Write streak', 'default'); ?></h2>
                                    </header>
                                    <div>
                                        <div class="big-num"><?php echo esc_html((string) $author_streak); ?><span class="big-num__unit"><?php echo esc_html(_n('day', 'days', $author_streak, 'default')); ?></span></div>
                                        <div class="bento-sub"><?php echo esc_html(sprintf(__('%s total reads', 'default'), hw_profile_format_count((int) ($stats['reads'] ?? 0)))); ?></div>
                                    </div>
                                </article>
                                <?php elseif ($a_box === 'latest') : ?>
                                <!-- Latest Chapter -->
                                <article class="bento-tile bento-tile--between span-<?php echo esc_attr((string) $a_span); ?><?php echo esc_attr($a_hide_cls); ?>" data-hw-box="latest" data-hw-box-mode="author" data-hw-box-span="<?php echo esc_attr((string) $a_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $a_def_span); ?>"<?php if ($a_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Latest chapter', 'default'); ?>">
                                    <header class="csh csh--tight"><h2 class="cst cst--sm"><?php esc_html_e('Latest chapter', 'default'); ?></h2></header>
                                    <?php if (!$chapters) : ?>
                                        <p class="pf-empty"><?php esc_html_e('No chapters yet.', 'default'); ?></p>
                                    <?php else : $latest = $chapters[0]; $lnum = function_exists('hw_tracking_chapter_order') ? (int) hw_tracking_chapter_order($latest->ID) : 0; ?>
                                        <div class="bento-latest">
                                            <?php if ($lnum > 0) : ?><span class="id-tag"><?php echo esc_html(sprintf(__('Chapter %d', 'default'), $lnum)); ?></span><?php endif; ?>
                                            <a class="bento-latest__title" href="<?php echo esc_url(get_permalink($latest)); ?>"><?php echo esc_html(get_the_title($latest)); ?></a>
                                            <div class="bento-sub"><?php echo esc_html(get_the_date('M j, Y', $latest)); ?></div>
                                        </div>
                                    <?php endif; ?>
                                </article>
                                <?php elseif ($a_box === 'published') : ?>
                                <!-- Published Works Flush-Plank Shelf -->
                                <article class="bento-tile span-<?php echo esc_attr((string) $a_span); ?><?php echo esc_attr($a_hide_cls); ?>" data-hw-box="published" data-hw-box-mode="author" data-hw-box-span="<?php echo esc_attr((string) $a_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $a_def_span); ?>"<?php if ($a_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Published works', 'default'); ?>">
                                    <header class="csh">
                                        <h2 class="cst"><?php esc_html_e('Published works', 'default'); ?></h2>
                                        <span class="clay-pill recess"><b><?php echo esc_html((string) count($pub_stories)); ?></b></span>
                                    </header>
                                    <?php if (!$pub_stories) : ?>
                                        <div class="bento-well"><p class="pf-empty"><?php esc_html_e('No published stories yet.', 'default'); ?></p></div>
                                    <?php else : ?>
                                        <div class="shelf-well">
                                            <div class="shelf-covers">
                                                <?php foreach (array_slice($pub_stories, 0, 5) as $ps) : $psid = (int) ($ps['id'] ?? 0); ?>
                                                    <a class="ccv" href="<?php echo esc_url((string) ($ps['url'] ?? '#')); ?>" aria-label="<?php echo esc_attr((string) ($ps['title'] ?? '')); ?>">
                                                        <?php $ps_cov = $cover_url($psid, (string) ($ps['thumb'] ?? '')); if ($ps_cov !== '') : ?>
                                                            <img src="<?php echo esc_url($ps_cov); ?>" alt="">
                                                        <?php endif; ?>
                                                    </a>
                                                <?php endforeach; ?>
                                            </div>
                                            <div class="shelf-plank" aria-hidden="true"><div class="top"></div><div class="lip"></div></div>
                                            <div class="shelf-meta">
                                                <?php foreach (array_slice($pub_stories, 0, 5) as $ps) : $psid = (int) ($ps['id'] ?? 0); ?>
                                                    <div class="ccap">
                                                        <h3 class="t"><a href="<?php echo esc_url((string) ($ps['url'] ?? '#')); ?>"><?php echo esc_html((string) ($ps['title'] ?? '')); ?></a></h3>
                                                        <?php echo $cap_html($psid); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </article>
                                <?php elseif ($a_box === 'note') : ?>
                                <!-- Author's Note -->
                                <article class="bento-tile is-sunken span-<?php echo esc_attr((string) $a_span); ?><?php echo $a_span === 1 ? ' row-2' : ''; ?><?php echo esc_attr($a_hide_cls); ?>" data-hw-box="note" data-hw-box-mode="author" data-hw-box-span="<?php echo esc_attr((string) $a_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $a_def_span); ?>"<?php if ($a_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Author’s note', 'default'); ?>">
                                    <header class="csh"><h2 class="cst cst--sm"><?php esc_html_e('Author’s note', 'default'); ?></h2></header>
                                    <?php if ($note !== '') : ?>
                                        <div class="quote-tall"><p>&ldquo;<?php echo esc_html($note); ?>&rdquo;</p></div>
                                    <?php else : ?>
                                        <p class="pf-empty"><?php esc_html_e('No author’s note yet.', 'default'); ?></p>
                                    <?php endif; ?>
                                </article>
                                <?php elseif ($a_box === 'seals') : ?>
                                <!-- Author Seals -->
                                <?php $render_seals_tile($author_badges, 'author', $a_span, $a_is_hidden); ?>
                                <?php elseif ($a_box === 'prompts') : ?>
                                <!-- Weekly Prompt Entries -->
                                <article class="bento-tile span-<?php echo esc_attr((string) $a_span); ?><?php echo esc_attr($a_hide_cls); ?>" data-hw-box="prompts" data-hw-box-mode="author" data-hw-box-span="<?php echo esc_attr((string) $a_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $a_def_span); ?>"<?php if ($a_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Weekly Prompt entries', 'default'); ?>">
                                    <header class="csh">
                                        <h2 class="cst cst--sm"><?php esc_html_e('Weekly Prompt entries', 'default'); ?></h2>
                                        <div class="cshr">
                                            <span class="clay-pill recess"><b><?php echo esc_html((string) count($prompts)); ?></b></span>
                                            <?php if ($is_self) : ?><a class="clay-pill section-link" href="<?php echo esc_url($craft_studies_url); ?>"><?php esc_html_e('Craft Studies', 'default'); ?><?php echo $chev; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a><?php endif; ?>
                                        </div>
                                    </header>
                                    <?php if (!$prompts) : ?>
                                        <div class="bento-well"><p class="pf-empty"><?php esc_html_e('No prompt entries yet.', 'default'); ?></p></div>
                                    <?php else : ?>
                                        <div class="bento-well bento-prompts-list">
                                            <?php foreach (array_slice($prompts, 0, 3) as $entry) :
                                                $entry_url = function_exists('hw_arena_entry_url') ? hw_arena_entry_url((int) ($entry['id'] ?? 0)) : '';
                                                $votes = (int) ($entry['vote_count'] ?? 0);
                                                ?>
                                                <div class="bento-prompt-row">
                                                    <span class="clay-pill recess"><b><?php echo esc_html((string) $votes); ?></b></span>
                                                    <?php if ($entry_url !== '') : ?>
                                                        <a class="bento-prompt-title" href="<?php echo esc_url($entry_url); ?>"><?php echo esc_html((string) ($entry['title'] ?? '')); ?></a>
                                                    <?php else : ?>
                                                        <span class="bento-prompt-title"><?php echo esc_html((string) ($entry['title'] ?? '')); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </article>
                                <?php endif; endforeach; ?>
                            </div>
                        </div>

                        <!-- Steam Right-Most User Stats & Utility Rail -->
                        <aside class="steam-side" aria-label="<?php esc_attr_e('User stats and links', 'default'); ?>">
                            <?php if ($status_label !== '' && $status_detail !== '') : ?>
                                <div class="side-box">
                                    <div class="side-live">
                                        <span class="side-live__dot" aria-hidden="true"></span>
                                        <span><?php echo esc_html($status_label); ?></span>
                                    </div>
                                    <div class="side-live__detail"><?php echo esc_html($status_detail); ?></div>
                                </div>
                            <?php endif; ?>

                            <div class="side-box" data-hw-user-stats-card<?php if ($is_self) : ?> data-hw-stats-map="<?php echo esc_attr((string) wp_json_encode($user_stats_map)); ?>"<?php endif; ?>>
                                <div class="side-head-row">
                                    <h3 class="side-title"><?php esc_html_e('User stats', 'default'); ?></h3>
                                    <?php if ($is_self) : ?>
                                        <button type="button" class="pf-stats-gear" data-hw-stats-edit-toggle aria-expanded="false" aria-label="<?php esc_attr_e('Choose stats', 'default'); ?>" title="<?php esc_attr_e('Choose stats', 'default'); ?>">
                                            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="8" cy="8" r="2.5"/><path d="M8 1.5v1.6M8 12.9v1.6M1.5 8h1.6M12.9 8h1.6M3.4 3.4l1.1 1.1M11.5 11.5l1.1 1.1M12.6 3.4l-1.1 1.1M4.5 11.5l-1.1 1.1"/></svg>
                                        </button>
                                    <?php endif; ?>
                                </div>
                                <div class="side-rows" data-hw-user-stats-rows>
                                    <?php foreach ($selected_user_stats as $stat_key) :
                                        if (!isset($user_stats_map[$stat_key])) {
                                            continue;
                                        }
                                        $s_row = $user_stats_map[$stat_key];
                                    ?>
                                        <div class="side-row" data-hw-stat-key="<?php echo esc_attr($stat_key); ?>">
                                            <span><?php echo esc_html((string) $s_row['label']); ?></span>
                                            <b><?php echo esc_html((string) $s_row['value']); ?></b>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php if ($is_self) : ?>
                                    <div class="pf-stats-picker" data-hw-stats-picker hidden>
                                        <div class="pf-stats-picker__list">
                                            <?php foreach ($user_stats_catalog as $stat_key => $stat_label) :
                                                $is_sel = in_array($stat_key, $selected_user_stats, true);
                                            ?>
                                                <label class="pf-stats-picker__opt">
                                                    <input type="checkbox" value="<?php echo esc_attr($stat_key); ?>"<?php checked($is_sel); ?> data-hw-inline-stat-opt />
                                                    <span><?php echo esc_html($stat_label); ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="pf-stats-picker__foot">
                                            <span class="pf-stats-picker__count" data-hw-stats-count><?php echo esc_html((string) count($selected_user_stats)); ?>/6</span>
                                            <div class="pf-stats-picker__btns">
                                                <button type="button" class="pf-edit-mini" data-hw-stats-cancel><?php esc_html_e('Cancel', 'default'); ?></button>
                                                <button type="button" class="cbtn pri sm" data-hw-stats-save><?php esc_html_e('Save', 'default'); ?></button>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="side-box">
                                <div class="side-head-row">
                                    <h3 class="side-title"><?php esc_html_e('Communities', 'default'); ?></h3>
                                    <span class="clay-pill recess"><?php echo esc_html((string) count($joined_spaces)); ?></span>
                                </div>
                                <?php if (!$joined_spaces) : ?>
                                    <p class="pf-empty"><?php esc_html_e('No communities yet.', 'default'); ?></p>
                                <?php else : ?>
                                    <div class="side-comm-list">
                                        <?php foreach (array_slice($joined_spaces, 0, 4) as $space) :
                                            $label = (string) ($space['label'] ?? '');
                                            $ini = strtoupper(substr($label, 0, 2));
                                            $members = (int) ($space['member_count'] ?? 0);
                                            if ($members <= 0) {
                                                $members = (int) ($member_map[(string) ($space['scope_type'] ?? '') . ':' . (int) ($space['scope_id'] ?? 0)] ?? 0);
                                            }
                                            ?>
                                            <a class="side-comm-item" href="<?php echo esc_url((string) ($space['url'] ?? '#')); ?>">
                                                <span class="clay-pill side-comm-ini" aria-hidden="true"><?php echo esc_html($ini); ?></span>
                                                <div class="side-comm-copy">
                                                    <div class="side-comm-name"><?php echo esc_html($label); ?></div>
                                                    <?php if ($members > 0) : ?>
                                                        <div class="side-comm-meta"><?php echo esc_html(sprintf(_n('%s member', '%s members', $members, 'default'), hw_profile_format_count($members))); ?></div>
                                                    <?php endif; ?>
                                                </div>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <?php if ($reader_lists) : $list0 = $reader_lists[0]; $list0_ids = $list0['story_ids'] ?? []; ?>
                                <div class="side-box">
                                    <div class="side-head-row">
                                        <h3 class="side-title"><?php esc_html_e('Reading list', 'default'); ?></h3>
                                        <span class="clay-pill recess"><?php echo esc_html((string) count($list0_ids)); ?></span>
                                    </div>
                                    <div class="side-list-name"><?php echo esc_html((string) ($list0['label'] ?? '')); ?></div>
                                </div>
                            <?php endif; ?>

                            <?php if ($profile_posts) : ?>
                                <div class="side-box">
                                    <div class="side-head-row">
                                        <h3 class="side-title"><?php esc_html_e('Recent posts', 'default'); ?></h3>
                                        <span class="clay-pill recess"><?php echo esc_html((string) count($profile_posts)); ?></span>
                                    </div>
                                    <div class="side-posts-list">
                                        <?php foreach (array_slice($profile_posts, 0, 2) as $pp) : ?>
                                            <div class="side-post-card">
                                                <div class="side-post-date"><?php echo esc_html((string) ($pp['created_human'] ?? '')); ?></div>
                                                <p class="side-post-body"><?php echo esc_html(wp_trim_words((string) ($pp['body'] ?? ''), 18)); ?></p>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </aside>
                    </div>
                </div>
            </main>
        </div>
        <?php
        if ($is_self && function_exists('hw_profile_clay_banner_editor')) {
            $editor_cx = $cx;
            $editor_cx['theme'] = $profile_theme;
            hw_profile_clay_banner_editor(
                $editor_cx,
                $bio,
                $digest_on,
                is_array($featured) ? $featured : [],
                is_array($hearth_fields) ? $hearth_fields : [],
                is_array($hero_stats_picks) ? $hero_stats_picks : [],
                ($footer_quote === hw_profile_default_footer_quote()) ? '' : (string) $footer_quote,
                (string) $avatar,
                (string) $initials
            );
        }
        if (function_exists('hw_progression_render_path_modal')) {
            echo hw_progression_render_path_modal('reader', $reader_tier, $reader_streak, $reader_badges); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo hw_progression_render_path_modal('author', $author_tier, $author_streak, $author_badges); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        ?>
        <div class="hw-profile__toast" data-hw-profile-toast hidden role="status"></div>
        </div>
        <?php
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
