<?php
/**
 * Cosmetics Loadout & Slot Organizer — unified slot snapshot, conflict/override
 * resolution, live multi-surface visual preview, and mix-and-match renderer.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_cosmetics_loadout_slot_defs')) {
    /**
     * Ordered slot groups and metadata for the Loadout organizer.
     *
     * @return list<array<string,mixed>>
     */
    function hw_cosmetics_loadout_slot_defs() {
        return [
            [
                'group' => 'identity',
                'title' => __('Identity & Profile', 'default'),
                'slots' => [
                    [
                        'key' => 'theme_pack',
                        'label' => __('Theme Pack', 'default'),
                        'shop_category' => 'theme_pack',
                        'kind' => 'pack',
                        'rule' => __('Bundle · Supplies pack slots', 'default'),
                    ],
                    [
                        'key' => 'avatar_frame',
                        'label' => __('Avatar Frame', 'default'),
                        'shop_category' => 'avatar_frame',
                        'kind' => 'item',
                        'pack_part' => 'frame',
                        'rule' => __('1 active · Overrides pack frame', 'default'),
                    ],
                    [
                        'key' => 'username_fx',
                        'label' => __('Username Effect', 'default'),
                        'shop_category' => 'username_fx',
                        'kind' => 'item',
                        'pack_part' => 'username',
                        'rule' => __('1 active · Overrides pack name', 'default'),
                    ],
                    [
                        'key' => 'badge',
                        'label' => __('Profile Badge', 'default'),
                        'shop_category' => 'badge',
                        'kind' => 'item',
                        'pack_part' => 'badge',
                        'rule' => __('1 active · Overrides pack badge', 'default'),
                    ],
                    [
                        'key' => 'profile_banner',
                        'label' => __('Profile Banner', 'default'),
                        'shop_category' => 'profile_banner',
                        'kind' => 'item',
                        'pack_part' => 'atmosphere',
                        'rule' => __('1 active · Overrides pack banner', 'default'),
                    ],
                ],
            ],
            [
                'group' => 'room',
                'title' => __('Room & Atmosphere', 'default'),
                'slots' => [
                    [
                        'key' => 'room_theme',
                        'label' => __('Site Theme', 'default'),
                        'shop_category' => 'theme_pack',
                        'kind' => 'room_theme',
                        'rule' => __('Bundle · Sets all 5 room parts', 'default'),
                    ],
                    [
                        'key' => 'theme_palette',
                        'label' => __('Color Palette', 'default'),
                        'shop_category' => 'theme_pack',
                        'kind' => 'theme_part',
                        'part_key' => 'palette',
                        'rule' => __('1 active · Overrides theme palette', 'default'),
                    ],
                    [
                        'key' => 'bg_texture',
                        'label' => __('Wall Texture', 'default'),
                        'shop_category' => 'bg_texture',
                        'kind' => 'theme_part',
                        'part_key' => 'pattern',
                        'rule' => __('1 active · Overrides theme wall', 'default'),
                    ],
                    [
                        'key' => 'shelf_material',
                        'label' => __('Shelf Material', 'default'),
                        'shop_category' => 'shelf_material',
                        'kind' => 'theme_part',
                        'part_key' => 'shelf',
                        'rule' => __('1 active · Overrides theme shelves', 'default'),
                    ],
                    [
                        'key' => 'window_scene',
                        'label' => __('Window Scene', 'default'),
                        'shop_category' => 'window_scene',
                        'kind' => 'theme_part',
                        'part_key' => 'window',
                        'rule' => __('1 active · Overrides theme window', 'default'),
                    ],
                    [
                        'key' => 'ledge_prop',
                        'label' => __('Ledge Prop', 'default'),
                        'shop_category' => 'ledge_prop',
                        'kind' => 'theme_part',
                        'part_key' => 'prop',
                        'rule' => __('1 active · Overrides theme prop', 'default'),
                    ],
                ],
            ],
            [
                'group' => 'reader_studio',
                'title' => __('Reader & Studio', 'default'),
                'slots' => [
                    [
                        'key' => 'reader_divider',
                        'label' => __('Chapter Divider', 'default'),
                        'shop_category' => 'reader_divider',
                        'kind' => 'item',
                        'pack_part' => 'divider',
                        'rule' => __('1 active · Overrides pack divider', 'default'),
                    ],
                    [
                        'key' => 'reader_paper',
                        'label' => __('Reader Paper', 'default'),
                        'shop_category' => 'reader_paper',
                        'kind' => 'item',
                        'rule' => __('1 active · Independent', 'default'),
                    ],
                    [
                        'key' => 'typing_fx',
                        'label' => __('Typing Effects', 'default'),
                        'shop_category' => 'typing_fx',
                        'kind' => 'item',
                        'rule' => __('1 active · Independent', 'default'),
                    ],
                    [
                        'key' => 'action_fx',
                        'label' => __('Action Effects', 'default'),
                        'shop_category' => 'action_fx',
                        'kind' => 'item',
                        'rule' => __('1 active · Independent', 'default'),
                    ],
                ],
            ],
        ];
    }
}

if (!function_exists('hw_cosmetics_loadout_cursor_labels')) {
    /** @return array<string,string> */
    function hw_cosmetics_loadout_cursor_labels() {
        return [
            'off' => __('Off', 'default'),
            'activities' => __('Activities', 'default'),
            'studio' => __('Studio', 'default'),
            'everywhere' => __('Everywhere', 'default'),
        ];
    }
}

