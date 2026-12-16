<?php
/**
 * Homepage shortcode, bleed chrome, card DTOs, and React island payload.
 * Loaded by HearthWriteCoreSystems.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteHomepageData.php';
require_once __DIR__ . '/HearthWriteHomepageReader.php';
require_once __DIR__ . '/HearthWriteHomepageHero.php';

/* ============================================================
   HOMEPAGE SHORTCODE (SNAPSHOT-DRIVEN)
============================================================ */

/**
 * True when the main singular template contains [hearthwrite_homepage] — used for full-bleed body styles only.
 */
function hw_homepage_is_bleed_page() {
    static $cached = null;
    if ($cached !== null) return $cached;
    if (is_admin() || (defined('WP_INSTALLING') && WP_INSTALLING)) {
        $cached = false;
        return $cached;
    }
    if ((bool) apply_filters('hw_homepage_force_bleed', false)) {
        $cached = true;
        return $cached;
    }
    if (!is_singular()) {
        $cached = false;
        return $cached;
    }
    $post = get_queried_object();
    if (!$post instanceof WP_Post) {
        $cached = false;
        return $cached;
    }
    $cached = has_shortcode((string) $post->post_content, 'hearthwrite_homepage');
    return $cached;
}

function hw_homepage_body_class_bleed($classes) {
    if (!hw_homepage_is_bleed_page()) {
        return $classes;
    }
    if (function_exists('hw_homepage_react_enabled') && hw_homepage_react_enabled()) {
        $classes[] = 'hw-homepage-react';
        return $classes;
    }
    $classes[] = 'hw-homepage-bleed';
    if (function_exists('hw_homepage_hearth_flanks_enabled') && hw_homepage_hearth_flanks_enabled()) {
        $classes[] = 'hw-hearth-flanks-home';
    }
    return $classes;
}
add_filter('body_class', 'hw_homepage_body_class_bleed');
add_action('wp', static function () {
    hw_homepage_is_bleed_page();
}, 0);

/**
 * Homepage D2 Quiet hearth flanks (shelves L / fireplace R) — on by default for bleed homepage.
 * Off: define HW_HOME_HEARTH_FLANKS as false, or:
 *   add_filter( 'hw_homepage_hearth_flanks_enabled', '__return_false' );
 */
function hw_homepage_hearth_flanks_enabled() {
    if (defined('HW_HOME_HEARTH_FLANKS')) {
        return (bool) HW_HOME_HEARTH_FLANKS;
    }
    return (bool) apply_filters('hw_homepage_hearth_flanks_enabled', true);
}

/**
 * Asset URLs for D2 Quiet full-bleed room atmosphere.
 *
 * @return array{atmosphere:string}
 */
function hw_homepage_hearth_flanks_urls() {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $cached = ['atmosphere' => ''];
    if (!function_exists('get_stylesheet_directory') || !function_exists('get_stylesheet_directory_uri')) {
        return $cached;
    }
    $dir = trailingslashit(get_stylesheet_directory());
    $uri = trailingslashit(get_stylesheet_directory_uri());
    $candidates = [
        'assets/backgrounds/hw-hearth-quiet-atmosphere.webp',
    ];
    foreach ($candidates as $rel) {
        if (!is_readable($dir . $rel)) {
            continue;
        }
        $ver = (string) filemtime($dir . $rel);
        $cached['atmosphere'] = $uri . $rel . '?v=' . rawurlencode($ver);
        break;
    }
    return $cached;
}

/**
 * React homepage island (on by default). Disable:
 *   define('HW_HOMEPAGE_REACT', false);
 * QA: ?hw_ui=php forces PHP fallback; ?hw_ui=react forces the island
 * (manage_options, or any logged-in user when WP_DEBUG).
 */
if (!function_exists('hw_homepage_react_enabled')) {
    function hw_homepage_react_enabled() {
        if (function_exists('hw_react_flag_enabled')) {
            return hw_react_flag_enabled('HW_HOMEPAGE_REACT', 'hw_homepage_react_enabled');
        }
        if (defined('HW_HOMEPAGE_REACT')) {
            return (bool) HW_HOMEPAGE_REACT;
        }
        return (bool) apply_filters('hw_homepage_react_enabled', true);
    }
}

