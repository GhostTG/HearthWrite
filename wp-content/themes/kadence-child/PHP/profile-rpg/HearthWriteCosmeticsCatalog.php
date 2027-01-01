<?php
/**
 * Split module from HearthWriteCosmetics.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_cosmetics_pack_item_payload')) {
    /**
     * Shop/inventory card for a profile cosmetic pack.
     *
     * @param mixed                          $user_id
     * @param array<string,mixed>            $pack
     * @param array<int,bool>|null           $owned_map
     * @param list<array<string,mixed>>|null $catalog_items
     * @return array<string,mixed>
     */
    function hw_cosmetics_pack_item_payload($user_id, array $pack, ?array $owned_map = null, ?array $catalog_items = null) {
        $user_id = absint($user_id);
        $pack_id = sanitize_key((string) ($pack['id'] ?? ''));
        $owned = $user_id > 0 && function_exists('hw_cosmetic_pack_user_owns')
            ? hw_cosmetic_pack_user_owns($user_id, $pack_id)
            : !empty($pack['owned_by_default']);
        $equipped = $user_id > 0 && function_exists('hw_cosmetic_pack_get')
            ? (hw_cosmetic_pack_get($user_id) === $pack_id)
            : false;
        $rarity = sanitize_key((string) ($pack['rarity'] ?? ''));
        if ($rarity === '') {
            $rarity = !empty($pack['grant']) ? 'legendary' : 'common';
        }
        $avatar = ($user_id > 0) ? (string) get_avatar_url($user_id, ['size' => 96]) : '';
        if ($avatar === '') {
            $avatar = (string) get_avatar_url(0, ['size' => 96, 'default' => 'mp']);
        }
        $acq = !empty($pack['exclusive_label'])
            ? (string) $pack['exclusive_label']
            : __('Starter pack', 'default');
        $catalog_price = max(0, (int) ($pack['price'] ?? ($pack['price_embers'] ?? 0)));
        $currency_type = sanitize_key((string) ($pack['currency_type'] ?? ($catalog_price > 0 ? 'real_money' : 'none')));
        $proration = ($catalog_price > 0 && !$owned && function_exists('hw_cosmetics_pack_proration'))
            ? hw_cosmetics_pack_proration($user_id, $pack_id, $owned_map, $catalog_items)
            : null;
        $pack_price = is_array($proration) ? (int) $proration['prorated_price'] : $catalog_price;
        $is_purchasable = ($pack_price > 0 && !$owned && empty($pack['grant']));
        $is_animated = in_array($pack_id, ['first-hearth', 'sakura-shrine', 'astral-orrery', 'neon-signal-1989', 'tiffany-conservatory', 'kintsugi-ink-ember'], true);
        return [
            'id' => 0,
            'pack_id' => $pack_id,
            'kind' => 'pack',
            'slug' => 'pack-' . $pack_id,
            'name' => (string) ($pack['title'] ?? $pack_id),
            'category' => 'theme_pack',
            'rarity' => $rarity,
            'source_type' => !empty($pack['grant']) ? 'grant' : ($catalog_price > 0 ? 'purchase' : 'owned'),
            'currency_type' => $catalog_price > 0 ? $currency_type : 'none',
            'price' => $pack_price,
            'catalog_price' => $catalog_price,
            'is_prorated' => is_array($proration) && !empty($proration['is_prorated']),
            'owned_piece_count' => is_array($proration) ? (int) $proration['owned_piece_count'] : 0,
            'total_piece_count' => is_array($proration) ? (int) $proration['total_piece_count'] : 0,
            'purchasable' => $is_purchasable,
            'owned' => $owned,
            'equipped' => $equipped,
            'animated' => $is_animated,
            'acquisition_label' => $acq,
            'asset_key' => $pack_id,
            'blurb' => (string) ($pack['blurb'] ?? ''),
            'theme_url' => (string) ($pack['atmosphere']['url'] ?? ''),
            'frame_url' => (string) ($pack['frame']['url'] ?? ''),
            'badge_url' => (string) ($pack['badge']['url'] ?? ''),
            'avatar_url' => $avatar,
            'in_season' => true,
        ];
    }
}

