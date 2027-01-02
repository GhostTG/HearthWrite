<?php

use Brain\Monkey\Functions;

/**
 * Pure-unit coverage for System 4: SEO / Sharing
 * - Canonical URL builder & subdirectory safety
 * - Private surface detection & hw_space=story OG reachability
 * - OG card fonts, disk cache, ETag/304, GD fallback & profile privacy
 * - JSON-LD schemas (WebSite, Organization, Book, gated/free Chapter, BreadcrumbList, ItemList, ProfilePage)
 * - Sitemap page/chapter exclusions & per-story RSS 2.0 35-word anti-piracy teaser
 */
final class SeoCanonicalAndOgTest extends HearthwriteUnitTestCase {

    /** @var list<string> */
    private $temp_dirs = [];

    public static function set_up_before_class() {
        parent::set_up_before_class();
        if (!class_exists('WP_Post')) {
            eval('class WP_Post { public $ID = 0; public $post_name = ""; public $post_content = ""; public $post_type = "page"; public $post_status = "publish"; }');
        }
        self::require_module('HearthWriteSeoTitles.php');
        self::require_module('HearthWriteStructuredData.php');
    }

    protected function set_up() {
        parent::set_up();
        $_GET = [];
        $_SERVER['REQUEST_URI'] = '/';

        Functions\when('__')->returnArg();
        Functions\when('_n')->alias(static function ($single, $plural, $number) {
            return ((int) $number === 1) ? $single : $plural;
        });
        Functions\when('absint')->alias(static function ($val) {
            return abs((int) $val);
        });
        Functions\when('wp_unslash')->returnArg();
        Functions\when('wp_parse_url')->alias(static function ($url, $component = -1) {
            return parse_url((string) $url, (int) $component);
        });
        Functions\when('sanitize_key')->alias(static function ($key) {
            return strtolower((string) preg_replace('/[^a-z0-9_\-]/i', '', (string) $key));
        });
        Functions\when('sanitize_title')->alias(static function ($title) {
            $slug = strtolower(trim((string) $title));
            $slug = (string) preg_replace('/[^a-z0-9\-]+/', '-', $slug);
            return trim($slug, '-');
        });
        Functions\when('sanitize_text_field')->alias(static function ($str) {
            return trim(strip_tags((string) $str));
        });
        Functions\when('wp_strip_all_tags')->alias(static function ($text) {
            return trim(strip_tags((string) $text));
        });
        Functions\when('esc_html')->alias(static function ($text) {
            return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        });
        Functions\when('esc_url')->alias(static function ($url) {
            return (string) $url;
        });
        Functions\when('esc_attr')->alias(static function ($text) {
            return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        });
        Functions\when('apply_filters')->alias(static function ($hook, $value) {
            return $value;
        });
        Functions\when('has_shortcode')->justReturn(false);
        Functions\when('is_admin')->justReturn(false);
        Functions\when('is_page')->justReturn(false);
        Functions\when('get_queried_object_id')->justReturn(0);
        Functions\when('get_option')->alias(static function ($key, $default = false) {
            return $default;
        });
        Functions\when('add_query_arg')->alias(static function ($arg1, $arg2 = null, $arg3 = null) {
            if (is_array($arg1)) {
                $params = $arg1;
                $url = (string) $arg2;
            } else {
                $params = [(string) $arg1 => $arg2];
                $url = (string) $arg3;
            }
            $sep = strpos($url, '?') === false ? '?' : '&';
            return $url . $sep . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        });
    }

    protected function tear_down() {
        foreach ($this->temp_dirs as $dir) {
            if (is_dir($dir)) {
                $files = @glob($dir . '/*');
                if (is_array($files)) {
                    foreach ($files as $file) {
                        @unlink($file);
                    }
                }
                @rmdir($dir);
            }
        }
        $this->temp_dirs = [];
        $_GET = [];
        parent::tear_down();
    }

    private function make_temp_dir(): string {
        $dir = rtrim(sys_get_temp_dir(), '/\\') . '/hw-seo-test-' . str_replace('.', '', uniqid('', true));
        mkdir($dir, 0755, true);
        $this->temp_dirs[] = $dir;
        return $dir;
    }

    /* ============================================================
       1. CANONICAL URL BUILDER & SUBDIRECTORY SAFETY
    ============================================================ */

