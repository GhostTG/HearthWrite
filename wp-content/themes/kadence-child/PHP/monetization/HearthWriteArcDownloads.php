<?php
/**
 * Wave 2C — 90% DRM-Free Completed-Arc Downloads (EPUB 3).
 *
 * - Schema: hw_arc_products & hw_arc_purchases (migration 0018).
 * - Packaging: uses existing server EPUB 3 generator hw_story_export_build_epub()
 *   (DRM-free, watermark-free) behind HMAC-signed expiring download URLs.
 * - Payments: Embers or Stripe Elements Card at 90/10 -> embers (arc_download_credit).
 * - UI: Studio volume pricing panel, Story Page purchase card, and Library -> Downloads list.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_ARC_DOWNLOADS_DB_VERSION')) {
    define('HW_ARC_DOWNLOADS_DB_VERSION', '1.0.0');
}

if (!function_exists('hw_arc_products_table')) {
    function hw_arc_products_table(): string {
        global $wpdb;
        return function_exists('hw_table_name')
            ? hw_table_name('hw_arc_products')
            : ($wpdb->prefix . 'hw_arc_products');
    }
}

if (!function_exists('hw_arc_purchases_table')) {
    function hw_arc_purchases_table(): string {
        global $wpdb;
        return function_exists('hw_table_name')
            ? hw_table_name('hw_arc_purchases')
            : ($wpdb->prefix . 'hw_arc_purchases');
    }
}

if (!function_exists('hw_arc_downloads_install')) {
    function hw_arc_downloads_install(): void {
        global $wpdb;
        if (get_option('hw_arc_downloads_db_version') === HW_ARC_DOWNLOADS_DB_VERSION) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $prod_table = hw_arc_products_table();
        $purch_table = hw_arc_purchases_table();

        dbDelta("CREATE TABLE {$prod_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            story_id BIGINT UNSIGNED NOT NULL,
            volume_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            author_id BIGINT UNSIGNED NOT NULL,
            title VARCHAR(180) NOT NULL DEFAULT '',
            price_cents INT UNSIGNED NOT NULL DEFAULT 499,
            price_embers INT UNSIGNED NOT NULL DEFAULT 500,
            absorb_fee TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'active',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_story_volume (story_id, volume_id),
            KEY idx_author_status (author_id, status)
        ) {$charset}");

        dbDelta("CREATE TABLE {$purch_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            product_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            payment_ref VARCHAR(128) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_product_user (product_id, user_id),
            KEY idx_user_created (user_id, created_at)
        ) {$charset}");

        update_option('hw_arc_downloads_db_version', HW_ARC_DOWNLOADS_DB_VERSION, false);
    }
}

if (!function_exists('hw_arc_download_split')) {
    /**
     * 90% creator / 10% platform split for completed-arc downloads, respecting absorb_fee.
     *
     * @return array{creator:int,platform:int,fee_embers:int,fee_cents:int,total_cents:int,bps:int}
     */
    function hw_arc_download_split(int $price_embers, int $price_cents, bool $absorb_fee): array {
        $price_embers = max(0, $price_embers);
        $price_cents = max(0, $price_cents);
        $bps = 1000; // 10% platform / 90% creator
        $platform = (int) round(($price_embers * $bps) / 10000);
        $base_creator = max(0, $price_embers - $platform);
        $fee_cents = function_exists('hw_monetization_buyer_fee_cents')
            ? (int) hw_monetization_buyer_fee_cents($price_cents)
            : 0;
        $unit = function_exists('hw_ember_cents') ? max(1, (int) hw_ember_cents()) : 1;
        $fee_embers = $absorb_fee ? (int) ceil($fee_cents / $unit) : 0;
        $creator = max(0, $base_creator - $fee_embers);
        $total_cents = $absorb_fee ? $price_cents : ($price_cents + $fee_cents);

        return [
            'creator' => $creator,
            'platform' => $platform,
            'fee_embers' => $fee_embers,
            'fee_cents' => $fee_cents,
            'total_cents' => $total_cents,
            'bps' => $bps,
        ];
    }
}

