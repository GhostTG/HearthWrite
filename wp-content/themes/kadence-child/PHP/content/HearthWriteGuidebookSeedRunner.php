<?php
/**
 * Split module from HearthWriteGuidebookSeed.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_guidebook_migrate_v14')) {
    /**
     * Update only exact, unedited v13 seed definitions. False requests a retry
     * after a WordPress write error; missing and edited articles are skipped.
     */
    /** @param array<string, list<string>>|null $reviewed_baselines */
    function hw_guidebook_migrate_v14(?array $reviewed_baselines = null): bool {
        // SHA-256 of the complete v13 definitions, with the site root replaced
        // by https://hw-seed.invalid/. The second hash is the local v13 variant.
        $baselines = [
            'lexicon-how-to-read-scores' => ['e2aa86facab3f85aede3fdc2a9cdd307d561f3f7e5cc6111a2d5a64a059611a2', 'da2059cfa906c6829e563de886b9c8684359321cbabb7f72db8424a6908d1faf'],
            'how-discovery-decides' => ['4f7952bb027b8c6ce54a7bf63dde2d665fef2fd5911ba4a2343d5ca1560eb5b6', 'c473f73d55d378bf798a1dd6fb33cc263281924ebb9ab8cb52d76550eb55a6e2'],
            'what-is-momentum' => ['5b0de0c593a854157df83ba6b6bba33d198c978b43beda06800de1e62c46fef0', '73489b343a9dfa5ae9a7546ee209c8671d93998ebed7676090739a042d7ce696'],
            'hidden-gem-bingeable-acclaim' => ['1fe383bbf674bded261f17240c53215da74096c42ba81374dfa9092d4849a360', '0579730fb773099c06a69982ea5d63fbcab1a87705e199b7824ebf3274a34290'],
            'popular-vs-rising' => ['6a760bf826354e107f2b70e41e880f8ebeff6ec59f74fa7e069279ec8c74ca40', 'b595aadee82c1bc0b136170d4f1eb3bb56adc6ada3c8ffcb57840e170b2e22c7'],
            'confidence-and-snapshots' => ['2190e7a1d7a942b25b40e98123c8b9c10841f3c091073d2681dcbb6673b8cb3d', '79d255b3b1d11f1a25ad60405a9dec808097e127cdfda392befed885c7518928'],
            'using-explore' => ['797fe06ef1540b718b6eba1605cf0bebd270343ddd19a2ffdf278cf4221375f7'],
            'using-rankings' => ['04218a39dc30e7996109cb3cfbb9ff9dc922eb999002ce9f50b7203d088e60cf'],
            'momentum' => ['06da3e93c02758bc9b20e9ae5ccb36468fbb14fea5262bdaef00800bacc4dae3', '537ab0ec55dce2c04b53157fe9b6c8129f3be4e820a925e69fbba558925ff30b'],
            'popular' => ['f86c85204c42500cbada2a5a597b8e66d166e3c635a1bef7157d6a29c26b66c8', '8fb9338a4b2089d1046f0991601e6d2db396d5d18d6dab3ee374cca197cffcfd'],
            'hidden-gem' => ['e996535fc155e1a24909a2dfd14ed0d7fa128a8498c06cbd6c8eda31f2ee8f70', '9aaf3dd0d1e15e277b0709e5bffd7014ebc1f4e4151104bcfacd0d92f791ab57'],
            'confidence' => ['a7fab947b79dafd5aa41376867b008e1eb14888b02aa7391d6bdb5348721a7f8', 'b836dec1d1ab0d81dfafa1b5b459c5e635e0d9550a60d5ec5bf523925dbfbaca'],
            'discovery-and-shelves' => ['c9a4ebbcb072799797f4ee9a9a116a7b3c3fd1c70605f0ea823d755a58226685', '16eb09f7eb0aa84222e95b306520d9de2b88c6441e57dc91c5d423e21981dccc'],
            'creating-a-story' => ['87ba65d07ad7e626faaf93b97c549630cf6384185ed72553b6a55ffbeeda6f34'],
            'importing-a-story' => ['bcf93375fdec50a8cea12cd99ae9e51b9755960dae0f70d687df9f847b1c8cd1'],
            'creating-and-scheduling-chapters' => ['d10c6bd033bd1f6108663edbdae4a0cdc0fcc2da07b7e9cdcfc101ec7dc6ef64'],
            'managing-a-story' => ['ba3f86c53ee1876ecf01fd3b9305a4c4d6e7d9bd5780dffa1d07674aa4310cf2'],
            'author-dashboard' => ['cb05742cca8d0ebc13091a40ff66bd4a410472a892abcd9cdd01e9821eeab171'],
            'understanding-analytics' => ['2282bf967010f803d3d594773e31a22c3c61ec6c90487542368c523be2ef3da5'],
        ];
        if ($reviewed_baselines !== null) {
            $baselines = $reviewed_baselines;
        }
        if (!taxonomy_exists(HW_GUIDE_SECTION_TAX) || !taxonomy_exists(HW_GUIDE_TAG_TAX) || !post_type_exists(HW_GUIDE_CPT)) {
            return false;
        }
        $root = home_url('/');
        $marker = 'https://hw-seed.invalid/';
        if (!$root || $root === $marker) {
            return false;
        }
        $ok = true;
        foreach (hw_guidebook_seed_defs() as $def) {
            $slug = (string) $def['slug'];
            if (!isset($baselines[$slug])) {
                continue;
            }
            $post = get_page_by_path($slug, OBJECT, HW_GUIDE_CPT);
            if (!$post instanceof WP_Post || $post->post_status !== 'publish' || $post->post_name !== $slug || (int) $post->post_parent !== 0 || $post->post_password !== '') {
                continue;
            }
            $sections = wp_get_object_terms($post->ID, HW_GUIDE_SECTION_TAX, ['fields' => 'slugs']);
            $tags = wp_get_object_terms($post->ID, HW_GUIDE_TAG_TAX, ['fields' => 'ids']);
            if (is_wp_error($sections) || is_wp_error($tags)) {
                $ok = false;
                continue;
            }
            if (count($sections) !== 1 || $tags) {
                continue;
            }
            $meta = get_post_meta($post->ID);
            $allowed = ['_edit_lock', '_edit_last', 'hw_guide_audience', 'hw_guide_subtitle', 'hw_guide_feature_url', 'hw_guide_feature_label'];
            if (array_diff(array_keys($meta), $allowed)
                || !isset($meta['hw_guide_audience'], $meta['hw_guide_subtitle'])
                || count($meta['hw_guide_audience']) !== 1 || count($meta['hw_guide_subtitle']) !== 1
                || (isset($meta['hw_guide_feature_url']) && count($meta['hw_guide_feature_url']) !== 1)
                || (isset($meta['hw_guide_feature_label']) && count($meta['hw_guide_feature_label']) !== 1)) {
                continue;
            }
            $stored = [
                'slug' => $post->post_name,
                'title' => $post->post_title,
                'section' => $sections[0],
                'audience' => $meta['hw_guide_audience'][0],
                'subtitle' => $meta['hw_guide_subtitle'][0],
                'menu_order' => (int) $post->menu_order,
            ];
            // The seeded excerpt and subtitle are identical; compare both.
            if ($post->post_excerpt !== $stored['subtitle']) {
                continue;
            }
            if (isset($meta['hw_guide_feature_url'])) {
                $stored['feature_url'] = $meta['hw_guide_feature_url'][0];
            }
            if (isset($meta['hw_guide_feature_label'])) {
                $stored['feature_label'] = $meta['hw_guide_feature_label'][0];
            }
            $stored['body'] = $post->post_content;
            $json = json_encode($stored, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json === false || strpos($json, $marker) !== false) {
                continue;
            }
            $fingerprint = hash('sha256', str_replace($root, $marker, $json));
            if (!in_array($fingerprint, $baselines[$slug], true)) {
                continue;
            }
            $subtitle = sanitize_text_field((string) ($def['subtitle'] ?? ''));
            if ($post->post_content === (string) $def['body'] && $post->post_excerpt === $subtitle) {
                continue;
            }
            $result = wp_update_post(wp_slash([
                'ID' => $post->ID,
                'post_content' => (string) $def['body'],
                'post_excerpt' => (string) ($def['subtitle'] ?? ''),
            ]), true);
            if (is_wp_error($result) || !$result) {
                $ok = false;
                continue;
            }
            if ($stored['subtitle'] !== $subtitle) {
                update_post_meta($post->ID, 'hw_guide_subtitle', wp_slash($subtitle));
                if (get_post_meta($post->ID, 'hw_guide_subtitle', true) !== $subtitle) {
                    $ok = false;
                }
            }
        }
        return $ok;
    }
}

