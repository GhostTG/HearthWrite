<?php
/**
 * Social v2 permissions — community roles, capability resolution, hierarchy, and mutes.
 * Loaded by HearthWriteSocialCore.php. @see docs/social-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_social_community_cap_keys')) {
    /** @return array<int, string> */
    function hw_social_community_cap_keys() {
        return [
            'edit_settings',
            'manage_roles',
            'transfer_ownership',
            'invite',
            'moderate_posts',
            'kick_ban',
            'manage_prompts',
            'manage_events',
        ];
    }
}

if (!function_exists('hw_social_community_default_moderator_caps')) {
    /** @return array<string, bool> */
    function hw_social_community_default_moderator_caps() {
        return [
            'edit_settings' => false,
            'manage_roles' => false,
            'transfer_ownership' => false,
            'invite' => true,
            'moderate_posts' => true,
            'kick_ban' => false,
            'manage_prompts' => true,
            'manage_events' => true,
        ];
    }
}

if (!function_exists('hw_social_community_owner_caps')) {
    /** @return array<string, bool> */
    function hw_social_community_owner_caps() {
        $caps = [];
        foreach (hw_social_community_cap_keys() as $key) {
            $caps[$key] = true;
        }
        return $caps;
    }
}

if (!function_exists('hw_social_community_member_caps')) {
    /** @return array<string, bool> */
    function hw_social_community_member_caps() {
        $caps = [];
        foreach (hw_social_community_cap_keys() as $key) {
            $caps[$key] = false;
        }
        return $caps;
    }
}

if (!function_exists('hw_social_community_settings_array')) {
    /**
     * @return array<string, mixed>
     * @param array<mixed> $community_row
     */
    function hw_social_community_settings_array(array $community_row) {
        $settings = json_decode((string) ($community_row['settings'] ?? ''), true);
        return is_array($settings) ? $settings : [];
    }
}

if (!function_exists('hw_social_community_moderator_caps_resolved')) {
    /**
     * Community-level default caps for moderators (never includes transfer_ownership).
     *
     * @return array<string, bool>
     * @param array<mixed> $community_row
     */
    function hw_social_community_moderator_caps_resolved(array $community_row) {
        $defaults = hw_social_community_default_moderator_caps();
        $settings = hw_social_community_settings_array($community_row);
        $stored = !empty($settings['moderator_caps']) && is_array($settings['moderator_caps'])
            ? $settings['moderator_caps']
            : [];
        $out = [];
        foreach ($defaults as $key => $fallback) {
            if ($key === 'transfer_ownership') {
                $out[$key] = false;
                continue;
            }
            $out[$key] = array_key_exists($key, $stored) ? !empty($stored[$key]) : $fallback;
        }
        return $out;
    }
}

if (!function_exists('hw_social_membership_caps_decoded')) {
    /**
     * @return array<string, bool>|null
     * @param mixed $membership_row
     */
    function hw_social_membership_caps_decoded($membership_row) {
        if (!is_array($membership_row)) {
            return null;
        }
        $raw = $membership_row['caps'] ?? null;
        if ($raw === null || $raw === '') {
            return null;
        }
        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            return null;
        }
        $out = [];
        foreach (hw_social_community_cap_keys() as $key) {
            if (array_key_exists($key, $decoded)) {
                $out[$key] = !empty($decoded[$key]);
            }
        }
        return $out;
    }
}

if (!function_exists('hw_social_community_permissions_for_user')) {
    /**
     * @return array<string, bool>
     * @param mixed $community_id
     * @param mixed $user_id
     */
    function hw_social_community_permissions_for_user($community_id, $user_id) {
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        $empty = hw_social_community_member_caps();
        if ($community_id <= 0 || $user_id <= 0) {
            return $empty;
        }
        if (user_can($user_id, 'manage_options')) {
            return hw_social_community_owner_caps();
        }
        $community = hw_social_community_get($community_id);
        if (!$community) {
            return $empty;
        }
        $m = hw_social_membership_get($community_id, $user_id);
        if (!$m || ($m['status'] ?? '') !== 'active') {
            return $empty;
        }
        $role = (string) ($m['role'] ?? 'member');
        if ($role === 'owner' || (int) ($community['owner_id'] ?? 0) === $user_id) {
            return hw_social_community_owner_caps();
        }
        if ($role !== 'moderator') {
            return $empty;
        }
        $caps = hw_social_community_moderator_caps_resolved($community);
        $override = hw_social_membership_caps_decoded($m);
        if (is_array($override)) {
            foreach ($override as $key => $val) {
                if ($key === 'transfer_ownership') {
                    continue;
                }
                $caps[$key] = !empty($val);
            }
        }
        $caps['transfer_ownership'] = false;
        return $caps;
    }
}

