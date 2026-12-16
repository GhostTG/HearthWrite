<?php
/**
 * Homepage low-data placeholders.
 *
 * Visual-only filler for local, dev, and early-launch catalogs, kept apart from
 * the ranked homepage so nothing here can be mistaken for real discovery data.
 * Every entry point is gated by hw_home_dev_placeholders_allowed().
 *
 * @see docs/module-split-plan-phase2.md
 * @see docs/homepage-architecture.md
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * True when the published catalog is too small for full ranking rails (dev / early launch).
 */
function hw_home_catalog_is_sparse($threshold = 8) {
    $threshold = max(1, (int) $threshold);
    $published = (int) (wp_count_posts('story')->publish ?? 0);
    return $published > 0 && $published < $threshold;
}

/**
 * Dummy / placeholder cards for density preview only.
 * Public production never pads rails or hero with fake stories — even on a small catalog.
 */
function hw_home_dev_placeholders_allowed() {
    if (defined('HW_HOME_LOW_DATA_MODE') && HW_HOME_LOW_DATA_MODE) {
        return true;
    }
    $env = function_exists('wp_get_environment_type') ? (string) wp_get_environment_type() : 'production';
    $is_dev = in_array($env, ['local', 'development'], true) && defined('WP_DEBUG') && WP_DEBUG;
    $default = $is_dev;
    return (bool) apply_filters('hw_home_enable_carousel_placeholders', $default);
}

/**
 * Pad React homepage card slots with presentation-only dummy stories.
 * Never writes snapshot IDs or scores. Local / development only.
 */
function hw_home_preview_fill_allowed(array $snapshot = []) {
    if (hw_home_dev_placeholders_allowed()) {
        return true;
    }
    if ($snapshot && hw_home_strip_placeholders_allowed($snapshot)) {
        return true;
    }
    $env = function_exists('wp_get_environment_type') ? (string) wp_get_environment_type() : '';
    return in_array($env, ['local', 'development'], true);
}

/**
 * Visual-only carousel placeholders (Trending / Popular). Never affects snapshot IDs or scores.
 *
 * @param array<string,mixed> $snapshot Kept for callers; flags no longer enable public placeholders.
 */
function hw_home_strip_placeholders_allowed(array $snapshot) {
    $env = function_exists('wp_get_environment_type') ? (string) wp_get_environment_type() : 'production';
    if (in_array($env, ['local', 'development'], true)) {
        return true;
    }
    if (defined('HW_HOME_LOW_DATA_MODE') && HW_HOME_LOW_DATA_MODE) {
        return true;
    }
    if (!empty($snapshot['low_data_mode'])) {
        return true;
    }
    if (!empty($snapshot['trending_low_data']) || !empty($snapshot['popular_low_data'])) {
        return true;
    }
    return (bool) apply_filters('hw_home_enable_carousel_placeholders', false);
}

/**
 * Pad Latest Updates list for layout preview only (same gate as strip placeholders).
 *
 * @param array<int,array<string,mixed>> $rows
 * @return array<int,array<string,mixed>>
 */

function hw_home_pad_recent_rows(array $rows, array $snapshot, $target = 5) {
    $target = max(0, (int) $target);
    if (!hw_home_strip_placeholders_allowed($snapshot) || $target <= 0) {
        return $rows;
    }
    $out = array_values($rows);
    if (count($out) >= $target) {
        return $out;
    }
    $slot = count($out);
    while (count($out) < $target) {
        $slot++;
        $out[] = ['_hw_update_placeholder' => true, '_slot' => $slot];
    }
    return $out;
}