if (!function_exists('hw_cosmetics_pack_shop_items')) {
    /**
     * @return list<array<string,mixed>>
     * @param array<mixed> $args
     * @param mixed $user_id
     */
    function hw_cosmetics_pack_shop_items($user_id, array $args = []) {
        if (!function_exists('hw_cosmetic_packs_catalog')) {
            return [];
        }
        $user_id = absint($user_id);
        $rarity = sanitize_key((string) ($args['rarity'] ?? ''));
        $currency = sanitize_key((string) ($args['currency'] ?? ''));
        $owned_map = ($user_id > 0 && function_exists('hw_cosmetics_user_owned_map'))
            ? hw_cosmetics_user_owned_map($user_id)
            : [];
        $all_items = isset($args['_catalog_items']) && is_array($args['_catalog_items'])
            ? $args['_catalog_items']
            : (function_exists('hw_cosmetics_shop_list') ? hw_cosmetics_shop_list([]) : []);
        $out = [];
        foreach (hw_cosmetic_packs_catalog() as $pack) {
            $item = hw_cosmetics_pack_item_payload($user_id, $pack, $owned_map, $all_items);
            if ($rarity !== '' && $item['rarity'] !== $rarity) {
                continue;
            }
            if (($currency === 'embers' || $currency === 'real_money') && ($item['currency_type'] ?? '') !== 'real_money') {
                continue;
            }
            if (($currency === 'wisps' || $currency === 'site_currency') && ($item['currency_type'] ?? '') !== 'site_currency') {
                continue;
            }
            $out[] = $item;
        }
        if ($currency === 'embers' || $currency === 'real_money' || $currency === 'wisps' || $currency === 'site_currency') {
            return $out;
        }
        /* Include site-wide Theme Packs in the Shop alongside Settings → Appearance. */
        if (function_exists('hw_ui_theme_catalog') && empty($args['exclude_room_themes'])) {
            $active_room = function_exists('hw_ui_theme_get') ? hw_ui_theme_get($user_id) : 'ember';
            foreach (hw_ui_theme_catalog() as $tkey => $tinfo) {
                if ($tkey === 'ember') {
                    continue;
                }
                if ($rarity !== '' && $rarity !== 'common') {
                    continue;
                }
                $is_owned_theme = function_exists('hw_ui_theme_user_owns')
                    ? hw_ui_theme_user_owns($user_id, $tkey)
                    : !empty($tinfo['free']);
                $out[] = [
                    'id' => 0,
                    'pack_id' => sanitize_key((string) $tkey),
                    'kind' => 'room_theme',
                    'slug' => 'room-theme-' . sanitize_key((string) $tkey),
                    'name' => (string) ($tinfo['label'] ?? $tkey),
                    'category' => 'theme_pack',
                    'rarity' => 'common',
                    'source_type' => $is_owned_theme ? 'owned' : 'shop',
                    'currency_type' => $is_owned_theme ? 'none' : (string) ($tinfo['currency_type'] ?? 'site_currency'),
                    'price' => $is_owned_theme ? 0 : max(0, (int) ($tinfo['price'] ?? 0)),
                    'purchasable' => !$is_owned_theme && !empty($tinfo['price']),
                    'owned' => $is_owned_theme,
                    'equipped' => ($tkey === $active_room),
                    'acquisition_label' => $is_owned_theme
                        ? __('Free site-wide theme', 'default')
                        : (string) ($tinfo['acquisition_label'] ?? __('Site-wide theme', 'default')),
                    'asset_key' => sanitize_key((string) $tkey),
                    'blurb' => (string) ($tinfo['blurb'] ?? ''),
                    'theme_url' => (string) ($tinfo['window_url'] ?? ''),
                    'frame_url' => '',
                    'badge_url' => '',
                    'avatar_url' => '',
                    'in_season' => true,
                ];
            }
        }
        return $out;
    }
}

if (!function_exists('hw_cosmetics_filter_retired_look_items')) {
    /**
     * Hide CSS-stub theme/border SKUs — packs replaced them.
     *
     * @param list<array<string,mixed>> $items
     * @return list<array<string,mixed>>
     */
    function hw_cosmetics_filter_retired_look_items(array $items) {
        $out = [];
        foreach ($items as $item) {
            $cat = (string) ($item['category'] ?? '');
            if ($cat === 'theme' || $cat === 'border') {
                continue;
            }
            $out[] = $item;
        }
        return $out;
    }
}

if (!function_exists('hw_cosmetics_shop_list_for_hub')) {
    /**
     * @param array<string,mixed> $args
     * @return list<array<string,mixed>>
     * @param mixed $user_id
     */
    function hw_cosmetics_shop_list_for_hub($user_id, array $args = []) {
        $user_id = absint($user_id);
        $category = sanitize_key((string) ($args['category'] ?? ''));
        if ($category === 'theme' || $category === 'border') {
            return [];
        }
        $items = hw_cosmetics_filter_retired_look_items(hw_cosmetics_shop_list($args));
        $pack_args = $args;
        if ($category === '') {
            $pack_args['_catalog_items'] = $items;
        }
        $packs = ($category === '' || $category === 'pack' || $category === 'theme_pack')
            ? hw_cosmetics_pack_shop_items($user_id, $pack_args)
            : [];
        if ($category === 'pack' || $category === 'theme_pack') {
            return $packs;
        }
        if ($category === '') {
            return array_merge($packs, $items);
        }
        return $items;
    }
}

if (!function_exists('hw_cosmetics_inventory_list_for_hub')) {
    /**
     * @return list<array<string,mixed>>
     * @param mixed $user_id
     */
    function hw_cosmetics_inventory_list_for_hub($user_id) {
        $user_id = absint($user_id);
        $packs = [];
        foreach (hw_cosmetics_pack_shop_items($user_id, ['exclude_room_themes' => true]) as $pack) {
            if (!empty($pack['owned'])) {
                $packs[] = $pack;
            }
        }
        $items = hw_cosmetics_filter_retired_look_items(hw_cosmetics_inventory_list($user_id));
        return array_merge($packs, $items);
    }
}

