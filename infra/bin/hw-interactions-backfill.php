#!/usr/bin/env php
<?php
/**
 * Migrate story_interaction CPT reviews into hw_story_reviews, and verify.
 *
 * Phase 2.2 retires the CPT for every interaction type except chapter_progress.
 * Five of those types were already fully represented in hw_reader_interactions;
 * reviews were not, because a review is a document. This copies each legacy
 * review post into the review store, then refuses to let the flag flip unless
 * the copy verifies in both directions.
 *
 * ## Why verification runs both ways
 *
 * Counting store rows and calling it done would pass with an empty store if the
 * CPT query silently returned nothing. So:
 *
 *   forward   every CPT review has a store row, field for field
 *   backward  every store row with a legacy link has its CPT review, and no
 *             store row claims a legacy post that is not a review
 *
 * A mismatch in either direction is a FAIL and the flag stays where it is.
 *
 * Nothing is deleted. The CPT is held read-only for one release; archiving it
 * is a later, separate step.
 *
 * Usage:
 *   php infra/bin/hw-interactions-backfill.php                 report only
 *   php infra/bin/hw-interactions-backfill.php --migrate       copy reviews
 *   php infra/bin/hw-interactions-backfill.php --migrate --disable-cpt-writes
 *   php infra/bin/hw-interactions-backfill.php --enable-cpt-writes   roll back
 *   php infra/bin/hw-interactions-backfill.php --verbose
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$repo = dirname(__DIR__, 2);
require $repo . '/wp-load.php';

$args = array_slice($argv ?? [], 1);
$migrate = in_array('--migrate', $args, true);
$disable = in_array('--disable-cpt-writes', $args, true);
$enable = in_array('--enable-cpt-writes', $args, true);
$verbose = in_array('--verbose', $args, true);

$report = [
    'timestamp' => gmdate('c'),
    'status' => 'pass',
    'checks' => [],
    'counts' => [],
    'findings' => [],
];

if (!function_exists('hw_review_upsert') || !function_exists('hw_interactions_cpt_types')) {
    $report['status'] = 'fail';
    $report['checks']['prereq'] = 'review store missing — enable the child loader';
    hw_backfill_finish($report, $verbose);
}

global $wpdb;

if ($enable) {
    update_option('hw_interactions_cpt_writes', '1', false);
    $report['checks']['flag'] = 'CPT writes re-enabled for all types';
    hw_backfill_finish($report, $verbose);
}

/* -------------------------------------------------------------------------
   Inventory
------------------------------------------------------------------------- */

$cpt_by_type = [];
foreach ((array) $wpdb->get_results(
    "SELECT pm.meta_value AS interaction_type, COUNT(*) AS total
     FROM {$wpdb->posts} p
     JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'interaction_type'
     WHERE p.post_type = 'story_interaction' AND p.post_status = 'publish'
     GROUP BY pm.meta_value",
    ARRAY_A
) as $row) {
    $cpt_by_type[(string) $row['interaction_type']] = (int) $row['total'];
}

$report['counts']['cpt_by_type'] = $cpt_by_type;
$report['counts']['cpt_total'] = array_sum($cpt_by_type);
$report['counts']['interactions_table'] = (int) $wpdb->get_var($wpdb->prepare(
    'SELECT COUNT(*) FROM %i',
    hw_table_name('hw_reader_interactions')
));
$report['counts']['review_store'] = hw_review_store_count();

$legacy_review_ids = hw_backfill_legacy_review_ids();
$report['counts']['cpt_reviews'] = count($legacy_review_ids);

/* -------------------------------------------------------------------------
   Migrate
------------------------------------------------------------------------- */

