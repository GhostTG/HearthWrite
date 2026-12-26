<?php
/**
 * Phase B — Native Advance Chapters (80/20) & Author Memberships (90/10).
 *
 * Uses HearthWrite's existing append-only Embers ledger (`hw_ledger_entries`)
 * and `hw_chapter_entitlements` table (`HearthWriteMonetizationLedger.php`).
 *
 * Locked v3.4 splits (`docs/monetization-system.md`):
 * - Advance / early-access chapters: 80% creator / 20% platform
 * - Author memberships: 90% creator / 10% platform
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_AUTHOR_MEMBERSHIPS_DB_VERSION')) {
    define('HW_AUTHOR_MEMBERSHIPS_DB_VERSION', '1.1.0');
}

if (!function_exists('hw_author_memberships_table')) {
    function hw_author_memberships_table(): string {
        global $wpdb;
        return function_exists('hw_table_name')
            ? hw_table_name('hw_author_memberships')
            : ($wpdb->prefix . 'hw_author_memberships');
    }
}

if (!function_exists('hw_author_memberships_install')) {
    function hw_author_memberships_install(): void {
        global $wpdb;
        if (get_option('hw_author_memberships_db_version') === HW_AUTHOR_MEMBERSHIPS_DB_VERSION) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = hw_author_memberships_table();
        $charset = $wpdb->get_charset_collate();

        dbDelta("CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            author_id BIGINT UNSIGNED NOT NULL,
            member_user_id BIGINT UNSIGNED NOT NULL,
            tier_slug VARCHAR(48) NOT NULL DEFAULT 'supporter',
            embers_per_month INT UNSIGNED NOT NULL DEFAULT 500,
            stripe_subscription_id VARCHAR(128) NOT NULL DEFAULT '',
            billing_method VARCHAR(16) NOT NULL DEFAULT 'embers',
            price_cents INT UNSIGNED NOT NULL DEFAULT 0,
            absorb_fee TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            cancel_at_period_end TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'active',
            renews_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_author_member (author_id, member_user_id),
            KEY idx_member_status (member_user_id, status, renews_at),
            KEY idx_author_status (author_id, status),
            KEY idx_stripe_sub (stripe_subscription_id)
        ) {$charset}");

        update_option('hw_author_memberships_db_version', HW_AUTHOR_MEMBERSHIPS_DB_VERSION, false);
    }
}

if (!function_exists('hw_author_membership_user_is_active')) {
    function hw_author_membership_user_is_active(int $user_id, int $author_id): bool {
        if ($user_id <= 0 || $author_id <= 0) {
            return false;
        }
        if ($user_id === $author_id) {
            return true;
        }
        global $wpdb;
        $table = hw_author_memberships_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return false;
        }
        $now = current_time('mysql');
        $found = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i
             WHERE author_id = %d AND member_user_id = %d AND status = 'active' AND renews_at >= %s
             LIMIT 1",
            $table,
            $author_id,
            $user_id,
            $now
        ));
        return !empty($found);
    }
}

if (!function_exists('hw_author_membership_active_row')) {
    /**
     * Fetch the active membership row for ($user_id, $author_id), or null.
     *
     * @return array{id:int,tier_slug:string,embers_per_month:int,renews_at:string}|null
     */
    function hw_author_membership_active_row(int $user_id, int $author_id): ?array {
        if ($user_id <= 0 || $author_id <= 0) {
            return null;
        }
        global $wpdb;
        $table = hw_author_memberships_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return null;
        }
        $now = current_time('mysql');
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, tier_slug, embers_per_month, renews_at FROM %i
             WHERE author_id = %d AND member_user_id = %d AND status = 'active' AND renews_at >= %s
             LIMIT 1",
            $table,
            $author_id,
            $user_id,
            $now
        ), ARRAY_A);
        if (!is_array($row) || empty($row['id'])) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'tier_slug' => sanitize_key((string) ($row['tier_slug'] ?? '')),
            'embers_per_month' => absint($row['embers_per_month'] ?? 0),
            'renews_at' => (string) ($row['renews_at'] ?? ''),
        ];
    }
}

