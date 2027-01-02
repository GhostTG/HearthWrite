function hwCoverChannel(rgb) {
  return rgb[0] + ", " + rgb[1] + ", " + rgb[2];
}

function hwCoverHex(rgb) {
  return "#" + rgb.map(function (n) {
    return n.toString(16).padStart(2, "0");
  }).join("");
}

function hwRgbToHsl(r, g, b) {
  r /= 255;
  g /= 255;
  b /= 255;
  const max = Math.max(r, g, b);
  const min = Math.min(r, g, b);
  const l = (max + min) / 2;
  const d = max - min;
  if (d < 1e-6) return { h: 0, s: 0, l: l };
  const s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
  let h;
  if (max === r) h = ((g - b) / d + (g < b ? 6 : 0));
  else if (max === g) h = ((b - r) / d + 2);
  else h = ((r - g) / d + 4);
  return { h: h * 60, s: s, l: l };
}

function hwHslToRgb(h, s, l) {
  h = ((h % 360) + 360) % 360;
  const c = (1 - Math.abs(2 * l - 1)) * s;
  const hp = h / 60;
  const x = c * (1 - Math.abs((hp % 2) - 1));
  let r = 0;
  let g = 0;
  let b = 0;
  if (hp < 1) { r = c; g = x; }
  else if (hp < 2) { r = x; g = c; }
  else if (hp < 3) { g = c; b = x; }
  else if (hp < 4) { g = x; b = c; }
  else if (hp < 5) { r = x; b = c; }
  else { r = c; b = x; }
  const m = l - c / 2;
  return [
    Math.round((r + m) * 255),
    Math.round((g + m) * 255),
    Math.round((b + m) * 255)
  ];
}

function hwClamp(n, min, max) {
  return Math.max(min, Math.min(max, n));
}

function hwPackCoverPalette(flame, flameLight, flameDeep, gold, voidRgb, bg, bgSoft, card, card2) {
  /* Cream ink on dark dyed shells — ThemePacks light --hw-text* must not win. */
  const ink = hwHslToRgb(36, 0.22, 0.94);
  const inkStrong = hwHslToRgb(36, 0.18, 0.97);
  const inkSoft = hwHslToRgb(32, 0.28, 0.86);
  const inkMuted = hwHslToRgb(28, 0.22, 0.68);
  return {
    "--hw-story-void": hwCoverHex(voidRgb),
    "--hw-bg-deep": hwCoverHex(voidRgb),
    "--hw-bg-deep-rgb": hwCoverChannel(voidRgb),
    "--hw-bg": hwCoverHex(bg),
    "--hw-bg-soft": hwCoverHex(bgSoft),
    "--hw-card": hwCoverHex(card),
    "--hw-card-rgb": hwCoverChannel(card),
    "--hw-card-2": hwCoverHex(card2),
    "--hw-card-2-rgb": hwCoverChannel(card2),
    "--hw-flame": hwCoverHex(flame),
    "--hw-flame-rgb": hwCoverChannel(flame),
    "--hw-flame-light": hwCoverHex(flameLight),
    "--hw-flame-light-rgb": hwCoverChannel(flameLight),
    "--hw-flame-deep": hwCoverHex(flameDeep),
    "--hw-flame-deep-rgb": hwCoverChannel(flameDeep),
    "--hw-gold": hwCoverHex(gold),
    "--hw-gold-rgb": hwCoverChannel(gold),
    "--hw-accent": hwCoverHex(flame),
    "--hw-accent-light": hwCoverHex(flameLight),
    "--hw-cta": hwCoverHex(flame),
    "--hw-text": hwCoverHex(ink),
    "--hw-text-strong": hwCoverHex(inkStrong),
    "--hw-text-soft": hwCoverHex(inkSoft),
    "--hw-text-muted": hwCoverHex(inkMuted),
    "--hw-muted": hwCoverHex(inkMuted),
    "--hw-muted-2": hwCoverHex(hwHslToRgb(28, 0.16, 0.58)),
    "--hw-text-rgb": hwCoverChannel(ink),
    "--hw-chrome-canvas": hwCoverHex(voidRgb),
    "--hw-chrome-ink": hwCoverHex(inkMuted),
    "--hw-chrome-link": hwCoverHex(inkSoft),
    "--hw-nav-text": hwCoverHex(ink),
    "--hw-nav-text-soft": hwCoverHex(inkSoft),
    "--hw-nav-muted": hwCoverHex(inkMuted)
  };
}

function hwNeutralCoverPalette(lightRatio, darkRatio) {
  const paper = lightRatio >= darkRatio;
  const hue = paper ? 228 : 216;
  const sat = paper ? 0.18 : 0.08;
  const voidL = paper ? 0.09 : 0.04;
  const flame = hwHslToRgb(hue, paper ? 0.1 : 0.05, paper ? 0.74 : 0.62);
  const flameLight = hwHslToRgb(hue, 0.06, paper ? 0.86 : 0.76);
  const flameDeep = hwHslToRgb(hue, sat, paper ? 0.3 : 0.18);
  const gold = hwHslToRgb(paper ? 36 : hue, paper ? 0.14 : 0.04, paper ? 0.9 : 0.78);
  const voidRgb = hwHslToRgb(hue, sat, voidL);
  const bg = hwHslToRgb(hue, sat * 0.85, voidL + 0.04);
  const bgSoft = hwHslToRgb(hue, sat * 0.7, voidL + 0.075);
  const card = hwHslToRgb(hue, sat * 0.5, voidL + 0.1);
  const card2 = hwHslToRgb(hue, sat * 0.45, voidL + 0.135);
  return hwPackCoverPalette(flame, flameLight, flameDeep, gold, voidRgb, bg, bgSoft, card, card2);
}

