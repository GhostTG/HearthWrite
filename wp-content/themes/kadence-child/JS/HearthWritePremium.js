(function () {
  "use strict";

  var cfg = window.hwPremium || {};
  var root = document.querySelector("[data-hw-premium]");
  if (!root) return;

  function post(action, data) {
    var body = new FormData();
    body.append("action", action);
    body.append("nonce", cfg.nonce || "");
    Object.keys(data || {}).forEach(function (k) {
      body.append(k, data[k]);
    });
    return fetch(cfg.ajax || "/wp-admin/admin-ajax.php", {
      method: "POST",
      credentials: "same-origin",
      body: body,
    }).then(function (r) {
      return r.json();
    });
  }

  function showMsg(text) {
    var el = root.querySelector("[data-hw-premium-msg]");
    if (!el) return;
    el.hidden = !text;
    el.textContent = text || "";
  }

  document.addEventListener("hw:checkout:closed", function (ev) {
    if (ev && ev.detail && ev.detail.success) window.location.reload();
  });

  var currentInterval = root.getAttribute("data-billing-interval") || "month";

  root.querySelectorAll("[data-hw-interval]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var next = btn.getAttribute("data-hw-interval") === "year" ? "year" : "month";
      currentInterval = next;
      root.setAttribute("data-billing-interval", next);
      root.querySelectorAll("[data-hw-interval]").forEach(function (b) {
        var active = b.getAttribute("data-hw-interval") === next;
        b.classList.toggle("is-active", active);
        b.setAttribute("aria-pressed", active ? "true" : "false");
      });
      root.querySelectorAll(".m2p-price").forEach(function (priceEl) {
        var valEl = priceEl.querySelector("[data-hw-price-val]");
        var unitEl = priceEl.querySelector("[data-hw-price-unit]");
        if (valEl) {
          valEl.textContent = next === "year"
            ? (priceEl.getAttribute("data-price-year") || valEl.textContent)
            : (priceEl.getAttribute("data-price-month") || valEl.textContent);
        }
        if (unitEl) {
          unitEl.textContent = next === "year" ? "/ year" : "/ month";
        }
      });
    });
  });

  root.querySelectorAll("[data-hw-subscribe]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var plan = btn.getAttribute("data-hw-subscribe");
      showMsg("");
      if (cfg.stripeLive && window.HWCheckout && window.HWCheckout.available()) {
        window.HWCheckout.open("premium", plan, btn, currentInterval);
        return;
      }
      btn.disabled = true;
      post("hw_create_premium_checkout", { plan_slug: plan, billing_interval: currentInterval })
        .then(function (json) {
          if (json && json.success && json.data && json.data.url) {
            window.location.href = json.data.url;
            return;
          }
          var msg =
            (json && json.data && json.data.message) ||
            (json && json.data && json.data.coming_soon ? cfg.i18n.soon : cfg.i18n.error);
          showMsg(msg || cfg.i18n.error);
        })
        .catch(function () {
          showMsg(cfg.i18n.error);
        })
        .finally(function () {
          btn.disabled = !cfg.stripeLive;
        });
    });
  });

  var portal = root.querySelector("[data-hw-billing-portal]");
  if (portal) {
    portal.addEventListener("click", function () {
      showMsg("");
      portal.disabled = true;
      post("hw_create_billing_portal", {})
        .then(function (json) {
          if (json && json.success && json.data && json.data.url) {
            window.location.href = json.data.url;
            return;
          }
          showMsg((json && json.data && json.data.message) || cfg.i18n.error);
        })
        .catch(function () {
          showMsg(cfg.i18n.error);
        })
        .finally(function () {
          portal.disabled = !cfg.stripeLive;
        });
    });
  }
})();
