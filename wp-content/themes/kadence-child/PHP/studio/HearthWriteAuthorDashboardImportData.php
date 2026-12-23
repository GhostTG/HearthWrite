<?php
/**
 * Manuscript import pipeline for the Create Story wizard.
 *
 * Split out of HearthWriteAuthorDashboardCreateStoryData.php: the wizard and the
 * importer share a page but no functions. Owns upload, paste and URL parsing,
 * chunked fetch, the commit path, duplicate detection, rights attestation and
 * platform verification, and the publish gate that depends on them.
 *
 * All twelve hw_import_* AJAX actions are declared in hw_ajax_action_registry();
 * drift FAILs if one stops being registered.
 *
 * @see docs/module-split-plan-phase2.md
 * @see docs/author-dashboard.md
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteAuthorDashboardImportValidation.php';

/* ═══════════════════════════════════════════════════════════════════
   Story Import — AJAX Handlers
   ═══════════════════════════════════════════════════════════════════ */

if (!function_exists('hw_import_ensure_parsers')) {
    function hw_import_ensure_parsers() {
        $parsers = function_exists('kchw_hw_resolve_php_path')
            ? kchw_hw_resolve_php_path('HearthWriteImportParsers.php')
            : __DIR__ . '/HearthWriteImportParsers.php';
        if (is_readable($parsers)) {
            require_once $parsers;
        }
        $url = function_exists('kchw_hw_resolve_php_path')
            ? kchw_hw_resolve_php_path('HearthWriteImportUrl.php')
            : __DIR__ . '/HearthWriteImportUrl.php';
        if (is_readable($url)) {
            require_once $url;
        }
    }
}

if (!function_exists('hw_import_temp_dir')) {
    function hw_import_temp_dir($user_id) {
        $upload_dir = wp_upload_dir();
        $dir = trailingslashit($upload_dir['basedir']) . 'hw-imports/' . absint($user_id);
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
            @file_put_contents($dir . '/.htaccess', "Deny from all\n");
            @file_put_contents($dir . '/index.php', "<?php // silence\n");
        }
        return $dir;
    }
}

if (!function_exists('hw_import_check_auth')) {
    function hw_import_check_auth() {
        check_ajax_referer('hw_create_story', 'nonce');
        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => __('You must be signed in as a creator.', 'default')], 403);
        }
        $uid = get_current_user_id();
        if (function_exists('hw_account_email_is_verified') && !hw_account_email_is_verified($uid)) {
            wp_send_json_error([
                'code' => 'email_unverified',
                'message' => function_exists('hw_account_email_verification_required_message')
                    ? hw_account_email_verification_required_message()
                    : __('Confirm your email before importing stories.', 'default'),
            ], 403);
        }
    }
}

/* ─── Upload + Parse ──────────────────────────────────────────────── */

if (!function_exists('hw_import_merge_batch_files')) {
    /**
     * Parse and merge multiple uploaded chapter files (naturally sorted by filename)
     * into one normalized HearthWrite import structure.
     *
     * @param list<array{path:string,name:string}> $items
     * @return array<string,mixed>
     */
    function hw_import_merge_batch_files(array $items) {
        usort($items, static function ($a, $b) {
            return strnatcasecmp((string) $a['name'], (string) $b['name']);
        });
        $merged = hw_import_empty_result('batch');
        $order = 0;
        $total_wc = 0;
        foreach ($items as $item) {
            $parsed = hw_import_parse_file($item['path'], $item['name']);
            if (empty($parsed['ok']) || empty($parsed['chapters'])) {
                $merged['warnings'][] = sprintf(
                    __('Skipped "%s": could not extract chapter text.', 'default'),
                    sanitize_file_name($item['name'])
                );
                continue;
            }
            if ($merged['title'] === '' && !empty($parsed['title'])) {
                $merged['title'] = (string) $parsed['title'];
            }
            if ($merged['author'] === '' && !empty($parsed['author'])) {
                $merged['author'] = (string) $parsed['author'];
            }
            if ($merged['description'] === '' && !empty($parsed['description'])) {
                $merged['description'] = (string) $parsed['description'];
            }
            if (empty($merged['cover']) && !empty($parsed['cover'])) {
                $merged['cover'] = $parsed['cover'];
            }
            $stem = trim(preg_replace('/[_-]+/', ' ', pathinfo($item['name'], PATHINFO_FILENAME)));
            foreach ($parsed['chapters'] as $ch) {
                $order++;
                $ch_title = trim((string) ($ch['title'] ?? ''));
                if ($ch_title === '' || (count($parsed['chapters']) === 1 && preg_match('/^Chapter\s+1$/i', $ch_title) && $stem !== '')) {
                    $ch_title = $stem !== '' ? $stem : sprintf(__('Chapter %d', 'default'), $order);
                }
                $ch['title'] = sanitize_text_field($ch_title);
                $ch['order'] = $order;
                $merged['chapters'][] = $ch;
                $total_wc += (int) ($ch['word_count'] ?? 0);
            }
        }
        $merged['word_count'] = $total_wc;
        $merged['ok'] = !empty($merged['chapters']);
        if (!$merged['ok'] && empty($merged['warnings'])) {
            $merged['warnings'][] = __('Could not extract any chapters from the uploaded files.', 'default');
        }
        return $merged;
    }
}

if (!function_exists('hw_import_ajax_upload_file')) {
    function hw_import_ajax_upload_file() {
        hw_import_check_auth();
        hw_import_ensure_parsers();

        $allowed = ['txt', 'md', 'docx', 'epub', 'odt', 'rtf', 'html', 'htm'];
        $max = defined('HW_IMPORT_MAX_FILE_BYTES') ? HW_IMPORT_MAX_FILE_BYTES : (20 * 1024 * 1024);
        $user_id = get_current_user_id();
        $temp_dir = hw_import_temp_dir($user_id);

        // Normalize single (`import_file`) or multi-file batch (`import_files[]`).
        $incoming = [];
        if (!empty($_FILES['import_files']) && isset($_FILES['import_files']['name']) && is_array($_FILES['import_files']['name'])) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $batch = $_FILES['import_files'];
            $count = min(100, count($batch['name']));
            for ($i = 0; $i < $count; $i++) {
                if (!empty($batch['tmp_name'][$i])) {
                    $incoming[] = [
                        'name'     => (string) $batch['name'][$i],
                        'tmp_name' => (string) $batch['tmp_name'][$i],
                        'size'     => (int) ($batch['size'][$i] ?? 0),
                    ];
                }
            }
        } elseif (!empty($_FILES['import_file']) && !empty($_FILES['import_file']['tmp_name'])) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $f = $_FILES['import_file'];
            $incoming[] = [
                'name'     => (string) ($f['name'] ?? ''),
                'tmp_name' => (string) ($f['tmp_name'] ?? ''),
                'size'     => (int) ($f['size'] ?? 0),
            ];
        }

        if (empty($incoming)) {
            wp_send_json_error(['message' => __('No file was uploaded.', 'default')]);
        }

        $saved = [];
        $hash_ctx = hash_init('sha256');
        foreach ($incoming as $file) {
            if ($file['size'] > $max) {
                foreach ($saved as $s) {
                    @unlink($s['path']);
                }
                wp_send_json_error(['message' => sprintf(
                    __('File "%s" is too large. Maximum size is %sMB.', 'default'),
                    sanitize_file_name($file['name']),
                    round($max / (1024 * 1024))
                )]);
            }
            $original_name = sanitize_file_name($file['name']);
            $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowed, true)) {
                foreach ($saved as $s) {
                    @unlink($s['path']);
                }
                wp_send_json_error(['message' => sprintf(
                    __('Unsupported file type: .%s. Supported: %s', 'default'),
                    esc_html($ext),
                    implode(', ', $allowed)
                )]);
            }
            $dest = $temp_dir . '/' . wp_unique_filename($temp_dir, $original_name);
            if (!move_uploaded_file($file['tmp_name'], $dest)) {
                foreach ($saved as $s) {
                    @unlink($s['path']);
                }
                wp_send_json_error(['message' => __('Could not save the uploaded file.', 'default')]);
            }
            hash_update($hash_ctx, hash_file('sha256', $dest));
            $saved[] = ['path' => $dest, 'name' => $original_name];
        }

        $file_hash = count($saved) === 1 ? hash_file('sha256', $saved[0]['path']) : hash_final($hash_ctx);
        $duplicate = hw_import_find_duplicate($user_id, $file_hash);

        $parsed = count($saved) === 1
            ? hw_import_parse_file($saved[0]['path'], $saved[0]['name'])
            : hw_import_merge_batch_files($saved);

        if (!$parsed['ok']) {
            foreach ($saved as $s) {
                @unlink($s['path']);
            }
            wp_send_json_error([
                'message' => !empty($parsed['warnings']) ? $parsed['warnings'][0] : __('Could not parse the file.', 'default'),
                'warnings' => $parsed['warnings'],
            ]);
        }

        $token = wp_generate_password(32, false);
        set_transient('hw_import_' . $token, [
            'user_id'       => $user_id,
            'file_path'     => $saved[0]['path'],
            'file_paths'    => array_column($saved, 'path'),
            'file_hash'     => $file_hash,
            'original_name' => count($saved) === 1 ? $saved[0]['name'] : sprintf('%d files', count($saved)),
            'source_type'   => $parsed['source_type'],
            'parsed'        => $parsed,
        ], 2 * HOUR_IN_SECONDS);

        wp_send_json_success([
            'token'          => $token,
            'import_status'  => !empty($parsed['warnings']) ? 'needs_review' : 'completed',
            'title'          => $parsed['title'],
            'author'         => $parsed['author'],
            'description'    => $parsed['description'],
            'cover'          => !empty($parsed['cover']) ? $parsed['cover'] : null,
            'chapter_count'  => count($parsed['chapters']),
            'word_count'     => $parsed['word_count'],
            'warnings'       => $parsed['warnings'],
            'chapters'       => array_map(function ($ch) {
                return [
                    'title'         => $ch['title'],
                    'order'         => $ch['order'],
                    'word_count'    => $ch['word_count'],
                    'needs_review'  => $ch['needs_review'],
                    'review_reason' => $ch['review_reason'],
                    'preview'       => mb_substr(wp_strip_all_tags($ch['content']), 0, 200),
                ];
            }, $parsed['chapters']),
            'duplicate'      => $duplicate,
            'source_type'    => $parsed['source_type'],
        ]);
    }
}

