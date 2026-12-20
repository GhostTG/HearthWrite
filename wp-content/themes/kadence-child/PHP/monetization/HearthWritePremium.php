<?php
/**
 * Premium marketing + subscribe page (/premium/).
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_premium_is_page')) {
    function hw_premium_is_page() {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return false;
        }
        if ($post->post_name === 'premium') {
            return true;
        }
        return has_shortcode((string) $post->post_content, 'hearthwrite_premium');
    }
}

if (!function_exists('hw_premium_ensure_page')) {
    function hw_premium_ensure_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $stored_id = (int) get_option('hw_premium_page_id', 0);
        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_status === 'publish') {
                return;
            }
        }
        $existing = get_page_by_path('premium', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if ($existing->post_status !== 'publish') {
                wp_update_post(['ID' => $existing->ID, 'post_status' => 'publish']);
            }
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_premium')) {
                wp_update_post(['ID' => $existing->ID, 'post_content' => '[hearthwrite_premium]']);
            }
            update_option('hw_premium_page_id', $existing->ID);
            return;
        }
        $page_id = wp_insert_post([
            'post_title' => 'Premium',
            'post_name' => 'premium',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_premium]',
        ], true);
        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_premium_page_id', (int) $page_id);
        }
    }
}
add_action('init', 'hw_premium_ensure_page', 13);

if (!function_exists('hw_premium_enqueue_assets')) {
    function hw_premium_enqueue_assets() {
        if (is_admin() || !hw_premium_is_page()) {
            return;
        }
        $dir = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $deps = [];
        $fe = $dir . 'CSS/HearthWriteFrontendTokens.css';
        if (is_readable($fe)) {
            wp_enqueue_style('kchw-hw-frontend-tokens', $uri . 'CSS/HearthWriteFrontendTokens.css', [], (string) filemtime($fe));
            $deps[] = 'kchw-hw-frontend-tokens';
        }
        $css = $dir . 'CSS/HearthWritePremium.css';
        if (is_readable($css)) {
            wp_enqueue_style('hw-premium', $uri . 'CSS/HearthWritePremium.css', $deps, (string) filemtime($css));
        }
        $js = $dir . 'JS/HearthWritePremium.js';
        if (is_readable($js)) {
            wp_enqueue_script('hw-premium', $uri . 'JS/HearthWritePremium.js', [], (string) filemtime($js), true);
            wp_localize_script('hw-premium', 'hwPremium', [
                'ajax' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('hw_story_nonce'),
                'stripeLive' => function_exists('hw_monetization_stripe_configured') && hw_monetization_stripe_configured(),
                'i18n' => [
                    'error' => __('Something went wrong.', 'default'),
                    'soon' => __('Premium checkout is coming soon.', 'default'),
                ],
            ]);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_premium_enqueue_assets', 45);

add_filter('body_class', static function ($classes) {
    if (function_exists('hw_premium_is_page') && hw_premium_is_page()) {
        if (!in_array('hw-premium-page', $classes, true)) {
            $classes[] = 'hw-premium-page';
        }
        $classes[] = 'hw-hide-entry-title';
    }
    return $classes;
});

if (!function_exists('hw_premium_perk_labels')) {
    /**
     * @param array<string,mixed> $perks
     * @return string[]
     */
    function hw_premium_perk_labels(array $perks) {
        $map = [
            'ad_free' => __('Fewer third-party ads in discovery', 'default'),
            'early_access_sponsor' => __('Early access to sponsor drops', 'default'),
            'monthly_embers_stipend' => __('Monthly Ember stipend', 'default'),
            'seasonal_cosmetics' => __('Seasonal cosmetics', 'default'),
            'offline_download' => __('Offline chapter downloads', 'default'),
            'priority_support' => __('Priority support', 'default'),
            'author_analytics' => __('Author analytics', 'default'),
            'listing_fee_discount' => __('Listing fee discount', 'default'),
            'sponsor_pool_discount_capped' => __('Capped sponsor-pool discount', 'default'),
        ];
        $out = [];
        foreach ($map as $key => $label) {
            if (!empty($perks[$key])) {
                $out[] = $label;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_premium_shortcode')) {
    function hw_premium_shortcode() {
        $logged_in = is_user_logged_in();
        $uid = $logged_in ? get_current_user_id() : 0;
        $plans = function_exists('hw_subscription_plans') ? hw_subscription_plans() : [];
        $stripe_live = function_exists('hw_monetization_stripe_configured') && hw_monetization_stripe_configured();
        $has_reader = $uid && function_exists('hw_user_has_reader_premium') && hw_user_has_reader_premium($uid);
        $has_author = $uid && function_exists('hw_user_has_author_premium') && hw_user_has_author_premium($uid);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
        $sub = isset($_GET['sub']) ? sanitize_key(wp_unslash((string) $_GET['sub'])) : '';
        $login = wp_login_url(home_url('/premium/'));

        $guide = function_exists('hw_guidebook_home_url') ? hw_guidebook_home_url() : home_url('/guidebook/');
        $wallet = home_url('/wallet/');
        $check = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3.5 8.5 3 3 6-7"/></svg>';
        $arrow = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"/></svg>';
        // Locked clay placeholders. Brief: do not invent a new price list.
        $prices = [
            'reader_premium' => '$4.99',
            'author_premium' => '$7.99',
        ];
        $periods = [];
        $bills = [];
        if ($uid > 0 && function_exists('hw_monetization_table')) {
            global $wpdb;
            $table = hw_monetization_table('hw_subscriptions');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    'SELECT plan_slug, status, current_period_end, created_at FROM %i WHERE user_id = %d ORDER BY created_at DESC LIMIT 12',
                    $table,
                    $uid
                ), ARRAY_A);
                if (is_array($rows)) {
                    foreach ($rows as $row) {
                        if (!is_array($row)) {
                            continue;
                        }
                        $bills[] = $row;
                        if (($row['status'] ?? '') === 'active' && !empty($row['current_period_end'])) {
                            $periods[(string) $row['plan_slug']] = (string) $row['current_period_end'];
                        }
                    }
                }
            }
        }
        $reader_perks = (array) ($plans['reader_premium']['perks'] ?? []);
        $author_perks = (array) ($plans['author_premium']['perks'] ?? []);
        $compare = [
            ['ad_free', __('Fewer third-party ads', 'default'), true],
            ['early_access_sponsor', __('Early access to sponsor drops', 'default'), false],
            ['monthly_embers_stipend', __('Monthly Ember stipend', 'default'), false],
            ['seasonal_cosmetics', __('Seasonal cosmetics', 'default'), false],
            ['offline_download', __('Offline chapter downloads', 'default'), false],
            ['author_analytics', __('Author analytics', 'default'), false],
            ['listing_fee_discount', __('Listing fee discount', 'default'), false],
            ['sponsor_pool_discount_capped', __('Capped sponsor-pool discount', 'default'), false],
            ['priority_support', __('Priority support', 'default'), false],
        ];
        $active_perks = $has_reader ? $reader_perks : ($has_author ? $author_perks : []);

        ob_start();
        ?>
        <div class="hw-premium lib md md-m2 md-premium" data-hw-premium>
            <div class="lib-top">
                <h1 class="lib-h1"><?php esc_html_e('Premium', 'default'); ?></h1>
                <div class="lib-top-r">
                    <a class="cbtn" href="<?php echo esc_url($wallet); ?>"><?php esc_html_e('Wallet', 'default'); ?></a>
                    <button type="button" class="cbtn" data-hw-billing-portal disabled>
                        <?php esc_html_e('Manage billing', 'default'); ?>
                    </button>
                </div>
            </div>
            <?php if ($sub === 'success') : ?>
                <p class="m2p-note"><?php esc_html_e('Your subscription will activate once Stripe confirms.', 'default'); ?></p>
            <?php elseif ($sub === 'cancel') : ?>
                <p class="m2p-note"><?php esc_html_e('Checkout canceled.', 'default'); ?></p>
            <?php endif; ?>

            <div class="hw-premium__veil-stage">
                <div class="hw-premium__veil-blur" inert aria-hidden="true">
                    <section class="lib-slab">
                        <header class="csh">
                            <h2 class="cst"><?php esc_html_e('Plans', 'default'); ?></h2>
                            <div class="cshr">
                                <a class="clay-pill section-link" href="<?php echo esc_url($guide); ?>"><?php esc_html_e('Guidebook', 'default'); ?><?php echo $arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
                            </div>
                        </header>
                        <div class="m2p-plans">
                            <?php foreach (['reader_premium', 'author_premium'] as $slug) :
                                $plan = isset($plans[$slug]) && is_array($plans[$slug]) ? $plans[$slug] : null;
                                if ($plan === null) {
                                    continue;
                                }
                                $owned = ($slug === 'reader_premium' && $has_reader) || ($slug === 'author_premium' && $has_author);
                                $labels = hw_premium_perk_labels((array) ($plan['perks'] ?? []));
                                $renew = isset($periods[$slug]) ? mysql2date(get_option('date_format') ?: 'M j', $periods[$slug]) : '';
                                ?>
                                <article class="md-well m2p-plan<?php echo $owned ? ' on' : ''; ?>">
                                    <div class="m2p-h">
                                        <h3><?php echo esc_html((string) ($plan['label'] ?? $slug)); ?></h3>
                                        <?php if ($owned) : ?>
                                            <span class="md-chip ember"><?php esc_html_e('Active', 'default'); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="m2p-price"><b><?php echo esc_html($prices[$slug]); ?></b><span><?php esc_html_e('/ month', 'default'); ?></span></div>
                                    <?php if ($labels) : ?>
                                        <ul>
                                            <?php foreach ($labels as $label) : ?>
                                                <li><?php echo $check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html($label); ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                    <div class="m2p-act">
                                        <?php if ($owned && $renew !== '') : ?>
                                            <span class="md-chip"><?php echo esc_html(sprintf(__('Renews %s', 'default'), $renew)); ?></span>
                                        <?php elseif (!$logged_in) : ?>
                                            <a class="cbtn pri sm" href="<?php echo esc_url($login); ?>"><?php esc_html_e('Sign in', 'default'); ?></a>
                                        <?php endif; ?>
                                        <?php if ($owned) : ?>
                                            <button type="button" class="cbtn sm" data-hw-billing-portal <?php disabled(!$stripe_live); ?>><?php esc_html_e('Manage billing', 'default'); ?></button>
                                        <?php elseif ($logged_in) : ?>
                                            <button type="button" class="cbtn pri sm" data-hw-subscribe="<?php echo esc_attr($slug); ?>" <?php disabled(!$stripe_live); ?>>
                                                <?php echo $stripe_live ? esc_html__('Subscribe', 'default') : esc_html__('Coming soon', 'default'); ?>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </section>

                    <section class="lib-slab">
                        <header class="csh">
                            <h2 class="cst"><?php esc_html_e('Compare plans', 'default'); ?></h2>
                        </header>
                        <div class="md-well m2g-tw md-scroll">
                            <table class="m2g-table m2p-tab">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Perk', 'default'); ?></th>
                                        <th><?php esc_html_e('Free', 'default'); ?></th>
                                        <th><?php esc_html_e('Reader', 'default'); ?></th>
                                        <th><?php esc_html_e('Author', 'default'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($compare as $row) :
                                        $key = $row[0];
                                        $on_reader = !empty($reader_perks[$key]);
                                        $on_author = !empty($author_perks[$key]);
                                        if (!$row[2] && !$on_reader && !$on_author) {
                                            continue;
                                        }
                                        ?>
                                        <tr>
                                            <td><?php echo esc_html($row[1]); ?></td>
                                            <td><?php echo $row[2] ? '✓' : '—'; ?></td>
                                            <td><?php echo $on_reader ? '✓' : '—'; ?></td>
                                            <td><?php echo $on_author ? '✓' : '—'; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr>
                                        <td><?php esc_html_e('Organic ranking boost', 'default'); ?></td>
                                        <td><?php esc_html_e('Never', 'default'); ?></td>
                                        <td><?php esc_html_e('Never', 'default'); ?></td>
                                        <td><?php esc_html_e('Never', 'default'); ?></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section class="lib-slab">
                        <header class="csh">
                            <h2 class="cst"><?php esc_html_e('Your perks this month', 'default'); ?></h2>
                            <div class="cshr">
                                <a class="clay-pill section-link" href="<?php echo esc_url($wallet); ?>"><?php esc_html_e('Wallet', 'default'); ?><?php echo $arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
                            </div>
                        </header>
                        <div class="m2p-perks">
                            <div class="md-well m2p-pk">
                                <div class="pc-kick"><?php esc_html_e('Ember stipend', 'default'); ?></div>
                                <b><?php echo !empty($active_perks['monthly_embers_stipend']) ? esc_html__('Included', 'default') : '—'; ?></b>
                                <span><?php echo $has_reader || $has_author ? esc_html__('On your active plan', 'default') : esc_html__('Subscribe to credit a stipend', 'default'); ?></span>
                            </div>
                            <div class="md-well m2p-pk">
                                <div class="pc-kick"><?php esc_html_e('Seasonal cosmetic', 'default'); ?></div>
                                <b><?php echo !empty($active_perks['seasonal_cosmetics']) ? esc_html__('Included', 'default') : '—'; ?></b>
                                <span><?php esc_html_e('Claimed from Cosmetics when a season is live', 'default'); ?></span>
                            </div>
                            <div class="md-well m2p-pk">
                                <div class="pc-kick"><?php esc_html_e('Ads', 'default'); ?></div>
                                <b><?php echo !empty($active_perks['ad_free']) ? esc_html__('Reduced', 'default') : '—'; ?></b>
                                <span><?php esc_html_e('Fewer third-party ads in discovery', 'default'); ?></span>
                            </div>
                            <div class="md-well m2p-pk">
                                <div class="pc-kick"><?php esc_html_e('Offline downloads', 'default'); ?></div>
                                <b><?php echo !empty($active_perks['offline_download']) ? esc_html__('Included', 'default') : '—'; ?></b>
                                <span><?php esc_html_e('Chapters saved on this account', 'default'); ?></span>
                            </div>
                        </div>
                    </section>

                    <section class="lib-slab">
                        <header class="csh">
                            <h2 class="cst"><?php esc_html_e('Billing history', 'default'); ?></h2>
                            <div class="cshr"><span class="clay-pill lib-count"><?php echo esc_html((string) count($bills)); ?></span></div>
                        </header>
                        <div class="md-well m2p-bills">
                            <?php if (!$bills) : ?>
                                <p class="m2p-empty"><?php echo $logged_in ? esc_html__('No receipts yet.', 'default') : esc_html__('Sign in to see receipts.', 'default'); ?></p>
                            <?php else : ?>
                                <?php foreach ($bills as $bill) :
                                    $slug = (string) ($bill['plan_slug'] ?? '');
                                    $label = isset($plans[$slug]['label']) ? (string) $plans[$slug]['label'] : $slug;
                                    $when = !empty($bill['created_at']) ? mysql2date(get_option('date_format') ?: 'M j, Y', (string) $bill['created_at']) : '';
                                    ?>
                                    <div class="m2p-bill">
                                        <span><?php echo esc_html($when); ?></span>
                                        <b><?php echo esc_html($label); ?></b>
                                        <span><?php echo esc_html((string) ($bill['status'] ?? '')); ?></span>
                                        <?php if (($bill['status'] ?? '') === 'active') : ?>
                                            <button type="button" class="e-link" data-hw-billing-portal <?php disabled(!$stripe_live); ?>><?php esc_html_e('Receipt', 'default'); ?></button>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </section>
                </div>
                <div class="hw-premium__coming-soon">
                    <h2><?php esc_html_e('Coming soon', 'default'); ?></h2>
                    <a class="cbtn hw-premium__phone-guide" href="<?php echo esc_url($guide); ?>"><?php esc_html_e('Guidebook', 'default'); ?></a>
                </div>
            </div>
            <p class="m2p-note" data-hw-premium-msg hidden></p>
        </div>
        <?php
        return ob_get_clean();
    }
}
add_shortcode('hearthwrite_premium', 'hw_premium_shortcode');
