<?php
/**
 * Cosmetics hub shortcode — shop and inventory (Wallet-style).
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_cosmetics_is_page')) {
    function hw_cosmetics_is_page() {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return false;
        }
        if ($post->post_name === 'cosmetics') {
            return true;
        }
        return has_shortcode((string) $post->post_content, 'hearthwrite_cosmetics');
    }
}

if (!function_exists('hw_cosmetics_ensure_page')) {
    function hw_cosmetics_ensure_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $stored_id = (int) get_option('hw_cosmetics_page_id', 0);
        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_status === 'publish') {
                return;
            }
        }
        $existing = get_page_by_path('cosmetics', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if ($existing->post_status !== 'publish') {
                wp_update_post(['ID' => $existing->ID, 'post_status' => 'publish']);
            }
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_cosmetics')) {
                wp_update_post(['ID' => $existing->ID, 'post_content' => '[hearthwrite_cosmetics]']);
            }
            update_option('hw_cosmetics_page_id', $existing->ID);
            return;
        }
        $page_id = wp_insert_post([
            'post_title' => 'Cosmetics',
            'post_name' => 'cosmetics',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_cosmetics]',
        ], true);
        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_cosmetics_page_id', (int) $page_id);
        }
    }
}
add_action('init', 'hw_cosmetics_ensure_page', 13);

if (!function_exists('hw_cosmetics_enqueue_assets')) {
    function hw_cosmetics_enqueue_assets() {
        if (is_admin() || !hw_cosmetics_is_page()) {
            return;
        }
        $dir = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $deps = [];
        $fe = $dir . 'CSS/HearthWriteFrontendTokens.css';
        if (is_readable($fe)) {
            wp_enqueue_style('kchw-hw-frontend-tokens', $uri . 'CSS/HearthWriteFrontendTokens.css', [], (string) filemtime($fe));
            $deps[] = 'kchw-hw-frontend-tokens';
        }
        if (wp_style_is('kchw-hw-design-tokens', 'registered') || wp_style_is('kchw-hw-design-tokens', 'enqueued')) {
            $deps[] = 'kchw-hw-design-tokens';
        }
        $packs = $dir . 'CSS/HearthWriteCosmeticPacks.css';
        if (is_readable($packs)) {
            wp_enqueue_style('hw-cosmetic-packs', $uri . 'CSS/HearthWriteCosmeticPacks.css', $deps, (string) filemtime($packs));
            $deps[] = 'hw-cosmetic-packs';
        }
        $flair = $dir . 'CSS/HearthWriteCosmeticsFlair.css';
        if (is_readable($flair)) {
            wp_enqueue_style('hw-cosmetics-flair', $uri . 'CSS/HearthWriteCosmeticsFlair.css', $deps, (string) filemtime($flair));
            $deps[] = 'hw-cosmetics-flair';
        }
        $css = $dir . 'CSS/HearthWriteCosmetics.css';
        if (is_readable($css)) {
            wp_enqueue_style('hw-cosmetics', $uri . 'CSS/HearthWriteCosmetics.css', $deps, (string) filemtime($css));
            $deps[] = 'hw-cosmetics';
        }
        $loadout_css = $dir . 'CSS/HearthWriteCosmeticsLoadout.css';
        if (is_readable($loadout_css)) {
            wp_enqueue_style('hw-cosmetics-loadout', $uri . 'CSS/HearthWriteCosmeticsLoadout.css', $deps, (string) filemtime($loadout_css));
        }
        $js = $dir . 'JS/HearthWriteCosmetics.js';
        if (is_readable($js)) {
            wp_enqueue_script('hw-cosmetics', $uri . 'JS/HearthWriteCosmetics.js', [], (string) filemtime($js), true);
            $uid = get_current_user_id();
            $embers = ($uid && function_exists('hw_embers_balance')) ? (int) hw_embers_balance($uid) : 0;
            $wisps = ($uid && function_exists('hw_wisps_balance')) ? (int) hw_wisps_balance($uid) : 0;
            $user_obj = $uid ? get_userdata($uid) : null;
            $sample_chapter_url = '';
            $sample_chapters = get_posts([
                'post_type' => 'chapter',
                'post_status' => 'publish',
                'posts_per_page' => 1,
                'fields' => 'ids',
                'no_found_rows' => true,
                'orderby' => 'date',
                'order' => 'DESC',
            ]);
            if (!empty($sample_chapters)) {
                $sample_chapter_url = (string) get_permalink((int) $sample_chapters[0]);
            }
            $packs_meta = [];
            if (function_exists('hw_cosmetic_packs_catalog')) {
                foreach (hw_cosmetic_packs_catalog() as $pid => $pdef) {
                    if (!is_array($pdef)) {
                        continue;
                    }
                    $packs_meta[$pid] = [
                        'frame_url' => (string) ($pdef['frame']['url'] ?? ''),
                        'badge_url' => (string) ($pdef['badge']['url'] ?? ''),
                        'banner_url' => (string) ($pdef['atmosphere']['url'] ?? ''),
                        'divider_url' => (string) ($pdef['divider']['url'] ?? ''),
                        'username_effect' => (string) ($pdef['username']['effect'] ?? ''),
                    ];
                }
            }
            wp_localize_script('hw-cosmetics', 'hwCosmetics', [
                'ajax' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('hw_story_nonce'),
                'walletUrl' => home_url('/wallet/'),
                'balances' => ['embers' => $embers, 'wisps' => $wisps],
                'user' => [
                    'name' => $user_obj ? (string) $user_obj->display_name : __('Reader', 'default'),
                    'avatar' => $uid ? (string) get_avatar_url($uid, ['size' => 96]) : '',
                ],
                'previewUrls' => [
                    'home' => home_url('/'),
                    'library' => home_url('/library/'),
                    'profile' => $uid ? home_url('/profile/') : home_url('/'),
                    'reader' => $sample_chapter_url,
                ],
                'flairCssUrl' => is_readable($flair) ? $uri . 'CSS/HearthWriteCosmeticsFlair.css?v=' . (string) filemtime($flair) : '',
                'packsCssUrl' => is_readable($packs) ? $uri . 'CSS/HearthWriteCosmeticPacks.css?v=' . (string) filemtime($packs) : '',
                'packsMeta' => $packs_meta,
                'packSwatches' => function_exists('hw_cosmetics_pack_swatch_map') ? hw_cosmetics_pack_swatch_map() : [],
                'i18n' => [
                    'error' => __('Something went wrong.', 'default'),
                    'bought' => __('Added to your inventory.', 'default'),
                    'equipped' => __('Equipped.', 'default'),
                    'unequipped' => __('Unequipped.', 'default'),
                    'returnsLater' => __('Returns in future seasons.', 'default'),
                    'owned' => __('Owned', 'default'),
                    'buy' => __('Buy', 'default'),
                    'equip' => __('Equip', 'default'),
                    'unequip' => __('Unequip', 'default'),
                    'preview' => __('Preview', 'default'),
                    'earnOnly' => __('Earn only', 'default'),
                    'wisps' => function_exists('hw_wisps_label') ? hw_wisps_label(true) : __('Wisps', 'default'),
                    'embers' => function_exists('hw_embers_label') ? hw_embers_label(true) : __('Embers', 'default'),
                ],
            ]);
            $loadout_js = $dir . 'JS/HearthWriteCosmeticsLoadout.js';
            if (is_readable($loadout_js)) {
                wp_enqueue_script('hw-cosmetics-loadout', $uri . 'JS/HearthWriteCosmeticsLoadout.js', ['hw-cosmetics'], (string) filemtime($loadout_js), true);
            }
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_cosmetics_enqueue_assets', 45);

add_filter('body_class', static function ($classes) {
    if (function_exists('hw_cosmetics_is_page') && hw_cosmetics_is_page()) {
        $classes[] = 'hw-cosmetics-page';
        $classes[] = 'hw-hide-entry-title';
    }
    return $classes;
});

if (!function_exists('hw_cosmetics_shortcode')) {
    function hw_cosmetics_shortcode() {
        if (!is_user_logged_in()) {
            $login = wp_login_url(home_url('/cosmetics/'));
            ob_start();
            ?>
            <main class="lib md md-cos hw-cosmetics" data-hw-cosmetics>
                <div class="lib-top"><h1 class="lib-h1"><?php esc_html_e('Cosmetics', 'default'); ?></h1></div>
                <section class="lib-slab nt-gate">
                    <p><?php esc_html_e('Sign in to browse flair for your profile, comments, and reviews.', 'default'); ?></p>
                    <a class="cbtn pri" href="<?php echo esc_url($login); ?>"><?php esc_html_e('Sign in', 'default'); ?></a>
                </section>
            </main>
            <?php
            return ob_get_clean();
        }

        $uid = get_current_user_id();
        $embers = function_exists('hw_embers_balance') ? (int) hw_embers_balance($uid) : 0;
        $wisps = function_exists('hw_wisps_balance') ? (int) hw_wisps_balance($uid) : 0;
        $categories = hw_cosmetics_categories();
        $rarities = hw_cosmetics_rarities();
        $shop = function_exists('hw_cosmetics_shop_list_for_hub')
            ? hw_cosmetics_shop_list_for_hub($uid, ['sort' => 'rarity'])
            : hw_cosmetics_shop_list(['sort' => 'rarity']);
        foreach ($shop as &$row) {
            if (($row['kind'] ?? '') === 'pack') {
                continue;
            }
            $row['owned'] = hw_cosmetics_user_owns($uid, (int) $row['id']);
        }
        unset($row);
        $inventory = function_exists('hw_cosmetics_inventory_list_for_hub')
            ? hw_cosmetics_inventory_list_for_hub($uid)
            : hw_cosmetics_inventory_list($uid);
        $equipped = hw_cosmetics_equipped_map($uid);
        $active_pack = function_exists('hw_cosmetic_pack_resolve') ? hw_cosmetic_pack_resolve($uid) : null;
        if (is_array($active_pack) && !empty($active_pack['id'])) {
            $equipped['theme_pack'] = [
                'id' => 0,
                'name' => (string) ($active_pack['title'] ?? $active_pack['id']),
                'category' => 'theme_pack',
            ];
        }
        $room_themes = function_exists('hw_ui_theme_owned_catalog')
            ? hw_ui_theme_owned_catalog($uid)
            : (function_exists('hw_ui_theme_catalog') ? hw_ui_theme_catalog() : []);
        $active_room_theme = function_exists('hw_ui_theme_get') ? hw_ui_theme_get($uid) : 'ember';
        $room_part_labels = function_exists('hw_ui_theme_part_keys') ? hw_ui_theme_part_keys() : [];
        $room_parts = function_exists('hw_ui_theme_parts_get') ? hw_ui_theme_parts_get($uid) : [];
        if (isset($room_themes[$active_room_theme])) {
            $equipped['room_theme'] = [
                'id' => 0,
                'name' => (string) ($room_themes[$active_room_theme]['label'] ?? $active_room_theme),
                'category' => 'room_theme',
            ];
        }
        $appearance_url = home_url('/settings/#appearance');
        $wallet_url = home_url('/wallet/');
        $cat_labels = [
            'room_theme' => __('Site theme', 'default'),
            'theme_pack' => __('Theme packs', 'default'),
            'shelf_material' => __('Shelf materials', 'default'),
            'bg_texture' => __('Wall textures', 'default'),
            'window_scene' => __('Window scenes', 'default'),
            'ledge_prop' => __('Ledge props', 'default'),
            'reader_divider' => __('Chapter dividers', 'default'),
            'reader_paper' => __('Reader paper', 'default'),
            'typing_fx' => __('Typing effects', 'default'),
            'profile_banner' => __('Profile banners', 'default'),
            'banner' => __('Profile banners', 'default'),
            'avatar_frame' => __('Avatar frames', 'default'),
            'badge' => __('Badges', 'default'),
            'username_fx' => __('Username effects', 'default'),
            'username_effect' => __('Username effects', 'default'),
            'action_fx' => __('Action effects', 'default'),
        ];

        $owned_n = count($inventory);
        $loadout_snap = function_exists('hw_cosmetics_loadout_snapshot') ? hw_cosmetics_loadout_snapshot($uid) : null;
        $equipped_n = is_array($loadout_snap) ? (int) ($loadout_snap['active_count'] ?? count($equipped)) : count($equipped);
        $name = wp_get_current_user()->display_name;
        ob_start();
        ?>
        <main class="lib md md-cos hw-cosmetics" id="cosmetics" data-hw-cosmetics
             data-embers="<?php echo esc_attr((string) $embers); ?>"
             data-wisps="<?php echo esc_attr((string) $wisps); ?>">
            <div class="lib-top">
                <h1 class="lib-h1"><?php esc_html_e('Cosmetics', 'default'); ?></h1>
                <div class="lib-top-r">
                    <span class="clay-pill m2-bal">
                        <span><b data-hw-wisps-balance><?php echo esc_html(number_format_i18n($wisps)); ?></b> <i><?php echo esc_html(function_exists('hw_wisps_label') ? hw_wisps_label(true) : __('Wisps', 'default')); ?></i></span>
                        <span><b data-hw-embers-balance><?php echo esc_html(number_format_i18n($embers)); ?></b> <i><?php echo esc_html(function_exists('hw_embers_label') ? hw_embers_label(true) : __('Embers', 'default')); ?></i></span>
                    </span>
                    <a class="cbtn" href="<?php echo esc_url($wallet_url); ?>"><?php esc_html_e('Wallet', 'default'); ?></a>
                    <div class="lib-tabs" role="tablist" aria-label="<?php esc_attr_e('Cosmetics sections', 'default'); ?>">
                        <button type="button" class="lib-tab on is-active" role="tab" data-hw-cosmetics-nav="shop" aria-selected="true"><span class="lt"><?php esc_html_e('Shop', 'default'); ?></span></button>
                        <button type="button" class="lib-tab" role="tab" data-hw-cosmetics-nav="loadout" aria-selected="false"><span class="lt"><?php esc_html_e('Loadout', 'default'); ?></span><b class="ln"><?php echo esc_html(number_format_i18n($equipped_n)); ?></b></button>
                        <button type="button" class="lib-tab" role="tab" data-hw-cosmetics-nav="inventory" aria-selected="false"><span class="lt"><?php esc_html_e('Inventory', 'default'); ?></span><b class="ln"><?php echo esc_html(number_format_i18n($owned_n)); ?></b></button>
                    </div>
                </div>
            </div>
            <p class="hw-cosmetics__msg" data-hw-cosmetics-msg hidden></p>

            <div id="loadout" data-hw-cosmetics-panel="loadout" hidden>
                <?php
                if (function_exists('hw_cosmetics_render_loadout_panel')) {
                    echo hw_cosmetics_render_loadout_panel($uid); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                }
                ?>
            </div>

            <div id="shop" data-hw-cosmetics-panel="shop">
                <section class="lib-slab m2c-hero" aria-label="<?php esc_attr_e('Equipped', 'default'); ?>">
                    <div class="m2c-hero__loadout">
                        <header class="csh"><h2 class="cst"><?php esc_html_e('Equipped', 'default'); ?></h2></header>
                        <div class="md-well m2c-id">
                            <?php
                            if (function_exists('hw_cosmetics_flair_avatar_html')) {
                                echo hw_cosmetics_flair_avatar_html($uid, '', ['class' => 'hw-flair-avatar m2c-id__av-wrap', 'size' => 56]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            } else {
                                echo '<img class="m2c-id__av" src="' . esc_url(get_avatar_url($uid, ['size' => 96])) . '" alt="" width="56" height="56" loading="lazy" decoding="async" />';
                            }
                            ?>
                            <div>
                                <div class="m2c-nm">
                                    <?php
                                    echo function_exists('hw_cosmetics_display_name_html')
                                        ? hw_cosmetics_display_name_html($uid, $name) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                        : esc_html($name);
                                    ?>
                                </div>
                                <div class="m2c-slots">
                                    <?php if ($equipped === []) : ?>
                                        <span><?php esc_html_e('Nothing equipped.', 'default'); ?></span>
                                    <?php else : ?>
                                        <?php foreach ($equipped as $eq_cat => $eq_item) : ?>
                                            <span><?php echo esc_html($cat_labels[$eq_cat] ?? ucfirst((string) $eq_cat)); ?>: <b><?php echo esc_html((string) ($eq_item['name'] ?? '')); ?></b></span>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="m2c-own">
                        <div class="jc-stat"><b><?php echo esc_html(number_format_i18n($owned_n)); ?></b><span><?php esc_html_e('Owned', 'default'); ?></span></div>
                        <div class="jc-stat"><b><?php echo esc_html(number_format_i18n($equipped_n)); ?></b><span><?php esc_html_e('Equipped', 'default'); ?></span></div>
                        <div class="jc-stat"><b><?php echo esc_html(number_format_i18n(count($shop))); ?></b><span><?php esc_html_e('Catalog', 'default'); ?></span></div>
                    </div>
                </section>
                <section class="lib-slab m2c-shop" aria-label="<?php esc_attr_e('Shop', 'default'); ?>">
                    <header class="csh">
                        <h2 class="cst"><?php esc_html_e('Shop', 'default'); ?></h2>
                        <div class="cshr"><span class="clay-pill lib-count"><?php echo esc_html(number_format_i18n(count($shop))); ?></span></div>
                    </header>
                    <div class="m2c-filters" data-hw-cosmetics-filters>
                        <label class="lib-sort">
                            <span class="screen-reader-text"><?php esc_html_e('Category', 'default'); ?></span>
                            <select data-hw-filter="category">
                                <option value=""><?php esc_html_e('All categories', 'default'); ?></option>
                                <?php foreach ($categories as $cat) : ?>
                                    <option value="<?php echo esc_attr($cat); ?>"><?php echo esc_html($cat_labels[$cat] ?? $cat); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="lib-sort">
                            <span class="screen-reader-text"><?php esc_html_e('Rarity', 'default'); ?></span>
                            <select data-hw-filter="rarity">
                                <option value=""><?php esc_html_e('All rarities', 'default'); ?></option>
                                <?php foreach ($rarities as $r) : ?>
                                    <option value="<?php echo esc_attr($r); ?>"><?php echo esc_html(ucfirst($r)); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="lib-sort">
                            <span class="screen-reader-text"><?php esc_html_e('Currency', 'default'); ?></span>
                            <select data-hw-filter="currency">
                                <option value=""><?php esc_html_e('Any currency', 'default'); ?></option>
                                <option value="site_currency"><?php esc_html_e('Wisps', 'default'); ?></option>
                                <option value="real_money"><?php esc_html_e('Embers', 'default'); ?></option>
                            </select>
                        </label>
                        <label class="lib-sort">
                            <span class="screen-reader-text"><?php esc_html_e('Sort', 'default'); ?></span>
                            <select data-hw-filter="sort">
                                <option value="rarity"><?php esc_html_e('Rarity', 'default'); ?></option>
                                <option value="price_asc"><?php esc_html_e('Price ↑', 'default'); ?></option>
                                <option value="price_desc"><?php esc_html_e('Price ↓', 'default'); ?></option>
                                <option value="name"><?php esc_html_e('Name', 'default'); ?></option>
                            </select>
                        </label>
                    </div>
                    <div data-hw-cosmetics-shop>
                        <?php echo hw_cosmetics_render_shop_groups($shop, $cat_labels); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </div>
                </section>
            </div>

            <div id="inventory" data-hw-cosmetics-panel="inventory" hidden>
                <section class="lib-slab" aria-label="<?php esc_attr_e('Loadout', 'default'); ?>">
                    <header class="csh"><h2 class="cst"><?php esc_html_e('Loadout', 'default'); ?></h2></header>
                    <div class="md-well m2c-slots" data-hw-cosmetics-loadout>
                        <?php if ($equipped === []) : ?>
                            <span><?php esc_html_e('Nothing equipped.', 'default'); ?></span>
                        <?php else : ?>
                            <?php foreach ($equipped as $eq_cat => $eq_item) : ?>
                                <span><?php echo esc_html($cat_labels[$eq_cat] ?? ucfirst((string) $eq_cat)); ?>: <b><?php echo esc_html((string) ($eq_item['name'] ?? '')); ?></b></span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>

                <?php if ($room_themes !== []) : ?>
                <section class="lib-slab m2c-rooms" aria-label="<?php esc_attr_e('Site-wide room themes', 'default'); ?>">
                    <header class="csh">
                        <h2 class="cst"><?php esc_html_e('Site-wide themes', 'default'); ?></h2>
                        <div class="cshr">
                            <a class="clay-pill section-link" href="<?php echo esc_url($appearance_url); ?>"><?php esc_html_e('Appearance', 'default'); ?></a>
                            <span class="clay-pill lib-count"><?php echo esc_html(number_format_i18n(count($room_themes))); ?></span>
                        </div>
                    </header>

                    <div class="md-well m2c-room-parts" data-hw-room-parts>
                        <span class="m2c-room-parts__lbl"><?php esc_html_e('Active theme parts', 'default'); ?></span>
                        <div class="m2c-room-parts__list">
                            <?php foreach ($room_part_labels as $pkey => $plabel) :
                                $checked = !array_key_exists($pkey, $room_parts) || !empty($room_parts[$pkey]);
                                ?>
                                <label class="m2c-part-toggle">
                                    <input type="checkbox" data-hw-theme-part-toggle="<?php echo esc_attr($pkey); ?>" <?php checked($checked); ?> />
                                    <span><?php echo esc_html($plabel); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="m2c-room-grid" data-hw-room-theme-grid>
                        <?php foreach ($room_themes as $tkey => $tinfo) :
                            $is_active = ($tkey === $active_room_theme);
                            $win_url = (string) ($tinfo['window_url'] ?? '');
                            $attrs = is_array($tinfo['attributes'] ?? null) ? $tinfo['attributes'] : [];
                            ?>
                            <article class="md-well m2c-room-card<?php echo $is_active ? ' is-equipped' : ''; ?>" data-hw-room-card="<?php echo esc_attr($tkey); ?>">
                                <div class="m2c-room-card__media">
                                    <?php if ($win_url !== '') : ?>
                                        <img src="<?php echo esc_url($win_url); ?>" alt="" loading="lazy" decoding="async" />
                                    <?php else : ?>
                                        <span class="m2c-room-card__default" aria-hidden="true"></span>
                                    <?php endif; ?>
                                </div>
                                <div class="m2c-room-card__body">
                                    <div class="m2c-ih">
                                        <h3><?php echo esc_html((string) ($tinfo['label'] ?? $tkey)); ?></h3>
                                        <span class="md-chip"><?php echo !empty($tinfo['free']) ? esc_html__('Free', 'default') : esc_html__('Owned', 'default'); ?></span>
                                    </div>
                                    <div class="m2c-room-card__attrs">
                                        <?php foreach ($attrs as $attr_label) : ?>
                                            <span class="m2c-room-attr"><?php echo esc_html((string) $attr_label); ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="m2c-actions">
                                        <button type="button" class="cbtn sm m2c-pv-btn"
                                                data-hw-preview
                                                data-preview-kind="room_theme"
                                                data-preview-category="room_theme"
                                                data-preview-pack="<?php echo esc_attr($tkey); ?>"
                                                data-preview-name="<?php echo esc_attr((string) ($tinfo['label'] ?? $tkey)); ?>"
                                                data-preview-rarity="free"
                                                data-preview-img="<?php echo esc_url($win_url); ?>">
                                            <?php esc_html_e('Preview', 'default'); ?>
                                        </button>
                                        <button type="button" class="cbtn sm m2-block<?php echo $is_active ? '' : ' pri'; ?>" data-hw-room-theme-equip="<?php echo esc_attr($tkey); ?>" <?php disabled($is_active); ?>>
                                            <?php echo $is_active ? esc_html__('Equipped', 'default') : esc_html__('Equip theme', 'default'); ?>
                                        </button>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>
                <section class="lib-slab" aria-label="<?php esc_attr_e('Collection', 'default'); ?>">
                    <header class="csh">
                        <h2 class="cst"><?php esc_html_e('Collection', 'default'); ?></h2>
                        <div class="cshr"><span class="clay-pill lib-count"><?php echo esc_html(number_format_i18n($owned_n)); ?></span></div>
                    </header>
                    <div class="m2c-grid" data-hw-cosmetics-inventory>
                        <?php echo hw_cosmetics_render_item_cards($inventory, 'inventory', $equipped); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </div>
                </section>
            </div>

            <div class="m2c-fs-preview" data-hw-preview-modal hidden role="dialog" aria-modal="true" aria-labelledby="hw-cosmetics-preview-title">
                <div class="m2c-fs-stage" data-hw-preview-stage></div>
                <div class="m2c-fs-bar" role="region" aria-label="<?php esc_attr_e('Live preview controls', 'default'); ?>">
                    <div class="m2c-fs-bar__id">
                        <h2 id="hw-cosmetics-preview-title" class="m2c-fs-bar__title" data-hw-preview-title></h2>
                        <div class="m2c-fs-bar__meta" data-hw-preview-meta></div>
                    </div>
                    <div class="m2c-fs-bar__pages" data-hw-preview-pages></div>
                    <div class="m2c-fs-bar__actions">
                        <div class="m2c-fs-bar__cta" data-hw-preview-foot></div>
                        <button type="button" class="cbtn pri sm m2c-fs-exit" data-hw-preview-close aria-label="<?php esc_attr_e('Exit preview', 'default'); ?>">
                            <span aria-hidden="true">&times;</span>
                            <span><?php esc_html_e('Exit preview', 'default'); ?></span>
                        </button>
                    </div>
                </div>
            </div>
        </main>
        <?php
        return ob_get_clean();
    }
}
add_shortcode('hearthwrite_cosmetics', 'hw_cosmetics_shortcode');

if (!function_exists('hw_cosmetics_pack_swatch_colors')) {
    /**
     * Three catalog swatch colours for one pack.
     *
     * @return list<string>
     */
    function hw_cosmetics_pack_swatch_colors(string $pack_id) {
        $pack_id = sanitize_key((string) $pack_id);
        if ($pack_id === '' || !function_exists('hw_cosmetic_packs_catalog')) {
            return [];
        }
        foreach (hw_cosmetic_packs_catalog() as $pack) {
            if (!is_array($pack) || (string) ($pack['id'] ?? '') !== $pack_id) {
                continue;
            }
            $raw = is_array($pack['swatch'] ?? null) ? $pack['swatch'] : [];
            $sw = [];
            for ($i = 0; $i < 3; $i++) {
                $hex = sanitize_hex_color((string) ($raw[$i] ?? ''));
                if (!is_string($hex) || $hex === '') {
                    return [];
                }
                $sw[] = $hex;
            }
            return $sw;
        }
        return [];
    }
}

