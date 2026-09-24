/** Cylinder / cone / cap primitives for still-life lamps. */

export const INK = "#211b16";
export const OX = "#8f4027";
export const EMB = "#c45a22";
export const CREAM = "#f6e2c4";
export const IVORY = "#fcfaf7";

export function f(n) {
  return Number(n).toFixed(2);
}

/** Tube or cone from (x0,y0) to (x1,y1). r0/r1 are end radii. cap1 is the near/open end. */
export function tube(x0, y0, x1, y1, r0, r1, { fill, cap0, cap1, light }) {
  const ang = Math.atan2(y1 - y0, x1 - x0);
  const deg = (ang * 180) / Math.PI;
  let nx = -Math.sin(ang);
  let ny = Math.cos(ang);
  const quad = `M ${f(x0 + nx * r0)} ${f(y0 + ny * r0)} L ${f(x1 + nx * r1)} ${f(y1 + ny * r1)} L ${f(x1 - nx * r1)} ${f(y1 - ny * r1)} L ${f(x0 - nx * r0)} ${f(y0 - ny * r0)} Z`;
  const squash0 = 0.32;
  const squash1 = 0.48;
  const bits = [`<path d="${quad}" fill="${fill}"/>`];
  if (cap0) {
    bits.push(
      `<ellipse cx="${f(x0)}" cy="${f(y0)}" rx="${f(r0 * squash0)}" ry="${f(r0)}" transform="rotate(${f(deg)} ${f(x0)} ${f(y0)})" fill="${cap0}"/>`
    );
  }
  if (cap1) {
    bits.push(
      `<ellipse cx="${f(x1)}" cy="${f(y1)}" rx="${f(r1 * squash1)}" ry="${f(r1)}" transform="rotate(${f(deg)} ${f(x1)} ${f(y1)})" fill="${cap1}"/>`
    );
  }
  if (light) {
    bits.push(
      `<ellipse cx="${f(x1)}" cy="${f(y1)}" rx="${f(r1 * squash1 * 0.42)}" ry="${f(r1 * 0.4)}" transform="rotate(${f(deg)} ${f(x1)} ${f(y1)})" fill="${light}"/>`
    );
  }
  let hx = nx;
  let hy = ny;
  if (hy > 0) {
    hx = -hx;
    hy = -hy;
  }
  bits.push(
    `<path d="M ${f(x0 + hx * r0 * 0.55)} ${f(y0 + hy * r0 * 0.55)} L ${f(x1 + hx * r1 * 0.55)} ${f(y1 + hy * r1 * 0.55)}" fill="none" stroke="${CREAM}" stroke-opacity="0.38" stroke-width="2.4" stroke-linecap="round"/>`
  );
  return bits.join("");
}

export function foot(cx, cy) {
  return `
    <ellipse cx="${f(cx)}" cy="${f(cy + 8)}" rx="26" ry="7" fill="rgba(33,27,22,0.32)"/>
    <ellipse cx="${f(cx)}" cy="${f(cy)}" rx="24" ry="7" fill="${OX}"/>
    <ellipse cx="${f(cx)}" cy="${f(cy - 4)}" rx="15" ry="4.2" fill="${EMB}"/>
    <ellipse cx="${f(cx)}" cy="${f(cy - 6.2)}" rx="7" ry="2.2" fill="${CREAM}"/>`;
}

export function evenDesk() {
  return `
    <g class="desk">
      <rect x="14" y="198" width="312" height="24" fill="url(#wood-top)"/>
      <rect x="14" y="192" width="312" height="8" fill="${CREAM}"/>
      <rect x="14" y="222" width="312" height="20" fill="url(#wood-lip)"/>
      <path d="M14 222 H326" fill="none" stroke="${CREAM}" stroke-width="2"/>
      <rect x="32" y="242" width="18" height="7" fill="${INK}"/>
      <rect x="290" y="242" width="18" height="7" fill="${INK}"/>
    </g>`;
}

export function joint(cx, cy, r = 9.5) {
  return `<circle cx="${f(cx)}" cy="${f(cy)}" r="${f(r)}" fill="${INK}"/><circle cx="${f(cx)}" cy="${f(cy)}" r="${f(r * 0.38)}" fill="${CREAM}"/>`;
}

export function aimEnd(hx, hy, tx, ty, len) {
  const dx = tx - hx;
  const dy = ty - hy;
  const L = Math.hypot(dx, dy) || 1;
  return [hx + (dx / L) * len, hy + (dy / L) * len];
}

export function beam(x, y, bookX = 108, bookY = 176) {
  return downBeam(x, y, bookX, bookY);
}

export function downBeam(mx, my, bookX = 110, bookY = 178, spread = 62) {
  return `<path d="M ${f(mx)} ${f(my)} L ${f(bookX - spread)} ${f(bookY + 24)} L ${f(bookX + spread * 0.72)} ${f(bookY + 28)} Z" fill="url(#glow)" opacity="0.4"/>`;
}

/** Cone from the shade mouth onto the open pages, plus a soft pool on the leaves. */
export function bookBeam(mx, my, {
  left = 34,
  right = 186,
  midY = 168,
  farY = 214,
} = {}) {
  return `
    <path d="M ${f(mx)} ${f(my)} L ${f(left)} ${f(farY)} L ${f(right)} ${f(farY)} Z" fill="url(#glow)" opacity="0.5"/>
    <ellipse cx="${f((left + right) / 2)}" cy="${f(midY)}" rx="${f((right - left) * 0.42)}" ry="26" fill="url(#glow)" opacity="0.55"/>
    <ellipse cx="${f((left + right) / 2)}" cy="${f(midY + 8)}" rx="${f((right - left) * 0.28)}" ry="12" fill="${IVORY}" opacity="0.28"/>`;
}
