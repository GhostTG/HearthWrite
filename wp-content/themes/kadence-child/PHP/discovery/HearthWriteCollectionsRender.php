<?php
/**
 * Collections hub PHP fallback HTML (carousels + genre spotlight).
 * Loaded only when React Collections is off (`?hw_ui=php` or HW_COLLECTIONS_REACT false).
 * Collection archive stays in HearthWriteCollections.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * UI-only: pad gallery rows with homepage-style placeholder strip cards (does not touch snapshot).
 */
function hw_collections_pad_gallery_for_ui(array $rows, $target) {
    $target = max(0, (int) $target);
    if ($target <= 0 || !hw_collections_low_data_mode_active()) {
        return array_values($rows);
    }
    $out = array_values($rows);
    $slot = count($out);
    while (count($out) < $target) {
        $slot++;
        $out[] = ['_hw_placeholder' => true, '_slot' => $slot];
    }
    return $out;
}

function hw_collections_render_ranked_card($story, $display_rank, $for_rail = true) {
    $dummy = !empty($story['_hw_collections_dummy']);
    $rank = 0;
    if ($display_rank > 0 && empty($story['_hw_placeholder']) && !$dummy) {
        $rank = (int) $display_rank;
    }
    echo '<div class="hw-collections-ranked-card"' . ($dummy ? ' data-hw-collections-dummy-card="1"' : '') . '>';
    hw_home_render_card($story, $for_rail, '', $rank);
    echo '</div>';
}

function hw_collections_mini_covers_html(array $ids, $max = 3) {
    $max = max(0, (int) $max);
    $ids = array_slice(array_values($ids), 0, $max);
    if (empty($ids)) {
        return '';
    }
    ob_start();
    echo '<div class="hw-collections-discover-card__covers" aria-hidden="true">';
    foreach ($ids as $sid) {
        if ((int) $sid === 0 && hw_collections_visual_dummy_cards_allowed()) {
            echo '<span class="hw-collections-cover-dummy" role="presentation"></span>';
            continue;
        }
        $sid = absint($sid);
        if ($sid <= 0) {
            continue;
        }
        $row = hw_home_get_story_card_data($sid);
        if (!$row) {
            continue;
        }
        echo '<img src="' . esc_url($row['cover']) . '" alt="" loading="lazy" decoding="async">';
    }
    echo '</div>';
    return ob_get_clean();
}

function hw_collections_render_tier1_carousel($heading, $anchor_slug, array $stories, $tier1_target) {
    $tier1_target = max(1, (int) $tier1_target);
    $ui_low = hw_collections_low_data_mode_active();
    if (hw_collections_visual_dummy_cards_allowed()) {
        $display = hw_collections_pad_rail_dummy_preview_cards(array_values($stories), $tier1_target);
    } elseif ($ui_low) {
        $display = hw_collections_pad_gallery_for_ui($stories, $tier1_target);
    } else {
        $display = array_values($stories);
    }
    $has_cards = !empty($display);
    $anchor_slug = sanitize_key((string) $anchor_slug);
    $rank_map = [
        'critically-acclaimed' => 'acclaim',
        'consistent' => 'consistency',
        'hidden-gems' => 'hidden_gem',
    ];
    $rank_cat = $rank_map[$anchor_slug] ?? '';
    $head_href = ($rank_cat !== '' && function_exists('hw_home_rankings_url'))
        ? hw_home_rankings_url($rank_cat)
        : hw_collections_full_archive_url($anchor_slug);
    ob_start();
    ?>
    <section class="hw-home-section hw-collections-tier1 hw-collections-tier1--<?php echo esc_attr($anchor_slug); ?>">
        <div class="hw-home-section-head hw-collections-section-head">
            <h2><?php echo esc_html($heading); ?></h2>
            <a class="hw-collections-head-link" href="<?php echo esc_url($head_href); ?>" data-hw-collections-rankings="<?php echo esc_attr($anchor_slug); ?>"><?php echo esc_html__('View shelf →', 'default'); ?></a>
        </div>
        <?php if ($has_cards) : ?>
            <div class="hw-home-card-strip" data-hw-card-strip>
                <button type="button" class="hw-home-strip-nav hw-home-strip-prev" data-hw-strip-prev aria-label="<?php echo esc_attr(sprintf(__('Scroll %s left', 'default'), $heading)); ?>">‹</button>
                <div class="hw-home-card-strip-viewport">
                    <div class="hw-home-card-grid hw-home-card-grid--scroll hw-home-card-grid--ranked"><?php
                    $rank = 0;
                    foreach ($display as $story) {
                        if (!empty($story['_hw_placeholder'])) {
                            hw_collections_render_ranked_card($story, 0, true);
                        } elseif (!empty($story['_hw_collections_dummy'])) {
                            hw_collections_render_ranked_card($story, 0, true);
                        } else {
                            $rank++;
                            hw_collections_render_ranked_card($story, $rank, true);
                        }
                    }
                    ?></div>
                </div>
                <button type="button" class="hw-home-strip-nav hw-home-strip-next" data-hw-strip-next aria-label="<?php echo esc_attr(sprintf(__('Scroll %s right', 'default'), $heading)); ?>">›</button>
            </div>
        <?php else : ?>
            <div class="hw-home-empty-cta">
                <p><?php echo esc_html__('Stories will appear here after the collections snapshot rebuilds.', 'default'); ?></p>
            </div>
        <?php endif; ?>
    </section>
    <?php
    return ob_get_clean();
}

