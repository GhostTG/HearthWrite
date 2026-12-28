<?php
/**
 * Genre/story_tag/story_status registration + seed, story_category, update-frequency sync.
 * Loaded by HearthWriteCoreSystems.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Ensure core genre taxonomy terms exist (Pods `genre` taxonomy). Idempotent; records last run in options.
 *
 * @return array{added:string[],existed:string[],errors:string[]}
 */
function hw_genre_ensure_core_terms() {
    $out = ['added' => [], 'existed' => [], 'errors' => []];
    if (!taxonomy_exists('genre')) {
        $out['errors'][] = 'genre_taxonomy_missing';
        update_option('hw_genre_seed_report', array_merge($out, ['checked_at' => current_time('mysql')]), false);
        return $out;
    }
    $defs = [
        ['name' => 'Fantasy', 'slug' => 'fantasy'],
        ['name' => 'Science Fiction', 'slug' => 'science-fiction'],
        ['name' => 'Romance', 'slug' => 'romance'],
        ['name' => 'Mystery', 'slug' => 'mystery'],
        ['name' => 'Thriller', 'slug' => 'thriller'],
        ['name' => 'Horror', 'slug' => 'horror'],
        ['name' => 'Adventure', 'slug' => 'adventure'],
        ['name' => 'Action', 'slug' => 'action'],
        ['name' => 'Drama', 'slug' => 'drama'],
        ['name' => 'Comedy', 'slug' => 'comedy'],
    ];
    foreach ($defs as $d) {
        $slug = (string) ($d['slug'] ?? '');
        $name = (string) ($d['name'] ?? '');
        if ($slug === '' || $name === '') {
            continue;
        }
        if (term_exists($slug, 'genre')) {
            $out['existed'][] = $slug;
            continue;
        }
        if ($slug === 'science-fiction') {
            foreach (['sci-fi', 'scifi', 'science_fiction'] as $alt) {
                if (term_exists($alt, 'genre')) {
                    $out['existed'][] = $slug . '(as:' . $alt . ')';
                    continue 2;
                }
            }
        }
        $r = wp_insert_term($name, 'genre', ['slug' => $slug]);
        if (is_wp_error($r)) {
            $out['errors'][] = $slug . ':' . $r->get_error_code();
            continue;
        }
        $out['added'][] = $slug;
    }
    update_option('hw_genre_seed_report', array_merge($out, ['checked_at' => current_time('mysql')]), false);
    return $out;
}

add_action('init', static function () {
    if (is_admin() || (defined('WP_INSTALLING') && WP_INSTALLING)) {
        return;
    }
    // v4: force reseed after live sites bumped to 3 while genre taxonomy was missing.
    $target = 4;
    $v = function_exists('hw_boot_flag_get')
        ? (int) hw_boot_flag_get('genre_core_seed_version', 'hw_genre_core_seed_version', 0)
        : (int) get_option('hw_genre_core_seed_version', 0);
    if ($v >= $target) {
        return;
    }
    $report = hw_genre_ensure_core_terms();
    if (!empty($report['errors']) && in_array('genre_taxonomy_missing', $report['errors'], true)) {
        return;
    }
    update_option('hw_genre_core_seed_version', $target, true);
    if (function_exists('hw_boot_flag_set')) {
        hw_boot_flag_set('genre_core_seed_version', $target);
    }
    delete_transient('hw_explore_filter_schema_v1');
    delete_transient('hw_explore_filter_schema_v2');
}, 25);

/**
 * Story classification (not genre):
 * - Primary taxonomy term: Original XOR Fanfiction
 * - Independent flag: Short Story (meta: hw_story_is_short_story)
 */
function hw_register_story_category_taxonomy() {
    if (taxonomy_exists('story_category')) {
        return;
    }
    register_taxonomy('story_category', ['story'], [
        'labels' => [
            'name' => _x('Story Categories', 'taxonomy general name', 'default'),
            'singular_name' => _x('Story Category', 'taxonomy singular name', 'default'),
            'search_items' => __('Search Story Categories', 'default'),
            'all_items' => __('All Story Categories', 'default'),
            'edit_item' => __('Edit Story Category', 'default'),
            'update_item' => __('Update Story Category', 'default'),
            'add_new_item' => __('Add New Story Category', 'default'),
            'new_item_name' => __('New Story Category Name', 'default'),
            'menu_name' => __('Story Categories', 'default'),
        ],
        'public' => true,
        'show_ui' => true,
        'show_in_menu' => true,
        'show_in_nav_menus' => false,
        'show_in_rest' => true,
        'show_admin_column' => true,
        'hierarchical' => false,
        'rewrite' => ['slug' => 'story-category', 'with_front' => false],
    ]);
}
add_action('init', 'hw_register_story_category_taxonomy', 5);

