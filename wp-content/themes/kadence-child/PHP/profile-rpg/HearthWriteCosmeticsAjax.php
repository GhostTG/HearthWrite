<?php
/**
 * Cosmetics shop / inventory AJAX handlers.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_cosmetics_ajax_require')) {
    /**
     * @return int User id
     */
    function hw_cosmetics_ajax_require() {
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
        }
        return get_current_user_id();
    }
}

if (!function_exists('hw_cosmetics_ajax_balances')) {
    /** @return array{embers:int,wisps:int} */
    function hw_cosmetics_ajax_balances($user_id) {
        $embers = function_exists('hw_embers_balance') ? (int) hw_embers_balance($user_id) : 0;
        $wisps = function_exists('hw_wisps_balance') ? (int) hw_wisps_balance($user_id) : 0;
        return ['embers' => $embers, 'wisps' => $wisps];
    }
}

if (!function_exists('hw_cosmetics_ajax_shop_handler')) {
    /**
     * Public + signed-in Cosmetics Shop catalog/filter endpoint.
     */
    function hw_cosmetics_ajax_shop_handler() {
        check_ajax_referer('hw_story_nonce', 'nonce');
        $args = [
            'category' => isset($_POST['category']) ? sanitize_key(wp_unslash((string) $_POST['category'])) : '',
            'rarity' => isset($_POST['rarity']) ? sanitize_key(wp_unslash((string) $_POST['rarity'])) : '',
            'currency' => isset($_POST['currency']) ? sanitize_key(wp_unslash((string) $_POST['currency'])) : '',
            'sort' => isset($_POST['sort']) ? sanitize_key(wp_unslash((string) $_POST['sort'])) : 'rarity',
        ];
        $min_price_raw = isset($_POST['min_price']) ? sanitize_text_field(wp_unslash((string) $_POST['min_price'])) : '';
        if ($min_price_raw !== '') {
            $args['min_price'] = absint($min_price_raw);
        }
        $max_price_raw = isset($_POST['max_price']) ? sanitize_text_field(wp_unslash((string) $_POST['max_price'])) : '';
        if ($max_price_raw !== '') {
            $args['max_price'] = absint($max_price_raw);
        }
        $uid = is_user_logged_in() ? get_current_user_id() : 0;
        $owned_map = ($uid > 0 && function_exists('hw_cosmetics_user_owned_map'))
            ? hw_cosmetics_user_owned_map($uid)
            : [];
        $items = function_exists('hw_cosmetics_shop_list_for_hub')
            ? hw_cosmetics_shop_list_for_hub($uid, $args)
            : hw_cosmetics_shop_list($args);
        foreach ($items as &$item) {
            if (($item['kind'] ?? '') === 'pack' || ($item['kind'] ?? '') === 'room_theme') {
                continue;
            }
            $iid = (int) ($item['id'] ?? 0);
            $item['owned'] = $uid > 0 && !empty($owned_map[$iid]);
        }
        unset($item);
        wp_send_json_success([
            'items' => $items,
            'balances' => $uid > 0 ? hw_cosmetics_ajax_balances($uid) : ['embers' => 0, 'wisps' => 0],
            'seasons' => hw_cosmetics_active_seasons(),
        ]);
    }
}
add_action('wp_ajax_hw_cosmetics_shop', 'hw_cosmetics_ajax_shop_handler');
add_action('wp_ajax_nopriv_hw_cosmetics_shop', 'hw_cosmetics_ajax_shop_handler');

add_action('wp_ajax_hw_cosmetics_inventory', static function () {
    $uid = hw_cosmetics_ajax_require();
    wp_send_json_success([
        'items' => function_exists('hw_cosmetics_inventory_list_for_hub')
            ? hw_cosmetics_inventory_list_for_hub($uid)
            : hw_cosmetics_inventory_list($uid),
        'equipped' => hw_cosmetics_equipped_map($uid),
        'pack' => function_exists('hw_cosmetic_pack_get') ? hw_cosmetic_pack_get($uid) : '',
        'balances' => hw_cosmetics_ajax_balances($uid),
    ]);
});

add_action('wp_ajax_hw_cosmetics_purchase', static function () {
    $uid = hw_cosmetics_ajax_require();
    $item_id = isset($_POST['item_id']) ? absint($_POST['item_id']) : 0;
    $result = hw_cosmetics_purchase($uid, $item_id);
    if (empty($result['ok'])) {
        wp_send_json_error([
            'message' => (string) ($result['message'] ?? __('Purchase failed.', 'default')),
            'balances' => hw_cosmetics_ajax_balances($uid),
            'shortfall' => (int) ($result['shortfall'] ?? 0),
            'required_embers' => (int) ($result['required_embers'] ?? 0),
        ]);
    }
    wp_send_json_success([
        'item' => $result['item'] ?? hw_cosmetics_get_item($item_id),
        'balances' => hw_cosmetics_ajax_balances($uid),
        'inventory' => function_exists('hw_cosmetics_inventory_list_for_hub')
            ? hw_cosmetics_inventory_list_for_hub($uid)
            : hw_cosmetics_inventory_list($uid),
    ]);
});

