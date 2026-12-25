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
            $sample_chapters = get_posts([
                'post_type' => 'chapter',
                'post_status' => 'publish',
                'posts_per_page' => 12,
                'no_found_rows' => true,
                'orderby' => 'date',
                'order' => 'DESC',
            ]);
            foreach ($sample_chapters as $ch_post) {
                if ($ch_post instanceof WP_Post && strlen(trim(wp_strip_all_tags((string) $ch_post->post_content))) >= 80) {
                    $sample_chapter_url = (string) get_permalink((int) $ch_post->ID);
                    break;
                }
            }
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
        <main class="lib md md-cos hw-cosmetics" id="cosmetics" data-hw-cosmetics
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
                                <?php foreach ($categories as $cat) : ?>
                                    <button type="button" class="m2c-cat-pill" data-hw-cat-pill="<?php echo esc_attr($cat); ?>" aria-selected="false"><?php echo esc_html($cat_labels[$cat] ?? $cat); ?></button>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="m2c-cat-nav m2c-cat-nav--next" data-hw-cat-next aria-label="<?php esc_attr_e('Scroll categories right', 'default'); ?>">&#8250;</button>
                        </div>
                        <div class="m2c-toolbar-r">
                            <select class="screen-reader-text" data-hw-filter="category" aria-hidden="true" tabindex="-1">
                                <option value=""><?php esc_html_e('All categories', 'default'); ?></option>
                                <?php foreach ($categories as $cat) : ?>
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
                    <img class="m2c-pk-scene__bg" src="<?php echo esc_url($theme_url); ?>" alt="" loading="lazy" decoding="async" />
                    <span class="m2c-pk-scene__veil"></span>
                <?php endif; ?>
                <?php if ($frame_url !== '') : ?>
                    <span class="m2c-pk-av">
                        <?php if ($avatar_url !== '') : ?>
                            <img class="m2c-pk-av__img" src="<?php echo esc_url($avatar_url); ?>" alt="" width="74" height="74" loading="lazy" decoding="async" />
                        <?php endif; ?>
                        <img class="m2c-pk-av__frame" src="<?php echo esc_url($frame_url); ?>" alt="" width="128" height="128" loading="lazy" decoding="async" />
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

if (!function_exists('hw_cosmetics_resolve_style_key')) {
    /**
     * Resolve every cosmetic item, pack, border, badge, or site theme to a canonical colorway key.
     *
     * @param array<string,mixed> $item
     * @return string
     */
    function hw_cosmetics_resolve_style_key(array $item) {
        $explicit = sanitize_key((string) ($item['meta']['style'] ?? ''));
        if ($explicit !== '') {
            return $explicit;
        }
        $candidates = [
            sanitize_key((string) ($item['pack_id'] ?? '')),
            sanitize_key((string) ($item['asset_key'] ?? '')),
            sanitize_key((string) ($item['slug'] ?? '')),
        ];
        $exact_map = [
            'first-hearth' => 'phoenix',
            'pack-first-hearth' => 'phoenix',
            'sakura-shrine' => 'sakura',
            'moonlit-sakura-shrine' => 'sakura',
            'astral-orrery' => 'orrery',
            'neon-signal-1989' => 'signal',
            'tiffany-conservatory' => 'tiffany',
            'kintsugi-ink-ember' => 'kintsugi',
            'cozy-meadow' => 'cozy',
            'pastel-cliffs' => 'pastel',
            'pastel-cloudberry' => 'pastel',
            'pixel-dusk' => 'pixel',
            'pixel-dusk-crown' => 'pixel',
            'celestial-astrolabe' => 'celestial',
            'botanical-herbarium' => 'botanical',
            'botanical-study' => 'botanical',
            'neon-outrun' => 'neon',
            'neon-outrun-ring' => 'neon',
            'gothic-ash' => 'gothic',
            'key-to-the-archive' => 'archive',
            'cathedral-rose-mosaic' => 'cathedral',
            'solstice-repousse' => 'solstice',
            'sovereign-imperial-laurel' => 'laurel',
            'obsidian' => 'obsidian',
            'alabaster' => 'alabaster',
            'midnight-slate' => 'midnight',
        ];
        foreach ($candidates as $cand) {
            if ($cand !== '' && isset($exact_map[$cand])) {
                return $exact_map[$cand];
            }
        }
        $hay = implode(' ', $candidates);
        $substr_map = [
            'first-hearth' => 'phoenix',
            'phoenix' => 'phoenix',
            'sakura' => 'sakura',
            'orrery' => 'orrery',
            'signal' => 'signal',
            'tiffany' => 'tiffany',
            'kintsugi' => 'kintsugi',
            'cozy' => 'cozy',
            'pastel' => 'pastel',
            'cloudberry' => 'pastel',
            'pixel' => 'pixel',
            'celestial' => 'celestial',
            'astrolabe' => 'celestial',
            'botanical' => 'botanical',
            'outrun' => 'neon',
            'neon' => 'neon',
            'gothic' => 'gothic',
            'archive' => 'archive',
            'cathedral' => 'cathedral',
            'solstice' => 'solstice',
            'laurel' => 'laurel',
            'obsidian' => 'obsidian',
            'alabaster' => 'alabaster',
            'midnight' => 'midnight',
        ];
        foreach ($substr_map as $needle => $style) {
            if (strpos($hay, $needle) !== false) {
                return $style;
            }
        }
        return 'cozy';
    }
}

