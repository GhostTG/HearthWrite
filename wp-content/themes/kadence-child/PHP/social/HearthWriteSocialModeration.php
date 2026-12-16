<?php
/**
 * Social v2 moderation — community settings updates, roles, caps, transfer, member actions.
 * Loaded by HearthWriteSocialCore.php. @see docs/social-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_social_community_update')) {
    /**
     * @param array{name?:string,description?:string,category_key?:string,rules?:array<int,string>,cover_id?:int,icon_id?:int} $args
     * @return true|WP_Error
     * @param mixed $community_id
     * @param mixed $user_id
     */
    function hw_social_community_update($community_id, $user_id, array $args) {
        global $wpdb;
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        if (!hw_social_community_user_can($community_id, $user_id, 'edit_settings')) {
            return new WP_Error('forbidden', 'Not allowed to edit settings.');
        }
        $c = hw_social_community_get($community_id);
        if (!$c) {
            return new WP_Error('missing', 'Community not found.');
        }
        $settings = hw_social_community_settings_array($c);
        $update = ['updated_at' => current_time('mysql')];
        $formats = ['%s'];
        if (array_key_exists('name', $args)) {
            $name = sanitize_text_field((string) $args['name']);
            if ($name === '' || mb_strlen($name) < 3) {
                return new WP_Error('name', 'Name must be at least 3 characters.');
            }
            $update['name'] = $name;
            $formats[] = '%s';
        }
        if (array_key_exists('description', $args)) {
            $update['description'] = sanitize_textarea_field((string) $args['description']);
            $formats[] = '%s';
        }
        if (array_key_exists('category_key', $args)) {
            $update['category_key'] = sanitize_key((string) $args['category_key']) ?: 'writing';
            $formats[] = '%s';
        }
        if (array_key_exists('cover_id', $args)) {
            $update['cover_id'] = absint($args['cover_id']);
            $formats[] = '%d';
        }
        if (array_key_exists('icon_id', $args)) {
            $update['icon_id'] = absint($args['icon_id']);
            $formats[] = '%d';
        }
        if (array_key_exists('rules', $args) && is_array($args['rules'])) {
            $rules = [];
            foreach ($args['rules'] as $rule) {
                $rule = sanitize_text_field((string) $rule);
                if ($rule !== '') {
                    $rules[] = $rule;
                }
                if (count($rules) >= 12) {
                    break;
                }
            }
            $settings['rules'] = $rules;
        }
        $update['settings'] = wp_json_encode($settings);
        $formats[] = '%s';
        $table = hw_social_v2_table('hw_communities');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update($table, $update, ['id' => $community_id], $formats, ['%d']);
        return true;
    }
}

