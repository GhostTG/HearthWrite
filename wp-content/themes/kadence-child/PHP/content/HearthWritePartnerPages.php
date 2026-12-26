<?php
/**
 * Partner & Marketing Pages:
 *  - Founding Authors (/founding-authors/, [hearthwrite_founding_authors])
 *  - Affiliates & Creator Marketing Kit (/affiliates/, [hearthwrite_affiliates])
 *
 * Includes private WP Admin CPT (hw_affiliate_app) and hardened AJAX submission
 * endpoint (hw_affiliate_apply) for affiliate partner applications.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_partner_register_cpt')) {
    /**
     * Private WP Admin inbox for Affiliate Partner applications.
     */
    function hw_partner_register_cpt() {
        register_post_type('hw_affiliate_app', [
            'labels' => [
                'name' => __('Affiliate Applications', 'default'),
                'singular_name' => __('Affiliate Application', 'default'),
                'menu_name' => __('Affiliate Apps', 'default'),
                'not_found' => __('No affiliate applications yet.', 'default'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => true,
            'menu_icon' => 'dashicons-megaphone',
            'capability_type' => 'post',
            'map_meta_cap' => true,
            'supports' => ['title', 'editor', 'custom-fields'],
        ]);
    }
}
add_action('init', 'hw_partner_register_cpt', 9);

if (!function_exists('hw_partner_admin_columns')) {
    function hw_partner_admin_columns($cols) {
        return [
            'cb' => $cols['cb'] ?? '<input type="checkbox" />',
            'title' => __('Applicant', 'default'),
            'hw_aff_platform' => __('Platform', 'default'),
            'hw_aff_audience' => __('Audience', 'default'),
            'hw_aff_url' => __('Channel URL', 'default'),
            'hw_aff_email' => __('Email', 'default'),
            'date' => __('Submitted', 'default'),
        ];
    }
    add_filter('manage_hw_affiliate_app_posts_columns', 'hw_partner_admin_columns');

    function hw_partner_admin_column_content($col, $post_id) {
        if ($col === 'hw_aff_platform') {
            echo esc_html((string) get_post_meta($post_id, '_hw_aff_platform', true));
        } elseif ($col === 'hw_aff_audience') {
            echo esc_html((string) get_post_meta($post_id, '_hw_aff_audience', true));
        } elseif ($col === 'hw_aff_url') {
            $u = (string) get_post_meta($post_id, '_hw_aff_url', true);
            if ($u !== '') {
                echo '<a href="' . esc_url($u) . '" target="_blank" rel="noopener noreferrer">' . esc_html($u) . '</a>';
            }
        } elseif ($col === 'hw_aff_email') {
            $e = (string) get_post_meta($post_id, '_hw_aff_email', true);
            if ($e !== '') {
                echo '<a href="mailto:' . esc_attr($e) . '">' . esc_html($e) . '</a>';
            }
        }
    }
    add_action('manage_hw_affiliate_app_posts_custom_column', 'hw_partner_admin_column_content', 10, 2);
}

if (!function_exists('hw_partner_is_page')) {
    /**
     * Detect whether the current singular page is Founding Authors or Affiliates.
     *
     * @param string $which 'any' | 'founding' | 'affiliates'
     * @return bool
     */
    function hw_partner_is_page($which = 'any') {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return false;
        }
        $slug = (string) $post->post_name;
        $content = (string) $post->post_content;
        $is_founding = ($slug === 'founding-authors' || has_shortcode($content, 'hearthwrite_founding_authors'));
        $is_affiliates = ($slug === 'affiliates' || has_shortcode($content, 'hearthwrite_affiliates'));
        if ($which === 'founding') {
            return $is_founding;
        }
        if ($which === 'affiliates') {
            return $is_affiliates;
        }
        return $is_founding || $is_affiliates;
    }
}

if (!function_exists('hw_partner_ensure_pages')) {
    /**
     * Auto-provision /founding-authors/ and /affiliates/ pages cleanly.
     */
    function hw_partner_ensure_pages() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $ver = 'hw-partner-pages-v1';
        if (get_option('hw_partner_pages_v') === $ver) {
            return;
        }

        $defs = [
            'founding-authors' => [
                'title' => 'Founding Authors',
                'shortcode' => '[hearthwrite_founding_authors]',
                'tag' => 'hearthwrite_founding_authors',
            ],
            'affiliates' => [
                'title' => 'Affiliates',
                'shortcode' => '[hearthwrite_affiliates]',
                'tag' => 'hearthwrite_affiliates',
            ],
        ];

        $all_ok = true;
        foreach ($defs as $slug => $def) {
            $existing = get_page_by_path($slug, OBJECT, 'page');
            if ($existing instanceof WP_Post) {
                $needs_update = ($existing->post_status !== 'publish') || !has_shortcode((string) $existing->post_content, $def['tag']);
                if ($needs_update) {
                    wp_update_post([
                        'ID' => $existing->ID,
                        'post_title' => $def['title'],
                        'post_status' => 'publish',
                        'post_content' => $def['shortcode'],
                    ]);
                }
                continue;
            }
            $created = wp_insert_post([
                'post_title' => $def['title'],
                'post_name' => $slug,
                'post_status' => 'publish',
                'post_type' => 'page',
                'post_content' => $def['shortcode'],
            ], true);
            if (is_wp_error($created) || !$created) {
                $all_ok = false;
            }
        }

        if ($all_ok) {
            update_option('hw_partner_pages_v', $ver, false);
        }
    }
}
add_action('init', 'hw_partner_ensure_pages', 14);

if (!function_exists('hw_partner_body_class')) {
    function hw_partner_body_class($classes) {
        if (hw_partner_is_page('any')) {
            $classes[] = 'hw-partner-page';
        }
        if (hw_partner_is_page('founding')) {
            $classes[] = 'hw-founding-authors-page';
        }
        if (hw_partner_is_page('affiliates')) {
            $classes[] = 'hw-affiliates-page';
        }
        return $classes;
    }
}
add_filter('body_class', 'hw_partner_body_class', 25);

