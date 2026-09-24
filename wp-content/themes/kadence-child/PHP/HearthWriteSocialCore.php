<?php
/**
 * Social v2 core — first-class communities, posts, topic follows, feed helpers.
 *
 * @see docs/social-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

define('HW_SOCIAL_V2_DB_VERSION', '1.3.0');

if (!function_exists('hw_social_v2_table')) {
    function hw_social_v2_table($suffix) {
        global $wpdb;
        return $wpdb->prefix . $suffix;
    }
}

if (!function_exists('hw_social_v2_install')) {
    function hw_social_v2_install() {
        global $wpdb;
        $v = (string) get_option('hw_social_v2_db_v', '');
        if ($v === HW_SOCIAL_V2_DB_VERSION) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        $communities = hw_social_v2_table('hw_communities');
        $memberships = hw_social_v2_table('hw_community_memberships');
        $invites = hw_social_v2_table('hw_community_invites');
        $posts = hw_social_v2_table('hw_social_posts');
        $comments = hw_social_v2_table('hw_social_post_comments');
        $appreciations = hw_social_v2_table('hw_social_appreciations');
        $votes = hw_social_v2_table('hw_social_votes');
        $topic_follows = hw_social_v2_table('hw_topic_follows');
        $feed_events = hw_social_v2_table('hw_feed_events');
        $community_prompts = hw_social_v2_table('hw_community_prompts');
        $community_events = hw_social_v2_table('hw_community_events');

        dbDelta("CREATE TABLE {$communities} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            slug varchar(191) NOT NULL,
            name varchar(191) NOT NULL,
            description text NULL,
            cover_id bigint(20) unsigned NOT NULL DEFAULT 0,
            icon_id bigint(20) unsigned NOT NULL DEFAULT 0,
            category_key varchar(64) NOT NULL DEFAULT '',
            owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'active',
            member_count int(11) NOT NULL DEFAULT 0,
            settings longtext NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug),
            KEY status_cat (status, category_key),
            KEY owner_id (owner_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$memberships} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            community_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            role varchar(20) NOT NULL DEFAULT 'member',
            status varchar(20) NOT NULL DEFAULT 'active',
            caps longtext NULL,
            muted_until datetime NULL,
            joined_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY community_user (community_id, user_id),
            KEY user_status (user_id, status),
            KEY community_role (community_id, role),
            KEY muted_until (muted_until)
        ) {$charset};");

        dbDelta("CREATE TABLE {$invites} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            community_id bigint(20) unsigned NOT NULL,
            inviter_id bigint(20) unsigned NOT NULL,
            invitee_id bigint(20) unsigned NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            created_at datetime NOT NULL,
            responded_at datetime NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY community_invitee (community_id, invitee_id),
            KEY invitee_status (invitee_id, status)
        ) {$charset};");

        dbDelta("CREATE TABLE {$posts} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            author_id bigint(20) unsigned NOT NULL,
            body longtext NOT NULL,
            post_type varchar(32) NOT NULL DEFAULT 'discussion',
            audience varchar(20) NOT NULL DEFAULT 'public',
            community_id bigint(20) unsigned NOT NULL DEFAULT 0,
            story_id bigint(20) unsigned NOT NULL DEFAULT 0,
            topic_term_id bigint(20) unsigned NOT NULL DEFAULT 0,
            media_json longtext NULL,
            status varchar(20) NOT NULL DEFAULT 'visible',
            comment_count int(11) NOT NULL DEFAULT 0,
            appreciate_count int(11) NOT NULL DEFAULT 0,
            up_count int(11) NOT NULL DEFAULT 0,
            down_count int(11) NOT NULL DEFAULT 0,
            score int(11) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY author_created (author_id, created_at),
            KEY audience_created (audience, created_at),
            KEY community_created (community_id, created_at),
            KEY status_created (status, created_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$comments} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            post_id bigint(20) unsigned NOT NULL,
            author_id bigint(20) unsigned NOT NULL,
            parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
            body longtext NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'visible',
            appreciate_count int(11) NOT NULL DEFAULT 0,
            up_count int(11) NOT NULL DEFAULT 0,
            down_count int(11) NOT NULL DEFAULT 0,
            score int(11) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY post_created (post_id, created_at),
            KEY parent_id (parent_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$appreciations} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            target_type varchar(32) NOT NULL,
            target_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY target_user (target_type, target_id, user_id),
            KEY user_id (user_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$votes} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            target_type varchar(32) NOT NULL,
            target_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            vote tinyint(4) NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY target_user (target_type, target_id, user_id),
            KEY user_id (user_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$topic_follows} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            term_id bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY user_term (user_id, term_id),
            KEY term_id (term_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$feed_events} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            actor_id bigint(20) unsigned NOT NULL,
            verb varchar(32) NOT NULL,
            object_type varchar(32) NOT NULL,
            object_id bigint(20) unsigned NOT NULL,
            reason_code varchar(32) NOT NULL DEFAULT '',
            community_id bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY actor_created (actor_id, created_at),
            KEY object_lookup (object_type, object_id),
            KEY community_created (community_id, created_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$community_prompts} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            community_id bigint(20) unsigned NOT NULL,
            author_id bigint(20) unsigned NOT NULL,
            title varchar(191) NOT NULL,
            body longtext NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'open',
            opens_at datetime NULL,
            closes_at datetime NULL,
            response_count int(11) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY community_status (community_id, status),
            KEY community_created (community_id, created_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$community_events} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            community_id bigint(20) unsigned NOT NULL,
            author_id bigint(20) unsigned NOT NULL,
            title varchar(191) NOT NULL,
            description longtext NULL,
            location_url varchar(500) NOT NULL DEFAULT '',
            starts_at datetime NOT NULL,
            ends_at datetime NULL,
            status varchar(20) NOT NULL DEFAULT 'scheduled',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY community_status (community_id, status),
            KEY community_starts (community_id, starts_at)
        ) {$charset};");

        // Optional community_id on legacy discussion topics.
        $topics = hw_social_v2_table('hw_community_topics');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $col = $wpdb->get_results($wpdb->prepare('SHOW COLUMNS FROM `' . esc_sql($topics) . '` LIKE %s', 'community_id'));
        if (empty($col)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
            $wpdb->query("ALTER TABLE `{$topics}` ADD COLUMN community_id bigint(20) unsigned NOT NULL DEFAULT 0 AFTER scope_id, ADD KEY community_id (community_id)");
        }

        update_option('hw_social_v2_db_v', HW_SOCIAL_V2_DB_VERSION, false);
        hw_social_v2_seed_starter_communities();
        hw_social_v2_migrate_genre_communities();
    }
}
// This module is loaded lazily, on social routes only, so it cannot rely on
// the schema gate at `init` priority 1 -- that has already fired. It installs
// itself, serialized by hw_schema_run_installer_now(); the version guard inside
// the installer makes the repeat call free.
if (did_action('init')) {
    hw_schema_run_installer_now('hw_social_v2_install');
} else {
    add_action('init', static function () {
        hw_schema_run_installer_now('hw_social_v2_install');
    }, 7);
}

if (!function_exists('hw_social_v2_seed_catalog')) {
    /**
     * @return array<int, array{slug:string,name:string,description:string,category_key:string,genre_slug:string,featured:bool}>
     */
    function hw_social_v2_seed_catalog() {
        return [
            ['slug' => 'fantasy-writers', 'name' => 'Fantasy Writers', 'description' => 'Magic, worlds, and legendary quests — share craft and stories.', 'category_key' => 'genres', 'genre_slug' => 'fantasy', 'featured' => true],
            ['slug' => 'science-fiction', 'name' => 'Science Fiction', 'description' => 'Futures, tech, and the unknown. Build worlds beyond the hearth.', 'category_key' => 'genres', 'genre_slug' => 'sci-fi', 'featured' => true],
            ['slug' => 'writing-critique', 'name' => 'Writing Critique', 'description' => 'Thoughtful feedback for writers who want to grow.', 'category_key' => 'critique', 'genre_slug' => '', 'featured' => true],
            ['slug' => 'romance-writers', 'name' => 'Romance Writers', 'description' => 'Love stories in every shade and season.', 'category_key' => 'genres', 'genre_slug' => 'romance', 'featured' => false],
            ['slug' => 'worldbuilding', 'name' => 'Worldbuilding', 'description' => 'Maps, cultures, magic systems, and living settings.', 'category_key' => 'worldbuilding', 'genre_slug' => '', 'featured' => false],
            ['slug' => 'horror-writers', 'name' => 'Horror Writers', 'description' => 'Dark tales that linger after the last page.', 'category_key' => 'genres', 'genre_slug' => 'horror', 'featured' => false],
            ['slug' => 'short-story-writers', 'name' => 'Short Story Writers', 'description' => 'Tight craft for complete arcs in fewer pages.', 'category_key' => 'writing', 'genre_slug' => '', 'featured' => false],
            ['slug' => 'poetry-circle', 'name' => 'Poetry Circle', 'description' => 'Verse, voice, and quiet fire.', 'category_key' => 'writing', 'genre_slug' => '', 'featured' => false],
            ['slug' => 'character-craft', 'name' => 'Character Craft', 'description' => 'Motivation, voice, and people who feel real.', 'category_key' => 'character-craft', 'genre_slug' => '', 'featured' => false],
            ['slug' => 'writing-prompts', 'name' => 'Writing Prompts', 'description' => 'Spark sessions and shared invitations to write.', 'category_key' => 'prompts-challenges', 'genre_slug' => '', 'featured' => false],
            ['slug' => 'indie-authors', 'name' => 'Indie Authors', 'description' => 'Publishing paths, covers, and finding readers.', 'category_key' => 'publishing', 'genre_slug' => '', 'featured' => false],
            ['slug' => 'readers-lounge', 'name' => "Reader's Lounge", 'description' => 'Talk about what you are reading by the fire.', 'category_key' => 'reading', 'genre_slug' => '', 'featured' => false],
            ['slug' => 'cozy-corner', 'name' => 'Cozy Corner', 'description' => 'Warm reads, soft stakes, and kind company.', 'category_key' => 'reading', 'genre_slug' => '', 'featured' => false],
        ];
    }
}

