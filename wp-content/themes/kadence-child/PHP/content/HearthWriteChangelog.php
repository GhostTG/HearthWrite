<?php
/**
 * HearthWrite Changelog — "What's New" timeline CPT + auto-linked Shipped suggestions.
 *
 * Shortcode: [hearthwrite_changelog]
 * Route: /changelog/
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_CHANGELOG_CPT')) {
    define('HW_CHANGELOG_CPT', 'hw_changelog');
}

if (!function_exists('hw_changelog_categories')) {
    /**
     * @return array<string, string>
     */
    function hw_changelog_categories() {
        return [
            'feature' => __('New feature', 'default'),
            'improvement' => __('Improvement', 'default'),
            'fix' => __('Bug fix', 'default'),
            'community' => __('Community', 'default'),
        ];
    }
}

if (!function_exists('hw_changelog_register')) {
    function hw_changelog_register() {
        register_post_type(HW_CHANGELOG_CPT, [
            'labels' => [
                'name' => __('Changelog', 'default'),
                'singular_name' => __('Changelog Entry', 'default'),
                'add_new_item' => __('Add Changelog Entry', 'default'),
                'edit_item' => __('Edit Changelog Entry', 'default'),
                'search_items' => __('Search Changelog', 'default'),
            ],
            'public' => true,
            'show_ui' => true,
            'show_in_menu' => true,
            'menu_icon' => 'dashicons-megaphone',
            'menu_position' => 27,
            'has_archive' => false,
            'rewrite' => ['slug' => 'changelog/entry', 'with_front' => false],
            'supports' => ['title', 'editor', 'excerpt'],
            'show_in_rest' => true,
            'exclude_from_search' => false,
            'publicly_queryable' => true,
            'capability_type' => 'post',
            'map_meta_cap' => true,
        ]);

        foreach (['hw_changelog_version', 'hw_changelog_category', 'hw_changelog_suggestion_ids'] as $meta_key) {
            register_post_meta(HW_CHANGELOG_CPT, $meta_key, [
                'type' => 'string',
                'single' => true,
                'show_in_rest' => true,
                'auth_callback' => static function () {
                    return current_user_can('edit_others_posts');
                },
            ]);
        }
    }
}
add_action('init', 'hw_changelog_register', 9);

if (!function_exists('hw_changelog_url')) {
    function hw_changelog_url() {
        return function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('changelog', '/changelog/')
            : home_url('/changelog/');
    }
}

if (!function_exists('hw_changelog_is_page')) {
    function hw_changelog_is_page() {
        if (is_admin()) {
            return false;
        }
        if (is_singular(HW_CHANGELOG_CPT)) {
            return true;
        }
        if (is_singular('page')) {
            $post = get_queried_object();
            if ($post instanceof WP_Post && (
                $post->post_name === 'changelog'
                || has_shortcode((string) $post->post_content, 'hearthwrite_changelog')
            )) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_changelog_ensure_page')) {
    function hw_changelog_ensure_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $stored_id = (int) get_option('hw_changelog_page_id', 0);
        if ($stored_id > 0 && get_post_status($stored_id)) {
            return;
        }
        $existing = get_page_by_path('changelog', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_changelog')) {
                wp_update_post([
                    'ID' => $existing->ID,
                    'post_content' => '[hearthwrite_changelog]',
                ]);
            }
            update_option('hw_changelog_page_id', (int) $existing->ID, false);
            return;
        }
        $page_id = wp_insert_post([
            'post_title' => __("What's New", 'default'),
            'post_name' => 'changelog',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_changelog]',
        ], true);
        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_changelog_page_id', (int) $page_id, false);
        }
    }
}
add_action('init', 'hw_changelog_ensure_page', 15);

add_filter('body_class', static function ($classes) {
    if (hw_changelog_is_page()) {
        $classes[] = 'hw-changelog-page';
        $classes[] = 'hw-guidebook-page';
    }
    return $classes;
});

