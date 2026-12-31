<?php
/**
 * Cosmetics v3 extensions:
 * - Single-query owned-item map (eliminates N+1 in shop/inventory)
 * - Grand Bundle price proration (20% minimum floor)
 * - Gift-to-Friend for items and bundles (with block checks + notification)
 * - Reader Kit live chapter-reader helper contract
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_cosmetics_user_owned_map')) {
    /**
     * Load all owned item IDs for a user in 1 SQL query (memoized per request).
     * Includes Founding Author First Hearth grant pieces when eligible.
     *
     * @param int  $user_id
     * @param bool $flush
     * @return array<int,bool>
     */
    function hw_cosmetics_user_owned_map($user_id, bool $flush = false): array {
        static $cache = [];
        $user_id = absint($user_id);
        if ($flush) {
            if ($user_id > 0) {
                unset($cache[$user_id]);
            } else {
                $cache = [];
            }
        }
        if ($user_id <= 0) {
            return [];
        }
        if (isset($cache[$user_id])) {
            return $cache[$user_id];
        }
        global $wpdb;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_col')) {
            return [];
        }
        if (function_exists('hw_cosmetics_ensure_tables')) {
            hw_cosmetics_ensure_tables();
        }
        $inv = hw_cosmetics_table('hw_cosmetic_inventory');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT item_id FROM %i WHERE user_id = %d",
            $inv,
            $user_id
        ));
        $map = [];
        foreach ((array) $ids as $raw_id) {
            $iid = absint($raw_id);
            if ($iid > 0) {
                $map[$iid] = true;
            }
        }
        if (function_exists('hw_cosmetic_pack_user_is_early_supporter') && hw_cosmetic_pack_user_is_early_supporter($user_id)) {
            $items_tbl = hw_cosmetics_table('hw_cosmetic_items');
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $founder_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT id FROM %i WHERE asset_key = %s AND source_type = %s AND is_active = 1",
                $items_tbl,
                'first-hearth',
                'grant'
            ));
            foreach ((array) $founder_ids as $fid) {
                $fid = absint($fid);
                if ($fid > 0) {
                    $map[$fid] = true;
                }
            }
        }
        $cache[$user_id] = $map;
        return $map;
    }
}

if (!function_exists('hw_cosmetics_pack_piece_asset_keys')) {
    /**
     * Asset keys belonging to a Grand Bundle (including bespoke circular SVG/animated frames).
     *
     * @param string $pack_id
     * @return list<string>
     */
    function hw_cosmetics_pack_piece_asset_keys(string $pack_id): array {
        $pack_id = sanitize_key($pack_id);
        if ($pack_id === '') {
            return [];
        }
        $aliases = [
            'sakura-shrine' => ['sakura-shrine', 'moonlit-sakura-shrine'],
            'pastel-cliffs' => ['pastel-cliffs', 'pastel-cloudberry'],
            'pixel-dusk' => ['pixel-dusk', 'pixel-dusk-crown'],
            'neon-outrun' => ['neon-outrun', 'neon-outrun-ring'],
        ];
        return $aliases[$pack_id] ?? [$pack_id];
    }
}

