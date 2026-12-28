<?php
/**
 * Homepage continue-reading, reading ritual, and update enrichment helpers.
 * Loaded by HearthWriteHomepage.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * @return array<string,mixed>|null
 * @param mixed $last_at
 * @param mixed $story_id
 */
function hw_home_build_continue_card($story_id, $last_at = '') {
    $story_id = absint($story_id);
    if ($story_id <= 0) {
        return null;
    }
    $story = hw_home_get_story_card_data($story_id);
    if (!$story) {
        return null;
    }
    $continue_url = '';
    if (function_exists('hw_get_continue_reading_url')) {
        $continue_url = (string) hw_get_continue_reading_url($story_id);
    }
    if ($continue_url === '') {
        $first_chapter = hw_home_get_first_published_chapter_row($story_id);
        $continue_url = $first_chapter ? (string) $first_chapter['url'] : (string) $story['url'];
    }
    $last_read_chapter_id = function_exists('hw_get_last_read_chapter_id') ? (int) hw_get_last_read_chapter_id($story_id) : 0;
    $last_chapter_title = '';
    $chapter_preview = '';
    $preview_chapter_id = 0;
    if ($last_read_chapter_id > 0 && get_post_status($last_read_chapter_id) === 'publish') {
        $last_chapter_title = (string) get_the_title($last_read_chapter_id);
        $preview_chapter_id = $last_read_chapter_id;
    } else {
        $latest = hw_home_get_latest_published_chapter_row($story_id);
        if ($latest) {
            $last_chapter_title = (string) ($latest['display'] ?? $latest['title'] ?? '');
            $preview_chapter_id = !empty($latest['id']) ? (int) $latest['id'] : 0;
        }
    }
    if ($preview_chapter_id <= 0) {
        $first_chapter = hw_home_get_first_published_chapter_row($story_id);
        if ($first_chapter && !empty($first_chapter['id'])) {
            $preview_chapter_id = (int) $first_chapter['id'];
            if ($last_chapter_title === '') {
                $last_chapter_title = (string) ($first_chapter['display'] ?? $first_chapter['title'] ?? get_the_title($preview_chapter_id));
            }
        }
    }
    if ($preview_chapter_id > 0) {
        $raw = (string) get_post_field('post_content', $preview_chapter_id);
        $chapter_preview = (string) wp_trim_words(wp_strip_all_tags($raw), 14, '…');
    }
    $last_read_hours = 0;
    $last_at = sanitize_text_field((string) $last_at);
    if ($last_at !== '') {
        $ts = strtotime($last_at);
        if ($ts) {
            $last_read_hours = max(1, (int) floor((current_time('timestamp') - $ts) / HOUR_IN_SECONDS));
        }
    }
    if ($last_read_hours <= 0 && function_exists('hw_find_interaction')) {
        $rk = function_exists('hw_peek_user_or_guest_key')
            ? sanitize_text_field((string) hw_peek_user_or_guest_key())
            : ((is_user_logged_in() || !empty($_COOKIE['hw_guest_key'])) && function_exists('hw_current_user_or_guest_key')
                ? sanitize_text_field((string) hw_current_user_or_guest_key())
                : '');
        if ($rk !== '') {
            $pid = (int) hw_find_interaction($story_id, 'chapter_progress', $rk);
            if ($pid > 0) {
                $touch = (string) get_post_meta($pid, 'hw_last_session_activity_at', true);
                if ($touch === '') {
                    $touch = (string) get_post_field('post_modified', $pid);
                }
                $ts = $touch ? strtotime($touch) : 0;
                if ($ts) {
                    $last_read_hours = max(1, (int) floor((current_time('timestamp') - $ts) / HOUR_IN_SECONDS));
                }
            }
        }
    }
    $progress_percent = 0;
    if (function_exists('hw_library_progress_meta')) {
        $meta = hw_library_progress_meta($story_id);
        $progress_percent = max(0, min(100, (int) ($meta['progress_pct'] ?? 0)));
        if ($last_chapter_title === '' && !empty($meta['chapter_label'])) {
            $last_chapter_title = (string) $meta['chapter_label'];
        }
    } elseif (function_exists('hw_hero_reader_completed_chapters_for_story')) {
        $completed = max(0, (int) hw_hero_reader_completed_chapters_for_story($story_id));
        $total = hw_home_get_story_chapter_count($story_id);
        if ($total > 0) {
            $progress_percent = max(0, min(100, (int) round(($completed / $total) * 100)));
        }
    }
    return [
        'id' => $story_id,
        'title' => $story['title'],
        'cover' => $story['cover'],
        'url' => $continue_url,
        'author' => (string) ($story['author'] ?? ''),
        'last_chapter' => $last_chapter_title,
        'chapter_preview' => $chapter_preview,
        'last_hours' => $last_read_hours,
        'progress' => $progress_percent,
    ];
}

/**
 * @return mixed
 */
function hw_home_get_continue_reading_card() {
    $cards = hw_home_get_continue_reading_cards(1);
    return !empty($cards[0]) ? $cards[0] : null;
}

