<?php
/**
 * Messages PHP fallback HTML (inbox chrome).
 * Loaded only when Messages React is off (`?hw_ui=php` or HW_MESSAGES_REACT false).
 * Tables, AJAX, and hw_dm_* helpers stay in HearthWriteMessages.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_messages_render_thread_button')) {
    /**
     * @param array<string,mixed> $thread
     */
    function hw_messages_render_thread_button(array $thread, $active_conv) {
        $id = (int) ($thread['id'] ?? 0);
        $other = is_array($thread['other'] ?? null) ? $thread['other'] : [];
        $name = (string) ($other['name'] ?? __('Member', 'default'));
        $handle = (string) ($other['handle'] ?? '');
        $avatar = (string) ($other['avatar'] ?? '');
        $preview = (string) ($thread['preview'] ?? '');
        $time = hw_messages_format_thread_time((string) ($thread['last_message_at'] ?? ''));
        $unread = (int) ($thread['unread'] ?? 0);
        $active = $id === (int) $active_conv;
        ?>
        <li class="hw-messages__thread-item">
            <button
                type="button"
                class="hw-messages__thread<?php echo $active ? ' is-active' : ''; ?><?php echo $unread > 0 ? ' is-unread' : ''; ?>"
                data-hw-messages-thread="<?php echo esc_attr((string) $id); ?>"
                data-other-id="<?php echo esc_attr((string) (int) ($other['id'] ?? 0)); ?>"
                data-other-name="<?php echo esc_attr($name); ?>"
                data-other-url="<?php echo esc_url((string) ($other['url'] ?? '')); ?>"
                data-other-avatar="<?php echo esc_url($avatar); ?>"
            >
                <span class="hw-messages__avatar-wrap">
                    <?php if ($avatar !== '') : ?>
                        <img class="hw-messages__avatar" src="<?php echo esc_url($avatar); ?>" alt="" width="44" height="44" loading="lazy" />
                    <?php else : ?>
                        <span class="hw-messages__avatar hw-messages__avatar--ph" aria-hidden="true"><?php echo esc_html(mb_strtoupper(mb_substr($name, 0, 1))); ?></span>
                    <?php endif; ?>
                    <?php if ($unread > 0) : ?>
                        <span class="hw-messages__avatar-dot" aria-hidden="true"></span>
                    <?php endif; ?>
                </span>
                <span class="hw-messages__thread-copy">
                    <span class="hw-messages__thread-top">
                        <strong class="hw-messages__thread-name"><?php echo esc_html($name); ?></strong>
                        <?php if ($time !== '') : ?>
                            <time class="hw-messages__thread-time" datetime="<?php echo esc_attr((string) ($thread['last_message_at'] ?? '')); ?>"><?php echo esc_html($time); ?></time>
                        <?php endif; ?>
                    </span>
                    <?php if ($handle !== '') : ?>
                        <span class="hw-messages__thread-handle">@<?php echo esc_html($handle); ?></span>
                    <?php endif; ?>
                    <span class="hw-messages__thread-preview"><?php echo esc_html($preview !== '' ? $preview : __('No messages yet', 'default')); ?></span>
                </span>
                <?php if ($unread > 0) : ?>
                    <span class="hw-messages__badge"><?php echo esc_html($unread > 9 ? '9+' : (string) $unread); ?></span>
                <?php endif; ?>
            </button>
        </li>
        <?php
    }
}

