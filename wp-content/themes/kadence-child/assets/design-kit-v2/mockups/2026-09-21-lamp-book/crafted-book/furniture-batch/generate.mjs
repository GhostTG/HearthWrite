/**
 * Furniture batch — same book, five lamp + desk languages.
 * No articulated architect arm. Desks are even (no sheared parallelogram).
 * Run: node generate.mjs
 */
import { mkdirSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { W, H, bookDefs, bookPaint } from "../book-geom.mjs";

const dir = dirname(fileURLToPath(import.meta.url));
mkdirSync(dir, { recursive: true });

const book = `<g class="volume" transform="translate(0,-6)">${bookPaint()}</g>`;

const scenes = [
  {
    id: "01-banker-box",
    title: "Banker on a box desk",
    kicker: "Side light · frontal plank",
    lede: "The desk is a straight box: parallel edges, even lip. The lamp is a banker’s column with a cowl that opens toward the pages — no elbow, no hanging arm.",
    svg: `
      <g class="desk">
        <rect x="24" y="200" width="292" height="20" fill="url(#wood-top)"/>
        <rect x="24" y="196" width="292" height="5" fill="#f6e2c4"/>
        <rect x="24" y="220" width="292" height="18" fill="url(#wood-lip)"/>
        <path d="M24 220 H316" fill="none" stroke="#f6e2c4" stroke-width="1.35"/>
        <rect x="40" y="238" width="16" height="6" fill="#211b16"/>
        <rect x="284" y="238" width="16" height="6" fill="#211b16"/>
      </g>
      <ellipse cx="148" cy="168" rx="78" ry="36" fill="url(#glow)" opacity="0.62"/>
      ${book}
      <g class="lamp">
        <path d="M198 118 L132 148 L42 196 L168 210 L210 156 L214 128 Z" fill="url(#glow)" opacity="0.45"/>
        <ellipse cx="272" cy="214" rx="18" ry="5" fill="rgba(33,27,22,0.28)"/>
        <ellipse cx="272" cy="210" rx="16" ry="4.5" fill="#8f4027"/>
        <ellipse cx="272" cy="207" rx="10" ry="2.8" fill="#c45a22"/>
        <rect x="266" y="128" width="12" height="80" fill="#211b16"/>
        <rect x="266" y="128" width="3.5" height="80" fill="#f6e2c4"/>
        <rect x="264" y="124" width="16" height="6" fill="#c45a22"/>
        <path d="M274 76 C 274 76 214 70 186 96 C 164 116 164 148 190 164 C 214 178 262 168 274 148 Z" fill="#211b16"/>
        <path d="M268 84 C 220 80 196 96 190 120 C 184 144 198 160 226 164 C 250 166 266 150 268 132 Z" fill="#8f4027"/>
        <ellipse cx="192" cy="128" rx="9" ry="34" transform="rotate(-18 192 128)" fill="#f6e2c4"/>
        <ellipse cx="190" cy="128" rx="4" ry="16" transform="rotate(-18 190 128)" fill="#c45a22"/>
      </g>`,
  },
  {
    id: "02-drum-oval",
    title: "Drum shade on an oval top",
    kicker: "Table lamp · symmetric board",
    lede: "The desk is an oval, so it cannot shear. The drum is canted toward the volume: the mouth of the shade points at the pages.",
    svg: `
      <g class="desk">
        <ellipse cx="170" cy="236" rx="152" ry="16" fill="url(#wood-lip)"/>
        <ellipse cx="170" cy="222" rx="152" ry="20" fill="url(#wood-top)"/>
        <ellipse cx="170" cy="218" rx="144" ry="16" fill="none" stroke="#f6e2c4" stroke-width="1.6"/>
      </g>
      <ellipse cx="150" cy="176" rx="70" ry="32" fill="url(#glow)" opacity="0.55"/>
      ${book}
      <g class="lamp">
        <path d="M236 128 L168 156 L48 200 L176 212 L252 154 Z" fill="url(#glow)" opacity="0.4"/>
        <ellipse cx="268" cy="214" rx="16" ry="4.5" fill="rgba(33,27,22,0.26)"/>
        <path d="M256 206 C256 196 260 190 268 190 C276 190 280 196 280 206 L278 214 L258 214 Z" fill="#8f4027"/>
        <path d="M260 190 C262 176 266 168 268 168 C270 168 274 176 276 190 Z" fill="#211b16"/>
        <rect x="265" y="132" width="6" height="38" fill="#211b16"/>
        <rect x="265" y="132" width="2" height="38" fill="#f6e2c4"/>
        <path d="M258 128 L278 118 L292 132 L196 186 L168 174 Z" fill="#211b16"/>
        <path d="M262 130 L276 122 L286 132 L202 178 L182 170 Z" fill="#2a1810"/>
        <ellipse cx="184" cy="176" rx="22" ry="14" transform="rotate(-28 184 176)" fill="#c45a22"/>
        <ellipse cx="184" cy="174" rx="10" ry="6" transform="rotate(-28 184 174)" fill="#f6e2c4"/>
      </g>`,
  },
  {
    id: "03-bridge-trap",
    title: "Picture light on a centered board",
    kicker: "Straight bar · even recession",
    lede: "The desk recedes as a centered trapezoid: both long edges stay level. A picture-bar hangs over the gutter; the trough opens downward onto the pages.",
    svg: `
      <g class="desk">
        <path d="M64 194 H276 L308 230 H32 Z" fill="url(#wood-top)"/>
        <path d="M64 194 H276 L270 188 H70 Z" fill="#f6e2c4"/>
        <path d="M32 230 H308 V246 H32 Z" fill="url(#wood-lip)"/>
        <path d="M32 230 H308" fill="none" stroke="#f6e2c4" stroke-width="1.35"/>
        <rect x="48" y="246" width="14" height="6" fill="#211b16"/>
        <rect x="278" y="246" width="14" height="6" fill="#211b16"/>
      </g>
      <path d="M78 132 L162 132 L186 210 L54 210 Z" fill="url(#glow)" opacity="0.42"/>
      ${book}
      <g class="lamp">
        <ellipse cx="286" cy="224" rx="14" ry="4.2" fill="rgba(33,27,22,0.28)"/>
        <ellipse cx="286" cy="220" rx="12" ry="3.6" fill="#8f4027"/>
        <rect x="281" y="88" width="10" height="132" fill="#211b16"/>
        <rect x="281" y="88" width="3" height="132" fill="#f6e2c4"/>
        <rect x="72" y="82" width="220" height="10" rx="5" fill="#211b16"/>
        <rect x="72" y="84" width="220" height="4" rx="2" fill="rgba(246,226,196,0.28)"/>
        <path d="M86 92 L154 92 L168 148 L72 148 Z" fill="#211b16"/>
        <path d="M94 96 L146 96 L156 142 L84 142 Z" fill="#2a1810"/>
        <ellipse cx="120" cy="148" rx="48" ry="9" fill="#c45a22"/>
        <ellipse cx="120" cy="146" rx="28" ry="5" fill="#f6e2c4"/>
      </g>`,
  },
  {
    id: "04-chimney-tray",
    title: "Chimney lamp on a tray",
    kicker: "Chamber light · rounded board",
    lede: "A rounded tray sits under both objects. The chimney has a reflector at its back; the glass and flame face the book.",
    svg: `
      <g class="desk">
        <rect x="22" y="222" width="296" height="16" rx="8" fill="url(#wood-lip)"/>
        <rect x="22" y="200" width="296" height="24" rx="10" fill="url(#wood-top)"/>
        <rect x="28" y="204" width="284" height="6" rx="3" fill="#f6e2c4"/>
      </g>
      <ellipse cx="160" cy="172" rx="72" ry="38" fill="url(#glow)" opacity="0.55"/>
      ${book}
      <g class="lamp">
        <path d="M252 140 L176 158 L50 198 L170 214 L258 168 Z" fill="url(#glow)" opacity="0.4"/>
        <ellipse cx="268" cy="216" rx="20" ry="6" fill="rgba(33,27,22,0.26)"/>
        <ellipse cx="268" cy="208" rx="22" ry="10" fill="#8f4027"/>
        <ellipse cx="268" cy="204" rx="14" ry="6" fill="#c45a22"/>
        <path d="M276 108 Q 302 156 276 204 L 268 204 L 268 108 Z" fill="#211b16"/>
        <path d="M274 112 Q 294 156 274 198 L 270 198 L 270 112 Z" fill="#3a2a20"/>
        <rect x="248" y="112" width="22" height="90" rx="9" fill="#f6e2c4"/>
        <rect x="252" y="118" width="14" height="78" rx="6" fill="rgba(196,90,34,0.38)"/>
        <ellipse cx="254" cy="156" rx="7" ry="36" fill="#fcfaf7" opacity="0.55"/>
        <ellipse cx="268" cy="112" rx="10" ry="4" fill="#c45a22"/>
        <ellipse cx="262" cy="104" rx="6" ry="8" fill="#f6e2c4"/>
        <ellipse cx="260" cy="98" rx="3.5" ry="6" fill="#c45a22"/>
      </g>`,
  },
  {
    id: "05-dome-lip",
    title: "Dome on a desk lip",
    kicker: "Mushroom shade · edge only",
    lede: "Only the front edge of the desk is drawn. The dome is canted toward the volume so its mouth points at the pages.",
    svg: `
      <g class="desk">
        <path d="M16 216 H324 V246 H16 Z" fill="url(#wood-lip)"/>
        <path d="M16 216 H324 V226 H16 Z" fill="url(#wood-top)"/>
        <path d="M16 216 H324" fill="none" stroke="#f6e2c4" stroke-width="2"/>
      </g>
      <ellipse cx="160" cy="178" rx="70" ry="30" fill="url(#glow)" opacity="0.55"/>
      ${book}
      <g class="lamp">
        <path d="M230 150 L150 168 L40 204 L168 218 L248 168 Z" fill="url(#glow)" opacity="0.42"/>
        <ellipse cx="270" cy="214" rx="15" ry="4.2" fill="rgba(33,27,22,0.3)"/>
        <rect x="264" y="176" width="12" height="38" fill="#211b16"/>
        <rect x="264" y="176" width="3.5" height="38" fill="#f6e2c4"/>
        <g transform="rotate(-34 270 168)">
          <ellipse cx="270" cy="132" rx="36" ry="14" fill="#211b16"/>
          <path d="M234 132 C234 108 250 96 270 96 C290 96 306 108 306 132 Z" fill="#2a1810"/>
          <ellipse cx="270" cy="132" rx="28" ry="8" fill="#8f4027"/>
          <ellipse cx="270" cy="130" rx="14" ry="4" fill="#f6e2c4"/>
        </g>
      </g>`,
  },
];

function sceneSvg(inner) {
  return `<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${W} ${H}">
  <defs>${bookDefs()}</defs>
  ${inner}
</svg>
`;
}

function pageHtml(scene, index) {
  const nav = scenes
    .map(
      (s, i) =>
        `<a${s.id === scene.id ? ' class="is-here"' : ""} href="${s.id}.html">${String(i + 1).padStart(2, "0")} ${s.title.split(" ")[0]}</a>`
    )
    .join("\n      ");
  return `<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>${scene.title}</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@500;600;700&family=Lora:ital@0;1&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="../../../2026-09-21-continue-insets/shell.css" />
  <link rel="stylesheet" href="../../inset.css" />
  <link rel="stylesheet" href="../../book-redesigns/study.css" />
</head>
<body>
  <div class="wrap">
    <p class="note"><strong>Furniture study ${index + 1} of ${scenes.length}.</strong> Same book. New lamp language and an even desk — not the jointed arm, not the sheared slab.</p>
    <nav class="nav">
      <a href="index.html">Index</a>
      ${nav}
    </nav>
    <p class="kicker">${scene.kicker}</p>
    <h1>${scene.title}</h1>
    <p class="lede">${scene.lede}</p>
    <section class="desk" aria-label="Evening desk facsimile">
      <article class="book">
        <div class="cover cover--dye" role="img" aria-label="Story cover"></div>
        <div class="copy">
          <div class="inset" aria-hidden="true">
            <img src="${scene.id}.svg" alt="" width="340" height="260" />
          </div>
          <p class="kicker">Open on the table</p>
          <h2>The Last Lantern</h2>
          <p class="deck">She kept the wick trimmed short so the room would not admit the whole night. Chapter 5 waits at the fold.</p>
          <a class="cta" href="#">Continue Ch. 5</a>
        </div>
      </article>
      <div class="side">
        <div class="side-card"><p>Reading streak</p><strong>Quiet neighbor</strong></div>
        <div class="side-card"><p>Weekly prompt</p><strong>Door lives here</strong></div>
      </div>
      <div class="also">Also on the table — not this study</div>
    </section>
    <section class="study">
      <p class="study-label">Isolated tableau</p>
      <div class="art-frame">
        <div class="inset">
          <img src="${scene.id}.svg" alt="${scene.title}" width="340" height="260" />
        </div>
      </div>
    </section>
  </div>
</body>
</html>
`;
}

const index = `<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Lamp and desk languages</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@500;600;700&family=Lora:ital@0;1&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="../../../2026-09-21-continue-insets/shell.css" />
  <style>
    h1 { margin: 0; font-family: var(--display); font-size: clamp(1.7rem, 3vw, 2.35rem); letter-spacing: -0.03em; }
    .lede { margin: 0.4rem 0 1.15rem; max-width: 62ch; color: var(--soft); font-family: var(--body); line-height: 1.55; }
    .cards { display: grid; gap: 0.7rem; }
    .cards a {
      display: block; padding: 1rem 1.15rem; border-radius: 14px;
      background: var(--ivory); border: 1px solid var(--border);
    }
    .cards .tag { display: block; font-size: 0.68rem; letter-spacing: 0.14em; text-transform: uppercase; font-weight: 700; color: var(--accent-strong); margin-bottom: 0.2rem; }
    .cards strong { display: block; font-family: var(--display); font-size: 1.15rem; margin-bottom: 0.25rem; }
    .cards span { color: var(--soft); font-size: 0.92rem; line-height: 1.45; }
  </style>
</head>
<body>
  <div class="wrap">
    <p class="note"><strong>Not live.</strong> Same crafted book. Five desks that stay level. Five lamps that are not an architect arm.</p>
    <nav class="nav">
      <a href="../../index.html">Lamp + book</a>
      <a href="../index.html">Crafted book</a>
      <a class="is-here" href="./index.html">Furniture batch</a>
    </nav>
    <h1>Lamp and desk languages</h1>
    <p class="lede">The jointed arm and the sheared desk are set aside. Every lamp mouth points at the book.</p>
    <div class="cards">
      ${scenes
        .map(
          (s) => `<a href="${s.id}.html">
        <span class="tag">${s.kicker}</span>
        <strong>${s.title}</strong>
        <span>${s.lede}</span>
      </a>`
        )
        .join("\n      ")}
    </div>
  </div>
</body>
</html>
`;

for (const [i, scene] of scenes.entries()) {
  writeFileSync(join(dir, `${scene.id}.svg`), sceneSvg(scene.svg), "utf8");
  writeFileSync(join(dir, `${scene.id}.html`), pageHtml(scene, i), "utf8");
}
writeFileSync(join(dir, "index.html"), index, "utf8");
console.log("wrote 5 furniture studies");