    public function test_canonical_builder_preserves_indexable_params_and_strips_noise(): void {
        $rec_url = hw_seo_build_canonical_url(
            'https://hearthwrite.com/collections/',
            [
                'rec_list' => '42',
                'utm_source' => 'twitter',
                'utm_medium' => 'social',
                'fbclid' => 'IwAR123',
                'gclid' => 'GCLID999',
                'ref' => 'share_btn',
                'sort_by' => 'popular',
                'page' => '3',
            ],
            ['rec_list']
        );
        $this->assertSame('https://hearthwrite.com/collections/?rec_list=42', $rec_url);

        $profile_url = hw_seo_build_canonical_url(
            'https://hearthwrite.com/profile/?user=19&utm_campaign=bio&ref=nav',
            [],
            ['user']
        );
        $this->assertSame('https://hearthwrite.com/profile/?user=19', $profile_url);

        $explore_url = hw_seo_build_canonical_url(
            'https://hearthwrite.com/explore/',
            ['genre' => 'fantasy', 'sort_by' => 'momentum', 'page' => '2', 'fbclid' => 'abc'],
            ['genre']
        );
        $this->assertSame('https://hearthwrite.com/explore/?genre=fantasy', $explore_url);

        $story_comm_url = hw_seo_build_canonical_url(
            'https://hearthwrite.com/communities/',
            ['hw_space_id' => '88', 'hw_space' => 'story', 'utm_source' => 'reddit'],
            ['hw_space', 'hw_space_id']
        );
        $this->assertSame('https://hearthwrite.com/communities/?hw_space=story&hw_space_id=88', $story_comm_url);
    }

    public function test_canonical_builder_avoids_subdirectory_double_path(): void {
        Functions\when('home_url')->alias(static function ($path = '/') {
            return 'http://localhost/WordPressWebsite/' . ltrim((string) $path, '/');
        });

        // Relative REQUEST_URI path already includes /WordPressWebsite/ prefix.
        $resolved = hw_seo_build_canonical_url(
            '/WordPressWebsite/explore/',
            ['genre' => 'sci-fi', 'utm_source' => 'discord'],
            ['genre']
        );
        $this->assertSame('http://localhost/WordPressWebsite/explore/?genre=sci-fi', $resolved);
        $this->assertStringNotContainsString('/WordPressWebsite/WordPressWebsite/', $resolved);

        // Subdirectory root homepage stays single-prefixed.
        $home = hw_seo_build_canonical_url('/WordPressWebsite/', ['fbclid' => 'xyz'], []);
        $this->assertSame('http://localhost/WordPressWebsite/', $home);

        // Request resolver uses REQUEST_URI cleanly without double-pathing.
        $_SERVER['REQUEST_URI'] = '/WordPressWebsite/rankings/?hw_rank=popular&utm_source=x';
        $this->assertSame('http://localhost/WordPressWebsite/rankings/', hw_seo_resolve_request_base_url());
    }

    public function test_canonical_builder_always_drops_utm_even_if_allowlisted(): void {
        $url = hw_seo_build_canonical_url(
            'https://hearthwrite.com/explore/',
            ['genre' => 'mystery', 'utm_source' => 'evil'],
            ['genre', 'utm_source']
        );
        $this->assertSame('https://hearthwrite.com/explore/?genre=mystery', $url);
    }

    public function test_no_double_path_home_url_add_query_arg_in_seo_or_structured_data(): void {
        $seo = (string) file_get_contents(self::resolve_module('HearthWriteSeoTitles.php'));
        $sd = (string) file_get_contents(self::resolve_module('HearthWriteStructuredData.php'));
        $this->assertStringNotContainsString('home_url(add_query_arg([]))', $seo);
        $this->assertStringNotContainsString('home_url(add_query_arg([]))', $sd);
        $this->assertStringContainsString('rank_math/opengraph/facebook', $seo);
        $this->assertStringContainsString('rank_math/opengraph/twitter', $seo);
        $this->assertStringContainsString('rank_math/json_ld', $seo);
        $this->assertStringContainsString('rank_math/frontend/description', $seo);
        $this->assertStringContainsString('rank_math/frontend/canonical', $seo);
    }

