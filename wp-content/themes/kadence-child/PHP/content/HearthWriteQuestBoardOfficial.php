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

if (!function_exists('hw_qb_type_emblem_spec')) {
    /**
     * Resolve job category group, badge label, short emblem text, and crisp SVG icon.
     *
     * @param array<string, mixed> $row
     * @return array{group:string,label:string,short:string,svg:string}
     */
    function hw_qb_type_emblem_spec(array $row): array {
        $official = !empty($row['official']) || (string) ($row['source'] ?? '') === 'platform';
        $tpl_key = sanitize_key((string) ($row['template_key'] ?? ''));
        $tpl = (!$official && $tpl_key !== '' && function_exists('hw_calling_peer_template'))
            ? hw_calling_peer_template($tpl_key)
            : null;
        $group = $official ? 'official' : sanitize_key((string) ($row['group'] ?? ($tpl['group'] ?? 'beta')));
        $label = $official
            ? __('Official Task', 'default')
            : (string) ($tpl['label'] ?? __('Beta Reading', 'default'));
        $short = $official
            ? __('Official', 'default')
            : (string) ($tpl['short'] ?? __('Beta', 'default'));

        $icons = [
            'beta' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 6.5A2.5 2.5 0 0 1 4.5 4H10a2 2 0 0 1 2 2v13a1.5 1.5 0 0 0-1.5-1.5H4.5A2.5 2.5 0 0 0 2 20V6.5Z"/><path d="M22 6.5A2.5 2.5 0 0 0 19.5 4H14a2 2 0 0 0-2 2v13a1.5 1.5 0 0 1 1.5-1.5h6A2.5 2.5 0 0 1 22 20V6.5Z"/><path d="M6 8.5h3M6 12h3M15 8.5h3M15 12h3"/></svg>',
            'art' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18.4 3.6a2.5 2.5 0 0 1 3.5 3.5L11.5 17.5 7 19l1.5-4.5L18.4 3.6Z"/><path d="M4.5 19.5c1.5 0 2.8-.6 3.5-1.8.5-.9-.2-2-1.2-2-1.4 0-2.1 1.2-2.3 2.5 0 .6 0 1.3 0 1.3Z"/><path d="M15 7l3 3"/></svg>',
            'edit' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.2 3.8a2.7 2.7 0 0 0-3.8 0L7 13.2 5 19l5.8-2 9.4-9.4a2.7 2.7 0 0 0 0-3.8Z"/><path d="M14.5 5.7 18.3 9.5"/><path d="M4 21h16"/></svg>',
            'proof' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 5 5"/><path d="m8 10.7 1.8 1.8 3.4-3.6"/></svg>',
            'map' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polygon points="12,5.5 14.3,10.3 18.5,12 14.3,13.7 12,18.5 9.7,13.7 5.5,12 9.7,10.3" fill="currentColor" opacity="0.22"/><polygon points="12,6.5 13.8,11 17.5,12 13.8,13 12,17.5 10.2,13 6.5,12 10.2,11"/></svg>',
            'format' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>',
            'official' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12,3 14.8,9 21,9.8 16.4,14.2 17.6,20.5 12,17.4 6.4,20.5 7.6,14.2 3,9.8 9.2,9"/></svg>',
        ];

        return [
            'group' => $group,
            'label' => $label,
            'short' => $short,
            'svg' => $icons[$group] ?? $icons['beta'],
        ];
    }
}

