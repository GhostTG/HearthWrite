<?php
/**
 * Architecture drift: duplicate symbols, shortcodes, path-case, WPCode overlap (when WP loads).
 */
function hw_infra_run_drift(HwInfra_Report $report, array $opts = []): HwInfra_Report {
    $theme = HwInfra_Bootstrap::themeDir();
    $php_dir = $theme . DIRECTORY_SEPARATOR . 'PHP';

    $functions = [];
    $classes = [];
    $shortcodes = [];
    $path_case_hits = [];

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($php_dir));
    foreach ($iterator as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
            continue;
        }
        $path = $file->getPathname();
        $rel = str_replace($theme . DIRECTORY_SEPARATOR, '', $path);
        $src = (string) file_get_contents($path);
        // Strip inline <script> so nested JS helpers (post/paint/loop) are not counted as PHP symbols.
        $src_php = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $src);

        if (preg_match_all('/function\s+([a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*)\s*\(/', $src_php, $m)) {
            foreach ($m[1] as $name) {
                $functions[$name][] = $rel;
            }
        }
        if (preg_match_all('/class\s+([a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*)\b/', $src_php, $m)) {
            foreach ($m[1] as $name) {
                $classes[$name][] = $rel;
            }
        }
        if (preg_match_all('/add_shortcode\s*\(\s*[\'"]([^\'"]+)[\'"]/', $src_php, $m)) {
            foreach ($m[1] as $tag) {
                $shortcodes[$tag][] = $rel;
            }
        }
        if (preg_match('/DIRECTORY_SEPARATOR\s*\.\s*[\'"]css[\'"]|DIRECTORY_SEPARATOR\s*\.\s*[\'"]js[\'"]|[\'"]\/css\/|[\'"]\/js\//', $src_php)) {
            $path_case_hits[] = $rel;
        }
        // Ignore resolved uppercase-first asset helpers that only mention lowercase as fallback docs.
    }

    $dup_fns = 0;
    foreach ($functions as $name => $files) {
        $uniq = array_values(array_unique($files));
        // Ignore intentional duplicates between .php and .wpcode-snippet.php copies of the same module.
        $non_snippet = array_values(array_filter($uniq, static fn($f) => !str_contains($f, '.wpcode-snippet.')));
        if (count($non_snippet) > 1) {
            $dup_fns++;
            $report->addFinding(
                HwInfra_Status::WARNING,
                'ARCHITECTURE DRIFT DETECTED',
                "function {$name} in: " . implode(', ', $non_snippet)
            );
        }
    }
    $report->addCheck('duplicate_functions', $dup_fns > 0 ? HwInfra_Status::WARNING : HwInfra_Status::PASS, "{$dup_fns} multi-file symbols");

    $dup_sc = 0;
    foreach ($shortcodes as $tag => $files) {
        $uniq = array_values(array_unique(array_filter($files, static fn($f) => !str_contains($f, '.wpcode-snippet.'))));
        if (count($uniq) > 1) {
            $dup_sc++;
            $report->addFinding(HwInfra_Status::WARNING, 'Duplicate shortcode registration', "{$tag}: " . implode(', ', $uniq));
        }
    }
    $report->addCheck('duplicate_shortcodes', $dup_sc > 0 ? HwInfra_Status::WARNING : HwInfra_Status::PASS, "{$dup_sc} tags");

    $case_count = count(array_unique($path_case_hits));
    $report->addCheck(
        'path_case',
        $case_count > 0 ? HwInfra_Status::WARNING : HwInfra_Status::PASS,
        $case_count > 0 ? 'lowercase css/js path literals remain in: ' . implode(', ', array_slice(array_unique($path_case_hits), 0, 5)) : 'no lowercase css/js literals in theme PHP'
    );

    hw_infra_drift_discovery_ingest_coverage($report, $php_dir);
    hw_infra_drift_ajax_registry_coverage($report, $php_dir);
    hw_infra_drift_wpcode_snapshots($report, $php_dir);
    hw_infra_drift_module_size($report, $php_dir);
    hw_infra_drift_interaction_cpt($report, $php_dir);

    // WPCode overlap (optional)
    if (!HwInfra_Bootstrap::loadWordPress()) {
        $report->addCheck('wpcode_overlap', HwInfra_Status::SKIP, 'requires WordPress');
        $report->addCheck('reader_store_coverage', HwInfra_Status::SKIP, 'requires WordPress');
        return $report;
    }

    $markers = [
        'hw_table_name' => 'core/HearthWriteCoreSystems.php',
        'hw_icon' => 'core/HearthWriteIconsPack.php',
        'hw_story_hero_shortcode' => 'story-reader/HearthWriteStoryHeroShortcode.php',
        'hw_ajax_track_chapter_open' => 'story-reader/HearthWriteTracking1.php',
        'hw_calculate_story_metrics' => 'discovery/HearthWriteMetricsEngine.php',
    ];
    $posts = get_posts([
        'post_type' => 'wpcode',
        'post_status' => ['publish', 'draft'],
        'posts_per_page' => 200,
        'orderby' => 'ID',
        'order' => 'ASC',
    ]);
    if (!is_array($posts) || !$posts) {
        $report->addCheck('wpcode_overlap', HwInfra_Status::PASS, 'no wpcode posts found (or CPT absent)');
    } else {
        $overlaps_active = 0;
        $overlaps_draft = 0;
        foreach ($posts as $p) {
            $active = ($p->post_status === 'publish');
            $content = (string) $p->post_content;
            // Thin require_once of theme path is OK.
            $is_thin_require = (bool) preg_match('/require(_once)?\s*\(?\s*[\'"].*kadence-child.*PHP/i', $content)
                && !preg_match('/function\s+hw_table_name\s*\(/', $content)
                && !preg_match('/function\s+hw_icon\s*\(/', $content);
            if ($is_thin_require) {
                continue;
            }
            foreach ($markers as $symbol => $theme_file) {
                if (preg_match('/function\s+' . preg_quote($symbol, '/') . '\s*\(/', $content)) {
                    if ($active) {
                        $overlaps_active++;
                    } else {
                        $overlaps_draft++;
                    }
                    $sev = $active ? HwInfra_Status::FAIL : HwInfra_Status::WARNING;
                    $report->addFinding(
                        $sev,
                        'ARCHITECTURE DRIFT DETECTED',
                        "Feature/symbol {$symbol}: WPCode #{$p->ID} ({$p->post_title}, {$p->post_status}) AND theme PHP/{$theme_file}. Action: Review source of truth. NO AUTOMATIC MODIFICATION PERFORMED."
                    );
                }
            }
        }
        if ($overlaps_active > 0) {
            $report->addCheck('wpcode_overlap', HwInfra_Status::FAIL, "{$overlaps_active} active pasted duplicate(s)");
        } elseif ($overlaps_draft > 0) {
            $report->addCheck('wpcode_overlap', HwInfra_Status::WARNING, "{$overlaps_draft} draft pasted duplicate(s) — deactivate/delete when ready");
        } else {
            $report->addCheck('wpcode_overlap', HwInfra_Status::PASS, 'no pasted duplicates detected');
        }
    }

    $flag = defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP') && KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP;
    $report->addCheck(
        'child_loader_flag',
        $flag ? HwInfra_Status::PASS : HwInfra_Status::WARNING,
        $flag ? 'KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP=true' : 'flag false — prefer true after WPCode deactivation (see docs/backend-platform.md)'
    );

    hw_infra_drift_reader_store_coverage($report);
    hw_infra_drift_schema_installer_coverage($report, $php_dir);

    return $report;
}