if (!function_exists('hw_social_community_set_role')) {
    /**
     * Promote/demote between member and moderator. Owner-only via manage_roles.
     *
     * @return true|WP_Error
     * @param mixed $actor_id
     * @param mixed $community_id
     * @param mixed $role
     * @param mixed $target_user_id
     */
    function hw_social_community_set_role($community_id, $actor_id, $target_user_id, $role) {
        global $wpdb;
        $community_id = absint($community_id);
        $actor_id = absint($actor_id);
        $target_user_id = absint($target_user_id);
        $role = sanitize_key((string) $role);
        if (!in_array($role, ['member', 'moderator'], true)) {
            return new WP_Error('invalid', 'Role must be member or moderator.');
        }
        if (!hw_social_community_user_can($community_id, $actor_id, 'manage_roles')) {
            return new WP_Error('forbidden', 'Not allowed to manage roles.');
        }
        if ($target_user_id <= 0 || $target_user_id === $actor_id) {
            return new WP_Error('invalid', 'You cannot change your own role.');
        }
        $c = hw_social_community_get($community_id);
        if (!$c) {
            return new WP_Error('missing', 'Community not found.');
        }
        if ((int) ($c['owner_id'] ?? 0) === $target_user_id) {
            return new WP_Error('owner', 'Cannot change the owner role here. Transfer ownership instead.');
        }
        $m = hw_social_membership_get($community_id, $target_user_id);
        if (!$m || ($m['status'] ?? '') !== 'active') {
            return new WP_Error('missing', 'Member not found.');
        }
        if (($m['role'] ?? '') === 'owner') {
            return new WP_Error('owner', 'Cannot change the owner role here.');
        }
        if (!hw_social_community_can_act_on_member($community_id, $actor_id, $target_user_id)) {
            return new WP_Error('forbidden', 'You can only change roles for members of a lower rank.');
        }
        $table = hw_social_v2_table('hw_community_memberships');
        $data = ['role' => $role];
        $formats = ['%s'];
        if ($role === 'member') {
            $data['caps'] = '';
            $formats[] = '%s';
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update($table, $data, ['id' => (int) $m['id']], $formats, ['%d']);
        return true;
    }
}

if (!function_exists('hw_social_community_set_caps')) {
    /**
     * @param array{moderator_caps?:array<string,bool>,user_id?:int,caps?:array<string,bool>|null} $args
     * @return true|WP_Error
     * @param mixed $actor_id
     * @param mixed $community_id
     */
    function hw_social_community_set_caps($community_id, $actor_id, array $args) {
        global $wpdb;
        $community_id = absint($community_id);
        $actor_id = absint($actor_id);
        if (!hw_social_community_user_can($community_id, $actor_id, 'manage_roles')) {
            return new WP_Error('forbidden', 'Not allowed to manage permissions.');
        }
        $c = hw_social_community_get($community_id);
        if (!$c) {
            return new WP_Error('missing', 'Community not found.');
        }

        if (!empty($args['moderator_caps']) && is_array($args['moderator_caps'])) {
            $defaults = hw_social_community_default_moderator_caps();
            $next = [];
            foreach ($defaults as $key => $fallback) {
                if ($key === 'transfer_ownership') {
                    $next[$key] = false;
                    continue;
                }
                $next[$key] = array_key_exists($key, $args['moderator_caps'])
                    ? !empty($args['moderator_caps'][$key])
                    : $fallback;
            }
            $settings = hw_social_community_settings_array($c);
            $settings['moderator_caps'] = $next;
            $table = hw_social_v2_table('hw_communities');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update(
                $table,
                ['settings' => wp_json_encode($settings), 'updated_at' => current_time('mysql')],
                ['id' => $community_id],
                ['%s', '%s'],
                ['%d']
            );
        }

        $target_user_id = absint($args['user_id'] ?? 0);
        if ($target_user_id > 0) {
            if ($target_user_id === $actor_id) {
                return new WP_Error('invalid', 'You cannot override your own permissions here.');
            }
            if ((int) ($c['owner_id'] ?? 0) === $target_user_id) {
                return new WP_Error('owner', 'Owner permissions cannot be overridden.');
            }
            if (!hw_social_community_can_act_on_member($community_id, $actor_id, $target_user_id)) {
                return new WP_Error('forbidden', 'You can only override permissions for members of a lower rank.');
            }
            $m = hw_social_membership_get($community_id, $target_user_id);
            if (!$m || ($m['status'] ?? '') !== 'active' || ($m['role'] ?? '') !== 'moderator') {
                return new WP_Error('invalid', 'Caps can only be set on active moderators.');
            }
            $caps_payload = $args['caps'] ?? null;
            $encoded = null;
            if (is_array($caps_payload)) {
                $clean = [];
                foreach (hw_social_community_cap_keys() as $key) {
                    if ($key === 'transfer_ownership') {
                        continue;
                    }
                    if (array_key_exists($key, $caps_payload)) {
                        $clean[$key] = !empty($caps_payload[$key]);
                    }
                }
                $encoded = wp_json_encode($clean);
            }
            $memberships = hw_social_v2_table('hw_community_memberships');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update(
                $memberships,
                ['caps' => $encoded],
                ['id' => (int) $m['id']],
                ['%s'],
                ['%d']
            );
        }
        return true;
    }
}

if (!function_exists('hw_social_community_transfer')) {
    /**
     * @return true|WP_Error
     * @param mixed $actor_id
     * @param mixed $community_id
     * @param mixed $new_owner_id
     */
    function hw_social_community_transfer($community_id, $actor_id, $new_owner_id) {
        global $wpdb;
        $community_id = absint($community_id);
        $actor_id = absint($actor_id);
        $new_owner_id = absint($new_owner_id);
        if (!hw_social_community_user_can($community_id, $actor_id, 'transfer_ownership')) {
            return new WP_Error('forbidden', 'Only the owner can transfer ownership.');
        }
        if ($new_owner_id <= 0 || $new_owner_id === $actor_id) {
            return new WP_Error('invalid', 'Choose a different member.');
        }
        $c = hw_social_community_get($community_id);
        if (!$c || (int) ($c['owner_id'] ?? 0) !== $actor_id) {
            return new WP_Error('forbidden', 'Only the owner can transfer ownership.');
        }
        $target = hw_social_membership_get($community_id, $new_owner_id);
        if (!$target || ($target['status'] ?? '') !== 'active') {
            return new WP_Error('missing', 'New owner must be an active member.');
        }
        $memberships = hw_social_v2_table('hw_community_memberships');
        $communities = hw_social_v2_table('hw_communities');
        $now = current_time('mysql');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update(
            $memberships,
            ['role' => 'moderator', 'caps' => null],
            ['community_id' => $community_id, 'user_id' => $actor_id],
            ['%s', '%s'],
            ['%d', '%d']
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update(
            $memberships,
            ['role' => 'owner', 'caps' => null],
            ['id' => (int) $target['id']],
            ['%s', '%s'],
            ['%d']
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update(
            $communities,
            ['owner_id' => $new_owner_id, 'updated_at' => $now],
            ['id' => $community_id],
            ['%d', '%s'],
            ['%d']
        );
        return true;
    }
}

if (!function_exists('hw_social_community_moderate_member')) {
    /**
     * @param string $mode kick|ban|timeout|untimeout
     * @param int    $duration_minutes Required for timeout (10–10080).
     * @return true|WP_Error
     * @param mixed $actor_id
     * @param mixed $community_id
     * @param mixed $target_user_id
     */
    function hw_social_community_moderate_member($community_id, $actor_id, $target_user_id, $mode = 'kick', $duration_minutes = 0) {
        global $wpdb;
        $community_id = absint($community_id);
        $actor_id = absint($actor_id);
        $target_user_id = absint($target_user_id);
        $mode = sanitize_key((string) $mode);
        $duration_minutes = absint($duration_minutes);
        if (!in_array($mode, ['kick', 'ban', 'timeout', 'untimeout'], true)) {
            return new WP_Error('invalid', 'Invalid moderation mode.');
        }
        $needs_kick_cap = in_array($mode, ['kick', 'ban'], true);
        $cap = $needs_kick_cap ? 'kick_ban' : 'moderate_posts';
        if (!hw_social_community_user_can($community_id, $actor_id, $cap)) {
            return new WP_Error(
                'forbidden',
                $needs_kick_cap ? 'Not allowed to remove members.' : 'Not allowed to timeout members.'
            );
        }
        if ($target_user_id <= 0 || $target_user_id === $actor_id) {
            return new WP_Error('invalid', 'You cannot moderate yourself.');
        }
        $c = hw_social_community_get($community_id);
        if (!$c) {
            return new WP_Error('missing', 'Community not found.');
        }
        if ((int) ($c['owner_id'] ?? 0) === $target_user_id) {
            return new WP_Error('owner', 'Cannot moderate the owner.');
        }
        $m = hw_social_membership_get($community_id, $target_user_id);
        if (!$m) {
            return new WP_Error('missing', 'Member not found.');
        }
        if (($m['role'] ?? '') === 'owner') {
            return new WP_Error('owner', 'Cannot moderate the owner.');
        }
        // Must strictly outrank the target (owner > moderator > member).
        if (!hw_social_community_can_act_on_member($community_id, $actor_id, $target_user_id)) {
            return new WP_Error('forbidden', 'You can only moderate members of a lower rank.');
        }
        $table = hw_social_v2_table('hw_community_memberships');
        if ($mode === 'timeout') {
            if ($duration_minutes < 10 || $duration_minutes > 10080) {
                return new WP_Error('invalid', 'Choose a timeout between 10 minutes and 7 days.');
            }
            if (($m['status'] ?? '') !== 'active') {
                return new WP_Error('invalid', 'Only active members can be timed out.');
            }
            $until = date('Y-m-d H:i:s', strtotime(current_time('mysql')) + ($duration_minutes * MINUTE_IN_SECONDS));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update(
                $table,
                ['muted_until' => $until],
                ['id' => (int) $m['id']],
                ['%s'],
                ['%d']
            );
            return true;
        }
        if ($mode === 'untimeout') {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query($wpdb->prepare(
                "UPDATE %i SET muted_until = NULL WHERE id = %d",
                $table,
                (int) $m['id']
            ));
            return true;
        }
        if ($mode === 'ban') {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query($wpdb->prepare(
                "UPDATE %i SET status = 'banned', role = 'member', caps = NULL, muted_until = NULL WHERE id = %d",
                $table,
                (int) $m['id']
            ));
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->delete($table, ['id' => (int) $m['id']], ['%d']);
        }
        hw_social_community_recount_members($community_id);
        return true;
    }
}
