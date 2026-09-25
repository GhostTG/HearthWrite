# Design-kit v2 mockups

This folder used to hold the design-kit mockup archive (about 854 MiB, 630 tracked files). Almost all of it was design comps, HTML preview boards, and notes. PHP, JS, and CSS do not serve that bulk.

## Runtime allowlist (kept)

These paths are referenced by PHP and stay in the theme:

| Path | Consumer |
|------|----------|
| `mockup-hearth-wash-rankings-b-original.png` | Fallback plate in `hw_rankings_render_page_wash()` (`PHP/HearthWriteRankingsRender.php`) |
| `mockup-hearth-wash-rankings-b.png` | Next fallback in the same picker |
| `../atmosphere-ember-firelight.webp` | Author dashboard PHP manage shell (`PHP/HearthWriteAuthorDashboardManage.php`) |

The rankings picker tries `assets/rankings/hw-rk-page-atmosphere.png` and `assets/rankings/hw-rk-hearth-wash-atmosphere.png` first. Both of those files are present, so the two mockup PNGs are fallbacks only. They stay so the PHP paths still resolve.

No other file under `design-kit-v2/` is referenced by PHP, JS, or CSS. Logos, icons, moodboards, palette and typography sheets, and the other atmosphere webps in the parent folder are reference boards (~34 MiB). They were left in place because they are small next to the mockup bulk.

## Where the removed archive lives

Do not add another tracked copy of the comps inside this repo.

The files are still in git history (no history rewrite in this change). Recover one from the commit before the lean-up, for example:

```bash
git checkout 53107e6 -- wp-content/themes/kadence-child/assets/design-kit-v2/mockups/PATH
```

`53107e6` is `develop` immediately before this removal. A later LFS or external archive can replace that history. Until then, clone and pack size stay large because the blobs are still in old commits.

## Do not re-bulk this folder

Commit a new file here only when PHP, JS, or CSS actually serves it. Design comps belong in an external archive, not the deploy theme tree.
