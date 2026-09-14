<?php
/**
 * Wallet hub — balances, buy Embers, ledger, dual-currency send.
 * Creator payouts live in Studio → Monetization.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_wallet_is_page')) {
    function hw_wallet_is_page() {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return false;
        }
        if ($post->post_name === 'wallet') {
            return true;
        }
        return has_shortcode((string) $post->post_content, 'hearthwrite_wallet');
    }
}

if (!function_exists('hw_wallet_ensure_page')) {
    function hw_wallet_ensure_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $stored_id = (int) get_option('hw_wallet_page_id', 0);
        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_status === 'publish') {
                return;
            }
        }
        $existing = get_page_by_path('wallet', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if ($existing->post_status !== 'publish') {
                wp_update_post(['ID' => $existing->ID, 'post_status' => 'publish']);
            }
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_wallet')) {
                wp_update_post(['ID' => $existing->ID, 'post_content' => '[hearthwrite_wallet]']);
            }
            update_option('hw_wallet_page_id', $existing->ID);
            return;
        }
        $page_id = wp_insert_post([
            'post_title' => 'Wallet',
            'post_name' => 'wallet',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_wallet]',
        ], true);
        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_wallet_page_id', (int) $page_id);
        }
    }
}
add_action('init', 'hw_wallet_ensure_page', 13);

if (!function_exists('hw_wallet_enqueue_assets')) {
    function hw_wallet_enqueue_assets() {
        if (is_admin() || !hw_wallet_is_page()) {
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
        if (wp_style_is('kchw-hw-design-tokens', 'registered') || wp_style_is('kchw-hw-design-tokens', 'enqueued')) {
            $deps[] = 'kchw-hw-design-tokens';
        }
        $embers_css = $dir . 'CSS/HearthWriteEmbers.css';
        if (is_readable($embers_css)) {
            wp_enqueue_style('hw-embers', $uri . 'CSS/HearthWriteEmbers.css', $deps, (string) filemtime($embers_css));
            $deps[] = 'hw-embers';
        }
        $css = $dir . 'CSS/HearthWriteWallet.css';
        if (is_readable($css)) {
            wp_enqueue_style('hw-wallet', $uri . 'CSS/HearthWriteWallet.css', $deps, (string) filemtime($css));
        }
        $js = $dir . 'JS/HearthWriteWallet.js';
        if (is_readable($js)) {
            $peer_bps = function_exists('hw_monetization_fee_bps_peer_embers')
                ? (int) hw_monetization_fee_bps_peer_embers()
                : 500;
            wp_enqueue_script('hw-wallet', $uri . 'JS/HearthWriteWallet.js', [], (string) filemtime($js), true);
            wp_localize_script('hw-wallet', 'hwWallet', [
                'ajax' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('hw_story_nonce'),
                'stripeLive' => function_exists('hw_monetization_stripe_configured') && hw_monetization_stripe_configured(),
                'checkoutLive' => function_exists('hw_embers_checkout_available')
                    ? hw_embers_checkout_available()
                    : (function_exists('hw_monetization_stripe_configured') && hw_monetization_stripe_configured()),
                'testCheckout' => function_exists('hw_embers_test_checkout_enabled') && hw_embers_test_checkout_enabled(),
                'premiumUrl' => home_url('/premium/'),
                'studioMonetizationUrl' => function_exists('hw_author_dashboard_panel_url')
                    ? hw_author_dashboard_panel_url('monetization')
                    : home_url('/studio/?hw_dashboard=monetization'),
                'peerEmberFeeBps' => $peer_bps,
                'i18n' => [
                    'error' => __('Something went wrong.', 'default'),
                    'checkoutSoon' => __('Purchases need Stripe keys in wp-config.php.', 'default'),
                    'testFulfilled' => __('Test purchase credited — no card charged.', 'default'),
                    'sentWisps' => __('Wisps sent.', 'default'),
                    'sentEmbers' => __('Embers sent.', 'default'),
                    'notFound' => __('User not found.', 'default'),
                    'feeHint' => __('Recipient receives this after the %s%% platform fee.', 'default'),
                ],
            ]);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_wallet_enqueue_assets', 45);

add_filter('body_class', static function ($classes) {
    if (function_exists('hw_wallet_is_page') && hw_wallet_is_page()) {
        $classes[] = 'hw-wallet-page';
        $classes[] = 'hw-hide-entry-title';
    }
    return $classes;
});

if (!function_exists('hw_wallet_format_money')) {
    function hw_wallet_format_money($cents) {
        return '$' . number_format_i18n(max(0, (int) $cents) / 100, 2);
    }
}

if (!function_exists('hw_wallet_icon')) {
    function hw_wallet_icon($name) {
        if (function_exists('hw_icon')) {
            return hw_icon($name, 'hw-wallet__glyph-svg');
        }
        return '';
    }
}

if (!function_exists('hw_wallet_shortcode')) {
    function hw_wallet_shortcode() {
        if (!is_user_logged_in()) {
            $login = wp_login_url(home_url('/wallet/'));
            ob_start();
            ?>
            <div class="hw-wallet" data-hw-wallet>
                <div class="hw-wallet__guest-card">
                    <div class="hw-wallet__guest-mark" aria-hidden="true"><?php echo hw_wallet_icon('fire'); // phpcs:ignore ?></div>
                    <h1 class="hw-wallet__title"><?php esc_html_e('Wallet', 'default'); ?></h1>
                    <p class="hw-wallet__lead"><?php esc_html_e('Sign in to view Embers, Wisps, and send currency to other members.', 'default'); ?></p>
                    <a class="hw-wallet__cta" href="<?php echo esc_url($login); ?>"><?php esc_html_e('Sign in', 'default'); ?></a>
                </div>
            </div>
            <?php
            return ob_get_clean();
        }

        $uid = get_current_user_id();
        if (function_exists('hw_embers_try_daily_visit_grant')) {
            hw_embers_try_daily_visit_grant($uid);
        }
        $wallet = function_exists('hw_embers_wallet_summary') ? hw_embers_wallet_summary($uid) : [];
        $embers = (int) ($wallet['balance'] ?? 0);
        $wisps = (int) ($wallet['wisps'] ?? 0);
        $embers_label = function_exists('hw_embers_label') ? hw_embers_label(true) : __('Embers', 'default');
        $wisps_label = function_exists('hw_wisps_label') ? hw_wisps_label(true) : __('Wisps', 'default');
        $packs = function_exists('hw_ember_packs') ? hw_ember_packs() : [];
        $stripe_live = function_exists('hw_monetization_stripe_configured') && hw_monetization_stripe_configured();
        $recent = isset($wallet['recent']) && is_array($wallet['recent']) ? $wallet['recent'] : [];
        $purchase = isset($_GET['purchase']) ? sanitize_key(wp_unslash((string) $_GET['purchase'])) : '';
        $gift = function_exists('hw_embers_gift_hearth_amount') ? (int) hw_embers_gift_hearth_amount($uid) : 5;
        $peer_bps = function_exists('hw_monetization_fee_bps_peer_embers') ? (int) hw_monetization_fee_bps_peer_embers() : 500;
        $peer_pct = round($peer_bps / 100, 1);
        $studio_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('monetization')
            : home_url('/studio/?hw_dashboard=monetization');
        $wisps_guide_url = function_exists('hw_guidebook_topic_url')
            ? hw_guidebook_topic_url('wisps')
            : home_url('/guidebook/topic/wisps/');
        $checkout_live = function_exists('hw_embers_checkout_available')
            ? hw_embers_checkout_available()
            : $stripe_live;
        $test_checkout = function_exists('hw_embers_test_checkout_enabled') && hw_embers_test_checkout_enabled();

        ob_start();
        ?>
        <div class="hw-wallet" data-hw-wallet data-embers="<?php echo esc_attr((string) $embers); ?>" data-wisps="<?php echo esc_attr((string) $wisps); ?>">
            <header class="hw-wallet__header">
                <p class="hw-wallet__eyebrow"><?php esc_html_e('Member wallet', 'default'); ?></p>
                <h1 class="hw-wallet__title"><?php esc_html_e('Wallet', 'default'); ?></h1>
                <p class="hw-wallet__lead"><?php esc_html_e('Embers are purchased for the marketplace. Wisps are earned for soft boosts. Neither buys rankings or Trust.', 'default'); ?></p>
                <?php if ($purchase === 'success') : ?>
                    <p class="hw-wallet__banner hw-wallet__banner--ok"><?php esc_html_e('Purchase complete. Embers will appear once payment confirms.', 'default'); ?></p>
                <?php elseif ($purchase === 'cancel') : ?>
                    <p class="hw-wallet__banner"><?php esc_html_e('Checkout canceled — no charge was made.', 'default'); ?></p>
                <?php endif; ?>
            </header>

            <div class="hw-wallet__layout">
                <nav class="hw-wallet__rail" aria-label="<?php esc_attr_e('Wallet sections', 'default'); ?>">
                    <a class="hw-wallet__rail-link is-active" href="#balances" data-hw-wallet-nav="balances"><?php esc_html_e('Balances', 'default'); ?></a>
                    <a class="hw-wallet__rail-link" href="#buy" data-hw-wallet-nav="buy"><?php esc_html_e('Buy Embers', 'default'); ?></a>
                    <a class="hw-wallet__rail-link" href="#send" data-hw-wallet-nav="send"><?php esc_html_e('Send', 'default'); ?></a>
                    <a class="hw-wallet__rail-link" href="#ledger" data-hw-wallet-nav="ledger"><?php esc_html_e('Activity', 'default'); ?></a>
                    <a class="hw-wallet__rail-link" href="<?php echo esc_url(home_url('/premium/')); ?>"><?php esc_html_e('Premium', 'default'); ?></a>
                    <a class="hw-wallet__rail-link" href="<?php echo esc_url(home_url('/cosmetics/')); ?>"><?php esc_html_e('Cosmetics', 'default'); ?></a>
                    <a class="hw-wallet__rail-link" href="<?php echo esc_url($studio_url); ?>"><?php esc_html_e('Creator payouts', 'default'); ?></a>
                </nav>

                <div class="hw-wallet__main">
                    <section class="hw-wallet__panel" id="balances" data-hw-wallet-panel="balances">
                        <div class="hw-wallet__panel-head">
                            <h2><?php esc_html_e('Your hearth currencies', 'default'); ?></h2>
                            <p><?php esc_html_e('Embers power marketplace spend. Wisps come from reading and presence.', 'default'); ?></p>
                        </div>
                        <div class="hw-wallet__balance-grid">
                            <article class="hw-wallet__coin hw-wallet__coin--embers">
                                <div class="hw-wallet__coin-wash" aria-hidden="true"></div>
                                <div class="hw-wallet__coin-top">
                                    <span class="hw-wallet__coin-icon" aria-hidden="true"><?php echo hw_wallet_icon('fire'); // phpcs:ignore ?></span>
                                </div>
                                <p class="hw-wallet__coin-label"><?php echo esc_html($embers_label); ?></p>
                                <p class="hw-wallet__coin-value" data-hw-embers-balance><?php echo esc_html(number_format_i18n($embers)); ?></p>
                                <p class="hw-wallet__coin-blurb"><?php esc_html_e('Bought with real money. Spend on tips, Jobs stakes, and marketplace placements.', 'default'); ?></p>
                                <button type="button" class="hw-wallet__btn hw-wallet__btn--ember" data-hw-wallet-jump="buy"><?php esc_html_e('Buy more', 'default'); ?></button>
                            </article>
                            <article class="hw-wallet__coin hw-wallet__coin--wisps">
                                <div class="hw-wallet__coin-wash" aria-hidden="true"></div>
                                <div class="hw-wallet__coin-top">
                                    <span class="hw-wallet__coin-icon" aria-hidden="true"><?php echo hw_wallet_icon('wisp'); // phpcs:ignore ?></span>
                                </div>
                                <p class="hw-wallet__coin-label"><?php echo esc_html($wisps_label); ?></p>
                                <p class="hw-wallet__coin-value" data-hw-wisps-balance><?php echo esc_html(number_format_i18n($wisps)); ?></p>
                                <p class="hw-wallet__coin-blurb"><?php esc_html_e('Earned through reading and presence. Use for overlay boosts or send to friends.', 'default'); ?></p>
                                <a class="hw-wallet__btn hw-wallet__btn--wisp" href="<?php echo esc_url($wisps_guide_url); ?>"><?php esc_html_e('Earn More', 'default'); ?></a>
                            </article>
                        </div>
                    </section>

                    <section class="hw-wallet__panel" id="buy" data-hw-wallet-panel="buy" hidden>
                        <div class="hw-wallet__panel-head">
                            <h2><?php esc_html_e('Buy Embers', 'default'); ?></h2>
                            <p><?php esc_html_e('Secure Stripe checkout. Credits land after the payment webhook confirms — never before.', 'default'); ?></p>
                        </div>
                        <?php if ($test_checkout) : ?>
                            <p class="hw-wallet__hint hw-wallet__hint--ok"><?php esc_html_e('Local test checkout is on — purchases credit Embers instantly with no card charge. Add Stripe keys for live payments.', 'default'); ?></p>
                        <?php elseif (!$stripe_live) : ?>
                            <p class="hw-wallet__hint"><?php esc_html_e('Add HW_STRIPE_PUBLISHABLE_KEY and HW_STRIPE_SECRET_KEY to wp-config.php to enable live checkout.', 'default'); ?></p>
                        <?php endif; ?>
                        <div class="hw-wallet__pack-grid">
                            <?php
                            $i = 0;
                            $tier_names = [
                                'ember_100' => __('Spark', 'default'),
                                'ember_500' => __('Kindling', 'default'),
                                'ember_1200' => __('Hearthfire', 'default'),
                            ];
                            foreach ($packs as $pack_id => $pack) :
                                $i++;
                                $featured = $i === 2;
                                $pack_embers = (int) ($pack['embers'] ?? 0);
                                $raw_label = trim((string) ($pack['label'] ?? ''));
                                $tier = isset($tier_names[$pack_id])
                                    ? $tier_names[$pack_id]
                                    : $raw_label;
                                if ($raw_label !== '' && preg_match('/^\d/', $raw_label) && isset($tier_names[$pack_id])) {
                                    $tier = $tier_names[$pack_id];
                                } elseif ($raw_label !== '' && !preg_match('/^\d/', $raw_label)) {
                                    $tier = $raw_label;
                                }
                                ?>
                                <article class="hw-wallet__pack<?php echo $featured ? ' hw-wallet__pack--featured' : ''; ?>" style="--hw-pack-i: <?php echo esc_attr((string) $i); ?>" data-pack-embers="<?php echo esc_attr((string) $pack_embers); ?>">
                                    <?php if ($featured) : ?>
                                        <span class="hw-wallet__pack-badge"><?php esc_html_e('Popular', 'default'); ?></span>
                                    <?php endif; ?>
                                    <div class="hw-wallet__pack-icon" aria-hidden="true">
                                        <span class="hw-wallet__pack-embers-burst"></span>
                                        <?php echo hw_wallet_icon('fire'); // phpcs:ignore ?>
                                    </div>
                                    <p class="hw-wallet__pack-tier"><?php echo esc_html($tier !== '' ? $tier : (string) $pack_id); ?></p>
                                    <p class="hw-wallet__pack-embers">
                                        <span><?php echo esc_html(number_format_i18n($pack_embers)); ?></span>
                                        <small><?php echo esc_html($embers_label); ?></small>
                                    </p>
                                    <p class="hw-wallet__pack-price"><?php echo esc_html(hw_wallet_format_money((int) ($pack['amount_cents'] ?? 0))); ?></p>
                                    <button
                                        type="button"
                                        class="hw-wallet__btn hw-wallet__btn--primary"
                                        data-hw-buy-embers="<?php echo esc_attr((string) $pack_id); ?>"
                                        <?php disabled(!$checkout_live); ?>
                                    >
                                        <?php
                                        if ($checkout_live) {
                                            echo $test_checkout
                                                ? esc_html__('Purchase (test)', 'default')
                                                : esc_html__('Purchase', 'default');
                                        } else {
                                            echo esc_html__('Unavailable', 'default');
                                        }
                                        ?>
                                    </button>
                                </article>
                            <?php endforeach; ?>
                        </div>
                        <p class="hw-wallet__msg" data-hw-wallet-msg="buy" hidden></p>
                    </section>

                    <section class="hw-wallet__panel" id="send" data-hw-wallet-panel="send" hidden>
                        <div class="hw-wallet__panel-head">
                            <h2><?php esc_html_e('Send to a member', 'default'); ?></h2>
                            <p><?php esc_html_e('Look up a username, confirm their identity, then choose Embers or Wisps. Transfers are final.', 'default'); ?></p>
                        </div>
                        <form class="hw-wallet__transfer" data-hw-currency-transfer data-currency="embers" novalidate>
                            <label class="hw-wallet__label">
                                <span><?php esc_html_e('Recipient username', 'default'); ?></span>
                                <input type="text" name="username" data-hw-transfer-username autocomplete="off" spellcheck="false" maxlength="60" placeholder="<?php esc_attr_e('username', 'default'); ?>" />
                            </label>
                            <div class="hw-wallet__lookup" data-hw-transfer-lookup hidden></div>

                            <fieldset class="hw-wallet__currency-pick">
                                <legend><?php esc_html_e('Currency', 'default'); ?></legend>
                                <label class="hw-wallet__currency-opt hw-wallet__currency-opt--embers">
                                    <input type="radio" name="currency" value="embers" data-hw-transfer-currency checked />
                                    <span class="hw-wallet__currency-card">
                                        <span class="hw-wallet__currency-card-glow" aria-hidden="true"></span>
                                        <span class="hw-wallet__currency-card-icon" aria-hidden="true"><?php echo hw_wallet_icon('fire'); // phpcs:ignore ?></span>
                                        <strong><?php echo esc_html($embers_label); ?></strong>
                                        <small><?php echo esc_html(sprintf(__('%s%% platform fee', 'default'), (string) $peer_pct)); ?></small>
                                    </span>
                                </label>
                                <label class="hw-wallet__currency-opt hw-wallet__currency-opt--wisps">
                                    <input type="radio" name="currency" value="wisps" data-hw-transfer-currency />
                                    <span class="hw-wallet__currency-card">
                                        <span class="hw-wallet__currency-card-glow" aria-hidden="true"></span>
                                        <span class="hw-wallet__currency-card-icon" aria-hidden="true"><?php echo hw_wallet_icon('wisp'); // phpcs:ignore ?></span>
                                        <strong><?php echo esc_html($wisps_label); ?></strong>
                                        <small><?php esc_html_e('No fee · soft ledger', 'default'); ?></small>
                                    </span>
                                </label>
                            </fieldset>

                            <label class="hw-wallet__label">
                                <span><?php esc_html_e('Amount', 'default'); ?></span>
                                <input type="number" name="amount" data-hw-transfer-amount min="1" max="5000" step="1" value="<?php echo esc_attr((string) max(1, $gift)); ?>" />
                            </label>
                            <p class="hw-wallet__fee-hint" data-hw-transfer-fee-hint hidden></p>
                            <label class="hw-wallet__confirm">
                                <input type="checkbox" data-hw-transfer-tos />
                                <span><?php esc_html_e('I verified the recipient and understand transfers cannot be reversed by support.', 'default'); ?></span>
                            </label>
                            <button type="submit" class="hw-wallet__btn hw-wallet__btn--primary" data-hw-transfer-send disabled>
                                <?php esc_html_e('Send', 'default'); ?>
                            </button>
                            <p class="hw-wallet__msg" data-hw-transfer-msg hidden></p>
                        </form>
                    </section>

                    <section class="hw-wallet__panel" id="ledger" data-hw-wallet-panel="ledger" hidden>
                        <div class="hw-wallet__panel-head">
                            <h2><?php esc_html_e('Recent activity', 'default'); ?></h2>
                        </div>
                        <?php if ($recent) : ?>
                            <ul class="hw-wallet__activity">
                                <?php foreach ($recent as $row) : ?>
                                    <li>
                                        <span class="hw-wallet__activity-label"><?php echo esc_html((string) ($row['label'] ?? '')); ?></span>
                                        <span class="hw-wallet__activity-amt <?php echo ((int) ($row['amount'] ?? 0) < 0) ? 'is-spend' : 'is-earn'; ?>">
                                            <?php echo esc_html(((int) ($row['amount'] ?? 0) < 0 ? '' : '+') . (string) (int) ($row['amount'] ?? 0)); ?>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else : ?>
                            <p class="hw-wallet__hint"><?php esc_html_e('No ledger activity yet.', 'default'); ?></p>
                        <?php endif; ?>
                    </section>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}
add_shortcode('hearthwrite_wallet', 'hw_wallet_shortcode');
