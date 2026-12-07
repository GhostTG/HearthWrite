<?php
/**
 * Notifications PHP chrome (inbox, prefs form, activity cards).
 * Loaded on PHP /notifications/ fallback, /profile/ activity, and /settings/.
 * Tables, fanout, prefs storage, and AJAX stay in HearthWriteNotifications.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_notifications_render_prefs_form')) {
    /**
     * Shared prefs form for Notifications inbox + Settings hub.
     *
     * @param array{id?:string,class?:string,show_heading?:bool} $args
     */
    function hw_notifications_render_prefs_form(array $args = []) {
        $user_id = get_current_user_id();
        if ($user_id <= 0 || !function_exists('hw_notifications_pref_catalog')) {
            return '';
        }
        $prefs = hw_notifications_user_prefs($user_id);
        $catalog = hw_notifications_pref_catalog();
        $form_id = sanitize_html_class((string) ($args['id'] ?? 'hw-notif-prefs'));
        $class = trim('hw-notifications__settings-form ' . (string) ($args['class'] ?? ''));
        $show_heading = array_key_exists('show_heading', $args) ? !empty($args['show_heading']) : true;
        $prefix = sanitize_html_class((string) ($args['id_prefix'] ?? $form_id));

        ob_start();
        ?>
        <form class="<?php echo esc_attr($class); ?>" data-hw-notif-settings-form id="<?php echo esc_attr($form_id); ?>" novalidate>
            <?php if ($show_heading) : ?>
                <header class="hw-notifications__settings-head">
                    <p class="hw-notifications__settings-kicker"><?php echo esc_html__('Preferences', 'default'); ?></p>
                    <h2 class="hw-notifications__settings-title"><?php echo esc_html__('Notification settings', 'default'); ?></h2>
                    <p class="hw-notifications__settings-lede"><?php echo esc_html__('Choose what reaches your inbox and email.', 'default'); ?></p>
                </header>
            <?php endif; ?>

            <fieldset class="hw-notifications__settings-group">
                <legend><?php echo esc_html__('In-app', 'default'); ?></legend>
                <?php foreach ($catalog as $pref_key => $pref_def) :
                    if (($pref_def['section'] ?? '') !== 'inapp') {
                        continue;
                    }
                    $checked = !empty($prefs[$pref_key]);
                    $input_id = $prefix . '-' . sanitize_html_class($pref_key);
                    ?>
                    <label class="hw-notifications__toggle" for="<?php echo esc_attr($input_id); ?>">
                        <span class="hw-notifications__toggle-copy">
                            <span class="hw-notifications__toggle-label"><?php echo esc_html($pref_def['label']); ?></span>
                            <span class="hw-notifications__toggle-desc"><?php echo esc_html($pref_def['desc']); ?></span>
                        </span>
                        <input
                            type="checkbox"
                            class="hw-notifications__toggle-input"
                            id="<?php echo esc_attr($input_id); ?>"
                            name="<?php echo esc_attr($pref_key); ?>"
                            value="1"
                            data-hw-notif-pref="<?php echo esc_attr($pref_key); ?>"
                            <?php checked($checked); ?>
                        >
                        <span class="hw-notifications__toggle-track" aria-hidden="true">
                            <span class="hw-notifications__toggle-thumb"></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </fieldset>

            <fieldset class="hw-notifications__settings-group">
                <legend><?php echo esc_html__('Email', 'default'); ?></legend>
                <?php foreach ($catalog as $pref_key => $pref_def) :
                    if (($pref_def['section'] ?? '') !== 'email') {
                        continue;
                    }
                    $checked = !empty($prefs[$pref_key]);
                    $input_id = $prefix . '-' . sanitize_html_class($pref_key);
                    ?>
                    <label class="hw-notifications__toggle" for="<?php echo esc_attr($input_id); ?>">
                        <span class="hw-notifications__toggle-copy">
                            <span class="hw-notifications__toggle-label"><?php echo esc_html($pref_def['label']); ?></span>
                            <span class="hw-notifications__toggle-desc"><?php echo esc_html($pref_def['desc']); ?></span>
                        </span>
                        <input
                            type="checkbox"
                            class="hw-notifications__toggle-input"
                            id="<?php echo esc_attr($input_id); ?>"
                            name="<?php echo esc_attr($pref_key); ?>"
                            value="1"
                            data-hw-notif-pref="<?php echo esc_attr($pref_key); ?>"
                            <?php checked($checked); ?>
                        >
                        <span class="hw-notifications__toggle-track" aria-hidden="true">
                            <span class="hw-notifications__toggle-thumb"></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </fieldset>

            <p class="hw-notifications__settings-status" data-hw-notif-settings-status role="status" aria-live="polite"></p>
        </form>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_notifications_card_view')) {
    /**
     * Presentation layer for inbox cards — separates headline, context, and accents.
     *
     * @param array<string,mixed> $payload
     * @param array{title:string,detail:string} $copy
     * @return array{
     *   headline:string,
     *   context:string,
     *   eyebrow:string,
     *   action:string,
     *   thumb_url:string,
     *   highlight:string
     * }
     */
    function hw_notifications_card_view($type, array $payload, array $meta, array $copy, $story_id = 0) {
        $type = sanitize_key((string) $type);
        $story_id = (int) $story_id;
        $headline = trim((string) ($copy['title'] ?? ''));
        $context = trim((string) ($copy['detail'] ?? ''));
        $story_title = trim((string) ($payload['story_title'] ?? ''));
        $thumb_url = '';
        $highlight = '';
        $eyebrow = (string) ($meta['kind'] ?? __('Update', 'default'));
        $action = __('Open', 'default');

        if ($type === 'chapter_publish') {
            $eyebrow = __('New chapter', 'default');
            $action = __('Read chapter', 'default');
            if ($story_title !== '' && $context === '') {
                $context = $story_title;
            }
            if ($story_id > 0) {
                $thumb_url = (string) get_the_post_thumbnail_url($story_id, 'thumbnail');
            }
        } elseif ($type === 'community_reply') {
            $eyebrow = __('Community reply', 'default');
            $action = __('View thread', 'default');
        } elseif ($type === 'community_report') {
            $eyebrow = __('Moderation', 'default');
            $action = __('Review report', 'default');
        } elseif ($type === 'arena_placement') {
            $eyebrow = __('Weekly Prompt', 'default');
            $action = __('See leaderboard', 'default');
            if (preg_match('/#\s*(\d+)/', $headline, $m)) {
                $highlight = '#' . $m[1];
                $headline = sprintf(
                    /* translators: %s: placement rank number */
                    __('You placed %s this week', 'default'),
                    '#' . $m[1]
                );
            } else {
                $headline = __('Leaderboard placement unlocked', 'default');
            }
            $context = '';
        } elseif ($type === 'arena_prompt_live') {
            $eyebrow = __('Prompt live', 'default');
            $action = __('Write now', 'default');
            $context = '';
        } elseif ($type === 'arena_badge') {
            $eyebrow = __('Arena badge', 'default');
            $action = __('View badge', 'default');
            $context = '';
        } elseif ($type === 'progression_badge') {
            $eyebrow = __('Badge unlocked', 'default');
            $action = __('View profile', 'default');
            $context = '';
        } elseif ($type === 'calling_complete' || $type === 'calling_payout') {
            $eyebrow = $type === 'calling_payout' ? __('Reward paid', 'default') : __('Job complete', 'default');
            $action = __('View Job Board', 'default');
            $highlight = trim((string) ($payload['detail'] ?? $payload['story_title'] ?? ''));
            if ($context === '' && $highlight !== '') {
                $context = $highlight;
            }
        } elseif ($type === 'dm_message') {
            $eyebrow = __('Direct message', 'default');
            $action = __('Open messages', 'default');
            $sender = trim((string) ($payload['sender_name'] ?? ''));
            if ($sender !== '') {
                $headline = sprintf(
                    /* translators: %s: sender display name */
                    __('Message from %s', 'default'),
                    $sender
                );
            }
            $context = trim((string) ($payload['preview'] ?? ''));
        } elseif ($type === 'friend_request') {
            $eyebrow = __('Friend request', 'default');
            $action = __('View profile', 'default');
            $name = trim((string) ($payload['requester_name'] ?? ''));
            $headline = $name !== ''
                ? sprintf(/* translators: %s: name */ __('%s sent a friend request', 'default'), $name)
                : __('New friend request', 'default');
        } elseif ($type === 'friend_accepted') {
            $eyebrow = __('Friend accepted', 'default');
            $action = __('View profile', 'default');
            $name = trim((string) ($payload['friend_name'] ?? ''));
            $headline = $name !== ''
                ? sprintf(/* translators: %s: name */ __('%s accepted your request', 'default'), $name)
                : __('Friend request accepted', 'default');
        } elseif ($type === 'story_art_pending') {
            $eyebrow = __('Story art', 'default');
            $action = __('Review artwork', 'default');
            if (!empty($payload['digest'])) {
                $action = __('Open Studio', 'default');
            }
        } elseif ($type === 'story_art_decision') {
            $eyebrow = __('Story art', 'default');
            $action = __('View Art tab', 'default');
        } elseif (($meta['group'] ?? '') === 'arena') {
            $action = __('Open Arena', 'default');
        } elseif (($meta['group'] ?? '') === 'badges') {
            $action = __('View badge', 'default');
        } elseif (($meta['group'] ?? '') === 'jobs') {
            $action = __('View Job Board', 'default');
        }

        if ($headline === '') {
            $headline = __('Notification', 'default');
        }

        return [
            'headline' => $headline,
            'context' => $context,
            'eyebrow' => $eyebrow,
            'action' => $action,
            'thumb_url' => $thumb_url,
            'highlight' => $highlight,
        ];
    }
}

