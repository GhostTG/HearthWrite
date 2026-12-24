import { useState } from "react";
import { createPortal } from "react-dom";
import type { StoryManagerBoot } from "../../../../islands/story-manager/bootstrap";
import { ManagerRequestError, postManager } from "../../api";
import {
  findAtlasPack,
  normalizeAtlasEntitlements,
  type AtlasEntitlements,
} from "./atlasPacks";
import "./atlas-packs.css";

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
  const showBundle = Boolean(bundle && pack && pack.id !== "atlas-all-genres" && pack.id !== "atlas-print-lore");

  if (!pack || typeof document === "undefined") return null;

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
              {busyId === pack.id ? "Unlocking…" : `Unlock · ${pack.price_embers.toLocaleString()} EMB`}
            </button>
          </div>

          {showBundle && bundle ? (
            <div className="hw-atlas-pack-card hw-atlas-pack-card--bundle">
              <div className="hw-atlas-pack-copy">
                <div className="hw-atlas-pack-title">
                  <span>{bundle.name}</span>
                  <span className="hw-atlas-pack-tag">Save 1,000 EMB</span>
                </div>
                <p className="hw-atlas-pack-desc">{bundle.summary}</p>
              </div>
              <button
                type="button"
                className="hw-atlas-pack-cta hw-atlas-pack-cta--primary"
                disabled={busyId !== null}
                onClick={() => void purchase(bundle.id)}
              >
                {busyId === bundle.id ? "Unlocking…" : `Unlock All · ${bundle.price_embers.toLocaleString()} EMB`}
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
