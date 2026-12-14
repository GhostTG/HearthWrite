<?php
/**
 * Reader profile "Hearth" layout — shelf, guestbook, around-the-hearth stats, featured content.
 * Extends HearthWriteProfile.php; reuses library, progression, embers, community systems.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_profile_guestbook_install')) {
    function hw_profile_guestbook_install() {
        global $wpdb;
        $tbl = function_exists('hw_table_name') ? hw_table_name('hw_profile_guestbook') : $wpdb->prefix . 'hw_profile_guestbook';
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE {$tbl} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            profile_user_id BIGINT UNSIGNED NOT NULL,
            author_user_id BIGINT UNSIGNED NOT NULL,
            body TEXT NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'visible',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_profile_created (profile_user_id, created_at),
            KEY idx_author (author_user_id)
        ) {$charset};");
        update_option('hw_profile_guestbook_schema', 1, false);
    }
}

// Lazily loaded on profile routes, so the schema gate at `init` priority 1 may
// already have run. Serialized through the schema lock either way.
if (did_action('init')) {
    hw_schema_run_installer_now('hw_profile_guestbook_install');
} else {
    add_action('init', static function () {
        hw_schema_run_installer_now('hw_profile_guestbook_install');
    }, 12);
}

if (!function_exists('hw_profile_hearth_fields_get')) {
    /** @return array{loves:list<string>,obsessed:string,identity_tags:list<string>,featured_story_id:int,recommend_story_id:int,show_guestbook:bool,show_shelf:bool} */
    function hw_profile_hearth_fields_get($user_id) {
        $user_id = absint($user_id);
        $loves_raw = get_user_meta($user_id, 'hw_profile_loves', true);
        $loves = [];
        if (is_array($loves_raw)) {
            $loves = array_values(array_filter(array_map('sanitize_text_field', $loves_raw)));
        } elseif (is_string($loves_raw) && $loves_raw !== '') {
            $loves = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n|,/', $loves_raw) ?: [])));
        }
        $tags_raw = get_user_meta($user_id, 'hw_profile_identity_tags', true);
        $tags = is_array($tags_raw)
            ? array_values(array_filter(array_map('sanitize_text_field', $tags_raw)))
            : [];
        return [
            'loves' => array_slice($loves, 0, 8),
            'obsessed' => sanitize_text_field((string) get_user_meta($user_id, 'hw_profile_obsessed', true)),
            'identity_tags' => array_slice($tags, 0, 5),
            'featured_story_id' => max(0, (int) get_user_meta($user_id, 'hw_profile_featured_story_id', true)),
            'recommend_story_id' => max(0, (int) get_user_meta($user_id, 'hw_profile_recommend_story_id', true)),
            'show_guestbook' => ((string) get_user_meta($user_id, 'hw_profile_show_guestbook', true) !== '0'),
            'show_shelf' => ((string) get_user_meta($user_id, 'hw_profile_show_shelf_public', true) === '1'),
        ];
    }
}

if (!function_exists('hw_profile_shelf_books')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_profile_shelf_books($user_id, $shelf_key, $limit = 8) {
        $user_id = absint($user_id);
        $limit = max(1, min(12, (int) $limit));
        if ($user_id <= 0 || !function_exists('hw_library_shelf_groups')) {
            return [];
        }
        $groups = hw_library_shelf_groups('user_' . $user_id);
        $key = sanitize_key((string) $shelf_key);
        $books = isset($groups[$key]) && is_array($groups[$key]) ? $groups[$key] : [];
        $out = [];
        foreach (array_slice($books, 0, $limit) as $book) {
            if (!is_array($book) || empty($book['story_id'])) {
                continue;
            }
            $sid = (int) $book['story_id'];
            $progress = 0;
            $chapter_label = '';
            if (function_exists('hw_library_progress_meta')) {
                $pm = hw_library_progress_meta($sid);
                $progress = (int) ($pm['progress_pct'] ?? 0);
                $chapter_label = (string) ($pm['chapter_label'] ?? '');
            }
            $out[] = array_merge($book, [
                'progress' => $progress,
                'chapter_label' => $chapter_label,
                'thumb' => !empty($book['cover']) ? (string) $book['cover'] : '',
            ]);
        }
        return $out;
    }
}

if (!function_exists('hw_profile_favorite_books')) {
    /** @return list<array<string,mixed>> */
    function hw_profile_favorite_books($user_id, $limit = 8) {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !function_exists('hw_table_name') || !function_exists('hw_library_story_book')) {
            return [];
        }
        global $wpdb;
        $tbl = hw_table_name('hw_reader_interactions');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return [];
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT story_id FROM %i WHERE reader_key=%s AND interaction_type='favorite' ORDER BY updated_at DESC LIMIT %d",
            $tbl,
            'user_' . $user_id,
            max(1, min(12, (int) $limit))
        ), ARRAY_A);
        $out = [];
        foreach ($rows ?: [] as $row) {
            $sid = (int) ($row['story_id'] ?? 0);
            if ($sid <= 0 || get_post_type($sid) !== 'story') {
                continue;
            }
            $book = hw_library_story_book($sid);
            $book['thumb'] = !empty($book['cover']) ? (string) $book['cover'] : '';
            $out[] = $book;
        }
        return $out;
    }
}

if (!function_exists('hw_profile_hearth_stats')) {
    /** @return array<string,int> */
    function hw_profile_hearth_stats($user_id) {
        $user_id = absint($user_id);
        $out = [
            'challenges_done' => 0,
            'quests_done' => 0,
            'prompts_answered' => 0,
            'authors_supported' => 0,
            'embers_gifted' => 0,
            'reputation' => 0,
        ];
        if ($user_id <= 0) {
            return $out;
        }
        $out['reputation'] = function_exists('hw_community_user_rep_total')
            ? (int) hw_community_user_rep_total($user_id)
            : max(0, (int) get_user_meta($user_id, 'hw_community_reputation', true));

        if (function_exists('hw_arena_user_progress_summary')) {
            $arena = hw_arena_user_progress_summary($user_id);
            if (is_array($arena)) {
                $out['prompts_answered'] = (int) ($arena['prompts_published'] ?? 0);
            }
        }

        if (function_exists('hw_progression_quest_state')) {
            $quests = hw_progression_quest_state($user_id);
            if (is_array($quests)) {
                foreach (['daily', 'weekly'] as $bucket) {
                    if (empty($quests[$bucket]) || !is_array($quests[$bucket])) {
                        continue;
                    }
                    foreach ($quests[$bucket] as $q) {
                        if (!empty($q['done'])) {
                            $out['challenges_done']++;
                        }
                    }
                }
            }
        }

        if (function_exists('hw_table_name')) {
            global $wpdb;
            $tbl = hw_table_name('hw_reader_interactions');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl) {
                $out['authors_supported'] = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT p.post_author) FROM %i i
                     INNER JOIN {$wpdb->posts} p ON p.ID = i.story_id
                     WHERE i.reader_key=%s AND i.interaction_type='follow' AND p.post_type='story'",
                    $tbl,
                    'user_' . $user_id
                ));
            }
        }

        if (function_exists('hw_embers_ledger_table') && defined('HW_EMBERS_ACCOUNT') && defined('HW_EMBERS_CURRENCY')) {
            global $wpdb;
            $ltbl = hw_embers_ledger_table();
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ltbl)) === $ltbl) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $sum = $wpdb->get_var($wpdb->prepare(
                    "SELECT COALESCE(SUM(ABS(amount_cents)), 0) FROM %i
                     WHERE account_id=%d AND account_type=%s AND currency=%s AND entry_type='spend'
                     AND idempotency_key LIKE %s",
                    $ltbl,
                    $user_id,
                    HW_EMBERS_ACCOUNT,
                    HW_EMBERS_CURRENCY,
                    'emb_hearth_gift%'
                ));
                $out['embers_gifted'] = max(0, (int) $sum);
            }
        }

        return $out;
    }
}

