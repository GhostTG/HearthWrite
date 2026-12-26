<?php
/**
 * Split module from HearthWriteAffiliates.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_affiliate_update_profile_for_user')) {
    /** @return array{ok:bool,status_code:int,code?:string,message:string,state?:array<string,mixed>} */
    function hw_affiliate_update_profile_for_user(int $user_id, string $platform = '', string $channel_url = ''): array {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return ['ok' => false, 'status_code' => 401, 'code' => 'login_required', 'message' => __('Please sign in to continue.', 'default')];
        }
        $link = hw_affiliate_get_link_by_user($user_id);
        if ($link === null) {
            return ['ok' => false, 'status_code' => 404, 'code' => 'no_link', 'message' => __('Generate your affiliate link first.', 'default')];
        }
        if ($link['status'] !== 'active') {
            return ['ok' => false, 'status_code' => 403, 'code' => 'suspended', 'message' => __('Your affiliate link is currently suspended.', 'default')];
        }
        $plat_res = hw_affiliate_validate_platform($platform);
        if (empty($plat_res['ok'])) {
            return ['ok' => false, 'status_code' => 400, 'code' => 'invalid_platform', 'message' => __('Please choose a valid platform option.', 'default')];
        }
        $url_res = hw_affiliate_validate_channel_url($channel_url);
        if (empty($url_res['ok'])) {
            return ['ok' => false, 'status_code' => 400, 'code' => 'invalid_url', 'message' => __('Please enter a valid http(s) channel or site URL.', 'default')];
        }

        global $wpdb;
        $wpdb->query($wpdb->prepare(
            'UPDATE %i SET platform = %s, channel_url = %s, updated_at = %s WHERE id = %d AND user_id = %d',
            hw_affiliates_links_table(),
            $plat_res['platform'],
            $url_res['url'],
            gmdate('Y-m-d H:i:s'),
            $link['id'],
            $user_id
        ));

        return ['ok' => true, 'status_code' => 200, 'message' => __('Channel details saved.', 'default'), 'state' => hw_affiliate_get_dashboard_state($user_id)];
    }
}

