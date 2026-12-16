import type { CSSProperties } from "react";
import { decode, isRealCover, spineSpec, type H3Story } from "../../sections/home/h3/h3data";
import { CoverFace } from "./shelf";

export function Spine({ s, w, h, rib = false }: { s: H3Story; w: number; h: number; rib?: boolean }) {
  const sp = spineSpec(s, w, h);
  return (
    <div className={sp.cls} style={sp.style as CSSProperties}>
      <i className="face" />
      {sp.coverless ? (
        <>
          <i className="bd" style={{ top: 14 }} />
          <i className="bd" style={{ top: 19 }} />
          <i className="bd" style={{ bottom: 16 }} />
        </>
      ) : (
        <i className="lab" />
      )}
      <b style={{ fontSize: `${sp.fs.toFixed(1)}px` }}>{sp.title}</b>
      {rib ? <span className="rib" /> : null}
    </div>
  );
}

export function ShelfSpine({
  s,
  w,
  h,
  cw,
  isOpen,
  picked = false,
  rib,
  onOpen,
  onClose,
}: {
  s: H3Story;
  w: number;
  h: number;
  cw: number;
  isOpen: boolean;
  picked?: boolean;
  rib: boolean;
  onOpen: () => void;
  onClose: () => void;
}) {
  const title = decode(s.title);
  return (
    <div
      className={`ssi${isOpen ? " open" : ""}`}
      data-picked={picked ? "" : undefined}
      style={{ ["--w" as string]: `${w}px`, ["--h" as string]: `${h}px`, ["--cw" as string]: `${cw}px` }}
      role="button"
      tabIndex={0}
      aria-expanded={isOpen}
      aria-label={title}
      onClick={(e) => {
        if (isOpen && (e.target as HTMLElement).closest(".cvf")) return;
        e.preventDefault();
        e.stopPropagation();
        onOpen();
      }}
      onKeyDown={(e) => {
        if (e.key === "Escape") {
          onClose();
          (e.currentTarget as HTMLElement).focus();
          return;
        }
        if (e.key === "Enter" || e.key === " ") {
          e.preventDefault();
          if (isOpen) window.location.href = s.url;
          else onOpen();
        }
      }}
    >
      <div className="turn">
        <div className="spf">
          <Spine s={s} w={w} h={h} rib={rib} />
        </div>
        <a className="cvf" href={s.url} tabIndex={isOpen ? 0 : -1} aria-label={`Open ${title}`}>
          {isRealCover(s.cover) ? (
            <img src={s.cover} alt="" loading="lazy" decoding="async" />
          ) : (
            <div className="cov" style={{ height: "100%" }}>
              <CoverFace s={s} w={cw} />
            </div>
          )}
          {rib ? <span className="drib" /> : null}
        </a>
      </div>
    </div>
  );
}