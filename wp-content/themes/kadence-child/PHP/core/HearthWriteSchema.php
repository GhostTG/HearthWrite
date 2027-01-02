<?php
/**
 * Schema generation gate and the installer registry.
 * Loaded by HearthWriteCoreSystems.php ahead of any module that owns a table.
 *
 * Before this, 58 tables were installed by 19 functions, each hooked to `init`
 * on every request and each guarded by its own version option. Steady state was
 * cheap, but a deploy that bumped one of those constants was not: the next
 * requests -- plural, concurrently, under whatever traffic the site had -- each
 * entered `dbDelta()`, which issues a DESCRIBE per table and then ALTERs. There
 * was no lock, no ordering, and no way to see what a deploy would do to the
 * schema before it did it.
 *
 * So schema work moves behind one integer. `HW_SCHEMA_VERSION` is what the code
 * expects; the `hw_schema_version` option is what the database has. When they
 * agree -- the normal case -- a request does one cached option read and no
 * schema work at all. When they disagree, exactly one caller runs the pending
 * migrations under the build lock.
 *
 * The per-module version options are kept. They are the fine-grained record of
 * what each installer has done, and throwing them away would mean rewriting 58
 * table definitions with no way to verify the result against what is live.
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   SCHEMA GENERATION
============================================================ */

if (!defined('HW_SCHEMA_VERSION')) {
    /**
     * The schema generation this code expects.
     *
     * Bump this, and add a matching file under infra/migrations/, whenever a
     * table or index changes. The `schema_manifest` drift rule fails the build
     * if a module's own version constant moves without that happening.
     */
    define('HW_SCHEMA_VERSION', 29);
}

if (!defined('HW_SCHEMA_LOCK_NAME')) {
    define('HW_SCHEMA_LOCK_NAME', 'schema_migrate');
}

if (!function_exists('hw_schema_applied_version')) {
    /**
     * @return int 0 on a database that has never been migrated.
     */
    function hw_schema_applied_version() {
        return (int) get_option('hw_schema_version', 0);
    }
}

if (!function_exists('hw_schema_set_applied_version')) {
    /**
     * @param int $version
     */
    function hw_schema_set_applied_version($version) {
        // autoload=true: read on every request at init:1 via hw_schema_bootstrap().
        update_option('hw_schema_version', (int) $version, true);
        if (function_exists('wp_set_option_autoload')) {
            wp_set_option_autoload('hw_schema_version', true);
        }
    }
}

if (!function_exists('hw_schema_is_current')) {
    /**
     * @return bool
     */
    function hw_schema_is_current() {
        return hw_schema_applied_version() >= (int) HW_SCHEMA_VERSION;
    }
}

/* ============================================================
   FAST TABLE EXISTENCE & AUTOLOADED BOOT FLAGS
============================================================ */