if (!function_exists('hw_social_v2_seed_starter_communities')) {
    function hw_social_v2_seed_starter_communities() {
        global $wpdb;
        $table = hw_social_v2_table('hw_communities');
        $now = current_time('mysql');
        foreach (hw_social_v2_seed_catalog() as $row) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE slug = %s LIMIT 1", $table, $row['slug']));
            if ($exists > 0) {
                continue;
            }
            $genre_term_id = 0;
            if ($row['genre_slug'] !== '' && taxonomy_exists('genre')) {
                $term = get_term_by('slug', $row['genre_slug'], 'genre');
                if (!$term instanceof WP_Term) {
                    $term = get_term_by('slug', str_replace('sci-fi', 'science-fiction', $row['genre_slug']), 'genre');
                }
                if ($term instanceof WP_Term) {
                    $genre_term_id = (int) $term->term_id;
                }
            }
            $settings = wp_json_encode([
                'genre_term_id' => $genre_term_id,
                'featured' => !empty($row['featured']),
                'seeded' => true,
                'rules' => [
                    'Be kind and constructive.',
                    'No spoilers without a clear warning.',
                    'Critique the work, not the writer.',
                ],
            ]);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->insert(
                $table,
                [
                    'slug' => $row['slug'],
                    'name' => $row['name'],
                    'description' => $row['description'],
                    'cover_id' => 0,
                    'icon_id' => 0,
                    'category_key' => $row['category_key'],
                    'owner_id' => 0,
                    'status' => 'active',
                    'member_count' => 0,
                    'settings' => $settings,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                ['%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%d', '%s', '%s', '%s']
            );
        }
    }
}

if (!function_exists('hw_social_v2_migrate_genre_communities')) {
    /** Idempotent: map legacy genre memberships into first-class communities. */
    function hw_social_v2_migrate_genre_communities() {
        global $wpdb;
        if (get_option('hw_social_v2_genre_mig_1') === '1') {
            return;
        }
        $communities = hw_social_v2_table('hw_communities');
        $memberships = hw_social_v2_table('hw_community_memberships');
        $legacy_members = hw_social_v2_table('hw_community_members');
        $topics = hw_social_v2_table('hw_community_topics');
        $now = current_time('mysql');

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results("SELECT id, settings FROM {$communities}", ARRAY_A);
        if (!is_array($rows)) {
            $rows = [];
        }
        foreach ($rows as $c) {
            $cid = (int) $c['id'];
            $settings = json_decode((string) ($c['settings'] ?? ''), true);
            $term_id = is_array($settings) ? absint($settings['genre_term_id'] ?? 0) : 0;
            if ($term_id <= 0) {
                continue;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $leg = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT user_id, joined_at FROM %i WHERE scope_type = 'genre' AND scope_id = %d",
                    $legacy_members,
                    $term_id
                ),
                ARRAY_A
            );
            if (!is_array($leg)) {
                continue;
            }
            foreach ($leg as $m) {
                $uid = absint($m['user_id'] ?? 0);
                if ($uid <= 0) {
                    continue;
                }
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
                $wpdb->query(
                    $wpdb->prepare(
                        "INSERT IGNORE INTO %i (community_id, user_id, role, status, joined_at) VALUES (%d, %d, 'member', 'active', %s)",
                        $memberships,
                        $cid,
                        $uid,
                        !empty($m['joined_at']) ? $m['joined_at'] : $now
                    )
                );
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE %i SET community_id = %d WHERE scope_type = 'genre' AND scope_id = %d AND community_id = 0",
                    $topics,
                    $cid,
                    $term_id
                )
            );
            hw_social_community_recount_members($cid);
        }
        update_option('hw_social_v2_genre_mig_1', '1', false);
    }
}

if (!function_exists('hw_social_community_recount_members')) {
    function hw_social_community_recount_members($community_id) {
        global $wpdb;
        $community_id = absint($community_id);
        if ($community_id <= 0) {
            return;
        }
        $memberships = hw_social_v2_table('hw_community_memberships');
        $communities = hw_social_v2_table('hw_communities');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE community_id = %d AND status = 'active'",
            $memberships,
            $community_id
        ));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update($communities, ['member_count' => $count, 'updated_at' => current_time('mysql')], ['id' => $community_id], ['%d', '%s'], ['%d']);
    }
}

