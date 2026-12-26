<?php
/**
 * Wave 3B — Founding 100 Cohort Evaluator, Live Seat Counter & Admin 1-Click Grant.
 *
 * - Live 100-seat counter (hw_founding_cohort_status()) on /founding-authors/.
 * - Automated qualification evaluator (>= 5,000 published words OR >= 3 substantive
 *   published chapters + good standing + originality check).
 * - Grants are strictly admin 1-click (nothing is auto-granted): grants early_supporter
 *   + 8-piece animated First Hearth bundle + Launch Discovery impression voucher.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_FOUNDING_SEAT_CAP')) {
    define('HW_FOUNDING_SEAT_CAP', 100);
}

if (!defined('HW_FOUNDING_MIN_WORDS')) {
    define('HW_FOUNDING_MIN_WORDS', 5000);
}

if (!defined('HW_FOUNDING_MIN_CHAPTERS')) {
    define('HW_FOUNDING_MIN_CHAPTERS', 3);
}

if (!defined('HW_FOUNDING_VOUCHER_IMPRESSIONS')) {
    define('HW_FOUNDING_VOUCHER_IMPRESSIONS', 5000);
}

if (!function_exists('hw_founding_seat_summary')) {
    /**
     * Pure helper: compute Founding 100 seat availability from claimed count.
     *
     * @return array{cap:int,claimed:int,remaining:int,is_full:bool}
     */
    function hw_founding_seat_summary(int $claimed, int $cap = HW_FOUNDING_SEAT_CAP): array {
        $c = max(1, $cap);
        $used = max(0, min($c, $claimed));
        return [
            'cap' => $c,
            'claimed' => $used,
            'remaining' => max(0, $c - $used),
            'is_full' => $used >= $c,
        ];
    }
}

if (!function_exists('hw_founding_cohort_status')) {
    /**
     * Live 100-seat counter for /founding-authors/ and WP Admin.
     *
     * @return array{cap:int,claimed:int,remaining:int,is_full:bool}
     */
    function hw_founding_cohort_status(): array {
        global $wpdb;
        if (!is_object($wpdb) || empty($wpdb->usermeta)) {
            return hw_founding_seat_summary(0);
        }
        $claimed = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key = 'hw_early_supporter' AND meta_value = '1'"
        );
        return hw_founding_seat_summary($claimed, HW_FOUNDING_SEAT_CAP);
    }
}

if (!function_exists('hw_founding_evaluate_metrics')) {
    /**
     * Pure qualification evaluator:
     * (>= 5,000 published words OR >= 3 substantive published chapters)
     * AND good standing AND originality check.
     *
     * @param array{published_words?:int,substantive_chapters?:int,good_standing?:bool,originality_ok?:bool,already_granted?:bool} $m
     * @return array{qualified:bool,volume_ok:bool,good_standing:bool,originality_ok:bool,already_granted:bool,reasons:string[]}
     */
    function hw_founding_evaluate_metrics(array $m): array {
        $words = max(0, (int) ($m['published_words'] ?? 0));
        $chapters = max(0, (int) ($m['substantive_chapters'] ?? 0));
        $standing = !empty($m['good_standing']);
        $original = !empty($m['originality_ok']);
        $granted = !empty($m['already_granted']);

        $volume_ok = ($words >= HW_FOUNDING_MIN_WORDS) || ($chapters >= HW_FOUNDING_MIN_CHAPTERS);
        $reasons = [];
        if (!$volume_ok) {
            $reasons[] = 'needs_words_or_chapters';
        }
        if (!$standing) {
            $reasons[] = 'not_in_good_standing';
        }
        if (!$original) {
            $reasons[] = 'originality_check_failed';
        }
        if ($granted) {
            $reasons[] = 'already_granted';
        }

        return [
            'qualified' => $volume_ok && $standing && $original && !$granted,
            'volume_ok' => $volume_ok,
            'good_standing' => $standing,
            'originality_ok' => $original,
            'already_granted' => $granted,
            'reasons' => $reasons,
        ];
    }
}

