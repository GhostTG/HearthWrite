# HearthWrite social system

Engineering contract for the **first-class social layer**: Communities, posts/feeds, topic follows, messaging, and notifications — integrated with existing follows, Commons Trust, progression, Arena, and Embers.

| Related | Doc / code |
|---------|------------|
| Legacy DMs / friends | [`social-messaging-system.md`](social-messaging-system.md) |
| Story follows / reviews | [`interaction-system.md`](interaction-system.md) |
| Commons Trust / XP | [`progression-system.md`](progression-system.md) |
| AJAX | [`ajax-endpoints.md`](ajax-endpoints.md) |
| React islands | [`frontend-architecture.md`](frontend-architecture.md) |
| Schema | [`database-schema.md`](database-schema.md) |

---

## Locked product decisions

| Decision | Choice |
|----------|--------|
| Community identity | **First-class** `hw_communities` (+ memberships, invites, roles) |
| Friends | **Keep** as optional mutual layer |
| DM default | **`friends`** (recommended); user may choose `everyone` \| `followers` \| `following` \| `friends` \| `nobody` |
| Follow (member) | Content relationship — distinct from friends / join / DMs |
| Reputation | **Commons Trust only** (`hw_community_reputation`) — no Social Score |

Reader onboarding is a full page on the self profile (`/profile/`), not a modal. It replaces the profile when the viewer has no saved `hw_reader_genre_prefs`, or when they open `?hw_genre_onboard=1` (or `preview`). `?hw_reader_step=1`–`4` renders that step. Skip for now is the only dismissal: it links to `?hw_genre_onboard=skip`, which shows the profile for that request and does not write a preference. Genre picks still save through `hw_save_reader_genres`. Follow uses `hw_social_follow_toggle`. Add uses `hw_set_reader_status` (`want_to_read`). Mature Hide / Blur / Show saves through `hw_settings_save_content_prefs` (`hw_content_prefs`). The Tags step does not store a preference. It lists the live `story_tag` catalog (Tropes, Setting, Tone, Style, Themes). Each name links to Explore with that category as the query argument (`trope`, `setting`, `tone`, `narrative_style`, `theme`), the same names `hw_explore_build_story_query_args` reads. Filter pills only show or hide those groups. Content-flag names are read-only text. Shelf counts are one grouped `reader_status` count. The Following list comes from the existing follow data. There are no notification toggles, no New chapters control, and no Weekly Prompt switch.

Profile P2d uses the existing profile, social, library, and progression data. The page ground is the flat clay room (`var(--room)`) for the full document, and the identity rail is sticky. The banner is that same walnut (or Ember, Moss, Herringbone, or an upload) at the locked scene height; with no upload it is the solid preset, not an empty tray. A member with no avatar attachment shows initials in the ember ring. The overview keeps the existing public panels in a six-column grid. Favorite covers stay one-sixth of the rail (a short shelf does not stretch), with arrows only when more than six exist. Achievement tiles show the first nine from the badge catalog, the earned-of-total count, and View all opens the existing path modal. Weekly Prompt titles link through `hw_arena_entry_url`, and the date and word count are separate (`Aug 3 · 478 words`), with `vote_count` when that column is present. Message sits beside Follow on someone else's profile when `hw_social_messaging_enabled()` is on, using the existing DM link. The owner still edits the banner from Edit banner, which posts the existing `hw_profile_save_featured` action. Hidden fields repeat the stored bio, hearth, flags, featured badges, and profile theme (an equipped shop theme is display-only and is not written back). The focal slider is named `banner_focal_y`, so a banner save keeps the current focal point. The mockup's author-note voting card is omitted: `hw_profile_footer_quote` is a profile quote, not an author's note, and there is no existing note-vote contract.

Creator onboarding reuses `hw_profile_save` to edit the existing bio, WordPress display name and handle, and genre selections. Genre labels use the existing `hw_profile_identity_tags` field and are resolved against the existing genre taxonomy; no new endpoint or meta key is introduced. Banner customization remains in the Profile editor.

