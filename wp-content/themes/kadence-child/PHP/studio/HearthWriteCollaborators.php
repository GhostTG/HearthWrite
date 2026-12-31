<?php
/**
 * Co-Author & Editor Story Collaboration:
 * - Schema installer for hw_story_collaborators
 * - Strict capability helpers (owner | co_author | editor | none)
 * - Invite / Respond / Remove / Update-Split AJAX handlers + audit logging
 * - Exact-integer revenue split ledger disbursement
 * - Studio Collaborators Clay tray renderer
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_COLLABORATORS_DB_VERSION')) {
    define('HW_COLLABORATORS_DB_VERSION', '1.0.0');
}

if (!defined('HW_COLLAB_MAX_COAUTHOR_BPS')) {
    define('HW_COLLAB_MAX_COAUTHOR_BPS', 9000);
}

if (!function_exists('hw_collaborators_install')) {
    /**
     * Install / upgrade hw_story_collaborators table.
     */
    function hw_collaborators_install(): void {
        if (get_option('hw_collaborators_db_v', '') === HW_COLLABORATORS_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $table = hw_table_name('hw_story_collaborators');

        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            story_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            invited_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            role VARCHAR(24) NOT NULL DEFAULT 'editor',
            revenue_share_bps SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'pending',
            created_at DATETIME NOT NULL,
            accepted_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_story_user (story_id, user_id),
            KEY idx_user_status (user_id, status)
        ) {$charset};";

        dbDelta($sql);
        update_option('hw_collaborators_db_v', HW_COLLABORATORS_DB_VERSION, false);
    }
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

if (!function_exists('hw_story_user_role')) {
    /**
     * Resolve a user's active role on a story: 'owner' | 'co_author' | 'editor' | 'none'.
     */
    function hw_story_user_role(int $story_id, int $user_id): string {
        $story_id = absint($story_id);
        $user_id = absint($user_id);
        if ($story_id <= 0 || $user_id <= 0) {
            return 'none';
        }
        $post = get_post($story_id);
        if (!$post || !isset($post->post_type) || (string) $post->post_type !== 'story') {
            return 'none';
        }
        if ((int) ($post->post_author ?? 0) === $user_id) {
            return 'owner';
        }
        if (!function_exists('hw_table_name')) {
            return 'none';
        }
        global $wpdb;
        $table = hw_table_name('hw_story_collaborators');
        $exists = function_exists('hw_table_exists')
            ? hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        if (!$exists) {
            return 'none';
        }
        $role = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT role FROM %i WHERE story_id = %d AND user_id = %d AND status = 'accepted' LIMIT 1",
            $table,
            $story_id,
            $user_id
        ));
        return in_array($role, ['co_author', 'editor'], true) ? $role : 'none';
    }
}

if (!function_exists('hw_story_user_can_edit_drafts')) {
    /**
     * Owner, accepted co-author, or accepted editor may edit drafts.
     */
    function hw_story_user_can_edit_drafts(int $story_id, int $user_id): bool {
        return in_array(hw_story_user_role($story_id, $user_id), ['owner', 'co_author', 'editor'], true);
    }
}

if (!function_exists('hw_story_user_can_publish')) {
    /**
     * Owner and accepted co-author may publish; editor is strictly denied.
     */
    function hw_story_user_can_publish(int $story_id, int $user_id): bool {
        return in_array(hw_story_user_role($story_id, $user_id), ['owner', 'co_author'], true);
    }
}

if (!function_exists('hw_story_user_can_manage_monetization')) {
    /**
     * Primary story owner ONLY may manage monetization and revenue splits.
     */
    function hw_story_user_can_manage_monetization(int $story_id, int $user_id): bool {
        return hw_story_user_role($story_id, $user_id) === 'owner';
    }
}

