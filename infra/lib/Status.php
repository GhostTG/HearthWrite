<?php
/**
 * Shared status helpers for HearthWrite infra reports.
 */
final class HwInfra_Status {
    public const PASS = 'pass';
    public const WARNING = 'warning';
    public const FAIL = 'fail';
    public const SKIP = 'skip';

    /** @param list<string> $statuses */
    public static function worst(array $statuses): string {
        $rank = [self::PASS => 0, self::SKIP => 0, self::WARNING => 1, self::FAIL => 2];
        $worst = self::PASS;
        foreach ($statuses as $s) {
            $s = (string) $s;
            if (!isset($rank[$s])) {
                continue;
            }
            if ($rank[$s] > $rank[$worst]) {
                $worst = $s;
            }
        }
        return $worst;
    }

    public static function exitCode(string $overall): int {
        if ($overall === self::FAIL) {
            return 1;
        }
        return 0;
    }
}
