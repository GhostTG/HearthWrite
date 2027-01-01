(function () {
  "use strict";

  var root = document.querySelector("[data-hw-story-boost]");
  if (!root) return;

  var form = root.querySelector("[data-hw-story-boost-form]");
  if (!form) return;

  var ajax = root.getAttribute("data-ajax") || "/wp-admin/admin-ajax.php";
  var nonce = root.getAttribute("data-nonce") || "";
  var storyId = root.getAttribute("data-story-id") || "0";
  var msg = root.querySelector("[data-hw-story-boost-msg]");
  var poolLeft = root.querySelector("[data-hw-boost-pool-left]");
  var poolSupporters = root.querySelector("[data-hw-boost-pool-supporters]");
  var balEl = root.querySelector("[data-hw-boost-balance]");

  var amountInput = form.querySelector('[name="amount"]');
  var usdEl = form.querySelector("[data-hw-ember-usd]");
  var presetBtns = form.querySelectorAll("[data-hw-ember-preset]");

  function syncPresets() {
    if (!amountInput) return;
    var val = Math.max(0, Number(amountInput.value || 0));
    if (usdEl) usdEl.textContent = "≈ $" + (val / 100).toFixed(2);
    presetBtns.forEach(function (btn) {
      var match = Number(btn.getAttribute("data-hw-ember-preset") || 0) === val;
      btn.classList.toggle("is-selected", match);
    });
  }

  presetBtns.forEach(function (btn) {
    btn.addEventListener("click", function () {
      if (!amountInput) return;
      amountInput.value = btn.getAttribute("data-hw-ember-preset") || "50";
      syncPresets();
    });
  });
  if (amountInput) {
    amountInput.addEventListener("input", syncPresets);
    syncPresets();
  }

  function showError(text) {
    if (!msg) return;
    msg.hidden = false;
    msg.textContent = text || "Could not contribute.";
    msg.classList.remove("is-ok");
  }

  function tryInlineTopup(shortfall, opener, retryFn) {
    var checkout = window.HWCheckout;
    if (!checkout || shortfall <= 0) return false;
    if (typeof checkout.openForShortfall === "function") {
      checkout.openForShortfall(shortfall, opener, { onSuccess: retryFn });
      return true;
    }
    if (typeof checkout.open === "function" && (typeof checkout.available !== "function" || checkout.available())) {
      checkout.open("embers", { minNeeded: shortfall, onSuccess: retryFn }, opener);
      return true;
    }
    return false;
  }

  function submitBoost(allowTopup) {
    var amount = (amountInput && amountInput.value) || "0";
    var body = new FormData();
    body.append("action", "hw_ad_campaign_contribute");
    body.append("nonce", nonce);
    body.append("story_id", storyId);
    body.append("amount", amount);
    var submit = form.querySelector('button[type="submit"]');
    var panelEl = form.closest(".hw-story-ember-modal__panel");
    if (submit) submit.disabled = true;
    var prevBanner = form.querySelector(".hw-tx-banner");
    if (prevBanner) prevBanner.remove();
    if (msg) {
      msg.hidden = true;
      msg.textContent = "";
      msg.classList.remove("is-ok");
    }
    fetch(ajax, { method: "POST", credentials: "same-origin", body: body })
      .then(function (r) {
        return r.json();
      })
      .then(function (json) {
        var data = (json && json.data) || {};
        if (json && json.success) {
          if (data.pool) {
            if (poolLeft) {
              poolLeft.textContent = Number(data.pool.remaining_embers || 0).toLocaleString() + " Embers left";
            }
            if (poolSupporters) {
              poolSupporters.textContent = Number(data.pool.contributors || 0).toLocaleString();
            }
          }
          if (balEl && typeof data.balance !== "undefined") {
            balEl.textContent = Number(data.balance || 0).toLocaleString() + " Embers";
          }
          if (typeof window.hwCelebrateTransaction === "function") {
            window.hwCelebrateTransaction(panelEl, {
              kind: "boost",
              amount: amount,
              message: data.message || "Boost added to the story pool.",
              msgEl: msg,
              bumpEls: [balEl, poolLeft, poolSupporters]
            });
          } else if (msg) {
            msg.hidden = false;
            msg.textContent = data.message || "Boost added.";
            msg.classList.add("is-ok");
          }
          return;
        }

        var amtNum = Number(amount || 0);
        var balNum = typeof data.balance === "number" ? data.balance : null;
        var shortfall =
          typeof data.shortfall === "number"
            ? data.shortfall
            : balNum !== null && amtNum > balNum
              ? amtNum - balNum
              : 0;
        var isShortfall = data.code === "insufficient_embers" || shortfall > 0;

        if (allowTopup && isShortfall && shortfall > 0) {
          var opened = tryInlineTopup(shortfall, submit, function () {
            submitBoost(false);
          });
          if (opened) {
            showError(data.message || "Top up Embers to finish boosting this story.");
            return;
          }
        }
        showError(data.message || "Could not contribute.");
      })
      .catch(function () {
        showError("Could not contribute.");
      })
      .finally(function () {
        if (submit) submit.disabled = false;
      });
  }

  form.addEventListener("submit", function (ev) {
    ev.preventDefault();
    submitBoost(true);
  });
})();