if (!function_exists('hw_story_list_collaborators')) {
    /**
     * @param int    $story_id
     * @param string $status_filter Optional status ('accepted', 'pending', or '' for all).
     * @return list<array<string,mixed>>
     */
    function hw_story_list_collaborators(int $story_id, string $status_filter = ''): array {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !function_exists('hw_table_name')) {
            return [];
        }
        global $wpdb;
        $table = hw_table_name('hw_story_collaborators');
        $exists = function_exists('hw_table_exists')
            ? hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        if (!$exists) {
            return [];
        }
        $status_filter = sanitize_key($status_filter);
        if ($status_filter !== '') {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE story_id = %d AND status = %s ORDER BY id ASC',
                    $table,
                    $story_id,
                    $status_filter
                ),
                ARRAY_A
            );
        } else {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE story_id = %d ORDER BY id ASC',
                    $table,
                    $story_id
                ),
                ARRAY_A
            );
        }
        $out = [];
        foreach ((array) $rows as $row) {
            $uid = (int) ($row['user_id'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'story_id' => $story_id,
                'user_id' => $uid,
                'display_name' => (string) get_the_author_meta('display_name', $uid),
                'profile_url' => function_exists('hw_profile_url_for_user')
                    ? (string) hw_profile_url_for_user($uid)
                    : (string) get_author_posts_url($uid),
                'role' => (string) ($row['role'] ?? 'editor'),
                'revenue_share_bps' => (int) ($row['revenue_share_bps'] ?? 0),
                'status' => (string) ($row['status'] ?? 'pending'),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'accepted_at' => (string) ($row['accepted_at'] ?? ''),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_story_accepted_coauthors')) {
    /**
     * Accepted co-authors for public byline rendering on Story Hero.
     *
     * @return list<array<string,mixed>>
     */
    function hw_story_accepted_coauthors(int $story_id): array {
        $all = hw_story_list_collaborators($story_id, 'accepted');
        return array_values(array_filter($all, static function (array $row): bool {
            return (string) ($row['role'] ?? '') === 'co_author';
        }));
    }
}

if (!function_exists('hw_collab_total_coauthor_bps')) {
    function hw_collab_total_coauthor_bps(int $story_id, int $exclude_user_id = 0): int {
        global $wpdb;
        $table = hw_table_name('hw_story_collaborators');
        if ($exclude_user_id > 0) {
            return (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(revenue_share_bps), 0) FROM %i
                 WHERE story_id = %d AND role = 'co_author' AND status IN ('pending', 'accepted') AND user_id <> %d",
                $table,
                $story_id,
                $exclude_user_id
            ));
        }
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(revenue_share_bps), 0) FROM %i
             WHERE story_id = %d AND role = 'co_author' AND status IN ('pending', 'accepted')",
            $table,
            $story_id
        ));
    }
}

if (!function_exists('hw_collab_invite_member')) {
    /**
     * Invite a co-author or editor to a story (owner only).
     *
     * @return array<string,mixed>
     */
    function hw_collab_invite_member(
        int $story_id,
        int $owner_id,
        int $target_user_id,
        string $role,
        int $revenue_share_bps = 0
    ): array {
        $story_id = absint($story_id);
        $owner_id = absint($owner_id);
        $target_user_id = absint($target_user_id);
        $role = sanitize_key($role);
        if ($story_id <= 0 || $owner_id <= 0 || $target_user_id <= 0) {
            return ['ok' => false, 'status' => 400, 'message' => 'Invalid story or user.'];
        }
        if (!hw_story_user_can_manage_monetization($story_id, $owner_id)) {
            return ['ok' => false, 'status' => 403, 'message' => 'Only the story owner can invite collaborators.'];
        }
        if ($target_user_id === $owner_id) {
            return ['ok' => false, 'status' => 400, 'message' => 'You are already the story owner.'];
        }
        if (!in_array($role, ['co_author', 'editor'], true)) {
            return ['ok' => false, 'status' => 400, 'message' => 'Invalid collaborator role.'];
        }

        $bps = ($role === 'co_author') ? max(0, (int) $revenue_share_bps) : 0;
        if ($bps > HW_COLLAB_MAX_COAUTHOR_BPS) {
            return ['ok' => false, 'status' => 400, 'message' => 'Total co-author share cannot exceed 90%.'];
        }
        if ($role === 'co_author') {
            $other_bps = hw_collab_total_coauthor_bps($story_id, $target_user_id);
            if (($other_bps + $bps) > HW_COLLAB_MAX_COAUTHOR_BPS) {
                return ['ok' => false, 'status' => 400, 'message' => 'Total co-author share cannot exceed 90%.'];
            }
        }

        global $wpdb;
        $table = hw_table_name('hw_story_collaborators');
        $now = function_exists('hw_now_mysql') ? hw_now_mysql() : current_time('mysql');
        $existing = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT id FROM %i WHERE story_id = %d AND user_id = %d LIMIT 1',
            $table,
            $story_id,
            $target_user_id
        ));

        if ($existing > 0) {
            $wpdb->update(
                $table,
                [
                    'invited_by' => $owner_id,
                    'role' => $role,
                    'revenue_share_bps' => $bps,
                    'status' => 'pending',
                    'accepted_at' => null,
                ],
                ['id' => $existing]
            );
        } else {
            $inserted = $wpdb->insert(
                $table,
                [
                    'story_id' => $story_id,
                    'user_id' => $target_user_id,
                    'invited_by' => $owner_id,
                    'role' => $role,
                    'revenue_share_bps' => $bps,
                    'status' => 'pending',
                    'created_at' => $now,
                    'accepted_at' => null,
                ],
                ['%d', '%d', '%d', '%s', '%d', '%s', '%s', '%s']
            );
            if (!$inserted) {
                return ['ok' => false, 'status' => 500, 'message' => 'Could not create invite.'];
            }
        }

        if (function_exists('hw_account_audit_log')) {
            hw_account_audit_log($owner_id, 'collab_invite', [
                'story_id' => $story_id,
                'target_user_id' => $target_user_id,
                'role' => $role,
                'revenue_share_bps' => $bps,
            ]);
        }
        if (function_exists('hw_notifications_insert')) {
            hw_notifications_insert(
                'user_' . $target_user_id,
                'collab_invite',
                $story_id,
                0,
                [
                    'story_id' => $story_id,
                    'story_title' => (string) get_the_title($story_id),
                    'role' => $role,
                    'revenue_share_bps' => $bps,
                    'invited_by' => $owner_id,
                ]
            );
        }

        return [
            'ok' => true,
            'story_id' => $story_id,
            'user_id' => $target_user_id,
            'role' => $role,
            'revenue_share_bps' => $bps,
            'status' => 'pending',
        ];
    }
}