if (!function_exists('hw_cosmetics_purchase_pack')) {
    /**
     * Purchase a Grand Bundle pack with Wisps or Embers (automatic proration for owned
     * pieces floored at 20%, plus 10% off Embers for Premium), record ownership, and
     * grant all bundled modular items for that pack.
     *
     * @return array{ok:bool,message?:string,pack_id?:string,balance?:int,shortfall?:int,prorated_price?:int}
     * @param mixed $pack_id
     * @param mixed $user_id
     */
    function hw_cosmetics_purchase_pack($user_id, $pack_id) {
        $user_id = absint($user_id);
        $pack_id = function_exists('hw_cosmetic_pack_sanitize') ? hw_cosmetic_pack_sanitize($pack_id) : sanitize_key((string) $pack_id);
        if ($user_id <= 0 || $pack_id === '') {
            return ['ok' => false, 'message' => __('Invalid bundle.', 'default')];
        }
        $catalog = function_exists('hw_cosmetic_packs_catalog') ? hw_cosmetic_packs_catalog() : [];
        if (!isset($catalog[$pack_id]) || !is_array($catalog[$pack_id])) {
            return ['ok' => false, 'message' => __('Bundle not found.', 'default')];
        }
        if (function_exists('hw_cosmetic_pack_user_owns') && hw_cosmetic_pack_user_owns($user_id, $pack_id)) {
            return ['ok' => false, 'message' => __('Already owned.', 'default')];
        }
        $pack = $catalog[$pack_id];
        $catalog_price = max(0, (int) ($pack['price'] ?? ($pack['price_embers'] ?? 0)));
        if ($catalog_price <= 0 || !empty($pack['grant'])) {
            return ['ok' => false, 'message' => __('Not available for purchase.', 'default')];
        }
        $proration = function_exists('hw_cosmetics_pack_proration')
            ? hw_cosmetics_pack_proration($user_id, $pack_id)
            : [
                'catalog_price' => $catalog_price,
                'prorated_price' => $catalog_price,
                'final_price' => $catalog_price,
                'currency_type' => sanitize_key((string) ($pack['currency_type'] ?? 'real_money')),
                'is_prorated' => false,
                'premium_discount' => false,
            ];
        $currency = (string) $proration['currency_type'];
        $charge = (int) $proration['final_price'];
        $ref = function_exists('hw_ledger_key')
            ? hw_ledger_key(['cosmetic_pack', $user_id, $pack_id])
            : 'cosmetic_pack_' . $user_id . '_' . $pack_id;

        if ($currency === 'site_currency') {
            if (!function_exists('hw_wisps_spend')) {
                return ['ok' => false, 'message' => __('Wisps unavailable.', 'default')];
            }
            $debit = hw_wisps_spend($user_id, $charge, 'cosmetic_purchase', $ref, [
                'sku' => 'pack-' . $pack_id,
                'pack_id' => $pack_id,
                'catalog_price' => $catalog_price,
                'prorated_price' => (int) $proration['prorated_price'],
                'is_prorated' => !empty($proration['is_prorated']),
            ]);
        } else {
            if (!function_exists('hw_embers_spend')) {
                return ['ok' => false, 'message' => __('Embers unavailable.', 'default')];
            }
            $debit = hw_embers_spend($user_id, $charge, 'cosmetic_purchase', $ref, [
                'sku' => 'pack-' . $pack_id,
                'pack_id' => $pack_id,
                'catalog_price' => $catalog_price,
                'prorated_price' => (int) $proration['prorated_price'],
                'is_prorated' => !empty($proration['is_prorated']),
                'premium_discount_10pct' => !empty($proration['premium_discount']),
            ]);
        }
        if (empty($debit['ok'])) {
            $have = isset($debit['balance']) ? (int) $debit['balance'] : 0;
            $err = [
                'ok' => false,
                'message' => (string) ($debit['message'] ?? ($currency === 'site_currency' ? __('Insufficient Wisps.', 'default') : __('Insufficient Embers.', 'default'))),
                'balance' => isset($debit['balance']) ? $have : null,
            ];
            if ($currency === 'real_money' && $charge > $have) {
                $err['shortfall'] = max(1, $charge - $have);
                $err['required_embers'] = $charge;
            }
            return $err;
        }
        $owned = get_user_meta($user_id, 'hw_cosmetic_packs_owned', true);
        if (!is_array($owned)) {
            $owned = [];
        }
        if (!in_array($pack_id, $owned, true)) {
            $owned[] = $pack_id;
            update_user_meta($user_id, 'hw_cosmetic_packs_owned', array_values(array_unique(array_map('sanitize_key', $owned))));
        }
        // Grant all individual modular items belonging to this bundle.
        hw_cosmetics_ensure_tables();
        $pieces = function_exists('hw_cosmetics_pack_piece_items')
            ? hw_cosmetics_pack_piece_items($pack_id)
            : [];
        foreach ($pieces as $it) {
            if (!hw_cosmetics_user_owns($user_id, (int) $it['id'])) {
                hw_cosmetics_grant($user_id, (int) $it['id'], 'bundle');
            }
        }
        if (function_exists('hw_cosmetics_user_owned_map')) {
            hw_cosmetics_user_owned_map($user_id, true);
        }
        return [
            'ok' => true,
            'pack_id' => $pack_id,
            'prorated_price' => (int) $proration['prorated_price'],
            'balance' => isset($debit['balance']) ? (int) $debit['balance'] : null,
        ];
    }
}

if (!function_exists('hw_cosmetics_equip_pack')) {
    /**
     * @return array{ok:bool,message?:string,pack_id?:string}
     * @param mixed $pack_id
     * @param mixed $user_id
     */
    function hw_cosmetics_equip_pack($user_id, $pack_id) {
        $user_id = absint($user_id);
        $pack_id = function_exists('hw_cosmetic_pack_sanitize') ? hw_cosmetic_pack_sanitize($pack_id) : sanitize_key((string) $pack_id);
        if ($user_id <= 0) {
            return ['ok' => false, 'message' => __('Sign in required.', 'default')];
        }
        if ($pack_id === '') {
            return ['ok' => false, 'message' => __('Unknown pack.', 'default')];
        }
        if (function_exists('hw_cosmetic_pack_user_owns') && !hw_cosmetic_pack_user_owns($user_id, $pack_id)) {
            return ['ok' => false, 'message' => __('You do not own this pack.', 'default')];
        }
        hw_cosmetic_pack_set($user_id, $pack_id);
        // Clear stale individual slot overrides so the newly equipped Grand Bundle
        // applies cleanly across every slot (including avatar_frame); users can still
        // mix-and-match individual overrides on top of the bundle afterwards.
        $bundle_slots = [
            'avatar_frame',
            'border',
            'profile_backdrop',
            'profile_effect',
            'container_style',
            'nameplate_kit',
            'shelf_style',
            'spotlight_fx',
            'interaction_fx',
            'reader_kit',
        ];
        foreach ($bundle_slots as $slot_key) {
            hw_cosmetics_unequip($user_id, $slot_key);
        }
        return ['ok' => true, 'pack_id' => $pack_id];
    }
}

