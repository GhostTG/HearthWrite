<?php
/**
 * Explore REST endpoints (hw/v1) and promo slot helpers.
 * Loaded by HearthWriteExplore.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Controlled (non-random) promo insertion for discovery grids.
 * Mirrors frontend/src/lib/insertPromoSlots.ts.
 *
 * @param array<int,mixed> $organics
 * @param array<int,array<string,mixed>> $promos
 * @param array{every?:int,offset?:int,max?:int,section?:string} $rules
 * @return array<int,array{kind:string,item:mixed,slotIndex?:int}>
 */
function hw_explore_insert_promo_slots(array $organics, array $promos, array $rules = []) {
    $every = max(1, (int) ($rules['every'] ?? 6));
    $offset = max(0, (int) ($rules['offset'] ?? 2));
    $max = max(0, (int) ($rules['max'] ?? 3));

    if (empty($organics)) {
        return [];
    }
    if (empty($promos) || $max === 0) {
        $out = [];
        foreach ($organics as $item) {
            $out[] = ['kind' => 'organic', 'item' => $item];
        }
        return $out;
    }

    $out = [];
    $promo_cursor = 0;
    $since_last = 0;
    $organics_seen = 0;
    $promo_cap = min($max, count($promos));

    foreach ($organics as $organic) {
        $out[] = ['kind' => 'organic', 'item' => $organic];
        $organics_seen++;
        $since_last++;

        if ($promo_cursor < $promo_cap && $organics_seen >= $offset && $since_last >= $every) {
            $out[] = [
                'kind' => 'promo',
                'item' => $promos[$promo_cursor],
                'slotIndex' => $promo_cursor,
            ];
            $promo_cursor++;
            $since_last = 0;
        }
    }

    return $out;
}

/**
 * Internal + paid promo cards eligible for Explore grid cells.
 *
 * @param array{genre?:list<string>,tags?:list<string>,search?:string,maturity_bucket?:string} $context
 * @return array<int,array<string,mixed>>
 */
function hw_explore_get_grid_promos(array $context = []) {
    if (function_exists('hw_discovery_grid_promos')) {
        return (array) hw_discovery_grid_promos('explore', $context);
    }

    /**
     * Filter Explore in-grid promo cards (paid stories & external AdSense only;
     * legacy house cards like Quest Board / Weekly Prompt are retired).
     *
     * @param array<int,array<string,mixed>> $promos
     * @param array<string,mixed>            $context
     */
    return apply_filters('hw_explore_grid_promos', [], $context);
}

if (!function_exists('hw_explore_viewer_maturity_bucket')) {
    /**
     * Deterministic viewer content-filter bucket for shared Explore caches so
     * Explicit/Mature stories never leak across viewers with different content prefs.
     */
    function hw_explore_viewer_maturity_bucket(int $user_id = 0): string {
        $user_id = $user_id > 0 ? absint($user_id) : (function_exists('get_current_user_id') ? (int) get_current_user_id() : 0);
        if (function_exists('hw_account_content_filter_bucket')) {
            $bucket = sanitize_key((string) hw_account_content_filter_bucket($user_id));
            if ($bucket !== '') {
                return $bucket;
            }
        }
        $blocked = function_exists('hw_account_content_blocked_ratings')
            ? (array) hw_account_content_blocked_ratings($user_id)
            : ['explicit'];
        $clean = [];
        foreach ($blocked as $b) {
            $k = sanitize_key((string) $b);
            if ($k !== '') {
                $clean[$k] = $k;
            }
        }
        if (empty($clean)) {
            return 'all';
        }
        sort($clean);
        return 'blk_' . implode('_', $clean);
    }
}

