<?php
/**
 * Progression v2 visuals — seals, hex medals, quests (presentation only).
 * Icons: HearthWriteProgressionIcons.php (always). Data: Progression + milestone engines.
 * Loaded on /profile/ and /studio/ via hw_progression_load_render().
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_progression_render_icon')) {
    require_once __DIR__ . '/HearthWriteProgressionIcons.php';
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

if (!function_exists('hw_progression_partition_badge_rows')) {
    /**
     * @param list<array<string,mixed>> $rows
     * @return array{in_progress:list<array>,earned:list<array>,locked:list<array>}
     */
    function hw_progression_partition_badge_rows(array $rows) {
        $in_progress = [];
        $earned = [];
        $locked = [];
        foreach ($rows as $row) {
            $tier = (int) ($row['tier'] ?? 0);
            $prog = hw_progression_badge_row_progress($row);
            $has_goal = $prog['goal'] !== null && $prog['pct'] < 100;
            if ($has_goal && ($prog['current'] > 0 || $tier > 0)) {
                $in_progress[] = $row;
            } elseif ($tier > 0) {
                $earned[] = $row;
            } else {
                $locked[] = $row;
            }
        }
        usort($in_progress, static function ($a, $b) {
            return hw_progression_badge_row_progress($b)['pct'] <=> hw_progression_badge_row_progress($a)['pct'];
        });
        return [
            'in_progress' => $in_progress,
            'earned' => hw_progression_sort_badge_rows($earned),
            'locked' => hw_progression_sort_badge_rows($locked),
        ];
    }
}

if (!function_exists('hw_progression_quest_completion_summary')) {
    /** @param array<string,mixed>|null $quests */
    function hw_progression_quest_completion_summary($quests) {
        $daily_done = 0;
        $daily_total = 0;
        $weekly_done = 0;
        $weekly_total = 0;
        if (!is_array($quests)) {
            return compact('daily_done', 'daily_total', 'weekly_done', 'weekly_total');
        }
        foreach ((array) ($quests['daily'] ?? []) as $q) {
            $daily_total++;
            if (!empty($q['done'])) {
                $daily_done++;
            }
        }
        foreach ((array) ($quests['weekly'] ?? []) as $q) {
            $weekly_total++;
            if (!empty($q['done'])) {
                $weekly_done++;
            }
        }
        return compact('daily_done', 'daily_total', 'weekly_done', 'weekly_total');
    }
}

