<?php
/**
 * Communities Explore hub — Discord-style genre filter rail + community cards.
 * LEGACY FALLBACK: when `hw_communities_react_enabled()` is true, `[hearthwrite_communities]`
 * mounts the React island instead (see HearthWriteSocialReact.php / docs/social-system.md).
 * Shortcode hub view only; space deep-links stay in HearthWriteCommunityRender.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_communities_hub_activity_counts')) {
    /**
     * @return array{genre: array<int,array{topics:int,last:string}>, story: array<int,array{topics:int,last:string}>}
     */
    function hw_communities_hub_activity_counts() {
        global $wpdb;
        $out = ['genre' => [], 'story' => []];
        if (!function_exists('hw_community_table')) {
            return $out;
        }
        $t = hw_community_table('hw_community_topics');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return $out;
        }
        $rows = $wpdb->get_results(
            "SELECT scope_type, scope_id, COUNT(*) AS topics, MAX(last_activity_at) AS last_at
             FROM {$t}
             WHERE status='visible' AND scope_type IN ('genre','story')
             GROUP BY scope_type, scope_id",
            ARRAY_A
        ) ?: [];
        foreach ($rows as $row) {
            $type = (string) ($row['scope_type'] ?? '');
            $id = (int) ($row['scope_id'] ?? 0);
            if ($id <= 0 || !isset($out[$type])) {
                continue;
            }
            $out[$type][$id] = [
                'topics' => (int) ($row['topics'] ?? 0),
                'last' => (string) ($row['last_at'] ?? ''),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_communities_hub_scope_stats_batch')) {
    /**
     * Batch reputation totals + member counts for scopes.
     *
     * @param list<array{type:string,id:int}> $scopes
     * @return array{rep: array<string,int>, members: array<string,int>}
     */
    function hw_communities_hub_scope_stats_batch(array $scopes) {
        $rep = [];
        $members = [];
        $scopes = array_values(array_filter($scopes, static function ($s) {
            return !empty($s['type']) && !empty($s['id']);
        }));
        if (!$scopes || !function_exists('hw_community_table')) {
            return ['rep' => $rep, 'members' => $members];
        }
        global $wpdb;
        $by_type = ['genre' => [], 'story' => []];
        foreach ($scopes as $s) {
            $type = sanitize_key((string) $s['type']);
            $id = (int) $s['id'];
            if ($id <= 0 || !isset($by_type[$type])) {
                continue;
            }
            $by_type[$type][$id] = true;
            $key = $type . ':' . $id;
            $rep[$key] = 0;
            $members[$key] = 0;
        }

        $rep_t = hw_community_table('hw_community_reputation');
        $mem_t = hw_community_table('hw_community_members');
        $has_rep = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $rep_t)) === $rep_t;
        $has_mem = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $mem_t)) === $mem_t;

        foreach ($by_type as $type => $ids_map) {
            $ids = array_map('intval', array_keys($ids_map));
            if (!$ids) {
                continue;
            }
            $in = implode(',', $ids);
            if ($has_rep) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ids are ints
                $rows = $wpdb->get_results(
                    "SELECT scope_id, COALESCE(SUM(score),0) AS total
                     FROM {$rep_t}
                     WHERE scope_type='{$type}' AND scope_id IN ({$in})
                     GROUP BY scope_id",
                    ARRAY_A
                ) ?: [];
                foreach ($rows as $row) {
                    $rep[$type . ':' . (int) $row['scope_id']] = (int) $row['total'];
                }
            }
            if ($has_mem) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ids are ints
                $rows = $wpdb->get_results(
                    "SELECT scope_id, COUNT(*) AS c
                     FROM {$mem_t}
                     WHERE scope_type='{$type}' AND scope_id IN ({$in})
                     GROUP BY scope_id",
                    ARRAY_A
                ) ?: [];
                foreach ($rows as $row) {
                    $members[$type . ':' . (int) $row['scope_id']] = (int) $row['c'];
                }
            }
        }
        return ['rep' => $rep, 'members' => $members];
    }
}