if (!function_exists('hw_notifications_activity_card_group')) {
    function hw_notifications_activity_card_group($filter_group, $kind = '') {
        $filter_group = sanitize_key((string) $filter_group);
        $kind = sanitize_key((string) $kind);
        if ($kind === 'notification') {
            return '';
        }
        $map = [
            'community' => 'community',
            'arena' => 'arena',
            'achievements' => 'badges',
            'notifications' => 'other',
            'writing' => 'chapters',
            'reading' => 'chapters',
            'quests' => 'badges',
        ];
        return $map[$filter_group] ?? 'other';
    }
}

if (!function_exists('hw_notifications_activity_icon_name')) {
    function hw_notifications_activity_icon_name($icon) {
        $icon = sanitize_key((string) $icon);
        $map = [
            'spark' => 'sparkles',
            'medal' => 'gift',
        ];
        if (isset($map[$icon])) {
            return $map[$icon];
        }
        return $icon !== '' ? $icon : 'bell';
    }
}

if (!function_exists('hw_notifications_card_args_from_row')) {
    /**
     * @param array<string,mixed> $row DB notification row or profile activity item
     * @return array<string,mixed>
     */
    function hw_notifications_card_args_from_row(array $row, array $opts = []) {
        $show_time = !array_key_exists('show_time', $opts) || !empty($opts['show_time']);
        $is_activity = !empty($opts['activity']);
        $filter_group = sanitize_key((string) ($row['filter_group'] ?? ''));
        $kind = sanitize_key((string) ($row['kind'] ?? ''));

        if ($is_activity && $kind === 'notification' && !empty($row['notification_type'])) {
            $type = sanitize_key((string) $row['notification_type']);
            $payload = is_array($row['notification_payload'] ?? null) ? $row['notification_payload'] : [];
            $meta = hw_notifications_type_meta($type);
            $copy = hw_profile_activity_notification_copy($type, $payload);
            $story_id = (int) ($row['story_id'] ?? 0);
            $card_view = hw_notifications_card_view($type, $payload, $meta, $copy, $story_id);
            $at = (int) ($row['at'] ?? 0);
            return [
                'type' => $type,
                'group' => $meta['group'],
                'eyebrow' => $card_view['eyebrow'],
                'headline' => $card_view['headline'],
                'context' => $card_view['context'],
                'highlight' => $card_view['highlight'],
                'thumb_url' => $card_view['thumb_url'],
                'icon' => $meta['icon'],
                'url' => (string) ($row['url'] ?? ''),
                'time_label' => ($show_time && $at > 0 && function_exists('hw_profile_format_activity_time'))
                    ? hw_profile_format_activity_time($at)
                    : '',
                'time_datetime' => $at > 0 ? gmdate('c', $at) : '',
                'unread' => !empty($row['unread']),
                'filter_group' => $filter_group !== '' ? $filter_group : 'notifications',
            ];
        }

        if (!$is_activity && !empty($row['type'])) {
            $type = sanitize_key((string) $row['type']);
            $payload = json_decode((string) ($row['payload'] ?? ''), true);
            if (!is_array($payload)) {
                $payload = [];
            }
            $meta = hw_notifications_type_meta($type);
            $copy = function_exists('hw_profile_activity_notification_copy')
                ? hw_profile_activity_notification_copy($type, $payload)
                : ['title' => (string) ($payload['title'] ?? __('Update', 'default')), 'detail' => (string) ($payload['story_title'] ?? '')];
            $story_id = (int) ($row['story_id'] ?? 0);
            $card_view = hw_notifications_card_view($type, $payload, $meta, $copy, $story_id);
            $created = (string) ($row['created_at'] ?? '');
            $url = (string) ($payload['url'] ?? '');
            if ($url === '' && $type === 'dm_message' && function_exists('hw_messages_url')) {
                $conv = (int) ($payload['conversation_id'] ?? 0);
                $url = $conv > 0 ? add_query_arg('c', $conv, hw_messages_url()) : hw_messages_url();
            }
            if ($url === '' && in_array($type, ['friend_request', 'friend_accepted'], true) && function_exists('hw_profile_url_for_user')) {
                $other = (int) ($payload['requester_id'] ?? $payload['friend_id'] ?? 0);
                if ($other > 0) {
                    $url = hw_profile_url_for_user($other);
                }
            }
            if ($url === '' && !empty($row['chapter_id'])) {
                $url = (string) get_permalink((int) $row['chapter_id']);
            }
            return [
                'type' => $type,
                'group' => $meta['group'],
                'eyebrow' => $card_view['eyebrow'],
                'headline' => $card_view['headline'],
                'context' => $card_view['context'],
                'highlight' => $card_view['highlight'],
                'thumb_url' => $card_view['thumb_url'],
                'icon' => $meta['icon'],
                'url' => $url,
                'time_label' => $show_time ? hw_notifications_relative_time($created) : '',
                'time_datetime' => $created !== '' ? gmdate('c', (int) strtotime($created)) : '',
                'unread' => empty($row['read_at']),
                'filter_group' => $meta['group'],
            ];
        }

        $groups = function_exists('hw_profile_activity_filter_groups')
            ? hw_profile_activity_filter_groups(true)
            : [];
        $group = hw_notifications_activity_card_group($filter_group, $kind);
        $eyebrow = isset($groups[$filter_group]) ? (string) $groups[$filter_group] : ucfirst($filter_group);
        $at = (int) ($row['at'] ?? 0);
        $detail = trim((string) ($row['detail'] ?? ''));

        return [
            'type' => $kind !== '' ? $kind : $filter_group,
            'group' => $group !== '' ? $group : 'other',
            'eyebrow' => $eyebrow,
            'headline' => trim((string) ($row['title'] ?? '')),
            'context' => $detail,
            'highlight' => '',
            'thumb_url' => '',
            'icon' => hw_notifications_activity_icon_name((string) ($row['icon'] ?? 'bell')),
            'url' => (string) ($row['url'] ?? ''),
            'time_label' => ($show_time && $at > 0 && function_exists('hw_profile_format_activity_time'))
                ? hw_profile_format_activity_time($at)
                : '',
            'time_datetime' => $at > 0 ? gmdate('c', $at) : '',
            'unread' => false,
            'filter_group' => $filter_group !== '' ? $filter_group : 'achievements',
        ];
    }
}