### Commons Trust formula (D11 quality-only shipped 2027-01-01)

Raw volume weights (topics, replies, reactions) are `0`. Only eligible-voter net votes (account ≥ 7 days, verified email, non-self, reciprocal-damped) ×2, account age bonus (max 36), eligible review helpful net votes ×2, and eligible chapter comment net votes ×2 contribute to Commons Trust.

### Dark-launched Community Expansion (`HW_SCHEMA_VERSION = 29`, Flagged OFF by default)

Gated behind `hw_communities_v2_expansion_enabled()` in `HearthWriteSocialReact.php` (defaults to `false`; `HW_COMMUNITIES_V2_EXPANSION` constant or admin-only `?hw_comm_v2=1` preview; exposed to React as `boot.features.communitiesV2`):
- **Reading Clubs & Checkpoint Buddy Reads (`HearthWriteSocialReadingClubs.php` + lazy `RoomReadingClubsTab.tsx`):** `hw_community_reading_clubs` + `hw_community_club_checkpoints`, server-verified `unlocked_by_progress` spoiler veil via `hw_tracking_marks`, AJAX `hw_community_club_list|save|checkpoint_save`.
- **Community Writing Sprints / Hearth Sprints (`HearthWriteSocialSprints.php` + lazy `RoomSprintsPanel.tsx`):** `hw_community_sprints` + `hw_community_sprint_entries`, 15/20/30-min lobby→running→debrief→ended timer, word-delta logging, zero duplicate XP (`gam_firewall` clean), AJAX `hw_community_sprint_list|start|join|log`.
- **Onboarding Community Matchmaker (`HearthWriteReaderOnboardingData.php` / `Render.php`):** Optional skippable Step 5 recommending active communities matching `hw_reader_genre_prefs` — completely omitted when flag is `false`.
- All 7 Wave 5 AJAX endpoints fail closed with HTTP `404 feature_disabled` while the flag is `false`.

| Signal | Weight (decided) | Weight (shipped) |
|---|---|---|
| Topic posted | **0** | **0** |
| Reply posted | **0** | **0** |
| **Net votes** on your content from **eligible voters** (account ≥ 7 days, verified email; self-votes excluded; reciprocal upvote rings dampened) | ×2 | ×2 |
| Reactions received | **0** | **0** |

Volume is rewarded by XP only. Rules are in [`gamification.md`](gamification.md) §5.1.

Score per scope clamped 0–5000. Profile total also includes a **sitewide** (`global`) row:

| Extra | Effect |
|-------|--------|
| Account age | Slight bonus (~+3 / 45 days, max 36) |
| Weekly Prompt participation | Distinct recent prompts ×8 (max 48) + votes received on entries (max 40) |
| Review helpful net votes (eligible voters) | ×2 |
| Chapter comment net votes (eligible voters) | ×2 |

Affects: review weighting, Jobs Board capacity/sort chips. Not RPG XP. Not moderation report weight (Phase 2).

**Firewall:** Trust never reads XP, tiers, badges, streaks or streak-freeze purchases, and XP never reads Trust. Chapter comment net votes **are** a Trust input (×2); `progression-system.md` previously said otherwise. Switching to quality-only needs a one-time `tools/hw-audit-trust-scores.php --recalc`, with a dry-run before/after report first, because review weights move with Trust.

| Stack | WordPress auth + `hw_story_nonce` AJAX writes + Vite React islands |

---

## Relationship types

| Relationship | Storage | Meaning |
|--------------|---------|---------|
| Story follow | `hw_reader_interactions` | Content subscription |
| Member follow | `hw_user_follows` | See their posts/updates |
| Topic follow | `hw_topic_follows` | Discovery / For You |
| Friends | `hw_user_friendships` (+ requests) | Mutual; default DM gate |
| Community membership | `hw_community_memberships` | Shared place + roles |
| Block | `hw_user_blocks` | Cross-cutting safety |