if (!function_exists('hw_arc_sign_token')) {
    function hw_arc_sign_token(int $purchase_id, int $user_id, int $expires_ts): string {
        $payload = $purchase_id . '|' . $user_id . '|' . $expires_ts;
        if (function_exists('wp_hash')) {
            return wp_hash($payload, 'nonce');
        }
        return hash_hmac('sha256', $payload, 'hw_arc_fallback_key');
    }
}

if (!function_exists('hw_arc_verify_download_signature')) {
    function hw_arc_verify_download_signature(int $purchase_id, int $user_id, int $expires_ts, string $sig, ?int $now = null): bool {
        if ($purchase_id <= 0 || $user_id <= 0 || $sig === '') {
            return false;
        }
        $now_ts = $now !== null ? $now : time();
        if ($expires_ts < $now_ts) {
            return false;
        }
        $expected = hw_arc_sign_token($purchase_id, $user_id, $expires_ts);
        return hash_equals($expected, $sig);
    }
}

if (!function_exists('hw_arc_signed_download_url')) {
    function hw_arc_signed_download_url(int $purchase_id, int $user_id, int $ttl = 900): string {
        $exp = time() + max(60, $ttl);
        $sig = hw_arc_sign_token($purchase_id, $user_id, $exp);
        return add_query_arg([
            'action' => 'hw_arc_download_epub',
            'purchase_id' => $purchase_id,
            'exp' => $exp,
            'sig' => $sig,
            'nonce' => wp_create_nonce('hw_story_nonce'),
        ], admin_url('admin-ajax.php'));
    }
}

if (!function_exists('hw_arc_get_product')) {
    /**
     * @return array<string,mixed>|null
     */
    function hw_arc_get_product(int $product_id) {
        if ($product_id <= 0) {
            return null;
        }
        global $wpdb;
        if (!is_object($wpdb)) {
            return null;
        }
        $table = hw_arc_products_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return null;
        }
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d LIMIT 1', $table, $product_id), ARRAY_A);
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('hw_arc_list_products_for_story')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_arc_list_products_for_story(int $story_id): array {
        if ($story_id <= 0) {
            return [];
        }
        global $wpdb;
        if (!is_object($wpdb)) {
            return [];
        }
        $table = hw_arc_products_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return [];
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE story_id = %d AND status = 'active' ORDER BY volume_id ASC, id ASC",
            $table,
            $story_id
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_arc_user_purchase')) {
    /**
     * @return array<string,mixed>|null
     */
    function hw_arc_user_purchase(int $product_id, int $user_id) {
        if ($product_id <= 0 || $user_id <= 0) {
            return null;
        }
        global $wpdb;
        if (!is_object($wpdb)) {
            return null;
        }
        $table = hw_arc_purchases_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return null;
        }
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE product_id = %d AND user_id = %d LIMIT 1',
            $table,
            $product_id,
            $user_id
        ), ARRAY_A);
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('hw_arc_record_purchase_and_credit')) {
    /**
     * Idempotently credit 90% to author embers (arc_download_credit) and record hw_arc_purchases.
     *
     * @param array<string,mixed> $product
     * @return array{ok:bool,credited:int,duplicate?:bool,error?:string}
     */
    function hw_arc_record_purchase_and_credit(array $product, int $buyer_id, string $payment_ref, string $billing_method = 'embers'): array {
        $product_id = absint($product['id'] ?? 0);
        $author_id = absint($product['author_id'] ?? 0);
        $price_embers = max(100, absint($product['price_embers'] ?? 500));
        $price_cents = max(100, absint($product['price_cents'] ?? $price_embers));
        $absorb_fee = !empty($product['absorb_fee']);

        if ($product_id <= 0 || $author_id <= 0 || $buyer_id <= 0 || $buyer_id === $author_id || $payment_ref === '') {
            return ['ok' => false, 'credited' => 0, 'error' => 'invalid_args'];
        }
        if (!function_exists('hw_ledger_write')) {
            return ['ok' => false, 'credited' => 0, 'error' => 'ledger_unavailable'];
        }

        $split = hw_arc_download_split($price_embers, $price_cents, $billing_method === 'stripe' && $absorb_fee);
        $creator = (int) $split['creator'];

        global $wpdb;
        $lock_name = 'hw_arc_purch_' . md5($payment_ref);
        $got_lock = is_object($wpdb) && method_exists($wpdb, 'get_var')
            ? (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock_name))
            : 1;
        try {
            $write = hw_ledger_write([
                'account_id' => $author_id,
                'account_type' => 'embers',
                'currency' => 'EMB',
                'amount' => $creator,
                'entry_type' => 'arc_download_credit',
                'key' => 'arc:' . sanitize_text_field($payment_ref),
                'meta' => [
                    'hard' => true,
                    'product_id' => $product_id,
                    'story_id' => absint($product['story_id'] ?? 0),
                    'volume_id' => absint($product['volume_id'] ?? 0),
                    'buyer_user_id' => $buyer_id,
                    'gross_embers' => $price_embers,
                    'platform_embers' => (int) $split['platform'],
                    'billing_method' => $billing_method,
                ],
            ]);
            if (empty($write['ok'])) {
                return ['ok' => false, 'credited' => 0, 'error' => (string) ($write['error'] ?? 'ledger_failed')];
            }

            if (is_object($wpdb) && method_exists($wpdb, 'query')) {
                $purch_table = hw_arc_purchases_table();
                if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $purch_table)) === $purch_table) {
                    $wpdb->query($wpdb->prepare(
                        "INSERT IGNORE INTO %i (product_id, user_id, payment_ref, created_at)
                         VALUES (%d, %d, %s, %s)",
                        $purch_table,
                        $product_id,
                        $buyer_id,
                        sanitize_text_field($payment_ref),
                        current_time('mysql')
                    ));
                }
            }

            return [
                'ok' => true,
                'credited' => !empty($write['duplicate']) ? 0 : $creator,
                'duplicate' => !empty($write['duplicate']),
            ];
        } finally {
            if ($got_lock === 1 && is_object($wpdb) && method_exists($wpdb, 'get_var')) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
            }
        }
    }
}