add_action('add_meta_boxes', static function () {
    add_meta_box(
        'hw_changelog_details',
        __('Release details', 'default'),
        static function ($post) {
            $version = (string) get_post_meta($post->ID, 'hw_changelog_version', true);
            $category = (string) get_post_meta($post->ID, 'hw_changelog_category', true);
            if ($category === '') {
                $category = 'feature';
            }
            $sugs = (string) get_post_meta($post->ID, 'hw_changelog_suggestion_ids', true);
            wp_nonce_field('hw_changelog_details', 'hw_changelog_details_nonce');
            echo '<p><label><strong>' . esc_html__('Version / Release tag', 'default') . '</strong><br />';
            echo '<input type="text" class="widefat" name="hw_changelog_version" value="' . esc_attr($version) . '" placeholder="e.g. v2.4" /></label></p>';
            echo '<p><label><strong>' . esc_html__('Category', 'default') . '</strong><br />';
            echo '<select name="hw_changelog_category">';
            foreach (hw_changelog_categories() as $slug => $label) {
                echo '<option value="' . esc_attr($slug) . '" ' . selected($category, $slug, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select></label></p>';
            echo '<p><label><strong>' . esc_html__('Linked Suggestion #IDs (comma-separated)', 'default') . '</strong><br />';
            echo '<input type="text" class="widefat" name="hw_changelog_suggestion_ids" value="' . esc_attr($sugs) . '" placeholder="e.g. 12, 45" /></label></p>';
        },
        HW_CHANGELOG_CPT,
        'side'
    );
});

add_action('save_post_' . HW_CHANGELOG_CPT, static function ($post_id) {
    if (!isset($_POST['hw_changelog_details_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['hw_changelog_details_nonce'])), 'hw_changelog_details')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }
    $version = isset($_POST['hw_changelog_version']) ? sanitize_text_field(wp_unslash((string) $_POST['hw_changelog_version'])) : '';
    $category = isset($_POST['hw_changelog_category']) ? sanitize_key(wp_unslash((string) $_POST['hw_changelog_category'])) : 'feature';
    if (!array_key_exists($category, hw_changelog_categories())) {
        $category = 'feature';
    }
    $raw_ids = isset($_POST['hw_changelog_suggestion_ids']) ? sanitize_text_field(wp_unslash((string) $_POST['hw_changelog_suggestion_ids'])) : '';
    $clean_ids = hw_changelog_parse_suggestion_ids($raw_ids);
    update_post_meta($post_id, 'hw_changelog_version', $version);
    update_post_meta($post_id, 'hw_changelog_category', $category);
    update_post_meta($post_id, 'hw_changelog_suggestion_ids', implode(',', $clean_ids));
    delete_transient('hw_changelog_latest_ts');
});

add_action('transition_post_status', static function ($new, $old, $post) {
    if ($post instanceof WP_Post && $post->post_type === HW_CHANGELOG_CPT && $new !== $old) {
        delete_transient('hw_changelog_latest_ts');
    }
}, 20, 3);

if (!function_exists('hw_changelog_parse_suggestion_ids')) {
    /**
     * Parse a comma/space-separated string of suggestion IDs into unique positive ints.
     *
     * @param string $raw
     * @return list<int>
     */
    function hw_changelog_parse_suggestion_ids($raw) {
        $parts = preg_split('/[\s,#]+/', (string) $raw) ?: [];
        $ids = [];
        foreach ($parts as $p) {
            $id = absint($p);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }
}

if (!function_exists('hw_changelog_shipped_suggestions')) {
    /**
     * Fetch Shipped suggestions to auto-link on /changelog/.
     *
     * @param int $limit
     * @return list<array<string,mixed>>
     */
    function hw_changelog_shipped_suggestions($limit = 20) {
        $limit = max(1, min(50, (int) $limit));
        if (function_exists('hw_suggestions_query_topics')) {
            $res = hw_suggestions_query_topics([
                'status' => 'shipped',
                'sort' => 'new',
                'per_page' => $limit,
                'page' => 1,
            ]);
            return is_array($res['items'] ?? null) ? $res['items'] : [];
        }
        return [];
    }
}

if (!function_exists('hw_changelog_latest_timestamp')) {
    /**
     * Unix timestamp of the most recent published changelog entry or shipped suggestion.
     *
     * @return int
     */
    function hw_changelog_latest_timestamp() {
        $cached = get_transient('hw_changelog_latest_ts');
        if ($cached !== false) {
            return max(0, (int) $cached);
        }
        $latest = 0;

        if (post_type_exists(HW_CHANGELOG_CPT)) {
            $posts = get_posts([
                'post_type' => HW_CHANGELOG_CPT,
                'post_status' => 'publish',
                'posts_per_page' => 1,
                'orderby' => 'date',
                'order' => 'DESC',
                'no_found_rows' => true,
            ]);
            if (!empty($posts[0]) && $posts[0] instanceof WP_Post) {
                $ts = strtotime((string) ($posts[0]->post_date_gmt ?: $posts[0]->post_date));
                if ($ts && $ts > $latest) {
                    $latest = (int) $ts;
                }
            }
        }

        if (function_exists('hw_suggestions_meta_table') && function_exists('hw_suggestions_meta_table_exists') && hw_suggestions_meta_table_exists()) {
            global $wpdb;
            $t = hw_suggestions_meta_table();
            $shipped_at = $wpdb->get_var($wpdb->prepare(
                "SELECT MAX(COALESCE(staff_updated_at, updated_at)) FROM %i WHERE roadmap_status = 'shipped'",
                $t
            ));
            if (is_string($shipped_at) && $shipped_at !== '') {
                $ts = strtotime($shipped_at);
                if ($ts && $ts > $latest) {
                    $latest = (int) $ts;
                }
            }
        }

        set_transient('hw_changelog_latest_ts', $latest, 15 * MINUTE_IN_SECONDS);
        return $latest;
    }
}

if (!function_exists('hw_changelog_has_unread')) {
    /**
     * Pure-capable check: true when there is a newer changelog/shipped release than user last saw.
     *
     * @param int      $user_id
     * @param int|null $latest_ts Optional override for unit testing.
     * @param int|null $last_seen Optional override for unit testing.
     * @return bool
     */
    function hw_changelog_has_unread($user_id = 0, $latest_ts = null, $last_seen = null) {
        $latest = $latest_ts !== null ? max(0, (int) $latest_ts) : hw_changelog_latest_timestamp();
        if ($latest <= 0) {
            return false;
        }
        if ($last_seen !== null) {
            return (int) $last_seen < $latest;
        }
        $uid = absint($user_id) > 0 ? absint($user_id) : (function_exists('get_current_user_id') ? (int) get_current_user_id() : 0);
        if ($uid <= 0) {
            return false;
        }
        $seen = (int) get_user_meta($uid, 'hw_changelog_last_seen', true);
        return $seen < $latest;
    }
}

if (!function_exists('hw_changelog_mark_seen')) {
    function hw_changelog_mark_seen($user_id = 0) {
        $uid = absint($user_id) > 0 ? absint($user_id) : get_current_user_id();
        if ($uid <= 0) {
            return;
        }
        $ts = max(time(), hw_changelog_latest_timestamp());
        update_user_meta($uid, 'hw_changelog_last_seen', $ts);
    }
}

add_action('rest_api_init', static function () {
    register_rest_route('hw/v1', '/changelog/seen', [
        'methods' => 'POST',
        'permission_callback' => static function (WP_REST_Request $req) {
            if (!is_user_logged_in()) {
                return false;
            }
            $wp_nonce = (string) $req->get_header('X-WP-Nonce');
            if ($wp_nonce !== '' && wp_verify_nonce($wp_nonce, 'wp_rest')) {
                return true;
            }
            $nonce = (string) ($req->get_header('X-HW-Nonce') ?: $req->get_param('nonce'));
            return $nonce !== '' && (bool) wp_verify_nonce($nonce, 'hw_story_nonce');
        },
        'callback' => static function () {
            hw_changelog_mark_seen(get_current_user_id());
            return rest_ensure_response(['ok' => true, 'unread' => false]);
        },
    ]);
});

if (!function_exists('hw_changelog_enqueue_assets')) {
    function hw_changelog_enqueue_assets() {
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = trailingslashit($dir) . 'CSS/HearthWriteGuidebook.css';
        if (is_readable($css) && !wp_style_is('kchw-hw-guidebook', 'enqueued')) {
            $deps = wp_style_is('kchw-hw-frontend-tokens', 'registered') || wp_style_is('kchw-hw-frontend-tokens', 'enqueued')
                ? ['kchw-hw-frontend-tokens']
                : [];
            wp_enqueue_style('kchw-hw-guidebook', trailingslashit($uri) . 'CSS/HearthWriteGuidebook.css', $deps, (string) filemtime($css));
        }
    }
}
add_action('wp_enqueue_scripts', static function () {
    if (hw_changelog_is_page()) {
        hw_changelog_enqueue_assets();
    }
}, 41);

if (!function_exists('hw_changelog_shortcode')) {
    function hw_changelog_shortcode() {
        hw_changelog_enqueue_assets();
        $logged_in = is_user_logged_in();
        $seen_url = $logged_in ? rest_url('hw/v1/changelog/seen') : '';
        $rest_nonce = $logged_in ? wp_create_nonce('wp_rest') : '';

        $entries = post_type_exists(HW_CHANGELOG_CPT)
            ? get_posts([
                'post_type' => HW_CHANGELOG_CPT,
                'post_status' => 'publish',
                'posts_per_page' => 30,
                'orderby' => 'date',
                'order' => 'DESC',
                'no_found_rows' => true,
            ])
            : [];

        $shipped = hw_changelog_shipped_suggestions(24);
        $categories = hw_changelog_categories();
        $suggestions_url = function_exists('hw_suggestions_home_url') ? hw_suggestions_home_url() : home_url('/suggestions/');
        $guidebook_url = function_exists('hw_guidebook_home_url') ? hw_guidebook_home_url() : home_url('/guidebook/');

        ob_start();
        ?>
        <div class="hw-gb hw-changelog" data-hw-changelog<?php if ($logged_in) : ?> data-hw-changelog-seen-url="<?php echo esc_url($seen_url); ?>" data-hw-rest-nonce="<?php echo esc_attr($rest_nonce); ?>"<?php endif; ?>>
            <header class="hw-gb-hero hw-changelog__hero">
                <div>
                    <h1 class="hw-gb-hero__title"><?php esc_html_e("What's New", 'default'); ?></h1>
                    <p class="hw-changelog__lede"><?php esc_html_e('Recent HearthWrite releases, improvements, and community suggestions that have shipped.', 'default'); ?></p>
                </div>
                <div class="hw-changelog__hero-actions">
                    <a class="cbtn pri" href="<?php echo esc_url($suggestions_url); ?>"><?php esc_html_e('Suggest a feature', 'default'); ?></a>
                    <a class="cbtn" href="<?php echo esc_url($guidebook_url); ?>"><?php esc_html_e('Guidebook', 'default'); ?></a>
                </div>
            </header>

            <div class="hw-changelog__grid">
                <section class="hw-changelog__timeline" aria-label="<?php esc_attr_e('Release notes', 'default'); ?>">
                    <h2 class="hw-changelog__section-title"><?php esc_html_e('Release notes', 'default'); ?></h2>
                    <?php if (empty($entries)) : ?>
                        <div class="md-slab hw-changelog__empty">
                            <p><?php esc_html_e('Platform release notes will appear here as new updates roll out. Check out shipped community suggestions on the right!', 'default'); ?></p>
                        </div>
                    <?php else : ?>
                        <ol class="hw-changelog__list">
                            <?php foreach ($entries as $entry) :
                                if (!$entry instanceof WP_Post) {
                                    continue;
                                }
                                $version = trim((string) get_post_meta($entry->ID, 'hw_changelog_version', true));
                                $cat_slug = sanitize_key((string) get_post_meta($entry->ID, 'hw_changelog_category', true));
                                $cat_label = (string) ($categories[$cat_slug] ?? $categories['feature']);
                                $linked_ids = hw_changelog_parse_suggestion_ids((string) get_post_meta($entry->ID, 'hw_changelog_suggestion_ids', true));
                                $body_html = function_exists('hw_guidebook_format_body_html')
                                    ? hw_guidebook_format_body_html((string) $entry->post_content)
                                    : wp_kses_post(wpautop((string) $entry->post_content));
                                ?>
                                <li class="md-slab hw-changelog__entry">
                                    <header class="hw-changelog__entry-head">
                                        <div class="hw-changelog__badges">
                                            <?php if ($version !== '') : ?>
                                                <span class="hw-changelog__version"><?php echo esc_html($version); ?></span>
                                            <?php endif; ?>
                                            <span class="hw-changelog__cat hw-changelog__cat--<?php echo esc_attr($cat_slug ?: 'feature'); ?>"><?php echo esc_html($cat_label); ?></span>
                                        </div>
                                        <time class="hw-changelog__date" datetime="<?php echo esc_attr(get_the_date('c', $entry)); ?>">
                                            <?php echo esc_html(get_the_date('', $entry)); ?>
                                        </time>
                                    </header>
                                    <h3 class="hw-changelog__entry-title"><?php echo esc_html(get_the_title($entry)); ?></h3>
                                    <div class="hw-changelog__entry-body prose">
                                        <?php echo $body_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    </div>
                                    <?php if (!empty($linked_ids)) : ?>
                                        <footer class="hw-changelog__linked">
                                            <span><?php esc_html_e('Shipped suggestions:', 'default'); ?></span>
                                            <?php foreach ($linked_ids as $sid) :
                                                $stopic = function_exists('hw_community_get_topic') ? hw_community_get_topic($sid) : null;
                                                $surl = function_exists('hw_suggestions_topic_url') ? hw_suggestions_topic_url($sid) : add_query_arg('hw_topic', $sid, $suggestions_url);
                                                $stitle = is_array($stopic) && !empty($stopic['title']) ? (string) $stopic['title'] : sprintf(__('Suggestion #%d', 'default'), $sid);
                                                ?>
                                                <a class="hw-changelog__sug-chip" href="<?php echo esc_url($surl); ?>">#<?php echo esc_html((string) $sid); ?> <?php echo esc_html($stitle); ?></a>
                                            <?php endforeach; ?>
                                        </footer>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                </section>

                <aside class="hw-changelog__shipped" aria-label="<?php esc_attr_e('Shipped community suggestions', 'default'); ?>">
                    <div class="md-slab hw-changelog__shipped-card">
                        <header class="hw-changelog__shipped-head">
                            <h2><?php esc_html_e('Shipped from Suggestions', 'default'); ?></h2>
                            <a href="<?php echo esc_url(add_query_arg('hw_roadmap', 'shipped', $suggestions_url)); ?>"><?php esc_html_e('View all', 'default'); ?></a>
                        </header>
                        <?php if (empty($shipped)) : ?>
                            <p class="hw-changelog__empty-note"><?php esc_html_e('Suggestions marked Shipped by staff automatically appear here.', 'default'); ?></p>
                        <?php else : ?>
                            <ul class="hw-changelog__shipped-list">
                                <?php foreach ($shipped as $item) :
                                    $item_url = !empty($item['url']) ? (string) $item['url'] : add_query_arg('hw_topic', (int) $item['id'], $suggestions_url);
                                    $staff_note = trim((string) ($item['staff_note'] ?? ''));
                                    ?>
                                    <li class="md-well hw-changelog__shipped-item">
                                        <a class="hw-changelog__shipped-link" href="<?php echo esc_url($item_url); ?>">
                                            <strong><?php echo esc_html((string) ($item['title'] ?? '')); ?></strong>
                                            <span class="hw-changelog__shipped-meta">
                                                <span class="hw-changelog__shipped-pill"><?php esc_html_e('Shipped', 'default'); ?></span>
                                                <span><?php echo esc_html(sprintf(_n('%d vote', '%d votes', (int) ($item['score'] ?? 0), 'default'), (int) ($item['score'] ?? 0))); ?></span>
                                            </span>
                                        </a>
                                        <?php if ($staff_note !== '') : ?>
                                            <p class="hw-changelog__shipped-note"><?php echo esc_html(wp_html_excerpt(wp_strip_all_tags($staff_note), 120, '…')); ?></p>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </aside>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_changelog', 'hw_changelog_shortcode');

/**
 * Subtle "What's New" link + "New" unread dot in the user account dropdown & More menu.
 * Progressive enhancement so HearthWriteGlobalNav.php stays untouched.
 */
add_action('wp_footer', static function () {
    if (is_admin()) {
        return;
    }
    if (function_exists('hw_global_nav_should_render') && !hw_global_nav_should_render()) {
        return;
    }
    $uid = get_current_user_id();
    $unread = $uid > 0 && hw_changelog_has_unread($uid);
    $url = hw_changelog_url();
    $label = __("What's New", 'default');
    $sub = __('Recent updates & shipped ideas', 'default');
    $new_badge = __('New', 'default');
    ?>
    <script>
    (function () {
      var url = <?php echo wp_json_encode($url, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
      var label = <?php echo wp_json_encode($label, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
      var sub = <?php echo wp_json_encode($sub, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
      var badge = <?php echo wp_json_encode($new_badge, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
      var unread = <?php echo $unread ? 'true' : 'false'; ?>;
      function mount() {
        var accBody = document.querySelector('#hw-global-nav-account-menu .wnav-flyout-body');
        if (accBody && !accBody.querySelector('[data-hw-changelog-nav]')) {
          var a = document.createElement('a');
          a.className = 'wnav-acc-link';
          a.href = url;
          a.setAttribute('role', 'menuitem');
          a.setAttribute('data-hw-changelog-nav', '1');
          var wrap = document.createElement('span');
          var strong = document.createElement('strong');
          strong.textContent = label;
          if (unread) {
            var pill = document.createElement('span');
            pill.className = 'hw-changelog-nav-pill';
            pill.textContent = badge;
            pill.style.cssText = 'display:inline-flex;align-items:center;margin-left:6px;padding:2px 7px;border-radius:var(--hw-radius-pill,999px);background:var(--pri-shine);color:var(--pri-ink);font:700 10px/1 var(--ui);vertical-align:middle;';
            strong.appendChild(pill);
          }
          var small = document.createElement('small');
          small.textContent = sub;
          wrap.appendChild(strong);
          wrap.appendChild(small);
          a.appendChild(wrap);
          var foot = accBody.querySelector('.wnav-acc-foot');
          if (foot && foot.previousElementSibling) {
            accBody.insertBefore(a, foot.previousElementSibling);
          } else {
            accBody.appendChild(a);
          }
          if (unread) {
            var avBtn = document.querySelector('[data-hw-nav-account-toggle]');
            if (avBtn && !avBtn.querySelector('[data-hw-changelog-dot]')) {
              avBtn.style.position = avBtn.style.position || 'relative';
              var dot = document.createElement('span');
              dot.setAttribute('data-hw-changelog-dot', '1');
              dot.setAttribute('aria-hidden', 'true');
              dot.style.cssText = 'position:absolute;top:1px;right:1px;width:8px;height:8px;border-radius:var(--hw-radius-pill,999px);background:var(--flame);box-shadow:0 0 0 2px var(--room);pointer-events:none;';
              avBtn.appendChild(dot);
            }
          }
        }
        var moreBody = document.querySelector('[aria-label="More"] .wnav-flyout-body');
        if (moreBody && !moreBody.querySelector('[data-hw-changelog-nav]')) {
          var ma = document.createElement('a');
          ma.href = url;
          ma.setAttribute('role', 'menuitem');
          ma.setAttribute('data-hw-changelog-nav', '1');
          ma.textContent = label;
          var rule = moreBody.querySelector('.wnav-flyout-rule');
          if (rule) moreBody.insertBefore(ma, rule);
          else moreBody.appendChild(ma);
        }
        var pageEl = document.querySelector('[data-hw-changelog][data-hw-changelog-seen-url]');
        if (pageEl && typeof window.fetch === 'function') {
          var seenUrl = pageEl.getAttribute('data-hw-changelog-seen-url') || '';
          var restNonce = pageEl.getAttribute('data-hw-rest-nonce') || '';
          if (seenUrl && restNonce) {
            fetch(seenUrl, {
              method: 'POST',
              credentials: 'same-origin',
              headers: { 'X-WP-Nonce': restNonce },
              keepalive: true
            }).then(function (r) {
              if (!r || !r.ok) return;
              document.querySelectorAll('[data-hw-changelog-dot], .hw-changelog-nav-pill').forEach(function (el) {
                if (el && el.parentNode) el.parentNode.removeChild(el);
              });
            }).catch(function () {});
          }
        }
      }
      if (document.readyState !== 'loading') mount();
      else document.addEventListener('DOMContentLoaded', mount);
    })();
    </script>
    <?php
}, 35);
