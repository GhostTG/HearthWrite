/** Explore stories REST base (chapter opening / preview payloads). */
export function storiesPreviewUrl(restUrl?: string): string {
  const base = String(restUrl || "/wp-json/").replace(/\/?$/, "/");
  return `${base}hw/v1/explore/stories`;
}
