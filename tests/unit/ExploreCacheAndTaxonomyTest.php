<?php

use Brain\Monkey;
use Brain\Monkey\Functions;

if (!class_exists('WP_REST_Request')) {
    class WP_REST_Request {
        /** @var array<string,mixed> */
        private array $params;

        /** @param array<string,mixed> $params */
        public function __construct(array $params = []) {
            $this->params = $params;
        }

        /** @return array<string,mixed> */
        public function get_query_params(): array {
            return $this->params;
        }

        /** @return array<string,mixed> */
        public function get_params(): array {
            return $this->params;
        }

        public function get_param(string $key) {
            return $this->params[$key] ?? null;
        }
    }
}

/**
 * Pure-unit tests for System 2 (Explore & Tag Taxonomy) and personalization helpers:
 * 1. Shared REST cache key maturity-bucket isolation (preventing Explicit leak across viewers).
 * 2. Bounded, versioned, maturity-bucketed `count_only` cache key + 6-filter cardinality guard.
 * 3. Explore sort labels completeness (breakout, fresh_ink, most_shelved, completed, weekend_reads)
 *    & Story Trust / eligible-ID filtering on Explore queries.
 * 4. Tag taxonomy deduplication (zero cross-category duplicates, core genres removed from story_tag,
 *    synonym merge map complete).
 * 5. Multi-field boolean search query builder, Hide-Library mode parsing, and Saved Filter Recipes
 *    (3 free vs Premium cap).
 * 6. Personalization onboarding genre prefs & negative signal exclusion helpers.
 */
final class ExploreCacheAndTaxonomyTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        if (!defined('MINUTE_IN_SECONDS')) {
            define('MINUTE_IN_SECONDS', 60);
        }
        if (!defined('HOUR_IN_SECONDS')) {
            define('HOUR_IN_SECONDS', 3600);
        }
        if (!defined('DAY_IN_SECONDS')) {
            define('DAY_IN_SECONDS', 86400);
        }

        Monkey\setUp();
        Functions\when('add_action')->justReturn(true);
        Functions\when('add_filter')->justReturn(true);
        Functions\when('add_shortcode')->justReturn(true);

        self::require_module('HearthWriteHelpers.php');
        self::require_module('HearthWriteDiscoveryTaxonomy.php');
        self::require_module('HearthWriteExplore.php');
        self::require_module('HearthWriteExploreCount.php');
        self::require_module('HearthWriteHomepageData.php');

        Monkey\tearDown();
    }

    private function stubWpBasics(): void {
        Functions\when('absint')->alias(static fn($v) => abs((int) $v));
        Functions\when('sanitize_key')->alias(static fn($v) => strtolower((string) preg_replace('/[^a-z0-9_\-]/i', '', (string) $v)));
        Functions\when('sanitize_title')->alias(static fn($v) => strtolower(trim((string) preg_replace('/[^a-z0-9\-]+/i', '-', (string) $v), '-')));
        Functions\when('sanitize_text_field')->alias(static fn($v) => trim(strip_tags((string) $v)));
        Functions\when('wp_json_encode')->alias(static fn($v) => json_encode($v));
        Functions\when('apply_filters')->alias(static fn($tag, $val) => $val);
        Functions\when('do_action')->justReturn(null);
        Functions\when('__')->alias(static fn($text) => $text);
        Functions\when('get_option')->alias(static fn($k, $default = false) => $k === 'hw_discovery_guest_cache_ver' ? 7 : $default);
        Functions\when('is_wp_error')->alias(static fn($v) => false);
        Functions\when('current_user_can')->justReturn(false);
        Functions\when('user_can')->justReturn(false);
        Functions\when('post_type_exists')->justReturn(true);
        Functions\when('taxonomy_exists')->justReturn(false);
        Functions\when('wp_rand')->alias(static fn($min = 0, $max = 9999) => $min);
        Functions\when('current_time')->justReturn('2026-12-28 21:00:00');
        Functions\when('home_url')->alias(static fn($path = '/') => 'https://example.test' . $path);
    }

    public function test_shared_rest_cache_key_isolates_viewer_maturity_buckets(): void {
        $this->stubWpBasics();

        $blocked_by_user = [
            0 => ['explicit'],              // guest: blocks explicit only
            11 => ['explicit', 'mature'],   // safe-only reader: blocks mature + explicit
            22 => [],                       // opted-in adult: allows all
        ];
        $current_uid = 0;

        Functions\when('get_current_user_id')->alias(static function () use (&$current_uid) {
            return $current_uid;
        });
        Functions\when('is_user_logged_in')->alias(static function () use (&$current_uid) {
            return $current_uid > 0;
        });
        Functions\when('hw_account_content_blocked_ratings')->alias(static function ($uid) use ($blocked_by_user) {
            return $blocked_by_user[(int) $uid] ?? ['explicit'];
        });

        $req = new WP_REST_Request([
            'sort_by' => 'trending',
            'genre' => 'fantasy',
            'page' => '1',
            'per_page' => '24',
        ]);

        $current_uid = 0;
        $guest_bucket = hw_explore_viewer_maturity_bucket(0);
        $guest_key = hw_explore_shared_rest_cache_key($req);

        $current_uid = 11;
        $safe_bucket = hw_explore_viewer_maturity_bucket(11);
        $safe_key = hw_explore_shared_rest_cache_key($req);

        $current_uid = 22;
        $adult_bucket = hw_explore_viewer_maturity_bucket(22);
        $adult_key = hw_explore_shared_rest_cache_key($req);

        $this->assertSame('blk_explicit', $guest_bucket);
        $this->assertSame('blk_explicit_mature', $safe_bucket);
        $this->assertSame('all', $adult_bucket);

        $this->assertNotSame('', $guest_key);
        $this->assertNotSame('', $safe_key);
        $this->assertNotSame('', $adult_key);

        // Distinct keys guarantee Explicit stories cannot poison guest or safe-mode cache entries.
        $this->assertNotSame($guest_key, $adult_key);
        $this->assertNotSame($safe_key, $adult_key);
        $this->assertNotSame($guest_key, $safe_key);

        // User-specific hide_library and free-text search bypass shared cache.
        $search_req = new WP_REST_Request(['search' => 'LitRPG', 'sort_by' => 'trending']);
        $hide_req = new WP_REST_Request(['hide_library' => 'library,dropped', 'sort_by' => 'trending']);
        $this->assertSame('', hw_explore_shared_rest_cache_key($search_req));
        $this->assertSame('', hw_explore_shared_rest_cache_key($hide_req));
    }

    public function test_count_only_cache_key_is_versioned_maturity_bucketed_and_bounded(): void {
        $this->stubWpBasics();

        $current_uid = 0;
        Functions\when('get_current_user_id')->alias(static function () use (&$current_uid) {
            return $current_uid;
        });
        Functions\when('hw_account_content_blocked_ratings')->alias(static function ($uid) {
            return (int) $uid === 22 ? [] : ['explicit'];
        });

        $req = new WP_REST_Request([
            'genre' => 'fantasy',
            'status' => 'ongoing',
            'count_only' => '1',
        ]);

        $current_uid = 0;
        $guest_cnt_key = hw_explore_count_cache_key($req);

        $current_uid = 22;
        $adult_cnt_key = hw_explore_count_cache_key($req);

        $this->assertStringStartsWith('hw_exp_cnt_v7_mblk_explicit_', $guest_cnt_key);
        $this->assertStringStartsWith('hw_exp_cnt_v7_mall_', $adult_cnt_key);
        $this->assertNotSame($guest_cnt_key, $adult_cnt_key);

        // >6 active filters must bypass transient cache to guard wp_options cardinality.
        $too_many = new WP_REST_Request([
            'genre' => 'fantasy',
            'status' => 'ongoing',
            'length' => 'long',
            'content_rating' => 'teen',
            'language' => 'english',
            'updated_within' => 'month',
            'rating_min' => '4.0',
        ]);
        $this->assertSame('', hw_explore_count_cache_key($too_many));
        $this->assertSame('', hw_explore_count_cache_key(new WP_REST_Request(['search' => 'dragon'])));
        $this->assertSame('', hw_explore_count_cache_key(new WP_REST_Request(['hide_library' => 'dropped'])));
    }

    public function test_explore_sort_labels_and_story_trust_gate(): void {
        $this->stubWpBasics();

        $labels = hw_explore_sort_labels();
        foreach (['breakout', 'fresh_ink', 'most_shelved', 'completed', 'weekend_reads'] as $key) {
            $this->assertArrayHasKey($key, $labels, "Missing Explore sort label for {$key}");
            $this->assertNotSame('', trim((string) $labels[$key]));
        }

        // Verify Story Trust gate intersects Explore query with eligible story IDs.
        Functions\when('get_current_user_id')->justReturn(0);
        Functions\when('is_user_logged_in')->justReturn(false);
        Functions\when('hw_account_content_blocked_ratings')->justReturn(['explicit']);
        Functions\when('hw_story_discovery_eligible_bool')->justReturn(true);
        Functions\when('get_transient')->justReturn([101, 102, 105]);
        Functions\when('hw_explore_search_story_ids')->justReturn([102, 999]); // 999 is ineligible

        $args = hw_explore_build_story_query_args(new WP_REST_Request([
            'search' => 'LitRPG',
            'sort_by' => 'momentum',
        ]));

        $this->assertIsArray($args);
        $this->assertArrayNotHasKey('s', $args, 'Explore search must use denormalized index IDs instead of bare WP_Query s');
        $this->assertSame([102], $args['post__in']);

        // When no eligible stories match search, query forces impossible [0] set.
        Functions\when('hw_explore_search_story_ids')->justReturn([888, 999]);
        $empty_args = hw_explore_build_story_query_args(new WP_REST_Request(['search' => 'blocked-only']));
        $this->assertSame([0], $empty_args['post__in']);
    }

    public function test_story_tag_taxonomy_seed_has_zero_cross_category_collisions(): void {
        $this->stubWpBasics();

        $map = hw_story_tag_starter_seed_map();
        $seen = [];
        $dupes = [];
        foreach ($map as $cat => $names) {
            foreach ($names as $name) {
                $slug = sanitize_title($name);
                if (isset($seen[$slug])) {
                    $dupes[] = "{$slug} ({$seen[$slug]} & {$cat})";
                }
                $seen[$slug] = $cat;
            }
        }

        $this->assertSame([], $dupes, 'Starter tag seed map must have zero duplicate slugs across categories');

        // Pin exact canonical categories for previously colliding terms.
        $this->assertSame('content_flag', $seen['body-horror'] ?? null);
        $this->assertSame('tone', $seen['comedy'] ?? null);

        // Core genres must not be duplicated in story_tag starter seeds.
        foreach (['romance', 'fantasy', 'sci-fi', 'mystery', 'horror', 'drama'] as $core_genre) {
            $this->assertArrayNotHasKey($core_genre, $seen, "Core genre {$core_genre} should not be seeded as a story_tag");
        }

        // Synonym duplicates removed in favor of canonical slugs.
        foreach (['female-protagonist', 'male-protagonist', 'overpowered-mc', 'villain-mc'] as $syn) {
            $this->assertArrayNotHasKey($syn, $seen, "Synonym {$syn} should not be duplicated in starter seed map");
        }

        $merge_map = hw_story_tag_synonym_merge_map();
        $this->assertSame('female-lead', $merge_map['female-protagonist'] ?? null);
        $this->assertSame('overpowered-protagonist', $merge_map['overpowered-mc'] ?? null);
        $this->assertSame('villain-protagonist', $merge_map['villain-mc'] ?? null);
    }

    public function test_search_boolean_query_hide_library_and_saved_recipes_limits(): void {
        $this->stubWpBasics();

        $this->assertSame('+LitRPG* +dragon*', hw_explore_search_build_boolean_query('LitRPG & dragon!'));
        $this->assertSame('', hw_explore_search_build_boolean_query('of a to'));

        $this->assertSame(['library', 'dropped'], hw_explore_parse_hide_library_modes('library, dropped, bogus, library'));
        $this->assertSame(['library', 'dropped', 'completed'], hw_explore_parse_hide_library_modes('all'));
        $this->assertSame([], hw_explore_parse_hide_library_modes('0'));

        // Saved Filter Recipes: 3 free cap vs Premium expanded limit.
        $meta_store = [];
        $is_premium = false;
        Functions\when('get_user_meta')->alias(static function ($uid, $key, $single = false) use (&$meta_store) {
            return $meta_store[$uid][$key] ?? '';
        });
        Functions\when('update_user_meta')->alias(static function ($uid, $key, $val) use (&$meta_store) {
            $meta_store[$uid][$key] = $val;
            return true;
        });
        Functions\when('hw_user_has_premium')->alias(static function () use (&$is_premium) {
            return $is_premium;
        });
        Functions\when('wp_generate_password')->alias(static function () {
            static $n = 0;
            $n++;
            return 'test' . $n;
        });

        for ($i = 1; $i <= 3; $i++) {
            $res = hw_explore_recipes_save(7, "Recipe {$i}", ['genres' => ['fantasy']]);
            $this->assertTrue($res['ok']);
        }

        // 4th recipe for free user must be rejected with limit_reached.
        $fourth = hw_explore_recipes_save(7, 'Recipe 4', ['genres' => ['mystery']]);
        $this->assertFalse($fourth['ok']);
        $this->assertSame('limit_reached', $fourth['code']);
        $this->assertSame(3, $fourth['limit']);

        // Upgrading to Premium allows saving 4th recipe cleanly.
        $is_premium = true;
        $fourth_prem = hw_explore_recipes_save(7, 'Recipe 4', ['genres' => ['mystery']]);
        $this->assertTrue($fourth_prem['ok']);
        $this->assertCount(4, $fourth_prem['recipes']);
    }

    public function test_personalization_onboarding_prefs_and_negative_signals(): void {
        $this->stubWpBasics();

        Functions\when('get_current_user_id')->justReturn(42);
        Functions\when('is_user_logged_in')->justReturn(true);
        Functions\when('taxonomy_exists')->justReturn(false);
        Functions\when('get_user_meta')->alias(static function ($uid, $key, $single = false) {
            if ((int) $uid === 42 && $key === 'hw_reader_genre_prefs') {
                return ['sci-fi', 'fantasy'];
            }
            if ((int) $uid === 42 && $key === 'hw_reader_muted_story_ids') {
                return [501, 502];
            }
            return '';
        });
        Functions\when('hw_home_reader_affinity_story_ids')->justReturn([]);

        // Onboarding genre prefs surface immediately even with 0 read history.
        $genres = hw_home_reader_affinity_genres(3);
        $slugs = array_column($genres, 'slug');
        $this->assertContains('science-fiction', $slugs);
        $this->assertContains('fantasy', $slugs);

        // Negative signals include muted story IDs cleanly.
        $neg = hw_home_reader_negative_story_ids('', 42);
        $this->assertContains(501, $neg);
        $this->assertContains(502, $neg);
    }

    public function test_cdn_cache_control_prevents_viewer_ad_token_leak(): void {
        $this->stubWpBasics();

        // Organic / internal promo without viewer-bound tokens remains CDN-cacheable for guests.
        $organic_payload = [
            'promos' => [
                ['id' => 'internal-arena', 'variant' => 'arena', 'title' => 'Weekly Prompt'],
            ],
            'hero_slides' => [
                ['story' => ['id' => 10], 'label' => 'Featured'],
            ],
        ];
        $this->assertFalse(hw_discovery_payload_has_viewer_ad_tokens($organic_payload));
        $this->assertSame(
            'public, max-age=60, stale-while-revalidate=300',
            hw_discovery_rest_cache_control(true, $organic_payload)
        );
        $this->assertSame(
            'private, no-store',
            hw_discovery_rest_cache_control(false, $organic_payload)
        );

        // Paid grid promo with imp_token forces private, no-store even for anonymous guests.
        $paid_promo_payload = [
            'promos' => [
                ['id' => 'ad-campaign-9', 'variant' => 'story', 'imp_token' => 'hmac_abc123'],
            ],
        ];
        $this->assertTrue(hw_discovery_payload_has_viewer_ad_tokens($paid_promo_payload));
        $this->assertSame(
            'private, no-store',
            hw_discovery_rest_cache_control(true, $paid_promo_payload)
        );

        // Sponsored home hero slide with click_token forces private, no-store even for guests.
        $sponsored_hero_payload = [
            'hero_slides' => [
                ['story' => ['id' => 10], 'label' => 'Featured'],
                ['story' => ['id' => 25], 'label' => 'Sponsored', 'click_token' => 'hmac_clk999'],
            ],
        ];
        $this->assertTrue(hw_discovery_payload_has_viewer_ad_tokens($sponsored_hero_payload));
        $this->assertSame(
            'private, no-store',
            hw_discovery_rest_cache_control(true, $sponsored_hero_payload)
        );
    }
}
