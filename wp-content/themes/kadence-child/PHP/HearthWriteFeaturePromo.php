<?php
/**
 * HearthWrite Feature Promo — sitewide clay strip + contextual discovery CTAs.
 *
 * Strip: one rotating, dismissible promo below global nav (non-homepage when Arena band active).
 * Contextual: themed empty-state blocks on Library + Author Dashboard.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_feature_promo_urls')) {
    /**
     * @return array<string, string>
     */
    function hw_feature_promo_urls() {
        return function_exists('hw_global_nav_urls') ? hw_global_nav_urls() : [
            'explore' => home_url('/explore/'),
            'collections' => home_url('/collections/'),
            'rankings' => home_url('/collections/'),
            'contests' => home_url('/writing-arena/'),
            'guidebook' => home_url('/guidebook/'),
            'communities' => home_url('/communities/'),
            'library' => home_url('/library/'),
            'studio' => home_url('/studio/'),
            'quest_board' => function_exists('hw_quest_board_url') ? hw_quest_board_url() : home_url('/job-board/'),
            'job_board' => function_exists('hw_quest_board_url') ? hw_quest_board_url() : home_url('/job-board/'),
        ];
    }
}

if (!function_exists('hw_feature_promo_current_slug')) {
    function hw_feature_promo_current_slug() {
        if (is_front_page()) {
            return 'home';
        }
        if (!is_singular('page')) {
            return '';
        }
        $post = get_queried_object();
        return ($post instanceof WP_Post) ? (string) $post->post_name : '';
    }
}

if (!function_exists('hw_feature_promo_strip_catalog')) {
    /**
     * Rotating sitewide promos (one per eligible page view).
     *
     * @return list<array<string, mixed>>
     */
    function hw_feature_promo_strip_catalog() {
        $urls = hw_feature_promo_urls();
        $catalog = [];

        $arena_card = function_exists('hw_arena_get_homepage_card') ? hw_arena_get_homepage_card() : null;
        if (is_array($arena_card) && !empty($arena_card['has_active'])) {
            $catalog[] = [
                'id' => 'arena',
                'page_slug' => 'writing-arena',
                'kicker' => __('Weekly Prompts', 'default'),
                'title' => (string) ($arena_card['title'] ?? __('This week’s invitation', 'default')),
                'desc' => (string) ($arena_card['excerpt'] ?? __('Write to the prompt and share with the community.', 'default')),
                'cta' => __('Join the prompt', 'default'),
                'url' => (string) ($arena_card['url'] ?? $urls['contests']),
                'meta' => (string) ($arena_card['time_remaining'] ?? ''),
            ];
        } else {
            $catalog[] = [
                'id' => 'arena',
                'page_slug' => 'writing-arena',
                'kicker' => __('Weekly Prompts', 'default'),
                'title' => __('Write to this week’s invitation', 'default'),
                'desc' => __('Short-form practice on Weekly Prompts — no serial required.', 'default'),
                'cta' => __('See prompts', 'default'),
                'url' => $urls['contests'],
                'meta' => '',
            ];
        }

        $catalog[] = [
            'id' => 'collections',
            'page_slug' => 'collections',
            'kicker' => __('Collections', 'default'),
            'title' => __('See what’s rising on Hearthwrite', 'default'),
            'desc' => __('Curated shelves, popular lists, and momentum boards updated from discovery snapshots.', 'default'),
            'cta' => __('Browse collections', 'default'),
            'url' => $urls['collections'] ?? $urls['rankings'] ?? home_url('/collections/'),
            'meta' => '',
        ];

        $catalog[] = [
            'id' => 'guidebook',
            'page_slug' => 'guidebook',
            'kicker' => __('Guidebook', 'default'),
            'title' => __('Learn how Hearthwrite works', 'default'),
            'desc' => __('Reading, writing, progression, and community — explained in one calm reference hub.', 'default'),
            'cta' => __('Open guidebook', 'default'),
            'url' => $urls['guidebook'],
            'meta' => '',
        ];

        $catalog[] = [
            'id' => 'job-board',
            'page_slug' => 'job-board',
            'kicker' => __('Job Board', 'default'),
            'title' => __('Open jobs from the community', 'default'),
            'desc' => __('Claim official jobs — read, comment, publish — and earn dual-track XP. Peer jobs arrive with Embers.', 'default'),
            'cta' => __('View Job Board', 'default'),
            'url' => function_exists('hw_quest_board_url') ? hw_quest_board_url() : home_url('/job-board/'),
            'exclude_on' => ['job-board', 'quest-board'],
            'meta' => '',
        ];

        $catalog[] = [
            'id' => 'communities',
            'page_slug' => 'communities',
            'kicker' => __('Communities', 'default'),
            'title' => __('Find your genre corner', 'default'),
            'desc' => __('Story and genre communities for discussion, discovery, and shared shelves.', 'default'),
            'cta' => __('Browse communities', 'default'),
            'url' => $urls['communities'],
            'meta' => '',
        ];

        if (is_user_logged_in()) {
            $catalog[] = [
                'id' => 'library',
                'page_slug' => 'library',
                'kicker' => __('Library', 'default'),
                'title' => __('Your shelves remember where you left off', 'default'),
                'desc' => __('Continue reading, track progress, and organize want-to-read lists in one place.', 'default'),
                'cta' => __('Open library', 'default'),
                'url' => $urls['library'],
                'meta' => '',
            ];
        } else {
            $catalog[] = [
                'id' => 'explore',
                'page_slug' => 'explore',
                'kicker' => __('Explore', 'default'),
                'title' => __('Discover your next serial', 'default'),
                'desc' => __('Browse by genre, mood, and momentum — curated from the nightly discovery snapshot.', 'default'),
                'cta' => __('Explore stories', 'default'),
                'url' => $urls['explore'],
                'meta' => '',
            ];
        }

        return apply_filters('hw_feature_promo_strip_catalog', $catalog);
    }
}