if (!function_exists('hw_collab_respond_invite')) {
    /**
     * Accept or decline a pending collaborator invite.
     *
     * @return array<string,mixed>
     */
    function hw_collab_respond_invite(int $story_id, int $user_id, string $decision): array {
        $story_id = absint($story_id);
        $user_id = absint($user_id);
        $decision = sanitize_key($decision);
        if ($story_id <= 0 || $user_id <= 0 || !in_array($decision, ['accept', 'decline'], true)) {
            return ['ok' => false, 'status' => 400, 'message' => 'Invalid invite response.'];
        }
        global $wpdb;
        $table = hw_table_name('hw_story_collaborators');
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT id, role, revenue_share_bps, status FROM %i WHERE story_id = %d AND user_id = %d LIMIT 1',
            $table,
            $story_id,
            $user_id
        ), ARRAY_A);
        if (empty($row['id']) || (string) ($row['status'] ?? '') !== 'pending') {
            return ['ok' => false, 'status' => 404, 'message' => 'Pending invite not found.'];
        }
        $now = function_exists('hw_now_mysql') ? hw_now_mysql() : current_time('mysql');
        $new_status = $decision === 'accept' ? 'accepted' : 'declined';
        $wpdb->update(
            $table,
            [
                'status' => $new_status,
                'accepted_at' => $decision === 'accept' ? $now : null,
            ],
            ['id' => (int) $row['id']]
        );
        if (function_exists('hw_account_audit_log')) {
            hw_account_audit_log($user_id, 'collab_' . $new_status, [
                'story_id' => $story_id,
                'role' => (string) ($row['role'] ?? ''),
                'revenue_share_bps' => (int) ($row['revenue_share_bps'] ?? 0),
            ]);
        }
        return [
            'ok' => true,
            'story_id' => $story_id,
            'user_id' => $user_id,
            'status' => $new_status,
        ];
    }
}

if (!function_exists('hw_collab_remove_member')) {
    /**
     * Remove a collaborator (owner removes any member; member may leave).
     *
     * @return array<string,mixed>
     */
    function hw_collab_remove_member(int $story_id, int $actor_id, int $target_user_id): array {
        $story_id = absint($story_id);
        $actor_id = absint($actor_id);
        $target_user_id = absint($target_user_id);
        if ($story_id <= 0 || $actor_id <= 0 || $target_user_id <= 0) {
            return ['ok' => false, 'status' => 400, 'message' => 'Invalid request.'];
        }
        $is_owner = hw_story_user_can_manage_monetization($story_id, $actor_id);
        if (!$is_owner && $actor_id !== $target_user_id) {
            return ['ok' => false, 'status' => 403, 'message' => 'Forbidden.'];
        }
        global $wpdb;
        $table = hw_table_name('hw_story_collaborators');
        $wpdb->delete($table, ['story_id' => $story_id, 'user_id' => $target_user_id], ['%d', '%d']);
        if (function_exists('hw_account_audit_log')) {
            hw_account_audit_log($actor_id, 'collab_remove', [
                'story_id' => $story_id,
                'target_user_id' => $target_user_id,
            ]);
        }
        return ['ok' => true, 'story_id' => $story_id, 'user_id' => $target_user_id, 'removed' => true];
    }
}