if (!function_exists('hw_explore_promo_context_from_request')) {
    /**
     * Extract genre, tags, search, and maturity bucket context for ad targeting.
     *
     * @param WP_REST_Request $request
     * @return array{genre:list<string>,tags:list<string>,search:string,maturity_bucket:string}
     */
    function hw_explore_promo_context_from_request(WP_REST_Request $request): array {
        $parse = static function ($val): array {
            return function_exists('hw_explore_parse_csv_or_array')
                ? (array) hw_explore_parse_csv_or_array($val)
                : array_values(array_filter(array_map('sanitize_title', explode(',', (string) $val))));
        };
        $genres = $parse($request->get_param('genre'));
        $tags = array_merge($parse($request->get_param('tags')), $parse($request->get_param('tag')));
        $tag_cats = function_exists('hw_story_tag_category_defs')
            ? array_keys(hw_story_tag_category_defs())
            : ['trope', 'setting', 'protagonist', 'theme', 'tone', 'narrative_style', 'content_flag', 'mechanic'];
        foreach ($tag_cats as $cat) {
            $tags = array_merge($tags, $parse($request->get_param($cat)));
        }
        $tags = array_values(array_unique(array_filter($tags)));
        $search = trim(sanitize_text_field((string) $request->get_param('search')));
        return [
            'genre' => $genres,
            'tags' => $tags,
            'search' => $search,
            'maturity_bucket' => hw_explore_viewer_maturity_bucket(get_current_user_id()),
        ];
    }
}

/**
 * @param array<string,mixed> $promo
 * @return mixed
 */
function hw_explore_render_promo_card_html(array $promo) {
    $variant = sanitize_key((string) ($promo['variant'] ?? 'internal'));
    if ($variant === '') {
        $variant = 'internal';
    }
    $label = (string) ($promo['sponsor_label'] ?? '');
    if ($label === '') {
        $labels = [
            'external' => __('Sponsored', 'default'),
            'internal' => __('Hearthwrite', 'default'),
            'story' => __('Promoted story', 'default'),
            'arena' => __('Weekly Prompts', 'default'),
            'competition' => __('Competition', 'default'),
            'feature' => __('Featured', 'default'),
        ];
        $label = $labels[$variant] ?? $labels['internal'];
    }
    $title = (string) ($promo['title'] ?? '');
    $url = (string) ($promo['url'] ?? '#');
    $excerpt = (string) ($promo['excerpt'] ?? '');
    $cta = (string) ($promo['cta_label'] ?? '');
    $cover = (string) ($promo['cover'] ?? '');
    $is_text = $cover === '';
    $cover_style = $cover !== '' ? ' style="background-image:url(' . esc_url($cover) . ')"' : '';
    $card_class = 'hw-promo-card hw-promo-card--' . $variant . ($is_text ? ' hw-promo-card--text' : '');

    ob_start();
    ?>
    <a
      class="<?php echo esc_attr($card_class); ?>"
      href="<?php echo esc_url($url); ?>"
      data-hw-promo-id="<?php echo esc_attr((string) ($promo['id'] ?? '')); ?>"
      data-hw-promo-variant="<?php echo esc_attr($variant); ?>"
    >
      <?php if (!$is_text) : ?>
        <span class="hw-promo-card__badge"><?php echo esc_html($label); ?></span>
      <?php endif; ?>
      <span class="hw-promo-card__cover<?php echo $is_text ? ' hw-promo-card__cover--text' : ''; ?>"<?php echo $is_text ? '' : ' aria-hidden="true"'; ?><?php echo $cover_style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
        <?php if ($is_text) : ?>
          <span class="hw-promo-card__badge"><?php echo esc_html($label); ?></span>
          <span class="hw-promo-card__body hw-promo-card__body--stage">
            <span class="hw-promo-card__title"><?php echo esc_html($title); ?></span>
            <?php if ($excerpt !== '') : ?>
              <span class="hw-promo-card__excerpt"><?php echo esc_html($excerpt); ?></span>
            <?php endif; ?>
            <?php if ($cta !== '') : ?>
              <span class="hw-promo-card__cta"><?php echo esc_html($cta); ?></span>
            <?php endif; ?>
          </span>
        <?php endif; ?>
      </span>
      <?php if (!$is_text) : ?>
        <span class="hw-promo-card__body">
          <span class="hw-promo-card__title"><?php echo esc_html($title); ?></span>
          <?php if ($excerpt !== '') : ?>
            <span class="hw-promo-card__excerpt"><?php echo esc_html($excerpt); ?></span>
          <?php endif; ?>
          <?php if ($cta !== '') : ?>
            <span class="hw-promo-card__cta"><?php echo esc_html($cta); ?></span>
          <?php endif; ?>
        </span>
      <?php endif; ?>
    </a>
    <?php
    return (string) ob_get_clean();
}

