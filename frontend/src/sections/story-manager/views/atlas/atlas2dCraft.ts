/**
 * Shared Tier 2 2D Illustrated Cartography Craft Helpers.
 * Used across renderWorld, renderCity, renderFloorplan, and renderOrbital so 2D
 * rises in lockstep with the Three.js 3D diorama engine.
 */

/** Draw a subtle warm/cool atmospheric vignette around a 2D map canvas. */
export function drawMapVignette(ctx: CanvasRenderingContext2D, w: number, h: number, strength = 0.28) {
  ctx.save();
  const vig = ctx.createRadialGradient(w * 0.5, h * 0.5, Math.min(w, h) * 0.34, w * 0.5, h * 0.5, Math.hypot(w, h) * 0.56);
  vig.addColorStop(0, "rgba(0, 0, 0, 0)");
  vig.addColorStop(0.72, `rgba(12, 8, 6, ${(strength * 0.42).toFixed(3)})`);
  vig.addColorStop(1, `rgba(10, 7, 5, ${strength.toFixed(3)})`);
  ctx.fillStyle = vig;
  ctx.fillRect(0, 0, w, h);
  ctx.restore();
}

/** Draw an ornate brass cartographic compass rose in 2D map space. */
export function drawOrnateCompassRose(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  radius: number,
  inkColor = "rgba(218, 178, 126, 0.72)",
  accentColor = "rgba(184, 92, 58, 0.90)",
) {
  ctx.save();
  ctx.translate(x, y);

  // Outer graduated brass rings
  ctx.strokeStyle = inkColor;
  ctx.lineWidth = 1.25;
  ctx.beginPath();
  ctx.arc(0, 0, radius * 0.84, 0, Math.PI * 2);
  ctx.stroke();
  ctx.lineWidth = 0.8;
  ctx.beginPath();
  ctx.arc(0, 0, radius * 0.72, 0, Math.PI * 2);
  ctx.stroke();

  // 16 subtle degree ticks
  for (let i = 0; i < 16; i++) {
    const a = (i / 16) * Math.PI * 2;
    const inner = i % 4 === 0 ? radius * 0.66 : radius * 0.74;
    ctx.beginPath();
    ctx.moveTo(Math.cos(a) * inner, Math.sin(a) * inner);
    ctx.lineTo(Math.cos(a) * radius * 0.84, Math.sin(a) * radius * 0.84);
    ctx.stroke();
  }

  // 8-point bevelled star (split sunlit/shaded halves)
  for (let k = 0; k < 8; k++) {
    const a = (k / 8) * Math.PI * 2 - Math.PI * 0.5;
    const isCardinal = k % 2 === 0;
    const len = isCardinal ? radius : radius * 0.62;
    const side = isCardinal ? radius * 0.17 : radius * 0.11;

    // Lit half
    ctx.fillStyle = k === 0 ? accentColor : inkColor;
    ctx.beginPath();
    ctx.moveTo(0, 0);
    ctx.lineTo(Math.cos(a - 0.35) * side, Math.sin(a - 0.35) * side);
    ctx.lineTo(Math.cos(a) * len, Math.sin(a) * len);
    ctx.closePath();
    ctx.fill();

    // Shaded half
    ctx.fillStyle = "rgba(32, 22, 16, 0.72)";
    ctx.beginPath();
    ctx.moveTo(0, 0);
    ctx.lineTo(Math.cos(a + 0.35) * side, Math.sin(a + 0.35) * side);
    ctx.lineTo(Math.cos(a) * len, Math.sin(a) * len);
    ctx.closePath();
    ctx.fill();
  }

  // Center jewel pin
  ctx.fillStyle = inkColor;
  ctx.beginPath();
  ctx.arc(0, 0, radius * 0.10, 0, Math.PI * 2);
  ctx.fill();

  ctx.restore();
}

/** Draw subtle rhumb-line nautical chart rays radiating from a compass hub. */
export function drawRhumbLines(
  ctx: CanvasRenderingContext2D,
  hubX: number,
  hubY: number,
  maxRadius: number,
  alpha = 0.08,
  colorRgb = "218, 178, 126",
) {
  ctx.save();
  ctx.strokeStyle = `rgba(${colorRgb}, ${alpha})`;
  ctx.lineWidth = 0.75;
  for (let i = 0; i < 16; i++) {
    const a = (i / 16) * Math.PI * 2;
    ctx.beginPath();
    ctx.moveTo(hubX + Math.cos(a) * 28, hubY + Math.sin(a) * 28);
    ctx.lineTo(hubX + Math.cos(a) * maxRadius, hubY + Math.sin(a) * maxRadius);
    ctx.stroke();
  }
  ctx.restore();
}

/** Paint a warm radial hearth/candle light pool onto a 2D interior floorplan canvas. */
export function drawWarmLightPool(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  radius: number,
  intensity = 0.36,
) {
  ctx.save();
  ctx.globalCompositeOperation = "screen";
  const g = ctx.createRadialGradient(x, y, radius * 0.04, x, y, radius);
  g.addColorStop(0, `rgba(255, 198, 112, ${intensity.toFixed(3)})`);
  g.addColorStop(0.38, `rgba(232, 134, 62, ${(intensity * 0.45).toFixed(3)})`);
  g.addColorStop(1, "rgba(0, 0, 0, 0)");
  ctx.fillStyle = g;
  ctx.beginPath();
  ctx.arc(x, y, radius, 0, Math.PI * 2);
  ctx.fill();
  ctx.restore();
}

/** Helper to draw a soft directional 2D drop shadow under a polygon or shape. */
export function withDropShadow(
  ctx: CanvasRenderingContext2D,
  offsetX: number,
  offsetY: number,
  blur: number,
  draw: () => void,
  color = "rgba(12, 8, 6, 0.42)",
) {
  ctx.save();
  ctx.shadowColor = color;
  ctx.shadowOffsetX = offsetX;
  ctx.shadowOffsetY = offsetY;
  ctx.shadowBlur = blur;
  draw();
  ctx.restore();
}
