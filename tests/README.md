# Hearthwrite PHP tests

Two suites, two bootstraps.

| Suite | Config | Bootstrap | WordPress? |
|-------|--------|-----------|------------|
| `unit` | `phpunit-unit.xml.dist` | `tests/bootstrap-unit.php` | No — Brain Monkey mocks |
| `integration` | `phpunit-integration.xml.dist` | `tests/bootstrap-integration.php` | Yes — real WP against a throwaway database |

## One-time setup

```bash
php composer.phar install
```

The integration suite needs a **throwaway** MySQL database. The WordPress test
installer runs `DROP TABLE` across every core table in it on each run.

```bash
C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS hearthwrite_tests DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

`tests/wp-tests-config.php` refuses to boot if `DB_NAME` matches the site
database in `wp-config.php`, so a misconfiguration cannot destroy site data.

Override any default with an environment variable:

| Variable | Default |
|----------|---------|
| `HW_TEST_DB_NAME` | `hearthwrite_tests` |
| `HW_TEST_DB_USER` | `root` |
| `HW_TEST_DB_PASSWORD` | *(empty)* |
| `HW_TEST_DB_HOST` | `127.0.0.1` |
| `HW_TEST_TABLE_PREFIX` | `wptests_` |
| `HW_TEST_PHP_BINARY` | the running PHP binary |

## Running

```bash
# Everything, plus PHPStan and PHPCS, as one gate:
C:\xampp\php\php.exe infra\bin\hw-infra.php test

# Individually:
C:\xampp\php\php.exe vendor\bin\phpunit -c phpunit-unit.xml.dist
C:\xampp\php\php.exe vendor\bin\phpunit -c phpunit-integration.xml.dist
C:\xampp\php\php.exe vendor\bin\phpstan analyse --memory-limit=2G
C:\xampp\php\php.exe vendor\bin\phpcs
C:\xampp\php\php.exe infra\bin\hw-phpcs-ratchet.php
```

## What the integration harness does

The kadence-child theme is **not** activated. Its parent theme and Pods are not
in this repository, so a theme switch would make the suite unrunnable in CI.
Instead `tests/lib/hearthwrite-modules.php` requires the child-theme PHP modules
directly on `muplugins_loaded`, which gives the same runtime surface: the same
functions, the same hooks, the same `dbDelta` table installs.

Because Pods owns the `story`, `chapter`, and `story_interaction` post types,
`hw_tests_register_stub_post_types()` registers plain stand-ins on `init` when
they do not already exist. A Pods-enabled environment wins.

## Writing tests

Extend `HearthwriteTestCase` (integration) or `HearthwriteUnitTestCase` (unit).

`HearthwriteTestCase` provides:

- `make_story()` / `make_chapter($story_id)` factories with the meta wiring
- `become_guest($suffix)` / `become_user($id)` for reader identity
- `meta_int()` / `meta_float()` / `count_reader_rows()` assertions helpers
- rate-limit transients flushed between tests, so limits do not leak

AJAX handlers are tested by extending `WP_Ajax_UnitTestCase` and asserting on the
`WPAjaxDieContinueException` / `WPAjaxDieStopException` the handler throws. These
tests are in the `ajax` group, which this project's config does **not** exclude.

## Static analysis baselines

Both tools carry a committed baseline of pre-existing findings so new code is
held to the current standard without a repo-wide rewrite:

- `phpstan-baseline.neon` — regenerate with
  `vendor\bin\phpstan analyse --generate-baseline=phpstan-baseline.neon`
- `infra/baselines/phpcs-ratchet.json` — PHPCS has no baseline feature, so
  `infra/bin/hw-phpcs-ratchet.php` records per-sniff counts and fails when any
  count grows. Lock in cleanups with `--update`.

PHPCS **error**-severity findings are held at zero and block outright. The
warning backlog (unescaped output, unsanitized input, interpolated identifiers)
is what the ratchet governs.
