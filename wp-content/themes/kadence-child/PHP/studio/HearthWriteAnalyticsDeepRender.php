<?php
/**
 * Studio Analytics — Deep Analytics Clay SVG slabs (Retention, Audience, Chapters).
 *
 * Server-rendered Clay SVG & tables only. Guarded on hw_ad_deep_* data helpers so
 * Studio Analytics degrades cleanly if the deep-data module is absent.
 *
 * @package Kadence_Child
 * @see docs/author-dashboard.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_deep_call')) {
    /**
     * @param list<string> $candidates
     * @param list<mixed>  $args
     * @return array<string,mixed>|null
     */
    function hw_ad_deep_call(array $candidates, array $args): ?array {
        foreach ($candidates as $fn) {
            if (function_exists($fn)) {
                $res = call_user_func_array($fn, $args);
                return is_array($res) ? $res : ['available' => false];
            }
        }
        return null;
    }
}

if (!function_exists('hw_ad_deep_num')) {
    function hw_ad_deep_num(float $n): string {
        return function_exists('hw_ad_analytics_num') ? hw_ad_analytics_num($n) : (string) round($n, 2);
    }
}

if (!function_exists('hw_ad_deep_empty')) {
    function hw_ad_deep_empty(string $message): string {
        return function_exists('hw_ad_an_empty')
            ? hw_ad_an_empty($message)
            : '<p class="hw-an-empty">' . esc_html($message) . '</p>';
    }
}

if (!function_exists('hw_ad_deep_track')) {
    function hw_ad_deep_track(float $pct, string $hue): string {
        if (function_exists('hw_ad_an_track')) {
            return hw_ad_an_track($pct, $hue);
        }
        $pct = max(0.0, min(100.0, $pct));
        return '<span class="ap-track ' . esc_attr(sanitize_html_class($hue)) . '" aria-hidden="true"><b style="width:' . esc_attr(hw_ad_deep_num($pct)) . '%"></b></span>';
    }
}

if (!function_exists('hw_ad_deep_slab')) {
    function hw_ad_deep_slab(string $classes, string $title, string $body_html, string $header_right_html = ''): string {
        return '<section class="lib-slab ap-card v6-c ' . esc_attr($classes) . '">'
            . '<div class="md-well">'
            . '<header class="ap-h v6-h"><div class="ap-ht"><h3>' . esc_html($title) . '</h3></div>' . $header_right_html . '</header>'
            . $body_html
            . '</div></section>';
    }
}

if (!function_exists('hw_ad_deep_fmt_int')) {
    /** @param mixed $val */
    function hw_ad_deep_fmt_int($val): string {
        return ($val !== null && $val !== '' && is_numeric($val)) ? number_format_i18n((int) round((float) $val)) : '—';
    }
}

if (!function_exists('hw_ad_deep_fmt_pct')) {
    /** @param mixed $val */
    function hw_ad_deep_fmt_pct($val, int $decimals = 0): string {
        if ($val === null || $val === '' || !is_numeric($val)) {
            return '—';
        }
        return number_format_i18n(max(0.0, min(100.0, (float) $val)), $decimals) . '%';
    }
}

if (!function_exists('hw_ad_deep_fmt_dec')) {
    /** @param mixed $val */
    function hw_ad_deep_fmt_dec($val, int $decimals = 1): string {
        return ($val !== null && $val !== '' && is_numeric($val)) ? number_format_i18n((float) $val, $decimals) : '—';
    }
}

if (!function_exists('hw_ad_deep_fmt_dwell')) {
    /** @param mixed $seconds */
    function hw_ad_deep_fmt_dwell($seconds): string {
        if ($seconds === null || $seconds === '' || !is_numeric($seconds)) {
            return '—';
        }
        $sec = max(0, (int) round((float) $seconds));
        if ($sec < 60) {
            return $sec . 's';
        }
        $mins = (int) floor($sec / 60);
        $rem = $sec % 60;
        return $rem > 0 ? ($mins . 'm ' . $rem . 's') : ($mins . 'm');
    }
}

if (!function_exists('hw_ad_deep_dropoff_query_chapter')) {
    function hw_ad_deep_dropoff_query_chapter(): int {
        $raw = filter_input(INPUT_GET, 'hw_dropoff_ch', FILTER_SANITIZE_NUMBER_INT);
        if ($raw === null || $raw === false || $raw === '') {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only Studio Analytics chapter selector.
            $raw = isset($_GET['hw_dropoff_ch']) ? sanitize_text_field(wp_unslash((string) $_GET['hw_dropoff_ch'])) : '';
        }
        return absint($raw);
    }
}