if (!function_exists('hw_cosmetics_render_rarity_tag')) {
    /**
     * Render editorial Foundry Edition Hallmark rarity stamp (zero glowing pills/AI diamonds).
     *
     * @param string $rarity
     * @return string
     */
    function hw_cosmetics_render_rarity_tag($rarity) {
        $key = sanitize_html_class(strtolower((string) ($rarity ?: 'common')));
        $numerals = [
            'common' => 'I',
            'uncommon' => 'II',
            'rare' => 'III',
            'epic' => 'IV',
            'legendary' => 'V',
        ];
        $labels = [
            'common' => __('Common', 'default'),
            'uncommon' => __('Uncommon', 'default'),
            'rare' => __('Rare', 'default'),
            'epic' => __('Epic', 'default'),
            'legendary' => __('Legendary', 'default'),
        ];
        $num = $numerals[$key] ?? 'I';
        $lbl = $labels[$key] ?? ucfirst($key);
        return '<span class="m2c-rarity m2c-rarity--' . esc_attr($key) . '">'
            . '<i class="m2c-rarity__num" aria-hidden="true">' . esc_html($num) . '</i>'
            . '<span class="m2c-rarity__lbl">' . esc_html($lbl) . '</span>'
            . '</span>';
    }
}

if (!function_exists('hw_cosmetics_render_item_preview')) {
    /**
     * Render rich visual artwork/flair for any non-pack cosmetic item card.
     * Guarantees zero blank empty boxes across all v3 categories.
     *
     * @param array<string,mixed> $item
     * @param int                 $uid
     * @return string
     */
    function hw_cosmetics_render_item_preview(array $item, $uid = 0) {
        $cat = sanitize_key((string) ($item['category'] ?? ''));
        $asset_key = sanitize_html_class((string) ($item['asset_key'] ?? ''));
        $style_key = sanitize_html_class(hw_cosmetics_resolve_style_key($item));
        $name = (string) ($item['name'] ?? '');
        $img = (string) ($item['image_url'] ?? ($item['meta']['image_url'] ?? ''));
        $frame_url = (string) ($item['frame_url'] ?? '');
        $badge_url = (string) ($item['badge_url'] ?? '');
        $uid = $uid > 0 ? absint($uid) : get_current_user_id();
        $user_obj = $uid > 0 ? get_userdata($uid) : null;
        $display_name = $user_obj ? (string) $user_obj->display_name : __('Reader', 'default');
        $av_cur = $uid > 0 ? (string) get_avatar_url($uid, ['size' => 128]) : '';

        if ($frame_url !== '' || $cat === 'avatar_frame' || $cat === 'border') {
            ob_start();
            ?>
            <div class="m2c-pk-preview m2c-item-frame-preview m2c-s--<?php echo esc_attr($style_key); ?>" aria-hidden="true">
                <span class="m2c-pk-av">
                    <?php if ($av_cur !== '') : ?>
                        <img class="m2c-pk-av__img" src="<?php echo esc_url($av_cur); ?>" alt="" width="76" height="76" loading="lazy" decoding="async" />
                    <?php endif; ?>
                    <?php if ($frame_url !== '') : ?>
                        <img class="m2c-pk-av__frame" src="<?php echo esc_url($frame_url); ?>" alt="" width="132" height="132" loading="lazy" decoding="async" />
                    <?php else : ?>
                        <span class="hw-cosmetic-frame hw-cosmetic-frame--<?php echo esc_attr($asset_key); ?> hw-cosmetic-frame--css"></span>
                    <?php endif; ?>
                </span>
            </div>
            <?php
            return (string) ob_get_clean();
        }

        if ($cat === 'profile_backdrop' || $cat === 'profile_banner' || $cat === 'banner') {
            if ($img !== '') {
                return '<div class="m2c-shop-backdrop" aria-hidden="true"><img src="' . esc_url($img) . '" alt="" loading="lazy" decoding="async" /></div>';
            }
            return '<div class="m2c-pv-banner-fallback" aria-hidden="true"><span class="m2c-pv-banner-fallback__arch"></span><span class="m2c-pv-banner-fallback__label">' . esc_html($name) . '</span></div>';
        }

        if ($cat === 'container_style') {
            return '<div class="m2c-v3-stage m2c-v3-container m2c-s--' . esc_attr($style_key) . '" aria-hidden="true">'
                . '<div class="m2c-v3-box"><span class="m2c-v3-box__bar"></span><div class="m2c-v3-box__grid"><i></i><i></i></div></div>'
                . '</div>';
        }

        if ($cat === 'nameplate_kit' || $cat === 'username_fx' || $cat === 'username_effect') {
            $epithet = (string) ($item['meta']['epithet'] ?? '');
            return '<div class="m2c-v3-stage m2c-v3-nameplate m2c-s--' . esc_attr($style_key) . '" aria-hidden="true">'
                . '<span class="m2c-v3-nameplate__name">' . esc_html($display_name) . '</span>'
                . ($epithet !== '' ? '<span class="m2c-v3-nameplate__ep">' . esc_html($epithet) . '</span>' : '')
                . '</div>';
        }

        if ($cat === 'shelf_style' || $cat === 'shelf_material') {
            return '<div class="m2c-v3-stage m2c-v3-shelf m2c-s--' . esc_attr($style_key) . '" aria-hidden="true">'
                . '<div class="m2c-v3-shelf__spines"><i></i><i></i><i></i><i></i><i></i></div>'
                . '<div class="m2c-v3-shelf__plank"></div>'
                . '</div>';
        }

        if ($cat === 'spotlight_fx') {
            return '<div class="m2c-v3-stage m2c-v3-spotlight m2c-s--' . esc_attr($style_key) . '" aria-hidden="true">'
                . '<span class="m2c-v3-spotlight__book"><i></i></span>'
                . '<span class="m2c-v3-spotlight__bars"><b></b><b></b></span>'
                . '</div>';
        }

        if ($cat === 'interaction_fx' || $cat === 'typing_fx' || $cat === 'action_fx') {
            return '<div class="m2c-v3-stage m2c-v3-fx m2c-s--' . esc_attr($style_key) . '" aria-hidden="true">'
                . ($img !== '' ? '<img class="m2c-v3-fx__cursor" src="' . esc_url($img) . '" alt="" width="40" height="40" loading="lazy" decoding="async" />' : '')
                . '<span class="m2c-v3-fx__trail"><i></i><i></i><i></i></span>'
                . '<span class="m2c-v3-fx__key">Aa&#10022;</span>'
                . '</div>';
        }

        if ($cat === 'reader_kit' || $cat === 'reader_divider' || $cat === 'reader_paper') {
            return '<div class="m2c-v3-stage m2c-v3-reader m2c-s--' . esc_attr($style_key) . '" aria-hidden="true">'
                . '<span class="m2c-v3-reader__ribbon"></span>'
                . '<div class="m2c-v3-reader__line"><span class="m2c-v3-reader__cap">T</span><span class="m2c-v3-reader__txt">' . esc_html__('he lantern glowed across the chapter…', 'default') . '</span></div>'
                . ($img !== '' ? '<img class="m2c-v3-reader__div" src="' . esc_url($img) . '" alt="" loading="lazy" decoding="async" />' : '<span class="m2c-pv-divider__glyph">&#10022;</span>')
                . '</div>';
        }

        if ($cat === 'badge') {
            $b_url = $badge_url !== '' ? $badge_url : $img;
            ob_start();
            ?>
            <div class="m2c-pv-badge m2c-pv-badge--<?php echo esc_attr($asset_key); ?> m2c-s--<?php echo esc_attr($style_key); ?>" aria-hidden="true">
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

        if ($img !== '') {
            return '<div class="m2c-shop-backdrop" aria-hidden="true"><img src="' . esc_url($img) . '" alt="" loading="lazy" decoding="async" /></div>';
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
            $style_key = sanitize_html_class(hw_cosmetics_resolve_style_key($item));
            $card_class .= ' m2c-card-themed m2c-s--' . $style_key . ' m2c-tier--' . $rarity;
            $pv_shape = 'landscape';
            if ($cat_key === 'avatar_frame' || $cat_key === 'border') {
                $pv_shape = 'square';
            } elseif ($cat_key === 'badge') {
                $pv_shape = 'badge';
            } elseif ($cat_key === 'profile_backdrop' || $cat_key === 'profile_banner' || $cat_key === 'banner') {
                $pv_shape = 'backdrop';
            } elseif (in_array($cat_key, ['nameplate_kit', 'reader_kit', 'username_fx', 'username_effect', 'reader_divider'], true)) {
                $pv_shape = 'strip';
            } elseif (in_array($cat_key, ['interaction_fx', 'typing_fx', 'action_fx'], true)) {
                $pv_shape = 'fx';
            }
            $pv_img = '';
            foreach ([$item['theme_url'] ?? '', $item['frame_url'] ?? '', $item['badge_url'] ?? '', $item['image_url'] ?? '', $item['meta']['image_url'] ?? ''] as $cand) {
                if (is_string($cand) && $cand !== '') {
                    $pv_img = $cand;
                    break;
                }
            }
            $pv_scale = !empty($item['meta']['frame_scale']) ? (float) $item['meta']['frame_scale'] : 1.72;
            $price_label = '';
            if ($source === 'free' && $price === 0) {
                $price_label = __('Free', 'default');
            } elseif ($source === 'grant') {
                $price_label = '';
            } elseif ($price > 0 && $currency === 'site_currency') {
                $price_label = sprintf(/* translators: %d price */ __('%d Wisps', 'default'), $price);
            } elseif ($price > 0) {
                $price_label = sprintf(/* translators: %d price */ __('%d Embers', 'default'), $price);
            }
            ?>
            <article class="<?php echo esc_attr($card_class); ?>"
                     data-item-id="<?php echo esc_attr((string) $id); ?>"
                     <?php if ($is_pack) : ?>data-pack-id="<?php echo esc_attr($pack_id); ?>"<?php endif; ?>
                     data-category="<?php echo esc_attr((string) ($item['category'] ?? '')); ?>"
                     data-style="<?php echo esc_attr($style_key); ?>"
                     data-rarity="<?php echo esc_attr($rarity); ?>"
                     data-shape="<?php echo esc_attr($pv_shape); ?>"
                     data-owned="<?php echo $owned ? '1' : '0'; ?>">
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
                    <div class="m2c-meta-row">
                        <?php echo hw_cosmetics_render_rarity_tag($rarity); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </div>
                    <div class="m2c-ih">
                        <h3 title="<?php echo esc_attr((string) ($item['name'] ?? '')); ?>"><?php echo esc_html((string) ($item['name'] ?? '')); ?></h3>
                    </div>
                    <div class="m2c-foot">
                        <div class="m2c-pr">
                            <?php if ($price_label !== '') : ?>
                                <span class="m2c-p">
                                    <?php
                                    if ($price > 0 && function_exists('hw_currency_icon_svg')) {
                                        echo hw_currency_icon_svg($currency === 'site_currency' ? 'wisp' : 'ember'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                    }
                                    echo esc_html($price_label);
                                    ?>
                                </span>
                            <?php elseif ($is_room_theme) : ?>
                                <span class="m2c-p"><?php esc_html_e('Free', 'default'); ?></span>
                            <?php elseif ($source === 'grant') : ?>
                                <span class="m2c-note"><?php esc_html_e('Founding Author', 'default'); ?></span>
                            <?php elseif ($source === 'earned' || $source === 'author_tied') : ?>
                                <span class="m2c-note"><?php echo esc_html((string) ($item['acquisition_label'] ?? __('Earn only', 'default'))); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="m2c-actions">
                            <button type="button" class="cbtn sm m2c-pv-btn"
                                    data-hw-preview
                                    data-preview-id="<?php echo esc_attr((string) $id); ?>"
                                    data-preview-kind="<?php echo esc_attr($is_room_theme ? 'room_theme' : ($is_pack ? 'pack' : 'item')); ?>"
                                    data-preview-category="<?php echo esc_attr($cat_key !== '' ? $cat_key : ($is_room_theme ? 'room_theme' : 'theme_pack')); ?>"
                                    data-preview-asset="<?php echo esc_attr((string) ($item['asset_key'] ?? '')); ?>"
                                    data-preview-style="<?php echo esc_attr((string) ($item['meta']['style'] ?? '')); ?>"
                                    data-preview-epithet="<?php echo esc_attr((string) ($item['meta']['epithet'] ?? '')); ?>"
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
                                    <button type="button" class="cbtn sm<?php echo $is_eq ? '' : ' pri'; ?>" data-hw-room-theme-equip="<?php echo esc_attr($pack_id); ?>" <?php disabled($is_eq); ?>><?php echo $is_eq ? esc_html__('Equipped', 'default') : esc_html__('Equip', 'default'); ?></button>
                                <?php elseif ($owned) : ?>
                                    <button type="button" class="cbtn sm" disabled><?php esc_html_e('Owned', 'default'); ?></button>
                                <?php elseif ($purchasable && $is_pack && $pack_id !== '') : ?>
                                    <button type="button" class="cbtn pri sm" data-hw-buy-pack="<?php echo esc_attr($pack_id); ?>"><?php esc_html_e('Buy', 'default'); ?></button>
                                <?php elseif ($purchasable) : ?>
                                    <button type="button" class="cbtn pri sm" data-hw-buy="<?php echo esc_attr((string) $id); ?>"><?php echo ($source === 'free' && $price === 0) ? esc_html__('Claim', 'default') : esc_html__('Buy', 'default'); ?></button>
                                <?php elseif ($source === 'earned' || $source === 'author_tied') : ?>
                                    <span class="m2c-note"><?php esc_html_e('Unlock', 'default'); ?></span>
                                <?php else : ?>
                                    <span class="m2c-note"><?php esc_html_e('Soon', 'default'); ?></span>
                                <?php endif; ?>
                            <?php elseif ($is_eq) : ?>
                                <button type="button" class="cbtn sm" data-hw-unequip="<?php echo esc_attr($is_pack ? 'pack' : (string) ($item['category'] ?? '')); ?>"><?php esc_html_e('Unequip', 'default'); ?></button>
                            <?php elseif ($is_pack) : ?>
                                <button type="button" class="cbtn pri sm" data-hw-equip-pack="<?php echo esc_attr($pack_id); ?>"><?php esc_html_e('Equip', 'default'); ?></button>
                            <?php else : ?>
                                <button type="button" class="cbtn pri sm" data-hw-equip="<?php echo esc_attr((string) $id); ?>"><?php esc_html_e('Equip', 'default'); ?></button>
                            <?php endif; ?>
                        </div>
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
        $gal_nav = '<div class="m2c-gal-nav" aria-label="' . esc_attr__('Scroll row', 'default') . '">'
            . '<button type="button" class="m2c-gal-btn" data-hw-gal-prev aria-label="' . esc_attr__('Previous items', 'default') . '">&#8249;</button>'
            . '<button type="button" class="m2c-gal-btn" data-hw-gal-next aria-label="' . esc_attr__('Next items', 'default') . '">&#8250;</button>'
            . '</div>';
        if ($packs !== []) {
            echo '<section class="m2c-cat m2c-cat--packs"><header class="csh"><h2 class="cst">' . esc_html__('Grand Bundles', 'default') . '</h2><div class="cshr"><span class="clay-pill lib-count">' . esc_html(number_format_i18n(count($packs))) . '</span>' . $gal_nav . '</div></header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo '<div class="m2c-packs" data-hw-gal-track>' . hw_cosmetics_render_item_cards($packs, 'shop') . '</div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        foreach ($cats as $cat => $rows) {
            $label = $labels[$cat] ?? ucfirst(str_replace('_', ' ', (string) $cat));
            $grid_mod = ' m2c-grid--modular';
            if ($cat === 'avatar_frame' || $cat === 'border') {
                $grid_mod = ' m2c-grid--frames';
            } elseif ($cat === 'badge') {
                $grid_mod = ' m2c-grid--badges';
            } elseif (in_array($cat, ['profile_backdrop', 'profile_banner', 'banner', 'window_scene', 'bg_texture'], true)) {
                $grid_mod = ' m2c-grid--backdrop';
            } elseif (in_array($cat, ['nameplate_kit', 'reader_kit', 'username_fx', 'username_effect', 'reader_divider', 'reader_paper'], true)) {
                $grid_mod = ' m2c-grid--strip';
            } elseif (in_array($cat, ['interaction_fx', 'typing_fx', 'action_fx'], true)) {
                $grid_mod = ' m2c-grid--fx';
            }
            echo '<section class="m2c-cat"><header class="csh"><h2 class="cst">' . esc_html($label) . '</h2><div class="cshr"><span class="clay-pill lib-count">' . esc_html(number_format_i18n(count($rows))) . '</span>' . $gal_nav . '</div></header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo '<div class="m2c-grid' . esc_attr($grid_mod) . '" data-hw-gal-track>' . hw_cosmetics_render_item_cards($rows, 'shop') . '</div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        if ($themes !== []) {
            echo '<section class="m2c-cat m2c-cat--themes"><header class="csh"><h2 class="cst">' . esc_html__('Site-wide themes', 'default') . '</h2><div class="cshr"><span class="clay-pill lib-count">' . esc_html(number_format_i18n(count($themes))) . '</span>' . $gal_nav . '</div></header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo '<div class="m2c-themes-grid" data-hw-gal-track>' . hw_cosmetics_render_item_cards($themes, 'shop') . '</div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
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
