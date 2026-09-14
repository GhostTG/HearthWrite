(function () {
  "use strict";

  var cfg = window.hwCosmetics || {};
  var root = document.querySelector("[data-hw-cosmetics]");
  if (!root) return;

  function post(action, data) {
    var body = new FormData();
    body.append("action", action);
    body.append("nonce", cfg.nonce || "");
    Object.keys(data || {}).forEach(function (k) {
      var v = data[k];
      if (Array.isArray(v)) {
        body.append(k, JSON.stringify(v));
      } else {
        body.append(k, v);
      }
    });
    return fetch(cfg.ajax || "/wp-admin/admin-ajax.php", {
      method: "POST",
      credentials: "same-origin",
      body: body,
    }).then(function (r) {
      return r.json();
    });
  }

  function showMsg(text, ok) {
    var el = root.querySelector("[data-hw-cosmetics-msg]");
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

  function setBalances(b) {
    if (!b) return;
    var e = root.querySelector("[data-hw-embers-balance]");
    var w = root.querySelector("[data-hw-wisps-balance]");
    if (e && typeof b.embers !== "undefined") e.textContent = formatNum(b.embers);
    if (w && typeof b.wisps !== "undefined") w.textContent = formatNum(b.wisps);
    root.setAttribute("data-embers", String(b.embers || 0));
    root.setAttribute("data-wisps", String(b.wisps || 0));
  }

  function activatePanel(id) {
    root.querySelectorAll("[data-hw-cosmetics-nav]").forEach(function (n) {
      n.classList.toggle("is-active", n.getAttribute("data-hw-cosmetics-nav") === id);
    });
    root.querySelectorAll("[data-hw-cosmetics-panel]").forEach(function (panel) {
      panel.hidden = panel.getAttribute("data-hw-cosmetics-panel") !== id;
    });
    if (history.replaceState) {
      history.replaceState(null, "", "#" + id);
    }
  }

  root.querySelectorAll("[data-hw-cosmetics-nav]").forEach(function (link) {
    link.addEventListener("click", function (ev) {
      var id = link.getAttribute("data-hw-cosmetics-nav");
      if (!id) return;
      ev.preventDefault();
      activatePanel(id);
    });
  });

  if (location.hash) {
    var hash = location.hash.replace(/^#/, "");
    if (root.querySelector('[data-hw-cosmetics-panel="' + hash + '"]')) {
      activatePanel(hash);
    }
  }

  function filterShop() {
    var filters = root.querySelector("[data-hw-cosmetics-filters]");
    if (!filters) return;
    var data = {
      category: (filters.querySelector('[data-hw-filter="category"]') || {}).value || "",
      rarity: (filters.querySelector('[data-hw-filter="rarity"]') || {}).value || "",
      currency: (filters.querySelector('[data-hw-filter="currency"]') || {}).value || "",
      sort: (filters.querySelector('[data-hw-filter="sort"]') || {}).value || "rarity",
    };
    post("hw_cosmetics_shop", data).then(function (res) {
      if (!res || !res.success) {
        showMsg((res && res.data && res.data.message) || cfg.i18n.error, false);
        return;
      }
      setBalances(res.data.balances);
      var shop = root.querySelector("[data-hw-cosmetics-shop]");
      if (shop && res.data.items) {
        shop.innerHTML = renderShopCards(res.data.items);
        bindCardActions(shop);
      }
    });
  }

  function escapeHtml(str) {
    return String(str || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function isPack(item) {
    return !!(item && (item.kind === "pack" || item.pack_id));
  }

  function renderPackPreview(item) {
    var packId = escapeHtml(item.pack_id || item.asset_key || "");
    var html = '<div class="hw-cosmetics__pack-preview" aria-hidden="true">';
    if (item.theme_url) {
      html +=
        '<img class="hw-cosmetics__pack-scene" src="' +
        escapeHtml(item.theme_url) +
        '" alt="" loading="lazy" decoding="async" />';
    }
    if (item.avatar_url) {
      html +=
        '<span class="hw-flair-avatar hw-cosmetics__pack-avatar hw-cosmetic-pack hw-cosmetic-pack--' +
        packId +
        '"><img class="hw-profile__avatar" src="' +
        escapeHtml(item.avatar_url) +
        '" alt="" width="64" height="64" loading="lazy" decoding="async" />';
      if (item.frame_url) {
        html +=
          '<span class="hw-cosmetic-frame" aria-hidden="true"><img class="hw-cosmetic-frame__img" src="' +
          escapeHtml(item.frame_url) +
          '" alt="" /></span>';
      }
      html += "</span>";
    }
    html += "</div>";
    return html;
  }

  function renderShopCards(items) {
    if (!items || !items.length) {
      return '<p class="hw-cosmetics__empty">Nothing here yet.</p>';
    }
    var i18n = cfg.i18n || {};
    return items
      .map(function (item) {
        var pack = isPack(item);
        var actions = "";
        if (item.owned) {
          actions = '<span class="hw-cosmetics__owned">' + escapeHtml(i18n.owned || "Owned") + "</span>";
        } else if (item.purchasable) {
          var label =
            item.currency_type === "site_currency"
              ? item.price + " " + (i18n.wisps || "Wisps")
              : item.price + " " + (i18n.embers || "Embers");
          actions =
            '<button type="button" class="hw-cosmetics__btn hw-cosmetics__btn--buy" data-hw-buy="' +
            item.id +
            '">' +
            escapeHtml(label) +
            "</button>";
        } else if (item.source_type === "earned" || item.source_type === "author_tied") {
          actions =
            '<span class="hw-cosmetics__earn">' +
            escapeHtml(item.acquisition_label || i18n.earnOnly || "Earn only") +
            "</span>";
        } else if (item.is_seasonal && !item.in_season) {
          actions = '<span class="hw-cosmetics__season">' + escapeHtml(i18n.returnsLater || "Returns later") + "</span>";
        } else {
          actions = '<span class="hw-cosmetics__earn">Unavailable</span>';
        }
        var preview = pack
          ? renderPackPreview(item)
          : '<div class="hw-cosmetics__card-preview hw-cosmetic-preview--' +
            escapeHtml(item.asset_key || "") +
            '" aria-hidden="true"></div>';
        var blurb = item.blurb
          ? '<p class="hw-cosmetics__card-blurb">' + escapeHtml(item.blurb) + "</p>"
          : "";
        return (
          '<article class="hw-cosmetics__card rarity-' +
          escapeHtml(item.rarity) +
          (pack ? " hw-cosmetics__card--pack" : "") +
          '" data-item-id="' +
          item.id +
          '"' +
          (pack ? ' data-pack-id="' + escapeHtml(item.pack_id) + '"' : "") +
          ">" +
          preview +
          '<div class="hw-cosmetics__card-body">' +
          '<h3 class="hw-cosmetics__card-title">' +
          escapeHtml(item.name) +
          "</h3>" +
          blurb +
          '<p class="hw-cosmetics__card-meta">' +
          '<span class="hw-cosmetics__pill">' +
          escapeHtml(item.rarity) +
          "</span>" +
          '<span class="hw-cosmetics__pill">' +
          escapeHtml(item.acquisition_label) +
          "</span>" +
          '<span class="hw-cosmetics__pill">' +
          escapeHtml(pack ? "Theme pack" : item.category) +
          "</span></p>" +
          '<div class="hw-cosmetics__card-actions">' +
          actions +
          "</div></div></article>"
        );
      })
      .join("");
  }

  function refreshInventory() {
    return post("hw_cosmetics_inventory", {}).then(function (res) {
      if (!res || !res.success) return;
      setBalances(res.data.balances);
      var inv = root.querySelector("[data-hw-cosmetics-inventory]");
      if (inv && res.data.items) {
        inv.innerHTML = renderInventoryCards(res.data.items);
        bindCardActions(inv);
      }
    });
  }

  function renderInventoryCards(items) {
    var i18n = cfg.i18n || {};
    if (!items || !items.length) {
      return '<p class="hw-cosmetics__empty">Nothing owned yet.</p>';
    }
    return items
      .map(function (item) {
        var pack = isPack(item);
        var btn;
        if (item.equipped) {
          btn =
            '<button type="button" class="hw-cosmetics__btn" data-hw-unequip="' +
            escapeHtml(pack ? "pack" : item.category) +
            '">' +
            escapeHtml(i18n.unequip || "Unequip") +
            "</button>";
        } else if (pack) {
          btn =
            '<button type="button" class="hw-cosmetics__btn hw-cosmetics__btn--ember" data-hw-equip-pack="' +
            escapeHtml(item.pack_id) +
            '">' +
            escapeHtml(i18n.equip || "Equip") +
            "</button>";
        } else {
          btn =
            '<button type="button" class="hw-cosmetics__btn hw-cosmetics__btn--ember" data-hw-equip="' +
            item.id +
            '">' +
            escapeHtml(i18n.equip || "Equip") +
            "</button>";
        }
        var preview = pack
          ? renderPackPreview(item)
          : '<div class="hw-cosmetics__card-preview hw-cosmetic-preview--' +
            escapeHtml(item.asset_key || "") +
            '" aria-hidden="true"></div>';
        return (
          '<article class="hw-cosmetics__card rarity-' +
          escapeHtml(item.rarity) +
          (pack ? " hw-cosmetics__card--pack" : "") +
          '" data-item-id="' +
          item.id +
          '"' +
          (pack ? ' data-pack-id="' + escapeHtml(item.pack_id) + '"' : "") +
          ">" +
          preview +
          '<div class="hw-cosmetics__card-body">' +
          '<h3 class="hw-cosmetics__card-title">' +
          escapeHtml(item.name) +
          "</h3>" +
          '<p class="hw-cosmetics__card-meta">' +
          '<span class="hw-cosmetics__pill">' +
          escapeHtml(item.rarity) +
          "</span>" +
          '<span class="hw-cosmetics__pill">' +
          escapeHtml(item.acquisition_label) +
          "</span></p>" +
          '<div class="hw-cosmetics__card-actions">' +
          btn +
          "</div></div></article>"
        );
      })
      .join("");
  }

  function bindCardActions(scope) {
    (scope || root).querySelectorAll("[data-hw-buy]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var id = btn.getAttribute("data-hw-buy");
        btn.disabled = true;
        post("hw_cosmetics_purchase", { item_id: id }).then(function (res) {
          btn.disabled = false;
          if (!res || !res.success) {
            showMsg((res && res.data && res.data.message) || cfg.i18n.error, false);
            if (res && res.data && res.data.balances) setBalances(res.data.balances);
            return;
          }
          showMsg(cfg.i18n.bought || "Added to inventory.", true);
          setBalances(res.data.balances);
          filterShop();
          refreshInventory();
        });
      });
    });
    (scope || root).querySelectorAll("[data-hw-equip]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        post("hw_cosmetics_equip", { item_id: btn.getAttribute("data-hw-equip") }).then(function (res) {
          if (!res || !res.success) {
            showMsg((res && res.data && res.data.message) || cfg.i18n.error, false);
            return;
          }
          showMsg(cfg.i18n.equipped || "Equipped.", true);
          refreshInventory();
        });
      });
    });
    (scope || root).querySelectorAll("[data-hw-equip-pack]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        post("hw_cosmetics_equip_pack", { pack_id: btn.getAttribute("data-hw-equip-pack") }).then(function (res) {
          if (!res || !res.success) {
            showMsg((res && res.data && res.data.message) || cfg.i18n.error, false);
            return;
          }
          showMsg(cfg.i18n.equipped || "Equipped.", true);
          refreshInventory();
        });
      });
    });
    (scope || root).querySelectorAll("[data-hw-unequip]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        post("hw_cosmetics_unequip", { category: btn.getAttribute("data-hw-unequip") }).then(function (res) {
          if (!res || !res.success) {
            showMsg((res && res.data && res.data.message) || cfg.i18n.error, false);
            return;
          }
          showMsg(cfg.i18n.unequipped || "Unequipped.", true);
          refreshInventory();
        });
      });
    });
  }

  var filters = root.querySelector("[data-hw-cosmetics-filters]");
  if (filters) {
    filters.querySelectorAll("select").forEach(function (sel) {
      sel.addEventListener("change", filterShop);
    });
  }

  bindCardActions(root);
})();