if (!function_exists('hw_ad_deep_retention_url')) {
    function hw_ad_deep_retention_url(int $story_id, int $days, int $chapter_id): string {
        $extra = $chapter_id > 0 ? ['hw_dropoff_ch' => $chapter_id] : [];
        if (function_exists('hw_ad_an_url')) {
            return hw_ad_an_url($story_id, $days, 'retention', $extra);
        }
        $query = array_merge(['hw_analytics_tab' => 'retention', 'hw_range' => (string) $days, 'hw_story' => $story_id], $extra);
        return function_exists('add_query_arg') ? (string) add_query_arg($query) : ('?' . http_build_query($query));
    }
}

if (!function_exists('hw_ad_deep_render_dropoff_slab')) {
    /**
     * Chapter Drop-Off Bands: chapter selector + 10-bar SVG decile strip (0–10% … 90–100%).
     *
     * @param array<string,mixed>       $data
     * @param list<array<string,mixed>> $chapters
     */
    function hw_ad_deep_render_dropoff_slab(int $story_id, int $days, array $data, array $chapters = [], int $selected_ch = 0): string {
        if ($chapters === [] && is_array($data['chapters'] ?? null)) {
            $chapters = $data['chapters'];
        }
        if ($selected_ch <= 0 && !empty($data['chapter_id'])) {
            $selected_ch = absint($data['chapter_id']);
        }
        if ($selected_ch <= 0 && isset($chapters[0]['id'])) {
            $selected_ch = absint($chapters[0]['id']);
        }

        $select_html = '';
        if ($chapters !== []) {
            $opts = '';
            foreach ($chapters as $ch) {
                if (!is_array($ch)) {
                    continue;
                }
                $cid = absint($ch['id'] ?? 0);
                if ($cid <= 0) {
                    continue;
                }
                $cnum = (int) ($ch['number'] ?? 0);
                $ctitle = (string) ($ch['title'] ?? '');
                $label = $cnum > 0 ? ('#' . $cnum . ' · ' . $ctitle) : $ctitle;
                $opts .= '<option value="' . esc_url(hw_ad_deep_retention_url($story_id, $days, $cid)) . '"'
                    . selected($cid, $selected_ch, false) . '>' . esc_html($label) . '</option>';
            }
            if ($opts !== '') {
                $select_html = '<label class="ap-sel"><span class="screen-reader-text">' . esc_html__('Chapter', 'default') . '</span>'
                    . '<select class="ap-metric hw-deep-select" name="hw_dropoff_ch" onchange="if(this.value){window.location.href=this.value;}">'
                    . $opts . '</select></label>';
            }
        }

        $total_exits = (int) ($data['total_exits'] ?? 0);
        $raw_bands = is_array($data['bands'] ?? null)
            ? $data['bands']
            : (is_array($data['deciles'] ?? null) ? $data['deciles'] : []);
        $bands = [];
        $max_pct = 0.0;
        $peak_idx = -1;
        for ($i = 0; $i < 10; $i++) {
            $src = is_array($raw_bands[$i] ?? null) ? $raw_bands[$i] : [];
            $exits = max(0, (int) ($src['exits'] ?? $src['exit_count'] ?? 0));
            $pct = isset($src['pct']) && is_numeric($src['pct'])
                ? (float) $src['pct']
                : (isset($src['exit_pct']) && is_numeric($src['exit_pct'])
                    ? (float) $src['exit_pct']
                    : ($total_exits > 0 ? ($exits / $total_exits) * 100.0 : 0.0));
            $pct = max(0.0, min(100.0, $pct));
            $dwell = $src['avg_dwell_sec'] ?? $src['dwell_seconds'] ?? $src['avg_dwell'] ?? null;
            $bands[] = [
                'label' => (string) ($src['label'] ?? (($i * 10) . '–' . (($i + 1) * 10) . '%')),
                'exits' => $exits,
                'pct' => $pct,
                'dwell' => is_numeric($dwell) ? (float) $dwell : null,
            ];
            if ($pct > $max_pct) {
                $max_pct = $pct;
                $peak_idx = $i;
            }
        }
        if (isset($data['peak_band']) && is_numeric($data['peak_band'])) {
            $pb = (int) $data['peak_band'];
            if ($pb >= 0 && $pb < 10 && $bands[$pb]['pct'] > 0.0) {
                $peak_idx = $pb;
            }
        }

        if (empty($data['available']) || $total_exits < 10 || $max_pct <= 0.0) {
            $reason = (string) ($data['reason'] ?? '');
            if ($reason === '') {
                $reason = __('At least 10 chapter exits are needed to map drop-off bands.', 'default');
            }
            return hw_ad_deep_slab('s12 hw-deep-slab hw-deep-dropoff', __('Chapter Drop-Off Bands', 'default'), hw_ad_deep_empty($reason), $select_html);
        }

        $svg = '<line class="hw-deep-gridline" x1="0" x2="500" y1="24" y2="24"/>'
            . '<line class="hw-deep-gridline" x1="0" x2="500" y1="62" y2="62"/>'
            . '<line class="hw-deep-gridline" x1="0" x2="500" y1="100" y2="100"/>'
            . '<line class="hw-deep-gridline" x1="0" x2="500" y1="138" y2="138"/>'
            . '<line class="hw-deep-baseline" x1="0" x2="500" y1="156" y2="156"/>';
        $axis = '';
        foreach ($bands as $i => $b) {
            $peak = ($i === $peak_idx);
            $pk = $peak ? ' is-peak' : '';
            $h = $b['pct'] > 0.0 ? max(4.0, ($b['pct'] / $max_pct) * 124.0) : 0.0;
            $y = 156.0 - $h;
            $x = ($i * 50) + 9;
            $cx = ($i * 50) + 25;
            $tip = sprintf(
                /* translators: 1: decile label, 2: exits, 3: percent, 4: dwell */
                __('%1$s · %2$s exits (%3$s) · %4$s dwell', 'default'),
                $b['label'],
                number_format_i18n($b['exits']),
                hw_ad_deep_fmt_pct($b['pct'], 0),
                hw_ad_deep_fmt_dwell($b['dwell'])
            );
            $svg .= '<g class="hw-deep-bar-group' . $pk . '"><title>' . esc_html($tip) . '</title>';
            if ($h > 0.0) {
                $svg .= '<rect class="hw-deep-bar' . $pk . '" x="' . esc_attr((string) $x) . '" y="' . esc_attr(hw_ad_deep_num($y)) . '" width="32" height="' . esc_attr(hw_ad_deep_num($h)) . '" rx="4" ry="4"/>';
            }
            if ($b['pct'] > 0.0) {
                $svg .= '<text class="hw-deep-svg-val' . $pk . '" x="' . esc_attr((string) $cx) . '" y="' . esc_attr(hw_ad_deep_num(max(14.0, $y - 6.0))) . '" text-anchor="middle">' . esc_html(hw_ad_deep_fmt_pct($b['pct'], 0)) . '</text>';
            }
            $svg .= '</g>';
            $axis .= '<div class="hw-deep-decile-col' . $pk . '"><span class="hw-deep-decile-lbl">' . esc_html($b['label']) . '</span><em class="hw-deep-decile-dwell">' . esc_html(hw_ad_deep_fmt_dwell($b['dwell'])) . '</em></div>';
        }

        $body = '<div class="hw-deep-chart-scroll"><div class="hw-deep-decile-wrap">'
            . '<svg class="hw-deep-svg hw-deep-svg--decile" viewBox="0 0 500 176" role="img" aria-label="' . esc_attr__('Chapter drop-off concentration across ten decile bands', 'default') . '">' . $svg . '</svg>'
            . '<div class="hw-deep-decile-axis" aria-hidden="true">' . $axis . '</div>'
            . '</div></div>';
        return hw_ad_deep_slab('s12 hw-deep-slab hw-deep-dropoff', __('Chapter Drop-Off Bands', 'default'), $body, $select_html);
    }
}

