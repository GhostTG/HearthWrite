# HearthWrite mobile reference patterns (closed beta)

Read this before any mobile CSS/React change. Prefer these patterns over inventing new chrome.
Phone stage remains max-width 720px (usePhone / HearthWritePhone.css / phone-layouts.css).
Do not redesign surfaces already matching a pattern unless a defect list says so.
Do not touch Home/Evening Desk (owned elsewhere).

## Related docs
- [closed-beta-mobile-audit.md](closed-beta-mobile-audit.md) — read-only layout audit (390/430 classifications; PR #9).
- [closed-beta-mobile-port.md](closed-beta-mobile-port.md) — per-surface QA checklist (390 pass → 430 pass → notes). Every PR change there carries a Pattern ID from this file.

## Reference set (inspiration only — do not clone branding)
Niche: Wattpad, Royal Road, Webnovel, AO3 (reader focus).
Outside niche (mobile-port craft): Kindle/Apple Books reader chrome, Instagram/YouTube bottom tabs + sheets, Linear/Notion mobile settings lists.

## Patterns → HearthWrite

### P-NAV — App shell
Like: Wattpad / Instagram bottom tabs.
Ours: existing global nav top bar + bottom tabs + More sheet.
Rule: keep shell; fix density/visibility only. Hide unfinished “Coming soon” from invite More/nav.

### P-AUTH — Branded phone gate
Like: Wattpad login, Kindle account gate.
Ours: /login /register.
Rule: ivory full-width phone shell, one column, ≥44px fields/CTA, register as text link, clear of tab bar. Not a bare WP/Kadence form.

### P-DISCOVER — Browse
Like: Wattpad Browse / RR search+filters. Phone default browse may follow a Kindle/Libby shelf (Tre chose shelves).
Ours: Explore.
Rule: Full-width search (≥48px). Filters open in a bottom sheet above the tab bar. Sort opens in a sheet when the list needs a catalog order. At ≤720, default browse is shelf-first when required: at least two or three labeled horizontal cover rails with a peek (`PhoneRail` + `StoryCard` `layout="rail"`), filled from `suggested_lanes` and the explore stories API. Shelf headers are the lane model on that screen. Lane chips belong to search, filter, catalog-sort, or See-all list mode, where results stay a one-column cover+meta list. Empty shelf copy names the lane (“No stories in Trending yet”) and offers Reset. Production does not pad a fake catalog. Primary open targets stay ≥44px. Still one ≤720 composition.

### P-STORY — Title hub
Like: Wattpad story hub / RR fiction page.
Ours: Quiet Stage story page.
Rule: cover + primary Read/Start ≥44px, secondary Follow in same dock, horizontal action scroll OK, chapters as tappable rows, tools don’t overflow at 390/430.

### P-READ — Immersive chapter
Like: AO3 / Kindle / Apple Books.
Ours: chapter reader.
Rule: prose-first; side rails hidden; no “coming soon” stubs or ad mocks; tools in bottom sheet; site tabs hidden; bottom actions ≥44px.

### P-LIBRARY — Continue shelf
Like: Kindle library / Wattpad library.
Ours: Library + Collections phone tiles. Explore’s phone browse reuses this horizontal cover rail when P-DISCOVER shelf composition is on.
Rule: Cover grid, list, or a phone-native horizontal rail (one row plus a peek of the next) with large hit areas. Recompose a desktop multi-column shelf into that rail or a single column on ≤720.

### P-SOCIAL — Community
Like: Discord mobile / Wattpad conversations (list then room).
Ours: Communities phone stack.
Rule: one column hall; room stacks; sheets above tab bar. Fix collisions only.

### P-SETTINGS — Account list
Like: iOS Settings / Notion mobile.
Ours: Settings hub.
Rule: scroller sections, full-width rows/buttons ≥44px, 16px inputs. Profile matches this density if separate.

### P-STUDIO — Author HQ (P2)
Like: Wattpad Create / simple analytics mobile.
Ours: Studio.
Rule: single column, readable charts without page-level horizontal scroll; labeled demo OK; no new fake-data system.

## Anti-patterns (reject)
- Shrinking desktop multi-column layouts without recomposing
- Phone Explore showing lane chips and shelf headers on the same screen
- New breakpoint trees beside 720
- Dummy cards / fake stats to “look finished”
- Full-site restyle with no pattern ID on each change
- Touching Evening Desk / home streak (other owner)

## Required on every PR
For each change: Pattern ID (P-AUTH etc.) → files → 390 pass → 430 pass.
If it doesn’t map to a pattern above, don’t do it in this pass.
