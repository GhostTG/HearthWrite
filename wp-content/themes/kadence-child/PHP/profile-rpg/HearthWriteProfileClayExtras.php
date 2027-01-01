<?php
/**
 * Profile P2d helpers that do not belong in the frozen profile data file.
 *
 * Genre shares and reader lists are read from existing tables. The banner
 * editor reuses the existing customize fieldset and the existing
 * hw_profile_save_featured submit, with the current values filled in so a
 * banner save does not blank the rest of the profile.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_profile_clay_guest_card')) {
    function hw_profile_clay_guest_card(): string {
        return '<p class="hw-profile__hint hw-profile__guest-hint">' . esc_html__('Log in to view your profile, or pass ?user=ID.', 'default') . '</p>'
            . '<section class="hw-profile__guest" aria-labelledby="hw-profile-guest-title" hidden>'
            . '<h1 id="hw-profile-guest-title">' . esc_html__('Your profile', 'default') . '</h1>'
            . '<p>' . esc_html__('Sign in to see your reading and writing activity.', 'default') . '</p>'
            . '<a class="cbtn pri" href="' . esc_url(wp_login_url(home_url('/profile/'))) . '">' . esc_html__('Sign in', 'default') . '</a>'
            . '</section>';
    }
}

if (!function_exists('hw_profile_clay_genre_shares')) {
    /**
     * Share of this reader's tracked stories per genre.
     *
     * @return list<array{name:string,pct:int}>
     */
    function hw_profile_clay_genre_shares(int $user_id, int $limit = 4): array {
        $user_id = absint($user_id);
        $limit = max(1, min(6, (int) $limit));
        if ($user_id <= 0 || !function_exists('hw_tracking_table')) {
            return [];
        }
        global $wpdb;
        $tbl = hw_tracking_table('hw_tracking_state');
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT story_id FROM %i
             WHERE reader_key=%s AND story_id>0
             GROUP BY story_id
             ORDER BY MAX(COALESCE(last_opened_at, updated_at)) DESC
             LIMIT 40",
            $tbl,
            'user_' . $user_id
        ));
        $story_ids = array_values(array_filter(array_map('intval', $ids ?: [])));
        if ($story_ids) {
            update_object_term_cache($story_ids, 'story');
        }
        $counts = [];
        $total = 0;
        foreach ($story_ids as $sid) {
            if ($sid <= 0) {
                continue;
            }
            $terms = get_the_terms($sid, 'genre');
            if (is_wp_error($terms) || !$terms) {
                $terms = get_the_terms($sid, 'story_genre');
            }
            if (is_wp_error($terms) || !$terms) {
                continue;
            }
            $total++;
            $seen = [];
            foreach ($terms as $term) {
                $name = (string) $term->name;
                if ($name === '' || isset($seen[$name])) {
                    continue;
                }
                $seen[$name] = true;
                $counts[$name] = ($counts[$name] ?? 0) + 1;
            }
        }
        if ($total <= 0 || !$counts) {
            return [];
        }
        arsort($counts);
        $out = [];
        foreach (array_slice($counts, 0, $limit, true) as $name => $n) {
            $out[] = [
                'name' => (string) $name,
                'pct' => (int) max(1, min(100, round(((int) $n / $total) * 100))),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_profile_clay_reader_lists')) {
    /**
     * Public list cards for a profile. No list-follow or list-page route exists.
     *
     * @return list<array{id:int,label:string,story_ids:list<int>}>
     */
    function hw_profile_clay_reader_lists(int $user_id, int $limit = 1): array {
        $user_id = absint($user_id);
        $limit = max(1, min(4, (int) $limit));
        if ($user_id <= 0 || !function_exists('hw_table_name')) {
            return [];
        }
        global $wpdb;
        $lists = hw_table_name('hw_reader_lists');
        $items = hw_table_name('hw_reader_list_items');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $lists)) !== $lists) {
            return [];
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, label FROM %i WHERE reader_key=%s ORDER BY created_at ASC LIMIT %d",
            $lists,
            'user_' . $user_id,
            $limit
        ), ARRAY_A);
        if (!$rows) {
            return [];
        }
        $items_ready = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $items)) === $items;
        $out = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $story_ids = [];
            if ($items_ready) {
                $story_ids = array_map('intval', $wpdb->get_col($wpdb->prepare(
                    "SELECT story_id FROM %i WHERE list_id=%d ORDER BY id ASC LIMIT 8",
                    $items,
                    $id
                )) ?: []);
            }
            $out[] = [
                'id' => $id,
                'label' => (string) ($row['label'] ?? ''),
                'story_ids' => array_values(array_filter($story_ids)),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_profile_box_catalog')) {
    /**
     * Canonical Bento box catalog for Reader and Author profile modes.
     *
     * @return array{reader:array<string,string>,author:array<string,string>}
     */
    function hw_profile_box_catalog(): array {
        return [
            'reader' => [
                'featured' => __('Featured spotlight', 'default'),
                'streak' => __('Read streak', 'default'),
                'genres' => __('Top genres', 'default'),
                'favorites' => __('Favorite stories', 'default'),
                'quote' => __('Pinned quote', 'default'),
                'seals' => __('Seals', 'default'),
                'reading' => __('Currently reading', 'default'),
            ],
            'author' => [
                'featured' => __('Featured work', 'default'),
                'streak' => __('Write streak', 'default'),
                'latest' => __('Latest chapter', 'default'),
                'published' => __('Published works', 'default'),
                'note' => __('Author’s note', 'default'),
                'seals' => __('Seals', 'default'),
                'prompts' => __('Weekly Prompt entries', 'default'),
            ],
        ];
    }
}

