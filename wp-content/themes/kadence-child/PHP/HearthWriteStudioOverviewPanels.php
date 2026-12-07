<?php
/**
 * Studio Overview panels: drafts, schedule, earnings, insights, activity.
 * Real rows only. Missing sources are omitted. No placeholder numbers.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_overview_editor_url')) {
    function hw_ad_overview_editor_url(int $story_id, int $chapter_id = 0): string {
        $args = ['story_id' => absint($story_id)];
        $chapter_id = absint($chapter_id);
        if ($chapter_id > 0) {
            $args['chapter_id'] = $chapter_id;
        }
        return (string) hw_author_dashboard_panel_url('manage', $args);
    }
}

if (!function_exists('hw_ad_overview_word_target')) {
    function hw_ad_overview_word_target(int $post_id): int {
        foreach (['hw_chapter_word_target', 'hw_word_target', 'hw_target_word_count'] as $key) {
            $value = get_post_meta(absint($post_id), $key, true);
            if (is_numeric($value) && (int) $value > 0) {
                return (int) $value;
            }
        }
        return 0;
    }
}

if (!function_exists('hw_ad_overview_word_count')) {
    function hw_ad_overview_word_count(int $post_id): int {
        $post_id = absint($post_id);
        if ($post_id <= 0) {
            return 0;
        }
        $type = get_post_type($post_id);
        $meta_key = $type === 'story' ? 'hw_story_word_count_cached' : 'hw_chapter_word_count';
        $cached = get_post_meta($post_id, $meta_key, true);
        if (is_numeric($cached) && (int) $cached > 0) {
            return (int) $cached;
        }
        if ($type === 'chapter' && function_exists('hw_chapter_word_count')) {
            return (int) hw_chapter_word_count($post_id);
        }
        $content = (string) get_post_field('post_content', $post_id);
        if ($content === '') {
            return 0;
        }
        return (int) str_word_count(wp_strip_all_tags($content));
    }
}

if (!function_exists('hw_ad_overview_drafts')) {
    /**
     * @param int $user_id
     * @return array{total:int,rows:list<array<string,mixed>>}
     */
    function hw_ad_overview_drafts(int $user_id): array {
        $user_id = absint($user_id);
        $items = [];
        $story_q = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'draft',
            'author' => $user_id,
            'posts_per_page' => 3,
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => false,
        ]);
        foreach ($story_q->posts as $post) {
            if (!$post instanceof WP_Post) {
                continue;
            }
            $items[] = [
                'post_id' => (int) $post->ID,
                'title' => get_the_title($post),
                'meta' => __('Story draft', 'default'),
                'url' => hw_ad_overview_editor_url($post->ID),
                'modified' => (int) get_post_modified_time('U', true, $post),
            ];
        }
        $story_total = (int) $story_q->found_posts;
        wp_reset_postdata();

        $story_ids = function_exists('hw_author_dashboard_get_author_story_ids')
            ? hw_author_dashboard_get_author_story_ids($user_id)
            : [];
        $chapter_total = 0;
        if ($story_ids) {
            $chapter_q = new WP_Query([
                'post_type' => 'chapter',
                'post_status' => 'draft',
                'posts_per_page' => 3,
                'orderby' => 'modified',
                'order' => 'DESC',
                'no_found_rows' => false,
                'meta_query' => [[
                    'key' => 'story',
                    'value' => array_map('absint', $story_ids),
                    'compare' => 'IN',
                ]],
            ]);
            $chapter_total = (int) $chapter_q->found_posts;
            foreach ($chapter_q->posts as $post) {
                if (!$post instanceof WP_Post) {
                    continue;
                }
                $story_id = absint(get_post_meta($post->ID, 'story', true));
                $num = (int) get_post_meta($post->ID, 'chapter_number', true);
                $story_title = $story_id > 0 ? get_the_title($story_id) : '';
                $meta = $num > 0
                    ? trim(sprintf(
                        /* translators: 1: chapter number, 2: story title */
                        __('Chapter %1$d · %2$s', 'default'),
                        $num,
                        $story_title
                    ), " ·")
                    : ($story_title !== '' ? $story_title : __('Draft chapter', 'default'));
                $items[] = [
                    'post_id' => (int) $post->ID,
                    'title' => get_the_title($post),
                    'meta' => $meta,
                    'url' => hw_ad_overview_editor_url($story_id, $post->ID),
                    'modified' => (int) get_post_modified_time('U', true, $post),
                ];
            }
            wp_reset_postdata();
        }

        usort($items, static function ($a, $b) {
            return (int) ($b['modified'] ?? 0) <=> (int) ($a['modified'] ?? 0);
        });
        $rows = array_slice($items, 0, 3);
        foreach ($rows as $i => $row) {
            $post_id = (int) ($row['post_id'] ?? 0);
            $rows[$i]['words'] = hw_ad_overview_word_count($post_id);
            $rows[$i]['target'] = hw_ad_overview_word_target($post_id);
            unset($rows[$i]['post_id']);
        }

        return [
            'total' => $story_total + $chapter_total,
            'rows' => $rows,
        ];
    }
}