if (!function_exists('hw_feature_promo_contextual_catalog')) {
    /**
     * @return array<string, array<string, mixed>>
     */
    function hw_feature_promo_contextual_catalog() {
        $urls = hw_feature_promo_urls();
        $new_story = function_exists('hw_author_dashboard_new_story_url')
            ? hw_author_dashboard_new_story_url(get_current_user_id())
            : add_query_arg(['hw_dashboard' => 'create-story'], $urls['studio']);

        return apply_filters('hw_feature_promo_contextual_catalog', [
            'library_continue_empty' => [
                'kicker' => __('Start your shelf', 'default'),
                'title' => __('Nothing in progress yet', 'default'),
                'desc' => __('Open a chapter from Explore, or warm up with a Weekly Prompt — your continue shelf lights up automatically.', 'default'),
                'links' => [
                    [
                        'label' => __('Explore stories', 'default'),
                        'url' => $urls['explore'],
                        'primary' => true,
                    ],
                    [
                        'label' => __('Weekly Prompts', 'default'),
                        'url' => $urls['contests'],
                        'primary' => false,
                    ],
                ],
            ],
            'library_gallery_empty' => [
                'kicker' => __('Build your shelves', 'default'),
                'title' => __('No stories saved yet', 'default'),
                'desc' => __('Follow a serial, mark reading status, or finish a chapter to populate your gallery.', 'default'),
                'links' => [
                    [
                        'label' => __('Explore stories', 'default'),
                        'url' => $urls['explore'],
                        'primary' => true,
                    ],
                    [
                        'label' => __('Browse collections', 'default'),
                        'url' => $urls['collections'] ?? $urls['rankings'] ?? home_url('/collections/'),
                        'primary' => false,
                    ],
                ],
            ],
            'author_no_stories' => [
                'kicker' => __('Studio', 'default'),
                'title' => __('Your catalog starts with one story', 'default'),
                'desc' => __('Publish a serial to unlock performance tracking — or practice voice with a Weekly Prompt first.', 'default'),
                'links' => [
                    [
                        'label' => __('Create a story', 'default'),
                        'url' => $new_story,
                        'primary' => true,
                    ],
                    [
                        'label' => __('Weekly Prompts', 'default'),
                        'url' => $urls['contests'],
                        'primary' => false,
                    ],
                    [
                        'label' => __('Guidebook', 'default'),
                        'url' => $urls['guidebook'],
                        'primary' => false,
                    ],
                ],
            ],
        ]);
    }
}

