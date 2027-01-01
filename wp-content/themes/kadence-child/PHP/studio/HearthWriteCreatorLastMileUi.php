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
                'nonce' => wp_create_nonce('hw_author_dash_nonce'),
                'storyNonce' => wp_create_nonce('hw_story_nonce'),
                'recsNonce' => wp_create_nonce('hw_story_recs_nonce'),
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
                'name' => $name !== '' ? $name : __('Story map', 'default'),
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
        $html .= '<label class="hw-clm-field"><span>' . esc_html__('Your story', 'default') . '</span><select name="from_story_id" data-hw-clm-source-story>';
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
        $html .= '<input type="hidden" name="to_story_id" value="0" data-hw-clm-story-id>';
        $html .= '<div class="hw-clm-picker-menu" role="listbox" data-hw-clm-story-results hidden></div>';
        $html .= '</div>';
        $html .= '</div>';

        $html .= '<label class="hw-clm-field"><span>' . esc_html__('Short pitch', 'default') . '</span>';
        $html .= '<input type="text" name="blurb" maxlength="160" placeholder="' . esc_attr__('Why your readers will love this story…', 'default') . '"></label>';

        $html .= '<label class="hw-clm-toggle"><input type="checkbox" name="request_mutual" value="1"><span>' . esc_html__('Request mutual swap', 'default') . '</span></label>';

        $html .= '<div class="hw-clm-actions"><button type="submit" class="cbtn pri">' . esc_html__('Save recommendation', 'default') . '</button>';
        $html .= '<span class="hw-clm-msg" data-hw-clm-msg role="status" hidden></span></div>';
        $html .= '</form>';

        if ($active_recs !== []) {
            $html .= '<div class="hw-clm-list"><h4>' . esc_html__('Active recommendations', 'default') . '</h4>';
            foreach ($active_recs as $rec) {
                if (!is_array($rec)) {
                    continue;
                }
                $tid = (int) ($rec['to_story_id'] ?? 0);
                $title = (string) ($rec['title'] ?? get_the_title($tid));
                $is_mutual = !empty($rec['is_mutual']);
                $html .= '<div class="hw-clm-row">';
                $html .= '<div><strong>' . esc_html($title) . '</strong>';
                if (!empty($rec['blurb'])) {
                    $html .= '<em>' . esc_html((string) $rec['blurb']) . '</em>';
                }
                $html .= '</div>';
                $html .= '<div class="hw-clm-row__acts">';
                if ($is_mutual) {
                    $html .= '<span class="hw-clm-pill">' . esc_html__('Mutual', 'default') . '</span>';
                }
                $html .= '<button type="button" class="cbtn" data-hw-clm-rec-remove data-from-story="' . esc_attr((string) $first_story_id) . '" data-to-story="' . esc_attr((string) $tid) . '">' . esc_html__('Remove', 'default') . '</button>';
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
                $src_title = (string) ($sw['from_story_title'] ?? '');
                $to_title = (string) ($sw['to_story_title'] ?? '');
                $html .= '<div class="hw-clm-row">';
                $html .= '<div><strong>' . esc_html($src_title) . '</strong>';
                if ($to_title !== '') {
                    $html .= '<em>' . esc_html($to_title) . '</em>';
                }
                $html .= '</div>';
                $html .= '<div class="hw-clm-row__acts">';
                $html .= '<button type="button" class="cbtn pri" data-hw-clm-swap-decision="accept" data-rec-id="' . esc_attr((string) $rec_id) . '">' . esc_html__('Accept', 'default') . '</button>';
                $html .= '<button type="button" class="cbtn" data-hw-clm-swap-decision="decline" data-rec-id="' . esc_attr((string) $rec_id) . '">' . esc_html__('Decline', 'default') . '</button>';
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
        $allow_export = (string) get_user_meta($uid, 'hw_allow_author_email_export', true) === '1';

        $html = '<div class="hw-clm-panel hw-clm-panel--compact" data-hw-clm-digest-card data-hw-clm-digest-root>';
        $html .= '<header class="hw-clm-head">';
        $html .= '<h3>' . esc_html__('Story Digest', 'default') . '</h3>';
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
        $html .= '</div>';
        $html .= '<label class="hw-clm-toggle"><input type="checkbox" name="allow_author_email_export" value="1"' . checked($allow_export, true, false) . ' data-hw-clm-email-export-toggle><span>' . esc_html__('Share email with followed authors', 'default') . '</span></label>';
        $html .= '</div>';
        return $html;
    }
}