---

## Reuse map (do not duplicate)

| System | Keep | Notes |
|--------|------|-------|
| Story follow / shelf / reviews | Yes | Never merge with member follow |
| Member follow / friends / blocks | Yes | Soft-improve block cleanup later |
| DM tables + `hw_dm_*` helpers | Yes | Replace PHP chrome with React |
| Discussion tables `hw_community_topics|replies|votes|reactions|reports|reputation` | Yes | Rehome under first-class `community_id` |
| Story-scoped Community tab | Yes | Content-adjacent; not deleted |
| Notifications table | Yes | Add types; replace UI |
| Commons Trust → Ratings weight | Yes | Authoritative |
| Progression XP / badges / Embers / Arena | Yes | Discovery hooks only |

---

## New tables

| Table | Role |
|-------|------|
| `hw_communities` | First-class community entity |
| `hw_community_memberships` | Roles: `owner` \| `moderator` \| `member`; status active/invited/banned; optional per-member `caps` JSON |
| `hw_community_invites` | Pending Invites tab |
| `hw_community_prompts` | Room Prompts tab (community-scoped writing prompts) |
| `hw_community_events` | Room Events tab (scheduled gatherings) |
| `hw_social_posts` | Lightweight posts (audience public/followers/community) |
| `hw_social_post_comments` | Threaded comments on posts |
| `hw_social_appreciations` | Appreciate (🔥) on posts/comments |
| `hw_topic_follows` | Follow genre/topic terms |
| `hw_feed_events` | Optional fanout index (query-composed first) |

Install / version: `hw_social_v2_db_v` via [`HearthWriteSocialCore.php`](../wp-content/themes/kadence-child/PHP/HearthWriteSocialCore.php). Core + posts + REST/AJAX (`HearthWriteSocialPosts.php`, `HearthWriteSocialApi.php`) are **lazy-loaded** on `/communities/`, `/social/`, `hw/v1/social/*`, and `hw_social_*` writes — not on Home, Explore, or story Community boards. React flags/shells stay always-on in `HearthWriteSocialReact.php`.

---

## Migration (genre scopes → first-class)

1. Install new tables.
2. Seed curated communities (Fantasy Writers, Science Fiction, …) keyed to genre terms where possible (`settings.genre_term_id`).
3. Copy `hw_community_members` rows with `scope_type=genre` into `hw_community_memberships` when a seed maps to that term.
4. Add nullable `community_id` on topics (discussion boards can attach to a first-class community).
5. Story + platform scopes remain; Suggestions stays platform until migrated.
6. Migrator: `hw_social_v2_migrate_genre_communities()` — idempotent.

---

## Surfaces & flags

| Surface | Shortcode / URL | Flag | Island |
|---------|-----------------|------|--------|
| Communities discovery + room | `[hearthwrite_communities]` · `/communities/` | `HW_COMMUNITIES_REACT` | `communities` |

React Communities browse (`/communities/` and `?tab=mine`) is a clay hall inside the shared 1344px frame (`--gx`). The title row is search plus Create a community. The left rail is Activity, Communities, Messages (DM unread count), and Profile, then pending invites and a Genres tray. Under 900px that rail stacks under the directory so invites stay on the page. The main column is a KPI tray (active communities, people in active communities, open prompts in active communities), featured communities that have `settings.featured` (none, when none are flagged), and a directory (All / Mine, category, sort, one row per community). All is the top 100 active communities by member count. When more exist, the All badge and the unfiltered pager read `100 of N`. Mine is the viewer's active memberships in active communities, including ones outside that 100. Choosing All removes `tab` and `#joined` from the URL. `?hw_community=` opens the clay room (`room_tab=prompts|events` switches tabs; discussion omits the param). `?hw_space=` is still the PHP discussion board. `CommunityDTO.last_active_at` still sorts Most active and is labeled last post. Clicking a post opens a focus view at `/communities/?hw_community={slug}&hw_post={id}` (or `/social/?hw_post={id}` for feed-only posts).

