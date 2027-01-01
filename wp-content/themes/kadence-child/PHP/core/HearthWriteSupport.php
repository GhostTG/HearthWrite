<?php
/**
 * Dedicated Support & Report Center (/support/).
 *
 * Allows logged-in users and guests to report any content, user, DM,
 * copyright/DMCA violation, billing issue, or technical problem on HearthWrite.
 * Routes all submissions into the central hw_moderation_queue with urgent
 * email alerts for high-severity reports.
 *
 * Shortcode: [hearthwrite_support]
 * Route: /support/
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_support_categories')) {
    /**
     * Canonical support & report categories.
     *
     * @return array<string,array{label:string,hint:string,urgent:bool,require_target:bool}>
     */
    function hw_support_categories(): array {
        return [
            'story_content' => [
                'label' => __('Story or Chapter Policy Violation', 'default'),
                'hint' => __('Untagged mature content, prohibited material, or story/chapter guideline violations.', 'default'),
                'urgent' => false,
                'require_target' => true,
            ],
            'stolen_work' => [
                'label' => __('Copyright / Plagiarism / Stolen Work (DMCA)', 'default'),
                'hint' => __('Unauthorized re-uploads, plagiarism, or copyright infringement. Include a link to the original source.', 'default'),
                'urgent' => true,
                'require_target' => true,
            ],
            'harassment' => [
                'label' => __('Harassment, Hate Speech, or User Abuse', 'default'),
                'hint' => __('Targeted harassment, threats, doxxing, or abusive behavior on profiles, comments, or discussions.', 'default'),
                'urgent' => true,
                'require_target' => true,
            ],
            'review_spam' => [
                'label' => __('Review Manipulation or Spam', 'default'),
                'hint' => __('Review bombing, paid/solicited 5-star reviews, or automated spam accounts.', 'default'),
                'urgent' => false,
                'require_target' => true,
            ],
            'dm_abuse' => [
                'label' => __('Direct Message Abuse', 'default'),
                'hint' => __('Harassing, scam, or unsolicited spam direct messages.', 'default'),
                'urgent' => true,
                'require_target' => false,
            ],
            'billing_payout' => [
                'label' => __('Billing, Payments, Embers, or Payouts', 'default'),
                'hint' => __('Membership charges, tips, Ember top-ups, refunds, or Stripe Connect payout questions.', 'default'),
                'urgent' => true,
                'require_target' => false,
            ],
            'account_access' => [
                'label' => __('Account, Login, or Privacy Request', 'default'),
                'hint' => __('Account recovery, ban/mute appeals, or data/privacy requests.', 'default'),
                'urgent' => false,
                'require_target' => false,
            ],
            'bug_technical' => [
                'label' => __('Bug or Technical Issue', 'default'),
                'hint' => __('Broken pages, reader/PWA issues, or import problems.', 'default'),
                'urgent' => false,
                'require_target' => false,
            ],
            'other' => [
                'label' => __('Other Report or General Support', 'default'),
                'hint' => __('Anything else you need a moderator or support operator to review.', 'default'),
                'urgent' => false,
                'require_target' => false,
            ],
        ];
    }
}

if (!function_exists('hw_support_page_url')) {
    /**
     * Canonical URL for the Support & Report Center.
     *
     * @param array<string,string|int> $query
     */
    function hw_support_page_url(array $query = []): string {
        $base = function_exists('hw_get_page_url_by_path')
            ? (string) hw_get_page_url_by_path('support', '/support/')
            : home_url('/support/');
        return empty($query) ? $base : (string) add_query_arg($query, $base);
    }
}

if (!function_exists('hw_support_is_page')) {
    function hw_support_is_page(): bool {
        if (is_admin() || !is_page()) {
            return false;
        }
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return false;
        }
        return $post->post_name === 'support' || has_shortcode((string) $post->post_content, 'hearthwrite_support');
    }
}