function hwSampleCoverPalette(img) {
  const canvas = document.createElement("canvas");
  const w = 32;
  const h = 48;
  canvas.width = w;
  canvas.height = h;
  const ctx = canvas.getContext("2d", { willReadFrequently: true });
  if (!ctx) return null;

  let data;
  try {
    ctx.drawImage(img, 0, 0, w, h);
    data = ctx.getImageData(0, 0, w, h).data;
  } catch (err) {
    return null;
  }

  const bins = [];
  for (let i = 0; i < 24; i++) {
    bins.push({ r: 0, g: 0, b: 0, w: 0 });
  }

  let seen = 0;
  let light = 0;
  let dark = 0;
  for (let i = 0; i < data.length; i += 4) {
    if (data[i + 3] < 128) continue;
    seen += 1;
    const hsl = hwRgbToHsl(data[i], data[i + 1], data[i + 2]);
    if (hsl.l >= 0.72) light += 1;
    else if (hsl.l <= 0.28) dark += 1;
    if (hsl.l < 0.08 || hsl.l > 0.92 || hsl.s < 0.12) continue;
    const weight = hsl.s * (0.35 + Math.min(hsl.l, 1 - hsl.l));
    const bin = bins[Math.min(23, Math.floor(hsl.h / 15))];
    bin.r += data[i] * weight;
    bin.g += data[i + 1] * weight;
    bin.b += data[i + 2] * weight;
    bin.w += weight;
  }

  if (seen < 8) return null;

  let primary = -1;
  let primaryW = 0;
  bins.forEach(function (bin, index) {
    if (bin.w > primaryW) {
      primaryW = bin.w;
      primary = index;
    }
  });
  if (primary < 0 || primaryW < 0.4) {
    return hwNeutralCoverPalette(light / seen, dark / seen);
  }

  let secondary = -1;
  let secondaryW = 0;
  bins.forEach(function (bin, index) {
    const distance = Math.min(Math.abs(index - primary), 24 - Math.abs(index - primary));
    if (distance < 3) return;
    if (bin.w > secondaryW) {
      secondaryW = bin.w;
      secondary = index;
    }
  });

  const accent = hwRgbToHsl(
    bins[primary].r / bins[primary].w,
    bins[primary].g / bins[primary].w,
    bins[primary].b / bins[primary].w
  );
  if (accent.s < 0.12) {
    return hwNeutralCoverPalette(light / seen, dark / seen);
  }

  const hue = accent.h;
  const sat = hwClamp(accent.s, 0.42, 0.78);
  let goldHue = hue;
  let goldSat = hwClamp(sat * 0.42, 0.18, 0.38);
  if (secondary >= 0 && secondaryW > primaryW * 0.35) {
    const mate = hwRgbToHsl(
      bins[secondary].r / bins[secondary].w,
      bins[secondary].g / bins[secondary].w,
      bins[secondary].b / bins[secondary].w
    );
    goldHue = mate.h;
    goldSat = hwClamp(mate.s, 0.22, 0.5);
  }

  const flame = hwHslToRgb(hue, sat, 0.48);
  const flameLight = hwHslToRgb(hue, hwClamp(sat * 0.82, 0.32, 0.62), 0.64);
  const flameDeep = hwHslToRgb(hue, hwClamp(sat, 0.4, 0.72), 0.3);
  const gold = hwHslToRgb(goldHue, goldSat, 0.74);
  const voidRgb = hwHslToRgb(hue, hwClamp(sat * 0.62, 0.28, 0.55), 0.055);
  const bg = hwHslToRgb(hue, hwClamp(sat * 0.55, 0.24, 0.48), 0.09);
  const bgSoft = hwHslToRgb(hue, hwClamp(sat * 0.48, 0.2, 0.42), 0.125);
  const card = hwHslToRgb(hue, hwClamp(sat * 0.42, 0.18, 0.36), 0.14);
  const card2 = hwHslToRgb(hue, hwClamp(sat * 0.44, 0.2, 0.38), 0.17);

  return hwPackCoverPalette(flame, flameLight, flameDeep, gold, voidRgb, bg, bgSoft, card, card2);
}

function hwStoryHeroHasMetaPalette(root) {
  if (!root || !root.getAttribute) return false;
  if (root.getAttribute("data-hw-palette") === "meta") return true;
  const page = root.classList && root.classList.contains("hw-story-page")
    ? root
    : (root.querySelector ? root.querySelector(".hw-story-page") : null);
  return !!(page && page.getAttribute("data-hw-palette") === "meta");
}

function hwApplyCoverDye(root) {
  /* P1B-02 stamps this when hw_cover_palette is in use. Until then the sampler runs. */
  if (hwStoryHeroHasMetaPalette(root)) return;
  if (root.classList && root.classList.contains("hw-story-page--clay")) return;
  const img = root.querySelector("img.hw-cover");
  if (!img) return;
  const src = img.getAttribute("src") || "";
  if (!src || src.indexOf("via.placeholder.com") !== -1) return;

  const paint = function () {
    if (!img.naturalWidth) return;
    const palette = hwSampleCoverPalette(img);
    if (!palette) return;
    const page = root.classList.contains("hw-story-page") ? root : document.querySelector(".hw-story-page");
    const bodyKeys = [
      "--hw-story-void",
      "--hw-bg",
      "--hw-bg-deep",
      "--hw-bg-soft",
      "--hw-bg-deep-rgb",
      "--hw-text",
      "--hw-text-strong",
      "--hw-text-soft",
      "--hw-text-muted",
      "--hw-muted",
      "--hw-muted-2",
      "--hw-text-rgb",
      "--hw-chrome-canvas",
      "--hw-chrome-ink",
      "--hw-chrome-link",
      "--hw-nav-text",
      "--hw-nav-text-soft",
      "--hw-nav-muted",
      "--hw-flame",
      "--hw-flame-light",
      "--hw-flame-rgb",
      "--hw-flame-light-rgb"
    ];
    if (page) {
      Object.keys(palette).forEach(function (key) {
        page.style.setProperty(key, palette[key]);
      });
    }
    bodyKeys.forEach(function (key) {
      if (palette[key]) document.body.style.setProperty(key, palette[key]);
    });
    document.documentElement.style.setProperty("--hw-story-void", palette["--hw-story-void"]);
  };

  if (img.complete) paint();
  else img.addEventListener("load", paint, { once: true });
}

function hwBootStoryCoverDye() {
  const root = document.querySelector("[data-hw-story-root]");
  if (!root) return;
  hwApplyCoverDye(root);
}

/* Run as soon as possible — waiting only for DOMContentLoaded flashes light packs. */
if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", hwBootStoryCoverDye, { once: true });
} else {
  hwBootStoryCoverDye();
}