if (!function_exists('hw_checkout_create_arc_intent')) {
    /**
     * Create a Stripe Elements PaymentIntent for a 90/10 DRM-free completed-arc download.
     *
     * @return array<string,mixed>
     */
    function hw_checkout_create_arc_intent(int $user_id, int $product_id, bool $terms_ack): array {
        if (!$terms_ack) {
            return ['ok' => false, 'error' => 'terms'];
        }
        $product = hw_arc_get_product($product_id);
        if (!$product || ($product['status'] ?? '') !== 'active') {
            return ['ok' => false, 'error' => 'bad_item'];
        }
        $author_id = absint($product['author_id'] ?? 0);
        if ($user_id <= 0 || $author_id <= 0 || $user_id === $author_id) {
            return ['ok' => false, 'error' => 'bad_item'];
        }
        if (hw_arc_user_purchase($product_id, $user_id) !== null) {
            return ['ok' => false, 'error' => 'already_owned'];
        }
        if (!function_exists('hw_checkout_request_with_customer')) {
            return ['ok' => false, 'error' => 'stripe'];
        }
        $price_cents = max(100, absint($product['price_cents'] ?? 499));
        $price_embers = max(100, absint($product['price_embers'] ?? 500));
        $absorb_fee = !empty($product['absorb_fee']);
        $split = hw_arc_download_split($price_embers, $price_cents, $absorb_fee);

        $res = hw_checkout_request_with_customer($user_id, 'payment_intents', [
            'amount' => (int) $split['total_cents'],
            'currency' => 'usd',
            'automatic_payment_methods' => ['enabled' => 'true'],
            'description' => sprintf('HearthWrite DRM-Free EPUB · %s', (string) ($product['title'] ?? 'Arc')),
            'metadata' => [
                'kind' => 'arc_download',
                'user_id' => (string) $user_id,
                'product_id' => (string) $product_id,
                'author_id' => (string) $author_id,
                'story_id' => (string) absint($product['story_id'] ?? 0),
                'volume_id' => (string) absint($product['volume_id'] ?? 0),
                'price_cents' => (string) $price_cents,
                'price_embers' => (string) $price_embers,
                'absorb_fee' => $absorb_fee ? '1' : '0',
            ],
        ], 'arc_pi_' . $user_id . '_' . $product_id);

        if (empty($res['ok']) || empty($res['data']['client_secret']) || empty($res['data']['id'])) {
            return ['ok' => false, 'error' => 'stripe'];
        }
        return [
            'ok' => true,
            'client_secret' => (string) $res['data']['client_secret'],
            'ref' => (string) $res['data']['id'],
        ];
    }
}