if (!function_exists('hw_social_community_get')) {
    /** @return array<string,mixed>|null */
    function hw_social_community_get($id_or_slug) {
        global $wpdb;
        $table = hw_social_v2_table('hw_communities');
        if (is_numeric($id_or_slug)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d LIMIT 1", $table, absint($id_or_slug)), ARRAY_A);
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE slug = %s LIMIT 1", $table, sanitize_title((string) $id_or_slug)), ARRAY_A);
        }
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('hw_social_community_seed_assets')) {
    /**
     * Seed Recraft art is retired for discovery cards — empty cover/icon lets the
     * React island paint a stable wide-gamut color theme from community id/slug.
     * Owner attachment IDs still win in hw_social_community_dto().
     *
     * @return array{cover?:string,icon?:string}
     */
    function hw_social_community_seed_assets($slug) {
        unset($slug);
        return [];
    }
}

if (!function_exists('hw_social_community_upload_image')) {
    /**
     * @param string $file_key $_FILES key (`cover` or `icon`)
     * @return int|WP_Error Attachment ID, or 0 when no file was sent.
     */
    function hw_social_community_upload_image($file_key) {
        if (function_exists('hw_social_ajax_require_login')) {
            hw_social_ajax_require_login();
        }
        $file_key = sanitize_key((string) $file_key);
        if ($file_key === '' || empty($_FILES[$file_key]) || empty($_FILES[$file_key]['name'])) {
            return 0;
        }
        $err = isset($_FILES[$file_key]['error']) ? absint($_FILES[$file_key]['error']) : UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_NO_FILE) {
            return 0;
        }
        if ($err !== UPLOAD_ERR_OK) {
            return new WP_Error('upload', 'Could not upload that image.');
        }
        $type = isset($_FILES[$file_key]['type']) ? sanitize_text_field(wp_unslash((string) $_FILES[$file_key]['type'])) : '';
        $filename = isset($_FILES[$file_key]['name']) ? sanitize_file_name(wp_unslash((string) $_FILES[$file_key]['name'])) : '';
        $checked = wp_check_filetype($filename);
        $allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (!in_array($type, $allowed, true) && !in_array((string) ($checked['type'] ?? ''), $allowed, true)) {
            return new WP_Error('upload', 'Use a JPG, PNG, WebP, or GIF.');
        }
        $size = isset($_FILES[$file_key]['size']) ? absint($_FILES[$file_key]['size']) : 0;
        if ($size > 4 * 1024 * 1024) {
            return new WP_Error('upload', 'Image must be 4MB or smaller.');
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $id = media_handle_upload($file_key, 0);
        if (is_wp_error($id)) {
            return $id;
        }
        return (int) $id;
    }
}

if (!function_exists('hw_social_communities_last_active_map')) {
    /**
     * Latest visible post time per community (one query).
     *
     * @param int[] $ids
     * @return array<int,string>
     */
    function hw_social_communities_last_active_map(array $ids) {
        global $wpdb;
        $clean = [];
        foreach ($ids as $id) {
            $id = absint($id);
            if ($id > 0) {
                $clean[$id] = $id;
            }
        }
        if (!$clean) {
            return [];
        }
        $posts = hw_social_v2_table('hw_social_posts');
        $ids = array_values($clean);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT community_id, MAX(created_at) AS last_active_at FROM %i WHERE community_id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ") AND status = 'visible' GROUP BY community_id",
            array_merge([$posts], $ids)
        ), ARRAY_A);
        $map = [];
        foreach ((array) $rows as $row) {
            $map[(int) $row['community_id']] = (string) $row['last_active_at'];
        }
        return $map;
    }
}

