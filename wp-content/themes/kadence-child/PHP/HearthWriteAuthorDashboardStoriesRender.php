<?php
/**
 * Author Dashboard — Stories panel (clay shelf and list).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_stories_view_from_request')) {
    /**
     * @return string
     */
    function hw_ad_stories_view_from_request(): string {
        $view = null !== filter_input(INPUT_GET, 'hw_stories_view')
            ? sanitize_key((string) filter_input(INPUT_GET, 'hw_stories_view'))
            : 'shelf';
        return $view === 'list' ? 'list' : 'shelf';
    }
}

if (!function_exists('hw_ad_stories_chip')) {
    /**
     * @param array<string,mixed> $story
     * @return array{label:string,class:string}
     */
    function hw_ad_stories_chip(array $story): array {
        if ((string) ($story['status'] ?? '') === 'draft') {
            return ['label' => __('Draft', 'default'), 'class' => 'md-chip t-quiet'];
        }
        $label = trim((string) ($story['momentum'] ?? ''));
        $map = [
            __('Surging', 'default') => 'md-chip ember',
            __('Strong', 'default') => 'md-chip t-strong',
            __('Rising', 'default') => 'md-chip t-rising',
            __('Quiet', 'default') => 'md-chip t-quiet',
            __('Building', 'default') => 'md-chip',
        ];
        if ($label !== '' && isset($map[$label])) {
            return ['label' => $label, 'class' => $map[$label]];
        }
        return ['label' => '', 'class' => ''];
    }
}

if (!function_exists('hw_ad_stories_metric_text')) {
    /**
     * @param mixed $value
     * @param bool $compact
     * @return string
     */
    function hw_ad_stories_metric_text(mixed $value, bool $compact = false): string {
        if ($value === null || $value === '') {
            return '—';
        }
        if ($compact && function_exists('hw_author_dashboard_format_compact')) {
            return hw_author_dashboard_format_compact($value);
        }
        return number_format_i18n((int) $value);
    }
}

if (!function_exists('hw_ad_stories_meta_line')) {
    /**
     * @param array<string,mixed> $story
     * @return string
     */
    function hw_ad_stories_meta_line(array $story): string {
        $bits = [];
        $status = trim((string) ($story['status_label'] ?? ''));
        if ($status !== '') {
            $bits[] = $status;
        }
        $genres = array_values(array_filter((array) ($story['genres'] ?? [])));
        if ($genres) {
            $bits[] = (string) $genres[0];
        }
        $chapters = (int) ($story['chapter_count'] ?? 0);
        $bits[] = $chapters > 0
            ? sprintf(
                /* translators: %s: chapter count */
                _n('%s chapter', '%s chapters', $chapters, 'default'),
                number_format_i18n($chapters)
            )
            : __('No chapters', 'default');
        $updated = trim((string) ($story['last_updated'] ?? ''));
        if ($updated !== '') {
            $bits[] = sprintf(
                /* translators: %s: relative time, e.g. "3 days ago" */
                __('Updated %s', 'default'),
                $updated
            );
        }
        return implode(' · ', $bits);
    }
}