/* ---------- Display helpers (equipped pack is the look unit) ---------- */

if (!function_exists('hw_cosmetics_shell_class')) {
    /**
     * @return mixed
     * @param mixed $user_id
     */
    function hw_cosmetics_shell_class($user_id) {
        $pack = function_exists('hw_cosmetic_pack_shell_class') ? trim(hw_cosmetic_pack_shell_class($user_id)) : '';
        if ($pack !== '') {
            return ' ' . $pack;
        }
        $theme = hw_cosmetics_equipped_item($user_id, 'theme');
        $parts = [];
        if ($theme && !empty($theme['asset_key'])) {
            $parts[] = 'hw-cosmetic-item';
            $parts[] = 'hw-cosmetic-theme--' . sanitize_html_class((string) $theme['asset_key']);
        }
        $border = hw_cosmetics_equipped_item($user_id, 'border');
        if ($border && !empty($border['asset_key'])) {
            $parts[] = 'hw-cosmetic-border--' . sanitize_html_class((string) $border['asset_key']);
        }
        return $parts ? ' ' . implode(' ', $parts) : '';
    }
}

if (!function_exists('hw_cosmetics_username_effect')) {
    /**
     * @return mixed
     * @param mixed $user_id
     */
    function hw_cosmetics_username_effect($user_id) {
        $item = hw_cosmetics_equipped_item($user_id, 'username_fx');
        if (!$item) {
            $item = hw_cosmetics_equipped_item($user_id, 'username_effect');
        }
        if ($item && !empty($item['asset_key'])) {
            return sanitize_key((string) $item['asset_key']);
        }
        if (function_exists('hw_cosmetic_pack_get') && hw_cosmetic_pack_get($user_id) !== '') {
            return function_exists('hw_cosmetic_pack_username_effect')
                ? hw_cosmetic_pack_username_effect($user_id)
                : '';
        }
        return '';
    }
}

if (!function_exists('hw_cosmetics_render_profile_effect')) {
    /**
     * Render the full-card Profile Effect overlay mount for `.steam-panel`.
     *
     * @param int    $user_id
     * @param string $override_key Optional read-only override key (e.g. from ?hw_preview_pack=).
     */
    function hw_cosmetics_render_profile_effect($user_id, string $override_key = ''): string {
        $effect_key = sanitize_key($override_key);
        $base_url = '';
        if ($effect_key === '') {
            $item = hw_cosmetics_equipped_item($user_id, 'profile_effect');
            if ($item && !empty($item['asset_key'])) {
                $effect_key = sanitize_key((string) $item['asset_key']);
                if (!empty($item['meta']['effect_base'])) {
                    $base_url = trailingslashit(get_stylesheet_directory_uri()) . ltrim((string) $item['meta']['effect_base'], '/');
                }
            } elseif (function_exists('hw_cosmetic_pack_resolve')) {
                $pack = hw_cosmetic_pack_resolve($user_id);
                if (is_array($pack) && !empty($pack['profile_effect']['key'])) {
                    $effect_key = sanitize_key((string) $pack['profile_effect']['key']);
                    $base_url = (string) ($pack['profile_effect']['base_url'] ?? '');
                }
            }
        }
        if ($effect_key === '') {
            return '';
        }
        if ($base_url === '') {
            $base_url = trailingslashit(get_stylesheet_directory_uri()) . 'assets/cosmetics/' . $effect_key . '/effect/';
        }
        return sprintf(
            '<div class="hw-profile-effect" data-hw-profile-effect="%1$s" data-hw-effect-base="%2$s" aria-hidden="true"></div>',
            esc_attr($effect_key),
            esc_url(trailingslashit($base_url))
        );
    }
}

