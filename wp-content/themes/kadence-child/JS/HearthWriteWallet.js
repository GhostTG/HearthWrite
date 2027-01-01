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
    if (d.kind === "embers" && d.data && d.data.wallet) {
      setBalances(d.data.wallet);
      if (typeof loadLedgerPage === "function") loadLedgerPage(1);
    }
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
            if (typeof loadLedgerPage === "function") loadLedgerPage(1);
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

    function maxForCurrency(cur) {
      if (cur === "embers") {
        return Number(cfg.transferMaxEmbers || (amountInput && amountInput.getAttribute("data-max-embers")) || 5000);
      }
      return Number(cfg.transferMaxWisps || (amountInput && amountInput.getAttribute("data-max-wisps")) || 500);
    }

    function syncCurrencyChrome() {
      var cur = selectedCurrency();
      var limit = maxForCurrency(cur);
      form.setAttribute("data-currency", cur);
      if (unitEl) unitEl.textContent = cur === "embers" ? "Embers" : "Wisps";
      if (amountInput) {
        amountInput.max = String(limit);
      }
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
      var limit = maxForCurrency(currency);
      var bal =
        currency === "embers"
          ? Number(root.getAttribute("data-embers") || 0)
          : Number(root.getAttribute("data-wisps") || 0);
      var unitLabel = currency === "embers" ? "Embers" : "Wisps";
      if (amount > limit && msg) {
        var tpl = (cfg.i18n && cfg.i18n.maxExceeded) || "Transfers are limited to %1$s %2$s at a time.";
        showMsg(msg, tpl.replace("%1$s", formatNum(limit)).replace("%2$s", unitLabel), false);
      }
      sendBtn.disabled = !(toUserId > 0 && tos && tos.checked && amount >= 1 && amount <= bal && amount <= limit);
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
            if (typeof loadLedgerPage === "function") loadLedgerPage(1);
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

  /* 14-day self-serve unspent pack refunds */
  root.querySelectorAll("[data-hw-refund-pack]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var entryId = btn.getAttribute("data-hw-refund-pack");
      var embers = btn.getAttribute("data-embers") || "";
      var usd = btn.getAttribute("data-amount-label") || "";
      if (!entryId) return;
      var tpl = (cfg.i18n && cfg.i18n.refundConfirm) || "Refund %1$s (%2$s unspent Embers)? Processing fees are non-refundable.";
      if (!window.confirm(tpl.replace("%1$s", usd).replace("%2$s", formatNum(embers)))) return;
      btn.disabled = true;
      showMsg("[data-hw-refund-msg]", "");
      post("hw_refund_unspent_pack", { entry_id: entryId })
        .then(function (json) {
          if (json && json.success) {
            setBalances(json.data && json.data.wallet);
            var row = btn.closest("[data-hw-refund-row]");
            if (row) row.remove();
            showMsg("[data-hw-refund-msg]", (json.data && json.data.message) || (cfg.i18n && cfg.i18n.refunded) || "Refunded.", true);
            if (typeof loadLedgerPage === "function") loadLedgerPage(1);
            return;
          }
          btn.disabled = false;
          showMsg("[data-hw-refund-msg]", (json && json.data && json.data.message) || cfg.i18n.error, false);
        })
        .catch(function () {
          btn.disabled = false;
          showMsg("[data-hw-refund-msg]", cfg.i18n.error, false);
        });
    });
  });

  /* Paginated, filterable ledger + CSV export */
  var ledgerPanel = root.querySelector("[data-hw-ledger-panel]");
  var loadLedgerPage = null;
  if (ledgerPanel) {
    var listEl = ledgerPanel.querySelector("[data-hw-ledger-list]");
    var countEl = ledgerPanel.querySelector("[data-hw-ledger-count]");
    var csvLink = ledgerPanel.querySelector("[data-hw-ledger-csv]");
    var pagerEl = ledgerPanel.querySelector("[data-hw-ledger-pager]");
    var prevBtn = ledgerPanel.querySelector("[data-hw-ledger-prev]");
    var nextBtn = ledgerPanel.querySelector("[data-hw-ledger-next]");
    var pageLabel = ledgerPanel.querySelector("[data-hw-ledger-page-label]");
    var filterEls = ledgerPanel.querySelectorAll("[data-hw-ledger-filter]");
    var curPage = Number(ledgerPanel.getAttribute("data-page") || 1);
    var totalPages = Number(ledgerPanel.getAttribute("data-total-pages") || 1);
    var emberIconHtml = (root.querySelector(".m2w-bal-card--ember .m2w-bal-ico") || {}).innerHTML || "";
    var wispIconHtml = (root.querySelector(".m2w-bal-card--wisp .m2w-bal-ico") || {}).innerHTML || "";

    function activeFilters() {
      var out = { currency: "all", direction: "all", date_range: "all" };
      filterEls.forEach(function (sel) {
        var k = sel.getAttribute("data-hw-ledger-filter");
        if (k) out[k] = sel.value || "all";
      });
      return out;
    }

    function syncCsvLink() {
      if (!csvLink || !cfg.csvBase) return;
      try {
        var url = new URL(cfg.csvBase, window.location.origin);
        var f = activeFilters();
        url.searchParams.set("currency", f.currency);
        url.searchParams.set("direction", f.direction);
        url.searchParams.set("date_range", f.date_range);
        csvLink.setAttribute("href", url.toString());
      } catch (e) {}
    }

    function renderLedgerRows(entries) {
      if (!listEl) return;
      if (!entries || !entries.length) {
        listEl.innerHTML = '<p class="hw-wallet__hint">' + escapeHtml((cfg.i18n && cfg.i18n.emptyLedger) || "No matching ledger activity.") + "</p>";
        return;
      }
      listEl.innerHTML = entries
        .map(function (row) {
          var amt = Number(row.amount || 0);
          var isWisp = String(row.currency || "").toLowerCase() === "wisps";
          var cls = (amt < 0 ? "spend" : "earn") + (isWisp ? " is-wisp" : " is-ember");
          var icon = isWisp ? wispIconHtml : emberIconHtml;
          var amtStr = (amt < 0 ? "" : "+") + formatNum(amt);
          return (
            '<div class="m2w-row">' +
            '<span class="jt-med" aria-hidden="true">' + icon + "</span>" +
            '<div class="m2w-l"><h3>' + escapeHtml(row.label || "") + "</h3>" +
            (row.created_at ? '<span class="m2w-date">' + escapeHtml(row.created_at) + "</span>" : "") +
            '</div><b class="m2w-a ' + cls + '">' + escapeHtml(amtStr) + "</b></div>"
          );
        })
        .join("");
    }

    loadLedgerPage = function (page) {
      var f = activeFilters();
      syncCsvLink();
      post("hw_wallet_ledger", {
        page: String(Math.max(1, page || 1)),
        per_page: "12",
        currency: f.currency,
        direction: f.direction,
        date_range: f.date_range,
      })
        .then(function (json) {
          if (!json || !json.success || !json.data) return;
          var d = json.data;
          curPage = Number(d.page || 1);
          totalPages = Math.max(1, Number(d.total_pages || 1));
          ledgerPanel.setAttribute("data-page", String(curPage));
          ledgerPanel.setAttribute("data-total-pages", String(totalPages));
          if (countEl) countEl.textContent = formatNum(d.total || 0);
          renderLedgerRows(d.entries || []);
          if (pagerEl) pagerEl.hidden = totalPages <= 1;
          if (prevBtn) prevBtn.disabled = curPage <= 1;
          if (nextBtn) nextBtn.disabled = curPage >= totalPages;
          if (pageLabel) {
            var tpl = (cfg.i18n && cfg.i18n.pageOf) || "Page %1$d of %2$d";
            pageLabel.textContent = tpl.replace("%1$d", String(curPage)).replace("%2$d", String(totalPages));
          }
        })
        .catch(function () {});
    };

    filterEls.forEach(function (sel) {
      sel.addEventListener("change", function () {
        loadLedgerPage(1);
      });
    });
    if (prevBtn) {
      prevBtn.addEventListener("click", function () {
        if (curPage > 1) loadLedgerPage(curPage - 1);
      });
    }
    if (nextBtn) {
      nextBtn.addEventListener("click", function () {
        if (curPage < totalPages) loadLedgerPage(curPage + 1);
      });
    }
    syncCsvLink();
  }
})();