if (!function_exists('hw_checkout_fulfill_arc_intent')) {
    /**
     * @param array<string,mixed> $pi
     * @return array<string,mixed>
     */
    function hw_checkout_fulfill_arc_intent(array $pi): array {
        $meta = is_array($pi['metadata'] ?? null) ? $pi['metadata'] : [];
        if (($meta['kind'] ?? '') !== 'arc_download') {
            return ['ok' => false, 'error' => 'bad_kind'];
        }
        if (($pi['status'] ?? '') !== 'succeeded') {
            return ['ok' => false, 'error' => 'not_succeeded'];
        }
        $pi_id = sanitize_text_field((string) ($pi['id'] ?? ''));
        $user_id = absint($meta['user_id'] ?? 0);
        $product_id = absint($meta['product_id'] ?? 0);
        $product = hw_arc_get_product($product_id);
        if ($product === null) {
            $product = [
                'id' => $product_id,
                'author_id' => absint($meta['author_id'] ?? 0),
                'story_id' => absint($meta['story_id'] ?? 0),
                'volume_id' => absint($meta['volume_id'] ?? 0),
                'price_cents' => max(100, absint($meta['price_cents'] ?? 499)),
                'price_embers' => max(100, absint($meta['price_embers'] ?? 500)),
                'absorb_fee' => (string) ($meta['absorb_fee'] ?? '0') === '1',
            ];
        }
        return hw_arc_record_purchase_and_credit($product, $user_id, 'stripe_pi:' . $pi_id, 'stripe');
    }
}

add_action('wp_ajax_hw_arc_save_product', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $story_id = isset($_POST['story_id']) ? absint(wp_unslash($_POST['story_id'])) : 0;
    if ($uid <= 0 || $story_id <= 0 || get_post_type($story_id) !== 'story') {
        wp_send_json_error(['message' => __('Invalid story.', 'default')], 400);
    }
    if ((int) get_post_field('post_author', $story_id) !== $uid && !user_can($uid, 'edit_others_posts')) {
        wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
    }
    $volume_id = isset($_POST['volume_id']) ? absint(wp_unslash($_POST['volume_id'])) : 1;
    $title = trim(sanitize_text_field(wp_unslash((string) ($_POST['title'] ?? ''))));
    if ($title === '') {
        $title = get_the_title($story_id) . ' — Arc ' . max(1, $volume_id);
    }
    $price_cents = max(100, min(50000, absint(wp_unslash($_POST['price_cents'] ?? 499))));
    $price_embers = max(100, min(50000, absint(wp_unslash($_POST['price_embers'] ?? 500))));
    $absorb_fee = !empty($_POST['absorb_fee']) ? 1 : 0;
    $status = sanitize_key(wp_unslash((string) ($_POST['status'] ?? 'active')));
    if (!in_array($status, ['active', 'draft', 'archived'], true)) {
        $status = 'active';
    }

    global $wpdb;
    $table = hw_arc_products_table();
    $now = current_time('mysql');
    $ok = $wpdb->query($wpdb->prepare(
        "INSERT INTO %i (story_id, volume_id, author_id, title, price_cents, price_embers, absorb_fee, status, created_at, updated_at)
         VALUES (%d, %d, %d, %s, %d, %d, %d, %s, %s, %s)
         ON DUPLICATE KEY UPDATE
            title = VALUES(title),
            price_cents = VALUES(price_cents),
            price_embers = VALUES(price_embers),
            absorb_fee = VALUES(absorb_fee),
            status = VALUES(status),
            updated_at = VALUES(updated_at)",
        $table,
        $story_id,
        $volume_id,
        $uid,
        $title,
        $price_cents,
        $price_embers,
        $absorb_fee,
        $status,
        $now,
        $now
    ));
    if ($ok === false) {
        wp_send_json_error(['message' => __('Could not save arc pricing.', 'default')], 500);
    }
    wp_send_json_success(['story_id' => $story_id, 'volume_id' => $volume_id, 'status' => $status]);
});

