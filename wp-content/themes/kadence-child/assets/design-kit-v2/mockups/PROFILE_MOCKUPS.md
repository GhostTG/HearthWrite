# Profile v3 visual mockups

Preferred direction for `/profile/` — watercolor atmosphere + polished charcoal UI. **Author and reader profiles are distinct surfaces** (not one layout with empty author sections).

## Reader profiles

| File | Surface |
|------|---------|
| `mockup-profile-v3-reader-public-b.png` | **Public reader — Overview** — rain-window reading hero, READER pill, journey stats, currently reading, reader badges, activity snippets |
| `mockup-profile-v3-reader-self-library-b.png` | **Self reader — Library tab** — continue reading, shelf counts, recent finishes; no Stories tab |
| `mockup-profile-v3-reader-vs-author-b.png` | **Spec sheet** — side-by-side Author vs Reader IA comparison |

## Author profiles

| File | Surface |
|------|---------|
| `mockup-profile-v3-overview-b.png` | **Public author — Overview** — study hero, AUTHOR pill, catalog stats, story shelf |
| `mockup-profile-v3-progress-b.png` | **Progress tab** — Wanderer \| Emberwright seals, badge wall, quests |
| `mockup-profile-v3-self-library-b.png` | **Self author — Library + edit drawer** (legacy combined mockup) |

## Premium / monetization (subscription-first)

| File | Surface |
|------|---------|
| `mockup-profile-v3-wardrobe-shop-b.png` | Wardrobe + Shop (author example; same UX for readers) |
| `mockup-profile-v3-premium-public-b.png` | Public Premium **author** equipped view |
| `mockup-profile-v3-premium-upgrade-b.png` | Premium upgrade modal |

PNG previews under `png-preview/`.

---

## Reader vs author — display contract

Resolve profile **mode** at render time:

| Rule | Mode |
|------|------|
| Published stories OR meaningful author XP | **Author** (or **Hybrid** if both tracks active) |
| Otherwise | **Reader** |

Hybrid users: author layout with reader modules available; Emberwright + Wanderer both visible on Progress.

### Hero

| Element | Reader | Author |
|---------|--------|--------|
| Role pill | `READER` (muted / compass tone) | `AUTHOR` (gold) + optional crown |
| Banner presets | Reading nooks, rain windows, train, café | Study, desk, hearth, studio |
| Stat strip | Chapters read · Stories finished · Streak · Commons trust | Stories · Total reads · Followers · Avg rating |
| Seals in hero | **Wanderer only** (compact chip) | Wanderer + Emberwright cards |
| Primary CTA (public) | — | Follow / read catalog |

Optional reader stats (self or privacy-gated): Following count, Reviews left, Communities joined.

### Tabs

| Tab | Reader public | Reader self | Author public | Author self |
|-----|---------------|-------------|---------------|-------------|
| Overview | ✓ | ✓ | ✓ | ✓ |
| Progress | ✓ (Wanderer) | ✓ + quests | ✓ (both tracks) | ✓ + quests |
| Activity | ✓ | ✓ | ✓ | ✓ |
| Communities | ✓ joined hearths | ✓ | Optional (story rooms) | ✓ |
| Stories | — | — | ✓ shelf | ✓ |
| Library | — | ✓ | — | ✓ (reading side) |

**No Stories tab on pure reader profiles.** No empty “No published stories” placeholders.

### Overview modules

| Module | Reader | Author |
|--------|--------|--------|
| About + bio | ✓ | ✓ |
| Genre chips | Favorite genres (from reading) | Written genres |
| Currently reading | Optional public card (opt-in) | Currently writing |
| Featured badges | Reader-track badges only | Both tracks; author badges prioritized |
| Story shelf | — | ✓ grid |
| Recent activity | Reviews, community posts, finishes | Publishes, community, milestones |
| Community hearths | ✓ joined rooms strip | Story/community promotion |

### Progress tab

- **Reader:** single Wanderer seal + reader badge wall + Commons trust aside + daily quests (self).
- **Author:** Wanderer \| Emberwright sub-tabs + full badge wall + quests.
- **Never sell** trust, XP, or badge tiers — cosmetics only.

### Privacy defaults

| Data | Reader public default |
|------|------------------------|
| Library / shelves | Private (self tab only) |
| Currently reading | Off until user enables |
| Activity feed | On (reviews, community — no spoilers) |
| Streak | On |

### Monetization (same Wardrobe, different catalog emphasis)

- **Reader shop:** reading-nook banners, compass frames, library themes, shelf display modules.
- **Author shop:** studio banners, laurel frames, story spotlight modules, expanded shelf layouts.
- Premium benefits apply to both; catalog filtered by profile mode in Shop tab.

### CSS / PHP hooks (implementation)

- Root class: `.hw-profile-shell--v3` + `.hw-profile--reader` | `.hw-profile--author` | `.hw-profile--hybrid`
- Meta: `hw_profile_display_mode` (`reader`|`author`) — AJAX `hw_profile_set_display_mode`
- Helpers: `hw_profile_reader_stats()`, `hw_profile_continue_cards()`, `hw_profile_favorite_genres()`, `hw_profile_default_banner_url()`
- Self switcher: `.hw-profile__mode-switch` (Reader | Author)
- Hide Stories tab / story shelf when `--reader`; Library tab is self-only

**Shipped:** Profile v3 dual display (see `HearthWriteProfile.php`).

---

## Shared layout (both modes)

- Full-bleed cinematic hero → fade into `#0a0705`
- Stage max-width ~960px
- Wardrobe slide-over for cosmetics (self)
- Commons trust always labeled separately from XP

## Art rules

See `.cursor/rules/Hearthwrite-Recraft-Visuals.mdc` — watercolor for banner/atmosphere only; UI stays modern product chrome.

## Prior reference

`mockup-emberwright-profile-b.webp` — early dual-track concept; superseded by v3 split reader/author mockups.