**Room art:** the retired watercolor room plates and their PHP pickers (`hw_community_asset_url()`, `hw_profile_banner_presets()` presets) were removed. Community surfaces now render without hero room art; profile banners use custom uploads.

**Clay browse:** Discovery is `DiscoveryView` plus `communities-browse.css` (clay tokens only). The payload is still `GET hw/v1/social/communities`. Added read-only fields: `stats` (active community count, distinct people with an active membership in an active community, open prompts in active communities), `messages_unread` (`hw_dm_unread_count_for_user`), and per loaded community `posts_week` (public visible posts in 7 days) and `open_prompts`. The three site totals are cached for 60 seconds (`hw_communities_browse_totals_v2`). Week and prompt aggregates run only for the community ids in the payload. The Genres tray is `popular_topics` with no hash prefix (`term->count` is stories in that term, labeled stories). A genre links to a community only when that community's `settings.genre_term_id` matches. Pending invites are limited to active communities. The React room (`?hw_community=`) uses the same clay tokens and 1344px frame: title row (Invite when `permissions.invite`, Manage when the viewer has a staff cap, Joined/Join), identity tray (icon, category label, owner/moderator chip, description, Members / Posts this week / Open prompts), left rail (Activity, Communities, Messages, Profile), Discussion / Prompts / Events with Hot/New, and right-rail trays for open prompts, scheduled events, members (Follow via `hw_social_follow_toggle`), and rules. The room payload adds `community.posts_week`, `community.open_prompts` (same grouped counts as the hall, for that one id), `counts.discussion` (visible posts) and `counts.events_scheduled`, and `members[].following` (one follow-table query for the loaded member ids). The clay body background applies while `.hw-communities-app--browse` or `.hw-communities-app--room` is mounted. The PHP `?hw_space=` board keeps its topics, composer, votes, and rails. On that view the Kadence title band is hidden, the "Story discussion board" kicker is not rendered, the title uses Cormorant, body copy uses Lora, chrome uses DM Sans, and the hub link is white on ember inside the 1344px frame on the walnut ground. The dark panel chrome is not a clay tray. Rebuild the island with `cd frontend && npm run build`.
| Social activity feed | `[hearthwrite_feed]` · `/social/` (never `/` homepage or `/feed/` RSS) | `HW_FEED_REACT` | `feed` |
| Messages | `[hearthwrite_messages]` · `/messages/` | `HW_MESSAGES_REACT` | `messages` |
| Notifications | `[hearthwrite_notifications]` · `/notifications/` | `HW_NOTIFICATIONS_REACT` | `notifications` |

The Feed renders For You / Following / Communities tabs, an inline post composer, and a Prompts rail populated from the existing home prompt and open prompts in the reader's communities. It continues to use the existing social feed, post-create, and community-room routes.

On phones, Suggestions keeps search on the board, moves status, sort, and category controls into the Filters sheet, and opens the existing composer with **+ Suggest something**. The filter URL parameters and submission flow are unchanged.

The Notifications island groups its Activity / Reading / Conversations / System inbox by day, supports All / Unread filtering, and shows friend requests and in-app preference controls in the side rail. It reads and saves the existing notification preference keys and uses the existing friend-request and mark-read AJAX actions.

Global nav bell: recent-notifications dropdown (PHP) with **Mark all read** (`hw_notifications_mark_read`) and **View all notifications** → `/notifications/`. Not an island. The React hub also exposes **Mark all read** in the page header.

React flags default **on** (`hw_react_flag_enabled()`). Kill switch: `define('HW_*_REACT', false)`. QA: `?hw_ui=php` or `?hw_ui=react`.

---

## REST (read)

