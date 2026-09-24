(function () {
  "use strict";

  var root = document.querySelector("[data-hw-studio-mono]");
  if (!root) return;

  var ajax = root.getAttribute("data-ajax") || "/wp-admin/admin-ajax.php";
  var nonce = root.getAttribute("data-nonce") || "";
  var stripeLive = root.getAttribute("data-stripe-live") === "1";
  var payoutBps = Number(root.getAttribute("data-payout-bps") || 500);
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
    if (text && typeof el.scrollIntoView === "function") {
      el.scrollIntoView({ block: "nearest", behavior: "smooth" });
    }
  }

  function formatNum(n) {
    try {
      return Number(n).toLocaleString();
    } catch (e) {
      return String(n);
    }
  }

  function tabUrl(slug) {
    try {
      var url = new URL(window.location.href);
      url.searchParams.set("hw_dashboard", "monetization");
      url.searchParams.set("hw_mono_tab", slug);
      return url.toString();
    } catch (e) {
      return window.location.pathname + "?hw_dashboard=monetization&hw_mono_tab=" + encodeURIComponent(slug);
    }
  }

  function activateTab(slug, push) {
    if (!slug) return;
    var tabs = root.querySelectorAll("[data-hw-mono-tab]");
    var panels = root.querySelectorAll("[data-hw-mono-panel]");
    var found = false;
    panels.forEach(function (panel) {
      var match = panel.getAttribute("data-hw-mono-panel") === slug;
      if (match) found = true;
      panel.hidden = !match;
    });
    if (!found) return;
    tabs.forEach(function (tab) {
      var on = tab.getAttribute("data-hw-mono-tab") === slug;
      tab.classList.toggle("is-active", on);
      tab.setAttribute("aria-selected", on ? "true" : "false");
    });
    root.setAttribute("data-active-tab", slug);
    if (push && window.history && window.history.pushState) {
      window.history.pushState({ hwMonoTab: slug }, "", tabUrl(slug));
    }
  }

  root.querySelectorAll("[data-hw-mono-tab]").forEach(function (tab) {
    tab.addEventListener("click", function (ev) {
      var slug = tab.getAttribute("data-hw-mono-tab");
      if (!slug) return;
      ev.preventDefault();
      activateTab(slug, true);
    });
  });

  window.addEventListener("popstate", function () {
    var slug = "overview";
    try {
      slug = new URL(window.location.href).searchParams.get("hw_mono_tab") || "overview";
    } catch (e) {
      slug = root.getAttribute("data-active-tab") || "overview";
    }
    activateTab(slug, false);
  });

  function updateFeePreview() {
    var form = root.querySelector("[data-hw-mono-payout]");
    var preview = root.querySelector("[data-hw-mono-fee-preview]");
    if (!form || !preview) return;
    var amount = Number((form.querySelector('[name="amount"]') || {}).value || 0);
    var fee = Math.floor((amount * payoutBps) / 10000);
    var net = Math.max(0, amount - fee);
    var pct = (payoutBps / 100).toFixed(payoutBps % 100 === 0 ? 0 : 1);
    preview.textContent =
      "You receive ~$" +
      (net / 100).toFixed(2) +
      " after the " +
      pct +
      "% processing fee (" +
      formatNum(fee) +
      " Embers).";
  }

  function updateCampaignMin() {
    var form = root.querySelector("[data-hw-mono-campaign]");
    var hint = root.querySelector("[data-hw-mono-campaign-min]");
    if (!form || !hint) return;
    var place = form.querySelector("[data-hw-mono-placement]");
    var daysEl = form.querySelector("[data-hw-mono-days]");
    var budget = form.querySelector("[data-hw-mono-budget]");
    if (!place || !daysEl) return;
    var opt = place.options[place.selectedIndex];
    var base = Number((opt && opt.getAttribute("data-min")) || 250);
    var days = Number(daysEl.value || 7);
    var min = Math.ceil(base * (durationMult[days] || 1));
    hint.textContent = "Minimum for this flight: " + formatNum(min) + " Embers (70% funds delivery after the platform share).";
    var helpEl = form.querySelector("[data-hw-mono-placement-help]");
    if (helpEl) {
      helpEl.textContent = (opt && opt.getAttribute("data-help")) || "";
    }
    if (budget) {
      budget.min = String(min);
      if (Number(budget.value || 0) < min) budget.value = String(min);
    }
  }

  function renderCampaigns(campaigns) {
    var wrap = root.querySelector("[data-hw-mono-campaign-list]");
    if (!wrap) return;
    if (!campaigns || !campaigns.length) {
      wrap.innerHTML =
        '<p class="hw-ad-mono__note">No campaigns yet. Launch one above to see spend, remaining budget, and delivery here.</p>';
      return;
    }
    var rows = campaigns
      .map(function (c) {
        var actions = "—";
        if (c.status === "open") {
          actions =
            '<button type="button" class="hw-ad-btn hw-ad-btn--ghost hw-ad-btn--compact" data-hw-mono-campaign-action="pause" data-id="' +
            c.id +
            '">Pause</button> ' +
            '<button type="button" class="hw-ad-btn hw-ad-btn--ghost hw-ad-btn--compact" data-hw-mono-campaign-action="cancel" data-id="' +
            c.id +
            '">Cancel</button>';
        } else if (c.status === "paused") {
          actions =
            '<button type="button" class="hw-ad-btn hw-ad-btn--ghost hw-ad-btn--compact" data-hw-mono-campaign-action="resume" data-id="' +
            c.id +
            '">Resume</button> ' +
            '<button type="button" class="hw-ad-btn hw-ad-btn--ghost hw-ad-btn--compact" data-hw-mono-campaign-action="cancel" data-id="' +
            c.id +
            '">Cancel</button>';
        }
        var ends = c.period_end ? String(c.period_end).slice(0, 10) : "—";
        return (
          "<tr data-campaign-id=\"" +
          c.id +
          "\"><td>" +
          escapeHtml(c.story_title || "") +
          "</td><td>" +
          escapeHtml(c.placement_label || "") +
          "</td><td>" +
          escapeHtml(c.status || "") +
          "</td><td>" +
          formatNum(c.remaining_embers || 0) +
          "</td><td>" +
          formatNum(c.impressions || 0) +
          "</td><td>" +
          escapeHtml(ends) +
          "</td><td>" +
          actions +
          "</td></tr>"
        );
      })
      .join("");
    wrap.innerHTML =
      '<table class="hw-ad-mono__fees hw-ad-mono__campaigns"><thead><tr><th>Story</th><th>Placement</th><th>Status</th><th>Remaining</th><th>Impressions</th><th>Ends</th><th>Manage</th></tr></thead><tbody>' +
      rows +
      "</tbody></table>";
  }

  function escapeHtml(s) {
    return String(s)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function refreshBalances(data) {
    var bal = data && data.balance;
    if (typeof bal === "undefined") return;
    root.querySelectorAll("[data-hw-mono-embers], [data-hw-mono-withdrawable]").forEach(function (n) {
      n.textContent = formatNum(bal);
    });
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
      showMsg("[data-hw-mono-msg]", "");
      post("hw_request_payout", { amount: amountInput ? amountInput.value : "0" })
        .then(function (json) {
          if (json && json.success) {
            showMsg("[data-hw-mono-msg]", "Payout submitted.", true);
            refreshBalances(json.data || {});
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
    var place = campaignForm.querySelector("[data-hw-mono-placement]");
    var days = campaignForm.querySelector("[data-hw-mono-days]");
    if (place) place.addEventListener("change", updateCampaignMin);
    if (days) days.addEventListener("change", updateCampaignMin);
    updateCampaignMin();
    campaignForm.addEventListener("submit", function (ev) {
      ev.preventDefault();
      showMsg("[data-hw-mono-campaign-msg]", "");
      var submit = campaignForm.querySelector('button[type="submit"]');
      if (submit) submit.disabled = true;
      post("hw_ad_campaign_create", {
        story_id: (campaignForm.querySelector('[name="story_id"]') || {}).value || "0",
        placement: (campaignForm.querySelector('[name="placement"]') || {}).value || "",
        days: (campaignForm.querySelector('[name="days"]') || {}).value || "7",
        budget: (campaignForm.querySelector('[name="budget"]') || {}).value || "0",
      })
        .then(function (json) {
          if (json && json.success) {
            showMsg("[data-hw-mono-campaign-msg]", (json.data && json.data.message) || "Campaign is live.", true);
            refreshBalances(json.data || {});
            renderCampaigns((json.data && json.data.campaigns) || []);
            return;
          }
          showMsg(
            "[data-hw-mono-campaign-msg]",
            (json && json.data && json.data.message) || "Could not start campaign.",
            false
          );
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
          showMsg("[data-hw-mono-campaign-msg]", (json.data && json.data.message) || "Updated.", true);
          refreshBalances(json.data || {});
          renderCampaigns((json.data && json.data.campaigns) || []);
          return;
        }
        showMsg("[data-hw-mono-campaign-msg]", (json && json.data && json.data.message) || "Update failed.", false);
      })
      .catch(function () {
        showMsg("[data-hw-mono-campaign-msg]", "Update failed.", false);
      })
      .finally(function () {
        btn.disabled = false;
      });
  });
})();