function hw_register_genre_taxonomy() {
    if (taxonomy_exists('genre')) {
        return;
    }
    register_taxonomy('genre', ['story'], [
        'labels' => [
            'name' => _x('Genres', 'taxonomy general name', 'default'),
            'singular_name' => _x('Genre', 'taxonomy singular name', 'default'),
            'search_items' => __('Search Genres', 'default'),
            'all_items' => __('All Genres', 'default'),
            'edit_item' => __('Edit Genre', 'default'),
            'update_item' => __('Update Genre', 'default'),
            'add_new_item' => __('Add New Genre', 'default'),
            'new_item_name' => __('New Genre Name', 'default'),
            'menu_name' => __('Genres', 'default'),
        ],
        'public' => true,
        'show_ui' => true,
        'show_in_menu' => true,
        'show_in_nav_menus' => false,
        'show_in_rest' => true,
        'show_admin_column' => true,
        'hierarchical' => false,
        'rewrite' => ['slug' => 'genre', 'with_front' => false],
    ]);
    register_taxonomy_for_object_type('genre', 'story');
}
add_action('init', 'hw_register_genre_taxonomy', 5);

function hw_register_story_tag_taxonomy() {
    if (taxonomy_exists('story_tag')) {
        return;
    }
    register_taxonomy('story_tag', ['story'], [
        'labels' => [
            'name' => _x('Story Tags', 'taxonomy general name', 'default'),
            'singular_name' => _x('Story Tag', 'taxonomy singular name', 'default'),
            'search_items' => __('Search Story Tags', 'default'),
            'all_items' => __('All Story Tags', 'default'),
            'edit_item' => __('Edit Story Tag', 'default'),
            'update_item' => __('Update Story Tag', 'default'),
            'add_new_item' => __('Add New Story Tag', 'default'),
            'new_item_name' => __('New Story Tag Name', 'default'),
            'menu_name' => __('Story Tags', 'default'),
        ],
        'public' => true,
        'show_ui' => true,
        'show_in_menu' => true,
        'show_in_nav_menus' => false,
        'show_in_rest' => true,
        'show_admin_column' => true,
        'hierarchical' => false,
        'rewrite' => ['slug' => 'story-tag', 'with_front' => false],
    ]);
    register_taxonomy_for_object_type('story_tag', 'story');
}
add_action('init', 'hw_register_story_tag_taxonomy', 5);

function hw_register_story_status_taxonomy() {
    if (taxonomy_exists('story_status')) {
        return;
    }
    register_taxonomy('story_status', ['story'], [
        'labels' => [
            'name' => _x('Story Statuses', 'taxonomy general name', 'default'),
            'search_items' => __('Search Story Statuses', 'default'),
            'all_items' => __('All Story Statuses', 'default'),
            'edit_item' => __('Edit Story Status', 'default'),
            'update_item' => __('Update Story Status', 'default'),
            'add_new_item' => __('Add New Story Status', 'default'),
            'new_item_name' => __('New Story Status Name', 'default'),
            'menu_name' => __('Story Status', 'default'),
        ],
        'public' => true,
        'show_ui' => true,
        'show_in_menu' => true,
        'show_in_nav_menus' => false,
        'show_in_rest' => true,
        'show_admin_column' => true,
        'hierarchical' => false,
        'rewrite' => ['slug' => 'story-status', 'with_front' => false],
    ]);
    register_taxonomy_for_object_type('story_status', 'story');
}
add_action('init', 'hw_register_story_status_taxonomy', 5);

function hw_story_status_seed_default_terms() {
    if (!taxonomy_exists('story_status')) {
        return;
    }
    $target = 1;
    $seeded = function_exists('hw_boot_flag_get')
        ? (int) hw_boot_flag_get('story_status_default_seed_v', 'hw_story_status_default_seed_v', 0)
        : (int) get_option('hw_story_status_default_seed_v', 0);
    if ($seeded >= $target) {
        return;
    }
    $defs = [
        'ongoing' => __('Ongoing', 'default'),
        'completed' => __('Completed', 'default'),
        'hiatus' => __('Hiatus / On Hold', 'default'),
    ];
    foreach ($defs as $slug => $label) {
        if (term_exists($slug, 'story_status')) {
            continue;
        }
        wp_insert_term($label, 'story_status', ['slug' => $slug]);
    }
    if (function_exists('hw_boot_flag_set')) {
        hw_boot_flag_set('story_status_default_seed_v', $target);
    } else {
        update_option('hw_story_status_default_seed_v', $target, true);
    }
}
add_action('init', 'hw_story_status_seed_default_terms', 15);


