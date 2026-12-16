# Design assets

Source for the Room generators and the asset-set briefs. Built files are never hand-edited. They land in `wp-content/themes/kadence-child/assets/room/dist/` from P0-10 onward.

**Mockups** (JPG only) stay in [`docs/design/room/assets/`](../../docs/design/room/assets/). The caption table below indexes those files. Generators moved out of that folder in P0-09; they live in [`pipeline/`](pipeline/).

## Pipeline

| Path | What |
|---|---|
| [pipeline/](pipeline/) | `run.sh`, Python generators, Blender book-stack script, templates, `budgets.json` |
| [pipeline/templates/ASSET-SET-BRIEF.md](pipeline/templates/ASSET-SET-BRIEF.md) | Brief copied into each set folder |
| [sets/set1-shared-kit/brief.md](sets/set1-shared-kit/brief.md) | Set 1 shared kit: `hw-defs`, paper note / ticket / tag, icons via the existing icon systems (P1A-01) |
| [sets/set2-covers/brief.md](sets/set2-covers/brief.md) | Set 2 covers |
| [sets/set3-home-scene/brief.md](sets/set3-home-scene/brief.md) | Set 3 home scene: `scene-home`, `scene-home-phone`, and the layer partials (P1A-14) |
| [sets/set4b-tint-marks/brief.md](sets/set4b-tint-marks/brief.md) | Set 4b tint-only marks: six 64 px partials (`mark-vessel`, `mark-lamp`, `mark-shelf`, `mark-door`, `mark-hearth`, `mark-desk`) from `hw_marks.py` (P1A-11) |

`run.sh tokens` and `run.sh qa-budget` need Python 3.10 or newer. `HW_FONTS` and `BLENDER` are environment-only. Screenshot QA reads `HW_CHROME` (default `/usr/bin/google-chrome`). `run.sh` pins SVGO to `npx --yes svgo@3.3.5`.

## Caption table

Links point at the mockup folder. Placeholder titles and counts; CSS/SVG concept mock-ups, no generated illustrations.

| File | Caption |
|---|---|
| [shelf-card-hero.jpg](../../docs/design/room/assets/shelf-card-hero.jpg) | Recommended shelf reveal (A): book pulled forward, lit spine, bookplate hanging under the rail |
| [shelf-card-states.jpg](../../docs/design/room/assets/shelf-card-states.jpg) | A in four states: rest / hover / keyboard focus / pressed |
| [shelf-card-compare.jpg](../../docs/design/room/assets/shelf-card-compare.jpg) | A vs B vs C with a comparison matrix |
| [shelf-card-a.jpg](../../docs/design/room/assets/shelf-card-a.jpg) / [shelf-card-b.jpg](../../docs/design/room/assets/shelf-card-b.jpg) / [shelf-card-c.jpg](../../docs/design/room/assets/shelf-card-c.jpg) | Full concept mocks (A pull+bookplate, B lamp-lit lift + catalog card [rejected], C flyleaf [used for touch sheet]) |
| [round2-home-room-geo.jpg](../../docs/design/room/assets/round2-home-room-geo.jpg) | Approved home "Room" (SVG layers) |
| [round2-home-shelves-geo.jpg](../../docs/design/room/assets/round2-home-shelves-geo.jpg) | Approved shelves + procedural covers (NOTE: shows the old sideways-expand card, now rejected; see shelf-card-hero) |
| [round2-home-phone-geo.jpg](../../docs/design/room/assets/round2-home-phone-geo.jpg) | Phone home recomposition |
| [round2-story-geo-top.jpg](../../docs/design/room/assets/round2-story-geo-top.jpg) / [round2-story-geo-toc.jpg](../../docs/design/room/assets/round2-story-geo-toc.jpg) | Story page: cover-derived backdrop + typeset contents |
| [round2-reader-geo-opening.jpg](../../docs/design/room/assets/round2-reader-geo-opening.jpg) / [round2-reader-geo-body.jpg](../../docs/design/room/assets/round2-reader-geo-body.jpg) | Reader title page and body |
| [round2-lighting-system-geo.jpg](../../docs/design/room/assets/round2-lighting-system-geo.jpg) | One room at day/dusk/night |
| [round2-compare-home-v1-v2.jpg](../../docs/design/room/assets/round2-compare-home-v1-v2.jpg) | Round 1 vs round 2 comparison |
| [pages-explore.jpg](../../docs/design/room/assets/pages-explore.jpg) / [pages-collections.jpg](../../docs/design/room/assets/pages-collections.jpg) / [pages-weekly-prompt.jpg](../../docs/design/room/assets/pages-weekly-prompt.jpg) / [pages-login.jpg](../../docs/design/room/assets/pages-login.jpg) | Extra page mock-ups: Explore as the library stacks, Collections as the curator's hall, Weekly Prompt as the writing desk (hourglass is a background prop in a reserved column), Login as the threshold |
| [pages-phone-flyleaf-sheet.jpg](../../docs/design/room/assets/pages-phone-flyleaf-sheet.jpg) | Phone: tap a book opens the Flyleaf bottom sheet |
| [snippets/](../../docs/design/room/assets/snippets/) | Source snippets (see the design-architecture appendix) |
| [story-v3A/story-v3A-day-chapters.jpg](../../docs/design/room/assets/story-v3A/story-v3A-day-chapters.jpg), [story-v3A/story-v3A-day-phone.jpg](../../docs/design/room/assets/story-v3A/story-v3A-day-phone.jpg) | **Day (ivory) drafts** of the locked story page A (Chapters tab 1440, and phone 390 @2x). Teal story, ember pack. Awaiting Tre's sign-off |
| [home/home-day.jpg](../../docs/design/room/assets/home/home-day.jpg) | **Home, Day (ivory) draft**, 1440 full page: room scene kept (sunlit window, desk, lamp, hourglass on the sill, mantel, coals, pinned note) fading into shelves with the Pull & bookplate reveal. Dusk/night versions still needed |
| [home/home-v2-day.jpg](../../docs/design/room/assets/home/home-v2-day.jpg), [home/home-v2-dusk.jpg](../../docs/design/room/assets/home/home-v2-dusk.jpg), [home/home-v2-night.jpg](../../docs/design/room/assets/home/home-v2-night.jpg) | **Home v2** (enhanced covers, SVG-filter lighting, lamp/window/fire spill, static dust, book-stack prop with an SVG fallback), 1440 full page, ember pack. Generated by `design/assets/pipeline/` |
| [home/home-v2-phone-dusk.jpg](../../docs/design/room/assets/home/home-v2-phone-dusk.jpg) | Home v2 phone (390 @2x), dusk |
| [home/home-v2-packs.jpg](../../docs/design/room/assets/home/home-v2-packs.jpg) | Home v2 hero in cinder / midnight / parchment (scene recoloured by CSS vars only) |
