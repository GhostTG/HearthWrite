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
      var on = n.getAttribute("data-hw-cosmetics-nav") === id;
      n.classList.toggle("is-active", on);
      n.classList.toggle("on", on);
      n.setAttribute("aria-selected", on ? "true" : "false");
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
    if (item && item.theme_url && !item.frame_url) {
      return '<div class="m2c-room-card__media m2c-shop-win" aria-hidden="true"><img src="' + escapeHtml(item.theme_url) + '" alt="" loading="lazy" decoding="async" /></div>';
    }
    var id = String(item.pack_id || item.asset_key || "");
    var colors = (cfg.packSwatches && cfg.packSwatches[id]) || [];
    var style = "";
    if (colors.length >= 3) {
      style =
        ' style="--hw-cp-a:' +
        escapeHtml(colors[0]) +
        ";--hw-cp-b:" +
        escapeHtml(colors[1]) +
        ";--hw-cp-c:" +
        escapeHtml(colors[2]) +
        ';"';
    }
    return '<div class="hw-cosmetics__swatch"' + style + ' aria-hidden="true"><i></i><i></i><i></i></div>';
  }

  var CAT_LABELS = {
    theme_pack: "Theme packs",
    pack: "Themes",
    banner: "Banners",
    badge: "Badges",
    username_effect: "Username effects",
  };

  function priceLabel(item, i18n) {
    if (!item.price) return "";
    if (item.currency_type === "site_currency") return item.price + " " + (i18n.wisps || "Wisps");
    return item.price + " " + (i18n.embers || "Embers");
  }

  function renderClayCard(item, mode) {
    var i18n = cfg.i18n || {};
    var pack = isPack(item);
    var rarity = escapeHtml(item.rarity || "common");
    var owned = !!item.owned || mode === "inventory";
    var price = priceLabel(item, i18n);
    var action = "";
    if (mode === "shop") {
      if (item.kind === "room_theme") {
        action = '<button type="button" class="cbtn sm m2-block' + (item.equipped ? "" : " pri") + '" data-hw-room-theme-equip="' + escapeHtml(item.pack_id || "") + '"' + (item.equipped ? " disabled" : "") + ">" + (item.equipped ? "Equipped" : "Equip theme") + "</button>";
      } else if (owned) action = '<button type="button" class="cbtn sm m2-block" disabled>Owned</button>';
      else if (item.purchasable) action = '<button type="button" class="cbtn pri sm m2-block" data-hw-buy="' + item.id + '">Buy</button>';
      else action = '<span class="m2c-note">' + escapeHtml(item.acquisition_label || i18n.earnOnly || "Earn only") + "</span>";
    } else if (item.equipped) {
      action = '<button type="button" class="cbtn sm m2-block" data-hw-unequip="' + escapeHtml(pack ? "pack" : item.category) + '">' + escapeHtml(i18n.unequip || "Unequip") + "</button>";
    } else if (pack) {
      action = '<button type="button" class="cbtn pri sm m2-block" data-hw-equip-pack="' + escapeHtml(item.pack_id) + '">' + escapeHtml(i18n.equip || "Equip") + "</button>";
    } else {
      action = '<button type="button" class="cbtn pri sm m2-block" data-hw-equip="' + item.id + '">' + escapeHtml(i18n.equip || "Equip") + "</button>";
    }
    var preview = pack
      ? renderPackPreview(item)
      : '<div class="hw-cosmetic-preview--' + escapeHtml(item.asset_key || "") + '" aria-hidden="true"></div>';
    return (
      '<article class="' + (pack ? "m2c-pk" : "md-well m2c-it") + (item.equipped ? " eq on" : "") + '" data-item-id="' + item.id + '"' +
      (pack ? ' data-pack-id="' + escapeHtml(item.pack_id) + '"' : "") + ">" +
      (owned ? '<span class="m2c-own-b">Owned</span>' : "") +
      '<div class="m2c-pv">' + preview + "</div>" +
      '<div class="m2c-ih"><h3>' + escapeHtml(item.name) + '</h3><span class="md-chip r-' + rarity + '">' + rarity + "</span></div>" +
      '<div class="m2c-pr">' + (price ? '<span class="m2c-p">' + escapeHtml(price) + "</span>" : "") +
      (item.acquisition_label ? '<span class="m2c-note">' + escapeHtml(item.acquisition_label) + "</span>" : "") +
      "</div>" + action + "</article>"
    );
  }

  function renderShopCards(items) {
    if (!items || !items.length) return '<p class="m2c-empty">Nothing here yet.</p>';
    var packs = [];
    var cats = {};
    items.forEach(function (item) {
      if (isPack(item)) packs.push(item);
      else {
        var cat = item.category || "other";
        (cats[cat] = cats[cat] || []).push(item);
      }
    });
    var html = "";
    if (packs.length) {
      html += '<header class="csh"><h2 class="cst">Theme packs</h2><div class="cshr"><span class="clay-pill lib-count">' + packs.length + '</span></div></header><div class="m2c-packs">' + packs.map(function (item) { return renderClayCard(item, "shop"); }).join("") + "</div>";
    }
    Object.keys(cats).forEach(function (cat) {
      var label = CAT_LABELS[cat] || cat.replace(/_/g, " ");
      html += '<section class="m2c-cat"><header class="csh"><h2 class="cst">' + escapeHtml(label) + '</h2><div class="cshr"><span class="clay-pill lib-count">' + cats[cat].length + '</span></div></header><div class="m2c-grid">' + cats[cat].map(function (item) { return renderClayCard(item, "shop"); }).join("") + "</div></section>";
    });
    return html;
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
    if (!items || !items.length) return '<p class="m2c-empty">Nothing owned yet.</p>';
    var loadout = root.querySelector("[data-hw-cosmetics-loadout]");
    if (loadout) {
      var equipped = items.filter(function (item) { return item.equipped; });
      loadout.innerHTML = equipped.length
        ? equipped.map(function (item) {
            return "<span>" + escapeHtml(CAT_LABELS[item.category] || item.category || "Item") + "<b>" + escapeHtml(item.name) + "</b></span>";
          }).join("")
        : "<span>Nothing equipped.</span>";
    }
    return items.map(function (item) { return renderClayCard(item, "inventory"); }).join("");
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
    (scope || root).querySelectorAll("[data-hw-room-theme-equip]").forEach(function (btn) {
      if (btn.dataset.hwBoundRoom) return;
      btn.dataset.hwBoundRoom = "1";
      btn.addEventListener("click", function () {
        var key = btn.getAttribute("data-hw-room-theme-equip") || "ember";
        var payload = { theme: key };
        if (key === "obsidian") {
          payload.scheme = "dark";
        }
        post("hw_ui_theme_save", payload).then(function (res) {
          if (!res || !res.success) {
            showMsg((res && res.data && res.data.message) || cfg.i18n.error, false);
            return;
          }
          var html = document.documentElement;
          html.setAttribute("data-hw-theme", key);
          if (key === "obsidian") {
            html.setAttribute("data-theme", "dark");
            html.setAttribute("data-hw-palette", "dark");
            html.setAttribute("data-hw-scheme", "dark");
            try { localStorage.setItem("hw:sitePalette", "dark"); } catch (e) {}
          }
          if (typeof window.__hwSyncThemeColor === "function") {
            window.requestAnimationFrame(function () {
              window.__hwSyncThemeColor();
            });
          }
          root.querySelectorAll("[data-hw-room-theme-equip]").forEach(function (b) {
            var on = b.getAttribute("data-hw-room-theme-equip") === key;
            b.disabled = on;
            b.classList.toggle("pri", !on);
            b.textContent = on ? (cfg.i18n.equipped || "Equipped") : "Equip theme";
            var card = b.closest("[data-hw-room-card], .m2c-pk");
            if (card) {
              card.classList.toggle("is-equipped", on);
              card.classList.toggle("eq", on);
              card.classList.toggle("on", on);
            }
          });
          showMsg(cfg.i18n.equipped || "Equipped.", true);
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

  root.querySelectorAll("[data-hw-theme-part-toggle]").forEach(function (input) {
    input.addEventListener("change", function () {
      var part = input.getAttribute("data-hw-theme-part-toggle");
      if (!part) return;
      var val = input.checked ? "1" : "0";
      document.documentElement.setAttribute("data-hw-theme-" + part, val);
      var payload = {};
      payload[part] = val;
      post("hw_ui_theme_parts_save", payload).then(function (res) {
        if (!res || !res.success) {
          showMsg((res && res.data && res.data.message) || cfg.i18n.error, false);
        }
      });
    });
  });

  bindCardActions(root);
})();
