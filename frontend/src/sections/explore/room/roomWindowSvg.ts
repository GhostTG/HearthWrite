/**
 * Explore header window: a full-width moonlit window with a stone surround, wood frame,
 * six arched lights over a transom, leaded lower panes, night sky, moon, hills and a
 * rooftop skyline, standing on a stone sill. Same construction and token palette as
 * the Home window (RoomHiddenGems / the hero window), drawn wide.
 *
 * Static decoration only (no user data). Colour is var(--hw-room-*) only.
 */

/** Park-Miller, the same sequence the Home star field uses. */
function starField(seed: number, count: number): Array<[number, number, number, number]> {
  let s = seed;
  const rnd = () => {
    s = (s * 16807) % 2147483647;
    return (s - 1) / 2147483646;
  };
  const sizes = [0.6, 0.8, 1, 1, 1.4];
  const out: Array<[number, number, number, number]> = [];
  for (let i = 0; i < count; i += 1) {
    out.push([rnd() * 100, rnd() * 100, 0.25 + rnd() * 0.65, sizes[Math.floor(rnd() * 5) % 5]]);
  }
  return out;
}

/** Small seeded integer source for the rooftops. */
function seeded(seed: number) {
  let s = seed >>> 0 || 1;
  const next = () => {
    s = (s + 0x6d2b79f5) >>> 0;
    let t = s;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
  return {
    random: next,
    int: (a: number, b: number) => a + Math.floor(next() * (b - a + 1)),
    pick: <T,>(list: readonly T[]) => list[Math.floor(next() * list.length)],
  };
}

const f0 = (n: number) => Math.round(n).toString();
const f1 = (n: number) => (Math.round(n * 10) / 10).toString();

export type RoomWindowOptions = {
  uid: string;
  width: number;
  height: number;
  lights?: number;
  moonLight?: number;
  moonR?: number;
  moonY?: number;
};

export function roomWindowSvg({
  uid,
  width: W,
  height: H,
  lights = 6,
  moonLight = 2,
  moonR = 24,
  moonY = 0.13,
}: RoomWindowOptions): string {
  const S = 16;
  const WD = 10;
  const sill = 30;
  const transom = 0.3;
  const id = (n: string) => `hw-exw-${n}-${uid}`;
  const gx0 = S + WD;
  const gx1 = W - S - WD;
  const gt = S + WD;
  const gb = H - sill;
  const GW = gx1 - gx0;
  const GH = gb - gt;
  const outer = `M0 0 H${W} V${gb + 4} H0Z`;
  const stoneIn = `M${S} ${S + 4} H${W - S} V${gb + 4} H${S}Z`;
  const glass = `M${gx0} ${gt + 4} H${gx1} V${gb} H${gx0}Z`;
  const lw = (GW - (lights - 1) * 8) / lights;
  const lx = Array.from({ length: lights }, (_, k) => gx0 + k * (lw + 8));
  const ty = gt + 4 + GH * transom;

  const stars = starField(11, Math.floor(GW / 9))
    .map(
      ([l, t, o, sz]) =>
        `<circle cx="${f1(gx0 + (l / 100) * GW)}" cy="${f1(gt + ((4 + t * 0.5) / 100) * GH)}" r="${(0.9 * sz).toFixed(2)}" fill="var(--hw-room-paper)" opacity="${o.toFixed(2)}"/>`,
    )
    .join("");
  const mx = lx[Math.min(moonLight, lights - 1)] + lw * 0.5;
  const my = gt + 4 + GH * moonY;

  const r = seeded(4);
  let town = "";
  let lit = "";
  let x = gx0 - 10;
  const base = gb;
  while (x < gx1 + 10) {
    const w = r.int(34, 78);
    const h = r.int(Math.floor(GH * 0.07), Math.floor(GH * 0.17));
    const roof = r.pick(["gable", "gable", "flat", "hip"] as const);
    if (r.random() < 0.05) {
      town += `<rect x="${x + 8}" y="${base - h - 20}" width="16" height="${h + 20}"/><path d="M${x + 6} ${base - h - 20} L${x + 16} ${base - h - 70} L${x + 26} ${base - h - 20}Z"/>`;
      x += 34;
      continue;
    }
    town += `<rect x="${x}" y="${base - h}" width="${w}" height="${h}"/>`;
    if (roof === "gable") town += `<path d="M${x - 3} ${base - h} L${f0(x + w / 2)} ${f0(base - h - w * 0.38)} L${x + w + 3} ${base - h}Z"/>`;
    else if (roof === "hip") town += `<path d="M${x - 2} ${base - h} L${f0(x + w * 0.25)} ${base - h - 12} L${f0(x + w * 0.75)} ${base - h - 12} L${x + w + 2} ${base - h}Z"/>`;
    if (r.random() < 0.6) {
      const cxh = x + r.int(6, Math.max(7, w - 14));
      town += `<rect x="${cxh}" y="${f0(base - h - w * 0.3 - r.int(4, 14))}" width="7" height="${f0(w * 0.3 + 16)}"/>`;
    }
    const lits = r.pick([0, 0, 1, 1, 2]);
    for (let k = 0; k < lits; k += 1) {
      const wx = x + r.int(5, Math.max(6, w - 12));
      const wy = base - h + r.int(5, Math.max(6, h - 12));
      lit += `<rect x="${wx}" y="${wy}" width="5" height="7" fill="var(--hw-room-lamp-mid)" opacity="${r.pick([0.55, 0.7, 0.85])}"/>`;
    }
    x += w + r.int(-4, 10);
  }

  const hills =
    `<path d="M${gx0} ${f0(gb - GH * 0.24)} C${f0(gx0 + GW * 0.15)} ${f0(gb - GH * 0.33)} ${f0(gx0 + GW * 0.3)} ${f0(gb - GH * 0.22)} ${f0(gx0 + GW * 0.45)} ${f0(gb - GH * 0.28)} C${f0(gx0 + GW * 0.6)} ${f0(gb - GH * 0.34)} ${f0(gx0 + GW * 0.75)} ${f0(gb - GH * 0.24)} ${gx1} ${f0(gb - GH * 0.3)} V${gb} H${gx0}Z" fill="var(--hw-room-hill0)" opacity=".85"/>` +
    `<path d="M${gx0} ${f0(gb - GH * 0.17)} C${f0(gx0 + GW * 0.2)} ${f0(gb - GH * 0.22)} ${f0(gx0 + GW * 0.4)} ${f0(gb - GH * 0.15)} ${f0(gx0 + GW * 0.55)} ${f0(gb - GH * 0.19)} C${f0(gx0 + GW * 0.7)} ${f0(gb - GH * 0.23)} ${f0(gx0 + GW * 0.86)} ${f0(gb - GH * 0.16)} ${gx1} ${f0(gb - GH * 0.2)} V${gb} H${gx0}Z" fill="var(--hw-room-hill1)"/>`;

  let vous = "";
  const n = Math.floor(W / 52);
  const LT = S + 4;
  for (let k = 1; k < n; k += 1) {
    const vx = (k * W) / n;
    const dx = (vx - W / 2) / (W / 2);
    vous += `<path d="M${f1(vx)} 0 L${f1(vx - dx * 6)} ${LT}" stroke="var(--hw-room-near)" stroke-width="1.6"/>`;
  }
  let quo = "";
  let qy = S + 4;
  let qi = 0;
  while (qy < gb) {
    const h = Math.min(44, gb - qy);
    const w = qi % 2 ? S + 5 : S;
    quo += `<rect x="0" y="${qy}" width="${w}" height="${h}"/><rect x="${W - w}" y="${qy}" width="${w}" height="${h}"/><path d="M0 ${qy + 0.5} H${w} M${W - w} ${qy + 0.5} H${W}" stroke="var(--hw-room-near)" stroke-width="1.6"/>`;
    qy += h;
    qi += 1;
  }

  let lead = "";
  for (const x0 of lx) {
    for (const f of [1 / 3, 2 / 3]) lead += `<path d="M${f1(x0 + lw * f)} ${f1(ty)} V${gb}" stroke="var(--hw-room-near)" stroke-width="1.6" opacity=".55"/>`;
  }
  for (const f of [1 / 3, 2 / 3]) lead += `<path d="M${gx0} ${f1(ty + (gb - ty) * f)} H${gx1}" stroke="var(--hw-room-near)" stroke-width="1.6" opacity=".55"/>`;
  const bars = lx
    .slice(0, -1)
    .map((x0) => `<rect x="${f1(x0 + lw)}" y="0" width="8" height="${gb}" fill="url(#${id("vert")})"/>`)
    .join("");

  return (
    `<svg class="hw-ex-window__svg" width="${W}" height="${H + 16}" viewBox="0 0 ${W} ${H + 16}" aria-hidden="true" focusable="false"><defs>` +
    `<linearGradient id="${id("sky")}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--hw-room-sky0)"/><stop offset=".32" stop-color="var(--hw-room-sky1)"/><stop offset=".66" stop-color="var(--hw-room-sky2)"/><stop offset="1" stop-color="var(--hw-room-sky3)"/></linearGradient>` +
    `<radialGradient id="${id("halo")}"><stop offset="0" stop-color="var(--hw-room-paper)" stop-opacity=".42"/><stop offset=".35" stop-color="var(--hw-room-shaft-col)" stop-opacity=".14"/><stop offset="1" stop-color="var(--hw-room-shaft-col)" stop-opacity="0"/></radialGradient>` +
    `<mask id="${id("moon")}"><rect width="${W}" height="${H}" fill="#fff"/><circle cx="${f1(mx + moonR * 0.55)}" cy="${f1(my - moonR * 0.3)}" r="${f1(moonR * 0.92)}" fill="#000"/></mask>` +
    `<linearGradient id="${id("beam")}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--hw-room-shaft-col)" stop-opacity=".16"/><stop offset="1" stop-color="var(--hw-room-shaft-col)" stop-opacity="0"/></linearGradient>` +
    `<filter id="${id("bb")}" x="-20%" y="-20%" width="140%" height="140%"><feGaussianBlur stdDeviation="16"/></filter>` +
    `<linearGradient id="${id("stone")}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="var(--hw-room-stone-a)"/><stop offset="1" stop-color="var(--hw-room-stone-b)"/></linearGradient>` +
    `<filter id="${id("sn")}" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency=".055" numOctaves="4" seed="8"/><feColorMatrix values="0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  0 0 0 1.3 -.42"/></filter>` +
    `<linearGradient id="${id("wood")}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--hw-room-wood)"/><stop offset=".5" stop-color="var(--hw-room-desk-top)"/><stop offset="1" stop-color="var(--hw-room-near)"/></linearGradient>` +
    `<linearGradient id="${id("mul")}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--hw-room-wood)"/><stop offset="1" stop-color="var(--hw-room-near)"/></linearGradient>` +
    `<linearGradient id="${id("bar")}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--hw-room-wood-hi)"/><stop offset=".3" stop-color="var(--hw-room-wood)"/><stop offset="1" stop-color="var(--hw-room-near)"/></linearGradient>` +
    `<linearGradient id="${id("vert")}" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="var(--hw-room-near)"/><stop offset=".45" stop-color="var(--hw-room-wood)"/><stop offset=".6" stop-color="var(--hw-room-wood-hi)" stop-opacity=".9"/><stop offset="1" stop-color="var(--hw-room-desk-body)"/></linearGradient>` +
    `<linearGradient id="${id("sheen")}" x1="0" y1="0" x2="1" y2="1"><stop offset=".3" stop-color="var(--hw-room-lamp-hi)" stop-opacity="0"/><stop offset=".45" stop-color="var(--hw-room-lamp-hi)" stop-opacity=".045"/><stop offset=".55" stop-color="var(--hw-room-lamp-hi)" stop-opacity="0"/></linearGradient>` +
    `<filter id="${id("sh")}"><feGaussianBlur stdDeviation="6"/></filter>` +
    `<mask id="${id("ring")}"><path d="${outer}" fill="#fff"/><path d="${stoneIn}" fill="#000"/></mask>` +
    `<mask id="${id("wm")}"><path d="${stoneIn}" fill="#fff"/><path d="${glass}" fill="#000"/></mask>` +
    `<clipPath id="${id("gc")}"><path d="${glass}"/></clipPath>` +
    `<linearGradient id="${id("sillT")}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--hw-room-stone-edge)"/><stop offset="1" stop-color="var(--hw-room-stone-a)"/></linearGradient>` +
    `</defs>` +
    `<g clip-path="url(#${id("gc")})"><rect width="${W}" height="${gb}" fill="url(#${id("sky")})"/>` +
    `<ellipse cx="${f0(mx)}" cy="${f0(my)}" rx="${f0(GW * 0.42)}" ry="${f0(GH * 0.55)}" fill="var(--hw-room-shaft-col)" opacity=".09"/>${stars}` +
    `<g class="hw-ex-window__moon"><circle cx="${f1(mx)}" cy="${f1(my)}" r="${f1(moonR * 4.4)}" fill="url(#${id("halo")})"/><circle cx="${f1(mx)}" cy="${f1(my)}" r="${moonR}" fill="var(--hw-room-paper)" mask="url(#${id("moon")})"/></g>` +
    `${hills}<g fill="var(--hw-room-hill2)">${town}</g>${lit}` +
    `<g style="mix-blend-mode:screen"><path d="M${f0(mx - 30)} ${f0(my)} L${f0(mx + 20)} ${f0(my)} L${f0(mx - GW * 0.12)} ${gb} L${f0(mx - GW * 0.3)} ${gb}Z" fill="url(#${id("beam")})" filter="url(#${id("bb")})"/><path d="M${f0(mx + 10)} ${f0(my)} L${f0(mx + 40)} ${f0(my)} L${f0(mx + GW * 0.12)} ${gb} L${f0(mx - GW * 0.02)} ${gb}Z" fill="url(#${id("beam")})" filter="url(#${id("bb")})" opacity=".7"/></g>` +
    `<rect width="${W}" height="${gb}" fill="url(#${id("sheen")})"/>` +
    `${lead}<rect x="${gx0}" y="${f0(ty - 4)}" width="${GW}" height="9" fill="url(#${id("bar")})"/>${bars}` +
    `<path d="${glass}" fill="none" stroke="var(--hw-room-near)" stroke-width="22" filter="url(#${id("sh")})" opacity=".6"/></g>` +
    `<g mask="url(#${id("wm")})"><rect width="${W}" height="${H}" fill="url(#${id("wood")})"/></g>` +
    `<path d="${glass}" fill="none" stroke="var(--hw-room-lamp-hi)" stroke-width="1" opacity=".18"/>` +
    `<g mask="url(#${id("ring")})"><rect width="${W}" height="${H}" fill="url(#${id("stone")})"/><rect width="${W}" height="${H}" filter="url(#${id("sn")})" opacity=".7"/>${vous}<path d="M1 1 H${W - 1}" stroke="var(--hw-room-stone-edge)" stroke-width="2" opacity=".4"/><path d="M${S} ${S + 4.5} H${W - S}" stroke="var(--hw-room-near)" stroke-width="2"/></g>` +
    `<g fill="url(#${id("stone")})">${quo}</g>` +
    `<path d="M${W / 2 - 24} 0 L${W / 2 + 24} 0 L${W / 2 + 18} ${S + 10} L${W / 2 - 18} ${S + 10}Z" fill="url(#${id("stone")})" stroke="var(--hw-room-near)" stroke-width="1.5"/>` +
    `<path d="M${S} ${gb} H${W - S} L${W + 12} ${gb + 10} H-12Z" fill="url(#${id("sillT")})"/>` +
    `<path d="M${f0(gx0 + GW * 0.18)} ${gb + 0.5} L${f0(gx0 + GW * 0.46)} ${gb + 0.5} L${f0(gx0 + GW * 0.5)} ${gb + 10} L${f0(gx0 + GW * 0.1)} ${gb + 10}Z" fill="var(--hw-room-shaft-col)" opacity=".22" style="mix-blend-mode:screen"/>` +
    `<rect x="-12" y="${gb + 10}" width="${W + 24}" height="${sill - 10}" fill="url(#${id("stone")})"/><rect x="-12" y="${gb + 10}" width="${W + 24}" height="${sill - 10}" filter="url(#${id("sn")})" opacity=".55"/>` +
    `<path d="M-12 ${gb + 10.5} H${W + 12}" stroke="var(--hw-room-stone-edge)" stroke-width="1.4"/><path d="M-12 ${H - 0.5} H${W + 12}" stroke="var(--hw-room-near)" stroke-width="2"/>` +
    `<rect x="-12" y="${H}" width="${W + 24}" height="14" fill="var(--hw-room-near)" opacity=".55" filter="url(#${id("sh")})"/>` +
    `</svg>`
  );
}

/**
 * Home's incense (design/assets/pipeline/py/hw_scene.py incense_svg + contact, origin = the dish
 * base on the ledge), plus the faint moon rim and ember pool from the r6c header. `s` scales it.
 * Smoke reads --hw-sun so it is dark by day and pale by night, as on Home.
 */
export function roomIncenseSvg(cx: number, base: number, s: number, uid: string): string {
  const tipx = cx + 15 * s;
  const tipy = base - 46 * s;
  const eg = `hw-exw-eg-${uid}`;
  const inc =
    `<g filter="url(#hw-f-blur2)"><ellipse cx="${cx}" cy="${f1(base + 2.3)}" rx="${f1(19 * s * 1.25 + 2.5)}" ry="4.4" fill="#000" opacity=".3"/><ellipse cx="${cx}" cy="${f1(base + 0.4)}" rx="${f1(19 * s + 2)}" ry="1.4" fill="#000" opacity=".62"/></g>` +
    `<defs><radialGradient id="hw-exw-tip-${uid}"><stop offset="0" stop-color="var(--hw-room-fg0)" stop-opacity="1"/><stop offset="1" stop-color="var(--hw-room-fg0)" stop-opacity="0"/></radialGradient>` +
    `<radialGradient id="${eg}"><stop offset="0" stop-color="var(--hw-room-fg0)" stop-opacity=".55"/><stop offset="1" stop-color="var(--hw-room-fg0)" stop-opacity="0"/></radialGradient></defs>` +
    `<g transform="translate(${cx} ${base}) scale(${s})">` +
    `<path d="M-19 -6 C-19 0 -12 0 0 0 C12 0 19 0 19 -6 Z" fill="color-mix(in srgb,var(--hw-room-stone-b),var(--hw-room-near) 25%)"/><path d="M-19 -6 C-19 0 -12 0 0 0 C12 0 19 0 19 -6 Z" fill="url(#hw-g-shade-down)" opacity=".5"/>` +
    `<ellipse cx="0" cy="-6" rx="19" ry="3.2" fill="color-mix(in srgb,var(--hw-room-wood-hi),var(--hw-room-paper) 25%)"/><ellipse cx="0" cy="-6.3" rx="16" ry="2.2" fill="color-mix(in srgb,var(--hw-room-stone-edge),var(--hw-room-paper) 35%)"/>` +
    `<path d="M-2 -6.6 L15 -46" stroke="color-mix(in srgb,var(--hw-room-wood),var(--hw-room-near) 35%)" stroke-width="1.5" stroke-linecap="round"/><path d="M13.5 -42 L15 -46" stroke="color-mix(in srgb,var(--hw-room-glow),#fff 10%)" stroke-width="1.5" stroke-linecap="round" opacity=".55"/>` +
    `<circle cx="15" cy="-46" r="1.5" fill="var(--hw-room-fg0)"/><circle cx="15" cy="-46" r="4.5" fill="url(#hw-exw-tip-${uid})" opacity=".5"/>` +
    `<g filter="url(#hw-f-blur1)" fill="none" stroke-linecap="round">` +
    `<g style="opacity:calc(var(--hw-sun)*.5)" stroke="color-mix(in srgb,var(--hw-room-wood),var(--hw-room-near) 40%)"><path d="M15 -47 C6 -64 23 -78 14 -96 C7 -110 22 -122 16 -138" stroke-width="2.4"/><path d="M15 -47 C22 -60 9 -76 18 -90 C24 -102 13 -112 19 -124" stroke-width="1.4" opacity=".6"/></g>` +
    `<g style="opacity:calc((1 - var(--hw-sun))*.5)" stroke="var(--hw-room-paper)"><path d="M15 -47 C6 -64 23 -78 14 -96 C7 -110 22 -122 16 -138" stroke-width="2.4"/><path d="M15 -47 C22 -60 9 -76 18 -90 C24 -102 13 -112 19 -124" stroke-width="1.4" opacity=".6"/></g></g></g>`;
  const moon =
    `<path d="M${f1(cx - 19 * s)} ${f1(base - 6 * s)} C${f1(cx - 19 * s)} ${f1(base - 1 * s)} ${f1(cx - 12 * s)} ${f1(base)} ${f1(cx - 2 * s)} ${f1(base)}" fill="none" stroke="var(--hw-room-paper)" stroke-width="1" opacity=".16"/>` +
    `<ellipse cx="${f1(cx - 6 * s)}" cy="${f1(base - 6.6 * s)}" rx="${f1(9 * s)}" ry="${f1(1.3 * s)}" fill="var(--hw-room-paper)" opacity=".10"/>`;
  const ember =
    `<circle cx="${f1(tipx)}" cy="${f1(tipy)}" r="${f1(14 * s)}" fill="url(#${eg})" opacity=".35" style="mix-blend-mode:screen"/>` +
    `<ellipse cx="${f1(cx + 4 * s)}" cy="${f1(base - 5.8 * s)}" rx="${f1(12 * s)}" ry="${f1(2 * s)}" fill="var(--hw-room-fg0)" opacity=".10" style="mix-blend-mode:screen"/>`;
  return inc + moon + ember;
}
