/**
 * Rebuild populated-SIMULATED*.html from mockup B response data
 * into the 3-column card markup + Your-week tiles.
 */
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const MOCK = "C:\\Users\\Tre\\hw-ui-packs\\weekly-prompt-b\\r2\\wp2b-nohg.html";
const mock = fs.readFileSync(MOCK, "utf8");

const entries = [];
const re =
  /<article class="wp2-row">([\s\S]*?)<\/article>/g;
let m;
while ((m = re.exec(mock))) {
  const block = m[1];
  const rank = (block.match(/wp2-rk[^>]*>\s*(\d+)/) || [])[1] || "";
  const top = /wp2-rk top/.test(block);
  const featured = /wp2-feat/.test(block);
  const title = (block.match(/hw-h3-sr[^<]*<\/span>([^<]+)/) || [])[1]?.trim() || "";
  const by = (block.match(/class="ua">([^<]+)/) || [])[1]?.trim() || "";
  const quote = (block.match(/class="wp2-op"><a[^>]*>[“"]([\s\S]*?)[”"]<\/a>/) || [])[1]?.trim() || "";
  const votes = (block.match(/cap-stat__val">(\d+)<\/span>\s*votes/) || [])[1] || "0";
  const words = (block.match(/cap-stat__val">([\d,]+)<\/span>\s*words/) || [])[1] || "0";
  const voted = /aria-pressed="true"/.test(block);
  entries.push({ rank, top, featured, title, by, quote, votes, words, voted });
}

function capStats(votes, words) {
  const bits = [];
  const v = parseInt(String(votes).replace(/,/g, ""), 10) || 0;
  const w = parseInt(String(words).replace(/,/g, ""), 10) || 0;
  if (v > 0) {
    bits.push(
      `<span class="cap-stat" title="Votes"><img class="hw-pack-icon cap-stat__icon" src="/theme/assets/hw-icons/stat-rating.svg" alt="" width="16" height="16" decoding="async" aria-hidden="true" /><span class="cap-stat__val" data-hw-arena-vote-count>${v}</span></span>`
    );
  }
  if (w > 0) {
    bits.push(
      `<span class="cap-stat" title="Words"><img class="hw-pack-icon cap-stat__icon" src="/theme/assets/hw-icons/stat-chapters.svg" alt="" width="16" height="16" decoding="async" aria-hidden="true" /><span class="cap-stat__val">${words}</span></span>`
    );
  }
  return bits.length ? `<div class="cap-stats" aria-label="Response stats">${bits.join("")}</div>` : "";
}

function card(e) {
  const rk = `wp2-rk${e.top ? " top" : ""}`;
  const feat = e.featured ? `<span class="wp2-feat">Featured</span>` : "";
  const voteBtn = e.voted
    ? `<button type="button" class="btn pri wp2-vote" aria-pressed="true"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><path d="M8 2.5 13 8.5H10v5H6v-5H3z"/></svg>Voted</button>`
    : `<button type="button" class="btn wp2-vote" aria-pressed="false"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><path d="M8 2.5 13 8.5H10v5H6v-5H3z"/></svg>Vote</button>`;
  return `<article class="wp2-row"><span class="${rk}" aria-hidden="true">${e.rank}</span>${feat}<div class="wp2-op-wrap"><p class="wp2-op"><a href="#">“${e.quote}”</a></p></div><div class="wp2-meta"><a class="ut" href="#"><span class="hw-h3-sr">Number ${e.rank}: </span>${e.title}</a><div class="ua">${e.by}</div></div><div class="wp2-foot">${capStats(e.votes, e.words)}<div class="wp2-ra">${voteBtn}<a class="lnk" href="#">Read<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"></path></svg></a></div></div></article>`;
}

const rows = entries.map(card).join("");
const yourWeek = `<section class="wp2-card" aria-label="Your week"><div class="sh"><h2 class="st">Your week</h2><a class="lnk" href="#">Profile<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"></path></svg></a></div><div class="wp2-facts"><div><span class="v"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="var(--h3-accent)" d="M12 2c.8 4 6 6.2 6 11.6A6 6 0 0 1 12 19.6a6 6 0 0 1-6-6c0-2.8 1.6-4.2 2.8-5.8.4 2 1.2 3 2.2 3.5C10.6 8 11 5 12 2z"/></svg>3</span><span class="k">Streak</span></div><div><span class="v">7</span><span class="k">Responses</span></div><div><span class="v">64</span><span class="k">Votes received</span></div></div><div class="wp2-used"><span class="k">Votes used</span><span class="pips"><i class="on"></i><i class="on"></i><i></i><i></i><i></i></span><b>2 / 5</b></div></section>`;

const shellDark = `<!doctype html><html lang="en" class="hw-h3-home" data-hw-palette="dark" data-hw-scheme="dark" data-theme="dark"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Weekly Prompt B — SIMULATED populated</title>
<link rel="stylesheet" href="/theme/CSS/HearthWriteFonts.css">
<link rel="stylesheet" href="/theme/CSS/HearthWriteReaderPalettes.css">
<link rel="stylesheet" href="/theme/CSS/HearthWriteGlobalNav.css">
<link rel="stylesheet" href="/app/assets/weekly-prompt.css">
<style>.wp-admin-bar{display:none!important} body{margin:0}</style>
</head>
<body class="hw-arena-page hw-homepage-react-shell logged-in">`;

// Reuse nav + prompt band + aside (except Your week) from existing preview
const prev = fs.readFileSync(path.join(__dirname, "populated-SIMULATED.html"), "utf8");
const navMatch = prev.match(/<header class="wnav[\s\S]*?<\/header>/);
const promptMatch = prev.match(/<section class="pband pband--tall"[\s\S]*?<\/section>/);
const lbMatch = prev.match(/<section class="wp2-card" aria-label="Leaderboard"[\s\S]*?<\/section>/);
const rulesMatch = prev.match(/<section class="wp2-card" aria-label="What counts[\s\S]*?<\/section>/);
const pastMatch = prev.match(/<section class="wp2-card" aria-label="Past prompts"[\s\S]*?<\/section>/);
const footMatch = prev.match(/<footer class="foot"[\s\S]*?<\/footer>/);

const body = `${navMatch[0]}
<main id="primary" class="site-main hw-home-react-shell"><div class="hw-h3 wp2" data-hw-page="weekly-prompt"><div class="grain" aria-hidden="true" style="position:fixed"></div><div class="page"><div class="W"><header class="wp2-head"><h1 class="wp2-h1">Weekly Prompt</h1><nav aria-label="Weekly Prompt sections"><div class="seg" role="group" aria-label="Weekly Prompt sections"><a class="hw-arena__tab on is-active" href="#" aria-current="page">Hub</a><a class="hw-arena__tab" href="#">Write</a><a class="hw-arena__tab" href="#">Leaderboard</a><a class="hw-arena__tab" href="#">Archive</a></div></nav></header>
<div class="wp2-cols"><div class="wp2-main">${promptMatch[0]}<section class="wp2-sec" aria-label="Responses"><div class="sh"><h2 class="st">Responses</h2><div class="shc"><span class="wp2-ct">41 responses</span><div class="seg" role="group" aria-label="Sort responses"><button type="button" aria-pressed="true" class="on">Top votes</button><button type="button" aria-pressed="false" class="">Newest</button></div></div></div><div class="wp2-rows">${rows}</div><nav class="wp2-pg" aria-label="Pagination"><button class="btn" disabled>Previous</button><span>Page 1 of 4</span><button class="btn">Next</button></nav></section></div><aside class="wp2-aside" aria-label="Weekly Prompt sidebar">${yourWeek}${lbMatch[0]}${rulesMatch[0]}${pastMatch[0]}</aside></div></div>${footMatch[0]}</div></div></main></body></html>`;

const dark = shellDark + body;
fs.writeFileSync(path.join(__dirname, "populated-SIMULATED.html"), dark);
const light = dark
  .replace(/data-hw-palette="dark"/g, 'data-hw-palette="light"')
  .replace(/data-hw-scheme="dark"/g, 'data-hw-scheme="light"')
  .replace(/data-theme="dark"/g, 'data-theme="light"');
fs.writeFileSync(path.join(__dirname, "populated-SIMULATED-light.html"), light);

// Empty Your week tiles too
let empty = fs.readFileSync(path.join(__dirname, "empty-dark.html"), "utf8");
empty = empty.replace(
  /<div class="wp2-facts">[\s\S]*?<\/div>\s*<div class="wp2-used">/,
  `<div class="wp2-facts"><div><span class="v">0</span><span class="k">Streak</span></div><div><span class="v">0</span><span class="k">Responses</span></div><div><span class="v">0</span><span class="k">Votes received</span></div></div><div class="wp2-used">`
);
fs.writeFileSync(path.join(__dirname, "empty-dark.html"), empty);

console.log("rebuilt", entries.length, "cards");