if (!function_exists('hw_explore_skip_story')) {
    function hw_explore_skip_story(int $story_id, ?array $card_data = null): bool {
        $story_id = absint($story_id);
        if ($story_id <= 0) return true;
        if (!function_exists('hw_home_o3_skip_story') && function_exists('hw_home_require_o3_module')) hw_home_require_o3_module();
        if (!function_exists('hw_home_o3_skip_story')) {
            $t = is_array($card_data) && isset($card_data['title'])
                ? (string) $card_data['title']
                : (string) get_the_title($story_id);
            return $t !== '' && (bool) preg_match('/\[LOCAL TEST\]|\bdelete me\b|\bProbe\b|Vivaria/i', $t);
        }
        $card = $card_data !== null
            ? $card_data
            : (function_exists('hw_home_get_story_card_data') ? hw_home_get_story_card_data($story_id) : null);
        return hw_home_o3_skip_story(is_array($card) ? $card : ['id' => $story_id, 'title' => (string) get_the_title($story_id)]);
    }
}

if (!function_exists('hw_explore_shared_rest_cache_key')) {
    /**
     * Build a bounded, deterministic transient key for cacheable Explore REST catalog queries
     * shared across BOTH guests and logged-in users (per-user reader_status is overlaid after hit).
     * Returns '' when the request should not be served from shared catalog cache.
     *
     * @param WP_REST_Request $request
     * @return string
     */
    function hw_explore_shared_rest_cache_key(WP_REST_Request $request): string {
        if (function_exists('hw_explore_diag_enabled') && hw_explore_diag_enabled()) {
            return '';
        }
        if (function_exists('is_preview') && is_preview()) {
            return '';
        }
        $params = $request->get_query_params();
        if (!is_array($params)) {
            $params = [];
        }
        unset($params['_wpnonce'], $params['rest_route']);
        if (!empty($params['nocache']) || !empty($params['count_only'])) {
            return '';
        }
        // Free-text search and per-user hide_library filter bypass shared catalog cache.
        if (isset($params['search']) && trim((string) $params['search']) !== '') {
            return '';
        }
        if (isset($params['hide_library']) && trim((string) $params['hide_library']) !== '' && (string) $params['hide_library'] !== '0') {
            return '';
        }

        $page = isset($params['page']) && $params['page'] !== '' ? max(1, (int) $params['page']) : 1;
        if ($page > 10) {
            return '';
        }
        $per_page = isset($params['per_page']) && $params['per_page'] !== '' ? max(1, min(96, (int) $params['per_page'])) : 24;

        $allowed_scalar = [
            'page' => true,
            'per_page' => true,
            'sort_by' => true,
            'sort_dir' => true,
            'lane' => true,
            'genre_match_mode' => true,
            'tag_match_mode' => true,
            'short_story' => true,
            'rating_min' => true,
            'length_words_min' => true,
            'length_words_max' => true,
            'updates_per_week_min' => true,
            'updates_per_week_max' => true,
            'updated_within' => true,
            'ai_disclosure' => true,
        ];
        $allowed_csv = [
            'genre' => true,
            'exclude_genre' => true,
            'status' => true,
            'story_category' => true,
            'length' => true,
            'content_rating' => true,
            'language' => true,
            'tag' => true,
            'tags' => true,
        ];
        $tag_cats = function_exists('hw_story_tag_category_defs')
            ? array_keys(hw_story_tag_category_defs())
            : ['trope', 'setting', 'protagonist', 'theme', 'tone', 'narrative_style', 'content_flag', 'mechanic'];
        foreach ($tag_cats as $cat) {
            $allowed_csv[$cat] = true;
            $allowed_csv['exclude_' . $cat] = true;
        }

        $normalized = [
            'page' => $page,
            'per_page' => $per_page,
            'sort_by' => sanitize_key((string) ($params['sort_by'] ?? 'recently_updated')) ?: 'recently_updated',
            'sort_dir' => sanitize_key((string) ($params['sort_dir'] ?? '')),
            'lane' => sanitize_key((string) ($params['lane'] ?? '')),
            'genre_match_mode' => sanitize_key((string) ($params['genre_match_mode'] ?? 'any')) ?: 'any',
            'tag_match_mode' => sanitize_key((string) ($params['tag_match_mode'] ?? 'any')) ?: 'any',
        ];

        $active_filters = 0;
        foreach ($params as $key => $val) {
            if ($val === '' || $val === null) {
                continue;
            }
            if (isset($normalized[$key])) {
                continue;
            }
            if (isset($allowed_csv[$key])) {
                $tokens = function_exists('hw_explore_parse_csv_or_array')
                    ? hw_explore_parse_csv_or_array($val)
                    : array_values(array_filter(array_map('sanitize_title', explode(',', (string) $val))));
                if (!empty($tokens)) {
                    sort($tokens);
                    $normalized[$key] = implode(',', $tokens);
                    $active_filters++;
                }
                continue;
            }
            if (isset($allowed_scalar[$key])) {
                $normalized[$key] = sanitize_text_field((string) $val);
                $active_filters++;
                continue;
            }
            // Unknown query parameter — bypass shared cache.
            return '';
        }

        // Guard wp_options transient cardinality against arbitrary combinatorial scraping.
        if ($active_filters > 6) {
            return '';
        }

        $maturity_bucket = hw_explore_viewer_maturity_bucket(get_current_user_id());
        $normalized['maturity_bucket'] = $maturity_bucket;
        ksort($normalized);
        $ver = function_exists('hw_discovery_guest_cache_version')
            ? hw_discovery_guest_cache_version()
            : max(1, (int) get_option('hw_discovery_guest_cache_ver', 1));
        $react_flag = (function_exists('hw_explore_react_enabled') && hw_explore_react_enabled()) ? '1' : '0';
        $hash = substr(md5((string) wp_json_encode($normalized)), 0, 16);
        return 'hw_guest_exp_v' . $ver . '_m' . $maturity_bucket . '_r' . $react_flag . '_' . $hash;
    }
}

