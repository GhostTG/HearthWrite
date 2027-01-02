<?php
/**
 * HearthWrite Atlas Map Expansion Packs — Hybrid Embers Buy-Once OR Author Premium
 *
 * Free core Atlas stays 100% intact (Fantasy & Custom settings; Regional World, City,
 * Core Interiors, Solar System, Planetary Globe, and Image upload presets).
 * Expansion genre packs (500 EMB each / 1,500 EMB All-Genres Bundle) and the
 * Cartographer's Print & Lore Pack (400 EMB) unlock via Embers OR active Author Premium.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_atlas_packs_catalog')) {
    /**
     * Canonical catalog of Atlas Map Expansion Packs.
     *
     * @return array<string, array<string, mixed>>
     */
    function hw_atlas_packs_catalog(): array {
        return [
            'atlas-scifi' => [
                'id' => 'atlas-scifi',
                'name' => __('Sci-Fi & Starport Pack', 'default'),
                'price_embers' => 500,
                'kind' => 'genre',
                'setting' => 'scifi',
                'preset' => '',
                'feature' => '',
                'summary' => __('Starports, orbital habitats, neon districts, and sci-fi interior modules.', 'default'),
            ],
            'atlas-contemporary' => [
                'id' => 'atlas-contemporary',
                'name' => __('Modern / Contemporary Pack', 'default'),
                'price_embers' => 500,
                'kind' => 'genre',
                'setting' => 'contemporary',
                'preset' => '',
                'feature' => '',
                'summary' => __('Modern city blocks, highways, mid-rises, transit hubs, and urban interiors.', 'default'),
            ],
            'atlas-historical' => [
                'id' => 'atlas-historical',
                'name' => __('Historical / Victorian Pack', 'default'),
                'price_embers' => 500,
                'kind' => 'genre',
                'setting' => 'historical',
                'preset' => '',
                'feature' => '',
                'summary' => __('Victorian avenues, rail stations, grand manors, and period cartography.', 'default'),
            ],
            'atlas-post-apoc' => [
                'id' => 'atlas-post-apoc',
                'name' => __('Post-Apocalyptic Wasteland Pack', 'default'),
                'price_embers' => 500,
                'kind' => 'genre',
                'setting' => 'post_apoc',
                'preset' => '',
                'feature' => '',
                'summary' => __('Ruined overpasses, scrap settlements, bunker interiors, and wasteland terrain.', 'default'),
            ],
            'atlas-dungeon' => [
                'id' => 'atlas-dungeon',
                'name' => __('Dungeon & Cavern Pack', 'default'),
                'price_embers' => 500,
                'kind' => 'preset',
                'setting' => '',
                'preset' => 'dungeon',
                'feature' => '',
                'summary' => __('Multi-chamber subterranean caverns, torchlit vaults, and dungeon environments.', 'default'),
            ],
            'atlas-print-lore' => [
                'id' => 'atlas-print-lore',
                'name' => __('Cartographer’s Print & Lore Pack', 'default'),
                'price_embers' => 400,
                'kind' => 'feature',
                'setting' => '',
                'preset' => '',
                'feature' => 'print_export',
                'summary' => __('4K high-DPI print-ready map exports, parchment frames, and chapter embeds.', 'default'),
            ],
            'atlas-all-genres' => [
                'id' => 'atlas-all-genres',
                'name' => __('All-Genres Atlas Expansion Bundle', 'default'),
                'price_embers' => 1500,
                'kind' => 'bundle',
                'includes' => ['atlas-scifi', 'atlas-contemporary', 'atlas-historical', 'atlas-post-apoc', 'atlas-dungeon'],
                'setting' => '',
                'preset' => '',
                'feature' => '',
                'summary' => __('Unlocks all 5 genre & cavern Atlas packs permanently (save 1,000 Embers).', 'default'),
            ],
        ];
    }
}

if (!function_exists('hw_atlas_packs_owned_ids')) {
    /**
     * @return string[]
     */
    function hw_atlas_packs_owned_ids(int $user_id): array {
        if ($user_id <= 0) {
            return [];
        }
        $raw = get_user_meta($user_id, 'hw_atlas_owned_packs', true);
        if (!is_array($raw)) {
            return [];
        }
        $catalog = hw_atlas_packs_catalog();
        $owned = [];
        foreach ($raw as $slug) {
            $slug = sanitize_key((string) $slug);
            if ($slug !== '' && isset($catalog[$slug])) {
                $owned[$slug] = true;
                if (!empty($catalog[$slug]['includes']) && is_array($catalog[$slug]['includes'])) {
                    foreach ($catalog[$slug]['includes'] as $inc) {
                        $owned[(string) $inc] = true;
                    }
                }
            }
        }
        return array_keys($owned);
    }
}

