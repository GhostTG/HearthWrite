<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_qb_d2_tax_seal')) {
    /**
     * Render a Gamification v5 Satin-Heirloom 3D SVG seal for a job-board taxonomy.
     */
    function hw_qb_d2_tax_seal(string $tax, int $size = 34): string {
        if (!function_exists('hw_progression_render_faceted_seal')) {
            return '';
        }
        $tax = sanitize_key($tax);
        $map = [
            'reader' => ['reader_chapters', 'circle', 2],
            'author' => ['author_prompts', 'hex', 3],
            'community' => ['reader_community', 'circle', 2],
            'feedback' => ['reader_reviewer', 'circle', 3],
            'discovery' => ['reader_explorer', 'circle', 2],
            'competition' => ['author_writing_streak', 'oct', 4],
        ];
        $spec = $map[$tax] ?? ['reader_community', 'circle', 2];
        return hw_progression_render_faceted_seal($spec[0], $spec[1], $spec[2], false, $size);
    }
}

if (!function_exists('hw_qb_d2_tax_icon')) {
    /**
     * Render a crisp Gamification v2+ inline stroke motif for compact taxonomy chips.
     */
    function hw_qb_d2_tax_icon(string $tax): string {
        if (!function_exists('hw_progression_render_icon')) {
            return '';
        }
        $tax = sanitize_key($tax);
        $map = [
            'reader' => 'book',
            'author' => 'quill',
            'community' => 'chat',
            'feedback' => 'star',
            'discovery' => 'compass',
            'competition' => 'trophy',
        ];
        return hw_progression_render_icon($map[$tax] ?? 'campfire');
    }
}

if (!function_exists('hw_qb_d2_official_seal')) {
    function hw_qb_d2_official_seal(int $size = 28): string {
        if (function_exists('hw_progression_render_faceted_seal')) {
            return hw_progression_render_faceted_seal('reader_reviewer', 'oct', 3, false, $size);
        }
        return '';
    }
}

if (!function_exists('hw_qb_d2_arrow')) {
    function hw_qb_d2_arrow(): string {
        return '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"/></svg>';
    }
}

if (!function_exists('hw_qb_d2_cover')) {
    function hw_qb_d2_cover(int $story_id, string $class): string {
        $story_id = (int) $story_id;
        $url = '';
        if ($story_id > 0 && function_exists('hw_library_story_book')) {
            $book = hw_library_story_book($story_id);
            $url = (string) ($book['cover'] ?? '');
        }
        if ($url === '' && $story_id > 0) {
            $aid = (int) get_post_thumbnail_id($story_id);
            if ($aid > 0) {
                $url = (string) (wp_get_attachment_image_url($aid, 'medium') ?: '');
            }
        }
        if ($url === '') {
            return '<div class="' . esc_attr($class) . '"></div>';
        }
        return '<div class="' . esc_attr($class) . '"><img src="' . esc_url($url) . '" alt=""></div>';
    }
}

if (!function_exists('hw_qb_d2_amt')) {
    /**
     * @param array<string, mixed> $row
     */
    function hw_qb_d2_amt(array $row): string {
        $wisps = function_exists('hw_calling_reward_wisps') ? (int) hw_calling_reward_wisps($row) : 0;
        if ($wisps > 0) {
            return '<span class="jb-amt wisp">' . esc_html((string) $wisps) . '<small>' . esc_html__('Wisps', 'default') . '</small></span>';
        }
        $coins = (int) ($row['coins'] ?? $row['reward_coins'] ?? 0);
        $unit = function_exists('hw_quest_board_currency_label') ? hw_quest_board_currency_label(true) : __('Embers', 'default');
        return '<span class="jb-amt">' . esc_html(number_format_i18n($coins)) . '<small>' . esc_html($unit) . '</small></span>';
    }
}

if (!function_exists('hw_qb_d2_state')) {
    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $maps
     */
    function hw_qb_d2_state(array $row, array $maps): string {
        $key = (string) ($row['key'] ?? '');
        if ($key !== '' && isset($maps['verified_today'][$key])) {
            return 'done';
        }
        if ($key !== '' && isset($maps['active'][$key])) {
            return 'claimed';
        }
        return 'open';
    }
}

if (!function_exists('hw_qb_d2_claim')) {
    /**
     * @param array<string, mixed> $row
     */
    function hw_qb_d2_claim(array $row, string $state, bool $primary = false): string {
        $key = (string) ($row['key'] ?? '');
        $class = 'cbtn' . ($primary ? ' pri' : '');
        if ($state === 'claimed') {
            return '<a class="' . esc_attr($class) . '" href="' . esc_url(hw_quest_board_url(['calling' => $key])) . '">' . esc_html__('Continue', 'default') . '</a>';
        }
        if ($state === 'done') {
            return '<span class="cbtn is-done">' . esc_html__('Done', 'default') . '</span>';
        }
        if (!empty($row['calling_id'])) {
            return '<button type="button" class="' . esc_attr($class) . '" data-hw-qb-claim-peer data-calling-id="' . esc_attr((string) (int) $row['calling_id']) . '">' . esc_html__('Claim', 'default') . '</button>';
        }
        return '<button type="button" class="' . esc_attr($class) . '" data-hw-qb-claim data-calling-key="' . esc_attr($key) . '">' . esc_html__('Claim', 'default') . '</button>';
    }
}