if ($migrate) {
    $copied = 0;
    $skipped = 0;

    foreach ($legacy_review_ids as $post_id) {
        $source = hw_review_row_from_cpt($post_id);
        if (empty($source) || (int) $source['story_id'] <= 0 || (string) $source['reader_key'] === '') {
            $report['findings'][] = "review post {$post_id}: missing story or reader key, not migrated";
            $skipped++;
            continue;
        }

        $existing = hw_review_find((int) $source['story_id'], (string) $source['reader_key']);
        if (!empty($existing)) {
            $skipped++;
            continue;
        }

        // Written straight through wpdb rather than hw_review_upsert(), because
        // upsert stamps the current user and now() — correct for a live
        // submission, wrong for a migration that must preserve authorship and
        // the original dates. The handle is the post ID the review is already
        // known by, so hw_review_votes rows and rendered markup keep resolving.
        $now = current_time('mysql', true);
        $inserted = $wpdb->insert(hw_review_store_table(), [
            'review_id' => (int) $post_id,
            'story_id' => (int) $source['story_id'],
            'reader_key' => (string) $source['reader_key'],
            'user_id' => (int) $source['user_id'],
            'interaction_post_id' => (int) $post_id,
            'rating_overall' => (float) $source['rating_overall'],
            'rating_story' => (float) $source['rating_story'],
            'rating_characters' => (float) $source['rating_characters'],
            'rating_worldbuilding' => (float) $source['rating_worldbuilding'],
            'rating_writing' => (float) $source['rating_writing'],
            'rating_pacing' => (float) $source['rating_pacing'],
            'recommend' => (int) $source['recommend'],
            'review_html' => (string) $source['review_html'],
            'upvote_count' => (int) $source['upvote_count'],
            'downvote_count' => (int) $source['downvote_count'],
            'net_score' => (int) $source['net_score'],
            'created_at' => (string) $source['created_at'] ?: $now,
            'updated_at' => (string) $source['updated_at'] ?: $now,
        ]);

        if (!$inserted) {
            $report['findings'][] = "review post {$post_id}: insert failed — {$wpdb->last_error}";
            $skipped++;
            continue;
        }

        $copied++;
    }

    $report['counts']['migrated'] = $copied;
    $report['counts']['migrate_skipped'] = $skipped;
    $report['counts']['review_store'] = hw_review_store_count();
}

/* -------------------------------------------------------------------------
   Verify, forward: CPT -> store
------------------------------------------------------------------------- */

$forward_missing = [];
$forward_mismatched = [];
$forward_checked = 0;

foreach ($legacy_review_ids as $post_id) {
    $source = hw_review_row_from_cpt($post_id);
    if (empty($source) || (string) $source['reader_key'] === '' || (int) $source['story_id'] <= 0) {
        // Counted under `unattributable` below. Nothing to compare against.
        continue;
    }

    $forward_checked++;

    $stored = $wpdb->get_row(
        $wpdb->prepare(
            'SELECT * FROM %i WHERE interaction_post_id = %d LIMIT 1',
            hw_review_store_table(),
            (int) $post_id
        ),
        ARRAY_A
    );

    if (empty($stored)) {
        $forward_missing[] = (int) $post_id;
        continue;
    }

    $diff = hw_backfill_diff_review($source, $stored);
    if (!empty($diff)) {
        $forward_mismatched[] = "post {$post_id}: " . implode(', ', $diff);
    }
}

$report['checks']['forward_coverage'] = empty($forward_missing)
    ? $forward_checked . ' of ' . count($legacy_review_ids) . ' CPT review(s) present in the store, rest unattributable'
    : count($forward_missing) . ' CPT review(s) missing from the store: ' . implode(', ', array_slice($forward_missing, 0, 20));

$report['checks']['forward_fidelity'] = empty($forward_mismatched)
    ? 'all migrated fields match'
    : count($forward_mismatched) . ' review(s) differ: ' . implode(' | ', array_slice($forward_mismatched, 0, 10));

if (!empty($forward_missing) || !empty($forward_mismatched)) {
    $report['status'] = 'fail';
}

/* -------------------------------------------------------------------------
   Verify, backward: store -> CPT
------------------------------------------------------------------------- */

$orphans = [];
foreach ((array) $wpdb->get_results(
    $wpdb->prepare('SELECT review_id, interaction_post_id FROM %i WHERE interaction_post_id > 0', hw_review_store_table()),
    ARRAY_A
) as $row) {
    $post_id = (int) $row['interaction_post_id'];
    if (get_post_type($post_id) !== 'story_interaction') {
        $orphans[] = "review {$row['review_id']} links post {$post_id}, which is not a story_interaction";
        continue;
    }
    if (!in_array((string) get_post_meta($post_id, 'interaction_type', true), ['review', 'rating'], true)) {
        $orphans[] = "review {$row['review_id']} links post {$post_id}, which is not a review";
    }
}

$report['checks']['backward_links'] = empty($orphans)
    ? 'every legacy link resolves to a review post'
    : count($orphans) . ' broken link(s): ' . implode(' | ', array_slice($orphans, 0, 10));

if (!empty($orphans)) {
    $report['status'] = 'fail';
}

/* -------------------------------------------------------------------------
   Verify: handle uniqueness
------------------------------------------------------------------------- */

$dupe_handles = (int) $wpdb->get_var(
    $wpdb->prepare(
    'SELECT COUNT(*) FROM (SELECT review_id FROM %i GROUP BY review_id HAVING COUNT(*) > 1) AS d',
    hw_review_store_table()
)
);
$unassigned = (int) $wpdb->get_var(
    $wpdb->prepare('SELECT COUNT(*) FROM %i WHERE review_id = 0', hw_review_store_table())
);

