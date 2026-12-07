<?php
/**
 * Studio Monetization workspace — overview, earnings, payouts, tips, campaigns.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_author_dashboard_monetization_fee_rows')) {
    /**
     * @return array<int,array{label:string,bps:int,note:string}>
     */
    function hw_author_dashboard_monetization_fee_rows() {
        return [
            [
                'label' => __('Tips / donations', 'default'),
                'bps' => function_exists('hw_monetization_fee_bps_tips') ? hw_monetization_fee_bps_tips() : 2000,
                'note' => __('Creator keeps the rest as Embers.', 'default'),
            ],
            [
                'label' => __('Ad marketplace', 'default'),
                'bps' => function_exists('hw_monetization_fee_bps_ads') ? hw_monetization_fee_bps_ads() : 3000,
                'note' => __('On delivered campaign spend.', 'default'),
            ],
            [
                'label' => __('Featured placement', 'default'),
                'bps' => function_exists('hw_monetization_fee_bps_featured') ? hw_monetization_fee_bps_featured() : 3000,
                'note' => __('Homepage featured inventory.', 'default'),
            ],
            [
                'label' => __('Jobs Board payout', 'default'),
                'bps' => function_exists('hw_monetization_fee_bps_jobs') ? hw_monetization_fee_bps_jobs() : 1500,
                'note' => __('Taken at escrow release.', 'default'),
            ],
            [
                'label' => __('Creator cash-out', 'default'),
                'bps' => function_exists('hw_monetization_fee_bps_payout') ? hw_monetization_fee_bps_payout() : 500,
                'note' => __('Covers Stripe Connect / transfer costs.', 'default'),
            ],
            [
                'label' => __('Peer Ember gifts', 'default'),
                'bps' => function_exists('hw_monetization_fee_bps_peer_embers') ? hw_monetization_fee_bps_peer_embers() : 500,
                'note' => __('Wallet member-to-member Embers.', 'default'),
            ],
        ];
    }
}

if (!function_exists('hw_author_dashboard_monetization_stream_label')) {
    /**
     * @param string $stream
     */
    function hw_author_dashboard_monetization_stream_label($stream) {
        $map = [
            'tips' => __('Tips', 'default'),
            'jobs' => __('Jobs Board', 'default'),
            'gifts' => __('Peer gifts', 'default'),
            'ads' => __('Campaign refunds', 'default'),
            'payouts' => __('Cash-outs', 'default'),
            'other' => __('Other', 'default'),
        ];
        $stream = sanitize_key($stream);
        return $map[$stream] ?? $map['other'];
    }
}

if (!function_exists('hw_author_dashboard_monetization_classify_entry')) {
    /**
     * @param string               $entry_type
     * @param array<string,mixed>  $meta
     */
    function hw_author_dashboard_monetization_classify_entry($entry_type, array $meta) {
        $type = sanitize_key($entry_type);
        $stream = sanitize_key((string) ($meta['stream'] ?? $meta['reason'] ?? ''));
        if ($type === 'tip_credit' || $stream === 'tips') {
            return 'tips';
        }
        if ($type === 'escrow_release' || $stream === 'jobs' || $stream === 'callings') {
            return 'jobs';
        }
        if ($type === 'peer_receive') {
            return 'gifts';
        }
        if ($type === 'escrow_refund' && ($stream === 'ads' || ($meta['reason'] ?? '') === 'campaign_cancel')) {
            return 'ads';
        }
        if ($type === 'payout') {
            return 'payouts';
        }
        return 'other';
    }
}

