import type { CSSProperties } from "react";
import { validHexColor } from "../../sections/story-manager/views/atlas/atlasMeasure";
import { PinGlyph } from "../../sections/story-manager/views/atlas/atlasSurfaceShared";
import { pinIconOf, swatchOf } from "../../sections/story-manager/views/mapMarkers";
import type { ReaderAtlasMap, ReaderAtlasMarker } from "./readerAtlasTypes";

export function ReaderAtlasDetail({
  marker,
  portalMap,
  onEnterSubmap,
  onClose,
}: {
  marker: ReaderAtlasMarker;
  portalMap: ReaderAtlasMap | null;
  onEnterSubmap: (mapId: number) => void;
  onClose: () => void;
}) {
  return (
    <aside className="hw-ra-detail" aria-label="Location details">
      <div className="hw-ra-detail-head">
        <span
          className={`hw-ra-detail-badge sw-${swatchOf(marker.attrs?.swatch)}`}
          style={
            validHexColor(marker.attrs?.color)
              ? ({ "--atlas-swatch": validHexColor(marker.attrs?.color) } as CSSProperties)
              : undefined
          }
          aria-hidden="true"
        >
          <PinGlyph icon={pinIconOf(marker.attrs?.icon)} />
        </span>
        <h3 className="hw-ra-detail-title">
          {marker.location?.name || marker.name}
        </h3>
        <button
          type="button"
          className="hw-ra-detail-close"
          aria-label="Close details"
          onClick={onClose}
        >
          ×
        </button>
      </div>

      {marker.location?.summary || marker.summary ? (
        <p className="hw-ra-detail-summary">{marker.location?.summary || marker.summary}</p>
      ) : null}

      {portalMap ? (
        <button
          type="button"
          className="hw-ra-portal-btn"
          onClick={() => onEnterSubmap(portalMap.id)}
        >
          Enter {portalMap.name} →
        </button>
      ) : null}

      {marker.chapters.length > 0 ? (
        <div className="hw-ra-detail-chapters">
          <span className="hw-ra-detail-subhead">Chapters</span>
          <ul className="hw-ra-chapter-list">
            {marker.chapters.map((ch) => (
              <li key={ch.id}>
                <a className="hw-ra-chapter-link" href={ch.url}>
                  <span className="hw-ra-chapter-num">Ch. {ch.order}</span>
                  <span className="hw-ra-chapter-title">{ch.title}</span>
                </a>
              </li>
            ))}
          </ul>
        </div>
      ) : null}
    </aside>
  );
}
