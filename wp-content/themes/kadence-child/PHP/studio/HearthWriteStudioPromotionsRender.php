<?php
/**
 * Split Studio Monetization panels: Promotions (upgraded self-serve creative studio,
 * live PromoCard preview, CPM estimator, CTR/Clicks/Follows/Ch.1 table) and
 * dedicated Author Cosmetics (70/30) tab.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_mono_campaign_list')) {
    /**
     * Semantic HTML table so headers and cells align 100% on both Overview and Promotions.
     *
     * @param list<array<string,mixed>> $campaigns
     */
    function hw_mono_campaign_list(array $campaigns, bool $compact): string {
        if ($campaigns === []) {
            return '<p class="hw-studio-empty">' . esc_html__('No campaigns yet.', 'default') . '</p>';
        }
        $table_class = $compact ? 'hw-mono-table hw-mono-table--camp-compact' : 'hw-mono-table hw-mono-table--camp-full';
        $html = '<div class="hw-mono-table-wrap"><table class="' . esc_attr($table_class) . '"><thead><tr>';
        if ($compact) {
            $html .= '<th scope="col">' . esc_html__('Story', 'default') . '</th>';
            $html .= '<th scope="col" class="is-num">' . esc_html__('Budget', 'default') . '</th>';
            $html .= '<th scope="col" class="is-num">' . esc_html__('Remaining', 'default') . '</th>';
            $html .= '<th scope="col" class="is-num">' . esc_html__('Impr.', 'default') . '</th>';
            $html .= '<th scope="col" class="is-acts"><span class="screen-reader-text">' . esc_html__('Actions', 'default') . '</span></th>';
        } else {
            $html .= '<th scope="col">' . esc_html__('Story', 'default') . '</th>';
            $html .= '<th scope="col">' . esc_html__('Placement', 'default') . '</th>';
            $html .= '<th scope="col">' . esc_html__('Status', 'default') . '</th>';
            $html .= '<th scope="col" class="is-num">' . esc_html__('Remaining', 'default') . '</th>';
            $html .= '<th scope="col" class="is-num">' . esc_html__('Impr.', 'default') . '</th>';
            $html .= '<th scope="col" class="is-num">' . esc_html__('Clicks · CTR', 'default') . '</th>';
            $html .= '<th scope="col" class="is-num">' . esc_html__('Follows · Ch.1', 'default') . '</th>';
            $html .= '<th scope="col" class="is-num">' . esc_html__('Ends', 'default') . '</th>';
            $html .= '<th scope="col" class="is-acts">' . esc_html__('Actions', 'default') . '</th>';
        }
        $html .= '</tr></thead><tbody>';

        foreach ($campaigns as $campaign) {
            $status = sanitize_key((string) ($campaign['status'] ?? ''));
            $title = (string) ($campaign['story_title'] ?? '');
            $hook = trim((string) ($campaign['hook'] ?? ''));
            $placement = (string) ($campaign['placement_label'] ?? '');
            $tier = (string) ($campaign['tier'] ?? '');
            if ($tier !== '') {
                $placement .= ' · ' . ucfirst($tier);
            }
            $id = (int) ($campaign['id'] ?? 0);
            $roi = function_exists('hw_ad_campaign_roi_metrics') ? hw_ad_campaign_roi_metrics($id) : null;
            $impr = (int) ($campaign['impressions'] ?? 0);
            $clicks = is_array($roi) && isset($roi['clicks']) ? (int) $roi['clicks'] : (int) ($campaign['clicks'] ?? 0);
            $ctr = is_array($roi) && isset($roi['ctr'])
                ? (float) $roi['ctr']
                : (isset($campaign['ctr']) ? (float) $campaign['ctr'] : ($impr > 0 ? round(($clicks / $impr) * 100, 2) : 0.0));
            $follows = is_array($roi) && isset($roi['attributed_follows'])
                ? (int) $roi['attributed_follows']
                : (int) ($campaign['attributed_follows'] ?? 0);
            $reads = is_array($roi) && isset($roi['attributed_opens'])
                ? (int) $roi['attributed_opens']
                : (int) ($campaign['attributed_reads'] ?? 0);
            $spent = max(0, (int) ($campaign['gross_embers'] ?? 0) - (int) ($campaign['remaining_embers'] ?? 0));
            $cpf = is_array($roi) && isset($roi['cost_per_follow_embers'])
                ? (float) $roi['cost_per_follow_embers']
                : ($follows > 0 && $spent > 0 ? round($spent / $follows, 1) : 0.0);

            $html .= '<tr data-campaign-id="' . esc_attr((string) $id) . '">';
            if ($compact) {
                $cover = function_exists('hw_studio_top_story_cover') ? hw_studio_top_story_cover((int) ($campaign['story_id'] ?? 0)) : '';
                $html .= '<td><div class="hw-mono-story-cell">';
                $html .= $cover !== ''
                    ? '<img class="hw-mono-cv" src="' . esc_url($cover) . '" alt="">'
                    : '<span class="hw-mono-cv" aria-hidden="true"></span>';
                $html .= '<span class="hw-mono-story-cell__txt"><strong>' . esc_html($title) . '</strong><em>' . esc_html($placement) . '</em></span></div></td>';
                $html .= '<td class="is-num"><strong>' . esc_html(number_format_i18n((int) ($campaign['gross_embers'] ?? 0))) . '</strong></td>';
                $html .= '<td class="is-num"><strong>' . esc_html(number_format_i18n((int) ($campaign['remaining_embers'] ?? 0))) . '</strong></td>';
                $html .= '<td class="is-num"><strong>' . esc_html(number_format_i18n($impr)) . '</strong></td>';
                $html .= '<td class="is-acts">' . hw_mono_campaign_actions($id, $status) . '</td>';
            } else {
                $html .= '<td><div class="hw-mono-story-cell__txt"><strong>' . esc_html($title) . '</strong>' . ($hook !== '' ? '<em>' . esc_html($hook) . '</em>' : '') . '</div></td>';
                $html .= '<td>' . esc_html($placement) . '</td>';
                $html .= '<td>' . hw_mono_campaign_chip($status, false) . '</td>';
                $html .= '<td class="is-num"><strong>' . esc_html(number_format_i18n((int) ($campaign['remaining_embers'] ?? 0))) . '</strong></td>';
                $html .= '<td class="is-num"><strong>' . esc_html(number_format_i18n($impr)) . '</strong></td>';
                $html .= '<td class="is-num"><strong>' . esc_html(number_format_i18n($clicks)) . '</strong><em>' . esc_html(number_format_i18n($ctr, 1) . '% CTR') . '</em></td>';
                $follow_sub = $cpf > 0
                    ? sprintf(__('%1$s Ch.1 · %2$s EMB/f', 'default'), number_format_i18n($reads), number_format_i18n($cpf, 1))
                    : sprintf(__('%s Ch.1', 'default'), number_format_i18n($reads));
                $html .= '<td class="is-num"><strong>' . esc_html(number_format_i18n($follows)) . '</strong><em>' . esc_html($follow_sub) . '</em></td>';
                $end = (string) ($campaign['period_end'] ?? '');
                $html .= '<td class="is-num">' . esc_html($end !== '' ? hw_mono_date($end, 'M j') : '—') . '</td>';
                $acts = hw_mono_campaign_actions($id, $status);
                $can_topup = in_array($status, ['open', 'paused', 'scheduled'], true)
                    || ($status === 'spent' && ($end === '' || strtotime($end . ' UTC') > time()));
                if ($can_topup) {
                    $topup_btn = '<button type="button" class="cbtn sm" data-hw-mono-campaign-topup="' . esc_attr((string) $id) . '">' . esc_html__('Top up', 'default') . '</button>';
                    $acts = str_replace('</span>', $topup_btn . '</span>', $acts);
                }
                $html .= '<td class="is-acts">' . $acts . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</tbody></table></div>';
    }
}

if (!function_exists('hw_mono_boosts_table')) {
    /**
     * Dedicated Boosts & Community Pools table for Studio -> Promotions.
     *
     * @param list<array<string,mixed>> $pools
     */
    function hw_mono_boosts_table(array $pools): string {
        if ($pools === []) {
            return '<p class="hw-studio-empty">' . esc_html__('No active boosts yet.', 'default') . '</p>';
        }
        $html = '<div class="hw-mono-table-wrap"><table class="hw-mono-table hw-mono-table--boosts"><thead><tr>';
        $html .= '<th scope="col">' . esc_html__('Story', 'default') . '</th>';
        $html .= '<th scope="col">' . esc_html__('Boost type', 'default') . '</th>';
        $html .= '<th scope="col" class="is-num">' . esc_html__('Pooled', 'default') . '</th>';
        $html .= '<th scope="col" class="is-num">' . esc_html__('Remaining', 'default') . '</th>';
        $html .= '<th scope="col" class="is-num">' . esc_html__('Supporters', 'default') . '</th>';
        $html .= '<th scope="col">' . esc_html__('Status', 'default') . '</th>';
        $html .= '</tr></thead><tbody>';
        foreach ($pools as $pool) {
            if (!is_array($pool)) {
                continue;
            }
            $sid = (int) ($pool['story_id'] ?? 0);
            $cover = $sid > 0 && function_exists('hw_studio_top_story_cover') ? hw_studio_top_story_cover($sid) : '';
            $type_label = !empty($pool['boost_type']) ? (string) $pool['boost_type'] : __('Community Hearth', 'default');
            $status = sanitize_key((string) ($pool['status'] ?? 'active'));
            $chip = $status === 'active' || $status === 'open'
                ? hw_mono_chip(__('Active', 'default'), 't-strong')
                : hw_mono_chip(ucfirst($status !== '' ? $status : 'Ended'), 't-quiet');
            $html .= '<tr>';
            $html .= '<td><div class="hw-mono-story-cell">';
            $html .= $cover !== ''
                ? '<img class="hw-mono-cv" src="' . esc_url($cover) . '" alt="">'
                : '<span class="hw-mono-cv" aria-hidden="true"></span>';
            $html .= '<span class="hw-mono-story-cell__txt"><strong>' . esc_html((string) ($pool['title'] ?? '')) . '</strong></span></div></td>';
            $html .= '<td>' . esc_html($type_label) . '</td>';
            $html .= '<td class="is-num"><strong>' . esc_html(number_format_i18n((int) ($pool['budget_embers'] ?? 0))) . '</strong></td>';
            $html .= '<td class="is-num"><strong>' . esc_html(number_format_i18n((int) ($pool['remaining_embers'] ?? 0))) . '</strong></td>';
            $html .= '<td class="is-num">' . esc_html(number_format_i18n((int) ($pool['contributors'] ?? 0))) . '</td>';
            $html .= '<td>' . $chip . '</td>';
            $html .= '</tr>';
        }
        return $html . '</tbody></table></div>';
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
        $total_clicks = 0;
        $total_follows = 0;
        foreach ($campaigns as $campaign) {
            if (!is_array($campaign)) {
                continue;
            }
            $status = (string) ($campaign['status'] ?? '');
            if ($status === 'open' || $status === 'scheduled') {
                $live++;
            }
            if (in_array($status, ['open', 'paused', 'scheduled'], true)) {
                $remaining += (int) ($campaign['remaining_embers'] ?? 0);
            }
            $lifetime_impr += (int) ($campaign['impressions'] ?? 0);
            $total_clicks += (int) ($campaign['clicks'] ?? 0);
            $total_follows += (int) ($campaign['attributed_follows'] ?? 0);
        }
        $avg_ctr = $lifetime_impr > 0 ? round(($total_clicks / $lifetime_impr) * 100, 2) : 0.0;
        $windows = is_array($ctx['impressions']) ? $ctx['impressions'] : null;
        $html = '<div class="hw-studio-kpis hw-mono-kpis hw-mono-kpis--4">';
        $html .= hw_mono_kpi('fire', number_format_i18n($live), __('Live / scheduled', 'default'));
        if (is_array($windows)) {
            $html .= hw_mono_kpi('eye', number_format_i18n((int) ($windows['recent'] ?? 0)), __('Viewable impr. · 30d', 'default'), hw_mono_delta((int) ($windows['recent'] ?? 0), (int) ($windows['previous'] ?? 0), __('vs prev 30d', 'default'), __('New this window', 'default')));
        } else {
            $html .= hw_mono_kpi('eye', number_format_i18n($lifetime_impr), __('Viewable impressions', 'default'));
        }
        $html .= hw_mono_kpi('link', number_format_i18n($total_clicks) . ' · ' . number_format_i18n($avg_ctr, 1) . '%', __('Clicks & CTR', 'default'), $total_follows > 0 ? '<em class="hw-mono-delta ap-up">+' . esc_html(number_format_i18n($total_follows)) . ' ' . esc_html__('follows', 'default') . '</em>' : '');
        $html .= hw_mono_kpi('money-bag', number_format_i18n($remaining), __('Remaining budget', 'default'));
        $html .= '</div>';

        $html .= hw_mono_open(__('Your campaigns', 'default'), hw_mono_count(count($campaigns), __('Campaigns', 'default')));
        $html .= hw_mono_campaign_list($campaigns, false);
        $html .= hw_mono_close();

        $html .= '<div class="hw-studio-grid hw-mono-promo-grid">';
        $html .= hw_mono_open(__('Start a campaign', 'default'));
        $stories = is_array($ctx['published']) ? $ctx['published'] : [];
        $placements = is_array($ctx['placements']) ? $ctx['placements'] : [];
        $has_ap = !empty($ctx['premium']);
        $uid = get_current_user_id();
        $default_cpm = [
            'in_feed_card' => 220,
            'genre_rail' => 280,
            'search_boost' => 150,
            'homepage_featured' => 500,
        ];
        if ($stories === [] || $placements === []) {
            $html .= '<p class="hw-studio-empty">' . esc_html__('Publish an eligible story before you can buy placement.', 'default') . '</p>';
        } else {
            $html .= '<form class="hw-mono-form hw-mono-desk-form" data-hw-mono-campaign>';
            $html .= '<div class="hw-mono-fields-2">';
            $html .= '<label class="hw-mono-field"><span>' . esc_html__('Story', 'default') . '</span><select name="story_id" required data-hw-mono-story>';
            foreach ($stories as $story) {
                if (!is_array($story)) {
                    continue;
                }
                $html .= '<option value="' . esc_attr((string) ($story['id'] ?? 0)) . '"'
                    . ' data-title="' . esc_attr((string) ($story['title'] ?? '')) . '"'
                    . ' data-cover="' . esc_url((string) ($story['cover'] ?? '')) . '"'
                    . ' data-excerpt="' . esc_attr((string) ($story['excerpt'] ?? '')) . '"'
                    . ' data-author="' . esc_attr((string) ($story['author'] ?? '')) . '"'
                    . ' data-genre="' . esc_attr((string) ($story['genre'] ?? '')) . '">'
                    . esc_html((string) ($story['title'] ?? ''))
                    . '</option>';
            }
            $html .= '</select></label>';

            $html .= '<label class="hw-mono-field"><span>' . esc_html__('Scheduled start', 'default') . '</span>'
                . '<input type="datetime-local" name="start_at" data-hw-mono-start-at></label>';
            $html .= '</div>';

            $html .= '<div class="hw-mono-field"><span>' . esc_html__('Placement', 'default') . '</span>';
            $html .= '<div class="hw-mono-tier-grid" role="radiogroup" aria-label="' . esc_attr__('Placement', 'default') . '">';
            $p_idx = 0;
            $select_opts = '';
            foreach ($placements as $key => $spec) {
                if (!is_array($spec)) {
                    continue;
                }
                $base_cpm = (int) ($spec['cpm_embers'] ?? ($default_cpm[$key] ?? 220));
                $eff_cpm = function_exists('hw_ad_campaign_effective_cpm')
                    ? hw_ad_campaign_effective_cpm($base_cpm, $uid)
                    : ($has_ap ? max(1, (int) round($base_cpm * 0.90)) : $base_cpm);
                $badge_label = $key === 'homepage_featured' ? __('Featured', 'default') : __('Promoted story', 'default');
                $label_txt = (string) ($spec['label'] ?? $key);
                $is_first = ($p_idx === 0);
                $p_idx++;
                $html .= '<button type="button" class="hw-mono-tier-card' . ($is_first ? ' is-selected' : '') . '" role="radio" aria-checked="' . ($is_first ? 'true' : 'false') . '" data-hw-mono-tier="' . esc_attr((string) $key) . '">'
                    . '<strong>' . esc_html($label_txt) . '</strong>'
                    . '<span class="hw-mono-tier-card__cpm">' . esc_html(sprintf(__('%s EMB / 1k', 'default'), number_format_i18n($eff_cpm))) . '</span>'
                    . '</button>';
                $select_opts .= '<option value="' . esc_attr((string) $key) . '"'
                    . ' data-min="' . esc_attr((string) ($spec['min_budget_7d'] ?? 250)) . '"'
                    . ' data-cpm="' . esc_attr((string) $base_cpm) . '"'
                    . ' data-effective-cpm="' . esc_attr((string) $eff_cpm) . '"'
                    . ' data-badge="' . esc_attr($badge_label) . '"'
                    . selected($is_first, true, false) . '>'
                    . esc_html($label_txt)
                    . '</option>';
            }
            $html .= '</div>';
            $html .= '<select name="placement" required data-hw-mono-placement hidden aria-hidden="true" tabindex="-1">' . $select_opts . '</select>';
            $html .= '</div>';

            $html .= '<label class="hw-mono-field"><span>' . esc_html__('Ad pitch', 'default') . '</span>'
                . '<input type="text" name="hook" maxlength="140" placeholder="' . esc_attr__('Optional 1-line hook…', 'default') . '" data-hw-mono-hook></label>';

            $html .= '<div class="hw-mono-fields-2">';
            $html .= '<label class="hw-mono-field"><span>' . esc_html__('Budget (Embers)', 'default') . '</span>'
                . '<input type="number" name="budget" min="1" step="1" value="500" required data-hw-mono-budget></label>';

            $html .= '<div class="hw-mono-field"><span>' . esc_html__('Duration', 'default') . '</span><div class="lib-seg hw-mono-dur-seg" role="group" aria-label="' . esc_attr__('Duration', 'default') . '">';
            foreach ([7 => __('7d', 'default'), 14 => __('14d', 'default'), 30 => __('30d', 'default')] as $days => $label) {
                $on = $days === 14;
                $html .= '<button type="button" data-hw-mono-day="' . esc_attr((string) $days) . '" class="' . ($on ? 'on' : '') . '" aria-pressed="' . ($on ? 'true' : 'false') . '">' . esc_html($label) . '</button>';
            }
            $html .= '</div><input type="hidden" name="days" value="14" data-hw-mono-days></div>';
            $html .= '</div>';

            $html .= '<div class="hw-mono-summary-well">';
            $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Platform share', 'default') . ' (<span data-hw-mono-fee-pct></span>)</span><b data-hw-mono-fee-amt>0</b></div>';
            $html .= '<div class="hw-studio-earn__row"><span>' . esc_html__('Delivery budget', 'default') . '</span><b data-hw-mono-delivery>0</b></div>';
            $html .= '<div class="hw-studio-earn__row hw-mono-est-row"><span>' . esc_html__('Est. viewable impressions', 'default')
                . ($has_ap
                    ? ' <em class="ap-up">' . esc_html__('10% Author Premium discount', 'default') . '</em>'
                    : '')
                . '</span><b data-hw-mono-est-impr>0</b></div>';
            $html .= '</div>';

            $html .= '<p class="hw-mono-msg" data-hw-mono-campaign-msg hidden></p>';
            $html .= '<button type="submit" class="cbtn pri">' . hw_mono_icon('fire') . esc_html__('Start campaign', 'default') . '</button></form>';
        }
        $html .= hw_mono_close();

        $html .= '<div class="hw-studio-col hw-mono-promo-side">';
        if ($stories !== []) {
            $first_story = is_array($stories[0] ?? null) ? $stories[0] : ['title' => '', 'cover' => '', 'excerpt' => '', 'author' => '', 'genre' => ''];
            $first_cover = (string) ($first_story['cover'] ?? '');
            $first_title = (string) ($first_story['title'] ?? '');
            $first_author = (string) ($first_story['author'] ?? '');
            $first_genre = (string) ($first_story['genre'] ?? '');
            $mode_tools = '<div class="lib-seg hw-mono-pv-modes" role="group" aria-label="' . esc_attr__('Preview mode', 'default') . '">'
                . '<button type="button" class="on" data-hw-mono-pv-mode="dark" aria-pressed="true">' . esc_html__('Dark', 'default') . '</button>'
                . '<button type="button" data-hw-mono-pv-mode="light" aria-pressed="false">' . esc_html__('Light', 'default') . '</button>'
                . '<button type="button" data-hw-mono-pv-mode="mobile" aria-pressed="false">' . esc_html__('Mobile', 'default') . '</button>'
                . '</div>';
            $html .= hw_mono_open(__('Live PromoCard preview', 'default'), $mode_tools);
            $html .= '<div class="hw-mono-pv-stage" data-hw-mono-pv-stage data-mode="dark">';
            $html .= '<article class="hw-mono-pv-card">';
            $html .= '<span class="hw-mono-pv-card__badge" data-hw-mono-pv-badge>' . esc_html__('Promoted story', 'default') . '</span>';
            $html .= '<div class="hw-mono-pv-card__cover' . ($first_cover === '' ? ' is-cloth' : '') . '" data-hw-mono-pv-cover>';
            $html .= '<img class="hw-mono-pv-card__img" data-hw-mono-pv-img src="' . esc_url($first_cover) . '" alt=""' . ($first_cover === '' ? ' hidden' : '') . '>';
            $html .= '<span class="hw-mono-pv-card__cloth" data-hw-mono-pv-cloth' . ($first_cover !== '' ? ' hidden' : '') . '>'
                . '<strong data-hw-mono-pv-cloth-title>' . esc_html($first_title) . '</strong>'
                . '<em data-hw-mono-pv-cloth-author>' . esc_html($first_author) . '</em>'
                . '</span>';
            $html .= '</div>';
            $html .= '<div class="hw-mono-pv-card__body">';
            $html .= '<strong class="hw-mono-pv-card__title" data-hw-mono-pv-title>' . esc_html($first_title) . '</strong>';
            $html .= '<div class="hw-mono-pv-card__meta">';
            $html .= '<span class="hw-mono-pv-card__byline" data-hw-mono-pv-byline' . ($first_author === '' ? ' hidden' : '') . '>' . esc_html($first_author) . '</span>';
            $html .= '<span class="hw-mono-pv-card__genre" data-hw-mono-pv-genre' . ($first_genre === '' ? ' hidden' : '') . '>' . esc_html($first_genre) . '</span>';
            $html .= '</div>';
            $html .= '<p class="hw-mono-pv-card__hook" data-hw-mono-pv-hook>' . esc_html((string) ($first_story['excerpt'] ?? '')) . '</p>';
            $html .= '<span class="hw-mono-pv-card__cta">' . esc_html__('Read now', 'default') . '</span>';
            $html .= '</div></article></div>';
            $html .= hw_mono_close();
        }
        $html .= '</div></div>';

        $pools = is_array($ctx['pools']) ? $ctx['pools'] : [];
        $html .= hw_mono_open(__('Boosts & Community Pools', 'default'), hw_mono_count(count($pools), __('Boosts & Pools', 'default')));
        $html .= hw_mono_boosts_table($pools);
        $html .= hw_mono_close();

        $recs = function_exists('hw_creator_ui_hearth_recs_panel') ? hw_creator_ui_hearth_recs_panel($ctx) : '';
        return $html . $recs;
    }
}

if (!function_exists('hw_mono_panel_cosmetics')) {
    /**
     * Dedicated Studio -> Monetization -> Cosmetics tab (70/30 Author Cosmetics).
     *
     * @param array<string,mixed> $ctx
     */
    function hw_mono_panel_cosmetics(array $ctx): string {
        $earnings = is_array($ctx['earnings']) ? $ctx['earnings'] : [];
        $streams = is_array($earnings['by_stream'] ?? null) ? $earnings['by_stream'] : [];
        $cos_earned = (int) ($streams['cosmetics'] ?? 0);
        $html = '<div class="hw-studio-kpis hw-mono-kpis hw-mono-kpis--3">';
        $html .= hw_mono_kpi('money-bag', number_format_i18n($cos_earned), __('Cosmetics earned', 'default'));
        $html .= hw_mono_kpi('fire', '70%', __('Creator share', 'default'));
        $html .= hw_mono_kpi('check', !empty($ctx['premium']) ? __('1 Active Slot', 'default') : __('Locked', 'default'), __('Author Premium slot', 'default'));
        $html .= '</div>';
        if (function_exists('hw_studio_author_cosmetic_slot_html')) {
            $html .= hw_studio_author_cosmetic_slot_html($ctx);
        }
        return $html;
    }
}

if (!function_exists('hw_studio_author_cosmetic_slot_html')) {
    /**
     * Studio -> Monetization -> Cosmetics panel (Author Premium, 1 active slot, 70/30).
     *
     * @param array<string,mixed> $ctx
     */
    function hw_studio_author_cosmetic_slot_html(array $ctx): string {
        $uid = get_current_user_id();
        if (!function_exists('hw_mono_open') || !function_exists('hw_mono_close') || !function_exists('hw_author_cosmetic_get_slot')) {
            return '';
        }
        $has_ap = function_exists('hw_user_has_author_premium') && hw_user_has_author_premium($uid);
        $slot = hw_author_cosmetic_get_slot($uid);
        $stories = is_array($ctx['published'] ?? null) ? $ctx['published'] : [];
        $avatar = (string) get_avatar_url($uid, ['size' => 96]);
        $user_obj = get_userdata($uid);
        $display_name = $user_obj instanceof WP_User ? (string) $user_obj->display_name : __('Author', 'default');
        $slot_status = is_array($slot) ? (string) ($slot['meta']['approval_status'] ?? (!empty($slot['is_active']) ? 'approved' : '')) : '';
        $has_open_slot = is_array($slot) && (!empty($slot['is_active']) || $slot_status === 'pending');

        ob_start();
        echo hw_mono_open(__('Story Cosmetic Slot (70% Creator Share)', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        if (!$has_ap) :
            ?>
            <p class="hw-studio-empty"><?php esc_html_e('Author Premium unlocks 1 active Story Cosmetic slot (70% creator share, shown in the Cosmetics Shop and on your Story Page).', 'default'); ?></p>
            <a class="cbtn pri sm" href="<?php echo esc_url(home_url('/premium/')); ?>"><?php esc_html_e('Upgrade to Author Premium', 'default'); ?></a>
            <?php
        elseif ($has_open_slot) :
            $slot_id = (int) ($slot['id'] ?? 0);
            $slot_cat = hw_author_cosmetic_normalize_category((string) ($slot['category'] ?? 'avatar_frame'));
            $slot_img = (string) ($slot['asset_url'] ?? ($slot['meta']['image_url'] ?? ''));
            $sales = hw_author_cosmetic_sales_count($slot_id);
            $split = hw_author_cosmetic_split((int) ($slot['price'] ?? 300));
            $status_label = !empty($slot['is_active']) ? __('Live in Shop & Story Page', 'default') : __('Pending admin review', 'default');
            ?>
            <div class="hw-mono-cos-active" data-hw-author-cosmetic-manage data-item-id="<?php echo esc_attr((string) $slot_id); ?>">
                <div class="hw-mono-cos-preview" data-hw-cos-preview data-category="<?php echo esc_attr($slot_cat); ?>">
                    <div class="hw-mono-cos-preview__stage">
                        <?php if ($slot_cat === 'avatar_frame') : ?>
                            <span class="hw-mono-cos-preview__av">
                                <img src="<?php echo esc_url($avatar); ?>" alt="" width="68" height="68" />
                                <?php if ($slot_img !== '') : ?><img class="hw-mono-cos-preview__frame" src="<?php echo esc_url($slot_img); ?>" alt="" /><?php endif; ?>
                            </span>
                        <?php elseif ($slot_cat === 'profile_backdrop' && $slot_img !== '') : ?>
                            <img class="hw-mono-cos-preview__bg" src="<?php echo esc_url($slot_img); ?>" alt="" />
                        <?php elseif ($slot_img !== '') : ?>
                            <img class="hw-mono-cos-preview__badge" src="<?php echo esc_url($slot_img); ?>" alt="" width="56" height="56" />
                        <?php else : ?>
                            <span class="hw-mono-cos-preview__name"><?php echo esc_html($display_name); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="hw-mono-cos-preview__meta">
                        <strong><?php echo esc_html((string) ($slot['name'] ?? '')); ?></strong>
                        <span><?php echo esc_html($status_label . ' · ' . number_format_i18n((int) ($slot['price'] ?? 0)) . ' Embers'); ?></span>
                        <small><?php echo esc_html(sprintf(__('%1$s sales · you keep %2$s Embers per sale', 'default'), number_format_i18n($sales), number_format_i18n($split['creator']))); ?></small>
                    </div>
                </div>
                <form class="hw-mono-form" data-hw-author-cosmetic-edit-form>
                    <input type="hidden" name="item_id" value="<?php echo esc_attr((string) $slot_id); ?>">
                    <input type="hidden" name="asset_url" value="<?php echo esc_url($slot_img); ?>" data-hw-cos-asset-url>
                    <div class="hw-mono-fields-2">
                        <label class="hw-mono-field">
                            <span><?php esc_html_e('Title', 'default'); ?></span>
                            <input type="text" name="title" maxlength="64" value="<?php echo esc_attr((string) ($slot['name'] ?? '')); ?>" required>
                        </label>
                        <label class="hw-mono-field">
                            <span><?php esc_html_e('Price (Embers)', 'default'); ?></span>
                            <input type="number" name="price" min="100" max="5000" step="50" value="<?php echo esc_attr((string) ($slot['price'] ?? 300)); ?>" required>
                        </label>
                    </div>
                    <label class="hw-mono-field">
                        <span><?php esc_html_e('Description', 'default'); ?></span>
                        <input type="text" name="description" maxlength="160" value="<?php echo esc_attr((string) ($slot['description'] ?? ($slot['meta']['description'] ?? ''))); ?>">
                    </label>
                    <label class="hw-mono-field">
                        <span><?php esc_html_e('Replace artwork (PNG / WebP, max 512 KB — re-triggers review)', 'default'); ?></span>
                        <input type="file" accept="image/png,image/webp" data-hw-author-cosmetic-file data-category="<?php echo esc_attr($slot_cat); ?>">
                    </label>
                    <p class="hw-mono-msg" data-hw-author-cosmetic-msg hidden></p>
                    <div class="hw-tier-actions">
                        <button type="submit" class="cbtn pri sm"><?php esc_html_e('Save changes', 'default'); ?></button>
                        <button type="button" class="cbtn sm" data-hw-author-cosmetic-retire="<?php echo esc_attr((string) $slot_id); ?>"><?php esc_html_e('Retire slot', 'default'); ?></button>
                    </div>
                </form>
            </div>
            <?php
        elseif ($stories === []) :
            ?>
            <p class="hw-studio-empty"><?php esc_html_e('Publish a story before submitting a Story Cosmetic.', 'default'); ?></p>
            <?php
        else :
            $prefill_rejected = is_array($slot) && $slot_status === 'rejected';
            ?>
            <?php if ($prefill_rejected) : ?>
                <p class="hw-mono-msg"><?php esc_html_e('Your previous cosmetic submission was not approved. Update your artwork or details and submit again.', 'default'); ?></p>
            <?php endif; ?>
            <div class="hw-mono-cos-layout">
                <form class="hw-mono-form" data-hw-author-cosmetic-form>
                    <input type="hidden" name="asset_url" value="" data-hw-cos-asset-url>
                    <div class="hw-mono-fields-2">
                        <label class="hw-mono-field">
                            <span><?php esc_html_e('Story', 'default'); ?></span>
                            <select name="story_id" required>
                                <?php foreach ($stories as $st) : ?>
                                    <?php if (!is_array($st)) { continue; } ?>
                                    <option value="<?php echo esc_attr((string) ($st['id'] ?? 0)); ?>"><?php echo esc_html((string) ($st['title'] ?? '')); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="hw-mono-field">
                            <span><?php esc_html_e('Cosmetic title', 'default'); ?></span>
                            <input type="text" name="title" maxlength="64" placeholder="<?php esc_attr_e('e.g. Ember Crown Frame', 'default'); ?>" required data-hw-cos-title>
                        </label>
                    </div>
                    <div class="hw-mono-fields-2">
                        <label class="hw-mono-field">
                            <span><?php esc_html_e('Category', 'default'); ?></span>
                            <select name="category" data-hw-cos-category>
                                <option value="avatar_frame"><?php esc_html_e('Avatar Frame', 'default'); ?></option>
                                <option value="badge"><?php esc_html_e('Badge', 'default'); ?></option>
                                <option value="profile_backdrop"><?php esc_html_e('Profile Backdrop', 'default'); ?></option>
                                <option value="nameplate_kit"><?php esc_html_e('Nameplate Kit', 'default'); ?></option>
                            </select>
                        </label>
                        <label class="hw-mono-field">
                            <span><?php esc_html_e('Price (Embers · you keep 70%)', 'default'); ?></span>
                            <input type="number" name="price" min="100" max="5000" step="50" value="300" required data-hw-cos-price>
                        </label>
                    </div>
                    <label class="hw-mono-field" data-hw-cos-upload-wrap>
                        <span><?php esc_html_e('Artwork (PNG or WebP, max 512 KB · transparent PNG/WebP recommended)', 'default'); ?></span>
                        <input type="file" accept="image/png,image/webp" data-hw-author-cosmetic-file>
                    </label>
                    <label class="hw-mono-field" data-hw-cos-epithet-wrap hidden>
                        <span><?php esc_html_e('Nameplate epithet (shown next to username)', 'default'); ?></span>
                        <input type="text" name="epithet" maxlength="40" placeholder="<?php esc_attr_e('e.g. Keeper of the Lantern', 'default'); ?>" data-hw-cos-epithet>
                    </label>
                    <label class="hw-mono-field">
                        <span><?php esc_html_e('Description', 'default'); ?></span>
                        <input type="text" name="description" maxlength="160" placeholder="<?php esc_attr_e('Short blurb shown in the Cosmetics Shop & Story Page', 'default'); ?>">
                    </label>
                    <p class="hw-mono-msg" data-hw-author-cosmetic-msg hidden></p>
                    <button type="submit" class="cbtn pri"><?php esc_html_e('Submit for approval', 'default'); ?></button>
                </form>
                <aside class="hw-mono-cos-preview" data-hw-cos-live-preview data-avatar="<?php echo esc_url($avatar); ?>" data-name="<?php echo esc_attr($display_name); ?>" aria-label="<?php esc_attr_e('Live cosmetic preview', 'default'); ?>">
                    <span class="hw-mono-th"><?php esc_html_e('Live Preview', 'default'); ?></span>
                    <div class="hw-mono-cos-preview__stage" data-hw-cos-preview-stage>
                        <span class="hw-mono-cos-preview__av">
                            <img src="<?php echo esc_url($avatar); ?>" alt="" width="68" height="68" />
                        </span>
                    </div>
                    <div class="hw-mono-cos-preview__meta">
                        <strong data-hw-cos-preview-title><?php esc_html_e('Your Story Cosmetic', 'default'); ?></strong>
                        <span data-hw-cos-preview-price><?php esc_html_e('300 Embers · You keep 210 EMB', 'default'); ?></span>
                    </div>
                </aside>
            </div>
            <?php
        endif;
        echo hw_mono_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        return (string) ob_get_clean();
    }
}