/**
 * Enumerate every runtime PHP file recursively under kadence-child/PHP/.
 *
 * @param string $php_dir
 * @return list<string>
 */
function hw_infra_drift_php_files(string $php_dir): array {
    $files = [];
    if (!is_dir($php_dir)) {
        return $files;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($php_dir));
    foreach ($iterator as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
            continue;
        }
        $path = $file->getPathname();
        if (str_contains(basename($path), '.wpcode-snippet.')) {
            continue;
        }
        $files[] = $path;
    }
    sort($files);
    return $files;
}

/**
 * The story_interaction CPT stays retired.
 *
 * Phase 2.2 moved every interaction type except chapter_progress off the CPT.
 * The reads that remain are deliberate — legacy dedupe, the review store's
 * fallback, the identity-merge tail — and they are allowlisted by the function
 * that owns them rather than by file, so a module split does not silently widen
 * the allowance.
 *
 * The failure this prevents is a new query against a post type that is no
 * longer written. It would return rows for a while, because the historical
 * posts are still there, so it would look correct in dev and undercount in
 * production by however much traffic arrived after the flip.
 *
 * The allowlist is keyed on the enclosing function so the reason each read
 * survives is recorded next to it. An entry that stops matching is reported
 * too: a stale allowlist grows permission nobody asked for, which is the same
 * rot in a different place.
 */