if (!function_exists('hw_ad_overview_schedule')) {
    /**
     * @param int $user_id
     * @return array{total:int,rows:list<array<string,mixed>>}
     */
    function hw_ad_overview_schedule(int $user_id): array {
        $user_id = absint($user_id);
        $story_ids = function_exists('hw_author_dashboard_get_author_story_ids')
            ? hw_author_dashboard_get_author_story_ids($user_id)
            : [];
        if (!$story_ids) {
            return ['total' => 0, 'rows' => []];
        }
        $query = new WP_Query([
            'post_type' => 'chapter',
            'post_status' => 'future',
            'posts_per_page' => 3,
            'orderby' => 'date',
            'order' => 'ASC',
            'no_found_rows' => false,
            'meta_query' => [[
                'key' => 'story',
                'value' => array_map('absint', $story_ids),
                'compare' => 'IN',
            ]],
        ]);
        $rows = [];
        foreach ($query->posts as $post) {
            if (!$post instanceof WP_Post) {
                continue;
            }
            $story_id = absint(get_post_meta($post->ID, 'story', true));
            $num = (int) get_post_meta($post->ID, 'chapter_number', true);
            $ts = (int) get_post_time('U', false, $post);
            $title = get_the_title($post);
            $label = $num > 0
                ? sprintf(/* translators: 1: chapter number, 2: chapter title */ __('Ch %1$d · %2$s', 'default'), $num, $title)
                : $title;
            $rows[] = [
                'day' => $ts ? wp_date('j', $ts) : '',
                'month' => $ts ? wp_date('M', $ts) : '',
                'label' => $label,
                'story' => $story_id > 0 ? get_the_title($story_id) : '',
                'time' => $ts ? wp_date('g:i A', $ts) : '',
                'iso' => $ts ? wp_date('c', $ts) : '',
                'status' => $post->post_status === 'future' ? 'scheduled' : 'draft',
                'url' => hw_ad_overview_editor_url($story_id, $post->ID),
            ];
        }
        $total = (int) $query->found_posts;
        wp_reset_postdata();
        return ['total' => $total, 'rows' => $rows];
    }
}

if (!function_exists('hw_ad_overview_credit_label')) {
    /**
     * Remainder row label. Named from the ledger entry type (Refunds for
     * escrow_refund). "Other" only when the type itself is empty.
     */
    function hw_ad_overview_credit_label(string $type): string {
        $type = sanitize_key((string) $type);
        $labels = [
            'escrow_refund' => __('Refunds', 'default'),
            'tip_credit' => __('Tips', 'default'),
            'escrow_release' => __('Jobs Board', 'default'),
            'peer_receive' => __('Peer gifts', 'default'),
        ];
        if (isset($labels[$type])) {
            return $labels[$type];
        }
        $pretty = trim(ucwords(str_replace('_', ' ', $type)));
        return $pretty !== '' ? $pretty : __('Other', 'default');
    }
}

