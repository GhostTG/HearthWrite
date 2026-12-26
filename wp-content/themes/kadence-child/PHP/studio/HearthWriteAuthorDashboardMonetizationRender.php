<?php
/**
 * Studio Monetization clay panels. Data stays in HearthWriteAuthorDashboardMonetization.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_mono_icon')) {
    function hw_mono_icon(string $name): string {
        if (function_exists('hw_author_dashboard_icon')) {
            return hw_author_dashboard_icon($name);
        }
        return '';
    }
}

if (!function_exists('hw_mono_delta')) {
    /**
     * Percent change for one window. $compared is the suffix ("vs last month").
     * When the previous window is 0, $fresh is shown with no percent.
     */
    function hw_mono_delta(int $recent, int $previous, string $compared, string $fresh): string {
        if ($recent === 0 && $previous === 0) {
            return '';
        }
        if ($previous > 0) {
            $pct = (($recent - $previous) / $previous) * 100;
            $dir = $pct > 0.05 ? 'up' : ($pct < -0.05 ? 'down' : 'flat');
            $class = function_exists('hw_ad_analytics_delta_class') ? hw_ad_analytics_delta_class($dir) : '';
            $sign = $pct > 0 ? '+' : '';
            $text = $sign . number_format_i18n($pct, 1) . '% ' . $compared;
            return '<em class="hw-mono-delta ' . esc_attr($class) . '">' . esc_html($text) . '</em>';
        }
        if ($recent <= 0) {
            return '';
        }
        $class = function_exists('hw_ad_analytics_delta_class') ? hw_ad_analytics_delta_class('up') : '';
        return '<em class="hw-mono-delta ' . esc_attr($class) . '">' . esc_html($fresh) . '</em>';
    }
}

if (!function_exists('hw_mono_month_delta')) {
    function hw_mono_month_delta(int $recent, int $previous): string {
        return hw_mono_delta($recent, $previous, __('vs last month', 'default'), __('New this month', 'default'));
    }
}

if (!function_exists('hw_mono_kpi')) {
    function hw_mono_kpi(string $icon, string $value, string $label, string $delta = ''): string {
        return '<article class="hw-studio-kpi"><span class="hw-studio-ico hw-studio-kpi__ico" aria-hidden="true">'
            . hw_mono_icon($icon) . '</span><strong class="hw-studio-kpi__value">' . esc_html($value)
            . '</strong><span class="hw-studio-kpi__label">' . esc_html($label) . '</span>' . $delta . '</article>';
    }
}

if (!function_exists('hw_mono_link')) {
    function hw_mono_link(string $href, string $label): string {
        $arrow = function_exists('hw_ad_analytics_link_arrow') ? hw_ad_analytics_link_arrow() : '';
        return '<a class="cbtn" href="' . esc_url($href) . '">' . esc_html($label) . $arrow . '</a>';
    }
}

if (!function_exists('hw_mono_count')) {
    function hw_mono_count(int $n, string $label): string {
        if ($n <= 0) {
            return '';
        }
        return '<span class="hw-studio-count" aria-label="' . esc_attr($label) . '">' . esc_html(number_format_i18n($n)) . '</span>';
    }
}

if (!function_exists('hw_mono_usd')) {
    function hw_mono_usd(int $embers, int $cents): string {
        return '$' . number_format_i18n(($embers * max(1, $cents)) / 100, 2);
    }
}

if (!function_exists('hw_mono_transfer_usd')) {
    /**
     * Stripe transfer estimate: hw_monetization_split_amount on gross cents.
     */
    function hw_mono_transfer_usd(int $embers, int $cents, int $bps): string {
        $gross = $embers * max(1, $cents);
        $split = function_exists('hw_monetization_split_amount')
            ? hw_monetization_split_amount($gross, $bps)
            : ['creator' => $gross];
        $creator = (int) ($split['creator'] ?? $gross);
        return '$' . number_format_i18n($creator / 100, 2);
    }
}

if (!function_exists('hw_mono_date')) {
    function hw_mono_date(string $mysql, string $format = 'M j, Y'): string {
        if ($mysql === '') {
            return '—';
        }
        $dt = date_create_immutable($mysql, wp_timezone());
        if (!$dt instanceof DateTimeImmutable) {
            return '—';
        }
        return wp_date($format, $dt->getTimestamp());
    }
}

if (!function_exists('hw_mono_fee_pair')) {
    function hw_mono_fee_pair(int $bps): string {
        $platform = $bps / 100;
        $keep = 100 - $platform;
        $fmt = static function (float $n): string {
            $whole = abs($n - round($n)) < 0.05;
            return number_format_i18n($whole ? (int) round($n) : $n, $whole ? 0 : 1);
        };
        return $fmt($keep) . ' / ' . $fmt($platform);
    }
}

if (!function_exists('hw_mono_chip')) {
    function hw_mono_chip(string $label, string $tone, string $role = ''): string {
        $attr = $role !== '' ? ' role="' . esc_attr($role) . '"' : '';
        return '<span class="md-chip ' . esc_attr($tone) . '"' . $attr . '>' . esc_html($label) . '</span>';
    }
}

if (!function_exists('hw_mono_campaign_chip')) {
    function hw_mono_campaign_chip(string $status, bool $cell = false): string {
        $role = $cell ? 'cell' : '';
        if ($status === 'open') {
            return hw_mono_chip(__('Active', 'default'), 't-strong', $role);
        }
        if ($status === 'paused') {
            return hw_mono_chip(__('Paused', 'default'), 't-watch', $role);
        }
        if ($status === 'cancelled') {
            return hw_mono_chip(__('Cancelled', 'default'), 't-quiet', $role);
        }
        if ($status === 'spent') {
            return hw_mono_chip(__('Spent', 'default'), 't-quiet', $role);
        }
        return hw_mono_chip($status !== '' ? ucfirst($status) : __('Ended', 'default'), 't-quiet', $role);
    }
}

if (!function_exists('hw_mono_campaign_actions')) {
    function hw_mono_campaign_actions(int $id, string $status): string {
        if (!in_array($status, ['open', 'paused'], true)) {
            return '<span class="hw-mono-acts" role="cell"></span>';
        }
        $action = $status === 'open' ? 'pause' : 'resume';
        $label = $status === 'open' ? __('Pause', 'default') : __('Resume', 'default');
        return '<span class="hw-mono-acts" role="cell"><button type="button" class="cbtn sm" data-hw-mono-campaign-action="' . esc_attr($action) . '" data-id="' . esc_attr((string) $id) . '">' . esc_html($label) . '</button>'
            . '<button type="button" class="cbtn sm" data-hw-mono-campaign-action="cancel" data-id="' . esc_attr((string) $id) . '">' . esc_html__('Cancel', 'default') . '</button></span>';
    }
}