if (!function_exists('hw_profile_story_card_from_id')) {
    /** @return array<string,mixed>|null */
    function hw_profile_story_card_from_id($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0 || get_post_type($story_id) !== 'story' || get_post_status($story_id) !== 'publish') {
            return null;
        }
        if (function_exists('hw_library_story_book')) {
            $book = hw_library_story_book($story_id);
            $book['thumb'] = !empty($book['cover']) ? (string) $book['cover'] : '';
            return $book;
        }
        return [
            'story_id' => $story_id,
            'title' => get_the_title($story_id),
            'author' => (string) get_the_author_meta('display_name', (int) get_post_field('post_author', $story_id)),
            'url' => get_permalink($story_id),
            'thumb' => (string) get_the_post_thumbnail_url($story_id, 'medium'),
        ];
    }
}

if (!function_exists('hw_profile_guestbook_list')) {
    /** @return list<array<string,mixed>> */
    function hw_profile_guestbook_list($profile_user_id, $limit = 12) {
        global $wpdb;
        $profile_user_id = absint($profile_user_id);
        $limit = max(1, min(30, (int) $limit));
        $tbl = function_exists('hw_table_name') ? hw_table_name('hw_profile_guestbook') : $wpdb->prefix . 'hw_profile_guestbook';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return [];
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE profile_user_id=%d AND status='visible' ORDER BY created_at DESC LIMIT %d",
            $tbl,
            $profile_user_id,
            $limit
        ), ARRAY_A);
        $out = [];
        foreach ($rows ?: [] as $row) {
            $author_id = (int) ($row['author_user_id'] ?? 0);
            $author = $author_id > 0 ? get_userdata($author_id) : null;
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'body' => (string) ($row['body'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'author_id' => $author_id,
                'author_name' => $author ? (string) $author->display_name : __('Guest', 'default'),
                'author_url' => $author_id > 0 && function_exists('hw_profile_url_for_user')
                    ? hw_profile_url_for_user($author_id)
                    : '',
                'avatar' => $author_id > 0 ? get_avatar_url($author_id, ['size' => 48]) : '',
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_profile_guestbook_add')) {
    function hw_profile_guestbook_add($profile_user_id, $author_user_id, $body) {
        global $wpdb;
        $profile_user_id = absint($profile_user_id);
        $author_user_id = absint($author_user_id);
        $body = trim(wp_strip_all_tags((string) $body));
        if ($profile_user_id <= 0 || $author_user_id <= 0 || $body === '') {
            return ['ok' => false, 'error' => __('Message required.', 'default')];
        }
        if (mb_strlen($body) > 500) {
            $body = mb_substr($body, 0, 500);
        }
        $fields = hw_profile_hearth_fields_get($profile_user_id);
        if (!$fields['show_guestbook']) {
            return ['ok' => false, 'error' => __('Guestbook is closed.', 'default')];
        }
        if (function_exists('hw_user_block_either_way') && hw_user_block_either_way($profile_user_id, $author_user_id)) {
            return ['ok' => false, 'error' => __('Not allowed.', 'default')];
        }
        $tbl = function_exists('hw_table_name') ? hw_table_name('hw_profile_guestbook') : $wpdb->prefix . 'hw_profile_guestbook';
        $now = current_time('mysql');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $ok = $wpdb->insert($tbl, [
            'profile_user_id' => $profile_user_id,
            'author_user_id' => $author_user_id,
            'body' => $body,
            'status' => 'visible',
            'created_at' => $now,
        ], ['%d', '%d', '%s', '%s', '%s']);
        if (!$ok) {
            return ['ok' => false, 'error' => __('Could not save note.', 'default')];
        }
        return ['ok' => true, 'id' => (int) $wpdb->insert_id];
    }
}

if (!function_exists('hw_profile_identity_line')) {
    function hw_profile_identity_line($user_id, $is_reader_view = true) {
        $user_id = absint($user_id);
        $parts = [];
        $parts[] = $is_reader_view ? __('Reader', 'default') : __('Author', 'default');
        $hearth = hw_profile_hearth_fields_get($user_id);
        foreach ($hearth['identity_tags'] as $tag) {
            if ($tag !== '') {
                $parts[] = $tag;
            }
        }
        if (count($parts) < 3 && function_exists('hw_profile_favorite_genres')) {
            $genres = hw_profile_favorite_genres($user_id, 2);
            foreach ($genres as $g) {
                if ($g !== '' && !in_array($g, $parts, true)) {
                    $parts[] = $g;
                }
                if (count($parts) >= 4) {
                    break;
                }
            }
        }
        return implode(' · ', array_slice($parts, 0, 4));
    }
}

if (!function_exists('hw_profile_can_view_shelf')) {
    function hw_profile_can_view_shelf($profile_user_id, $viewer_id) {
        $profile_user_id = absint($profile_user_id);
        $viewer_id = absint($viewer_id);
        if ($profile_user_id <= 0) {
            return false;
        }
        if ($viewer_id > 0 && $viewer_id === $profile_user_id) {
            return true;
        }
        $fields = hw_profile_hearth_fields_get($profile_user_id);
        return !empty($fields['show_shelf']);
    }
}

add_action('wp_ajax_hw_profile_guestbook_post', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $profile_id = isset($_POST['profile_user_id']) ? absint($_POST['profile_user_id']) : 0;
    $body = isset($_POST['body']) ? sanitize_textarea_field(wp_unslash((string) $_POST['body'])) : '';
    $result = hw_profile_guestbook_add($profile_id, get_current_user_id(), $body);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => (string) ($result['error'] ?? __('Failed', 'default'))]);
    }
    wp_send_json_success(['id' => (int) ($result['id'] ?? 0)]);
});