if (!function_exists('hw_explore_guest_rest_cache_key')) {
    /**
     * Backwards-compatible wrapper returning the shared cache key only for anonymous requests.
     *
     * @param WP_REST_Request $request
     * @return string
     */
    function hw_explore_guest_rest_cache_key(WP_REST_Request $request): string {
        if (get_current_user_id() !== 0 || is_user_logged_in() || !empty($_COOKIE['hw_guest_key'])) {
            return '';
        }
        return hw_explore_shared_rest_cache_key($request);
    }
}

if (!function_exists('hw_explore_overlay_reader_statuses')) {
    /**
     * Overlay per-reader statuses onto a public Explore payload in 1 batched SQL query.
     *
     * @param array<string,mixed> $payload
     * @param string              $reader_key
     * @return array<string,mixed>
     */
    function hw_explore_overlay_reader_statuses(array $payload, string $reader_key): array {
        if ($reader_key === '' || empty($payload['items']) || !is_array($payload['items'])) {
            return $payload;
        }
        if (!function_exists('hw_db_get_reader_statuses_for_stories')) {
            return $payload;
        }
        $story_ids = [];
        foreach ($payload['items'] as $it) {
            $sid = absint($it['id'] ?? 0);
            if ($sid > 0) {
                $story_ids[] = $sid;
            }
        }
        if ($story_ids === []) {
            return $payload;
        }
        $status_map = hw_db_get_reader_statuses_for_stories($story_ids, $reader_key, 'reader_status');
        foreach ($payload['items'] as $idx => $it) {
            $sid = absint($it['id'] ?? 0);
            $st = sanitize_key((string) ($status_map[$sid] ?? 'none'));
            if ($st === '') {
                $st = 'none';
            }
            $payload['items'][$idx]['reader_status'] = $st;
            $payload['items'][$idx]['is_want_to_read'] = $st === 'want_to_read' ? 1 : 0;
        }
        return $payload;
    }
}

