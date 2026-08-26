<?php
/**
 * Progression v2 visuals — seals, hex medals, quests (presentation only).
 * Data: HearthWriteProgression.php + milestone engines.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_progression_visual_v2_enabled')) {
    /**
     * Toggle v2 progression UI. Filter or define HW_PROGRESSION_VISUAL_V2.
     */
    function hw_progression_visual_v2_enabled($user_id = 0) {
        if (defined('HW_PROGRESSION_VISUAL_V2')) {
            return (bool) HW_PROGRESSION_VISUAL_V2;
        }
        return (bool) apply_filters('hw_progression_visual_v2_enabled', true, absint($user_id));
    }
}

if (!function_exists('hw_progression_motif_map')) {
    /** Stroke motifs for seals/medals — cream line art matching medal metals via currentColor. */
    function hw_progression_motif_map() {
        return [
            'book' => 'motif-book.svg',
            'bookmark' => 'motif-bookmark.svg',
            'calendar' => 'motif-calendar.svg',
            'campfire' => 'motif-campfire.svg',
            'chart' => 'motif-chart.svg',
            'chat' => 'motif-chat.svg',
            'compass' => 'motif-compass.svg',
            'eye' => 'motif-eye.svg',
            'feather' => 'motif-feather.svg',
            'fire' => 'motif-fire.svg',
            'heart' => 'motif-heart.svg',
            'lock' => 'motif-lock.svg',
            'moon' => 'motif-moon.svg',
            'quill' => 'motif-quill.svg',
            'sparkles' => 'motif-sparkles.svg',
            'star' => 'motif-star.svg',
            'sunrise' => 'motif-sunrise.svg',
            'tree' => 'motif-tree.svg',
            'trophy' => 'motif-trophy.svg',
            'users' => 'motif-users.svg',
        ];
    }
}

if (!function_exists('hw_progression_render_icon')) {
    function hw_progression_render_icon($name) {
        $name = sanitize_key((string) $name);
        static $svg_cache = [];
        $map = hw_progression_motif_map();
        if (isset($map[$name])) {
            if (!isset($svg_cache[$name])) {
                $path = get_stylesheet_directory() . '/assets/progression/icons/' . $map[$name];
                $raw = is_readable($path) ? (string) file_get_contents($path) : '';
                if ($raw !== '' && preg_match('/<svg\b[^>]*>.*<\/svg>/is', $raw, $m)) {
                    $svg = $m[0];
                    $svg = preg_replace('/\s(width|height)="[^"]*"/i', '', $svg, 2);
                    // Prefer currentColor so medal metals tint the motif (file default is parchment cream for <img>).
                    $svg = str_replace(['stroke="#FFF4E8"', "stroke='#FFF4E8'", 'fill="#FFF4E8"', "fill='#FFF4E8'"], ['stroke="currentColor"', 'stroke="currentColor"', 'fill="currentColor"', 'fill="currentColor"'], $svg);
                    $svg_cache[$name] = $svg;
                } else {
                    $svg_cache[$name] = '';
                }
            }
            if ($svg_cache[$name] !== '') {
                return '<span class="hw-prog-icon hw-prog-icon--' . esc_attr($name) . '" aria-hidden="true">' . $svg_cache[$name] . '</span>';
            }
        }
        if (function_exists('hw_icon')) {
            return hw_icon($name, 'hw-prog-icon');
        }
        if (function_exists('hw_profile_icon')) {
            return hw_profile_icon($name);
        }
        return '';
    }
}

if (!function_exists('hw_progression_metal_slug')) {
    function hw_progression_metal_slug($tier) {
        $tier = max(0, min(4, (int) $tier));
        $map = [0 => '', 1 => 'bronze', 2 => 'silver', 3 => 'gold', 4 => 'ember'];
        return $map[$tier] ?? '';
    }
}

