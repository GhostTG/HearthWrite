<?php
/**
 * HearthWrite story trust — discovery eligibility, import ownership enforce,
 * content fingerprints, stolen-work reports, young-account limits.
 *
 * Loaded from Core Systems (after RateLimit).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_STORY_TRUST_MIN_CHAPTER_WORDS')) {
    define('HW_STORY_TRUST_MIN_CHAPTER_WORDS', 40);
}
if (!defined('HW_STORY_TRUST_SIMHASH_HAMMING')) {
    define('HW_STORY_TRUST_SIMHASH_HAMMING', 3);
}
if (!defined('HW_STORY_TRUST_NEW_ACCOUNT_HOURS')) {
    define('HW_STORY_TRUST_NEW_ACCOUNT_HOURS', 24);
}

/* ─── Import detection & ownership gate ───────────────────────────── */

if (!function_exists('hw_story_is_import')) {
    function hw_story_is_import($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return false;
        }
        $mode = sanitize_key((string) get_post_meta($story_id, 'hw_create_story_mode', true));
        if ($mode === 'import') {
            return true;
        }
        $src = sanitize_key((string) get_post_meta($story_id, 'hw_import_source_type', true));
        return $src !== '';
    }
}

if (!function_exists('hw_publish_gate_import_ownership')) {
    /**
     * Imports require verified ownership for public chapter publish (enforce semantics).
     *
     * @return array{ok:bool,blockers:list<string>,warnings:list<string>,gate:string,reasons:list<string>}
     */
    function hw_publish_gate_import_ownership($story_id) {
        $story_id = absint($story_id);
        $empty = ['ok' => true, 'blockers' => [], 'warnings' => [], 'gate' => 'allow', 'reasons' => []];
        if ($story_id <= 0 || !hw_story_is_import($story_id)) {
            return $empty;
        }
        $status = sanitize_key((string) get_post_meta($story_id, 'hw_import_ownership_status', true));
        if ($status === '') {
            $status = 'unverified';
        }

        if ($status === 'rejected') {
            return [
                'ok' => false,
                'blockers' => [__('Ownership verification was rejected. Start a new verification challenge before publishing.', 'default')],
                'warnings' => [],
                'gate' => 'blocked',
                'reasons' => ['verification_rejected'],
            ];
        }
        if (in_array($status, ['proof_verified', 'oauth_verified'], true)) {
            return [
                'ok' => true,
                'blockers' => [],
                'warnings' => [],
                'gate' => 'allow',
                'reasons' => ['ownership_verified'],
            ];
        }

        // Enforce for imports regardless of global monitor mode.
        return [
            'ok' => false,
            'blockers' => [__('Verify ownership of this imported story before publishing chapters publicly.', 'default')],
            'warnings' => [],
            'gate' => 'review_required',
            'reasons' => ['ownership_unverified'],
        ];
    }
}

if (!function_exists('hw_story_synopsis_text')) {
    function hw_story_synopsis_text($story_id) {
        $story_id = absint($story_id);
        $synopsis = (string) get_post_meta($story_id, 'hw_story_synopsis', true);
        if (trim(wp_strip_all_tags($synopsis)) === '') {
            $synopsis = (string) get_post_meta($story_id, 'synopsis', true);
        }
        if (trim(wp_strip_all_tags($synopsis)) === '') {
            $synopsis = (string) get_post_field('post_excerpt', $story_id);
        }
        return trim(wp_strip_all_tags($synopsis));
    }
}

if (!function_exists('hw_story_has_cover')) {
    function hw_story_has_cover($story_id) {
        $story_id = absint($story_id);
        return has_post_thumbnail($story_id) || (int) get_post_meta($story_id, 'cover_image_id', true) > 0;
    }
}

if (!function_exists('hw_story_live_chapter_count')) {
    /**
     * Count published chapters with enough body text.
     */
    function hw_story_live_chapter_count($story_id, $min_words = 0) {
        $story_id = absint($story_id);
        $min_words = $min_words > 0 ? (int) $min_words : (int) HW_STORY_TRUST_MIN_CHAPTER_WORDS;
        $q = new WP_Query([
            'post_type' => 'chapter',
            'post_status' => 'publish',
            'posts_per_page' => 50,
            'fields' => 'ids',
            'meta_query' => [['key' => 'story', 'value' => $story_id]],
            'no_found_rows' => true,
        ]);
        $n = 0;
        foreach ((array) ($q->posts ?: []) as $cid) {
            $body = trim(wp_strip_all_tags((string) get_post_field('post_content', $cid)));
            $words = $body === '' ? 0 : count(preg_split('/\s+/u', $body, -1, PREG_SPLIT_NO_EMPTY));
            if ($words >= $min_words) {
                $n++;
            }
        }
        return $n;
    }
}

