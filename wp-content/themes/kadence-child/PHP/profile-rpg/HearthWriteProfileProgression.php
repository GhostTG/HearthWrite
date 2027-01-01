<?php
/**
 * HearthWrite Profile — RPG/progression showcase slots, hero stats strip, seals, and badge card renderers.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_profile_showcase_slots_for_mode')) {
    /**
     * @param list<string> $featured
     * @param array<string,int> $highest
     * @param array<string,array<mixed>> $catalog
     * @param string $mode reader|author
     * @return list<string>
     */
    function hw_profile_showcase_slots_for_mode(array $featured, array $highest, array $catalog, $mode) {
        $mode = ($mode === 'author') ? 'author' : 'reader';
        $is_reader = ($mode === 'reader');
        $showcase_slots = $featured;
        if (!$showcase_slots) {
            $ranked = $highest;
            arsort($ranked);
            $showcase_slots = array_slice(array_keys($ranked), 0, 4);
        }
        if ($is_reader && $catalog) {
            $reader_first = [];
            foreach ($showcase_slots as $fam) {
                if (!empty($catalog[$fam]['track']) && $catalog[$fam]['track'] === 'reader') {
                    $reader_first[] = $fam;
                }
            }
            if ($reader_first) {
                $showcase_slots = array_values(array_unique(array_merge($reader_first, $showcase_slots)));
            }
        }
        $showcase_target = 4;
        if (count($showcase_slots) < $showcase_target && $highest) {
            $ranked = $highest;
            arsort($ranked);
            foreach (array_keys($ranked) as $fam) {
                if (in_array($fam, $showcase_slots, true)) {
                    continue;
                }
                if ($is_reader && !empty($catalog[$fam]['track']) && $catalog[$fam]['track'] === 'author') {
                    continue;
                }
                $showcase_slots[] = $fam;
                if (count($showcase_slots) >= $showcase_target) {
                    break;
                }
            }
        }
        return array_values(array_slice($showcase_slots, 0, 4));
    }
}