if (!function_exists('hw_social_community_dto')) {
    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    function hw_social_community_dto(array $row, $viewer_id = 0) {
        $id = (int) ($row['id'] ?? 0);
        $settings = json_decode((string) ($row['settings'] ?? ''), true);
        if (!is_array($settings)) {
            $settings = [];
        }
        $cover = '';
        $icon = '';
        $cover_id = absint($row['cover_id'] ?? 0);
        $icon_id = absint($row['icon_id'] ?? 0);
        if ($cover_id > 0) {
            $cover = (string) wp_get_attachment_image_url($cover_id, 'large');
        }
        // Owner-specified icon wins; otherwise derive a small crop from the cover.
        if ($icon_id > 0) {
            $icon = (string) wp_get_attachment_image_url($icon_id, 'thumbnail');
        } elseif ($cover_id > 0) {
            $icon = (string) (wp_get_attachment_image_url($cover_id, 'thumbnail') ?: wp_get_attachment_image_url($cover_id, 'medium'));
        }
        if ($cover === '') {
            $seed = hw_social_community_seed_assets((string) ($row['slug'] ?? ''));
            if (!empty($seed['cover'])) {
                $cover = $seed['cover'];
            }
            // Seeded communities may ship a dedicated icon; user-created rooms without
            // an owner icon keep using the cover as the sidebar badge.
            if ($icon === '' && $icon_id <= 0 && !empty($seed['icon']) && !empty($settings['seeded'])) {
                $icon = $seed['icon'];
            }
        }
        if ($icon === '' && $cover !== '') {
            $icon = $cover;
        }
        if ($icon === '') {
            $seed = hw_social_community_seed_assets((string) ($row['slug'] ?? ''));
            if (!empty($seed['icon'])) {
                $icon = $seed['icon'];
            }
        }
        $rules = [];
        if (!empty($settings['rules']) && is_array($settings['rules'])) {
            foreach ($settings['rules'] as $rule) {
                $rule = trim((string) $rule);
                if ($rule !== '') {
                    $rules[] = $rule;
                }
            }
        }
        if (!$rules) {
            $rules = [
                'Be kind and constructive.',
                'No spoilers without a clear warning.',
                'Critique the work, not the writer.',
            ];
        }
        // Demo member counts for empty seeded rooms (visual QA).
        $member_count = (int) ($row['member_count'] ?? 0);
        if ($member_count <= 0 && !empty($settings['seeded'])) {
            $demo = [
                'fantasy-writers' => 12400,
                'science-fiction' => 9800,
                'writing-critique' => 5400,
                'romance-writers' => 7600,
                'worldbuilding' => 4100,
                'horror-writers' => 3200,
                'short-story-writers' => 2900,
                'poetry-circle' => 1800,
                'character-craft' => 2600,
                'writing-prompts' => 5100,
                'indie-authors' => 3700,
                'readers-lounge' => 8900,
                'cozy-corner' => 2200,
            ];
            $slug = (string) ($row['slug'] ?? '');
            if (isset($demo[$slug])) {
                $member_count = $demo[$slug];
            }
        }
        $joined = false;
        $role = '';
        $muted_until = null;
        $viewer_id = absint($viewer_id);
        if ($viewer_id > 0 && $id > 0) {
            $m = hw_social_membership_get($id, $viewer_id);
            if ($m && ($m['status'] ?? '') === 'active') {
                $joined = true;
                $role = (string) ($m['role'] ?? 'member');
                if (function_exists('hw_social_community_membership_muted_until')) {
                    $muted_until = hw_social_community_membership_muted_until($m);
                }
            }
        }
        return [
            'id' => $id,
            'slug' => (string) ($row['slug'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'category_key' => (string) ($row['category_key'] ?? ''),
            'cover' => $cover,
            'icon' => $icon,
            'rules' => $rules,
            'member_count' => $member_count,
            'featured' => !empty($settings['featured']),
            'joined' => $joined,
            'role' => $role,
            'muted_until' => $muted_until,
            'url' => home_url('/communities/?hw_community=' . rawurlencode((string) ($row['slug'] ?? ''))),
            'last_active_at' => (string) ($row['last_active_at'] ?? $row['updated_at'] ?? $row['created_at'] ?? ''),
        ];
    }
}

if (!function_exists('hw_social_membership_get')) {
    /** @return array<string,mixed>|null */
    function hw_social_membership_get($community_id, $user_id) {
        global $wpdb;
        $table = hw_social_v2_table('hw_community_memberships');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE community_id = %d AND user_id = %d LIMIT 1",
                $table,
                absint($community_id),
                absint($user_id)
            ),
            ARRAY_A
        );
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('hw_social_community_join')) {
    function hw_social_community_join($community_id, $user_id) {
        global $wpdb;
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        if ($community_id <= 0 || $user_id <= 0) {
            return new WP_Error('invalid', 'Invalid community or user.');
        }
        $c = hw_social_community_get($community_id);
        if (!$c || ($c['status'] ?? '') !== 'active') {
            return new WP_Error('missing', 'Community not found.');
        }
        if (function_exists('hw_user_block_either_way') && function_exists('hw_social_user_exists')) {
            // no-op: blocks are person-to-person
        }
        $table = hw_social_v2_table('hw_community_memberships');
        $existing = hw_social_membership_get($community_id, $user_id);
        if ($existing && ($existing['status'] ?? '') === 'banned') {
            return new WP_Error('banned', 'You cannot join this community.');
        }
        $now = current_time('mysql');
        if ($existing) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update(
                $table,
                ['status' => 'active', 'joined_at' => $now],
                ['id' => (int) $existing['id']],
                ['%s', '%s'],
                ['%d']
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->insert(
                $table,
                [
                    'community_id' => $community_id,
                    'user_id' => $user_id,
                    'role' => 'member',
                    'status' => 'active',
                    'joined_at' => $now,
                ],
                ['%d', '%d', '%s', '%s', '%s']
            );
        }
        hw_social_community_recount_members($community_id);
        return true;
    }
}

if (!function_exists('hw_social_community_leave')) {
    function hw_social_community_leave($community_id, $user_id) {
        global $wpdb;
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        $m = hw_social_membership_get($community_id, $user_id);
        if (!$m) {
            return true;
        }
        if (($m['role'] ?? '') === 'owner') {
            return new WP_Error('owner', 'Owners cannot leave without transferring ownership.');
        }
        $table = hw_social_v2_table('hw_community_memberships');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->delete($table, ['id' => (int) $m['id']], ['%d']);
        hw_social_community_recount_members($community_id);
        return true;
    }
}

if (!function_exists('hw_social_community_create')) {
    /**
     * @param array{name:string,description?:string,category_key?:string,rules?:array<int,string>,cover_id?:int,icon_id?:int,story_id?:int} $args
     * @return int|WP_Error
     */
    function hw_social_community_create($user_id, array $args) {
        global $wpdb;
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return new WP_Error('auth', 'Login required.');
        }
        $name = sanitize_text_field((string) ($args['name'] ?? ''));
        if ($name === '' || mb_strlen($name) < 3) {
            return new WP_Error('name', 'Name must be at least 3 characters.');
        }
        $slug = sanitize_title($name);
        if ($slug === '') {
            $slug = 'community-' . $user_id . '-' . time();
        }
        $base = $slug;
        $i = 1;
        while (hw_social_community_get($slug)) {
            $slug = $base . '-' . $i;
            $i++;
        }
        $rules = [];
        if (!empty($args['rules']) && is_array($args['rules'])) {
            foreach ($args['rules'] as $rule) {
                $rule = sanitize_text_field((string) $rule);
                if ($rule !== '') {
                    $rules[] = $rule;
                }
                if (count($rules) >= 12) {
                    break;
                }
            }
        }
        if (!$rules) {
            $rules = [
                'Be kind and constructive.',
                'No spoilers without a clear warning.',
                'Critique the work, not the writer.',
            ];
        }
        $now = current_time('mysql');
        $table = hw_social_v2_table('hw_communities');
        $story_id = absint($args['story_id'] ?? 0);
        $settings = [
            'featured' => false,
            'seeded' => false,
            'rules' => $rules,
            'moderator_caps' => hw_social_community_default_moderator_caps(),
        ];
        if ($story_id > 0) {
            $settings['story_id'] = $story_id;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $ok = $wpdb->insert(
            $table,
            [
                'slug' => $slug,
                'name' => $name,
                'description' => sanitize_textarea_field((string) ($args['description'] ?? '')),
                'cover_id' => absint($args['cover_id'] ?? 0),
                'icon_id' => absint($args['icon_id'] ?? 0),
                'category_key' => sanitize_key((string) ($args['category_key'] ?? 'writing')) ?: 'writing',
                'owner_id' => $user_id,
                'status' => 'active',
                'member_count' => 0,
                'settings' => wp_json_encode($settings),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%d', '%s', '%s', '%s']
        );
        if (!$ok) {
            return new WP_Error('db', 'Could not create community.');
        }
        $cid = (int) $wpdb->insert_id;
        $memberships = hw_social_v2_table('hw_community_memberships');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert(
            $memberships,
            [
                'community_id' => $cid,
                'user_id' => $user_id,
                'role' => 'owner',
                'status' => 'active',
                'joined_at' => $now,
            ],
            ['%d', '%d', '%s', '%s', '%s']
        );
        hw_social_community_recount_members($cid);
        if ($story_id > 0) {
            update_post_meta($story_id, 'hw_social_community_id', $cid);
        }
        return $cid;
    }
}

if (!function_exists('hw_social_story_community_id')) {
    /**
     * Linked first-class community for a story (post meta), if still active.
     */
    function hw_social_story_community_id($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return 0;
        }
        $cid = absint(get_post_meta($story_id, 'hw_social_community_id', true));
        if ($cid <= 0 || !function_exists('hw_social_community_get')) {
            return 0;
        }
        $row = hw_social_community_get($cid);
        if (!$row || ($row['status'] ?? '') !== 'active') {
            return 0;
        }
        return $cid;
    }
}

if (!function_exists('hw_social_ensure_story_community')) {
    /**
     * Find or create the React Communities room for a story.
     *
     * @return array{ok:bool,community_id?:int,url?:string,slug?:string,message?:string}
     */
    function hw_social_ensure_story_community($story_id, $user_id = 0) {
        $story_id = absint($story_id);
        $user_id = $user_id > 0 ? absint($user_id) : get_current_user_id();
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            return ['ok' => false, 'message' => __('Invalid story.', 'default')];
        }
        if ($user_id <= 0) {
            return ['ok' => false, 'message' => __('Sign in required.', 'default')];
        }
        if ((int) get_post_field('post_author', $story_id) !== $user_id && !user_can($user_id, 'edit_post', $story_id)) {
            return ['ok' => false, 'message' => __('You cannot manage this story’s community.', 'default')];
        }
        if (function_exists('kchw_hw_load_social_v2')) {
            kchw_hw_load_social_v2();
        }
        if (!function_exists('hw_social_community_create')) {
            return ['ok' => false, 'message' => __('Communities are unavailable.', 'default')];
        }

        $cid = hw_social_story_community_id($story_id);
        if ($cid <= 0) {
            $title = get_the_title($story_id);
            if ($title === '') {
                $title = __('Story community', 'default');
            }
            $created = hw_social_community_create($user_id, [
                'name' => $title,
                'description' => sprintf(
                    /* translators: %s: story title */
                    __('Reader room for “%s”.', 'default'),
                    $title
                ),
                'category_key' => 'writing',
                'story_id' => $story_id,
            ]);
            if (is_wp_error($created)) {
                return ['ok' => false, 'message' => $created->get_error_message()];
            }
            $cid = (int) $created;
        }

        $row = hw_social_community_get($cid);
        if (!$row) {
            return ['ok' => false, 'message' => __('Community not found.', 'default')];
        }
        $dto = hw_social_community_dto($row, $user_id);
        return [
            'ok' => true,
            'community_id' => $cid,
            'slug' => (string) ($dto['slug'] ?? ''),
            'url' => (string) ($dto['url'] ?? home_url('/communities/')),
        ];
    }
}

if (!function_exists('hw_social_community_cap_keys')) {
    /** @return array<int, string> */
    function hw_social_community_cap_keys() {
        return [
            'edit_settings',
            'manage_roles',
            'transfer_ownership',
            'invite',
            'moderate_posts',
            'kick_ban',
            'manage_prompts',
            'manage_events',
        ];
    }
}

if (!function_exists('hw_social_community_default_moderator_caps')) {
    /** @return array<string, bool> */
    function hw_social_community_default_moderator_caps() {
        return [
            'edit_settings' => false,
            'manage_roles' => false,
            'transfer_ownership' => false,
            'invite' => true,
            'moderate_posts' => true,
            'kick_ban' => false,
            'manage_prompts' => true,
            'manage_events' => true,
        ];
    }
}

if (!function_exists('hw_social_community_owner_caps')) {
    /** @return array<string, bool> */
    function hw_social_community_owner_caps() {
        $caps = [];
        foreach (hw_social_community_cap_keys() as $key) {
            $caps[$key] = true;
        }
        return $caps;
    }
}