if (!function_exists('hw_quest_board_render_official_strip')) {
    /**
     * Compact horizontal Official Hearth Tasks ribbon (Wisps).
     *
     * @param array<int, array<string, mixed>> $catalog
     * @param array<string, mixed> $maps
     */
    function hw_quest_board_render_official_strip(array $catalog, array $maps): string {
        $rows = [];
        foreach ($catalog as $row) {
            if (empty($row['official']) && (string) ($row['source'] ?? '') !== 'platform') {
                continue;
            }
            $rows[] = $row;
            if (count($rows) >= 3) {
                break;
            }
        }
        if ($rows === []) {
            return '';
        }
        $wisp_icon = function_exists('hw_quest_board_icon') ? hw_quest_board_icon('wisp', 'hw-qb__icon hw-qb__icon--wisp') : '';
        ob_start();
        ?>
        <section class="jb-off-row" aria-label="<?php echo esc_attr__('Official Tasks', 'default'); ?>">
            <span class="jb-off-row__lbl"><?php echo esc_html__('Official Tasks', 'default'); ?></span>
            <div class="jb-off-row__items">
                <?php foreach ($rows as $row) :
                    $key = (string) ($row['key'] ?? '');
                    $wisps = function_exists('hw_calling_reward_wisps') ? (int) hw_calling_reward_wisps($row) : 0;
                    $state = hw_qb_d2_state($row, $maps);
                    $href = hw_quest_board_url(['calling' => $key]);
                    ?>
                    <a class="jb-off-mini<?php echo $state === 'done' ? ' is-done' : ''; ?>" href="<?php echo esc_url($href); ?>">
                        <span class="jb-off-mini__t"><?php echo esc_html((string) ($row['title'] ?? '')); ?></span>
                        <?php if ($wisps > 0) : ?>
                            <b class="jb-off-mini__w"><?php echo $wisp_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>+<?php echo esc_html((string) $wisps); ?></b>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_quest_board_render_open_list')) {
    /**
     * Render Option D v2 full-width single-row job strips with sculpted type emblems.
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, mixed> $maps
     * @param array<string, string> $taxonomies
     */
    function hw_quest_board_render_open_list(array $rows, array $maps, array $taxonomies): void {
        $shield_svg = '<svg width="13" height="13" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 1.8 13.2 4v3.8c0 3.2-2.2 5.4-5.2 6.4-3-1-5.2-3.2-5.2-6.4V4L8 1.8Z"/><path d="m5.8 8.2 1.5 1.5 3-3.2"/></svg>';
        $doc_svg = '<svg width="13" height="13" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 2h5.5L13 5.5V14H4V2Z"/><path d="M9.5 2v3.5H13M6 8.5h4.5M6 11h3"/></svg>';
        $ember_icon = function_exists('hw_quest_board_icon') ? hw_quest_board_icon('ember', 'hw-qb__icon hw-qb__icon--ember') : '';
        $wisp_icon = function_exists('hw_quest_board_icon') ? hw_quest_board_icon('wisp', 'hw-qb__icon hw-qb__icon--wisp') : '';

        $i = 0;
        foreach ($rows as $row) {
            $i++;
            $key = (string) ($row['key'] ?? '');
            $tax = (string) ($row['taxonomy'] ?? '');
            $state = hw_qb_d2_state($row, $maps);
            $official = !empty($row['official']) || (string) ($row['source'] ?? '') === 'platform';
            $spec = hw_qb_type_emblem_spec($row);
            $group = $spec['group'];
            $meta = (isset($row['meta']) && is_array($row['meta'])) ? $row['meta'] : [];
            $has_sample = !empty($row['has_sample']) || trim((string) ($meta['sample_text'] ?? '')) !== '';
            $sort = function_exists('hw_quest_board_card_sort_meta') ? hw_quest_board_card_sort_meta($row) : ['created_ts' => 0, 'reward_pool' => 0, 'poster_rep' => 0, 'official' => 0];
            $title = (string) ($row['title'] ?? '');
            $detail = hw_quest_board_url(['calling' => $key]);

            $poster = '';
            $poster_id = (int) ($row['poster_id'] ?? 0);
            if ($poster_id > 0) {
                $user = get_userdata($poster_id);
                $poster = $user ? (string) $user->display_name : '';
            }
            $story_id = (int) ($row['story_id'] ?? 0);
            $story = $story_id > 0 ? (string) get_the_title($story_id) : '';
            $cover_html = $story_id > 0 ? hw_qb_d2_cover($story_id, 'jb-strip__cover') : '';
            $has_cover = $cover_html !== '' && strpos($cover_html, '<img') !== false;

            $coins = (int) ($row['coins'] ?? $row['reward_coins'] ?? 0);
            $wisps = function_exists('hw_calling_reward_wisps') ? (int) hw_calling_reward_wisps($row) : 0;
            $slots_total = max(1, (int) ($row['slots'] ?? 1));
            $slots_filled = (int) ($row['slots_filled'] ?? 0);
            $slots_open = max(0, $slots_total - $slots_filled);
            $scope_spec = trim((string) ($meta['scope_spec'] ?? ''));
            $turnaround = (int) ($meta['turnaround_days'] ?? 0);
            $poster_rep = (int) ($sort['poster_rep'] ?? 0);
            $brief_line = trim((string) ($row['tagline'] ?? $row['brief'] ?? ''));
            $more = $i > 10 ? ' is-more' : '';
            ?>
            <article class="jb-strip<?php echo esc_attr($more); ?><?php echo $official ? ' is-official' : ''; ?><?php echo $has_cover ? ' has-cover' : ''; ?>"
                data-hw-qb-card
                data-group="<?php echo esc_attr($group); ?>"
                data-taxonomy="<?php echo esc_attr($tax); ?>"
                data-has-sample="<?php echo $has_sample ? '1' : '0'; ?>"
                data-title="<?php echo esc_attr(strtolower($title . ' ' . $brief_line . ' ' . $poster . ' ' . $story . ' ' . $spec['label'] . ' ' . $scope_spec)); ?>"
                data-calling-key="<?php echo esc_attr($key); ?>"
                data-state="<?php echo esc_attr($state); ?>"
                data-created="<?php echo esc_attr((string) ($sort['created_ts'] ?? 0)); ?>"
                data-reward-pool="<?php echo esc_attr((string) ($sort['reward_pool'] ?? 0)); ?>"
                data-poster-rep="<?php echo esc_attr((string) $poster_rep); ?>"
                data-official="<?php echo esc_attr((string) ($sort['official'] ?? ($official ? 1 : 0))); ?>">

                <div class="jb-type-seal jb-type-seal--<?php echo esc_attr($group); ?>" title="<?php echo esc_attr($spec['label']); ?>">
                    <?php echo $spec['svg']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <span class="jb-type-seal__abbr"><?php echo esc_html($spec['short']); ?></span>
                </div>

                <?php if ($has_cover) : ?>
                    <a class="jb-strip__cover-link" href="<?php echo esc_url($detail); ?>" tabindex="-1" aria-hidden="true">
                        <?php echo $cover_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </a>
                <?php endif; ?>

                <div class="jb-strip__body">
                    <div class="jb-strip__head">
                        <h3 class="jb-strip__title"><a href="<?php echo esc_url($detail); ?>"><?php echo esc_html($title); ?></a></h3>
                        <span class="jb-strip__badge jb-strip__badge--<?php echo esc_attr($group); ?>"><?php echo esc_html($spec['label']); ?></span>
                    </div>
                    <?php if ($brief_line !== '') : ?>
                        <p class="jb-strip__desc"><?php echo esc_html($brief_line); ?></p>
                    <?php endif; ?>
                    <div class="jb-strip__specs">
                        <?php if ($scope_spec !== '') : ?>
                            <span><b><?php echo esc_html($scope_spec); ?></b></span>
                        <?php elseif ($story !== '') : ?>
                            <span><b><?php echo esc_html($story); ?></b></span>
                        <?php endif; ?>
                        <?php if ($turnaround > 0) : ?>
                            <span><b><?php echo esc_html($turnaround . 'd'); ?></b> <?php echo esc_html__('turnaround', 'default'); ?></span>
                        <?php endif; ?>
                        <?php if ($official) : ?>
                            <span><?php echo esc_html__('HearthWrite Official', 'default'); ?></span>
                        <?php elseif ($poster !== '') : ?>
                            <span><?php echo esc_html($poster); ?><?php if ($poster_rep > 0) : ?> · <b class="is-ok"><?php echo esc_html(min(100, $poster_rep) . '%'); ?></b><?php endif; ?></span>
                        <?php endif; ?>
                        <?php if ($has_sample) : ?>
                            <span class="is-info"><?php echo $doc_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html__('Sample excerpt', 'default'); ?></span>
                        <?php endif; ?>
                        <?php if (!$official && $coins > 0) : ?>
                            <span class="is-ok"><?php echo $shield_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html__('Escrow funded', 'default'); ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="jb-strip__dock">
                    <div class="jb-dock-pay">
                        <?php if ($wisps > 0) : ?>
                            <div class="jb-dock-pay__val is-wisp"><?php echo $wisp_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><b>+<?php echo esc_html(number_format_i18n($wisps)); ?></b></div>
                            <span class="jb-dock-pay__sub"><?php echo esc_html__('Wisps', 'default'); ?></span>
                        <?php else : ?>
                            <div class="jb-dock-pay__val"><?php echo $ember_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><b><?php echo esc_html(number_format_i18n($coins)); ?></b></div>
                            <span class="jb-dock-pay__sub">
                                <?php
                                echo esc_html(sprintf(
                                    /* translators: 1: open slots, 2: total slots */
                                    __('%1$d of %2$d open', 'default'),
                                    $slots_open,
                                    $slots_total
                                ));
                                ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <a class="cbtn sm pri" href="<?php echo esc_url($detail); ?>"><?php echo esc_html__('View brief', 'default'); ?></a>
                </div>
            </article>
            <?php
        }
    }
}
