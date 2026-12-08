# Social messaging system (Friends & DMs)

Engineering reference for member-to-member relationships and private 1:1 messaging.

| Module | File |
|--------|------|
| Social graph | [`HearthWriteSocialGraph.php`](../wp-content/themes/kadence-child/PHP/HearthWriteSocialGraph.php) |
| Direct messages | [`HearthWriteMessages.php`](../wp-content/themes/kadence-child/PHP/HearthWriteMessages.php) |

Related: [`account-settings.md`](account-settings.md), [`interaction-system.md`](interaction-system.md) (story follows — separate), [`ajax-endpoints.md`](ajax-endpoints.md).

---

## Product model

| Layer | Behavior |
|-------|----------|
| **Member follow** | One-way; distinct from story `follow` in `hw_reader_interactions` |
| **Friends** | Mutual; request → accept/decline/cancel → symmetric rows |
| **Block** | Either direction prevents DMs, friend requests, guestbook posts |
| **DM policy** | Recipient meta `hw_privacy_dm_policy`: `everyone` \| `followers` \| `following` \| `friends` (recommended default) \| `nobody` |
| **Guestbook** | Public profile wall; not replaced by DMs; block-aware |

Feature flag: `hw_social_messaging_enabled` filter / option `hw_social_messaging_enabled` (default on).

**React UI (default / paint owner):** When `hw_messages_react_enabled()` is on (default), `[hearthwrite_messages]` mounts `#hw-messages-root` → `MessagesApp` (see [`social-system.md`](social-system.md)). Kit chrome: solid-accent mine bubbles, day separators + 5‑minute grouping, relative timestamps, circular send `IconButton`, optimistic pending/failed send, `useToast`/`hwToast`. Rebuild `frontend` for the island to ship. PHP helpers and tables stay in `HearthWriteMessages.php`.

**Clay Batch 6 UI:** The React Messages shell now uses the shared theme tokens for its two-column one-to-one inbox, conversation pane, bubbles, and composer. The page ground is the flat clay room (`var(--room)`), including on ultrawide, and the ember field is not painted. From 1440px up the stage is the shared 1344px frame, centred, including on ultrawide. The DM privacy action links to the existing `/settings/#privacy` page; New message routes to the existing profile surface, where the established profile Message action starts an eligible thread. No recipient-search API or new contract was added. Group chats remain deferred, and the PHP fallback remains available.

**PHP inbox (React off):** Same kit patterns in `HearthWriteMessagesRender.php` + `HearthWriteMessages.js` / CSS. AJAX/REST actions, nonces, and `data-hw-*` hooks unchanged.

Related social layer (communities, posts, feed): [`social-system.md`](social-system.md).

---

## Tables

| Suffix | Role |
|--------|------|
| `hw_user_follows` | One-way follow. Imported attribution accounts can be followed. Orphan authors cannot. |
| `hw_user_friend_requests` | Pending/declined/cancelled/accepted requests |
| `hw_user_friendships` | Two rows per mutual friendship |
| `hw_user_blocks` | Blocker → blocked |
| `hw_dm_conversations` | Canonical pair `(user_a < user_b)` |
| `hw_dm_messages` | Message bodies |
| `hw_dm_read_state` | Per-user read cursor |

Denormalized counts: user meta `hw_social_follower_count`, `hw_social_following_count`, `hw_social_friend_count`.

---

## Policy gate

`hw_dm_can_message($sender, $recipient, $existing_conversation)` returns false when:

- Self, block, paused/pending-delete sender, unverified sender (email gate)
- Recipient `nobody` and no existing thread
- Recipient `friends` and not mutual friends (unless existing thread)

---

## Surfaces

| Surface | URL / shortcode |
|---------|-----------------|
| Messages hub | `/messages/` · `[hearthwrite_messages]` |
| Profile actions | Follow member, Add friend, Message, Block |
| Profile People tab | Friends, followers, following lists |
| Settings Privacy | DM policy + blocked members |
| Global nav | Messages icon + unread badge (separate from notifications bell) |
| Communities browse and room | Messages row uses the same `hw_dm_unread_count_for_user` count. The badge is omitted at 0. Room member Follow uses `hw_social_follow_toggle`. |
| Global nav notifications | Bell opens a recent-notifications dropdown (same pattern as account menu); **Mark all read** clears unread; **View all notifications** → `/notifications/` |
| Notifications | Types `dm_message`, `friend_request`, `friend_accepted` |

---

## AJAX (logged-in, `hw_story_nonce`)

See [`ajax-endpoints.md`](ajax-endpoints.md) § Social & messages.

Rate limits: follow burst, friend requests, `dm_send` (30/min).

---

## Realtime

Polling only: `hw_dm_unread_count` from messages JS (~45s when tab visible). No WebSockets in v1.

---

## Account lifecycle

| Status | Send DMs / friend requests | Read archive |
|--------|---------------------------|--------------|
| `paused` | No | Yes |
| `pending_delete` | No | Yes |
| Deleted user | Other party sees “Former member” placeholder | — |

---

## Out of scope (v1)

Group DMs, attachments, typing indicators, E2E encryption, WebSockets.
