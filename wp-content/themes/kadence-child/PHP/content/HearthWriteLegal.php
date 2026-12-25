<?php
/**
 * Public Terms of Service + Privacy Policy pages (P-LEGAL).
 *
 * Source of truth: docs/legal/TERMS.md and docs/legal/PRIVACY.md
 * Shortcodes: [hearthwrite_terms] [hearthwrite_privacy]
 * Auto-ensures WP pages at /terms/ and /privacy/.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_legal_docs_dir')) {
    function hw_legal_docs_dir() {
        return trailingslashit(ABSPATH) . 'docs/legal/';
    }
}

if (!function_exists('hw_legal_contact_email')) {
    function hw_legal_contact_email() {
        return 'support@hearthwrite.com';
    }
}

if (!function_exists('hw_legal_urls')) {
    function hw_legal_urls() {
        $terms = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('terms', '/terms/')
            : home_url('/terms/');
        $privacy = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('privacy', '/privacy/')
            : home_url('/privacy/');
        return [
            'terms' => $terms,
            'privacy' => $privacy,
        ];
    }
}

if (!function_exists('hw_legal_is_page')) {
    function hw_legal_is_page($which = 'any') {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return false;
        }
        $slug = (string) $post->post_name;
        $content = (string) $post->post_content;
        $is_terms = ($slug === 'terms' || has_shortcode($content, 'hearthwrite_terms'));
        $is_privacy = ($slug === 'privacy' || has_shortcode($content, 'hearthwrite_privacy'));
        if ($which === 'terms') {
            return $is_terms;
        }
        if ($which === 'privacy') {
            return $is_privacy;
        }
        return $is_terms || $is_privacy;
    }
}

if (!function_exists('hw_legal_ensure_pages')) {
    function hw_legal_ensure_pages() {
        $version = 'p-legal-2026-09-28';
        if (get_option('hw_legal_pages_v') === $version) {
            return;
        }

        $defs = [
            'terms' => [
                'title' => 'Terms of Service',
                'shortcode' => '[hearthwrite_terms]',
                'tag' => 'hearthwrite_terms',
            ],
            'privacy' => [
                'title' => 'Privacy Policy',
                'shortcode' => '[hearthwrite_privacy]',
                'tag' => 'hearthwrite_privacy',
            ],
        ];

        foreach ($defs as $slug => $def) {
            $existing = get_page_by_path($slug, OBJECT, 'page');
            if ($existing instanceof WP_Post) {
                $update = [
                    'ID' => $existing->ID,
                    'post_title' => $def['title'],
                    'post_status' => 'publish',
                ];
                if (!has_shortcode((string) $existing->post_content, $def['tag'])) {
                    $update['post_content'] = $def['shortcode'];
                }
                wp_update_post($update);
                $page_id = (int) $existing->ID;
            } else {
                $inserted = wp_insert_post([
                    'post_title' => $def['title'],
                    'post_name' => $slug,
                    'post_status' => 'publish',
                    'post_type' => 'page',
                    'post_content' => $def['shortcode'],
                ], true);
                if (is_wp_error($inserted) || !(int) $inserted) {
                    continue;
                }
                $page_id = (int) $inserted;
            }
            update_option('hw_legal_' . $slug . '_page_id', $page_id);
            if ($slug === 'privacy') {
                update_option('wp_page_for_privacy_policy', $page_id);
            }
        }

        update_option('hw_legal_pages_v', $version);
    }
}
add_action('init', 'hw_legal_ensure_pages', 31);

if (!function_exists('hw_legal_read_markdown')) {
    function hw_legal_read_markdown($basename) {
        $path = hw_legal_docs_dir() . $basename;
        if (!is_readable($path)) {
            return '';
        }
        $raw = file_get_contents($path);
        return is_string($raw) ? $raw : '';
    }
}

if (!function_exists('hw_legal_inline_format')) {
    function hw_legal_inline_format($text) {
        $text = (string) $text;
        if ($text === '') {
            return '';
        }

        // Split on bold / URL / email tokens; escape plain runs (UTF-8 safe).
        $pattern = '/(\*\*(.+?)\*\*|https?:\/\/[^\s<>"\)]+|[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})/is';
        $parts = preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) {
            return esc_html($text);
        }

        $out = '';
        $n = count($parts);
        for ($i = 0; $i < $n; $i++) {
            $chunk = $parts[$i];
            if ($chunk === '' || $chunk === null) {
                continue;
            }
            if (preg_match('/^\*\*(.+)\*\*$/s', $chunk, $m)) {
                $out .= '<strong>' . esc_html($m[1]) . '</strong>';
                // preg_split with capturing groups also emits the inner group — skip duplicate.
                if (($i + 1) < $n && $parts[$i + 1] === $m[1]) {
                    $i++;
                }
                continue;
            }
            if (preg_match('/^https?:\/\//i', $chunk)) {
                $url = rtrim($chunk, '.,;:');
                $out .= '<a href="' . esc_url($url) . '" rel="noopener noreferrer">' . esc_html($url) . '</a>';
                continue;
            }
            if (preg_match('/^[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}$/i', $chunk)) {
                $out .= '<a href="mailto:' . esc_attr($chunk) . '">' . esc_html($chunk) . '</a>';
                continue;
            }
            $out .= esc_html($chunk);
        }

        return $out;
    }
}

if (!function_exists('hw_legal_heading_label')) {
    /**
     * Section label for the TOC and h2: drop "N. " numbering and a trailing "(note)".
     *
     * @param string $text
     * @return string
     */
    function hw_legal_heading_label($text) {
        $label = preg_replace('/^\d+\.\s+/', '', trim((string) $text));
        $label = preg_replace('/\s*\([^)]*\)\s*$/', '', (string) $label);
        return trim((string) $label);
    }
}

