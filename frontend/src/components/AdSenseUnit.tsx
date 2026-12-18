import { useEffect, useRef, useState } from "react";

export const DEFAULT_ADSENSE_CLIENT = "ca-pub-7226725756957696";

type AdSenseWindow = Window & {
  adsbygoogle?: unknown[];
};

export type AdSenseUnitProps = {
  adClient?: string;
  adSlot: string;
  adFormat?: string;
  surface?: string;
  className?: string;
  onUnfilled?: () => void;
};

/**
 * Responsive Google AdSense <ins class="adsbygoogle"> wrapper with
 * StrictMode- and rerender-safe push lifecycle plus clean collapse when
 * Google marks the slot unfilled.
 */
export function AdSenseUnit({
  adClient = DEFAULT_ADSENSE_CLIENT,
  adSlot,
  adFormat = "auto",
  surface,
  className = "",
  onUnfilled,
}: AdSenseUnitProps) {
  const insRef = useRef<HTMLModElement | null>(null);
  const [unfilled, setUnfilled] = useState(false);

  useEffect(() => {
    const ins = insRef.current;
    if (!ins || !adSlot) return;

    const markUnfilled = () => {
      setUnfilled(true);
      onUnfilled?.();
    };

    if (ins.getAttribute("data-ad-status") === "unfilled") {
      markUnfilled();
      return;
    }

    let observer: MutationObserver | null = null;
    if (typeof MutationObserver !== "undefined") {
      observer = new MutationObserver(() => {
        const status = ins.getAttribute("data-ad-status");
        if (status === "unfilled") {
          markUnfilled();
          observer?.disconnect();
        } else if (status === "filled") {
          observer?.disconnect();
        }
      });
      observer.observe(ins, {
        attributes: true,
        attributeFilter: ["data-ad-status"],
      });
    }

    if (
      ins.dataset.hwAdsensePushed !== "1" &&
      !ins.getAttribute("data-adsbygoogle-status")
    ) {
      ins.dataset.hwAdsensePushed = "1";
      try {
        const w = window as AdSenseWindow;
        w.adsbygoogle = w.adsbygoogle || [];
        w.adsbygoogle.push({});
      } catch {
        markUnfilled();
      }
    }

    return () => {
      observer?.disconnect();
    };
  }, [adClient, adSlot, adFormat, onUnfilled]);

  if (!adSlot || unfilled) {
    return null;
  }

  return (
    <ins
      ref={insRef}
      className={["adsbygoogle", className].filter(Boolean).join(" ")}
      style={{ display: "block" }}
      data-ad-client={adClient || DEFAULT_ADSENSE_CLIENT}
      data-ad-slot={adSlot}
      data-ad-format={adFormat || "auto"}
      data-full-width-responsive="true"
      data-hw-adsense-unit={surface || undefined}
    />
  );
}