if (!function_exists('hw_author_membership_has_advance_access')) {
    /**
     * True when $user_id has an active membership with $author_id whose tier grants advance_access.
     */
    function hw_author_membership_has_advance_access(int $user_id, int $author_id): bool {
        if ($user_id <= 0 || $author_id <= 0) {
            return false;
        }
        if ($user_id === $author_id) {
            return true;
        }
        $row = hw_author_membership_active_row($user_id, $author_id);
        if (!$row || $row['tier_slug'] === '') {
            return false;
        }
        foreach (hw_author_membership_get_tiers($author_id) as $tier) {
            if ($tier['slug'] === $row['tier_slug']) {
                return !empty($tier['advance_access']);
            }
        }
        return false;
    }
}

if (!function_exists('hw_author_membership_get_tiers')) {
    /**
     * @return list<array{slug:string,title:string,embers:int,perk:string,advance_access:bool}>
     */
    function hw_author_membership_get_tiers(int $author_id): array {
        if ($author_id <= 0) {
            return [];
        }
        $raw = get_user_meta($author_id, 'hw_author_membership_tiers', true);
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach (array_slice($raw, 0, 3) as $t) {
            if (!is_array($t)) {
                continue;
            }
            $slug = sanitize_key((string) ($t['slug'] ?? ''));
            $title = trim(sanitize_text_field((string) ($t['title'] ?? '')));
            $embers = max(100, min(50000, absint($t['embers'] ?? 500)));
            if ($slug === '' || $title === '') {
                continue;
            }
            $unit = function_exists('hw_ember_cents') ? max(1, (int) hw_ember_cents()) : 1;
            $price_cents = isset($t['price_cents']) && absint($t['price_cents']) >= 100
                ? min(50000, absint($t['price_cents']))
                : max(100, $embers * $unit);
            $out[] = [
                'slug' => $slug,
                'title' => $title,
                'embers' => $embers,
                'price_cents' => $price_cents,
                'absorb_fee' => !empty($t['absorb_fee']),
                'perk' => trim(sanitize_text_field((string) ($t['perk'] ?? ''))),
                'advance_access' => !empty($t['advance_access']),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_chapter_advance_gate_info')) {
    /**
     * @return array{gated:bool,price_embers:int,public_release_at:string,story_id:int,author_id:int}
     */
    function hw_chapter_advance_gate_info(int $chapter_id): array {
        $story_id = function_exists('hw_chapter_get_story_id')
            ? (int) hw_chapter_get_story_id($chapter_id)
            : (int) get_post_meta($chapter_id, 'story', true);
        $author_id = $story_id > 0 ? (int) get_post_field('post_author', $story_id) : 0;
        $gated = function_exists('hw_chapter_is_gated') && hw_chapter_is_gated($chapter_id);
        $price = max(10, absint(get_post_meta($chapter_id, 'hw_chapter_ember_price', true) ?: 50));
        $release = (string) get_post_meta($chapter_id, 'hw_chapter_public_release_at', true);
        return [
            'gated' => $gated,
            'price_embers' => $price,
            'public_release_at' => $release,
            'story_id' => $story_id,
            'author_id' => $author_id,
        ];
    }
}

if (!function_exists('hw_advance_chapter_gate_html')) {
    function hw_advance_chapter_gate_html(int $chapter_id): string {
        $info = hw_chapter_advance_gate_info($chapter_id);
        $price = (int) $info['price_embers'];
        $author_id = (int) $info['author_id'];
        $author_name = $author_id > 0 ? (string) get_the_author_meta('display_name', $author_id) : __('the author', 'default');
        $tiers = hw_author_membership_get_tiers($author_id);
        $release_str = '';
        if ($info['public_release_at'] !== '') {
            $ts = strtotime($info['public_release_at']);
            if ($ts && $ts > time()) {
                $release_str = sprintf(
                    /* translators: %s: formatted release date */
                    __('Unlocks free on %s', 'default'),
                    date_i18n('M j, Y', $ts)
                );
            }
        }
        $wallet_url = home_url('/wallet/#buy');
        $logged_in = is_user_logged_in();

        ob_start();
        ?>
        <section class="hw-advance-gate lib-slab" data-hw-advance-gate data-chapter-id="<?php echo esc_attr((string) $chapter_id); ?>">
            <div class="md-well">
                <h2 class="hw-advance-gate__title"><?php esc_html_e('Early-Access Chapter', 'default'); ?></h2>
                <?php if ($release_str !== '') : ?>
                    <p class="hw-advance-gate__meta"><?php echo esc_html($release_str); ?></p>
                <?php endif; ?>
                <div class="hw-advance-gate__actions">
                    <?php if ($logged_in) : ?>
                        <button type="button" class="cbtn pri" data-hw-unlock-chapter="<?php echo esc_attr((string) $chapter_id); ?>">
                            <?php echo esc_html(sprintf(__('Unlock now · %s Embers', 'default'), number_format_i18n($price))); ?>
                        </button>
                    <?php else : ?>
                        <a class="cbtn pri" href="<?php echo esc_url(wp_login_url(get_permalink($chapter_id))); ?>">
                            <?php esc_html_e('Sign in to unlock', 'default'); ?>
                        </a>
                    <?php endif; ?>
                    <a class="cbtn" href="<?php echo esc_url($wallet_url); ?>"><?php esc_html_e('Get Embers', 'default'); ?></a>
                </div>
                <?php if (!empty($tiers)) : ?>
                    <div class="hw-advance-gate__tiers">
                        <h3><?php echo esc_html(sprintf(__('Or support %s with a Membership', 'default'), $author_name)); ?></h3>
                        <div class="hw-advance-gate__tier-grid">
                            <?php foreach ($tiers as $tier) : ?>
                                <div class="hw-advance-gate__tier">
                                    <strong><?php echo esc_html($tier['title']); ?></strong>
                                    <span><?php echo esc_html(sprintf(__('%s Embers / month', 'default'), number_format_i18n($tier['embers']))); ?></span>
                                    <?php if ($tier['perk'] !== '') : ?>
                                        <p><?php echo esc_html($tier['perk']); ?></p>
                                    <?php endif; ?>
                                    <?php if ($logged_in) : ?>
                                        <button type="button" class="cbtn" data-hw-join-tier="<?php echo esc_attr($tier['slug']); ?>" data-author-id="<?php echo esc_attr((string) $author_id); ?>">
                                            <?php esc_html_e('Join tier', 'default'); ?>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

add_filter('the_content', static function ($content) {
    if (!is_singular('chapter') || !in_the_loop() || !is_main_query()) {
        return $content;
    }
    $chapter_id = (int) get_the_ID();
    if ($chapter_id <= 0 || !function_exists('hw_can_read_chapter')) {
        return $content;
    }
    if (!hw_can_read_chapter($chapter_id, get_current_user_id())) {
        return hw_advance_chapter_gate_html($chapter_id);
    }
    return $content;
}, 5);

/* ============================================================
   AJAX: AUTHOR GATE SETTINGS, UNLOCK & MEMBERSHIP SUBSCRIBE
============================================================ */

add_action('wp_ajax_hw_chapter_set_advance_gate', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    if ($chapter_id <= 0 || get_post_type($chapter_id) !== 'chapter') {
        wp_send_json_error(['message' => __('Invalid chapter.', 'default')], 400);
    }
    $story_id = function_exists('hw_chapter_get_story_id')
        ? (int) hw_chapter_get_story_id($chapter_id)
        : (int) get_post_meta($chapter_id, 'story', true);
    if ($uid <= 0 || $story_id <= 0 || ((int) get_post_field('post_author', $story_id) !== $uid && !user_can($uid, 'edit_others_posts'))) {
        wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
    }
    $enabled = !empty($_POST['enabled']) ? '1' : '0';
    $price = max(10, min(5000, absint($_POST['price_embers'] ?? 50)));
    $release = isset($_POST['public_release_at']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['public_release_at']))) : '';
    $existing_release = trim((string) get_post_meta($chapter_id, 'hw_chapter_public_release_at', true));
    $was_gated = (string) get_post_meta($chapter_id, 'hw_chapter_paid_gate', true) === '1';
    $is_published = get_post_status($chapter_id) === 'publish';
    $check = hw_advance_chapter_validate_release_date($existing_release, $release, $was_gated || $is_published);
    if (empty($check['ok'])) {
        wp_send_json_error(['message' => (string) ($check['message'] ?? __('Invalid public release date.', 'default'))], 400);
    }
    $release = (string) ($check['release'] ?? $release);
    update_post_meta($chapter_id, 'hw_chapter_paid_gate', $enabled);
    update_post_meta($chapter_id, 'hw_chapter_ember_price', $price);
    update_post_meta($chapter_id, 'hw_chapter_public_release_at', $release);
    wp_send_json_success([
        'enabled' => $enabled === '1',
        'price_embers' => $price,
        'public_release_at' => $release,
        'release_locked' => $release !== '',
    ]);
});

add_action('wp_ajax_hw_unlock_advance_chapter', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
    if ($uid <= 0 || $chapter_id <= 0) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    if (get_post_type($chapter_id) !== 'chapter' || get_post_status($chapter_id) !== 'publish') {
        wp_send_json_error(['message' => __('Chapter is not available to unlock.', 'default')], 404);
    }
    if (function_exists('hw_can_read_chapter') && hw_can_read_chapter($chapter_id, $uid)) {
        wp_send_json_success(['unlocked' => true]);
    }
    $info = hw_chapter_advance_gate_info($chapter_id);
    if (empty($info['gated'])) {
        wp_send_json_success(['unlocked' => true]);
    }
    $price = (int) $info['price_embers'];
    $author_id = (int) $info['author_id'];
    if ($author_id <= 0 || $author_id === $uid) {
        wp_send_json_error(['message' => __('Invalid chapter unlock target.', 'default')], 400);
    }
    if (!function_exists('hw_embers_spend') || !function_exists('hw_ledger_write')) {
        wp_send_json_error(['message' => __('Wallet ledger unavailable.', 'default')], 500);
    }

    $bps = function_exists('hw_monetization_fee_bps_advance_chapters') ? hw_monetization_fee_bps_advance_chapters() : 2000;
    $split = function_exists('hw_monetization_split_amount')
        ? hw_monetization_split_amount($price, $bps)
        : ['creator' => (int) round($price * 0.8), 'platform' => $price - (int) round($price * 0.8)];
    $idem = 'adv_unlock:' . $uid . ':' . $chapter_id;

    $debit = hw_embers_spend($uid, $price, 'advance_chapter_unlock', $idem . ':debit', [
        'chapter_id' => $chapter_id,
        'story_id' => (int) $info['story_id'],
        'author_id' => $author_id,
    ]);
    if (empty($debit['ok'])) {
        $status_code = ((string) ($debit['error'] ?? '') === 'insufficient_funds') ? 402 : 400;
        wp_send_json_error(['message' => (string) ($debit['message'] ?? __('Not enough Embers. Top up in your Wallet.', 'default'))], $status_code);
    }

    if (empty($debit['duplicate'])) {
        $creator_share = max(0, (int) ($split['creator'] ?? 0));
        if ($creator_share > 0) {
            hw_ledger_write([
                'account_type' => 'embers',
                'account_id' => $author_id,
                'entry_type' => 'advance_chapter_credit',
                'amount' => $creator_share,
                'currency' => 'EMB',
                'key' => $idem . ':credit',
                'meta' => [
                    'chapter_id' => $chapter_id,
                    'story_id' => (int) $info['story_id'],
                    'buyer_id' => $uid,
                    'hard' => true,
                ],
            ]);
        }
        $platform_share = max(0, (int) ($split['platform'] ?? 0));
        if ($platform_share > 0) {
            hw_ledger_write([
                'account_type' => 'platform',
                'account_id' => 0,
                'entry_type' => 'fee_share',
                'amount' => $platform_share,
                'currency' => 'EMB',
                'key' => $idem . ':fee',
                'meta' => [
                    'chapter_id' => $chapter_id,
                    'story_id' => (int) $info['story_id'],
                    'buyer_id' => $uid,
                ],
            ]);
        }
    }

    global $wpdb;
    $ent_table = hw_monetization_table('hw_chapter_entitlements');
    $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO %i (user_id, chapter_id, source, granted_at) VALUES (%d, %d, %s, %s)",
        $ent_table,
        $uid,
        $chapter_id,
        'embers',
        current_time('mysql')
    ));

    wp_send_json_success(['unlocked' => true]);
});