if (!function_exists('hw_guidebook_migrate_reviewed_copy')) {
    /** Explicit repair of unchanged shipped copy; never a force refresh or an admin hook. */
    function hw_guidebook_migrate_reviewed_copy(): bool {
        return hw_guidebook_migrate_v14([
            'using-explore' => ['60a1bdd6fc183893b8c472161782acd8a187215532b35dc201b45a6a5858cbdb'],
            'using-collections' => ['d6f21e4a064cc6c1b02c4e30281f3accb156e60201747137bc68a1469d7e6cb1'],
            'continue-reading-and-library' => ['01bf1ed12ce860ce414f952765344425ffbff2f595eff4d0c7f2fcd01d79bda6'],
            'creating-a-story' => ['13585b751f20c0a08b0802c44b122b9c402b42b6057fb3d0e08c4a782431a615'],
            'creating-and-scheduling-chapters' => ['ec33537b29670892b6343f51442d3d86aeb143835fb2f1dbf72d47dc1af946dc'],
            'managing-a-story' => ['8f3727ad7a9a36ea363ae40f376611ab80bfe1b9aba12cf6ece750bfdecc4b82'],
            'author-dashboard' => ['7b29668fd564f6684ae6642d14017d02dd819b2b50f34bb5518f520e21afdd7d'],
        ]);
    }
}

