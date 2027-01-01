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
                'blurb' => __('How devoted this story’s audience feels — for you in Studio, not stars.', 'default'),
                'guide' => 'fan-score',
                'pillar' => 'analytics',
            ],
            'strong-fan-share' => [
                'label' => __('Strong-fan share', 'default'),
                'blurb' => __('What portion of your readers are truly committed. Shows once you have enough readers.', 'default'),
                'guide' => 'strong-fan-share',
                'pillar' => 'analytics',
            ],
            'dedication' => [
                'label' => __('Dedication', 'default'),
                'blurb' => __('Badge beside a reader’s name in your story community — their devotion to this serial.', 'default'),
                'guide' => 'dedication',
                'pillar' => 'analytics',
            ],
            'commons-trust' => [
                'label' => __('Community Trust', 'default'),
                'blurb' => __('Standing from community participation across the site. Can weight reviews over time.', 'default'),
                'guide' => 'commons-trust',
                'pillar' => 'analytics',
            ],
            'momentum' => [
                'label' => __('Momentum', 'default'),
                'blurb' => __('Is this story getting attention this week?', 'default'),
                'guide' => 'momentum',
                'pillar' => 'analytics',
            ],
            'retention' => [
                'label' => __('Retention', 'default'),
                'blurb' => __('Do readers keep going after they start?', 'default'),
                'guide' => 'retention',
                'pillar' => 'analytics',
            ],
            'drop-off' => [
                'label' => __('Drop-off', 'default'),
                'blurb' => __('Where readers leave a chapter unfinished.', 'default'),
                'guide' => 'drop-off',
                'pillar' => 'analytics',
            ],
            'consistency' => [
                'label' => __('Consistency', 'default'),
                'blurb' => __('Do you show up on a steady chapter schedule?', 'default'),
                'guide' => 'consistency',
                'pillar' => 'analytics',
            ],
            'popular' => [
                'label' => __('Popular', 'default'),
                'blurb' => __('Broad reach plus ratings that hold up.', 'default'),
                'guide' => 'popular',
                'pillar' => 'analytics',
            ],
            'hidden-gem' => [
                'label' => __('Hidden Gem', 'default'),
                'blurb' => __('Strong love without needing a mega-audience.', 'default'),
                'guide' => 'hidden-gem',
                'pillar' => 'analytics',
            ],
            'bingeable' => [
                'label' => __('Bingeable', 'default'),
                'blurb' => __('Once people start a sitting, do they keep going?', 'default'),
                'guide' => 'bingeable',
                'pillar' => 'analytics',
            ],
            'fan-loyalty' => [
                'label' => __('Fan Loyalty', 'default'),
                'blurb' => __('Do readers stay and finish? A building block of Fan Score.', 'default'),
                'guide' => 'fan-loyalty',
                'pillar' => 'analytics',
            ],
            'fan-strength' => [
                'label' => __('Fan Strength', 'default'),
                'blurb' => __('When people show up, how hard do they commit?', 'default'),
                'guide' => 'fan-strength',
                'pillar' => 'analytics',
            ],
            'story-health' => [
                'label' => __('Story Health', 'default'),
                'blurb' => __('A coaching headline from pulse + publishing checklist — not a public trophy.', 'default'),
                'guide' => 'story-health',
                'pillar' => 'analytics',
            ],
            'confidence' => [
                'label' => __('Confidence', 'default'),
                'blurb' => __('Why new stories look quiet until more readers arrive.', 'default'),
                'guide' => 'confidence',
                'pillar' => 'analytics',
            ],
            'snapshots' => [
                'label' => __('Snapshots', 'default'),
                'blurb' => __('Shelves refresh on a schedule so browsing stays fast.', 'default'),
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
     * Dotted glossary link: hover/focus blurb popover, click opens the slide-over Help Drawer
     * (with fallback URL into Studio Almanac topic).
     *
     * @param string              $key   Registry key from hw_almanac_term_defs().
     * @param string              $label Optional visible label override.
     * @param array<string,mixed> $opts  Optional: drawer (bool, default true).
     * @return string Safe HTML.
     */
    function hw_almanac_term($key, $label = '', array $opts = []) {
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
        $use_drawer = !array_key_exists('drawer', $opts) || !empty($opts['drawer']);
        if ($use_drawer && function_exists('hw_guidebook_enqueue_drawer_assets')) {
            hw_guidebook_enqueue_drawer_assets();
        }
        $drawer_attrs = $use_drawer
            ? sprintf(' data-hw-help-drawer="1" data-hw-guide-slug="%s"', esc_attr($guide))
            : '';

        return sprintf(
            '<a class="hw-almanac-term" href="%1$s" data-hw-almanac-term="%2$s" data-blurb="%3$s" title="%3$s"%5$s>%4$s</a>',
            esc_url($url),
            esc_attr($key),
            esc_attr($blurb),
            esc_html($text),
            $drawer_attrs
        );
    }
}

