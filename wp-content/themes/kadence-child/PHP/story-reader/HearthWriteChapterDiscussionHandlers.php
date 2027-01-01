<?php
/**
 * Split module from HearthWriteChapterDiscussion.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_chapter_poll_html')) {
    /**
     * Render Clay chapter poll card when configured by the author.
     *
     * @param int $chapter_id
     * @return string
     */
    function hw_chapter_poll_html($chapter_id) {
        $state = hw_chapter_poll_state($chapter_id);
        if (!$state) {
            return '';
        }
        $voted = (int) $state['my_vote'] >= 0;
        ob_start();
        ?>
        <section
            class="hw-rd-poll<?php echo $voted ? ' has-voted' : ''; ?>"
            data-hw-chapter-poll
            data-chapter-id="<?php echo esc_attr((string) $state['chapter_id']); ?>"
            data-rest-url="<?php echo esc_url(rest_url('hearthwrite/v1/chapter-poll/vote')); ?>"
            data-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>"
            data-rest-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>"
            aria-label="<?php echo esc_attr__('Chapter poll', 'default'); ?>"
        >
            <header class="hw-rd-poll__head">
                <span class="hw-rd-poll__kicker"><?php esc_html_e('Author poll', 'default'); ?></span>
                <h3 class="hw-rd-poll__q"><?php echo esc_html((string) $state['question']); ?></h3>
            </header>
            <div class="hw-rd-poll__opts" data-hw-poll-opts>
                <?php foreach ($state['options'] as $opt) :
                    $idx = (int) $opt['index'];
                    $mine = ((int) $state['my_vote'] === $idx);
                    $pct = (int) $opt['pct'];
                    ?>
                    <button
                        type="button"
                        class="hw-rd-poll__opt<?php echo $mine ? ' is-selected' : ''; ?>"
                        data-hw-poll-vote="<?php echo esc_attr((string) $idx); ?>"
                        aria-pressed="<?php echo $mine ? 'true' : 'false'; ?>"
                        style="--poll-pct: <?php echo esc_attr((string) ($voted ? $pct : 0)); ?>%;"
                    >
                        <span class="hw-rd-poll__fill" aria-hidden="true"></span>
                        <span class="hw-rd-poll__label"><?php echo esc_html((string) $opt['label']); ?></span>
                        <span class="hw-rd-poll__pct" data-hw-poll-pct><?php echo $voted ? esc_html($pct . '%') : ''; ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
            <p class="hw-rd-poll__meta" data-hw-poll-meta>
                <?php
                $tv = (int) $state['total_votes'];
                echo esc_html(sprintf(_n('%s vote', '%s votes', $tv, 'default'), number_format_i18n($tv)));
                ?>
            </p>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

add_action('rest_api_init', static function () {
    register_rest_route('hearthwrite/v1', '/chapter-poll/vote', [
        'methods' => 'POST',
        'permission_callback' => static function (WP_REST_Request $req) {
            $wp_nonce = (string) $req->get_header('X-WP-Nonce');
            if ($wp_nonce !== '' && wp_verify_nonce($wp_nonce, 'wp_rest')) {
                return true;
            }
            $nonce = (string) ($req->get_header('X-HW-Nonce') ?: $req->get_param('nonce'));
            return $nonce !== '' && (bool) wp_verify_nonce($nonce, 'hw_story_nonce');
        },
        'callback' => static function (WP_REST_Request $req) {
            $chapter_id = absint($req->get_param('chapter_id'));
            $option_index = (int) $req->get_param('option_index');
            if (!hw_chapter_discussion_can_access_chapter($chapter_id)) {
                return new WP_Error('invalid_chapter', __('Chapter not available.', 'default'), ['status' => 404]);
            }
            $options = hw_chapter_poll_options_for_chapter($chapter_id);
            if ($option_index < 0 || $option_index >= count($options)) {
                return new WP_Error('invalid_option', __('Invalid poll option.', 'default'), ['status' => 400]);
            }
            if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('chapter_poll_vote', 30, 60)) {
                return new WP_Error('rate_limited', __('Too many votes; try again shortly.', 'default'), ['status' => 429]);
            }
            hw_chapter_discussion_ensure_para_columns();
            global $wpdb;
            $polls_t = hw_table_name('hw_chapter_poll_votes');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $polls_t)) !== $polls_t) {
                hw_chapter_discussion_install_tables();
            }
            $story_id = hw_chapter_discussion_story_id_for_chapter($chapter_id);
            $reader_key = hw_current_user_or_guest_key();
            $uid = hw_chapter_discussion_reader_user_id();
            $now = hw_now_mysql();
            $wpdb->query(
                $wpdb->prepare(
                    "INSERT INTO %i (chapter_id, story_id, user_id, reader_key, option_index, created_at, updated_at)
                     VALUES (%d, %d, %d, %s, %d, %s, %s)
                     ON DUPLICATE KEY UPDATE option_index = VALUES(option_index), updated_at = VALUES(updated_at)",
                    $polls_t,
                    $chapter_id,
                    $story_id,
                    $uid > 0 ? $uid : 0,
                    $reader_key,
                    $option_index,
                    $now,
                    $now
                )
            );
            return rest_ensure_response(['poll' => hw_chapter_poll_state($chapter_id)]);
        },
    ]);
});

