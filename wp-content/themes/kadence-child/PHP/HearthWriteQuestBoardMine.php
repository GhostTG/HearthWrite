<?php
/**
 * My Jobs — clay trays for posted work, claims, review, and history.
 *
 * @see docs/quest-board-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_qb_mine_status')) {
    function hw_qb_mine_status(string $status): string {
        $status = str_replace('_', ' ', $status);
        return $status === '' ? '' : ucwords($status);
    }
}

if (!function_exists('hw_quest_board_render_mine')) {
    /**
     * @param array<string, mixed> $ctx
     *
     * @return void
     */
    function hw_quest_board_render_mine(array $ctx): void {
        $uid = (int) ($ctx['uid'] ?? 0);
        $wallet = (isset($ctx['wallet']) && is_array($ctx['wallet'])) ? $ctx['wallet'] : null;
        if ($uid <= 0) {
            echo '<p class="jd-empty"><a href="' . esc_url(wp_login_url(hw_quest_board_url(['view' => 'mine']))) . '">'
                . esc_html__('Sign in', 'default') . '</a> ' . esc_html__('to review your jobs.', 'default') . '</p>';
            return;
        }

        $maps = (isset($ctx['maps']) && is_array($ctx['maps'])) ? $ctx['maps'] : [];
        $active_map = (isset($maps['active']) && is_array($maps['active'])) ? $maps['active'] : [];
        $history = (isset($maps['history']) && is_array($maps['history'])) ? $maps['history'] : [];
        $active_rows = [];
        foreach ($active_map as $key => $claim) {
            if (!is_array($claim) || !function_exists('hw_calling_catalog_by_key')) {
                continue;
            }
            $def = hw_calling_catalog_by_key((string) $key);
            if (is_array($def)) {
                $active_rows[] = ['def' => $def, 'claim' => $claim];
            }
        }
        $peer_claimer = function_exists('hw_calling_list_active_for_claimer') ? hw_calling_list_active_for_claimer($uid, 20) : [];
        $peer_pending = function_exists('hw_calling_list_pending_for_poster') ? hw_calling_list_pending_for_poster($uid, 20) : [];
        $peer_posted = function_exists('hw_calling_list_posted_for_poster') ? hw_calling_list_posted_for_poster($uid, 20) : [];
        $peer_history = function_exists('hw_calling_list_history_for_claimer') ? hw_calling_list_history_for_claimer($uid, 20) : [];
        $reject_reasons = function_exists('hw_calling_reject_reasons') ? hw_calling_reject_reasons() : [];
        $standing = function_exists('hw_calling_standing_summary') ? hw_calling_standing_summary($uid) : null;
        $balance = $wallet ? (int) ($wallet['balance'] ?? 0) : 0;
        $unit = hw_quest_board_currency_label(true);
        $can_post = hw_calling_peer_posting_enabled() && $wallet && !empty($wallet['enabled']);
        $post_url = hw_quest_board_url(['view' => 'post']);
        $board = hw_quest_board_url();
        ?>
        <div class="lib-top">
            <h1 class="lib-h1"><?php echo esc_html__('My Jobs', 'default'); ?></h1>
            <div class="lib-top-r">
                <a class="cbtn" href="<?php echo esc_url($board); ?>"><?php echo esc_html__('Browse Job Board', 'default'); ?></a>
                <?php if ($can_post) : ?>
                    <a class="cbtn pri" href="<?php echo esc_url($post_url); ?>"><?php echo esc_html__('Post a job', 'default'); ?></a>
                <?php endif; ?>
            </div>
        </div>
        <?php if (is_array($standing) || ($wallet && !empty($wallet['enabled']))) : ?>
            <div class="jd-kpis">
                <?php if (is_array($standing)) : ?>
                    <div class="jc-stat"><div><b><?php echo esc_html((string) (int) ($standing['poster_reject_rate'] ?? 0)); ?><small>%</small></b><span><?php echo esc_html__('Poster reject', 'default'); ?></span></div></div>
                    <div class="jc-stat"><div><b><?php echo esc_html((string) (int) ($standing['claimer_reject_rate'] ?? 0)); ?><small>%</small></b><span><?php echo esc_html__('Submission reject', 'default'); ?></span></div></div>
                    <div class="jc-stat"><div><b><?php echo esc_html((string) (int) ($standing['max_concurrent_claims'] ?? 0)); ?></b><span><?php echo esc_html__('Claim capacity', 'default'); ?></span></div></div>
                <?php endif; ?>
                <?php if ($wallet && !empty($wallet['enabled'])) : ?>
                    <div class="jc-stat"><div><b><?php echo esc_html(number_format_i18n($balance)); ?><small><?php echo esc_html($unit); ?></small></b><span><?php echo esc_html__('Balance', 'default'); ?></span></div></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <div class="lib-tabs" role="tablist" aria-label="<?php echo esc_attr__('My Jobs sections', 'default'); ?>" data-hw-qb-mine-tabs>
            <button type="button" class="lib-tab is-active" role="tab" id="hw-qb-tab-posted" aria-selected="true" aria-controls="hw-qb-panel-posted" data-hw-qb-mine-tab="posted"><?php echo esc_html__('Posted', 'default'); ?></button>
            <button type="button" class="lib-tab" role="tab" id="hw-qb-tab-active" aria-selected="false" aria-controls="hw-qb-panel-active" data-hw-qb-mine-tab="active"><?php echo esc_html__('Active claims', 'default'); ?></button>
            <button type="button" class="lib-tab" role="tab" id="hw-qb-tab-review" aria-selected="false" aria-controls="hw-qb-panel-review" data-hw-qb-mine-tab="review"><?php echo esc_html__('Review queue', 'default'); ?></button>
            <button type="button" class="lib-tab" role="tab" id="hw-qb-tab-history" aria-selected="false" aria-controls="hw-qb-panel-history" data-hw-qb-mine-tab="history"><?php echo esc_html__('History', 'default'); ?></button>
        </div>

        <section class="lib-slab hw-qb__mine-panel is-active" id="hw-qb-panel-posted" role="tabpanel" aria-labelledby="hw-qb-tab-posted" data-hw-qb-mine-panel="posted">
            <header class="csh"><h2 class="cst"><?php echo esc_html__('Jobs you posted', 'default'); ?></h2></header>
            <?php if ($peer_posted === []) : ?>
                <p class="jd-empty"><?php echo esc_html__('No posted jobs yet.', 'default'); ?></p>
            <?php else : ?>
                <div class="jd-table">
                    <?php foreach ($peer_posted as $row) :
                        if (!is_array($row)) {
                            continue;
                        }
                        $st = (string) ($row['status'] ?? 'open');
                        $id = (int) ($row['id'] ?? 0);
                        ?>
                        <article class="jd-row hw-qb__mine-card">
                            <div>
                                <h3><?php echo esc_html((string) ($row['title'] ?? '')); ?></h3>
                                <span><?php echo esc_html(sprintf(
                                    /* translators: 1: filled slots, 2: total slots */
                                    __('%1$d/%2$d slots', 'default'),
                                    (int) ($row['slots_filled'] ?? 0),
                                    (int) ($row['slots'] ?? 1)
                                )); ?> · <?php echo esc_html((string) (int) ($row['reward_coins'] ?? 0) . ' ' . $unit); ?></span>
                            </div>
                            <span class="md-chip"><?php echo esc_html(hw_qb_mine_status($st)); ?></span>
                            <?php if ($st === 'open' && $id > 0) : ?>
                                <a class="cbtn sm" href="<?php echo esc_url(hw_quest_board_url(['calling' => 'peer_' . $id])); ?>"><?php echo esc_html__('View', 'default'); ?></a>
                                <button type="button" class="cbtn sm" data-hw-qb-cancel-peer data-calling-id="<?php echo esc_attr((string) $id); ?>"><?php echo esc_html__('Cancel job', 'default'); ?></button>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="lib-slab hw-qb__mine-panel" id="hw-qb-panel-active" role="tabpanel" aria-labelledby="hw-qb-tab-active" data-hw-qb-mine-panel="active" hidden>
            <header class="csh"><h2 class="cst"><?php echo esc_html__('Active claims', 'default'); ?></h2></header>
            <?php if ($peer_claimer === [] && $active_rows === []) : ?>
                <p class="jd-empty"><?php echo esc_html__('No active jobs.', 'default'); ?></p>
                <a class="cbtn" href="<?php echo esc_url($board); ?>"><?php echo esc_html__('Browse Job Board', 'default'); ?></a>
            <?php else : ?>
                <div class="jd-table">
                    <?php foreach ($peer_claimer as $row) :
                        if (!is_array($row)) {
                            continue;
                        }
                        $st = (string) ($row['claim_status'] ?? 'claimed');
                        $claim_id = (int) ($row['claim_id'] ?? 0);
                        ?>
                        <article class="jd-row hw-qb__mine-card">
                            <div>
                                <h3><?php echo esc_html((string) ($row['title'] ?? '')); ?></h3>
                                <span><?php echo esc_html('+' . (int) ($row['reward_coins'] ?? 0) . ' ' . $unit); ?></span>
                            </div>
                            <span class="md-chip"><?php echo esc_html(hw_qb_mine_status($st)); ?></span>
                            <?php if ($st === 'claimed') : ?>
                                <form class="jd-evidence" data-hw-qb-submit-form data-claim-id="<?php echo esc_attr((string) $claim_id); ?>">
                                    <textarea class="hw-autogrow" name="evidence" rows="3" required placeholder="<?php echo esc_attr__('Describe the work you completed', 'default'); ?>"></textarea>
                                    <button type="submit" class="cbtn pri sm"><?php echo esc_html__('Submit for review', 'default'); ?></button>
                                </form>
                            <?php elseif ($st === 'pending_settle') : ?>
                                <span class="md-chip"><?php echo esc_html__('Waiting on the poster', 'default'); ?></span>
                            <?php elseif ($st === 'rejected') : ?>
                                <button type="button" class="cbtn sm" data-hw-qb-open-dispute data-claim-id="<?php echo esc_attr((string) $claim_id); ?>"><?php echo esc_html__('Open dispute', 'default'); ?></button>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                    <?php foreach ($active_rows as $item) :
                        $def = $item['def'];
                        $claim = $item['claim'];
                        $job_key = (string) ($def['key'] ?? '');
                        $claimed_at = (int) ($claim['claimed_at'] ?? 0);
                        $age_h = $claimed_at > 0 ? max(1, (int) floor((time() - $claimed_at) / HOUR_IN_SECONDS)) : 0;
                        $wisps = function_exists('hw_calling_reward_wisps') ? (int) hw_calling_reward_wisps($def) : (int) ($def['wisps'] ?? 0);
                        ?>
                        <article class="jd-row">
                            <div>
                                <h3><?php echo esc_html((string) ($def['title'] ?? '')); ?></h3>
                                <span><?php echo esc_html(sprintf(
                                    /* translators: hours */
                                    __('In progress · %dh', 'default'),
                                    $age_h
                                )); ?><?php if ($wisps > 0) : ?> · <?php echo esc_html((string) $wisps . ' ' . (function_exists('hw_wisps_label') ? hw_wisps_label(true) : __('Wisps', 'default'))); ?><?php endif; ?></span>
                            </div>
                            <span class="md-chip"><?php echo esc_html__('Official', 'default'); ?></span>
                            <a class="cbtn sm" href="<?php echo esc_url(hw_quest_board_url(['calling' => $job_key])); ?>"><?php echo esc_html__('View', 'default'); ?></a>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="lib-slab hw-qb__mine-panel" id="hw-qb-panel-review" role="tabpanel" aria-labelledby="hw-qb-tab-review" data-hw-qb-mine-panel="review" hidden>
            <header class="csh"><h2 class="cst"><?php echo esc_html__('Review queue', 'default'); ?></h2></header>
            <?php if ($peer_pending === []) : ?>
                <p class="jd-empty"><?php echo esc_html__('Nothing waiting for review.', 'default'); ?></p>
            <?php else :
                $review_ids = [];
                foreach ($peer_pending as $pending_row) {
                    if (is_array($pending_row) && (int) ($pending_row['claimer_id'] ?? 0) > 0) {
                        $review_ids[] = (int) $pending_row['claimer_id'];
                    }
                }
                if ($review_ids !== [] && function_exists('cache_users')) {
                    cache_users($review_ids);
                }
                ?>
                <div class="jd-table">
                    <?php foreach ($peer_pending as $row) :
                        if (!is_array($row)) {
                            continue;
                        }
                        $evidence = json_decode((string) ($row['evidence_json'] ?? ''), true);
                        $evidence_text = is_array($evidence) ? (string) ($evidence['text'] ?? '') : '';
                        $claimer = get_userdata((int) ($row['claimer_id'] ?? 0));
                        $claim_id = (int) ($row['claim_id'] ?? 0);
                        ?>
                        <article class="jd-row hw-qb__mine-card">
                            <div>
                                <h3><?php echo esc_html((string) ($row['title'] ?? '')); ?></h3>
                                <span><?php echo esc_html(sprintf(
                                    /* translators: member name */
                                    __('From %s', 'default'),
                                    ($claimer instanceof WP_User) ? $claimer->display_name : __('claimer', 'default')
                                )); ?></span>
                                <?php if ($evidence_text !== '') : ?><p class="jd-evidence-text"><?php echo esc_html($evidence_text); ?></p><?php endif; ?>
                                <?php if (!empty($row['settle_deadline'])) : ?>
                                    <span><?php echo esc_html(sprintf(
                                        /* translators: datetime */
                                        __('Auto-pays after %s', 'default'),
                                        (string) $row['settle_deadline']
                                    )); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="jd-review">
                                <button type="button" class="cbtn pri sm" data-hw-qb-accept-peer data-claim-id="<?php echo esc_attr((string) $claim_id); ?>"><?php echo esc_html__('Accept & pay', 'default'); ?></button>
                                <select data-hw-qb-reject-reason data-claim-id="<?php echo esc_attr((string) $claim_id); ?>" aria-label="<?php echo esc_attr__('Reject reason', 'default'); ?>">
                                    <?php foreach ($reject_reasons as $reason_key => $reason_label) : ?>
                                        <option value="<?php echo esc_attr((string) $reason_key); ?>"><?php echo esc_html((string) $reason_label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" class="cbtn sm" data-hw-qb-reject-peer data-claim-id="<?php echo esc_attr((string) $claim_id); ?>"><?php echo esc_html__('Reject', 'default'); ?></button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="lib-slab hw-qb__mine-panel" id="hw-qb-panel-history" role="tabpanel" aria-labelledby="hw-qb-tab-history" data-hw-qb-mine-panel="history" hidden>
            <header class="csh"><h2 class="cst"><?php echo esc_html__('History', 'default'); ?></h2></header>
            <?php if ($history === [] && $peer_history === []) : ?>
                <p class="jd-empty"><?php echo esc_html__('Settled jobs will appear here.', 'default'); ?></p>
            <?php else : ?>
                <div class="jd-table">
                    <?php foreach ($history as $h) :
                        if (!is_array($h) || !function_exists('hw_calling_catalog_by_key')) {
                            continue;
                        }
                        $def = hw_calling_catalog_by_key((string) ($h['calling_key'] ?? ''));
                        if (!is_array($def)) {
                            continue;
                        }
                        $when = !empty($h['verified_at'])
                            ? date_i18n(get_option('date_format'), (int) $h['verified_at'])
                            : (string) ($h['verified_day'] ?? '');
                        $wisps = function_exists('hw_calling_reward_wisps') ? (int) hw_calling_reward_wisps($def) : (int) ($def['wisps'] ?? 0);
                        ?>
                        <article class="jd-row">
                            <div>
                                <h3><a href="<?php echo esc_url(hw_quest_board_url(['calling' => (string) ($def['key'] ?? '')])); ?>"><?php echo esc_html((string) ($def['title'] ?? '')); ?></a></h3>
                                <span><?php echo esc_html((string) ($def['quest_type'] ?? '')); ?><?php if ($when !== '') : ?> · <?php echo esc_html($when); ?><?php endif; ?></span>
                            </div>
                            <span class="md-chip">+<?php echo esc_html((string) $wisps); ?> <?php echo esc_html(function_exists('hw_wisps_label') ? hw_wisps_label(true) : __('Wisps', 'default')); ?></span>
                        </article>
                    <?php endforeach; ?>
                    <?php foreach ($peer_history as $ph) :
                        if (!is_array($ph)) {
                            continue;
                        }
                        $when_raw = (string) ($ph['settled_at'] ?? $ph['updated_at'] ?? '');
                        $when = $when_raw !== '' ? date_i18n(get_option('date_format'), (int) strtotime($when_raw)) : '';
                        $cst = (string) ($ph['claim_status'] ?? '');
                        $outcome = $cst === 'verified'
                            ? sprintf('+%d %s', (int) ($ph['reward_coins'] ?? 0), $unit)
                            : __('Rejected', 'default');
                        ?>
                        <article class="jd-row">
                            <div>
                                <h3><?php echo esc_html((string) ($ph['title'] ?? '')); ?></h3>
                                <span><?php echo esc_html__('Peer', 'default'); ?><?php if ($when !== '') : ?> · <?php echo esc_html($when); ?><?php endif; ?></span>
                            </div>
                            <span class="md-chip"><?php echo esc_html($outcome); ?></span>
                            <?php if ($cst === 'rejected' && (int) ($ph['claim_id'] ?? 0) > 0) : ?>
                                <button type="button" class="cbtn sm" data-hw-qb-open-dispute data-claim-id="<?php echo esc_attr((string) (int) $ph['claim_id']); ?>"><?php echo esc_html__('Open dispute', 'default'); ?></button>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php
    }
}
