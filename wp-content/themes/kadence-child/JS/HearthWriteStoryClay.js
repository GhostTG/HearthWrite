(function () {
  "use strict";

  var root = document.querySelector("[data-hw-story-root]");
  if (!root) return;

  /* Viewport-proportional cinematic zoom (matches shared cinematicViewport.ts). */
  function applyCinematicZoom() {
    var vw = window.innerWidth;
    var vh = window.innerHeight;
    if (vw >= 1560) {
      var byWidth = (vw - 112) / 1600;
      var byHeight = Math.max(0.95, (vh - 64) / 985);
      var z = Math.max(0.95, Math.min(1.55, Math.min(byWidth, byHeight)));
      root.style.setProperty("--cin-zoom", z.toFixed(4));
    } else if (vw >= 768 && vh > 500) {
      var bw = Math.min(1, (vw - 48) / 1460);
      var bh = vh < 960 ? Math.min(1, (vh - 56) / 915) : 1;
      var z2 = Math.max(0.80, Math.min(1, Math.min(bw, bh)));
      if (z2 < 0.995) {
        root.style.setProperty("--cin-zoom", z2.toFixed(4));
      } else {
        root.style.removeProperty("--cin-zoom");
      }
    } else {
      root.style.removeProperty("--cin-zoom");
    }
  }
  applyCinematicZoom();
  window.addEventListener("resize", applyCinematicZoom, { passive: true });

  /* Contents pager: shows PAGE_SIZE visible chapter rows at a time. The story
     script owns search/sort/volume visibility through the `hidden` attribute;
     this only toggles .is-paged-out, so the two never fight. */
  function initPager(pager, list) {
    var size = parseInt(pager.getAttribute("data-page-size"), 10) || 20;
    var page = 1;
    var queued = false;

    function visibleRows() {
      return Array.prototype.filter.call(list.querySelectorAll(".hw-chapter-item"), function (row) {
        return !row.closest("[hidden]");
      });
    }

    function pageList(pages) {
      var out = [];
      for (var i = 1; i <= pages; i += 1) {
        if (pages <= 7 || i === 1 || i === pages || Math.abs(i - page) <= 1) out.push(i);
        else if (out[out.length - 1] !== 0) out.push(0);
      }
      return out;
    }

    function button(label, target, opts) {
      var btn = document.createElement("button");
      btn.type = "button";
      btn.textContent = label;
      btn.setAttribute("data-page", String(target));
      if (opts && opts.on) {
        btn.classList.add("is-active");
        btn.setAttribute("aria-current", "page");
      }
      if (opts && opts.label) btn.setAttribute("aria-label", opts.label);
      if (opts && opts.disabled) btn.disabled = true;
      return btn;
    }

    function render(total, pages, start, end) {
      pager.textContent = "";
      if (pages <= 1) {
        pager.hidden = true;
        return;
      }
      pager.hidden = false;
      pager.appendChild(button("\u2039", page - 1, { disabled: page === 1, label: "Previous page" }));
      pageList(pages).forEach(function (n) {
        if (n === 0) {
          var gap = document.createElement("span");
          gap.className = "hw-story-pager__gap";
          gap.textContent = "\u2026";
          pager.appendChild(gap);
        } else {
          pager.appendChild(button(String(n), n, { on: n === page }));
        }
      });
      var range = document.createElement("span");
      range.className = "hw-story-pager__range";
      range.textContent = "Ch. " + (start + 1) + "\u2013" + Math.min(end, total) + " of " + total;
      pager.appendChild(range);
      pager.appendChild(button("\u203a", page + 1, { disabled: page === pages, label: "Next page" }));
    }

    function apply() {
      queued = false;
      var rows = visibleRows();
      var total = rows.length;
      var pages = Math.max(1, Math.ceil(total / size));
      if (page > pages) page = pages;
      var start = (page - 1) * size;
      var end = start + size;
      rows.forEach(function (row, i) {
        row.classList.toggle("is-paged-out", i < start || i >= end);
      });
      list.querySelectorAll("[data-hw-arc-group], [data-hw-volume-group]").forEach(function (group) {
        var shown = Array.prototype.some.call(group.querySelectorAll(".hw-chapter-item"), function (row) {
          return !row.hidden && !row.classList.contains("is-paged-out");
        });
        group.classList.toggle("is-paged-out", !shown && !group.hidden);
      });
      render(total, pages, start, end);
    }

    function queue() {
      if (queued) return;
      queued = true;
      window.requestAnimationFrame(apply);
    }

    pager.addEventListener("click", function (ev) {
      var btn = ev.target.closest("[data-page]");
      if (!btn || btn.disabled) return;
      page = parseInt(btn.getAttribute("data-page"), 10) || 1;
      apply();
      var head = root.querySelector(".hw-story-contents__head");
      if (head && head.getBoundingClientRect().top < 0) head.scrollIntoView({ block: "start" });
    });

    var search = root.querySelector("[data-hw-chapter-search]");
    if (search) {
      search.addEventListener("input", function () {
        page = 1;
        queue();
      });
    }
    root.addEventListener("click", function (ev) {
      if (ev.target.closest("[data-hw-action='set-chapter-sort']")) {
        page = 1;
        queue();
      }
    });

    if ("MutationObserver" in window) {
      new MutationObserver(queue).observe(list, { subtree: true, childList: true, attributes: true, attributeFilter: ["hidden"] });
    }
    apply();
  }

  var pager = root.querySelector("[data-hw-chapter-pager]");
  var chapterList = root.querySelector("[data-hw-chapter-list]");
  if (pager && chapterList) initPager(pager, chapterList);

  var shareBtn = root.querySelector("[data-hw-story-share]");
  if (shareBtn) {
    shareBtn.addEventListener("click", function () {
      var url = window.location.href.split("#")[0];
      var title = shareBtn.getAttribute("data-share-title") || document.title;
      var label = shareBtn.textContent;
      if (navigator.share) {
        navigator.share({ title: title, url: url }).catch(function () {});
        return;
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(function () {
          shareBtn.textContent = "Link copied";
          window.setTimeout(function () { shareBtn.textContent = label; }, 1400);
        }).catch(function () {});
      }
    });
  }

  function wireEmberPresets(form) {
    var input = form.querySelector('[name="amount"]');
    var usd = form.querySelector("[data-hw-ember-usd]");
    var buttons = form.querySelectorAll("[data-hw-ember-preset]");
    if (!input) return;
    function sync() {
      var val = Math.max(0, Number(input.value || 0));
      if (usd) usd.textContent = "≈ $" + (val / 100).toFixed(2);
      buttons.forEach(function (btn) {
        var match = Number(btn.getAttribute("data-hw-ember-preset") || 0) === val;
        btn.classList.toggle("is-selected", match);
      });
    }
    buttons.forEach(function (btn) {
      btn.addEventListener("click", function () {
        input.value = btn.getAttribute("data-hw-ember-preset") || "50";
        sync();
      });
    });
    input.addEventListener("input", sync);
    sync();
  }

  /**
   * Shared Ember transaction celebration (Boost / Tip / future purchases).
   * Spawns rising GPU-accelerated ember sparks, a hearth-glow rim pulse,
   * an animated confirmation banner, and bumps updated stat counters.
   */
  function celebrateEmberTx(panelEl, opts) {
    if (!panelEl) return;
    opts = opts || {};
    var reduced =
      typeof window.matchMedia === "function" &&
      window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    panelEl.classList.remove("is-tx-celebrating");
    void panelEl.offsetWidth;
    panelEl.classList.add("is-tx-celebrating");
    window.setTimeout(function () {
      panelEl.classList.remove("is-tx-celebrating");
    }, 1250);

    // Bump any updated balance/stat pills
    if (Array.isArray(opts.bumpEls)) {
      opts.bumpEls.forEach(function (el) {
        if (!el) return;
        el.classList.remove("hw-tx-bumped");
        void el.offsetWidth;
        el.classList.add("hw-tx-bumped");
        window.setTimeout(function () {
          el.classList.remove("hw-tx-bumped");
        }, 600);
      });
    }

    // Animated confirmation banner in place of plain text msg
    var msgEl = opts.msgEl || null;
    if (msgEl) {
      var prev = msgEl.parentNode && msgEl.parentNode.querySelector(".hw-tx-banner");
      if (prev) prev.remove();
      msgEl.hidden = true;
      var banner = document.createElement("div");
      banner.className = "hw-tx-banner";
      banner.setAttribute("role", "status");
      var amountNum = Number(opts.amount || 0);
      var titleText = opts.title || (opts.kind === "boost"
        ? (amountNum > 0 ? "Boosted +" + amountNum.toLocaleString() + " Embers" : "Story Boosted")
        : (amountNum > 0 ? "Sent " + amountNum.toLocaleString() + " Embers" : "Tip Sent"));
      var subText = opts.message || "";
      banner.innerHTML =
        '<span class="hw-tx-banner__emblem" aria-hidden="true">' +
          '<svg viewBox="0 0 20 20"><path d="M4.5 10.5l3.6 3.6L15.5 6.5"/></svg>' +
        '</span>' +
        '<span class="hw-tx-banner__copy">' +
          '<span class="hw-tx-banner__title"></span>' +
          (subText ? '<span class="hw-tx-banner__sub"></span>' : '') +
        '</span>';
      banner.querySelector(".hw-tx-banner__title").textContent = titleText;
      var subNode = banner.querySelector(".hw-tx-banner__sub");
      if (subNode) subNode.textContent = subText;
      msgEl.insertAdjacentElement("afterend", banner);
    }

    // Rising ember spark burst
    if (reduced) return;
    var oldLayer = panelEl.querySelector(".hw-tx-sparks");
    if (oldLayer) oldLayer.remove();
    var layer = document.createElement("div");
    layer.className = "hw-tx-sparks";
    layer.setAttribute("aria-hidden", "true");
    var count = 18;
    for (var i = 0; i < count; i++) {
      var sp = document.createElement("span");
      sp.className = "hw-tx-spark" + (i % 3 === 0 ? " is-gold" : "");
      var x = 14 + Math.random() * 72;
      var y = 44 + Math.random() * 34;
      var dx = (Math.random() - 0.5) * 110;
      var dy = -(115 + Math.random() * 110);
      var size = 4 + Math.random() * 5;
      var delay = Math.round(Math.random() * 240);
      var dur = 820 + Math.round(Math.random() * 520);
      sp.style.setProperty("--tx-x", x.toFixed(1) + "%");
      sp.style.setProperty("--tx-y", y.toFixed(0) + "px");
      sp.style.setProperty("--tx-dx", dx.toFixed(0) + "px");
      sp.style.setProperty("--tx-dy", dy.toFixed(0) + "px");
      sp.style.setProperty("--tx-size", size.toFixed(1) + "px");
      sp.style.setProperty("--tx-delay", delay + "ms");
      sp.style.setProperty("--tx-dur", dur + "ms");
      layer.appendChild(sp);
    }
    panelEl.appendChild(layer);
    window.setTimeout(function () {
      if (layer.parentNode) layer.remove();
    }, 1700);
  }
  window.hwCelebrateTransaction = celebrateEmberTx;

  var tipForm = document.querySelector("[data-hw-story-tip-form]");
  if (tipForm) {
    wireEmberPresets(tipForm);
    tipForm.addEventListener("submit", function (ev) {
      ev.preventDefault();
      var amountVal = (tipForm.querySelector('[name="amount"]') || {}).value || "0";
      var body = new FormData();
      body.append("action", "hw_create_tip_checkout");
      body.append("nonce", tipForm.getAttribute("data-nonce") || "");
      body.append("story_id", tipForm.getAttribute("data-story-id") || "0");
      body.append("amount", amountVal);
      body.append("note", (tipForm.querySelector('[name="note"]') || {}).value || "");
      var msg = tipForm.querySelector("[data-hw-story-tip-msg]");
      var submit = tipForm.querySelector("[type=submit]");
      var balEl = document.querySelector("[data-hw-tip-balance]");
      var panelEl = tipForm.closest(".hw-story-ember-modal__panel");
      if (submit) submit.disabled = true;
      var prevBanner = tipForm.querySelector(".hw-tx-banner");
      if (prevBanner) prevBanner.remove();
      if (msg) {
        msg.hidden = true;
        msg.textContent = "";
        msg.classList.remove("is-ok");
      }
      fetch(tipForm.getAttribute("data-ajax") || "/wp-admin/admin-ajax.php", {
        method: "POST",
        credentials: "same-origin",
        body: body
      }).then(function (res) { return res.json(); }).then(function (json) {
        var data = (json && json.data) || {};
        var ok = !!(json && json.success);
        if (ok) {
          if (balEl && typeof data.balance !== "undefined") {
            balEl.textContent = Number(data.balance || 0).toLocaleString() + " Embers";
          }
          celebrateEmberTx(panelEl, {
            kind: "tip",
            amount: amountVal,
            message: data.message || "Your Embers have been sent to the author.",
            msgEl: msg,
            bumpEls: [balEl]
          });
          var noteInput = tipForm.querySelector('[name="note"]');
          if (noteInput) noteInput.value = "";
        } else if (msg) {
          msg.hidden = false;
          msg.classList.remove("is-ok");
          msg.textContent = data.message || "Could not send the tip.";
        }
      }).catch(function () {
        if (msg) {
          msg.hidden = false;
          msg.classList.remove("is-ok");
          msg.textContent = "Could not send the tip.";
        }
      }).finally(function () {
        if (submit) submit.disabled = false;
      });
    });
  }

  /* Community tab: Active / New / Top reorders the existing topic rows. */
  var community = root.querySelector("[data-hw-story-community]");
  if (community) {
    var list = community.querySelector("[data-hw-community-list]");
    var sortBar = community.querySelector(".hw-story-community__sort");
    if (list && sortBar) {
      sortBar.addEventListener("click", function (ev) {
        var btn = ev.target.closest("[data-hw-community-sort]");
        if (!btn || !sortBar.contains(btn)) return;
        var mode = btn.getAttribute("data-hw-community-sort") || "active";
        var attr = mode === "new" ? "data-sort-new" : mode === "top" ? "data-sort-top" : "data-sort-active";
        var rows = Array.prototype.slice.call(list.children);
        rows.sort(function (a, b) {
          return (Number(b.getAttribute(attr)) || 0) - (Number(a.getAttribute(attr)) || 0);
        });
        rows.forEach(function (row) {
          list.appendChild(row);
        });
        sortBar.querySelectorAll("[data-hw-community-sort]").forEach(function (el) {
          var on = el === btn;
          el.classList.toggle("is-active", on);
          el.setAttribute("aria-pressed", on ? "true" : "false");
        });
      });
    }

    var spoilerGuardBtn = community.querySelector("[data-hw-spoiler-filter]");
    if (spoilerGuardBtn && list) {
      spoilerGuardBtn.addEventListener("click", function () {
        var nextOn = !spoilerGuardBtn.classList.contains("is-active");
        spoilerGuardBtn.classList.toggle("is-active", nextOn);
        spoilerGuardBtn.setAttribute("aria-pressed", nextOn ? "true" : "false");
        community.setAttribute("data-spoiler-guard", nextOn ? "1" : "0");
        var readerCh = parseInt(community.getAttribute("data-reader-chapter") || "0", 10) || 0;
        list.querySelectorAll(".hw-story-community__row").forEach(function (row) {
          if (row.getAttribute("data-user-unmasked") === "1") return;
          var spCh = parseInt(row.getAttribute("data-spoiler-chapter") || "0", 10) || 0;
          var spTag = row.getAttribute("data-spoiler-tag") === "1";
          var beyond = (spCh > 0 && spCh > readerCh) || (spCh === 0 && spTag);
          row.classList.toggle("is-spoiler-masked", nextOn && beyond);
        });
      });
    }

    community.addEventListener("click", function (ev) {
      var unmask = ev.target.closest("[data-hw-unmask-thread]");
      if (!unmask) return;
      ev.preventDefault();
      var row = unmask.closest(".hw-story-community__row");
      if (row) {
        row.setAttribute("data-user-unmasked", "1");
        row.classList.remove("is-spoiler-masked");
      }
      unmask.hidden = true;
    });
  }

  /* Inline click-to-reveal spoilers + ||spoiler|| composer wrap on Story Page. */
  function toggleInlineSpoiler(sp) {
    var rev = sp.classList.toggle("is-revealed");
    sp.setAttribute("aria-expanded", rev ? "true" : "false");
  }
  root.addEventListener("click", function (ev) {
    var sp = ev.target.closest("[data-hw-spoiler]");
    if (sp) {
      ev.preventDefault();
      toggleInlineSpoiler(sp);
      return;
    }
    var ins = ev.target.closest("[data-hw-insert-spoiler]");
    if (ins) {
      ev.preventDefault();
      var form = ins.closest("form");
      var ta = form ? form.querySelector("textarea") : null;
      if (!ta) return;
      var s = ta.selectionStart || 0;
      var e = ta.selectionEnd || 0;
      var val = ta.value || "";
      var sel = val.slice(s, e) || "spoiler";
      ta.value = val.slice(0, s) + "||" + sel + "||" + val.slice(e);
      ta.focus();
      ta.setSelectionRange(s + 2, s + 2 + sel.length);
      ta.dispatchEvent(new Event("input", { bubbles: true }));
    }
  });
  root.addEventListener("keydown", function (ev) {
    if (ev.key !== "Enter" && ev.key !== " ") return;
    var sp = ev.target.closest("[data-hw-spoiler]");
    if (!sp) return;
    ev.preventDefault();
    toggleInlineSpoiler(sp);
  });

  /* Per-story notification cadence dropdown + Follow visibility sync. */
  var notifyWrap = root.querySelector("[data-hw-story-notify-wrap]");
  if (notifyWrap) {
    var notifySummary = notifyWrap.querySelector("[data-hw-story-notify-summary]");
    function syncNotifyFollowVisibility() {
      var followBtn = root.querySelector(".hw-story-follow");
      if (!followBtn) return;
      var active = followBtn.classList.contains("is-active") || followBtn.getAttribute("aria-pressed") === "true";
      notifyWrap.hidden = !active;
      if (!active) notifyWrap.open = false;
    }
    if ("MutationObserver" in window) {
      root.querySelectorAll(".hw-story-follow").forEach(function (fb) {
        new MutationObserver(syncNotifyFollowVisibility).observe(fb, {
          attributes: true,
          attributeFilter: ["class", "aria-pressed"]
        });
      });
    }
    notifyWrap.addEventListener("click", function (ev) {
      var modeBtn = ev.target.closest("[data-hw-story-notify-mode]");
      if (!modeBtn) return;
      ev.preventDefault();
      var mode = modeBtn.getAttribute("data-hw-story-notify-mode") || "instant";
      var restUrl = notifyWrap.getAttribute("data-rest-url") || "";
      var nonce = notifyWrap.getAttribute("data-nonce") || "";
      var restNonce = notifyWrap.getAttribute("data-rest-nonce") || "";
      var storyId = notifyWrap.getAttribute("data-story-id") || "0";
      if (!restUrl) return;
      notifyWrap.querySelectorAll("[data-hw-story-notify-mode]").forEach(function (b) {
        var on = b === modeBtn;
        b.classList.toggle("is-active", on);
        b.setAttribute("aria-checked", on ? "true" : "false");
      });
      if (notifySummary) {
        notifySummary.textContent =
          mode === "digest" ? "Alerts \u00b7 Weekly" : mode === "mute" ? "Alerts \u00b7 Muted" : "Alerts \u00b7 Instant";
      }
      notifyWrap.open = false;
      var headers = { "Content-Type": "application/json" };
      if (nonce) headers["X-HW-Nonce"] = nonce;
      if (restNonce) headers["X-WP-Nonce"] = restNonce;
      fetch(restUrl, {
        method: "POST",
        credentials: "same-origin",
        headers: headers,
        body: JSON.stringify({ story_id: Number(storyId), mode: mode })
      }).then(function (r) { return r.json(); }).then(function (data) {
        if (data && data.label && notifySummary) {
          notifySummary.textContent = data.label;
        }
      }).catch(function () {});
    });
    document.addEventListener("click", function (ev) {
      if (notifyWrap.open && !notifyWrap.contains(ev.target)) {
        notifyWrap.open = false;
      }
    });
  }

  /* Live scheduled chapter countdown refresh. */
  function refreshScheduledReleasePills() {
    var pills = root.querySelectorAll("[data-hw-release-ts]");
    if (!pills.length) return;
    var nowSec = Math.floor(Date.now() / 1000);
    pills.forEach(function (pill) {
      var ts = parseInt(pill.getAttribute("data-hw-release-ts") || "0", 10);
      if (!ts) return;
      var diff = ts - nowSec;
      if (diff <= 0) {
        pill.textContent = "Next chapter releasing shortly";
        return;
      }
      var d = Math.floor(diff / 86400);
      var h = Math.floor((diff % 86400) / 3600);
      var m = Math.max(1, Math.floor((diff % 3600) / 60));
      var cd = d > 0 ? (h > 0 ? d + "d " + h + "h" : d + "d") : h > 0 ? h + "h " + m + "m" : m + "m";
      pill.textContent = (pill.textContent || "").replace(/\(in [^)]+\)/, "(in " + cd + ")");
    });
  }
  if (root.querySelector("[data-hw-release-ts]")) {
    window.setInterval(refreshScheduledReleasePills, 30000);
  }

  /* Cover-sampled unclipped radial glow (Mockup 4): samples dominant warm/mineral
     RGB from the hero cover with saturation & lightness clamps, falling back to
     the Clay token --hw-cov-glow-rgb on cross-origin or missing covers. */
  function initCoverGlow() {
    var hero = root.querySelector(".hw-story-hero");
    var img = hero ? hero.querySelector(".hw-cover") : null;
    if (!hero || !img) return;

    function sample() {
      if (!img.naturalWidth || !img.naturalHeight) return;
      try {
        var c = document.createElement("canvas");
        c.width = 24;
        c.height = 36;
        var ctx = c.getContext("2d", { willReadFrequently: true });
        if (!ctx) return;
        ctx.drawImage(img, 0, 0, 24, 36);
        var data = ctx.getImageData(0, 0, 24, 36).data;
        var rSum = 0, gSum = 0, bSum = 0, wSum = 0;
        for (var i = 0; i < data.length; i += 4) {
          if (data[i + 3] < 200) continue;
          var r = data[i], g = data[i + 1], b = data[i + 2];
          var max = Math.max(r, g, b), min = Math.min(r, g, b);
          var lum = (max + min) / 510;
          if (lum < 0.14 || lum > 0.88) continue;
          var sat = max === min ? 0 : (max - min) / (lum > 0.5 ? (510 - max - min) : (max + min));
          var weight = 0.25 + sat * 2.2;
          rSum += r * weight;
          gSum += g * weight;
          bSum += b * weight;
          wSum += weight;
        }
        if (wSum <= 0) return;
        var rAvg = rSum / wSum, gAvg = gSum / wSum, bAvg = bSum / wSum;
        /* Gently lift very dark averages and dampen neon peaks to stay within Clay mineral harmony. */
        var avgMax = Math.max(rAvg, gAvg, bAvg, 1);
        var targetPeak = Math.max(135, Math.min(220, avgMax));
        var scale = targetPeak / avgMax;
        var rOut = Math.round(Math.min(235, Math.max(48, rAvg * scale)));
        var gOut = Math.round(Math.min(225, Math.max(42, gAvg * scale)));
        var bOut = Math.round(Math.min(225, Math.max(42, bAvg * scale)));
        hero.style.setProperty("--hw-cover-glow", "rgb(" + rOut + ", " + gOut + ", " + bOut + ")");
      } catch (e) {
        /* Cross-origin or canvas error: CSS falls back cleanly to --hw-cov-glow-rgb. */
      }
    }

    if (img.complete && img.naturalWidth > 0) {
      sample();
    } else {
      img.addEventListener("load", sample, { once: true });
    }
  }
  initCoverGlow();
})();