if (!function_exists('hw_ad_overview_earnings_pack')) {
    /**
     * One ledger pack per request. Null when the Embers ledger table is absent.
     *
     * @param int $user_id
     * @return array<string,mixed>|null
     */
    function hw_ad_overview_earnings_pack(int $user_id): ?array {
        static $cache = [];
        $user_id = absint($user_id);
        if (array_key_exists($user_id, $cache)) {
            return $cache[$user_id];
        }
        if ($user_id <= 0 || !function_exists('hw_embers_ledger_table') || !function_exists('hw_author_dashboard_monetization_earnings')) {
            return $cache[$user_id] = null;
        }
        global $wpdb;
        $table = hw_embers_ledger_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return $cache[$user_id] = null;
        }
        $pack = hw_author_dashboard_monetization_earnings($user_id);
        return $cache[$user_id] = is_array($pack) ? $pack : null;
    }
}

if (!function_exists('hw_ad_overview_earnings_view')) {
    /**
     * This-month rows from the pack's buckets (same credit types and streams
     * as hw_author_dashboard_monetization_earnings). Headline is the sum.
     *
     * @param int $user_id
     * @param array<string,mixed> $pack
     * @return array<string,mixed>
     */
    function hw_ad_overview_earnings_view(int $user_id, array $pack): array {
        $buckets = is_array($pack['month_buckets'] ?? null) ? $pack['month_buckets'] : [];
        $tips = (int) ($buckets['tips'] ?? 0);
        $jobs = (int) ($buckets['jobs'] ?? 0);
        $gifts = (int) ($buckets['gifts'] ?? 0);
        $rows = [
            ['label' => __('Tips', 'default'), 'amount' => $tips],
        ];
        if ($jobs > 0) {
            $rows[] = ['label' => __('Jobs Board', 'default'), 'amount' => $jobs];
        }
        if ($gifts > 0) {
            $rows[] = ['label' => __('Peer gifts', 'default'), 'amount' => $gifts];
        }
        $extra = 0;
        $remainder = is_array($buckets['remainder'] ?? null) ? $buckets['remainder'] : [];
        foreach ($remainder as $type => $amount) {
            $amount = (int) $amount;
            if ($amount <= 0) {
                continue;
            }
            $extra += $amount;
            $rows[] = [
                'label' => hw_ad_overview_credit_label((string) $type),
                'amount' => $amount,
            ];
        }
        $ready = function_exists('hw_stripe_withdrawable_embers')
            ? (int) hw_stripe_withdrawable_embers($user_id)
            : 0;
        return [
            'this_month' => $tips + $jobs + $gifts + $extra,
            'lifetime' => (int) ($pack['lifetime'] ?? 0),
            'rows' => $rows,
            'payout_ready' => $ready > 0 ? $ready : null,
        ];
    }
}

if (!function_exists('hw_ad_overview_activity_initials')) {
    /**
     * First and last initials of a person's display name. Empty when the
     * activity row has no actor (do not derive letters from the sentence).
     */
    function hw_ad_overview_activity_initials(string $name): string {
        $name = trim(wp_strip_all_tags((string) $name));
        if ($name === '') {
            return '';
        }
        $parts = preg_split('/\s+/u', $name) ?: [];
        $parts = array_values(array_filter($parts, static function ($part) {
            return $part !== '';
        }));
        if (!$parts) {
            return '';
        }
        $letter = static function ($word) {
            $char = function_exists('mb_substr') ? mb_substr((string) $word, 0, 1) : substr((string) $word, 0, 1);
            return function_exists('mb_strtoupper') ? mb_strtoupper($char) : strtoupper($char);
        };
        $first = $letter($parts[0]);
        $last = count($parts) > 1 ? $letter($parts[count($parts) - 1]) : '';
        return $first . $last;
    }
}