if (!function_exists('hw_support_ensure_page')) {
    function hw_support_ensure_page(): void {
        if (!is_admin() && !(defined('WP_CLI') && WP_CLI)) {
            $flag = function_exists('hw_boot_flag_get')
                ? (string) hw_boot_flag_get('support_page_v', 'hw_support_page_v', '')
                : (string) get_option('hw_support_page_v', '');
            if ($flag === '1') {
                return;
            }
        }
        $existing = get_page_by_path('support');
        if (!$existing) {
            wp_insert_post([
                'post_title' => __('Support & Report Center', 'default'),
                'post_name' => 'support',
                'post_content' => '[hearthwrite_support]',
                'post_status' => 'publish',
                'post_type' => 'page',
            ]);
        }
        update_option('hw_support_page_v', '1', true);
        if (function_exists('hw_boot_flag_set')) {
            hw_boot_flag_set('support_page_v', '1');
        }
    }
}
add_action('init', 'hw_support_ensure_page', 34);

if (!function_exists('hw_support_body_class')) {
    /**
     * Add full-bleed Clay body class on /support/.
     *
     * @param string[] $classes
     * @return string[]
     */
    function hw_support_body_class(array $classes): array {
        if (hw_support_is_page()) {
            $classes[] = 'hw-support-page';
        }
        return $classes;
    }
}
add_filter('body_class', 'hw_support_body_class');

