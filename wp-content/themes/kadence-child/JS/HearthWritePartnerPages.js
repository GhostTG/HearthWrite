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
})();