if (!function_exists('hw_social_community_member_caps')) {
    /** @return array<string, bool> */
    function hw_social_community_member_caps() {
        $caps = [];
        foreach (hw_social_community_cap_keys() as $key) {
            $caps[$key] = false;
        }
        return $caps;
    }
}

if (!function_exists('hw_social_community_settings_array')) {
    /** @return array<string, mixed> */
    function hw_social_community_settings_array(array $community_row) {
        $settings = json_decode((string) ($community_row['settings'] ?? ''), true);
        return is_array($settings) ? $settings : [];
    }
}

if (!function_exists('hw_social_community_moderator_caps_resolved')) {
    /**
     * Community-level default caps for moderators (never includes transfer_ownership).
     *
     * @return array<string, bool>
     */
    function hw_social_community_moderator_caps_resolved(array $community_row) {
        $defaults = hw_social_community_default_moderator_caps();
        $settings = hw_social_community_settings_array($community_row);
        $stored = !empty($settings['moderator_caps']) && is_array($settings['moderator_caps'])
            ? $settings['moderator_caps']
            : [];
        $out = [];
        foreach ($defaults as $key => $fallback) {
            if ($key === 'transfer_ownership') {
                $out[$key] = false;
                continue;
            }
            $out[$key] = array_key_exists($key, $stored) ? !empty($stored[$key]) : $fallback;
        }
        return $out;
    }
}

if (!function_exists('hw_social_membership_caps_decoded')) {
    /** @return array<string, bool>|null */
    function hw_social_membership_caps_decoded($membership_row) {
        if (!is_array($membership_row)) {
            return null;
        }
        $raw = $membership_row['caps'] ?? null;
        if ($raw === null || $raw === '') {
            return null;
        }
        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            return null;
        }
        $out = [];
        foreach (hw_social_community_cap_keys() as $key) {
            if (array_key_exists($key, $decoded)) {
                $out[$key] = !empty($decoded[$key]);
            }
        }
        return $out;
    }
}

if (!function_exists('hw_social_community_permissions_for_user')) {
    /**
     * @return array<string, bool>
     */
    function hw_social_community_permissions_for_user($community_id, $user_id) {
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        $empty = hw_social_community_member_caps();
        if ($community_id <= 0 || $user_id <= 0) {
            return $empty;
        }
        if (user_can($user_id, 'manage_options')) {
            return hw_social_community_owner_caps();
        }
        $community = hw_social_community_get($community_id);
        if (!$community) {
            return $empty;
        }
        $m = hw_social_membership_get($community_id, $user_id);
        if (!$m || ($m['status'] ?? '') !== 'active') {
            return $empty;
        }
        $role = (string) ($m['role'] ?? 'member');
        if ($role === 'owner' || (int) ($community['owner_id'] ?? 0) === $user_id) {
            return hw_social_community_owner_caps();
        }
        if ($role !== 'moderator') {
            return $empty;
        }
        $caps = hw_social_community_moderator_caps_resolved($community);
        $override = hw_social_membership_caps_decoded($m);
        if (is_array($override)) {
            foreach ($override as $key => $val) {
                if ($key === 'transfer_ownership') {
                    continue;
                }
                $caps[$key] = !empty($val);
            }
        }
        $caps['transfer_ownership'] = false;
        return $caps;
    }
}

if (!function_exists('hw_social_community_role_rank')) {
    /**
     * Higher number = higher authority. owner (3) > moderator (2) > member (1).
     */
    function hw_social_community_role_rank($role) {
        switch (sanitize_key((string) $role)) {
            case 'owner':
                return 3;
            case 'moderator':
                return 2;
            case 'member':
                return 1;
            default:
                return 0;
        }
    }
}

if (!function_exists('hw_social_community_effective_role')) {
    /**
     * Membership role for moderation hierarchy. Site admins act as owner-rank.
     *
     * @return string owner|moderator|member|''
     */
    function hw_social_community_effective_role($community_id, $user_id) {
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        if ($community_id <= 0 || $user_id <= 0) {
            return '';
        }
        if (user_can($user_id, 'manage_options')) {
            return 'owner';
        }
        $community = hw_social_community_get($community_id);
        if ($community && (int) ($community['owner_id'] ?? 0) === $user_id) {
            return 'owner';
        }
        $m = hw_social_membership_get($community_id, $user_id);
        if (!$m || ($m['status'] ?? '') !== 'active') {
            return '';
        }
        $role = sanitize_key((string) ($m['role'] ?? 'member'));
        return in_array($role, ['owner', 'moderator', 'member'], true) ? $role : 'member';
    }
}

if (!function_exists('hw_social_community_can_act_on_member')) {
    /**
     * True when actor outranks target (never self). Used for kick/ban and role edits.
     */
    function hw_social_community_can_act_on_member($community_id, $actor_id, $target_user_id) {
        $actor_id = absint($actor_id);
        $target_user_id = absint($target_user_id);
        if ($actor_id <= 0 || $target_user_id <= 0 || $actor_id === $target_user_id) {
            return false;
        }
        $actor_rank = hw_social_community_role_rank(hw_social_community_effective_role($community_id, $actor_id));
        $target_rank = hw_social_community_role_rank(hw_social_community_effective_role($community_id, $target_user_id));
        return $actor_rank > $target_rank;
    }
}

if (!function_exists('hw_social_community_membership_muted_until')) {
    /**
     * Active mute end time as MySQL datetime, or null if not muted.
     *
     * @param array<string,mixed> $membership
     * @return string|null
     */
    function hw_social_community_membership_muted_until(array $membership) {
        $raw = trim((string) ($membership['muted_until'] ?? ''));
        if ($raw === '' || $raw === '0000-00-00 00:00:00') {
            return null;
        }
        $until_ts = strtotime($raw);
        $now_ts = strtotime(current_time('mysql'));
        if (!$until_ts || !$now_ts || $until_ts <= $now_ts) {
            return null;
        }
        return $raw;
    }
}

if (!function_exists('hw_social_community_is_muted')) {
    function hw_social_community_is_muted($community_id, $user_id) {
        $m = hw_social_membership_get($community_id, $user_id);
        if (!$m || ($m['status'] ?? '') !== 'active') {
            return false;
        }
        return hw_social_community_membership_muted_until($m) !== null;
    }
}

if (!function_exists('hw_social_community_assert_can_speak')) {
    /**
     * Members may post/comment unless timed out.
     *
     * @return true|WP_Error
     */
    function hw_social_community_assert_can_speak($community_id, $user_id) {
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        if ($community_id <= 0 || $user_id <= 0) {
            return true;
        }
        $m = hw_social_membership_get($community_id, $user_id);
        if (!$m || ($m['status'] ?? '') !== 'active') {
            return new WP_Error('member', 'Join the community to post there.');
        }
        $until = hw_social_community_membership_muted_until($m);
        if ($until) {
            return new WP_Error(
                'muted',
                sprintf('You are timed out in this community until %s.', $until)
            );
        }
        return true;
    }
}

if (!function_exists('hw_social_community_user_can')) {
    function hw_social_community_user_can($community_id, $user_id, $cap) {
        $cap = sanitize_key((string) $cap);
        if ($cap === '' || !in_array($cap, hw_social_community_cap_keys(), true)) {
            return false;
        }
        $perms = hw_social_community_permissions_for_user($community_id, $user_id);
        return !empty($perms[$cap]);
    }
}

