import type { PromoCardDTO } from "../../components/PromoCard";
import type { PromoInsertRules } from "../../lib/insertPromoSlots";
import type { CollectionsPayload } from "../../types/collections";

function normalizePromo(promo: Record<string, unknown>): PromoCardDTO {
  const raw = promo as PromoCardDTO & {
    cta_label?: string;
    sponsor_label?: string;
    ad_client?: string;
    ad_slot?: string;
    ad_format?: string;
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
    adClient: raw.adClient ?? raw.ad_client,
    adSlot: raw.adSlot ?? raw.ad_slot,
    adFormat: raw.adFormat ?? raw.ad_format,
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
  let targetUrl = url;
  if (typeof window !== "undefined" && window.location.search) {
    const recParam = new URLSearchParams(window.location.search).get("rec_list");
    if (recParam && /^\d+$/.test(recParam)) {
      const sep = targetUrl.includes("?") ? "&" : "?";
      targetUrl = `${targetUrl}${sep}rec_list=${encodeURIComponent(recParam)}`;
    }
  }
  const res = await fetch(targetUrl, {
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
