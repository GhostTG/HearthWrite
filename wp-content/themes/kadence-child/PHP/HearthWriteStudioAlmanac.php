<?php
/**
 * Author's Almanac — Studio-only author literacy over the same hw_guide CPT.
 * Term registry powers dotted glossary links (hover blurb → click topic).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_almanac_term_defs')) {
    /**
     * Headline Studio glossary terms only — do not underline every KPI.
     *
     * @return array<string, array{label:string,blurb:string,guide:string,pillar:string}>
     */
    function hw_almanac_term_defs() {
        // guide slug === registry key — one definition page per term (see Guidebook seed).
        return [
            'fan-score' => [
                'label' => __('Fan Score', 'default'),
                'blurb' => __('Audience devotion 0–100 for this story — not a star rating.', 'default'),
                'guide' => 'fan-score',
                'pillar' => 'analytics',
            ],
            'strong-fan-share' => [
                'label' => __('Strong-fan share', 'default'),
                'blurb' => __('Share of unique readers who count as strong fans. Feeds Fan Score; gated until you have enough readers.', 'default'),
                'guide' => 'strong-fan-share',
                'pillar' => 'analytics',
            ],
            'dedication' => [
                'label' => __('Dedication', 'default'),
                'blurb' => __('Per-reader loyalty badge on community posts — not the story Fan Score.', 'default'),
                'guide' => 'dedication',
                'pillar' => 'analytics',
            ],
            'commons-trust' => [
                'label' => __('Commons trust', 'default'),
                'blurb' => __('How useful you are on the platform (community reputation weighting reviews) — not Dedication and not Fan Score.', 'default'),
                'guide' => 'community-features',
                'pillar' => 'analytics',
            ],
            'momentum' => [
                'label' => __('Momentum', 'default'),
                'blurb' => __('Recent reading heat (~7 days). Backbone of Trending — not lifetime fame.', 'default'),
                'guide' => 'momentum',
                'pillar' => 'analytics',
            ],
            'retention' => [
                'label' => __('Retention', 'default'),
                'blurb' => __('How many readers continue past early chapters.', 'default'),
                'guide' => 'retention',
                'pillar' => 'analytics',
            ],
            'drop-off' => [
                'label' => __('Drop-off', 'default'),
                'blurb' => __('Where readers leave without completing a chapter — ranked by weak completion, not likes.', 'default'),
                'guide' => 'drop-off',
                'pillar' => 'analytics',
            ],
            'consistency' => [
                'label' => __('Consistency', 'default'),
                'blurb' => __('Update cadence score — public replacement for Rising on shelves and Explore.', 'default'),
                'guide' => 'consistency',
                'pillar' => 'analytics',
            ],
            'popular' => [
                'label' => __('Popular', 'default'),
                'blurb' => __('Catalog reach + rating quality, rebuilt on snapshot jobs.', 'default'),
                'guide' => 'popular',
                'pillar' => 'analytics',
            ],
            'hidden-gem' => [
                'label' => __('Hidden Gem', 'default'),
                'blurb' => __('Strong quality/retention with relatively lower absolute reach.', 'default'),
                'guide' => 'hidden-gem',
                'pillar' => 'analytics',
            ],
            'bingeable' => [
                'label' => __('Bingeable', 'default'),
                'blurb' => __('Session depth and continuation — do readers keep going?', 'default'),
                'guide' => 'bingeable',
                'pillar' => 'analytics',
            ],
            'fan-loyalty' => [
                'label' => __('Fan Loyalty', 'default'),
                'blurb' => __('How sticky your audience is (stay and finish). An input to Fan Score.', 'default'),
                'guide' => 'fan-loyalty',
                'pillar' => 'analytics',
            ],
            'fan-strength' => [
                'label' => __('Fan Strength', 'default'),
                'blurb' => __('How intensely readers commit relative to reach. An input to Fan Score.', 'default'),
                'guide' => 'fan-strength',
                'pillar' => 'analytics',
            ],
            'story-health' => [
                'label' => __('Story Health', 'default'),
                'blurb' => __('Pulse status from momentum, retention, and Fan Score — plus publishing checklist signals.', 'default'),
                'guide' => 'story-health',
                'pillar' => 'analytics',
            ],
            'confidence' => [
                'label' => __('Confidence', 'default'),
                'blurb' => __('Why new stories look muted — scores are dampened until readership is large enough.', 'default'),
                'guide' => 'confidence',
                'pillar' => 'analytics',
            ],
            'snapshots' => [
                'label' => __('Snapshots', 'default'),
                'blurb' => __('Precomputed shelves and lists — not a live full-catalog query on every visit.', 'default'),
                'guide' => 'snapshots',
                'pillar' => 'analytics',
            ],
        ];
    }
}

