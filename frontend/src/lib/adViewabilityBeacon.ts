import { useCallback, useEffect, useState } from "react";

export type AdBeaconOptions = {
  surface?: string;
  restUrl?: string;
};

type WpApiWindow = Window & {
  wpApiSettings?: { root?: string; nonce?: string };
};

const firedImpTokens = new Set<string>();

function resolveRestNonce(): string {
  if (typeof window === "undefined") return "";
  return ((window as WpApiWindow).wpApiSettings?.nonce || "").trim();
}

function resolveAdEndpoint(path: string, restUrl?: string): string {
  const cleanPath = path.replace(/^\/+/, "");
  let raw = (restUrl || "").trim();
  if (!raw && typeof window !== "undefined") {
    raw = ((window as WpApiWindow).wpApiSettings?.root || "").trim();
  }
  if (!raw) {
    return `/wp-json/hw/v1/${cleanPath}`;
  }
  const trimmed = raw.replace(/\/+$/, "");
  if (trimmed.endsWith("/hw/v1")) {
    return `${trimmed}/${cleanPath}`;
  }
  if (trimmed.includes("/wp-json")) {
    return `${trimmed}/hw/v1/${cleanPath}`;
  }
  return `${trimmed}/wp-json/hw/v1/${cleanPath}`;
}

/**
 * MRC-style viewability beacon hook: fires POST /wp-json/hw/v1/ads/impression
 * at most once per impToken after the element stays >=50% visible for >=1000ms.
 */
export function useAdViewabilityBeacon(
  impToken?: string,
  opts?: AdBeaconOptions,
): (node: HTMLElement | null) => void {
  const [target, setTarget] = useState<HTMLElement | null>(null);
  const surface = opts?.surface;
  const restUrl = opts?.restUrl;

  const refCallback = useCallback((node: HTMLElement | null) => {
    setTarget(node);
  }, []);

  useEffect(() => {
    if (!target || !impToken || firedImpTokens.has(impToken)) return;
    if (typeof IntersectionObserver === "undefined") return;

    let timer: ReturnType<typeof setTimeout> | null = null;
    const clearDwell = () => {
      if (timer !== null) {
        clearTimeout(timer);
        timer = null;
      }
    };

    const fire = () => {
      if (firedImpTokens.has(impToken)) return;
      firedImpTokens.add(impToken);
      const endpoint = resolveAdEndpoint("ads/impression", restUrl);
      const nonce = resolveRestNonce();
      const headers: Record<string, string> = { "Content-Type": "application/json" };
      if (nonce) {
        headers["X-WP-Nonce"] = nonce;
      }
      const payload = JSON.stringify({
        imp_token: impToken,
        ...(surface ? { surface } : {}),
      });
      try {
        fetch(endpoint, {
          method: "POST",
          credentials: "same-origin",
          keepalive: true,
          headers,
          body: payload,
        }).catch(() => {});
      } catch {
        // Ignore network errors on fire-and-forget viewability beacon.
      }
    };

    const observer = new IntersectionObserver(
      (entries) => {
        for (const entry of entries) {
          if (entry.target !== target) continue;
          if (entry.isIntersecting && entry.intersectionRatio >= 0.5) {
            if (timer === null && !firedImpTokens.has(impToken)) {
              timer = setTimeout(() => {
                timer = null;
                fire();
                observer.disconnect();
              }, 1000);
            }
          } else {
            clearDwell();
          }
        }
      },
      { threshold: [0.5] },
    );

    observer.observe(target);
    return () => {
      clearDwell();
      observer.disconnect();
    };
  }, [target, impToken, surface, restUrl]);

  return refCallback;
}

/**
 * Fire a non-blocking click beacon to POST /wp-json/hw/v1/ads/click using
 * navigator.sendBeacon with fetch(keepalive) fallback.
 */
export function fireAdClickBeacon(
  clickToken?: string,
  opts?: AdBeaconOptions,
): void {
  if (!clickToken) return;
  const endpoint = resolveAdEndpoint("ads/click", opts?.restUrl);
  const nonce = resolveRestNonce();
  const payload = JSON.stringify({
    click_token: clickToken,
    ...(opts?.surface ? { surface: opts.surface } : {}),
  });
  try {
    // sendBeacon cannot attach X-WP-Nonce; use fetch(keepalive) for authenticated sessions.
    if (!nonce && typeof navigator !== "undefined" && typeof navigator.sendBeacon === "function") {
      const blob = new Blob([payload], { type: "application/json" });
      if (navigator.sendBeacon(endpoint, blob)) {
        return;
      }
    }
    const headers: Record<string, string> = { "Content-Type": "application/json" };
    if (nonce) {
      headers["X-WP-Nonce"] = nonce;
    }
    fetch(endpoint, {
      method: "POST",
      credentials: "same-origin",
      keepalive: true,
      headers,
      body: payload,
    }).catch(() => {});
  } catch {
    // Ignore beacon delivery failures; link navigation must stay uninterrupted.
  }
}