if (!function_exists('hw_author_membership_parse_tiers_input')) {
    /**
     * Accept either a JSON string (from Studio Tier Builder JS) or a PHP array.
     *
     * @param mixed $raw
     * @return list<array<string,mixed>>
     */
    function hw_author_membership_parse_tiers_input($raw): array {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $item) {
            if (is_array($item)) {
                $out[] = function_exists('map_deep') ? map_deep($item, 'sanitize_text_field') : $item;
            }
        }
        return $out;
    }
}

add_action('wp_ajax_hw_author_membership_save_tiers', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    $raw_input = isset($_POST['tiers']) ? (is_array($_POST['tiers']) ? map_deep(wp_unslash($_POST['tiers']), 'sanitize_text_field') : sanitize_text_field(wp_unslash((string) $_POST['tiers']))) : [];
    $raw_tiers = hw_author_membership_parse_tiers_input($raw_input);
    $clean = [];
    foreach (array_slice($raw_tiers, 0, 3) as $idx => $t) {
        if (!is_array($t)) {
            continue;
        }
        $title = trim(sanitize_text_field((string) ($t['title'] ?? '')));
        if ($title === '') {
            continue;
        }
        $embers_val = max(100, min(50000, absint($t['embers'] ?? 500)));
        $unit = function_exists('hw_ember_cents') ? max(1, (int) hw_ember_cents()) : 1;
        $price_cents = isset($t['price_cents']) && absint($t['price_cents']) >= 100
            ? min(50000, absint($t['price_cents']))
            : max(100, $embers_val * $unit);
        $clean[] = [
            'slug' => sanitize_key((string) ($t['slug'] ?? ('tier_' . ($idx + 1)))),
            'title' => $title,
            'embers' => $embers_val,
            'price_cents' => $price_cents,
            'absorb_fee' => !empty($t['absorb_fee']),
            'perk' => trim(sanitize_text_field((string) ($t['perk'] ?? ''))),
            'advance_access' => !empty($t['advance_access']),
        ];
    }
    update_user_meta($uid, 'hw_author_membership_tiers', $clean);
    wp_send_json_success(['tiers' => $clean]);
});

