<?php
/**
 * Phase C — Kindle Unlimited (KU) "Stubbed Volume" Lifecycle.
 *
 * Allows authors who publish Volume 1 on Amazon KDP / Kindle Unlimited while
 * continuing Volume 2+ on HearthWrite to mark a volume as `stubbed`:
 * - Keeps the first N sample chapters (default 3) readable on HearthWrite
 * - Replaces stubbed chapter bodies with a calm clay Store Banner + direct
 *   jump link to the first live chapter of the next volume (zero 404s)
 * - Exposes `hw_volume_stub_info($volume_id)` & `hw_chapter_stub_info($chapter_id)`
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_volume_stub_info')) {
    /**
     * @return array{stubbed:bool,sample_chapters:int,store_url:string,store_label:string}
     */
    function hw_volume_stub_info(int $volume_id): array {
        if ($volume_id <= 0) {
            return ['stubbed' => false, 'sample_chapters' => 3, 'store_url' => '', 'store_label' => ''];
        }
        $stubbed = (bool) get_post_meta($volume_id, 'hw_volume_stubbed', true);
        $raw_sample = get_post_meta($volume_id, 'hw_volume_sample_chapters', true);
        $sample = ($raw_sample === '' || $raw_sample === false || $raw_sample === null)
            ? 3
            : max(0, min(20, (int) $raw_sample));
        $url = esc_url_raw((string) get_post_meta($volume_id, 'hw_volume_store_url', true));
        $label = trim(sanitize_text_field((string) get_post_meta($volume_id, 'hw_volume_store_label', true)));
        if ($label === '') {
            $label = __('Available on Kindle Unlimited', 'default');
        }
        return [
            'stubbed' => $stubbed,
            'sample_chapters' => $sample,
            'store_url' => $url,
            'store_label' => $label,
        ];
    }
}

if (!function_exists('hw_chapter_stub_info')) {
    /**
     * Determine whether a chapter is stubbed (belongs to a stubbed volume past
     * its sample-chapter cutoff) and resolve the next live chapter after the volume.
     *
     * @return array{is_stubbed:bool,volume_id:int,volume_title:string,store_url:string,store_label:string,next_live_url:string,next_live_title:string}
     */
    function hw_chapter_stub_info(int $chapter_id): array {
        $none = [
            'is_stubbed' => false,
            'volume_id' => 0,
            'volume_title' => '',
            'store_url' => '',
            'store_label' => '',
            'next_live_url' => '',
            'next_live_title' => '',
        ];
        if ($chapter_id <= 0 || !function_exists('hw_story_chapter_volume_id')) {
            return $none;
        }
        $volume_id = (int) hw_story_chapter_volume_id($chapter_id);
        if ($volume_id <= 0) {
            return $none;
        }
        $vinfo = hw_volume_stub_info($volume_id);
        if (!$vinfo['stubbed']) {
            return $none;
        }
        $story_id = function_exists('hw_chapter_get_story_id')
            ? (int) hw_chapter_get_story_id($chapter_id)
            : (int) get_post_meta($chapter_id, 'story', true);
        if ($story_id <= 0) {
            return $none;
        }
        // Author/editors still read the full chapter.
        $uid = get_current_user_id();
        if ($uid > 0 && ((int) get_post_field('post_author', $story_id) === $uid || user_can($uid, 'edit_post', $story_id))) {
            return $none;
        }

        $chapter_ids = get_post_meta($story_id, 'hw_story_chapter_ids', true);
        if (!is_array($chapter_ids) || empty($chapter_ids)) {
            return $none;
        }

        $pos_in_vol = 0;
        $found_vol_chapter = false;
        $next_live_id = 0;
        foreach ($chapter_ids as $cid) {
            $cid = absint($cid);
            if ($cid <= 0 || get_post_status($cid) !== 'publish') {
                continue;
            }
            $cvol = (int) hw_story_chapter_volume_id($cid);
            if ($cvol === $volume_id) {
                $pos_in_vol++;
                if ($cid === $chapter_id) {
                    $found_vol_chapter = true;
                    if ($pos_in_vol <= $vinfo['sample_chapters']) {
                        return $none; // Within free sample chapters!
                    }
                }
            } elseif ($found_vol_chapter) {
                $other_info = $cvol > 0 ? hw_volume_stub_info($cvol) : ['stubbed' => false];
                if (empty($other_info['stubbed'])) {
                    $next_live_id = $cid;
                    break;
                }
            }
        }

        if (!$found_vol_chapter) {
            return $none;
        }

        $vnum = (int) get_post_meta($volume_id, 'volume_number', true);
        $vtitle = function_exists('hw_story_volume_public_name')
            ? (string) hw_story_volume_public_name(get_the_title($volume_id), $vnum > 0 ? $vnum : 1)
            : (string) get_the_title($volume_id);

        return [
            'is_stubbed' => true,
            'volume_id' => $volume_id,
            'volume_title' => $vtitle,
            'store_url' => $vinfo['store_url'],
            'store_label' => $vinfo['store_label'],
            'next_live_url' => $next_live_id > 0 ? (string) get_permalink($next_live_id) : '',
            'next_live_title' => $next_live_id > 0 ? (string) get_the_title($next_live_id) : '',
        ];
    }
}