if (!function_exists('hw_explore_is_cacheable_guest_rest_request')) {
    /**
     * Guard for short-TTL unauthenticated guest caching of hw/v1/explore/stories.
     *
     * @param WP_REST_Request $request
     * @return bool
     */
    function hw_explore_is_cacheable_guest_rest_request(WP_REST_Request $request) {
        return hw_explore_guest_rest_cache_key($request) !== '';
    }
}

/**
 * @return mixed
 */
function hw_explore_rest_get_stories(WP_REST_Request $request) {
    if ((int) $request->get_param('count_only') === 1 && function_exists('hw_explore_rest_count_only_response')) {
        return hw_explore_rest_count_only_response($request);
    }
    $is_anonymous = (get_current_user_id() === 0 && !is_user_logged_in() && empty($_COOKIE['hw_guest_key']));
    $shared_cache_key = hw_explore_shared_rest_cache_key($request);
    $reader_key = (!$is_anonymous && function_exists('hw_current_user_or_guest_key'))
        ? sanitize_text_field((string) hw_current_user_or_guest_key())
        : '';
    $react = function_exists('hw_explore_react_enabled') && hw_explore_react_enabled();
    $promo_context = hw_explore_promo_context_from_request($request);
    $attach_promos = static function (array $payload) use ($react, $promo_context): array {
        $promos = array_map(static function ($promo) use ($react) {
            if (!is_array($promo)) {
                return $promo;
            }
            if (!$react) {
                $promo['card_html'] = hw_explore_render_promo_card_html($promo);
            }
            return $promo;
        }, hw_explore_get_grid_promos($promo_context));
        $payload['promos'] = $promos;
        return $payload;
    };

    if ($shared_cache_key !== '') {
        $cached = get_transient($shared_cache_key);
        if (is_array($cached) && empty($cached['diagnostics'])) {
            $payload = $reader_key !== ''
                ? hw_explore_overlay_reader_statuses($cached, $reader_key)
                : $cached;
            $payload = $attach_promos($payload);
            $rest_response = rest_ensure_response($payload);
            $rest_response->header('X-HW-Cache', $is_anonymous ? 'HIT' : 'HIT-SHARED');
            $cc = function_exists('hw_discovery_rest_cache_control')
                ? hw_discovery_rest_cache_control($is_anonymous, $payload)
                : (($is_anonymous && empty($payload['promos'])) ? 'public, max-age=60, stale-while-revalidate=300' : 'private, no-store');
            $rest_response->header('Cache-Control', $cc);
            return $rest_response;
        }
    }
    $args = hw_explore_build_story_query_args($request);
    if (is_wp_error($args)) {
        return $args;
    }
    $q = new WP_Query($args);
    $items = [];
    $sort_by = sanitize_key((string) $request->get_param('sort_by'));
    if ($sort_by === '') {
        $sort_by = 'recently_updated';
    }
    $rank = max(0, ((max(1, (int) $request->get_param('page')) - 1) * max(1, (int) ($args['posts_per_page'] ?? 24))));
    $story_ids = [];
    foreach ((array) $q->posts as $post_obj) {
        if ($post_obj instanceof WP_Post) {
            $story_ids[] = (int) $post_obj->ID;
        }
    }
    $story_post_type = hw_explore_get_story_post_type();
    if (!empty($story_ids)) {
        if (function_exists('hw_discovery_prime_story_caches')) {
            hw_discovery_prime_story_caches($story_ids, $story_post_type);
        } else {
            if (function_exists('_prime_post_caches')) {
                _prime_post_caches($story_ids, true, true);
            }
            if (function_exists('update_meta_cache')) {
                update_meta_cache('post', $story_ids);
            }
            if (function_exists('update_object_term_cache')) {
                update_object_term_cache($story_ids, $story_post_type);
            }
            $thumb_ids = [];
            foreach ($story_ids as $sid_prime) {
                $tid = absint(get_post_meta($sid_prime, '_thumbnail_id', true));
                if ($tid > 0) {
                    $thumb_ids[$tid] = $tid;
                }
            }
            if (!empty($thumb_ids)) {
                $thumb_list = array_values($thumb_ids);
                if (function_exists('_prime_post_caches')) {
                    _prime_post_caches($thumb_list, false, true);
                }
                if (function_exists('update_meta_cache')) {
                    update_meta_cache('post', $thumb_list);
                }
            }
        }
    }
    $atlas_map = (!empty($story_ids) && function_exists('hw_stories_with_reader_atlas'))
        ? (array) hw_stories_with_reader_atlas($story_ids)
        : [];
    foreach ((array) $q->posts as $post_obj) {
        if (!$post_obj instanceof WP_Post) continue;
        $sid = (int) $post_obj->ID;
        $card_data = function_exists('hw_home_get_story_card_data') ? hw_home_get_story_card_data($sid) : null;
        if (function_exists('hw_explore_skip_story') && hw_explore_skip_story($sid, is_array($card_data) ? $card_data : null)) {
            continue;
        }
        if (is_array($card_data) && !empty($atlas_map[$sid])) {
            $card_data['has_atlas'] = true;
        }
        $rank++;
        $reader_status = 'none';
        $card_html = '';
        $chapter_count = hw_explore_count_published_chapters($sid);
        if (is_array($card_data) && !empty($card_data['id'])) {
            $card_data['views'] = max(0, (int) get_post_meta($sid, 'total_views', true));
            $card_data['chapter_count'] = $chapter_count;
            if (!$react && function_exists('hw_home_render_card')) {
                ob_start();
                hw_home_render_card($card_data, true, 'explore');
                $card_html = (string) ob_get_clean();
            }
        }
        if (!$react && $card_html === '') {
            $title = get_the_title($sid);
            $url = get_permalink($sid);
            $author = get_the_author_meta('display_name', (int) get_post_field('post_author', $sid));
            $excerpt = function_exists('hw_story_card_excerpt')
                ? hw_story_card_excerpt($sid, 26)
                : wp_trim_words(wp_strip_all_tags((string) get_the_excerpt($sid)), 26, '…');
            $card_html = '<article class="hw-home-card hw-home-card--rail">'
                . '<div class="hw-home-card-body">'
                . '<h3><a href="' . esc_url($url) . '">' . esc_html((string) $title) . '</a></h3>'
                . '<div class="hw-home-card-meta"><span class="hw-home-card-author">' . esc_html((string) $author) . '</span></div>'
                . '<p class="hw-home-card-blurb">' . esc_html((string) $excerpt) . '</p>'
                . '</div>'
                . '</article>';
        }
        $card_dto = function_exists('hw_explore_card_dto_from_data')
            ? hw_explore_card_dto_from_data(is_array($card_data) ? $card_data : null, $sid)
            : null;
        $ai_disclosure = function_exists('hw_story_get_ai_disclosure')
            ? hw_story_get_ai_disclosure($sid)
            : (sanitize_key((string) get_post_meta($sid, 'hw_story_ai_disclosure', true)) ?: 'human_written');
        $human_verified = function_exists('hw_story_is_human_verified')
            ? hw_story_is_human_verified($sid)
            : ($ai_disclosure === 'human_written' && (string) get_post_meta($sid, 'hw_story_human_verified', true) === '1');
        if ($card_dto === null) {
            $card_dto = [
                'id' => $sid,
                'title' => (string) get_the_title($sid),
                'url' => (string) get_permalink($sid),
                'cover' => '',
                'author' => (string) get_the_author_meta('display_name', (int) get_post_field('post_author', $sid)),
                'genre' => '',
                'rating' => (float) get_post_meta($sid, 'rating_weighted', true),
                'readers' => (int) get_post_meta($sid, 'hw_story_unique_reader_count', true),
                'views' => (int) get_post_meta($sid, 'total_views', true),
                'excerpt' => function_exists('hw_story_card_excerpt')
                    ? hw_story_card_excerpt($sid, 24)
                    : wp_trim_words(wp_strip_all_tags((string) get_the_excerpt($sid)), 24),
                'tags' => [],
                'has_atlas' => !empty($atlas_map[$sid]),
                'ai_disclosure' => $ai_disclosure,
                'human_verified' => $human_verified,
            ];
        } else {
            if (!empty($atlas_map[$sid])) {
                $card_dto['has_atlas'] = true;
            }
            $card_dto['ai_disclosure'] = $ai_disclosure;
            $card_dto['human_verified'] = $human_verified;
        }
        $item = [
            'id' => $sid,
            'title' => (string) get_the_title($sid),
            'url' => (string) get_permalink($sid),
            'rating_weighted' => (float) get_post_meta($sid, 'rating_weighted', true),
            'readers' => (int) get_post_meta($sid, 'hw_story_unique_reader_count', true),
            'views' => (int) get_post_meta($sid, 'total_views', true),
            'chapter_count' => $chapter_count,
            'follow_count' => (int) get_post_meta($sid, 'follow_count', true),
            'fandom_score' => (float) get_post_meta($sid, 'hw_fandom_score', true),
            'updates_per_week' => (float) get_post_meta($sid, 'hw_updates_per_week', true),
            'is_short_story' => (int) get_post_meta($sid, 'hw_story_is_short_story', true) ? 1 : 0,
            'ai_disclosure' => $ai_disclosure,
            'human_verified' => $human_verified,
            'reader_status' => $reader_status,
            'is_want_to_read' => $reader_status === 'want_to_read' ? 1 : 0,
            'sort_context' => $sort_by,
            'rank' => $rank,
            'card' => $card_dto,
        ];
        if (!$react) {
            $item['card_html'] = $card_html;
        }
        $items[] = $item;
    }
    $response = [
        'items' => $items,
        'promos' => [],
        'promo_rules' => [
            'every' => 6,
            'offset' => 2,
            'max' => 2,
            'section' => 'explore',
        ],
        'pagination' => [
            'page' => max(1, (int) $request->get_param('page')),
            'per_page' => max(1, (int) ($args['posts_per_page'] ?? 18)),
            'total' => (int) $q->found_posts,
            'total_pages' => (int) $q->max_num_pages,
        ],
        'sort_options' => array_keys(hw_explore_sort_map()),
        'simple_sort_options' => hw_explore_simple_sort_options(),
        'catalog_sort_options' => hw_explore_catalog_sort_options(),
        'sort_labels' => hw_explore_sort_labels(),
        'suggested_lanes' => hw_explore_suggested_lanes(),
        'flags' => [
            'react_enabled' => $react,
        ],
    ];
    if (hw_explore_diag_enabled() && current_user_can('manage_options')) {
        $response['diagnostics'] = [
            'story_post_type' => $story_post_type,
            'genre_source' => hw_explore_get_genre_source(),
            'tag_source' => hw_explore_get_tag_source(),
            'tag_category_report' => get_option('hw_story_tag_category_report', []),
        ];
    }
    if ((int) $q->found_posts <= 0) {
        $search_q = sanitize_text_field((string) $request->get_param('search'));
        if ($search_q !== '') {
            $response['empty_message'] = sprintf(
                /* translators: %s: search query */
                __('No stories match “%s”. Try fewer filters or a shorter search.', 'default'),
                $search_q
            );
        } else {
            $response['empty_message'] = __('No stories match your filters. Try removing a tag or widening length.', 'default');
        }
        if (hw_explore_diag_enabled()) {
            $response['empty_message'] = sprintf(__('No published stories found for post type: %s', 'default'), $story_post_type);
        }
    }
    if ($shared_cache_key !== '' && empty($response['diagnostics'])) {
        set_transient($shared_cache_key, $response, 90);
    }
    if ($reader_key !== '') {
        $response = hw_explore_overlay_reader_statuses($response, $reader_key);
    }
    $response = $attach_promos($response);
    $rest_response = rest_ensure_response($response);
    if ($shared_cache_key !== '' && empty($response['diagnostics'])) {
        $rest_response->header('X-HW-Cache', 'MISS');
        $cc = function_exists('hw_discovery_rest_cache_control')
            ? hw_discovery_rest_cache_control($is_anonymous, $response)
            : (($is_anonymous && empty($response['promos'])) ? 'public, max-age=60, stale-while-revalidate=300' : 'private, no-store');
        $rest_response->header('Cache-Control', $cc);
    } else {
        $rest_response->header('Cache-Control', 'private, no-store');
    }
    return $rest_response;
}

