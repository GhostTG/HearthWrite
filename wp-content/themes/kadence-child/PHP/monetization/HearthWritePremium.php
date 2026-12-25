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
     * @param string $plan_slug
     * @return string[]
     */
    function hw_premium_perk_labels(array $perks, $plan_slug = 'reader_premium') {
        if ($plan_slug === 'author_premium') {
            $out = [__('Includes all Reader Premium perks', 'default')];
            $author_map = [
                'atlas_all_packs' => __('All 5 Atlas Map Expansion Packs + 4K print-ready exports', 'default'),
                'monthly_embers_stipend' => sprintf(__('%d Embers / month Studio Credit', 'default'), (int) ($perks['monthly_embers_stipend_amount'] ?? 300)),
                'story_manager_pro_exports' => __('Story Manager Pro Exports (typeset EPUB / PDF / DOCX)', 'default'),
                'author_analytics' => __('Deep audience drop-off & retention analytics', 'default'),
                'listing_fee_discount' => __('Lower Jobs Board platform fee (10% vs 15%)', 'default'),
                'sponsor_pool_discount_capped' => __('10% off Studio Ad Marketplace bids (30% organic reserve kept)', 'default'),
                'author_story_cosmetic_slot' => __('1 Author-Tied Story Cosmetic Slot (70/30 split)', 'default'),
            ];
            foreach ($author_map as $key => $label) {
                if (!empty($perks[$key])) {
                    $out[] = $label;
                }
            }
            return $out;
        }

        $reader_map = [
            'ad_free' => __('Zero external / third-party ads sitewide', 'default'),
            'monthly_embers_stipend' => sprintf(__('%d Embers / month stipend for tips & cosmetics', 'default'), (int) ($perks['monthly_embers_stipend_amount'] ?? 200)),
            'cosmetics_discount_pct' => sprintf(__('%d%% off Cosmetics Shop (Ember prices)', 'default'), (int) ($perks['cosmetics_discount_pct'] ?? 10)),
            'offline_download' => __('Offline & EPUB chapter reading', 'default'),
            'monthly_streak_freeze' => __('1 free Streak Freeze / month (respects 2-bank cap)', 'default'),
            'seasonal_cosmetics' => __('1 exclusive seasonal subscriber cosmetic / quarter', 'default'),
            'extended_reading_stats' => __('Extended reading stats & unlimited custom shelves', 'default'),
        ];
        $out = [];
        foreach ($reader_map as $key => $label) {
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
        // Locked commercial plan pricing (docs/monetization-system.md, 2026-12-24).
        $prices_monthly = [
            'reader_premium' => '$4.99',
            'author_premium' => '$9.99',
        ];
        $prices_annual = [
            'reader_premium' => '$49.99',
            'author_premium' => '$99.99',
        ];
        $veil_enabled = (bool) apply_filters('hw_premium_veil_enabled', false);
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
            [__('Core reading, writing & Atlas', 'default'), __('Included', 'default'), __('Included', 'default'), __('Included', 'default')],
            [__('External / third-party ads', 'default'), __('Standard', 'default'), __('None', 'default'), __('None', 'default')],
            [__('Monthly Ember stipend', 'default'), '—', __('200 / mo', 'default'), __('300 / mo', 'default')],
            [__('Cosmetics Shop (Ember prices)', 'default'), __('Standard', 'default'), __('10% off', 'default'), __('10% off', 'default')],
            [__('Offline / EPUB chapter reading', 'default'), '—', '✓', '✓'],
            [__('Free Streak Freeze / month', 'default'), '—', __('1 / mo', 'default'), __('1 / mo', 'default')],
            [__('Seasonal subscriber cosmetic', 'default'), '—', __('Quarterly', 'default'), __('Quarterly', 'default')],
            [__('Extended stats & custom shelves', 'default'), '—', '✓', '✓'],
            [__('All 5 Atlas Map Expansion Packs + 4K', 'default'), __('Buy per pack', 'default'), __('Buy per pack', 'default'), __('All unlocked', 'default')],
            [__('Story Manager Pro Exports', 'default'), '—', '—', '✓'],
            [__('Deep retention & drop-off analytics', 'default'), '—', '—', '✓'],
            [__('Jobs Board platform fee', 'default'), '15%', '15%', '10%'],
            [__('Studio Ad Marketplace bids', 'default'), __('Standard', 'default'), __('Standard', 'default'), __('10% off', 'default')],
            [__('Author-Tied Story Cosmetic Slot', 'default'), '—', '—', __('1 slot (70/30)', 'default')],
            [__('Organic ranking boost', 'default'), __('Never', 'default'), __('Never', 'default'), __('Never', 'default')],
        ];
        $active_perks = $has_author ? $author_perks : ($has_reader ? $reader_perks : []);
        $active_stipend = $has_author
            ? (int) ($author_perks['monthly_embers_stipend_amount'] ?? 300)
            : ($has_reader ? (int) ($reader_perks['monthly_embers_stipend_amount'] ?? 200) : 0);

        ob_start();
        ?>
        <div class="hw-premium lib md md-m2 md-premium" data-hw-premium data-billing-interval="month">
            <div class="lib-top">
                <h1 class="lib-h1"><?php esc_html_e('Premium', 'default'); ?></h1>
                <div class="lib-top-r">
                    <a class="cbtn" href="<?php echo esc_url($wallet); ?>"><?php esc_html_e('Wallet', 'default'); ?></a>
                    <button type="button" class="cbtn" data-hw-billing-portal <?php disabled(!$stripe_live || (!$has_reader && !$has_author)); ?>>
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
                <div class="<?php echo $veil_enabled ? 'hw-premium__veil-blur' : 'hw-premium__live-body'; ?>"<?php echo $veil_enabled ? ' inert aria-hidden="true"' : ''; ?>>
                    <section class="lib-slab">
                        <header class="csh">
                            <h2 class="cst"><?php esc_html_e('Plans', 'default'); ?></h2>
                            <div class="cshr">
                                <div class="md-well m2p-seg" role="group" aria-label="<?php esc_attr_e('Billing interval', 'default'); ?>">
                                    <button type="button" class="m2p-seg-btn is-active" data-hw-interval="month" aria-pressed="true"><?php esc_html_e('Monthly', 'default'); ?></button>
                                    <button type="button" class="m2p-seg-btn" data-hw-interval="year" aria-pressed="false"><?php esc_html_e('Annual · 2 mo free', 'default'); ?></button>
                                </div>
                                <a class="clay-pill section-link" href="<?php echo esc_url($guide); ?>"><?php esc_html_e('Guidebook', 'default'); ?><?php echo $arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
                            </div>
                        </header>
                        <div class="m2p-plans">
                            <?php foreach (['reader_premium', 'author_premium'] as $slug) :
                                $plan = isset($plans[$slug]) && is_array($plans[$slug]) ? $plans[$slug] : null;
                                if ($plan === null) {
                                    continue;
                                }
                                $owned = ($slug === 'reader_premium' && $has_reader && !$has_author) || ($slug === 'author_premium' && $has_author);
                                $included_via_author = ($slug === 'reader_premium' && $has_author);
                                $labels = hw_premium_perk_labels((array) ($plan['perks'] ?? []), $slug);
                                $renew = isset($periods[$slug]) ? mysql2date(get_option('date_format') ?: 'M j', $periods[$slug]) : '';
                                ?>
                                <article class="md-well m2p-plan<?php echo ($owned || $slug === 'author_premium') ? ' on' : ''; ?>">
                                    <div class="m2p-h">
                                        <h3><?php echo esc_html((string) ($plan['label'] ?? $slug)); ?></h3>
                                        <?php if ($owned) : ?>
                                            <span class="md-chip ember"><?php esc_html_e('Active', 'default'); ?></span>
                                        <?php elseif ($included_via_author) : ?>
                                            <span class="md-chip"><?php esc_html_e('Included', 'default'); ?></span>
                                        <?php elseif ($slug === 'author_premium') : ?>
                                            <span class="md-chip ember"><?php esc_html_e('All Atlas Packs', 'default'); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="m2p-price" data-price-month="<?php echo esc_attr($prices_monthly[$slug]); ?>" data-price-year="<?php echo esc_attr($prices_annual[$slug]); ?>">
                                        <b data-hw-price-val><?php echo esc_html($prices_monthly[$slug]); ?></b>
                                        <span data-hw-price-unit><?php esc_html_e('/ month', 'default'); ?></span>
                                    </div>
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
                                        <?php elseif ($included_via_author) : ?>
                                            <span class="md-chip"><?php esc_html_e('Included with Author Premium', 'default'); ?></span>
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
                                        <th><?php esc_html_e('Reader ($4.99)', 'default'); ?></th>
                                        <th><?php esc_html_e('Author ($9.99)', 'default'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($compare as $row) : ?>
                                        <tr>
                                            <td><?php echo esc_html($row[0]); ?></td>
                                            <td><?php echo esc_html($row[1]); ?></td>
                                            <td><?php echo esc_html($row[2]); ?></td>
                                            <td><?php echo esc_html($row[3]); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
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
                                <b><?php echo $active_stipend > 0 ? esc_html(sprintf(__('%d EMB', 'default'), $active_stipend)) : '—'; ?></b>
                                <span><?php echo $active_stipend > 0 ? esc_html__('Monthly creator-support stipend', 'default') : esc_html__('200 EMB Reader · 300 EMB Author', 'default'); ?></span>
                            </div>
                            <div class="md-well m2p-pk">
                                <div class="pc-kick"><?php esc_html_e('Cosmetics Shop', 'default'); ?></div>
                                <b><?php echo !empty($active_perks['cosmetics_discount_pct']) ? esc_html__('10% off', 'default') : '—'; ?></b>
                                <span><?php esc_html_e('Automatic discount on Ember items', 'default'); ?></span>
                            </div>
                            <div class="md-well m2p-pk">
                                <div class="pc-kick"><?php esc_html_e('Atlas Map Packs', 'default'); ?></div>
                                <b><?php echo !empty($active_perks['atlas_all_packs']) ? esc_html__('All 5 unlocked', 'default') : '—'; ?></b>
                                <span><?php esc_html_e('Sci-Fi, Modern, Historical, Wasteland & Dungeon', 'default'); ?></span>
                            </div>
                            <div class="md-well m2p-pk">
                                <div class="pc-kick"><?php esc_html_e('External ads', 'default'); ?></div>
                                <b><?php echo !empty($active_perks['ad_free']) ? esc_html__('None', 'default') : '—'; ?></b>
                                <span><?php esc_html_e('Zero third-party ads sitewide', 'default'); ?></span>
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
                <?php if ($veil_enabled) : ?>
                    <div class="hw-premium__coming-soon">
                        <h2><?php esc_html_e('Coming soon', 'default'); ?></h2>
                        <a class="cbtn hw-premium__phone-guide" href="<?php echo esc_url($guide); ?>"><?php esc_html_e('Guidebook', 'default'); ?></a>
                    </div>
                <?php endif; ?>
            </div>
            <p class="m2p-note" data-hw-premium-msg hidden></p>
        </div>
        <?php
        return ob_get_clean();
    }
}
add_shortcode('hearthwrite_premium', 'hw_premium_shortcode');
