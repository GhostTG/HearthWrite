<?php
/**
 * Hearthwrite Author Dashboard — panel routing, navigation items, icons, and placeholder renderers.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_author_dashboard_get_active_panel')) {
    /**
     * @param mixed $forced
     * @return mixed
     */
    function hw_author_dashboard_get_active_panel($forced = null) {
        if ($forced !== null && $forced !== '') {
            return sanitize_key((string) $forced);
        }
        $panel = 'overview';
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only panel routing query param.
        if (isset($_GET['hw_dashboard'])) {
            $panel = sanitize_key(wp_unslash($_GET['hw_dashboard']));
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $valid = array_column(hw_author_dashboard_nav_items(), 'slug');
        $valid[] = 'create-story';
        $valid[] = 'chapters';
        $valid[] = 'manage';
        return in_array($panel, $valid, true) ? $panel : 'overview';
    }
}

if (!function_exists('hw_author_dashboard_panel_url')) {
    /**
     * @param array<mixed> $query
     * @param mixed $slug
     * @return mixed
     */
    function hw_author_dashboard_panel_url($slug, array $query = []) {
        $studio_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('studio', '/studio/')
            : home_url('/studio/');
        $slug = sanitize_key((string) $slug);
        if ($slug === 'overview') {
            return !empty($query) ? add_query_arg($query, $studio_url) : $studio_url;
        }
        return add_query_arg(array_merge(['hw_dashboard' => $slug], $query), $studio_url);
    }
}

if (!function_exists('hw_author_dashboard_render_panel')) {
    /**
     * @param mixed $panel
     * @param mixed $user_id
     * @return mixed
     */
    function hw_author_dashboard_render_panel($user_id, $panel = null) {
        $user_id = absint($user_id);
        $panel = hw_author_dashboard_get_active_panel($panel);

        switch ($panel) {
            case 'stories':
                if (function_exists('hw_author_dashboard_render_stories')) {
                    return hw_author_dashboard_render_stories($user_id);
                }
                break;
            case 'overview':
                if (function_exists('hw_author_dashboard_render_overview')) {
                    return hw_author_dashboard_render_overview($user_id);
                }
                break;
            case 'analytics':
                if (function_exists('hw_author_dashboard_render_analytics')) {
                    return hw_author_dashboard_render_analytics($user_id);
                }
                break;
            case 'almanac':
                if (function_exists('hw_author_dashboard_render_almanac')) {
                    return hw_author_dashboard_render_almanac($user_id);
                }
                break;
            case 'craft-studies':
                return do_shortcode('[hw_craft_studies]');
            case 'writing-studio':
                return do_shortcode('[hw_solo_studio]');
            case 'create-story':
                if (function_exists('hw_author_dashboard_render_create_story')) {
                    return hw_author_dashboard_render_create_story($user_id);
                }
                break;
            case 'chapters':
                if (function_exists('hw_author_dashboard_render_chapters')) {
                    return hw_author_dashboard_render_chapters($user_id);
                }
                break;
            case 'manage':
                if (function_exists('hw_author_dashboard_render_manage')) {
                    return hw_author_dashboard_render_manage($user_id);
                }
                break;
            case 'community':
                if (function_exists('hw_author_dashboard_render_community')) {
                    return hw_author_dashboard_render_community($user_id);
                }
                if (function_exists('hw_author_dashboard_render_workspace_placeholder')) {
                    return hw_author_dashboard_render_workspace_placeholder($panel);
                }
                break;
            case 'art':
                if (function_exists('hw_author_dashboard_render_art')) {
                    return hw_author_dashboard_render_art($user_id);
                }
                break;
            case 'monetization':
                if (function_exists('hw_author_dashboard_render_monetization')) {
                    return hw_author_dashboard_render_monetization($user_id);
                }
                if (function_exists('hw_author_dashboard_render_workspace_placeholder')) {
                    return hw_author_dashboard_render_workspace_placeholder($panel);
                }
                break;
            case 'settings':
                if (function_exists('hw_author_dashboard_render_settings')) {
                    return hw_author_dashboard_render_settings($user_id);
                }
                if (function_exists('hw_author_dashboard_render_workspace_placeholder')) {
                    return hw_author_dashboard_render_workspace_placeholder($panel);
                }
                break;
            default:
                return hw_author_dashboard_render_coming_soon($panel);
        }

        return hw_author_dashboard_render_coming_soon($panel);
    }
}



