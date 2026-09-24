# WPCode snapshots (frozen)

Hearthwrite's PHP used to live in WPCode snippets pasted into the database, with
the theme tree holding `*.wpcode-snippet.php` copies for editing and diffing.
That era is over: `KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP` is `true`, the child theme
owns every module, and `hw-infra.php drift` reports zero active pasted
duplicates.

What is kept here, and why it is here rather than under the theme:

| File | What it was |
|------|-------------|
| `HearthWriteStoryHeroShortcode.wpcode-snippet.php` | 144KB snapshot of the story hero as it existed inside WPCode snippet #433. Superseded by `PHP/HearthWriteStoryHeroShortcode.php`. |
| `hw-sync-wpcode-story-hero.php` | Pushed that snapshot back into snippet #433. Running it today would recreate the duplicate the loader flag exists to prevent. |

Neither file is loaded, enqueued, or referenced by runtime code. They are kept
only so the pre-migration behavior stays recoverable and diffable.

## Do not move these back under `PHP/`

Shadow copies of live modules sitting next to the real thing were excluded from
lint, drift and static analysis by glob convention alone, which meant 144KB of
code nobody analyzed and everybody could mistake for live. `hw-infra.php drift`
now FAILs if any `*.wpcode-snippet.php` reappears under the theme's `PHP/`
directory.

If you genuinely need to restore WPCode ownership of a module, flip
`KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP` to `false` and paste from here directly —
do not reintroduce the file into the theme tree.

See [`docs/backend-platform.md`](../../docs/backend-platform.md) for the loader
contract.
