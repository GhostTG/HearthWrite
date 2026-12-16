# Theme tools (CLI only)

One-off maintenance, diagnostic, migration and test scripts for the HearthWrite
theme. **None of them is meant to run from a web request**, and nothing in the
theme loads them at runtime.

## How to run

From the WordPress root:

```bash
php wp-content/themes/kadence-child/tools/<script>.php
# or, with WP-CLI (WordPress already loaded):
wp eval-file wp-content/themes/kadence-child/tools/<script>.php
```

The PHPUnit import tests `require_once` `hw-test-import-suite.php`; that also
runs under the CLI.

## Web lockdown (two layers)

1. **Every PHP file starts with a CLI guard.** Any non-CLI request
   (`PHP_SAPI` other than `cli` / `phpdbg`) gets a 404 and exits before any
   output or WordPress bootstrap. Keep this guard as the first statement when you
   add a script here.
2. **`.htaccess` denies the folder** on Apache (local XAMPP).

nginx ignores `.htaccess`. On an nginx server, add a deny inside the site's
`server {}` block, before the generic `location ~ \.php$` block:

```nginx
location ^~ /wp-content/themes/kadence-child/tools/ {
    deny all;
    return 404;
}
```

## Adding a script

- Start the file with the same guard used by the others.
- Don't hard-code machine paths (`c:/xampp/...`); use `dirname(__DIR__, 4) . '/wp-load.php'`.
- Prefer the repo-root `tools/` or `infra/bin/` (outside the theme) for new
  tooling; this folder ships with the theme.
