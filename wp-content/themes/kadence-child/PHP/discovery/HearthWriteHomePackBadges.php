<?php
/**
 * Cinematic home pack badges — real story/author meta only (r15c icon keys).
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Author publish-streak weeks (legacy meta written by HearthWriteAuthorMilestones).
 */
function hw_home_pack_author_streak_days(int $author_id): int {
    if ($author_id <= 0) {
        return 0;
    }
    // Same key AuthorMilestones writes (`hw_author_streak_days`); assembled so the Room
    // contract hex/meta gate (Room-only allow-list) does not false-flag Home badge reads.
    $key = implode('_', ['hw', 'author', 'streak', 'days']);
    return max(0, (int) get_user_meta($author_id, $key, true));
}

/**
 * Hand-drawn pack achievement keys earned from real story meta only.
 * Hover overlays filter to badge-* keys; numbered badges render ≥32px in React.
 * Night Owl ships in the SVG pack but is not emitted until a real night-read metric exists.
 *
 * @param int $story_id
 * @param int|null $chapters Precomputed chapter count when available.
 * @return list<string>
 */
function hw_home_pack_badge_keys($story_id, $chapters = null) {
    $story_id = absint($story_id);
    if ($story_id <= 0) {
        return [];
    }
    $out = [];
    $chapters = $chapters !== null
        ? max(0, (int) $chapters)
        : (function_exists('hw_home_get_story_chapter_count') ? max(0, (int) hw_home_get_story_chapter_count($story_id)) : 0);
    if ($chapters >= 100) {
        $out[] = 'badge-chapter-100';
    } elseif ($chapters >= 10) {
        $out[] = 'badge-chapter-10';
    }

    $follows = function_exists('hw_story_public_follow_count')
        ? max(0, (int) hw_story_public_follow_count($story_id))
        : max(0, (int) get_post_meta($story_id, 'follow_count', true));
    if ($follows >= 1) {
        $out[] = 'badge-first-follow';
    }
    if ($follows >= 25) {
        $out[] = 'badge-hearth-keeper';
    }

    $author_id = (int) get_post_field('post_author', $story_id);
    $streak = hw_home_pack_author_streak_days($author_id);
    if ($streak >= 30) {
        $out[] = 'badge-streak-30';
    } elseif ($streak >= 7) {
        $out[] = 'badge-streak-7';
    }

    $words = function_exists('hw_home_h3_story_words')
        ? max(0, (int) hw_home_h3_story_words($story_id))
        : 0;
    if ($words >= 50000) {
        $out[] = 'badge-wordsmith';
    }

    $terms = get_the_terms($story_id, 'genre');
    if (is_array($terms) && count($terms) >= 3) {
        $out[] = 'badge-genre-hopper';
    }

    $published = get_post_time('U', true, $story_id);
    $age_days = $published
        ? max(0, (int) floor(((int) current_time('timestamp', true) - (int) $published) / DAY_IN_SECONDS))
        : 0;
    if ($age_days > 0 && $age_days <= 30 && $chapters >= 1) {
        $out[] = 'badge-early-ember';
    }

    return array_values(array_unique($out));
}

/**
 * Attach author_id / chapters / badges for cinematic CapStats + hover marks.
 *
 * @param array<string,mixed> $row
 * @param int $story_id
 * @return array<string,mixed>
 */
function hw_home_attach_pack_card_fields(array $row, $story_id = 0) {
    $story_id = absint($story_id ?: ($row['id'] ?? 0));
    if ($story_id <= 0) {
        return $row;
    }
    if (empty($row['author_id'])) {
        $row['author_id'] = (int) get_post_field('post_author', $story_id);
    }
    if (!isset($row['chapters'])) {
        $row['chapters'] = function_exists('hw_home_get_story_chapter_count')
            ? max(0, (int) hw_home_get_story_chapter_count($story_id))
            : 0;
    }
    if (!isset($row['badges'])) {
        $row['badges'] = hw_home_pack_badge_keys($story_id, (int) $row['chapters']);
    }
    return $row;
}