if (!function_exists('hw_social_community_update')) {
    /**
     * @param array{name?:string,description?:string,category_key?:string,rules?:array<int,string>,cover_id?:int,icon_id?:int} $args
     * @return true|WP_Error
     */
    function hw_social_community_update($community_id, $user_id, array $args) {
        global $wpdb;
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        if (!hw_social_community_user_can($community_id, $user_id, 'edit_settings')) {
            return new WP_Error('forbidden', 'Not allowed to edit settings.');
        }
        $c = hw_social_community_get($community_id);
        if (!$c) {
            return new WP_Error('missing', 'Community not found.');
        }
        $settings = hw_social_community_settings_array($c);
        $update = ['updated_at' => current_time('mysql')];
        $formats = ['%s'];
        if (array_key_exists('name', $args)) {
            $name = sanitize_text_field((string) $args['name']);
            if ($name === '' || mb_strlen($name) < 3) {
                return new WP_Error('name', 'Name must be at least 3 characters.');
            }
            $update['name'] = $name;
            $formats[] = '%s';
        }
        if (array_key_exists('description', $args)) {
            $update['description'] = sanitize_textarea_field((string) $args['description']);
            $formats[] = '%s';
        }
        if (array_key_exists('category_key', $args)) {
            $update['category_key'] = sanitize_key((string) $args['category_key']) ?: 'writing';
            $formats[] = '%s';
        }
        if (array_key_exists('cover_id', $args)) {
            $update['cover_id'] = absint($args['cover_id']);
            $formats[] = '%d';
        }
        if (array_key_exists('icon_id', $args)) {
            $update['icon_id'] = absint($args['icon_id']);
            $formats[] = '%d';
        }
        if (array_key_exists('rules', $args) && is_array($args['rules'])) {
            $rules = [];
            foreach ($args['rules'] as $rule) {
                $rule = sanitize_text_field((string) $rule);
                if ($rule !== '') {
                    $rules[] = $rule;
                }
                if (count($rules) >= 12) {
                    break;
                }
            }
            $settings['rules'] = $rules;
        }
        $update['settings'] = wp_json_encode($settings);
        $formats[] = '%s';
        $table = hw_social_v2_table('hw_communities');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update($table, $update, ['id' => $community_id], $formats, ['%d']);
        return true;
    }
}