if (!function_exists('hw_ad_deep_render_arc_retention_slab')) {
    /** @param array<string,mixed> $data */
    function hw_ad_deep_render_arc_retention_slab(array $data): string {
        $rows = is_array($data['rows'] ?? null) ? $data['rows'] : (is_array($data['arcs'] ?? null) ? $data['arcs'] : []);
        if (empty($data['available']) || $rows === []) {
            $reason = (string) ($data['reason'] ?? '') ?: __('Not enough arc or volume chapter data yet.', 'default');
            return hw_ad_deep_slab('s8 hw-deep-slab hw-deep-arcs', __('Arc & Volume Retention', 'default'), hw_ad_deep_empty($reason));
        }
        $tr = '';
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $kind = sanitize_key((string) ($row['type'] ?? $row['kind'] ?? ''));
            $chip = $kind === 'volume' ? '<span class="md-chip hw-deep-kind">' . esc_html__('Vol', 'default') . '</span>'
                : ($kind === 'arc' ? '<span class="md-chip hw-deep-kind">' . esc_html__('Arc', 'default') . '</span>' : '');
            $tr .= '<tr><td class="ch">' . $chip . '<span>' . esc_html((string) ($row['title'] ?? $row['name'] ?? '')) . '</span></td>'
                . '<td>' . esc_html(hw_ad_deep_fmt_int($row['chapters'] ?? $row['chapter_count'] ?? null)) . '</td>'
                . '<td>' . esc_html(hw_ad_deep_fmt_int($row['avg_opens'] ?? null)) . '</td>'
                . '<td>' . esc_html(hw_ad_deep_fmt_pct($row['completion_pct'] ?? $row['avg_completion_pct'] ?? null, 0)) . '</td>'
                . '<td>' . esc_html(hw_ad_deep_fmt_pct($row['continue_pct'] ?? $row['avg_continue_pct'] ?? null, 0)) . '</td>'
                . '<td>' . esc_html(hw_ad_deep_fmt_dec($row['comments_per_ch'] ?? $row['avg_comments_per_ch'] ?? null, 1)) . '</td></tr>';
        }
        $table = '<div class="ap-tw"><table class="ap-tb hw-deep-tb"><thead><tr>'
            . '<th>' . esc_html__('Volume / Arc', 'default') . '</th><th>' . esc_html__('Chapters', 'default') . '</th>'
            . '<th>' . esc_html__('Avg opens', 'default') . '</th><th>' . esc_html__('Complete', 'default') . '</th>'
            . '<th>' . esc_html__('Continue', 'default') . '</th><th>' . esc_html__('Comments/ch', 'default') . '</th>'
            . '</tr></thead><tbody>' . $tr . '</tbody></table></div>';
        return hw_ad_deep_slab('s8 hw-deep-slab hw-deep-arcs', __('Arc & Volume Retention', 'default'), $table);
    }
}

