<?php
/**
 * Community board HTML (story tab, PHP rooms, Suggestions).
 * Loaded on /story/, ?hw_space= rooms, and /suggestions/.
 * Tables, AJAX, reputation, and URLs stay in HearthWriteCommunity.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_community_render_can_author_modify')) {
    /**
     * Frontend render helper delegating to HearthWriteCommunityAjax when loaded,
     * with an inline fallback for frontend GET requests where AJAX handlers aren't loaded.
     *
     * @param string              $kind 'topic'|'reply'
     * @param array<string,mixed> $row
     * @param int                 $viewer_id
     * @param bool                $has_children Only used for replies.
     * @return bool
     */
    function hw_community_render_can_author_modify($kind, array $row, $viewer_id = 0, $has_children = false) {
        if ($kind === 'topic' && function_exists('hw_community_can_author_modify_topic')) {
            return hw_community_can_author_modify_topic($row, $viewer_id);
        }
        if ($kind === 'reply' && function_exists('hw_community_can_author_modify_reply')) {
            return hw_community_can_author_modify_reply($row, $viewer_id, $has_children);
        }
        $viewer_id = $viewer_id > 0 ? (int) $viewer_id : (int) get_current_user_id();
        if ($viewer_id <= 0 || (int) ($row['author_user_id'] ?? 0) !== $viewer_id) {
            return false;
        }
        $blocked = $kind === 'topic' ? (max(0, (int) ($row['reply_count'] ?? 0)) > 0) : (bool) $has_children;
        if (!$blocked) {
            return true;
        }
        $created_ts = !empty($row['created_at']) ? strtotime((string) $row['created_at']) : false;
        $window = max(0, (int) apply_filters('hw_community_author_edit_window_seconds', defined('MINUTE_IN_SECONDS') ? 30 * MINUTE_IN_SECONDS : 1800));
        return $created_ts && (((int) current_time('timestamp') - $created_ts) <= $window);
    }
}

