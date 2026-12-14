<?php
/**
 * Callings board standing — poster reject rate, claimer capacity gates.
 *
 * @see docs/quest-board-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_CALLING_STANDING_META')) {
    define('HW_CALLING_STANDING_META', 'hw_calling_standing_v1');
}

if (!function_exists('hw_calling_standing_defaults')) {
    /**
     * @return array{poster:array<string,int>,claimer:array<string,int>,v:int}
     */
    function hw_calling_standing_defaults() {
        return [
            'v' => 1,
            'poster' => [
                'accepted' => 0,
                'rejected' => 0,
                'cancelled' => 0,
            ],
            'claimer' => [
                'verified' => 0,
                'rejected' => 0,
                'expired' => 0,
            ],
        ];
    }
}

if (!function_exists('hw_calling_standing_get')) {
    /**
     * @return array{poster:array<string,int>,claimer:array<string,int>,v:int}
     */
    function hw_calling_standing_get($user_id) {
        $user_id = absint($user_id);
        $base = hw_calling_standing_defaults();
        if ($user_id <= 0) {
            return $base;
        }
        $raw = get_user_meta($user_id, HW_CALLING_STANDING_META, true);
        if (!is_array($raw)) {
            return $base;
        }
        foreach (['poster', 'claimer'] as $side) {
            if (!isset($raw[$side]) || !is_array($raw[$side])) {
                continue;
            }
            foreach ($base[$side] as $k => $v) {
                $base[$side][$k] = max(0, (int) ($raw[$side][$k] ?? $v));
            }
        }
        return $base;
    }
}

if (!function_exists('hw_calling_standing_save')) {
    /**
     * @param array<string,mixed> $standing
     */
    function hw_calling_standing_save($user_id, array $standing) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return;
        }
        $standing['v'] = 1;
        $standing['updated_at'] = time();
        update_user_meta($user_id, HW_CALLING_STANDING_META, $standing);
    }
}

if (!function_exists('hw_calling_standing_bump')) {
    /**
     * @param 'poster'|'claimer' $side
     */
    function hw_calling_standing_bump($user_id, $side, $field, $delta = 1) {
        $user_id = absint($user_id);
        $side = $side === 'claimer' ? 'claimer' : 'poster';
        $field = sanitize_key((string) $field);
        if ($user_id <= 0 || $field === '') {
            return;
        }
        $standing = hw_calling_standing_get($user_id);
        if (!isset($standing[$side][$field])) {
            $standing[$side][$field] = 0;
        }
        $standing[$side][$field] = max(0, (int) $standing[$side][$field] + (int) $delta);
        hw_calling_standing_save($user_id, $standing);
    }
}

if (!function_exists('hw_calling_poster_reject_rate')) {
    /**
     * @return array{rate:float,accepted:int,rejected:int,decisions:int,sample_ok:bool}
     */
    function hw_calling_poster_reject_rate($user_id) {
        $s = hw_calling_standing_get($user_id);
        $accepted = (int) ($s['poster']['accepted'] ?? 0);
        $rejected = (int) ($s['poster']['rejected'] ?? 0);
        $decisions = $accepted + $rejected;
        $min = max(1, (int) apply_filters('hw_calling_poster_reject_rate_min_sample', 3, $user_id));
        $rate = $decisions > 0 ? ($rejected / $decisions) : 0.0;
        return [
            'rate' => $rate,
            'accepted' => $accepted,
            'rejected' => $rejected,
            'decisions' => $decisions,
            'sample_ok' => $decisions >= $min,
        ];
    }
}

