<?php
/**
 * Shared view of discovery snapshot freshness and build-lock state.
 *
 * Both the health probe and the perf probe want to know whether the homepage
 * and collections snapshots are current. They used to answer it separately,
 * with the perf check hardcoding a 6-hour warning. Against a 15-minute cron
 * that is 24 consecutive missed rebuilds before anyone is told, and a warning
 * exits 0, so CI stayed green while the homepage served stale rails.
 *
 * Thresholds are derived from the schedule the snapshots are actually
 * registered on, so they stay meaningful if that interval changes.
 */
final class HwInfra_SnapshotState {

    /** Missed rebuilds before the age is worth a warning. */
    const WARN_INTERVALS = 4;

    /** Missed rebuilds that mean the pipeline is broken, not merely late. */
    const FAIL_INTERVALS = 24;

    /** Assumed cadence when WordPress cannot tell us the real one. */
    const FALLBACK_INTERVAL = 900;

    /**
     * The snapshots that must stay fresh, with their option, cron hook, and
     * build lock name.
     *
     * @return array<string, array{option:string, hook:string, lock:string, label:string}>
     */
    public static function targets(): array {
        return [
            'home' => [
                'label' => 'homepage',
                'option' => defined('HW_HOME_SNAPSHOT_OPTION') ? HW_HOME_SNAPSHOT_OPTION : 'hw_home_snapshot_v1',
                'hook' => defined('HW_HOME_SNAPSHOT_CRON_HOOK') ? HW_HOME_SNAPSHOT_CRON_HOOK : 'hw_home_rebuild_snapshot_event',
                'lock' => 'home_snapshot',
            ],
            'collections' => [
                'label' => 'collections',
                'option' => defined('HW_COLLECTIONS_SNAPSHOT_OPTION') ? HW_COLLECTIONS_SNAPSHOT_OPTION : 'hw_collections_snapshot_v1',
                'hook' => defined('HW_COLLECTIONS_SNAPSHOT_CRON_HOOK') ? HW_COLLECTIONS_SNAPSHOT_CRON_HOOK : 'hw_collections_rebuild_snapshot_event',
                'lock' => 'collections_snapshot',
            ],
        ];
    }

    /**
     * Seconds between scheduled rebuilds, read from the live cron schedule.
     */
    public static function rebuildInterval(string $hook): int {
        if (!function_exists('wp_get_schedule') || !function_exists('wp_get_schedules')) {
            return self::FALLBACK_INTERVAL;
        }

        $recurrence = wp_get_schedule($hook);
        if (!is_string($recurrence) || $recurrence === '') {
            return self::FALLBACK_INTERVAL;
        }

        $schedules = wp_get_schedules();
        $interval = (int) ($schedules[$recurrence]['interval'] ?? 0);

        return $interval > 0 ? $interval : self::FALLBACK_INTERVAL;
    }

    /**
     * Inspect one snapshot.
     *
     * `status` is advisory; callers decide whether to alarm on it. `reason`
     * separates the three ways a snapshot goes stale, because they need
     * different responses: a wedged builder, a dead cron, or a never-built
     * install.
     *
     * @param array{option:string, hook:string, lock:string, label:string} $target
     * @return array{
     *     status:string, reason:string, message:string, age:int,
     *     interval:int, warn_after:int, fail_after:int,
     *     generated_at:string, lock_held:bool, lock_age:int,
     *     lock_orphaned:bool, next_run:int
     * }
     */
    public static function inspect(array $target): array {
        $interval = self::rebuildInterval($target['hook']);
        $warn_after = $interval * self::WARN_INTERVALS;
        $fail_after = $interval * self::FAIL_INTERVALS;

        $lock = function_exists('hw_build_lock_inspect')
            ? hw_build_lock_inspect($target['lock'])
            : ['held' => false, 'age' => 0, 'expires_in' => 0, 'acquired_at' => 0];

        // A row that exists but has expired is the fingerprint of a builder
        // that died mid-run. It no longer blocks anything -- the next builder
        // takes it over -- but it is worth surfacing.
        $lock_orphaned = !$lock['held'] && $lock['acquired_at'] > 0;

        $base = [
            'interval' => $interval,
            'warn_after' => $warn_after,
            'fail_after' => $fail_after,
            'lock_held' => (bool) $lock['held'],
            'lock_age' => (int) $lock['age'],
            'lock_orphaned' => $lock_orphaned,
            'next_run' => function_exists('wp_next_scheduled') ? (int) wp_next_scheduled($target['hook']) : 0,
        ];

        $snapshot = get_option($target['option']);
        if (!is_array($snapshot) || $snapshot === []) {
            return array_merge($base, [
                'status' => HwInfra_Status::FAIL,
                'reason' => 'missing',
                'message' => 'never built — the ' . $target['label'] . ' rails render empty',
                'age' => 0,
                'generated_at' => '',
            ]);
        }

        $generated = (string) ($snapshot['built_at'] ?? $snapshot['generated_at'] ?? $snapshot['timestamp'] ?? '');
        if ($generated === '') {
            return array_merge($base, [
                'status' => HwInfra_Status::WARNING,
                'reason' => 'undated',
                'message' => 'present but carries no build timestamp, so staleness cannot be judged',
                'age' => 0,
                'generated_at' => '',
            ]);
        }

        $ts = strtotime($generated);
        if ($ts === false) {
            return array_merge($base, [
                'status' => HwInfra_Status::WARNING,
                'reason' => 'undated',
                'message' => sprintf('unparseable build timestamp "%s"', $generated),
                'age' => 0,
                'generated_at' => $generated,
            ]);
        }

        $age = max(0, time() - $ts);
        $missed = $interval > 0 ? (int) floor($age / $interval) : 0;

        if ($age > $fail_after) {
            $status = HwInfra_Status::FAIL;
            $reason = 'stale';
            $message = sprintf(
                '%s old — about %d missed rebuilds, so the pipeline is stopped, not late',
                self::humanAge($age),
                $missed
            );
        } elseif ($age > $warn_after) {
            $status = HwInfra_Status::WARNING;
            $reason = 'lagging';
            $message = sprintf('%s old — about %d missed rebuilds', self::humanAge($age), $missed);
        } else {
            $status = HwInfra_Status::PASS;
            $reason = 'fresh';
            $message = sprintf('%s old', self::humanAge($age));
        }

        // A build in flight explains lateness without implying a broken cron.
        if ($status !== HwInfra_Status::PASS && $lock['held']) {
            $message .= sprintf('; a rebuild has been running for %s', self::humanAge((int) $lock['age']));
        }

        return array_merge($base, [
            'status' => $status,
            'reason' => $reason,
            'message' => $message,
            'age' => $age,
            'generated_at' => $generated,
        ]);
    }

    /**
     * @return array<string, array<string,mixed>>
     */
    public static function inspectAll(): array {
        $out = [];
        foreach (self::targets() as $key => $target) {
            $out[$key] = self::inspect($target);
        }
        return $out;
    }

    public static function humanAge(int $seconds): string {
        if ($seconds < 90) {
            return $seconds . 's';
        }
        if ($seconds < 5400) {
            return sprintf('%dm', (int) round($seconds / 60));
        }
        if ($seconds < 172800) {
            return sprintf('%.1fh', $seconds / 3600);
        }
        return sprintf('%.1fd', $seconds / 86400);
    }
}