add_action('wp_ajax_hw_arc_purchase_embers', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $product_id = isset($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
    if ($uid <= 0 || $product_id <= 0) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    $product = hw_arc_get_product($product_id);
    if (!$product || ($product['status'] ?? '') !== 'active') {
        wp_send_json_error(['message' => __('Completed arc not available.', 'default')], 404);
    }
    if ((int) ($product['author_id'] ?? 0) === $uid) {
        wp_send_json_error(['message' => __('You already own your own story.', 'default')], 400);
    }
    $existing = hw_arc_user_purchase($product_id, $uid);
    if ($existing !== null) {
        wp_send_json_success([
            'purchased' => true,
            'download_url' => hw_arc_signed_download_url((int) $existing['id'], $uid),
        ]);
    }
    if (!function_exists('hw_embers_spend')) {
        wp_send_json_error(['message' => __('Embers wallet unavailable.', 'default')], 500);
    }
    $price_embers = max(100, absint($product['price_embers'] ?? 500));
    $ref = 'arc_emb_' . $product_id . '_' . $uid;
    $debit = hw_embers_spend($uid, $price_embers, 'arc_download_purchase', $ref, ['product_id' => $product_id]);
    if (empty($debit['ok'])) {
        wp_send_json_error(['message' => (string) ($debit['message'] ?? __('Insufficient Embers.', 'default'))], 400);
    }
    $credit = hw_arc_record_purchase_and_credit($product, $uid, $ref, 'embers');
    if (empty($credit['ok'])) {
        wp_send_json_error(['message' => __('Could not finalize purchase.', 'default')], 500);
    }
    $purch = hw_arc_user_purchase($product_id, $uid);
    wp_send_json_success([
        'purchased' => true,
        'download_url' => $purch ? hw_arc_signed_download_url((int) $purch['id'], $uid) : home_url('/library/#downloads'),
    ]);
});