if (!function_exists('hw_cosmetics_loadout_snapshot')) {
    /**
     * Full resolved loadout snapshot for the visual preview & slot organizer.
     *
     * @param int $user_id
     * @return array<string,mixed>
     */
    function hw_cosmetics_loadout_snapshot($user_id) {
        $uid = absint($user_id);
        $user = $uid > 0 ? get_userdata($uid) : null;
        $display_name = $user ? (string) $user->display_name : __('Reader', 'default');
        $avatar_url = $uid > 0 ? (string) get_avatar_url($uid, ['size' => 160]) : '';

        $equipped = function_exists('hw_cosmetics_equipped_map') ? hw_cosmetics_equipped_map($uid) : [];
        $inventory = function_exists('hw_cosmetics_inventory_list_for_hub')
            ? hw_cosmetics_inventory_list_for_hub($uid)
            : (function_exists('hw_cosmetics_inventory_list') ? hw_cosmetics_inventory_list($uid) : []);
        $active_pack = function_exists('hw_cosmetic_pack_resolve') ? hw_cosmetic_pack_resolve($uid) : null;
        $active_pack_id = is_array($active_pack) ? (string) ($active_pack['id'] ?? '') : '';
        $active_pack_title = is_array($active_pack) ? (string) ($active_pack['title'] ?? $active_pack_id) : '';

        $room_catalog = function_exists('hw_ui_theme_owned_catalog')
            ? hw_ui_theme_owned_catalog($uid)
            : (function_exists('hw_ui_theme_catalog') ? hw_ui_theme_catalog() : []);
        $active_room_key = function_exists('hw_ui_theme_get') ? hw_ui_theme_get($uid) : 'ember';
        $active_room = $room_catalog[$active_room_key] ?? null;
        $active_room_label = is_array($active_room) ? (string) ($active_room['label'] ?? $active_room_key) : $active_room_key;
        $room_parts_raw = function_exists('hw_ui_theme_parts_get') ? hw_ui_theme_parts_get($uid) : [];
        $room_parts_resolved = function_exists('hw_ui_theme_parts_resolved')
            ? hw_ui_theme_parts_resolved($uid, $active_room_key)
            : [];
        $room_part_labels = function_exists('hw_ui_theme_part_keys') ? hw_ui_theme_part_keys() : [];
        $room_part_items = function_exists('hw_ui_theme_part_items') ? hw_ui_theme_part_items() : [];

        $cursor_scope = function_exists('hw_cursor_fx_scope_get') ? hw_cursor_fx_scope_get($uid) : 'activities';
        $cursor_labels = hw_cosmetics_loadout_cursor_labels();

        /* Track which Site Theme parts are overridden by a different theme */
        $room_overrides = [];
        foreach ($room_part_labels as $pk => $plabel) {
            $eff = (string) ($room_parts_resolved[$pk] ?? $active_room_key);
            if ($eff !== $active_room_key) {
                $room_overrides[$pk] = [
                    'part_label' => $plabel,
                    'item_name' => (string) ($room_part_items[$eff][$pk] ?? ucfirst($eff)),
                ];
            }
        }

        /* Index owned items by slot key */
        $owned_by_slot = [];
        $owned_packs = [];
        foreach ($inventory as $it) {
            $is_pack_item = (($it['kind'] ?? '') === 'pack') || !empty($it['pack_id']);
            if ($is_pack_item && ($it['kind'] ?? '') !== 'room_theme') {
                $owned_packs[] = [
                    'id' => 0,
                    'pack_id' => (string) ($it['pack_id'] ?? ''),
                    'name' => (string) ($it['name'] ?? ''),
                    'rarity' => (string) ($it['rarity'] ?? 'common'),
                    'frame_url' => (string) ($it['frame_url'] ?? ''),
                    'badge_url' => (string) ($it['badge_url'] ?? ''),
                    'theme_url' => (string) ($it['theme_url'] ?? ''),
                    'frame_scale' => 1.72,
                    'equipped' => ((string) ($it['pack_id'] ?? '') === $active_pack_id),
                ];
                continue;
            }
            $cat = sanitize_key((string) ($it['category'] ?? ''));
            if ($cat === 'username_effect') {
                $cat = 'username_fx';
            } elseif ($cat === 'banner') {
                $cat = 'profile_banner';
            } elseif ($cat === 'border') {
                $cat = 'avatar_frame';
            }
            if ($cat === '') {
                continue;
            }
            $img = (string) ($it['frame_url'] ?? ($it['meta']['image_url'] ?? ''));
            $owned_by_slot[$cat][] = [
                'id' => (int) ($it['id'] ?? 0),
                'slug' => (string) ($it['slug'] ?? ''),
                'name' => (string) ($it['name'] ?? ''),
                'category' => (string) ($it['category'] ?? $cat),
                'rarity' => (string) ($it['rarity'] ?? 'common'),
                'asset_key' => (string) ($it['asset_key'] ?? ''),
                'image_url' => $img,
                'frame_scale' => !empty($it['meta']['frame_scale']) ? (float) $it['meta']['frame_scale'] : 1.72,
                'equipped' => !empty($it['equipped']),
            ];
        }

        /* Determine which pack parts are overridden by standalone slots */
        $slot_aliases = [
            'avatar_frame' => ['avatar_frame', 'border'],
            'username_fx' => ['username_fx', 'username_effect'],
            'badge' => ['badge'],
            'profile_banner' => ['profile_banner', 'banner'],
            'reader_divider' => ['reader_divider'],
        ];
        $find_equipped = static function (string $slot_key) use ($equipped, $slot_aliases) {
            $keys = $slot_aliases[$slot_key] ?? [$slot_key];
            foreach ($keys as $k) {
                if (!empty($equipped[$k])) {
                    return $equipped[$k];
                }
            }
            return null;
        };

        $pack_overrides = [];
        $pack_part_map = [
            'avatar_frame' => ['part' => 'frame', 'label' => __('Frame', 'default')],
            'username_fx' => ['part' => 'username', 'label' => __('Name', 'default')],
            'badge' => ['part' => 'badge', 'label' => __('Badge', 'default')],
            'profile_banner' => ['part' => 'atmosphere', 'label' => __('Banner', 'default')],
            'reader_divider' => ['part' => 'divider', 'label' => __('Divider', 'default')],
        ];
        if (is_array($active_pack)) {
            foreach ($pack_part_map as $sk => $pm) {
                if (empty($active_pack[$pm['part']])) {
                    continue;
                }
                $eq = $find_equipped($sk);
                if ($eq) {
                    $pack_overrides[$sk] = [
                        'slot_label' => $pm['label'],
                        'item_name' => (string) ($eq['name'] ?? ''),
                    ];
                }
            }
        }

        /* Build structured groups & slots */
        $groups = [];
        $active_count = 0;
        foreach (hw_cosmetics_loadout_slot_defs() as $gdef) {
            $g_slots = [];
            foreach ($gdef['slots'] as $sdef) {
                $key = (string) $sdef['key'];
                $kind = (string) $sdef['kind'];
                $state = 'empty';
                $active_name = __('None', 'default');
                $active_id = 0;
                $active_key = '';
                $active_img = '';
                $active_rarity = '';
                $active_scale = 1.72;
                $active_swatch = [];
                $source_label = __('Empty', 'default');
                $conflict_note = '';
                $options = [];
                $can_unequip = false;
                $unequip_cat = $key;
                $part_key = (string) ($sdef['part_key'] ?? '');

                if ($kind === 'pack') {
                    $options = $owned_packs;
                    if (is_array($active_pack) && $active_pack_id !== '') {
                        $state = 'equipped';
                        $active_name = $active_pack_title;
                        $active_key = $active_pack_id;
                        $active_img = (string) ($active_pack['frame']['url'] ?? '');
                        $active_rarity = (string) ($active_pack['rarity'] ?? 'legendary');
                        $source_label = __('Equipped', 'default');
                        $can_unequip = true;
                        $unequip_cat = 'pack';
                        $active_count++;
                        if ($pack_overrides !== []) {
                            $ov_parts = [];
                            foreach ($pack_overrides as $ov) {
                                $ov_parts[] = $ov['slot_label'] . ' → ' . $ov['item_name'];
                            }
                            $conflict_note = sprintf(
                                /* translators: %s: overridden pack parts */
                                __('Overridden: %s', 'default'),
                                implode(', ', $ov_parts)
                            );
                        }
                    }
                } elseif ($kind === 'room_theme') {
                    foreach ($room_catalog as $tkey => $tinfo) {
                        $options[] = [
                            'key' => (string) $tkey,
                            'name' => (string) ($tinfo['label'] ?? $tkey),
                            'window_url' => (string) ($tinfo['window_url'] ?? ''),
                            'swatch' => is_array($tinfo['swatch'] ?? null) ? $tinfo['swatch'] : [],
                            'equipped' => ($tkey === $active_room_key),
                        ];
                    }
                    $state = 'equipped';
                    $active_name = $active_room_label;
                    $active_key = $active_room_key;
                    $active_img = is_array($active_room) ? (string) ($active_room['window_url'] ?? '') : '';
                    $active_swatch = is_array($active_room['swatch'] ?? null) ? $active_room['swatch'] : [];
                    $source_label = __('Active', 'default');
                    $active_count++;
                    if ($room_overrides !== []) {
                        $ov_list = [];
                        foreach ($room_overrides as $ov) {
                            $ov_list[] = $ov['part_label'];
                        }
                        $conflict_note = sprintf(
                            /* translators: %s: overridden room parts */
                            __('Custom parts: %s', 'default'),
                            implode(', ', $ov_list)
                        );
                    }
                } elseif ($kind === 'theme_part' && $part_key !== '') {
                    $eff_theme = (string) ($room_parts_resolved[$part_key] ?? $active_room_key);
                    $is_override = ($eff_theme !== $active_room_key);
                    foreach ($room_catalog as $tkey => $tinfo) {
                        $options[] = [
                            'key' => (string) $tkey,
                            'part_key' => $part_key,
                            'name' => (string) ($room_part_items[$tkey][$part_key] ?? ($tinfo['label'] ?? $tkey)),
                            'theme_label' => (string) ($tinfo['label'] ?? $tkey),
                            'window_url' => ($part_key === 'window') ? (string) ($tinfo['window_url'] ?? '') : '',
                            'swatch' => is_array($tinfo['swatch'] ?? null) ? $tinfo['swatch'] : [],
                            'equipped' => ($tkey === $eff_theme),
                        ];
                    }
                    $state = $is_override ? 'override' : 'pack';
                    $active_name = (string) ($room_part_items[$eff_theme][$part_key] ?? ucfirst($eff_theme));
                    $active_key = $eff_theme;
                    $eff_info = $room_catalog[$eff_theme] ?? [];
                    $active_img = ($part_key === 'window') ? (string) ($eff_info['window_url'] ?? '') : '';
                    $active_swatch = is_array($eff_info['swatch'] ?? null) ? $eff_info['swatch'] : [];
                    $source_label = $is_override
                        ? __('Overrides Theme', 'default')
                        : sprintf(/* translators: %s: site theme name */ __('From %s', 'default'), $active_room_label);
                    $can_unequip = $is_override;
                    $unequip_cat = 'theme_part:' . $part_key;
                    $active_count++;
                    if ($is_override) {
                        $conflict_note = sprintf(
                            /* translators: %s: site theme name */
                            __('Replaces %s part', 'default'),
                            $active_room_label
                        );
                    }
                } else {
                    $options = $owned_by_slot[$key] ?? [];
                    $eq = $find_equipped($key);
                    $pack_part = (string) ($sdef['pack_part'] ?? '');
                    $pack_supplies = is_array($active_pack) && $pack_part !== '' && !empty($active_pack[$pack_part]);

                    if ($eq) {
                        $state = $pack_supplies ? 'override' : 'equipped';
                        $active_name = (string) ($eq['name'] ?? '');
                        $active_id = (int) ($eq['id'] ?? 0);
                        $active_key = (string) ($eq['asset_key'] ?? '');
                        $active_img = (string) ($eq['frame_url'] ?? ($eq['meta']['image_url'] ?? ''));
                        $active_rarity = (string) ($eq['rarity'] ?? 'common');
                        $active_scale = !empty($eq['meta']['frame_scale']) ? (float) $eq['meta']['frame_scale'] : 1.72;
                        $source_label = $pack_supplies ? __('Overrides Pack', 'default') : __('Equipped', 'default');
                        $can_unequip = true;
                        $unequip_cat = (string) ($eq['category'] ?? $key);
                        $active_count++;
                        if ($pack_supplies) {
                            $conflict_note = sprintf(
                                /* translators: %s: pack title */
                                __('Replaces %s slot', 'default'),
                                $active_pack_title
                            );
                        }
                    } elseif ($pack_supplies) {
                        $pinfo = (array) $active_pack[$pack_part];
                        $state = 'pack';
                        $active_name = (string) ($pinfo['label'] ?? $active_pack_title);
                        $active_key = (string) ($pinfo['effect'] ?? $active_pack_id);
                        $active_img = (string) ($pinfo['url'] ?? '');
                        $active_rarity = (string) ($active_pack['rarity'] ?? 'legendary');
                        $source_label = sprintf(
                            /* translators: %s: pack title */
                            __('From %s', 'default'),
                            $active_pack_title
                        );
                        $active_count++;
                    }
                }

                $g_slots[] = [
                    'key' => $key,
                    'label' => (string) $sdef['label'],
                    'kind' => $kind,
                    'part_key' => $part_key,
                    'shop_category' => (string) ($sdef['shop_category'] ?? ''),
                    'rule' => (string) ($sdef['rule'] ?? ''),
                    'state' => $state,
                    'source_label' => $source_label,
                    'conflict_note' => $conflict_note,
                    'active_name' => $active_name,
                    'active_id' => $active_id,
                    'active_key' => $active_key,
                    'active_img' => $active_img,
                    'active_rarity' => $active_rarity,
                    'active_scale' => $active_scale,
                    'active_swatch' => $active_swatch,
                    'can_unequip' => $can_unequip,
                    'unequip_cat' => $unequip_cat,
                    'owned_count' => count($options),
                    'options' => $options,
                ];
            }
            $groups[] = [
                'group' => (string) $gdef['group'],
                'title' => (string) $gdef['title'],
                'slots' => $g_slots,
            ];
        }

        /* Resolved live preview assets */
        $frame_html = function_exists('hw_cosmetics_render_frame') ? hw_cosmetics_render_frame($uid) : '';
        $badge_html = function_exists('hw_cosmetics_render_badge') ? hw_cosmetics_render_badge($uid) : '';
        $uname_fx = function_exists('hw_cosmetics_username_effect') ? hw_cosmetics_username_effect($uid) : '';
        $banner_eq = $find_equipped('profile_banner');
        $banner_url = ($banner_eq && !empty($banner_eq['meta']['image_url']))
            ? (string) $banner_eq['meta']['image_url']
            : (is_array($active_pack) ? (string) ($active_pack['atmosphere']['url'] ?? '') : '');
        $divider_eq = $find_equipped('reader_divider');
        $divider_url = ($divider_eq && !empty($divider_eq['meta']['image_url']))
            ? (string) $divider_eq['meta']['image_url']
            : (is_array($active_pack) ? (string) ($active_pack['divider']['url'] ?? '') : '');
        $divider_name = $divider_eq
            ? (string) ($divider_eq['name'] ?? '')
            : (is_array($active_pack) && !empty($active_pack['divider']['label']) ? (string) $active_pack['divider']['label'] : __('Default ornament', 'default'));
        $divider_key = $divider_eq
            ? sanitize_key((string) ($divider_eq['asset_key'] ?? ''))
            : (is_array($active_pack) && !empty($active_pack['divider']) ? $active_pack_id : '');

        $paper_eq = $find_equipped('reader_paper');
        $paper_key = $paper_eq ? sanitize_key((string) ($paper_eq['asset_key'] ?? '')) : '';
        $paper_name = $paper_eq ? (string) ($paper_eq['name'] ?? '') : __('Clay Parchment', 'default');

        $typing_eq = $find_equipped('typing_fx');
        $typing_key = $typing_eq ? sanitize_key((string) ($typing_eq['asset_key'] ?? '')) : '';
        $typing_name = $typing_eq ? (string) ($typing_eq['name'] ?? '') : __('Ember Sparks', 'default');

        $action_eq = $find_equipped('action_fx');
        $action_key = $action_eq ? sanitize_key((string) ($action_eq['asset_key'] ?? '')) : '';
        $action_name = $action_eq ? (string) ($action_eq['name'] ?? '') : __('Default', 'default');

        $cursor_descriptions = [
            'off' => __('Cursor sparks paused across the site.', 'default'),
            'activities' => __('Ember sparks active in Solo Studio & Craft Studies.', 'default'),
            'studio' => __('Ember sparks active across Studio & Author Dashboard.', 'default'),
            'everywhere' => __('Ember sparks active on every page as you move and click.', 'default'),
        ];

        $win_theme_key = (string) ($room_parts_resolved['window'] ?? $active_room_key);
        $win_url = (string) ($room_catalog[$win_theme_key]['window_url'] ?? '');
        $resolved_part_names = [];
        foreach ($room_part_labels as $pk => $plabel) {
            $eff = (string) ($room_parts_resolved[$pk] ?? $active_room_key);
            $resolved_part_names[$pk] = [
                'label' => $plabel,
                'theme' => $eff,
                'name' => (string) ($room_part_items[$eff][$pk] ?? ucfirst($eff)),
                'override' => ($eff !== $active_room_key),
            ];
        }

        return [
            'user' => [
                'name' => $display_name,
                'avatar' => $avatar_url,
            ],
            'active_count' => $active_count,
            'pack_id' => $active_pack_id,
            'pack_title' => $active_pack_title,
            'room_theme' => [
                'key' => $active_room_key,
                'label' => $active_room_label,
                'window_url' => $win_url,
                'swatch' => is_array($active_room['swatch'] ?? null) ? $active_room['swatch'] : [],
                'parts' => $room_parts_raw,
                'resolved' => $room_parts_resolved,
                'part_names' => $resolved_part_names,
                'part_labels' => $room_part_labels,
            ],
            'cursor_fx' => [
                'scope' => $cursor_scope,
                'label' => $cursor_labels[$cursor_scope] ?? ucfirst($cursor_scope),
                'description' => $cursor_descriptions[$cursor_scope] ?? $cursor_descriptions['activities'],
                'labels' => $cursor_labels,
                'descriptions' => $cursor_descriptions,
            ],
            'preview' => [
                'frame_html' => $frame_html,
                'badge_html' => $badge_html,
                'username_effect' => $uname_fx,
                'banner_url' => $banner_url,
                'divider_url' => $divider_url,
                'divider_name' => $divider_name,
                'divider_key' => $divider_key,
                'paper_key' => $paper_key,
                'paper_name' => $paper_name,
                'typing_key' => $typing_key,
                'typing_name' => $typing_name,
                'action_key' => $action_key,
                'action_name' => $action_name,
            ],
            'groups' => $groups,
        ];
    }
}

