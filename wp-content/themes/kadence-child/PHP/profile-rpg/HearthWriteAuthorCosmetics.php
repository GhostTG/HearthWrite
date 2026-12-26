<?php
/**
 * Wave 2D — 70/30 Author-Tied Story Cosmetics.
 *
 * - Atomic 70% creator (ember_payable, author_cosmetic_credit) / 30% platform split
 *   on Ember purchases of items with tied_author_id > 0 (guarded by GET_LOCK).
 * - Studio -> Cosmetics slot UI gated to author_premium (1 active story cosmetic slot per author).
 * - One-click admin moderation approval via HearthWriteModeration.php into /cosmetics/ and story page.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_author_cosmetic_split')) {
    /**
     * 70% creator / 30% platform split for author-tied story cosmetics.
     *
     * @return array{creator:int,platform:int,bps:int}
     */
    function hw_author_cosmetic_split(int $charged_embers): array {
        $charged_embers = max(0, $charged_embers);
        $bps = 3000; // 30% platform, 70% creator
        $platform = (int) round(($charged_embers * $bps) / 10000);
        $creator = max(0, $charged_embers - $platform);
        return [
            'creator' => $creator,
            'platform' => $platform,
            'bps' => $bps,
        ];
    }
}

if (!function_exists('hw_cosmetics_item_tied_author_id')) {
    /**
     * Extract tied_author_id from a cosmetic item row.
     *
     * @param array<string,mixed> $item
     */
    function hw_cosmetics_item_tied_author_id(array $item): int {
        if (!empty($item['tied_author_id'])) {
            return absint($item['tied_author_id']);
        }
        if (isset($item['meta']) && is_array($item['meta']) && !empty($item['meta']['tied_author_id'])) {
            return absint($item['meta']['tied_author_id']);
        }
        if (!empty($item['meta_json']) && is_string($item['meta_json'])) {
            $decoded = json_decode($item['meta_json'], true);
            if (is_array($decoded) && !empty($decoded['tied_author_id'])) {
                return absint($decoded['tied_author_id']);
            }
        }
        return 0;
    }
}

if (!function_exists('hw_author_cosmetic_credit_split')) {
    /**
     * Atomically credit 70% of an Ember cosmetic purchase to the tied author's ember_payable ledger.
     *
     * @param array<string,mixed> $item
     * @return array{ok:bool,credited:int,duplicate?:bool,skipped?:string,error?:string}
     */
    function hw_author_cosmetic_credit_split(int $buyer_id, array $item, int $charged_embers, string $ref): array {
        $tied_author_id = hw_cosmetics_item_tied_author_id($item);
        if ($tied_author_id <= 0) {
            return ['ok' => true, 'credited' => 0, 'skipped' => 'not_author_tied'];
        }
        if ($buyer_id <= 0 || $buyer_id === $tied_author_id) {
            return ['ok' => true, 'credited' => 0, 'skipped' => 'self_purchase'];
        }
        if ($charged_embers <= 0 || $ref === '') {
            return ['ok' => true, 'credited' => 0, 'skipped' => 'zero_amount'];
        }
        if (!function_exists('hw_ledger_write')) {
            return ['ok' => false, 'credited' => 0, 'error' => 'ledger_unavailable'];
        }
        $split = hw_author_cosmetic_split($charged_embers);
        $creator = (int) $split['creator'];
        if ($creator <= 0) {
            return ['ok' => true, 'credited' => 0];
        }

        global $wpdb;
        $lock_name = 'hw_cos_split_' . md5($ref);
        $got_lock = is_object($wpdb) && method_exists($wpdb, 'get_var')
            ? (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock_name))
            : 1;
        try {
            $write = hw_ledger_write([
                'account_id' => $tied_author_id,
                'account_type' => 'ember_payable',
                'currency' => 'EMB',
                'amount' => $creator,
                'entry_type' => 'author_cosmetic_credit',
                'key' => 'cosmetic_split:' . sanitize_text_field($ref),
                'meta' => [
                    'buyer_user_id' => $buyer_id,
                    'item_id' => absint($item['id'] ?? 0),
                    'slug' => sanitize_key((string) ($item['slug'] ?? '')),
                    'gross_embers' => $charged_embers,
                    'platform_embers' => (int) $split['platform'],
                ],
            ]);
            if (empty($write['ok'])) {
                return ['ok' => false, 'credited' => 0, 'error' => (string) ($write['error'] ?? 'ledger_failed')];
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

if (!function_exists('hw_author_cosmetic_get_slot')) {
    /**
     * Find an author's current active or pending story cosmetic slot (max 1 per author).
     *
     * @return array<string,mixed>|null
     */
    function hw_author_cosmetic_get_slot(int $author_id) {
        if ($author_id <= 0 || !function_exists('hw_cosmetics_table')) {
            return null;
        }
        global $wpdb;
        if (!is_object($wpdb)) {
            return null;
        }
        $table = hw_cosmetics_table('hw_cosmetic_items');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return null;
        }
        $like = '%"tied_author_id":' . $author_id . '%';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE meta_json LIKE %s ORDER BY id DESC LIMIT 1",
            $table,
            $like
        ), ARRAY_A);
        if (!is_array($row)) {
            return null;
        }
        $meta = json_decode((string) ($row['meta_json'] ?? ''), true);
        $row['meta'] = is_array($meta) ? $meta : [];
        return $row;
    }
}