if (!function_exists('hw_cosmetics_badge_svg')) {
    /**
     * Editorial Clay SVG emblem for badges without a raster/external SVG file.
     * Uses currentColor and Clay CSS tokens so Dark & Light parity stay crisp.
     *
     * @param string $asset_key
     * @param int    $size
     * @return string
     */
    function hw_cosmetics_badge_svg($asset_key, $size = 20) {
        $key = sanitize_key((string) $asset_key);
        $size = max(14, min(64, (int) $size));
        if ($key === 'creator-hearth' || $key === 'creator_hearth') {
            return sprintf(
                '<svg class="hw-cosmetic-badge__svg hw-cosmetic-badge__svg--creator-hearth" width="%1$d" height="%1$d" viewBox="0 0 36 36" fill="none" aria-hidden="true">'
                . '<polygon points="18,2.5 31,9.8 31,26.2 18,33.5 5,26.2 5,9.8" fill="var(--well)" stroke="var(--clink)" stroke-width="2"/>'
                . '<polygon points="18,6.2 27.5,11.6 27.5,24.4 18,29.8 8.5,24.4 8.5,11.6" fill="none" stroke="var(--cline)" stroke-width="1"/>'
                . '<path d="M18 9.2C21.4 13.6 23 17 22 20.6C21.2 23.4 19.6 24.8 18 24.8C16.4 24.8 14.8 23.4 14 20.6C13 17 14.6 13.6 18 9.2Z" fill="var(--cbtn)"/>'
                . '<path d="M18 14.2L20.4 20.6L18 23.2L15.6 20.6L18 14.2Z" fill="var(--pri-ink)" opacity="0.9"/>'
                . '<circle cx="18" cy="19.6" r="1.15" fill="var(--cbtn)"/>'
                . '</svg>',
                $size
            );
        }
        if ($key === 'spark-reader' || $key === 'spark_reader') {
            return sprintf(
                '<svg class="hw-cosmetic-badge__svg hw-cosmetic-badge__svg--spark-reader" width="%1$d" height="%1$d" viewBox="0 0 36 36" fill="none" aria-hidden="true">'
                . '<circle cx="18" cy="18" r="15.5" fill="var(--well)" stroke="var(--clink)" stroke-width="2"/>'
                . '<path d="M9.5 23.2C12.2 21.8 15.2 21.8 18 23.5C20.8 21.8 23.8 21.8 26.5 23.2V14.8C23.8 13.5 20.8 13.7 18 15.6C15.2 13.7 12.2 13.5 9.5 14.8V23.2Z" fill="var(--surface)" stroke="var(--clink)" stroke-width="1.5" stroke-linejoin="round"/>'
                . '<path d="M18 15.6V23.5" stroke="var(--cline)" stroke-width="1.2"/>'
                . '<path d="M18 5.8L19.4 9.6L23.2 11L19.4 12.4L18 16.2L16.6 12.4L12.8 11L16.6 9.6L18 5.8Z" fill="var(--cbtn)"/>'
                . '</svg>',
                $size
            );
        }
        return sprintf(
            '<svg class="hw-cosmetic-badge__svg hw-cosmetic-badge__svg--seal" width="%1$d" height="%1$d" viewBox="0 0 36 36" fill="none" aria-hidden="true">'
            . '<polygon points="18,3 30.5,10.2 30.5,25.8 18,33 5.5,25.8 5.5,10.2" fill="var(--well)" stroke="var(--clink)" stroke-width="2"/>'
            . '<path d="M18 9L20.4 15.6L27 18L20.4 20.4L18 27L15.6 20.4L9 18L15.6 15.6L18 9Z" fill="var(--cbtn)"/>'
            . '</svg>',
            $size
        );
    }
}

if (!function_exists('hw_cosmetics_render_badge')) {
    /**
     * @return mixed
     * @param mixed $user_id
     */
    function hw_cosmetics_render_badge($user_id) {
        $item = hw_cosmetics_equipped_item($user_id, 'badge');
        if (!$item) {
            if (function_exists('hw_cosmetic_pack_get') && hw_cosmetic_pack_get($user_id) !== ''
                && function_exists('hw_cosmetic_pack_render_badge')) {
                return hw_cosmetic_pack_render_badge($user_id);
            }
            return '';
        }
        $html = '';
        $label = (string) ($item['name'] ?? __('Cosmetic badge', 'default'));
        $key = sanitize_html_class((string) ($item['asset_key'] ?? 'badge'));
        $url = '';
        if (!empty($item['meta']['image_url'])) {
            $url = esc_url((string) $item['meta']['image_url']);
        }
        if ($url !== '') {
            $html .= sprintf(
                '<span class="hw-cosmetic-badge hw-cosmetic-badge--%1$s" title="%2$s"><img class="hw-cosmetic-badge__img" src="%3$s" alt="" width="22" height="22" loading="lazy" decoding="async" /><span class="screen-reader-text">%2$s</span></span>',
                $key,
                esc_attr($label),
                $url
            );
        } else {
            $svg = hw_cosmetics_badge_svg($key, 18);
            $html .= sprintf(
                '<span class="hw-cosmetic-badge hw-cosmetic-badge--%1$s hw-cosmetic-badge--svg" title="%2$s" aria-hidden="true">%3$s</span><span class="screen-reader-text">%2$s</span>',
                $key,
                esc_attr($label),
                $svg
            );
        }
        return $html;
    }
}

if (!function_exists('hw_cosmetics_resolve_media_sources')) {
    /**
     * Resolve sibling GPU-decoded video sources next to a theme cosmetic poster asset.
     *
     * Backdrops ($alpha = false) probe `.webm` (VP9/AV1) and `.mp4` (H.264).
     * Transparent frames ($alpha = true) probe `.mov` (HEVC-alpha for Safari) and `.webm` (VP9-alpha).
     *
     * @return array{poster:string,webm:string,mp4:string,mov:string,has_video:bool,alpha:bool}
     */
    function hw_cosmetics_resolve_media_sources(string $url, bool $alpha = false): array {
        $result = [
            'poster' => $url,
            'webm' => '',
            'mp4' => '',
            'mov' => '',
            'has_video' => false,
            'alpha' => $alpha,
        ];
        if ($url === '') {
            return $result;
        }
        $theme_uri = trailingslashit((string) get_stylesheet_directory_uri());
        $theme_dir = trailingslashit((string) get_stylesheet_directory());
        $clean_url = (string) preg_replace('/\?.*$/', '', $url);
        if (strpos($clean_url, $theme_uri) !== 0) {
            return $result;
        }
        if (!preg_match('/\.(webp|png)$/i', $clean_url)) {
            return $result;
        }
        $rel_base = ltrim(substr($clean_url, strlen($theme_uri)), '/');
        $exts = $alpha ? ['mov', 'webm'] : ['webm', 'mp4'];
        foreach ($exts as $ext) {
            $rel_vid = preg_replace('/\.(webp|png)$/i', '.' . $ext, $rel_base);
            if (!is_string($rel_vid) || $rel_vid === '') {
                continue;
            }
            $disk_vid = $theme_dir . str_replace('/', DIRECTORY_SEPARATOR, $rel_vid);
            if (is_readable($disk_vid)) {
                $result[$ext] = add_query_arg('v', (string) filemtime($disk_vid), $theme_uri . $rel_vid);
                $result['has_video'] = true;
            }
        }
        return $result;
    }
}

