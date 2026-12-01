<?php

/**
 * Self-reviews and guest reviews are rejected at the AJAX boundary (gamification §5.3).
 */
final class ReviewSelfAndGuestTest extends HearthwriteTestCase {

    /** @var int */
    private $author_id;

    /** @var int */
    private $story_id;

    public function set_up() {
        parent::set_up();
        $this->author_id = (int) self::factory()->user->create();
        $this->story_id = $this->make_story(['post_author' => $this->author_id]);
        if (function_exists('hw_review_store_install')) {
            hw_review_store_install();
        }
    }

    /**
     * @return array<string,mixed>|null
     */
    private function run_submit_review() {
        $_POST = [
            'action' => 'hw_submit_review',
            'nonce' => wp_create_nonce('hw_story_nonce'),
            'story_id' => $this->story_id,
            'interaction_rating_overall' => '4',
            'interaction_review' => '<p>Nice work.</p>',
        ];
        $_REQUEST = $_POST;

        $throw = static function () {
            return static function ($message) {
                throw new WPDieException((string) $message);
            };
        };
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', $throw);

        ob_start();
        try {
            hw_ajax_submit_review();
            $body = (string) ob_get_clean();
            return json_decode($body, true);
        } catch (WPDieException $e) {
            $body = (string) ob_get_clean();
            $decoded = json_decode($body, true);
            if (is_array($decoded)) {
                return $decoded;
            }
            return ['success' => false, 'data' => ['message' => $e->getMessage()]];
        } finally {
            remove_filter('wp_die_ajax_handler', $throw);
            remove_filter('wp_doing_ajax', '__return_true');
            unset($_POST, $_REQUEST);
        }
    }

    public function test_guest_review_is_rejected(): void {
        $this->become_guest('reviewer');
        $result = $this->run_submit_review();
        $this->assertFalse(!empty($result['success']));
        $message = (string) ($result['data']['message'] ?? $result['data'] ?? '');
        $this->assertStringContainsStringIgnoringCase('log in', $message);
    }

    public function test_author_self_review_is_rejected(): void {
        $this->become_user($this->author_id);
        $result = $this->run_submit_review();
        $this->assertFalse(!empty($result['success']));
        $message = (string) ($result['data']['message'] ?? $result['data'] ?? '');
        $this->assertStringContainsStringIgnoringCase("can't review your own story", $message);
    }

    public function test_other_user_review_is_accepted(): void {
        $reader = (int) self::factory()->user->create();
        $this->become_user($reader);
        $result = $this->run_submit_review();
        $this->assertTrue(!empty($result['success']), wp_json_encode($result));
    }
}