function hw_infra_drift_interaction_cpt(HwInfra_Report $report, string $php_dir): void {
    $allowed = [
        // One-shot historical backfill, guarded by hw_scalable_storage_backfilled.
        'hw_backfill_scalable_storage_once' => 'one-shot legacy backfill',
        // Legacy cleanup passes over rows that predate the table.
        'hw_dedupe_follow_interactions' => 'legacy dedupe',
        'hw_dedupe_legacy_interaction_posts' => 'legacy dedupe',
        // Union of store rows and not-yet-migrated CPT reviews.
        'hw_review_all_handles' => 'review read-only hold',
        'hw_review_handles_for_user' => 'review read-only hold',
        // Documented dual-model tail; drops when the CPT is archived.
        'hw_merge_reader_identity' => 'identity merge tail',
        'hw_find_interaction' => 'legacy handle resolution',
        // Gated per type by hw_interactions_cpt_writes_enabled().
        'hw_create_interaction' => 'write, flag-gated per type',
        // chapter_progress has no table home yet, by policy.
        'hw_hero_user_chapters_read_for_story' => 'chapter_progress is still CPT-only',
    ];

    $offenders = [];
    $used = [];

    foreach (hw_infra_drift_php_files($php_dir) as $path) {
        $lines = preg_split('/\r\n|\n|\r/', (string) file_get_contents($path)) ?: [];
        $function = '';

        foreach ($lines as $index => $line) {
            if (preg_match('/^\s*function\s+([a-zA-Z0-9_]+)\s*\(/', $line, $match)) {
                $function = $match[1];
            }

            // Only a post_type assignment counts. A mention in a comment, or a
            // get_post_type() guard on an ID that already exists, is not a new
            // dependency on the CPT being written.
            if (!preg_match("/'post_type'\s*=>\s*'story_interaction'/", $line)) {
                continue;
            }
            if (isset($allowed[$function])) {
                $used[$function] = true;
                continue;
            }

            $offenders[] = basename($path) . ':' . ($index + 1)
                . ' in ' . ($function !== '' ? $function . '()' : '(top level)');
        }
    }

    $stale = array_keys(array_diff_key($allowed, $used));

    if ($offenders) {
        $report->addFinding(
            HwInfra_Status::FAIL,
            'New query against the retired story_interaction CPT',
            implode(', ', $offenders)
                . ' — read from hw_reader_interactions, hw_story_reviews or the'
                . ' table named by hw_interaction_type_homes() instead. If the read'
                . ' is genuinely legacy, add the function to the allowlist in'
                . ' hw_infra_drift_interaction_cpt() with a reason.'
        );
        $report->addCheck(
            'interaction_cpt_retired',
            HwInfra_Status::FAIL,
            count($offenders) . ' unallowlisted CPT query/queries: ' . implode(', ', $offenders)
        );
        return;
    }

    if ($stale) {
        // Not a FAIL: the usual cause is a legacy read that was finally
        // removed, which is progress. But the entry has to go, or it silently
        // pre-authorizes the next person to reintroduce the query.
        $report->addCheck(
            'interaction_cpt_retired',
            HwInfra_Status::WARNING,
            count($stale) . ' allowlist entry/entries no longer match a CPT query, remove them: '
                . implode(', ', $stale)
        );
        return;
    }

    $report->addCheck(
        'interaction_cpt_retired',
        HwInfra_Status::PASS,
        count($allowed) . ' allowlisted legacy read(s), no new CPT queries'
    );
}

/**
 * Modules stay small enough to read.
 *
 * The god modules did not arrive as god modules; each one grew a few hundred
 * lines at a time until nobody could tell what was in it. Phase 2.1 split the
 * five worst offenders, so this is the rule that keeps them split.
 *
 * The warning tier exists so a file announces itself on the way up rather than
 * only once it has already broken the ceiling.
 *
 * @see docs/module-split-plan-phase2.md
 */
