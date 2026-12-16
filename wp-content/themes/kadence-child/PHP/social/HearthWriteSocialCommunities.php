<?php
/**
 * Social v2 communities — community queries, DTOs, uploads, memberships, story rooms.
 * Loaded by HearthWriteSocialCore.php. @see docs/social-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_social_community_recount_members')) {
    /**
     * @param mixed $community_id
     * @return void
     */
    function hw_social_community_recount_members($community_id) {
        global $wpdb;
        $community_id = absint($community_id);
        if ($community_id <= 0) {
            return;
        }
        $memberships = hw_social_v2_table('hw_community_memberships');
        $communities = hw_social_v2_table('hw_communities');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE community_id = %d AND status = 'active'",
            $memberships,
            $community_id
        ));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update($communities, ['member_count' => $count, 'updated_at' => current_time('mysql')], ['id' => $community_id], ['%d', '%s'], ['%d']);
    }
}

if (!function_exists('hw_social_community_get')) {
    /**
     * @return array<string,mixed>|null
     * @param mixed $id_or_slug
     */
    function hw_social_community_get($id_or_slug) {
        global $wpdb;
        $table = hw_social_v2_table('hw_communities');
        if (is_numeric($id_or_slug)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d LIMIT 1", $table, absint($id_or_slug)), ARRAY_A);
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE slug = %s LIMIT 1", $table, sanitize_title((string) $id_or_slug)), ARRAY_A);
        }
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('hw_social_community_seed_assets')) {
    /**
     * Seed Recraft art is retired for discovery cards — empty cover/icon lets the
     * React island paint a stable wide-gamut color theme from community id/slug.
     * Owner attachment IDs still win in hw_social_community_dto().
     *
     * @return array{cover?:string,icon?:string}
     * @param mixed $slug
     */
    function hw_social_community_seed_assets($slug) {
        unset($slug);
        return [];
    }
}

if (!function_exists('hw_social_community_upload_image')) {
    /**
     * @param string $file_key $_FILES key (`cover` or `icon`)
     * @return int|WP_Error Attachment ID, or 0 when no file was sent.
     */
    function hw_social_community_upload_image($file_key) {
        if (function_exists('hw_social_ajax_require_login')) {
            hw_social_ajax_require_login();
        }
        $file_key = sanitize_key((string) $file_key);
        if ($file_key === '' || empty($_FILES[$file_key]) || empty($_FILES[$file_key]['name'])) {
            return 0;
        }
        $err = isset($_FILES[$file_key]['error']) ? absint($_FILES[$file_key]['error']) : UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_NO_FILE) {
            return 0;
        }
        if ($err !== UPLOAD_ERR_OK) {
            return new WP_Error('upload', 'Could not upload that image.');
        }
        $type = isset($_FILES[$file_key]['type']) ? sanitize_text_field(wp_unslash((string) $_FILES[$file_key]['type'])) : '';
        $filename = isset($_FILES[$file_key]['name']) ? sanitize_file_name(wp_unslash((string) $_FILES[$file_key]['name'])) : '';
        $checked = wp_check_filetype($filename);
        $allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (!in_array($type, $allowed, true) && !in_array((string) ($checked['type'] ?? ''), $allowed, true)) {
            return new WP_Error('upload', 'Use a JPG, PNG, WebP, or GIF.');
        }
        $size = isset($_FILES[$file_key]['size']) ? absint($_FILES[$file_key]['size']) : 0;
        if ($size > 4 * 1024 * 1024) {
            return new WP_Error('upload', 'Image must be 4MB or smaller.');
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $id = media_handle_upload($file_key, 0);
        if (is_wp_error($id)) {
            return $id;
        }
        return (int) $id;
    }
}

if (!function_exists('hw_social_communities_last_active_map')) {
    /**
     * Latest visible post time per community (one query).
     *
     * @param int[] $ids
     * @return array<int,string>
     */
    function hw_social_communities_last_active_map(array $ids) {
        global $wpdb;
        $clean = [];
        foreach ($ids as $id) {
            $id = absint($id);
            if ($id > 0) {
                $clean[$id] = $id;
            }
        }
        if (!$clean) {
            return [];
        }
        $posts = hw_social_v2_table('hw_social_posts');
        $ids = array_values($clean);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT community_id, MAX(created_at) AS last_active_at FROM %i WHERE community_id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ") AND status = 'visible' GROUP BY community_id",
            array_merge([$posts], $ids)
        ), ARRAY_A);
        $map = [];
        foreach ((array) $rows as $row) {
            $map[(int) $row['community_id']] = (string) $row['last_active_at'];
        }
        return $map;
    }
}

