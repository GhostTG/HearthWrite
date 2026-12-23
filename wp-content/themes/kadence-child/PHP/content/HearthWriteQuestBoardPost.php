<?php
/**
 * Post a job — structured author request templates, sample text pull, deliverables, and escrow preview.
 *
 * @see docs/quest-board-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_quest_board_author_stories_for_post')) {
    /**
     * @return list<array{id:int,title:string}>
     */
    function hw_quest_board_author_stories_for_post(int $user_id): array {
        if ($user_id <= 0) {
            return [];
        }
        if (function_exists('hw_profile_author_stories')) {
            $rows = hw_profile_author_stories($user_id, 24);
            $out = [];
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $out[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'title' => (string) ($row['title'] ?? ''),
                ];
            }
            return $out;
        }
        $posts = get_posts([
            'post_type' => 'story',
            'author' => $user_id,
            'post_status' => ['publish', 'draft', 'private'],
            'posts_per_page' => 24,
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);
        $out = [];
        foreach ($posts as $post) {
            if (!$post instanceof WP_Post) {
                continue;
            }
            $out[] = ['id' => (int) $post->ID, 'title' => get_the_title($post)];
        }
        return $out;
    }
}

if (!function_exists('hw_quest_board_render_post')) {
    /**
     * @param array<string, mixed> $ctx
     */
    function hw_quest_board_render_post(array $ctx): void {
        $uid = (int) ($ctx['uid'] ?? 0);
        $wallet = (isset($ctx['wallet']) && is_array($ctx['wallet'])) ? $ctx['wallet'] : null;
        $peer_templates = (isset($ctx['peer_templates']) && is_array($ctx['peer_templates'])) ? $ctx['peer_templates'] : [];

        if (!hw_calling_peer_posting_enabled()) {
            echo '<p class="jd-empty">' . esc_html__('Peer job posting is not open yet.', 'default') . '</p>';
            echo '<a class="cbtn" href="' . esc_url(hw_quest_board_url()) . '">' . esc_html__('Jobs Board', 'default') . '</a>';
            return;
        }
        if ($uid <= 0) {
            echo '<p class="jd-empty"><a href="' . esc_url(wp_login_url(hw_quest_board_url(['view' => 'post']))) . '">'
                . esc_html__('Sign in', 'default') . '</a> ' . esc_html__('to post a job.', 'default') . '</p>';
            return;
        }
        if (!$wallet || empty($wallet['enabled'])) {
            echo '<p class="jd-empty">' . esc_html__('Embers must be enabled to post paid jobs.', 'default') . '</p>';
            return;
        }

        $stories = hw_quest_board_author_stories_for_post($uid);
        $fee = (int) ($wallet['listing_fee'] ?? (function_exists('hw_hearthcoin_listing_fee') ? hw_hearthcoin_listing_fee($uid) : 2));
        $stake_min = (int) ($wallet['stake_min'] ?? (function_exists('hw_hearthcoin_stake_min') ? hw_hearthcoin_stake_min() : 5));
        $stake_max = (int) ($wallet['stake_max'] ?? (function_exists('hw_hearthcoin_stake_max') ? hw_hearthcoin_stake_max() : 200));
        $balance = (int) ($wallet['balance'] ?? 0);
        $daily = (isset($wallet['budget_daily']) && is_array($wallet['budget_daily'])) ? (int) ($wallet['budget_daily']['remaining'] ?? 0) : 0;
        $weekly = (isset($wallet['budget_weekly']) && is_array($wallet['budget_weekly'])) ? (int) ($wallet['budget_weekly']['remaining'] ?? 0) : 0;
        $unit = hw_quest_board_currency_label(true);

        // Primary structured templates (exclude legacy-only keys from template picker cards)
        $active_templates = [];
        foreach ($peer_templates as $tkey => $tpl) {
            if (!is_array($tpl) || !empty($tpl['legacy'])) {
                continue;
            }
            $active_templates[(string) $tkey] = $tpl;
        }
        $default_key = isset($active_templates['beta_read']) ? 'beta_read' : (string) array_key_first($active_templates);
        $default_tpl = $active_templates[$default_key] ?? [];
        $default_deliverables = !empty($default_tpl['default_deliverables']) ? implode("\n", (array) $default_tpl['default_deliverables']) : '';
        $default_questions = !empty($default_tpl['default_questions']) ? implode("\n", (array) $default_tpl['default_questions']) : '';
        ?>
        <div class="lib-top">
            <h1 class="lib-h1"><?php echo esc_html__('Post a job', 'default'); ?></h1>
            <div class="lib-top-r">
                <a class="cbtn" href="<?php echo esc_url(hw_quest_board_url()); ?>"><?php echo esc_html__('Back to Jobs Board', 'default'); ?></a>
            </div>
        </div>

        <form class="jd-post jd-post--v3" data-hw-qb-post-form
            data-listing-fee="<?php echo esc_attr((string) $fee); ?>"
            data-stake-min="<?php echo esc_attr((string) $stake_min); ?>"
            data-stake-max="<?php echo esc_attr((string) $stake_max); ?>"
            data-budget-daily="<?php echo esc_attr((string) $daily); ?>"
            data-budget-weekly="<?php echo esc_attr((string) $weekly); ?>"
            data-balance="<?php echo esc_attr((string) $balance); ?>">

            <input type="hidden" name="template_key" value="<?php echo esc_attr($default_key); ?>" data-hw-qb-template-input />

            <div class="jd-post-grid">
                <div class="jd-post-main">
                    <!-- 1. Request Type Template Picker -->
                    <section class="lib-slab jd-v3-card" aria-label="<?php echo esc_attr__('Request template', 'default'); ?>">
                        <div class="jd-v3-sh">
                            <h2><?php echo esc_html__('Request template', 'default'); ?></h2>
                            <span data-hw-qb-template-hint><?php echo esc_html((string) ($default_tpl['brief_hint'] ?? '')); ?></span>
                        </div>
                        <div class="jd-tpl-grid" role="radiogroup" aria-label="<?php echo esc_attr__('Choose job template', 'default'); ?>">
                            <?php foreach ($active_templates as $tkey => $tpl) :
                                $grp = sanitize_key((string) ($tpl['group'] ?? 'beta'));
                                $spec = function_exists('hw_qb_type_emblem_spec') ? hw_qb_type_emblem_spec(['template_key' => $tkey, 'group' => $grp]) : ['svg' => '', 'short' => ''];
                                $selected = $tkey === $default_key;
                                ?>
                                <button type="button"
                                    class="jd-tpl-card<?php echo $selected ? ' is-selected' : ''; ?>"
                                    data-hw-qb-tpl-pick="<?php echo esc_attr($tkey); ?>"
                                    role="radio"
                                    aria-checked="<?php echo $selected ? 'true' : 'false'; ?>">
                                    <span class="jb-type-seal jb-type-seal--<?php echo esc_attr($grp); ?> jd-tpl-card__seal">
                                        <?php echo $spec['svg']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    </span>
                                    <span class="jd-tpl-card__txt">
                                        <b><?php echo esc_html((string) ($tpl['label'] ?? $tkey)); ?></b>
                                        <span><?php echo esc_html(sprintf(__('%dd typical', 'default'), (int) ($tpl['default_turnaround'] ?? 7))); ?></span>
                                    </span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </section>

                    <!-- 2. Core Brief & Story Link -->
                    <section class="lib-slab jd-v3-card" aria-label="<?php echo esc_attr__('Brief details', 'default'); ?>">
                        <div class="jd-v3-sh"><h2><?php echo esc_html__('Brief details', 'default'); ?></h2></div>
                        <div class="jd-formgrid">
                            <label class="jd-field jd-field--wide">
                                <span><?php echo esc_html__('Job title', 'default'); ?></span>
                                <input type="text" name="title" maxlength="120" required placeholder="<?php echo esc_attr__('e.g. Developmental Beta Read — Act I Pacing & Magic System', 'default'); ?>" />
                            </label>
                            <label class="jd-field">
                                <span><?php echo esc_html__('Linked story', 'default'); ?></span>
                                <select name="story_id" required data-hw-qb-story-select>
                                    <option value=""><?php echo esc_html__('Select a story', 'default'); ?></option>
                                    <?php foreach ($stories as $story) : ?>
                                        <option value="<?php echo esc_attr((string) $story['id']); ?>"><?php echo esc_html($story['title']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if ($stories === []) : ?>
                                    <em class="jd-note"><?php echo esc_html__('Publish or draft a story first.', 'default'); ?></em>
                                <?php endif; ?>
                            </label>
                            <label class="jd-field">
                                <span><?php echo esc_html__('Scope summary', 'default'); ?></span>
                                <input type="text" name="scope_spec" maxlength="140" data-hw-qb-scope-input placeholder="<?php echo esc_attr((string) ($default_tpl['scope_placeholder'] ?? '')); ?>" />
                            </label>
                            <label class="jd-field">
                                <span><?php echo esc_html__('Turnaround (days)', 'default'); ?></span>
                                <input type="number" name="turnaround_days" min="1" max="60" value="<?php echo esc_attr((string) ($default_tpl['default_turnaround'] ?? 7)); ?>" data-hw-qb-turnaround />
                            </label>
                            <label class="jd-field">
                                <span><?php echo esc_html__('Revisions / follow-up', 'default'); ?></span>
                                <input type="text" name="revisions" maxlength="90" value="<?php echo esc_attr((string) ($default_tpl['default_revisions'] ?? '')); ?>" data-hw-qb-revisions />
                            </label>
                            <label class="jd-field jd-field--wide">
                                <span><?php echo esc_html__('Content notes (optional, comma-separated)', 'default'); ?></span>
                                <input type="text" name="content_notes" maxlength="140" placeholder="<?php echo esc_attr__('e.g. Violence, Grief, Mild profanity', 'default'); ?>" />
                            </label>
                            <label class="jd-field jd-field--wide">
                                <span><?php echo esc_html__('Scope & instructions', 'default'); ?></span>
                                <textarea class="hw-autogrow" name="brief" rows="4" maxlength="2000" required placeholder="<?php echo esc_attr__('Describe what you want the collaborator to focus on and any context they need.', 'default'); ?>"></textarea>
                            </label>
                        </div>
                    </section>

                    <!-- 3. Sample Text / Visual Brief -->
                    <section class="lib-slab jd-v3-card" aria-label="<?php echo esc_attr__('Sample text', 'default'); ?>">
                        <div class="jd-v3-sh">
                            <h2 data-hw-qb-sample-heading><?php echo esc_html((string) ($default_tpl['sample_label'] ?? __('Sample text excerpt', 'default'))); ?></h2>
                            <button type="button" class="cbtn sm" data-hw-qb-pull-sample><?php echo esc_html__('Pull excerpt from story', 'default'); ?></button>
                        </div>
                        <div class="jd-formgrid">
                            <label class="jd-field jd-field--wide">
                                <span><?php echo esc_html__('Excerpt label', 'default'); ?></span>
                                <input type="text" name="sample_title" maxlength="120" data-hw-qb-sample-title placeholder="<?php echo esc_attr__('e.g. Chapter 1: Salt and Cinder', 'default'); ?>" />
                            </label>
                            <label class="jd-field jd-field--wide">
                                <span><?php echo esc_html__('Sample text or visual brief', 'default'); ?></span>
                                <textarea class="hw-autogrow jd-sample-input" name="sample_text" rows="5" maxlength="4500" data-hw-qb-sample-text placeholder="<?php echo esc_attr((string) ($default_tpl['sample_placeholder'] ?? '')); ?>"></textarea>
                            </label>
                        </div>
                    </section>

                    <!-- 4. Deliverables, Focus Questions & Terms -->
                    <section class="lib-slab jd-v3-card" aria-label="<?php echo esc_attr__('Deliverables & terms', 'default'); ?>">
                        <div class="jd-v3-sh"><h2><?php echo esc_html__('Deliverables & terms', 'default'); ?></h2></div>
                        <div class="jd-formgrid">
                            <label class="jd-field">
                                <span><?php echo esc_html__('Deliverables (one per line)', 'default'); ?></span>
                                <textarea class="hw-autogrow" name="deliverables" rows="4" data-hw-qb-deliverables><?php echo esc_textarea($default_deliverables); ?></textarea>
                            </label>
                            <label class="jd-field">
                                <span><?php echo esc_html__('Focus questions (one per line)', 'default'); ?></span>
                                <textarea class="hw-autogrow" name="focus_questions" rows="4" data-hw-qb-questions><?php echo esc_textarea($default_questions); ?></textarea>
                            </label>
                            <div class="jd-field jd-field--wide jd-check-row">
                                <label class="jd-check-opt"><input type="checkbox" name="no_ai" value="1" <?php checked(!empty($default_tpl['default_no_ai'])); ?> data-hw-qb-no-ai /><span><?php echo esc_html__('No-AI work required', 'default'); ?></span></label>
                                <label class="jd-check-opt"><input type="checkbox" name="confidential" value="1" <?php checked(!empty($default_tpl['default_confidential'])); ?> data-hw-qb-confidential /><span><?php echo esc_html__('Private draft · Do not share', 'default'); ?></span></label>
                                <label class="jd-check-opt"><input type="checkbox" name="commercial_rights" value="1" <?php checked(!empty($default_tpl['default_commercial'])); ?> data-hw-qb-commercial /><span><?php echo esc_html__('Commercial usage rights (art / maps)', 'default'); ?></span></label>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- Right Rail: Payout, Slots & Live Escrow Preview -->
                <aside class="jd-post-side">
                    <section class="lib-slab jd-v3-card" aria-label="<?php echo esc_attr__('Payout & escrow', 'default'); ?>">
                        <div class="jd-v3-sh"><h2><?php echo esc_html__('Payout & escrow', 'default'); ?></h2></div>
                        <div class="jd-formgrid">
                            <label class="jd-field">
                                <span><?php echo esc_html__('Embers per slot', 'default'); ?></span>
                                <input type="number" name="reward_coins" min="<?php echo esc_attr((string) $stake_min); ?>" max="<?php echo esc_attr((string) $stake_max); ?>" value="<?php echo esc_attr((string) $stake_min); ?>" required data-hw-qb-escrow-reward />
                            </label>
                            <label class="jd-field">
                                <span><?php echo esc_html__('Slots', 'default'); ?></span>
                                <input type="number" name="slots" min="1" max="10" value="1" required data-hw-qb-escrow-slots />
                            </label>
                        </div>
                        <div class="jd-escrow" aria-live="polite">
                            <div class="jd-escrow-row"><span><?php echo esc_html__('Reward pool', 'default'); ?></span><b data-hw-qb-escrow-pool><?php echo hw_quest_board_ember_amount_html(0); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></b></div>
                            <div class="jd-escrow-row"><span><?php echo esc_html__('Listing fee', 'default'); ?></span><b data-hw-qb-escrow-fee><?php echo hw_quest_board_ember_amount_html($fee); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></b></div>
                            <div class="jd-escrow-row"><span><?php echo esc_html__('Total charged', 'default'); ?></span><b data-hw-qb-escrow-total><?php echo hw_quest_board_ember_amount_html($fee); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></b></div>
                            <div class="jd-escrow-row"><span><?php echo esc_html__('Balance', 'default'); ?></span><b><?php echo esc_html(number_format_i18n($balance) . ' ' . $unit); ?></b></div>
                            <div class="jd-escrow-row"><span><?php echo esc_html__('Daily remaining', 'default'); ?></span><b><?php echo esc_html(number_format_i18n($daily) . ' ' . $unit); ?></b></div>
                            <div class="jd-escrow-row"><span><?php echo esc_html__('Weekly remaining', 'default'); ?></span><b><?php echo esc_html(number_format_i18n($weekly) . ' ' . $unit); ?></b></div>
                            <p class="jd-escrow-error is-hidden" data-hw-qb-escrow-error></p>
                        </div>
                        <div class="jd-btn-stack">
                            <button type="submit" class="cbtn pri jd-cta-full" data-hw-qb-post-submit disabled><?php echo esc_html__('Hold Embers & publish', 'default'); ?></button>
                            <a class="cbtn jd-cta-full" href="<?php echo esc_url(hw_quest_board_url()); ?>"><?php echo esc_html__('Cancel', 'default'); ?></a>
                        </div>
                    </section>
                </aside>
            </div>
        </form>
        <?php
    }
}