add_action('wp_ajax_hw_cosmetics_purchase_pack', static function () {
    $uid = hw_cosmetics_ajax_require();
    $pack_id = isset($_POST['pack_id']) ? sanitize_key(wp_unslash((string) $_POST['pack_id'])) : '';
    $result = function_exists('hw_cosmetics_purchase_pack')
        ? hw_cosmetics_purchase_pack($uid, $pack_id)
        : ['ok' => false, 'message' => __('Bundle purchase unavailable.', 'default')];
    if (empty($result['ok'])) {
        wp_send_json_error([
            'message' => (string) ($result['message'] ?? __('Purchase failed.', 'default')),
            'balances' => hw_cosmetics_ajax_balances($uid),
            'shortfall' => (int) ($result['shortfall'] ?? 0),
            'required_embers' => (int) ($result['required_embers'] ?? 0),
        ]);
    }
    wp_send_json_success([
        'pack_id' => $pack_id,
        'balances' => hw_cosmetics_ajax_balances($uid),
        'inventory' => function_exists('hw_cosmetics_inventory_list_for_hub')
            ? hw_cosmetics_inventory_list_for_hub($uid)
            : hw_cosmetics_inventory_list($uid),
    ]);
});

add_action('wp_ajax_hw_cosmetics_gift', static function () {
    $uid = hw_cosmetics_ajax_require();
    $item_id = isset($_POST['item_id']) ? absint(wp_unslash((string) $_POST['item_id'])) : 0;
    $pack_id = isset($_POST['pack_id']) ? sanitize_key(wp_unslash((string) $_POST['pack_id'])) : '';
    $recipient_id = isset($_POST['recipient_id']) ? absint(wp_unslash((string) $_POST['recipient_id'])) : 0;
    $note = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash((string) $_POST['note'])) : '';
    if ($pack_id !== '' && function_exists('hw_cosmetics_gift_pack')) {
        $result = hw_cosmetics_gift_pack($uid, $recipient_id, $pack_id, $note);
    } elseif ($item_id > 0 && function_exists('hw_cosmetics_gift_item')) {
        $result = hw_cosmetics_gift_item($uid, $recipient_id, $item_id, $note);
    } else {
        $result = ['ok' => false, 'message' => __('Select an item or bundle to gift.', 'default')];
    }
    if (empty($result['ok'])) {
        wp_send_json_error([
            'message' => (string) ($result['message'] ?? __('Gift failed.', 'default')),
            'balances' => hw_cosmetics_ajax_balances($uid),
            'shortfall' => (int) ($result['shortfall'] ?? 0),
            'required_embers' => (int) ($result['required_embers'] ?? 0),
        ]);
    }
    wp_send_json_success([
        'message' => (string) ($result['message'] ?? __('Gift sent!', 'default')),
        'balances' => hw_cosmetics_ajax_balances($uid),
    ]);
});

add_action('wp_ajax_hw_cosmetics_equip', static function () {
    $uid = hw_cosmetics_ajax_require();
    $item_id = isset($_POST['item_id']) ? absint($_POST['item_id']) : 0;
    $result = hw_cosmetics_equip($uid, $item_id);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => (string) ($result['message'] ?? __('Could not equip.', 'default'))]);
    }
    wp_send_json_success([
        'equipped' => hw_cosmetics_equipped_map($uid),
        'pack' => function_exists('hw_cosmetic_pack_get') ? hw_cosmetic_pack_get($uid) : '',
        'inventory' => function_exists('hw_cosmetics_inventory_list_for_hub')
            ? hw_cosmetics_inventory_list_for_hub($uid)
            : hw_cosmetics_inventory_list($uid),
    ]);
});

add_action('wp_ajax_hw_cosmetics_equip_pack', static function () {
    $uid = hw_cosmetics_ajax_require();
    $pack_id = isset($_POST['pack_id']) ? sanitize_key(wp_unslash((string) $_POST['pack_id'])) : '';
    $result = function_exists('hw_cosmetics_equip_pack')
        ? hw_cosmetics_equip_pack($uid, $pack_id)
        : ['ok' => false, 'message' => __('Could not equip.', 'default')];
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => (string) ($result['message'] ?? __('Could not equip.', 'default'))]);
    }
    wp_send_json_success([
        'equipped' => hw_cosmetics_equipped_map($uid),
        'pack' => function_exists('hw_cosmetic_pack_get') ? hw_cosmetic_pack_get($uid) : '',
        'inventory' => function_exists('hw_cosmetics_inventory_list_for_hub')
            ? hw_cosmetics_inventory_list_for_hub($uid)
            : hw_cosmetics_inventory_list($uid),
    ]);
});

