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
        $arch = $dir . 'assets/cosmetics/archetypes.css';
        if (is_readable($arch)) {
            wp_enqueue_style('hw-cosmetics-archetypes', $uri . 'assets/cosmetics/archetypes.css', $deps, 'v3-' . (string) filemtime($arch));
            $deps[] = 'hw-cosmetics-archetypes';
        }
        $css = $dir . 'CSS/HearthWriteCosmetics.css';
        if (is_readable($css)) {
            wp_enqueue_style('hw-cosmetics', $uri . 'CSS/HearthWriteCosmetics.css', $deps, 'v3-' . (string) filemtime($css));
            $deps[] = 'hw-cosmetics';
        }
        $loadout_css = $dir . 'CSS/HearthWriteCosmeticsLoadout.css';
        if (is_readable($loadout_css)) {
            wp_enqueue_style('hw-cosmetics-loadout', $uri . 'CSS/HearthWriteCosmeticsLoadout.css', $deps, (string) filemtime($loadout_css));
        }
        $js = $dir . 'JS/HearthWriteCosmetics.js';
        if (is_readable($js)) {
            wp_enqueue_script('hw-cosmetics', $uri . 'JS/HearthWriteCosmetics.js', [], 'v3-' . (string) filemtime($js), true);
            $uid = get_current_user_id();
            $embers = ($uid && function_exists('hw_embers_balance')) ? (int) hw_embers_balance($uid) : 0;
            $wisps = ($uid && function_exists('hw_wisps_balance')) ? (int) hw_wisps_balance($uid) : 0;
            $user_obj = $uid ? get_userdata($uid) : null;
            $sample_chapter_url = '';
            $packs_meta = [];
            if (function_exists('hw_cosmetic_packs_catalog')) {
                foreach (hw_cosmetic_packs_catalog() as $pid => $pdef) {
                    if (!is_array($pdef)) {
                        continue;
                    }
                    $pack_style_map = [
                        'sakura-shrine' => 'sakura',
                        'astral-orrery' => 'orrery',
                        'neon-signal-1989' => 'signal',
                        'tiffany-conservatory' => 'tiffany',
                        'kintsugi-ink-ember' => 'kintsugi',
                        'cozy-meadow' => 'cozy',
                        'pastel-cliffs' => 'pastel',
                        'pixel-dusk' => 'pixel',
                        'celestial-astrolabe' => 'celestial',
                        'botanical-herbarium' => 'botanical',
                        'neon-outrun' => 'neon',
                        'gothic-ash' => 'gothic',
                        'first-hearth' => 'phoenix',
                    ];
                    $packs_meta[$pid] = [
                        'style' => $pack_style_map[$pid] ?? 'cozy',
                        'frame_url' => (string) ($pdef['frame']['url'] ?? ''),
                        'badge_url' => (string) ($pdef['badge']['url'] ?? ''),
                        'banner_url' => (string) ($pdef['atmosphere']['url'] ?? ''),
                        'divider_url' => (string) ($pdef['divider']['url'] ?? ''),
                        'cursor_url' => (string) ($pdef['cursor']['url'] ?? ''),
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
                    'profile' => $uid ? add_query_arg('user', $uid, home_url('/profile/')) : home_url('/'),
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
        $logged_in = is_user_logged_in();
        $uid = $logged_in ? get_current_user_id() : 0;
        $login_url = wp_login_url(home_url('/cosmetics/'));
        $embers = ($logged_in && function_exists('hw_embers_balance')) ? (int) hw_embers_balance($uid) : 0;
        $wisps = ($logged_in && function_exists('hw_wisps_balance')) ? (int) hw_wisps_balance($uid) : 0;
        $categories = hw_cosmetics_categories();
        $rarities = hw_cosmetics_rarities();
        $shop = function_exists('hw_cosmetics_shop_list_for_hub')
            ? hw_cosmetics_shop_list_for_hub($uid, ['sort' => 'rarity'])
            : hw_cosmetics_shop_list(['sort' => 'rarity']);
        $owned_map = ($uid > 0 && function_exists('hw_cosmetics_user_owned_map'))
            ? hw_cosmetics_user_owned_map($uid)
            : [];
        $non_empty_cats = [];
        foreach ($shop as &$row) {
            $rcat = sanitize_key((string) ($row['category'] ?? ''));
            if ($rcat !== '') {
                $non_empty_cats[$rcat] = true;
            }
            if (($row['kind'] ?? '') === 'pack' || ($row['kind'] ?? '') === 'room_theme') {
                $non_empty_cats['theme_pack'] = true;
                continue;
            }
            $row['owned'] = $uid > 0 && !empty($owned_map[(int) ($row['id'] ?? 0)]);
        }
        unset($row);
        $visible_categories = array_values(array_filter($categories, static function (string $cat) use ($non_empty_cats): bool {
            if (in_array($cat, ['badge', 'sticker_pack', 'room_theme'], true)) {
                return !empty($non_empty_cats[$cat]);
            }
            return !empty($non_empty_cats[$cat]);
        }));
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
            'theme_pack' => __('Grand Bundles & Packs', 'default'),
            'avatar_frame' => __('Avatar frames', 'default'),
            'profile_backdrop' => __('Backdrops & Hover Cards', 'default'),
            'container_style' => __('Container styles', 'default'),
            'nameplate_kit' => __('Nameplate kits', 'default'),
            'shelf_style' => __('Shelf & Spine styles', 'default'),
            'spotlight_fx' => __('Spotlight glow', 'default'),
            'interaction_fx' => __('Cursor & Interaction FX', 'default'),
            'reader_kit' => __('Reader editions', 'default'),
            'sticker_pack' => __('Sticker & Pin packs', 'default'),
            'badge' => __('Badges', 'default'),
            'shelf_material' => __('Shelf materials', 'default'),
            'bg_texture' => __('Wall textures', 'default'),
            'window_scene' => __('Window scenes', 'default'),
            'ledge_prop' => __('Ledge props', 'default'),
            'reader_divider' => __('Chapter dividers', 'default'),
            'reader_paper' => __('Reader paper', 'default'),
            'typing_fx' => __('Typing effects', 'default'),
            'profile_banner' => __('Profile banners', 'default'),
            'banner' => __('Profile banners', 'default'),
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
        <main class="lib md md-cos hw-cosmetics" id="cosmetics" data-hw-cosmetics<?php echo $logged_in ? '' : ' data-hw-guest="1" data-hw-login-url="' . esc_url($login_url) . '"'; ?>
             data-embers="<?php echo esc_attr((string) $embers); ?>"
             data-wisps="<?php echo esc_attr((string) $wisps); ?>">
            <div class="lib-top">
                <h1 class="lib-h1"><?php esc_html_e('Cosmetics', 'default'); ?></h1>
                <div class="lib-top-r">
                    <span class="clay-pill m2-bal">
                        <span><?php echo function_exists('hw_currency_icon_svg') ? hw_currency_icon_svg('wisp') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><b data-hw-wisps-balance><?php echo esc_html(number_format_i18n($wisps)); ?></b> <i><?php echo esc_html(function_exists('hw_wisps_label') ? hw_wisps_label(true) : __('Wisps', 'default')); ?></i></span>
                        <span><?php echo function_exists('hw_currency_icon_svg') ? hw_currency_icon_svg('ember') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><b data-hw-embers-balance><?php echo esc_html(number_format_i18n($embers)); ?></b> <i><?php echo esc_html(function_exists('hw_embers_label') ? hw_embers_label(true) : __('Embers', 'default')); ?></i></span>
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
                <section class="lib-slab m2c-shop" aria-label="<?php esc_attr_e('Shop', 'default'); ?>">
                    <div class="m2c-toolbar" data-hw-cosmetics-filters>
                        <div class="m2c-cat-bar" data-hw-cat-bar>
                            <button type="button" class="m2c-cat-nav m2c-cat-nav--prev" data-hw-cat-prev aria-label="<?php esc_attr_e('Scroll categories left', 'default'); ?>">&#8249;</button>
                            <div class="m2c-cat-pills" data-hw-cat-track role="tablist" aria-label="<?php esc_attr_e('Shop categories', 'default'); ?>">
                                <button type="button" class="m2c-cat-pill is-active" data-hw-cat-pill="" aria-selected="true"><?php esc_html_e('All', 'default'); ?></button>
                                <?php foreach ($visible_categories as $cat) : ?>
                                    <button type="button" class="m2c-cat-pill" data-hw-cat-pill="<?php echo esc_attr($cat); ?>" aria-selected="false"><?php echo esc_html($cat_labels[$cat] ?? $cat); ?></button>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="m2c-cat-nav m2c-cat-nav--next" data-hw-cat-next aria-label="<?php esc_attr_e('Scroll categories right', 'default'); ?>">&#8250;</button>
                        </div>
                        <div class="m2c-toolbar-r">
                            <select class="screen-reader-text" data-hw-filter="category" aria-hidden="true" tabindex="-1">
                                <option value=""><?php esc_html_e('All categories', 'default'); ?></option>
                                <?php foreach ($visible_categories as $cat) : ?>
                                    <option value="<?php echo esc_attr($cat); ?>"><?php echo esc_html($cat_labels[$cat] ?? $cat); ?></option>
                                <?php endforeach; ?>
                            </select>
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
            <div class="m2c-gift-modal" data-hw-buy-modal hidden role="dialog" aria-modal="true" aria-labelledby="hw-cosmetics-buy-title">
                <div class="m2c-gift-modal__backdrop" data-hw-buy-close></div>
                <div class="m2c-gift-modal__panel lib-slab">
                    <header class="csh">
                        <h2 id="hw-cosmetics-buy-title" class="cst"><?php esc_html_e('Confirm Purchase', 'default'); ?></h2>
                        <button type="button" class="cbtn sm" data-hw-buy-close aria-label="<?php esc_attr_e('Close', 'default'); ?>">&times;</button>
                    </header>
                    <p class="m2c-gift-modal__item" data-hw-buy-item-label></p>
                    <p class="m2c-buy-modal__note" data-hw-buy-note><?php esc_html_e('Confirm to add this cosmetic to your inventory, or send it as a gift to a friend.', 'default'); ?></p>
                    <div class="m2c-gift-actions">
                        <button type="button" class="cbtn pri" data-hw-buy-confirm><?php esc_html_e('Confirm Purchase', 'default'); ?></button>
                        <button type="button" class="cbtn" data-hw-buy-gift hidden><?php esc_html_e('Gift to a Friend', 'default'); ?></button>
                        <button type="button" class="cbtn" data-hw-buy-close><?php esc_html_e('Cancel', 'default'); ?></button>
                    </div>
                </div>
            </div>
            <div class="m2c-gift-modal" data-hw-gift-modal hidden role="dialog" aria-modal="true" aria-labelledby="hw-cosmetics-gift-title">
                <div class="m2c-gift-modal__backdrop" data-hw-gift-close></div>
                <div class="m2c-gift-modal__panel lib-slab">
                    <header class="csh">
                        <h2 id="hw-cosmetics-gift-title" class="cst"><?php esc_html_e('Gift to a Friend', 'default'); ?></h2>
                        <button type="button" class="cbtn sm" data-hw-gift-close aria-label="<?php esc_attr_e('Close', 'default'); ?>">&times;</button>
                    </header>
                    <p class="m2c-gift-modal__item" data-hw-gift-item-label></p>
                    <form class="m2c-gift-form" data-hw-gift-form>
                        <input type="hidden" name="item_id" value="0" data-hw-gift-item-id />
                        <input type="hidden" name="pack_id" value="" data-hw-gift-pack-id />
                        <input type="hidden" name="recipient_id" value="0" data-hw-gift-recipient-id />
                        <label class="m2c-gift-field">
                            <span><?php esc_html_e('Recipient username', 'default'); ?></span>
                            <div class="m2c-gift-lookup">
                                <input type="text" name="username" placeholder="<?php esc_attr_e('@username', 'default'); ?>" autocomplete="off" data-hw-gift-username required />
                                <button type="button" class="cbtn sm" data-hw-gift-find><?php esc_html_e('Find', 'default'); ?></button>
                            </div>
                        </label>
                        <div class="m2c-gift-recipient md-well" data-hw-gift-recipient hidden></div>
                        <label class="m2c-gift-field">
                            <span><?php esc_html_e('Gift note (optional)', 'default'); ?></span>
                            <input type="text" name="note" maxlength="180" placeholder="<?php esc_attr_e('Enjoy this cosmetic!', 'default'); ?>" data-hw-gift-note />
                        </label>
                        <p class="hw-cosmetics__msg" data-hw-gift-msg hidden></p>
                        <div class="m2c-gift-actions">
                            <button type="submit" class="cbtn pri" data-hw-gift-submit disabled><?php esc_html_e('Send Gift', 'default'); ?></button>
                            <button type="button" class="cbtn" data-hw-gift-close><?php esc_html_e('Cancel', 'default'); ?></button>
                        </div>
                    </form>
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
        $avatar_url = (string) ($item['avatar_url'] ?? '');
        if ($avatar_url === '' && is_user_logged_in()) {
            $avatar_url = (string) get_avatar_url(get_current_user_id(), ['size' => 128]);
        }
        $theme_url = (string) ($item['theme_url'] ?? '');
        $is_room_theme = (($item['kind'] ?? '') === 'room_theme');

        if ($is_room_theme && $theme_url !== '') {
            return '<div class="m2c-shop-backdrop" aria-hidden="true"><img src="' . esc_url($theme_url) . '" alt="" loading="lazy" decoding="async" /></div>';
        }
        if ($frame_url !== '' || $theme_url !== '') {
            ob_start();
            ?>
            <div class="m2c-pk-scene hw-cosmetic-pack--<?php echo esc_attr(sanitize_html_class($pack_id)); ?>" aria-hidden="true">
                <?php if ($theme_url !== '') : ?>
                    <?php
                    if (function_exists('hw_cosmetics_render_media_tag')) {
                        $hw_bg_tag = hw_cosmetics_render_media_tag($theme_url, [
                            'alpha' => false,
                            'class' => 'm2c-pk-scene__bg',
                            'autoplay' => false,
                            'hover_play' => true,
                            'preload' => 'metadata',
                        ]);
                        echo $hw_bg_tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    } else {
                        echo '<img class="m2c-pk-scene__bg" src="' . esc_url($theme_url) . '" alt="" loading="lazy" decoding="async" />';
                    }
                    ?>
                    <span class="m2c-pk-scene__veil"></span>
                <?php endif; ?>
                <?php if ($frame_url !== '') : ?>
                    <span class="m2c-pk-av">
                        <?php if ($avatar_url !== '') : ?>
                            <img class="m2c-pk-av__img" src="<?php echo esc_url($avatar_url); ?>" alt="" width="74" height="74" loading="lazy" decoding="async" />
                        <?php endif; ?>
                        <?php
                        if (function_exists('hw_cosmetics_render_media_tag')) {
                            $hw_frame_tag = hw_cosmetics_render_media_tag($frame_url, [
                                'alpha' => true,
                                'class' => 'm2c-pk-av__frame',
                                'width' => 128,
                                'height' => 128,
                                'autoplay' => false,
                                'hover_play' => true,
                                'preload' => 'metadata',
                            ]);
                            echo $hw_frame_tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        } else {
                            echo '<img class="m2c-pk-av__frame" src="' . esc_url($frame_url) . '" alt="" width="128" height="128" loading="lazy" decoding="async" />';
                        }
                        ?>
                    </span>
                <?php endif; ?>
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

require_once __DIR__ . '/HearthWriteCosmeticsRenderCards.php';
