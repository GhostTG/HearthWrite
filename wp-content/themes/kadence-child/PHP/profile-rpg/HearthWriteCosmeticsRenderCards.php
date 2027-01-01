<?php
/**
 * Split module from HearthWriteCosmeticsRender.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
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
            'crimson' => 'crimson',
            'crimson-archive' => 'crimson',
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
            'crimson' => 'crimson',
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
                        <?php
                        if (function_exists('hw_cosmetics_render_media_tag')) {
                            $hw_card_frame_tag = hw_cosmetics_render_media_tag($frame_url, [
                                'alpha' => true,
                                'class' => 'm2c-pk-av__frame',
                                'width' => 132,
                                'height' => 132,
                                'autoplay' => false,
                                'hover_play' => true,
                                'preload' => 'metadata',
                            ]);
                            echo $hw_card_frame_tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        } else {
                            echo '<img class="m2c-pk-av__frame" src="' . esc_url($frame_url) . '" alt="" width="132" height="132" loading="lazy" decoding="async" />';
                        }
                        ?>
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
                $media = function_exists('hw_cosmetics_render_media_tag')
                    ? hw_cosmetics_render_media_tag($img, [
                        'alpha' => false,
                        'autoplay' => false,
                        'hover_play' => true,
                        'preload' => 'metadata',
                    ])
                    : '<img src="' . esc_url($img) . '" alt="" loading="lazy" decoding="async" />';
                return '<div class="m2c-shop-backdrop" aria-hidden="true">' . $media . '</div>';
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
     * @return mixed
     * @param array<mixed> $equipped
     * @param mixed $mode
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
            $is_animated = !empty($item['animated']) || !empty($item['meta']['animated']);
            $catalog_price = (int) ($item['catalog_price'] ?? $price);
            $is_prorated = !empty($item['is_prorated']) && $catalog_price > $price && $price > 0;
            $currency_word = $currency === 'site_currency' ? __('Wisps', 'default') : __('Embers', 'default');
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
            $can_gift = ($mode === 'shop') && !$is_room_theme && $price > 0 && $source !== 'grant' && $source !== 'free' && $source !== 'earned';
            ?>
            <article class="<?php echo esc_attr($card_class . ($is_animated ? ' is-animated-media' : '')); ?>"
                     data-item-id="<?php echo esc_attr((string) $id); ?>"
                     <?php if ($is_pack) : ?>data-pack-id="<?php echo esc_attr($pack_id); ?>"<?php endif; ?>
                     data-category="<?php echo esc_attr((string) ($item['category'] ?? '')); ?>"
                     data-style="<?php echo esc_attr($style_key); ?>"
                     data-rarity="<?php echo esc_attr($rarity); ?>"
                     data-shape="<?php echo esc_attr($pv_shape); ?>"
                     <?php if ($is_animated) : ?>data-animated="1"<?php endif; ?>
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
                                    if ($is_prorated) {
                                        echo '<s class="m2c-p__orig">' . esc_html(number_format_i18n($catalog_price)) . '</s> ';
                                    }
                                    echo esc_html($price_label);
                                    if ($is_prorated) {
                                        echo '<em class="m2c-p__pro" title="' . esc_attr(sprintf(__('Prorated for %1$d owned pieces', 'default'), (int) ($item['owned_piece_count'] ?? 0))) . '">' . esc_html__('Prorated', 'default') . '</em>';
                                    }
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
                                    <button type="button" class="cbtn pri sm"
                                            data-hw-buy-pack="<?php echo esc_attr($pack_id); ?>"
                                            data-buy-name="<?php echo esc_attr((string) ($item['name'] ?? '')); ?>"
                                            data-buy-price="<?php echo esc_attr($price_label); ?>"
                                            data-buy-giftable="<?php echo $can_gift ? '1' : '0'; ?>"><?php esc_html_e('Buy', 'default'); ?></button>
                                <?php elseif ($purchasable) : ?>
                                    <button type="button" class="cbtn pri sm"
                                            data-hw-buy="<?php echo esc_attr((string) $id); ?>"
                                            data-buy-name="<?php echo esc_attr((string) ($item['name'] ?? '')); ?>"
                                            data-buy-price="<?php echo esc_attr($price_label); ?>"
                                            data-buy-giftable="<?php echo $can_gift ? '1' : '0'; ?>"><?php echo ($source === 'free' && $price === 0) ? esc_html__('Claim', 'default') : esc_html__('Buy', 'default'); ?></button>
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
     * @return mixed
     * @param mixed $user_id
     */
    function hw_cosmetics_render_showcase_profile($user_id) {
        unset($user_id);
        return '';
    }
}