if (!function_exists('hw_cosmetics_pack_swatch_map')) {
    /**
     * @return array<string, list<string>>
     */
    function hw_cosmetics_pack_swatch_map() {
        $map = [];
        if (!function_exists('hw_cosmetic_packs_catalog')) {
            return $map;
        }
        foreach (hw_cosmetic_packs_catalog() as $pack) {
            if (!is_array($pack)) {
                continue;
            }
            $id = sanitize_key((string) ($pack['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $colors = hw_cosmetics_pack_swatch_colors($id);
            if (count($colors) === 3) {
                $map[$id] = $colors;
            }
        }
        return $map;
    }
}

if (!function_exists('hw_cosmetics_render_pack_preview')) {
    /**
     * Three colour bars from the pack catalog swatch.
     *
     * @param array<string,mixed> $item
     */
    function hw_cosmetics_render_pack_preview(array $item) {
        $pack_id = sanitize_key((string) ($item['pack_id'] ?? $item['asset_key'] ?? ''));
        $frame_url = (string) ($item['frame_url'] ?? '');
        $badge_url = (string) ($item['badge_url'] ?? '');
        $avatar_url = (string) ($item['avatar_url'] ?? '');
        $theme_url = (string) ($item['theme_url'] ?? '');
        if ($frame_url !== '') {
            ob_start();
            ?>
            <div class="m2c-pk-preview hw-cosmetic-pack--<?php echo esc_attr(sanitize_html_class($pack_id)); ?>" aria-hidden="true">
                <span class="m2c-pk-av">
                    <?php if ($avatar_url !== '') : ?>
                        <img class="m2c-pk-av__img" src="<?php echo esc_url($avatar_url); ?>" alt="" width="56" height="56" loading="lazy" decoding="async" />
                    <?php endif; ?>
                    <img class="m2c-pk-av__frame" src="<?php echo esc_url($frame_url); ?>" alt="" width="112" height="112" loading="lazy" decoding="async" />
                </span>
                <?php if ($badge_url !== '') : ?>
                    <img class="m2c-pk-badge" src="<?php echo esc_url($badge_url); ?>" alt="" width="24" height="24" loading="lazy" decoding="async" />
                <?php endif; ?>
            </div>
            <?php
            return (string) ob_get_clean();
        }
        if ($theme_url !== '') {
            ob_start();
            ?>
            <div class="m2c-room-card__media m2c-shop-win" aria-hidden="true">
                <img src="<?php echo esc_url($theme_url); ?>" alt="" loading="lazy" decoding="async" />
            </div>
            <?php
            return (string) ob_get_clean();
        }
        $sw = hw_cosmetics_pack_swatch_colors($pack_id);
        $style = count($sw) === 3
            ? '--hw-cp-a:' . $sw[0] . ';--hw-cp-b:' . $sw[1] . ';--hw-cp-c:' . $sw[2] . ';'
            : '';
        ob_start();
        ?>
        <div class="hw-cosmetics__swatch"<?php echo $style !== '' ? ' style="' . esc_attr($style) . '"' : ''; ?> aria-hidden="true">
            <i></i><i></i><i></i>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_cosmetics_render_item_preview')) {
    /**
     * Render rich visual artwork/flair for any non-pack cosmetic item card.
     * Guarantees zero blank empty boxes across all categories.
     *
     * @param array<string,mixed> $item
     * @param int                 $uid
     * @return string
     */
    function hw_cosmetics_render_item_preview(array $item, $uid = 0) {
        $cat = sanitize_key((string) ($item['category'] ?? ''));
        $asset_key = sanitize_html_class((string) ($item['asset_key'] ?? ''));
        $name = (string) ($item['name'] ?? '');
        $img = (string) ($item['image_url'] ?? ($item['meta']['image_url'] ?? ''));
        $frame_url = (string) ($item['frame_url'] ?? '');
        $badge_url = (string) ($item['badge_url'] ?? '');
        $scale = !empty($item['meta']['frame_scale']) ? (float) $item['meta']['frame_scale'] : 1.72;
        $uid = $uid > 0 ? absint($uid) : get_current_user_id();
        $user_obj = $uid > 0 ? get_userdata($uid) : null;
        $display_name = $user_obj ? (string) $user_obj->display_name : __('Reader', 'default');
        $av_cur = $uid > 0 ? (string) get_avatar_url($uid, ['size' => 96]) : '';

        if ($frame_url !== '' || $cat === 'avatar_frame' || $cat === 'border') {
            ob_start();
            ?>
            <div class="m2c-pk-preview m2c-item-frame-preview" aria-hidden="true">
                <span class="m2c-pk-av">
                    <?php if ($av_cur !== '') : ?>
                        <img class="m2c-pk-av__img" src="<?php echo esc_url($av_cur); ?>" alt="" width="56" height="56" loading="lazy" decoding="async" />
                    <?php endif; ?>
                    <?php if ($frame_url !== '') : ?>
                        <img class="m2c-pk-av__frame" src="<?php echo esc_url($frame_url); ?>" alt="" width="112" height="112" style="--hw-frame-scale:<?php echo esc_attr(sprintf('%.2f', $scale)); ?>" loading="lazy" decoding="async" />
                    <?php else : ?>
                        <span class="hw-cosmetic-frame hw-cosmetic-frame--<?php echo esc_attr($asset_key); ?> hw-cosmetic-frame--css"></span>
                    <?php endif; ?>
                </span>
            </div>
            <?php
            return (string) ob_get_clean();
        }

        if ($cat === 'badge') {
            $b_url = $badge_url !== '' ? $badge_url : $img;
            ob_start();
            ?>
            <div class="m2c-pv-badge m2c-pv-badge--<?php echo esc_attr($asset_key); ?>" aria-hidden="true">
                <span class="m2c-pv-badge__medallion">
                    <?php if ($b_url !== '') : ?>
                        <img src="<?php echo esc_url($b_url); ?>" alt="" width="48" height="48" loading="lazy" decoding="async" />
                    <?php elseif (function_exists('hw_cosmetics_badge_svg')) : ?>
                        <?php echo hw_cosmetics_badge_svg($asset_key, 46); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php else : ?>
                        <span class="m2c-pv-badge__glyph">&#10022;</span>
                    <?php endif; ?>
                </span>
            </div>
            <?php
            return (string) ob_get_clean();
        }

        if ($cat === 'username_fx' || $cat === 'username_effect') {
            ob_start();
            ?>
            <div class="m2c-pv-uname" aria-hidden="true">
                <span class="m2c-pv-uname__sample hw-uname--<?php echo esc_attr($asset_key); ?>">@<?php echo esc_html($display_name); ?></span>
            </div>
            <?php
            return (string) ob_get_clean();
        }

        if ($cat === 'profile_banner' || $cat === 'banner') {
            if ($img !== '') {
                return '<div class="m2c-room-card__media m2c-shop-win" aria-hidden="true"><img src="' . esc_url($img) . '" alt="" loading="lazy" decoding="async" /></div>';
            }
            return '<div class="m2c-pv-banner-fallback" aria-hidden="true"><span class="m2c-pv-banner-fallback__arch"></span><span class="m2c-pv-banner-fallback__label">' . esc_html($name) . '</span></div>';
        }

        if ($cat === 'reader_divider') {
            ob_start();
            ?>
            <div class="m2c-pv-divider" aria-hidden="true">
                <span class="m2c-pv-divider__line"></span>
                <?php if ($img !== '') : ?>
                    <img class="m2c-pv-divider__img" src="<?php echo esc_url($img); ?>" alt="" loading="lazy" decoding="async" />
                <?php else : ?>
                    <span class="m2c-pv-divider__glyph">&#10022;</span>
                <?php endif; ?>
                <span class="m2c-pv-divider__line is-short"></span>
            </div>
            <?php
            return (string) ob_get_clean();
        }

        if ($cat === 'reader_paper') {
            return '<div class="m2c-pv-paper m2c-pv-paper--' . esc_attr($asset_key) . '" aria-hidden="true"><span class="m2c-pv-paper__excerpt">' . esc_html__('“The hearthfire steadied against the dark glass…”', 'default') . '</span></div>';
        }

        if ($cat === 'typing_fx' || $cat === 'action_fx') {
            return '<div class="m2c-pv-fx m2c-pv-fx--' . esc_attr($asset_key) . '" aria-hidden="true"><span class="m2c-pv-fx__sparks"><i></i><i></i><i></i></span><span class="m2c-pv-fx__label">' . esc_html($name) . '</span></div>';
        }

        if ($img !== '') {
            return '<div class="m2c-room-card__media m2c-shop-win" aria-hidden="true"><img src="' . esc_url($img) . '" alt="" loading="lazy" decoding="async" /></div>';
        }

        return '<div class="m2c-pv-badge" aria-hidden="true"><span class="m2c-pv-badge__medallion">'
            . (function_exists('hw_cosmetics_badge_svg') ? hw_cosmetics_badge_svg($asset_key, 42) : '<span class="m2c-pv-badge__glyph">&#10022;</span>')
            . '</span></div>';
    }
}

if (!function_exists('hw_cosmetics_render_item_cards')) {
    /**
     * @param list<array<string,mixed>> $items
     * @param array<string,array>|null $equipped
     */
    function hw_cosmetics_render_item_cards(array $items, $mode = 'shop', $equipped = null) {
        if ($equipped === null) {
            $equipped = [];
        }
        $equipped_ids = [];
        foreach ($equipped as $eq) {
            $equipped_ids[(int) ($eq['id'] ?? 0)] = true;
        }
        ob_start();
        if (empty($items)) {
            echo '<p class="hw-cosmetics__empty">' . esc_html__('Nothing here yet.', 'default') . '</p>';
            return ob_get_clean();
        }
        foreach ($items as $item) {
            $is_room_theme = (($item['kind'] ?? '') === 'room_theme');
            $is_pack = $is_room_theme || (($item['kind'] ?? '') === 'pack') || !empty($item['pack_id']);
            $id = (int) ($item['id'] ?? 0);
            $pack_id = sanitize_key((string) ($item['pack_id'] ?? ''));
            $owned = !empty($item['owned']) || $mode === 'inventory';
            $is_eq = !empty($item['equipped']) || (!$is_pack && isset($equipped_ids[$id]));
            $purchasable = !empty($item['purchasable']);
            $currency = (string) ($item['currency_type'] ?? 'none');
            $price = (int) ($item['price'] ?? 0);
            $rarity = sanitize_html_class((string) ($item['rarity'] ?? 'common'));
            $source = (string) ($item['source_type'] ?? '');
            $card_class = 'md-well m2c-it';
            if ($is_room_theme) {
                $card_class = 'm2c-theme-card';
            } elseif ($is_pack) {
                $card_class = 'm2c-pk';
            }
            if ($is_eq) {
                $card_class .= ' eq on';
            }
            $cat_key = sanitize_key((string) ($item['category'] ?? ''));
            $pv_shape = 'square';
            if ($is_room_theme || in_array($cat_key, ['profile_banner', 'banner', 'window_scene', 'bg_texture', 'shelf_material', 'reader_paper', 'theme_pack'], true)) {
                $pv_shape = 'landscape';
            } elseif (in_array($cat_key, ['username_fx', 'username_effect', 'reader_divider', 'typing_fx', 'action_fx'], true)) {
                $pv_shape = 'wide';
            }
            $pv_img = (string) ($item['theme_url'] ?? $item['frame_url'] ?? $item['badge_url'] ?? $item['image_url'] ?? '');
            $pv_scale = !empty($item['meta']['frame_scale']) ? (float) $item['meta']['frame_scale'] : 1.72;
            $price_label = '';
            if ($source === 'free' && $price === 0) {
                $price_label = __('Free', 'default');
            } elseif ($currency === 'site_currency') {
                $price_label = sprintf(/* translators: %d price */ __('%d Wisps', 'default'), $price);
            } elseif ($price > 0) {
                $price_label = sprintf(/* translators: %d price */ __('%d Embers', 'default'), $price);
            }
            ?>
            <article class="<?php echo esc_attr($card_class); ?>"
                     data-item-id="<?php echo esc_attr((string) $id); ?>"
                     <?php if ($is_pack) : ?>data-pack-id="<?php echo esc_attr($pack_id); ?>"<?php endif; ?>
                     data-category="<?php echo esc_attr((string) ($item['category'] ?? '')); ?>"
                     data-shape="<?php echo esc_attr($pv_shape); ?>"
                     data-owned="<?php echo $owned ? '1' : '0'; ?>">
                <?php if ($owned) : ?><span class="m2c-own-b"><?php esc_html_e('Owned', 'default'); ?></span><?php endif; ?>
                <div class="m2c-pv m2c-pv--<?php echo esc_attr($pv_shape); ?>">
                    <?php
                    if ($is_pack) {
                        echo hw_cosmetics_render_pack_preview($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    } else {
                        echo hw_cosmetics_render_item_preview($item, get_current_user_id()); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    }
                    ?>
                </div>
                <div class="m2c-card-body">
                    <div class="m2c-ih">
                        <h3><?php echo esc_html((string) ($item['name'] ?? '')); ?></h3>
                        <span class="md-chip r-<?php echo esc_attr($rarity); ?>"><?php echo esc_html(ucfirst((string) ($item['rarity'] ?? ''))); ?></span>
                    </div>
                    <div class="m2c-pr">
                        <?php if ($price_label !== '') : ?><span class="m2c-p"><?php echo esc_html($price_label); ?></span><?php endif; ?>
                        <?php if (!empty($item['acquisition_label']) && (string) $item['acquisition_label'] !== $price_label) : ?><span class="m2c-note"><?php echo esc_html((string) $item['acquisition_label']); ?></span><?php endif; ?>
                    </div>
                    <div class="m2c-actions">
                        <button type="button" class="cbtn sm m2c-pv-btn"
                                data-hw-preview
                                data-preview-id="<?php echo esc_attr((string) $id); ?>"
                                data-preview-kind="<?php echo esc_attr($is_room_theme ? 'room_theme' : ($is_pack ? 'pack' : 'item')); ?>"
                                data-preview-category="<?php echo esc_attr($cat_key !== '' ? $cat_key : ($is_room_theme ? 'room_theme' : 'theme_pack')); ?>"
                                data-preview-asset="<?php echo esc_attr((string) ($item['asset_key'] ?? '')); ?>"
                                data-preview-pack="<?php echo esc_attr($pack_id); ?>"
                                data-preview-name="<?php echo esc_attr((string) ($item['name'] ?? '')); ?>"
                                data-preview-rarity="<?php echo esc_attr($rarity); ?>"
                                data-preview-price="<?php echo esc_attr($price_label); ?>"
                                data-preview-img="<?php echo esc_url($pv_img); ?>"
                                data-preview-scale="<?php echo esc_attr(sprintf('%.2f', $pv_scale)); ?>">
                            <?php esc_html_e('Preview', 'default'); ?>
                        </button>
                        <?php if ($mode === 'shop') : ?>
                            <?php if ($is_room_theme) : ?>
                                <button type="button" class="cbtn sm m2-block<?php echo $is_eq ? '' : ' pri'; ?>" data-hw-room-theme-equip="<?php echo esc_attr($pack_id); ?>" <?php disabled($is_eq); ?>><?php echo $is_eq ? esc_html__('Equipped', 'default') : esc_html__('Equip theme', 'default'); ?></button>
                            <?php elseif ($owned) : ?>
                                <button type="button" class="cbtn sm m2-block" disabled><?php esc_html_e('Owned', 'default'); ?></button>
                            <?php elseif ($purchasable) : ?>
                                <button type="button" class="cbtn pri sm m2-block" data-hw-buy="<?php echo esc_attr((string) $id); ?>"><?php echo ($source === 'free' && $price === 0) ? esc_html__('Claim', 'default') : esc_html__('Buy', 'default'); ?></button>
                            <?php elseif ($source === 'earned' || $source === 'author_tied') : ?>
                                <span class="m2c-note"><?php echo esc_html((string) ($item['acquisition_label'] ?? __('Earn only', 'default'))); ?></span>
                            <?php else : ?>
                                <span class="m2c-note"><?php esc_html_e('Unavailable', 'default'); ?></span>
                            <?php endif; ?>
                        <?php elseif ($is_eq) : ?>
                            <button type="button" class="cbtn sm m2-block" data-hw-unequip="<?php echo esc_attr($is_pack ? 'pack' : (string) ($item['category'] ?? '')); ?>"><?php esc_html_e('Unequip', 'default'); ?></button>
                        <?php elseif ($is_pack) : ?>
                            <button type="button" class="cbtn pri sm m2-block" data-hw-equip-pack="<?php echo esc_attr($pack_id); ?>"><?php esc_html_e('Equip', 'default'); ?></button>
                        <?php else : ?>
                            <button type="button" class="cbtn pri sm m2-block" data-hw-equip="<?php echo esc_attr((string) $id); ?>"><?php esc_html_e('Equip', 'default'); ?></button>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
            <?php
        }
        return ob_get_clean();
    }
}

if (!function_exists('hw_cosmetics_render_shop_groups')) {
    /**
     * @param list<array<string,mixed>> $items
     * @param array<string,string> $labels
     */
    function hw_cosmetics_render_shop_groups(array $items, array $labels): string {
        $themes = [];
        $packs = [];
        $cats = [];
        foreach ($items as $item) {
            $is_room_theme = (($item['kind'] ?? '') === 'room_theme');
            $is_pack = (($item['kind'] ?? '') === 'pack') || (!$is_room_theme && !empty($item['pack_id']));
            if ($is_room_theme) {
                $themes[] = $item;
            } elseif ($is_pack) {
                $packs[] = $item;
            } else {
                $cat = (string) ($item['category'] ?? 'other');
                $cats[$cat][] = $item;
            }
        }
        ob_start();
        if ($themes === [] && $packs === [] && $cats === []) {
            echo '<p class="m2c-empty">' . esc_html__('Nothing here yet.', 'default') . '</p>';
            return (string) ob_get_clean();
        }
        if ($themes !== []) {
            echo '<section class="m2c-cat m2c-cat--themes"><header class="csh"><h2 class="cst">' . esc_html__('Site-wide themes', 'default') . '</h2><div class="cshr"><span class="clay-pill lib-count">' . esc_html(number_format_i18n(count($themes))) . '</span></div></header>';
            echo '<div class="m2c-themes-grid">' . hw_cosmetics_render_item_cards($themes, 'shop') . '</div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        if ($packs !== []) {
            echo '<section class="m2c-cat"><header class="csh"><h2 class="cst">' . esc_html__('Theme packs', 'default') . '</h2><div class="cshr"><span class="clay-pill lib-count">' . esc_html(number_format_i18n(count($packs))) . '</span></div></header>';
            echo '<div class="m2c-packs">' . hw_cosmetics_render_item_cards($packs, 'shop') . '</div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        foreach ($cats as $cat => $rows) {
            $label = $labels[$cat] ?? ucfirst(str_replace('_', ' ', (string) $cat));
            $grid_mod = '';
            if ($cat === 'avatar_frame') {
                $grid_mod = ' m2c-grid--frames';
            } elseif (in_array($cat, ['username_fx', 'username_effect', 'reader_divider', 'typing_fx', 'action_fx'], true)) {
                $grid_mod = ' m2c-grid--wide';
            } elseif (in_array($cat, ['profile_banner', 'banner', 'window_scene', 'bg_texture', 'shelf_material', 'reader_paper'], true)) {
                $grid_mod = ' m2c-grid--landscape';
            }
            echo '<section class="m2c-cat"><header class="csh"><h2 class="cst">' . esc_html($label) . '</h2><div class="cshr"><span class="clay-pill lib-count">' . esc_html(number_format_i18n(count($rows))) . '</span></div></header>';
            echo '<div class="m2c-grid' . esc_attr($grid_mod) . '">' . hw_cosmetics_render_item_cards($rows, 'shop') . '</div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_cosmetics_render_showcase_profile')) {
    /**
     * Cosmetics hub Showcase was removed. Featured badges on the profile remain.
     */
    function hw_cosmetics_render_showcase_profile($user_id) {
        unset($user_id);
        return '';
    }
}
