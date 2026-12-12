import { color, dot, H, layer, mix, path, random, W, type Point, type Scene } from "./engine";

export function renderSector(scene: Scene) {
  const { ctx, palette: p, seed, preview } = scene;
  const rand = random(seed);
  const clusters: Point[] = [[W * .31, H * .35], [W * .63, H * .62], [W * .72, H * .27]];
  const stars: Point[] = clusters.flatMap(([x, y]) => Array.from({ length: 6 }, () => [x + (rand() - .5) * 230, y + (rand() - .5) * 155] as Point));
  layer(scene, "terrain", () => {
    ctx.fillStyle = color(mix(p.ground, p.water, .13)); ctx.fillRect(0, 0, W, H);
    for (let n = 0; n < 44; n++) {
      const [cx,cy] = clusters[n % clusters.length];
      const x = cx + (rand() - .5) * 280, y = cy + (rand() - .5) * 135, radius = 34 + rand() * 140;
      const cloud = ctx.createRadialGradient(x, y, 0, x, y, radius);
      const ink = [p.water, p.rose, p.ember][n % 3];
      cloud.addColorStop(0, color(ink, .035 + rand() * .075));
      cloud.addColorStop(1, color(ink, 0));
      ctx.fillStyle = cloud; ctx.fillRect(x - radius, y - radius, radius * 2, radius * 2);
    }
    for (let n = 0; n < (preview ? 370 : 1050); n++) {
      ctx.fillStyle = color(n % 3 ? p.ink : p.water, .15 + rand() * .53);
      dot(ctx, rand() * W, rand() * H, .35 + rand() * (preview ? 2 : 1.5));
    }
  });
  layer(scene, "grid", () => {
    const x = W / 2, y = H / 2;
    ctx.strokeStyle = color(p.water, .38); ctx.lineWidth = 1;
    for (let radius = 52; radius < W; radius += 52) {
      ctx.setLineDash(radius % 104 ? [3,5] : []);
      ctx.beginPath(); ctx.arc(x, y, radius, 0, Math.PI * 2); ctx.stroke();
    }
    ctx.setLineDash([]);
    for (let i = 0; i < 24; i++) {
      const a = i / 24 * Math.PI * 2;
      path(ctx, [[x,y], [x + Math.cos(a) * W,y + Math.sin(a) * W]]); ctx.stroke();
    }
  });
  layer(scene, "routes", () => {
    ctx.setLineDash([5,6]); ctx.lineWidth = 1.8; ctx.strokeStyle = color(p.water, .76);
    stars.slice(1).forEach((star, i) => { path(ctx, [stars[i], star]); ctx.stroke(); });
    ctx.setLineDash([]);
  });
  layer(scene, "terrain", () => stars.forEach(([x,y], i) => {
    const ink = [p.ink, p.gold, p.water][i % 3];
    ctx.fillStyle = color(ink, .24); dot(ctx, x, y, 10);
    ctx.fillStyle = color(ink, .65); dot(ctx, x, y, 5);
    ctx.fillStyle = color(ink); dot(ctx, x, y, 2.6);
  }));
}