document.addEventListener("DOMContentLoaded", function () {
  const root = document.querySelector("[data-hw-story-root]");
  if (!root) return;
  const hasCore = typeof HearthwriteCore !== "undefined";

  const storyId = root.dataset.storyId;
  let chapterSortValue = "asc";
  let activeDropdown = null;
  let hasOpenMenu = false;
  let modalOpener = null;

  const labels = {
    none: "+ Want to Read",
    want_to_read: "Want to Read",
    currently_reading: "Currently Reading",
    on_hold: "On Hold",
    dropped: "Dropped",
    completed: "Completed"
  };

  function post(action, data = {}) {
    if (!hasCore) {
      return Promise.reject(new Error("HearthwriteCore missing"));
    }
    const body = new FormData();
    body.append("action", action);
    body.append("nonce", HearthwriteCore.nonce);
    body.append("story_id", storyId);

    Object.entries(data).forEach(([key, value]) => body.append(key, value));

    return fetch(HearthwriteCore.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body
    }).then(res => res.json());
  }

  const STORY_MODAL_SELECTOR = "[data-hw-review-modal], [data-hw-cover-modal], [data-hw-description-modal], [data-hw-rating-modal], [data-hw-art-lightbox], [data-hw-art-submit-modal], [data-hw-boost-modal], [data-hw-tip-modal]";

  function storyModalOpenSelector() {
    return STORY_MODAL_SELECTOR.split(",").map(part => part.trim() + ".is-open").join(",");
  }

  function modalFocusables(modal) {
    return Array.from(modal.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')).filter(el => el.getClientRects().length > 0);
  }

  function isInsideStorySystem(el) {
    return (
      root.contains(el) ||
      el.closest(".hw-body-dropdown") ||
      el.closest("[data-hw-review-modal]") ||
      el.closest("[data-hw-cover-modal]") ||
      el.closest("[data-hw-description-modal]") ||
      el.closest("[data-hw-rating-modal]") ||
      el.closest("[data-hw-art-lightbox]") ||
      el.closest("[data-hw-art-submit-modal]") ||
      el.closest("[data-hw-boost-modal]") ||
      el.closest("[data-hw-tip-modal]")
    );
  }

  function portalModals() {
    document.querySelectorAll(STORY_MODAL_SELECTOR).forEach(modal => {
      if (!modal.classList.contains("hw-body-modal")) {
        modal.classList.add("hw-body-modal");
        document.body.appendChild(modal);
      }
    });
  }

  function closeDropdowns() {
    hasOpenMenu = false;
    if (activeDropdown) {
      const homeSelector = activeDropdown.dataset.hwDropdownHome;
      const home = homeSelector ? root.querySelector(homeSelector) : null;

      activeDropdown.classList.remove("hw-body-dropdown");
      activeDropdown.removeAttribute("style");

      if (home) home.appendChild(activeDropdown);
      activeDropdown = null;
    }

    // Only this file's dropdowns. The inline reader (discussion panel, comment menus) owns its
    // own is-open state; stripping it here collapsed the discussion on every scroll.
    root.querySelectorAll(".is-open").forEach(el => {
      if (el.closest("[data-reader-discussion], [data-hw-reader-embed], .hw-chapter-reader")) return;
      el.classList.remove("is-open");
    });
  }

  function openDropdown(btn, wrap, menu, homeSelector, minWidth) {
    closeDropdowns();

    const rect = btn.getBoundingClientRect();
    const width = Math.max(rect.width, minWidth);
    let left = rect.left;

    if (left + width > window.innerWidth - 12) {
      left = window.innerWidth - width - 12;
    }

    wrap.classList.add("is-open");
    menu.dataset.hwDropdownHome = homeSelector;

    document.body.appendChild(menu);
    menu.classList.add("hw-body-dropdown");

    menu.style.top = `${rect.bottom + 10}px`;
    menu.style.left = `${Math.max(12, left)}px`;
    menu.style.minWidth = `${width}px`;

    activeDropdown = menu;
    hasOpenMenu = true;
  }

  function openModal(selector) {
    portalModals();

    const modal = document.querySelector(selector);
    if (!modal) return;

    if (!document.querySelector(storyModalOpenSelector())) {
      modalOpener = document.activeElement;
    }

    document.querySelectorAll(STORY_MODAL_SELECTOR).forEach(other => {
      if (other === modal) return;
      other.classList.remove("is-open");
      other.setAttribute("aria-hidden", "true");
    });

    modal.classList.add("is-open");
    modal.setAttribute("aria-hidden", "false");
    document.body.classList.add("hw-modal-open");

    const panel = modal.querySelector("[role='dialog']") || modal;
    const field = panel.querySelector('input:not([type="hidden"]):not([disabled]), textarea:not([disabled]), select:not([disabled])');
    const closer = panel.querySelector("[data-hw-action^='close-']");
    const focus = field || closer;
    if (focus) focus.focus();
  }

  function closeModals() {
    const opener = modalOpener;
    let wasOpen = false;
    document.querySelectorAll(STORY_MODAL_SELECTOR).forEach(modal => {
      if (modal.classList.contains("is-open")) wasOpen = true;
      modal.classList.remove("is-open");
      modal.setAttribute("aria-hidden", "true");
    });

    document.body.classList.remove("hw-modal-open");
    modalOpener = null;
    if (wasOpen && opener && typeof opener.focus === "function") {
      opener.focus();
    }
  }

  function setStars(slider, value) {
    if (!slider) return;

    value = Math.max(1, Math.min(5, Number(value || 1)));

    const target = slider.dataset.target;
    const input = document.querySelector(`[data-hw-star-input="${target}"]`);
    const output = document.querySelector(`[data-hw-star-value="${target}"]`);

    slider.dataset.value = value;

    if (input) input.value = value;
    if (output) output.textContent = value;

    slider.querySelectorAll("[data-star]").forEach(starBtn => {
      const star = Number(starBtn.dataset.star);
      starBtn.classList.toggle("is-filled", star <= value);
      starBtn.classList.toggle("is-empty", star > value);
    });
  }

  function pulseAction(el) {
    if (!el) return;
    el.classList.remove("hw-action-pulse");
    // restart animation reliably
    void el.offsetWidth;
    el.classList.add("hw-action-pulse");
    setTimeout(() => el.classList.remove("hw-action-pulse"), 220);
  }

  function showInlineFeedback(el, text = "Saved") {
    if (!el || !text) return;
    document.querySelectorAll(".hw-inline-feedback").forEach(node => node.remove());
    const old = el.parentElement?.querySelector(".hw-inline-feedback");
    if (old) old.remove();
    const note = document.createElement("span");
    note.className = "hw-inline-feedback";
    note.textContent = text;
    const rect = el.getBoundingClientRect();
    note.style.position = "fixed";
    note.style.left = `${Math.round(rect.left + rect.width / 2)}px`;
    note.style.top = `${Math.max(8, Math.round(rect.top - 10))}px`;
    note.style.transform = "translate(-50%, -100%)";
    note.style.zIndex = "10050";
    document.body.appendChild(note);
    setTimeout(() => note.remove(), 1400);
  }

  function initStars() {
    document.querySelectorAll("[data-hw-star-slider]").forEach(slider => {
      setStars(slider, slider.dataset.value || 5);
    });
  }

  async function renderCustomLists() {
    const container = document.querySelector("[data-hw-custom-list-items]");
    if (!container) return;

    container.innerHTML = '<p class="hw-list-empty">Loading lists...</p>';

    try {
      const res = await post("hw_get_custom_lists");

      if (!res.success) {
        container.innerHTML = '<p class="hw-list-empty">Could not load lists.</p>';
        return;
      }

      const lists = res.data?.lists || [];

      if (!lists.length) {
        container.innerHTML = '<p class="hw-list-empty">No custom lists yet. Create one below.</p>';
        return;
      }

      container.innerHTML = lists.map(list => `
        <button
          type="button"
          class="${list.active ? "is-active" : ""}"
          data-hw-action="toggle-custom-list-story"
          data-list-id="${list.id}"
        >
          ${list.active ? "✓ " : ""}${list.label}
          <small>${list.count || 0}</small>
        </button>
      `).join("");
    } catch (err) {
      console.error("List load error:", err);
      container.innerHTML = '<p class="hw-list-empty">List system error.</p>';
    }
  }

  function reorderIfNeeded(container, orderedNodes) {
    if (!orderedNodes.length) return;
    let current = [];
    for (let node = container.firstElementChild; node; node = node.nextElementSibling) {
      if (!node.hidden && node.classList.contains("hw-chapter-item")) {
        current.push(node);
      }
    }
    let unchanged = current.length === orderedNodes.length;
    if (unchanged) {
      for (let i = 0; i < orderedNodes.length; i++) {
        if (current[i] !== orderedNodes[i]) {
          unchanged = false;
          break;
        }
      }
    }
    if (unchanged) return;
    orderedNodes.forEach(ch => container.appendChild(ch));
  }

  function sortChapters() {
    const list = root.querySelector("[data-hw-chapter-list]");
    if (!list) return;

    const search = root.querySelector("[data-hw-chapter-search]");
    const query = search ? search.value.trim().toLowerCase() : "";

    const sortFn = (a, b) => {
      if (chapterSortValue === "desc") return Number(b.dataset.date || 0) - Number(a.dataset.date || 0);
      if (chapterSortValue === "title") return (a.dataset.title || "").localeCompare(b.dataset.title || "");
      if (chapterSortValue === "likes") return Number(b.dataset.likes || 0) - Number(a.dataset.likes || 0);
      if (chapterSortValue === "chapter-desc") return Number(b.dataset.number || 0) - Number(a.dataset.number || 0);
      if (chapterSortValue === "chapter-asc") return Number(a.dataset.number || 0) - Number(b.dataset.number || 0);
      return Number(a.dataset.date || 0) - Number(b.dataset.date || 0);
    };

    const grouped = list.dataset.volumeGrouped === "1";

    if (!grouped) {
      const chapters = Array.from(list.querySelectorAll(".hw-chapter-item"));
      chapters.forEach(ch => {
        ch.hidden = !!(query && !(ch.dataset.title || "").includes(query));
      });
      reorderIfNeeded(list, chapters.filter(ch => !ch.hidden).sort(sortFn));
      return;
    }

    const wrapVol = list.closest("[data-hw-toc-volumes]");
    let volKey = "all";
    if (wrapVol) {
      const at = wrapVol.querySelector(".hw-toc-volume-tab.is-active");
      volKey = at ? at.getAttribute("data-hw-toc-volume-tab") || "all" : "all";
    }

    const groups = Array.from(list.querySelectorAll("[data-hw-volume-group]"));
    groups.forEach(group => {
      const slug = group.getAttribute("data-hw-toc-volume-slug") || "";
      if (volKey !== "all" && slug !== volKey) {
        group.hidden = true;
        return;
      }
      group.hidden = false;

      const chapterList = group.querySelector("[data-hw-volume-chapter-list]");
      if (!chapterList) return;

      const arcGroups = Array.from(chapterList.querySelectorAll("[data-hw-arc-group]"));
      if (arcGroups.length) {
        arcGroups.forEach(arcGroup => {
          const arcList = arcGroup.querySelector("[data-hw-arc-chapter-list]");
          if (!arcList) return;
          const chapters = Array.from(arcList.querySelectorAll(".hw-chapter-item"));
          chapters.forEach(ch => {
            ch.hidden = !!(query && !(ch.dataset.title || "").includes(query));
          });
          const visible = chapters.filter(ch => !ch.hidden).sort(sortFn);
          reorderIfNeeded(arcList, visible);
          arcGroup.hidden = visible.length === 0;
        });
        group.hidden = arcGroups.every(arcGroup => arcGroup.hidden);
        return;
      }

      const chapters = Array.from(chapterList.querySelectorAll(".hw-chapter-item"));
      chapters.forEach(ch => {
        ch.hidden = !!(query && !(ch.dataset.title || "").includes(query));
      });

      const visible = chapters.filter(ch => !ch.hidden).sort(sortFn);
      reorderIfNeeded(chapterList, visible);
      group.hidden = visible.length === 0;
    });
  }

  function setupTocVolumeTabs() {
    const wrap = root.querySelector("[data-hw-toc-volumes]");
    if (!wrap) return;
    if (wrap.dataset.hwTocVolumeTabsBound === "1") return;
    wrap.dataset.hwTocVolumeTabsBound = "1";
    wrap.addEventListener("click", e => {
      const tab = e.target.closest("[data-hw-toc-volume-tab]");
      if (!tab || !wrap.contains(tab)) return;
      e.preventDefault();
      const key = tab.getAttribute("data-hw-toc-volume-tab") || "all";
      wrap.querySelectorAll("[data-hw-toc-volume-tab]").forEach(btn => {
        const on = btn === tab;
        btn.classList.toggle("is-active", on);
        btn.setAttribute("aria-selected", on ? "true" : "false");
      });
      sortChapters();
    });
  }

  portalModals();
  initStars();

  const chapterSearch = root.querySelector("[data-hw-chapter-search]");
  let chapterSearchTimer = 0;
  if (chapterSearch) {
    chapterSearch.addEventListener("input", function () {
      window.clearTimeout(chapterSearchTimer);
      chapterSearchTimer = window.setTimeout(sortChapters, 150);
    });
  }
  setupTocVolumeTabs();
  sortChapters();

  let reviewFilterValue = "all";
  let reviewSortValue = "helpful";
  let reviewsLoading = false;

  function syncReviewsLoadMore(data) {
    const moreWrap = root.querySelector("[data-hw-reviews-more]");
    if (!moreWrap) return;
    const moreBtn = moreWrap.querySelector("[data-hw-action='load-more-reviews']");
    const hasMore = Boolean(data && data.has_more);
    const nextPage = data && data.next_page ? parseInt(String(data.next_page), 10) : 0;
    moreWrap.hidden = !hasMore || !nextPage;
    if (moreBtn) {
      moreBtn.disabled = false;
      moreBtn.textContent = "Load more reviews";
      if (nextPage > 0) {
        moreBtn.dataset.nextPage = String(nextPage);
      }
    }
  }

  async function fetchStoryReviewsPage(page, append) {
    const list = root.querySelector(".hw-tab-panel[data-panel='reviews'] .hw-review-list");
    if (!list || !hasCore || reviewsLoading) return false;
    const moreBtn = root.querySelector("[data-hw-action='load-more-reviews']");
    const perPage = Math.max(1, Math.min(25, parseInt(list.dataset.reviewPerPage || "10", 10) || 10));
    reviewsLoading = true;
    if (moreBtn) {
      moreBtn.disabled = true;
      moreBtn.textContent = "Loading…";
    }
    try {
      const res = await post("hw_get_story_reviews", {
        page: String(Math.max(1, parseInt(String(page || 1), 10) || 1)),
        per_page: String(perPage),
        sort: reviewSortValue,
        filter: reviewFilterValue
      });
      if (!res || !res.success || !res.data) {
        if (moreBtn) {
          moreBtn.disabled = false;
          moreBtn.textContent = "Load more reviews";
        }
        return false;
      }

      const tpl = document.createElement("template");
      tpl.innerHTML = String(res.data.html || "");
      const incoming = Array.from(tpl.content.querySelectorAll(".hw-review-card"));

      if (!append) {
        list.innerHTML = "";
        if (!incoming.length) {
          const empty = document.createElement("p");
          empty.className = "hw-empty";
          empty.textContent = "No reviews yet.";
          list.appendChild(empty);
        }
      }

      const existingIds = new Set();
      if (append) {
        list.querySelectorAll(".hw-review-card[data-review-id]").forEach(node => {
          if (node.dataset.reviewId) existingIds.add(node.dataset.reviewId);
        });
      }

      incoming.forEach(card => {
        const rid = card.dataset.reviewId || "";
        if (append && rid && existingIds.has(rid)) return;
        if (rid) existingIds.add(rid);
        list.appendChild(card);
      });

      list.dataset.reviewPage = String(res.data.page || page || 1);
      if (typeof res.data.total === "number") {
        list.dataset.reviewTotal = String(res.data.total);
      }
      syncReviewsLoadMore(res.data);
      return true;
    } catch (err) {
      console.error("Load reviews error:", err);
      if (moreBtn) {
        moreBtn.disabled = false;
        moreBtn.textContent = "Load more reviews";
      }
      return false;
    } finally {
      reviewsLoading = false;
    }
  }

  function reviewsNeedServerRequery() {
    const list = root.querySelector(".hw-tab-panel[data-panel='reviews'] .hw-review-list");
    if (!list || !hasCore) return false;
    const total = parseInt(list.dataset.reviewTotal || "0", 10) || 0;
    const loaded = list.querySelectorAll(".hw-review-card").length;
    return total > loaded;
  }

  function sortAndFilterReviews() {
    const list = root.querySelector(".hw-tab-panel[data-panel='reviews'] .hw-review-list");
    if (!list) return;

    const cards = Array.from(list.querySelectorAll(".hw-review-card"));
    cards.forEach(card => {
      const score = Number(card.dataset.reviewScore || 0);
      const written = card.dataset.reviewWritten === "1";

      let visible = true;
      if (reviewFilterValue === "written") visible = written;
      if (reviewFilterValue === "positive") visible = score >= 4;

      card.hidden = !visible;
    });

    const visibleCards = cards.filter(card => !card.hidden);
    visibleCards.sort((a, b) => {
      if (reviewSortValue === "recent") return Number(b.dataset.reviewDate || 0) - Number(a.dataset.reviewDate || 0);
      if (reviewSortValue === "rating") return Number(b.dataset.reviewScore || 0) - Number(a.dataset.reviewScore || 0);
      if (reviewSortValue === "critical") return Number(a.dataset.reviewScore || 0) - Number(b.dataset.reviewScore || 0);
      return Number(b.dataset.reviewHelpful || 0) - Number(a.dataset.reviewHelpful || 0);
    });
    visibleCards.forEach(card => list.appendChild(card));
  }
  sortAndFilterReviews();

  function setupFeaturedReviews() {
    const featured = root.querySelector("[data-hw-featured-reviews]");
    if (!featured) return;

    const cards = Array.from(featured.querySelectorAll("[data-featured-review-card]"));
    const dotsWrap = featured.querySelector("[data-hw-featured-dots]");
    let active = 0;

    if (!cards.length) return;

    function show(index) {
      active = (index + cards.length) % cards.length;

      cards.forEach((card, i) => {
        card.classList.toggle("is-active", i === active);
      });

      if (dotsWrap) {
        dotsWrap.querySelectorAll("[data-featured-dot]").forEach((dot, i) => {
          dot.classList.toggle("is-active", i === active);
        });
      }
    }

    if (dotsWrap) {
      dotsWrap.innerHTML = cards
        .map((_, i) => `<button type="button" data-featured-dot="${i}" aria-label="Show review ${i + 1}"></button>`)
        .join("");

      dotsWrap.addEventListener("click", function (e) {
        const dot = e.target.closest("[data-featured-dot]");
        if (!dot) return;
        show(Number(dot.dataset.featuredDot || 0));
      });
    }

    show(0);

    if (cards.length > 1) {
      setInterval(() => show(active + 1), 6500);

      let startX = 0;
      let startY = 0;
      let locked = "";
      featured.addEventListener("touchstart", function (e) {
        if (!e.touches[0]) return;
        startX = e.touches[0].clientX;
        startY = e.touches[0].clientY;
        locked = "";
      }, { passive: true });
      featured.addEventListener("touchmove", function (e) {
        if (!e.touches[0] || locked) return;
        const dx = e.touches[0].clientX - startX;
        const dy = e.touches[0].clientY - startY;
        if (Math.abs(dx) > 10 || Math.abs(dy) > 10) {
          locked = Math.abs(dx) > Math.abs(dy) ? "h" : "v";
        }
      }, { passive: true });
      featured.addEventListener("touchend", function (e) {
        if (locked !== "h" || !e.changedTouches[0]) return;
        const dx = e.changedTouches[0].clientX - startX;
        if (dx <= -42) show(active + 1);
        else if (dx >= 42) show(active - 1);
      }, { passive: true });
    }
  }

  setupFeaturedReviews();

  document.addEventListener("click", async function (e) {
    const target = e.target;

    if (!isInsideStorySystem(target)) {
      closeDropdowns();
      return;
    }

    if (
      activeDropdown &&
      !target.closest(".hw-body-dropdown") &&
      !target.closest("[data-hw-action='toggle-status-menu']") &&
      !target.closest("[data-hw-action='toggle-custom-list-menu']") &&
      !target.closest("[data-hw-action='toggle-sort-menu']") &&
      !target.closest("[data-hw-action='toggle-review-filter-menu']") &&
      !target.closest("[data-hw-action='toggle-review-sort-menu']")
    ) {
      closeDropdowns();
    }

    const tabBtn = target.closest("[data-tab]");
    if (tabBtn && root.contains(tabBtn)) {
      const tab = tabBtn.dataset.tab;

      root.querySelectorAll("[data-tab]").forEach(btn => {
        btn.classList.toggle("is-active", btn === tabBtn);
        btn.setAttribute("aria-selected", btn === tabBtn ? "true" : "false");
      });

      root.querySelectorAll("[data-panel]").forEach(panel => {
        panel.classList.toggle("is-active", panel.dataset.panel === tab);
      });

      closeDropdowns();
      return;
    }

    const starBtn = target.closest("[data-star]");
    if (starBtn) {
      const slider = starBtn.closest("[data-hw-star-slider]");
      if (slider) {
        e.preventDefault();
        setStars(slider, Number(starBtn.dataset.star || 5));
        return;
      }
    }

    const btn = target.closest("[data-hw-action]");
    if (!btn) return;

    const action = btn.dataset.hwAction;

    if (action === "toggle-status-menu") {
      e.preventDefault();

      const wrap = btn.closest("[data-hw-reader-status]");
      const menu = wrap ? wrap.querySelector(".hw-status-menu") : null;
      if (!wrap || !menu) return;

      openDropdown(btn, wrap, menu, "[data-hw-reader-status]", 260);
      return;
    }

    if (action === "toggle-custom-list-menu") {
      e.preventDefault();

      const wrap = btn.closest("[data-hw-custom-lists]");
      const menu = wrap ? wrap.querySelector(".hw-list-menu") : null;
      if (!wrap || !menu) return;

      openDropdown(btn, wrap, menu, "[data-hw-custom-lists]", 300);
      renderCustomLists();
      return;
    }

    if (action === "set-reader-status") {
      e.preventDefault();

      const status = btn.dataset.status;

      try {
        const res = await post("hw_set_reader_status", { status });

        if (!res.success) {
          alert(res.data?.message || "Could not update reader status.");
          return;
        }

        const label = document.querySelector("[data-hw-status-label]");
        if (label) {
          label.textContent = (!status || status === "none") ? labels.none : (labels[status] || labels.none);
          label.dataset.status = status || "none";
        }

        if (res.data) {
          Object.entries(res.data).forEach(([key, value]) => {
            const countEl = root.querySelector(`[data-hw-status-count="${key}"]`);
            if (countEl) countEl.textContent = value;
          });
        }

        pulseAction(btn);
        showInlineFeedback(btn, "Updated");
        closeDropdowns();
      } catch (err) {
        console.error("Reader status error:", err);
      }

      return;
    }

    if (action === "create-custom-list") {
      e.preventDefault();

      const input = document.querySelector("[data-hw-new-list-name]");
      const name = input ? input.value.trim() : "";

      if (!name) {
        alert("Enter a list name first.");
        return;
      }

      try {
        const res = await post("hw_create_custom_list", { name });

        if (!res.success) {
          alert(res.data?.message || "Could not create list.");
          return;
        }

        input.value = "";
        renderCustomLists();
      } catch (err) {
        console.error("Create list error:", err);
      }

      return;
    }

    if (action === "toggle-custom-list-story") {
      e.preventDefault();

      const listId = btn.dataset.listId;
      if (!listId) return;

      try {
        const res = await post("hw_toggle_custom_list_story", { list_id: listId });

        if (!res.success) {
          alert(res.data?.message || "Could not update list.");
          return;
        }

        renderCustomLists();
      } catch (err) {
        console.error("Toggle custom list error:", err);
      }

      return;
    }

    if (action === "toggle-interaction") {
      e.preventDefault();

      const type = btn.dataset.type;
      if (!type) return;

      btn.disabled = true;

      try {
        const res = await post("hw_toggle_interaction", { type });

        if (!res.success) {
          alert(res.data?.message || "Could not update.");
          return;
        }

        btn.classList.toggle("is-active", !!res.data.active);

        const label = btn.querySelector(".hw-action-label");
        if (label) {
          if (type === "follow") label.textContent = res.data.active ? "Following" : "Follow";
        }
        pulseAction(btn);
        showInlineFeedback(btn, res.data.active ? "Added" : "Removed");
      } catch (err) {
        console.error("Follow/favorite error:", err);
      } finally {
        btn.disabled = false;
      }

      return;
    }

    if (action === "toggle-sort-menu") {
      e.preventDefault();

      const wrap = btn.closest("[data-hw-sort-dropdown]");
      const menu = wrap ? wrap.querySelector(".hw-sort-menu") : null;
      if (!wrap || !menu) return;

      const wasOpen = wrap.classList.contains("is-open");
      closeDropdowns();

      wrap.classList.toggle("is-open", !wasOpen);
      hasOpenMenu = !wasOpen;
      return;
    }

    if (action === "toggle-review-filter-menu") {
      e.preventDefault();
      const wrap = btn.closest("[data-hw-review-filter-dropdown]");
      const menu = wrap ? wrap.querySelector("[data-hw-review-filter-menu]") : null;
      if (!wrap || !menu) return;
      openDropdown(btn, wrap, menu, "[data-hw-review-filter-dropdown]", 180);
      return;
    }

    if (action === "toggle-review-sort-menu") {
      e.preventDefault();
      const wrap = btn.closest("[data-hw-review-sort-dropdown]");
      const menu = wrap ? wrap.querySelector("[data-hw-review-sort-menu]") : null;
      if (!wrap || !menu) return;
      openDropdown(btn, wrap, menu, "[data-hw-review-sort-dropdown]", 180);
      return;
    }

    if (action === "set-review-filter") {
      e.preventDefault();
      reviewFilterValue = btn.dataset.reviewFilter || "all";
      const label = root.querySelector("[data-hw-review-filter-label]");
      if (label) label.textContent = btn.textContent.trim();
      root.querySelectorAll("[data-hw-action='set-review-filter']").forEach(option => {
        option.classList.toggle("is-active", option === btn);
      });
      if (reviewsNeedServerRequery()) {
        await fetchStoryReviewsPage(1, false);
      } else {
        sortAndFilterReviews();
      }
      closeDropdowns();
      return;
    }

    if (action === "set-review-sort") {
      e.preventDefault();
      reviewSortValue = btn.dataset.reviewSort || "helpful";
      const label = root.querySelector("[data-hw-review-sort-label]");
      if (label) label.textContent = btn.textContent.trim();
      root.querySelectorAll("[data-hw-action='set-review-sort']").forEach(option => {
        option.classList.toggle("is-active", option === btn);
      });
      if (reviewsNeedServerRequery()) {
        await fetchStoryReviewsPage(1, false);
      } else {
        sortAndFilterReviews();
      }
      closeDropdowns();
      return;
    }

    if (action === "load-more-reviews") {
      e.preventDefault();
      const nextPage = parseInt(btn.dataset.nextPage || "2", 10) || 2;
      await fetchStoryReviewsPage(nextPage, true);
      return;
    }

    if (action === "set-chapter-sort") {
      e.preventDefault();

      chapterSortValue = btn.dataset.sort || "asc";

      root.querySelectorAll("[data-hw-action='set-chapter-sort']").forEach(option => {
        option.classList.toggle("is-active", option === btn);
      });

      sortChapters();
      closeDropdowns();
      return;
    }

    if (action === "toggle-chapter-like") {
      e.preventDefault();

      const chapterId = btn.dataset.chapterId;
      if (!chapterId) return;

      try {
        const res = await post("hw_toggle_chapter_like", { chapter_id: chapterId });

        if (!res.success) {
          alert(res.data?.message || "Could not like chapter.");
          return;
        }

        btn.classList.toggle("is-active", !!res.data.active);

        const countEl = root.querySelector(`[data-hw-chapter-like-count="${chapterId}"]`);
        const newCount = res.data.like_count ?? res.data.count;

        if (countEl && newCount !== undefined) {
          countEl.textContent = newCount;
        }

        const item = btn.closest(".hw-chapter-item");
        if (item && newCount !== undefined) {
          item.dataset.likes = newCount;
        }
        pulseAction(btn);
        showInlineFeedback(btn, res.data.active ? "Liked" : "Unliked");
      } catch (err) {
        console.error("Chapter like error:", err);
      }

      return;
    }

    if (action === "vote-review" || action === "toggle-review-upvote") {
      e.preventDefault();

      const reviewId = btn.dataset.reviewId;
      const voteValue = btn.dataset.voteValue || 1;

      if (!reviewId) return;

      try {
        const res = await post("hw_vote_review", {
          review_id: reviewId,
          vote_value: voteValue,
          value: voteValue
        });

        if (!res.success) {
          alert(res.data?.message || "Could not vote.");
          return;
        }

        const score = res.data.net_score ?? res.data.score ?? res.data.upvotes;

        document
          .querySelectorAll(`[data-hw-review-net-score="${reviewId}"], [data-hw-review-upvote-count="${reviewId}"]`)
          .forEach(el => {
            if (score !== undefined) el.textContent = score;
          });

        document
          .querySelectorAll(`[data-review-id="${reviewId}"][data-hw-action="vote-review"]`)
          .forEach(voteBtn => voteBtn.classList.remove("is-active"));

        if (Number(res.data.active || 0) !== 0) {
          document
            .querySelectorAll(`[data-review-id="${reviewId}"][data-hw-action="vote-review"][data-vote-value="${res.data.active}"]`)
            .forEach(voteBtn => voteBtn.classList.add("is-active"));
        }
        pulseAction(btn);
      } catch (err) {
        console.error("Review vote error:", err);
      }

      return;
    }

    if (action === "open-review-modal") {
      e.preventDefault();
      closeDropdowns();
      openModal("[data-hw-review-modal]");
      return;
    }

    if (action === "close-review-modal") {
      e.preventDefault();
      closeModals();
      return;
    }

    if (action === "open-cover-modal") {
      e.preventDefault();
      closeDropdowns();
      openModal("[data-hw-cover-modal]");
      return;
    }

    if (action === "close-cover-modal") {
      e.preventDefault();
      closeModals();
      return;
    }

    if (action === "open-boost-modal") {
      e.preventDefault();
      closeDropdowns();
      openModal("[data-hw-boost-modal]");
      return;
    }

    if (action === "close-boost-modal") {
      e.preventDefault();
      closeModals();
      return;
    }

    if (action === "open-tip-modal") {
      e.preventDefault();
      closeDropdowns();
      openModal("[data-hw-tip-modal]");
      return;
    }

    if (action === "close-tip-modal") {
      e.preventDefault();
      closeModals();
      return;
    }

    if (action === "art-close-lightbox") {
      e.preventDefault();
      closeModals();
      return;
    }

    if (action === "open-description-modal") {
      e.preventDefault();
      closeDropdowns();
      openModal("[data-hw-description-modal]");
      return;
    }

    if (action === "close-description-modal") {
      e.preventDefault();
      closeModals();
      return;
    }

    if (action === "open-rating-modal") {
      e.preventDefault();
      closeDropdowns();
      openModal("[data-hw-rating-modal]");
      return;
    }

    if (action === "open-art-submit-modal") {
      e.preventDefault();
      closeDropdowns();
      openModal("[data-hw-art-submit-modal]");
      return;
    }

    if (action === "close-art-submit-modal") {
      e.preventDefault();
      closeModals();
      return;
    }

    if (action === "close-rating-modal") {
      e.preventDefault();
      closeModals();
      return;
    }
  });

  document.addEventListener("keydown", function (e) {
    if (e.key === "Tab") {
      const modal = document.querySelector(storyModalOpenSelector());
      if (!modal) return;
      const items = modalFocusables(modal);
      if (!items.length) return;
      const first = items[0];
      const last = items[items.length - 1];
      const inside = modal.contains(document.activeElement);
      if (e.shiftKey && (!inside || document.activeElement === first)) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && (!inside || document.activeElement === last)) {
        e.preventDefault();
        first.focus();
      }
      return;
    }
    if (e.key === "Escape") {
      closeDropdowns();
      closeModals();
    }
  });

  document.addEventListener("scroll", function () {
    if (!hasOpenMenu) return;
    closeDropdowns();
  }, { passive: true, capture: true });

  document.querySelectorAll("[data-hw-review-form]").forEach(form => {
    form.addEventListener("submit", async function (e) {
      e.preventDefault();
      if (!hasCore) return;

      const message = document.querySelector("[data-hw-review-message]");
      if (message) message.textContent = "Submitting...";

      const formData = new FormData(form);
      formData.append("action", "hw_submit_review");
      formData.append("nonce", HearthwriteCore.nonce);
      formData.append("story_id", storyId);

      try {
        const res = await fetch(HearthwriteCore.ajaxUrl, {
          method: "POST",
          credentials: "same-origin",
          body: formData
        }).then(r => r.json());

        if (!res.success) {
          if (message) message.textContent = res.data?.message || "Review could not be submitted.";
          return;
        }

        if (message) message.textContent = "Review submitted.";

        setTimeout(() => {
          window.location.reload();
        }, 650);
      } catch (err) {
        console.error("Review submit error:", err);
        if (message) message.textContent = "Error submitting review.";
      }
    });
  });

  const artRoot = root.querySelector("[data-hw-story-art]");
  if (artRoot) {
    const artForm = artRoot.querySelector("[data-hw-art-form]");
    if (artForm) {
      artForm.addEventListener("submit", async function (e) {
        e.preventDefault();
        if (!hasCore) return;
        const message = artForm.querySelector("[data-hw-art-message]");
        if (message) message.textContent = "Submitting...";
        const formData = new FormData(artForm);
        formData.append("action", "hw_story_art_submit");
        formData.append("nonce", HearthwriteCore.nonce);
        formData.append("story_id", storyId);
        if (artForm.querySelector("[name='license_agreed']")?.checked) {
          formData.set("license_agreed", "1");
        }
        if (artForm.querySelector("[name='is_nsfw']")?.checked) {
          formData.set("is_nsfw", "1");
        } else {
          formData.set("is_nsfw", "0");
        }
        const submitBtn = artForm.querySelector("[type='submit']");
        if (submitBtn) submitBtn.disabled = true;
        try {
          const res = await fetch(HearthwriteCore.ajaxUrl, {
            method: "POST",
            credentials: "same-origin",
            body: formData
          }).then(r => r.json());
          if (!res.success) {
            if (submitBtn) submitBtn.disabled = false;
            if (message) message.textContent = res.data?.message || "Could not submit.";
            return;
          }
          if (message) message.textContent = res.data?.message || "Submitted.";
          setTimeout(() => window.location.reload(), 700);
        } catch (err) {
          if (submitBtn) submitBtn.disabled = false;
          if (message) message.textContent = "Error submitting artwork.";
        }
      });
    }
    const cadence = artRoot.querySelector("[data-hw-art-cadence]");
    if (cadence) {
      cadence.addEventListener("change", function () {
        post("hw_story_art_notify_pref", { cadence: cadence.value }).catch(() => {});
      });
    }
    artRoot.addEventListener("click", async function (e) {
      const menuToggle = e.target.closest("[data-hw-action='art-menu-toggle']");
      if (menuToggle && artRoot.contains(menuToggle)) {
        e.preventDefault();
        e.stopPropagation();
        const menu = menuToggle.closest(".hw-story-art__menu");
        const panel = menu ? menu.querySelector(".hw-story-art__menu-panel") : null;
        const open = menuToggle.getAttribute("aria-expanded") === "true";
        artRoot.querySelectorAll(".hw-story-art__menu-toggle").forEach(btn => {
          btn.setAttribute("aria-expanded", "false");
          const p = btn.closest(".hw-story-art__menu")?.querySelector(".hw-story-art__menu-panel");
          if (p) p.hidden = true;
        });
        if (!open && panel) {
          menuToggle.setAttribute("aria-expanded", "true");
          panel.hidden = false;
        }
        return;
      }

      if (!e.target.closest(".hw-story-art__menu")) {
        artRoot.querySelectorAll(".hw-story-art__menu-toggle").forEach(btn => {
          btn.setAttribute("aria-expanded", "false");
          const p = btn.closest(".hw-story-art__menu")?.querySelector(".hw-story-art__menu-panel");
          if (p) p.hidden = true;
        });
      }

      const btn = e.target.closest("[data-hw-action]");
      if (!btn || !artRoot.contains(btn)) return;
      const action = btn.dataset.hwAction;
      if (action === "art-menu-toggle") return;

      if (action === "art-open-lightbox") {
        e.preventDefault();
        const src = btn.getAttribute("data-full-src") || "";
        if (!src) return;
        const lightbox = document.querySelector("[data-hw-art-lightbox]") || artRoot.querySelector("[data-hw-art-lightbox]");
        if (!lightbox) return;
        const img = lightbox.querySelector("[data-hw-art-lightbox-img]");
        const captionEl = lightbox.querySelector("[data-hw-art-lightbox-caption]");
        const caption = btn.getAttribute("data-caption") || "";
        if (img) {
          img.src = src;
          img.alt = caption || "Artwork";
        }
        if (captionEl) {
          captionEl.textContent = caption;
          captionEl.hidden = !caption;
        }
        openModal("[data-hw-art-lightbox]");
        return;
      }

      if (action === "art-close-lightbox") {
        e.preventDefault();
        closeModals();
        return;
      }

      if (action === "art-approve" || action === "art-decline") {
        e.preventDefault();
        const decision = action === "art-approve" ? "approve" : "decline";
        const res = await post("hw_story_art_review", {
          submission_id: btn.getAttribute("data-submission-id") || "0",
          decision
        }).catch(() => null);
        if (res && res.success) {
          window.location.reload();
        }
        return;
      }
      if (action === "art-remove") {
        e.preventDefault();
        const res = await post("hw_story_art_remove", {
          submission_id: btn.getAttribute("data-submission-id") || "0"
        }).catch(() => null);
        if (res && res.success) {
          window.location.reload();
        }
        return;
      }
      if (action === "art-reveal-nsfw") {
        e.preventDefault();
        const wrap = btn.closest("[data-hw-art-nsfw]");
        if (wrap) {
          wrap.classList.remove("is-blurred");
          wrap.classList.add("is-revealed");
          btn.remove();
          wrap.setAttribute("role", "button");
          wrap.setAttribute("tabindex", "0");
          wrap.setAttribute("data-hw-action", "art-open-lightbox");
          wrap.setAttribute("aria-label", "View larger artwork");
        }
        return;
      }
      if (action === "art-report") {
        e.preventDefault();
        const reason = window.prompt("Why are you reporting this artwork?");
        if (!reason) return;
        const res = await post("hw_community_report", {
          target_type: "story_art",
          target_id: btn.getAttribute("data-tab-id") || "0",
          reason
        }).catch(() => null);
        window.alert((res && res.success) ? "Report sent." : ((res && res.data && res.data.message) || "Could not report."));
        return;
      }
      if (action === "art-report-user") {
        e.preventDefault();
        const reason = window.prompt("Why are you reporting this submitter? (spam, inappropriate art, etc.)");
        if (!reason) return;
        const alsoBan = window.confirm("Also stop this user from submitting more art to this story?");
        const res = await post("hw_story_art_mod", {
          mod: alsoBan ? "ban_user" : "report_user",
          submission_id: btn.getAttribute("data-submission-id") || "0",
          user_id: btn.getAttribute("data-submitter-id") || "0",
          story_id: btn.getAttribute("data-story-id") || storyId || "0",
          reason,
          decline: "1"
        }).catch(() => null);
        if (res && res.success) {
          window.location.reload();
        } else {
          window.alert((res && res.data && res.data.message) || "Could not report.");
        }
        return;
      }
      if (action === "art-ban-user") {
        e.preventDefault();
        if (!window.confirm("Stop this user from submitting more artwork to this story?")) return;
        const banReason = window.prompt("Optional note for the report log (leave blank to only block):") || "";
        const res = await post("hw_story_art_mod", {
          mod: "ban_user",
          submission_id: btn.getAttribute("data-submission-id") || "0",
          user_id: btn.getAttribute("data-submitter-id") || "0",
          story_id: btn.getAttribute("data-story-id") || storyId || "0",
          reason: banReason,
          decline: "1"
        }).catch(() => null);
        if (res && res.success) {
          window.location.reload();
        } else {
          window.alert((res && res.data && res.data.message) || "Could not block user.");
        }
        return;
      }
      if (action === "art-unban-user") {
        e.preventDefault();
        const res = await post("hw_story_art_mod", {
          mod: "unban_user",
          story_id: btn.getAttribute("data-story-id") || storyId || "0",
          user_id: btn.getAttribute("data-submitter-id") || "0"
        }).catch(() => null);
        if (res && res.success) {
          window.location.reload();
        }
      }
    });
  }

  const hashedTab = (window.location.hash || "").replace(/^#/, "");
  if (["overview", "stats", "chapters", "reviews", "art", "lore", "community"].includes(hashedTab)) {
    const hashBtn = root.querySelector('[data-tab="' + hashedTab + '"]');
    if (hashBtn) {
      hashBtn.click();
    }
  }

  post("hw_track_story_view").catch(() => {});
});
		  /* HARD RESCUE: Add to List + Reader Status body-level dropdowns */
