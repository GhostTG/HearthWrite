<?php
/**
 * Disposable-CI users and the pages the theme does not create on its own.
 *
 * Creates hw_ci_reader (subscriber, user 2) and hw_ci_creator (author, user 3)
 * on a fresh WordPress, plus two stories with chapters, the front page,
 * Explore, the auth pages, and the Guidebook fixtures the route manifest
 * addresses. The manifest's /profile/?user=2 and ?user=3 depend on this order:
 * wp core install's admin is user 1, and this script runs before any other
 * seeder. User 1 is never loaded.
 *
 *   HW_WP_LOAD=/path/to/wp-load.php php tests/visual/seed-ci-users.php
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

$wp_load = getenv('HW_WP_LOAD');
if (!is_string($wp_load) || $wp_load === '') {
    $wp_load = dirname(__DIR__, 2) . '/wp-load.php';
}
if (!is_file($wp_load)) {
    fwrite(STDERR, "WordPress not found at {$wp_load}\n");
    exit(1);
}
require $wp_load;

/**
 * @param string $message
 */
function hw_ci_seed_fail($message): void {
    fwrite(STDERR, $message . "\n");
    exit(1);
}

/**
 * @param string $login
 * @param string $role
 * @param string $email
 * @param string $name
 */
function hw_ci_seed_user(string $login, string $role, string $email, string $name): int {
    $existing = get_user_by('login', $login);
    if ($existing instanceof WP_User) {
        return (int) $existing->ID;
    }
    $created = wp_insert_user([
        'user_login' => $login,
        'user_pass' => wp_generate_password(24, true, true),
        'user_email' => $email,
        'role' => $role,
        'display_name' => $name,
    ]);
    if (is_wp_error($created)) {
        hw_ci_seed_fail($created->get_error_message());
    }
    return (int) $created;
}

/**
 * @param string $slug
 * @param string $title
 * @param string $content
 */
function hw_ci_seed_page(string $slug, string $title, string $content): int {
    $existing = get_page_by_path($slug, OBJECT, 'page');
    if ($existing instanceof WP_Post) {
        return (int) $existing->ID;
    }
    $created = wp_insert_post([
        'post_type' => 'page',
        'post_status' => 'publish',
        'post_title' => $title,
        'post_name' => $slug,
        'post_content' => $content,
    ], true);
    if (is_wp_error($created)) {
        hw_ci_seed_fail($slug . ': ' . $created->get_error_message());
    }
    return (int) $created;
}

/**
 * @param string $type
 * @param string $slug
 * @param string $title
 * @param string $content
 * @param int $author
 */
function hw_ci_seed_post(string $type, string $slug, string $title, string $content, int $author): int {
    $existing = get_page_by_path($slug, OBJECT, $type);
    if ($existing instanceof WP_Post) {
        return (int) $existing->ID;
    }
    $created = wp_insert_post([
        'post_type' => $type,
        'post_status' => 'publish',
        'post_title' => $title,
        'post_name' => $slug,
        'post_content' => $content,
        'post_author' => $author,
    ], true);
    if (is_wp_error($created)) {
        hw_ci_seed_fail($slug . ': ' . $created->get_error_message());
    }
    return (int) $created;
}

$reader = hw_ci_seed_user('hw_ci_reader', 'subscriber', 'hw_ci_reader@invalid.test', 'CI Reader');
$creator = hw_ci_seed_user('hw_ci_creator', 'author', 'hw_ci_creator@invalid.test', 'CI Creator');
update_user_meta($reader, 'show_admin_bar_front', 'false');
update_user_meta($creator, 'show_admin_bar_front', 'false');
if ($reader !== 2 || $creator !== 3) {
    hw_ci_seed_fail("CI user ids drifted (reader={$reader} creator={$creator}). Seed this script before any other user is created. The route manifest uses ?user=2 and ?user=3, and never user 1.");
}

$home = hw_ci_seed_page('home', 'Home', '[hearthwrite_homepage]');
update_option('show_on_front', 'page');
update_option('page_on_front', $home);
hw_ci_seed_page('explore', 'Explore', '[hearthwrite_explore]');
hw_ci_seed_page('login', 'Log in', '[hearthwrite_login]');
hw_ci_seed_page('register', 'Create account', '[hearthwrite_register]');
hw_ci_seed_page('how-rankings-work', 'How rankings work', '');
hw_ci_seed_page('migrate-from-royal-road', 'Migrate from Royal Road', '');
hw_ci_seed_page('rankings', 'Rankings', '');

$story = hw_ci_seed_post('story', 'ci-lantern', 'CI Lantern', 'A short CI fixture story with two chapters.', $creator);
$other = hw_ci_seed_post('story', 'ci-hearth', 'CI Hearth', 'A second CI fixture story.', $creator);
$chapter = hw_ci_seed_post('chapter', 'ci-first-light', 'First Light', 'The lantern was already lit when the chapter opened.', $creator);
$chapter_two = hw_ci_seed_post('chapter', 'ci-second-watch', 'Second Watch', 'The second chapter keeps the Studio shelf from being only an empty state.', $creator);
$hearth_chapter = hw_ci_seed_post('chapter', 'ci-hearth-one', 'Kindling', 'The hearth story opens here.', $creator);
update_post_meta($chapter, 'story', $story);
update_post_meta($chapter, 'chapter_number', 1);
update_post_meta($chapter_two, 'story', $story);
update_post_meta($chapter_two, 'chapter_number', 2);
update_post_meta($hearth_chapter, 'story', $other);
update_post_meta($hearth_chapter, 'chapter_number', 1);

// The Guidebook page and its core articles are normally created on an admin
// request (admin_init). A fresh CI install has none, so /guidebook/,
// /collections/ and the retired-slug redirects into the Guidebook would 404.
// Run the same steps here, once.
if (function_exists('hw_guidebook_ensure_sections') && function_exists('hw_guidebook_ensure_page') && function_exists('hw_guidebook_load_seed')) {
    hw_guidebook_ensure_sections();
    hw_guidebook_ensure_page();
    hw_guidebook_load_seed();
    if (function_exists('hw_guidebook_seed_core_articles')) {
        hw_guidebook_seed_core_articles(true);
    }
}

if (post_type_exists('hw_guide')) {
    hw_ci_seed_post('hw_guide', 'weekly-prompt', 'Weekly Prompt', 'CI fixture guide for the weekly prompt.', $creator);
    $long = str_repeat('Analytics explains what the numbers are for. ', 30);
    hw_ci_seed_post('hw_guide', 'understanding-analytics', 'Understanding analytics', $long, $creator);
}
if (taxonomy_exists('hw_guide_section') && !term_exists('the-workshop', 'hw_guide_section')) {
    $term = wp_insert_term('The Workshop', 'hw_guide_section', ['slug' => 'the-workshop']);
    if (is_wp_error($term)) {
        hw_ci_seed_fail($term->get_error_message());
    }
}

echo json_encode([
    'reader' => $reader,
    'creator' => $creator,
    'story' => $story,
    'chapter' => $chapter,
], JSON_UNESCAPED_SLASHES) . "\n";