if (!function_exists('hw_chapter_discussion_user_can_moderate_story')) {
    /**
     * Story owner (post_author === user_id) or editors/admins (edit_others_posts).
     *
     * @param int $story_id
     * @param int $user_id
     * @return bool
     */
    function hw_chapter_discussion_user_can_moderate_story($story_id, $user_id = 0): bool {
        $story_id = absint($story_id);
        $user_id = absint($user_id);
        if ($user_id <= 0 && function_exists('get_current_user_id')) {
            $user_id = (int) get_current_user_id();
        }
        if ($story_id <= 0 || $user_id <= 0) {
            return false;
        }
        if (function_exists('user_can') && user_can($user_id, 'edit_others_posts')) {
            return true;
        }
        $post = get_post($story_id);
        if (!$post || !isset($post->post_type) || (string) $post->post_type !== 'story') {
            return false;
        }
        return (int) ($post->post_author ?? 0) === $user_id;
    }
}

if (!function_exists('hw_chapter_discussion_is_user_muted_on_story')) {
    /**
     * Check whether a user is muted from commenting on a specific story.
     *
     * @param int $story_id
     * @param int $user_id
     * @return bool
     */
    function hw_chapter_discussion_is_user_muted_on_story($story_id, $user_id): bool {
        $story_id = absint($story_id);
        $user_id = absint($user_id);
        if ($story_id <= 0 || $user_id <= 0 || !function_exists('hw_table_name')) {
            return false;
        }
        global $wpdb;
        $table = hw_table_name('hw_story_comment_mutes');
        $exists = function_exists('hw_table_exists')
            ? hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        if (!$exists) {
            return false;
        }
        $hit = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT id FROM %i WHERE story_id = %d AND muted_user_id = %d LIMIT 1',
            $table,
            $story_id,
            $user_id
        ));
        return $hit > 0;
    }
}

if (!function_exists('hw_chapter_discussion_audit_mod_action')) {
    /**
     * Record an author chapter-comment moderation action in hw_moderation_audit when available.
     *
     * @param int                  $actor_id
     * @param string               $action_key
     * @param array<string,mixed>  $meta
     * @return void
     */
    function hw_chapter_discussion_audit_mod_action(int $actor_id, string $action_key, array $meta = []): void {
        global $wpdb;
        if (!function_exists('hw_table_name')) {
            return;
        }
        $audit_t = hw_table_name('hw_moderation_audit');
        $exists = function_exists('hw_table_exists')
            ? hw_table_exists($audit_t)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $audit_t)) === $audit_t);
        if (!$exists) {
            return;
        }
        if (function_exists('hw_moderation_audit_log')) {
            hw_moderation_audit_log(0, $actor_id, $action_key, $meta);
            return;
        }
        $now = function_exists('hw_now_mysql') ? hw_now_mysql() : current_time('mysql');
        $wpdb->insert(
            $audit_t,
            [
                'queue_id' => 0,
                'actor_id' => absint($actor_id),
                'action_key' => sanitize_key($action_key),
                'meta_json' => $meta ? wp_json_encode($meta) : null,
                'created_at' => $now,
            ],
            ['%d', '%d', '%s', '%s', '%s']
        );
    }
}

