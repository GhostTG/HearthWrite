import type { SpineDetailDTO, SpineIndexPayload } from "../types/spine";

export async function fetchSpineIndex(url: string, restNonce?: string): Promise<SpineIndexPayload> {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (restNonce) {
    headers["X-WP-Nonce"] = restNonce;
  }
  const res = await fetch(url, { credentials: "include", headers });
  if (!res.ok) {
    throw new Error(`spine index ${res.status}`);
  }
  const data = (await res.json()) as SpineIndexPayload;
  return {
    items: Array.isArray(data.items) ? data.items : [],
    count: typeof data.count === "number" ? data.count : 0,
    generated_at: String(data.generated_at || ""),
  };
}

export async function fetchSpineDetail(
  baseUrl: string,
  id: number,
  restNonce?: string,
): Promise<SpineDetailDTO> {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (restNonce) {
    headers["X-WP-Nonce"] = restNonce;
  }
  const url = `${baseUrl.replace(/\/?$/, "/")}${id}`;
  const res = await fetch(url, { credentials: "include", headers });
  if (!res.ok) {
    throw new Error(`spine detail ${res.status}`);
  }
  return (await res.json()) as SpineDetailDTO;
}
