import { AP } from "../../../../tokens/palettes/atlasPixelColors";
import { H, W } from "./engine";
import type { AtlasBase } from "./presets";
import type { WorldSetting } from "./mapModel";
import type { SculptOp } from "./worldSculpt";
import { drawBuildingTransitionDecals } from "./atlasPixelAtlasLoader";
import { renderSingleBuilderOp2D, resolveBuilderBuildingDecal, traceSmoothPath, type BuilderRenderContext } from "./atlasBuilderOps";

const UNDERLAY_KINDS = new Set([
  "city_park", "city_plaza", "city_canal", "city_road", "city_dirt_road",
  "fp_room", "fp_corridor", "fp_rug",
  "cave_carve", "cave_chamber", "cave_pool", "cave_lava",
  "orb_nebula", "orb_belt", "orb_lane", "world_road",
]);

/** Draw ONLY the dashed selection ring for a selected op (used when ops are already baked pre-lighting). */
export function renderBuilderSelection2D(
  ctx: CanvasRenderingContext2D,
  ops?: SculptOp[],
  selectedId?: string | null,
) {
  if (!ops?.length || !selectedId) return;
  const op = ops.find((o) => o.id === selectedId);
  if (!op || op.k === "blank" || op.k === "clear_zone") return;
  const x = op.x * W;
  const y = op.y * H;
  const r = Math.max(8, op.r * W);
  const hasPts = Array.isArray(op.pts) && op.pts.length >= 2;
  ctx.save();
  ctx.strokeStyle = AP.c093;
  ctx.lineWidth = 2;
  ctx.setLineDash([5, 4]);
  if (hasPts) {
    traceSmoothPath(ctx, op.pts!);
    ctx.stroke();
  } else if (typeof op.w === "number" && typeof op.h === "number" && op.w > 0 && op.h > 0) {
    ctx.strokeRect(x - op.w * W * 0.5 - 5, y - op.h * H * 0.5 - 5, op.w * W + 10, op.h * H + 10);
  } else {
    const selR = Math.max(16, r * 0.65) + 6;
    ctx.beginPath();
    ctx.arc(x, y, selR, 0, Math.PI * 2);
    ctx.stroke();
  }
  ctx.setLineDash([]);
  ctx.restore();
}

/** Render all author-placed builder ops on 2D Canvas with proper layer order (underlays → walls → Y-sorted assets). */
export function renderBuilderOps2D(
  ctx: CanvasRenderingContext2D,
  preset: AtlasBase,
  ops?: SculptOp[],
  selectedId?: string | null,
  opts?: { groundOnly?: boolean; sceneCtx?: BuilderRenderContext },
) {
  if (!ops?.length) return;
  const underlays: SculptOp[] = [];
  const walls: SculptOp[] = [];
  const assets: SculptOp[] = [];

  for (const op of ops) {
    if (op.k === "blank" || op.k === "clear_zone") continue;
    if (preset === "world" && op.k !== "world_road") continue;
    if (UNDERLAY_KINDS.has(op.k) || op.a?.includes(":dec-")) underlays.push(op);
    else if (op.k === "city_wall" || op.k === "fp_wall") walls.push(op);
    else assets.push(op);
  }

  // Y-sort 3/4 buildings & trees so placed assets overlap cleanly in consistent painter's depth order
  assets.sort((a, b) => a.y - b.y);

  const sceneCtx = opts?.sceneCtx;
  const setting: WorldSetting = sceneCtx?.setting ?? "fantasy";
  for (const op of underlays) renderSingleBuilderOp2D(ctx, op, { selected: Boolean(selectedId && op.id === selectedId), sceneCtx });
  // When baking 3D ground albedo textures (groundOnly: true), skip 2D walls/trees/buildings/props because Three.js renders real 3D meshes!
  if (opts?.groundOnly) return;
  for (const op of walls) renderSingleBuilderOp2D(ctx, op, { selected: Boolean(selectedId && op.id === selectedId), sceneCtx });
  // Stamp building foundation skirts & directional doorstep aprons strictly underneath all placed buildings/props
  for (const op of assets) {
    const decal = resolveBuilderBuildingDecal(op, setting);
    if (decal) {
      drawBuildingTransitionDecals(ctx, decal.genre, decal.x, decal.y, decal.size, decal.facingDir);
    }
  }
  for (const op of assets) {
    renderSingleBuilderOp2D(ctx, op, {
      selected: Boolean(selectedId && op.id === selectedId),
      sceneCtx,
      skipDecal: true,
    });
  }
}