/**
 * @return list<array<string,mixed>>
 * @param mixed $limit
 */
function hw_home_get_continue_reading_cards($limit = 4) {
    $limit = max(1, min(8, (int) $limit));
    $reader_key = function_exists('hw_peek_user_or_guest_key')
        ? sanitize_text_field((string) hw_peek_user_or_guest_key())
        : ((is_user_logged_in() || !empty($_COOKIE['hw_guest_key'])) && function_exists('hw_current_user_or_guest_key')
            ? sanitize_text_field((string) hw_current_user_or_guest_key())
            : '');
    // Cookieless logged-out guests have no reading history; short-circuit without
    // minting hw_guest_key so GET /hw/v1/home stays anonymous and cacheable.
    if ($reader_key === '') {
        return [];
    }
    $cards = [];
    $seen = [];
    if (function_exists('hw_library_continue_items')) {
        foreach (hw_library_continue_items($reader_key, $limit) as $raw) {
            $sid = (int) ($raw['story_id'] ?? 0);
            if ($sid <= 0 || isset($seen[$sid])) {
                continue;
            }
            $card = hw_home_build_continue_card($sid, (string) ($raw['last_at'] ?? ''));
            if (!$card) {
                continue;
            }
            $seen[$sid] = true;
            $cards[] = $card;
            if (count($cards) >= $limit) {
                return $cards;
            }
        }
    }
    $fallback_ids = [];
    $featured_id = (int) hw_home_get_featured_story_id();
    if ($featured_id > 0) {
        $fallback_ids[] = $featured_id;
    }
    foreach (hw_home_get_snapshot_section_ids('recent_ids') as $sid) {
        $fallback_ids[] = (int) $sid;
    }
    foreach (hw_home_get_snapshot_section_ids('trending_ids') as $sid) {
        $fallback_ids[] = (int) $sid;
    }
    foreach ($fallback_ids as $sid) {
        if ($sid <= 0 || isset($seen[$sid])) {
            continue;
        }
        $card = hw_home_build_continue_card($sid);
        if (!$card) {
            continue;
        }
        $seen[$sid] = true;
        $cards[] = $card;
        if (count($cards) >= $limit) {
            break;
        }
    }
    return $cards;
}

/**
 * @return array{streak_days:int,in_progress:int,library_url:string,continue_url:string,week_marks:list<int>}
 * @param mixed $continue_count
 * @param mixed $continue_url
 */
function hw_home_get_reading_ritual($continue_count = 0, $continue_url = '') {
    $uid = get_current_user_id();
    // Read-only: streak ticks only from real reading (chapter completion), not Home visits.
    $streak = $uid > 0 ? max(0, (int) get_user_meta($uid, 'hw_reader_streak_days', true)) : 0;
    $library = function_exists('hw_get_page_url_by_path')
        ? hw_get_page_url_by_path('library', '/library/')
        : home_url('/library/');
    $continue_url = is_string($continue_url) ? trim($continue_url) : '';
    if ($continue_url === '') {
        $continue_url = (string) $library;
    }

    $marks = array_fill(0, 7, 0);
    if ($uid > 0 && $streak > 0) {
        try {
            $tz = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
            $now = new DateTimeImmutable('now', $tz);
            $n = max(1, min(7, (int) $now->format('N')));
            $monday = $now->modify('-' . ($n - 1) . ' days')->setTime(0, 0, 0);
            $active = [];
            $log = get_user_meta($uid, 'hw_reader_streak_day_log', true);
            if (is_array($log)) {
                foreach ($log as $day) {
                    $day = (string) $day;
                    if ($day !== '') {
                        $active[$day] = true;
                    }
                }
            }
            $last = (string) get_user_meta($uid, 'hw_reader_streak_last_day', true);
            if ($last === '') {
                $last = $now->format('Y-m-d');
            }
            // Ensure the consecutive streak window ending at last_day is present.
            $cursor = DateTimeImmutable::createFromFormat('Y-m-d', $last, $tz) ?: $now;
            for ($i = 0; $i < min(7, $streak); $i++) {
                $active[$cursor->modify('-' . $i . ' day')->format('Y-m-d')] = true;
            }
            for ($i = 0; $i < 7; $i++) {
                $day = $monday->modify('+' . $i . ' day')->format('Y-m-d');
                if (!empty($active[$day])) {
                    $marks[$i] = 1;
                }
            }
            // Streak window can sit entirely before this Mon–Sun (e.g. Fri–Sun when
            // viewing Monday before touch). Never return streak_days>0 with an empty row.
            if (array_sum($marks) === 0) {
                $today_idx = max(0, min(6, (int) $now->format('N') - 1));
                $filled = min(7, max(0, (int) $streak));
                for ($i = 0; $i < $filled; $i++) {
                    $marks[($today_idx - $i + 7) % 7] = 1;
                }
            }
        } catch (Exception $e) {
            $today = max(1, min(7, (int) current_time('N'))) - 1;
            $filled = min(7, max(0, $streak));
            for ($i = 0; $i < $filled; $i++) {
                $idx = ($today - $i + 7) % 7;
                $marks[$idx] = 1;
            }
        }
    }

    return [
        'streak_days' => max(0, (int) $streak),
        'in_progress' => max(0, (int) $continue_count),
        'library_url' => (string) $library,
        'continue_url' => $continue_url,
        'week_marks' => $marks,
    ];
}

