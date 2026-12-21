# Closed-beta mobile port (non-home)

Implementation checklist for the invite-path phone surfaces at 390 and 430. Each change cites a Pattern ID from [`closed-beta-mobile-patterns.md`](closed-beta-mobile-patterns.md). Home / Evening Desk is owned elsewhere and untouched.

Branch: `cursor/closed-beta-mobile-port` â†’ `develop`. Audit baseline: `docs/closed-beta-mobile-audit.md` (PR #9, read from `origin/cursor/closed-beta-mobile-audit-e941`).

## QA matrix

Live-verified in a browser at 390Ã—844 and 430Ã—932 (logged-in admin, plus guest via HTTP for auth). "Overflow" = `document.documentElement.scrollWidth > clientWidth`.

| Surface | Pattern | 390 | 430 | Notes |
|---|---|---|---|---|
| Login `/login/` | P-AUTH | Pass | Pass | New branded ivory shell; stacked fields; 44px controls + 16px inputs; form + register/lost-password links render for guests; logged-in users redirect home. |
| Register `/register/` | P-AUTH | Pass | Pass | Branded shell; username/email/password; `admin-post` handler verified (302 â†’ `/login/?registered=1`, user created). |
| Nav + More sheet | P-NAV | Pass | Pass | Removed dead "Writing Arena" â†’ `/creators/`; Premium hidden from phone hamburger when checkout is off; More sheet already omitted Premium/tips. |
| Story page (Quiet Stage) | P-STORY | Pass | Pass | P0 polish: densified mid-stack (score/progress/6-stat ledger); action dock one row no-scroll at 390/430 (Shelf short label); sticky tabs clear promo; denser TOC rows; sheets above tab bar. Search pin at <=820 preserved. |
| Chapter reader | P-READ | Pass | Pass | P0 polish: compact end dock (Prev/Top/Library/Like + Continue primary); Type (Aa) label; sheets below top progress with internal scroll; DF safe-area + no Contents clash; default thin top progress line (swipe-up/tap expands). |
| Explore | P-DISCOVER | Pass | Pass | No overflow; bookmark buttons are 34px (secondary action, audit-declared "usable"); search 48px, filters/sort â‰¥44px. |
| Library | P-LIBRARY | Pass | Pass | No overflow; no sub-44px primary actions. |
| Collections | P-LIBRARY | Pass | Pass | `CollectionsPhone` two-column tiles + full-width list render; no overflow. Ten poster tiles (incl. Strongest Fans); polished CollectionsPhoneArt. |
| Communities | P-SOCIAL | Pass | Pass | Fixed Open/Join/Create (28â†’44px) and pills/chips (36-39â†’44px). |
| Social feed (`/social/`) | P-SOCIAL | Pass | Pass | Restored the "Communities" tab (was filtered out on phone, removing the in-feed community browse path); fixed the active "For You/Following" chip accent background tint that read as a discolored strip against the post cards. |
| Settings | P-SETTINGS | Pass | Pass | No overflow; no sub-44px controls; 16px inputs. |
| Profile | P-SETTINGS | Pass | Pass | Fixed mode buttons (34â†’44), tabs (39â†’44), shelf tabs (32â†’44), quest chips (27â†’44), small buttons (33â†’44). |
| Studio Overview / Stories / Analytics | P-STUDIO | Pass | Pass | Single column, no page-level horizontal scroll, charts show honest empty states, demo banners labeled. Fixed Manage/View (33â†’44) + header range/icon (38-39â†’44). |
| Weekly Prompt `/writing-arena/` | P-PROMPT-HUB | Pass | Pass | Phone IA recompose (not padding): compact chrome; invite card owns fold with in-card hourglass; sticky â‰¥44px pills; Your week under invite; sheet Rules/LB/Past; denser letter cards + Vote thumb-first; Write sticky chip + Save/Submit above tab bar. Desktop â‰¥721 cinematic hero + 2-col aside spirit unchanged. |

## Files changed

### Full-site mobile follow-up

On phones, Story Contents puts the title above the date and reading time (P-STORY), Studio Stories uses the list view with search, status and sort intact (P-STUDIO), and Premium presents a readable coming-soon panel. Scrollable tabs and filter rails share directional edge fades that indicate more content only while the rail can scroll. The landscape check uses a touch viewport of 844x390 in addition to the 390x844 portrait check; verify both in light and dark.

| Pattern | File | Change |
|---|---|---|
| P-AUTH | `PHP/HearthWriteAuth.php` (new) | Ensure login/register pages, shortcodes, `body_class`, enqueue, logged-in + failed-login redirects, `admin-post` register handler (nonce + rate limit + email verify). |
| P-AUTH | `CSS/HearthWriteAuth.css` (new) | Ivory shell via `--hw-fe-*`; â‰¥44px controls and 16px inputs at â‰¤720; clear of tab bar. |
| P-AUTH | `functions.php` | Lazy-load auth on `login`/`register` path segments + `hw_register` admin-post action. |
| P-AUTH | `docs/css-system.md` | Register `HearthWriteAuth.css`. |
| P-READ | `PHP/HearthWriteChapterReaderRender.php` | Drop stale "(coming soon)"; add phone toolbar (Contents + Aa). |
| P-READ | `JS/HearthWriteChapterReader.js` | Wire phone toolbar to toggle `is-phone-tools` / `is-phone-toc` bottom sheets. |
| P-READ | `CSS/HearthWriteChapterReader.css` + `CSS/HearthWritePhone.css` | Floating toolbar styles + `is-phone-toc` TOC bottom sheet. |
| P-READ | `CSS/HearthWritePhone.css` | P0: compact end dock; progress line + expand; sheet height/scroll/z; DF chrome. |
| P-READ | `PHP/HearthWriteChapterReaderRender.php` | Toolbar label Text->Type; shorter end-dock labels. |
| P-READ | `JS/HearthWriteChapterReader.js` | Progress expand gesture; DF closes sheets; prose tap dismisses sheets. |
| P-NAV | `PHP/HearthWriteGlobalNav.php` | Remove "Writing Arena" `/creators/`; gate Premium in phone hamburger on `hw_premium_nav_enabled()`. |
| P-STORY | `CSS/HearthWriteStoryPageCSS.css` | Pin chapters-tools sort toggle to fixed size at â‰¤820 so search input keeps usable width. |
| P-STORY | `CSS/HearthWritePhone.css` | Phone densify: compact mid-stack, no-scroll dock, sticky+promo offset, dense TOC, sheet clearance. |
| P-STORY | `CSS/HearthWriteStoryPageCSS.css` | Quiet-stage <=720 cover/ledger densify; chapter row min-height. |
| P-STORY | `PHP/HearthWriteStoryHeroRender.php` | Ledger Reviews cell class; status `data-status` for phone short labels. |
| P-STORY | `JS/HearthWriteStoryFrontendJS.js` | Keep status `data-status` in sync on update. |
| P-SOCIAL | `frontend/src/phone/phone-layouts.css` | Communities Open/Join/Create + pills/chips â‰¥44px. |
| P-SOCIAL | `frontend/src/sections/feed/FeedApp.tsx` | Restore the "Communities" tab at all widths. |
| P-SOCIAL | `frontend/src/sections/feed/feed-app.css` | Active feed chip: drop accent background tint (keep border/underline). |
| P-SETTINGS | `CSS/HearthWritePhone.css` | Profile mode buttons/tabs/shelf tabs/quest chips/small buttons â‰¥44px. |
| P-STUDIO | `CSS/HearthWritePhone.css` | Studio Manage/View + header range/icon â‰¥44px. |

| P-PROMPT-HUB | `PHP/HearthWriteArenaRender.php` | Phone IA markup: invite art, Your week label, sheet wrappers, write chip/dock, vote-first card actions. |
| P-PROMPT-HUB | `CSS/HearthWriteArena.css` | â‰¤720 recompose (invite fold, sticky pills, sheets, denser cards, write sticky dock); â‰¥721 cinematic hero preserved. |
| P-PROMPT-HUB | `docs/closed-beta-mobile-patterns.md`, `docs/weekly-prompt.md`, `docs/closed-beta-mobile-port.md` | Expand P-PROMPT-HUB to full phone IA; 390/430 notes. |
| P-ALL | `docs/closed-beta-mobile-patterns.md` | Reference patterns (P-NAVâ€¦P-STUDIO). |