if (!function_exists('hw_mono_open')) {
    function hw_mono_open(string $title, string $tools = ''): string {
        return '<section class="lib-slab hw-studio-slab"><header class="hw-studio-slab__head"><h2>' . esc_html($title) . '</h2><div class="hw-studio-slab__tools">' . $tools . '</div></header><div class="lib-well hw-studio-slab__well">';
    }
}

if (!function_exists('hw_mono_close')) {
    function hw_mono_close(): string {
        return '</div></section>';
    }
}

if (!function_exists('hw_mono_chart_block')) {
    /**
     * @param array<string,mixed> $earnings
     */
    function hw_mono_chart_block(array $earnings, bool $compact): string {
        $months = is_array($earnings['months'] ?? null) ? $earnings['months'] : [];
        $sum = 0;
        foreach ($months as $month) {
            if (is_array($month)) {
                $sum += (int) ($month['earned'] ?? 0);
            }
        }
        $aria = $compact
            ? __('Monthly Embers earned', 'default')
            : __('Monthly Embers earned versus cash-outs and campaign spend', 'default');
        $chart = function_exists('hw_author_dashboard_monetization_bars')
            ? hw_author_dashboard_monetization_bars($months, $aria, !$compact)
            : '';
        $head = '';
        if ($sum > 0) {
            $legend = $compact ? '' : '<div class="hw-mono-legend"><span class="md-chip"><i class="hw-mono-dot" aria-hidden="true"></i>' . esc_html__('Earned', 'default') . '</span><span class="md-chip"><i class="hw-mono-dot is-out" aria-hidden="true"></i>' . esc_html__('Cash-outs + campaign spend', 'default') . '</span></div>';
            $head = '<div class="hw-mono-charthead"><div><p class="hw-studio-earn__k">' . esc_html__('Earnings · last 12 months', 'default') . '</p><p class="hw-studio-earn__n">' . esc_html(number_format_i18n($sum)) . ' <small>' . esc_html__('Embers', 'default') . '</small></p></div>' . $legend . '</div>';
        }
        $class = $compact ? ' hw-mono-chart is-compact' : ' hw-mono-chart';
        return '<section class="lib-slab hw-studio-slab' . $class . '" aria-label="' . esc_attr($aria) . '"><div class="lib-well hw-studio-slab__well">' . $head . $chart . '</div></section>';
    }
}

if (!function_exists('hw_mono_panel_overview')) {
    /**
     * @param array<string,mixed> $ctx
     */
    function hw_mono_panel_overview(array $ctx): string {
        $earnings = is_array($ctx['earnings']) ? $ctx['earnings'] : [];
        $streams = is_array($earnings['by_stream'] ?? null) ? $earnings['by_stream'] : [];
        $tab_url = $ctx['tab_url'];
        $link = static function (string $slug) use ($tab_url): string {
            return is_callable($tab_url) ? (string) $tab_url($slug) : '';
        };
        $month_delta = hw_mono_month_delta((int) ($earnings['this_month'] ?? 0), (int) ($earnings['prev_month'] ?? 0));
        $html = '<div class="hw-mono-hero"><div class="hw-studio-kpis">';
        $html .= hw_mono_kpi('fire', number_format_i18n((int) ($earnings['this_month'] ?? 0)), __('This month', 'default'), $month_delta);
        $html .= hw_mono_kpi('money-bag', number_format_i18n((int) ($earnings['lifetime'] ?? 0)), __('Lifetime earned', 'default'));
        $html .= hw_mono_kpi('check', number_format_i18n((int) ($earnings['payout_total'] ?? 0)), __('Cashed out', 'default'));
        $html .= '</div>' . hw_mono_chart_block($earnings, true) . '</div>';
        $html .= '<div class="hw-studio-grid"><div class="hw-studio-col">';
        $html .= hw_mono_open(__('Lifetime earnings by source', 'default'), hw_mono_link($link('earnings'), __('Earnings', 'default')));
        foreach (['tips' => __('Tips & donations', 'default'), 'jobs' => __('Jobs Board payout', 'default'), 'gifts' => __('Peer gifts', 'default')] as $key => $label) {
            $html .= '<div class="hw-studio-earn__row"><span>' . esc_html($label) . '</span><b>' . esc_html(number_format_i18n((int) ($streams[$key] ?? 0))) . '</b></div>';
        }
        $html .= hw_mono_close();
        $campaigns = is_array($ctx['campaigns']) ? $ctx['campaigns'] : [];
        $html .= hw_mono_open(__('Your campaigns', 'default'), hw_mono_count(count($campaigns), __('Campaigns', 'default')) . hw_mono_link($link('promotions'), __('Promotions', 'default')));
        $html .= hw_mono_campaign_list($campaigns, true);
        $html .= hw_mono_close();
        $html .= hw_mono_open(__('Recent tips', 'default'), hw_mono_link($link('tips'), __('Tips', 'default')));
        $html .= hw_mono_tip_list(is_array($earnings['tips'] ?? null) ? $earnings['tips'] : [], false);
        $html .= hw_mono_close();
        $html .= '</div><div class="hw-studio-col">';
        $html .= hw_mono_payout_card($ctx, true);
        $html .= hw_mono_open(__('Payout history', 'default'), hw_mono_count(count(is_array($earnings['payouts'] ?? null) ? $earnings['payouts'] : []), __('Payouts', 'default')));
        $html .= hw_mono_payout_list(is_array($earnings['payouts'] ?? null) ? $earnings['payouts'] : [], (int) $ctx['cents'], (int) $ctx['payout_bps']);
        $html .= hw_mono_close();
        $html .= hw_mono_open(__('Desk status', 'default'));
        $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Paid chapters', 'default') . '</span><b>' . (!empty($ctx['paid_on']) ? hw_mono_chip(__('On', 'default'), 't-strong') : hw_mono_chip(__('Off', 'default'), 't-quiet')) . '</b></div>';
        $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Support links', 'default') . '</span><b>' . esc_html(sprintf(
            /* translators: 1: stories with a support URL, 2: stories owned */
            __('%1$s of %2$s stories', 'default'),
            number_format_i18n((int) $ctx['support_n']),
            number_format_i18n((int) $ctx['story_n'])
        )) . '</b></div>';
        $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Author Premium', 'default') . '</span><b>' . (!empty($ctx['premium']) ? hw_mono_chip(__('Active', 'default'), 't-strong') : hw_mono_chip(__('Off', 'default'), 't-quiet')) . '</b></div>';
        $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Wisps on hand', 'default') . '</span><b>' . esc_html(sprintf(
            /* translators: %s: Wisp balance */
            __('%s · not withdrawable', 'default'),
            number_format_i18n((int) $ctx['wisps'])
        )) . '</b></div>';
        $html .= hw_mono_close();
        $html .= hw_mono_open(__('Platform fee matrix', 'default'));
        $html .= '<div class="hw-studio-earn__row"><span></span><b class="hw-mono-th">' . esc_html__('You keep / platform', 'default') . '</b></div>';
        foreach ((array) $ctx['fees'] as $fee) {
            if (!is_array($fee)) {
                continue;
            }
            $html .= '<div class="hw-studio-earn__row"><span>' . esc_html((string) ($fee['label'] ?? '')) . '</span><b>' . esc_html(hw_mono_fee_pair((int) ($fee['bps'] ?? 0))) . '</b></div>';
        }
        $html .= hw_mono_close();
        $html .= '</div></div>';
        return $html;
    }
}