if (!function_exists('hw_author_cosmetic_apply_moderation')) {
    /**
     * Apply one-click admin approve/remove from HearthWriteModeration.php.
     */
    function hw_author_cosmetic_apply_moderation(int $item_id, string $op): bool {
        if ($item_id <= 0 || !function_exists('hw_cosmetics_table')) {
            return false;
        }
        global $wpdb;
        if (!is_object($wpdb)) {
            return false;
        }
        $table = hw_cosmetics_table('hw_cosmetic_items');
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d LIMIT 1', $table, $item_id), ARRAY_A);
        if (!is_array($row)) {
            return false;
        }
        $meta = json_decode((string) ($row['meta_json'] ?? ''), true);
        if (!is_array($meta)) {
            $meta = [];
        }
        if ($op === 'approve') {
            $meta['approval_status'] = 'approved';
            $is_active = 1;
        } elseif ($op === 'remove') {
            $meta['approval_status'] = 'rejected';
            $is_active = 0;
        } else {
            return false;
        }
        return $wpdb->update(
            $table,
            [
                'is_active' => $is_active,
                'meta_json' => wp_json_encode($meta),
                'updated_at' => current_time('mysql'),
            ],
            ['id' => $item_id],
            ['%d', '%s', '%s'],
            ['%d']
        ) !== false;
    }
}

add_action('wp_ajax_hw_author_cosmetic_submit', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    if (!function_exists('hw_user_has_author_premium') || !hw_user_has_author_premium($uid)) {
        wp_send_json_error(['message' => __('Author Premium is required for a Story Cosmetic slot.', 'default')], 403);
    }
    $existing = hw_author_cosmetic_get_slot($uid);
    if (is_array($existing)) {
        $st = (string) ($existing['meta']['approval_status'] ?? '');
        if (!empty($existing['is_active']) || $st === 'pending') {
            wp_send_json_error(['message' => __('You already have 1 active or pending Story Cosmetic slot.', 'default')], 409);
        }
    }
    $story_id = isset($_POST['story_id']) ? absint(wp_unslash($_POST['story_id'])) : 0;
    if ($story_id <= 0 || get_post_type($story_id) !== 'story' || (int) get_post_field('post_author', $story_id) !== $uid) {
        wp_send_json_error(['message' => __('Select one of your published stories.', 'default')], 400);
    }
    $title = trim(sanitize_text_field(wp_unslash((string) ($_POST['title'] ?? ''))));
    $category = sanitize_key(wp_unslash((string) ($_POST['category'] ?? 'badge')));
    if (!in_array($category, ['badge', 'frame', 'title', 'backdrop'], true)) {
        $category = 'badge';
    }
    $price = max(100, min(5000, absint(wp_unslash($_POST['price'] ?? 300))));
    $desc = trim(sanitize_textarea_field(wp_unslash((string) ($_POST['description'] ?? ''))));
    $asset_url = isset($_POST['asset_url']) ? esc_url_raw(wp_unslash((string) $_POST['asset_url'])) : '';
    if ($title === '') {
        wp_send_json_error(['message' => __('Cosmetic title is required.', 'default')], 400);
    }
    if (!function_exists('hw_cosmetics_table')) {
        wp_send_json_error(['message' => __('Cosmetics catalog unavailable.', 'default')], 500);
    }

    global $wpdb;
    $table = hw_cosmetics_table('hw_cosmetic_items');
    $slug = sanitize_key('story-' . $story_id . '-' . $uid . '-' . wp_generate_password(4, false, false));
    $now = current_time('mysql');
    $meta = [
        'tied_author_id' => $uid,
        'tied_story_id' => $story_id,
        'approval_status' => 'pending',
        'split_bps_creator' => 7000,
    ];
    $ok = $wpdb->insert(
        $table,
        [
            'slug' => $slug,
            'name' => $title,
            'description' => $desc,
            'category' => $category,
            'rarity' => 'rare',
            'source_type' => 'shop',
            'currency_type' => 'embers',
            'price' => $price,
            'asset_url' => $asset_url,
            'is_active' => 0,
            'meta_json' => wp_json_encode($meta),
            'created_at' => $now,
            'updated_at' => $now,
        ]
    );
    if (!$ok) {
        wp_send_json_error(['message' => __('Could not save cosmetic submission.', 'default')], 500);
    }
    $item_id = (int) $wpdb->insert_id;

    if (function_exists('hw_moderation_enqueue')) {
        hw_moderation_enqueue([
            'source' => 'author_cosmetic',
            'content_type' => 'author_cosmetic',
            'content_ref' => 'cosmetic:' . $item_id,
            'subject_user_id' => $uid,
            'reason' => 'Author-tied story cosmetic approval (70/30)',
            'preview' => [
                'title' => $title,
                'category' => $category,
                'price_embers' => $price,
                'story_id' => $story_id,
            ],
            'meta' => [
                'item_id' => $item_id,
                'tied_author_id' => $uid,
                'tied_story_id' => $story_id,
            ],
        ]);
    }

    wp_send_json_success(['item_id' => $item_id, 'status' => 'pending']);
});