if (!function_exists('hw_creator_ui_follow_digest_popup')) {
    /**
     * Story page post-follow popover: dense two-stage non-blocking Clay card anchored
     * beneath the Following button to opt into Story Digest and choose notification interval.
     */
    function hw_creator_ui_follow_digest_popup(int $story_id): string {
        if (!is_user_logged_in() || $story_id <= 0) {
            return '';
        }
        hw_creator_last_mile_enqueue_ui();
        $uid = get_current_user_id();
        $cadence = function_exists('hw_digest_user_cadence') ? hw_digest_user_cadence($uid) : 'off';

        $html = '<aside class="hw-clm-digest-popup" data-hw-clm-digest-popup data-hw-clm-digest-root data-stage="compact" data-story-id="' . esc_attr((string) $story_id) . '" role="region" aria-label="' . esc_attr__('Story Digest', 'default') . '" hidden>';
        $html .= '<header class="hw-clm-popup__head">';
        $html .= '<h3>' . esc_html__('Story Digest', 'default') . '</h3>';
        $html .= '<button type="button" class="hw-clm-popup__close" data-hw-clm-popup-close aria-label="' . esc_attr__('Close', 'default') . '">&times;</button>';
        $html .= '</header>';

        $html .= '<div class="hw-clm-popup__compact" data-hw-clm-stage-compact>';
        $html .= '<span class="hw-clm-popup__prompt">' . esc_html__('Add to digest?', 'default') . '</span>';
        $html .= '<button type="button" class="cbtn pri sm" data-hw-clm-popup-expand>' . esc_html__('Set interval', 'default') . '</button>';
        $html .= '</div>';

        $html .= '<div class="hw-clm-popup__expanded" data-hw-clm-stage-expanded hidden>';
        $html .= '<div class="hw-clm-interval-seg" role="radiogroup" aria-label="' . esc_attr__('Story Digest interval', 'default') . '">';
        $opts = [
            'daily' => __('Daily', 'default'),
            'weekly' => __('Weekly', 'default'),
            'off' => __('Off', 'default'),
        ];
        foreach ($opts as $val => $label) {
            $html .= '<label class="hw-clm-interval-opt">';
            $html .= '<input type="radio" name="hw_clm_digest_interval" value="' . esc_attr($val) . '"' . checked($cadence, $val, false) . '>';
            $html .= '<span>' . esc_html($label) . '</span>';
            $html .= '</label>';
        }
        $html .= '</div>';
        $html .= '<div class="hw-clm-popup__actions">';
        $html .= '<button type="button" class="cbtn pri sm" data-hw-clm-popup-save>' . esc_html__('Save', 'default') . '</button>';
        $html .= '<span class="hw-clm-msg" data-hw-clm-msg role="status" hidden></span>';
        $html .= '</div></div>';

        $html .= '</aside>';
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
        $dispatch_on = function_exists('hw_creator_email_dispatch_enabled')
            ? hw_creator_email_dispatch_enabled()
            : false;

        $html = '<section class="hw-clm-panel" data-hw-clm-audience>';
        $html .= '<header class="hw-clm-head">';
        $html .= '<h3>' . esc_html__('Subscriber Mailing List & Announcements', 'default') . '</h3>';
        $html .= '<span class="hw-clm-pill">' . esc_html($dispatch_on ? __('Email active', 'default') : __('Email paused', 'default')) . '</span>';
        $html .= '</header>';

        $html .= '<div class="hw-clm-actions">';
        $html .= '<button type="button" class="cbtn" data-hw-clm-csv-export>' . esc_html__('Export subscribers', 'default') . '</button>';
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

if (!function_exists('hw_creator_ui_story_volume_choices')) {
    /**
     * Real `story_volume` post ID => label for a story's volumes.
     *
     * @return array<int,string>
     */
    function hw_creator_ui_story_volume_choices(int $story_id): array {
        $out = [];
        if (function_exists('hw_story_get_volumes')) {
            $vols = hw_story_get_volumes($story_id, ['publish', 'draft', 'pending', 'private']);
            foreach ($vols as $idx => $v) {
                $vid = (int) ($v['id'] ?? 0);
                if ($vid <= 0) {
                    continue;
                }
                $vn = (int) ($v['number'] ?? 0);
                if ($vn <= 0) {
                    $vn = $idx + 1;
                }
                $title = trim((string) ($v['title'] ?? ''));
                $base = sprintf(__('Volume %d', 'default'), $vn);
                $out[$vid] = ($title !== '' && strcasecmp($title, $base) !== 0) ? $base . ' · ' . $title : $base;
            }
            return $out;
        }

        $vols = get_posts([
            'post_type' => 'story_volume',
            'post_status' => ['publish', 'draft', 'pending', 'private'],
            'posts_per_page' => 99,
            'meta_query' => [
                ['key' => 'volume_story', 'value' => (string) $story_id],
            ],
            'no_found_rows' => true,
        ]);
        foreach ($vols as $idx => $v) {
            if (!($v instanceof WP_Post)) {
                continue;
            }
            $vn = (int) get_post_meta($v->ID, 'volume_number', true);
            if ($vn <= 0) {
                $vn = $idx + 1;
            }
            $title = trim((string) get_the_title($v->ID));
            $base = sprintf(__('Volume %d', 'default'), $vn);
            $out[(int) $v->ID] = ($title !== '' && strcasecmp($title, $base) !== 0) ? $base . ' · ' . $title : $base;
        }
        return $out;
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
        $volume_choices = hw_creator_ui_story_volume_choices($story_id);
        $volume_stubs = [];
        foreach ($volume_choices as $vid => $vlabel) {
            $volume_stubs[$vid] = function_exists('hw_volume_stub_info')
                ? hw_volume_stub_info((int) $vid)
                : ['stubbed' => false, 'sample_chapters' => 3, 'store_url' => '', 'store_label' => ''];
        }
        $atlas_maps = hw_creator_ui_author_atlas_maps($story_id, $user_id);

        $first_ch_id = !empty($chapters[0]['id']) ? (int) $chapters[0]['id'] : 0;
        $cur_embed = ($first_ch_id > 0 && function_exists('hw_chapter_atlas_embed_get'))
            ? hw_chapter_atlas_embed_get($first_ch_id)
            : ['map_id' => 0, 'spoiler_safe' => true];

        $html = '<div class="hw-clm-stack" data-hw-clm-chapter-tools data-story-id="' . esc_attr((string) $story_id) . '">';

        // Card 1: Volume Stubs
        $html .= '<section class="hw-clm-panel">';
        $html .= '<header class="hw-clm-head"><h3>' . esc_html__('Sold in stores only', 'default') . '</h3></header>';
        if ($volume_choices === []) {
            $html .= '<p class="hw-studio-empty">' . esc_html__('Add a volume in Story Structure first.', 'default') . '</p>';
        } else {
            $first_vid = (int) array_key_first($volume_choices);
            $first_info = $volume_stubs[$first_vid] ?? ['stubbed' => false, 'sample_chapters' => 3, 'store_url' => '', 'store_label' => ''];
            $html .= '<form class="hw-clm-form" data-hw-clm-stub-form>';
            $html .= '<input type="hidden" name="story_id" value="' . esc_attr((string) $story_id) . '">';
            $html .= '<div class="hw-clm-grid">';
            $html .= '<label class="hw-clm-field"><span>' . esc_html__('Volume', 'default') . '</span>';
            $html .= '<select name="volume_id" required>';
            foreach ($volume_choices as $vid => $vlabel) {
                $info = $volume_stubs[$vid];
                $is_store = !empty($info['stubbed']);
                $html .= '<option value="' . esc_attr((string) (int) $vid) . '"'
                    . ' data-stubbed="' . ($is_store ? '1' : '0') . '"'
                    . ' data-sample-chapters="' . esc_attr((string) (int) ($info['sample_chapters'] ?? 3)) . '"'
                    . ' data-store-url="' . esc_attr((string) ($info['store_url'] ?? '')) . '"'
                    . ' data-store-label="' . esc_attr((string) ($info['store_label'] ?? '')) . '">'
                    . esc_html($vlabel . ($is_store ? ' — ' . __('In stores', 'default') : '')) . '</option>';
            }
            $html .= '</select></label>';
            $html .= '<label class="hw-clm-field"><span>' . esc_html__('Retail link', 'default') . '</span>';
            $html .= '<input type="url" name="store_url" value="' . esc_attr((string) ($first_info['store_url'] ?? '')) . '" placeholder="https://www.amazon.com/dp/..."></label>';
            $html .= '</div>';
            $html .= '<div class="hw-clm-grid">';
            $html .= '<label class="hw-clm-field"><span>' . esc_html__('Sample chapters', 'default') . '</span>';
            $html .= '<input type="number" name="sample_chapters" min="0" max="20" value="' . esc_attr((string) (int) ($first_info['sample_chapters'] ?? 3)) . '"></label>';
            $html .= '<label class="hw-clm-field"><span>' . esc_html__('Store label', 'default') . '</span>';
            $html .= '<input type="text" name="store_label" maxlength="80" value="' . esc_attr((string) ($first_info['store_label'] ?? '')) . '" placeholder="' . esc_attr__('Available on Kindle Unlimited', 'default') . '"></label>';
            $html .= '</div>';
            $html .= '<label class="hw-clm-toggle"><input type="checkbox" name="stubbed" value="1"' . checked(!empty($first_info['stubbed']), true, false) . '><span>' . esc_html__('Sold in stores only', 'default') . '</span></label>';
            $html .= '<div class="hw-clm-actions"><button type="submit" class="cbtn pri">' . esc_html__('Save', 'default') . '</button>';
            $html .= '<span class="hw-clm-msg" data-hw-clm-msg role="status" hidden></span></div>';
            $html .= '</form>';

            $stubbed_rows = [];
            foreach ($volume_choices as $vid => $vlabel) {
                if (!empty($volume_stubs[$vid]['stubbed'])) {
                    $stubbed_rows[$vid] = $vlabel;
                }
            }
            if ($stubbed_rows !== []) {
                $html .= '<div class="hw-clm-list">';
                foreach ($stubbed_rows as $vid => $vlabel) {
                    $html .= '<div class="hw-clm-row"><strong>' . esc_html($vlabel) . '</strong>';
                    $html .= '<span class="hw-clm-pill">' . esc_html__('In stores', 'default') . '</span></div>';
                }
                $html .= '</div>';
            }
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
        $html .= '<label class="hw-clm-toggle"><input type="checkbox" name="spoiler_safe" value="1"' . checked(!empty($cur_embed['spoiler_safe']), true, false) . '><span>' . esc_html__('Hide later chapters', 'default') . '</span></label>';
        $html .= '<div class="hw-clm-actions"><button type="submit" class="cbtn pri">' . esc_html__('Save map', 'default') . '</button>';
        $html .= '<span class="hw-clm-msg" data-hw-clm-msg role="status" hidden></span></div>';
        $html .= '</form>';
        $html .= '</section>';

        $html .= '</div>';
        return $html;
    }
}

if (!function_exists('hw_chapter_atlas_embed_get')) {
    /**
     * Chapter atlas embed settings. Reads the hw_chapter_atlas_map array written by
     * the Studio embed form, falling back to the legacy split meta keys.
     *
     * @return array{map_id:int,spoiler_safe:bool}
     */
    function hw_chapter_atlas_embed_get(int $chapter_id): array {
        $meta = get_post_meta($chapter_id, 'hw_chapter_atlas_map', true);
        if (is_array($meta) && array_key_exists('map_id', $meta)) {
            return [
                'map_id' => absint($meta['map_id']),
                'spoiler_safe' => !array_key_exists('spoiler_safe', $meta) || !empty($meta['spoiler_safe']),
            ];
        }
        return [
            'map_id' => absint(get_post_meta($chapter_id, 'hw_chapter_atlas_map_id', true)),
            'spoiler_safe' => true,
        ];
    }
}

if (!function_exists('hw_chapter_atlas_map_info')) {
    /**
     * Fetch public preview metadata for an embedded Atlas map (name, preset, setting, thumbnail URL).
     * When `$story_id > 0`, enforces same-story ownership to prevent cross-story leaks.
     *
     * @return array{found:bool,reader_visible:bool,name:string,summary:string,preset:string,setting:string,lighting:string,image_url:string}
     */
    function hw_chapter_atlas_map_info(int $map_id, int $story_id = 0): array {
        $empty = [
            'found' => false,
            'reader_visible' => false,
            'name' => '',
            'summary' => '',
            'preset' => 'world',
            'setting' => 'fantasy',
            'lighting' => 'day',
            'image_url' => '',
        ];
        global $wpdb;
        if ($map_id <= 0 || !isset($wpdb)) {
            return $empty;
        }
        $table = function_exists('hw_reader_atlas_table_name')
            ? hw_reader_atlas_table_name('hw_story_manager_entities')
            : $wpdb->prefix . 'hw_story_manager_entities';
        if (function_exists('hw_reader_atlas_table_exists') && !hw_reader_atlas_table_exists($table)) {
            return $empty;
        }
        if ($story_id > 0) {
            $row = $wpdb->get_row($wpdb->prepare(
                'SELECT name, summary, media_id, attrs FROM %i WHERE id = %d AND story_id = %d AND entity_type = %s',
                $table,
                $map_id,
                $story_id,
                'map'
            ), ARRAY_A);
        } else {
            $row = $wpdb->get_row($wpdb->prepare(
                'SELECT name, summary, media_id, attrs FROM %i WHERE id = %d AND entity_type = %s',
                $table,
                $map_id,
                'map'
            ), ARRAY_A);
        }
        if (!is_array($row)) {
            return $empty;
        }
        $attrs = function_exists('hw_reader_atlas_decode_attrs')
            ? hw_reader_atlas_decode_attrs($row['attrs'] ?? '')
            : (is_string($row['attrs'] ?? null) ? (json_decode((string) $row['attrs'], true) ?: []) : []);
        $reader_visible = (($attrs['reader_visible'] ?? '') === '1');
        $media_id = (int) ($row['media_id'] ?? 0);
        $image_url = $media_id > 0 ? (string) wp_get_attachment_image_url($media_id, 'medium') : '';
        if ($image_url === '' && !empty($attrs['image_url']) && is_string($attrs['image_url'])) {
            $image_url = esc_url_raw($attrs['image_url'], ['http', 'https']);
        }
        $preset = sanitize_key((string) ($attrs['preset'] ?? (($attrs['base'] ?? '') === 'image' ? 'image' : 'world')));
        if ($preset === '') {
            $preset = 'world';
        }
        $setting = sanitize_key((string) ($attrs['map_setting'] ?? 'fantasy'));
        if ($setting === '') {
            $setting = 'fantasy';
        }
        $lighting = sanitize_key((string) ($attrs['map_lighting'] ?? ($preset === 'dungeon' ? 'night' : 'day')));
        return [
            'found' => true,
            'reader_visible' => $reader_visible,
            'name' => trim((string) ($row['name'] ?? '')),
            'summary' => trim((string) ($row['summary'] ?? '')),
            'preset' => $preset,
            'setting' => $setting,
            'lighting' => $lighting,
            'image_url' => $image_url,
        ];
    }
}

if (!function_exists('hw_chapter_atlas_map_title')) {
    /**
     * Author-given name of an Atlas map, or '' when unknown.
     */
    function hw_chapter_atlas_map_title(int $map_id, int $story_id = 0): string {
        $info = hw_chapter_atlas_map_info($map_id, $story_id);
        return (string) ($info['name'] ?? '');
    }
}

if (!function_exists('hw_chapter_atlas_preview_svg')) {
    /**
     * Crisp token-styled inline SVG cartography miniature for Chapter Atlas embed cards.
     */
    function hw_chapter_atlas_preview_svg(string $preset): string {
        $preset = sanitize_key($preset);
        $body = '';
        if ($preset === 'city') {
            $body = '<rect x="0" y="0" width="96" height="60" fill="var(--well)"/>'
                . '<path d="M0 44 Q32 38 64 46 T96 42 L96 60 L0 60 Z" fill="var(--info)" opacity="0.22"/>'
                . '<path d="M12 10 H84 M16 24 H80 M12 36 H82 M28 6 V42 M52 6 V44 M72 8 V40" stroke="var(--cline)" stroke-width="1.5"/>'
                . '<rect x="16" y="13" width="9" height="8" rx="1" fill="var(--cbtn)" opacity="0.65"/>'
                . '<rect x="33" y="12" width="14" height="9" rx="1" fill="var(--gold)" opacity="0.55"/>'
                . '<rect x="57" y="14" width="11" height="7" rx="1" fill="var(--muted)" opacity="0.45"/>'
                . '<rect x="32" y="27" width="16" height="6" rx="1" fill="var(--cbtn)" opacity="0.45"/>'
                . '<circle cx="40" cy="18" r="3" fill="var(--cbtn)" stroke="var(--surface)" stroke-width="1.2"/>';
        } elseif ($preset === 'floorplan') {
            $body = '<rect x="0" y="0" width="96" height="60" fill="var(--well)"/>'
                . '<rect x="12" y="9" width="72" height="42" rx="2" fill="var(--surface)" stroke="var(--muted)" stroke-width="1.6"/>'
                . '<path d="M40 9 V51 M40 30 H84 M12 32 H34" stroke="var(--muted)" stroke-width="1.4"/>'
                . '<rect x="18" y="15" width="14" height="10" rx="1" fill="var(--gold)" opacity="0.35"/>'
                . '<circle cx="62" cy="20" r="3" fill="var(--cbtn)"/>'
                . '<circle cx="62" cy="40" r="2.2" fill="var(--info)"/>';
        } elseif ($preset === 'dungeon') {
            $body = '<rect x="0" y="0" width="96" height="60" fill="var(--well)"/>'
                . '<path d="M16 20 Q28 10 42 18 T70 16 Q82 22 76 36 Q66 48 48 44 T20 42 Q10 34 16 20 Z" fill="var(--surface)" stroke="var(--cline)" stroke-width="1.5"/>'
                . '<path d="M28 28 H64 M46 18 V42" stroke="var(--muted)" stroke-width="1.5" stroke-dasharray="3 2"/>'
                . '<circle cx="30" cy="28" r="3" fill="var(--gold)"/>'
                . '<circle cx="64" cy="28" r="3" fill="var(--cbtn)"/>';
        } elseif ($preset === 'orbital' || $preset === 'planet') {
            $body = '<rect x="0" y="0" width="96" height="60" fill="var(--well)"/>'
                . '<ellipse cx="48" cy="30" rx="38" ry="18" fill="none" stroke="var(--cline)" stroke-width="1"/>'
                . '<ellipse cx="48" cy="30" rx="24" ry="11" fill="none" stroke="var(--cline)" stroke-width="1" stroke-dasharray="2 2"/>'
                . '<circle cx="48" cy="30" r="8" fill="var(--gold)" opacity="0.85"/>'
                . '<circle cx="72" cy="24" r="3.5" fill="var(--info)"/>'
                . '<circle cx="24" cy="35" r="2.6" fill="var(--cbtn)"/>';
        } else {
            // World / regional cartography miniature
            $body = '<rect x="0" y="0" width="96" height="60" fill="var(--info)" opacity="0.16"/>'
                . '<path d="M12 16 Q26 8 42 14 Q52 20 46 34 Q38 46 22 44 Q10 36 12 16 Z" fill="var(--surface)" stroke="var(--cline)" stroke-width="1.3"/>'
                . '<path d="M56 18 Q72 12 84 22 Q88 38 74 48 Q60 50 56 36 Z" fill="var(--surface)" stroke="var(--cline)" stroke-width="1.3"/>'
                . '<path d="M28 24 Q48 18 68 30" fill="none" stroke="var(--cbtn)" stroke-width="1.4" stroke-dasharray="3 2"/>'
                . '<circle cx="28" cy="24" r="3" fill="var(--cbtn)" stroke="var(--surface)" stroke-width="1"/>'
                . '<circle cx="68" cy="30" r="3" fill="var(--gold)" stroke="var(--surface)" stroke-width="1"/>'
                . '<path d="M84 8 L86 12 L90 14 L86 16 L84 20 L82 16 L78 14 L82 12 Z" fill="var(--muted)" opacity="0.65"/>';
        }
        return '<svg width="96" height="60" viewBox="0 0 96 60" fill="none" aria-hidden="true" style="display:block;width:100%;height:100%;">' . $body . '</svg>';
    }
}

if (!function_exists('hw_chapter_atlas_map_embed_html')) {
    /**
     * Chapter Reader pre/post note: Atlas map card showing a crisp visual preview,
     * the map title, spoiler-safe badge, and an Open button wired to that exact map.
     * Never exposes private (`reader_visible !== '1'`) or cross-story maps.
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
        $story_id = (int) get_post_meta($chapter_id, 'story', true);
        if ($story_id <= 0) {
            $story_id = (int) get_post_meta($chapter_id, 'story_id', true);
        }
        if ($story_id <= 0) {
            $story_id = (int) get_post_meta($chapter_id, '_hw_story_id', true);
        }
        if ($story_id <= 0) {
            return '';
        }
        $info = hw_chapter_atlas_map_info($map_id, $story_id);
        if (empty($info['found']) || empty($info['reader_visible'])) {
            return '';
        }
        hw_creator_last_mile_enqueue_ui();
        $title = $info['name'] !== '' ? $info['name'] : __('Story map', 'default');
        $spoiler_safe = !empty($embed['spoiler_safe']);
        $chapter_ord = ($story_id > 0 && function_exists('hw_reader_atlas_chapter_order'))
            ? hw_reader_atlas_chapter_order($story_id, $chapter_id)
            : 0;
        $has_sheet = $story_id > 0
            && function_exists('hw_story_has_reader_atlas')
            && hw_story_has_reader_atlas($story_id);

        $preset_labels = [
            'world' => __('World Map', 'default'),
            'city' => __('City Map', 'default'),
            'floorplan' => __('Interior Map', 'default'),
            'dungeon' => __('Environment Map', 'default'),
            'planet' => __('Planetary Map', 'default'),
            'orbital' => __('Star System', 'default'),
            'image' => __('Illustrated Map', 'default'),
            'sketch' => __('Story Map', 'default'),
        ];
        $meta_parts = [];
        $meta_parts[] = $preset_labels[$info['preset']] ?? __('Story Map', 'default');
        if ($spoiler_safe && $chapter_ord > 0) {
            $meta_parts[] = sprintf(__('Spoiler-safe (Ch. %d)', 'default'), $chapter_ord);
        } elseif ($spoiler_safe) {
            $meta_parts[] = __('Spoiler-safe', 'default');
        }
        $subtitle = implode(' · ', $meta_parts);

        $thumb = $info['image_url'] !== ''
            ? '<img src="' . esc_url($info['image_url']) . '" alt="" width="96" height="60" loading="lazy" decoding="async" style="display:block;width:100%;height:100%;object-fit:cover;">'
            : hw_chapter_atlas_preview_svg($info['preset']);

        $html = '<aside class="hw-clm-atlas-card" data-hw-chapter-atlas-card'
            . ' data-map-id="' . esc_attr((string) $map_id) . '"'
            . ' data-spoiler-safe="' . ($spoiler_safe ? '1' : '0') . '"'
            . ($chapter_ord > 0 ? ' data-chapter-order="' . esc_attr((string) $chapter_ord) . '"' : '')
            . '>';
        $html .= '<div class="hw-clm-atlas-card__lead" style="display:flex;align-items:center;gap:14px;min-width:0;">';
        $html .= '<span class="hw-clm-atlas-card__thumb" aria-hidden="true" style="flex:0 0 96px;width:96px;height:60px;border-radius:var(--r-sm,6px);overflow:hidden;border:1px solid var(--cline);background:var(--surface);box-shadow:var(--clay-recess);">' . $thumb . '</span>';
        $html .= '<div class="hw-clm-atlas-card__meta">';
        $html .= '<strong>' . esc_html($title) . '</strong>';
        $html .= '<span style="color:var(--muted);font:500 12px/1.3 var(--ui);">' . esc_html($subtitle) . '</span>';
        $html .= '</div>';
        $html .= '</div>';
        if ($has_sheet) {
            $html .= '<button type="button" class="cbtn" data-hw-rd-open="atlas" data-hw-chapter-atlas-open'
                . ' data-map-id="' . esc_attr((string) $map_id) . '"'
                . ' data-spoiler-safe="' . ($spoiler_safe ? '1' : '0') . '"'
                . ($chapter_ord > 0 ? ' data-chapter-order="' . esc_attr((string) $chapter_ord) . '"' : '')
                . ' aria-controls="hw-rd-sheet-atlas" aria-expanded="false">'
                . esc_html__('Open map', 'default')
                . '</button>';
        } else {
            $story_url = $story_id > 0 ? get_permalink($story_id) : '';
            $query_args = [
                'hw_tab' => 'lore',
                'hw_map_id' => $map_id,
                'hw_spoiler_safe' => $spoiler_safe ? '1' : '0',
            ];
            if ($chapter_ord > 0) {
                $query_args['hw_spoiler_ch'] = $chapter_ord;
            }
            $atlas_url = $story_url ? (add_query_arg($query_args, $story_url) . '#lore') : '#atlas';
            $html .= '<a class="cbtn" href="' . esc_url($atlas_url) . '">' . esc_html__('Open map', 'default') . '</a>';
        }
        $html .= '</aside>';
        return $html;
    }
}