add_action('wp_ajax_hw_profile_guestbook_delete', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    global $wpdb;
    $note_id = isset($_POST['note_id']) ? absint($_POST['note_id']) : 0;
    $uid = get_current_user_id();
    $tbl = function_exists('hw_table_name') ? hw_table_name('hw_profile_guestbook') : $wpdb->prefix . 'hw_profile_guestbook';
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d", $tbl, $note_id), ARRAY_A);
    if (!$row || (int) ($row['profile_user_id'] ?? 0) !== $uid) {
        wp_send_json_error(['message' => __('Not allowed', 'default')], 403);
    }
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->update($tbl, ['status' => 'hidden'], ['id' => $note_id], ['%s'], ['%d']);
    wp_send_json_success(['ok' => true]);
});

if (!function_exists('hw_profile_render_hearth_overview')) {
    /**
     * Reader profile Overview — hearth layout (mockup-aligned).
     *
     * @param array<string,mixed> $ctx
     */
    function hw_profile_render_hearth_overview(array $ctx) {
        $uid = (int) ($ctx['user_id'] ?? 0);
        $is_self = !empty($ctx['is_self']);
        $bio = (string) ($ctx['bio'] ?? '');
        $genres = is_array($ctx['genres'] ?? null) ? $ctx['genres'] : [];
        $hearth = hw_profile_hearth_fields_get($uid);
        $can_shelf = hw_profile_can_view_shelf($uid, (int) ($ctx['viewer_id'] ?? 0));
        $continue = !empty($ctx['currently_reading']) && is_array($ctx['currently_reading']) ? $ctx['currently_reading'] : null;
        $show_reading = !empty($ctx['show_currently_reading']) && $continue;
        $showcase_slots = is_array($ctx['showcase_slots'] ?? null) ? $ctx['showcase_slots'] : [];
        $catalog = is_array($ctx['catalog'] ?? null) ? $ctx['catalog'] : [];
        $highest = is_array($ctx['highest'] ?? null) ? $ctx['highest'] : [];
        $prog_v2 = !empty($ctx['prog_v2']);
        $guestbook = hw_profile_guestbook_list($uid, 8);
        $hearth_stats = hw_profile_hearth_stats($uid);
        $shelf_limit = 4;
        $shelf_tabs = [
            'currently_reading' => __('Currently Reading', 'default'),
            'favorite' => __('Favorites', 'default'),
            'completed' => __('Finished', 'default'),
            'want_to_read' => __('Want to Read', 'default'),
        ];
        $shelf_data = [];
        $show_shelf = $can_shelf || $is_self;
        if ($show_shelf) {
            foreach (array_keys($shelf_tabs) as $key) {
                if ($key === 'favorite') {
                    $shelf_data[$key] = hw_profile_favorite_books($uid, $shelf_limit);
                } else {
                    $shelf_data[$key] = hw_profile_shelf_books($uid, $key, $shelf_limit);
                }
            }
        }
        ?>
        <div class="hw-profile__hearth-grid" data-hw-hearth-overview>
            <section class="hw-profile__card hw-profile__about-card hw-profile__hearth-about">
                <div class="hw-profile__card-head">
                    <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('user'); // phpcs:ignore ?></span><?php esc_html_e('About Me', 'default'); ?></h2>
                    <?php if ($is_self) : ?>
                        <button type="button" class="hw-profile__linkish" data-hw-profile-toggle-customize><?php esc_html_e('Edit', 'default'); ?></button>
                    <?php endif; ?>
                </div>
                <div class="hw-profile__about-body" data-hw-profile-bio-text>
                    <?php if ($bio !== '') : ?>
                        <?php echo wp_kses_post(wpautop(esc_html($bio))); ?>
                    <?php endif; ?>
                </div>
                <?php if ($genres) : ?>
                    <div class="hw-profile__tags" aria-label="<?php esc_attr_e('Favorite genres', 'default'); ?>">
                        <span class="hw-profile__tags-label"><?php esc_html_e('Favorite genres', 'default'); ?></span>
                        <?php foreach ($genres as $g) :
                            $genre_slug = sanitize_title((string) $g);
                            if ($genre_slug === 'sci-fi' || $genre_slug === 'science-fiction') {
                                $genre_slug = 'sci_fi';
                            }
                            ?>
                            <span class="hw-profile__tag hw-profile__tag--<?php echo esc_attr($genre_slug); ?>" data-genre="<?php echo esc_attr($genre_slug); ?>"><?php echo esc_html($g); ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($hearth['loves']) : ?>
                    <div class="hw-profile__hearth-loves">
                        <span class="hw-profile__tags-label"><?php esc_html_e('I love', 'default'); ?></span>
                        <ul class="hw-profile__hearth-list">
                            <?php foreach ($hearth['loves'] as $love) : ?>
                                <li><?php echo esc_html($love); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <?php if ($hearth['obsessed'] !== '') : ?>
                    <p class="hw-profile__hearth-obsessed">
                        <span><?php esc_html_e('Currently obsessed with', 'default'); ?></span>
                        <strong><?php echo esc_html($hearth['obsessed']); ?></strong>
                    </p>
                <?php endif; ?>
            </section>

            <?php if ($show_shelf) : ?>
                <section class="hw-profile__card hw-profile__hearth-shelf" data-hw-hearth-shelf>
                    <div class="hw-profile__card-head">
                        <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('book'); // phpcs:ignore ?></span><?php esc_html_e('My Shelf', 'default'); ?></h2>
                        <?php if ($is_self && function_exists('hw_get_page_url_by_path')) : ?>
                            <a class="hw-profile__linkish" href="<?php echo esc_url(hw_get_page_url_by_path('library', '/library/')); ?>"><?php esc_html_e('Open library', 'default'); ?></a>
                        <?php endif; ?>
                    </div>
                    <div class="hw-profile__hearth-shelf-tabs" role="tablist">
                        <?php $first = true; foreach ($shelf_tabs as $key => $label) : ?>
                            <button type="button" class="hw-profile__hearth-shelf-tab<?php echo $first ? ' is-active' : ''; ?>" role="tab" aria-selected="<?php echo $first ? 'true' : 'false'; ?>" data-hw-shelf-tab="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></button>
                        <?php $first = false; endforeach; ?>
                    </div>
                    <?php foreach ($shelf_tabs as $key => $label) : ?>
                        <?php $books = $shelf_data[$key] ?? []; $active = ($key === 'currently_reading'); ?>
                        <div class="hw-profile__hearth-shelf-panel<?php echo $active ? ' is-active' : ''; ?>" data-hw-shelf-panel="<?php echo esc_attr($key); ?>" role="tabpanel"<?php echo $active ? '' : ' hidden'; ?>>
                            <?php if ($books) : ?>
                                <div class="hw-profile__hearth-shelf-rail">
                                    <?php foreach (array_slice($books, 0, $shelf_limit) as $book) : ?>
                                        <a class="hw-profile__hearth-shelf-book" href="<?php echo esc_url((string) ($book['url'] ?? $book['permalink'] ?? '#')); ?>">
                                            <?php if (!empty($book['thumb']) || !empty($book['cover'])) : ?>
                                                <img src="<?php echo esc_url((string) ($book['thumb'] ?? $book['cover'])); ?>" alt="" loading="lazy" />
                                            <?php else : ?>
                                                <span class="hw-profile__story-ph" aria-hidden="true"></span>
                                            <?php endif; ?>
                                            <span class="hw-profile__hearth-shelf-book-title"><?php echo esc_html((string) ($book['title'] ?? '')); ?></span>
                                            <?php if ($key === 'currently_reading' && !empty($book['progress'])) : ?>
                                                <span class="hw-profile__progress-track" aria-hidden="true"><span style="width:<?php echo esc_attr((string) (int) $book['progress']); ?>%"></span></span>
                                            <?php endif; ?>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php else : ?>
                                <p class="hw-profile__hearth-empty"><?php esc_html_e('Nothing on this shelf yet.', 'default'); ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>

            <?php if ($show_reading && $continue) : ?>
                <section class="hw-profile__card hw-profile__hearth-reading">
                    <div class="hw-profile__card-head">
                        <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('book'); // phpcs:ignore ?></span><?php esc_html_e('Currently reading', 'default'); ?></h2>
                    </div>
                    <div class="hw-profile__hearth-reading-body">
                        <a class="hw-profile__hearth-reading-cover" href="<?php echo esc_url($continue['url']); ?>">
                            <?php if ($continue['thumb'] !== '') : ?>
                                <img src="<?php echo esc_url($continue['thumb']); ?>" alt="" loading="lazy" />
                            <?php else : ?>
                                <span class="hw-profile__story-ph" aria-hidden="true"></span>
                            <?php endif; ?>
                        </a>
                        <div class="hw-profile__hearth-reading-copy">
                            <a href="<?php echo esc_url($continue['url']); ?>"><strong><?php echo esc_html($continue['title']); ?></strong></a>
                            <?php if (!empty($continue['author'])) : ?>
                                <span class="hw-profile__reading-author"><?php echo esc_html($continue['author']); ?></span>
                            <?php endif; ?>
                            <span class="hw-profile__progress-track" aria-hidden="true"><span style="width:<?php echo esc_attr((string) (int) $continue['progress']); ?>%"></span></span>
                            <em><?php echo esc_html(sprintf(__('%d%% complete', 'default'), (int) $continue['progress'])); ?></em>
                            <a class="hw-profile__btn hw-profile__btn--continue" href="<?php echo esc_url($continue['url']); ?>"><?php esc_html_e('Continue Reading', 'default'); ?></a>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <section class="hw-profile__card hw-profile__hearth-around">
                <div class="hw-profile__card-head">
                    <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('users'); // phpcs:ignore ?></span><?php esc_html_e('Around the Hearth', 'default'); ?></h2>
                    <button type="button" class="hw-profile__linkish" data-tab-jump="progress"><?php esc_html_e('View journey', 'default'); ?></button>
                </div>
                <ul class="hw-profile__hearth-metrics">
                    <?php
                    $metrics = [
                        ['key' => 'challenges_done', 'label' => __('Challenges completed', 'default')],
                        ['key' => 'prompts_answered', 'label' => __('Prompts answered', 'default')],
                        ['key' => 'authors_supported', 'label' => __('Authors supported', 'default')],
                        ['key' => 'embers_gifted', 'label' => __('Embers gifted', 'default')],
                        ['key' => 'reputation', 'label' => __('Community reputation', 'default')],
                    ];
                    foreach ($metrics as $m) :
                        $val = (int) ($hearth_stats[$m['key']] ?? 0);
                        if ($val <= 0 && $m['key'] !== 'reputation') {
                            continue;
                        }
                        ?>
                        <li><strong><?php echo esc_html(hw_profile_format_count($val)); ?></strong><span><?php echo esc_html($m['label']); ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </section>

            <section class="hw-profile__card hw-profile__badges-card hw-profile__hearth-badges" aria-label="<?php esc_attr_e('Featured badges', 'default'); ?>">
                <div class="hw-profile__card-head">
                    <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('trophy'); // phpcs:ignore ?></span><?php esc_html_e('Featured badges', 'default'); ?></h2>
                    <?php if ($is_self) : ?>
                        <button type="button" class="hw-profile__linkish" data-hw-profile-toggle-customize><?php esc_html_e('Edit showcase', 'default'); ?></button>
                    <?php else : ?>
                        <button type="button" class="hw-profile__linkish" data-tab-jump="progress"><?php esc_html_e('Open path', 'default'); ?></button>
                    <?php endif; ?>
                </div>
                <?php
                if (function_exists('hw_profile_render_showcase_for_mode')) {
                    echo hw_profile_render_showcase_for_mode($showcase_slots, $catalog, $highest, 'reader', $prog_v2); // phpcs:ignore
                }
                ?>
            </section>

            <?php if ($hearth['show_guestbook'] || $is_self) : ?>
                <section class="hw-profile__card hw-profile__hearth-guestbook" data-hw-guestbook data-profile-user="<?php echo esc_attr((string) $uid); ?>">
                    <div class="hw-profile__card-head">
                        <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('message'); // phpcs:ignore ?></span><?php esc_html_e('Guestbook', 'default'); ?></h2>
                    </div>
                    <?php if (is_user_logged_in()) : ?>
                        <form class="hw-profile__guestbook-form" data-hw-guestbook-form>
                            <label class="screen-reader-text" for="hw-guestbook-body"><?php esc_html_e('Leave a note', 'default'); ?></label>
                            <textarea id="hw-guestbook-body" name="body" rows="2" maxlength="500" placeholder="<?php echo esc_attr($is_self ? __('Leave a note on your Hearth…', 'default') : __('Leave a note…', 'default')); ?>"></textarea>
                            <button type="submit" class="hw-profile__btn hw-profile__btn--small"><?php esc_html_e('Post Note', 'default'); ?></button>
                        </form>
                    <?php else : ?>
                        <p class="hw-profile__hearth-empty"><?php esc_html_e('Sign in to leave a note.', 'default'); ?></p>
                    <?php endif; ?>
                    <div class="hw-profile__guestbook-list" data-hw-guestbook-list>
                        <?php if ($guestbook) : ?>
                            <?php foreach ($guestbook as $note) : ?>
                                <article class="hw-profile__guestbook-note">
                                    <?php
                                    if (function_exists('hw_cosmetics_flair_avatar_html') && !empty($note['avatar'])) {
                                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hw_cosmetics_flair_avatar_html() escapes all dynamic values internally.
                                        echo hw_cosmetics_flair_avatar_html((int) $note['author_id'], (string) $note['avatar'], [
                                            'class' => 'hw-flair-avatar hw-profile__guestbook-avatar',
                                            'alt' => (string) $note['author_name'],
                                            'size' => 40,
                                        ]);
                                    } elseif ($note['avatar'] !== '') {
                                        echo '<img class="hw-profile__guestbook-avatar" src="' . esc_url($note['avatar']) . '" alt="" width="40" height="40" loading="lazy" />';
                                    }
                                    ?>
                                    <div class="hw-profile__guestbook-copy">
                                        <header>
                                            <?php
                                            if (function_exists('hw_cosmetics_display_name_html')) {
                                                echo hw_cosmetics_display_name_html((int) $note['author_id'], (string) $note['author_name'], (string) $note['author_url']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                            } elseif ($note['author_url'] !== '') {
                                                echo '<a href="' . esc_url((string) $note['author_url']) . '">' . esc_html((string) $note['author_name']) . '</a>';
                                            } else {
                                                echo '<strong>' . esc_html((string) $note['author_name']) . '</strong>';
                                            }
                                            ?>
                                            <time datetime="<?php echo esc_attr($note['created_at']); ?>"><?php echo esc_html(mysql2date(get_option('date_format'), $note['created_at'])); ?></time>
                                        </header>
                                        <p><?php echo esc_html($note['body']); ?></p>
                                        <?php if ($is_self) : ?>
                                            <button type="button" class="hw-profile__linkish" data-hw-guestbook-delete="<?php echo esc_attr((string) $note['id']); ?>"><?php esc_html_e('Remove', 'default'); ?></button>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        <?php else : ?>
                            <p class="hw-profile__hearth-empty"><?php esc_html_e('No notes yet — be the first to say hello.', 'default'); ?></p>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>
        </div>
        <?php
    }
}

if (!function_exists('hw_profile_author_writing_stats')) {
    /**
     * Aggregate author writing metrics for profile Writing Stats card.
     *
     * @return array{
     *   stories_published:int,
     *   chapters_published:int,
     *   words_written:int,
     *   total_reads:int,
     *   total_comments:int,
     *   completion_rate:float|null
     * }
     */
    function hw_profile_author_writing_stats($user_id) {
        $user_id = absint($user_id);
        $out = [
            'stories_published' => 0,
            'chapters_published' => 0,
            'words_written' => 0,
            'total_reads' => 0,
            'total_comments' => 0,
            'completion_rate' => null,
        ];
        if ($user_id <= 0) {
            return $out;
        }

        $story_ids = get_posts([
            'post_type' => 'story',
            'author' => $user_id,
            'post_status' => 'publish',
            'posts_per_page' => 200,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        $story_ids = array_map('intval', $story_ids ?: []);
        $out['stories_published'] = count($story_ids);

        $completion_sum = 0.0;
        $completion_weight = 0;

        foreach ($story_ids as $sid) {
            $chapters = 0;
            if (metadata_exists('post', $sid, 'hw_story_published_chapter_count')) {
                $chapters = max(0, (int) get_post_meta($sid, 'hw_story_published_chapter_count', true));
            } elseif (function_exists('hw_home_get_story_chapter_count')) {
                $chapters = max(0, (int) hw_home_get_story_chapter_count($sid));
            }
            $out['chapters_published'] += $chapters;

            $words = max(0, (int) get_post_meta($sid, 'hw_story_word_count_cached', true));
            $out['words_written'] += $words;

            $reads = max(0, (int) get_post_meta($sid, 'hw_story_unique_reader_count', true));
            if ($reads <= 0) {
                $reads = max(0, (int) get_post_meta($sid, 'total_views', true));
            }
            $out['total_reads'] += $reads;

            $comments = max(0, (int) get_post_meta($sid, 'hw_story_comment_count', true));
            if (!metadata_exists('post', $sid, 'hw_story_comment_count') && function_exists('hw_author_dashboard_get_author_content_post_ids')) {
                $post_ids = hw_author_dashboard_get_author_content_post_ids([$sid]);
                if ($post_ids) {
                    $comments = (int) get_comments([
                        'post__in' => $post_ids,
                        'status' => 'approve',
                        'count' => true,
                    ]);
                }
            }
            $out['total_comments'] += $comments;

            $rate = (float) get_post_meta($sid, 'hw_story_completion_rate', true);
            if ($rate > 0) {
                $weight = max(1, $reads);
                $completion_sum += $rate * $weight;
                $completion_weight += $weight;
            }
        }

        if ($completion_weight > 0) {
            $out['completion_rate'] = round(($completion_sum / $completion_weight) * 100, 1);
        }

        return $out;
    }
}

if (!function_exists('hw_profile_author_chapter_label')) {
    function hw_profile_author_chapter_label($chapter_id, $story_id) {
        $chapter_id = absint($chapter_id);
        $story_id = absint($story_id);
        $title = get_the_title($chapter_id);
        $num = 0;
        if ($story_id > 0 && function_exists('hw_story_refresh_chapter_catalog')) {
            $catalog = hw_story_refresh_chapter_catalog($story_id);
            $ids = isset($catalog['ids']) && is_array($catalog['ids']) ? array_map('intval', $catalog['ids']) : [];
            $pos = array_search($chapter_id, $ids, true);
            if ($pos !== false) {
                $num = $pos + 1;
            }
        }
        if ($num > 0) {
            return sprintf(
                /* translators: 1: chapter number, 2: chapter title */
                __('Chapter %1$d: %2$s', 'default'),
                $num,
                $title
            );
        }
        return $title;
    }
}

if (!function_exists('hw_profile_author_current_project')) {
    /**
     * Most recently modified story/chapter for the author Current Project card.
     *
     * @return array<string,mixed>|null
     */
    function hw_profile_author_current_project($user_id, $is_self = false) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return null;
        }

        $featured_id = max(0, (int) get_user_meta($user_id, 'hw_profile_featured_story_id', true));
        if ($featured_id > 0 && get_post_type($featured_id) === 'story' && (int) get_post_field('post_author', $featured_id) === $user_id) {
            $status = get_post_status($featured_id);
            $statuses_ok = $is_self
                ? in_array($status, ['publish', 'draft', 'private', 'pending'], true)
                : ($status === 'publish');
            if ($statuses_ok) {
                $chapters = 0;
                if (function_exists('hw_home_get_story_chapter_count')) {
                    $chapters = max(0, (int) hw_home_get_story_chapter_count($featured_id));
                } elseif (metadata_exists('post', $featured_id, 'hw_story_published_chapter_count')) {
                    $chapters = max(0, (int) get_post_meta($featured_id, 'hw_story_published_chapter_count', true));
                }
                $update_label = __('Story details updated', 'default');
                $modified_at = (string) get_post_field('post_modified', $featured_id);
                $chapter_statuses = $is_self ? ['publish', 'draft', 'private', 'pending'] : ['publish'];
                $latest_chapter = get_posts([
                    'post_type' => 'chapter',
                    'author' => $user_id,
                    'post_status' => $chapter_statuses,
                    'posts_per_page' => 1,
                    'orderby' => 'modified',
                    'order' => 'DESC',
                    'no_found_rows' => true,
                    'meta_query' => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                        'relation' => 'OR',
                        [
                            'key' => 'story',
                            'value' => $featured_id,
                        ],
                        [
                            'key' => 'story_id',
                            'value' => $featured_id,
                        ],
                    ],
                ]);
                if (!empty($latest_chapter[0]) && function_exists('hw_profile_author_chapter_label')) {
                    $ch = $latest_chapter[0];
                    $update_label = hw_profile_author_chapter_label((int) $ch->ID, $featured_id);
                    $modified_at = (string) $ch->post_modified;
                }
                $thumb = (string) get_the_post_thumbnail_url($featured_id, 'medium');
                return [
                    'story_id' => $featured_id,
                    'title' => (string) get_the_title($featured_id),
                    'url' => (string) get_permalink($featured_id),
                    'thumb' => $thumb,
                    'update_label' => $update_label,
                    'modified_at' => $modified_at,
                    'chapters' => $chapters,
                    'status' => (string) $status,
                ];
            }
        }

        $statuses = $is_self ? ['publish', 'draft', 'private', 'pending'] : ['publish'];

        $latest_chapter = get_posts([
            'post_type' => 'chapter',
            'author' => $user_id,
            'post_status' => $statuses,
            'posts_per_page' => 1,
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);
        $latest_story = get_posts([
            'post_type' => 'story',
            'author' => $user_id,
            'post_status' => $statuses,
            'posts_per_page' => 1,
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);

        $chapter = !empty($latest_chapter[0]) ? $latest_chapter[0] : null;
        $story_post = !empty($latest_story[0]) ? $latest_story[0] : null;

        $chapter_ts = $chapter ? strtotime((string) $chapter->post_modified_gmt) : 0;
        $story_ts = $story_post ? strtotime((string) $story_post->post_modified_gmt) : 0;

        if (!$chapter && !$story_post) {
            return null;
        }

        $use_chapter = $chapter && ($chapter_ts >= $story_ts);
        $story_id = 0;
        $story_title = '';
        $story_url = '';
        $thumb = '';
        $update_label = '';
        $modified_at = '';

        if ($use_chapter) {
            $chapter_id = (int) $chapter->ID;
            $story_id = (int) get_post_meta($chapter_id, 'story', true);
            if ($story_id <= 0) {
                $story_id = (int) get_post_meta($chapter_id, 'story_id', true);
            }
            if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
                return null;
            }
            if (!$is_self && get_post_status($story_id) !== 'publish') {
                return null;
            }
            if (!$is_self && get_post_status($chapter_id) !== 'publish') {
                return null;
            }
            $story_title = get_the_title($story_id);
            $story_url = get_permalink($story_id);
            $thumb = (string) get_the_post_thumbnail_url($story_id, 'medium');
            $update_label = hw_profile_author_chapter_label($chapter_id, $story_id);
            $modified_at = (string) $chapter->post_modified;
        } else {
            $story_id = (int) $story_post->ID;
            if (!$is_self && get_post_status($story_id) !== 'publish') {
                return null;
            }
            $story_title = get_the_title($story_id);
            $story_url = get_permalink($story_id);
            $thumb = (string) get_the_post_thumbnail_url($story_id, 'medium');
            $update_label = __('Story details updated', 'default');
            $modified_at = (string) $story_post->post_modified;
        }

        $chapters = 0;
        if (function_exists('hw_home_get_story_chapter_count')) {
            $chapters = max(0, (int) hw_home_get_story_chapter_count($story_id));
        } elseif (metadata_exists('post', $story_id, 'hw_story_published_chapter_count')) {
            $chapters = max(0, (int) get_post_meta($story_id, 'hw_story_published_chapter_count', true));
        }

        return [
            'story_id' => $story_id,
            'title' => $story_title,
            'url' => $story_url,
            'thumb' => $thumb,
            'update_label' => $update_label,
            'modified_at' => $modified_at,
            'chapters' => $chapters,
            'status' => get_post_status($story_id),
        ];
    }
}

if (!function_exists('hw_profile_render_hearth_author_overview')) {
    /**
     * Author profile Overview — hearth layout (reader-aligned with author-specific row 2).
     *
     * @param array<string,mixed> $ctx
     */
    function hw_profile_render_hearth_author_overview(array $ctx) {
        $uid = (int) ($ctx['user_id'] ?? 0);
        $is_self = !empty($ctx['is_self']);
        $bio = (string) ($ctx['bio'] ?? '');
        $genres = is_array($ctx['genres'] ?? null) ? $ctx['genres'] : [];
        $hearth = hw_profile_hearth_fields_get($uid);
        $showcase_slots = is_array($ctx['showcase_slots'] ?? null) ? $ctx['showcase_slots'] : [];
        $catalog = is_array($ctx['catalog'] ?? null) ? $ctx['catalog'] : [];
        $highest = is_array($ctx['highest'] ?? null) ? $ctx['highest'] : [];
        $prog_v2 = !empty($ctx['prog_v2']);
        $guestbook = hw_profile_guestbook_list($uid, 8);
        $writing_stats = hw_profile_author_writing_stats($uid);
        $current_project = hw_profile_author_current_project($uid, $is_self);
        $stories = is_array($ctx['stories'] ?? null) ? $ctx['stories'] : hw_profile_author_stories($uid, 12);
        $shelf_limit = 4;
        $shelf_tabs = [
            'publish' => __('Published', 'default'),
            'draft' => __('Drafts', 'default'),
        ];
        if (!$is_self) {
            unset($shelf_tabs['draft']);
        }
        $shelf_data = [];
        foreach (array_keys($shelf_tabs) as $key) {
            $shelf_data[$key] = array_values(array_filter($stories, static function ($row) use ($key) {
                return ($row['status'] ?? '') === $key;
            }));
        }
        $show_shelf = !empty($shelf_data['publish']) || ($is_self && !empty($shelf_data['draft']));
        $studio_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('studio', '/studio/')
            : home_url('/studio/');
        if ($is_self && function_exists('hw_user_is_creator') && !hw_user_is_creator($uid)) {
            $studio_url = function_exists('hw_get_page_url_by_path')
                ? hw_get_page_url_by_path('creator-onboarding', '/creator-onboarding/')
                : home_url('/creator-onboarding/');
        }
        ?>
        <div class="hw-profile__hearth-grid hw-profile__hearth-grid--author" data-hw-hearth-overview>
            <section class="hw-profile__card hw-profile__about-card hw-profile__hearth-about">
                <div class="hw-profile__card-head">
                    <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('user'); // phpcs:ignore ?></span><?php esc_html_e('About Me', 'default'); ?></h2>
                    <?php if ($is_self) : ?>
                        <button type="button" class="hw-profile__linkish" data-hw-profile-toggle-customize><?php esc_html_e('Edit', 'default'); ?></button>
                    <?php endif; ?>
                </div>
                <div class="hw-profile__about-body" data-hw-profile-bio-text>
                    <?php if ($bio !== '') : ?>
                        <?php echo wp_kses_post(wpautop(esc_html($bio))); ?>
                    <?php endif; ?>
                </div>
                <?php if ($genres) : ?>
                    <div class="hw-profile__tags" aria-label="<?php esc_attr_e('Genres', 'default'); ?>">
                        <span class="hw-profile__tags-label"><?php esc_html_e('Genres', 'default'); ?></span>
                        <?php foreach ($genres as $g) :
                            $genre_slug = sanitize_title((string) $g);
                            if ($genre_slug === 'sci-fi' || $genre_slug === 'science-fiction') {
                                $genre_slug = 'sci_fi';
                            }
                            ?>
                            <span class="hw-profile__tag hw-profile__tag--<?php echo esc_attr($genre_slug); ?>" data-genre="<?php echo esc_attr($genre_slug); ?>"><?php echo esc_html($g); ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($hearth['loves']) : ?>
                    <div class="hw-profile__hearth-loves">
                        <span class="hw-profile__tags-label"><?php esc_html_e('I love', 'default'); ?></span>
                        <ul class="hw-profile__hearth-list">
                            <?php foreach ($hearth['loves'] as $love) : ?>
                                <li><?php echo esc_html($love); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <?php if ($hearth['obsessed'] !== '') : ?>
                    <p class="hw-profile__hearth-obsessed">
                        <span><?php esc_html_e('Currently obsessed with', 'default'); ?></span>
                        <strong><?php echo esc_html($hearth['obsessed']); ?></strong>
                    </p>
                <?php endif; ?>
            </section>

            <?php if ($show_shelf) : ?>
                <section class="hw-profile__card hw-profile__hearth-shelf hw-profile__hearth-shelf--author" data-hw-hearth-shelf>
                    <div class="hw-profile__card-head">
                        <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('book'); // phpcs:ignore ?></span><?php esc_html_e('My Stories', 'default'); ?></h2>
                        <?php if ($is_self) : ?>
                            <a class="hw-profile__linkish" href="<?php echo esc_url($studio_url); ?>"><?php esc_html_e('Open studio', 'default'); ?></a>
                        <?php endif; ?>
                    </div>
                    <div class="hw-profile__hearth-shelf-tabs" role="tablist">
                        <?php $first = true; foreach ($shelf_tabs as $key => $label) : ?>
                            <button type="button" class="hw-profile__hearth-shelf-tab<?php echo $first ? ' is-active' : ''; ?>" role="tab" aria-selected="<?php echo $first ? 'true' : 'false'; ?>" data-hw-shelf-tab="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></button>
                        <?php $first = false; endforeach; ?>
                    </div>
                    <?php foreach ($shelf_tabs as $key => $label) : ?>
                        <?php
                        $books = $shelf_data[$key] ?? [];
                        $active = ($key === array_key_first($shelf_tabs));
                        ?>
                        <div class="hw-profile__hearth-shelf-panel<?php echo $active ? ' is-active' : ''; ?>" data-hw-shelf-panel="<?php echo esc_attr($key); ?>" role="tabpanel"<?php echo $active ? '' : ' hidden'; ?>>
                            <?php if ($books) : ?>
                                <div class="hw-profile__hearth-shelf-rail">
                                    <?php foreach (array_slice($books, 0, $shelf_limit) as $book) : ?>
                                        <a class="hw-profile__hearth-shelf-book" href="<?php echo esc_url((string) ($book['url'] ?? '#')); ?>">
                                            <?php if (!empty($book['thumb'])) : ?>
                                                <img src="<?php echo esc_url((string) $book['thumb']); ?>" alt="" loading="lazy" />
                                            <?php else : ?>
                                                <span class="hw-profile__story-ph" aria-hidden="true"></span>
                                            <?php endif; ?>
                                            <span class="hw-profile__hearth-shelf-book-title"><?php echo esc_html((string) ($book['title'] ?? '')); ?></span>
                                            <?php if (!empty($book['chapters'])) : ?>
                                                <span class="hw-profile__hearth-shelf-book-meta"><?php echo esc_html(sprintf(
                                                    /* translators: %d: chapter count */
                                                    _n('%d chapter', '%d chapters', (int) $book['chapters'], 'default'),
                                                    (int) $book['chapters']
                                                )); ?></span>
                                            <?php endif; ?>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php else : ?>
                                <p class="hw-profile__hearth-empty"><?php esc_html_e('No stories here yet.', 'default'); ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </section>
            <?php elseif ($is_self) : ?>
                <section class="hw-profile__card hw-profile__hearth-shelf hw-profile__hearth-shelf--author hw-profile__hearth-shelf--empty" data-hw-hearth-shelf>
                    <div class="hw-profile__card-head">
                        <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('book'); // phpcs:ignore ?></span><?php esc_html_e('My Stories', 'default'); ?></h2>
                    </div>
                    <p class="hw-profile__hearth-empty"><?php esc_html_e('No stories yet. Open Writing Studio to draft and publish your first chapter.', 'default'); ?></p>
                    <p>
                        <a class="hw-profile__btn hw-profile__btn--continue" href="<?php echo esc_url($studio_url); ?>"><?php esc_html_e('Open Writing Studio', 'default'); ?></a>
                    </p>
                </section>
            <?php endif; ?>

            <?php if ($current_project) : ?>
                <section class="hw-profile__card hw-profile__hearth-reading hw-profile__hearth-project">
                    <div class="hw-profile__card-head">
                        <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('book'); // phpcs:ignore ?></span><?php esc_html_e('Current project', 'default'); ?></h2>
                    </div>
                    <div class="hw-profile__hearth-reading-body">
                        <a class="hw-profile__hearth-reading-cover" href="<?php echo esc_url((string) $current_project['url']); ?>">
                            <?php if (!empty($current_project['thumb'])) : ?>
                                <img src="<?php echo esc_url((string) $current_project['thumb']); ?>" alt="" loading="lazy" />
                            <?php else : ?>
                                <span class="hw-profile__story-ph" aria-hidden="true"></span>
                            <?php endif; ?>
                        </a>
                        <div class="hw-profile__hearth-reading-copy">
                            <a href="<?php echo esc_url((string) $current_project['url']); ?>"><strong><?php echo esc_html((string) $current_project['title']); ?></strong></a>
                            <span class="hw-profile__hearth-project-update"><?php echo esc_html((string) $current_project['update_label']); ?></span>
                            <?php if (!empty($current_project['modified_at'])) : ?>
                                <time class="hw-profile__hearth-project-time" datetime="<?php echo esc_attr(get_date_from_gmt(get_gmt_from_date($current_project['modified_at']), 'c')); ?>">
                                    <?php echo esc_html(sprintf(
                                        /* translators: %s: human-readable date */
                                        __('Updated %s', 'default'),
                                        mysql2date(get_option('date_format'), $current_project['modified_at'])
                                    )); ?>
                                </time>
                            <?php endif; ?>
                            <?php if ($is_self) : ?>
                                <a class="hw-profile__btn hw-profile__btn--continue" href="<?php echo esc_url($studio_url); ?>"><?php esc_html_e('Open in Studio', 'default'); ?></a>
                            <?php else : ?>
                                <a class="hw-profile__btn hw-profile__btn--continue" href="<?php echo esc_url((string) $current_project['url']); ?>"><?php esc_html_e('View story', 'default'); ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <section class="hw-profile__card hw-profile__hearth-around hw-profile__hearth-writing-stats">
                <div class="hw-profile__card-head">
                    <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('chart'); // phpcs:ignore ?></span><?php esc_html_e('Writing stats', 'default'); ?></h2>
                    <?php if ($is_self) : ?>
                        <button type="button" class="hw-profile__linkish" data-tab-jump="stories"><?php esc_html_e('View stories', 'default'); ?></button>
                    <?php endif; ?>
                </div>
                <ul class="hw-profile__hearth-metrics hw-profile__hearth-metrics--writing">
                    <?php
                    $metrics = [
                        ['value' => hw_profile_format_count($writing_stats['stories_published']), 'label' => __('Stories published', 'default')],
                        ['value' => hw_profile_format_count($writing_stats['chapters_published']), 'label' => __('Chapters published', 'default')],
                        ['value' => hw_profile_format_count($writing_stats['words_written']), 'label' => __('Words written', 'default')],
                        ['value' => hw_profile_format_count($writing_stats['total_reads']), 'label' => __('Total reads', 'default')],
                        ['value' => hw_profile_format_count($writing_stats['total_comments']), 'label' => __('Total comments', 'default')],
                        ['value' => $writing_stats['completion_rate'] !== null
                            ? number_format_i18n($writing_stats['completion_rate'], 1) . '%'
                            : '—',
                            'label' => __('Story completion rate', 'default')],
                    ];
                    foreach ($metrics as $m) :
                        ?>
                        <li><strong><?php echo esc_html((string) $m['value']); ?></strong><span><?php echo esc_html($m['label']); ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </section>

            <section class="hw-profile__card hw-profile__badges-card hw-profile__hearth-badges" aria-label="<?php esc_attr_e('Featured badges', 'default'); ?>">
                <div class="hw-profile__card-head">
                    <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('trophy'); // phpcs:ignore ?></span><?php esc_html_e('Featured badges', 'default'); ?></h2>
                    <?php if ($is_self) : ?>
                        <button type="button" class="hw-profile__linkish" data-hw-profile-toggle-customize><?php esc_html_e('Edit showcase', 'default'); ?></button>
                    <?php else : ?>
                        <button type="button" class="hw-profile__linkish" data-tab-jump="progress"><?php esc_html_e('Open path', 'default'); ?></button>
                    <?php endif; ?>
                </div>
                <?php
                if (function_exists('hw_profile_render_showcase_for_mode')) {
                    echo hw_profile_render_showcase_for_mode($showcase_slots, $catalog, $highest, 'author', $prog_v2); // phpcs:ignore
                }
                ?>
            </section>

            <?php if ($hearth['show_guestbook'] || $is_self) : ?>
                <section class="hw-profile__card hw-profile__hearth-guestbook" data-hw-guestbook data-profile-user="<?php echo esc_attr((string) $uid); ?>">
                    <div class="hw-profile__card-head">
                        <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('message'); // phpcs:ignore ?></span><?php esc_html_e('Guestbook', 'default'); ?></h2>
                    </div>
                    <?php if (is_user_logged_in()) : ?>
                        <form class="hw-profile__guestbook-form" data-hw-guestbook-form>
                            <label class="screen-reader-text" for="hw-guestbook-body-author"><?php esc_html_e('Leave a note', 'default'); ?></label>
                            <textarea id="hw-guestbook-body-author" name="body" rows="2" maxlength="500" placeholder="<?php echo esc_attr($is_self ? __('Leave a note on your Hearth…', 'default') : __('Leave a note…', 'default')); ?>"></textarea>
                            <button type="submit" class="hw-profile__btn hw-profile__btn--small"><?php esc_html_e('Post Note', 'default'); ?></button>
                        </form>
                    <?php else : ?>
                        <p class="hw-profile__hearth-empty"><?php esc_html_e('Sign in to leave a note.', 'default'); ?></p>
                    <?php endif; ?>
                    <div class="hw-profile__guestbook-list" data-hw-guestbook-list>
                        <?php if ($guestbook) : ?>
                            <?php foreach ($guestbook as $note) : ?>
                                <article class="hw-profile__guestbook-note">
                                    <?php
                                    if (function_exists('hw_cosmetics_flair_avatar_html') && !empty($note['avatar'])) {
                                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hw_cosmetics_flair_avatar_html() escapes all dynamic values internally.
                                        echo hw_cosmetics_flair_avatar_html((int) $note['author_id'], (string) $note['avatar'], [
                                            'class' => 'hw-flair-avatar hw-profile__guestbook-avatar',
                                            'alt' => (string) $note['author_name'],
                                            'size' => 40,
                                        ]);
                                    } elseif ($note['avatar'] !== '') {
                                        echo '<img class="hw-profile__guestbook-avatar" src="' . esc_url($note['avatar']) . '" alt="" width="40" height="40" loading="lazy" />';
                                    }
                                    ?>
                                    <div class="hw-profile__guestbook-copy">
                                        <header>
                                            <?php
                                            if (function_exists('hw_cosmetics_display_name_html')) {
                                                echo hw_cosmetics_display_name_html((int) $note['author_id'], (string) $note['author_name'], (string) $note['author_url']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                            } elseif ($note['author_url'] !== '') {
                                                echo '<a href="' . esc_url((string) $note['author_url']) . '">' . esc_html((string) $note['author_name']) . '</a>';
                                            } else {
                                                echo '<strong>' . esc_html((string) $note['author_name']) . '</strong>';
                                            }
                                            ?>
                                            <time datetime="<?php echo esc_attr($note['created_at']); ?>"><?php echo esc_html(mysql2date(get_option('date_format'), $note['created_at'])); ?></time>
                                        </header>
                                        <p><?php echo esc_html($note['body']); ?></p>
                                        <?php if ($is_self) : ?>
                                            <button type="button" class="hw-profile__linkish" data-hw-guestbook-delete="<?php echo esc_attr((string) $note['id']); ?>"><?php esc_html_e('Remove', 'default'); ?></button>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        <?php else : ?>
                            <p class="hw-profile__hearth-empty"><?php esc_html_e('No notes yet — be the first to say hello.', 'default'); ?></p>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>
        </div>
        <?php
    }
}