if (!function_exists('hw_mono_campaign_list')) {
    /**
     * @param list<array<string,mixed>> $campaigns
     */
    function hw_mono_campaign_list(array $campaigns, bool $compact): string {
        if ($campaigns === []) {
            return '<p class="hw-studio-empty">' . esc_html__('No campaigns yet.', 'default') . '</p>';
        }
        $head = $compact
            ? ['', __('Story', 'default'), __('Budget', 'default'), __('Remaining', 'default'), __('Impressions', 'default'), '']
            : [__('Story', 'default'), __('Placement', 'default'), __('Status', 'default'), __('Remaining', 'default'), __('Impressions', 'default'), __('Ends', 'default'), ''];
        $class = $compact ? 'hw-mono-camp is-compact' : 'hw-mono-camp';
        $html = '<div role="table"><div role="row" class="hw-studio-row hw-mono-tr ' . $class . ' is-head">';
        foreach ($head as $label) {
            $html .= '<span role="columnheader" class="hw-mono-th">' . esc_html($label) . '</span>';
        }
        $html .= '</div>';
        foreach ($campaigns as $campaign) {
            $status = sanitize_key((string) ($campaign['status'] ?? ''));
            $title = (string) ($campaign['story_title'] ?? '');
            $placement = (string) ($campaign['placement_label'] ?? '');
            $tier = (string) ($campaign['tier'] ?? '');
            if ($tier !== '') {
                $placement .= ' · ' . ucfirst($tier);
            }
            $id = (int) ($campaign['id'] ?? 0);
            $html .= '<div role="row" class="hw-studio-row hw-mono-tr ' . $class . '" data-campaign-id="' . esc_attr((string) $id) . '">';
            if ($compact) {
                $cover = function_exists('hw_studio_top_story_cover') ? hw_studio_top_story_cover((int) ($campaign['story_id'] ?? 0)) : '';
                $html .= $cover !== ''
                    ? '<img role="cell" class="hw-mono-cv" src="' . esc_url($cover) . '" alt="">'
                    : '<span role="cell" class="hw-mono-cv"></span>';
                $html .= '<span role="cell"><b>' . esc_html($title) . '</b><em>' . esc_html($placement) . '</em></span>';
                $html .= '<b role="cell">' . esc_html(number_format_i18n((int) ($campaign['gross_embers'] ?? 0))) . '</b>';
                $html .= '<b role="cell">' . esc_html(number_format_i18n((int) ($campaign['remaining_embers'] ?? 0))) . '</b>';
                $html .= '<b role="cell">' . esc_html(number_format_i18n((int) ($campaign['impressions'] ?? 0))) . '</b>';
                $html .= hw_mono_campaign_actions($id, $status);
            } else {
                $html .= '<b role="cell">' . esc_html($title) . '</b>';
                $html .= '<span role="cell">' . esc_html($placement) . '</span>';
                $html .= hw_mono_campaign_chip($status, true);
                $html .= '<b role="cell">' . esc_html(number_format_i18n((int) ($campaign['remaining_embers'] ?? 0))) . '</b>';
                $html .= '<b role="cell">' . esc_html(number_format_i18n((int) ($campaign['impressions'] ?? 0))) . '</b>';
                $end = (string) ($campaign['period_end'] ?? '');
                $html .= '<span role="cell">' . esc_html($end !== '' ? hw_mono_date($end, 'M j') : '—') . '</span>';
                $html .= hw_mono_campaign_actions($id, $status);
            }
            $html .= '</div>';
        }
        return $html . '</div>';
    }
}

if (!function_exists('hw_mono_tip_list')) {
    /**
     * @param list<array<string,mixed>> $tips
     */
    function hw_mono_tip_list(array $tips, bool $with_story): string {
        if ($tips === []) {
            return '<p class="hw-studio-empty">' . esc_html__('No tips yet.', 'default') . '</p>';
        }
        $class = $with_story ? 'hw-mono-tips' : 'hw-mono-tips is-short';
        $html = '<div role="table"><div role="row" class="hw-studio-row hw-mono-tr ' . $class . ' is-head"><span role="columnheader" class="hw-mono-th">' . esc_html__('Date', 'default') . '</span>';
        if ($with_story) {
            $html .= '<span role="columnheader" class="hw-mono-th">' . esc_html__('Story', 'default') . '</span>';
        }
        $html .= '<span role="columnheader" class="hw-mono-th">' . esc_html__('You received', 'default') . '</span></div>';
        foreach ($tips as $tip) {
            $html .= '<div role="row" class="hw-studio-row hw-mono-tr ' . $class . '"><span role="cell">' . esc_html(hw_mono_date((string) ($tip['created_at'] ?? ''))) . '</span>';
            if ($with_story) {
                $story = (string) ($tip['story_title'] ?? '');
                $html .= '<span role="cell">' . esc_html($story !== '' ? $story : '—') . '</span>';
            }
            $html .= '<b role="cell" class="ap-up">+' . esc_html(number_format_i18n((int) ($tip['amount'] ?? 0))) . '</b></div>';
        }
        return $html . '</div>';
    }
}

