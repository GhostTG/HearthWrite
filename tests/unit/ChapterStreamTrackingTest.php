<?php
declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;

if (!class_exists('WP_Error')) {
    class WP_Error {
        private string $code;
        private string $message;
        /** @var array<string,mixed> */
        private array $data;

        /**
         * @param string              $code
         * @param string              $message
         * @param array<string,mixed> $data
         */
        public function __construct($code = '', $message = '', $data = []) {
            $this->code = (string) $code;
            $this->message = (string) $message;
            $this->data = is_array($data) ? $data : [];
        }

        public function get_error_code(): string {
            return $this->code;
        }

        public function get_error_message(): string {
            return $this->message;
        }

        /** @return array<string,mixed> */
        public function get_error_data(): array {
            return $this->data;
        }
    }
}

if (!class_exists('WP_REST_Server')) {
    class WP_REST_Server {
        public const READABLE = 'GET';
        public const CREATABLE = 'POST';
    }
}

if (!class_exists('WP_REST_Request')) {
    class WP_REST_Request implements ArrayAccess {
        /** @var array<string,mixed> */
        private array $params;

        /** @param array<string,mixed> $params */
        public function __construct(array $params = []) {
            $this->params = $params;
        }

        public function get_param(string $key) {
            return $this->params[$key] ?? null;
        }

        public function has_param(string $key): bool {
            return array_key_exists($key, $this->params);
        }

        /** @return array<string,mixed> */
        public function get_query_params(): array {
            return $this->params;
        }

        public function offsetExists($offset): bool {
            return array_key_exists((string) $offset, $this->params);
        }

        #[\ReturnTypeWillChange]
        public function offsetGet($offset) {
            return $this->params[(string) $offset] ?? null;
        }

        public function offsetSet($offset, $value): void {
            $this->params[(string) $offset] = $value;
        }

        public function offsetUnset($offset): void {
            unset($this->params[(string) $offset]);
        }
    }
}

if (!class_exists('WP_REST_Response')) {
    class WP_REST_Response {
        /** @var mixed */
        private $data;
        private int $status;
        /** @var array<string,string> */
        private array $headers = [];

        /** @param mixed $data */
        public function __construct($data = null, int $status = 200) {
            $this->data = $data;
            $this->status = $status;
        }

        /** @return mixed */
        public function get_data() {
            return $this->data;
        }

        public function get_status(): int {
            return $this->status;
        }

        public function header(string $key, string $value): void {
            $this->headers[$key] = $value;
        }

        /** @return array<string,string> */
        public function get_headers(): array {
            return $this->headers;
        }
    }
}

/**
 * Pure-unit tests for Wave 1A:
 * - Edge-cache split for chapter-reader REST (`?static=1` vs `/state`)
 * - Cache-Control header isolation (gated/paid chapters never publicly cached)
 * - Static payload viewer-state sanitization while preserving backward compatibility
 * - REST route registration for `/chapter-reader/{id}` and `/chapter-reader/{id}/state`
 * - Inline tracker stream handoff & client virtualization/tracker contracts
 */