if (!function_exists('hw_chapter_discussion_author_moderate_comment')) {
    /**
     * Toggle a chapter comment between approved and author_hidden.
     *
     * @param int    $comment_id
     * @param int    $actor_id
     * @param string $target_status Optional explicit status ('approved' or 'author_hidden').
     * @return array<string,mixed>
     */
    function hw_chapter_discussion_author_moderate_comment(int $comment_id, int $actor_id, string $target_status = ''): array {
        $comment_id = absint($comment_id);
        $actor_id = absint($actor_id);
        if ($comment_id <= 0 || $actor_id <= 0) {
            return ['ok' => false, 'status' => 400, 'message' => 'Invalid comment.'];
        }
        global $wpdb;
        $table = hw_table_name('hw_chapter_comments');
        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id, chapter_id, story_id, user_id, status, is_pinned FROM %i WHERE id = %d LIMIT 1',
                $table,
                $comment_id
            ),
            ARRAY_A
        );
        if (empty($row['id'])) {
            return ['ok' => false, 'status' => 404, 'message' => 'Comment not found.'];
        }
        $story_id = (int) ($row['story_id'] ?? 0);
        if ($story_id <= 0 && !empty($row['chapter_id'])) {
            $story_id = hw_chapter_discussion_story_id_for_chapter((int) $row['chapter_id']);
        }
        if (!hw_chapter_discussion_user_can_moderate_story($story_id, $actor_id)) {
            return ['ok' => false, 'status' => 403, 'message' => 'Only the story author can moderate chapter comments.'];
        }

        $current = (string) ($row['status'] ?? 'approved');
        if ($current === 'deleted') {
            return ['ok' => false, 'status' => 400, 'message' => 'Deleted comments cannot be moderated.'];
        }
        $target_status = sanitize_key($target_status);
        if ($target_status === '') {
            $new_status = ($current === 'author_hidden') ? 'approved' : 'author_hidden';
        } elseif (in_array($target_status, ['approved', 'author_hidden'], true)) {
            $new_status = $target_status;
        } else {
            return ['ok' => false, 'status' => 400, 'message' => 'Invalid target status.'];
        }

        $now = function_exists('hw_now_mysql') ? hw_now_mysql() : current_time('mysql');
        $new_pinned = ($new_status === 'author_hidden') ? 0 : (int) !empty($row['is_pinned']);
        $updated = $wpdb->update(
            $table,
            [
                'status' => $new_status,
                'is_pinned' => $new_pinned,
                'moderated_by' => $actor_id,
                'moderated_at' => $now,
                'updated_at' => $now,
            ],
            ['id' => $comment_id],
            ['%s', '%d', '%d', '%s', '%s'],
            ['%d']
        );
        if ($updated === false) {
            return ['ok' => false, 'status' => 500, 'message' => 'Could not update comment status.'];
        }

        hw_chapter_discussion_audit_mod_action(
            $actor_id,
            $new_status === 'author_hidden' ? 'author_hide_chapter_comment' : 'author_restore_chapter_comment',
            [
                'comment_id' => $comment_id,
                'chapter_id' => (int) ($row['chapter_id'] ?? 0),
                'story_id' => $story_id,
                'subject_user_id' => (int) ($row['user_id'] ?? 0),
                'previous_status' => $current,
                'status' => $new_status,
            ]
        );

        return [
            'ok' => true,
            'comment_id' => $comment_id,
            'chapter_id' => (int) ($row['chapter_id'] ?? 0),
            'story_id' => $story_id,
            'status' => $new_status,
            'is_pinned' => $new_pinned === 1,
        ];
    }
}