/* ─── Parse Pasted Text ───────────────────────────────────────────── */

if (!function_exists('hw_import_ajax_parse_paste')) {
    function hw_import_ajax_parse_paste() {
        hw_import_check_auth();
        hw_import_ensure_parsers();

        $text = isset($_POST['text']) ? sanitize_textarea_field((string) wp_unslash($_POST['text'])) : '';
        if (mb_strlen($text) < 30) {
            wp_send_json_error(['message' => __('Please paste more text so chapters can be detected.', 'default')]);
        }

        $parsed = hw_import_parse_text($text);
        if (!$parsed['ok']) {
            wp_send_json_error([
                'message' => !empty($parsed['warnings']) ? $parsed['warnings'][0] : __('Could not parse the text.', 'default'),
                'warnings' => $parsed['warnings'],
            ]);
        }

        $user_id = get_current_user_id();
        $token = wp_generate_password(32, false);
        set_transient('hw_import_' . $token, [
            'user_id'       => $user_id,
            'file_path'     => '',
            'file_hash'     => hash('sha256', $text),
            'original_name' => '',
            'source_type'   => 'paste',
            'parsed'        => $parsed,
        ], 2 * HOUR_IN_SECONDS);

        wp_send_json_success([
            'token'          => $token,
            'import_status'  => !empty($parsed['warnings']) ? 'needs_review' : 'completed',
            'title'          => $parsed['title'],
            'author'         => $parsed['author'],
            'description'    => $parsed['description'],
            'chapter_count'  => count($parsed['chapters']),
            'word_count'     => $parsed['word_count'],
            'warnings'       => $parsed['warnings'],
            'chapters'       => array_map(function ($ch) {
                return [
                    'title'         => $ch['title'],
                    'order'         => $ch['order'],
                    'word_count'    => $ch['word_count'],
                    'needs_review'  => $ch['needs_review'],
                    'review_reason' => $ch['review_reason'],
                    'preview'       => mb_substr(wp_strip_all_tags($ch['content']), 0, 200),
                ];
            }, $parsed['chapters']),
            'duplicate'      => null,
            'source_type'    => 'paste',
        ]);
    }
}

if (!function_exists('hw_import_ajax_chapter_preview_map')) {
    /**
     * @param list<array<string,mixed>> $chapters
     * @return list<array<string,mixed>>
     */
    function hw_import_ajax_chapter_preview_map(array $chapters) {
        return array_map(static function ($ch) {
            $preview = (string) ($ch['preview'] ?? '');
            if ($preview === '') {
                $preview = mb_substr(wp_strip_all_tags((string) ($ch['content'] ?? '')), 0, 200);
            }
            return [
                'title'         => (string) ($ch['title'] ?? ''),
                'order'         => (int) ($ch['order'] ?? 0),
                'word_count'    => (int) ($ch['word_count'] ?? 0),
                'needs_review'  => !empty($ch['needs_review']),
                'review_reason' => (string) ($ch['review_reason'] ?? ''),
                'preview'       => $preview,
                'body_fetched'  => !empty($ch['body_fetched']) || (int) ($ch['word_count'] ?? 0) > 0,
                'source_url'    => (string) ($ch['source_url'] ?? ''),
            ];
        }, $chapters);
    }
}

if (!function_exists('hw_import_ajax_parse_url')) {
    function hw_import_ajax_parse_url() {
        hw_import_check_auth();
        hw_import_ensure_parsers();
        if (function_exists('hw_rate_limit_fail_json')) {
            hw_rate_limit_fail_json('hw_import_parse_url', 6, HOUR_IN_SECONDS);
        }
        if (!function_exists('hw_import_parse_url')) {
            wp_send_json_error(['message' => __('URL import is unavailable.', 'default')]);
        }

        $url = isset($_POST['url']) ? esc_url_raw(wp_unslash((string) $_POST['url'])) : '';
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            wp_send_json_error(['message' => __('Enter a valid story URL.', 'default')]);
        }

        $platform = function_exists('hw_import_detect_platform') ? hw_import_detect_platform($url) : 'generic';
        if ($platform === 'unsupported') {
            wp_send_json_error(['message' => __('That URL is not supported for import.', 'default')]);
        }

        $parsed = hw_import_parse_url($url, ['fill_bodies' => false]);
        if (empty($parsed['chapters']) || !is_array($parsed['chapters'])) {
            wp_send_json_error([
                'message' => !empty($parsed['warnings'][0])
                    ? (string) $parsed['warnings'][0]
                    : __('Could not detect chapters from that URL.', 'default'),
                'warnings' => $parsed['warnings'] ?? [],
            ]);
        }

        $user_id = get_current_user_id();
        $file_hash = function_exists('hw_import_url_source_hash')
            ? hw_import_url_source_hash($url, (string) ($parsed['adapter_version'] ?? ''))
            : hash('sha256', $url);
        $duplicate = function_exists('hw_import_find_duplicate')
            ? hw_import_find_duplicate($user_id, $file_hash)
            : null;
        if (!$duplicate && function_exists('hw_import_find_duplicate_cross_user')) {
            $cross = hw_import_find_duplicate_cross_user($file_hash, $user_id);
            if (is_array($cross)) {
                $duplicate = $cross;
            }
        }

        $token = wp_generate_password(32, false);
        set_transient('hw_import_' . $token, [
            'user_id'       => $user_id,
            'file_path'     => '',
            'file_hash'     => $file_hash,
            'original_name' => '',
            'source_type'   => (string) ($parsed['source_type'] ?? 'url'),
            'source_url'    => (string) ($parsed['source_url'] ?? $url),
            'platform'      => (string) ($parsed['platform'] ?? $platform),
            'quality_tier'  => (string) ($parsed['quality_tier'] ?? ''),
            'parsed'        => $parsed,
        ], 2 * HOUR_IN_SECONDS);

        $pending = (int) ($parsed['bodies_pending'] ?? 0);
        wp_send_json_success([
            'token'           => $token,
            'import_status'   => ($pending > 0 || !empty($parsed['warnings'])) ? 'needs_review' : 'completed',
            'title'           => $parsed['title'] ?? '',
            'author'          => $parsed['author'] ?? '',
            'description'     => $parsed['description'] ?? '',
            'chapter_count'   => count($parsed['chapters']),
            'word_count'      => (int) ($parsed['word_count'] ?? 0),
            'warnings'        => $parsed['warnings'] ?? [],
            'chapters'        => hw_import_ajax_chapter_preview_map($parsed['chapters']),
            'duplicate'       => $duplicate,
            'source_type'     => (string) ($parsed['source_type'] ?? 'url'),
            'platform'        => (string) ($parsed['platform'] ?? $platform),
            'quality_tier'    => (string) ($parsed['quality_tier'] ?? ''),
            'source_url'      => (string) ($parsed['source_url'] ?? $url),
            'bodies_pending'  => $pending,
            'bodies_total'    => count($parsed['chapters']),
            'chunk_size'      => function_exists('hw_import_url_chunk_size') ? hw_import_url_chunk_size() : 15,
        ]);
    }
}

