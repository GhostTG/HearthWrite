<?php
/**
 * Split module from HearthWriteQuestBoardDetail.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_qb_detail_render')) {
    /**
     * @param array<string, mixed> $view
     */
    function hw_qb_detail_render(array $view): void {
        $title = (string) ($view['title'] ?? '');
        $board = hw_quest_board_url();
        $guide = home_url('/guidebook/');
        $shield_svg = '<svg width="13" height="13" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 1.8 13.2 4v3.8c0 3.2-2.2 5.4-5.2 6.4-3-1-5.2-3.2-5.2-6.4V4L8 1.8Z"/><path d="m5.8 8.2 1.5 1.5 3-3.2"/></svg>';
        $doc_svg = '<svg width="13" height="13" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 2h5.5L13 5.5V14H4V2Z"/><path d="M9.5 2v3.5H13M6 8.5h4.5M6 11h3"/></svg>';
        $check_svg = '<svg width="13" height="13" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 8.5 6.5 11.5 12.5 4.5"/></svg>';
        $payout = (isset($view['payout']) && is_array($view['payout'])) ? $view['payout'] : [];
        $pay_icon = ($payout['currency'] ?? 'embers') === 'wisps'
            ? hw_quest_board_icon('wisp', 'hw-qb__icon hw-qb__icon--wisp')
            : hw_quest_board_icon('ember', 'hw-qb__icon hw-qb__icon--ember');
        $slots_total = max(1, (int) ($payout['slots_total'] ?? 1));
        $slots_filled = (int) ($payout['slots_filled'] ?? 0);
        $slots_open = (int) ($payout['slots_open'] ?? 0);
        $slots_pct = min(100, max(0, (int) round(($slots_filled / $slots_total) * 100)));
        $sample_text = trim((string) ($view['sample_text'] ?? ''));
        $sample_words = $sample_text !== '' ? hw_qb_detail_word_count($sample_text) : 0;
        $sample_long = $sample_words > 120;
        ?>
        <nav class="jd-crumbs" aria-label="<?php echo esc_attr__('Breadcrumb', 'default'); ?>">
            <a href="<?php echo esc_url($board); ?>"><?php echo esc_html__('Jobs Board', 'default'); ?></a>
            <span aria-hidden="true">/</span>
            <span><?php echo esc_html((string) ($view['crumb_mid'] ?? '')); ?></span>
            <span aria-hidden="true">/</span>
            <b><?php echo esc_html((string) ($view['crumb_end'] ?? $title)); ?></b>
        </nav>

        <div class="jd-v3-grid">
            <div class="jd-v3-main">
                <!-- Hero Card: Colored Tags + Title + Large Story Card + Inline Spec Strip -->
                <section class="lib-slab jd-v3-card" aria-label="<?php echo esc_attr($title); ?>">
                    <?php if (!empty($view['tags']) && is_array($view['tags'])) : ?>
                        <div class="jd-v3-tags">
                            <?php foreach ($view['tags'] as $t) :
                                $tone = sanitize_html_class((string) ($t['tone'] ?? 'neutral'));
                                $ic = (string) ($t['icon'] ?? '');
                                ?>
                                <span class="jd-tag jd-tag--<?php echo esc_attr($tone); ?>">
                                    <?php if ($ic === 'shield') : echo $shield_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                    elseif ($ic === 'doc') : echo $doc_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                    endif; ?>
                                    <?php echo esc_html((string) ($t['label'] ?? '')); ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <h1 class="jd-v3-title"><?php echo esc_html($title); ?></h1>

                    <?php if (!empty($view['story']) && is_array($view['story'])) :
                        $st = $view['story'];
                        ?>
                        <div class="jd-story-card">
                            <div class="jd-story-card__l">
                                <div class="jd-story-card__cover"><?php echo hw_qb_d2_cover((int) $st['id'], 'ccv'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
                                <div class="jd-story-card__info">
                                    <span class="jd-story-card__k"><?php echo esc_html__('Linked story', 'default'); ?></span>
                                    <h2 class="jd-story-card__t"><?php echo esc_html((string) $st['title']); ?></h2>
                                    <?php if (!empty($st['genre']) || !empty($st['chapters'])) : ?>
                                        <div class="jd-story-card__m">
                                            <?php
                                            $meta_bits = [];
                                            if (!empty($st['genre'])) {
                                                $meta_bits[] = (string) $st['genre'];
                                            }
                                            if (!empty($st['chapters'])) {
                                                $meta_bits[] = sprintf(_n('%d published chapter', '%d published chapters', (int) $st['chapters'], 'default'), (int) $st['chapters']);
                                            }
                                            echo esc_html(implode(' · ', $meta_bits));
                                            ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($st['pills']) && is_array($st['pills'])) : ?>
                                        <div class="jd-story-card__pills">
                                            <?php foreach ($st['pills'] as $pill) : ?>
                                                <span class="jd-tag jd-tag--neutral"><?php echo esc_html((string) $pill); ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php if (!empty($st['url'])) : ?>
                                <a class="cbtn sm" href="<?php echo esc_url((string) $st['url']); ?>"><?php echo esc_html__('View story', 'default'); ?></a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($view['specs']) && is_array($view['specs'])) : ?>
                        <div class="jd-spec-line">
                            <?php foreach ($view['specs'] as $sp) : ?>
                                <div class="jd-spec-item">
                                    <span><?php echo esc_html((string) ($sp['label'] ?? '')); ?></span>
                                    <b><?php echo esc_html((string) ($sp['value'] ?? '')); ?></b>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- Scope & Focus Questions -->
                <section class="lib-slab jd-v3-card" aria-label="<?php echo esc_attr__('Scope & Focus', 'default'); ?>">
                    <div class="jd-v3-sh">
                        <h2><?php echo esc_html__('Scope & Focus', 'default'); ?></h2>
                    </div>
                    <div class="jd-v3-prose">
                        <?php echo hw_qb_detail_paragraphs((string) ($view['brief'] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </div>
                    <?php if (!empty($view['focus_questions']) && is_array($view['focus_questions'])) : ?>
                        <ol class="jd-qgrid">
                            <?php foreach ($view['focus_questions'] as $idx => $q) : ?>
                                <li><span class="jd-qn"><?php echo esc_html(($idx + 1) . '.'); ?></span><span><?php echo esc_html((string) $q); ?></span></li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                </section>

                <!-- Dedicated Sample Text Reader Box -->
                <?php if ($sample_text !== '') : ?>
                    <section class="lib-slab jd-v3-card" aria-label="<?php echo esc_attr__('Sample Text', 'default'); ?>">
                        <div class="jd-v3-sh">
                            <h2><?php echo esc_html__('Sample Text', 'default'); ?></h2>
                            <span><?php echo esc_html(sprintf(_n('%d word', '%d words', $sample_words, 'default'), $sample_words)); ?></span>
                        </div>
                        <div class="jd-sample-box<?php echo $sample_long ? ' is-clamped' : ''; ?>" data-hw-qb-sample-box>
                            <div class="jd-sample-top">
                                <b><?php echo esc_html((string) ($view['sample_title'] ?? __('Sample excerpt', 'default'))); ?></b>
                            </div>
                            <div class="jd-sample-txt">
                                <?php echo hw_qb_detail_paragraphs($sample_text); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            </div>
                            <?php if ($sample_long) : ?>
                                <div class="jd-sample-foot">
                                    <span><?php echo esc_html__('Full scope unlocks upon claiming', 'default'); ?></span>
                                    <button type="button" class="cbtn sm" data-hw-qb-sample-expand><?php echo esc_html__('Expand full sample', 'default'); ?></button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- Merged Deliverables & Terms -->
                <section class="lib-slab jd-v3-card" aria-label="<?php echo esc_attr__('Deliverables & Terms', 'default'); ?>">
                    <div class="jd-dt-grid">
                        <div>
                            <div class="jd-v3-sh"><h2><?php echo esc_html__('Deliverables', 'default'); ?></h2></div>
                            <?php if (!empty($view['deliverables']) && is_array($view['deliverables'])) : ?>
                                <ul class="jd-chk-ul">
                                    <?php foreach ($view['deliverables'] as $deliv) : ?>
                                        <li><?php echo $check_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html((string) $deliv); ?></span></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else : ?>
                                <p class="jd-v3-prose"><?php echo esc_html__('Submit completed work matching the scope above.', 'default'); ?></p>
                            <?php endif; ?>
                        </div>
                        <div>
                            <div class="jd-v3-sh"><h2><?php echo esc_html__('Terms & Rights', 'default'); ?></h2></div>
                            <?php if (!empty($view['terms']) && is_array($view['terms'])) : ?>
                                <dl class="jd-tdl">
                                    <?php foreach ($view['terms'] as $term) : ?>
                                        <div class="jd-trow">
                                            <dt><?php echo esc_html((string) ($term['label'] ?? '')); ?></dt>
                                            <dd><?php echo esc_html((string) ($term['value'] ?? '')); ?></dd>
                                        </div>
                                    <?php endforeach; ?>
                                </dl>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Right Rail: Payout/Escrow + Author Standing + Dedicated Cosmetic-Safe Participants -->
            <aside class="jd-v3-side">
                <section class="lib-slab jd-v3-card" aria-label="<?php echo esc_attr__('Payout & Escrow', 'default'); ?>">
                    <div class="jd-pay-head">
                        <div class="jd-pay-val">
                            <span class="jd-pay-ic" aria-hidden="true"><?php echo $pay_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <b><?php echo esc_html(($payout['currency'] === 'wisps' ? '+' : '') . number_format_i18n((int) ($payout['amount'] ?? 0))); ?></b>
                            <span><?php echo esc_html(!empty($view['is_peer']) ? __('/ slot', 'default') : (string) ($payout['unit'] ?? '')); ?></span>
                        </div>
                        <?php if (!empty($payout['pool']) && !empty($view['is_peer'])) : ?>
                            <span class="jd-pool-txt"><?php echo esc_html(number_format_i18n((int) $payout['pool']) . ' ' . __('pool', 'default')); ?></span>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($view['is_peer'])) : ?>
                        <div class="jd-slot-line">
                            <div class="jd-slot-line__r">
                                <span><?php echo esc_html(sprintf(__('%1$d of %2$d slots open', 'default'), $slots_open, $slots_total)); ?></span>
                                <span><?php echo esc_html($slots_pct . '% ' . __('claimed', 'default')); ?></span>
                            </div>
                            <div class="jd-slot-bar"><i style="width:<?php echo esc_attr((string) $slots_pct); ?>%"></i></div>
                        </div>

                        <div class="jd-esc-note">
                            <b><?php echo $shield_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html__('Platform Escrow Protected', 'default'); ?></b>
                            <p><?php echo esc_html(sprintf(__('%s Embers locked upfront. Releases on approval or automatically after 72 hours.', 'default'), number_format_i18n((int) ($payout['pool'] ?? 0)))); ?></p>
                        </div>
                    <?php endif; ?>

                    <div class="jd-btn-stack">
                        <?php echo $view['actions_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </div>

                    <div class="jd-links">
                        <a class="e-link" href="<?php echo esc_url($guide); ?>"><?php echo esc_html__('Guidebook', 'default'); ?></a>
                        <button type="button" class="e-link jd-report" data-hw-qb-report data-content-ref="<?php echo esc_attr((string) ($view['report_ref'] ?? '')); ?>" data-subject-user="<?php echo esc_attr((string) (int) ($view['report_user'] ?? 0)); ?>"><?php echo esc_html__('Report', 'default'); ?></button>
                    </div>
                </section>

                <?php if (!empty($view['poster']) && is_array($view['poster'])) :
                    $p = $view['poster'];
                    ?>
                    <section class="lib-slab jd-v3-card" aria-label="<?php echo esc_attr__('Author', 'default'); ?>">
                        <div class="jd-poster-top">
                            <?php echo hw_qb_detail_user_avatar_html((int) $p['id'], (string) $p['name'], 46); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <div class="jd-poster-info">
                                <?php echo hw_qb_detail_user_name_html((int) $p['id'], (string) $p['name'], (string) ($p['profile'] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <div class="jd-poster-sub"><?php echo esc_html(sprintf(__('Verified Author · %d%% fulfillment', 'default'), (int) $p['fulfillment'])); ?></div>
                            </div>
                            <?php if (!empty($p['follow_html'])) : echo $p['follow_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            endif; ?>
                        </div>
                        <div class="jd-pbar">
                            <div><b><?php echo esc_html(number_format_i18n((int) $p['posted_n'])); ?></b><span><?php echo esc_html__('Posted', 'default'); ?></span></div>
                            <div><b><?php echo esc_html(number_format_i18n((int) $p['settled_n'])); ?></b><span><?php echo esc_html__('Settled', 'default'); ?></span></div>
                            <div><b><?php echo esc_html((int) $p['fulfillment'] . '%'); ?></b><span><?php echo esc_html__('Standing', 'default'); ?></span></div>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- Dedicated Cosmetic-Safe Participants Card -->
                <?php if (!empty($view['is_peer'])) :
                    $claims = (isset($view['claims']) && is_array($view['claims'])) ? $view['claims'] : [];
                    ?>
                    <section class="lib-slab jd-v3-card" aria-label="<?php echo esc_attr__('Participants', 'default'); ?>">
                        <div class="jd-v3-sh">
                            <h2><?php echo esc_html__('Participants', 'default'); ?></h2>
                            <span><?php echo esc_html(count($claims) . ' / ' . $slots_total . ' ' . __('slots', 'default')); ?></span>
                        </div>
                        <?php if ($claims === []) : ?>
                            <p class="jd-v3-empty"><?php echo esc_html__('No participants yet — be the first to claim a slot.', 'default'); ?></p>
                        <?php else : ?>
                            <div class="jd-part-list">
                                <?php foreach ($claims as $claim) :
                                    $cid = (int) ($claim['claimer_id'] ?? 0);
                                    $person = $cid > 0 ? get_userdata($cid) : false;
                                    $cname = ($person instanceof WP_User) ? $person->display_name : __('Member', 'default');
                                    $cprofile = ($cid > 0 && function_exists('hw_profile_url_for_user')) ? (string) hw_profile_url_for_user($cid) : '';
                                    $when_ts = !empty($claim['created_at']) ? strtotime((string) $claim['created_at']) : false;
                                    $st_key = (string) ($claim['status'] ?? 'claimed');
                                    $st_tone = in_array($st_key, ['submitted', 'pending_settle'], true) ? 'rev' : ($st_key === 'verified' ? 'ok' : 'wrk');
                                    ?>
                                    <div class="jd-part-row">
                                        <div class="jd-part-user">
                                            <?php echo hw_qb_detail_user_avatar_html($cid, $cname, 44); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                            <div class="jd-part-meta">
                                                <?php echo hw_qb_detail_user_name_html($cid, $cname, $cprofile); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                <?php if ($when_ts) : ?>
                                                    <span class="jd-part-role"><?php echo esc_html(sprintf(__('Claimed %s', 'default'), date_i18n('M j', $when_ts))); ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <span class="jd-pstatus jd-pstatus--<?php echo esc_attr($st_tone); ?>"><?php echo esc_html(hw_qb_detail_claim_status_label($st_key)); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <?php if (!empty($view['more']) && is_array($view['more']) && (string) ($view['more_label'] ?? '') !== '') : ?>
                    <section class="lib-slab jd-v3-card" aria-label="<?php echo esc_attr((string) $view['more_label']); ?>">
                        <div class="jd-v3-sh">
                            <h2><?php echo esc_html((string) $view['more_label']); ?></h2>
                            <span><?php echo esc_html((string) count($view['more'])); ?></span>
                        </div>
                        <div class="jd-people">
                            <?php foreach ($view['more'] as $job) :
                                $href = hw_quest_board_url(['calling' => 'peer_' . (int) $job['id']]);
                                ?>
                                <div class="jd-person">
                                    <?php echo hw_qb_d2_cover((int) $job['story_id'], 'ccv th'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <div>
                                        <h3><?php echo esc_html((string) $job['title']); ?></h3>
                                        <span><b><?php echo esc_html(number_format_i18n((int) $job['reward_coins'])); ?></b> <?php echo esc_html(hw_quest_board_currency_label(true)); ?></span>
                                    </div>
                                    <a class="cbtn sm" href="<?php echo esc_url($href); ?>"><?php echo esc_html__('View', 'default'); ?></a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>
            </aside>
        </div>
        <?php
    }
}

