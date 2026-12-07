<?php
/**
 * Profile cosmetic packs — frame, badge, username effect, shell theme.
 * Desk / editorial product chrome (not watercolor wash).
 * Assets: assets/profile/cosmetics/{pack-id}/{frame,badge,username,theme}.png
 * theme.png is the Look-picker preview only — live atmosphere is CSS.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_cosmetic_packs_catalog')) {
    /**
     * Platform starter packs — visually distinct identity systems.
     *
     * @return array<string,array<string,mixed>>
     */
    function hw_cosmetic_packs_catalog() {
        $base = trailingslashit(get_stylesheet_directory_uri()) . 'assets/profile/cosmetics/';

        return [
            'emberline' => [
                'id' => 'emberline',
                'title' => __('Emberline', 'default'),
                'blurb' => __('Matte terracotta ring — warm ivory desk default.', 'default'),
                'swatch' => ['#F7F3ED', '#B85C3A', '#211B16'],
                'theme' => [
                    'shell' => 'ember',
                    'accent' => 'flame',
                    'frame_fallback' => 'ember',
                ],
                'frame' => [
                    'url' => $base . 'emberline/frame.png',
                    'label' => __('Ember wing frame', 'default'),
                    'size' => 310,
                    'pad' => 72,
                ],
                'badge' => [
                    'url' => $base . 'emberline/badge.png',
                    'label' => __('Flame mark', 'default'),
                ],
                'username' => [
                    'effect' => 'emberline',
                    'label' => __('Terracotta gradient', 'default'),
                    'preview' => $base . 'emberline/username.png',
                ],
                'atmosphere' => [
                    'url' => $base . 'emberline/theme.png',
                    'tone' => 'light',
                    'label' => __('Ivory desk atmosphere', 'default'),
                ],
                'currency' => 'WSP',
                'price' => 0,
                'owned_by_default' => true,
            ],
            'inkline' => [
                'id' => 'inkline',
                'title' => __('Inkline', 'default'),
                'blurb' => __('Double hairline + crop marks — stark editorial print.', 'default'),
                'swatch' => ['#F7F3ED', '#211B16', '#E4DED4'],
                'theme' => [
                    'shell' => 'ink',
                    'accent' => 'flame',
                    'frame_fallback' => 'none',
                ],
                'frame' => [
                    'url' => $base . 'inkline/frame.png',
                    'label' => __('Crop-mark brackets', 'default'),
                    'size' => 132,
                    'pad' => 10,
                ],
                'badge' => [
                    'url' => $base . 'inkline/badge.png',
                    'label' => __('Ink diamond', 'default'),
                ],
                'username' => [
                    'effect' => 'inkline',
                    'label' => __('Solid ink + rule', 'default'),
                    'preview' => $base . 'inkline/username.png',
                ],
                'atmosphere' => [
                    'url' => $base . 'inkline/theme.png',
                    'tone' => 'light',
                    'label' => __('Magazine desk atmosphere', 'default'),
                ],
                'currency' => 'WSP',
                'price' => 0,
                'owned_by_default' => true,
            ],
            'steel-night' => [
                'id' => 'steel-night',
                'title' => __('Steel Night', 'default'),
                'blurb' => __('Steel-blue signal ring — dark midnight product UI.', 'default'),
                'swatch' => ['#08090B', '#6B9FEF', '#EEF0F3'],
                'theme' => [
                    'shell' => 'night',
                    'accent' => 'flame',
                    'frame_fallback' => 'silver',
                ],
                'frame' => [
                    'url' => $base . 'steel-night/frame.png',
                    'label' => __('Signal horn frame', 'default'),
                    'size' => 258,
                    'pad' => 48,
                ],
                'badge' => [
                    'url' => $base . 'steel-night/badge.png',
                    'label' => __('Signal chevron', 'default'),
                ],
                'username' => [
                    'effect' => 'steel-night',
                    'label' => __('Steel silver glow', 'default'),
                    'preview' => $base . 'steel-night/username.png',
                ],
                'atmosphere' => [
                    'url' => $base . 'steel-night/theme.png',
                    'tone' => 'dark',
                    'label' => __('Midnight atmosphere', 'default'),
                ],
                'currency' => 'WSP',
                'price' => 0,
                'owned_by_default' => true,
            ],
            'rose-binding' => [
                'id' => 'rose-binding',
                'title' => __('Rose Binding', 'default'),
                'blurb' => __('Dusty rose matte chrome — soft literary blush desk.', 'default'),
                'swatch' => ['#F7F0F2', '#C47A8A', '#5C4050'],
                'theme' => [
                    'shell' => 'hearth',
                    'accent' => 'rose',
                    'frame_fallback' => 'gold',
                ],
                'frame' => [
                    'url' => $base . 'rose-binding/frame.png',
                    'label' => __('Petal wing frame', 'default'),
                    'size' => 239,
                    'pad' => 40,
                ],
                'badge' => [
                    'url' => $base . 'rose-binding/badge.png',
                    'label' => __('Heart mark', 'default'),
                ],
                'username' => [
                    'effect' => 'rose-binding',
                    'label' => __('Rose gradient', 'default'),
                    'preview' => $base . 'rose-binding/username.png',
                ],
                'atmosphere' => [
                    'url' => $base . 'rose-binding/theme.png',
                    'tone' => 'light',
                    'label' => __('Blush desk atmosphere', 'default'),
                ],
                'currency' => 'WSP',
                'price' => 0,
                'owned_by_default' => true,
            ],
            'archive-brass' => [
                'id' => 'archive-brass',
                'title' => __('Archive Brass', 'default'),
                'blurb' => __('Faceted brass hex — warm dark archival parchment UI.', 'default'),
                'swatch' => ['#0F0D0B', '#C4A574', '#F2EBE1'],
                'theme' => [
                    'shell' => 'hearth',
                    'accent' => 'gold',
                    'frame_fallback' => 'gold',
                ],
                'frame' => [
                    'url' => $base . 'archive-brass/frame.png',
                    'label' => __('Brass horn hex', 'default'),
                    'size' => 209,
                    'pad' => 32,
                ],
                'badge' => [
                    'url' => $base . 'archive-brass/badge.png',
                    'label' => __('Archive book seal', 'default'),
                ],
                'username' => [
                    'effect' => 'archive-brass',
                    'label' => __('Brass cream sheen', 'default'),
                    'preview' => $base . 'archive-brass/username.png',
                ],
                'atmosphere' => [
                    'url' => $base . 'archive-brass/theme.png',
                    'tone' => 'dark',
                    'label' => __('Archive atmosphere', 'default'),
                ],
                'currency' => 'WSP',
                'price' => 0,
                'owned_by_default' => true,
            ],
            'first-flame' => [
                'id' => 'first-flame',
                'title' => __('First Flame', 'default'),
                'blurb' => __('Early supporters only — twin flame wings and founders gold on warm charcoal.', 'default'),
                'swatch' => ['#140f0c', '#E8A54B', '#F0C878'],
                'theme' => [
                    'shell' => 'hearth',
                    'accent' => 'gold',
                    'frame_fallback' => 'ember',
                ],
                'frame' => [
                    'url' => $base . 'first-flame/frame.png',
                    'label' => __('Twin flame wings', 'default'),
                    'size' => 282,
                    'pad' => 60,
                ],
                'badge' => [
                    'url' => $base . 'first-flame/badge.png',
                    'label' => __('First Flame crest', 'default'),
                ],
                'username' => [
                    'effect' => 'first-flame',
                    'label' => __('Founders gold shimmer', 'default'),
                    'preview' => $base . 'first-flame/username.png',
                ],
                'atmosphere' => [
                    'url' => $base . 'first-flame/theme.png',
                    'tone' => 'dark',
                    'label' => __('Founders atmosphere', 'default'),
                ],
                'currency' => 'WSP',
                'price' => 0,
                'owned_by_default' => false,
                'grant' => 'early_supporter',
                'rarity' => 'legendary',
                'exclusive_label' => __('Early Supporter', 'default'),
            ],
        ];
    }
}

