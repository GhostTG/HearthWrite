import { color, dot, H, layer, path, random, W, type Point, type RGB, type Scene } from "./engine";

export function renderSector(scene: Scene) {
  const { ctx, seed, preview } = scene;
  const rand = random(`${seed}:sector2`);

  // Seed-randomized galactic arms & star clusters
  const armAngle = rand() * Math.PI * 2;
  const clusters: Point[] = Array.from({ length: 4 }, (_, i) => {
    const t = (i / 3) - 0.5;
    const x = W * 0.5 + Math.cos(armAngle) * t * 520 + (rand() - 0.5) * 160;
    const y = H * 0.5 + Math.sin(armAngle) * t * 310 + (rand() - 0.5) * 140;
    return [Math.max(120, Math.min(W - 120, x)), Math.max(90, Math.min(H - 90, y))];
  });

  const systems: { pt: Point; cls: number; radius: number }[] = [];
  for (const [cx, cy] of clusters) {
    const count = 4 + Math.floor(rand() * 3);
    for (let i = 0; i < count; i++) {
      const a = rand() * Math.PI * 2;
      const r = 24 + rand() * 115;
      const sx = Math.max(54, Math.min(W - 54, cx + Math.cos(a) * r));
      const sy = Math.max(46, Math.min(H - 46, cy + Math.sin(a) * r * 0.72));
      if (systems.some((s) => Math.hypot(s.pt[0] - sx, s.pt[1] - sy) < 38)) continue;
      systems.push({ pt: [sx, sy], cls: Math.floor(rand() * 4), radius: 2.2 + rand() * 2.4 });
    }
  }

  const spectral: RGB[] = [
    [164, 206, 248], // Blue giant
    [248, 236, 210], // Yellow-white main sequence
    [234, 152, 96],  // Amber dwarf
    [214, 118, 128], // Red giant
  ];

  layer(scene, "terrain", () => {
    // Deep-space radial gradient backdrop
    const bg = ctx.createRadialGradient(W * 0.5, H * 0.48, 40, W * 0.5, H * 0.5, W * 0.65);
    bg.addColorStop(0, "rgb(22 28 38)");
    bg.addColorStop(1, "rgb(11 13 19)");
    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, W, H);

    // Layered luminous volumetric nebula clouds along the galactic arm
    const nebulaTints: RGB[] = [
      [56, 108, 148],
      [148, 72, 92],
      [168, 96, 62],
      [74, 128, 134],
    ];
    for (let n = 0; n < (preview ? 28 : 56); n++) {
      const [cx, cy] = clusters[n % clusters.length];
      const x = cx + (rand() - 0.5) * 240;
      const y = cy + (rand() - 0.5) * 165;
      const radius = 55 + rand() * 155;
      const cloud = ctx.createRadialGradient(x, y, 0, x, y, radius);
      const tint = nebulaTints[n % nebulaTints.length];
      cloud.addColorStop(0, color(tint, 0.055 + rand() * 0.065));
      cloud.addColorStop(0.55, color(tint, 0.02));
      cloud.addColorStop(1, color(tint, 0));
      ctx.fillStyle = cloud;
      ctx.fillRect(x - radius, y - radius, radius * 2, radius * 2);
    }

    // Crisp multi-depth background starfield
    const bgStars = preview ? 320 : 1200;
    for (let n = 0; n < bgStars; n++) {
      const tint = spectral[n % spectral.length];
      ctx.fillStyle = color(tint, 0.14 + rand() * 0.58);
      dot(ctx, rand() * W, rand() * H, 0.35 + rand() * 1.15);
    }
  });

  // Clean astrometric polar sector grid
  layer(scene, "grid", () => {
    const cx = W / 2;
    const cy = H / 2;
    ctx.strokeStyle = color([112, 148, 178], 0.18);
    ctx.lineWidth = 0.9;
    for (let r = 72; r < W * 0.62; r += 72) {
      ctx.setLineDash(r % 144 === 0 ? [] : [3, 5]);
      ctx.beginPath();
      ctx.arc(cx, cy, r, 0, Math.PI * 2);
      ctx.stroke();
    }
    ctx.setLineDash([]);
    for (let i = 0; i < 12; i++) {
      const a = (i / 12) * Math.PI * 2;
      path(ctx, [[cx, cy], [cx + Math.cos(a) * W, cy + Math.sin(a) * W]]);
      ctx.stroke();
    }
  });

  // Minimum-spanning hyperlane network connecting nearby star systems cleanly (no chaotic cross-map lines!)
  layer(scene, "routes", () => {
    if (systems.length < 2) return;
    const connected = new Set<number>([0]);
    const edges: [number, number][] = [];
    while (connected.size < systems.length) {
      let bestU = -1;
      let bestV = -1;
      let bestD = Infinity;
      for (const u of connected) {
        for (let v = 0; v < systems.length; v++) {
          if (connected.has(v)) continue;
          const d = Math.hypot(systems[u].pt[0] - systems[v].pt[0], systems[u].pt[1] - systems[v].pt[1]);
          if (d < bestD) { bestD = d; bestU = u; bestV = v; }
        }
      }
      if (bestU < 0 || bestV < 0) break;
      connected.add(bestV);
      edges.push([bestU, bestV]);
    }
    ctx.strokeStyle = color([112, 168, 198], 0.45);
    ctx.lineWidth = 1.4;
    ctx.setLineDash([5, 5]);
    for (const [u, v] of edges) {
      path(ctx, [systems[u].pt, systems[v].pt]);
      ctx.stroke();
    }
    ctx.setLineDash([]);
  });

  // Luminous star systems with subtle diffraction glow & orbital rings
  layer(scene, "terrain", () => {
    for (const sys of systems) {
      const [x, y] = sys.pt;
      const tint = spectral[sys.cls];
      const halo = ctx.createRadialGradient(x, y, 0, x, y, sys.radius * 5.2);
      halo.addColorStop(0, color(tint, 0.48));
      halo.addColorStop(0.45, color(tint, 0.14));
      halo.addColorStop(1, color(tint, 0));
      ctx.fillStyle = halo;
      ctx.beginPath();
      ctx.arc(x, y, sys.radius * 5.2, 0, Math.PI * 2);
      ctx.fill();

      ctx.strokeStyle = color(tint, 0.35);
      ctx.lineWidth = 0.8;
      ctx.beginPath();
      ctx.arc(x, y, sys.radius + 4.5, 0, Math.PI * 2);
      ctx.stroke();

      ctx.fillStyle = color([252, 248, 240], 0.96);
      dot(ctx, x, y, sys.radius);
    }
  });
}