if (!function_exists('hw_author_dashboard_monetization_ledger_rows')) {
    /**
     * Recent hard-Ember ledger rows for Studio (single-user, capped).
     *
     * @param int $user_id
     * @param int $limit
     * @return array<int,array<string,mixed>>
     */
    function hw_author_dashboard_monetization_ledger_rows($user_id, $limit = 400) {
        global $wpdb;
        $user_id = absint($user_id);
        if ($user_id <= 0 || !function_exists('hw_embers_ledger_table')) {
            return [];
        }
        $tbl = hw_embers_ledger_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return [];
        }
        $limit = max(50, min(800, (int) $limit));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT entry_type, amount_cents, meta_json, created_at
             FROM %i
             WHERE account_id = %d
               AND account_type = %s
             ORDER BY id DESC
             LIMIT %d",
            $tbl,
            $user_id,
            defined('HW_EMBERS_ACCOUNT') ? HW_EMBERS_ACCOUNT : 'embers',
            $limit
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_author_dashboard_monetization_earnings')) {
    /**
     * @param int $user_id
     * @return array<string,mixed>
     */
    function hw_author_dashboard_monetization_earnings($user_id) {
        $credit_types = ['tip_credit', 'escrow_release', 'peer_receive', 'escrow_refund'];
        $by_stream = ['tips' => 0, 'jobs' => 0, 'gifts' => 0, 'ads' => 0, 'other' => 0];
        $payout_total = 0;
        $payout_rows = [];
        $tip_rows = [];
        $month_in = [];
        $month_out = [];
        $month_tips = 0;
        $month_jobs = 0;
        $month_gifts = 0;
        $month_rest = [];
        $start = new DateTimeImmutable('first day of this month', wp_timezone());
        for ($i = 11; $i >= 0; $i--) {
            $key = $start->modify('-' . $i . ' months')->format('Y-m');
            $month_in[$key] = 0;
            $month_out[$key] = 0;
        }
        $this_month_key = $start->format('Y-m');
        $this_month = 0;
        $lifetime = 0;

        foreach (hw_author_dashboard_monetization_ledger_rows($user_id) as $row) {
            $type = sanitize_key((string) ($row['entry_type'] ?? ''));
            $amount = (int) ($row['amount_cents'] ?? 0);
            $meta = json_decode((string) ($row['meta_json'] ?? ''), true);
            $meta = is_array($meta) ? $meta : [];
            $created = (string) ($row['created_at'] ?? '');
            $month = $created !== '' ? gmdate('Y-m', strtotime($created)) : '';
            $stream = hw_author_dashboard_monetization_classify_entry($type, $meta);

            if (in_array($type, $credit_types, true) && $amount > 0) {
                if ($stream === 'ads') {
                    // Refunds are not earnings.
                } else {
                    $lifetime += $amount;
                    if (isset($by_stream[$stream])) {
                        $by_stream[$stream] += $amount;
                    } else {
                        $by_stream['other'] += $amount;
                    }
                    if (isset($month_in[$month])) {
                        $month_in[$month] += $amount;
                    }
                    if ($month === $this_month_key) {
                        $this_month += $amount;
                        if ($stream === 'tips') {
                            $month_tips += $amount;
                        } elseif ($stream === 'jobs') {
                            $month_jobs += $amount;
                        } elseif ($stream === 'gifts') {
                            $month_gifts += $amount;
                        } else {
                            $month_rest[$type] = (int) ($month_rest[$type] ?? 0) + $amount;
                        }
                    }
                }
                if ($stream === 'tips' && count($tip_rows) < 12) {
                    $tip_rows[] = ['amount' => $amount, 'created_at' => $created];
                }
            }

            if ($type === 'payout' && $amount > 0) {
                $payout_total += $amount;
                if (isset($month_out[$month])) {
                    $month_out[$month] += $amount;
                }
                if (count($payout_rows) < 12) {
                    $payout_rows[] = ['amount' => $amount, 'created_at' => $created];
                }
            }

            if ($type === 'spend' && ($meta['reason'] ?? $meta['stream'] ?? '') && isset($month_out[$month])) {
                $reason = sanitize_key((string) ($meta['reason'] ?? ''));
                if (in_array($reason, ['ad_campaign', 'ad_community'], true) || ($meta['stream'] ?? '') === 'ads') {
                    $month_out[$month] += $amount;
                }
            }
        }

        $months = [];
        foreach ($month_in as $key => $in) {
            $dt = DateTimeImmutable::createFromFormat('Y-m', $key);
            $months[] = ['key' => $key, 'label' => $dt ? $dt->format('M') : $key, 'earned' => (int) $in, 'out' => (int) ($month_out[$key] ?? 0)];
        }

        return [
            'lifetime' => $lifetime,
            'this_month' => $this_month,
            'month_buckets' => ['tips' => $month_tips, 'jobs' => $month_jobs, 'gifts' => $month_gifts, 'remainder' => $month_rest],
            'by_stream' => $by_stream,
            'payout_total' => $payout_total,
            'payouts' => $payout_rows,
            'tips' => $tip_rows,
            'months' => $months,
        ];
    }
}