if (!function_exists('hw_calling_claimer_reject_rate')) {
    /**
     * @return array{rate:float,verified:int,rejected:int,outcomes:int,sample_ok:bool}
     */
    function hw_calling_claimer_reject_rate($user_id) {
        $s = hw_calling_standing_get($user_id);
        $verified = (int) ($s['claimer']['verified'] ?? 0);
        $rejected = (int) ($s['claimer']['rejected'] ?? 0);
        $outcomes = $verified + $rejected;
        $min = max(1, (int) apply_filters('hw_calling_claimer_reject_rate_min_sample', 3, $user_id));
        $rate = $outcomes > 0 ? ($rejected / $outcomes) : 0.0;
        return [
            'rate' => $rate,
            'verified' => $verified,
            'rejected' => $rejected,
            'outcomes' => $outcomes,
            'sample_ok' => $outcomes >= $min,
        ];
    }
}

if (!function_exists('hw_calling_user_reputation_score')) {
    function hw_calling_user_reputation_score($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return 0;
        }
        if (function_exists('hw_community_user_total_reputation')) {
            return max(0, (int) hw_community_user_total_reputation($user_id));
        }
        return max(0, (int) get_user_meta($user_id, 'hw_community_reputation', true));
    }
}

if (!function_exists('hw_calling_poster_max_slots')) {
    /**
     * Max people a poster may invite on one job.
     */
    function hw_calling_poster_max_slots($user_id) {
        $user_id = absint($user_id);
        $max = 5;
        $rep = hw_calling_user_reputation_score($user_id);
        if ($rep >= 100) {
            $max = 6;
        }
        if ($rep >= 300) {
            $max = 8;
        }

        $rr = hw_calling_poster_reject_rate($user_id);
        if (!empty($rr['sample_ok'])) {
            if ($rr['rate'] >= 0.45) {
                $max = 1;
            } elseif ($rr['rate'] >= 0.30) {
                $max = min($max, 2);
            } elseif ($rr['rate'] >= 0.20) {
                $max = min($max, 3);
            }
        }

        return max(1, min(10, (int) apply_filters('hw_calling_poster_max_slots', $max, $user_id, $rr, $rep)));
    }
}

if (!function_exists('hw_calling_poster_can_post')) {
    /**
     * @return array{ok:bool,message:string}
     */
    function hw_calling_poster_can_post($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return ['ok' => false, 'message' => __('Sign in to post a job.', 'default')];
        }
        $rr = hw_calling_poster_reject_rate($user_id);
        $ban_rate = (float) apply_filters('hw_calling_poster_post_ban_reject_rate', 0.55, $user_id);
        $min_decisions = max(5, (int) apply_filters('hw_calling_poster_post_ban_min_sample', 8, $user_id));
        if (!empty($rr['sample_ok']) && $rr['decisions'] >= $min_decisions && $rr['rate'] >= $ban_rate) {
            return [
                'ok' => false,
                'message' => __('Your rejection rate is too high to post new jobs right now. Accept more fair submissions first.', 'default'),
            ];
        }
        return ['ok' => true, 'message' => ''];
    }
}

if (!function_exists('hw_calling_claimer_max_concurrent')) {
    function hw_calling_claimer_max_concurrent($user_id) {
        $user_id = absint($user_id);
        $cap = 2;
        $rep = hw_calling_user_reputation_score($user_id);
        if ($rep >= 50) {
            $cap++;
        }
        if ($rep >= 200) {
            $cap++;
        }
        if ($rep >= 500) {
            $cap++;
        }

        $rr = hw_calling_claimer_reject_rate($user_id);
        if (!empty($rr['sample_ok'])) {
            if ($rr['rate'] >= 0.50) {
                $cap = 1;
            } elseif ($rr['rate'] >= 0.35) {
                $cap = min($cap, 2);
            } elseif ($rr['rate'] >= 0.25) {
                $cap = max(1, $cap - 1);
            }
        }

        return max(1, min(5, (int) apply_filters('hw_calling_claimer_max_concurrent', $cap, $user_id, $rr, $rep)));
    }
}

