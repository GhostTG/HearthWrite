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
        }
        $js = $dir . 'JS/HearthWriteCosmetics.js';
        if (is_readable($js)) {
            wp_enqueue_script('hw-cosmetics', $uri . 'JS/HearthWriteCosmetics.js', [], (string) filemtime($js), true);
            $uid = get_current_user_id();
            $embers = ($uid && function_exists('hw_embers_balance')) ? (int) hw_embers_balance($uid) : 0;
            $wisps = ($uid && function_exists('hw_wisps_balance')) ? (int) hw_wisps_balance($uid) : 0;
            wp_localize_script('hw-cosmetics', 'hwCosmetics', [
                'ajax' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('hw_story_nonce'),
                'walletUrl' => home_url('/wallet/'),
                'balances' => ['embers' => $embers, 'wisps' => $wisps],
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
                    'earnOnly' => __('Earn only', 'default'),
                    'wisps' => function_exists('hw_wisps_label') ? hw_wisps_label(true) : __('Wisps', 'default'),
                    'embers' => function_exists('hw_embers_label') ? hw_embers_label(true) : __('Embers', 'default'),
                ],
            ]);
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
            <div class="hw-cosmetics" data-hw-cosmetics>
                <div class="hw-cosmetics__guest-card">
                    <h1 class="hw-cosmetics__title"><?php esc_html_e('Cosmetics', 'default'); ?></h1>
                    <p class="hw-cosmetics__lead"><?php esc_html_e('Sign in to browse flair for your profile, comments, and reviews. Cosmetics never buy Trust or rankings.', 'default'); ?></p>
                    <a class="hw-cosmetics__cta" href="<?php echo esc_url($login); ?>"><?php esc_html_e('Sign in', 'default'); ?></a>
                </div>
            </div>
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
        $wallet_url = home_url('/wallet/');
        $cat_labels = [
            'pack' => __('Themes', 'default'),
            'banner' => __('Banners', 'default'),
            'badge' => __('Badges', 'default'),
            'username_effect' => __('Username effects', 'default'),
        ];

        ob_start();
        ?>
        <div class="hw-cosmetics" data-hw-cosmetics
             data-embers="<?php echo esc_attr((string) $embers); ?>"
             data-wisps="<?php echo esc_attr((string) $wisps); ?>">
            <header class="hw-cosmetics__header">
                <p class="hw-cosmetics__eyebrow"><?php esc_html_e('Profile flair', 'default'); ?></p>
                <h1 class="hw-cosmetics__title"><?php esc_html_e('Cosmetics', 'default'); ?></h1>
                <p class="hw-cosmetics__lead"><?php esc_html_e('Fixed prices, no loot boxes, no countdown timers. Wisps and Embers buy looks — never credibility.', 'default'); ?></p>
                <p class="hw-cosmetics__balances">
                    <span data-hw-wisps-balance><?php echo esc_html(number_format_i18n($wisps)); ?></span>
                    <?php echo esc_html(function_exists('hw_wisps_label') ? hw_wisps_label(true) : __('Wisps', 'default')); ?>
                    <span class="hw-cosmetics__bal-sep" aria-hidden="true">·</span>
                    <span data-hw-embers-balance><?php echo esc_html(number_format_i18n($embers)); ?></span>
                    <?php echo esc_html(function_exists('hw_embers_label') ? hw_embers_label(true) : __('Embers', 'default')); ?>
                    <a class="hw-cosmetics__wallet-link" href="<?php echo esc_url($wallet_url); ?>"><?php esc_html_e('Wallet', 'default'); ?></a>
                </p>
                <p class="hw-cosmetics__msg" data-hw-cosmetics-msg hidden></p>
            </header>

            <div class="hw-cosmetics__layout">
                <nav class="hw-cosmetics__rail" aria-label="<?php esc_attr_e('Cosmetics sections', 'default'); ?>">
                    <a class="hw-cosmetics__rail-link is-active" href="#shop" data-hw-cosmetics-nav="shop"><?php esc_html_e('Shop', 'default'); ?></a>
                    <a class="hw-cosmetics__rail-link" href="#inventory" data-hw-cosmetics-nav="inventory"><?php esc_html_e('Inventory', 'default'); ?></a>
                </nav>

                <div class="hw-cosmetics__main">
                    <section class="hw-cosmetics__panel" id="shop" data-hw-cosmetics-panel="shop">
                        <div class="hw-cosmetics__panel-head">
                            <h2><?php esc_html_e('Shop', 'default'); ?></h2>
                            <p><?php esc_html_e('Theme packs include the profile atmosphere, frame, username style, and badge. Equip from Inventory.', 'default'); ?></p>
                        </div>
                        <div class="hw-cosmetics__filters" data-hw-cosmetics-filters>
                            <label>
                                <span class="screen-reader-text"><?php esc_html_e('Category', 'default'); ?></span>
                                <select data-hw-filter="category">
                                    <option value=""><?php esc_html_e('All categories', 'default'); ?></option>
                                    <?php foreach ($categories as $cat) : ?>
                                        <option value="<?php echo esc_attr($cat); ?>"><?php echo esc_html($cat_labels[$cat] ?? $cat); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                <span class="screen-reader-text"><?php esc_html_e('Rarity', 'default'); ?></span>
                                <select data-hw-filter="rarity">
                                    <option value=""><?php esc_html_e('All rarities', 'default'); ?></option>
                                    <?php foreach ($rarities as $r) : ?>
                                        <option value="<?php echo esc_attr($r); ?>"><?php echo esc_html(ucfirst($r)); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                <span class="screen-reader-text"><?php esc_html_e('Currency', 'default'); ?></span>
                                <select data-hw-filter="currency">
                                    <option value=""><?php esc_html_e('Any currency', 'default'); ?></option>
                                    <option value="site_currency"><?php esc_html_e('Wisps', 'default'); ?></option>
                                    <option value="real_money"><?php esc_html_e('Embers', 'default'); ?></option>
                                </select>
                            </label>
                            <label>
                                <span class="screen-reader-text"><?php esc_html_e('Sort', 'default'); ?></span>
                                <select data-hw-filter="sort">
                                    <option value="rarity"><?php esc_html_e('Rarity', 'default'); ?></option>
                                    <option value="price_asc"><?php esc_html_e('Price ↑', 'default'); ?></option>
                                    <option value="price_desc"><?php esc_html_e('Price ↓', 'default'); ?></option>
                                    <option value="name"><?php esc_html_e('Name', 'default'); ?></option>
                                </select>
                            </label>
                        </div>
                        <div class="hw-cosmetics__grid" data-hw-cosmetics-shop>
                            <?php echo hw_cosmetics_render_item_cards($shop, 'shop'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </div>
                    </section>

                    <section class="hw-cosmetics__panel" id="inventory" data-hw-cosmetics-panel="inventory" hidden>
                        <div class="hw-cosmetics__panel-head">
                            <h2><?php esc_html_e('Inventory', 'default'); ?></h2>
                            <p><?php esc_html_e('Equip one theme pack at a time. The same look is used on your profile, comments, reviews, and posts.', 'default'); ?></p>
                        </div>
                        <div class="hw-cosmetics__grid" data-hw-cosmetics-inventory>
                            <?php echo hw_cosmetics_render_item_cards($inventory, 'inventory', $equipped); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </div>
                    </section>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}