if (!function_exists('hw_partner_enqueue_assets')) {
    function hw_partner_enqueue_assets() {
        if (is_admin() || !hw_partner_is_page('any')) {
            return;
        }
        $dir = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $deps = [];
        $fe = $dir . 'CSS/HearthWriteFrontendTokens.css';
        if (is_readable($fe)) {
            wp_enqueue_style('kchw-hw-frontend-tokens', $uri . 'CSS/HearthWriteFrontendTokens.css', [], (string) filemtime($fe));
            $deps[] = 'kchw-hw-frontend-tokens';
        }
        $arch = $dir . 'assets/cosmetics/archetypes.css';
        if (is_readable($arch)) {
            wp_enqueue_style('hw-cosmetics-archetypes', $uri . 'assets/cosmetics/archetypes.css', $deps, (string) filemtime($arch));
            $deps[] = 'hw-cosmetics-archetypes';
        }
        $css = $dir . 'CSS/HearthWritePartnerPages.css';
        if (is_readable($css)) {
            wp_enqueue_style('hw-partner-pages', $uri . 'CSS/HearthWritePartnerPages.css', $deps, (string) filemtime($css));
        }
        $js = $dir . 'JS/HearthWritePartnerPages.js';
        if (is_readable($js)) {
            wp_enqueue_script('hw-partner-pages', $uri . 'JS/HearthWritePartnerPages.js', [], (string) filemtime($js), true);
            wp_localize_script('hw-partner-pages', 'hwPartner', [
                'ajax' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('hw_affiliate_apply_nonce'),
                'i18n' => [
                    'copied' => __('Copied', 'default'),
                    'copy' => __('Copy', 'default'),
                    'copyAll' => __('Copy all talking points', 'default'),
                    'copiedAll' => __('All talking points copied', 'default'),
                    'submitting' => __('Submitting...', 'default'),
                    'submit' => __('Submit Application', 'default'),
                    'errGeneric' => __('Something went wrong. Please try again.', 'default'),
                ],
            ]);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_partner_enqueue_assets', 42);

if (!function_exists('hw_partner_format_bytes')) {
    function hw_partner_format_bytes($bytes) {
        $b = (float) $bytes;
        if ($b <= 0) {
            return '';
        }
        if ($b >= 1048576) {
            return number_format($b / 1048576, 1) . ' MB';
        }
        return number_format($b / 1024, 0) . ' KB';
    }
}

if (!function_exists('hw_partner_studio_cta_url')) {
    function hw_partner_studio_cta_url() {
        $studio = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('studio', '/studio/')
            : home_url('/studio/');
        if (is_user_logged_in()) {
            return $studio;
        }
        $reg = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('register', '/register/')
            : wp_registration_url();
        return add_query_arg('redirect_to', rawurlencode($studio), $reg);
    }
}

if (!function_exists('hw_ajax_affiliate_apply')) {
    /**
     * Hardened AJAX handler for Affiliate Partner applications.
     */
    function hw_ajax_affiliate_apply() {
        if (!check_ajax_referer('hw_affiliate_apply_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => __('Session expired. Please reload and try again.', 'default')], 403);
        }

        // Silent honeypot trap for bots.
        $honeypot = isset($_POST['website_fax']) ? trim((string) wp_unslash($_POST['website_fax'])) : '';
        if ($honeypot !== '') {
            wp_send_json_success(['message' => __('Application received. Our partnerships team will follow up by email.', 'default')]);
        }

        // IP-hashed rate limit: max 3 submissions per hour.
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
        $rl_key = 'hw_aff_rl_' . substr(hash('sha256', $ip . wp_salt('auth')), 0, 20);
        $attempts = (int) get_transient($rl_key);
        if ($attempts >= 3) {
            wp_send_json_error(['message' => __('Too many applications from this connection. Please try again later.', 'default')], 429);
        }

        $name = isset($_POST['name']) ? sanitize_text_field((string) wp_unslash($_POST['name'])) : '';
        $email = isset($_POST['email']) ? sanitize_email((string) wp_unslash($_POST['email'])) : '';
        $platform = isset($_POST['platform']) ? sanitize_text_field((string) wp_unslash($_POST['platform'])) : '';
        $channel_url = isset($_POST['channel_url']) ? esc_url_raw((string) wp_unslash($_POST['channel_url'])) : '';
        $audience = isset($_POST['audience']) ? sanitize_text_field((string) wp_unslash($_POST['audience'])) : '';
        $pitch = isset($_POST['pitch']) ? sanitize_textarea_field((string) wp_unslash($_POST['pitch'])) : '';

        $allowed_platforms = ['YouTube', 'TikTok / Reels / Shorts', 'Newsletter / Substack', 'Blog / Review Site', 'Podcast', 'Discord / Community', 'Other'];
        if (!in_array($platform, $allowed_platforms, true)) {
            $platform = 'Other';
        }
        $allowed_audiences = ['Under 2,500', '2,500 – 10,000', '10,000 – 50,000', '50,000 – 250,000', '250,000+'];
        if (!in_array($audience, $allowed_audiences, true)) {
            $audience = 'Under 2,500';
        }

        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            wp_send_json_error(['message' => __('Please enter your name or creator handle.', 'default')], 400);
        }
        if (!is_email($email)) {
            wp_send_json_error(['message' => __('Please enter a valid contact email address.', 'default')], 400);
        }
        if ($channel_url === '' || !preg_match('#^https?://#i', $channel_url)) {
            wp_send_json_error(['message' => __('Please enter a valid http(s) link to your primary channel or site.', 'default')], 400);
        }
        if (mb_strlen($pitch) < 15 || mb_strlen($pitch) > 2000) {
            wp_send_json_error(['message' => __('Please tell us a little about your audience and how you plan to feature Hearthwrite (at least 15 characters).', 'default')], 400);
        }

        $post_id = wp_insert_post([
            'post_type' => 'hw_affiliate_app',
            'post_status' => 'private',
            'post_title' => sprintf('%s (%s)', $name, $platform),
            'post_content' => $pitch,
        ], true);

        if (is_wp_error($post_id) || !$post_id) {
            wp_send_json_error(['message' => __('Could not save your application right now. Please try again.', 'default')], 500);
        }

        update_post_meta($post_id, '_hw_aff_name', $name);
        update_post_meta($post_id, '_hw_aff_email', $email);
        update_post_meta($post_id, '_hw_aff_platform', $platform);
        update_post_meta($post_id, '_hw_aff_url', $channel_url);
        update_post_meta($post_id, '_hw_aff_audience', $audience);
        if (is_user_logged_in()) {
            update_post_meta($post_id, '_hw_aff_user_id', get_current_user_id());
        }

        set_transient($rl_key, $attempts + 1, HOUR_IN_SECONDS);

        $admin_email = (string) get_option('admin_email');
        if (is_email($admin_email)) {
            $subject = sprintf('[Hearthwrite Affiliates] New application: %s (%s)', $name, $platform);
            $body = sprintf(
                "Name: %s\nEmail: %s\nPlatform: %s\nAudience: %s\nChannel URL: %s\n\nPitch:\n%s\n\nReview in WP Admin: %s",
                $name,
                $email,
                $platform,
                $audience,
                $channel_url,
                $pitch,
                admin_url('post.php?post=' . (int) $post_id . '&action=edit')
            );
            @wp_mail($admin_email, $subject, $body);
        }

        wp_send_json_success([
            'message' => __('Application received. We review partner requests weekly and will reach out by email with your referral link.', 'default'),
        ]);
    }
}
add_action('wp_ajax_hw_affiliate_apply', 'hw_ajax_affiliate_apply');
add_action('wp_ajax_nopriv_hw_affiliate_apply', 'hw_ajax_affiliate_apply');

if (!function_exists('hw_founding_authors_shortcode')) {
    /**
     * [hearthwrite_founding_authors] — Founding Authors benefits & guidelines page.
     */
    function hw_founding_authors_shortcode() {
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $cosm = $uri . 'assets/cosmetics/';
        $cta_url = hw_partner_studio_cta_url();
        $guidelines_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('guidelines', '/guidelines/')
            : home_url('/guidelines/');
        $terms_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('terms', '/terms/')
            : home_url('/terms/');
        $affiliates_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('affiliates', '/affiliates/')
            : home_url('/affiliates/');

        $bundle_items = [
            ['title' => __('First Hearth Phoenix Sovereign Ring', 'default'), 'slot' => __('Animated Avatar Frame', 'default'), 'detail' => __('Chased antique-gold Roman Imperial Laurel with 72-bead milgrain bezel, bas-relief Phoenix crest, and orbiting golden hearthlight.', 'default')],
            ['title' => __('Hall of the First Hearth Sanctuary', 'default'), 'slot' => __('Animated 1080p Backdrop', 'default'), 'detail' => __('Hand-engraved sanctuary colonnade with Winged Solar entablature, Corinthian capitals, Imperial Hearth Brazier altars, and living 4-layer fire.', 'default')],
            ['title' => __('Phoenix Founder Seal', 'default'), 'slot' => __('Profile & Comment Badge', 'default'), 'detail' => __('Permanent Founding Author seal displayed beside your name on your profile, chapter comments, reviews, and communities.', 'default')],
            ['title' => __('Molten Sovereign Nameplate', 'default'), 'slot' => __('Nameplate & Epithet', 'default'), 'detail' => __('Molten-gold display name treatment paired with the permanent "Founder of the First Hearth" epithet plaque.', 'default')],
            ['title' => __('Sovereign Reliquary Containers', 'default'), 'slot' => __('Profile Cards & Tiles', 'default'), 'detail' => __('Obsidian-and-gold reliquary surface styling for every profile module inside the profile canvas sandbox.', 'default')],
            ['title' => __('Phoenix-Gilt Shelf & Spines', 'default'), 'slot' => __('Bookshelf Styling', 'default'), 'detail' => __('Charred ebony and 24k gilt bookshelf plank and spine trim for your published works and favorite shelves.', 'default')],
            ['title' => __('Phoenix Wings Scene Divider', 'default'), 'slot' => __('Reader Edition Kit', 'default'), 'detail' => __('Custom gilded phoenix-wing ornament divider available for your published story chapters.', 'default')],
            ['title' => __('Phoenix Ember Quill Cursor', 'default'), 'slot' => __('Interaction FX', 'default'), 'detail' => __('Custom forged quill pointer cursor inside your profile and supported studio views (respects reduced-motion).', 'default')],
        ];

        $creator_benefits = [
            ['metric' => __('Day 1', 'default'), 'title' => __('Guaranteed Launch Discovery', 'default'), 'copy' => __('Founding Authors receive guaranteed launch impressions and featured launch placement across HearthWrite\'s discovery surfaces when reader doors open—plus multi-lane organic discovery (Hidden Gems, Bingeable, Consistently Updated, Strongest Fans) and optional reader-crowdfunded boosts. Organic rankings, review stars, and trust can never be bought.', 'default')],
            ['metric' => '90 / 10', 'title' => __('Unified Creator Monetization', 'default'), 'copy' => __('Keep 90% on native tips, author memberships, and DRM-free completed-arc downloads, 80% on advance chapters (with guaranteed free-release dates), and 70% net revenue share on chapter top/bottom ads (zero mid-prose ads) and author-tied cosmetics—with 0% platform fee on monthly Stripe payouts at $50+.', 'default')],
            ['metric' => '100%', 'title' => __('Non-Exclusive Rights & Anti-Scraper Defense', 'default'), 'copy' => __('Keep full copyright under a strictly non-exclusive license that ends when you delete—cross-post freely and publish wide anytime. Every chapter ships with invisible forensic watermarks, hidden scraper decoys, and bot blocks, backed by creative-freedom policies that welcome mature and dark fiction.', 'default')],
            ['metric' => '$0', 'title' => __('All-in-One Studio, Atlas & Certified Import', 'default'), 'copy' => __('Write in a three-pane Story Manager desk with Story Bible Index, Editorial Timeline, local AI-free Writing Insights, and built-in procedural 2D Atlas maps with spoiler-safe reader views. Migrate existing serials in minutes via certified URL, DOCX, or EPUB import with ownership verification.', 'default')],
        ];

        $comparison_rows = [
            [
                'label' => __('Chapter Ad Revenue', 'default'),
                'hw' => __('70% net to author (top/bottom only, zero mid-prose ads)', 'default'),
                'free' => __('0% (platform keeps 100%)', 'default'),
                'contract' => __('Tied to exclusive contracts', 'default'),
                'paywall' => __('None', 'default'),
            ],
            [
                'label' => __('Direct Reader Support', 'default'),
                'hw' => __('90% native tips, memberships & DRM-free downloads; 0% payout fee at $50+', 'default'),
                'free' => __('No native paywall (off-site links only)', 'default'),
                'contract' => __('Low initial splits & opaque coin cuts', 'default'),
                'paywall' => __('90% minus fees + up to 30% iOS app cut', 'default'),
            ],
            [
                'label' => __('Rights & Exclusivity', 'default'),
                'hw' => __('100% yours, strictly non-exclusive; cross-post or publish wide anytime', 'default'),
                'free' => __('Non-exclusive', 'default'),
                'contract' => __('Long-term exclusivity & adaptation locks', 'default'),
                'paywall' => __('Non-exclusive', 'default'),
            ],
            [
                'label' => __('Discovery & Launch', 'default'),
                'hw' => __('Guaranteed launch impressions for Founding Authors + multi-lane organic discovery', 'default'),
                'free' => __('Crowded, genre-skewed charts; cold-start burial', 'default'),
                'contract' => __('Paywalled algorithmic funnels', 'default'),
                'paywall' => __('Zero built-in fiction discovery', 'default'),
            ],
            [
                'label' => __('Writing & Worldbuilding', 'default'),
                'hw' => __('Free 3-pane Studio, Index, Timeline, local AI-free Writing Insights & 2D Atlas', 'default'),
                'free' => __('Basic chapter text box', 'default'),
                'contract' => __('Basic upload form', 'default'),
                'paywall' => __('Newsletter / blog editor only', 'default'),
            ],
            [
                'label' => __('Anti-Piracy & Migration', 'default'),
                'hw' => __('Forensic watermarks, scraper decoys, bot blocks + 1-click certified URL import', 'default'),
                'free' => __('Heavy scraping; manual copy-paste', 'default'),
                'contract' => __('Closed ecosystem', 'default'),
                'paywall' => __('No serial anti-scraper protection', 'default'),
            ],
        ];

        $guidelines = [
            ['step' => '01', 'title' => __('First 100 Cohort Cap', 'default'), 'copy' => __('Founding Author status is strictly capped at the first 100 qualifying authors. Once all 100 seats are granted, the cohort closes permanently—your 8-piece animated First Hearth bundle stays bound to your account forever and will never be sold.', 'default')],
            ['step' => '02', 'title' => __('Publishing Threshold (5,000+ Words or 3+ Chapters)', 'default'), 'copy' => __('Publish at least one long-form story on HearthWrite during the Founding window reaching either 5,000 published words or 3 substantive published chapters. Draft fresh in Story Manager or bring an existing serial via certified URL, DOCX, or EPUB import.', 'default')],
            ['step' => '03', 'title' => __('Human-Crafted Authorship & Non-Exclusive Rights', 'default'), 'copy' => __('Qualifying stories must be your own original human-crafted writing—public-domain re-uploads, scraped text, duplicate chapters, and filler padding do not qualify. Your license to HearthWrite remains 100% non-exclusive, so you keep full copyright and can cross-post freely.', 'default')],
            ['step' => '04', 'title' => __('Good Standing & Guaranteed Launch Placement', 'default'), 'copy' => __('Accounts and stories must follow HearthWrite\'s Terms of Service and Community Guidelines, including accurate content tagging for mature themes. Verified Founding Authors receive guaranteed launch impressions and featured launch placement when HearthWrite opens to readers.', 'default')],
        ];

        ob_start();
        ?>
        <main class="hw-partner md hw-founding" id="founding-authors">
            <div class="lib-top">
                <h1 class="lib-h1"><?php esc_html_e('Founding Authors', 'default'); ?></h1>
                <div class="lib-top-r">
                    <span class="clay-pill lib-count"><?php esc_html_e('First 100 Authors', 'default'); ?></span>
                    <a class="cbtn pri" href="<?php echo esc_url($cta_url); ?>"><?php esc_html_e('Start Publishing', 'default'); ?></a>
                </div>
            </div>

            <section class="lib-slab hw-fh-stage" aria-labelledby="fh-showcase-h">
                <header class="csh">
                    <h2 class="cst" id="fh-showcase-h"><?php esc_html_e('The First Hearth Legendary Bundle', 'default'); ?></h2>
                </header>

                <div class="hw-fh-preview" data-cos-backdrop="first-hearth">
                    <img class="hw-fh-preview__bg" src="<?php echo esc_url($cosm . 'backdrops/first-hearth.webp'); ?>" alt="<?php esc_attr_e('Hall of the First Hearth animated sanctuary backdrop', 'default'); ?>" width="1920" height="1080" loading="eager" decoding="async" />
                    <div class="hw-fh-preview__card">
                        <div class="hw-fh-preview__av">
                            <span class="hw-fh-preview__av-core" aria-hidden="true">FH</span>
                            <img class="hw-fh-preview__av-frame" src="<?php echo esc_url($cosm . 'frames/first-hearth.webp'); ?>" alt="<?php esc_attr_e('First Hearth animated Roman Imperial Laurel avatar frame', 'default'); ?>" width="512" height="512" loading="eager" decoding="async" />
                        </div>
                        <div class="hw-fh-preview__id">
                            <div class="hw-fh-preview__name-row">
                                <span class="hw-fh-preview__name"><?php esc_html_e('Founder of the First Hearth', 'default'); ?></span>
                                <img class="hw-fh-preview__seal" src="<?php echo esc_url($cosm . 'badges/first-hearth-seal.svg'); ?>" alt="" width="24" height="24" />
                            </div>
                            <p class="hw-fh-preview__copy"><?php esc_html_e('Every Founding Author permanently receives the complete 8-piece animated First Hearth collection across their profile, comments, reader chapters, and studio.', 'default'); ?></p>
                            <div class="hw-fh-preview__accessories">
                                <span class="hw-fh-acc-pill">
                                    <img src="<?php echo esc_url($cosm . 'dividers/first-hearth-divider.png'); ?>" alt="<?php esc_attr_e('Phoenix wings chapter divider', 'default'); ?>" class="hw-fh-acc-div" />
                                </span>
                                <span class="hw-fh-acc-pill">
                                    <img src="<?php echo esc_url($cosm . 'cursors/first-hearth-cursor.png'); ?>" alt="<?php esc_attr_e('Phoenix ember quill cursor', 'default'); ?>" width="28" height="28" />
                                    <span><?php esc_html_e('Ember Quill Cursor', 'default'); ?></span>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="hw-partner-grid hw-partner-grid--4 hw-fh-items">
                    <?php foreach ($bundle_items as $item) : ?>
                        <article class="md-well hw-partner-card">
                            <div class="hw-partner-card__head">
                                <h3><?php echo esc_html($item['title']); ?></h3>
                                <span class="md-chip"><?php echo esc_html($item['slot']); ?></span>
                            </div>
                            <p><?php echo esc_html($item['detail']); ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="lib-slab" aria-labelledby="fh-benefits-h">
                <header class="csh">
                    <h2 class="cst" id="fh-benefits-h"><?php esc_html_e('Why Publish on HearthWrite', 'default'); ?></h2>
                </header>
                <div class="hw-partner-grid hw-partner-grid--4">
                    <?php foreach ($creator_benefits as $b) : ?>
                        <article class="md-well hw-stat-card">
                            <div class="hw-stat-card__metric"><?php echo esc_html($b['metric']); ?></div>
                            <h3><?php echo esc_html($b['title']); ?></h3>
                            <p><?php echo esc_html($b['copy']); ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="lib-slab" aria-labelledby="fh-compare-h">
                <header class="csh">
                    <h2 class="cst" id="fh-compare-h"><?php esc_html_e('How HearthWrite Compares', 'default'); ?></h2>
                </header>
                <div class="hw-clip-table-wrap">
                    <table class="hw-clip-table hw-compare-table">
                        <thead>
                            <tr>
                                <th scope="col"><?php esc_html_e('What Matters', 'default'); ?></th>
                                <th scope="col" class="hw-compare-hw"><?php esc_html_e('HearthWrite', 'default'); ?></th>
                                <th scope="col"><?php esc_html_e('Free Serial Sites', 'default'); ?></th>
                                <th scope="col"><?php esc_html_e('Contracted Serial Apps', 'default'); ?></th>
                                <th scope="col"><?php esc_html_e('External Paywall Tools', 'default'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($comparison_rows as $row) : ?>
                                <tr>
                                    <th scope="row" class="hw-compare-label"><?php echo esc_html($row['label']); ?></th>
                                    <td class="hw-compare-hw"><?php echo esc_html($row['hw']); ?></td>
                                    <td><?php echo esc_html($row['free']); ?></td>
                                    <td><?php echo esc_html($row['contract']); ?></td>
                                    <td><?php echo esc_html($row['paywall']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="lib-slab" aria-labelledby="fh-guidelines-h">
                <header class="csh">
                    <h2 class="cst" id="fh-guidelines-h"><?php esc_html_e('Qualification Guidelines', 'default'); ?></h2>
                </header>
                <ol class="hw-guide-list">
                    <?php foreach ($guidelines as $g) : ?>
                        <li class="md-well hw-guide-item">
                            <span class="hw-guide-item__num"><?php echo esc_html($g['step']); ?></span>
                            <div class="hw-guide-item__body">
                                <h3><?php echo esc_html($g['title']); ?></h3>
                                <p><?php echo esc_html($g['copy']); ?></p>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </section>

            <section class="lib-slab hw-partner-cta-slab" aria-labelledby="fh-cta-h">
                <div>
                    <h2 class="cst" id="fh-cta-h"><?php esc_html_e('Claim Your Seat in the First 100', 'default'); ?></h2>
                    <p class="hw-partner-cta-copy"><?php esc_html_e('Import an existing serial in minutes or start fresh in Story Manager. Publish 5,000 words or 3 chapters to lock in guaranteed launch impressions, 90/10 direct monetization, and your permanent First Hearth bundle before the cohort closes.', 'default'); ?></p>
                </div>
                <div class="hw-partner-cta-actions">
                    <a class="cbtn pri" href="<?php echo esc_url($cta_url); ?>"><?php esc_html_e('Start Publishing', 'default'); ?></a>
                    <a class="cbtn" href="<?php echo esc_url($guidelines_url); ?>"><?php esc_html_e('Community Guidelines', 'default'); ?></a>
                    <a class="e-link" href="<?php echo esc_url($terms_url); ?>"><?php esc_html_e('Terms of Service', 'default'); ?></a>
                    <a class="e-link" href="<?php echo esc_url($affiliates_url); ?>"><?php esc_html_e('Affiliate & Creator Kit', 'default'); ?></a>
                </div>
            </section>
        </main>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_founding_authors', 'hw_founding_authors_shortcode');

if (!function_exists('hw_affiliates_shortcode')) {
    /**
     * [hearthwrite_affiliates] — Affiliates talking points, 1080p B-roll marketing kit & application page.
     */
    function hw_affiliates_shortcode() {
        $dir = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $mkt_dir = $dir . 'assets/marketing/';
        $mkt_uri = $uri . 'assets/marketing/';

        $master_rel = 'hearthwrite-broll-master-1080p.mp4';
        $zip_rel = 'hearthwrite-affiliate-kit.zip';
        $poster_rel = 'hearthwrite-broll-poster.webp';

        $master_exists = is_readable($mkt_dir . $master_rel);
        $zip_exists = is_readable($mkt_dir . $zip_rel);
        $poster_exists = is_readable($mkt_dir . $poster_rel);

        $master_size = $master_exists ? hw_partner_format_bytes(filesize($mkt_dir . $master_rel)) : '';
        $zip_size = $zip_exists ? hw_partner_format_bytes(filesize($mkt_dir . $zip_rel)) : '';
        $master_url = $mkt_uri . $master_rel . ($master_exists ? '?v=' . filemtime($mkt_dir . $master_rel) : '');
        $zip_url = $mkt_uri . $zip_rel . ($zip_exists ? '?v=' . filemtime($mkt_dir . $zip_rel) : '');
        $poster_url = $poster_exists ? ($mkt_uri . $poster_rel . '?v=' . filemtime($mkt_dir . $poster_rel)) : '';

        $clips = [
            ['file' => '01-homepage-clay-shelves.mp4', 'time' => '0:00 – 0:08', 'start' => 0, 'end' => 7.7, 'title' => __('Homepage & Clay Bookshelves', 'default'), 'shows' => __('Dark Clay walnut homepage, 2.5D hero bookshelf spotlight interaction, brass-plank rails, genre shelves, Trending, and Weekly Prompt card.', 'default')],
            ['file' => '02-dark-light-clay-themes.mp4', 'time' => '0:08 – 0:14', 'start' => 7.7, 'end' => 14.4, 'title' => __('Dark & Light Clay Theme Comparison', 'default'), 'shows' => __('Clean pixel-locked horizontal split-wipes comparing Dark Clay and Light Clay across Homepage and Explore.', 'default')],
            ['file' => '03-explore-collections-library.mp4', 'time' => '0:14 – 0:23', 'start' => 14.4, 'end' => 23.1, 'title' => __('Explore, Collections & Library', 'default'), 'shows' => __('Explore discovery grid with filters & cover hover previews, Collections H3 live hero & Genre Spotlight mantel, and personal Library 2.5D shelf.', 'default')],
            ['file' => '04-story-page-showcase.mp4', 'time' => '0:23 – 0:31', 'start' => 23.1, 'end' => 30.8, 'title' => __('Story Page Showcase', 'default'), 'shows' => __('Raised Clay Story Page hero, stats, Boost & Tip cards, tags, and interactive Volumes/Chapters Table of Contents.', 'default')],
            ['file' => '05-chapter-reader-4-themes.mp4', 'time' => '0:31 – 0:41', 'start' => 30.8, 'end' => 40.5, 'title' => __('Chapter Reader (4 Reading Themes)', 'default'), 'shows' => __('Distraction-free Lora prose reader with Display controls and smooth transitions across Dark, Ember, Sepia, and Light reading surfaces.', 'default')],
            ['file' => '06-studio-overview-import.mp4', 'time' => '0:41 – 0:48', 'start' => 40.5, 'end' => 48.2, 'title' => __('Author Studio & Certified Import', 'default'), 'shows' => __('Writing Studio Overview KPIs & Momentum chart, Author Stories wall, and 1-click Certified URL / DOCX / EPUB serial import setup.', 'default')],
            ['file' => '07-story-manager-desk-insights.mp4', 'time' => '0:48 – 0:58', 'start' => 48.2, 'end' => 57.9, 'title' => __('Story Manager Desk & Local Writing Insights', 'default'), 'shows' => __('Three-pane writing desk with live local AI-free Writing Insights highlights (Adverbs, Passive voice, Rhythm, POV), Outline tree, Story Bible Index, and Editorial Timeline.', 'default')],
            ['file' => '08-atlas-2d-cartography.mp4', 'time' => '0:58 – 1:08', 'start' => 57.9, 'end' => 67.7, 'title' => __('Atlas 2D Cartography (4 Map Types)', 'default'), 'shows' => __('Live interactive 2D procedural maps with pins and voyage routes: World & Regional Biomes, Walled City & Settlement, Environment & Wilds, and Solar System orbital map.', 'default')],
            ['file' => '09-author-analytics-suite.mp4', 'time' => '1:08 – 1:15', 'start' => 67.7, 'end' => 75.4, 'title' => __('Author Analytics Suite', 'default'), 'shows' => __('Studio Analytics Overview with reader sparklines and trend curves, Retention drop-off curve, and Per-Chapter Ledger.', 'default')],
            ['file' => '10-first-hearth-profile-rpg.mp4', 'time' => '1:15 – 1:24', 'start' => 75.4, 'end' => 84.1, 'title' => __('First Hearth Bundle, Profile Canvas & RPG Progression', 'default'), 'shows' => __('Live animated 8-piece First Hearth Sanctuary showcase, customizable Profile Canvas Sandbox, and Dual-Track RPG Progression 3D Satin-Heirloom medallions.', 'default')],
            ['file' => '11-cosmetics-shop-loadout.mp4', 'time' => '1:24 – 1:32', 'start' => 84.1, 'end' => 91.8, 'title' => __('Cosmetics Shop & Loadout Organizer', 'default'), 'shows' => __('Logged-in Cosmetics Shop with Roman-numeral rarity tiers, Grand Bundles, animated Avatar Frames, and Loadout customization slots.', 'default')],
            ['file' => '12-communities-prompts-jobs.mp4', 'time' => '1:32 – 1:40', 'start' => 91.8, 'end' => 100.4, 'title' => __('Communities, Weekly Prompts & Jobs Board', 'default'), 'shows' => __('Genre & craft Communities hall, Social activity feed, Weekly Prompt challenge hub, and escrowed Peer Jobs Board.', 'default')],
            ['file' => '13-monetization-premium-guidebook.mp4', 'time' => '1:40 – 1:50', 'start' => 100.4, 'end' => 109.5, 'title' => __('Monetization, Premium, Wallet & Guidebook', 'default'), 'shows' => __('Studio Monetization & Stripe payouts, Reader ($4.99) & Author ($9.99) Premium plans with Monthly/Annual toggle, Embers/Wisps Wallet, and Guidebook.', 'default')],
        ];

        $talking_points = [
            [
                'id' => 'tp-economics',
                'tag' => __('Creator Economics', 'default'),
                'title' => __('Keep 90% Direct Support & 70% Chapter Ad Revenue', 'default'),
                'bullets' => [
                    __('Major free serial sites keep 100% of chapter ad revenue and force writers to herd readers off-site to Patreon (losing margins to fee stacking and iOS app cuts).', 'default'),
                    __('HearthWrite pays authors 90% on native tips, memberships, and DRM-free arc downloads, 80% on advance chapters, and 70% net on top/bottom chapter ads (zero mid-prose ads) and author-tied cosmetics.', 'default'),
                    __('0% platform cash-out fee on free monthly Stripe Connect Express payouts at $50+, and nothing published free is ever re-locked.', 'default'),
                ],
            ],
            [
                'id' => 'tp-rights',
                'tag' => __('Rights & Anti-Piracy', 'default'),
                'title' => __('100% Non-Exclusive Ownership & Built-In Scraper Armor', 'default'),
                'bullets' => [
                    __('No predatory lock-ins: authors keep 100% copyright under a strictly non-exclusive license that ends on deletion—cross-post anywhere or publish wide to KDP/print anytime.', 'default'),
                    __('Every chapter includes invisible per-reader forensic watermarks, hidden scraper decoys, bot/API blocks, and burst-read throttling to deter pirate aggregators.', 'default'),
                    __('1-click certified URL import brings existing serials cleanly from Royal Road, Scribble Hub, Wattpad, AO3, WebNovel, Tapas, and Inkitt with ownership verification.', 'default'),
                ],
            ],
            [
                'id' => 'tp-discovery',
                'tag' => __('Discovery & Launch', 'default'),
                'title' => __('Guaranteed Launch Discovery & Multi-Lane Organic Rankings', 'default'),
                'bullets' => [
                    __('Founding Authors receive guaranteed launch impressions and featured launch placement when reader doors open—eliminating cold-start invisibility.', 'default'),
                    __('Ongoing discovery rewards real reader retention across independent lanes (Hidden Gems, Bingeable, Momentum, Consistently Updated, Strongest Fans) so every genre has a fair shot.', 'default'),
                    __('Readers can pool Embers to crowdfund clearly labeled story spotlights, while organic rankings, review stars, and Commons Trust can never be bought.', 'default'),
                ],
            ],
            [
                'id' => 'tp-studio',
                'tag' => __('Author Studio & Atlas', 'default'),
                'title' => __('Replace Five Paid Author Subscriptions With One Free Workspace', 'default'),
                'bullets' => [
                    __('Three-pane Story Manager desk unites Manuscript volumes/arcs/chapters, Story Bible Index (@-mentions & appearance graphs), Outline, and Story-Relative Timeline with local Continuity Radar.', 'default'),
                    __('Built-in local, AI-free Writing Insights highlights sentence rhythm, passive voice, filter words, adverbs, walls of text, POV balance, word echoes, and Index typos without uploading drafts to cloud AI.', 'default'),
                    __('Native procedural 2D Atlas cartography generates World, City, Interior, Wilds, Planet, and Solar System maps—complete with live spoiler-safe reader maps that reveal pins only as far as a reader has read.', 'default'),
                ],
            ],
            [
                'id' => 'tp-reader',
                'tag' => __('Reader & Community', 'default'),
                'title' => __('Calm Editorial Reading, Customizable Profiles & Living Communities', 'default'),
                'bullets' => [
                    __('Warm walnut-clay bookshop aesthetic (Dark & Light sitewide) with a distraction-free Chapter Reader offering 4 reading surfaces (Dark, Ember, Sepia, Light) and zero mid-text ads.', 'default'),
                    __('Free Dual-Track RPG Progression (Wanderer & Emberwright) with 3D Satin-Heirloom medallions, earnable Wisps cosmetics, and a style-flexible Profile Canvas Sandbox.', 'default'),
                    __('First-class Communities, Collections, Weekly Prompts, moderated fan-art galleries, and an escrowed Peer Jobs Board for hiring beta readers and critique editors.', 'default'),
                ],
            ],
            [
                'id' => 'tp-tiers',
                'tag' => __('Urgency & Premium', 'default'),
                'title' => __('First 100 Founding Authors + High-Value Premium ($4.99 / $9.99)', 'default'),
                'bullets' => [
                    __('Strong urgency CTA: the first 100 authors to publish 5,000+ words or 3+ chapters lock in guaranteed launch impressions plus the permanent, never-sold 8-piece animated First Hearth bundle.', 'default'),
                    __('Reader Premium ($4.99/mo or $49.99/yr): Zero third-party ads, 200 Embers/mo creator-support stipend, offline/EPUB reading, 10% off Cosmetics, free monthly streak freeze, and unlimited shelves.', 'default'),
                    __('Author Premium ($9.99/mo or $99.99/yr): All Reader perks + all 5 Atlas Genre Expansion Packs & 4K exports + 300 Embers/mo Studio credit + Pro typeset exports + deep retention analytics + 10% Jobs Board fee + 10% off ad bids.', 'default'),
                ],
            ],
        ];

        $user_name = is_user_logged_in() ? wp_get_current_user()->display_name : '';
        $user_email = is_user_logged_in() ? wp_get_current_user()->user_email : '';

        ob_start();
        ?>
        <main class="hw-partner md hw-affiliates" id="affiliates">
            <div class="lib-top">
                <h1 class="lib-h1"><?php esc_html_e('Affiliates & Creator Kit', 'default'); ?></h1>
                <div class="lib-top-r">
                    <a class="cbtn" href="#marketing-kit"><?php esc_html_e('B-Roll Kit', 'default'); ?></a>
                    <a class="cbtn pri" href="#affiliate-apply"><?php esc_html_e('Apply to Join', 'default'); ?></a>
                </div>
            </div>

            <section class="lib-slab" aria-labelledby="aff-comm-h">
                <header class="csh">
                    <h2 class="cst" id="aff-comm-h"><?php esc_html_e('Commission Structure', 'default'); ?></h2>
                    <div class="cshr">
                        <span class="clay-pill"><?php esc_html_e('12-Month Recurring', 'default'); ?></span>
                    </div>
                </header>
                <div class="hw-partner-grid hw-partner-grid--3">
                    <article class="md-well hw-stat-card">
                        <div class="hw-stat-card__metric">20–25%</div>
                        <h3><?php esc_html_e('Reader Premium ($4.99/mo)', 'default'); ?></h3>
                        <p><?php esc_html_e('Recurring commission for 12 months on monthly or annual ($49.99/yr) Reader Premium subscriptions.', 'default'); ?></p>
                    </article>
                    <article class="md-well hw-stat-card">
                        <div class="hw-stat-card__metric">25–30%</div>
                        <h3><?php esc_html_e('Author Premium ($9.99/mo)', 'default'); ?></h3>
                        <p><?php esc_html_e('Recurring commission for 12 months on monthly or annual ($99.99/yr) Author Premium subscriptions.', 'default'); ?></p>
                    </article>
                    <article class="md-well hw-stat-card">
                        <div class="hw-stat-card__metric">+10%</div>
                        <h3><?php esc_html_e('First Ember Pack Bonus', 'default'); ?></h3>
                        <p><?php esc_html_e('One-time 10% conversion bonus on every referred member\'s first Ember pack purchase ($4.99–$49.99).', 'default'); ?></p>
                    </article>
                </div>

                <div class="md-well hw-calc" data-hw-aff-calc>
                    <div class="hw-calc__controls">
                        <label class="hw-calc__field">
                            <span><?php esc_html_e('Referred Reader Premium / mo', 'default'); ?> <strong data-calc-out="readers">25</strong></span>
                            <input type="range" min="0" max="250" step="5" value="25" data-calc-in="readers" />
                        </label>
                        <label class="hw-calc__field">
                            <span><?php esc_html_e('Referred Author Premium / mo', 'default'); ?> <strong data-calc-out="authors">15</strong></span>
                            <input type="range" min="0" max="250" step="5" value="15" data-calc-in="authors" />
                        </label>
                    </div>
                    <div class="hw-calc__results">
                        <div class="hw-calc__res">
                            <span><?php esc_html_e('Estimated Monthly Recurring', 'default'); ?></span>
                            <strong data-calc-out="monthly">$62 – $76 / mo</strong>
                        </div>
                        <div class="hw-calc__res">
                            <span><?php esc_html_e('Estimated 12-Month Recurring', 'default'); ?></span>
                            <strong data-calc-out="annual">$749 – $914 / yr</strong>
                        </div>
                    </div>
                </div>
            </section>

            <section class="lib-slab" id="marketing-kit" aria-labelledby="aff-kit-h">
                <header class="csh">
                    <h2 class="cst" id="aff-kit-h"><?php esc_html_e('Downloadable B-Roll & Marketing Kit', 'default'); ?></h2>
                    <div class="cshr">
                        <span class="md-chip ember"><?php esc_html_e('1080p H.264 · Free to Chop & Edit', 'default'); ?></span>
                    </div>
                </header>

                <div class="hw-broll-layout">
                    <div class="md-well hw-broll-player" data-hw-broll-wrap>
                        <?php if ($master_exists) : ?>
                            <video id="hw-broll-video" data-hw-broll-video controls playsinline preload="metadata"<?php if ($poster_url !== '') : ?> poster="<?php echo esc_url($poster_url); ?>"<?php endif; ?>>
                                <source src="<?php echo esc_url($master_url); ?>" type="video/mp4" />
                            </video>
                        <?php else : ?>
                            <div class="hw-broll-missing"><?php esc_html_e('Master B-roll video is being prepared.', 'default'); ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="hw-broll-downloads">
                        <div class="md-well hw-dl-card">
                            <h3><?php esc_html_e('Master Site Tour B-Roll', 'default'); ?></h3>
                            <p><?php esc_html_e('Smooth 1920×1080 30fps silent H.264 MP4 (1:50) touring the full HearthWrite platform—Dark & Light Clay themes, Explore, Collections, 4-theme Chapter Reader, Story Manager, Writing Insights, 4 live Atlas 2D map types, Analytics, First Hearth & RPG profiles, Cosmetics Shop, Communities, Jobs Board, Premium, and Wallet.', 'default'); ?></p>
                            <div class="hw-dl-meta">
                                <span class="md-chip">1920×1080</span>
                                <span class="md-chip"><?php esc_html_e('30 fps · 1:50', 'default'); ?></span>
                                <span class="md-chip"><?php esc_html_e('13 Scenes', 'default'); ?></span>
                                <?php if ($master_size !== '') : ?>
                                    <span class="md-chip"><?php echo esc_html($master_size); ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ($master_exists) : ?>
                                <a class="cbtn pri hw-dl-btn" href="<?php echo esc_url($master_url); ?>" download="HearthWrite-B-Roll-Master-1080p.mp4"><?php esc_html_e('Download Master MP4', 'default'); ?></a>
                            <?php endif; ?>
                        </div>

                        <div class="md-well hw-dl-card">
                            <h3><?php esc_html_e('Full Creator Kit Bundle (.ZIP)', 'default'); ?></h3>
                            <p><?php esc_html_e('Includes all 13 individual pre-cut 1080p feature MP4 clips, 12 crisp 1080p PNG stills, dark/light/flame vector SVG logos, CLIP-INDEX.txt, and TALKING-POINTS.txt.', 'default'); ?></p>
                            <div class="hw-dl-meta">
                                <span class="md-chip"><?php esc_html_e('13 Clips · 12 Stills · 3 SVGs', 'default'); ?></span>
                                <?php if ($zip_size !== '') : ?>
                                    <span class="md-chip"><?php echo esc_html($zip_size); ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ($zip_exists) : ?>
                                <a class="cbtn hw-dl-btn" href="<?php echo esc_url($zip_url); ?>" download="HearthWrite-Affiliate-Marketing-Kit.zip"><?php esc_html_e('Download Full Kit (.ZIP)', 'default'); ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="hw-clip-table-wrap">
                    <table class="hw-clip-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Timecode', 'default'); ?></th>
                                <th><?php esc_html_e('Clip / Feature', 'default'); ?></th>
                                <th><?php esc_html_e('What You Can Highlight', 'default'); ?></th>
                                <th><?php esc_html_e('ZIP File', 'default'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($clips as $c) : ?>
                                <tr class="hw-clip-row" data-hw-clip-row data-hw-clip-start="<?php echo esc_attr((string) ($c['start'] ?? 0)); ?>" data-hw-clip-end="<?php echo esc_attr((string) ($c['end'] ?? 0)); ?>">
                                    <td class="hw-clip-tc">
                                        <?php if ($master_exists && isset($c['start'])) : ?>
                                            <button type="button" class="hw-tc-btn" data-hw-jump-sec="<?php echo esc_attr((string) $c['start']); ?>" aria-label="<?php echo esc_attr(sprintf(__('Jump video to %1$s: %2$s', 'default'), $c['time'], $c['title'])); ?>">
                                                <svg class="hw-tc-btn__ico" width="10" height="10" viewBox="0 0 10 10" aria-hidden="true" focusable="false"><path d="M2 1.5L8.5 5L2 8.5V1.5Z" fill="currentColor" /></svg>
                                                <span><?php echo esc_html($c['time']); ?></span>
                                            </button>
                                        <?php else : ?>
                                            <?php echo esc_html($c['time']); ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><strong><?php echo esc_html($c['title']); ?></strong></td>
                                    <td><?php echo esc_html($c['shows']); ?></td>
                                    <td class="hw-clip-file"><code><?php echo esc_html($c['file']); ?></code></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="lib-slab" aria-labelledby="aff-tp-h">
                <header class="csh">
                    <h2 class="cst" id="aff-tp-h"><?php esc_html_e('Major Talking Points', 'default'); ?></h2>
                    <div class="cshr">
                        <button type="button" class="cbtn sm" data-hw-copy-all><?php esc_html_e('Copy all talking points', 'default'); ?></button>
                    </div>
                </header>
                <div class="hw-partner-grid hw-partner-grid--3" data-hw-tp-root>
                    <?php foreach ($talking_points as $tp) : ?>
                        <article class="md-well hw-tp-card" data-hw-tp-card>
                            <div class="hw-tp-card__top">
                                <span class="md-chip"><?php echo esc_html($tp['tag']); ?></span>
                                <button type="button" class="cbtn sm" data-hw-copy-card><?php esc_html_e('Copy', 'default'); ?></button>
                            </div>
                            <h3><?php echo esc_html($tp['title']); ?></h3>
                            <ul>
                                <?php foreach ($tp['bullets'] as $b) : ?>
                                    <li><?php echo esc_html($b); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="lib-slab" id="affiliate-apply" aria-labelledby="aff-apply-h">
                <header class="csh">
                    <h2 class="cst" id="aff-apply-h"><?php esc_html_e('Apply to the Affiliate Program', 'default'); ?></h2>
                    <div class="cshr">
                        <span class="clay-pill"><?php esc_html_e('Reviewed Weekly', 'default'); ?></span>
                    </div>
                </header>

                <form class="hw-aff-form" data-hw-aff-form novalidate>
                    <div class="hw-aff-form__grid">
                        <label class="hw-field">
                            <span><?php esc_html_e('Name or Creator Handle', 'default'); ?></span>
                            <input type="text" name="name" required maxlength="120" value="<?php echo esc_attr($user_name); ?>" placeholder="<?php esc_attr_e('e.g. Morgan Vance', 'default'); ?>" />
                        </label>
                        <label class="hw-field">
                            <span><?php esc_html_e('Contact Email', 'default'); ?></span>
                            <input type="email" name="email" required maxlength="160" value="<?php echo esc_attr($user_email); ?>" placeholder="<?php esc_attr_e('you@domain.com', 'default'); ?>" />
                        </label>
                        <label class="hw-field">
                            <span><?php esc_html_e('Primary Platform', 'default'); ?></span>
                            <select name="platform" required>
                                <option value="YouTube"><?php esc_html_e('YouTube', 'default'); ?></option>
                                <option value="TikTok / Reels / Shorts"><?php esc_html_e('TikTok / Reels / Shorts', 'default'); ?></option>
                                <option value="Newsletter / Substack"><?php esc_html_e('Newsletter / Substack', 'default'); ?></option>
                                <option value="Blog / Review Site"><?php esc_html_e('Blog / Review Site', 'default'); ?></option>
                                <option value="Podcast"><?php esc_html_e('Podcast', 'default'); ?></option>
                                <option value="Discord / Community"><?php esc_html_e('Discord / Community', 'default'); ?></option>
                                <option value="Other"><?php esc_html_e('Other', 'default'); ?></option>
                            </select>
                        </label>
                        <label class="hw-field">
                            <span><?php esc_html_e('Approximate Audience Size', 'default'); ?></span>
                            <select name="audience" required>
                                <option value="Under 2,500"><?php esc_html_e('Under 2,500', 'default'); ?></option>
                                <option value="2,500 – 10,000"><?php esc_html_e('2,500 – 10,000', 'default'); ?></option>
                                <option value="10,000 – 50,000"><?php esc_html_e('10,000 – 50,000', 'default'); ?></option>
                                <option value="50,000 – 250,000"><?php esc_html_e('50,000 – 250,000', 'default'); ?></option>
                                <option value="250,000+"><?php esc_html_e('250,000+', 'default'); ?></option>
                            </select>
                        </label>
                    </div>

                    <label class="hw-field">
                        <span><?php esc_html_e('Primary Channel, Newsletter, or Website URL', 'default'); ?></span>
                        <input type="url" name="channel_url" required maxlength="300" placeholder="https://youtube.com/@yourchannel" />
                    </label>

                    <label class="hw-field">
                        <span><?php esc_html_e('How You Plan to Share HearthWrite', 'default'); ?></span>
                        <textarea name="pitch" rows="4" required maxlength="2000" placeholder="<?php esc_attr_e('Tell us about your readers, writers, or video format and which features you plan to highlight.', 'default'); ?>"></textarea>
                    </label>

                    <div class="hw-hp-wrap" aria-hidden="true">
                        <label>
                            <span>Fax</span>
                            <input type="text" name="website_fax" tabindex="-1" autocomplete="off" />
                        </label>
                    </div>

                    <div class="hw-aff-form__foot">
                        <button type="submit" class="cbtn pri" data-hw-aff-submit><?php esc_html_e('Submit Application', 'default'); ?></button>
                        <p class="hw-aff-form__status" role="status" aria-live="polite" data-hw-aff-status></p>
                    </div>
                </form>
            </section>
        </main>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_affiliates', 'hw_affiliates_shortcode');