| Endpoint | Purpose |
|----------|---------|
| `GET hw/v1/social/communities` | Discovery payload (featured, all, topics, recommendations, my, invites, stats, messages_unread, posts_week, open_prompts) |
| `GET hw/v1/social/communities/{id}` | Room payload (discussion, members with `following`, prompts, events, `counts.discussion`, `counts.events_scheduled`, `community.posts_week`, `community.open_prompts`) |
| `GET hw/v1/social/posts/{id}` | Single post + comments (focus page) |
| `GET hw/v1/social/feed` | `tab=for_you\|following\|communities` |
| `GET hw/v1/social/messages` | Threads + optional conversation |
| `GET hw/v1/social/notifications` | Categorized list |

Cookie-aware; DTO JSON only (no `card_html`).

---

## AJAX (write) — `hw_story_nonce`

| Action | Purpose |
|--------|---------|
| `hw_social_community_create` | Create community (owner); optional `rules`, banner (`cover`) and icon files |
| `hw_social_community_join` | Join / leave |
| `hw_social_community_invite` | Invite member (`invitee_id` or `invitee_login`) |
| `hw_social_community_invite_respond` | Accept / decline |
| `hw_social_community_update` | Edit name/description/category/rules (`edit_settings`); optional banner/icon files |
| `hw_social_community_set_role` | Promote/demote member ↔ moderator (`manage_roles`) |
| `hw_social_community_set_caps` | Default moderator caps and/or per-moderator overrides (`manage_roles`) |
| `hw_social_community_transfer` | Transfer ownership (owner only) |
| `hw_social_community_moderate_member` | Kick, ban, timeout, or clear timeout |
| `hw_social_community_prompt_save` | Create/update community prompt (`manage_prompts`) |
| `hw_social_community_prompt_set_status` | Open/close/archive prompt |
| `hw_social_community_prompt_respond` | Member response → `prompt_response` post |
| `hw_social_community_event_save` | Create/update event (`manage_events`) |
| `hw_social_community_event_set_status` | Schedule/cancel/end event |
| `hw_social_post_create` | Create post (optional `tags`) |
| `hw_social_post_delete` | Soft-delete (`mode=delete`) or archive (`mode=archive`) |
| `hw_social_comment_delete` | Soft-hide comment (author or `moderate_posts`) |
| `hw_social_post_comment` | Comment / reply (`parent_id`) |
| `hw_social_vote` | Up/down vote post or comment (−1/1 toggle); feeds Commons Trust |
| `hw_social_appreciate` | Legacy appreciate toggle (prefer `hw_social_vote`) |
| `hw_social_topic_follow` | Follow / unfollow topic term |

Existing social/DM/community discussion AJAX remains for story boards and graph.

---

## Roles & capabilities

Roles stay `owner` | `moderator` | `member`. Owners delegate via **capabilities** (not custom named roles).

| Cap | Owner | Default moderator | Member |
|-----|-------|-------------------|--------|
| `edit_settings` | yes | no | no |
| `manage_roles` | yes | no | no |
| `transfer_ownership` | yes (never delegable) | no | no |
| `invite` | yes | yes | no |
| `moderate_posts` | yes | yes | no |
| `kick_ban` | yes | no | no |
| `manage_prompts` | yes | yes | no |
| `manage_events` | yes | yes | no |

- Community defaults: `hw_communities.settings.moderator_caps`
- Per-moderator overrides: `hw_community_memberships.caps` (JSON; null = use defaults)
- Gate: `hw_social_community_user_can( $community_id, $user_id, $cap )`
- Hierarchy: `owner` > `moderator` > `member`. Kick/ban/timeout and role edits require a **strictly lower** target rank (never self). Helpers: `hw_social_community_can_act_on_member()`.
- **Timeout:** `hw_community_memberships.muted_until` via `mode=timeout|untimeout` (`moderate_posts`). Blocks community posts/comments until expiry.
- **Message delete:** posts via `hw_social_post_delete`; comments via `hw_social_comment_delete` (author or `moderate_posts`).
- Room payload includes `permissions`, `moderator_caps`, `prompts`, `events`, member `muted_until`
- React room **Manage** control panel (settings, members/roles/timeouts, prompts, events) when any staff cap is true
- Stories tab remains stub

