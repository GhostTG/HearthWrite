import { useState } from "react";
import { createPortal } from "react-dom";
import type { StoryManagerBoot } from "../../../../islands/story-manager/bootstrap";
import { ManagerRequestError, postManager } from "../../api";
import {
  findAtlasPack,
  normalizeAtlasEntitlements,
  type AtlasEntitlements,
  type AtlasPack,
} from "./atlasPacks";
import "./atlas-packs.css";

const DEFAULT_BUNDLE_INCLUDES = [
  "atlas-scifi",
  "atlas-contemporary",
  "atlas-historical",
  "atlas-post-apoc",
  "atlas-dungeon",
] as const;

type ServerProratedPack = AtlasPack & {
  prorated_price?: number;
  original_price_embers?: number;
  savings_embers?: number;
};

export interface AtlasBundlePricing {
  finalPrice: number;
  unownedCount: number;
  ownedCount: number;
  savings: number;
  isProrated: boolean;
}

/**
 * Computes prorated `atlas-all-genres` bundle price matching server proration
 * (450 EMB per unowned included pack, capped at 1,500 EMB), preferring exact
 * server-supplied prorated pricing when present on the pack payload.
 */
// eslint-disable-next-line react-refresh/only-export-components
export function computeAtlasBundlePricing(
  bundle: AtlasPack,
  entitlements: AtlasEntitlements,
): AtlasBundlePricing {
  const raw = bundle as ServerProratedPack;
  const included = bundle.includes?.length ? bundle.includes : [...DEFAULT_BUNDLE_INCLUDES];
  const ownedSet = new Set(entitlements.ownedPackIds);
  const unownedIds = included.filter((id) => !ownedSet.has(id));
  const unownedCount = unownedIds.length;
  const ownedCount = included.length - unownedCount;
  const unownedRetail = unownedIds.reduce(
    (sum, id) => sum + (findAtlasPack(entitlements, id)?.price_embers ?? 500),
    0,
  );
  const fullBundlePrice = raw.original_price_embers ?? 1500;
  const formulaPrice = Math.min(fullBundlePrice, unownedCount * 450);
  const hasServerProrated =
    typeof raw.prorated_price === "number" ||
    (ownedCount > 0 && bundle.price_embers < fullBundlePrice);
  const finalPrice = unownedCount === 0
    ? 0
    : hasServerProrated
      ? Math.max(0, typeof raw.prorated_price === "number" ? raw.prorated_price : bundle.price_embers)
      : formulaPrice;
  const savings = typeof raw.savings_embers === "number"
    ? Math.max(0, raw.savings_embers)
    : Math.max(0, unownedRetail - finalPrice);
  return {
    finalPrice,
    unownedCount,
    ownedCount,
    savings,
    isProrated: ownedCount > 0 && finalPrice < fullBundlePrice,
  };
}

type AtlasPackModalProps = {
  boot: StoryManagerBoot;
  entitlements: AtlasEntitlements;
  packId: string;
  onUnlocked: (nextEntitlements: AtlasEntitlements, unlockedPackId: string) => void;
  onClose: () => void;
};

