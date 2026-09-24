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
        $sub = isset($_GET['sub']) ? sanitize_key(wp_unslash((string) $_GET['sub'])) : '';
        $login = wp_login_url(home_url('/premium/'));

        ob_start();
        ?>
        <div class="hw-premium" data-hw-premium>
            <header class="hw-premium__hero">
                <p class="hw-premium__eyebrow"><?php esc_html_e('Hearthwrite Premium', 'default'); ?></p>
                <h1 class="hw-premium__title"><?php esc_html_e('Keep the hearth warm', 'default'); ?></h1>
                <p class="hw-premium__lead">
                    <?php esc_html_e('Support the platform and unlock comfort perks. Premium never buys organic rankings, Trust, or Arena votes.', 'default'); ?>
                </p>
                <?php if ($sub === 'success') : ?>
                    <p class="hw-premium__banner hw-premium__banner--ok"><?php esc_html_e('Welcome — your subscription will activate once Stripe confirms.', 'default'); ?></p>
                <?php elseif ($sub === 'cancel') : ?>
                    <p class="hw-premium__banner"><?php esc_html_e('Checkout canceled.', 'default'); ?></p>
                <?php endif; ?>
            </header>

            <?php if (!$logged_in) : ?>
                <div class="hw-premium__guest">
                    <a class="hw-premium__cta" href="<?php echo esc_url($login); ?>"><?php esc_html_e('Sign in to subscribe', 'default'); ?></a>
                </div>
            <?php elseif ($has_reader || $has_author) : ?>
                <div class="hw-premium__status">
                    <p>
                        <?php
                        if ($has_reader && $has_author) {
                            esc_html_e('You have Reader Premium and Author Premium.', 'default');
                        } elseif ($has_reader) {
                            esc_html_e('You have Reader Premium.', 'default');
                        } else {
                            esc_html_e('You have Author Premium.', 'default');
                        }
                        ?>
                    </p>
                    <button type="button" class="hw-premium__btn hw-premium__btn--ghost" data-hw-billing-portal <?php disabled(!$stripe_live); ?>>
                        <?php esc_html_e('Manage billing', 'default'); ?>
                    </button>
                </div>
            <?php endif; ?>

            <div class="hw-premium__plans">
                <?php foreach ($plans as $slug => $plan) :
                    $perks = hw_premium_perk_labels((array) ($plan['perks'] ?? []));
                    $owned = ($slug === 'reader_premium' && $has_reader) || ($slug === 'author_premium' && $has_author);
                    ?>
                    <article class="hw-premium__plan">
                        <h2><?php echo esc_html((string) ($plan['label'] ?? $slug)); ?></h2>
                        <p class="hw-premium__audience">
                            <?php echo esc_html(($plan['audience'] ?? '') === 'author' ? __('For authors', 'default') : __('For readers', 'default')); ?>
                        </p>
                        <?php if ($perks) : ?>
                            <ul class="hw-premium__perks">
                                <?php foreach ($perks as $label) : ?>
                                    <li><?php echo esc_html($label); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <?php if ($owned) : ?>
                            <span class="hw-premium__owned"><?php esc_html_e('Active', 'default'); ?></span>
                        <?php elseif ($logged_in) : ?>
                            <button
                                type="button"
                                class="hw-premium__btn hw-premium__btn--primary"
                                data-hw-subscribe="<?php echo esc_attr((string) $slug); ?>"
                                <?php disabled(!$stripe_live); ?>
                            >
                                <?php echo $stripe_live ? esc_html__('Subscribe', 'default') : esc_html__('Coming soon', 'default'); ?>
                            </button>
                        <?php else : ?>
                            <a class="hw-premium__btn hw-premium__btn--primary" href="<?php echo esc_url($login); ?>"><?php esc_html_e('Sign in', 'default'); ?></a>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
            <p class="hw-premium__msg" data-hw-premium-msg hidden></p>
            <p class="hw-premium__footnote">
                <a href="<?php echo esc_url(home_url('/wallet/')); ?>"><?php esc_html_e('Open Wallet for Embers & payouts', 'default'); ?></a>
            </p>
        </div>
        <?php
        return ob_get_clean();
    }
}
add_shortcode('hearthwrite_premium', 'hw_premium_shortcode');