function hw_story_category_seed_default_terms() {
    if (!taxonomy_exists('story_category')) {
        return;
    }
    $target = 1;
    $seeded = function_exists('hw_boot_flag_get')
        ? (int) hw_boot_flag_get('story_category_default_seed_v', 'hw_story_category_default_seed_v', 0)
        : (int) get_option('hw_story_category_default_seed_v', 0);
    if ($seeded >= $target) {
        return;
    }
    $defs = [
        'original' => __('Original', 'default'),
        'fanfiction' => __('Fanfiction', 'default'),
    ];
    foreach ($defs as $slug => $label) {
        if (term_exists($slug, 'story_category')) {
            continue;
        }
        wp_insert_term($label, 'story_category', ['slug' => $slug]);
    }
    if (function_exists('hw_boot_flag_set')) {
        hw_boot_flag_set('story_category_default_seed_v', $target);
    } else {
        update_option('hw_story_category_default_seed_v', $target, true);
    }
}
add_action('init', 'hw_story_category_seed_default_terms', 15);

function hw_story_category_enforce_story_type_logic($post_id, $post, $update) {
    if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
        return;
    }
    if (!$post instanceof WP_Post || $post->post_type !== 'story') {
        return;
    }
    $terms = wp_get_post_terms($post_id, 'story_category', ['orderby' => 'term_id']);
    if (is_wp_error($terms) || empty($terms)) {
        return;
    }
    $keep_primary = 0;
    $keep_ids = [];
    $is_short = 0;
    foreach ((array) $terms as $t) {
        if (!$t instanceof WP_Term) {
            continue;
        }
        $slug = (string) $t->slug;
        if ($slug === 'short-story') {
            $is_short = 1;
            continue;
        }
        if (!in_array($slug, ['original', 'fanfiction'], true)) {
            continue;
        }
        if ($keep_primary <= 0) {
            $keep_primary = (int) $t->term_id;
        }
    }
    if ($keep_primary > 0) {
        $keep_ids[] = $keep_primary;
    }
    wp_set_post_terms($post_id, $keep_ids, 'story_category', false);
    update_post_meta($post_id, 'hw_story_is_short_story', $is_short ? 1 : 0);
}
add_action('save_post_story', 'hw_story_category_enforce_story_type_logic', 30, 3);

function hw_story_tag_category_defs() {
    return [
        'trope' => __('Tropes', 'default'),
        'setting' => __('Setting', 'default'),
        'protagonist' => __('Protagonist', 'default'),
        'theme' => __('Themes', 'default'),
        'tone' => __('Tone / Mood', 'default'),
        'narrative_style' => __('Narrative Style', 'default'),
        'content_flag' => __('Content Flag', 'default'),
        'mechanic' => __('Story Systems', 'default'),
    ];
}

