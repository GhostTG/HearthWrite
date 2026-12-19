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

if (!function_exists('hw_profile_clay_banner_editor')) {
    /**
     * Owner-only banner controls. Hidden fields repeat the current profile
     * values the existing save handler would otherwise blank.
     *
     * @param array<string,mixed> $cx
     * @param list<string> $featured
     * @param array<string,mixed> $hearth
     * @param array<string,mixed> $hero_stats
     */
    function hw_profile_clay_banner_editor(array $cx, string $bio, bool $digest_on, array $featured, array $hearth, array $hero_stats, string $footer_quote): void {
        if (!function_exists('hw_profile_render_banner_customize_fieldset')) {
            return;
        }
        $config = isset($cx['banner_config']) && is_array($cx['banner_config']) ? $cx['banner_config'] : [];
        $social = isset($cx['social']) && is_array($cx['social']) ? $cx['social'] : [];
        $loves = isset($hearth['loves']) && is_array($hearth['loves']) ? $hearth['loves'] : [];
        $tags = isset($hearth['identity_tags']) && is_array($hearth['identity_tags']) ? $hearth['identity_tags'] : [];
        $reader_stats = isset($hero_stats['reader']) && is_array($hero_stats['reader']) ? array_values($hero_stats['reader']) : [];
        $author_stats = isset($hero_stats['author']) && is_array($hero_stats['author']) ? array_values($hero_stats['author']) : [];
        $check = static function (string $name, bool $on): void {
            echo '<input type="checkbox" name="' . esc_attr($name) . '" value="1"' . ($on ? ' checked' : '') . ' hidden>';
        };
        $cosmetics_url = home_url('/cosmetics/#inventory');
        ?>
        <div class="pf-customize-backdrop" data-hw-profile-customize-backdrop hidden></div>
        <div class="pf-customize-modal" data-hw-profile-customize role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('Customize profile', 'default'); ?>" hidden>
            <div class="pf-customize-modal__head">
                <h2 class="pf-customize-modal__title"><?php esc_html_e('Customize profile', 'default'); ?></h2>
                <button type="button" class="pf-customize-modal__close" data-hw-profile-customize-close aria-label="<?php esc_attr_e('Close', 'default'); ?>">&times;</button>
            </div>
            <div class="pf-customize-tabs" role="tablist" aria-label="<?php esc_attr_e('Customize sections', 'default'); ?>">
                <button type="button" class="pf-customize-tab is-active" role="tab" aria-selected="true" data-hw-customize-section="identity"><?php esc_html_e('Identity', 'default'); ?></button>
                <button type="button" class="pf-customize-tab" role="tab" aria-selected="false" data-hw-customize-section="banner"><?php esc_html_e('Banner', 'default'); ?></button>
                <button type="button" class="pf-customize-tab" role="tab" aria-selected="false" data-hw-customize-section="sections"><?php esc_html_e('Sections & Cosmetics', 'default'); ?></button>
            </div>
            <form class="pf-banner-edit__form" data-hw-profile-bio>
                <input type="hidden" name="location" value="<?php echo esc_attr((string) ($cx['location'] ?? '')); ?>">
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
                <?php
                $check('digest', (bool) $digest_on);
                $check('show_shelf_public', !empty($hearth['show_shelf']));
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
                    <label class="pf-customize-field">
                        <span><?php esc_html_e('About me / Bio', 'default'); ?></span>
                        <textarea name="bio" rows="3" maxlength="360" placeholder="<?php esc_attr_e('Tell readers what you write or love reading…', 'default'); ?>"><?php echo esc_textarea($bio); ?></textarea>
                    </label>
                    <div class="pf-customize-grid2">
                        <label class="pf-customize-field">
                            <span><?php esc_html_e('Tagline', 'default'); ?></span>
                            <input type="text" name="tagline" maxlength="100" value="<?php echo esc_attr((string) ($cx['tagline'] ?? '')); ?>" placeholder="<?php esc_attr_e('Short line under your name', 'default'); ?>">
                        </label>
                        <label class="pf-customize-field">
                            <span><?php esc_html_e('Currently writing', 'default'); ?></span>
                            <input type="text" name="currently_writing" maxlength="100" value="<?php echo esc_attr((string) ($cx['currently_writing'] ?? '')); ?>" placeholder="<?php esc_attr_e('Working title or draft', 'default'); ?>">
                        </label>
                    </div>
                    <label class="pf-customize-field">
                        <span><?php esc_html_e('Footer quote', 'default'); ?></span>
                        <input type="text" name="footer_quote" maxlength="160" value="<?php echo esc_attr($footer_quote); ?>" placeholder="<?php esc_attr_e('Optional closing line for your profile', 'default'); ?>">
                    </label>
                    <div class="pf-customize-grid3">
                        <label class="pf-customize-field">
                            <span><?php esc_html_e('X / Twitter', 'default'); ?></span>
                            <input type="text" name="social_twitter" maxlength="80" value="<?php echo esc_attr((string) ($social['twitter'] ?? '')); ?>" placeholder="@handle">
                        </label>
                        <label class="pf-customize-field">
                            <span><?php esc_html_e('Instagram', 'default'); ?></span>
                            <input type="text" name="social_instagram" maxlength="80" value="<?php echo esc_attr((string) ($social['instagram'] ?? '')); ?>" placeholder="@handle">
                        </label>
                        <label class="pf-customize-field">
                            <span><?php esc_html_e('Website', 'default'); ?></span>
                            <input type="url" name="social_website" maxlength="200" value="<?php echo esc_attr((string) ($social['website'] ?? '')); ?>" placeholder="https://">
                        </label>
                    </div>
                </div>

                <div class="pf-customize-panel" data-hw-customize-panel="banner" hidden>
                    <?php hw_profile_render_banner_customize_fieldset($config); ?>
                </div>

                <div class="pf-customize-panel" data-hw-customize-panel="sections" hidden>
                    <div class="pf-customize-toggles">
                        <label class="pf-customize-toggle">
                            <input type="checkbox" name="show_writing" value="1"<?php checked(!empty($cx['show_writing'])); ?>>
                            <span><?php esc_html_e('Show writing & published works', 'default'); ?></span>
                        </label>
                        <label class="pf-customize-toggle">
                            <input type="checkbox" name="show_reading" value="1"<?php checked(!empty($cx['show_reading'])); ?>>
                            <span><?php esc_html_e('Show reading activity & streaks', 'default'); ?></span>
                        </label>
                        <label class="pf-customize-toggle">
                            <input type="checkbox" name="show_shelf" value="1"<?php checked(!empty($cx['show_shelf'])); ?>>
                            <span><?php esc_html_e('Show favorite stories shelf', 'default'); ?></span>
                        </label>
                        <label class="pf-customize-toggle">
                            <input type="checkbox" name="show_social" value="1"<?php checked(!empty($cx['show_social'])); ?>>
                            <span><?php esc_html_e('Show social links & communities', 'default'); ?></span>
                        </label>
                        <label class="pf-customize-toggle">
                            <input type="checkbox" name="show_guestbook" value="1"<?php checked(!empty($hearth['show_guestbook'])); ?>>
                            <span><?php esc_html_e('Show public guestbook', 'default'); ?></span>
                        </label>
                        <label class="pf-customize-toggle">
                            <input type="checkbox" name="show_progression_title" value="1"<?php checked(!empty($cx['show_progression_title'])); ?>>
                            <span><?php esc_html_e('Show Storyteller / Reader rank title', 'default'); ?></span>
                        </label>
                    </div>
                    <div class="pf-customize-cosmetics-cta">
                        <div>
                            <strong><?php esc_html_e('Frames, Badges & Site Themes', 'default'); ?></strong>
                            <span><?php esc_html_e('Equip avatar frames, gilded names, and room theme packs in Cosmetics.', 'default'); ?></span>
                        </div>
                        <a class="cbtn sm" href="<?php echo esc_url($cosmetics_url); ?>"><?php esc_html_e('Open Cosmetics →', 'default'); ?></a>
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