if (!function_exists('hw_profile_box_default_spans')) {
    /**
     * Default column span (1, 2, or 3) per Bento box for Reader and Author modes.
     *
     * @return array{reader:array<string,int>,author:array<string,int>}
     */
    function hw_profile_box_default_spans(): array {
        return [
            'reader' => [
                'featured' => 2,
                'streak' => 1,
                'genres' => 1,
                'favorites' => 3,
                'quote' => 1,
                'seals' => 2,
                'reading' => 2,
            ],
            'author' => [
                'featured' => 2,
                'streak' => 1,
                'latest' => 1,
                'published' => 3,
                'note' => 1,
                'seals' => 2,
                'prompts' => 2,
            ],
        ];
    }
}

if (!function_exists('hw_profile_box_layout_get')) {
    /**
     * Saved Bento box order, hidden box keys, and per-box column spans for a user.
     *
     * @return array{reader:list<string>,author:list<string>,hidden:array<string,bool>,spans:array{reader:array<string,int>,author:array<string,int>}}
     */
    function hw_profile_box_layout_get(int $uid): array {
        $cat = hw_profile_box_catalog();
        $default_spans = hw_profile_box_default_spans();
        $resolve = static function (string $meta_key, array $defaults) use ($uid): array {
            $saved = get_user_meta($uid, $meta_key, true);
            $order = [];
            if (is_array($saved)) {
                foreach ($saved as $k) {
                    $k = sanitize_key((string) $k);
                    if (isset($defaults[$k]) && !in_array($k, $order, true)) {
                        $order[] = $k;
                    }
                }
            }
            foreach (array_keys($defaults) as $k) {
                if (!in_array($k, $order, true)) {
                    $order[] = $k;
                }
            }
            return $order;
        };
        $hidden_raw = get_user_meta($uid, 'hw_profile_hidden_boxes', true);
        $hidden = [];
        if (is_array($hidden_raw)) {
            foreach ($hidden_raw as $h) {
                $h = sanitize_key((string) $h);
                if ($h !== '') {
                    $hidden[$h] = true;
                }
            }
        }
        $spans = $default_spans;
        $spans_raw = get_user_meta($uid, 'hw_profile_box_spans', true);
        if (is_array($spans_raw)) {
            foreach (['reader', 'author'] as $mode) {
                if (!empty($spans_raw[$mode]) && is_array($spans_raw[$mode])) {
                    foreach ($spans_raw[$mode] as $box_key => $val) {
                        $box_key = sanitize_key((string) $box_key);
                        $n = (int) $val;
                        if (isset($cat[$mode][$box_key]) && in_array($n, [1, 2, 3], true)) {
                            $spans[$mode][$box_key] = $n;
                        }
                    }
                }
            }
        }
        return [
            'reader' => $resolve('hw_profile_box_order_reader', $cat['reader']),
            'author' => $resolve('hw_profile_box_order_author', $cat['author']),
            'hidden' => $hidden,
            'spans' => $spans,
        ];
    }
}

if (!function_exists('hw_profile_user_stats_catalog')) {
    /**
     * Curated allowlist of non-redundant right-rail User Stats.
     * Excludes Followers, Following, and Stories read/written (already in header).
     *
     * @return array<string,string>
     */
    function hw_profile_user_stats_catalog(): array {
        return [
            'chapters_read' => __('Chapters read', 'default'),
            'reviews_written' => __('Reviews written', 'default'),
            'published_works' => __('Published works', 'default'),
            'words_written' => __('Words written', 'default'),
            'best_streak' => __('Best streak', 'default'),
            'seals_earned' => __('Seals earned', 'default'),
            'chapters_published' => __('Chapters published', 'default'),
            'total_reads' => __('Total story reads', 'default'),
            'favorites_count' => __('Favorite stories', 'default'),
            'prompt_entries' => __('Prompt entries', 'default'),
            'communities_joined' => __('Communities', 'default'),
        ];
    }
}

if (!function_exists('hw_profile_user_stats_defaults')) {
    /**
     * @return list<string>
     */
    function hw_profile_user_stats_defaults(): array {
        return [
            'chapters_read',
            'reviews_written',
            'published_works',
            'words_written',
            'best_streak',
            'seals_earned',
        ];
    }
}