let hasRescueOpenMenu = false;
document.addEventListener("DOMContentLoaded", function () {
  const root = document.querySelector("[data-hw-story-root]");
  if (!root) return;
  const hasCore = typeof HearthwriteCore !== "undefined";

  const storyId = root.dataset.storyId;
  let openMenu = null;
  let openHome = null;

  function post(action, data = {}) {
    if (!hasCore) {
      return Promise.reject(new Error("HearthwriteCore missing"));
    }
    const body = new FormData();
    body.append("action", action);
    body.append("nonce", HearthwriteCore.nonce);
    body.append("story_id", storyId);
    Object.entries(data).forEach(([k, v]) => body.append(k, v));

    return fetch(HearthwriteCore.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body
    }).then(r => r.json());
  }

  function closeMenu() {
    hasRescueOpenMenu = false;
    if (openMenu && openHome) {
      openMenu.classList.remove("hw-body-dropdown");
      openMenu.removeAttribute("style");
      openHome.appendChild(openMenu);
    }

    openMenu = null;
    openHome = null;

    document.querySelectorAll(".hw-reader-status.is-open, .hw-list-dropdown.is-open")
      .forEach(el => el.classList.remove("is-open"));
  }

  function openMenuAtButton(button, wrapper, menu, minWidth) {
    closeMenu();

    const rect = button.getBoundingClientRect();
    const width = Math.max(rect.width, minWidth);
    let left = rect.left;

    if (left + width > window.innerWidth - 12) {
      left = window.innerWidth - width - 12;
    }

    wrapper.classList.add("is-open");

    openHome = wrapper;
    openMenu = menu;
    hasRescueOpenMenu = true;

    document.body.appendChild(menu);
    menu.classList.add("hw-body-dropdown");

    menu.style.top = `${rect.bottom + 10}px`;
    menu.style.left = `${Math.max(12, left)}px`;
    menu.style.minWidth = `${width}px`;
  }

  async function renderLists() {
    const container = document.querySelector("[data-hw-custom-list-items]");
    if (!container) return;

    container.innerHTML = '<p class="hw-list-empty">Loading lists...</p>';

    const res = await post("hw_get_custom_lists");

    if (!res.success) {
      container.innerHTML = '<p class="hw-list-empty">Could not load lists.</p>';
      return;
    }

    const lists = res.data?.lists || [];

    container.innerHTML = lists.length
      ? lists.map(list => `
          <button type="button" class="${list.active ? "is-active" : ""}" data-hw-action="toggle-custom-list-story" data-list-id="${list.id}">
            ${list.active ? "✓ " : ""}${list.label}
            <small>${list.count || 0}</small>
          </button>
        `).join("")
      : '<p class="hw-list-empty">No custom lists yet. Create one below.</p>';
  }

  document.addEventListener("click", async function (e) {
    const statusToggle = e.target.closest('[data-hw-action="toggle-status-menu"]');
    const listToggle = e.target.closest('[data-hw-action="toggle-custom-list-menu"]');

    if (statusToggle) {
      e.preventDefault();
      e.stopImmediatePropagation();

      const wrap = statusToggle.closest("[data-hw-reader-status]");
      const menu = wrap?.querySelector(".hw-status-menu") || openMenu;
      if (!wrap || !menu) return;

      openMenuAtButton(statusToggle, wrap, menu, 260);
      return;
    }

    if (listToggle) {
      e.preventDefault();
      e.stopImmediatePropagation();

      const wrap = listToggle.closest("[data-hw-custom-lists]");
      const menu = wrap?.querySelector(".hw-list-menu") || openMenu;
      if (!wrap || !menu) return;

      openMenuAtButton(listToggle, wrap, menu, 300);
      renderLists();
      return;
    }

    if (e.target.closest(".hw-body-dropdown")) return;

    if (!e.target.closest("[data-hw-reader-status], [data-hw-custom-lists]")) {
      closeMenu();
    }
  }, true);
});