if (!function_exists('hw_schema_known_tables')) {
    /**
     * Non-lazy HearthWrite table suffixes guaranteed to exist once
     * hw_schema_is_current() is true. Lazy-module tables are intentionally
     * excluded so they still verify once per request via SHOW TABLES LIKE.
     *
     * @return array<string,bool>
     */
    function hw_schema_known_tables() {
        static $tables = null;
        if ($tables !== null) {
            return $tables;
        }
        $tables = array_fill_keys([
            'hw_story_reviews',
            'hw_ledger_entries',
            'hw_subscriptions',
            'hw_chapter_entitlements',
            'hw_payment_events',
            'hw_hearthcoin_escrows',
            'hw_ad_slots',
            'hw_ad_bids',
            'hw_ad_sponsor_pools',
            'hw_ad_impressions',
            'hw_artist_listings',
            'hw_artist_purchases',
            'hw_cosmetics_catalog',
            'hw_fraud_signals',
            'hw_cosmetic_items',
            'hw_cosmetic_inventory',
            'hw_cosmetic_equipped',
            'hw_cosmetic_showcase',
            'hw_cosmetic_earn_rules',
            'hw_user_follows',
            'hw_user_friend_requests',
            'hw_user_friendships',
            'hw_user_blocks',
            'hw_dm_conversations',
            'hw_dm_messages',
            'hw_dm_read_state',
            'hw_callings',
            'hw_calling_claims',
            'hw_calling_disputes',
            'hw_user_badges',
            'hw_progression_log',
            'hw_progression_totals',
            'hw_streaks',
            'hw_streak_freeze_purchases',
            'hw_lds_studies',
            'hw_lds_attempts',
            'hw_lds_evidence',
            'hw_activity_outputs',
            'hw_reader_interactions',
            'hw_review_votes',
            'hw_chapter_likes',
            'hw_reader_lists',
            'hw_reader_list_items',
            'hw_tracking_marks',
            'hw_tracking_state',
            'hw_tracking_sessions',
            'hw_tracking_events',
            'hw_tracking_reader_origins',
            'hw_reader_geo_signals',
            'hw_reader_device_signals',
            'hw_reader_source_signals',
            'hw_reviewer_profiles',
            'hw_chapter_comments',
            'hw_chapter_comment_votes',
            'hw_chapter_emoji_reactions',
            'hw_chapter_poll_votes',
            'hw_story_comment_mutes',
            'hw_prompt_submissions',
            'hw_prompt_votes',
            'hw_prompt_event_log',
            'hw_prompt_reports',
            'hw_notifications',
            'hw_account_audit',
            'hw_community_topics',
            'hw_community_replies',
            'hw_community_votes',
            'hw_community_reactions',
            'hw_community_reputation',
            'hw_community_reports',
            'hw_community_members',
            'hw_trust_reports',
            'hw_art_submissions',
            'hw_story_art_tab',
            'hw_moderation_queue',
            'hw_moderation_audit',
            'hw_moderation_appeals',
            'hw_story_recommendations',
            'hw_author_memberships',
            'hw_affiliate_links',
            'hw_affiliate_commissions',
            'hw_chapter_ad_impressions',
            'hw_ad_revenue_periods',
            'hw_arc_products',
            'hw_arc_purchases',
            'hw_beta_preview_links',
            'hw_beta_notes',
            'hw_author_webhooks',
            'hw_series',
            'hw_series_items',
            'hw_story_collaborators',
            'hw_chapter_dropoff_buckets',
            'hw_tracking_session_attribution',
            'hw_author_shoutouts',
            'hw_beta_circles',
            'hw_beta_circle_members',
            'hw_story_arc_recaps',
            'hw_reader_list_follows',
            'hw_community_reading_clubs',
            'hw_community_club_checkpoints',
            'hw_community_sprints',
            'hw_community_sprint_entries',
        ], true);
        return $tables;
    }
}

if (!function_exists('hw_table_exists')) {
    /**
     * Request-memoized check for whether a database table exists.
     * Short-circuits to true for known non-lazy `hw_*` tables when
     * hw_schema_is_current() is true; pass $reset = true to clear the cache.
     *
     * @param string $table Full table name (including $wpdb->prefix), or '' with $reset=true.
     * @param bool   $fresh Bypass cache when true (or reset cache when $table === '').
     * @return bool
     */
    function hw_table_exists(string $table, bool $fresh = false): bool {
        global $wpdb;
        static $cache = [];

        if ($fresh && $table === '') {
            $cache = [];
            return true;
        }
        if ($table === '') {
            return false;
        }
        if (!$fresh && array_key_exists($table, $cache)) {
            return $cache[$table];
        }

        if (!$fresh && function_exists('hw_schema_is_current') && hw_schema_is_current()) {
            $prefix = isset($wpdb->prefix) ? (string) $wpdb->prefix : 'wp_';
            if (strpos($table, $prefix . 'hw_') === 0) {
                $suffix = substr($table, strlen($prefix));
                $known = hw_schema_known_tables();
                if (isset($known[$suffix])) {
                    $cache[$table] = true;
                    return true;
                }
            }
        }

        $exists = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        $cache[$table] = $exists;
        return $exists;
    }
}