if (!function_exists('hw_messages_shortcode_php')) {
    function hw_messages_shortcode_php() {
        $login_url = wp_login_url(function_exists('hw_messages_url') ? hw_messages_url() : home_url('/messages/'));
        $settings_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('settings', '/settings/') . '#privacy'
            : home_url('/settings/#privacy');
        $profile_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('profile', '/profile/')
            : home_url('/profile/');
        $communities_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('communities', '/communities/')
            : home_url('/communities/');

        if (!hw_social_messaging_enabled()) {
            ob_start();
            ?>
            <div class="hw-messages hw-messages--disabled" data-hw-messages>
                <div class="hw-messages__bloom" aria-hidden="true"></div>
                <div class="hw-messages__gate">
                    <p class="hw-messages__gate-kicker"><?php esc_html_e('Unavailable', 'default'); ?></p>
                    <h2 class="hw-messages__gate-title"><?php esc_html_e('Messages are offline', 'default'); ?></h2>
                    <p class="hw-messages__gate-copy"><?php esc_html_e('Private messaging is not available right now. Check back soon.', 'default'); ?></p>
                </div>
            </div>
            <?php
            return (string) ob_get_clean();
        }

        if (!is_user_logged_in()) {
            ob_start();
            ?>
            <div class="hw-messages hw-messages--gate" data-hw-messages>
                <div class="hw-messages__bloom" aria-hidden="true"></div>
                <header class="hw-messages__mast">
                    <div class="hw-messages__mast-copy">
                        <p class="hw-messages__kicker"><?php esc_html_e('Private conversations', 'default'); ?></p>
                        <h1 class="hw-messages__title"><?php esc_html_e('Messages', 'default'); ?></h1>
                        <p class="hw-messages__lede"><?php esc_html_e('Talk with friends and fellow readers — separate from public guestbook notes and story comments.', 'default'); ?></p>
                    </div>
                </header>
                <div class="hw-messages__gate">
                    <p class="hw-messages__gate-kicker"><?php esc_html_e('Sign in', 'default'); ?></p>
                    <h2 class="hw-messages__gate-title"><?php esc_html_e('Your inbox is waiting', 'default'); ?></h2>
                    <p class="hw-messages__gate-copy"><?php esc_html_e('Log in to read private threads and reply to friends.', 'default'); ?></p>
                    <a class="hw-messages__gate-cta" href="<?php echo esc_url($login_url); ?>"><?php esc_html_e('Log in', 'default'); ?></a>
                </div>
            </div>
            <?php
            return (string) ob_get_clean();
        }

        $uid = get_current_user_id();
        $active_conv = isset($_GET['c']) ? absint(wp_unslash((string) $_GET['c'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable conversation deep-link query argument.
        $start_user = isset($_GET['u']) ? absint(wp_unslash((string) $_GET['u'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Profile Message deep-link.
        if ($start_user > 0 && $active_conv <= 0 && hw_dm_can_message($uid, $start_user, false)) {
            $conv = hw_dm_conversation_find_or_create($uid, $start_user);
            if ($conv) {
                $active_conv = (int) $conv['id'];
            }
        }
        $threads = hw_dm_threads_for_user($uid);
        $unread_total = hw_dm_unread_count_for_user($uid);
        $reqs = function_exists('hw_social_friend_requests_list') ? hw_social_friend_requests_list($uid) : ['incoming' => [], 'outgoing' => []];
        $incoming = is_array($reqs['incoming'] ?? null) ? $reqs['incoming'] : [];
        $friends = function_exists('hw_social_friend_list') ? hw_social_friend_list($uid, 1, 6) : [];
        $nonce = wp_create_nonce('hw_story_nonce');
        $ajax = admin_url('admin-ajax.php');

        ob_start();
        ?>
        <div
            class="hw-messages<?php echo $active_conv > 0 ? ' hw-messages--conv-open' : ''; ?>"
            data-hw-messages
            data-active-conv="<?php echo esc_attr((string) $active_conv); ?>"
            data-nonce="<?php echo esc_attr($nonce); ?>"
            data-ajax="<?php echo esc_url($ajax); ?>"
        >
            <div class="hw-messages__bloom" aria-hidden="true"></div>

            <header class="hw-messages__mast">
                <div class="hw-messages__mast-copy">
                    <p class="hw-messages__kicker"><?php esc_html_e('Private conversations', 'default'); ?></p>
                    <h1 class="hw-messages__title"><?php esc_html_e('Messages', 'default'); ?></h1>
                    <p class="hw-messages__lede"><?php esc_html_e('Talk with friends and fellow readers — separate from public guestbook notes and story comments.', 'default'); ?></p>
                </div>
                <div class="hw-messages__mast-actions">
                    <span class="hw-messages__unread-pill" data-hw-messages-unread-pill<?php echo $unread_total > 0 ? '' : ' hidden'; ?>>
                        <span data-hw-messages-unread-count><?php echo esc_html((string) $unread_total); ?></span>
                        <?php esc_html_e('unread', 'default'); ?>
                    </span>
                    <?php if ($incoming) : ?>
                        <button type="button" class="hw-messages__requests-btn" data-hw-messages-requests>
                            <?php
                            echo esc_html(sprintf(
                                /* translators: %d: pending friend request count */
                                _n('%d request', '%d requests', count($incoming), 'default'),
                                count($incoming)
                            ));
                            ?>
                        </button>
                    <?php endif; ?>
                    <a class="hw-messages__settings-link" href="<?php echo esc_url($settings_url); ?>"><?php esc_html_e('DM privacy', 'default'); ?></a>
                </div>
            </header>

            <?php if ($incoming) : ?>
                <section class="hw-messages__requests-strip" aria-label="<?php esc_attr_e('Friend requests', 'default'); ?>">
                    <div class="hw-messages__requests-head">
                        <h2><?php esc_html_e('Friend requests', 'default'); ?></h2>
                        <p><?php esc_html_e('Accept to message each other when your privacy settings allow friends.', 'default'); ?></p>
                    </div>
                    <ul class="hw-messages__requests-list">
                        <?php foreach ($incoming as $req) : ?>
                            <li class="hw-messages__request-card" data-hw-request-user="<?php echo esc_attr((string) (int) ($req['id'] ?? 0)); ?>">
                                <div class="hw-messages__request-identity">
                                    <?php if (!empty($req['avatar'])) : ?>
                                        <img src="<?php echo esc_url((string) $req['avatar']); ?>" alt="" width="40" height="40" loading="lazy" />
                                    <?php endif; ?>
                                    <div>
                                        <strong><?php echo esc_html((string) ($req['name'] ?? '')); ?></strong>
                                        <?php if (!empty($req['url'])) : ?>
                                            <a class="hw-messages__request-profile" href="<?php echo esc_url((string) $req['url']); ?>"><?php esc_html_e('View profile', 'default'); ?></a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="hw-messages__request-actions">
                                    <button type="button" class="hw-messages__btn hw-btn hw-btn--primary hw-btn--small" data-hw-request-accept="<?php echo esc_attr((string) (int) ($req['id'] ?? 0)); ?>"><?php esc_html_e('Accept', 'default'); ?></button>
                                    <button type="button" class="hw-messages__btn hw-btn hw-btn--secondary hw-btn--small" data-hw-request-decline="<?php echo esc_attr((string) (int) ($req['id'] ?? 0)); ?>"><?php esc_html_e('Decline', 'default'); ?></button>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>

            <div class="hw-messages__hub">
                <aside class="hw-messages__sidebar" data-hw-messages-sidebar aria-label="<?php esc_attr_e('Conversations', 'default'); ?>">
                    <div class="hw-messages__sidebar-head">
                        <h2><?php esc_html_e('Conversations', 'default'); ?></h2>
                        <span class="hw-messages__sidebar-count"><?php echo esc_html((string) count($threads)); ?></span>
                    </div>

                    <?php if ($threads) : ?>
                        <ul class="hw-messages__thread-list" data-hw-messages-threads>
                            <?php foreach ($threads as $thread) :
                                hw_messages_render_thread_button($thread, $active_conv);
                            endforeach; ?>
                        </ul>
                    <?php else : ?>
                        <div class="hw-messages__sidebar-empty">
                            <div class="hw-messages__sidebar-empty-icon" aria-hidden="true"></div>
                            <h3><?php esc_html_e('No conversations yet', 'default'); ?></h3>
                            <p><?php esc_html_e('Visit someone’s profile and tap Message to start a private thread.', 'default'); ?></p>
                            <?php if ($friends) : ?>
                                <p class="hw-messages__sidebar-hint"><?php esc_html_e('Your friends:', 'default'); ?></p>
                                <ul class="hw-messages__friend-chips">
                                    <?php foreach ($friends as $friend) : ?>
                                        <li>
                                            <a class="hw-messages__friend-chip" href="<?php echo esc_url(add_query_arg('u', (int) ($friend['id'] ?? 0), function_exists('hw_messages_url') ? hw_messages_url() : home_url('/messages/'))); ?>">
                                                <?php if (!empty($friend['avatar'])) : ?>
                                                    <img src="<?php echo esc_url((string) $friend['avatar']); ?>" alt="" width="28" height="28" loading="lazy" />
                                                <?php endif; ?>
                                                <span><?php echo esc_html((string) ($friend['name'] ?? '')); ?></span>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </aside>

                <section class="hw-messages__pane<?php echo $active_conv > 0 ? ' is-open' : ''; ?>" data-hw-messages-pane>
                    <div class="hw-messages__pane-empty" data-hw-messages-empty>
                        <div class="hw-messages__pane-empty-icon" aria-hidden="true"></div>
                        <p class="hw-messages__pane-empty-kicker"><?php esc_html_e('Your hearthside chat', 'default'); ?></p>
                        <h2><?php esc_html_e('Select a conversation', 'default'); ?></h2>
                        <p><?php esc_html_e('Pick a thread on the left, or message a friend from their profile.', 'default'); ?></p>
                        <div class="hw-messages__pane-empty-actions">
                            <a class="hw-messages__btn hw-btn hw-btn--primary" href="<?php echo esc_url($profile_url); ?>"><?php esc_html_e('Browse profiles', 'default'); ?></a>
                            <a class="hw-messages__btn hw-btn hw-btn--secondary" href="<?php echo esc_url($communities_url); ?>"><?php esc_html_e('Join communities', 'default'); ?></a>
                        </div>
                    </div>

                    <div class="hw-messages__conversation" data-hw-messages-conversation<?php echo $active_conv > 0 ? '' : ' hidden'; ?>>
                        <header class="hw-messages__conv-head" data-hw-messages-conv-head>
                            <button type="button" class="hw-messages__back" data-hw-messages-back aria-label="<?php esc_attr_e('Back to conversations', 'default'); ?>">
                                <?php echo function_exists('hw_icon') ? hw_icon('arrow-left', 'hw-messages__icon') : '<span aria-hidden="true">←</span>'; ?>
                            </button>
                            <div class="hw-messages__conv-identity" data-hw-messages-conv-identity></div>
                        </header>
                        <div class="hw-messages__scroll" data-hw-messages-scroll role="log" aria-live="polite" aria-relevant="additions"></div>
                        <form class="hw-messages__composer" data-hw-messages-composer>
                            <label class="screen-reader-text" for="hw-messages-body"><?php esc_html_e('Message', 'default'); ?></label>
                            <div class="hw-messages__composer-field">
                                <textarea id="hw-messages-body" name="body" rows="1" maxlength="<?php echo esc_attr((string) HW_DM_BODY_MAX); ?>" placeholder="<?php esc_attr_e('Write a message…', 'default'); ?>"></textarea>
                            </div>
                            <button type="submit" class="hw-messages__send hw-btn hw-btn--icon hw-btn--primary" aria-label="<?php esc_attr_e('Send message', 'default'); ?>">
                                <?php echo function_exists('hw_icon') ? hw_icon('send', 'hw-messages__icon') : '<span aria-hidden="true">→</span>'; ?>
                                <span class="screen-reader-text"><?php esc_html_e('Send', 'default'); ?></span>
                            </button>
                        </form>
                    </div>
                </section>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