    /* ============================================================
       2. PRIVATE SURFACES & hw_space=story OG REACHABILITY
    ============================================================ */

    public function test_private_surface_covers_app_pages_and_explore_search(): void {
        $make_page = static function (string $slug): WP_Post {
            $p = new WP_Post();
            $p->ID = 10;
            $p->post_name = $slug;
            return $p;
        };

        Functions\when('is_singular')->alias(static function ($type = '') {
            return $type === 'page' || $type === '';
        });

        foreach (['library', 'login', 'register', 'creator-onboarding', 'wallet', 'settings', 'studio', 'messages', 'notifications', 'cosmetics', 'contests', 'for-authors'] as $slug) {
            Functions\when('get_queried_object')->justReturn($make_page($slug));
            $this->assertTrue(hw_seo_is_private_surface(), "Expected {$slug} to be private surface");
        }

        // Public page like explore without search is NOT private.
        Functions\when('get_queried_object')->justReturn($make_page('explore'));
        Functions\when('hw_explore_is_page')->justReturn(true);
        $_GET = ['genre' => 'fantasy'];
        $this->assertFalse(hw_seo_is_private_surface());

        // /explore/?search=... IS private (noindex).
        $_GET = ['search' => 'dragons'];
        $this->assertTrue(hw_seo_is_private_surface());

        // /explore/?q=... IS also private.
        $_GET = ['q' => 'magic'];
        $this->assertTrue(hw_seo_is_private_surface());
    }

    public function test_story_community_hw_space_og_branch_is_reachable(): void {
        $comm_page = new WP_Post();
        $comm_page->ID = 55;
        $comm_page->post_name = 'communities';
        $comm_page->post_content = '[hearthwrite_communities]';

        $_GET = ['hw_space' => 'story', 'hw_space_id' => '321', 'utm_source' => 'x'];

        Functions\when('is_front_page')->justReturn(false);
        Functions\when('hw_explore_is_page')->justReturn(false);
        Functions\when('is_singular')->alias(static function ($type = '') {
            return $type === 'page' || $type === '';
        });
        Functions\when('get_queried_object')->justReturn($comm_page);
        Functions\when('has_shortcode')->alias(static function ($content, $tag) {
            return strpos((string) $content, '[' . (string) $tag) !== false;
        });
        Functions\when('get_permalink')->justReturn('https://hearthwrite.com/communities/');
        Functions\when('home_url')->alias(static function ($p = '/') {
            return 'https://hearthwrite.com/' . ltrim((string) $p, '/');
        });
        Functions\when('rest_url')->alias(static function ($p = '') {
            return 'https://hearthwrite.com/wp-json/' . ltrim((string) $p, '/');
        });
        Functions\when('get_post_status')->justReturn('publish');
        Functions\when('get_the_title')->justReturn('Ashes of the Hearth');
        Functions\when('get_the_excerpt')->justReturn('A coal-lit epic serial.');
        Functions\when('get_post_meta')->justReturn('');
        Functions\when('get_post_field')->justReturn('');
        Functions\when('get_post_modified_time')->justReturn(1700000123);
        Functions\when('get_post_thumbnail_id')->justReturn(99);
        Functions\when('taxonomy_exists')->justReturn(false);
        Functions\when('wp_get_document_title')->justReturn('Ashes of the Hearth — Community - HearthWrite');
        Functions\when('get_bloginfo')->justReturn('HearthWrite');
        Functions\when('get_locale')->justReturn('en_US');
        Functions\when('is_admin')->justReturn(false);

        // hw_seo_communities_is_hub() is FALSE when hw_space=story, yet story_space_id is 321!
        $this->assertFalse(hw_seo_communities_is_hub());
        $this->assertSame(321, hw_seo_communities_story_space_id());

        $ctx = hw_seo_open_graph_context();
        $this->assertSame('https://hearthwrite.com/communities/?hw_space=story&hw_space_id=321', $ctx['url']);
        $this->assertStringContainsString('kind=story_community', $ctx['image']);
        $this->assertStringContainsString('id=321', $ctx['image']);
        $this->assertStringContainsString('v=1700000123-99', $ctx['image']);
        $this->assertSame('en_US', $ctx['locale']);
        $this->assertSame('@hearthwrite', $ctx['twitter_site']);
        $this->assertNotSame('', $ctx['image_alt']);
    }