if (!function_exists('hw_social_community_role_rank')) {
    /**
     * Higher number = higher authority. owner (3) > moderator (2) > member (1).
     * @param mixed $role
     * @return mixed
     */
    function hw_social_community_role_rank($role) {
        switch (sanitize_key((string) $role)) {
            case 'owner':
                return 3;
            case 'moderator':
                return 2;
            case 'member':
                return 1;
            default:
                return 0;
        }
    }
}

if (!function_exists('hw_social_community_effective_role')) {
    /**
     * Membership role for moderation hierarchy. Site admins act as owner-rank.
     *
     * @return string owner|moderator|member|''
     * @param mixed $community_id
     * @param mixed $user_id
     */
    function hw_social_community_effective_role($community_id, $user_id) {
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        if ($community_id <= 0 || $user_id <= 0) {
            return '';
        }
        if (user_can($user_id, 'manage_options')) {
            return 'owner';
        }
        $community = hw_social_community_get($community_id);
        if ($community && (int) ($community['owner_id'] ?? 0) === $user_id) {
            return 'owner';
        }
        $m = hw_social_membership_get($community_id, $user_id);
        if (!$m || ($m['status'] ?? '') !== 'active') {
            return '';
        }
        $role = sanitize_key((string) ($m['role'] ?? 'member'));
        return in_array($role, ['owner', 'moderator', 'member'], true) ? $role : 'member';
    }
}

if (!function_exists('hw_social_community_can_act_on_member')) {
    /**
     * True when actor outranks target (never self). Used for kick/ban and role edits.
     * @param mixed $actor_id
     * @param mixed $community_id
     * @param mixed $target_user_id
     * @return mixed
     */
    function hw_social_community_can_act_on_member($community_id, $actor_id, $target_user_id) {
        $actor_id = absint($actor_id);
        $target_user_id = absint($target_user_id);
        if ($actor_id <= 0 || $target_user_id <= 0 || $actor_id === $target_user_id) {
            return false;
        }
        $actor_rank = hw_social_community_role_rank(hw_social_community_effective_role($community_id, $actor_id));
        $target_rank = hw_social_community_role_rank(hw_social_community_effective_role($community_id, $target_user_id));
        return $actor_rank > $target_rank;
    }
}

if (!function_exists('hw_social_community_membership_muted_until')) {
    /**
     * Active mute end time as MySQL datetime, or null if not muted.
     *
     * @param array<string,mixed> $membership
     * @return string|null
     */
    function hw_social_community_membership_muted_until(array $membership) {
        $raw = trim((string) ($membership['muted_until'] ?? ''));
        if ($raw === '' || $raw === '0000-00-00 00:00:00') {
            return null;
        }
        $until_ts = strtotime($raw);
        $now_ts = strtotime(current_time('mysql'));
        if (!$until_ts || !$now_ts || $until_ts <= $now_ts) {
            return null;
        }
        return $raw;
    }
}

if (!function_exists('hw_social_community_is_muted')) {
    /**
     * @param mixed $community_id
     * @param mixed $user_id
     * @return mixed
     */
    function hw_social_community_is_muted($community_id, $user_id) {
        $m = hw_social_membership_get($community_id, $user_id);
        if (!$m || ($m['status'] ?? '') !== 'active') {
            return false;
        }
        return hw_social_community_membership_muted_until($m) !== null;
    }
}

if (!function_exists('hw_social_community_assert_can_speak')) {
    /**
     * Members may post/comment unless timed out.
     *
     * @return true|WP_Error
     * @param mixed $community_id
     * @param mixed $user_id
     */
    function hw_social_community_assert_can_speak($community_id, $user_id) {
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        if ($community_id <= 0 || $user_id <= 0) {
            return true;
        }
        $m = hw_social_membership_get($community_id, $user_id);
        if (!$m || ($m['status'] ?? '') !== 'active') {
            return new WP_Error('member', 'Join the community to post there.');
        }
        $until = hw_social_community_membership_muted_until($m);
        if ($until) {
            return new WP_Error(
                'muted',
                sprintf('You are timed out in this community until %s.', $until)
            );
        }
        return true;
    }
}

if (!function_exists('hw_social_community_user_can')) {
    /**
     * @param mixed $cap
     * @param mixed $community_id
     * @param mixed $user_id
     * @return mixed
     */
    function hw_social_community_user_can($community_id, $user_id, $cap) {
        $cap = sanitize_key((string) $cap);
        if ($cap === '' || !in_array($cap, hw_social_community_cap_keys(), true)) {
            return false;
        }
        $perms = hw_social_community_permissions_for_user($community_id, $user_id);
        return !empty($perms[$cap]);
    }
}