if (!function_exists('hw_progression_render_badge_lane')) {
    /** @param list<array<string,mixed>> $rows */
    function hw_progression_render_badge_lane($title, $desc, array $rows, $lane_class = '') {
        if (!$rows) {
            return '';
        }
        ob_start();
        ?>
        <section class="hw-prog-lane <?php echo esc_attr($lane_class); ?>">
            <div class="hw-prog-lane__head">
                <h4 class="hw-prog-lane__title"><?php echo esc_html($title); ?></h4>
                <?php if ($desc !== '') : ?>
                    <p class="hw-prog-lane__desc"><?php echo esc_html($desc); ?></p>
                <?php endif; ?>
            </div>
            <div class="hw-prog-wall">
                <?php
                foreach ($rows as $row) {
                    echo hw_progression_render_badge_medal($row, false); // phpcs:ignore
                }
                ?>
            </div>
        </section>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_progression_render_path_modal')) {
    /**
     * Full path control: ranks + in-progress / unlocked / locked badges.
     *
     * @param 'reader'|'author' $track
     * @param list<array<string,mixed>> $badges
     */
    function hw_progression_render_path_modal($track, array $tier, $streak, array $badges) {
        $track = $track === 'author' ? 'author' : 'reader';
        $is_author = $track === 'author';
        $label = $is_author ? __('Emberwright', 'default') : __('Wanderer', 'default');
        $modal_id = 'hw-prog-path-' . $track;
        $title_id = $modal_id . '-title';
        $pct = function_exists('hw_progression_seal_pct') ? hw_progression_seal_pct($tier) : 0;
        $xp = (int) ($tier['xp'] ?? 0);
        $current_slug = sanitize_key((string) ($tier['slug'] ?? ''));
        $defs = $is_author
            ? (function_exists('hw_author_tier_definitions') ? hw_author_tier_definitions() : [])
            : (function_exists('hw_reader_tier_definitions') ? hw_reader_tier_definitions() : []);
        $parts = hw_progression_partition_badge_rows($badges);
        $in_count = count($parts['in_progress']);
        $earned_count = count($parts['earned']);
        $locked_count = count($parts['locked']);
        ob_start();
        ?>
        <div class="hw-prog-path-modal" data-hw-path-modal="<?php echo esc_attr($track); ?>" hidden>
            <div class="hw-prog-path-modal__backdrop" data-hw-path-close tabindex="-1"></div>
            <div
                class="hw-prog-path-modal__card"
                role="dialog"
                aria-modal="true"
                aria-labelledby="<?php echo esc_attr($title_id); ?>"
                id="<?php echo esc_attr($modal_id); ?>"
            >
                <header class="hw-prog-path-modal__head">
                    <div class="hw-prog-path-modal__head-copy">
                        <p class="hw-prog-path-modal__kicker"><?php echo esc_html($label); ?></p>
                        <h2 id="<?php echo esc_attr($title_id); ?>" class="hw-prog-path-modal__title"><?php echo esc_html((string) ($tier['name'] ?? $label)); ?></h2>
                        <p class="hw-prog-path-modal__meta">
                            <?php echo esc_html(number_format_i18n($xp) . ' XP'); ?>
                            <?php if (!empty($tier['next']) && (string) $tier['next'] !== '—') : ?>
                                <span aria-hidden="true"> · </span>
                                <?php echo esc_html(sprintf(__('Next: %s', 'default'), (string) $tier['next'])); ?>
                            <?php endif; ?>
                            <?php if ((int) $streak > 0) : ?>
                                <span aria-hidden="true"> · </span>
                                <?php
                                echo esc_html($is_author
                                    ? sprintf(_n('%d publish week', '%d publish weeks', (int) $streak, 'default'), (int) $streak)
                                    : sprintf(_n('%d-day streak', '%d-day streak', (int) $streak, 'default'), (int) $streak));
                                ?>
                            <?php endif; ?>
                        </p>
                    </div>
                    <button type="button" class="hw-prog-path-modal__close" data-hw-path-close aria-label="<?php esc_attr_e('Close path', 'default'); ?>">×</button>
                </header>
                <div class="hw-prog-path-modal__xp" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) (int) $pct); ?>">
                    <span style="width: <?php echo esc_attr((string) $pct); ?>%;"></span>
                </div>
                <?php if ($defs) : ?>
                    <ol class="hw-prog-path-modal__ranks" aria-label="<?php esc_attr_e('Rank ladder', 'default'); ?>">
                        <?php
                        $passed_current = false;
                        $preview_index = 0;
                        foreach ($defs as $i => $def) :
                            $slug = sanitize_key((string) ($def['slug'] ?? ''));
                            $is_current = $slug !== '' && $slug === $current_slug;
                            if ($is_current) {
                                $passed_current = true;
                                $state = 'is-current';
                                $preview_index = (int) $i;
                            } elseif (!$passed_current) {
                                $state = 'is-earned';
                            } else {
                                $state = 'is-locked';
                            }
                            $xp_min = (int) ($def['xp_min'] ?? 0);
                            $xp_max = (int) ($def['xp_max'] ?? 0);
                            $xp_span = $xp_max >= 999999
                                ? sprintf(__('%s+ XP', 'default'), number_format_i18n($xp_min))
                                : sprintf(
                                    /* translators: 1: min xp, 2: max xp */
                                    __('%1$s–%2$s XP', 'default'),
                                    number_format_i18n($xp_min),
                                    number_format_i18n($xp_max)
                                );
                            $status_label = $state === 'is-current'
                                ? __('Current rank', 'default')
                                : ($state === 'is-earned' ? __('Completed', 'default') : __('Locked — preview', 'default'));
                            ?>
                            <li class="hw-prog-path-modal__rank <?php echo esc_attr($state); ?>">
                                <button
                                    type="button"
                                    class="hw-prog-path-modal__rank-btn"
                                    data-hw-path-rank
                                    data-rank-slug="<?php echo esc_attr($slug); ?>"
                                    data-rank-name="<?php echo esc_attr((string) ($def['name'] ?? '')); ?>"
                                    data-rank-blurb="<?php echo esc_attr((string) ($def['blurb'] ?? '')); ?>"
                                    data-rank-next="<?php echo esc_attr((string) ($def['next'] ?? '')); ?>"
                                    data-rank-xp="<?php echo esc_attr($xp_span); ?>"
                                    data-rank-status="<?php echo esc_attr($status_label); ?>"
                                    data-rank-state="<?php echo esc_attr($state); ?>"
                                    aria-pressed="<?php echo $is_current ? 'true' : 'false'; ?>"
                                >
                                    <span class="hw-prog-path-modal__rank-name"><?php echo esc_html((string) ($def['name'] ?? '')); ?></span>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                    <?php
                    $preview_def = $defs[$preview_index] ?? $defs[0];
                    $preview_slug = sanitize_key((string) ($preview_def['slug'] ?? ''));
                    $preview_state = ($preview_slug !== '' && $preview_slug === $current_slug)
                        ? 'is-current'
                        : 'is-earned';
                    $preview_status = $preview_state === 'is-current'
                        ? __('Current rank', 'default')
                        : __('Completed', 'default');
                    $preview_xp_min = (int) ($preview_def['xp_min'] ?? 0);
                    $preview_xp_max = (int) ($preview_def['xp_max'] ?? 0);
                    $preview_xp = $preview_xp_max >= 999999
                        ? sprintf(__('%s+ XP', 'default'), number_format_i18n($preview_xp_min))
                        : sprintf(
                            __('%1$s–%2$s XP', 'default'),
                            number_format_i18n($preview_xp_min),
                            number_format_i18n($preview_xp_max)
                        );
                    ?>
                    <div class="hw-prog-path-modal__rank-preview" data-hw-path-rank-preview data-state="<?php echo esc_attr($preview_state); ?>">
                        <p class="hw-prog-path-modal__rank-preview-kicker" data-rank-preview-status><?php echo esc_html($preview_status); ?></p>
                        <h3 class="hw-prog-path-modal__rank-preview-name" data-rank-preview-name><?php echo esc_html((string) ($preview_def['name'] ?? '')); ?></h3>
                        <p class="hw-prog-path-modal__rank-preview-xp" data-rank-preview-xp><?php echo esc_html($preview_xp); ?></p>
                        <p class="hw-prog-path-modal__rank-preview-blurb" data-rank-preview-blurb><?php echo esc_html((string) ($preview_def['blurb'] ?? '')); ?></p>
                        <p class="hw-prog-path-modal__rank-preview-next" data-rank-preview-next>
                            <?php
                            $next = (string) ($preview_def['next'] ?? '');
                            if ($next !== '' && $next !== '—') {
                                echo esc_html(sprintf(__('Leads to %s', 'default'), $next));
                            }
                            ?>
                        </p>
                    </div>
                <?php endif; ?>
                <p class="hw-prog-path-modal__counts">
                    <?php
                    echo esc_html(sprintf(
                        /* translators: 1: in progress, 2: unlocked, 3: locked */
                        __('In progress %1$d · Unlocked %2$d · Locked %3$d', 'default'),
                        $in_count,
                        $earned_count,
                        $locked_count
                    ));
                    ?>
                </p>
                <div class="hw-prog-path-modal__body">
                    <?php
                    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- hw_progression_render_badge_lane() escapes all dynamic values internally.
                    echo hw_progression_render_badge_lane(
                        __('In progress', 'default'),
                        __('Closest badge upgrades on this path.', 'default'),
                        $parts['in_progress'],
                        'hw-prog-lane--active'
                    );
                    echo hw_progression_render_badge_lane(
                        __('Unlocked', 'default'),
                        __('Tiers you have earned.', 'default'),
                        $parts['earned'],
                        'hw-prog-lane--earned'
                    );
                    echo hw_progression_render_badge_lane(
                        __('Locked', 'default'),
                        __('Not started yet.', 'default'),
                        $parts['locked'],
                        'hw-prog-lane--locked'
                    );
                    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
                    if ($in_count + $earned_count + $locked_count === 0) {
                        echo '<p class="hw-prog-hint">' . esc_html__('Badges unlock as you read, write, and engage.', 'default') . '</p>';
                    }
                    ?>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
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
    function hw_progression_render_seal($track, array $tier, $streak = 0, $active = true, $clickable = false) {
        $is_author = $track === 'author';
        $label = $is_author ? __('Emberwright', 'default') : __('Wanderer', 'default');
        $icon = $is_author ? 'quill' : 'compass';
        $xp = (int) ($tier['xp'] ?? 0);
        $pct = hw_progression_seal_pct($tier);
        $name = (string) ($tier['name'] ?? '');
        $streak = (int) $streak;
        $tag = $clickable ? 'button' : 'article';
        $open_attr = $clickable
            ? ' type="button" data-hw-path-open="' . esc_attr($track) . '" aria-haspopup="dialog" aria-controls="hw-prog-path-' . esc_attr($track) . '"'
            : '';
        ob_start();
        ?>
        <<?php echo tag_escape($tag); ?> class="hw-prog-seal hw-prog-seal--<?php echo esc_attr($track); ?><?php echo $active ? ' is-active' : ' is-muted'; ?><?php echo $clickable ? ' is-control' : ''; ?>" data-track="<?php echo esc_attr($track); ?>"<?php echo $open_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
            <div class="hw-prog-seal__ring-wrap" aria-hidden="true">
                <div class="hw-prog-seal__ring" style="--hw-prog-pct: <?php echo esc_attr((string) $pct); ?>">
                    <span class="hw-prog-seal__ring-fill"></span>
                    <span class="hw-prog-seal__core">
                        <?php echo hw_progression_render_faceted_seal($is_author ? 'laurel_finished_work' : 'reader_chapters', $is_author ? 'oct' : 'circle', $is_author ? 3 : 2, false, 64); // phpcs:ignore ?>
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
                <?php if ($clickable) : ?>
                    <p class="hw-prog-seal__open"><?php esc_html_e('View ranks & badges', 'default'); ?></p>
                <?php endif; ?>
            </div>
        </<?php echo tag_escape($tag); ?>>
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
        $catalog = function_exists('hw_progression_badge_catalog') ? hw_progression_badge_catalog() : [];
        $shape = (string) ($row['shape'] ?? ($catalog[$family]['shape'] ?? 'circle'));
        $classes = ['hw-prog-medal', 'hw-prog-medal--a1'];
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
        <article class="<?php echo esc_attr(implode(' ', $classes)); ?>" data-family="<?php echo esc_attr($family); ?>" data-tier="<?php echo esc_attr((string) $tier); ?>" data-shape="<?php echo esc_attr($shape); ?>">
            <div class="hw-prog-medal__seal-wrap" aria-hidden="true">
                <?php echo hw_progression_render_faceted_seal($family, $shape, $tier > 0 ? $tier : 1, $locked, $compact ? 64 : 78); // phpcs:ignore ?>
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
        if (!$rows) {
            return '<p class="hw-prog-hint">' . esc_html__('Badges unlock as you read, write, and engage.', 'default') . '</p>';
        }
        $parts = hw_progression_partition_badge_rows($rows);
        ob_start();
        if ($caption !== '') {
            echo '<h3 class="hw-prog-wall-caption">' . esc_html($caption) . '</h3>';
        }
        echo '<div class="hw-prog-journey-lanes">';
        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- hw_progression_render_badge_lane() escapes all dynamic values internally.
        echo hw_progression_render_badge_lane(
            __('In progress', 'default'),
            __('Closest upgrades — progress bars show your next metal.', 'default'),
            $parts['in_progress'],
            'hw-prog-lane--active'
        );
        echo hw_progression_render_badge_lane(
            __('Earned', 'default'),
            __('Unlocked tiers you can feature on your profile.', 'default'),
            $parts['earned'],
            'hw-prog-lane--earned'
        );
        echo hw_progression_render_badge_lane(
            __('Not started', 'default'),
            __('New lanes waiting for your first milestone.', 'default'),
            $parts['locked'],
            'hw-prog-lane--locked'
        );
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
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
                <h3><?php esc_html_e('Community Trust', 'default'); ?></h3>
            </div>
            <p class="hw-prog-trust__score"><?php echo esc_html(number_format_i18n((int) $trust)); ?></p>
            <p class="hw-prog-trust__hint"><?php esc_html_e('Review weighting signal — not XP or dedication.', 'default'); ?></p>
        </section>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_progression_render_wisp_reward')) {
    /**
     * Render a quest Wisp reward readout with HearthWrite's canonical Wisp icon and label.
     *
     * @param int $amount
     * @return string
     */
    function hw_progression_render_wisp_reward($amount) {
        $amount = max(0, (int) $amount);
        $unit = function_exists('hw_wisps_label')
            ? hw_wisps_label($amount !== 1)
            : _n('Wisp', 'Wisps', $amount, 'default');
        $icon = function_exists('hw_currency_icon_svg')
            ? hw_currency_icon_svg('wisp', 'hw-prog-quest__wisp-icon')
            : '';
        return '<span class="hw-prog-quest__xp">'
            . $icon
            . '<span class="hw-prog-quest__xp-val">'
            . esc_html(sprintf(__('+%1$d %2$s', 'default'), $amount, $unit))
            . '</span>'
            . '</span>';
    }
}

if (!function_exists('hw_progression_render_quest_panel')) {
    /**
     * Render Daily & Weekly Jobs panel (inline on Profile or slide-over drawer on Library/Studio).
     *
     * @param array<string,mixed> $quests
     * @param array<string,mixed> $opts   Optional: ['context' => 'inline'|'drawer']
     */
    function hw_progression_render_quest_panel(array $quests, array $opts = []) {
        if (empty($quests['daily']) && empty($quests['weekly'])) {
            return '';
        }
        $is_drawer = in_array(($opts['context'] ?? 'inline'), ['drawer', 'modal'], true);
        $uid = get_current_user_id();
        $reader_cap = function_exists('hw_progression_daily_remaining') ? hw_progression_daily_remaining($uid, 'reader') : null;
        $author_cap = function_exists('hw_progression_daily_remaining') ? hw_progression_daily_remaining($uid, 'author') : null;
        $summary = hw_progression_quest_completion_summary($quests);
        $d_pct = $summary['daily_total'] > 0 ? (int) round(100 * $summary['daily_done'] / $summary['daily_total']) : 0;
        $w_pct = $summary['weekly_total'] > 0 ? (int) round(100 * $summary['weekly_done'] / $summary['weekly_total']) : 0;
        $d_secs = (int) ($quests['daily_reset_secs'] ?? 0);
        $w_secs = (int) ($quests['weekly_reset_secs'] ?? 0);
        $chest = isset($quests['weekly_chest']) && is_array($quests['weekly_chest']) ? $quests['weekly_chest'] : null;
        $wisp_plural = function_exists('hw_wisps_label') ? hw_wisps_label(true) : __('Wisps', 'default');
        $check_svg = '<svg viewBox="0 0 12 12" width="11" height="11" aria-hidden="true" focusable="false"><path d="M2.2 6.3L4.8 8.9 9.8 3.4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        ob_start();
        ?>
        <section class="hw-prog-aside-card hw-prog-quests<?php echo $is_drawer ? ' hw-prog-quests--drawer' : ''; ?>" data-hw-quest-card>
            <div class="hw-prog-quest-group hw-prog-quest-group--daily">
                <div class="hw-prog-aside-card__head">
                    <div class="hw-prog-quest-group__title-wrap">
                        <?php if (!$is_drawer) : ?>
                            <?php echo hw_progression_render_icon('chart'); // phpcs:ignore ?>
                        <?php endif; ?>
                        <h3><?php echo $is_drawer ? esc_html__('Daily Jobs', 'default') : esc_html__("Today's Jobs", 'default'); ?></h3>
                        <span class="hw-prog-quest-group__count<?php echo ($summary['daily_total'] > 0 && $summary['daily_done'] >= $summary['daily_total']) ? ' is-complete' : ''; ?>">
                            <?php echo esc_html($summary['daily_done'] . '/' . $summary['daily_total']); ?>
                        </span>
                    </div>
                    <span class="hw-prog-quests__reset"<?php echo $d_secs > 0 ? ' data-hw-quest-reset-secs="' . esc_attr((string) $d_secs) . '"' : ''; ?>><?php echo esc_html(hw_progression_quest_reset_label('daily')); ?></span>
                </div>
                <div class="hw-prog-quest-bar" role="progressbar" aria-label="<?php esc_attr_e('Daily jobs progress', 'default'); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) $d_pct); ?>"><span style="width:<?php echo esc_attr((string) $d_pct); ?>%"></span></div>
                <?php if (is_array($reader_cap)) : ?>
                    <p class="hw-prog-cap" role="status"><?php echo esc_html(sprintf(__('Wanderer XP today: %1$d / %2$d left', 'default'), (int) $reader_cap['remaining'], (int) $reader_cap['cap'])); ?></p>
                <?php endif; ?>
                <ul class="hw-prog-quest-list">
                    <?php foreach ($quests['daily'] as $q) :
                        $reward_amt = (int) ($q['wisps'] ?? $q['xp'] ?? 0);
                        $is_done = !empty($q['done']);
                        ?>
                        <li class="hw-prog-quest<?php echo $is_done ? ' is-done' : ''; ?>">
                            <span class="hw-prog-quest__check" aria-hidden="true"><?php echo $is_done ? $check_svg : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <span class="hw-prog-quest__label"><?php echo esc_html((string) $q['label']); ?></span>
                            <?php echo hw_progression_render_wisp_reward($reward_amt); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php if (!empty($quests['weekly'])) : ?>
                <div class="hw-prog-quest-group hw-prog-quest-group--weekly hw-prog-quests__weekly">
                    <div class="hw-prog-aside-card__subhead">
                        <div class="hw-prog-quest-group__title-wrap">
                            <h4><?php esc_html_e('Weekly Jobs', 'default'); ?></h4>
                            <span class="hw-prog-quest-group__count<?php echo ($summary['weekly_total'] > 0 && $summary['weekly_done'] >= $summary['weekly_total']) ? ' is-complete' : ''; ?>">
                                <?php echo esc_html($summary['weekly_done'] . '/' . $summary['weekly_total']); ?>
                            </span>
                        </div>
                        <span class="hw-prog-quests__reset"<?php echo $w_secs > 0 ? ' data-hw-quest-reset-secs="' . esc_attr((string) $w_secs) . '"' : ''; ?>><?php echo esc_html(hw_progression_quest_reset_label('weekly')); ?></span>
                    </div>
                    <div class="hw-prog-quest-bar" role="progressbar" aria-label="<?php esc_attr_e('Weekly jobs progress', 'default'); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) $w_pct); ?>"><span style="width:<?php echo esc_attr((string) $w_pct); ?>%"></span></div>
                    <?php if (is_array($author_cap) && (($quests['role'] ?? '') === 'author' || (int) ($author_cap['earned'] ?? 0) > 0)) : ?>
                        <p class="hw-prog-cap hw-prog-cap--author" role="status"><?php echo esc_html(sprintf(__('Emberwright XP today: %1$d / %2$d left', 'default'), (int) $author_cap['remaining'], (int) $author_cap['cap'])); ?></p>
                    <?php endif; ?>
                    <ul class="hw-prog-quest-list">
                        <?php foreach ($quests['weekly'] as $q) :
                            $reward_amt = (int) ($q['wisps'] ?? $q['xp'] ?? 0);
                            $is_done = !empty($q['done']);
                            ?>
                            <li class="hw-prog-quest<?php echo $is_done ? ' is-done' : ''; ?>">
                                <span class="hw-prog-quest__check" aria-hidden="true"><?php echo $is_done ? $check_svg : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <span class="hw-prog-quest__label"><?php echo esc_html((string) $q['label']); ?></span>
                                <?php echo hw_progression_render_wisp_reward($reward_amt); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($chest) :
                        $wisp_reward = (int) ($chest['reward_wisps'] ?? 75);
                        $is_claimed = !empty($chest['claimed']);
                        $is_eligible = !empty($chest['eligible']);
                        $chest_icon = function_exists('hw_currency_icon_svg') ? hw_currency_icon_svg('wisp', 'hw-prog-quest-chest__wisp') : '';
                        ?>
                        <div class="hw-prog-quest-chest<?php echo $is_claimed ? ' is-claimed' : ''; ?><?php echo $is_eligible ? ' is-eligible' : ''; ?>" data-hw-weekly-chest>
                            <div class="hw-prog-quest-chest__row">
                                <div class="hw-prog-quest-chest__copy">
                                    <span class="hw-prog-quest-chest__title">
                                        <span><?php esc_html_e('Weekly Chest', 'default'); ?></span>
                                        <span class="hw-prog-quest-chest__reward">
                                            <?php echo $chest_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                            <span><?php echo esc_html(sprintf(__('+%1$d %2$s', 'default'), $wisp_reward, $wisp_plural)); ?></span>
                                        </span>
                                    </span>
                                    <span class="hw-prog-quest-chest__desc">
                                        <?php
                                        echo $is_claimed
                                            ? esc_html__('Collected for this week.', 'default')
                                            : ($is_eligible
                                                ? esc_html__('All weekly jobs finished — ready to claim.', 'default')
                                                : esc_html__('Finish all weekly jobs to unlock.', 'default'));
                                        ?>
                                    </span>
                                </div>
                                <?php if ($is_claimed) : ?>
                                    <button type="button" class="hw-prog-quest-chest__btn is-claimed" disabled><?php esc_html_e('Claimed ✓', 'default'); ?></button>
                                <?php elseif ($is_eligible) : ?>
                                    <button type="button" class="hw-prog-quest-chest__btn" data-hw-claim-weekly-chest><?php echo esc_html(sprintf(__('Claim +%1$d %2$s', 'default'), $wisp_reward, $wisp_plural)); ?></button>
                                <?php else : ?>
                                    <span class="hw-prog-quest-chest__progress"><?php echo esc_html($summary['weekly_done'] . '/' . $summary['weekly_total']); ?></span>
                                <?php endif; ?>
                            </div>
                            <p class="hw-prog-quest-chest__msg" data-hw-weekly-chest-msg hidden aria-live="polite"></p>
                        </div>
                    <?php endif; ?>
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

if (!function_exists('hw_progression_render_paths_locked')) {
    function hw_progression_render_paths_locked($user_id) {
        $user_id = absint($user_id);
        $need = (int) apply_filters('hw_progression_paths_unlock_chapters', HW_PROGRESSION_PATHS_UNLOCK_CHAPTERS, $user_id);
        $nonce = wp_create_nonce('hw_story_nonce');
        ob_start();
        ?>
        <section class="hw-prog-locked" data-hw-prog-locked data-nonce="<?php echo esc_attr($nonce); ?>">
            <h2><?php esc_html_e('Hearth Paths', 'default'); ?></h2>
            <p><?php
                echo esc_html(sprintf(
                    /* translators: %d: chapter count */
                    __('Finish %d chapters (or publish a story) to unlock Wanderer & Emberwright seals — or enable them now.', 'default'),
                    max(1, $need)
                ));
            ?></p>
            <button type="button" class="hw-home-btn hw-home-btn-small" data-hw-rpg-opt-in><?php esc_html_e('Enable Hearth Paths', 'default'); ?></button>
            <?php if (function_exists('hw_embers_render_wallet_card')) : ?>
                <div class="hw-prog-locked__wallet">
                    <?php echo hw_embers_render_wallet_card($user_id, true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            <?php endif; ?>
            <script>
            (function () {
              var root = document.querySelector('[data-hw-prog-locked]');
              if (!root) return;
              var btn = root.querySelector('[data-hw-rpg-opt-in]');
              if (!btn) return;
              btn.addEventListener('click', function () {
                var fd = new FormData();
                fd.append('action', 'hw_progression_opt_in');
                fd.append('nonce', root.getAttribute('data-nonce') || '');
                fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, { method: 'POST', credentials: 'same-origin', body: fd })
                  .then(function (r) { return r.json(); })
                  .then(function (j) {
                    if (j && j.success) { window.location.reload(); }
                  });
              });
            })();
            </script>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_progression_render_streak_freezes_card')) {
    /**
     * Read-only streak freeze bank & optional purchase card for the profile owner.
     *
     * @param int             $user_id
     * @param 'read'|'write'  $kind
     * @return mixed
     */
    function hw_progression_render_streak_freezes_card($user_id, $kind = 'read') {
        if (!function_exists('hw_streak_get_status')) {
            return '';
        }
        $user_id = absint($user_id);
        $kind = $kind === 'write' ? 'write' : 'read';
        $st = hw_streak_get_status($user_id, $kind);
        $freezes = (int) ($st['freezes'] ?? 0);
        $max = (int) ($st['max_freezes'] ?? 2);
        $next_grace = (int) ($st['next_grace_in'] ?? 7);
        $can_buy = !empty($st['can_buy_freeze']);
        $prices = (array) ($st['next_prices'] ?? []);
        $w_price = isset($prices['wisps']) ? (int) $prices['wisps'] : null;
        $e_price = isset($prices['embers']) ? (int) $prices['embers'] : null;
        $nonce = wp_create_nonce('hw_progression_nonce');
        ob_start();
        ?>
        <section class="hw-prog-aside-card hw-prog-freezes" data-hw-streak-freezes data-kind="<?php echo esc_attr($kind); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
            <div class="hw-prog-aside-card__head">
                <span class="hw-prog-aside-card__icon" aria-hidden="true"><?php echo hw_progression_render_icon('fire'); // phpcs:ignore ?></span>
                <h4><?php echo esc_html($kind === 'write' ? __('Writing Freezes', 'default') : __('Reading Freezes', 'default')); ?></h4>
            </div>
            <p class="hw-prog-freezes__count" data-hw-freeze-count>
                <?php
                echo esc_html(sprintf(
                    /* translators: 1: banked freezes, 2: max freezes */
                    __('%1$d / %2$d banked', 'default'),
                    $freezes,
                    $max
                ));
                ?>
            </p>
            <p class="hw-prog-freezes__meta">
                <?php
                echo esc_html(sprintf(
                    /* translators: %d: days until next earned grace */
                    __('Next grace: %dd', 'default'),
                    $next_grace
                ));
                ?>
            </p>
            <?php if ($can_buy && ($w_price !== null || $e_price !== null)) : ?>
                <div class="hw-prog-freezes__actions">
                    <?php if ($w_price !== null) : ?>
                        <button type="button" class="hw-prog-freezes__btn" data-hw-buy-freeze="wisps">
                            <?php echo esc_html(sprintf(__('%d Wisps', 'default'), $w_price)); ?>
                        </button>
                    <?php endif; ?>
                    <?php if ($e_price !== null) : ?>
                        <button type="button" class="hw-prog-freezes__btn hw-prog-freezes__btn--embers" data-hw-buy-freeze="embers">
                            <?php echo esc_html(sprintf(__('%d Embers', 'default'), $e_price)); ?>
                        </button>
                    <?php endif; ?>
                </div>
                <p class="hw-prog-freezes__msg" data-hw-freeze-msg aria-live="polite"></p>
                <script>
                (function () {
                  document.querySelectorAll('[data-hw-streak-freezes]').forEach(function (root) {
                    if (root.dataset.bound) return;
                    root.dataset.bound = '1';
                    root.addEventListener('click', function (ev) {
                      var btn = ev.target && ev.target.closest('[data-hw-buy-freeze]');
                      if (!btn || btn.disabled) return;
                      var msg = root.querySelector('[data-hw-freeze-msg]');
                      btn.disabled = true;
                      var fd = new FormData();
                      fd.append('action', 'hw_streak_buy_freeze');
                      fd.append('kind', root.getAttribute('data-kind') || 'read');
                      fd.append('currency', btn.getAttribute('data-hw-buy-freeze') || 'wisps');
                      fd.append('nonce', root.getAttribute('data-nonce') || '');
                      fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, { method: 'POST', credentials: 'same-origin', body: fd })
                        .then(function (r) { return r.json(); })
                        .then(function (j) {
                          if (j && j.success) { window.location.reload(); return; }
                          btn.disabled = false;
                          if (msg) msg.textContent = (j && j.data && j.data.message) ? j.data.message : 'Unable to bank freeze.';
                        })
                        .catch(function () { btn.disabled = false; if (msg) msg.textContent = 'Network error.'; });
                    });
                  });
                })();
                </script>
            <?php endif; ?>
        </section>
        <?php
        return (string) ob_get_clean();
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
        $user_id = absint($args['user_id'] ?? get_current_user_id());
        $reader_tier = (array) ($args['reader_tier'] ?? []);
        $author_tier = (array) ($args['author_tier'] ?? []);
        $reader_streak = (int) ($args['reader_streak'] ?? 0);
        $author_streak = (int) ($args['author_streak'] ?? 0);
        $reader_badges = (array) ($args['reader_badges'] ?? []);
        $author_badges = (array) ($args['author_badges'] ?? []);
        $commons_trust = (int) ($args['commons_trust'] ?? 0);
        $quests = isset($args['quests']) && is_array($args['quests']) ? $args['quests'] : null;

        if ($is_self && function_exists('hw_progression_paths_unlocked') && !hw_progression_paths_unlocked($user_id)) {
            return hw_progression_render_paths_locked($user_id);
        }

        ob_start();
        ?>
        <div class="hw-prog-progress hw-prog-progress--balanced">
            <div class="hw-prog-progress__main">
                <div class="hw-prog-seals-row hw-prog-seals-row--solo">
                    <?php
                    if ($is_author_view) {
                        echo hw_progression_render_seal('author', $author_tier, $author_streak, true, true); // phpcs:ignore
                    } else {
                        echo hw_progression_render_seal('reader', $reader_tier, $reader_streak, true, true); // phpcs:ignore
                    }
                    ?>
                </div>
                <?php
                if ($is_author_view) {
                    echo hw_progression_render_path_modal('author', $author_tier, $author_streak, $author_badges); // phpcs:ignore
                } else {
                    echo hw_progression_render_path_modal('reader', $reader_tier, $reader_streak, $reader_badges); // phpcs:ignore
                }
                ?>
            </div>
            <div class="hw-prog-progress__quests">
                <?php if ($is_self && $quests) : ?>
                    <?php echo hw_progression_render_quest_panel($quests); // phpcs:ignore ?>
                <?php endif; ?>
            </div>
            <aside class="hw-prog-progress__aside">
                <?php echo hw_progression_render_trust_aside($commons_trust); // phpcs:ignore ?>
                <?php if ($is_self && function_exists('hw_progression_render_streak_freezes_card')) : ?>
                    <?php echo hw_progression_render_streak_freezes_card($user_id, $is_author_view ? 'write' : 'read'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php endif; ?>
                <?php if ($is_self && function_exists('hw_embers_render_wallet_card')) : ?>
                    <?php echo hw_embers_render_wallet_card($user_id, true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php endif; ?>
            </aside>
        </div>
        <?php
        return ob_get_clean();
    }
}