if (!function_exists('hw_cosmetics_render_media_tag')) {
    /**
     * Render a cosmetic visual as a multi-source GPU-decoded <video> when sibling
     * video assets exist, or fall back seamlessly to a standard <img>.
     *
     * @param string              $url
     * @param array<string,mixed> $opts
     */
    function hw_cosmetics_render_media_tag(string $url, array $opts = []): string {
        if ($url === '') {
            return '';
        }
        $alpha = !empty($opts['alpha']);
        $class = trim((string) ($opts['class'] ?? ''));
        $video_extra_class = trim((string) ($opts['video_class'] ?? ''));
        $width = isset($opts['width']) ? absint($opts['width']) : 0;
        $height = isset($opts['height']) ? absint($opts['height']) : 0;
        $autoplay = array_key_exists('autoplay', $opts) ? (bool) $opts['autoplay'] : true;
        $hover_play = !empty($opts['hover_play']);
        $preload = in_array((string) ($opts['preload'] ?? ''), ['auto', 'metadata', 'none'], true)
            ? (string) $opts['preload']
            : ($hover_play ? 'metadata' : 'auto');
        $style = trim((string) ($opts['style'] ?? ''));
        $loading = (string) ($opts['loading'] ?? 'lazy');

        $sources = hw_cosmetics_resolve_media_sources($url, $alpha);
        if (!$sources['has_video']) {
            $attrs = [];
            if ($class !== '') {
                $attrs[] = 'class="' . esc_attr($class) . '"';
            }
            $attrs[] = 'src="' . esc_url($url) . '"';
            $attrs[] = 'alt=""';
            if ($width > 0) {
                $attrs[] = 'width="' . $width . '"';
            }
            if ($height > 0) {
                $attrs[] = 'height="' . $height . '"';
            }
            if ($style !== '') {
                $attrs[] = 'style="' . esc_attr($style) . '"';
            }
            if ($loading !== '') {
                $attrs[] = 'loading="' . esc_attr($loading) . '"';
            }
            $attrs[] = 'decoding="async"';
            return '<img ' . implode(' ', $attrs) . ' />';
        }

        $v_classes = array_filter([
            $class,
            $video_extra_class,
            'hw-cos-video',
            $alpha ? 'hw-cos-video--alpha' : '',
        ]);
        $v_attrs = [
            'class="' . esc_attr(implode(' ', array_unique(explode(' ', implode(' ', $v_classes))))) . '"',
            'poster="' . esc_url($sources['poster']) . '"',
            'data-hw-cos-video="1"',
            $alpha ? 'data-hw-cos-alpha="1"' : '',
            $hover_play ? 'data-hw-cos-hover-play="1"' : '',
            $width > 0 ? 'width="' . $width . '"' : '',
            $height > 0 ? 'height="' . $height . '"' : '',
            $style !== '' ? 'style="' . esc_attr($style) . '"' : '',
            ($autoplay && !$hover_play) ? 'autoplay' : '',
            'loop',
            'muted',
            'playsinline',
            'disableRemotePlayback',
            'preload="' . esc_attr($preload) . '"',
            'aria-hidden="true"',
        ];
        $v_attrs = array_values(array_filter($v_attrs, static function ($a) {
            return $a !== '';
        }));

        $source_tags = [];
        if ($alpha) {
            if ($sources['mov'] !== '') {
                $source_tags[] = '<source src="' . esc_url($sources['mov']) . '" type=\'video/mp4; codecs="hvc1"\' />';
            }
            if ($sources['webm'] !== '') {
                $source_tags[] = '<source src="' . esc_url($sources['webm']) . '" type=\'video/webm; codecs="vp9"\' />';
            }
        } else {
            if ($sources['webm'] !== '') {
                $source_tags[] = '<source src="' . esc_url($sources['webm']) . '" type="video/webm" />';
            }
            if ($sources['mp4'] !== '') {
                $source_tags[] = '<source src="' . esc_url($sources['mp4']) . '" type="video/mp4" />';
            }
        }

        return '<video ' . implode(' ', $v_attrs) . '>' . implode('', $source_tags) . '</video>';
    }
}