if (!function_exists('hw_cosmetic_pack_sanitize')) {
    function hw_cosmetic_pack_sanitize($pack_id) {
        $pack_id = sanitize_key((string) $pack_id);
        if ($pack_id === '' || $pack_id === 'none') {
            return '';
        }
        $catalog = hw_cosmetic_packs_catalog();
        return isset($catalog[$pack_id]) ? $pack_id : '';
    }
}

if (!function_exists('hw_cosmetic_pack_get')) {
    function hw_cosmetic_pack_get($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return '';
        }
        return hw_cosmetic_pack_sanitize((string) get_user_meta($user_id, 'hw_cosmetic_pack', true));
    }
}

if (!function_exists('hw_cosmetic_pack_set')) {
    /**
     * @return string Sanitized pack id (possibly empty).
     */
    function hw_cosmetic_pack_set($user_id, $pack_id) {
        $user_id = absint($user_id);
        $pack_id = hw_cosmetic_pack_sanitize($pack_id);
        if ($user_id <= 0) {
            return '';
        }
        if ($pack_id === '') {
            delete_user_meta($user_id, 'hw_cosmetic_pack');
            return '';
        }
        update_user_meta($user_id, 'hw_cosmetic_pack', $pack_id);
        /* Packs are the look unit — drop leftover shop theme/border so they cannot stack. */
        if (function_exists('hw_cosmetics_unequip')) {
            hw_cosmetics_unequip($user_id, 'theme');
            hw_cosmetics_unequip($user_id, 'border');
        }
        return $pack_id;
    }
}

