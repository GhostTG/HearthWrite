import type { SocialAjaxBoot, SocialAjaxResult } from "../types/social";

/**
 * POST FormData to admin-ajax with `hw_story_nonce` (boot.nonce).
 */
export async function postAjax<T = unknown>(
  action: string,
  fields: Record<string, string | number | boolean | File | undefined | null>,
  boot: SocialAjaxBoot,
): Promise<SocialAjaxResult<T>> {
  const body = new FormData();
  body.append("action", action);
  body.append("nonce", boot.nonce);
  for (const [key, value] of Object.entries(fields)) {
    if (value === undefined || value === null) continue;
    if (value instanceof File) {
      body.append(key, value, value.name);
    } else if (typeof value === "boolean") {
      body.append(key, value ? "1" : "0");
    } else {
      body.append(key, String(value));
    }
  }

  try {
    const res = await fetch(boot.ajaxUrl, {
      method: "POST",
      credentials: "include",
      body,
    });
    const json = (await res.json().catch(() => null)) as {
      success?: boolean;
      data?: T & { message?: string };
      message?: string;
    } | null;

    if (!res.ok || !json) {
      return { ok: false, data: null, message: "Request failed." };
    }
    if (json.success === false) {
      const message =
        (json.data && typeof json.data === "object" && "message" in json.data
          ? String((json.data as { message?: string }).message || "")
          : "") ||
        json.message ||
        "Request failed.";
      return { ok: false, data: null, message };
    }
    return { ok: true, data: (json.data ?? null) as T | null };
  } catch (err) {
    console.error(err);
    return { ok: false, data: null, message: "Network error." };
  }
}