if (!function_exists('hw_stubbed_volume_banner_html')) {
    /**
     * Render the KU/retail published volume store banner.
     *
     * @param array<string,mixed> $stub
     */
    function hw_stubbed_volume_banner_html(array $stub): string {
        ob_start();
        ?>
        <section class="hw-stub-banner lib-slab" aria-label="<?php esc_attr_e('Published volume notice', 'default'); ?>">
            <div class="md-well">
                <h2 class="hw-stub-banner__title"><?php echo esc_html(sprintf(__('%s has been published', 'default'), (string) ($stub['volume_title'] ?? ''))); ?></h2>
                <p class="hw-stub-banner__copy"><?php esc_html_e('The opening sample chapters remain free on HearthWrite. The full volume is available in the published edition, and newer volumes continue serializing below.', 'default'); ?></p>
                <div class="hw-stub-banner__actions">
                    <?php if (!empty($stub['store_url'])) : ?>
                        <a class="cbtn pri" href="<?php echo esc_url((string) $stub['store_url']); ?>" target="_blank" rel="noopener noreferrer">
                            <?php echo esc_html((string) ($stub['store_label'] ?? __('Read published edition', 'default'))); ?>
                        </a>
                    <?php endif; ?>
                    <?php if (!empty($stub['next_live_url'])) : ?>
                        <a class="cbtn" href="<?php echo esc_url((string) $stub['next_live_url']); ?>">
                            <?php echo esc_html(sprintf(__('Continue with %s →', 'default'), (string) ($stub['next_live_title'] ?? ''))); ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

add_filter('the_content', static function ($content) {
    if (!is_singular('chapter') || !in_the_loop() || !is_main_query()) {
        return $content;
    }
    $stub = hw_chapter_stub_info((int) get_the_ID());
    if (empty($stub['is_stubbed'])) {
        return $content;
    }
    return hw_stubbed_volume_banner_html($stub);
}, 6);

add_filter('hw_chapter_reader_payload', static function ($payload, $chapter_id) {
    if (!is_array($payload)) {
        $payload = [];
    }
    $stub = hw_chapter_stub_info((int) $chapter_id);
    if (empty($stub['is_stubbed'])) {
        return $payload;
    }
    $payload['chapter_html'] = hw_stubbed_volume_banner_html($stub);
    $payload['word_count'] = 0;
    $payload['stubbed'] = true;
    $payload['stub_info'] = $stub;
    return $payload;
}, 20, 2);

add_action('wp_ajax_hw_story_volume_set_stub', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $volume_id = isset($_POST['volume_id']) ? absint($_POST['volume_id']) : 0;
    if ($uid <= 0 || $story_id <= 0 || $volume_id <= 0) {
        wp_send_json_error(['message' => __('Invalid volume.', 'default')], 400);
    }
    if (!function_exists('hw_story_structure_user_can_edit') || !hw_story_structure_user_can_edit($story_id)) {
        wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
    }
    if (!function_exists('hw_story_volume_belongs_to_story') || !hw_story_volume_belongs_to_story($volume_id, $story_id)) {
        wp_send_json_error(['message' => __('Volume does not belong to this story.', 'default')], 404);
    }
    $stubbed = !empty($_POST['stubbed']) ? '1' : '0';
    $sample = isset($_POST['sample_chapters']) ? max(0, min(20, absint($_POST['sample_chapters']))) : 3;
    $url = isset($_POST['store_url']) ? esc_url_raw(wp_unslash((string) $_POST['store_url'])) : '';
    if ($url !== '' && !preg_match('#^https?://#i', $url)) {
        wp_send_json_error(['message' => __('Store URL must start with https://', 'default')], 400);
    }
    $label = isset($_POST['store_label']) ? sanitize_text_field(wp_unslash((string) $_POST['store_label'])) : '';
    update_post_meta($volume_id, 'hw_volume_stubbed', $stubbed);
    update_post_meta($volume_id, 'hw_volume_sample_chapters', $sample);
    update_post_meta($volume_id, 'hw_volume_store_url', $url);
    update_post_meta($volume_id, 'hw_volume_store_label', $label);
    if (function_exists('hw_story_structure_bust_cache')) {
        hw_story_structure_bust_cache($story_id);
    }
    wp_send_json_success(hw_volume_stub_info($volume_id));
});
