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
        /* Bio lives only in About Me — never mirror it (or a tagline) beside the avatar. */
        /* Compact identity header — no cinema banner on the live profile. */
        $banner_hero = [
            'class' => 'hw-profile__hero hw-profile__hero--identity',
            'style' => '',
            'data' => ['hw-profile-hero' => '1'],
        ];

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
        $identity_line_reader = ($hearth_layout && function_exists('hw_profile_identity_line'))
            ? hw_profile_identity_line($uid, true)
            : '';
        $identity_line_author = ($hearth_layout && $can_author && function_exists('hw_profile_identity_line'))
            ? hw_profile_identity_line($uid, false)
            : '';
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

        ob_start();
        ?>
        <div
            class="hw-profile-shell hw-profile-shell--v3<?php echo $hearth_layout ? ' hw-profile-shell--hearth' : ''; ?> hw-profile--<?php echo esc_attr($is_author_view ? 'author' : 'reader'); ?><?php echo $is_hybrid ? ' hw-profile--hybrid' : ''; ?><?php echo $prog_v2 ? ' hw-progression-v2' : ''; ?><?php echo $dual_mode ? ' hw-profile--dual-mode' : ''; ?> theme-<?php echo esc_attr($cx['theme']); ?> accent-<?php echo esc_attr($cx['accent']); ?> frame-<?php echo esc_attr($cx['frame']); ?><?php echo function_exists('hw_cosmetics_shell_class') ? hw_cosmetics_shell_class($uid) : (function_exists('hw_cosmetic_pack_shell_class') ? hw_cosmetic_pack_shell_class($uid) : ''); ?>"
            data-hw-profile
            data-display-mode="<?php echo esc_attr($display_mode); ?>"
            data-dual-mode="<?php echo $dual_mode ? '1' : '0'; ?>"
            data-nonce="<?php echo esc_attr($nonce); ?>"
            data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
            data-self="<?php echo $is_self ? '1' : '0'; ?>"
            data-pending="<?php echo esc_attr(wp_json_encode($pending)); ?>"
            <?php
            /* Pack atmosphere is CSS geometry on body — never a profile mockup image. */
            ?>
        >
            <div class="hw-profile__layout<?php echo $is_self ? ' hw-profile__layout--edit' : ''; ?>">
                <div class="hw-profile__main">
                    <header
                        class="<?php echo esc_attr($banner_hero['class']); ?>"
                        <?php if (!empty($banner_hero['style'])) : ?>style="<?php echo esc_attr($banner_hero['style']); ?>"<?php endif; ?>
                        <?php foreach (($banner_hero['data'] ?? []) as $data_key => $data_val) : ?>
                            data-<?php echo esc_attr(str_replace('_', '-', (string) $data_key)); ?>="<?php echo esc_attr((string) $data_val); ?>"
                        <?php endforeach; ?>
                    >
                        <div class="hw-profile__hero-veil" aria-hidden="true"></div>
                        <div class="hw-profile__hero-top">
                            <div class="hw-profile__identity">
                                <div class="hw-profile__avatar-wrap hw-profile__avatar-wrap--<?php echo esc_attr($cx['frame']); ?>"<?php echo $is_self ? ' data-hw-profile-avatar-trigger role="button" tabindex="0" aria-label="' . esc_attr__('Change profile photo', 'default') . '"' : ''; ?>>
                                    <?php echo get_avatar($uid, 128, '', $user->display_name, ['class' => 'hw-profile__avatar']); // phpcs:ignore ?>
                                    <?php
                                    if (function_exists('hw_cosmetics_render_frame')) {
                                        echo hw_cosmetics_render_frame($uid); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                    } elseif (function_exists('hw_cosmetic_pack_render_frame')) {
                                        echo hw_cosmetic_pack_render_frame($uid); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                    }
                                    ?>
                                    <?php
                                    $pack_on = function_exists('hw_cosmetic_pack_get') && hw_cosmetic_pack_get($uid) !== '';
                                    if ($is_self && !$pack_on) :
                                        ?>
                                        <span class="hw-profile__avatar-edit" aria-hidden="true"><?php echo hw_profile_icon('edit'); // phpcs:ignore ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="hw-profile__id-copy">
                                    <h1 class="hw-profile__name">
                                        <?php
                                        $uname_effect = function_exists('hw_cosmetics_username_effect')
                                            ? hw_cosmetics_username_effect($uid)
                                            : (function_exists('hw_cosmetic_pack_username_effect')
                                                ? hw_cosmetic_pack_username_effect($uid)
                                                : '');
                                        $uname_class = 'hw-profile__name-text';
                                        if ($uname_effect !== '') {
                                            $uname_class .= ' hw-uname--' . sanitize_html_class($uname_effect);
                                        }
                                        ?>
                                        <span class="<?php echo esc_attr($uname_class); ?>"><?php echo esc_html($user->display_name); ?></span>
                                        <?php
                                        if (function_exists('hw_cosmetics_render_badge')) {
                                            echo hw_cosmetics_render_badge($uid); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                        } elseif (function_exists('hw_cosmetic_pack_render_badge')) {
                                            echo hw_cosmetic_pack_render_badge($uid); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                        }
                                        ?>
                                        <?php echo hw_profile_render_progression_title($uid); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        <span class="hw-profile__crown" data-hw-mode-pane="author" title="<?php esc_attr_e('Author', 'default'); ?>" aria-hidden="true"<?php echo $is_author_view || $dual_mode ? '' : ' hidden'; ?>><?php echo hw_profile_icon('crown'); // phpcs:ignore ?></span>
                                    </h1>
                                    <p class="hw-profile__handle-row">
                                        <span class="hw-profile__handle">@<?php echo esc_html($user->user_nicename); ?></span>
                                        <span class="hw-profile__role-pill hw-profile__role-pill--<?php echo esc_attr($is_author_view ? 'author' : 'reader'); ?>" data-hw-role-pill>
                                            <?php echo esc_html($is_author_view ? __('AUTHOR', 'default') : __('READER', 'default')); ?>
                                        </span>
                                    </p>
                                    <?php if ($hearth_layout && $identity_line_reader !== '') : ?>
                                        <p class="hw-profile__identity-line" data-hw-mode-pane="reader"><?php echo esc_html($identity_line_reader); ?></p>
                                    <?php endif; ?>
                                    <?php if ($hearth_layout && $can_author && $identity_line_author !== '') : ?>
                                        <p class="hw-profile__identity-line" data-hw-mode-pane="author"><?php echo esc_html($identity_line_author); ?></p>
                                    <?php endif; ?>
                                    <p class="hw-profile__meta-row">
                                        <?php if (!empty($cx['show_location']) && $cx['location'] !== '') : ?>
                                            <span class="hw-profile__meta"><?php echo hw_profile_icon('pin'); // phpcs:ignore ?> <?php echo esc_html($cx['location']); ?></span>
                                        <?php endif; ?>
                                        <span class="hw-profile__meta"><?php echo hw_profile_icon('calendar'); // phpcs:ignore ?>
                                            <?php
                                            echo esc_html(sprintf(
                                                /* translators: %s: month year */
                                                __('Joined %s', 'default'),
                                                $joined
                                            ));
                                            ?>
                                        </span>
                                    </p>
                                    <?php
                                    if (function_exists('hw_cosmetics_render_showcase_profile')) {
                                        echo hw_cosmetics_render_showcase_profile($uid); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                    }
                                    ?>
                                </div>
                            </div>
                            <?php if ($hearth_layout && (($dual_mode || $is_reader_view) || ($can_author && ($dual_mode || $is_author_view)))) : ?>
                                <div class="hw-profile__hero-stats-slot" aria-hidden="false">
                            <?php if ($dual_mode || $is_reader_view) : ?>
                                <?php
                                hw_profile_render_hero_stats_strip(
                                    'reader',
                                    is_array($hero_stats_picks['reader'] ?? null) ? $hero_stats_picks['reader'] : [],
                                    $hero_stats_ctx
                                );
                                ?>
                            <?php endif; ?>
                            <?php if (($can_author || $dual_mode) && ($dual_mode || $is_author_view)) : ?>
                                <?php
                                hw_profile_render_hero_stats_strip(
                                    'author',
                                    is_array($hero_stats_picks['author'] ?? null) ? $hero_stats_picks['author'] : [],
                                    $hero_stats_ctx
                                );
                                ?>
                            <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <div class="hw-profile__hero-actions">
                                <?php if ($dual_mode) : ?>
                                    <div class="hw-profile__mode-switch" role="group" aria-label="<?php esc_attr_e('Profile display', 'default'); ?>">
                                        <button type="button" class="hw-profile__mode-btn<?php echo $is_reader_view ? ' is-active' : ''; ?>" data-hw-profile-mode="reader"><?php esc_html_e('Reader', 'default'); ?></button>
                                        <button type="button" class="hw-profile__mode-btn<?php echo $is_author_view ? ' is-active' : ''; ?>" data-hw-profile-mode="author"><?php esc_html_e('Author', 'default'); ?></button>
                                    </div>
                                <?php endif; ?>
                                <?php if ($is_self) : ?>
                                    <button type="button" class="hw-profile__btn hw-profile__btn--customize" data-hw-profile-toggle-customize><?php echo $hearth_layout ? esc_html__('Customize Hearth', 'default') : esc_html__('Edit Profile', 'default'); ?></button>
                                    <?php if ($genre_onboard_html !== '') : ?>
                                        <button type="button" class="hw-profile__btn hw-profile__btn--ghost" data-hw-genre-onboard-open><?php esc_html_e('Genre prefs', 'default'); ?></button>
                                    <?php endif; ?>
                                <?php elseif (is_user_logged_in() && function_exists('hw_social_render_profile_actions')) : ?>
                                    <?php hw_social_render_profile_actions($uid, $viewer_id); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </header>

                    <div class="hw-profile__stage">
                        <?php if ($dual_mode || $is_author_view) : ?>
                            <?php if (!$hearth_layout) : ?>
                            <div class="hw-profile__stats hw-profile__stats--author" role="list" data-hw-mode-pane="author">
                                <div class="hw-profile__stat" role="listitem">
                                    <strong><?php echo esc_html(hw_profile_format_count($stats['stories'])); ?></strong>
                                    <span><?php esc_html_e('Stories', 'default'); ?></span>
                                </div>
                                <div class="hw-profile__stat" role="listitem">
                                    <strong><?php echo esc_html(hw_profile_format_count($stats['reads'])); ?></strong>
                                    <span><?php esc_html_e('Total reads', 'default'); ?></span>
                                </div>
                                <div class="hw-profile__stat" role="listitem">
                                    <strong><?php echo esc_html(hw_profile_format_count($stats['followers'])); ?></strong>
                                    <span><?php esc_html_e('Followers', 'default'); ?></span>
                                </div>
                                <div class="hw-profile__stat" role="listitem">
                                    <strong><?php echo esc_html($stats['rating'] > 0 ? number_format_i18n($stats['rating'], 1) . ' ★' : '—'); ?></strong>
                                    <span><?php esc_html_e('Avg rating', 'default'); ?></span>
                                </div>
                            </div>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($dual_mode || $is_reader_view) : ?>
                            <?php if (!$hearth_layout) : ?>
                            <div class="hw-profile__stats hw-profile__stats--reader" role="list" data-hw-mode-pane="reader">
                                <div class="hw-profile__stat" role="listitem">
                                    <strong><?php echo esc_html(hw_profile_format_count($reader_stats['chapters'])); ?></strong>
                                    <span><?php esc_html_e('Chapters read', 'default'); ?></span>
                                </div>
                                <div class="hw-profile__stat" role="listitem">
                                    <strong><?php echo esc_html(hw_profile_format_count($reader_stats['finished'])); ?></strong>
                                    <span><?php esc_html_e('Stories finished', 'default'); ?></span>
                                </div>
                                <div class="hw-profile__stat hw-profile__stat--streak" role="listitem">
                                    <strong><?php
                                    if ($reader_stats['streak'] > 0) {
                                        echo '<span class="hw-profile__streak-flame" aria-hidden="true">🔥</span> ';
                                        echo esc_html(sprintf(
                                            /* translators: %d: days */
                                            _n('%d-day', '%d-day', $reader_stats['streak'], 'default'),
                                            $reader_stats['streak']
                                        ));
                                    } else {
                                        echo '—';
                                    }
                                    ?></strong>
                                    <span><?php esc_html_e('Streak', 'default'); ?></span>
                                </div>
                                <div class="hw-profile__stat hw-profile__stat--trust" role="listitem">
                                    <strong><?php echo esc_html(number_format_i18n($reader_stats['trust'])); ?></strong>
                                    <span><?php esc_html_e('Community Trust', 'default'); ?></span>
                                </div>
                            </div>
                            <?php endif; ?>
                        <?php endif; ?>

                        <div class="hw-profile__tabs" data-hw-profile-tabs>
                        <div class="hw-profile__tablist-row">
                        <div class="hw-profile__tablist" role="tablist">
                            <button type="button" class="hw-profile__tab is-active" role="tab" aria-selected="true" data-tab="overview"><?php esc_html_e('Overview', 'default'); ?></button>
                            <button type="button" class="hw-profile__tab" role="tab" aria-selected="false" data-tab="progress"><?php esc_html_e('Progress', 'default'); ?></button>
                            <?php if ($dual_mode || $is_author_view) : ?>
                                <button type="button" class="hw-profile__tab" role="tab" aria-selected="false" data-tab="stories" data-hw-mode-pane="author"><?php esc_html_e('Stories', 'default'); ?></button>
                            <?php endif; ?>
                            <button type="button" class="hw-profile__tab" role="tab" aria-selected="false" data-tab="activity"><?php esc_html_e('Activity', 'default'); ?></button>
                            <button type="button" class="hw-profile__tab" role="tab" aria-selected="false" data-tab="posts"><?php esc_html_e('Posts', 'default'); ?></button>
                            <button type="button" class="hw-profile__tab" role="tab" aria-selected="false" data-tab="communities"><?php esc_html_e('Communities', 'default'); ?></button>
                            <?php if (function_exists('hw_social_messaging_enabled') && hw_social_messaging_enabled()) : ?>
                                <button type="button" class="hw-profile__tab" role="tab" aria-selected="false" data-tab="people"><?php esc_html_e('People', 'default'); ?></button>
                            <?php endif; ?>
                            <?php if ($is_self) : ?>
                                <button type="button" class="hw-profile__tab" role="tab" aria-selected="false" data-tab="library"><?php esc_html_e('Library', 'default'); ?></button>
                            <?php endif; ?>
                        </div>
                        <?php if ($is_self && $daily_total > 0) : ?>
                            <button type="button" class="hw-profile__quest-chip hw-profile__quest-chip--docked" data-tab-jump="progress">
                                <?php echo esc_html(sprintf(
                                    /* translators: 1: done, 2: total */
                                    __('Daily quests %1$d/%2$d', 'default'),
                                    $daily_done,
                                    $daily_total
                                )); ?><?php echo $daily_done >= $daily_total ? ' ✓' : ''; ?>
                            </button>
                        <?php endif; ?>
                        </div>

                        <div class="hw-profile__panel is-active" role="tabpanel" data-panel="overview">
                            <?php if (($dual_mode || $is_reader_view) && function_exists('hw_profile_render_hearth_overview')) : ?>
                                <div data-hw-mode-pane="reader">
                                <?php
                                hw_profile_render_hearth_overview([
                                    'user_id' => $uid,
                                    'viewer_id' => $viewer_for_activity,
                                    'is_self' => $is_self,
                                    'bio' => $bio,
                                    'genres' => $genres_reader ?: $genres,
                                    'currently_reading' => $currently_reading,
                                    'show_currently_reading' => $show_currently_reading,
                                    'showcase_slots' => $dual_mode ? $showcase_slots_reader : $showcase_slots,
                                    'catalog' => $catalog ?: [],
                                    'highest' => $highest,
                                    'prog_v2' => $prog_v2,
                                ]);
                                ?>
                                </div>
                            <?php endif; ?>
                            <?php if (($dual_mode || ($is_author_view && $can_author)) && function_exists('hw_profile_render_hearth_author_overview')) : ?>
                                <div data-hw-mode-pane="author">
                                <?php
                                hw_profile_render_hearth_author_overview([
                                    'user_id' => $uid,
                                    'viewer_id' => $viewer_for_activity,
                                    'is_self' => $is_self,
                                    'bio' => $bio,
                                    'genres' => $genres_author ?: $genres,
                                    'stories' => $stories,
                                    'showcase_slots' => $dual_mode ? $showcase_slots_author : $showcase_slots,
                                    'catalog' => $catalog ?: [],
                                    'highest' => $highest,
                                    'prog_v2' => $prog_v2,
                                ]);
                                ?>
                                </div>
                            <?php endif; ?>
                            <?php if (
                                !(($dual_mode || $is_reader_view) && function_exists('hw_profile_render_hearth_overview'))
                                && !(($dual_mode || ($is_author_view && $can_author)) && function_exists('hw_profile_render_hearth_author_overview'))
                            ) : ?>
                            <div class="hw-profile__overview-grid hw-profile__overview-grid--<?php echo esc_attr($is_reader_view ? 'reader' : 'author'); ?>" data-hw-overview-grid>
                                <section class="hw-profile__card hw-profile__about-card">
                                    <div class="hw-profile__card-head">
                                        <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('user'); // phpcs:ignore ?></span><?php esc_html_e('About Me', 'default'); ?></h2>
                                        <?php if ($is_self) : ?>
                                            <button type="button" class="hw-profile__linkish" data-hw-profile-toggle-customize><?php esc_html_e('Edit', 'default'); ?></button>
                                        <?php endif; ?>
                                    </div>
                                    <div class="hw-profile__about-body" data-hw-profile-bio-text>
                                        <?php
                                        if ($bio !== '') {
                                            echo wp_kses_post(wpautop(esc_html($bio)));
                                        } else {
                                            echo '<p class="hw-profile__hint">' . esc_html__('No bio yet.', 'default') . '</p>';
                                        }
                                        ?>
                                    </div>
                                    <?php
                                    $genre_sets = $dual_mode
                                        ? ['reader' => $genres_reader, 'author' => $genres_author]
                                        : [$display_mode => $genres];
                                    foreach ($genre_sets as $gmode => $glist) :
                                        if (!$glist) {
                                            continue;
                                        }
                                        ?>
                                        <div class="hw-profile__tags" data-hw-mode-pane="<?php echo esc_attr($gmode); ?>" aria-label="<?php echo esc_attr($gmode === 'reader' ? __('Favorite genres', 'default') : __('Genres', 'default')); ?>">
                                            <?php if ($gmode === 'reader') : ?>
                                                <span class="hw-profile__tags-label"><?php esc_html_e('Favorite genres', 'default'); ?></span>
                                            <?php endif; ?>
                                            <?php foreach ($glist as $g) : ?>
                                                <span class="hw-profile__tag"><?php echo esc_html($g); ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endforeach; ?>
                                    <?php if (($dual_mode || $is_author_view) && !empty($cx['show_writing']) && $currently !== '') : ?>
                                        <p class="hw-profile__writing-now" data-hw-mode-pane="author">
                                            <span><?php esc_html_e('Currently writing', 'default'); ?></span>
                                            <strong><?php echo esc_html($currently); ?></strong>
                                        </p>
                                    <?php endif; ?>
                                    <?php if (!empty($cx['show_social'])) : ?>
                                        <div class="hw-profile__social">
                                            <?php if ($cx['social']['twitter'] !== '') : ?>
                                                <a href="<?php echo esc_url('https://twitter.com/' . ltrim($cx['social']['twitter'], '@')); ?>" rel="noopener noreferrer" target="_blank"><?php esc_html_e('Twitter', 'default'); ?></a>
                                            <?php endif; ?>
                                            <?php if ($cx['social']['instagram'] !== '') : ?>
                                                <a href="<?php echo esc_url('https://instagram.com/' . ltrim($cx['social']['instagram'], '@')); ?>" rel="noopener noreferrer" target="_blank"><?php esc_html_e('Instagram', 'default'); ?></a>
                                            <?php endif; ?>
                                            <?php if ($cx['social']['website'] !== '') : ?>
                                                <a href="<?php echo esc_url($cx['social']['website']); ?>" rel="noopener noreferrer" target="_blank"><?php esc_html_e('Website', 'default'); ?></a>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </section>

                                <?php if (($dual_mode || $is_reader_view) && $show_currently_reading && $currently_reading) : ?>
                                    <section class="hw-profile__card hw-profile__reading-card" data-hw-mode-pane="reader">
                                        <div class="hw-profile__card-head">
                                            <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('book'); // phpcs:ignore ?></span><?php esc_html_e('Currently reading', 'default'); ?></h2>
                                        </div>
                                        <a class="hw-profile__reading-now" href="<?php echo esc_url($currently_reading['url']); ?>">
                                            <?php if ($currently_reading['thumb'] !== '') : ?>
                                                <img src="<?php echo esc_url($currently_reading['thumb']); ?>" alt="" loading="lazy" />
                                            <?php else : ?>
                                                <span class="hw-profile__story-ph" aria-hidden="true"></span>
                                            <?php endif; ?>
                                            <span class="hw-profile__reading-copy">
                                                <strong><?php echo esc_html($currently_reading['title']); ?></strong>
                                                <?php if (!empty($currently_reading['author'])) : ?>
                                                    <span class="hw-profile__reading-author"><?php echo esc_html($currently_reading['author']); ?></span>
                                                <?php endif; ?>
                                                <span class="hw-profile__progress-track" aria-hidden="true"><span style="width:<?php echo esc_attr((string) (int) $currently_reading['progress']); ?>%"></span></span>
                                                <em><?php echo esc_html(sprintf(__('%d%%', 'default'), (int) $currently_reading['progress'])); ?></em>
                                                <span class="hw-profile__reading-cta"><?php esc_html_e('View story →', 'default'); ?></span>
                                            </span>
                                        </a>
                                    </section>
                                <?php endif; ?>

                                <section class="hw-profile__card hw-profile__badges-card">
                                    <div class="hw-profile__card-head">
                                        <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('trophy'); // phpcs:ignore ?></span><?php esc_html_e('Featured badges', 'default'); ?></h2>
                                        <button type="button" class="hw-profile__linkish" data-tab-jump="progress"><?php esc_html_e('Open path', 'default'); ?></button>
                                    </div>
                                    <?php
                                    if ($dual_mode) {
                                        echo hw_profile_render_showcase_for_mode($showcase_slots_reader, $catalog ?: [], $highest, 'reader', $prog_v2); // phpcs:ignore
                                        echo hw_profile_render_showcase_for_mode($showcase_slots_author, $catalog ?: [], $highest, 'author', $prog_v2); // phpcs:ignore
                                    } else {
                                        echo hw_profile_render_showcase_for_mode($showcase_slots, $catalog ?: [], $highest, $display_mode, $prog_v2); // phpcs:ignore
                                    }
                                    ?>
                                </section>

                                <?php
                                $show_arena_card = ($dual_mode || $is_reader_view) && is_array($arena_progress) && (
                                    (int) ($arena_progress['prompts_published'] ?? 0) > 0
                                    || (int) ($arena_progress['streak_current'] ?? 0) > 0
                                    || (int) ($arena_progress['votes_received'] ?? 0) > 0
                                );
                                if ($show_arena_card) :
                                    ?>
                                    <section class="hw-profile__card hw-profile__arena-card" data-hw-mode-pane="reader" aria-label="<?php esc_attr_e('Weekly Prompts', 'default'); ?>">
                                        <div class="hw-profile__card-head">
                                            <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('quill'); // phpcs:ignore ?></span><?php esc_html_e('Weekly Prompts', 'default'); ?></h2>
                                            <?php if (function_exists('hw_arena_url')) : ?>
                                                <a class="hw-profile__linkish" href="<?php echo esc_url(hw_arena_url()); ?>"><?php esc_html_e('Open Weekly Prompts', 'default'); ?></a>
                                            <?php endif; ?>
                                        </div>
                                        <ul class="hw-profile__arena-stats">
                                            <li class="hw-profile__arena-stat hw-profile__arena-stat--streak">
                                                <strong><?php echo esc_html((string) (int) ($arena_progress['streak_current'] ?? 0)); ?></strong>
                                                <span><?php esc_html_e('Week streak', 'default'); ?></span>
                                            </li>
                                            <li class="hw-profile__arena-stat hw-profile__arena-stat--responses">
                                                <strong><?php echo esc_html((string) (int) ($arena_progress['prompts_published'] ?? 0)); ?></strong>
                                                <span><?php esc_html_e('Responses', 'default'); ?></span>
                                            </li>
                                            <li class="hw-profile__arena-stat hw-profile__arena-stat--votes">
                                                <strong><?php echo esc_html((string) (int) ($arena_progress['votes_received'] ?? 0)); ?></strong>
                                                <span><?php esc_html_e('Votes received', 'default'); ?></span>
                                            </li>
                                            <?php if ((int) ($arena_progress['streak_longest'] ?? 0) > 0) : ?>
                                                <li class="hw-profile__arena-stat hw-profile__arena-stat--best">
                                                    <strong><?php echo esc_html((string) (int) $arena_progress['streak_longest']); ?></strong>
                                                    <span><?php esc_html_e('Best streak', 'default'); ?></span>
                                                </li>
                                            <?php endif; ?>
                                        </ul>
                                    </section>
                                <?php endif; ?>

                                <?php if (($dual_mode || $is_author_view) && !empty($cx['show_shelf'])) : ?>
                                    <section class="hw-profile__card hw-profile__shelf-card" data-hw-mode-pane="author">
                                        <div class="hw-profile__card-head">
                                            <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('book'); // phpcs:ignore ?></span><?php esc_html_e('Story shelf', 'default'); ?></h2>
                                            <?php if ($is_self) : ?>
                                                <a class="hw-profile__linkish" href="<?php echo esc_url($studio); ?>"><?php esc_html_e('Manage', 'default'); ?></a>
                                            <?php else : ?>
                                                <button type="button" class="hw-profile__linkish" data-tab-jump="stories"><?php esc_html_e('View all stories →', 'default'); ?></button>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($pub_stories) : ?>
                                            <div class="hw-profile__shelf">
                                                <?php foreach (array_slice($pub_stories, 0, 6) as $st) : ?>
                                                    <a class="hw-profile__shelf-item" href="<?php echo esc_url($st['url']); ?>">
                                                        <?php if ($st['thumb'] !== '') : ?>
                                                            <img src="<?php echo esc_url($st['thumb']); ?>" alt="" loading="lazy" />
                                                        <?php else : ?>
                                                            <span class="hw-profile__story-ph" aria-hidden="true"></span>
                                                        <?php endif; ?>
                                                        <span class="hw-profile__shelf-title"><?php echo esc_html($st['title']); ?></span>
                                                        <span class="hw-profile__shelf-meta">
                                                            <?php
                                                            echo esc_html(sprintf(
                                                                _n('%d chapter', '%d chapters', (int) $st['chapters'], 'default'),
                                                                (int) $st['chapters']
                                                            ));
                                                            ?>
                                                        </span>
                                                    </a>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php if ($is_self) : ?>
                                                <button type="button" class="hw-profile__btn hw-profile__btn--wide" data-tab-jump="stories"><?php esc_html_e('View all stories', 'default'); ?></button>
                                            <?php endif; ?>
                                        <?php elseif ($is_self) : ?>
                                            <p class="hw-profile__invite">
                                                <?php esc_html_e('No published stories yet.', 'default'); ?>
                                                <a href="<?php echo esc_url($studio); ?>"><?php esc_html_e('Open Studio', 'default'); ?></a>
                                            </p>
                                        <?php endif; ?>
                                    </section>
                                <?php endif; ?>

                                <?php if (!empty($overview_activity_items)) : ?>
                                    <section class="hw-profile__card hw-profile__activity-card"<?php echo ($dual_mode || $is_reader_view) ? ' data-hw-mode-pane="reader"' : ''; ?>>
                                        <div class="hw-profile__card-head">
                                            <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('chart'); // phpcs:ignore ?></span><?php esc_html_e('Recent activity', 'default'); ?></h2>
                                            <button type="button" class="hw-profile__linkish" data-tab-jump="activity"><?php esc_html_e('View all', 'default'); ?></button>
                                        </div>
                                        <?php
                                        echo hw_profile_render_activity_items($overview_activity_items, [ // phpcs:ignore
                                            'layout' => 'compact',
                                            'linkable' => true,
                                            'show_time' => true,
                                            'show_kind' => false,
                                            'max_items' => 4,
                                        ]);
                                        ?>
                                    </section>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>

                        <div class="hw-profile__panel" role="tabpanel" data-panel="progress" hidden>
                            <?php if ($prog_v2 && function_exists('hw_progression_render_progress_panel')) : ?>
                                <?php if ($dual_mode) : ?>
                                    <div data-hw-mode-pane="reader">
                                        <?php
                                        echo hw_progression_render_progress_panel([ // phpcs:ignore
                                            'user_id' => $uid,
                                            'is_author_view' => false,
                                            'is_self' => $is_self,
                                            'reader_tier' => $reader_tier,
                                            'author_tier' => $author_tier,
                                            'reader_streak' => $reader_streak,
                                            'author_streak' => $author_streak,
                                            'reader_badges' => $reader_badges,
                                            'author_badges' => $author_badges,
                                            'commons_trust' => $commons_trust,
                                            'quests' => $quests,
                                        ]);
                                        ?>
                                    </div>
                                    <div data-hw-mode-pane="author">
                                        <?php
                                        echo hw_progression_render_progress_panel([ // phpcs:ignore
                                            'user_id' => $uid,
                                            'is_author_view' => true,
                                            'is_self' => $is_self,
                                            'reader_tier' => $reader_tier,
                                            'author_tier' => $author_tier,
                                            'reader_streak' => $reader_streak,
                                            'author_streak' => $author_streak,
                                            'reader_badges' => $reader_badges,
                                            'author_badges' => $author_badges,
                                            'commons_trust' => $commons_trust,
                                            'quests' => $quests,
                                        ]);
                                        ?>
                                    </div>
                                <?php else : ?>
                                <?php
                                echo hw_progression_render_progress_panel([ // phpcs:ignore
                                    'user_id' => $uid,
                                    'is_author_view' => $is_author_view,
                                    'is_self' => $is_self,
                                    'reader_tier' => $reader_tier,
                                    'author_tier' => $author_tier,
                                    'reader_streak' => $reader_streak,
                                    'author_streak' => $author_streak,
                                    'reader_badges' => $reader_badges,
                                    'author_badges' => $author_badges,
                                    'commons_trust' => $commons_trust,
                                    'quests' => $quests,
                                ]);
                                ?>
                                <?php endif; ?>
                            <?php else : ?>
                            <div class="hw-profile__progress-layout">
                                <div class="hw-profile__progress-main">
                                    <?php if ($dual_mode || $is_author_view) : ?>
                                        <div data-hw-mode-pane="author">
                                        <?php echo hw_profile_render_seal('author', $author_tier, $author_streak); // phpcs:ignore ?>
                                        <h3 class="hw-profile__badge-caption"><?php esc_html_e('Author badges', 'default'); ?></h3>
                                        <div class="hw-profile__badge-wall">
                                            <?php foreach ($author_badges as $row) {
                                                echo hw_profile_render_badge_card($row, false, in_array((string) $row['family'], $featured, true)); // phpcs:ignore
                                            } ?>
                                        </div>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($dual_mode || $is_reader_view) : ?>
                                        <div data-hw-mode-pane="reader">
                                        <?php echo hw_profile_render_seal('reader', $reader_tier, $reader_streak); // phpcs:ignore ?>
                                        <h3 class="hw-profile__badge-caption"><?php esc_html_e('Reader badges', 'default'); ?></h3>
                                        <div class="hw-profile__badge-wall">
                                            <?php
                                            if (!$reader_badges) {
                                                echo '<p class="hw-profile__hint">' . esc_html__('Reader badges unlock as you read, finish, and engage.', 'default') . '</p>';
                                            }
                                            foreach ($reader_badges as $row) {
                                                echo hw_profile_render_badge_card($row, false, in_array((string) $row['family'], $featured, true)); // phpcs:ignore
                                            }
                                            ?>
                                        </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <aside class="hw-profile__progress-aside">
                                    <section class="hw-profile__card hw-profile__trust-card">
                                        <h3><?php esc_html_e('Community Trust', 'default'); ?></h3>
                                        <p class="hw-profile__trust-score"><?php echo esc_html(number_format_i18n($commons_trust)); ?></p>
                                        <p class="hw-profile__hint"><?php esc_html_e('Review weighting signal — not XP or dedication.', 'default'); ?></p>
                                    </section>
                                    <?php if ($is_self && $quests) : ?>
                                        <section class="hw-profile__card hw-profile__quests-card">
                                            <div class="hw-profile__card-head"><h3><?php esc_html_e('Quests', 'default'); ?></h3></div>
                                            <div class="hw-profile__quest-grid">
                                                <div>
                                                    <h4><?php esc_html_e('Daily', 'default'); ?></h4>
                                                    <ul>
                                                        <?php foreach ($quests['daily'] as $q) : ?>
                                                            <li class="<?php echo !empty($q['done']) ? 'is-done' : ''; ?>">
                                                                <?php echo esc_html((string) $q['label']); ?>
                                                                <span>+<?php echo esc_html((string) (int) $q['xp']); ?></span>
                                                            </li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </div>
                                                <div>
                                                    <h4><?php esc_html_e('Weekly', 'default'); ?></h4>
                                                    <ul>
                                                        <?php foreach ($quests['weekly'] as $q) : ?>
                                                            <li class="<?php echo !empty($q['done']) ? 'is-done' : ''; ?>">
                                                                <?php echo esc_html((string) $q['label']); ?>
                                                                <span>+<?php echo esc_html((string) (int) $q['xp']); ?></span>
                                                            </li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </div>
                                            </div>
                                        </section>
                                    <?php endif; ?>
                                </aside>
                            </div>
                            <?php endif; ?>
                        </div>

                        <?php if ($dual_mode || $is_author_view) : ?>
                        <div class="hw-profile__panel" role="tabpanel" data-panel="stories" data-hw-mode-pane="author" hidden>
                            <?php if ($pub_stories) : ?>
                                <div class="hw-profile__shelf hw-profile__shelf--full hw-profile__stories-grid">
                                    <?php foreach ($pub_stories as $st) : ?>
                                        <a class="hw-profile__shelf-item hw-profile__story-card" href="<?php echo esc_url($st['url']); ?>">
                                            <span class="hw-profile__story-card-media">
                                                <?php if ($st['thumb'] !== '') : ?>
                                                    <img src="<?php echo esc_url($st['thumb']); ?>" alt="" loading="lazy" />
                                                <?php else : ?>
                                                    <span class="hw-profile__story-ph" aria-hidden="true"></span>
                                                <?php endif; ?>
                                            </span>
                                            <span class="hw-profile__story-card-body">
                                                <span class="hw-profile__shelf-title"><?php echo esc_html($st['title']); ?></span>
                                                <span class="hw-profile__shelf-meta">
                                                    <?php
                                                    echo esc_html(sprintf(
                                                        _n('%d chapter', '%d chapters', (int) $st['chapters'], 'default'),
                                                        (int) $st['chapters']
                                                    ));
                                                    ?>
                                                </span>
                                            </span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php else : ?>
                                <p class="hw-profile__hint"><?php esc_html_e('No published stories yet.', 'default'); ?></p>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <div class="hw-profile__panel" role="tabpanel" data-panel="activity" hidden>
                            <section class="hw-profile__card hw-profile__activity-panel">
                                <div class="hw-profile__card-head">
                                    <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('chart'); // phpcs:ignore ?></span><?php esc_html_e('Activity', 'default'); ?></h2>
                                </div>
                                <?php if ($activity_filter_groups) : ?>
                                    <div class="hw-profile__activity-filters" data-hw-activity-filters role="toolbar" aria-label="<?php esc_attr_e('Filter activity', 'default'); ?>">
                                        <?php foreach ($activity_filter_groups as $key => $label) : ?>
                                            <button
                                                type="button"
                                                class="hw-profile__activity-filter<?php echo $key === 'all' ? ' is-active' : ''; ?>"
                                                data-activity-filter="<?php echo esc_attr($key); ?>"
                                                aria-pressed="<?php echo $key === 'all' ? 'true' : 'false'; ?>"
                                            ><?php echo esc_html($label); ?></button>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($activity_feed_full) : ?>
                                    <?php
                                    echo hw_profile_render_activity_items($activity_feed_full, [ // phpcs:ignore
                                        'layout' => 'timeline',
                                        'linkable' => true,
                                        'show_time' => true,
                                        'show_kind' => true,
                                    ]);
                                    ?>
                                    <p class="hw-profile__hint hw-profile__activity-filter-empty" hidden><?php esc_html_e('No activity in this category yet.', 'default'); ?></p>
                                <?php else : ?>
                                    <p class="hw-profile__hint hw-profile__activity-empty"><?php esc_html_e('Activity will show up as you read, review, publish, and join conversations.', 'default'); ?></p>
                                <?php endif; ?>
                            </section>
                        </div>

                        <div class="hw-profile__panel" role="tabpanel" data-panel="posts" hidden>
                            <?php if ($profile_posts) : ?>
                                <ul class="hw-profile__posts-list">
                                    <?php foreach ($profile_posts as $pp) :
                                        $author = is_array($pp['author'] ?? null) ? $pp['author'] : [];
                                        $body = (string) ($pp['body'] ?? '');
                                        $created = (string) ($pp['created_at'] ?? '');
                                        $community_name = '';
                                        if (!empty($pp['community']) && is_array($pp['community'])) {
                                            $community_name = (string) ($pp['community']['name'] ?? '');
                                        }
                                        ?>
                                        <li class="hw-profile__post">
                                            <div class="hw-profile__post-meta">
                                                <?php if ($community_name !== '') : ?>
                                                    <span class="hw-profile__post-community"><?php echo esc_html($community_name); ?></span>
                                                <?php endif; ?>
                                                <?php if ($created !== '') : ?>
                                                    <time datetime="<?php echo esc_attr($created); ?>"><?php echo esc_html($created); ?></time>
                                                <?php endif; ?>
                                            </div>
                                            <div class="hw-profile__post-body"><?php echo esc_html($body); ?></div>
                                            <div class="hw-profile__post-foot">
                                                <span><?php echo esc_html(sprintf(
                                                    /* translators: %d: appreciation count */
                                                    _n('%d appreciate', '%d appreciates', (int) ($pp['appreciate_count'] ?? 0), 'default'),
                                                    (int) ($pp['appreciate_count'] ?? 0)
                                                )); ?></span>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else : ?>
                                <p class="hw-profile__hint">
                                    <?php esc_html_e('No posts yet.', 'default'); ?>
                                    <?php if ($is_self) : ?>
                                        <a href="<?php echo esc_url(home_url('/feed/')); ?>"><?php esc_html_e('Share an update', 'default'); ?></a>
                                    <?php endif; ?>
                                </p>
                            <?php endif; ?>
                        </div>

                        <div class="hw-profile__panel" role="tabpanel" data-panel="communities" hidden>
                            <?php if ($joined_spaces) : ?>
                                <div class="hw-profile__hearths">
                                    <?php foreach ($joined_spaces as $space) :
                                        $cover = (string) ($space['cover'] ?? '');
                                        $icon = (string) ($space['icon'] ?? '');
                                        $media = $icon !== '' ? $icon : $cover;
                                        $genre_slug = sanitize_title((string) ($space['genre_slug'] ?? ''));
                                        if ($genre_slug === '' && (($space['scope_type'] ?? '') === 'genre')) {
                                            $genre_slug = sanitize_title((string) ($space['label'] ?? ''));
                                        }
                                        if ($genre_slug === 'sci-fi' || $genre_slug === 'science-fiction') {
                                            $genre_slug = 'sci_fi';
                                        }
                                        $hearth_class = 'hw-profile__hearth';
                                        if ($genre_slug !== '') {
                                            $hearth_class .= ' hw-profile__hearth--' . sanitize_html_class($genre_slug);
                                        }
                                        ?>
                                        <a class="<?php echo esc_attr($hearth_class); ?>" href="<?php echo esc_url($space['url']); ?>">
                                            <?php if ($media !== '') : ?>
                                                <img src="<?php echo esc_url($media); ?>" alt="" loading="lazy" />
                                            <?php else : ?>
                                                <span class="hw-profile__hearth-ph" aria-hidden="true"></span>
                                            <?php endif; ?>
                                            <strong><?php echo esc_html($space['label']); ?></strong>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php else : ?>
                                <p class="hw-profile__hint">
                                    <?php esc_html_e('No joined communities yet.', 'default'); ?>
                                    <a href="<?php echo esc_url(home_url('/communities/')); ?>"><?php esc_html_e('Browse rooms', 'default'); ?></a>
                                </p>
                            <?php endif; ?>
                        </div>

                        <?php if (function_exists('hw_social_messaging_enabled') && hw_social_messaging_enabled()) : ?>
                        <div class="hw-profile__panel" role="tabpanel" data-panel="people" hidden>
                            <?php
                            if (function_exists('hw_social_render_people_panel')) {
                                hw_social_render_people_panel($uid, $viewer_for_activity, $is_self);
                            }
                            ?>
                        </div>
                        <?php endif; ?>

                        <?php if ($is_self) : ?>
                        <div class="hw-profile__panel" role="tabpanel" data-panel="library" hidden>
                            <?php if ($continue_cards) : ?>
                                <section class="hw-profile__card">
                                    <div class="hw-profile__card-head"><h2><?php esc_html_e('Continue reading', 'default'); ?></h2></div>
                                    <div class="hw-profile__continue-row">
                                        <?php foreach ($continue_cards as $card) : ?>
                                            <a class="hw-profile__continue-card" href="<?php echo esc_url($card['url']); ?>">
                                                <?php if ($card['thumb'] !== '') : ?>
                                                    <img src="<?php echo esc_url($card['thumb']); ?>" alt="" loading="lazy" />
                                                <?php else : ?>
                                                    <span class="hw-profile__story-ph" aria-hidden="true"></span>
                                                <?php endif; ?>
                                                <strong><?php echo esc_html($card['title']); ?></strong>
                                                <span class="hw-profile__progress-track"><span style="width:<?php echo esc_attr((string) (int) $card['progress']); ?>%"></span></span>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                </section>
                            <?php endif; ?>
                            <?php if ($lib) : ?>
                                <div class="hw-profile__library">
                                    <a class="hw-profile__lib-card" href="<?php echo esc_url($lib['library_url']); ?>">
                                        <strong><?php echo esc_html((string) (int) $lib['continue']); ?></strong>
                                        <span><?php esc_html_e('Continue', 'default'); ?></span>
                                    </a>
                                    <?php foreach (['currently_reading' => __('Currently reading', 'default'), 'completed' => __('Completed', 'default'), 'want_to_read' => __('Want to read', 'default'), 'on_hold' => __('On hold', 'default')] as $sk => $sl) : ?>
                                        <a class="hw-profile__lib-card" href="<?php echo esc_url($lib['library_url']); ?>">
                                            <strong><?php echo esc_html((string) (int) ($lib['shelves'][$sk] ?? 0)); ?></strong>
                                            <span><?php echo esc_html($sl); ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div><!-- .hw-profile__tabs -->
                    </div><!-- .hw-profile__stage -->
                </div>

                                <?php if ($is_self) : ?>
                    <div class="hw-profile__customize-backdrop" data-hw-profile-customize-backdrop hidden></div>
                    <aside
                        class="hw-profile__customize"
                        data-hw-profile-customize
                        hidden
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="hw-profile-customize-title"
                    >
                        <div class="hw-profile__customize-shell">
                            <header class="hw-profile__customize-header">
                                <div>
                                    <h2 class="hw-profile__customize-title" id="hw-profile-customize-title"><?php echo $hearth_layout ? esc_html__('Customize Hearth', 'default') : esc_html__('Customize', 'default'); ?></h2>
                                    <p class="hw-profile__customize-sub"><?php esc_html_e('Shape how your profile looks and what visitors see.', 'default'); ?></p>
                                </div>
                                <div class="hw-profile__customize-header-actions">
                                    <button type="button" class="hw-profile__btn hw-profile__btn--ghost" data-hw-profile-customize-close><?php esc_html_e('Close', 'default'); ?></button>
                                    <button type="submit" form="hw-profile-customize-form" class="hw-profile__btn"><?php esc_html_e('Save', 'default'); ?></button>
                                </div>
                            </header>

                            <div class="hw-profile__customize-body">
                                <nav class="hw-profile__customize-nav" aria-label="<?php esc_attr_e('Customize sections', 'default'); ?>">
                                    <button type="button" class="hw-profile__customize-nav-btn is-active" data-hw-customize-section="identity"><?php esc_html_e('Identity', 'default'); ?></button>
                                    <?php if ($hearth_layout && $hearth_fields) : ?>
                                        <button type="button" class="hw-profile__customize-nav-btn" data-hw-customize-section="hearth"><?php esc_html_e('Hearth', 'default'); ?></button>
                                    <?php endif; ?>
                                    <button type="button" class="hw-profile__customize-nav-btn" data-hw-customize-section="look"><?php esc_html_e('Look', 'default'); ?></button>
                                    <button type="button" class="hw-profile__customize-nav-btn" data-hw-customize-section="showcase"><?php esc_html_e('Showcase', 'default'); ?></button>
                                    <button type="button" class="hw-profile__customize-nav-btn" data-hw-customize-section="social"><?php esc_html_e('Social', 'default'); ?></button>
                                </nav>

                                <form id="hw-profile-customize-form" class="hw-profile__customize-form" data-hw-profile-bio>
                                    <section class="hw-profile__customize-section" id="hw-customize-identity" data-hw-customize-panel="identity">
                                        <h3 class="hw-profile__customize-section-title"><?php esc_html_e('Identity', 'default'); ?></h3>
                                        <fieldset class="hw-profile__avatar-field">
                                            <legend><?php esc_html_e('Profile picture', 'default'); ?></legend>
                                            <div class="hw-profile__avatar-upload" data-hw-profile-avatar-upload>
                                                <div class="hw-profile__avatar-upload-preview">
                                                    <?php echo get_avatar($uid, 80, '', $user->display_name, ['class' => 'hw-profile__avatar-upload-img']); // phpcs:ignore ?>
                                                </div>
                                                <div class="hw-profile__avatar-upload-actions">
                                                    <input type="file" class="hw-profile__avatar-file" data-hw-profile-avatar-input accept="image/jpeg,image/png,image/webp" hidden />
                                                    <button type="button" class="hw-profile__btn hw-profile__btn--ghost" data-hw-profile-avatar-pick><?php esc_html_e('Upload photo', 'default'); ?></button>
                                                    <button type="button" class="hw-profile__btn hw-profile__btn--ghost" data-hw-profile-avatar-remove<?php echo empty($cx['avatar_attachment_id']) ? ' hidden' : ''; ?>><?php esc_html_e('Remove', 'default'); ?></button>
                                                </div>
                                                <p class="hw-profile__hint hw-profile__avatar-hint"><?php esc_html_e('JPG, PNG, or WebP · 2MB max', 'default'); ?></p>
                                                <p class="hw-profile__hint hw-profile__avatar-msg" data-hw-profile-avatar-msg hidden></p>
                                            </div>
                                        </fieldset>
                                        <label class="hw-profile__field"><?php esc_html_e('Tagline', 'default'); ?>
                                            <input type="text" name="tagline" maxlength="120" value="<?php echo esc_attr($cx['tagline']); ?>" placeholder="<?php echo esc_attr__('A line that lingers…', 'default'); ?>" />
                                        </label>
                                        <label class="hw-profile__field"><?php esc_html_e('About Me', 'default'); ?>
                                            <textarea name="bio" rows="6" maxlength="600" placeholder="<?php echo esc_attr__('Tell readers who you are…', 'default'); ?>"><?php echo esc_textarea($bio); ?></textarea>
                                        </label>
                                        <label class="hw-profile__field"><?php esc_html_e('Location', 'default'); ?>
                                            <input type="text" name="location" maxlength="80" value="<?php echo esc_attr($cx['location']); ?>" />
                                        </label>
                                        <label class="hw-profile__field"><?php esc_html_e('Currently writing', 'default'); ?>
                                            <input type="text" name="currently_writing" maxlength="120" value="<?php echo esc_attr($cx['currently_writing']); ?>" />
                                        </label>
                                        <fieldset class="hw-profile__toggles hw-profile__toggles--switches">
                                            <legend><?php esc_html_e('Progression title', 'default'); ?></legend>
                                            <label class="hw-profile__switch"><input type="checkbox" name="show_progression_title" value="1" <?php checked(!empty($cx['show_progression_title'])); ?> /><span><?php esc_html_e('Show tier title beside my name', 'default'); ?></span></label>
                                            <label class="hw-profile__field hw-profile__field--inline"><?php esc_html_e('Title from', 'default'); ?>
                                                <select name="progression_title_source">
                                                    <option value="display" <?php selected($cx['progression_title_source'], 'display'); ?>><?php esc_html_e('Current profile mode', 'default'); ?></option>
                                                    <option value="reader" <?php selected($cx['progression_title_source'], 'reader'); ?>><?php esc_html_e('Wanderer track', 'default'); ?></option>
                                                    <option value="author" <?php selected($cx['progression_title_source'], 'author'); ?>><?php esc_html_e('Emberwright track', 'default'); ?></option>
                                                </select>
                                            </label>
                                        </fieldset>
                                    </section>

                                    <?php if ($hearth_layout && $hearth_fields) : ?>
                                    <section class="hw-profile__customize-section" id="hw-customize-hearth" data-hw-customize-panel="hearth">
                                        <h3 class="hw-profile__customize-section-title"><?php esc_html_e('Hearth', 'default'); ?></h3>
                                        <fieldset class="hw-profile__hearth-fields">
                                            <legend><?php esc_html_e('Reader Hearth', 'default'); ?></legend>
                                            <label class="hw-profile__field"><?php esc_html_e('Identity tags', 'default'); ?>
                                                <input type="text" name="identity_tags" maxlength="160" value="<?php echo esc_attr(implode(', ', $hearth_fields['identity_tags'])); ?>" placeholder="<?php echo esc_attr__('Fantasy enthusiast, prompt addict…', 'default'); ?>" />
                                                <span class="hw-profile__hint"><?php esc_html_e('Comma-separated · up to 5', 'default'); ?></span>
                                            </label>
                                            <label class="hw-profile__field"><?php esc_html_e('I love', 'default'); ?>
                                                <textarea name="profile_loves" rows="3" maxlength="320" placeholder="<?php echo esc_attr__('Slow burns, worldbuilding…', 'default'); ?>"><?php echo esc_textarea(implode("\n", $hearth_fields['loves'])); ?></textarea>
                                                <span class="hw-profile__hint"><?php esc_html_e('One interest per line', 'default'); ?></span>
                                            </label>
                                            <label class="hw-profile__field"><?php esc_html_e('Currently obsessed with', 'default'); ?>
                                                <input type="text" name="profile_obsessed" maxlength="120" value="<?php echo esc_attr($hearth_fields['obsessed']); ?>" />
                                            </label>
                                            <label class="hw-profile__field"><?php esc_html_e('Currently reading', 'default'); ?>
                                                <select name="recommend_story_id" class="hw-profile__story-pick">
                                                    <option value="0"><?php esc_html_e('Auto — continue reading', 'default'); ?></option>
                                                    <?php
                                                    $reading_opts = $reading_picker_options;
                                                    $rec_id = (int) ($hearth_fields['recommend_story_id'] ?? 0);
                                                    if ($rec_id > 0) {
                                                        $found = false;
                                                        foreach ($reading_opts as $ro) {
                                                            if ((int) ($ro['story_id'] ?? 0) === $rec_id) {
                                                                $found = true;
                                                                break;
                                                            }
                                                        }
                                                        if (!$found) {
                                                            array_unshift($reading_opts, [
                                                                'story_id' => $rec_id,
                                                                'title' => (string) get_the_title($rec_id),
                                                                'thumb' => '',
                                                            ]);
                                                        }
                                                    }
                                                    foreach ($reading_opts as $opt) :
                                                        ?>
                                                        <option value="<?php echo esc_attr((string) (int) $opt['story_id']); ?>" <?php selected($rec_id, (int) $opt['story_id']); ?>><?php echo esc_html((string) $opt['title']); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <span class="hw-profile__hint"><?php esc_html_e('Overrides the Overview “Currently reading” card', 'default'); ?></span>
                                            </label>
                                            <?php if ($project_picker_options) : ?>
                                                <label class="hw-profile__field"><?php esc_html_e('Current project', 'default'); ?>
                                                    <select name="featured_story_id" class="hw-profile__story-pick">
                                                        <option value="0"><?php esc_html_e('Auto — most recent update', 'default'); ?></option>
                                                        <?php
                                                        $feat_id = (int) ($hearth_fields['featured_story_id'] ?? 0);
                                                        foreach ($project_picker_options as $opt) :
                                                            $opt_label = (string) $opt['title'];
                                                            if (!empty($opt['status']) && $opt['status'] !== 'publish') {
                                                                $opt_label .= ' (' . (string) $opt['status'] . ')';
                                                            }
                                                            ?>
                                                            <option value="<?php echo esc_attr((string) (int) $opt['id']); ?>" <?php selected($feat_id, (int) $opt['id']); ?>><?php echo esc_html($opt_label); ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <span class="hw-profile__hint"><?php esc_html_e('Overrides the Author Overview “Current project” card', 'default'); ?></span>
                                                </label>
                                            <?php endif; ?>
                                            <label class="hw-profile__switch"><input type="checkbox" name="show_guestbook" value="1" <?php checked(!empty($hearth_fields['show_guestbook'])); ?> /><span><?php esc_html_e('Guestbook open', 'default'); ?></span></label>
                                            <label class="hw-profile__switch"><input type="checkbox" name="show_shelf_public" value="1" <?php checked(!empty($hearth_fields['show_shelf'])); ?> /><span><?php esc_html_e('Show My Shelf to visitors', 'default'); ?></span></label>
                                        </fieldset>

                                        <?php
                                        $stats_catalog = hw_profile_hero_stats_catalog();
                                        $show_reader_stats_pick = true;
                                        $show_author_stats_pick = (bool) ($can_author || $dual_mode);
                                        ?>
                                        <fieldset class="hw-profile__hero-stats-fields">
                                            <legend><?php esc_html_e('Hero stats strip', 'default'); ?></legend>
                                            <p class="hw-profile__hint"><?php esc_html_e('Choose three stats for each profile mode.', 'default'); ?></p>
                                            <?php if ($show_reader_stats_pick) : ?>
                                                <div class="hw-profile__hero-stats-picks" data-hw-hero-stats-mode="reader">
                                                    <span class="hw-profile__hero-stats-picks-label"><?php esc_html_e('Reader', 'default'); ?></span>
                                                    <?php for ($si = 0; $si < 3; $si++) : ?>
                                                        <label class="hw-profile__field hw-profile__field--compact">
                                                            <span class="screen-reader-text"><?php echo esc_html(sprintf(__('Reader stat %d', 'default'), $si + 1)); ?></span>
                                                            <select name="hero_stats_reader_<?php echo (int) $si; ?>">
                                                                <?php foreach ($stats_catalog['reader'] as $sk => $sm) : ?>
                                                                    <option value="<?php echo esc_attr($sk); ?>" <?php selected(($hero_stats_picks['reader'][$si] ?? ''), $sk); ?>><?php echo esc_html((string) $sm['label']); ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </label>
                                                    <?php endfor; ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($show_author_stats_pick) : ?>
                                                <div class="hw-profile__hero-stats-picks" data-hw-hero-stats-mode="author">
                                                    <span class="hw-profile__hero-stats-picks-label"><?php esc_html_e('Author', 'default'); ?></span>
                                                    <?php for ($si = 0; $si < 3; $si++) : ?>
                                                        <label class="hw-profile__field hw-profile__field--compact">
                                                            <span class="screen-reader-text"><?php echo esc_html(sprintf(__('Author stat %d', 'default'), $si + 1)); ?></span>
                                                            <select name="hero_stats_author_<?php echo (int) $si; ?>">
                                                                <?php foreach ($stats_catalog['author'] as $sk => $sm) : ?>
                                                                    <option value="<?php echo esc_attr($sk); ?>" <?php selected(($hero_stats_picks['author'][$si] ?? ''), $sk); ?>><?php echo esc_html((string) $sm['label']); ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </label>
                                                    <?php endfor; ?>
                                                </div>
                                            <?php endif; ?>
                                        </fieldset>

                                        <label class="hw-profile__field"><?php esc_html_e('Hearth footer quote', 'default'); ?>
                                            <input type="text" name="footer_quote" maxlength="160" value="<?php echo esc_attr((string) get_user_meta($uid, 'hw_profile_footer_quote', true)); ?>" placeholder="<?php echo esc_attr(hw_profile_default_footer_quote()); ?>" />
                                            <span class="hw-profile__hint"><?php esc_html_e('Leave blank to use the default quote', 'default'); ?></span>
                                        </label>
                                    </section>
                                    <?php endif; ?>

                                    <section class="hw-profile__customize-section" id="hw-customize-look" data-hw-customize-panel="look">
                                        <h3 class="hw-profile__customize-section-title"><?php esc_html_e('Look', 'default'); ?></h3>
                                        <p class="hw-profile__hint"><?php
                                            $cosmetics_url = home_url('/cosmetics/');
                                            echo wp_kses(
                                                sprintf(
                                                    /* translators: %s: cosmetics shop link */
                                                    __('Equipped cosmetics from the %s override these Look settings.', 'default'),
                                                    '<a href="' . esc_url($cosmetics_url) . '">' . esc_html__('Cosmetics shop', 'default') . '</a>'
                                                ),
                                                ['a' => ['href' => true]]
                                            );
                                        ?></p>
                                        <?php
                                        if (function_exists('hw_cosmetic_packs_render_picker')) {
                                            echo hw_cosmetic_packs_render_picker($uid, (string) ($cx['cosmetic_pack'] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                        }
                                        ?>
                                        <p class="hw-profile__hint hw-profile__hint--settings-link"><?php
                                            $settings_url = function_exists('hw_get_page_url_by_path')
                                                ? trailingslashit(hw_get_page_url_by_path('settings', '/settings/')) . '#appearance'
                                                : home_url('/settings/#appearance');
                                            echo wp_kses(
                                                sprintf(
                                                    /* translators: %s: settings appearance link */
                                                    __('Site color themes and accents live in %s.', 'default'),
                                                    '<a href="' . esc_url($settings_url) . '">' . esc_html__('Settings → Appearance', 'default') . '</a>'
                                                ),
                                                ['a' => ['href' => true]]
                                            );
                                        ?></p>
                                    </section>

                                    <section class="hw-profile__customize-section" id="hw-customize-showcase" data-hw-customize-panel="showcase">
                                        <h3 class="hw-profile__customize-section-title"><?php esc_html_e('Showcase', 'default'); ?></h3>
                                        <fieldset class="hw-profile__toggles hw-profile__toggles--switches">
                                            <legend><?php esc_html_e('About Me Showcase', 'default'); ?></legend>
                                            <label class="hw-profile__switch"><input type="checkbox" name="show_writing" value="1" <?php checked(!empty($cx['show_writing'])); ?> /><span><?php esc_html_e('Writing status (author view)', 'default'); ?></span></label>
                                            <label class="hw-profile__switch"><input type="checkbox" name="show_reading" value="1" <?php checked(!empty($cx['show_reading'])); ?> /><span><?php esc_html_e('Currently reading (public)', 'default'); ?></span></label>
                                            <label class="hw-profile__switch"><input type="checkbox" name="show_location" value="1" <?php checked(!empty($cx['show_location'])); ?> /><span><?php esc_html_e('Location', 'default'); ?></span></label>
                                            <label class="hw-profile__switch"><input type="checkbox" name="show_social" value="1" <?php checked(!empty($cx['show_social'])); ?> /><span><?php esc_html_e('Social links', 'default'); ?></span></label>
                                            <label class="hw-profile__switch"><input type="checkbox" name="show_shelf" value="1" <?php checked(!empty($cx['show_shelf'])); ?> /><span><?php esc_html_e('Story shelf (author view)', 'default'); ?></span></label>
                                        </fieldset>
                                        <fieldset class="hw-profile__feature-pick">
                                            <legend><?php esc_html_e('Featured badges (up to 4)', 'default'); ?></legend>
                                            <div class="hw-profile__feature-grid">
                                                <?php
                                                foreach (array_merge($reader_badges, $author_badges) as $row) {
                                                    if (!empty($row['locked'])) {
                                                        continue;
                                                    }
                                                    echo hw_profile_render_badge_card($row, true, in_array((string) $row['family'], $featured, true)); // phpcs:ignore
                                                }
                                                ?>
                                            </div>
                                        </fieldset>
                                    </section>

                                    <section class="hw-profile__customize-section" id="hw-customize-social" data-hw-customize-panel="social">
                                        <h3 class="hw-profile__customize-section-title"><?php esc_html_e('Social', 'default'); ?></h3>
                                        <fieldset class="hw-profile__social-fields">
                                            <legend><?php esc_html_e('Social Links', 'default'); ?></legend>
                                            <label><?php esc_html_e('Twitter / X', 'default'); ?>
                                                <input type="text" name="social_twitter" value="<?php echo esc_attr($cx['social']['twitter']); ?>" placeholder="@handle" />
                                            </label>
                                            <label><?php esc_html_e('Instagram', 'default'); ?>
                                                <input type="text" name="social_instagram" value="<?php echo esc_attr($cx['social']['instagram']); ?>" placeholder="@handle" />
                                            </label>
                                            <label><?php esc_html_e('Website', 'default'); ?>
                                                <input type="url" name="social_website" value="<?php echo esc_attr($cx['social']['website']); ?>" placeholder="https://" />
                                            </label>
                                        </fieldset>
                                        <label class="hw-profile__switch hw-profile__digest">
                                            <input type="checkbox" name="digest" value="1" <?php checked($digest_on); ?> />
                                            <span><?php esc_html_e('Email me a weekly community digest', 'default'); ?></span>
                                        </label>
                                    </section>

                                    <div class="hw-profile__customize-footer">
                                        <p class="hw-profile__hint" data-hw-profile-msg hidden></p>
                                        <button type="submit" class="hw-profile__btn hw-profile__btn--wide"><?php esc_html_e('Save Changes', 'default'); ?></button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </aside>
                <?php endif; ?>

            </div>

            <?php if ($genre_onboard_html !== '') : ?>
                <?php echo $genre_onboard_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php endif; ?>

            <?php if ($hearth_layout) : ?>
                <footer class="hw-profile__hearth-foot" aria-hidden="false">
                    <p class="hw-profile__hearth-quote"><?php echo esc_html($footer_quote); ?></p>
                </footer>
            <?php endif; ?>

            <div class="hw-profile__toast" data-hw-profile-toast hidden role="status"></div>
        </div>
        <?php
        return ob_get_clean();
    }
}