function hw_story_tag_starter_seed_map() {
    return [
        'trope' => [
            'Enemies to Lovers', 'Friends to Lovers', 'Rivals to Lovers', 'Slow Burn Romance', 'Love Triangle',
            'Fake Dating', 'Marriage of Convenience', 'Childhood Friends', 'Opposites Attract', 'Forbidden Love',
            'Unrequited Love', 'Second Chance Romance', 'Found Family', 'Betrayal', 'Fish Out of Water',
            'Misunderstandings', 'Murder Mystery', 'Conspiracy', 'Paranormal Investigation', 'Artifact Hunting',
            'Alien Invasion', 'Post-Apocalyptic', 'Survival Horror', 'Haunted House', 'Serial Killer',
            'Dragon Riders', 'Summoning', 'Dungeon Crawling', 'Kingdom Building', 'Sword and Sorcery',
            'Psychological Horror', 'Cosmic Horror', 'Body Horror', 'Time Travel', 'Space Opera', 'Cyberpunk',
            'Interstellar War', 'Cultivation Journey', 'Action Heavy', 'Slice of Life', 'Romance',
            'Fantasy', 'Sci-Fi', 'Mystery', 'Horror', 'Drama', 'Comedy', 'Workplace Comedy',
            'Everyday Life', 'School Romance', 'Cozy Mystery', 'Satirical Comedy', 'Polyamory',
            'Reverse Harem', 'Harem', 'LGBTQ+', 'Yuri', 'Yaoi', 'Tsundere', 'Yandere', 'Kuudere',
        ],
        'setting' => [
            'Medieval', 'Modern', 'Futuristic', 'Academy', 'Urban', 'School Life', 'Cafe Setting', 'Workplace',
            'Magic Academy', 'Interstellar', 'Space Station', 'Virtual Reality', 'Mythology Inspired',
            'High Fantasy', 'Low Fantasy', 'Dark Fantasy', 'Alternate World', 'Coastal', 'Small Town', 'Kingdom',
            'Space Colony', 'Ruined World', 'Dungeon World', 'Steampunk City', 'Historical',
        ],
        'protagonist' => [
            'Female Lead', 'Male Lead', 'Multiple Protagonists', 'Antihero', 'Villain Protagonist',
            'Morally Gray Protagonist', 'Overpowered Protagonist', 'Genius Protagonist', 'Weak to Strong',
            'Nonhuman Protagonist', 'Detective Lead', 'Dominant Female Lead', 'Dominant Male Lead',
            'Soft Male Lead', 'Strong Female Lead', 'Protective Love Interest', 'Female Protagonist',
            'Male Protagonist', 'Overpowered MC', 'Villain MC',
        ],
        'theme' => [
            'Revenge', 'Survival', 'Power', 'Corruption', 'Redemption', 'Identity', 'Justice', 'Loss', 'Hope',
            'Loyalty', 'Ambition', 'Freedom', 'Sacrifice', 'Belonging', 'Trust', 'Betrayal and Forgiveness',
            'Coming of Age', 'Healing from Trauma', 'Political Intrigue',
        ],
        'tone' => [
            'Dark', 'Gritty', 'Wholesome', 'Hopeful', 'Melancholic', 'Chaotic', 'Tense', 'Atmospheric',
            'Heartwarming', 'Comedy', 'Fluffy Romance', 'Angst', 'Wholesome Romance', 'Toxic Relationship',
            'Cozy', 'Healing', 'Satire', 'Lighthearted', 'Dramatic', 'Romantic Tension',
        ],
        'narrative_style' => [
            'First Person', 'Third Person', 'Multiple POV', 'Unreliable Narrator', 'Fast-Paced', 'Slow Burn',
            'Nonlinear Narrative', 'Episodic', 'Dual Timeline',
        ],
        'content_flag' => [
            'Gore', 'Graphic Violence', 'Sexual Content', 'Abuse', 'Suicide', 'Drug Use', 'Mature Themes',
            'Self-Harm', 'Body Horror',
        ],
        'mechanic' => [
            'Cultivation', 'Leveling System', 'LitRPG', 'Skill Trees', 'Deckbuilding', 'Monster Evolution',
            'Regression', 'Reincarnation', 'System Apocalypse', 'Time Loop', 'Survival System', 'Magic System',
            'AI Companion', 'Genetic Engineering', 'Mecha', 'Progression Fantasy', 'Class System',
        ],
    ];
}

function hw_story_tag_normalize_slug($value) {
    $v = strtolower(trim((string) $value));
    $v = str_replace('_', '-', $v);
    $v = preg_replace('/\s+/', '-', $v);
    $v = str_replace(['&', '+'], ['and', 'plus'], $v);
    $v = preg_replace('/-+/', '-', (string) $v);
    $v = trim((string) $v, '-');
    return sanitize_title($v);
}

function hw_story_tag_alias_map() {
    return [
        'sci-fi' => 'science-fiction',
        'scifi' => 'science-fiction',
        'science-fiction' => 'science-fiction',
        'female-mc' => 'female-lead',
        'male-mc' => 'male-lead',
        'op-mc' => 'overpowered-protagonist',
        'villain-mc' => 'villain-protagonist',
        'lit-rpg' => 'litrpg',
        'litrpg' => 'litrpg',
    ];
}

function hw_story_tag_explicit_override_map() {
    return [
        'anti-hero' => 'protagonist',
        'antihero' => 'protagonist',
        'female-lead' => 'protagonist',
        'male-lead' => 'protagonist',
        'female-protagonist' => 'protagonist',
        'male-protagonist' => 'protagonist',
        'villain-protagonist' => 'protagonist',
        'villain-mc' => 'protagonist',
        'overpowered-protagonist' => 'protagonist',
        'overpowered-mc' => 'protagonist',
        'morally-gray-protagonist' => 'protagonist',
        'genius-protagonist' => 'protagonist',
        'weak-to-strong' => 'protagonist',
        'multiple-protagonists' => 'protagonist',
        'nonhuman-protagonist' => 'protagonist',
        'lgbt' => 'trope',
        'lgbtq' => 'trope',
        'lgbtq+' => 'trope',
        'yaoi' => 'trope',
        'yuri' => 'trope',
        'reverse-harem' => 'trope',
        'harem' => 'trope',
        'polyamory' => 'trope',
        'high-fantasy' => 'setting',
        'low-fantasy' => 'setting',
        'world-type' => 'setting',
        'science-fiction' => 'trope',
        'classics' => 'theme',
    ];
}