if (!function_exists('hw_story_discovery_eligible')) {
    /**
     * Whether a story may appear on homepage / explore / rankings shelves.
     *
     * @return array{ok:bool,reasons:list<string>}
     */
    function hw_story_discovery_eligible($story_id) {
        $story_id = absint($story_id);
        $reasons = [];
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            return ['ok' => false, 'reasons' => ['invalid_story']];
        }
        if (get_post_status($story_id) !== 'publish') {
            $reasons[] = 'story_not_published';
        }
        $title = get_the_title($story_id);
        if ($title === '' || $title === __('(no title)')) {
            $reasons[] = 'missing_title';
        }
        if (hw_story_synopsis_text($story_id) === '') {
            $reasons[] = 'missing_synopsis';
        }
        if (!hw_story_has_cover($story_id)) {
            $reasons[] = 'missing_cover';
        }
        if (hw_story_live_chapter_count($story_id) < 1) {
            $reasons[] = 'no_live_chapter';
        }
        $rating = sanitize_key((string) get_post_meta($story_id, 'hw_story_content_rating', true));
        if ($rating === '') {
            $reasons[] = 'missing_content_rating';
        }
        if (hw_story_is_import($story_id)) {
            $own = hw_publish_gate_import_ownership($story_id);
            if (empty($own['ok'])) {
                $reasons[] = 'import_ownership_' . sanitize_key((string) ($own['gate'] ?? 'review_required'));
            }
        }
        $orig = sanitize_key((string) get_post_meta($story_id, 'hw_originality_status', true));
        if ($orig === 'review_required' || $orig === 'blocked') {
            $reasons[] = 'originality_' . $orig;
        }

        // Young accounts: delay discovery unless import verified or account aged in.
        $author_id = (int) get_post_field('post_author', $story_id);
        if ($author_id > 0 && function_exists('hw_story_trust_account_discovery_ok') && !hw_story_trust_account_discovery_ok($author_id, $story_id)) {
            $reasons[] = 'new_account_discovery_delay';
        }
        // Paused authors: stories stay online but leave discovery shelves.
        if ($author_id > 0 && function_exists('hw_account_is_paused') && hw_account_is_paused($author_id)) {
            $reasons[] = 'author_paused';
        }

        $ok = empty($reasons);
        return ['ok' => $ok, 'reasons' => $reasons];
    }
}

if (!function_exists('hw_story_discovery_eligible_bool')) {
    function hw_story_discovery_eligible_bool($story_id) {
        $r = hw_story_discovery_eligible($story_id);
        return !empty($r['ok']);
    }
}

if (!function_exists('hw_story_trust_filter_ids')) {
    /**
     * @param list<int> $ids
     * @return list<int>
     */
    function hw_story_trust_filter_ids(array $ids) {
        $out = [];
        foreach ($ids as $id) {
            $id = absint($id);
            if ($id > 0 && hw_story_discovery_eligible_bool($id)) {
                $out[] = $id;
            }
        }
        return $out;
    }
}

/* ─── Young-account limits ────────────────────────────────────────── */

if (!function_exists('hw_story_trust_account_age_hours')) {
    function hw_story_trust_account_age_hours($user_id) {
        $user = get_userdata(absint($user_id));
        if (!$user || empty($user->user_registered)) {
            return 9999;
        }
        $reg = strtotime($user->user_registered . ' UTC');
        if (!$reg) {
            return 9999;
        }
        return max(0, (int) floor((time() - $reg) / HOUR_IN_SECONDS));
    }
}

if (!function_exists('hw_story_trust_is_young_account')) {
    function hw_story_trust_is_young_account($user_id) {
        $hours = (int) apply_filters('hw_story_trust_new_account_hours', HW_STORY_TRUST_NEW_ACCOUNT_HOURS);
        return hw_story_trust_account_age_hours($user_id) < max(1, $hours);
    }
}

if (!function_exists('hw_story_trust_account_discovery_ok')) {
    function hw_story_trust_account_discovery_ok($user_id, $story_id = 0) {
        if (!hw_story_trust_is_young_account($user_id)) {
            return true;
        }
        $story_id = absint($story_id);
        if ($story_id > 0 && hw_story_is_import($story_id)) {
            $own = hw_publish_gate_import_ownership($story_id);
            return !empty($own['ok']);
        }
        // Fresh stories from brand-new accounts stay off discovery shelves briefly.
        return false;
    }
}

if (!function_exists('hw_story_trust_rate_limit_action')) {
    /**
     * @return true|WP_Error
     */
    function hw_story_trust_rate_limit_action($user_id, $action) {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !hw_story_trust_is_young_account($user_id)) {
            return true;
        }
        $action = sanitize_key((string) $action);
        $limits = [
            'create_story' => 2,
            'chapter_publish' => 5,
            'import_commit' => 2,
        ];
        $max = (int) ($limits[$action] ?? 5);
        $max = (int) apply_filters('hw_story_trust_young_limit_' . $action, $max);
        $key = 'hw_trust_yl_' . $action . '_' . $user_id;
        $count = (int) get_transient($key);
        if ($count >= $max) {
            return new WP_Error(
                'young_account_limit',
                __('New accounts have a temporary daily limit. Try again tomorrow or verify an imported story.', 'default')
            );
        }
        set_transient($key, $count + 1, DAY_IN_SECONDS);
        return true;
    }
}