    /* ============================================================
       3. OG CARD CACHE, ETAG/304, FONTS & PROFILE PRIVACY
    ============================================================ */

    public function test_ttf_font_candidates_prioritize_theme_then_linux_then_windows(): void {
        $cands = hw_seo_ttf_font_candidates('serif_bold', '/var/www/theme');
        $this->assertStringStartsWith('/var/www/theme/assets/fonts/CormorantGaramond-Bold.ttf', $cands[0]);

        $idx_theme_assets = array_search('/var/www/theme/assets/fonts/CormorantGaramond-Bold.ttf', $cands, true);
        $idx_theme_fonts = array_search('/var/www/theme/fonts/CormorantGaramond-Bold.ttf', $cands, true);
        $idx_linux = array_search('/usr/share/fonts/liberation/LiberationSerif-Bold.ttf', $cands, true);
        $idx_windows = array_search('C:/Windows/Fonts/georgiab.ttf', $cands, true);

        $this->assertIsInt($idx_theme_assets);
        $this->assertIsInt($idx_theme_fonts);
        $this->assertIsInt($idx_linux);
        $this->assertIsInt($idx_windows);
        $this->assertLessThan($idx_theme_fonts, $idx_theme_assets);
        $this->assertLessThan($idx_linux, $idx_theme_fonts);
        $this->assertLessThan($idx_windows, $idx_linux);

        $sans = hw_seo_ttf_font_candidates('sans_bold', '/var/www/theme');
        $this->assertContains('/var/www/theme/assets/fonts/DMSans-Bold.ttf', $sans);
        $this->assertContains('C:/Windows/Fonts/segoeuib.ttf', $sans);
        $this->assertContains('C:/Windows/Fonts/arialbd.ttf', $sans);
    }

    public function test_og_disk_cache_key_atomic_write_prune_and_etag_304(): void {
        $k1 = hw_seo_og_cache_key('story', 42, '', '1700000100');
        $k2 = hw_seo_og_cache_key('story', 42, '', '1700000200');
        $this->assertSame(32, strlen($k1));
        $this->assertNotSame($k1, $k2);
        $this->assertSame($k1, hw_seo_og_cache_key('story', 42, '', '1700000100'));

        $etag = hw_seo_og_etag_from_key($k1);
        $this->assertSame('"hw-og-' . $k1 . '"', $etag);
        $this->assertTrue(hw_seo_og_if_none_match_matches($etag, $etag));
        $this->assertTrue(hw_seo_og_if_none_match_matches('W/' . $etag, $etag));
        $this->assertTrue(hw_seo_og_if_none_match_matches('"other", ' . $etag, $etag));
        $this->assertTrue(hw_seo_og_if_none_match_matches('*', $etag));
        $this->assertFalse(hw_seo_og_if_none_match_matches('"hw-og-different"', $etag));
        $this->assertFalse(hw_seo_og_if_none_match_matches('', $etag));

        // Atomic write + bounded prune on temp directory.
        $dir = $this->make_temp_dir();
        $path1 = hw_seo_og_cache_path($k1, $dir);
        $path2 = hw_seo_og_cache_path($k2, $dir);
        $path3 = hw_seo_og_cache_path(hw_seo_og_cache_key('story', 99, '', '1'), $dir);

        $this->assertTrue(hw_seo_og_cache_write_atomic($path1, "PNGDATA-1"));
        $this->assertTrue(hw_seo_og_cache_write_atomic($path2, "PNGDATA-2"));
        $this->assertTrue(hw_seo_og_cache_write_atomic($path3, "PNGDATA-3"));
        $this->assertSame('PNGDATA-1', file_get_contents($path1));

        // Mark path1 as expired (10 days old) and prune with max_files=1, max_age=86400.
        touch($path1, time() - 864000);
        touch($path2, time() - 100);
        touch($path3, time());

        $removed = hw_seo_og_cache_maybe_prune($dir, 1, 86400);
        $this->assertSame(2, $removed);
        $this->assertFileDoesNotExist($path1);
        $this->assertFileDoesNotExist($path2);
        $this->assertFileExists($path3);
    }

