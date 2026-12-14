<?php
/**
 * Monetization scaffold: external support link only (no payments).
 * Meta: hw_support_url
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_story_support_url')) {
    function hw_story_support_url($story_id) {
        $story_id = (int) $story_id;
        if ($story_id <= 0) {
            return '';
        }
        $url = (string) get_post_meta($story_id, 'hw_support_url', true);
        $url = esc_url_raw(trim($url));
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return '';
        }
        return $url;
    }
}

if (!function_exists('hw_story_support_link_html')) {
    function hw_story_support_link_html($story_id, $class = 'hw-support-link') {
        $url = hw_story_support_url($story_id);
        if ($url === '') {
            return '';
        }
        return sprintf(
            '<a class="%s" href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
            esc_attr($class),
            esc_url($url),
            esc_html__('Support the author', 'default')
        );
    }
}

if (!function_exists('hw_author_can_edit_story_support')) {
    function hw_author_can_edit_story_support($story_id, $user_id = 0) {
        $story_id = (int) $story_id;
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        if ($story_id <= 0 || $user_id <= 0 || get_post_type($story_id) !== 'story') {
            return false;
        }
        if (user_can($user_id, 'edit_post', $story_id)) {
            return true;
        }
        return (int) get_post_field('post_author', $story_id) === $user_id;
    }
}

add_action('wp_ajax_hw_save_support_url', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('save_support_url', 20, 60);
    }
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    if (!hw_author_can_edit_story_support($story_id)) {
        wp_send_json_error(['message' => 'Forbidden'], 403);
    }
    $raw = isset($_POST['support_url']) ? sanitize_text_field(wp_unslash((string) $_POST['support_url'])) : '';
    $raw = trim($raw);
    if ($raw === '') {
        delete_post_meta($story_id, 'hw_support_url');
        wp_send_json_success(['support_url' => '']);
    }
    $url = esc_url_raw($raw);
    if ($url === '' || !preg_match('#^https?://#i', $url)) {
        wp_send_json_error(['message' => 'Enter a valid http(s) URL.'], 400);
    }
    update_post_meta($story_id, 'hw_support_url', $url);
    wp_send_json_success(['support_url' => $url]);
});

if (!function_exists('hw_author_dashboard_support_field_html')) {
    function hw_author_dashboard_support_field_html($story_id) {
        $story_id = (int) $story_id;
        $url = hw_story_support_url($story_id);
        $nonce = wp_create_nonce('hw_story_nonce');
        ob_start();
        ?>
        <div class="hw-ad-support" data-hw-ad-support data-story-id="<?php echo esc_attr((string) $story_id); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
            <div class="hw-ad-support__row">
                <label class="hw-ad-support__label" for="hw-ad-support-url"><?php echo esc_html__('Support link (Ko-fi, Patreon, etc.)', 'default'); ?></label>
                <div class="hw-ad-support__controls">
                    <input class="hw-ad-support__input" id="hw-ad-support-url" type="url" value="<?php echo esc_attr($url); ?>" placeholder="https://" autocomplete="url" />
                    <button class="hw-ad-support__btn" type="button" data-hw-ad-support-save><?php echo esc_html__('Save support link', 'default'); ?></button>
                </div>
            </div>
            <p class="hw-ad-support__hint"><?php echo esc_html__('Shown on the public story page. No payments are processed by HearthWrite.', 'default'); ?></p>
            <script>
            (function () {
              var root = document.querySelector('[data-hw-ad-support]');
              if (!root || root.getAttribute('data-bound') === '1') return;
              root.setAttribute('data-bound', '1');
              var btn = root.querySelector('[data-hw-ad-support-save]');
              var input = root.querySelector('#hw-ad-support-url');
              if (!btn || !input) return;
              var ajax = (window.hwAdChapters && window.hwAdChapters.ajaxUrl)
                || (window.ajaxurl)
                || <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;
              btn.addEventListener('click', function () {
                var fd = new FormData();
                fd.append('action', 'hw_save_support_url');
                fd.append('nonce', root.getAttribute('data-nonce') || '');
                fd.append('story_id', root.getAttribute('data-story-id') || '0');
                fd.append('support_url', input.value || '');
                fetch(ajax, { method: 'POST', credentials: 'same-origin', body: fd })
                  .then(function (r) { return r.json(); })
                  .then(function (json) {
                    btn.textContent = (json && json.success) ? 'Saved' : 'Save failed';
                    setTimeout(function () { btn.textContent = 'Save support link'; }, 1600);
                  })
                  .catch(function () { btn.textContent = 'Save failed'; });
              });
            })();
            </script>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
