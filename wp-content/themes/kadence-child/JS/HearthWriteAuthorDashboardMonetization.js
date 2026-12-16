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
    var days = Number(daysEl.value || 14);
    var min = Math.ceil(base * (durationMult[days] || 1));
    if (budget) {
      budget.min = String(min);
      if (Number(budget.value || 0) < min) budget.value = String(min);
    }
    var gross = Number((budget && budget.value) || 0);
    var fee = Math.floor((gross * adsBps) / 10000);
    var pctEl = form.querySelector("[data-hw-mono-fee-pct]");
    var feeEl = form.querySelector("[data-hw-mono-fee-amt]");
    var deliveryEl = form.querySelector("[data-hw-mono-delivery]");
    var pct = (adsBps / 100).toFixed(adsBps % 100 === 0 ? 0 : 1);
    if (pctEl) pctEl.textContent = pct + "%";
    if (feeEl) feeEl.textContent = formatNum(fee);
    if (deliveryEl) deliveryEl.textContent = formatNum(Math.max(0, gross - fee));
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
    if (place) place.addEventListener("change", updateCampaignMin);
    if (budget) budget.addEventListener("input", updateCampaignMin);
    updateCampaignMin();
    campaignForm.addEventListener("submit", function (ev) {
      ev.preventDefault();
      showMsg("[data-hw-mono-campaign-msg]", "");
      var submit = campaignForm.querySelector('button[type="submit"]');
      if (submit) submit.disabled = true;
      post("hw_ad_campaign_create", {
        story_id: (campaignForm.querySelector('[name="story_id"]') || {}).value || "0",
        placement: (campaignForm.querySelector('[name="placement"]') || {}).value || "",
        days: (campaignForm.querySelector('[name="days"]') || {}).value || "14",
        budget: (campaignForm.querySelector('[name="budget"]') || {}).value || "0",
      })
        .then(function (json) {
          if (json && json.success) {
            window.location.reload();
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
    });
  }

  root.addEventListener("click", function (ev) {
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
})();