if (!function_exists('hw_notifications_render_feed_item')) {
    /**
     * @param array<string,mixed> $args
     */
    function hw_notifications_render_feed_item(array $args) {
        $type = sanitize_key((string) ($args['type'] ?? ''));
        $group = sanitize_key((string) ($args['group'] ?? 'other'));
        $eyebrow = trim((string) ($args['eyebrow'] ?? ''));
        $headline = trim((string) ($args['headline'] ?? ''));
        $context = trim((string) ($args['context'] ?? ''));
        $highlight = trim((string) ($args['highlight'] ?? ''));
        $thumb_url = trim((string) ($args['thumb_url'] ?? ''));
        $icon = sanitize_key((string) ($args['icon'] ?? 'bell'));
        $url = trim((string) ($args['url'] ?? ''));
        $time_label = trim((string) ($args['time_label'] ?? ''));
        $time_datetime = trim((string) ($args['time_datetime'] ?? ''));
        $unread = !empty($args['unread']);
        $filter_group = sanitize_key((string) ($args['filter_group'] ?? $group));

        if ($headline === '') {
            $headline = __('Update', 'default');
        }
        if ($eyebrow === '') {
            $eyebrow = __('Update', 'default');
        }

        $item_classes = [
            'hw-notifications__item',
            'hw-notifications__item--' . sanitize_html_class($group),
        ];
        if ($type !== '') {
            $item_classes[] = 'hw-notifications__item--' . sanitize_html_class($type);
        }
        if ($unread) {
            $item_classes[] = 'is-unread';
        }

        $tag = $url !== '' ? 'a' : 'div';
        $href_attr = $url !== '' ? ' href="' . esc_url($url) . '"' : '';
        $icon_html = function_exists('hw_icon') ? hw_icon($icon, 'hw-notifications__glyph') : '';

        ob_start();
        ?>
        <li
            class="<?php echo esc_attr(implode(' ', $item_classes)); ?>"
            data-hw-notif-item
            data-group="<?php echo esc_attr($group); ?>"
            data-type="<?php echo esc_attr($type); ?>"
            data-activity-group="<?php echo esc_attr($filter_group); ?>"
        >
            <<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                class="hw-notifications__card hw-notifications__card--<?php echo esc_attr($group); ?>"
                <?php echo $href_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            >
                <span class="hw-notifications__card-accent" aria-hidden="true"></span>

                <?php if ($thumb_url !== '') : ?>
                    <span class="hw-notifications__thumb">
                        <img src="<?php echo esc_url($thumb_url); ?>" alt="" loading="lazy" decoding="async">
                    </span>
                <?php else : ?>
                    <span class="hw-notifications__icon hw-notifications__icon--<?php echo esc_attr($group); ?>" aria-hidden="true">
                        <?php if ($highlight !== '') : ?>
                            <span class="hw-notifications__icon-highlight"><?php echo esc_html($highlight); ?></span>
                        <?php else : ?>
                            <?php echo $icon_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <?php endif; ?>
                    </span>
                <?php endif; ?>

                <div class="hw-notifications__body">
                    <div class="hw-notifications__card-top">
                        <span class="hw-notifications__eyebrow"><?php echo esc_html($eyebrow); ?></span>
                        <?php if ($time_label !== '') : ?>
                            <time class="hw-notifications__time"<?php echo $time_datetime !== '' ? ' datetime="' . esc_attr($time_datetime) . '"' : ''; ?>><?php echo esc_html($time_label); ?></time>
                        <?php endif; ?>
                    </div>
                    <p class="hw-notifications__item-title"><?php echo esc_html($headline); ?></p>
                    <?php if ($context !== '') : ?>
                        <p class="hw-notifications__item-detail"><?php echo esc_html($context); ?></p>
                    <?php endif; ?>
                </div>

                <?php if ($url !== '') : ?>
                    <span class="hw-notifications__chevron" aria-hidden="true">›</span>
                <?php endif; ?>
            </<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
        </li>
        <?php
        return (string) ob_get_clean();
    }
}