if (!function_exists('hw_almanac_index_chip_keys')) {
    /**
     * Compact index chips — Studio literacy only (not full Lexicon dump).
     *
     * @return list<string>
     */
    function hw_almanac_index_chip_keys() {
        return [
            'fan-score',
            'momentum',
            'retention',
            'drop-off',
            'story-health',
            'fan-loyalty',
            'fan-strength',
            'strong-fan-share',
            'dedication',
            'commons-trust',
            'bingeable',
            'trending',
        ];
    }
}

if (!function_exists('hw_almanac_term')) {
    /**
     * Dotted glossary link: hover blurb, click opens Studio Almanac topic.
     *
     * @param string $key   Registry key from hw_almanac_term_defs().
     * @param string $label Optional visible label override.
     * @return string Safe HTML.
     */
    function hw_almanac_term($key, $label = '') {
        $key = sanitize_key((string) $key);
        $defs = hw_almanac_term_defs();
        if (!isset($defs[$key])) {
            return esc_html($label !== '' ? $label : $key);
        }
        $def = $defs[$key];
        $text = $label !== '' ? (string) $label : (string) $def['label'];
        $guide = sanitize_title((string) $def['guide']);
        $url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('almanac', ['hw_almanac_topic' => $guide])
            : home_url('/studio/');
        $blurb = (string) $def['blurb'];

        return sprintf(
            '<a class="hw-almanac-term" href="%1$s" data-hw-almanac-term="%2$s" data-blurb="%3$s" title="%3$s">%4$s</a>',
            esc_url($url),
            esc_attr($key),
            esc_attr($blurb),
            esc_html($text)
        );
    }
}

if (!function_exists('hw_almanac_topic_url')) {
    function hw_almanac_topic_url($slug) {
        $slug = sanitize_title((string) $slug);
        if ($slug === '') {
            return function_exists('hw_author_dashboard_panel_url')
                ? hw_author_dashboard_panel_url('almanac')
                : home_url('/studio/');
        }
        return function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('almanac', ['hw_almanac_topic' => $slug])
            : home_url('/studio/');
    }
}

if (!function_exists('hw_almanac_pillar_defs')) {
    /**
     * Studio-facing Almanac pillars (not public Guidebook sections).
     *
     * @return array<string, array{title:string,lede:string,icon:string,slugs:list<string>}>
     */
    function hw_almanac_pillar_defs() {
        // Pulse: one definition page per concept (slug = term key). Desk: Studio how-tos.
        return [
            'analytics' => [
                'title' => __('Analytics Pulse', 'default'),
                'lede' => __('Tap a term for its definition. Hover for a one-line hint.', 'default'),
                'icon' => 'chart',
                'slugs' => [
                    'fan-score',
                    'fan-loyalty',
                    'fan-strength',
                    'strong-fan-share',
                    'dedication',
                    'commons-trust',
                    'momentum',
                    'retention',
                    'drop-off',
                    'bingeable',
                    'story-health',
                    'consistency',
                    'popular',
                    'hidden-gem',
                    'confidence',
                    'snapshots',
                ],
            ],
            'desk' => [
                'title' => __('Studio Desk', 'default'),
                'lede' => __('How-tos for create, import, schedule, and manage.', 'default'),
                'icon' => 'book',
                'slugs' => [
                    'author-dashboard',
                    'creating-a-story',
                    'importing-a-story',
                    'creating-and-scheduling-chapters',
                    'managing-a-story',
                    'understanding-analytics',
                ],
            ],
        ];
    }
}

if (!function_exists('hw_almanac_asset_uri')) {
    function hw_almanac_asset_uri($file) {
        $file = ltrim((string) $file, '/');
        $path = trailingslashit(get_stylesheet_directory()) . 'assets/almanac/' . $file;
        if (!is_readable($path)) {
            return '';
        }
        return trailingslashit(get_stylesheet_directory_uri()) . 'assets/almanac/' . $file;
    }
}

