/**
 * H3 hero: one plank holding the displayed cover, the info block + reading streak,
 * and a row of spines for the rest of the set. Port of the approved mockup's h3.js:
 * the per-story info / cover / spine markup is prepared up front (as window.H3 was)
 * and swapped imperatively with the spine→cover flyer morph and a FLIP row reflow.
 */
import { useLayoutEffect, useMemo, useRef } from "react";
import type { ReadingRitualDTO } from "../../../types/home";
import { decode, esc, isRealCover, randInt, rng, spineHtml, tidyCaps, type H3HeroMeta, type H3Story } from "./h3data";
import { ICON, plankHtml } from "./markup";
import type { WidthMode } from "./widthLayout";

type Props = {
  stories: H3Story[];
  meta: Record<string, H3HeroMeta>;
  ritual?: ReadingRitualDTO;
  /** Width mockup mode — drives title wrap + synopsis fill without captions. */
  widthMode?: WidthMode | "";
};

type Entry = { info: string; cov: string; sp: string; img: string; label: string };

const EASE = "cubic-bezier(.2,.7,.2,1)";

function coverInner(s: H3Story, w: number): string {
  if (isRealCover(s.cover)) return `<img src="${esc(s.cover)}" alt="" decoding="async">`;
  const [bg, fg] = s.cloth;
  return `<div class="ccov${w < 70 ? " tiny" : ""}" style="font-size:${Math.max(8, w * 0.125).toFixed(1)}px;background:radial-gradient(120% 80% at 50% 30%,color-mix(in srgb,${bg} 80%,var(--hw-rp-paper-mix) 8%),${bg});color:${fg}"><b>${esc(decode(s.title))}</b><em>${esc(decode(s.author))}</em></div>`;
}

function titleStyle(t: string, forceWrap = false): string {
  // 54px (iter2); longer titles step down to stay on one line in the 430px column,
  // and very long ones (over 24 characters) wrap to two lines at 38px.
  // Width mockups (closer) force wrap so the title never runs into the spine stack.
  if (forceWrap) {
    return "font-size:inherit;line-height:0.94;white-space:normal;overflow-wrap:anywhere;max-width:100%";
  }
  const n = t.length;
  if (n <= 18) return "font-size:54px";
  if (n <= 24) return `font-size:${Math.floor((54 * 18) / n)}px`;
  return "font-size:38px;line-height:1.02;white-space:normal;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden";
}

function synopsisHtml(s: H3Story): string {
  const raw = decode((s.excerpt || "").replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim());
  if (!raw || raw.length < 24) return "";
  return `<p class="hsyn">${esc(raw)}</p>`;
}

function infoHtml(s: H3Story, m: H3HeroMeta | undefined, opts?: { wrapTitle?: boolean; synopsis?: boolean }): string {
  const title = decode(s.title);
  let pr = "";
  if (m?.opened) {
    const pct = Math.max(0, Math.min(100, Math.round(m.pct || 0)));
    pr =
      (m.chapter ? `<div class="chap">${esc(tidyCaps(decode(m.chapter)))}</div>` : "") +
      `<div class="prog"><div class="bar"><i style="width:${pct}%"></i></div><b>${pct}%</b>${m.left ? `<span class="meta">${esc(m.left)}</span>` : ""}</div>`;
  }
  const btn = m?.opened ? "Continue reading" : "Start reading";
  const read = m?.read_url || s.url;
  const syn = opts?.synopsis ? synopsisHtml(s) : "";
  return (
    `<h1 class="htl" style="${titleStyle(title, Boolean(opts?.wrapTitle))}">${esc(title)}</h1>` +
    (s.author ? `<div class="hau">${esc(decode(s.author))}</div>` : "") +
    syn +
    pr +
    `<div class="acts"><a class="btn pri" href="${esc(read)}">${ICON.book}${btn}</a><a class="btn" href="${esc(s.url)}">View story page</a></div>`
  );
}