if (!function_exists('hw_founding_evaluate_author')) {
    /**
     * Evaluate a WordPress author against Founding 100 criteria (read-only; never auto-grants).
     *
     * @return array<string,mixed>
     */
    function hw_founding_evaluate_author(int $user_id): array {
        if ($user_id <= 0) {
            return hw_founding_evaluate_metrics([]);
        }
        $stories = get_posts([
            'post_type' => 'story',
            'post_status' => 'publish',
            'author' => $user_id,
            'numberposts' => 50,
            'fields' => 'ids',
        ]);
        $words = 0;
        $substantive = 0;
        $original_found = false;
        foreach ($stories as $sid) {
            $sid = (int) $sid;
            $is_fanfic = (string) get_post_meta($sid, 'hw_story_is_fanfiction', true) === '1';
            if (!$is_fanfic) {
                $original_found = true;
            }
            $chapters = get_posts([
                'post_type' => 'chapter',
                'post_status' => 'publish',
                'meta_key' => 'story_id',
                'meta_value' => (string) $sid,
                'numberposts' => 200,
                'fields' => 'ids',
            ]);
            foreach ($chapters as $cid) {
                $wc = (int) get_post_meta((int) $cid, 'word_count', true);
                if ($wc <= 0) {
                    $content = (string) get_post_field('post_content', (int) $cid);
                    $wc = str_word_count(wp_strip_all_tags($content));
                }
                $words += $wc;
                if ($wc >= 500) {
                    $substantive++;
                }
            }
        }
        $banned = function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned($user_id);
        $already = function_exists('hw_cosmetic_pack_user_is_early_supporter') && hw_cosmetic_pack_user_is_early_supporter($user_id);

        $eval = hw_founding_evaluate_metrics([
            'published_words' => $words,
            'substantive_chapters' => $substantive,
            'good_standing' => !$banned,
            'originality_ok' => $original_found,
            'already_granted' => $already,
        ]);
        $eval['published_words'] = $words;
        $eval['substantive_chapters'] = $substantive;
        $eval['primary_story_id'] = !empty($stories) ? (int) $stories[0] : 0;
        return $eval;
    }
}

if (!function_exists('hw_founding_grant_launch_voucher')) {
    /**
     * Issue a Launch Discovery impression voucher in hw_ad_bids (0 Embers debited from author;
     * respects 30% organic reserve).
     *
     * @return array{ok:bool,voucher_id?:int,impressions:int}
     */
    function hw_founding_grant_launch_voucher(int $user_id, int $story_id = 0): array {
        $existing = get_user_meta($user_id, 'hw_founding_launch_voucher', true);
        if (is_array($existing) && !empty($existing['granted_at'])) {
            return ['ok' => true, 'voucher_id' => (int) ($existing['bid_id'] ?? 0), 'impressions' => HW_FOUNDING_VOUCHER_IMPRESSIONS];
        }
        $bid_id = 0;
        global $wpdb;
        if ($story_id > 0 && is_object($wpdb) && function_exists('hw_marketplace_table')) {
            $bids = hw_marketplace_table('hw_ad_bids');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $bids)) === $bids) {
                $now = current_time('mysql');
                $end = gmdate('Y-m-d H:i:s', time() + (14 * DAY_IN_SECONDS));
                $meta = [
                    'source' => 'founding_100_voucher',
                    'placement' => 'browse_native',
                    'tier' => 'launch',
                    'days' => 14,
                    'gross_embers' => 0,
                    'remaining_embers' => 0,
                    'remaining_impressions' => HW_FOUNDING_VOUCHER_IMPRESSIONS,
                    'organic_reserve_bps' => 3000,
                ];
                $ok = $wpdb->insert(
                    $bids,
                    [
                        'slot_id' => 1,
                        'bidder_id' => $user_id,
                        'story_id' => $story_id,
                        'amount_embers' => 0,
                        'status' => 'open',
                        'period_start' => $now,
                        'period_end' => $end,
                        'idempotency_key' => 'founding_voucher:' . $user_id,
                        'meta_json' => wp_json_encode($meta),
                        'created_at' => $now,
                    ],
                    ['%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s']
                );
                if ($ok) {
                    $bid_id = (int) $wpdb->insert_id;
                }
            }
        }
        update_user_meta($user_id, 'hw_founding_launch_voucher', [
            'bid_id' => $bid_id,
            'story_id' => $story_id,
            'impressions' => HW_FOUNDING_VOUCHER_IMPRESSIONS,
            'granted_at' => current_time('mysql'),
        ]);
        return ['ok' => true, 'voucher_id' => $bid_id, 'impressions' => HW_FOUNDING_VOUCHER_IMPRESSIONS];
    }
}

if (!function_exists('hw_founding_admin_grant_seat')) {
    /**
     * Admin 1-click grant of a Founding 100 seat:
     * early_supporter + 8-piece animated First Hearth bundle + Launch Discovery voucher.
     *
     * @return array{ok:bool,message:string,voucher_id?:int}
     */
    function hw_founding_admin_grant_seat(int $user_id, int $story_id = 0): array {
        if ($user_id <= 0) {
            return ['ok' => false, 'message' => 'Invalid user.'];
        }
        $status = hw_founding_cohort_status();
        $already = function_exists('hw_cosmetic_pack_user_is_early_supporter') && hw_cosmetic_pack_user_is_early_supporter($user_id);
        if (!$already && !empty($status['is_full'])) {
            return ['ok' => false, 'message' => 'All 100 Founding Author seats have been claimed.'];
        }
        if (function_exists('hw_cosmetic_pack_grant_early_supporter')) {
            hw_cosmetic_pack_grant_early_supporter($user_id);
        } else {
            update_user_meta($user_id, 'hw_early_supporter', '1');
        }
        $voucher = hw_founding_grant_launch_voucher($user_id, $story_id);
        return [
            'ok' => true,
            'message' => 'Granted Founding 100 seat, First Hearth bundle, and Launch Discovery voucher.',
            'voucher_id' => (int) ($voucher['voucher_id'] ?? 0),
        ];
    }
}