if (!function_exists('hw_ad_deep_render_length_sweet_spot_slab')) {
    /** @param array<string,mixed> $data */
    function hw_ad_deep_render_length_sweet_spot_slab(array $data): string {
        $sweet_key = (string) ($data['sweet_spot_key'] ?? '');
        $usable = [];
        foreach ((array) ($data['bands'] ?? []) as $band) {
            if (!is_array($band)) {
                continue;
            }
            $pct = $band['completion_pct'] ?? $band['avg_completion'] ?? null;
            if (!is_numeric($pct)) {
                continue;
            }
            $usable[] = [
                'label' => (string) ($band['label'] ?? ''),
                'pct' => max(0.0, min(100.0, (float) $pct)),
                'sweet' => !empty($band['sweet_spot']) || ($sweet_key !== '' && (string) ($band['key'] ?? '') === $sweet_key),
            ];
        }
        if (empty($data['available']) || $usable === []) {
            $reason = (string) ($data['reason'] ?? '') ?: __('Not enough chapters across length bands yet.', 'default');
            return hw_ad_deep_slab('s4 hw-deep-slab hw-deep-length', __('Length Sweet-Spot', 'default'), hw_ad_deep_empty($reason));
        }
        $rows = '';
        foreach ($usable as $b) {
            $chip = $b['sweet'] ? '<b class="md-chip t-strong hw-deep-best-chip">' . esc_html__('Best', 'default') . '</b>' : '';
            $rows .= '<div class="cr' . ($b['sweet'] ? ' is-sweet' : '') . '">'
                . '<span class="hw-deep-band-lbl">' . esc_html($b['label']) . $chip . '</span>'
                . hw_ad_deep_track($b['pct'], $b['sweet'] ? 'hu-ok' : 'hu-gold')
                . '<em>' . esc_html(hw_ad_deep_fmt_pct($b['pct'], 0)) . '</em></div>';
        }
        return hw_ad_deep_slab('s4 hw-deep-slab hw-deep-length', __('Length Sweet-Spot', 'default'), '<div class="ap-bands hw-deep-bands">' . $rows . '</div>');
    }
}