if (!function_exists('hw_profile_render_showcase_for_mode')) {
    /**
     * @param list<string> $slots
     * @param array<string,array<mixed>> $catalog
     * @param array<string,int> $highest
     * @param string $mode
     * @param bool $prog_v2
     * @return mixed
     */
    function hw_profile_render_showcase_for_mode(array $slots, array $catalog, array $highest, $mode, $prog_v2) {
        $mode = ($mode === 'author') ? 'author' : 'reader';
        $is_reader = ($mode === 'reader');
        $limit = 4;
        $shown = 0;
        ob_start();
        echo '<div class="hw-profile__badge-showcase' . ($prog_v2 ? ' hw-prog-showcase' : '') . '" data-hw-mode-pane="' . esc_attr($mode) . '">';
        foreach ($slots as $fam) {
            if (empty($catalog[$fam]) || empty($highest[$fam])) {
                continue;
            }
            $def = $catalog[$fam];
            if ($is_reader && ($def['track'] ?? '') === 'author') {
                continue;
            }
            $t = (int) $highest[$fam];
            if ($prog_v2 && function_exists('hw_progression_render_showcase_medal')) {
                echo hw_progression_render_showcase_medal([ // phpcs:ignore
                    'family' => $fam,
                    'title' => (string) $def['title'],
                    'blurb' => hw_profile_badge_blurb($def, $t),
                    'icon' => (string) ($def['icon'] ?? 'star'),
                    'tier' => $t,
                    'metal' => function_exists('hw_progression_tier_metal') ? hw_progression_tier_metal($t) : '',
                    'locked' => false,
                ]);
            } else {
                ?>
            <div class="hw-profile__badge-chip hw-profile__badge-chip--<?php echo esc_attr((string) $def['track']); ?>">
                <span class="hw-profile__badge-chip-icon" aria-hidden="true"><?php echo hw_profile_icon((string) ($def['icon'] ?? 'star')); // phpcs:ignore ?></span>
                <span class="hw-profile__badge-chip-title"><?php echo esc_html((string) $def['title']); ?></span>
                <span class="hw-profile__badge-chip-metal"><?php echo esc_html(function_exists('hw_progression_tier_metal') ? hw_progression_tier_metal($t) : ''); ?></span>
                <span class="hw-profile__badge-chip-desc"><?php echo esc_html(hw_profile_badge_blurb($def, $t)); ?></span>
            </div>
                <?php
            }
            $shown++;
            if ($shown >= $limit) {
                break;
            }
        }
        if ($shown === 0) {
            echo '<p class="hw-profile__hint">' . esc_html__('Earn badges to fill this showcase.', 'default') . '</p>';
        }
        echo '</div>';
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_profile_hero_stats_catalog')) {
    /**
     * @return array{reader:array<string,array{label:string,icon:string}>,author:array<string,array{label:string,icon:string}>}
     */
    function hw_profile_hero_stats_catalog() {
        return [
            'reader' => [
                'embers' => ['label' => __('Embers', 'default'), 'icon' => 'fire'],
                'finished' => ['label' => __('Stories read', 'default'), 'icon' => 'book'],
                'trust' => ['label' => __('Reputation', 'default'), 'icon' => 'users'],
                'chapters' => ['label' => __('Chapters read', 'default'), 'icon' => 'book'],
                'streak' => ['label' => __('Day streak', 'default'), 'icon' => 'fire'],
                'following' => ['label' => __('Following', 'default'), 'icon' => 'users'],
                'ratings' => ['label' => __('Ratings given', 'default'), 'icon' => 'star'],
            ],
            'author' => [
                'stories' => ['label' => __('Stories', 'default'), 'icon' => 'book'],
                'reads' => ['label' => __('Total reads', 'default'), 'icon' => 'eye'],
                'followers' => ['label' => __('Followers', 'default'), 'icon' => 'users'],
                'rating' => ['label' => __('Avg rating', 'default'), 'icon' => 'star'],
                'following' => ['label' => __('Following', 'default'), 'icon' => 'users'],
            ],
        ];
    }
}

if (!function_exists('hw_profile_hero_stats_defaults')) {
    /** @return array{reader:list<string>,author:list<string>} */
    function hw_profile_hero_stats_defaults() {
        return [
            'reader' => ['embers', 'finished', 'trust'],
            'author' => ['stories', 'reads', 'followers'],
        ];
    }
}

if (!function_exists('hw_profile_hero_stats_get')) {
    /**
     * @return array{reader:list<string>,author:list<string>}
     * @param mixed $user_id
     */
    function hw_profile_hero_stats_get($user_id) {
        $user_id = absint($user_id);
        $defaults = hw_profile_hero_stats_defaults();
        $catalog = hw_profile_hero_stats_catalog();
        $raw = get_user_meta($user_id, 'hw_profile_hero_stats_json', true);
        $out = $defaults;
        if (!is_array($raw)) {
            return $out;
        }
        foreach (['reader', 'author'] as $mode) {
            $keys = isset($raw[$mode]) && is_array($raw[$mode]) ? $raw[$mode] : [];
            $clean = [];
            foreach ($keys as $key) {
                $key = sanitize_key((string) $key);
                if ($key === '' || !isset($catalog[$mode][$key]) || in_array($key, $clean, true)) {
                    continue;
                }
                $clean[] = $key;
                if (count($clean) >= 3) {
                    break;
                }
            }
            if (count($clean) < 3) {
                foreach ($defaults[$mode] as $fallback) {
                    if (!in_array($fallback, $clean, true)) {
                        $clean[] = $fallback;
                    }
                    if (count($clean) >= 3) {
                        break;
                    }
                }
            }
            $out[$mode] = array_slice($clean, 0, 3);
        }
        return $out;
    }
}

if (!function_exists('hw_profile_hero_stats_save')) {
    /**
     * @param array<string,mixed> $input
     * @return array{reader:list<string>,author:list<string>}
     * @param mixed $user_id
     */
    function hw_profile_hero_stats_save($user_id, array $input) {
        $user_id = absint($user_id);
        $catalog = hw_profile_hero_stats_catalog();
        $defaults = hw_profile_hero_stats_defaults();
        $out = $defaults;
        foreach (['reader', 'author'] as $mode) {
            $keys = [];
            if (isset($input[$mode]) && is_array($input[$mode])) {
                $keys = $input[$mode];
            } elseif (isset($input[$mode . '_0'])) {
                $keys = [
                    $input[$mode . '_0'] ?? '',
                    $input[$mode . '_1'] ?? '',
                    $input[$mode . '_2'] ?? '',
                ];
            }
            $clean = [];
            foreach ($keys as $key) {
                $key = sanitize_key((string) $key);
                if ($key === '' || !isset($catalog[$mode][$key]) || in_array($key, $clean, true)) {
                    continue;
                }
                $clean[] = $key;
                if (count($clean) >= 3) {
                    break;
                }
            }
            if (count($clean) < 3) {
                foreach ($defaults[$mode] as $fallback) {
                    if (!in_array($fallback, $clean, true)) {
                        $clean[] = $fallback;
                    }
                    if (count($clean) >= 3) {
                        break;
                    }
                }
            }
            $out[$mode] = array_slice($clean, 0, 3);
        }
        update_user_meta($user_id, 'hw_profile_hero_stats_json', $out);
        return $out;
    }
}

if (!function_exists('hw_profile_hero_stat_value')) {
    /**
     * @param array<string,mixed> $ctx
     * @return array{display:string,raw:int|float|string,mod:string}
     * @param mixed $key
     * @param mixed $mode
     */
    function hw_profile_hero_stat_value($mode, $key, array $ctx) {
        $mode = $mode === 'author' ? 'author' : 'reader';
        $key = sanitize_key((string) $key);
        $reader = is_array($ctx['reader_stats'] ?? null) ? $ctx['reader_stats'] : [];
        $author = is_array($ctx['author_stats'] ?? null) ? $ctx['author_stats'] : [];
        $embers = (int) ($ctx['embers_balance'] ?? 0);

        if ($mode === 'reader') {
            switch ($key) {
                case 'embers':
                    return ['display' => hw_profile_format_count($embers), 'raw' => $embers, 'mod' => 'embers'];
                case 'finished':
                    $n = (int) ($reader['finished'] ?? 0);
                    return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
                case 'trust':
                    $n = (int) ($reader['trust'] ?? 0);
                    return ['display' => number_format_i18n($n), 'raw' => $n, 'mod' => 'trust'];
                case 'chapters':
                    $n = (int) ($reader['chapters'] ?? 0);
                    return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
                case 'streak':
                    $n = (int) ($reader['streak'] ?? 0);
                    return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
                case 'following':
                    $n = (int) ($reader['following'] ?? 0);
                    return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
                case 'ratings':
                    $n = (int) ($reader['ratings'] ?? 0);
                    return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
            }
        }

        switch ($key) {
            case 'stories':
                $n = (int) ($author['stories'] ?? 0);
                return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
            case 'reads':
                $n = (int) ($author['reads'] ?? 0);
                return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
            case 'followers':
                $n = (int) ($author['followers'] ?? 0);
                return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
            case 'rating':
                $r = (float) ($author['rating'] ?? 0);
                return [
                    'display' => $r > 0 ? number_format_i18n($r, 1) . ' ★' : '—',
                    'raw' => $r,
                    'mod' => '',
                ];
            case 'following':
                $n = (int) ($author['following'] ?? 0);
                return ['display' => hw_profile_format_count($n), 'raw' => $n, 'mod' => ''];
        }

        return ['display' => '—', 'raw' => 0, 'mod' => ''];
    }
}

if (!function_exists('hw_profile_render_hero_stats_strip')) {
    /**
     * @param list<string> $keys
     * @param array<string,mixed> $ctx
     * @param mixed $mode
     * @return void
     */
    function hw_profile_render_hero_stats_strip($mode, array $keys, array $ctx) {
        $mode = $mode === 'author' ? 'author' : 'reader';
        $catalog = hw_profile_hero_stats_catalog();
        $mode_catalog = $catalog[$mode] ?? [];
        $defaults = hw_profile_hero_stats_defaults()[$mode];
        if (count($keys) < 3) {
            $keys = $defaults;
        }
        $keys = array_slice(array_values($keys), 0, 3);
        echo '<div class="hw-profile__stats hw-profile__stats--' . esc_attr($mode) . ' hw-profile__stats--hearth hw-profile__stats-strip hw-profile__hero-stats" role="list" data-hw-mode-pane="' . esc_attr($mode) . '">';
        foreach ($keys as $key) {
            if (!isset($mode_catalog[$key])) {
                continue;
            }
            $meta = $mode_catalog[$key];
            $value = hw_profile_hero_stat_value($mode, $key, $ctx);
            $mod = (string) ($value['mod'] ?? '');
            $item_class = 'hw-profile__stats-strip-item';
            if ($mod !== '') {
                $item_class .= ' hw-profile__stats-strip-item--' . sanitize_html_class($mod);
            }
            echo '<div class="' . esc_attr($item_class) . '" role="listitem">';
            echo '<span class="hw-profile__stats-strip-icon" aria-hidden="true">' . hw_profile_icon((string) $meta['icon']) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo '<strong class="hw-profile__stats-strip-value">' . esc_html((string) $value['display']) . '</strong>';
            echo '<span class="hw-profile__stats-strip-label">' . esc_html((string) $meta['label']) . '</span>';
            echo '</div>';
        }
        echo '</div>';
    }
}

if (!function_exists('hw_profile_badge_blurb')) {
    /**
     * @param array<mixed> $def
     * @param mixed $tier
     * @return mixed
     */
    function hw_profile_badge_blurb(array $def, $tier) {
        $title = (string) ($def['title'] ?? '');
        $track = (string) ($def['track'] ?? '');
        $map = [
            'Chapter Path' => __('Chapters finished reading', 'default'),
            'Story Closer' => __('Stories marked completed', 'default'),
            'Ember Streak' => __('Consecutive reading days', 'default'),
            'Thoughtful Critic' => __('Stories you have rated', 'default'),
            'Commons Voice' => __('Community posts and replies', 'default'),
            'Serial Cadence' => __('Chapters published', 'default'),
            'Worldsmith' => __('Stories created', 'default'),
            'Gathered Flames' => __('Unique readers reached', 'default'),
        ];
        if (isset($map[$title])) {
            return $map[$title];
        }
        return $track === 'author'
            ? __('Author milestone unlocked', 'default')
            : __('Reader milestone unlocked', 'default');
    }
}

if (!function_exists('hw_profile_reason_label')) {
    /**
     * @param mixed $reason
     * @return mixed
     */
    function hw_profile_reason_label($reason) {
        $reason = sanitize_key((string) $reason);
        $map = [
            'read_chapter' => __('Finished a chapter', 'default'),
            'chapter_complete' => __('Finished a chapter', 'default'),
            'read_day' => __('Daily reading', 'default'),
            'finish_story' => __('Finished a story', 'default'),
            'chapter_publish' => __('Published a chapter', 'default'),
            'shelf_status' => __('Updated shelf', 'default'),
            'review' => __('Left a review', 'default'),
            'chapter_comment' => __('Chapter comment', 'default'),
            'streak_tick' => __('Reading streak', 'default'),
            'community_post' => __('Community post', 'default'),
            'community_react' => __('Community reaction', 'default'),
            'prompt_submit' => __('Weekly Prompt entry', 'default'),
            'prompt_placement' => __('Weekly Prompt placement', 'default'),
            'prompt_vote' => __('Weekly Prompt vote', 'default'),
            'prompt_votes_received' => __('Weekly Prompt votes received', 'default'),
            'prompt_streak' => __('Weekly Prompt streak', 'default'),
            'craft_study_pass' => __('Craft Study passed', 'default'),
            'studio_activity_first' => __('Solo Studio first session', 'default'),
            'studio_activity_weekly' => __('Solo Studio session', 'default'),
            'quest_read_chapter' => __('Daily quest: read', 'default'),
            'quest_community_react' => __('Daily quest: react', 'default'),
            'quest_chapter_comment' => __('Daily quest: comment', 'default'),
            'quest_community_post' => __('Daily quest: post', 'default'),
            'quest_arena_vote' => __('Daily quest: prompt vote', 'default'),
            'quest_revise_chapter' => __('Daily quest: revise chapter', 'default'),
            'quest_studio_activity' => __('Daily quest: Solo Studio', 'default'),
            'quest_finish_story' => __('Weekly quest: finish', 'default'),
            'quest_leave_review' => __('Weekly quest: review', 'default'),
            'quest_publish_chapter' => __('Weekly quest: publish', 'default'),
            'quest_arena_response' => __('Weekly quest: Weekly Prompt', 'default'),
            'quest_follow_story' => __('Weekly quest: follow', 'default'),
            'quest_read_streak_3' => __('Weekly quest: 3-day streak', 'default'),
            'quest_craft_study' => __('Weekly quest: Craft Study', 'default'),
            'quest_studio_activity_weekly' => __('Weekly quest: Solo Studio', 'default'),
        ];
        if (isset($map[$reason])) {
            return $map[$reason];
        }
        if (strpos($reason, 'badge_') === 0) {
            return __('Badge unlocked', 'default');
        }
        if (strpos($reason, 'quest_') === 0) {
            return __('Quest reward', 'default');
        }
        return $reason !== '' ? $reason : __('Progress', 'default');
    }
}

if (!function_exists('hw_profile_render_seal')) {
    /**
     * @param mixed $streak
     * @param array<mixed> $tier
     * @param mixed $track
     * @return mixed
     */
    function hw_profile_render_seal($track, array $tier, $streak = 0) {
        $is_author = $track === 'author';
        $label = $is_author ? __('Emberwright', 'default') : __('Wanderer', 'default');
        $xp = (int) ($tier['xp'] ?? 0);
        $xp_min = (int) ($tier['xp_min'] ?? 0);
        $xp_max = (int) ($tier['xp_max'] ?? 1000);
        $pct = isset($tier['progress_pct'])
            ? (float) $tier['progress_pct']
            : (max(1, $xp_max - $xp_min) > 0 ? min(100, round(100 * max(0, $xp - $xp_min) / max(1, $xp_max - $xp_min), 1)) : 0);
        $name = (string) ($tier['name'] ?? '');
        ob_start();
        ?>
        <div class="hw-profile__seal hw-profile__seal--<?php echo esc_attr($track); ?>" data-track="<?php echo esc_attr($track); ?>">
            <p class="hw-profile__seal-kicker"><?php echo esc_html($label); ?></p>
            <p class="hw-profile__seal-name"><?php echo esc_html($name); ?></p>
            <div class="hw-profile__xp" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) (int) $pct); ?>">
                <span class="hw-profile__xp-fill" style="--hw-xp: <?php echo esc_attr((string) $pct); ?>%"></span>
            </div>
            <p class="hw-profile__seal-meta">
                <?php
                echo esc_html(sprintf(
                    /* translators: 1: xp, 2: next tier name */
                    __('%1$s XP · next %2$s', 'default'),
                    number_format_i18n($xp),
                    (string) ($tier['next'] ?? '—')
                ));
                ?>
            </p>
            <?php if ($streak > 0) : ?>
                <p class="hw-profile__streak">
                    <?php
                    echo esc_html($is_author
                        ? sprintf(
                            /* translators: %d: weeks */
                            _n('%d publish week', '%d publish weeks', $streak, 'default'),
                            $streak
                        )
                        : sprintf(
                            /* translators: %d: days */
                            _n('%d-day streak', '%d-day streak', $streak, 'default'),
                            $streak
                        ));
                    ?>
                </p>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_profile_render_badge_card')) {
    /**
     * @param mixed $featured
     * @param array<mixed> $row
     * @param mixed $selectable
     * @return mixed
     */
    function hw_profile_render_badge_card(array $row, $selectable = false, $featured = false) {
        $tier = (int) ($row['tier'] ?? 0);
        $locked = !empty($row['locked']);
        $family = (string) ($row['family'] ?? '');
        $uid = get_current_user_id();
        $use_v2 = function_exists('hw_progression_visual_v2_enabled')
            && hw_progression_visual_v2_enabled($uid)
            && function_exists('hw_progression_render_badge_medal');

        if ($use_v2) {
            ob_start();
            ?>
            <div class="hw-prog-medal-pick<?php echo $featured ? ' is-featured' : ''; ?><?php echo $selectable ? ' is-selectable' : ''; ?>" data-family="<?php echo esc_attr($family); ?>">
                <?php if ($selectable && !$locked) : ?>
                    <label class="hw-prog-medal-pick__pin">
                        <input type="checkbox" name="featured[]" value="<?php echo esc_attr($family); ?>" <?php checked($featured); ?> />
                        <span class="screen-reader-text"><?php esc_html_e('Feature this badge', 'default'); ?></span>
                    </label>
                <?php endif; ?>
                <?php echo hw_progression_render_badge_medal($row, false); // phpcs:ignore ?>
            </div>
            <?php
            return ob_get_clean();
        }

        ob_start();
        ?>
        <article class="hw-profile__badge<?php echo $locked ? ' is-locked' : ' is-earned'; ?><?php echo $featured ? ' is-featured' : ''; ?>" data-family="<?php echo esc_attr($family); ?>">
            <?php if ($selectable && !$locked) : ?>
                <label class="hw-profile__badge-pin">
                    <input type="checkbox" name="featured[]" value="<?php echo esc_attr($family); ?>" <?php checked($featured); ?> />
                    <span class="screen-reader-text"><?php esc_html_e('Feature this badge', 'default'); ?></span>
                </label>
            <?php endif; ?>
            <div class="hw-profile__badge-icon" aria-hidden="true">
                <?php
                if (function_exists('hw_progression_render_icon')) {
                    echo hw_progression_render_icon((string) ($row['icon'] ?? 'star')); // phpcs:ignore
                } else {
                    echo hw_profile_icon((string) ($row['icon'] ?? 'star')); // phpcs:ignore
                }
                ?>
            </div>
            <h3 class="hw-profile__badge-title"><?php echo esc_html((string) $row['title']); ?></h3>
            <?php if ($tier > 0) : ?>
                <p class="hw-profile__badge-metal"><?php echo esc_html((string) $row['metal']); ?></p>
            <?php endif; ?>
            <p class="hw-profile__badge-blurb"><?php echo esc_html((string) $row['blurb']); ?></p>
            <?php if (!empty($row['next_label'])) : ?>
                <p class="hw-profile__badge-next">
                    <?php
                    echo esc_html(sprintf(
                        /* translators: 1: progress, 2: next label */
                        __('Progress %1$d · Next: %2$s', 'default'),
                        (int) ($row['progress'] ?? 0),
                        (string) $row['next_label']
                    ));
                    ?>
                </p>
            <?php elseif ($tier > 0) : ?>
                <p class="hw-profile__badge-next"><?php esc_html_e('Max tier reached', 'default'); ?></p>
            <?php endif; ?>
        </article>
        <?php
        return ob_get_clean();
    }
}
