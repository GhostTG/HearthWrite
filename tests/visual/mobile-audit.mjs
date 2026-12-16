// This function runs in the page, including in the synthetic detector test.
export function auditMobile({ scheme, bottom = false }) {
  const failures = [];
  const warnings = [];
  const vw = document.documentElement.clientWidth;
  const vh = window.innerHeight;
  const selector = (el) => {
    if (!el) return "(missing)";
    const parts = [];
    for (let node = el; node && node.nodeType === 1 && parts.length < 5; node = node.parentElement) {
      let part = node.tagName.toLowerCase();
      if (node.id) { parts.unshift(`#${CSS.escape(node.id)}`); break; }
      if (node.classList.length) part += `.${[...node.classList].slice(0, 3).map(CSS.escape).join(".")}`;
      const siblings = node.parentElement ? [...node.parentElement.children].filter((s) => s.tagName === node.tagName) : [];
      if (siblings.length > 1) part += `:nth-of-type(${siblings.indexOf(node) + 1})`;
      parts.unshift(part);
    }
    return parts.join(" > ");
  };
  const add = (kind, el, detail, warning = false) =>
    (warning ? warnings : failures).push(`${kind} ${selector(el)}: ${detail}`);
  const shown = (el, decorative = false) => {
    if (!el || el.closest("[hidden], [inert]") || (!decorative && el.closest("[aria-hidden='true']"))) return false;
    for (let node = el; node; node = node.parentElement) {
      const style = getComputedStyle(node);
      if (style.display === "none" || style.visibility === "hidden" || Number(style.opacity) === 0) return false;
    }
    const r = el.getBoundingClientRect();
    return r.width > 0 && r.height > 0;
  };
  const intersects = (a, b) => a.left < b.right && a.right > b.left && a.top < b.bottom && a.bottom > b.top;
  const scroller = (el) => {
    for (let node = el.parentElement; node && node !== document.body; node = node.parentElement) {
      const style = getComputedStyle(node);
      if (/(auto|scroll)/.test(style.overflowX) && node.scrollWidth > node.clientWidth + 1) return true;
    }
    return false;
  };
  const reader = document.body.classList.contains("single-chapter");
  const dock = document.querySelector(reader ? ".hw-rd-dock" : ".hw-phone-tabbar");

  if (bottom) {
    if (shown(dock)) {
      const dockRect = dock.getBoundingClientRect();
      for (const el of document.querySelectorAll("body *")) {
        if (!shown(el) || el.closest(".hw-rd-dock, .hw-phone-tabbar, [data-hw-global-nav], #wpadminbar") || ![...el.childNodes].some((n) => n.nodeType === Node.TEXT_NODE && n.textContent.trim())) continue;
        const range = document.createRange();
        for (const n of el.childNodes) {
          if (n.nodeType !== Node.TEXT_NODE || !n.textContent.trim()) continue;
          range.selectNodeContents(n);
          for (const rect of range.getClientRects()) {
            if (intersects(rect, dockRect)) { add("dock-overlap", el, `text overlaps ${selector(dock)}`); break; }
          }
        }
      }
    }
    return { failures, warnings };
  }

  if (document.documentElement.scrollWidth > vw + 1) add("scrollWidth", document.documentElement, `${document.documentElement.scrollWidth} > ${vw}`);
  const actualScheme = document.documentElement.getAttribute("data-hw-scheme");
  if (actualScheme !== scheme) add("scheme", document.documentElement, `expected ${scheme}, got ${actualScheme || "missing"}`);
  const header = document.querySelector("[data-hw-global-nav]");
  if (!shown(header)) add("header", header, "missing or hidden");
  else {
    const rect = header.getBoundingClientRect();
    if (rect.height > 60) add("header", header, `height ${rect.height.toFixed(1)} > 60`);
    const navHeight = parseFloat(getComputedStyle(header).getPropertyValue("--hw-global-nav-h"));
    if (!Number.isFinite(navHeight) || Math.abs(navHeight - rect.height) > 1) add("header-height-token", header, `--hw-global-nav-h=${navHeight}, measured=${rect.height.toFixed(1)}`);
    for (const el of header.querySelectorAll("*")) {
      if (!shown(el)) continue;
      if (el.children.length && !el.matches("a, button, input, select")) continue;
      const r = el.getBoundingClientRect();
      if (r.left < -1 || r.right > vw + 1 || r.top < rect.top - 1 || r.bottom > rect.bottom + 1) add("header-child", el, `rect ${r.left.toFixed(1)},${r.top.toFixed(1)}–${r.right.toFixed(1)},${r.bottom.toFixed(1)}`);
    }
  }
  const promo = document.querySelector(".hw-feature-promo-strip");
  if (shown(promo)) {
    const p = promo.getBoundingClientRect();
    if (shown(header) && p.top < header.getBoundingClientRect().bottom - 1) add("promo-header", promo, "above header bottom");
    for (const el of document.querySelectorAll("main p, main h1, main h2, main h3, main button, main a")) {
      if (shown(el) && !promo.contains(el) && intersects(p, el.getBoundingClientRect())) add("promo-content", el, `overlaps ${selector(promo)}`);
    }
  }
  if (reader && !shown(dock)) add("reader-dock", dock, "missing or hidden");
  if (!reader) {
    if (!shown(dock)) add("tabbar", dock, "missing or hidden");
    const tabs = dock ? [...dock.querySelectorAll(".hw-phone-tab")] : [];
    if (tabs.length !== 5) add("tabbar", dock, `expected 5 tabs, found ${tabs.length}`);
    const orb = dock?.querySelector(".hw-phone-tab__studio-orb");
    if (!shown(orb, true)) add("studio-orb", orb, "missing or hidden");
    for (const tab of tabs) {
      if (!shown(tab)) { add("tab", tab, "hidden"); continue; }
      const r = tab.getBoundingClientRect();
      if (r.width < 44 || r.height < 44) add("tab-target", tab, `${r.width.toFixed(1)}x${r.height.toFixed(1)} < 44x44`);
      const hit = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
      if (!hit || (hit !== tab && !tab.contains(hit))) add("tab-hit", tab, `centre hit ${selector(hit)}`);
    }
    if (scheme === "dark" && shown(dock)) {
      const color = getComputedStyle(dock).backgroundColor;
      const pseudo = getComputedStyle(dock, "::before").backgroundColor;
      const white = (s) => { const m = s.match(/rgba?\(\s*([\d.]+)[, ]+\s*([\d.]+)[, ]+\s*([\d.]+)(?:\s*[,/]\s*([\d.]+))?/); return m && +m[1] >= 245 && +m[2] >= 245 && +m[3] >= 245 && (m[4] === undefined || +m[4] > 0.9); };
      if (white(color) || white(pseudo)) add("tabbar-background", dock, `white in dark mode (${color}, ${pseudo})`);
    }
  }
  for (const el of document.querySelectorAll("body *")) {
    if (!shown(el) || el.closest("#wpadminbar") || scroller(el)) continue;
    const r = el.getBoundingClientRect();
    if (r.right > vw + 1 || r.left < -1) add("viewport-edge", el, `left=${r.left.toFixed(1)} right=${r.right.toFixed(1)} viewport=${vw}`);
    const style = getComputedStyle(el);
    const directText = [...el.childNodes].some((n) => n.nodeType === Node.TEXT_NODE && n.textContent.trim());
    if (directText && style.overflowX === "hidden" && style.textOverflow !== "ellipsis" && el.scrollWidth > el.clientWidth + 1) add("text-clipping", el, `scrollWidth=${el.scrollWidth} clientWidth=${el.clientWidth}`);
    if (!el.matches("a[href], button, input:not([type=hidden]), select, textarea, [role=button], [role=tab]")) continue;
    if (el.matches("a") && style.display === "inline") continue;
    if (r.width < 44 || r.height < 44) add("tap-target", el, `${r.width.toFixed(1)}x${r.height.toFixed(1)} < 44x44`, r.width >= 24 && r.height >= 24);
  }
  return { failures, warnings };
}