add_action('wp_ajax_hw_author_membership_subscribe', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $author_id = isset($_POST['author_id']) ? absint($_POST['author_id']) : 0;
    $tier_slug = isset($_POST['tier_slug']) ? sanitize_key((string) wp_unslash($_POST['tier_slug'])) : '';
    if ($uid <= 0 || $author_id <= 0 || $uid === $author_id) {
        wp_send_json_error(['message' => __('Invalid membership target.', 'default')], 400);
    }
    $tiers = hw_author_membership_get_tiers($author_id);
    $picked = null;
    foreach ($tiers as $t) {
        if ($t['slug'] === $tier_slug) {
            $picked = $t;
            break;
        }
    }
    if (!$picked) {
        wp_send_json_error(['message' => __('Tier not found.', 'default')], 404);
    }
    if (!function_exists('hw_embers_spend') || !function_exists('hw_ledger_write')) {
        wp_send_json_error(['message' => __('Wallet ledger unavailable.', 'default')], 500);
    }
    $price = (int) $picked['embers'];
    $active_row = hw_author_membership_active_row($uid, $author_id);
    if ($active_row !== null && $active_row['tier_slug'] === $tier_slug) {
        wp_send_json_error(['message' => __('You already have an active membership on this tier.', 'default')], 409);
    }
    if ($active_row !== null && $active_row['embers_per_month'] >= $price) {
        wp_send_json_error(['message' => __('You already have an active membership at this level or higher.', 'default')], 409);
    }

    $bps = function_exists('hw_monetization_fee_bps_author_memberships') ? hw_monetization_fee_bps_author_memberships() : 1000;
    $split = function_exists('hw_monetization_split_amount')
        ? hw_monetization_split_amount($price, $bps)
        : ['creator' => (int) round($price * 0.9), 'platform' => $price - (int) round($price * 0.9)];
    $month_key = gmdate('Y-m');
    $idem = 'author_mem:' . $uid . ':' . $author_id . ':' . $tier_slug . ':' . $month_key;

    $debit = hw_embers_spend($uid, $price, 'author_membership_join', $idem . ':debit', [
        'author_id' => $author_id,
        'tier' => $tier_slug,
    ]);
    if (empty($debit['ok'])) {
        $status_code = ((string) ($debit['error'] ?? '') === 'insufficient_funds') ? 402 : 400;
        wp_send_json_error(['message' => (string) ($debit['message'] ?? __('Not enough Embers. Top up in your Wallet.', 'default'))], $status_code);
    }

    if (!empty($debit['duplicate'])) {
        wp_send_json_success([
            'active' => true,
            'duplicate' => true,
            'renews_at' => $active_row ? $active_row['renews_at'] : '',
        ]);
    }

    $creator_share = max(0, (int) ($split['creator'] ?? 0));
    if ($creator_share > 0) {
        hw_ledger_write([
            'account_type' => 'embers',
            'account_id' => $author_id,
            'entry_type' => 'membership_credit',
            'amount' => $creator_share,
            'currency' => 'EMB',
            'key' => $idem . ':credit',
            'meta' => [
                'member_id' => $uid,
                'tier' => $tier_slug,
                'hard' => true,
            ],
        ]);
    }
    $platform_share = max(0, (int) ($split['platform'] ?? 0));
    if ($platform_share > 0) {
        hw_ledger_write([
            'account_type' => 'platform',
            'account_id' => 0,
            'entry_type' => 'fee_share',
            'amount' => $platform_share,
            'currency' => 'EMB',
            'key' => $idem . ':fee',
            'meta' => [
                'member_id' => $uid,
                'author_id' => $author_id,
                'tier' => $tier_slug,
            ],
        ]);
    }

    global $wpdb;
    $table = hw_author_memberships_table();
    $now = current_time('mysql');
    $renews = gmdate('Y-m-d H:i:s', time() + (30 * DAY_IN_SECONDS));
    $wpdb->query($wpdb->prepare(
        "INSERT INTO %i (author_id, member_user_id, tier_slug, embers_per_month, status, renews_at, created_at, updated_at)
         VALUES (%d, %d, %s, %d, 'active', %s, %s, %s)
         ON DUPLICATE KEY UPDATE tier_slug = VALUES(tier_slug), embers_per_month = VALUES(embers_per_month), status = 'active', renews_at = VALUES(renews_at), updated_at = VALUES(updated_at)",
        $table,
        $author_id,
        $uid,
        $tier_slug,
        $price,
        $renews,
        $now,
        $now
    ));

    wp_send_json_success(['active' => true, 'renews_at' => $renews]);
});