if (!function_exists('hw_cosmetics_render_frame')) {
    /**
     * @param mixed $user_id
     * @param bool  $compact When true (inline comment/feed avatars), keep lightweight <img> instead of <video>.
     * @return mixed
     */
    function hw_cosmetics_render_frame($user_id, bool $compact = false) {
        $item = hw_cosmetics_equipped_item($user_id, 'avatar_frame');
        if (!$item) {
            if (function_exists('hw_cosmetic_pack_get') && hw_cosmetic_pack_get($user_id) !== ''
                && function_exists('hw_cosmetic_pack_render_frame')) {
                return hw_cosmetic_pack_render_frame($user_id, $compact);
            }
            $item = hw_cosmetics_equipped_item($user_id, 'border');
        }
        if ($item) {
            $label = (string) ($item['name'] ?? __('Profile frame', 'default'));
            $key = sanitize_html_class((string) ($item['asset_key'] ?? 'border'));
            $url = !empty($item['meta']['image_url']) ? (string) $item['meta']['image_url'] : '';
            if ($url !== '') {
                $scale = !empty($item['meta']['frame_scale']) ? (float) $item['meta']['frame_scale'] : 1.72;
                $style = sprintf('--hw-frame-scale:%.2f;', max(1.0, min(2.4, $scale)));
                $extra_attrs = '';
                $media_html = $compact
                    ? sprintf(
                        '<img class="hw-cosmetic-frame__img" src="%s" alt="" width="160" height="160" loading="lazy" decoding="async" />',
                        esc_url($url)
                    )
                    : hw_cosmetics_render_media_tag($url, [
                        'alpha' => true,
                        'class' => 'hw-cosmetic-frame__img',
                        'video_class' => 'hw-cosmetic-frame__video',
                        'width' => 160,
                        'height' => 160,
                        'preload' => 'auto',
                    ]);
                return sprintf(
                    '<span class="hw-cosmetic-frame hw-cosmetic-frame--%1$s" style="%4$s"%5$s aria-hidden="true">%2$s</span><span class="screen-reader-text">%3$s</span>',
                    $key,
                    $media_html,
                    esc_html($label),
                    esc_attr($style),
                    $extra_attrs
                );
            }
            return sprintf(
                '<span class="hw-cosmetic-frame hw-cosmetic-frame--%1$s hw-cosmetic-frame--css" aria-hidden="true"></span><span class="screen-reader-text">%2$s</span>',
                $key,
                esc_html($label)
            );
        }
        return '';
    }
}

if (!function_exists('hw_cosmetics_render_profile_effect')) {
    /**
     * Render the full-card Profile Effect overlay mount for `.steam-panel`.
     *
     * @param int    $user_id
     * @param string $override_key Optional read-only override key (e.g. from ?hw_preview_pack=).
     */
    function hw_cosmetics_render_profile_effect($user_id, string $override_key = ''): string {
        $effect_key = sanitize_key($override_key);
        $base_url = '';
        if ($effect_key === '') {
            $item = hw_cosmetics_equipped_item($user_id, 'profile_effect');
            if ($item && !empty($item['asset_key'])) {
                $effect_key = sanitize_key((string) $item['asset_key']);
                if (!empty($item['meta']['effect_base'])) {
                    $base_url = trailingslashit(get_stylesheet_directory_uri()) . ltrim((string) $item['meta']['effect_base'], '/');
                }
            } elseif (function_exists('hw_cosmetic_pack_resolve')) {
                $pack = hw_cosmetic_pack_resolve($user_id);
                if (is_array($pack) && !empty($pack['profile_effect']['key'])) {
                    $effect_key = sanitize_key((string) $pack['profile_effect']['key']);
                    $base_url = (string) ($pack['profile_effect']['base_url'] ?? '');
                }
            }
        }
        if ($effect_key === '') {
            return '';
        }
        if ($base_url === '') {
            $base_url = trailingslashit(get_stylesheet_directory_uri()) . 'assets/cosmetics/' . $effect_key . '/effect/';
        }
        return sprintf(
            '<div class="hw-profile-effect" data-hw-profile-effect="%1$s" data-hw-effect-base="%2$s" aria-hidden="true"></div>',
            esc_attr($effect_key),
            esc_url(trailingslashit($base_url))
        );
    }
}

if (!function_exists('hw_cosmetics_flair_avatar_html')) {
    /**
     * Compact avatar + equipped pack frame for comments, reviews, social.
     *
     * @param array{class?:string,alt?:string,size?:int} $args
     * @return mixed
     * @param mixed $avatar_url
     * @param mixed $user_id
     */
    function hw_cosmetics_flair_avatar_html($user_id, $avatar_url = '', $args = []) {
        $user_id = absint($user_id);
        $class = trim((string) ($args['class'] ?? 'hw-flair-avatar'));
        if ($class === '') {
            $class = 'hw-flair-avatar';
        }
        $alt = (string) ($args['alt'] ?? '');
        $size = isset($args['size']) ? max(16, (int) $args['size']) : 40;
        if ($avatar_url === '' && $user_id > 0) {
            $avatar_url = (string) get_avatar_url($user_id, ['size' => max(48, $size * 2)]);
        }
        if ($avatar_url === '') {
            return '';
        }
        $pack_id = ($user_id > 0 && function_exists('hw_cosmetic_pack_get')) ? hw_cosmetic_pack_get($user_id) : '';
        if ($pack_id !== '') {
            $class .= ' hw-cosmetic-pack hw-cosmetic-pack--' . sanitize_html_class($pack_id);
        }
        $frame = ($user_id > 0 && function_exists('hw_cosmetics_render_frame'))
            ? hw_cosmetics_render_frame($user_id, true)
            : '';
        return sprintf(
            '<span class="%1$s"><img class="hw-profile__avatar" src="%2$s" alt="%3$s" width="%4$d" height="%4$d" loading="lazy" decoding="async" />%5$s</span>',
            esc_attr($class),
            esc_url($avatar_url),
            esc_attr($alt),
            $size,
            $frame
        );
    }
}