if (!function_exists('hw_mono_payout_list')) {
    /**
     * @param list<array<string,mixed>> $payouts
     */
    function hw_mono_payout_list(array $payouts, int $cents, int $bps): string {
        if ($payouts === []) {
            return '<p class="hw-studio-empty">' . esc_html__('No cash-outs yet.', 'default') . '</p>';
        }
        $html = '<div role="table"><div role="row" class="hw-studio-row hw-mono-tr hw-mono-pay is-head"><span role="columnheader" class="hw-mono-th">' . esc_html__('Date', 'default') . '</span><span role="columnheader" class="hw-mono-th">' . esc_html__('Embers', 'default') . '</span><span role="columnheader" class="hw-mono-th">' . esc_html__('Transfer estimate', 'default') . '</span></div>';
        foreach ($payouts as $payout) {
            $amount = (int) ($payout['amount'] ?? 0);
            $html .= '<div role="row" class="hw-studio-row hw-mono-tr hw-mono-pay"><b role="cell">' . esc_html(hw_mono_date((string) ($payout['created_at'] ?? ''))) . '</b><b role="cell">' . esc_html(number_format_i18n($amount)) . '</b><b role="cell">' . esc_html(hw_mono_transfer_usd($amount, $cents, $bps)) . '</b></div>';
        }
        return $html . '</div>';
    }
}

if (!function_exists('hw_mono_payout_card')) {
    /**
     * @param array<string,mixed> $ctx
     */
    function hw_mono_payout_card(array $ctx, bool $compact): string {
        $tab_url = $ctx['tab_url'];
        $tools = $compact && is_callable($tab_url) ? hw_mono_link((string) $tab_url('payouts'), __('Payouts', 'default')) : '';
        $html = hw_mono_open(__('Creator payouts', 'default'), $tools);
        $withdraw = (int) $ctx['withdrawable'];
        $cents = (int) $ctx['cents'];
        $bps = (int) $ctx['payout_bps'];
        $min = (int) $ctx['payout_min'];
        $free_min = (int) ($ctx['payout_free_min'] ?? 5000);
        $early_fee_cents = (int) ($ctx['payout_early_fee_cents'] ?? 250);
        $gross_cents = $withdraw * $cents;
        if (function_exists('hw_monetization_payout_net_cents')) {
            $calc = hw_monetization_payout_net_cents($gross_cents, $withdraw);
            $net_cents = (int) $calc['creator'];
            $applied_early = (int) $calc['early_fee_cents'];
        } else {
            $bps_fee = (int) floor(($gross_cents * $bps) / 10000);
            $applied_early = ($withdraw > 0 && $withdraw < $free_min) ? $early_fee_cents : 0;
            $net_cents = max(0, $gross_cents - $bps_fee - $applied_early);
        }
        $html .= '<div class="hw-studio-earn__month"><p class="hw-studio-earn__k">' . esc_html__('Withdrawable', 'default') . '</p><p class="hw-studio-earn__n">' . esc_html(number_format_i18n($withdraw)) . ' <small>' . esc_html__('Embers', 'default') . '</small></p>';
        if ($withdraw > 0) {
            $net_usd = '$' . number_format_i18n($net_cents / 100, 2);
            if ($bps === 0 && $applied_early === 0) {
                $html .= '<p class="hw-studio-earn__ready">' . esc_html(sprintf(
                    /* translators: %s: USD payout amount */
                    __('≈ %s (free monthly payout)', 'default'),
                    $net_usd
                )) . '</p>';
            } elseif ($bps === 0 && $applied_early > 0) {
                $html .= '<p class="hw-studio-earn__ready">' . esc_html(sprintf(
                    /* translators: 1: USD net amount, 2: flat Stripe fee */
                    __('≈ %1$s after %2$s early payout fee', 'default'),
                    $net_usd,
                    '$' . number_format_i18n($applied_early / 100, 2)
                )) . '</p>';
            } else {
                $html .= '<p class="hw-studio-earn__ready">' . esc_html(sprintf(
                    /* translators: %s: USD after the processing fee */
                    __('≈ %s after the processing fee', 'default'),
                    $net_usd
                )) . '</p>';
            }
        }
        $html .= '</div>';
        $on = !empty($ctx['connect_on']);
        $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Stripe Connect', 'default') . '</span><b>' . ($on ? hw_mono_chip(__('Connected', 'default'), 't-strong') : hw_mono_chip(__('Not connected', 'default'), 't-quiet')) . '</b></div>';
        if (!$compact) {
            $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Minimum', 'default') . '</span><b>' . esc_html(number_format_i18n($min) . ' · ' . hw_mono_usd($min, $cents)) . '</b></div>';
            $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Free monthly threshold', 'default') . '</span><b>' . esc_html(number_format_i18n($free_min) . ' · ' . hw_mono_usd($free_min, $cents)) . '</b></div>';
            if ($bps === 0) {
                $fee_label = sprintf(
                    /* translators: %s: flat Stripe early withdrawal fee */
                    __('0%% (%s early fee under $50)', 'default'),
                    '$' . number_format_i18n($early_fee_cents / 100, 2)
                );
            } else {
                $pct = $bps / 100;
                $whole = abs($pct - round($pct)) < 0.05;
                $fee_label = number_format_i18n($whole ? (int) round($pct) : $pct, $whole ? 0 : 1) . '%';
            }
            $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Cash-out fee', 'default') . '</span><b>' . esc_html($fee_label) . '</b></div>';
            $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Rate', 'default') . '</span><b>' . esc_html(sprintf(
                /* translators: %s: cents per Ember */
                __('%s¢ per Ember', 'default'),
                number_format_i18n($cents)
            )) . '</b></div>';
            if ($on) {
                $ready = $withdraw >= $min;
                $html .= '<form class="hw-mono-form" data-hw-mono-payout><label><span>' . esc_html(sprintf(
                    /* translators: %s: minimum Embers */
                    __('Amount (min %s)', 'default'),
                    number_format_i18n($min)
                )) . '</span><input type="number" name="amount" min="' . esc_attr((string) $min) . '" max="' . esc_attr((string) max($min, $withdraw)) . '" step="1" value="' . esc_attr((string) $min) . '"></label>';
                $html .= '<p class="hw-studio-earn__ready" data-hw-mono-fee-preview></p>';
                $html .= '<button type="submit" class="cbtn pri"' . ($ready ? '' : ' disabled') . '>' . esc_html__('Request payout', 'default') . '</button></form>';
            } else {
                $html .= '<button type="button" class="cbtn pri" data-hw-mono-connect ' . (empty($ctx['stripe_live']) ? 'disabled' : '') . '>' . esc_html__('Connect with Stripe', 'default') . '</button>';
                if (empty($ctx['stripe_live'])) {
                    $html .= '<p class="hw-studio-empty">' . esc_html__('Stripe is not configured in this environment.', 'default') . '</p>';
                }
            }
            $html .= '<p class="hw-mono-msg" data-hw-mono-msg hidden></p>';
        } elseif ($on) {
            $href = is_callable($tab_url) ? (string) $tab_url('payouts') : '';
            $html .= '<a class="cbtn pri" href="' . esc_url($href) . '">' . esc_html__('Request payout', 'default') . '</a>';
        } elseif (!$on) {
            $html .= '<button type="button" class="cbtn pri" data-hw-mono-connect ' . (empty($ctx['stripe_live']) ? 'disabled' : '') . '>' . esc_html__('Connect with Stripe', 'default') . '</button>';
        }
        return $html . hw_mono_close();
    }
}
if (!function_exists('hw_mono_panel_earnings')) {
    /**
     * @param array<string,mixed> $ctx
     */
    function hw_mono_panel_earnings(array $ctx): string {
        $earnings = is_array($ctx['earnings']) ? $ctx['earnings'] : [];
        $streams = is_array($earnings['by_stream'] ?? null) ? $earnings['by_stream'] : [];
        $html = '<div class="hw-studio-kpis hw-mono-kpis hw-mono-kpis--3">';
        $html .= hw_mono_kpi('money-bag', number_format_i18n((int) ($earnings['lifetime'] ?? 0)), __('Lifetime earned', 'default'));
        $html .= hw_mono_kpi('fire', number_format_i18n((int) ($earnings['this_month'] ?? 0)), __('This month', 'default'), hw_mono_month_delta((int) ($earnings['this_month'] ?? 0), (int) ($earnings['prev_month'] ?? 0)));
        $html .= hw_mono_kpi('check', number_format_i18n((int) ($earnings['payout_total'] ?? 0)), __('Cashed out', 'default'));
        $html .= '</div>' . hw_mono_chart_block($earnings, false);
        $guide = (string) ($ctx['guide'] ?? '');
        $html .= hw_mono_open(__('Breakdown', 'default'), $guide !== '' ? hw_mono_link($guide, __('Guidebook', 'default')) : '');
        $html .= '<div class="hw-studio-row hw-mono-tr hw-mono-break is-head"><span class="hw-mono-th">' . esc_html__('Source', 'default') . '</span><span class="hw-mono-th">' . esc_html__('Lifetime Embers', 'default') . '</span></div>';
        foreach (['tips' => __('Tips', 'default'), 'jobs' => __('Jobs Board', 'default'), 'gifts' => __('Peer gifts', 'default')] as $key => $label) {
            $html .= '<div class="hw-studio-row hw-mono-tr hw-mono-break"><b>' . esc_html($label) . '</b><b class="ap-up">' . esc_html(number_format_i18n((int) ($streams[$key] ?? 0))) . '</b></div>';
        }
        return $html . hw_mono_close();
    }
}
if (!function_exists('hw_mono_panel_payouts')) {
    /**
     * @param array<string,mixed> $ctx
     */
    function hw_mono_panel_payouts(array $ctx): string {
        $earnings = is_array($ctx['earnings']) ? $ctx['earnings'] : [];
        $html = '<div class="hw-studio-kpis hw-mono-kpis hw-mono-kpis--3">';
        $html .= hw_mono_kpi('check', number_format_i18n((int) $ctx['withdrawable']), __('Withdrawable', 'default'));
        $html .= hw_mono_kpi('money-bag', number_format_i18n((int) ($earnings['payout_total'] ?? 0)), __('Cashed out', 'default'));
        $html .= hw_mono_kpi('fire', number_format_i18n((int) $ctx['payout_min']), __('Min cash-out', 'default'));
        $html .= '</div><div class="hw-studio-grid hw-mono-paygrid">';
        $payouts = is_array($earnings['payouts'] ?? null) ? $earnings['payouts'] : [];
        $html .= hw_mono_open(__('Payout history', 'default'), hw_mono_count(count($payouts), __('Payouts', 'default')));
        $html .= hw_mono_payout_list($payouts, (int) $ctx['cents'], (int) $ctx['payout_bps']);
        $html .= hw_mono_close();
        $html .= hw_mono_payout_card($ctx, false);
        return $html . '</div>';
    }
}

