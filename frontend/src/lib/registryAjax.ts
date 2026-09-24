/**
 * Shared helper for calling registry REST aliases from islands.
 * Falls back to admin-ajax when restUrl is missing.
 */
export async function postRegistryAction<T = unknown>(
  action: string,
  fields: Record<string, string | number | boolean | undefined>,
  boot: {
    ajaxUrl: string;
    nonce: string;
    restUrl?: string;
    restNonce?: string;
  },
): Promise<{ ok: boolean; status: number; data: T | null }> {
  const body = new URLSearchParams();
  body.set("nonce", boot.nonce);
  for (const [key, value] of Object.entries(fields)) {
    if (value === undefined) continue;
    body.set(key, String(value));
  }

  const restBase = (boot.restUrl || "").replace(/\/?$/, "/");
  const useRest = Boolean(restBase);
  const endpoint = useRest
    ? `${restBase}hearthwrite/v1/ajax/${action}`
    : boot.ajaxUrl;

  const headers: Record<string, string> = {
    "Content-Type": "application/x-www-form-urlencoded",
  };
  if (useRest && boot.restNonce) {
    headers["X-WP-Nonce"] = boot.restNonce;
  }
  if (!useRest) {
    body.set("action", action);
  }

  const res = await fetch(endpoint, {
    method: "POST",
    credentials: "include",
    headers,
    body,
  });
  const data = (await res.json().catch(() => null)) as T | null;
  return { ok: res.ok, status: res.status, data };
}
