// @ts-check
const { test, expect } = require("@playwright/test");

const SITE = process.env.HW_SHOT_SITE || "http://localhost/WordPressWebsite";
const COLLECTIONS = `${SITE}/collections/`;

/**
 * Every Collections plank must match the shared kit plank
 * (Critically Acclaimed / .rail-sec .plank) for height + background layers.
 */
test.describe("Collections kit plank", () => {
  test("all planks match kit background and height", async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
    await page.waitForSelector(".rail-sec .plank, .leaders-track > .plank", { timeout: 60_000 });
    await page.evaluate(() => {
      document.documentElement.setAttribute("data-hw-palette", "dark");
      document.documentElement.setAttribute("data-hw-scheme", "dark");
    });
    await page.waitForTimeout(200);

    const report = await page.evaluate(() => {
      const kit = document.querySelector(".rail-sec .rail-track > .plank");
      if (!kit) return { error: "missing kit reference plank" };
      // Normalize lamp position so radial stops match across instances.
      document.querySelectorAll(".hw-h3 .plank").forEach((el) => {
        el.style.setProperty("--lx", "30%");
        el.style.setProperty("--l", "1");
      });
      const kitCs = getComputedStyle(kit);
      const kitTop = kit.querySelector(".top");
      const kitLip = kit.querySelector(".lip");
      if (!kitTop || !kitLip) return { error: "kit plank missing top/lip" };
      const kitTopCs = getComputedStyle(kitTop);
      const kitLipCs = getComputedStyle(kitLip);
      const ref = {
        height: kitCs.height,
        topBg: kitTopCs.backgroundImage,
        lipBg: kitLipCs.backgroundImage,
        topH: kitTopCs.height,
        lipH: kitLipCs.height,
      };
      const planks = [...document.querySelectorAll(".hw-h3 .plank")].map((el, i) => {
        const top = el.querySelector(".top");
        const lip = el.querySelector(".lip");
        const cs = getComputedStyle(el);
        const tcs = top ? getComputedStyle(top) : null;
        const lcs = lip ? getComputedStyle(lip) : null;
        return {
          i,
          where:
            el.closest(".leaders") ? "leaders" :
            el.closest(".rail-sec") ? "rail" :
            el.closest(".spot8a") ? "spotlight" :
            el.closest(".hw-coll-trending") ? "trending" : "other",
          height: cs.height,
          topBg: tcs?.backgroundImage || "",
          lipBg: lcs?.backgroundImage || "",
          topH: tcs?.height || "",
          lipH: lcs?.height || "",
        };
      });
      const covers = [...document.querySelectorAll(".hw-h3 .ccov")].map((el) => {
        const cs = getComputedStyle(el);
        return {
          text: (el.textContent || "").slice(0, 40),
          bg: cs.backgroundImage || cs.backgroundColor,
          color: cs.color,
        };
      });
      return { ref, planks, covers, leadersHasOwnPlanks: !!document.querySelector(".lstage > .plank") };
    });

    expect(report.error, report.error || "").toBeUndefined();
    expect(report.leadersHasOwnPlanks, "leaders must not keep per-card planks").toBe(false);
    expect(report.planks.length).toBeGreaterThan(0);

    for (const p of report.planks) {
      if (p.where === "trending") continue;
      expect(p.height, `${p.where}#${p.i} height`).toBe(report.ref.height);
      expect(p.topH, `${p.where}#${p.i} top height`).toBe(report.ref.topH);
      expect(p.lipH, `${p.where}#${p.i} lip height`).toBe(report.ref.lipH);
      expect(p.topBg, `${p.where}#${p.i} top background`).toBe(report.ref.topBg);
      expect(p.lipBg, `${p.where}#${p.i} lip background`).toBe(report.ref.lipBg);
    }

    // Kit gilt cloth fallback: brown radial + cream text (no near-black / hash dyes).
    for (const c of report.covers) {
      expect(c.bg, `cover "${c.text}"`).toMatch(/4a3428|rgb\(\s*74,\s*52,\s*40\s*\)/i);
    }
  });

  for (const width of [1920, 1600, 1440, 1366, 390]) {
    test(`leaders plank edges match Critically Acclaimed at ${width}px`, async ({ page }) => {
      await page.setViewportSize({ width, height: width <= 390 ? 844 : 900 });
      await page.goto(COLLECTIONS, { waitUntil: "domcontentloaded", timeout: 120_000 });
      await page.waitForSelector(".rail-sec .rail-track > .plank, .leaders-track > .plank", { timeout: 60_000 });
      await page.waitForTimeout(350);

      const edges = await page.evaluate(() => {
        const crit =
          [...document.querySelectorAll(".rail-sec")].find((el) =>
            /critically acclaimed/i.test(el.getAttribute("aria-label") || ""),
          ) || document.querySelector(".rail-sec");
        const kit = crit?.querySelector(".rail-track > .plank");
        const rail = kit?.closest(".rail, .ssclip, .aclip");
        const leaders = document.querySelector(".leaders-track > .plank");
        const snavs = crit ? [...crit.querySelectorAll(".snav")] : [];
        if (!kit || !rail || !leaders) return { error: "missing plank" };
        // Painted Critically Acclaimed shelf = plank ∩ rail clip (not max-content track).
        const pr = kit.getBoundingClientRect();
        const rr = rail.getBoundingClientRect();
        const kitL = Math.max(pr.left, rr.left);
        const kitR = Math.min(pr.right, rr.right);
        const lr = leaders.getBoundingClientRect();
        const segs = [...document.querySelectorAll(".leaders .lseg")].map((el) => {
          const r = el.getBoundingClientRect();
          return { left: r.left, right: r.right, label: el.getAttribute("aria-label") || "" };
        });
        return {
          viewport: window.innerWidth,
          kitL,
          kitR,
          leadL: lr.left,
          leadR: lr.right,
          snavsHidden: snavs.every((el) => el.hidden),
          segs,
        };
      });

      expect(edges.error, edges.error || "").toBeUndefined();
      expect(edges.kitR, `kit right within viewport @${width}`).toBeLessThanOrEqual(edges.viewport + 1);
      expect(edges.leadR, `leaders right within viewport @${width}`).toBeLessThanOrEqual(edges.viewport + 1);
      expect(Math.abs(edges.leadL - edges.kitL), `left @${width} snavsHidden=${edges.snavsHidden}`).toBeLessThanOrEqual(2);
      expect(Math.abs(edges.leadR - edges.kitR), `right @${width} snavsHidden=${edges.snavsHidden}`).toBeLessThanOrEqual(2);
      if (width >= 1180 && edges.segs.length >= 4) {
        for (const seg of edges.segs) {
          expect(seg.left, `${seg.label} left in view @${width}`).toBeGreaterThanOrEqual(-1);
          expect(seg.right, `${seg.label} right in view @${width}`).toBeLessThanOrEqual(edges.viewport + 1);
        }
      }
    });
  }
});