/* ─── Verification persistence (story-level) ──────────────────────── */

if (!function_exists('hw_story_persist_verification_meta')) {
    function hw_story_persist_verification_meta($story_id, array $verification, $ownership_status = '') {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return;
        }
        if ($ownership_status !== '') {
            update_post_meta($story_id, 'hw_import_ownership_status', sanitize_key($ownership_status));
        }
        if (!empty($verification['platform'])) {
            update_post_meta($story_id, 'hw_import_verify_platform', sanitize_key((string) $verification['platform']));
        }
        if (!empty($verification['method'])) {
            update_post_meta($story_id, 'hw_import_verify_method', sanitize_key((string) $verification['method']));
        }
        if (!empty($verification['evidence_url'])) {
            update_post_meta($story_id, 'hw_import_verify_evidence_url', esc_url_raw((string) $verification['evidence_url']));
        }
        if (!empty($verification['token_text'])) {
            update_post_meta($story_id, 'hw_import_verify_token', sanitize_text_field((string) $verification['token_text']));
        }
        if (!empty($verification['expires_at'])) {
            update_post_meta($story_id, 'hw_import_verify_expires_at', absint($verification['expires_at']));
        }
        if (!empty($verification['checked_at'])) {
            update_post_meta($story_id, 'hw_import_verified_at', absint($verification['checked_at']));
        }
        if (!empty($verification['challenge_id'])) {
            update_post_meta($story_id, 'hw_import_verify_challenge_id', sanitize_text_field((string) $verification['challenge_id']));
        }
        if (function_exists('hw_import_compute_publish_gate')) {
            $st = sanitize_key((string) get_post_meta($story_id, 'hw_import_ownership_status', true));
            $gate = hw_import_compute_publish_gate($st !== '' ? $st : 'unverified');
            // Store enforced gate for imports.
            if (hw_story_is_import($story_id)) {
                $own = hw_publish_gate_import_ownership($story_id);
                update_post_meta($story_id, 'hw_import_publish_gate', (string) ($own['gate'] ?? $gate['gate']));
            } else {
                update_post_meta($story_id, 'hw_import_publish_gate', (string) $gate['gate']);
            }
        }
    }
}

