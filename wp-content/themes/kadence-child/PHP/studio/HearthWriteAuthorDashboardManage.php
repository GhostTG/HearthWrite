<?php
/**
 * Story Manage hub — cozy studio surface for a single story.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_manage_story_id')) {
    function hw_ad_manage_story_id($user_id) {
        $user_id = absint($user_id);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only story selection query param; ownership checked below.
        $story_id = isset($_GET['story_id']) ? absint($_GET['story_id']) : 0;
        if ($story_id <= 0) {
            return 0;
        }
        $story = get_post($story_id);
        if (!$story || $story->post_type !== 'story') {
            return 0;
        }
        if ((int) $story->post_author !== $user_id && !current_user_can('edit_post', $story_id)) {
            return 0;
        }
        return $story_id;
    }
}

if (!function_exists('hw_ad_manage_status_label')) {
    function hw_ad_manage_status_label($status) {
        $status = sanitize_key((string) $status);
        $map = [
            'publish' => __('Live', 'default'),
            'draft' => __('Draft', 'default'),
            'pending' => __('Pending', 'default'),
            'private' => __('Private', 'default'),
            'future' => __('Scheduled', 'default'),
        ];
        return $map[$status] ?? ucfirst($status);
    }
}

if (!function_exists('hw_ad_manage_launch_checklist')) {
    function hw_ad_manage_launch_checklist($story_id) {
        $story_id = (int) $story_id;
        if ($story_id <= 0) {
            return [];
        }
        $cover = function_exists('hw_ad_resolve_story_cover') ? hw_ad_resolve_story_cover($story_id) : [];
        $has_cover = !empty($cover['url']);
        $excerpt = has_excerpt($story_id) ? get_the_excerpt($story_id) : wp_trim_words(wp_strip_all_tags((string) get_post_field('post_content', $story_id)), 48);
        $has_synopsis = trim((string) $excerpt) !== '';
        $chapters = function_exists('hw_author_dashboard_story_chapter_count') ? (int) hw_author_dashboard_story_chapter_count($story_id) : 0;
        $has_chapter = $chapters >= 1;
        $support = function_exists('hw_story_support_url') ? hw_story_support_url($story_id) : '';
        $gate = function_exists('hw_publish_gate_story') ? hw_publish_gate_story($story_id) : null;
        $trust_ok = is_array($gate) && empty($gate['blockers']);
        $chapters_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('chapters', ['story_id' => $story_id])
            : add_query_arg(['hw_dashboard' => 'chapters', 'story_id' => $story_id], home_url('/studio/'));
        $details_url = function_exists('hw_author_dashboard_create_story_url')
            ? hw_author_dashboard_create_story_url(['hw_cs_flow' => 'fresh', 'hw_cs_step' => 'identity', 'story_id' => $story_id])
            : '';
        $guide = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('guidebook', '/guidebook/') : home_url('/guidebook/');
        return [
            ['label' => __('Cover art uploaded', 'default'), 'done' => $has_cover, 'url' => $details_url],
            ['label' => __('Synopsis written', 'default'), 'done' => $has_synopsis, 'url' => $details_url],
            ['label' => __('At least one chapter published', 'default'), 'done' => $has_chapter, 'url' => $chapters_url],
            ['label' => __('Trust / import gates clear', 'default'), 'done' => $trust_ok, 'url' => $guide],
            ['label' => __('Support link (optional)', 'default'), 'done' => $support !== '', 'url' => ''],
        ];
    }
}

if (!function_exists('hw_author_dashboard_render_manage')) {
    function hw_author_dashboard_render_manage($user_id) {
        $user_id = absint($user_id);
        $story_id = hw_ad_manage_story_id($user_id);
        $stories_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('stories')
            : home_url('/studio/?hw_dashboard=stories');

        $atm = trailingslashit(get_stylesheet_directory_uri()) . 'assets/design-kit-v2/atmosphere-ember-firelight.webp';

        if ($story_id > 0 && function_exists('hw_story_manager_react_enabled') && hw_story_manager_react_enabled() && function_exists('hw_story_manager_render_root')) {
            return hw_story_manager_render_root($user_id, $story_id);
        }

        ob_start();
        if ($story_id <= 0) {
            ?>
            <section class="hw-ad-manage hw-ad-manage--empty" style="--hw-manage-atm:url('<?php echo esc_url($atm); ?>')">
                <div class="hw-ad-manage__empty-card">
                    <p class="hw-ad-manage__kicker"><?php esc_html_e('Studio', 'default'); ?></p>
                    <h1><?php esc_html_e('Manage Story', 'default'); ?></h1>
                    <p class="hw-ad-manage__lede"><?php esc_html_e('Open a story from your library to tend chapters, community, and discovery details from one calm hub.', 'default'); ?></p>
                    <a class="hw-ad-manage__cta" href="<?php echo esc_url($stories_url); ?>"><?php esc_html_e('Go to Stories', 'default'); ?></a>
                </div>
            </section>
            <?php
            return (string) ob_get_clean();
        }

        $title = get_the_title($story_id);
        $status = get_post_status($story_id);
        $permalink = get_permalink($story_id);
        $cover = function_exists('hw_ad_resolve_story_cover') ? hw_ad_resolve_story_cover($story_id) : [];
        $cover_url = (string) ($cover['url'] ?? '');
        $chapter_count = function_exists('hw_author_dashboard_story_chapter_count')
            ? (int) hw_author_dashboard_story_chapter_count($story_id)
            : 0;
        $readers = (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true);
        $follows = (int) get_post_meta($story_id, 'follow_count', true);
        $rating = (float) get_post_meta($story_id, 'hw_weighted_rating_overall', true);
        if ($rating <= 0) {
            $rating = (float) get_post_meta($story_id, 'rating_weighted', true);
        }
        $excerpt = has_excerpt($story_id)
            ? get_the_excerpt($story_id)
            : wp_trim_words(wp_strip_all_tags((string) get_post_field('post_content', $story_id)), 48);

        $genres = [];
        $genre_source = function_exists('hw_explore_get_genre_source') ? hw_explore_get_genre_source() : ['taxonomy' => 'genre'];
        $genre_tax = (string) ($genre_source['taxonomy'] ?? 'genre');
        if ($genre_tax !== '' && taxonomy_exists($genre_tax)) {
            $terms = get_the_terms($story_id, $genre_tax);
            if (!is_wp_error($terms) && $terms) {
                foreach ($terms as $term) {
                    if ($term instanceof WP_Term) {
                        $genres[] = (string) $term->name;
                    }
                }
            }
        }

        $story_status_label = '';
        if (taxonomy_exists('story_status')) {
            $st = get_the_terms($story_id, 'story_status');
            if (!is_wp_error($st) && !empty($st[0]) && $st[0] instanceof WP_Term) {
                $story_status_label = (string) $st[0]->name;
            }
        }

        $chapters_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('chapters', ['story_id' => $story_id])
            : add_query_arg(['hw_dashboard' => 'chapters', 'story_id' => $story_id], home_url('/studio/'));
        $analytics_url = function_exists('hw_ad_analytics_panel_url')
            ? hw_ad_analytics_panel_url(['hw_story' => $story_id])
            : hw_author_dashboard_panel_url('analytics', ['hw_story' => $story_id]);
        $community_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('community', ['story_id' => $story_id])
            : add_query_arg(['hw_dashboard' => 'community', 'story_id' => $story_id], home_url('/studio/'));
        $details_url = function_exists('hw_author_dashboard_create_story_url')
            ? hw_author_dashboard_create_story_url([
                'hw_cs_flow' => 'fresh',
                'hw_cs_step' => 'identity',
                'story_id' => $story_id,
            ])
            : '';
        $wp_edit = get_edit_post_link($story_id, 'raw');
        $health = function_exists('hw_publish_gate_story') ? hw_publish_gate_story($story_id) : null;
        $attention = function_exists('hw_ad_story_card_attention') ? hw_ad_story_card_attention($story_id) : null;
        $care_reasons = (is_array($attention) && !empty($attention['reasons']) && is_array($attention['reasons']))
            ? array_values(array_filter(array_map('strval', $attention['reasons'])))
            : [];
        $health_ok = is_array($health)
            && empty($health['blockers'])
            && empty($health['warnings'])
            && $care_reasons === [];
        $modified = get_the_modified_date('', $story_id) ?: '—';
        ?>
        <section
            class="hw-ad-manage"
            data-hw-ad-manage
            data-story-id="<?php echo esc_attr((string) $story_id); ?>"
            style="--hw-manage-atm:url('<?php echo esc_url($atm); ?>')"
        >
            <header class="hw-ad-manage__head">
                <nav class="hw-ad-manage__crumbs" aria-label="<?php esc_attr_e('Breadcrumb', 'default'); ?>">
                    <a href="<?php echo esc_url($stories_url); ?>"><?php esc_html_e('Stories', 'default'); ?></a>
                    <span aria-hidden="true">/</span>
                    <span><?php esc_html_e('Manage', 'default'); ?></span>
                </nav>
                <p class="hw-ad-manage__kicker"><?php esc_html_e('Story studio', 'default'); ?></p>
                <h1><?php echo esc_html($title); ?></h1>
                <p class="hw-ad-manage__lede"><?php esc_html_e('One calm place for chapters, readers, community, and publishing health.', 'default'); ?></p>
            </header>

            <?php
            $launch_items = function_exists('hw_ad_manage_launch_checklist') ? hw_ad_manage_launch_checklist($story_id) : [];
            if ($launch_items) :
                $done = count(array_filter($launch_items, static function ($i) { return !empty($i['done']); }));
                $total = count($launch_items);
                ?>
            <section class="hw-ad-manage__launch" aria-labelledby="hw-ad-manage-launch-title">
                <div class="hw-ad-manage__section-head">
                    <h2 id="hw-ad-manage-launch-title"><?php esc_html_e('Launch checklist', 'default'); ?></h2>
                    <p><?php echo esc_html(sprintf(__('%1$d of %2$d complete', 'default'), $done, $total)); ?></p>
                </div>
                <ul class="hw-ad-manage__launch-list">
                    <?php foreach ($launch_items as $item) : ?>
                        <li class="<?php echo !empty($item['done']) ? 'is-done' : 'is-pending'; ?>">
                            <span class="hw-ad-manage__launch-mark" aria-hidden="true"><?php echo !empty($item['done']) ? '✓' : '○'; ?></span>
                            <span><?php echo esc_html((string) $item['label']); ?></span>
                            <?php if (empty($item['done']) && !empty($item['url'])) : ?>
                                <a href="<?php echo esc_url((string) $item['url']); ?>"><?php esc_html_e('Fix', 'default'); ?></a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if (function_exists('hw_story_health_composite')) :
                    $health = hw_story_health_composite($story_id); ?>
                    <p class="hw-ad-manage__health-score hw-ad-manage__health-score--<?php echo esc_attr((string) $health['level']); ?>">
                        <?php esc_html_e('Story health', 'default'); ?>:
                        <strong><?php echo esc_html((string) $health['label']); ?></strong>
                        (<?php echo esc_html(number_format_i18n((float) $health['score'], 0)); ?>/100)
                    </p>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <div class="hw-ad-manage__hero">
                <div class="hw-ad-manage__cover">
                    <?php if ($cover_url !== '') : ?>
                        <img src="<?php echo esc_url($cover_url); ?>" alt="" loading="lazy" width="168" height="252" />
                    <?php else : ?>
                        <span class="hw-ad-manage__cover-ph" aria-hidden="true">
                            <?php echo function_exists('hw_author_dashboard_icon') ? hw_author_dashboard_icon('book') : ''; // phpcs:ignore ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="hw-ad-manage__hero-body">
                    <div class="hw-ad-manage__status-row">
                        <span class="hw-ad-manage__status hw-ad-manage__status--<?php echo esc_attr(sanitize_key((string) $status)); ?>">
                            <?php echo esc_html(hw_ad_manage_status_label($status)); ?>
                        </span>
                        <?php if ($story_status_label !== '') : ?>
                            <span class="hw-ad-manage__chip"><?php echo esc_html($story_status_label); ?></span>
                        <?php endif; ?>
                        <?php if ($genres) : ?>
                            <span class="hw-ad-manage__genres"><?php echo esc_html(implode(' · ', array_slice($genres, 0, 3))); ?></span>
                        <?php endif; ?>
                        <?php if ($permalink) : ?>
                            <a class="hw-ad-manage__view" href="<?php echo esc_url($permalink); ?>" target="_blank" rel="noopener"><?php esc_html_e('View public page', 'default'); ?></a>
                        <?php endif; ?>
                    </div>
                    <p class="hw-ad-manage__excerpt"><?php echo esc_html($excerpt !== '' ? $excerpt : __('No synopsis yet — add one when you edit story details.', 'default')); ?></p>
                    <dl class="hw-ad-manage__stats" aria-label="<?php esc_attr_e('Story snapshot', 'default'); ?>">
                        <div>
                            <dt><?php esc_html_e('Chapters', 'default'); ?></dt>
                            <dd><?php echo esc_html(number_format_i18n($chapter_count)); ?></dd>
                        </div>
                        <div>
                            <dt><?php esc_html_e('Readers', 'default'); ?></dt>
                            <dd><?php echo esc_html($readers > 0 ? number_format_i18n($readers) : '—'); ?></dd>
                        </div>
                        <div>
                            <dt><?php esc_html_e('Follows', 'default'); ?></dt>
                            <dd><?php echo esc_html($follows > 0 ? number_format_i18n($follows) : '—'); ?></dd>
                        </div>
                        <div>
                            <dt><?php esc_html_e('Rating', 'default'); ?></dt>
                            <dd><?php echo esc_html($rating > 0 ? number_format_i18n($rating, 1) : '—'); ?></dd>
                        </div>
                    </dl>
                </div>
            </div>

            <section class="hw-ad-manage__destinations" aria-labelledby="hw-ad-manage-dest-title">
                <div class="hw-ad-manage__section-head">
                    <h2 id="hw-ad-manage-dest-title"><?php esc_html_e('Where to next', 'default'); ?></h2>
                    <p><?php esc_html_e('Jump into the work this story needs most.', 'default'); ?></p>
                </div>
                <nav class="hw-ad-manage__actions" aria-label="<?php esc_attr_e('Story management', 'default'); ?>">
                    <a class="hw-ad-manage__action hw-ad-manage__action--primary" href="<?php echo esc_url($chapters_url); ?>">
                        <span class="hw-ad-manage__action-icon" aria-hidden="true"><?php echo function_exists('hw_author_dashboard_icon') ? hw_author_dashboard_icon('quill') : ''; // phpcs:ignore ?></span>
                        <strong><?php esc_html_e('Chapters', 'default'); ?></strong>
                        <span><?php esc_html_e('Write, schedule, reorder, and import', 'default'); ?></span>
                        <em class="hw-ad-manage__action-go" aria-hidden="true">→</em>
                    </a>
                    <a class="hw-ad-manage__action" href="<?php echo esc_url($analytics_url); ?>">
                        <span class="hw-ad-manage__action-icon" aria-hidden="true"><?php echo function_exists('hw_author_dashboard_icon') ? hw_author_dashboard_icon('chart') : ''; // phpcs:ignore ?></span>
                        <strong><?php esc_html_e('Analytics', 'default'); ?></strong>
                        <span><?php esc_html_e('Pulse, readers, and chapter performance', 'default'); ?></span>
                        <em class="hw-ad-manage__action-go" aria-hidden="true">→</em>
                    </a>
                    <a class="hw-ad-manage__action" href="<?php echo esc_url(
                        function_exists('hw_ad_analytics_panel_url')
                            ? hw_ad_analytics_panel_url(['hw_story' => $story_id, 'hw_analytics_tab' => 'chapters'])
                            : hw_author_dashboard_panel_url('analytics', ['hw_story' => $story_id, 'hw_analytics_tab' => 'chapters'])
                    ); ?>">
                        <span class="hw-ad-manage__action-icon" aria-hidden="true"><?php echo function_exists('hw_author_dashboard_icon') ? hw_author_dashboard_icon('layers') : ''; // phpcs:ignore ?></span>
                        <strong><?php esc_html_e('Chapter performance', 'default'); ?></strong>
                        <span><?php esc_html_e('Opens, drop-off, and continue rates by chapter', 'default'); ?></span>
                        <em class="hw-ad-manage__action-go" aria-hidden="true">→</em>
                    </a>
                    <a class="hw-ad-manage__action" href="<?php echo esc_url($community_url); ?>">
                        <span class="hw-ad-manage__action-icon" aria-hidden="true"><?php echo function_exists('hw_author_dashboard_icon') ? hw_author_dashboard_icon('users') : ''; // phpcs:ignore ?></span>
                        <strong><?php esc_html_e('Community', 'default'); ?></strong>
                        <span><?php esc_html_e('Communities rooms, story discussion boards, and reports', 'default'); ?></span>
                        <em class="hw-ad-manage__action-go" aria-hidden="true">→</em>
                    </a>
                    <?php if ($details_url !== '') : ?>
                        <a class="hw-ad-manage__action" href="<?php echo esc_url($details_url); ?>">
                            <span class="hw-ad-manage__action-icon" aria-hidden="true"><?php echo function_exists('hw_author_dashboard_icon') ? hw_author_dashboard_icon('gear') : ''; // phpcs:ignore ?></span>
                            <strong><?php esc_html_e('Details & cover', 'default'); ?></strong>
                            <span><?php esc_html_e('Identity, genres, synopsis, and cover art', 'default'); ?></span>
                            <em class="hw-ad-manage__action-go" aria-hidden="true">→</em>
                        </a>
                    <?php elseif ($wp_edit) : ?>
                        <a class="hw-ad-manage__action" href="<?php echo esc_url($wp_edit); ?>">
                            <span class="hw-ad-manage__action-icon" aria-hidden="true"><?php echo function_exists('hw_author_dashboard_icon') ? hw_author_dashboard_icon('gear') : ''; // phpcs:ignore ?></span>
                            <strong><?php esc_html_e('Details & cover', 'default'); ?></strong>
                            <span><?php esc_html_e('Genres, synopsis, and WordPress fields', 'default'); ?></span>
                            <em class="hw-ad-manage__action-go" aria-hidden="true">→</em>
                        </a>
                    <?php endif; ?>
                </nav>
            </section>

            <div class="hw-ad-manage__lower">
                <?php
                if (function_exists('hw_story_trust_ownership_banner') && function_exists('hw_story_is_import') && hw_story_is_import($story_id)) {
                    echo hw_story_trust_ownership_banner($story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                }
                ?>
                <?php if (is_array($health) || $care_reasons !== []) : ?>
                    <div class="hw-ad-manage__health<?php echo $health_ok ? ' is-ready' : ' is-attention'; ?>" role="status">
                        <div class="hw-ad-manage__section-head">
                            <h2><?php esc_html_e('Publishing health', 'default'); ?></h2>
                            <?php if ($health_ok) : ?>
                                <p><?php esc_html_e('Ready to promote — cover, synopsis, and chapters look solid.', 'default'); ?></p>
                            <?php else : ?>
                                <p><?php esc_html_e('A few items still need care before this story shines.', 'default'); ?></p>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($health['blockers'])) : ?>
                            <ul class="hw-ad-manage__health-list hw-ad-manage__health-list--blockers">
                                <?php foreach ($health['blockers'] as $b) : ?><li><?php echo esc_html((string) $b); ?></li><?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <?php if ($care_reasons !== []) : ?>
                            <ul class="hw-ad-manage__health-list hw-ad-manage__health-list--care">
                                <?php foreach ($care_reasons as $reason) : ?><li><?php echo esc_html($reason); ?></li><?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <?php if (!empty($health['warnings'])) : ?>
                            <ul class="hw-ad-manage__health-list hw-ad-manage__health-list--warnings">
                                <?php foreach ($health['warnings'] as $w) : ?><li><?php echo esc_html((string) $w); ?></li><?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="hw-ad-manage__side">
                    <?php
                    if (function_exists('hw_author_dashboard_support_field_html')) {
                        echo '<div class="hw-ad-manage__support">';
                        echo hw_author_dashboard_support_field_html($story_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        echo '</div>';
                    }
                    ?>
                    <div class="hw-ad-manage__settings">
                        <div class="hw-ad-manage__section-head">
                            <h2><?php esc_html_e('Story notes', 'default'); ?></h2>
                            <p><?php esc_html_e('Quiet facts while you work.', 'default'); ?></p>
                        </div>
                        <dl class="hw-ad-manage__meta-grid">
                            <div>
                                <dt><?php esc_html_e('Last updated', 'default'); ?></dt>
                                <dd><?php echo esc_html($modified); ?></dd>
                            </div>
                            <div>
                                <dt><?php esc_html_e('Story ID', 'default'); ?></dt>
                                <dd><?php echo esc_html((string) $story_id); ?></dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