if (!function_exists('hw_ad_deep_render_binge_slab')) {
    /** @param array<string,mixed> $data */
    function hw_ad_deep_render_binge_slab(array $data): string {
        if (empty($data['available'])) {
            $reason = (string) ($data['reason'] ?? '') ?: __('Not enough binge sessions (5+ chapters) yet.', 'default');
            return hw_ad_deep_slab('s12 hw-deep-slab hw-deep-binge', __('Binge-to-Wait Conversion', 'default'), hw_ad_deep_empty($reason));
        }
        $cards = [
            ['hu-ember', __('Binge sessions (≥5 ch)', 'default'), hw_ad_deep_fmt_int($data['binge_sessions'] ?? null)],
            ['hu-ok', __('14-day return', 'default'), hw_ad_deep_fmt_pct($data['return_14d_pct'] ?? $data['conversion_pct'] ?? null, 0)],
            ['hu-info', __('Avg chapters / binge', 'default'), hw_ad_deep_fmt_dec($data['avg_chapters_per_binge'] ?? $data['avg_chapters'] ?? null, 1)],
        ];
        $html = '<div class="hw-deep-kstrip">';
        foreach ($cards as $c) {
            $html .= '<article class="ap-kpi ' . esc_attr($c[0]) . '"><div class="ap-kt"><span>' . esc_html($c[1]) . '</span></div><strong>' . esc_html($c[2]) . '</strong></article>';
        }
        return hw_ad_deep_slab('s12 hw-deep-slab hw-deep-binge', __('Binge-to-Wait Conversion', 'default'), $html . '</div>');
    }
}