if (!function_exists('hw_mono_panel_tips')) {
    /**
     * @param array<string,mixed> $ctx
     */
    function hw_mono_panel_tips(array $ctx): string {
        $earnings = is_array($ctx['earnings']) ? $ctx['earnings'] : [];
        $buckets = is_array($earnings['month_buckets'] ?? null) ? $earnings['month_buckets'] : [];
        $keep = 100 - (((int) $ctx['tip_bps']) / 100);
        $whole = abs($keep - round($keep)) < 0.05;
        $html = '<div class="hw-studio-kpis hw-mono-kpis hw-mono-kpis--3">';
        $html .= hw_mono_kpi('fire', number_format_i18n((int) ($buckets['tips'] ?? 0)), __('Tips this month', 'default'), hw_mono_month_delta((int) ($buckets['tips'] ?? 0), (int) ($earnings['prev_tips'] ?? 0)));
        $html .= hw_mono_kpi('money-bag', number_format_i18n($whole ? (int) round($keep) : $keep, $whole ? 0 : 1) . '%', __('You keep', 'default'));
        $html .= hw_mono_kpi('link', number_format_i18n((int) $ctx['support_n']) . ' / ' . number_format_i18n((int) $ctx['story_n']), __('Stories with support link', 'default'));
        $html .= '</div><div class="hw-studio-grid">';
        $tips = is_array($earnings['tips'] ?? null) ? $earnings['tips'] : [];
        $html .= hw_mono_open(__('Recent tips', 'default'), hw_mono_count(count($tips), __('Tips', 'default')) . hw_mono_link((string) $ctx['wallet'], __('Wallet', 'default')));
        $html .= hw_mono_tip_list($tips, true);
        $html .= hw_mono_close();
        $stories = is_array($ctx['support']) ? $ctx['support'] : [];
        $manage = (string) ($ctx['stories_url'] ?? '');
        $html .= hw_mono_open(__('Support links', 'default'), hw_mono_count((int) $ctx['support_n'], __('Support links', 'default')) . ($manage !== '' ? hw_mono_link($manage, __('Manage Story', 'default')) : ''));
        if ($stories === []) {
            $html .= '<p class="hw-studio-empty">' . esc_html__('No stories yet.', 'default') . '</p>';
        } else {
            foreach ($stories as $story) {
                if (!is_array($story)) {
                    continue;
                }
                $url = (string) ($story['url'] ?? '');
                $host = $url !== '' ? (string) (wp_parse_url($url, PHP_URL_HOST) ?: $url) : '';
                $cover = (string) ($story['cover'] ?? '');
                $html .= '<div class="hw-studio-row hw-mono-support">';
                $html .= $cover !== '' ? '<img class="hw-mono-cv" src="' . esc_url($cover) . '" alt="">' : '<span class="hw-mono-cv" aria-hidden="true"></span>';
                $html .= '<span><b>' . esc_html((string) ($story['title'] ?? '')) . '</b><em>' . esc_html($host !== '' ? $host : __('No support link', 'default')) . '</em></span>';
                $html .= '<a class="cbtn sm" href="' . esc_url((string) ($story['manage'] ?? '')) . '">' . esc_html($url !== '' ? __('Edit', 'default') : __('Add link', 'default')) . '</a></div>';
            }
        }
        return $html . hw_mono_close() . '</div>';
    }
}