    public function test_profile_privacy_redacts_og_card_and_profile_description(): void {
        Functions\when('get_bloginfo')->justReturn('HearthWrite');

        // Private profile must NOT leak name, handle, or bio.
        Functions\when('get_user_meta')->alias(static function ($uid, $key) {
            if ($key === 'hw_privacy_profile_visibility') {
                return ((int) $uid === 7) ? 'private' : (((int) $uid === 8) ? 'registered' : 'public');
            }
            if ($key === 'hw_profile_bio') {
                return 'TOP SECRET PERSONAL BIO';
            }
            return '';
        });
        Functions\when('get_user_by')->alias(static function ($field, $uid) {
            $u = new stdClass();
            $u->ID = (int) $uid;
            $u->display_name = 'Secret Author';
            $u->user_login = 'secret_login';
            $u->user_nicename = 'secret-handle';
            return $u;
        });

        $priv_card = hw_seo_resolve_og_card_data('profile', 7);
        $this->assertTrue($priv_card['is_private']);
        $this->assertSame('HEARTHWRITE', $priv_card['badge']);
        $this->assertStringNotContainsString('Secret Author', $priv_card['title']);
        $this->assertStringNotContainsString('secret-handle', $priv_card['byline']);
        $this->assertStringNotContainsString('TOP SECRET', $priv_card['excerpt']);

        $reg_card = hw_seo_resolve_og_card_data('profile', 8);
        $this->assertTrue($reg_card['is_private']);
        $this->assertStringNotContainsString('Secret Author', $reg_card['title']);
        $this->assertStringNotContainsString('TOP SECRET', $reg_card['excerpt']);

        // Public profile renders member card normally.
        $pub_card = hw_seo_resolve_og_card_data('profile', 9);
        $this->assertFalse($pub_card['is_private']);
        $this->assertSame('MEMBER PROFILE', $pub_card['badge']);
        $this->assertSame('Secret Author', $pub_card['title']);
        $this->assertSame('@secret-handle', $pub_card['byline']);
        $this->assertSame('TOP SECRET PERSONAL BIO', $pub_card['excerpt']);
    }

    public function test_gd_fallback_prefers_cover_image_then_site_icon(): void {
        Functions\when('get_option')->justReturn(0);
        Functions\when('get_site_icon_url')->justReturn('https://hearthwrite.com/icon-512.png');

        $this->assertSame(
            'https://hearthwrite.com/covers/book1.webp',
            hw_seo_og_fallback_image_url(['cover_url' => 'https://hearthwrite.com/covers/book1.webp'])
        );
        $this->assertSame(
            'https://hearthwrite.com/icon-512.png',
            hw_seo_og_fallback_image_url(['cover_url' => ''])
        );
    }

    /* ============================================================
       4. JSON-LD STRUCTURE HELPERS
    ============================================================ */

    public function test_json_ld_website_organization_and_breadcrumbs(): void {
        $org = hw_sd_build_organization_schema([
            'name' => 'HearthWrite',
            'url' => 'https://hearthwrite.com/',
            'logo' => 'https://hearthwrite.com/logo.png',
            'same_as' => ['https://x.com/hearthwrite'],
        ]);
        $this->assertSame('Organization', $org['@type']);
        $this->assertSame('https://hearthwrite.com/#organization', $org['@id']);
        $this->assertSame('ImageObject', $org['logo']['@type']);
        $this->assertSame(['https://x.com/hearthwrite'], $org['sameAs']);

        $site = hw_sd_build_website_schema([
            'name' => 'HearthWrite',
            'url' => 'https://hearthwrite.com/',
            'language' => 'en-US',
        ]);
        $this->assertSame('WebSite', $site['@type']);
        $this->assertSame('SearchAction', $site['potentialAction']['@type']);
        $this->assertSame(
            'https://hearthwrite.com/explore/?search={search_term_string}',
            $site['potentialAction']['target']['urlTemplate']
        );

        $bc = hw_sd_build_breadcrumb_schema([
            ['name' => 'Home', 'url' => 'https://hearthwrite.com/'],
            ['name' => 'Explore', 'url' => 'https://hearthwrite.com/explore/'],
            ['name' => 'Fantasy', 'url' => 'https://hearthwrite.com/explore/?genre=fantasy'],
        ]);
        $this->assertIsArray($bc);
        $this->assertSame('BreadcrumbList', $bc['@type']);
        $this->assertCount(3, $bc['itemListElement']);
        $this->assertSame(1, $bc['itemListElement'][0]['position']);
        $this->assertSame(3, $bc['itemListElement'][2]['position']);
        $this->assertSame('Fantasy', $bc['itemListElement'][2]['name']);
    }

