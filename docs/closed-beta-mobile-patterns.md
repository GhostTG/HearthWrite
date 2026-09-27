# HearthWrite mobile reference patterns (closed beta)

Read this before any mobile CSS/React change. Prefer these patterns over inventing new chrome.
Phone stage remains max-width 720px (usePhone / HearthWritePhone.css / phone-layouts.css).
Do not redesign surfaces already matching a pattern unless a defect list says so.
Home Continue hero and reading streak stay owned elsewhere; weekly prompt phone strip is P-PROMPT.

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
Like: Wattpad Browse / RR search+filters.
Ours: Explore as one vertical results stream (phone mockup).
Rule: ≤720 stays a single column. Title and subtitle, then a search pill with the Filters control on the same row to the right, lane chips under search, then Sort plus the result count on one row, then vertical story cards (cover, rank, title, author · genre, genres and tags, rating and recommend %, ⋮). The ⋮ menu adds the story to an existing reader list. Tapping a card opens a preview modal with that meta, the description, and a primary CTA to the story page. Filters stay in a fixed-height sheet above the tab bar. Targets ≥44px. Do not split Explore into horizontal shelves, a multi-rail PhoneRail, or a default horizontal card scroller.

### P-STORY — Title hub
Like: Wattpad story hub / RR fiction page.
Ours: Quiet Stage story page.
Rule: cover + primary Read/Start ≥44px, secondary Follow in same dock, horizontal action scroll OK, chapters as tappable rows, tools don’t overflow at 390/430.

### P-READ — Immersive chapter
Like: AO3 / Kindle / Apple Books.
Ours: chapter reader.
Rule: prose-first; side rails hidden; no “coming soon” stubs or ad mocks; tools in bottom sheet; site tabs hidden; bottom actions ≥44px.

### P-LIBRARY — Progress lists
Like: Kindle library / Wattpad library.
Ours: Library phone (max-width 720) matching the progress-list mockup; Collections phone tiles stay as-is.
Rule: pill tabs Reading / Want to Read / Finished / Dropped / History; section header with a large circular geometric SVG (unique per list), title, story count, sort/filter, and blurb; vertical progress cards (cover left, title/author/genre tags, terracotta bar, chapter + %); footer CTA "Create a list for any mood." with "+ New Custom List" and terracotta/cream geometric art. Do not leave phone Library as a cover grid. Do not clone Collections multi-shelf / horizontal rails. Desktop shelves stay bookshelf rows unless a shared type must change.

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

### P-PROMPT — Weekly prompt (home strip)
Like: Wattpad writing challenges invite / niche contest cards.
Ours: Evening Desk `.hw-evening-desk__prompt` on home (phone ≤720).
Rule: accent field + PromptDoorArt SVG; phone-native grid (text | door, then full-width invite); kicker/title/quote clamped; invite ≥44px (2.75rem) with focus-visible / active / aria-disabled. Theme tokens only (`--hw-accent`, `--hw-accent-strong`, `--hw-cta-ink`, `--hw-elevated`, `--hw-bg`, `--hw-text-rgb`) — no peach cream or `#fff` plates that break dark packs. Door art uses theme fills + geometricPrecision (no fuzzy mismatch rect). Do not invent prompt marketing copy. Do not restyle desktop hearth table, Continue hero, streak, Explore, or Library.

## Anti-patterns (reject)
- Explore as Collections-style shelves or a default horizontal card rail
- Shrinking desktop multi-column layouts without recomposing
- New breakpoint trees beside 720
- Dummy cards / fake stats to “look finished”
- Full-site restyle with no pattern ID on each change
- Restyling Evening Desk Continue hero or reading streak outside an owned brief
- Inventing Weekly Prompt marketing copy on the home strip

## Required on every PR
For each change: Pattern ID (P-AUTH etc.) → files → 390 pass → 430 pass.
If it doesn’t map to a pattern above, don’t do it in this pass.