if (!function_exists('hw_boot_flags_all')) {
    /**
     * Consolidated autoloaded map of one-time init/seed version flags so
     * steady-state init does not issue dozens of individual wp_options queries.
     *
     * @return array<string,mixed>
     */
    function hw_boot_flags_all() {
        $flags = get_option('hw_boot_flags', null);
        return is_array($flags) ? $flags : [];
    }
}

if (!function_exists('hw_boot_flag_get')) {
    /**
     * Read a one-time init flag from the autoloaded `hw_boot_flags` option,
     * falling back once to a legacy non-autoloaded option and promoting it
     * into `hw_boot_flags` when present.
     *
     * @param string $key
     * @param string $legacy_option
     * @param mixed  $default
     * @return mixed
     */
    function hw_boot_flag_get($key, $legacy_option = '', $default = null) {
        $flags = hw_boot_flags_all();
        if (array_key_exists($key, $flags)) {
            return $flags[$key];
        }
        if ($legacy_option !== '') {
            $legacy = get_option($legacy_option, '__HW_UNSET__');
            if ($legacy !== '__HW_UNSET__') {
                if (!(defined('WP_INSTALLING') && WP_INSTALLING)) {
                    $flags[$key] = $legacy;
                    update_option('hw_boot_flags', $flags, true);
                }
                return $legacy;
            }
        }
        return $default;
    }
}

if (!function_exists('hw_boot_flag_set')) {
    /**
     * Store a one-time init flag in the consolidated autoloaded `hw_boot_flags` option,
     * and optionally mirror it to a legacy option with autoload=true.
     *
     * @param string $key
     * @param mixed  $value
     * @param string $legacy_option
     * @return void
     */
    function hw_boot_flag_set($key, $value, $legacy_option = '') {
        if ($legacy_option !== '') {
            update_option($legacy_option, $value, true);
        }
        $flags = hw_boot_flags_all();
        if (array_key_exists($key, $flags) && $flags[$key] === $value) {
            return;
        }
        $flags[$key] = $value;
        update_option('hw_boot_flags', $flags, true);
    }
}

if (!function_exists('hw_ensure_shortcode_page')) {
    /**
     * Provision a slugged shortcode page with steady-state zero-query guard
     * on non-admin/AJAX requests once its page ID is stored in `hw_boot_flags`.
     *
     * @param string $flag_key
     * @param string $option_name
     * @param string $slug
     * @param string $title
     * @param string $shortcode_tag
     * @return void
     */
    function hw_ensure_shortcode_page($flag_key, $option_name, $slug, $title, $shortcode_tag) {
        $stored_id = (int) hw_boot_flag_get($flag_key, $option_name, 0);
        if ($stored_id > 0 && (!is_admin() || wp_doing_ajax())) {
            return;
        }
        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_status === 'publish') {
                return;
            }
        }
        $existing = get_page_by_path($slug, OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if ($existing->post_status !== 'publish') {
                wp_update_post(['ID' => $existing->ID, 'post_status' => 'publish']);
            }
            if (!has_shortcode((string) $existing->post_content, $shortcode_tag)) {
                wp_update_post(['ID' => $existing->ID, 'post_content' => '[' . $shortcode_tag . ']']);
            }
            hw_boot_flag_set($flag_key, (int) $existing->ID, $option_name);
            return;
        }
        $page_id = wp_insert_post([
            'post_title' => $title,
            'post_name' => $slug,
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[' . $shortcode_tag . ']',
        ], true);
        if (!is_wp_error($page_id) && $page_id) {
            hw_boot_flag_set($flag_key, (int) $page_id, $option_name);
        }
    }
}

/* ============================================================
   INSTALLER REGISTRY
============================================================ */

