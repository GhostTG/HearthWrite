<?php
/**
 * Hearthwrite Author Dashboard — shell title, nav counts, sidebar, and metric cards renderers.
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   RENDER
============================================================ */

if (!function_exists('hw_studio_shell_title')) {
    function hw_studio_shell_title(string $panel): string {
        $map = [
            'stories' => __('Your Stories', 'default'),
            'analytics' => __('Analytics', 'default'),
            'craft-studies' => __('Craft & Studio', 'default'),
            'writing-studio' => __('Craft & Studio', 'default'),
            'almanac' => __('Almanac', 'default'),
            'community' => __('Community Studio', 'default'),
            'art' => __('Story art', 'default'),
            'monetization' => __('Monetization', 'default'),
            'settings' => __('Studio Settings', 'default'),
        ];
        return (string) ($map[$panel] ?? '');
    }
}

if (!function_exists('hw_author_dashboard_nav_counts')) {
    /**
     * Rail badges. Only keys with a real count above zero are returned.
     *
     * @param int $user_id
     * @return array<string,int>
     */
    function hw_author_dashboard_nav_counts(int $user_id): array {
        $user_id = absint($user_id);
        $counts = [];
        if ($user_id <= 0) {
            return $counts;
        }
        $story_ids = function_exists('hw_author_dashboard_get_author_story_ids')
            ? hw_author_dashboard_get_author_story_ids($user_id)
            : [];
        if (count($story_ids) > 0) {
            $counts['stories'] = count($story_ids);
        }
        if ($story_ids && function_exists('hw_community_table')) {
            global $wpdb;
            $reports = hw_community_table('hw_community_reports');
            $topics = hw_community_table('hw_community_topics');
            $replies = hw_community_table('hw_community_replies');
            $reports_ok = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $reports)) === $reports;
            $topics_ok = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $topics)) === $topics;
            $replies_ok = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $replies)) === $replies;
            if ($reports_ok && $topics_ok && $replies_ok) {
                $ids = array_values(array_map('absint', $story_ids));
                $args = array_merge([$reports, $topics, $replies, $topics, 'open'], $ids, $ids);
                $pending = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM %i r
                     LEFT JOIN %i t ON r.target_type='topic' AND r.target_id=t.id
                     LEFT JOIN %i p ON r.target_type='reply' AND r.target_id=p.id
                     LEFT JOIN %i tp ON p.topic_id=tp.id
                     WHERE r.status=%s
                       AND (
                         (t.scope_type='story' AND t.scope_id IN (" . implode(',', array_fill(0, count($ids), '%d')) . "))
                         OR (tp.scope_type='story' AND tp.scope_id IN (" . implode(',', array_fill(0, count($ids), '%d')) . "))
                       )",
                    ...$args
                ));
                if ($pending > 0) {
                    $counts['community'] = $pending;
                }
            }
        }
        if ($story_ids && function_exists('hw_story_art_table')) {
            global $wpdb;
            $art_table = hw_story_art_table('hw_art_submissions');
            $art_ok = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $art_table)) === $art_table;
            if ($art_ok) {
                $ids = array_values(array_map('absint', $story_ids));
                $args = array_merge([$art_table], $ids, ['pending', 'pass']);
                $art_n = (int) $wpdb->get_var($wpdb->prepare(
                    'SELECT COUNT(*) FROM %i WHERE story_id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ') AND status=%s AND screen_status=%s',
                    ...$args
                ));
                if ($art_n > 0) {
                    $counts['art'] = $art_n;
                }
            }
        }
        return $counts;
    }
}

if (!function_exists('hw_author_dashboard_render_sidebar')) {
    /**
     * @param mixed $active
     * @return mixed
     */
    function hw_author_dashboard_render_sidebar($active = 'overview') {
        $items = hw_author_dashboard_nav_items();
        $counts = hw_author_dashboard_nav_counts(get_current_user_id());
        ob_start();
        ?>
        <aside id="hw-author-dash-sidebar" class="hw-author-dash__sidebar" data-hw-author-dash-sidebar>
            <nav class="hw-author-dash__nav" aria-label="<?php esc_attr_e('Writing Studio', 'default'); ?>">
                <ul>
                    <?php foreach ($items as $item) :
                        $slug = (string) ($item['slug'] ?? '');
                        $is_active = ($slug === $active) || ($slug === 'craft-studies' && $active === 'writing-studio');
                        $count = (int) ($counts[$slug] ?? 0);
                        ?>
                        <li>
                            <a
                                class="hw-author-dash__nav-link<?php echo $is_active ? ' is-active' : ''; ?>"
                                href="<?php echo esc_url(hw_author_dashboard_panel_url($slug)); ?>"
                                <?php echo $is_active ? 'aria-current="page"' : ''; ?>
                            >
                                <span class="hw-author-dash__nav-icon" aria-hidden="true"><?php echo hw_author_dashboard_icon($item['icon']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <span><?php echo esc_html($item['label']); ?></span>
                                <?php if ($count > 0) : ?>
                                    <span class="hw-author-dash__nav-count"><?php echo esc_html(number_format_i18n($count)); ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </nav>
        </aside>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_author_dashboard_render_metrics')) {
    /**
     * @param array<mixed> $metrics
     * @return mixed
     */
    function hw_author_dashboard_render_metrics(array $metrics) {
        $defs = [
            'reads' => ['label' => __('Total Reads', 'default'), 'icon' => 'eye'],
            'followers' => ['label' => __('Followers', 'default'), 'icon' => 'users'],
            'comments' => ['label' => __('Comments', 'default'), 'icon' => 'comment'],
            'revenue' => ['label' => __('Revenue', 'default'), 'icon' => 'wallet'],
        ];
        ob_start();
        ?>
        <div class="hw-author-dash__metrics" role="list">
            <?php foreach ($defs as $key => $def) :
                $card = isset($metrics[$key]) ? $metrics[$key] : [];
                $value = isset($card['value']) ? (string) $card['value'] : '—';
                $trend = isset($card['trend']) ? (string) $card['trend'] : '';
                $has_trend = !empty($card['has_trend']) && $trend !== '';
                $up = isset($card['up']) ? (bool) $card['up'] : true;
                ?>
                <article class="hw-author-dash__metric-card" role="listitem">
                    <div class="hw-author-dash__metric-icon" aria-hidden="true"><?php echo hw_author_dashboard_icon($def['icon']); // phpcs:ignore ?></div>
                    <div class="hw-author-dash__metric-body">
                        <span class="hw-author-dash__metric-label"><?php echo esc_html($def['label']); ?></span>
                        <strong class="hw-author-dash__metric-value"><?php echo esc_html($value); ?></strong>
                        <?php if ($has_trend) : ?>
                            <span class="hw-author-dash__metric-trend<?php echo $up ? ' is-up' : ' is-down'; ?>">
                                <?php echo esc_html($trend); ?>
                                <span class="hw-author-dash__metric-trend-note"><?php esc_html_e('vs previous 30 days', 'default'); ?></span>
                            </span>
                        <?php elseif (!empty($card['is_placeholder']) && $key === 'revenue') : ?>
                            <span class="hw-author-dash__metric-note"><?php esc_html_e('Monetization coming soon', 'default'); ?></span>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}
