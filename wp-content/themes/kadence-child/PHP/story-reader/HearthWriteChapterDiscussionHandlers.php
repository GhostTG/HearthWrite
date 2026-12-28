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

