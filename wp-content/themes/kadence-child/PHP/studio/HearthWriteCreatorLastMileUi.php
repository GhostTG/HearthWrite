<?php
/**
 * Wave 3C — Creator Last-Mile UIs (strict Clay tokens; no raw IDs, no helper subtitles).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_creator_last_mile_enqueue_ui')) {
    function hw_creator_last_mile_enqueue_ui(): void {
        static $enqueued = false;
        if ($enqueued) {
            return;
        }
        $enqueued = true;
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = is_file($dir . '/CSS/HearthWriteCreatorLastMile.min.css')
            ? '/CSS/HearthWriteCreatorLastMile.min.css'
            : '/CSS/HearthWriteCreatorLastMile.css';
        $js = is_file($dir . '/JS/HearthWriteCreatorLastMile.min.js')
            ? '/JS/HearthWriteCreatorLastMile.min.js'
            : '/JS/HearthWriteCreatorLastMile.js';
        if (is_file($dir . $css)) {
            wp_enqueue_style('kchw-hw-creator-last-mile', $uri . $css, [], (string) filemtime($dir . $css));
        }
        if (is_file($dir . $js)) {
            wp_enqueue_script('kchw-hw-creator-last-mile', $uri . $js, [], (string) filemtime($dir . $js), true);
            wp_localize_script('kchw-hw-creator-last-mile', 'HWCreatorLastMile', [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('hw_creator_last_mile_nonce'),
                'recsNonce' => wp_create_nonce('hw_story_recs_nonce'),
                'digestNonce' => wp_create_nonce('hw_digest_nonce'),
                'exportNonce' => wp_create_nonce('hw_story_export_nonce'),
            ]);
        }
    }
}

if (!function_exists('hw_creator_ui_author_atlas_maps')) {
    /**
     * Fetch Atlas maps belonging to a story (or author's stories) from hw_story_manager_entities.
     *
     * @return list<array{id:int,name:string}>
     */
    function hw_creator_ui_author_atlas_maps(int $story_id, int $user_id): array {
        global $wpdb;
        $table = function_exists('hw_reader_atlas_table_name')
            ? hw_reader_atlas_table_name('hw_story_manager_entities')
            : $wpdb->prefix . 'hw_story_manager_entities';
        if (function_exists('hw_reader_atlas_table_exists') && !hw_reader_atlas_table_exists($table)) {
            return [];
        }
        $rows = [];
        if ($story_id > 0) {
            $rows = $wpdb->get_results($wpdb->prepare(
                'SELECT id, name FROM %i WHERE story_id = %d AND entity_type = %s ORDER BY name ASC LIMIT 50',
                $table,
                $story_id,
                'map'
            ), ARRAY_A);
        }
        if ((!is_array($rows) || $rows === []) && $user_id > 0) {
            $sids = get_posts([
                'post_type' => 'story',
                'author' => $user_id,
                'post_status' => ['publish', 'draft', 'pending'],
                'posts_per_page' => 30,
                'fields' => 'ids',
                'no_found_rows' => true,
            ]);
            if (is_array($sids) && $sids !== []) {
                $rows = [];
                foreach (array_slice($sids, 0, 10) as $sid) {
                    $sub = $wpdb->get_results($wpdb->prepare(
                        'SELECT id, name FROM %i WHERE story_id = %d AND entity_type = %s ORDER BY name ASC LIMIT 20',
                        $table,
                        (int) $sid,
                        'map'
                    ), ARRAY_A);
                    if (is_array($sub)) {
                        $rows = array_merge($rows, $sub);
                    }
                }
            }
        }
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $mid = (int) ($r['id'] ?? 0);
            if ($mid <= 0) {
                continue;
            }
            $name = trim((string) ($r['name'] ?? ''));
            $out[] = [
                'id' => $mid,
                'name' => $name !== '' ? $name : sprintf(__('Map #%d', 'default'), $mid),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_creator_ui_hearth_recs_panel')) {
    /**
     * Studio -> Promotions: Hearth Recommendations & Author Swaps panel.
     *
     * @param array<string,mixed> $ctx
     */
    function hw_creator_ui_hearth_recs_panel(array $ctx): string {
        hw_creator_last_mile_enqueue_ui();
        $uid = get_current_user_id();
        $stories = is_array($ctx['stories'] ?? null) ? $ctx['stories'] : [];
        if ($stories === [] && $uid > 0) {
            $owned = get_posts([
                'post_type' => 'story',
                'author' => $uid,
                'post_status' => ['publish', 'draft', 'pending'],
                'posts_per_page' => 50,
                'orderby' => 'title',
                'order' => 'ASC',
                'no_found_rows' => true,
            ]);
            foreach ($owned as $sp) {
                if ($sp instanceof WP_Post) {
                    $stories[] = ['id' => (int) $sp->ID, 'title' => (string) get_the_title($sp->ID)];
                }
            }
        }
        $first_story_id = !empty($stories[0]['id']) ? (int) $stories[0]['id'] : 0;
        $active_recs = ($first_story_id > 0 && function_exists('hw_story_recs_get_active'))
            ? hw_story_recs_get_active($first_story_id)
            : [];
        $incoming = ($uid > 0 && function_exists('hw_story_recs_get_incoming_swaps'))
            ? hw_story_recs_get_incoming_swaps($uid)
            : [];

        $html = '<section class="hw-clm-panel" data-hw-clm-recs>';
        $html .= '<header class="hw-clm-head">';
        $html .= '<h3>' . esc_html__('Hearth Recommendations & Author Swaps', 'default') . '</h3>';
        $html .= '<span class="hw-clm-pill">' . esc_html(sprintf(__('%d / 3 active', 'default'), count($active_recs))) . '</span>';
        $html .= '</header>';

        if ($stories === []) {
            $html .= '<p class="hw-studio-empty">' . esc_html__('Publish a story first to add recommendations.', 'default') . '</p>';
            return $html . '</section>';
        }

        $html .= '<form class="hw-clm-form" data-hw-clm-rec-form>';
        $html .= '<div class="hw-clm-grid">';
        $html .= '<label class="hw-clm-field"><span>' . esc_html__('Your story', 'default') . '</span><select name="source_story_id" data-hw-clm-source-story>';
        foreach ($stories as $st) {
            if (!is_array($st)) {
                continue;
            }
            $html .= '<option value="' . esc_attr((string) (int) ($st['id'] ?? 0)) . '">' . esc_html((string) ($st['title'] ?? '')) . '</option>';
        }
        $html .= '</select></label>';

        $html .= '<div class="hw-clm-field hw-clm-picker" data-hw-clm-picker>';
        $html .= '<label for="hw-clm-story-search"><span>' . esc_html__('Recommended story', 'default') . '</span></label>';
        $html .= '<input id="hw-clm-story-search" type="search" placeholder="' . esc_attr__('Search by title…', 'default') . '" autocomplete="off" data-hw-clm-story-search>';
        $html .= '<input type="hidden" name="target_story_id" value="0" data-hw-clm-story-id>';
        $html .= '<div class="hw-clm-picker-menu" role="listbox" data-hw-clm-story-results hidden></div>';
        $html .= '</div>';
        $html .= '</div>';

        $html .= '<label class="hw-clm-field"><span>' . esc_html__('Short pitch', 'default') . '</span>';
        $html .= '<input type="text" name="blurb" maxlength="160" placeholder="' . esc_attr__('Why your readers will love this story…', 'default') . '"></label>';

        $html .= '<label class="hw-clm-toggle"><input type="checkbox" name="request_swap" value="1"><span>' . esc_html__('Request mutual swap', 'default') . '</span></label>';

        $html .= '<div class="hw-clm-actions"><button type="submit" class="cbtn pri">' . esc_html__('Save recommendation', 'default') . '</button>';
        $html .= '<span class="hw-clm-msg" data-hw-clm-msg role="status" hidden></span></div>';
        $html .= '</form>';

        if ($active_recs !== []) {
            $html .= '<div class="hw-clm-list"><h4>' . esc_html__('Active recommendations', 'default') . '</h4>';
            foreach ($active_recs as $rec) {
                if (!is_array($rec)) {
                    continue;
                }
                $tid = (int) ($rec['target_story_id'] ?? 0);
                $title = (string) ($rec['target_title'] ?? get_the_title($tid));
                $swap_state = (string) ($rec['swap_status'] ?? 'none');
                $html .= '<div class="hw-clm-row">';
                $html .= '<div><strong>' . esc_html($title) . '</strong>';
                if (!empty($rec['blurb'])) {
                    $html .= '<em>' . esc_html((string) $rec['blurb']) . '</em>';
                }
                $html .= '</div>';
                $html .= '<div class="hw-clm-row__acts">';
                if ($swap_state !== 'none') {
                    $html .= '<span class="hw-clm-pill">' . esc_html(ucfirst($swap_state)) . '</span>';
                }
                $html .= '<button type="button" class="cbtn" data-hw-clm-rec-remove data-source="' . esc_attr((string) $first_story_id) . '" data-target="' . esc_attr((string) $tid) . '">' . esc_html__('Remove', 'default') . '</button>';
                $html .= '</div></div>';
            }
            $html .= '</div>';
        }

        if ($incoming !== []) {
            $html .= '<div class="hw-clm-list"><h4>' . esc_html__('Incoming swap requests', 'default') . '</h4>';
            foreach ($incoming as $sw) {
                if (!is_array($sw)) {
                    continue;
                }
                $rec_id = (int) ($sw['id'] ?? 0);
                $src_title = (string) ($sw['source_title'] ?? '');
                $html .= '<div class="hw-clm-row">';
                $html .= '<div><strong>' . esc_html($src_title) . '</strong></div>';
                $html .= '<div class="hw-clm-row__acts">';
                $html .= '<button type="button" class="cbtn pri" data-hw-clm-swap-decide="accepted" data-rec-id="' . esc_attr((string) $rec_id) . '">' . esc_html__('Accept', 'default') . '</button>';
                $html .= '<button type="button" class="cbtn" data-hw-clm-swap-decide="declined" data-rec-id="' . esc_attr((string) $rec_id) . '">' . esc_html__('Decline', 'default') . '</button>';
                $html .= '</div></div>';
            }
            $html .= '</div>';
        }

        return $html . '</section>';
    }
}

if (!function_exists('hw_creator_ui_reader_digest_card')) {
    /**
     * /settings/ -> Notifications: Reader chapter email digest opt-in & cadence selector.
     */
    function hw_creator_ui_reader_digest_card(): string {
        if (!is_user_logged_in()) {
            return '';
        }
        hw_creator_last_mile_enqueue_ui();
        $uid = get_current_user_id();
        $cadence = function_exists('hw_digest_user_cadence') ? hw_digest_user_cadence($uid) : 'off';

        $html = '<div class="hw-clm-panel hw-clm-panel--compact" data-hw-clm-digest-card>';
        $html .= '<header class="hw-clm-head">';
        $html .= '<h3>' . esc_html__('Chapter Digest', 'default') . '</h3>';
        $html .= '</header>';
        $html .= '<div class="hw-clm-inline">';
        $html .= '<label class="hw-clm-field"><span>' . esc_html__('Email cadence', 'default') . '</span>';
        $html .= '<select data-hw-clm-digest-cadence>';
        $opts = [
            'off' => __('Off', 'default'),
            'daily' => __('Daily', 'default'),
            'weekly' => __('Weekly', 'default'),
        ];
        foreach ($opts as $val => $label) {
            $html .= '<option value="' . esc_attr($val) . '"' . selected($cadence, $val, false) . '>' . esc_html($label) . '</option>';
        }
        $html .= '</select></label>';
        $html .= '<button type="button" class="cbtn pri" data-hw-clm-digest-save>' . esc_html__('Save', 'default') . '</button>';
        $html .= '<span class="hw-clm-msg" data-hw-clm-msg role="status" hidden></span>';
        $html .= '</div></div>';
        return $html;
    }
}

if (!function_exists('hw_creator_ui_follow_digest_popover')) {
    /**
     * Story page Follow bar: compact digest cadence popover trigger.
     */
    function hw_creator_ui_follow_digest_popover(int $story_id, bool $is_following = false): string {
        if (!is_user_logged_in() || $story_id <= 0) {
            return '';
        }
        hw_creator_last_mile_enqueue_ui();
        $uid = get_current_user_id();
        $cadence = function_exists('hw_digest_user_cadence') ? hw_digest_user_cadence($uid) : 'off';

        $html = '<span class="hw-clm-follow-wrap" data-hw-clm-follow-digest data-following="' . ($is_following ? '1' : '0') . '">';
        $html .= '<button type="button" class="hw-action-btn hw-clm-digest-btn" data-hw-clm-digest-toggle aria-expanded="false">';
        $html .= esc_html__('Updates', 'default');
        $html .= '</button>';
        $html .= '<span class="hw-clm-follow-pop" data-hw-clm-digest-pop hidden>';
        $html .= '<strong>' . esc_html__('Chapter digest', 'default') . '</strong>';
        $html .= '<select data-hw-clm-digest-cadence aria-label="' . esc_attr__('Chapter digest cadence', 'default') . '">';
        $opts = [
            'off' => __('Off', 'default'),
            'daily' => __('Daily', 'default'),
            'weekly' => __('Weekly', 'default'),
        ];
        foreach ($opts as $val => $label) {
            $html .= '<option value="' . esc_attr($val) . '"' . selected($cadence, $val, false) . '>' . esc_html($label) . '</option>';
        }
        $html .= '</select>';
        $html .= '<span class="hw-clm-msg" data-hw-clm-msg role="status" hidden></span>';
        $html .= '</span></span>';
        return $html;
    }
}

if (!function_exists('hw_creator_ui_audience_mail_panel')) {
    /**
     * Studio -> Community: Author Subscriber CSV Export + Announcement Composer.
     */
    function hw_creator_ui_audience_mail_panel(int $user_id): string {
        hw_creator_last_mile_enqueue_ui();
        $user_id = $user_id > 0 ? $user_id : get_current_user_id();
        $stories = get_posts([
            'post_type' => 'story',
            'author' => $user_id,
            'post_status' => ['publish', 'draft'],
            'posts_per_page' => 50,
            'orderby' => 'title',
            'order' => 'ASC',
            'no_found_rows' => true,
        ]);
        $dispatch_on = function_exists('hw_author_announcements_dispatch_enabled')
            ? hw_author_announcements_dispatch_enabled()
            : false;

        $html = '<section class="hw-clm-panel" data-hw-clm-audience>';
        $html .= '<header class="hw-clm-head">';
        $html .= '<h3>' . esc_html__('Subscriber Mailing List & Announcements', 'default') . '</h3>';
        $html .= '<span class="hw-clm-pill">' . esc_html($dispatch_on ? __('Email active', 'default') : __('Email paused', 'default')) . '</span>';
        $html .= '</header>';

        $html .= '<div class="hw-clm-actions">';
        $html .= '<button type="button" class="cbtn" data-hw-clm-csv-export>' . esc_html__('Export subscribers (.csv)', 'default') . '</button>';
        $html .= '<span class="hw-clm-msg" data-hw-clm-csv-msg role="status" hidden></span>';
        $html .= '</div>';

        $html .= '<form class="hw-clm-form" data-hw-clm-announce-form>';
        $html .= '<div class="hw-clm-grid">';
        $html .= '<label class="hw-clm-field"><span>' . esc_html__('Audience', 'default') . '</span><select name="story_id">';
        $html .= '<option value="0">' . esc_html__('All followers', 'default') . '</option>';
        foreach ($stories as $st) {
            if (!($st instanceof WP_Post)) {
                continue;
            }
            $html .= '<option value="' . esc_attr((string) (int) $st->ID) . '">' . esc_html(get_the_title($st->ID)) . '</option>';
        }
        $html .= '</select></label>';
        $html .= '<label class="hw-clm-field"><span>' . esc_html__('Subject', 'default') . '</span>';
        $html .= '<input type="text" name="subject" maxlength="160" required placeholder="' . esc_attr__('Book 2 launches Friday…', 'default') . '"></label>';
        $html .= '</div>';
        $html .= '<label class="hw-clm-field"><span>' . esc_html__('Message', 'default') . '</span>';
        $html .= '<textarea name="body" rows="4" required placeholder="' . esc_attr__('Write an update for your readers…', 'default') . '"></textarea></label>';
        $html .= '<div class="hw-clm-actions"><button type="submit" class="cbtn pri">' . esc_html__('Send announcement', 'default') . '</button>';
        $html .= '<span class="hw-clm-msg" data-hw-clm-msg role="status" hidden></span></div>';
        $html .= '</form></section>';
        return $html;
    }
}

if (!function_exists('hw_creator_ui_chapter_tools_panel')) {
    /**
     * Studio -> Chapters: Separate Volume Stubs card and Chapter Atlas Map card,
     * aligned flush with the chapter editor column.
     */
    function hw_creator_ui_chapter_tools_panel(int $story_id, int $user_id): string {
        if ($story_id <= 0) {
            return '';
        }
        hw_creator_last_mile_enqueue_ui();
        $chapters = function_exists('hw_ad_chapter_list_for_story')
            ? hw_ad_chapter_list_for_story($story_id)
            : [];
        $stub_map = function_exists('hw_story_volume_stub_map')
            ? hw_story_volume_stub_map($story_id)
            : [];
        $atlas_maps = hw_creator_ui_author_atlas_maps($story_id, $user_id);

        $first_ch_id = !empty($chapters[0]['id']) ? (int) $chapters[0]['id'] : 0;
        $cur_embed = ($first_ch_id > 0 && function_exists('hw_chapter_atlas_embed_get'))
            ? hw_chapter_atlas_embed_get($first_ch_id)
            : ['map_id' => 0, 'spoiler_safe' => true];

        $html = '<div class="hw-clm-stack" data-hw-clm-chapter-tools data-story-id="' . esc_attr((string) $story_id) . '">';

        // Card 1: Volume Stubs
        $html .= '<section class="hw-clm-panel">';
        $html .= '<header class="hw-clm-head"><h3>' . esc_html__('Volume Stubs', 'default') . '</h3></header>';
        $html .= '<form class="hw-clm-form" data-hw-clm-stub-form>';
        $html .= '<input type="hidden" name="story_id" value="' . esc_attr((string) $story_id) . '">';
        $html .= '<div class="hw-clm-grid">';
        $html .= '<label class="hw-clm-field"><span>' . esc_html__('Volume', 'default') . '</span>';
        $html .= '<input type="number" name="volume_id" min="1" step="1" value="1" required></label>';
        $html .= '<label class="hw-clm-field"><span>' . esc_html__('Retail link', 'default') . '</span>';
        $html .= '<input type="url" name="retail_url" placeholder="https://www.amazon.com/dp/..."></label>';
        $html .= '</div>';
        $html .= '<label class="hw-clm-toggle"><input type="checkbox" name="stubbed" value="1"><span>' . esc_html__('Mark volume as stubbed', 'default') . '</span></label>';
        $html .= '<div class="hw-clm-actions"><button type="submit" class="cbtn pri">' . esc_html__('Save volume stub', 'default') . '</button>';
        $html .= '<span class="hw-clm-msg" data-hw-clm-msg role="status" hidden></span></div>';
        $html .= '</form>';

        if ($stub_map !== []) {
            $html .= '<div class="hw-clm-list">';
            foreach ($stub_map as $vid => $entry) {
                if (empty($entry['stubbed'])) {
                    continue;
                }
                $html .= '<div class="hw-clm-row"><strong>' . esc_html(sprintf(__('Volume %d', 'default'), (int) $vid)) . '</strong>';
                $html .= '<span class="hw-clm-pill">' . esc_html__('Stubbed', 'default') . '</span></div>';
            }
            $html .= '</div>';
        }
        $html .= '</section>';

        // Card 2: Chapter Atlas Map
        $html .= '<section class="hw-clm-panel">';
        $html .= '<header class="hw-clm-head"><h3>' . esc_html__('Chapter Atlas Map', 'default') . '</h3></header>';
        $html .= '<form class="hw-clm-form" data-hw-clm-atlas-form>';
        $html .= '<div class="hw-clm-grid">';
        $html .= '<label class="hw-clm-field"><span>' . esc_html__('Chapter', 'default') . '</span><select name="chapter_id">';
        foreach ($chapters as $ch) {
            if (!is_array($ch)) {
                continue;
            }
            $html .= '<option value="' . esc_attr((string) (int) ($ch['id'] ?? 0)) . '">' . esc_html((string) ($ch['title'] ?? '')) . '</option>';
        }
        $html .= '</select></label>';
        $html .= '<label class="hw-clm-field"><span>' . esc_html__('Atlas map', 'default') . '</span><select name="map_id">';
        $html .= '<option value="0">' . esc_html__('None', 'default') . '</option>';
        foreach ($atlas_maps as $am) {
            $mid = (int) $am['id'];
            $html .= '<option value="' . esc_attr((string) $mid) . '"' . selected((int) ($cur_embed['map_id'] ?? 0), $mid, false) . '>' . esc_html((string) $am['name']) . '</option>';
        }
        $html .= '</select></label>';
        $html .= '</div>';
        $html .= '<label class="hw-clm-toggle"><input type="checkbox" name="spoiler_safe" value="1"' . checked(!empty($cur_embed['spoiler_safe']), true, false) . '><span>' . esc_html__('Spoiler-safe mode', 'default') . '</span></label>';
        $html .= '<div class="hw-clm-actions"><button type="submit" class="cbtn pri">' . esc_html__('Save map embed', 'default') . '</button>';
        $html .= '<span class="hw-clm-msg" data-hw-clm-msg role="status" hidden></span></div>';
        $html .= '</form>';
        $html .= '</section>';

        $html .= '</div>';
        return $html;
    }
}

if (!function_exists('hw_chapter_atlas_map_embed_html')) {
    /**
     * Chapter Reader pre/post note: Interactive Atlas map card when a map is attached.
     */
    function hw_chapter_atlas_map_embed_html(int $chapter_id): string {
        if ($chapter_id <= 0 || !function_exists('hw_chapter_atlas_embed_get')) {
            return '';
        }
        $embed = hw_chapter_atlas_embed_get($chapter_id);
        $map_id = (int) ($embed['map_id'] ?? 0);
        if ($map_id <= 0) {
            return '';
        }
        hw_creator_last_mile_enqueue_ui();
        $story_id = (int) get_post_meta($chapter_id, 'story', true);
        if ($story_id <= 0) {
            $story_id = (int) get_post_meta($chapter_id, '_hw_story_id', true);
        }
        $story_url = $story_id > 0 ? get_permalink($story_id) : '';
        $atlas_url = $story_url ? add_query_arg(['hw_tab' => 'lore', 'map' => $map_id], $story_url) : '#atlas';
        $spoiler_safe = !empty($embed['spoiler_safe']);

        $html = '<aside class="hw-clm-atlas-card" data-hw-chapter-atlas-card data-map-id="' . esc_attr((string) $map_id) . '" data-spoiler-safe="' . ($spoiler_safe ? '1' : '0') . '">';
        $html .= '<div class="hw-clm-atlas-card__meta">';
        $html .= '<strong>' . esc_html__('Chapter Atlas Map', 'default') . '</strong>';
        $html .= '</div>';
        $html .= '<a class="cbtn" href="' . esc_url($atlas_url) . '">' . esc_html__('Open Atlas', 'default') . '</a>';
        $html .= '</aside>';
        return $html;
    }
}