$report['checks']['handles'] = ($dupe_handles === 0 && $unassigned === 0)
    ? 'every row has a unique non-zero handle'
    : "{$dupe_handles} duplicate handle group(s), {$unassigned} row(s) with no handle";

if ($dupe_handles > 0 || $unassigned > 0) {
    $report['status'] = 'fail';
}

/* -------------------------------------------------------------------------
   Verify: vote handles still resolve
------------------------------------------------------------------------- */

$dangling_votes = [];
foreach ((array) $wpdb->get_col(
    $wpdb->prepare('SELECT DISTINCT review_id FROM %i', hw_table_name('hw_review_votes'))
) as $voted) {
    if (empty(hw_review_get((int) $voted, true))) {
        $dangling_votes[] = (int) $voted;
    }
}

$report['checks']['vote_handles'] = empty($dangling_votes)
    ? 'every hw_review_votes.review_id resolves'
    : count($dangling_votes) . ' vote(s) point at an unresolvable review: ' . implode(', ', array_slice($dangling_votes, 0, 20));

if (!empty($dangling_votes)) {
    $report['status'] = 'fail';
}

/* -------------------------------------------------------------------------
   Verify: retired types are represented in the table
------------------------------------------------------------------------- */

$homes = hw_interaction_type_homes();
$gaps = [];
$unattributable = [];
$unknown_types = [];

foreach (array_keys($cpt_by_type) as $type) {
    if (!isset($homes[$type])) {
        $unknown_types[] = $type;
        continue;
    }
    if ((string) $homes[$type]['table'] === '') {
        // Still CPT-only by policy. Nothing to verify.
        continue;
    }

    foreach (hw_backfill_posts_of_type($type) as $post_id) {
        $reader_key = (string) get_post_meta($post_id, 'hw_reader_key', true);
        if ($reader_key === '') {
            // Written before hw_reader_key existed. There is no reader to
            // attribute it to, so no reader-keyed table can hold it and no
            // reader-keyed read path has ever seen it. Reported, not failed:
            // failing would make the gate permanently unpassable on data that
            // cannot be repaired.
            $unattributable[] = "{$type} post {$post_id}";
            continue;
        }

        if (!hw_backfill_row_exists($type, $post_id, $reader_key, $homes[$type])) {
            $gaps[] = "{$type} post {$post_id} (reader {$reader_key}) has no row in {$homes[$type]['table']}";
        }
    }
}

$report['counts']['unattributable'] = count($unattributable);
$report['findings'] = array_merge(
    $report['findings'],
    array_map(static function ($item) {
        return "unattributable legacy row, no hw_reader_key: {$item}";
    }, $unattributable)
);

$report['checks']['type_homes'] = empty($unknown_types)
    ? count($homes) . ' type(s) mapped, every CPT type accounted for'
    : 'unmapped type(s) in the CPT: ' . implode(', ', $unknown_types);

$report['checks']['retired_type_coverage'] = empty($gaps)
    ? 'every attributable row has a row in its target table'
    : count($gaps) . ' gap(s): ' . implode(' | ', array_slice($gaps, 0, 15));

if (!empty($unknown_types) || !empty($gaps)) {
    $report['status'] = 'fail';
}

/* -------------------------------------------------------------------------
   Flip the flag
------------------------------------------------------------------------- */

$report['counts']['cpt_types_remaining'] = hw_interactions_cpt_types();
$report['checks']['cpt_writes_flag'] = get_option('hw_interactions_cpt_writes', '(unset — writes on)');

if ($disable) {
    if ($report['status'] !== 'pass') {
        $report['findings'][] = 'flag NOT flipped: verification failed';
    } else {
        update_option('hw_interactions_cpt_writes', '0', false);
        $report['checks']['cpt_writes_flag'] = '0 — retired types no longer write the CPT';
    }
}

hw_backfill_finish($report, $verbose);

/* ------------------------------------------------------------------------- */

/**
 * @return int[]
 */
function hw_backfill_legacy_review_ids() {
    global $wpdb;

    // 'rating' included deliberately: it is the legacy type name for a review.
    return array_map('intval', (array) $wpdb->get_col(
        "SELECT p.ID
         FROM {$wpdb->posts} p
         JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'interaction_type'
         WHERE p.post_type = 'story_interaction'
           AND p.post_status = 'publish'
           AND pm.meta_value IN ('review', 'rating')
         ORDER BY p.ID ASC"
    ));
}