if (!function_exists('hw_feature_promo_homepage_arena_band_active')) {
    function hw_feature_promo_homepage_arena_band_active() {
        if (!function_exists('hw_homepage_is_bleed_page') || !hw_homepage_is_bleed_page()) {
            return false;
        }
        $card = function_exists('hw_arena_get_homepage_card') ? hw_arena_get_homepage_card() : null;
        return is_array($card) && !empty($card['has_active']);
    }
}

if (!function_exists('hw_feature_promo_eligible_strip_items')) {
    /**
     * @return list<array<string, mixed>>
     */
    function hw_feature_promo_eligible_strip_items() {
        $current = hw_feature_promo_current_slug();
        $items = [];
        foreach (hw_feature_promo_strip_catalog() as $item) {
            $page_slug = (string) ($item['page_slug'] ?? '');
            if ($page_slug !== '' && $page_slug === $current) {
                continue;
            }
            $exclude = isset($item['exclude_on']) && is_array($item['exclude_on']) ? $item['exclude_on'] : [];
            if ($current !== '' && in_array($current, $exclude, true)) {
                continue;
            }
            $items[] = $item;
        }
        return $items;
    }
}

if (!function_exists('hw_feature_promo_pick_strip')) {
    /**
     * @return array<string, mixed>|null
     */
    function hw_feature_promo_pick_strip() {
        $items = hw_feature_promo_eligible_strip_items();
        if ($items === []) {
            return null;
        }
        $seed = (int) gmdate('z') + (int) get_current_user_id();
        $index = $seed % count($items);
        return $items[$index];
    }
}

if (!function_exists('hw_feature_promo_is_editorial_shell')) {
    /**
     * Ivory editorial surfaces already carry discovery chrome — skip the sitewide strip
     * to avoid dark/light flash between navigations.
     */
    function hw_feature_promo_is_editorial_shell() {
        if (function_exists('hw_homepage_is_bleed_page') && hw_homepage_is_bleed_page()) {
            return true;
        }
        if (function_exists('hw_homepage_react_shell_active') && hw_homepage_react_shell_active()) {
            return true;
        }
        if (function_exists('hw_collections_react_shell_active') && hw_collections_react_shell_active()) {
            return true;
        }
        if (function_exists('hw_explore_react_shell_active') && hw_explore_react_shell_active()) {
            return true;
        }
        if (function_exists('hw_library_react_shell_active') && hw_library_react_shell_active()) {
            return true;
        }
        if (function_exists('hw_communities_react_shell_active') && hw_communities_react_shell_active()) {
            return true;
        }
        if (function_exists('hw_settings_is_page') && hw_settings_is_page()) {
            return true;
        }
        if (function_exists('hw_quest_board_request_is_hub') && hw_quest_board_request_is_hub()) {
            return true;
        }
        if (function_exists('hw_author_dashboard_is_studio_page') && hw_author_dashboard_is_studio_page()) {
            return true;
        }
        if (function_exists('hw_profile_is_page') && hw_profile_is_page()) {
            return true;
        }

        $slug = hw_feature_promo_current_slug();
        $editorial = [
            'home',
            'collections',
            'explore',
            'library',
            'communities',
            'profile',
            'settings',
            'studio',
            'job-board',
            'quest-board',
            'writing-arena',
            'guidebook',
            'suggestions',
            'messages',
            'notifications',
            'feed',
        ];
        return $slug !== '' && in_array($slug, $editorial, true);
    }
}

if (!function_exists('hw_feature_promo_should_render_strip')) {
    function hw_feature_promo_should_render_strip() {
        if (!function_exists('hw_global_nav_should_render') || !hw_global_nav_should_render()) {
            return false;
        }
        // Reading surfaces — keep chrome clear of promo banners.
        if (is_singular(['story', 'chapter'])) {
            return false;
        }
        if (hw_feature_promo_homepage_arena_band_active()) {
            return false;
        }
        if (hw_feature_promo_is_editorial_shell()) {
            return false;
        }
        return hw_feature_promo_pick_strip() !== null;
    }
}