    public function test_json_ld_book_and_gated_vs_free_chapter_and_profile_privacy(): void {
        $org = hw_sd_build_organization_schema(['name' => 'HearthWrite', 'url' => 'https://hearthwrite.com/']);

        $book = hw_sd_build_book_schema([
            'name' => 'Ember Crown',
            'url' => 'https://hearthwrite.com/story/ember-crown/',
            'author_name' => 'Ada',
            'author_url' => 'https://hearthwrite.com/profile/?user=5',
            'description' => 'A slow-burn fantasy epic.',
            'genres' => ['Fantasy'],
            'keywords' => ['Progression', 'Magic System'],
            'publisher' => $org,
            'creative_work_status' => 'Ongoing',
            'content_rating' => 'mature',
            'is_accessible_for_free' => true,
            'rating_value' => 4.76,
            'rating_count' => 84,
        ]);
        $this->assertSame('Book', $book['@type']);
        $this->assertSame('https://schema.org/EBook', $book['bookFormat']);
        $this->assertSame('Progression, Magic System', $book['keywords']);
        $this->assertSame('Ongoing', $book['creativeWorkStatus']);
        $this->assertSame('Mature', $book['contentRating']);
        $this->assertTrue($book['isAccessibleForFree']);
        $this->assertSame(4.76, $book['aggregateRating']['ratingValue']);

        $free_ch = hw_sd_build_chapter_schema([
            'name' => 'Chapter 1: Spark',
            'url' => 'https://hearthwrite.com/chapter/spark/',
            'author_name' => 'Ada',
            'word_count' => 2450,
            'image' => 'https://hearthwrite.com/cover.jpg',
            'publisher' => $org,
            'story_name' => 'Ember Crown',
            'story_url' => 'https://hearthwrite.com/story/ember-crown/',
            'position' => 1,
            'is_gated' => false,
        ]);
        $this->assertSame(['Article', 'Chapter'], $free_ch['@type']);
        $this->assertTrue($free_ch['isAccessibleForFree']);
        $this->assertSame(2450, $free_ch['wordCount']);
        $this->assertArrayNotHasKey('hasPart', $free_ch);

        $gated_ch = hw_sd_build_chapter_schema([
            'name' => 'Chapter 40: Advance',
            'url' => 'https://hearthwrite.com/chapter/advance/',
            'author_name' => 'Ada',
            'word_count' => 3100,
            'image' => 'https://hearthwrite.com/cover.jpg',
            'publisher' => $org,
            'story_name' => 'Ember Crown',
            'story_url' => 'https://hearthwrite.com/story/ember-crown/',
            'position' => 40,
            'is_gated' => true,
        ]);
        $this->assertSame(['Article', 'Chapter'], $gated_ch['@type']);
        $this->assertFalse($gated_ch['isAccessibleForFree']);
        $this->assertArrayHasKey('hasPart', $gated_ch);
        $this->assertSame('WebPageElement', $gated_ch['hasPart'][0]['@type']);
        $this->assertFalse($gated_ch['hasPart'][0]['isAccessibleForFree']);
        $this->assertSame('.hw-chapter-paywall, .hw-chapter-body', $gated_ch['hasPart'][0]['cssSelector']);

        // ItemList for Collections / Rec Lists.
        $list = hw_sd_build_item_list_schema('Hidden Gems', 'https://hearthwrite.com/collections/hidden-gems/', [
            ['name' => 'Story A', 'url' => 'https://hearthwrite.com/story/a/'],
            ['name' => 'Story B', 'url' => 'https://hearthwrite.com/story/b/'],
        ]);
        $this->assertIsArray($list);
        $this->assertSame('ItemList', $list['@type']);
        $this->assertSame(2, $list['numberOfItems']);
        $this->assertSame(2, $list['itemListElement'][1]['position']);

        // ProfilePage honors privacy gate.
        $this->assertNull(hw_sd_build_profile_schema([
            'url' => 'https://hearthwrite.com/profile/?user=7',
            'name' => 'Private User',
            'is_public' => false,
        ]));
        $pub_profile = hw_sd_build_profile_schema([
            'url' => 'https://hearthwrite.com/profile/?user=9',
            'name' => 'Public Author',
            'alternate_name' => '@pub-author',
            'description' => 'Writes serials.',
            'is_public' => true,
        ]);
        $this->assertIsArray($pub_profile);
        $this->assertSame('ProfilePage', $pub_profile['@type']);
        $this->assertSame('Person', $pub_profile['mainEntity']['@type']);
        $this->assertSame('Public Author', $pub_profile['mainEntity']['name']);
    }