if (!function_exists('hw_mono_panel_paid')) {
    /**
     * @param array<string,mixed> $ctx
     */
    function hw_mono_panel_paid(array $ctx): string {
        $guide = (string) ($ctx['guide'] ?? '');
        $html = '<div class="hw-studio-grid">';
        $html .= hw_mono_open(__('Paid chapters', 'default'), $guide !== '' ? hw_mono_link($guide, __('Guidebook', 'default')) : '');
        $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Paid chapter gating', 'default') . '</span><b>' . (!empty($ctx['paid_on']) ? hw_mono_chip(__('On', 'default'), 't-strong') : hw_mono_chip(__('Off', 'default'), 't-quiet')) . '</b></div>';
        $html .= hw_mono_close();
        $html .= hw_mono_open(__('Gate readiness', 'default'));
        $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Ember packs', 'default') . '<em>' . esc_html__('Stripe Checkout', 'default') . '</em></span><b>' . (!empty($ctx['stripe_live']) ? hw_mono_chip(__('Live', 'default'), 't-strong') : hw_mono_chip(__('Off', 'default'), 't-quiet')) . '</b></div>';
        $published_n = count((array) $ctx['published']);
        $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Your stories eligible', 'default') . '<em>' . esc_html(sprintf(
            /* translators: %s: published story count */
            __('%s published', 'default'),
            number_format_i18n($published_n)
        )) . '</em></span><b>' . esc_html(number_format_i18n($published_n)) . '</b></div>';
        return $html . hw_mono_close() . '</div>' . (function_exists('hw_studio_memberships_panel_html') ? hw_studio_memberships_panel_html($ctx) : '');
    }
}