if (!function_exists('hw_schema_installers')) {
    /**
     * Every function that creates or alters a Hearthwrite table.
     *
     * Order is load-bearing and reproduces the `init` priorities these used to
     * carry: stores that others read from come first. `lazy` marks an installer
     * whose module is only loaded on certain routes, so its absence during a
     * migration run is expected rather than an error.
     *
     * The `schema_installer_coverage` drift rule fails if a function calls
     * dbDelta without appearing here, which is what keeps this list honest.
     *
     * @return array<string, array{tables:int, lazy:bool, note:string}>
     */
    function hw_schema_installers() {
        return [
            // Reviews and money first: the interaction and ledger paths read
            // from these during the same request that may install them.
            'hw_review_store_install' => ['tables' => 1, 'lazy' => false, 'note' => 'hw_story_reviews'],
            'hw_monetization_install_tables' => ['tables' => 3, 'lazy' => false, 'note' => 'ledger, subscriptions, entitlements'],
            'hw_payment_events_install' => ['tables' => 1, 'lazy' => false, 'note' => 'webhook replay store'],
            'hw_hearthcoin_install_tables' => ['tables' => 1, 'lazy' => false, 'note' => 'escrows; needs the ledger above'],
            'hw_marketplace_install_tables' => ['tables' => 8, 'lazy' => false, 'note' => 'ad slots/bids/pools/impressions, artist listings/purchases, cosmetics, fraud signals'],
            'hw_cosmetics_install' => ['tables' => 5, 'lazy' => false, 'note' => 'cosmetic items, inventory, equipped, showcase, earn rules'],
            'hw_social_graph_install' => ['tables' => 4, 'lazy' => false, 'note' => 'follows, friends, blocks'],
            'hw_messages_install' => ['tables' => 3, 'lazy' => false, 'note' => 'DM threads'],
            'hw_calling_store_install_tables' => ['tables' => 3, 'lazy' => false, 'note' => 'callings, claims, disputes'],
            'hw_social_v2_install' => ['tables' => 9, 'lazy' => true, 'note' => 'communities/posts; alters legacy topics'],
            'hw_progression_install' => ['tables' => 5, 'lazy' => false, 'note' => 'badges, log, totals, streaks, freeze purchases (v3)'],
            'hw_lds_install' => ['tables' => 3, 'lazy' => false, 'note' => 'lds studies, attempts, verified evidence'],
            'hw_studio_activities_install' => ['tables' => 1, 'lazy' => false, 'note' => 'solo studio activity private outputs'],
            'hw_install_scalable_tables' => ['tables' => 5, 'lazy' => false, 'note' => 'interactions, votes, likes, lists'],
            'hw_tracking_install_tables' => ['tables' => 8, 'lazy' => false, 'note' => 'marks, state, sessions, events, signals'],
            'hw_ratings_install_tables' => ['tables' => 1, 'lazy' => false, 'note' => 'reviewer profiles'],
            'hw_chapter_discussion_install_tables' => ['tables' => 5, 'lazy' => false, 'note' => 'comments, votes, reactions, polls, story mutes'],
            'hw_arena_install_tables' => ['tables' => 4, 'lazy' => false, 'note' => 'prompts; reindexes at v1.1'],
            'hw_notifications_install' => ['tables' => 1, 'lazy' => false, 'note' => 'notifications'],
            'hw_account_audit_install' => ['tables' => 1, 'lazy' => false, 'note' => 'account audit'],
            'hw_community_install' => ['tables' => 7, 'lazy' => false, 'note' => 'legacy boards; read by social v2'],
            'hw_profile_guestbook_install' => ['tables' => 1, 'lazy' => true, 'note' => 'profile hearth wall'],
            'hw_story_trust_ensure_reports_table' => ['tables' => 1, 'lazy' => false, 'note' => 'trust reports'],
            'hw_story_art_install' => ['tables' => 2, 'lazy' => false, 'note' => 'art submissions + public art tab'],
            'hw_moderation_install' => ['tables' => 3, 'lazy' => false, 'note' => 'operator queue + moderation audit + moderation appeals'],
            'hw_story_manager_install' => ['tables' => 3, 'lazy' => true, 'note' => 'story manager entities, notes, links'],
            'hw_story_recs_install' => ['tables' => 1, 'lazy' => false, 'note' => 'hearth recommendations and mutual author swaps'],
            'hw_author_memberships_install' => ['tables' => 1, 'lazy' => false, 'note' => 'author memberships (90/10 creator split)'],
            'hw_affiliates_install' => ['tables' => 2, 'lazy' => false, 'note' => 'self-serve affiliate links and commission ledger'],
            'hw_chapter_ad_revshare_install' => ['tables' => 2, 'lazy' => false, 'note' => '70% chapter ad impressions and monthly settlement periods'],
            'hw_arc_downloads_install' => ['tables' => 2, 'lazy' => false, 'note' => '90/10 DRM-free completed-arc EPUB products and purchases'],
            'hw_beta_preview_install_tables' => ['tables' => 2, 'lazy' => true, 'note' => 'beta reader private draft links and paragraph notes'],
            'hw_author_webhooks_install_tables' => ['tables' => 1, 'lazy' => true, 'note' => 'author Discord and custom publish webhooks'],
            'hw_series_install' => ['tables' => 2, 'lazy' => true, 'note' => 'multi-book series and ordered series items'],
            'hw_collaborators_install' => ['tables' => 1, 'lazy' => true, 'note' => 'co-author and editor story collaborators'],
            'hw_analytics_deep_install' => ['tables' => 2, 'lazy' => true, 'note' => 'chapter decile drop-off buckets and session UTM/promo attribution'],
            'hw_shoutouts_install' => ['tables' => 1, 'lazy' => true, 'note' => 'native author shout-out swaps and signed attribution counters'],
            'hw_beta_circles_install' => ['tables' => 2, 'lazy' => true, 'note' => 'persistent beta reader circles, members, and redline note columns'],
            'hw_reader_codex_install' => ['tables' => 1, 'lazy' => true, 'note' => 'story arc recaps and spoiler-gated reader codex'],
            'hw_public_shelves_install' => ['tables' => 1, 'lazy' => true, 'note' => 'public followable curated shelves and reader list follow counters'],
            'hw_early_readers_install' => ['tables' => 1, 'lazy' => true, 'note' => 'early-reader founding cohort and milestone thank-you state'],
            'hw_social_reading_clubs_install' => ['tables' => 2, 'lazy' => true, 'note' => 'dark-launched community reading clubs and spoiler-veiled checkpoints'],
            'hw_social_sprints_install' => ['tables' => 2, 'lazy' => true, 'note' => 'dark-launched community hearth writing sprints and entries'],
        ];
    }
}