if (!function_exists('hw_story_trust_ownership_banner')) {
    /**
     * HTML snippet for Manage / Chapters (escaped).
     */
    function hw_story_trust_ownership_banner($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !hw_story_is_import($story_id)) {
            return '';
        }
        $own = hw_publish_gate_import_ownership($story_id);
        $status = sanitize_key((string) get_post_meta($story_id, 'hw_import_ownership_status', true));
        if ($status === '') {
            $status = 'unverified';
        }
        $ok = !empty($own['ok']);
        $class = $ok ? 'is-ok' : 'is-attention';
        $label = $ok
            ? __('Ownership verified', 'default')
            : __('Ownership verification required', 'default');
        $detail = $ok
            ? __('This imported story may be published publicly.', 'default')
            : (string) ($own['blockers'][0] ?? __('Verify ownership before publishing chapters.', 'default'));
        $create_url = function_exists('hw_author_dashboard_create_story_url')
            ? hw_author_dashboard_create_story_url([
                'hw_cs_flow' => 'import',
                'hw_cs_step' => 'review',
                'story_id' => $story_id,
            ])
            : '';
        ob_start();
        ?>
        <div class="hw-story-trust-banner <?php echo esc_attr($class); ?>" data-hw-story-trust-ownership data-status="<?php echo esc_attr($status); ?>">
            <strong><?php echo esc_html($label); ?></strong>
            <p><?php echo esc_html($detail); ?></p>
            <?php if (!$ok) : ?>
                <div class="hw-story-trust-banner__verify" data-hw-story-reverify data-story-id="<?php echo esc_attr((string) $story_id); ?>">
                    <label>
                        <span><?php esc_html_e('Platform', 'default'); ?></span>
                        <select data-hw-reverify-platform>
                            <?php
                            $reverify_labels = function_exists('hw_import_verification_platform_labels')
                                ? hw_import_verification_platform_labels()
                                : [
                                    'royalroad' => 'Royal Road',
                                    'scribblehub' => 'Scribble Hub',
                                    'wordpress' => 'WordPress / blog',
                                ];
                            foreach ($reverify_labels as $vid => $vlabel) :
                                ?>
                                <option value="<?php echo esc_attr($vid); ?>"><?php echo esc_html($vlabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        <span><?php esc_html_e('Evidence URL', 'default'); ?></span>
                        <input type="url" data-hw-reverify-url placeholder="https://" />
                    </label>
                    <p class="hw-story-trust-banner__token" data-hw-reverify-token-wrap hidden>
                        <span><?php esc_html_e('Place this token on the page:', 'default'); ?></span>
                        <code data-hw-reverify-token></code>
                    </p>
                    <div class="hw-story-trust-banner__actions">
                        <button type="button" class="hw-cs-btn hw-cs-btn--ghost hw-cs-btn--sm" data-hw-reverify-start><?php esc_html_e('Start verification', 'default'); ?></button>
                        <button type="button" class="hw-cs-btn hw-cs-btn--primary hw-cs-btn--sm" data-hw-reverify-check disabled><?php esc_html_e('Check verification', 'default'); ?></button>
                    </div>
                    <p class="hw-story-trust-banner__msg" data-hw-reverify-msg hidden></p>
                </div>
            <?php elseif ($create_url !== '') : ?>
                <p class="hw-story-trust-banner__meta"><?php echo esc_html(sprintf(__('Status: %s', 'default'), $status)); ?></p>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

/* ─── Content fingerprints (Wave 2) ───────────────────────────────── */

if (!function_exists('hw_story_trust_normalize_text')) {
    function hw_story_trust_normalize_text($html) {
        $text = strtolower(wp_strip_all_tags((string) $html));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[^a-z0-9\s]+/u', ' ', $text);
        $text = preg_replace('/\s+/u', ' ', trim((string) $text));
        return (string) $text;
    }
}

if (!function_exists('hw_story_trust_simhash64')) {
    /**
     * 64-bit SimHash over word tokens, returned as 16-char hex.
     */
    function hw_story_trust_simhash64($text) {
        $text = hw_story_trust_normalize_text($text);
        if ($text === '') {
            return str_repeat('0', 16);
        }
        $tokens = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (!$tokens) {
            return str_repeat('0', 16);
        }
        $v = array_fill(0, 64, 0);
        foreach ($tokens as $tok) {
            $h1 = crc32($tok);
            $h2 = crc32('·' . $tok);
            for ($i = 0; $i < 32; $i++) {
                $v[$i] += (($h1 >> $i) & 1) ? 1 : -1;
                $v[$i + 32] += (($h2 >> $i) & 1) ? 1 : -1;
            }
        }
        $hex = '';
        for ($b = 0; $b < 8; $b++) {
            $byte = 0;
            for ($i = 0; $i < 8; $i++) {
                if ($v[($b * 8) + $i] > 0) {
                    $byte |= (1 << $i);
                }
            }
            $hex .= sprintf('%02x', $byte);
        }
        return $hex;
    }
}

if (!function_exists('hw_story_trust_hamming64')) {
    function hw_story_trust_hamming64($a, $b) {
        $a = strtolower(preg_replace('/[^0-9a-f]/', '', (string) $a));
        $b = strtolower(preg_replace('/[^0-9a-f]/', '', (string) $b));
        $a = str_pad(substr($a, 0, 16), 16, '0');
        $b = str_pad(substr($b, 0, 16), 16, '0');
        $n = 0;
        for ($i = 0; $i < 16; $i++) {
            $x = hexdec($a[$i]) ^ hexdec($b[$i]);
            while ($x) {
                $x &= $x - 1;
                $n++;
            }
        }
        return $n;
    }
}

if (!function_exists('hw_story_trust_update_chapter_fingerprint')) {
    function hw_story_trust_update_chapter_fingerprint($chapter_id) {
        $chapter_id = absint($chapter_id);
        if ($chapter_id <= 0 || get_post_type($chapter_id) !== 'chapter') {
            return;
        }
        $content = (string) get_post_field('post_content', $chapter_id);
        $norm = hw_story_trust_normalize_text($content);
        $sha = $norm === '' ? '' : hash('sha256', $norm);
        $sim = hw_story_trust_simhash64($norm);
        update_post_meta($chapter_id, 'hw_content_sha256', $sha);
        update_post_meta($chapter_id, 'hw_content_simhash', $sim);
    }
}

if (!function_exists('hw_story_trust_check_near_duplicate')) {
    /**
     * Cross-author near-dup check. On hit, quarantine originality.
     *
     * @return array{hit:bool,match_chapter_id:int,match_story_id:int,kind:string}
     */
    function hw_story_trust_check_near_duplicate($chapter_id) {
        $chapter_id = absint($chapter_id);
        $empty = ['hit' => false, 'match_chapter_id' => 0, 'match_story_id' => 0, 'kind' => ''];
        if ($chapter_id <= 0) {
            return $empty;
        }
        $sha = (string) get_post_meta($chapter_id, 'hw_content_sha256', true);
        $sim = (string) get_post_meta($chapter_id, 'hw_content_simhash', true);
        $author = (int) get_post_field('post_author', $chapter_id);
        $story_id = (int) get_post_meta($chapter_id, 'story', true);

        if ($sha !== '') {
            $q = new WP_Query([
                'post_type' => 'chapter',
                'post_status' => ['publish', 'draft', 'future', 'private'],
                'posts_per_page' => 5,
                'fields' => 'ids',
                'post__not_in' => [$chapter_id],
                'author__not_in' => $author > 0 ? [$author] : [],
                'meta_query' => [['key' => 'hw_content_sha256', 'value' => $sha]],
                'no_found_rows' => true,
            ]);
            if (!empty($q->posts[0])) {
                $mid = (int) $q->posts[0];
                $ms = (int) get_post_meta($mid, 'story', true);
                hw_story_trust_flag_originality($chapter_id, $story_id, $mid, $ms, 'exact_hash');
                return ['hit' => true, 'match_chapter_id' => $mid, 'match_story_id' => $ms, 'kind' => 'exact_hash'];
            }
        }

        if ($sim !== '' && $sim !== str_repeat('0', 16)) {
            // Bounded scan of recent fingerprinted chapters (avoid full table scan).
            $q = new WP_Query([
                'post_type' => 'chapter',
                'post_status' => ['publish', 'draft'],
                'posts_per_page' => 80,
                'fields' => 'ids',
                'post__not_in' => [$chapter_id],
                'author__not_in' => $author > 0 ? [$author] : [],
                'meta_key' => 'hw_content_simhash',
                'orderby' => 'date',
                'order' => 'DESC',
                'no_found_rows' => true,
            ]);
            $threshold = (int) apply_filters('hw_story_trust_simhash_hamming', HW_STORY_TRUST_SIMHASH_HAMMING);
            foreach ((array) ($q->posts ?: []) as $cid) {
                $other = (string) get_post_meta($cid, 'hw_content_simhash', true);
                if ($other === '' || $other === str_repeat('0', 16)) {
                    continue;
                }
                if (hw_story_trust_hamming64($sim, $other) <= $threshold) {
                    $ms = (int) get_post_meta($cid, 'story', true);
                    hw_story_trust_flag_originality($chapter_id, $story_id, (int) $cid, $ms, 'simhash');
                    return ['hit' => true, 'match_chapter_id' => (int) $cid, 'match_story_id' => $ms, 'kind' => 'simhash'];
                }
            }
        }

        return $empty;
    }
}

if (!function_exists('hw_story_trust_flag_originality')) {
    function hw_story_trust_flag_originality($chapter_id, $story_id, $match_chapter_id, $match_story_id, $kind) {
        update_post_meta($chapter_id, 'hw_originality_status', 'review_required');
        update_post_meta($chapter_id, 'hw_originality_match_chapter', absint($match_chapter_id));
        update_post_meta($chapter_id, 'hw_originality_kind', sanitize_key((string) $kind));
        if ($story_id > 0) {
            update_post_meta($story_id, 'hw_originality_status', 'review_required');
            update_post_meta($story_id, 'hw_originality_match_story', absint($match_story_id));
            update_post_meta($story_id, 'hw_originality_kind', sanitize_key((string) $kind));
        }
    }
}

/* ─── Cross-user import source hash (Wave 2 expand) ───────────────── */

if (!function_exists('hw_import_find_duplicate_cross_user')) {
    /**
     * @return array{story_id:int,title:string,author_id:int,message:string}|null
     */
    function hw_import_find_duplicate_cross_user($file_hash, $exclude_user_id = 0) {
        if ($file_hash === '') {
            return null;
        }
        $existing = get_posts([
            'post_type' => 'story',
            'post_status' => ['draft', 'publish', 'private', 'pending'],
            'meta_key' => 'hw_import_source_hash',
            'meta_value' => sanitize_text_field((string) $file_hash),
            'numberposts' => 5,
            'fields' => 'all',
        ]);
        $exclude_user_id = absint($exclude_user_id);
        foreach ($existing as $p) {
            if (!$p instanceof WP_Post) {
                continue;
            }
            if ($exclude_user_id > 0 && (int) $p->post_author === $exclude_user_id) {
                continue;
            }
            return [
                'story_id' => (int) $p->ID,
                'title' => get_the_title($p),
                'author_id' => (int) $p->post_author,
                'message' => __('Another account already imported a matching source document. This will be flagged for review.', 'default'),
            ];
        }
        return null;
    }
}

/* ─── Story reports (trust + moderation fan-in) ───────────────────── */

if (!function_exists('hw_story_trust_reports_table')) {
    function hw_story_trust_reports_table() {
        global $wpdb;
        return $wpdb->prefix . 'hw_trust_reports';
    }
}

if (!defined('HW_TRUST_REPORTS_DB_VERSION')) {
    define('HW_TRUST_REPORTS_DB_VERSION', '2');
}

if (!function_exists('hw_story_trust_report_reasons')) {
    /**
     * Allowed report reasons for the story hero Report panel.
     *
     * @return array<string,string> reason_key => label
     */
    function hw_story_trust_report_reasons() {
        return [
            'stolen_work' => __('Stolen or plagiarized work', 'default'),
            'hate_speech' => __('Hate speech or bigotry', 'default'),
            'harassment' => __('Harassment or threats', 'default'),
            'spam' => __('Spam or scam', 'default'),
            'sexual_content' => __('Prohibited sexual content', 'default'),
            'graphic_violence' => __('Extreme graphic violence', 'default'),
            'impersonation' => __('Impersonation or misleading identity', 'default'),
            'other' => __('Other', 'default'),
        ];
    }
}

if (!function_exists('hw_story_trust_ensure_reports_table')) {
    function hw_story_trust_ensure_reports_table() {
        global $wpdb;

        // This installer alone had no version guard, so every submitted trust
        // report ran dbDelta -- a DESCRIBE plus a diff of the whole table
        // definition on a user-facing write. The other eighteen short-circuit;
        // now this one does too.
        if (get_option('hw_trust_reports_db_ver') === HW_TRUST_REPORTS_DB_VERSION) {
            return;
        }

        $table = hw_story_trust_reports_table();
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            story_id bigint(20) unsigned NOT NULL DEFAULT 0,
            reporter_id bigint(20) unsigned NOT NULL DEFAULT 0,
            reason varchar(64) NOT NULL DEFAULT 'stolen_work',
            evidence_url text NOT NULL,
            notes text NOT NULL,
            status varchar(32) NOT NULL DEFAULT 'open',
            created_at datetime NOT NULL,
            resolved_at datetime NULL,
            PRIMARY KEY  (id),
            KEY story_id (story_id),
            KEY status (status),
            KEY reason (reason)
        ) {$charset};";
        dbDelta($sql);
        update_option('hw_trust_reports_db_ver', HW_TRUST_REPORTS_DB_VERSION, false);
    }
}

if (!function_exists('hw_story_trust_submit_report')) {
    /**
     * @param string $reason One of hw_story_trust_report_reasons() keys.
     * @return int|WP_Error report id
     */
    function hw_story_trust_submit_report($story_id, $reporter_id, $evidence_url, $notes = '', $reason = 'stolen_work') {
        global $wpdb;
        hw_story_trust_ensure_reports_table();
        $story_id = absint($story_id);
        $reporter_id = absint($reporter_id);
        $evidence_url = esc_url_raw((string) $evidence_url);
        $notes = sanitize_textarea_field((string) $notes);
        $reason = sanitize_key((string) $reason);
        $allowed = array_keys(hw_story_trust_report_reasons());
        if (!in_array($reason, $allowed, true)) {
            return new WP_Error('invalid_reason', __('Choose a report reason.', 'default'));
        }
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            return new WP_Error('invalid_story', __('Invalid story.', 'default'));
        }
        if ($reason === 'stolen_work') {
            if ($evidence_url === '' || !preg_match('#^https?://#i', $evidence_url)) {
                return new WP_Error('invalid_url', __('A valid evidence URL is required for stolen-work reports.', 'default'));
            }
        } elseif ($evidence_url !== '' && !preg_match('#^https?://#i', $evidence_url)) {
            return new WP_Error('invalid_url', __('Evidence URL must start with http:// or https://.', 'default'));
        }
        if ($reason === 'other' && trim($notes) === '') {
            return new WP_Error('notes_required', __('Please add a short note for “Other” reports.', 'default'));
        }
        $ok = $wpdb->insert(
            hw_story_trust_reports_table(),
            [
                'story_id' => $story_id,
                'reporter_id' => $reporter_id,
                'reason' => $reason,
                'evidence_url' => $evidence_url,
                'notes' => $notes,
                'status' => 'open',
                'created_at' => current_time('mysql'),
            ],
            ['%d', '%d', '%s', '%s', '%s', '%s', '%s']
        );
        if (!$ok) {
            return new WP_Error('db_error', __('Could not save report.', 'default'));
        }
        $report_id = (int) $wpdb->insert_id;
        update_post_meta($story_id, 'hw_trust_report_open', '1');

        if ($reporter_id > 0 && function_exists('hw_moderation_report_create')) {
            $labels = hw_story_trust_report_reasons();
            $reason_label = isset($labels[$reason]) ? (string) $labels[$reason] : $reason;
            hw_moderation_report_create(
                $reporter_id,
                'story',
                'story:' . $story_id,
                $reason_label,
                [
                    'title' => get_the_title($story_id),
                    'url' => get_permalink($story_id),
                ],
                [
                    'subject_user_id' => (int) get_post_field('post_author', $story_id),
                    'trust_report_id' => $report_id,
                    'reason_key' => $reason,
                    'evidence_url' => $evidence_url,
                    'notes' => $notes,
                ]
            );
        }

        return $report_id;
    }
}