if (!function_exists('hw_import_ajax_fetch_url_chunk')) {
    function hw_import_ajax_fetch_url_chunk() {
        hw_import_check_auth();
        hw_import_ensure_parsers();
        if (function_exists('hw_rate_limit_fail_json')) {
            hw_rate_limit_fail_json('hw_import_url_chunk', 60, 60);
        }
        if (!function_exists('hw_import_url_fill_bodies')) {
            wp_send_json_error(['message' => __('URL import is unavailable.', 'default')]);
        }

        $token = isset($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : '';
        [$session, $error] = hw_import_get_session($token);
        if ($error || !is_array($session)) {
            wp_send_json_error(['message' => is_string($error) ? $error : __('Import session expired.', 'default')]);
        }

        $parsed = isset($session['parsed']) && is_array($session['parsed']) ? $session['parsed'] : [];
        $chunk = isset($_POST['chunk_size']) ? absint($_POST['chunk_size']) : 0;
        if ($chunk <= 0 && function_exists('hw_import_url_chunk_size')) {
            $chunk = hw_import_url_chunk_size();
        }
        $parsed = hw_import_url_fill_bodies($parsed, $chunk);
        if (function_exists('hw_import_url_persist_bodies')) {
            $parsed = hw_import_url_persist_bodies($parsed, (int) ($session['user_id'] ?? get_current_user_id()), $token);
        }
        $strict = (($parsed['quality_tier'] ?? '') === 'best_effort') ? 'best_effort' : 'certified';
        if (function_exists('hw_import_validate_result')) {
            $v = hw_import_validate_result($parsed, $strict);
            $parsed = $v['parsed'];
            $parsed['ok'] = !empty($v['ok']) || ((int) ($parsed['bodies_pending'] ?? 0) > 0 && !empty($parsed['chapters']));
        }
        $session['parsed'] = $parsed;
        if (function_exists('hw_import_save_session')) {
            hw_import_save_session($token, $session);
        } else {
            set_transient('hw_import_' . $token, $session, 2 * HOUR_IN_SECONDS);
        }

        $pending = (int) ($parsed['bodies_pending'] ?? 0);
        $total = count($parsed['chapters'] ?? []);
        wp_send_json_success([
            'token'          => $token,
            'bodies_pending' => $pending,
            'bodies_total'   => $total,
            'bodies_done'    => max(0, $total - $pending),
            'word_count'     => (int) ($parsed['word_count'] ?? 0),
            'warnings'       => $parsed['warnings'] ?? [],
            'chapters'       => hw_import_ajax_chapter_preview_map($parsed['chapters'] ?? []),
            'complete'       => $pending <= 0,
        ]);
    }
}

/* ─── Commit to Draft ─────────────────────────────────────────────── */

if (!function_exists('hw_import_ajax_commit_draft')) {
    function hw_import_ajax_commit_draft() {
        hw_import_check_auth();
        hw_import_ensure_parsers();

        $token = isset($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : '';
        if ($token === '') {
            wp_send_json_error(['message' => __('Import session expired. Please try again.', 'default')]);
        }

        $import_data = get_transient('hw_import_' . $token);
        if (!$import_data || !is_array($import_data)) {
            wp_send_json_error(['message' => __('Import session expired or not found. Please upload your file again.', 'default')]);
        }

        $user_id = get_current_user_id();
        if ((int) ($import_data['user_id'] ?? 0) !== $user_id) {
            wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
        }

        $parsed = $import_data['parsed'];
        if (function_exists('hw_import_url_hydrate_bodies') && is_array($parsed)) {
            $parsed = hw_import_url_hydrate_bodies($parsed);
            $import_data['parsed'] = $parsed;
        }
        $attestation = (array) ($import_data['attestation'] ?? []);
        if (empty($attestation['accepted'])) {
            wp_send_json_error([
                'code' => 'ownership_required',
                'message' => __('You must complete the rights attestation before creating a draft.', 'default'),
            ], 400);
        }

        $draft_details = hw_import_validate_draft_details($parsed);
        $title = $draft_details['title'];
        $description = $draft_details['description'];
        $primary_genre = $draft_details['primary_genre'];
        $subtitle = $draft_details['subtitle'];
        $content_rating = $draft_details['content_rating'];

        $ownership = !empty($_POST['ownership_confirmed']);
        if (!$ownership) {
            wp_send_json_error(['message' => __('You must confirm ownership before creating a draft.', 'default')]);
        }

        $chapter_edits = [];
        $posted_chapters = (isset($_POST['chapters']) && is_array($_POST['chapters']))
            ? wp_unslash($_POST['chapters']) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- title and include are sanitized per item below.
            : [];
        if (is_array($posted_chapters)) {
            foreach ($posted_chapters as $idx => $ch_edit) {
                if (!is_array($ch_edit)) {
                    continue;
                }
                $chapter_edits[(int) $idx] = [
                    'title'   => isset($ch_edit['title']) ? sanitize_text_field((string) $ch_edit['title']) : null,
                    'include' => !isset($ch_edit['include']) || !empty($ch_edit['include']),
                ];
            }
        }

        $included_with_body = 0;
        foreach ((array) ($parsed['chapters'] ?? []) as $idx => $ch) {
            if (isset($chapter_edits[$idx]) && empty($chapter_edits[$idx]['include'])) {
                continue;
            }
            if (trim(wp_strip_all_tags((string) ($ch['content'] ?? ''))) !== '') {
                $included_with_body++;
            }
        }
        if ($included_with_body < 1) {
            wp_send_json_error([
                'code' => 'empty_chapters',
                'message' => __('Every included chapter is empty. Uncheck empty rows or re-import with chapter text before creating a draft.', 'default'),
            ], 400);
        }

        if (function_exists('hw_story_trust_rate_limit_action')) {
            $rl = hw_story_trust_rate_limit_action($user_id, 'import_commit');
            if (is_wp_error($rl)) {
                wp_send_json_error(['message' => $rl->get_error_message(), 'code' => $rl->get_error_code()]);
            }
        }

        $story_id = wp_insert_post([
            'post_type'    => 'story',
            'post_status'  => 'draft',
            'post_title'   => $title,
            'post_content' => '',
            'post_excerpt' => $description,
            'post_author'  => $user_id,
        ], true);

        if (is_wp_error($story_id) || !$story_id) {
            wp_send_json_error(['message' => __('Could not create the story draft.', 'default')]);
        }

        $story_id = (int) $story_id;

        update_post_meta($story_id, 'hw_import_status', 'completed');
        update_post_meta($story_id, 'hw_import_source_type', sanitize_key($import_data['source_type'] ?? ''));
        update_post_meta($story_id, 'hw_import_source_hash', sanitize_text_field($import_data['file_hash'] ?? ''));
        update_post_meta($story_id, 'hw_import_timestamp', time());
        update_post_meta($story_id, 'hw_import_chapter_count', count($parsed['chapters']));
        update_post_meta($story_id, 'hw_import_word_count', (int) ($parsed['word_count'] ?? 0));
        update_post_meta($story_id, 'hw_import_warnings', (array) ($parsed['warnings'] ?? []));
        $ownership_status = sanitize_key((string) ($import_data['ownership_status'] ?? 'unverified'));
        if ($ownership_status === '') {
            $ownership_status = 'unverified';
        }
        // Imports always store enforce-oriented gate for publishing.
        $gate = function_exists('hw_publish_gate_import_ownership')
            ? null
            : hw_import_compute_publish_gate($ownership_status);
        update_post_meta($story_id, 'hw_import_ownership_confirmed', $ownership ? '1' : '0');
        update_post_meta($story_id, 'hw_import_ownership_status', $ownership_status);
        update_post_meta($story_id, 'hw_import_attestation_accepted', !empty($attestation['accepted']) ? '1' : '0');
        update_post_meta($story_id, 'hw_import_attestation_version', sanitize_text_field((string) ($attestation['version'] ?? 'v1.0')));
        update_post_meta($story_id, 'hw_import_attestation_at', absint($attestation['timestamp'] ?? time()));
        update_post_meta($story_id, 'hw_import_parser_version', defined('HW_IMPORT_PARSER_VERSION') ? HW_IMPORT_PARSER_VERSION : '1.0.0');
        update_post_meta($story_id, 'hw_create_story_mode', 'import');
        update_post_meta($story_id, 'hw_create_story_step', 1);
        update_post_meta($story_id, 'story_status', 'ongoing');
        if ($primary_genre > 0 && function_exists('hw_cs_apply_genre_discovery')) {
            hw_cs_apply_genre_discovery($story_id, ['primary_genre' => $primary_genre], true);
        } elseif ($primary_genre > 0 && taxonomy_exists('genre')) {
            wp_set_object_terms($story_id, [$primary_genre], 'genre', false);
        }
        hw_import_save_story_details($story_id, $description, $subtitle, $content_rating);
        if (!empty($import_data['verification']) && is_array($import_data['verification']) && function_exists('hw_story_persist_verification_meta')) {
            hw_story_persist_verification_meta($story_id, (array) $import_data['verification'], $ownership_status);
        } elseif (function_exists('hw_publish_gate_import_ownership')) {
            // Ensure mode=import is set before recomputing.
            $own = hw_publish_gate_import_ownership($story_id);
            update_post_meta($story_id, 'hw_import_publish_gate', (string) ($own['gate'] ?? 'review_required'));
        } elseif (is_array($gate)) {
            update_post_meta($story_id, 'hw_import_publish_gate', (string) $gate['gate']);
        }

        $cross = function_exists('hw_import_find_duplicate_cross_user')
            ? hw_import_find_duplicate_cross_user((string) ($import_data['file_hash'] ?? ''), $user_id)
            : null;
        if (is_array($cross)) {
            update_post_meta($story_id, 'hw_import_cross_user_dup', '1');
            update_post_meta($story_id, 'hw_import_cross_user_dup_story', (int) ($cross['story_id'] ?? 0));
            $warnings = (array) ($parsed['warnings'] ?? []);
            $warnings[] = (string) ($cross['message'] ?? __('Possible cross-account duplicate source.', 'default'));
            $parsed['warnings'] = $warnings;
            update_post_meta($story_id, 'hw_import_warnings', $warnings);
        }

        // Auto-sideload extracted EPUB cover image when no cover is set yet.
        if (!empty($parsed['cover']) && is_string($parsed['cover']) && function_exists('hw_import_sideload_data_uri_cover')) {
            hw_import_sideload_data_uri_cover($story_id, $parsed['cover'], $title);
        }

        // Pre-commit SimHash near-duplicate / stolen-work check against existing stories.
        if (function_exists('hw_import_check_simhash_collisions')) {
            $sim_hit = hw_import_check_simhash_collisions((array) ($parsed['chapters'] ?? []), $user_id, $story_id);
            if (!empty($sim_hit['collision'])) {
                if (!empty($sim_hit['cross_user'])) {
                    update_post_meta($story_id, 'hw_originality_status', 'review_required');
                    update_post_meta($story_id, 'hw_import_cross_user_dup', '1');
                    update_post_meta($story_id, 'hw_import_cross_user_dup_story', (int) ($sim_hit['matched_story_id'] ?? 0));
                }
                $warnings = (array) ($parsed['warnings'] ?? []);
                $warnings[] = (string) ($sim_hit['message'] ?? '');
                $parsed['warnings'] = array_values(array_filter($warnings));
                update_post_meta($story_id, 'hw_import_warnings', $parsed['warnings']);
            }
        }
        if (!empty($import_data['source_url']) || !empty($parsed['source_url'])) {
            update_post_meta(
                $story_id,
                'hw_import_source_url',
                esc_url_raw((string) ($import_data['source_url'] ?? $parsed['source_url'] ?? ''))
            );
        }
        if (!empty($import_data['platform']) || !empty($parsed['platform'])) {
            update_post_meta(
                $story_id,
                'hw_import_platform',
                sanitize_key((string) ($import_data['platform'] ?? $parsed['platform'] ?? ''))
            );
        }
        if (!empty($parsed['quality_tier'])) {
            update_post_meta($story_id, 'hw_import_quality_tier', sanitize_key((string) $parsed['quality_tier']));
        }
        if (!empty($parsed['adapter_version'])) {
            update_post_meta($story_id, 'hw_import_adapter_version', sanitize_text_field((string) $parsed['adapter_version']));
        }

        if (taxonomy_exists('story_status')) {
            $term = term_exists('ongoing', 'story_status');
            if (!$term) {
                wp_insert_term('Ongoing', 'story_status', ['slug' => 'ongoing']);
            }
            wp_set_object_terms($story_id, ['ongoing'], 'story_status', false);
        }

        $chapter_order = 0;
        $chapters_created = 0;
        $first_chapter_id = 0;
        foreach ($parsed['chapters'] as $idx => $ch) {
            if (isset($chapter_edits[$idx]) && empty($chapter_edits[$idx]['include'])) {
                continue;
            }
            $has_body = trim(wp_strip_all_tags((string) ($ch['content'] ?? ''))) !== '';
            if (!$has_body) {
                continue;
            }

            $chapter_order++;
            $ch_title = $ch['title'];
            if (isset($chapter_edits[$idx]['title']) && $chapter_edits[$idx]['title'] !== null && $chapter_edits[$idx]['title'] !== '') {
                $ch_title = $chapter_edits[$idx]['title'];
            }

            $ch_id = wp_insert_post([
                'post_type'    => 'chapter',
                'post_status'  => 'draft',
                'post_title'   => $ch_title,
                'post_content' => $ch['content'],
                'post_author'  => $user_id,
                'menu_order'   => $chapter_order,
            ], true);

            if (is_wp_error($ch_id) || !$ch_id) {
                continue;
            }

            $ch_id = (int) $ch_id;
            if ($first_chapter_id <= 0) {
                $first_chapter_id = $ch_id;
            }
            update_post_meta($ch_id, 'story', $story_id);
            update_post_meta($ch_id, 'chapter_number', $chapter_order);
            update_post_meta($ch_id, 'hw_chapter_word_count', (int) $ch['word_count']);
            update_post_meta($ch_id, 'hw_import_original_order', (int) $ch['order']);
            update_post_meta($ch_id, 'hw_import_source_title', sanitize_text_field($ch['title']));
            if (!empty($ch['source_url'])) {
                update_post_meta($ch_id, 'hw_import_source_url', esc_url_raw((string) $ch['source_url']));
            }
            if (!empty($ch['needs_review'])) {
                update_post_meta($ch_id, 'hw_import_needs_review', '1');
            }
            if (function_exists('hw_story_trust_update_chapter_fingerprint')) {
                hw_story_trust_update_chapter_fingerprint($ch_id);
            }
            $chapters_created++;
        }

        update_post_meta($story_id, 'hw_story_published_chapter_count', 0);
        update_post_meta($story_id, 'hw_import_chapter_count', $chapters_created);

        if (!empty($import_data['file_path']) && is_file($import_data['file_path'])) {
            @unlink($import_data['file_path']);
        }
        delete_transient('hw_import_' . $token);

        $gate_slug = 'allow';
        if (function_exists('hw_publish_gate_import_ownership')) {
            $own_final = hw_publish_gate_import_ownership($story_id);
            $gate_slug = (string) ($own_final['gate'] ?? 'review_required');
            update_post_meta($story_id, 'hw_import_publish_gate', $gate_slug);
        } elseif (is_array($gate) && isset($gate['gate'])) {
            $gate_slug = (string) $gate['gate'];
        }

        hw_import_record_metric('draft_committed');
        if ($gate_slug === 'review_required') {
            hw_import_record_metric('publish_gate_review_required');
        } elseif ($gate_slug === 'blocked') {
            hw_import_record_metric('publish_gate_blocked');
        } else {
            hw_import_record_metric('publish_gate_allow');
        }

        $studio_base = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('studio', '/studio/')
            : home_url('/studio/');
        $chapters_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('chapters', ['story_id' => $story_id])
            : add_query_arg(['hw_dashboard' => 'chapters', 'story_id' => $story_id], $studio_base);
        $manage_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('manage', ['story_id' => $story_id])
            : add_query_arg(['hw_dashboard' => 'manage', 'story_id' => $story_id], $studio_base);

        wp_send_json_success([
            'ok'              => true,
            'story_id'        => $story_id,
            'first_chapter_id' => $first_chapter_id,
            'chapters_created' => $chapters_created,
            'ownership_status' => $ownership_status,
            'publish_gate'    => $gate_slug,
            'publish_gate_mode' => 'enforce',
            'publish_gate_reasons' => function_exists('hw_publish_gate_import_ownership')
                ? (array) (hw_publish_gate_import_ownership($story_id)['reasons'] ?? [])
                : [],
            'message'         => sprintf(
                __('Story draft created with %d chapters. You can now edit it from your dashboard.', 'default'),
                $chapters_created
            ),
            'redirect'        => $chapters_url,
            'chapters_url'    => $chapters_url,
            'manage_url'      => $manage_url,
            'verify_hint'     => $ownership_status === 'unverified'
                ? __('Verify ownership from Manage Story before public publish.', 'default')
                : '',
        ]);
    }
}

/* ─── Duplicate Detection ─────────────────────────────────────────── */

if (!function_exists('hw_import_find_duplicate')) {
    function hw_import_find_duplicate($user_id, $file_hash) {
        if (empty($file_hash)) {
            return null;
        }

        $existing = get_posts([
            'post_type'   => 'story',
            'post_status' => ['draft', 'publish', 'private', 'pending'],
            'author'      => absint($user_id),
            'meta_key'    => 'hw_import_source_hash',
            'meta_value'  => $file_hash,
            'numberposts' => 1,
            'fields'      => 'ids',
        ]);

        if (!empty($existing)) {
            $dup_id = (int) $existing[0];
            return [
                'story_id' => $dup_id,
                'title'    => get_the_title($dup_id),
                'message'  => __('You have already imported a file matching this document.', 'default'),
            ];
        }

        return null;
    }
}

if (!function_exists('hw_import_ajax_check_duplicate')) {
    function hw_import_ajax_check_duplicate() {
        hw_import_check_auth();
        $hash = isset($_POST['file_hash']) ? sanitize_text_field(wp_unslash($_POST['file_hash'])) : '';
        $dup = hw_import_find_duplicate(get_current_user_id(), $hash);
        wp_send_json_success(['duplicate' => $dup]);
    }
}

/* ─── Ownership / Verification / Publish Gate ─────────────────────── */

if (!function_exists('hw_import_verification_enabled')) {
    function hw_import_verification_enabled() {
        return (bool) apply_filters(
            'hw_import_verification_enabled',
            defined('HW_IMPORT_VERIFICATION_ENABLED') ? (bool) HW_IMPORT_VERIFICATION_ENABLED : true
        );
    }
}

if (!function_exists('hw_import_allowed_verification_platforms')) {
    function hw_import_allowed_verification_platforms() {
        $defaults = ['wordpress', 'royalroad', 'scribblehub'];
        if (function_exists('hw_import_ensure_parsers')) {
            hw_import_ensure_parsers();
        }
        if (function_exists('hw_import_list_adapters')) {
            foreach (hw_import_list_adapters() as $adapter) {
                if (!empty($adapter['verification']) && !empty($adapter['id'])) {
                    $defaults[] = sanitize_key((string) $adapter['id']);
                }
            }
        }
        $platforms = (array) apply_filters(
            'hw_import_allowed_verification_platforms',
            array_values(array_unique($defaults))
        );
        return array_values(array_unique(array_filter(array_map('sanitize_key', $platforms))));
    }
}

if (!function_exists('hw_import_verification_platform_labels')) {
    /**
     * Labels for ownership verification <select> options.
     *
     * @return array<string,string> id => label
     */
    function hw_import_verification_platform_labels() {
        if (function_exists('hw_import_ensure_parsers')) {
            hw_import_ensure_parsers();
        }
        $labels = ['wordpress' => __('WordPress / blog', 'default')];
        if (function_exists('hw_import_list_adapters')) {
            foreach (hw_import_list_adapters() as $adapter) {
                if (empty($adapter['verification']) || empty($adapter['id'])) {
                    continue;
                }
                $id = sanitize_key((string) $adapter['id']);
                $labels[$id] = (string) ($adapter['label'] ?? $id);
            }
        }
        $allowed = function_exists('hw_import_allowed_verification_platforms')
            ? hw_import_allowed_verification_platforms()
            : array_keys($labels);
        $out = [];
        foreach ($allowed as $id) {
            $out[$id] = $labels[$id] ?? ucwords(str_replace('_', ' ', $id));
        }
        return $out;
    }
}

if (!function_exists('hw_import_certified_platform_labels')) {
    /** @return list<string> */
    function hw_import_certified_platform_labels() {
        if (function_exists('hw_import_ensure_parsers')) {
            hw_import_ensure_parsers();
        }
        $labels = [];
        if (function_exists('hw_import_list_adapters')) {
            foreach (hw_import_list_adapters('certified') as $adapter) {
                if (($adapter['id'] ?? '') === 'generic') {
                    continue;
                }
                $labels[] = (string) ($adapter['label'] ?? $adapter['id']);
            }
        }
        return $labels ?: ['Royal Road', 'Scribble Hub'];
    }
}

if (!function_exists('hw_import_get_session')) {
    function hw_import_get_session($token) {
        $token = sanitize_text_field((string) $token);
        if ($token === '') {
            return [null, __('Import session expired. Please try again.', 'default')];
        }
        $session = get_transient('hw_import_' . $token);
        if (!$session || !is_array($session)) {
            return [null, __('Import session expired or not found. Please upload your file again.', 'default')];
        }
        if ((int) ($session['user_id'] ?? 0) !== get_current_user_id()) {
            return [null, __('Unauthorized.', 'default')];
        }
        return [$session, null];
    }
}

if (!function_exists('hw_import_save_session')) {
    function hw_import_save_session($token, array $session) {
        set_transient('hw_import_' . sanitize_text_field((string) $token), $session, 2 * HOUR_IN_SECONDS);
    }
}

if (!function_exists('hw_import_record_metric')) {
    function hw_import_record_metric($key) {
        $key = sanitize_key((string) $key);
        if ($key === '') {
            return;
        }
        $metrics = (array) get_option('hw_import_metrics_v1', []);
        if (!isset($metrics[$key])) {
            $metrics[$key] = 0;
        }
        $metrics[$key] = (int) $metrics[$key] + 1;
        $metrics['last_updated'] = time();
        update_option('hw_import_metrics_v1', $metrics, false);
    }
}

if (!function_exists('hw_import_rate_limit_key')) {
    function hw_import_rate_limit_key($suffix) {
        return 'hw_imp_rl_' . sanitize_key((string) $suffix) . '_' . get_current_user_id();
    }
}

if (!function_exists('hw_import_rate_limit_check')) {
    function hw_import_rate_limit_check($suffix, $max_attempts = 5, $window_seconds = DAY_IN_SECONDS) {
        $key = hw_import_rate_limit_key($suffix);
        $attempts = (int) get_transient($key);
        if ($attempts >= $max_attempts) {
            return false;
        }
        set_transient($key, $attempts + 1, $window_seconds);
        return true;
    }
}

if (!function_exists('hw_import_compute_publish_gate')) {
    function hw_import_compute_publish_gate($ownership_status) {
        $ownership_status = sanitize_key((string) $ownership_status);
        $verification_enabled = hw_import_verification_enabled();
        $mode = hw_import_publish_gate_mode();

        if ($ownership_status === 'rejected') {
            return ['gate' => 'blocked', 'reasons' => ['verification_rejected']];
        }
        if (!$verification_enabled) {
            return ['gate' => 'allow', 'reasons' => ['verification_disabled']];
        }
        if (in_array($ownership_status, ['proof_verified', 'oauth_verified'], true)) {
            return ['gate' => 'allow', 'reasons' => ['ownership_verified']];
        }
        if ($mode === 'enforce') {
            return ['gate' => 'review_required', 'reasons' => ['ownership_unverified']];
        }
        return ['gate' => 'allow', 'reasons' => ['monitor_mode_unverified']];
    }
}

if (!function_exists('hw_import_ajax_save_review')) {
    function hw_import_ajax_save_review() {
        hw_import_check_auth();
        $token = isset($_POST['token']) ? sanitize_text_field((string) wp_unslash($_POST['token'])) : '';
        [$session, $error] = hw_import_get_session($token);
        if (!$session) {
            wp_send_json_error(['code' => 'session_expired', 'message' => $error], 400);
        }

        $parsed = (array) ($session['parsed'] ?? []);
        $chapters = (array) ($parsed['chapters'] ?? []);
        $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : (string) ($parsed['title'] ?? '');
        $description = isset($_POST['description']) ? sanitize_textarea_field(wp_unslash($_POST['description'])) : (string) ($parsed['description'] ?? '');

        $posted_chapters = (isset($_POST['chapters']) && is_array($_POST['chapters']))
            ? wp_unslash($_POST['chapters']) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- title and include are sanitized per item below.
            : [];
        if (is_array($posted_chapters)) {
            foreach ($posted_chapters as $idx => $edit) {
                if (!is_array($edit)) {
                    continue;
                }
                $idx = (int) $idx;
                if (!isset($chapters[$idx])) {
                    continue;
                }
                if (isset($edit['title'])) {
                    $new_title = sanitize_text_field((string) $edit['title']);
                    if ($new_title !== '') {
                        $chapters[$idx]['title'] = $new_title;
                    }
                }
                if (isset($edit['include']) && empty($edit['include'])) {
                    $chapters[$idx]['excluded'] = true;
                }
            }
        }

        $parsed['title'] = $title;
        $parsed['description'] = $description;
        $parsed['chapters'] = $chapters;
        $session['parsed'] = $parsed;
        hw_import_save_session($token, $session);

        wp_send_json_success([
            'token' => sanitize_text_field((string) $token),
            'import_status' => !empty($parsed['warnings']) ? 'needs_review' : 'completed',
            'chapter_count' => count($chapters),
            'warnings' => (array) ($parsed['warnings'] ?? []),
        ]);
    }
}

if (!function_exists('hw_import_ajax_attest_rights')) {
    function hw_import_ajax_attest_rights() {
        hw_import_check_auth();
        $token = isset($_POST['token']) ? sanitize_text_field((string) wp_unslash($_POST['token'])) : '';
        [$session, $error] = hw_import_get_session($token);
        if (!$session) {
            wp_send_json_error(['code' => 'session_expired', 'message' => $error], 400);
        }
        $accepted = !empty($_POST['attestation_accepted']);
        if (!$accepted) {
            wp_send_json_error([
                'code' => 'ownership_required',
                'message' => __('You must accept the rights attestation to continue.', 'default'),
            ], 400);
        }
        $version = sanitize_text_field((string) (wp_unslash($_POST['attestation_version'] ?? 'v1.0')));
        $session['attestation'] = [
            'accepted' => true,
            'version' => $version,
            'timestamp' => time(),
        ];
        if (empty($session['ownership_status'])) {
            $session['ownership_status'] = 'unverified';
        }
        hw_import_save_session($token, $session);
        hw_import_record_metric('attestation_recorded');

        wp_send_json_success([
            'ownership_status' => (string) $session['ownership_status'],
            'attestation_recorded_at' => (int) $session['attestation']['timestamp'],
            'next_allowed_steps' => ['start_verification', 'commit_draft'],
        ]);
    }
}

if (!function_exists('hw_import_ajax_start_verification')) {
    function hw_import_ajax_start_verification() {
        hw_import_check_auth();
        if (!hw_import_verification_enabled()) {
            wp_send_json_error([
                'code' => 'verification_disabled',
                'message' => __('Ownership verification is currently disabled in this environment.', 'default'),
            ], 400);
        }
        if (!hw_import_rate_limit_check('verify_start', 5, DAY_IN_SECONDS)) {
            wp_send_json_error(['code' => 'rate_limited', 'message' => __('Too many verification attempts. Please try again later.', 'default')], 429);
        }

        $token = isset($_POST['token']) ? sanitize_text_field((string) wp_unslash($_POST['token'])) : '';
        [$session, $error] = hw_import_get_session($token);
        if (!$session) {
            wp_send_json_error(['code' => 'session_expired', 'message' => $error], 400);
        }

        $platform = sanitize_key((string) (wp_unslash($_POST['platform'] ?? '')));
        $method = sanitize_key((string) (wp_unslash($_POST['method'] ?? 'profile_token')));
        if (!in_array($platform, hw_import_allowed_verification_platforms(), true)) {
            wp_send_json_error(['code' => 'unsupported_platform', 'message' => __('Verification platform is not supported.', 'default')], 400);
        }
        if (!in_array($method, ['profile_token', 'chapter_token'], true)) {
            wp_send_json_error(['code' => 'unsupported_method', 'message' => __('Verification method is not supported.', 'default')], 400);
        }

        $url_field = $method === 'chapter_token' ? 'chapter_url' : 'profile_url';
        $evidence_url = esc_url_raw((string) wp_unslash($_POST[$url_field] ?? ''));
        if ($evidence_url === '') {
            wp_send_json_error(['code' => 'invalid_url', 'message' => __('A valid verification URL is required.', 'default')], 400);
        }

        $challenge_id = wp_generate_password(24, false);
        $token_text = 'HW-VERIFY-' . strtoupper(substr(wp_hash($challenge_id . get_current_user_id()), 0, 8));
        $expires_at = time() + HOUR_IN_SECONDS;
        $session['verification'] = [
            'challenge_id' => $challenge_id,
            'platform' => $platform,
            'method' => $method,
            'evidence_url' => $evidence_url,
            'token_text' => $token_text,
            'expires_at' => $expires_at,
            'checked_at' => 0,
        ];
        $session['ownership_status'] = 'proof_pending';
        hw_import_save_session($token, $session);

        wp_send_json_success([
            'challenge_id' => $challenge_id,
            'ownership_status' => 'proof_pending',
            'token_text' => $token_text,
            'instructions' => __('Add this token to the source page, then click Check Verification.', 'default'),
            'expires_at' => $expires_at,
        ]);
    }
}

if (!function_exists('hw_import_ajax_check_verification')) {
    function hw_import_ajax_check_verification() {
        hw_import_check_auth();
        if (!hw_import_rate_limit_check('verify_check', 10, DAY_IN_SECONDS)) {
            wp_send_json_error(['code' => 'rate_limited', 'message' => __('Too many verification checks. Please try again later.', 'default')], 429);
        }
        $token = isset($_POST['token']) ? sanitize_text_field((string) wp_unslash($_POST['token'])) : '';
        [$session, $error] = hw_import_get_session($token);
        if (!$session) {
            wp_send_json_error(['code' => 'session_expired', 'message' => $error], 400);
        }
        $challenge_id = sanitize_text_field((string) wp_unslash($_POST['challenge_id'] ?? ''));
        $verification = (array) ($session['verification'] ?? []);
        if (empty($verification) || (string) ($verification['challenge_id'] ?? '') !== $challenge_id) {
            wp_send_json_error(['code' => 'verification_not_found', 'message' => __('Verification challenge not found.', 'default')], 400);
        }
        if ((int) ($verification['expires_at'] ?? 0) < time()) {
            $session['ownership_status'] = 'rejected';
            hw_import_save_session($token, $session);
            wp_send_json_error(['code' => 'verification_expired', 'message' => __('Verification challenge expired. Start a new challenge.', 'default')], 400);
        }

        $url = esc_url_raw((string) ($verification['evidence_url'] ?? ''));
        $platform = sanitize_key((string) ($verification['platform'] ?? ''));
        if (function_exists('hw_import_url_fetch')) {
            $fetch = hw_import_url_fetch($url, $platform === 'generic' ? '' : $platform, ['timeout' => 12]);
            if (empty($fetch['ok'])) {
                wp_send_json_error(['code' => 'platform_unreachable', 'message' => $fetch['error'] !== '' ? $fetch['error'] : __('Could not reach the source URL for verification.', 'default'), 'retry_allowed' => true], 400);
            }
            $body = (string) ($fetch['body'] ?? '');
        } else {
            $response = wp_safe_remote_get($url, [
                'timeout' => 12,
                'redirection' => 3,
                'user-agent' => 'HearthWrite-Import-Verification/1.0',
            ]);
            if (is_wp_error($response)) {
                wp_send_json_error(['code' => 'platform_unreachable', 'message' => __('Could not reach the source URL for verification.', 'default'), 'retry_allowed' => true], 400);
            }
            $body = (string) wp_remote_retrieve_body($response);
        }
        $needle = (string) ($verification['token_text'] ?? '');
        $found = function_exists('hw_import_verify_token_in_author_zones')
            ? hw_import_verify_token_in_author_zones($body, $needle, $platform)
            : ($needle !== '' && stripos($body, $needle) !== false);
        if (!$found) {
            wp_send_json_error([
                'code' => 'token_not_found',
                'message' => __('Verification token not found in author profile or story description yet (tokens posted in comments or reviews are not accepted).', 'default'),
                'retry_allowed' => true,
            ], 400);
        }

        $verified_at = time();
        $session['ownership_status'] = 'proof_verified';
        $session['verification']['checked_at'] = $verified_at;
        hw_import_save_session($token, $session);
        hw_import_record_metric('verification_success');

        // If session already bound to a story, persist immediately.
        $bound_story = absint($session['story_id'] ?? 0);
        if ($bound_story > 0 && function_exists('hw_story_persist_verification_meta')) {
            hw_story_persist_verification_meta($bound_story, (array) $session['verification'], 'proof_verified');
        }

        wp_send_json_success([
            'ownership_status' => 'proof_verified',
            'verification_method' => (string) ($verification['method'] ?? 'profile_token'),
            'verification_platform' => (string) ($verification['platform'] ?? ''),
            'verified_at' => $verified_at,
            'evidence_url' => $url,
        ]);
    }
}

if (!function_exists('hw_import_ajax_check_publish_gate')) {
    function hw_import_ajax_check_publish_gate() {
        hw_import_check_auth();
        $story_id = absint($_POST['story_id'] ?? 0);
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            wp_send_json_error(['code' => 'invalid_story_id', 'message' => __('Invalid story id.', 'default')], 400);
        }
        $story = get_post($story_id);
        if (!$story || (int) $story->post_author !== get_current_user_id()) {
            wp_send_json_error(['code' => 'unauthorized_story_access', 'message' => __('Unauthorized story access.', 'default')], 403);
        }
        $ownership_status = (string) get_post_meta($story_id, 'hw_import_ownership_status', true);
        if ($ownership_status === '') {
            $ownership_status = 'unverified';
        }
        if (function_exists('hw_story_is_import') && hw_story_is_import($story_id) && function_exists('hw_publish_gate_import_ownership')) {
            $own = hw_publish_gate_import_ownership($story_id);
            $gate = [
                'gate' => (string) ($own['gate'] ?? 'review_required'),
                'reasons' => (array) ($own['reasons'] ?? []),
            ];
        } else {
            $gate = hw_import_compute_publish_gate($ownership_status);
        }
        $required_actions = [];
        if ($gate['gate'] === 'review_required') {
            $required_actions[] = 'complete_ownership_verification';
        }
        if ($gate['gate'] === 'blocked') {
            $required_actions[] = 'contact_support';
        }
        $discovery = function_exists('hw_story_discovery_eligible')
            ? hw_story_discovery_eligible($story_id)
            : ['ok' => true, 'reasons' => []];
        wp_send_json_success([
            'publish_gate' => (string) $gate['gate'],
            'reasons' => (array) $gate['reasons'],
            'required_actions' => $required_actions,
            'discovery_eligible' => !empty($discovery['ok']),
            'discovery_reasons' => (array) ($discovery['reasons'] ?? []),
        ]);
    }
}

if (!function_exists('hw_import_ajax_metrics_summary')) {
    function hw_import_ajax_metrics_summary() {
        hw_import_check_auth();
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['code' => 'forbidden', 'message' => __('Admin access required.', 'default')], 403);
        }
        $metrics = (array) get_option('hw_import_metrics_v1', []);
        $defaults = [
            'attestation_recorded' => 0,
            'verification_success' => 0,
            'draft_committed' => 0,
            'publish_gate_allow' => 0,
            'publish_gate_review_required' => 0,
            'publish_gate_blocked' => 0,
            'last_updated' => 0,
        ];
        wp_send_json_success(['metrics' => array_merge($defaults, $metrics)]);
    }
}