if (!function_exists('hw_collab_update_member_split')) {
    /**
     * Update a co-author's revenue share (bps). Resets status to 'pending' for re-acceptance and logs audit.
     *
     * @return array<string,mixed>
     */
    function hw_collab_update_member_split(int $story_id, int $owner_id, int $target_user_id, int $revenue_share_bps): array {
        $story_id = absint($story_id);
        $owner_id = absint($owner_id);
        $target_user_id = absint($target_user_id);
        $bps = max(0, (int) $revenue_share_bps);
        if ($story_id <= 0 || $owner_id <= 0 || $target_user_id <= 0) {
            return ['ok' => false, 'status' => 400, 'message' => 'Invalid request.'];
        }
        if (!hw_story_user_can_manage_monetization($story_id, $owner_id)) {
            return ['ok' => false, 'status' => 403, 'message' => 'Only the story owner can update revenue splits.'];
        }
        global $wpdb;
        $table = hw_table_name('hw_story_collaborators');
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT id, role, revenue_share_bps FROM %i WHERE story_id = %d AND user_id = %d LIMIT 1',
            $table,
            $story_id,
            $target_user_id
        ), ARRAY_A);
        if (empty($row['id']) || (string) ($row['role'] ?? '') !== 'co_author') {
            return ['ok' => false, 'status' => 404, 'message' => 'Co-author not found.'];
        }
        $other_bps = hw_collab_total_coauthor_bps($story_id, $target_user_id);
        if (($other_bps + $bps) > HW_COLLAB_MAX_COAUTHOR_BPS) {
            return ['ok' => false, 'status' => 400, 'message' => 'Total co-author share cannot exceed 90%.'];
        }

        $wpdb->update(
            $table,
            [
                'revenue_share_bps' => $bps,
                'status' => 'pending',
                'accepted_at' => null,
            ],
            ['id' => (int) $row['id']]
        );
        if (function_exists('hw_account_audit_log')) {
            hw_account_audit_log($owner_id, 'collab_update_split', [
                'story_id' => $story_id,
                'target_user_id' => $target_user_id,
                'previous_bps' => (int) ($row['revenue_share_bps'] ?? 0),
                'revenue_share_bps' => $bps,
            ]);
        }
        return [
            'ok' => true,
            'story_id' => $story_id,
            'user_id' => $target_user_id,
            'revenue_share_bps' => $bps,
            'status' => 'pending',
        ];
    }
}