if (!function_exists('hw_mono_panel_promotions')) {
    /**
     * @param array<string,mixed> $ctx
     */
    function hw_mono_panel_promotions(array $ctx): string {
        $campaigns = is_array($ctx['campaigns']) ? $ctx['campaigns'] : [];
        $live = 0;
        $remaining = 0;
        $lifetime_impr = 0;
        $ids = [];
        foreach ($campaigns as $campaign) {
            if (!is_array($campaign)) {
                continue;
            }
            $status = (string) ($campaign['status'] ?? '');
            if ($status === 'open') {
                $live++;
            }
            if (in_array($status, ['open', 'paused'], true)) {
                $remaining += (int) ($campaign['remaining_embers'] ?? 0);
            }
            $lifetime_impr += (int) ($campaign['impressions'] ?? 0);
            $ids[] = (int) ($campaign['id'] ?? 0);
        }
        $windows = is_array($ctx['impressions']) ? $ctx['impressions'] : null;
        $html = '<div class="hw-studio-kpis hw-mono-kpis hw-mono-kpis--3">';
        $html .= hw_mono_kpi('fire', number_format_i18n($live), __('Live campaigns', 'default'));
        if (is_array($windows)) {
            $html .= hw_mono_kpi('eye', number_format_i18n((int) ($windows['recent'] ?? 0)), __('Impressions · 30d', 'default'), hw_mono_delta((int) ($windows['recent'] ?? 0), (int) ($windows['previous'] ?? 0), __('vs prev 30d', 'default'), __('New this window', 'default')));
        } else {
            $html .= hw_mono_kpi('eye', number_format_i18n($lifetime_impr), __('Impressions', 'default'));
        }
        $html .= hw_mono_kpi('money-bag', number_format_i18n($remaining), __('Remaining budget', 'default'));
        $html .= '</div>';
        $html .= hw_mono_open(__('Your campaigns', 'default'), hw_mono_count(count($campaigns), __('Campaigns', 'default')));
        $html .= hw_mono_campaign_list($campaigns, false);
        $html .= hw_mono_close();
        $html .= '<div class="hw-studio-grid">';
        $html .= hw_mono_open(__('Start a campaign', 'default'));
        $stories = is_array($ctx['published']) ? $ctx['published'] : [];
        $placements = is_array($ctx['placements']) ? $ctx['placements'] : [];
        if ($stories === [] || $placements === []) {
            $html .= '<p class="hw-studio-empty">' . esc_html__('Publish a story before you can buy placement.', 'default') . '</p>';
        } else {
            $html .= '<form class="hw-mono-form" data-hw-mono-campaign><label class="hw-mono-field"><span>' . esc_html__('Story', 'default') . '</span><select name="story_id" required>';
            foreach ($stories as $story) {
                if (!is_array($story)) {
                    continue;
                }
                $html .= '<option value="' . esc_attr((string) ($story['id'] ?? 0)) . '">' . esc_html((string) ($story['title'] ?? '')) . '</option>';
            }
            $html .= '</select></label><label class="hw-mono-field"><span>' . esc_html__('Placement', 'default') . '</span><select name="placement" required data-hw-mono-placement>';
            foreach ($placements as $key => $spec) {
                if (!is_array($spec)) {
                    continue;
                }
                $html .= '<option value="' . esc_attr((string) $key) . '" data-min="' . esc_attr((string) ($spec['min_budget_7d'] ?? 250)) . '">' . esc_html((string) ($spec['label'] ?? $key)) . '</option>';
            }
            $html .= '</select></label><div class="hw-mono-field"><span>' . esc_html__('Duration', 'default') . '</span><div class="lib-seg" role="group" aria-label="' . esc_attr__('Duration', 'default') . '">';
            foreach ([7 => __('7 days', 'default'), 14 => __('14 days', 'default'), 30 => __('30 days', 'default')] as $days => $label) {
                $on = $days === 14;
                $html .= '<button type="button" data-hw-mono-day="' . esc_attr((string) $days) . '" class="' . ($on ? 'on' : '') . '" aria-pressed="' . ($on ? 'true' : 'false') . '">' . esc_html($label) . '</button>';
            }
            $html .= '</div><input type="hidden" name="days" value="14" data-hw-mono-days></div>';
            $html .= '<label class="hw-mono-field"><span>' . esc_html__('Budget (Embers)', 'default') . '</span><input type="number" name="budget" min="1" step="1" value="500" required data-hw-mono-budget></label>';
            $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Platform share', 'default') . ' (<span data-hw-mono-fee-pct></span>)</span><b data-hw-mono-fee-amt>0</b></div>';
            $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Delivery budget', 'default') . '</span><b data-hw-mono-delivery>0</b></div>';
            $html .= '<p class="hw-mono-msg" data-hw-mono-campaign-msg hidden></p>';
            $html .= '<button type="submit" class="cbtn pri">' . hw_mono_icon('fire') . esc_html__('Launch campaign', 'default') . '</button></form>';
        }
        $html .= hw_mono_close();
        $pools = is_array($ctx['pools']) ? $ctx['pools'] : [];
        $html .= hw_mono_open(__('Community hearths', 'default'), hw_mono_count(count($pools), __('Hearths', 'default')));
        if ($pools === []) {
            $html .= '<p class="hw-studio-empty">' . esc_html__('No community hearths yet.', 'default') . '</p>';
        } else {
            foreach ($pools as $pool) {
                if (!is_array($pool)) {
                    continue;
                }
                $cover = function_exists('hw_studio_top_story_cover') ? hw_studio_top_story_cover((int) ($pool['story_id'] ?? 0)) : '';
                $html .= '<div class="hw-studio-row hw-mono-support">';
                $html .= $cover !== '' ? '<img class="hw-mono-cv" src="' . esc_url($cover) . '" alt="">' : '<span class="hw-mono-cv" aria-hidden="true"></span>';
                $html .= '<span><b>' . esc_html((string) ($pool['title'] ?? '')) . '</b><em>' . esc_html(sprintf(
                    /* translators: %s: contributor count */
                    __('%s contributors', 'default'),
                    number_format_i18n((int) ($pool['contributors'] ?? 0))
                )) . '</em></span>';
                $html .= '<b>' . esc_html(number_format_i18n((int) ($pool['remaining_embers'] ?? 0))) . '</b></div>';
            }
        }
        $recs = function_exists('hw_creator_ui_hearth_recs_panel') ? hw_creator_ui_hearth_recs_panel($ctx) : '';
        return $html . hw_mono_close() . '</div>' . $recs;
    }
}

