# Batch 6 — Communities and Messages DM

Paste this whole file to Code N Dev. Implement only this batch. Depends on batch 1 chrome and batch 5 social graph (Follow, notifications, profile links). Repo: GhostTG/HearthWrite (`develop`). Mockups: `docs/design/clay-handoff/shots/`.

## Scope

- Communities browse (discovery / hall of communities).
- Community room (identity, discussion, prompts, events, rules).
- Messages **DM** (one-to-one thread).

**Group chats are deferred. Do not implement the messages-group view**, even though `w1-pages/hard/shots/messages-group-dark-*.jpg` exists. Do not add group-thread UI, group creation, or group inbox rows.

Out of scope: Studio's "Community" author panel (batch 7). The earlier option explorations in `docs/design/clay-handoff/shots/community/cm-*.html` are not the lock.

## Files (live)

- Communities: `PHP/HearthWriteCommunitiesExplore.php`, `HearthWriteCommunity.php`, `HearthWriteCommunityRender.php`, `HearthWriteCommunityAjax.php`, `HearthWriteCommunityReputation.php`, `CSS/HearthWriteCommunity.css`, island `frontend/src/islands/communities/`
- Messages: `PHP/HearthWriteMessages.php`, `HearthWriteMessagesRender.php`, island `frontend/src/islands/messages/`
- Docs: `docs/social-messaging-system.md`, `docs/social-system.md`

`w1-pages/hard/LOCKED.md` is stale (still "not locked yet"). Tre locked these pages on 2026-12-02. Use the hard-batch shots below.

## Shots to match

- `docs/design/clay-handoff/shots/w1-pages/hard/shots/communities-dark-{1440,full,390}.jpg`
- `docs/design/clay-handoff/shots/w1-pages/hard/shots/community-room-dark-{1440,full,390}.jpg`
- `docs/design/clay-handoff/shots/w1-pages/hard/shots/messages-dm-dark-{1440,full,390}.jpg`

Do not match or implement `messages-group-dark-*`.

## Acceptance

- Desktop 1440 side-by-side against each listed shot. 390 where locked. `scrollWidth` matches the frame.
- Community posts use up/down votes + net score, not Like.
- Follow is a bookmark. White text on ember buttons. No gradients, captions, drawers, or scenes.
- A signed-in user can open a community room and a DM thread that visually match the mocks. Group inboxes, if already in live code, should be hidden or left untouched — do not polish them in this PR.

## Carried decisions

- Group DMs / messages-group: deferred for the future.
- Use the hard-batch shots, not the November `community/` option A/B/C explorations.