if (!function_exists('hw_progression_badge_row_progress')) {
    /** @return array{pct:int,current:int,goal:int|null,label:string} */
    function hw_progression_badge_row_progress(array $row) {
        $current = (int) ($row['progress'] ?? 0);
        $goal = isset($row['next_threshold']) ? (int) $row['next_threshold'] : null;
        $tier = (int) ($row['tier'] ?? 0);
        if ($tier >= 4 || $goal === null || $goal <= 0) {
            return [
                'pct' => $tier > 0 ? 100 : 0,
                'current' => $current,
                'goal' => null,
                'label' => $tier > 0 ? __('Max tier', 'default') : '',
            ];
        }
        $pct = (int) min(100, max(0, round(100 * $current / $goal)));
        return [
            'pct' => $pct,
            'current' => $current,
            'goal' => $goal,
            'label' => (string) ($row['next_label'] ?? ''),
        ];
    }
}

if (!function_exists('hw_progression_sort_badge_rows')) {
    /** @param list<array<string,mixed>> $rows */
    function hw_progression_sort_badge_rows(array $rows) {
        usort($rows, static function ($a, $b) {
            $ea = (int) ($a['tier'] ?? 0) > 0 ? 1 : 0;
            $eb = (int) ($b['tier'] ?? 0) > 0 ? 1 : 0;
            if ($ea !== $eb) {
                return $eb <=> $ea;
            }
            $pa = hw_progression_badge_row_progress($a)['pct'];
            $pb = hw_progression_badge_row_progress($b)['pct'];
            if ($pa !== $pb) {
                return $pb <=> $pa;
            }
            return strcmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
        });
        return $rows;
    }
}

if (!function_exists('hw_progression_quest_reset_label')) {
    function hw_progression_quest_reset_label($period = 'daily') {
        $tz = wp_timezone();
        $now = new DateTime('now', $tz);
        $end = clone $now;
        if ($period === 'weekly') {
            $end->modify('monday next week')->setTime(0, 0, 0);
        } else {
            $end->modify('tomorrow')->setTime(0, 0, 0);
        }
        $secs = max(0, $end->getTimestamp() - $now->getTimestamp());
        $hours = (int) floor($secs / 3600);
        $mins = (int) floor(($secs % 3600) / 60);
        if ($hours > 48) {
            return sprintf(
                /* translators: %d: days */
                _n('Resets in %d day', 'Resets in %d days', (int) ceil($hours / 24), 'default'),
                (int) ceil($hours / 24)
            );
        }
        return sprintf(
            /* translators: 1: hours, 2: minutes */
            __('Resets in %1$dh %2$dm', 'default'),
            $hours,
            $mins
        );
    }
}

if (!function_exists('hw_progression_seal_pct')) {
    function hw_progression_seal_pct(array $tier) {
        if (isset($tier['progress_pct'])) {
            return (float) $tier['progress_pct'];
        }
        $xp = (int) ($tier['xp'] ?? 0);
        $min = (int) ($tier['xp_min'] ?? 0);
        $max = (int) ($tier['xp_max'] ?? 1000);
        $span = max(1, $max - $min);
        return min(100, max(0, round(100 * max(0, $xp - $min) / $span, 1)));
    }
}

