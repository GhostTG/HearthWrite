/**
 * Five still-life SVG lamps. Cylinders/cones only — no jointed blobs.
 * Each opening faces the book (left / down onto the pages).
 * Run: node generate.mjs
 */
import { mkdirSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { W, H, bookDefs, bookPaint } from "../book-geom.mjs";
import { INK, OX, EMB, CREAM, IVORY, tube, foot, evenDesk, beam } from "./prims.mjs";

const dir = dirname(fileURLToPath(import.meta.url));
mkdirSync(dir, { recursive: true });

const book = `<g class="volume" transform="translate(4,-10)">${bookPaint()}</g>`;

const scenes = [
  {
    id: "01-banker",
    title: "Banker’s cowl",
    kicker: "Horizontal cylinder · open to the book",
    lede: "A weighted foot, a brass column, and a glass cowl. The cowl is a cylinder; the left disc is the mouth, aimed at the pages.",
    lamp: banker(),
  },
  {
    id: "02-cone",
    title: "Cone task lamp",
    kicker: "Spotlight · aimed at the pages",
    lede: "A short column and a cone. The large disc is the mouth, pointing down-left onto the open book.",
    lamp: coneLamp(),
  },
  {
    id: "03-dome",
    title: "Squat cowl",
    kicker: "Short cone · mouth on the book",
    lede: "A short column and a squat cowl. The cowl is a stubby cone; the wide disc is the mouth, aimed at the pages.",
    lamp: domeLamp(),
  },
  {
    id: "04-hood",
    title: "Picture hood",
    kicker: "Trough over the gutter",
    lede: "A post and a rail. Under the rail a hood opens downward onto the pages — the mouth is the long ellipse, not a side.",
    lamp: pictureHood(),
  },
  {
    id: "05-dish",
    title: "Studio dish",
    kicker: "Concave reflector · facing the book",
    lede: "A dish lamp. Nested ellipses make a bowl; the bowl faces the book, with the bulb in the hollow.",
    lamp: dishLamp(),
  },
];

function banker() {
  const cx = 252;
  return {
    beam: beam(198, 128),
    lamp: `
    ${foot(cx, 212)}
    ${tube(cx, 208, cx, 140, 5.2, 5.2, { fill: INK, cap0: OX, cap1: INK })}
    ${tube(260, 120, 184, 132, 17, 22, { fill: OX, cap0: INK, cap1: EMB, light: CREAM })}`,
    crop: "168 88 120 150",
  };
}

function coneLamp() {
  const cx = 256;
  return {
    beam: beam(192, 152),
    lamp: `
    ${foot(cx, 212)}
    ${tube(cx, 208, cx, 128, 5, 5, { fill: INK, cap0: OX, cap1: INK })}
    ${tube(258, 118, 184, 154, 7, 27, { fill: INK, cap0: OX, cap1: EMB, light: CREAM })}`,
    crop: "168 88 120 150",
  };
}

function domeLamp() {
  const cx = 254;
  return {
    beam: beam(206, 156),
    lamp: `
    ${foot(cx, 212)}
    ${tube(cx, 208, cx, 142, 5.2, 5.2, { fill: INK, cap0: OX, cap1: INK })}
    ${tube(250, 128, 198, 160, 16, 26, { fill: INK, cap0: OX, cap1: EMB, light: CREAM })}`,
    crop: "168 88 120 150",
  };
}

function pictureHood() {
  const post = 286;
  return {
    beam: beam(118, 136, 118, 176),
    lamp: `
    ${foot(post, 214)}
    ${tube(post, 210, post, 96, 4.6, 4.6, { fill: INK, cap0: OX, cap1: INK })}
    ${tube(78, 94, 278, 94, 4.2, 4.2, { fill: INK, cap0: INK, cap1: INK })}
    <ellipse cx="118" cy="98" rx="44" ry="11" fill="${INK}"/>
    <path d="M74 98 Q74 84 118 84 Q162 84 162 98 L162 128 Q118 140 74 128 Z" fill="${INK}"/>
    <path d="M82 100 Q82 90 118 90 Q154 90 154 100 L154 124 Q118 134 82 124 Z" fill="${OX}"/>
    <ellipse cx="118" cy="128" rx="44" ry="10" fill="${EMB}"/>
    <ellipse cx="118" cy="126" rx="26" ry="5.5" fill="${CREAM}"/>`,
    crop: "70 78 230 155",
  };
}

function dishLamp() {
  const cx = 258;
  return {
    beam: beam(200, 142),
    lamp: `
    ${foot(cx, 212)}
    ${tube(cx, 208, 246, 148, 5, 4.4, { fill: INK, cap0: OX, cap1: EMB })}
    <ellipse cx="228" cy="132" rx="38" ry="30" transform="rotate(-24 228 132)" fill="${INK}"/>
    <ellipse cx="220" cy="134" rx="28" ry="22" transform="rotate(-24 220 134)" fill="${OX}"/>
    <ellipse cx="214" cy="136" rx="16" ry="13" transform="rotate(-24 214 136)" fill="${EMB}"/>
    <ellipse cx="210" cy="137" rx="7" ry="5.5" transform="rotate(-24 210 137)" fill="${CREAM}"/>`,
    crop: "168 88 120 150",
  };
}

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
    <p class="note"><strong>Lamp study ${index + 1} of ${scenes.length}.</strong> Built from cylinders, cones, and rims. The mouth faces the book.</p>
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
          <div class="inset"><img src="${scene.id}-lamp.svg" alt="" width="480" height="360" /></div>
        </div>
      </section>
      <section class="study">
        <p class="study-label">Tableau</p>
        <div class="art-frame">
          <div class="inset"><img src="${scene.id}.svg" alt="" width="340" height="260" /></div>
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
  <title>SVG lamps</title>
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
    <p class="note"><strong>Not live.</strong> New lamp drawings. Previous jointed and blob shades are retired.</p>
    <nav class="nav">
      <a href="../../index.html">Lamp + book</a>
      <a href="../index.html">Crafted book</a>
      <a class="is-here" href="./index.html">SVG lamps</a>
    </nav>
    <h1>SVG lamps</h1>
    <p class="lede">Five lamps from tubes, cones, and rims. Every mouth faces the book. Same still-life volume on an even plank.</p>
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
  writeFileSync(join(dir, `${scene.id}.svg`), sceneSvg(scene.lamp), "utf8");
  writeFileSync(join(dir, `${scene.id}-lamp.svg`), lampOnlySvg(scene.lamp), "utf8");
  writeFileSync(join(dir, `${scene.id}.html`), pageHtml(scene, i), "utf8");
}
writeFileSync(join(dir, "index.html"), index, "utf8");
console.log("wrote 5 svg lamps");