if (!function_exists('hw_atlas_packs_user_has_author_premium')) {
    function hw_atlas_packs_user_has_author_premium(int $user_id): bool {
        if ($user_id <= 0) {
            return false;
        }
        if (function_exists('hw_user_has_author_premium')) {
            return (bool) hw_user_has_author_premium($user_id);
        }
        return false;
    }
}

if (!function_exists('hw_atlas_packs_effective_price')) {
    /**
     * Compute effective (prorated) Embers pricing for a pack or bundle given owned IDs.
     *
     * @param string[]                          $owned_ids
     * @param array<string, array<string,mixed>>|null $catalog
     * @return array{price:int,original_price:int,prorated:bool,owned_count:int,remaining_count:int,savings:int}
     */
    function hw_atlas_packs_effective_price(string $pack_id, array $owned_ids, ?array $catalog = null): array {
        $catalog = is_array($catalog) ? $catalog : hw_atlas_packs_catalog();
        $pack = $catalog[$pack_id] ?? null;
        if (!is_array($pack)) {
            return [
                'price' => 0,
                'original_price' => 0,
                'prorated' => false,
                'owned_count' => 0,
                'remaining_count' => 0,
                'savings' => 0,
            ];
        }
        $base_price = max(0, (int) ($pack['price_embers'] ?? 0));
        $owned_map = array_fill_keys($owned_ids, true);

        if (empty($pack['includes']) || !is_array($pack['includes'])) {
            $already = isset($owned_map[$pack_id]);
            return [
                'price' => $already ? 0 : $base_price,
                'original_price' => $base_price,
                'prorated' => false,
                'owned_count' => $already ? 1 : 0,
                'remaining_count' => $already ? 0 : 1,
                'savings' => 0,
            ];
        }

        $total_individual = 0;
        $missing_individual = 0;
        $owned_count = 0;
        $remaining_count = 0;
        foreach ($pack['includes'] as $inc_id) {
            $inc_key = (string) $inc_id;
            $inc_price = isset($catalog[$inc_key]) ? max(0, (int) ($catalog[$inc_key]['price_embers'] ?? 0)) : 0;
            $total_individual += $inc_price;
            if (isset($owned_map[$inc_key])) {
                $owned_count++;
            } else {
                $remaining_count++;
                $missing_individual += $inc_price;
            }
        }

        if ($remaining_count === 0) {
            return [
                'price' => 0,
                'original_price' => $base_price,
                'prorated' => false,
                'owned_count' => $owned_count,
                'remaining_count' => 0,
                'savings' => 0,
            ];
        }

        if ($owned_count === 0 || $total_individual <= 0) {
            $effective = $base_price;
        } else {
            $effective = (int) round($base_price * ($missing_individual / $total_individual));
            $effective = max(1, min($effective, $missing_individual, $base_price));
        }

        return [
            'price' => $effective,
            'original_price' => $base_price,
            'prorated' => ($owned_count > 0 && $effective < $base_price),
            'owned_count' => $owned_count,
            'remaining_count' => $remaining_count,
            'savings' => max(0, $missing_individual - $effective),
        ];
    }
}

