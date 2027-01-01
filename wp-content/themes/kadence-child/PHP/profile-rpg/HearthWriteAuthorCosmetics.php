<?php
/**
 * 70/30 Author-Tied Story Cosmetics.
 *
 * - Atomic 70% creator (embers, hard:true, author_cosmetic_credit) / 30% platform split
 *   on Ember purchases of items with tied_author_id > 0 (guarded by GET_LOCK).
 * - Studio -> Monetization -> Cosmetics tab gated to author_premium (1 active slot per author)
 *   with validated PNG/WebP artwork upload, live preview, edit/retire/resubmit.
 * - One-click admin moderation approval via HearthWriteModeration.php into /cosmetics/ and Story Page.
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

if (!function_exists('hw_author_cosmetic_normalize_category')) {
    /**
     * Map Studio inputs (and legacy aliases) to live v3 shop categories.
     */
    function hw_author_cosmetic_normalize_category(string $category): string {
        $cat = sanitize_key($category);
        $aliases = [
            'frame' => 'avatar_frame',
            'border' => 'avatar_frame',
            'title' => 'nameplate_kit',
            'username_fx' => 'nameplate_kit',
            'backdrop' => 'profile_backdrop',
            'banner' => 'profile_backdrop',
            'profile_banner' => 'profile_backdrop',
        ];
        if (isset($aliases[$cat])) {
            $cat = $aliases[$cat];
        }
        $allowed = ['avatar_frame', 'nameplate_kit', 'profile_backdrop', 'badge'];
        return in_array($cat, $allowed, true) ? $cat : 'avatar_frame';
    }
}

