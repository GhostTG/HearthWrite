<?php
/**
 * Partner & Marketing Pages:
 *  - Founding Authors (/founding-authors/, [hearthwrite_founding_authors])
 *  - Affiliates & Creator Marketing Kit (/affiliates/, [hearthwrite_affiliates])
 *
 * Self-serve affiliate link generation, tracking, commissions, and payouts
 * live in PHP/monetization/HearthWriteAffiliates.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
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
    function hw_partner_ensure_pages(): void {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $ver = 'hw-partner-pages-v1';
        $stored = function_exists('hw_boot_flag_get')
            ? (string) hw_boot_flag_get('partner_pages_v', 'hw_partner_pages_v', '')
            : (string) get_option('hw_partner_pages_v', '');
        if ($stored === $ver) {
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
            update_option('hw_partner_pages_v', $ver, true);
            if (function_exists('hw_boot_flag_set')) {
                hw_boot_flag_set('partner_pages_v', $ver);
            }
        }
    }
}
add_action('init', 'hw_partner_ensure_pages', 14);

if (!function_exists('hw_partner_body_class')) {
    /**
     * @param array<int,string> $classes
     * @return array<int,string>
     */
    function hw_partner_body_class(array $classes): array {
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

if (!function_exists('hw_partner_affiliates_state')) {
    /**
     * Request-memoized self-serve affiliate dashboard state for the current user.
     *
     * @return array<string,mixed>|null
     */
    function hw_partner_affiliates_state() {
        static $cached_uid = null;
        static $cached_state = null;
        if (!is_user_logged_in() || !function_exists('hw_affiliate_get_dashboard_state')) {
            return null;
        }
        $uid = get_current_user_id();
        if ($cached_uid !== $uid) {
            $cached_uid = $uid;
            $raw = hw_affiliate_get_dashboard_state($uid);
            $cached_state = $raw;
        }
        return $cached_state;
    }
}

if (!function_exists('hw_partner_format_usd_cents')) {
    /**
     * Format integer cents into a USD string (e.g. $50.00).
     */
    function hw_partner_format_usd_cents(int $cents): string {
        $amt = max(0, (int) $cents) / 100;
        return '$' . number_format($amt, 2);
    }
}

if (!function_exists('hw_partner_enqueue_assets')) {
    function hw_partner_enqueue_assets(): void {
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
            $is_aff = hw_partner_is_page('affiliates');
            $logged_in = is_user_logged_in();
            $nonce_action = defined('HW_AFF_NONCE_ACTION') ? (string) HW_AFF_NONCE_ACTION : 'hw_affiliate_self_nonce';
            $dest_urls = [
                'home' => trailingslashit(home_url('/')),
                'founding' => function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('founding-authors', '/founding-authors/') : home_url('/founding-authors/'),
                'explore' => function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('explore', '/explore/') : home_url('/explore/'),
                'premium' => function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('premium', '/premium/') : home_url('/premium/'),
            ];
            wp_enqueue_script('hw-partner-pages', $uri . 'JS/HearthWritePartnerPages.js', [], (string) filemtime($js), true);
            wp_localize_script('hw-partner-pages', 'hwPartner', [
                'ajax' => admin_url('admin-ajax.php'),
                'nonce' => ($is_aff && $logged_in) ? wp_create_nonce($nonce_action) : '',
                'loggedIn' => $logged_in,
                'homeUrl' => $dest_urls['home'],
                'destinations' => $dest_urls,
                'state' => $is_aff ? hw_partner_affiliates_state() : null,
                'i18n' => [
                    'copied' => __('Copied', 'default'),
                    'copy' => __('Copy', 'default'),
                    'copyLink' => __('Copy Link', 'default'),
                    'copyAll' => __('Copy all talking points', 'default'),
                    'copiedAll' => __('All talking points copied', 'default'),
                    'generating' => __('Generating...', 'default'),
                    'generate' => __('Generate My Affiliate Link', 'default'),
                    'saving' => __('Saving...', 'default'),
                    'saveDetails' => __('Save Details', 'default'),
                    'connecting' => __('Connecting...', 'default'),
                    'connectStripe' => __('Connect Stripe Payouts', 'default'),
                    'requestingPayout' => __('Requesting...', 'default'),
                    'requestPayout' => __('Request Payout', 'default'),
                    'instantAccess' => __('Instant Access', 'default'),
                    'suspended' => __('Suspended', 'default'),
                    'standardTier' => __('Standard · 20% / 25%', 'default'),
                    'partnerTier' => __('Partner · 25% / 30%', 'default'),
                    'partnerUnlocked' => __('Partner Tier Unlocked', 'default'),
                    'tierProgressSuffix' => __('conversions to unlock 25% / 30% Partner tier', 'default'),
                    'connectReady' => __('Stripe Payouts Ready', 'default'),
                    'connectIncomplete' => __('Finish Stripe Onboarding', 'default'),
                    'connectNone' => __('Stripe Not Connected', 'default'),
                    'connectUnavailable' => __('Stripe Connect Not Configured', 'default'),
                    'minPayout' => __('$50 minimum payout', 'default'),
                    'payoutReady' => __('Payout Eligible', 'default'),
                    'linkCreated' => __('Your affiliate link is live.', 'default'),
                    'detailsSaved' => __('Channel details saved.', 'default'),
                    'payoutSent' => __('Payout requested.', 'default'),
                    'autoHandle' => __('your-handle', 'default'),
                    'errGeneric' => __('Something went wrong. Please try again.', 'default'),
                ],
            ]);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_partner_enqueue_assets', 42);

if (!function_exists('hw_partner_format_bytes')) {
    function hw_partner_format_bytes(int|float $bytes): string {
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
    function hw_partner_studio_cta_url(): string {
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


if (!function_exists('hw_founding_authors_shortcode')) {
    /**
     * [hearthwrite_founding_authors] — Founding Authors benefits & guidelines page.
     */
    function hw_founding_authors_shortcode(): string {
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
                    <?php
                    $hw_fc_status = function_exists('hw_founding_cohort_status') ? hw_founding_cohort_status() : ['claimed' => 0, 'cap' => 100, 'remaining' => 100, 'is_full' => false];
                    $hw_fc_label = $hw_fc_status['is_full']
                        ? sprintf(__('%1$d / %2$d Founding Seats Claimed · Cohort Closed', 'default'), (int) $hw_fc_status['claimed'], (int) $hw_fc_status['cap'])
                        : sprintf(__('%1$d / %2$d Founding Seats Claimed · %3$d left', 'default'), (int) $hw_fc_status['claimed'], (int) $hw_fc_status['cap'], (int) $hw_fc_status['remaining']);
                    ?>
                    <span class="clay-pill lib-count hw-founding-counter" data-hw-founding-claimed="<?php echo (int) $hw_fc_status['claimed']; ?>" data-hw-founding-cap="<?php echo (int) $hw_fc_status['cap']; ?>"><?php echo esc_html($hw_fc_label); ?></span>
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

require_once __DIR__ . '/HearthWritePartnerPagesAffiliatesView.php';
