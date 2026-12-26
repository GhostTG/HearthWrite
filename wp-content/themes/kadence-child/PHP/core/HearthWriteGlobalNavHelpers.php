<?php
/**
 * Split module from HearthWriteGlobalNav.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * @return void
 */
function hw_render_global_nav() {
    if (!hw_global_nav_should_render()) {
        return;
    }
    $urls = hw_global_nav_urls();
    $user_id = get_current_user_id();
    $logged_in = $user_id > 0;
    $notif_count = hw_global_nav_notification_count($user_id);
    $dm_count = hw_global_nav_dm_unread_count_cached($user_id);
    $write_url = hw_global_nav_write_url();
    $studio_nav_url = hw_global_nav_studio_url();
    $nav_display_mode = (function_exists('hw_profile_display_mode_get') && $user_id > 0)
        ? hw_profile_display_mode_get($user_id)
        : 'reader';

    $social_items = [];
    if (hw_communities_visible()) {
        $social_items[] = ['label' => __('Communities', 'default'), 'path' => '/communities/', 'slug' => 'communities', 'url' => $urls['communities']];
    }
    $social_items[] = ['label' => __('Jobs Board', 'default'), 'path' => '/job-board/', 'slug' => 'job-board', 'url' => $urls['job_board']];
    $social_active = hw_global_nav_any_active($social_items) || hw_global_nav_is_active('/social/', 'social');

    $more_items = [
        ['label' => __('Weekly Prompts', 'default'), 'path' => '/writing-arena/', 'slug' => 'contests', 'url' => $urls['contests']],
        ['label' => __('Guidebook', 'default'), 'path' => '/guidebook/', 'slug' => 'guidebook', 'url' => $urls['guidebook']],
        ['label' => __('Founding Authors', 'default'), 'path' => '/founding-authors/', 'slug' => 'founding-authors', 'url' => $urls['founding_authors']],
        ['label' => __('Affiliates', 'default'), 'path' => '/affiliates/', 'slug' => 'affiliates', 'url' => $urls['affiliates']],
        ['label' => __('Suggestions', 'default'), 'path' => '/suggestions/', 'slug' => 'suggestions', 'url' => $urls['suggestions']],
    ];
    $more_active = hw_global_nav_any_active($more_items) || hw_global_nav_is_active('/premium/', 'premium');

    $display_name = $logged_in ? wp_get_current_user()->display_name : __('Guest', 'default');
    $role_label = hw_global_nav_user_role_label($user_id);
    $monogram = hw_global_nav_monogram($display_name);
    $profile_url = $logged_in ? $urls['profile'] : $urls['login'];

    $theme_scheme = function_exists('hw_ui_scheme_current') ? hw_ui_scheme_current() : 'dark';
    $theme_dark = $theme_scheme !== 'light';
    $theme_cookie_path = defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/';

    $home_on = hw_global_nav_is_active('/', '');
    $explore_on = hw_global_nav_is_active('/explore/', 'explore');
    $collections_on = hw_global_nav_is_active('/collections/', 'collections');
    $library_on = hw_global_nav_is_active('/library/', 'library');
    $shop_on = hw_global_nav_is_active('/cosmetics/', 'cosmetics');

    $switch_class = $theme_dark ? 'wnav-switch is-night' : 'wnav-switch is-day';
    ?>
    <header class="wnav wnav--c hw-site-header" data-hw-global-nav role="banner">
        <div class="wnav-bar">
            <div class="wnav-top" aria-hidden="true"></div>
            <div class="wnav-face" aria-hidden="true"></div>
            <div class="wnav-inner">
                <button
                    type="button"
                    class="wnav-menu-btn"
                    data-hw-nav-menu-toggle
                    aria-expanded="false"
                    aria-label="<?php esc_attr_e('Open menu', 'default'); ?>"
                >
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M5 7h14M5 12h14M5 17h14"/></svg>
                </button>
                <a class="wnav-logo" href="<?php echo esc_url($urls['home']); ?>" aria-label="<?php esc_attr_e('HearthWrite home', 'default'); ?>">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><defs><linearGradient id="hw-nav-lg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--hw-rp-b1)"/><stop offset="1" stop-color="var(--hw-rp-b2)"/></linearGradient></defs><path fill="url(#hw-nav-lg)" d="M12 2c.8 4 6 6.2 6 11.6A6 6 0 0 1 12 19.6a6 6 0 0 1-6-6c0-2.8 1.6-4.2 2.8-5.8.4 2 1.2 3 2.2 3.5C10.6 8 11 5 12 2z"/><path fill="none" stroke="url(#hw-nav-lg)" stroke-width="1.6" d="M4 21.5h16"/></svg>
                    HearthWrite
                </a>
                <nav class="wnav-nav" aria-label="<?php esc_attr_e('Primary', 'default'); ?>">
                    <a href="<?php echo esc_url($urls['explore']); ?>" class="<?php echo $explore_on ? 'on' : ''; ?>" <?php echo $explore_on ? 'aria-current="page"' : ''; ?>><?php esc_html_e('Explore', 'default'); ?></a>
                    <a href="<?php echo esc_url($urls['collections']); ?>" class="<?php echo $collections_on ? 'on' : ''; ?>" <?php echo $collections_on ? 'aria-current="page"' : ''; ?>><?php esc_html_e('Collections', 'default'); ?></a>
                    <a href="<?php echo esc_url($urls['library']); ?>" class="<?php echo $library_on ? 'on' : ''; ?>" <?php echo $library_on ? 'aria-current="page"' : ''; ?>><?php esc_html_e('Library', 'default'); ?></a>
                    <a href="<?php echo esc_url($urls['cosmetics']); ?>" class="<?php echo $shop_on ? 'on' : ''; ?>" <?php echo $shop_on ? 'aria-current="page"' : ''; ?>><?php esc_html_e('Shop', 'default'); ?></a>
                    <?php if (hw_communities_visible()) : ?>
                    <div class="wnav-item" data-hw-nav-menu data-hw-nav-menu-mode="toggle">
                        <a
                            href="#social"
                            class="has-menu<?php echo $social_active ? ' on' : ''; ?>"
                            data-hw-nav-menu-trigger
                            aria-expanded="false"
                            aria-haspopup="true"
                        ><?php esc_html_e('Social', 'default'); ?><svg class="caret" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="8" cy="8" r="6.6"/><path d="M5.6 7l2.4 2.4L10.4 7"/></svg></a>
                        <div class="wnav-flyout" data-hw-nav-menu-panel role="menu" aria-label="<?php esc_attr_e('Social', 'default'); ?>" hidden>
                            <div class="wnav-flyout-lip" aria-hidden="true"></div>
                            <div class="wnav-flyout-body">
                                <?php foreach ($social_items as $item) :
                                    $active = hw_global_nav_is_active($item['path'], $item['slug']);
                                    $item_url = !empty($item['url']) ? $item['url'] : home_url($item['path']);
                                    ?>
                                    <a href="<?php echo esc_url($item_url); ?>" role="menuitem" class="<?php echo $active ? 'on' : ''; ?>"><?php echo esc_html($item['label']); ?></a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <?php else :
                        $job_board_on = hw_global_nav_is_active('/job-board/', 'job-board');
                        ?>
                        <a href="<?php echo esc_url($urls['job_board']); ?>" class="<?php echo $job_board_on ? 'on' : ''; ?>" <?php echo $job_board_on ? 'aria-current="page"' : ''; ?>><?php esc_html_e('Jobs Board', 'default'); ?></a>
                    <?php endif; ?>
                    <div class="wnav-item" data-hw-nav-menu data-hw-nav-menu-mode="toggle">
                        <a
                            href="#more"
                            class="has-menu<?php echo $more_active ? ' on' : ''; ?>"
                            data-hw-nav-menu-trigger
                            aria-expanded="false"
                            aria-haspopup="true"
                        ><?php esc_html_e('More', 'default'); ?><svg class="caret" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="8" cy="8" r="6.6"/><path d="M5.6 7l2.4 2.4L10.4 7"/></svg></a>
                        <div class="wnav-flyout" data-hw-nav-menu-panel role="menu" aria-label="<?php esc_attr_e('More', 'default'); ?>" hidden>
                            <div class="wnav-flyout-lip" aria-hidden="true"></div>
                            <div class="wnav-flyout-body">
                                <?php foreach ($more_items as $item) :
                                    $active = hw_global_nav_is_active($item['path'], $item['slug']);
                                    $item_url = !empty($item['url']) ? $item['url'] : home_url($item['path']);
                                    ?>
                                    <a href="<?php echo esc_url($item_url); ?>" role="menuitem" class="<?php echo $active ? 'on' : ''; ?>"><?php echo esc_html($item['label']); ?></a>
                                <?php endforeach; ?>
                                <div class="wnav-flyout-rule" role="separator"></div>
                                <?php if (function_exists('hw_premium_nav_enabled') && hw_premium_nav_enabled()) : ?>
                                    <a href="<?php echo esc_url($urls['premium']); ?>" role="menuitem"><?php esc_html_e('Premium', 'default'); ?></a>
                                <?php else : ?>
                                    <a href="<?php echo esc_url($urls['premium']); ?>" role="menuitem" class="soon"><?php esc_html_e('Premium (Soon)', 'default'); ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </nav>
                <div class="wnav-tools">
                    <?php
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hw_global_nav_render_search_shell() escapes all dynamic values internally.
                    echo hw_global_nav_render_search_shell([
                        'search_url' => $urls['explore'],
                        'input_id'   => 'hw-global-nav-search-input',
                        'preview_id' => 'hw-global-nav-search-preview',
                    ]);
                    ?>
                    <a class="btn write" href="<?php echo esc_url($write_url); ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M4 20l1-4L16 5l3 3L8 19z"/><path d="M14 7l3 3"/></svg>
                        <?php esc_html_e('Write', 'default'); ?>
                    </a>
                    <button
                        type="button"
                        class="<?php echo esc_attr($switch_class); ?>"
                        data-hw-wnav-switch
                        role="switch"
                        aria-checked="<?php echo $theme_dark ? 'true' : 'false'; ?>"
                        aria-label="<?php echo esc_attr($theme_dark ? __('Dark mode', 'default') : __('Light mode', 'default')); ?>"
                        title="<?php echo esc_attr($theme_dark ? __('Dark mode', 'default') : __('Light mode', 'default')); ?>"
                        data-auth="<?php echo $logged_in ? 'user' : 'guest'; ?>"
                        data-cookie-path="<?php echo esc_attr($theme_cookie_path); ?>"
                    >
                        <span class="wnav-switch-ico sun" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3.25"/><path d="M12 3.2v1.8M12 19v1.8M3.2 12h1.8M19 12h1.8M5.6 5.6l1.3 1.3M17.1 17.1l1.3 1.3M5.6 18.4l1.3-1.3M17.1 6.9l1.3-1.3"/></svg></span>
                        <span class="wnav-switch-ico moon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15.3 4.4a7.7 7.7 0 1 0 4.3 10.7 6 6 0 0 1-4.3-10.7z"/></svg></span>
                        <i class="wnav-switch-knob" aria-hidden="true"></i>
                    </button>
                    <?php if ($logged_in) : ?>
                    <div class="wnav-notif">
                        <button
                            type="button"
                            class="wnav-ib bell<?php echo $notif_count > 0 ? ' has-unread' : ''; ?>"
                            data-hw-nav-notif-toggle
                            aria-expanded="false"
                            aria-controls="hw-global-nav-notif-menu"
                            aria-label="<?php esc_attr_e('Notifications', 'default'); ?>"
                        >
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><path d="M6 9.5a6 6 0 1 1 12 0c0 4 1.2 5.2 1.8 6H4.2C4.8 14.7 6 13.5 6 9.5Z"/><path d="M10 18.5a2 2 0 0 0 4 0"/></svg>
                            <i aria-hidden="true"></i>
                        </button>
                        <div
                            id="hw-global-nav-notif-menu"
                            class="wnav-flyout wnav-flyout--notif"
                            data-hw-nav-notif-menu
                            role="dialog"
                            aria-label="<?php esc_attr_e('Recent notifications', 'default'); ?>"
                            hidden
                        >
                            <div class="wnav-flyout-lip" aria-hidden="true"></div>
                            <div class="wnav-flyout-body">
                                <div class="hw-global-nav__notif-head">
                                    <div class="hw-global-nav__notif-heading">
                                        <span class="hw-global-nav__notif-title"><?php esc_html_e('Notifications', 'default'); ?></span>
                                        <?php if ($notif_count > 0) : ?>
                                            <span class="hw-global-nav__notif-unread" data-hw-nav-notif-unread>
                                                <span aria-hidden="true"><?php echo esc_html(number_format_i18n($notif_count)); ?></span>
                                                <span class="screen-reader-text"><?php echo esc_html(sprintf(_n('%d unread', '%d unread', $notif_count, 'default'), $notif_count)); ?></span>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <button type="button" class="hw-global-nav__notif-mark-all" data-hw-nav-notif-mark-all<?php echo $notif_count <= 0 ? ' hidden' : ''; ?>><?php esc_html_e('Mark all read', 'default'); ?></button>
                                </div>
                                <?php
                                $recent_notifs = function_exists('hw_notifications_list_recent')
                                    ? hw_notifications_list_recent($user_id, 8)
                                    : [];
                                ?>
                                <div class="hw-global-nav__notif-well">
                                    <?php if (!$recent_notifs) : ?>
                                        <div class="hw-global-nav__notif-empty">
                                            <span class="hw-global-nav__notif-empty-ico" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M6 9.5a6 6 0 1 1 12 0c0 4 1.2 5.2 1.8 6H4.2C4.8 14.7 6 13.5 6 9.5Z"/><path d="M10 18.5a2 2 0 0 0 4 0"/></svg>
                                            </span>
                                            <span class="hw-global-nav__notif-empty-title"><?php esc_html_e('No notifications yet', 'default'); ?></span>
                                        </div>
                                    <?php else : ?>
                                        <ul class="hw-global-nav__notif-list" role="list">
                                            <?php foreach ($recent_notifs as $notif_row) :
                                                $summary = function_exists('hw_notifications_nav_item_summary')
                                                    ? hw_notifications_nav_item_summary($notif_row)
                                                    : null;
                                                if (!$summary) {
                                                    continue;
                                                }
                                                $item_url = esc_url($summary['url']);
                                                $cover_url = isset($summary['cover_url']) ? esc_url((string) $summary['cover_url']) : '';
                                                ?>
                                                <li class="hw-global-nav__notif-item<?php echo !empty($summary['unread']) ? ' is-unread' : ''; ?>">
                                                    <?php if ($item_url !== '') : ?>
                                                        <a class="hw-global-nav__notif-row" href="<?php echo $item_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>">
                                                    <?php else : ?>
                                                        <div class="hw-global-nav__notif-row">
                                                    <?php endif; ?>
                                                        <span class="hw-global-nav__notif-dot" aria-hidden="true"></span>
                                                        <span class="hw-global-nav__notif-media" aria-hidden="true">
                                                            <?php if ($cover_url !== '') : ?>
                                                                <span class="hw-global-nav__notif-cover"><img src="<?php echo $cover_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>" alt="" width="30" height="45" loading="lazy" decoding="async"></span>
                                                            <?php else : ?>
                                                                <span class="hw-global-nav__notif-ico"><?php echo function_exists('hw_icon') ? hw_icon($summary['icon']) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted icon renderer. ?></span>
                                                            <?php endif; ?>
                                                        </span>
                                                        <span class="hw-global-nav__notif-copy">
                                                            <span class="hw-global-nav__notif-meta">
                                                                <span class="hw-global-nav__notif-kind"><?php echo esc_html($summary['kind']); ?></span>
                                                                <?php if ($summary['time_label'] !== '') : ?>
                                                                    <time class="hw-global-nav__notif-time" datetime="<?php echo esc_attr(mysql2date('c', $notif_row['created_at'], false)); ?>"><?php echo esc_html($summary['time_label']); ?></time>
                                                                <?php endif; ?>
                                                            </span>
                                                            <strong class="hw-global-nav__notif-item-title"><?php echo esc_html($summary['title']); ?></strong>
                                                            <?php if ($summary['detail'] !== '' && $summary['detail'] !== $summary['title']) : ?>
                                                                <span class="hw-global-nav__notif-detail"><?php echo esc_html($summary['detail']); ?></span>
                                                            <?php endif; ?>
                                                        </span>
                                                    <?php if ($item_url !== '') : ?>
                                                        </a>
                                                    <?php else : ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </div>
                                <div class="hw-global-nav__notif-foot">
                                    <a class="hw-global-nav__notif-view-all" href="<?php echo esc_url($urls['notifications']); ?>">
                                        <span><?php esc_html_e('View all notifications', 'default'); ?></span>
                                        <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 8h9M8.5 4l4 4-4 4"/></svg>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if (!$logged_in) : ?>
                    <div class="wnav-auth-guest">
                        <a class="wnav-auth-link" href="<?php echo esc_url($urls['login']); ?>"><?php esc_html_e('Log in', 'default'); ?></a>
                        <a class="wnav-auth-cta" href="<?php echo esc_url($urls['register']); ?>"><?php esc_html_e('Sign up', 'default'); ?></a>
                    </div>
                    <?php else : ?>
                    <?php
                    $nav_uid = get_current_user_id();
                    $nav_avatar_url = ($nav_uid > 0) ? (string) get_avatar_url($nav_uid, ['size' => 72]) : '';
                    $nav_frame_html = ($nav_uid > 0 && function_exists('hw_cosmetics_render_frame')) ? hw_cosmetics_render_frame($nav_uid) : '';
                    $nav_av_classes = 'wnav-av'
                        . ($nav_avatar_url !== '' ? ' has-avatar' : '')
                        . ($nav_frame_html !== '' ? ' has-cosmetic-frame' : '');
                    $nav_acc_ava_classes = 'wnav-acc-ava'
                        . ($nav_avatar_url !== '' ? ' has-avatar' : '')
                        . ($nav_frame_html !== '' ? ' has-cosmetic-frame' : '');
                    ?>
                    <div class="wnav-account">
                        <button
                            type="button"
                            class="<?php echo esc_attr($nav_av_classes); ?>"
                            data-hw-nav-account-toggle
                            data-hw-nav-account-menu="hw-global-nav-account-menu"
                            <?php echo $logged_in ? '' : ' data-hw-phone-login="' . esc_url($urls['login']) . '"'; ?>
                            aria-expanded="false"
                            aria-controls="hw-global-nav-account-menu"
                            aria-label="<?php echo esc_attr($logged_in ? __('Open account menu', 'default') : __('Sign in', 'default')); ?>"
                        >
                            <?php if ($nav_avatar_url !== '') : ?>
                                <span class="wnav-av__in"><img src="<?php echo esc_url($nav_avatar_url); ?>" alt="" width="36" height="36" loading="eager" decoding="async" /></span>
                                <?php echo $nav_frame_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <?php else : ?>
                                <?php echo esc_html($monogram); ?>
                            <?php endif; ?>
                        </button>
                        <div id="hw-global-nav-account-menu" class="wnav-flyout" data-hw-nav-account-menu role="menu" aria-label="<?php esc_attr_e('Account', 'default'); ?>" hidden>
                            <div class="wnav-flyout-lip" aria-hidden="true"></div>
                            <div class="wnav-flyout-body">
                                <div class="wnav-acc-head">
                                    <span class="<?php echo esc_attr($nav_acc_ava_classes); ?>" aria-hidden="true">
                                        <?php if ($nav_avatar_url !== '') : ?>
                                            <span class="wnav-av__in"><img src="<?php echo esc_url($nav_avatar_url); ?>" alt="" width="44" height="44" loading="lazy" decoding="async" /></span>
                                            <?php echo $nav_frame_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        <?php else : ?>
                                            <?php echo esc_html($monogram); ?>
                                        <?php endif; ?>
                                    </span>
                                    <div>
                                        <span class="wnav-acc-name"><?php echo esc_html($display_name); ?></span>
                                        <span class="wnav-acc-role"><?php echo esc_html($role_label); ?></span>
                                        <?php if ($logged_in) : ?>
                                            <a class="wnav-acc-profile" href="<?php echo esc_url($profile_url); ?>"><?php esc_html_e('view full profile', 'default'); ?></a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php if ($logged_in) : ?>
                                    <div class="wnav-mode" data-hw-nav-mode-switch data-mode="<?php echo esc_attr($nav_display_mode); ?>" role="group" aria-label="<?php esc_attr_e('Profile display', 'default'); ?>">
                                        <button type="button" class="<?php echo $nav_display_mode === 'reader' ? 'is-on' : ''; ?>" data-hw-nav-mode="reader" aria-pressed="<?php echo $nav_display_mode === 'reader' ? 'true' : 'false'; ?>"><?php esc_html_e('Reader', 'default'); ?></button>
                                        <button type="button" class="<?php echo $nav_display_mode === 'author' ? 'is-on' : ''; ?>" data-hw-nav-mode="author" aria-pressed="<?php echo $nav_display_mode === 'author' ? 'true' : 'false'; ?>"><?php esc_html_e('Author', 'default'); ?></button>
                                    </div>
                                <?php endif; ?>
                                <a class="wnav-acc-link" href="<?php echo esc_url(isset($urls['wallet']) ? $urls['wallet'] : home_url('/wallet/')); ?>" role="menuitem"><span><strong><?php esc_html_e('Wallet', 'default'); ?></strong><small><?php esc_html_e('Embers, Wisps & payouts', 'default'); ?></small></span></a>
                                <a class="wnav-acc-link" href="<?php echo esc_url($urls['settings']); ?>" role="menuitem"><span><strong><?php esc_html_e('Settings', 'default'); ?></strong><small><?php esc_html_e('Account, privacy & preferences', 'default'); ?></small></span></a>
                                <a class="wnav-acc-link" href="<?php echo esc_url($urls['library']); ?>" role="menuitem"><span><strong><?php esc_html_e('Library', 'default'); ?></strong><small><?php esc_html_e('Your stories, collections & history', 'default'); ?></small></span></a>
                                <div class="wnav-flyout-rule" role="separator"></div>
                                <a class="wnav-acc-link" href="<?php echo esc_url($urls['appearance']); ?>" role="menuitem"><span><strong><?php esc_html_e('Appearance', 'default'); ?></strong><small><?php esc_html_e('Theme while you are logged in', 'default'); ?></small></span></a>
                                <?php if ($logged_in) : ?>
                                    <a class="wnav-acc-link" href="<?php echo esc_url($studio_nav_url); ?>" role="menuitem"><span><strong><?php esc_html_e('Writing Studio', 'default'); ?></strong><small><?php esc_html_e('Create, manage & grow your stories', 'default'); ?></small></span></a>
                                <?php endif; ?>
                                <div class="wnav-flyout-rule" role="separator"></div>
                                <?php if ($logged_in) : ?>
                                    <a class="wnav-acc-foot" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>" role="menuitem"><?php esc_html_e('Log out', 'default'); ?></a>
                                <?php else : ?>
                                    <a class="wnav-acc-foot" href="<?php echo esc_url($urls['login']); ?>" role="menuitem"><?php esc_html_e('Sign in', 'default'); ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="wnav-sheet" data-hw-nav-mobile hidden>
                <div class="wnav-sheet-backdrop" data-hw-nav-mobile-close tabindex="-1" aria-hidden="true"></div>
                <div class="wnav-sheet-panel" role="dialog" aria-modal="true" tabindex="-1" aria-label="<?php esc_attr_e('Site menu', 'default'); ?>">
                    <div class="wnav-flyout-lip" aria-hidden="true"></div>
                    <div class="wnav-sheet-body">
                        <div class="wnav-sheet-head">
                            HearthWrite
                            <button type="button" class="wnav-sheet-close" data-hw-nav-mobile-close aria-label="<?php esc_attr_e('Close menu', 'default'); ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                            </button>
                        </div>
                        <nav class="wnav-sheet-nav" aria-label="<?php esc_attr_e('Site menu', 'default'); ?>">
                            <a href="<?php echo esc_url($urls['explore']); ?>" class="<?php echo $explore_on ? 'on' : ''; ?>"><?php esc_html_e('Explore', 'default'); ?></a>
                            <a href="<?php echo esc_url($urls['collections']); ?>" class="<?php echo $collections_on ? 'on' : ''; ?>"><?php esc_html_e('Collections', 'default'); ?></a>
                            <a href="<?php echo esc_url($urls['library']); ?>" class="<?php echo $library_on ? 'on' : ''; ?>"><?php esc_html_e('Library', 'default'); ?></a>
                            <a href="<?php echo esc_url($urls['cosmetics']); ?>" class="<?php echo $shop_on ? 'on' : ''; ?>"><?php esc_html_e('Shop', 'default'); ?></a>
                            <a href="<?php echo esc_url($write_url); ?>"><?php esc_html_e('Write', 'default'); ?></a>
                            <div class="wnav-flyout-rule"></div>
                            <?php foreach ($social_items as $item) :
                                $active = hw_global_nav_is_active($item['path'], $item['slug']);
                                $item_url = !empty($item['url']) ? $item['url'] : home_url($item['path']);
                                ?>
                                <a href="<?php echo esc_url($item_url); ?>" class="<?php echo $active ? 'on' : ''; ?>"><?php echo esc_html($item['label']); ?></a>
                            <?php endforeach; ?>
                            <div class="wnav-flyout-rule"></div>
                            <?php foreach ($more_items as $item) :
                                $active = hw_global_nav_is_active($item['path'], $item['slug']);
                                $item_url = !empty($item['url']) ? $item['url'] : home_url($item['path']);
                                ?>
                                <a href="<?php echo esc_url($item_url); ?>" class="<?php echo $active ? 'on' : ''; ?>"><?php echo esc_html($item['label']); ?></a>
                            <?php endforeach; ?>
                            <?php if (function_exists('hw_premium_nav_enabled') && hw_premium_nav_enabled()) : ?>
                                <a href="<?php echo esc_url($urls['premium']); ?>"><?php esc_html_e('Premium', 'default'); ?></a>
                            <?php else : ?>
                                <a href="<?php echo esc_url($urls['premium']); ?>" class="soon"><?php esc_html_e('Premium (Soon)', 'default'); ?></a>
                            <?php endif; ?>
                        </nav>
                        <?php if ($logged_in) : ?>
                            <a class="wnav-sheet-account" href="<?php echo esc_url($profile_url); ?>">
                                <span class="wnav-acc-ava" aria-hidden="true"><?php echo esc_html($monogram); ?></span>
                                <span><?php echo esc_html($display_name); ?><small><?php echo esc_html($role_label); ?></small></span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
        $phone_social_url = function_exists('hw_feed_page_url') ? hw_feed_page_url() : home_url('/social/');
        $phone_home_on = $home_on;
        $phone_explore_on = $explore_on;
        $phone_library_on = $library_on;
        $phone_social_on = hw_global_nav_is_active('/social/', 'social')
            || hw_global_nav_is_active('/communities/', 'communities')
            || hw_global_nav_is_active('/messages/', 'messages')
            || hw_global_nav_is_active('/notifications/', 'notifications');
        $phone_studio_url = $logged_in ? $studio_nav_url : $write_url;
        $phone_more_items = [
            ['label' => __('Writing Studio', 'default'), 'url' => $phone_studio_url, 'path' => '/studio/', 'slug' => 'studio', 'icon' => 'quill'],
            ['label' => __('Collections', 'default'), 'url' => $urls['collections'], 'path' => '/collections/', 'slug' => 'collections', 'icon' => 'layers'],
            ['label' => __('Shop', 'default'), 'url' => $urls['cosmetics'], 'path' => '/cosmetics/', 'slug' => 'cosmetics', 'icon' => 'sparkles'],
            ['label' => __('Weekly Prompts', 'default'), 'url' => $urls['contests'], 'path' => '/writing-arena/', 'slug' => 'contests', 'icon' => 'quill'],
            ['label' => __('Jobs Board', 'default'), 'url' => $urls['job_board'], 'path' => '/job-board/', 'slug' => 'job-board', 'icon' => 'pin'],
            ['label' => __('Guidebook', 'default'), 'url' => $urls['guidebook'], 'path' => '/guidebook/', 'slug' => 'guidebook', 'icon' => 'book'],
            ['label' => __('Suggestions', 'default'), 'url' => $urls['suggestions'], 'path' => '/suggestions/', 'slug' => 'suggestions', 'icon' => 'comment'],
        ];
        $phone_more_on = hw_global_nav_any_active($phone_more_items)
            || hw_global_nav_is_active('/creator-onboarding/', 'creator-onboarding');
        ?>
    </header>
    <?php
        /*
         * Phone tabbar must sit outside `.wnav` so header transforms never trap
         * position:fixed descendants. Flush 5-tab bar: Home, Explore, Library, Social, More.
         */
    ?>
    <nav class="hw-phone-tabbar" data-hw-phone-tabbar aria-label="<?php esc_attr_e('Primary', 'default'); ?>">
        <a class="hw-phone-tab<?php echo $phone_home_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($urls['home']); ?>" <?php echo $phone_home_on ? 'aria-current="page"' : ''; ?>>
            <?php echo hw_global_nav_icon('home', 'hw-phone-tab__icon'); ?>
            <span><?php esc_html_e('Home', 'default'); ?></span>
        </a>
        <a class="hw-phone-tab<?php echo $phone_explore_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($urls['explore']); ?>" <?php echo $phone_explore_on ? 'aria-current="page"' : ''; ?>>
            <?php echo hw_global_nav_icon('compass', 'hw-phone-tab__icon'); ?>
            <span><?php esc_html_e('Explore', 'default'); ?></span>
        </a>
        <a class="hw-phone-tab<?php echo $phone_library_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($urls['library']); ?>" <?php echo $phone_library_on ? 'aria-current="page"' : ''; ?>>
            <?php echo hw_global_nav_icon('book', 'hw-phone-tab__icon'); ?>
            <span><?php esc_html_e('Library', 'default'); ?></span>
        </a>
        <a class="hw-phone-tab<?php echo $phone_social_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($phone_social_url); ?>" <?php echo $phone_social_on ? 'aria-current="page"' : ''; ?>>
            <?php echo hw_global_nav_icon('users', 'hw-phone-tab__icon'); ?>
            <span><?php esc_html_e('Social', 'default'); ?></span>
            <?php if ($dm_count > 0) : ?>
                <span class="hw-phone-tab__badge"><?php echo esc_html($dm_count > 9 ? '9+' : (string) $dm_count); ?></span>
            <?php endif; ?>
        </a>
        <button type="button" class="hw-phone-tab<?php echo $phone_more_on ? ' is-active' : ''; ?>" data-hw-phone-more-toggle aria-expanded="false" aria-controls="hw-phone-more">
            <?php echo hw_global_nav_icon('more', 'hw-phone-tab__icon'); ?>
            <span><?php esc_html_e('More', 'default'); ?></span>
        </button>
    </nav>
    <div id="hw-phone-more" class="hw-phone-more" data-hw-phone-more hidden>
        <div class="hw-phone-more__backdrop" data-hw-phone-more-close tabindex="-1" aria-hidden="true"></div>
        <div class="hw-phone-more__sheet" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('More', 'default'); ?>">
            <div class="hw-phone-more__head">
                <strong><?php esc_html_e('More', 'default'); ?></strong>
                <button type="button" class="hw-phone-more__close" data-hw-phone-more-close aria-label="<?php esc_attr_e('Close', 'default'); ?>"><?php echo hw_global_nav_icon('close', 'hw-global-nav__icon'); ?></button>
            </div>
            <div class="hw-phone-more__theme-bar">
                <button
                    type="button"
                    class="hw-phone-more__theme-btn"
                    data-hw-phone-theme-toggle
                    aria-pressed="<?php echo $theme_dark ? 'true' : 'false'; ?>"
                >
                    <span class="hw-phone-more__theme-ico" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15.3 4.4a7.7 7.7 0 1 0 4.3 10.7 6 6 0 0 1-4.3-10.7z"/></svg>
                    </span>
                    <span data-hw-phone-theme-label><?php echo esc_html($theme_dark ? __('Switch to Light theme', 'default') : __('Switch to Dark theme', 'default')); ?></span>
                </button>
            </div>
            <ul class="hw-phone-more__list">
                <?php foreach ($phone_more_items as $phone_more_item) :
                    $phone_item_on = hw_global_nav_is_active($phone_more_item['path'], $phone_more_item['slug']);
                    ?>
                    <li>
                        <a class="hw-phone-more__link<?php echo $phone_item_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($phone_more_item['url']); ?>">
                            <?php echo hw_global_nav_icon($phone_more_item['icon'], 'hw-phone-more__icon'); ?>
                            <span><?php echo esc_html($phone_more_item['label']); ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php
}
add_action('kadence_before_header', 'hw_render_global_nav', 5);

