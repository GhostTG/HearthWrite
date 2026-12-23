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
        $key = sanitize_key((string) $name);
        if (($key === 'fire' || $key === 'ember' || $key === 'embers') && function_exists('hw_currency_icon_svg')) {
            return hw_currency_icon_svg('ember', 'hw-wallet__glyph-svg');
        }
        if (($key === 'wisp' || $key === 'wisps') && function_exists('hw_currency_icon_svg')) {
            return hw_currency_icon_svg('wisp', 'hw-wallet__glyph-svg');
        }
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
            <div class="hw-wallet lib md md-wallet" data-hw-wallet>
                <div class="lib-top">
                    <h1 class="lib-h1"><?php esc_html_e('Wallet', 'default'); ?></h1>
                </div>
                <section class="lib-slab">
                    <p class="hw-wallet__hint"><?php esc_html_e('Sign in to view Embers, Wisps, and send currency to other members.', 'default'); ?></p>
                    <a class="cbtn pri" href="<?php echo esc_url($login); ?>"><?php esc_html_e('Sign in', 'default'); ?></a>
                </section>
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
        $escrow_held = (int) ($wallet['escrow_held'] ?? 0);
        $escrow_jobs = (int) ($wallet['escrow_jobs'] ?? 0);
        $escrow_wisps_held = (int) ($wallet['escrow_wisps_held'] ?? 0);
        $escrow_wisps_jobs = (int) ($wallet['escrow_wisps_jobs'] ?? 0);
        $escrow_caption_jobs = $escrow_jobs + $escrow_wisps_jobs;
        $escrow_caption = sprintf(
            _n('Held in escrow · %s job', 'Held in escrow · %s jobs', $escrow_caption_jobs, 'default'),
            number_format_i18n($escrow_caption_jobs)
        );
        $embers_label = function_exists('hw_embers_label') ? hw_embers_label(true) : __('Embers', 'default');
        $wisps_label = function_exists('hw_wisps_label') ? hw_wisps_label(true) : __('Wisps', 'default');
        $packs = function_exists('hw_ember_packs') ? hw_ember_packs() : [];
        $stripe_live = function_exists('hw_monetization_stripe_configured') && hw_monetization_stripe_configured();
        $recent = isset($wallet['recent']) && is_array($wallet['recent']) ? $wallet['recent'] : [];
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
        $purchase = isset($_GET['purchase']) ? sanitize_key(wp_unslash((string) $_GET['purchase'])) : '';
        $gift = function_exists('hw_embers_gift_hearth_amount') ? (int) hw_embers_gift_hearth_amount($uid) : 5;
        $peer_bps = function_exists('hw_monetization_fee_bps_peer_embers') ? (int) hw_monetization_fee_bps_peer_embers() : 500;
        $peer_pct = round($peer_bps / 100, 1);
        $studio_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('monetization')
            : home_url('/studio/?hw_dashboard=monetization');
        $checkout_live = function_exists('hw_embers_checkout_available')
            ? hw_embers_checkout_available()
            : $stripe_live;

        $earn_cap = isset($wallet['earn_cap']) && is_array($wallet['earn_cap']) ? $wallet['earn_cap'] : [];
        $earn_max = max(1, (int) ($earn_cap['cap'] ?? 100));
        $earn_rem = max(0, (int) ($earn_cap['remaining'] ?? $earn_max));
        $earn_used = max(0, min($earn_max, $earn_max - $earn_rem));
        $earn_pct = (int) round(($earn_used / $earn_max) * 100);
        $ember_usd_val = '$' . number_format_i18n($embers / 100, 2);

        $escrow_parts = [];
        if ($escrow_held > 0) {
            $escrow_parts[] = sprintf('%s %s', number_format_i18n($escrow_held), $embers_label);
        }
        if ($escrow_wisps_held > 0) {
            $escrow_parts[] = sprintf('%s %s', number_format_i18n($escrow_wisps_held), $wisps_label);
        }
        $escrow_summary = $escrow_parts
            ? sprintf(
                /* translators: 1: amount list, 2: job count */
                _n('%1$s in escrow · %2$s job', '%1$s in escrow · %2$s jobs', $escrow_caption_jobs, 'default'),
                implode(' · ', $escrow_parts),
                number_format_i18n($escrow_caption_jobs)
            )
            : __('No active escrow holds', 'default');

        $render_ember_pile = static function ($tier) {
            $e = static function ($cls) {
                $svg = function_exists('hw_currency_icon_svg') ? hw_currency_icon_svg('ember', 'm2w-pile-svg') : '';
                return '<span class="m2w-pile-item ' . esc_attr($cls) . '" aria-hidden="true">' . $svg . '</span>';
            };
            if ($tier <= 1) {
                return '<div class="m2w-pile m2w-pile--1">' . $e('is-p1-main') . '</div>';
            }
            if ($tier === 2) {
                return '<div class="m2w-pile m2w-pile--2">'
                    . $e('is-back is-p2-back')
                    . $e('is-p2-front')
                    . '</div>';
            }
            if ($tier === 3) {
                return '<div class="m2w-pile m2w-pile--3">'
                    . $e('is-back is-p3-left')
                    . $e('is-back is-p3-right')
                    . $e('is-p3-center')
                    . '</div>';
            }
            return '<div class="m2w-pile m2w-pile--4">'
                . '<span class="m2w-pile-glow" aria-hidden="true"></span>'
                . $e('is-p4-apex')
                . $e('is-back is-p4-left')
                . $e('is-back is-p4-right')
                . $e('is-p4-front')
                . '</div>';
        };

        $default_send_amt = max(1, (int) $gift);
        if ($default_send_amt < 25) {
            $default_send_amt = 50;
        }

        ob_start();
        ?>
        <div class="hw-wallet lib md md-wallet" data-hw-wallet data-embers="<?php echo esc_attr((string) $embers); ?>" data-wisps="<?php echo esc_attr((string) $wisps); ?>">
            <div class="lib-top">
                <h1 class="lib-h1"><?php esc_html_e('Wallet', 'default'); ?></h1>
                <div class="lib-top-r">
                    <a class="cbtn" href="<?php echo esc_url(home_url('/cosmetics/')); ?>"><?php esc_html_e('Cosmetics', 'default'); ?></a>
                    <a class="cbtn" href="<?php echo esc_url(home_url('/premium/')); ?>"><?php esc_html_e('Premium', 'default'); ?></a>
                    <a class="cbtn" href="<?php echo esc_url($studio_url); ?>"><?php esc_html_e('Creator payouts →', 'default'); ?></a>
                </div>
            </div>
            <?php if ($purchase === 'success') : ?>
                <p class="hw-wallet__banner is-ok"><?php esc_html_e('Purchase complete. Embers will appear once payment confirms.', 'default'); ?></p>
            <?php elseif ($purchase === 'cancel') : ?>
                <p class="hw-wallet__banner"><?php esc_html_e('Checkout canceled — no charge was made.', 'default'); ?></p>
            <?php endif; ?>

            <div class="m2w-top-grid">
                <section class="lib-slab m2w-hero" id="balances" data-hw-wallet-panel="balances">
                    <header class="csh">
                        <h2 class="cst"><?php esc_html_e('Balances', 'default'); ?></h2>
                        <div class="cshr">
                            <span class="m2w-esc-chip" data-hw-escrow-held><?php echo esc_html($escrow_summary); ?></span>
                        </div>
                    </header>
                    <div class="m2w-bal-grid">
                        <article class="m2w-bal-card m2w-bal-card--ember">
                            <div class="m2w-bal-id">
                                <span class="m2w-bal-ico" aria-hidden="true"><?php echo hw_wallet_icon('fire'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <div>
                                    <b class="m2w-bal-num" data-hw-embers-balance><?php echo esc_html(number_format_i18n($embers)); ?></b>
                                    <span class="m2w-bal-unit"><?php echo esc_html($embers_label); ?></span>
                                </div>
                            </div>
                            <div class="m2w-bal-meta">
                                <span><?php esc_html_e('Cash-backed balance', 'default'); ?></span>
                                <strong><?php echo esc_html(sprintf(/* translators: %s: USD value */ __('%s value', 'default'), $ember_usd_val)); ?></strong>
                            </div>
                        </article>

                        <article class="m2w-bal-card m2w-bal-card--wisp">
                            <div class="m2w-bal-id">
                                <span class="m2w-bal-ico" aria-hidden="true"><?php echo hw_wallet_icon('wisp'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <div>
                                    <b class="m2w-bal-num" data-hw-wisps-balance><?php echo esc_html(number_format_i18n($wisps)); ?></b>
                                    <span class="m2w-bal-unit"><?php echo esc_html($wisps_label); ?></span>
                                </div>
                            </div>
                            <div class="m2w-prog-wrap">
                                <div class="m2w-bal-meta">
                                    <span><?php esc_html_e('Daily earn room', 'default'); ?></span>
                                    <strong class="is-wisp"><?php echo esc_html(sprintf('%d / %d', $earn_used, $earn_max)); ?></strong>
                                </div>
                                <div class="m2w-prog-track" aria-hidden="true"><span class="m2w-prog-fill" style="width:<?php echo esc_attr((string) $earn_pct); ?>%"></span></div>
                            </div>
                        </article>
                    </div>
                </section>

                <section class="lib-slab m2w-send" id="send" data-hw-wallet-panel="send">
                    <form class="m2w-form" data-hw-currency-transfer data-currency="wisps" novalidate>
                        <header class="csh m2w-send-hd">
                            <h2 class="cst"><?php esc_html_e('Quick Send', 'default'); ?></h2>
                            <div class="m2w-seg" role="radiogroup" aria-label="<?php esc_attr_e('Currency', 'default'); ?>">
                                <label class="m2w-seg-opt">
                                    <input type="radio" name="currency" value="wisps" data-hw-transfer-currency checked />
                                    <span><?php echo function_exists('hw_currency_icon_svg') ? hw_currency_icon_svg('wisp') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html($wisps_label); ?></span>
                                </label>
                                <label class="m2w-seg-opt">
                                    <input type="radio" name="currency" value="embers" data-hw-transfer-currency />
                                    <span><?php echo function_exists('hw_currency_icon_svg') ? hw_currency_icon_svg('ember') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html($embers_label); ?></span>
                                </label>
                            </div>
                        </header>

                        <div class="m2w-qs-row">
                            <input class="e-in" type="text" name="username" data-hw-transfer-username autocomplete="off" spellcheck="false" maxlength="60" placeholder="<?php esc_attr_e('@username', 'default'); ?>" aria-label="<?php esc_attr_e('Recipient username', 'default'); ?>" />
                            <div class="m2w-amt-input-wrap">
                                <input class="e-in m2w-amt-in" type="number" name="amount" data-hw-transfer-amount min="1" max="5000" step="1" value="<?php echo esc_attr((string) $default_send_amt); ?>" aria-label="<?php esc_attr_e('Amount', 'default'); ?>" />
                                <span class="m2w-amt-unit" data-hw-transfer-unit><?php echo esc_html($wisps_label); ?></span>
                            </div>
                        </div>

                        <div class="m2w-amt-pills" role="group" aria-label="<?php esc_attr_e('Preset amounts', 'default'); ?>">
                            <?php foreach ([25, 50, 100, 250] as $preset) : ?>
                                <button type="button" class="m2w-amt-pill<?php echo $preset === $default_send_amt ? ' is-on' : ''; ?>" data-hw-amt-preset="<?php echo esc_attr((string) $preset); ?>"><?php echo esc_html((string) $preset); ?></button>
                            <?php endforeach; ?>
                        </div>

                        <div data-hw-transfer-lookup hidden></div>
                        <p class="hw-wallet__fee-hint" data-hw-transfer-fee-hint hidden></p>

                        <label class="hw-wallet__confirm">
                            <input type="checkbox" data-hw-transfer-tos />
                            <span><?php esc_html_e('I verified the recipient and understand transfers cannot be reversed.', 'default'); ?></span>
                        </label>

                        <button type="submit" class="cbtn pri m2-block" data-hw-transfer-send disabled>
                            <?php echo esc_html(sprintf(/* translators: 1: amount, 2: currency */ __('Send %1$d %2$s', 'default'), $default_send_amt, $wisps_label)); ?>
                        </button>
                        <p class="hw-wallet__msg" data-hw-transfer-msg hidden></p>
                    </form>
                </section>
            </div>

            <div class="m2w-bot-grid">
                <section class="lib-slab m2w-buy" id="buy" data-hw-wallet-panel="buy">
                    <header class="csh">
                        <h2 class="cst"><?php esc_html_e('Buy Embers', 'default'); ?></h2>
                        <div class="cshr"><span class="section-link"><?php esc_html_e('Instant delivery', 'default'); ?></span></div>
                    </header>
                    <div class="m2w-packs">
                        <?php
                        $i = 0;
                        $tier_names = [
                            'ember_500' => __('Spark', 'default'),
                            'ember_1000' => __('Kindling', 'default'),
                            'ember_2500' => __('Hearthfire', 'default'),
                            'ember_5000' => __('Bonfire', 'default'),
                        ];
                        foreach ($packs as $pack_id => $pack) :
                            $i++;
                            $featured = $i === 2;
                            $pack_embers = (int) ($pack['embers'] ?? 0);
                            $raw_label = trim((string) ($pack['label'] ?? ''));
                            $tier = $raw_label;
                            if ($raw_label === '' || preg_match('/^\d/', $raw_label)) {
                                $tier = $tier_names[$pack_id] ?? $raw_label;
                            }
                            ?>
                            <article class="md-well m2w-pack<?php echo $featured ? ' pop' : ''; ?>">
                                <?php if ($featured) : ?>
                                    <span class="m2w-pop-badge"><?php esc_html_e('Popular', 'default'); ?></span>
                                <?php endif; ?>
                                <h3 class="m2w-pack-title"><?php echo esc_html($tier !== '' ? $tier : (string) $pack_id); ?></h3>
                                <div class="m2w-pack-stage">
                                    <?php echo $render_ember_pile($i); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                </div>
                                <div class="m2w-pack-foot">
                                    <div class="m2w-pe"><b><?php echo esc_html(number_format_i18n($pack_embers)); ?></b><span><?php echo esc_html($embers_label); ?></span></div>
                                    <p class="m2w-pp"><?php echo esc_html(hw_wallet_format_money((int) ($pack['amount_cents'] ?? 0))); ?></p>
                                </div>
                                <button type="button" class="cbtn<?php echo $featured ? ' pri' : ''; ?> m2-block" data-hw-buy-embers="<?php echo esc_attr((string) $pack_id); ?>" <?php disabled(!$checkout_live); ?>>
                                    <?php
                                    if ($checkout_live) {
                                        echo esc_html__('Purchase', 'default');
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

                <section class="lib-slab m2w-activity" id="ledger" data-hw-wallet-panel="ledger">
                    <header class="csh">
                        <h2 class="cst"><?php esc_html_e('Recent Activity', 'default'); ?></h2>
                        <div class="cshr"><span class="clay-pill lib-count"><?php echo esc_html((string) count($recent)); ?></span></div>
                    </header>
                    <?php if ($recent) : ?>
                        <div class="m2w-ledger">
                            <?php foreach ($recent as $row) :
                                $amt = (int) ($row['amount'] ?? 0);
                                $row_label = (string) ($row['label'] ?? '');
                                $row_label_low = strtolower($row_label);
                                $row_cur = strtolower((string) ($row['currency'] ?? ''));
                                $is_wisp_row = (
                                    $row_cur === 'wisp'
                                    || $row_cur === 'wisps'
                                    || $row_cur === 'wsp'
                                    || strpos($row_label_low, 'wisp') !== false
                                    || strpos($row_label_low, 'reading engagement') !== false
                                    || strpos($row_label_low, 'daily hearth visit') !== false
                                    || strpos($row_label_low, 'offered to the hearth') !== false
                                    || strpos($row_label_low, 'streak') !== false
                                );
                                $amt_cls = ($amt < 0 ? 'spend' : 'earn') . ($is_wisp_row ? ' is-wisp' : ' is-ember');
                                ?>
                                <div class="m2w-row">
                                    <span class="jt-med" aria-hidden="true"><?php echo hw_wallet_icon($is_wisp_row ? 'wisp' : 'fire'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                    <div class="m2w-l">
                                        <h3><?php echo esc_html($row_label); ?></h3>
                                        <?php if (!empty($row['created_at'])) : ?>
                                            <span class="m2w-date"><?php echo esc_html((string) $row['created_at']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <b class="m2w-a <?php echo esc_attr($amt_cls); ?>"><?php echo esc_html(($amt < 0 ? '' : '+') . number_format_i18n($amt)); ?></b>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else : ?>
                        <p class="hw-wallet__hint"><?php esc_html_e('No ledger activity yet.', 'default'); ?></p>
                    <?php endif; ?>
                </section>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}
add_shortcode('hearthwrite_wallet', 'hw_wallet_shortcode');