/**
 * Theme ornament URL for homepage atmosphere (empty if missing).
 *
 * @param string $rel Path relative to the child theme root.
 */
function hw_homepage_ornament_url($rel) {
    $rel = ltrim((string) $rel, '/');
    if ($rel === '' || !function_exists('get_stylesheet_directory')) {
        return '';
    }
    $path = trailingslashit(get_stylesheet_directory()) . $rel;
    if (!is_readable($path)) {
        return '';
    }
    return trailingslashit(get_stylesheet_directory_uri()) . $rel . '?v=' . rawurlencode((string) filemtime($path));
}

function hw_homepage_enqueue_assets() {
    static $loaded = false;
    if ($loaded) return;
    if (
        (function_exists('hw_homepage_react_shell_active') && hw_homepage_react_shell_active())
        || (function_exists('hw_homepage_react_enabled') && hw_homepage_react_enabled())
        || (function_exists('hw_explore_react_shell_active') && hw_explore_react_shell_active())
        || (function_exists('hw_collections_react_shell_active') && hw_collections_react_shell_active())
    ) {
        return;
    }
    if (wp_style_is('kchw-hw-homepage', 'enqueued') || wp_style_is('kchw-hw-homepage', 'registered')) {
        $loaded = true;
        return;
    }
    $loaded = true;
    $css_file = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'CSS' . DIRECTORY_SEPARATOR . 'HearthWriteHomepage.css';
    $style_ver = file_exists($css_file) ? (string) filemtime($css_file) : HW_CORE_VERSION;
    wp_register_style('hw-homepage-style', false, [], $style_ver);
    wp_enqueue_style('hw-homepage-style');
    if (file_exists($css_file)) {
        $css = file_get_contents($css_file);
        if (is_string($css) && $css !== '') {
            wp_add_inline_style('hw-homepage-style', $css);
        }
    }
}

/** Inline SVG for Latest Updates metrics (stroke icons, currentColor). */

function hw_home_metric_svg($which) {
    $which = sanitize_key($which);
    if ($which === 'eye') {
        return '<svg class="hw-home-metric-svg" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" d="M1 12s4.5-7 11-7 11 7 11 7-4.5 7-11 7S1 12 1 12z"/><circle fill="none" stroke="currentColor" stroke-width="1.85" cx="12" cy="12" r="3.25"/></svg>';
    }
    if ($which === 'readers') {
        return '<svg class="hw-home-metric-svg" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle fill="none" stroke="currentColor" stroke-width="1.85" cx="9" cy="7" r="4"/><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>';
    }
    if ($which === 'star') {
        return '<svg class="hw-home-metric-svg" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linejoin="round" d="M12 2.5l2.6 5.9 6.4.6-4.8 4.3 1.4 6.3L12 16.9 6.2 19.6l1.4-6.3L2.8 8.9l6.4-.6L12 2.5z"/></svg>';
    }
    if ($which === 'chapters') {
        return '<svg class="hw-home-metric-svg" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" d="M5 4.5h11a2 2 0 0 1 2 2v11.5H7a2 2 0 0 1-2-2V4.5z"/><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" d="M8 8.5h7M8 12h5"/></svg>';
    }
    return '';
}