if (!function_exists('hw_profile_user_stats_get')) {
    /**
     * @return list<string>
     */
    function hw_profile_user_stats_get(int $uid): array {
        $catalog = hw_profile_user_stats_catalog();
        $defaults = hw_profile_user_stats_defaults();
        $saved = get_user_meta(absint($uid), 'hw_profile_selected_stats', true);
        if (!is_array($saved) || empty($saved)) {
            return $defaults;
        }
        $clean = [];
        foreach ($saved as $k) {
            $k = sanitize_key((string) $k);
            if (isset($catalog[$k]) && !in_array($k, $clean, true)) {
                $clean[] = $k;
            }
            if (count($clean) >= 6) {
                break;
            }
        }
        if (count($clean) < 3) {
            foreach ($defaults as $d) {
                if (!in_array($d, $clean, true)) {
                    $clean[] = $d;
                }
                if (count($clean) >= 3) {
                    break;
                }
            }
        }
        return $clean;
    }
}

if (!function_exists('hw_profile_user_stats_save')) {
    /**
     * @param list<string> $keys
     * @return list<string>
     */
    function hw_profile_user_stats_save(int $uid, array $keys): array {
        $uid = absint($uid);
        $catalog = hw_profile_user_stats_catalog();
        $defaults = hw_profile_user_stats_defaults();
        $clean = [];
        foreach ($keys as $k) {
            $k = sanitize_key((string) $k);
            if (isset($catalog[$k]) && !in_array($k, $clean, true)) {
                $clean[] = $k;
            }
            if (count($clean) >= 6) {
                break;
            }
        }
        if (count($clean) < 3) {
            foreach ($defaults as $d) {
                if (!in_array($d, $clean, true)) {
                    $clean[] = $d;
                }
                if (count($clean) >= 3) {
                    break;
                }
            }
        }
        update_user_meta($uid, 'hw_profile_selected_stats', $clean);
        return $clean;
    }
}

if (!function_exists('hw_profile_user_total_words_written')) {
    /**
     * Total words across an author's published stories.
     *
     * @param list<int> $story_ids
     */
    function hw_profile_user_total_words_written(int $uid, array $story_ids = []): int {
        $uid = absint($uid);
        if ($uid <= 0) {
            return 0;
        }
        $total = 0;
        foreach ($story_ids as $sid) {
            $sid = absint($sid);
            if ($sid <= 0) {
                continue;
            }
            $wc = (int) get_post_meta($sid, 'hw_story_word_count', true);
            if ($wc <= 0) {
                $wc = (int) get_post_meta($sid, 'word_count', true);
            }
            if ($wc > 0) {
                $total += $wc;
            }
        }
        if ($total <= 0) {
            $meta_total = (int) get_user_meta($uid, 'hw_author_words_written', true);
            if ($meta_total > 0) {
                $total = $meta_total;
            }
        }
        return max(0, $total);
    }
}