if (!function_exists('hw_studio_author_cosmetic_slot_html')) {
    /**
     * Studio -> Monetization Story Cosmetic Slot panel (Author Premium, 1 active slot, 70/30).
     *
     * @param array<string,mixed> $ctx
     */
    function hw_studio_author_cosmetic_slot_html(array $ctx): string {
        $uid = get_current_user_id();
        if (!function_exists('hw_mono_open') || !function_exists('hw_mono_close')) {
            return '';
        }
        $has_ap = function_exists('hw_user_has_author_premium') && hw_user_has_author_premium($uid);
        $slot = hw_author_cosmetic_get_slot($uid);
        $stories = is_array($ctx['published'] ?? null) ? $ctx['published'] : [];

        ob_start();
        echo hw_mono_open(__('Story Cosmetic Slot (70/30)', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        if (!$has_ap) :
            ?>
            <p class="hw-studio-empty"><?php esc_html_e('Author Premium unlocks 1 active Story Cosmetic slot (70% creator share).', 'default'); ?></p>
            <a class="cbtn pri sm" href="<?php echo esc_url(home_url('/premium/')); ?>"><?php esc_html_e('Upgrade to Author Premium', 'default'); ?></a>
            <?php
        elseif (is_array($slot) && (!empty($slot['is_active']) || ($slot['meta']['approval_status'] ?? '') === 'pending')) :
            $status = !empty($slot['is_active']) ? __('Live in Cosmetics Shop', 'default') : __('Pending admin review', 'default');
            ?>
            <div class="hw-studio-earn__row">
                <span><strong><?php echo esc_html((string) ($slot['name'] ?? '')); ?></strong></span>
                <b><?php echo esc_html($status); ?></b>
            </div>
            <div class="hw-studio-earn__row">
                <span><?php esc_html_e('Price', 'default'); ?></span>
                <b><?php echo esc_html(number_format_i18n((int) ($slot['price'] ?? 0)) . ' Embers'); ?></b>
            </div>
            <?php
        elseif ($stories === []) :
            ?>
            <p class="hw-studio-empty"><?php esc_html_e('Publish a story before submitting a Story Cosmetic.', 'default'); ?></p>
            <?php
        else :
            ?>
            <form class="hw-mono-form" data-hw-author-cosmetic-form>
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
                        <span><?php esc_html_e('Cosmetic title', 'default'); ?></span>
                        <input type="text" name="title" maxlength="64" required>
                    </label>
                </div>
                <div class="hw-mono-fields-2">
                    <label class="hw-mono-field">
                        <span><?php esc_html_e('Category', 'default'); ?></span>
                        <select name="category">
                            <option value="badge"><?php esc_html_e('Badge', 'default'); ?></option>
                            <option value="frame"><?php esc_html_e('Frame', 'default'); ?></option>
                            <option value="title"><?php esc_html_e('Title', 'default'); ?></option>
                            <option value="backdrop"><?php esc_html_e('Backdrop', 'default'); ?></option>
                        </select>
                    </label>
                    <label class="hw-mono-field">
                        <span><?php esc_html_e('Price (Embers)', 'default'); ?></span>
                        <input type="number" name="price" min="100" max="5000" step="50" value="300" required>
                    </label>
                </div>
                <label class="hw-mono-field">
                    <span><?php esc_html_e('Description', 'default'); ?></span>
                    <input type="text" name="description" maxlength="160">
                </label>
                <p class="hw-mono-msg" data-hw-author-cosmetic-msg hidden></p>
                <button type="submit" class="cbtn pri"><?php esc_html_e('Submit for approval', 'default'); ?></button>
            </form>
            <?php
        endif;
        echo hw_mono_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        return (string) ob_get_clean();
    }
}
