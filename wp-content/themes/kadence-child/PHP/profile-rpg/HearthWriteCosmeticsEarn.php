<?php
/**
 * Config-driven cosmetic earn rules (no hardcoded item grants in app logic).
 *
 * Rules live in hw_cosmetic_earn_rules; evaluators match milestone_type + meta.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_cosmetics_earn_rules_for')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_cosmetics_earn_rules_for($milestone_type) {
        global $wpdb;
        $milestone_type = sanitize_key((string) $milestone_type);
        if ($milestone_type === '') {
            return [];
        }
        $tbl = hw_cosmetics_table('hw_cosmetic_earn_rules');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE milestone_type = %s AND is_active = 1",
            $tbl,
            $milestone_type
        ), ARRAY_A);
        $out = [];
        foreach ((array) $rows as $row) {
            $meta = [];
            if (!empty($row['meta_json'])) {
                $decoded = json_decode((string) $row['meta_json'], true);
                if (is_array($decoded)) {
                    $meta = $decoded;
                }
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'rule_key' => (string) ($row['rule_key'] ?? ''),
                'milestone_type' => (string) ($row['milestone_type'] ?? ''),
                'threshold' => (int) ($row['threshold'] ?? 1),
                'item_id' => (int) ($row['item_id'] ?? 0),
                'meta' => $meta,
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_cosmetics_earn_chapter_complete_count')) {
    function hw_cosmetics_earn_chapter_complete_count($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return 0;
        }
        return (int) get_user_meta($user_id, 'hw_cosmetic_chapters_complete', true);
    }
}

if (!function_exists('hw_cosmetics_earn_bump_chapter_complete')) {
    function hw_cosmetics_earn_bump_chapter_complete($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return 0;
        }
        $n = hw_cosmetics_earn_chapter_complete_count($user_id) + 1;
        update_user_meta($user_id, 'hw_cosmetic_chapters_complete', $n);
        return $n;
    }
}

if (!function_exists('hw_cosmetics_earn_evaluate')) {
    /**
     * Evaluate all active rules for a milestone against a context payload.
     *
     * @param array<string,mixed> $context
     * @return list<array{rule_key:string,item_id:int,ok:bool}>
     */
    function hw_cosmetics_earn_evaluate($user_id, $milestone_type, array $context = []) {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !function_exists('hw_cosmetics_grant')) {
            return [];
        }
        $results = [];
        foreach (hw_cosmetics_earn_rules_for($milestone_type) as $rule) {
            $item_id = (int) $rule['item_id'];
            if ($item_id <= 0) {
                continue;
            }
            $item = function_exists('hw_cosmetics_get_item') ? hw_cosmetics_get_item($item_id) : null;
            if (!$item || empty($item['is_active'])) {
                continue;
            }

            $match = false;
            switch ((string) $rule['milestone_type']) {
                case 'chapter_complete_count':
                    $count = isset($context['count'])
                        ? (int) $context['count']
                        : hw_cosmetics_earn_chapter_complete_count($user_id);
                    $match = $count >= max(1, (int) $rule['threshold']);
                    break;

                case 'author_follow':
                    $author_id = absint($context['author_id'] ?? 0);
                    $meta = $rule['meta'];
                    if (!empty($meta['any_author'])) {
                        $match = $author_id > 0;
                    } elseif (!empty($meta['tied_author_id'])) {
                        $match = $author_id === absint($meta['tied_author_id']);
                    } elseif (!empty($item['meta']['tied_author_id'])) {
                        $match = $author_id === absint($item['meta']['tied_author_id']);
                    } elseif (!empty($item['meta']['any_author'])) {
                        $match = $author_id > 0;
                    }
                    break;

                case 'badge_tier':
                    $family = sanitize_key((string) ($context['family'] ?? ''));
                    $tier = (int) ($context['tier'] ?? 0);
                    $need_family = sanitize_key((string) ($rule['meta']['family'] ?? ''));
                    $need_tier = (int) ($rule['meta']['tier'] ?? $rule['threshold']);
                    $match = $family !== '' && $family === $need_family && $tier >= $need_tier;
                    break;

                default:
                    /**
                     * Allow extensions without editing this switch.
                     *
                     * @param bool               $match
                     * @param array<string,mixed> $rule
                     * @param array<string,mixed> $context
                     * @param int                $user_id
                     */
                    $match = (bool) apply_filters(
                        'hw_cosmetics_earn_rule_match',
                        false,
                        $rule,
                        $context,
                        $user_id
                    );
                    break;
            }

            if (!$match) {
                continue;
            }

            $via = 'earned';
            if (($item['source_type'] ?? '') === 'author_tied') {
                $via = 'author_tied';
            }
            $grant = hw_cosmetics_grant($user_id, $item_id, $via);
            $results[] = [
                'rule_key' => (string) $rule['rule_key'],
                'item_id' => $item_id,
                'ok' => !empty($grant['ok']),
            ];
        }
        return $results;
    }
}

/* ---- Hooks into existing signals ---- */

add_action('hw_progression_xp_granted', static function ($user_id, $track, $amount, $reason, $total) {
    unset($track, $amount, $total);
    $user_id = absint($user_id);
    $reason = sanitize_key((string) $reason);
    if ($user_id <= 0 || $reason !== 'chapter_complete') {
        return;
    }
    $count = hw_cosmetics_earn_bump_chapter_complete($user_id);
    hw_cosmetics_earn_evaluate($user_id, 'chapter_complete_count', ['count' => $count]);
}, 20, 5);

add_action('hw_progression_badge_awarded', static function ($user_id, $family, $tier, $track) {
    unset($track);
    hw_cosmetics_earn_evaluate(absint($user_id), 'badge_tier', [
        'family' => sanitize_key((string) $family),
        'tier' => (int) $tier,
    ]);
}, 20, 4);

add_action('hw_user_followed', static function ($follower_id, $followee_id) {
    hw_cosmetics_earn_evaluate(absint($follower_id), 'author_follow', [
        'author_id' => absint($followee_id),
    ]);
}, 20, 2);