if (!function_exists('hw_author_dashboard_render_stories')) {
    /**
     * @param int $user_id
     * @return string
     */
    function hw_author_dashboard_render_stories(int $user_id): string {
        $user_id = absint($user_id);
        $data = hw_ad_get_author_stories_dashboard_data($user_id);
        $stories = array_values(array_filter((array) ($data['stories'] ?? []), 'is_array'));
        $count = count($stories);
        $new_story_url = function_exists('hw_author_dashboard_new_story_url')
            ? hw_author_dashboard_new_story_url($user_id)
            : hw_author_dashboard_panel_url('create-story');
        $initial_status = function_exists('hw_ad_get_stories_status_filter_from_request')
            ? hw_ad_get_stories_status_filter_from_request()
            : 'all';
        $view = hw_ad_stories_view_from_request();
        $tiles = function_exists('hw_ad_stories_kpi_tiles') ? hw_ad_stories_kpi_tiles($stories) : [];

        $care = [];
        $ready = null;
        $ready_score = -1;
        foreach ($stories as $story) {
            $status = (string) ($story['status'] ?? '');
            if ($status === 'draft' && function_exists('hw_ad_stories_publish_checks')) {
                $checks = hw_ad_stories_publish_checks($story);
                $done = 0;
                foreach ($checks as $check) {
                    if (!empty($check['done'])) {
                        $done++;
                    }
                }
                if ($done > $ready_score) {
                    $ready_score = $done;
                    $ready = ['story' => $story, 'checks' => $checks, 'done' => $done];
                }
                continue;
            }
            $reason = function_exists('hw_ad_stories_care_line') ? hw_ad_stories_care_line($story) : '';
            if ($reason !== '') {
                $care[] = ['story' => $story, 'reason' => $reason];
            }
        }

        $care_visible = 0;
        foreach ($care as $index => $item) {
            $item_status = (string) ($item['story']['status'] ?? '');
            $show = $initial_status !== 'draft'
                && ($initial_status === 'all' || $item_status === $initial_status);
            $care[$index]['show'] = $show;
            if ($show) {
                $care_visible++;
            }
        }
        $show_ready = is_array($ready) && ($initial_status === 'all' || $initial_status === 'draft');

        $payload = function_exists('hw_studio_top_stories_payload')
            ? hw_studio_top_stories_payload($stories, 'wall')
            : ['mode' => 'wall', 'stories' => []];
        if ($initial_status !== 'all') {
            $payload['status'] = $initial_status;
        }
        $json = wp_json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        if (!is_string($json)) {
            $json = '{"mode":"wall","stories":[]}';
        }

        ob_start();
        ?>
        <div
            class="hw-stories hw-author-dashboard-stories"
            data-hw-ad-stories
            data-hw-stories-view="<?php echo esc_attr($view); ?>"
            data-hw-ad-stories-initial-status="<?php echo esc_attr($initial_status); ?>"
        >
            <div class="hw-stories-actions" data-hw-studio-actions>
                <label class="hw-stories-search">
                    <span class="hw-stories-search__icon" aria-hidden="true"><?php echo hw_author_dashboard_icon('search'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                    <input
                        type="search"
                        placeholder="<?php esc_attr_e('Search stories...', 'default'); ?>"
                        aria-label="<?php esc_attr_e('Search stories...', 'default'); ?>"
                        data-hw-ad-stories-search
                        autocomplete="off"
                    />
                </label>
                <a class="cbtn pri" href="<?php echo esc_url($new_story_url); ?>">+ <?php esc_html_e('Create New Story', 'default'); ?></a>
            </div>

            <?php if ($tiles) : ?>
                <section class="lib-slab hw-studio-slab hw-stories-kpi-slab" aria-label="<?php esc_attr_e('Catalog totals', 'default'); ?>">
                    <div class="hw-stories-kpis">
                        <?php foreach ($tiles as $tile) : ?>
                            <article class="hw-studio-kpi hw-stories-kpi">
                                <span class="hw-studio-ico hw-studio-kpi__ico" aria-hidden="true"><?php echo hw_author_dashboard_icon((string) $tile['icon']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <strong class="hw-studio-kpi__value"><?php echo esc_html((string) $tile['value']); ?></strong>
                                <span class="hw-studio-kpi__label"><?php echo esc_html((string) $tile['label']); ?></span>
                                <?php if (!empty($tile['delta'])) : ?>
                                    <span class="hw-stories-delta is-<?php echo esc_attr((string) ($tile['direction'] ?? 'flat')); ?>"><?php echo esc_html((string) $tile['delta']); ?></span>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <section class="lib-slab hw-studio-slab hw-stories-catalog" aria-label="<?php esc_attr_e('All stories', 'default'); ?>">
                <header class="hw-studio-slab__head">
                    <h2><?php esc_html_e('All stories', 'default'); ?></h2>
                    <div class="hw-studio-slab__tools">
                        <?php if ($count > 0) : ?>
                            <span class="hw-studio-count" data-hw-stories-count><?php echo esc_html(number_format_i18n($count)); ?></span>
                            <div class="lib-seg" role="group" aria-label="<?php esc_attr_e('View', 'default'); ?>">
                                <button type="button" class="<?php echo $view === 'shelf' ? 'on' : ''; ?>" data-hw-stories-mode="shelf" aria-pressed="<?php echo $view === 'shelf' ? 'true' : 'false'; ?>"><?php esc_html_e('Shelf', 'default'); ?></button>
                                <button type="button" class="<?php echo $view === 'list' ? 'on' : ''; ?>" data-hw-stories-mode="list" aria-pressed="<?php echo $view === 'list' ? 'true' : 'false'; ?>"><?php esc_html_e('List', 'default'); ?></button>
                            </div>
                            <label class="hw-stories-sort">
                                <span><?php esc_html_e('Status', 'default'); ?></span>
                                <select data-hw-ad-stories-status aria-label="<?php esc_attr_e('Status', 'default'); ?>">
                                    <option value="all"<?php selected($initial_status, 'all'); ?>><?php esc_html_e('All Status', 'default'); ?></option>
                                    <option value="published"<?php selected($initial_status, 'published'); ?>><?php esc_html_e('Published', 'default'); ?></option>
                                    <option value="draft"<?php selected($initial_status, 'draft'); ?>><?php esc_html_e('Draft', 'default'); ?></option>
                                    <option value="paused"<?php selected($initial_status, 'paused'); ?>><?php esc_html_e('Paused', 'default'); ?></option>
                                    <option value="completed"<?php selected($initial_status, 'completed'); ?>><?php esc_html_e('Completed', 'default'); ?></option>
                                </select>
                            </label>
                            <label class="hw-stories-sort">
                                <span><?php esc_html_e('Sort', 'default'); ?></span>
                                <select data-hw-ad-stories-sort aria-label="<?php esc_attr_e('Sort', 'default'); ?>">
                                    <option value="updated"><?php esc_html_e('Recently Updated', 'default'); ?></option>
                                    <option value="attention"><?php esc_html_e('Needs Care', 'default'); ?></option>
                                    <option value="readers"><?php esc_html_e('Most Readers', 'default'); ?></option>
                                    <option value="views"><?php esc_html_e('Most Views', 'default'); ?></option>
                                    <option value="rating"><?php esc_html_e('Highest Rating', 'default'); ?></option>
                                    <option value="momentum"><?php esc_html_e('Highest Momentum', 'default'); ?></option>
                                </select>
                            </label>
                        <?php endif; ?>
                    </div>
                </header>

                <?php if ($count === 0) : ?>
                    <p class="hw-studio-empty"><?php esc_html_e('No stories yet.', 'default'); ?></p>
                <?php else : ?>
                    <div class="hw-studio-shelf-mount" data-hw-studio-shelf>
                        <ul class="hw-studio-shelf-fallback">
                            <?php foreach ($payload['stories'] as $row) : ?>
                                <li><a href="<?php echo esc_url((string) ($row['url'] ?? '')); ?>"><?php echo esc_html((string) ($row['title'] ?? '')); ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                        <script type="application/json" class="hw-studio-shelf-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
                    </div>
                    <div class="hw-stories-list" data-hw-stories-list>
                        <?php foreach ($stories as $story) :
                            $sid = (int) ($story['id'] ?? 0);
                            $title = (string) ($story['title'] ?? '');
                            $manage = (string) ($story['manage_url'] ?? '');
                            $cover = function_exists('hw_studio_top_story_cover') ? hw_studio_top_story_cover($sid) : '';
                            $chip = hw_ad_stories_chip($story);
                            $search = strtolower($title . ' ' . implode(' ', (array) ($story['genres'] ?? [])) . ' ' . implode(' ', (array) ($story['tags'] ?? [])));
                            $rating_value = isset($story['rating']) && is_numeric($story['rating']) ? (float) $story['rating'] : 0;
                            $views_value = metadata_exists('post', $sid, 'total_views')
                                ? max(0, (int) get_post_meta($sid, 'total_views', true))
                                : null;
                            ?>
                            <article
                                class="hw-stories-row"
                                data-hw-ad-story-row
                                data-id="<?php echo esc_attr((string) $sid); ?>"
                                data-status="<?php echo esc_attr((string) ($story['status'] ?? '')); ?>"
                                data-search="<?php echo esc_attr($search); ?>"
                                data-updated="<?php echo esc_attr((string) (int) ($story['last_updated_ts'] ?? 0)); ?>"
                                data-readers="<?php echo esc_attr((string) (int) ($story['readers'] ?? 0)); ?>"
                                data-views="<?php echo esc_attr((string) (int) ($views_value ?? 0)); ?>"
                                data-rating="<?php echo esc_attr((string) $rating_value); ?>"
                                data-momentum="<?php echo esc_attr((string) (int) ($story['momentum_score'] ?? 0)); ?>"
                                data-attention="<?php echo esc_attr((string) (int) ($story['attention']['score'] ?? 0)); ?>"
                            >
                                <a class="hw-stories-thumb" href="<?php echo esc_url($manage); ?>" tabindex="-1" aria-hidden="true">
                                    <?php if ($cover !== '') : ?>
                                        <img src="<?php echo esc_url($cover); ?>" alt="" width="44" height="66" loading="lazy" />
                                    <?php else : ?>
                                        <span class="hw-stories-nocov"><?php esc_html_e('No cover', 'default'); ?></span>
                                    <?php endif; ?>
                                </a>
                                <div class="hw-stories-row__copy">
                                    <h3><a href="<?php echo esc_url($manage); ?>"><?php echo esc_html($title); ?></a></h3>
                                    <p class="hw-stories-meta"><?php echo esc_html(hw_ad_stories_meta_line($story)); ?></p>
                                </div>
                                <div class="hw-stories-metric">
                                    <b><?php echo esc_html(hw_ad_stories_metric_text($story['readers'] ?? null)); ?></b>
                                    <span><?php esc_html_e('Readers', 'default'); ?></span>
                                </div>
                                <div class="hw-stories-metric">
                                    <b><?php echo esc_html(hw_ad_stories_metric_text($views_value, true)); ?></b>
                                    <span><?php esc_html_e('Views', 'default'); ?></span>
                                </div>
                                <div class="hw-stories-metric">
                                    <b><?php echo esc_html($rating_value > 0 ? number_format_i18n($rating_value, 1) : '—'); ?></b>
                                    <span><?php esc_html_e('Rating', 'default'); ?></span>
                                </div>
                                <?php if ($chip['label'] !== '') : ?>
                                    <span class="<?php echo esc_attr($chip['class']); ?>"><?php echo esc_html($chip['label']); ?></span>
                                <?php endif; ?>
                                <a class="cbtn hw-stories-manage" href="<?php echo esc_url($manage); ?>"><?php esc_html_e('Manage', 'default'); ?></a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                    <p class="hw-studio-empty" data-hw-ad-stories-empty-filter hidden><?php esc_html_e('No stories match your filters.', 'default'); ?></p>
                <?php endif; ?>
            </section>

            <?php if ($care || is_array($ready)) : ?>
                <div class="hw-stories-split" data-hw-stories-split<?php echo ($care_visible === 0 && !$show_ready) ? ' hidden' : ''; ?>>
                    <?php if ($care) : ?>
                        <section class="lib-slab hw-studio-slab" data-hw-stories-care aria-label="<?php esc_attr_e('Need care', 'default'); ?>"<?php echo $care_visible === 0 ? ' hidden' : ''; ?>>
                            <header class="hw-studio-slab__head">
                                <h2><?php esc_html_e('Need care', 'default'); ?></h2>
                                <span class="hw-studio-count" data-hw-stories-care-count><?php echo esc_html(number_format_i18n($care_visible)); ?></span>
                            </header>
                            <div class="lib-well hw-studio-slab__well">
                                <?php foreach ($care as $item) :
                                    $story = $item['story'];
                                    $add = (string) ($story['add_chapter_url'] ?? '');
                                    ?>
                                    <div class="hw-studio-row hw-studio-draft" data-hw-stories-care-row data-status="<?php echo esc_attr((string) ($story['status'] ?? '')); ?>"<?php echo empty($item['show']) ? ' hidden' : ''; ?>>
                                        <span class="hw-studio-ico" aria-hidden="true"><?php echo hw_author_dashboard_icon('warning'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                        <div class="hw-studio-row__copy">
                                            <h3><?php echo esc_html((string) ($story['title'] ?? '')); ?></h3>
                                            <p><?php echo esc_html((string) $item['reason']); ?></p>
                                        </div>
                                        <?php if ($add !== '') : ?>
                                            <a class="cbtn" href="<?php echo esc_url($add); ?>"><?php esc_html_e('Add chapter', 'default'); ?></a>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endif; ?>
                    <?php if (is_array($ready)) :
                        $story = $ready['story'];
                        $checks = $ready['checks'];
                        $done = (int) $ready['done'];
                        $manage = (string) ($story['manage_url'] ?? '');
                        $pct = (int) round(($done / 6) * 100);
                        ?>
                        <section class="lib-slab hw-studio-slab" data-hw-stories-ready data-status="<?php echo esc_attr((string) ($story['status'] ?? 'draft')); ?>" aria-label="<?php esc_attr_e('Ready to publish', 'default'); ?>"<?php echo $show_ready ? '' : ' hidden'; ?>>
                            <header class="hw-studio-slab__head">
                                <h2><?php esc_html_e('Ready to publish', 'default'); ?></h2>
                                <?php if ($manage !== '') : ?>
                                    <a class="cbtn" href="<?php echo esc_url($manage); ?>"><?php esc_html_e('Manage →', 'default'); ?></a>
                                <?php endif; ?>
                            </header>
                            <div class="lib-well hw-studio-slab__well hw-stories-ready">
                                <h3><?php echo esc_html((string) ($story['title'] ?? '')); ?></h3>
                                <p class="hw-stories-meta">
                                    <?php
                                    echo esc_html(sprintf(
                                        /* translators: %d: checks completed out of 6 */
                                        __('Draft · %d of 6 done', 'default'),
                                        $done
                                    ));
                                    ?>
                                </p>
                                <div class="hw-studio-bar" role="progressbar" aria-valuemin="0" aria-valuemax="6" aria-valuenow="<?php echo esc_attr((string) $done); ?>" aria-label="<?php esc_attr_e('Publish checklist', 'default'); ?>">
                                    <span style="width:<?php echo esc_attr((string) $pct); ?>%"></span>
                                </div>
                                <div class="hw-stories-checks">
                                    <?php foreach ($checks as $check) : ?>
                                        <p class="hw-stories-check<?php echo !empty($check['done']) ? ' is-done' : ''; ?>">
                                            <i aria-hidden="true"></i>
                                            <span><?php echo esc_html((string) $check['label']); ?></span>
                                        </p>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </section>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