if (!function_exists('hw_community_enqueue_board_script')) {
    /**
     * Enqueue & localize the extracted community board script (replaces inline script block).
     */
    function hw_community_enqueue_board_script() {
        static $enqueued = false;
        if ($enqueued && wp_script_is('hw-community-board', 'enqueued')) {
            return;
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $js = trailingslashit($dir) . 'JS/HearthWriteCommunityBoard.js';
        if (!is_readable($js)) {
            return;
        }
        wp_enqueue_script('hw-community-board', trailingslashit($uri) . 'JS/HearthWriteCommunityBoard.js', [], (string) filemtime($js), true);
        if (!$enqueued) {
            wp_localize_script('hw-community-board', 'hwCommunityBoard', [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('hw_story_nonce'),
                'i18n' => [
                    'loginRequired' => __('Log in to vote or react.', 'default'), 'replyingTo' => __('Replying to %s', 'default'),
                    'voteFailed' => __('Vote failed', 'default'), 'reactFailed' => __('Reaction failed', 'default'),
                    'reportSuccess' => __('Report submitted. Moderators will review it.', 'default'), 'reportFailed' => __('Report failed', 'default'),
                    'reportNeedReason' => __('Choose or enter a reason for your report.', 'default'), 'modFailed' => __('Moderation failed', 'default'),
                    'topicNeedTitle' => __('Add a short title or a first line for your post.', 'default'), 'topicFailed' => __('Could not create topic', 'default'),
                    'replyFailed' => __('Could not post reply', 'default'), 'editSaved' => __('Changes saved.', 'default'),
                    'editFailed' => __('Could not save changes.', 'default'), 'deleteTopicConfirm' => __('Delete this post permanently? This cannot be undone.', 'default'),
                    'deleteReplyConfirm' => __('Delete this reply?', 'default'), 'deleteSuccess' => __('Deleted.', 'default'),
                    'deleteFailed' => __('Could not delete.', 'default'), 'deletedByAuthor' => __('[Deleted by author]', 'default'),
                    'statusSaved' => __('Roadmap status and official response saved.', 'default'), 'statusFailed' => __('Could not update roadmap status.', 'default'),
                    'mergeNeedTarget' => __('Enter a valid target suggestion #ID to merge into.', 'default'), 'mergeConfirm' => __('Merge #%1$d into #%2$d? Unique upvotes will transfer to #%2$d.', 'default'),
                    'mergeSuccess' => __('Merged into #%d.', 'default'), 'mergeFailed' => __('Could not merge suggestions.', 'default'),
                    'officialResponse' => __('Official response', 'default'),
                ],
            ]);
            $enqueued = true;
        }
    }
}

if (!function_exists('hw_community_render_vote_rail')) {
    function hw_community_render_vote_rail($target_type, $target_id, array $row, $viewer_id) {
        $score = (int) ($row['score'] ?? ((int) ($row['up_count'] ?? 0) - (int) ($row['down_count'] ?? 0)));
        $mine = array_key_exists('viewer_vote', $row)
            ? (int) $row['viewer_vote']
            : hw_community_viewer_vote($target_type, $target_id, $viewer_id);
        ob_start();
        ?>
        <div class="hw-community-votes" data-hw-community-votes data-target-type="<?php echo esc_attr($target_type); ?>" data-target-id="<?php echo esc_attr((string) $target_id); ?>">
            <button type="button" class="hw-community-votes__btn<?php echo $mine === 1 ? ' is-active' : ''; ?>" data-vote="1" aria-label="<?php echo esc_attr__('Upvote', 'default'); ?>"><?php echo function_exists('hw_icon') ? hw_icon('chevron-up', 'hw-community-votes__icon') : '▲'; ?></button>
            <span class="hw-community-votes__score" data-hw-community-score><?php echo esc_html((string) $score); ?></span>
            <button type="button" class="hw-community-votes__btn<?php echo $mine === -1 ? ' is-active' : ''; ?>" data-vote="-1" aria-label="<?php echo esc_attr__('Downvote', 'default'); ?>"><?php echo function_exists('hw_icon') ? hw_icon('chevron-down', 'hw-community-votes__icon') : '▼'; ?></button>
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
    /**
     * @param string              $target_type
     * @param int                 $target_id
     * @param string              $scope_type
     * @param int                 $scope_id
     * @param int                 $viewer_id
     * @param int                 $author_id
     * @param string              $status
     * @param array<string,mixed> $extra Optional: can_edit (bool), can_delete (bool)
     */
    function hw_community_render_mod_actions($target_type, $target_id, $scope_type, $scope_id, $viewer_id, $author_id, $status = 'visible', array $extra = []) {
        $target_type = sanitize_key((string) $target_type);
        $target_id = (int) $target_id;
        $viewer_id = (int) $viewer_id;
        $status = sanitize_key((string) $status) ?: 'visible';
        if ($viewer_id <= 0 || $target_id <= 0) {
            return '';
        }
        $can_mod = hw_community_can_moderate($scope_type, $scope_id, $viewer_id);
        if (!$can_mod && $scope_type === 'platform' && function_exists('hw_suggestions_can_manage')) {
            $can_mod = hw_suggestions_can_manage($viewer_id);
        }
        $can_edit = !empty($extra['can_edit']);
        $can_delete = !empty($extra['can_delete']);
        ob_start();
        ?>
        <div class="hw-community__mod-row">
            <?php if ($can_edit) : ?><button type="button" class="hw-community__author-act hw-btn hw-btn--quiet hw-btn--small" data-hw-community-edit-open data-target-type="<?php echo esc_attr($target_type); ?>" data-target-id="<?php echo esc_attr((string) $target_id); ?>"><?php echo esc_html__('Edit', 'default'); ?></button><?php endif; ?>
            <?php if ($can_delete) : ?><button type="button" class="hw-community__author-act hw-community__author-act--danger hw-btn hw-btn--quiet hw-btn--small" data-hw-community-delete data-target-type="<?php echo esc_attr($target_type); ?>" data-target-id="<?php echo esc_attr((string) $target_id); ?>"><?php echo esc_html__('Delete', 'default'); ?></button><?php endif; ?>
            <?php if ($author_id !== $viewer_id) : ?><button type="button" class="hw-community__report hw-btn hw-btn--quiet hw-btn--small" data-hw-community-report data-target-type="<?php echo esc_attr($target_type); ?>" data-target-id="<?php echo esc_attr((string) $target_id); ?>"><?php echo esc_html__('Report', 'default'); ?></button><?php endif; ?>
            <?php if ($can_mod) : ?><button type="button" class="hw-community__mod hw-btn hw-btn--quiet hw-btn--small" data-hw-community-mod data-target-type="<?php echo esc_attr($target_type); ?>" data-target-id="<?php echo esc_attr((string) $target_id); ?>" data-status="<?php echo esc_attr($status === 'hidden' ? 'visible' : 'hidden'); ?>"><?php echo esc_html($status === 'hidden' ? __('Unhide', 'default') : __('Hide', 'default')); ?></button><?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_community_render_report_modal')) {
    /** Accessible Clay report dialog (replaces browser prompt dialog). */
    function hw_community_render_report_modal() {
        $reasons = [
            'Spam or unsolicited promotion' => __('Spam or unsolicited promotion', 'default'),
            'Harassment or abusive language' => __('Harassment or abusive language', 'default'),
            'Off-topic or duplicate' => __('Off-topic or duplicate', 'default'),
            'Unmarked spoilers' => __('Unmarked spoilers', 'default'),
            'Other' => __('Other', 'default'),
        ];
        ob_start();
        ?>
        <dialog class="hw-community__report-modal" data-hw-community-report-modal aria-labelledby="hw-community-report-title">
            <form class="hw-community__report-form" data-hw-community-report-form method="dialog">
                <header class="hw-community__report-head"><h3 id="hw-community-report-title"><?php esc_html_e('Report content', 'default'); ?></h3><button type="button" class="hw-community__report-close hw-btn hw-btn--quiet hw-btn--small" data-hw-community-report-close aria-label="<?php esc_attr_e('Close', 'default'); ?>">&times;</button></header>
                <p class="hw-community__report-intro"><?php esc_html_e('Tell moderators why this post needs review. Reports stay confidential.', 'default'); ?></p>
                <fieldset class="hw-community__report-reasons"><legend class="screen-reader-text"><?php esc_html_e('Reason', 'default'); ?></legend><?php $first = true; foreach ($reasons as $val => $label) : ?><label class="hw-community__report-choice"><input type="radio" name="report_preset" value="<?php echo esc_attr($val); ?>"<?php echo $first ? ' checked' : ''; ?> /><span><?php echo esc_html($label); ?></span></label><?php $first = false; endforeach; ?></fieldset>
                <label class="hw-community__report-details-label"><span><?php esc_html_e('Optional details', 'default'); ?></span><textarea name="report_details" rows="3" maxlength="160" placeholder="<?php esc_attr_e('Add brief context for moderators…', 'default'); ?>"></textarea></label>
                <input type="hidden" name="target_type" value="" data-hw-report-target-type /><input type="hidden" name="target_id" value="0" data-hw-report-target-id />
                <footer class="hw-community__report-foot"><button type="button" class="hw-btn hw-btn--quiet hw-btn--small" data-hw-community-report-close><?php esc_html_e('Cancel', 'default'); ?></button><button type="submit" class="hw-btn hw-btn--primary hw-btn--small"><?php esc_html_e('Submit report', 'default'); ?></button></footer>
            </form>
        </dialog>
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
                    <button type="button" class="hw-community__members-modal__close hw-btn hw-btn--icon hw-btn--quiet" data-hw-community-members-close aria-label="<?php echo esc_attr__('Close', 'default'); ?>"><?php echo function_exists('hw_icon') ? hw_icon('close', 'hw-community__members-modal__close-icon') : '<span aria-hidden="true">×</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
                </header>
                <div class="hw-community__members-modal__body">
                    <ul class="hw-community__member-list hw-community__member-list--full" data-hw-community-members-full></ul>
                    <p class="hw-community__rail-empty" data-hw-community-members-empty hidden><?php echo esc_html__('No members to show.', 'default'); ?></p>
                    <button type="button" class="hw-community__members-more hw-btn hw-btn--secondary hw-btn--small" data-hw-community-members-more hidden>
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
    /**
     * @param array<string, mixed> $reply
     * @param int                  $viewer_id
     * @param bool                 $logged_in
     * @param bool                 $is_platform
     * @return string
     */
    function hw_community_render_reply_node(array $reply, $viewer_id, $logged_in, $is_platform = false) {
        $depth = (int) ($reply['depth'] ?? 0);
        $id = (int) $reply['id'];
        $has_children = !empty($reply['children']);
        $can_author_modify = hw_community_render_can_author_modify('reply', $reply, (int) $viewer_id, $has_children);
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
                <p class="hw-community__copy" data-hw-community-copy="reply" data-target-id="<?php echo esc_attr((string) $id); ?>"><?php echo function_exists('hw_format_inline_spoilers_html') ? hw_format_inline_spoilers_html((string) $reply['body'], false) : nl2br(esc_html((string) $reply['body'])); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
                <?php if ($can_author_modify) : ?>
                    <form class="hw-community__inline-edit" data-hw-community-edit-form="reply" data-target-id="<?php echo esc_attr((string) $id); ?>" hidden>
                        <label class="screen-reader-text" for="hw-edit-reply-<?php echo esc_attr((string) $id); ?>"><?php esc_html_e('Edit reply', 'default'); ?></label>
                        <textarea id="hw-edit-reply-<?php echo esc_attr((string) $id); ?>" name="body" rows="3" required maxlength="4000"><?php echo esc_textarea((string) $reply['body']); ?></textarea>
                        <div class="hw-community__reply-actions">
                            <button type="submit" class="hw-btn hw-btn--primary hw-btn--small"><?php esc_html_e('Save changes', 'default'); ?></button>
                            <button type="button" class="hw-btn hw-btn--quiet hw-btn--small" data-hw-community-edit-cancel><?php esc_html_e('Cancel', 'default'); ?></button>
                        </div>
                    </form>
                <?php endif; ?>
                <?php if (!$is_platform) : ?>
                    <?php echo hw_community_render_reactions('reply', $id, $viewer_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php endif; ?>
                <?php
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns escaped HTML from hw_community_render_mod_actions().
                echo hw_community_render_mod_actions(
                    'reply',
                    $id,
                    (string) ($reply['scope_type'] ?? ''),
                    (int) ($reply['scope_id'] ?? 0),
                    $viewer_id,
                    (int) ($reply['author_user_id'] ?? 0),
                    (string) ($reply['status'] ?? 'visible'),
                    ['can_edit' => $can_author_modify, 'can_delete' => $can_author_modify]
                );
                ?>
                <?php if ($logged_in) : ?>
                    <button type="button" class="hw-community__reply-to hw-btn hw-btn--quiet hw-btn--small" data-hw-community-reply-to="<?php echo esc_attr((string) $id); ?>" data-author="<?php echo esc_attr($reply['author_name']); ?>">
                        <?php echo esc_html__('Reply', 'default'); ?>
                    </button>
                <?php endif; ?>
                <?php if (!empty($reply['status']) && $reply['status'] === 'hidden') : ?>
                    <p class="hw-community__hint"><?php echo esc_html__('Hidden by moderators', 'default'); ?></p>
                <?php endif; ?>
                <?php if (!empty($reply['children'])) : ?>
                    <ul class="hw-community__replies hw-community__replies--nested">
                        <?php foreach ($reply['children'] as $child) {
                            echo hw_community_render_reply_node($child, $viewer_id, $logged_in, $is_platform); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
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
        hw_community_enqueue_board_script();
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        $compact = !empty($opts['compact']);
        $variant = isset($opts['variant']) ? sanitize_key((string) $opts['variant']) : '';
        $comments_only = !empty($opts['comments_only']) || $scope_type === 'prompt_entry' || $variant === 'prompt_entry';
        $force_topic_id = isset($opts['force_topic_id']) ? absint($opts['force_topic_id']) : 0;
        $is_platform = ($variant === 'platform') || ($scope_type === 'platform' && $scope_id === 0);
        $sort = 'top';
        $filter_roadmap = '';
        $sug_search = '';
        $sug_page = 1;
        $sug_per_page = 20;
        $sug_query_result = null;
        if ($is_platform) {
            $scope_type = 'platform';
            $scope_id = 0;
            $sort = isset($_GET['hw_sort']) ? sanitize_key(wp_unslash((string) $_GET['hw_sort'])) : 'top'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
            if (!in_array($sort, ['top', 'new', 'discussed'], true)) {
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
                    ? hw_suggestions_sanitize_category(sanitize_text_field(wp_unslash((string) $_GET['hw_cat']))) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
                    : '';
            } elseif (isset($_GET['hw_tag'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
                $filter_tag = function_exists('hw_suggestions_sanitize_category')
                    ? hw_suggestions_sanitize_category(sanitize_text_field(wp_unslash((string) $_GET['hw_tag']))) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
                    : '';
            }
            if (!empty($opts['tag']) && function_exists('hw_suggestions_sanitize_category')) {
                $filter_tag = hw_suggestions_sanitize_category((string) $opts['tag']);
            }
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Shareable navigation query arguments.
            $sug_search = isset($_GET['hw_q']) ? substr(trim(sanitize_text_field(wp_unslash((string) $_GET['hw_q']))), 0, 120) : '';
            $sug_page = isset($_GET['hw_page']) ? max(1, absint($_GET['hw_page'])) : 1;
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            if (function_exists('hw_suggestions_query_topics')) {
                $sug_query_result = hw_suggestions_query_topics([
                    'page' => $sug_page,
                    'per_page' => $sug_per_page,
                    'search' => $sug_search,
                    'category' => $filter_tag,
                    'status' => $filter_roadmap,
                    'sort' => $sort,
                ]);
                $topics = $sug_query_result['items'];
                $sug_page = (int) $sug_query_result['page'];
            } else {
                $topics = function_exists('hw_suggestions_list_topics')
                    ? hw_suggestions_list_topics($sort, $filter_tag, $sug_per_page)
                    : [];
            }
            $tag_catalog = function_exists('hw_suggestions_category_catalog')
                ? hw_suggestions_category_catalog()
                : [];
            $space_url = function_exists('hw_suggestions_home_url')
                ? hw_suggestions_home_url()
                : home_url('/suggestions/');
            $label = __('Suggestions', 'default');
        } else {
            $filter_tag = isset($_GET['hw_tag']) ? hw_community_sanitize_topic_tag(sanitize_text_field(wp_unslash((string) $_GET['hw_tag']))) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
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
        $can_manage_sug = $is_platform && function_exists('hw_suggestions_can_manage') && hw_suggestions_can_manage($viewer_id);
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
            $can_see_hidden = $is_author
                || hw_community_can_moderate($scope_type, $scope_id, $viewer_id)
                || $can_manage_sug;
            if ($status === 'hidden' && !$can_see_hidden) {
                $active = null;
                $topic_id = 0;
            }
        }

        $active_sug_meta = ($is_platform && $active && function_exists('hw_suggestions_get_meta'))
            ? hw_suggestions_get_meta($topic_id)
            : null;
        $active_roadmap_status = is_array($active_sug_meta) ? (string) ($active_sug_meta['roadmap_status'] ?? 'under_review') : '';
        $active_roadmap_label = '';
        if ($active_roadmap_status !== '' && function_exists('hw_suggestions_roadmap_statuses')) {
            $active_roadmap_label = (string) (hw_suggestions_roadmap_statuses()[$active_roadmap_status] ?? '');
        }
        $active_merged_into_id = is_array($active_sug_meta) ? absint($active_sug_meta['merged_into_id'] ?? 0) : 0;
        $active_merged_target = ($active_merged_into_id > 0 && function_exists('hw_community_get_topic'))
            ? hw_community_get_topic($active_merged_into_id)
            : null;

        $suggestion_total = is_array($sug_query_result)
            ? (int) $sug_query_result['total']
            : (($is_platform && function_exists('hw_suggestions_count_topics')) ? hw_suggestions_count_topics($filter_tag) : 0);
        $suggestion_total_pages = is_array($sug_query_result)
            ? (int) $sug_query_result['total_pages']
            : ($suggestion_total > 0 ? 1 : 0);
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
                $hero_class .= ' hw-community__hero--editorial';
            } else {
                $hero_class .= ' hw-community__hero--cinema';
            }
            ?>
            <header class="<?php echo esc_attr($hero_class); ?>">
                <?php if ($compact) : ?>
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
                            <span data-hw-community-crumb-title><?php echo esc_html((string) $active['title']); ?></span>
                        </nav>
                        <h2 class="hw-community__title" data-hw-community-topic-heading><?php echo esc_html((string) $active['title']); ?></h2>
                        <p class="hw-community__lede hw-community__lede--meta">
                            <?php
                            $op_uid_hero = (int) ($active['author_user_id'] ?? 0);
                            $op_name_hero = $op_uid_hero > 0
                                ? (string) get_the_author_meta('display_name', $op_uid_hero)
                                : __('Reader', 'default');
                            printf(
                                /* translators: 1: author name link HTML, 2: reply count label */
                                esc_html__('Started by %1$s · %2$s', 'default'),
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
                            if ($is_platform && $active_roadmap_label !== '') {
                                echo ' · <span class="hw-suggestions__status hw-suggestions__status--' . esc_attr(sanitize_html_class($active_roadmap_status)) . '" data-hw-sug-status-badge="' . esc_attr((string) $topic_id) . '">' . esc_html($active_roadmap_label) . '</span>';
                            }
                            ?>
                        </p>
                    <?php else : ?>
                        <?php if ($is_platform) : ?>
                            <h2 class="hw-community__title"><?php echo esc_html__('Suggestions', 'default'); ?></h2>
                            <p class="hw-community__lede"><?php echo esc_html__('Tell us what Hearthwrite should do next. The ideas you vote up are the ones we build first.', 'default'); ?></p>
                        <?php else : ?>
                        <?php if ($compact) : ?>
                            <p class="hw-community__kicker"><?php echo esc_html__('Community', 'default'); ?></p>
                        <?php endif; ?>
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
                                <a class="hw-community__cta-primary hw-btn hw-btn--primary" href="<?php echo esc_url($space_url); ?>"><?php echo esc_html__('Open full story discussion', 'default'); ?></a>
                                <a class="hw-community__cta-ghost hw-btn hw-btn--secondary" href="<?php echo esc_url($react_hub); ?>"><?php echo esc_html__('Communities hub', 'default'); ?></a>
                            </p>
                        <?php elseif (!$is_platform) : ?>
                            <p class="hw-community__links">
                                <?php if ($react_room !== '') : ?>
                                    <a class="hw-community__cta-primary hw-btn hw-btn--primary" href="<?php echo esc_url($react_room); ?>"><?php echo esc_html__('Open Communities room', 'default'); ?></a>
                                <?php else : ?>
                                    <a class="hw-community__cta-primary hw-btn hw-btn--primary" href="<?php echo esc_url($react_hub); ?>"><?php echo esc_html__('Open Communities', 'default'); ?></a>
                                <?php endif; ?>
                                <a class="hw-community__cta-ghost hw-btn hw-btn--secondary" href="<?php echo esc_url($react_hub); ?>"><?php echo esc_html__('← Communities hub', 'default'); ?></a>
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
                $can_edit_topic = hw_community_render_can_author_modify('topic', $active, $viewer_id);
                $reply_tree = hw_community_build_reply_tree(hw_community_list_replies($topic_id));
                ?>
                <article class="hw-community__topic-view">
                    <?php if (!$comments_only) : ?>
                    <?php if ($is_platform && $active_roadmap_status === 'merged' && $active_merged_into_id > 0) :
                        $merged_url = function_exists('hw_suggestions_topic_url')
                            ? hw_suggestions_topic_url($active_merged_into_id)
                            : add_query_arg('hw_topic', $active_merged_into_id, $space_url);
                        $merged_title = is_array($active_merged_target) ? (string) ($active_merged_target['title'] ?? '') : '';
                        ?>
                        <aside class="hw-suggestions__merged-banner" role="note">
                            <strong><?php echo esc_html(sprintf(__('Merged into #%d', 'default'), $active_merged_into_id)); ?></strong>
                            <span><?php esc_html_e('Upvotes were transferred to the primary suggestion:', 'default'); ?></span>
                            <a href="<?php echo esc_url($merged_url); ?>"><?php echo esc_html($merged_title !== '' ? $merged_title : sprintf(__('Open suggestion #%d', 'default'), $active_merged_into_id)); ?></a>
                        </aside>
                    <?php endif; ?>
                    <div class="hw-community__post hw-community__post--op" data-topic-id="<?php echo esc_attr((string) $topic_id); ?>">
                        <?php echo hw_community_render_vote_rail('topic', $topic_id, $active, $viewer_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <div class="hw-community__post-body">
                            <div class="hw-community__op-badges">
                                <p class="hw-community__thread-label"><?php echo esc_html__('Original post', 'default'); ?></p>
                                <?php if ($active_tag_label !== '') : ?>
                                    <?php if ($is_platform) : ?>
                                        <span class="hw-suggestions__cat-label hw-suggestions__cat-label--<?php echo esc_attr(sanitize_html_class($active_tag)); ?>"><?php echo esc_html($active_tag_label); ?></span>
                                    <?php else : ?>
                                        <span class="hw-community__tag"><?php echo esc_html($active_tag_label); ?></span>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if ($is_platform && $active_roadmap_label !== '') : ?>
                                    <span class="hw-suggestions__status hw-suggestions__status--<?php echo esc_attr(sanitize_html_class($active_roadmap_status)); ?>" data-hw-sug-status-badge="<?php echo esc_attr((string) $topic_id); ?>"><?php echo esc_html($active_roadmap_label); ?></span>
                                <?php endif; ?>
                            </div>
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
                            <?php if (!empty($active['spoiler_chapter']) && (int) $active['spoiler_chapter'] > 0) : ?>
                                <p class="hw-community__tag hw-community__tag--spoiler"><?php echo esc_html(sprintf(__('Spoilers up to Ch. %d', 'default'), (int) $active['spoiler_chapter'])); ?></p>
                            <?php endif; ?>
                            <p class="hw-community__copy" data-hw-community-copy="topic" data-target-id="<?php echo esc_attr((string) $topic_id); ?>"><?php echo function_exists('hw_format_inline_spoilers_html') ? hw_format_inline_spoilers_html((string) $active['body'], false) : nl2br(esc_html((string) $active['body'])); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
                            <?php if ($can_edit_topic) : ?>
                                <form class="hw-community__inline-edit" data-hw-community-edit-form="topic" data-target-id="<?php echo esc_attr((string) $topic_id); ?>" hidden>
                                    <label class="hw-community__inline-edit-label">
                                        <span><?php esc_html_e('Title', 'default'); ?></span>
                                        <input type="text" name="title" required maxlength="120" value="<?php echo esc_attr((string) $active['title']); ?>" />
                                    </label>
                                    <label class="hw-community__inline-edit-label">
                                        <span><?php esc_html_e('Details', 'default'); ?></span>
                                        <textarea name="body" rows="4" required maxlength="4000"><?php echo esc_textarea((string) $active['body']); ?></textarea>
                                    </label>
                                    <div class="hw-community__reply-actions">
                                        <button type="submit" class="hw-btn hw-btn--primary hw-btn--small"><?php esc_html_e('Save changes', 'default'); ?></button>
                                        <button type="button" class="hw-btn hw-btn--quiet hw-btn--small" data-hw-community-edit-cancel><?php esc_html_e('Cancel', 'default'); ?></button>
                                    </div>
                                </form>
                            <?php endif; ?>
                            <?php if ($is_platform && is_array($active_sug_meta)) :
                                $note_text = trim((string) ($active_sug_meta['staff_note'] ?? ''));
                                $note_author = trim((string) ($active_sug_meta['staff_author_name'] ?? ''));
                                $note_time = trim((string) ($active_sug_meta['staff_updated_at'] ?? ''));
                                ?>
                                <aside class="hw-suggestions__staff-note" data-hw-sug-staff-note="<?php echo esc_attr((string) $topic_id); ?>"<?php echo $note_text === '' ? ' hidden' : ''; ?>>
                                    <header class="hw-suggestions__staff-note-head">
                                        <strong><?php esc_html_e('Official staff response', 'default'); ?></strong>
                                        <span data-hw-sug-staff-note-meta>
                                            <?php
                                            if ($note_author !== '') {
                                                echo esc_html($note_author);
                                            }
                                            if ($note_time !== '') {
                                                echo ($note_author !== '' ? ' · ' : '') . esc_html(function_exists('hw_suggestions_relative_time') ? hw_suggestions_relative_time($note_time) : $note_time);
                                            }
                                            ?>
                                        </span>
                                    </header>
                                    <p class="hw-suggestions__staff-note-copy" data-hw-sug-staff-note-copy><?php echo nl2br(esc_html($note_text)); ?></p>
                                </aside>
                            <?php endif; ?>
                            <?php if (!$is_platform) : ?>
                                <?php echo hw_community_render_reactions('topic', $topic_id, $viewer_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <?php endif; ?>
                            <?php
                            echo hw_community_render_mod_actions( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                'topic',
                                $topic_id,
                                $scope_type,
                                $scope_id,
                                $viewer_id,
                                (int) ($active['author_user_id'] ?? 0),
                                (string) ($active['status'] ?? 'visible'),
                                ['can_edit' => $can_edit_topic, 'can_delete' => $can_edit_topic]
                            );
                            ?>
                        </div>
                    </div>
                    <?php if ($is_platform && $can_manage_sug && is_array($active_sug_meta) && function_exists('hw_suggestions_render_staff_controls')) : ?>
                        <?php echo hw_suggestions_render_staff_controls($topic_id, $active_sug_meta, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php endif; ?>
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
                                echo hw_community_render_reply_node($node, $viewer_id, $logged_in, $is_platform); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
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
                                <button type="button" class="hw-btn hw-btn--quiet hw-btn--small" data-hw-insert-spoiler><?php echo esc_html__('Spoiler tag', 'default'); ?></button>
                                <button type="submit" class="hw-btn hw-btn--primary hw-btn--small"><?php echo $comments_only ? esc_html__('Post comment', 'default') : esc_html__('Post reply', 'default'); ?></button>
                                <button type="button" class="hw-community__reply-cancel hw-btn hw-btn--quiet hw-btn--small" data-hw-community-reply-cancel hidden><?php echo esc_html__('Cancel', 'default'); ?></button>
                            </div>
                        </form>
                    <?php elseif (!$is_platform) : ?>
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
                    $roadmap_statuses = function_exists('hw_suggestions_roadmap_statuses') ? hw_suggestions_roadmap_statuses() : [];
                    $composer_default_tag = $filter_tag !== '' ? $filter_tag : 'bug';
                    if (!isset($tag_catalog[$composer_default_tag])) {
                        $composer_default_tag = 'bug';
                    }
                    $rest_url = function_exists('rest_url') ? rest_url('hw/v1/suggestions') : home_url('/wp-json/hw/v1/suggestions');
                    ?>
                    <?php if ($logged_in) : ?>
                        <form class="hw-community__new-topic hw-community__composer hw-community__composer--new hw-suggestions__composer" data-hw-community-topic data-hw-suggestions-composer>
                            <h3 class="hw-suggestions__composer-title"><?php echo esc_html__('Suggest something', 'default'); ?></h3>
                            <label class="hw-suggestions__label" for="hw-suggestions-title"><?php echo esc_html__('Title', 'default'); ?></label>
                            <input id="hw-suggestions-title" class="hw-suggestions__title-input" type="text" name="title" maxlength="120" autocomplete="off" placeholder="<?php echo esc_attr__('A short title', 'default'); ?>" data-hw-suggestions-title />
                            <div class="hw-suggestions__similar" data-hw-suggestions-similar hidden aria-live="polite"></div>
                            <label class="hw-suggestions__label" for="hw-suggestions-body"><?php echo esc_html__('Details', 'default'); ?></label>
                            <textarea id="hw-suggestions-body" name="body" rows="4" required maxlength="4000" placeholder="<?php echo esc_attr__('What would it do, and who would it help?', 'default'); ?>"></textarea>
                            <div class="hw-suggestions__composer-foot">
                                <div class="hw-suggestions__cat-pills" role="group" aria-label="<?php echo esc_attr__('Category', 'default'); ?>">
                                    <?php foreach ($tag_catalog as $tag_slug => $tag_label) : ?>
                                        <button type="button" class="hw-suggestions__cat-pill<?php echo $composer_default_tag === $tag_slug ? ' is-active' : ''; ?>" data-hw-suggestions-cat="<?php echo esc_attr($tag_slug); ?>" aria-pressed="<?php echo $composer_default_tag === $tag_slug ? 'true' : 'false'; ?>">
                                            <?php echo esc_html($tag_label); ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                                <input type="hidden" name="tag" value="<?php echo esc_attr($composer_default_tag); ?>" data-hw-suggestions-tag />
                                <button type="submit" class="hw-suggestions__submit hw-btn hw-btn--primary"><?php echo esc_html__('Submit suggestion', 'default'); ?></button>
                            </div>
                            <p class="hw-suggestions__composer-note"><?php echo esc_html(sprintf(
                                /* translators: %s: current user display name */
                                __('Posting as %s.', 'default'),
                                wp_get_current_user()->display_name
                            )); ?></p>
                        </form>
                    <?php else : ?>
                        <p class="hw-community__hint hw-suggestions__login-hint"><?php echo esc_html__('Log in to post a suggestion or vote.', 'default'); ?></p>
                    <?php endif; ?>
                    <div class="hw-community__list-wrap hw-suggestions__board" data-hw-suggestions-board data-hw-suggestions-rest="<?php echo esc_url($rest_url); ?>" data-hw-suggestions-initial-tag="<?php echo esc_attr($filter_tag); ?>" data-hw-suggestions-initial-roadmap="<?php echo esc_attr($filter_roadmap); ?>" data-hw-suggestions-initial-sort="<?php echo esc_attr($sort); ?>" data-hw-suggestions-initial-query="<?php echo esc_attr($sug_search); ?>" data-hw-suggestions-page="<?php echo esc_attr((string) $sug_page); ?>" data-hw-suggestions-per-page="<?php echo esc_attr((string) $sug_per_page); ?>" data-hw-suggestions-total="<?php echo esc_attr((string) $suggestion_total); ?>" data-hw-suggestions-total-pages="<?php echo esc_attr((string) $suggestion_total_pages); ?>">
                        <div class="hw-community__list-toolbar hw-suggestions__toolbar">
                            <nav class="hw-suggestions__status-tabs" aria-label="<?php echo esc_attr__('Roadmap status', 'default'); ?>">
                                <button type="button" class="hw-suggestions__status-tab<?php echo $filter_roadmap === '' ? ' is-active' : ''; ?>" data-hw-suggestions-filter="" aria-pressed="<?php echo $filter_roadmap === '' ? 'true' : 'false'; ?>"><?php echo esc_html__('All', 'default'); ?></button>
                                <?php foreach ($roadmap_statuses as $rs_slug => $rs_label) : ?>
                                    <button type="button" class="hw-suggestions__status-tab<?php echo $filter_roadmap === $rs_slug ? ' is-active' : ''; ?>" data-hw-suggestions-filter="<?php echo esc_attr($rs_slug); ?>" aria-pressed="<?php echo $filter_roadmap === $rs_slug ? 'true' : 'false'; ?>"><?php echo esc_html($rs_label); ?></button>
                                <?php endforeach; ?>
                            </nav>
                            <div class="hw-nav-search hw-nav-search--embedded hw-suggestions__search is-open" role="search" data-hw-suggestions-search-wrap>
                                <div class="hw-nav-search__shell">
                                    <button type="button" class="hw-nav-search__button" data-hw-suggestions-search-focus aria-label="<?php echo esc_attr__('Search suggestions', 'default'); ?>"><?php echo function_exists('hw_global_nav_icon') ? hw_global_nav_icon('search', 'hw-global-nav__icon') : (function_exists('hw_icon') ? hw_icon('search', 'hw-global-nav__icon') : ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
                                    <label class="screen-reader-text" for="hw-suggestions-board-search"><?php echo esc_html__('Search suggestions', 'default'); ?></label>
                                    <input id="hw-suggestions-board-search" type="search" class="hw-nav-search__input" data-hw-suggestions-search value="<?php echo esc_attr($sug_search); ?>" placeholder="<?php echo esc_attr__('Search suggestions…', 'default'); ?>" autocomplete="off" autocapitalize="off" spellcheck="false" />
                                    <button type="button" class="hw-nav-search__clear" data-hw-suggestions-search-clear<?php echo $sug_search === '' ? ' hidden' : ''; ?> aria-label="<?php echo esc_attr__('Clear search', 'default'); ?>"><?php echo function_exists('hw_global_nav_icon') ? hw_global_nav_icon('close', 'hw-global-nav__icon') : (function_exists('hw_icon') ? hw_icon('close', 'hw-global-nav__icon') : ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
                                </div>
                            </div>
                            <div class="hw-suggestions__sort" role="group" aria-label="<?php echo esc_attr__('Sort suggestions', 'default'); ?>">
                                <button type="button" class="hw-suggestions__sort-btn<?php echo $sort === 'top' ? ' is-active' : ''; ?>" data-hw-suggestions-sort="top" aria-pressed="<?php echo $sort === 'top' ? 'true' : 'false'; ?>"><?php echo esc_html__('Top', 'default'); ?></button>
                                <button type="button" class="hw-suggestions__sort-btn<?php echo $sort === 'new' ? ' is-active' : ''; ?>" data-hw-suggestions-sort="new" aria-pressed="<?php echo $sort === 'new' ? 'true' : 'false'; ?>"><?php echo esc_html__('New', 'default'); ?></button>
                            </div>
                            <div class="hw-suggestions__tag-filters" role="group" aria-label="<?php echo esc_attr__('Filter by category', 'default'); ?>">
                                <button type="button" class="hw-suggestions__cat-pill<?php echo $filter_tag === '' ? ' is-active' : ''; ?>" data-hw-suggestions-tag-filter="" aria-pressed="<?php echo $filter_tag === '' ? 'true' : 'false'; ?>"><?php echo esc_html__('All tags', 'default'); ?></button>
                                <?php foreach ($tag_catalog as $tag_slug => $tag_label) : ?>
                                    <button type="button" class="hw-suggestions__cat-pill<?php echo $filter_tag === $tag_slug ? ' is-active' : ''; ?>" data-hw-suggestions-tag-filter="<?php echo esc_attr($tag_slug); ?>" aria-pressed="<?php echo $filter_tag === $tag_slug ? 'true' : 'false'; ?>"><?php echo esc_html($tag_label); ?></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="hw-suggestions__filter-empty" data-hw-suggestions-filter-empty<?php echo !empty($topics) ? ' hidden' : ''; ?>>
                            <p class="hw-community__empty">
                                <?php
                                echo esc_html(
                                    ($sug_search !== '' || $filter_tag !== '' || $filter_roadmap !== '')
                                        ? __('No suggestions match these filters.', 'default')
                                        : __('No suggestions yet — be the first to share feedback.', 'default')
                                );
                                ?>
                            </p>
                            <?php if ($logged_in && $sug_search === '' && $filter_tag === '' && $filter_roadmap === '') : ?>
                                <button type="button" class="hw-suggestions__empty-cta hw-btn hw-btn--primary" data-hw-suggestions-focus-composer><?php esc_html_e('Write the first suggestion', 'default'); ?></button>
                            <?php endif; ?>
                        </div>
                        <ul class="hw-community__topics hw-suggestions__list" data-hw-suggestions-list aria-live="polite"<?php echo empty($topics) ? ' hidden' : ''; ?>>
                            <?php foreach ($topics as $topic_index => $topic) :
                                $url = !empty($topic['url']) ? (string) $topic['url'] : add_query_arg('hw_topic', $topic['id'], $space_url);
                                $preview = isset($topic['preview'])
                                    ? (string) $topic['preview']
                                    : wp_html_excerpt(wp_strip_all_tags((string) ($topic['body'] ?? '')), 180, '…');
                                $topic_score = (int) ($topic['score'] ?? 0);
                                $topic_tag = (string) ($topic['tag'] ?? '');
                                $roadmap_status = (string) ($topic['roadmap_status'] ?? 'under_review');
                                $roadmap_label = (string) ($topic['roadmap_label'] ?? '');
                                $staff_note_card = trim((string) ($topic['staff_note'] ?? ''));
                                $merged_into_id = absint($topic['merged_into_id'] ?? 0);
                                $merged_into_url = (string) ($topic['merged_into_url'] ?? '');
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
                                <li class="hw-community__topic-row hw-suggestions__card<?php echo $topic_score >= 5 ? ' is-rising' : ''; ?>" style="--hw-sug-i:<?php echo esc_attr((string) (int) $topic_index); ?>" data-topic-id="<?php echo esc_attr((string) (int) $topic['id']); ?>" data-sug-cat="<?php echo esc_attr($topic_tag); ?>" data-roadmap="<?php echo esc_attr($roadmap_status); ?>" data-score="<?php echo esc_attr((string) $topic_score); ?>" data-created="<?php echo esc_attr((string) $created_ts); ?>" data-search="<?php echo esc_attr($search_blob); ?>">
                                    <?php echo hw_community_render_vote_rail('topic', (int) $topic['id'], $topic, $viewer_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <div class="hw-community__topic-main hw-suggestions__card-main">
                                        <a class="hw-community__topic-title" href="<?php echo esc_url($url); ?>"><strong><?php echo esc_html($topic['title']); ?></strong></a>
                                        <?php if ($preview !== '') : ?>
                                            <p class="hw-community__topic-preview"><?php echo esc_html($preview); ?></p>
                                        <?php endif; ?>
                                        <?php if ($roadmap_status === 'merged' && $merged_into_id > 0 && $merged_into_url !== '') : ?>
                                            <p class="hw-suggestions__card-merged">
                                                <a href="<?php echo esc_url($merged_into_url); ?>"><?php echo esc_html(sprintf(__('Merged into #%d', 'default'), $merged_into_id)); ?></a>
                                            </p>
                                        <?php elseif ($staff_note_card !== '') : ?>
                                            <p class="hw-suggestions__card-staff-snippet" data-hw-sug-card-note="<?php echo esc_attr((string) (int) $topic['id']); ?>">
                                                <strong><?php esc_html_e('Official response:', 'default'); ?></strong>
                                                <span><?php echo esc_html(wp_html_excerpt(wp_strip_all_tags($staff_note_card), 120, '…')); ?></span>
                                            </p>
                                        <?php endif; ?>
                                        <span class="hw-community__topic-meta hw-suggestions__card-meta">
                                            <span class="hw-suggestions__submitter">
                                                <span class="hw-suggestions__submitter-label"><?php echo esc_html__('Submitted by', 'default'); ?></span>
                                                <?php echo hw_community_author_anchor((int) ($topic['author_user_id'] ?? 0), (string) ($topic['author_name'] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                            </span>
                                            <?php if (!empty($topic['tag_label'])) : ?>
                                                <button type="button" class="hw-suggestions__cat-label hw-suggestions__cat-label--<?php echo esc_attr(sanitize_html_class($topic_tag)); ?><?php echo $filter_tag === $topic_tag ? ' is-active' : ''; ?>" data-hw-suggestions-tag-badge="<?php echo esc_attr($topic_tag); ?>" aria-pressed="<?php echo $filter_tag === $topic_tag ? 'true' : 'false'; ?>"><?php echo esc_html($topic['tag_label']); ?></button>
                                            <?php endif; ?>
                                        </span>
                                        <?php if ($can_manage_sug && function_exists('hw_suggestions_render_staff_controls')) : ?>
                                            <?php echo hw_suggestions_render_staff_controls((int) $topic['id'], $topic, true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="hw-suggestions__card-aside">
                                        <?php if ($roadmap_label !== '') : ?>
                                            <span class="hw-suggestions__status hw-suggestions__status--<?php echo esc_attr(sanitize_html_class($roadmap_status)); ?>" data-hw-sug-status-badge="<?php echo esc_attr((string) (int) $topic['id']); ?>"><?php echo esc_html($roadmap_label); ?></span>
                                        <?php endif; ?>
                                        <span class="hw-suggestions__comments" title="<?php echo esc_attr__('Discussion', 'default'); ?>">
                                            <?php echo function_exists('hw_icon') ? hw_icon('comment', 'hw-suggestions__comments-icon') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                            <span class="hw-suggestions__comments-count"><?php echo esc_html((string) (int) $topic['reply_count']); ?></span>
                                        </span>
                                        <?php if ($created_rel !== '') : ?>
                                            <span><?php echo esc_html($created_rel); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <nav class="hw-suggestions__pager" data-hw-suggestions-pagination aria-label="<?php esc_attr_e('Suggestions pagination', 'default'); ?>"<?php echo $suggestion_total_pages <= 1 ? ' hidden' : ''; ?>>
                            <?php
                            $prev_url = $sug_page > 1 ? add_query_arg('hw_page', $sug_page - 1) : '#';
                            $next_url = $sug_page < $suggestion_total_pages ? add_query_arg('hw_page', $sug_page + 1) : '#';
                            ?>
                            <a class="hw-btn hw-btn--secondary hw-btn--small hw-suggestions__pager-btn" data-hw-suggestions-prev href="<?php echo esc_url($prev_url); ?>"<?php echo $sug_page <= 1 ? ' aria-disabled="true" tabindex="-1"' : ''; ?>><?php esc_html_e('Previous', 'default'); ?></a>
                            <span class="hw-suggestions__pager-meta" data-hw-suggestions-pager-meta>
                                <?php
                                echo esc_html(sprintf(
                                    /* translators: 1: current page, 2: total pages, 3: total count */
                                    __('Page %1$d of %2$d · %3$d suggestions', 'default'),
                                    $sug_page,
                                    max(1, $suggestion_total_pages),
                                    $suggestion_total
                                ));
                                ?>
                            </span>
                            <a class="hw-btn hw-btn--secondary hw-btn--small hw-suggestions__pager-btn" data-hw-suggestions-next href="<?php echo esc_url($next_url); ?>"<?php echo $sug_page >= $suggestion_total_pages ? ' aria-disabled="true" tabindex="-1"' : ''; ?>><?php esc_html_e('Next', 'default'); ?></a>
                        </nav>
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
                        <?php if ($scope_type === 'story') : ?>
                        <label><?php echo esc_html__('Spoilers up to chapter (optional)', 'default'); ?>
                            <input type="number" name="spoiler_chapter" min="0" max="9999" step="1" placeholder="0" />
                        </label>
                        <?php endif; ?>
                        <label><?php echo esc_html__('Opening post', 'default'); ?>
                            <textarea class="hw-autogrow" name="body" rows="5" required maxlength="4000"></textarea>
                        </label>
                        <div class="hw-community__reply-actions">
                            <button type="button" class="hw-btn hw-btn--quiet hw-btn--small" data-hw-insert-spoiler><?php echo esc_html__('Spoiler tag', 'default'); ?></button>
                            <button type="submit" class="hw-btn hw-btn--primary"><?php echo esc_html__('Create topic', 'default'); ?></button>
                        </div>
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
                                $raw_body_preview = function_exists('hw_strip_inline_spoilers_preview')
                                    ? hw_strip_inline_spoilers_preview((string) ($topic['body'] ?? ''))
                                    : (string) ($topic['body'] ?? '');
                                $preview = wp_html_excerpt(wp_strip_all_tags($raw_body_preview), 140, '…');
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
                                            <?php if (!empty($topic['spoiler_chapter']) && (int) $topic['spoiler_chapter'] > 0) : ?>
                                                <span class="hw-community__tag hw-community__tag--spoiler"><?php echo esc_html(sprintf(__('Ch. %d spoilers', 'default'), (int) $topic['spoiler_chapter'])); ?></span>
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
            <?php if ($logged_in) : ?>
                <?php echo hw_community_render_report_modal(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