    /* ============================================================
       5. SITEMAP EXCLUSIONS & PER-STORY RSS 35-WORD TEASER
    ============================================================ */

    public function test_sitemap_excluded_slugs_and_gated_chapter_query_args(): void {
        $this->assertSame(['contests', 'for-authors'], hw_holding_page_slugs());

        $excluded = hw_sitemap_excluded_page_slugs();
        foreach (['contests', 'for-authors', 'wallet', 'settings', 'studio', 'messages', 'notifications', 'cosmetics', 'library', 'login', 'register', 'creator-onboarding'] as $slug) {
            $this->assertContains($slug, $excluded);
        }

        // Core users sitemap provider is disabled so private /author/ profiles do not leak.
        $this->assertFalse(hw_sitemap_filter_core_providers(new stdClass(), 'users'));
        $posts_provider = new stdClass();
        $this->assertSame($posts_provider, hw_sitemap_filter_core_providers($posts_provider, 'posts'));

        // Without $wpdb booted, chapter sitemap attaches ungated meta_query cleanly.
        $chapter_args = hw_holding_pages_sitemap_args(['post_type' => 'chapter'], 'chapter');
        $this->assertArrayHasKey('meta_query', $chapter_args);
        $mq_json = json_encode($chapter_args['meta_query']);
        $this->assertIsString($mq_json);
        $this->assertStringContainsString('hw_chapter_paid_gate', $mq_json);
        $this->assertStringContainsString('hw_chapter_public_release_at', $mq_json);
    }

    public function test_per_story_rss_enforces_35_word_teaser_and_valid_rss2_xml(): void {
        $words = [];
        for ($i = 1; $i <= 60; $i++) {
            $words[] = 'word' . $i;
        }
        $long_chapter = '<p>' . implode(' ', $words) . '</p>';

        $teaser = hw_seo_rss_chapter_teaser($long_chapter, 'https://hearthwrite.com/chapter/ch-1/', 35);
        $this->assertStringContainsString('word1', $teaser);
        $this->assertStringContainsString('word35…', $teaser);
        $this->assertStringNotContainsString('word36', $teaser);
        $this->assertStringNotContainsString('word60', $teaser);
        $this->assertStringContainsString('Read the full chapter on HearthWrite →', $teaser);
        $this->assertStringContainsString('https://hearthwrite.com/chapter/ch-1/', $teaser);

        $xml = hw_seo_build_story_rss_xml([
            'title' => 'Ember & Ash — HearthWrite',
            'link' => 'https://hearthwrite.com/story/ember-ash/',
            'feed_url' => 'https://hearthwrite.com/story/ember-ash/feed/',
            'description' => 'Serial fantasy.',
            'language' => 'en-US',
            'last_build_ts' => 1700000000,
        ], [
            [
                'title' => 'Chapter 1: The Hearth <Awakens>',
                'link' => 'https://hearthwrite.com/chapter/ch-1/',
                'pub_ts' => 1700000000,
                'content' => $long_chapter,
            ],
        ]);

        $doc = simplexml_load_string($xml);
        $this->assertInstanceOf(SimpleXMLElement::class, $doc);
        $this->assertSame('2.0', (string) $doc['version']);
        $this->assertSame('Ember & Ash — HearthWrite', (string) $doc->channel->title);
        $this->assertSame('Chapter 1: The Hearth <Awakens>', (string) $doc->channel->item[0]->title);
        $this->assertStringContainsString('2023', (string) $doc->channel->item[0]->pubDate);
        $item_desc = (string) $doc->channel->item[0]->description;
        $this->assertStringContainsString('word35…', $item_desc);
        $this->assertStringNotContainsString('word36', $item_desc);
        $this->assertStringContainsString('Read the full chapter on HearthWrite →', $item_desc);
    }

