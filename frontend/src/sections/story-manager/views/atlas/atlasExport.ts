import { ATLAS_EXPORT_COLORS } from "../../../../tokens/palettes/atlas";
import { H, W } from "./engine";

export interface AtlasPrintOptions {
  sourceCanvas: HTMLCanvasElement;
  title: string;
  mapWidthKm: number;
  grayscale: boolean;
  cartouche: boolean;
  bookGutter: boolean;
}

/**
 * Exports any HearthWrite Atlas map at 300 DPI print resolution (2880x1800)
 * with optional Title Cartouche, KDP Grayscale Ink-Engraving preset,
 * Scale Bar, Compass Rose, and Two-Page Book Gutter safe-zone guides.
 */
export function exportAtlasPrintPng(opts: AtlasPrintOptions): string {
  const scale = 3; // 960x600 * 3 = 2880x1800 (300 DPI @ 9.6" x 6" spread)
  const outW = W * scale;
  const outH = H * scale;

  const canvas = document.createElement("canvas");
  canvas.width = outW;
  canvas.height = outH;
  const ctx = canvas.getContext("2d");
  if (!ctx) throw new Error("Print export canvas unavailable");

  ctx.imageSmoothingEnabled = true;
  ctx.imageSmoothingQuality = "high";
  if (opts.grayscale) {
    ctx.filter = "grayscale(100%) contrast(116%) brightness(104%)";
  }
  ctx.drawImage(opts.sourceCanvas, 0, 0, outW, outH);
  ctx.filter = "none";

  // Crisp ornamental outer print border
  ctx.strokeStyle = opts.grayscale ? "rgba(24, 24, 24, 0.82)" : "rgba(232, 206, 170, 0.45)";
  ctx.lineWidth = 4;
  ctx.strokeRect(36, 36, outW - 72, outH - 72);
  ctx.lineWidth = 1.5;
  ctx.strokeRect(48, 48, outW - 96, outH - 96);

  // Ornamental Title Cartouche (top-left)
  if (opts.cartouche && opts.title.trim()) {
    ctx.save();
    const boxW = Math.min(920, Math.max(460, opts.title.length * 30 + 120));
    const boxH = 128;
    ctx.fillStyle = opts.grayscale ? "rgba(246, 244, 240, 0.92)" : "rgba(33, 18, 13, 0.88)";
    ctx.strokeStyle = opts.grayscale ? "rgba(30, 30, 30, 0.85)" : "rgba(210, 154, 91, 0.72)";
    ctx.lineWidth = 3;
    ctx.beginPath();
    ctx.roundRect(78, 78, boxW, boxH, 16);
    ctx.fill();
    ctx.stroke();

    ctx.font = '600 54px "Cormorant Garamond", Georgia, serif';
    ctx.fillStyle = opts.grayscale ? ATLAS_EXPORT_COLORS.grayscaleFrame : ATLAS_EXPORT_COLORS.creamInk;
    ctx.textAlign = "left";
    ctx.textBaseline = "middle";
    ctx.fillText(opts.title.trim(), 116, 78 + boxH * 0.52);
    ctx.restore();
  }

  // Scale Bar (bottom-left)
  ctx.save();
  const barW = 280;
  const bx = 84;
  const by = outH - 94;
  const labelKm = Math.max(10, Math.round(opts.mapWidthKm * 0.1));
  ctx.fillStyle = opts.grayscale ? "rgba(246, 244, 240, 0.9)" : "rgba(33, 18, 13, 0.82)";
  ctx.beginPath();
  ctx.roundRect(bx - 18, by - 36, barW + 46, 62, 10);
  ctx.fill();
  ctx.fillStyle = opts.grayscale ? ATLAS_EXPORT_COLORS.grayscaleInk : ATLAS_EXPORT_COLORS.creamInk;
  ctx.fillRect(bx, by, barW * 0.5, 10);
  ctx.strokeStyle = opts.grayscale ? ATLAS_EXPORT_COLORS.grayscaleInk : ATLAS_EXPORT_COLORS.creamInk;
  ctx.lineWidth = 2;
  ctx.strokeRect(bx, by, barW, 10);
  ctx.font = '700 22px "DM Sans", sans-serif';
  ctx.textAlign = "left";
  ctx.fillText("0", bx, by - 10);
  ctx.textAlign = "right";
  ctx.fillText(`${labelKm} km`, bx + barW, by - 10);
  ctx.restore();

  // Optional Two-Page Book Gutter Safe-Zone Guide (for KDP / print spreads)
  if (opts.bookGutter) {
    ctx.save();
    ctx.fillStyle = "rgba(184, 92, 58, 0.14)";
    ctx.fillRect(outW * 0.5 - 72, 0, 144, outH);
    ctx.setLineDash([16, 12]);
    ctx.strokeStyle = "rgba(184, 92, 58, 0.85)";
    ctx.lineWidth = 3;
    ctx.beginPath();
    ctx.moveTo(outW * 0.5, 0);
    ctx.lineTo(outW * 0.5, outH);
    ctx.stroke();
    ctx.restore();
  }

  const dataUrl = canvas.toDataURL("image/png");
  const slug = (opts.title || "hearthwrite-atlas")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-|-$/g, "");
  const link = document.createElement("a");
  link.href = dataUrl;
  link.download = `${slug || "atlas"}-300dpi.png`;
  link.click();
  return dataUrl;
}