function hw_home_card_rank_markup($rank) {
    $rank = max(0, (int) $rank);
    if ($rank <= 0) {
        return '';
    }
    // File medals when present; else shared numeric kit badge (H3 .rk).
    if ($rank <= 3 && function_exists('hw_rank_icon_name') && function_exists('hw_icon')) {
        $medal = (($n = hw_rank_icon_name($rank)) !== '') ? hw_icon($n, 'hw-home-card-rank__medal') : '';
        if (is_string($medal) && $medal !== '') {
            return '<span class="hw-home-card-rank hw-home-card-rank--medal" aria-hidden="true">' . $medal . '</span>';
        }
    }
    $top = $rank <= 3 ? ' hw-home-card-rank--top' : '';
    return '<span class="hw-home-card-rank' . $top . '" aria-hidden="true">' . esc_html((string) $rank) . '</span>';
}
/** @param array<string,mixed> $story Inline --hw-cloth-* from story cloth pair. */
function hw_home_card_cloth_style(array $story): string {
    $c = (isset($story['cloth']) && is_array($story['cloth'])) ? $story['cloth'] : null;
    return (is_array($c) && !empty($c[0]) && !empty($c[1]) && is_string($c[0]) && is_string($c[1]))
        ? ('--hw-cloth-bg:' . $c[0] . ';--hw-cloth-fg:' . $c[1] . ';') : '';
}