if (!function_exists('hw_guidebook_default_tags_for_slug')) {
    /**
     * Curated hw_guide_tag keywords for seeded Guidebook articles so tag search & facets work out of the box.
     *
     * @param string $slug
     * @param string $section
     * @return list<string>
     */
    function hw_guidebook_default_tags_for_slug(string $slug, string $section = ''): array {
        $map = [
            'what-is-hearthwrite' => ['getting-started', 'overview', 'serials'],
            'getting-started' => ['getting-started', 'onboarding', 'basics'],
            'account-settings' => ['settings', 'account', 'password', 'email'],
            'pausing-and-deleting' => ['account', 'privacy', 'delete', 'pause'],
            'privacy-and-content-prefs' => ['privacy', 'mature', 'filters', 'content-warnings'],
            'notification-preferences' => ['notifications', 'email', 'digest', 'alerts'],
            'your-profile' => ['profile', 'avatar', 'banner', 'layout'],
            'notifications-inbox' => ['notifications', 'inbox', 'alerts'],
            'member-follows-and-friends' => ['follows', 'friends', 'social'],
            'direct-messages' => ['messages', 'dm', 'chat'],
            'dm-privacy' => ['messages', 'dm', 'privacy'],
            'blocking-members' => ['blocking', 'safety', 'mute'],
            'streaks-and-graces' => ['streaks', 'graces', 'freezes', 'wanderer', 'emberwright'],
            'daily-and-weekly-goals' => ['quests', 'goals', 'xp', 'wisps'],
            'wanderer-and-emberwright' => ['xp', 'wanderer', 'emberwright', 'progression', 'ranks'],
            'tiered-badges' => ['seals', 'badges', 'tiers', 'wisps'],
            'finding-stories' => ['discovery', 'explore', 'collections', 'reading'],
            'using-explore' => ['explore', 'filters', 'tags', 'search'],
            'using-collections' => ['collections', 'shelves', 'discovery'],
            'using-rankings' => ['rankings', 'scores', 'collections'],
            'reading-a-story' => ['reader', 'chapters', 'bookmarks'],
            'continue-reading-and-library' => ['library', 'shelves', 'lists', 'continue-reading'],
            'ratings-and-reviews' => ['ratings', 'reviews', 'stars'],
            'creating-a-story' => ['studio', 'create-story', 'publishing', 'author'],
            'importing-a-story' => ['import', 'royal-road', 'epub', 'docx', 'migration'],
            'originality' => ['originality', 'import', 'verification', 'trust'],
            'creating-and-scheduling-chapters' => ['chapters', 'scheduling', 'drafts', 'publishing'],
            'managing-a-story' => ['studio', 'story-manager', 'editing'],
            'solo-studio-and-craft-studies' => ['solo-studio', 'craft-studies', 'sprints', 'drills'],
            'story-manager-and-atlas' => ['story-manager', 'atlas', 'maps', 'timeline', 'story-bible'],
            'writing-insights' => ['writing-insights', 'readability', 'pov', 'pacing'],
            'reader-anti-piracy' => ['anti-piracy', 'watermark', 'rss', 'security'],
            'author-dashboard' => ['studio', 'dashboard', 'author'],
            'understanding-analytics' => ['analytics', 'retention', 'audience', 'metrics'],
            'supporting-authors' => ['monetization', 'tips', 'embers', 'support'],
            'embers-and-hearthcoin' => ['embers', 'wallet', 'payouts', 'stripe'],
            'wisps' => ['wisps', 'wallet', 'free-currency', 'cosmetics'],
            'cosmetics-and-flair' => ['cosmetics', 'frames', 'borders', 'profile'],
            'boosts-and-ad-campaigns' => ['boosts', 'ads', 'promotions', 'embers'],
            'community-features' => ['communities', 'discussions', 'moderation'],
            'social-activity' => ['social', 'feed', 'following'],
            'friends-messages-and-blocking' => ['friends', 'dm', 'blocking', 'privacy'],
            'weekly-prompt' => ['weekly-prompts', 'contests', 'voting', 'xp'],
            'job-board' => ['job-board', 'callings', 'escrow', 'beta-read'],
            'chapter-discussion' => ['comments', 'spoilers', 'inline-comments'],
            'reporting-content' => ['reporting', 'moderation', 'safety'],
            'how-discovery-decides' => ['discovery', 'rankings', 'scores', 'shelves'],
            'how-ratings-work' => ['ratings', 'bayesian', 'reviews', 'trust'],
            'what-is-momentum' => ['momentum', 'trending', 'scores'],
            'critically-acclaimed' => ['ratings', 'acclaimed', 'scores'],
            'commons-trust' => ['community-trust', 'reputation', 'reviews'],
            'authors-almanac' => ['almanac', 'studio', 'glossary'],
            'fan-score' => ['fan-score', 'analytics', 'loyalty'],
            'retention' => ['retention', 'analytics', 'chapters'],
            'drop-off' => ['drop-off', 'retention', 'analytics'],
            'consistency' => ['consistency', 'updates', 'scores'],
            'new-noteworthy' => ['new-noteworthy', 'discovery', 'scores'],
            'strongest-fans' => ['strongest-fans', 'fandom', 'scores'],
        ];
        if (isset($map[$slug])) {
            return $map[$slug];
        }
        $section_defaults = [
            'the-hearth' => ['basics', 'account'],
            'the-library' => ['reading', 'discovery'],
            'the-workshop' => ['writing', 'studio'],
            'the-commons' => ['community', 'social'],
            'the-ledger' => ['studio', 'economy'],
            'the-almanac' => ['almanac', 'analytics'],
            'the-lexicon' => ['lexicon', 'scores'],
        ];
        $base = $section_defaults[$section] ?? ['guide'];
        if ($slug !== '' && !in_array($slug, $base, true)) {
            $base[] = $slug;
        }
        return $base;
    }
}