if (!function_exists('hw_advance_chapter_validate_release_date')) {
    /**
     * One-way immutability rule for hw_chapter_public_release_at:
     * Once a chapter is gated or published with a public release date, the date
     * can only move earlier (<= existing), never later, and cannot be cleared.
     *
     * @return array{ok:bool,release?:string,message?:string}
     */
    function hw_advance_chapter_validate_release_date(string $existing_release, string $new_release, bool $was_gated_or_published): array {
        $existing_release = trim($existing_release);
        $new_release = trim($new_release);

        if ($new_release !== '' && strtotime($new_release) === false) {
            return ['ok' => false, 'message' => __('Invalid public release date.', 'default')];
        }
        if ($was_gated_or_published && $existing_release !== '') {
            $existing_ts = strtotime($existing_release);
            if ($new_release === '') {
                return ['ok' => false, 'message' => __('Public release date cannot be cleared once set.', 'default')];
            }
            $new_ts = strtotime($new_release);
            if ($existing_ts !== false && $new_ts !== false && $new_ts > $existing_ts) {
                return ['ok' => false, 'message' => __('Public release date can only move earlier, never later.', 'default')];
            }
        }
        return ['ok' => true, 'release' => $new_release];
    }
}

if (!function_exists('hw_author_membership_find_by_stripe_sub')) {
    /**
     * @return array<string,mixed>|null
     */
    function hw_author_membership_find_by_stripe_sub(string $stripe_sub_id) {
        $stripe_sub_id = sanitize_text_field($stripe_sub_id);
        if ($stripe_sub_id === '') {
            return null;
        }
        global $wpdb;
        $table = hw_author_memberships_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return null;
        }
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE stripe_subscription_id = %s LIMIT 1',
            $table,
            $stripe_sub_id
        ), ARRAY_A);
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('hw_author_membership_upsert_stripe')) {
    /**
     * @param array<string,mixed> $args
     */
    function hw_author_membership_upsert_stripe(array $args): bool {
        $author_id = absint($args['author_id'] ?? 0);
        $member_id = absint($args['member_user_id'] ?? 0);
        if ($author_id <= 0 || $member_id <= 0 || $author_id === $member_id) {
            return false;
        }
        global $wpdb;
        $table = hw_author_memberships_table();
        $now = current_time('mysql');
        $tier_slug = sanitize_key((string) ($args['tier_slug'] ?? 'supporter'));
        $embers = max(100, absint($args['embers_per_month'] ?? 500));
        $price_cents = max(100, absint($args['price_cents'] ?? $embers));
        $absorb_fee = !empty($args['absorb_fee']) ? 1 : 0;
        $cancel_end = !empty($args['cancel_at_period_end']) ? 1 : 0;
        $sub_id = sanitize_text_field((string) ($args['stripe_subscription_id'] ?? ''));
        $status = sanitize_key((string) ($args['status'] ?? 'active'));
        $renews_at = sanitize_text_field((string) ($args['renews_at'] ?? gmdate('Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS)));

        $res = $wpdb->query($wpdb->prepare(
            "INSERT INTO %i
                (author_id, member_user_id, tier_slug, embers_per_month, stripe_subscription_id, billing_method, price_cents, absorb_fee, cancel_at_period_end, status, renews_at, created_at, updated_at)
             VALUES (%d, %d, %s, %d, %s, 'stripe', %d, %d, %d, %s, %s, %s, %s)
             ON DUPLICATE KEY UPDATE
                tier_slug = VALUES(tier_slug),
                embers_per_month = VALUES(embers_per_month),
                stripe_subscription_id = VALUES(stripe_subscription_id),
                billing_method = 'stripe',
                price_cents = VALUES(price_cents),
                absorb_fee = VALUES(absorb_fee),
                cancel_at_period_end = VALUES(cancel_at_period_end),
                status = VALUES(status),
                renews_at = VALUES(renews_at),
                updated_at = VALUES(updated_at)",
            $table,
            $author_id,
            $member_id,
            $tier_slug,
            $embers,
            $sub_id,
            $price_cents,
            $absorb_fee,
            $cancel_end,
            $status,
            $renews_at,
            $now,
            $now
        ));
        return $res !== false;
    }
}

if (!function_exists('hw_author_membership_update_stripe_status')) {
    function hw_author_membership_update_stripe_status(string $stripe_sub_id, string $status, ?bool $cancel_at_period_end = null): bool {
        $stripe_sub_id = sanitize_text_field($stripe_sub_id);
        if ($stripe_sub_id === '') {
            return false;
        }
        global $wpdb;
        $table = hw_author_memberships_table();
        $data = [
            'status' => sanitize_key($status),
            'updated_at' => current_time('mysql'),
        ];
        $fmt = ['%s', '%s'];
        if ($cancel_at_period_end !== null) {
            $data['cancel_at_period_end'] = $cancel_at_period_end ? 1 : 0;
            $fmt[] = '%d';
        }
        return $wpdb->update($table, $data, ['stripe_subscription_id' => $stripe_sub_id], $fmt, ['%s']) !== false;
    }
}

add_action('wp_ajax_hw_author_membership_story_chapters', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $story_id = isset($_POST['story_id']) ? absint(wp_unslash($_POST['story_id'])) : 0;
    if ($uid <= 0 || $story_id <= 0 || get_post_type($story_id) !== 'story') {
        wp_send_json_error(['message' => __('Invalid story.', 'default')], 400);
    }
    if ((int) get_post_field('post_author', $story_id) !== $uid && !user_can($uid, 'edit_others_posts')) {
        wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
    }
    $chapters = get_posts([
        'post_type' => 'chapter',
        'post_status' => ['publish', 'draft', 'future'],
        'posts_per_page' => 100,
        'meta_query' => [
            'relation' => 'OR',
            ['key' => 'story', 'value' => $story_id],
            ['key' => 'story_id', 'value' => $story_id],
        ],
        'orderby' => 'menu_order date',
        'order' => 'DESC',
    ]);
    $out = [];
    foreach ($chapters as $ch) {
        $cid = (int) $ch->ID;
        $rel = trim((string) get_post_meta($cid, 'hw_chapter_public_release_at', true));
        $out[] = [
            'id' => $cid,
            'title' => (string) get_the_title($cid),
            'status' => (string) $ch->post_status,
            'enabled' => (string) get_post_meta($cid, 'hw_chapter_paid_gate', true) === '1',
            'price_embers' => max(10, absint(get_post_meta($cid, 'hw_chapter_ember_price', true) ?: 50)),
            'public_release_at' => $rel,
            'release_locked' => $rel !== '' && ($ch->post_status === 'publish' || (string) get_post_meta($cid, 'hw_chapter_paid_gate', true) === '1'),
        ];
    }
    wp_send_json_success(['chapters' => $out]);
});

add_action('wp_enqueue_scripts', static function () {
    if (is_admin()) {
        return;
    }
    $on_route = is_singular('chapter')
        || is_singular('story')
        || is_page(['studio', 'library'])
        || (function_exists('hw_is_profile_page') && hw_is_profile_page());
    if (!$on_route) {
        return;
    }
    $dir = trailingslashit(get_stylesheet_directory());
    $uri = trailingslashit(get_stylesheet_directory_uri());
    $css = $dir . 'CSS/HearthWriteMemberships.css';
    if (is_readable($css)) {
        wp_enqueue_style('hw-memberships', $uri . 'CSS/HearthWriteMemberships.css', [], (string) filemtime($css));
    }
    $js = $dir . 'JS/HearthWriteAdvanceChapters.js';
    if (!is_readable($js)) {
        return;
    }
    wp_enqueue_script('hw-advance-chapters', $uri . 'JS/HearthWriteAdvanceChapters.js', [], (string) filemtime($js), true);
    wp_localize_script('hw-advance-chapters', 'hwAdvanceChapters', [
        'ajax' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('hw_story_nonce'),
        'stripeLive' => function_exists('hw_monetization_stripe_configured') && hw_monetization_stripe_configured(),
    ]);
}, 55);
