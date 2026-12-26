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
    define('HW_SCHEMA_VERSION', 18);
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
        // autoload=false: read once per migration run, never on a normal page.
        update_option('hw_schema_version', (int) $version, false);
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
            'hw_chapter_discussion_install_tables' => ['tables' => 3, 'lazy' => false, 'note' => 'comments, votes, reactions'],
            'hw_arena_install_tables' => ['tables' => 4, 'lazy' => false, 'note' => 'prompts; reindexes at v1.1'],
            'hw_notifications_install' => ['tables' => 1, 'lazy' => false, 'note' => 'notifications'],
            'hw_account_audit_install' => ['tables' => 1, 'lazy' => false, 'note' => 'account audit'],
            'hw_community_install' => ['tables' => 7, 'lazy' => false, 'note' => 'legacy boards; read by social v2'],
            'hw_profile_guestbook_install' => ['tables' => 1, 'lazy' => true, 'note' => 'profile hearth wall'],
            'hw_story_trust_ensure_reports_table' => ['tables' => 1, 'lazy' => false, 'note' => 'trust reports'],
            'hw_story_art_install' => ['tables' => 2, 'lazy' => false, 'note' => 'art submissions + public art tab'],
            'hw_moderation_install' => ['tables' => 2, 'lazy' => false, 'note' => 'operator queue + moderation audit'],
            'hw_story_manager_install' => ['tables' => 3, 'lazy' => true, 'note' => 'story manager entities, notes, links'],
            'hw_story_recs_install' => ['tables' => 1, 'lazy' => false, 'note' => 'hearth recommendations and mutual author swaps'],
            'hw_author_memberships_install' => ['tables' => 1, 'lazy' => false, 'note' => 'author memberships (90/10 creator split)'],
            'hw_affiliates_install' => ['tables' => 2, 'lazy' => false, 'note' => 'self-serve affiliate links and commission ledger'],
            'hw_chapter_ad_revshare_install' => ['tables' => 2, 'lazy' => false, 'note' => '70% chapter ad impressions and monthly settlement periods'],
            'hw_arc_downloads_install' => ['tables' => 2, 'lazy' => false, 'note' => '90/10 DRM-free completed-arc EPUB products and purchases'],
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
