<?php
/**
 * Post a job — clay form tray and escrow preview.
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
     *
     * @return void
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
        ?>
        <div class="lib-top">
            <h1 class="lib-h1"><?php echo esc_html__('Post a job', 'default'); ?></h1>
        </div>
        <form class="jd-post" data-hw-qb-post-form data-listing-fee="<?php echo esc_attr((string) $fee); ?>" data-stake-min="<?php echo esc_attr((string) $stake_min); ?>" data-stake-max="<?php echo esc_attr((string) $stake_max); ?>" data-budget-daily="<?php echo esc_attr((string) $daily); ?>" data-budget-weekly="<?php echo esc_attr((string) $weekly); ?>" data-balance="<?php echo esc_attr((string) $balance); ?>">
            <section class="lib-slab" aria-label="<?php echo esc_attr__('Post a job', 'default'); ?>">
                <div class="jd-formgrid">
                    <label class="jd-field jd-field--wide">
                        <span><?php echo esc_html__('Job title', 'default'); ?></span>
                        <input type="text" name="title" maxlength="120" required placeholder="<?php echo esc_attr__('Job title', 'default'); ?>" />
                    </label>
                    <label class="jd-field">
                        <span><?php echo esc_html__('Type', 'default'); ?></span>
                        <select name="template_key" required>
                            <option value=""><?php echo esc_html__('Choose a template', 'default'); ?></option>
                            <?php foreach ($peer_templates as $template_key => $template) :
                                if (!is_array($template)) {
                                    continue;
                                }
                                ?>
                                <option value="<?php echo esc_attr((string) $template_key); ?>"><?php echo esc_html((string) ($template['label'] ?? $template_key)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="jd-field">
                        <span><?php echo esc_html__('Your story', 'default'); ?></span>
                        <select name="story_id" required>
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
                        <span><?php echo esc_html__('Reward in Embers', 'default'); ?></span>
                        <input type="number" name="reward_coins" min="<?php echo esc_attr((string) $stake_min); ?>" max="<?php echo esc_attr((string) $stake_max); ?>" value="<?php echo esc_attr((string) $stake_min); ?>" required data-hw-qb-escrow-reward />
                    </label>
                    <label class="jd-field">
                        <span><?php echo esc_html__('Slots', 'default'); ?></span>
                        <input type="number" name="slots" min="1" max="10" value="1" required data-hw-qb-escrow-slots />
                    </label>
                    <label class="jd-field jd-field--wide">
                        <span><?php echo esc_html__('Scope', 'default'); ?></span>
                        <textarea class="hw-autogrow" name="brief" rows="6" maxlength="2000" required></textarea>
                    </label>
                </div>
            </section>
            <section class="lib-slab" aria-label="<?php echo esc_attr__('Escrow preview', 'default'); ?>">
                <header class="csh"><h2 class="cst"><?php echo esc_html__('Escrow preview', 'default'); ?></h2></header>
                <div class="jd-escrow" aria-live="polite">
                    <div class="jd-escrow-row"><span><?php echo esc_html__('Reward pool', 'default'); ?></span><b data-hw-qb-escrow-pool><?php echo hw_quest_board_ember_amount_html(0); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></b></div>
                    <div class="jd-escrow-row"><span><?php echo esc_html__('Listing fee', 'default'); ?></span><b data-hw-qb-escrow-fee><?php echo hw_quest_board_ember_amount_html($fee); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></b></div>
                    <div class="jd-escrow-row"><span><?php echo esc_html__('Total charged', 'default'); ?></span><b data-hw-qb-escrow-total><?php echo hw_quest_board_ember_amount_html($fee); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></b></div>
                    <div class="jd-escrow-row"><span><?php echo esc_html__('Balance', 'default'); ?></span><b><?php echo esc_html(number_format_i18n($balance) . ' ' . $unit); ?></b></div>
                    <div class="jd-escrow-row"><span><?php echo esc_html__('Daily remaining', 'default'); ?></span><b><?php echo esc_html(number_format_i18n($daily) . ' ' . $unit); ?></b></div>
                    <div class="jd-escrow-row"><span><?php echo esc_html__('Weekly remaining', 'default'); ?></span><b><?php echo esc_html(number_format_i18n($weekly) . ' ' . $unit); ?></b></div>
                    <p class="jd-escrow-error is-hidden" data-hw-qb-escrow-error></p>
                </div>
            </section>
            <div class="jd-formfoot">
                <a class="cbtn" href="<?php echo esc_url(hw_quest_board_url()); ?>"><?php echo esc_html__('Cancel', 'default'); ?></a>
                <button type="submit" class="cbtn pri" data-hw-qb-post-submit disabled><?php echo esc_html__('Hold Embers & publish', 'default'); ?></button>
            </div>
        </form>
        <?php
    }
}