if (!function_exists('hw_ad_deep_render_release_velocity_slab')) {
    /** @param array<string,mixed> $data */
    function hw_ad_deep_render_release_velocity_slab(array $data): string {
        $chapter_count = (int) ($data['chapter_count'] ?? 0);
        $best_window = trim((string) ($data['best_window'] ?? ''));
        $raw_days = is_array($data['days'] ?? null) ? $data['days'] : (is_array($data['rows'] ?? null) ? $data['rows'] : []);
        $defaults = [__('Mon', 'default'), __('Tue', 'default'), __('Wed', 'default'), __('Thu', 'default'), __('Fri', 'default'), __('Sat', 'default'), __('Sun', 'default')];
        $days = [];
        $max_val = 0.0;
        for ($i = 0; $i < 7; $i++) {
            $src = is_array($raw_days[$i] ?? null) ? $raw_days[$i] : [];
            $v24 = max(0.0, (float) ($src['velocity_24h'] ?? $src['v24'] ?? $src['return_24h_pct'] ?? 0.0));
            $v72 = max(0.0, (float) ($src['velocity_72h'] ?? $src['v72'] ?? $src['return_72h_pct'] ?? 0.0));
            $max_val = max($max_val, $v24, $v72);
            $days[] = [
                'day' => (string) ($src['day'] ?? $src['label'] ?? $defaults[$i]),
                'v24' => $v24,
                'v72' => $v72,
                'best' => !empty($src['is_best']),
            ];
        }
        if (empty($data['available']) || $chapter_count < 5 || $max_val <= 0.0) {
            $reason = (string) ($data['reason'] ?? '') ?: __('Publish at least 5 chapters to measure release-day velocity.', 'default');
            return hw_ad_deep_slab('s8 hw-deep-slab hw-deep-velocity', __('Release-Day Velocity', 'default'), hw_ad_deep_empty($reason));
        }

        $chip = $best_window !== ''
            ? '<span class="md-chip t-strong hw-deep-window-chip">' . esc_html(sprintf(__('Best window · %s', 'default'), $best_window)) . '</span>'
            : '';
        $svg = '<line class="hw-deep-gridline" x1="0" x2="490" y1="22" y2="22"/>'
            . '<line class="hw-deep-gridline" x1="0" x2="490" y1="60" y2="60"/>'
            . '<line class="hw-deep-gridline" x1="0" x2="490" y1="98" y2="98"/>'
            . '<line class="hw-deep-gridline" x1="0" x2="490" y1="136" y2="136"/>'
            . '<line class="hw-deep-baseline" x1="0" x2="490" y1="154" y2="154"/>';
        $axis = '';
        foreach ($days as $i => $d) {
            $slot = $i * 70;
            $h24 = $d['v24'] > 0.0 ? max(4.0, ($d['v24'] / $max_val) * 124.0) : 0.0;
            $h72 = $d['v72'] > 0.0 ? max(4.0, ($d['v72'] / $max_val) * 124.0) : 0.0;
            $tip = sprintf(__('%1$s · 24h: %2$s · 72h: %3$s', 'default'), $d['day'], hw_ad_deep_fmt_pct($d['v24'], 0), hw_ad_deep_fmt_pct($d['v72'], 0));
            $svg .= '<g class="hw-deep-vel-group' . ($d['best'] ? ' is-best' : '') . '"><title>' . esc_html($tip) . '</title>';
            if ($d['best']) {
                $svg .= '<rect class="hw-deep-vel-band" x="' . esc_attr((string) ($slot + 6)) . '" y="14" width="58" height="140" rx="6" ry="6"/>';
            }
            if ($h24 > 0.0) {
                $svg .= '<rect class="hw-deep-bar hw-deep-bar--24h" x="' . esc_attr((string) ($slot + 14)) . '" y="' . esc_attr(hw_ad_deep_num(154.0 - $h24)) . '" width="18" height="' . esc_attr(hw_ad_deep_num($h24)) . '" rx="3" ry="3"/>';
            }
            if ($h72 > 0.0) {
                $svg .= '<rect class="hw-deep-bar hw-deep-bar--72h" x="' . esc_attr((string) ($slot + 36)) . '" y="' . esc_attr(hw_ad_deep_num(154.0 - $h72)) . '" width="18" height="' . esc_attr(hw_ad_deep_num($h72)) . '" rx="3" ry="3"/>';
            }
            $svg .= '</g>';
            $axis .= '<span class="hw-deep-day-lbl' . ($d['best'] ? ' is-best' : '') . '">' . esc_html($d['day']) . '</span>';
        }
        $body = '<div class="hw-deep-chart-scroll"><div class="hw-deep-vel-wrap">'
            . '<svg class="hw-deep-svg hw-deep-svg--vel" viewBox="0 0 490 172" role="img" aria-label="' . esc_attr__('Follower return velocity 24h and 72h by release day', 'default') . '">' . $svg . '</svg>'
            . '<div class="hw-deep-day-axis" aria-hidden="true">' . $axis . '</div></div></div>'
            . '<ul class="ap-legend hw-deep-legend"><li><i class="hu-ember"></i>' . esc_html__('24h return', 'default') . '</li><li><i class="hu-info"></i>' . esc_html__('72h return', 'default') . '</li></ul>';
        return hw_ad_deep_slab('s8 hw-deep-slab hw-deep-velocity', __('Release-Day Velocity', 'default'), $body, $chip);
    }
}

if (!function_exists('hw_ad_deep_render_silent_loyalists_slab')) {
    /** @param array<string,mixed> $data */
    function hw_ad_deep_render_silent_loyalists_slab(array $data): string {
        if (empty($data['available'])) {
            $reason = (string) ($data['reason'] ?? '') ?: __('Not enough high-completion readers yet.', 'default');
            return hw_ad_deep_slab('s4 hw-deep-slab hw-deep-silent-slab', __('Silent Loyalists', 'default'), hw_ad_deep_empty($reason));
        }
        $count = $data['count'] ?? $data['silent_loyalists'] ?? null;
        $share = $data['share_pct'] ?? $data['pct_of_high_completion'] ?? null;
        $track = is_numeric($share) ? hw_ad_deep_track((float) $share, 'hu-info') : '';
        $body = '<div class="hw-deep-silent">'
            . '<article class="ap-kpi hu-gold"><div class="ap-kt"><span>' . esc_html__('Silent loyalists', 'default') . '</span></div><strong>' . esc_html(hw_ad_deep_fmt_int($count)) . '</strong></article>'
            . '<article class="ap-kpi hu-info"><div class="ap-kt"><span>' . esc_html__('High-completion share', 'default') . '</span></div><strong>' . esc_html(hw_ad_deep_fmt_pct($share, 0)) . '</strong>' . $track . '</article>'
            . '</div>';
        return hw_ad_deep_slab('s4 hw-deep-slab hw-deep-silent-slab', __('Silent Loyalists', 'default'), $body);
    }
}

