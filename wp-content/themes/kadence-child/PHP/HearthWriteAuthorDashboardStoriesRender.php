<?php
/**
 * Author Dashboard — Stories panel (bookshelf library).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_render_story_card')) {
    /**
     * @param array<string, mixed> $story
     */
    function hw_ad_render_story_card(array $story) {
        $sid = (int) ($story['id'] ?? 0);
        $status = (string) ($story['status'] ?? 'draft');
        $title = (string) ($story['title'] ?? '');
        $cover_url = trim((string) ($story['cover_url'] ?? ''));
        if ($cover_url === '' && function_exists('hw_ad_get_story_cover_url')) {
            $cover_url = hw_ad_get_story_cover_url($sid);
        }
        if (array_key_exists('has_cover_art', $story)) {
            $has_cover = (bool) $story['has_cover_art'];
        } else {
            $has_cover = hw_ad_story_has_cover_art($sid, $cover_url);
        }

        $permalink = (string) ($story['permalink'] ?? '#');
        $manage_url = trim((string) ($story['manage_url'] ?? ''));
        if ($manage_url === '') {
            $manage_url = function_exists('hw_author_dashboard_panel_url')
                ? hw_author_dashboard_panel_url('manage', ['story_id' => $sid])
                : add_query_arg(['hw_dashboard' => 'manage', 'story_id' => $sid], home_url('/studio/'));
        }
        $manage_url = apply_filters('hw_author_dashboard_story_manage_url', $manage_url, $sid, $story);
        $view_url = apply_filters('hw_author_dashboard_story_view_url', $permalink, $sid, $story);

        $search_blob = strtolower(
            $title . ' '
            . implode(' ', (array) ($story['genres'] ?? [])) . ' '
            . implode(' ', (array) ($story['tags'] ?? []))
        );

        $rating_value = isset($story['rating']) && $story['rating'] !== null && $story['rating'] !== ''
            ? (float) $story['rating']
            : 0;

        $views_label = (string) ($story['views_label'] ?? __('N/A', 'default'));
        $rating_label = (string) ($story['rating_label'] ?? __('N/A', 'default'));
        $readers_label = (string) ($story['readers_label'] ?? __('N/A', 'default'));
        $chapter_count = (int) ($story['chapter_count'] ?? 0);
        $attention = is_array($story['attention'] ?? null) ? $story['attention'] : [];
        $attention_score = (int) ($attention['score'] ?? 0);
        $health = is_array($story['health'] ?? null) ? $story['health'] : [];
        if ($health === [] && function_exists('hw_ad_story_card_health')) {
            $health = hw_ad_story_card_health($story);
        }
        $health_key = sanitize_key((string) ($health['status_key'] ?? 'building'));
        if (!in_array($health_key, ['strong', 'stable', 'at_risk', 'building'], true)) {
            $health_key = 'building';
        }

        ob_start();
        ?>
        <article
            class="hw-story-book hw-story-book--health-<?php echo esc_attr($health_key); ?><?php echo $attention_score > 0 ? ' is-attention' : ''; ?>"
            data-hw-ad-story-card
            data-story-id="<?php echo esc_attr((string) $sid); ?>"
            data-status="<?php echo esc_attr($status); ?>"
            data-search="<?php echo esc_attr($search_blob); ?>"
            data-updated="<?php echo esc_attr((string) (int) ($story['last_updated_ts'] ?? 0)); ?>"
            data-readers="<?php echo esc_attr((string) (int) ($story['readers'] ?? 0)); ?>"
            data-views="<?php echo esc_attr((string) (int) ($story['views'] ?? 0)); ?>"
            data-momentum="<?php echo esc_attr((string) (int) ($story['momentum_score'] ?? 0)); ?>"
            data-rating="<?php echo esc_attr((string) $rating_value); ?>"
            data-attention="<?php echo esc_attr((string) $attention_score); ?>"
            data-health="<?php echo esc_attr($health_key); ?>"
            data-chapters="<?php echo esc_attr((string) $chapter_count); ?>"
        >
            <div class="hw-story-book-glow" aria-hidden="true"></div>
            <div class="hw-story-book-shadow" aria-hidden="true"></div>

            <div class="hw-story-book-body">
                <div class="hw-story-book-spine" aria-hidden="true">
                    <span class="hw-story-book-spine__line" aria-hidden="true"></span>
                </div>

                <a class="hw-story-book-cover" href="<?php echo esc_url($manage_url); ?>">
                    <?php if ($has_cover) : ?>
                        <img
                            class="hw-story-book-image"
                            src="<?php echo esc_url($cover_url); ?>"
                            alt=""
                            loading="lazy"
                            width="400"
                            height="600"
                        />
                    <?php else : ?>
                        <div class="hw-story-book-placeholder" aria-hidden="true">
                            <span class="hw-story-book-placeholder__icon"><?php echo hw_author_dashboard_icon('fire'); // phpcs:ignore ?></span>
                            <span class="hw-story-book-placeholder__label"><?php esc_html_e('No Cover', 'default'); ?></span>
                        </div>
                    <?php endif; ?>

                    <span class="hw-story-book-status hw-story-book-status--<?php echo esc_attr($status); ?>">
                        <?php echo esc_html((string) ($story['status_label'] ?? '')); ?>
                    </span>
                    <?php if (!empty($story['is_dummy'])) : ?>
                        <span class="hw-story-book-status hw-story-book-status--demo"><?php esc_html_e('Demo', 'default'); ?></span>
                    <?php endif; ?>

                    <span class="hw-story-book-overlay" aria-hidden="true"></span>
                    <span class="hw-story-book-frame" aria-hidden="true"></span>

                    <div class="hw-story-book-stats">
                        <span class="hw-story-book-stat" title="<?php esc_attr_e('Views', 'default'); ?>">
                            <span class="hw-story-book-stat__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('eye'); // phpcs:ignore ?></span>
                            <span class="hw-story-book-stat__value"><?php echo esc_html($views_label); ?></span>
                        </span>
                        <span class="hw-story-book-stat" title="<?php esc_attr_e('Rating', 'default'); ?>">
                            <span class="hw-story-book-stat__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('star'); // phpcs:ignore ?></span>
                            <span class="hw-story-book-stat__value"><?php echo esc_html($rating_label); ?></span>
                        </span>
                        <span class="hw-story-book-stat" title="<?php esc_attr_e('Readers', 'default'); ?>">
                            <span class="hw-story-book-stat__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('users'); // phpcs:ignore ?></span>
                            <span class="hw-story-book-stat__value"><?php echo esc_html($readers_label); ?></span>
                        </span>
                    </div>
                </a>

                <div class="hw-story-book-pages" aria-hidden="true"></div>
            </div>

            <nav class="hw-story-book-actions" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: story title */ __('Actions for %s', 'default'), $title)); ?>">
                <a class="hw-story-book-actions__btn hw-story-book-actions__btn--primary" href="<?php echo esc_url($manage_url); ?>">
                    <?php esc_html_e('Manage', 'default'); ?>
                </a>
                <a class="hw-story-book-actions__btn" href="<?php echo esc_url($view_url); ?>">
                    <?php esc_html_e('View', 'default'); ?>
                </a>
            </nav>

            <h2 class="hw-story-book-title">
                <a href="<?php echo esc_url($manage_url); ?>"><?php echo esc_html($title); ?></a>
            </h2>
        </article>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_author_dashboard_render_stories')) {
    function hw_author_dashboard_render_stories($user_id) {
        $user_id = absint($user_id);
        $data = hw_ad_get_author_stories_dashboard_data($user_id);
        $stories = (array) ($data['stories'] ?? []);
        $pulse = is_array($data['pulse'] ?? null) ? $data['pulse'] : [];
        $count = count($stories);

        if (current_user_can('manage_options') && function_exists('hw_ad_log_story_cover_debug')) {
            foreach ($stories as $story_row) {
                $sid = (int) ($story_row['id'] ?? 0);
                if ($sid > 0) {
                    hw_ad_log_story_cover_debug($sid, 'stories_bookshelf');
                }
            }
        }
        $new_story_url = function_exists('hw_author_dashboard_new_story_url')
            ? hw_author_dashboard_new_story_url($user_id)
            : hw_author_dashboard_panel_url('create-story');
        $initial_status = function_exists('hw_ad_get_stories_status_filter_from_request')
            ? hw_ad_get_stories_status_filter_from_request()
            : 'all';

        ob_start();
        ?>
        <div class="hw-ad-stories hw-author-dashboard-stories" data-hw-ad-stories data-hw-ad-stories-initial-status="<?php echo esc_attr($initial_status); ?>">
            <section class="hw-stories-library" data-hw-ad-stories-library>
                <header class="hw-stories-library-header">
                    <div class="hw-stories-library-header__copy">
                        <div class="hw-stories-eyebrow"><?php esc_html_e('Creator Library', 'default'); ?></div>
                        <h1 class="hw-stories-library-header__title"><?php esc_html_e('Your Stories', 'default'); ?></h1>
                        <p class="hw-stories-library-header__subtitle"><?php esc_html_e('Health glows on each book. Tap a cover for Manage or View — care details live in Manage.', 'default'); ?></p>
                    </div>
                    <div class="hw-stories-header-actions" data-hw-studio-actions>
                        <?php if ($count > 0) : ?>
                            <span class="hw-stories-count">
                                <?php
                                printf(
                                    /* translators: %d: story count */
                                    esc_html(_n('%d Story', '%d Stories', $count, 'default')),
                                    $count
                                );
                                ?>
                            </span>
                        <?php endif; ?>
                        <a class="hw-stories-new-button hw-ad-btn hw-ad-btn--primary hw-ad-btn--new-story" href="<?php echo esc_url($new_story_url); ?>">
                            <span class="hw-ad-btn__plus" aria-hidden="true">+</span>
                            <?php esc_html_e('New Story', 'default'); ?>
                        </a>
                    </div>
                </header>

                <?php if ($count > 0) : ?>
                    <ul class="hw-stories-pulse" aria-label="<?php esc_attr_e('Library pulse', 'default'); ?>">
                        <li>
                            <strong><?php echo esc_html(number_format_i18n((int) ($pulse['published'] ?? 0))); ?></strong>
                            <span><?php esc_html_e('Live', 'default'); ?></span>
                        </li>
                        <li>
                            <strong><?php echo esc_html(number_format_i18n((int) ($pulse['draft'] ?? 0))); ?></strong>
                            <span><?php esc_html_e('Drafts', 'default'); ?></span>
                        </li>
                        <li<?php echo ((int) ($pulse['attention'] ?? 0) > 0) ? ' class="is-attention"' : ''; ?>>
                            <strong><?php echo esc_html(number_format_i18n((int) ($pulse['attention'] ?? 0))); ?></strong>
                            <span><?php esc_html_e('Need care', 'default'); ?></span>
                        </li>
                    </ul>
                <?php endif; ?>

                <div class="hw-stories-controls hw-ad-library-catalog" aria-label="<?php esc_attr_e('Story filters', 'default'); ?>">
                    <div class="hw-ad-story-search">
                        <span class="hw-ad-story-search__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('search'); // phpcs:ignore ?></span>
                        <input
                            type="search"
                            class="hw-ad-story-search__input"
                            placeholder="<?php esc_attr_e('Search stories…', 'default'); ?>"
                            data-hw-ad-stories-search
                            autocomplete="off"
                        />
                    </div>
                    <div class="hw-ad-select-wrap hw-ad-select-wrap--status">
                        <label class="screen-reader-text" for="hw-ad-stories-status"><?php esc_html_e('Status', 'default'); ?></label>
                        <select id="hw-ad-stories-status" class="hw-ad-select" data-hw-ad-stories-status>
                            <option value="all"<?php selected($initial_status, 'all'); ?>><?php esc_html_e('All Status', 'default'); ?></option>
                            <option value="published"<?php selected($initial_status, 'published'); ?>><?php esc_html_e('Published', 'default'); ?></option>
                            <option value="draft"<?php selected($initial_status, 'draft'); ?>><?php esc_html_e('Draft', 'default'); ?></option>
                            <option value="paused"<?php selected($initial_status, 'paused'); ?>><?php esc_html_e('Paused', 'default'); ?></option>
                            <option value="completed"<?php selected($initial_status, 'completed'); ?>><?php esc_html_e('Completed', 'default'); ?></option>
                        </select>
                    </div>
                    <div class="hw-ad-select-wrap hw-ad-select-wrap--sort">
                        <label class="screen-reader-text" for="hw-ad-stories-sort"><?php esc_html_e('Sort', 'default'); ?></label>
                        <select id="hw-ad-stories-sort" class="hw-ad-select" data-hw-ad-stories-sort>
                            <option value="updated"><?php esc_html_e('Recently Updated', 'default'); ?></option>
                            <option value="attention"><?php esc_html_e('Needs Care', 'default'); ?></option>
                            <option value="readers"><?php esc_html_e('Most Readers', 'default'); ?></option>
                            <option value="views"><?php esc_html_e('Most Views', 'default'); ?></option>
                            <option value="rating"><?php esc_html_e('Highest Rating', 'default'); ?></option>
                            <option value="momentum"><?php esc_html_e('Highest Momentum', 'default'); ?></option>
                        </select>
                    </div>
                </div>

                <div class="hw-stories-library-panel" data-hw-ad-stories-panel>
                    <?php if ($count === 0) : ?>
                        <div class="hw-stories-empty-state">
                            <p class="hw-stories-empty__kicker"><?php esc_html_e('Your shelf is waiting', 'default'); ?></p>
                            <p class="hw-stories-empty"><?php esc_html_e('Create a story with a cover, synopsis, and first chapter — then this library becomes your publishing desk.', 'default'); ?></p>
                            <div class="hw-stories-empty__cta">
                                <a class="hw-ad-btn hw-ad-btn--primary" href="<?php echo esc_url($new_story_url); ?>">
                                    <?php esc_html_e('Create New Story', 'default'); ?>
                                </a>
                            </div>
                        </div>
                    <?php else : ?>
                        <div class="hw-stories-shelves" data-hw-ad-stories-shelves aria-label="<?php esc_attr_e('Story shelves', 'default'); ?>"></div>
                        <div class="hw-stories-card-pool" data-hw-ad-stories-card-pool hidden>
                            <?php foreach ($stories as $story) : ?>
                                <?php echo hw_ad_render_story_card((array) $story); // phpcs:ignore ?>
                            <?php endforeach; ?>
                        </div>
                        <p class="hw-stories-empty-filter" data-hw-ad-stories-empty-filter hidden>
                            <?php esc_html_e('No stories match your filters.', 'default'); ?>
                        </p>
                    <?php endif; ?>
                </div>
            </section>
        </div>
        <?php
        return ob_get_clean();
    }
}