/**
 * @param string $type
 * @return int[]
 */
function hw_backfill_posts_of_type($type) {
    global $wpdb;

    return array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
        "SELECT p.ID
         FROM {$wpdb->posts} p
         JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'interaction_type'
         WHERE p.post_type = 'story_interaction'
           AND p.post_status = 'publish'
           AND pm.meta_value = %s
         ORDER BY p.ID ASC",
        (string) $type
    )));
}

/**
 * Does this legacy post have a counterpart in its target table?
 *
 * @param string                                        $type
 * @param int                                           $post_id
 * @param string                                        $reader_key
 * @param array{table:string,key:string,note?:string}   $home
 * @return bool
 */
function hw_backfill_row_exists($type, $post_id, $reader_key, array $home) {
    global $wpdb;

    $anchor = (int) get_post_meta($post_id, (string) $home['key'], true);
    if ($anchor <= 0) {
        return false;
    }

    if ($home['table'] === 'hw_story_reviews') {
        return !empty(hw_review_find($anchor, $reader_key));
    }

    if ($home['table'] === 'hw_chapter_likes') {
        return (bool) $wpdb->get_var($wpdb->prepare(
            'SELECT 1 FROM %i WHERE chapter_id = %d AND reader_key = %s LIMIT 1',
            hw_table_name('hw_chapter_likes'),
            $anchor,
            $reader_key
        ));
    }

    if ($home['table'] === 'hw_review_votes') {
        return (bool) $wpdb->get_var($wpdb->prepare(
            'SELECT 1 FROM %i WHERE review_id = %d AND reader_key = %s LIMIT 1',
            hw_table_name('hw_review_votes'),
            $anchor,
            $reader_key
        ));
    }

    return (bool) $wpdb->get_var($wpdb->prepare(
        'SELECT 1 FROM %i WHERE story_id = %d AND interaction_type = %s AND reader_key = %s LIMIT 1',
        hw_table_name('hw_reader_interactions'),
        $anchor,
        (string) $type,
        $reader_key
    ));
}

/**
 * @param array<string,mixed> $source
 * @param array<string,mixed> $stored
 * @return string[] Field names that differ.
 */
function hw_backfill_diff_review(array $source, array $stored) {
    $diff = [];

    $numeric = [
        'rating_overall', 'rating_story', 'rating_characters',
        'rating_worldbuilding', 'rating_writing', 'rating_pacing',
    ];
    foreach ($numeric as $field) {
        if (abs((float) $source[$field] - (float) $stored[$field]) > 0.001) {
            $diff[] = $field;
        }
    }

    foreach (['user_id', 'story_id', 'recommend', 'upvote_count', 'downvote_count', 'net_score'] as $field) {
        if ((int) $source[$field] !== (int) $stored[$field]) {
            $diff[] = $field;
        }
    }

    if ((string) $source['reader_key'] !== (string) $stored['reader_key']) {
        $diff[] = 'reader_key';
    }
    if (trim((string) $source['review_html']) !== trim((string) $stored['review_html'])) {
        $diff[] = 'review_html';
    }

    return $diff;
}

/**
 * @param array<string,mixed> $report
 * @param bool                $verbose
 * @return never
 */
function hw_backfill_finish(array $report, $verbose) {
    $dir = dirname(__DIR__) . '/reports';
    if (!is_dir($dir)) {
        wp_mkdir_p($dir);
    }
    $path = $dir . '/interactions-backfill.json';
    file_put_contents($path, wp_json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    echo "================================================\n";
    echo "  HEARTHWRITE INTERACTION BACKFILL\n";
    echo "================================================\n";
    echo 'Overall: ' . strtoupper((string) $report['status']) . "\n\n";

    foreach ($report['counts'] as $key => $value) {
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $k => $v) {
                $parts[] = is_int($k) ? (string) $v : "{$k}={$v}";
            }
            printf("  %-26s %s\n", $key, implode(' ', $parts) ?: '(none)');
            continue;
        }
        printf("  %-26s %s\n", $key, (string) $value);
    }

    echo "\n";
    foreach ($report['checks'] as $id => $detail) {
        printf("  [%s] %s\n", str_pad($id, 24), $detail);
    }

    if (!empty($report['findings'])) {
        echo "\nFindings:\n";
        foreach ($report['findings'] as $finding) {
            echo "  - {$finding}\n";
        }
    }

    if ($verbose) {
        echo "\n" . wp_json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    }

    echo "\nWrote {$path}\n";
    exit($report['status'] === 'pass' ? 0 : 1);
}
