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
    avatar_frame: "Avatar frames",
    pack: "Themes",
    banner: "Banners",
    badge: "Badges",
    username_effect: "Username effects",
  };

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
    var pvImg = item.theme_url || item.frame_url || item.badge_url || "";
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
    var preview = pack
      ? renderPackPreview(item)
      : item.frame_url
        ? '<div class="m2c-pk-preview m2c-item-frame-preview" aria-hidden="true"><span class="m2c-pk-av">' +
          (cfg.user && cfg.user.avatar ? '<img class="m2c-pk-av__img" src="' + escapeHtml(cfg.user.avatar) + '" alt="" width="56" height="56" loading="lazy" decoding="async" />' : "") +
          '<img class="m2c-pk-av__frame" src="' + escapeHtml(item.frame_url) + '" alt="" width="112" height="112" loading="lazy" decoding="async" /></span></div>'
        : '<div class="hw-cosmetic-preview--' + escapeHtml(item.asset_key || "") + '" aria-hidden="true"></div>';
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
      ' data-preview-img="' + escapeHtml(pvImg) + '">' +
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
  }
  function applyPreviewToIframe(iframe, opts) {
    try {
      var doc = iframe.contentDocument;
      if (!doc || !doc.documentElement) return;
      var html = doc.documentElement;
      if (opts.kind === "room_theme" || opts.cat === "room_theme") {
        var tkey = opts.pack || "ember";
        html.setAttribute("data-hw-theme", tkey);
        html.setAttribute("data-hw-theme-window", "1");
        html.setAttribute("data-hw-theme-prop", "1");
        html.setAttribute("data-hw-theme-shelf", "1");
        html.setAttribute("data-hw-theme-bg", "1");
        if (tkey === "obsidian") {
          html.setAttribute("data-theme", "dark");
          html.setAttribute("data-hw-palette", "dark");
          html.setAttribute("data-hw-scheme", "dark");
        }
      } else if (opts.pack) {
        doc.body.classList.add("hw-cosmetic-pack--" + opts.pack);
      }
      // Lock navigation inside the limited preview while keeping scroll active
      var lockStyle = doc.createElement("style");
      lockStyle.textContent =
        "a, button, input, select, textarea { pointer-events: none !important; } " +
        "#wpadminbar { display: none !important; } html { margin-top: 0 !important; }";
      doc.head.appendChild(lockStyle);
    } catch (e) {
      /* ignore cross-origin */
    }
  }

  function openPreview(btn) {
    if (!modal) return;
    var titleEl = modal.querySelector("[data-hw-preview-title]");
    var metaEl = modal.querySelector("[data-hw-preview-meta]");
    var stageEl = modal.querySelector("[data-hw-preview-stage]");
    var footEl = modal.querySelector("[data-hw-preview-foot]");
    var name = btn.getAttribute("data-preview-name") || "Preview";
    var kind = btn.getAttribute("data-preview-kind") || "item";
    var cat = btn.getAttribute("data-preview-category") || "";
    var asset = btn.getAttribute("data-preview-asset") || "";
    var pack = btn.getAttribute("data-preview-pack") || "";
    var rarity = btn.getAttribute("data-preview-rarity") || "common";
    var price = btn.getAttribute("data-preview-price") || "";
    var urls = cfg.previewUrls || { home: "/", library: "/library/", profile: "/profile/" };
    var defaultTab = (kind === "room_theme" || cat === "room_theme") ? "home" : "profile";

    if (titleEl) titleEl.textContent = name;
    if (metaEl) {
      metaEl.innerHTML =
        '<span class="md-chip r-' + escapeHtml(rarity) + '">' + escapeHtml(rarity) + "</span>" +
        '<span>' + escapeHtml(CAT_LABELS[cat] || cat.replace(/_/g, " ") || "Cosmetic") + "</span>" +
        (price ? "<span>· " + escapeHtml(price) + "</span>" : "");
    }

    if (stageEl) {
      stageEl.innerHTML =
        '<div class="m2c-pv-bar">' +
        '<div class="m2c-pv-tabs" role="tablist" aria-label="Preview page">' +
        '<button type="button" class="m2c-pv-tab' + (defaultTab === "home" ? " is-active" : "") + '" data-pv-page="home">Homepage</button>' +
        '<button type="button" class="m2c-pv-tab' + (defaultTab === "library" ? " is-active" : "") + '" data-pv-page="library">Library</button>' +
        '<button type="button" class="m2c-pv-tab' + (defaultTab === "profile" ? " is-active" : "") + '" data-pv-page="profile">Profile</button>' +
        "</div>" +
        '<span class="m2c-note">Scroll to inspect the live page with this item active</span>' +
        "</div>" +
        '<div class="m2c-pv-frame-wrap">' +
        '<div class="m2c-pv-loading" data-pv-loading>Loading live page preview…</div>' +
        '<iframe class="m2c-pv-iframe" data-pv-iframe title="Live cosmetic preview"></iframe>' +
        "</div>";

      var iframe = stageEl.querySelector("[data-pv-iframe]");
      var loader = stageEl.querySelector("[data-pv-loading]");
      var loadPage = function (pageKey) {
        if (!iframe) return;
        if (loader) loader.hidden = false;
        iframe.onload = function () {
          applyPreviewToIframe(iframe, { kind: kind, cat: cat, pack: pack, asset: asset });
          if (loader) loader.hidden = true;
        };
        iframe.src = urls[pageKey] || urls.home || "/";
      };

      stageEl.querySelectorAll("[data-pv-page]").forEach(function (tabBtn) {
        tabBtn.addEventListener("click", function () {
          var key = tabBtn.getAttribute("data-pv-page") || "home";
          stageEl.querySelectorAll("[data-pv-page]").forEach(function (b) {
            b.classList.toggle("is-active", b === tabBtn);
          });
          loadPage(key);
        });
      });

      loadPage(defaultTab);
    }

    if (footEl) {
      footEl.innerHTML = "";
      var note = document.createElement("span");
      note.className = "m2c-note";
      note.textContent = "Limited live preview — no currency spent.";
      footEl.appendChild(note);
      var card = btn.closest("article");
      var primaryBtn = card ? card.querySelector("[data-hw-buy], [data-hw-equip], [data-hw-equip-pack], [data-hw-unequip], [data-hw-room-theme-equip]") : null;
      if (primaryBtn) {
        var clone = primaryBtn.cloneNode(true);
        clone.classList.remove("m2-block");
        clone.addEventListener("click", function () {
          closePreview();
          primaryBtn.click();
        });
        footEl.appendChild(clone);
      }
    }

    modal.hidden = false;
    document.body.style.overflow = "hidden";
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
