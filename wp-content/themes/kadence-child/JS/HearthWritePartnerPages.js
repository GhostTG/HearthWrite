(() => {
  const cfg = window.hwPartner || {};
  const i18n = cfg.i18n || {};

  // 1) Interactive Affiliate 12-Month Recurring Earnings Estimator
  const calc = document.querySelector("[data-hw-aff-calc]");
  if (calc) {
    const inR = calc.querySelector('[data-calc-in="readers"]');
    const inA = calc.querySelector('[data-calc-in="authors"]');
    const outR = calc.querySelector('[data-calc-out="readers"]');
    const outA = calc.querySelector('[data-calc-out="authors"]');
    const outM = calc.querySelector('[data-calc-out="monthly"]');
    const outY = calc.querySelector('[data-calc-out="annual"]');

    const fmt = (n) => "$" + Math.round(n).toLocaleString("en-US");
    const update = () => {
      const r = Number(inR ? inR.value : 0);
      const a = Number(inA ? inA.value : 0);
      if (outR) outR.textContent = String(r);
      if (outA) outA.textContent = String(a);
      const lowM = r * 4.99 * 0.2 + a * 9.99 * 0.25;
      const highM = r * 4.99 * 0.25 + a * 9.99 * 0.3;
      if (outM) outM.textContent = `${fmt(lowM)} – ${fmt(highM)} / mo`;
      if (outY) outY.textContent = `${fmt(lowM * 12)} – ${fmt(highM * 12)} / yr`;
    };
    if (inR) inR.addEventListener("input", update);
    if (inA) inA.addEventListener("input", update);
    update();
  }

  // 2) One-Click Talking Points Copy Helpers
  const copyText = async (text) => {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      await navigator.clipboard.writeText(text);
      return;
    }
    const ta = document.createElement("textarea");
    ta.value = text;
    ta.style.position = "fixed";
    ta.style.opacity = "0";
    document.body.appendChild(ta);
    ta.select();
    document.execCommand("copy");
    document.body.removeChild(ta);
  };

  const formatCard = (card) => {
    const title = (card.querySelector("h3")?.textContent || "").trim();
    const bullets = [...card.querySelectorAll("li")].map((li) => `- ${li.textContent.trim()}`);
    return `${title}\n${bullets.join("\n")}`;
  };

  document.querySelectorAll("[data-hw-copy-card]").forEach((btn) => {
    btn.addEventListener("click", async () => {
      const card = btn.closest("[data-hw-tp-card]");
      if (!card) return;
      try {
        await copyText(formatCard(card));
        btn.textContent = i18n.copied || "Copied";
        setTimeout(() => {
          btn.textContent = i18n.copy || "Copy";
        }, 1800);
      } catch {}
    });
  });

  const copyAllBtn = document.querySelector("[data-hw-copy-all]");
  if (copyAllBtn) {
    copyAllBtn.addEventListener("click", async () => {
      const root = document.querySelector("[data-hw-tp-root]");
      if (!root) return;
      const all = [...root.querySelectorAll("[data-hw-tp-card]")].map(formatCard).join("\n\n");
      try {
        await copyText(all);
        copyAllBtn.textContent = i18n.copiedAll || "All talking points copied";
        setTimeout(() => {
          copyAllBtn.textContent = i18n.copyAll || "Copy all talking points";
        }, 2000);
      } catch {}
    });
  }

  // 3) Hardened Affiliate Application AJAX Form
  const form = document.querySelector("[data-hw-aff-form]");
  if (form) {
    const submitBtn = form.querySelector("[data-hw-aff-submit]");
    const statusEl = form.querySelector("[data-hw-aff-status]");

    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      if (!cfg.ajax || !cfg.nonce) return;

      const fd = new FormData(form);
      fd.append("action", "hw_affiliate_apply");
      fd.append("nonce", cfg.nonce);

      if (statusEl) {
        statusEl.textContent = "";
        statusEl.classList.remove("is-error");
      }
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = i18n.submitting || "Submitting...";
      }

      try {
        const res = await fetch(cfg.ajax, { method: "POST", body: fd, credentials: "same-origin" });
        const json = await res.json();
        if (json && json.success) {
          if (statusEl) {
            statusEl.textContent = json.data?.message || "Application received.";
          }
          form.reset();
        } else {
          if (statusEl) {
            statusEl.textContent = json?.data?.message || i18n.errGeneric || "Something went wrong.";
            statusEl.classList.add("is-error");
          }
        }
      } catch {
        if (statusEl) {
          statusEl.textContent = i18n.errGeneric || "Something went wrong.";
          statusEl.classList.add("is-error");
        }
      } finally {
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.textContent = i18n.submit || "Submit Application";
        }
      }
    });
  }

  // 4) Interactive B-Roll Chapter-Jump & Active Row Sync
  const video = document.querySelector("[data-hw-broll-video]");
  const clipRows = [...document.querySelectorAll("[data-hw-clip-row]")];
  if (video && clipRows.length) {
    const playerWrap = document.querySelector("[data-hw-broll-wrap]") || video;
    const prefersReducedMotion = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    let activeRow = null;

    const setActiveRow = (target) => {
      if (activeRow === target) return;
      clipRows.forEach((row) => {
        const isOn = row === target;
        row.classList.toggle("is-active", isOn);
        const btn = row.querySelector("[data-hw-jump-sec]");
        if (btn) {
          if (isOn) btn.setAttribute("aria-current", "true");
          else btn.removeAttribute("aria-current");
        }
      });
      activeRow = target;
    };

    const syncRowToTime = (sec) => {
      let matched = null;
      for (let i = 0; i < clipRows.length; i += 1) {
        const row = clipRows[i];
        const start = Number(row.getAttribute("data-hw-clip-start") || 0);
        const end = Number(row.getAttribute("data-hw-clip-end") || 0);
        const isLast = i === clipRows.length - 1;
        if (sec >= start && (sec < end || (isLast && sec <= end + 0.5))) {
          matched = row;
          break;
        }
      }
      setActiveRow(matched);
    };

    const seekAndPlay = (sec) => {
      const doSeek = () => {
        try {
          video.currentTime = sec;
        } catch {}
        const p = video.play();
        if (p && typeof p.catch === "function") p.catch(() => {});
      };
      if (video.readyState >= 1) {
        doSeek();
      } else {
        video.addEventListener("loadedmetadata", doSeek, { once: true });
        video.load();
      }
    };

    clipRows.forEach((row) => {
      const btn = row.querySelector("[data-hw-jump-sec]");
      if (!btn) return;
      btn.addEventListener("click", () => {
        const sec = Number(btn.getAttribute("data-hw-jump-sec"));
        if (!Number.isFinite(sec) || sec < 0) return;
        setActiveRow(row);
        seekAndPlay(sec);
        const rect = playerWrap.getBoundingClientRect();
        if (rect.top < 72 || rect.bottom > window.innerHeight) {
          playerWrap.scrollIntoView({
            behavior: prefersReducedMotion ? "auto" : "smooth",
            block: "center",
          });
        }
      });
    });

    video.addEventListener("timeupdate", () => syncRowToTime(video.currentTime));
    video.addEventListener("seeked", () => syncRowToTime(video.currentTime));
  }
})();