if (!function_exists('hw_atlas_packs_user_state')) {
    /**
     * Full entitlement snapshot passed to Story Manager bootstrap & returned after purchase.
     *
     * @return array<string, mixed>
     */
    function hw_atlas_packs_user_state(int $user_id = 0): array {
        $user_id = $user_id > 0 ? $user_id : get_current_user_id();
        $catalog = hw_atlas_packs_catalog();
        $author_premium = hw_atlas_packs_user_has_author_premium($user_id);
        $owned_ids = hw_atlas_packs_owned_ids($user_id);
        $owned_map = array_fill_keys($owned_ids, true);

        // Free core settings & presets are ALWAYS unlocked.
        $unlocked_settings = ['fantasy' => true, 'custom' => true];
        $unlocked_presets = [
            'world' => true,
            'city' => true,
            'floorplan' => true,
            'solar' => true,
            'planetary' => true,
            'planet' => true,
            'orbital' => true,
            'image' => true,
        ];
        $unlocked_features = [];

        foreach ($catalog as $id => $pack) {
            $is_unlocked = $author_premium || isset($owned_map[$id]);
            if (!$is_unlocked) {
                continue;
            }
            if (!empty($pack['setting'])) {
                $unlocked_settings[(string) $pack['setting']] = true;
            }
            if (!empty($pack['preset'])) {
                $unlocked_presets[(string) $pack['preset']] = true;
            }
            if (!empty($pack['feature'])) {
                $unlocked_features[(string) $pack['feature']] = true;
            }
        }

        $packs_out = [];
        foreach ($catalog as $id => $pack) {
            $pricing = hw_atlas_packs_effective_price($id, $owned_ids, $catalog);
            $pack['original_price_embers'] = $pricing['original_price'];
            $pack['prorated'] = $pricing['prorated'];
            if (!empty($pack['includes']) && is_array($pack['includes'])) {
                $pack['price_embers'] = $pricing['price'];
                $pack['owned_included_count'] = $pricing['owned_count'];
                $pack['remaining_included_count'] = $pricing['remaining_count'];
                $pack['savings_embers'] = $pricing['savings'];
                if ($pricing['prorated'] && $pricing['remaining_count'] > 0) {
                    $pack['summary'] = sprintf(
                        /* translators: 1: remaining pack count, 2: savings in Embers */
                        __('Unlocks your remaining %1$d genre & cavern Atlas packs permanently (prorated — save %2$d Embers).', 'default'),
                        $pricing['remaining_count'],
                        $pricing['savings']
                    );
                }
            }
            $packs_out[] = $pack;
        }

        $embers = function_exists('hw_embers_balance') ? (int) hw_embers_balance($user_id) : 0;

        return [
            'authorPremium' => $author_premium,
            'embersBalance' => $embers,
            'ownedPackIds' => $owned_ids,
            'unlockedSettings' => array_keys($unlocked_settings),
            'unlockedPresets' => array_keys($unlocked_presets),
            'unlockedFeatures' => array_keys($unlocked_features),
            'packs' => $packs_out,
            'walletUrl' => home_url('/wallet/'),
            'premiumUrl' => home_url('/premium/'),
        ];
    }
}

if (!function_exists('hw_atlas_packs_setting_unlocked')) {
    function hw_atlas_packs_setting_unlocked(int $user_id, string $setting): bool {
        $setting = sanitize_key($setting);
        if ($setting === '' || $setting === 'fantasy' || $setting === 'custom') {
            return true;
        }
        $state = hw_atlas_packs_user_state($user_id);
        return in_array($setting, (array) ($state['unlockedSettings'] ?? []), true);
    }
}

if (!function_exists('hw_atlas_packs_preset_unlocked')) {
    function hw_atlas_packs_preset_unlocked(int $user_id, string $preset): bool {
        $preset = sanitize_key($preset);
        if ($preset !== 'dungeon') {
            return true;
        }
        $state = hw_atlas_packs_user_state($user_id);
        return in_array('dungeon', (array) ($state['unlockedPresets'] ?? []), true);
    }
}