if (!function_exists('hw_author_cosmetic_ensure_columns')) {
    /**
     * Non-dbDelta safety guard ensuring description, asset_url, and updated_at exist
     * on hw_cosmetic_items even before CLI migration 0021 is applied.
     */
    function hw_author_cosmetic_ensure_columns(): void {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;
        if (function_exists('get_option') && get_option('hw_cosmetic_items_cols_v11', '') === '1') {
            return;
        }
        global $wpdb;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_col') || !function_exists('hw_cosmetics_table')) {
            return;
        }
        $table = hw_cosmetics_table('hw_cosmetic_items');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return;
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $cols = $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $table));
        if (!is_array($cols)) {
            return;
        }
        $alters = [];
        if (!in_array('description', $cols, true)) {
            $alters[] = 'ADD COLUMN description TEXT NULL AFTER name';
        }
        if (!in_array('asset_url', $cols, true)) {
            $alters[] = "ADD COLUMN asset_url VARCHAR(512) NOT NULL DEFAULT '' AFTER asset_key";
        }
        if (!in_array('updated_at', $cols, true)) {
            $alters[] = 'ADD COLUMN updated_at DATETIME NULL AFTER created_at';
        }
        if ($alters !== []) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $wpdb->query('ALTER TABLE ' . esc_sql($table) . ' ' . implode(', ', $alters));
        }
        if (function_exists('update_option')) {
            update_option('hw_cosmetic_items_cols_v11', '1', true);
        }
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
     * Atomically credit 70% of an Ember cosmetic purchase to the tied author's
     * unified `embers` ledger (hard:true, entry_type: author_cosmetic_credit).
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
                'account_type' => defined('HW_EMBERS_ACCOUNT') ? HW_EMBERS_ACCOUNT : 'embers',
                'currency' => defined('HW_EMBERS_CURRENCY') ? HW_EMBERS_CURRENCY : 'EMB',
                'amount' => $creator,
                'entry_type' => 'author_cosmetic_credit',
                'key' => 'cosmetic_split:' . sanitize_text_field($ref),
                'meta' => [
                    'hard' => true,
                    'stream' => 'cosmetics',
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

if (!function_exists('hw_author_cosmetic_validate_asset_url')) {
    /**
     * Validate that an author cosmetic artwork URL points to a local WP upload PNG/WebP.
     *
     * @return array{ok:bool,url?:string,message?:string}
     */
    function hw_author_cosmetic_validate_asset_url(string $url): array {
        $url = trim($url);
        if ($url === '') {
            return ['ok' => true, 'url' => ''];
        }
        $clean = esc_url_raw($url, ['http', 'https']);
        if ($clean === '' || strpos($clean, '..') !== false || strpos($clean, '\\') !== false) {
            return ['ok' => false, 'message' => __('Artwork URL must be a valid local PNG or WebP upload.', 'default')];
        }
        $uploads = function_exists('wp_upload_dir') ? wp_upload_dir() : [];
        $baseurl = isset($uploads['baseurl']) ? rtrim((string) $uploads['baseurl'], '/') : '';
        if ($baseurl === '' || stripos($clean, $baseurl . '/') !== 0) {
            return ['ok' => false, 'message' => __('Artwork must be uploaded through HearthWrite Studio.', 'default')];
        }
        $path = (string) (function_exists('wp_parse_url') ? wp_parse_url($clean, PHP_URL_PATH) : parse_url($clean, PHP_URL_PATH));
        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if ($path === '' || strpos($path, '..') !== false || !in_array($ext, ['png', 'webp'], true)) {
            return ['ok' => false, 'message' => __('Artwork must be a PNG or WebP file.', 'default')];
        }
        return ['ok' => true, 'url' => $clean];
    }
}

if (!function_exists('hw_author_cosmetic_get_slot')) {
    /**
     * Find an author's current active, pending, or most recent story cosmetic slot.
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
        $like_comma = '%"tied_author_id":' . $author_id . ',%';
        $like_brace = '%"tied_author_id":' . $author_id . '}%';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE (meta_json LIKE %s OR meta_json LIKE %s) ORDER BY is_active DESC, id DESC LIMIT 12",
            $table,
            $like_comma,
            $like_brace
        ), ARRAY_A);
        $fallback = null;
        $pending = null;
        foreach ((array) $rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $meta = json_decode((string) ($row['meta_json'] ?? ''), true);
            $meta = is_array($meta) ? $meta : [];
            if (absint($meta['tied_author_id'] ?? 0) !== $author_id) {
                continue;
            }
            $row['meta'] = $meta;
            if (!empty($row['is_active'])) {
                return $row;
            }
            if ($pending === null && (string) ($meta['approval_status'] ?? '') === 'pending') {
                $pending = $row;
            }
            if ($fallback === null) {
                $fallback = $row;
            }
        }
        return $pending !== null ? $pending : $fallback;
    }
}

if (!function_exists('hw_author_cosmetic_has_open_slot')) {
    /**
     * True when the author already has an active or pending Story Cosmetic slot (optionally excluding one item ID).
     */
    function hw_author_cosmetic_has_open_slot(int $author_id, int $exclude_item_id = 0): bool {
        if ($author_id <= 0 || !function_exists('hw_cosmetics_table')) {
            return false;
        }
        global $wpdb;
        if (!is_object($wpdb)) {
            return false;
        }
        $table = hw_cosmetics_table('hw_cosmetic_items');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return false;
        }
        $like_comma = '%"tied_author_id":' . $author_id . ',%';
        $like_brace = '%"tied_author_id":' . $author_id . '}%';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, is_active, meta_json FROM %i WHERE (meta_json LIKE %s OR meta_json LIKE %s) ORDER BY id DESC LIMIT 20",
            $table,
            $like_comma,
            $like_brace
        ), ARRAY_A);
        foreach ((array) $rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rid = absint($row['id'] ?? 0);
            if ($exclude_item_id > 0 && $rid === $exclude_item_id) {
                continue;
            }
            $meta = json_decode((string) ($row['meta_json'] ?? ''), true);
            $meta = is_array($meta) ? $meta : [];
            if (absint($meta['tied_author_id'] ?? 0) !== $author_id) {
                continue;
            }
            if (!empty($row['is_active']) || (string) ($meta['approval_status'] ?? '') === 'pending') {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_author_cosmetic_for_story')) {
    /**
     * Return active approved author-tied cosmetics for a story page.
     *
     * @return list<array<string,mixed>>
     */
    function hw_author_cosmetic_for_story(int $story_id): array {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !function_exists('hw_cosmetics_table')) {
            return [];
        }
        global $wpdb;
        if (!is_object($wpdb)) {
            return [];
        }
        $table = hw_cosmetics_table('hw_cosmetic_items');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return [];
        }
        $like_comma = '%"tied_story_id":' . $story_id . ',%';
        $like_brace = '%"tied_story_id":' . $story_id . '}%';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE is_active = 1 AND (meta_json LIKE %s OR meta_json LIKE %s) ORDER BY id DESC LIMIT 6",
            $table,
            $like_comma,
            $like_brace
        ), ARRAY_A);
        $out = [];
        foreach ((array) $rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $item = function_exists('hw_cosmetics_normalize_item') ? hw_cosmetics_normalize_item($row) : $row;
            if (!is_array($item)) {
                continue;
            }
            $tied = absint($item['meta']['tied_story_id'] ?? 0);
            if ($tied !== $story_id) {
                continue;
            }
            $out[] = $item;
        }
        return $out;
    }
}

