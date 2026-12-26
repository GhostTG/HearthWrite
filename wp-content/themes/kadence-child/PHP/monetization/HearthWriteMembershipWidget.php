<?php
/**
 * Wave 2A — Story Page & Author Profile Membership Widget (Clay tokens only).
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_render_author_membership_widget')) {
    function hw_render_author_membership_widget(int $author_id, int $story_id = 0): string {
        if ($author_id <= 0 || !function_exists('hw_author_membership_get_tiers')) {
            return '';
        }
        $tiers = hw_author_membership_get_tiers($author_id);
        $uid = get_current_user_id();
        $is_self = ($uid > 0 && $uid === $author_id);
        $stripe_live = function_exists('hw_monetization_stripe_configured') && hw_monetization_stripe_configured();

        if ($tiers === [] && ($story_id <= 0 || !$stripe_live || $is_self)) {
            return '';
        }

        $is_member = $uid > 0 && !$is_self && function_exists('hw_author_membership_user_is_active')
            && hw_author_membership_user_is_active($uid, $author_id);
        $author_name = (string) get_the_author_meta('display_name', $author_id);
        $login_url = wp_login_url($story_id > 0 ? (string) get_permalink($story_id) : (string) get_author_posts_url($author_id));

        ob_start();
        ?>
        <section class="hw-membership-widget lib-slab" data-hw-membership-widget data-author-id="<?php echo esc_attr((string) $author_id); ?>" aria-label="<?php echo esc_attr__('Author Membership', 'default'); ?>">
            <?php if ($tiers !== []) : ?>
                <div class="hw-membership-widget__head">
                    <h3 class="hw-membership-widget__title">
                        <?php
                        echo esc_html(sprintf(
                            /* translators: %s: author display name */
                            __('Support %s', 'default'),
                            $author_name !== '' ? $author_name : __('the author', 'default')
                        ));
                        ?>
                    </h3>
                    <?php if ($is_member) : ?>
                        <span class="hw-membership-widget__badge"><?php esc_html_e('Active member', 'default'); ?></span>
                    <?php endif; ?>
                </div>
                <div class="hw-membership-widget__tiers">
                    <?php foreach ($tiers as $tier) : ?>
                        <?php
                        $price_cents = (int) ($tier['price_cents'] ?? ((int) $tier['embers']));
                        $absorb_fee = !empty($tier['absorb_fee']);
                        $fee_cents = (!$absorb_fee && function_exists('hw_monetization_buyer_fee_cents'))
                            ? (int) hw_monetization_buyer_fee_cents($price_cents)
                            : 0;
                        $total_cents = $price_cents + $fee_cents;
                        $usd = '$' . number_format($price_cents / 100, 2);
                        ?>
                        <article class="hw-membership-widget__tier">
                            <div class="hw-membership-widget__tier-top">
                                <strong class="hw-membership-widget__tier-name"><?php echo esc_html((string) $tier['title']); ?></strong>
                                <span class="hw-membership-widget__tier-price">
                                    <?php
                                    echo esc_html(sprintf(
                                        /* translators: 1: USD amount, 2: Embers amount */
                                        __('%1$s / mo · %2$s Embers', 'default'),
                                        $usd,
                                        number_format_i18n((int) $tier['embers'])
                                    ));
                                    ?>
                                </span>
                            </div>
                            <?php if (!empty($tier['perk'])) : ?>
                                <p class="hw-membership-widget__perk"><?php echo esc_html((string) $tier['perk']); ?></p>
                            <?php endif; ?>
                            <?php if (!$is_self) : ?>
                                <div class="hw-membership-widget__actions">
                                    <?php if ($uid > 0) : ?>
                                        <button
                                            type="button"
                                            class="cbtn pri sm"
                                            data-hw-join-tier="<?php echo esc_attr((string) $tier['slug']); ?>"
                                            data-author-id="<?php echo esc_attr((string) $author_id); ?>"
                                            data-billing="embers"
                                        >
                                            <?php esc_html_e('Join with Embers', 'default'); ?>
                                        </button>
                                        <?php if ($stripe_live) : ?>
                                            <button
                                                type="button"
                                                class="cbtn sm"
                                                data-hw-join-tier="<?php echo esc_attr((string) $tier['slug']); ?>"
                                                data-author-id="<?php echo esc_attr((string) $author_id); ?>"
                                                data-billing="stripe"
                                                data-tier-title="<?php echo esc_attr((string) $tier['title']); ?>"
                                                data-price-cents="<?php echo esc_attr((string) $price_cents); ?>"
                                                data-total-cents="<?php echo esc_attr((string) $total_cents); ?>"
                                            >
                                                <?php esc_html_e('Join with Card', 'default'); ?>
                                            </button>
                                        <?php endif; ?>
                                    <?php else : ?>
                                        <a class="cbtn pri sm" href="<?php echo esc_url($login_url); ?>">
                                            <?php esc_html_e('Sign in to join', 'default'); ?>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($story_id > 0 && $stripe_live && !$is_self && $uid > 0) : ?>
                <div class="hw-membership-widget__tips">
                    <span class="hw-membership-widget__tips-label"><?php esc_html_e('Quick card tip', 'default'); ?></span>
                    <?php foreach ([300 => '$3', 500 => '$5', 1000 => '$10'] as $cents => $label) : ?>
                        <button
                            type="button"
                            class="cbtn sm"
                            data-hw-tip-card
                            data-story-id="<?php echo esc_attr((string) $story_id); ?>"
                            data-amount-cents="<?php echo esc_attr((string) $cents); ?>"
                        >
                            <?php echo esc_html($label); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <p class="hw-ac-msg" data-hw-ac-msg hidden></p>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
