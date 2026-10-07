<?php
/**
 * HearthWrite — backfill imported / classic attribution authors.
 *
 * Marks the WP users that only exist to credit imported public-domain works
 * (Project Gutenberg classics) as attribution-only accounts:
 *   - user meta hw_author_kind = imported (+ hw_imported_source)
 *   - role hw_imported_author (no capabilities)
 * so they are hidden from member lists / social / digests and cannot sign in
 * or reset a password. Also aligns the deleted-account orphan user with
 * hw_author_kind = orphan.
 *
 * Candidates:
 *   1. Users whose email ends in @publicdomain.local (created by
 *      tools/hw-import-public-domain.php).
 *   2. Authors of stories with hw_pd_gutenberg_id meta.
 *   3. Authors of stories tagged `classics` (hw_story_is_classic()).
 *
 * Safety:
 *   - Dry-run by default; pass --apply to write.
 *   - Never deletes users, never changes passwords, display names, emails,
 *     post_author, or bylines.
 *   - Skips administrators / editors (manage_options or edit_others_posts).
 *   - Candidates found only via (2)/(3) who ALSO author non-classic stories
 *     are reported for manual review and not marked.
 *
 * Usage (from the site root):
 *   php tools/hw-backfill-imported-authors.php            # dry-run report
 *   php tools/hw-backfill-imported-authors.php --apply    # write markers
 *   php tools/hw-backfill-imported-authors.php --apply --no-role   # meta only
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

if (empty($_SERVER['HTTP_HOST'])) { $_SERVER['HTTP_HOST'] = 'localhost'; }
if (empty($_SERVER['SERVER_NAME'])) { $_SERVER['SERVER_NAME'] = 'localhost'; }
if (empty($_SERVER['REQUEST_URI'])) { $_SERVER['REQUEST_URI'] = '/'; }
if (!defined('DISABLE_WP_CRON')) { define('DISABLE_WP_CRON', true); }

@ini_set('memory_limit', '512M');
set_time_limit(0);

require dirname(__DIR__) . '/wp-load.php';

if (!function_exists('get_userdata')) {
    fwrite(STDERR, "WordPress did not load.\n");
    exit(1);
}

$argv_list = array_slice((array) ($argv ?? []), 1);
$apply = in_array('--apply', $argv_list, true);
$set_role = !in_array('--no-role', $argv_list, true);

$role_slug = defined('HW_IMPORTED_AUTHOR_ROLE') ? HW_IMPORTED_AUTHOR_ROLE : 'hw_imported_author';
$domain = function_exists('hw_account_imported_author_email_domain')
    ? hw_account_imported_author_email_domain()
    : 'publicdomain.local';

function hw_bia_out($msg = '') {
    fwrite(STDOUT, $msg . "\n");
}

hw_bia_out('HearthWrite imported-author backfill — ' . ($apply ? 'APPLY' : 'DRY-RUN (pass --apply to write)'));
hw_bia_out('Site: ' . home_url('/') . '   role: ' . $role_slug . ($set_role ? '' : ' (role change disabled)'));
hw_bia_out(str_repeat('-', 78));

global $wpdb;

/** @var array<int, array{reasons: array<string,bool>}> $cands */
$cands = [];
$add = static function ($uid, $reason) use (&$cands) {
    $uid = (int) $uid;
    if ($uid <= 0) {
        return;
    }
    if (!isset($cands[$uid])) {
        $cands[$uid] = ['reasons' => []];
    }
    $cands[$uid]['reasons'][$reason] = true;
};

// 1. Generated attribution emails.
$email_ids = $wpdb->get_col($wpdb->prepare(
    "SELECT ID FROM {$wpdb->users} WHERE user_email LIKE %s",
    '%@' . $wpdb->esc_like($domain)
));
foreach ((array) $email_ids as $uid) {
    $add($uid, 'email');
}

// 2. Authors of Gutenberg-imported stories (any status).
$gut_authors = $wpdb->get_col(
    "SELECT DISTINCT p.post_author FROM {$wpdb->posts} p
     INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'hw_pd_gutenberg_id'
     WHERE p.post_type = 'story' AND p.post_author > 0 AND m.meta_value <> ''"
);
foreach ((array) $gut_authors as $uid) {
    $add($uid, 'gutenberg');
}

// 3. Authors of stories tagged `classics`.
if (taxonomy_exists('story_tag')) {
    $classic_ids = get_posts([
        'post_type' => 'story',
        'post_status' => 'any',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'tax_query' => [[
            'taxonomy' => 'story_tag',
            'field' => 'slug',
            'terms' => ['classics'],
        ]],
    ]);
    foreach ((array) $classic_ids as $sid) {
        $add((int) get_post_field('post_author', (int) $sid), 'classic_tag');
    }
}

$is_classic = static function ($sid) {
    if (function_exists('hw_story_is_classic')) {
        return hw_story_is_classic((int) $sid);
    }
    $meta = get_post_meta((int) $sid, 'hw_pd_gutenberg_id', true);
    return ($meta !== '' && $meta !== null && $meta !== false) || has_term('classics', 'story_tag', (int) $sid);
};

$counts = ['marked' => 0, 'already' => 0, 'would_mark' => 0, 'skipped' => 0, 'missing' => 0];
$review = [];