if (!function_exists('hw_author_cosmetic_sales_count')) {
    function hw_author_cosmetic_sales_count(int $item_id): int {
        if ($item_id <= 0 || !function_exists('hw_cosmetics_table')) {
            return 0;
        }
        global $wpdb;
        if (!is_object($wpdb)) {
            return 0;
        }
        $inv = hw_cosmetics_table('hw_cosmetic_inventory');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $inv)) !== $inv) {
            return 0;
        }
        return max(0, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE item_id = %d AND acquired_via IN ('purchase','gift')",
            $inv,
            $item_id
        )));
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
        hw_author_cosmetic_ensure_columns();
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
        $data = [
            'is_active' => $is_active,
            'meta_json' => wp_json_encode($meta),
            'updated_at' => current_time('mysql'),
        ];
        $fmt = ['%d', '%s', '%s'];
        // Repair legacy rows written before v3 shop contract fix.
        if (($row['source_type'] ?? '') === 'shop') {
            $data['source_type'] = 'purchase';
            $fmt[] = '%s';
        }
        if (($row['currency_type'] ?? '') === 'embers') {
            $data['currency_type'] = 'real_money';
            $fmt[] = '%s';
        }
        return $wpdb->update($table, $data, ['id' => $item_id], $fmt, ['%d']) !== false;
    }
}

add_action('wp_ajax_hw_author_cosmetic_upload', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    if (!function_exists('hw_user_has_author_premium') || !hw_user_has_author_premium($uid)) {
        wp_send_json_error(['message' => __('Author Premium is required.', 'default')], 403);
    }
    if (empty($_FILES['artwork']) || !is_array($_FILES['artwork'])) {
        wp_send_json_error(['message' => __('Select a PNG or WebP image to upload.', 'default')], 400);
    }
    $file = $_FILES['artwork']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 512 * 1024) {
        wp_send_json_error(['message' => __('Artwork must be a PNG or WebP under 512 KB.', 'default')], 400);
    }
    $category = hw_author_cosmetic_normalize_category(
        isset($_POST['category']) ? sanitize_key(wp_unslash((string) $_POST['category'])) : 'avatar_frame'
    );
    $tmp = (string) ($file['tmp_name'] ?? '');
    $name = sanitize_file_name((string) ($file['name'] ?? 'cosmetic.webp'));
    $check = wp_check_filetype_and_ext($tmp, $name, [
        'png' => 'image/png',
        'webp' => 'image/webp',
    ]);
    if (empty($check['type']) || !in_array($check['type'], ['image/png', 'image/webp'], true)) {
        wp_send_json_error(['message' => __('Only PNG and WebP artwork files are allowed.', 'default')], 400);
    }
    $dims = @getimagesize($tmp);
    if (!is_array($dims) || empty($dims[0]) || empty($dims[1])) {
        wp_send_json_error(['message' => __('Could not read image dimensions.', 'default')], 400);
    }
    $w = (int) $dims[0];
    $h = (int) $dims[1];
    if ($category === 'profile_backdrop') {
        if ($w < 400 || $w > 2048 || $h < 200 || $h > 1440) {
            wp_send_json_error(['message' => __('Backdrops must be between 400×200 and 2048×1440 pixels.', 'default')], 400);
        }
    } else {
        if ($w < 96 || $w > 1024 || $h < 96 || $h > 1024) {
            wp_send_json_error(['message' => __('Frames and badges must be between 96×96 and 1024×1024 pixels.', 'default')], 400);
        }
    }
    if (!function_exists('wp_handle_upload')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    $uploaded = wp_handle_upload($file, [
        'test_form' => false,
        'mimes' => ['png' => 'image/png', 'webp' => 'image/webp'],
    ]);
    if (!is_array($uploaded) || !empty($uploaded['error']) || empty($uploaded['url'])) {
        wp_send_json_error(['message' => (string) ($uploaded['error'] ?? __('Upload failed.', 'default'))], 500);
    }
    wp_send_json_success([
        'url' => esc_url_raw((string) $uploaded['url']),
        'width' => $w,
        'height' => $h,
    ]);
});