if (!function_exists('hw_collab_distribute_creator_embers')) {
    /**
     * Pure integer-exact creator revenue split disbursement via hw_ledger_write().
     * Guarantees sum(disbursed) === $net_creator_embers; any rounding remainder stays with primary owner.
     *
     * @param int                  $story_id
     * @param int                  $net_creator_embers
     * @param string               $base_idempotency_key
     * @param string               $reason
     * @param array<string,mixed>  $meta
     * @return array<string,mixed>
     */
    function hw_collab_distribute_creator_embers(
        int $story_id,
        int $net_creator_embers,
        string $base_idempotency_key,
        string $reason,
        array $meta = []
    ): array {
        $story_id = absint($story_id);
        $net_creator_embers = (int) $net_creator_embers;
        $base_key = sanitize_text_field($base_idempotency_key);
        $reason = sanitize_key($reason);
        if ($story_id <= 0 || $net_creator_embers <= 0 || $base_key === '' || $reason === '') {
            return ['ok' => false, 'error' => 'invalid_args', 'distributions' => []];
        }
        $post = get_post($story_id);
        $owner_id = $post ? absint($post->post_author ?? 0) : 0;
        if ($owner_id <= 0) {
            return ['ok' => false, 'error' => 'missing_owner', 'distributions' => []];
        }
        if (!function_exists('hw_ledger_write')) {
            return ['ok' => false, 'error' => 'ledger_unavailable', 'distributions' => []];
        }

        $coauthors = hw_story_accepted_coauthors($story_id);
        $shares = [];
        $coauthor_sum = 0;
        $allocated_bps = 0;

        foreach ($coauthors as $ca) {
            $uid = absint($ca['user_id'] ?? 0);
            $bps = max(0, (int) ($ca['revenue_share_bps'] ?? 0));
            if ($uid <= 0 || $uid === $owner_id || $bps <= 0) {
                continue;
            }
            if (($allocated_bps + $bps) > HW_COLLAB_MAX_COAUTHOR_BPS) {
                $bps = max(0, HW_COLLAB_MAX_COAUTHOR_BPS - $allocated_bps);
            }
            if ($bps <= 0) {
                continue;
            }
            $allocated_bps += $bps;
            $amount = intdiv($net_creator_embers * $bps, 10000);
            $coauthor_sum += $amount;
            $shares[] = [
                'user_id' => $uid,
                'role' => 'co_author',
                'bps' => $bps,
                'amount' => $amount,
            ];
        }

        $owner_amount = $net_creator_embers - $coauthor_sum;
        $owner_bps = 10000 - $allocated_bps;
        array_unshift($shares, [
            'user_id' => $owner_id,
            'role' => 'owner',
            'bps' => $owner_bps,
            'amount' => $owner_amount,
        ]);

        $distributions = [];
        $all_ok = true;
        foreach ($shares as $s) {
            if ((int) $s['amount'] <= 0) {
                continue;
            }
            $key = $base_key . ':split:' . (int) $s['user_id'];
            $res = hw_ledger_write([
                'account_type' => 'embers',
                'account_id' => (int) $s['user_id'],
                'entry_type' => $reason,
                'amount' => (int) $s['amount'],
                'currency' => 'EMB',
                'key' => $key,
                'meta' => array_merge($meta, [
                    'story_id' => $story_id,
                    'role' => $s['role'],
                    'split_bps' => (int) $s['bps'],
                ]),
            ]);
            if (empty($res['ok'])) {
                $all_ok = false;
            }
            $distributions[] = [
                'user_id' => (int) $s['user_id'],
                'role' => $s['role'],
                'bps' => (int) $s['bps'],
                'amount' => (int) $s['amount'],
                'key' => $key,
                'ok' => !empty($res['ok']),
                'duplicate' => !empty($res['duplicate']),
                'entry_id' => (int) ($res['entry_id'] ?? 0),
            ];
        }

        return [
            'ok' => $all_ok,
            'story_id' => $story_id,
            'owner_id' => $owner_id,
            'total_embers' => $net_creator_embers,
            'distributions' => $distributions,
        ];
    }
}

/* ============================================================
   STUDIO COLLABORATORS CLAY TRAY
============================================================ */