add_shortcode('hearthwrite_cosmetics', 'hw_cosmetics_shortcode');

if (!function_exists('hw_cosmetics_render_pack_preview')) {
    /**
     * Live mockup: theme.png scene + the actual frame over the viewer's avatar.
     *
     * @param array<string,mixed> $item
     */
    function hw_cosmetics_render_pack_preview(array $item) {
        $pack_id = sanitize_html_class((string) ($item['pack_id'] ?? $item['asset_key'] ?? ''));
        $theme = (string) ($item['theme_url'] ?? '');
        $frame = (string) ($item['frame_url'] ?? '');
        $avatar = (string) ($item['avatar_url'] ?? '');
        ob_start();
        ?>
        <div class="hw-cosmetics__pack-preview" aria-hidden="true">
            <?php if ($theme !== '') : ?>
                <img class="hw-cosmetics__pack-scene" src="<?php echo esc_url($theme); ?>" alt="" loading="lazy" decoding="async" />
            <?php endif; ?>
            <?php if ($avatar !== '') : ?>
                <span class="hw-flair-avatar hw-cosmetics__pack-avatar hw-cosmetic-pack hw-cosmetic-pack--<?php echo esc_attr($pack_id); ?>">
                    <img class="hw-profile__avatar" src="<?php echo esc_url($avatar); ?>" alt="" width="64" height="64" loading="lazy" decoding="async" />
                    <?php if ($frame !== '') : ?>
                        <span class="hw-cosmetic-frame" aria-hidden="true"><img class="hw-cosmetic-frame__img" src="<?php echo esc_url($frame); ?>" alt="" /></span>
                    <?php endif; ?>
                </span>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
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
            $is_pack = (($item['kind'] ?? '') === 'pack') || !empty($item['pack_id']);
            $id = (int) ($item['id'] ?? 0);
            $pack_id = sanitize_key((string) ($item['pack_id'] ?? ''));
            $owned = !empty($item['owned']) || $mode === 'inventory';
            $is_eq = !empty($item['equipped']) || (!$is_pack && isset($equipped_ids[$id]));
            $purchasable = !empty($item['purchasable']);
            $currency = (string) ($item['currency_type'] ?? 'none');
            $price = (int) ($item['price'] ?? 0);
            $rarity = sanitize_html_class((string) ($item['rarity'] ?? 'common'));
            $source = (string) ($item['source_type'] ?? '');
            $card_class = 'hw-cosmetics__card rarity-' . $rarity;
            if ($is_pack) {
                $card_class .= ' hw-cosmetics__card--pack';
            }
            ?>
            <article class="<?php echo esc_attr($card_class); ?>"
                     data-item-id="<?php echo esc_attr((string) $id); ?>"
                     <?php if ($is_pack) : ?>data-pack-id="<?php echo esc_attr($pack_id); ?>"<?php endif; ?>
                     data-category="<?php echo esc_attr((string) ($item['category'] ?? '')); ?>"
                     data-owned="<?php echo $owned ? '1' : '0'; ?>">
                <?php
                if ($is_pack) {
                    echo hw_cosmetics_render_pack_preview($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                } else {
                    echo '<div class="hw-cosmetics__card-preview hw-cosmetic-preview--' . esc_attr(sanitize_html_class((string) ($item['asset_key'] ?? ''))) . '" aria-hidden="true"></div>';
                }
                ?>
                <div class="hw-cosmetics__card-body">
                    <h3 class="hw-cosmetics__card-title"><?php echo esc_html((string) ($item['name'] ?? '')); ?></h3>
                    <?php if (!empty($item['blurb'])) : ?>
                        <p class="hw-cosmetics__card-blurb"><?php echo esc_html((string) $item['blurb']); ?></p>
                    <?php endif; ?>
                    <p class="hw-cosmetics__card-meta">
                        <span class="hw-cosmetics__pill"><?php echo esc_html(ucfirst((string) ($item['rarity'] ?? ''))); ?></span>
                        <span class="hw-cosmetics__pill"><?php echo esc_html((string) ($item['acquisition_label'] ?? '')); ?></span>
                        <span class="hw-cosmetics__pill"><?php echo esc_html($is_pack ? __('Theme pack', 'default') : (string) ($item['category'] ?? '')); ?></span>
                    </p>
                    <?php if (!empty($item['is_seasonal']) && empty($item['in_season']) && !$owned) : ?>
                        <p class="hw-cosmetics__season"><?php esc_html_e('Returns in future seasons.', 'default'); ?></p>
                    <?php endif; ?>
                    <div class="hw-cosmetics__card-actions">
                        <?php if ($mode === 'shop') : ?>
                            <?php if ($owned) : ?>
                                <span class="hw-cosmetics__owned"><?php esc_html_e('Owned', 'default'); ?></span>
                            <?php elseif ($purchasable) : ?>
                                <button type="button" class="hw-cosmetics__btn hw-cosmetics__btn--buy" data-hw-buy="<?php echo esc_attr((string) $id); ?>">
                                    <?php
                                    if ($currency === 'site_currency') {
                                        echo esc_html(sprintf(/* translators: %d price */ __('%d Wisps', 'default'), $price));
                                    } else {
                                        echo esc_html(sprintf(/* translators: %d price */ __('%d Embers', 'default'), $price));
                                    }
                                    ?>
                                </button>
                            <?php elseif ($source === 'earned' || $source === 'author_tied') : ?>
                                <span class="hw-cosmetics__earn"><?php echo esc_html($is_pack ? (string) ($item['acquisition_label'] ?? __('Earn only', 'default')) : __('Earn only', 'default')); ?></span>
                            <?php else : ?>
                                <span class="hw-cosmetics__earn"><?php esc_html_e('Unavailable', 'default'); ?></span>
                            <?php endif; ?>
                        <?php else : ?>
                            <?php if ($is_eq) : ?>
                                <button type="button" class="hw-cosmetics__btn" data-hw-unequip="<?php echo esc_attr($is_pack ? 'pack' : (string) ($item['category'] ?? '')); ?>"><?php esc_html_e('Unequip', 'default'); ?></button>
                            <?php elseif ($is_pack) : ?>
                                <button type="button" class="hw-cosmetics__btn hw-cosmetics__btn--ember" data-hw-equip-pack="<?php echo esc_attr($pack_id); ?>"><?php esc_html_e('Equip', 'default'); ?></button>
                            <?php else : ?>
                                <button type="button" class="hw-cosmetics__btn hw-cosmetics__btn--ember" data-hw-equip="<?php echo esc_attr((string) $id); ?>"><?php esc_html_e('Equip', 'default'); ?></button>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
            <?php
        }
        return ob_get_clean();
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
