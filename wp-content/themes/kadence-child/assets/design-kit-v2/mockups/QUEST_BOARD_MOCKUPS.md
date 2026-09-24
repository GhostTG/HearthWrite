# Quest / Job Board visual mockups

Browsable callings (platform + peer). Complements Profile Progress personal quests; does not replace Weekly Prompt / Challenges.

**Architecture:** [`docs/quest-board-system.md`](../../../../../../docs/quest-board-system.md) — Phases 1–3 shipped (peer hard launch + ivory visuals).

**Live:** `/job-board/` · `?view=mine` · `?view=post` · `?calling={key}` · `?calling=peer_{id}` · `[hearthwrite_job_board]`

## Live views (implemented)

| View | URL | Matches |
|------|-----|---------|
| Browse | `/job-board/` | Ticket bench — in-progress hero, search, Post CTA, open tickets |
| Job detail | `/job-board/?calling=…` | Ivory mockup 02 — meta bar, steps, claim |
| My Jobs | `/job-board/?view=mine` | Ivory mockup 03 — posted / active / review / history |
| Post a job | `/job-board/?view=post` | Ivory mockup 04 — composer + escrow preview |

## Geometric CSS mockups v2 (draft)

Interactive HTML, CSS lattice / seals / kiln — no Recraft, no watercolor wash.

| Concept | Path | Intent |
|---------|------|--------|
| Index | [job-board-v2/index.html](./job-board-v2/index.html) | Hub for the four directions |
| **01 Plaque wall** | [job-board-v2/01-plaque-wall.html](./job-board-v2/01-plaque-wall.html) | Ivory notice wall + hung plaques + official kiln |
| **02 Ticket bench** | [job-board-v2/02-ticket-bench.html](./job-board-v2/02-ticket-bench.html) | Commission desk, perforated escrow tickets |
| **03 Door arcade** | [job-board-v2/03-door-arcade.html](./job-board-v2/03-door-arcade.html) | Walkable CSS doors; empty bay is a vessel |
| **04 Night kiln** | [job-board-v2/04-night-kiln.html](./job-board-v2/04-night-kiln.html) | Cinder-pack option, not default Ember ivory |

These are comps only. Live `/job-board/` still matches ivory PNG 01–04 until a direction is chosen.

## Ivory PNG comps (hard-launch north star)

| Concept | File | Intent |
|---------|------|--------|
| **01 Browse** | [hw-job-board-mockup-01-browse.png](./hw-job-board-mockup-01-browse.png) | Masthead, search/filters, denser rows, Official rail |
| **02 Detail** | [hw-job-board-mockup-02-detail.png](./hw-job-board-mockup-02-detail.png) | Meta bar, scope/steps, sticky claim |
| **03 My Jobs** | [hw-job-board-mockup-03-mine.png](./hw-job-board-mockup-03-mine.png) | Wallet chip, posted/active/review/history |
| **04 Post** | [hw-job-board-mockup-04-post.png](./hw-job-board-mockup-04-post.png) | Full-width form + escrow total |

Adapt to live `--hw-fe-*` tokens (Playfair / DM Sans, ember CTAs). No purple, no parchment chrome.

## Legacy interactive HTML mockups

Open in browser (file or local server):

| Page | Path | Intent |
|------|------|--------|
| **Index** | [quest-board/index.html](./quest-board/index.html) | Hub linking older mockup pages |
| **01 Doorways (A)** | [quest-board/01-board-doorways.html](./quest-board/01-board-doorways.html) | Out of scope for hard launch (mosaic shell deferred) |
| **02 List (B)** | [quest-board/02-board-list.html](./quest-board/02-board-list.html) | Ancestor of current browse layout |
| **03 Calling detail** | [quest-board/03-calling-detail.html](./quest-board/03-calling-detail.html) | Detail ancestor |
| **04 My callings** | [quest-board/04-my-callings.html](./quest-board/04-my-callings.html) | Mine ancestor |
| **05 Post a calling** | [quest-board/05-post-calling.html](./quest-board/05-post-calling.html) | Post ancestor |

Shared styles: [quest-board/mockup-shared.css](./quest-board/mockup-shared.css)

## Carry into implementation

- Stay on PHP/CSS/JS Job Board (no React island this phase)
- Peer composer is a dedicated `?view=post` route (not only inline `<details>`)
- Doorways mosaic remains out of scope
