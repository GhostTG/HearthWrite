export function blur2D(src: Float32Array, cols: number, rows: number, radius: number): Float32Array {
  const tmp = new Float32Array(src.length);
  const out = new Float32Array(src.length);
  const span = radius * 2 + 1;
  // Horizontal pass
  for (let j = 0; j < rows; j++) {
    const rowOff = j * cols;
    let sum = 0;
    for (let i = -radius; i <= radius; i++) {
      sum += src[rowOff + Math.max(0, Math.min(cols - 1, i))];
    }
    for (let i = 0; i < cols; i++) {
      tmp[rowOff + i] = sum / span;
      const addIdx = Math.min(cols - 1, i + radius + 1);
      const subIdx = Math.max(0, i - radius);
      sum += src[rowOff + addIdx] - src[rowOff + subIdx];
    }
  }
  // Vertical pass
  for (let i = 0; i < cols; i++) {
    let sum = 0;
    for (let j = -radius; j <= radius; j++) {
      sum += tmp[Math.max(0, Math.min(rows - 1, j)) * cols + i];
    }
    for (let j = 0; j < rows; j++) {
      out[j * cols + i] = sum / span;
      const addIdx = Math.min(rows - 1, j + radius + 1);
      const subIdx = Math.max(0, j - radius);
      sum += tmp[addIdx * cols + i] - tmp[subIdx * cols + i];
    }
  }
  return out;
}

export function classifyBiome(h: number, temp: number, moist: number): number {
  if (h > 0.78) return 1; // Alpine Peaks & Snow (strictly top ~7%!)
  if (temp < 0.14) return 0; // Polar Glacier
  if (temp < 0.27) return 2; // Tundra
  if (h < 0.055 && moist > 0.65 && temp > 0.34) return 10; // Coastal Wetland
  if (temp < 0.44) {
    return moist > 0.38 ? 3 : 2; // Boreal Taiga vs cold steppe
  }
  if (temp < 0.67) {
    if (moist > 0.66) return 5; // Temperate Rainforest
    if (moist > 0.44) return 4; // Temperate Deciduous Forest
    if (moist > 0.27) return 6; // Fertile Plains / Grassland
    if (moist > 0.16) return 7; // Steppe
    return 8; // Arid Badlands
  }
  if (moist > 0.64) return 5; // Tropical Rainforest
  if (moist > 0.45) return 4; // Seasonal Woodland
  if (moist > 0.3) return 7; // Savanna
  if (moist > 0.18) return 8; // Arid Scrub
  return 9; // Sand Desert / Erg
}
