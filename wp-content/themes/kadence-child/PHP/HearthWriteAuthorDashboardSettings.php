<?php
/**
 * Studio Settings — three clay trays into the shared Settings hub.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_settings_meta')) {
    /**
     * @param list<array{text:string,tone?:string}> $parts
     */
    function hw_ad_settings_meta(array $parts): string {
        $html = [];
        foreach ($parts as $part) {
            $text = trim((string) ($part['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $tone = sanitize_html_class((string) ($part['tone'] ?? ''));
            $html[] = $tone !== ''
                ? '<span class="is-' . esc_attr($tone) . '">' . esc_html($text) . '</span>'
                : '<span>' . esc_html($text) . '</span>';
        }
        return implode('<span class="hw-ad-settings__dot" aria-hidden="true">·</span>', $html);
    }
}

if (!function_exists('hw_ad_settings_visibility_label')) {
    function hw_ad_settings_visibility_label(string $visibility): string {
        $map = [
            'public' => __('Public', 'default'),
            'registered' => __('Members', 'default'),
            'private' => __('Only me', 'default'),
        ];
        return (string) ($map[$visibility] ?? __('Public', 'default'));
    }
}

if (!function_exists('hw_ad_settings_dm_label')) {
    function hw_ad_settings_dm_label(string $policy): string {
        $map = [
            'everyone' => __('Everyone', 'default'),
            'followers' => __('Followers', 'default'),
            'following' => __('People I follow', 'default'),
            'friends' => __('Friends', 'default'),
            'nobody' => __('Nobody', 'default'),
        ];
        return (string) ($map[$policy] ?? __('Friends', 'default'));
    }
}

if (!function_exists('hw_ad_settings_status_label')) {
    function hw_ad_settings_status_label(string $status): string {
        $map = [
            'active' => __('Active', 'default'),
            'paused' => __('Paused', 'default'),
            'pending_delete' => __('Pending delete', 'default'),
        ];
        return (string) ($map[$status] ?? __('Active', 'default'));
    }
}

if (!function_exists('hw_ad_settings_notification_meta')) {
    /**
     * @return list<array{text:string,tone?:string}>
     */
    function hw_ad_settings_notification_meta(int $user_id): array {
        if (!function_exists('hw_notifications_user_prefs') || !function_exists('hw_notifications_pref_catalog')) {
            return [];
        }
        $prefs = hw_notifications_user_prefs($user_id);
        $inapp_on = false;
        $email_on = false;
        foreach (hw_notifications_pref_catalog() as $key => $def) {
            if (empty($prefs[$key])) {
                continue;
            }
            if (($def['section'] ?? '') === 'email') {
                $email_on = true;
            } else {
                $inapp_on = true;
            }
        }
        return [
            ['text' => $inapp_on ? __('In-app: On', 'default') : __('In-app: Off', 'default')],
            ['text' => $email_on ? __('Email: On', 'default') : __('Email: Off', 'default')],
        ];
    }
}

if (!function_exists('hw_ad_settings_render_row')) {
    /**
     * @param array{icon:string,tone:string,title:string,meta:string,href:string,action:string,primary:bool} $row
     */
    function hw_ad_settings_render_row(array $row): void {
        $primary = !empty($row['primary']);
        ?>
        <div class="hw-studio-row hw-studio-draft">
            <span class="hw-studio-ico is-<?php echo esc_attr($row['tone']); ?>" aria-hidden="true"><?php echo hw_author_dashboard_icon($row['icon']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
            <div class="hw-studio-row__copy">
                <h3><?php echo esc_html($row['title']); ?></h3>
                <?php if ($row['meta'] !== '') : ?>
                    <p class="hw-ad-settings__meta"><?php echo $row['meta']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by hw_ad_settings_meta() ?></p>
                <?php endif; ?>
            </div>
            <a class="cbtn<?php echo $primary ? ' pri' : ''; ?>" href="<?php echo esc_url($row['href']); ?>"><?php echo esc_html($row['action']); ?></a>
        </div>
        <?php
    }
}

if (!function_exists('hw_ad_settings_render_tray')) {
    /**
     * @param array{title:string,rows:list<array{icon:string,tone:string,title:string,meta:string,href:string,action:string,primary:bool}>} $tray
     */
    function hw_ad_settings_render_tray(array $tray): void {
        ?>
        <section class="lib-slab hw-studio-slab">
            <header class="hw-studio-slab__head">
                <h2><?php echo esc_html($tray['title']); ?></h2>
            </header>
            <div class="md-well hw-studio-slab__well">
                <?php foreach ($tray['rows'] as $row) : ?>
                    <?php hw_ad_settings_render_row($row); ?>
                <?php endforeach; ?>
            </div>
        </section>
        <?php
    }
}

if (!function_exists('hw_author_dashboard_render_settings')) {
    function hw_author_dashboard_render_settings(int $user_id = 0): string {
        $user_id = absint($user_id) ?: get_current_user_id();
        $user = get_userdata($user_id);
        $settings = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('settings', '/settings/')
            : home_url('/settings/');
        $profile = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('profile', '/profile/')
            : home_url('/profile/');
        $notif = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('notifications', '/notifications/')
            : home_url('/notifications/');
        $panel = static function (string $slug, array $args = []) : string {
            if (function_exists('hw_author_dashboard_panel_url')) {
                return hw_author_dashboard_panel_url($slug, $args);
            }
            $args['hw_dashboard'] = $slug;
            return add_query_arg($args, home_url('/studio/'));
        };
        $email_ok = !function_exists('hw_account_email_is_verified') || hw_account_email_is_verified($user_id);
        $email = $user ? (string) $user->user_email : '';
        $privacy = function_exists('hw_account_privacy_get')
            ? hw_account_privacy_get($user_id)
            : ['visibility' => 'public', 'hide_reading' => false, 'dm_policy' => 'friends'];
        $content = function_exists('hw_account_content_prefs_get')
            ? hw_account_content_prefs_get($user_id)
            : ['show_mature' => true, 'blur_mature_covers' => true];
        $status = function_exists('hw_account_status') ? hw_account_status($user_id) : 'active';
        $cadence = function_exists('hw_story_art_notify_cadence')
            ? hw_story_art_notify_cadence($user_id)
            : 'immediate';
        $story_ids = function_exists('hw_ad_community_author_story_ids')
            ? hw_ad_community_author_story_ids($user_id)
            : [];
        $support_n = 0;
        $open_reports = function_exists('hw_ad_community_count_open_reports')
            ? hw_ad_community_count_open_reports($story_ids)
            : 0;
        if ($story_ids) {
            global $wpdb;
            $support_rows = $wpdb->get_results($wpdb->prepare(
                'SELECT post_id, meta_value FROM %i WHERE meta_key = %s AND post_id IN (' . implode(',', array_fill(0, count($story_ids), '%d')) . ')',
                ...array_merge([$wpdb->postmeta, 'hw_support_url'], $story_ids)
            ), ARRAY_A);
            $support_seen = [];
            if (is_array($support_rows)) {
                foreach ($support_rows as $support_row) {
                    if (!is_array($support_row)) {
                        continue;
                    }
                    $support_id = (int) ($support_row['post_id'] ?? 0);
                    if ($support_id <= 0 || array_key_exists($support_id, $support_seen)) {
                        continue;
                    }
                    $support_seen[$support_id] = (string) ($support_row['meta_value'] ?? '');
                }
            }
            foreach ($support_seen as $support_value) {
                $support_url = esc_url_raw(trim($support_value));
                if ($support_url !== '' && preg_match('#^https?://#i', $support_url)) {
                    $support_n++;
                }
            }
        }
        $account_id = function_exists('hw_stripe_connect_account_id')
            ? trim((string) hw_stripe_connect_account_id($user_id))
            : '';
        $payout_label = $account_id === ''
            ? __('Not connected', 'default')
            : __('Status unknown', 'default');
        $theme_key = function_exists('hw_ui_theme_get') ? hw_ui_theme_get($user_id) : 'ember';
        $theme_label = $theme_key;
        if (function_exists('hw_ui_theme_catalog')) {
            $catalog = hw_ui_theme_catalog();
            if (isset($catalog[$theme_key]['label'])) {
                $theme_label = (string) $catalog[$theme_key]['label'];
            }
        }
        $scheme = function_exists('hw_ui_scheme_get') ? hw_ui_scheme_get($user_id, $theme_key) : '';
        $scheme_label = $scheme === 'dark' ? __('Dark', 'default') : ($scheme === 'light' ? __('Light', 'default') : '');
        $unread = 0;
        if (function_exists('hw_notifications_unread_count')) {
            $unread = (int) hw_notifications_unread_count('user_' . $user_id);
        }
        $bio = $user ? trim((string) $user->description) : '';
        $messaging = function_exists('hw_social_messaging_enabled') && hw_social_messaging_enabled();

        $account = [
            [
                'icon' => 'lock',
                'tone' => $email_ok ? 'ok' : 'bad',
                'title' => __('Account security', 'default'),
                'meta' => hw_ad_settings_meta(array_values(array_filter([
                    $email !== '' ? ['text' => $email] : null,
                    ['text' => $email_ok ? __('Verified', 'default') : __('Unverified', 'default'), 'tone' => $email_ok ? 'ok' : 'bad'],
                ]))),
                'href' => $settings . '#account',
                'action' => __('Open', 'default'),
                'primary' => false,
            ],
            [
                'icon' => 'eye',
                'tone' => 'info',
                'title' => __('Privacy & content', 'default'),
                'meta' => hw_ad_settings_meta([
                    ['text' => sprintf(
                        /* translators: %s: profile visibility */
                        __('Profile: %s', 'default'),
                        hw_ad_settings_visibility_label((string) ($privacy['visibility'] ?? 'public'))
                    )],
                    ['text' => !empty($content['show_mature']) ? __('Mature: Shown', 'default') : __('Mature: Hidden', 'default')],
                    ['text' => !empty($content['blur_mature_covers']) ? __('Blur covers: On', 'default') : __('Blur covers: Off', 'default')],
                ]),
                'href' => $settings . '#privacy',
                'action' => __('Open', 'default'),
                'primary' => false,
            ],
        ];
        if ($messaging) {
            $account[] = [
                'icon' => 'mail',
                'tone' => 'gold',
                'title' => __('Direct messages', 'default'),
                'meta' => hw_ad_settings_meta([
                    ['text' => sprintf(
                        /* translators: %s: who can start a DM */
                        __('Who can DM: %s', 'default'),
                        hw_ad_settings_dm_label((string) ($privacy['dm_policy'] ?? 'friends'))
                    )],
                ]),
                'href' => $settings . '#privacy',
                'action' => __('Open', 'default'),
                'primary' => false,
            ];
        }
        $account[] = [
            'icon' => 'bell',
            'tone' => 'gold',
            'title' => __('Notification preferences', 'default'),
            'meta' => hw_ad_settings_meta(hw_ad_settings_notification_meta($user_id)),
            'href' => $settings . '#notifications',
            'action' => __('Open', 'default'),
            'primary' => false,
        ];
        $account[] = [
            'icon' => 'shield',
            'tone' => $status === 'active' ? 'muted' : 'bad',
            'title' => __('Pause & delete', 'default'),
            'meta' => hw_ad_settings_meta([
                ['text' => hw_ad_settings_status_label($status), 'tone' => $status === 'active' ? '' : 'bad'],
            ]),
            'href' => $settings . '#safety',
            'action' => __('Open', 'default'),
            'primary' => false,
        ];

        $boards = count($story_ids);
        $studio = [
            [
                'icon' => 'image',
                'tone' => 'ember',
                'title' => __('Fan art alerts', 'default'),
                'meta' => hw_ad_settings_meta([
                    ['text' => $cadence === 'digest' ? __('Daily digest', 'default') : __('On each submission', 'default')],
                ]),
                'href' => $panel('art'),
                'action' => __('Art', 'default'),
                'primary' => false,
            ],
            [
                'icon' => 'link',
                'tone' => 'info',
                'title' => __('Support links', 'default'),
                'meta' => hw_ad_settings_meta([
                    ['text' => sprintf(
                        /* translators: 1: stories with a support link, 2: story count */
                        __('%1$d of %2$d stories', 'default'),
                        $support_n,
                        $boards
                    )],
                ]),
                'href' => add_query_arg('hw_mono_tab', 'tips', $panel('monetization')),
                'action' => __('Monetization', 'default'),
                'primary' => false,
            ],
            [
                'icon' => 'money-bag',
                'tone' => 'gold',
                'title' => __('Creator payouts', 'default'),
                'meta' => hw_ad_settings_meta([
                    ['text' => $payout_label],
                ]),
                'href' => add_query_arg('hw_mono_tab', 'payouts', $panel('monetization')),
                'action' => __('Monetization', 'default'),
                'primary' => false,
            ],
            [
                'icon' => 'chat',
                'tone' => 'ember',
                'title' => __('Story boards', 'default'),
                'meta' => hw_ad_settings_meta([
                    ['text' => sprintf(
                        /* translators: %d: story discussion boards */
                        _n('%d board', '%d boards', $boards, 'default'),
                        $boards
                    )],
                    [
                        'text' => sprintf(
                            /* translators: %d: open community reports */
                            _n('%d open report', '%d open reports', $open_reports, 'default'),
                            $open_reports
                        ),
                        'tone' => $open_reports > 0 ? 'bad' : '',
                    ],
                ]),
                'href' => $panel('community'),
                'action' => __('Community', 'default'),
                'primary' => false,
            ],
        ];

        $profile_rows = [
            [
                'icon' => 'user',
                'tone' => 'ember',
                'title' => __('Author profile', 'default'),
                'meta' => hw_ad_settings_meta([
                    ['text' => $bio !== '' ? __('Bio on file', 'default') : __('No public bio', 'default')],
                ]),
                'href' => $profile . '#customize',
                'action' => __('Customize Profile', 'default'),
                'primary' => true,
            ],
            [
                'icon' => 'sun',
                'tone' => 'gold',
                'title' => __('Site appearance', 'default'),
                'meta' => hw_ad_settings_meta(array_values(array_filter([
                    ['text' => sprintf(
                        /* translators: %s: theme pack name */
                        __('Theme: %s', 'default'),
                        $theme_label
                    )],
                    $scheme_label !== '' ? ['text' => $scheme_label] : null,
                ]))),
                'href' => $settings . '#appearance',
                'action' => __('Open', 'default'),
                'primary' => false,
            ],
            [
                'icon' => 'bell',
                'tone' => 'info',
                'title' => __('Notification inbox', 'default'),
                'meta' => hw_ad_settings_meta([
                    [
                        'text' => sprintf(
                            /* translators: %d: unread notifications */
                            _n('%d unread', '%d unread', $unread, 'default'),
                            $unread
                        ),
                        'tone' => $unread > 0 ? 'info' : '',
                    ],
                ]),
                'href' => $notif,
                'action' => __('Open', 'default'),
                'primary' => false,
            ],
        ];

        ob_start();
        ?>
        <div class="hw-ad-settings">
            <div class="hw-ad-settings__actions" data-hw-studio-actions>
                <a class="cbtn" href="<?php echo esc_url($settings); ?>">
                    <?php echo hw_author_dashboard_icon('gear'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php esc_html_e('Open Settings hub', 'default'); ?>
                </a>
            </div>
            <?php if (!$email_ok) : ?>
                <section class="lib-slab hw-studio-slab">
                    <div class="md-well hw-studio-slab__well">
                        <?php
                        hw_ad_settings_render_row([
                            'icon' => 'warning',
                            'tone' => 'bad',
                            'title' => __('Your email is unverified', 'default'),
                            'meta' => hw_ad_settings_meta([
                                ['text' => $email !== '' ? $email : __('No email on file', 'default'), 'tone' => 'bad'],
                            ]),
                            'href' => $settings . '#account',
                            'action' => __('Verify email', 'default'),
                            'primary' => true,
                        ]);
                        ?>
                    </div>
                </section>
            <?php endif; ?>
            <div class="hw-ad-settings__grid">
                <?php hw_ad_settings_render_tray(['title' => __('Account', 'default'), 'rows' => $account]); ?>
                <div class="hw-ad-settings__side">
                    <?php hw_ad_settings_render_tray(['title' => __('Studio', 'default'), 'rows' => $studio]); ?>
                    <?php hw_ad_settings_render_tray(['title' => __('Profile & site', 'default'), 'rows' => $profile_rows]); ?>
                </div>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
