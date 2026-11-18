/** HTML-string pieces for the hero carousel (lib.py IC icons + the G3 plank). */
export const ICON = {
  arrow: '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"/></svg>',
  book: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><path d="M12 6c-2-1.4-4.6-2-8-2v13c3.4 0 6 .6 8 2 2-1.4 4.6-2 8-2V4c-3.4 0-6 .6-8 2z"/><path d="M12 6v13"/></svg>',
};

export function plankHtml(l: number, lx: string): string {
  return `<div class="plank" aria-hidden="true" style="--l:${l};--lx:${lx}"><div class="top"></div><div class="lip"></div></div>`;
}