if (!function_exists('hw_guidebook_backfill_missing_tags')) {
    /**
     * Non-destructively assign hw_guide_tag terms to published guides that currently have none.
     *
     * @return int Number of guides tagged.
     */
    function hw_guidebook_backfill_missing_tags(): int {
        if (!taxonomy_exists(HW_GUIDE_TAG_TAX) || !post_type_exists(HW_GUIDE_CPT)) {
            return 0;
        }
        $defs_by_slug = [];
        if (function_exists('hw_guidebook_seed_defs')) {
            foreach (hw_guidebook_seed_defs() as $def) {
                $defs_by_slug[sanitize_title((string) ($def['slug'] ?? ''))] = $def;
            }
        }
        $posts = get_posts([
            'post_type' => HW_GUIDE_CPT,
            'post_status' => 'publish',
            'posts_per_page' => 250,
            'no_found_rows' => true,
        ]);
        $tagged = 0;
        foreach ($posts as $post) {
            if (!$post instanceof WP_Post) {
                continue;
            }
            $existing_tags = wp_get_object_terms($post->ID, HW_GUIDE_TAG_TAX, ['fields' => 'ids']);
            if (is_wp_error($existing_tags) || !empty($existing_tags)) {
                continue;
            }
            $slug = sanitize_title((string) $post->post_name);
            $def = $defs_by_slug[$slug] ?? [];
            $sec_slug = (string) ($def['section'] ?? '');
            if ($sec_slug === '') {
                $secs = wp_get_object_terms($post->ID, HW_GUIDE_SECTION_TAX, ['fields' => 'slugs']);
                if (!is_wp_error($secs) && !empty($secs[0])) {
                    $sec_slug = (string) $secs[0];
                }
            }
            $tags = !empty($def['tags']) && is_array($def['tags'])
                ? array_values(array_filter(array_map('sanitize_text_field', $def['tags'])))
                : hw_guidebook_default_tags_for_slug($slug, $sec_slug);
            if (!empty($tags)) {
                wp_set_object_terms($post->ID, $tags, HW_GUIDE_TAG_TAX, false);
                $tagged++;
            }
        }
        return $tagged;
    }
}