function hw_infra_drift_module_size(HwInfra_Report $report, string $php_dir): void {
    $fail_at = 2500;
    $warn_at = 2000;

    $over = [];
    $near = [];

    foreach (hw_infra_drift_php_files($php_dir) as $path) {
        $lines = count(preg_split('/\r\n|\n/', (string) file_get_contents($path)) ?: []);
        if ($lines > $fail_at) {
            $over[basename($path)] = $lines;
        } elseif ($lines > $warn_at) {
            $near[basename($path)] = $lines;
        }
    }

    arsort($over);
    arsort($near);

    $describe = static function (array $rows): string {
        $parts = [];
        foreach ($rows as $name => $lines) {
            $parts[] = "{$name} ({$lines})";
        }
        return implode(', ', $parts);
    };

    if ($over) {
        $report->addFinding(
            HwInfra_Status::FAIL,
            'Module above the ' . $fail_at . '-line ceiling',
            $describe($over) . ' — add cut lines to docs/module-split-plan-phase2.md and split with infra/bin/hw-split-module.php'
        );
        $report->addCheck(
            'module_size',
            HwInfra_Status::FAIL,
            count($over) . " module(s) over {$fail_at} lines: " . $describe($over)
        );
        return;
    }

    if ($near) {
        $report->addCheck(
            'module_size',
            HwInfra_Status::WARNING,
            count($near) . " module(s) approaching the {$fail_at}-line ceiling: " . $describe($near)
        );
        return;
    }

    $report->addCheck('module_size', HwInfra_Status::PASS, "no module over {$warn_at} lines");
}

/**
 * No frozen WPCode snapshots inside the live module tree.
 *
 * A `*.wpcode-snippet.php` file next to the module it shadows is code that
 * looks live, is not loaded, and is skipped by lint, drift and static analysis
 * through glob conventions that each tool has to remember separately. One of
 * them was 144KB. They belong in archive/wpcode-snapshots/.
 */
function hw_infra_drift_wpcode_snapshots(HwInfra_Report $report, string $php_dir): void {
    $found = [];

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($php_dir));
    foreach ($iterator as $file) {
        if ($file->isFile() && str_contains($file->getFilename(), '.wpcode-snippet.')) {
            $found[] = $file->getFilename();
        }
    }

    if ($found) {
        $report->addFinding(
            HwInfra_Status::FAIL,
            'WPCode snapshot inside the live module tree',
            implode(', ', $found) . ' — move it to archive/wpcode-snapshots/'
        );
        $report->addCheck(
            'wpcode_snapshots',
            HwInfra_Status::FAIL,
            count($found) . ' shadow file(s) under PHP/'
        );
        return;
    }

    $report->addCheck('wpcode_snapshots', HwInfra_Status::PASS, 'no shadow snapshots under PHP/');
}

/**
 * Every table that identifies rows by a reader must be merged on login.
 *
 * Asked of the live schema rather than the source, because the failure this
 * catches is a table that exists but nobody remembered to register: the reader
 * signs up and their rows stay pointed at a guest key that will never be used
 * again. Seven tables were in exactly that state before the registry.
 *
 * Requires a database, so it runs after WordPress boots and SKIPs otherwise.
 */
function hw_infra_drift_reader_store_coverage(HwInfra_Report $report): void {
    global $wpdb;

    if (!function_exists('hw_reader_keyed_stores')) {
        $report->addCheck(
            'reader_store_coverage',
            HwInfra_Status::FAIL,
            'hw_reader_keyed_stores() is missing — identity merge has no registry'
        );
        return;
    }

    $registered = hw_reader_keyed_stores();

    $tables = (array) $wpdb->get_col($wpdb->prepare(
        'SELECT DISTINCT TABLE_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = %s AND TABLE_NAME LIKE %s',
        'reader_key',
        $wpdb->esc_like($wpdb->prefix . 'hw_') . '%'
    ));

    if (!$tables) {
        $report->addCheck('reader_store_coverage', HwInfra_Status::WARNING, 'no reader-keyed tables found');
        return;
    }

    $missing = [];
    foreach ($tables as $table) {
        $suffix = substr((string) $table, strlen($wpdb->prefix));
        if (!isset($registered[$suffix])) {
            $missing[] = $suffix;
        }
    }

    // A registered store whose table is gone is stale, not dangerous.
    $stale = [];
    foreach ($registered as $name => $store) {
        if (($store['strategy'] ?? '') !== 'via' && hw_reader_store_table($store) === '') {
            $stale[] = $name;
        }
    }

    if ($missing) {
        $report->addFinding(
            HwInfra_Status::FAIL,
            'reader_key table missing from hw_reader_keyed_stores()',
            implode(', ', $missing) . ' — these rows are stranded on the guest key after login'
        );
        $report->addCheck(
            'reader_store_coverage',
            HwInfra_Status::FAIL,
            sprintf('%d of %d reader-keyed tables unregistered', count($missing), count($tables))
        );
        return;
    }

    if ($stale) {
        $report->addFinding(
            HwInfra_Status::WARNING,
            'registered reader store has no table',
            implode(', ', $stale)
        );
    }

    $report->addCheck(
        'reader_store_coverage',
        $stale ? HwInfra_Status::WARNING : HwInfra_Status::PASS,
        sprintf('%d/%d reader-keyed tables registered for identity merge', count($tables), count($tables))
    );
}

