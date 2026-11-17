/**
 * HearthWrite progress rounding — the ONE rule for every displayed percentage.
 *
 * Rule: floor, clamped to 0..100.
 *   - A percentage is never rounded up, so the UI never overstates progress
 *     (99.6% reads 99%; 100% appears only when the reader is truly done).
 *   - A tiny epsilon (1e-6) absorbs float noise, so e.g. 2/27*27*... style
 *     arithmetic that lands on 6.9999999 still reads 7.
 *
 * Mirrored exactly in PHP by PHP/HearthWriteProgress.php (hw_progress_pct /
 * hw_progress_book_pct) for server-rendered values. Keep the two in sync.
 *
 * window.HWProgress.pct(value)                  -> int 0..100
 * window.HWProgress.bookPct(ord, total, frac)   -> int 0..100
 *     book % = ((ord - 1) + frac) / total * 100, ord is 1-based, frac 0..1
 * window.HWProgress.text(value)                 -> "NN%"
 */
(function () {
  'use strict';

  var EPS = 1e-6;

  function pct(value) {
    var n = Number(value);
    if (!isFinite(n) || n <= 0) return 0;
    if (n >= 100) return 100;
    return Math.min(100, Math.max(0, Math.floor(n + EPS)));
  }

  function bookPct(ord, total, frac) {
    var t = Number(total);
    if (!isFinite(t) || t <= 0) return 0;
    var o = Math.max(1, Number(ord) || 1);
    var f = Math.min(1, Math.max(0, Number(frac) || 0));
    return pct(((o - 1) + f) / t * 100);
  }

  function text(value) {
    return String(pct(value)) + '%';
  }

  window.HWProgress = { rule: 'floor', pct: pct, bookPct: bookPct, text: text };
})();
