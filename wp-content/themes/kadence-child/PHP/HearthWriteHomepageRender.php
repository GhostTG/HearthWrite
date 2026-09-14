<?php
/**
 * Homepage PHP fallback HTML (carousel + inline JS).
 * Loaded only when React homepage is off (`?hw_ui=php` or HW_HOMEPAGE_REACT false).
 */
if (!defined('ABSPATH')) {
    exit;
}

function hw_homepage_shortcode_php($atts = []) {
    hw_homepage_enqueue_assets();
    $snapshot = hw_home_get_snapshot();
    $featured = hw_home_get_story_card_data(hw_home_get_featured_story_id());
    $trending = hw_home_hydrate_snapshot_ids(hw_home_get_snapshot_section_ids('trending_ids'), 6);
    $popular = hw_home_hydrate_snapshot_ids(hw_home_get_snapshot_section_ids('popular_ids'), 6);
    $recent = hw_home_hydrate_snapshot_ids(hw_home_get_snapshot_section_ids('recent_ids'), 6);
    $recent_display = hw_home_pad_recent_rows($recent, $snapshot, 5);
    $followed_updates = function_exists('hw_home_get_followed_update_stories')
        ? hw_home_get_followed_update_stories(5)
        : [];
    $has_followed_updates = !empty($followed_updates);
    $hidden_gems = hw_home_hydrate_snapshot_ids(hw_home_get_snapshot_section_ids('hidden_gem_ids'), 8);
    $continue = hw_home_get_continue_reading_card();
    $continue_progress = $continue ? max(0, min(100, (int) ($continue['progress'] ?? 0))) : 0;
    $continue_last_hours = $continue ? max(1, (int) ($continue['last_hours'] ?? 2)) : 2;
    $continue_last_label = function_exists('hw_home_format_continue_last_read_label')
        ? hw_home_format_continue_last_read_label($continue_last_hours)
        : sprintf(__('LAST READ %dH AGO', 'default'), $continue_last_hours);
    $prompt_url = hw_home_get_weekly_prompt_url();
    $prompt_card = function_exists('hw_arena_get_homepage_card') ? hw_arena_get_homepage_card() : null;
    if (!is_array($prompt_card)) {
        $prompt_card = [
            'has_active' => false,
            'title' => __('This week’s invitation', 'default'),
            'excerpt' => __('A fresh spark each week—use it for a warm-up scene, a POV shift, or the hinge of your next chapter.', 'default'),
            'participants' => 0,
            'url' => $prompt_url,
            'time_remaining' => '',
        ];
    }
    if (!empty($prompt_card['url'])) {
        $prompt_url = (string) $prompt_card['url'];
    }
    $prompt_participants = max(0, (int) ($prompt_card['participants'] ?? 0));
    $prompt_has_active = !empty($prompt_card['has_active']);
    $prompt_title = trim((string) ($prompt_card['title'] ?? ''));
    $prompt_excerpt = trim((string) ($prompt_card['excerpt'] ?? ''));
    $prompt_remain = trim((string) ($prompt_card['time_remaining'] ?? ''));
    $prompt_quote = $prompt_has_active && $prompt_title !== ''
        ? '"' . $prompt_title . '"'
        : ($prompt_title !== '' ? $prompt_title : __('This week’s invitation', 'default'));
    $prompt_desc = $prompt_excerpt !== ''
        ? $prompt_excerpt
        : __('Visit Weekly Prompts for the next weekly invitation.', 'default');
    if ($prompt_remain !== '') {
        $prompt_desc .= ($prompt_desc !== '' ? ' · ' : '') . $prompt_remain;
    }
    $prompt_cta = $prompt_has_active
        ? __('Join the Prompt', 'default')
        : __('Visit Weekly Prompts', 'default');
    $popular_low_data = !empty($snapshot['popular_low_data']);
    $trending_low_data = !empty($snapshot['trending_low_data']);
    $hidden_gem_low_data = !empty($snapshot['hidden_gem_low_data']);
    $random_story = hw_home_get_story_card_data((int) ($snapshot['random_story_id'] ?? 0));
    $popular_display = hw_home_pad_strip_rows($popular, $snapshot, 6);
    $hero_slides = hw_home_build_hero_slides($snapshot, $featured, $trending, $popular, $hidden_gems, $recent, $random_story, 5);
    $continue_read_mins = $continue ? max(5, (int) round((100 - $continue_progress) / 8)) : 0;
    $hidden_gem_details = array_values(array_map('hw_home_hidden_gem_detail', $hidden_gems));
    if (!$random_story && !empty($hidden_gem_details[0]['story'])) $random_story = $hidden_gem_details[0]['story'];
    $random_story_detail = $random_story ? hw_home_hidden_gem_detail($random_story) : null;
    $random_shuffle_pool = [];
    $random_shuffle_pool_json = '[]';
    $random_shuffle_current = 0;
    if ($random_story_detail) {
        $random_shuffle_pool = hw_home_build_random_shuffle_pool(
            $random_story_detail,
            $hidden_gem_details,
            $featured,
            $trending,
            $popular,
            $recent,
            18
        );
        $rid = (int) ($random_story_detail['story']['id'] ?? 0);
        foreach ($random_shuffle_pool as $ix => $row) {
            if ((int) ($row['id'] ?? 0) === $rid) {
                $random_shuffle_current = $ix;
                break;
            }
        }
        $random_shuffle_pool_json = wp_json_encode($random_shuffle_pool, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    }
    $can_rebuild = current_user_can('manage_options');
    $rebuild_url = $can_rebuild ? wp_nonce_url(admin_url('admin-post.php?action=hw_home_rebuild_snapshot'), 'hw_home_rebuild_snapshot') : '';
    $snapshot_diag = $can_rebuild ? get_transient('hw_home_last_snapshot_diagnostics') : null;
    $diag_rows = is_array($snapshot_diag) ? (array) ($snapshot_diag['stories'] ?? []) : [];
    $diag_yes_no = static function($v) { return !empty($v) ? 'yes' : 'no'; };
    $diag_ids = static function($arr) {
        $ids = array_values(array_filter(array_map('absint', (array) $arr)));
        return empty($ids) ? 'none' : implode(',', $ids);
    };

    $hw_home_hero_source = 'kadence-child/PHP/HearthWriteCoreSystems.php';
    if (function_exists('hw_homepage_shortcode')) {
        try {
            $hw_home_ref = new ReflectionFunction('hw_homepage_shortcode');
            $hw_home_ref_file = (string) $hw_home_ref->getFileName();
            if (strpos($hw_home_ref_file, 'eval()') !== false) {
                $hw_home_hero_source = 'WPCode snippet #432 — HearthWrite Core Systems (wpcode_snippets cache)';
            } elseif (strpos($hw_home_ref_file, 'HearthWriteCoreSystems.php') !== false) {
                $hw_home_hero_source = 'kadence-child/PHP/HearthWriteCoreSystems.php (direct load)';
            } else {
                $hw_home_hero_source = $hw_home_ref_file . ':' . $hw_home_ref->getStartLine();
            }
        } catch (Throwable $e) {
            $hw_home_hero_source = 'unknown (reflection failed)';
        }
    }

    $hearth_wash = hw_homepage_hearth_wash_enabled();
    $hearth_wash_urls = $hearth_wash ? hw_homepage_hearth_wash_urls() : ['atmosphere' => '', 'grain' => ''];
    $hearth_wash_active = $hearth_wash && $hearth_wash_urls['atmosphere'] !== '';
    $nav_urls = function_exists('hw_global_nav_urls') ? hw_global_nav_urls() : [];
    $explore_url = !empty($nav_urls['explore']) ? (string) $nav_urls['explore'] : home_url('/explore/');
    $studio_url = !empty($nav_urls['studio']) ? (string) $nav_urls['studio'] : home_url('/studio/');
    $communities_url = !empty($nav_urls['communities']) ? (string) $nav_urls['communities'] : home_url('/communities/');
    $welcome_hearth = function_exists('hw_homepage_ornament_url')
        ? hw_homepage_ornament_url('assets/hero/hearth.png')
        : '';
    $cta_mugs = function_exists('hw_homepage_ornament_url')
        ? hw_homepage_ornament_url('assets/hero/mugs.png')
        : '';
    $cta = function_exists('hw_home_default_cta') ? hw_home_default_cta() : [];
    $cta_url = (string) ($cta['action_url'] ?? $communities_url);
    $cta_label = (string) ($cta['action_label'] ?? __('Come sit', 'default'));

    ob_start(); ?>
    <div class="hw-homepage-outer<?php echo $hearth_wash_active ? ' hw-homepage-outer--hearth-wash' : ''; ?>" data-hw-homepage-outer>
    <section class="hw-homepage-shell hw-homepage-shell--v11" data-hw-homepage>
        <section class="hw-home-welcome" aria-labelledby="hw-home-welcome-title">
            <div class="hw-home-welcome__glow" aria-hidden="true"></div>
            <div class="hw-home-welcome__inner">
                <div class="hw-home-welcome__copy">
                    <p class="hw-home-welcome__brand">Hearthwrite</p>
                    <h1 id="hw-home-welcome-title"><?php echo esc_html__('Find a story worth staying for.', 'default'); ?></h1>
                    <p class="hw-home-welcome__lede"><?php echo esc_html__('Come in. The fire is going. The next chapter is waiting.', 'default'); ?></p>
                    <div class="hw-home-welcome__ctas">
                        <a class="hw-home-btn hw-home-welcome__cta" href="<?php echo esc_url($explore_url); ?>"><?php echo esc_html__('Read now', 'default'); ?></a>
                        <a class="hw-home-btn hw-home-btn-ghost hw-home-welcome__cta hw-home-welcome__cta--ghost" href="<?php echo esc_url($studio_url); ?>"><?php echo esc_html__('Start writing', 'default'); ?></a>
                    </div>
                </div>
                <?php if ($welcome_hearth !== ''): ?>
                    <div class="hw-home-welcome__art">
                        <span class="hw-home-welcome__art-glow" aria-hidden="true"></span>
                        <img src="<?php echo esc_url($welcome_hearth); ?>" alt="" width="640" height="640" decoding="async" loading="eager" fetchpriority="high">
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="hw-home-featured-shelf" aria-labelledby="hw-home-featured-heading">
            <div class="hw-home-section-head hw-home-section-head--split">
                <div class="hw-home-section-head__copy">
                    <h2 id="hw-home-featured-heading"><?php echo esc_html__('On the shelf', 'default'); ?></h2>
                    <p class="hw-home-section-lede"><?php echo esc_html__('Stories the hearth is keeping warm tonight.', 'default'); ?></p>
                </div>
            </div>
        <header class="hw-featured-final hw-featured-final--cinematic hw-featured-final--soft-stack<?php echo empty($hero_slides) ? ' hw-featured-final--empty' : ''; ?>" data-hw-featured-final-carousel="1">
            <div class="hw-featured-final-glow" aria-hidden="true"></div>
            <?php if (!empty($hero_slides)): ?>
                <div class="hw-featured-final-stage">
                    <?php if (count($hero_slides) > 1): ?>
                        <button type="button" class="hw-featured-final-prev hw-featured-final-arrow hw-featured-final-arrow--prev" data-hw-featured-prev aria-label="<?php echo esc_attr__('Previous slide', 'default'); ?>">‹</button>
                        <button type="button" class="hw-featured-final-next hw-featured-final-arrow hw-featured-final-arrow--next" data-hw-featured-next aria-label="<?php echo esc_attr__('Next slide', 'default'); ?>">›</button>
                    <?php endif; ?>
                    <?php foreach ($hero_slides as $index => $slide): ?>
                        <?php
                        $story = $slide['story'];
                        $genre_chips = hw_home_get_story_genre_chips((int) ($story['id'] ?? 0));
                        $chapter_count = (int) ($slide['chapter_count'] ?? 0);
                        $status_label = (string) ($slide['status'] ?? 'Published');
                        ?>
                        <article class="hw-featured-final-card<?php echo $index === 0 ? ' is-active' : ''; ?>" data-hw-featured-slide="<?php echo esc_attr($index); ?>">
                            <div class="hw-featured-final-card__inner">
                                <a class="hw-featured-final-cover" href="<?php echo esc_url($story['url']); ?>">
                                    <img src="<?php echo esc_url($story['cover']); ?>" alt="<?php echo esc_attr($story['title']); ?>" width="480" height="720" loading="<?php echo $index === 0 ? 'eager' : 'lazy'; ?>" decoding="async">
                                </a>
                                <div class="hw-featured-final-divider" aria-hidden="true">
                                    <span class="hw-featured-final-divider__line"></span>
                                    <span class="hw-featured-final-divider__gem">
                                        <svg viewBox="0 0 28 52" width="28" height="52" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false">
                                            <path d="M14 2v10M14 40v10" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" opacity=".55"/>
                                            <path d="M14 12.5c.55 3.1 2.2 5.2 4.9 7.1-2.7 1.1-4.35 3-4.9 6.6-.55-3.6-2.2-5.5-4.9-6.6 2.7-1.9 4.35-4 4.9-7.1Z" fill="#f97316"/>
                                            <path d="M14 18.2c.3 1.7 1.15 2.85 2.55 3.85-1.4.55-2.25 1.55-2.55 3.35-.3-1.8-1.15-2.8-2.55-3.35 1.4-1 2.25-2.15 2.55-3.85Z" fill="#fff4e8" opacity=".92"/>
                                            <circle cx="14" cy="33.5" r="1.35" fill="#fdba74"/>
                                            <path d="M10.2 26.2h7.6M11.4 28.8h5.2" stroke="#fdba74" stroke-width="1" stroke-linecap="round" opacity=".55"/>
                                        </svg>
                                    </span>
                                </div>
                                <div class="hw-featured-final-info">
                                    <span class="hw-home-kicker"><?php echo esc_html($slide['label']); ?></span>
                                    <h2><a href="<?php echo esc_url($story['url']); ?>"><?php echo esc_html($story['title']); ?></a></h2>
                                    <?php if (!empty($story['author'])): ?>
                                        <p class="hw-featured-final-author">
                                            <span class="hw-featured-final-author__by"><?php echo esc_html__('by', 'default'); ?></span>
                                            <?php echo esc_html((string) $story['author']); ?>
                                        </p>
                                    <?php endif; ?>
                                    <p class="hw-featured-final-hook"><?php echo esc_html(wp_trim_words((string) $story['excerpt'], 22, '…')); ?></p>
                                    <?php if (!empty($genre_chips)): ?>
                                        <div class="hw-featured-final-genres">
                                            <?php foreach ($genre_chips as $chip): ?>
                                                <span class="hw-featured-final-genre"><?php echo esc_html($chip); ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="hw-home-update-metrics hw-featured-final-metrics">
                                        <span class="hw-home-metric hw-home-metric--icon"><?php echo hw_home_metric_svg('star'); ?><span class="hw-home-metric-value"><?php echo esc_html(number_format_i18n((float) ($story['rating'] ?? 0), 1)); ?></span></span>
                                        <span class="hw-home-metric-sep" aria-hidden="true">|</span>
                                        <span class="hw-home-metric hw-home-metric--icon"><?php echo hw_home_metric_svg('readers'); ?><span class="hw-home-metric-value"><?php echo esc_html(number_format_i18n(max(0, (int) ($story['readers'] ?? 0)))); ?></span> <?php echo esc_html__('readers', 'default'); ?></span>
                                    </div>
                                    <p class="hw-featured-final-meta-line">
                                        <span><?php echo esc_html($status_label); ?></span>
                                        <?php if ($chapter_count > 0): ?>
                                            <span class="hw-featured-final-meta-dot" aria-hidden="true">·</span>
                                            <span><?php echo esc_html(sprintf(_n('%d chapter', '%d chapters', $chapter_count, 'default'), $chapter_count)); ?></span>
                                        <?php endif; ?>
                                        <span class="hw-featured-final-meta-dot" aria-hidden="true">·</span>
                                        <span><?php echo esc_html__('Updated recently', 'default'); ?></span>
                                    </p>
                                    <div class="hw-featured-final-rule" aria-hidden="true">
                                        <svg viewBox="0 0 16 16" width="14" height="14" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false">
                                            <path d="M8 2.5c.2 1.3.9 2.2 2 3-1.1.45-1.8 1.25-2 2.7-.2-1.45-.9-2.25-2-2.7 1.1-.8 1.8-1.7 2-3Z" fill="currentColor"/>
                                        </svg>
                                    </div>
                                    <div class="hw-featured-final-actions">
                                        <a class="hw-home-btn hw-featured-final-cta hw-featured-final-cta--primary" href="<?php echo esc_url($slide['read_now_url']); ?>">
                                            <?php if (function_exists('hw_icon')) { echo hw_icon('book', 'hw-featured-final-cta__icon'); } ?>
                                            <span><?php echo esc_html__('Read Now', 'default'); ?></span>
                                        </a>
                                        <a class="hw-home-btn hw-home-btn-ghost hw-featured-final-cta hw-featured-final-cta--ghost" href="<?php echo esc_url($story['url']); ?>">
                                            <span><?php echo esc_html__('View Story', 'default'); ?></span>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                    <?php if (count($hero_slides) > 1): ?>
                        <div class="hw-featured-final-dock" aria-label="<?php echo esc_attr__('Featured story slides', 'default'); ?>">
                            <div class="hw-featured-final-dots">
                                <?php foreach ($hero_slides as $index => $slide): ?>
                                    <button type="button" class="hw-featured-final-dot<?php echo $index === 0 ? ' is-active' : ''; ?>" data-hw-featured-dot="<?php echo esc_attr($index); ?>" aria-label="<?php echo esc_attr(sprintf(__('Go to slide %d', 'default'), $index + 1)); ?>"></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="hw-featured-final-stage">
                    <div class="hw-featured-final-empty">
                        <span class="hw-home-kicker">Featured Story</span>
                        <h2>Hearthwrite Discovery</h2>
                        <p>Your featured story will appear once snapshot data is available.</p>
                    </div>
                </div>
            <?php endif; ?>
        </header>
        </section>

        <section class="hw-home-prompt-band<?php echo $prompt_has_active ? ' is-live' : ''; ?>" aria-label="<?php echo esc_attr__('This week’s fire', 'default'); ?>">
            <span class="hw-home-prompt-band__ember" aria-hidden="true"></span>
            <span class="hw-home-prompt-band__sheen" aria-hidden="true"></span>
            <div class="hw-home-prompt-band__inner">
                <div class="hw-home-prompt-band__copy">
                    <span class="hw-home-prompt-band__kicker">
                        <span class="hw-home-prompt-band__pulse" aria-hidden="true"></span>
                        <?php echo esc_html__('This week’s fire', 'default'); ?>
                    </span>
                    <p class="hw-home-prompt-band__quote"><?php echo esc_html($prompt_quote); ?></p>
                    <p class="hw-home-prompt-band__desc"><?php echo esc_html($prompt_desc); ?></p>
                </div>
                <div class="hw-home-prompt-band__action">
                    <?php if ($prompt_participants > 0): ?>
                        <p class="hw-home-prompt-band__joined"><?php echo esc_html(sprintf(_n('%s writer joined', '%s writers joined', $prompt_participants, 'default'), number_format_i18n($prompt_participants))); ?></p>
                    <?php endif; ?>
                    <?php if ($prompt_url !== ''): ?>
                        <a class="hw-home-btn hw-home-prompt-band__cta" href="<?php echo esc_url($prompt_url); ?>"><?php echo esc_html($prompt_cta); ?></a>
                    <?php else: ?>
                        <span class="hw-home-prompt-badge" role="status"><?php echo esc_html__('Prompt Coming Soon', 'default'); ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <?php
        $genre_tiles = function_exists('hw_homepage_genre_entry_tiles') ? hw_homepage_genre_entry_tiles(10) : [];
        $catalog_count = function_exists('hw_homepage_catalog_story_count') ? hw_homepage_catalog_story_count() : 0;
        $show_hidden_gems_rail = $catalog_count >= 8 && !empty($hidden_gems) && empty($hidden_gem_low_data);
        $explore_trending_url = add_query_arg('sort_by', 'momentum', home_url('/explore/'));
        ?>
        <?php if (!empty($genre_tiles)): ?>
        <section class="hw-home-genre-entry" aria-labelledby="hw-home-genre-entry-heading" data-hw-genre-marquee>
            <div class="hw-home-genre-entry__panel">
                <h2 id="hw-home-genre-entry-heading" class="hw-home-genre-entry__label"><?php echo esc_html__('Shelves', 'default'); ?></h2>
                <div class="hw-home-genre-entry__viewport" aria-label="<?php echo esc_attr__('Genre shelves', 'default'); ?>">
                    <div class="hw-home-genre-entry__track">
                        <?php
                        $render_genre_tile = static function ($tile, $decorative = false) {
                            $tile_count = (int) ($tile['count'] ?? 0);
                            $tile_icon = (string) ($tile['icon'] ?? 'book');
                            $bucket = sanitize_html_class((string) ($tile['bucket'] ?? $tile['slug'] ?? ''));
                            $icon_html = function_exists('hw_icon') ? hw_icon($tile_icon, 'hw-home-genre-entry__hw-icon') : '';
                            $aria = $decorative ? ' aria-hidden="true" tabindex="-1"' : '';
                            ?>
                            <a class="hw-home-genre-entry__tile hw-home-genre-entry__tile--<?php echo esc_attr($bucket); ?>" href="<?php echo esc_url($tile['url']); ?>"<?php echo $aria; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
                                <span class="hw-home-genre-entry__sheen" aria-hidden="true"></span>
                                <span class="hw-home-genre-entry__glow" aria-hidden="true"></span>
                                <span class="hw-home-genre-entry__icon" aria-hidden="true"><?php echo $icon_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <span class="hw-home-genre-entry__meta">
                                    <span class="hw-home-genre-entry__name"><?php echo esc_html($tile['name']); ?></span>
                                    <span class="hw-home-genre-entry__count"><?php
                                        echo esc_html($tile_count > 0
                                            ? sprintf(_n('%s story', '%s stories', $tile_count, 'default'), number_format_i18n($tile_count))
                                            : __('Open shelf', 'default'));
                                    ?></span>
                                </span>
                            </a>
                            <?php
                        };
                        foreach ($genre_tiles as $tile) {
                            $render_genre_tile($tile, false);
                        }
                        foreach ($genre_tiles as $tile) {
                            $render_genre_tile($tile, true);
                        }
                        ?>
                    </div>
                </div>
                <a class="hw-home-genre-entry__all" href="<?php echo esc_url(home_url('/explore/')); ?>"><?php echo esc_html__('Explore all', 'default'); ?> →</a>
            </div>
        </section>
        <?php endif; ?>

        <section class="hw-home-mid-row" aria-label="<?php echo esc_attr__('Pick back up and latest chapters', 'default'); ?>">
            <article class="hw-home-feature-card hw-home-continue-card<?php echo $continue ? ' has-progress' : ''; ?>"<?php echo $continue ? ' style="--hw-continue-pct:' . esc_attr((string) $continue_progress) . ';"' : ''; ?>>
                <span class="hw-home-continue-card__glow" aria-hidden="true"></span>
                <div class="hw-home-continue-head">
                    <h3><?php echo esc_html__('Pick back up', 'default'); ?></h3>
                    <?php if ($continue && $continue_read_mins > 0): ?>
                        <span class="hw-home-continue-head__meta"><?php echo esc_html(sprintf(_n('~%d min left', '~%d mins left', $continue_read_mins, 'default'), $continue_read_mins)); ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($continue): ?>
                    <div class="hw-home-continue-inner">
                        <a class="hw-home-continue-cover" href="<?php echo esc_url($continue['url']); ?>">
                            <span class="hw-home-continue-cover__ring" aria-hidden="true"></span>
                            <img src="<?php echo esc_url($continue['cover']); ?>" alt="<?php echo esc_attr($continue['title']); ?>" loading="eager" decoding="async">
                        </a>
                        <div class="hw-home-continue-main">
                            <strong class="hw-home-continue-title"><a href="<?php echo esc_url($continue['url']); ?>"><?php echo esc_html($continue['title']); ?></a></strong>
                            <?php if (!empty($continue['author'])): ?>
                                <span class="hw-home-continue-author"><?php echo esc_html($continue['author']); ?></span>
                            <?php endif; ?>
                            <span class="hw-home-continue-badge"><?php echo esc_html($continue_last_label); ?></span>
                            <?php if (!empty($continue['last_chapter'])): ?><span class="hw-home-continue-chapter"><?php echo esc_html($continue['last_chapter']); ?></span><?php endif; ?>
                            <?php if (!empty($continue['chapter_preview'])): ?>
                                <p class="hw-home-continue-preview"><?php echo esc_html($continue['chapter_preview']); ?></p>
                            <?php endif; ?>
                            <div class="hw-home-continue-progress" aria-label="<?php echo esc_attr(sprintf(__('Reading progress %d percent', 'default'), $continue_progress)); ?>">
                                <div class="hw-home-continue-progress-row">
                                    <div class="hw-home-continue-progress-track"><span style="width:<?php echo esc_attr($continue_progress); ?>%;"></span></div>
                                    <span class="hw-home-continue-progress-pct"><?php echo esc_html($continue_progress); ?>%</span>
                                </div>
                            </div>
                            <div class="hw-home-continue-action">
                                <a class="hw-home-btn hw-home-btn-continue" href="<?php echo esc_url($continue['url']); ?>"><?php echo esc_html__('Continue Reading', 'default'); ?></a>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <p class="hw-home-empty"><?php echo esc_html__('Start a story and it will wait for you here.', 'default'); ?></p>
                    <p class="hw-home-empty-cta-inline"><a class="hw-home-btn hw-home-btn-small" href="<?php echo esc_url($explore_trending_url); ?>"><?php echo esc_html__('Find a story to sit with', 'default'); ?></a></p>
                <?php endif; ?>
            </article>

            <section class="hw-home-feature-card hw-home-latest-card" data-hw-latest-updates>
                <div class="hw-home-updates-head-inner">
                    <h3><?php echo esc_html__('Fresh pages', 'default'); ?></h3>
                    <div class="hw-home-updates-head-tools">
                        <div class="hw-home-updates-filter" role="group" aria-label="<?php echo esc_attr__('Filter latest chapters', 'default'); ?>">
                            <button type="button" class="hw-home-updates-filter__btn is-active" data-hw-latest-filter="all" aria-pressed="true"><?php echo esc_html__('All', 'default'); ?></button>
                            <button type="button" class="hw-home-updates-filter__btn" data-hw-latest-filter="following" aria-pressed="false"><?php echo esc_html__('Following', 'default'); ?></button>
                        </div>
                        <a class="hw-home-updates-all" href="<?php echo esc_url(home_url('/explore/')); ?>"><?php echo esc_html__('View all →', 'default'); ?></a>
                    </div>
                </div>
                <div class="hw-home-updates-panel" data-hw-latest-panel="all">
                    <?php if (!empty($recent_display)): ?>
                        <div class="hw-home-updates-list hw-home-updates-list--dense">
                            <?php
                            foreach ($recent_display as $story) {
                                if (!empty($story['_hw_update_placeholder'])) {
                                    hw_home_render_placeholder_update_row((int) ($story['_slot'] ?? 0));
                                } else {
                                    hw_home_render_latest_update_row($story);
                                }
                            }
                            ?>
                        </div>
                    <?php else: ?>
                        <p class="hw-home-empty"><?php echo esc_html__('No recent updates yet.', 'default'); ?></p>
                    <?php endif; ?>
                </div>
                <div class="hw-home-updates-panel" data-hw-latest-panel="following" hidden>
                    <?php if ($has_followed_updates): ?>
                        <div class="hw-home-updates-list hw-home-updates-list--dense">
                            <?php foreach ($followed_updates as $story) {
                                hw_home_render_latest_update_row($story);
                            } ?>
                        </div>
                    <?php else: ?>
                        <div class="hw-home-updates-empty hw-home-updates-empty--following">
                            <p class="hw-home-empty"><?php echo esc_html__('Follow stories to see their newest chapters here.', 'default'); ?></p>
                            <p class="hw-home-empty-cta-inline"><a class="hw-home-btn hw-home-btn-small" href="<?php echo esc_url($explore_trending_url); ?>"><?php echo esc_html__('Find stories to follow', 'default'); ?></a></p>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </section>

        <?php if ($show_hidden_gems_rail): ?>
        <section class="hw-home-section hw-home-section-gems">
            <div class="hw-home-section-head hw-home-section-head--split">
                <div class="hw-home-section-head__copy">
                    <h2><?php echo esc_html__('Quiet finds', 'default'); ?></h2>
                    <p class="hw-home-section-lede"><?php echo esc_html__('Worth the slower look.', 'default'); ?></p>
                </div>
                <a class="hw-home-section-viewall" href="<?php echo esc_url(add_query_arg('sort_by', 'hidden_gem', home_url('/explore/'))); ?>"><?php echo esc_html__('Browse the shelf', 'default'); ?> →</a>
            </div>
            <div class="hw-home-card-grid hw-home-card-grid--scroll">
                <?php foreach (array_slice($hidden_gems, 0, 6) as $story) {
                    hw_home_render_card($story, true);
                } ?>
            </div>
        </section>
        <?php endif; ?>

        <section class="hw-home-community-cta">
            <?php if ($cta_mugs !== ''): ?>
                <img class="hw-home-community-cta__art" src="<?php echo esc_url($cta_mugs); ?>" alt="" width="220" height="220" decoding="async" loading="lazy">
            <?php endif; ?>
            <div class="hw-home-community-cta__copy">
                <h2><?php echo esc_html((string) ($cta['title'] ?? __('Come sit with other readers.', 'default'))); ?></h2>
                <p><?php echo esc_html((string) ($cta['body'] ?? __('The hearth is for the ones who stay.', 'default'))); ?></p>
            </div>
            <a class="hw-home-btn" href="<?php echo esc_url($cta_url); ?>"><?php echo esc_html($cta_label); ?></a>
        </section>

        <footer class="hw-home-footer">
            <div>Hearthwrite</div>
            <small>Where stories burn brighter.</small>
        </footer>
        <?php if ($can_rebuild): ?>
            <div class="hw-home-admin-footer-slot" aria-label="<?php echo esc_attr__('Homepage snapshot tools', 'default'); ?>">
                <div class="hw-home-admin-tools">
                    <a class="hw-home-btn hw-home-btn-small" href="<?php echo esc_url($rebuild_url); ?>">Rebuild Homepage Snapshot</a>
                    <span>featured: <?php echo esc_html((int) ($snapshot['featured_id'] ?? 0)); ?></span>
                    <span>trending: <?php echo esc_html(count((array) ($snapshot['trending_ids'] ?? []))); ?><?php if ($trending_low_data): ?>*<?php endif; ?></span>
                    <span>popular: <?php echo esc_html(count((array) ($snapshot['popular_ids'] ?? []))); ?><?php if ($popular_low_data): ?>*<?php endif; ?></span>
                    <span>gems: <?php echo esc_html(count((array) ($snapshot['hidden_gem_ids'] ?? []))); ?><?php if ($hidden_gem_low_data): ?>*<?php endif; ?></span>
                    <span>recent: <?php echo esc_html(count((array) ($snapshot['recent_ids'] ?? []))); ?></span>
                    <span>hero slides: <?php echo esc_html(count($hero_slides)); ?></span>
                    <span>hero ids: <?php echo esc_html(implode(',', array_map(static function($s){ return (int) ($s['story']['id'] ?? 0); }, $hero_slides))); ?></span>
                </div>
                <?php if (is_array($snapshot_diag)): ?>
                    <details class="hw-home-admin-diagnostics hw-home-admin-diagnostics--footer">
                        <summary>Snapshot diagnostics</summary>
                        <div class="hw-home-admin-diagnostics-grid">
                            <span>environment: <strong><?php echo esc_html((string) ($snapshot_diag['environment'] ?? 'unknown')); ?></strong></span>
                            <span>WP_DEBUG: <strong><?php echo esc_html($diag_yes_no($snapshot_diag['wp_debug'] ?? 0)); ?></strong></span>
                            <span>low-data mode: <strong><?php echo esc_html($diag_yes_no($snapshot_diag['low_data_mode'] ?? 0)); ?></strong></span>
                            <span>HW_HOME_LOW_DATA_MODE: <strong><?php echo esc_html($diag_yes_no($snapshot_diag['hw_home_low_data_mode'] ?? 0)); ?></strong></span>
                            <span>generated_at: <strong><?php echo esc_html((string) ($snapshot_diag['generated_at'] ?? '')); ?></strong></span>
                            <span>featured_id: <strong><?php echo esc_html((int) ($snapshot['featured_id'] ?? 0)); ?></strong></span>
                            <span>trending_ids (<?php echo esc_html(count((array) ($snapshot_diag['trending_ids'] ?? []))); ?>): <strong><?php echo esc_html($diag_ids($snapshot_diag['trending_ids'] ?? [])); ?></strong></span>
                            <span>popular_ids (<?php echo esc_html(count((array) ($snapshot_diag['popular_ids'] ?? []))); ?>): <strong><?php echo esc_html($diag_ids($snapshot_diag['popular_ids'] ?? [])); ?></strong></span>
                            <span>hidden_gem_ids (<?php echo esc_html(count((array) ($snapshot_diag['hidden_gem_ids'] ?? []))); ?>): <strong><?php echo esc_html($diag_ids($snapshot_diag['hidden_gem_ids'] ?? [])); ?></strong></span>
                            <span>recent_ids (<?php echo esc_html(count((array) ($snapshot_diag['recent_ids'] ?? []))); ?>): <strong><?php echo esc_html($diag_ids($snapshot_diag['recent_ids'] ?? [])); ?></strong></span>
                            <span>random_story_id: <strong><?php echo esc_html((int) ($snapshot['random_story_id'] ?? 0)); ?></strong></span>
                            <span>trending fallback: <strong><?php echo esc_html($diag_yes_no($snapshot_diag['trending_fallback_applied'] ?? 0)); ?></strong></span>
                            <span>popular fallback: <strong><?php echo esc_html($diag_yes_no($snapshot_diag['popular_fallback_applied'] ?? 0)); ?></strong></span>
                        </div>
                        <div class="hw-home-admin-table-wrap">
                            <table class="hw-home-admin-table">
                                <thead>
                                    <tr>
                                        <th>ID</th><th>Title</th><th>Momentum</th><th>Popularity</th><th>Recent Unique 7d</th><th>Recent Opens 7d</th>
                                        <th>Total Unique</th><th>Follows</th><th>Rating Count</th><th>Rating Weighted</th>
                                        <th>Trending</th><th>Popular</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($diag_rows as $row): ?>
                                    <tr>
                                        <td><?php echo esc_html((int) ($row['story_id'] ?? 0)); ?></td>
                                        <td><?php echo esc_html((string) ($row['title'] ?? '')); ?></td>
                                        <td><?php echo esc_html(number_format_i18n((float) ($row['hw_momentum_score'] ?? 0), 2)); ?></td>
                                        <td><?php echo esc_html(number_format_i18n((float) ($row['hw_popularity_score'] ?? 0), 2)); ?></td>
                                        <td><?php echo esc_html((int) ($row['hw_recent_unique_reader_count_7d'] ?? 0)); ?></td>
                                        <td><?php echo esc_html((int) ($row['hw_recent_open_count_7d'] ?? 0)); ?></td>
                                        <td><?php echo esc_html((int) ($row['hw_story_unique_reader_count'] ?? 0)); ?></td>
                                        <td><?php echo esc_html((int) ($row['follow_count'] ?? 0)); ?></td>
                                        <td><?php echo esc_html((int) ($row['rating_count'] ?? 0)); ?></td>
                                        <td><?php echo esc_html(number_format_i18n((float) ($row['rating_weighted'] ?? 0), 2)); ?></td>
                                        <td>
                                            <?php echo !empty($row['trending_gate_pass']) ? 'pass' : 'fail'; ?>
                                            <?php if (empty($row['trending_gate_pass']) && !empty($row['trending_reject_reason'])): ?>
                                                <br><small><?php echo esc_html(implode('; ', array_map('strval', (array) $row['trending_reject_reason']))); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php echo !empty($row['popular_gate_pass']) ? 'pass' : 'fail'; ?>
                                            <?php if (empty($row['popular_gate_pass']) && !empty($row['popular_reject_reason'])): ?>
                                                <br><small><?php echo esc_html(implode('; ', array_map('strval', (array) $row['popular_reject_reason']))); ?></small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </details>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
    </div>
    <script>
    (function () {
      var root = document.querySelector('[data-hw-featured-final-carousel]');
      if (!root) return;
      var slides = Array.prototype.slice.call(root.querySelectorAll('[data-hw-featured-slide]'));
      var dots = Array.prototype.slice.call(root.querySelectorAll('[data-hw-featured-dot]'));
      var idx = 0, t = null;
      function paint(next) {
        if (!slides.length) return;
        idx = (next + slides.length) % slides.length;
        var L = slides.length;
        slides.forEach(function (el, i) {
          el.classList.remove('is-active', 'is-prev', 'is-next', 'is-prev2', 'is-next2');
          if (L === 2) {
            if (i === idx) el.classList.add('is-active');
            else el.classList.add(i > idx ? 'is-next' : 'is-prev');
            return;
          }
          var diff = (i - idx + L) % L;
          if (diff === 0) el.classList.add('is-active');
          else if (diff === 1) el.classList.add('is-next');
          else if (diff === L - 1) el.classList.add('is-prev');
          else if (diff === 2) el.classList.add('is-next2');
          else if (diff === L - 2) el.classList.add('is-prev2');
        });
        dots.forEach(function (el, i) { el.classList.toggle('is-active', i === idx); });
      }
      function kick() {
        if (slides.length < 2) return;
        if (t) window.clearInterval(t);
        t = window.setInterval(function () { paint(idx + 1); }, 7000);
      }
      var prev = root.querySelector('[data-hw-featured-prev]');
      var next = root.querySelector('[data-hw-featured-next]');
      if (prev) prev.addEventListener('click', function () { paint(idx - 1); kick(); });
      if (next) next.addEventListener('click', function () { paint(idx + 1); kick(); });
      dots.forEach(function (el) {
        el.addEventListener('click', function () {
          var n = parseInt(el.getAttribute('data-hw-featured-dot') || '0', 10);
          paint(n); kick();
        });
      });
      paint(0);
      kick();
    })();

    (function () {
      var root = document.querySelector('[data-hw-gems]');
      if (!root) return;
      var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-hw-gem-tab]'));
      var panels = Array.prototype.slice.call(document.querySelectorAll('[data-hw-gem-panel]'));
      if (!tabs.length || !panels.length) return;
      function show(i) {
        tabs.forEach(function (el, idx) { el.classList.toggle('is-active', idx === i); });
        panels.forEach(function (el, idx) { el.classList.toggle('is-active', idx === i); });
      }
      tabs.forEach(function (el) {
        el.addEventListener('click', function () {
          var i = parseInt(el.getAttribute('data-hw-gem-tab') || '0', 10);
          show(i);
        });
      });
      show(0);
    })();

    (function () {
      function stepMove(strip, dir) {
        var viewport = strip.querySelector('.hw-home-card-strip-viewport');
        var track = strip.querySelector('.hw-home-card-grid--scroll');
        if (!viewport || !track) return;
        var gap = 14;
        var card = track.querySelector('.hw-home-card');
        var step = 184;
        if (card) {
          var r = card.getBoundingClientRect();
          step = r.width + gap;
        }
        var maxOff = Math.max(0, track.scrollWidth - viewport.clientWidth);
        var cur = parseFloat(track.getAttribute('data-hw-strip-offset') || '0') || 0;
        cur += dir * step;
        if (cur < 0) cur = 0;
        if (cur > maxOff) cur = maxOff;
        track.setAttribute('data-hw-strip-offset', String(cur));
        track.style.transform = 'translate3d(' + (-cur) + 'px,0,0)';
        var prev = strip.querySelector('[data-hw-strip-prev]');
        var next = strip.querySelector('[data-hw-strip-next]');
        if (prev) prev.disabled = cur <= 0;
        if (next) next.disabled = cur >= maxOff - 0.5;
      }
      function bindStrip(strip) {
        var track = strip.querySelector('.hw-home-card-grid--scroll');
        var prev = strip.querySelector('[data-hw-strip-prev]');
        var next = strip.querySelector('[data-hw-strip-next]');
        if (!track) return;
        track.setAttribute('data-hw-strip-offset', '0');
        track.style.transform = 'translate3d(0,0,0)';
        function clamp() {
          var viewport = strip.querySelector('.hw-home-card-strip-viewport');
          if (!viewport) return;
          var maxOff = Math.max(0, track.scrollWidth - viewport.clientWidth);
          var cur = parseFloat(track.getAttribute('data-hw-strip-offset') || '0') || 0;
          if (cur > maxOff) {
            cur = maxOff;
            track.setAttribute('data-hw-strip-offset', String(cur));
            track.style.transform = 'translate3d(' + (-cur) + 'px,0,0)';
          }
          if (prev) prev.disabled = cur <= 0;
          if (next) next.disabled = cur >= maxOff - 0.5;
        }
        if (prev) prev.addEventListener('click', function () { stepMove(strip, -1); });
        if (next) next.addEventListener('click', function () { stepMove(strip, 1); });
        window.addEventListener('resize', function () { clamp(); });
        clamp();
      }
      Array.prototype.forEach.call(document.querySelectorAll('[data-hw-card-strip]'), bindStrip);
    })();

    (function () {
      var root = document.querySelector('[data-hw-genre-marquee]');
      if (!root) return;
      var track = root.querySelector('.hw-home-genre-entry__track');
      if (!track) return;
      var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      if (reduce) {
        root.classList.add('is-static');
        return;
      }
      var paused = false;
      var offset = 0;
      var speed = 28; // px/sec
      var last = 0;
      function loop(ts) {
        if (!last) last = ts;
        var dt = Math.min(0.05, (ts - last) / 1000);
        last = ts;
        if (!paused) {
          offset += speed * dt;
          var half = track.scrollWidth / 2;
          if (half > 0 && offset >= half) {
            offset -= half;
          }
          track.style.transform = 'translate3d(' + (-offset) + 'px,0,0)';
        }
        window.requestAnimationFrame(loop);
      }
      function setPaused(v) {
        paused = !!v;
        root.classList.toggle('is-paused', paused);
      }
      root.addEventListener('mouseenter', function () { setPaused(true); });
      root.addEventListener('mouseleave', function () { setPaused(false); });
      root.addEventListener('focusin', function () { setPaused(true); });
      root.addEventListener('focusout', function (e) {
        if (!root.contains(e.relatedTarget)) setPaused(false);
      });
      window.requestAnimationFrame(loop);
    })();

    (function () {
      var section = document.querySelector('[data-hw-random-section]');
      if (!section) return;
      var poolEl = document.getElementById('hw-home-random-pool-json');
      var pool = [];
      try {
        pool = poolEl && poolEl.textContent ? JSON.parse(poolEl.textContent) : [];
      } catch (e) {
        pool = [];
      }
      if (!Array.isArray(pool)) pool = [];
      var card = section.matches('[data-hw-random-card]') ? section : section.querySelector('[data-hw-random-card]');
      var btn = section.querySelector('[data-hw-random-shuffle]');
      var note = section.querySelector('[data-hw-random-shuffle-note]');
      if (!card || !btn) return;
      function getCur() {
        var c = parseInt(section.getAttribute('data-hw-random-current') || '0', 10);
        if (isNaN(c) || c < 0) c = 0;
        if (c >= pool.length) c = 0;
        return c;
      }
      function setCur(i) {
        section.setAttribute('data-hw-random-current', String(i));
      }
      function apply(i) {
        var row = pool[i];
        if (!row) return;
        var cover = card.querySelector('[data-hw-random-cover]');
        var img = cover ? cover.querySelector('img') : null;
        var titleA = card.querySelector('[data-hw-random-title] a');
        var syn = card.querySelector('[data-hw-random-synopsis]');
        var metrics = card.querySelectorAll('[data-hw-random-metrics] .hw-home-metric-value');
        var cta = card.querySelector('[data-hw-random-cta]');
        var read = row.read_now_url || row.url || '#';
        var surl = row.url || '#';
        if (cover) cover.href = read;
        if (img) {
          img.src = row.cover || '';
          img.alt = row.title || '';
        }
        if (titleA) {
          titleA.href = surl;
          titleA.textContent = row.title || '';
        }
        if (syn) syn.textContent = row.excerpt || '';
        if (metrics.length > 1) {
          metrics[0].textContent = row.views_fmt != null ? String(row.views_fmt) : '';
          metrics[1].textContent = row.rating_fmt != null ? String(row.rating_fmt) : '';
        }
        if (cta) cta.href = read;
        setCur(i);
      }
      function pickNext(cur) {
        var L = pool.length;
        if (L < 2) return cur;
        var n = cur;
        var g = 0;
        while (n === cur && g++ < 40) {
          n = Math.floor(Math.random() * L);
        }
        return n;
      }
      if (pool.length < 2) {
        btn.disabled = true;
        btn.setAttribute('aria-disabled', 'true');
        if (note) note.removeAttribute('hidden');
      } else if (note) {
        note.setAttribute('hidden', 'hidden');
      }
      btn.addEventListener('click', function () {
        if (pool.length < 2 || btn.disabled) return;
        apply(pickNext(getCur()));
      });
    })();

    (function () {
      var root = document.querySelector('[data-hw-latest-updates]');
      if (!root) return;
      var buttons = root.querySelectorAll('[data-hw-latest-filter]');
      var panels = root.querySelectorAll('[data-hw-latest-panel]');
      if (!buttons.length || !panels.length) return;
      var storageKey = 'hw_home_latest_filter';
      function setMode(mode) {
        mode = mode === 'following' ? 'following' : 'all';
        Array.prototype.forEach.call(buttons, function (btn) {
          var on = btn.getAttribute('data-hw-latest-filter') === mode;
          btn.classList.toggle('is-active', on);
          btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        Array.prototype.forEach.call(panels, function (panel) {
          var show = panel.getAttribute('data-hw-latest-panel') === mode;
          if (show) panel.removeAttribute('hidden');
          else panel.setAttribute('hidden', 'hidden');
        });
        root.setAttribute('data-hw-latest-mode', mode);
        try { window.localStorage.setItem(storageKey, mode); } catch (e) {}
      }
      Array.prototype.forEach.call(buttons, function (btn) {
        btn.addEventListener('click', function () {
          setMode(btn.getAttribute('data-hw-latest-filter') || 'all');
        });
      });
      var saved = '';
      try { saved = window.localStorage.getItem(storageKey) || ''; } catch (e) { saved = ''; }
      if (saved === 'following' || saved === 'all') setMode(saved);
    })();
    </script>
    <?php
    return ob_get_clean();
}
