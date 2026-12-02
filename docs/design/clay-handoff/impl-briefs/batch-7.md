# Batch 7 — Studio and Almanac

Paste this whole file to Code N Dev. Implement only this batch. Depends on batch 1 (Studio shell primitives, tokens). Repo: GhostTG/HearthWrite (`develop`). Mockups: `docs/design/clay-handoff/shots/`.

## Scope

Writing Studio, logged-in author desk:

- Studio home (Overview) — **confirm the shot version with Tre before building** (v3 is in `LOCKED.md`; v4 and v5 were built later). Until answered, do not guess; leave Overview for a follow-up PR if needed and still ship the other panels.
- Stories: Shelf and List tabs.
- Studio Community, Art, Settings (single pages, no tabs in live code).
- Monetization: Overview, Earnings, Payouts, Tips, Paid chapters, Promotions. The 12-month earnings chart lives on Earnings, not Overview.
- Analytics v8 tabs: Overview, Audience, Retention, Chapters, Reception. This is the approved Analytics lock (t798u).
- Almanac index and one topic reader (Fan Score as the sample topic). Almanac was locked t801u.

Shared Studio nav (Overview, Stories, Analytics, Almanac, Community, Art, Monetization, Settings) and the story switcher / 30-60-90 range picker on Analytics as in v8.

Out of scope: Story Manager and Focus Write (batch 8).

## Files (live)

- Shell and Overview: `PHP/HearthWriteAuthorDashboard.php`, `HearthWriteAuthorDashboardOverviewRender.php`, `HearthWriteAuthorDashboardOverviewData.php`
- Stories: `HearthWriteAuthorDashboardStoriesRender.php`, `HearthWriteAuthorDashboardStoriesData.php`
- Community / Art / Monetization: `HearthWriteAuthorDashboardCommunity.php`, `HearthWriteAuthorDashboardArt.php`, `HearthWriteAuthorDashboardMonetization.php`
- Analytics: `HearthWriteAuthorDashboardAnalyticsRender.php`, `HearthWriteAuthorDashboardAnalyticsCharts.php`, `HearthWriteAuthorDashboardAnalyticsData.php`, plus Audience and Chapters render/data files
- Almanac: `PHP/HearthWriteStudioAlmanac.php`, `CSS/HearthWriteStudioAlmanac.css`
- Routes: `/studio/?hw_dashboard=<panel>` (`overview`, `stories`, `analytics`, `almanac`, …)

Keep the parity checklists open: `w1-pages/hard/ANALYTICS-PARITY.md`, `ANALYTICS-CLEANUP.md`, `ANALYTICS-AUDIT.md`, `set-b/SET-B-PARITY.md` (Almanac section).

## Shots to match

Analytics (required):

- `docs/design/clay-handoff/shots/w1-pages/hard/studio-pages/shots-v8/studio-analytics-v8-{overview,audience,retention,chapters,reception}-dark-{full,390}.jpg`

Almanac (required):

- `docs/design/clay-handoff/shots/w1-pages/hard/set-b/shots-v1/almanac-dark-{full,390}.jpg`
- `docs/design/clay-handoff/shots/w1-pages/hard/set-b/shots-v1/almanac-topic-dark-{full,390}.jpg`

Other Studio panels (treated as locked at t791u / shots-v3 unless Tre says otherwise):

- `docs/design/clay-handoff/shots/w1-pages/hard/studio-pages/shots-v3/studio-stories-{shelf,list}-dark-{full,390}.jpg`
- `studio-community-main-dark-{full,390}.jpg`, `studio-art-main-dark-{full,390}.jpg`, `studio-settings-main-dark-{full,390}.jpg`
- `studio-monetization-{overview,earnings,payouts,tips,paid,promotions}-dark-{full,390}.jpg`

Studio home, pending Tre:

- v3: `w1-pages/hard/shots-v3/studio-dark-{1440,full,390}.jpg`
- v4: `w1-pages/hard/shots-v4/studio-dark-*`
- v5: `w1-pages/hard/shots-v5/studio-v5-dark-{full,390}.jpg`

## Acceptance

- Desktop 1440 side-by-side against each locked shot. 390 where locked.
- Analytics v8 specifics: Overview hero has the 168×252 cover, 36px Cormorant title, Story Health 77 (Strong, heart-pulse) stacked above Momentum 87 (Surging, flame), Signals as a lead chip plus pills, **no** small breakdown row. Story switcher lives in the header next to the 30/60/90 picker on every tab. The slim story bar is **not** on Audience, Retention, Chapters or Reception.
- Each headline number lives on exactly one Analytics tab. No card subtitles. Area fill only on charts that are area charts in live code, flat low-opacity, no gradient.
- Almanac uses Studio shell, solid fills, no atmosphere/crest assets if they are absent in the repo (they were missing from the export; do not invent a gradient hero).
- White text on ember buttons. Follow = bookmark. No captions, drawers, or scenes.
- Do not put a bare `v7` class on `main` (it collides with a homepage hook and collapses the Studio grid).

## Carried decisions — half-finished live items to fix in this batch

- **Almanac CSS:** base CTA declarations are orphaned in `CSS/HearthWriteStudioAlmanac.css`; attach them so Analytics / Guidebook CTAs style correctly.
- **Almanac hover hints on Analytics:** glossary dotted-underline / hover hint CSS is only enqueued on the Almanac route. Enqueue or share it so Analytics term links get the same hints, not only native `title`s.
- **"How shelves work" dead link:** Visibility action routes to `discovery-and-shelves`, which is outside the Almanac allowlist and opens "Entry not found". Point it at a real allowlisted Almanac (or Guidebook) entry, or remove the action if no entry should exist. Do not leave "Entry not found".

Do not invent Analytics scores. The audit lists every real score; there is no standalone Freshness or Engagement score.
