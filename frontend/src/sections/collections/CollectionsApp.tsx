import { roomUiEnabled } from "../../lib/roomUi";
import type { CollectionsPayload, CollectionsWantToRead } from "../../types/collections";
import { CollectionsH3 } from "./h3/CollectionsH3";
import { CollectionsRoom } from "./room/CollectionsRoom";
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

/** Collections hub: H3 9c layout (default) or Room reading-chair when the Room flag is on. */
export function CollectionsApp({ payload }: CollectionsAppProps) {
  const boot = getWpCollectionsBootstrap();

  if (roomUiEnabled()) {
    return (
      <CollectionsRoom
        boot={boot}
        wantToRead={[]}
        board={{ best_story: null, popular: [] }}
        period="weekly"
        onPeriodChange={() => {}}
        shelves={payload.shelves ?? []}
        spotlight={payload.genre_spotlight}
        promos={[]}
        exploreUrl={boot.exploreUrl || "/explore/"}
        libraryUrl={boot.libraryUrl || "/library/"}
        popularUrl={boot.popularUrl || "/collections/most-popular/"}
        toast={null}
      />
    );
  }

  if (!payload.h3) {
    return <p className="hw-collections-app__status">Collections layout data is not available.</p>;
  }

  return (
    <CollectionsH3
      h3={payload.h3}
      wantToRead={normalizeWantToRead(payload.want_to_read, boot.libraryUrl || "/library/")}
    />
  );
}