if (!function_exists('hw_collab_render_studio_card')) {
    /**
     * Render Studio Collaborators Clay tray (Owner + Co-Authors + Editors, 100% split bar, Invite form).
     */
    function hw_collab_render_studio_card(int $story_id): string {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return '';
        }
        $post = get_post($story_id);
        if (!$post || (string) ($post->post_type ?? '') !== 'story') {
            return '';
        }
        $owner_id = (int) ($post->post_author ?? 0);
        $owner_name = $owner_id > 0 ? (string) get_the_author_meta('display_name', $owner_id) : '';
        $collabs = hw_story_list_collaborators($story_id);
        $coauthor_bps = 0;
        foreach ($collabs as $c) {
            if ((string) $c['role'] === 'co_author' && in_array((string) $c['status'], ['accepted', 'pending'], true)) {
                $coauthor_bps += (int) $c['revenue_share_bps'];
            }
        }
        $owner_bps = max(1000, 10000 - $coauthor_bps);
        $owner_pct = round($owner_bps / 100, 1);
        $nonce = wp_create_nonce('hw_story_nonce');
        $ajax = admin_url('admin-ajax.php');

        ob_start();
        ?>
        <section class="lib-slab hw-studio-slab hw-collab-card" data-hw-collab-card data-story-id="<?php echo esc_attr((string) $story_id); ?>" data-ajax="<?php echo esc_url($ajax); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
            <header class="hw-studio-slab__head">
                <h2><?php esc_html_e('Collaborators', 'default'); ?></h2>
                <span class="hw-studio-count"><?php echo esc_html(number_format_i18n(count($collabs) + 1)); ?></span>
            </header>
            <div class="md-well hw-studio-slab__well">
                <div class="hw-collab-bar" aria-label="<?php esc_attr_e('Revenue split allocation', 'default'); ?>">
                    <span class="hw-collab-bar__owner" style="width:<?php echo esc_attr((string) $owner_pct); ?>%"></span>
                    <?php if ($coauthor_bps > 0) : ?>
                        <span class="hw-collab-bar__co" style="width:<?php echo esc_attr((string) round($coauthor_bps / 100, 1)); ?>%"></span>
                    <?php endif; ?>
                </div>
                <ul class="hw-ad-community__list">
                    <li class="hw-ad-community__report">
                        <div class="hw-studio-row__copy">
                            <h3><?php echo esc_html($owner_name); ?> <span class="md-chip"><?php esc_html_e('Owner', 'default'); ?></span></h3>
                            <p><?php echo esc_html(sprintf(__('%s%% revenue share', 'default'), number_format_i18n($owner_pct, 0))); ?></p>
                        </div>
                    </li>
                    <?php foreach ($collabs as $c) :
                        $cuid = (int) $c['user_id'];
                        $role_label = (string) $c['role'] === 'co_author' ? __('Co-Author', 'default') : __('Editor', 'default');
                        $pct = round(((int) $c['revenue_share_bps']) / 100, 1);
                        ?>
                        <li class="hw-ad-community__report" data-hw-collab-row="<?php echo esc_attr((string) $cuid); ?>">
                            <div class="hw-studio-row__copy">
                                <h3>
                                    <?php echo esc_html((string) $c['display_name']); ?>
                                    <span class="md-chip"><?php echo esc_html($role_label); ?></span>
                                    <?php if ((string) $c['status'] !== 'accepted') : ?>
                                        <span class="md-chip"><?php echo esc_html(ucfirst((string) $c['status'])); ?></span>
                                    <?php endif; ?>
                                </h3>
                                <p>
                                    <?php if ((string) $c['role'] === 'co_author') : ?>
                                        <?php echo esc_html(sprintf(__('%s%% revenue share', 'default'), number_format_i18n($pct, 0))); ?>
                                    <?php else : ?>
                                        <?php esc_html_e('Draft access', 'default'); ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <div class="hw-ad-community__report-actions">
                                <button type="button" class="cbtn sm" data-hw-collab-remove data-user-id="<?php echo esc_attr((string) $cuid); ?>"><?php esc_html_e('Remove', 'default'); ?></button>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <form class="hw-ad-community__create" data-hw-collab-invite-form>
                    <label class="hw-ad-community__field">
                        <span><?php esc_html_e('User ID or username', 'default'); ?></span>
                        <input type="text" name="user" required maxlength="80" />
                    </label>
                    <label class="hw-ad-community__field">
                        <span><?php esc_html_e('Role', 'default'); ?></span>
                        <select name="role">
                            <option value="co_author"><?php esc_html_e('Co-Author', 'default'); ?></option>
                            <option value="editor"><?php esc_html_e('Editor', 'default'); ?></option>
                        </select>
                    </label>
                    <label class="hw-ad-community__field">
                        <span><?php esc_html_e('Revenue share (%)', 'default'); ?></span>
                        <input type="number" name="share_pct" min="0" max="90" step="1" value="0" />
                    </label>
                    <div class="hw-ad-community__create-actions">
                        <button type="submit" class="cbtn pri"><?php esc_html_e('Invite', 'default'); ?></button>
                        <p class="hw-ad-community__status is-hidden" data-hw-collab-status role="status"></p>
                    </div>
                </form>
            </div>
        </section>
        <script>
        (function () {
          var card = document.querySelector('[data-hw-collab-card]');
          if (!card || card.getAttribute('data-bound') === '1') return;
          card.setAttribute('data-bound', '1');
          var ajax = card.getAttribute('data-ajax') || '';
          var nonce = card.getAttribute('data-nonce') || '';
          var storyId = card.getAttribute('data-story-id') || '0';
          function post(action, fields) {
            var fd = new FormData();
            fd.append('action', action);
            fd.append('nonce', nonce);
            fd.append('story_id', storyId);
            Object.keys(fields || {}).forEach(function (k) { fd.append(k, fields[k]); });
            return fetch(ajax, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); });
          }
          var form = card.querySelector('[data-hw-collab-invite-form]');
          if (form) {
            form.addEventListener('submit', function (e) {
              e.preventDefault();
              var status = form.querySelector('[data-hw-collab-status]');
              var userVal = (form.querySelector('[name="user"]') || {}).value || '';
              var roleVal = (form.querySelector('[name="role"]') || {}).value || 'editor';
              var pctVal = parseInt((form.querySelector('[name="share_pct"]') || {}).value || '0', 10) || 0;
              post('hw_collab_invite', {
                user: userVal,
                role: roleVal,
                revenue_share_bps: String(Math.max(0, Math.min(90, pctVal)) * 100)
              }).then(function (json) {
                if (status) {
                  status.classList.remove('is-hidden');
                  status.textContent = (json && json.success) ? 'Invite sent.' : ((json && json.data && json.data.message) || 'Could not send invite.');
                }
                if (json && json.success) window.location.reload();
              });
            });
          }
          card.addEventListener('click', function (e) {
            var rm = e.target.closest('[data-hw-collab-remove]');
            if (!rm) return;
            e.preventDefault();
            rm.disabled = true;
            post('hw_collab_remove', { user_id: rm.getAttribute('data-user-id') || '0' }).then(function (json) {
              if (json && json.success) {
                var row = rm.closest('[data-hw-collab-row]');
                if (row) row.remove();
              } else {
                rm.disabled = false;
              }
            });
          });
        })();
        </script>
        <?php
        return (string) ob_get_clean();
    }
}

