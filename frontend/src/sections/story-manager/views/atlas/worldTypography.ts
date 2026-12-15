/**
 * Curved cartography typography helpers.
 * Computes smooth quadratic Bezier SVG paths and Canvas2D glyph placements
 * for curved italic Cormorant Garamond / Lora labels along rivers, ridges, and oceans.
 */

export function curvedLabelSvgPath(text: string, curve: number, fontSize: number): { d: string; width: number } {
  const safeLen = Math.max(4, text.length);
  const width = Math.max(96, safeLen * fontSize * 0.66);
  const half = width / 2;
  // curve in [-1..1]: positive arches upward, negative dips downward
  const lift = -curve * Math.min(48, width * 0.26);
  const d = `M ${(-half).toFixed(1)} 0 Q 0 ${lift.toFixed(1)} ${half.toFixed(1)} 0`;
  return { d, width };
}

/**
 * Draws a curved, letter-spaced cartographer label onto Canvas2D (used for
 * high-DPI print export parity with the live SVG overlay).
 */
export function drawCurvedCartoText(
  ctx: CanvasRenderingContext2D,
  text: string,
  cx: number,
  cy: number,
  curve: number,
  fontSize: number,
  fill: string,
  halo: string,
): void {
  if (!text.trim()) return;
  const chars = Array.from(text);
  const totalW = ctx.measureText(text).width + Math.max(0, chars.length - 1) * (fontSize * 0.08);
  const half = totalW / 2;
  const lift = -curve * Math.min(48, totalW * 0.26);

  ctx.save();
  ctx.textAlign = "center";
  ctx.textBaseline = "middle";
  ctx.lineJoin = "round";

  let cursor = 0;
  for (let i = 0; i < chars.length; i++) {
    const ch = chars[i];
    const cw = ctx.measureText(ch).width + fontSize * 0.08;
    const t = totalW > 0 ? Math.max(0.02, Math.min(0.98, (cursor + cw * 0.5) / totalW)) : 0.5;
    cursor += cw;

    // Quadratic Bezier point P(t) = (1-t)^2 P0 + 2(1-t)t P1 + t^2 P2
    const x0 = -half;
    const x2 = half;
    const px = (1 - t) * (1 - t) * x0 + t * t * x2;
    const py = 2 * (1 - t) * t * lift;

    // Derivative P'(t) for tangent angle
    const dx = 2 * (1 - t) * (0 - x0) + 2 * t * (x2 - 0);
    const dy = 2 * (1 - 2 * t) * lift;
    const angle = Math.atan2(dy, dx);

    ctx.save();
    ctx.translate(cx + px, cy + py);
    ctx.rotate(angle);
    ctx.strokeStyle = halo;
    ctx.lineWidth = Math.max(2.5, fontSize * 0.2);
    ctx.strokeText(ch, 0, 0);
    ctx.fillStyle = fill;
    ctx.fillText(ch, 0, 0);
    ctx.restore();
  }
  ctx.restore();
}