if (!function_exists('hw_chapter_discussion_author_pin_comment')) {
    /**
     * Pin or unpin a chapter comment (max 1 pinned comment per chapter).
     *
     * @param int       $comment_id
     * @param int       $actor_id
     * @param bool|null $pin Optional explicit pin state; null toggles.
     * @return array<string,mixed>
     */
    function hw_chapter_discussion_author_pin_comment(int $comment_id, int $actor_id, ?bool $pin = null): array {
        $comment_id = absint($comment_id);
        $actor_id = absint($actor_id);
        if ($comment_id <= 0 || $actor_id <= 0) {
            return ['ok' => false, 'status' => 400, 'message' => 'Invalid comment.'];
        }
        global $wpdb;
        $table = hw_table_name('hw_chapter_comments');
        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id, chapter_id, story_id, user_id, status, is_pinned FROM %i WHERE id = %d LIMIT 1',
                $table,
                $comment_id
            ),
            ARRAY_A
        );
        if (empty($row['id'])) {
            return ['ok' => false, 'status' => 404, 'message' => 'Comment not found.'];
        }
        $chapter_id = (int) ($row['chapter_id'] ?? 0);
        $story_id = (int) ($row['story_id'] ?? 0);
        if ($story_id <= 0 && $chapter_id > 0) {
            $story_id = hw_chapter_discussion_story_id_for_chapter($chapter_id);
        }
        if (!hw_chapter_discussion_user_can_moderate_story($story_id, $actor_id)) {
            return ['ok' => false, 'status' => 403, 'message' => 'Only the story author can pin chapter comments.'];
        }

        $want_pin = ($pin === null) ? empty($row['is_pinned']) : $pin;
        if ($want_pin && (string) ($row['status'] ?? '') !== 'approved') {
            return ['ok' => false, 'status' => 400, 'message' => 'Only approved comments can be pinned.'];
        }

        $now = function_exists('hw_now_mysql') ? hw_now_mysql() : current_time('mysql');
        if ($want_pin && $chapter_id > 0) {
            $wpdb->update(
                $table,
                ['is_pinned' => 0, 'updated_at' => $now],
                ['chapter_id' => $chapter_id, 'is_pinned' => 1],
                ['%d', '%s'],
                ['%d', '%d']
            );
        }

        $updated = $wpdb->update(
            $table,
            [
                'is_pinned' => $want_pin ? 1 : 0,
                'moderated_by' => $actor_id,
                'moderated_at' => $now,
                'updated_at' => $now,
            ],
            ['id' => $comment_id],
            ['%d', '%d', '%s', '%s'],
            ['%d']
        );
        if ($updated === false) {
            return ['ok' => false, 'status' => 500, 'message' => 'Could not update pin state.'];
        }

        hw_chapter_discussion_audit_mod_action(
            $actor_id,
            $want_pin ? 'author_pin_chapter_comment' : 'author_unpin_chapter_comment',
            [
                'comment_id' => $comment_id,
                'chapter_id' => $chapter_id,
                'story_id' => $story_id,
                'is_pinned' => $want_pin,
            ]
        );

        return [
            'ok' => true,
            'comment_id' => $comment_id,
            'chapter_id' => $chapter_id,
            'story_id' => $story_id,
            'is_pinned' => $want_pin,
        ];
    }
}