/**
 * Page hero for [hearthwrite_collections] only (visual shell; does not alter snapshot build).
 */
function hw_collections_render_page_hero(array $snapshot) {
    unset($snapshot); // Snapshot drives shelves below; hero is title/desc only.
    ob_start();
    ?>
    <header class="hw-collections-page-hero" aria-labelledby="hw-collections-page-hero-title">
        <div class="hw-collections-page-hero__glow" aria-hidden="true"></div>
        <div class="hw-collections-page-hero__inner">
            <div class="hw-collections-page-hero__text">
                <h1 id="hw-collections-page-hero-title" class="hw-collections-page-hero__title"><?php echo esc_html__('Collections', 'default'); ?></h1>
                <p class="hw-collections-page-hero__desc"><?php echo esc_html__('A few strong shelves — curated from the nightly snapshot. More ranking lanes live on Explore.', 'default'); ?></p>
            </div>
        </div>
    </header>
    <?php
    return ob_get_clean();
}

function hw_collections_shortcode_php($atts = []) {
    hw_collections_enqueue_assets();
    $snapshot = hw_collections_get_snapshot();
    $limits = isset($snapshot['limits']) && is_array($snapshot['limits']) ? $snapshot['limits'] : hw_collections_default_limits();
    $tier1 = max(1, (int) ($limits['tier1'] ?? 12));
    $genre_lim = max(1, (int) ($limits['genre'] ?? 10));

    $crit = hw_home_hydrate_snapshot_ids($snapshot['critically_acclaimed_ids'] ?? [], $tier1);
    $gems = hw_home_hydrate_snapshot_ids($snapshot['hidden_gem_ids'] ?? [], $tier1);

    $genres_raw = isset($snapshot['genre_spotlight']['genres']) && is_array($snapshot['genre_spotlight']['genres'])
        ? $snapshot['genre_spotlight']['genres']
        : [];
    $active_genre = sanitize_key((string) ($snapshot['genre_spotlight']['active_genre'] ?? ''));
    $genre_slugs = hw_collections_genre_slugs_ordered();
    if (!in_array($active_genre, $genre_slugs, true)) {
        $active_genre = $genre_slugs[0];
    }
    $genres_in = array_merge(array_fill_keys($genre_slugs, []), $genres_raw);
    $genre_ui_low = hw_collections_low_data_mode_active();

    ob_start(); ?>
    <div class="hw-homepage-outer hw-collections-outer" data-hw-collections-root>
        <?php echo hw_collections_render_page_hero($snapshot); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output escaped inside hw_collections_render_page_hero(). ?>
        <div class="hw-homepage-shell hw-collections-shell" data-hw-collections-shell>
            <?php
            echo hw_collections_render_tier1_carousel(__('Critically Acclaimed', 'default'), 'critically-acclaimed', $crit, $tier1); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output escaped inside hw_collections_render_tier1_carousel().
            echo hw_collections_render_tier1_carousel(__('Hidden Gems', 'default'), 'hidden-gems', $gems, $tier1); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output escaped inside hw_collections_render_tier1_carousel().
            ?>

            <section class="hw-collections-genre" aria-labelledby="hw-collections-genre-heading">
                <div class="hw-collections-genre__head">
                    <h2 id="hw-collections-genre-heading"><?php echo esc_html__('Genre Spotlight', 'default'); ?></h2>
                    <p><?php echo esc_html__('One rich band per genre — same story cards as the homepage.', 'default'); ?></p>
                </div>
                <div class="hw-collections-genre__toolbar">
                    <div class="hw-collections-genre-tabs" role="tablist" aria-label="<?php echo esc_attr__('Genres', 'default'); ?>">
                        <?php foreach ($genre_slugs as $slug) :
                            $is_active = ($slug === $active_genre);
                            ?>
                            <button type="button"
                                class="hw-collections-genre-tab<?php echo $is_active ? ' is-active' : ''; ?>"
                                role="tab"
                                aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>"
                                data-hw-collections-genre-tab="<?php echo esc_attr($slug); ?>"
                                id="hw-collections-tab-<?php echo esc_attr($slug); ?>">
                                <span class="hw-collections-genre-tab__icon" aria-hidden="true"><?php echo function_exists('hw_icon') ? hw_icon(hw_collections_genre_icon_name($slug), 'hw-collections-genre-tab__hw-icon') : ''; ?></span>
                                <span class="hw-collections-genre-tab__label"><?php echo esc_html(hw_collections_genre_label($slug)); ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="hw-collections-genre-shuffle" data-hw-collections-genre-shuffle>
                        <span class="hw-collections-genre-shuffle__icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><polyline points="16 3 21 3 21 8"/><line x1="4" y1="20" x2="21" y2="3"/><polyline points="21 16 21 21 16 21"/><line x1="15" y1="15" x2="21" y2="21"/><line x1="4" y1="4" x2="9" y2="9"/></svg>
                        </span>
                        <span class="hw-collections-genre-shuffle__text"><?php echo esc_html__('Shuffle genre', 'default'); ?></span>
                    </button>
                </div>
                <div class="hw-collections-genre-panels">
                    <?php foreach ($genre_slugs as $slug) :
                        $ids = isset($genres_in[$slug]) && is_array($genres_in[$slug]) ? array_values(array_filter(array_map('absint', $genres_in[$slug]))) : [];
                        $stats = hw_collections_genre_shelf_stats($ids);
                        if ($genre_ui_low && empty($ids)) {
                            $stats = [
                                'readers' => 1840,
                                'growth_7d' => 96,
                                'avg_rating' => 4.42,
                                'chapters_7d' => 38,
                                '_placeholder' => true,
                            ];
                        }
                        $browse = hw_collections_genre_archive_url($slug);
                        if ($browse === '') {
                            $browse = '#';
                        }
                        $rows = hw_home_hydrate_snapshot_ids($ids, $genre_lim);
                        if (hw_collections_visual_dummy_cards_allowed()) {
                            $rows = hw_collections_pad_rail_dummy_preview_cards($rows, $genre_lim);
                        } elseif ($genre_ui_low) {
                            $rows = hw_collections_pad_gallery_for_ui($rows, $genre_lim);
                        }
                        $is_active = ($slug === $active_genre);
                        ?>
                        <div class="hw-collections-genre-panel<?php echo $is_active ? ' is-active' : ''; ?>"
                            data-hw-collections-genre-panel="<?php echo esc_attr($slug); ?>"
                            role="tabpanel"
                            aria-labelledby="hw-collections-tab-<?php echo esc_attr($slug); ?>">
                            <?php if (!$is_active) : ?><template data-hw-genre-lazy><?php endif; ?>
                            <?php if (!empty($rows)) : ?>
                                <div class="hw-collections-genre-stage">
                                    <aside class="hw-collections-genre-aside">
                                        <p class="hw-collections-genre-kicker"><?php echo esc_html__('Spotlight on', 'default'); ?></p>
                                        <h3 class="hw-collections-genre-active-name"><?php echo esc_html(hw_collections_genre_label($slug)); ?></h3>
                                        <p class="hw-collections-genre-desc"><?php echo esc_html(hw_collections_genre_spotlight_blurb($slug)); ?></p>
                                        <a class="hw-collections-genre-cta" href="<?php echo esc_url($browse); ?>"><?php echo esc_html(sprintf(/* translators: %s: genre name */ __('Browse %s', 'default'), hw_collections_genre_label($slug))); ?></a>
                                    </aside>
                                    <div class="hw-collections-genre-rail-wrap">
                                        <div class="hw-home-card-strip hw-collections-genre-strip" data-hw-card-strip>
                                            <button type="button" class="hw-home-strip-nav hw-home-strip-prev" data-hw-strip-prev aria-label="<?php echo esc_attr(sprintf(__('Scroll %s left', 'default'), hw_collections_genre_label($slug))); ?>">‹</button>
                                            <div class="hw-home-card-strip-viewport">
                                                <div class="hw-home-card-grid hw-home-card-grid--scroll hw-home-card-grid--ranked"><?php
                                                $gr = 0;
                                                foreach ($rows as $story) {
                                                    if (!empty($story['_hw_placeholder'])) {
                                                        hw_collections_render_ranked_card($story, 0, true);
                                                    } elseif (!empty($story['_hw_collections_dummy'])) {
                                                        hw_collections_render_ranked_card($story, 0, true);
                                                    } else {
                                                        $gr++;
                                                        hw_collections_render_ranked_card($story, $gr, true);
                                                    }
                                                }
                                                ?></div>
                                            </div>
                                            <button type="button" class="hw-home-strip-nav hw-home-strip-next" data-hw-strip-next aria-label="<?php echo esc_attr(sprintf(__('Scroll %s right', 'default'), hw_collections_genre_label($slug))); ?>">›</button>
                                        </div>
                                    </div>
                                </div>
                                <div class="hw-collections-genre-stats"<?php echo !empty($stats['_placeholder']) ? ' data-hw-genre-stats-placeholder="1"' : ''; ?>>
                                    <div class="hw-collections-genre-stat">
                                        <span class="hw-collections-genre-stat__label"><?php echo esc_html__('Total readers', 'default'); ?></span>
                                        <strong class="hw-collections-genre-stat__value"><?php echo esc_html(number_format_i18n(max(0, (int) ($stats['readers'] ?? 0)))); ?></strong>
                                    </div>
                                    <div class="hw-collections-genre-stat">
                                        <span class="hw-collections-genre-stat__label"><?php echo esc_html__('7d new readers', 'default'); ?></span>
                                        <strong class="hw-collections-genre-stat__value"><?php echo esc_html(number_format_i18n(max(0, (int) ($stats['growth_7d'] ?? 0)))); ?></strong>
                                    </div>
                                    <div class="hw-collections-genre-stat">
                                        <span class="hw-collections-genre-stat__label"><?php echo esc_html__('Avg. rating', 'default'); ?></span>
                                        <strong class="hw-collections-genre-stat__value"><?php echo esc_html(number_format_i18n((float) ($stats['avg_rating'] ?? 0), 2)); ?></strong>
                                    </div>
                                    <div class="hw-collections-genre-stat">
                                        <span class="hw-collections-genre-stat__label"><?php echo esc_html__('Chapters (7 days)', 'default'); ?></span>
                                        <strong class="hw-collections-genre-stat__value"><?php echo esc_html(number_format_i18n(max(0, (int) ($stats['chapters_7d'] ?? 0)))); ?></strong>
                                    </div>
                                </div>
                            <?php else : ?>
                                <p class="hw-home-empty"><?php echo esc_html__('No stories in this genre shelf yet.', 'default'); ?></p>
                            <?php endif; ?>
                            <?php if (!$is_active) : ?></template><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