if (!function_exists('hw_social_community_dto')) {
    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     * @param mixed $viewer_id
     */
    function hw_social_community_dto(array $row, $viewer_id = 0) {
        $id = (int) ($row['id'] ?? 0);
        $settings = json_decode((string) ($row['settings'] ?? ''), true);
        if (!is_array($settings)) {
            $settings = [];
        }
        $cover = '';
        $icon = '';
        $cover_id = absint($row['cover_id'] ?? 0);
        $icon_id = absint($row['icon_id'] ?? 0);
        if ($cover_id > 0) {
            $cover = (string) wp_get_attachment_image_url($cover_id, 'large');
        }
        // Owner-specified icon wins; otherwise derive a small crop from the cover.
        if ($icon_id > 0) {
            $icon = (string) wp_get_attachment_image_url($icon_id, 'thumbnail');
        } elseif ($cover_id > 0) {
            $icon = (string) (wp_get_attachment_image_url($cover_id, 'thumbnail') ?: wp_get_attachment_image_url($cover_id, 'medium'));
        }
        if ($cover === '') {
            $seed = hw_social_community_seed_assets((string) ($row['slug'] ?? ''));
            if (!empty($seed['cover'])) {
                $cover = $seed['cover'];
            }
            // Seeded communities may ship a dedicated icon; user-created rooms without
            // an owner icon keep using the cover as the sidebar badge.
            if ($icon === '' && $icon_id <= 0 && !empty($seed['icon']) && !empty($settings['seeded'])) {
                $icon = $seed['icon'];
            }
        }
        if ($icon === '' && $cover !== '') {
            $icon = $cover;
        }
        if ($icon === '') {
            $seed = hw_social_community_seed_assets((string) ($row['slug'] ?? ''));
            if (!empty($seed['icon'])) {
                $icon = $seed['icon'];
            }
        }
        $rules = [];
        if (!empty($settings['rules']) && is_array($settings['rules'])) {
            foreach ($settings['rules'] as $rule) {
                $rule = trim((string) $rule);
                if ($rule !== '') {
                    $rules[] = $rule;
                }
            }
        }
        if (!$rules) {
            $rules = [
                'Be kind and constructive.',
                'No spoilers without a clear warning.',
                'Critique the work, not the writer.',
            ];
        }
        // Real membership tally only - never invent demo K-counts for seeded rooms.
        $member_count = (int) ($row['member_count'] ?? 0);
        $joined = false;
        $role = '';
        $muted_until = null;
        $viewer_id = absint($viewer_id);
        if ($viewer_id > 0 && $id > 0) {
            $m = hw_social_membership_get($id, $viewer_id);
            if ($m && ($m['status'] ?? '') === 'active') {
                $joined = true;
                $role = (string) ($m['role'] ?? 'member');
                if (function_exists('hw_social_community_membership_muted_until')) {
                    $muted_until = hw_social_community_membership_muted_until($m);
                }
            }
        }
        return [
            'id' => $id,
            'slug' => (string) ($row['slug'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'category_key' => (string) ($row['category_key'] ?? ''),
            'cover' => $cover,
            'icon' => $icon,
            'rules' => $rules,
            'member_count' => $member_count,
            'featured' => !empty($settings['featured']),
            'joined' => $joined,
            'role' => $role,
            'muted_until' => $muted_until,
            'url' => home_url('/communities/?hw_community=' . rawurlencode((string) ($row['slug'] ?? ''))),
            'last_active_at' => (string) ($row['last_active_at'] ?? ''),
        ];
    }
}

if (!function_exists('hw_social_membership_get')) {
    /**
     * @return array<string,mixed>|null
     * @param mixed $community_id
     * @param mixed $user_id
     */
    function hw_social_membership_get($community_id, $user_id) {
        global $wpdb;
        $table = hw_social_v2_table('hw_community_memberships');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE community_id = %d AND user_id = %d LIMIT 1",
                $table,
                absint($community_id),
                absint($user_id)
            ),
            ARRAY_A
        );
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('hw_social_community_join')) {
    /**
     * @param mixed $community_id
     * @param mixed $user_id
     * @return mixed
     */
    function hw_social_community_join($community_id, $user_id) {
        global $wpdb;
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        if ($community_id <= 0 || $user_id <= 0) {
            return new WP_Error('invalid', 'Invalid community or user.');
        }
        $c = hw_social_community_get($community_id);
        if (!$c || ($c['status'] ?? '') !== 'active') {
            return new WP_Error('missing', 'Community not found.');
        }
        if (function_exists('hw_user_block_either_way') && function_exists('hw_social_user_exists')) {
            // no-op: blocks are person-to-person
        }
        $table = hw_social_v2_table('hw_community_memberships');
        $existing = hw_social_membership_get($community_id, $user_id);
        if ($existing && ($existing['status'] ?? '') === 'banned') {
            return new WP_Error('banned', 'You cannot join this community.');
        }
        $now = current_time('mysql');
        if ($existing) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update(
                $table,
                ['status' => 'active', 'joined_at' => $now],
                ['id' => (int) $existing['id']],
                ['%s', '%s'],
                ['%d']
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->insert(
                $table,
                [
                    'community_id' => $community_id,
                    'user_id' => $user_id,
                    'role' => 'member',
                    'status' => 'active',
                    'joined_at' => $now,
                ],
                ['%d', '%d', '%s', '%s', '%s']
            );
        }
        hw_social_community_recount_members($community_id);
        return true;
    }
}

if (!function_exists('hw_social_community_leave')) {
    /**
     * @param mixed $community_id
     * @param mixed $user_id
     * @return mixed
     */
    function hw_social_community_leave($community_id, $user_id) {
        global $wpdb;
        $community_id = absint($community_id);
        $user_id = absint($user_id);
        $m = hw_social_membership_get($community_id, $user_id);
        if (!$m) {
            return true;
        }
        if (($m['role'] ?? '') === 'owner') {
            return new WP_Error('owner', 'Owners cannot leave without transferring ownership.');
        }
        $table = hw_social_v2_table('hw_community_memberships');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->delete($table, ['id' => (int) $m['id']], ['%d']);
        hw_social_community_recount_members($community_id);
        return true;
    }
}

if (!function_exists('hw_social_community_create')) {
    /**
     * @param array{name:string,description?:string,category_key?:string,rules?:array<int,string>,cover_id?:int,icon_id?:int,story_id?:int} $args
     * @return int|WP_Error
     * @param mixed $user_id
     */
    function hw_social_community_create($user_id, array $args) {
        global $wpdb;
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return new WP_Error('auth', 'Login required.');
        }
        $name = sanitize_text_field((string) ($args['name'] ?? ''));
        if ($name === '' || mb_strlen($name) < 3) {
            return new WP_Error('name', 'Name must be at least 3 characters.');
        }
        $slug = sanitize_title($name);
        if ($slug === '') {
            $slug = 'community-' . $user_id . '-' . time();
        }
        $base = $slug;
        $i = 1;
        while (hw_social_community_get($slug)) {
            $slug = $base . '-' . $i;
            $i++;
        }
        $rules = [];
        if (!empty($args['rules']) && is_array($args['rules'])) {
            foreach ($args['rules'] as $rule) {
                $rule = sanitize_text_field((string) $rule);
                if ($rule !== '') {
                    $rules[] = $rule;
                }
                if (count($rules) >= 12) {
                    break;
                }
            }
        }
        if (!$rules) {
            $rules = [
                'Be kind and constructive.',
                'No spoilers without a clear warning.',
                'Critique the work, not the writer.',
            ];
        }
        $now = current_time('mysql');
        $table = hw_social_v2_table('hw_communities');
        $story_id = absint($args['story_id'] ?? 0);
        $settings = [
            'featured' => false,
            'seeded' => false,
            'rules' => $rules,
            'moderator_caps' => hw_social_community_default_moderator_caps(),
        ];
        if ($story_id > 0) {
            $settings['story_id'] = $story_id;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $ok = $wpdb->insert(
            $table,
            [
                'slug' => $slug,
                'name' => $name,
                'description' => sanitize_textarea_field((string) ($args['description'] ?? '')),
                'cover_id' => absint($args['cover_id'] ?? 0),
                'icon_id' => absint($args['icon_id'] ?? 0),
                'category_key' => sanitize_key((string) ($args['category_key'] ?? 'writing')) ?: 'writing',
                'owner_id' => $user_id,
                'status' => 'active',
                'member_count' => 0,
                'settings' => wp_json_encode($settings),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%d', '%s', '%s', '%s']
        );
        if (!$ok) {
            return new WP_Error('db', 'Could not create community.');
        }
        $cid = (int) $wpdb->insert_id;
        $memberships = hw_social_v2_table('hw_community_memberships');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert(
            $memberships,
            [
                'community_id' => $cid,
                'user_id' => $user_id,
                'role' => 'owner',
                'status' => 'active',
                'joined_at' => $now,
            ],
            ['%d', '%d', '%s', '%s', '%s']
        );
        hw_social_community_recount_members($cid);
        if ($story_id > 0) {
            update_post_meta($story_id, 'hw_social_community_id', $cid);
        }
        return $cid;
    }
}

if (!function_exists('hw_social_story_community_id')) {
    /**
     * Linked first-class community for a story (post meta), if still active.
     * @param mixed $story_id
     * @return mixed
     */
    function hw_social_story_community_id($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return 0;
        }
        $cid = absint(get_post_meta($story_id, 'hw_social_community_id', true));
        if ($cid <= 0 || !function_exists('hw_social_community_get')) {
            return 0;
        }
        $row = hw_social_community_get($cid);
        if (!$row || ($row['status'] ?? '') !== 'active') {
            return 0;
        }
        return $cid;
    }
}

if (!function_exists('hw_social_ensure_story_community')) {
    /**
     * Find or create the React Communities room for a story.
     *
     * @return array{ok:bool,community_id?:int,url?:string,slug?:string,message?:string}
     * @param mixed $story_id
     * @param mixed $user_id
     */
    function hw_social_ensure_story_community($story_id, $user_id = 0) {
        $story_id = absint($story_id);
        $user_id = $user_id > 0 ? absint($user_id) : get_current_user_id();
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            return ['ok' => false, 'message' => __('Invalid story.', 'default')];
        }
        if ($user_id <= 0) {
            return ['ok' => false, 'message' => __('Sign in required.', 'default')];
        }
        if ((int) get_post_field('post_author', $story_id) !== $user_id && !user_can($user_id, 'edit_post', $story_id)) {
            return ['ok' => false, 'message' => __('You cannot manage this story’s community.', 'default')];
        }
        if (function_exists('kchw_hw_load_social_v2')) {
            kchw_hw_load_social_v2();
        }
        if (!function_exists('hw_social_community_create')) {
            return ['ok' => false, 'message' => __('Communities are unavailable.', 'default')];
        }

        $cid = hw_social_story_community_id($story_id);
        if ($cid <= 0) {
            $title = get_the_title($story_id);
            if ($title === '') {
                $title = __('Story community', 'default');
            }
            $created = hw_social_community_create($user_id, [
                'name' => $title,
                'description' => sprintf(
                    /* translators: %s: story title */
                    __('Reader room for “%s”.', 'default'),
                    $title
                ),
                'category_key' => 'writing',
                'story_id' => $story_id,
            ]);
            if (is_wp_error($created)) {
                return ['ok' => false, 'message' => $created->get_error_message()];
            }
            $cid = (int) $created;
        }

        $row = hw_social_community_get($cid);
        if (!$row) {
            return ['ok' => false, 'message' => __('Community not found.', 'default')];
        }
        $dto = hw_social_community_dto($row, $user_id);
        return [
            'ok' => true,
            'community_id' => $cid,
            'slug' => (string) ($dto['slug'] ?? ''),
            'url' => (string) ($dto['url'] ?? home_url('/communities/')),
        ];
    }
}
