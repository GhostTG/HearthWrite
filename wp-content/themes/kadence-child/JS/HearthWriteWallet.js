(function () {
  "use strict";

  var cfg = window.hwWallet || {};
  var root = document.querySelector("[data-hw-wallet]");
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

  function showMsg(sel, text, ok) {
    var el = typeof sel === "string" ? root.querySelector(sel) : sel;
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

  function setBalances(wallet) {
    if (!wallet) return;
    var e = root.querySelector("[data-hw-embers-balance]");
    var w = root.querySelector("[data-hw-wisps-balance]");
    if (e && typeof wallet.balance !== "undefined") e.textContent = formatNum(wallet.balance);
    if (w && typeof wallet.wisps !== "undefined") w.textContent = formatNum(wallet.wisps);
    root.setAttribute("data-embers", String(wallet.balance || 0));
    root.setAttribute("data-wisps", String(wallet.wisps || 0));
  }

  function escapeHtml(str) {
    return String(str || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  /* Panel nav */
  function activatePanel(id) {
    root.querySelectorAll("[data-hw-wallet-nav]").forEach(function (n) {
      n.classList.toggle("is-active", n.getAttribute("data-hw-wallet-nav") === id);
    });
    var panel = root.querySelector('[data-hw-wallet-panel="' + id + '"]');
    if (panel) {
      var reducedMotion = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
      panel.scrollIntoView({ behavior: reducedMotion ? "auto" : "smooth", block: "start" });
    }
    if (history.replaceState) {
      history.replaceState(null, "", "#" + id);
    }
  }

  root.querySelectorAll("[data-hw-wallet-nav]").forEach(function (link) {
    link.addEventListener("click", function (ev) {
      var id = link.getAttribute("data-hw-wallet-nav");
      if (!id) return;
      ev.preventDefault();
      activatePanel(id);
    });
  });

  root.querySelectorAll("[data-hw-wallet-jump]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var id = btn.getAttribute("data-hw-wallet-jump");
      if (id) activatePanel(id);
    });
  });

  var hash = (location.hash || "").replace(/^#/, "");
  if (hash === "wisps") hash = "send";
  if (hash && root.querySelector('[data-hw-wallet-panel="' + hash + '"]')) {
    activatePanel(hash);
  }

  /* Buy Embers */
  document.addEventListener("hw:checkout:success", function (ev) {
    var d = (ev && ev.detail) || {};
    if (d.kind === "embers" && d.data && d.data.wallet) setBalances(d.data.wallet);
  });

  root.querySelectorAll("[data-hw-buy-embers]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var packId = btn.getAttribute("data-hw-buy-embers");
      showMsg('[data-hw-wallet-msg="buy"]', "");
      if (cfg.stripeLive && window.HWCheckout && window.HWCheckout.available()) {
        window.HWCheckout.open("embers", packId, btn);
        return;
      }
      btn.disabled = true;
      post("hw_create_embers_checkout", { pack_id: packId })
        .then(function (json) {
          if (json && json.success && json.data && json.data.fulfilled) {
            setBalances(json.data.wallet);
            showMsg(
              '[data-hw-wallet-msg="buy"]',
              (json.data && json.data.message) || cfg.i18n.testFulfilled,
              true
            );
            return;
          }
          if (json && json.success && json.data && json.data.url) {
            window.location.href = json.data.url;
            return;
          }
          var msg =
            (json && json.data && json.data.message) ||
            (json && json.data && json.data.coming_soon ? cfg.i18n.checkoutSoon : cfg.i18n.error);
          showMsg('[data-hw-wallet-msg="buy"]', msg || cfg.i18n.error);
        })
        .catch(function () {
          showMsg('[data-hw-wallet-msg="buy"]', cfg.i18n.error);
        })
        .finally(function () {
          btn.disabled = !(cfg.checkoutLive || cfg.stripeLive || cfg.testCheckout);
        });
    });
  });

  /* Dual-currency transfer + identity preview */
  var form = root.querySelector("[data-hw-currency-transfer]");
  if (form) {
    var userInput = form.querySelector("[data-hw-transfer-username]");
    var lookup = form.querySelector("[data-hw-transfer-lookup]");
    var amountInput = form.querySelector("[data-hw-transfer-amount]");
    var tos = form.querySelector("[data-hw-transfer-tos]");
    var sendBtn = form.querySelector("[data-hw-transfer-send]");
    var msg = form.querySelector("[data-hw-transfer-msg]");
    var feeHint = form.querySelector("[data-hw-transfer-fee-hint]");
    var unitEl = form.querySelector("[data-hw-transfer-unit]");
    var presetBtns = form.querySelectorAll("[data-hw-amt-preset]");
    var toUserId = 0;
    var timer = null;

    function selectedCurrency() {
      var checked = form.querySelector("[data-hw-transfer-currency]:checked");
      return checked ? checked.value : "wisps";
    }

    function syncPresets() {
      var val = String(amountInput && amountInput.value ? amountInput.value : "");
      presetBtns.forEach(function (b) {
        b.classList.toggle("is-on", b.getAttribute("data-hw-amt-preset") === val);
      });
    }

    function syncCurrencyChrome() {
      var cur = selectedCurrency();
      form.setAttribute("data-currency", cur);
      if (unitEl) unitEl.textContent = cur === "embers" ? "Embers" : "Wisps";
      refreshSend();
    }

    function refreshFeeHint() {
      if (!feeHint) return;
      if (selectedCurrency() !== "embers") {
        feeHint.hidden = true;
        feeHint.textContent = "";
        return;
      }
      var amount = Number(amountInput && amountInput.value ? amountInput.value : 0);
      var bps = Number(cfg.peerEmberFeeBps || 500);
      var fee = Math.floor((amount * bps) / 10000);
      var credited = Math.max(0, amount - fee);
      var pct = (bps / 100).toFixed(bps % 100 === 0 ? 0 : 1);
      feeHint.hidden = false;
      feeHint.textContent =
        "Recipient receives " +
        formatNum(credited) +
        " Embers after the " +
        pct +
        "% platform fee (" +
        formatNum(fee) +
        " Embers).";
    }

    function refreshSend() {
      var amount = Number(amountInput && amountInput.value ? amountInput.value : 0);
      var currency = selectedCurrency();
      var bal =
        currency === "embers"
          ? Number(root.getAttribute("data-embers") || 0)
          : Number(root.getAttribute("data-wisps") || 0);
      sendBtn.disabled = !(toUserId > 0 && tos && tos.checked && amount >= 1 && amount <= bal);
      var unitLabel = currency === "embers" ? "Embers" : "Wisps";
      sendBtn.textContent = amount >= 1 ? "Send " + formatNum(amount) + " " + unitLabel : "Send " + unitLabel;
      syncPresets();
      refreshFeeHint();
    }

    function renderLookup(user) {
      if (!lookup) return;
      if (!user) {
        lookup.hidden = true;
        lookup.innerHTML = "";
        toUserId = 0;
        refreshSend();
        return;
      }
      toUserId = Number(user.id || 0);
      var stories = Number(user.story_count || 0);
      var storiesLabel = stories === 1 ? "1 story" : stories + " stories";
      var joined = user.joined ? "Joined " + String(user.joined) : "";
      lookup.hidden = false;
      lookup.innerHTML =
        '<div class="hw-embers-wallet__recipient">' +
        '<img class="hw-embers-wallet__recipient-avatar" src="' +
        escapeHtml(user.avatar || "") +
        '" alt="" width="48" height="48" />' +
        '<div class="hw-embers-wallet__recipient-meta">' +
        "<strong>" +
        escapeHtml(user.display_name) +
        "</strong>" +
        "<span>@" +
        escapeHtml(user.login) +
        "</span>" +
        "<small>" +
        escapeHtml(storiesLabel + (joined ? " · " + joined : "")) +
        "</small>" +
        "</div></div>";
      refreshSend();
    }

    if (userInput) {
      userInput.addEventListener("input", function () {
        clearTimeout(timer);
        var name = (userInput.value || "").replace(/^@/, "").trim();
        if (name.length < 2) {
          renderLookup(null);
          return;
        }
        timer = setTimeout(function () {
          post("hw_wisps_lookup_user", { username: name }).then(function (json) {
            if (json && json.success && json.data && json.data.user) {
              showMsg(msg, "");
              renderLookup(json.data.user);
            } else {
              renderLookup(null);
              showMsg(msg, (json && json.data && json.data.message) || cfg.i18n.notFound);
            }
          });
        }, 350);
      });
    }

    form.querySelectorAll("[data-hw-transfer-currency]").forEach(function (radio) {
      radio.addEventListener("change", syncCurrencyChrome);
    });
    presetBtns.forEach(function (btn) {
      btn.addEventListener("click", function () {
        if (!amountInput) return;
        amountInput.value = btn.getAttribute("data-hw-amt-preset") || "";
        refreshSend();
      });
    });
    if (tos) tos.addEventListener("change", refreshSend);
    if (amountInput) amountInput.addEventListener("input", refreshSend);
    syncCurrencyChrome();

    form.addEventListener("submit", function (ev) {
      ev.preventDefault();
      if (sendBtn.disabled) return;
      var currency = selectedCurrency();
      var action = currency === "embers" ? "hw_embers_transfer" : "hw_wisps_transfer";
      sendBtn.disabled = true;
      post(action, {
        to_user_id: String(toUserId),
        amount: String(amountInput.value || "0"),
        tos_accepted: "1",
      })
        .then(function (json) {
          if (json && json.success) {
            showMsg(
              msg,
              (json.data && json.data.message) ||
                (currency === "embers" ? cfg.i18n.sentEmbers : cfg.i18n.sentWisps),
              true
            );
            setBalances(json.data && json.data.wallet);
            return;
          }
          showMsg(msg, (json && json.data && json.data.message) || cfg.i18n.error, false);
        })
        .catch(function () {
          showMsg(msg, cfg.i18n.error, false);
        })
        .finally(refreshSend);
    });

    syncCurrencyChrome();
  }
})();