add_action('wp_ajax_hw_author_cosmetic_submit', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    if (!function_exists('hw_user_has_author_premium') || !hw_user_has_author_premium($uid)) {
        wp_send_json_error(['message' => __('Author Premium is required for a Story Cosmetic slot.', 'default')], 403);
    }
    hw_author_cosmetic_ensure_columns();
    if (hw_author_cosmetic_has_open_slot($uid)) {
        wp_send_json_error(['message' => __('You already have 1 active or pending Story Cosmetic slot. Retire it first to submit a new one.', 'default')], 409);
    }
    $story_id = isset($_POST['story_id']) ? absint(wp_unslash($_POST['story_id'])) : 0;
    if (
        $story_id <= 0
        || get_post_type($story_id) !== 'story'
        || get_post_status($story_id) !== 'publish'
        || (int) get_post_field('post_author', $story_id) !== $uid
    ) {
        wp_send_json_error(['message' => __('Select one of your published stories.', 'default')], 400);
    }
    $title = trim(sanitize_text_field(wp_unslash((string) ($_POST['title'] ?? ''))));
    $category = hw_author_cosmetic_normalize_category(
        isset($_POST['category']) ? sanitize_key(wp_unslash((string) $_POST['category'])) : 'avatar_frame'
    );
    $price = max(100, min(5000, absint(wp_unslash($_POST['price'] ?? 300))));
    $desc = trim(sanitize_textarea_field(wp_unslash((string) ($_POST['description'] ?? ''))));
    $epithet = trim(sanitize_text_field(wp_unslash((string) ($_POST['epithet'] ?? ''))));
    $raw_asset_url = isset($_POST['asset_url']) ? sanitize_text_field(wp_unslash((string) $_POST['asset_url'])) : '';
    $validated_asset = hw_author_cosmetic_validate_asset_url($raw_asset_url);
    if (empty($validated_asset['ok'])) {
        wp_send_json_error(['message' => (string) ($validated_asset['message'] ?? __('Invalid artwork URL.', 'default'))], 400);
    }
    $asset_url = (string) ($validated_asset['url'] ?? '');
    if ($title === '') {
        wp_send_json_error(['message' => __('Cosmetic title is required.', 'default')], 400);
    }
    if (in_array($category, ['avatar_frame', 'profile_backdrop', 'badge'], true) && $asset_url === '') {
        wp_send_json_error(['message' => __('Upload a PNG or WebP image for this cosmetic category.', 'default')], 400);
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
        'style' => 'cozy',
        'description' => $desc,
    ];
    if ($asset_url !== '') {
        $meta['image_url'] = $asset_url;
    }
    if ($category === 'avatar_frame') {
        $meta['frame_scale'] = 1.72;
    }
    if ($category === 'nameplate_kit' && $epithet !== '') {
        $meta['epithet'] = mb_substr($epithet, 0, 40);
    }
    $ok = $wpdb->insert(
        $table,
        [
            'slug' => $slug,
            'name' => $title,
            'description' => $desc,
            'category' => $category,
            'rarity' => 'rare',
            'source_type' => 'purchase',
            'currency_type' => 'real_money',
            'price' => $price,
            'tier' => 'creator',
            'acquisition_badge' => 'creator',
            'asset_key' => $slug,
            'asset_url' => $asset_url,
            'is_active' => 0,
            'meta_json' => wp_json_encode($meta),
            'created_at' => $now,
            'updated_at' => $now,
        ],
        ['%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s']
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
                'asset_url' => $asset_url,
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

add_action('wp_ajax_hw_author_cosmetic_manage', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
    }
    hw_author_cosmetic_ensure_columns();
    $item_id = isset($_POST['item_id']) ? absint(wp_unslash($_POST['item_id'])) : 0;
    $op = isset($_POST['op']) ? sanitize_key(wp_unslash((string) $_POST['op'])) : '';
    if ($item_id <= 0 || !in_array($op, ['retire', 'edit', 'resubmit'], true)) {
        wp_send_json_error(['message' => __('Invalid cosmetic action.', 'default')], 400);
    }
    global $wpdb;
    $table = hw_cosmetics_table('hw_cosmetic_items');
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d LIMIT 1', $table, $item_id), ARRAY_A);
    if (!is_array($row) || hw_cosmetics_item_tied_author_id($row) !== $uid) {
        wp_send_json_error(['message' => __('Cosmetic not found.', 'default')], 404);
    }
    $meta = json_decode((string) ($row['meta_json'] ?? ''), true);
    $meta = is_array($meta) ? $meta : [];
    $now = current_time('mysql');

    if ($op === 'retire') {
        $meta['approval_status'] = 'retired';
        $wpdb->update(
            $table,
            ['is_active' => 0, 'meta_json' => wp_json_encode($meta), 'updated_at' => $now],
            ['id' => $item_id],
            ['%d', '%s', '%s'],
            ['%d']
        );
        wp_send_json_success(['status' => 'retired', 'message' => __('Cosmetic retired from the shop. Existing buyers keep their item.', 'default')]);
    }

    if (!function_exists('hw_user_has_author_premium') || !hw_user_has_author_premium($uid)) {
        wp_send_json_error(['message' => __('Author Premium is required to edit or resubmit a Story Cosmetic.', 'default')], 403);
    }
    $cur_status = (string) ($meta['approval_status'] ?? '');
    if (($op === 'resubmit' || in_array($cur_status, ['retired', 'rejected'], true)) && hw_author_cosmetic_has_open_slot($uid, $item_id)) {
        wp_send_json_error(['message' => __('You already have another active or pending Story Cosmetic slot. Retire it first.', 'default')], 409);
    }

    $title = trim(sanitize_text_field(wp_unslash((string) ($_POST['title'] ?? ($row['name'] ?? '')))));
    $price = max(100, min(5000, absint(wp_unslash($_POST['price'] ?? ($row['price'] ?? 300)))));
    $desc = trim(sanitize_textarea_field(wp_unslash((string) ($_POST['description'] ?? ($row['description'] ?? '')))));
    $asset_url = (string) ($row['asset_url'] ?? '');
    if (isset($_POST['asset_url'])) {
        $raw_asset_url = sanitize_text_field(wp_unslash((string) $_POST['asset_url']));
        $validated_asset = hw_author_cosmetic_validate_asset_url($raw_asset_url);
        if (empty($validated_asset['ok'])) {
            wp_send_json_error(['message' => (string) ($validated_asset['message'] ?? __('Invalid artwork URL.', 'default'))], 400);
        }
        $asset_url = (string) ($validated_asset['url'] ?? '');
    }
    if ($title === '') {
        wp_send_json_error(['message' => __('Title is required.', 'default')], 400);
    }
    $changed_creative = ($title !== (string) ($row['name'] ?? '')) || ($asset_url !== (string) ($row['asset_url'] ?? '')) || $op === 'resubmit';
    $meta['description'] = $desc;
    if ($asset_url !== '') {
        $meta['image_url'] = $asset_url;
    }
    $is_active = !empty($row['is_active']) ? 1 : 0;
    if ($changed_creative) {
        $meta['approval_status'] = 'pending';
        $is_active = 0;
    }
    $wpdb->update(
        $table,
        [
            'name' => $title,
            'description' => $desc,
            'price' => $price,
            'asset_url' => $asset_url,
            'is_active' => $is_active,
            'meta_json' => wp_json_encode($meta),
            'updated_at' => $now,
        ],
        ['id' => $item_id],
        ['%s', '%s', '%d', '%s', '%d', '%s', '%s'],
        ['%d']
    );
    if ($changed_creative && function_exists('hw_moderation_enqueue')) {
        hw_moderation_enqueue([
            'source' => 'author_cosmetic',
            'content_type' => 'author_cosmetic',
            'content_ref' => 'cosmetic:' . $item_id,
            'subject_user_id' => $uid,
            'reason' => 'Author-tied story cosmetic resubmit (70/30)',
            'preview' => ['title' => $title, 'category' => (string) ($row['category'] ?? ''), 'price_embers' => $price, 'asset_url' => $asset_url],
            'meta' => ['item_id' => $item_id, 'tied_author_id' => $uid, 'tied_story_id' => absint($meta['tied_story_id'] ?? 0)],
        ]);
    }
    wp_send_json_success([
        'status' => $changed_creative ? 'pending' : 'approved',
        'message' => $changed_creative
            ? __('Updated and submitted for admin review.', 'default')
            : __('Cosmetic price and details updated.', 'default'),
    ]);
});