/* ─── AJAX: re-verify on story, report stolen work, staff lookup ──── */

if (!function_exists('hw_story_trust_ajax_reverify_start')) {
    function hw_story_trust_ajax_reverify_start() {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Login required.', 'default')], 401);
        }
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash((string) $_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'hw_ad_chapters') && !wp_verify_nonce($nonce, 'hw_story_nonce') && !wp_verify_nonce($nonce, 'hw_create_story')) {
            wp_send_json_error(['message' => __('Invalid security token.', 'default')], 403);
        }
        $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            wp_send_json_error(['message' => __('Invalid story.', 'default')]);
        }
        $story = get_post($story_id);
        if (!$story || ((int) $story->post_author !== get_current_user_id() && !current_user_can('edit_post', $story_id))) {
            wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
        }
        if (!hw_story_is_import($story_id)) {
            wp_send_json_error(['message' => __('Verification applies to imported stories.', 'default')]);
        }
        if (function_exists('hw_rate_limit_fail_json')) {
            hw_rate_limit_fail_json('story_reverify_start', 5, DAY_IN_SECONDS);
        }
        $platform = isset($_POST['platform']) ? sanitize_key(wp_unslash((string) $_POST['platform'])) : 'royalroad';
        $allowed = function_exists('hw_import_allowed_verification_platforms')
            ? hw_import_allowed_verification_platforms()
            : ['wordpress', 'royalroad', 'scribblehub'];
        if (!in_array($platform, $allowed, true)) {
            wp_send_json_error(['message' => __('Unsupported platform.', 'default')]);
        }
        $evidence_url = isset($_POST['evidence_url']) ? esc_url_raw(wp_unslash((string) $_POST['evidence_url'])) : '';
        if ($evidence_url === '') {
            wp_send_json_error(['message' => __('Evidence URL required.', 'default')]);
        }
        $challenge_id = wp_generate_password(24, false);
        $token_text = 'HW-VERIFY-' . strtoupper(substr(wp_hash($challenge_id . get_current_user_id()), 0, 8));
        $expires_at = time() + HOUR_IN_SECONDS;
        $verification = [
            'challenge_id' => $challenge_id,
            'platform' => $platform,
            'method' => 'profile_token',
            'evidence_url' => $evidence_url,
            'token_text' => $token_text,
            'expires_at' => $expires_at,
            'checked_at' => 0,
        ];
        hw_story_persist_verification_meta($story_id, $verification, 'proof_pending');
        wp_send_json_success([
            'challenge_id' => $challenge_id,
            'token_text' => $token_text,
            'expires_at' => $expires_at,
            'ownership_status' => 'proof_pending',
        ]);
    }
}

