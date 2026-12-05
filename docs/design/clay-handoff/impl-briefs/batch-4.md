# Batch 4 — Site pages, Guidebook, Weekly Prompt

Paste this whole file to Code N Dev. Implement only this batch. Depends on batch 1 chrome. Repo: GhostTG/HearthWrite (`develop`). Mockups: `docs/design/clay-handoff/shots/`.

## Scope

- Easy batch 1 (locked): Weekly Prompt hub, Guidebook hub, Suggestions, Settings (appearance: Dark / Light / Sepia tiles, Dark selected, **no Ember** on this settings page), Login.
- Easy batch 2 (locked): Register, 404, Privacy, Terms, About, Guidelines, Originality & Import.
- Medium 2: Guidebook article; Weekly Prompt entry, archive, results.
- Do **not** rebuild How Rankings Work or Migrate from Royal Road. Rankings how-to lives in the Guidebook (`/guidebook/topic/how-discovery-decides/`, `/guidebook/topic/how-ratings-work/`). Import how-to lives in Guidebook *Importing a Story*; public trust copy lives on Originality & Import.

Out of scope: onboarding, Wallet, Premium, Jobs, Cosmetics, Feed, Profile, Notifications (batch 5).

## Files (live)

- Auth: `PHP/HearthWriteAuth.php`
- Settings: `PHP/HearthWriteSettings.php`
- Legal / launch: `PHP/HearthWriteLegal.php`, `HearthWriteLaunchPages.php`
- Guidebook: `PHP/HearthWriteGuidebook.php`, `HearthWriteGuidebookRender.php`, `HearthWriteGuidebookSeed.php`, `HearthWriteGuidebookSeedDiscovery.php`
- Suggestions: `PHP/HearthWriteSuggestions.php`
- Weekly Prompt: island `frontend/src/islands/weekly-prompt/`; PHP under the Arena module `PHP/HearthWriteArena.php`, `HearthWriteArenaRender.php`, `HearthWriteArenaAjax.php` (confirm against `docs/weekly-prompt.md` if names differ on current `develop`)
- Import copy / parsers (for Originality page links only): `PHP/HearthWriteImportParsers.php`, `HearthWriteImportUrl.php`

## Shots to match

All under `docs/design/clay-handoff/shots/w1-pages/`:

- `easy/shots/weekly-prompt-dark-{1440,full,390}.jpg`
- `easy/shots/guidebook-dark-{1440,full,390}.jpg` — header is **The Guidebook** with no sentence or caption under the title
- `easy/shots/suggestions-dark-{1440,full,390}.jpg`
- `easy/shots/settings-dark-{1440,390}.jpg`
- `easy/shots/login-dark-{1440,full,390}.jpg`
- `easy/shots/register-dark-{1440,full,390}.jpg`
- `easy/shots/404-dark-{1440,390}.jpg` (no full; identical to 1440)
- `easy/shots/{privacy,terms,about,guidelines,originality}-dark-{1440,full,390}.jpg`
- `medium2/shots/guide-article-dark-*`
- `medium2/shots/wp-{entry,archive,results}-dark-*`

## Acceptance

- Desktop 1440 side-by-side against each dark shot. 390 where locked. `scrollWidth` matches the frame.
- Suggestions, Weekly Prompt entries, and any posting on these pages use **up/down votes + net score**, not a single Like.
- Guidebook hub has no caption under the title. Explanations stay in Guidebook articles, not as page subtitles.
- Settings appearance tiles are Dark / Light / Sepia only (Ember belongs on the Reader, not this page).
- White text on ember buttons. No gradients, drawers, or scenes.
- These pages were mocked dark-only; do not regress existing light tokens if the site theme can switch.

## Carried decisions

- "How Rankings Work" and "Migrate from Royal Road" stay dropped.
- Weekly Prompt cannot be turned off (relevant later for onboarding; do not add a toggle here either).