if (!function_exists('hw_social_community_set_role')) {
    /**
     * Promote/demote between member and moderator. Owner-only via manage_roles.
     *
     * @return true|WP_Error
     */
    function hw_social_community_set_role($community_id, $actor_id, $target_user_id, $role) {
        global $wpdb;
        $community_id = absint($community_id);
        $actor_id = absint($actor_id);
        $target_user_id = absint($target_user_id);
        $role = sanitize_key((string) $role);
        if (!in_array($role, ['member', 'moderator'], true)) {
            return new WP_Error('invalid', 'Role must be member or moderator.');
        }
        if (!hw_social_community_user_can($community_id, $actor_id, 'manage_roles')) {
            return new WP_Error('forbidden', 'Not allowed to manage roles.');
        }
        if ($target_user_id <= 0 || $target_user_id === $actor_id) {
            return new WP_Error('invalid', 'You cannot change your own role.');
        }
        $c = hw_social_community_get($community_id);
        if (!$c) {
            return new WP_Error('missing', 'Community not found.');
        }
        if ((int) ($c['owner_id'] ?? 0) === $target_user_id) {
            return new WP_Error('owner', 'Cannot change the owner role here. Transfer ownership instead.');
        }
        $m = hw_social_membership_get($community_id, $target_user_id);
        if (!$m || ($m['status'] ?? '') !== 'active') {
            return new WP_Error('missing', 'Member not found.');
        }
        if (($m['role'] ?? '') === 'owner') {
            return new WP_Error('owner', 'Cannot change the owner role here.');
        }
        if (!hw_social_community_can_act_on_member($community_id, $actor_id, $target_user_id)) {
            return new WP_Error('forbidden', 'You can only change roles for members of a lower rank.');
        }
        $table = hw_social_v2_table('hw_community_memberships');
        $data = ['role' => $role];
        $formats = ['%s'];
        if ($role === 'member') {
            $data['caps'] = '';
            $formats[] = '%s';
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update($table, $data, ['id' => (int) $m['id']], $formats, ['%d']);
        return true;
    }
}

if (!function_exists('hw_social_community_set_caps')) {
    /**
     * @param array{moderator_caps?:array<string,bool>,user_id?:int,caps?:array<string,bool>|null} $args
     * @return true|WP_Error
     */
    function hw_social_community_set_caps($community_id, $actor_id, array $args) {
        global $wpdb;
        $community_id = absint($community_id);
        $actor_id = absint($actor_id);
        if (!hw_social_community_user_can($community_id, $actor_id, 'manage_roles')) {
            return new WP_Error('forbidden', 'Not allowed to manage permissions.');
        }
        $c = hw_social_community_get($community_id);
        if (!$c) {
            return new WP_Error('missing', 'Community not found.');
        }

        if (!empty($args['moderator_caps']) && is_array($args['moderator_caps'])) {
            $defaults = hw_social_community_default_moderator_caps();
            $next = [];
            foreach ($defaults as $key => $fallback) {
                if ($key === 'transfer_ownership') {
                    $next[$key] = false;
                    continue;
                }
                $next[$key] = array_key_exists($key, $args['moderator_caps'])
                    ? !empty($args['moderator_caps'][$key])
                    : $fallback;
            }
            $settings = hw_social_community_settings_array($c);
            $settings['moderator_caps'] = $next;
            $table = hw_social_v2_table('hw_communities');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update(
                $table,
                ['settings' => wp_json_encode($settings), 'updated_at' => current_time('mysql')],
                ['id' => $community_id],
                ['%s', '%s'],
                ['%d']
            );
        }

        $target_user_id = absint($args['user_id'] ?? 0);
        if ($target_user_id > 0) {
            if ($target_user_id === $actor_id) {
                return new WP_Error('invalid', 'You cannot override your own permissions here.');
            }
            if ((int) ($c['owner_id'] ?? 0) === $target_user_id) {
                return new WP_Error('owner', 'Owner permissions cannot be overridden.');
            }
            if (!hw_social_community_can_act_on_member($community_id, $actor_id, $target_user_id)) {
                return new WP_Error('forbidden', 'You can only override permissions for members of a lower rank.');
            }
            $m = hw_social_membership_get($community_id, $target_user_id);
            if (!$m || ($m['status'] ?? '') !== 'active' || ($m['role'] ?? '') !== 'moderator') {
                return new WP_Error('invalid', 'Caps can only be set on active moderators.');
            }
            $caps_payload = $args['caps'] ?? null;
            $encoded = null;
            if (is_array($caps_payload)) {
                $clean = [];
                foreach (hw_social_community_cap_keys() as $key) {
                    if ($key === 'transfer_ownership') {
                        continue;
                    }
                    if (array_key_exists($key, $caps_payload)) {
                        $clean[$key] = !empty($caps_payload[$key]);
                    }
                }
                $encoded = wp_json_encode($clean);
            }
            $memberships = hw_social_v2_table('hw_community_memberships');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update(
                $memberships,
                ['caps' => $encoded],
                ['id' => (int) $m['id']],
                ['%s'],
                ['%d']
            );
        }
        return true;
    }
}

if (!function_exists('hw_social_community_transfer')) {
    /** @return true|WP_Error */
    function hw_social_community_transfer($community_id, $actor_id, $new_owner_id) {
        global $wpdb;
        $community_id = absint($community_id);
        $actor_id = absint($actor_id);
        $new_owner_id = absint($new_owner_id);
        if (!hw_social_community_user_can($community_id, $actor_id, 'transfer_ownership')) {
            return new WP_Error('forbidden', 'Only the owner can transfer ownership.');
        }
        if ($new_owner_id <= 0 || $new_owner_id === $actor_id) {
            return new WP_Error('invalid', 'Choose a different member.');
        }
        $c = hw_social_community_get($community_id);
        if (!$c || (int) ($c['owner_id'] ?? 0) !== $actor_id) {
            return new WP_Error('forbidden', 'Only the owner can transfer ownership.');
        }
        $target = hw_social_membership_get($community_id, $new_owner_id);
        if (!$target || ($target['status'] ?? '') !== 'active') {
            return new WP_Error('missing', 'New owner must be an active member.');
        }
        $memberships = hw_social_v2_table('hw_community_memberships');
        $communities = hw_social_v2_table('hw_communities');
        $now = current_time('mysql');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update(
            $memberships,
            ['role' => 'moderator', 'caps' => null],
            ['community_id' => $community_id, 'user_id' => $actor_id],
            ['%s', '%s'],
            ['%d', '%d']
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update(
            $memberships,
            ['role' => 'owner', 'caps' => null],
            ['id' => (int) $target['id']],
            ['%s', '%s'],
            ['%d']
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update(
            $communities,
            ['owner_id' => $new_owner_id, 'updated_at' => $now],
            ['id' => $community_id],
            ['%d', '%s'],
            ['%d']
        );
        return true;
    }
}

if (!function_exists('hw_social_community_moderate_member')) {
    /**
     * @param string $mode kick|ban|timeout|untimeout
     * @param int    $duration_minutes Required for timeout (10–10080).
     * @return true|WP_Error
     */
    function hw_social_community_moderate_member($community_id, $actor_id, $target_user_id, $mode = 'kick', $duration_minutes = 0) {
        global $wpdb;
        $community_id = absint($community_id);
        $actor_id = absint($actor_id);
        $target_user_id = absint($target_user_id);
        $mode = sanitize_key((string) $mode);
        $duration_minutes = absint($duration_minutes);
        if (!in_array($mode, ['kick', 'ban', 'timeout', 'untimeout'], true)) {
            return new WP_Error('invalid', 'Invalid moderation mode.');
        }
        $needs_kick_cap = in_array($mode, ['kick', 'ban'], true);
        $cap = $needs_kick_cap ? 'kick_ban' : 'moderate_posts';
        if (!hw_social_community_user_can($community_id, $actor_id, $cap)) {
            return new WP_Error(
                'forbidden',
                $needs_kick_cap ? 'Not allowed to remove members.' : 'Not allowed to timeout members.'
            );
        }
        if ($target_user_id <= 0 || $target_user_id === $actor_id) {
            return new WP_Error('invalid', 'You cannot moderate yourself.');
        }
        $c = hw_social_community_get($community_id);
        if (!$c) {
            return new WP_Error('missing', 'Community not found.');
        }
        if ((int) ($c['owner_id'] ?? 0) === $target_user_id) {
            return new WP_Error('owner', 'Cannot moderate the owner.');
        }
        $m = hw_social_membership_get($community_id, $target_user_id);
        if (!$m) {
            return new WP_Error('missing', 'Member not found.');
        }
        if (($m['role'] ?? '') === 'owner') {
            return new WP_Error('owner', 'Cannot moderate the owner.');
        }
        // Must strictly outrank the target (owner > moderator > member).
        if (!hw_social_community_can_act_on_member($community_id, $actor_id, $target_user_id)) {
            return new WP_Error('forbidden', 'You can only moderate members of a lower rank.');
        }
        $table = hw_social_v2_table('hw_community_memberships');
        if ($mode === 'timeout') {
            if ($duration_minutes < 10 || $duration_minutes > 10080) {
                return new WP_Error('invalid', 'Choose a timeout between 10 minutes and 7 days.');
            }
            if (($m['status'] ?? '') !== 'active') {
                return new WP_Error('invalid', 'Only active members can be timed out.');
            }
            $until = date('Y-m-d H:i:s', strtotime(current_time('mysql')) + ($duration_minutes * MINUTE_IN_SECONDS));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update(
                $table,
                ['muted_until' => $until],
                ['id' => (int) $m['id']],
                ['%s'],
                ['%d']
            );
            return true;
        }
        if ($mode === 'untimeout') {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query($wpdb->prepare(
                "UPDATE %i SET muted_until = NULL WHERE id = %d",
                $table,
                (int) $m['id']
            ));
            return true;
        }
        if ($mode === 'ban') {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query($wpdb->prepare(
                "UPDATE %i SET status = 'banned', role = 'member', caps = NULL, muted_until = NULL WHERE id = %d",
                $table,
                (int) $m['id']
            ));
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->delete($table, ['id' => (int) $m['id']], ['%d']);
        }
        hw_social_community_recount_members($community_id);
        return true;
    }
}

if (!function_exists('hw_social_community_prompt_dto')) {
    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    function hw_social_community_prompt_dto(array $row) {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'community_id' => (int) ($row['community_id'] ?? 0),
            'author_id' => (int) ($row['author_id'] ?? 0),
            'author' => function_exists('hw_social_user_card')
                ? hw_social_user_card((int) ($row['author_id'] ?? 0))
                : null,
            'title' => (string) ($row['title'] ?? ''),
            'body' => (string) ($row['body'] ?? ''),
            'status' => (string) ($row['status'] ?? 'open'),
            'opens_at' => $row['opens_at'] ?? null,
            'closes_at' => $row['closes_at'] ?? null,
            'response_count' => (int) ($row['response_count'] ?? 0),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }
}

if (!function_exists('hw_social_community_event_dto')) {
    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    function hw_social_community_event_dto(array $row) {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'community_id' => (int) ($row['community_id'] ?? 0),
            'author_id' => (int) ($row['author_id'] ?? 0),
            'author' => function_exists('hw_social_user_card')
                ? hw_social_user_card((int) ($row['author_id'] ?? 0))
                : null,
            'title' => (string) ($row['title'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'location_url' => (string) ($row['location_url'] ?? ''),
            'starts_at' => (string) ($row['starts_at'] ?? ''),
            'ends_at' => $row['ends_at'] ?? null,
            'status' => (string) ($row['status'] ?? 'scheduled'),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }
}

if (!function_exists('hw_social_community_prompts_list')) {
    /** @return array<int, array<string,mixed>> */
    function hw_social_community_prompts_list($community_id, $limit = 30) {
        global $wpdb;
        $community_id = absint($community_id);
        $limit = min(50, max(1, absint($limit)));
        if ($community_id <= 0) {
            return [];
        }
        $table = hw_social_v2_table('hw_community_prompts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE community_id = %d AND status IN ('open','closed') ORDER BY FIELD(status,'open','closed'), created_at DESC LIMIT %d",
                $table,
                $community_id,
                $limit
            ),
            ARRAY_A
        );
        $out = [];
        foreach ((array) $rows as $row) {
            $out[] = hw_social_community_prompt_dto($row);
        }
        return $out;
    }
}

if (!function_exists('hw_social_community_events_list')) {
    /** @return array<int, array<string,mixed>> */
    function hw_social_community_events_list($community_id, $limit = 30) {
        global $wpdb;
        $community_id = absint($community_id);
        $limit = min(50, max(1, absint($limit)));
        if ($community_id <= 0) {
            return [];
        }
        $table = hw_social_v2_table('hw_community_events');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE community_id = %d AND status IN ('scheduled','ended','cancelled') ORDER BY FIELD(status,'scheduled','ended','cancelled'), starts_at ASC LIMIT %d",
                $table,
                $community_id,
                $limit
            ),
            ARRAY_A
        );
        $out = [];
        foreach ((array) $rows as $row) {
            $out[] = hw_social_community_event_dto($row);
        }
        return $out;
    }
}

if (!function_exists('hw_social_community_prompt_save')) {
    /**
     * @param array{id?:int,title:string,body:string,opens_at?:string,closes_at?:string,status?:string} $args
     * @return int|WP_Error prompt id
     */
    function hw_social_community_prompt_save($community_id, $user_id, array $args) {
        global $wpdb;
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        if (!hw_social_community_user_can($community_id, $user_id, 'manage_prompts')) {
            return new WP_Error('forbidden', 'Not allowed to manage prompts.');
        }
        $title = sanitize_text_field((string) ($args['title'] ?? ''));
        $body = sanitize_textarea_field((string) ($args['body'] ?? ''));
        if ($title === '' || mb_strlen($title) < 3) {
            return new WP_Error('title', 'Prompt title must be at least 3 characters.');
        }
        if ($body === '') {
            return new WP_Error('body', 'Prompt body is required.');
        }
        $status = sanitize_key((string) ($args['status'] ?? 'open'));
        if (!in_array($status, ['open', 'closed', 'archived'], true)) {
            $status = 'open';
        }
        $opens_at = !empty($args['opens_at']) ? sanitize_text_field((string) $args['opens_at']) : null;
        $closes_at = !empty($args['closes_at']) ? sanitize_text_field((string) $args['closes_at']) : null;
        $now = current_time('mysql');
        $table = hw_social_v2_table('hw_community_prompts');
        $id = absint($args['id'] ?? 0);
        if ($id > 0) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d AND community_id = %d", $table, $id, $community_id), ARRAY_A);
            if (!$existing) {
                return new WP_Error('missing', 'Prompt not found.');
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update(
                $table,
                [
                    'title' => $title,
                    'body' => $body,
                    'status' => $status,
                    'opens_at' => $opens_at,
                    'closes_at' => $closes_at,
                    'updated_at' => $now,
                ],
                ['id' => $id],
                ['%s', '%s', '%s', '%s', '%s', '%s'],
                ['%d']
            );
            return $id;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $ok = $wpdb->insert(
            $table,
            [
                'community_id' => $community_id,
                'author_id' => $user_id,
                'title' => $title,
                'body' => $body,
                'status' => $status,
                'opens_at' => $opens_at,
                'closes_at' => $closes_at,
                'response_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s']
        );
        if (!$ok) {
            return new WP_Error('db', 'Could not save prompt.');
        }
        return (int) $wpdb->insert_id;
    }
}

if (!function_exists('hw_social_community_prompt_set_status')) {
    /** @return true|WP_Error */
    function hw_social_community_prompt_set_status($community_id, $user_id, $prompt_id, $status) {
        global $wpdb;
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        $prompt_id = absint($prompt_id);
        $status = sanitize_key((string) $status);
        if (!in_array($status, ['open', 'closed', 'archived'], true)) {
            return new WP_Error('invalid', 'Invalid prompt status.');
        }
        if (!hw_social_community_user_can($community_id, $user_id, 'manage_prompts')) {
            return new WP_Error('forbidden', 'Not allowed to manage prompts.');
        }
        $table = hw_social_v2_table('hw_community_prompts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row($wpdb->prepare("SELECT id FROM %i WHERE id = %d AND community_id = %d", $table, $prompt_id, $community_id), ARRAY_A);
        if (!$row) {
            return new WP_Error('missing', 'Prompt not found.');
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update(
            $table,
            ['status' => $status, 'updated_at' => current_time('mysql')],
            ['id' => $prompt_id],
            ['%s', '%s'],
            ['%d']
        );
        return true;
    }
}

if (!function_exists('hw_social_community_event_save')) {
    /**
     * @param array{id?:int,title:string,description?:string,location_url?:string,starts_at:string,ends_at?:string,status?:string} $args
     * @return int|WP_Error
     */
    function hw_social_community_event_save($community_id, $user_id, array $args) {
        global $wpdb;
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        if (!hw_social_community_user_can($community_id, $user_id, 'manage_events')) {
            return new WP_Error('forbidden', 'Not allowed to manage events.');
        }
        $title = sanitize_text_field((string) ($args['title'] ?? ''));
        if ($title === '' || mb_strlen($title) < 3) {
            return new WP_Error('title', 'Event title must be at least 3 characters.');
        }
        $starts_at = sanitize_text_field((string) ($args['starts_at'] ?? ''));
        if ($starts_at === '') {
            return new WP_Error('starts_at', 'Start time is required.');
        }
        $ends_at = !empty($args['ends_at']) ? sanitize_text_field((string) $args['ends_at']) : null;
        $status = sanitize_key((string) ($args['status'] ?? 'scheduled'));
        if (!in_array($status, ['scheduled', 'cancelled', 'ended'], true)) {
            $status = 'scheduled';
        }
        $now = current_time('mysql');
        $table = hw_social_v2_table('hw_community_events');
        $id = absint($args['id'] ?? 0);
        $payload = [
            'title' => $title,
            'description' => sanitize_textarea_field((string) ($args['description'] ?? '')),
            'location_url' => esc_url_raw((string) ($args['location_url'] ?? '')),
            'starts_at' => $starts_at,
            'ends_at' => $ends_at,
            'status' => $status,
            'updated_at' => $now,
        ];
        if ($id > 0) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d AND community_id = %d", $table, $id, $community_id), ARRAY_A);
            if (!$existing) {
                return new WP_Error('missing', 'Event not found.');
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update($table, $payload, ['id' => $id], ['%s', '%s', '%s', '%s', '%s', '%s', '%s'], ['%d']);
            return $id;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $ok = $wpdb->insert(
            $table,
            [
                'community_id' => $community_id,
                'author_id' => $user_id,
                'title' => $payload['title'],
                'description' => $payload['description'],
                'location_url' => $payload['location_url'],
                'starts_at' => $payload['starts_at'],
                'ends_at' => $payload['ends_at'],
                'status' => $payload['status'],
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );
        if (!$ok) {
            return new WP_Error('db', 'Could not save event.');
        }
        return (int) $wpdb->insert_id;
    }
}

if (!function_exists('hw_social_community_event_set_status')) {
    /** @return true|WP_Error */
    function hw_social_community_event_set_status($community_id, $user_id, $event_id, $status) {
        global $wpdb;
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        $event_id = absint($event_id);
        $status = sanitize_key((string) $status);
        if (!in_array($status, ['scheduled', 'cancelled', 'ended'], true)) {
            return new WP_Error('invalid', 'Invalid event status.');
        }
        if (!hw_social_community_user_can($community_id, $user_id, 'manage_events')) {
            return new WP_Error('forbidden', 'Not allowed to manage events.');
        }
        $table = hw_social_v2_table('hw_community_events');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row($wpdb->prepare("SELECT id FROM %i WHERE id = %d AND community_id = %d", $table, $event_id, $community_id), ARRAY_A);
        if (!$row) {
            return new WP_Error('missing', 'Event not found.');
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update(
            $table,
            ['status' => $status, 'updated_at' => current_time('mysql')],
            ['id' => $event_id],
            ['%s', '%s'],
            ['%d']
        );
        return true;
    }
}

if (!function_exists('hw_social_community_prompt_respond')) {
    /**
     * Member response → community post linked to prompt.
     *
     * @return int|WP_Error post id
     */
    function hw_social_community_prompt_respond($community_id, $user_id, $prompt_id, $body) {
        global $wpdb;
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        $prompt_id = absint($prompt_id);
        $m = hw_social_membership_get($community_id, $user_id);
        if (!$m || ($m['status'] ?? '') !== 'active') {
            return new WP_Error('forbidden', 'Join the community to respond.');
        }
        $table = hw_social_v2_table('hw_community_prompts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $prompt = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM %i WHERE id = %d AND community_id = %d LIMIT 1", $table, $prompt_id, $community_id),
            ARRAY_A
        );
        if (!$prompt || ($prompt['status'] ?? '') !== 'open') {
            return new WP_Error('closed', 'This prompt is not open for responses.');
        }
        if (!function_exists('hw_social_post_create')) {
            return new WP_Error('unavailable', 'Posts unavailable.');
        }
        $post_id = hw_social_post_create($user_id, [
            'body' => $body,
            'post_type' => 'prompt_response',
            'audience' => 'community',
            'community_id' => $community_id,
            'media' => [
                'prompt_id' => $prompt_id,
                'prompt_title' => (string) ($prompt['title'] ?? ''),
            ],
        ]);
        if (is_wp_error($post_id)) {
            return $post_id;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET response_count = response_count + 1, updated_at = %s WHERE id = %d",
                $table,
                current_time('mysql'),
                $prompt_id
            )
        );
        return (int) $post_id;
    }
}