if (!function_exists('hw_communities_user_joined_spaces')) {
    /**
     * Joined community spaces for the current user (recent activity first).
     *
     * @return list<array{scope_type:string,scope_id:int,label:string,url:string,joined_at:string,last_activity:string,cover:string}>
     */
    function hw_communities_user_joined_spaces($user_id = 0, $limit = 8) {
        global $wpdb;
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        $limit = max(1, min(24, (int) $limit));
        if ($user_id <= 0 || !function_exists('hw_community_table')) {
            return [];
        }
        $mem_t = hw_community_table('hw_community_members');
        $topics_t = hw_community_table('hw_community_topics');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $mem_t)) !== $mem_t) {
            return [];
        }
        $has_topics = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $topics_t)) === $topics_t;
        if ($has_topics) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT m.scope_type, m.scope_id, m.joined_at,
                        (SELECT MAX(t.last_activity_at) FROM {$topics_t} t
                         WHERE t.scope_type = m.scope_type AND t.scope_id = m.scope_id AND t.status='visible') AS last_activity
                 FROM {$mem_t} m
                 WHERE m.user_id = %d
                 ORDER BY COALESCE(
                   (SELECT MAX(t2.last_activity_at) FROM {$topics_t} t2
                    WHERE t2.scope_type = m.scope_type AND t2.scope_id = m.scope_id AND t2.status='visible'),
                   m.joined_at
                 ) DESC
                 LIMIT %d",
                $user_id,
                $limit
            ), ARRAY_A) ?: [];
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT scope_type, scope_id, joined_at, '' AS last_activity
                 FROM {$mem_t}
                 WHERE user_id = %d
                 ORDER BY joined_at DESC
                 LIMIT %d",
                $user_id,
                $limit
            ), ARRAY_A) ?: [];
        }

        $out = [];
        foreach ($rows as $row) {
            $type = sanitize_key((string) ($row['scope_type'] ?? ''));
            $id = (int) ($row['scope_id'] ?? 0);
            if ($id <= 0 || !in_array($type, ['story', 'genre'], true)) {
                continue;
            }
            $cover = '';
            $icon = '';
            $genre_slug = '';
            if ($type === 'story') {
                $cover = (string) (get_the_post_thumbnail_url($id, 'thumbnail') ?: '');
            } elseif ($type === 'genre') {
                $term = get_term($id);
                if ($term instanceof WP_Term && !is_wp_error($term)) {
                    $genre_slug = sanitize_title((string) $term->slug);
                    if ($genre_slug === 'science-fiction' || $genre_slug === 'sci-fi') {
                        $genre_slug = 'sci_fi';
                    }
                }
                $icon_key = $genre_slug !== '' ? $genre_slug : sanitize_title((string) (function_exists('hw_community_scope_label') ? hw_community_scope_label($type, $id) : ''));
                if ($icon_key === 'science-fiction' || $icon_key === 'sci-fi') {
                    $icon_key = 'sci_fi';
                }
                $icon_rel = 'assets/genres/icons/' . $icon_key . '.webp';
                $icon_path = trailingslashit(get_stylesheet_directory()) . $icon_rel;
                if (is_readable($icon_path)) {
                    $icon = trailingslashit(get_stylesheet_directory_uri()) . $icon_rel;
                    $cover = $icon;
                } elseif (function_exists('hw_community_room_art_for_key')) {
                    $art_key = $genre_slug !== '' ? str_replace('_', '-', $genre_slug) : 'genre';
                    if ($art_key === 'sci-fi') {
                        $art_key = 'sci-fi';
                    }
                    $cover = hw_community_room_art_for_key($art_key);
                }
            }
            $out[] = [
                'scope_type' => $type,
                'scope_id' => $id,
                'label' => function_exists('hw_community_scope_label')
                    ? hw_community_scope_label($type, $id)
                    : ($type === 'story' ? get_the_title($id) : (string) $id),
                'url' => function_exists('hw_community_space_url')
                    ? hw_community_space_url($type, $id)
                    : home_url('/communities/'),
                'joined_at' => (string) ($row['joined_at'] ?? ''),
                'last_activity' => (string) ($row['last_activity'] ?? ''),
                'cover' => $cover,
                'icon' => $icon,
                'genre_slug' => $genre_slug,
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_communities_hub_story_genres')) {
    /**
     * @return list<array{id:int,slug:string,name:string}>
     */
    function hw_communities_hub_story_genres($story_id) {
        $story_id = (int) $story_id;
        $source = function_exists('hw_explore_get_genre_source') ? hw_explore_get_genre_source() : ['taxonomy' => ''];
        $tax = (string) ($source['taxonomy'] ?? 'genre');
        if ($tax === '' || !taxonomy_exists($tax)) {
            $tax = taxonomy_exists('genre') ? 'genre' : '';
        }
        if ($tax === '') {
            return [];
        }
        $terms = get_the_terms($story_id, $tax);
        if (empty($terms) || is_wp_error($terms)) {
            return [];
        }
        $out = [];
        foreach ($terms as $term) {
            if ($term instanceof WP_Term) {
                $out[] = [
                    'id' => (int) $term->term_id,
                    'slug' => (string) $term->slug,
                    'name' => (string) $term->name,
                ];
            }
        }
        return $out;
    }
}

if (!function_exists('hw_communities_hub_story_ids')) {
    /**
     * Published story communities for the explore grid (activity first, then recent).
     *
     * @return list<int>
     */
    function hw_communities_hub_story_ids($limit = 48) {
        $limit = max(1, min(80, (int) $limit));
        $ids = [];
        global $wpdb;
        if (function_exists('hw_community_table')) {
            $t = hw_community_table('hw_community_topics');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) {
                $active = $wpdb->get_col(
                    "SELECT scope_id FROM {$t}
                     WHERE scope_type='story' AND status='visible'
                     GROUP BY scope_id
                     ORDER BY MAX(last_activity_at) DESC
                     LIMIT {$limit}"
                ) ?: [];
                foreach ($active as $sid) {
                    $sid = (int) $sid;
                    if ($sid > 0) {
                        $ids[$sid] = true;
                    }
                }
            }
        }
        // Always include published stories so rooms appear even with zero topics.
        if (count($ids) < $limit) {
            $need = $limit - count($ids);
            $q = new WP_Query([
                'post_type' => 'story',
                'post_status' => 'publish',
                'posts_per_page' => $need + 12,
                'fields' => 'ids',
                'orderby' => 'modified',
                'order' => 'DESC',
                'no_found_rows' => true,
                'post__not_in' => array_keys($ids) ?: [0],
            ]);
            foreach (($q->posts ?: []) as $sid) {
                $sid = (int) $sid;
                if ($sid <= 0 || isset($ids[$sid])) {
                    continue;
                }
                $ids[$sid] = true;
                if (count($ids) >= $limit) {
                    break;
                }
            }
        }
        $out = [];
        foreach (array_keys($ids) as $sid) {
            if (get_post_type($sid) === 'story' && get_post_status($sid) === 'publish') {
                $out[] = (int) $sid;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_communities_hub_activity_label')) {
    function hw_communities_hub_activity_label($last_at) {
        $last_at = (string) $last_at;
        if ($last_at === '') {
            return __('Be the first to post', 'default');
        }
        $ts = strtotime($last_at);
        if (!$ts) {
            return __('Be the first to post', 'default');
        }
        return sprintf(
            /* translators: %s: relative time */
            __('Active %s ago', 'default'),
            human_time_diff($ts, current_time('timestamp'))
        );
    }
}

if (!function_exists('hw_communities_hub_join_button')) {
    function hw_communities_hub_join_button($scope_type, $scope_id) {
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        $joined = is_user_logged_in() && function_exists('hw_community_is_member')
            ? hw_community_is_member($scope_type, $scope_id)
            : false;
        $label = $joined ? __('Joined', 'default') : __('Enter room', 'default');
        ob_start();
        ?>
        <button
            type="button"
            class="hw-cex__card-cta<?php echo $joined ? ' is-joined' : ''; ?>"
            data-hw-cex-join
            data-scope-type="<?php echo esc_attr($scope_type); ?>"
            data-scope-id="<?php echo esc_attr((string) $scope_id); ?>"
            data-joined="<?php echo $joined ? '1' : '0'; ?>"
            aria-pressed="<?php echo $joined ? 'true' : 'false'; ?>"
        ><?php echo esc_html($label); ?></button>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_communities_render_explore_hub')) {
    function hw_communities_render_explore_hub() {
        $genre_source = function_exists('hw_explore_get_genre_source') ? hw_explore_get_genre_source() : ['taxonomy' => ''];
        $tax = (string) ($genre_source['taxonomy'] ?? '');
        if ($tax === '' || !taxonomy_exists($tax)) {
            $tax = taxonomy_exists('genre') ? 'genre' : '';
        }

        $genres = [];
        if ($tax !== '') {
            $terms = get_terms(['taxonomy' => $tax, 'hide_empty' => false, 'number' => 80]);
            if (!is_wp_error($terms)) {
                foreach ((array) $terms as $term) {
                    if ($term instanceof WP_Term) {
                        $genres[] = $term;
                    }
                }
            }
            usort($genres, static function ($a, $b) {
                return strnatcasecmp((string) $a->name, (string) $b->name);
            });
        }

        $activity = hw_communities_hub_activity_counts();
        $story_ids = hw_communities_hub_story_ids(48);

        // Sidebar counts = communities (1 genre room + story rooms tagged with that genre).
        $genre_community_counts = [];
        foreach ($genres as $term) {
            $genre_community_counts[(string) $term->slug] = 1;
        }
        $story_genre_map = [];
        foreach ($story_ids as $sid) {
            $sg = hw_communities_hub_story_genres($sid);
            $story_genre_map[$sid] = $sg;
            foreach ($sg as $g) {
                $slug = (string) $g['slug'];
                if ($slug === '') {
                    continue;
                }
                if (!isset($genre_community_counts[$slug])) {
                    $genre_community_counts[$slug] = 0;
                }
                $genre_community_counts[$slug]++;
            }
        }

        $scopes = [];
        foreach ($genres as $term) {
            $scopes[] = ['type' => 'genre', 'id' => (int) $term->term_id];
        }
        foreach ($story_ids as $sid) {
            $scopes[] = ['type' => 'story', 'id' => (int) $sid];
        }
        $batch = hw_communities_hub_scope_stats_batch($scopes);

        $active_genre = isset($_GET['hw_genre']) ? sanitize_title((string) wp_unslash($_GET['hw_genre'])) : '';
        $q = isset($_GET['hw_cq']) ? sanitize_text_field(wp_unslash((string) $_GET['hw_cq'])) : '';
        $all_count = count($genres) + count($story_ids);

        $now_ts = (int) current_time('timestamp');
        $joined = is_user_logged_in() ? hw_communities_user_joined_spaces(get_current_user_id(), 10) : [];

        ob_start();
        ?>
        <div class="hw-communities-hub hw-communities-explore hw-communities-explore--commons" data-hw-communities-explore>
            <div class="hw-cex__bloom" aria-hidden="true"></div>

            <header class="hw-cex__mast">
                <div class="hw-cex__mast-copy">
                    <p class="hw-cex__kicker"><?php esc_html_e('The commons', 'default'); ?></p>
                    <h1><?php esc_html_e('Where stories keep company', 'default'); ?></h1>
                    <p class="hw-cex__lede"><?php esc_html_e('Genre rooms and story circles — open a doorway, pull up a chair.', 'default'); ?></p>
                </div>
                <div class="hw-cex__mast-tools">
                    <p class="hw-cex__pulse" data-hw-cex-result><?php echo esc_html(sprintf(_n('%s room lit', '%s rooms lit', $all_count, 'default'), number_format_i18n($all_count))); ?></p>
                    <label class="hw-cex__search">
                        <span class="screen-reader-text"><?php esc_html_e('Search communities', 'default'); ?></span>
                        <input type="search" data-hw-cex-search value="<?php echo esc_attr($q); ?>" placeholder="<?php esc_attr_e('Search rooms…', 'default'); ?>" autocomplete="off" />
                    </label>
                </div>
            </header>

            <div class="hw-cex__stage">
            <?php if ($joined) : ?>
                <section id="joined" class="hw-cex__hearths" aria-labelledby="hw-cex-joined-title">
                    <div class="hw-cex__hearths-head">
                        <div>
                            <p class="hw-cex__hearths-kicker"><?php esc_html_e('Yours', 'default'); ?></p>
                            <h2 id="hw-cex-joined-title"><?php esc_html_e('Lit hearths', 'default'); ?></h2>
                        </div>
                        <p class="hw-cex__hearths-hint"><?php esc_html_e('Rooms you already keep warm', 'default'); ?></p>
                    </div>
                    <div class="hw-cex__hearths-rail" data-hw-cex-hearths>
                        <?php foreach ($joined as $space) :
                            $cover = (string) ($space['cover'] ?? '');
                            $scope_type = (string) ($space['scope_type'] ?? '');
                            if ($cover === '' && $scope_type === 'genre' && function_exists('hw_community_room_art_for_key')) {
                                $cover = hw_community_room_art_for_key((string) ($space['label'] ?? 'genre'));
                            }
                            if ($cover === '' && function_exists('hw_community_room_art_for_key')) {
                                $cover = hw_community_room_art_for_key($scope_type . '-' . (int) ($space['scope_id'] ?? 0));
                            }
                            $initial = mb_substr((string) ($space['label'] ?? '?'), 0, 1);
                            $last = (string) ($space['last_activity'] ?? '');
                            $last_ts = $last !== '' ? (int) strtotime($last) : 0;
                            $is_lit = $last_ts > 0 && ($now_ts - $last_ts) < (7 * DAY_IN_SECONDS);
                            $act_label = function_exists('hw_communities_hub_activity_label')
                                ? hw_communities_hub_activity_label($last)
                                : '';
                            ?>
                            <a
                                class="hw-cex__hearth<?php echo $is_lit ? ' is-lit' : ''; ?>"
                                href="<?php echo esc_url((string) $space['url']); ?>"
                            >
                                <span class="hw-cex__hearth-glow" aria-hidden="true"></span>
                                <span class="hw-cex__hearth-media<?php echo $cover !== '' ? '' : ' is-fallback'; ?>"<?php echo $cover !== '' ? ' style="--hw-cex-hearth-cover:url(\'' . esc_url($cover) . '\')"' : ''; ?> aria-hidden="true">
                                    <?php if ($cover === '') : ?><em><?php echo esc_html($initial); ?></em><?php endif; ?>
                                </span>
                                <span class="hw-cex__hearth-body">
                                    <strong><?php echo esc_html((string) $space['label']); ?></strong>
                                    <span class="hw-cex__hearth-meta">
                                        <?php echo esc_html($scope_type === 'genre' ? __('Genre room', 'default') : __('Story circle', 'default')); ?>
                                        <?php if ($act_label !== '') : ?>
                                            <i aria-hidden="true">·</i>
                                            <?php echo esc_html($act_label); ?>
                                        <?php endif; ?>
                                    </span>
                                </span>
                                <?php if ($is_lit) : ?>
                                    <span class="hw-cex__hearth-spark" aria-hidden="true"></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php elseif (!is_user_logged_in()) : ?>
                <aside class="hw-cex__invite" aria-label="<?php echo esc_attr__('Join the commons', 'default'); ?>">
                    <div>
                        <p class="hw-cex__invite-kicker"><?php esc_html_e('Start a fire', 'default'); ?></p>
                        <p class="hw-cex__invite-copy"><?php esc_html_e('Sign in to keep hearths of your own — and return to rooms already warming.', 'default'); ?></p>
                    </div>
                    <a class="hw-cex__invite-cta" href="<?php echo esc_url(wp_login_url(home_url('/communities/'))); ?>"><?php esc_html_e('Sign in', 'default'); ?></a>
                </aside>
            <?php endif; ?>

            <div class="hw-cex__main hw-cex__browse">
                <div class="hw-cex__toolbar">
                    <div class="hw-cex__toolbar-copy">
                        <p class="hw-cex__browse-kicker"><?php esc_html_e('Discover', 'default'); ?></p>
                        <h2 class="hw-cex__browse-title"><?php esc_html_e('Open a doorway', 'default'); ?></h2>
                    </div>
                    <label class="hw-cex__sort">
                        <span class="screen-reader-text"><?php esc_html_e('Sort', 'default'); ?></span>
                        <select data-hw-cex-sort>
                            <option value="activity"><?php esc_html_e('Most active', 'default'); ?></option>
                            <option value="name"><?php esc_html_e('A–Z', 'default'); ?></option>
                        </select>
                    </label>
                </div>

                <div class="hw-cex__filters-row" aria-label="<?php esc_attr_e('Genre filters', 'default'); ?>">
                    <ul class="hw-cex__filters hw-cex__filters--orbit" data-hw-cex-filters>
                        <li>
                            <button type="button" class="hw-cex__filter<?php echo $active_genre === '' ? ' is-active' : ''; ?>" data-hw-cex-genre="" aria-pressed="<?php echo $active_genre === '' ? 'true' : 'false'; ?>">
                                <span><?php esc_html_e('All rooms', 'default'); ?></span>
                                <em data-hw-cex-count-all><?php echo esc_html(number_format_i18n($all_count)); ?></em>
                            </button>
                        </li>
                        <?php foreach ($genres as $term) :
                            $slug = (string) $term->slug;
                            $g_count = (int) ($genre_community_counts[$slug] ?? 1);
                            ?>
                            <li>
                                <button type="button" class="hw-cex__filter<?php echo $active_genre === $slug ? ' is-active' : ''; ?>" data-hw-cex-genre="<?php echo esc_attr($slug); ?>" aria-pressed="<?php echo $active_genre === $slug ? 'true' : 'false'; ?>">
                                    <span><?php echo esc_html($term->name); ?></span>
                                    <em><?php echo esc_html(number_format_i18n($g_count)); ?></em>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <div class="hw-cex__grid hw-cex__grid--doors" data-hw-cex-grid>
                    <?php if (!$genres && !$story_ids) : ?>
                        <p class="hw-cex__empty"><?php esc_html_e('No communities yet. Genre rooms appear when genres are configured; story rooms open for published stories.', 'default'); ?></p>
                    <?php endif; ?>

                    <?php foreach ($genres as $term) :
                        $tid = (int) $term->term_id;
                        $slug = (string) $term->slug;
                        $stats = $activity['genre'][$tid] ?? ['topics' => 0, 'last' => ''];
                        $key = 'genre:' . $tid;
                        $member_total = (int) ($batch['members'][$key] ?? 0);
                        $topics = (int) ($stats['topics'] ?? 0);
                        $desc = trim((string) $term->description);
                        if ($desc === '') {
                            $desc = sprintf(
                                /* translators: %s: genre name */
                                __('Where %s readers gather for craft, recommendations, and long-form talk.', 'default'),
                                $term->name
                            );
                        }
                        $search_blob = strtolower($term->name . ' ' . $desc . ' genre');
                        $act_ts = !empty($stats['last']) ? (string) strtotime((string) $stats['last']) : '0';
                        $space_url = hw_community_space_url('genre', $tid);
                        $art = function_exists('hw_community_room_art_for_key') ? hw_community_room_art_for_key($slug) : '';
                        $act_label = function_exists('hw_communities_hub_activity_label')
                            ? hw_communities_hub_activity_label((string) ($stats['last'] ?? ''))
                            : '';
                        ?>
                        <article
                            class="hw-cex__door hw-cex__door--genre"
                            data-hw-cex-card
                            data-kind="genre"
                            data-href="<?php echo esc_url($space_url); ?>"
                            data-genres="<?php echo esc_attr($slug); ?>"
                            data-name="<?php echo esc_attr(strtolower($term->name)); ?>"
                            data-search="<?php echo esc_attr($search_blob); ?>"
                            data-activity="<?php echo esc_attr($act_ts); ?>"
                            data-topics="<?php echo esc_attr((string) $topics); ?>"
                            tabindex="0"
                            role="link"
                            aria-label="<?php echo esc_attr(sprintf(__('Open %s community', 'default'), $term->name)); ?>"
                        >
                            <div class="hw-cex__door-art" aria-hidden="true">
                                <?php if ($art !== '') : ?>
                                    <img src="<?php echo esc_url($art); ?>" alt="" decoding="async" loading="lazy" />
                                <?php endif; ?>
                                <span class="hw-cex__door-veil"></span>
                                <span class="hw-cex__door-ember"></span>
                            </div>
                            <div class="hw-cex__door-plate">
                                <span class="hw-cex__door-badge"><?php esc_html_e('Genre room', 'default'); ?></span>
                                <h3 class="hw-cex__door-title"><?php echo esc_html($term->name); ?></h3>
                                <p class="hw-cex__door-copy"><?php echo esc_html(wp_html_excerpt($desc, 72, '…')); ?></p>
                                <div class="hw-cex__door-foot">
                                    <span class="hw-cex__door-stats">
                                        <span data-hw-cex-members><?php echo esc_html(sprintf(_n('%s member', '%s members', $member_total, 'default'), number_format_i18n($member_total))); ?></span>
                                        <i aria-hidden="true">·</i>
                                        <span><?php echo esc_html(sprintf(_n('%s topic', '%s topics', $topics, 'default'), number_format_i18n($topics))); ?></span>
                                    </span>
                                    <a class="hw-cex__door-cta" href="<?php echo esc_url($space_url); ?>"><?php esc_html_e('Step in', 'default'); ?></a>
                                </div>
                                <?php if ($act_label !== '') : ?>
                                    <p class="hw-cex__door-live"><?php echo esc_html($act_label); ?></p>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>

                    <?php foreach ($story_ids as $sid) :
                        $sid = (int) $sid;
                        $story_genres = $story_genre_map[$sid] ?? hw_communities_hub_story_genres($sid);
                        $genre_slugs = array_map(static function ($g) {
                            return (string) $g['slug'];
                        }, $story_genres);
                        $genre_names = array_map(static function ($g) {
                            return (string) $g['name'];
                        }, $story_genres);
                        $stats = $activity['story'][$sid] ?? ['topics' => 0, 'last' => ''];
                        $key = 'story:' . $sid;
                        $member_total = (int) ($batch['members'][$key] ?? 0);
                        $topics = (int) ($stats['topics'] ?? 0);
                        $title = get_the_title($sid);
                        $cover = (string) (get_the_post_thumbnail_url($sid, 'large') ?: '');
                        if ($cover === '' && $genre_slugs && function_exists('hw_community_room_art_for_key')) {
                            $cover = hw_community_room_art_for_key($genre_slugs[0]);
                        }
                        if ($cover === '' && function_exists('hw_community_room_art_for_key')) {
                            $cover = hw_community_room_art_for_key('story-' . $sid);
                        }
                        $raw_ex = (string) get_post_field('post_excerpt', $sid);
                        if ($raw_ex === '') {
                            $raw_ex = (string) get_post_field('post_content', $sid);
                        }
                        $excerpt = wp_trim_words(wp_strip_all_tags($raw_ex), 16);
                        $search_blob = strtolower($title . ' ' . implode(' ', $genre_names) . ' ' . $excerpt);
                        $act_ts = !empty($stats['last']) ? (string) strtotime((string) $stats['last']) : '0';
                        $space_url = hw_community_space_url('story', $sid);
                        $act_label = function_exists('hw_communities_hub_activity_label')
                            ? hw_communities_hub_activity_label((string) ($stats['last'] ?? ''))
                            : '';
                        ?>
                        <article
                            class="hw-cex__door hw-cex__door--story"
                            data-hw-cex-card
                            data-kind="story"
                            data-href="<?php echo esc_url($space_url); ?>"
                            data-genres="<?php echo esc_attr(implode(' ', $genre_slugs)); ?>"
                            data-name="<?php echo esc_attr(strtolower($title)); ?>"
                            data-search="<?php echo esc_attr($search_blob); ?>"
                            data-activity="<?php echo esc_attr($act_ts); ?>"
                            data-topics="<?php echo esc_attr((string) $topics); ?>"
                            tabindex="0"
                            role="link"
                            aria-label="<?php echo esc_attr(sprintf(__('Open %s community', 'default'), $title)); ?>"
                        >
                            <div class="hw-cex__door-cover" aria-hidden="true">
                                <?php if ($cover !== '') : ?>
                                    <img src="<?php echo esc_url($cover); ?>" alt="" decoding="async" loading="lazy" />
                                <?php else : ?>
                                    <span class="hw-cex__door-cover-fallback"></span>
                                <?php endif; ?>
                            </div>
                            <div class="hw-cex__door-plate">
                                <span class="hw-cex__door-badge hw-cex__door-badge--story"><?php esc_html_e('Story circle', 'default'); ?></span>
                                <?php if ($genre_names) : ?>
                                    <p class="hw-cex__door-genres"><?php echo esc_html(implode(' · ', array_slice($genre_names, 0, 2))); ?></p>
                                <?php endif; ?>
                                <h3 class="hw-cex__door-title"><?php echo esc_html($title); ?></h3>
                                <?php if ($excerpt !== '') : ?>
                                    <p class="hw-cex__door-copy"><?php echo esc_html($excerpt); ?></p>
                                <?php endif; ?>
                                <div class="hw-cex__door-foot">
                                    <span class="hw-cex__door-stats">
                                        <span data-hw-cex-members><?php echo esc_html(sprintf(_n('%s member', '%s members', $member_total, 'default'), number_format_i18n($member_total))); ?></span>
                                        <i aria-hidden="true">·</i>
                                        <span><?php echo esc_html(sprintf(_n('%s topic', '%s topics', $topics, 'default'), number_format_i18n($topics))); ?></span>
                                    </span>
                                    <a class="hw-cex__door-cta" href="<?php echo esc_url($space_url); ?>"><?php esc_html_e('Step in', 'default'); ?></a>
                                </div>
                                <?php if ($act_label !== '') : ?>
                                    <p class="hw-cex__door-live"><?php echo esc_html($act_label); ?></p>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <p class="hw-cex__empty hw-cex__empty--filter" data-hw-cex-empty hidden><?php esc_html_e('No communities match that genre or search.', 'default'); ?></p>
            </div>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
