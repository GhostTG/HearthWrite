<?php

/**
 * Locks the schema generation gate.
 *
 * The failure this prevents is a deploy that bumps a module version constant
 * and then lets every concurrent request run dbDelta. The gate makes that
 * impossible: either the generation matches and no installer runs, or exactly
 * one caller migrates under the build lock.
 */
final class SchemaMigrateTest extends HearthwriteTestCase {

    public function set_up() {
        parent::set_up();
        // Start each test from an un-migrated marker so pending work is visible.
        // The tables themselves already exist from the suite bootstrap.
        delete_option('hw_schema_version');
    }

    public function tear_down() {
        // Leave the live test DB at the expected generation.
        if (function_exists('hw_schema_set_applied_version') && defined('HW_SCHEMA_VERSION')) {
            hw_schema_set_applied_version((int) HW_SCHEMA_VERSION);
        }
        parent::tear_down();
    }

    public function test_the_baseline_migration_is_discoverable() {
        $migrations = hw_schema_discover_migrations();

        $this->assertArrayHasKey(1, $migrations);
        $this->assertSame(1, $migrations[1]['id']);
    }

    public function test_a_fresh_database_reports_the_baseline_as_pending() {
        $pending = hw_schema_pending_migrations();

        $this->assertArrayHasKey(1, $pending);
    }

    public function test_dry_run_does_not_advance_the_applied_version() {
        $result = hw_schema_migrate(['dry_run' => true]);

        $this->assertSame('ok', $result['status']);
        $this->assertTrue($result['dry_run']);
        $this->assertSame(0, hw_schema_applied_version());
        $this->assertSame('would run', $result['steps'][0]['status']);
    }

    public function test_apply_advances_the_applied_version_to_the_current_schema() {
        $result = hw_schema_migrate(['dry_run' => false]);

        $this->assertSame('ok', $result['status']);
        $this->assertSame((int) HW_SCHEMA_VERSION, hw_schema_applied_version());
        $this->assertTrue(hw_schema_is_current());
    }

    public function test_a_second_apply_is_a_no_op() {
        hw_schema_migrate(['dry_run' => false]);
        $result = hw_schema_migrate(['dry_run' => false]);

        $this->assertSame('ok', $result['status']);
        $this->assertSame([], $result['steps']);
        $this->assertStringContainsString('current', $result['message']);
    }

    public function test_every_registered_installer_either_exists_or_is_marked_lazy() {
        foreach (hw_schema_installers() as $fn => $spec) {
            if (!empty($spec['lazy'])) {
                continue;
            }
            $this->assertTrue(
                function_exists($fn),
                "{$fn} is not lazy and was not loaded into the test runtime"
            );
        }
    }

    public function test_the_bootstrap_gate_is_a_no_op_when_current() {
        hw_schema_set_applied_version((int) HW_SCHEMA_VERSION);

        // Must not throw and must not take the lock.
        hw_schema_bootstrap();

        $this->assertFalse(hw_build_lock_inspect(HW_SCHEMA_LOCK_NAME)['held']);
    }
}