if (!function_exists('hw_calling_claimer_max_daily')) {
    function hw_calling_claimer_max_daily($user_id) {
        $user_id = absint($user_id);
        $cap = 5;
        $rep = hw_calling_user_reputation_score($user_id);
        if ($rep >= 100) {
            $cap = 8;
        }
        if ($rep >= 300) {
            $cap = 10;
        }
        $rr = hw_calling_claimer_reject_rate($user_id);
        if (!empty($rr['sample_ok']) && $rr['rate'] >= 0.40) {
            $cap = min($cap, 3);
        }
        return max(1, min(15, (int) apply_filters('hw_calling_claimer_max_daily', $cap, $user_id)));
    }
}

if (!function_exists('hw_calling_reject_reasons')) {
    /**
     * @return array<string,string>
     */
    function hw_calling_reject_reasons() {
        return [
            'off_topic' => __('Off topic / wrong scope', 'default'),
            'below_min_length' => __('Below minimum quality / length', 'default'),
            'wrong_scope' => __('Wrong chapter or story', 'default'),
            'abuse_or_spam' => __('Abuse or spam', 'default'),
        ];
    }
}

if (!function_exists('hw_calling_standing_summary')) {
    /**
     * @return array<string,mixed>
     */
    function hw_calling_standing_summary($user_id) {
        $user_id = absint($user_id);
        $poster = hw_calling_poster_reject_rate($user_id);
        $claimer = hw_calling_claimer_reject_rate($user_id);
        return [
            'reputation' => hw_calling_user_reputation_score($user_id),
            'poster_reject_rate' => round($poster['rate'] * 100),
            'poster_decisions' => (int) $poster['decisions'],
            'claimer_reject_rate' => round($claimer['rate'] * 100),
            'claimer_outcomes' => (int) $claimer['outcomes'],
            'max_slots' => hw_calling_poster_max_slots($user_id),
            'max_concurrent_claims' => hw_calling_claimer_max_concurrent($user_id),
            'max_daily_claims' => hw_calling_claimer_max_daily($user_id),
            'can_post' => hw_calling_poster_can_post($user_id),
        ];
    }
}

if (!function_exists('hw_calling_account_age_ok')) {
    /**
     * @param string $context post|claim
     * @return array{ok:bool,message:string}
     */
    function hw_calling_account_age_ok($user_id, $context = 'post') {
        $user_id = absint($user_id);
        $user = get_userdata($user_id);
        if (!$user) {
            return ['ok' => false, 'message' => __('Account not found.', 'default')];
        }
        $days = (int) apply_filters('hw_calling_min_account_age_days', 7, $user_id, $context);
        $days = max(0, $days);
        if ($days <= 0) {
            return ['ok' => true, 'message' => ''];
        }
        $registered = strtotime((string) $user->user_registered);
        if (!$registered) {
            return ['ok' => false, 'message' => __('Account age unknown.', 'default')];
        }
        $age_days = (time() - $registered) / DAY_IN_SECONDS;
        if ($age_days < $days) {
            return [
                'ok' => false,
                'message' => sprintf(
                    /* translators: %d: days */
                    __('Accounts must be at least %d days old for paid Job Board activity.', 'default'),
                    $days
                ),
            ];
        }
        return ['ok' => true, 'message' => ''];
    }
}