if (!function_exists('hw_founding_counter_html')) {
    function hw_founding_counter_html(): string {
        $s = hw_founding_cohort_status();
        ob_start();
        ?>
        <section class="hw-membership-widget lib-slab" data-hw-founding-counter aria-label="<?php echo esc_attr__('Founding 100 Seats', 'default'); ?>">
            <div class="hw-membership-widget__head">
                <h3 class="hw-membership-widget__title"><?php esc_html_e('Founding 100 Cohort', 'default'); ?></h3>
                <span class="hw-membership-widget__badge">
                    <?php echo esc_html(sprintf(__('%d of %d seats remaining', 'default'), $s['remaining'], $s['cap'])); ?>
                </span>
            </div>
            <p class="hw-membership-widget__perk">
                <?php esc_html_e('Qualify with 5,000+ published words or 3+ substantive original chapters in good standing. Seats are verified and granted manually by HearthWrite.', 'default'); ?>
            </p>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (function_exists('add_shortcode')) {
    add_shortcode('hw_founding_cohort_counter', 'hw_founding_counter_html');
}

if (function_exists('add_filter')) {
    add_filter('the_content', static function ($content) {
        if (!function_exists('is_page') || !is_page('founding-authors')) {
            return $content;
        }
        if (is_string($content) && strpos($content, 'data-hw-founding-counter') !== false) {
            return $content;
        }
        return hw_founding_counter_html() . (string) $content;
    }, 20);
}

if (function_exists('add_action')) {
    add_action('admin_menu', static function () {
        add_users_page(
            __('Founding 100 Cohort', 'default'),
            __('Founding 100', 'default'),
            'manage_options',
            'hw-founding-100',
            static function () {
                if (!current_user_can('manage_options')) {
                    return;
                }
                $status = hw_founding_cohort_status();
                $authors = get_users(['number' => 100, 'orderby' => 'registered', 'order' => 'ASC']);
                echo '<div class="wrap"><h1>' . esc_html__('Founding 100 Cohort (Admin 1-Click Grant)', 'default') . '</h1>';
                echo '<p>' . esc_html(sprintf(__('Seats claimed: %d / %d (%d remaining)', 'default'), $status['claimed'], $status['cap'], $status['remaining'])) . '</p>';
                echo '<table class="widefat striped"><thead><tr><th>Author</th><th>Words</th><th>Chapters</th><th>Status</th><th>Action</th></tr></thead><tbody>';
                foreach ($authors as $u) {
                    $ev = hw_founding_evaluate_author((int) $u->ID);
                    echo '<tr>';
                    echo '<td>' . esc_html($u->display_name . ' (@' . $u->user_login . ')') . '</td>';
                    echo '<td>' . esc_html(number_format_i18n((int) ($ev['published_words'] ?? 0))) . '</td>';
                    echo '<td>' . esc_html(number_format_i18n((int) ($ev['substantive_chapters'] ?? 0))) . '</td>';
                    echo '<td>' . esc_html(!empty($ev['already_granted']) ? 'Granted' : (!empty($ev['qualified']) ? 'Qualified' : implode(', ', (array) $ev['reasons']))) . '</td>';
                    echo '<td>';
                    if (empty($ev['already_granted']) && !empty($ev['qualified']) && empty($status['is_full'])) {
                        $url = wp_nonce_url(
                            admin_url('admin-post.php?action=hw_founding_grant&user_id=' . (int) $u->ID . '&story_id=' . (int) ($ev['primary_story_id'] ?? 0)),
                            'hw_founding_grant_' . (int) $u->ID
                        );
                        echo '<a class="button button-primary" href="' . esc_url($url) . '">' . esc_html__('Grant Founding 100', 'default') . '</a>';
                    } else {
                        echo '—';
                    }
                    echo '</td></tr>';
                }
                echo '</tbody></table></div>';
            }
        );
    });

    add_action('admin_post_hw_founding_grant', static function () {
        if (!current_user_can('manage_options')) {
            wp_die('Forbidden', 403);
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified via check_admin_referer below
        $uid = isset($_GET['user_id']) ? absint($_GET['user_id']) : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified via check_admin_referer below
        $sid = isset($_GET['story_id']) ? absint($_GET['story_id']) : 0;
        check_admin_referer('hw_founding_grant_' . $uid);
        hw_founding_admin_grant_seat($uid, $sid);
        wp_safe_redirect(admin_url('users.php?page=hw-founding-100&granted=' . $uid));
        exit;
    });
}