if (!function_exists('hw_cosmetic_pack_resolve')) {
    /**
     * @return array<string,mixed>|null
     */
    function hw_cosmetic_pack_resolve($user_id) {
        $id = hw_cosmetic_pack_get($user_id);
        if ($id === '') {
            return null;
        }
        $catalog = hw_cosmetic_packs_catalog();
        return $catalog[$id] ?? null;
    }
}

if (!function_exists('hw_cosmetic_pack_user_is_early_supporter')) {
    /**
     * Early supporter flag — grant First Flame and future founder flair.
     */
    function hw_cosmetic_pack_user_is_early_supporter($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        if ((string) get_user_meta($user_id, 'hw_early_supporter', true) === '1') {
            return true;
        }
        /* Admins can preview exclusive packs while designing. */
        return user_can($user_id, 'manage_options');
    }
}

if (!function_exists('hw_cosmetic_pack_grant_early_supporter')) {
    /**
     * Mark a user as early supporter and unlock First Flame in owned packs.
     *
     * @return bool
     */
    function hw_cosmetic_pack_grant_early_supporter($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        update_user_meta($user_id, 'hw_early_supporter', '1');
        $owned = get_user_meta($user_id, 'hw_cosmetic_packs_owned', true);
        if (!is_array($owned)) {
            $owned = [];
        }
        $owned[] = 'first-flame';
        $owned = array_values(array_unique(array_map('sanitize_key', $owned)));
        update_user_meta($user_id, 'hw_cosmetic_packs_owned', $owned);
        return true;
    }
}

if (!function_exists('hw_cosmetic_pack_user_owns')) {
    function hw_cosmetic_pack_user_owns($user_id, $pack_id) {
        $pack_id = hw_cosmetic_pack_sanitize($pack_id);
        if ($pack_id === '') {
            return true;
        }
        $catalog = hw_cosmetic_packs_catalog();
        if (!isset($catalog[$pack_id])) {
            return false;
        }
        if (!empty($catalog[$pack_id]['owned_by_default'])) {
            return true;
        }
        $grant = sanitize_key((string) ($catalog[$pack_id]['grant'] ?? ''));
        if ($grant === 'early_supporter' && function_exists('hw_cosmetic_pack_user_is_early_supporter')
            && hw_cosmetic_pack_user_is_early_supporter($user_id)) {
            return true;
        }
        $owned = get_user_meta(absint($user_id), 'hw_cosmetic_packs_owned', true);
        if (!is_array($owned)) {
            $owned = [];
        }
        return in_array($pack_id, array_map('sanitize_key', $owned), true);
    }
}

if (!function_exists('hw_cosmetic_pack_shell_class')) {
    function hw_cosmetic_pack_shell_class($user_id) {
        $id = hw_cosmetic_pack_get($user_id);
        return $id !== '' ? ' hw-cosmetic-pack hw-cosmetic-pack--' . sanitize_html_class($id) : '';
    }
}