if (!function_exists('hw_almanac_query_guides')) {
    /**
     * Author-audience guides for Studio Almanac only.
     *
     * @return list<WP_Post>
     */
    function hw_almanac_query_guides($search = '') {
        if (!post_type_exists(HW_GUIDE_CPT)) {
            return [];
        }

        $pillar_slugs = [];
        foreach (hw_almanac_pillar_defs() as $pillar) {
            foreach ((array) ($pillar['slugs'] ?? []) as $slug) {
                $pillar_slugs[] = sanitize_title((string) $slug);
            }
        }
        $pillar_slugs = array_values(array_unique(array_filter($pillar_slugs)));
        if (empty($pillar_slugs)) {
            return [];
        }

        $args = [
            'post_type' => HW_GUIDE_CPT,
            'post_status' => 'publish',
            'posts_per_page' => 80,
            'orderby' => ['menu_order' => 'ASC', 'title' => 'ASC'],
            'post_name__in' => $pillar_slugs,
            'meta_query' => [
                [
                    'key' => 'hw_guide_audience',
                    'value' => 'author',
                    'compare' => '=',
                ],
            ],
        ];
        $search = trim((string) $search);
        if ($search !== '') {
            $args['s'] = $search;
            unset($args['post_name__in']);
        }
        $q = new WP_Query($args);
        $posts = $q->posts ?: [];

        // Search mode: keep author audience + Studio pillar allowlist only.
        if ($search !== '') {
            $allowed = array_fill_keys($pillar_slugs, true);
            $posts = array_values(array_filter($posts, static function ($post) use ($allowed) {
                if (!$post instanceof WP_Post) {
                    return false;
                }
                $audience = (string) get_post_meta($post->ID, 'hw_guide_audience', true);
                if ($audience !== 'author') {
                    return false;
                }
                return isset($allowed[$post->post_name]);
            }));
        }

        return $posts;
    }
}

if (!function_exists('hw_almanac_pillar_slug_map')) {
    /**
     * @return array<string, true>
     */
    function hw_almanac_pillar_slug_map() {
        static $map = null;
        if (is_array($map)) {
            return $map;
        }
        $map = [];
        foreach (hw_almanac_pillar_defs() as $pillar) {
            foreach ((array) ($pillar['slugs'] ?? []) as $slug) {
                $slug = sanitize_title((string) $slug);
                if ($slug !== '') {
                    $map[$slug] = true;
                }
            }
        }
        return $map;
    }
}

if (!function_exists('hw_almanac_get_guide_by_slug')) {
    /**
     * @return WP_Post|null
     */
    function hw_almanac_get_guide_by_slug($slug) {
        $slug = sanitize_title((string) $slug);
        if ($slug === '' || !post_type_exists(HW_GUIDE_CPT)) {
            return null;
        }
        // Studio Almanac only serves curated pillar topics (not full Guidebook).
        if (!isset(hw_almanac_pillar_slug_map()[$slug])) {
            return null;
        }
        $posts = get_posts([
            'name' => $slug,
            'post_type' => HW_GUIDE_CPT,
            'post_status' => 'publish',
            'numberposts' => 1,
        ]);
        $post = !empty($posts[0]) && $posts[0] instanceof WP_Post ? $posts[0] : null;
        if (!$post instanceof WP_Post) {
            return null;
        }
        $audience = (string) get_post_meta($post->ID, 'hw_guide_audience', true);
        if ($audience !== 'author') {
            return null;
        }
        return $post;
    }
}

