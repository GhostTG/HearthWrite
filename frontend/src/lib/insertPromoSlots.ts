/**
 * Controlled (non-random) promo insertion for discovery grids.
 * Placement is deterministic from rules so monetization can swap
 * frequency/section algorithms later without touching layout.
 */
import { roomVesselizeItem } from "./roomCardSlots";

export type PromoInsertRules = {
  /** Insert a promo every N organic items (after offset). Default 6. */
  every?: number;
  /** Start inserting after this many organic items. Default 2. */
  offset?: number;
  /** Maximum promos to insert. Default 3. */
  max?: number;
  /** Section key for analytics / future rule packs. */
  section?: string;
};

export type DiscoveryItem<TOrganic, TPromo> =
  | { kind: "organic"; item: TOrganic }
  | { kind: "promo"; item: TPromo; slotIndex: number };

export function insertPromoSlots<TOrganic, TPromo>(
  organics: TOrganic[],
  promos: TPromo[],
  rules: PromoInsertRules = {},
): DiscoveryItem<TOrganic, TPromo>[] {
  const every = Math.max(1, rules.every ?? 6);
  const offset = Math.max(0, rules.offset ?? 2);
  const max = Math.max(0, rules.max ?? 3);

  if (!organics.length) return [];
  if (!promos.length || max === 0) {
    return organics.map((item) => ({ kind: "organic" as const, item: roomVesselizeItem(item) }));
  }

  const out: DiscoveryItem<TOrganic, TPromo>[] = [];
  let promoCursor = 0;
  let sinceLastPromo = 0;
  let organicsSeen = 0;

  for (const organic of organics) {
    out.push({ kind: "organic", item: roomVesselizeItem(organic) });
    organicsSeen += 1;
    sinceLastPromo += 1;

    const canInsert =
      promoCursor < Math.min(max, promos.length) &&
      organicsSeen >= offset &&
      sinceLastPromo >= every;

    if (canInsert) {
      out.push({
        kind: "promo",
        item: promos[promoCursor],
        slotIndex: promoCursor,
      });
      promoCursor += 1;
      sinceLastPromo = 0;
    }
  }

  return out;
}