/* ─── EPUB Cover Auto-Sideload ────────────────────────────────────── */

if (!function_exists('hw_import_sideload_data_uri_cover')) {
    /**
     * Save an extracted EPUB data-URI cover image to the WP Media Library and
     * attach it as the story's featured image (if not already set).
     * @param mixed $data_uri
     * @param mixed $story_id
     * @param mixed $title
     * @return mixed
     */
    function hw_import_sideload_data_uri_cover($story_id, $data_uri, $title = '') {
        $story_id = absint($story_id);
        if ($story_id <= 0 || has_post_thumbnail($story_id)) {
            return 0;
        }
        if (!preg_match('#^data:image/(jpeg|png|webp);base64,(.+)$#i', (string) $data_uri, $m)) {
            return 0;
        }
        $ext = strtolower($m[1]) === 'jpeg' ? 'jpg' : strtolower($m[1]);
        $mime = 'image/' . strtolower($m[1]);
        $bytes = base64_decode($m[2], true);
        if (!is_string($bytes) || $bytes === '' || strlen($bytes) > (4 * 1024 * 1024)) {
            return 0;
        }
        $uploads = wp_upload_dir();
        if (!empty($uploads['error'])) {
            return 0;
        }
        $slug = sanitize_title($title !== '' ? $title : ('story-' . $story_id));
        $filename = wp_unique_filename($uploads['path'], $slug . '-cover.' . $ext);
        $dest = trailingslashit($uploads['path']) . $filename;
        if (@file_put_contents($dest, $bytes) === false) {
            return 0;
        }
        $att_id = wp_insert_attachment([
            'post_mime_type' => $mime,
            'post_title'     => sanitize_text_field(($title !== '' ? $title : 'Story') . ' Cover'),
            'post_content'   => '',
            'post_status'    => 'inherit',
            'post_parent'    => $story_id,
        ], $dest, $story_id);
        if (is_wp_error($att_id) || !$att_id) {
            @unlink($dest);
            return 0;
        }
        if (!function_exists('wp_generate_attachment_metadata')) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }
        $meta = wp_generate_attachment_metadata($att_id, $dest);
        if (is_array($meta)) {
            wp_update_attachment_metadata($att_id, $meta);
        }
        set_post_thumbnail($story_id, (int) $att_id);
        update_post_meta($story_id, 'cover_image_id', (int) $att_id);
        return (int) $att_id;
    }
}

