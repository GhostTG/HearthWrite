# HearthWrite mobile reference patterns (closed beta)

Read this before any mobile CSS/React change. Prefer these patterns over inventing new chrome.
Phone stage remains max-width 720px (usePhone / HearthWritePhone.css / phone-layouts.css).
Do not redesign surfaces already matching a pattern unless a defect list says so.
Do not touch Home/Evening Desk (owned elsewhere).

## Related docs
- [closed-beta-mobile-audit.md](closed-beta-mobile-audit.md) â€” read-only layout audit (390/430 classifications; PR #9).
- [closed-beta-mobile-port.md](closed-beta-mobile-port.md) â€” per-surface QA checklist (390 pass â†’ 430 pass â†’ notes). Every PR change there carries a Pattern ID from this file.

## Reference set (inspiration only â€” do not clone branding)
Niche: Wattpad, Royal Road, Webnovel, AO3 (reader focus).
Outside niche (mobile-port craft): Kindle/Apple Books reader chrome, Instagram/YouTube bottom tabs + sheets, Linear/Notion mobile settings lists.

## Patterns â†’ HearthWrite

### P-NAV â€” App shell
Like: Wattpad / Instagram bottom tabs.
Ours: existing global nav top bar + bottom tabs + More sheet.
Rule: keep shell; fix density/visibility only. Hide unfinished â€œComing soonâ€ from invite More/nav.

### P-AUTH â€” Branded phone gate
Like: Wattpad login, Kindle account gate.
Ours: /login /register.
Rule: ivory full-width phone shell, one column, â‰¥44px fields/CTA, register as text link, clear of tab bar. Not a bare WP/Kadence form.

### P-DISCOVER â€” Browse
Like: Wattpad Browse / RR search+filters.
Ours: Explore as one vertical results stream (phone mockup).
Rule: â‰¤720 stays a single column. Title and subtitle, then a search pill with the Filters control on the same row to the right, lane chips under search, then Sort plus the result count on one row, then vertical story cards (cover, rank, title, author Â· genre, genres and tags, rating and recommend %, â‹®). The â‹® menu adds the story to an existing reader list. Tapping a card opens a preview modal with that meta, the description, and a primary CTA to the story page. Filters stay in a fixed-height sheet above the tab bar. Targets â‰¥44px. Do not split Explore into horizontal shelves, a multi-rail PhoneRail, or a default horizontal card scroller.

### P-STORY â€” Title hub
Like: Wattpad story hub / RR fiction page.
Ours: Quiet Stage story page.
Rule: cover + primary Read/Start >=44px; secondary actions in one dock that fits 390/430 with no horizontal scroll (>=44px targets; short status label); mid-stack (score/progress/ledger) compact - not a tall desktop wall; sticky tabs clear phone top bar + Explore promo when active; chapters as dense tappable rows; tools do not overflow at 390/430.

### P-READ â€” Immersive chapter
Like: AO3 / Kindle / Apple Books.
Ours: chapter reader.
Rule: prose-first; side rails hidden; no "coming soon" stubs or ad mocks; tools in bottom sheet; site tabs hidden; bottom actions ≥44px. Phone P0: compact end dock (Continue primary); Type/Aa (not "Text"); sheets under top progress with internal scroll; DF chrome clean; default thin top progress line that expands on swipe-up/tap.

### P-LIBRARY â€” Progress lists
Like: Kindle library / Wattpad library.
Ours: Library phone (max-width 720) matching the progress-list mockup; Collections phone tiles stay as-is (poster-tile hub: 2-col tiles â†’ list â†’ modal; Want-to-Read unchanged). Ten tiles including Strongest Fans; polished ivory/terracotta scene art in CollectionsPhoneArt â€” not a shelves-first storefront rewrite.
Rule: pill tabs Reading / Want to Read / Finished / Dropped / History; section header with a large circular geometric SVG (unique per list), title, story count, sort/filter, and blurb; vertical progress cards (cover left, title/author/genre tags, terracotta bar, chapter + %); footer CTA "Create a list for any mood." with "+ New Custom List" and terracotta/cream geometric art. Do not leave phone Library as a cover grid. Do not clone Collections multi-shelf / horizontal rails. Desktop shelves stay bookshelf rows unless a shared type must change.

### P-SOCIAL â€” Community
Like: Discord mobile / Wattpad conversations (list then room).
Ours: Communities phone stack.
Rule: one column hall; room stacks; sheets above tab bar. Fix collisions only.

### P-SETTINGS â€” Account list
Like: iOS Settings / Notion mobile.
Ours: Settings hub.
Rule: scroller sections, full-width rows/buttons â‰¥44px, 16px inputs. Profile matches this density if separate.

### P-STUDIO â€” Author HQ (P2)
Like: Wattpad Create / simple analytics mobile.
Ours: Studio.
Rule: single column, readable charts without page-level horizontal scroll; labeled demo OK; no new fake-data system.


### P-PROMPT-HUB â€” Weekly Prompt phone IA
Like: Wattpad Contests / challenge hub (compact chrome + section pills + invitation card).
Ours: `/writing-arena/` PHP hub (`.hw-arena` in `HearthWriteArenaRender.php` / `HearthWriteArena.css`). Distinct from homepage Evening Desk / `WeeklyPromptPanel`.

Phone IA (â‰¤720, smoke at 390 and 430):
1. **Compact product chrome** â€” â€œWeekly Promptâ€ + one-line lede (not the fold focus).
2. **Sticky Hub / Write / Leaderboard / Archive pills** â€” challenge-hub style, â‰¥44px, clear of art; sticky under phone top bar.
3. **Invitation card owns the first viewport** â€” theme/week chips, **this weekâ€™s prompt title as H2**, body, meta chips (time left / word range / votes), primary CTA â‰¥48px. Keep existing CTA state labels (Write your response / Continue your draft / View your entry / Log in to write); do not invent marketing copy.
4. **Hourglass object art inside the invite card** on â‰¤720 (mockup `weekly-prompt-v3/01-hourglass`). â‰¥721 keeps the cinematic absolute hero hourglass; invite art hidden.
5. **Your week** â€” compact streak / responses / votes strip directly under the invite (not buried after the feed).
6. **Responses** â€” denser vertical letter cards; Vote thumb-first; Top votes / Newest on one row with the Responses heading.
7. **Supporting panels as collapsible sheets** â€” Rules, Leaderboard preview, Past (not a long stacked aside dump after the feed). Desktop â‰¥721 keeps the 2-column aside spirit (sheets render as static panels).
8. **Write view** â€” collapse duplicate hero weight; mini sticky prompt chip; sticky bottom Save draft / Submit above the site tab bar (`--hw-phone-tab-h`).
9. **Empty active week** â€” keep an invite shell + soft archive/next teaser (recent weeks), not barren archive-only.
10. Theme packs / `--hw-fe-*` intact (dark pack OK).

Do not touch Evening Desk / `WeeklyPromptPanel` / `evening-desk.css`, homepage, Explore, Library, Collections, or Creators.

## Anti-patterns (reject)
- Explore as Collections-style shelves or a default horizontal card rail
- Shrinking desktop multi-column layouts without recomposing
- New breakpoint trees beside 720
- Dummy cards / fake stats to â€œlook finishedâ€
- Full-site restyle with no pattern ID on each change
- Touching Evening Desk / home streak (other owner)

## Required on every PR
For each change: Pattern ID (P-AUTH etc.) â†’ files â†’ 390 pass â†’ 430 pass.
If it doesnâ€™t map to a pattern above, donâ€™t do it in this pass.