if (!function_exists('hw_progression_render_seal')) {
    /**
     * @param 'reader'|'author' $track
     */
    function hw_progression_render_seal($track, array $tier, $streak = 0, $active = true) {
        $is_author = $track === 'author';
        $label = $is_author ? __('Emberwright', 'default') : __('Wanderer', 'default');
        $icon = $is_author ? 'quill' : 'compass';
        $xp = (int) ($tier['xp'] ?? 0);
        $pct = hw_progression_seal_pct($tier);
        $name = (string) ($tier['name'] ?? '');
        $streak = (int) $streak;
        ob_start();
        ?>
        <article class="hw-prog-seal hw-prog-seal--<?php echo esc_attr($track); ?><?php echo $active ? ' is-active' : ' is-muted'; ?>" data-track="<?php echo esc_attr($track); ?>">
            <div class="hw-prog-seal__ring-wrap" aria-hidden="true">
                <div class="hw-prog-seal__ring" style="--hw-prog-pct: <?php echo esc_attr((string) $pct); ?>">
                    <span class="hw-prog-seal__ring-fill"></span>
                    <span class="hw-prog-seal__core">
                        <?php echo hw_progression_render_icon($icon); // phpcs:ignore ?>
                    </span>
                </div>
                <span class="hw-prog-seal__pct"><?php echo esc_html((int) $pct); ?>%</span>
            </div>
            <div class="hw-prog-seal__copy">
                <p class="hw-prog-seal__kicker"><?php echo esc_html($label); ?></p>
                <h3 class="hw-prog-seal__name"><?php echo esc_html($name); ?></h3>
                <p class="hw-prog-seal__xp"><?php echo esc_html(number_format_i18n($xp) . ' XP'); ?></p>
                <?php if ($streak > 0) : ?>
                    <p class="hw-prog-seal__streak">
                        <span class="hw-prog-seal__streak-flame" aria-hidden="true"><?php echo hw_progression_render_icon('fire'); // phpcs:ignore ?></span>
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
                <p class="hw-prog-seal__next">
                    <?php
                    echo esc_html(sprintf(
                        /* translators: %s: next tier name */
                        __('Next: %s', 'default'),
                        (string) ($tier['next'] ?? '—')
                    ));
                    ?>
                </p>
            </div>
        </article>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_progression_render_badge_medal')) {
    /**
     * Circular seal medal for badge wall or showcase.
     *
     * @param array<string,mixed> $row
     */
    function hw_progression_render_badge_medal(array $row, $compact = false) {
        $tier = (int) ($row['tier'] ?? 0);
        $locked = !empty($row['locked']);
        $metal = hw_progression_metal_slug($tier);
        $prog = hw_progression_badge_row_progress($row);
        $family = (string) ($row['family'] ?? '');
        $classes = ['hw-prog-medal'];
        if ($compact) {
            $classes[] = 'hw-prog-medal--compact';
        }
        if ($locked) {
            $classes[] = 'is-locked';
        } elseif ($tier > 0) {
            $classes[] = 'is-earned';
            $classes[] = 'hw-prog-medal--' . $metal;
            $classes[] = 'hw-prog-medal--tier-' . max(1, min(4, $tier));
        } else {
            $classes[] = 'is-progress';
        }
        ob_start();
        ?>
        <article class="<?php echo esc_attr(implode(' ', $classes)); ?>" data-family="<?php echo esc_attr($family); ?>" data-tier="<?php echo esc_attr((string) $tier); ?>">
            <div class="hw-prog-medal__seal-wrap" aria-hidden="true">
                <span class="hw-prog-medal__aura"></span>
                <?php if (!$locked && $metal === 'ember') : ?>
                    <span class="hw-prog-medal__blaze">
                        <span class="hw-prog-medal__flame hw-prog-medal__flame--a"></span>
                        <span class="hw-prog-medal__flame hw-prog-medal__flame--b"></span>
                        <span class="hw-prog-medal__flame hw-prog-medal__flame--c"></span>
                    </span>
                <?php endif; ?>
                <div class="hw-prog-medal__seal">
                    <span class="hw-prog-medal__ring"></span>
                    <span class="hw-prog-medal__core">
                        <span class="hw-prog-medal__icon">
                            <?php if ($locked) : ?>
                                <?php echo hw_progression_render_icon('lock'); // phpcs:ignore ?>
                            <?php else : ?>
                                <?php echo hw_progression_render_icon((string) ($row['icon'] ?? 'star')); // phpcs:ignore ?>
                            <?php endif; ?>
                        </span>
                    </span>
                    <span class="hw-prog-medal__shine"></span>
                </div>
            </div>
            <h4 class="hw-prog-medal__title"><?php echo esc_html((string) ($row['title'] ?? '')); ?></h4>
            <?php if ($tier > 0 && !empty($row['metal'])) : ?>
                <p class="hw-prog-medal__metal"><?php echo esc_html((string) $row['metal']); ?></p>
            <?php endif; ?>
            <?php if (!$compact && !empty($row['blurb'])) : ?>
                <p class="hw-prog-medal__blurb"><?php echo esc_html((string) $row['blurb']); ?></p>
            <?php endif; ?>
            <?php if ($locked && $prog['goal'] !== null) : ?>
                <div class="hw-prog-medal__bar" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo esc_attr((string) $prog['goal']); ?>" aria-valuenow="<?php echo esc_attr((string) $prog['current']); ?>">
                    <span style="width: <?php echo esc_attr((string) $prog['pct']); ?>%"></span>
                </div>
                <p class="hw-prog-medal__count"><?php echo esc_html($prog['current'] . ' / ' . $prog['goal']); ?></p>
            <?php elseif ($tier > 0 && $prog['goal'] === null) : ?>
                <p class="hw-prog-medal__earned"><?php esc_html_e('Max tier', 'default'); ?></p>
            <?php elseif (!$locked && $prog['goal'] !== null) : ?>
                <p class="hw-prog-medal__next"><?php echo esc_html($prog['label']); ?></p>
            <?php endif; ?>
        </article>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_progression_render_badge_wall')) {
    /** @param list<array<string,mixed>> $rows */
    function hw_progression_render_badge_wall(array $rows, $caption = '') {
        $rows = hw_progression_sort_badge_rows($rows);
        if (!$rows) {
            return '<p class="hw-prog-hint">' . esc_html__('Badges unlock as you read, write, and engage.', 'default') . '</p>';
        }
        ob_start();
        if ($caption !== '') {
            echo '<h3 class="hw-prog-wall-caption">' . esc_html($caption) . '</h3>';
        }
        echo '<div class="hw-prog-wall">';
        foreach ($rows as $row) {
            echo hw_progression_render_badge_medal($row, false); // phpcs:ignore
        }
        echo '</div>';
        return ob_get_clean();
    }
}

if (!function_exists('hw_progression_render_trust_aside')) {
    function hw_progression_render_trust_aside($trust) {
        ob_start();
        ?>
        <section class="hw-prog-aside-card hw-prog-trust">
            <div class="hw-prog-aside-card__head">
                <?php echo hw_progression_render_icon('users'); // phpcs:ignore ?>
                <h3><?php esc_html_e('Commons trust', 'default'); ?></h3>
            </div>
            <p class="hw-prog-trust__score"><?php echo esc_html(number_format_i18n((int) $trust)); ?></p>
            <p class="hw-prog-trust__hint"><?php esc_html_e('Review weighting signal — not XP or dedication.', 'default'); ?></p>
        </section>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_progression_render_quest_panel')) {
    function hw_progression_render_quest_panel(array $quests) {
        if (empty($quests['daily']) && empty($quests['weekly'])) {
            return '';
        }
        ob_start();
        ?>
        <section class="hw-prog-aside-card hw-prog-quests">
            <div class="hw-prog-aside-card__head">
                <?php echo hw_progression_render_icon('chart'); // phpcs:ignore ?>
                <h3><?php esc_html_e('Daily quests', 'default'); ?></h3>
                <span class="hw-prog-quests__reset"><?php echo esc_html(hw_progression_quest_reset_label('daily')); ?></span>
            </div>
            <ul class="hw-prog-quest-list">
                <?php foreach ($quests['daily'] as $q) : ?>
                    <li class="hw-prog-quest<?php echo !empty($q['done']) ? ' is-done' : ''; ?>">
                        <span class="hw-prog-quest__check" aria-hidden="true"><?php echo !empty($q['done']) ? '✓' : ''; ?></span>
                        <span class="hw-prog-quest__label"><?php echo esc_html((string) $q['label']); ?></span>
                        <span class="hw-prog-quest__xp">+<?php echo esc_html((string) (int) $q['xp']); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if (!empty($quests['weekly'])) : ?>
                <div class="hw-prog-quests__weekly">
                    <div class="hw-prog-aside-card__subhead">
                        <h4><?php esc_html_e('Weekly', 'default'); ?></h4>
                        <span class="hw-prog-quests__reset"><?php echo esc_html(hw_progression_quest_reset_label('weekly')); ?></span>
                    </div>
                    <ul class="hw-prog-quest-list">
                        <?php foreach ($quests['weekly'] as $q) : ?>
                            <li class="hw-prog-quest<?php echo !empty($q['done']) ? ' is-done' : ''; ?>">
                                <span class="hw-prog-quest__check" aria-hidden="true"><?php echo !empty($q['done']) ? '✓' : ''; ?></span>
                                <span class="hw-prog-quest__label"><?php echo esc_html((string) $q['label']); ?></span>
                                <span class="hw-prog-quest__xp">+<?php echo esc_html((string) (int) $q['xp']); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </section>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_progression_render_showcase_medal')) {
    /** @param array<string,mixed> $row */
    function hw_progression_render_showcase_medal(array $row) {
        return hw_progression_render_badge_medal($row, true);
    }
}

if (!function_exists('hw_progression_render_progress_panel')) {
    /**
     * Full Progress tab body (v2).
     *
     * @param array<string,mixed> $args
     */
    function hw_progression_render_progress_panel(array $args) {
        $is_author_view = !empty($args['is_author_view']);
        $is_self = !empty($args['is_self']);
        $reader_tier = (array) ($args['reader_tier'] ?? []);
        $author_tier = (array) ($args['author_tier'] ?? []);
        $reader_streak = (int) ($args['reader_streak'] ?? 0);
        $author_streak = (int) ($args['author_streak'] ?? 0);
        $reader_badges = (array) ($args['reader_badges'] ?? []);
        $author_badges = (array) ($args['author_badges'] ?? []);
        $commons_trust = (int) ($args['commons_trust'] ?? 0);
        $quests = isset($args['quests']) && is_array($args['quests']) ? $args['quests'] : null;

        ob_start();
        ?>
        <div class="hw-prog-progress">
            <div class="hw-prog-progress__main">
                <?php if ($is_author_view) : ?>
                    <div class="hw-prog-track-tabs" data-hw-profile-tracks role="tablist" aria-label="<?php esc_attr_e('Progression track', 'default'); ?>">
                        <button type="button" class="hw-prog-track-tab is-active" role="tab" aria-selected="true" data-track-panel="wanderer"><?php esc_html_e('Wanderer', 'default'); ?></button>
                        <button type="button" class="hw-prog-track-tab" role="tab" aria-selected="false" data-track-panel="emberwright"><?php esc_html_e('Emberwright', 'default'); ?></button>
                    </div>
                    <div class="hw-prog-seals-row">
                        <?php
                        echo hw_progression_render_seal('reader', $reader_tier, $reader_streak, true); // phpcs:ignore
                        echo hw_progression_render_seal('author', $author_tier, $author_streak, false); // phpcs:ignore
                        ?>
                    </div>
                    <div class="hw-prog-track-panel is-active" data-track="wanderer">
                        <?php echo hw_progression_render_badge_wall($reader_badges, __('Badge wall', 'default')); // phpcs:ignore ?>
                    </div>
                    <div class="hw-prog-track-panel" data-track="emberwright" hidden>
                        <?php echo hw_progression_render_badge_wall($author_badges, __('Badge wall', 'default')); // phpcs:ignore ?>
                    </div>
                <?php else : ?>
                    <div class="hw-prog-seals-row hw-prog-seals-row--solo">
                        <?php echo hw_progression_render_seal('reader', $reader_tier, $reader_streak, true); // phpcs:ignore ?>
                    </div>
                    <?php echo hw_progression_render_badge_wall($reader_badges, __('Reader badges', 'default')); // phpcs:ignore ?>
                <?php endif; ?>
            </div>
            <aside class="hw-prog-progress__aside">
                <?php echo hw_progression_render_trust_aside($commons_trust); // phpcs:ignore ?>
                <?php if ($is_self && $quests) : ?>
                    <?php echo hw_progression_render_quest_panel($quests); // phpcs:ignore ?>
                <?php endif; ?>
            </aside>
        </div>
        <?php
        return ob_get_clean();
    }
}