/**
 * Canonical story_tag slug => category map for deterministic categorization.
 *
 * @return array<string,string>
 */
function hw_story_tag_canonical_slug_category_map() {
    static $map = null;
    if (is_array($map)) return $map;
    $map = [];
    foreach (hw_story_tag_starter_seed_map() as $cat_slug => $labels) {
        $cat_slug = sanitize_key((string) $cat_slug);
        foreach ((array) $labels as $label) {
            $slug = hw_story_tag_normalize_slug($label);
            if ($slug === '') continue;
            $map[$slug] = $cat_slug;
        }
    }
    $explicit = hw_story_tag_explicit_override_map();
    foreach ($explicit as $slug => $cat_slug) {
        $map[hw_story_tag_normalize_slug($slug)] = sanitize_key((string) $cat_slug);
    }
    return $map;
}

function hw_story_tag_fallback_keyword_category($slug_norm) {
    $keywords = [
        'protagonist' => ['protagonist', 'lead', 'mc', 'antihero', 'villain'],
        'mechanic' => ['system', 'litrpg', 'cultivation', 'class', 'skill', 'deck', 'regression', 'reincarnation'],
        'content_flag' => ['gore', 'abuse', 'suicide', 'drug', 'violence', 'mature'],
        'narrative_style' => ['pov', 'person', 'narrative', 'timeline', 'episodic'],
        'tone' => ['dark', 'gritty', 'wholesome', 'hopeful', 'melancholic', 'cozy', 'tense', 'heartwarming'],
        'setting' => ['academy', 'urban', 'kingdom', 'modern', 'futuristic', 'medieval', 'world'],
        'trope' => ['lovers', 'triangle', 'dating', 'harem', 'mystery', 'horror', 'fantasy', 'sci', 'romance'],
    ];
    foreach ($keywords as $cat => $parts) {
        foreach ($parts as $p) {
            if ($p !== '' && strpos($slug_norm, $p) !== false) {
                return (string) $cat;
            }
        }
    }
    return '';
}

/**
 * @return array{slug:string,canonical_slug:string,category:string,assignment_method:string,ambiguous:bool,candidate_categories:array<int,string>,alias_resolved:bool,needs_review:bool}
 */
function hw_story_tag_resolve_canonical_category($name, $slug = '') {
    $cats = hw_story_tag_category_defs();
    $canonical = hw_story_tag_canonical_slug_category_map();
    $aliases = hw_story_tag_alias_map();
    $slug_norm = hw_story_tag_normalize_slug($slug);
    $name_norm = hw_story_tag_normalize_slug($name);
    $raw = $slug_norm !== '' ? $slug_norm : $name_norm;
    $canonical_slug = $raw;
    $assignment_method = 'fallback_default';
    $alias_resolved = false;
    $explicit = [];
    foreach (hw_story_tag_explicit_override_map() as $xslug => $xcat) {
        $explicit[hw_story_tag_normalize_slug($xslug)] = sanitize_key((string) $xcat);
    }
    if ($canonical_slug !== '' && isset($aliases[$canonical_slug])) {
        $canonical_slug = hw_story_tag_normalize_slug($aliases[$canonical_slug]);
        $assignment_method = 'alias_match';
        $alias_resolved = true;
    }
    $candidate_categories = [];
    if ($slug_norm !== '' && isset($canonical[$slug_norm])) {
        $candidate_categories[] = (string) $canonical[$slug_norm];
        $assignment_method = 'exact_slug_match';
    }
    if ($name_norm !== '' && isset($canonical[$name_norm])) {
        $candidate_categories[] = (string) $canonical[$name_norm];
        if ($assignment_method === 'fallback_default') $assignment_method = 'exact_name_match';
    }
    if ($canonical_slug !== '' && isset($canonical[$canonical_slug])) {
        $candidate_categories[] = (string) $canonical[$canonical_slug];
        if (isset($explicit[$canonical_slug])) {
            $assignment_method = 'explicit_override';
        } elseif ($assignment_method === 'fallback_default' || $assignment_method === 'alias_match') {
            $assignment_method = $alias_resolved ? 'alias_match' : 'normalized_match';
        }
    }
    $candidate_categories = array_values(array_unique(array_filter($candidate_categories)));
    $ambiguous = count($candidate_categories) > 1;
    $category = count($candidate_categories) ? (string) $candidate_categories[0] : '';
    if ($category === '') {
        $kw = hw_story_tag_fallback_keyword_category($canonical_slug !== '' ? $canonical_slug : $raw);
        if ($kw !== '' && isset($cats[$kw])) {
            $category = $kw;
            $assignment_method = 'fallback_keyword';
        }
    }
    if ($category === '' || !isset($cats[$category])) {
        $category = 'theme';
        if ($assignment_method === 'fallback_default') $assignment_method = 'fallback_default';
    }
    return [
        'slug' => $raw,
        'canonical_slug' => $canonical_slug,
        'category' => $category,
        'assignment_method' => $assignment_method,
        'ambiguous' => $ambiguous,
        'candidate_categories' => $candidate_categories,
        'alias_resolved' => $alias_resolved,
        'needs_review' => empty($candidate_categories) && $assignment_method === 'fallback_default',
    ];
}