if (!function_exists('hw_calling_bot_gate_ok')) {
    /**
     * Optional Cloudflare Turnstile / custom bot gate.
     * Pass via filter or POST cf-turnstile-response + HW_TURNSTILE_SECRET_KEY.
     *
     * @return array{ok:bool,message:string}
     */
    function hw_calling_bot_gate_ok($action, $user_id) {
        $user_id = absint($user_id);
        $action = sanitize_key((string) $action);
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- helper called after caller verifies nonce; token validated against Turnstile API.
        $token = isset($_POST['cf-turnstile-response'])
            ? sanitize_text_field(wp_unslash((string) $_POST['cf-turnstile-response']))
            : (isset($_POST['turnstile_token']) ? sanitize_text_field(wp_unslash((string) $_POST['turnstile_token'])) : '');
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $required = (bool) apply_filters('hw_calling_bot_gate_required', false, $action, $user_id);
        $secret = function_exists('hw_secret')
            ? hw_secret('HW_TURNSTILE_SECRET_KEY')
            : (defined('HW_TURNSTILE_SECRET_KEY') ? (string) HW_TURNSTILE_SECRET_KEY : '');
        if ($secret === '') {
            $secret = (string) apply_filters('hw_calling_turnstile_secret', '', $action);
        }

        if ($secret === '' && !$required) {
            return (array) apply_filters('hw_calling_bot_gate_ok', ['ok' => true, 'message' => ''], $action, $user_id, $token);
        }
        if ($token === '') {
            $fail = ['ok' => false, 'message' => __('Complete the bot check and try again.', 'default')];
            return (array) apply_filters('hw_calling_bot_gate_ok', $fail, $action, $user_id, $token);
        }
        if ($secret === '') {
            return (array) apply_filters('hw_calling_bot_gate_ok', ['ok' => true, 'message' => ''], $action, $user_id, $token);
        }

        $resp = wp_remote_post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
            'timeout' => 8,
            'body' => [
                'secret' => $secret,
                'response' => $token,
                'remoteip' => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR'])) : '',
            ],
        ]);
        if (is_wp_error($resp)) {
            $fail = ['ok' => false, 'message' => __('Bot check unavailable. Try again shortly.', 'default')];
            return (array) apply_filters('hw_calling_bot_gate_ok', $fail, $action, $user_id, $token);
        }
        $body = json_decode((string) wp_remote_retrieve_body($resp), true);
        $ok = is_array($body) && !empty($body['success']);
        $out = $ok
            ? ['ok' => true, 'message' => '']
            : ['ok' => false, 'message' => __('Bot check failed. Refresh and try again.', 'default')];
        return (array) apply_filters('hw_calling_bot_gate_ok', $out, $action, $user_id, $token);
    }
}

if (!function_exists('hw_calling_reciprocal_settle_blocked')) {
    /**
     * Dampen A↔B mutual peer settles within a rolling window.
     *
     * @return array{blocked:bool,message:string}
     */
    function hw_calling_reciprocal_settle_blocked($poster_id, $claimer_id) {
        global $wpdb;
        $poster_id = absint($poster_id);
        $claimer_id = absint($claimer_id);
        if ($poster_id <= 0 || $claimer_id <= 0 || $poster_id === $claimer_id) {
            return ['blocked' => false, 'message' => ''];
        }
        $max = (int) apply_filters('hw_calling_reciprocal_settle_max', 2, $poster_id, $claimer_id);
        $days = (int) apply_filters('hw_calling_reciprocal_settle_days', 14, $poster_id, $claimer_id);
        if ($max <= 0) {
            return ['blocked' => false, 'message' => ''];
        }
        $claims = hw_calling_store_table('hw_calling_claims');
        $callings = hw_calling_store_table('hw_callings');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $claims)) !== $claims) {
            return ['blocked' => false, 'message' => ''];
        }
        $since = gmdate('Y-m-d H:i:s', time() - max(1, $days) * DAY_IN_SECONDS);
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i cl
            INNER JOIN %i c ON c.id = cl.calling_id
            WHERE cl.status = 'verified'
              AND cl.settled_at IS NOT NULL
              AND cl.settled_at >= %s
              AND (
                (c.poster_id = %d AND cl.claimer_id = %d)
                OR (c.poster_id = %d AND cl.claimer_id = %d)
              )",
            $claims,
            $callings,
            $since,
            $poster_id,
            $claimer_id,
            $claimer_id,
            $poster_id
        ));
        if ($count >= $max) {
            return [
                'blocked' => true,
                'message' => __('Too many recent mutual Job Board payouts with this partner. Try again later.', 'default'),
            ];
        }
        return ['blocked' => false, 'message' => ''];
    }
}