if (!function_exists('hw_cosmetic_pack_render_frame')) {
    function hw_cosmetic_pack_render_frame($user_id) {
        $pack = hw_cosmetic_pack_resolve($user_id);
        if (!$pack || empty($pack['frame']['url'])) {
            return '';
        }
        $label = (string) ($pack['frame']['label'] ?? __('Profile frame', 'default'));
        return sprintf(
            '<span class="hw-cosmetic-frame" aria-hidden="true"><img class="hw-cosmetic-frame__img" src="%s" alt="" width="128" height="128" loading="lazy" decoding="async" /><span class="screen-reader-text">%s</span></span>',
            esc_url((string) $pack['frame']['url']),
            esc_html($label)
        );
    }
}

if (!function_exists('hw_cosmetic_pack_avatar_wrap_style')) {
    function hw_cosmetic_pack_avatar_wrap_style($user_id) {
        return '';
    }
}

if (!function_exists('hw_cosmetic_pack_render_badge')) {
    function hw_cosmetic_pack_render_badge($user_id) {
        $pack = hw_cosmetic_pack_resolve($user_id);
        if (!$pack || empty($pack['badge']['url'])) {
            return '';
        }
        $label = (string) ($pack['badge']['label'] ?? __('Cosmetic badge', 'default'));
        return sprintf(
            '<span class="hw-cosmetic-badge" title="%1$s"><img class="hw-cosmetic-badge__img" src="%2$s" alt="" width="22" height="22" loading="lazy" decoding="async" /><span class="screen-reader-text">%1$s</span></span>',
            esc_attr($label),
            esc_url((string) $pack['badge']['url'])
        );
    }
}

if (!function_exists('hw_cosmetic_pack_username_effect')) {
    function hw_cosmetic_pack_username_effect($user_id) {
        $pack = hw_cosmetic_pack_resolve($user_id);
        if (!$pack) {
            return '';
        }
        return sanitize_key((string) ($pack['username']['effect'] ?? ''));
    }
}

if (!function_exists('hw_cosmetic_packs_user_paints')) {
    /**
     * True when this user has an equipped pack or a shop flair item.
     * Reads user meta and the equipped table. Does not write.
     */
    function hw_cosmetic_packs_user_paints(int $user_id): bool {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        if (function_exists('hw_cosmetic_pack_get') && hw_cosmetic_pack_get($user_id) !== '') {
            return true;
        }
        if (!function_exists('hw_cosmetics_equipped_map')) {
            return false;
        }
        $map = hw_cosmetics_equipped_map($user_id);
        return is_array($map) && $map !== [];
    }
}

if (!function_exists('hw_cosmetic_packs_any_paint')) {
    /**
     * Whether any account has a pack equipped. One row, no user list.
     */
    function hw_cosmetic_packs_any_paint(): bool {
        static $any = null;
        if ($any !== null) {
            return $any;
        }
        $found = get_users([
            'meta_key' => 'hw_cosmetic_pack',
            'meta_compare' => '!=',
            'meta_value' => '',
            'number' => 1,
            'fields' => 'ID',
            'count_total' => false,
        ]);
        $any = is_array($found) && $found !== [];
        return $any;
    }
}

if (!function_exists('hw_cosmetic_packs_story_reviewers_paint')) {
    /**
     * A review on this story belongs to someone wearing a pack.
     */
    function hw_cosmetic_packs_story_reviewers_paint(int $story_id): bool {
        global $wpdb;
        $story_id = absint($story_id);
        if ($story_id <= 0 || !function_exists('hw_review_store_table')) {
            return false;
        }
        $reviews = hw_review_store_table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from hw_review_store_table().
        $hit = $wpdb->get_var($wpdb->prepare(
            "SELECT r.user_id FROM {$reviews} r INNER JOIN {$wpdb->usermeta} m ON m.user_id = r.user_id WHERE r.story_id = %d AND m.meta_key = %s AND m.meta_value <> '' LIMIT 1",
            $story_id,
            'hw_cosmetic_pack'
        ));
        return $hit !== null && (int) $hit > 0;
    }
}

