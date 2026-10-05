/**
 * Stroke icon path markup — keep names aligned with PHP `hw_icon()`.
 * Values are inner SVG markup (one or more path/circle/rect elements).
 */
export const STROKE_ICONS = {
  chevron: '<path d="m10 6 6 6-6 6"/>',
  "chevron-up": '<path d="m6 14 6-6 6 6"/>',
  "chevron-down": '<path d="m6 10 6 6 6-6"/>',
  "chevron-left": '<path d="m14 6-6 6 6 6"/>',
  "chevron-right": '<path d="m10 6 6 6-6 6"/>',
  "arrow-up": '<path d="M12 19V5"/><path d="m6 11 6-6 6 6"/>',
  "arrow-down": '<path d="M12 5v14"/><path d="m6 13 6 6 6-6"/>',
  "arrow-left": '<path d="M19 12H5"/><path d="m11 6-6 6 6 6"/>',
  "arrow-right": '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
  send: '<path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4z"/>',
  reply: '<path d="M9 17H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v3"/><path d="m15 15 4 4-4 4"/><path d="M19 19H11"/>',
  more: '<path d="M12 5h.01M12 12h.01M12 19h.01"/>',
  close: '<path d="m6 6 12 12M18 6 6 18"/>',
  check: '<path d="m5 12 5 5L19 7"/>',
  heart: '<path d="M20.8 5.2a5 5 0 0 0-7.1 0L12 6.9l-1.7-1.7a5 5 0 0 0-7.1 7.1L12 21l8.8-8.7a5 5 0 0 0 0-7.1z"/>',
  bookmark: '<path d="M6.2 3.5h11.6v17L12 16.7l-5.8 3.8z"/>',
  flag: '<path d="M6 21V4"/><path d="M6 4c4-2 7 2 12 0v10c-5 2-8-2-12 0"/>',
  trash: '<path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 14h10l1-14"/><path d="M10 11v6M14 11v6"/>',
  delete: '<path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 14h10l1-14"/><path d="M10 11v6M14 11v6"/>',
  search: '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 5 5"/>',
  bell: '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
  clock:
    '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
  target:
    '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="2"/>',
  flameLine:
    '<path d="M12 3.5c2.4 3.2 3.6 5.6 3.6 8.1 0 2.1-1.2 3.8-3 4.7.5-.7.8-1.6.8-2.6 0-2.6-2.2-4.1-2.2-4.1S8.8 11 8.8 13.8c0 2.1 1.5 3.8 3.4 4.1-2.9.3-5.2-1.9-5.2-5 0-3.6 5-9.4 5-9.4z"/><path d="M9.8 19.4h4.4"/>',
  people:
    '<path d="M16.5 20.5v-1.4a4.5 4.5 0 0 0-4.5-4.5H6.5A4.5 4.5 0 0 0 2 19.1v1.4"/><circle cx="9.2" cy="7.4" r="4"/><path d="M22 20.5v-1.2a4.2 4.2 0 0 0-3.2-4"/><path d="M16.4 3.7a4 4 0 0 1 0 7.4"/>',
  envelope: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 7 9-7"/>',
  mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 7 9-7"/>',
  user: '<circle cx="12" cy="8" r="4"/><path d="M4.5 21a7.5 7.5 0 0 1 15 0"/>',
  upvote: '<path d="m6 14 6-6 6 6"/>',
  downvote: '<path d="m6 10 6 6 6-6"/>',
  back: '<path d="M19 12H5"/><path d="m11 6-6 6 6 6"/>',
} as const;

export const FILL_ICONS = {
  flame:
    "M12 2s4 4.2 4 8.2c0 2.4-1.4 4.4-3.4 5.4.6-.8 1-1.8 1-2.9 0-3.2-2.6-4.8-2.6-4.8S8 10.2 8 13.4c0 2.4 1.8 4.4 4 4.6-3.4.4-6-2.2-6-5.8C6 7.4 12 2 12 2z",
} as const;

export type StrokeIconName = keyof typeof STROKE_ICONS;
export type FillIconName = keyof typeof FILL_ICONS;
export type IconName = StrokeIconName | FillIconName;
