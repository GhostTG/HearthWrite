export const TAG_CATEGORY_ORDER = [
  "trope",
  "setting",
  "protagonist",
  "theme",
  "tone",
  "narrative_style",
  "content_flag",
  "mechanic",
] as const;

export const CONTENT_FLAG = "content_flag";
export const TAG_CHIP_CAP = 14;

export function toggleInList(list: string[] | undefined, value: string): string[] {
  const current = list ?? [];
  return current.includes(value) ? current.filter((v) => v !== value) : [...current, value];
}

export function cycleTri(
  included: string[],
  excluded: string[],
  slug: string,
): { included: string[]; excluded: string[] } {
  if (included.includes(slug)) {
    return {
      included: included.filter((v) => v !== slug),
      excluded: [...excluded.filter((v) => v !== slug), slug],
    };
  }
  if (excluded.includes(slug)) {
    return { included, excluded: excluded.filter((v) => v !== slug) };
  }
  return { included: [...included, slug], excluded: excluded.filter((v) => v !== slug) };
}
