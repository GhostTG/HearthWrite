/** Split shelf items into Studio-style rows. */
export function chunkShelfItems<T>(items: T[], perRow: number): T[][] {
  const size = Math.max(1, perRow);
  const out: T[][] = [];
  for (let i = 0; i < items.length; i += size) {
    out.push(items.slice(i, i + size));
  }
  return out;
}

export function booksPerShelf(width: number, _size: "default" | "featured" = "default"): number {
  // Phone: keep every book on one swipeable shelf (CSS centers one at a time).
  if (width < 640) return 999;
  if (width < 980) return 4;
  if (width < 1280) return 5;
  return 6;
}