/**
 * Default-deny for the admin-ajax surface.
 *
 * Three ways to fail:
 *   1. A wp_ajax_* action exists that hw_ajax_action_registry() does not
 *      describe, so it dispatches with no rate limit.
 *   2. A handler stopped verifying a nonce. The registry guard does not
 *      re-verify nonces, so this static rule is the only thing holding the line.
 *   3. The registry claims an action requires login while it is still
 *      registered `wp_ajax_nopriv_`, or vice versa — a registry that disagrees
 *      with reality is worse than no registry.
 *
 * This is what stops the 140-action surface from growing unprotected again.
 */
function hw_infra_drift_ajax_registry_coverage(HwInfra_Report $report, string $php_dir): void {
    $registry_module = HwInfra_AjaxInventory::registryPath($php_dir);
    if (!is_readable($registry_module)) {
        $report->addCheck(
            'ajax_registry_coverage',
            HwInfra_Status::FAIL,
            'HearthWriteAjaxRegistry.php is missing — the pre-dispatch guard is gone'
        );
        return;
    }

    $inventory = HwInfra_AjaxInventory::build($php_dir);
    if (!$inventory) {
        $report->addCheck('ajax_registry_coverage', HwInfra_Status::FAIL, 'no wp_ajax actions found — scanner broken?');
        return;
    }

    $registry = HwInfra_AjaxInventory::registryDescriptors($registry_module);

    $unregistered = [];
    $no_nonce = [];
    $auth_mismatch = [];

    foreach ($inventory as $action => $info) {
        if (!isset($registry[$action])) {
            $unregistered[] = $action . ' (' . $info['file'] . ')';
            continue;
        }
        if (!$info['nonce']) {
            $no_nonce[] = $action . ' (' . $info['handler'] . ')';
        }
        $expects_guest = ($registry[$action]['auth'] ?? 'login') === 'guest';
        if ($expects_guest !== $info['nopriv']) {
            $auth_mismatch[] = sprintf(
                '%s (registry=%s, registered=%s)',
                $action,
                $expects_guest ? 'guest' : 'login',
                $info['nopriv'] ? 'nopriv' : 'logged-in only'
            );
        }
    }

    $orphaned = array_diff(array_keys($registry), array_keys($inventory));

    if ($unregistered) {
        $report->addFinding(
            HwInfra_Status::FAIL,
            'AJAX action not in hw_ajax_action_registry()',
            implode(', ', $unregistered) . ' — dispatches with no rate limit'
        );
    }
    if ($no_nonce) {
        $report->addFinding(
            HwInfra_Status::FAIL,
            'AJAX handler does not verify a nonce',
            implode(', ', $no_nonce)
        );
    }
    if ($auth_mismatch) {
        $report->addFinding(
            HwInfra_Status::FAIL,
            'Registry auth disagrees with the wp_ajax_nopriv_ registration',
            implode(', ', $auth_mismatch)
        );
    }
    if ($orphaned) {
        $report->addFinding(
            HwInfra_Status::WARNING,
            'Registry describes an action that is no longer registered',
            implode(', ', $orphaned)
        );
    }

    // The docs table is generated; if it no longer matches the registry, the
    // catalog has drifted and someone is reading a lie.
    $doc = dirname($php_dir, 4) . DIRECTORY_SEPARATOR . 'docs' . DIRECTORY_SEPARATOR . 'ajax-endpoints.md';
    $stale_docs = false;
    if (is_readable($doc)) {
        // Compare LF-normalized: the doc is edited on Windows and by tooling,
        // so line endings say nothing about whether the table is current.
        $normalize = static fn(string $s): string => str_replace("\r\n", "\n", $s);
        $expected = $normalize(HwInfra_AjaxInventory::toMarkdown($inventory, $registry));
        $current = $normalize((string) file_get_contents($doc));
        if (strpos($current, '<!-- BEGIN ajax-coverage -->') !== false
            && strpos($current, rtrim($expected)) === false) {
            $stale_docs = true;
            $report->addFinding(
                HwInfra_Status::WARNING,
                'docs/ajax-endpoints.md coverage table is stale',
                'run: php infra/bin/hw-ajax-inventory.php --write-docs'
            );
        }
    }

    $broken = count($unregistered) + count($no_nonce) + count($auth_mismatch);
    $total = count($inventory);

    if ($broken > 0) {
        $status = HwInfra_Status::FAIL;
        $message = sprintf(
            '%d issue(s) across %d actions: %d unregistered, %d without nonce, %d auth mismatch',
            $broken,
            $total,
            count($unregistered),
            count($no_nonce),
            count($auth_mismatch)
        );
    } elseif ($orphaned || $stale_docs) {
        $status = HwInfra_Status::WARNING;
        $message = sprintf(
            '%d/%d actions covered; %d stale registry entries%s',
            $total,
            $total,
            count($orphaned),
            $stale_docs ? ', generated docs out of date' : ''
        );
    } else {
        $status = HwInfra_Status::PASS;
        $message = sprintf('%d/%d actions registered, nonce-checked, auth consistent', $total, $total);
    }

    $report->addCheck('ajax_registry_coverage', $status, $message);
}

