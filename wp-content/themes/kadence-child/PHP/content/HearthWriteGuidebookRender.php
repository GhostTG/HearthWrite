<?php
/**
 * Guidebook hub UI — search, audience pills, landing, article/section templates,
 * helpfulness feedback footer, enqueue.
 * Loaded on /guidebook/ via hw_guidebook_load_render(). CPT + URLs + REST stay in
 * HearthWriteGuidebook.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   ASSETS
============================================================ */

if (!function_exists('hw_guidebook_enqueue')) {
    function hw_guidebook_enqueue() {
        if (!hw_guidebook_is_context()) {
            return;
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = trailingslashit($dir) . 'CSS/HearthWriteGuidebook.css';
        $js = trailingslashit($dir) . 'JS/HearthWriteGuidebook.js';
        $deps = ['kchw-hw-frontend-tokens'];
        if (!wp_style_is('kchw-hw-frontend-tokens', 'registered') && !wp_style_is('kchw-hw-frontend-tokens', 'enqueued')) {
            $fe = trailingslashit($dir) . 'CSS/HearthWriteFrontendTokens.css';
            if (is_readable($fe)) {
                wp_enqueue_style(
                    'kchw-hw-frontend-tokens',
                    trailingslashit($uri) . 'CSS/HearthWriteFrontendTokens.css',
                    ['kchw-hw-design-tokens'],
                    (string) filemtime($fe)
                );
            } else {
                $deps = wp_style_is('kchw-hw-design-tokens', 'registered') || wp_style_is('kchw-hw-design-tokens', 'enqueued')
                    ? ['kchw-hw-design-tokens']
                    : [];
            }
        }
        if (is_readable($css)) {
            wp_enqueue_style(
                'kchw-hw-guidebook',
                trailingslashit($uri) . 'CSS/HearthWriteGuidebook.css',
                $deps,
                (string) filemtime($css)
            );
        }
        if (is_readable($js)) {
            wp_enqueue_script(
                'kchw-hw-guidebook',
                trailingslashit($uri) . 'JS/HearthWriteGuidebook.js',
                [],
                (string) filemtime($js),
                true
            );
            $cfg = function_exists('hw_guidebook_script_config')
                ? hw_guidebook_script_config()
                : ['homeUrl' => hw_guidebook_home_url(), 'i18n' => []];
            wp_localize_script('kchw-hw-guidebook', 'hwGuidebook', $cfg);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_guidebook_enqueue', 40);

/* ============================================================
   QUERIES (core search/list helpers live in HearthWriteGuidebook.php)
============================================================ */

if (!function_exists('hw_guidebook_related')) {
    /**
     * @return WP_Post[]
     */
    function hw_guidebook_related($post_id, $limit = 4) {
        $post_id = absint($post_id);
        $terms = wp_get_post_terms($post_id, HW_GUIDE_SECTION_TAX, ['fields' => 'ids']);
        if (empty($terms) || is_wp_error($terms)) {
            return [];
        }
        return hw_guidebook_query_articles([
            'posts_per_page' => $limit,
            'post__not_in' => [$post_id],
            'tax_query' => [[
                'taxonomy' => HW_GUIDE_SECTION_TAX,
                'field' => 'term_id',
                'terms' => $terms,
            ]],
        ]);
    }
}

if (!function_exists('hw_guidebook_siblings')) {
    /**
     * @return array{prev:?WP_Post,next:?WP_Post}
     */
    function hw_guidebook_siblings($post_id) {
        $post_id = absint($post_id);
        $terms = wp_get_post_terms($post_id, HW_GUIDE_SECTION_TAX, ['fields' => 'ids']);
        $list = [];
        if (!empty($terms) && !is_wp_error($terms)) {
            $list = hw_guidebook_query_articles([
                'posts_per_page' => 100,
                'tax_query' => [[
                    'taxonomy' => HW_GUIDE_SECTION_TAX,
                    'field' => 'term_id',
                    'terms' => $terms,
                ]],
            ]);
        }
        $prev = null;
        $next = null;
        foreach ($list as $i => $p) {
            if ((int) $p->ID === $post_id) {
                $prev = $i > 0 ? $list[$i - 1] : null;
                $next = isset($list[$i + 1]) ? $list[$i + 1] : null;
                break;
            }
        }
        return ['prev' => $prev, 'next' => $next];
    }
}

/* ============================================================
   RENDER partials
============================================================ */

if (!function_exists('hw_guidebook_icon')) {
    function hw_guidebook_icon($name) {
        if (function_exists('hw_icon')) {
            return hw_icon($name, 'hw-gb__icon');
        }
        return '';
    }
}

if (!function_exists('hw_guidebook_search_haystack')) {
    /**
     * Lowercased searchable string for client/server matching.
     *
     * @param string|list<string> $parts
     */
    function hw_guidebook_search_haystack($parts) {
        if (!is_array($parts)) {
            $parts = [(string) $parts];
        }
        $raw = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags(implode(' ', $parts))));
        if ($raw === '') {
            return '';
        }
        return function_exists('mb_strtolower') ? mb_strtolower($raw) : strtolower($raw);
    }
}

if (!function_exists('hw_guidebook_folio_head')) {
    /**
     * Clay section-card head: ordinal, title, live count (JS rewrites .hw-gb-count while filtering).
     */
    function hw_guidebook_folio_head(string $title, int $count, int $index = 0): string {
        ob_start();
        ?>
        <header class="hw-gb-folio__head">
            <?php if ($index > 0) : ?>
                <span class="hw-gb-folio__index"><?php echo esc_html(sprintf('%02d', $index)); ?></span>
            <?php endif; ?>
            <h2><?php echo esc_html($title); ?></h2>
            <em class="hw-gb-count"><?php echo esc_html((string) $count); ?></em>
        </header>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_guidebook_render_catalog_folios')) {
    /**
     * Full Guidebook section catalogs (for hub + live client filter).
     *
     * @param string $active_audience ''|'everyone'|'reader'|'author'
     */
    function hw_guidebook_render_catalog_folios($active_audience = 'everyone') {
        ob_start();
        $index = 0;
        foreach (hw_guidebook_section_defs() as $slug => $def) :
            $term = get_term_by('slug', $slug, HW_GUIDE_SECTION_TAX);
            $count = ($term && !is_wp_error($term)) ? hw_guidebook_section_count((int) $term->term_id) : 0;
            if ($count <= 0) {
                continue;
            }
            $index++;
            $url = ($term && !is_wp_error($term)) ? get_term_link($term) : hw_guidebook_home_url(['hw_gb_section' => $slug]);
            if (is_wp_error($url)) {
                $url = hw_guidebook_home_url(['hw_gb_section' => $slug]);
            }
            $articles = hw_guidebook_query_articles([
                'posts_per_page' => 48,
                'tax_query' => [[
                    'taxonomy' => HW_GUIDE_SECTION_TAX,
                    'field' => 'slug',
                    'terms' => [$slug],
                ]],
            ]);
            $visible_count = 0;
            foreach ($articles as $p) {
                $aud = sanitize_key((string) get_post_meta($p->ID, 'hw_guide_audience', true)) ?: 'everyone';
                if (!function_exists('hw_guidebook_audience_matches') || hw_guidebook_audience_matches($aud, $active_audience)) {
                    $visible_count++;
                }
            }
            $sec_hay = hw_guidebook_search_haystack([
                (string) ($def['title'] ?? ''),
                $slug,
                str_replace('-', ' ', $slug),
                (string) ($def['blurb'] ?? ''),
            ]);
            ?>
            <section
                class="hw-gb-folio"
                data-section="<?php echo esc_attr($slug); ?>"
                data-search="<?php echo esc_attr($sec_hay); ?>"
                data-count="<?php echo esc_attr((string) $count); ?>"
                <?php echo $visible_count === 0 ? 'hidden' : ''; ?>
            >
                <?php echo hw_guidebook_folio_head($def['title'], $visible_count, $index); // phpcs:ignore ?>
                <ul class="hw-gb-dir">
                    <?php foreach ($articles as $post) {
                        echo hw_guidebook_render_article_card($post, 'dir', $active_audience); // phpcs:ignore
                    } ?>
                </ul>
                <?php if (in_array($slug, ['the-almanac', 'the-lexicon'], true)) : ?>
                <a class="hw-gb-folio__all cbtn" href="<?php echo esc_url($url); ?>"><?php esc_html_e('View all', 'default'); ?></a>
                <?php endif; ?>
            </section>
            <?php
        endforeach;
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_guidebook_render_search_form')) {
    function hw_guidebook_render_search_form($value = '', $variant = 'hero') {
        $value = (string) $value;
        ob_start();
        ?>
        <form class="hw-gb-search hw-gb-search--<?php echo esc_attr($variant); ?>" method="get" action="<?php echo esc_url(hw_guidebook_home_url()); ?>" role="search" data-hw-gb-search>
            <label class="screen-reader-text" for="hw-gb-q"><?php esc_html_e('Search the Guidebook', 'default'); ?></label>
            <svg class="hw-gb-search__ico" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><circle cx="7" cy="7" r="4.5" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M10.5 10.5L14 14" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
            <input
                id="hw-gb-q"
                type="search"
                name="hw_gb_q"
                value="<?php echo esc_attr($value); ?>"
                placeholder="<?php echo esc_attr($variant === 'hero' ? __('Search the Guidebook…', 'default') : __('Search guides or sections', 'default')); ?>"
                autocomplete="off"
                spellcheck="false"
                enterkeyhint="search"
                data-hw-gb-q
            />
            <button type="submit"><?php esc_html_e('Search', 'default'); ?></button>
        </form>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_guidebook_render_article_card')) {
    /**
     * @param string $variant         card|dir  dir = Almanac-like compact catalog cell
     * @param string $active_audience Active audience filter for initial hidden state
     * @param string $highlight_query Optional search query for SSR highlighted snippet
     */
    function hw_guidebook_render_article_card(WP_Post $post, $variant = 'card', $active_audience = 'everyone', $highlight_query = '') {
        $subtitle = (string) get_post_meta($post->ID, 'hw_guide_subtitle', true);
        if ($subtitle === '') {
            $subtitle = get_the_excerpt($post);
        }
        $subtitle = wp_strip_all_tags($subtitle);
        if (function_exists('hw_guidebook_normalize_track_terminology')) {
            $subtitle = hw_guidebook_normalize_track_terminology($subtitle);
        }
        $title = get_the_title($post);
        if (function_exists('hw_guidebook_normalize_track_terminology')) {
            $title = hw_guidebook_normalize_track_terminology($title);
        }
        $audience = sanitize_key((string) get_post_meta($post->ID, 'hw_guide_audience', true)) ?: 'everyone';
        $sections = get_the_terms($post->ID, HW_GUIDE_SECTION_TAX);
        $section_name = (!empty($sections) && !is_wp_error($sections)) ? $sections[0]->name : '';
        $tags = get_the_terms($post->ID, HW_GUIDE_TAG_TAX);
        $tag_names = [];
        if (!empty($tags) && !is_wp_error($tags)) {
            foreach ($tags as $t) {
                $tag_names[] = (string) $t->name;
            }
        }
        $variant = $variant === 'dir' ? 'dir' : 'card';
        $item_hay = hw_guidebook_search_haystack(array_merge([
            $title,
            $subtitle,
            $section_name,
            (string) $post->post_name,
        ], $tag_names));
        $matches_aud = !function_exists('hw_guidebook_audience_matches') || hw_guidebook_audience_matches($audience, $active_audience);
        $snippet_html = '';
        if ($highlight_query !== '' && function_exists('hw_guidebook_build_highlight_snippet')) {
            $body_plain = function_exists('hw_guidebook_normalize_track_terminology')
                ? hw_guidebook_normalize_track_terminology(wp_strip_all_tags((string) $post->post_content))
                : wp_strip_all_tags((string) $post->post_content);
            $snippet_html = hw_guidebook_build_highlight_snippet($subtitle . ' ' . $body_plain, $highlight_query, 80);
        }
        ob_start();
        if ($variant === 'dir') {
            ?>
            <li data-hw-gb-item data-audience="<?php echo esc_attr($audience); ?>" data-search="<?php echo esc_attr($item_hay); ?>"<?php echo $matches_aud ? '' : ' hidden'; ?>>
                <a
                    class="hw-gb-dir-item"
                    href="<?php echo esc_url(get_permalink($post)); ?>"
                    title="<?php echo esc_attr($subtitle !== '' ? $subtitle : $title); ?>"
                >
                    <strong><?php echo esc_html($title); ?></strong>
                </a>
                <?php if ($snippet_html !== '') : ?>
                    <p class="hw-gb-dir-snippet"><?php echo $snippet_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside hw_guidebook_build_highlight_snippet() ?></p>
                <?php endif; ?>
            </li>
            <?php
            return (string) ob_get_clean();
        }
        ?>
        <article class="hw-gb-card" data-audience="<?php echo esc_attr($audience); ?>">
            <a class="hw-gb-card__link" href="<?php echo esc_url(get_permalink($post)); ?>">
                <?php if ($section_name !== '') : ?>
                    <span class="hw-gb-card__section"><?php echo esc_html($section_name); ?></span>
                <?php endif; ?>
                <h3 class="hw-gb-card__title"><?php echo esc_html($title); ?></h3>
                <?php if ($snippet_html !== '') : ?>
                    <p class="hw-gb-card__excerpt"><?php echo $snippet_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside hw_guidebook_build_highlight_snippet() ?></p>
                <?php elseif ($subtitle !== '') : ?>
                    <p class="hw-gb-card__excerpt"><?php echo esc_html(wp_trim_words($subtitle, 16)); ?></p>
                <?php endif; ?>
                <span class="hw-gb-card__meta">
                    <span class="hw-gb-pill"><?php echo esc_html(hw_guidebook_audience_label($audience)); ?></span>
                    <time datetime="<?php echo esc_attr(get_the_modified_date('c', $post)); ?>">
                        <?php echo esc_html(sprintf(__('Updated %s', 'default'), get_the_modified_date('', $post))); ?>
                    </time>
                </span>
            </a>
        </article>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_guidebook_render_landing')) {
    function hw_guidebook_render_landing($search_q = '', $audience = 'everyone') {
        $search_q = trim((string) $search_q);
        $audience = sanitize_key((string) $audience);
        if (!in_array($audience, ['everyone', 'reader', 'author'], true)) {
            $audience = 'everyone';
        }
        $aud_pills = [
            'everyone' => __('Everyone', 'default'),
            'reader' => __('Readers', 'default'),
            'author' => __('Authors', 'default'),
        ];
        ob_start();
        ?>
        <div
            class="hw-gb hw-gb--catalog"
            data-hw-guidebook
            data-hw-gb-home="<?php echo esc_url(hw_guidebook_home_url()); ?>"
            data-hw-gb-initial-q="<?php echo esc_attr($search_q); ?>"
            data-hw-gb-audience="<?php echo esc_attr($audience); ?>"
        >
            <header class="hw-gb-hero hw-gb-hero--catalog">
                <h1 class="hw-gb-hero__title"><?php esc_html_e('The Guidebook', 'default'); ?></h1>
                <?php echo hw_guidebook_render_search_form($search_q, 'hero'); // phpcs:ignore ?>
            </header>

            <nav class="hw-gb-aud-pills" role="group" aria-label="<?php esc_attr_e('Filter guides by audience', 'default'); ?>" data-hw-gb-audience-bar>
                <?php foreach ($aud_pills as $aud_key => $aud_label) :
                    $on = $audience === $aud_key;
                    ?>
                    <button
                        type="button"
                        class="hw-gb-aud-pill<?php echo $on ? ' is-active' : ''; ?>"
                        data-hw-gb-aud-pill="<?php echo esc_attr($aud_key); ?>"
                        aria-pressed="<?php echo $on ? 'true' : 'false'; ?>"
                    ><?php echo esc_html($aud_label); ?></button>
                <?php endforeach; ?>
            </nav>

            <p class="hw-gb-results__summary" data-hw-gb-summary hidden></p>
            <p class="hw-gb-empty" data-hw-gb-empty hidden>
                <?php esc_html_e('No guides match. Try a section name like “Ledger”, or terms like “momentum”, “fan score”, or “confidence”.', 'default'); ?>
            </p>
            <div class="hw-gb-live-results" data-hw-gb-live-results hidden aria-live="polite"></div>

            <?php if ($search_q !== '') :
                $grouped = hw_guidebook_search_grouped($search_q, 48, $audience);
                $hit_count = 0;
                foreach ($grouped['sections'] as $sec_block) {
                    $hit_count += count($sec_block['articles']);
                }
                $hit_count += count($grouped['loose']);
                ?>
                <div class="hw-gb-results hw-gb-folios" data-hw-gb-ssr data-hw-gb-ssr-count="<?php echo esc_attr((string) $hit_count); ?>" aria-live="polite">
                    <p class="hw-gb-results__summary">
                        <?php
                        echo esc_html(sprintf(
                            /* translators: 1: search query, 2: result count */
                            _n('%2$d guide for “%1$s”', '%2$d guides for “%1$s”', $hit_count, 'default'),
                            $search_q,
                            $hit_count
                        ));
                        ?>
                    </p>
                    <?php if ($hit_count <= 0) : ?>
                        <p class="hw-gb-empty">
                            <?php
                            echo esc_html(sprintf(
                                __('No guides found for “%s”. Try a section name like “Ledger”, or terms like “momentum”, “fan score”, or “confidence”.', 'default'),
                                $search_q
                            ));
                            ?>
                        </p>
                    <?php else : ?>
                        <?php foreach ($grouped['sections'] as $sec_block) :
                            $count = count($sec_block['articles']);
                            ?>
                            <section class="hw-gb-folio" data-section="<?php echo esc_attr($sec_block['slug']); ?>">
                                <?php echo hw_guidebook_folio_head($sec_block['title'], $count); // phpcs:ignore ?>
                                <ul class="hw-gb-dir">
                                    <?php foreach ($sec_block['articles'] as $post) {
                                        echo hw_guidebook_render_article_card($post, 'dir', $audience, $search_q); // phpcs:ignore
                                    } ?>
                                </ul>
                                <?php if (in_array((string) ($sec_block['slug'] ?? ''), ['the-almanac', 'the-lexicon'], true)) : ?>
                                <a class="hw-gb-folio__all cbtn" href="<?php echo esc_url($sec_block['url']); ?>"><?php esc_html_e('View all', 'default'); ?></a>
                                <?php endif; ?>
                            </section>
                        <?php endforeach; ?>
                        <?php if (!empty($grouped['loose'])) : ?>
                            <section class="hw-gb-folio hw-gb-folio--loose">
                                <?php
                                echo hw_guidebook_folio_head( // phpcs:ignore
                                    !empty($grouped['sections'])
                                        ? __('More matches', 'default')
                                        : sprintf(__('Results for “%s”', 'default'), $search_q),
                                    count($grouped['loose'])
                                );
                                ?>
                                <ul class="hw-gb-dir">
                                    <?php foreach ($grouped['loose'] as $post) {
                                        echo hw_guidebook_render_article_card($post, 'dir', $audience, $search_q); // phpcs:ignore
                                    } ?>
                                </ul>
                            </section>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div
                class="hw-gb-folios"
                data-hw-gb-catalog
                aria-label="<?php esc_attr_e('Guidebook sections', 'default'); ?>"
                <?php echo $search_q !== '' ? 'hidden' : ''; ?>
            >
                <?php echo hw_guidebook_render_catalog_folios($audience); // phpcs:ignore ?>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_guidebook_render_sidebar')) {
    function hw_guidebook_render_sidebar($current_section_slug = '', $current_post_id = 0) {
        $defs = hw_guidebook_section_defs();
        ob_start();
        ?>
        <details class="hw-gb-nav-drawer md-slab" data-hw-gb-nav-drawer open>
            <summary class="hw-gb-nav-drawer__summary">
                <span class="hw-gb-nav-drawer__label"><?php esc_html_e('Sections & topics', 'default'); ?></span>
                <span class="hw-gb-folio__chev" aria-hidden="true"></span>
            </summary>
            <nav class="hw-gb-sidebar md-well" aria-label="<?php esc_attr_e('Guidebook sections', 'default'); ?>" data-hw-gb-sidebar>
                <?php foreach ($defs as $slug => $def) :
                    $term = get_term_by('slug', $slug, HW_GUIDE_SECTION_TAX);
                    if (!$term || is_wp_error($term)) {
                        continue;
                    }
                    $count = hw_guidebook_section_count((int) $term->term_id);
                    if ($count <= 0) {
                        continue;
                    }
                    $open = ($current_section_slug === $slug);
                    $articles = hw_guidebook_query_articles([
                        'posts_per_page' => 30,
                        'tax_query' => [[
                            'taxonomy' => HW_GUIDE_SECTION_TAX,
                            'field' => 'slug',
                            'terms' => [$slug],
                        ]],
                    ]);
                    ?>
                    <details class="hw-gb-sidebar__section" <?php echo $open ? 'open' : ''; ?>>
                        <summary>
                            <span class="hw-gb-sidebar__name"><?php echo esc_html($def['title']); ?></span>
                            <em><?php echo esc_html((string) $count); ?></em>
                        </summary>
                        <ul>
                            <?php foreach ($articles as $p) :
                                $ptitle = get_the_title($p);
                                if (function_exists('hw_guidebook_normalize_track_terminology')) {
                                    $ptitle = hw_guidebook_normalize_track_terminology($ptitle);
                                }
                                ?>
                                <li>
                                    <a
                                        class="<?php echo ((int) $p->ID === (int) $current_post_id) ? 'is-active' : ''; ?>"
                                        href="<?php echo esc_url(get_permalink($p)); ?>"
                                        <?php echo ((int) $p->ID === (int) $current_post_id) ? 'aria-current="page"' : ''; ?>
                                    ><?php echo esc_html($ptitle); ?></a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endforeach; ?>
            </nav>
        </details>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_guidebook_render_section_archive')) {
    function hw_guidebook_render_section_archive(WP_Term $term) {
        $slug = $term->slug;
        $defs = hw_guidebook_section_defs();
        $def = $defs[$slug] ?? ['title' => $term->name, 'blurb' => $term->description, 'icon' => 'book'];
        $articles = hw_guidebook_query_articles([
            'tax_query' => [[
                'taxonomy' => HW_GUIDE_SECTION_TAX,
                'field' => 'term_id',
                'terms' => [(int) $term->term_id],
            ]],
        ]);
        ob_start();
        ?>
        <div class="hw-gb hw-gb--section" data-hw-guidebook>
            <header class="hw-gb-top">
                <?php echo hw_guidebook_render_crumbs([[(string) $def['title'], '']]); // phpcs:ignore ?>
                <div class="hw-gb-top__row">
                    <h1 class="hw-gb-top__title"><?php echo esc_html($def['title']); ?></h1>
                    <?php echo hw_guidebook_render_search_form('', 'inline'); // phpcs:ignore ?>
                </div>
            </header>
            <div class="hw-gb-layout">
                <?php echo hw_guidebook_render_sidebar($slug, 0); // phpcs:ignore ?>
                <div class="hw-gb-main">
                    <div class="hw-gb-card-grid md-slab">
                        <?php foreach ($articles as $post) {
                            echo hw_guidebook_render_article_card($post); // phpcs:ignore
                        } ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_guidebook_render_single')) {
    /**
     * Single guide: sections tray, article, On this page TOC, and "Was this helpful?" footer.
     *
     * @return string
     */
    function hw_guidebook_render_single(WP_Post $post): string {
        $sections = get_the_terms($post->ID, HW_GUIDE_SECTION_TAX);
        $section = (!empty($sections) && !is_wp_error($sections)) ? $sections[0] : null;
        $section_slug = $section ? $section->slug : '';
        $tags = get_the_terms($post->ID, HW_GUIDE_TAG_TAX);
        $subtitle = (string) get_post_meta($post->ID, 'hw_guide_subtitle', true);
        $audience = (string) get_post_meta($post->ID, 'hw_guide_audience', true);
        $feature_url = (string) get_post_meta($post->ID, 'hw_guide_feature_url', true);
        $feature_label = (string) get_post_meta($post->ID, 'hw_guide_feature_label', true);
        if ($feature_label === '' && $feature_url !== '') {
            $feature_label = __('Open this feature', 'default');
        }
        $siblings = hw_guidebook_siblings($post->ID);
        $related = hw_guidebook_related($post->ID, 4);
        [$content, $toc] = hw_guidebook_toc_from_html(apply_filters('the_content', $post->post_content));
        if (function_exists('hw_guidebook_normalize_track_terminology')) {
            $content = hw_guidebook_normalize_track_terminology($content);
            $subtitle = hw_guidebook_normalize_track_terminology($subtitle);
        }
        $stats = function_exists('hw_guidebook_article_stats_html') ? hw_guidebook_article_stats_html($post) : '';
        $block = [];
        if ($stats !== '' && preg_match(
            '/<(?:address|article|aside|blockquote|div|dl|figure|figcaption|footer|h[1-6]|header|hr|main|nav|ol|p|pre|section|table|ul)\b/i',
            $content,
            $block,
            PREG_OFFSET_CAPTURE
        ) === 1) {
            $at = $block[0][1];
            $content = substr($content, 0, $at) . $stats . substr($content, $at);
        }
        $title = get_the_title($post);
        if (function_exists('hw_guidebook_normalize_track_terminology')) {
            $title = hw_guidebook_normalize_track_terminology($title);
        }
        $trail = [];
        if ($section) {
            $section_url = get_term_link($section);
            $trail[] = [(string) $section->name, is_wp_error($section_url) ? '' : (string) $section_url];
        }
        $trail[] = [$title, ''];

        ob_start();
        ?>
        <div class="hw-gb hw-gb--article" data-hw-guidebook>
            <header class="hw-gb-top">
                <?php echo hw_guidebook_render_crumbs($trail); // phpcs:ignore ?>
                <div class="hw-gb-top__row">
                    <h1 class="hw-gb-top__title"><?php echo esc_html($title); ?></h1>
                    <?php echo hw_guidebook_render_search_form('', 'inline'); // phpcs:ignore ?>
                </div>
            </header>
            <div class="hw-gb-layout<?php echo count($toc) > 0 ? ' has-toc' : ''; ?>">
                <?php echo hw_guidebook_render_sidebar($section_slug, (int) $post->ID); // phpcs:ignore ?>
                <div class="hw-gb-main">
                    <article class="hw-gb-article md-slab">
                        <div class="hw-gb-article__head">
                            <span class="md-chip hw-gb-pill"><?php echo esc_html(hw_guidebook_audience_label($audience)); ?></span>
                            <time datetime="<?php echo esc_attr(get_the_modified_date('c', $post)); ?>">
                                <?php echo esc_html(sprintf(__('Updated %s', 'default'), get_the_modified_date('', $post))); ?>
                            </time>
                            <?php if ($feature_url !== '') : ?>
                                <a class="cbtn pri hw-gb-article__cta" href="<?php echo esc_url($feature_url); ?>"><?php echo esc_html($feature_label); ?></a>
                            <?php endif; ?>
                        </div>
                        <?php if ($subtitle !== '') : ?>
                            <p class="hw-gb-article__subtitle"><?php echo esc_html($subtitle); ?></p>
                        <?php endif; ?>
                        <div class="hw-gb-article__body prose">
                            <?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </div>
                        <?php if (!empty($tags) && !is_wp_error($tags)) : ?>
                            <div class="hw-gb-tags" aria-label="<?php esc_attr_e('Guide topics', 'default'); ?>">
                                <?php foreach ($tags as $tag_term) : ?>
                                    <a class="hw-gb-tag-chip" href="<?php echo esc_url(hw_guidebook_home_url(['hw_gb_q' => $tag_term->name])); ?>">#<?php echo esc_html($tag_term->name); ?></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </article>

                    <?php echo function_exists('hw_guidebook_render_helpful_section') ? hw_guidebook_render_helpful_section($post) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

                    <nav class="hw-gb-pager" aria-label="<?php esc_attr_e('Adjacent guides', 'default'); ?>">
                        <?php if ($siblings['prev']) : ?>
                            <a class="hw-gb-pager__prev md-well" href="<?php echo esc_url(get_permalink($siblings['prev'])); ?>">
                                <span><?php esc_html_e('Previous', 'default'); ?></span>
                                <strong><?php echo esc_html(get_the_title($siblings['prev'])); ?></strong>
                            </a>
                        <?php else : ?>
                            <span></span>
                        <?php endif; ?>
                        <?php if ($siblings['next']) : ?>
                            <a class="hw-gb-pager__next md-well" href="<?php echo esc_url(get_permalink($siblings['next'])); ?>">
                                <span><?php esc_html_e('Next', 'default'); ?></span>
                                <strong><?php echo esc_html(get_the_title($siblings['next'])); ?></strong>
                            </a>
                        <?php endif; ?>
                    </nav>

                    <?php if ($related) : ?>
                        <section class="hw-gb-related md-slab">
                            <h2><?php esc_html_e('Related guides', 'default'); ?></h2>
                            <div class="hw-gb-card-grid">
                                <?php foreach ($related as $r) {
                                    echo hw_guidebook_render_article_card($r); // phpcs:ignore
                                } ?>
                            </div>
                        </section>
                    <?php endif; ?>

                    <footer class="hw-gb-help-foot md-slab">
                        <h2><?php esc_html_e('Still need help?', 'default'); ?></h2>
                        <p>
                            <a class="cbtn" href="<?php echo esc_url(hw_guidebook_home_url()); ?>"><?php esc_html_e('Guidebook home', 'default'); ?></a>
                            <?php if ($section) : ?>
                                <a class="cbtn pri" href="<?php echo esc_url(get_term_link($section)); ?>"><?php echo esc_html($section->name); ?></a>
                            <?php endif; ?>
                        </p>
                    </footer>
                </div>
                <?php if (count($toc) > 0) : ?>
                    <aside class="hw-gb-toc md-slab" aria-label="<?php esc_attr_e('On this page', 'default'); ?>">
                        <h2><?php esc_html_e('On this page', 'default'); ?></h2>
                        <ul class="md-well" data-hw-gb-toc>
                            <?php foreach ($toc as $i => $entry) : ?>
                                <li><a href="#<?php echo esc_attr($entry[0]); ?>"<?php if ($i === 0) : ?> class="is-active" aria-current="location"<?php endif; ?>><?php echo esc_html($entry[1]); ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </aside>
                <?php endif; ?>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

/* ============================================================
   SHORTCODE + TEMPLATES
============================================================ */

if (!function_exists('hw_guidebook_shortcode')) {
    function hw_guidebook_shortcode($atts = []) {
        unset($atts);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
        $q = isset($_GET['hw_gb_q']) ? sanitize_text_field(wp_unslash($_GET['hw_gb_q'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
        $section = isset($_GET['hw_gb_section']) ? sanitize_title(wp_unslash($_GET['hw_gb_section'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
        $aud = isset($_GET['hw_gb_aud']) ? sanitize_key(wp_unslash($_GET['hw_gb_aud'])) : 'everyone';
        if ($section !== '') {
            $term = get_term_by('slug', $section, HW_GUIDE_SECTION_TAX);
            if ($term && !is_wp_error($term)) {
                return hw_guidebook_render_section_archive($term);
            }
        }
        return hw_guidebook_render_landing($q, $aud);
    }
}
add_shortcode('hearthwrite_guidebook', 'hw_guidebook_shortcode');

add_filter('template_include', static function ($template) {
    if (is_singular(HW_GUIDE_CPT) || is_tax(HW_GUIDE_SECTION_TAX)) {
        $custom = trailingslashit(get_stylesheet_directory()) . 'PHP/templates/guidebook-shell.php';
        if (is_readable($custom)) {
            return $custom;
        }
    }
    return $template;
}, 40);

add_filter('document_title_parts', static function ($parts) {
    if (is_singular(HW_GUIDE_CPT)) {
        $parts['title'] = get_the_title() . ' — ' . __('Guidebook', 'default');
    } elseif (is_tax(HW_GUIDE_SECTION_TAX)) {
        $term = get_queried_object();
        if ($term instanceof WP_Term) {
            $parts['title'] = $term->name . ' — ' . __('Guidebook', 'default');
        }
    }
    return $parts;
});