if (!function_exists('hw_legal_markdown_to_html')) {
    /**
     * @param string                                  $markdown
     * @param array<int,array<string,string>>|null    $toc Filled with h2 sections when passed.
     * @return string
     */
    function hw_legal_markdown_to_html($markdown, ?array &$toc = null) {
        $markdown = str_replace(["\r\n", "\r"], "\n", (string) $markdown);
        $lines = explode("\n", $markdown);
        $html = '';
        $in_list = false;
        $para = [];

        $flush_para = static function () use (&$para, &$html) {
            if (!$para) {
                return;
            }
            $joined = trim(implode(' ', $para));
            $para = [];
            if ($joined === '') {
                return;
            }
            if (preg_match('/^\*\*[^*]+\*\*:/', $joined)) {
                $html .= '<p class="hw-legal-doc__meta-line">' . hw_legal_inline_format($joined) . '</p>';
                return;
            }
            $html .= '<p>' . hw_legal_inline_format($joined) . '</p>';
        };

        $close_list = static function () use (&$in_list, &$html) {
            if ($in_list) {
                $html .= '</ul>';
                $in_list = false;
            }
        };

        foreach ($lines as $line) {
            $trim = rtrim($line);

            if ($trim === '') {
                $flush_para();
                $close_list();
                continue;
            }

            if (preg_match('/^(#{1,3})\s+(.+)$/', $trim, $m)) {
                $flush_para();
                $close_list();
                $level = strlen($m[1]);
                $tag = 'h' . $level;
                $class = $level === 1 ? 'hw-legal-doc__title' : 'hw-legal-doc__heading';
                $id_attr = '';
                $text = $m[2];
                if ($level === 2) {
                    $text = hw_legal_heading_label($m[2]);
                    $id = 'hw-legal-' . sanitize_title($text);
                    $id_attr = ' id="' . esc_attr($id) . '"';
                    if ($toc !== null) {
                        $toc[] = ['id' => $id, 'label' => $text];
                    }
                }
                $html .= '<' . $tag . ' class="' . esc_attr($class) . '"' . $id_attr . '>' . hw_legal_inline_format($text) . '</' . $tag . '>';
                continue;
            }

            if (preg_match('/^[-*]\s+(.+)$/', $trim, $m)) {
                $flush_para();
                if (!$in_list) {
                    $html .= '<ul class="hw-legal-doc__list">';
                    $in_list = true;
                }
                $html .= '<li>' . hw_legal_inline_format($m[1]) . '</li>';
                continue;
            }

            $close_list();
            if (substr($line, -2) === '  ' && preg_match('/^\*\*[^*]+\*\*:/', $trim)) {
                $flush_para();
                $html .= '<p class="hw-legal-doc__meta-line">' . hw_legal_inline_format(rtrim($trim)) . '</p>';
                continue;
            }
            $para[] = $trim;
        }

        $flush_para();
        $close_list();

        return $html;
    }
}