if (!function_exists('hw_author_dashboard_render_monetization')) {
    function hw_author_dashboard_render_monetization(int $user_id = 0): string {
        $user_id = absint($user_id) ?: get_current_user_id();
        $raw_tab = filter_input(INPUT_GET, 'hw_mono_tab');
        $tab = is_string($raw_tab) ? sanitize_key($raw_tab) : 'overview';
        $valid = ['overview', 'earnings', 'payouts', 'tips', 'paid', 'promotions'];
        if (!in_array($tab, $valid, true)) {
            $tab = 'overview';
        }
        $studio = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('monetization')
            : home_url('/studio/');
        $tab_url = static function (string $slug) use ($studio): string {
            return add_query_arg(['hw_dashboard' => 'monetization', 'hw_mono_tab' => $slug], $studio);
        };
        $earnings = hw_author_dashboard_monetization_earnings($user_id);
        $published = hw_author_dashboard_monetization_published_stories($user_id);
        $campaigns = function_exists('hw_ad_campaign_list_for_user') ? hw_ad_campaign_list_for_user($user_id) : [];
        $campaigns = is_array($campaigns) ? $campaigns : [];
        $placements = function_exists('hw_ad_campaign_placements') ? hw_ad_campaign_placements() : [];
        $pools = [];
        if (function_exists('hw_ad_campaign_community_pool')) {
            foreach ($published as $story) {
                $pool = hw_ad_campaign_community_pool((int) $story['id']);
                if ((int) ($pool['budget_embers'] ?? 0) > 0) {
                    $pool['title'] = $story['title'];
                    $pools[] = $pool;
                }
            }
        }
        $ids = [];
        $live = 0;
        foreach ($campaigns as $campaign) {
            if (!is_array($campaign)) {
                continue;
            }
            $ids[] = (int) ($campaign['id'] ?? 0);
            if (($campaign['status'] ?? '') === 'open') {
                $live++;
            }
        }
        $support = [];
        $support_n = 0;
        $owned = function_exists('hw_account_author_story_ids') ? hw_account_author_story_ids($user_id) : array_column($published, 'id');
        foreach ((array) $owned as $sid) {
            $sid = absint($sid);
            if ($sid <= 0) {
                continue;
            }
            $url = function_exists('hw_story_support_url') ? (string) hw_story_support_url($sid) : '';
            if ($url !== '') {
                $support_n++;
            }
            $support[] = [
                'id' => $sid,
                'title' => (string) get_the_title($sid),
                'url' => $url,
                'cover' => function_exists('hw_studio_top_story_cover') ? hw_studio_top_story_cover($sid) : '',
                'manage' => function_exists('hw_author_dashboard_panel_url')
                    ? hw_author_dashboard_panel_url('manage', ['story_id' => $sid])
                    : '',
                'has' => $url !== '' ? 1 : 0,
            ];
        }
        usort($support, static function (array $a, array $b): int {
            return ((int) $b['has']) <=> ((int) $a['has']);
        });
        if (count($support) > 24) {
            $support = array_slice($support, 0, 24);
        }
        $connect = function_exists('hw_stripe_connect_status_summary')
            ? hw_stripe_connect_status_summary($user_id)
            : ['onboarded' => false];
        $ctx = [
            'earnings' => $earnings,
            'published' => $published,
            'campaigns' => $campaigns,
            'placements' => is_array($placements) ? $placements : [],
            'pools' => $pools,
            'impressions' => function_exists('hw_author_dashboard_monetization_impression_windows')
                ? hw_author_dashboard_monetization_impression_windows($ids)
                : null,
            'fees' => hw_author_dashboard_monetization_fee_rows(),
            'tab_url' => $tab_url,
            'wallet' => home_url('/wallet/'),
            'guide' => function_exists('hw_guidebook_topic_url') ? hw_guidebook_topic_url('supporting-authors') : '',
            'stories_url' => function_exists('hw_author_dashboard_panel_url') ? hw_author_dashboard_panel_url('stories') : '',
            'withdrawable' => function_exists('hw_stripe_withdrawable_embers') ? (int) hw_stripe_withdrawable_embers($user_id) : (function_exists('hw_embers_balance') ? (int) hw_embers_balance($user_id) : 0),
            'wisps' => function_exists('hw_wisps_balance') ? (int) hw_wisps_balance($user_id) : 0,
            'payout_min' => function_exists('hw_stripe_payout_min_embers') ? (int) hw_stripe_payout_min_embers($user_id) : 2000,
            'payout_free_min' => function_exists('hw_stripe_payout_free_monthly_min_embers') ? (int) hw_stripe_payout_free_monthly_min_embers($user_id) : 5000,
            'payout_early_fee_cents' => function_exists('hw_stripe_payout_early_fee_cents') ? (int) hw_stripe_payout_early_fee_cents($user_id) : 250,
            'payout_bps' => function_exists('hw_monetization_fee_bps_payout') ? (int) hw_monetization_fee_bps_payout() : 0,
            'tip_bps' => function_exists('hw_monetization_fee_bps_tips') ? (int) hw_monetization_fee_bps_tips() : 1000,
            'ads_bps' => function_exists('hw_monetization_fee_bps_ads') ? (int) hw_monetization_fee_bps_ads() : 3000,
            'cents' => max(1, (int) apply_filters('hw_stripe_cents_per_ember', 1, $user_id)),
            'stripe_live' => function_exists('hw_monetization_stripe_configured') && hw_monetization_stripe_configured(),
            'connect_on' => !empty($connect['onboarded']),
            'premium' => function_exists('hw_user_has_author_premium') && hw_user_has_author_premium($user_id),
            'paid_on' => function_exists('hw_paid_chapters_enabled') && hw_paid_chapters_enabled(),
            'support' => $support,
            'support_n' => $support_n,
            'story_n' => count((array) $owned),
        ];
        $labels = [
            'overview' => __('Overview', 'default'),
            'earnings' => __('Earnings', 'default'),
            'payouts' => __('Payouts', 'default'),
            'tips' => __('Tips', 'default'),
            'paid' => __('Paid chapters', 'default'),
            'promotions' => __('Promotions', 'default'),
        ];
        $wallet = (string) $ctx['wallet'];
        $buy = $wallet . '#buy';
        ob_start();
        ?>
        <section
            class="hw-mono"
            data-hw-studio-mono
            data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
            data-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>"
            data-stripe-live="<?php echo !empty($ctx['stripe_live']) ? '1' : '0'; ?>"
            data-payout-bps="<?php echo esc_attr((string) $ctx['payout_bps']); ?>"
            data-payout-free-min="<?php echo esc_attr((string) $ctx['payout_free_min']); ?>"
            data-payout-early-fee-cents="<?php echo esc_attr((string) $ctx['payout_early_fee_cents']); ?>"
            data-ads-bps="<?php echo esc_attr((string) $ctx['ads_bps']); ?>"
            data-ember-cents="<?php echo esc_attr((string) $ctx['cents']); ?>"
        >
            <div data-hw-studio-actions>
                <a class="cbtn" href="<?php echo esc_url($wallet); ?>"><?php echo hw_mono_icon('money-bag'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e('Open Wallet', 'default'); ?></a>
                <?php if ($tab === 'overview') : ?>
                    <a class="cbtn pri" href="<?php echo esc_url($tab_url('promotions')); ?>"><?php echo hw_mono_icon('plus'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e('Start a campaign', 'default'); ?></a>
                <?php else : ?>
                    <a class="cbtn pri" href="<?php echo esc_url($buy); ?>"><?php echo hw_mono_icon('plus'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e('Buy Embers', 'default'); ?></a>
                <?php endif; ?>
            </div>
            <nav class="lib-tabs hw-mono-tabs" aria-label="<?php esc_attr_e('Monetization sections', 'default'); ?>">
                <?php foreach ($labels as $slug => $label) : ?>
                    <a class="lib-tab<?php echo $tab === $slug ? ' on is-active' : ''; ?>" href="<?php echo esc_url($tab_url($slug)); ?>" <?php echo $tab === $slug ? 'aria-current="page"' : ''; ?>>
                        <span class="lt"><?php echo esc_html($label); ?></span>
                        <?php if ($slug === 'promotions' && $live > 0) : ?>
                            <span class="ln"><?php echo esc_html(number_format_i18n($live)); ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <p class="hw-mono-policy" role="note"><strong><?php esc_html_e('Fan fiction', 'default'); ?></strong> <?php esc_html_e('Fan fiction is excluded from HearthWrite’s monetization scheme because authors do not hold full commercial rights to the material.', 'default'); ?></p>
            <?php
            if ($tab === 'earnings') {
                echo hw_mono_panel_earnings($ctx); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            } elseif ($tab === 'payouts') {
                echo hw_mono_panel_payouts($ctx); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            } elseif ($tab === 'tips') {
                echo hw_mono_panel_tips($ctx); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            } elseif ($tab === 'paid') {
                echo hw_mono_panel_paid($ctx); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            } elseif ($tab === 'promotions') {
                echo hw_mono_panel_promotions($ctx); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            } else {
                echo hw_mono_panel_overview($ctx); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
            ?>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