/* ─── Pre-Commit SimHash Duplicate / Stolen-Work Check ────────────── */

if (!function_exists('hw_import_check_simhash_collisions')) {
    /**
     * Compare the first 3 chapters of an import against existing HearthWrite
     * published chapters using 64-bit SimHash to detect stolen work or accidental
     * duplicate re-imports before publishing.
     *
     * @param list<array<string,mixed>> $chapters
     * @return array{collision:bool,cross_user:bool,matched_story_id:int,message:string}
     * @param mixed $exclude_story_id
     * @param mixed $user_id
     */
    function hw_import_check_simhash_collisions(array $chapters, $user_id, $exclude_story_id = 0) {
        $empty = ['collision' => false, 'cross_user' => false, 'matched_story_id' => 0, 'message' => ''];
        if (empty($chapters) || !function_exists('hw_story_trust_simhash64')) {
            return $empty;
        }
        $user_id = absint($user_id);
        $exclude_story_id = absint($exclude_story_id);
        $max_dist = defined('HW_STORY_TRUST_SIMHASH_HAMMING') ? (int) HW_STORY_TRUST_SIMHASH_HAMMING : 3;

        $probe_hashes = [];
        foreach (array_slice($chapters, 0, 3) as $ch) {
            $body = trim(wp_strip_all_tags((string) ($ch['content'] ?? '')));
            if (str_word_count($body) < 35) {
                continue;
            }
            $h = hw_story_trust_simhash64($body);
            if ($h !== '') {
                $probe_hashes[] = $h;
            }
        }
        if (empty($probe_hashes)) {
            return $empty;
        }

        $existing = get_posts([
            'post_type'      => 'chapter',
            'post_status'    => 'publish',
            'posts_per_page' => 120,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'no_found_rows'  => true,
        ]);

        foreach ($existing as $post) {
            $sid = absint(get_post_meta($post->ID, 'story', true));
            if ($sid <= 0 || $sid === $exclude_story_id) {
                continue;
            }
            $stored = (string) get_post_meta($post->ID, 'hw_chapter_simhash', true);
            if ($stored === '') {
                $plain = trim(wp_strip_all_tags((string) $post->post_content));
                if (str_word_count($plain) < 35) {
                    continue;
                }
                $stored = hw_story_trust_simhash64($plain);
                if ($stored !== '') {
                    update_post_meta($post->ID, 'hw_chapter_simhash', $stored);
                }
            }
            if ($stored === '') {
                continue;
            }
            foreach ($probe_hashes as $ph) {
                $dist = function_exists('hw_story_trust_hamming_hex')
                    ? hw_story_trust_hamming_hex($ph, $stored)
                    : ($ph === $stored ? 0 : 64);
                if ($dist <= $max_dist) {
                    $owner = (int) get_post_field('post_author', $sid);
                    $cross = ($owner > 0 && $owner !== $user_id);
                    return [
                        'collision'        => true,
                        'cross_user'       => $cross,
                        'matched_story_id' => $sid,
                        'message'          => $cross
                            ? __('Imported text closely matches an existing story by another author on HearthWrite. Flagged for originality review.', 'default')
                            : sprintf(__('This manuscript closely matches your existing story "%s".', 'default'), get_the_title($sid)),
                    ];
                }
            }
        }
        return $empty;
    }
}