if (!function_exists('hw_author_dashboard_render_workspace_placeholder')) {
    /**
     * @param mixed $panel
     * @return mixed
     */
    function hw_author_dashboard_render_workspace_placeholder($panel) {
        $panel = sanitize_key((string) $panel);
        $defs = [
            'community' => [
                'title' => __('Community', 'default'),
                'subtitle' => __('Communities rooms, story discussion boards, and reports.', 'default'),
                'tabs' => [
                    __('Comments', 'default'),
                    __('Discussions', 'default'),
                    __('Announcements', 'default'),
                    __('Fan Activity', 'default'),
                    __('Notifications', 'default'),
                    __('Moderation', 'default'),
                ],
            ],
            'settings' => [
                'title' => __('Settings', 'default'),
                'subtitle' => __('Author profile, account preferences, and platform configuration.', 'default'),
                'tabs' => [
                    __('Author Profile', 'default'),
                    __('Social Links', 'default'),
                    __('Notifications', 'default'),
                    __('Privacy', 'default'),
                    __('Payment Settings', 'default'),
                    __('Platform Preferences', 'default'),
                ],
            ],
        ];
        $cfg = $defs[$panel] ?? null;
        if (!$cfg) {
            return hw_author_dashboard_render_coming_soon($panel);
        }

        ob_start();
        ?>
        <section class="hw-ad-coming-soon hw-ad-card">
            <span class="hw-ad-coming-soon__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('fire'); // phpcs:ignore ?></span>
            <h1><?php echo esc_html((string) $cfg['title']); ?></h1>
            <p><?php echo esc_html((string) $cfg['subtitle']); ?></p>
            <div class="hw-ad-coming-soon__chips" aria-label="<?php esc_attr_e('Planned workspace sections', 'default'); ?>">
                <?php foreach ($cfg['tabs'] as $tab) : ?>
                    <span class="hw-ad-coming-soon__chip"><?php echo esc_html((string) $tab); ?></span>
                <?php endforeach; ?>
            </div>
            <a class="hw-ad-btn hw-ad-btn--primary" href="<?php echo esc_url(hw_author_dashboard_panel_url('overview')); ?>">
                <?php esc_html_e('Back to Author Overview', 'default'); ?>
            </a>
        </section>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_author_dashboard_render_coming_soon')) {
    /**
     * @param mixed $panel
     * @return mixed
     */
    function hw_author_dashboard_render_coming_soon($panel) {
        $items = hw_author_dashboard_nav_items();
        $label = $panel;
        foreach ($items as $item) {
            if (($item['slug'] ?? '') === $panel) {
                $label = (string) ($item['label'] ?? $panel);
                break;
            }
        }
        ob_start();
        ?>
        <div class="hw-ad-coming-soon hw-ad-card">
            <span class="hw-ad-coming-soon__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('fire'); // phpcs:ignore ?></span>
            <h1><?php echo esc_html($label); ?></h1>
            <p><?php esc_html_e('This studio section is coming soon. Continue in Author Overview, Stories, or Analytics while this workspace is being expanded.', 'default'); ?></p>
            <a class="hw-ad-btn hw-ad-btn--primary" href="<?php echo esc_url(hw_author_dashboard_panel_url('overview')); ?>">
                <?php esc_html_e('Back to Author Overview', 'default'); ?>
            </a>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_author_dashboard_nav_items')) {
    /**
     * @return mixed
     */
    function hw_author_dashboard_nav_items() {
        return [
            ['slug' => 'overview', 'label' => __('Overview', 'default'), 'icon' => 'fire'],
            ['slug' => 'stories', 'label' => __('Stories', 'default'), 'icon' => 'book'],
            // Chapters is story-scoped (Stories → Manage chapters), not a top-level nav item.
            ['slug' => 'analytics', 'label' => __('Analytics', 'default'), 'icon' => 'chart'],
            ['slug' => 'almanac', 'label' => __('Almanac', 'default'), 'icon' => 'compass'],
            ['slug' => 'community', 'label' => __('Community', 'default'), 'icon' => 'users'],
            ['slug' => 'art', 'label' => __('Art', 'default'), 'icon' => 'star'],
            ['slug' => 'monetization', 'label' => __('Monetization', 'default'), 'icon' => 'wallet'],
            ['slug' => 'settings', 'label' => __('Settings', 'default'), 'icon' => 'gear'],
            ['slug' => 'craft-studies', 'label' => __('Craft Studies', 'default'), 'icon' => 'compass'],
            ['slug' => 'writing-studio', 'label' => __('Solo Studio', 'default'), 'icon' => 'book'],
        ];
    }
}

if (!function_exists('hw_author_dashboard_icon')) {
    /**
     * @param mixed $name
     * @return mixed
     */
    function hw_author_dashboard_icon($name) {
        if (function_exists('hw_icon')) {
            return hw_icon($name, 'hw-author-dash__icon');
        }
        if (function_exists('hw_global_nav_icon')) {
            return hw_global_nav_icon($name, 'hw-author-dash__icon');
        }
        return '';
    }
}
