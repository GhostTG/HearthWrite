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
                'title' => __('Identity & Profile Canvas', 'default'),
                'slots' => [
                    [
                        'key' => 'theme_pack',
                        'label' => __('Grand Bundle', 'default'),
                        'shop_category' => 'theme_pack',
                        'kind' => 'pack',
                        'rule' => __('Bundle · Supplies full profile look', 'default'),
                    ],
                    [
                        'key' => 'avatar_frame',
                        'label' => __('Avatar Frame', 'default'),
                        'shop_category' => 'avatar_frame',
                        'kind' => 'item',
                        'pack_part' => 'frame',
                        'rule' => __('1 active · Overrides bundle frame', 'default'),
                    ],
                    [
                        'key' => 'nameplate_kit',
                        'label' => __('Nameplate Kit', 'default'),
                        'shop_category' => 'nameplate_kit',
                        'kind' => 'item',
                        'pack_part' => 'username',
                        'rule' => __('1 active · Name FX & epithet', 'default'),
                    ],
                    [
                        'key' => 'profile_backdrop',
                        'label' => __('Profile Backdrop', 'default'),
                        'shop_category' => 'profile_backdrop',
                        'kind' => 'item',
                        'pack_part' => 'atmosphere',
                        'rule' => __('1 active · Overrides bundle backdrop', 'default'),
                    ],
                    [
                        'key' => 'container_style',
                        'label' => __('Container Style', 'default'),
                        'shop_category' => 'container_style',
                        'kind' => 'item',
                        'pack_part' => 'atmosphere',
                        'rule' => __('1 active · Profile bento tiles & borders', 'default'),
                    ],
                    [
                        'key' => 'shelf_style',
                        'label' => __('Shelf & Spines', 'default'),
                        'shop_category' => 'shelf_style',
                        'kind' => 'item',
                        'pack_part' => 'spines',
                        'rule' => __('1 active · Bookshelf plank & book spines', 'default'),
                    ],
                    [
                        'key' => 'spotlight_fx',
                        'label' => __('Spotlight Glow', 'default'),
                        'shop_category' => 'spotlight_fx',
                        'kind' => 'item',
                        'pack_part' => 'atmosphere',
                        'rule' => __('1 active · Featured cover halo & stat bars', 'default'),
                    ],
                    [
                        'key' => 'badge',
                        'label' => __('Profile Badge', 'default'),
                        'shop_category' => 'badge',
                        'kind' => 'item',
                        'pack_part' => 'badge',
                        'rule' => __('1 active · Shown next to username', 'default'),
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
                        'shop_category' => 'shelf_style',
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
                'title' => __('Reader & Interactive FX', 'default'),
                'slots' => [
                    [
                        'key' => 'reader_kit',
                        'label' => __('Reader Edition', 'default'),
                        'shop_category' => 'reader_kit',
                        'kind' => 'item',
                        'pack_part' => 'divider',
                        'rule' => __('1 active · Chapter divider, accent & paper tint', 'default'),
                    ],
                    [
                        'key' => 'interaction_fx',
                        'label' => __('Cursor & Interaction FX', 'default'),
                        'shop_category' => 'interaction_fx',
                        'kind' => 'item',
                        'pack_part' => 'cursor',
                        'rule' => __('1 active · Custom cursor, trails & click bursts', 'default'),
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
            if ($cat === 'username_effect' || $cat === 'username_fx') {
                $cat = 'nameplate_kit';
            } elseif ($cat === 'banner' || $cat === 'profile_banner') {
                $cat = 'profile_backdrop';
            } elseif ($cat === 'border') {
                $cat = 'avatar_frame';
            } elseif ($cat === 'reader_divider' || $cat === 'reader_paper') {
                $cat = 'reader_kit';
            } elseif ($cat === 'typing_fx' || $cat === 'action_fx') {
                $cat = 'interaction_fx';
            } elseif ($cat === 'shelf_material') {
                $cat = 'shelf_style';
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
            'nameplate_kit' => ['nameplate_kit', 'username_fx', 'username_effect'],
            'badge' => ['badge'],
            'profile_backdrop' => ['profile_backdrop', 'profile_banner', 'banner'],
            'container_style' => ['container_style'],
            'shelf_style' => ['shelf_style', 'shelf_material'],
            'spotlight_fx' => ['spotlight_fx'],
            'reader_kit' => ['reader_kit', 'reader_divider', 'reader_paper'],
            'interaction_fx' => ['interaction_fx', 'typing_fx', 'action_fx'],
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
            'nameplate_kit' => ['part' => 'username', 'label' => __('Nameplate', 'default')],
            'badge' => ['part' => 'badge', 'label' => __('Badge', 'default')],
            'profile_backdrop' => ['part' => 'atmosphere', 'label' => __('Backdrop', 'default')],
            'container_style' => ['part' => 'atmosphere', 'label' => __('Containers', 'default')],
            'shelf_style' => ['part' => 'spines', 'label' => __('Shelf', 'default')],
            'spotlight_fx' => ['part' => 'atmosphere', 'label' => __('Spotlight', 'default')],
            'reader_kit' => ['part' => 'divider', 'label' => __('Reader Edition', 'default')],
            'interaction_fx' => ['part' => 'cursor', 'label' => __('Cursor FX', 'default')],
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
        $banner_eq = $find_equipped('profile_backdrop');
        $banner_url = ($banner_eq && !empty($banner_eq['meta']['image_url']))
            ? (string) $banner_eq['meta']['image_url']
            : (is_array($active_pack) ? (string) ($active_pack['atmosphere']['url'] ?? '') : '');
        $reader_eq = $find_equipped('reader_kit');
        $divider_url = ($reader_eq && !empty($reader_eq['meta']['image_url']))
            ? (string) $reader_eq['meta']['image_url']
            : (is_array($active_pack) ? (string) ($active_pack['divider']['url'] ?? '') : '');
        $divider_name = $reader_eq
            ? (string) ($reader_eq['name'] ?? '')
            : (is_array($active_pack) && !empty($active_pack['divider']['label']) ? (string) $active_pack['divider']['label'] : __('Default ornament', 'default'));
        $divider_key = $reader_eq
            ? sanitize_key((string) ($reader_eq['asset_key'] ?? ''))
            : (is_array($active_pack) && !empty($active_pack['divider']) ? $active_pack_id : '');

        $paper_key = $reader_eq ? sanitize_key((string) ($reader_eq['meta']['style'] ?? $reader_eq['asset_key'] ?? '')) : '';
        $paper_name = $reader_eq ? (string) ($reader_eq['name'] ?? '') : __('Clay Parchment', 'default');

        $fx_eq = $find_equipped('interaction_fx');
        $typing_key = $fx_eq ? sanitize_key((string) ($fx_eq['asset_key'] ?? '')) : '';
        $typing_name = $fx_eq ? (string) ($fx_eq['name'] ?? '') : __('Ember Sparks', 'default');

        $action_key = $fx_eq ? sanitize_key((string) ($fx_eq['meta']['style'] ?? '')) : '';
        $action_name = $fx_eq ? (string) ($fx_eq['name'] ?? '') : __('Default', 'default');
        $part_prefs = function_exists('hw_cosmetics_part_prefs_get') ? hw_cosmetics_part_prefs_get($uid) : ['parts' => [], 'tiles' => []];
        $toggleable_parts = function_exists('hw_cosmetics_toggleable_parts') ? hw_cosmetics_toggleable_parts() : [];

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
            'part_prefs' => $part_prefs,
            'toggleable_parts' => $toggleable_parts,
            'groups' => $groups,
        ];
    }
}

require_once __DIR__ . '/HearthWriteCosmeticsLoadoutHelpers.php';