function hw_story_tag_audit_and_seed_categories() {
    $taxonomy_version = 4;
    $report = [
        'checked_at' => current_time('mysql'),
        'added_tags' => [],
        'existing_tags' => [],
        'mapped_existing_tags' => [],
        'moved_tags' => [],
        'uncategorized_tags' => [],
        'ambiguous_tags' => [],
        'skipped_duplicates' => [],
        'alias_resolved_tags' => [],
        'needs_review_tags' => [],
        'locked_tags_skipped' => [],
        'assignment_methods_summary' => [],
        'assignment_methods' => [],
        'taxonomy_version' => $taxonomy_version,
        'taxonomy_missing' => false,
    ];
    if (!taxonomy_exists('story_tag')) {
        $report['taxonomy_missing'] = true;
        update_option('hw_story_tag_category_report', $report, false);
        return $report;
    }
    $cats = hw_story_tag_category_defs();
    $seed = hw_story_tag_starter_seed_map();
    $terms = get_terms([
        'taxonomy' => 'story_tag',
        'hide_empty' => false,
    ]);
    $by_slug = [];
    $by_name = [];
    if (!is_wp_error($terms)) {
        foreach ($terms as $term) {
            if (!$term instanceof WP_Term) continue;
            $by_slug[hw_story_tag_normalize_slug((string) $term->slug)] = (int) $term->term_id;
            $by_name[hw_story_tag_normalize_slug((string) $term->name)] = (int) $term->term_id;
        }
    }
    foreach ($seed as $cat_slug => $labels) {
        if (!isset($cats[$cat_slug])) {
            continue;
        }
        foreach ((array) $labels as $label) {
            $label = trim((string) $label);
            if ($label === '') continue;
            $slug = hw_story_tag_normalize_slug($label);
            $term_id = 0;
            if (isset($by_slug[$slug])) {
                $term_id = (int) $by_slug[$slug];
            } elseif (isset($by_name[hw_story_tag_normalize_slug($label)])) {
                $term_id = (int) $by_name[hw_story_tag_normalize_slug($label)];
            }
            if ($term_id <= 0) {
                $ins = wp_insert_term($label, 'story_tag', ['slug' => $slug]);
                if (is_wp_error($ins)) {
                    continue;
                }
                $term_id = (int) ($ins['term_id'] ?? 0);
                if ($term_id <= 0) continue;
                $report['added_tags'][] = $slug;
                $by_slug[$slug] = $term_id;
                $by_name[hw_story_tag_normalize_slug($label)] = $term_id;
            } else {
                $report['existing_tags'][] = $slug;
                $report['skipped_duplicates'][] = $slug;
            }
            $locked = (int) get_term_meta($term_id, 'hw_story_tag_category_locked', true) === 1;
            if ($locked) {
                $report['locked_tags_skipped'][] = (string) $slug;
                update_term_meta($term_id, 'hw_story_tag_assignment_method', 'admin_locked');
            } else {
                update_term_meta($term_id, 'hw_story_tag_category', $cat_slug);
                update_term_meta($term_id, 'hw_story_tag_assignment_method', 'explicit_override');
            }
            update_term_meta($term_id, 'hw_story_tag_processed_version', $taxonomy_version);
        }
    }
    $all_terms = get_terms(['taxonomy' => 'story_tag', 'hide_empty' => false]);
    if (!is_wp_error($all_terms)) {
        foreach ($all_terms as $term) {
            if (!$term instanceof WP_Term) continue;
            $term_id = (int) $term->term_id;
            $old = sanitize_key((string) get_term_meta($term_id, 'hw_story_tag_category', true));
            $resolved = hw_story_tag_resolve_canonical_category((string) $term->name, (string) $term->slug);
            $target = (string) ($resolved['category'] ?? 'theme');
            if (!isset($cats[$target]) && isset($cats[$old])) $target = $old;
            if (!isset($cats[$target])) $target = 'theme';
            $locked = (int) get_term_meta($term_id, 'hw_story_tag_category_locked', true) === 1;
            $method = $locked ? 'admin_locked' : (string) ($resolved['assignment_method'] ?? 'fallback_default');
            if (!isset($cats[$old]) && $old !== '') $report['mapped_existing_tags'][] = (string) $term->slug;
            if ((string) ($resolved['slug'] ?? '') === '') $report['uncategorized_tags'][] = (string) $term->slug;
            if (!empty($resolved['ambiguous'])) $report['ambiguous_tags'][] = (string) $term->slug;
            if (!empty($resolved['alias_resolved'])) $report['alias_resolved_tags'][] = (string) $term->slug;
            if (!empty($resolved['needs_review'])) $report['needs_review_tags'][] = (string) $term->slug;
            if ($locked) {
                $report['locked_tags_skipped'][] = (string) $term->slug;
            } elseif ($old !== $target) {
                update_term_meta($term_id, 'hw_story_tag_category', $target);
                $report['moved_tags'][] = (string) $term->slug . ':' . $old . '->' . $target;
            }
            update_term_meta($term_id, 'hw_story_tag_assignment_method', $method);
            update_term_meta($term_id, 'hw_story_tag_ambiguous', !empty($resolved['ambiguous']) ? 1 : 0);
            update_term_meta($term_id, 'hw_story_tag_candidate_categories', wp_json_encode(array_values((array) ($resolved['candidate_categories'] ?? []))));
            update_term_meta($term_id, 'hw_story_tag_needs_review', !empty($resolved['needs_review']) ? 1 : 0);
            update_term_meta($term_id, 'hw_story_tag_processed_version', $taxonomy_version);
            $report['assignment_methods'][] = $method;
        }
    }
    $report['added_tags'] = array_values(array_unique(array_map('strval', $report['added_tags'])));
    $report['existing_tags'] = array_values(array_unique(array_map('strval', $report['existing_tags'])));
    $report['mapped_existing_tags'] = array_values(array_unique(array_map('strval', $report['mapped_existing_tags'])));
    $report['moved_tags'] = array_values(array_unique(array_map('strval', $report['moved_tags'])));
    $report['uncategorized_tags'] = array_values(array_unique(array_map('strval', $report['uncategorized_tags'])));
    $report['ambiguous_tags'] = array_values(array_unique(array_map('strval', $report['ambiguous_tags'])));
    $report['skipped_duplicates'] = array_values(array_unique(array_map('strval', $report['skipped_duplicates'])));
    $report['alias_resolved_tags'] = array_values(array_unique(array_map('strval', $report['alias_resolved_tags'])));
    $report['needs_review_tags'] = array_values(array_unique(array_map('strval', $report['needs_review_tags'])));
    $report['locked_tags_skipped'] = array_values(array_unique(array_map('strval', $report['locked_tags_skipped'])));
    $summary = [];
    foreach ((array) $report['assignment_methods'] as $m) {
        $k = sanitize_key((string) $m);
        if ($k === '') $k = 'fallback_default';
        $summary[$k] = isset($summary[$k]) ? ((int) $summary[$k] + 1) : 1;
    }
    $report['assignment_methods_summary'] = $summary;
    unset($report['assignment_methods']);
    update_option('hw_story_tag_taxonomy_version', $taxonomy_version, true);
    if (function_exists('hw_boot_flag_set')) {
        hw_boot_flag_set('story_tag_taxonomy_version', $taxonomy_version);
    }
    update_option('hw_story_tag_category_report', $report, false);
    return $report;
}