function hw_home_render_card($story, $for_rail = false, $variant = '', $rank = 0) {
    if (!empty($story['_hw_placeholder'])) {
        hw_home_render_placeholder_strip_card((int) ($story['_slot'] ?? 0));
        return;
    }
    $rail = $for_rail ? ' hw-home-card--rail' : '';
    $extra_class = !empty($story['_hw_card_class']) ? ' ' . sanitize_html_class((string) $story['_hw_card_class']) : '';
    $variant_key = sanitize_key((string) $variant);
    $explore_rail = $for_rail && $variant_key === 'explore';
    $rising_card = $variant_key === 'rising';
    $rank = max(0, (int) $rank);
    $genre_label = (string) ($story['genre'] ?? '');
    $genre_slug = sanitize_title($genre_label);
    $cover_url = (string) ($story['cover'] ?? '');
    $cover_alt = (string) ($story['title'] ?? '');
    ?>
    <article class="hw-home-card<?php echo esc_attr($rail) . ($rising_card ? ' hw-home-card--rising' : '') . ($extra_class !== '' ? esc_attr($extra_class) : ''); ?><?php echo $rank > 0 ? ' hw-home-card--ranked' : ''; ?>">
        <a class="hw-home-card-cover" href="<?php echo esc_url($story['url']); ?>">
            <?php if ($rank > 0): ?><?php echo hw_home_card_rank_markup($rank); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output escaped inside hw_home_card_rank_markup(). ?><?php endif; ?>
            <?php if ($cover_url === ''): $cloth_style = hw_home_card_cloth_style($story); ?>
                <span class="hw-home-card-imprint"<?php echo $cloth_style !== '' ? ' style="' . esc_attr($cloth_style) . '"' : ''; ?>><b><?php echo esc_html((string) ($story['title'] ?? '')); ?></b><?php if (!empty($story['author'])): ?><em><?php echo esc_html((string) $story['author']); ?></em><?php endif; ?></span>
            <?php else: ?>
                <img src="<?php echo esc_url($cover_url); ?>" alt="<?php echo esc_attr($cover_alt); ?>" loading="<?php echo $rank === 1 ? 'eager' : 'lazy'; ?>" decoding="async">
            <?php endif; ?>
        </a>
        <div class="hw-home-card-body">
            <?php if ($genre_label !== ''): ?>
            <small class="hw-home-chip hw-genre-chip" data-genre="<?php echo esc_attr($genre_slug); ?>"><?php echo esc_html($genre_label); ?></small>
            <?php endif; ?>
            <?php
            $story_id_for_badges = (int) ($story['id'] ?? 0);
            if ($story_id_for_badges > 0 && function_exists('hw_public_story_badge_html')) {
                $badge_html = hw_public_story_badge_html($story_id_for_badges, 'hw-home-public-badge');
                if ($badge_html !== '') {
                    echo '<div class="hw-home-card-badges">' . $badge_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                }
            }
            ?>
            <h3><a href="<?php echo esc_url($story['url']); ?>"><?php echo esc_html($story['title']); ?></a></h3>
            <?php if (!$for_rail): ?>
            <p class="hw-home-card-excerpt"><?php echo esc_html($story['excerpt']); ?></p>
            <?php endif; ?>
            <div class="hw-home-card-meta<?php
                echo $for_rail ? ' hw-home-card-meta--icons' : '';
                echo $explore_rail ? ' hw-home-card-meta--explore-stats' : '';
            ?>">
                <span class="hw-home-card-author"><?php echo esc_html($story['author']); ?></span>
                <?php if ($explore_rail): ?>
                    <div class="hw-explore-card-statline" role="group" aria-label="<?php echo esc_attr__('Story stats', 'default'); ?>">
                        <span class="hw-home-card-stat hw-home-card-stat--views" title="<?php echo esc_attr__('Story views', 'default'); ?>">
                            <?php echo hw_home_metric_svg('eye'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup from hw_home_metric_svg(). ?>
                            <span class="hw-home-card-stat-value"><?php echo esc_html(number_format_i18n(max(0, (int) ($story['views'] ?? 0)))); ?></span>
                        </span>
                        <span class="hw-home-card-stat hw-home-card-stat--readers" title="<?php echo esc_attr__('Readers', 'default'); ?>">
                            <?php echo hw_home_metric_svg('readers'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup from hw_home_metric_svg(). ?>
                            <span class="hw-home-card-stat-value"><?php echo esc_html(number_format_i18n(max(0, (int) ($story['readers'] ?? 0)))); ?></span>
                        </span>
                        <span class="hw-home-card-stat hw-home-card-stat--rating" title="<?php echo esc_attr__('Rating', 'default'); ?>">
                            <?php echo hw_home_metric_svg('star'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup from hw_home_metric_svg(). ?>
                            <span class="hw-home-card-stat-value"><?php echo esc_html(number_format_i18n((float) ($story['rating'] ?? 0), 1)); ?></span>
                        </span>
                    </div>
                <?php elseif ($for_rail): ?>
                    <span class="hw-home-card-stat hw-home-card-stat--readers" title="<?php echo esc_attr__('Readers', 'default'); ?>">
                        <?php echo hw_home_metric_svg('readers'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup from hw_home_metric_svg(). ?>
                        <span class="hw-home-card-stat-value"><?php echo esc_html(number_format_i18n(max(0, (int) ($story['readers'] ?? 0)))); ?></span>
                    </span>
                    <span class="hw-home-card-stat hw-home-card-stat--rating" title="<?php echo esc_attr__('Rating', 'default'); ?>">
                        <?php echo hw_home_metric_svg('star'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup from hw_home_metric_svg(). ?>
                        <span class="hw-home-card-stat-value"><?php echo esc_html(number_format_i18n((float) ($story['rating'] ?? 0), 1)); ?></span>
                    </span>
                <?php else: ?>
                    <span><?php echo esc_html(number_format_i18n($story['readers'])); ?> readers</span>
                    <span><?php echo esc_html(number_format_i18n($story['rating'], 1)); ?> rating</span>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($for_rail): ?>
        <div class="hw-home-card-blurb" aria-hidden="true">
            <p class="hw-home-card-excerpt"><?php echo esc_html($story['excerpt']); ?></p>
        </div>
        <?php endif; ?>
    </article>
    <?php
}

function hw_home_render_latest_update_row($story) {
    $story_id = (int) ($story['id'] ?? 0);
    $chapter = hw_home_get_latest_published_chapter_row($story_id);
    $last_meta = (string) get_post_meta($story_id, 'last_updated', true);
    $last_ts = $last_meta ? (int) strtotime($last_meta) : 0;
    $mod_ts = (int) get_post_modified_time('U', true, $story_id);
    $ch_ts = $chapter ? (int) $chapter['ts'] : 0;
    $event_ts = max($last_ts, $ch_ts, $mod_ts);
    $rel = $event_ts > 0 ? human_time_diff($event_ts, current_time('timestamp')) . ' ago' : '';
    $badge = ($ch_ts > 0 && (current_time('timestamp') - $ch_ts) < 3 * DAY_IN_SECONDS) ? 'NEW CHAPTER' : 'UPDATED';
    if ($chapter) {
        $subline = (string) ($chapter['display'] ?? $chapter['title'] ?? '');
        $link = $chapter['url'];
    } else {
        $fallback_ch = hw_home_get_first_published_chapter_row($story_id);
        if ($fallback_ch) {
            $subline = (string) ($fallback_ch['title'] ?? '');
            $link = (string) $fallback_ch['url'];
        } else {
            $subline = __('Chapter update unavailable', 'default');
            $link = $story['url'];
        }
    }
    $rating = isset($story['rating']) ? (float) $story['rating'] : 0.0;
    $views = max(0, (int) ($story['views'] ?? 0));
    $readers = max(0, (int) ($story['readers'] ?? 0));
    ?>
    <article class="hw-home-update-row">
        <a class="hw-home-update-cover" href="<?php echo esc_url($link); ?>">
            <img src="<?php echo esc_url((string) ($story['cover'] ?? '')); ?>" alt="<?php echo esc_attr((string) ($story['title'] ?? '')); ?>" loading="lazy" decoding="async">
        </a>
        <div class="hw-home-update-main">
            <div class="hw-home-update-top">
                <span class="hw-home-update-badge"><?php echo esc_html($badge); ?></span>
                <?php if ($rel !== ''): ?><time class="hw-home-update-time" datetime="<?php echo esc_attr(gmdate('c', $event_ts)); ?>"><?php echo esc_html($rel); ?></time><?php endif; ?>
            </div>
            <h3 class="hw-home-update-title"><a href="<?php echo esc_url($story['url']); ?>"><?php echo esc_html($story['title']); ?></a></h3>
            <p class="hw-home-update-chapter"><a href="<?php echo esc_url($link); ?>"><?php echo esc_html($subline); ?></a></p>
            <div class="hw-home-update-divider" aria-hidden="true"></div>
            <div class="hw-home-update-metrics">
                <span class="hw-home-metric hw-home-metric--icon" title="<?php echo esc_attr__('Story views', 'default'); ?>">
                    <?php echo hw_home_metric_svg('eye'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup from hw_home_metric_svg(). ?>
                    <span class="hw-home-metric-value"><?php echo esc_html(number_format_i18n($views)); ?></span>
                </span>
                <span class="hw-home-metric-sep" aria-hidden="true">|</span>
                <span class="hw-home-metric hw-home-metric--icon" title="<?php echo esc_attr__('Unique readers', 'default'); ?>">
                    <?php echo hw_home_metric_svg('readers'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup from hw_home_metric_svg(). ?>
                    <span class="hw-home-metric-value"><?php echo esc_html(number_format_i18n($readers)); ?></span>
                </span>
                <span class="hw-home-metric-sep" aria-hidden="true">|</span>
                <span class="hw-home-metric hw-home-metric--icon" title="<?php echo esc_attr__('Rating', 'default'); ?>">
                    <?php echo hw_home_metric_svg('star'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup from hw_home_metric_svg(). ?>
                    <span class="hw-home-metric-value"><?php echo esc_html(number_format_i18n($rating, 1)); ?></span>
                </span>
            </div>
        </div>
    </article>
    <?php
}

function hw_homepage_load_php_render() {
    static $loaded = false;
    if ($loaded || function_exists('hw_homepage_shortcode_php')) {
        $loaded = true;
        return;
    }
    $path = __DIR__ . '/HearthWriteHomepageRender.php';
    if (is_readable($path)) {
        require_once $path;
    }
    $loaded = true;
}

function hw_homepage_shortcode($atts = []) {
    if (function_exists('hw_homepage_react_enabled') && hw_homepage_react_enabled() && function_exists('hw_homepage_render_react_island')) {
        return hw_homepage_render_react_island();
    }
    hw_homepage_load_php_render();
    if (function_exists('hw_homepage_shortcode_php')) {
        return hw_homepage_shortcode_php($atts);
    }
    return '';
}

add_shortcode('hearthwrite_homepage', 'hw_homepage_shortcode');