if (!function_exists('hw_almanac_contextual_help_strip')) {
    /**
     * Compact Clay contextual help bar pairing glossary terms with Help Drawer guides.
     *
     * @param string $context studio|analytics|monetization|import|almanac
     * @return string Safe HTML.
     */
    function hw_almanac_contextual_help_strip(string $context = 'studio'): string {
        $context = sanitize_key($context);
        $links = [];
        $learn = static function (string $slug, string $label): string {
            if (function_exists('hw_guidebook_learn_more_link')) {
                return hw_guidebook_learn_more_link($slug, $label);
            }
            return '<a class="hw-gb-link" href="' . esc_url(home_url('/guidebook/topic/' . sanitize_title($slug) . '/')) . '">' . esc_html($label) . '</a>';
        };
        if ($context === 'analytics') {
            $links = [
                hw_almanac_term('fan-score'),
                hw_almanac_term('momentum'),
                hw_almanac_term('retention'),
                hw_almanac_term('drop-off'),
                $learn('understanding-analytics', __('Analytics Guide', 'default')),
            ];
        } elseif ($context === 'monetization') {
            $links = [
                $learn('supporting-authors', __('Supporting Authors', 'default')),
                $learn('embers-and-hearthcoin', __('Embers & Payouts', 'default')),
                $learn('boosts-and-ad-campaigns', __('Story Boosts', 'default')),
            ];
        } elseif ($context === 'import') {
            $links = [
                $learn('importing-a-story', __('Import Guide', 'default')),
                $learn('originality', __('Originality & Verification', 'default')),
                $learn('authors-almanac', __("Author's Almanac", 'default')),
            ];
        } else {
            $links = [
                hw_almanac_term('story-health'),
                hw_almanac_term('momentum'),
                $learn('story-manager-and-atlas', __('Story Manager & Atlas', 'default')),
                $learn('writing-insights', __('Writing Insights', 'default')),
                $learn('importing-a-story', __('Import Guide', 'default')),
            ];
        }
        return '<div class="hw-gb-help-strip" role="note" aria-label="' . esc_attr__('Quick guides & glossary', 'default') . '">'
            . '<span class="hw-gb-help-strip__label">' . esc_html__('Quick help:', 'default') . '</span>'
            . '<span class="hw-gb-help-strip__links">' . implode('<span aria-hidden="true">·</span>', $links) . '</span>'
            . '</div>';
    }
}

