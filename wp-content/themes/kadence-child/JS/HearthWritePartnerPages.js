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

  // 3) Instant Self-Serve Affiliate Link Generator & Referral Dashboard
  const hub = document.querySelector("[data-hw-aff-hub]");
  if (hub && cfg.loggedIn) {
    let state = cfg.state && typeof cfg.state === "object" ? cfg.state : null;
    let activeDest = "home";

    const headerPill = hub.querySelector("[data-hw-aff-header-pill]");
    const createWrap = hub.querySelector('[data-hw-aff-state="create"]');
    const dashWrap = hub.querySelector('[data-hw-aff-state="dashboard"]');
    const createForm = hub.querySelector("[data-hw-aff-create-form]");
    const createBtn = hub.querySelector("[data-hw-aff-create-btn]");
    const createStatus = hub.querySelector("[data-hw-aff-create-status]");
    const codeInput = hub.querySelector("[data-hw-aff-code-input]");
    const codePreview = hub.querySelector("[data-hw-aff-code-preview]");
    const suspendedBanner = hub.querySelector("[data-hw-aff-suspended-banner]");
    const destButtons = [...hub.querySelectorAll("[data-hw-aff-dest]")];
    const urlInput = hub.querySelector("[data-hw-aff-url-input]");
    const copyLinkBtn = hub.querySelector("[data-hw-aff-copy-link]");
    const linkStatus = hub.querySelector("[data-hw-aff-link-status]");
    let copyLinkTimer = 0;
    const tierLabelEl = hub.querySelector("[data-hw-aff-tier-label]");
    const tierRatesEl = hub.querySelector("[data-hw-aff-tier-rates]");
    const tierBarEl = hub.querySelector("[data-hw-aff-tier-bar]");
    const tierFillEl = hub.querySelector("[data-hw-aff-tier-fill]");
    const connectPill = hub.querySelector("[data-hw-aff-connect-pill]");
    const minPill = hub.querySelector("[data-hw-aff-min-pill]");
    const connectBtn = hub.querySelector("[data-hw-aff-connect-btn]");
    const payoutBtn = hub.querySelector("[data-hw-aff-payout-btn]");
    const payoutStatus = hub.querySelector("[data-hw-aff-payout-status]");
    const profileForm = hub.querySelector("[data-hw-aff-profile-form]");
    const profilePlatform = hub.querySelector("[data-hw-aff-profile-platform]");
    const profileUrl = hub.querySelector("[data-hw-aff-profile-url]");
    const profileBtn = hub.querySelector("[data-hw-aff-profile-btn]");
    const profileStatus = hub.querySelector("[data-hw-aff-profile-status]");

    const statEls = {};
    hub.querySelectorAll("[data-hw-aff-stat]").forEach((el) => {
      statEls[el.getAttribute("data-hw-aff-stat")] = el;
    });

    const fmtInt = (n) => Math.max(0, Math.round(Number(n) || 0)).toLocaleString("en-US");
    const fmtUsd = (cents) =>
      "$" +
      (Math.max(0, Number(cents) || 0) / 100).toLocaleString("en-US", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
      });

    const setStatus = (el, msg, isError = false) => {
      if (!el) return;
      el.textContent = msg || "";
      el.classList.toggle("is-error", Boolean(isError && msg));
    };

    const postAction = async (action, extra = {}) => {
      if (!cfg.ajax || !cfg.nonce) {
        return { success: false, data: { message: i18n.errGeneric || "Something went wrong." } };
      }
      const fd = new FormData();
      fd.append("action", action);
      fd.append("nonce", cfg.nonce);
      Object.entries(extra).forEach(([k, v]) => {
        if (v !== undefined && v !== null) fd.append(k, String(v));
      });
      const res = await fetch(cfg.ajax, { method: "POST", body: fd, credentials: "same-origin" });
      return res.json();
    };

    const resolveTargetUrl = (destKey, st) => {
      const code = st && typeof st.code === "string" ? st.code : "";
      const targets = st && st.targets && typeof st.targets === "object" ? st.targets : {};
      const bases = cfg.destinations || {};
      const raw =
        (typeof targets[destKey] === "string" && targets[destKey]) ||
        (destKey === "home" && st && typeof st.referral_url === "string" && st.referral_url) ||
        bases[destKey] ||
        cfg.homeUrl ||
        window.location.origin + "/";
      if (!code) return raw;
      try {
        const u = new URL(raw, window.location.origin);
        u.searchParams.set("ref", code);
        return u.toString();
      } catch {
        if (/[?&]ref=/.test(raw)) return raw;
        return raw + (raw.includes("?") ? "&" : "?") + "ref=" + encodeURIComponent(code);
      }
    };

    const syncDestUI = () => {
      destButtons.forEach((btn) => {
        const isOn = btn.getAttribute("data-hw-aff-dest") === activeDest;
        btn.classList.toggle("is-active", isOn);
        btn.setAttribute("aria-pressed", isOn ? "true" : "false");
      });
      if (urlInput && state && state.has_link) {
        urlInput.value = resolveTargetUrl(activeDest, state);
      }
    };

    const renderDashboard = (nextState) => {
      if (!nextState || typeof nextState !== "object") return;
      state = nextState;

      const hasLink = Boolean(state.has_link);
      const isSuspended = state.status === "suspended";
      const isPartner = state.tier === "partner";
      const stats = state.stats || {};
      const rates = state.rates || { reader_pct: isPartner ? 25 : 20, author_pct: isPartner ? 30 : 25 };
      const connect = state.stripe_connect || {};
      const threshold = Math.max(1, Number(stats.partner_threshold) || 25);
      const minCents = Math.max(100, Number(stats.payout_min_cents) || 5000);
      const conversions = Math.max(0, Number(stats.conversions) || 0);
      const payableCents = Math.max(0, Number(stats.payable_cents) || 0);
      const payoutsEnabled = Boolean(connect.payouts_enabled);
      const canPayout = !isSuspended && Boolean(state.can_request_payout);

      if (createWrap) createWrap.hidden = hasLink;
      if (dashWrap) dashWrap.hidden = !hasLink;

      if (headerPill) {
        headerPill.classList.remove("hw-aff-pill--suspended", "hw-aff-pill--partner", "hw-aff-pill--standard");
        if (!hasLink) {
          headerPill.textContent = i18n.instantAccess || "Instant Access";
        } else if (isSuspended) {
          headerPill.textContent = i18n.suspended || "Suspended";
          headerPill.classList.add("hw-aff-pill--suspended");
        } else if (isPartner) {
          headerPill.textContent = i18n.partnerTier || "Partner · 25% / 30%";
          headerPill.classList.add("hw-aff-pill--partner");
        } else {
          headerPill.textContent = i18n.standardTier || "Standard · 20% / 25%";
          headerPill.classList.add("hw-aff-pill--standard");
        }
      }

      if (!hasLink) return;

      if (suspendedBanner) suspendedBanner.hidden = !isSuspended;
      if (copyLinkBtn) copyLinkBtn.disabled = isSuspended;
      if (profileBtn) profileBtn.disabled = isSuspended;

      syncDestUI();

      if (statEls.clicks) statEls.clicks.textContent = fmtInt(stats.clicks);
      if (statEls.signups) statEls.signups.textContent = fmtInt(stats.signups);
      if (statEls.conversions) statEls.conversions.textContent = fmtInt(conversions);
      if (statEls.pending) statEls.pending.textContent = fmtUsd(stats.pending_cents);
      if (statEls.payable) statEls.payable.textContent = fmtUsd(payableCents);
      if (statEls.paid) statEls.paid.textContent = fmtUsd(stats.paid_cents);

      const pct = isPartner ? 100 : Math.min(100, Math.round((conversions / threshold) * 100));
      if (tierLabelEl) {
        tierLabelEl.textContent = isPartner
          ? i18n.partnerUnlocked || "Partner Tier Unlocked"
          : `${conversions} / ${threshold} ${i18n.tierProgressSuffix || "conversions to unlock 25% / 30% Partner tier"}`;
      }
      if (tierRatesEl) {
        tierRatesEl.textContent = `${Number(rates.reader_pct) || 20}% Reader · ${Number(rates.author_pct) || 25}% Author`;
      }
      if (tierBarEl) {
        tierBarEl.setAttribute("aria-valuemax", String(threshold));
        tierBarEl.setAttribute("aria-valuenow", String(Math.min(conversions, threshold)));
      }
      if (tierFillEl) {
        tierFillEl.style.width = `${pct}%`;
      }

      if (connectPill) {
        connectPill.classList.remove("hw-aff-chip--ok", "hw-aff-chip--warn");
        if (!connect.configured) {
          connectPill.textContent = i18n.connectUnavailable || "Stripe Connect Not Configured";
        } else if (payoutsEnabled) {
          connectPill.textContent = i18n.connectReady || "Stripe Payouts Ready";
          connectPill.classList.add("hw-aff-chip--ok");
        } else if (connect.details_submitted || connect.account_id) {
          connectPill.textContent = i18n.connectIncomplete || "Finish Stripe Onboarding";
          connectPill.classList.add("hw-aff-chip--warn");
        } else {
          connectPill.textContent = i18n.connectNone || "Stripe Not Connected";
        }
      }

      if (minPill) {
        const meetsMin = payableCents >= minCents;
        minPill.textContent = meetsMin ? i18n.payoutReady || "Payout Eligible" : i18n.minPayout || "$50 minimum payout";
        minPill.classList.toggle("hw-aff-chip--ok", meetsMin);
      }

      if (connectBtn) {
        connectBtn.hidden = payoutsEnabled;
        connectBtn.disabled = isSuspended;
      }
      if (payoutBtn) {
        payoutBtn.hidden = !payoutsEnabled;
        payoutBtn.disabled = !canPayout;
      }

      if (profilePlatform) profilePlatform.value = state.platform || "";
      if (profileUrl) profileUrl.value = state.channel_url || "";
    };

    // Live handle preview on generator input
    if (codeInput && codePreview) {
      const base = cfg.homeUrl || window.location.origin + "/";
      const fallbackHandle = (state && state.suggested_code) || codeInput.placeholder || i18n.autoHandle || "your-handle";
      const updatePreview = () => {
        const clean = codeInput.value
          .toLowerCase()
          .replace(/[^a-z0-9_-]/g, "")
          .slice(0, 24);
        codePreview.textContent = `${base}?ref=${clean || fallbackHandle}`;
      };
      codeInput.addEventListener("input", updatePreview);
      updatePreview();
    }

    // State 2: Generate link via AJAX and transition in-place to State 3
    if (createForm) {
      createForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        setStatus(createStatus, "");
        if (createBtn) {
          createBtn.disabled = true;
          createBtn.textContent = i18n.generating || "Generating...";
        }
        try {
          const fd = new FormData(createForm);
          const json = await postAction("hw_affiliate_create_link", {
            custom_code: (fd.get("custom_code") || "").toString().trim(),
            platform: (fd.get("platform") || "").toString().trim(),
            channel_url: (fd.get("channel_url") || "").toString().trim(),
          });
          if (json && json.success && json.data && json.data.state) {
            renderDashboard(json.data.state);
            setStatus(linkStatus, json.data.message || i18n.linkCreated || "Your affiliate link is live.");
            if (copyLinkBtn && !copyLinkBtn.disabled) copyLinkBtn.focus();
          } else {
            if (json && json.data && json.data.state && json.data.state.has_link) {
              renderDashboard(json.data.state);
              setStatus(payoutStatus, json.data.message || i18n.errGeneric || "Something went wrong.", true);
            } else {
              setStatus(createStatus, json?.data?.message || i18n.errGeneric || "Something went wrong.", true);
            }
          }
        } catch {
          setStatus(createStatus, i18n.errGeneric || "Something went wrong.", true);
        } finally {
          if (createBtn) {
            createBtn.disabled = false;
            createBtn.textContent = i18n.generate || "Generate My Affiliate Link";
          }
        }
      });
    }

    // State 3: Deep-link destination switcher
    destButtons.forEach((btn) => {
      btn.addEventListener("click", () => {
        const key = btn.getAttribute("data-hw-aff-dest");
        if (!key) return;
        activeDest = key;
        syncDestUI();
      });
    });

    if (urlInput) {
      urlInput.addEventListener("click", () => urlInput.select());
    }

    // State 3: Copy Link button
    if (copyLinkBtn && urlInput) {
      copyLinkBtn.addEventListener("click", async () => {
        if (copyLinkBtn.disabled || !urlInput.value) return;
        try {
          await copyText(urlInput.value);
          copyLinkBtn.textContent = i18n.copied || "Copied";
          clearTimeout(copyLinkTimer);
          copyLinkTimer = window.setTimeout(() => {
            copyLinkBtn.textContent = i18n.copyLink || "Copy Link";
          }, 1800);
        } catch {}
      });
    }

    // State 3: Connect Stripe Payouts
    if (connectBtn) {
      connectBtn.addEventListener("click", async () => {
        if (connectBtn.disabled) return;
        setStatus(payoutStatus, "");
        connectBtn.disabled = true;
        connectBtn.textContent = i18n.connecting || "Connecting...";
        try {
          const json = await postAction("hw_affiliate_connect_stripe");
          if (json && json.success && json.data && typeof json.data.url === "string" && /^https?:\/\//i.test(json.data.url)) {
            window.location.assign(json.data.url);
            return;
          }
          setStatus(payoutStatus, json?.data?.message || i18n.errGeneric || "Something went wrong.", true);
        } catch {
          setStatus(payoutStatus, i18n.errGeneric || "Something went wrong.", true);
        } finally {
          connectBtn.disabled = Boolean(state && state.status === "suspended");
          connectBtn.textContent = i18n.connectStripe || "Connect Stripe Payouts";
        }
      });
    }

    // State 3: Request Payout
    if (payoutBtn) {
      payoutBtn.addEventListener("click", async () => {
        if (payoutBtn.disabled) return;
        setStatus(payoutStatus, "");
        payoutBtn.disabled = true;
        payoutBtn.textContent = i18n.requestingPayout || "Requesting...";
        try {
          const json = await postAction("hw_affiliate_request_payout");
          if (json && json.success) {
            if (json.data && json.data.state) {
              renderDashboard(json.data.state);
            }
            setStatus(payoutStatus, json.data?.message || i18n.payoutSent || "Payout requested.");
          } else {
            setStatus(payoutStatus, json?.data?.message || i18n.errGeneric || "Something went wrong.", true);
          }
        } catch {
          setStatus(payoutStatus, i18n.errGeneric || "Something went wrong.", true);
        } finally {
          payoutBtn.textContent = i18n.requestPayout || "Request Payout";
          if (state) {
            payoutBtn.disabled = state.status === "suspended" || !state.can_request_payout;
          }
        }
      });
    }

    // State 3: Update optional Channel Details
    if (profileForm) {
      profileForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        if (profileBtn && profileBtn.disabled) return;
        setStatus(profileStatus, "");
        if (profileBtn) {
          profileBtn.disabled = true;
          profileBtn.textContent = i18n.saving || "Saving...";
        }
        try {
          const fd = new FormData(profileForm);
          const json = await postAction("hw_affiliate_update_profile", {
            platform: (fd.get("platform") || "").toString().trim(),
            channel_url: (fd.get("channel_url") || "").toString().trim(),
          });
          if (json && json.success) {
            if (json.data && json.data.state) {
              renderDashboard(json.data.state);
            }
            setStatus(profileStatus, json.data?.message || i18n.detailsSaved || "Channel details saved.");
          } else {
            setStatus(profileStatus, json?.data?.message || i18n.errGeneric || "Something went wrong.", true);
          }
        } catch {
          setStatus(profileStatus, i18n.errGeneric || "Something went wrong.", true);
        } finally {
          if (profileBtn) {
            profileBtn.disabled = Boolean(state && state.status === "suspended");
            profileBtn.textContent = i18n.saveDetails || "Save Details";
          }
        }
      });
    }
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