if (!function_exists('hw_profile_clay_banner_editor')) {
    /**
     * Owner-only profile customization modal matching the live profile surface:
     * avatar upload, single bio, optional pinned quote/currently writing,
     * banner presets/upload/focal/veil, and Bento box visibility + reordering.
     *
     * @param array<string,mixed> $cx
     * @param list<string> $featured
     * @param array<string,mixed> $hearth
     * @param array<string,mixed> $hero_stats
     */
    function hw_profile_clay_banner_editor(array $cx, string $bio, bool $digest_on, array $featured, array $hearth, array $hero_stats, string $footer_quote, string $avatar_url = '', string $initials = ''): void {
        if (!function_exists('hw_profile_render_banner_customize_fieldset')) {
            return;
        }
        $uid = get_current_user_id();
        $config = isset($cx['banner_config']) && is_array($cx['banner_config']) ? $cx['banner_config'] : [];
        $social = isset($cx['social']) && is_array($cx['social']) ? $cx['social'] : [];
        $loves = isset($hearth['loves']) && is_array($hearth['loves']) ? $hearth['loves'] : [];
        $tags = isset($hearth['identity_tags']) && is_array($hearth['identity_tags']) ? $hearth['identity_tags'] : [];
        $reader_stats = isset($hero_stats['reader']) && is_array($hero_stats['reader']) ? array_values($hero_stats['reader']) : [];
        $author_stats = isset($hero_stats['author']) && is_array($hero_stats['author']) ? array_values($hero_stats['author']) : [];
        $box_catalog = hw_profile_box_catalog();
        $box_layout = hw_profile_box_layout_get($uid);
        $user_stats_catalog = hw_profile_user_stats_catalog();
        $selected_user_stats = hw_profile_user_stats_get($uid);
        $owned_frames = [];
        if (function_exists('hw_cosmetics_inventory_list')) {
            foreach (hw_cosmetics_inventory_list($uid) as $inv_item) {
                if (($inv_item['category'] ?? '') === 'avatar_frame' && !empty($inv_item['frame_url'])) {
                    $owned_frames[] = $inv_item;
                }
            }
        }
        $equipped_frame_item = function_exists('hw_cosmetics_equipped_item')
            ? hw_cosmetics_equipped_item($uid, 'avatar_frame')
            : null;
        $equipped_frame_id = is_array($equipped_frame_item) ? (int) ($equipped_frame_item['id'] ?? 0) : 0;
        $check = static function (string $name, bool $on): void {
            echo '<input type="checkbox" name="' . esc_attr($name) . '" value="1"' . ($on ? ' checked' : '') . ' hidden>';
        };
        $cosmetics_url = home_url('/cosmetics/');
        ?>
        <div class="pf-customize-backdrop" data-hw-profile-customize-backdrop hidden></div>
        <div class="pf-customize-modal" data-hw-profile-customize role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('Customize profile', 'default'); ?>" hidden>
            <div class="pf-customize-modal__head">
                <h2 class="pf-customize-modal__title"><?php esc_html_e('Customize profile', 'default'); ?></h2>
                <button type="button" class="pf-customize-modal__close" data-hw-profile-customize-close aria-label="<?php esc_attr_e('Close', 'default'); ?>">&times;</button>
            </div>
            <div class="pf-customize-tabs" role="tablist" aria-label="<?php esc_attr_e('Customize sections', 'default'); ?>">
                <button type="button" class="pf-customize-tab is-active" role="tab" aria-selected="true" data-hw-customize-section="identity"><?php esc_html_e('Identity', 'default'); ?></button>
                <button type="button" class="pf-customize-tab" role="tab" aria-selected="false" data-hw-customize-section="cosmetics"><?php esc_html_e('Cosmetics', 'default'); ?></button>
                <button type="button" class="pf-customize-tab" role="tab" aria-selected="false" data-hw-customize-section="borders"><?php esc_html_e('Borders', 'default'); ?></button>
                <button type="button" class="pf-customize-tab" role="tab" aria-selected="false" data-hw-customize-section="banner"><?php esc_html_e('Banner', 'default'); ?></button>
                <button type="button" class="pf-customize-tab" role="tab" aria-selected="false" data-hw-customize-section="stats"><?php esc_html_e('Stats', 'default'); ?></button>
            </div>
            <form class="pf-banner-edit__form" data-hw-profile-bio>
                <input type="hidden" name="location" value="<?php echo esc_attr((string) ($cx['location'] ?? '')); ?>">
                <input type="hidden" name="tagline" value="<?php echo esc_attr((string) ($cx['tagline'] ?? '')); ?>">
                <input type="hidden" name="social_twitter" value="<?php echo esc_attr((string) ($social['twitter'] ?? '')); ?>">
                <input type="hidden" name="social_instagram" value="<?php echo esc_attr((string) ($social['instagram'] ?? '')); ?>">
                <input type="hidden" name="social_website" value="<?php echo esc_attr((string) ($social['website'] ?? '')); ?>">
                <input type="radio" name="theme" value="<?php echo esc_attr((string) ($cx['theme'] ?? 'ember')); ?>" checked hidden>
                <input type="radio" name="accent" value="<?php echo esc_attr((string) ($cx['accent'] ?? 'flame')); ?>" checked hidden>
                <input type="radio" name="frame" value="<?php echo esc_attr((string) ($cx['frame'] ?? 'gold')); ?>" checked hidden>
                <input type="radio" name="cosmetic_pack" value="<?php echo esc_attr((string) ($cx['cosmetic_pack'] ?? '')); ?>" checked hidden>
                <input type="hidden" name="progression_title_source" value="<?php echo esc_attr((string) ($cx['progression_title_source'] ?? 'display')); ?>">
                <textarea name="profile_loves" hidden><?php echo esc_textarea(implode("\n", array_map('strval', $loves))); ?></textarea>
                <input type="hidden" name="profile_obsessed" value="<?php echo esc_attr((string) ($hearth['obsessed'] ?? '')); ?>">
                <input type="hidden" name="identity_tags" value="<?php echo esc_attr(implode(',', array_map('strval', $tags))); ?>">
                <input type="hidden" name="recommend_story_id" value="<?php echo esc_attr((string) (int) ($hearth['recommend_story_id'] ?? 0)); ?>">
                <input type="hidden" name="featured_story_id" value="<?php echo esc_attr((string) (int) ($hearth['featured_story_id'] ?? 0)); ?>">
                <input type="hidden" name="box_order_reader" value="<?php echo esc_attr(implode(',', $box_layout['reader'])); ?>" data-hw-box-order-input="reader">
                <input type="hidden" name="box_order_author" value="<?php echo esc_attr(implode(',', $box_layout['author'])); ?>" data-hw-box-order-input="author">
                <input type="hidden" name="hidden_boxes" value="<?php echo esc_attr(implode(',', array_keys($box_layout['hidden']))); ?>" data-hw-hidden-boxes-input>
                <?php
                $check('digest', (bool) $digest_on);
                $check('show_shelf_public', !empty($hearth['show_shelf']));
                $check('show_writing', !empty($cx['show_writing']));
                $check('show_reading', !empty($cx['show_reading']));
                $check('show_shelf', !empty($cx['show_shelf']));
                $check('show_social', !empty($cx['show_social']));
                $check('show_guestbook', !empty($hearth['show_guestbook']));
                $check('show_progression_title', !empty($cx['show_progression_title']));
                foreach ($featured as $family) {
                    $family = sanitize_key((string) $family);
                    if ($family === '') {
                        continue;
                    }
                    echo '<input type="checkbox" name="featured[]" value="' . esc_attr($family) . '" checked hidden>';
                }
                foreach (['reader' => $reader_stats, 'author' => $author_stats] as $mode => $keys) {
                    for ($i = 0; $i < 3; $i++) {
                        echo '<input type="hidden" name="hero_stats_' . esc_attr($mode) . '_' . (int) $i . '" value="' . esc_attr((string) ($keys[$i] ?? '')) . '">';
                    }
                }
                ?>

                <div class="pf-customize-panel" data-hw-customize-panel="identity">
                    <div class="pf-avatar-edit">
                        <div class="pf-avatar-edit__preview" data-hw-avatar-preview>
                            <?php if ($avatar_url !== '') : ?>
                                <img src="<?php echo esc_url($avatar_url); ?>" alt="" data-hw-avatar-preview-img>
                            <?php else : ?>
                                <span data-hw-avatar-preview-initials><?php echo esc_html($initials); ?></span>
                                <img src="" alt="" data-hw-avatar-preview-img hidden>
                            <?php endif; ?>
                        </div>
                        <div class="pf-avatar-edit__actions">
                            <span class="pf-avatar-edit__label"><?php esc_html_e('Profile picture', 'default'); ?></span>
                            <div class="pf-avatar-edit__btns">
                                <button type="button" class="cbtn sm" data-hw-avatar-pick><?php esc_html_e('Change picture', 'default'); ?></button>
                                <input type="file" accept="image/jpeg,image/png,image/webp" data-hw-avatar-file hidden>
                            </div>
                            <p class="hw-profile__hint" data-hw-avatar-msg hidden></p>
                        </div>
                    </div>
                    <label class="pf-customize-field">
                        <span><?php esc_html_e('Bio', 'default'); ?></span>
                        <textarea name="bio" rows="3" maxlength="360" placeholder="<?php esc_attr_e('Tell readers what you write or love reading…', 'default'); ?>"><?php echo esc_textarea($bio); ?></textarea>
                    </label>
                    <div class="pf-customize-grid2">
                        <label class="pf-customize-field">
                            <span><?php esc_html_e('Currently writing', 'default'); ?></span>
                            <input type="text" name="currently_writing" maxlength="100" value="<?php echo esc_attr((string) ($cx['currently_writing'] ?? '')); ?>" placeholder="<?php esc_attr_e('Working title or draft', 'default'); ?>">
                        </label>
                        <label class="pf-customize-field">
                            <span><?php esc_html_e('Pinned quote', 'default'); ?></span>
                            <input type="text" name="footer_quote" maxlength="160" value="<?php echo esc_attr($footer_quote); ?>" placeholder="<?php esc_attr_e('Optional quote card', 'default'); ?>">
                        </label>
                    </div>
                </div>

                <div class="pf-customize-panel" data-hw-customize-panel="cosmetics" data-cosmetics-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>" hidden>
                    <?php
                    $cos_uid = (int) ($config['uid'] ?? get_current_user_id());
                    $cos_inv = function_exists('hw_cosmetics_inventory_list_for_hub')
                        ? hw_cosmetics_inventory_list_for_hub($cos_uid)
                        : (function_exists('hw_cosmetics_inventory_list') ? hw_cosmetics_inventory_list($cos_uid) : []);
                    $cos_eq = function_exists('hw_cosmetics_equipped_map') ? hw_cosmetics_equipped_map($cos_uid) : [];
                    $cos_active_pack = function_exists('hw_cosmetic_pack_resolve') ? hw_cosmetic_pack_resolve($cos_uid) : null;
                    $cos_active_pack_id = is_array($cos_active_pack) ? (string) ($cos_active_pack['id'] ?? '') : '';
                    $cos_active_pack_title = is_array($cos_active_pack) ? (string) ($cos_active_pack['title'] ?? $cos_active_pack_id) : '';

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
                    $owned_packs = [];
                    $owned_pack_styles = [];
                    $owned_by_cat = [];
                    $seen_ids = [];
                    foreach ($cos_inv as $ci) {
                        if (!is_array($ci)) {
                            continue;
                        }
                        if (($ci['kind'] ?? '') === 'pack' || !empty($ci['pack_id'])) {
                            $owned_packs[] = $ci;
                            $pid = (string) ($ci['pack_id'] ?? '');
                            if (isset($pack_style_map[$pid])) {
                                $owned_pack_styles[$pack_style_map[$pid]] = true;
                            }
                        } else {
                            $ck = (string) ($ci['category'] ?? '');
                            $iid = (int) ($ci['id'] ?? 0);
                            if ($ck !== '' && $ck !== 'avatar_frame') {
                                $owned_by_cat[$ck][] = $ci;
                                $seen_ids[$iid] = true;
                            }
                        }
                    }
                    // Include modular pieces belonging to owned Grand Bundles (and free items)
                    if (function_exists('hw_cosmetics_shop_list')) {
                        foreach (hw_cosmetics_shop_list(['sort' => 'rarity']) as $si) {
                            $iid = (int) ($si['id'] ?? 0);
                            $ck = (string) ($si['category'] ?? '');
                            if ($iid <= 0 || isset($seen_ids[$iid]) || $ck === '' || $ck === 'avatar_frame') {
                                continue;
                            }
                            $sstyle = sanitize_key((string) ($si['meta']['style'] ?? ''));
                            $is_free = (($si['source_type'] ?? '') === 'free' && (int) ($si['price'] ?? 0) === 0);
                            if ($is_free || ($sstyle !== '' && !empty($owned_pack_styles[$sstyle]))) {
                                $owned_by_cat[$ck][] = $si;
                                $seen_ids[$iid] = true;
                            }
                        }
                    }

                    $wardrobe_cats = [
                        'profile_backdrop' => __('Backdrops & Hover Cards', 'default'),
                        'container_style' => __('Container Styles', 'default'),
                        'nameplate_kit' => __('Nameplate Kits', 'default'),
                        'shelf_style' => __('Shelf & Spine Styles', 'default'),
                        'spotlight_fx' => __('Spotlight Glow', 'default'),
                        'interaction_fx' => __('Cursor & Interaction FX', 'default'),
                        'reader_kit' => __('Reader Editions', 'default'),
                    ];
                    $active_pack_style = $pack_style_map[$cos_active_pack_id] ?? '';
                    ?>
                    <div class="pf-cos-wardrobe" data-hw-pf-wardrobe data-active-pack="<?php echo esc_attr($cos_active_pack_id); ?>">
                        <div class="pf-cos-summary" data-hw-pf-cos-summary>
                            <?php if ($cos_active_pack_id !== '') : ?>
                                <strong><?php echo esc_html(sprintf(__('Active Bundle: %s', 'default'), $cos_active_pack_title)); ?></strong>
                            <?php else : ?>
                                <strong><?php esc_html_e('Custom Mix-and-Match Loadout', 'default'); ?></strong>
                            <?php endif; ?>
                        </div>
                        <section class="pf-cos-group">
                            <header class="pf-cos-group__head">
                                <h3 class="pf-cos-group__title"><?php esc_html_e('Grand Bundles & Theme Packs', 'default'); ?></h3>
                            </header>
                            <div class="pf-cos-strip">
                                <button type="button" class="pf-cos-chip<?php echo $cos_active_pack_id === '' ? ' is-active' : ''; ?>" data-hw-pf-equip-pack="" data-pack-style="" data-pack-bg="" data-pack-frame="" data-pack-cursor="" data-pack-title="">
                                    <span class="pf-cos-chip__thumb"><span>&mdash;</span></span>
                                    <span class="pf-cos-chip__name"><?php esc_html_e('None', 'default'); ?></span>
                                </button>
                                <?php foreach ($owned_packs as $pk) :
                                    $pid = (string) ($pk['pack_id'] ?? '');
                                    $pstyle = $pack_style_map[$pid] ?? 'cozy';
                                    $pbg = (string) ($pk['theme_url'] ?? '');
                                    $pframe = (string) ($pk['frame_url'] ?? '');
                                    $pbg_src = function_exists('hw_cosmetics_resolve_media_sources') ? hw_cosmetics_resolve_media_sources($pbg, false) : ['mp4' => '', 'webm' => ''];
                                    $pfr_src = function_exists('hw_cosmetics_resolve_media_sources') ? hw_cosmetics_resolve_media_sources($pframe, true) : ['mov' => '', 'webm' => ''];
                                    $pcat_def = function_exists('hw_cosmetic_packs_catalog') ? (hw_cosmetic_packs_catalog()[$pid] ?? []) : [];
                                    $pcursor = (string) ($pcat_def['cursor']['url'] ?? '');
                                    $ptitle = (string) ($pk['name'] ?? $pid);
                                ?>
                                    <button type="button" class="pf-cos-chip<?php echo $cos_active_pack_id === $pid ? ' is-active' : ''; ?>"
                                            data-hw-pf-equip-pack="<?php echo esc_attr($pid); ?>"
                                            data-pack-style="<?php echo esc_attr($pstyle); ?>"
                                            data-pack-bg="<?php echo esc_url($pbg); ?>"
                                            data-pack-bg-mp4="<?php echo esc_url((string) ($pbg_src['mp4'] ?? '')); ?>"
                                            data-pack-bg-webm="<?php echo esc_url((string) ($pbg_src['webm'] ?? '')); ?>"
                                            data-pack-frame="<?php echo esc_url($pframe); ?>"
                                            data-pack-frame-mov="<?php echo esc_url((string) ($pfr_src['mov'] ?? '')); ?>"
                                            data-pack-frame-webm="<?php echo esc_url((string) ($pfr_src['webm'] ?? '')); ?>"
                                            data-pack-cursor="<?php echo esc_url($pcursor); ?>"
                                            data-pack-title="<?php echo esc_attr($ptitle); ?>">
                                        <span class="pf-cos-chip__thumb">
                                            <?php if ($pbg !== '') : ?>
                                                <img src="<?php echo esc_url($pbg); ?>" alt="" loading="lazy" />
                                            <?php else : ?>
                                                <span class="pf-cos-chip__swatch s--<?php echo esc_attr($pstyle); ?>"></span>
                                            <?php endif; ?>
                                        </span>
                                        <span class="pf-cos-chip__name"><?php echo esc_html($ptitle); ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </section>

                        <?php foreach ($wardrobe_cats as $cat_key => $cat_title) :
                            $rows = $owned_by_cat[$cat_key] ?? [];
                            $eq_id = (int) ($cos_eq[$cat_key]['id'] ?? 0);
                            $default_label = $cos_active_pack_id !== '' ? __('Bundle default', 'default') : __('None', 'default');
                        ?>
                            <section class="pf-cos-group">
                                <header class="pf-cos-group__head">
                                    <h3 class="pf-cos-group__title"><?php echo esc_html($cat_title); ?></h3>
                                </header>
                                <div class="pf-cos-strip">
                                    <button type="button" class="pf-cos-chip<?php echo $eq_id === 0 ? ' is-active' : ''; ?>"
                                            data-hw-pf-cos-equip="0"
                                            data-cos-default-chip
                                            data-cos-cat="<?php echo esc_attr($cat_key); ?>"
                                            data-cos-style=""
                                            data-cos-img=""
                                            data-cos-epithet="">
                                        <span class="pf-cos-chip__thumb"><span><?php echo $cos_active_pack_id !== '' ? '✦' : '&mdash;'; ?></span></span>
                                        <span class="pf-cos-chip__name" data-cos-default-label><?php echo esc_html($default_label); ?></span>
                                    </button>
                                    <?php foreach ($rows as $row) :
                                        $rid = (int) ($row['id'] ?? 0);
                                        $rstyle = sanitize_key((string) ($row['meta']['style'] ?? ''));
                                        $rimg = (string) ($row['image_url'] ?? $row['meta']['image_url'] ?? '');
                                        $rkey = sanitize_key((string) ($row['asset_key'] ?? ''));
                                        $rsrc = ($cat_key === 'profile_backdrop' && function_exists('hw_cosmetics_resolve_media_sources'))
                                            ? hw_cosmetics_resolve_media_sources($rimg, false)
                                            : ['mp4' => '', 'webm' => ''];
                                        $rep = (string) ($row['meta']['epithet'] ?? '');
                                        $is_contain = in_array($cat_key, ['interaction_fx', 'reader_kit'], true);
                                    ?>
                                        <button type="button" class="pf-cos-chip<?php echo $eq_id === $rid ? ' is-active' : ''; ?>"
                                                data-hw-pf-cos-equip="<?php echo esc_attr((string) $rid); ?>"
                                                data-cos-cat="<?php echo esc_attr($cat_key); ?>"
                                                data-cos-key="<?php echo esc_attr($rkey); ?>"
                                                data-cos-style="<?php echo esc_attr($rstyle); ?>"
                                                data-cos-img="<?php echo esc_url($rimg); ?>"
                                                data-cos-mp4="<?php echo esc_url((string) ($rsrc['mp4'] ?? '')); ?>"
                                                data-cos-webm="<?php echo esc_url((string) ($rsrc['webm'] ?? '')); ?>"
                                                data-cos-epithet="<?php echo esc_attr($rep); ?>">
                                            <span class="pf-cos-chip__thumb<?php echo $is_contain ? ' is-contain' : ''; ?>">
                                                <?php if ($rimg !== '') : ?>
                                                    <img src="<?php echo esc_url($rimg); ?>" alt="" loading="lazy" />
                                                <?php else : ?>
                                                    <span class="pf-cos-chip__swatch s--<?php echo esc_attr($rstyle !== '' ? $rstyle : 'cozy'); ?>"></span>
                                                <?php endif; ?>
                                            </span>
                                            <span class="pf-cos-chip__name"><?php echo esc_html((string) ($row['name'] ?? '')); ?></span>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </section>
                        <?php endforeach; ?>

                        <div class="pf-customize-cosmetics-cta">
                            <div>
                                <strong><?php esc_html_e('Browse More in the Cosmetics Shop', 'default'); ?></strong>
                            </div>
                            <a class="cbtn sm" href="<?php echo esc_url($cosmetics_url); ?>"><?php esc_html_e('Open Cosmetics →', 'default'); ?></a>
                        </div>
                    </div>
                </div>

                <div class="pf-customize-panel" data-hw-customize-panel="borders" hidden>
                    <div class="pf-border-grid" role="radiogroup" aria-label="<?php esc_attr_e('Profile border frames', 'default'); ?>">
                        <label class="pf-border-opt<?php echo $equipped_frame_id === 0 ? ' is-selected' : ''; ?>">
                            <input type="radio" name="avatar_frame_id" value="0"<?php checked($equipped_frame_id, 0); ?> data-hw-border-opt>
                            <span class="pf-border-opt__stage">
                                <span class="pf-border-opt__av">
                                    <?php if ($avatar_url !== '') : ?>
                                        <img src="<?php echo esc_url($avatar_url); ?>" alt="" width="48" height="48">
                                    <?php else : ?>
                                        <span><?php echo esc_html($initials); ?></span>
                                    <?php endif; ?>
                                </span>
                            </span>
                            <span class="pf-border-opt__name"><?php esc_html_e('None', 'default'); ?></span>
                        </label>
                        <?php foreach ($owned_frames as $of) :
                            $of_id = (int) ($of['id'] ?? 0);
                            $of_rarity = sanitize_html_class((string) ($of['rarity'] ?? 'common'));
                            $of_scale = !empty($of['meta']['frame_scale']) ? (float) $of['meta']['frame_scale'] : 1.72;
                            $of_url = (string) ($of['frame_url'] ?? '');
                            $of_src = function_exists('hw_cosmetics_resolve_media_sources') ? hw_cosmetics_resolve_media_sources($of_url, true) : ['mov' => '', 'webm' => ''];
                        ?>
                            <label class="pf-border-opt<?php echo $equipped_frame_id === $of_id ? ' is-selected' : ''; ?>">
                                <input type="radio" name="avatar_frame_id" value="<?php echo esc_attr((string) $of_id); ?>"<?php checked($equipped_frame_id, $of_id); ?> data-hw-border-opt data-frame-url="<?php echo esc_url($of_url); ?>" data-frame-mov="<?php echo esc_url((string) ($of_src['mov'] ?? '')); ?>" data-frame-webm="<?php echo esc_url((string) ($of_src['webm'] ?? '')); ?>" data-frame-scale="<?php echo esc_attr(sprintf('%.2f', $of_scale)); ?>">
                                <span class="pf-border-opt__stage">
                                    <span class="pf-border-opt__av">
                                        <?php if ($avatar_url !== '') : ?>
                                            <img src="<?php echo esc_url($avatar_url); ?>" alt="" width="48" height="48">
                                        <?php else : ?>
                                            <span><?php echo esc_html($initials); ?></span>
                                        <?php endif; ?>
                                    </span>
                                    <img class="pf-border-opt__frame" src="<?php echo esc_url((string) $of['frame_url']); ?>" alt="" style="--hw-frame-scale:<?php echo esc_attr(sprintf('%.2f', $of_scale)); ?>;">
                                </span>
                                <span class="pf-border-opt__name"><?php echo esc_html((string) ($of['name'] ?? '')); ?></span>
                                <span class="md-chip r-<?php echo esc_attr($of_rarity); ?>"><?php echo esc_html(ucfirst((string) ($of['rarity'] ?? ''))); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="pf-customize-cosmetics-cta">
                        <div>
                            <strong><?php esc_html_e('More Borders & Cosmetics', 'default'); ?></strong>
                        </div>
                        <a class="cbtn sm" href="<?php echo esc_url($cosmetics_url); ?>"><?php esc_html_e('Open Cosmetics →', 'default'); ?></a>
                    </div>
                </div>

                <div class="pf-customize-panel" data-hw-customize-panel="banner" hidden>
                    <?php hw_profile_render_banner_customize_fieldset($config); ?>
                </div>

                <div class="pf-customize-panel" data-hw-customize-panel="stats" hidden>
                    <div class="pf-customize-toggles pf-stats-picker-grid" data-hw-customize-stats-group>
                        <?php foreach ($user_stats_catalog as $stat_key => $stat_label) :
                            $is_checked = in_array($stat_key, $selected_user_stats, true);
                        ?>
                            <label class="pf-customize-toggle">
                                <input type="checkbox" name="selected_stats[]" value="<?php echo esc_attr($stat_key); ?>"<?php checked($is_checked); ?> data-hw-stat-opt />
                                <span><?php echo esc_html($stat_label); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="pf-customize-modal__foot">
                    <p class="hw-profile__hint" data-hw-profile-msg hidden></p>
                    <button type="button" class="cbtn" data-hw-profile-customize-close><?php esc_html_e('Cancel', 'default'); ?></button>
                    <button type="submit" class="cbtn pri"><?php esc_html_e('Save profile', 'default'); ?></button>
                </div>
            </form>
        </div>
        <?php
    }
}