if (!function_exists('hw_support_enqueue_assets')) {
    function hw_support_enqueue_assets(): void {
        if (!hw_support_is_page()) {
            return;
        }
        if (function_exists('hw_enqueue_design_tokens')) {
            hw_enqueue_design_tokens();
        }
        $css_rel = 'CSS/HearthWriteSupport.css';
        $css_path = trailingslashit(get_stylesheet_directory()) . $css_rel;
        if (is_readable($css_path)) {
            $uri = function_exists('kchw_hw_child_asset_uri')
                ? kchw_hw_child_asset_uri($css_rel)
                : trailingslashit(get_stylesheet_directory_uri()) . $css_rel;
            $ver = function_exists('kchw_hw_child_asset_ver')
                ? kchw_hw_child_asset_ver($css_rel)
                : (string) filemtime($css_path);
            wp_enqueue_style('hw-support-style', $uri, ['hw-reader-palettes'], $ver);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_support_enqueue_assets', 25);

if (!function_exists('hw_support_generate_ticket_code')) {
    function hw_support_generate_ticket_code(): string {
        $rand = strtoupper(substr(wp_generate_password(6, false, false), 0, 6));
        return 'HW-' . gmdate('ymd') . '-' . $rand;
    }
}

if (!function_exists('hw_support_send_urgent_alert')) {
    /**
     * Send an immediate alert email to the site operator for urgent reports.
     *
     * @param array<string,mixed> $ticket
     */
    function hw_support_send_urgent_alert(array $ticket): void {
        $to = (string) apply_filters('hw_support_alert_email', (string) get_option('admin_email'));
        if ($to === '' || !is_email($to)) {
            return;
        }
        if (function_exists('hw_account_outbound_mail_configured') && !hw_account_outbound_mail_configured()) {
            return;
        }
        $code = (string) ($ticket['ticket_code'] ?? '');
        $cat = (string) ($ticket['category_label'] ?? '');
        $subject = sprintf('[HearthWrite Urgent Report %s] %s', $code, $cat);
        $lines = [
            'Ticket: ' . $code,
            'Category: ' . $cat,
            'Subject: ' . (string) ($ticket['subject'] ?? ''),
            'Target URL / User: ' . ((string) ($ticket['target_url'] ?? '') ?: '—'),
            'Evidence URL: ' . ((string) ($ticket['evidence_url'] ?? '') ?: '—'),
            'Contact Email: ' . ((string) ($ticket['contact_email'] ?? '') ?: '—'),
            'Reporter User ID: ' . (int) ($ticket['reporter_id'] ?? 0),
            '',
            'Details:',
            (string) ($ticket['details'] ?? ''),
            '',
            'Review in wp-admin: ' . admin_url('admin.php?page=hw-moderation&hw_type=support'),
        ];
        wp_mail($to, $subject, implode("\n", $lines));
    }
}

if (!function_exists('hw_support_handle_submit')) {
    function hw_support_handle_submit(): void {
        check_ajax_referer('hw_support_nonce', 'nonce');

        // Honeypot check for automated bots.
        $honeypot = isset($_POST['hw_support_website']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['hw_support_website']))) : '';
        if ($honeypot !== '') {
            wp_send_json_success([
                'ok' => true,
                'ticket_code' => hw_support_generate_ticket_code(),
                'message' => __('Your report has been received.', 'default'),
            ]);
        }

        $uid = get_current_user_id();
        $ip_raw = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR'])) : 'unknown';
        $ip_hash = substr(hash('sha256', $ip_raw . wp_salt('auth')), 0, 16);
        $rate_key = $uid > 0 ? 'hw_support_submit_u_' . $uid : 'hw_support_submit_ip_' . $ip_hash;

        if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow($rate_key, 5, 600)) {
            wp_send_json_error([
                'message' => __('You have submitted several reports recently. Please wait a few minutes before submitting another.', 'default'),
            ], 429);
        }

        $categories = hw_support_categories();
        $category = isset($_POST['category']) ? sanitize_key(wp_unslash((string) $_POST['category'])) : '';
        if (!isset($categories[$category])) {
            wp_send_json_error(['message' => __('Please choose a valid report category.', 'default')], 400);
        }
        $cat_cfg = $categories[$category];

        $subject = isset($_POST['subject']) ? sanitize_text_field(wp_unslash((string) $_POST['subject'])) : '';
        $subject = mb_substr(trim($subject), 0, 160);
        if (mb_strlen($subject) < 4) {
            wp_send_json_error(['message' => __('Please enter a short summary (at least 4 characters).', 'default')], 400);
        }

        $details = isset($_POST['details']) ? sanitize_textarea_field(wp_unslash((string) $_POST['details'])) : '';
        $details = mb_substr(trim($details), 0, 4000);
        if (mb_strlen($details) < 15) {
            wp_send_json_error(['message' => __('Please provide at least 15 characters of detail so our team can investigate.', 'default')], 400);
        }

        $target_raw = isset($_POST['target_url']) ? sanitize_text_field(wp_unslash((string) $_POST['target_url'])) : '';
        $target_raw = mb_substr(trim($target_raw), 0, 500);
        if (!empty($cat_cfg['require_target']) && $target_raw === '') {
            wp_send_json_error(['message' => __('Please include the story URL, profile link, or username you are reporting.', 'default')], 400);
        }
        $target_url = preg_match('/^https?:\/\//i', $target_raw) ? esc_url_raw($target_raw) : '';

        $evidence_raw = isset($_POST['evidence_url']) ? trim(esc_url_raw(wp_unslash((string) $_POST['evidence_url']))) : '';
        $evidence_url = mb_substr($evidence_raw, 0, 500);
        if ($category === 'stolen_work' && $evidence_url === '') {
            wp_send_json_error(['message' => __('For copyright or stolen work reports, please include a link to the original work.', 'default')], 400);
        }

        $contact_email = isset($_POST['contact_email']) ? sanitize_email(wp_unslash((string) $_POST['contact_email'])) : '';
        if ($contact_email === '' && $uid > 0) {
            $user = get_userdata($uid);
            if ($user && !empty($user->user_email)) {
                $contact_email = (string) $user->user_email;
            }
        }
        if ($uid <= 0 && ($contact_email === '' || !is_email($contact_email))) {
            wp_send_json_error(['message' => __('Please enter a valid contact email so we can follow up with you.', 'default')], 400);
        }

        $ref_hint = isset($_POST['content_ref']) ? sanitize_text_field(wp_unslash((string) $_POST['content_ref'])) : '';
        $ref_hint = mb_substr(trim($ref_hint), 0, 120);

        $ticket_code = hw_support_generate_ticket_code();
        $urgent = !empty($cat_cfg['urgent']);
        $reason_line = $cat_cfg['label'] . ': ' . $subject;

        $queue_id = 0;
        if (function_exists('hw_moderation_enqueue')) {
            $queue_id = (int) hw_moderation_enqueue([
                'source' => 'user_report',
                'content_type' => 'support',
                'content_ref' => 'support:' . $ticket_code,
                'subject_user_id' => 0,
                'reporter_user_id' => $uid,
                'weight' => $urgent ? 5 : 1,
                'reason' => mb_substr($reason_line, 0, 250),
                'preview' => [
                    'title' => sprintf('[%s] %s', $ticket_code, $subject),
                    'excerpt' => $details,
                    'url' => $target_url,
                ],
                'meta' => [
                    'ticket_code' => $ticket_code,
                    'category' => $category,
                    'category_label' => $cat_cfg['label'],
                    'urgent' => $urgent,
                    'target_raw' => $target_raw,
                    'target_url' => $target_url,
                    'evidence_url' => $evidence_url,
                    'contact_email' => $contact_email,
                    'content_ref_hint' => $ref_hint,
                    'details' => $details,
                    'reporter_ip_hash' => $ip_hash,
                ],
            ]);
        }

        if ($queue_id <= 0) {
            wp_send_json_error(['message' => __('Could not record your report right now. Please try again.', 'default')], 500);
        }

        if ($urgent) {
            hw_support_send_urgent_alert([
                'ticket_code' => $ticket_code,
                'category_label' => $cat_cfg['label'],
                'subject' => $subject,
                'target_url' => $target_raw,
                'evidence_url' => $evidence_url,
                'contact_email' => $contact_email,
                'reporter_id' => $uid,
                'details' => $details,
            ]);
        }

        wp_send_json_success([
            'ok' => true,
            'ticket_code' => $ticket_code,
            'queue_id' => $queue_id,
            'urgent' => $urgent,
            'message' => sprintf(
                /* translators: %s: ticket reference code */
                __('Report received. Your reference number is %s.', 'default'),
                $ticket_code
            ),
        ]);
    }
}
add_action('wp_ajax_hw_support_submit', 'hw_support_handle_submit');
add_action('wp_ajax_nopriv_hw_support_submit', 'hw_support_handle_submit');

