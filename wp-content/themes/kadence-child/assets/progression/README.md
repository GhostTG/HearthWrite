# Emberwright Roadmap — presentation draft (corrected scope)

**Scope:** how the **tier roadmap** presents progress — not a redesign of badge/medal artwork.

Current product: Studio sidebar tier card opens a dialog that is mostly a plain vertical text list (`hw-ad-tier-roadmap`). Badges stay the existing simple icon language; this pack explores better **path / station / nest** UI.

## Theme constraints

- Ink charcoal `#12100E`, parchment `#FFF6E8`, gold `#D4A35A`, flame `#F97316`
- Literary Studio chrome (matches Overview / Ink+Gold kit)
- Modest flat icons for milestones (book, quill, users) — **no new ornate medal set**
- No purple, neon, or bright white SaaS cards

## Concepts (Recraft)

| File | Idea | Notes |
|------|------|--------|
| `../design-kit-v2/mockups/mockup-roadmap-horizontal-c.webp` | **Horizontal ember path** — five nodes on a rail; XP under current; milestone chips nest under *current* only | Best fit for desktop dialog width |
| `../design-kit-v2/mockups/mockup-roadmap-vertical-a.webp` | **Vertical spine** — stacked steps; milestones branch as small nodes off the path | Strong “you are here”; good for tall modal |
| `../design-kit-v2/mockups/mockup-roadmap-hearth-path-b.webp` | **Hearth Path** — stepping-stone trail metaphor | Mood reference; heavier art than we should ship |
| `../design-kit-v2/mockups/mockup-roadmap-timeline-d.webp` | **3D track** experiment | Too game-map; keep as reject mood only |

## Recommended ship shape (A / Horizontal)

```
Emberwright Roadmap
├── You are Rising Flame · 2840 XP
├── Path: ●──●──◉──○──○   (done / current / locked)
│         labels under each tier
├── Under current: [First Story] [10 Chapters] …  ← existing icon chips
└── How to earn XP (compact)
```

Milestones appear as **path annotations** (chips / ticks between stones), not a separate badge gallery.

## Out of scope (for this pass)

- New sculpted seal / medal assets (`seal-*.webp`, `sheet-milestone-medals.webp` from earlier exploration)
- Profile badge-wall metal redesign
- Changing XP math or tier slugs

## Status

Draft / choose direction before CSS+PHP on `hw-ad-tier-roadmap`.

---

## Badge wall mockups (hex medals)

See **`mockups/`** — SVG drafts for Bronze→Ember metals + Wanderer/Emberwright motifs.

- Open `mockups/preview.html` in a browser
- Spec + Recraft prompts: `mockups/BADGE_MOCKUPS.md`
- Recraft credits were 0 when drafted; regenerate PNGs when topped up
