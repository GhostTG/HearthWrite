<?php
declare(strict_types=1);

use Brain\Monkey\Functions;

/**
 * Unit tests for Wave 1C Moderation Phase 2:
 * - HW_MODERATION_DB_VERSION 1.1.0 & hw_moderation_appeals schema
 * - Commons Trust priority weighting (base 100 -> cap 250, strictly Commons Trust, no XP/badges)
 * - Queue ordering (weight DESC, created_at ASC)
 * - Appeal submission rules (subject user only, removed/banned only, 1 appeal per queue item)
 * - Appeal resolution (uphold & overturn + audit logging + UGC ban lift)
 * - Daily SLA digest cron (sends only when >24h overdue, throttled via 24h transient)
 * - Admin priority badge & AJAX registry descriptors
 *
 * @package HearthWrite
 */
final class ModerationPriorityTest extends HearthwriteUnitTestCase {

    protected function set_up(): void {
        parent::set_up();

        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }
        if (!defined('DAY_IN_SECONDS')) {
            define('DAY_IN_SECONDS', 86400);
        }
        if (!defined('HOUR_IN_SECONDS')) {
            define('HOUR_IN_SECONDS', 3600);
        }

        Functions\stubEscapeFunctions();
        Functions\stubTranslationFunctions();
        Functions\when('add_shortcode')->justReturn(null);
        Functions\when('sanitize_text_field')->returnArg();
        Functions\when('sanitize_textarea_field')->returnArg();
        Functions\when('sanitize_email')->returnArg();
        Functions\when('sanitize_key')->alias(static function ($key): string {
            return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $key) ?? '');
        });
        Functions\when('absint')->alias(static fn($v): int => abs((int) $v));
        Functions\when('wp_unslash')->returnArg();
        Functions\when('wp_json_encode')->alias(static fn($v): string => (string) json_encode($v));
        Functions\when('current_time')->alias(static fn($type = 'mysql') => $type === 'timestamp' ? 1767312000 : '2026-01-02 00:00:00');
        Functions\when('get_option')->alias(static function ($key, $default = false) {
            if ($key === 'hw_moderation_db_v') {
                return '1.1.0';
            }
            if ($key === 'admin_email') {
                return 'ops@hearthwrite.test';
            }
            return $default;
        });
        Functions\when('admin_url')->alias(static fn($path = ''): string => 'https://hearthwrite.test/wp-admin/' . ltrim((string) $path, '/'));
    }

    protected function tear_down(): void {
        unset($GLOBALS['wpdb']);
        parent::tear_down();
    }

    private function themePhp(string $rel): string {
        return dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/' . $rel;
    }

    /**
     * Minimal fake $wpdb capturing SQL queries, inserts, and updates.
     *
     * @param array<string,callable> $handlers
     */
    private function makeFakeWpdb(array $handlers = []): object {
        return new class($handlers) {
            public string $prefix = 'wp_';
            /** @var list<string> */
            public array $queries = [];
            /** @var list<array{table:string,data:array<string,mixed>}> */
            public array $inserts = [];
            /** @var list<array{table:string,data:array<string,mixed>,where:array<string,mixed>}> */
            public array $updates = [];
            public int $insert_id = 0;
            /** @var array<string,callable> */
            private array $handlers;

            /** @param array<string,callable> $handlers */
            public function __construct(array $handlers) {
                $this->handlers = $handlers;
            }

            public function get_charset_collate(): string {
                return 'DEFAULT CHARACTER SET utf8mb4';
            }

            public function prepare(string $query, ...$args): string {
                if (count($args) === 1 && is_array($args[0])) {
                    $args = $args[0];
                }
                $i = 0;
                return (string) preg_replace_callback('/%[idsf]/', static function (array $m) use ($args, &$i): string {
                    $val = $args[$i++] ?? '';
                    if ($m[0] === '%i') {
                        return (string) $val;
                    }
                    if ($m[0] === '%d') {
                        return (string) (int) $val;
                    }
                    if ($m[0] === '%f') {
                        return (string) (float) $val;
                    }
                    return "'" . addslashes((string) $val) . "'";
                }, $query);
            }

            public function get_var(string $sql) {
                $this->queries[] = $sql;
                return isset($this->handlers['get_var']) ? ($this->handlers['get_var'])($sql) : 0;
            }

            public function get_row(string $sql, $output = null) {
                $this->queries[] = $sql;
                return isset($this->handlers['get_row']) ? ($this->handlers['get_row'])($sql) : null;
            }

            public function get_results(string $sql, $output = null): array {
                $this->queries[] = $sql;
                return isset($this->handlers['get_results']) ? (array) ($this->handlers['get_results'])($sql) : [];
            }

            public function insert(string $table, array $data, $format = null) {
                $this->insert_id++;
                $this->inserts[] = ['table' => $table, 'data' => $data];
                return 1;
            }

            public function update(string $table, array $data, array $where, $format = null, $where_format = null) {
                $this->updates[] = ['table' => $table, 'data' => $data, 'where' => $where];
                return 1;
            }
        };
    }

    public function test_commons_trust_report_weight_scales_smoothly_and_caps_at_250(): void {
        $repMap = [
            1 => 0,
            2 => 25,
            3 => 100,
            4 => 500,
            5 => 1000,
            6 => 5000,
        ];
        Functions\when('hw_community_user_rep_total')->alias(static fn($uid): int => $repMap[(int) $uid] ?? 0);

        require_once $this->themePhp('core/HearthWriteModeration.php');

        $this->assertSame('1.1.0', HW_MODERATION_DB_VERSION);

        $wGuest = hw_moderation_trust_report_weight(100, 0, 'story', 'story:1');
        $wZero = hw_moderation_trust_report_weight(100, 1, 'story', 'story:1');
        $w25 = hw_moderation_trust_report_weight(100, 2, 'story', 'story:1');
        $w100 = hw_moderation_trust_report_weight(100, 3, 'story', 'story:1');
        $w500 = hw_moderation_trust_report_weight(100, 4, 'story', 'story:1');
        $w1000 = hw_moderation_trust_report_weight(100, 5, 'story', 'story:1');
        $w5000 = hw_moderation_trust_report_weight(100, 6, 'story', 'story:1');

        $this->assertSame(100, $wGuest);
        $this->assertSame(100, $wZero);
        $this->assertGreaterThan($wZero, $w25);
        $this->assertGreaterThan($w25, $w100);
        $this->assertGreaterThan($w100, $w500);
        $this->assertGreaterThan($w500, $w1000);
        $this->assertSame(250, $w1000);
        $this->assertSame(250, $w5000);
    }

    public function test_moderation_never_reads_xp_or_badges_and_sorts_by_weight_desc_created_asc(): void {
        $src = (string) file_get_contents($this->themePhp('core/HearthWriteModeration.php'));
        foreach (['hw_reader_xp', 'hw_author_xp', 'hw_reader_tier_slug', 'hw_author_tier_slug', 'hw_user_badges', 'hw_streaks', 'hw_gam_award('] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $src, "HearthWriteModeration.php must not reference {$forbidden}");
        }
        $this->assertStringContainsString('hw_moderation_appeals', $src);
        $this->assertStringContainsString('UNIQUE KEY uniq_queue_user (queue_id, user_id)', $src);

        require_once $this->themePhp('core/HearthWriteModeration.php');

        $wpdb = $this->makeFakeWpdb([
            'get_results' => static fn(): array => [],
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        hw_moderation_list_open(['limit' => 20]);
        $this->assertNotEmpty($wpdb->queries);
        $this->assertStringContainsString('ORDER BY weight DESC, created_at ASC', $wpdb->queries[0]);
    }

    public function test_submit_appeal_enforces_subject_status_and_uniqueness(): void {
        require_once $this->themePhp('core/HearthWriteModeration.php');

        $queueRows = [
            10 => ['id' => 10, 'status' => 'removed', 'subject_user_id' => 77, 'content_type' => 'comment', 'content_ref' => 'comment:5'],
            11 => ['id' => 11, 'status' => 'open', 'subject_user_id' => 77, 'content_type' => 'comment', 'content_ref' => 'comment:6'],
        ];
        $existingAppeal = 0;

        $wpdb = $this->makeFakeWpdb([
            'get_row' => static function (string $sql) use (&$queueRows) {
                if (preg_match('/WHERE id=(\d+)/', $sql, $m)) {
                    return $queueRows[(int) $m[1]] ?? null;
                }
                return null;
            },
            'get_var' => static function (string $sql) use (&$existingAppeal) {
                if (str_contains($sql, 'hw_moderation_appeals')) {
                    return $existingAppeal;
                }
                return 0;
            },
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        // Wrong user rejected
        $resForbidden = hw_moderation_submit_appeal(10, 99, 'Not my item');
        $this->assertFalse($resForbidden['ok']);
        $this->assertSame('forbidden', $resForbidden['code']);

        // Open item rejected (only removed/banned can be appealed)
        $resNotAppealable = hw_moderation_submit_appeal(11, 77, 'Still open');
        $this->assertFalse($resNotAppealable['ok']);
        $this->assertSame('not_appealable', $resNotAppealable['code']);

        // Empty reason rejected
        $resEmpty = hw_moderation_submit_appeal(10, 77, '   ');
        $this->assertFalse($resEmpty['ok']);
        $this->assertSame('empty_reason', $resEmpty['code']);

        // Valid appeal succeeds + logs audit
        $resOk = hw_moderation_submit_appeal(10, 77, 'This was a false positive.');
        $this->assertTrue($resOk['ok']);
        $this->assertGreaterThan(0, (int) $resOk['appeal_id']);
        $this->assertSame('wp_hw_moderation_appeals', $wpdb->inserts[0]['table']);
        $this->assertSame('wp_hw_moderation_audit', $wpdb->inserts[1]['table']);
        $this->assertSame('appeal_submitted', $wpdb->inserts[1]['data']['action_key']);

        // Duplicate appeal rejected (1 per queue item)
        $existingAppeal = 1;
        $resDup = hw_moderation_submit_appeal(10, 77, 'Second try');
        $this->assertFalse($resDup['ok']);
        $this->assertSame('already_appealed', $resDup['code']);
    }

    public function test_resolve_appeal_uphold_and_overturn_write_audit_and_lift_ban(): void {
        require_once $this->themePhp('core/HearthWriteModeration.php');

        $deletedMeta = [];
        Functions\when('get_user_meta')->alias(static fn($uid, $k, $s = false) => ($k === 'hw_moderation_ugc_banned' && (int) $uid === 77) ? 1 : '');
        Functions\when('delete_user_meta')->alias(static function ($uid, $k) use (&$deletedMeta): bool {
            $deletedMeta[] = [(int) $uid, (string) $k];
            return true;
        });

        $wpdb = $this->makeFakeWpdb([
            'get_row' => static function (string $sql) {
                if (str_contains($sql, 'hw_moderation_appeals')) {
                    return ['id' => 5, 'queue_id' => 10, 'user_id' => 77, 'status' => 'open'];
                }
                if (str_contains($sql, 'hw_moderation_queue')) {
                    return ['id' => 10, 'status' => 'removed', 'subject_user_id' => 77, 'content_type' => 'other', 'content_ref' => 'other:1'];
                }
                return null;
            },
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        $uphold = hw_moderation_resolve_appeal(5, 'uphold', 1, 'Policy violation confirmed.');
        $this->assertTrue($uphold['ok']);
        $this->assertSame('upheld', $uphold['status']);
        $this->assertSame('appeal_upheld', $wpdb->inserts[0]['data']['action_key']);

        $overturn = hw_moderation_resolve_appeal(5, 'overturn', 1, 'Restored after review.');
        $this->assertTrue($overturn['ok']);
        $this->assertSame('overturned', $overturn['status']);
        $this->assertSame('appeal_overturned', $wpdb->inserts[1]['data']['action_key']);
        $this->assertContains([77, 'hw_moderation_ugc_banned'], $deletedMeta);
    }

    public function test_sla_digest_emails_only_when_overdue_and_throttles_for_24h(): void {
        require_once $this->themePhp('core/HearthWriteModeration.php');

        $transients = [];
        $mails = [];
        Functions\when('get_transient')->alias(static function ($k) use (&$transients) {
            return $transients[$k] ?? false;
        });
        Functions\when('set_transient')->alias(static function ($k, $v, $ttl) use (&$transients): bool {
            $transients[$k] = ['value' => $v, 'ttl' => $ttl];
            return true;
        });
        Functions\when('wp_mail')->alias(static function ($to, $subj, $body) use (&$mails): bool {
            $mails[] = ['to' => $to, 'subject' => $subj, 'body' => $body];
            return true;
        });

        $overdueQueue = 0;
        $overdueAppeals = 0;
        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_var' => static function (string $sql) use (&$overdueQueue, &$overdueAppeals) {
                if (str_contains($sql, 'hw_moderation_appeals')) {
                    return $overdueAppeals;
                }
                return $overdueQueue;
            },
        ]);

        // Nothing overdue -> no email, no transient set
        $r0 = hw_moderation_run_sla_digest();
        $this->assertFalse($r0['sent']);
        $this->assertSame('none_overdue', $r0['reason']);
        $this->assertEmpty($mails);
        $this->assertArrayNotHasKey('hw_moderation_sla_digest_sent', $transients);

        // Overdue items present -> email sent + 24h transient set
        $overdueQueue = 2;
        $overdueAppeals = 1;
        $r1 = hw_moderation_run_sla_digest();
        $this->assertTrue($r1['sent']);
        $this->assertCount(1, $mails);
        $this->assertSame('ops@hearthwrite.test', $mails[0]['to']);
        $this->assertStringContainsString('3 item(s)', $mails[0]['subject']);
        $this->assertSame(DAY_IN_SECONDS, $transients['hw_moderation_sla_digest_sent']['ttl']);

        // Second call within 24h -> throttled, no second email
        $r2 = hw_moderation_run_sla_digest();
        $this->assertFalse($r2['sent']);
        $this->assertSame('throttled', $r2['reason']);
        $this->assertCount(1, $mails);
    }

    public function test_admin_priority_badge_and_appeal_ajax_registry(): void {
        require_once $this->themePhp('core/HearthWriteModerationAdmin.php');
        require_once $this->themePhp('core/HearthWriteAjaxRegistry.php');
        hw_ajax_registry_flush_cache();

        $this->assertStringContainsString('Standard', hw_moderation_admin_priority_badge_html(100));
        $this->assertStringContainsString('1.00×', hw_moderation_admin_priority_badge_html(1));
        $this->assertStringContainsString('Elevated', hw_moderation_admin_priority_badge_html(165));
        $this->assertStringContainsString('High', hw_moderation_admin_priority_badge_html(240));
        $this->assertStringContainsString('2.40×', hw_moderation_admin_priority_badge_html(240));

        $submitDesc = hw_ajax_descriptor('hw_moderation_submit_appeal');
        $this->assertNotNull($submitDesc);
        $this->assertTrue($submitDesc['mutating']);
        $this->assertSame('login', $submitDesc['auth']);
        $this->assertSame('hw_story_nonce', $submitDesc['nonce']);

        $resolveDesc = hw_ajax_descriptor('hw_moderation_resolve_appeal');
        $this->assertNotNull($resolveDesc);
        $this->assertTrue($resolveDesc['mutating']);
        $this->assertSame('cap:manage_options', $resolveDesc['auth']);
        $this->assertSame('hw_moderation_admin', $resolveDesc['nonce']);
    }
}
