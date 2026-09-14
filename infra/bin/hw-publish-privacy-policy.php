<?php
/**
 * Publish / refresh Hearthwrite Privacy Policy (WP page for privacy policy).
 * Aligns public copy with account pause/delete + orphan ("Former author") behavior.
 *
 * Usage: php infra/bin/hw-publish-privacy-policy.php
 */
require dirname(__DIR__, 2) . '/wp-load.php';

if (!defined('ABSPATH')) {
    exit(1);
}

$page_id = (int) get_option('wp_page_for_privacy_policy');
if ($page_id <= 0) {
    $existing = get_page_by_path('privacy-policy');
    $page_id = $existing instanceof WP_Post ? (int) $existing->ID : 0;
}

$settings = function_exists('hw_get_page_url_by_path')
    ? hw_get_page_url_by_path('settings', '/settings/')
    : home_url('/settings/');
$guide_leave = home_url('/guidebook/topic/pausing-and-deleting/');
$guide_privacy = home_url('/guidebook/topic/privacy-and-content-prefs/');

$content = <<<HTML
<!-- wp:paragraph -->
<p><em>This page describes how Hearthwrite handles account data when you pause or leave. It is product documentation for members — not legal advice. We may update it as features change.</em></p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":2} -->
<h2>Your account</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Signed-in members can manage email, password, profile visibility, content filters, notifications, and data exports from <a href="{$settings}">Settings</a>.</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":2} -->
<h2>Pause</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Pause keeps your account and published stories online while reducing discovery promotion and digest-style outreach until you return. You can unpause from Settings → Data &amp; safety.</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":2} -->
<h2>Leaving Hearthwrite (account deletion)</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Self-serve account deletion includes a cool-off period of about <strong>14 days</strong> so you can cancel if you change your mind. Admins cannot use the self-serve leave flow.</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>Before deletion runs, authors choose what happens to their writing:</p>
<!-- /wp:paragraph -->

<!-- wp:list -->
<ul>
<li><strong>Keep stories up (recommended)</strong> — published stories and chapters stay available for readers. Ownership is reassigned to a system byline labeled <strong>Former author</strong>. Bookmarks and reading progress remain. We may retain orphan metadata (for example, when the account left) for abuse review and reader continuity.</li>
<li><strong>Unpublish everything</strong> — your stories and chapters are set to draft (leave public view) before the account is removed.</li>
</ul>
<!-- /wp:list -->

<!-- wp:paragraph -->
<p>After cool-off, the WordPress user account is deleted. Some operational records (such as account audit rows and orphaned-story metadata) may be retained as described above.</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>Step-by-step member guidance: <a href="{$guide_leave}">Pause or Leave</a> in the Guidebook.</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":2} -->
<h2>Profile privacy and content filters</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Separate from this policy page, members can control who sees their profile and what Explore suggests for mature or adult titles. See <a href="{$guide_privacy}">Privacy &amp; Content Filters</a>.</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":2} -->
<h2>Questions</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>For account or data questions, use site contact / support channels listed in the footer or Guidebook.</p>
<!-- /wp:paragraph -->
HTML;

// Use slug `privacy` so /privacy/ is the legal policy (not a soft-404 Guidebook prefs article).
$payload = [
    'ID' => $page_id > 0 ? $page_id : 0,
    'post_title' => 'Privacy Policy',
    'post_name' => 'privacy',
    'post_content' => $content,
    'post_status' => 'publish',
    'post_type' => 'page',
    'post_author' => 1,
];

if ($page_id > 0) {
    $result = wp_update_post($payload, true);
} else {
    $result = wp_insert_post($payload, true);
}

if (is_wp_error($result)) {
    fwrite(STDERR, 'FAIL: ' . $result->get_error_message() . "\n");
    exit(1);
}

$page_id = (int) $result;
update_option('wp_page_for_privacy_policy', $page_id);
$url = get_permalink($page_id);

echo "privacy_policy_id={$page_id}\n";
echo "privacy_policy_url={$url}\n";
echo "wp_get_privacy_policy_url=" . (function_exists('get_privacy_policy_url') ? get_privacy_policy_url() : '') . "\n";