/**
 * @return mixed
 */
function hw_explore_rest_get_filter_schema(WP_REST_Request $request) {
    $cache_key = 'hw_explore_filter_schema_v2';
    $cached = get_transient($cache_key);
    $diag_on = hw_explore_diag_enabled();
    if (!$diag_on && is_array($cached) && empty($cached['diagnostics'])) {
        $response = rest_ensure_response($cached);
        $response->header('X-HW-Cache', 'HIT');
        $response->header('Cache-Control', 'public, max-age=300, stale-while-revalidate=600');
        return $response;
    }

    $tags = hw_explore_get_tags();
    $genres = hw_explore_get_genres();
    $statuses = [];
    if (taxonomy_exists('story_status')) {
        $terms = get_terms(['taxonomy' => 'story_status', 'hide_empty' => false]);
        if (!is_wp_error($terms)) {
            $seen_status_names = [];
            foreach ((array) $terms as $term) {
                if (!$term instanceof WP_Term) continue;
                $slug = strtolower(trim((string) $term->slug));
                $name_key = strtolower(trim((string) $term->name));
                if ($slug === 'draft' || $name_key === 'draft') continue;
                if (isset($seen_status_names[$name_key])) continue;
                $seen_status_names[$name_key] = true;
                $statuses[] = ['slug' => (string) $term->slug, 'name' => (string) $term->name];
            }
        }
    }
    $story_categories = [];
    if (taxonomy_exists('story_category')) {
        $terms = get_terms(['taxonomy' => 'story_category', 'hide_empty' => false]);
        if (!is_wp_error($terms)) {
            foreach ((array) $terms as $term) {
                if (!$term instanceof WP_Term) continue;
                $story_categories[] = ['slug' => (string) $term->slug, 'name' => (string) $term->name];
            }
        }
    }
    $payload = [
        'core_filters' => ['genre', 'story_category', 'short_story', 'status', 'length_words_min', 'length_words_max', 'rating_min', 'sort_by'],
        'discovery_filters' => ['tone', 'updates_per_week_min', 'updates_per_week_max', 'ai_disclosure'],
        'ai_disclosure_options' => [
            ['slug' => 'all', 'name' => __('All', 'default')],
            ['slug' => 'human_only', 'name' => __('Hide AI-assisted/generated', 'default')],
            ['slug' => 'human_verified', 'name' => __('Human Verified', 'default')],
        ],
        'advanced_filters' => ['trope', 'setting', 'protagonist', 'theme', 'tone', 'narrative_style', 'content_flag', 'mechanic'],
        'excluded_filters' => [],
        'sort_options' => array_keys(hw_explore_sort_map()),
        'simple_sort_options' => hw_explore_simple_sort_options(),
        'catalog_sort_options' => hw_explore_catalog_sort_options(),
        'sort_labels' => hw_explore_sort_labels(),
        'suggested_lanes' => hw_explore_suggested_lanes(),
        'genre_terms' => $genres,
        'status_terms' => $statuses,
        'story_category_terms' => $story_categories,
        'tag_categories' => $tags,
        'tag_category_labels' => function_exists('hw_story_tag_category_defs') ? hw_story_tag_category_defs() : [],
        'diagnostics' => hw_explore_diag_enabled() ? [
            'story_post_type' => hw_explore_get_story_post_type(),
            'genre_source' => hw_explore_get_genre_source(),
            'tag_source' => hw_explore_get_tag_source(),
        ] : null,
    ];

    // Guest-shared schema; 5 minutes is enough to absorb island remounts without
    // serving stale taxonomies for long after an editor changes terms.
    if (empty($payload['diagnostics'])) {
        set_transient($cache_key, $payload, 5 * MINUTE_IN_SECONDS);
    }

    $response = rest_ensure_response($payload);
    $response->header('X-HW-Cache', 'MISS');
    if (empty($payload['diagnostics'])) {
        $response->header('Cache-Control', 'public, max-age=300, stale-while-revalidate=600');
    } else {
        $response->header('Cache-Control', 'private, no-store');
    }
    return $response;
}