if (!function_exists('hw_cosmetics_render_loadout_panel')) {
    /**
     * Render the full Cosmetic Loadout & Slot Organizer panel.
     *
     * @param int $user_id
     * @return string
     */
    function hw_cosmetics_render_loadout_panel($user_id) {
        $snap = hw_cosmetics_loadout_snapshot($user_id);
        $user = $snap['user'];
        $pv = $snap['preview'];
        $room = $snap['room_theme'];
        $cursor = $snap['cursor_fx'];
        $pack_class = $snap['pack_id'] !== '' ? ' hw-cosmetic-pack hw-cosmetic-pack--' . sanitize_html_class($snap['pack_id']) : '';

        ob_start();
        ?>
        <div class="m2c-loadout" data-hw-loadout-root>
            <section class="lib-slab m2c-stage" aria-label="<?php esc_attr_e('Applied Cosmetics Preview', 'default'); ?>">
                <header class="csh">
                    <h2 class="cst"><?php esc_html_e('Applied Look', 'default'); ?></h2>
                    <div class="cshr">
                        <span class="clay-pill lib-count" data-hw-loadout-count><?php echo esc_html(sprintf(__('%d active', 'default'), (int) $snap['active_count'])); ?></span>
                        <a class="clay-pill section-link" href="<?php echo esc_url(home_url('/profile/')); ?>"><?php esc_html_e('View Profile', 'default'); ?></a>
                    </div>
                </header>

                <div class="m2c-stage__grid">
                    <div class="md-well m2c-stage__card m2c-stage__identity<?php echo esc_attr($pack_class); ?>" data-hw-stage-identity>
                        <div class="m2c-stage__banner" data-hw-stage-banner<?php echo $pv['banner_url'] !== '' ? '' : ' data-empty="1"'; ?>>
                            <?php if ($pv['banner_url'] !== '') : ?>
                                <img src="<?php echo esc_url($pv['banner_url']); ?>" alt="" loading="lazy" decoding="async" />
                            <?php else : ?>
                                <span class="m2c-stage__banner-empty"><?php esc_html_e('Default banner', 'default'); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="m2c-stage__hero-row">
                            <span class="m2c-stage__av-wrap" data-hw-stage-av-lg>
                                <img class="hw-profile__avatar m2c-stage__av" src="<?php echo esc_url($user['avatar']); ?>" alt="" width="84" height="84" loading="lazy" decoding="async" />
                                <?php echo $pv['frame_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            </span>
                            <div class="m2c-stage__id-meta">
                                <div class="m2c-stage__name" data-hw-stage-name>
                                    <?php if ($pv['username_effect'] !== '') : ?>
                                        <span class="hw-uname--<?php echo esc_attr(sanitize_html_class($pv['username_effect'])); ?>"><?php echo esc_html($user['name']); ?></span>
                                    <?php else : ?>
                                        <span><?php echo esc_html($user['name']); ?></span>
                                    <?php endif; ?>
                                    <?php echo $pv['badge_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                </div>
                                <div class="m2c-stage__comment" aria-label="<?php esc_attr_e('Comment preview', 'default'); ?>">
                                    <span class="m2c-stage__av-sm" data-hw-stage-av-sm>
                                        <img class="hw-profile__avatar" src="<?php echo esc_url($user['avatar']); ?>" alt="" width="34" height="34" loading="lazy" decoding="async" />
                                        <?php echo $pv['frame_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    </span>
                                    <div class="m2c-stage__comment-body">
                                        <span class="m2c-stage__comment-author" data-hw-stage-comment-name>
                                            <?php if ($pv['username_effect'] !== '') : ?>
                                                <span class="hw-uname--<?php echo esc_attr(sanitize_html_class($pv['username_effect'])); ?>"><?php echo esc_html($user['name']); ?></span>
                                            <?php else : ?>
                                                <span><?php echo esc_html($user['name']); ?></span>
                                            <?php endif; ?>
                                            <?php echo $pv['badge_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        </span>
                                        <span class="m2c-stage__comment-line"><?php esc_html_e('Comment & community flair scale', 'default'); ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="md-well m2c-stage__card m2c-stage__room" data-hw-stage-room>
                        <div class="m2c-stage__card-head">
                            <h3><?php esc_html_e('Room & Theme', 'default'); ?></h3>
                            <span class="md-chip" data-hw-stage-room-label><?php echo esc_html($room['label']); ?></span>
                        </div>
                        <div class="m2c-stage__window" data-hw-stage-window>
                            <?php if ($room['window_url'] !== '') : ?>
                                <img src="<?php echo esc_url($room['window_url']); ?>" alt="" loading="lazy" decoding="async" />
                            <?php else : ?>
                                <span class="m2c-room-card__default" aria-hidden="true"></span>
                            <?php endif; ?>
                        </div>
                        <div class="m2c-stage__parts" data-hw-stage-parts>
                            <?php foreach (($room['part_names'] ?? []) as $pkey => $pinfo) : ?>
                                <span class="m2c-part-chip is-on<?php echo !empty($pinfo['override']) ? ' is-ov' : ''; ?>">
                                    <b><?php echo esc_html((string) $pinfo['label']); ?>:</b>
                                    <span><?php echo esc_html((string) $pinfo['name']); ?></span>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="md-well m2c-stage__card m2c-stage__fx" data-hw-stage-fx>
                        <div class="m2c-stage__card-head">
                            <h3><?php esc_html_e('Reader & Cursor Activation', 'default'); ?></h3>
                            <span class="md-chip" data-hw-stage-cursor-label><?php echo esc_html($cursor['label']); ?></span>
                        </div>
                        <div class="m2c-stage__reader-card<?php echo !empty($pv['paper_key']) ? ' is-paper-' . esc_attr(sanitize_html_class((string) $pv['paper_key'])) : ''; ?>" data-hw-stage-divider>
                            <div class="m2c-stage__reader-meta">
                                <span class="m2c-part-chip is-on"><b><?php esc_html_e('Paper:', 'default'); ?></b><span><?php echo esc_html((string) ($pv['paper_name'] ?? __('Clay Parchment', 'default'))); ?></span></span>
                                <span class="m2c-part-chip<?php echo $pv['divider_url'] !== '' ? ' is-on' : ''; ?>"><b><?php esc_html_e('Divider:', 'default'); ?></b><span><?php echo esc_html((string) ($pv['divider_name'] ?? __('Default ornament', 'default'))); ?></span></span>
                            </div>
                            <p class="m2c-stage__reader-prose"><?php esc_html_e('The lantern glass held a quiet ring of ember light as she turned the last page of the ledger.', 'default'); ?></p>
                            <div class="m2c-stage__reader-orn">
                                <?php if ($pv['divider_url'] !== '') : ?>
                                    <img class="m2c-stage__divider-img" src="<?php echo esc_url($pv['divider_url']); ?>" alt="" loading="lazy" decoding="async" />
                                <?php else : ?>
                                    <span class="m2c-stage__divider-rule" aria-hidden="true"></span>
                                    <span class="m2c-stage__divider-default" aria-hidden="true">✦</span>
                                    <span class="m2c-stage__divider-rule" aria-hidden="true"></span>
                                <?php endif; ?>
                            </div>
                            <p class="m2c-stage__reader-prose is-muted"><?php esc_html_e('Outside, rain tapped along the walnut sill.', 'default'); ?></p>
                        </div>
                        <div class="m2c-stage__cursor-pad<?php echo ($cursor['scope'] ?? 'activities') !== 'off' ? ' is-active' : ''; ?>" data-hw-cursor-pad tabindex="0" role="button" aria-label="<?php esc_attr_e('Interactive cursor spark preview pad', 'default'); ?>">
                            <div class="m2c-stage__cursor-pad-top">
                                <span class="m2c-part-chip is-on"><b><?php esc_html_e('Cursor FX:', 'default'); ?></b><span data-hw-stage-typing-name><?php echo esc_html((string) ($pv['typing_name'] ?? __('Ember Sparks', 'default'))); ?></span></span>
                                <span class="m2c-part-chip<?php echo !empty($pv['action_key']) ? ' is-on' : ''; ?>"><b><?php esc_html_e('Action:', 'default'); ?></b><span data-hw-stage-action-name><?php echo esc_html((string) ($pv['action_name'] ?? __('Default', 'default'))); ?></span></span>
                            </div>
                            <div class="m2c-stage__cursor-pad-desc" data-hw-stage-cursor-desc><?php echo esc_html((string) ($cursor['description'] ?? '')); ?></div>
                            <div class="m2c-stage__cursor-sparks" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
                        </div>
                        <div class="m2c-stage__cursor-bar">
                            <div class="m2c-cursor-seg" role="radiogroup" aria-label="<?php esc_attr_e('Cursor spark activation', 'default'); ?>">
                                <?php foreach ($cursor['labels'] as $ckey => $clabel) : ?>
                                    <label class="m2c-cursor-opt">
                                        <input type="radio" name="hw_loadout_cursor_fx" value="<?php echo esc_attr($ckey); ?>" <?php checked($cursor['scope'], $ckey); ?> data-hw-loadout-cursor />
                                        <span><?php echo esc_html($clabel); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="cbtn sm m2c-spark-test" data-hw-spark-test><?php esc_html_e('Test sparks', 'default'); ?></button>
                        </div>
                    </div>
                </div>
            </section>

            <section class="lib-slab m2c-board" aria-label="<?php esc_attr_e('Cosmetic Slots', 'default'); ?>">
                <header class="csh">
                    <h2 class="cst"><?php esc_html_e('Cosmetic Slots', 'default'); ?></h2>
                    <div class="cshr">
                        <span class="m2c-legend">
                            <span class="m2c-badge-dot is-eq"></span><?php esc_html_e('Equipped', 'default'); ?>
                            <span class="m2c-badge-dot is-pack"></span><?php esc_html_e('From Bundle', 'default'); ?>
                            <span class="m2c-badge-dot is-ov"></span><?php esc_html_e('Overrides Bundle', 'default'); ?>
                        </span>
                    </div>
                </header>

                <div class="m2c-groups" data-hw-loadout-groups>
                    <?php echo hw_cosmetics_render_loadout_groups($snap); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            </section>

            <div class="m2c-drawer" data-hw-slot-drawer hidden role="dialog" aria-modal="true" aria-labelledby="hw-slot-drawer-title">
                <div class="m2c-drawer__backdrop" data-hw-slot-drawer-close></div>
                <div class="m2c-drawer__sheet">
                    <header class="m2c-drawer__head">
                        <div>
                            <h2 id="hw-slot-drawer-title" class="m2c-drawer__title" data-hw-slot-drawer-title></h2>
                            <div class="m2c-drawer__meta" data-hw-slot-drawer-meta></div>
                        </div>
                        <button type="button" class="cbtn sm" data-hw-slot-drawer-close><?php esc_html_e('Done', 'default'); ?></button>
                    </header>
                    <div class="m2c-drawer__body" data-hw-slot-drawer-body></div>
                    <footer class="m2c-drawer__foot" data-hw-slot-drawer-foot></footer>
                </div>
            </div>
        </div>
        <script type="application/json" data-hw-loadout-json><?php echo wp_json_encode($snap); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_cosmetics_render_loadout_groups')) {
    /**
     * Render grouped slot cards from a loadout snapshot.
     *
     * @param array<string,mixed> $snap
     * @return string
     */
    function hw_cosmetics_render_loadout_groups(array $snap) {
        $avatar = (string) ($snap['user']['avatar'] ?? '');
        $uname = (string) ($snap['user']['name'] ?? 'Reader');
        ob_start();
        foreach (($snap['groups'] ?? []) as $grp) :
            ?>
            <div class="m2c-group" data-hw-slot-group="<?php echo esc_attr((string) $grp['group']); ?>">
                <h3 class="m2c-group__title"><?php echo esc_html((string) $grp['title']); ?></h3>
                <div class="m2c-slot-grid">
                    <?php foreach (($grp['slots'] ?? []) as $slot) :
                        $state = (string) ($slot['state'] ?? 'empty');
                        $skey = (string) ($slot['key'] ?? '');
                        $img = (string) ($slot['active_img'] ?? '');
                        $scale = !empty($slot['active_scale']) ? (float) $slot['active_scale'] : 1.72;
                        $sw = is_array($slot['active_swatch'] ?? null) ? $slot['active_swatch'] : [];
                        $part_key = (string) ($slot['part_key'] ?? '');
                        ?>
                        <article class="md-well m2c-slot is-<?php echo esc_attr(sanitize_html_class($state)); ?>"
                                 data-hw-slot-card="<?php echo esc_attr($skey); ?>">
                            <div class="m2c-slot__thumb">
                                <?php if (($skey === 'avatar_frame' || $skey === 'theme_pack') && $img !== '') : ?>
                                    <span class="m2c-slot__av-wrap">
                                        <img class="m2c-slot__av" src="<?php echo esc_url($avatar); ?>" alt="" width="44" height="44" loading="lazy" decoding="async" />
                                        <img class="m2c-slot__av-frame" src="<?php echo esc_url($img); ?>" alt="" style="--hw-frame-scale:<?php echo esc_attr(sprintf('%.2f', $scale)); ?>" loading="lazy" decoding="async" />
                                    </span>
                                <?php elseif ($skey === 'username_fx' && $state !== 'empty' && !empty($slot['active_key'])) : ?>
                                    <span class="m2c-slot__uname-sample hw-uname--<?php echo esc_attr(sanitize_html_class((string) $slot['active_key'])); ?>"><?php echo esc_html($uname); ?></span>
                                <?php elseif ($skey === 'badge' && $state !== 'empty' && $img === '' && function_exists('hw_cosmetics_badge_svg')) : ?>
                                    <span class="m2c-pv-badge__medallion is-slot" aria-hidden="true"><?php echo hw_cosmetics_badge_svg((string) ($slot['active_key'] ?? ''), 38); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <?php elseif ($skey === 'reader_divider' && $state !== 'empty' && $img === '') : ?>
                                    <span class="m2c-pv-divider is-slot" aria-hidden="true"><span class="m2c-pv-divider__line"></span><span class="m2c-pv-divider__glyph">✦</span><span class="m2c-pv-divider__line is-short"></span></span>
                                <?php elseif ($skey === 'reader_paper' && $state !== 'empty') : ?>
                                    <span class="m2c-pv-paper is-slot" aria-hidden="true"><span class="m2c-pv-paper__excerpt"><?php esc_html_e('Aa · Prose', 'default'); ?></span></span>
                                <?php elseif (($skey === 'typing_fx' || $skey === 'action_fx') && $state !== 'empty') : ?>
                                    <span class="m2c-pv-fx is-slot" aria-hidden="true"><span class="m2c-pv-fx__sparks"><i></i><i></i><i></i></span></span>
                                <?php elseif ($img !== '') : ?>
                                    <img class="m2c-slot__img<?php echo ($skey === 'room_theme' || $part_key === 'window') ? ' is-cover' : ''; ?>" src="<?php echo esc_url($img); ?>" alt="" loading="lazy" decoding="async" />
                                <?php elseif ($slot['kind'] === 'theme_part' && !empty($sw['bg'])) : ?>
                                    <span class="m2c-slot__theme-swatch m2c-slot__theme-swatch--<?php echo esc_attr(sanitize_html_class($part_key)); ?>"
                                          style="--sw-bg:<?php echo esc_attr((string) $sw['bg']); ?>;--sw-ac:<?php echo esc_attr((string) ($sw['accent'] ?? $sw['bg'])); ?>;--sw-tx:<?php echo esc_attr((string) ($sw['text'] ?? $sw['bg'])); ?>;"
                                          aria-hidden="true"><i></i><i></i><i></i></span>
                                <?php elseif ($skey === 'room_theme') : ?>
                                    <span class="m2c-room-card__default" aria-hidden="true"></span>
                                <?php else : ?>
                                    <span class="m2c-slot__glyph is-empty" aria-hidden="true">○</span>
                                <?php endif; ?>
                            </div>
                            <div class="m2c-slot__body">
                                <div class="m2c-slot__head">
                                    <span class="m2c-slot__label"><?php echo esc_html((string) $slot['label']); ?></span>
                                    <span class="m2c-slot__pill is-<?php echo esc_attr(sanitize_html_class($state)); ?>"><?php echo esc_html((string) $slot['source_label']); ?></span>
                                </div>
                                <div class="m2c-slot__name"><?php echo esc_html((string) $slot['active_name']); ?></div>
                                <div class="m2c-slot__rule"><?php echo esc_html((string) $slot['rule']); ?></div>
                                <?php if (!empty($slot['conflict_note'])) : ?>
                                    <div class="m2c-slot__conflict"><?php echo esc_html((string) $slot['conflict_note']); ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="m2c-slot__foot">
                                <span class="m2c-slot__owned"><?php echo esc_html(sprintf(__('%d owned', 'default'), (int) ($slot['owned_count'] ?? 0))); ?></span>
                                <div class="m2c-slot__btns">
                                    <?php if (!empty($slot['can_unequip'])) : ?>
                                        <button type="button" class="cbtn sm" data-hw-slot-clear="<?php echo esc_attr((string) $slot['unequip_cat']); ?>"><?php echo $slot['kind'] === 'theme_part' ? esc_html__('Reset', 'default') : esc_html__('Clear', 'default'); ?></button>
                                    <?php endif; ?>
                                    <button type="button" class="cbtn sm<?php echo $state === 'empty' && (int) ($slot['owned_count'] ?? 0) > 0 ? ' pri' : ''; ?>" data-hw-slot-open="<?php echo esc_attr($skey); ?>">
                                        <?php echo $state === 'empty' ? esc_html__('Equip', 'default') : esc_html__('Swap', 'default'); ?>
                                    </button>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php
        endforeach;
        return (string) ob_get_clean();
    }
}