if (!function_exists('hw_almanac_topic_url')) {
    function hw_almanac_topic_url(string $slug): string {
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

if (!function_exists('hw_almanac_query_guides')) {
    /**
     * Author-audience guides for Studio Almanac only.
     *
     * @return list<WP_Post>
     */
    function hw_almanac_query_guides(string $search = '') {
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
    function hw_almanac_get_guide_by_slug(string $slug): ?WP_Post {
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
     * Studio panel: Author's Almanac index and optional topic reader.
     *
     * @return string
     */
    function hw_author_dashboard_render_almanac(int $user_id = 0): string {
        unset($user_id);
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only query param
        $topic_slug = isset($_GET['hw_almanac_topic'])
            ? sanitize_title(wp_unslash($_GET['hw_almanac_topic']))
            : '';
        $search = isset($_GET['hw_almanac_q'])
            ? sanitize_text_field(wp_unslash($_GET['hw_almanac_q']))
            : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $index_url = hw_author_dashboard_panel_url('almanac');
        $gb_home = function_exists('hw_guidebook_home_url') ? hw_guidebook_home_url() : home_url('/guidebook/');
        $analytics_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('analytics')
            : $index_url;
        if (function_exists('hw_guidebook_enqueue_drawer_assets')) {
            hw_guidebook_enqueue_drawer_assets();
        }

        ob_start();

        if ($topic_slug !== '') {
            $post = hw_almanac_get_guide_by_slug($topic_slug);
            $subtitle = '';
            if ($post instanceof WP_Post) {
                        $subtitle = (string) get_post_meta($post->ID, 'hw_guide_subtitle', true);
                if ($subtitle === '') {
                    $subtitle = get_the_excerpt($post);
                }
            }
            ?>
            <section class="hw-almanac" data-hw-almanac="topic">
                <section class="lib-slab">
                    <div class="md-well hw-almanac__head">
                        <a class="hw-almanac__back" href="<?php echo esc_url($index_url); ?>"><?php esc_html_e('← Back to Almanac', 'default'); ?></a>
                        <?php if ($post instanceof WP_Post) : ?>
                            <h2 class="hw-almanac__title"><?php echo esc_html(get_the_title($post)); ?></h2>
                            <?php if ($subtitle !== '') : ?>
                                <p class="hw-almanac__lede"><?php echo esc_html($subtitle); ?></p>
                            <?php endif; ?>
                        <?php else : ?>
                            <h2 class="hw-almanac__title"><?php esc_html_e('Entry not found', 'default'); ?></h2>
                            <p class="hw-almanac__lede"><?php esc_html_e('That Almanac topic is missing, unpublished, or belongs in the public Guidebook.', 'default'); ?></p>
                        <?php endif; ?>
                    </div>
                </section>
                <?php if ($post instanceof WP_Post) :
                            $feature = (string) get_post_meta($post->ID, 'hw_guide_feature_url', true);
                            $feature_label = (string) get_post_meta($post->ID, 'hw_guide_feature_label', true);
                    if ($feature === '') {
                        $feature = $analytics_url;
                        $feature_label = __('Open Analytics', 'default');
                    } elseif ($feature_label === '') {
                        $feature_label = __('Open tool', 'default');
                    }
                    ?>
                    <section class="lib-slab">
                        <div class="md-well">
                            <article class="hw-almanac__body">
                                <?php
                                // Do NOT run through `the_content` on /studio/ — Studio's the_content
                                // filter re-injects the dashboard shortcode and stack-overflows Apache.
                                $almanac_body = function_exists('hw_guidebook_format_body_html')
                                    ? hw_guidebook_format_body_html((string) $post->post_content)
                                    : wp_kses_post((string) $post->post_content);
                                // A paragraph that is only a short bold line is a section title.
                                $almanac_body = (string) preg_replace('#<p>\s*<(strong|b)>([^<.?!]{1,80})</\1>\s*</p>#', '<h2>$2</h2>', $almanac_body);
                                echo wp_kses_post($almanac_body);
                                ?>
                            </article>
                            <footer class="hw-almanac__foot">
                                <a class="cbtn pri" href="<?php echo esc_url($feature); ?>"><?php echo esc_html($feature_label); ?></a>
                                <a class="hw-almanac__all" href="<?php echo esc_url($index_url); ?>"><?php esc_html_e('All Almanac terms', 'default'); ?><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"/></svg></a>
                            </footer>
                        </div>
                    </section>
                <?php endif; ?>
            </section>
            <?php
            return (string) ob_get_clean();
        }

        $posts = hw_almanac_query_guides($search);
        $grouped = hw_almanac_group_by_pillar($posts);
        $pillars = hw_almanac_pillar_defs();
        $is_search = $search !== '';
        ?>
        <section class="hw-almanac" data-hw-almanac="index">
            <section class="lib-slab">
                <div class="md-well hw-almanac__head">
                    <h2 class="hw-almanac__title"><?php esc_html_e('Author’s Almanac', 'default'); ?></h2>
                    <p class="hw-almanac__lede"><?php esc_html_e('Definitions for Studio Analytics + Desk. Guidebook covers reader how-tos.', 'default'); ?></p>
                    <div class="hw-almanac__acts">
                        <a class="cbtn pri" href="<?php echo esc_url($analytics_url); ?>"><?php esc_html_e('Analytics', 'default'); ?></a>
                        <a class="cbtn" href="<?php echo esc_url($gb_home); ?>"><?php esc_html_e('Guidebook', 'default'); ?></a>
                    </div>
                    <?php echo hw_almanac_contextual_help_strip('almanac'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <form class="hw-almanac__search" method="get" action="<?php echo esc_url($index_url); ?>">
                        <input type="hidden" name="hw_dashboard" value="almanac" />
                        <label class="screen-reader-text" for="hw-almanac-q"><?php esc_html_e('Search Almanac', 'default'); ?></label>
                        <input id="hw-almanac-q" type="search" name="hw_almanac_q" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Filter terms…', 'default'); ?>" />
                        <button class="cbtn pri" type="submit"><?php esc_html_e('Search', 'default'); ?></button>
                        <?php if ($is_search) : ?>
                            <a class="cbtn" href="<?php echo esc_url($index_url); ?>"><?php esc_html_e('Clear', 'default'); ?></a>
                        <?php endif; ?>
                    </form>
                </div>
            </section>
            <?php if ($grouped === []) : ?>
                <p class="hw-almanac__empty">
                    <?php if ($is_search) : ?>
                        <?php esc_html_e('No Studio Almanac entries matched. Try clearing search.', 'default'); ?>
                    <?php else : ?>
                        <?php esc_html_e('No Studio Almanac entries are published yet.', 'default'); ?>
                    <?php endif; ?>
                </p>
            <?php else : ?>
                <?php foreach ($grouped as $pillar_key => $sec_posts) :
                    $pillar = (array) ($pillars[$pillar_key] ?? []);
                    $count = count($sec_posts);
                    $is_pulse = ($pillar_key === 'analytics');
                    $tone = $is_pulse ? 'info' : 'ember';
                    $icon = function_exists('hw_author_dashboard_icon')
                        ? hw_author_dashboard_icon((string) ($pillar['icon'] ?? 'book'))
                        : '';
                    ?>
                    <section class="lib-slab">
                        <div class="md-well">
                            <header class="hw-almanac__fh">
                                <span class="hw-studio-ico is-<?php echo esc_attr($tone); ?>" aria-hidden="true"><?php echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <h3><?php echo esc_html((string) ($pillar['title'] ?? $pillar_key)); ?></h3>
                                <span class="hw-studio-count"><?php echo esc_html((string) $count); ?></span>
                            </header>
                            <?php if (!empty($pillar['lede'])) : ?>
                                <p class="hw-almanac__lede"><?php echo esc_html((string) $pillar['lede']); ?></p>
                            <?php endif; ?>
                            <div class="hw-almanac__grid<?php echo $is_pulse ? '' : ' hw-almanac__grid--desk'; ?>">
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
                                    <a
                                        class="hw-almanac__term"
                                        href="<?php echo esc_url(hw_almanac_topic_url($p->post_name)); ?>"
                                        data-hw-help-drawer="1"
                                        data-hw-guide-slug="<?php echo esc_attr($p->post_name); ?>"
                                        <?php if ($is_pulse) : ?>
                                            data-blurb="<?php echo esc_attr($blurb); ?>"
                                        <?php endif; ?>
                                        title="<?php echo esc_attr($blurb); ?>"
                                    >
                                        <strong><?php echo esc_html(get_the_title($p)); ?></strong>
                                        <?php if (!$is_pulse && $sub !== '') : ?>
                                            <small><?php echo esc_html(wp_trim_words($sub, 8, '…')); ?></small>
                                        <?php endif; ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </section>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