if (!function_exists('hw_ad_deep_render_source_retention_slab')) {
    /** @param array<string,mixed> $data */
    function hw_ad_deep_render_source_retention_slab(array $data): string {
        $rows = is_array($data['rows'] ?? null) ? $data['rows'] : (is_array($data['sources'] ?? null) ? $data['sources'] : []);
        if (empty($data['available']) || $rows === []) {
            $reason = (string) ($data['reason'] ?? '') ?: __('Not enough tracked promo or referral sessions yet.', 'default');
            return hw_ad_deep_slab('s12 hw-deep-slab hw-deep-sources', __('Source → Chapter 3 Retention', 'default'), hw_ad_deep_empty($reason));
        }
        $tr = '';
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $ch3 = $row['ch3_retention_pct'] ?? $row['chapter_3_retention_pct'] ?? null;
            $fconv = $row['follow_conversion_pct'] ?? $row['follow_pct'] ?? null;
            $tr .= '<tr><td class="ch"><span>' . esc_html((string) ($row['source'] ?? $row['label'] ?? '')) . '</span></td>'
                . '<td>' . esc_html(hw_ad_deep_fmt_int($row['sessions'] ?? null)) . '</td>'
                . '<td><div class="hw-deep-cell-bar">' . (is_numeric($ch3) ? hw_ad_deep_track((float) $ch3, 'hu-info') : '') . '<span>' . esc_html(hw_ad_deep_fmt_pct($ch3, 0)) . '</span></div></td>'
                . '<td><div class="hw-deep-cell-bar">' . (is_numeric($fconv) ? hw_ad_deep_track((float) $fconv, 'hu-ok') : '') . '<span>' . esc_html(hw_ad_deep_fmt_pct($fconv, 1)) . '</span></div></td></tr>';
        }
        $table = '<div class="ap-tw"><table class="ap-tb hw-deep-tb"><thead><tr>'
            . '<th>' . esc_html__('Source', 'default') . '</th><th>' . esc_html__('Sessions', 'default') . '</th>'
            . '<th>' . esc_html__('Ch. 3 Retention', 'default') . '</th><th>' . esc_html__('Follow Conversion', 'default') . '</th>'
            . '</tr></thead><tbody>' . $tr . '</tbody></table></div>';
        return hw_ad_deep_slab('s12 hw-deep-slab hw-deep-sources', __('Source → Chapter 3 Retention', 'default'), $table);
    }
}

if (!function_exists('hw_ad_deep_render_index_entities_slab')) {
    /** @param array<string,mixed> $data */
    function hw_ad_deep_render_index_entities_slab(array $data): string {
        if (empty($data['available'])) {
            return '';
        }
        $raw = is_array($data['rows'] ?? null) ? $data['rows'] : (is_array($data['entities'] ?? null) ? $data['entities'] : []);
        $types = [
            'character' => ['label' => __('Character', 'default'), 'hue' => 'hu-ember'],
            'location' => ['label' => __('Location', 'default'), 'hue' => 'hu-info'],
            'thread' => ['label' => __('Thread', 'default'), 'hue' => 'hu-gold'],
        ];
        $items = '';
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $type = sanitize_key((string) ($row['type'] ?? $row['entity_type'] ?? ''));
            $chapters = (int) ($row['chapters'] ?? $row['chapter_count'] ?? 0);
            if (!isset($types[$type]) || $chapters < 3) {
                continue;
            }
            $meta = $types[$type];
            $comp = $row['avg_completion_pct'] ?? $row['completion_pct'] ?? null;
            $items .= '<li class="hw-deep-entity-row">'
                . '<div class="hw-deep-entity-name"><span class="md-chip hw-deep-type ' . esc_attr($meta['hue']) . '">' . esc_html($meta['label']) . '</span>'
                . '<strong>' . esc_html((string) ($row['name'] ?? $row['title'] ?? '')) . '</strong></div>'
                . '<span class="hw-deep-entity-ch">' . esc_html(sprintf(__('%s ch', 'default'), number_format_i18n($chapters))) . '</span>'
                . '<div class="hw-deep-entity-comp">' . (is_numeric($comp) ? hw_ad_deep_track((float) $comp, $meta['hue']) : '') . '<em>' . esc_html(hw_ad_deep_fmt_pct($comp, 0)) . '</em></div>'
                . '<span class="hw-deep-entity-cm">' . esc_html(hw_ad_deep_fmt_dec($row['avg_comments_per_ch'] ?? $row['comments_per_ch'] ?? null, 1)) . '</span>'
                . '</li>';
        }
        if ($items === '') {
            return '';
        }
        $body = '<div class="hw-deep-entity-head" aria-hidden="true">'
            . '<span>' . esc_html__('Entity', 'default') . '</span><span>' . esc_html__('Chapters', 'default') . '</span>'
            . '<span>' . esc_html__('Avg complete', 'default') . '</span><span>' . esc_html__('Comments/ch', 'default') . '</span></div>'
            . '<ul class="hw-deep-entity-list">' . $items . '</ul>';
        return hw_ad_deep_slab('s12 hw-deep-slab hw-deep-entities', __('Index Entity Engagement', 'default'), $body);
    }
}