add_action('wp_ajax_hw_arc_download_epub', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $purchase_id = isset($_REQUEST['purchase_id']) ? absint(wp_unslash($_REQUEST['purchase_id'])) : 0;
    $exp = isset($_REQUEST['exp']) ? absint(wp_unslash($_REQUEST['exp'])) : 0;
    $sig = isset($_REQUEST['sig']) ? sanitize_text_field(wp_unslash((string) $_REQUEST['sig'])) : '';

    if ($uid <= 0 || !hw_arc_verify_download_signature($purchase_id, $uid, $exp, $sig)) {
        wp_die(esc_html__('Download link expired or invalid. Refresh Library -> Downloads for a new link.', 'default'), '', ['response' => 403]);
    }
    global $wpdb;
    $purch_table = hw_arc_purchases_table();
    $purch = $wpdb->get_row($wpdb->prepare(
        'SELECT * FROM %i WHERE id = %d AND user_id = %d LIMIT 1',
        $purch_table,
        $purchase_id,
        $uid
    ), ARRAY_A);
    if (!is_array($purch)) {
        wp_die(esc_html__('Purchase not found.', 'default'), '', ['response' => 404]);
    }
    $product = hw_arc_get_product((int) ($purch['product_id'] ?? 0));
    if (!$product || !function_exists('hw_story_export_build_epub')) {
        wp_die(esc_html__('EPUB generator unavailable.', 'default'), '', ['response' => 500]);
    }
    $story_id = absint($product['story_id'] ?? 0);
    $path = hw_story_export_build_epub($story_id, 'published');
    if (is_wp_error($path) || !is_string($path) || !is_readable($path)) {
        wp_die(esc_html__('Could not build EPUB.', 'default'), '', ['response' => 500]);
    }
    $slug = sanitize_file_name((string) ($product['title'] ?? ('arc-' . $story_id)));
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/epub+zip');
    header('Content-Disposition: attachment; filename="' . $slug . '.epub"');
    header('Content-Length: ' . (string) filesize($path));
    readfile($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
    @unlink($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
    exit;
});

if (!function_exists('hw_render_story_arc_card')) {
    /**
     * Story Page "Buy Completed Arc (DRM-Free EPUB)" card (Clay tokens only).
     */
    function hw_render_story_arc_card(int $story_id): string {
        $products = hw_arc_list_products_for_story($story_id);
        if ($products === []) {
            return '';
        }
        $uid = get_current_user_id();
        $stripe_live = function_exists('hw_monetization_stripe_configured') && hw_monetization_stripe_configured();
        $login_url = wp_login_url((string) get_permalink($story_id));

        ob_start();
        ?>
        <section class="hw-membership-widget lib-slab" data-hw-arc-card aria-label="<?php echo esc_attr__('Buy Completed Arc (DRM-Free EPUB)', 'default'); ?>">
            <div class="hw-membership-widget__head">
                <h3 class="hw-membership-widget__title"><?php esc_html_e('Buy Completed Arc (DRM-Free EPUB)', 'default'); ?></h3>
            </div>
            <div class="hw-membership-widget__tiers">
                <?php foreach ($products as $prod) : ?>
                    <?php
                    $pid = (int) $prod['id'];
                    $cents = (int) $prod['price_cents'];
                    $embers = (int) $prod['price_embers'];
                    $absorb = !empty($prod['absorb_fee']);
                    $split = hw_arc_download_split($embers, $cents, $absorb);
                    $purch = $uid > 0 ? hw_arc_user_purchase($pid, $uid) : null;
                    $is_author = $uid > 0 && $uid === (int) ($prod['author_id'] ?? 0);
                    ?>
                    <article class="hw-membership-widget__tier">
                        <div class="hw-membership-widget__tier-top">
                            <strong class="hw-membership-widget__tier-name"><?php echo esc_html((string) ($prod['title'] ?? '')); ?></strong>
                            <span class="hw-membership-widget__tier-price">
                                <?php echo esc_html('$' . number_format($cents / 100, 2) . ' · ' . number_format_i18n($embers) . ' Embers'); ?>
                            </span>
                        </div>
                        <div class="hw-membership-widget__actions">
                            <?php if ($purch !== null) : ?>
                                <a class="cbtn pri sm" href="<?php echo esc_url(hw_arc_signed_download_url((int) $purch['id'], $uid)); ?>">
                                    <?php esc_html_e('Download DRM-Free EPUB', 'default'); ?>
                                </a>
                            <?php elseif ($is_author) : ?>
                                <span class="hw-membership-widget__badge"><?php esc_html_e('Your arc', 'default'); ?></span>
                            <?php elseif ($uid > 0) : ?>
                                <button type="button" class="cbtn pri sm" data-hw-buy-arc="<?php echo esc_attr((string) $pid); ?>" data-billing="embers">
                                    <?php esc_html_e('Buy with Embers', 'default'); ?>
                                </button>
                                <?php if ($stripe_live) : ?>
                                    <button
                                        type="button"
                                        class="cbtn sm"
                                        data-hw-buy-arc="<?php echo esc_attr((string) $pid); ?>"
                                        data-billing="stripe"
                                        data-arc-title="<?php echo esc_attr((string) ($prod['title'] ?? '')); ?>"
                                        data-price-cents="<?php echo esc_attr((string) $cents); ?>"
                                        data-total-cents="<?php echo esc_attr((string) $split['total_cents']); ?>"
                                    >
                                        <?php esc_html_e('Buy with Card', 'default'); ?>
                                    </button>
                                <?php endif; ?>
                            <?php else : ?>
                                <a class="cbtn pri sm" href="<?php echo esc_url($login_url); ?>"><?php esc_html_e('Sign in to buy', 'default'); ?></a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <p class="hw-ac-msg" data-hw-ac-msg hidden></p>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_library_render_downloads_section')) {
    /**
     * Library -> Downloads section listing all DRM-free EPUB purchases with fresh signed URLs.
     */
    function hw_library_render_downloads_section(int $user_id = 0): string {
        $uid = $user_id > 0 ? $user_id : get_current_user_id();
        if ($uid <= 0) {
            return '';
        }
        global $wpdb;
        if (!is_object($wpdb)) {
            return '';
        }
        $purch_table = hw_arc_purchases_table();
        $prod_table = hw_arc_products_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $purch_table)) !== $purch_table) {
            return '';
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT pu.id AS purchase_id, pu.created_at, pr.title, pr.story_id, pr.volume_id
             FROM %i pu
             INNER JOIN %i pr ON pr.id = pu.product_id
             WHERE pu.user_id = %d
             ORDER BY pu.created_at DESC
             LIMIT 100",
            $purch_table,
            $prod_table,
            $uid
        ), ARRAY_A);
        if (!is_array($rows) || $rows === []) {
            return '';
        }
        ob_start();
        ?>
        <section id="downloads" class="hw-membership-widget lib-slab" aria-label="<?php echo esc_attr__('Downloads', 'default'); ?>">
            <div class="hw-membership-widget__head">
                <h3 class="hw-membership-widget__title"><?php esc_html_e('DRM-Free EPUB Downloads', 'default'); ?></h3>
            </div>
            <div class="hw-membership-widget__tiers">
                <?php foreach ($rows as $r) : ?>
                    <article class="hw-membership-widget__tier">
                        <div class="hw-membership-widget__tier-top">
                            <strong class="hw-membership-widget__tier-name"><?php echo esc_html((string) ($r['title'] ?? '')); ?></strong>
                            <span class="hw-membership-widget__tier-price"><?php echo esc_html((string) ($r['created_at'] ?? '')); ?></span>
                        </div>
                        <div class="hw-membership-widget__actions">
                            <a class="cbtn pri sm" href="<?php echo esc_url(hw_arc_signed_download_url((int) $r['purchase_id'], $uid)); ?>">
                                <?php esc_html_e('Download EPUB', 'default'); ?>
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
if (function_exists('add_shortcode')) {
    add_shortcode('hearthwrite_library_downloads', static function () {
        return hw_library_render_downloads_section(get_current_user_id());
    });
}

