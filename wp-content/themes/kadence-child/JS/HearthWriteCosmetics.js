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
    room_theme: "Site theme",
    theme_pack: "Theme packs",
    shelf_material: "Shelf materials",
    bg_texture: "Wall textures",
    window_scene: "Window scenes",
    ledge_prop: "Ledge props",
    reader_divider: "Chapter dividers",
    reader_paper: "Reader paper",
    typing_fx: "Typing effects",
    profile_banner: "Profile banners",
    banner: "Profile banners",
    avatar_frame: "Avatar frames",
    badge: "Badges",
    username_fx: "Username effects",
    username_effect: "Username effects",
    action_fx: "Action effects",
    pack: "Themes",
  };

  function badgeSvg(assetKey, size) {
    var key = String(assetKey || "").toLowerCase();
    var s = Math.max(14, Math.min(64, Number(size) || 20));
    if (key === "creator-hearth" || key === "creator_hearth") {
      return (
        '<svg class="hw-cosmetic-badge__svg hw-cosmetic-badge__svg--creator-hearth" width="' + s + '" height="' + s + '" viewBox="0 0 36 36" fill="none" aria-hidden="true">' +
        '<polygon points="18,2.5 31,9.8 31,26.2 18,33.5 5,26.2 5,9.8" fill="var(--well)" stroke="var(--clink)" stroke-width="2"/>' +
        '<polygon points="18,6.2 27.5,11.6 27.5,24.4 18,29.8 8.5,24.4 8.5,11.6" fill="none" stroke="var(--cline)" stroke-width="1"/>' +
        '<path d="M18 9.2C21.4 13.6 23 17 22 20.6C21.2 23.4 19.6 24.8 18 24.8C16.4 24.8 14.8 23.4 14 20.6C13 17 14.6 13.6 18 9.2Z" fill="var(--cbtn)"/>' +
        '<path d="M18 14.2L20.4 20.6L18 23.2L15.6 20.6L18 14.2Z" fill="var(--pri-ink)" opacity="0.9"/>' +
        '<circle cx="18" cy="19.6" r="1.15" fill="var(--cbtn)"/>' +
        "</svg>"
      );
    }
    if (key === "spark-reader" || key === "spark_reader") {
      return (
        '<svg class="hw-cosmetic-badge__svg hw-cosmetic-badge__svg--spark-reader" width="' + s + '" height="' + s + '" viewBox="0 0 36 36" fill="none" aria-hidden="true">' +
        '<circle cx="18" cy="18" r="15.5" fill="var(--well)" stroke="var(--clink)" stroke-width="2"/>' +
        '<path d="M9.5 23.2C12.2 21.8 15.2 21.8 18 23.5C20.8 21.8 23.8 21.8 26.5 23.2V14.8C23.8 13.5 20.8 13.7 18 15.6C15.2 13.7 12.2 13.5 9.5 14.8V23.2Z" fill="var(--surface)" stroke="var(--clink)" stroke-width="1.5" stroke-linejoin="round"/>' +
        '<path d="M18 15.6V23.5" stroke="var(--cline)" stroke-width="1.2"/>' +
        '<path d="M18 5.8L19.4 9.6L23.2 11L19.4 12.4L18 16.2L16.6 12.4L12.8 11L16.6 9.6L18 5.8Z" fill="var(--cbtn)"/>' +
        "</svg>"
      );
    }
    return (
      '<svg class="hw-cosmetic-badge__svg hw-cosmetic-badge__svg--seal" width="' + s + '" height="' + s + '" viewBox="0 0 36 36" fill="none" aria-hidden="true">' +
      '<polygon points="18,3 30.5,10.2 30.5,25.8 18,33 5.5,25.8 5.5,10.2" fill="var(--well)" stroke="var(--clink)" stroke-width="2"/>' +
      '<path d="M18 9L20.4 15.6L27 18L20.4 20.4L18 27L15.6 20.4L9 18L15.6 15.6L18 9Z" fill="var(--cbtn)"/>' +
      "</svg>"
    );
  }

  function renderItemPreview(item) {
    var cat = String((item && item.category) || "");
    var asset = String((item && item.asset_key) || "");
    var img = (item && (item.image_url || (item.meta && item.meta.image_url))) || "";
    var frameUrl = (item && item.frame_url) || "";
    var badgeUrl = (item && item.badge_url) || "";
    var scale = Number((item && item.meta && item.meta.frame_scale) || 1.72).toFixed(2);
    var av = (cfg.user && cfg.user.avatar) || "";
    var uname = (cfg.user && cfg.user.name) || "Reader";

    if (frameUrl || cat === "avatar_frame" || cat === "border") {
      return (
        '<div class="m2c-pk-preview m2c-item-frame-preview" aria-hidden="true"><span class="m2c-pk-av">' +
        (av ? '<img class="m2c-pk-av__img" src="' + escapeHtml(av) + '" alt="" width="56" height="56" loading="lazy" decoding="async" />' : "") +
        (frameUrl
          ? '<img class="m2c-pk-av__frame" src="' + escapeHtml(frameUrl) + '" alt="" width="112" height="112" style="--hw-frame-scale:' + escapeHtml(scale) + '" loading="lazy" decoding="async" />'
          : '<span class="hw-cosmetic-frame hw-cosmetic-frame--' + escapeHtml(asset) + ' hw-cosmetic-frame--css"></span>') +
        "</span></div>"
      );
    }
    if (cat === "badge") {
      var bUrl = badgeUrl || img;
      return (
        '<div class="m2c-pv-badge m2c-pv-badge--' + escapeHtml(asset) + '" aria-hidden="true"><span class="m2c-pv-badge__medallion">' +
        (bUrl ? '<img src="' + escapeHtml(bUrl) + '" alt="" width="48" height="48" loading="lazy" decoding="async" />' : badgeSvg(asset, 46)) +
        "</span></div>"
      );
    }
    if (cat === "username_fx" || cat === "username_effect") {
      return (
        '<div class="m2c-pv-uname" aria-hidden="true"><span class="m2c-pv-uname__sample hw-uname--' + escapeHtml(asset) + '">@' + escapeHtml(uname) + "</span></div>"
      );
    }
    if (cat === "profile_banner" || cat === "banner") {
      if (img) {
        return '<div class="m2c-room-card__media m2c-shop-win" aria-hidden="true"><img src="' + escapeHtml(img) + '" alt="" loading="lazy" decoding="async" /></div>';
      }
      return '<div class="m2c-pv-banner-fallback" aria-hidden="true"><span class="m2c-pv-banner-fallback__arch"></span><span class="m2c-pv-banner-fallback__label">' + escapeHtml(item.name || "") + "</span></div>";
    }
    if (cat === "reader_divider") {
      return (
        '<div class="m2c-pv-divider" aria-hidden="true"><span class="m2c-pv-divider__line"></span>' +
        (img ? '<img class="m2c-pv-divider__img" src="' + escapeHtml(img) + '" alt="" loading="lazy" decoding="async" />' : '<span class="m2c-pv-divider__glyph">✦</span>') +
        '<span class="m2c-pv-divider__line is-short"></span></div>'
      );
    }
    if (cat === "reader_paper") {
      return '<div class="m2c-pv-paper m2c-pv-paper--' + escapeHtml(asset) + '" aria-hidden="true"><span class="m2c-pv-paper__excerpt">“The hearthfire steadied against the dark glass…”</span></div>';
    }
    if (cat === "typing_fx" || cat === "action_fx") {
      return '<div class="m2c-pv-fx m2c-pv-fx--' + escapeHtml(asset) + '" aria-hidden="true"><span class="m2c-pv-fx__sparks"><i></i><i></i><i></i></span><span class="m2c-pv-fx__label">' + escapeHtml(item.name || "") + "</span></div>";
    }
    if (img) {
      return '<div class="m2c-room-card__media m2c-shop-win" aria-hidden="true"><img src="' + escapeHtml(img) + '" alt="" loading="lazy" decoding="async" /></div>';
    }
    return '<div class="m2c-pv-badge" aria-hidden="true"><span class="m2c-pv-badge__medallion">' + badgeSvg(asset, 42) + "</span></div>";
  }

  function priceLabel(item, i18n) {
    if (item && item.source_type === "free" && !item.price) return "Free";
    if (!item.price) return "";
    if (item.currency_type === "site_currency") return item.price + " " + (i18n.wisps || "Wisps");
    return item.price + " " + (i18n.embers || "Embers");
  }

  function cardShape(item, isRoomTheme) {
    var cat = String((item && item.category) || "");
    if (isRoomTheme || ["profile_banner", "banner", "window_scene", "bg_texture", "shelf_material", "reader_paper", "theme_pack"].indexOf(cat) !== -1) {
      return "landscape";
    }
    if (["username_fx", "username_effect", "reader_divider", "typing_fx", "action_fx"].indexOf(cat) !== -1) {
      return "wide";
    }
    return "square";
  }

  function renderClayCard(item, mode) {
    var i18n = cfg.i18n || {};
    var isRoom = !!(item && item.kind === "room_theme");
    var pack = isRoom || isPack(item);
    var rarity = escapeHtml(item.rarity || "common");
    var owned = !!item.owned || mode === "inventory";
    var price = priceLabel(item, i18n);
    var shape = cardShape(item, isRoom);
    var pvImg = item.theme_url || item.frame_url || item.badge_url || item.image_url || "";
    var pvScale = Number((item && item.meta && item.meta.frame_scale) || 1.72).toFixed(2);
    var action = "";
    if (mode === "shop") {
      if (isRoom) {
        action = '<button type="button" class="cbtn sm m2-block' + (item.equipped ? "" : " pri") + '" data-hw-room-theme-equip="' + escapeHtml(item.pack_id || "") + '"' + (item.equipped ? " disabled" : "") + ">" + (item.equipped ? "Equipped" : "Equip theme") + "</button>";
      } else if (owned) action = '<button type="button" class="cbtn sm m2-block" disabled>Owned</button>';
      else if (item.purchasable) {
        var buyLabel = item.source_type === "free" && !item.price ? "Claim" : (i18n.buy || "Buy");
        action = '<button type="button" class="cbtn pri sm m2-block" data-hw-buy="' + item.id + '">' + escapeHtml(buyLabel) + "</button>";
      }
      else action = '<span class="m2c-note">' + escapeHtml(item.acquisition_label || i18n.earnOnly || "Earn only") + "</span>";
    } else if (item.equipped) {
      action = '<button type="button" class="cbtn sm m2-block" data-hw-unequip="' + escapeHtml(pack ? "pack" : item.category) + '">' + escapeHtml(i18n.unequip || "Unequip") + "</button>";
    } else if (pack) {
      action = '<button type="button" class="cbtn pri sm m2-block" data-hw-equip-pack="' + escapeHtml(item.pack_id) + '">' + escapeHtml(i18n.equip || "Equip") + "</button>";
    } else {
      action = '<button type="button" class="cbtn pri sm m2-block" data-hw-equip="' + item.id + '">' + escapeHtml(i18n.equip || "Equip") + "</button>";
    }
    var preview = pack ? renderPackPreview(item) : renderItemPreview(item);
    var previewBtn =
      '<button type="button" class="cbtn sm m2c-pv-btn" data-hw-preview' +
      ' data-preview-id="' + escapeHtml(item.id || 0) + '"' +
      ' data-preview-kind="' + (isRoom ? "room_theme" : pack ? "pack" : "item") + '"' +
      ' data-preview-category="' + escapeHtml(item.category || (isRoom ? "room_theme" : "theme_pack")) + '"' +
      ' data-preview-asset="' + escapeHtml(item.asset_key || "") + '"' +
      ' data-preview-pack="' + escapeHtml(item.pack_id || "") + '"' +
      ' data-preview-name="' + escapeHtml(item.name || "") + '"' +
      ' data-preview-rarity="' + rarity + '"' +
      ' data-preview-price="' + escapeHtml(price) + '"' +
      ' data-preview-img="' + escapeHtml(pvImg) + '"' +
      ' data-preview-scale="' + escapeHtml(pvScale) + '">' +
      escapeHtml(i18n.preview || "Preview") +
      "</button>";
    var cardClass = isRoom ? "m2c-theme-card" : pack ? "m2c-pk" : "md-well m2c-it";
    return (
      '<article class="' + cardClass + (item.equipped ? " eq on" : "") + '" data-item-id="' + item.id + '"' +
      (pack ? ' data-pack-id="' + escapeHtml(item.pack_id) + '"' : "") +
      ' data-shape="' + shape + '">' +
      (owned ? '<span class="m2c-own-b">Owned</span>' : "") +
      '<div class="m2c-pv m2c-pv--' + shape + '">' + preview + "</div>" +
      '<div class="m2c-card-body">' +
      '<div class="m2c-ih"><h3>' + escapeHtml(item.name) + '</h3><span class="md-chip r-' + rarity + '">' + rarity + "</span></div>" +
      '<div class="m2c-pr">' + (price ? '<span class="m2c-p">' + escapeHtml(price) + "</span>" : "") +
      (item.acquisition_label && item.acquisition_label !== price ? '<span class="m2c-note">' + escapeHtml(item.acquisition_label) + "</span>" : "") +
      '</div><div class="m2c-actions">' + previewBtn + action + "</div></div></article>"
    );
  }

  function renderShopCards(items) {
    if (!items || !items.length) return '<p class="m2c-empty">Nothing here yet.</p>';
    var themes = [];
    var packs = [];
    var cats = {};
    items.forEach(function (item) {
      if (item && item.kind === "room_theme") themes.push(item);
      else if (isPack(item)) packs.push(item);
      else {
        var cat = item.category || "other";
        (cats[cat] = cats[cat] || []).push(item);
      }
    });
    var html = "";
    if (themes.length) {
      html += '<section class="m2c-cat m2c-cat--themes"><header class="csh"><h2 class="cst">Site-wide themes</h2><div class="cshr"><span class="clay-pill lib-count">' + themes.length + '</span></div></header><div class="m2c-themes-grid">' + themes.map(function (item) { return renderClayCard(item, "shop"); }).join("") + "</div></section>";
    }
    if (packs.length) {
      html += '<section class="m2c-cat"><header class="csh"><h2 class="cst">Theme packs</h2><div class="cshr"><span class="clay-pill lib-count">' + packs.length + '</span></div></header><div class="m2c-packs">' + packs.map(function (item) { return renderClayCard(item, "shop"); }).join("") + "</div></section>";
    }
    Object.keys(cats).forEach(function (cat) {
      var label = CAT_LABELS[cat] || cat.replace(/_/g, " ");
      var mod = "";
      if (cat === "avatar_frame") mod = " m2c-grid--frames";
      else if (["username_fx", "username_effect", "reader_divider", "typing_fx", "action_fx"].indexOf(cat) !== -1) mod = " m2c-grid--wide";
      else if (["profile_banner", "banner", "window_scene", "bg_texture", "shelf_material", "reader_paper"].indexOf(cat) !== -1) mod = " m2c-grid--landscape";
      html += '<section class="m2c-cat"><header class="csh"><h2 class="cst">' + escapeHtml(label) + '</h2><div class="cshr"><span class="clay-pill lib-count">' + cats[cat].length + '</span></div></header><div class="m2c-grid' + mod + '">' + cats[cat].map(function (item) { return renderClayCard(item, "shop"); }).join("") + "</div></section>";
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
    (scope || root).querySelectorAll("[data-hw-preview]").forEach(function (btn) {
      if (btn.dataset.hwBoundPreview) return;
      btn.dataset.hwBoundPreview = "1";
      btn.addEventListener("click", function () {
        openPreview(btn);
      });
    });
  }

  var modal = root.querySelector("[data-hw-preview-modal]");
  function closePreview() {
    if (!modal) return;
    modal.hidden = true;
    document.body.style.overflow = "";
    var stageEl = modal.querySelector("[data-hw-preview-stage]");
    if (stageEl) stageEl.innerHTML = "";
  }

  function ensureStyleInDoc(doc, id, href) {
    if (!doc || !doc.head || !href || doc.getElementById(id)) return;
    var link = doc.createElement("link");
    link.id = id;
    link.rel = "stylesheet";
    link.href = href;
    doc.head.appendChild(link);
  }

  function buildPreviewUrl(baseUrl, opts) {
    try {
      var u = new URL(baseUrl || "/", window.location.origin);
      u.searchParams.set("hw_cosmetic_preview", "1");
      if (opts.kind === "room_theme" || opts.cat === "room_theme") {
        u.searchParams.set("hw_pv_theme", opts.pack || "ember");
      }
      if (opts.cat === "typing_fx" || opts.cat === "action_fx") {
        u.searchParams.set("hw_pv_cursor", "everywhere");
      }
      return u.toString();
    } catch (e) {
      return baseUrl || "/";
    }
  }

  function injectFrameIntoDoc(doc, imgUrl, assetKey, scale) {
    var targets = doc.querySelectorAll(".steam-av, .pf-av, .hw-flair-avatar, .hw-profile__avatar-wrap");
    var sc = Number(scale || 1.72).toFixed(2);
    targets.forEach(function (wrap) {
      wrap.classList.add("has-cosmetic-frame");
      wrap.querySelectorAll(".hw-cosmetic-frame").forEach(function (old) { old.remove(); });
      var span = doc.createElement("span");
      if (imgUrl) {
        span.className = "hw-cosmetic-frame hw-cosmetic-frame--" + assetKey;
        span.style.setProperty("--hw-frame-scale", sc);
        span.setAttribute("aria-hidden", "true");
        var im = doc.createElement("img");
        im.className = "hw-cosmetic-frame__img";
        im.src = imgUrl;
        im.alt = "";
        span.appendChild(im);
      } else {
        span.className = "hw-cosmetic-frame hw-cosmetic-frame--" + assetKey + " hw-cosmetic-frame--css";
        span.setAttribute("aria-hidden", "true");
      }
      wrap.appendChild(span);
    });
  }

  function injectBadgeIntoDoc(doc, imgUrl, assetKey, name) {
    var nameNodes = doc.querySelectorAll(".pf-name, .hw-profile__name, .pf-hero h1, .hw-profile-head h1");
    nameNodes.forEach(function (node) {
      node.querySelectorAll(".hw-cosmetic-badge").forEach(function (old) { old.remove(); });
      var span = doc.createElement("span");
      span.className = "hw-cosmetic-badge hw-cosmetic-badge--" + assetKey + (imgUrl ? "" : " hw-cosmetic-badge--svg");
      span.title = name || "Badge";
      span.setAttribute("aria-hidden", "true");
      if (imgUrl) {
        var im = doc.createElement("img");
        im.className = "hw-cosmetic-badge__img";
        im.src = imgUrl;
        im.alt = "";
        im.width = 22;
        im.height = 22;
        span.appendChild(im);
      } else {
        span.innerHTML = badgeSvg(assetKey, 20);
      }
      node.appendChild(span);
    });
  }

  function injectUsernameEffectIntoDoc(doc, assetKey) {
    if (!assetKey) return;
    var nameNodes = doc.querySelectorAll(".pf-name, .hw-profile__name, .pf-hero h1, .hw-profile-head h1");
    nameNodes.forEach(function (node) {
      node.querySelectorAll("[class*='hw-uname--']").forEach(function (el) {
        el.className = el.className.replace(/\bhw-uname--\S+/g, "").trim();
      });
      var existing = node.querySelector("span:not(.hw-cosmetic-badge)");
      if (existing) {
        existing.classList.add("hw-uname--" + assetKey);
      } else {
        node.classList.add("hw-uname--" + assetKey);
      }
    });
  }

  function injectBannerIntoDoc(doc, imgUrl) {
    if (!imgUrl) return;
    var banners = doc.querySelectorAll(".pf-banner, .hw-profile-banner, .hw-profile-hero__banner, [data-hw-profile-banner]");
    banners.forEach(function (el) {
      el.removeAttribute("data-empty");
      el.style.backgroundImage = 'url("' + imgUrl.replace(/"/g, "") + '")';
      el.style.backgroundSize = "cover";
      el.style.backgroundPosition = "center";
      var img = el.querySelector("img");
      if (img) {
        img.src = imgUrl;
      }
    });
  }

  function injectReaderFlairIntoDoc(doc, cat, imgUrl, assetKey) {
    if (cat === "reader_divider") {
      var body = doc.querySelector(".hw-chapter-content, .hw-reader-body, .entry-content");
      if (body) {
        var paras = body.querySelectorAll("p");
        var target = paras.length > 2 ? paras[1] : paras[0];
        if (target && !body.querySelector("[data-hw-pv-divider]")) {
          var div = doc.createElement("div");
          div.setAttribute("data-hw-pv-divider", "1");
          div.style.cssText = "display:flex;justify-content:center;align-items:center;margin:28px auto;gap:12px;";
          div.innerHTML = imgUrl
            ? '<img src="' + escapeHtml(imgUrl) + '" alt="" style="max-width:220px;max-height:36px;object-fit:contain;" />'
            : '<span style="color:var(--clink);font-size:20px;">✦</span>';
          target.insertAdjacentElement("afterend", div);
        }
      }
    } else if (cat === "reader_paper" && assetKey) {
      doc.body.classList.add("hw-reader-paper--" + assetKey);
    }
  }

  function applyPreviewToIframe(iframe, opts) {
    try {
      var doc = iframe.contentDocument;
      var win = iframe.contentWindow;
      if (!doc || !doc.documentElement) return;
      var html = doc.documentElement;

      if (cfg.flairCssUrl) ensureStyleInDoc(doc, "hw-pv-flair-css", cfg.flairCssUrl);
      if (cfg.packsCssUrl) ensureStyleInDoc(doc, "hw-pv-packs-css", cfg.packsCssUrl);

      if (opts.kind === "room_theme" || opts.cat === "room_theme") {
        var tkey = opts.pack || "ember";
        html.setAttribute("data-hw-theme", tkey);
        ["palette", "pattern", "shelf", "window", "prop"].forEach(function (pk) {
          html.setAttribute("data-hw-theme-" + pk, tkey);
        });
        if (tkey === "obsidian") {
          html.setAttribute("data-theme", "dark");
          html.setAttribute("data-hw-palette", "dark");
          html.setAttribute("data-hw-scheme", "dark");
        }
        if (win && typeof win.__hwSyncThemeColor === "function") {
          win.__hwSyncThemeColor();
        }
      } else if (opts.kind === "pack" && opts.pack) {
        doc.body.classList.add("hw-cosmetic-pack", "hw-cosmetic-pack--" + opts.pack);
        doc.querySelectorAll(".hw-profile-shell, .pf-shell, .hw-profile-p2d").forEach(function (sh) {
          sh.classList.add("hw-cosmetic-pack", "hw-cosmetic-pack--" + opts.pack);
        });
        var pm = (cfg.packsMeta && cfg.packsMeta[opts.pack]) || {};
        if (pm.frame_url) injectFrameIntoDoc(doc, pm.frame_url, opts.pack, 1.72);
        if (pm.badge_url) injectBadgeIntoDoc(doc, pm.badge_url, opts.pack, opts.name);
        if (pm.username_effect) injectUsernameEffectIntoDoc(doc, pm.username_effect);
        if (pm.banner_url) injectBannerIntoDoc(doc, pm.banner_url);
        if (pm.divider_url) injectReaderFlairIntoDoc(doc, "reader_divider", pm.divider_url, opts.pack);
      } else if (opts.cat === "avatar_frame" || opts.cat === "border") {
        injectFrameIntoDoc(doc, opts.img, opts.asset || "frame", opts.scale);
      } else if (opts.cat === "badge") {
        injectBadgeIntoDoc(doc, opts.img, opts.asset || "badge", opts.name);
      } else if (opts.cat === "username_fx" || opts.cat === "username_effect") {
        injectUsernameEffectIntoDoc(doc, opts.asset);
      } else if (opts.cat === "profile_banner" || opts.cat === "banner") {
        injectBannerIntoDoc(doc, opts.img);
      } else if (opts.cat === "reader_divider" || opts.cat === "reader_paper") {
        injectReaderFlairIntoDoc(doc, opts.cat, opts.img, opts.asset);
      } else if (opts.cat === "typing_fx" || opts.cat === "action_fx") {
        html.setAttribute("data-hw-cursor-fx", "everywhere");
        if (win) win.dispatchEvent(new Event("hw:cursor-fx-change"));
      }

      var bootStyle = doc.createElement("style");
      bootStyle.textContent = "#wpadminbar { display: none !important; } html { margin-top: 0 !important; }";
      doc.head.appendChild(bootStyle);

      // Keep scrolling, hover, and cursor sparks live while blocking navigation away from preview
      doc.addEventListener("click", function (ev) {
        var el = ev.target && ev.target.closest ? ev.target.closest("a[href], button[type='submit'], input[type='submit']") : null;
        if (el) ev.preventDefault();
      }, true);
      doc.addEventListener("submit", function (ev) { ev.preventDefault(); }, true);
      doc.addEventListener("keydown", function (ev) {
        if (ev.key === "Escape") closePreview();
      });
    } catch (e) {
      /* ignore cross-origin */
    }
  }

  function renderFallbackReaderPreview(opts) {
    return (
      '<div class="m2c-fs-reader-canvas">' +
      '<article class="m2c-fs-reader-sheet' + (opts.cat === "reader_paper" && opts.asset ? " hw-reader-paper--" + escapeHtml(opts.asset) : "") + '">' +
      "<h1>Chapter Preview</h1>" +
      "<p>The lantern glass held a quiet ring of ember light as she turned the last page of the ledger. Dust drifted slowly above the walnut desk, catching the amber glow from the hearth.</p>" +
      '<div class="m2c-fs-reader-div">' +
      (opts.img
        ? '<img src="' + escapeHtml(opts.img) + '" alt="" />'
        : '<span class="m2c-stage__divider-rule"></span><span class="m2c-stage__divider-default">✦</span><span class="m2c-stage__divider-rule"></span>') +
      "</div>" +
      "<p>Outside, rain tapped along the sill in measured cadence, keeping time with the scratch of ink across fresh paper.</p>" +
      "</article></div>"
    );
  }

  function openPreview(btn) {
    if (!modal) return;
    var titleEl = modal.querySelector("[data-hw-preview-title]");
    var metaEl = modal.querySelector("[data-hw-preview-meta]");
    var pagesEl = modal.querySelector("[data-hw-preview-pages]");
    var stageEl = modal.querySelector("[data-hw-preview-stage]");
    var footEl = modal.querySelector("[data-hw-preview-foot]");
    var name = btn.getAttribute("data-preview-name") || "Preview";
    var kind = btn.getAttribute("data-preview-kind") || "item";
    var cat = btn.getAttribute("data-preview-category") || "";
    var asset = btn.getAttribute("data-preview-asset") || "";
    var pack = btn.getAttribute("data-preview-pack") || "";
    var rarity = btn.getAttribute("data-preview-rarity") || "common";
    var price = btn.getAttribute("data-preview-price") || "";
    var img = btn.getAttribute("data-preview-img") || "";
    var scale = btn.getAttribute("data-preview-scale") || "1.72";
    var urls = cfg.previewUrls || { home: "/", library: "/library/", profile: "/profile/", reader: "" };

    var defaultTab = "profile";
    if (kind === "room_theme" || ["room_theme", "window_scene", "shelf_material", "bg_texture", "ledge_prop", "typing_fx", "action_fx"].indexOf(cat) !== -1) {
      defaultTab = "home";
    } else if (cat === "reader_divider" || cat === "reader_paper") {
      defaultTab = "reader";
    }

    var opts = { kind: kind, cat: cat, pack: pack, asset: asset, name: name, img: img, scale: scale };

    if (titleEl) titleEl.textContent = name;
    if (metaEl) {
      metaEl.innerHTML =
        '<span class="md-chip r-' + escapeHtml(rarity) + '">' + escapeHtml(rarity) + "</span>" +
        "<span>" + escapeHtml(CAT_LABELS[cat] || cat.replace(/_/g, " ") || "Cosmetic") + "</span>" +
        (price ? "<span>· " + escapeHtml(price) + "</span>" : "");
    }

    var tabs = [
      { key: "home", label: "Home" },
      { key: "profile", label: "Profile" },
      { key: "library", label: "Library" },
    ];
    if (urls.reader || defaultTab === "reader") {
      tabs.push({ key: "reader", label: "Reader" });
    }

    if (pagesEl) {
      pagesEl.innerHTML =
        '<div class="m2c-pv-tabs" role="tablist" aria-label="Preview page">' +
        tabs.map(function (t) {
          return '<button type="button" class="m2c-pv-tab' + (defaultTab === t.key ? " is-active" : "") + '" data-pv-page="' + t.key + '">' + t.label + "</button>";
        }).join("") +
        "</div>";
    }

    var loadPage = function (pageKey) {
      if (!stageEl) return;
      if (pageKey === "reader" && !urls.reader) {
        stageEl.innerHTML = renderFallbackReaderPreview(opts);
        return;
      }
      stageEl.innerHTML =
        '<div class="m2c-pv-loading" data-pv-loading>Loading live page preview…</div>' +
        '<iframe class="m2c-fs-iframe" data-pv-iframe title="Live cosmetic preview"></iframe>';
      var iframe = stageEl.querySelector("[data-pv-iframe]");
      var loader = stageEl.querySelector("[data-pv-loading]");
      if (!iframe) return;
      iframe.onload = function () {
        applyPreviewToIframe(iframe, opts);
        if (loader) loader.hidden = true;
      };
      iframe.src = buildPreviewUrl(urls[pageKey] || urls.home || "/", opts);
    };

    if (pagesEl) {
      pagesEl.querySelectorAll("[data-pv-page]").forEach(function (tabBtn) {
        tabBtn.addEventListener("click", function () {
          var key = tabBtn.getAttribute("data-pv-page") || "home";
          pagesEl.querySelectorAll("[data-pv-page]").forEach(function (b) {
            b.classList.toggle("is-active", b === tabBtn);
          });
          loadPage(key);
        });
      });
    }

    if (footEl) {
      footEl.innerHTML = "";
      var card = btn.closest("article");
      var primaryBtn = card ? card.querySelector("[data-hw-buy], [data-hw-equip], [data-hw-equip-pack], [data-hw-unequip], [data-hw-room-theme-equip]") : null;
      if (primaryBtn && !primaryBtn.disabled) {
        var clone = primaryBtn.cloneNode(true);
        clone.classList.remove("m2-block", "pri");
        clone.addEventListener("click", function () {
          closePreview();
          primaryBtn.click();
        });
        footEl.appendChild(clone);
      }
    }

    modal.hidden = false;
    document.body.style.overflow = "hidden";
    loadPage(defaultTab);
  }

  if (modal) {
    modal.querySelectorAll("[data-hw-preview-close]").forEach(function (el) {
      el.addEventListener("click", closePreview);
    });
    document.addEventListener("keydown", function (ev) {
      if (ev.key === "Escape" && !modal.hidden) closePreview();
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