final class ChapterStreamTrackingTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        Monkey\setUp();
        Functions\when('add_action')->justReturn(true);
        Functions\when('add_filter')->justReturn(true);
        Functions\when('add_shortcode')->justReturn(true);

        self::require_module('HearthWriteChapterReaderRender.php');
        self::require_module('HearthWriteStoryHeroShortcode.php');

        Monkey\tearDown();
    }

    private function stubWpCore(): void {
        Functions\when('absint')->alias(static fn($v): int => abs((int) $v));
        Functions\when('__')->alias(static fn($text): string => (string) $text);
        Functions\when('is_wp_error')->alias(static fn($v): bool => $v instanceof WP_Error);
        Functions\when('rest_ensure_response')->alias(static function ($data) {
            if ($data instanceof WP_REST_Response || $data instanceof WP_Error) {
                return $data;
            }
            return new WP_REST_Response($data, 200);
        });
        Functions\when('wp_json_encode')->alias(static fn($v) => json_encode($v));
        Functions\when('wp_kses_post')->alias(static fn($html): string => (string) $html);
        Functions\when('wp_strip_all_tags')->alias(static fn($text): string => strip_tags((string) $text));
        Functions\when('esc_attr')->alias(static fn($v): string => (string) $v);
        Functions\when('esc_html')->alias(static fn($v): string => (string) $v);
        Functions\when('esc_url')->alias(static fn($v): string => (string) $v);
        Functions\when('esc_url_raw')->alias(static fn($v): string => (string) $v);
        Functions\when('get_option')->alias(static fn($k, $default = false) => $k === 'date_format' ? 'Y-m-d' : $default);
        Functions\when('get_current_user_id')->justReturn(42);
        Functions\when('is_admin')->justReturn(false);
        Functions\when('get_post_meta')->justReturn('');
        Functions\when('get_comments_number')->justReturn(3);
        Functions\when('update_post_meta')->justReturn(true);
    }

    private function stubPublishedChapter(int $chapter_id, int $story_id, array $overrides = []): void {
        $this->stubWpCore();

        Functions\when('get_post_type')->alias(static fn($id) => (int) $id === $chapter_id ? 'chapter' : 'post');
        Functions\when('get_post_status')->alias(static fn($id) => (int) $id === $chapter_id ? 'publish' : 'draft');
        Functions\when('get_post_meta')->alias(static function ($id, $key = '', $single = false) use ($chapter_id, $story_id, $overrides) {
            if ((int) $id !== $chapter_id) {
                return '';
            }
            if ($key === 'story') {
                return $story_id;
            }
            if ($key === 'chapter_number') {
                return '1';
            }
            if ($key === 'hw_chapter_like_count') {
                return $overrides['like_count'] ?? 17;
            }
            return '';
        });
        Functions\when('get_post_field')->alias(static fn($field, $id) => $field === 'post_content' ? '<p>Chapter body prose for reader scale.</p>' : '');
        Functions\when('get_the_title')->alias(static fn($id) => (int) $id === $chapter_id ? 'Chapter One' : 'Story Title');
        Functions\when('get_permalink')->alias(static fn($id) => 'https://example.test/chapter/' . (int) $id . '/');
        Functions\when('get_the_date')->justReturn('2026-12-30');
        Functions\when('hw_story_get_chapter_meta_rows')->alias(static fn($sid) => [
            ['ID' => $chapter_id, 'post_title' => 'Chapter One'],
        ]);
        Functions\when('hw_find_chapter_like')->justReturn($overrides['liked'] ?? true);
        Functions\when('hw_reader_bookmark_get_for_story')->justReturn($overrides['bookmark'] ?? [
            'story_id' => $story_id,
            'chapter_id' => $chapter_id,
            'scroll_y' => 420,
            'para_idx' => 3,
        ]);
        Functions\when('hw_chapter_poll_state')->justReturn($overrides['poll_state'] ?? [
            'chapter_id' => $chapter_id,
            'question' => 'Who survives?',
            'my_vote' => 1,
            'total_votes' => 12,
            'options' => [
                ['index' => 0, 'label' => 'Aria', 'votes' => 4, 'pct' => 33],
                ['index' => 1, 'label' => 'Kael', 'votes' => 8, 'pct' => 67],
            ],
        ]);
        Functions\when('hw_chapter_poll_html')->justReturn(
            '<section class="hw-rd-poll has-voted" data-hw-chapter-poll data-chapter-id="' . $chapter_id . '" data-nonce="secret_story_nonce" data-rest-nonce="secret_rest_nonce"><button class="hw-rd-poll__opt is-selected" aria-pressed="true"></button></section>'
        );
        Functions\when('hw_cosmetics_reader_kit_context')->justReturn([
            'active' => true,
            'wrapper_class' => 'hw-rk-gold',
        ]);
        Functions\when('apply_filters')->alias(static function ($hook, $value) use ($overrides) {
            if ($hook === 'hw_chapter_reader_payload' && is_array($value)) {
                $value['gated'] = $overrides['gated'] ?? false;
                $value['can_read'] = $overrides['can_read'] ?? true;
            }
            return $value;
        });
    }

    public function test_cache_control_header_contract_for_public_and_gated_chapters(): void {
        $this->stubWpCore();

        // Public readable chapter with ?static=1 -> public, max-age=300
        $public_payload = ['chapter_id' => 101, 'gated' => false, 'can_read' => true];
        $this->assertTrue(hw_chapter_reader_is_public_cacheable($public_payload, 101));
        $this->assertSame('public, max-age=300', hw_chapter_reader_cache_control_header($public_payload, true, 101));

        // Public readable chapter WITHOUT ?static=1 -> private, no-store (backward compatible)
        $this->assertSame('private, no-store', hw_chapter_reader_cache_control_header($public_payload, false, 101));

        // Gated/paid chapter even when logged-in subscriber has can_read=true -> NEVER publicly cached
        $gated_entitled = ['chapter_id' => 102, 'gated' => true, 'can_read' => true];
        $this->assertFalse(hw_chapter_reader_is_public_cacheable($gated_entitled, 102));
        $this->assertSame('private, no-store', hw_chapter_reader_cache_control_header($gated_entitled, true, 102));

        // Unreadable chapter -> NEVER publicly cached
        $unreadable = ['chapter_id' => 103, 'gated' => false, 'can_read' => false];
        $this->assertFalse(hw_chapter_reader_is_public_cacheable($unreadable, 103));
        $this->assertSame('private, no-store', hw_chapter_reader_cache_control_header($unreadable, true, 103));
    }

    public function test_static_sanitize_payload_neutralizes_viewer_fields_and_poll_nonces(): void {
        $this->stubWpCore();

        $raw = [
            'chapter_id' => 55,
            'story_id' => 10,
            'title' => 'Dawn',
            'chapter_html' => '<p>Hello world</p>',
            'like_count' => 9,
            'liked' => true,
            'bookmark_state' => true,
            'bookmark' => ['chapter_id' => 55, 'scroll_y' => 300],
            'reader_kit' => ['active' => true, 'wrapper_class' => 'hw-rk-custom'],
            'poll_html' => '<section class="hw-rd-poll has-voted" data-nonce="abc123" data-rest-nonce="xyz789"><button class="hw-rd-poll__opt is-selected" aria-pressed="true"></button></section>',
        ];

        $sanitized = hw_chapter_reader_static_sanitize_payload($raw);

        $this->assertSame(55, $sanitized['chapter_id']);
        $this->assertSame('<p>Hello world</p>', $sanitized['chapter_html']);
        $this->assertSame(9, $sanitized['like_count']);
        $this->assertFalse($sanitized['liked']);
        $this->assertFalse($sanitized['bookmark_state']);
        $this->assertNull($sanitized['bookmark']);
        $this->assertSame(['active' => false], $sanitized['reader_kit']);
        $this->assertStringNotContainsString('abc123', $sanitized['poll_html']);
        $this->assertStringNotContainsString('xyz789', $sanitized['poll_html']);
        $this->assertStringNotContainsString('has-voted', $sanitized['poll_html']);
        $this->assertStringNotContainsString('is-selected', $sanitized['poll_html']);
        $this->assertStringContainsString('aria-pressed="false"', $sanitized['poll_html']);
    }

    public function test_state_endpoint_returns_expected_dynamic_payload_and_private_no_store_header(): void {
        $this->stubPublishedChapter(201, 20, [
            'liked' => true,
            'like_count' => 44,
            'can_read' => true,
        ]);

        $req = new WP_REST_Request(['chapter_id' => 201]);
        $res = hw_chapter_reader_state_rest_response($req);

        $this->assertInstanceOf(WP_REST_Response::class, $res);
        $headers = $res->get_headers();
        $this->assertSame('private, no-store', $headers['Cache-Control'] ?? '');

        $data = $res->get_data();
        $this->assertSame(201, $data['chapter_id']);
        $this->assertTrue($data['liked']);
        $this->assertSame(44, $data['like_count']);
        $this->assertIsArray($data['bookmark']);
        $this->assertSame(201, $data['bookmark']['chapter_id']);
        $this->assertIsArray($data['poll_state']);
        $this->assertSame(1, $data['poll_state']['my_vote']);
        $this->assertTrue($data['can_read']);
    }

    public function test_state_endpoint_returns_404_for_missing_or_unpublished_chapter(): void {
        $this->stubWpCore();
        Functions\when('get_post_type')->justReturn('post');
        Functions\when('get_post_status')->justReturn('draft');

        $req = new WP_REST_Request(['chapter_id' => 999]);
        $res = hw_chapter_reader_state_rest_response($req);

        $this->assertInstanceOf(WP_Error::class, $res);
        $this->assertSame('invalid_chapter', $res->get_error_code());
        $this->assertSame(404, $res->get_error_data()['status'] ?? null);
    }

    public function test_chapter_reader_rest_response_sets_public_ttl_only_for_static_public_chapters(): void {
        $this->stubPublishedChapter(301, 30, [
            'gated' => false,
            'can_read' => true,
            'liked' => true,
            'like_count' => 12,
        ]);

        // 1. ?static=1 on public chapter -> Cache-Control: public, max-age=300 + neutral viewer state
        $static_res = hw_chapter_reader_rest_response(new WP_REST_Request([
            'chapter_id' => 301,
            'static' => '1',
        ]));
        $this->assertInstanceOf(WP_REST_Response::class, $static_res);
        $this->assertSame('public, max-age=300', $static_res->get_headers()['Cache-Control'] ?? '');
        $static_data = $static_res->get_data();
        $this->assertSame(301, $static_data['chapter_id']);
        $this->assertFalse($static_data['liked']);
        $this->assertNull($static_data['bookmark']);
        $this->assertStringContainsString('Chapter body prose', $static_data['chapter_html']);

        // 2. Default request (no static=1) -> Cache-Control: private, no-store + live viewer state preserved
        $default_res = hw_chapter_reader_rest_response(new WP_REST_Request([
            'chapter_id' => 301,
        ]));
        $this->assertInstanceOf(WP_REST_Response::class, $default_res);
        $this->assertSame('private, no-store', $default_res->get_headers()['Cache-Control'] ?? '');
        $default_data = $default_res->get_data();
        $this->assertTrue($default_data['liked']);
        $this->assertIsArray($default_data['bookmark']);
    }

    public function test_chapter_reader_rest_response_never_publicly_caches_gated_chapter_with_static_param(): void {
        $this->stubPublishedChapter(302, 30, [
            'gated' => true,
            'can_read' => true,
            'liked' => true,
        ]);

        $res = hw_chapter_reader_rest_response(new WP_REST_Request([
            'chapter_id' => 302,
            'static' => '1',
        ]));
        $this->assertInstanceOf(WP_REST_Response::class, $res);
        $this->assertSame('private, no-store', $res->get_headers()['Cache-Control'] ?? '');
        $data = $res->get_data();
        $this->assertTrue($data['can_read']);
        $this->assertStringContainsString('Chapter body prose', $data['chapter_html']);
    }

    public function test_rest_route_registration_registers_reader_and_companion_state_routes(): void {
        $this->stubWpCore();
        $registered = [];
        Functions\when('register_rest_route')->alias(static function ($ns, $route, $args) use (&$registered) {
            $registered[$ns . $route] = $args;
            return true;
        });

        hw_chapter_reader_register_rest_routes();

        $this->assertArrayHasKey('hearthwrite/v1/chapter-reader/(?P<chapter_id>\d+)', $registered);
        $this->assertArrayHasKey('hearthwrite/v1/chapter-reader/(?P<chapter_id>\d+)/state', $registered);
        $this->assertSame('__return_true', $registered['hearthwrite/v1/chapter-reader/(?P<chapter_id>\d+)/state']['permission_callback']);
        $this->assertSame(WP_REST_Server::READABLE, $registered['hearthwrite/v1/chapter-reader/(?P<chapter_id>\d+)/state']['methods']);
    }

    public function test_tracking_bootstrap_and_reader_js_expose_unified_stream_contract(): void {
        $root = dirname(__DIR__, 2);
        $tracking_src = (string) file_get_contents($root . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteTracking1Handlers.php');
        $reader_js = (string) file_get_contents($root . '/wp-content/themes/kadence-child/JS/HearthWriteChapterReader.js');

        // Inline bootstrap must detect [data-hw-reader-stream] and expose session helpers on HearthwriteChapter
        $this->assertStringContainsString('[data-hw-reader-stream]', $tracking_src);
        $this->assertStringContainsString('HearthwriteChapter.getSessionId', $tracking_src);
        $this->assertStringContainsString('HearthwriteChapter.postTracking', $tracking_src);
        $this->assertStringContainsString('HearthwriteChapter.streamCoordinated=true', $tracking_src);

        // Reader JS must coordinate open, scroll milestones, complete, dwell time, virtualization, and static+state fetch
        $this->assertStringContainsString('hw_track_chapter_open', $reader_js);
        $this->assertStringContainsString('hw_track_scroll_milestone', $reader_js);
        $this->assertStringContainsString('hw_complete_chapter', $reader_js);
        $this->assertStringContainsString('hw_track_chapter_time', $reader_js);
        $this->assertStringContainsString('data-hw-virtualized', $reader_js);
        $this->assertStringContainsString('?static=1', $reader_js);
        $this->assertStringContainsString("'/state'", $reader_js);
    }
}