if (!function_exists('hw_story_trust_ajax_reverify_check')) {
    function hw_story_trust_ajax_reverify_check() {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Login required.', 'default')], 401);
        }
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash((string) $_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'hw_ad_chapters') && !wp_verify_nonce($nonce, 'hw_story_nonce') && !wp_verify_nonce($nonce, 'hw_create_story')) {
            wp_send_json_error(['message' => __('Invalid security token.', 'default')], 403);
        }
        $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            wp_send_json_error(['message' => __('Invalid story.', 'default')]);
        }
        $story = get_post($story_id);
        if (!$story || ((int) $story->post_author !== get_current_user_id() && !current_user_can('edit_post', $story_id))) {
            wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
        }
        if (function_exists('hw_rate_limit_fail_json')) {
            hw_rate_limit_fail_json('story_reverify_check', 10, DAY_IN_SECONDS);
        }
        $expires = (int) get_post_meta($story_id, 'hw_import_verify_expires_at', true);
        if ($expires > 0 && $expires < time()) {
            update_post_meta($story_id, 'hw_import_ownership_status', 'rejected');
            wp_send_json_error(['message' => __('Challenge expired. Start again.', 'default')]);
        }
        $url = esc_url_raw((string) get_post_meta($story_id, 'hw_import_verify_evidence_url', true));
        $platform = sanitize_key((string) get_post_meta($story_id, 'hw_import_verify_platform', true));
        $needle = (string) get_post_meta($story_id, 'hw_import_verify_token', true);
        if ($url === '' || $needle === '') {
            wp_send_json_error(['message' => __('Start verification first.', 'default')]);
        }
        if (function_exists('hw_import_url_fetch')) {
            $fetch = hw_import_url_fetch($url, $platform === 'generic' ? '' : $platform, ['timeout' => 12]);
            if (empty($fetch['ok'])) {
                wp_send_json_error(['message' => $fetch['error'] !== '' ? $fetch['error'] : __('Could not reach evidence URL.', 'default')]);
            }
            $body = (string) ($fetch['body'] ?? '');
        } else {
            $response = wp_safe_remote_get($url, [
                'timeout' => 12,
                'redirection' => 3,
                'user-agent' => 'HearthWrite-Import-Verification/1.0',
            ]);
            if (is_wp_error($response)) {
                wp_send_json_error(['message' => __('Could not reach evidence URL.', 'default')]);
            }
            $body = (string) wp_remote_retrieve_body($response);
        }
        $found = function_exists('hw_import_verify_token_in_author_zones')
            ? hw_import_verify_token_in_author_zones($body, $needle, $platform)
            : (stripos($body, $needle) !== false);
        if (!$found) {
            wp_send_json_error(['message' => __('Token not found in author profile or story description yet (tokens in comments/reviews are not accepted).', 'default'), 'retry_allowed' => true]);
        }
        $verified_at = time();
        update_post_meta($story_id, 'hw_import_ownership_status', 'proof_verified');
        update_post_meta($story_id, 'hw_import_verified_at', $verified_at);
        update_post_meta($story_id, 'hw_import_publish_gate', 'allow');
        if (function_exists('hw_import_record_metric')) {
            hw_import_record_metric('verification_success');
        }
        wp_send_json_success([
            'ownership_status' => 'proof_verified',
            'verified_at' => $verified_at,
            'publish_gate' => 'allow',
        ]);
    }
}

