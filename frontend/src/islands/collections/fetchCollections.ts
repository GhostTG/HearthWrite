import type { PromoCardDTO } from "../../components/PromoCard";
import type { PromoInsertRules } from "../../lib/insertPromoSlots";
import type { CollectionsPayload } from "../../types/collections";

function normalizePromo(promo: Record<string, unknown>): PromoCardDTO {
  const raw = promo as PromoCardDTO & {
    cta_label?: string;
    sponsor_label?: string;
    ad_slot?: string;
    ad_html?: string;
    network_unit?: string;
  };
  return {
    ...raw,
    id: String(raw.id ?? ""),
    title: String(raw.title ?? ""),
    url: String(raw.url ?? "#"),
    ctaLabel: raw.ctaLabel ?? raw.cta_label,
    sponsorLabel: raw.sponsorLabel ?? raw.sponsor_label,
    adSlot: raw.adSlot ?? raw.ad_slot,
    adHtml: raw.adHtml ?? raw.ad_html,
    networkUnit: raw.networkUnit ?? raw.network_unit,
  };
}

export async function fetchCollectionsPayload(
  url: string,
  restNonce?: string,
): Promise<CollectionsPayload> {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (restNonce) {
    headers["X-WP-Nonce"] = restNonce;
  }
  const res = await fetch(url, {
    credentials: "include",
    headers,
  });
  if (!res.ok) {
    throw new Error(`collections payload ${res.status}`);
  }
  const data = (await res.json()) as CollectionsPayload & {
    promos?: Record<string, unknown>[];
    promo_rules?: PromoInsertRules;
  };
  data.promos = (data.promos || []).map((promo) => normalizePromo(promo));
  return data as CollectionsPayload;
}