Prompt responses create `hw_social_posts` with `post_type=prompt_response` and `media_json.prompt_id`.

---

## Feed reason codes

Every feed item includes `reason` + `reason_code`:

| Code | Example copy |
|------|----------------|
| `follow_user` | Because you follow {name} |
| `community` | From {community} |
| `topic` | Because you follow {topic} |
| `story_follow` | New chapter from a story you follow |
| `recommend` | Recommended for you |

---

## DM policy

User meta `hw_privacy_dm_policy`:

- `everyone` | `followers` | `following` | `friends` (default) | `nobody`
- Existing threads remain readable when policy tightens (`$existing_conversation`).

---

## Legacy retirement

When React flags are on (default; kill switch `HW_*_REACT` false):

- Hub UI in `HearthWriteCommunitiesExplore.php` / `.js` is **skipped** — `[hearthwrite_communities]` mounts the React island; explore PHP remains fallback only (`hw_ui=php` or `HW_COMMUNITIES_REACT` false).
- Board HTML (`hw_community_render_topics_panel` and vote/reply chrome) lives in [`HearthWriteCommunityRender.php`](../wp-content/themes/kadence-child/PHP/HearthWriteCommunityRender.php) and loads on `/story/`, `/suggestions/`, and `?hw_space=` rooms only. Tables and `hw_community_*` AJAX stay in `HearthWriteCommunity.php`.
- Messages PHP inbox HTML lives in [`HearthWriteMessagesRender.php`](../wp-content/themes/kadence-child/PHP/HearthWriteMessagesRender.php) and loads only when Messages React is off. `hw_dm_*` helpers stay in `HearthWriteMessages.php`.
- Notifications PHP chrome (inbox, prefs form, activity cards) lives in [`HearthWriteNotificationsRender.php`](../wp-content/themes/kadence-child/PHP/HearthWriteNotificationsRender.php) and loads on the PHP inbox fallback, `/profile/`, and `/settings/`. Insert/fanout/prefs AJAX stay in `HearthWriteNotifications.php`.
- Story/genre `hw_space` deep-links still render PHP discussion panels (story topic boards). Studio Community primary CTAs open the React `/communities/` hub; **Create a community** and **Open Communities room** (per story, via `hw_social_ensure_story_community` + `hw_social_community_id` meta) land in React rooms. Legacy PHP `?hw_space=` rooms hide the Kadence title band and no longer render the story-discussion kicker. The board is one centered 1344px frame on the walnut ground: the title, topic list, composer, and rail are clay trays (surface, well fields, ledge), rail headings are sentence case in Cormorant, and the hub link is white on ember. PHP board composers/CTAs/tertiary actions alias controls-kit classes (`hw-btn`); AJAX actions and `data-hw-*` hooks unchanged.
- Do not leave dual write paths for posts/memberships.

## E2E QA matrix

| # | Flow | Expect |
|---|------|--------|
| 1 | Visit `/communities/` (logged out) | Discovery hero, featured, grid; Join prompts login |
| 2 | Create community | Owner membership; appears in My Communities |
| 3 | Join / leave | `member_count` updates; feed Communities tab includes posts |
| 4 | Invite accept | Pending → join; notification type `community_invite` |
| 5 | Post in room | Appears in Discussion + Following feed for members |
| 6 | Vote / comment / reply | Counts update; votes fold into Commons Trust (`scope_type=community`) |
| 7 | Topic follow | Affects For You reason_code `topic` |
| 8 | Follow member | Following feed; Arena “Follow writer” toggles same graph |
| 9 | DM policy `friends` | Non-friends blocked; friends can message |
| 10 | Block user | DMs + social actions gated |
| 11 | Profile Posts tab | Author’s visible posts listed |
| 12 | Commons Trust | Unchanged by follow/appreciate alone |
| 13 | Calling with `community_id` | Requires membership; card exposes `community_id` |
| 14 | Flag off | Legacy PHP hub/messages/notifications still load |