function hw_home_render_placeholder_update_row($slot) {
    ?>
    <article class="hw-home-update-row hw-home-update-row--placeholder" aria-hidden="true">
        <div class="hw-home-update-cover hw-home-update-cover--placeholder" role="presentation"></div>
        <div class="hw-home-update-main">
            <div class="hw-home-update-top">
                <span class="hw-home-update-badge">PREVIEW</span>
                <time class="hw-home-update-time">—</time>
            </div>
            <h3 class="hw-home-update-title"><span class="hw-home-update-dummy-title">Update slot <?php echo (int) $slot; ?></span></h3>
            <p class="hw-home-update-chapter"><span class="hw-home-update-dummy-chapter">Placeholder row for density tests</span></p>
            <div class="hw-home-update-divider" aria-hidden="true"></div>
            <div class="hw-home-update-metrics">
                <span class="hw-home-metric hw-home-metric--icon"><?php echo hw_home_metric_svg('eye'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup from hw_home_metric_svg(). ?><span class="hw-home-metric-value">—</span></span>
                <span class="hw-home-metric-sep" aria-hidden="true">|</span>
                <span class="hw-home-metric hw-home-metric--icon"><?php echo hw_home_metric_svg('readers'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup from hw_home_metric_svg(). ?><span class="hw-home-metric-value">—</span></span>
                <span class="hw-home-metric-sep" aria-hidden="true">|</span>
                <span class="hw-home-metric hw-home-metric--icon"><?php echo hw_home_metric_svg('star'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup from hw_home_metric_svg(). ?><span class="hw-home-metric-value">—</span></span>
            </div>
        </div>
    </article>
    <?php
}

function hw_home_pad_strip_rows(array $rows, array $snapshot, $target = 6) {
    $target = max(0, (int) $target);
    if (!hw_home_strip_placeholders_allowed($snapshot) || $target <= 0) {
        return $rows;
    }
    $out = array_values($rows);
    $slot = count($out);
    while (count($out) < $target) {
        $slot++;
        $out[] = ['_hw_placeholder' => true, '_slot' => $slot];
    }
    return $out;
}

function hw_home_render_placeholder_rising_card($slot) {
    ?>
    <article class="hw-home-card hw-home-card--rising hw-home-card--placeholder" aria-hidden="true">
        <div class="hw-home-card-cover hw-home-card-cover--placeholder" role="presentation"></div>
        <div class="hw-home-card-body">
            <span class="hw-home-chip"><?php esc_html_e('Rising', 'default'); ?></span>
            <h3><span class="hw-home-card-dummy-title"><?php echo esc_html(sprintf(__('Story slot %d', 'default'), (int) $slot)); ?></span></h3>
            <p class="hw-home-card-excerpt hw-home-card-excerpt--dummy"><?php esc_html_e('More stories will appear here as the catalog grows.', 'default'); ?></p>
            <div class="hw-home-card-meta">
                <span class="hw-home-card-author">—</span>
            </div>
        </div>
    </article>
    <?php
}

function hw_home_render_placeholder_strip_card($slot) {
    ?>
    <article class="hw-home-card hw-home-card--rail hw-home-card--placeholder" aria-hidden="true">
        <div class="hw-home-card-cover hw-home-card-cover--placeholder" role="presentation"></div>
        <div class="hw-home-card-body">
            <span class="hw-home-chip"><?php esc_html_e('Spotlight', 'default'); ?></span>
            <h3><span class="hw-home-card-dummy-title"><?php echo esc_html(sprintf(__('Story slot %d', 'default'), (int) $slot)); ?></span></h3>
            <div class="hw-home-card-meta hw-home-card-meta--icons">
                <span class="hw-home-card-author">—</span>
                <span class="hw-home-card-stat hw-home-card-stat--readers" aria-hidden="true">
                    <?php echo hw_home_metric_svg('readers'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup from hw_home_metric_svg(). ?>
                    <span class="hw-home-card-stat-value">—</span>
                </span>
                <span class="hw-home-card-stat hw-home-card-stat--rating" aria-hidden="true">
                    <?php echo hw_home_metric_svg('star'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup from hw_home_metric_svg(). ?>
                    <span class="hw-home-card-stat-value">—</span>
                </span>
            </div>
        </div>
        <div class="hw-home-card-blurb" aria-hidden="true">
            <p class="hw-home-card-excerpt hw-home-card-excerpt--dummy"><?php esc_html_e('More stories will appear here as the catalog grows.', 'default'); ?></p>
        </div>
    </article>
    <?php
}

/**
 * Visual-only hero slides for local / dev / snapshot low-data preview (not ranked content).
 */
function hw_home_build_hero_dummy_slide($slot) {
    static $cover_uri;
    if ($cover_uri === null) {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="960" viewBox="0 0 640 960"><defs><linearGradient id="hwh" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#120b08"/><stop offset=".55" stop-color="#2a1810"/><stop offset="1" stop-color="#0d0806"/></linearGradient></defs><rect width="640" height="960" fill="url(#hwh)"/><rect x="48" y="380" width="544" height="200" rx="14" fill="none" stroke="#fdba74" stroke-width="2" opacity=".4"/><text x="320" y="485" fill="#ead6c2" font-size="26" text-anchor="middle" font-family="Georgia,serif">Hero preview</text></svg>';
        $cover_uri = 'data:image/svg+xml;charset=UTF-8,' . rawurlencode($svg);
    }
    $home = home_url('/');
    $n = (int) $slot;
    $story = [
        'id' => -(910 + $n),
        'title' => sprintf('Carousel preview %d', $n),
        'excerpt' => 'Layout-only card for dev / low-data homepage testing. Not ranked content.',
        'cover' => $cover_uri,
        'url' => $home,
        'readers' => 0,
        'rating' => 0.0,
        'genre' => 'Preview',
    ];
    return [
        'story' => $story,
        'label' => 'Preview',
        'status' => 'Preview',
        'chapter_count' => 0,
        'read_now_url' => $home,
        'updated_rel' => '',
    ];
}

/**
 * Atmospheric dummy cover (data URI). Not ranked content.
 */
function hw_home_dummy_cover_uri($from, $mid, $to) {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="480" height="720" viewBox="0 0 480 720"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . esc_attr($from) . '"/><stop offset=".55" stop-color="' . esc_attr($mid) . '"/><stop offset="1" stop-color="' . esc_attr($to) . '"/></linearGradient></defs><rect width="480" height="720" fill="url(#g)"/><rect x="22" y="22" width="436" height="676" rx="18" fill="none" stroke="#ead6c2" stroke-width="1.25" opacity=".28"/><circle cx="240" cy="248" r="78" fill="none" stroke="#ead6c2" stroke-width="1.2" opacity=".2"/><path d="M108 528h264" stroke="#ead6c2" stroke-width="1.1" opacity=".18"/></svg>';
    return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode($svg);
}

/**
 * Shared dummy serials for homepage slot fill (negative IDs, never persisted).
 *
 * @return list<array<string,mixed>>
 */
function hw_home_dummy_story_catalog() {
    $explore = home_url('/explore/');
    $rows = [
        [
            'id' => -801,
            'title' => 'Emberlight Preview',
            'author' => 'Liora Venn',
            'genre' => 'Fantasy',
            'genres' => ['Fantasy', 'Mystery'],
            'tags' => ['Cozy', 'Slow burn'],
            'rating' => 4.8,
            'readers' => 1280,
            'views' => 9400,
            'recommend_percent' => 92,
            'excerpt' => 'When the last lantern in the ward goes out, a reluctant archivist discovers the town\'s weather has been borrowed on purpose.',
            'last_chapter' => 'Chapter 12',
            'last_hours' => 2,
            'progress' => 62,
            'updated_label' => '2 hours ago',
            'cover' => hw_home_dummy_cover_uri('#1d2a22', '#3d5a40', '#0f1612'),
        ],
        [
            'id' => -802,
            'title' => 'Rain on the Quiet Street',
            'author' => 'Mara Ellison',
            'genre' => 'Drama',
            'genres' => ['Drama', 'Contemporary'],
            'tags' => ['Slice of life', 'Found family'],
            'rating' => 4.5,
            'readers' => 980,
            'views' => 7200,
            'recommend_percent' => 86,
            'excerpt' => 'Neighbors trade umbrellas, secrets, and second chances during the longest storm of the year.',
            'last_chapter' => 'Chapter 8',
            'last_hours' => 26,
            'progress' => 41,
            'updated_label' => 'Yesterday',
            'cover' => hw_home_dummy_cover_uri('#243040', '#4a6178', '#121820'),
        ],
        [
            'id' => -803,
            'title' => 'Night Market Lanterns',
            'author' => 'Cedric Holt',
            'genre' => 'Mystery',
            'genres' => ['Mystery', 'Fantasy'],
            'tags' => ['Atmospheric', 'Twisty'],
            'rating' => 4.7,
            'readers' => 1540,
            'views' => 11200,
            'recommend_percent' => 89,
            'excerpt' => 'Every midnight market sells one memory back to you — if you can pay what it costs.',
            'last_chapter' => 'Chapter 19',
            'last_hours' => 72,
            'progress' => 88,
            'updated_label' => '3 days ago',
            'cover' => hw_home_dummy_cover_uri('#2a2622', '#5c5348', '#141210'),
        ],
        [
            'id' => -804,
            'title' => 'Glass Rain',
            'author' => 'Sable Quinn',
            'genre' => 'Sci-Fi',
            'genres' => ['Sci-Fi', 'Thriller'],
            'tags' => ['Hard sci-fi', 'Tense'],
            'rating' => 4.4,
            'readers' => 1110,
            'views' => 8600,
            'recommend_percent' => 81,
            'excerpt' => 'Orbital debris falls like weather, and a station mechanic keeps patching the sky.',
            'last_chapter' => 'Chapter 5',
            'last_hours' => 96,
            'progress' => 23,
            'updated_label' => '4 days ago',
            'cover' => hw_home_dummy_cover_uri('#1a3034', '#3d6a70', '#0e1618'),
        ],
        [
            'id' => -805,
            'title' => 'Olive Window',
            'author' => 'Emberwright',
            'genre' => 'Romance',
            'genres' => ['Romance', 'Comedy'],
            'tags' => ['Enemies to lovers', 'Warm'],
            'rating' => 4.6,
            'readers' => 1670,
            'views' => 12100,
            'recommend_percent' => 90,
            'excerpt' => 'Two rival bookshop owners share a wall, a cat, and a shelf of unsent letters.',
            'last_chapter' => 'Chapter 14',
            'last_hours' => 10,
            'progress' => 54,
            'updated_label' => '8 hours ago',
            'cover' => hw_home_dummy_cover_uri('#3a2428', '#7a4a52', '#1a1012'),
        ],
        [
            'id' => -806,
            'title' => 'Harbor Smoke',
            'author' => 'Nessa Calder',
            'genre' => 'Thriller',
            'genres' => ['Thriller', 'Mystery'],
            'tags' => ['Noir', 'Slow burn'],
            'rating' => 4.3,
            'readers' => 890,
            'views' => 6400,
            'recommend_percent' => 84,
            'excerpt' => 'A ferry timetable hides a second city, and the night clerk is the only one keeping count.',
            'last_chapter' => 'Chapter 3',
            'last_hours' => 5,
            'progress' => 17,
            'updated_label' => '5 hours ago',
            'cover' => hw_home_dummy_cover_uri('#2c2a28', '#5a534c', '#161412'),
        ],
    ];
    foreach ($rows as &$row) {
        $row['url'] = $explore;
        $row['is_dummy'] = true;
    }
    unset($row);
    return $rows;
}

/**
 * @param list<array<string,mixed>> $rows
 * @param list<array<string,mixed>> $dummies
 * @return list<array<string,mixed>>
 */
function hw_home_pad_with_dummies(array $rows, array $dummies, $target) {
    $target = max(0, (int) $target);
    $out = array_values($rows);
    if ($target <= 0 || count($out) >= $target) {
        return array_slice($out, 0, $target);
    }
    $seen = [];
    foreach ($out as $row) {
        $id = (int) ($row['id'] ?? 0);
        if ($id !== 0) {
            $seen[$id] = true;
        }
    }
    foreach ($dummies as $dummy) {
        if (count($out) >= $target) {
            break;
        }
        $id = (int) ($dummy['id'] ?? 0);
        if ($id === 0 || isset($seen[$id])) {
            continue;
        }
        $seen[$id] = true;
        $out[] = $dummy;
    }
    return $out;
}

function hw_home_dummy_as_card(array $row) {
    return [
        'id' => (int) $row['id'],
        'title' => (string) $row['title'],
        'url' => (string) $row['url'],
        'cover' => (string) $row['cover'],
        'author' => (string) $row['author'],
        'genre' => (string) $row['genre'],
        'rating' => (float) $row['rating'],
        'readers' => (int) $row['readers'],
        'views' => (int) $row['views'],
        'excerpt' => (string) $row['excerpt'],
        'genres' => is_array($row['genres'] ?? null) ? $row['genres'] : [],
        'tags' => is_array($row['tags'] ?? null) ? $row['tags'] : [],
        'recommend_percent' => (float) ($row['recommend_percent'] ?? 0),
        'is_dummy' => true,
    ];
}

function hw_home_dummy_as_continue(array $row) {
    return [
        'id' => (int) $row['id'],
        'title' => (string) $row['title'],
        'cover' => (string) $row['cover'],
        'url' => (string) $row['url'],
        'author' => (string) $row['author'],
        'last_chapter' => (string) ($row['last_chapter'] ?? ''),
        'chapter_preview' => '',
        'last_hours' => (int) ($row['last_hours'] ?? 0),
        'progress' => (int) ($row['progress'] ?? 0),
        'is_dummy' => true,
    ];
}

function hw_home_dummy_as_update(array $row) {
    $card = hw_home_dummy_as_card($row);
    $card['last_chapter'] = (string) ($row['last_chapter'] ?? '');
    $card['chapter_url'] = (string) ($row['url'] ?? '');
    $card['updated_label'] = (string) ($row['updated_label'] ?? '');
    return $card;
}