if (!function_exists('hw_feature_promo_render_contextual')) {
    /**
     * @param string $slot
     */
    function hw_feature_promo_render_contextual($slot) {
        $catalog = hw_feature_promo_contextual_catalog();
        if (!isset($catalog[$slot]) || !is_array($catalog[$slot])) {
            return '';
        }
        $item = $catalog[$slot];
        $links = (array) ($item['links'] ?? []);
        if ($links === []) {
            return '';
        }

        hw_feature_promo_enqueue_assets(true);

        ob_start();
        ?>
        <aside class="hw-feature-promo-context hw-feature-promo-context--<?php echo esc_attr(sanitize_html_class($slot)); ?>" aria-label="<?php echo esc_attr__('Discover Hearthwrite', 'default'); ?>">
            <?php if (!empty($item['kicker'])) : ?>
                <p class="hw-feature-promo-context__kicker"><?php echo esc_html((string) $item['kicker']); ?></p>
            <?php endif; ?>
            <?php if (!empty($item['title'])) : ?>
                <h3 class="hw-feature-promo-context__title"><?php echo esc_html((string) $item['title']); ?></h3>
            <?php endif; ?>
            <?php if (!empty($item['desc'])) : ?>
                <p class="hw-feature-promo-context__desc"><?php echo esc_html((string) $item['desc']); ?></p>
            <?php endif; ?>
            <div class="hw-feature-promo-context__actions">
                <?php foreach ($links as $link) :
                    if (!is_array($link) || empty($link['url']) || empty($link['label'])) {
                        continue;
                    }
                    $primary = !empty($link['primary']);
                    ?>
                    <a
                        class="hw-feature-promo-context__link<?php echo $primary ? ' is-primary' : ''; ?>"
                        href="<?php echo esc_url((string) $link['url']); ?>"
                    ><?php echo esc_html((string) $link['label']); ?><?php echo $primary ? ' →' : ''; ?></a>
                <?php endforeach; ?>
            </div>
        </aside>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_feature_promo_render_strip')) {
    function hw_feature_promo_render_strip() {
        if (!hw_feature_promo_should_render_strip()) {
            return;
        }

        $promo = hw_feature_promo_pick_strip();
        if (!is_array($promo)) {
            return;
        }

        hw_feature_promo_enqueue_assets(true);

        $id = sanitize_key((string) ($promo['id'] ?? 'feature'));
        ?>
        <div
            class="hw-feature-promo-strip"
            data-hw-feature-promo-strip
            data-hw-feature-promo-id="<?php echo esc_attr($id); ?>"
            role="region"
            aria-label="<?php echo esc_attr__('Featured on Hearthwrite', 'default'); ?>"
        >
            <div class="hw-feature-promo-strip__inner">
                <div class="hw-feature-promo-strip__copy">
                    <?php if (!empty($promo['kicker'])) : ?>
                        <span class="hw-feature-promo-strip__kicker"><?php echo esc_html((string) $promo['kicker']); ?></span>
                    <?php endif; ?>
                    <p class="hw-feature-promo-strip__title"><?php echo esc_html((string) ($promo['title'] ?? '')); ?></p>
                    <?php if (!empty($promo['desc'])) : ?>
                        <p class="hw-feature-promo-strip__desc"><?php echo esc_html((string) $promo['desc']); ?></p>
                    <?php endif; ?>
                </div>
                <div class="hw-feature-promo-strip__actions">
                    <?php if (!empty($promo['meta'])) : ?>
                        <span class="hw-feature-promo-strip__meta"><?php echo esc_html((string) $promo['meta']); ?></span>
                    <?php endif; ?>
                    <?php if (!empty($promo['url']) && !empty($promo['cta'])) : ?>
                        <a class="cbtn pri hw-feature-promo-strip__cta" href="<?php echo esc_url((string) $promo['url']); ?>">
                            <?php echo esc_html((string) $promo['cta']); ?>
                        </a>
                    <?php endif; ?>
                    <button type="button" class="hw-feature-promo-strip__dismiss" data-hw-feature-promo-dismiss aria-label="<?php echo esc_attr__('Dismiss', 'default'); ?>">
                        <span aria-hidden="true">×</span>
                    </button>
                </div>
            </div>
        </div>
        <script>
        (function () {
          try {
            var strip = document.currentScript && document.currentScript.previousElementSibling;
            if (!strip || !strip.getAttribute || !strip.getAttribute('data-hw-feature-promo-strip')) {
              strip = document.querySelector('[data-hw-feature-promo-strip]');
            }
            if (!strip) return;
            var id = strip.getAttribute('data-hw-feature-promo-id') || 'feature';
            var prefix = 'hw_feature_promo_dismiss_';
            var ttl = 14 * 24 * 60 * 60 * 1000;
            var raw = localStorage.getItem(prefix + id);
            var ts = raw ? parseInt(raw, 10) : 0;
            if (ts && !isNaN(ts) && (Date.now() - ts) < ttl) {
              strip.classList.add('is-dismissed');
              if (document.body) document.body.classList.remove('hw-feature-promo-active');
              return;
            }
            strip.classList.add('is-ready');
          } catch (e) { /* private mode */ }
        })();
        </script>
        <?php
    }
}

if (!function_exists('hw_feature_promo_enqueue_assets')) {
    function hw_feature_promo_enqueue_assets($force = false) {
        static $done = false;
        if ($done) {
            return;
        }
        if (!$force && !hw_feature_promo_should_render_strip()) {
            return;
        }

        $tokens_uri = function_exists('kchw_hw_child_asset_uri')
            ? kchw_hw_child_asset_uri('CSS/HearthWriteFrontendTokens.css')
            : get_stylesheet_directory_uri() . '/CSS/HearthWriteFrontendTokens.css';
        $tokens_ver = function_exists('kchw_hw_child_asset_ver')
            ? kchw_hw_child_asset_ver('CSS/HearthWriteFrontendTokens.css')
            : '1.0.0';
        $css_uri = function_exists('kchw_hw_child_asset_uri')
            ? kchw_hw_child_asset_uri('CSS/HearthWriteFeaturePromo.css')
            : get_stylesheet_directory_uri() . '/CSS/HearthWriteFeaturePromo.css';
        $css_ver = function_exists('kchw_hw_child_asset_ver')
            ? kchw_hw_child_asset_ver('CSS/HearthWriteFeaturePromo.css')
            : '1.0.0';
        $js_uri = function_exists('kchw_hw_child_asset_uri')
            ? kchw_hw_child_asset_uri('JS/HearthWriteFeaturePromo.js')
            : get_stylesheet_directory_uri() . '/JS/HearthWriteFeaturePromo.js';
        $js_ver = function_exists('kchw_hw_child_asset_ver')
            ? kchw_hw_child_asset_ver('JS/HearthWriteFeaturePromo.js')
            : '1.0.0';

        if (!wp_style_is('kchw-hw-frontend-tokens', 'enqueued') && !wp_style_is('kchw-hw-frontend-tokens', 'registered')) {
            wp_enqueue_style('kchw-hw-frontend-tokens', $tokens_uri, [], $tokens_ver);
        }
        wp_enqueue_style('kchw-hw-feature-promo', $css_uri, ['kchw-hw-frontend-tokens'], $css_ver);
        wp_enqueue_script('kchw-hw-feature-promo', $js_uri, [], $js_ver, true);
        wp_localize_script('kchw-hw-feature-promo', 'hwFeaturePromo', [
            'dismissDays' => 14,
            'storagePrefix' => 'hw_feature_promo_dismiss_',
        ]);

        $done = true;
    }
}

if (!function_exists('hw_feature_promo_maybe_enqueue')) {
    function hw_feature_promo_maybe_enqueue() {
        if (hw_feature_promo_should_render_strip()) {
            hw_feature_promo_enqueue_assets(true);
            return;
        }

        if (!is_singular('page')) {
            return;
        }
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return;
        }
        $is_library = $post->post_name === 'library' || has_shortcode((string) $post->post_content, 'hearthwrite_library');
        $is_studio = $post->post_name === 'studio' || has_shortcode((string) $post->post_content, 'hearthwrite_author_dashboard');
        if (
            $is_library
            && function_exists('hw_library_react_shell_active')
            && hw_library_react_shell_active()
        ) {
            $is_library = false;
        }
        if ($is_library || $is_studio) {
            hw_feature_promo_enqueue_assets(true);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_feature_promo_maybe_enqueue', 48);

if (!function_exists('hw_feature_promo_body_class')) {
    function hw_feature_promo_body_class($classes) {
        if (hw_feature_promo_should_render_strip()) {
            $classes[] = 'hw-feature-promo-active';
        }
        return $classes;
    }
}
add_filter('body_class', 'hw_feature_promo_body_class');

add_action('kadence_before_header', 'hw_feature_promo_render_strip', 12);