if (!function_exists('hw_cosmetic_packs_should_enqueue')) {
    /**
     * Shop previews always need the sheet. Elsewhere it loads only when a
     * pack can paint: the viewer, the profile subject, the singular author,
     * a reviewer on this story, or (feeds and threads) any equipped pack.
     */
    function hw_cosmetic_packs_should_enqueue(): bool {
        if (is_admin()) {
            return false;
        }
        if (function_exists('hw_cosmetics_is_page') && hw_cosmetics_is_page()) {
            return true;
        }
        $ids = [];
        $viewer = get_current_user_id();
        if ($viewer > 0) {
            $ids[] = $viewer;
        }
        if (function_exists('hw_profile_is_page') && hw_profile_is_page() && function_exists('hw_profile_resolve_user_id')) {
            $ids[] = (int) hw_profile_resolve_user_id([]);
        }
        if (is_singular()) {
            $post_id = (int) get_queried_object_id();
            $author = (int) get_post_field('post_author', $post_id);
            if ($author > 0) {
                $ids[] = $author;
            }
            if (get_post_type($post_id) === 'chapter' && function_exists('hw_chapter_layout_v1_get_story_id')) {
                $story_id = (int) hw_chapter_layout_v1_get_story_id($post_id);
                $story_author = $story_id > 0 ? (int) get_post_field('post_author', $story_id) : 0;
                if ($story_author > 0) {
                    $ids[] = $story_author;
                }
            }
            if (get_post_type($post_id) === 'story' && hw_cosmetic_packs_story_reviewers_paint($post_id)) {
                return true;
            }
        }
        foreach (array_unique(array_map('absint', $ids)) as $id) {
            if (hw_cosmetic_packs_user_paints($id)) {
                return true;
            }
        }
        // Social, messages, communities, arena, chapter comments: the people
        // on screen are not a single author. Skip the file when nobody has a pack.
        $aggregate = function_exists('hw_cosmetics_flair_surface') && hw_cosmetics_flair_surface();
        if ($aggregate && function_exists('hw_profile_is_page') && hw_profile_is_page()) {
            $aggregate = false;
        }
        if ($aggregate && is_singular('story')) {
            $aggregate = false;
        }
        if ($aggregate && hw_cosmetic_packs_any_paint()) {
            return true;
        }
        return false;
    }
}