/* ─── One-Click "Sync New Chapters" for Verified URL Imports ──────── */

if (!function_exists('hw_import_ajax_sync_new_chapters')) {
    /**
     * Incrementally pull newly published chapters from a verified URL import source
     * without overwriting chapters already edited on HearthWrite.
     * @return void
     */
    function hw_import_ajax_sync_new_chapters() {
        hw_import_check_auth();
        hw_import_ensure_parsers();

        $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            wp_send_json_error(['message' => __('Invalid story.', 'default')], 400);
        }
        $story = get_post($story_id);
        $user_id = get_current_user_id();
        if (!$story || ((int) $story->post_author !== $user_id && !current_user_can('edit_post', $story_id))) {
            wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
        }
        if (function_exists('hw_publish_gate_import_ownership')) {
            $own = hw_publish_gate_import_ownership($story_id);
            if (empty($own['ok'])) {
                wp_send_json_error(['message' => __('Verify ownership of this imported story before syncing new chapters.', 'default')], 403);
            }
        }
        $source_url = esc_url_raw((string) get_post_meta($story_id, 'hw_import_source_url', true));
        if ($source_url === '' || !function_exists('hw_import_parse_url')) {
            wp_send_json_error(['message' => __('This story does not have an external URL source configured.', 'default')], 400);
        }

        $parsed = hw_import_parse_url($source_url, ['fill_bodies' => false]);
        if (empty($parsed['ok']) || empty($parsed['chapters'])) {
            wp_send_json_error(['message' => !empty($parsed['warnings'][0]) ? (string) $parsed['warnings'][0] : __('Could not read remote table of contents.', 'default')], 400);
        }

        // Collect already-imported source_ids and source_urls + max chapter_number.
        $existing_chapters = get_posts([
            'post_type'      => 'chapter',
            'post_status'    => ['publish', 'draft', 'future', 'pending', 'private'],
            'posts_per_page' => -1,
            'meta_query'     => [['key' => 'story', 'value' => $story_id]],
            'no_found_rows'  => true,
        ]);
        $seen_ids = [];
        $seen_urls = [];
        $max_num = 0;
        foreach ($existing_chapters as $ec) {
            $sid = (string) get_post_meta($ec->ID, 'hw_import_source_id', true);
            $surl = (string) get_post_meta($ec->ID, 'hw_import_source_url', true);
            if ($sid !== '') {
                $seen_ids[$sid] = true;
            }
            if ($surl !== '') {
                $seen_urls[strtolower($surl)] = true;
            }
            $n = (int) get_post_meta($ec->ID, 'chapter_number', true);
            if ($n > $max_num) {
                $max_num = $n;
            }
        }

        $new_list = [];
        foreach ((array) $parsed['chapters'] as $rc) {
            $rsid = (string) ($rc['source_id'] ?? '');
            $rurl = strtolower((string) ($rc['source_url'] ?? ''));
            if (($rsid !== '' && isset($seen_ids[$rsid])) || ($rurl !== '' && isset($seen_urls[$rurl]))) {
                continue;
            }
            $new_list[] = $rc;
        }
        if (empty($new_list)) {
            wp_send_json_success(['added' => 0, 'message' => __('Already up to date — no new chapters found.', 'default')]);
        }

        // Fetch up to 10 new chapters per sync to keep response time snappy.
        $batch = array_slice($new_list, 0, 10);
        $parsed['chapters'] = $batch;
        $filled = hw_import_url_fill_bodies($parsed, count($batch));

        $added = 0;
        foreach ((array) ($filled['chapters'] ?? []) as $ch) {
            $max_num++;
            $cid = wp_insert_post([
                'post_type'    => 'chapter',
                'post_status'  => 'draft',
                'post_title'   => sanitize_text_field((string) ($ch['title'] ?? sprintf('Chapter %d', $max_num))),
                'post_content' => wp_kses_post((string) ($ch['content'] ?? '')),
                'post_author'  => $user_id,
                'menu_order'   => $max_num,
            ], true);
            if (is_wp_error($cid) || !$cid) {
                continue;
            }
            update_post_meta($cid, 'story', $story_id);
            update_post_meta($cid, 'chapter_number', $max_num);
            if (!empty($ch['source_id'])) {
                update_post_meta($cid, 'hw_import_source_id', sanitize_text_field((string) $ch['source_id']));
            }
            if (!empty($ch['source_url'])) {
                update_post_meta($cid, 'hw_import_source_url', esc_url_raw((string) $ch['source_url']));
            }
            $added++;
        }

        update_post_meta($story_id, 'hw_import_last_sync_at', time());
        wp_send_json_success([
            'added'     => $added,
            'remaining' => max(0, count($new_list) - count($batch)),
            'message'   => sprintf(_n('Synced %d new chapter as draft.', 'Synced %d new chapters as drafts.', $added, 'default'), $added),
        ]);
    }
}