if (!function_exists('hw_affiliate_request_payout_for_user')) {
    /** @return array{ok:bool,status_code:int,code?:string,message:string,transfer_id?:string,amount_cents?:int,state?:array<string,mixed>} */
    function hw_affiliate_request_payout_for_user(int $user_id): array {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return ['ok' => false, 'status_code' => 401, 'code' => 'login_required', 'message' => __('Please sign in to request a payout.', 'default')];
        }
        if (!hw_affiliates_tables_ready()) {
            return ['ok' => false, 'status_code' => 503, 'code' => 'tables_unavailable', 'message' => __('Affiliate payouts are temporarily unavailable.', 'default')];
        }

        global $wpdb;
        $lock_name = 'hw_aff_payout_' . $user_id;
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock_name)) !== 1) {
            return ['ok' => false, 'status_code' => 429, 'code' => 'lock_timeout', 'message' => __('Another payout request is already in progress. Please wait a moment.', 'default')];
        }

        $comms_table = hw_affiliates_commissions_table();
        $batch_ref = '';
        $release_reservation = static function (string $ref) use ($wpdb, $comms_table, $user_id): void {
            if ($ref !== '') {
                $wpdb->query($wpdb->prepare(
                    "UPDATE %i SET payout_ref = '' WHERE affiliate_user_id = %d AND status = 'payable' AND payout_ref = %s",
                    $comms_table,
                    $user_id,
                    $ref
                ));
            }
        };

        try {
            hw_affiliate_promote_mature_commissions($user_id);

            $link = hw_affiliate_get_link_by_user($user_id);
            if ($link === null) {
                return ['ok' => false, 'status_code' => 404, 'code' => 'no_link', 'message' => __('No affiliate link found for your account.', 'default')];
            }
            if ($link['status'] !== 'active') {
                return ['ok' => false, 'status_code' => 403, 'code' => 'suspended', 'message' => __('Payouts are disabled while your affiliate link is suspended.', 'default')];
            }

            $min_cents = hw_affiliate_payout_min_cents();
            $available_cents = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(commission_cents), 0) FROM %i WHERE affiliate_user_id = %d AND status = 'payable' AND payout_ref = ''",
                $comms_table,
                $user_id
            ));
            if ($available_cents < $min_cents) {
                return [
                    'ok' => false, 'status_code' => 400, 'code' => 'below_minimum',
                    'message' => sprintf(__('Minimum payout is %s in cleared payable balance.', 'default'), hw_affiliate_format_cents($min_cents)),
                ];
            }

            $connect = hw_affiliate_connect_summary($user_id);
            if (empty($connect['configured'])) {
                return [
                    'ok' => false, 'status_code' => 503, 'code' => 'connect_disabled',
                    'message' => __('Stripe Connect payouts are not configured in this environment yet. Your earned commissions remain tracked and ready once enabled.', 'default'),
                ];
            }
            if (empty($connect['payouts_enabled']) || $connect['account_id'] === '') {
                return ['ok' => false, 'status_code' => 400, 'code' => 'not_onboarded', 'message' => __('Finish Stripe Connect onboarding before requesting a payout.', 'default')];
            }

            $batch_ref = 'pending:aff:' . $user_id . ':' . gmdate('YmdHis') . ':' . bin2hex(random_bytes(4));
            $reserved_rows = $wpdb->query($wpdb->prepare(
                "UPDATE %i SET payout_ref = %s WHERE affiliate_user_id = %d AND status = 'payable' AND payout_ref = ''",
                $comms_table,
                $batch_ref,
                $user_id
            ));
            if ($reserved_rows === false || (int) $reserved_rows <= 0) {
                $batch_ref = '';
                return ['ok' => false, 'status_code' => 400, 'code' => 'below_minimum', 'message' => __('No eligible payable commissions were available to reserve.', 'default')];
            }

            $reserved_cents = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(commission_cents), 0) FROM %i WHERE affiliate_user_id = %d AND status = 'payable' AND payout_ref = %s",
                $comms_table,
                $user_id,
                $batch_ref
            ));
            if ($reserved_cents < $min_cents) {
                $release_reservation($batch_ref);
                $batch_ref = '';
                return [
                    'ok' => false, 'status_code' => 400, 'code' => 'below_minimum',
                    'message' => sprintf(__('Minimum payout is %s in cleared payable balance.', 'default'), hw_affiliate_format_cents($min_cents)),
                ];
            }

            $transfer_payload = [
                'amount' => $reserved_cents,
                'currency' => 'usd',
                'destination' => $connect['account_id'],
                'metadata' => [
                    'hw_kind' => 'affiliate_payout',
                    'user_id' => (string) $user_id,
                    'link_id' => (string) $link['id'],
                    'code' => $link['code'],
                    'batch_ref' => $batch_ref,
                ],
            ];

            $transfer = apply_filters('hw_affiliate_execute_stripe_transfer', null, $transfer_payload, $batch_ref);
            if (!is_array($transfer)) {
                $transfer = function_exists('hw_stripe_api_request')
                    ? hw_stripe_api_request('POST', 'transfers', $transfer_payload, $batch_ref)
                    : ['ok' => false, 'error' => 'stripe_unavailable', 'data' => []];
            }

            $transfer_id = sanitize_text_field((string) ($transfer['data']['id'] ?? ''));
            if (empty($transfer['ok']) || $transfer_id === '') {
                $release_reservation($batch_ref);
                $batch_ref = '';
                return ['ok' => false, 'status_code' => 502, 'code' => 'transfer_failed', 'message' => __('Stripe transfer could not be completed right now. Your payable balance has been restored.', 'default')];
            }

            $wpdb->query($wpdb->prepare(
                "UPDATE %i SET status = 'paid', paid_at = %s, payout_ref = %s WHERE affiliate_user_id = %d AND status = 'payable' AND payout_ref = %s",
                $comms_table,
                gmdate('Y-m-d H:i:s'),
                $transfer_id,
                $user_id,
                $batch_ref
            ));
            $batch_ref = '';

            return [
                'ok' => true,
                'status_code' => 200,
                'transfer_id' => $transfer_id,
                'amount_cents' => $reserved_cents,
                'message' => sprintf(__('Payout of %s initiated to your connected Stripe account.', 'default'), hw_affiliate_format_cents($reserved_cents)),
                'state' => hw_affiliate_get_dashboard_state($user_id),
            ];
        } catch (Throwable $e) {
            $release_reservation($batch_ref);
            $batch_ref = '';
            return ['ok' => false, 'status_code' => 500, 'code' => 'transfer_failed', 'message' => __('Could not complete payout right now. Please try again.', 'default')];
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
        }
    }
}