ksort($cands);
foreach ($cands as $uid => $info) {
    $user = get_userdata($uid);
    $reasons = implode('+', array_keys($info['reasons']));
    if (!$user) {
        $counts['missing']++;
        hw_bia_out(sprintf('#%-6d (no such user)  reasons=%s  -> skip', $uid, $reasons));
        continue;
    }
    $kind = (string) get_user_meta($uid, 'hw_author_kind', true);
    $roles = implode(',', (array) $user->roles);
    $story_ids = get_posts([
        'post_type' => 'story',
        'post_status' => 'any',
        'author' => $uid,
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
    ]);
    $own_non_classic = 0;
    foreach ((array) $story_ids as $sid) {
        if (!$is_classic($sid)) {
            $own_non_classic++;
        }
    }
    $line = sprintf(
        '#%-6d %-28s %-30s %-34s stories=%d reasons=%s kind=%s roles=%s',
        $uid,
        substr((string) $user->user_login, 0, 28),
        substr((string) $user->display_name, 0, 30),
        substr((string) $user->user_email, 0, 34),
        count((array) $story_ids),
        $reasons,
        $kind === '' ? '-' : $kind,
        $roles === '' ? '-' : $roles
    );

    $action = '';
    if (user_can($user, 'manage_options') || user_can($user, 'edit_others_posts')) {
        $action = 'skip (privileged account)';
        $review[] = $uid;
    } elseif (empty($info['reasons']['email']) && $own_non_classic > 0) {
        $action = 'skip (also authors ' . $own_non_classic . ' non-classic stor' . ($own_non_classic === 1 ? 'y' : 'ies') . ' — review manually)';
        $review[] = $uid;
    } elseif ($kind === 'imported' && (!$set_role || in_array($role_slug, (array) $user->roles, true))) {
        $action = 'already marked';
        $counts['already']++;
    }

    if ($action !== '') {
        if (strpos($action, 'skip') === 0) {
            $counts['skipped']++;
        }
        hw_bia_out($line . '  -> ' . $action);
        continue;
    }

    $source = !empty($info['reasons']['gutenberg']) ? 'gutenberg'
        : (!empty($info['reasons']['email']) ? 'publicdomain.local' : 'classic');

    if (!$apply) {
        $counts['would_mark']++;
        hw_bia_out($line . '  -> WOULD mark imported (source=' . $source . ')');
        continue;
    }

    $ok = false;
    if (function_exists('hw_account_mark_imported_author')) {
        $ok = hw_account_mark_imported_author($uid, $source, $set_role);
    } else {
        update_user_meta($uid, 'hw_author_kind', 'imported');
        update_user_meta($uid, 'hw_imported_source', $source);
        if ($set_role) {
            if (!get_role($role_slug)) {
                add_role($role_slug, 'Imported author (attribution only)', []);
            }
            $user->set_role($role_slug);
        }
        $ok = true;
    }
    if ($ok) {
        $counts['marked']++;
        hw_bia_out($line . '  -> marked imported (source=' . $source . ')');
    } else {
        $counts['skipped']++;
        hw_bia_out($line . '  -> skip (helper refused)');
    }
}

// Orphan ("Former author") system user: align hw_author_kind=orphan.
$orphan_ids = array_map('intval', (array) $wpdb->get_col(
    "SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key = 'hw_is_orphan_author' AND meta_value = '1'"
));
$orphan_opt = (int) get_option('hw_orphan_author_id', 0);
if ($orphan_opt > 0) {
    $orphan_ids[] = $orphan_opt;
}
$orphan_ids = array_values(array_unique(array_filter($orphan_ids)));
hw_bia_out(str_repeat('-', 78));
if (!$orphan_ids) {
    hw_bia_out('Orphan author: none on this site.');
}
foreach ($orphan_ids as $oid) {
    $ou = get_userdata($oid);
    if (!$ou) {
        continue;
    }
    $okind = (string) get_user_meta($oid, 'hw_author_kind', true);
    if ($okind === 'orphan') {
        hw_bia_out(sprintf('Orphan author #%d (%s): already hw_author_kind=orphan', $oid, $ou->user_login));
    } elseif ($apply) {
        update_user_meta($oid, 'hw_author_kind', 'orphan');
        hw_bia_out(sprintf('Orphan author #%d (%s): set hw_author_kind=orphan', $oid, $ou->user_login));
    } else {
        hw_bia_out(sprintf('Orphan author #%d (%s): WOULD set hw_author_kind=orphan', $oid, $ou->user_login));
    }
}

if ($apply && function_exists('hw_account_attribution_cache_flush')) {
    hw_account_attribution_cache_flush();
}

hw_bia_out(str_repeat('-', 78));
hw_bia_out(sprintf(
    'Candidates: %d  %s: %d  already: %d  skipped: %d  missing: %d',
    count($cands),
    $apply ? 'marked' : 'would mark',
    $apply ? $counts['marked'] : $counts['would_mark'],
    $counts['already'],
    $counts['skipped'],
    $counts['missing']
));
if ($review) {
    hw_bia_out('Review manually (not marked): #' . implode(', #', $review));
}
if (!$apply) {
    hw_bia_out('Dry-run only. Re-run with --apply to write.');
}
