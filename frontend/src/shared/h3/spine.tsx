import { useEffect, useRef, useState, type CSSProperties } from "react";
import { createPortal } from "react-dom";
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
  const author = decode(s.author || "");
  const genre = decode(s.genre || "");
  const wrapRef = useRef<HTMLDivElement>(null);
  const [tipPos, setTipPos] = useState<{ x: number; y: number } | null>(null);

  const showTip = () => {
    if (isOpen || !wrapRef.current || typeof window === "undefined") return;
    if (window.matchMedia("(hover: none)").matches) return;
    const rect = wrapRef.current.getBoundingClientRect();
    const x = Math.max(128, Math.min(window.innerWidth - 128, rect.left + rect.width / 2));
    const y = Math.max(72, rect.top - 10);
    setTipPos({ x, y });
  };
  const hideTip = () => setTipPos(null);

  useEffect(() => {
    if (!tipPos) return;
    const onScroll = () => setTipPos(null);
    window.addEventListener("scroll", onScroll, { passive: true, capture: true });
    return () => window.removeEventListener("scroll", onScroll, true);
  }, [tipPos]);

  const metaParts: string[] = [];
  if (genre) metaParts.push(genre);
  if (typeof s.chapters === "number" && s.chapters > 0) {
    metaParts.push(`${s.chapters} ch`);
  }
  if (typeof s.rating === "number" && s.rating > 0) {
    metaParts.push(`★ ${s.rating.toFixed(1)}`);
  }

  return (
    <div
      ref={wrapRef}
      className={`ssi${isOpen ? " open" : ""}`}
      data-picked={picked ? "" : undefined}
      style={{ ["--w" as string]: `${w}px`, ["--h" as string]: `${h}px`, ["--cw" as string]: `${cw}px` }}
      role="button"
      tabIndex={0}
      aria-expanded={isOpen}
      aria-label={title}
      title={title}
      onMouseEnter={showTip}
      onMouseLeave={hideTip}
      onFocus={showTip}
      onBlur={hideTip}
      onClick={(e) => {
        hideTip();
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
      {tipPos && !isOpen && typeof document !== "undefined"
        ? createPortal(
            <div
              className="hw-spine-tip"
              role="tooltip"
              style={{ left: `${tipPos.x}px`, top: `${tipPos.y}px` }}
            >
              <strong className="hw-spine-tip__title">{title}</strong>
              {author ? <span className="hw-spine-tip__author">{author}</span> : null}
              {metaParts.length ? (
                <span className="hw-spine-tip__meta">{metaParts.join(" · ")}</span>
              ) : null}
            </div>,
            document.body,
          )
        : null}
    </div>
  );
}