/**
 * Every writer named in hw_discovery_ingest_writers() must still consult the
 * discovery ingest gate.
 *
 * This is what makes the writer list executable rather than documentation. The
 * registry used to be a list of prose descriptions in HearthWriteQuestBoard.php
 * that nothing verified, and the quarantine it described was enforced at one
 * writer out of fourteen.
 *
 * Static on purpose: it runs in CI without a database, alongside the
 * DiscoveryIngestTest integration test that asserts the runtime behavior.
 */
function hw_infra_drift_discovery_ingest_coverage(HwInfra_Report $report, string $php_dir): void {
    $module = $php_dir . DIRECTORY_SEPARATOR . 'discovery' . DIRECTORY_SEPARATOR . 'HearthWriteDiscoveryIngest.php';
    if (!is_readable($module)) {
        $module = $php_dir . DIRECTORY_SEPARATOR . 'HearthWriteDiscoveryIngest.php';
    }
    if (!is_readable($module)) {
        $report->addCheck(
            'discovery_ingest_coverage',
            HwInfra_Status::FAIL,
            'HearthWriteDiscoveryIngest.php is missing — the quarantine gate is gone'
        );
        return;
    }

    // Read the registry from source so this check needs no WordPress runtime.
    $registry_body = HwInfra_PhpFunctions::extract((string) file_get_contents($module))['hw_discovery_ingest_writers'] ?? '';
    if ($registry_body === ''
        || !preg_match_all("/'(hw_[a-z0-9_]+)'\s*=>\s*'([a-z0-9_]+)'/", $registry_body, $m, PREG_SET_ORDER)) {
        $report->addCheck(
            'discovery_ingest_coverage',
            HwInfra_Status::FAIL,
            'could not parse hw_discovery_ingest_writers()'
        );
        return;
    }

    $index = HwInfra_PhpFunctions::indexDirectory($php_dir);
    $missing = [];
    $undefined = [];

    foreach ($m as $entry) {
        $writer = $entry[1];
        if (!isset($index[$writer])) {
            $undefined[] = $writer;
            continue;
        }
        if (!str_contains($index[$writer]['body'], 'hw_discovery_ingest_')) {
            $missing[] = $writer . ' (' . $index[$writer]['file'] . ')';
        }
    }

    $total = count($m);

    if ($undefined) {
        $report->addFinding(
            HwInfra_Status::FAIL,
            'Discovery ingest registry names a function that does not exist',
            implode(', ', $undefined)
        );
    }
    if ($missing) {
        $report->addFinding(
            HwInfra_Status::FAIL,
            'Discovery writer no longer consults the ingest gate',
            implode(', ', $missing) . ' — quarantined readers would feed organic scores'
        );
    }

    $broken = count($undefined) + count($missing);
    $report->addCheck(
        'discovery_ingest_coverage',
        $broken > 0 ? HwInfra_Status::FAIL : HwInfra_Status::PASS,
        $broken > 0
            ? "{$broken} of {$total} registered writers do not reach the gate"
            : "{$total}/{$total} registered writers consult the gate"
    );
}