if (!function_exists('hw_almanac_group_by_pillar')) {
    /**
     * @param list<WP_Post> $posts
     * @return array<string, list<WP_Post>>
     */
    function hw_almanac_group_by_pillar(array $posts) {
        $by_slug = [];
        foreach ($posts as $post) {
            if ($post instanceof WP_Post) {
                $by_slug[$post->post_name] = $post;
            }
        }

        $out = [];
        foreach (hw_almanac_pillar_defs() as $pillar_key => $pillar) {
            $rows = [];
            foreach ((array) ($pillar['slugs'] ?? []) as $slug) {
                $slug = sanitize_title((string) $slug);
                if (isset($by_slug[$slug])) {
                    $rows[] = $by_slug[$slug];
                }
            }
            if (!empty($rows)) {
                $out[$pillar_key] = $rows;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_author_dashboard_render_almanac')) {
    /**
     * Studio panel: Author's Almanac index + optional topic reader.
     */
    function hw_author_dashboard_render_almanac($user_id = 0) {
        unset($user_id);
        $topic_slug = isset($_GET['hw_almanac_topic'])
            ? sanitize_title(wp_unslash($_GET['hw_almanac_topic']))
            : '';
        $search = isset($_GET['hw_almanac_q'])
            ? sanitize_text_field(wp_unslash($_GET['hw_almanac_q']))
            : '';

        $index_url = hw_author_dashboard_panel_url('almanac');
        $gb_home = function_exists('hw_guidebook_home_url') ? hw_guidebook_home_url() : home_url('/guidebook/');
        $analytics_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('analytics')
            : $index_url;
        $hero_bg = hw_almanac_asset_uri('hw-almanac-hero-atmosphere.webp');
        $crest = hw_almanac_asset_uri('hw-almanac-crest.svg');

        ob_start();

        if ($topic_slug !== '') {
            $post = hw_almanac_get_guide_by_slug($topic_slug);
            ?>
            <section class="hw-almanac hw-almanac--topic" data-hw-almanac="topic">
                <header class="hw-almanac__hero hw-almanac__hero--compact"<?php echo $hero_bg !== '' ? ' style="--hw-almanac-hero:url(' . esc_url($hero_bg) . ')"' : ''; ?>>
                    <a class="hw-almanac__back" href="<?php echo esc_url($index_url); ?>">&larr; <?php esc_html_e('Back to Almanac', 'default'); ?></a>
                    <?php if ($post instanceof WP_Post) : ?>
                        <?php
                        $subtitle = (string) get_post_meta($post->ID, 'hw_guide_subtitle', true);
                        if ($subtitle === '') {
                            $subtitle = get_the_excerpt($post);
                        }
                        ?>
                        <p class="hw-almanac__eyebrow"><?php esc_html_e('Studio Almanac', 'default'); ?></p>
                        <h1 class="hw-almanac__title"><?php echo esc_html(get_the_title($post)); ?></h1>
                        <?php if ($subtitle !== '') : ?>
                            <p class="hw-almanac__subtitle"><?php echo esc_html($subtitle); ?></p>
                        <?php endif; ?>
                    <?php else : ?>
                        <h1 class="hw-almanac__title"><?php esc_html_e('Entry not found', 'default'); ?></h1>
                        <p class="hw-almanac__subtitle"><?php esc_html_e('That Almanac topic is missing, unpublished, or belongs in the public Guidebook.', 'default'); ?></p>
                    <?php endif; ?>
                </header>
                <?php if ($post instanceof WP_Post) : ?>
                    <article class="hw-almanac__article">
                        <div class="hw-almanac__body">
                            <?php
                            // Do NOT run through `the_content` on /studio/ — Studio's the_content
                            // filter re-injects the dashboard shortcode and stack-overflows Apache.
                            echo function_exists('hw_guidebook_format_body_html')
                                ? hw_guidebook_format_body_html((string) $post->post_content)
                                : wp_kses_post((string) $post->post_content); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            ?>
                        </div>
                        <footer class="hw-almanac__footer">
                            <?php
                            $feature = (string) get_post_meta($post->ID, 'hw_guide_feature_url', true);
                            $feature_label = (string) get_post_meta($post->ID, 'hw_guide_feature_label', true);
                            if ($feature === '') {
                                $feature = $analytics_url;
                                $feature_label = __('Open Analytics', 'default');
                            } elseif ($feature_label === '') {
                                $feature_label = __('Open tool', 'default');
                            }
                            ?>
                            <a class="hw-almanac__cta" href="<?php echo esc_url($feature); ?>"><?php echo esc_html($feature_label); ?></a>
                            <a class="hw-almanac__text-link" href="<?php echo esc_url($index_url); ?>"><?php esc_html_e('All Almanac terms', 'default'); ?></a>
                        </footer>
                    </article>
                <?php endif; ?>
            </section>
            <?php
            return ob_get_clean();
        }

        $posts = hw_almanac_query_guides($search);
        $grouped = hw_almanac_group_by_pillar($posts);
        $pillars = hw_almanac_pillar_defs();
        $is_search = $search !== '';
        ?>
        <section class="hw-almanac hw-almanac--index" data-hw-almanac="index">
            <header class="hw-almanac__hero hw-almanac__hero--index"<?php echo $hero_bg !== '' ? ' style="--hw-almanac-hero:url(' . esc_url($hero_bg) . ')"' : ''; ?>>
                <div class="hw-almanac__hero-top">
                    <div class="hw-almanac__hero-copy">
                        <p class="hw-almanac__eyebrow"><?php esc_html_e('Writing Studio', 'default'); ?></p>
                        <div class="hw-almanac__title-row">
                            <?php if ($crest !== '') : ?>
                                <img class="hw-almanac__crest" src="<?php echo esc_url($crest); ?>" alt="" width="48" height="48" loading="lazy" />
                            <?php endif; ?>
                            <h1 class="hw-almanac__title"><?php esc_html_e('Author’s Almanac', 'default'); ?></h1>
                        </div>
                        <p class="hw-almanac__subtitle">
                            <?php esc_html_e('Definitions for Studio Analytics + Desk. Guidebook covers reader how-tos.', 'default'); ?>
                        </p>
                    </div>
                    <div class="hw-almanac__hero-actions">
                        <a class="hw-almanac__cta" href="<?php echo esc_url($analytics_url); ?>"><?php esc_html_e('Analytics', 'default'); ?></a>
                        <a class="hw-almanac__text-link" href="<?php echo esc_url($gb_home); ?>"><?php esc_html_e('Guidebook', 'default'); ?></a>
                    </div>
                </div>
                <form class="hw-almanac__search" method="get" action="<?php echo esc_url($index_url); ?>">
                    <input type="hidden" name="hw_dashboard" value="almanac" />
                    <label class="screen-reader-text" for="hw-almanac-q"><?php esc_html_e('Search Almanac', 'default'); ?></label>
                    <input id="hw-almanac-q" type="search" name="hw_almanac_q" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Filter terms…', 'default'); ?>" />
                    <button type="submit"><?php esc_html_e('Search', 'default'); ?></button>
                    <?php if ($is_search) : ?>
                        <a class="hw-almanac__text-link hw-almanac__search-clear" href="<?php echo esc_url($index_url); ?>"><?php esc_html_e('Clear', 'default'); ?></a>
                    <?php endif; ?>
                </form>
            </header>

            <?php if (empty($grouped)) : ?>
                <p class="hw-almanac__empty">
                    <?php esc_html_e('No Studio Almanac entries matched. Try clearing search, or seed author guides.', 'default'); ?>
                </p>
            <?php else : ?>
                <div class="hw-almanac__pillars">
                    <?php foreach ($grouped as $pillar_key => $sec_posts) :
                        $pillar = (array) ($pillars[$pillar_key] ?? []);
                        $count = count($sec_posts);
                        $is_pulse = ($pillar_key === 'analytics');
                        ?>
                        <section class="hw-almanac__folio hw-almanac__folio--<?php echo esc_attr((string) $pillar_key); ?>">
                            <header class="hw-almanac__section-head">
                                <span class="hw-almanac__section-icon" aria-hidden="true"><?php echo function_exists('hw_author_dashboard_icon') ? hw_author_dashboard_icon((string) ($pillar['icon'] ?? 'book')) : ''; // phpcs:ignore ?></span>
                                <div class="hw-almanac__section-copy">
                                    <h2>
                                        <?php echo esc_html((string) ($pillar['title'] ?? $pillar_key)); ?>
                                        <em class="hw-almanac__count"><?php echo esc_html((string) $count); ?></em>
                                    </h2>
                                    <?php if (!empty($pillar['lede'])) : ?>
                                        <p><?php echo esc_html((string) $pillar['lede']); ?></p>
                                    <?php endif; ?>
                                </div>
                            </header>
                            <ul class="hw-almanac__dir<?php echo $is_pulse ? ' hw-almanac__dir--pulse' : ' hw-almanac__dir--desk'; ?>">
                                <?php foreach ($sec_posts as $p) :
                                    if (!$p instanceof WP_Post) {
                                        continue;
                                    }
                                    $sub = (string) get_post_meta($p->ID, 'hw_guide_subtitle', true);
                                    if ($sub === '') {
                                        $sub = get_the_excerpt($p);
                                    }
                                    $sub = wp_strip_all_tags($sub);
                                    $blurb = $sub !== '' ? $sub : get_the_title($p);
                                    ?>
                                    <li>
                                        <a
                                            class="hw-almanac__dir-item"
                                            href="<?php echo esc_url(hw_almanac_topic_url($p->post_name)); ?>"
                                            title="<?php echo esc_attr($blurb); ?>"
                                        >
                                            <strong><?php echo esc_html(get_the_title($p)); ?></strong>
                                            <?php if (!$is_pulse && $sub !== '') : ?>
                                                <span><?php echo esc_html(wp_trim_words($sub, 8, '…')); ?></span>
                                            <?php endif; ?>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </section>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php
        return ob_get_clean();
    }
}