/* ============================================================
   AJAX HANDLERS
============================================================ */

function hw_ajax_collab_invite(): void {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required.'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('collab_invite', 20, 60);
    }
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $target_uid = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    if ($target_uid <= 0 && isset($_POST['user'])) {
        $raw_user = trim(sanitize_text_field((string) wp_unslash($_POST['user'])));
        if (ctype_digit($raw_user)) {
            $target_uid = (int) $raw_user;
        } elseif ($raw_user !== '' && function_exists('get_user_by')) {
            $u = get_user_by('login', $raw_user) ?: get_user_by('email', $raw_user);
            if ($u && isset($u->ID)) {
                $target_uid = (int) $u->ID;
            }
        }
    }
    $role = isset($_POST['role']) ? sanitize_key((string) wp_unslash($_POST['role'])) : 'editor';
    $bps = isset($_POST['revenue_share_bps']) ? absint($_POST['revenue_share_bps']) : 0;

    $res = hw_collab_invite_member($story_id, (int) get_current_user_id(), $target_uid, $role, $bps);
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => (string) ($res['message'] ?? 'Could not send invite.')], (int) ($res['status'] ?? 400));
    }
    wp_send_json_success($res);
}
add_action('wp_ajax_hw_collab_invite', 'hw_ajax_collab_invite');

function hw_ajax_collab_respond(): void {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required.'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('collab_respond', 20, 60);
    }
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $decision = isset($_POST['decision']) ? sanitize_key((string) wp_unslash($_POST['decision'])) : '';
    $res = hw_collab_respond_invite($story_id, (int) get_current_user_id(), $decision);
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => (string) ($res['message'] ?? 'Could not respond to invite.')], (int) ($res['status'] ?? 400));
    }
    wp_send_json_success($res);
}
add_action('wp_ajax_hw_collab_respond', 'hw_ajax_collab_respond');

function hw_ajax_collab_remove(): void {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required.'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('collab_remove', 20, 60);
    }
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $target_uid = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    $res = hw_collab_remove_member($story_id, (int) get_current_user_id(), $target_uid);
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => (string) ($res['message'] ?? 'Could not remove collaborator.')], (int) ($res['status'] ?? 400));
    }
    wp_send_json_success($res);
}
add_action('wp_ajax_hw_collab_remove', 'hw_ajax_collab_remove');

function hw_ajax_collab_update_split(): void {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required.'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('collab_update_split', 20, 60);
    }
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $target_uid = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    $bps = isset($_POST['revenue_share_bps']) ? absint($_POST['revenue_share_bps']) : 0;
    $res = hw_collab_update_member_split($story_id, (int) get_current_user_id(), $target_uid, $bps);
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => (string) ($res['message'] ?? 'Could not update split.')], (int) ($res['status'] ?? 400));
    }
    wp_send_json_success($res);
}
add_action('wp_ajax_hw_collab_update_split', 'hw_ajax_collab_update_split');