if (!function_exists('hw_support_shortcode')) {
    /**
     * Render [hearthwrite_support] Support & Report Center.
     */
    function hw_support_shortcode(): string {
        $categories = hw_support_categories();
        $uid = get_current_user_id();
        $user = $uid > 0 ? get_userdata($uid) : null;
        $prefill_email = ($user && !empty($user->user_email)) ? (string) $user->user_email : '';

        // Optional deep-link prefills (e.g., /support/?category=stolen_work&url=...&ref=story:42).
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only form prefill parameters.
        $prefill_cat = isset($_GET['category']) ? sanitize_key(wp_unslash((string) $_GET['category'])) : '';
        $prefill_url = isset($_GET['url']) ? sanitize_text_field(wp_unslash((string) $_GET['url'])) : '';
        $prefill_ref = isset($_GET['ref']) ? sanitize_text_field(wp_unslash((string) $_GET['ref'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if (!isset($categories[$prefill_cat])) {
            $prefill_cat = 'story_content';
        }

        $nonce = wp_create_nonce('hw_support_nonce');
        $ajax_url = admin_url('admin-ajax.php');
        $guidebook_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('guidebook', '/guidebook/')
            : home_url('/guidebook/');
        $suggestions_url = function_exists('hw_suggestions_home_url')
            ? hw_suggestions_home_url()
            : home_url('/suggestions/');

        ob_start();
        ?>
        <div class="hw-support" data-hw-support-root data-ajax="<?php echo esc_url($ajax_url); ?>">
            <header class="hw-support__mast">
                <p class="hw-support__kicker"><?php esc_html_e('TRUST & SAFETY · SUPPORT', 'default'); ?></p>
                <h1 class="hw-support__title"><?php esc_html_e('Support & Report Center', 'default'); ?></h1>
                <p class="hw-support__lede">
                    <?php esc_html_e('Report any story, chapter, review, user, message, copyright issue, or technical problem on HearthWrite. Every submission goes directly to our moderation queue.', 'default'); ?>
                </p>
            </header>

            <div class="hw-support__grid">
                <section class="hw-support__card" aria-labelledby="hw-support-form-heading">
                    <div class="hw-support__card-head">
                        <h2 id="hw-support-form-heading" class="hw-support__card-title"><?php esc_html_e('Submit a report or request', 'default'); ?></h2>
                        <span class="hw-support__badge" data-hw-support-urgent-badge <?php echo empty($categories[$prefill_cat]['urgent']) ? 'hidden' : ''; ?>>
                            <?php esc_html_e('Priority alert', 'default'); ?>
                        </span>
                    </div>

                    <div class="hw-support__alert hw-support__alert--success" data-hw-support-success hidden role="status" aria-live="polite">
                        <strong data-hw-support-ticket></strong>
                        <p data-hw-support-success-msg></p>
                        <button type="button" class="hw-support__btn hw-support__btn--ghost" data-hw-support-reset>
                            <?php esc_html_e('Submit another report', 'default'); ?>
                        </button>
                    </div>

                    <div class="hw-support__alert hw-support__alert--error" data-hw-support-error hidden role="alert"></div>

                    <form class="hw-support__form" data-hw-support-form novalidate>
                        <input type="hidden" name="action" value="hw_support_submit">
                        <input type="hidden" name="nonce" value="<?php echo esc_attr($nonce); ?>">
                        <input type="hidden" name="content_ref" value="<?php echo esc_attr($prefill_ref); ?>">
                        <div class="hw-support__hp" aria-hidden="true">
                            <label for="hw-support-website"><?php esc_html_e('Website', 'default'); ?></label>
                            <input type="text" id="hw-support-website" name="hw_support_website" tabindex="-1" autocomplete="off">
                        </div>

                        <div class="hw-support__field">
                            <label class="hw-support__label" for="hw-support-category">
                                <?php esc_html_e('What are you reporting or asking about?', 'default'); ?>
                                <span class="hw-support__req" aria-hidden="true">*</span>
                            </label>
                            <select id="hw-support-category" name="category" class="hw-support__input hw-support__select" required data-hw-support-category>
                                <?php foreach ($categories as $key => $cfg): ?>
                                    <option
                                        value="<?php echo esc_attr($key); ?>"
                                        data-hint="<?php echo esc_attr($cfg['hint']); ?>"
                                        data-require-target="<?php echo !empty($cfg['require_target']) ? '1' : '0'; ?>"
                                        data-urgent="<?php echo !empty($cfg['urgent']) ? '1' : '0'; ?>"
                                        <?php selected($prefill_cat, $key); ?>
                                    >
                                        <?php echo esc_html($cfg['label']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="hw-support__hint" data-hw-support-cat-hint>
                                <?php echo esc_html($categories[$prefill_cat]['hint']); ?>
                            </p>
                        </div>

                        <div class="hw-support__field">
                            <label class="hw-support__label" for="hw-support-target">
                                <?php esc_html_e('Link to the page, story, review, or username', 'default'); ?>
                                <span class="hw-support__req" data-hw-support-target-req <?php echo empty($categories[$prefill_cat]['require_target']) ? 'hidden' : ''; ?> aria-hidden="true">*</span>
                            </label>
                            <input
                                type="text"
                                id="hw-support-target"
                                name="target_url"
                                class="hw-support__input"
                                value="<?php echo esc_attr($prefill_url); ?>"
                                placeholder="<?php esc_attr_e('https://hearthwrite.com/story/... or @username', 'default'); ?>"
                                maxlength="500"
                            >
                        </div>

                        <div class="hw-support__field" data-hw-support-evidence-wrap <?php echo $prefill_cat === 'stolen_work' ? '' : 'hidden'; ?>>
                            <label class="hw-support__label" for="hw-support-evidence">
                                <?php esc_html_e('Link to original work / proof of authorship', 'default'); ?>
                                <span class="hw-support__req" aria-hidden="true">*</span>
                            </label>
                            <input
                                type="url"
                                id="hw-support-evidence"
                                name="evidence_url"
                                class="hw-support__input"
                                placeholder="<?php esc_attr_e('https://...', 'default'); ?>"
                                maxlength="500"
                            >
                        </div>

                        <div class="hw-support__field">
                            <label class="hw-support__label" for="hw-support-subject">
                                <?php esc_html_e('Short summary', 'default'); ?>
                                <span class="hw-support__req" aria-hidden="true">*</span>
                            </label>
                            <input
                                type="text"
                                id="hw-support-subject"
                                name="subject"
                                class="hw-support__input"
                                placeholder="<?php esc_attr_e('Brief description of the issue', 'default'); ?>"
                                maxlength="160"
                                required
                            >
                        </div>

                        <div class="hw-support__field">
                            <label class="hw-support__label" for="hw-support-details">
                                <?php esc_html_e('Details', 'default'); ?>
                                <span class="hw-support__req" aria-hidden="true">*</span>
                            </label>
                            <textarea
                                id="hw-support-details"
                                name="details"
                                class="hw-support__input hw-support__textarea"
                                rows="6"
                                maxlength="4000"
                                required
                                placeholder="<?php esc_attr_e('Include what happened, chapter numbers or timestamps, and anything else that helps our moderators act quickly.', 'default'); ?>"
                            ></textarea>
                        </div>

                        <div class="hw-support__field">
                            <label class="hw-support__label" for="hw-support-email">
                                <?php esc_html_e('Contact email', 'default'); ?>
                                <?php if ($uid <= 0): ?>
                                    <span class="hw-support__req" aria-hidden="true">*</span>
                                <?php endif; ?>
                            </label>
                            <input
                                type="email"
                                id="hw-support-email"
                                name="contact_email"
                                class="hw-support__input"
                                value="<?php echo esc_attr($prefill_email); ?>"
                                placeholder="you@example.com"
                                <?php echo $uid <= 0 ? 'required' : ''; ?>
                            >
                            <p class="hw-support__hint">
                                <?php esc_html_e('Used only if our team needs to follow up or confirm resolution.', 'default'); ?>
                            </p>
                        </div>

                        <div class="hw-support__actions">
                            <button type="submit" class="hw-support__btn hw-support__btn--primary" data-hw-support-submit>
                                <?php esc_html_e('Submit Report', 'default'); ?>
                            </button>
                        </div>
                    </form>
                </section>

                <aside class="hw-support__rail">
                    <div class="hw-support__rail-card">
                        <h3 class="hw-support__rail-title"><?php esc_html_e('How reports are handled', 'default'); ?></h3>
                        <ul class="hw-support__list">
                            <li><?php esc_html_e('High-severity reports (copyright, harassment, DM abuse, billing) trigger immediate operator alerts.', 'default'); ?></li>
                            <li><?php esc_html_e('Every submission receives a reference ID and is tracked in our moderation audit log.', 'default'); ?></li>
                            <li><?php esc_html_e('You can also block any user from their profile to stop DMs, follows, and gifting immediately.', 'default'); ?></li>
                        </ul>
                    </div>

                    <div class="hw-support__rail-card">
                        <h3 class="hw-support__rail-title"><?php esc_html_e('Looking for something else?', 'default'); ?></h3>
                        <p class="hw-support__rail-copy">
                            <?php esc_html_e('Check the Guidebook for answers on publishing, rankings, and payouts, or share product ideas on the Suggestions board.', 'default'); ?>
                        </p>
                        <div class="hw-support__rail-links">
                            <a href="<?php echo esc_url($guidebook_url); ?>" class="hw-support__link"><?php esc_html_e('Open Guidebook →', 'default'); ?></a>
                            <a href="<?php echo esc_url($suggestions_url); ?>" class="hw-support__link"><?php esc_html_e('Feature Suggestions →', 'default'); ?></a>
                        </div>
                    </div>
                </aside>
            </div>
        </div>
        <script>
        (function () {
            var root = document.querySelector('[data-hw-support-root]');
            if (!root) return;
            var form = root.querySelector('[data-hw-support-form]');
            var catSel = root.querySelector('[data-hw-support-category]');
            var catHint = root.querySelector('[data-hw-support-cat-hint]');
            var targetReq = root.querySelector('[data-hw-support-target-req]');
            var urgentBadge = root.querySelector('[data-hw-support-urgent-badge]');
            var evidenceWrap = root.querySelector('[data-hw-support-evidence-wrap]');
            var errBox = root.querySelector('[data-hw-support-error]');
            var okBox = root.querySelector('[data-hw-support-success]');
            var ticketEl = root.querySelector('[data-hw-support-ticket]');
            var okMsgEl = root.querySelector('[data-hw-support-success-msg]');
            var submitBtn = root.querySelector('[data-hw-support-submit]');
            var resetBtn = root.querySelector('[data-hw-support-reset]');
            var ajaxUrl = root.getAttribute('data-ajax') || '';

            function syncCategory() {
                if (!catSel) return;
                var opt = catSel.options[catSel.selectedIndex];
                if (!opt) return;
                if (catHint) catHint.textContent = opt.getAttribute('data-hint') || '';
                if (targetReq) targetReq.hidden = opt.getAttribute('data-require-target') !== '1';
                if (urgentBadge) urgentBadge.hidden = opt.getAttribute('data-urgent') !== '1';
                if (evidenceWrap) evidenceWrap.hidden = catSel.value !== 'stolen_work';
            }

            if (catSel) {
                catSel.addEventListener('change', syncCategory);
                syncCategory();
            }

            if (resetBtn) {
                resetBtn.addEventListener('click', function () {
                    okBox.hidden = true;
                    errBox.hidden = true;
                    form.hidden = false;
                    form.reset();
                    syncCategory();
                });
            }

            if (form) {
                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    errBox.hidden = true;
                    okBox.hidden = true;
                    if (submitBtn) {
                        submitBtn.disabled = true;
                        submitBtn.textContent = 'Submitting...';
                    }
                    var fd = new FormData(form);
                    fetch(ajaxUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        body: fd
                    })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (data && data.success) {
                            var payload = data.data || {};
                            ticketEl.textContent = 'Reference: ' + (payload.ticket_code || '');
                            okMsgEl.textContent = payload.message || 'Your report has been received.';
                            okBox.hidden = false;
                            form.hidden = true;
                        } else {
                            var msg = (data && data.data && data.data.message) ? data.data.message : 'Could not submit report. Please check your entries and try again.';
                            errBox.textContent = msg;
                            errBox.hidden = false;
                        }
                    })
                    .catch(function () {
                        errBox.textContent = 'Network error. Please try again.';
                        errBox.hidden = false;
                    })
                    .finally(function () {
                        if (submitBtn) {
                            submitBtn.disabled = false;
                            submitBtn.textContent = 'Submit Report';
                        }
                    });
                });
            }
        })();
        </script>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_support', 'hw_support_shortcode');
