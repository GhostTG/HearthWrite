# Schema migrations

Hearthwrite owns 58 custom tables. Before Phase 3 they were installed by 19
functions, each hooked on `init` and each guarded by its own version option. A
normal request paid ~16 option reads; a version bump let every concurrent
request enter `dbDelta` with no lock.

## How it works now

| Piece | Role |
|-------|------|
| `HW_SCHEMA_VERSION` | Generation the code expects (in `HearthWriteSchema.php`) |
| `hw_schema_version` option | Generation the database has |
| `infra/migrations/NNNN-*.php` | One file per generation |
| `hw_schema_installers()` | Registry of every function that calls `dbDelta` |
| `hw_schema_bootstrap()` | On `init` priority 1: one option read; migrate only when behind |

When the option matches the constant, no installer runs. When they disagree,
exactly one caller runs pending migrations under `hw_build_lock_acquire('schema_migrate')`.

## Commands

```bash
# See what would run (default):
php infra/bin/hw-infra.php migrate --dry-run

# Apply:
php infra/bin/hw-infra.php migrate --apply
```

Auto-migrate on request is on by default (`HW_SCHEMA_AUTO_MIGRATE` / filter
`hw_schema_auto_migrate`). Turn it off on hosts that migrate as a deploy step;
`drift` then warns via `schema_applied` instead of fixing silently.

## Adding a schema change

1. Change the table definition in the owning module's installer (or write an
   explicit ALTER in the migration's `up` callable for one-off index work).
2. Bump that module's own version constant so its installer does the work.
3. Add `infra/migrations/NNNN-slug.php` that returns
   `['label' => '...', 'up' => callable]`.
4. Bump `HW_SCHEMA_VERSION` to `NNNN`.
5. Run `php infra/bin/hw-infra.php migrate --dry-run`, then `--apply`.

`drift --ci` fails when:

- a function calls `dbDelta` but is absent from `hw_schema_installers()`
- a registered installer is still hooked directly on `init`
- `HW_SCHEMA_VERSION` has no matching migration file

## Baseline (0001)

Generation 1 invokes the installer registry in order. It does not re-express
58 table definitions by hand — those definitions are live and tested. Later
migrations should express one change each and should not call the full
registry.
