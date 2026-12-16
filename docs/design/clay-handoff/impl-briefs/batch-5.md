# Batch 5 — Account, feed and economy

Paste this whole file to Code N Dev. Implement only this batch. Depends on batches 1 and 4 (auth, typography, Guidebook links). Repo: GhostTG/HearthWrite (`develop`). Mockups: `docs/design/clay-handoff/shots/`. Author onboarding step 4 may link to Story Manager / Studio, which land in batches 7–8 — ship the draft-ready screen and the links; do not restyle those destinations here.

## Scope

- Notifications v4: Library-style title row (title, unread pill, Settings, Mark all read) → tabbed inbox (Activity / Reading / Conversations / System, All|Unread, day groups) + side rail (Requests, In-app alerts). No hero.
- Profile P2d: full-width non-scene banner (solid Walnut; presets = plain colours, Herringbone, Upload) → sticky identity rail (132px avatar overlapping the banner by ~1/3, Reader/Author pill, name, seals, bio, Follow/Message/Share, 2×2 stats, Achievements 3×3 + n of 9 + View all) + 6-col block grid. Author's note is a plain well card with votes.
- Reader onboarding steps 1, 2, 3 (Preferred tags), 4. No notification toggles. "New chapters" dropped. Weekly Prompt cannot be turned off.
- Author onboarding steps 1, 2, 3 (method chooser: Start fresh / Upload file DOCX·EPUB·TXT·MD / Paste text / Import from URL), 3 import state, 4 "Your draft is ready" (draft card, Studio links, Before-you-publish checklist, Guidebook). Only dismissal is "Skip for now". No first-chapter / publish / schedule step.
- Feed, including the right-rail Prompts (official Weekly Prompt + community prompts).
- Wallet, Premium, Jobs Board J-d2, Cosmetics shop + Inventory tab (its own page).

## Files (live)

- Notifications: `PHP/HearthWriteNotifications.php`, `HearthWriteNotificationsRender.php`, island `frontend/src/islands/notifications/`
- Profile: `PHP/HearthWriteProfile.php`, `HearthWriteProfileRender.php`, `HearthWriteProfileAjax.php`, `HearthWriteProfileBanner.php`
- Reader onboarding: `PHP/HearthWriteProfileGenreOnboarding.php`
- Author onboarding / Create Story: `PHP/HearthWriteCreatorOnboarding.php`, `HearthWriteAuthorDashboardCreateStory.php`, `HearthWriteAuthorDashboardCreateStoryRender.php`, `HearthWriteAuthorDashboardCreateStoryData.php`, import `HearthWriteImportParsers.php`, `HearthWriteImportUrl.php`, `HearthWriteAuthorDashboardImportData.php`
- Feed: island `frontend/src/islands/feed/`, `PHP/HearthWriteSocial*.php`
- Wallet: `PHP/HearthWriteWallet.php`, `HearthWriteEmbers.php`, `HearthWriteWisps.php`
- Premium: `PHP/HearthWritePremium.php`
- Jobs Board: Quest Board `PHP/HearthWriteQuestBoard.php`, `HearthWriteQuestBoardRender.php` (`docs/quest-board-system.md`)
- Cosmetics: `PHP/HearthWriteCosmetics.php`, `HearthWriteCosmeticsRender.php`, `HearthWriteCosmeticPacks.php`, `HearthWriteCosmeticsAjax.php`

## Shots to match

All under `docs/design/clay-handoff/shots/w1-pages/`:

- `medium/shots-v4/notifications-dark-{1440,390,full}.jpg`
- `medium/shots-v8/p2d-reader-side-dark-1440.jpg`, `p2d-author-side-dark-1440.jpg`, `p2d-dark-{full,390}.jpg` — **not** the p2e files unless Tre says otherwise
- `medium2/shots-v2/onb-reader-{1,2,4}-dark-{1440,390}.jpg`, `onb-reader-3-dark-{1440,full,390}.jpg`
- `medium2/shots-v2/onb-author-{1,2}-dark-{1440,390}.jpg`
- `medium2/shots-v3/onb-author-3-dark-*`, `onb-author-3-import-dark-*`, `onb-author-4-dark-*`
- `medium2/shots-v2/feed-dark-*`
- `medium2/shots/wallet-dark-*`, `premium-dark-*`
- `medium/shots-v6/jobs-d2-dark-{1440,390,full}.jpg`
- `medium2/shots-v3/cosmetics-dark-*`, `cosmetics-inventory-dark-*`

Read `w1-pages/medium2/IMPLEMENTATION-NOTES.md` before touching Create Story validation.

## Acceptance

- Desktop 1440 side-by-side against the locked shots. 390 where locked. Jobs: the compact dashboard hero stays short so "Open jobs" is already in the first view (~413px at 1440). The in-progress job never repeats in Open jobs.
- Profile banner is a solid/pattern/upload surface — no illustrated scene. Votes on the author's note.
- Cosmetics phone balances use the compact `.m2-bal` pill, not `lib-total` (Library's phone rule hides `lib-total`).
- Premium and theme-pack prices may stay placeholder values; do not invent a new price list.
- No heroes that fill the first screen and duplicate content below. No scenes, captions, drawers, or gradients.

## Carried decisions (must implement)

- **Onboarding drafts skip the hook and the content-rating requirement.** Live Create Story validation currently requires Subtitle/Hook and Content Rating. Add a relaxed draft mode (e.g. `context=onboarding` / `draft_mode=relaxed`) so a draft saves with only **title**, **description** (≤2,000 chars) and **primary genre** (required). Tags are recommended, not required.
- Hook and content rating stay required **to publish**. They appear on the step-4 "Before you publish" checklist and must be enforced at publish / Review & Launch, not at draft save.
- Onboarding offers no publish or schedule action. Step 4 ends on Story Manager / Writing Studio.
- Import methods map to existing endpoints: `hw_import_upload_file` (DOCX/EPUB/TXT/MD, 20MB), `hw_import_parse_paste`, `hw_import_parse_url` (certified adapters). Imported drafts use the same relaxed draft mode.