if (!function_exists('hw_guidebook_seed_core_articles')) {
    /**
     * @param bool $force_update Refresh body/meta for existing slugs.
     * @return int Number of posts created or updated.
     */
    function hw_guidebook_seed_core_articles($force_update = false) {
        if (!taxonomy_exists(HW_GUIDE_SECTION_TAX) || !post_type_exists(HW_GUIDE_CPT)) {
            return 0;
        }
        hw_guidebook_ensure_sections();
        $count = 0;
        foreach (hw_guidebook_seed_defs() as $def) {
            $slug = sanitize_title((string) $def['slug']);
            $existing = get_page_by_path($slug, OBJECT, HW_GUIDE_CPT);
            $payload = [
                'post_type' => HW_GUIDE_CPT,
                'post_status' => 'publish',
                'post_title' => (string) $def['title'],
                'post_name' => $slug,
                'post_content' => (string) $def['body'],
                'post_excerpt' => (string) ($def['subtitle'] ?? ''),
                'menu_order' => (int) ($def['menu_order'] ?? 0),
            ];

            if ($existing instanceof WP_Post) {
                if (!$force_update) {
                    continue;
                }
                $payload['ID'] = (int) $existing->ID;
                $id = wp_update_post($payload, true);
            } else {
                $id = wp_insert_post($payload, true);
            }

            if (is_wp_error($id) || !$id) {
                continue;
            }
            $sec_slug = (string) $def['section'];
            wp_set_object_terms((int) $id, [$sec_slug], HW_GUIDE_SECTION_TAX, false);
            if (taxonomy_exists(HW_GUIDE_TAG_TAX)) {
                $tags = !empty($def['tags']) && is_array($def['tags'])
                    ? array_values(array_filter(array_map('sanitize_text_field', $def['tags'])))
                    : hw_guidebook_default_tags_for_slug($slug, $sec_slug);
                if (!empty($tags)) {
                    wp_set_object_terms((int) $id, $tags, HW_GUIDE_TAG_TAX, false);
                }
            }
            update_post_meta((int) $id, 'hw_guide_audience', sanitize_key((string) ($def['audience'] ?? 'everyone')));
            update_post_meta((int) $id, 'hw_guide_subtitle', sanitize_text_field((string) ($def['subtitle'] ?? '')));
            if (!empty($def['feature_url'])) {
                update_post_meta((int) $id, 'hw_guide_feature_url', esc_url_raw((string) $def['feature_url']));
            } else {
                delete_post_meta((int) $id, 'hw_guide_feature_url');
            }
            if (!empty($def['feature_label'])) {
                update_post_meta((int) $id, 'hw_guide_feature_label', sanitize_text_field((string) ($def['feature_label'])));
            } else {
                delete_post_meta((int) $id, 'hw_guide_feature_label');
            }
            $count++;
        }
        return $count;
    }
}