if (!function_exists('hw_cosmetics_author_flair')) {
    /**
     * Compact flair payload for comments / social / reviews.
     *
     * @return array{badge_html:string,username_effect:string,badge_key:string,badge_url:string,pack_id:string,frame_html:string,frame_url:string}
     * @param mixed $user_id
     */
    function hw_cosmetics_author_flair($user_id) {
        static $cache = [];
        $empty = [
            'badge_html' => '',
            'username_effect' => '',
            'badge_key' => '',
            'badge_url' => '',
            'pack_id' => '',
            'frame_html' => '',
            'frame_url' => '',
        ];
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return $empty;
        }
        if (isset($cache[$user_id])) {
            return $cache[$user_id];
        }
        $pack_id = function_exists('hw_cosmetic_pack_get') ? hw_cosmetic_pack_get($user_id) : '';
        $pack = ($pack_id !== '' && function_exists('hw_cosmetic_pack_resolve'))
            ? hw_cosmetic_pack_resolve($user_id)
            : null;
        $badge_item = hw_cosmetics_equipped_item($user_id, 'badge');
        $badge_url = '';
        if ($badge_item && !empty($badge_item['meta']['image_url'])) {
            $badge_url = (string) $badge_item['meta']['image_url'];
        } elseif (is_array($pack) && !empty($pack['badge']['url'])) {
            $badge_url = (string) $pack['badge']['url'];
        }
        $badge_key = $badge_item
            ? sanitize_key((string) ($badge_item['asset_key'] ?? ''))
            : $pack_id;
        $frame_item = hw_cosmetics_equipped_item($user_id, 'avatar_frame');
        $frame_url = '';
        if ($frame_item && !empty($frame_item['meta']['image_url'])) {
            $frame_url = (string) $frame_item['meta']['image_url'];
        } elseif (is_array($pack) && !empty($pack['frame']['url'])) {
            $frame_url = (string) $pack['frame']['url'];
        }
        $cache[$user_id] = [
            'badge_html' => hw_cosmetics_render_badge($user_id),
            'username_effect' => hw_cosmetics_username_effect($user_id),
            'badge_key' => $badge_key,
            'badge_url' => $badge_url,
            'pack_id' => $pack_id,
            'frame_html' => hw_cosmetics_render_frame($user_id, true),
            'frame_url' => $frame_url,
        ];
        return $cache[$user_id];
    }
}

if (!function_exists('hw_cosmetics_display_name_html')) {
    /**
     * Username + pack badge, optionally linked.
     * @return mixed
     * @param mixed $name
     * @param mixed $url
     * @param mixed $user_id
     */
    function hw_cosmetics_display_name_html($user_id, $name, $url = '') {
        $user_id = absint($user_id);
        $name = (string) $name;
        $effect = ($user_id > 0 && function_exists('hw_cosmetics_username_effect'))
            ? hw_cosmetics_username_effect($user_id)
            : '';
        $badge = ($user_id > 0 && function_exists('hw_cosmetics_render_badge'))
            ? hw_cosmetics_render_badge($user_id)
            : '';
        $name_html = esc_html($name);
        if ($effect !== '') {
            $name_html = '<span class="hw-uname--' . sanitize_html_class($effect) . '">' . $name_html . '</span>';
        }
        $inner = $name_html . $badge;
        if ($url !== '') {
            return '<a href="' . esc_url($url) . '">' . $inner . '</a>';
        }
        return '<strong>' . $inner . '</strong>';
    }
}

if (!function_exists('hw_cosmetics_flair_surface')) {
    /**
     * Surfaces that render username badges / frames.
     * @return mixed
     */
    function hw_cosmetics_flair_surface() {
        if (function_exists('hw_cosmetics_is_page') && hw_cosmetics_is_page()) {
            return true;
        }
        if (function_exists('hw_profile_is_page') && hw_profile_is_page()) {
            return true;
        }
        if (is_singular(['story', 'chapter'])) {
            return true;
        }
        if (function_exists('hw_messages_is_page') && hw_messages_is_page()) {
            return true;
        }
        if (function_exists('hw_arena_is_page') && hw_arena_is_page()) {
            return true;
        }
        if (function_exists('hw_suggestions_is_page') && hw_suggestions_is_page()) {
            return true;
        }
        $post = is_singular('page') ? get_queried_object() : null;
        if ($post instanceof WP_Post) {
            $slug = (string) $post->post_name;
            if (in_array($slug, ['communities', 'social', 'feed'], true)) {
                return true;
            }
            $content = (string) $post->post_content;
            if (has_shortcode($content, 'hearthwrite_communities')
                || has_shortcode($content, 'hearthwrite_social')) {
                return true;
            }
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param for asset enqueue check.
        if (isset($_GET['hw_space']) && sanitize_key((string) wp_unslash($_GET['hw_space'])) !== '') {
            return true;
        }
        return false;
    }
}

if (!function_exists('hw_cosmetics_enqueue_flair_css')) {
    /**
     * @return void
     */
    function hw_cosmetics_enqueue_flair_css() {
        if (is_admin() || !hw_cosmetics_flair_surface()) {
            return;
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = trailingslashit($dir) . 'CSS/HearthWriteCosmeticsFlair.css';
        if (!is_readable($css)) {
            return;
        }
        wp_enqueue_style(
            'hw-cosmetics-flair',
            trailingslashit($uri) . 'CSS/HearthWriteCosmeticsFlair.css',
            (wp_style_is('hw-cosmetic-packs', 'registered') || wp_style_is('hw-cosmetic-packs', 'enqueued'))
                ? ['hw-cosmetic-packs']
                : [],
            (string) filemtime($css)
        );
    }
}
add_action('wp_enqueue_scripts', 'hw_cosmetics_enqueue_flair_css', 47);