/**
 * Deterministic category assignment for future user-created/imported story tags.
 */
function hw_story_tag_assign_category_on_term_change($term_id, $tt_id = 0) {
    $term_id = absint($term_id);
    if ($term_id <= 0 || !taxonomy_exists('story_tag')) return;
    $term = get_term($term_id, 'story_tag');
    if (!$term instanceof WP_Term || is_wp_error($term)) return;
    $taxonomy_version = function_exists('hw_boot_flag_get')
        ? (int) hw_boot_flag_get('story_tag_taxonomy_version', 'hw_story_tag_taxonomy_version', 3)
        : (int) get_option('hw_story_tag_taxonomy_version', 3);
    if ($taxonomy_version <= 0) $taxonomy_version = 4;
    $locked = (int) get_term_meta($term_id, 'hw_story_tag_category_locked', true) === 1;
    $cats = hw_story_tag_category_defs();
    $resolved = hw_story_tag_resolve_canonical_category((string) $term->name, (string) $term->slug);
    $target = (string) ($resolved['category'] ?? 'theme');
    if (!isset($cats[$target])) $target = 'theme';
    if (!$locked) {
        update_term_meta($term_id, 'hw_story_tag_category', $target);
    }
    update_term_meta($term_id, 'hw_story_tag_assignment_method', $locked ? 'admin_locked' : (string) ($resolved['assignment_method'] ?? 'fallback_default'));
    update_term_meta($term_id, 'hw_story_tag_ambiguous', !empty($resolved['ambiguous']) ? 1 : 0);
    update_term_meta($term_id, 'hw_story_tag_candidate_categories', wp_json_encode(array_values((array) ($resolved['candidate_categories'] ?? []))));
    update_term_meta($term_id, 'hw_story_tag_needs_review', !empty($resolved['needs_review']) ? 1 : 0);
    update_term_meta($term_id, 'hw_story_tag_processed_version', $taxonomy_version);
}
add_action('created_story_tag', 'hw_story_tag_assign_category_on_term_change', 20, 2);
add_action('edited_story_tag', 'hw_story_tag_assign_category_on_term_change', 20, 2);

