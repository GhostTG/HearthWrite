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
    /** @return void */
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
    /**
 * @param array<int, string> $classes
 * @return array<int, string>
 */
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
    /**
 * @param int $cents
 * @return string
 */
function hw_partner_format_usd_cents($cents) {
        $amt = max(0, (int) $cents) / 100;
        return '$' . number_format($amt, 2);
    }
}

if (!function_exists('hw_partner_enqueue_assets')) {
    /** @return void */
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
    /**
 * @param int $bytes
 * @return string
 */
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
    /** @return string */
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


if (!function_exists('hw_founding_authors_shortcode')) {
    /**
     * [hearthwrite_founding_authors] — Founding Authors benefits & guidelines page.
     */
    /** @return string */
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
    /** @return string */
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

        $is_logged_in = is_user_logged_in();
        $aff_state = $is_logged_in ? hw_partner_affiliates_state() : null;
        $backend_ready = is_array($aff_state);
        $has_link = $backend_ready && !empty($aff_state['has_link']);
        $aff_status = $has_link ? (string) ($aff_state['status'] ?? 'active') : 'none';
        $is_suspended = ($aff_status === 'suspended');
        $aff_tier = $has_link ? (string) ($aff_state['tier'] ?? 'standard') : 'standard';
        $aff_rates = ($backend_ready && isset($aff_state['rates']) && is_array($aff_state['rates']))
            ? $aff_state['rates']
            : ['reader_pct' => ($aff_tier === 'partner' ? 25 : 20), 'author_pct' => ($aff_tier === 'partner' ? 30 : 25), 'ember_bonus_pct' => 10];
        $aff_stats = ($backend_ready && isset($aff_state['stats']) && is_array($aff_state['stats'])) ? $aff_state['stats'] : [];
        $aff_clicks = (int) ($aff_stats['clicks'] ?? 0);
        $aff_signups = (int) ($aff_stats['signups'] ?? 0);
        $aff_conversions = (int) ($aff_stats['conversions'] ?? 0);
        $aff_pending_cents = (int) ($aff_stats['pending_cents'] ?? 0);
        $aff_payable_cents = (int) ($aff_stats['payable_cents'] ?? 0);
        $aff_paid_cents = (int) ($aff_stats['paid_cents'] ?? 0);
        $partner_threshold = max(1, (int) ($aff_stats['partner_threshold'] ?? (defined('HW_AFF_PARTNER_THRESHOLD') ? HW_AFF_PARTNER_THRESHOLD : 25)));
        $payout_min_cents = max(100, (int) ($aff_stats['payout_min_cents'] ?? (defined('HW_AFF_PAYOUT_MIN_CENTS') ? HW_AFF_PAYOUT_MIN_CENTS : 5000)));
        $aff_connect = ($backend_ready && isset($aff_state['stripe_connect']) && is_array($aff_state['stripe_connect'])) ? $aff_state['stripe_connect'] : [];
        $connect_configured = !empty($aff_connect['configured']);
        $payouts_enabled = !empty($aff_connect['payouts_enabled']);
        $details_submitted = !empty($aff_connect['details_submitted']);
        $can_request_payout = !$is_suspended && !empty($aff_state['can_request_payout']);
        $allowed_platforms = ($backend_ready && !empty($aff_state['allowed_platforms']) && is_array($aff_state['allowed_platforms']))
            ? $aff_state['allowed_platforms']
            : (function_exists('hw_affiliate_allowed_platforms')
                ? hw_affiliate_allowed_platforms()
                : ['YouTube', 'TikTok / Reels / Shorts', 'Newsletter / Substack', 'Blog / Review Site', 'Podcast', 'Discord / Community', 'Other']);
        $suggested_code = $backend_ready ? (string) ($aff_state['suggested_code'] ?? '') : '';
        $current_platform = $backend_ready ? (string) ($aff_state['platform'] ?? '') : '';
        $current_channel_url = $backend_ready ? (string) ($aff_state['channel_url'] ?? '') : '';
        $home_base = trailingslashit(home_url('/'));
        $preview_handle = $suggested_code !== '' ? $suggested_code : __('your-handle', 'default');
        $preview_url = $home_base . '?ref=' . $preview_handle;
        $aff_code = $has_link ? (string) ($aff_state['code'] ?? '') : '';
        $active_ref_url = '';
        if ($has_link) {
            $active_ref_url = (string) ($aff_state['referral_url'] ?? '');
            if ($active_ref_url === '' && $aff_code !== '') {
                $active_ref_url = function_exists('hw_affiliate_build_url')
                    ? hw_affiliate_build_url($aff_code, '/')
                    : add_query_arg('ref', rawurlencode($aff_code), $home_base);
            }
        }

        $hub_pill_text = __('Instant Access', 'default');
        $hub_pill_class = 'clay-pill';
        if ($has_link) {
            if ($is_suspended) {
                $hub_pill_text = __('Suspended', 'default');
                $hub_pill_class = 'clay-pill hw-aff-pill--suspended';
            } elseif ($aff_tier === 'partner') {
                $hub_pill_text = __('Partner · 25% / 30%', 'default');
                $hub_pill_class = 'clay-pill hw-aff-pill--partner';
            } else {
                $hub_pill_text = __('Standard · 20% / 25%', 'default');
                $hub_pill_class = 'clay-pill hw-aff-pill--standard';
            }
        }

        $aff_hub_return = (function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('affiliates', '/affiliates/')
            : home_url('/affiliates/')) . '#affiliate-hub';
        $login_base = function_exists('hw_auth_login_url')
            ? hw_auth_login_url()
            : (function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('login', '/login/') : wp_login_url());
        $register_base = function_exists('hw_auth_register_url')
            ? hw_auth_register_url()
            : (function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('register', '/register/') : wp_registration_url());
        $aff_login_url = add_query_arg('redirect_to', rawurlencode($aff_hub_return), $login_base);
        $aff_register_url = add_query_arg('redirect_to', rawurlencode($aff_hub_return), $register_base);

        $tier_pct = ($aff_tier === 'partner')
            ? 100
            : (int) min(100, round(($aff_conversions / $partner_threshold) * 100));
        $tier_label = ($aff_tier === 'partner')
            ? __('Partner Tier Unlocked', 'default')
            : sprintf(__('%1$d / %2$d conversions to unlock 25%% / 30%% Partner tier', 'default'), $aff_conversions, $partner_threshold);
        $tier_rates_text = sprintf(
            __('%1$d%% Reader · %2$d%% Author', 'default'),
            (int) ($aff_rates['reader_pct'] ?? 20),
            (int) ($aff_rates['author_pct'] ?? 25)
        );
        if (!$connect_configured) {
            $connect_pill_text = __('Stripe Connect Not Configured', 'default');
            $connect_pill_class = 'md-chip';
        } elseif ($payouts_enabled) {
            $connect_pill_text = __('Stripe Payouts Ready', 'default');
            $connect_pill_class = 'md-chip hw-aff-chip--ok';
        } elseif ($details_submitted || !empty($aff_connect['account_id'])) {
            $connect_pill_text = __('Finish Stripe Onboarding', 'default');
            $connect_pill_class = 'md-chip hw-aff-chip--warn';
        } else {
            $connect_pill_text = __('Stripe Not Connected', 'default');
            $connect_pill_class = 'md-chip';
        }
        $meets_min_payout = ($aff_payable_cents >= $payout_min_cents);

        ob_start();
        ?>
        <main class="hw-partner md hw-affiliates" id="affiliates">
            <div class="lib-top">
                <h1 class="lib-h1"><?php esc_html_e('Affiliates & Creator Kit', 'default'); ?></h1>
                <div class="lib-top-r">
                    <a class="cbtn" href="#marketing-kit"><?php esc_html_e('B-Roll Kit', 'default'); ?></a>
                    <a class="cbtn pri" href="#affiliate-hub"><?php esc_html_e('Get Your Link', 'default'); ?></a>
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
                                <tr class="hw-clip-row" data-hw-clip-row data-hw-clip-start="<?php echo esc_attr((string) $c['start']); ?>" data-hw-clip-end="<?php echo esc_attr((string) $c['end']); ?>">
                                    <td class="hw-clip-tc">
                                        <?php if ($master_exists) : ?>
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

            <section class="lib-slab" id="affiliate-hub" aria-labelledby="aff-hub-h" data-hw-aff-hub>
                <header class="csh">
                    <h2 class="cst" id="aff-hub-h"><?php esc_html_e('Your Affiliate Link', 'default'); ?></h2>
                    <div class="cshr">
                        <span class="<?php echo esc_attr($hub_pill_class); ?>" data-hw-aff-header-pill><?php echo esc_html($hub_pill_text); ?></span>
                    </div>
                </header>

                <?php if (!$is_logged_in) : ?>
                    <div class="md-well hw-aff-guest">
                        <p class="hw-aff-guest__copy"><?php esc_html_e('Anyone with a free HearthWrite account can generate a personal referral link immediately—earn 20% recurring on Reader Premium, 25% on Author Premium (auto-upgrading to 25% / 30% at 25+ conversions), and a +10% bonus on each referred member\'s first Ember pack.', 'default'); ?></p>
                        <div class="hw-aff-guest__actions">
                            <a class="cbtn pri" href="<?php echo esc_url($aff_login_url); ?>"><?php esc_html_e('Sign In to Get Your Link', 'default'); ?></a>
                            <a class="cbtn" href="<?php echo esc_url($aff_register_url); ?>"><?php esc_html_e('Create Free Account', 'default'); ?></a>
                        </div>
                    </div>
                <?php elseif (!$backend_ready) : ?>
                    <div class="md-well hw-aff-guest">
                        <p class="hw-aff-guest__copy"><?php esc_html_e('Self-serve affiliate tools are currently initializing. Please refresh this page shortly.', 'default'); ?></p>
                    </div>
                <?php else : ?>
                    <div class="md-well hw-aff-gen" data-hw-aff-state="create"<?php echo $has_link ? ' hidden' : ''; ?>>
                        <form class="hw-aff-form" data-hw-aff-create-form novalidate>
                            <div class="hw-aff-gen__grid">
                                <label class="hw-field hw-field--code">
                                    <span><?php esc_html_e('Custom Handle (Optional)', 'default'); ?></span>
                                    <input type="text" name="custom_code" maxlength="24" autocomplete="off" spellcheck="false" pattern="[a-zA-Z0-9_-]{3,24}" placeholder="<?php echo esc_attr($preview_handle); ?>" data-hw-aff-code-input />
                                    <span class="hw-aff-url-preview" data-hw-aff-code-preview><?php echo esc_html($preview_url); ?></span>
                                </label>
                                <label class="hw-field">
                                    <span><?php esc_html_e('Primary Platform (Optional)', 'default'); ?></span>
                                    <select name="platform">
                                        <option value=""><?php esc_html_e('Select platform (optional)', 'default'); ?></option>
                                        <?php foreach ($allowed_platforms as $plat) : ?>
                                            <option value="<?php echo esc_attr($plat); ?>"><?php echo esc_html($plat); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="hw-field">
                                    <span><?php esc_html_e('Channel or Site URL (Optional)', 'default'); ?></span>
                                    <input type="url" name="channel_url" maxlength="300" placeholder="https://youtube.com/@yourchannel" />
                                </label>
                            </div>
                            <div class="hw-aff-form__foot">
                                <button type="submit" class="cbtn pri" data-hw-aff-create-btn><?php esc_html_e('Generate My Affiliate Link', 'default'); ?></button>
                                <p class="hw-aff-form__status" role="status" aria-live="polite" data-hw-aff-create-status></p>
                            </div>
                        </form>
                    </div>

                    <div class="hw-aff-dash" data-hw-aff-state="dashboard"<?php echo !$has_link ? ' hidden' : ''; ?>>
                        <div class="md-well hw-aff-notice hw-aff-notice--suspended" data-hw-aff-suspended-banner<?php echo !$is_suspended ? ' hidden' : ''; ?>>
                            <strong class="hw-aff-notice__title"><?php esc_html_e('Affiliate Link Suspended', 'default'); ?></strong>
                            <p class="hw-aff-notice__copy"><?php esc_html_e('This affiliate link is currently suspended. Referral tracking, link generation, and payout requests are disabled while suspended.', 'default'); ?></p>
                        </div>

                        <div class="md-well hw-aff-link-box">
                            <div class="hw-aff-dest-row" role="group" aria-label="<?php esc_attr_e('Referral link destination', 'default'); ?>">
                                <button type="button" class="hw-dest-btn is-active" data-hw-aff-dest="home" aria-pressed="true"><?php esc_html_e('Homepage', 'default'); ?></button>
                                <button type="button" class="hw-dest-btn" data-hw-aff-dest="founding" aria-pressed="false"><?php esc_html_e('Founding Authors', 'default'); ?></button>
                                <button type="button" class="hw-dest-btn" data-hw-aff-dest="explore" aria-pressed="false"><?php esc_html_e('Explore', 'default'); ?></button>
                                <button type="button" class="hw-dest-btn" data-hw-aff-dest="premium" aria-pressed="false"><?php esc_html_e('Premium', 'default'); ?></button>
                            </div>
                            <div class="hw-aff-link-row">
                                <input type="text" readonly class="hw-aff-url-input" data-hw-aff-url-input value="<?php echo esc_attr($active_ref_url); ?>" aria-label="<?php esc_attr_e('Your referral link', 'default'); ?>" />
                                <button type="button" class="cbtn pri hw-aff-copy-btn" data-hw-aff-copy-link<?php echo $is_suspended ? ' disabled' : ''; ?>><?php esc_html_e('Copy Link', 'default'); ?></button>
                            </div>
                            <p class="hw-aff-form__status hw-aff-link-status" role="status" aria-live="polite" data-hw-aff-link-status></p>
                        </div>

                        <div class="hw-partner-grid hw-aff-metrics-grid">
                            <article class="md-well hw-aff-metric">
                                <span class="hw-aff-metric__label"><?php esc_html_e('Clicks', 'default'); ?></span>
                                <strong class="hw-aff-metric__val" data-hw-aff-stat="clicks"><?php echo esc_html(number_format_i18n($aff_clicks)); ?></strong>
                            </article>
                            <article class="md-well hw-aff-metric">
                                <span class="hw-aff-metric__label"><?php esc_html_e('Signups', 'default'); ?></span>
                                <strong class="hw-aff-metric__val" data-hw-aff-stat="signups"><?php echo esc_html(number_format_i18n($aff_signups)); ?></strong>
                            </article>
                            <article class="md-well hw-aff-metric">
                                <span class="hw-aff-metric__label"><?php esc_html_e('Conversions', 'default'); ?></span>
                                <strong class="hw-aff-metric__val" data-hw-aff-stat="conversions"><?php echo esc_html(number_format_i18n($aff_conversions)); ?></strong>
                            </article>
                            <article class="md-well hw-aff-metric">
                                <span class="hw-aff-metric__label"><?php esc_html_e('Pending (30d Hold)', 'default'); ?></span>
                                <strong class="hw-aff-metric__val" data-hw-aff-stat="pending"><?php echo esc_html(hw_partner_format_usd_cents($aff_pending_cents)); ?></strong>
                            </article>
                            <article class="md-well hw-aff-metric hw-aff-metric--accent">
                                <span class="hw-aff-metric__label"><?php esc_html_e('Payable Balance', 'default'); ?></span>
                                <strong class="hw-aff-metric__val" data-hw-aff-stat="payable"><?php echo esc_html(hw_partner_format_usd_cents($aff_payable_cents)); ?></strong>
                            </article>
                            <article class="md-well hw-aff-metric">
                                <span class="hw-aff-metric__label"><?php esc_html_e('Total Paid', 'default'); ?></span>
                                <strong class="hw-aff-metric__val" data-hw-aff-stat="paid"><?php echo esc_html(hw_partner_format_usd_cents($aff_paid_cents)); ?></strong>
                            </article>
                        </div>

                        <div class="md-well hw-aff-bar">
                            <div class="hw-aff-tier">
                                <div class="hw-aff-tier__head">
                                    <span class="hw-aff-tier__label" data-hw-aff-tier-label><?php echo esc_html($tier_label); ?></span>
                                    <span class="md-chip" data-hw-aff-tier-rates><?php echo esc_html($tier_rates_text); ?></span>
                                </div>
                                <div class="hw-aff-progress" role="progressbar" aria-label="<?php esc_attr_e('Partner tier progress', 'default'); ?>" aria-valuemin="0" aria-valuemax="<?php echo esc_attr((string) $partner_threshold); ?>" aria-valuenow="<?php echo esc_attr((string) min($aff_conversions, $partner_threshold)); ?>" data-hw-aff-tier-bar>
                                    <span class="hw-aff-progress__fill" data-hw-aff-tier-fill style="width: <?php echo esc_attr((string) $tier_pct); ?>%"></span>
                                </div>
                            </div>

                            <div class="hw-aff-payout">
                                <div class="hw-aff-payout__info">
                                    <span class="<?php echo esc_attr($connect_pill_class); ?>" data-hw-aff-connect-pill><?php echo esc_html($connect_pill_text); ?></span>
                                    <span class="md-chip<?php echo $meets_min_payout ? ' hw-aff-chip--ok' : ''; ?>" data-hw-aff-min-pill><?php echo esc_html($meets_min_payout ? __('Payout Eligible', 'default') : __('$50 minimum payout', 'default')); ?></span>
                                </div>
                                <div class="hw-aff-payout__actions">
                                    <button type="button" class="cbtn" data-hw-aff-connect-btn<?php echo $payouts_enabled ? ' hidden' : ''; ?><?php echo $is_suspended ? ' disabled' : ''; ?>><?php esc_html_e('Connect Stripe Payouts', 'default'); ?></button>
                                    <button type="button" class="cbtn pri" data-hw-aff-payout-btn<?php echo !$payouts_enabled ? ' hidden' : ''; ?><?php echo !$can_request_payout ? ' disabled' : ''; ?>><?php esc_html_e('Request Payout', 'default'); ?></button>
                                </div>
                            </div>
                            <p class="hw-aff-form__status hw-aff-payout__status" role="status" aria-live="polite" data-hw-aff-payout-status></p>
                        </div>

                        <details class="md-well hw-aff-details">
                            <summary class="hw-aff-details__sum">
                                <span><?php esc_html_e('Channel Details (Optional)', 'default'); ?></span>
                                <span class="hw-aff-details__chev" aria-hidden="true"></span>
                            </summary>
                            <form class="hw-aff-form hw-aff-details__body" data-hw-aff-profile-form novalidate>
                                <div class="hw-aff-form__grid">
                                    <label class="hw-field">
                                        <span><?php esc_html_e('Primary Platform (Optional)', 'default'); ?></span>
                                        <select name="platform" data-hw-aff-profile-platform>
                                            <option value=""><?php esc_html_e('Select platform (optional)', 'default'); ?></option>
                                            <?php foreach ($allowed_platforms as $plat) : ?>
                                                <option value="<?php echo esc_attr($plat); ?>"<?php selected($current_platform, $plat); ?>><?php echo esc_html($plat); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <label class="hw-field">
                                        <span><?php esc_html_e('Channel or Site URL (Optional)', 'default'); ?></span>
                                        <input type="url" name="channel_url" maxlength="300" value="<?php echo esc_attr($current_channel_url); ?>" placeholder="https://youtube.com/@yourchannel" data-hw-aff-profile-url />
                                    </label>
                                </div>
                                <div class="hw-aff-form__foot">
                                    <button type="submit" class="cbtn sm" data-hw-aff-profile-btn<?php echo $is_suspended ? ' disabled' : ''; ?>><?php esc_html_e('Save Details', 'default'); ?></button>
                                    <p class="hw-aff-form__status" role="status" aria-live="polite" data-hw-aff-profile-status></p>
                                </div>
                            </form>
                        </details>
                    </div>
                <?php endif; ?>
            </section>
        </main>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_affiliates', 'hw_affiliates_shortcode');