/**
 * Attach one showcase story per genre tile from already-hydrated card pools (no ranking SQL).
 *
 * @param list<array<string,mixed>> $genres
 * @param list<array<string,mixed>> $pools
 * @return list<array<string,mixed>>
 */
function hw_home_attach_genre_showcase_stories($genres, $pools) {
    if (!is_array($genres) || !$genres) {
        return [];
    }
    $pools = is_array($pools) ? $pools : [];
    $out = [];
    foreach ($genres as $tile) {
        if (!is_array($tile)) {
            continue;
        }
        $bucket = strtolower((string) ($tile['bucket'] ?? ''));
        $slug = strtolower((string) ($tile['slug'] ?? ''));
        $name = strtolower((string) ($tile['name'] ?? ''));
        $needles = array_values(array_unique(array_filter([
            $bucket,
            str_replace('_', '-', $bucket),
            str_replace('-', '_', $bucket),
            $slug,
            str_replace('-', '_', $slug),
            $name,
        ])));
        if ($bucket === 'sci_fi' || $slug === 'science-fiction' || $slug === 'sci-fi') {
            $needles = array_merge($needles, ['sci-fi', 'sci_fi', 'scifi', 'science fiction', 'science-fiction']);
        }
        $story = null;
        foreach ($pools as $card) {
            if (!is_array($card) || (int) ($card['id'] ?? 0) === 0) {
                continue;
            }
            $labels = [];
            if (!empty($card['genre'])) {
                $labels[] = strtolower((string) $card['genre']);
            }
            foreach ((array) ($card['genres'] ?? []) as $label) {
                $labels[] = strtolower((string) $label);
            }
            foreach ($labels as $label) {
                $norm = str_replace([' ', '-'], '_', $label);
                foreach ($needles as $needle) {
                    $n = str_replace([' ', '-'], '_', $needle);
                    if ($label === $needle || $norm === $n || strpos($norm, $n) !== false || strpos($n, $norm) !== false) {
                        $story = $card;
                        break 3;
                    }
                }
            }
        }
        $tile['story'] = $story;
        $out[] = $tile;
    }
    return $out;
}

/**
 * @param list<array<string,mixed>> $stories
 * @return list<array<string,mixed>>
 * @param mixed $limit
 */
function hw_home_enrich_update_cards($stories, $limit = 6) {
    $out = [];
    foreach ((array) $stories as $story) {
        if (!is_array($story) || (int) ($story['id'] ?? 0) <= 0) {
            continue;
        }
        $sid = (int) $story['id'];
        $chapter = hw_home_get_latest_published_chapter_row($sid);
        $story['last_chapter'] = $chapter ? (string) ($chapter['display'] ?? $chapter['title'] ?? '') : '';
        $story['chapter_url'] = $chapter ? (string) ($chapter['url'] ?? '') : '';
        // Relative time from the latest chapter's GMT post date only (never invent).
        // Pre-1970 classics have negative Unix timestamps — still valid.
        $ch_ts = $chapter ? (int) ($chapter['ts'] ?? 0) : 0;
        $stamp = hw_home_update_stamp($chapter ? $ch_ts : 0);
        $story['updated_label'] = $stamp['label'];
        $story['updated_title'] = $stamp['title'];
        $story = function_exists('hw_home_attach_pack_card_fields')
            ? hw_home_attach_pack_card_fields($story, $sid)
            : $story;
        $out[] = $story;
        if (count($out) >= $limit) {
            break;
        }
    }
    return $out;
}

/**
 * Compact “LAST READ … AGO” badge for homepage Continue Reading.
 * Hours → days (24h+) → weeks (7d+) → months (30d+) → years (365d+).
 *
 * @param int $hours Hours since last read (minimum 1).
 * @return string
 */
function hw_home_format_continue_last_read_label($hours) {
    $hours = max(1, (int) $hours);
    if ($hours < 24) {
        return sprintf(__('LAST READ %dH AGO', 'default'), $hours);
    }
    $days = max(1, (int) floor($hours / 24));
    if ($days < 7) {
        return sprintf(__('LAST READ %dD AGO', 'default'), $days);
    }
    if ($days < 30) {
        $weeks = max(1, (int) floor($days / 7));
        return sprintf(__('LAST READ %dW AGO', 'default'), $weeks);
    }
    if ($days < 365) {
        $months = max(1, (int) floor($days / 30));
        return sprintf(__('LAST READ %dMO AGO', 'default'), $months);
    }
    $years = max(1, (int) floor($days / 365));
    return sprintf(__('LAST READ %dY AGO', 'default'), $years);
}