if (!function_exists('hw_cosmetics_pack_piece_items')) {
    /**
     * Resolve all catalog items included inside a Grand Bundle.
     *
     * @param string                    $pack_id
     * @param list<array<string,mixed>> $catalog_items Optional preloaded items list to avoid extra SQL.
     * @return list<array<string,mixed>>
     */
    function hw_cosmetics_pack_piece_items(string $pack_id, ?array $catalog_items = null): array {
        $keys = hw_cosmetics_pack_piece_asset_keys($pack_id);
        if ($keys === []) {
            return [];
        }
        $items = $catalog_items !== null
            ? $catalog_items
            : (function_exists('hw_cosmetics_shop_list') ? hw_cosmetics_shop_list([]) : []);
        $out = [];
        foreach ($items as $it) {
            if (!is_array($it)) {
                continue;
            }
            $ak = sanitize_key((string) ($it['asset_key'] ?? ''));
            if ($ak !== '' && in_array($ak, $keys, true)) {
                $out[] = $it;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_cosmetics_compute_prorated_pack_price')) {
    /**
     * Pure proration math: pack_price - sum(owned_piece_prices), floored at 20% minimum.
     *
     * @param int   $catalog_price
     * @param int   $owned_pieces_sum
     * @param bool  $apply_premium_discount
     * @return array{catalog_price:int,owned_piece_value:int,prorated_price:int,final_price:int,is_prorated:bool,premium_discount:bool}
     */
    function hw_cosmetics_compute_prorated_pack_price(int $catalog_price, int $owned_pieces_sum, bool $apply_premium_discount = false): array {
        $catalog_price = max(0, $catalog_price);
        $owned_pieces_sum = max(0, $owned_pieces_sum);
        if ($catalog_price <= 0) {
            return [
                'catalog_price' => 0,
                'owned_piece_value' => 0,
                'prorated_price' => 0,
                'final_price' => 0,
                'is_prorated' => false,
                'premium_discount' => false,
            ];
        }
        $floor = max(1, (int) ceil($catalog_price * 0.20));
        $prorated = $owned_pieces_sum > 0
            ? max($floor, $catalog_price - $owned_pieces_sum)
            : $catalog_price;
        $is_prorated = $prorated < $catalog_price;
        $final = $prorated;
        $prem = false;
        if ($apply_premium_discount && $final > 0) {
            $final = max(1, (int) round($final * 0.90));
            $prem = true;
        }
        return [
            'catalog_price' => $catalog_price,
            'owned_piece_value' => $owned_pieces_sum,
            'prorated_price' => $prorated,
            'final_price' => $final,
            'is_prorated' => $is_prorated,
            'premium_discount' => $prem,
        ];
    }
}

if (!function_exists('hw_cosmetics_pack_proration')) {
    /**
     * Compute prorated bundle price for a user (against owned modular pieces).
     *
     * @param int                            $user_id
     * @param string                         $pack_id
     * @param array<int,bool>|null           $owned_map
     * @param list<array<string,mixed>>|null $catalog_items
     * @return array{catalog_price:int,owned_piece_value:int,owned_piece_count:int,total_piece_count:int,prorated_price:int,final_price:int,currency_type:string,is_prorated:bool,premium_discount:bool}
     */
    function hw_cosmetics_pack_proration(int $user_id, string $pack_id, ?array $owned_map = null, ?array $catalog_items = null): array {
        $catalog = function_exists('hw_cosmetic_packs_catalog') ? hw_cosmetic_packs_catalog() : [];
        $pack_id = sanitize_key($pack_id);
        $pack = (isset($catalog[$pack_id]) && is_array($catalog[$pack_id])) ? $catalog[$pack_id] : null;
        if (!$pack) {
            return [
                'catalog_price' => 0,
                'owned_piece_value' => 0,
                'owned_piece_count' => 0,
                'total_piece_count' => 0,
                'prorated_price' => 0,
                'final_price' => 0,
                'currency_type' => 'none',
                'is_prorated' => false,
                'premium_discount' => false,
            ];
        }
        $catalog_price = max(0, (int) ($pack['price'] ?? ($pack['price_embers'] ?? 0)));
        $currency = sanitize_key((string) ($pack['currency_type'] ?? ($catalog_price > 0 ? 'real_money' : 'none')));
        $pieces = hw_cosmetics_pack_piece_items($pack_id, $catalog_items);
        $owned_sum = 0;
        $owned_n = 0;
        $total_n = count($pieces);
        if ($user_id > 0 && $pieces !== []) {
            $map = $owned_map !== null ? $owned_map : hw_cosmetics_user_owned_map($user_id);
            foreach ($pieces as $piece) {
                $pid = (int) ($piece['id'] ?? 0);
                if ($pid > 0 && !empty($map[$pid])) {
                    $owned_n++;
                    if (($piece['currency_type'] ?? '') === $currency) {
                        $owned_sum += max(0, (int) ($piece['price'] ?? 0));
                    }
                }
            }
        }
        $has_premium = $user_id > 0
            && $currency === 'real_money'
            && function_exists('hw_user_has_premium')
            && hw_user_has_premium($user_id);
        $calc = hw_cosmetics_compute_prorated_pack_price($catalog_price, $owned_sum, $has_premium);
        return array_merge($calc, [
            'owned_piece_count' => $owned_n,
            'total_piece_count' => $total_n,
            'currency_type' => $currency,
        ]);
    }
}

if (!function_exists('hw_cosmetics_notify_gift_recipient')) {
    /**
     * Notify a recipient that they received a cosmetic gift.
     */
    function hw_cosmetics_notify_gift_recipient(int $sender_id, int $recipient_id, string $item_name, string $note = ''): void {
        if ($recipient_id <= 0 || !function_exists('hw_notifications_insert')) {
            return;
        }
        $sender = get_userdata($sender_id);
        $sender_name = $sender instanceof WP_User ? (string) $sender->display_name : __('A HearthWrite member', 'default');
        hw_notifications_insert('user_' . $recipient_id, 'cosmetic_gift', 0, 0, [
            'sender_id' => $sender_id,
            'sender_name' => $sender_name,
            'item_name' => $item_name,
            'note' => trim(wp_strip_all_tags($note)),
            'url' => home_url('/cosmetics/#inventory'),
            'message' => sprintf(
                /* translators: 1: sender display name, 2: cosmetic item name */
                __('%1$s gifted you "%2$s"! Equip it in your Cosmetics Inventory.', 'default'),
                $sender_name,
                $item_name
            ),
        ]);
    }
}

if (!function_exists('hw_cosmetics_gift_item')) {
    /**
     * Purchase a cosmetic item and grant it directly to a friend (with block check & notification).
     *
     * @return array{ok:bool,message?:string,balance?:int,shortfall?:int,item?:array<string,mixed>,recipient?:array<string,mixed>}
     */
    function hw_cosmetics_gift_item(int $sender_id, int $recipient_id, int $item_id, string $note = ''): array {
        $sender_id = absint($sender_id);
        $recipient_id = absint($recipient_id);
        $item_id = absint($item_id);
        $note = mb_substr(trim(sanitize_textarea_field($note)), 0, 180);
        if ($sender_id <= 0 || $recipient_id <= 0 || $item_id <= 0) {
            return ['ok' => false, 'message' => __('Invalid gift request.', 'default')];
        }
        if ($sender_id === $recipient_id) {
            return ['ok' => false, 'message' => __('You cannot gift an item to yourself.', 'default')];
        }
        if (function_exists('hw_user_block_either_way') && hw_user_block_either_way($sender_id, $recipient_id)) {
            return ['ok' => false, 'message' => __('You cannot send gifts to this member.', 'default')];
        }
        $recipient = get_userdata($recipient_id);
        if (!$recipient instanceof WP_User) {
            return ['ok' => false, 'message' => __('Recipient not found.', 'default')];
        }
        hw_cosmetics_ensure_tables();
        $item = hw_cosmetics_get_item($item_id);
        if (!$item) {
            return ['ok' => false, 'message' => __('Item not found.', 'default')];
        }
        if (!hw_cosmetics_item_purchasable($item) || ($item['source_type'] ?? '') === 'free' || (int) ($item['price'] ?? 0) <= 0) {
            return ['ok' => false, 'message' => __('This item cannot be gifted.', 'default')];
        }
        if (hw_cosmetics_user_owns($recipient_id, $item_id)) {
            return ['ok' => false, 'message' => sprintf(__('%s already owns this item.', 'default'), (string) $recipient->display_name)];
        }

        $price = (int) $item['price'];
        $currency = (string) $item['currency_type'];
        $charge_price = $price;
        $ref = function_exists('hw_ledger_key')
            ? hw_ledger_key(['cosmetic_gift', $sender_id, $recipient_id, $item_id, $item['slug']])
            : ('cosmetic_gift_' . $sender_id . '_' . $recipient_id . '_' . $item_id);

        if ($currency === 'site_currency') {
            if (!function_exists('hw_wisps_spend')) {
                return ['ok' => false, 'message' => __('Wisps unavailable.', 'default')];
            }
            $debit = hw_wisps_spend($sender_id, $charge_price, 'cosmetic_gift', $ref, [
                'sku' => $item['slug'],
                'item_id' => $item_id,
                'recipient_id' => $recipient_id,
            ]);
        } else {
            if (!function_exists('hw_embers_spend')) {
                return ['ok' => false, 'message' => __('Embers unavailable.', 'default')];
            }
            $premium_discount = false;
            if (function_exists('hw_user_has_premium') && hw_user_has_premium($sender_id)) {
                $charge_price = max(1, (int) round($charge_price * 0.90));
                $premium_discount = true;
            }
            $debit = hw_embers_spend($sender_id, $charge_price, 'cosmetic_gift', $ref, [
                'sku' => $item['slug'],
                'item_id' => $item_id,
                'recipient_id' => $recipient_id,
                'catalog_price' => $price,
                'premium_discount_10pct' => $premium_discount,
            ]);
        }

        if (empty($debit['ok'])) {
            $have = isset($debit['balance']) ? (int) $debit['balance'] : 0;
            $err = [
                'ok' => false,
                'message' => (string) ($debit['message'] ?? __('Insufficient balance.', 'default')),
                'balance' => isset($debit['balance']) ? $have : null,
            ];
            if ($currency !== 'site_currency' && $charge_price > $have) {
                $err['shortfall'] = max(1, $charge_price - $have);
                $err['required_embers'] = $charge_price;
            }
            return $err;
        }

        $grant = hw_cosmetics_grant($recipient_id, $item_id, 'gift');
        if (empty($grant['ok'])) {
            $refund = hw_cosmetics_refund_spend($sender_id, $currency, $charge_price, $item, $ref);
            return [
                'ok' => false,
                'message' => (string) ($grant['message'] ?? __('Gift delivery failed.', 'default')),
                'balance' => isset($refund['balance']) ? (int) $refund['balance'] : (isset($debit['balance']) ? (int) $debit['balance'] : null),
            ];
        }

        if ($currency !== 'site_currency' && function_exists('hw_author_cosmetic_credit_split')) {
            hw_author_cosmetic_credit_split($sender_id, $item, $charge_price, $ref);
        }
        hw_cosmetics_notify_gift_recipient($sender_id, $recipient_id, (string) $item['name'], $note);

        return [
            'ok' => true,
            'message' => sprintf(__('Gifted "%1$s" to %2$s!', 'default'), (string) $item['name'], (string) $recipient->display_name),
            'item' => $item,
            'recipient' => ['id' => $recipient_id, 'display_name' => (string) $recipient->display_name],
            'balance' => isset($debit['balance']) ? (int) $debit['balance'] : null,
        ];
    }
}

if (!function_exists('hw_cosmetics_gift_pack')) {
    /**
     * Purchase a Grand Bundle and gift it to a friend (prorated against recipient's owned pieces).
     *
     * @return array{ok:bool,message?:string,pack_id?:string,balance?:int,shortfall?:int}
     */
    function hw_cosmetics_gift_pack(int $sender_id, int $recipient_id, string $pack_id, string $note = ''): array {
        $sender_id = absint($sender_id);
        $recipient_id = absint($recipient_id);
        $pack_id = function_exists('hw_cosmetic_pack_sanitize') ? hw_cosmetic_pack_sanitize($pack_id) : sanitize_key($pack_id);
        $note = mb_substr(trim(sanitize_textarea_field($note)), 0, 180);
        if ($sender_id <= 0 || $recipient_id <= 0 || $pack_id === '') {
            return ['ok' => false, 'message' => __('Invalid bundle gift request.', 'default')];
        }
        if ($sender_id === $recipient_id) {
            return ['ok' => false, 'message' => __('You cannot gift a bundle to yourself.', 'default')];
        }
        if (function_exists('hw_user_block_either_way') && hw_user_block_either_way($sender_id, $recipient_id)) {
            return ['ok' => false, 'message' => __('You cannot send gifts to this member.', 'default')];
        }
        $recipient = get_userdata($recipient_id);
        if (!$recipient instanceof WP_User) {
            return ['ok' => false, 'message' => __('Recipient not found.', 'default')];
        }
        $catalog = function_exists('hw_cosmetic_packs_catalog') ? hw_cosmetic_packs_catalog() : [];
        if (!isset($catalog[$pack_id]) || !is_array($catalog[$pack_id])) {
            return ['ok' => false, 'message' => __('Bundle not found.', 'default')];
        }
        if (function_exists('hw_cosmetic_pack_user_owns') && hw_cosmetic_pack_user_owns($recipient_id, $pack_id)) {
            return ['ok' => false, 'message' => sprintf(__('%s already owns this bundle.', 'default'), (string) $recipient->display_name)];
        }
        $pack = $catalog[$pack_id];
        if (!empty($pack['grant'])) {
            return ['ok' => false, 'message' => __('Exclusive grant bundles cannot be gifted.', 'default')];
        }
        $proration = hw_cosmetics_pack_proration($recipient_id, $pack_id);
        $currency = (string) $proration['currency_type'];
        $base_price = (int) $proration['prorated_price'];
        if ($base_price <= 0) {
            return ['ok' => false, 'message' => __('Bundle is not purchasable.', 'default')];
        }
        $charge = $base_price;
        $premium_discount = false;
        if ($currency === 'real_money' && function_exists('hw_user_has_premium') && hw_user_has_premium($sender_id)) {
            $charge = max(1, (int) round($charge * 0.90));
            $premium_discount = true;
        }
        $ref = function_exists('hw_ledger_key')
            ? hw_ledger_key(['cosmetic_pack_gift', $sender_id, $recipient_id, $pack_id])
            : ('cosmetic_pack_gift_' . $sender_id . '_' . $recipient_id . '_' . $pack_id);

        if ($currency === 'site_currency') {
            if (!function_exists('hw_wisps_spend')) {
                return ['ok' => false, 'message' => __('Wisps unavailable.', 'default')];
            }
            $debit = hw_wisps_spend($sender_id, $charge, 'cosmetic_gift', $ref, [
                'sku' => 'pack-' . $pack_id,
                'pack_id' => $pack_id,
                'recipient_id' => $recipient_id,
                'prorated' => !empty($proration['is_prorated']),
            ]);
        } else {
            if (!function_exists('hw_embers_spend')) {
                return ['ok' => false, 'message' => __('Embers unavailable.', 'default')];
            }
            $debit = hw_embers_spend($sender_id, $charge, 'cosmetic_gift', $ref, [
                'sku' => 'pack-' . $pack_id,
                'pack_id' => $pack_id,
                'recipient_id' => $recipient_id,
                'catalog_price' => (int) $proration['catalog_price'],
                'prorated_price' => $base_price,
                'premium_discount_10pct' => $premium_discount,
            ]);
        }

        if (empty($debit['ok'])) {
            $have = isset($debit['balance']) ? (int) $debit['balance'] : 0;
            $err = [
                'ok' => false,
                'message' => (string) ($debit['message'] ?? __('Insufficient balance.', 'default')),
                'balance' => isset($debit['balance']) ? $have : null,
            ];
            if ($currency === 'real_money' && $charge > $have) {
                $err['shortfall'] = max(1, $charge - $have);
                $err['required_embers'] = $charge;
            }
            return $err;
        }

        $owned = get_user_meta($recipient_id, 'hw_cosmetic_packs_owned', true);
        if (!is_array($owned)) {
            $owned = [];
        }
        if (!in_array($pack_id, $owned, true)) {
            $owned[] = $pack_id;
            update_user_meta($recipient_id, 'hw_cosmetic_packs_owned', array_values(array_unique(array_map('sanitize_key', $owned))));
        }
        foreach (hw_cosmetics_pack_piece_items($pack_id) as $piece) {
            $pid = (int) ($piece['id'] ?? 0);
            if ($pid > 0 && !hw_cosmetics_user_owns($recipient_id, $pid)) {
                hw_cosmetics_grant($recipient_id, $pid, 'gift');
            }
        }
        hw_cosmetics_user_owned_map($recipient_id, true);
        hw_cosmetics_notify_gift_recipient($sender_id, $recipient_id, (string) ($pack['title'] ?? $pack_id), $note);

        return [
            'ok' => true,
            'message' => sprintf(__('Gifted "%1$s" to %2$s!', 'default'), (string) ($pack['title'] ?? $pack_id), (string) $recipient->display_name),
            'pack_id' => $pack_id,
            'balance' => isset($debit['balance']) ? (int) $debit['balance'] : null,
        ];
    }
}

if (!function_exists('hw_cosmetics_reader_kit_context')) {
    /**
     * Resolve active Reader Edition cosmetic context for the Chapter Reader shell.
     *
     * @param int $user_id Defaults to current logged-in viewer.
     * @return array{active:bool,style:string,slug:string,name:string,divider_url:string,pixel_art:bool,wrapper_class:string,wrapper_attrs:string,divider_html:string}
     */
    function hw_cosmetics_reader_kit_context(int $user_id = 0): array {
        $empty = [
            'active' => false,
            'style' => '',
            'slug' => '',
            'name' => '',
            'divider_url' => '',
            'pixel_art' => false,
            'wrapper_class' => '',
            'wrapper_attrs' => '',
            'divider_html' => '',
        ];
        $uid = $user_id > 0 ? absint($user_id) : (function_exists('get_current_user_id') ? absint(get_current_user_id()) : 0);
        if ($uid <= 0) {
            return $empty;
        }
        $eq = function_exists('hw_cosmetics_equipped_map') ? hw_cosmetics_equipped_map($uid) : [];
        $kit = is_array($eq['reader_kit'] ?? null) ? $eq['reader_kit'] : null;
        $style = '';
        $slug = '';
        $name = '';
        $divider_url = '';
        $pixel_art = false;

        if ($kit) {
            $meta = is_array($kit['meta'] ?? null) ? $kit['meta'] : [];
            $style = sanitize_key((string) ($meta['style'] ?? (function_exists('hw_cosmetics_resolve_style_key') ? hw_cosmetics_resolve_style_key($kit) : '')));
            $slug = sanitize_key((string) ($kit['slug'] ?? ''));
            $name = (string) ($kit['name'] ?? '');
            $divider_url = (string) ($kit['image_url'] ?? ($meta['image_url'] ?? ''));
            $pixel_art = !empty($meta['pixel_art']) || in_array($style, ['sakura', 'pixel'], true);
        } elseif (function_exists('hw_cosmetic_pack_resolve')) {
            $pack = hw_cosmetic_pack_resolve($uid);
            if (is_array($pack) && !empty($pack['id'])) {
                $pid = sanitize_key((string) $pack['id']);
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
                $style = $pack_style_map[$pid] ?? '';
                $slug = $pid;
                $name = (string) ($pack['title'] ?? $pid);
                $divider_url = (string) ($pack['divider']['url'] ?? '');
                $pixel_art = in_array($style, ['sakura', 'pixel'], true);
            }
        }

        if ($style === '') {
            return $empty;
        }
        $safe_style = sanitize_html_class($style);
        $wrapper_class = ' hw-has-reader-kit hw-reader-kit--' . $safe_style;
        $wrapper_attrs = ' data-hw-reader-kit="' . esc_attr($safe_style) . '"';
        $divider_html = '';
        if ($divider_url !== '') {
            $img_cls = 'hw-rd-kit-divider__img' . ($pixel_art ? ' is-pixel' : '');
            $divider_html = '<div class="hw-rd-kit-divider hw-rd-kit-divider--' . esc_attr($safe_style) . '" aria-hidden="true">'
                . '<img class="' . esc_attr($img_cls) . '" src="' . esc_url($divider_url) . '" alt="" loading="lazy" decoding="async" />'
                . '</div>';
        } else {
            $divider_html = '<div class="hw-rd-kit-divider hw-rd-kit-divider--' . esc_attr($safe_style) . '" aria-hidden="true">'
                . '<span class="hw-rd-kit-divider__rule"></span><span class="hw-rd-kit-divider__glyph">&#10022;</span><span class="hw-rd-kit-divider__rule"></span>'
                . '</div>';
        }

        return [
            'active' => true,
            'style' => $safe_style,
            'slug' => $slug,
            'name' => $name,
            'divider_url' => esc_url_raw($divider_url),
            'pixel_art' => $pixel_art,
            'wrapper_class' => $wrapper_class,
            'wrapper_attrs' => $wrapper_attrs,
            'divider_html' => $divider_html,
        ];
    }
}

add_action('wp_enqueue_scripts', static function () {
    if (is_admin() || !is_singular('chapter') || !is_user_logged_in()) {
        return;
    }
    $rk = hw_cosmetics_reader_kit_context();
    if (empty($rk['active'])) {
        return;
    }
    $dir = trailingslashit(get_stylesheet_directory());
    $uri = trailingslashit(get_stylesheet_directory_uri());
    $arch = $dir . 'assets/cosmetics/archetypes.css';
    if (is_readable($arch)) {
        wp_enqueue_style('hw-cosmetics-archetypes', $uri . 'assets/cosmetics/archetypes.css', [], 'v3-' . (string) filemtime($arch));
    }
}, 46);

if (!function_exists('hw_author_cosmetic_story_shelf_html')) {
    /**
     * Compact "Support this Story — Official Cosmetics" shelf rendered on the Story Page.
     */
    function hw_author_cosmetic_story_shelf_html(int $story_id): string {
        if (!function_exists('hw_author_cosmetic_for_story')) {
            return '';
        }
        $items = hw_author_cosmetic_for_story($story_id);
        if ($items === []) {
            return '';
        }
        $uid = is_user_logged_in() ? get_current_user_id() : 0;
        $owned_map = ($uid > 0 && function_exists('hw_cosmetics_user_owned_map'))
            ? hw_cosmetics_user_owned_map($uid)
            : [];
        $cat_labels = [
            'avatar_frame' => __('Avatar Frame', 'default'),
            'nameplate_kit' => __('Nameplate Kit', 'default'),
            'profile_backdrop' => __('Profile Backdrop', 'default'),
            'badge' => __('Badge', 'default'),
        ];
        $cos_url = home_url('/cosmetics/');
        ob_start();
        ?>
        <div class="hw-story-support__card hw-story-cosmetics-shelf" data-hw-story-cosmetics>
            <div class="hw-story-cosmetics-shelf__head">
                <div>
                    <strong class="hw-story-cosmetics-shelf__title"><?php esc_html_e('Support this Story — Official Cosmetics', 'default'); ?></strong>
                    <span class="hw-story-cosmetics-shelf__sub"><?php esc_html_e('70% of every Ember goes straight to the author.', 'default'); ?></span>
                </div>
                <a class="hw-story-cosmetics-shelf__all" href="<?php echo esc_url($cos_url); ?>"><?php esc_html_e('Cosmetics Shop', 'default'); ?></a>
            </div>
            <div class="hw-story-cosmetics-shelf__list">
                <?php foreach ($items as $item) :
                    $iid = (int) ($item['id'] ?? 0);
                    $owned = !empty($owned_map[$iid]);
                    $price = (int) ($item['price'] ?? 0);
                    $cat = sanitize_key((string) ($item['category'] ?? 'avatar_frame'));
                    $img = (string) ($item['image_url'] ?? ($item['asset_url'] ?? ''));
                    ?>
                    <article class="hw-story-cos-card" data-hw-story-cos-id="<?php echo esc_attr((string) $iid); ?>">
                        <div class="hw-story-cos-card__thumb" aria-hidden="true">
                            <?php if ($img !== '') : ?>
                                <img src="<?php echo esc_url($img); ?>" alt="" width="48" height="48" loading="lazy" decoding="async" />
                            <?php else : ?>
                                <span class="hw-story-cos-card__glyph">&#10022;</span>
                            <?php endif; ?>
                        </div>
                        <div class="hw-story-cos-card__meta">
                            <b><?php echo esc_html((string) ($item['name'] ?? '')); ?></b>
                            <span><?php echo esc_html(($cat_labels[$cat] ?? ucfirst($cat)) . ' · ' . number_format_i18n($price) . ' ' . __('Embers', 'default')); ?></span>
                        </div>
                        <div class="hw-story-cos-card__act">
                            <?php if ($owned) : ?>
                                <a class="cbtn sm" href="<?php echo esc_url($cos_url . '#inventory'); ?>"><?php esc_html_e('Owned · Equip', 'default'); ?></a>
                            <?php else : ?>
                                <a class="cbtn pri sm" href="<?php echo esc_url(add_query_arg('highlight', $iid, $cos_url)); ?>"><?php echo esc_html(sprintf(__('Get · %s EMB', 'default'), number_format_i18n($price))); ?></a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