if (!function_exists('hw_story_trust_ajax_report')) {
    function hw_story_trust_ajax_report() {
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (function_exists('hw_rate_limit_fail_json')) {
            hw_rate_limit_fail_json('story_trust_report', 5, DAY_IN_SECONDS);
        }
        $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
        $evidence = isset($_POST['evidence_url']) ? esc_url_raw(wp_unslash((string) $_POST['evidence_url'])) : '';
        $notes = isset($_POST['notes']) ? sanitize_textarea_field(wp_unslash((string) $_POST['notes'])) : '';
        $reason = isset($_POST['reason']) ? sanitize_key(wp_unslash((string) $_POST['reason'])) : 'stolen_work';
        $reporter = get_current_user_id();
        $id = hw_story_trust_submit_report($story_id, $reporter, $evidence, $notes, $reason);
        if (is_wp_error($id)) {
            wp_send_json_error(['message' => $id->get_error_message()]);
        }
        wp_send_json_success(['report_id' => $id, 'message' => __('Report submitted. Thank you.', 'default')]);
    }
}

if (!function_exists('hw_story_trust_ajax_staff_lookup')) {
    function hw_story_trust_ajax_staff_lookup() {
        if (!current_user_can('edit_others_posts')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
        }
        check_ajax_referer('hw_story_nonce', 'nonce');
        $q = isset($_POST['q']) ? sanitize_text_field(wp_unslash((string) $_POST['q'])) : '';
        $results = [];
        if ($q !== '') {
            if (preg_match('#^https?://#i', $q)) {
                $posts = get_posts([
                    'post_type' => 'story',
                    'post_status' => 'any',
                    'numberposts' => 20,
                    'meta_key' => 'hw_import_source_url',
                    'meta_value' => esc_url_raw($q),
                ]);
                foreach ($posts as $p) {
                    $results[] = hw_story_trust_staff_row($p);
                }
            } elseif (preg_match('/^[a-f0-9]{64}$/i', $q)) {
                $posts = get_posts([
                    'post_type' => ['story', 'chapter'],
                    'post_status' => 'any',
                    'numberposts' => 20,
                    'meta_query' => [
                        'relation' => 'OR',
                        ['key' => 'hw_import_source_hash', 'value' => $q],
                        ['key' => 'hw_content_sha256', 'value' => $q],
                    ],
                ]);
                foreach ($posts as $p) {
                    $results[] = hw_story_trust_staff_row($p);
                }
            } else {
                $posts = get_posts([
                    'post_type' => 'story',
                    'post_status' => 'any',
                    'numberposts' => 20,
                    's' => $q,
                ]);
                foreach ($posts as $p) {
                    $results[] = hw_story_trust_staff_row($p);
                }
            }
        }
        wp_send_json_success(['results' => $results]);
    }
}