if (!function_exists('hw_atlas_packs_purchase')) {
    /**
     * Purchase an Atlas Expansion Pack using Embers (idempotent, atomic via hw_embers_spend).
     *
     * @return array{ok:bool, error?:string, state?:array<string,mixed>}
     */
    function hw_atlas_packs_purchase(int $user_id, string $pack_id): array {
        $pack_id = sanitize_key($pack_id);
        $catalog = hw_atlas_packs_catalog();
        if ($user_id <= 0 || !isset($catalog[$pack_id])) {
            return ['ok' => false, 'error' => 'invalid_pack'];
        }
        $pack = $catalog[$pack_id];
        if (hw_atlas_packs_user_has_author_premium($user_id)) {
            return ['ok' => true, 'state' => hw_atlas_packs_user_state($user_id)];
        }
        $lock_key = 'hw_atlas_pack_lock_' . $user_id . '_' . $pack_id;
        $has_transients = function_exists('get_transient') && function_exists('set_transient');
        if ($has_transients) {
            if (get_transient($lock_key)) {
                return ['ok' => false, 'error' => 'purchase_in_progress', 'state' => hw_atlas_packs_user_state($user_id)];
            }
            set_transient($lock_key, 1, 15);
        }

        try {
            $owned = hw_atlas_packs_owned_ids($user_id);
            $owned_map = array_fill_keys($owned, true);

            // If bundle, check whether all included packs are already owned.
            if (!empty($pack['includes']) && is_array($pack['includes'])) {
                $missing = array_values(array_filter($pack['includes'], static fn($inc) => !isset($owned_map[$inc])));
                if ($missing === []) {
                    return ['ok' => true, 'state' => hw_atlas_packs_user_state($user_id)];
                }
            } elseif (isset($owned_map[$pack_id])) {
                return ['ok' => true, 'state' => hw_atlas_packs_user_state($user_id)];
            }

            $pricing = hw_atlas_packs_effective_price($pack_id, $owned, $catalog);
            $price = max(0, $pricing['price']);
            if (!function_exists('hw_embers_spend')) {
                return ['ok' => false, 'error' => 'embers_unavailable'];
            }
            if ($price > 0) {
                if (function_exists('hw_embers_can_debit') && !hw_embers_can_debit($user_id, $price)) {
                    return ['ok' => false, 'error' => 'insufficient_embers', 'state' => hw_atlas_packs_user_state($user_id)];
                }

                $ref = 'atlas_pack:' . $user_id . ':' . $pack_id;
                /** @var array<string,mixed>|bool $spent */
                $spent = hw_embers_spend($user_id, $price, 'atlas_pack_purchase', $ref, [
                    'pack_id' => $pack_id,
                    'pack_name' => (string) ($pack['name'] ?? $pack_id),
                    'original_price_embers' => $pricing['original_price'],
                    'prorated_price_embers' => $price,
                ]);
                $spend_ok = is_array($spent) ? !empty($spent['ok']) : (bool) $spent;
                if (!$spend_ok) {
                    $spend_err = (is_array($spent) && isset($spent['error']) && is_string($spent['error']) && $spent['error'] !== '')
                        ? sanitize_key($spent['error'])
                        : 'insufficient_embers';
                    return ['ok' => false, 'error' => $spend_err, 'state' => hw_atlas_packs_user_state($user_id)];
                }
            }

            $owned_map[$pack_id] = true;
            if (!empty($pack['includes']) && is_array($pack['includes'])) {
                foreach ($pack['includes'] as $inc) {
                    $owned_map[(string) $inc] = true;
                }
            }
            update_user_meta($user_id, 'hw_atlas_owned_packs', array_keys($owned_map));

            return [
                'ok' => true,
                'state' => hw_atlas_packs_user_state($user_id),
            ];
        } finally {
            if ($has_transients && function_exists('delete_transient')) {
                delete_transient($lock_key);
            }
        }
    }
}

if (!function_exists('hw_story_manager_ajax_atlas_pack_purchase')) {
    function hw_story_manager_ajax_atlas_pack_purchase(): void {
        if (!is_user_logged_in()) {
            wp_send_json_error(['code' => 'auth', 'message' => __('Please sign in to unlock Atlas packs.', 'default')], 401);
        }
        if (!check_ajax_referer('hw_story_manager', 'nonce', false)) {
            wp_send_json_error(['code' => 'nonce', 'message' => __('Session expired. Please reload and try again.', 'default')], 403);
        }
        $user_id = get_current_user_id();
        $pack_id = isset($_POST['pack_id']) ? sanitize_key(wp_unslash((string) $_POST['pack_id'])) : '';
        $res = hw_atlas_packs_purchase($user_id, $pack_id);
        if (empty($res['ok'])) {
            $err = (string) ($res['error'] ?? 'purchase_failed');
            if ($err === 'insufficient_embers') {
                $msg = __('Not enough Embers in your wallet to unlock this Atlas pack.', 'default');
                $status = 402;
            } elseif ($err === 'purchase_in_progress') {
                $msg = __('Purchase already in progress. Please wait a moment.', 'default');
                $status = 409;
            } else {
                $msg = __('Could not unlock this Atlas pack.', 'default');
                $status = 400;
            }
            wp_send_json_error([
                'code' => $err,
                'message' => $msg,
                'atlasEntitlements' => $res['state'] ?? hw_atlas_packs_user_state($user_id),
            ], $status);
        }
        wp_send_json_success([
            'atlasEntitlements' => $res['state'],
        ]);
    }
}
add_action('wp_ajax_hw_story_manager_atlas_pack_purchase', 'hw_story_manager_ajax_atlas_pack_purchase');