/* -------------------------------------------------------------------------
 * AJAX Endpoints (Logged-in ONLY, verified via hw_affiliate_self_nonce)
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_ajax_affiliate_create_link')) {
    function hw_ajax_affiliate_create_link(): void {
        if (!check_ajax_referer(HW_AFF_NONCE_ACTION, 'nonce', false)) {
            wp_send_json_error(['code' => 'bad_nonce', 'message' => __('Session expired. Please reload and try again.', 'default')], 403);
        }
        if (!is_user_logged_in()) {
            wp_send_json_error(['code' => 'login_required', 'message' => __('Please sign in to continue.', 'default')], 401);
        }
        $uid = get_current_user_id();
        if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('aff_create_' . $uid, 10, 300)) {
            wp_send_json_error(['code' => 'rate_limited', 'message' => __('Too many requests. Please try again shortly.', 'default')], 429);
        }

        $custom_code = isset($_POST['custom_code']) ? sanitize_text_field(wp_unslash((string) $_POST['custom_code'])) : '';
        $platform = isset($_POST['platform']) ? sanitize_text_field(wp_unslash((string) $_POST['platform'])) : '';
        $channel_url = isset($_POST['channel_url']) ? sanitize_text_field(wp_unslash((string) $_POST['channel_url'])) : '';

        $res = hw_affiliate_create_link_for_user($uid, $custom_code, $platform, $channel_url);
        if (empty($res['ok'])) {
            $payload = ['code' => (string) ($res['code'] ?? 'create_failed'), 'message' => (string) ($res['message'] ?? __('Could not create affiliate link.', 'default'))];
            if (isset($res['state'])) {
                $payload['state'] = $res['state'];
            }
            wp_send_json_error($payload, (int) ($res['status_code'] ?? 400));
        }
        wp_send_json_success(['created' => !empty($res['created']), 'message' => (string) $res['message'], 'state' => $res['state'] ?? hw_affiliate_get_dashboard_state($uid)]);
    }
}
add_action('wp_ajax_hw_affiliate_create_link', 'hw_ajax_affiliate_create_link');

if (!function_exists('hw_ajax_affiliate_update_profile')) {
    function hw_ajax_affiliate_update_profile(): void {
        if (!check_ajax_referer(HW_AFF_NONCE_ACTION, 'nonce', false)) {
            wp_send_json_error(['code' => 'bad_nonce', 'message' => __('Session expired. Please reload and try again.', 'default')], 403);
        }
        if (!is_user_logged_in()) {
            wp_send_json_error(['code' => 'login_required', 'message' => __('Please sign in to continue.', 'default')], 401);
        }
        $uid = get_current_user_id();
        $platform = isset($_POST['platform']) ? sanitize_text_field(wp_unslash((string) $_POST['platform'])) : '';
        $channel_url = isset($_POST['channel_url']) ? sanitize_text_field(wp_unslash((string) $_POST['channel_url'])) : '';

        $res = hw_affiliate_update_profile_for_user($uid, $platform, $channel_url);
        if (empty($res['ok'])) {
            wp_send_json_error(['code' => (string) ($res['code'] ?? 'update_failed'), 'message' => (string) ($res['message'] ?? __('Could not save channel details.', 'default'))], (int) ($res['status_code'] ?? 400));
        }
        wp_send_json_success(['message' => (string) $res['message'], 'state' => $res['state'] ?? hw_affiliate_get_dashboard_state($uid)]);
    }
}
add_action('wp_ajax_hw_affiliate_update_profile', 'hw_ajax_affiliate_update_profile');

if (!function_exists('hw_ajax_affiliate_connect_stripe')) {
    function hw_ajax_affiliate_connect_stripe(): void {
        if (!check_ajax_referer(HW_AFF_NONCE_ACTION, 'nonce', false)) {
            wp_send_json_error(['code' => 'bad_nonce', 'message' => __('Session expired. Please reload and try again.', 'default')], 403);
        }
        if (!is_user_logged_in()) {
            wp_send_json_error(['code' => 'login_required', 'message' => __('Please sign in to continue.', 'default')], 401);
        }
        $uid = get_current_user_id();
        $link = hw_affiliate_get_link_by_user($uid);
        if ($link === null) {
            wp_send_json_error(['code' => 'no_link', 'message' => __('Generate your affiliate link first.', 'default')], 404);
        }
        if ($link['status'] !== 'active') {
            wp_send_json_error(['code' => 'suspended', 'message' => __('Your affiliate link is currently suspended.', 'default')], 403);
        }
        if (!function_exists('hw_stripe_connect_configured') || !hw_stripe_connect_configured() || !function_exists('hw_stripe_connect_onboard_link')) {
            wp_send_json_error(['code' => 'connect_disabled', 'message' => __('Stripe Connect payouts are not configured in this environment yet. Your earned commissions remain tracked and ready once enabled.', 'default')], 503);
        }
        $res = hw_stripe_connect_onboard_link($uid, home_url('/affiliates/#affiliate-hub'));
        if (empty($res['ok']) || empty($res['url'])) {
            $code = ((string) ($res['error'] ?? '')) === 'connect_disabled' ? 'connect_disabled' : 'link_failed';
            wp_send_json_error([
                'code' => $code,
                'message' => $code === 'connect_disabled'
                    ? __('Stripe Connect payouts are not configured in this environment yet.', 'default')
                    : __('Could not start Stripe Connect onboarding right now. Please try again.', 'default'),
            ], $code === 'connect_disabled' ? 503 : 502);
        }
        wp_send_json_success(['url' => esc_url_raw((string) $res['url']), 'message' => __('Redirecting to Stripe Connect onboarding...', 'default')]);
    }
}
add_action('wp_ajax_hw_affiliate_connect_stripe', 'hw_ajax_affiliate_connect_stripe');

if (!function_exists('hw_ajax_affiliate_request_payout')) {
    function hw_ajax_affiliate_request_payout(): void {
        if (!check_ajax_referer(HW_AFF_NONCE_ACTION, 'nonce', false)) {
            wp_send_json_error(['code' => 'bad_nonce', 'message' => __('Session expired. Please reload and try again.', 'default')], 403);
        }
        if (!is_user_logged_in()) {
            wp_send_json_error(['code' => 'login_required', 'message' => __('Please sign in to continue.', 'default')], 401);
        }
        $uid = get_current_user_id();
        if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('aff_payout_' . $uid, 3, 300)) {
            wp_send_json_error(['code' => 'rate_limited', 'message' => __('Too many payout requests. Please try again shortly.', 'default')], 429);
        }
        $res = hw_affiliate_request_payout_for_user($uid);
        if (empty($res['ok'])) {
            wp_send_json_error(['code' => (string) ($res['code'] ?? 'payout_failed'), 'message' => (string) ($res['message'] ?? __('Payout could not be completed.', 'default'))], (int) ($res['status_code'] ?? 400));
        }
        wp_send_json_success([
            'transfer_id' => (string) ($res['transfer_id'] ?? ''),
            'amount_cents' => (int) ($res['amount_cents'] ?? 0),
            'message' => (string) $res['message'],
            'state' => $res['state'] ?? hw_affiliate_get_dashboard_state($uid),
        ]);
    }
}
add_action('wp_ajax_hw_affiliate_request_payout', 'hw_ajax_affiliate_request_payout');

/* -------------------------------------------------------------------------
 * WP Admin Affiliates Manager (manage_options + WP Nonces)
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_affiliates_admin_menu')) {
    function hw_affiliates_admin_menu(): void {
        add_menu_page(
            __('HearthWrite Affiliates', 'default'),
            __('Affiliates', 'default'),
            'manage_options',
            'hw-affiliates',
            'hw_affiliates_admin_render_page',
            'dashicons-megaphone',
            58
        );
    }
}
add_action('admin_menu', 'hw_affiliates_admin_menu');

if (!function_exists('hw_affiliates_admin_toggle_tier')) {
    function hw_affiliates_admin_toggle_tier(int $link_id): ?string {
        $link = hw_affiliate_get_link_by_id($link_id);
        if ($link === null) {
            return null;
        }
        $next_tier = $link['tier'] === 'partner' ? 'standard' : 'partner';
        global $wpdb;
        $wpdb->query($wpdb->prepare('UPDATE %i SET tier = %s, updated_at = %s WHERE id = %d', hw_affiliates_links_table(), $next_tier, gmdate('Y-m-d H:i:s'), $link['id']));
        update_user_meta($link['user_id'], '_hw_aff_tier_pinned', $next_tier);
        return $next_tier;
    }
}

if (!function_exists('hw_affiliates_admin_toggle_status')) {
    function hw_affiliates_admin_toggle_status(int $link_id): ?string {
        $link = hw_affiliate_get_link_by_id($link_id);
        if ($link === null) {
            return null;
        }
        $next_status = $link['status'] === 'active' ? 'suspended' : 'active';
        global $wpdb;
        $wpdb->query($wpdb->prepare('UPDATE %i SET status = %s, updated_at = %s WHERE id = %d', hw_affiliates_links_table(), $next_status, gmdate('Y-m-d H:i:s'), $link['id']));
        return $next_status;
    }
}

if (!function_exists('hw_affiliates_admin_handle_post')) {
    function hw_affiliates_admin_handle_post(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage affiliates.', 'default'), 403);
        }
        check_admin_referer('hw_affiliates_admin_action', '_wpnonce');

        $op = isset($_POST['hw_aff_op']) ? sanitize_key(wp_unslash((string) $_POST['hw_aff_op'])) : '';
        $link_id = isset($_POST['link_id']) ? absint($_POST['link_id']) : 0;
        $notice = 'unknown';

        if ($op === 'toggle_tier' && $link_id > 0) {
            $next = hw_affiliates_admin_toggle_tier($link_id);
            $notice = $next !== null ? ('tier_' . $next) : 'not_found';
        } elseif ($op === 'toggle_status' && $link_id > 0) {
            $next = hw_affiliates_admin_toggle_status($link_id);
            $notice = $next !== null ? ('status_' . $next) : 'not_found';
        } elseif ($op === 'promote_mature') {
            $notice = 'promoted_' . max(0, hw_affiliate_promote_mature_commissions(0));
        }

        wp_safe_redirect(add_query_arg(['page' => 'hw-affiliates', 'hw_aff_notice' => $notice], admin_url('admin.php')));
        exit;
    }
}
add_action('admin_post_hw_affiliates_admin_action', 'hw_affiliates_admin_handle_post');

if (!function_exists('hw_affiliates_admin_render_page')) {
    function hw_affiliates_admin_render_page(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to view this page.', 'default'), 403);
        }

        $tables_ok = hw_affiliates_tables_ready(true);
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only admin filter & notice query params
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash((string) $_GET['s'])) : '';
        $filter_status = isset($_GET['status']) ? sanitize_key(wp_unslash((string) $_GET['status'])) : '';
        $filter_tier = isset($_GET['tier']) ? sanitize_key(wp_unslash((string) $_GET['tier'])) : '';
        $notice = isset($_GET['hw_aff_notice']) ? sanitize_key(wp_unslash((string) $_GET['hw_aff_notice'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $links = [];
        $totals_by_user = [];
        $summary = ['total' => 0, 'active' => 0, 'partner' => 0, 'clicks' => 0, 'signups' => 0, 'conversions' => 0, 'pending_cents' => 0, 'payable_cents' => 0, 'paid_cents' => 0];

        if ($tables_ok) {
            global $wpdb;
            $links_table = hw_affiliates_links_table();
            $where = ['1=1'];
            $params = [$links_table];
            if (in_array($filter_status, ['active', 'suspended'], true)) {
                $where[] = 'status = %s';
                $params[] = $filter_status;
            }
            if (in_array($filter_tier, ['standard', 'partner'], true)) {
                $where[] = 'tier = %s';
                $params[] = $filter_tier;
            }
            if ($search !== '') {
                $like = '%' . $wpdb->esc_like($search) . '%';
                $where[] = '(code LIKE %s OR platform LIKE %s OR channel_url LIKE %s)';
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }
            $where_sql = implode(' AND ', $where);
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- static allowlisted filter fragments bound via $params
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, user_id, code, status, tier, platform, channel_url, clicks_count, signups_count, conversions_count, created_at, updated_at
                     FROM %i WHERE {$where_sql} ORDER BY conversions_count DESC, created_at DESC LIMIT 200",
                    $params
                ),
                ARRAY_A
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            foreach ((array) $rows as $row) {
                $cast = hw_affiliate_cast_link_row($row);
                if ($cast !== null) {
                    $links[] = $cast;
                }
            }

            $agg_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT affiliate_user_id, status, COALESCE(SUM(commission_cents), 0) AS total_cents
                 FROM %i WHERE status IN ('pending', 'payable', 'paid') GROUP BY affiliate_user_id, status",
                hw_affiliates_commissions_table()
            ), ARRAY_A);
            foreach ((array) $agg_rows as $ar) {
                $auid = (int) ($ar['affiliate_user_id'] ?? 0);
                $st = (string) ($ar['status'] ?? '');
                if (!isset($totals_by_user[$auid])) {
                    $totals_by_user[$auid] = ['pending_cents' => 0, 'payable_cents' => 0, 'paid_cents' => 0];
                }
                if (isset($totals_by_user[$auid][$st . '_cents'])) {
                    $totals_by_user[$auid][$st . '_cents'] = max(0, (int) ($ar['total_cents'] ?? 0));
                }
            }

            foreach ($links as $l) {
                $summary['total']++;
                $summary['active'] += $l['status'] === 'active' ? 1 : 0;
                $summary['partner'] += $l['tier'] === 'partner' ? 1 : 0;
                $summary['clicks'] += $l['clicks_count'];
                $summary['signups'] += $l['signups_count'];
                $summary['conversions'] += $l['conversions_count'];
                $u_tot = $totals_by_user[$l['user_id']] ?? ['pending_cents' => 0, 'payable_cents' => 0, 'paid_cents' => 0];
                $summary['pending_cents'] += $u_tot['pending_cents'];
                $summary['payable_cents'] += $u_tot['payable_cents'];
                $summary['paid_cents'] += $u_tot['paid_cents'];
            }
        }

        $action_url = admin_url('admin-post.php');
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e('HearthWrite Affiliates', 'default'); ?></h1>
            <form method="post" action="<?php echo esc_url($action_url); ?>" style="display:inline-block;margin-left:12px;">
                <?php wp_nonce_field('hw_affiliates_admin_action', '_wpnonce'); ?>
                <input type="hidden" name="action" value="hw_affiliates_admin_action" />
                <input type="hidden" name="hw_aff_op" value="promote_mature" />
                <button type="submit" class="page-title-action"><?php esc_html_e('Mature Cleared Commissions (30d)', 'default'); ?></button>
            </form>
            <hr class="wp-header-end" />

            <?php if ($notice !== '') : ?>
                <div class="notice notice-success is-dismissible"><p><?php
                if ($notice === 'tier_partner') {
                    esc_html_e('Affiliate promoted to Partner tier (25% / 30%).', 'default');
                } elseif ($notice === 'tier_standard') {
                    esc_html_e('Affiliate set to Standard tier (20% / 25%) and pinned.', 'default');
                } elseif ($notice === 'status_suspended') {
                    esc_html_e('Affiliate link suspended. Tracking and payouts are disabled.', 'default');
                } elseif ($notice === 'status_active') {
                    esc_html_e('Affiliate link reactivated.', 'default');
                } elseif (strpos($notice, 'promoted_') === 0) {
                    echo esc_html(sprintf(__('Matured %d commission row(s) to payable.', 'default'), (int) substr($notice, 9)));
                } else {
                    esc_html_e('Affiliate record updated.', 'default');
                }
                ?></p></div>
            <?php endif; ?>

            <div style="display:flex;flex-wrap:wrap;gap:12px;margin:16px 0;">
                <div class="card" style="margin:0;padding:12px 16px;min-width:140px;"><strong><?php esc_html_e('Affiliates', 'default'); ?></strong><div style="font-size:20px;margin-top:4px;"><?php echo esc_html((string) $summary['total']); ?> <small>(<?php echo esc_html((string) $summary['partner']); ?> Partner)</small></div></div>
                <div class="card" style="margin:0;padding:12px 16px;min-width:140px;"><strong><?php esc_html_e('Clicks / Signups / Conv.', 'default'); ?></strong><div style="font-size:20px;margin-top:4px;"><?php echo esc_html(sprintf('%d / %d / %d', $summary['clicks'], $summary['signups'], $summary['conversions'])); ?></div></div>
                <div class="card" style="margin:0;padding:12px 16px;min-width:140px;"><strong><?php esc_html_e('Pending (30d Hold)', 'default'); ?></strong><div style="font-size:20px;margin-top:4px;"><?php echo esc_html(hw_affiliate_format_cents($summary['pending_cents'])); ?></div></div>
                <div class="card" style="margin:0;padding:12px 16px;min-width:140px;"><strong><?php esc_html_e('Payable', 'default'); ?></strong><div style="font-size:20px;margin-top:4px;"><?php echo esc_html(hw_affiliate_format_cents($summary['payable_cents'])); ?></div></div>
                <div class="card" style="margin:0;padding:12px 16px;min-width:140px;"><strong><?php esc_html_e('Total Paid', 'default'); ?></strong><div style="font-size:20px;margin-top:4px;"><?php echo esc_html(hw_affiliate_format_cents($summary['paid_cents'])); ?></div></div>
            </div>

            <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" style="margin-bottom:14px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                <input type="hidden" name="page" value="hw-affiliates" />
                <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Filter by code, platform, or URL...', 'default'); ?>" />
                <select name="status">
                    <option value=""><?php esc_html_e('All statuses', 'default'); ?></option>
                    <option value="active" <?php selected($filter_status, 'active'); ?>><?php esc_html_e('Active', 'default'); ?></option>
                    <option value="suspended" <?php selected($filter_status, 'suspended'); ?>><?php esc_html_e('Suspended', 'default'); ?></option>
                </select>
                <select name="tier">
                    <option value=""><?php esc_html_e('All tiers', 'default'); ?></option>
                    <option value="standard" <?php selected($filter_tier, 'standard'); ?>><?php esc_html_e('Standard (20%/25%)', 'default'); ?></option>
                    <option value="partner" <?php selected($filter_tier, 'partner'); ?>><?php esc_html_e('Partner (25%/30%)', 'default'); ?></option>
                </select>
                <button type="submit" class="button"><?php esc_html_e('Filter', 'default'); ?></button>
            </form>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e('Code', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('User', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('Platform / URL', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('Clicks', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('Signups', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('Conv.', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('Pending / Payable / Paid', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('Tier', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('Status', 'default'); ?></th>
                        <th scope="col"><?php esc_html_e('Actions', 'default'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($links === []) : ?>
                        <tr><td colspan="10"><?php esc_html_e('No affiliate links found yet.', 'default'); ?></td></tr>
                    <?php else : ?>
                        <?php foreach ($links as $l) :
                            $u = get_userdata($l['user_id']);
                            $u_name = $u ? (string) ($u->display_name ?: $u->user_login) : ('#' . $l['user_id']);
                            $u_email = $u ? (string) $u->user_email : '';
                            $t = $totals_by_user[$l['user_id']] ?? ['pending_cents' => 0, 'payable_cents' => 0, 'paid_cents' => 0];
                            ?>
                            <tr>
                                <td><strong><code><?php echo esc_html($l['code']); ?></code></strong><br /><small><a href="<?php echo esc_url(hw_affiliate_build_url($l['code'], '/')); ?>" target="_blank" rel="noopener noreferrer">?ref=<?php echo esc_html($l['code']); ?></a></small></td>
                                <td><strong><?php echo esc_html($u_name); ?></strong><?php if ($u_email !== '') : ?><br /><small><?php echo esc_html($u_email); ?></small><?php endif; ?></td>
                                <td>
                                    <?php if ($l['platform'] !== '') : ?><div><?php echo esc_html($l['platform']); ?></div><?php endif; ?>
                                    <?php if ($l['channel_url'] !== '') : ?><a href="<?php echo esc_url($l['channel_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($l['channel_url']); ?></a><?php elseif ($l['platform'] === '') : ?><span>—</span><?php endif; ?>
                                </td>
                                <td><?php echo esc_html(number_format_i18n($l['clicks_count'])); ?></td>
                                <td><?php echo esc_html(number_format_i18n($l['signups_count'])); ?></td>
                                <td><?php echo esc_html(number_format_i18n($l['conversions_count'])); ?></td>
                                <td><?php echo esc_html(hw_affiliate_format_cents($t['pending_cents'])); ?> / <strong><?php echo esc_html(hw_affiliate_format_cents($t['payable_cents'])); ?></strong> / <?php echo esc_html(hw_affiliate_format_cents($t['paid_cents'])); ?></td>
                                <td><?php echo $l['tier'] === 'partner' ? esc_html__('Partner (25%/30%)', 'default') : esc_html__('Standard (20%/25%)', 'default'); ?></td>
                                <td><?php echo $l['status'] === 'active' ? esc_html__('Active', 'default') : esc_html__('Suspended', 'default'); ?></td>
                                <td>
                                    <form method="post" action="<?php echo esc_url($action_url); ?>" style="display:inline-block;margin:0 4px 4px 0;">
                                        <?php wp_nonce_field('hw_affiliates_admin_action', '_wpnonce'); ?>
                                        <input type="hidden" name="action" value="hw_affiliates_admin_action" />
                                        <input type="hidden" name="hw_aff_op" value="toggle_tier" />
                                        <input type="hidden" name="link_id" value="<?php echo esc_attr((string) $l['id']); ?>" />
                                        <button type="submit" class="button button-small"><?php echo $l['tier'] === 'partner' ? esc_html__('Set Standard', 'default') : esc_html__('Promote Partner', 'default'); ?></button>
                                    </form>
                                    <form method="post" action="<?php echo esc_url($action_url); ?>" style="display:inline-block;margin:0;">
                                        <?php wp_nonce_field('hw_affiliates_admin_action', '_wpnonce'); ?>
                                        <input type="hidden" name="action" value="hw_affiliates_admin_action" />
                                        <input type="hidden" name="hw_aff_op" value="toggle_status" />
                                        <input type="hidden" name="link_id" value="<?php echo esc_attr((string) $l['id']); ?>" />
                                        <button type="submit" class="button button-small"><?php echo $l['status'] === 'active' ? esc_html__('Suspend', 'default') : esc_html__('Reactivate', 'default'); ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}