if (!function_exists('hw_legal_render_document')) {
    function hw_legal_render_document($which) {
        $which = $which === 'privacy' ? 'privacy' : 'terms';
        $file = $which === 'privacy' ? 'PRIVACY.md' : 'TERMS.md';
        $title = $which === 'privacy' ? __('Privacy Policy', 'default') : __('Terms of Service', 'default');
        $md = hw_legal_read_markdown($file);
        $email = hw_legal_contact_email();

        if ($md === '') {
            return '<section class="hw-legal-doc" aria-label="' . esc_attr__('Legal document', 'default') . '">'
                . '<p>' . esc_html__('This legal document is temporarily unavailable.', 'default') . '</p>'
                . '</section>';
        }

        $updated = '';
        if (preg_match('/^\*\*Last updated:\*\*\s*(.+?)\s*$/mi', $md, $um)) {
            $ts = strtotime($um[1]);
            $updated = $ts ? date_i18n('M j, Y', $ts) : $um[1];
        }
        $site = '';
        if (preg_match('/^\*\*Site:\*\*\s*(.+?)\s*$/mi', $md, $sm)) {
            $site = trim($sm[1]);
        }
        $operator = '';
        if (preg_match('/^\*\*Operator:\*\*\s*(.+?)\s*$/mi', $md, $om)) {
            $operator = trim($om[1]);
        }
        // Title + Last updated / Site / Operator in the page header; Contact stays in the sidebar.
        // Body starts at the first ## so the preamble is not duplicated in the prose.
        $first_h2 = strpos($md, "\n## ");
        $toc = [];
        $body = hw_legal_markdown_to_html($first_h2 === false ? $md : substr($md, $first_h2 + 1), $toc);

        ob_start();
        ?>
        <article class="hw-legal-doc" data-hw-legal="<?php echo esc_attr($which); ?>">
            <header class="hw-legal-doc__head">
                <div class="hw-legal-doc__intro">
                    <h1 class="hw-legal-doc__title"><?php echo esc_html($title); ?></h1>
                    <?php if ($site !== '' || $operator !== '') : ?>
                        <div class="hw-legal-doc__meta">
                            <?php if ($site !== '') : ?>
                                <p class="hw-legal-doc__meta-line">
                                    <strong><?php esc_html_e('Site', 'default'); ?>:</strong>
                                    <?php echo hw_legal_inline_format($site); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper ?>
                                </p>
                            <?php endif; ?>
                            <?php if ($operator !== '') : ?>
                                <p class="hw-legal-doc__meta-line">
                                    <strong><?php esc_html_e('Operator', 'default'); ?>:</strong>
                                    <?php echo hw_legal_inline_format($operator); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper ?>
                                </p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ($updated !== '') : ?>
                    <p class="hw-legal-doc__date"><?php echo esc_html($updated); ?></p>
                <?php endif; ?>
            </header>
            <div class="hw-legal-doc__layout">
                <aside class="hw-legal-doc__toc">
                    <nav aria-label="<?php esc_attr_e('Sections', 'default'); ?>">
                        <?php foreach ($toc as $item) : ?>
                            <a href="#<?php echo esc_attr($item['id']); ?>"><?php echo esc_html($item['label']); ?></a>
                        <?php endforeach; ?>
                    </nav>
                    <p class="hw-legal-doc__ask">
                        <?php esc_html_e('Questions:', 'default'); ?>
                        <a class="hw-legal-doc__mail" href="mailto:<?php echo esc_attr($email); ?>"><?php echo esc_html($email); ?></a>
                    </p>
                </aside>
                <div class="hw-legal-doc__prose">
                    <?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            </div>
        </article>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_legal_shortcode_terms')) {
    function hw_legal_shortcode_terms() {
        return hw_legal_render_document('terms');
    }
}
add_shortcode('hearthwrite_terms', 'hw_legal_shortcode_terms');

if (!function_exists('hw_legal_shortcode_privacy')) {
    function hw_legal_shortcode_privacy() {
        return hw_legal_render_document('privacy');
    }
}
add_shortcode('hearthwrite_privacy', 'hw_legal_shortcode_privacy');

if (!function_exists('hw_legal_enqueue_assets')) {
    function hw_legal_enqueue_assets() {
        if (is_admin()) {
            return;
        }
        $dir = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $css = $dir . 'CSS/HearthWriteLegal.css';
        if (!is_readable($css)) {
            return;
        }
        $deps = [];
        $fe = $dir . 'CSS/HearthWriteFrontendTokens.css';
        if (is_readable($fe)) {
            if (!wp_style_is('kchw-hw-frontend-tokens', 'enqueued') && !wp_style_is('kchw-hw-frontend-tokens', 'registered')) {
                wp_enqueue_style(
                    'kchw-hw-frontend-tokens',
                    $uri . 'CSS/HearthWriteFrontendTokens.css',
                    [],
                    (string) filemtime($fe)
                );
            }
            $deps[] = 'kchw-hw-frontend-tokens';
        }
        // After GlobalNav (pri 99) so footer-band canvas paint wins over transparent chrome seams.
        foreach (['hw-reader-palettes', 'kchw-hw-global-nav', 'kchw-hw-theme-packs'] as $handle) {
            if (wp_style_is($handle, 'enqueued') || wp_style_is($handle, 'registered')) {
                $deps[] = $handle;
            }
        }
        wp_enqueue_style(
            'hw-legal',
            $uri . 'CSS/HearthWriteLegal.css',
            $deps,
            (string) filemtime($css)
        );
    }
}
add_action('wp_enqueue_scripts', 'hw_legal_enqueue_assets', 110);

add_filter('body_class', static function ($classes) {
    if (!function_exists('hw_legal_is_page') || !hw_legal_is_page()) {
        return $classes;
    }
    $classes[] = 'hw-legal-page';
    $classes[] = 'hw-hide-entry-title';
    return $classes;
});

if (!function_exists('hw_clay_footer_page_url')) {
    /**
     * @param string $path
     * @param string $fallback
     * @return string
     */
    function hw_clay_footer_page_url($path, $fallback) {
        if (function_exists('hw_get_page_url_by_path')) {
            return (string) hw_get_page_url_by_path($path, $fallback);
        }
        return home_url($fallback);
    }
}

if (!function_exists('hw_clay_footer_links')) {
    /**
     * Clay footer links. Privacy and Terms come from hw_legal_urls().
     * Help is the Guidebook. About and Guidelines are their pages.
     *
     * @return list<array{label:string,url:string}>
     */
    function hw_clay_footer_links() {
        $legal = function_exists('hw_legal_urls') ? hw_legal_urls() : ['terms' => home_url('/terms/'), 'privacy' => home_url('/privacy/')];
        $help = function_exists('hw_guidebook_home_url')
            ? (string) hw_guidebook_home_url()
            : hw_clay_footer_page_url('guidebook', '/guidebook/');
        return [
            ['label' => esc_html__('About', 'default'), 'url' => hw_clay_footer_page_url('about', '/about/')],
            ['label' => esc_html__('Founding Authors', 'default'), 'url' => hw_clay_footer_page_url('founding-authors', '/founding-authors/')],
            ['label' => esc_html__('Affiliates', 'default'), 'url' => hw_clay_footer_page_url('affiliates', '/affiliates/')],
            ['label' => esc_html__('Guidelines', 'default'), 'url' => hw_clay_footer_page_url('guidelines', '/guidelines/')],
            ['label' => esc_html__('Help', 'default'), 'url' => $help],
            ['label' => esc_html__('Privacy', 'default'), 'url' => (string) ($legal['privacy'] ?? home_url('/privacy/'))],
            ['label' => esc_html__('Terms', 'default'), 'url' => (string) ($legal['terms'] ?? home_url('/terms/'))],
        ];
    }
}

if (!function_exists('hw_clay_footer_html')) {
    /**
     * Locked clay footer (.foot.cfoot): flame, About, Guidelines, Help, Privacy, Terms, copyright.
     *
     * @return void
     */
    function hw_clay_footer_html() {
        $home = function_exists('home_url') ? home_url('/') : '/';
        $year = function_exists('wp_date') ? wp_date('Y') : gmdate('Y');
        echo '<footer class="foot cfoot">';
        echo '<a class="flogo" href="' . esc_url($home) . '">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static flame mark; fills use --cbtn.
        echo '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="var(--cbtn)" d="M12 2c.8 4 6 6.2 6 11.6A6 6 0 0 1 12 19.6a6 6 0 0 1-6-6c0-2.8 1.6-4.2 2.8-5.8.4 2 1.2 3 2.2 3.5C10.6 8 11 5 12 2z"/><path fill="none" stroke="var(--cbtn)" stroke-width="1.6" d="M4 21.5h16"/></svg>';
        echo esc_html('Hearthwrite');
        echo '</a>';
        echo '<nav aria-label="' . esc_attr__('Footer', 'default') . '">';
        foreach (hw_clay_footer_links() as $link) {
            $text = isset($link['label']) ? (string) $link['label'] : '';
            $url = isset($link['url']) ? (string) $link['url'] : '';
            if ($text === '' || $url === '') {
                continue;
            }
            echo '<a href="' . esc_url($url) . '">' . esc_html($text) . '</a>';
        }
        echo '</nav>';
        echo '<span class="meta">' . esc_html('© ' . $year . ' Hearthwrite') . '</span>';
        echo '</footer>';
    }
}

if (!function_exists('hw_legal_footer_html')) {
    /**
     * Site footer (clay).
     *
     * @return void
     */
    function hw_legal_footer_html() {
        hw_clay_footer_html();
    }
}
add_action('kadence_footer_html', 'hw_legal_footer_html', 20);

if (!function_exists('hw_legal_strip_theme_credit')) {
    /**
     * Remove Kadence {theme-credit} placeholder (and expanded credit HTML if present).
     * Keeps {copyright} {year} {site-title} and any custom footer HTML.
     */
    function hw_legal_strip_theme_credit($content) {
        if (!is_string($content) || $content === '') {
            return $content;
        }
        $content = str_replace('{theme-credit}', '', $content);
        // Belt: expanded credit if a saved theme_mod already replaced the placeholder.
        $stripped = preg_replace(
            '#\s*[-]?\s*WordPress Theme by\s*<a[^>]*kadencewp\.com[^>]*>.*?</a>#i',
            '',
            $content
        );
        if (is_string($stripped)) {
            $content = $stripped;
        }
        $stripped = preg_replace(
            '#\s*<a[^>]*href=["\'][^"\']*kadencewp\.com[^"\']*["\'][^>]*>.*?</a>#i',
            '',
            $content
        );
        if (is_string($stripped)) {
            $content = $stripped;
        }
        $content = trim(preg_replace('/[ \t]+/', ' ', $content));
        return $content;
    }
}

if (!function_exists('hw_legal_replace_kadence_credit')) {
    function hw_legal_replace_kadence_credit($content) {
        return hw_legal_strip_theme_credit($content);
    }
}
add_filter('theme_mod_footer_html_content', 'hw_legal_replace_kadence_credit');

/**
 * Kadence option() falls back to defaults when footer_html_content is unset.
 * That path bypasses theme_mod_* filters, so strip credit from defaults too.
 */
add_filter('kadence_theme_options_defaults', static function ($defaults) {
    if (!is_array($defaults)) {
        return $defaults;
    }
    if (isset($defaults['footer_html_content']) && is_string($defaults['footer_html_content'])) {
        $defaults['footer_html_content'] = hw_legal_strip_theme_credit($defaults['footer_html_content']);
    }
    return $defaults;
});
