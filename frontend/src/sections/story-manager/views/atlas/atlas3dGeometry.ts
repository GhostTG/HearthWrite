/**
 * Multi-pass separable smoothing for 3D terrain displacement so raw high-frequency
 * erosion/ridge noise becomes majestic, natural, unwarped 3D relief with gentle
 * coastal rises and smooth mountain slopes (zero vertical needles or cliff-warping).
 */
export function smoothTerrainHeights(heights: Float32Array, cols: number, rows: number, passes = 5): Float32Array {
  const src = new Float32Array(heights.length);
  // Clamp & soften raw heights while keeping water strictly <= 0
  for (let i = 0; i < heights.length; i++) {
    const h = heights[i];
    src[i] = h <= 0 ? Math.max(-0.25, h) : Math.min(1.0, h);
  }
  const tmp = new Float32Array(heights.length);

  for (let p = 0; p < passes; p++) {
    // Horizontal pass (5-tap Gaussian [1, 4, 6, 4, 1] / 16)
    for (let r = 0; r < rows; r++) {
      const rowOff = r * cols;
      for (let c = 0; c < cols; c++) {
        const c0 = Math.max(0, c - 2);
        const c1 = Math.max(0, c - 1);
        const c3 = Math.min(cols - 1, c + 1);
        const c4 = Math.min(cols - 1, c + 2);
        tmp[rowOff + c] =
          (src[rowOff + c0] + src[rowOff + c1] * 4 + src[rowOff + c] * 6 + src[rowOff + c3] * 4 + src[rowOff + c4]) / 16;
      }
    }
    // Vertical pass
    for (let r = 0; r < rows; r++) {
      const r0 = Math.max(0, r - 2) * cols;
      const r1 = Math.max(0, r - 1) * cols;
      const r2 = r * cols;
      const r3 = Math.min(rows - 1, r + 1) * cols;
      const r4 = Math.min(rows - 1, r + 2) * cols;
      for (let c = 0; c < cols; c++) {
        const v = (tmp[r0 + c] + tmp[r1 + c] * 4 + tmp[r2 + c] * 6 + tmp[r3 + c] * 4 + tmp[r4 + c]) / 16;
        // Keep original ocean pixels flat at sea level so coastlines stay razor-sharp
        src[r2 + c] = heights[r2 + c] <= 0 ? Math.min(0, v) : Math.max(0.003, v);
      }
    }
  }
  return src;
}