if (!function_exists('hw_schema_run_installers')) {
    /**
     * Run every registered installer that is loaded, in registry order.
     *
     * Installers keep their own version guards, so this is safe to call on a
     * database that is already up to date: each one returns immediately.
     *
     * @return array{ran:list<string>, skipped:list<string>, failed:array<string,string>}
     */
    function hw_schema_run_installers() {
        $ran = [];
        $skipped = [];
        $failed = [];

        foreach (hw_schema_installers() as $fn => $spec) {
            if (!function_exists($fn)) {
                // Expected for a lazy module on a route that does not load it.
                $skipped[] = $fn;
                continue;
            }

            try {
                $fn();
                $ran[] = $fn;
            } catch (Throwable $e) {
                // One broken installer must not abandon the rest, or a single
                // bad table definition would leave the whole schema half-built.
                $failed[$fn] = $e->getMessage();
                hw_log('error', 'schema', 'Installer failed', [
                    'installer' => $fn,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if (!empty($ran) && function_exists('hw_table_exists')) {
            hw_table_exists('', true);
        }

        return ['ran' => $ran, 'skipped' => $skipped, 'failed' => $failed];
    }
}

if (!function_exists('hw_schema_run_installer_now')) {
    /**
     * Run one installer immediately, for a module loaded after `init`.
     *
     * Lazily-loaded modules cannot rely on the migration gate, because their
     * file is not parsed until a request hits their route. They call this
     * instead, which is serialized so several such requests cannot enter
     * dbDelta together.
     *
     * @param string $fn
     * @return bool True when the installer ran.
     */
    function hw_schema_run_installer_now($fn) {
        if (!is_string($fn) || !function_exists($fn) || !isset(hw_schema_installers()[$fn])) {
            return false;
        }

        $lock = hw_build_lock_acquire(HW_SCHEMA_LOCK_NAME, 2 * MINUTE_IN_SECONDS);
        if ($lock === '') {
            // Another request is doing schema work. The installer is
            // idempotent, so skipping is correct: the next request finds the
            // table already there.
            return false;
        }

        try {
            $fn();
            if (function_exists('hw_table_exists')) {
                hw_table_exists('', true);
            }
            return true;
        } catch (Throwable $e) {
            hw_log('error', 'schema', 'Lazy installer failed', [
                'installer' => $fn,
                'error' => $e->getMessage(),
            ]);
            return false;
        } finally {
            hw_build_lock_release(HW_SCHEMA_LOCK_NAME, $lock);
        }
    }
}

/* ============================================================
   MIGRATIONS
============================================================ */

if (!function_exists('hw_schema_migrations_dir')) {
    /**
     * Where numbered migration files live.
     *
     * Filterable because the theme should not hard-depend on the repo layout;
     * a deployment that relocates infra/ can point this at the new path.
     *
     * @return string
     */
    function hw_schema_migrations_dir() {
        // Anchored on this file, not get_stylesheet_directory(): the integration
        // suite loads modules without activating the child theme, so the
        // stylesheet path points at a default theme under vendor/.
        $default = dirname(__DIR__, 5) . '/infra/migrations';

        /** @param string $dir */
        return (string) apply_filters('hw_schema_migrations_dir', $default);
    }
}

if (!function_exists('hw_schema_discover_migrations')) {
    /**
     * Migrations on disk, keyed by their integer id, ascending.
     *
     * Files are named `NNNN-slug.php` and return
     * `['label' => string, 'up' => callable]`.
     *
     * @return array<int, array{id:int, file:string, label:string, up:callable}>
     */
    function hw_schema_discover_migrations() {
        $dir = hw_schema_migrations_dir();
        if ($dir === '' || !is_dir($dir)) {
            return [];
        }

        $found = [];
        foreach ((array) glob($dir . '/*.php') as $file) {
            if (!is_string($file) || !is_readable($file)) {
                continue;
            }
            if (!preg_match('/(\d{4})-[a-z0-9\-]+\.php$/i', basename($file), $m)) {
                continue;
            }

            $spec = require $file;
            if (!is_array($spec) || !isset($spec['up']) || !is_callable($spec['up'])) {
                continue;
            }

            $id = (int) $m[1];
            $found[$id] = [
                'id' => $id,
                'file' => $file,
                'label' => isset($spec['label']) ? (string) $spec['label'] : basename($file),
                'up' => $spec['up'],
            ];
        }

        ksort($found);

        return $found;
    }
}

if (!function_exists('hw_schema_pending_migrations')) {
    /**
     * Migrations with an id above the applied generation.
     *
     * @return array<int, array{id:int, file:string, label:string, up:callable}>
     */
    function hw_schema_pending_migrations() {
        $applied = hw_schema_applied_version();
        $pending = [];

        foreach (hw_schema_discover_migrations() as $id => $migration) {
            if ($id > $applied) {
                $pending[$id] = $migration;
            }
        }

        return $pending;
    }
}

if (!function_exists('hw_schema_migrate')) {
    /**
     * Apply pending migrations.
     *
     * The applied version is recorded after each migration rather than at the
     * end, so a failure half way leaves an accurate high-water mark and a
     * re-run resumes instead of repeating work.
     *
     * @param array{dry_run?:bool} $opts
     * @return array{
     *     status:string, applied_before:int, applied_after:int,
     *     expected:int, dry_run:bool, steps:list<array<string,mixed>>,
     *     message:string
     * }
     */
    function hw_schema_migrate(array $opts = []) {
        $dry_run = !empty($opts['dry_run']);
        $before = hw_schema_applied_version();
        $pending = hw_schema_pending_migrations();

        $result = [
            'status' => 'ok',
            'applied_before' => $before,
            'applied_after' => $before,
            'expected' => (int) HW_SCHEMA_VERSION,
            'dry_run' => $dry_run,
            'steps' => [],
            'message' => '',
        ];

        if ($pending === []) {
            $result['message'] = $before >= (int) HW_SCHEMA_VERSION
                ? 'schema is current'
                : sprintf('no migration file supplies version %d', (int) HW_SCHEMA_VERSION);
            if ($before < (int) HW_SCHEMA_VERSION) {
                $result['status'] = 'error';
            }
            return $result;
        }

        if ($dry_run) {
            foreach ($pending as $migration) {
                $result['steps'][] = [
                    'id' => $migration['id'],
                    'label' => $migration['label'],
                    'status' => 'would run',
                ];
            }
            $result['message'] = sprintf('%d migration(s) pending', count($pending));
            return $result;
        }

        // One migrator at a time. Without this, a deploy under traffic lets
        // several requests run the same ALTER concurrently.
        $lock = hw_build_lock_acquire(HW_SCHEMA_LOCK_NAME, 10 * MINUTE_IN_SECONDS);
        if ($lock === '') {
            $result['status'] = 'locked';
            $result['message'] = 'another migration is already running';
            return $result;
        }

        try {
            foreach ($pending as $migration) {
                $started = microtime(true);

                try {
                    $notes = call_user_func($migration['up']);
                    $result['steps'][] = [
                        'id' => $migration['id'],
                        'label' => $migration['label'],
                        'status' => 'applied',
                        'ms' => (int) round((microtime(true) - $started) * 1000),
                        'notes' => is_array($notes) ? $notes : [],
                    ];

                    hw_schema_set_applied_version($migration['id']);
                    $result['applied_after'] = $migration['id'];

                    hw_log('info', 'schema', 'Migration applied', [
                        'id' => $migration['id'],
                        'label' => $migration['label'],
                    ]);
                } catch (Throwable $e) {
                    $result['status'] = 'error';
                    $result['steps'][] = [
                        'id' => $migration['id'],
                        'label' => $migration['label'],
                        'status' => 'failed',
                        'error' => $e->getMessage(),
                    ];
                    hw_log('critical', 'schema', 'Migration failed', [
                        'id' => $migration['id'],
                        'error' => $e->getMessage(),
                    ]);
                    // Stop: a later migration may assume this one succeeded.
                    break;
                }
            }
        } finally {
            hw_build_lock_release(HW_SCHEMA_LOCK_NAME, $lock);
        }

        $result['message'] = $result['status'] === 'ok'
            ? sprintf('applied %d migration(s), now at version %d', count($result['steps']), $result['applied_after'])
            : sprintf('stopped at version %d', $result['applied_after']);

        return $result;
    }
}

/* ============================================================
   REQUEST GATE
============================================================ */

if (!function_exists('hw_schema_auto_migrate_enabled')) {
    /**
     * Whether a request may migrate when it finds the schema behind.
     *
     * On by default, because a WordPress site is often updated by copying
     * files with no deploy step to run `hw-infra.php migrate` -- and a site
     * whose tables silently do not exist is worse than one that spends a
     * second catching up once.
     *
     * Turn it off on a host that migrates as part of deployment; the schema
     * health check then reports the drift instead of fixing it.
     *
     * @return bool
     */
    function hw_schema_auto_migrate_enabled() {
        $default = defined('HW_SCHEMA_AUTO_MIGRATE') ? (bool) HW_SCHEMA_AUTO_MIGRATE : true;

        /** @param bool $enabled */
        return (bool) apply_filters('hw_schema_auto_migrate', $default);
    }
}

if (!function_exists('hw_schema_bootstrap')) {
    /**
     * The whole of the schema's cost on a normal request: one option read.
     *
     * This replaced 17 `add_action('init', <installer>)` registrations. Those
     * were individually cheap but collectively meant every request carried the
     * machinery for creating 58 tables, and a version bump turned that
     * machinery on for every concurrent request at once.
     */
    function hw_schema_bootstrap() {
        if (hw_schema_is_current()) {
            return;
        }

        if (!hw_schema_auto_migrate_enabled()) {
            hw_log('warning', 'schema', 'Schema is behind and auto-migrate is off', [
                'applied' => hw_schema_applied_version(),
                'expected' => (int) HW_SCHEMA_VERSION,
            ]);
            return;
        }

        hw_schema_migrate();
    }
}
add_action('init', 'hw_schema_bootstrap', 1);