if (!function_exists('hw_chapter_discussion_author_mute_commenter')) {
    /**
     * Mute or unmute a commenter on a specific story.
     *
     * @param int       $story_id
     * @param int       $target_user_id
     * @param int       $actor_id
     * @param bool|null $mute Optional explicit mute state; null toggles.
     * @param string    $reason Optional short reason (max 160 chars).
     * @return array<string,mixed>
     */
    function hw_chapter_discussion_author_mute_commenter(
        int $story_id,
        int $target_user_id,
        int $actor_id,
        ?bool $mute = null,
        string $reason = ''
    ): array {
        $story_id = absint($story_id);
        $target_user_id = absint($target_user_id);
        $actor_id = absint($actor_id);
        if ($story_id <= 0 || $target_user_id <= 0 || $actor_id <= 0) {
            return ['ok' => false, 'status' => 400, 'message' => 'Invalid story or user.'];
        }
        if (!hw_chapter_discussion_user_can_moderate_story($story_id, $actor_id)) {
            return ['ok' => false, 'status' => 403, 'message' => 'Only the story author can mute commenters on this story.'];
        }
        if ($target_user_id === $actor_id) {
            return ['ok' => false, 'status' => 400, 'message' => 'You cannot mute yourself.'];
        }

        global $wpdb;
        $table = hw_table_name('hw_story_comment_mutes');
        $already = hw_chapter_discussion_is_user_muted_on_story($story_id, $target_user_id);
        $want_mute = ($mute === null) ? !$already : $mute;
        $clean_reason = mb_substr(trim(sanitize_text_field($reason)), 0, 160);
        $now = function_exists('hw_now_mysql') ? hw_now_mysql() : current_time('mysql');

        if ($want_mute) {
            if ($already) {
                $wpdb->update(
                    $table,
                    ['muted_by' => $actor_id, 'reason' => $clean_reason],
                    ['story_id' => $story_id, 'muted_user_id' => $target_user_id],
                    ['%d', '%s'],
                    ['%d', '%d']
                );
            } else {
                $inserted = $wpdb->insert(
                    $table,
                    [
                        'story_id' => $story_id,
                        'muted_user_id' => $target_user_id,
                        'muted_by' => $actor_id,
                        'reason' => $clean_reason,
                        'created_at' => $now,
                    ],
                    ['%d', '%d', '%d', '%s', '%s']
                );
                if (!$inserted) {
                    return ['ok' => false, 'status' => 500, 'message' => 'Could not mute commenter.'];
                }
            }
        } else {
            $wpdb->delete(
                $table,
                ['story_id' => $story_id, 'muted_user_id' => $target_user_id],
                ['%d', '%d']
            );
        }

        hw_chapter_discussion_audit_mod_action(
            $actor_id,
            $want_mute ? 'author_mute_story_commenter' : 'author_unmute_story_commenter',
            [
                'story_id' => $story_id,
                'muted_user_id' => $target_user_id,
                'reason' => $clean_reason,
                'muted' => $want_mute,
            ]
        );

        return [
            'ok' => true,
            'story_id' => $story_id,
            'muted_user_id' => $target_user_id,
            'muted' => $want_mute,
            'reason' => $clean_reason,
        ];
    }
}

function hw_ajax_author_moderate_chapter_comment() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required.'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('author_moderate_chapter_comment', 40, 60);
    }
    $comment_id = isset($_POST['comment_id']) ? absint($_POST['comment_id']) : 0;
    $target_status = isset($_POST['status']) ? sanitize_key((string) wp_unslash($_POST['status'])) : '';
    $res = hw_chapter_discussion_author_moderate_comment($comment_id, (int) get_current_user_id(), $target_status);
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => (string) ($res['message'] ?? 'Moderation failed.')], (int) ($res['status'] ?? 400));
    }
    wp_send_json_success($res);
}
add_action('wp_ajax_hw_author_moderate_chapter_comment', 'hw_ajax_author_moderate_chapter_comment');

function hw_ajax_author_pin_chapter_comment() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required.'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('author_pin_chapter_comment', 30, 60);
    }
    $comment_id = isset($_POST['comment_id']) ? absint($_POST['comment_id']) : 0;
    $pin = null;
    if (isset($_POST['pin']) && $_POST['pin'] !== '') {
        $pin = sanitize_text_field((string) wp_unslash($_POST['pin'])) === '1';
    }
    $res = hw_chapter_discussion_author_pin_comment($comment_id, (int) get_current_user_id(), $pin);
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => (string) ($res['message'] ?? 'Could not pin comment.')], (int) ($res['status'] ?? 400));
    }
    wp_send_json_success($res);
}
add_action('wp_ajax_hw_author_pin_chapter_comment', 'hw_ajax_author_pin_chapter_comment');

function hw_ajax_author_mute_story_commenter() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required.'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('author_mute_story_commenter', 30, 60);
    }
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $target_user_id = isset($_POST['user_id']) ? absint($_POST['user_id']) : (isset($_POST['muted_user_id']) ? absint($_POST['muted_user_id']) : 0);
    $mute = null;
    if (isset($_POST['mute']) && $_POST['mute'] !== '') {
        $mute = sanitize_text_field((string) wp_unslash($_POST['mute'])) === '1';
    }
    $reason = isset($_POST['reason']) ? sanitize_text_field((string) wp_unslash($_POST['reason'])) : '';
    $res = hw_chapter_discussion_author_mute_commenter($story_id, $target_user_id, (int) get_current_user_id(), $mute, $reason);
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => (string) ($res['message'] ?? 'Could not update mute.')], (int) ($res['status'] ?? 400));
    }
    wp_send_json_success($res);
}
add_action('wp_ajax_hw_author_mute_story_commenter', 'hw_ajax_author_mute_story_commenter');


