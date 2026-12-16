# Progression badge mockups (draft v2 — circular)

Local SVG drafts for the badge wall + metal ladder. **Shape: circular seals** (hex retired). Recraft credits may be 0 — these are direction + interim assets.

Open `preview.html`. The design-kit HTML mirror is no longer in the theme tree (`assets/design-kit-v2/mockups/README.md`).

## Product contract

| Ladder | Tier | Metal |
|--------|------|-------|
| 1 | Bronze | warm copper |
| 2 | Silver | cool pewter |
| 3 | Gold | Hearthwrite brass |
| 4 | Ember | flame orange glow |

- Shape: **circular medallion** — metal rim + charcoal core (matches Rising Flame seals)
- Motif: flat glyph centered; rim carries rank
- Locked: muted charcoal rim + lock overlay
- Tracks: Wanderer vs Emberwright — same seal language, different motif set
- Not hex / not parchment wax seals / not high-fantasy runes

## Progressive effects (live CSS)

As metal rises, seals gain more presence. Wired in `CSS/HearthWriteProgression.css` + seal markup in `HearthWriteProgressionRender.php`.

| Metal | Idle | Hover |
|-------|------|-------|
| Bronze | Warm copper rim | Soft lift + shine sweep |
| Silver | Cool pewter rim + faint halo | Brighter specular + faster shine |
| Gold | Soft breathing gold aura | Tilt + stronger glow |
| Ember | Pulsing ember ring + flame tongues | Flare bloom + clipped shine (lightning deferred) |
| Locked | Flat charcoal | No motion |

Shine is clipped to the circular medal face (`overflow: hidden` on `.hw-prog-medal__seal`). Aura / blaze live outside the clip so glow can breathe around the seal.

Motifs: cream stroke SVGs in `assets/progression/icons/motif-*.svg` (no emoji). Live render via `hw_progression_render_icon()`.

## Files

| File | Purpose |
|------|---------|
| `sheet-metals.svg` | Bronze → Silver → Gold → Ember + Locked |
| `sheet-wanderer-motifs.svg` | Reader family glyphs |
| `sheet-emberwright-motifs.svg` | Author family glyphs |
| `sheet-badge-wall.svg` | Mixed wall sample |
| `preview.html` | Local review board |

These drafts stay in `assets/progression/mockups/` only. Do not mirror them back into `assets/design-kit-v2/mockups/`.

## Catalog → motif map

### Wanderer (reader)

| Family | Title | Motif |
|--------|-------|-------|
| `reader_chapters` | Chapter Path | open book |
| `reader_completions` | Story Closer | bookmark |
| `reader_streak` | Ember Streak | flame |
| `reader_explorer` | Genre Wanderer | compass |
| `reader_reviewer` | Thoughtful Critic | star |
| `reader_community` | Commons Voice | users |
| `reader_prompts` | Prompt Quill | quill |
| `reader_prompt_votes` | Prompt Applause | heart |
| `reader_prompt_streak` | Prompt Ember | twin flame |
| `reader_prompt_place` | Prompt Laurels | laurel star |

### Emberwright (author)

| Family | Title | Motif |
|--------|-------|-------|
| `author_chapters` | Serial Cadence | quill |
| `author_readers` | Gathered Flames | crowd |
| `author_followers` | Loyal Circle | heart |
| `author_cadence` | Publish Rhythm | calendar |
| `author_community` | Hearth Keeper | campfire |
| `author_stories` | Worldsmith | closed book |

## Recraft brief (when credits return)

```
Hearthwrite progression medal, circular seal badge, dark charcoal core,
polished metal rim, soft studio lighting, transparent background, no text,
no purple, no hexagon. Variant set: bronze copper, silver pewter, gold brass #D4A35A,
ember flame orange #F97316 with subtle glow, and locked muted charcoal.
Cozy literary product UI — round medallion like a crest seal, not medieval wax,
not parchment, not fantasy rune hex.
```

## Wire later

- CSS: replace `.hw-prog-medal__hex` clip-path with circular medal / `<img>` seals
- PHP: map `$family` + `$metal` → asset URLs
- Keep icon SVG fallback until PNGs land