export function AtlasPackModal({
  boot,
  entitlements,
  packId,
  onUnlocked,
  onClose,
}: AtlasPackModalProps) {
  const [busyId, setBusyId] = useState<string | null>(null);
  const [error, setError] = useState<string>("");
  const [shortfall, setShortfall] = useState(false);

  const pack = findAtlasPack(entitlements, packId);
  const bundle = findAtlasPack(entitlements, "atlas-all-genres");
  const bundlePricing = bundle ? computeAtlasBundlePricing(bundle, entitlements) : null;
  const showBundle = Boolean(
    bundle &&
    bundlePricing &&
    bundlePricing.unownedCount > 0 &&
    pack &&
    pack.id !== "atlas-all-genres" &&
    pack.id !== "atlas-print-lore",
  );

  if (!pack || typeof document === "undefined") return null;

  const packDisplayPrice =
    pack.id === "atlas-all-genres" && bundlePricing
      ? bundlePricing.finalPrice
      : pack.price_embers;

  async function purchase(targetPackId: string) {
    if (busyId) return;
    setBusyId(targetPackId);
    setError("");
    setShortfall(false);
    try {
      const res = await postManager(boot, "hw_story_manager_atlas_pack_purchase", {
        pack_id: targetPackId,
      });
      const next = normalizeAtlasEntitlements(res.atlasEntitlements as Partial<AtlasEntitlements> | undefined);
      onUnlocked(next, targetPackId);
    } catch (err) {
      if (err instanceof ManagerRequestError && err.code === "insufficient_embers") {
        setShortfall(true);
        setError(err.message);
      } else {
        setError(err instanceof Error ? err.message : "Could not unlock this Atlas pack.");
      }
    } finally {
      setBusyId(null);
    }
  }

  return createPortal(
    <div
      className="hw-atlas-pack-backdrop"
      role="dialog"
      aria-modal="true"
      aria-labelledby="hw-atlas-pack-modal-title"
      onClick={(e) => {
        if (e.target === e.currentTarget && !busyId) onClose();
      }}
    >
      <div className="hw-atlas-pack-modal">
        <div className="hw-atlas-pack-head">
          <h3 id="hw-atlas-pack-modal-title">Unlock {pack.name}</h3>
          <span className="hw-atlas-pack-balance">
            {entitlements.embersBalance.toLocaleString()} EMB
          </span>
        </div>

        <div className="hw-atlas-pack-options">
          <div className="hw-atlas-pack-card">
            <div className="hw-atlas-pack-copy">
              <div className="hw-atlas-pack-title">
                <span>{pack.name}</span>
                <span className="hw-atlas-pack-tag">Permanent</span>
              </div>
              <p className="hw-atlas-pack-desc">{pack.summary}</p>
            </div>
            <button
              type="button"
              className="hw-atlas-pack-cta hw-atlas-pack-cta--primary"
              disabled={busyId !== null}
              onClick={() => void purchase(pack.id)}
            >
              {busyId === pack.id ? "Unlocking…" : `Unlock · ${packDisplayPrice.toLocaleString()} EMB`}
            </button>
          </div>

          {showBundle && bundle && bundlePricing ? (
            <div className="hw-atlas-pack-card hw-atlas-pack-card--bundle">
              <div className="hw-atlas-pack-copy">
                <div className="hw-atlas-pack-title">
                  <span>{bundle.name}</span>
                  {bundlePricing.savings > 0 ? (
                    <span className="hw-atlas-pack-tag">
                      Save {bundlePricing.savings.toLocaleString()} EMB
                    </span>
                  ) : null}
                </div>
                <p className="hw-atlas-pack-desc">
                  {bundlePricing.ownedCount > 0
                    ? `Unlocks your remaining ${bundlePricing.unownedCount} ${bundlePricing.unownedCount === 1 ? "pack" : "packs"} permanently (${bundlePricing.ownedCount} already owned).`
                    : bundle.summary}
                </p>
              </div>
              <button
                type="button"
                className="hw-atlas-pack-cta hw-atlas-pack-cta--primary"
                disabled={busyId !== null}
                onClick={() => void purchase(bundle.id)}
              >
                {busyId === bundle.id
                  ? "Unlocking…"
                  : `${bundlePricing.ownedCount > 0 ? "Complete Bundle" : "Unlock All"} · ${bundlePricing.finalPrice.toLocaleString()} EMB`}
              </button>
            </div>
          ) : null}

          <div className="hw-atlas-pack-card hw-atlas-pack-card--premium">
            <div className="hw-atlas-pack-copy">
              <div className="hw-atlas-pack-title">
                <span>Author Premium</span>
                <span className="hw-atlas-pack-tag">$9.99 / mo</span>
              </div>
              <p className="hw-atlas-pack-desc">
                Includes every Atlas Expansion Pack, 4K print exports, 300 EMB/mo Studio Credit, and Reader Premium.
              </p>
            </div>
            <a
              className="hw-atlas-pack-cta hw-atlas-pack-cta--secondary"
              href={entitlements.premiumUrl}
            >
              View Plans
            </a>
          </div>
        </div>

        {error ? (
          <p className="hw-atlas-pack-error" role="alert">
            <span>{error}</span>
            {shortfall ? (
              <a className="hw-atlas-pack-link" href={entitlements.walletUrl}>
                Top up Embers →
              </a>
            ) : null}
          </p>
        ) : null}

        <div className="hw-atlas-pack-foot">
          <a className="hw-atlas-pack-link" href={entitlements.walletUrl}>
            Open Embers Wallet
          </a>
          <button
            type="button"
            className="hw-atlas-pack-cta hw-atlas-pack-cta--secondary"
            disabled={busyId !== null}
            onClick={onClose}
          >
            Close
          </button>
        </div>
      </div>
    </div>,
    document.body,
  );
}