    public function test_unified_story_rating_and_synopsis_helpers_and_og_tags(): void {
        Functions\when('get_post_meta')->alias(static function ($id, $key) {
            if ($key === 'rating_weighted') {
                return '4.85';
            }
            if ($key === 'hw_chapter_count') {
                return '12';
            }
            return '';
        });
        Functions\when('taxonomy_exists')->justReturn(false);
        Functions\when('number_format_i18n')->alias(static function ($n, $dec = 0) {
            return number_format((float) $n, (int) $dec, '.', '');
        });
        Functions\when('hw_story_synopsis_text')->justReturn('Canonical story synopsis from trust helper.');
        Functions\when('get_the_title')->justReturn('Starlight Chronicle');

        $this->assertSame(4.85, hw_seo_story_rating_value(101));
        $meta = hw_seo_story_meta_line(101);
        $this->assertStringContainsString('12 chapters', $meta);
        $this->assertStringContainsString('4.9 ★', $meta);

        $desc = hw_seo_story_description(101);
        $this->assertStringContainsString('Canonical story synopsis from trust helper.', $desc);
        $this->assertStringContainsString('4.9 ★', $desc);
    }

    public function test_json_ld_escapes_script_tags_and_og_cache_ignores_client_v_and_gated_chapter_hides_prose(): void {
        // 1. JSON-LD escapes </script> with JSON_HEX_TAG so user bio / rec-list text cannot break out.
        ob_start();
        hw_structured_data_print([
            [
                '@type' => 'Person',
                'name' => 'Mallory',
                'description' => 'Hello </script><script>alert(1)</script>',
            ],
        ]);
        $out = (string) ob_get_clean();
        $this->assertStringNotContainsString('</script><script>', $out);
        $this->assertStringContainsString('\u003C/script\u003E', $out);

        // 2. OG card REST callback ignores client-supplied ?v= for disk cache key (prevents cache-bust DoS).
        $helpers_src = (string) file_get_contents(dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/core/HearthWriteSeoTitlesHelpers.php');
        $this->assertStringNotContainsString("->get_param('v')", $helpers_src);
        $this->assertStringContainsString('hw_seo_og_card_version($kind, $id, $slug)', $helpers_src);

        // 3. Gated advance chapter description must not leak post_content prose.
        Functions\when('hw_chapter_is_gated')->justReturn(true);
        Functions\when('get_post_meta')->alias(static function ($id, $key) {
            return $key === 'story' ? 500 : '';
        });
        Functions\when('get_the_title')->alias(static function ($id) {
            return (int) $id === 500 ? 'Ember Crown' : 'Chapter 42';
        });
        Functions\when('get_the_excerpt')->justReturn('SECRET PAYWALLED EXCERPT');
        Functions\when('get_post_field')->justReturn('SECRET PAYWALLED PROSE');
        $gated_desc = hw_seo_chapter_description(777);
        $this->assertStringNotContainsString('SECRET PAYWALLED', $gated_desc);
        $this->assertStringContainsString('Ember Crown', $gated_desc);
    }

    public function test_per_route_static_og_cards_and_brand_casing(): void {
        Functions\when('get_bloginfo')->justReturn('Hearthwrite');
        $this->assertSame('HearthWrite', hw_seo_site_name());

        $theme_dir = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child';
        Functions\when('get_stylesheet_directory')->justReturn($theme_dir);
        Functions\when('get_stylesheet_directory_uri')->justReturn('https://hearthwrite.com/wp-content/themes/kadence-child');

        $home_url = hw_seo_static_og_image_url('home');
        $authors_url = hw_seo_static_og_image_url('authors');
        $founding_url = hw_seo_static_og_image_url('founding');

        $this->assertStringContainsString('/assets/og/og-home.jpg?v=', $home_url);
        $this->assertStringContainsString('/assets/og/og-authors.jpg?v=', $authors_url);
        $this->assertStringContainsString('/assets/og/og-founding.jpg?v=', $founding_url);
    }
}
