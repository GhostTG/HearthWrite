# Weekly Prompt SVG mockups

Hub art directions for [`/writing-arena/`](http://localhost/WordPressWebsite/writing-arena/). Complements live ivory editorial; does **not** change the shipped PHP hub until a direction is chosen.

**Architecture:** [`docs/weekly-prompt.md`](../../../../../../docs/weekly-prompt.md)

## Geometric SVG mockups v2 (draft)

Interactive HTML. Inline SVG only — no Recraft, no watercolor wash, empty pads stay vessels.

| Concept | Path | Intent |
|---------|------|--------|
| Index | [weekly-prompt-v2/index.html](./weekly-prompt-v2/index.html) | Hub for the four directions |
| **01 Sigil dial** | [weekly-prompt-v2/01-sigil-dial.html](./weekly-prompt-v2/01-sigil-dial.html) | Constructed ember sigil; 7 day pips; remaining-time arc |
| **02 Hourglass week** | [weekly-prompt-v2/02-hourglass-week.html](./weekly-prompt-v2/02-hourglass-week.html) | Time-vessel; remaining days as geometric sand |
| **03 Constellation** | [weekly-prompt-v2/03-constellation.html](./weekly-prompt-v2/03-constellation.html) | Prompt clauses as a star chart |
| **04 Ember compass** | [weekly-prompt-v2/04-ember-compass.html](./weekly-prompt-v2/04-ember-compass.html) | Quill needle; Write / Vote / Read / Rest cardinals |

Open via Apache: `/WordPressWebsite/wp-content/themes/kadence-child/assets/design-kit-v2/mockups/weekly-prompt-v2/`

## Geometric SVG mockups v3 (object still-lifes)

Richer constructed objects for the same hub (materials + dimensional edges + key light). Still comps only.

| Concept | Path | Intent |
|---------|------|--------|
| Gallery | [weekly-prompt-v3/index.html](./weekly-prompt-v3/index.html) | Isolated artboards + links into hub shells |
| **Hourglass** | [weekly-prompt-v3/01-hourglass.html](./weekly-prompt-v3/01-hourglass.html) | Walnut/brass instrument; remaining week as sand (mid-week + last-day variants on the gallery) |
| **Inkwell** | [weekly-prompt-v3/02-inkwell.html](./weekly-prompt-v3/02-inkwell.html) | Ceramic well + quill — the writing act |
| **Sealed letter** | [weekly-prompt-v3/03-letter.html](./weekly-prompt-v3/03-letter.html) | Envelope stack + ember wax — matches unsent-note prompts |
| **Week ring** | [weekly-prompt-v3/04-week-ring.html](./weekly-prompt-v3/04-week-ring.html) | Seven-tick brass ring; remaining days as lit pips |

Open via Apache: `/WordPressWebsite/wp-content/themes/kadence-child/assets/design-kit-v2/mockups/weekly-prompt-v3/`

## Carry into implementation (if chosen)

- Paint owner stays PHP hub (`HearthWriteArenaRender.php` + `HearthWriteArena.css`), not a React island
- Keep `--hw-fe-*` ivory; charcoal only if the user picks a Cinder pack
- Occupancy: filled responses get a small glyph; empty pads stay dashed vessels
