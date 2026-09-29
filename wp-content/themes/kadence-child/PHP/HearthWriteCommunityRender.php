<?php
/**
 * Community board HTML (story tab, PHP rooms, Suggestions).
 * Loaded on /story/, ?hw_space= rooms, and /suggestions/.
 * Tables, AJAX, reputation, and URLs stay in HearthWriteCommunity.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_community_render_vote_rail')) {
    function hw_community_render_vote_rail($target_type, $target_id, array $row, $viewer_id) {
        $score = (int) ($row['score'] ?? ((int) ($row['up_count'] ?? 0) - (int) ($row['down_count'] ?? 0)));
        $mine = hw_community_viewer_vote($target_type, $target_id, $viewer_id);
        ob_start();
        ?>
        <div class="hw-community-votes" data-hw-community-votes data-target-type="<?php echo esc_attr($target_type); ?>" data-target-id="<?php echo esc_attr((string) $target_id); ?>">
            <button type="button" class="hw-community-votes__btn<?php echo $mine === 1 ? ' is-active' : ''; ?>" data-vote="1" aria-label="<?php echo esc_attr__('Upvote', 'default'); ?>">▲</button>
            <span class="hw-community-votes__score" data-hw-community-score><?php echo esc_html((string) $score); ?></span>
            <button type="button" class="hw-community-votes__btn<?php echo $mine === -1 ? ' is-active' : ''; ?>" data-vote="-1" aria-label="<?php echo esc_attr__('Downvote', 'default'); ?>">▼</button>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_community_render_reactions')) {
    function hw_community_render_reactions($target_type, $target_id, $viewer_id) {
        $counts = hw_community_reactions_for($target_type, $target_id, $viewer_id);
        $by = [];
        foreach ($counts as $c) {
            $by[$c['emoji']] = $c;
        }
        ob_start();
        ?>
        <div class="hw-community-react" data-hw-community-react data-target-type="<?php echo esc_attr($target_type); ?>" data-target-id="<?php echo esc_attr((string) $target_id); ?>">
            <?php foreach (hw_community_reaction_catalog() as $emoji) :
                $c = $by[$emoji] ?? ['count' => 0, 'mine' => false];
                ?>
                <button type="button" class="hw-community-react__btn<?php echo !empty($c['mine']) ? ' is-active' : ''; ?>" data-emoji="<?php echo esc_attr($emoji); ?>">
                    <span><?php echo esc_html($emoji); ?></span>
                    <?php if ((int) $c['count'] > 0) : ?><em><?php echo esc_html((string) (int) $c['count']); ?></em><?php endif; ?>
                </button>
            <?php endforeach; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_community_render_mod_actions')) {
    function hw_community_render_mod_actions($target_type, $target_id, $scope_type, $scope_id, $viewer_id, $author_id, $status = 'visible') {
        $target_type = sanitize_key((string) $target_type);
        $target_id = (int) $target_id;
        $viewer_id = (int) $viewer_id;
        $status = sanitize_key((string) $status) ?: 'visible';
        if ($viewer_id <= 0 || $target_id <= 0) {
            return '';
        }
        $can_mod = hw_community_can_moderate($scope_type, $scope_id, $viewer_id);
        ob_start();
        ?>
        <div class="hw-community__mod-row">
            <?php if ($author_id !== $viewer_id) : ?>
                <button type="button" class="hw-community__report" data-hw-community-report data-target-type="<?php echo esc_attr($target_type); ?>" data-target-id="<?php echo esc_attr((string) $target_id); ?>">
                    <?php echo esc_html__('Report', 'default'); ?>
                </button>
            <?php endif; ?>
            <?php if ($can_mod) : ?>
                <button type="button" class="hw-community__mod" data-hw-community-mod data-target-type="<?php echo esc_attr($target_type); ?>" data-target-id="<?php echo esc_attr((string) $target_id); ?>" data-status="<?php echo esc_attr($status === 'hidden' ? 'visible' : 'hidden'); ?>">
                    <?php echo esc_html($status === 'hidden' ? __('Unhide', 'default') : __('Hide', 'default')); ?>
                </button>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_community_render_member_li')) {
    /** @param array{user_id:int,display_name:string,avatar:string,profile_url:string,joined_at?:string,rep?:int} $member */
    function hw_community_render_member_li(array $member) {
        $name = (string) ($member['display_name'] ?? __('Reader', 'default'));
        $url = (string) ($member['profile_url'] ?? '');
        $avatar = (string) ($member['avatar'] ?? '');
        $rep = isset($member['rep']) ? (int) $member['rep'] : 0;
        ob_start();
        ?>
        <li class="hw-community__member">
            <?php if ($url !== '') : ?>
                <a class="hw-community__member-link" href="<?php echo esc_url($url); ?>">
            <?php else : ?>
                <span class="hw-community__member-link">
            <?php endif; ?>
                <?php if ($avatar !== '') : ?>
                    <img class="hw-community__member-avatar" src="<?php echo esc_url($avatar); ?>" alt="" width="32" height="32" loading="lazy" decoding="async" />
                <?php else : ?>
                    <span class="hw-community__member-avatar hw-community__member-avatar--fallback" aria-hidden="true"><?php echo esc_html(strtoupper(substr($name, 0, 1))); ?></span>
                <?php endif; ?>
                <span class="hw-community__member-meta">
                    <strong class="hw-community__member-name"><?php echo esc_html($name); ?></strong>
                    <?php if ($rep > 0) : ?>
                        <em class="hw-community__member-rep"><?php echo esc_html(sprintf(__('Rep %d', 'default'), $rep)); ?></em>
                    <?php endif; ?>
                </span>
            <?php echo $url !== '' ? '</a>' : '</span>'; ?>
        </li>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_community_render_side_rail')) {
    /**
     * Right rail: capped members + rules (full space pages only).
     *
     * @param array{preview_cap?:int} $opts
     */
    function hw_community_render_side_rail($scope_type, $scope_id, array $opts = []) {
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        $preview_cap = isset($opts['preview_cap']) ? max(4, min(24, (int) $opts['preview_cap'])) : 12;
        $total = hw_community_member_count($scope_type, $scope_id);
        $members = hw_community_list_members($scope_type, $scope_id, $preview_cap, 0);
        $rules = hw_community_rules($scope_type, $scope_id);
        $show_all = $total > count($members);
        ob_start();
        ?>
        <aside class="hw-community__rail" aria-label="<?php echo esc_attr__('Community members and rules', 'default'); ?>">
            <section class="hw-community__rail-card hw-community__members" aria-labelledby="hw-community-members-title">
                <header class="hw-community__rail-head">
                    <h3 id="hw-community-members-title" class="hw-community__rail-title"><?php echo esc_html__('Members', 'default'); ?></h3>
                    <span class="hw-community__rail-count" data-hw-community-member-count><?php echo esc_html(number_format_i18n($total)); ?></span>
                </header>
                <?php if (!$members) : ?>
                    <p class="hw-community__rail-empty"><?php echo esc_html__('No members yet — join to light this hearth.', 'default'); ?></p>
                <?php else : ?>
                    <ul class="hw-community__member-list" data-hw-community-member-preview>
                        <?php foreach ($members as $member) {
                            echo hw_community_render_member_li($member); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        } ?>
                    </ul>
                <?php endif; ?>
                <?php if ($show_all) : ?>
                    <button
                        type="button"
                        class="hw-community__members-all"
                        data-hw-community-members-open
                        aria-haspopup="dialog"
                        aria-controls="hw-community-members-dialog"
                    >
                        <?php echo esc_html(sprintf(
                            /* translators: %s: total member count */
                            __('View all members (%s)', 'default'),
                            number_format_i18n($total)
                        )); ?>
                    </button>
                <?php endif; ?>
            </section>

            <section class="hw-community__rail-card hw-community__rules" aria-labelledby="hw-community-rules-title">
                <header class="hw-community__rail-head">
                    <h3 id="hw-community-rules-title" class="hw-community__rail-title"><?php echo esc_html__('Room rules', 'default'); ?></h3>
                </header>
                <ol class="hw-community__rules-list">
                    <?php foreach ($rules as $rule) : ?>
                        <li><?php echo esc_html($rule); ?></li>
                    <?php endforeach; ?>
                </ol>
            </section>
        </aside>

        <div
            class="hw-community__members-modal"
            id="hw-community-members-dialog"
            data-hw-community-members-modal
            hidden
            aria-hidden="true"
        >
            <div class="hw-community__members-modal__backdrop" data-hw-community-members-close tabindex="-1"></div>
            <div
                class="hw-community__members-modal__panel"
                role="dialog"
                aria-modal="true"
                aria-labelledby="hw-community-members-dialog-title"
            >
                <header class="hw-community__members-modal__head">
                    <h3 id="hw-community-members-dialog-title"><?php echo esc_html__('All members', 'default'); ?></h3>
                    <button type="button" class="hw-community__members-modal__close" data-hw-community-members-close aria-label="<?php echo esc_attr__('Close', 'default'); ?>">×</button>
                </header>
                <div class="hw-community__members-modal__body">
                    <ul class="hw-community__member-list hw-community__member-list--full" data-hw-community-members-full></ul>
                    <p class="hw-community__rail-empty" data-hw-community-members-empty hidden><?php echo esc_html__('No members to show.', 'default'); ?></p>
                    <button type="button" class="hw-community__members-more" data-hw-community-members-more hidden>
                        <?php echo esc_html__('Load more', 'default'); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_community_author_anchor')) {
    /**
     * Linked display name → profile (plain text when user id missing).
     *
     * @param int    $user_id
     * @param string $display_name Optional; resolved from user when empty.
     * @param string $class        Anchor class.
     */
    function hw_community_author_anchor($user_id, $display_name = '', $class = 'hw-community__author-link') {
        $user_id = (int) $user_id;
        $name = trim((string) $display_name);
        if ($name === '' && $user_id > 0) {
            $name = (string) get_the_author_meta('display_name', $user_id);
        }
        if ($name === '') {
            $name = __('Reader', 'default');
        }
        $effect = '';
        $badge = '';
        $avatar = '';
        if ($user_id > 0 && function_exists('hw_cosmetics_author_flair')) {
            $flair = hw_cosmetics_author_flair($user_id);
            $effect = sanitize_html_class((string) ($flair['username_effect'] ?? ''));
            $badge = (string) ($flair['badge_html'] ?? '');
        }
        if ($user_id > 0 && function_exists('hw_cosmetics_flair_avatar_html')) {
            $avatar = hw_cosmetics_flair_avatar_html($user_id, '', [
                'class' => 'hw-flair-avatar hw-community__author-avatar',
                'alt' => $name,
                'size' => 32,
            ]);
        }
        $name_html = esc_html($name);
        if ($effect !== '') {
            $name_html = '<span class="hw-uname--' . $effect . '">' . $name_html . '</span>';
        }
        $name_el = $user_id <= 0
            ? '<span class="' . esc_attr($class) . '">' . $name_html . '</span>'
            : '<a class="' . esc_attr($class) . '" href="' . esc_url(
                function_exists('hw_profile_url_for_user')
                    ? hw_profile_url_for_user($user_id)
                    : get_author_posts_url($user_id)
            ) . '">' . $name_html . '</a>';
        return '<span class="hw-community__author-cluster">' . $avatar . $name_el . $badge . '</span>';
    }
}

if (!function_exists('hw_community_render_reply_node')) {
    function hw_community_render_reply_node(array $reply, $viewer_id, $logged_in) {
        $depth = (int) ($reply['depth'] ?? 0);
        $id = (int) $reply['id'];
        ob_start();
        ?>
        <li class="hw-community__post hw-community__reply" data-reply-id="<?php echo esc_attr((string) $id); ?>" data-depth="<?php echo esc_attr((string) $depth); ?>" style="--hw-reply-depth: <?php echo esc_attr((string) $depth); ?>">
            <?php echo hw_community_render_vote_rail('reply', $id, $reply, $viewer_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <div class="hw-community__post-body">
                <?php if ($depth > 0) : ?>
                    <p class="hw-community__thread-label"><?php echo esc_html__('Replying to a comment', 'default'); ?></p>
                <?php endif; ?>
                <p class="hw-community__author">
                    <strong><?php echo hw_community_author_anchor((int) ($reply['author_user_id'] ?? 0), (string) ($reply['author_name'] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></strong>
                    <?php if (!empty($reply['dedication_label'])) : ?>
                        <span class="hw-community__dedication hw-community__dedication--<?php echo esc_attr(sanitize_html_class((string) ($reply['dedication_tier'] ?? 'new-reader'))); ?>"
                              title="<?php echo esc_attr($reply['dedication_value'] !== null ? sprintf(__('Dedication %d/100', 'default'), (int) $reply['dedication_value']) : (string) $reply['dedication_label']); ?>">
                            <?php echo esc_html((string) $reply['dedication_label']); ?>
                        </span>
                    <?php endif; ?>
                    · <?php echo esc_html(sprintf(__('Rep %d', 'default'), (int) $reply['author_rep'])); ?>
                    · <time><?php echo esc_html($reply['created_at']); ?></time>
                </p>
                <p class="hw-community__copy"><?php echo esc_html($reply['body']); ?></p>
                <?php echo hw_community_render_reactions('reply', $id, $viewer_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php echo hw_community_render_mod_actions(
                    'reply',
                    $id,
                    (string) ($reply['scope_type'] ?? ''),
                    (int) ($reply['scope_id'] ?? 0),
                    $viewer_id,
                    (int) ($reply['author_user_id'] ?? 0),
                    (string) ($reply['status'] ?? 'visible')
                ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php if ($logged_in) : ?>
                    <button type="button" class="hw-community__reply-to" data-hw-community-reply-to="<?php echo esc_attr((string) $id); ?>" data-author="<?php echo esc_attr($reply['author_name']); ?>">
                        <?php echo esc_html__('Reply', 'default'); ?>
                    </button>
                <?php endif; ?>
                <?php if (!empty($reply['status']) && $reply['status'] === 'hidden') : ?>
                    <p class="hw-community__hint"><?php echo esc_html__('Hidden by moderators', 'default'); ?></p>
                <?php endif; ?>
                <?php if (!empty($reply['children'])) : ?>
                    <ul class="hw-community__replies hw-community__replies--nested">
                        <?php foreach ($reply['children'] as $child) {
                            echo hw_community_render_reply_node($child, $viewer_id, $logged_in); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        } ?>
                    </ul>
                <?php endif; ?>
            </div>
        </li>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_community_render_topics_panel')) {
    function hw_community_render_topics_panel($scope_type, $scope_id, array $opts = []) {
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        $compact = !empty($opts['compact']);
        $variant = isset($opts['variant']) ? sanitize_key((string) $opts['variant']) : '';
        $comments_only = !empty($opts['comments_only']) || $scope_type === 'prompt_entry' || $variant === 'prompt_entry';
        $force_topic_id = isset($opts['force_topic_id']) ? absint($opts['force_topic_id']) : 0;
        $is_platform = ($variant === 'platform') || ($scope_type === 'platform' && $scope_id === 0);
        $sort = 'top';
        $filter_roadmap = '';
        if ($is_platform) {
            $scope_type = 'platform';
            $scope_id = 0;
            $sort = isset($_GET['hw_sort']) ? sanitize_key(wp_unslash((string) $_GET['hw_sort'])) : 'top'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
            if (!in_array($sort, ['top', 'new'], true)) {
                $sort = 'top';
            }
            $filter_roadmap = isset($_GET['hw_roadmap']) ? sanitize_key(wp_unslash((string) $_GET['hw_roadmap'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
            if ($filter_roadmap === 'open') {
                $filter_roadmap = 'under_review';
            }
            if ($filter_roadmap !== '' && function_exists('hw_suggestions_roadmap_statuses')
                && !array_key_exists($filter_roadmap, hw_suggestions_roadmap_statuses())) {
                $filter_roadmap = '';
            }
            $filter_tag = '';
            if (isset($_GET['hw_cat'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
                $filter_tag = function_exists('hw_suggestions_sanitize_category')
                    ? hw_suggestions_sanitize_category(wp_unslash((string) $_GET['hw_cat'])) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
                    : '';
            } elseif (isset($_GET['hw_tag'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
                $filter_tag = function_exists('hw_suggestions_sanitize_category')
                    ? hw_suggestions_sanitize_category(wp_unslash((string) $_GET['hw_tag'])) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
                    : '';
            }
            if (!empty($opts['tag']) && function_exists('hw_suggestions_sanitize_category')) {
                $filter_tag = hw_suggestions_sanitize_category((string) $opts['tag']);
            }
            $topics = function_exists('hw_suggestions_list_topics')
                ? hw_suggestions_list_topics($sort, $filter_tag, 40)
                : [];
            $tag_catalog = function_exists('hw_suggestions_category_catalog')
                ? hw_suggestions_category_catalog()
                : [];
            $space_url = function_exists('hw_suggestions_home_url')
                ? hw_suggestions_home_url()
                : home_url('/suggestions/');
            $label = __('Suggestions', 'default');
        } else {
            $filter_tag = isset($_GET['hw_tag']) ? hw_community_sanitize_topic_tag(wp_unslash((string) $_GET['hw_tag'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
            if (!empty($opts['tag'])) {
                $filter_tag = hw_community_sanitize_topic_tag((string) $opts['tag']);
            }
            $topics = hw_community_list_topics($scope_type, $scope_id, $compact ? 8 : 30, $filter_tag);
            $tag_catalog = hw_community_topic_tag_catalog();
            $space_url = hw_community_space_url($scope_type, $scope_id);
            $label = hw_community_scope_label($scope_type, $scope_id);
        }
        $nonce = wp_create_nonce('hw_story_nonce');
        $logged_in = is_user_logged_in();
        $viewer_id = get_current_user_id();
        $topic_id = isset($_GET['hw_topic']) ? absint($_GET['hw_topic']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        if ($comments_only && $force_topic_id > 0) {
            $topic_id = $force_topic_id;
        }
        $pulse = ($compact && $scope_type === 'story')
            ? hw_community_space_pulse($scope_type, $scope_id)
            : null;
        $active = $topic_id > 0 ? hw_community_get_topic($topic_id) : null;
        if ($active && ((string) $active['scope_type'] !== $scope_type || (int) $active['scope_id'] !== $scope_id)) {
            $active = null;
            $topic_id = 0;
        }
        if ($comments_only && !$active && !empty($topics[0]['id'])) {
            $topic_id = (int) $topics[0]['id'];
            $active = hw_community_get_topic($topic_id);
            if ($active && ((string) $active['scope_type'] !== $scope_type || (int) $active['scope_id'] !== $scope_id)) {
                $active = null;
                $topic_id = 0;
            }
        }
        if ($active) {
            $status = (string) ($active['status'] ?? 'visible');
            $is_author = (int) ($active['author_user_id'] ?? 0) === $viewer_id;
            if ($status === 'hidden' && !$is_author && !hw_community_can_moderate($scope_type, $scope_id, $viewer_id)) {
                $active = null;
                $topic_id = 0;
            }
        }

        $banner_url = '';
        $genre_slug = '';
        if ($scope_type === 'genre') {
            $term = get_term($scope_id);
            if ($term && !is_wp_error($term)) {
                $genre_slug = (string) $term->slug;
            }
        }
        if (function_exists('hw_community_asset_url') && !$is_platform && !$comments_only && !$compact) {
            if ($scope_type === 'story' && function_exists('hw_community_story_banner_url')) {
                $banner_url = hw_community_story_banner_url($scope_id);
            } elseif ($genre_slug !== '' && function_exists('hw_community_room_art_for_key')) {
                $banner_url = hw_community_room_art_for_key($genre_slug);
            } else {
                $banner_url = hw_community_asset_url('hw-communities-story-tab-wash.webp')
                    ?: (function_exists('hw_community_room_art_for_key')
                        ? hw_community_room_art_for_key('hearth')
                        : hw_community_asset_url('hw-room-wash-hearth-study.webp'));
            }
        }
        $suggestion_total = ($is_platform && function_exists('hw_suggestions_count_topics'))
            ? hw_suggestions_count_topics($filter_tag)
            : 0;
        $guidebook_url = function_exists('hw_guidebook_home_url')
            ? hw_guidebook_home_url()
            : home_url('/guidebook/');
        $root_classes = 'hw-community hw-community--polished';
        if ($is_platform) {
            $root_classes .= ' hw-suggestions hw-suggestions--page';
        }
        if ($comments_only) {
            $root_classes .= ' hw-community--comments-only';
        }
        if ($compact) {
            $root_classes .= ' hw-community--compact';
        } elseif (!$is_platform && !$comments_only) {
            $root_classes .= ' hw-community--space';
        }
        if ($scope_type === 'story' && !$is_platform && !$compact) {
            /* Full story discussion boards only — compact story tab stays on dark story chrome */
            $root_classes .= ' hw-community--story';
        }
        if ($active) {
            $root_classes .= ' hw-community--thread';
        }
        $hub_url = home_url('/communities/');
        $active_tag = $active ? hw_community_sanitize_topic_tag((string) ($active['tag'] ?? '')) : '';
        if ($is_platform && $active) {
            $active_tag = function_exists('hw_suggestions_sanitize_category')
                ? hw_suggestions_sanitize_category((string) ($active['tag'] ?? ''))
                : $active_tag;
            if ($active_tag === '') {
                $active_tag = 'general';
            }
        }
        $active_tag_label = '';
        if ($active_tag !== '') {
            if ($is_platform && function_exists('hw_suggestions_category_label')) {
                $active_tag_label = hw_suggestions_category_label($active_tag);
            } elseif (isset($tag_catalog[$active_tag])) {
                $active_tag_label = (string) $tag_catalog[$active_tag];
            } else {
                $active_tag_label = $active_tag;
            }
        }

        ob_start();
        ?>
        <div class="<?php echo esc_attr($root_classes); ?>" data-hw-community<?php echo $is_platform ? ' data-hw-suggestions' : ''; ?> data-scope-type="<?php echo esc_attr($scope_type); ?>" data-scope-id="<?php echo esc_attr((string) $scope_id); ?>" data-nonce="<?php echo esc_attr($nonce); ?>" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-logged-in="<?php echo $logged_in ? '1' : '0'; ?>">
            <?php if (!$comments_only) :
            $hero_class = 'hw-community__hero';
            if ($is_platform) {
                $hero_class .= ' hw-community__hero--mast';
            } elseif ($compact) {
                $hero_class .= ' hw-community__hero--quiet hw-community__intro';
            } elseif ($scope_type === 'story') {
                /* Ivory editorial header — matches modern Communities / Suggestions, not dark cinema bleed */
                $hero_class .= ' hw-community__hero--editorial';
            } else {
                $hero_class .= ' hw-community__hero--cinema';
            }
            if ($banner_url !== '') {
                $hero_class .= ' has-media';
            }
            ?>
            <header class="<?php echo esc_attr($hero_class); ?>">
                <?php if ($banner_url !== '') : ?>
                    <img class="hw-community__hero-media" src="<?php echo esc_url($banner_url); ?>" alt="" decoding="async" fetchpriority="high" />
                    <div class="hw-community__hero-veil" aria-hidden="true"></div>
                    <div class="hw-community__hero-grain" aria-hidden="true"></div>
                <?php elseif ($compact) : ?>
                    <div class="hw-community__intro-glow" aria-hidden="true"></div>
                <?php else : ?>
                    <div class="hw-community__hero-veil" aria-hidden="true"></div>
                    <div class="hw-community__hero-grain" aria-hidden="true"></div>
                <?php endif; ?>
                <div class="hw-community__hero-copy">
                    <?php if ($active) : ?>
                        <nav class="hw-community__crumb" aria-label="<?php echo esc_attr__('Breadcrumb', 'default'); ?>">
                            <?php if ($is_platform) : ?>
                                <a href="<?php echo esc_url(home_url('/')); ?>"><?php echo esc_html__('Home', 'default'); ?></a>
                                <span aria-hidden="true">/</span>
                                <a href="<?php echo esc_url($space_url); ?>"><?php echo esc_html__('Suggestions', 'default'); ?></a>
                            <?php else : ?>
                                <a href="<?php echo esc_url($hub_url); ?>"><?php echo esc_html__('Communities', 'default'); ?></a>
                                <span aria-hidden="true">/</span>
                                <a href="<?php echo esc_url($space_url); ?>"><?php echo esc_html($label); ?></a>
                            <?php endif; ?>
                            <span aria-hidden="true">/</span>
                            <span><?php echo esc_html((string) $active['title']); ?></span>
                        </nav>
                        <h2 class="hw-community__title"><?php echo esc_html((string) $active['title']); ?></h2>
                        <p class="hw-community__lede hw-community__lede--meta">
                            <?php
                            $op_uid_hero = (int) ($active['author_user_id'] ?? 0);
                            $op_name_hero = $op_uid_hero > 0
                                ? (string) get_the_author_meta('display_name', $op_uid_hero)
                                : __('Reader', 'default');
                            printf(
                                /* translators: 1: author name link HTML, 2: reply count label */
                                __('Started by %1$s · %2$s', 'default'),
                                hw_community_author_anchor($op_uid_hero, $op_name_hero), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                esc_html(sprintf(_n('%d reply', '%d replies', (int) ($active['reply_count'] ?? 0), 'default'), (int) ($active['reply_count'] ?? 0)))
                            );
                            if ($active_tag_label !== '') {
                                echo ' · ';
                                if ($is_platform) {
                                    echo '<span class="hw-suggestions__cat-label hw-suggestions__cat-label--' . esc_attr(sanitize_html_class($active_tag)) . '">' . esc_html($active_tag_label) . '</span>';
                                } else {
                                    echo '<span class="hw-community__tag">' . esc_html($active_tag_label) . '</span>';
                                }
                            }
                            ?>
                        </p>
                    <?php else : ?>
                        <?php if ($is_platform) : ?>
                            <div class="hw-suggestions__hero-head">
                                <div class="hw-suggestions__hero-text">
                                <h2 class="hw-community__title"><?php echo esc_html__('Tell us what\'s not working.', 'default'); ?></h2>
                                <p class="hw-community__lede"><?php echo esc_html__('Every suggestion here goes to the team that ships it. Upvote what you\'d want fixed first — the ranking is what we build from next.', 'default'); ?></p>
                            </div>
                            <span class="hw-suggestions__hero-bug" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96" width="96" height="96" fill="none" focusable="false">
                                    <ellipse cx="48" cy="52" rx="16" ry="22" stroke="currentColor" stroke-width="2.9" fill="rgba(184,92,58,0.08)"/>
                                    <ellipse cx="48" cy="28" rx="11" ry="10" stroke="currentColor" stroke-width="2.9" fill="rgba(184,92,58,0.12)"/>
                                    <path d="M37 24c-6-8-14-10-18-9M59 24c6-8 14-10 18-9" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/>
                                    <circle cx="43.5" cy="26.5" r="1.85" fill="currentColor"/>
                                    <circle cx="52.5" cy="26.5" r="1.85" fill="currentColor"/>
                                    <path d="M32 44c-10-2-16 4-18 10M64 44c10-2 16 4 18 10M31 58c-11 1-16 8-16 14M65 58c11 1 16 8 16 14M34 72c-8 6-10 12-9 16M62 72c8 6 10 12 9 16" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/>
                                    <path d="M48 38v28M40 46h16M39 56h18M41 66h14" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" opacity="0.75"/>
                                    <path d="M34 48c-3-8 0-16 6-20M62 48c3-8 0-16-6-20" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" opacity="0.6"/>
                                </svg>
                            </span>
                        </div>

                        <?php else : ?>
                        <p class="hw-community__kicker"><?php
                            if ($compact) {
                                echo esc_html__('Community', 'default');
                            } else {
                                echo esc_html__('Story discussion board', 'default');
                            }
                        ?></p>
                        <h2 class="hw-community__title"><?php echo esc_html($label); ?></h2>
                        <p class="hw-community__lede"><?php
                        if ($compact) {
                            echo esc_html__('Theories, favorites, and long-form talk for this story. Chapter chat stays on each chapter.', 'default');
                        } else {
                            echo esc_html__('Topic threads for this story. Shared Communities rooms (posts & members) live on the Communities hub.', 'default');
                        }
                        ?></p>
                        <?php endif; ?>
                        <?php
                        $react_hub = home_url('/communities/');
                        $react_room = '';
                        if (
                            !$compact
                            && $scope_type === 'story'
                            && $scope_id > 0
                            && function_exists('hw_communities_react_enabled')
                            && hw_communities_react_enabled()
                        ) {
                            if (function_exists('kchw_hw_load_social_v2')) {
                                kchw_hw_load_social_v2();
                            }
                            if (function_exists('hw_social_story_community_id') && function_exists('hw_social_community_get')) {
                                $linked_cid = hw_social_story_community_id($scope_id);
                                if ($linked_cid > 0) {
                                    $linked_row = hw_social_community_get($linked_cid);
                                    if ($linked_row && function_exists('hw_social_community_dto')) {
                                        $linked_dto = hw_social_community_dto($linked_row, get_current_user_id());
                                        $react_room = (string) ($linked_dto['url'] ?? '');
                                    }
                                }
                            }
                        }
                        ?>
                        <?php if ($compact) : ?>
                            <p class="hw-community__links">
                                <a class="hw-community__cta-primary" href="<?php echo esc_url($space_url); ?>"><?php echo esc_html__('Open full story discussion', 'default'); ?></a>
                                <a class="hw-community__cta-ghost" href="<?php echo esc_url($react_hub); ?>"><?php echo esc_html__('Communities hub', 'default'); ?></a>
                            </p>
                        <?php elseif (!$is_platform) : ?>
                            <p class="hw-community__links">
                                <?php if ($react_room !== '') : ?>
                                    <a class="hw-community__cta-primary" href="<?php echo esc_url($react_room); ?>"><?php echo esc_html__('Open Communities room', 'default'); ?></a>
                                <?php else : ?>
                                    <a class="hw-community__cta-primary" href="<?php echo esc_url($react_hub); ?>"><?php echo esc_html__('Open Communities', 'default'); ?></a>
                                <?php endif; ?>
                                <a class="hw-community__cta-ghost" href="<?php echo esc_url($react_hub); ?>"><?php echo esc_html__('← Communities hub', 'default'); ?></a>
                            </p>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </header>
            <?php endif; ?>

            <?php if (!$compact) : ?>
            <div class="hw-community__body">
            <?php endif; ?>

            <div class="hw-community__stage">
            <?php if ($compact && is_array($pulse)) :
                $hot = is_array($pulse['hot'] ?? null) ? $pulse['hot'] : null;
                ?>
                <ul class="hw-community__pulse" aria-label="<?php echo esc_attr__('Community pulse', 'default'); ?>">
                    <li class="hw-community__pulse-chip">
                        <strong><?php echo esc_html(number_format_i18n((int) ($pulse['topics_week'] ?? 0))); ?></strong>
                        <span><?php echo esc_html__('Topics this week', 'default'); ?></span>
                    </li>
                    <li class="hw-community__pulse-chip">
                        <strong><?php echo esc_html(number_format_i18n((int) ($pulse['replies_week'] ?? 0))); ?></strong>
                        <span><?php echo esc_html__('Replies this week', 'default'); ?></span>
                    </li>
                    <?php if ($hot) : ?>
                        <li class="hw-community__pulse-chip hw-community__pulse-hot">
                            <strong><?php echo esc_html__('Hot topic', 'default'); ?></strong>
                            <a href="<?php echo esc_url((string) $hot['url']); ?>"><?php echo esc_html((string) $hot['title']); ?></a>
                            <span><?php echo esc_html(sprintf(_n('%d reply', '%d replies', (int) $hot['reply_count'], 'default'), (int) $hot['reply_count'])); ?></span>
                        </li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>

            <?php if ($logged_in && !$active && !$is_platform && !$comments_only) : ?>
                <div class="hw-community__trustbar">
                    <a class="hw-community__trust-link" href="<?php echo esc_url(home_url('/profile/')); ?>"><?php echo esc_html__('Community Trust', 'default'); ?></a>
                    <p class="hw-community__rep"><?php echo esc_html(sprintf(
                        /* translators: 1: reputation in this community, 2: profile total */
                        __('Reputation here: %1$d · Profile total: %2$d', 'default'),
                        hw_community_user_rep($viewer_id, $scope_type, $scope_id),
                        hw_community_user_rep_total($viewer_id)
                    )); ?></p>
                </div>
            <?php endif; ?>

            <?php if ($active) :
                $author_id = (int) ($active['author_user_id'] ?? 0);
                $reply_tree = hw_community_build_reply_tree(hw_community_list_replies($topic_id));
                ?>
                <article class="hw-community__topic-view">
                    <?php if (!$comments_only) : ?>
                    <div class="hw-community__post hw-community__post--op">
                        <?php echo hw_community_render_vote_rail('topic', $topic_id, $active, $viewer_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <div class="hw-community__post-body">
                            <p class="hw-community__thread-label"><?php echo esc_html__('Original post', 'default'); ?></p>
                            <?php if ($active_tag_label !== '') : ?>
                                <?php if ($is_platform) : ?>
                                    <p class="hw-suggestions__cat-label hw-suggestions__cat-label--<?php echo esc_attr(sanitize_html_class($active_tag)); ?>"><?php echo esc_html($active_tag_label); ?></p>
                                <?php else : ?>
                                    <p class="hw-community__tag"><?php echo esc_html($active_tag_label); ?></p>
                                <?php endif; ?>
                            <?php endif; ?>
                            <p class="hw-community__author">
                                <?php
                                $op_name = $author_id > 0 ? (string) get_the_author_meta('display_name', $author_id) : __('Reader', 'default');
                                echo '<strong>' . hw_community_author_anchor($author_id, $op_name) . '</strong>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                if ($scope_type === 'story' && $scope_id > 0 && $author_id > 0 && function_exists('hw_chapter_discussion_reader_fan_profile')) {
                                    $op_ded = hw_chapter_discussion_reader_fan_profile($scope_id, $author_id, 'user_' . $author_id);
                                    if (!empty($op_ded['label'])) {
                                        printf(
                                            ' <span class="hw-community__dedication hw-community__dedication--%1$s" title="%2$s">%3$s</span>',
                                            esc_attr(sanitize_html_class((string) ($op_ded['tier'] ?? 'new-reader'))),
                                            esc_attr($op_ded['value'] !== null ? sprintf(__('Dedication %d/100', 'default'), (int) $op_ded['value']) : (string) $op_ded['label']),
                                            esc_html((string) $op_ded['label'])
                                        );
                                    }
                                }
                                ?>
                                · <?php echo esc_html(sprintf(__('Rep %d', 'default'), hw_community_user_rep($author_id, $scope_type, $scope_id))); ?>
                                · <time><?php echo esc_html((string) $active['created_at']); ?></time>
                            </p>
                            <?php if (!empty($active['status']) && $active['status'] === 'hidden') : ?>
                                <p class="hw-community__hint"><?php echo esc_html__('Hidden by moderators', 'default'); ?></p>
                            <?php endif; ?>
                            <p class="hw-community__copy"><?php echo esc_html((string) $active['body']); ?></p>
                            <?php echo hw_community_render_reactions('topic', $topic_id, $viewer_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <?php echo hw_community_render_mod_actions('topic', $topic_id, $scope_type, $scope_id, $viewer_id, (int) ($active['author_user_id'] ?? 0), (string) ($active['status'] ?? 'visible')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="hw-community__replies-block">
                        <h3 class="hw-community__section-title"><?php echo $comments_only ? esc_html__('Comments', 'default') : esc_html__('Replies', 'default'); ?></h3>
                        <ul class="hw-community__replies">
                            <?php
                            if (!$reply_tree) {
                                $empty_msg = $comments_only
                                    ? __('No comments yet — be the first to leave one.', 'default')
                                    : __('No replies yet — start the conversation.', 'default');
                                echo '<li class="hw-community__replies-empty"><p class="hw-community__hint">' . esc_html($empty_msg) . '</p></li>';
                            }
                            foreach ($reply_tree as $node) {
                                echo hw_community_render_reply_node($node, $viewer_id, $logged_in); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            }
                            ?>
                        </ul>
                    </div>
                    <?php if ($logged_in) : ?>
                        <form class="hw-community__reply-form hw-community__composer hw-community__composer--reply" data-hw-community-reply>
                            <p class="hw-community__reply-target" data-hw-community-reply-target hidden></p>
                            <label class="hw-community__composer-label"><?php echo $comments_only ? esc_html__('Write a comment', 'default') : esc_html__('Write a reply', 'default'); ?>
                                <textarea name="body" rows="3" required maxlength="4000" placeholder="<?php echo esc_attr__('Share your thoughts…', 'default'); ?>"></textarea>
                            </label>
                            <input type="hidden" name="topic_id" value="<?php echo esc_attr((string) $topic_id); ?>" />
                            <input type="hidden" name="parent_reply_id" value="0" data-hw-community-parent-reply />
                            <div class="hw-community__reply-actions">
                                <button type="submit"><?php echo $comments_only ? esc_html__('Post comment', 'default') : esc_html__('Post reply', 'default'); ?></button>
                                <button type="button" class="hw-community__reply-cancel" data-hw-community-reply-cancel hidden><?php echo esc_html__('Cancel', 'default'); ?></button>
                            </div>
                        </form>
                    <?php else : ?>
                        <p class="hw-community__hint"><?php echo $comments_only ? esc_html__('Log in to comment, upvote, or react.', 'default') : esc_html__('Log in to reply, upvote, or react.', 'default'); ?></p>
                    <?php endif; ?>
                    <?php if (!$comments_only) : ?>
                    <p class="hw-community__links"><a class="hw-community__back" href="<?php echo esc_url(remove_query_arg('hw_topic')); ?>"><?php echo $is_platform ? esc_html__('← All suggestions', 'default') : esc_html__('← Back to topics', 'default'); ?></a></p>
                    <?php endif; ?>
                </article>
            <?php elseif ($comments_only) : ?>
                <div class="hw-community__empty-state">
                    <p class="hw-community__empty"><?php echo esc_html__('Comments are unavailable for this entry right now.', 'default'); ?></p>
                </div>
            <?php else : ?>
                <?php if ($is_platform) : ?>
                    <?php
                    $sort_base = remove_query_arg(['hw_topic', 'hw_cat', 'hw_tag', 'hw_roadmap'], $space_url);
                    $board_base = add_query_arg('hw_sort', $sort, $sort_base);
                    $roadmap_statuses = function_exists('hw_suggestions_roadmap_statuses') ? hw_suggestions_roadmap_statuses() : [];
                    $composer_default_tag = $filter_tag !== '' ? $filter_tag : 'bug';
                    if (!isset($tag_catalog[$composer_default_tag])) {
                        $composer_default_tag = 'bug';
                    }
                    ?>
                    <?php if ($logged_in) : ?>
                        <form class="hw-community__new-topic hw-community__composer hw-community__composer--new hw-suggestions__composer" data-hw-community-topic data-hw-suggestions-composer>
                            <label class="hw-suggestions__sr-only" for="hw-suggestions-title"><?php echo esc_html__('Title', 'default'); ?></label>
                            <input id="hw-suggestions-title" class="hw-suggestions__title-input" type="text" name="title" maxlength="120" placeholder="<?php echo esc_attr__('Short title (optional — we\'ll use your first line if blank)', 'default'); ?>" />
                            <label class="hw-suggestions__sr-only" for="hw-suggestions-body"><?php echo esc_html__('Suggestion', 'default'); ?></label>
                            <textarea id="hw-suggestions-body" name="body" rows="4" required maxlength="4000" placeholder="<?php echo esc_attr__('What should change about Hearthwrite? Be specific — “chapter reader loses my scroll position on refresh” is more useful than “reader is buggy.”', 'default'); ?>"></textarea>
                            <div class="hw-suggestions__composer-foot">
                                <div class="hw-suggestions__cat-pills" role="group" aria-label="<?php echo esc_attr__('Category', 'default'); ?>">
                                    <?php foreach ($tag_catalog as $tag_slug => $tag_label) : ?>
                                        <button type="button" class="hw-suggestions__cat-pill<?php echo $composer_default_tag === $tag_slug ? ' is-active' : ''; ?>" data-hw-suggestions-cat="<?php echo esc_attr($tag_slug); ?>" aria-pressed="<?php echo $composer_default_tag === $tag_slug ? 'true' : 'false'; ?>">
                                            <?php echo esc_html($tag_label); ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                                <input type="hidden" name="tag" value="<?php echo esc_attr($composer_default_tag); ?>" data-hw-suggestions-tag />
                                <button type="submit" class="hw-suggestions__submit"><?php echo esc_html__('Submit suggestion', 'default'); ?></button>
                            </div>
                        </form>
                    <?php else : ?>
                        <p class="hw-community__hint hw-suggestions__login-hint"><?php echo esc_html__('Log in to post a suggestion or vote.', 'default'); ?></p>
                    <?php endif; ?>

                    <div class="hw-community__list-wrap hw-suggestions__board" data-hw-suggestions-board>
                        <div class="hw-community__list-toolbar hw-suggestions__toolbar">
                            <nav class="hw-suggestions__status-tabs" aria-label="<?php echo esc_attr__('Roadmap status', 'default'); ?>">
                                <button type="button" class="hw-suggestions__status-tab<?php echo $filter_roadmap === '' ? ' is-active' : ''; ?>" data-hw-suggestions-filter="" aria-pressed="<?php echo $filter_roadmap === '' ? 'true' : 'false'; ?>"><?php echo esc_html__('All', 'default'); ?></button>
                                <?php foreach ($roadmap_statuses as $rs_slug => $rs_label) : ?>
                                    <button type="button" class="hw-suggestions__status-tab<?php echo $filter_roadmap === $rs_slug ? ' is-active' : ''; ?>" data-hw-suggestions-filter="<?php echo esc_attr($rs_slug); ?>" aria-pressed="<?php echo $filter_roadmap === $rs_slug ? 'true' : 'false'; ?>"><?php echo esc_html($rs_label); ?></button>
                                <?php endforeach; ?>
                            </nav>
                            <div class="hw-nav-search hw-nav-search--embedded hw-suggestions__search is-open" role="search" data-hw-suggestions-search-wrap>
                                <div class="hw-nav-search__shell">
                                    <button
                                        type="button"
                                        class="hw-nav-search__button"
                                        data-hw-suggestions-search-focus
                                        aria-label="<?php echo esc_attr__('Search suggestions', 'default'); ?>"
                                    >
                                        <?php echo function_exists('hw_global_nav_icon')
                                            ? hw_global_nav_icon('search', 'hw-global-nav__icon')
                                            : (function_exists('hw_icon') ? hw_icon('search', 'hw-global-nav__icon') : ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    </button>
                                    <label class="screen-reader-text" for="hw-suggestions-board-search"><?php echo esc_html__('Search suggestions', 'default'); ?></label>
                                    <input
                                        id="hw-suggestions-board-search"
                                        type="search"
                                        class="hw-nav-search__input"
                                        data-hw-suggestions-search
                                        placeholder="<?php echo esc_attr__('Search suggestions…', 'default'); ?>"
                                        autocomplete="off"
                                        autocapitalize="off"
                                        spellcheck="false"
                                    />
                                    <button
                                        type="button"
                                        class="hw-nav-search__clear"
                                        data-hw-suggestions-search-clear
                                        hidden
                                        aria-label="<?php echo esc_attr__('Clear search', 'default'); ?>"
                                    >
                                        <?php echo function_exists('hw_global_nav_icon')
                                            ? hw_global_nav_icon('close', 'hw-global-nav__icon')
                                            : (function_exists('hw_icon') ? hw_icon('close', 'hw-global-nav__icon') : ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    </button>
                                </div>
                            </div>
                            <label class="hw-suggestions__sort">
                                <span class="hw-suggestions__sr-only"><?php echo esc_html__('Sort', 'default'); ?></span>
                                <select data-hw-suggestions-sort aria-label="<?php echo esc_attr__('Sort suggestions', 'default'); ?>">
                                    <option value="top"<?php selected($sort, 'top'); ?>><?php echo esc_html__('Sort: Most votes', 'default'); ?></option>
                                    <option value="new"<?php selected($sort, 'new'); ?>><?php echo esc_html__('Sort: Newest', 'default'); ?></option>
                                </select>
                            </label>
                        </div>

                        <?php if (!$topics) : ?>
                            <div class="hw-community__empty-state">
                                <p class="hw-community__empty"><?php echo esc_html($filter_tag !== ''
                                    ? __('No suggestions in this category yet.', 'default')
                                    : __('No suggestions yet — be the first to share feedback.', 'default')); ?></p>
                                <?php if ($logged_in) : ?>
                                    <button type="button" class="hw-suggestions__empty-cta" data-hw-suggestions-focus-composer><?php esc_html_e('Write the first suggestion', 'default'); ?></button>
                                <?php endif; ?>
                            </div>
                        <?php else : ?>
                            <div class="hw-suggestions__filter-empty" data-hw-suggestions-filter-empty hidden>
                                <p class="hw-community__empty"><?php echo esc_html__('No suggestions match these filters.', 'default'); ?></p>
                            </div>
                            <ul class="hw-community__topics hw-suggestions__list" data-hw-suggestions-list>
                                <?php foreach ($topics as $topic_index => $topic) :
                                    $url = add_query_arg('hw_topic', $topic['id'], $space_url);
                                    $preview = wp_html_excerpt(wp_strip_all_tags((string) ($topic['body'] ?? '')), 180, '…');
                                    $topic_score = (int) ($topic['score'] ?? 0);
                                    $topic_tag = (string) ($topic['tag'] ?? '');
                                    $roadmap_status = (string) ($topic['roadmap_status'] ?? 'under_review');
                                    $roadmap_label = (string) ($topic['roadmap_label'] ?? '');
                                    $created_rel = (string) ($topic['created_relative'] ?? '');
                                    $created_ts = !empty($topic['created_at']) ? (int) strtotime((string) $topic['created_at']) : 0;
                                    $search_blob = strtolower(trim(implode(' ', array_filter([
                                        (string) ($topic['title'] ?? ''),
                                        $preview,
                                        (string) ($topic['author_name'] ?? ''),
                                        (string) ($topic['tag_label'] ?? ''),
                                        $topic_tag,
                                        $roadmap_label,
                                    ]))));
                                    ?>
                                    <li
                                        class="hw-community__topic-row hw-suggestions__card<?php echo $topic_score >= 5 ? ' is-rising' : ''; ?>"
                                        style="--hw-sug-i:<?php echo esc_attr((string) (int) $topic_index); ?>"
                                        data-sug-cat="<?php echo esc_attr($topic_tag); ?>"
                                        data-roadmap="<?php echo esc_attr($roadmap_status); ?>"
                                        data-score="<?php echo esc_attr((string) $topic_score); ?>"
                                        data-created="<?php echo esc_attr((string) $created_ts); ?>"
                                        data-search="<?php echo esc_attr($search_blob); ?>"
                                    >
                                        <?php echo hw_community_render_vote_rail('topic', (int) $topic['id'], $topic, $viewer_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        <div class="hw-community__topic-main hw-suggestions__card-main">
                                            <a class="hw-community__topic-title" href="<?php echo esc_url($url); ?>"><strong><?php echo esc_html($topic['title']); ?></strong></a>
                                            <?php if ($preview !== '') : ?>
                                                <p class="hw-community__topic-preview"><?php echo esc_html($preview); ?></p>
                                            <?php endif; ?>
                                            <span class="hw-community__topic-meta hw-suggestions__card-meta">
                                                <span class="hw-suggestions__submitter">
                                                    <span class="hw-suggestions__submitter-label"><?php echo esc_html__('Submitted by', 'default'); ?></span>
                                                    <?php echo hw_community_author_anchor((int) ($topic['author_user_id'] ?? 0), (string) ($topic['author_name'] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                </span>
                                                <?php if ($created_rel !== '') : ?>
                                                    <span><?php echo esc_html($created_rel); ?></span>
                                                <?php endif; ?>
                                                <span class="hw-suggestions__comments" title="<?php echo esc_attr__('Discussion', 'default'); ?>">
                                                    <?php echo function_exists('hw_icon') ? hw_icon('comment', 'hw-suggestions__comments-icon') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                    <span class="hw-suggestions__comments-count"><?php echo esc_html((string) (int) $topic['reply_count']); ?></span>
                                                </span>
                                                <?php if (!empty($topic['tag_label'])) : ?>
                                                    <span class="hw-suggestions__cat-label hw-suggestions__cat-label--<?php echo esc_attr(sanitize_html_class((string) ($topic['tag'] ?? ''))); ?>"><?php echo esc_html($topic['tag_label']); ?></span>
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                        <div class="hw-suggestions__card-aside">
                                            <?php if ($roadmap_label !== '') : ?>
                                                <span class="hw-suggestions__status hw-suggestions__status--<?php echo esc_attr(sanitize_html_class($roadmap_status)); ?>"><?php echo esc_html($roadmap_label); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                <?php else : ?>
                <?php if ($logged_in) : ?>
                    <form class="hw-community__new-topic hw-community__composer hw-community__composer--new" data-hw-community-topic>
                        <h3 class="hw-community__form-title"><?php echo esc_html__('Start a topic', 'default'); ?></h3>
                        <label><?php echo esc_html__('Title', 'default'); ?>
                            <input type="text" name="title" required maxlength="120" />
                        </label>
                        <label><?php echo esc_html__('Tag', 'default'); ?>
                            <select name="tag">
                                <?php foreach ($tag_catalog as $tag_slug => $tag_label) : ?>
                                    <option value="<?php echo esc_attr($tag_slug); ?>"<?php selected($filter_tag !== '' ? $filter_tag : 'discussion', $tag_slug); ?>><?php echo esc_html($tag_label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label><?php echo esc_html__('Opening post', 'default'); ?>
                            <textarea class="hw-autogrow" name="body" rows="5" required maxlength="4000"></textarea>
                        </label>
                        <button type="submit"><?php echo esc_html__('Create topic', 'default'); ?></button>
                    </form>
                <?php else : ?>
                    <p class="hw-community__hint"><?php echo esc_html__('Log in to start a topic.', 'default'); ?></p>
                <?php endif; ?>

                <div class="hw-community__list-wrap">
                    <div class="hw-community__list-toolbar">
                        <h3 class="hw-community__section-title"><?php echo esc_html__('Topics', 'default'); ?></h3>
                        <nav class="hw-community__tag-filters" aria-label="<?php echo esc_attr__('Topic tags', 'default'); ?>">
                            <?php
                            $all_url = remove_query_arg('hw_tag', $space_url);
                            ?>
                            <a class="hw-community__tag-chip<?php echo $filter_tag === '' ? ' is-active' : ''; ?>" href="<?php echo esc_url($all_url); ?>"><?php echo esc_html__('All', 'default'); ?></a>
                            <?php foreach ($tag_catalog as $tag_slug => $tag_label) :
                                $chip_url = add_query_arg('hw_tag', $tag_slug, $space_url);
                                ?>
                                <a class="hw-community__tag-chip<?php echo $filter_tag === $tag_slug ? ' is-active' : ''; ?>" href="<?php echo esc_url($chip_url); ?>"><?php echo esc_html($tag_label); ?></a>
                            <?php endforeach; ?>
                        </nav>
                    </div>
                    <?php if (!$topics) : ?>
                        <div class="hw-community__empty-state">
                            <p class="hw-community__empty-kicker"><?php echo esc_html__('This hearth is quiet', 'default'); ?></p>
                            <p class="hw-community__empty"><?php echo esc_html($filter_tag !== ''
                                ? __('No topics with this tag yet.', 'default')
                                : ($compact
                                    ? __('Start the first topic — theories, favorites, and long-form talk belong here.', 'default')
                                    : __('No topics yet — start the first Community topic for this hearth.', 'default'))); ?></p>
                        </div>
                    <?php else : ?>
                        <ul class="hw-community__topics">
                            <?php foreach ($topics as $topic_index => $topic) :
                                $url = add_query_arg('hw_topic', $topic['id'], $space_url);
                                $preview = wp_html_excerpt(wp_strip_all_tags((string) ($topic['body'] ?? '')), 140, '…');
                                $is_hot = $compact && is_array($pulse) && !empty($pulse['hot']['id']) && (int) $pulse['hot']['id'] === (int) $topic['id'];
                                ?>
                                <li class="hw-community__topic-row<?php echo $is_hot ? ' is-hot' : ''; ?>">
                                    <?php echo hw_community_render_vote_rail('topic', (int) $topic['id'], $topic, $viewer_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <div class="hw-community__topic-main">
                                        <a class="hw-community__topic-title" href="<?php echo esc_url($url); ?>"><strong><?php echo esc_html($topic['title']); ?></strong></a>
                                        <?php if ($preview !== '') : ?>
                                            <p class="hw-community__topic-preview"><?php echo esc_html($preview); ?></p>
                                        <?php endif; ?>
                                        <span class="hw-community__topic-meta">
                                            <?php if (!empty($topic['tag_label'])) : ?>
                                                <span class="hw-community__tag"><?php echo esc_html($topic['tag_label']); ?></span>
                                            <?php endif; ?>
                                            <span><?php echo esc_html(sprintf(_n('%d reply', '%d replies', $topic['reply_count'], 'default'), $topic['reply_count'])); ?></span>
                                            <span><?php echo hw_community_author_anchor((int) ($topic['author_user_id'] ?? 0), (string) ($topic['author_name'] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                            <?php if (!empty($topic['dedication_label'])) : ?>
                                                <span class="hw-community__dedication hw-community__dedication--<?php echo esc_attr(sanitize_html_class((string) ($topic['dedication_tier'] ?? 'new-reader'))); ?>"
                                                      title="<?php echo esc_attr($topic['dedication_value'] !== null ? sprintf(__('Dedication %d/100', 'default'), (int) $topic['dedication_value']) : (string) $topic['dedication_label']); ?>">
                                                    <?php echo esc_html((string) $topic['dedication_label']); ?>
                                                </span>
                                            <?php endif; ?>
                                            <span><?php echo esc_html(sprintf(__('Rep %d', 'default'), (int) $topic['author_rep'])); ?></span>
                                        </span>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
            </div><!-- .hw-community__stage -->
            <?php if (!$compact && !$is_platform && !$comments_only) : ?>
                <?php echo hw_community_render_side_rail($scope_type, $scope_id, ['preview_cap' => 12]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div><!-- .hw-community__body -->
            <?php elseif (!$compact && ($is_platform || $comments_only)) : ?>
            </div><!-- .hw-community__body -->
            <?php endif; ?>
        </div>
        <script>
        (function () {
          var root = document.querySelector('[data-hw-community][data-scope-type="<?php echo esc_js($scope_type); ?>"][data-scope-id="<?php echo esc_js((string) $scope_id); ?>"]');
          if (!root || root.getAttribute('data-bound') === '1') return;
          root.setAttribute('data-bound', '1');
          var ajax = root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php';
          var nonce = root.getAttribute('data-nonce') || '';
          var loggedIn = root.getAttribute('data-logged-in') === '1';
          var membersModal = root.querySelector('[data-hw-community-members-modal]');
          var membersFull = root.querySelector('[data-hw-community-members-full]');
          var membersMore = root.querySelector('[data-hw-community-members-more]');
          var membersEmpty = root.querySelector('[data-hw-community-members-empty]');
          var membersOffset = 0;
          var membersPageSize = 40;
          var membersLoading = false;
          function post(action, fields) {
            var fd = new FormData();
            fd.append('action', action);
            fd.append('nonce', nonce);
            fd.append('scope_type', root.getAttribute('data-scope-type') || '');
            fd.append('scope_id', root.getAttribute('data-scope-id') || '0');
            Object.keys(fields || {}).forEach(function (k) { fd.append(k, fields[k]); });
            return fetch(ajax, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); });
          }
          function memberLi(m) {
            var name = (m && m.display_name) ? String(m.display_name) : 'Reader';
            var url = (m && m.profile_url) ? String(m.profile_url) : '';
            var avatar = (m && m.avatar) ? String(m.avatar) : '';
            var rep = m && parseInt(m.rep, 10) > 0 ? parseInt(m.rep, 10) : 0;
            var open = url
              ? '<a class="hw-community__member-link" href="' + url.replace(/"/g, '&quot;') + '">'
              : '<span class="hw-community__member-link">';
            var close = url ? '</a>' : '</span>';
            var av = avatar
              ? '<img class="hw-community__member-avatar" src="' + avatar.replace(/"/g, '&quot;') + '" alt="" width="32" height="32" loading="lazy" decoding="async" />'
              : '<span class="hw-community__member-avatar hw-community__member-avatar--fallback" aria-hidden="true">' + name.charAt(0).toUpperCase() + '</span>';
            var meta = '<span class="hw-community__member-meta"><strong class="hw-community__member-name"></strong>'
              + (rep > 0 ? '<em class="hw-community__member-rep">Rep ' + rep + '</em>' : '')
              + '</span>';
            var li = document.createElement('li');
            li.className = 'hw-community__member';
            li.innerHTML = open + av + meta + close;
            var strong = li.querySelector('.hw-community__member-name');
            if (strong) strong.textContent = name;
            return li;
          }
          function openMembersModal() {
            if (!membersModal || !membersFull) return;
            membersModal.hidden = false;
            membersModal.setAttribute('aria-hidden', 'false');
            document.documentElement.classList.add('hw-community-members-open');
            membersOffset = 0;
            membersFull.innerHTML = '';
            if (membersEmpty) membersEmpty.hidden = true;
            if (membersMore) membersMore.hidden = true;
            loadMembersPage(true);
          }
          function closeMembersModal() {
            if (!membersModal) return;
            membersModal.hidden = true;
            membersModal.setAttribute('aria-hidden', 'true');
            document.documentElement.classList.remove('hw-community-members-open');
          }
          function loadMembersPage(reset) {
            if (!membersFull || membersLoading) return;
            membersLoading = true;
            if (membersMore) membersMore.disabled = true;
            post('hw_community_list_members', {
              limit: String(membersPageSize),
              offset: String(reset ? 0 : membersOffset)
            }).then(function (res) {
              membersLoading = false;
              if (membersMore) membersMore.disabled = false;
              if (!res || !res.success || !res.data) return;
              var list = Array.isArray(res.data.members) ? res.data.members : [];
              if (reset) membersFull.innerHTML = '';
              list.forEach(function (m) { membersFull.appendChild(memberLi(m)); });
              membersOffset = (reset ? 0 : membersOffset) + list.length;
              var total = parseInt(res.data.total, 10) || 0;
              var hasMore = !!res.data.has_more;
              if (membersEmpty) membersEmpty.hidden = membersFull.children.length > 0;
              if (membersMore) membersMore.hidden = !hasMore;
              var countEl = root.querySelector('[data-hw-community-member-count]');
              if (countEl && total >= 0) countEl.textContent = String(total);
            }).catch(function () {
              membersLoading = false;
              if (membersMore) membersMore.disabled = false;
            });
          }
          function needLogin() {
            if (loggedIn) return false;
            alert('Log in to vote or react.');
            return true;
          }
          function paintReactions(box, reactions) {
            if (!box || !Array.isArray(reactions)) return;
            var map = {};
            reactions.forEach(function (r) { map[r.emoji] = r; });
            box.querySelectorAll('[data-emoji]').forEach(function (btn) {
              var emoji = btn.getAttribute('data-emoji') || '';
              var data = map[emoji] || { count: 0, mine: false };
              btn.classList.toggle('is-active', !!data.mine);
              var em = btn.querySelector('em');
              var count = parseInt(data.count, 10) || 0;
              if (count > 0) {
                if (!em) {
                  em = document.createElement('em');
                  btn.appendChild(em);
                }
                em.textContent = String(count);
              } else if (em) {
                em.remove();
              }
            });
          }
          var replyForm = root.querySelector('[data-hw-community-reply]');
          var parentInput = root.querySelector('[data-hw-community-parent-reply]');
          var replyTarget = root.querySelector('[data-hw-community-reply-target]');
          var replyCancel = root.querySelector('[data-hw-community-reply-cancel]');
          function clearReplyTarget() {
            if (parentInput) parentInput.value = '0';
            if (replyTarget) {
              replyTarget.hidden = true;
              replyTarget.textContent = '';
            }
            if (replyCancel) replyCancel.hidden = true;
          }
          root.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && membersModal && !membersModal.hidden) {
              closeMembersModal();
            }
          });
          root.addEventListener('click', function (e) {
            if (e.target.closest('[data-hw-community-members-open]')) {
              e.preventDefault();
              openMembersModal();
              return;
            }
            if (e.target.closest('[data-hw-community-members-close]')) {
              e.preventDefault();
              closeMembersModal();
              return;
            }
            if (e.target.closest('[data-hw-community-members-more]')) {
              e.preventDefault();
              loadMembersPage(false);
              return;
            }
            var replyTo = e.target.closest('[data-hw-community-reply-to]');
            if (replyTo) {
              e.preventDefault();
              if (!replyForm || !parentInput) return;
              parentInput.value = replyTo.getAttribute('data-hw-community-reply-to') || '0';
              if (replyTarget) {
                replyTarget.hidden = false;
                replyTarget.textContent = 'Replying to ' + (replyTo.getAttribute('data-author') || 'comment');
              }
              if (replyCancel) replyCancel.hidden = false;
              replyForm.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
              var ta = replyForm.querySelector('textarea');
              if (ta) ta.focus();
              return;
            }
            if (e.target.closest('[data-hw-community-reply-cancel]')) {
              e.preventDefault();
              clearReplyTarget();
              return;
            }
            var voteBtn = e.target.closest('[data-hw-community-votes] [data-vote]');
            if (voteBtn) {
              e.preventDefault();
              if (needLogin()) return;
              var rail = voteBtn.closest('[data-hw-community-votes]');
              post('hw_community_vote', {
                target_type: rail.getAttribute('data-target-type') || '',
                target_id: rail.getAttribute('data-target-id') || '0',
                vote: voteBtn.getAttribute('data-vote') || '0'
              }).then(function (json) {
                if (!(json && json.success && json.data)) {
                  alert((json && json.data && json.data.message) || 'Vote failed');
                  return;
                }
                var scoreEl = rail.querySelector('[data-hw-community-score]');
                if (scoreEl) scoreEl.textContent = String(json.data.score);
                rail.querySelectorAll('[data-vote]').forEach(function (b) {
                  b.classList.toggle('is-active', String(b.getAttribute('data-vote')) === String(json.data.mine));
                });
              });
              return;
            }
            var reactBtn = e.target.closest('[data-hw-community-react] [data-emoji]');
            if (reactBtn) {
              e.preventDefault();
              if (needLogin()) return;
              var box = reactBtn.closest('[data-hw-community-react]');
              post('hw_community_react', {
                target_type: box.getAttribute('data-target-type') || '',
                target_id: box.getAttribute('data-target-id') || '0',
                emoji: reactBtn.getAttribute('data-emoji') || ''
              }).then(function (json) {
                if (json && json.success && json.data) {
                  paintReactions(box, json.data.reactions || []);
                } else {
                  alert((json && json.data && json.data.message) || 'Reaction failed');
                }
              });
              return;
            }
            var reportBtn = e.target.closest('[data-hw-community-report]');
            if (reportBtn) {
              e.preventDefault();
              if (needLogin()) return;
              var reason = window.prompt('Why are you reporting this?', 'spam or abuse') || '';
              if (!reason.trim()) return;
              post('hw_community_report', {
                target_type: reportBtn.getAttribute('data-target-type') || '',
                target_id: reportBtn.getAttribute('data-target-id') || '0',
                reason: reason.trim()
              }).then(function (json) {
                if (json && json.success) alert('Report submitted. Moderators will review it.');
                else alert((json && json.data && json.data.message) || 'Report failed');
              });
              return;
            }
            var modBtn = e.target.closest('[data-hw-community-mod]');
            if (modBtn) {
              e.preventDefault();
              if (needLogin()) return;
              post('hw_community_moderate', {
                target_type: modBtn.getAttribute('data-target-type') || '',
                target_id: modBtn.getAttribute('data-target-id') || '0',
                status: modBtn.getAttribute('data-status') || 'hidden'
              }).then(function (json) {
                if (json && json.success) location.reload();
                else alert((json && json.data && json.data.message) || 'Moderation failed');
              });
            }
          });
          var topicForm = root.querySelector('[data-hw-community-topic]');
          if (topicForm) {
            topicForm.addEventListener('submit', function (e) {
              e.preventDefault();
              var title = (topicForm.querySelector('[name=title]') || {}).value || '';
              var body = (topicForm.querySelector('[name=body]') || {}).value || '';
              var tag = (topicForm.querySelector('[name=tag]') || {}).value || '';
              title = String(title).trim();
              body = String(body).trim();
              if (!title && body) {
                title = body.split(/\r?\n/)[0].trim().slice(0, 100);
              }
              if (!title) {
                alert('Add a short title or a first line for your suggestion.');
                return;
              }
              post('hw_community_create_topic', { title: title, body: body, tag: tag }).then(function (json) {
                if (json && json.success && json.data && json.data.url) location.href = json.data.url;
                else alert((json && json.data && json.data.message) || 'Could not create topic');
              });
            });
          }
          if (replyForm) {
            replyForm.addEventListener('submit', function (e) {
              e.preventDefault();
              var body = (replyForm.querySelector('[name=body]') || {}).value || '';
              var topicId = (replyForm.querySelector('[name=topic_id]') || {}).value || '0';
              var parentId = parentInput ? parentInput.value : '0';
              post('hw_community_create_reply', { body: body, topic_id: topicId, parent_reply_id: parentId }).then(function (json) {
                if (json && json.success) location.reload();
                else alert((json && json.data && json.data.message) || 'Could not post reply');
              });
            });
          }
        })();
        </script>
        <?php
        return (string) ob_get_clean();
    }
}