if (!function_exists('hw_ad_deep_render_retention_slabs')) {
    function hw_ad_deep_render_retention_slabs(int $story_id, int $days = 30): string {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return '';
        }
        $chapters = function_exists('hw_ad_analytics_chapter_ledger_rows') ? (array) hw_ad_analytics_chapter_ledger_rows($story_id) : [];
        $selected_ch = hw_ad_deep_dropoff_query_chapter();
        if ($selected_ch <= 0 && isset($chapters[0]['id'])) {
            $selected_ch = absint($chapters[0]['id']);
        }
        $out = '';
        $dropoff = hw_ad_deep_call(['hw_ad_deep_chapter_dropoff_bands', 'hw_ad_deep_chapter_dropoff', 'hw_ad_deep_dropoff_bands'], [$story_id, $selected_ch]);
        if ($dropoff !== null) {
            $out .= hw_ad_deep_render_dropoff_slab($story_id, $days, $dropoff, $chapters, $selected_ch);
        }
        $arcs = hw_ad_deep_call(['hw_ad_deep_arc_retention', 'hw_ad_deep_arc_rollup', 'hw_ad_deep_arc_volume_retention'], [$story_id]);
        if ($arcs !== null) {
            $out .= hw_ad_deep_render_arc_retention_slab($arcs);
        }
        $length = hw_ad_deep_call(['hw_ad_deep_length_sweet_spot', 'hw_ad_deep_length_bands'], [$story_id]);
        if ($length === null && is_array($arcs) && is_array($arcs['length_bands'] ?? null)) {
            $length = ['available' => !empty($arcs['length_bands']), 'bands' => $arcs['length_bands'], 'sweet_spot_key' => (string) ($arcs['sweet_spot_key'] ?? '')];
        }
        if ($length !== null) {
            $out .= hw_ad_deep_render_length_sweet_spot_slab($length);
        }
        $binge = hw_ad_deep_call(['hw_ad_deep_binge_conversion', 'hw_ad_deep_binge_and_silent', 'hw_ad_deep_binge_to_wait'], [$story_id]);
        if ($binge !== null) {
            $out .= hw_ad_deep_render_binge_slab($binge);
        }
        return $out;
    }
}

if (!function_exists('hw_ad_deep_render_audience_slabs')) {
    function hw_ad_deep_render_audience_slabs(int $story_id, int $days = 30): string {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return '';
        }
        $out = '';
        $velocity = hw_ad_deep_call(['hw_ad_deep_release_velocity', 'hw_ad_deep_release_day_velocity'], [$story_id]);
        if ($velocity !== null) {
            $out .= hw_ad_deep_render_release_velocity_slab($velocity);
        }
        $silent = hw_ad_deep_call(['hw_ad_deep_silent_loyalists', 'hw_ad_deep_binge_and_silent'], [$story_id]);
        if ($silent !== null) {
            $out .= hw_ad_deep_render_silent_loyalists_slab($silent);
        }
        $sources = hw_ad_deep_call(['hw_ad_deep_source_ch3_retention', 'hw_ad_deep_attribution_funnel', 'hw_ad_deep_source_retention'], [$story_id, $days]);
        if ($sources !== null) {
            $out .= hw_ad_deep_render_source_retention_slab($sources);
        }
        return $out;
    }
}

if (!function_exists('hw_ad_deep_render_chapters_slabs')) {
    function hw_ad_deep_render_chapters_slabs(int $story_id): string {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return '';
        }
        $entities = hw_ad_deep_call(['hw_ad_deep_index_entity_engagement', 'hw_ad_deep_entity_engagement'], [$story_id]);
        return $entities !== null ? hw_ad_deep_render_index_entities_slab($entities) : '';
    }
}