window.addEventListener("scroll", function () {
  if (!hasRescueOpenMenu) return;
  hasRescueOpenMenu = false;
  document.querySelectorAll(".hw-body-dropdown").forEach(menu => {
    menu.classList.remove("hw-body-dropdown");
    menu.removeAttribute("style");
  });

  document.querySelectorAll(".hw-reader-status.is-open, .hw-list-dropdown.is-open").forEach(el => {
    el.classList.remove("is-open");
  });
}, { passive: true, capture: true });

/* Task 4 — tab UI must work without HearthwriteCore (AJAX features still need Core) */
document.addEventListener("click", function (e) {
  const btn = e.target.closest("[data-hw-story-root] [data-tab]");
  if (!btn) return;

  e.preventDefault();

  const root = btn.closest("[data-hw-story-root]");
  const target = btn.dataset.tab;
  if (!root || !target) return;

  root.querySelectorAll("[data-tab]").forEach((tab) => {
    tab.classList.toggle("is-active", tab === btn);
    tab.setAttribute("aria-selected", tab === btn ? "true" : "false");
  });

  root.querySelectorAll("[data-panel]").forEach((panel) => {
    const active = panel.dataset.panel === target;
    panel.classList.toggle("is-active", active);
    panel.hidden = !active;
  });
});