if (!function_exists('hw_studio_arc_pricing_html')) {
    /**
     * Studio -> Monetization completed-arc volume pricing panel.
     *
     * @param array<string,mixed> $ctx
     */
    function hw_studio_arc_pricing_html(array $ctx): string {
        if (!function_exists('hw_mono_open') || !function_exists('hw_mono_close')) {
            return '';
        }
        $stories = is_array($ctx['published'] ?? null) ? $ctx['published'] : [];
        ob_start();
        echo hw_mono_open(__('Completed Arc Downloads (90/10 EPUB)', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        if ($stories === []) :
            ?>
            <p class="hw-studio-empty"><?php esc_html_e('Publish a story to price completed arcs for DRM-free EPUB download.', 'default'); ?></p>
            <?php
        else :
            ?>
            <form class="hw-mono-form" data-hw-arc-pricing-form>
                <div class="hw-mono-fields-2">
                    <label class="hw-mono-field">
                        <span><?php esc_html_e('Story', 'default'); ?></span>
                        <select name="story_id" required>
                            <?php foreach ($stories as $st) : ?>
                                <?php if (!is_array($st)) { continue; } ?>
                                <option value="<?php echo esc_attr((string) ($st['id'] ?? 0)); ?>"><?php echo esc_html((string) ($st['title'] ?? '')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="hw-mono-field">
                        <span><?php esc_html_e('Volume / Arc number', 'default'); ?></span>
                        <input type="number" name="volume_id" min="1" max="99" value="1" required>
                    </label>
                </div>
                <label class="hw-mono-field">
                    <span><?php esc_html_e('Arc title', 'default'); ?></span>
                    <input type="text" name="title" maxlength="160" required>
                </label>
                <div class="hw-mono-fields-2">
                    <label class="hw-mono-field">
                        <span><?php esc_html_e('Card price (USD)', 'default'); ?></span>
                        <input type="number" name="price_usd" min="1.00" max="500.00" step="0.01" value="4.99" required>
                    </label>
                    <label class="hw-mono-field">
                        <span><?php esc_html_e('Embers price', 'default'); ?></span>
                        <input type="number" name="price_embers" min="100" max="50000" step="50" value="500" required>
                    </label>
                </div>
                <label class="hw-mono-check">
                    <input type="checkbox" name="absorb_fee" value="1">
                    <span><?php esc_html_e('Absorb card processing fee', 'default'); ?></span>
                </label>
                <p class="hw-mono-msg" data-hw-arc-pricing-msg hidden></p>
                <button type="submit" class="cbtn pri"><?php esc_html_e('Save arc price', 'default'); ?></button>
            </form>
            <?php
        endif;
        echo hw_mono_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        return (string) ob_get_clean();
    }
}
