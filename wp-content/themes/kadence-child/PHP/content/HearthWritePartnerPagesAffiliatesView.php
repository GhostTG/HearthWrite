<?php
/**
 * Split module from HearthWritePartnerPages.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_marketing_cdn_base_url')) {
    /**
     * Resolve optional CDN base URL (DigitalOcean Spaces / Cloudflare R2) for marketing binaries.
     * Falls back to local theme assets/marketing/ when unset.
     */
    function hw_marketing_cdn_base_url(): string {
        $raw = '';
        if (defined('HW_MARKETING_CDN_BASE_URL') && is_string(HW_MARKETING_CDN_BASE_URL)) {
            $raw = trim(HW_MARKETING_CDN_BASE_URL);
        }
        if ($raw === '') {
            $opt = get_option('hw_marketing_cdn_base_url', '');
            if (is_string($opt)) {
                $raw = trim($opt);
            }
        }
        $filtered = apply_filters('hw_marketing_cdn_base_url', $raw);
        $base = is_string($filtered) ? trim($filtered) : '';
        if ($base === '' || !preg_match('#^https?://#i', $base)) {
            return '';
        }
        return trailingslashit(esc_url_raw($base));
    }
}

if (!function_exists('hw_affiliates_shortcode')) {
    /**
     * [hearthwrite_affiliates] — Affiliates talking points, 1080p B-roll marketing kit & application page.
     * @return mixed
     */
    function hw_affiliates_shortcode() {
        $dir = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $mkt_dir = $dir . 'assets/marketing/';
        $cdn_uri = hw_marketing_cdn_base_url();
        $mkt_uri = $cdn_uri !== '' ? $cdn_uri : ($uri . 'assets/marketing/');

        $master_rel = 'hearthwrite-broll-master-1080p.mp4';
        $zip_rel = 'hearthwrite-affiliate-kit.zip';
        $poster_rel = 'hearthwrite-broll-poster.webp';

        $master_local = is_readable($mkt_dir . $master_rel);
        $zip_local = is_readable($mkt_dir . $zip_rel);
        $poster_local = is_readable($mkt_dir . $poster_rel);
        $master_exists = $cdn_uri !== '' || $master_local;
        $zip_exists = $cdn_uri !== '' || $zip_local;
        $poster_exists = $cdn_uri !== '' || $poster_local;

        $master_size = $master_local ? hw_partner_format_bytes(filesize($mkt_dir . $master_rel)) : '';
        $zip_size = $zip_local ? hw_partner_format_bytes(filesize($mkt_dir . $zip_rel)) : '';
        $master_url = $mkt_uri . $master_rel . ($master_local ? '?v=' . filemtime($mkt_dir . $master_rel) : '');
        $zip_url = $mkt_uri . $zip_rel . ($zip_local ? '?v=' . filemtime($mkt_dir . $zip_rel) : '');
        $poster_url = $poster_exists ? ($mkt_uri . $poster_rel . ($poster_local ? '?v=' . filemtime($mkt_dir . $poster_rel) : '')) : '';

        $clips = [
            ['file' => '01-homepage-clay-shelves.mp4', 'time' => '0:00 – 0:09', 'start' => 0, 'end' => 9.37, 'title' => __('Homepage & Clay Bookshelves', 'default'), 'shows' => __('Live animated Dark Clay walnut homepage, 2.5D hero alcove & bookshelf spotlight, brass-plank rails, genre shelves, Trending, and Weekly Prompt card.', 'default')],
            ['file' => '02-sitewide-themes-ember-obsidian-alabaster.mp4', 'time' => '0:09 – 0:21', 'start' => 9.37, 'end' => 21.12, 'title' => __('Site-Wide Themes (Ember Light, Obsidian & Alabaster)', 'default'), 'shows' => __('Live animated 1080p showcase across Light Clay Ember, Obsidian true-black volcanic basalt, and Alabaster gallery-linen marble.', 'default')],
            ['file' => '03-sitewide-themes-midnight-botanical-crimson.mp4', 'time' => '0:21 – 0:33', 'start' => 21.12, 'end' => 32.73, 'title' => __('Site-Wide Themes (Midnight, Botanical & Crimson)', 'default'), 'shows' => __('Live animated 1080p showcase across Midnight Slate blueprint & steel, Botanical pine-moss trellis, and Crimson velvet damask lacquer.', 'default')],
            ['file' => '04-explore-rankings-discovery.mp4', 'time' => '0:33 – 0:41', 'start' => 32.73, 'end' => 41.23, 'title' => __('Explore Discovery & Multi-Lane Rankings', 'default'), 'shows' => __('Explore discovery grid with genre filters and cover previews, plus Multi-Lane Organic Rankings.', 'default')],
            ['file' => '05-collections-hub.mp4', 'time' => '0:41 – 0:48', 'start' => 41.23, 'end' => 48.23, 'title' => __('Collections Hub & Genre Spotlights', 'default'), 'shows' => __('Collections H3 live hero, Genre Spotlight mantel, and curated reader bookshelves.', 'default')],
            ['file' => '06-library-streak-history.mp4', 'time' => '0:48 – 0:55', 'start' => 48.23, 'end' => 55.23, 'title' => __('Personal Library, Reading Streak & Reader Path', 'default'), 'shows' => __('Personal 2.5D Library shelves, polished Reading Streak flame & Reader Path dashboard, and custom shelves.', 'default')],
            ['file' => '07-story-page-showcase.mp4', 'time' => '0:55 – 1:03', 'start' => 55.23, 'end' => 62.73, 'title' => __('Story Page Showcase', 'default'), 'shows' => __('Raised Clay Story Page hero, stats, Boost & Tip cards, tags, reviews, and interactive Volumes/Chapters Table of Contents.', 'default')],
            ['file' => '08-chapter-reader-4-themes.mp4', 'time' => '1:03 – 1:12', 'start' => 62.73, 'end' => 71.78, 'title' => __('Chapter Reader (4 Reading Surfaces & Controls)', 'default'), 'shows' => __('Distraction-free Lora prose reader with full literary chapter prose cycling smoothly across Dark, Ember, Sepia, and Light surfaces.', 'default')],
            ['file' => '09-studio-overview-import-migrate.mp4', 'time' => '1:12 – 1:20', 'start' => 71.78, 'end' => 80.28, 'title' => __('Author Studio, Certified Import & Migration', 'default'), 'shows' => __('Writing Studio Overview KPIs & Momentum chart, Author Stories wall, and 1-click Certified Serial Migration.', 'default')],
            ['file' => '10-story-manager-desk-insights.mp4', 'time' => '1:20 – 1:29', 'start' => 80.28, 'end' => 89.08, 'title' => __('Story Manager Desk, Insights, Outline & Story Bible', 'default'), 'shows' => __('Three-pane Story Manager writing desk with live local AI-free Writing Insights, Outline tree, Story Bible Index, and Editorial Timeline.', 'default')],
            ['file' => '11-atlas-2d-cartography-all-modes.mp4', 'time' => '1:29 – 1:39', 'start' => 89.08, 'end' => 99.48, 'title' => __('Atlas 2D Cartography (World, Overhauled City, Wilds & Orbital)', 'default'), 'shows' => __('Interactive 2D procedural Atlas cartography showcasing hi-res World biomes, overhauled Pixel City (widened sidewalks, new broadleaf trees & willows), Environment wilds, Interiors, and Solar System maps.', 'default')],
            ['file' => '12-atlas-3d-builder-packs.mp4', 'time' => '1:39 – 1:49', 'start' => 99.48, 'end' => 108.53, 'title' => __('Atlas 3D Diorama, Builder Tools & Genre Packs', 'default'), 'shows' => __('Interactive 3D City & World Atlas dioramas, Sculpt & Stamp Builder tool rail, and Atlas Studio & Genre Pack settings.', 'default')],
            ['file' => '13-author-analytics-suite.mp4', 'time' => '1:49 – 1:56', 'start' => 108.53, 'end' => 115.53, 'title' => __('Author Analytics Suite', 'default'), 'shows' => __('Studio Analytics Overview with reader sparklines, trend curves, retention drop-off curve, and per-chapter ledger.', 'default')],
            ['file' => '14-profile-canvas-rpg-progression.mp4', 'time' => '1:56 – 2:03', 'start' => 115.53, 'end' => 123.03, 'title' => __('Profile Canvas & Dual-Track RPG Progression', 'default'), 'shows' => __('Customizable Profile Canvas Sandbox, Dual-Track RPG Progression (Wanderer & Emberwright) 3D Satin-Heirloom medallions, and Badges.', 'default')],
            ['file' => '15-legendary-first-hearth-sakura.mp4', 'time' => '2:03 – 2:10', 'start' => 123.03, 'end' => 129.99, 'title' => __('Legendary Cosmetics: First Hearth & Moonlit Sakura Shrine', 'default'), 'shows' => __('Smooth 1.0x real-time equipped profile showcase of First Hearth (Founding Author Exclusive 8-piece Sanctuary) and Moonlit Sakura Shrine.', 'default')],
            ['file' => '16-legendary-astral-orrery-neon-signal.mp4', 'time' => '2:10 – 2:17', 'start' => 129.99, 'end' => 136.78, 'title' => __('Legendary Cosmetics: Astral Orrery & Neon Signal 1989', 'default'), 'shows' => __('Smooth 1.0x real-time equipped profile showcase of Astral Orrery (rotating celestial nebula & brass armillary) and Neon Signal 1989 (3D synthwave cyber-HUD).', 'default')],
            ['file' => '17-legendary-tiffany-kintsugi.mp4', 'time' => '2:17 – 2:24', 'start' => 136.78, 'end' => 143.61, 'title' => __('Legendary Cosmetics: Tiffany Conservatory & Kintsugi Ink & Ember', 'default'), 'shows' => __('Smooth 1.0x real-time equipped profile showcase of Tiffany Conservatory (stained-glass lantern sanctuary) and Kintsugi Ink & Ember (24k gold-leaf stoneware).', 'default')],
            ['file' => '18-cosmetics-shop-loadout.mp4', 'time' => '2:24 – 2:31', 'start' => 143.61, 'end' => 151.11, 'title' => __('Cosmetics Shop, Rarity Tiers & Loadout Organizer', 'default'), 'shows' => __('Full Cosmetics Shop browsing Grand Bundles, Site-Wide Themes, Avatar Frames, enlarged Embers pricing, and the Loadout Organizer.', 'default')],
            ['file' => '19-communities-social-messages.mp4', 'time' => '2:31 – 2:40', 'start' => 151.11, 'end' => 159.91, 'title' => __('Communities, Social Feed, Messages & Notifications', 'default'), 'shows' => __('Genre & craft Communities hall, live Social activity feed, direct Messages, and Notifications center.', 'default')],
            ['file' => '20-contests-arena-jobs-roadmap.mp4', 'time' => '2:40 – 2:49', 'start' => 159.91, 'end' => 168.71, 'title' => __('Weekly Prompts, Writing Arena, Jobs Board & Roadmap', 'default'), 'shows' => __('Weekly Prompt hub & archive, escrowed Peer Jobs Board for beta readers & editors, and Community Suggestions.', 'default')],
            ['file' => '21-monetization-premium-wallet.mp4', 'time' => '2:49 – 2:56', 'start' => 168.71, 'end' => 175.51, 'title' => __('Monetization, Premium Plans & Embers/Wisps Wallet', 'default'), 'shows' => __('Reader ($4.99) & Author ($9.99) Premium plans with Monthly/Annual toggle, Embers & Wisps Wallet ledger, and Studio payouts.', 'default')],
            ['file' => '22-founding-authors-guidebook-settings.mp4', 'time' => '2:56 – 3:04', 'start' => 175.51, 'end' => 184.31, 'title' => __('Founding Authors, Guidebook, Originality & Settings', 'default'), 'shows' => __('First 100 Founding Authors cohort page, Guidebook, Anti-Piracy & Originality pledge, and Account Settings.', 'default')],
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
                            <p><?php esc_html_e('Smooth 1920×1080 30fps silent H.264 MP4 (3:04) touring every page and feature of HearthWrite—all 6 site-wide themes (Ember Dark/Light, Obsidian, Alabaster, Midnight, Botanical, Crimson), Explore & Rankings, Collections, Library, Story Page, 4-theme Chapter Reader, Author Studio & Story Manager, Atlas 2D & 3D, Analytics, Profile RPG, live animated showcases of all 6 Legendary Cosmetics, Shop & Loadout, Communities, Social, Messages, Weekly Prompts, Jobs Board, Premium, Wallet, Founding Authors, Guidebook, and Settings.', 'default'); ?></p>
                            <div class="hw-dl-meta">
                                <span class="md-chip">1920×1080</span>
                                <span class="md-chip"><?php esc_html_e('30 fps · 3:04', 'default'); ?></span>
                                <span class="md-chip"><?php esc_html_e('22 Scenes', 'default'); ?></span>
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
                            <p><?php esc_html_e('Includes all 22 individual pre-cut 1080p feature MP4 clips, 24 crisp 1080p PNG stills (including every site-wide theme and all 6 Legendary Cosmetics), dark/light/flame vector SVG logos, CLIP-INDEX.txt, and TALKING-POINTS.txt.', 'default'); ?></p>
                            <div class="hw-dl-meta">
                                <span class="md-chip"><?php esc_html_e('22 Clips · 24 Stills · 3 SVGs', 'default'); ?></span>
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

