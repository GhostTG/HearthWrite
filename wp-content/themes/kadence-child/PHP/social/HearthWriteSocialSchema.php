<?php
/**
 * Social v2 schema — tables, install, starter community catalog, seeding, and migration.
 * Loaded by HearthWriteSocialCore.php. @see docs/social-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

define('HW_SOCIAL_V2_DB_VERSION', '1.3.0');

if (!function_exists('hw_social_v2_table')) {
    /**
     * @param mixed $suffix
     * @return mixed
     */
    function hw_social_v2_table($suffix) {
        global $wpdb;
        return $wpdb->prefix . $suffix;
    }
}

if (!function_exists('hw_social_v2_install')) {
    /**
     * @return void
     */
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
            KEY status_created (status, created_at),
            KEY idx_status_audience_created (status, audience, created_at),
            KEY idx_community_status_created (community_id, status, created_at),
            KEY idx_author_status_created (author_id, status, created_at)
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
            KEY parent_id (parent_id),
            KEY idx_author_status_post (author_id, status, post_id),
            KEY idx_post_status_created (post_id, status, created_at)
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
        $col = $wpdb->get_results($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $topics, 'community_id'));
        if (empty($col)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
            $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD COLUMN community_id bigint(20) unsigned NOT NULL DEFAULT 0 AFTER scope_id, ADD KEY community_id (community_id)', $topics));
        }

        update_option('hw_social_v2_db_v', HW_SOCIAL_V2_DB_VERSION, false);
        hw_social_v2_seed_starter_communities();
        hw_social_v2_migrate_genre_communities();
    }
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
    /**
     * @return void
     */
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
    /**
     * Idempotent: map legacy genre memberships into first-class communities.
     * @return void
     */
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
        $rows = $wpdb->get_results($wpdb->prepare('SELECT id, settings FROM %i', $communities), ARRAY_A);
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
