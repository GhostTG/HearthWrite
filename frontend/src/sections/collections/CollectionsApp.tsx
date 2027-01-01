import type { CollectionsPayload, CollectionsWantToRead } from "../../types/collections";
import { CollectionsH3 } from "./h3/CollectionsH3";
import { getWpCollectionsBootstrap } from "../../islands/collections/bootstrap";

type CollectionsAppProps = {
  payload: CollectionsPayload;
};

function normalizeWantToRead(
  wtr: CollectionsPayload["want_to_read"],
  libraryUrl: string,
): CollectionsWantToRead | null | undefined {
  if (wtr === null) return null;
  if (wtr === undefined) return undefined;
  if (Array.isArray(wtr)) {
    return {
      count: wtr.length,
      items: wtr,
      ids: wtr.map((c) => c.id).filter((id) => id > 0),
      view_all_url: `${libraryUrl.replace(/\?.*$/, "").replace(/\/?$/, "/")}?shelf=want_to_read`,
    };
  }
  return wtr;
}

/** Collections hub — clay H3 (Batch 2). Room reading-chair path removed. */
export function CollectionsApp({ payload }: CollectionsAppProps) {
  const boot = getWpCollectionsBootstrap();

  if (!payload.h3) {
    return <p className="hw-collections-app__status">Collections layout data is not available.</p>;
  }

  return (
    <CollectionsH3
      h3={payload.h3}
      wantToRead={normalizeWantToRead(payload.want_to_read, boot.libraryUrl || "/library/")}
      activeRecList={payload.active_rec_list ?? null}
      publicRecLists={payload.public_rec_lists ?? []}
      promos={payload.promos ?? []}
      promoRules={payload.promo_rules}
      becauseYouRead={payload.because_you_read ?? null}
    />
  );
}