if (!function_exists('hw_author_dashboard_monetization_published_stories')) {
    /**
     * @param int $user_id
     * @return array<int,array{id:int,title:string}>
     */
    function hw_author_dashboard_monetization_published_stories($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return [];
        }
        $ids = get_posts([
            'post_type' => 'story',
            'author' => $user_id,
            'post_status' => 'publish',
            'posts_per_page' => 80,
            'fields' => 'ids',
            'no_found_rows' => true,
            'suppress_filters' => true,
        ]);
        $out = [];
        foreach ((array) $ids as $id) {
            $id = absint($id);
            $out[] = [
                'id' => $id,
                'title' => get_the_title($id),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_author_dashboard_render_monetization')) {
    function hw_author_dashboard_render_monetization($user_id = 0) {
        $user_id = absint($user_id) ?: get_current_user_id();
        $embers = function_exists('hw_embers_balance') ? (int) hw_embers_balance($user_id) : 0;
        $wisps = function_exists('hw_wisps_balance') ? (int) hw_wisps_balance($user_id) : 0;
        $withdrawable = function_exists('hw_stripe_withdrawable_embers')
            ? (int) hw_stripe_withdrawable_embers($user_id)
            : $embers;
        $payout_min = function_exists('hw_stripe_payout_min_embers')
            ? hw_stripe_payout_min_embers($user_id)
            : 2500;
        $payout_bps = function_exists('hw_monetization_fee_bps_payout')
            ? (int) hw_monetization_fee_bps_payout()
            : 500;
        $payout_pct = round($payout_bps / 100, 1);
        $tip_bps = function_exists('hw_monetization_fee_bps_tips') ? (int) hw_monetization_fee_bps_tips() : 2000;
        $tip_keep = 100 - ($tip_bps / 100);
        $stripe_live = function_exists('hw_monetization_stripe_configured') && hw_monetization_stripe_configured();
        $connect = function_exists('hw_stripe_connect_status_summary')
            ? hw_stripe_connect_status_summary($user_id)
            : ['onboarded' => false, 'message' => __('Connect Stripe to withdraw earnings.', 'default'), 'account_id' => ''];
        $has_author_premium = function_exists('hw_user_has_author_premium') && hw_user_has_author_premium($user_id);
        $paid_chapters = function_exists('hw_paid_chapters_enabled') && hw_paid_chapters_enabled();
        $wallet_url = home_url('/wallet/');
        $premium_url = home_url('/premium/');
        $support_stories = 0;
        $story_count = 0;
        if (function_exists('hw_account_author_story_ids')) {
            $ids = hw_account_author_story_ids($user_id);
            $story_count = count($ids);
            foreach ($ids as $sid) {
                if (function_exists('hw_story_support_url') && hw_story_support_url($sid) !== '') {
                    $support_stories++;
                }
            }
        }
        $earnings = hw_author_dashboard_monetization_earnings($user_id);
        $fee_rows = hw_author_dashboard_monetization_fee_rows();
        $stories = hw_author_dashboard_monetization_published_stories($user_id);
        $campaigns = function_exists('hw_ad_campaign_list_for_user')
            ? hw_ad_campaign_list_for_user($user_id)
            : [];
        $placements = function_exists('hw_ad_campaign_placements') ? hw_ad_campaign_placements() : [];
        $community_pools = [];
        if (function_exists('hw_ad_campaign_community_pool')) {
            foreach ($stories as $story) {
                $pool = hw_ad_campaign_community_pool((int) $story['id']);
                if ((int) $pool['budget_embers'] > 0) {
                    $community_pools[] = array_merge($pool, ['title' => $story['title']]);
                }
            }
        }
        $tab = isset($_GET['hw_mono_tab']) ? sanitize_key(wp_unslash((string) $_GET['hw_mono_tab'])) : 'overview';
        $valid_tabs = ['overview', 'earnings', 'payouts', 'tips', 'paid', 'promotions'];
        if (!in_array($tab, $valid_tabs, true)) {
            $tab = 'overview';
        }
        $chart_max = 1;
        foreach ($earnings['months'] as $m) {
            $chart_max = max($chart_max, (int) $m['earned'], (int) $m['out']);
        }
        $studio_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('monetization')
            : home_url('/studio/');

        ob_start();
        ?>
        <section
            class="hw-ad-mono"
            data-hw-studio-mono
            data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
            data-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>"
            data-stripe-live="<?php echo $stripe_live ? '1' : '0'; ?>"
            data-payout-min="<?php echo esc_attr((string) $payout_min); ?>"
            data-payout-bps="<?php echo esc_attr((string) $payout_bps); ?>"
            data-active-tab="<?php echo esc_attr($tab); ?>"
        >
            <header class="hw-ad-mono__hero">
                <p class="hw-ad-mono__eyebrow"><?php esc_html_e('Studio · Monetization', 'default'); ?></p>
                <h1><?php esc_html_e('Author business center', 'default'); ?></h1>
                <p class="hw-ad-mono__lead">
                    <?php esc_html_e('Earnings, payouts, and discovery campaigns in one desk. Embers never buy organic rankings, Trust, or Arena votes.', 'default'); ?>
                </p>
            </header>

            <nav class="hw-ad-mono__tabs" role="tablist" aria-label="<?php esc_attr_e('Monetization sections', 'default'); ?>">
                <?php
                $tabs = [
                    'overview' => __('Overview', 'default'),
                    'earnings' => __('Earnings', 'default'),
                    'payouts' => __('Payouts', 'default'),
                    'tips' => __('Tips', 'default'),
                    'paid' => __('Paid chapters', 'default'),
                    'promotions' => __('Promotions', 'default'),
                ];
                foreach ($tabs as $slug => $label) :
                    $url = add_query_arg(['hw_dashboard' => 'monetization', 'hw_mono_tab' => $slug], $studio_url);
                    ?>
                    <a
                        class="hw-ad-mono__tab<?php echo $tab === $slug ? ' is-active' : ''; ?>"
                        href="<?php echo esc_url($url); ?>"
                        role="tab"
                        aria-selected="<?php echo $tab === $slug ? 'true' : 'false'; ?>"
                        data-hw-mono-tab="<?php echo esc_attr($slug); ?>"
                    ><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </nav>

            <div class="hw-ad-mono__panels">
                <div class="hw-ad-mono__panel" data-hw-mono-panel="overview" role="tabpanel" <?php echo $tab === 'overview' ? '' : 'hidden'; ?>>
                    <div class="hw-ad-mono__kpi-grid">
                        <article class="hw-ad-mono__kpi hw-ad-mono__kpi--ember">
                            <span class="hw-ad-mono__kpi-label"><?php esc_html_e('Lifetime earned', 'default'); ?></span>
                            <strong data-hw-mono-lifetime><?php echo esc_html(number_format_i18n((int) $earnings['lifetime'])); ?></strong>
                            <span class="hw-ad-mono__kpi-meta"><?php esc_html_e('Embers credited from tips, Jobs, and gifts', 'default'); ?></span>
                        </article>
                        <article class="hw-ad-mono__kpi">
                            <span class="hw-ad-mono__kpi-label"><?php esc_html_e('This month', 'default'); ?></span>
                            <strong><?php echo esc_html(number_format_i18n((int) $earnings['this_month'])); ?></strong>
                            <span class="hw-ad-mono__kpi-meta"><?php esc_html_e('Embers in the current calendar month', 'default'); ?></span>
                        </article>
                        <article class="hw-ad-mono__kpi">
                            <span class="hw-ad-mono__kpi-label"><?php esc_html_e('Withdrawable', 'default'); ?></span>
                            <strong data-hw-mono-withdrawable><?php echo esc_html(number_format_i18n($withdrawable)); ?></strong>
                            <span class="hw-ad-mono__kpi-meta"><?php echo esc_html(sprintf(__('Min cash-out %s Embers', 'default'), number_format_i18n($payout_min))); ?></span>
                        </article>
                        <article class="hw-ad-mono__kpi">
                            <span class="hw-ad-mono__kpi-label"><?php esc_html_e('Wallet', 'default'); ?></span>
                            <strong data-hw-mono-embers><?php echo esc_html(number_format_i18n($embers)); ?></strong>
                            <a href="<?php echo esc_url($wallet_url); ?>"><?php esc_html_e('Open Wallet', 'default'); ?></a>
                        </article>
                    </div>
                    <div class="hw-ad-mono__split">
                        <div class="hw-ad-mono__card">
                            <h2><?php esc_html_e('Where earnings come from', 'default'); ?></h2>
                            <p><?php esc_html_e('Lifetime credits on the Embers ledger, grouped by stream.', 'default'); ?></p>
                            <table class="hw-ad-mono__fees">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Stream', 'default'); ?></th>
                                        <th><?php esc_html_e('Embers', 'default'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach (['tips', 'jobs', 'gifts'] as $stream) : ?>
                                        <tr>
                                            <td><?php echo esc_html(hw_author_dashboard_monetization_stream_label($stream)); ?></td>
                                            <td><?php echo esc_html(number_format_i18n((int) $earnings['by_stream'][$stream])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="hw-ad-mono__card">
                            <h2><?php esc_html_e('Platform fee matrix', 'default'); ?></h2>
                            <p><?php esc_html_e('Published shares so you know what Hearthwrite takes before cash moves.', 'default'); ?></p>
                            <table class="hw-ad-mono__fees">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Stream', 'default'); ?></th>
                                        <th><?php esc_html_e('Platform', 'default'); ?></th>
                                        <th><?php esc_html_e('Notes', 'default'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($fee_rows as $row) : ?>
                                        <tr>
                                            <td><?php echo esc_html((string) $row['label']); ?></td>
                                            <td><?php echo esc_html(number_format_i18n($row['bps'] / 100, 1)); ?>%</td>
                                            <td><?php echo esc_html((string) $row['note']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <p class="hw-ad-mono__note"><?php esc_html_e('Artist marketplace is archived and not taking listings.', 'default'); ?></p>
                        </div>
                    </div>
                    <div class="hw-ad-mono__card">
                        <h2><?php esc_html_e('Desk status', 'default'); ?></h2>
                        <ul class="hw-ad-mono__list">
                            <li><?php echo esc_html(sprintf(__('Author Premium: %s', 'default'), $has_author_premium ? __('Active', 'default') : __('Off', 'default'))); ?> — <a href="<?php echo esc_url($premium_url); ?>"><?php esc_html_e('plans', 'default'); ?></a></li>
                            <li><?php echo esc_html(sprintf(__('Wisps on hand: %s (not withdrawable)', 'default'), number_format_i18n($wisps))); ?></li>
                            <li><?php echo esc_html(sprintf(__('Live campaigns: %d', 'default'), count(array_filter($campaigns, static function ($c) {
                                return ($c['status'] ?? '') === 'open';
                            })))); ?></li>
                        </ul>
                    </div>
                </div>

                <div class="hw-ad-mono__panel" data-hw-mono-panel="earnings" role="tabpanel" <?php echo $tab === 'earnings' ? '' : 'hidden'; ?>>
                    <div class="hw-ad-mono__kpi-grid">
                        <article class="hw-ad-mono__kpi hw-ad-mono__kpi--ember">
                            <span class="hw-ad-mono__kpi-label"><?php esc_html_e('Lifetime earned', 'default'); ?></span>
                            <strong><?php echo esc_html(number_format_i18n((int) $earnings['lifetime'])); ?></strong>
                        </article>
                        <article class="hw-ad-mono__kpi">
                            <span class="hw-ad-mono__kpi-label"><?php esc_html_e('This month', 'default'); ?></span>
                            <strong><?php echo esc_html(number_format_i18n((int) $earnings['this_month'])); ?></strong>
                        </article>
                        <article class="hw-ad-mono__kpi">
                            <span class="hw-ad-mono__kpi-label"><?php esc_html_e('Cashed out', 'default'); ?></span>
                            <strong><?php echo esc_html(number_format_i18n((int) $earnings['payout_total'])); ?></strong>
                        </article>
                    </div>
                    <div class="hw-ad-mono__card">
                        <h2><?php esc_html_e('Last 12 months', 'default'); ?></h2>
                        <p><?php esc_html_e('Embers earned (ember bars) versus cash-outs and campaign spend (muted bars).', 'default'); ?></p>
                        <div class="hw-ad-mono__chart" role="img" aria-label="<?php esc_attr_e('Monthly earnings chart', 'default'); ?>">
                            <?php foreach ($earnings['months'] as $m) :
                                $h_in = (int) round(((int) $m['earned'] / $chart_max) * 100);
                                $h_out = (int) round(((int) $m['out'] / $chart_max) * 100);
                                ?>
                                <div class="hw-ad-mono__chart-col">
                                    <div class="hw-ad-mono__chart-bars">
                                        <span class="hw-ad-mono__bar hw-ad-mono__bar--in" style="height: <?php echo esc_attr((string) max(4, $h_in)); ?>%" title="<?php echo esc_attr((string) $m['earned']); ?>"></span>
                                        <span class="hw-ad-mono__bar hw-ad-mono__bar--out" style="height: <?php echo esc_attr((string) max(2, $h_out)); ?>%" title="<?php echo esc_attr((string) $m['out']); ?>"></span>
                                    </div>
                                    <span class="hw-ad-mono__chart-label"><?php echo esc_html((string) $m['label']); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="hw-ad-mono__card">
                        <h2><?php esc_html_e('Breakdown', 'default'); ?></h2>
                        <p><?php esc_html_e('Credits settle after verified events. Tips keep 80% after the platform share; Jobs keep 85% at escrow release.', 'default'); ?></p>
                        <table class="hw-ad-mono__fees">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e('Source', 'default'); ?></th>
                                    <th><?php esc_html_e('Lifetime Embers', 'default'); ?></th>
                                    <th><?php esc_html_e('Window', 'default'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><?php esc_html_e('Tips', 'default'); ?></td>
                                    <td><?php echo esc_html(number_format_i18n((int) $earnings['by_stream']['tips'])); ?></td>
                                    <td><?php esc_html_e('When a reader tips from a story page', 'default'); ?></td>
                                </tr>
                                <tr>
                                    <td><?php esc_html_e('Jobs Board', 'default'); ?></td>
                                    <td><?php echo esc_html(number_format_i18n((int) $earnings['by_stream']['jobs'])); ?></td>
                                    <td><?php esc_html_e('When escrow releases after verified work', 'default'); ?></td>
                                </tr>
                                <tr>
                                    <td><?php esc_html_e('Peer gifts', 'default'); ?></td>
                                    <td><?php echo esc_html(number_format_i18n((int) $earnings['by_stream']['gifts'])); ?></td>
                                    <td><?php esc_html_e('Wallet member-to-member Embers', 'default'); ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="hw-ad-mono__panel" data-hw-mono-panel="payouts" role="tabpanel" <?php echo $tab === 'payouts' ? '' : 'hidden'; ?>>
                    <div class="hw-ad-mono__card">
                        <h2><?php esc_html_e('Creator payouts', 'default'); ?></h2>
                        <p>
                            <?php
                            echo esc_html(
                                sprintf(
                                    __('Cash out Embers via Stripe Connect Express. Minimum %1$s Embers (~$%2$s at 1¢ each). A %3$s%% processing fee covers transfer costs.', 'default'),
                                    number_format_i18n($payout_min),
                                    number_format_i18n($payout_min / 100, 2),
                                    (string) $payout_pct
                                )
                            );
                            ?>
                        </p>
                        <p class="hw-ad-mono__status" data-hw-mono-connect-msg><?php echo esc_html((string) ($connect['message'] ?? '')); ?></p>
                        <p>
                            <?php esc_html_e('Withdrawable:', 'default'); ?>
                            <strong data-hw-mono-withdrawable><?php echo esc_html(number_format_i18n($withdrawable)); ?></strong>
                            <?php esc_html_e('Embers', 'default'); ?>
                        </p>
                        <?php if (empty($connect['onboarded'])) : ?>
                            <button type="button" class="hw-ad-btn hw-ad-btn--primary" data-hw-mono-connect <?php disabled(!$stripe_live); ?>>
                                <?php esc_html_e('Connect with Stripe', 'default'); ?>
                            </button>
                            <?php if (!$stripe_live) : ?>
                                <p class="hw-ad-mono__note"><?php esc_html_e('Stripe is not configured in this environment.', 'default'); ?></p>
                            <?php endif; ?>
                        <?php else : ?>
                            <form class="hw-ad-mono__payout-form" data-hw-mono-payout>
                                <label>
                                    <span><?php echo esc_html(sprintf(__('Amount (min %s)', 'default'), number_format_i18n($payout_min))); ?></span>
                                    <input
                                        type="number"
                                        name="amount"
                                        min="<?php echo esc_attr((string) $payout_min); ?>"
                                        max="<?php echo esc_attr((string) max($payout_min, $withdrawable)); ?>"
                                        step="1"
                                        value="<?php echo esc_attr((string) $payout_min); ?>"
                                    />
                                </label>
                                <p class="hw-ad-mono__fee-preview" data-hw-mono-fee-preview></p>
                                <button type="submit" class="hw-ad-btn hw-ad-btn--primary"><?php esc_html_e('Request payout', 'default'); ?></button>
                            </form>
                        <?php endif; ?>
                        <p class="hw-ad-mono__msg" data-hw-mono-msg hidden></p>
                    </div>
                    <div class="hw-ad-mono__card">
                        <h2><?php esc_html_e('Payout history', 'default'); ?></h2>
                        <?php if ($earnings['payouts'] === []) : ?>
                            <p class="hw-ad-mono__note"><?php esc_html_e('No cash-outs yet. Connect Stripe and request a payout when you hit the minimum.', 'default'); ?></p>
                        <?php else : ?>
                            <table class="hw-ad-mono__fees">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Date', 'default'); ?></th>
                                        <th><?php esc_html_e('Embers', 'default'); ?></th>
                                        <th><?php esc_html_e('Approx. USD', 'default'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($earnings['payouts'] as $payout) : ?>
                                        <tr>
                                            <td><?php echo esc_html($payout['created_at'] !== '' ? wp_date('M j, Y', strtotime($payout['created_at'])) : '—'); ?></td>
                                            <td><?php echo esc_html(number_format_i18n((int) $payout['amount'])); ?></td>
                                            <td>$<?php echo esc_html(number_format_i18n(((int) $payout['amount']) / 100, 2)); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="hw-ad-mono__panel" data-hw-mono-panel="tips" role="tabpanel" <?php echo $tab === 'tips' ? '' : 'hidden'; ?>>
                    <div class="hw-ad-mono__card">
                        <h2><?php esc_html_e('Tips & donations', 'default'); ?></h2>
                        <p>
                            <?php
                            echo esc_html(
                                sprintf(
                                    __('Readers tip with Embers from story pages. You keep %1$s%%; Hearthwrite takes %2$s%% so payouts stay solvent.', 'default'),
                                    number_format_i18n($tip_keep, 0),
                                    number_format_i18n($tip_bps / 100, 0)
                                )
                            );
                            ?>
                        </p>
                        <p>
                            <?php
                            echo esc_html(
                                sprintf(
                                    /* translators: 1: stories with support URL, 2: total stories */
                                    __('%1$d of %2$d stories have an external support link.', 'default'),
                                    $support_stories,
                                    $story_count
                                )
                            );
                            ?>
                        </p>
                        <p class="hw-ad-mono__note"><?php esc_html_e('Add or edit support URLs in Create / Manage Story. External links are optional alongside in-app tips.', 'default'); ?></p>
                    </div>
                    <div class="hw-ad-mono__card">
                        <h2><?php esc_html_e('Recent tips', 'default'); ?></h2>
                        <?php if ($earnings['tips'] === []) : ?>
                            <p class="hw-ad-mono__note"><?php esc_html_e('No tips credited yet. They appear here after a reader completes an Ember tip.', 'default'); ?></p>
                        <?php else : ?>
                            <table class="hw-ad-mono__fees">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Date', 'default'); ?></th>
                                        <th><?php esc_html_e('You received', 'default'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($earnings['tips'] as $tip) : ?>
                                        <tr>
                                            <td><?php echo esc_html($tip['created_at'] !== '' ? wp_date('M j, Y', strtotime($tip['created_at'])) : '—'); ?></td>
                                            <td><?php echo esc_html(number_format_i18n((int) $tip['amount'])); ?> <?php esc_html_e('Embers', 'default'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="hw-ad-mono__panel" data-hw-mono-panel="paid" role="tabpanel" <?php echo $tab === 'paid' ? '' : 'hidden'; ?>>
                    <div class="hw-ad-mono__card">
                        <h2><?php esc_html_e('Paid chapters', 'default'); ?></h2>
                        <p>
                            <?php
                            echo $paid_chapters
                                ? esc_html__('Paid chapter gating is enabled on this install.', 'default')
                                : esc_html__('Paid chapters stay off until Ember purchases are proven in staging (hw_paid_chapters_enabled).', 'default');
                            ?>
                        </p>
                        <ul class="hw-ad-mono__list">
                            <li><?php esc_html_e('Gated chapters strip body HTML when the reader lacks entitlement — not just a CSS lock.', 'default'); ?></li>
                            <li><?php esc_html_e('Premium never purchases organic ranking advantages.', 'default'); ?></li>
                            <li><?php esc_html_e('When this gate turns on, chapter prices and entitlements will live on Manage Story.', 'default'); ?></li>
                        </ul>
                    </div>
                </div>

                <div class="hw-ad-mono__panel" data-hw-mono-panel="promotions" role="tabpanel" <?php echo $tab === 'promotions' ? '' : 'hidden'; ?>>
                    <div class="hw-ad-mono__card hw-ad-mono__howto">
                        <h2><?php esc_html_e('How campaigns work', 'default'); ?></h2>
                        <ol class="hw-ad-mono__steps">
                            <li><?php esc_html_e('Pick a published story and a placement (in-feed, genre rail, search, or homepage featured).', 'default'); ?></li>
                            <li><?php esc_html_e('Choose 7, 14, or 30 days and a budget in Embers. The platform share comes out first; the rest is delivery budget.', 'default'); ?></li>
                            <li><?php esc_html_e('While live, the story appears as a sponsored card. Pause anytime. Cancel refunds unused delivery Embers.', 'default'); ?></li>
                            <li><?php esc_html_e('Readers can also contribute Embers to a story’s community hearth from the story page — that funds a shared in-feed boost.', 'default'); ?></li>
                        </ol>
                        <p class="hw-ad-mono__note"><?php esc_html_e('At least 30% of each promo rotation stays organic. Paid never writes rankings, Trust, XP, or Arena votes.', 'default'); ?></p>
                        <a class="hw-ad-btn hw-ad-btn--primary" href="<?php echo esc_url($wallet_url); ?>"><?php esc_html_e('Buy Embers', 'default'); ?></a>
                    </div>

                    <div class="hw-ad-mono__card">
                        <h2><?php esc_html_e('Start a campaign', 'default'); ?></h2>
                        <?php if ($stories === []) : ?>
                            <p><?php esc_html_e('Publish a story before you can buy placement.', 'default'); ?></p>
                        <?php else : ?>
                            <form class="hw-ad-mono__campaign-form" data-hw-mono-campaign>
                                <label>
                                    <span><?php esc_html_e('Story', 'default'); ?></span>
                                    <select name="story_id" required>
                                        <?php foreach ($stories as $story) : ?>
                                            <option value="<?php echo esc_attr((string) $story['id']); ?>"><?php echo esc_html($story['title']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label>
                                    <span><?php esc_html_e('Placement', 'default'); ?></span>
                                    <select name="placement" required data-hw-mono-placement>
                                        <?php foreach ($placements as $key => $spec) : ?>
                                            <option
                                                value="<?php echo esc_attr($key); ?>"
                                                data-min="<?php echo esc_attr((string) ($spec['min_budget_7d'] ?? 250)); ?>"
                                                data-help="<?php echo esc_attr((string) ($spec['help'] ?? '')); ?>"
                                            >
                                                <?php echo esc_html((string) $spec['label']); ?>
                                                (<?php echo esc_html(ucfirst((string) ($spec['tier'] ?? ''))); ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label>
                                    <span><?php esc_html_e('Duration', 'default'); ?></span>
                                    <select name="days" data-hw-mono-days>
                                        <option value="7"><?php esc_html_e('7 days', 'default'); ?></option>
                                        <option value="14"><?php esc_html_e('14 days', 'default'); ?></option>
                                        <option value="30"><?php esc_html_e('30 days', 'default'); ?></option>
                                    </select>
                                </label>
                                <label>
                                    <span><?php esc_html_e('Budget (Embers)', 'default'); ?></span>
                                    <input type="number" name="budget" min="250" step="25" value="500" required data-hw-mono-budget />
                                </label>
                                <p class="hw-ad-mono__note" data-hw-mono-campaign-min></p>
                                <p class="hw-ad-mono__note hw-ad-mono__placement-help" data-hw-mono-placement-help></p>
                                <p class="hw-ad-mono__msg" data-hw-mono-campaign-msg hidden></p>
                                <button type="submit" class="hw-ad-btn hw-ad-btn--primary"><?php esc_html_e('Launch campaign', 'default'); ?></button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <div class="hw-ad-mono__card">
                        <h2><?php esc_html_e('Your campaigns', 'default'); ?></h2>
                        <div data-hw-mono-campaign-list>
                            <?php if ($campaigns === []) : ?>
                                <p class="hw-ad-mono__note"><?php esc_html_e('No campaigns yet. Launch one above to see spend, remaining budget, and delivery here.', 'default'); ?></p>
                            <?php else : ?>
                                <table class="hw-ad-mono__fees hw-ad-mono__campaigns">
                                    <thead>
                                        <tr>
                                            <th><?php esc_html_e('Story', 'default'); ?></th>
                                            <th><?php esc_html_e('Placement', 'default'); ?></th>
                                            <th><?php esc_html_e('Status', 'default'); ?></th>
                                            <th><?php esc_html_e('Remaining', 'default'); ?></th>
                                            <th><?php esc_html_e('Impressions', 'default'); ?></th>
                                            <th><?php esc_html_e('Ends', 'default'); ?></th>
                                            <th><?php esc_html_e('Manage', 'default'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($campaigns as $c) : ?>
                                            <tr data-campaign-id="<?php echo esc_attr((string) $c['id']); ?>">
                                                <td><?php echo esc_html((string) $c['story_title']); ?></td>
                                                <td><?php echo esc_html((string) $c['placement_label']); ?></td>
                                                <td><?php echo esc_html((string) $c['status']); ?></td>
                                                <td><?php echo esc_html(number_format_i18n((int) $c['remaining_embers'])); ?></td>
                                                <td><?php echo esc_html(number_format_i18n((int) $c['impressions'])); ?></td>
                                                <td><?php echo esc_html($c['period_end'] !== '' ? wp_date('M j', strtotime($c['period_end'])) : '—'); ?></td>
                                                <td>
                                                    <?php if (($c['status'] ?? '') === 'open') : ?>
                                                        <button type="button" class="hw-ad-btn hw-ad-btn--ghost hw-ad-btn--compact" data-hw-mono-campaign-action="pause" data-id="<?php echo esc_attr((string) $c['id']); ?>"><?php esc_html_e('Pause', 'default'); ?></button>
                                                        <button type="button" class="hw-ad-btn hw-ad-btn--ghost hw-ad-btn--compact" data-hw-mono-campaign-action="cancel" data-id="<?php echo esc_attr((string) $c['id']); ?>"><?php esc_html_e('Cancel', 'default'); ?></button>
                                                    <?php elseif (($c['status'] ?? '') === 'paused') : ?>
                                                        <button type="button" class="hw-ad-btn hw-ad-btn--ghost hw-ad-btn--compact" data-hw-mono-campaign-action="resume" data-id="<?php echo esc_attr((string) $c['id']); ?>"><?php esc_html_e('Resume', 'default'); ?></button>
                                                        <button type="button" class="hw-ad-btn hw-ad-btn--ghost hw-ad-btn--compact" data-hw-mono-campaign-action="cancel" data-id="<?php echo esc_attr((string) $c['id']); ?>"><?php esc_html_e('Cancel', 'default'); ?></button>
                                                    <?php else : ?>
                                                        —
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="hw-ad-mono__card">
                        <h2><?php esc_html_e('Community hearths', 'default'); ?></h2>
                        <p><?php esc_html_e('Readers (and you) can contribute Embers from a story page. That pool funds a shared in-feed boost — it does not pay out to you.', 'default'); ?></p>
                        <?php if ($community_pools === []) : ?>
                            <p class="hw-ad-mono__note"><?php esc_html_e('No community boosts on your stories yet. The Boost control on each public story page is the contribution path.', 'default'); ?></p>
                        <?php else : ?>
                            <table class="hw-ad-mono__fees">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Story', 'default'); ?></th>
                                        <th><?php esc_html_e('Pool', 'default'); ?></th>
                                        <th><?php esc_html_e('Remaining', 'default'); ?></th>
                                        <th><?php esc_html_e('Supporters', 'default'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($community_pools as $pool) : ?>
                                        <tr>
                                            <td><?php echo esc_html((string) $pool['title']); ?></td>
                                            <td><?php echo esc_html(number_format_i18n((int) $pool['budget_embers'])); ?></td>
                                            <td><?php echo esc_html(number_format_i18n((int) $pool['remaining_embers'])); ?></td>
                                            <td><?php echo esc_html(number_format_i18n((int) $pool['contributors'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

add_filter('hw_author_dashboard_total_revenue', static function ($total, $story_ids) {
    $user_id = get_current_user_id();
    if ($user_id <= 0 || !function_exists('hw_author_dashboard_monetization_earnings')) {
        return $total;
    }
    $earned = (int) hw_author_dashboard_monetization_earnings($user_id)['lifetime'];
    if ($earned <= 0) {
        return $total;
    }
    return $earned / 100;
}, 20, 2);
