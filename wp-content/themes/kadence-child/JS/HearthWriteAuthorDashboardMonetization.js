(function () {
  "use strict";

  var root = document.querySelector("[data-hw-studio-mono]");
  if (!root) return;

  var ajax = root.getAttribute("data-ajax") || "/wp-admin/admin-ajax.php";
  var nonce = root.getAttribute("data-nonce") || "";
  var stripeLive = root.getAttribute("data-stripe-live") === "1";
  var payoutBpsRaw = root.getAttribute("data-payout-bps");
  var payoutBps = payoutBpsRaw !== null && payoutBpsRaw !== "" ? Number(payoutBpsRaw) : 0;
  var payoutFreeMinRaw = root.getAttribute("data-payout-free-min");
  var payoutFreeMin = payoutFreeMinRaw !== null && payoutFreeMinRaw !== "" ? Number(payoutFreeMinRaw) : 5000;
  var payoutEarlyFeeRaw = root.getAttribute("data-payout-early-fee-cents");
  var payoutEarlyFeeCents = payoutEarlyFeeRaw !== null && payoutEarlyFeeRaw !== "" ? Number(payoutEarlyFeeRaw) : 250;
  var adsBps = Number(root.getAttribute("data-ads-bps") || 3000);
  var emberCents = Number(root.getAttribute("data-ember-cents") || 1);
  var durationMult = { 7: 1, 14: 1.8, 30: 3.5 };

  function post(action, data) {
    var body = new FormData();
    body.append("action", action);
    body.append("nonce", nonce);
    Object.keys(data || {}).forEach(function (k) {
      body.append(k, data[k]);
    });
    return fetch(ajax, { method: "POST", credentials: "same-origin", body: body }).then(function (r) {
      return r.json();
    });
  }

  function showMsg(sel, text, ok) {
    var el = root.querySelector(sel);
    if (!el) return;
    el.hidden = !text;
    el.textContent = text || "";
    el.classList.toggle("is-ok", !!ok);
  }

  function formatNum(n) {
    try {
      return Number(n).toLocaleString();
    } catch (e) {
      return String(n);
    }
  }

  function updateFeePreview() {
    var form = root.querySelector("[data-hw-mono-payout]");
    var preview = root.querySelector("[data-hw-mono-fee-preview]");
    if (!form || !preview) return;
    var amount = Number((form.querySelector('[name="amount"]') || {}).value || 0);
    var grossCents = amount * emberCents;
    var bpsFee = Math.floor((grossCents * payoutBps) / 10000);
    var earlyFee = amount > 0 && amount < payoutFreeMin ? payoutEarlyFeeCents : 0;
    var netCents = Math.max(0, grossCents - bpsFee - earlyFee);
    var dollars = (netCents / 100).toFixed(2);
    if (payoutBps === 0 && earlyFee === 0) {
      preview.textContent = "You receive ≈ $" + dollars + " (free payout).";
    } else if (payoutBps === 0 && earlyFee > 0) {
      preview.textContent = "You receive ≈ $" + dollars + " after the $" + (earlyFee / 100).toFixed(2) + " early payout fee.";
    } else {
      var pct = (payoutBps / 100).toFixed(payoutBps % 100 === 0 ? 0 : 1);
      preview.textContent = "You receive ≈ $" + dollars + " after the " + pct + "% fee.";
    }
  }

  function updateCampaignMin() {
    var form = root.querySelector("[data-hw-mono-campaign]");
    if (!form) return;
    var place = form.querySelector("[data-hw-mono-placement]");
    var daysEl = form.querySelector("[data-hw-mono-days]");
    var budget = form.querySelector("[data-hw-mono-budget]");
    if (!place || !daysEl) return;
    var opt = place.options[place.selectedIndex];
    var base = Number((opt && opt.getAttribute("data-min")) || 250);
    var effCpm = Number((opt && opt.getAttribute("data-effective-cpm")) || (opt && opt.getAttribute("data-cpm")) || 220);
    var helpText = (opt && opt.getAttribute("data-help")) || "";
    var days = Number(daysEl.value || 14);
    var min = Math.ceil(base * (durationMult[days] || 1));
    if (budget) {
      budget.min = String(min);
      if (Number(budget.value || 0) < min) budget.value = String(min);
    }
    var gross = Number((budget && budget.value) || 0);
    var fee = Math.floor((gross * adsBps) / 10000);
    var working = Math.max(0, gross - fee);
    var estImpr = effCpm > 0 ? Math.floor((working * 1000) / effCpm) : 0;
    var pctEl = form.querySelector("[data-hw-mono-fee-pct]");
    var feeEl = form.querySelector("[data-hw-mono-fee-amt]");
    var deliveryEl = form.querySelector("[data-hw-mono-delivery]");
    var estEl = form.querySelector("[data-hw-mono-est-impr]");
    var helpEl = form.querySelector("[data-hw-mono-placement-help]");
    var pct = (adsBps / 100).toFixed(adsBps % 100 === 0 ? 0 : 1);
    if (pctEl) pctEl.textContent = pct + "%";
    if (feeEl) feeEl.textContent = formatNum(fee);
    if (deliveryEl) deliveryEl.textContent = formatNum(working);
    if (estEl) estEl.textContent = "~" + formatNum(estImpr);
    if (helpEl) helpEl.textContent = helpText;
    updatePromoLivePreview();
  }

  function updatePromoLivePreview() {
    var form = root.querySelector("[data-hw-mono-campaign]");
    var stage = root.querySelector("[data-hw-mono-pv-stage]");
    if (!form || !stage) return;
    var storySel = form.querySelector("[data-hw-mono-story]");
    var placeSel = form.querySelector("[data-hw-mono-placement]");
    var opt = storySel && storySel.options[storySel.selectedIndex];
    var placeOpt = placeSel && placeSel.options[placeSel.selectedIndex];
    var title = (opt && opt.getAttribute("data-title")) || (opt && opt.textContent) || "Your Story";
    var cover = (opt && opt.getAttribute("data-cover")) || "";
    var excerpt = (opt && opt.getAttribute("data-excerpt")) || "";
    var author = (opt && opt.getAttribute("data-author")) || "";
    var genre = (opt && opt.getAttribute("data-genre")) || "";
    var badge = (placeOpt && placeOpt.getAttribute("data-badge")) || "Promoted story";
    var hookVal = ((form.querySelector("[data-hw-mono-hook]") || {}).value || "").trim();

    var badgeEl = stage.querySelector("[data-hw-mono-pv-badge]");
    var titleEl = stage.querySelector("[data-hw-mono-pv-title]");
    var bylineEl = stage.querySelector("[data-hw-mono-pv-byline]");
    var genreEl = stage.querySelector("[data-hw-mono-pv-genre]");
    var hookEl = stage.querySelector("[data-hw-mono-pv-hook]");
    var coverEl = stage.querySelector("[data-hw-mono-pv-cover]");
    var imgEl = stage.querySelector("[data-hw-mono-pv-img]");
    var clothEl = stage.querySelector("[data-hw-mono-pv-cloth]");
    var clothTitleEl = stage.querySelector("[data-hw-mono-pv-cloth-title]");
    var clothAuthorEl = stage.querySelector("[data-hw-mono-pv-cloth-author]");

    if (badgeEl) badgeEl.textContent = badge;
    if (titleEl) titleEl.textContent = title;
    if (bylineEl) {
      bylineEl.textContent = author;
      bylineEl.hidden = !author;
    }
    if (genreEl) {
      genreEl.textContent = genre;
      genreEl.hidden = !genre;
    }
    if (hookEl) {
      hookEl.textContent = hookVal || excerpt;
      hookEl.classList.toggle("is-hook", hookVal.length > 0);
    }
    if (imgEl) {
      if (cover) {
        imgEl.setAttribute("src", cover);
        imgEl.hidden = false;
      } else {
        imgEl.removeAttribute("src");
        imgEl.hidden = true;
      }
    }
    if (coverEl) {
      coverEl.classList.toggle("is-cloth", !cover);
    }
    if (clothEl) clothEl.hidden = !!cover;
    if (clothTitleEl) clothTitleEl.textContent = title;
    if (clothAuthorEl) clothAuthorEl.textContent = author;
  }

  var connectBtn = root.querySelector("[data-hw-mono-connect]");
  if (connectBtn) {
    connectBtn.addEventListener("click", function () {
      showMsg("[data-hw-mono-msg]", "");
      connectBtn.disabled = true;
      post("hw_connect_onboard", {})
        .then(function (json) {
          if (json && json.success && json.data && json.data.url) {
            window.location.href = json.data.url;
            return;
          }
          showMsg("[data-hw-mono-msg]", (json && json.data && json.data.message) || "Could not start Connect.", false);
        })
        .catch(function () {
          showMsg("[data-hw-mono-msg]", "Could not start Connect.", false);
        })
        .finally(function () {
          connectBtn.disabled = !stripeLive;
        });
    });
  }

  var payoutForm = root.querySelector("[data-hw-mono-payout]");
  if (payoutForm) {
    var amountInput = payoutForm.querySelector('[name="amount"]');
    if (amountInput) {
      amountInput.addEventListener("input", updateFeePreview);
      updateFeePreview();
    }
    payoutForm.addEventListener("submit", function (ev) {
      ev.preventDefault();
      var submit = payoutForm.querySelector('button[type="submit"]');
      if (submit && submit.disabled) return;
      showMsg("[data-hw-mono-msg]", "");
      post("hw_request_payout", { amount: amountInput ? amountInput.value : "0" })
        .then(function (json) {
          if (json && json.success) {
            window.location.reload();
            return;
          }
          showMsg("[data-hw-mono-msg]", (json && json.data && json.data.message) || "Payout failed.", false);
        })
        .catch(function () {
          showMsg("[data-hw-mono-msg]", "Payout failed.", false);
        });
    });
  }

  var campaignForm = root.querySelector("[data-hw-mono-campaign]");
  if (campaignForm) {
    campaignForm.querySelectorAll("[data-hw-mono-day]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var input = campaignForm.querySelector("[data-hw-mono-days]");
        if (input) input.value = btn.getAttribute("data-hw-mono-day") || "14";
        campaignForm.querySelectorAll("[data-hw-mono-day]").forEach(function (other) {
          var on = other === btn;
          other.classList.toggle("on", on);
          other.setAttribute("aria-pressed", on ? "true" : "false");
        });
        updateCampaignMin();
      });
    });
    var place = campaignForm.querySelector("[data-hw-mono-placement]");
    var budget = campaignForm.querySelector("[data-hw-mono-budget]");
    var storySel = campaignForm.querySelector("[data-hw-mono-story]");
    var hookInp = campaignForm.querySelector("[data-hw-mono-hook]");
    campaignForm.querySelectorAll("[data-hw-mono-tier]").forEach(function (card) {
      card.addEventListener("click", function () {
        var val = card.getAttribute("data-hw-mono-tier") || "";
        if (place && val) {
          place.value = val;
        }
        campaignForm.querySelectorAll("[data-hw-mono-tier]").forEach(function (other) {
          var on = other === card;
          other.classList.toggle("is-selected", on);
          other.setAttribute("aria-checked", on ? "true" : "false");
        });
        updateCampaignMin();
      });
    });
    if (place) place.addEventListener("change", updateCampaignMin);
    if (budget) budget.addEventListener("input", updateCampaignMin);
    if (storySel) storySel.addEventListener("change", updatePromoLivePreview);
    if (hookInp) hookInp.addEventListener("input", updatePromoLivePreview);
    root.querySelectorAll("[data-hw-mono-pv-mode]").forEach(function (modeBtn) {
      modeBtn.addEventListener("click", function () {
        var mode = modeBtn.getAttribute("data-hw-mono-pv-mode") || "dark";
        var stage = root.querySelector("[data-hw-mono-pv-stage]");
        if (stage) stage.setAttribute("data-mode", mode);
        root.querySelectorAll("[data-hw-mono-pv-mode]").forEach(function (other) {
          var on = other === modeBtn;
          other.classList.toggle("on", on);
          other.setAttribute("aria-pressed", on ? "true" : "false");
        });
      });
    });
    updateCampaignMin();
    campaignForm.addEventListener("submit", function (ev) {
      ev.preventDefault();
      showMsg("[data-hw-mono-campaign-msg]", "");
      var submit = campaignForm.querySelector('button[type="submit"]');
      var launchCampaign = function () {
        if (submit) submit.disabled = true;
        var startRaw = ((campaignForm.querySelector('[name="start_at"]') || {}).value || "").replace("T", " ");
        post("hw_ad_campaign_create", {
          story_id: (campaignForm.querySelector('[name="story_id"]') || {}).value || "0",
          placement: (campaignForm.querySelector('[name="placement"]') || {}).value || "",
          days: (campaignForm.querySelector('[name="days"]') || {}).value || "14",
          budget: (campaignForm.querySelector('[name="budget"]') || {}).value || "0",
          hook: ((campaignForm.querySelector('[name="hook"]') || {}).value || "").trim(),
          start_at: startRaw,
        })
          .then(function (json) {
            if (json && json.success) {
              window.location.reload();
              return;
            }
            var shortfall = json && json.data && Number(json.data.shortfall || 0);
            if (shortfall > 0 && window.HWCheckout && typeof window.HWCheckout.openForShortfall === "function") {
              window.HWCheckout.openForShortfall(shortfall, submit, { onSuccess: launchCampaign });
              return;
            }
            showMsg("[data-hw-mono-campaign-msg]", (json && json.data && json.data.message) || "Could not start campaign.", false);
          })
          .catch(function () {
            showMsg("[data-hw-mono-campaign-msg]", "Could not start campaign.", false);
          })
          .finally(function () {
            if (submit) submit.disabled = false;
          });
      };
      launchCampaign();
    });
  }

  root.addEventListener("click", function (ev) {
    var topupBtn = ev.target.closest("[data-hw-mono-campaign-topup]");
    if (topupBtn && root.contains(topupBtn)) {
      var cid = topupBtn.getAttribute("data-hw-mono-campaign-topup") || "";
      var rawAdd = window.prompt("Add Embers to this campaign budget (min 50):", "250");
      var addAmt = Math.floor(Number(rawAdd || 0));
      if (!cid || !isFinite(addAmt) || addAmt < 50) return;
      var runTopup = function () {
        topupBtn.disabled = true;
        post("hw_ad_campaign_topup", { campaign_id: cid, amount: String(addAmt) })
          .then(function (json) {
            if (json && json.success) {
              window.location.reload();
              return;
            }
            var shortfall = json && json.data && Number(json.data.shortfall || 0);
            if (shortfall > 0 && window.HWCheckout && typeof window.HWCheckout.openForShortfall === "function") {
              topupBtn.disabled = false;
              window.HWCheckout.openForShortfall(shortfall, topupBtn, { onSuccess: runTopup });
              return;
            }
            showMsg("[data-hw-mono-campaign-msg]", (json && json.data && json.data.message) || "Top-up failed.", false);
            topupBtn.disabled = false;
          })
          .catch(function () {
            showMsg("[data-hw-mono-campaign-msg]", "Top-up failed.", false);
            topupBtn.disabled = false;
          });
      };
      runTopup();
      return;
    }
    var btn = ev.target.closest("[data-hw-mono-campaign-action]");
    if (!btn || !root.contains(btn)) return;
    var action = btn.getAttribute("data-hw-mono-campaign-action");
    var id = btn.getAttribute("data-id");
    if (!action || !id) return;
    if (action === "cancel" && !window.confirm("Cancel this campaign and refund unused Embers?")) return;
    btn.disabled = true;
    post("hw_ad_campaign_update", { campaign_id: id, campaign_action: action })
      .then(function (json) {
        if (json && json.success) {
          window.location.reload();
          return;
        }
        showMsg("[data-hw-mono-campaign-msg]", (json && json.data && json.data.message) || "Update failed.", false);
        btn.disabled = false;
      })
      .catch(function () {
        showMsg("[data-hw-mono-campaign-msg]", "Update failed.", false);
        btn.disabled = false;
      });
  });

  function usdToCents(val, fallback) {
    var num = parseFloat(String(val == null ? "" : val).replace(/[^0-9.]/g, ""));
    if (!isFinite(num) || num <= 0) return fallback;
    return Math.max(100, Math.min(50000, Math.round(num * 100)));
  }

  function esc(s) {
    return String(s == null ? "" : s)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  /* Wave 2A: Studio Tier Builder & Chapter Advance Gate controls */
  var tierForm = root.querySelector("[data-hw-tier-builder]");
  if (tierForm) {
    var rowsBox = tierForm.querySelector("[data-hw-tier-rows]");
    var addBtn = tierForm.querySelector("[data-hw-tier-add]");
    if (addBtn && rowsBox) {
      addBtn.addEventListener("click", function () {
        var existing = rowsBox.querySelectorAll("[data-hw-tier-row]");
        if (existing.length >= 3) {
          showMsg("[data-hw-tier-msg]", "Maximum 3 membership tiers.", false);
          return;
        }
        var idx = existing.length + 1;
        var div = document.createElement("div");
        div.className = "hw-tier-row";
        div.setAttribute("data-hw-tier-row", "");
        div.innerHTML =
          '<input type="hidden" name="slug" value="tier_' + idx + '">' +
          '<div class="hw-mono-fields-2">' +
            '<label class="hw-mono-field"><span>Tier name</span><input type="text" name="title" value="" maxlength="60" required></label>' +
            '<label class="hw-mono-field"><span>Perk</span><input type="text" name="perk" value="" maxlength="160"></label>' +
          '</div>' +
          '<div class="hw-mono-fields-2">' +
            '<label class="hw-mono-field"><span>Embers / month</span><input type="number" name="embers" min="100" max="50000" step="50" value="500" required></label>' +
            '<label class="hw-mono-field"><span>Card price (USD)</span><input type="number" name="price_usd" min="1.00" max="500.00" step="0.01" value="5.00" required></label>' +
          '</div>' +
          '<div class="hw-tier-row__foot">' +
            '<div class="hw-tier-row__toggles">' +
              '<label class="hw-mono-check"><input type="checkbox" name="advance_access" value="1" checked><span>Includes advance chapters</span></label>' +
              '<label class="hw-mono-check"><input type="checkbox" name="absorb_fee" value="1"><span>Absorb card processing fee</span></label>' +
            '</div>' +
            '<button type="button" class="cbtn sm" data-hw-tier-remove>Remove</button>' +
          '</div>';
        rowsBox.appendChild(div);
      });
    }
    tierForm.addEventListener("click", function (ev) {
      var rm = ev.target.closest("[data-hw-tier-remove]");
      if (!rm) return;
      var row = rm.closest("[data-hw-tier-row]");
      if (row && rowsBox && rowsBox.querySelectorAll("[data-hw-tier-row]").length > 1) {
        row.remove();
      }
    });
    tierForm.addEventListener("submit", function (ev) {
      ev.preventDefault();
      var tiers = [];
      tierForm.querySelectorAll("[data-hw-tier-row]").forEach(function (row, i) {
        var title = (row.querySelector('[name="title"]') || {}).value || "";
        if (!title.trim()) return;
        tiers.push({
          slug: ((row.querySelector('[name="slug"]') || {}).value || ("tier_" + (i + 1))).trim(),
          title: title.trim(),
          embers: Number((row.querySelector('[name="embers"]') || {}).value || 500),
          price_cents: usdToCents((row.querySelector('[name="price_usd"]') || {}).value, 500),
          perk: ((row.querySelector('[name="perk"]') || {}).value || "").trim(),
          advance_access: !!(row.querySelector('[name="advance_access"]') || {}).checked,
          absorb_fee: !!(row.querySelector('[name="absorb_fee"]') || {}).checked,
        });
      });
      var submit = tierForm.querySelector('button[type="submit"]');
      if (submit) submit.disabled = true;
      showMsg("[data-hw-tier-msg]", "", false);
      post("hw_author_membership_save_tiers", { tiers: JSON.stringify(tiers) })
        .then(function (json) {
          if (json && json.success) {
            showMsg("[data-hw-tier-msg]", "Membership tiers saved.", true);
            return;
          }
          showMsg("[data-hw-tier-msg]", (json && json.data && json.data.message) || "Could not save tiers.", false);
        })
        .catch(function () {
          showMsg("[data-hw-tier-msg]", "Could not save tiers.", false);
        })
        .finally(function () {
          if (submit) submit.disabled = false;
        });
    });
  }

  var gateSelect = root.querySelector("[data-hw-gate-story]");
  var gateList = root.querySelector("[data-hw-gate-chapters]");
  if (gateSelect && gateList) {
    gateSelect.addEventListener("change", function () {
      var sid = gateSelect.value;
      gateList.innerHTML = "";
      showMsg("[data-hw-gate-msg]", "", false);
      if (!sid) return;
      post("hw_author_membership_story_chapters", { story_id: sid })
        .then(function (json) {
          if (!json || !json.success || !json.data || !Array.isArray(json.data.chapters)) {
            showMsg("[data-hw-gate-msg]", "Could not load chapters.", false);
            return;
          }
          if (!json.data.chapters.length) {
            gateList.innerHTML = '<p class="hw-studio-empty">No chapters found.</p>';
            return;
          }
          json.data.chapters.forEach(function (ch) {
            var form = document.createElement("form");
            form.className = "hw-gate-row";
            form.setAttribute("data-hw-gate-row", String(ch.id));
            var relVal = (ch.public_release_at || "").replace(" ", "T").slice(0, 16);
            form.innerHTML =
              '<strong class="hw-gate-row__title">' + esc(ch.title || ("Chapter #" + ch.id)) + '</strong>' +
              '<label class="hw-mono-check"><input type="checkbox" name="enabled" value="1"' + (ch.enabled ? " checked" : "") + '><span>Paid gate</span></label>' +
              '<label class="hw-mono-field"><span>Embers</span><input type="number" name="price_embers" min="10" max="5000" value="' + Number(ch.price_embers || 50) + '"></label>' +
              '<label class="hw-mono-field"><span>Public release' + (ch.release_locked ? " (earlier only)" : "") + '</span><input type="datetime-local" name="public_release_at" value="' + esc(relVal) + '"' + (ch.release_locked && relVal ? ' max="' + esc(relVal) + '"' : "") + '></label>' +
              '<button type="submit" class="cbtn sm pri">Save</button>';
            form.addEventListener("submit", function (ev) {
              ev.preventDefault();
              var btn = form.querySelector('button[type="submit"]');
              if (btn) btn.disabled = true;
              var relRaw = ((form.querySelector('[name="public_release_at"]') || {}).value || "").replace("T", " ");
              post("hw_chapter_set_advance_gate", {
                chapter_id: String(ch.id),
                enabled: (form.querySelector('[name="enabled"]') || {}).checked ? "1" : "",
                price_embers: String((form.querySelector('[name="price_embers"]') || {}).value || 50),
                public_release_at: relRaw,
              })
                .then(function (res) {
                  if (res && res.success) {
                    showMsg("[data-hw-gate-msg]", "Chapter gate updated.", true);
                  } else {
                    showMsg("[data-hw-gate-msg]", (res && res.data && res.data.message) || "Could not save gate.", false);
                  }
                })
                .catch(function () {
                  showMsg("[data-hw-gate-msg]", "Could not save gate.", false);
                })
                .finally(function () {
                  if (btn) btn.disabled = false;
                });
            });
            gateList.appendChild(form);
          });
        })
        .catch(function () {
          showMsg("[data-hw-gate-msg]", "Could not load chapters.", false);
        });
    });
  }
  /* Wave 2C: Studio Completed Arc volume pricing */
  var arcForm = root.querySelector("[data-hw-arc-pricing-form]");
  if (arcForm) {
    arcForm.addEventListener("submit", function (ev) {
      ev.preventDefault();
      var btn = arcForm.querySelector('button[type="submit"]');
      if (btn) btn.disabled = true;
      showMsg("[data-hw-arc-pricing-msg]", "", false);
      post("hw_arc_save_product", {
        story_id: (arcForm.querySelector('[name="story_id"]') || {}).value || "",
        volume_id: (arcForm.querySelector('[name="volume_id"]') || {}).value || "1",
        title: (arcForm.querySelector('[name="title"]') || {}).value || "",
        price_cents: String(usdToCents((arcForm.querySelector('[name="price_usd"]') || {}).value, 499)),
        price_embers: (arcForm.querySelector('[name="price_embers"]') || {}).value || "500",
        absorb_fee: (arcForm.querySelector('[name="absorb_fee"]') || {}).checked ? "1" : "",
      })
        .then(function (res) {
          if (res && res.success) {
            showMsg("[data-hw-arc-pricing-msg]", "Completed arc pricing saved.", true);
          } else {
            showMsg("[data-hw-arc-pricing-msg]", (res && res.data && res.data.message) || "Could not save arc pricing.", false);
          }
        })
        .catch(function () {
          showMsg("[data-hw-arc-pricing-msg]", "Could not save arc pricing.", false);
        })
        .finally(function () {
          if (btn) btn.disabled = false;
        });
    });
  }

  /* Author-tied Story Cosmetics: artwork upload, live preview, submit, edit & retire */
  function bindCosmeticFileInput(fileInput, scopeForm, onUploaded) {
    if (!fileInput) return;
    fileInput.addEventListener("change", function () {
      var file = fileInput.files && fileInput.files[0];
      if (!file) return;
      var catEl = scopeForm && scopeForm.querySelector('[name="category"]');
      var cat = (catEl && catEl.value) || fileInput.getAttribute("data-category") || "avatar_frame";
      var body = new FormData();
      body.append("action", "hw_author_cosmetic_upload");
      body.append("nonce", nonce);
      body.append("category", cat);
      body.append("artwork", file);
      showMsg("[data-hw-author-cosmetic-msg]", "Uploading artwork…", true);
      fetch(ajax, { method: "POST", credentials: "same-origin", body: body })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res || !res.success || !res.data || !res.data.url) {
            showMsg("[data-hw-author-cosmetic-msg]", (res && res.data && res.data.message) || "Upload failed.", false);
            return;
          }
          var urlInput = scopeForm && scopeForm.querySelector("[data-hw-cos-asset-url]");
          if (urlInput) urlInput.value = res.data.url;
          showMsg("[data-hw-author-cosmetic-msg]", "Artwork uploaded (" + res.data.width + "×" + res.data.height + ").", true);
          if (typeof onUploaded === "function") onUploaded(res.data.url);
        })
        .catch(function () {
          showMsg("[data-hw-author-cosmetic-msg]", "Upload failed.", false);
        });
    });
  }

  var cosForm = root.querySelector("[data-hw-author-cosmetic-form]");
  if (cosForm) {
    var cosPreview = root.querySelector("[data-hw-cos-live-preview]");
    var cosStage = cosPreview && cosPreview.querySelector("[data-hw-cos-preview-stage]");
    var cosTitleEl = cosPreview && cosPreview.querySelector("[data-hw-cos-preview-title]");
    var cosPriceEl = cosPreview && cosPreview.querySelector("[data-hw-cos-preview-price]");
    var catSel = cosForm.querySelector("[data-hw-cos-category]");
    var titleInp = cosForm.querySelector("[data-hw-cos-title]");
    var priceInp = cosForm.querySelector("[data-hw-cos-price]");
    var epithetInp = cosForm.querySelector("[data-hw-cos-epithet]");
    var epithetWrap = cosForm.querySelector("[data-hw-cos-epithet-wrap]");
    var uploadWrap = cosForm.querySelector("[data-hw-cos-upload-wrap]");
    var assetInp = cosForm.querySelector("[data-hw-cos-asset-url]");

    function renderCosLivePreview() {
      var cat = (catSel && catSel.value) || "avatar_frame";
      var isNameplate = cat === "nameplate_kit";
      if (epithetWrap) epithetWrap.hidden = !isNameplate;
      if (uploadWrap) uploadWrap.hidden = isNameplate;
      var title = ((titleInp && titleInp.value) || "").trim() || "Your Story Cosmetic";
      var price = Math.max(100, Number((priceInp && priceInp.value) || 300));
      var share = Math.round(price * 0.7);
      if (cosTitleEl) cosTitleEl.textContent = title;
      if (cosPriceEl) cosPriceEl.textContent = formatNum(price) + " Embers · You keep " + formatNum(share) + " EMB";
      if (!cosStage || !cosPreview) return;
      var av = cosPreview.getAttribute("data-avatar") || "";
      var uname = cosPreview.getAttribute("data-name") || "Author";
      var url = (assetInp && assetInp.value) || "";
      if (cat === "avatar_frame") {
        cosStage.innerHTML = '<span class="hw-mono-cos-preview__av">' +
          (av ? '<img src="' + esc(av) + '" alt="" width="68" height="68" />' : "") +
          (url ? '<img class="hw-mono-cos-preview__frame" src="' + esc(url) + '" alt="" />' : "") +
          "</span>";
      } else if (cat === "profile_backdrop") {
        cosStage.innerHTML = url
          ? '<img class="hw-mono-cos-preview__bg" src="' + esc(url) + '" alt="" />'
          : '<span class="hw-mono-cos-preview__name">Upload a widescreen backdrop</span>';
      } else if (cat === "badge") {
        cosStage.innerHTML = url
          ? '<img class="hw-mono-cos-preview__badge" src="' + esc(url) + '" alt="" width="56" height="56" />'
          : '<span class="hw-mono-cos-preview__name">Upload a square badge</span>';
      } else {
        var ep = ((epithetInp && epithetInp.value) || "").trim();
        cosStage.innerHTML = '<div class="hw-mono-cos-preview__np"><span class="hw-mono-cos-preview__name">' + esc(uname) + "</span>" +
          (ep ? '<span class="md-chip">' + esc(ep) + "</span>" : "") + "</div>";
      }
    }

    bindCosmeticFileInput(cosForm.querySelector("[data-hw-author-cosmetic-file]"), cosForm, renderCosLivePreview);
    if (catSel) catSel.addEventListener("change", renderCosLivePreview);
    if (titleInp) titleInp.addEventListener("input", renderCosLivePreview);
    if (priceInp) priceInp.addEventListener("input", renderCosLivePreview);
    if (epithetInp) epithetInp.addEventListener("input", renderCosLivePreview);
    renderCosLivePreview();

    cosForm.addEventListener("submit", function (ev) {
      ev.preventDefault();
      var btn = cosForm.querySelector('button[type="submit"]');
      if (btn) btn.disabled = true;
      showMsg("[data-hw-author-cosmetic-msg]", "", false);
      post("hw_author_cosmetic_submit", {
        story_id: (cosForm.querySelector('[name="story_id"]') || {}).value || "",
        title: (cosForm.querySelector('[name="title"]') || {}).value || "",
        category: (cosForm.querySelector('[name="category"]') || {}).value || "avatar_frame",
        price: (cosForm.querySelector('[name="price"]') || {}).value || "300",
        description: (cosForm.querySelector('[name="description"]') || {}).value || "",
        epithet: (cosForm.querySelector('[name="epithet"]') || {}).value || "",
        asset_url: (cosForm.querySelector('[name="asset_url"]') || {}).value || "",
      })
        .then(function (res) {
          if (res && res.success) {
            showMsg("[data-hw-author-cosmetic-msg]", "Submitted for admin approval.", true);
            window.location.reload();
          } else {
            showMsg("[data-hw-author-cosmetic-msg]", (res && res.data && res.data.message) || "Submission failed.", false);
            if (btn) btn.disabled = false;
          }
        })
        .catch(function () {
          showMsg("[data-hw-author-cosmetic-msg]", "Submission failed.", false);
          if (btn) btn.disabled = false;
        });
    });
  }

  var cosEditForm = root.querySelector("[data-hw-author-cosmetic-edit-form]");
  if (cosEditForm) {
    bindCosmeticFileInput(cosEditForm.querySelector("[data-hw-author-cosmetic-file]"), cosEditForm, null);
    cosEditForm.addEventListener("submit", function (ev) {
      ev.preventDefault();
      var btn = cosEditForm.querySelector('button[type="submit"]');
      if (btn) btn.disabled = true;
      post("hw_author_cosmetic_manage", {
        op: "edit",
        item_id: (cosEditForm.querySelector('[name="item_id"]') || {}).value || "0",
        title: (cosEditForm.querySelector('[name="title"]') || {}).value || "",
        price: (cosEditForm.querySelector('[name="price"]') || {}).value || "300",
        description: (cosEditForm.querySelector('[name="description"]') || {}).value || "",
        asset_url: (cosEditForm.querySelector('[name="asset_url"]') || {}).value || "",
      })
        .then(function (res) {
          if (res && res.success) {
            showMsg("[data-hw-author-cosmetic-msg]", (res.data && res.data.message) || "Updated.", true);
            window.location.reload();
            return;
          }
          showMsg("[data-hw-author-cosmetic-msg]", (res && res.data && res.data.message) || "Update failed.", false);
          if (btn) btn.disabled = false;
        })
        .catch(function () {
          showMsg("[data-hw-author-cosmetic-msg]", "Update failed.", false);
          if (btn) btn.disabled = false;
        });
    });
    var retireBtn = cosEditForm.querySelector("[data-hw-author-cosmetic-retire]");
    if (retireBtn) {
      retireBtn.addEventListener("click", function () {
        if (!window.confirm("Retire this Story Cosmetic? Existing buyers keep their item, and your slot will open for a new submission.")) return;
        retireBtn.disabled = true;
        post("hw_author_cosmetic_manage", {
          op: "retire",
          item_id: retireBtn.getAttribute("data-hw-author-cosmetic-retire") || "0",
        })
          .then(function (res) {
            if (res && res.success) {
              window.location.reload();
              return;
            }
            showMsg("[data-hw-author-cosmetic-msg]", (res && res.data && res.data.message) || "Could not retire slot.", false);
            retireBtn.disabled = false;
          })
          .catch(function () {
            showMsg("[data-hw-author-cosmetic-msg]", "Could not retire slot.", false);
            retireBtn.disabled = false;
          });
      });
    }
  }
})();