add_action('init', static function () {
    if (is_admin() || (defined('WP_INSTALLING') && WP_INSTALLING)) {
        return;
    }
    // v4: force reseed after live sites stored version while story_tag taxonomy was missing.
    $target_version = 4;
    $v = function_exists('hw_boot_flag_get')
        ? (int) hw_boot_flag_get('story_tag_taxonomy_version', 'hw_story_tag_taxonomy_version', 0)
        : (int) get_option('hw_story_tag_taxonomy_version', 0);
    if ($v >= $target_version) {
        return;
    }
    $report = hw_story_tag_audit_and_seed_categories();
    if (!empty($report['taxonomy_missing'])) {
        return;
    }
    update_option('hw_story_tag_category_seed_version', $target_version, true);
    if (function_exists('hw_boot_flag_set')) {
        hw_boot_flag_set('story_tag_taxonomy_version', $target_version);
    }
    delete_transient('hw_explore_filter_schema_v1');
    delete_transient('hw_explore_filter_schema_v2');
}, 26);

function hw_story_compute_updates_per_week($story_id, $window_days = 60) {
    $story_id = absint($story_id);
    $window_days = max(30, (int) $window_days);
    if ($story_id <= 0) {
        return 0.0;
    }
    $after = gmdate('Y-m-d H:i:s', time() - ($window_days * DAY_IN_SECONDS));
    $chapter_ids = get_posts([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'fields' => 'ids',
        'posts_per_page' => 250,
        'orderby' => 'date',
        'order' => 'DESC',
        'date_query' => [[
            'column' => 'post_date_gmt',
            'after' => $after,
            'inclusive' => true,
        ]],
        'meta_query' => [[
            'key' => 'story',
            'value' => $story_id,
            'compare' => '=',
        ]],
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);
    $count = count(array_filter(array_map('absint', (array) $chapter_ids)));
    $per_week = $count > 0 ? ((float) $count / max(1.0, ((float) $window_days / 7.0))) : 0.0;
    return round($per_week, 2);
}

function hw_story_sync_update_frequency_meta($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0) {
        return;
    }
    $updates_per_week = hw_story_compute_updates_per_week($story_id, 60);
    update_post_meta($story_id, 'hw_updates_per_week', $updates_per_week);
    $last = hw_home_get_latest_published_chapter_row($story_id);
    $last_ts = $last ? (int) ($last['ts'] ?? 0) : 0;
    update_post_meta($story_id, 'hw_last_updated_ts', $last_ts > 0 ? $last_ts : (int) get_post_modified_time('U', true, $story_id));
}

function hw_story_sync_update_frequency_on_chapter_save($post_id, $post, $update) {
    if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
        return;
    }
    if (!$post instanceof WP_Post || $post->post_type !== 'chapter') {
        return;
    }
    $story_id = (int) get_post_meta($post_id, 'story', true);
    if ($story_id <= 0 && $post->post_parent > 0 && get_post_type($post->post_parent) === 'story') {
        $story_id = (int) $post->post_parent;
    }
    if ($story_id > 0) {
        hw_story_sync_update_frequency_meta($story_id);
    }
}
add_action('save_post_chapter', 'hw_story_sync_update_frequency_on_chapter_save', 40, 3);

function hw_story_sync_update_frequency_on_story_save($post_id, $post, $update) {
    if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
        return;
    }
    if (!$post instanceof WP_Post || $post->post_type !== 'story') {
        return;
    }
    hw_story_sync_update_frequency_meta((int) $post_id);
}
add_action('save_post_story', 'hw_story_sync_update_frequency_on_story_save', 40, 3);