/**
 * Every dbDelta caller must be in hw_schema_installers(), and only lazy
 * modules may still hook install onto init.
 *
 * Schema work is gated by HW_SCHEMA_VERSION. An installer that is not in the
 * registry is invisible to migrate, and an init hook that still calls
 * dbDelta on every request undoes the whole point of the gate.
 */
function hw_infra_drift_schema_installer_coverage(HwInfra_Report $report, string $php_dir): void {
    if (!function_exists('hw_schema_installers')) {
        $report->addCheck('schema_installer_coverage', HwInfra_Status::FAIL, 'hw_schema_installers() missing');
        return;
    }

    $registry = array_keys(hw_schema_installers());
    $dbdelta_fns = [];
    $init_install_hooks = [];

    foreach (hw_infra_drift_php_files($php_dir) as $path) {
        $src = (string) file_get_contents($path);
        $src_php = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $src);

        if (class_exists('HwInfra_PhpFunctions')) {
            foreach (HwInfra_PhpFunctions::extract($src_php) as $fn => $body) {
                if (str_contains($body, 'dbDelta')) {
                    $dbdelta_fns[$fn] = basename($path);
                }
            }
        }

        if (preg_match_all(
            "/add_action\s*\(\s*['\"]init['\"]\s*,\s*['\"](hw_[a-zA-Z0-9_]+)['\"]/",
            $src_php,
            $hm
        )) {
            foreach ($hm[1] as $fn) {
                // Only the schema installers are forbidden on init. Page-ensure
                // helpers share the word "ensure" and must keep firing on init.
                if (in_array($fn, $registry, true)) {
                    $init_install_hooks[$fn] = basename($path);
                }
            }
        }
    }

    $unregistered = [];
    foreach ($dbdelta_fns as $fn => $file) {
        if (!in_array($fn, $registry, true)) {
            $unregistered[] = "{$fn} ({$file})";
        }
    }

    $init_offenders = [];
    foreach ($init_install_hooks as $fn => $file) {
        $init_offenders[] = "{$fn} ({$file})";
    }

    if ($unregistered) {
        $report->addFinding(
            HwInfra_Status::FAIL,
            'dbDelta caller missing from hw_schema_installers()',
            implode(', ', $unregistered)
        );
    }
    if ($init_offenders) {
        $report->addFinding(
            HwInfra_Status::FAIL,
            'Installer still hooked on init — use the schema gate',
            implode(', ', $init_offenders)
        );
    }

    $broken = count($unregistered) + count($init_offenders);
    $report->addCheck(
        'schema_installer_coverage',
        $broken > 0 ? HwInfra_Status::FAIL : HwInfra_Status::PASS,
        $broken > 0
            ? "{$broken} installer registration problem(s)"
            : count($registry) . '/' . count($registry) . ' installers registered, no init hooks'
    );

    $expected = defined('HW_SCHEMA_VERSION') ? (int) HW_SCHEMA_VERSION : 0;
    $migrations = function_exists('hw_schema_discover_migrations') ? hw_schema_discover_migrations() : [];
    $has_file = $expected > 0 && isset($migrations[$expected]);
    $report->addCheck(
        'schema_manifest',
        ($expected > 0 && $has_file) ? HwInfra_Status::PASS : HwInfra_Status::FAIL,
        ($expected > 0 && $has_file)
            ? "HW_SCHEMA_VERSION={$expected} has infra/migrations/" . sprintf('%04d', $expected) . '-*.php'
            : "HW_SCHEMA_VERSION={$expected} has no matching migration file"
    );

    $applied = function_exists('hw_schema_applied_version') ? hw_schema_applied_version() : 0;
    $report->addCheck(
        'schema_applied',
        $applied >= $expected ? HwInfra_Status::PASS : HwInfra_Status::WARNING,
        "applied {$applied}, expected {$expected}" . ($applied < $expected ? ' — run: php infra/bin/hw-infra.php migrate --apply' : '')
    );
}