add_action('wp_ajax_hw_cosmetics_unequip', static function () {
    $uid = hw_cosmetics_ajax_require();
    $category = isset($_POST['category']) ? sanitize_key(wp_unslash((string) $_POST['category'])) : '';
    $result = hw_cosmetics_unequip($uid, $category);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => (string) ($result['message'] ?? __('Could not unequip.', 'default'))]);
    }
    wp_send_json_success([
        'equipped' => hw_cosmetics_equipped_map($uid),
        'pack' => function_exists('hw_cosmetic_pack_get') ? hw_cosmetic_pack_get($uid) : '',
        'inventory' => function_exists('hw_cosmetics_inventory_list_for_hub')
            ? hw_cosmetics_inventory_list_for_hub($uid)
            : hw_cosmetics_inventory_list($uid),
    ]);
});

add_action('wp_ajax_hw_cosmetics_showcase_set', static function () {
    $uid = hw_cosmetics_ajax_require();
    $raw = isset($_POST['item_ids'])
        ? (is_array($_POST['item_ids'])
            ? array_map('absint', wp_unslash($_POST['item_ids']))
            : sanitize_text_field(wp_unslash((string) $_POST['item_ids'])))
        : [];
    if (is_string($raw)) {
        $decoded = json_decode($raw, true);
        $raw = is_array($decoded) ? $decoded : preg_split('/\s*,\s*/', $raw);
    }
    if (!is_array($raw)) {
        $raw = [];
    }
    $ids = array_map('absint', $raw);
    $result = hw_cosmetics_showcase_set($uid, $ids);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => (string) ($result['message'] ?? __('Could not update showcase.', 'default'))]);
    }
    wp_send_json_success([
        'showcase' => $result['showcase'] ?? hw_cosmetics_showcase_get($uid),
    ]);
});

add_action('wp_ajax_hw_cosmetics_loadout', static function () {
    $uid = hw_cosmetics_ajax_require();
    if (!function_exists('hw_cosmetics_loadout_snapshot')) {
        wp_send_json_error(['message' => __('Loadout unavailable.', 'default')]);
    }
    $snap = hw_cosmetics_loadout_snapshot($uid);
    if (function_exists('hw_cosmetics_part_prefs_get')) {
        $snap['part_prefs'] = hw_cosmetics_part_prefs_get($uid);
    }
    wp_send_json_success($snap);
});

add_action('wp_ajax_hw_cosmetics_toggle_part', static function () {
    $uid = hw_cosmetics_ajax_require();
    $category = isset($_POST['category']) ? sanitize_key(wp_unslash((string) $_POST['category'])) : '';
    $part = isset($_POST['part']) ? sanitize_key(wp_unslash((string) $_POST['part'])) : '';
    $enabled_raw = isset($_POST['enabled']) ? sanitize_text_field(wp_unslash((string) $_POST['enabled'])) : '1';
    $enabled = !in_array(strtolower($enabled_raw), ['0', 'false', 'off', ''], true);
    $result = function_exists('hw_cosmetics_toggle_part')
        ? hw_cosmetics_toggle_part($uid, $category, $part, $enabled)
        : ['ok' => false, 'message' => __('Part toggles unavailable.', 'default')];
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => (string) ($result['message'] ?? __('Could not toggle cosmetic part.', 'default'))]);
    }
    wp_send_json_success([
        'prefs' => $result['prefs'] ?? hw_cosmetics_part_prefs_get($uid),
    ]);
});

add_action('wp_ajax_hw_cosmetics_set_tile_style', static function () {
    $uid = hw_cosmetics_ajax_require();
    $box_key = isset($_POST['box_key']) ? sanitize_key(wp_unslash((string) $_POST['box_key'])) : '';
    $item_id = isset($_POST['item_id']) ? absint(wp_unslash((string) $_POST['item_id'])) : 0;
    $result = function_exists('hw_cosmetics_set_tile_style')
        ? hw_cosmetics_set_tile_style($uid, $box_key, $item_id)
        : ['ok' => false, 'message' => __('Tile style overrides unavailable.', 'default')];
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => (string) ($result['message'] ?? __('Could not update tile style.', 'default'))]);
    }
    wp_send_json_success([
        'prefs' => $result['prefs'] ?? hw_cosmetics_part_prefs_get($uid),
    ]);
});