if (!function_exists('hw_story_trust_staff_row')) {
    function hw_story_trust_staff_row($post) {
        $id = (int) $post->ID;
        return [
            'id' => $id,
            'type' => $post->post_type,
            'title' => get_the_title($id),
            'author_id' => (int) $post->post_author,
            'ownership' => (string) get_post_meta($id, 'hw_import_ownership_status', true),
            'source_url' => (string) get_post_meta($id, 'hw_import_source_url', true),
            'source_hash' => (string) get_post_meta($id, 'hw_import_source_hash', true),
            'content_sha' => (string) get_post_meta($id, 'hw_content_sha256', true),
            'originality' => (string) get_post_meta($id, 'hw_originality_status', true),
            'edit_link' => get_edit_post_link($id, 'raw'),
        ];
    }
}

add_action('wp_ajax_hw_story_reverify_start', 'hw_story_trust_ajax_reverify_start');
add_action('wp_ajax_hw_story_reverify_check', 'hw_story_trust_ajax_reverify_check');
add_action('wp_ajax_hw_story_trust_report', 'hw_story_trust_ajax_report');
add_action('wp_ajax_nopriv_hw_story_trust_report', 'hw_story_trust_ajax_report');
add_action('wp_ajax_hw_story_trust_staff_lookup', 'hw_story_trust_ajax_staff_lookup');

add_action('wp_enqueue_scripts', function () {
    if (!is_singular('story')) {
        return;
    }
    $css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteStoryTrust.css';
    $js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteStoryTrust.js';
    if (is_readable($css)) {
        wp_enqueue_style('hw-story-trust', trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteStoryTrust.css', [], (string) filemtime($css));
    }
    if (is_readable($js)) {
        $deps = wp_script_is('kchw-hw-textarea-autogrow', 'registered') || wp_script_is('kchw-hw-textarea-autogrow', 'enqueued')
            ? ['kchw-hw-textarea-autogrow']
            : [];
        wp_enqueue_script('hw-story-trust', trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteStoryTrust.js', $deps, (string) filemtime($js), true);
        wp_localize_script('hw-story-trust', 'hwStoryTrust', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hw_story_nonce'),
        ]);
    }
}, 40);