function streakHtml(r?: ReadingRitualDTO): string {
  const marks = Array.isArray(r?.week_marks) && r!.week_marks!.length === 7 ? r!.week_marks! : [0, 0, 0, 0, 0, 0, 0];
  const today = (new Date().getDay() + 6) % 7;
  const ems = "MTWTFSS"
    .split("")
    .map((d, i) => `<span class="em${marks[i] ? " on" : ""}${i === today ? " today" : ""}"><i></i>${d}</span>`)
    .join("");
  const n = Math.max(0, Math.round(Number(r?.streak_days) || 0));
  return `<div class="strk" aria-label="Reading streak: ${n} ${n === 1 ? "night" : "nights"}"><span class="lab">Reading streak</span><div class="erow" aria-hidden="true">${ems}</div><span class="n"><b>${n}</b>${n === 1 ? "night" : "nights"}</span></div>`;
}

export function HeroH3({ stories, meta, ritual, widthMode = "" }: Props) {
  const ref = useRef<HTMLElement | null>(null);
  const wrapTitle = widthMode === "w2";
  const synopsis = widthMode === "w1" || widthMode === "w4" || widthMode === "w5";

  const model = useMemo(() => {
    const order = stories.map((s) => String(s.id));
    const data: Record<string, Entry> = {};
    for (const s of stories) {
      const k = String(s.id);
      const m = meta[k];
      const r = rng(s.id * 31 + 7);
      const w = [36, 38, 40, 42, 44, 46][randInt(r, 0, 5)];
      const h = randInt(r, 250, 290);
      const opened = Boolean(m?.opened);
      data[k] = {
        info: infoHtml(s, m, { wrapTitle, synopsis }),
        cov: `<div class="bk dcv" data-k="${k}"><div class="cov">${coverInner(s, 206)}</div>${opened ? '<span class="drib"></span>' : ""}</div>`,
        sp: `<div class="sw" data-k="${k}" role="button" tabindex="0" aria-label="${esc(decode(s.title))}">${spineHtml(s, w, h, opened)}</div>`,
        img: isRealCover(s.cover) ? s.cover : "",
        label: decode(s.title),
      };
    }
    return { order, data };
  }, [stories, meta, wrapTitle, synopsis]);

  const initial = useMemo(() => {
    const { order, data } = model;
    const cur = order[0];
    if (!cur) return "";
    const row = order.filter((k) => k !== cur).map((k) => data[k].sp).join("");
    const dots = order.map((k) => `<i class="${k === cur ? "on" : ""}"></i>`).join("");
    const nav =
      order.length > 1
        ? `<div class="hnav"><button type="button" class="arw l" aria-label="Previous story">${ICON.arrow}</button><div class="dots" aria-hidden="true">${dots}</div><button type="button" class="arw r" aria-label="Next story">${ICON.arrow}</button></div>`
        : "";
    return (
      `<div class="hstage"><div class="hrow"><div class="disp">` +
      `<div class="wallglow" aria-hidden="true"></div>` +
      `<img class="hbd" alt=""${data[cur].img ? ` src="${esc(data[cur].img)}"` : ' style="opacity:0"'}>` +
      `${data[cur].cov}</div>` +
      `<div class="info"><div class="ibx" aria-live="polite">${data[cur].info}${streakHtml(ritual)}</div></div>` +
      `<div class="dsp"><div class="srow">${row}</div></div></div>${plankHtml(1.25, "18%")}${nav}</div>`
    );
  }, [model, ritual]);

  useLayoutEffect(() => {
    const hero = ref.current;
    if (!hero) return;
    const { order, data } = model;
    if (!order.length) return;
    // The hero DOM is owned here, not by React, so the animation code never holds stale nodes.
    hero.innerHTML = initial;
    const row = hero.querySelector<HTMLElement>(".srow");
    const disp = hero.querySelector<HTMLElement>(".disp");
    const ib = hero.querySelector<HTMLElement>(".ibx");
    const bd = hero.querySelector<HTMLImageElement>(".hbd");
    const dots = Array.from(hero.querySelectorAll<HTMLElement>(".dots i"));
    if (!row || !disp || !ib || !bd) return;
    const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    let cur = order[0];
    let busy = false;
    const timers: number[] = [];
    const later = (fn: () => void, ms: number) => timers.push(window.setTimeout(fn, ms));
    const el = (html: string) => {
      const t = document.createElement("template");
      t.innerHTML = html.trim();
      return t.content.firstElementChild as HTMLElement;
    };
    const rowKeys = (k: string) => order.filter((x) => x !== k);
    // Tablet widths: drop spines (never the leaning last one) until the row fits, so no book is cut.
    const phone = window.matchMedia("(max-width: 767px)");
    const fit = () => {
      const sws = Array.from(row.querySelectorAll<HTMLElement>(".sw"));
      sws.forEach((x) => x.classList.remove("hid"));
      if (phone.matches) return;
      const stage = hero.querySelector<HTMLElement>(".hstage");
      if (!stage) return;
      const lim = stage.getBoundingClientRect().right - 24;
      const right = () => Math.max(...sws.filter((x) => !x.classList.contains("hid")).map((x) => x.getBoundingClientRect().right));
      for (let i = sws.length - 2; i >= 0 && right() > lim; i -= 1) sws[i].classList.add("hid");
    };
    fit();
    const onResize = () => {
      if (!busy) fit();
    };
    window.addEventListener("resize", onResize);
    // Styles load with the island chunk and fonts settle late; refit when the hero's box changes.
    const ro = typeof ResizeObserver === "function" ? new ResizeObserver(onResize) : null;
    ro?.observe(hero);
    const rects = () => {
      const m: Record<string, DOMRect> = {};
      row.querySelectorAll<HTMLElement>(".sw").forEach((s) => {
        m[s.dataset.k || ""] = s.getBoundingClientRect();
      });
      return m;
    };
    const setInfo = (k: string) => {
      const out = ib.animate([{ opacity: 1, transform: "none" }, { opacity: 0, transform: "translateY(-6px)" }], { duration: reduce ? 1 : 180, fill: "forwards" });
      out.onfinish = () => {
        ib.innerHTML = data[k].info;
        ib.animate([{ opacity: 0, transform: "translateY(10px)" }, { opacity: 1, transform: "none" }], { duration: reduce ? 1 : 260, easing: EASE, fill: "forwards" });
      };
      dots.forEach((d, i) => d.classList.toggle("on", order[i] === k));
      bd.style.opacity = "0";
      later(() => {
        if (data[k].img) {
          bd.src = data[k].img;
          bd.style.opacity = "";
        }
      }, reduce ? 0 : 260);
    };
    const coverOf = () => disp.querySelector<HTMLElement>(":scope > .bk");
    const go = (k: string) => {
      if (busy || k === cur || !data[k]) return;
      const sp = row.querySelector<HTMLElement>(`.sw[data-k="${k}"]`);
      const oldCov = coverOf();
      if (!sp || !oldCov) return;
      busy = true;
      const prev = cur;
      cur = k;
      const vis = Array.from(row.querySelectorAll<HTMLElement>(".sw:not(.hid)"));
      const from = (sp.classList.contains("hid") ? vis[vis.length - 2] || vis[0] || sp : sp).getBoundingClientRect();
      const to = oldCov.getBoundingClientRect();
      const before = rects();
      // Home may be zoomed ("moved closer"): rects are visual px, styles inside the zoom are not.
      const Z = hero.getBoundingClientRect().width / (hero.offsetWidth || 1) || 1;
      const px = (v: number) => `${(v / Z).toFixed(2)}px`;
      // 1) flyer: the spine lifts out, turns face-out and travels to the display
      const fl = el(`<div class="hw-h3-flyer" style="position:fixed;zoom:${Z};left:${px(from.left)};top:${px(from.top)};width:${px(from.width)};height:${px(from.height)};z-index:50;pointer-events:none;perspective:900px"></div>`);
      const spc = (sp.querySelector(".cs") as HTMLElement).cloneNode(true) as HTMLElement;
      spc.style.cssText += ";position:absolute;inset:0;width:100%;height:100%;translate:none;transform:none";
      const cv = el(data[k].cov);
      cv.style.cssText = "position:absolute;inset:0;width:100%;opacity:0";
      const cvc = cv.querySelector<HTMLElement>(".cov");
      if (cvc) cvc.style.height = "100%";
      fl.append(spc, cv);
      // The flyer lives inside .hw-h3 so the scoped styles still apply.
      (hero.closest(".hw-h3") || document.body).append(fl);
      sp.style.visibility = "hidden";
      const T = reduce ? 1 : 620;
      fl.animate(
        [
          { left: px(from.left), top: px(from.top), width: px(from.width), height: px(from.height) },
          { left: px(from.left), top: px(from.top - 44 * Z), width: px(from.width), height: px(from.height), offset: 0.22 },
          { left: px(to.left), top: px(to.top), width: px(to.width), height: px(to.height) },
        ],
        { duration: T, easing: EASE, fill: "forwards" },
      );
      spc.animate([{ opacity: 1, transform: "rotateY(0)" }, { opacity: 1, transform: "rotateY(0)", offset: 0.3 }, { opacity: 0, transform: "rotateY(80deg)" }], { duration: T, fill: "forwards" });
      cv.animate([{ opacity: 0, transform: "rotateY(-80deg)" }, { opacity: 0, transform: "rotateY(-80deg)", offset: 0.35 }, { opacity: 1, transform: "rotateY(0)" }], { duration: T, easing: EASE, fill: "forwards" });
      // 2) the displayed cover settles down and is returned to the row as a spine
      oldCov.animate([{ opacity: 1, transform: "none" }, { opacity: 0, transform: "translateY(10px) scale(.97)" }], { duration: reduce ? 1 : 240, fill: "forwards" });
      setInfo(k);
      // 3) rebuild the row in canonical order and FLIP the spines into place
      later(() => {
        row.innerHTML = rowKeys(k).map((x) => data[x].sp).join("");
        fit();
        row.querySelectorAll<HTMLElement>(".sw:not(.hid)").forEach((s) => {
          const b = before[s.dataset.k || ""];
          const a = s.getBoundingClientRect();
          if (s.dataset.k === prev) {
            s.animate([{ opacity: 0, transform: "translateY(-40px)" }, { opacity: 1, transform: "none" }], { duration: reduce ? 1 : 420, delay: reduce ? 0 : 120, easing: EASE, fill: "backwards" });
          } else if (b && b.width) {
            s.animate([{ transform: `translate(${px(b.left - a.left)},${px(b.bottom - a.bottom)})` }, { transform: "none" }], { duration: reduce ? 1 : 380, easing: EASE });
          }
        });
      }, reduce ? 0 : 140);
      later(() => {
        const book = coverOf();
        const next = el(data[k].cov);
        if (book) book.replaceWith(next);
        else disp.append(next);
        fl.remove();
        busy = false;
      }, T + 10);
    };
    const step = (d: number) => {
      const i = order.indexOf(cur);
      go(order[(i + d + order.length) % order.length]);
    };
    const onClick = (e: MouseEvent) => {
      const t = e.target as HTMLElement;
      const sw = t.closest<HTMLElement>(".sw");
      if (sw && row.contains(sw)) {
        go(sw.dataset.k || "");
        return;
      }
      if (t.closest(".arw.l")) step(-1);
      else if (t.closest(".arw.r")) step(1);
    };
    const onKey = (e: KeyboardEvent) => {
      const t = e.target as HTMLElement;
      const sw = t.closest<HTMLElement>(".sw");
      if (sw && (e.key === "Enter" || e.key === " ")) {
        e.preventDefault();
        go(sw.dataset.k || "");
        return;
      }
      if (e.key === "ArrowLeft") step(-1);
      if (e.key === "ArrowRight") step(1);
    };
    hero.addEventListener("click", onClick);
    hero.addEventListener("keydown", onKey);
    return () => {
      hero.removeEventListener("click", onClick);
      hero.removeEventListener("keydown", onKey);
      window.removeEventListener("resize", onResize);
      ro?.disconnect();
      timers.forEach((t) => window.clearTimeout(t));
      hero.closest(".hw-h3")?.querySelectorAll(".hw-h3-flyer").forEach((n) => n.remove());
    };
  }, [model, initial]);

  if (!initial) return null;
  return (
    <section
      ref={ref}
      className="hero hx h3"
      aria-label="Continue reading"
      aria-roledescription="carousel"
    />
  );
}