if (!function_exists('hw_qb_d2_slots')) {
    /**
     * @param array<string, mixed> $row
     */
    function hw_qb_d2_slots(array $row): string {
        if (empty($row['slots'])) {
            return __('Open', 'default');
        }
        $filled = (int) ($row['slots_filled'] ?? 0);
        $total = (int) $row['slots'];
        $left = max(0, $total - $filled);
        if ($left === 1) {
            return __('1 left', 'default');
        }
        if ($filled === 0) {
            return __('Open', 'default');
        }
        return sprintf(
            /* translators: 1: filled slots, 2: total slots */
            __('%1$d of %2$d', 'default'),
            $filled,
            $total
        );
    }
}

if (!function_exists('hw_qb_d2_reset')) {
    function hw_qb_d2_reset(): string {
        $now = new DateTimeImmutable('now', wp_timezone());
        $end = $now->modify('tomorrow')->setTime(0, 0);
        $sec = max(0, $end->getTimestamp() - $now->getTimestamp());
        return sprintf('%dh %dm', intdiv($sec, 3600), intdiv($sec % 3600, 60));
    }
}

if (!function_exists('hw_quest_board_render_official_tonight')) {
    /**
     * @param array<int, array<string, mixed>> $catalog
     * @param array<string, mixed> $maps
     */
    function hw_quest_board_render_official_tonight(array $catalog, array $maps, string $progress_url): string {
        $rows = [];
        foreach ($catalog as $row) {
            if (empty($row['official']) && (string) ($row['source'] ?? '') !== 'platform') {
                continue;
            }
            $rows[] = $row;
            if (count($rows) >= 4) {
                break;
            }
        }
        $claimed = 0;
        $next = null;
        $next_state = 'open';
        foreach ($rows as $row) {
            $state = hw_qb_d2_state($row, $maps);
            if ($state === 'done') {
                $claimed++;
            } elseif ($next === null) {
                $next = $row;
                $next_state = $state;
            }
        }
        ob_start();
        ?>
        <div class="jd5-right">
            <header class="csh">
                <h2 class="cst"><?php echo esc_html__("Tonight's Official", 'default'); ?></h2>
                <div class="cshr">
                    <a class="clay-pill section-link" href="<?php echo esc_url($progress_url); ?>"><?php echo esc_html__('All official', 'default'); ?><?php echo hw_qb_d2_arrow(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
                </div>
            </header>
            <div class="md-well jd5-off">
                <div class="jd5-top">
                    <span class="clay-pill lib-total"><?php echo hw_quest_board_icon('clock', 'hw-qb__icon'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html__('Resets in', 'default'); ?> <b><?php echo esc_html(hw_qb_d2_reset()); ?></b></span>
                    <span class="jd5-cnt"><b><?php echo esc_html((string) $claimed); ?></b> <?php echo esc_html(sprintf(
                        /* translators: total official jobs shown */
                        __('of %d claimed', 'default'),
                        max(1, count($rows))
                    )); ?></span>
                </div>
                <?php if (!$rows) : ?>
                    <p class="jd5-empty"><?php echo esc_html__('No official jobs listed yet.', 'default'); ?></p>
                <?php else : ?>
                    <div class="jd5-pips">
                        <?php
                        $ready_used = false;
                        foreach ($rows as $row) :
                            $state = hw_qb_d2_state($row, $maps);
                            $pip = 'doing';
                            if ($state === 'done') {
                                $pip = 'claimed';
                            } elseif (!$ready_used) {
                                $pip = 'ready';
                                $ready_used = true;
                            }
                            $tax = (string) ($row['taxonomy'] ?? '');
                            ?>
                            <span class="jd5-pip <?php echo esc_attr($pip); ?>" title="<?php echo esc_attr((string) ($row['title'] ?? '')); ?>"><span class="jt-med"><?php echo hw_qb_d2_tax_seal($tax, 28); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span></span>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($next) :
                        $wisps = function_exists('hw_calling_reward_wisps') ? (int) hw_calling_reward_wisps($next) : 0;
                        $tax = (string) ($next['taxonomy'] ?? '');
                        $tax_label = $tax !== '' ? ucfirst($tax) : __('Official', 'default');
                        ?>
                        <div class="jd5-next">
                            <div>
                                <div class="pc-kick"><?php echo esc_html($next_state === 'claimed' ? __('In progress', 'default') : __('Ready now', 'default')); ?> · <?php echo esc_html($tax_label); ?></div>
                                <h3><?php echo esc_html((string) ($next['title'] ?? '')); ?></h3>
                            </div>
                            <div class="jc-ow"><b>+<?php echo esc_html((string) $wisps); ?></b><small><?php echo esc_html__('Wisps', 'default'); ?></small></div>
                        </div>
                        <?php echo hw_qb_d2_claim($next, $next_state, true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_quest_board_render_open_list')) {
    /**
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, mixed> $maps
     * @param array<string, string> $taxonomies
     */
    function hw_quest_board_render_open_list(array $rows, array $maps, array $taxonomies): void {
        ?>
        <div class="jb-ledger-head" aria-hidden="true">
            <span><?php echo esc_html__('Discipline', 'default'); ?></span>
            <span><?php echo esc_html__('Listing', 'default'); ?></span>
            <span><?php echo esc_html__('Budget', 'default'); ?></span>
            <span><?php echo esc_html__('Openings', 'default'); ?></span>
            <span class="jb-ledger-head__act"><?php echo esc_html__('Action', 'default'); ?></span>
        </div>
        <?php
        $i = 0;
        foreach ($rows as $row) {
            $i++;
            $key = (string) ($row['key'] ?? '');
            $tax = (string) ($row['taxonomy'] ?? '');
            $state = hw_qb_d2_state($row, $maps);
            $official = !empty($row['official']) || (string) ($row['source'] ?? '') === 'platform';
            $sort = function_exists('hw_quest_board_card_sort_meta') ? hw_quest_board_card_sort_meta($row) : ['created_ts' => 0, 'reward_pool' => 0, 'poster_rep' => 0, 'official' => 0];
            $title = (string) ($row['title'] ?? '');
            $detail = hw_quest_board_url(['calling' => $key]);
            $tax_label = isset($taxonomies[$tax]) ? (string) $taxonomies[$tax] : ucfirst($tax);
            $poster = '';
            $poster_id = (int) ($row['poster_id'] ?? 0);
            if ($poster_id > 0) {
                $user = get_userdata($poster_id);
                $poster = $user ? (string) $user->display_name : '';
            }
            $story_id = (int) ($row['story_id'] ?? 0);
            $story = $story_id > 0 ? (string) get_the_title($story_id) : '';
            $more = $i > 10 ? ' is-more' : '';
            ?>
            <article class="jb-row jb-row--ledger<?php echo esc_attr($more); ?><?php echo $official ? ' is-official' : ''; ?>"
                data-hw-qb-card
                data-taxonomy="<?php echo esc_attr($tax); ?>"
                data-title="<?php echo esc_attr(strtolower($title . ' ' . (string) ($row['brief'] ?? '') . ' ' . $poster . ' ' . $story)); ?>"
                data-calling-key="<?php echo esc_attr($key); ?>"
                data-state="<?php echo esc_attr($state); ?>"
                data-created="<?php echo esc_attr((string) ($sort['created_ts'] ?? 0)); ?>"
                data-reward-pool="<?php echo esc_attr((string) ($sort['reward_pool'] ?? 0)); ?>"
                data-poster-rep="<?php echo esc_attr((string) ($sort['poster_rep'] ?? 0)); ?>"
                data-official="<?php echo esc_attr((string) ($sort['official'] ?? ($official ? 1 : 0))); ?>">
                <div class="jb-col-cat">
                    <span class="jb-cat-pill jb-cat-pill--<?php echo esc_attr(sanitize_html_class($tax ?: 'general')); ?>">
                        <?php echo esc_html($tax_label); ?>
                    </span>
                </div>
                <div class="jb-body">
                    <div class="jb-title-line">
                        <h3><a href="<?php echo esc_url($detail); ?>"><?php echo esc_html($title); ?></a></h3>
                        <?php if ($official) : ?>
                            <span class="jb-badge jb-badge--official"><?php echo esc_html__('Official', 'default'); ?></span>
                        <?php elseif ((int) ($row['reward_embers'] ?? $row['reward_coins'] ?? 0) > 0) : ?>
                            <span class="jb-badge jb-badge--escrow"><?php echo esc_html__('Escrow Funded', 'default'); ?></span>
                        <?php endif; ?>
                    </div>
                    <?php
                    $brief_line = trim((string) ($row['tagline'] ?? $row['brief'] ?? ''));
                    if ($brief_line !== '') :
                    ?>
                        <div class="jb-brief"><?php echo esc_html($brief_line); ?></div>
                    <?php endif; ?>
                    <div class="md-meta">
                        <?php if ($official) : ?>
                            <span><b><?php echo esc_html__('Hearthwrite Registry', 'default'); ?></b></span>
                        <?php else : ?>
                            <?php if ($poster !== '') : ?><span><b><?php echo esc_html($poster); ?></b></span><?php endif; ?>
                            <?php if ($story !== '') : ?><span class="md-dot"><?php echo esc_html($story); ?></span><?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="jb-col-pay">
                    <?php echo hw_qb_d2_amt($row); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
                <div class="jb-col-slots">
                    <span><?php echo esc_html(hw_qb_d2_slots($row)); ?></span>
                </div>
                <div class="jb-end">
                    <?php echo hw_qb_d2_claim($row, $state, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            </article>
            <?php
        }
    }
}