if (!function_exists('hw_studio_render_overview_panels')) {
    /**
     * @param int $user_id
     * @param array<string,mixed> $data
     * @param array<string,mixed>|null $earnings_pack
     */
    function hw_studio_render_overview_panels(int $user_id, array $data, ?array $earnings_pack = null): string {
        $user_id = absint($user_id);
        $stories_url = hw_author_dashboard_panel_url('stories');
        $chapters_url = hw_author_dashboard_panel_url('chapters');
        $mono_url = hw_author_dashboard_panel_url('monetization');
        $notes_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('notifications', '/notifications/')
            : home_url('/notifications/');
        $drafts = hw_ad_overview_drafts($user_id);
        $schedule = hw_ad_overview_schedule($user_id);
        $earnings = is_array($earnings_pack) ? hw_ad_overview_earnings_view($user_id, $earnings_pack) : null;
        $cards = [];
        foreach ((array) ($data['insight_cards'] ?? []) as $card) {
            if (is_array($card) && !empty($card['key'])) {
                $cards[(string) $card['key']] = $card;
            }
        }
        $activity = array_slice((array) ($data['recent_activity'] ?? []), 0, 5);
        $top = (array) ($data['top_stories'] ?? []);

        ob_start();
        ?>
        <div class="hw-studio-grid">
            <div class="hw-studio-col">
                <?php
                echo function_exists('hw_studio_render_top_stories')
                    ? hw_studio_render_top_stories($top, (string) $stories_url) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    : '';
                ?>
                <section class="lib-slab hw-studio-slab" aria-label="<?php esc_attr_e('Drafts', 'default'); ?>">
                    <header class="hw-studio-slab__head">
                        <h2><?php esc_html_e('Drafts', 'default'); ?></h2>
                        <div class="hw-studio-slab__tools">
                            <?php if ((int) $drafts['total'] > 0) : ?>
                                <span class="hw-studio-count"><?php echo esc_html(number_format_i18n((int) $drafts['total'])); ?></span>
                            <?php endif; ?>
                            <a class="cbtn" href="<?php echo esc_url($stories_url); ?>"><?php esc_html_e('My Stories', 'default'); ?> →</a>
                        </div>
                    </header>
                    <div class="lib-well hw-studio-slab__well">
                        <?php if (!$drafts['rows']) : ?>
                            <p class="hw-studio-empty"><?php esc_html_e('No drafts right now.', 'default'); ?></p>
                        <?php else : ?>
                            <?php foreach ($drafts['rows'] as $row) :
                                $words = (int) ($row['words'] ?? 0);
                                $target = (int) ($row['target'] ?? 0);
                                $word_line = '';
                                if ($words > 0 && $target > 0) {
                                    $word_line = sprintf(
                                        /* translators: 1: words written, 2: target words */
                                        __('%1$s / %2$s words', 'default'),
                                        number_format_i18n($words),
                                        number_format_i18n($target)
                                    );
                                } elseif ($words > 0) {
                                    $word_line = sprintf(
                                        /* translators: %s: word count */
                                        __('%s words', 'default'),
                                        number_format_i18n($words)
                                    );
                                }
                                ?>
                                <article class="hw-studio-row hw-studio-draft">
                                    <span class="hw-studio-ico" aria-hidden="true"><?php echo hw_author_dashboard_icon('edit'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                    <div class="hw-studio-row__copy">
                                        <h3><?php echo esc_html((string) $row['title']); ?></h3>
                                        <p>
                                            <?php echo esc_html((string) $row['meta']); ?>
                                            <?php if ($word_line !== '') : ?>
                                                <span aria-hidden="true"> · </span><?php echo esc_html($word_line); ?>
                                            <?php endif; ?>
                                        </p>
                                        <?php if ($target > 0 && $words > 0) : ?>
                                            <div class="hw-studio-bar" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo esc_attr((string) $target); ?>" aria-valuenow="<?php echo esc_attr((string) min($words, $target)); ?>">
                                                <span style="width:<?php echo esc_attr((string) min(100, (int) round(100 * $words / $target))); ?>%"></span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <a class="cbtn" href="<?php echo esc_url((string) $row['url']); ?>"><?php esc_html_e('Open', 'default'); ?></a>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="lib-slab hw-studio-slab" aria-label="<?php esc_attr_e('Schedule', 'default'); ?>">
                    <header class="hw-studio-slab__head">
                        <h2><?php esc_html_e('Schedule', 'default'); ?></h2>
                        <div class="hw-studio-slab__tools">
                            <?php if ((int) $schedule['total'] > 0) : ?>
                                <span class="hw-studio-count"><?php echo esc_html(number_format_i18n((int) $schedule['total'])); ?></span>
                            <?php endif; ?>
                            <a class="cbtn" href="<?php echo esc_url($chapters_url); ?>"><?php esc_html_e('Chapter Manager', 'default'); ?> →</a>
                        </div>
                    </header>
                    <div class="lib-well hw-studio-slab__well">
                        <?php if (!$schedule['rows']) : ?>
                            <p class="hw-studio-empty"><?php esc_html_e('Nothing scheduled.', 'default'); ?></p>
                        <?php else : ?>
                            <?php foreach ($schedule['rows'] as $row) : ?>
                                <article class="hw-studio-row hw-studio-sched">
                                    <time class="hw-studio-date" datetime="<?php echo esc_attr((string) ($row['iso'] ?? '')); ?>">
                                        <b><?php echo esc_html((string) $row['day']); ?></b>
                                        <?php echo esc_html((string) $row['month']); ?>
                                    </time>
                                    <div class="hw-studio-row__copy">
                                        <h3><a href="<?php echo esc_url((string) $row['url']); ?>"><?php echo esc_html((string) $row['label']); ?></a></h3>
                                        <p>
                                            <?php echo esc_html((string) $row['story']); ?>
                                            <?php if ((string) $row['time'] !== '') : ?>
                                                <span aria-hidden="true"> · </span><?php echo esc_html((string) $row['time']); ?>
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                    <?php if (($row['status'] ?? '') === 'scheduled') : ?>
                                        <span class="hw-studio-chip"><?php esc_html_e('Scheduled', 'default'); ?></span>
                                    <?php else : ?>
                                        <span class="hw-studio-chip is-quiet"><?php esc_html_e('Draft', 'default'); ?></span>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>
            </div>

            <div class="hw-studio-col">
                <section class="lib-slab hw-studio-slab" aria-label="<?php esc_attr_e('Earnings', 'default'); ?>">
                    <header class="hw-studio-slab__head">
                        <h2><?php esc_html_e('Earnings', 'default'); ?></h2>
                        <a class="cbtn" href="<?php echo esc_url($mono_url); ?>"><?php esc_html_e('Monetization', 'default'); ?> →</a>
                    </header>
                    <div class="lib-well hw-studio-slab__well">
                        <?php if ($earnings === null) : ?>
                            <p class="hw-studio-empty"><?php esc_html_e('No earnings yet.', 'default'); ?></p>
                        <?php else : ?>
                            <div class="hw-studio-earn__month">
                                <p class="hw-studio-earn__k"><?php esc_html_e('This month', 'default'); ?></p>
                                <p class="hw-studio-earn__n">
                                    <?php echo esc_html(number_format_i18n((int) $earnings['this_month'])); ?>
                                    <small><?php echo esc_html(function_exists('hw_embers_label') ? hw_embers_label(true) : __('Embers', 'default')); ?></small>
                                </p>
                                <?php if ($earnings['payout_ready'] !== null) : ?>
                                    <p class="hw-studio-earn__ready">
                                        <?php
                                        echo esc_html(sprintf(
                                            /* translators: %s: ember amount */
                                            __('%s payout ready', 'default'),
                                            number_format_i18n((int) $earnings['payout_ready'])
                                        ));
                                        ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                            <?php foreach ($earnings['rows'] as $row) : ?>
                                <div class="hw-studio-earn__row">
                                    <span><?php echo esc_html((string) $row['label']); ?></span>
                                    <b><?php echo esc_html(number_format_i18n((int) $row['amount'])); ?></b>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="lib-slab hw-studio-slab" aria-label="<?php esc_attr_e('Insights', 'default'); ?>">
                    <header class="hw-studio-slab__head">
                        <h2><?php esc_html_e('Insights', 'default'); ?></h2>
                    </header>
                        <?php
                        $growth = $cards['weekly_growth'] ?? null;
                        $growth_value = (is_array($growth) && !empty($growth['available']))
                            ? (string) ($growth['value'] ?? '')
                            : '';
                        $insight_tiles = array_values(array_filter([
                            [
                                'label' => __('Peak engagement', 'default'),
                                'value' => (is_array($cards['peak_engagement'] ?? null) && !empty($cards['peak_engagement']['available']))
                                    ? trim((string) $cards['peak_engagement']['value'])
                                    : '',
                            ],
                            [
                                'label' => __('Opportunity zone', 'default'),
                                'value' => (is_array($cards['opportunity_zone'] ?? null) && !empty($cards['opportunity_zone']['available']))
                                    ? trim((string) $cards['opportunity_zone']['value'])
                                    : '',
                            ],
                            [
                                'label' => __('Reader hold', 'default'),
                                'value' => (is_array($cards['retention_signal'] ?? null) && !empty($cards['retention_signal']['available']))
                                    ? trim((string) $cards['retention_signal']['value'])
                                    : '',
                            ],
                            [
                                'label' => __('New readers · 7d', 'default'),
                                'value' => trim($growth_value),
                            ],
                        ], static function ($tile) {
                            return $tile['value'] !== '';
                        }));
                        if (!$insight_tiles) :
                            ?>
                            <p class="hw-studio-empty"><?php esc_html_e('No insights yet.', 'default'); ?></p>
                            <?php
                        else :
                            ?>
                    <div class="hw-studio-ins">
                            <?php foreach ($insight_tiles as $tile) : ?>
                            <article>
                                <b><?php echo esc_html($tile['value']); ?></b>
                                <span><?php echo esc_html($tile['label']); ?></span>
                            </article>
                            <?php endforeach; ?>
                    </div>
                            <?php
                        endif;
                        ?>
                </section>

                <section class="lib-slab hw-studio-slab" aria-label="<?php esc_attr_e('Recent activity', 'default'); ?>">
                    <header class="hw-studio-slab__head">
                        <h2><?php esc_html_e('Recent activity', 'default'); ?></h2>
                        <a class="cbtn" href="<?php echo esc_url($notes_url); ?>"><?php esc_html_e('Notifications', 'default'); ?> →</a>
                    </header>
                    <div class="lib-well hw-studio-slab__well">
                        <?php if (!$activity) : ?>
                            <p class="hw-studio-empty"><?php esc_html_e('No recent activity.', 'default'); ?></p>
                        <?php else : ?>
                            <?php foreach ($activity as $item) :
                                if (!is_array($item)) {
                                    continue;
                                }
                                $text = (string) ($item['text'] ?? '');
                                if ($text === '') {
                                    continue;
                                }
                                $initials = hw_ad_overview_activity_initials((string) ($item['actor'] ?? ''));
                                $href = (string) ($item['url'] ?? '');
                                ?>
                                <article class="hw-studio-row hw-studio-act">
                                    <?php if ($initials !== '') : ?>
                                        <span class="hw-studio-ini" aria-hidden="true"><?php echo esc_html($initials); ?></span>
                                    <?php endif; ?>
                                    <div class="hw-studio-row__copy">
                                        <p class="hw-studio-act__line">
                                            <?php if ($href !== '') : ?>
                                                <a href="<?php echo esc_url($href); ?>"><?php echo esc_html($text); ?></a>
                                            <?php else : ?>
                                                <?php echo esc_html($text); ?>
                                            <?php endif; ?>
                                        </p>
                                        <?php if (!empty($item['time'])) : ?>
                                            <p><?php echo esc_html((string) $item['time']); ?></p>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
