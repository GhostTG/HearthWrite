/**
 * Overhead lamps: base on the desk, arm over the book, shade above the
 * pages aimed down-left — not beside the book, not sitting on it.
 * Run: node generate.mjs
 */
import { mkdirSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { W, H, bookDefs, bookPaint } from "../book-geom.mjs";
import {
  INK,
  OX,
  EMB,
  CREAM,
  tube,
  foot,
  evenDesk,
  joint,
  aimEnd,
  bookBeam,
} from "../svg-lamps/prims.mjs";

const dir = dirname(fileURLToPath(import.meta.url));
mkdirSync(dir, { recursive: true });

const book = `<g class="volume" transform="translate(2 -10) translate(108 180) scale(1.08) translate(-108 -180)">${bookPaint()}</g>`;

/** Book page center (after the volume translate). */
const TARGET = [112, 168];
const FOOT_X = 272;

function rig({
  elbow = [272, 22],
  hinge = [186, 74],
  shadeLen = 40,
  r0 = 11,
  r1 = 34,
  postR = 7.6,
  armR = 6.4,
} = {}) {
  // Shade axis points at the open pages so the mouth faces the book.
  const [mx, my] = aimEnd(hinge[0], hinge[1], TARGET[0], TARGET[1], shadeLen);
  const parts = [
    foot(FOOT_X, 216),
    tube(FOOT_X, 210, elbow[0], elbow[1], postR, postR, { fill: INK, cap0: OX, cap1: INK }),
    joint(elbow[0], elbow[1], 10.5),
    tube(elbow[0], elbow[1], hinge[0], hinge[1], armR, armR, { fill: INK, cap0: INK, cap1: INK }),
    joint(hinge[0], hinge[1], 9.5),
    tube(hinge[0], hinge[1], mx, my, r0, r1, { fill: INK, cap0: OX, cap1: EMB, light: CREAM }),
  ];
  return {
    beam: bookBeam(mx, my, { left: 30, right: 196, midY: 164, farY: 218 }),
    lamp: parts.join(""),
    crop: "60 8 250 230",
  };
}

const scenes = [
  {
    id: "01-architect",
    title: "Architect arm",
    kicker: "Two joints · cone on the book",
    lede: "Tall post, short second arm. The shade hangs over the volume and points down onto the open pages.",
    piece: rig({ r0: 11, r1: 34, shadeLen: 40 }),
  },
  {
    id: "02-bell",
    title: "Bell from above",
    kicker: "Two joints · wide mouth on the book",
    lede: "Same skeleton. A wider bell, still aimed at the leaves so the pool sits on the paper.",
    piece: rig({ r0: 18, r1: 38, shadeLen: 38 }),
  },
  {
    id: "03-snout",
    title: "Cylinder snout",
    kicker: "Two joints · tube shade on the book",
    lede: "Same reach. The cylinder mouth faces the gutter so the beam lands on both leaves.",
    piece: rig({ r0: 20, r1: 23, shadeLen: 40 }),
  },
  {
    id: "04-steep",
    title: "Closer over the gutter",
    kicker: "Two joints · head over the fold",
    lede: "Second arm a little shorter; hinge sits nearer the gutter so the cone falls straight onto the book.",
    piece: rig({
      elbow: [272, 22],
      hinge: [196, 68],
      shadeLen: 38,
      r0: 11,
      r1: 34,
    }),
  },
];

function sceneSvg(piece) {
  return `<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${W} ${H}">
  <defs>${bookDefs()}</defs>
  ${evenDesk()}
  ${book}
  ${piece.beam}
  ${piece.lamp}
</svg>
`;
}

function lampOnlySvg(piece) {
  const [x, y, w, h] = piece.crop.split(" ").map(Number);
  return `<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="${piece.crop}">
  <defs>${bookDefs()}</defs>
  <rect x="${x}" y="${y}" width="${w}" height="${h}" fill="#efe8dc"/>
  ${piece.lamp}
</svg>
`;
}

function pageHtml(scene, index) {
  const nav = scenes
    .map(
      (s, i) =>
        `<a${s.id === scene.id ? ' class="is-here"' : ""} href="${s.id}.html">${String(i + 1).padStart(2, "0")}</a>`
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
  <style>
    .pair { display: grid; gap: 0.75rem; margin-top: 1.2rem; }
    @media (min-width: 800px) { .pair { grid-template-columns: 1fr 1fr; } }
    .pair .art-frame { min-height: 16rem; }
  </style>
</head>
<body>
  <div class="wrap">
    <p class="note"><strong>Overhead study ${index + 1} of ${scenes.length}.</strong> The shade hangs above the book and points down at it from the right — not from beside it.</p>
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
          <p class="deck">She kept the wick trimmed short so the room would not admit the whole night.</p>
          <a class="cta" href="#">Continue Ch. 5</a>
        </div>
      </article>
      <div class="side">
        <div class="side-card"><p>Reading streak</p><strong>Quiet neighbor</strong></div>
        <div class="side-card"><p>Weekly prompt</p><strong>Door lives here</strong></div>
      </div>
      <div class="also">Also on the table — not this study</div>
    </section>
    <div class="pair">
      <section class="study">
        <p class="study-label">Lamp</p>
        <div class="art-frame">
          <div class="inset"><img src="${scene.id}-lamp.svg" alt="" /></div>
        </div>
      </section>
      <section class="study">
        <p class="study-label">Tableau</p>
        <div class="art-frame">
          <div class="inset"><img src="${scene.id}.svg" alt="" /></div>
        </div>
      </section>
    </div>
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
  <title>Overhead lamps</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@500;600;700&family=Lora:ital@0;1&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="../../../2026-09-21-continue-insets/shell.css" />
  <style>
    h1 { margin: 0; font-family: var(--display); font-size: clamp(1.7rem, 3vw, 2.35rem); letter-spacing: -0.03em; }
    .lede { margin: 0.4rem 0 1.15rem; max-width: 62ch; color: var(--soft); font-family: var(--body); line-height: 1.55; }
    .gallery { display: grid; grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr)); gap: 0.65rem; margin: 0 0 1.4rem; }
    .gallery a { display: grid; place-items: center; background: var(--surface); border: 1px solid var(--border); border-radius: 12px; padding: 0.6rem; min-height: 9rem; }
    .gallery img { width: 100%; height: auto; }
    .cards { display: grid; gap: 0.7rem; }
    .cards a { display: block; padding: 1rem 1.15rem; border-radius: 14px; background: var(--ivory); border: 1px solid var(--border); }
    .cards .tag { display: block; font-size: 0.68rem; letter-spacing: 0.14em; text-transform: uppercase; font-weight: 700; color: var(--accent-strong); margin-bottom: 0.2rem; }
    .cards strong { display: block; font-family: var(--display); font-size: 1.15rem; margin-bottom: 0.25rem; }
    .cards span { color: var(--soft); font-size: 0.92rem; line-height: 1.45; }
  </style>
</head>
<body>
  <div class="wrap">
    <p class="note"><strong>Not live.</strong> Side-facing lamps are retired. These hang over the book and point down at it.</p>
    <nav class="nav">
      <a href="../../index.html">Lamp + book</a>
      <a href="../index.html">Crafted book</a>
      <a class="is-here" href="./index.html">Overhead lamps</a>
    </nav>
    <h1>Overhead lamps</h1>
    <p class="lede">Two joints. Tall first bone, short second arm. The shade hangs over the volume and points at the open pages so the light pool lands on the book.</p>
    <div class="gallery">
      ${scenes.map((s) => `<a href="${s.id}.html"><img src="${s.id}-lamp.svg" alt="${s.title}"></a>`).join("\n      ")}
    </div>
    <div class="cards">
      ${scenes.map((s) => `<a href="${s.id}.html"><span class="tag">${s.kicker}</span><strong>${s.title}</strong><span>${s.lede}</span></a>`).join("\n      ")}
    </div>
  </div>
</body>
</html>
`;

for (const [i, scene] of scenes.entries()) {
  writeFileSync(join(dir, `${scene.id}.svg`), sceneSvg(scene.piece), "utf8");
  writeFileSync(join(dir, `${scene.id}-lamp.svg`), lampOnlySvg(scene.piece), "utf8");
  writeFileSync(join(dir, `${scene.id}.html`), pageHtml(scene, i), "utf8");
}
writeFileSync(join(dir, "index.html"), index, "utf8");
console.log("wrote 4 overhead lamps");