if (!function_exists('hw_cosmetic_packs_enqueue_assets')) {
    function hw_cosmetic_packs_enqueue_assets() {
        if (!hw_cosmetic_packs_should_enqueue()) {
            return;
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = trailingslashit($dir) . 'CSS/HearthWriteCosmeticPacks.css';
        if (!is_readable($css)) {
            return;
        }
        $deps = [];
        if (wp_style_is('hw-profile', 'enqueued') || wp_style_is('hw-profile', 'registered')) {
            $deps[] = 'hw-profile';
        }
        wp_enqueue_style(
            'hw-cosmetic-packs',
            trailingslashit($uri) . 'CSS/HearthWriteCosmeticPacks.css',
            $deps,
            (string) filemtime($css)
        );

        $uid = 0;
        if (function_exists('hw_profile_resolve_user_id')) {
            $uid = (int) hw_profile_resolve_user_id([]);
        }
        if ($uid <= 0) {
            $uid = get_current_user_id();
            if ($uid <= 0 && isset($_GET['user'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $uid = absint(wp_unslash($_GET['user'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            }
        }
        /* Atmosphere is CSS-only — never paint theme.png (full profile mockups) onto the page. */
    }
}
add_action('wp_enqueue_scripts', 'hw_cosmetic_packs_enqueue_assets', 46);

add_filter('body_class', static function ($classes) {
    if (!function_exists('hw_profile_is_page') || !hw_profile_is_page()) {
        return $classes;
    }
    $uid = 0;
    if (function_exists('hw_profile_resolve_user_id')) {
        $uid = (int) hw_profile_resolve_user_id([]);
    }
    if ($uid <= 0) {
        $uid = get_current_user_id();
        if ($uid <= 0 && isset($_GET['user'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $uid = absint(wp_unslash($_GET['user'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
    }
    $pack_id = function_exists('hw_cosmetic_pack_get') ? hw_cosmetic_pack_get($uid) : '';
    if ($pack_id !== '') {
        $classes[] = 'hw-has-cosmetic-theme';
        $classes[] = 'hw-cosmetic-pack--' . sanitize_html_class($pack_id);
        $pack = function_exists('hw_cosmetic_pack_resolve') ? hw_cosmetic_pack_resolve($uid) : null;
        $tone = is_array($pack) ? sanitize_key((string) ($pack['atmosphere']['tone'] ?? 'light')) : 'light';
        $classes[] = $tone === 'dark' ? 'hw-cosmetic-theme--dark' : 'hw-cosmetic-theme--light';
    }
    return $classes;
}, 50);

if (!function_exists('hw_cosmetic_packs_render_picker')) {
    function hw_cosmetic_packs_render_picker($user_id, $equipped = '') {
        $user_id = absint($user_id);
        $equipped = hw_cosmetic_pack_sanitize($equipped !== '' ? $equipped : hw_cosmetic_pack_get($user_id));
        $catalog = hw_cosmetic_packs_catalog();
        ob_start();
        ?>
        <fieldset class="hw-cosmetic-packs">
            <legend><?php esc_html_e('Cosmetic packs', 'default'); ?></legend>
            <p class="hw-profile__hint"><?php esc_html_e('Each pack includes a frame, username badge, name style, and profile atmosphere.', 'default'); ?></p>
            <div class="hw-cosmetic-packs__grid">
                <label class="hw-cosmetic-pack-opt">
                    <input type="radio" name="cosmetic_pack" value="" <?php checked($equipped, ''); ?> />
                    <span class="hw-cosmetic-pack-opt__card hw-cosmetic-pack-opt__card--none">
                        <span class="hw-cosmetic-pack-opt__swatch" aria-hidden="true"></span>
                        <span class="hw-cosmetic-pack-opt__meta">
                            <strong><?php esc_html_e('Classic', 'default'); ?></strong>
                            <small><?php esc_html_e('No pack — default shell chrome', 'default'); ?></small>
                        </span>
                    </span>
                </label>
                <?php foreach ($catalog as $pack) :
                    $pid = (string) $pack['id'];
                    $owns = hw_cosmetic_pack_user_owns($user_id, $pid);
                    $sw = is_array($pack['swatch'] ?? null) ? $pack['swatch'] : ['#F7F3ED', '#B85C3A', '#211B16'];
                    $badge = (string) ($pack['badge']['url'] ?? '');
                    $frame = (string) ($pack['frame']['url'] ?? '');
                    $theme_preview = (string) ($pack['atmosphere']['url'] ?? '');
                    $exclusive = (string) ($pack['exclusive_label'] ?? '');
                    $rarity = sanitize_key((string) ($pack['rarity'] ?? ''));
                    ?>
                    <label class="hw-cosmetic-pack-opt<?php echo $owns ? '' : ' is-locked'; ?><?php echo $rarity === 'legendary' ? ' hw-cosmetic-pack-opt--legendary' : ''; ?>">
                        <input type="radio" name="cosmetic_pack" value="<?php echo esc_attr($pid); ?>" <?php checked($equipped, $pid); ?> <?php disabled(!$owns); ?> />
                        <span class="hw-cosmetic-pack-opt__card">
                            <?php if ($theme_preview !== '') : ?>
                                <span class="hw-cosmetic-pack-opt__scene" aria-hidden="true">
                                    <img src="<?php echo esc_url($theme_preview); ?>" alt="" loading="lazy" decoding="async" />
                                </span>
                            <?php endif; ?>
                            <span class="hw-cosmetic-pack-opt__row">
                                <span class="hw-cosmetic-pack-opt__preview" aria-hidden="true"
                                    style="--hw-cp-a:<?php echo esc_attr((string) $sw[0]); ?>;--hw-cp-b:<?php echo esc_attr((string) $sw[1]); ?>;--hw-cp-c:<?php echo esc_attr((string) $sw[2]); ?>">
                                    <?php if ($frame !== '') : ?>
                                        <img src="<?php echo esc_url($frame); ?>" alt="" width="40" height="40" loading="lazy" decoding="async" />
                                    <?php elseif ($badge !== '') : ?>
                                        <img src="<?php echo esc_url($badge); ?>" alt="" width="36" height="36" loading="lazy" decoding="async" />
                                    <?php endif; ?>
                                </span>
                                <span class="hw-cosmetic-pack-opt__meta">
                                    <strong><?php echo esc_html((string) $pack['title']); ?></strong>
                                    <?php if ($exclusive !== '') : ?>
                                        <span class="hw-cosmetic-pack-opt__exclusive"><?php echo esc_html($exclusive); ?><?php echo $owns ? '' : ' · ' . esc_html__('Locked', 'default'); ?></span>
                                    <?php endif; ?>
                                    <small><?php echo esc_html((string) $pack['blurb']); ?></small>
                                </span>
                            </span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <?php
        return (string) ob_get_clean();
    }
}
