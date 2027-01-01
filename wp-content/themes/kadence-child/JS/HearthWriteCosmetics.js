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
        initShopGalleries(shop);
        initLazyAnimatedPosters(shop);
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
    var id = String((item && (item.pack_id || item.asset_key)) || "");
    var isRoom = !!(item && item.kind === "room_theme");
    var themeUrl = (item && item.theme_url) || "";
    var frameUrl = (item && item.frame_url) || "";
    var av = (item && item.avatar_url) || (cfg.user && cfg.user.avatar) || "";

    if (isRoom && themeUrl) {
      return '<div class="m2c-shop-backdrop" aria-hidden="true"><img src="' + escapeHtml(themeUrl) + '" alt="" loading="lazy" decoding="async" /></div>';
    }
    if (frameUrl || themeUrl) {
      return (
        '<div class="m2c-pk-scene hw-cosmetic-pack--' + escapeHtml(id) + '" aria-hidden="true">' +
        (themeUrl ? '<img class="m2c-pk-scene__bg" src="' + escapeHtml(themeUrl) + '" alt="" loading="lazy" decoding="async" /><span class="m2c-pk-scene__veil"></span>' : "") +
        (frameUrl
          ? '<span class="m2c-pk-av">' +
            (av ? '<img class="m2c-pk-av__img" src="' + escapeHtml(av) + '" alt="" width="74" height="74" loading="lazy" decoding="async" />' : "") +
            '<img class="m2c-pk-av__frame" src="' + escapeHtml(frameUrl) + '" alt="" width="128" height="128" loading="lazy" decoding="async" />' +
            "</span>"
          : "") +
        "</div>"
      );
    }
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
    theme_pack: "Grand Bundles & Packs",
    avatar_frame: "Avatar frames",
    profile_backdrop: "Backdrops & Hover Cards",
    container_style: "Container styles",
    nameplate_kit: "Nameplate kits",
    shelf_style: "Shelf & Spine styles",
    spotlight_fx: "Spotlight glow",
    interaction_fx: "Cursor & Interaction FX",
    reader_kit: "Reader editions",
    sticker_pack: "Sticker & Pin packs",
    badge: "Badges",
    shelf_material: "Shelf materials",
    bg_texture: "Wall textures",
    window_scene: "Window scenes",
    ledge_prop: "Ledge props",
    reader_divider: "Chapter dividers",
    reader_paper: "Reader paper",
    typing_fx: "Typing effects",
    profile_banner: "Profile banners",
    banner: "Profile banners",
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
  window.hwCosmeticsBadgeSvg = badgeSvg;

  function resolveStyleKey(item) {
    var explicit = String((item && item.meta && item.meta.style) || "").toLowerCase().replace(/[^a-z0-9_-]/g, "");
    if (explicit) return explicit;
    var exact = {
      "first-hearth": "phoenix",
      "pack-first-hearth": "phoenix",
      "sakura-shrine": "sakura",
      "moonlit-sakura-shrine": "sakura",
      "astral-orrery": "orrery",
      "neon-signal-1989": "signal",
      "tiffany-conservatory": "tiffany",
      "kintsugi-ink-ember": "kintsugi",
      "cozy-meadow": "cozy",
      "pastel-cliffs": "pastel",
      "pastel-cloudberry": "pastel",
      "pixel-dusk": "pixel",
      "pixel-dusk-crown": "pixel",
      "celestial-astrolabe": "celestial",
      "botanical-herbarium": "botanical",
      "botanical-study": "botanical",
      "neon-outrun": "neon",
      "neon-outrun-ring": "neon",
      "gothic-ash": "gothic",
      "key-to-the-archive": "archive",
      "cathedral-rose-mosaic": "cathedral",
      "solstice-repousse": "solstice",
      "sovereign-imperial-laurel": "laurel",
      "obsidian": "obsidian",
      "alabaster": "alabaster",
      "midnight-slate": "midnight",
      "crimson": "crimson",
      "crimson-archive": "crimson"
    };
    var cands = [item && item.pack_id, item && item.asset_key, item && item.slug];
    for (var i = 0; i < cands.length; i++) {
      var k = String(cands[i] || "").toLowerCase();
      if (k && exact[k]) return exact[k];
    }
    var hay = cands.join(" ").toLowerCase();
    var subs = [
      ["first-hearth", "phoenix"], ["phoenix", "phoenix"], ["sakura", "sakura"],
      ["orrery", "orrery"], ["signal", "signal"], ["tiffany", "tiffany"],
      ["kintsugi", "kintsugi"], ["cozy", "cozy"], ["pastel", "pastel"],
      ["cloudberry", "pastel"], ["pixel", "pixel"], ["celestial", "celestial"],
      ["astrolabe", "celestial"], ["botanical", "botanical"], ["outrun", "neon"],
      ["neon", "neon"], ["gothic", "gothic"], ["archive", "archive"],
      ["cathedral", "cathedral"], ["solstice", "solstice"], ["laurel", "laurel"],
      ["obsidian", "obsidian"], ["alabaster", "alabaster"], ["midnight", "midnight"],
      ["crimson", "crimson"]
    ];
    for (var j = 0; j < subs.length; j++) {
      if (hay.indexOf(subs[j][0]) !== -1) return subs[j][1];
    }
    return "cozy";
  }

  function renderRarityTag(rarity) {
    var key = String(rarity || "common").toLowerCase().replace(/[^a-z]/g, "") || "common";
    var nums = { common: "I", uncommon: "II", rare: "III", epic: "IV", legendary: "V" };
    var lbls = { common: "Common", uncommon: "Uncommon", rare: "Rare", epic: "Epic", legendary: "Legendary" };
    return (
      '<span class="m2c-rarity m2c-rarity--' + escapeHtml(key) + '">' +
      '<i class="m2c-rarity__num" aria-hidden="true">' + (nums[key] || "I") + "</i>" +
      '<span class="m2c-rarity__lbl">' + escapeHtml(lbls[key] || key) + "</span>" +
      "</span>"
    );
  }

  function renderItemPreview(item) {
    var cat = String((item && item.category) || "");
    var asset = String((item && item.asset_key) || "");
    var styleKey = resolveStyleKey(item);
    var img = (item && (item.image_url || (item.meta && item.meta.image_url))) || "";
    var frameUrl = (item && item.frame_url) || "";
    var badgeUrl = (item && item.badge_url) || "";
    var av = (cfg.user && cfg.user.avatar) || "";
    var uname = (cfg.user && cfg.user.name) || "Reader";

    if (frameUrl || cat === "avatar_frame" || cat === "border") {
      return (
        '<div class="m2c-pk-preview m2c-item-frame-preview m2c-s--' + escapeHtml(styleKey) + '" aria-hidden="true"><span class="m2c-pk-av">' +
        (av ? '<img class="m2c-pk-av__img" src="' + escapeHtml(av) + '" alt="" width="76" height="76" loading="lazy" decoding="async" />' : "") +
        (frameUrl
          ? '<img class="m2c-pk-av__frame" src="' + escapeHtml(frameUrl) + '" alt="" width="132" height="132" loading="lazy" decoding="async" />'
          : '<span class="hw-cosmetic-frame hw-cosmetic-frame--' + escapeHtml(asset) + ' hw-cosmetic-frame--css"></span>') +
        "</span></div>"
      );
    }
    if (cat === "profile_backdrop" || cat === "profile_banner" || cat === "banner") {
      if (img) {
        return '<div class="m2c-shop-backdrop" aria-hidden="true"><img src="' + escapeHtml(img) + '" alt="" loading="lazy" decoding="async" /></div>';
      }
      return '<div class="m2c-pv-banner-fallback" aria-hidden="true"><span class="m2c-pv-banner-fallback__arch"></span><span class="m2c-pv-banner-fallback__label">' + escapeHtml(item.name || "") + "</span></div>";
    }
    if (cat === "container_style") {
      return '<div class="m2c-v3-stage m2c-v3-container m2c-s--' + escapeHtml(styleKey) + '" aria-hidden="true"><div class="m2c-v3-box"><span class="m2c-v3-box__bar"></span><div class="m2c-v3-box__grid"><i></i><i></i></div></div></div>';
    }
    if (cat === "nameplate_kit" || cat === "username_fx" || cat === "username_effect") {
      var ep = (item && item.meta && item.meta.epithet) || "";
      return (
        '<div class="m2c-v3-stage m2c-v3-nameplate m2c-s--' + escapeHtml(styleKey) + '" aria-hidden="true">' +
        '<span class="m2c-v3-nameplate__name">' + escapeHtml(uname) + "</span>" +
        (ep ? '<span class="m2c-v3-nameplate__ep">' + escapeHtml(ep) + "</span>" : "") +
        "</div>"
      );
    }
    if (cat === "shelf_style" || cat === "shelf_material") {
      return '<div class="m2c-v3-stage m2c-v3-shelf m2c-s--' + escapeHtml(styleKey) + '" aria-hidden="true"><div class="m2c-v3-shelf__spines"><i></i><i></i><i></i><i></i><i></i></div><div class="m2c-v3-shelf__plank"></div></div>';
    }
    if (cat === "spotlight_fx") {
      return '<div class="m2c-v3-stage m2c-v3-spotlight m2c-s--' + escapeHtml(styleKey) + '" aria-hidden="true"><span class="m2c-v3-spotlight__book"><i></i></span><span class="m2c-v3-spotlight__bars"><b></b><b></b></span></div>';
    }
    if (cat === "interaction_fx" || cat === "typing_fx" || cat === "action_fx") {
      return (
        '<div class="m2c-v3-stage m2c-v3-fx m2c-s--' + escapeHtml(styleKey) + '" aria-hidden="true">' +
        (img ? '<img class="m2c-v3-fx__cursor" src="' + escapeHtml(img) + '" alt="" width="40" height="40" loading="lazy" decoding="async" />' : "") +
        '<span class="m2c-v3-fx__trail"><i></i><i></i><i></i></span><span class="m2c-v3-fx__key">Aa✦</span></div>'
      );
    }
    if (cat === "reader_kit" || cat === "reader_divider" || cat === "reader_paper") {
      return (
        '<div class="m2c-v3-stage m2c-v3-reader m2c-s--' + escapeHtml(styleKey) + '" aria-hidden="true">' +
        '<span class="m2c-v3-reader__ribbon"></span>' +
        '<div class="m2c-v3-reader__line"><span class="m2c-v3-reader__cap">T</span><span class="m2c-v3-reader__txt">he lantern glowed across the chapter…</span></div>' +
        (img ? '<img class="m2c-v3-reader__div" src="' + escapeHtml(img) + '" alt="" loading="lazy" decoding="async" />' : '<span class="m2c-pv-divider__glyph">✦</span>') +
        "</div>"
      );
    }
    if (cat === "badge") {
      var bUrl = badgeUrl || img;
      return (
        '<div class="m2c-pv-badge m2c-pv-badge--' + escapeHtml(asset) + ' m2c-s--' + escapeHtml(styleKey) + '" aria-hidden="true"><span class="m2c-pv-badge__medallion">' +
        (bUrl ? '<img src="' + escapeHtml(bUrl) + '" alt="" width="48" height="48" loading="lazy" decoding="async" />' : badgeSvg(asset, 46)) +
        "</span></div>"
      );
    }
    if (img) {
      return '<div class="m2c-shop-backdrop" aria-hidden="true"><img src="' + escapeHtml(img) + '" alt="" loading="lazy" decoding="async" /></div>';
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
    if (!isRoomTheme) {
      if (cat === "avatar_frame" || cat === "border") return "square";
      if (cat === "badge") return "badge";
      if (cat === "profile_backdrop" || cat === "profile_banner" || cat === "banner") return "backdrop";
      if (["nameplate_kit", "reader_kit", "username_fx", "username_effect", "reader_divider"].indexOf(cat) !== -1) return "strip";
      if (["interaction_fx", "typing_fx", "action_fx"].indexOf(cat) !== -1) return "fx";
    }
    return "landscape";
  }

  function renderClayCard(item, mode) {
    var i18n = cfg.i18n || {};
    var isRoom = !!(item && item.kind === "room_theme");
    var pack = isRoom || isPack(item);
    var rarity = escapeHtml(item.rarity || "common");
    var owned = !!item.owned || mode === "inventory";
    var price = priceLabel(item, i18n);
    var shape = cardShape(item, isRoom);
    var pvImg = item.theme_url || item.frame_url || item.badge_url || item.image_url || (item.meta && item.meta.image_url) || "";
    var pvScale = Number((item && item.meta && item.meta.frame_scale) || 1.72).toFixed(2);
    var canGift = mode === "shop" && !isRoom && item.price > 0 && item.source_type !== "grant" && item.source_type !== "free" && item.source_type !== "earned";
    var buyMetaAttrs =
      ' data-buy-name="' + escapeHtml(item.name || "") + '"' +
      ' data-buy-price="' + escapeHtml(price) + '"' +
      ' data-buy-giftable="' + (canGift ? "1" : "0") + '"';
    var action = "";
    if (mode === "shop") {
      if (isRoom) {
        action = '<button type="button" class="cbtn sm' + (item.equipped ? "" : " pri") + '" data-hw-room-theme-equip="' + escapeHtml(item.pack_id || "") + '"' + (item.equipped ? " disabled" : "") + ">" + (item.equipped ? "Equipped" : "Equip") + "</button>";
      } else if (owned) action = '<button type="button" class="cbtn sm" disabled>Owned</button>';
      else if (item.purchasable && pack && item.pack_id) {
        action = '<button type="button" class="cbtn pri sm" data-hw-buy-pack="' + escapeHtml(item.pack_id) + '"' + buyMetaAttrs + ">" + escapeHtml(i18n.buy || "Buy") + "</button>";
      } else if (item.purchasable) {
        var buyLabel = item.source_type === "free" && !item.price ? "Claim" : (i18n.buy || "Buy");
        action = '<button type="button" class="cbtn pri sm" data-hw-buy="' + item.id + '"' + buyMetaAttrs + ">" + escapeHtml(buyLabel) + "</button>";
      }
      else action = '<span class="m2c-note">' + (item.source_type === "earned" || item.source_type === "author_tied" ? "Unlock" : "Soon") + "</span>";
    } else if (item.equipped) {
      action = '<button type="button" class="cbtn sm" data-hw-unequip="' + escapeHtml(pack ? "pack" : item.category) + '">' + escapeHtml(i18n.unequip || "Unequip") + "</button>";
    } else if (pack) {
      action = '<button type="button" class="cbtn pri sm" data-hw-equip-pack="' + escapeHtml(item.pack_id) + '">' + escapeHtml(i18n.equip || "Equip") + "</button>";
    } else {
      action = '<button type="button" class="cbtn pri sm" data-hw-equip="' + item.id + '">' + escapeHtml(i18n.equip || "Equip") + "</button>";
    }
    var preview = pack ? renderPackPreview(item) : renderItemPreview(item);
    var previewBtn =
      '<button type="button" class="cbtn sm m2c-pv-btn" data-hw-preview' +
      ' data-preview-id="' + escapeHtml(item.id || 0) + '"' +
      ' data-preview-kind="' + (isRoom ? "room_theme" : pack ? "pack" : "item") + '"' +
      ' data-preview-category="' + escapeHtml(item.category || (isRoom ? "room_theme" : "theme_pack")) + '"' +
      ' data-preview-asset="' + escapeHtml(item.asset_key || "") + '"' +
      ' data-preview-style="' + escapeHtml((item.meta && item.meta.style) || "") + '"' +
      ' data-preview-epithet="' + escapeHtml((item.meta && item.meta.epithet) || "") + '"' +
      ' data-preview-pack="' + escapeHtml(item.pack_id || "") + '"' +
      ' data-preview-name="' + escapeHtml(item.name || "") + '"' +
      ' data-preview-rarity="' + rarity + '"' +
      ' data-preview-price="' + escapeHtml(price) + '"' +
      ' data-preview-img="' + escapeHtml(pvImg) + '"' +
      ' data-preview-scale="' + escapeHtml(pvScale) + '">' +
      escapeHtml(i18n.preview || "Preview") +
      "</button>";
    var styleKey = resolveStyleKey(item);
    var isAnimated = !!(item && (item.animated || (item.meta && item.meta.animated)));
    var cardClass = (isRoom ? "m2c-theme-card" : pack ? "m2c-pk" : "md-well m2c-it") + " m2c-card-themed m2c-s--" + escapeHtml(styleKey) + " m2c-tier--" + rarity + (isAnimated ? " is-animated-media" : "");
    var isProrated = !!(item && item.is_prorated && item.catalog_price > item.price && item.price > 0);
    var priceHtml = price
      ? '<span class="m2c-p">' + (isProrated ? '<s class="m2c-p__orig">' + escapeHtml(formatNum(item.catalog_price)) + "</s> " : "") + escapeHtml(price) + (isProrated ? '<em class="m2c-p__pro">Prorated</em>' : "") + "</span>"
      : (isRoom ? '<span class="m2c-p">Free</span>' : (item.source_type === "grant" ? '<span class="m2c-note">Founding Author</span>' : ""));
    return (
      '<article class="' + cardClass + (item.equipped ? " eq on" : "") + '" data-item-id="' + item.id + '"' +
      (pack ? ' data-pack-id="' + escapeHtml(item.pack_id) + '"' : "") +
      ' data-category="' + escapeHtml(item.category || "") + '"' +
      ' data-style="' + escapeHtml(styleKey) + '"' +
      ' data-rarity="' + rarity + '"' +
      ' data-shape="' + shape + '"' +
      (isAnimated ? ' data-animated="1"' : "") + ">" +
      '<div class="m2c-pv m2c-pv--' + shape + '">' + preview + "</div>" +
      '<div class="m2c-card-body">' +
      '<div class="m2c-meta-row">' + renderRarityTag(rarity) + "</div>" +
      '<div class="m2c-ih"><h3 title="' + escapeHtml(item.name) + '">' + escapeHtml(item.name) + "</h3></div>" +
      '<div class="m2c-foot"><div class="m2c-pr">' + priceHtml +
      '</div><div class="m2c-actions">' + previewBtn + action + "</div></div></div></article>"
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
    var galNav = '<div class="m2c-gal-nav" aria-label="Scroll row"><button type="button" class="m2c-gal-btn" data-hw-gal-prev aria-label="Previous items">&#8249;</button><button type="button" class="m2c-gal-btn" data-hw-gal-next aria-label="Next items">&#8250;</button></div>';
    if (packs.length) {
      html += '<section class="m2c-cat m2c-cat--packs"><header class="csh"><h2 class="cst">Grand Bundles</h2><div class="cshr"><span class="clay-pill lib-count">' + packs.length + '</span>' + galNav + '</div></header><div class="m2c-packs" data-hw-gal-track>' + packs.map(function (item) { return renderClayCard(item, "shop"); }).join("") + "</div></section>";
    }
    Object.keys(cats).forEach(function (cat) {
      var label = CAT_LABELS[cat] || cat.replace(/_/g, " ");
      var mod = " m2c-grid--modular";
      if (cat === "avatar_frame" || cat === "border") mod = " m2c-grid--frames";
      else if (cat === "badge") mod = " m2c-grid--badges";
      else if (["profile_backdrop", "profile_banner", "banner", "window_scene", "bg_texture"].indexOf(cat) !== -1) mod = " m2c-grid--backdrop";
      else if (["nameplate_kit", "reader_kit", "username_fx", "username_effect", "reader_divider", "reader_paper"].indexOf(cat) !== -1) mod = " m2c-grid--strip";
      else if (["interaction_fx", "typing_fx", "action_fx"].indexOf(cat) !== -1) mod = " m2c-grid--fx";
      html += '<section class="m2c-cat"><header class="csh"><h2 class="cst">' + escapeHtml(label) + '</h2><div class="cshr"><span class="clay-pill lib-count">' + cats[cat].length + '</span>' + galNav + '</div></header><div class="m2c-grid' + mod + '" data-hw-gal-track>' + cats[cat].map(function (item) { return renderClayCard(item, "shop"); }).join("") + "</div></section>";
    });
    if (themes.length) {
      html += '<section class="m2c-cat m2c-cat--themes"><header class="csh"><h2 class="cst">Site-wide themes</h2><div class="cshr"><span class="clay-pill lib-count">' + themes.length + '</span>' + galNav + '</div></header><div class="m2c-themes-grid" data-hw-gal-track>' + themes.map(function (item) { return renderClayCard(item, "shop"); }).join("") + "</div></section>";
    }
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

  function requireLoginIfGuest() {
    if (root.getAttribute("data-hw-guest") === "1") {
      window.location.href = root.getAttribute("data-hw-login-url") || "/login/";
      return true;
    }
    return false;
  }

  function maybeOpenShortfallTopup(res, opener, retryFn) {
    var shortfall = res && res.data && Number(res.data.shortfall || 0);
    if (shortfall > 0 && window.HWCheckout && typeof window.HWCheckout.openForShortfall === "function") {
      window.HWCheckout.openForShortfall(shortfall, opener, {
        onSuccess: function () {
          if (typeof retryFn === "function") retryFn();
        },
      });
      return true;
    }
    return false;
  }

  function bindCardActions(scope) {
    (scope || root).querySelectorAll("[data-hw-buy]").forEach(function (btn) {
      if (btn.dataset.hwBoundBuy) return;
      btn.dataset.hwBoundBuy = "1";
      btn.addEventListener("click", function () {
        if (requireLoginIfGuest()) return;
        var id = btn.getAttribute("data-hw-buy");
        var doBuy = function () {
          btn.disabled = true;
          post("hw_cosmetics_purchase", { item_id: id }).then(function (res) {
            btn.disabled = false;
            if (!res || !res.success) {
              if (res && res.data && res.data.balances) setBalances(res.data.balances);
              if (maybeOpenShortfallTopup(res, btn, doBuy)) return;
              showMsg((res && res.data && res.data.message) || cfg.i18n.error, false);
              return;
            }
            showMsg(cfg.i18n.bought || "Added to inventory.", true);
            setBalances(res.data.balances);
            filterShop();
            refreshInventory();
          });
        };
        openBuyConfirmModal({
          itemId: id,
          packId: "",
          name: btn.getAttribute("data-buy-name") || (btn.closest("article") && btn.closest("article").querySelector("h3") ? btn.closest("article").querySelector("h3").textContent : "Cosmetic"),
          price: btn.getAttribute("data-buy-price") || "",
          giftable: btn.getAttribute("data-buy-giftable") === "1",
          onConfirm: doBuy,
        });
      });
    });
    (scope || root).querySelectorAll("[data-hw-equip]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        if (requireLoginIfGuest()) return;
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
        if (requireLoginIfGuest()) return;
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
        var html = document.documentElement;
        var prevTheme = html.getAttribute("data-hw-theme") || "ember";
        var parts = ["palette", "pattern", "shelf", "window", "prop"];
        var prevParts = {};
        parts.forEach(function (pk) {
          prevParts[pk] = html.getAttribute("data-hw-theme-" + pk) || prevTheme;
        });

        function applySiteTheme(tkey, partMap) {
          html.setAttribute("data-hw-theme", tkey);
          parts.forEach(function (pk) {
            html.setAttribute("data-hw-theme-" + pk, (partMap && partMap[pk]) || tkey);
          });
          if (tkey === "obsidian" || tkey === "alabaster") {
            var forced = tkey === "obsidian" ? "dark" : "light";
            html.setAttribute("data-theme", forced);
            html.setAttribute("data-hw-palette", forced);
            html.setAttribute("data-hw-scheme", forced);
            try { localStorage.setItem("hw:sitePalette", forced); } catch (e) {}
          }
          if (typeof window.__hwSyncThemeColor === "function") {
            window.requestAnimationFrame(function () {
              window.__hwSyncThemeColor();
            });
          }
        }

        // Apply immediately on click so the page morphs live without waiting for reload
        applySiteTheme(key, null);

        var payload = { theme: key };
        if (key === "obsidian") {
          payload.scheme = "dark";
        } else if (key === "alabaster") {
          payload.scheme = "light";
        }
        post("hw_ui_theme_save", payload).then(function (res) {
          if (!res || !res.success) {
            applySiteTheme(prevTheme, prevParts);
            showMsg((res && res.data && res.data.message) || cfg.i18n.error, false);
            return;
          }
          if (res.data && res.data.resolved) {
            applySiteTheme(key, res.data.resolved);
          }
          root.querySelectorAll("[data-hw-room-theme-equip]").forEach(function (b) {
            var on = b.getAttribute("data-hw-room-theme-equip") === key;
            b.disabled = on;
            b.classList.toggle("pri", !on);
            b.textContent = on ? (cfg.i18n.equipped || "Equipped") : "Equip theme";
            var card = b.closest("[data-hw-room-card], .m2c-pk, .m2c-theme-card");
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
    (scope || root).querySelectorAll("[data-hw-buy-pack]").forEach(function (btn) {
      if (btn.dataset.hwBoundBuyPack) return;
      btn.dataset.hwBoundBuyPack = "1";
      btn.addEventListener("click", function () {
        if (requireLoginIfGuest()) return;
        var packId = btn.getAttribute("data-hw-buy-pack") || "";
        if (!packId) return;
        var doBuyPack = function () {
          btn.disabled = true;
          showMsg("");
          post("hw_cosmetics_purchase_pack", { pack_id: packId }).then(function (json) {
            if (json && json.data && json.data.balances) setBalances(json.data.balances);
            if (!json || !json.success) {
              btn.disabled = false;
              if (maybeOpenShortfallTopup(json, btn, doBuyPack)) return;
              showMsg((json && json.data && json.data.message) || (cfg.i18n && cfg.i18n.error) || "Purchase failed.", false);
              return;
            }
            btn.classList.remove("pri");
            btn.textContent = (cfg.i18n && cfg.i18n.owned) || "Owned";
            showMsg((cfg.i18n && cfg.i18n.bought) || "Added to your inventory.", true);
            filterShop();
            refreshInventory();
          }).catch(function () {
            btn.disabled = false;
            showMsg((cfg.i18n && cfg.i18n.error) || "Something went wrong.", false);
          });
        };
        openBuyConfirmModal({
          itemId: "0",
          packId: packId,
          name: btn.getAttribute("data-buy-name") || (btn.closest("article") && btn.closest("article").querySelector("h3") ? btn.closest("article").querySelector("h3").textContent : "Grand Bundle"),
          price: btn.getAttribute("data-buy-price") || "",
          giftable: btn.getAttribute("data-buy-giftable") === "1",
          onConfirm: doBuyPack,
        });
      });
    });
    (scope || root).querySelectorAll("[data-hw-gift-open]").forEach(function (btn) {
      if (btn.dataset.hwBoundGift) return;
      btn.dataset.hwBoundGift = "1";
      btn.addEventListener("click", function () {
        if (requireLoginIfGuest()) return;
        openGiftModal(btn);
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
  var fxDemoCleanup = null;
  function stopFxDemo() {
    if (fxDemoCleanup) {
      fxDemoCleanup();
      fxDemoCleanup = null;
    }
  }
  function closePreview() {
    if (!modal) return;
    stopFxDemo();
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
      u.searchParams.set("hw_pv_ts", String(Date.now()));
      if (opts.kind === "room_theme" || opts.cat === "room_theme") {
        u.searchParams.set("hw_pv_theme", opts.pack || "ember");
      }
      if (opts.cat === "interaction_fx" || opts.cat === "typing_fx" || opts.cat === "action_fx") {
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

  var V3_STYLE_TOKENS = {
    sakura:    { tone: "dark",  bg: "#0b0a1a", panel: "rgba(18,14,34,0.92)",  tile: "rgba(26,19,46,0.94)",  well: "#130f26", control: "#291d42", border: "rgba(255,158,194,0.48)", ink: "#fff4f8", muted: "#d4b8c8", acc: "#ff9ec2", acc2: "#fa9e38", r: "10px", shadow: "0 14px 36px rgba(6,4,18,0.62)", pixel: true },
    orrery:    { tone: "dark",  bg: "#050918", panel: "rgba(10,18,40,0.92)",  tile: "rgba(15,25,54,0.94)",  well: "#091128", control: "#182852", border: "rgba(245,200,82,0.52)",  ink: "#f4f7ff", muted: "#b4c4e2", acc: "#f5c852", acc2: "#4aa8ff", r: "14px", shadow: "0 16px 40px rgba(2,6,20,0.68)" },
    signal:    { tone: "dark",  bg: "#070814", panel: "rgba(13,11,30,0.93)",  tile: "rgba(20,16,44,0.95)",  well: "#0d0a22", control: "#24194a", border: "#2bf0ff",                ink: "#f2fbff", muted: "#b6c4e6", acc: "#2bf0ff", acc2: "#ff2e97", r: "6px",  shadow: "0 0 24px rgba(43,240,255,0.28)" },
    tiffany:   { tone: "dark",  bg: "#07120e", panel: "rgba(11,27,21,0.92)",  tile: "rgba(16,38,29,0.94)",  well: "#0b1c15", control: "#1a3c2e", border: "rgba(240,190,88,0.52)",  ink: "#f3faf5", muted: "#b6d2c3", acc: "#f0be58", acc2: "#3ed69c", r: "14px", shadow: "0 16px 38px rgba(3,12,8,0.62)" },
    kintsugi:  { tone: "dark",  bg: "#0e0b0a", panel: "rgba(22,18,16,0.93)",  tile: "rgba(31,25,22,0.95)",  well: "#161210", control: "#322722", border: "rgba(242,194,86,0.52)",  ink: "#faf3ea", muted: "#cfc0b2", acc: "#f2c256", acc2: "#e86b2a", r: "8px",  shadow: "0 16px 40px rgba(0,0,0,0.68)" },
    phoenix:   { tone: "dark",  bg: "#0c0504", panel: "rgba(24,10,7,0.90)",   tile: "rgba(34,14,10,0.94)",  well: "#150806", control: "#35160e", border: "rgba(248,206,104,0.62)", ink: "#fff4e2", muted: "#d6b79c", acc: "#f8ce68", acc2: "#f25c24", r: "10px", shadow: "0 20px 52px rgba(8,2,1,0.82)" },
    cozy:      { tone: "dark",  bg: "#18100c", panel: "rgba(34,23,17,0.92)",  tile: "rgba(46,31,22,0.94)",  well: "#1e140f", control: "#3a271c", border: "rgba(240,194,123,0.46)", ink: "#faf0e4", muted: "#d2beaa", acc: "#f0c27b", acc2: "#d9824c", r: "16px", shadow: "0 14px 34px rgba(0,0,0,0.42)" },
    pastel:    { tone: "light", bg: "#f4e9ff", panel: "rgba(255,252,255,0.88)", tile: "rgba(255,248,254,0.95)", well: "#f5e8fa", control: "#ffffff", border: "rgba(216,130,188,0.55)", ink: "#342044", muted: "#6c537e", acc: "#e85d8a", acc2: "#5aaee8", r: "22px", shadow: "0 12px 30px rgba(120,70,150,0.16)" },
    pixel:     { tone: "dark",  bg: "#100820", panel: "rgba(22,14,44,0.95)",  tile: "rgba(30,19,58,0.96)",  well: "#150c2b", control: "#291a52", border: "#5be7ff",                ink: "#f7f3ff", muted: "#c4b8e6", acc: "#5be7ff", acc2: "#ffd166", r: "2px",  shadow: "4px 4px 0 #ffd166", pixel: true },
    celestial: { tone: "dark",  bg: "#080c18", panel: "rgba(13,20,38,0.92)",  tile: "rgba(19,28,52,0.94)",  well: "#0d1428", control: "#1c2a4d", border: "rgba(235,208,137,0.52)", ink: "#eef4ff", muted: "#b6c7e3", acc: "#ebd089", acc2: "#8cb8f5", r: "16px", shadow: "0 14px 36px rgba(4,8,24,0.58)" },
    botanical: { tone: "dark",  bg: "#0a140e", panel: "rgba(16,32,23,0.92)",  tile: "rgba(22,42,30,0.94)",  well: "#102117", control: "#213f2d", border: "rgba(207,166,102,0.50)", ink: "#edf6ee", muted: "#b6cfb9", acc: "#cfa666", acc2: "#7ed195", r: "14px", shadow: "0 14px 34px rgba(4,14,8,0.48)" },
    neon:      { tone: "dark",  bg: "#080312", panel: "rgba(15,8,32,0.93)",   tile: "rgba(22,11,46,0.95)",  well: "#110726", control: "#26124d", border: "#00f0ff",                ink: "#f0f9ff", muted: "#b5c6e8", acc: "#00f0ff", acc2: "#ff4ecd", r: "6px",  shadow: "0 0 22px rgba(0,240,255,0.28)" },
    gothic:    { tone: "dark",  bg: "#09070c", panel: "rgba(18,13,22,0.94)",  tile: "rgba(25,19,31,0.96)",  well: "#120d16", control: "#2b1f33", border: "rgba(232,188,114,0.48)", ink: "#f3ece8", muted: "#c9bab6", acc: "#e8bc72", acc2: "#c23b50", r: "4px",  shadow: "0 16px 38px rgba(0,0,0,0.62)" },
  };

  function resolveV3StyleKey(opts) {
    if (opts.style && V3_STYLE_TOKENS[opts.style]) return opts.style;
    var s = String((opts.pack || "") + " " + (opts.asset || "") + " " + (opts.name || "")).toLowerCase();
    if (/sakura|shrine/.test(s)) return "sakura";
    if (/orrery|astral/.test(s)) return "orrery";
    if (/signal|1989/.test(s)) return "signal";
    if (/tiffany|conservatory|stained-glass/.test(s)) return "tiffany";
    if (/kintsugi|kiln|lacquer/.test(s)) return "kintsugi";
    if (/first-hearth|phoenix|sovereign/.test(s)) return "phoenix";
    if (/pastel|cloudberry|macaron/.test(s)) return "pastel";
    if (/pixel|dusk|cartridge|16-bit|8-bit|arcade/.test(s)) return "pixel";
    if (/celestial|astrolabe|nebula|starlight|lunar|frost/.test(s)) return "celestial";
    if (/botanical|herbarium|forest|ivy|moss|fern/.test(s)) return "botanical";
    if (/neon|outrun|warped|cyber|synth|laser/.test(s)) return "neon";
    if (/gothic|cathedral|ash|obsidian|dagger/.test(s)) return "gothic";
    return "cozy";
  }

  function injectV3PreviewCss(doc, id, cssText) {
    var el = doc.getElementById(id);
    if (!el) {
      el = doc.createElement("style");
      el.id = id;
      doc.head.appendChild(el);
    }
    el.textContent = cssText;
  }

  function stripEquippedPackFromDoc(doc, keepContainer) {
    var stripCls = function (el) {
      if (!el || !el.classList) return;
      Array.from(el.classList).forEach(function (cls) {
        if (cls === "hw-cosmetic-pack" || cls.indexOf("hw-cosmetic-pack--") === 0) {
          el.classList.remove(cls);
        }
      });
    };
    stripCls(doc.body);
    doc.querySelectorAll(".hw-profile-shell, .pf-shell, .hw-profile-p2d, .hw-profile-hybrid").forEach(function (sh) {
      stripCls(sh);
      sh.removeAttribute("data-cos-backdrop-key");
      if (!keepContainer) {
        sh.removeAttribute("data-cos-container");
        sh.removeAttribute("data-cos-nameplate");
        sh.removeAttribute("data-cos-shelf");
        sh.removeAttribute("data-cos-spotlight");
      }
    });
  }

  function injectBannerIntoDoc(doc, imgUrl, styleKey, opts) {
    if (!imgUrl) return;
    opts = opts || {};
    var t = styleKey ? V3_STYLE_TOKENS[styleKey] : null;
    var isBundle = !!opts.isBundle;
    var isFirstHearth = opts.pack === "first-hearth" || opts.asset === "first-hearth" || styleKey === "phoenix";
    var siteRoom = "var(--room)";
    try {
      var cs = doc.defaultView && doc.defaultView.getComputedStyle(doc.documentElement);
      var rv = cs ? cs.getPropertyValue("--room").trim() : "";
      if (rv) siteRoom = rv;
    } catch (e) {}
    // Standalone backdrop previews dissolve directly into the active site theme (--room),
    // never into a dark intermediate stop that creates black-then-white seams in Light mode.
    // Full bundle previews own the entire profile ground (t.bg) top-to-bottom.
    var targetBg = isBundle && t ? t.bg : siteRoom;
    var imgRendering = t && t.pixel ? "image-rendering: pixelated !important; " : "";
    doc.querySelectorAll(".hw-profile-hybrid").forEach(function (sh) {
      sh.setAttribute("data-cos-backdrop", "1");
      if (isFirstHearth) sh.setAttribute("data-cos-backdrop-key", "first-hearth");
      else sh.removeAttribute("data-cos-backdrop-key");
    });
    var mediaCss = isFirstHearth
      ? ".hw-profile-hybrid .steam-backdrop, .steam-backdrop { position: relative !important; background: transparent !important; overflow: hidden !important; padding-top: clamp(92px, 7.6vw, 138px) !important; }" +
        ".hw-profile-hybrid .steam-bg-media, .steam-backdrop .hw-pv-bg-img { position: absolute !important; top: 0 !important; left: 0 !important; display: block !important; width: 100% !important; height: auto !important; min-height: 0 !important; max-height: none !important; object-fit: contain !important; object-position: center top !important; opacity: 1 !important; z-index: 0 !important; pointer-events: none !important; transform: translateZ(0) !important; backface-visibility: hidden !important; " +
        "mask-image: linear-gradient(to bottom, #000 0%, #000 66%, rgba(0,0,0,0.62) 80%, rgba(0,0,0,0.2) 91%, transparent 98%) !important; " +
        "-webkit-mask-image: linear-gradient(to bottom, #000 0%, #000 66%, rgba(0,0,0,0.62) 80%, rgba(0,0,0,0.2) 91%, transparent 98%) !important; }" +
        ".hw-profile-hybrid .steam-backdrop::after, .steam-backdrop::after { display: none !important; content: none !important; }"
      : ".hw-profile-hybrid .steam-backdrop, .steam-backdrop { position: relative !important; background: transparent !important; overflow: hidden !important; padding-top: 0 !important; }" +
        ".hw-profile-hybrid .steam-bg-media, .steam-backdrop .hw-pv-bg-img { position: absolute !important; top: 0 !important; left: 0 !important; width: 100% !important; height: min(88vh, 780px) !important; object-fit: cover !important; object-position: center top !important; opacity: 0.96 !important; z-index: 0 !important; pointer-events: none !important; " + imgRendering +
        "mask-image: linear-gradient(to bottom, #000 0%, #000 42%, rgba(0,0,0,0.78) 60%, rgba(0,0,0,0.42) 76%, rgba(0,0,0,0.12) 90%, transparent 98%) !important; " +
        "-webkit-mask-image: linear-gradient(to bottom, #000 0%, #000 42%, rgba(0,0,0,0.78) 60%, rgba(0,0,0,0.42) 76%, rgba(0,0,0,0.12) 90%, transparent 98%) !important; }" +
        ".hw-profile-hybrid .steam-backdrop::after, .steam-backdrop::after { display: none !important; content: none !important; }";
    var pageGroundCss = "html, body, body.hw-profile-page { background: " + siteRoom + " !important; } .hw-profile-hybrid { background: transparent !important; }";
    injectV3PreviewCss(
      doc,
      "hw-pv-backdrop-style",
      pageGroundCss +
      mediaCss +
      ".hw-profile-hybrid .steam-stage, .hw-profile-hybrid .steam-panel { position: relative !important; z-index: 1 !important; }"
    );
    var reducedMotion = doc.documentElement.getAttribute("data-hw-motion") === "reduced" ||
      (window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);
    var videoUrl = isFirstHearth && !reducedMotion && /\.webp(\?.*)?$/i.test(imgUrl)
      ? imgUrl.replace(/\.webp(\?.*)?$/i, ".mp4$1")
      : "";
    var backdrops = doc.querySelectorAll(".steam-backdrop, .pf-banner, .hw-profile-banner, .hw-profile-hero__banner, [data-hw-profile-banner]");
    backdrops.forEach(function (el) {
      el.removeAttribute("data-empty");
      if (el.classList.contains("steam-backdrop")) {
        var existing = el.querySelector(".steam-bg-media");
        if (videoUrl) {
          var bgVid = existing && existing.tagName === "VIDEO" ? existing : doc.createElement("video");
          bgVid.className = "steam-bg-media steam-bg-media--video hw-pv-bg-img";
          bgVid.muted = true;
          bgVid.loop = true;
          bgVid.autoplay = true;
          bgVid.playsInline = true;
          bgVid.setAttribute("muted", "");
          bgVid.setAttribute("loop", "");
          bgVid.setAttribute("autoplay", "");
          bgVid.setAttribute("playsinline", "");
          bgVid.setAttribute("aria-hidden", "true");
          bgVid.poster = imgUrl;
          bgVid.src = videoUrl;
          bgVid.hidden = false;
          if (existing && existing !== bgVid) existing.replaceWith(bgVid);
          else if (!existing) el.insertBefore(bgVid, el.firstChild);
          if (typeof bgVid.play === "function") bgVid.play().catch(function () {});
        } else {
          var bgImg = existing && existing.tagName === "IMG" ? existing : doc.createElement("img");
          bgImg.className = "steam-bg-media hw-pv-bg-img";
          bgImg.alt = "";
          bgImg.hidden = false;
          bgImg.src = imgUrl;
          if (existing && existing !== bgImg) existing.replaceWith(bgImg);
          else if (!existing) el.insertBefore(bgImg, el.firstChild);
        }
      } else {
        el.style.backgroundImage = 'url("' + imgUrl.replace(/"/g, "") + '")';
        el.style.backgroundSize = "cover";
        el.style.backgroundPosition = "center";
        var img = el.querySelector("img");
        if (img) img.src = imgUrl;
      }
    });
  }

  function injectContainerStyleIntoDoc(doc, styleKey) {
    var t = V3_STYLE_TOKENS[styleKey] || V3_STYLE_TOKENS.cozy;
    doc.querySelectorAll(".hw-profile-hybrid").forEach(function (el) {
      el.setAttribute("data-cos-container", styleKey);
      el.setAttribute("data-cos-nameplate", styleKey);
      el.setAttribute("data-cos-shelf", styleKey);
      el.setAttribute("data-cos-spotlight", styleKey);
    });
    injectV3PreviewCss(
      doc,
      "hw-pv-container-style",
      ".hw-profile-hybrid, .hw-profile-hybrid .steam-backdrop { " +
        "--pc-ground: " + t.bg + "; --surface: " + t.tile + "; --well: " + t.well + "; --control: " + t.control + "; " +
        "--text: " + t.ink + "; --muted: " + t.muted + "; --cline: " + t.border + "; --clink: " + t.acc + "; --cbtn: " + t.acc + "; " +
        "--radius: " + t.r + "; --r-shelf: " + t.r + "; color: " + t.ink + "; " +
      "}" +
      ".hw-profile-hybrid .steam-panel { background: " + t.panel + " !important; border: 1.5px solid " + t.border + " !important; border-radius: " + t.r + " !important; box-shadow: " + t.shadow + " !important; color: " + t.ink + " !important; backdrop-filter: blur(12px); }" +
      ".hw-profile-hybrid :is(.bento-tile, .bento-tile.is-sunken, .bento-tile--between, .side-box, .steam-crest, .hw-prog-aside-card:not(.hw-prog-quests)) { " +
        "background: " + t.tile + " !important; border: 1.5px solid " + t.border + " !important; border-radius: " + t.r + " !important; box-shadow: " + t.shadow + " !important; color: " + t.ink + " !important; " +
      "}" +
      ".hw-profile-hybrid .side-box--quests .hw-prog-aside-card { background: transparent !important; border: 0 !important; border-radius: 0 !important; box-shadow: none !important; padding: 0 !important; }" +
      ".hw-profile-hybrid :is(.bento-well, .shelf-well, .seal-tile, .steam-seg, .bar-track) { " +
        "background: " + t.well + " !important; border: 1px solid " + t.border + " !important; border-radius: " + t.r + " !important; color: " + t.ink + " !important; " +
      "}" +
      ".hw-profile-hybrid :is(.steam-crest__btn, .steam-icon-btn, .hw-profile__btn, .cbtn:not(.pri), .clay-pill, .steam-seg button, .steam-seg a) { " +
        "background: " + t.control + " !important; border: 1px solid " + t.border + " !important; color: " + t.ink + " !important; " +
      "}" +
      ".hw-profile-hybrid .steam-seg :is(.is-active, .on, [aria-selected='true'], [aria-pressed='true']), .hw-profile-hybrid .cbtn.pri { " +
        "background: " + t.acc + " !important; color: " + (t.tone === "light" ? "#ffffff" : "#120c0a") + " !important; border-color: " + t.acc + " !important; " +
      "}" +
      ".hw-profile-hybrid :is(h1, h2, h3, h4, b, strong, .bento-feat__title, .steam-crest__name, .steam-head__stats b, .bento-gen-head b, .side-box a, .side-box b) { color: " + t.ink + " !important; }" +
      ".hw-profile-hybrid :is(.steam-head__meta, .steam-head__bio, .steam-head__stat, .steam-crest__sub, .bento-sub, .bento-feat__blurb, .bento-gen-head span, .side-box span, .side-box small, .pf-empty) { color: " + t.muted + " !important; }"
    );
  }

  function injectNameplateIntoDoc(doc, styleKey, epithet) {
    var t = V3_STYLE_TOKENS[styleKey] || V3_STYLE_TOKENS.cozy;
    var docScheme = doc.documentElement.getAttribute("data-theme") || doc.documentElement.getAttribute("data-hw-palette") || "dark";
    var isLightHostWithoutContainer = docScheme === "light" && !doc.getElementById("hw-pv-container-style") && t.tone === "dark";
    var gradMid = isLightHostWithoutContainer ? t.bg : t.ink;
    var textShadow = isLightHostWithoutContainer ? "filter: drop-shadow(0 1px 1px rgba(0,0,0,0.22));" : "filter: drop-shadow(0 0 12px " + t.acc + "44);";
    injectV3PreviewCss(
      doc,
      "hw-pv-nameplate-style",
      ".steam-name, .pf-name, .hw-profile__name, .steam-head__title-row h1 { " +
        "background: linear-gradient(95deg, " + t.acc + ", " + gradMid + " 52%, " + t.acc2 + ") !important; " +
        "-webkit-background-clip: text !important; background-clip: text !important; color: transparent !important; " + textShadow +
      "}" +
      ".hw-pv-epithet-pill { display: inline-flex; align-items: center; margin-left: 10px; padding: 5px 11px; border-radius: 999px; border: 1.5px solid " + t.border + "; background: " + t.panel + "; color: " + t.acc + " !important; font: 700 11px/1 var(--ui, sans-serif); letter-spacing: 0.06em; text-transform: uppercase; vertical-align: middle; box-shadow: 0 4px 12px rgba(0,0,0,0.22); }"
    );
    doc.querySelectorAll(".hw-pv-epithet-pill").forEach(function (old) { old.remove(); });
    if (epithet) {
      var target = doc.querySelector(".steam-name, .pf-name, .steam-head__title-row h1");
      if (target) {
        var pill = doc.createElement("span");
        pill.className = "hw-pv-epithet-pill";
        pill.textContent = epithet;
        target.insertAdjacentElement("afterend", pill);
      }
    }
  }

  function injectShelfStyleIntoDoc(doc, styleKey) {
    var t = V3_STYLE_TOKENS[styleKey] || V3_STYLE_TOKENS.cozy;
    injectV3PreviewCss(
      doc,
      "hw-pv-shelf-style",
      ".hw-profile-hybrid .shelf-well { background: " + t.well + " !important; border: 1.5px solid " + t.border + " !important; border-radius: " + t.r + " !important; }" +
      ".hw-profile-hybrid .shelf-plank, .hw-profile-hybrid .shelf-plank .top, .hw-profile-hybrid .shelf-plank .lip { background: linear-gradient(180deg, " + t.acc + ", " + t.panel + ") !important; border-color: " + t.border + " !important; box-shadow: 0 10px 24px rgba(0,0,0,0.38) !important; }" +
      ".hw-profile-hybrid .shelf-spine { border: 1.5px solid " + t.border + " !important; box-shadow: inset 0 2px 0 rgba(255,255,255,0.22), 0 6px 14px rgba(0,0,0,0.35) !important; }" +
      ".hw-profile-hybrid .shelf-covers a, .hw-profile-hybrid .bento-reads-grid > * { border: 1.5px solid " + t.border + " !important; border-radius: " + t.r + " !important; box-shadow: 0 8px 20px rgba(0,0,0,0.36), 0 0 16px " + t.acc + "44 !important; }"
    );
  }

  function injectSpotlightIntoDoc(doc, styleKey) {
    var t = V3_STYLE_TOKENS[styleKey] || V3_STYLE_TOKENS.cozy;
    injectV3PreviewCss(
      doc,
      "hw-pv-spotlight-style",
      ".hw-profile-hybrid .bento-tile:has(.glow-cover-wrap) { border-color: " + t.acc + " !important; box-shadow: 0 0 34px " + t.acc + "55, inset 0 0 22px " + t.acc2 + "28 !important; }" +
      ".hw-profile-hybrid .glow-cover-wrap { position: relative !important; overflow: visible !important; z-index: 1; }" +
      ".hw-profile-hybrid .glow-cover-wrap::before { content: ''; position: absolute; inset: -20px; border-radius: 18px; background: radial-gradient(circle, " + t.acc + "dd 0%, " + t.acc2 + "88 46%, transparent 74%); filter: blur(18px); z-index: -1; pointer-events: none; }" +
      ".hw-profile-hybrid .glow-cover { display: block; border-radius: 10px; border: 2px solid " + t.acc + " !important; box-shadow: 0 0 32px " + t.acc + "cc, 0 0 60px " + t.acc2 + "88 !important; }" +
      ".hw-profile-hybrid .bar-track { background: color-mix(in srgb, " + t.acc + " 14%, " + t.well + ") !important; border: 1px solid " + t.border + " !important; }" +
      ".hw-profile-hybrid .bar-fill { background: linear-gradient(90deg, " + t.acc + ", " + t.acc2 + ") !important; box-shadow: 0 0 14px " + t.acc + "99 !important; }"
    );
  }

  function injectReaderFlairIntoDoc(doc, cat, imgUrl, assetKey, styleKey) {
    if (doc.querySelector(".hw-profile-hybrid, .steam-backdrop")) return;
    if (cat === "reader_kit" || cat === "reader_divider" || cat === "reader_paper") {
      var t = V3_STYLE_TOKENS[styleKey || "cozy"] || V3_STYLE_TOKENS.cozy;
      if (cat === "reader_kit") {
        injectV3PreviewCss(
          doc,
          "hw-pv-reader-kit",
          ".hw-chapter-content, .hw-reader-body, .hw-rd-article, .entry-content { background: " + t.panel + " !important; color: " + t.ink + " !important; border: 1.5px solid " + t.border + " !important; border-radius: " + t.r + " !important; padding: 32px 36px !important; box-shadow: " + t.shadow + " !important; }" +
          ".hw-chapter-content :is(h1,h2,h3,p), .hw-reader-body :is(h1,h2,h3,p), .entry-content :is(h1,h2,h3,p) { color: " + t.ink + " !important; }" +
          ".hw-chapter-content > p:first-of-type::first-letter, .hw-reader-body > p:first-of-type::first-letter, .hw-rd-article > p:first-of-type::first-letter { float: left; font-size: 3.1em; line-height: 0.85; padding-right: 8px; color: " + t.acc + " !important; font-weight: 700; }"
        );
      } else if (cat === "reader_paper" && assetKey) {
        doc.body.classList.add("hw-reader-paper--" + assetKey);
      }
      if (cat === "reader_kit" || cat === "reader_divider") {
        var body = doc.querySelector(".hw-chapter-content, .hw-reader-body, .hw-rd-article, .entry-content");
        if (body) {
          var paras = body.querySelectorAll("p");
          var target = paras.length > 2 ? paras[1] : paras[0];
          if (target && !body.querySelector("[data-hw-pv-divider]")) {
            var div = doc.createElement("div");
            div.setAttribute("data-hw-pv-divider", "1");
            div.style.cssText = "display:flex;justify-content:center;align-items:center;margin:28px auto;width:100%;overflow:visible;";
            div.innerHTML = imgUrl
              ? '<img src="' + escapeHtml(imgUrl) + '" alt="" style="width:94%;max-width:640px;height:auto;max-height:68px;object-fit:contain;display:block;" />'
              : '<span style="color:var(--clink);font-size:20px;">✦</span>';
            target.insertAdjacentElement("afterend", div);
          }
        }
      }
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
        if (tkey === "obsidian" || tkey === "alabaster") {
          var forcedPv = tkey === "obsidian" ? "dark" : "light";
          html.setAttribute("data-theme", forcedPv);
          html.setAttribute("data-hw-palette", forcedPv);
          html.setAttribute("data-hw-scheme", forcedPv);
        }
        if (win && typeof win.__hwSyncThemeColor === "function") {
          win.__hwSyncThemeColor();
        }
      } else if (opts.kind === "pack" && opts.pack) {
        stripEquippedPackFromDoc(doc, false);
        doc.body.classList.add("hw-cosmetic-pack", "hw-cosmetic-pack--" + opts.pack);
        doc.querySelectorAll(".hw-profile-shell, .pf-shell, .hw-profile-p2d, .hw-profile-hybrid").forEach(function (sh) {
          sh.classList.add("hw-cosmetic-pack", "hw-cosmetic-pack--" + opts.pack);
        });
        var pm = (cfg.packsMeta && cfg.packsMeta[opts.pack]) || {};
        var pStyle = pm.style || resolveV3StyleKey(opts);
        injectContainerStyleIntoDoc(doc, pStyle);
        if (pm.banner_url) injectBannerIntoDoc(doc, pm.banner_url, pStyle, { isBundle: true, pack: opts.pack, asset: opts.asset });
        if (pm.frame_url) injectFrameIntoDoc(doc, pm.frame_url, opts.pack, opts.pack === "first-hearth" ? 1.92 : 1.72);
        injectNameplateIntoDoc(doc, pStyle, "");
        injectShelfStyleIntoDoc(doc, pStyle);
        injectSpotlightIntoDoc(doc, pStyle);
        if (pm.divider_url) injectReaderFlairIntoDoc(doc, "reader_kit", pm.divider_url, opts.pack, pStyle);
      } else if (opts.cat === "avatar_frame" || opts.cat === "border") {
        injectFrameIntoDoc(doc, opts.img, opts.asset || "frame", opts.scale);
      } else if (opts.cat === "badge") {
        injectBadgeIntoDoc(doc, opts.img, opts.asset || "badge", opts.name);
      } else if (opts.cat === "nameplate_kit" || opts.cat === "username_fx" || opts.cat === "username_effect") {
        injectNameplateIntoDoc(doc, resolveV3StyleKey(opts), opts.epithet || "");
        injectUsernameEffectIntoDoc(doc, opts.asset);
      } else if (opts.cat === "profile_backdrop" || opts.cat === "profile_banner" || opts.cat === "banner") {
        stripEquippedPackFromDoc(doc, false);
        injectBannerIntoDoc(doc, opts.img, resolveV3StyleKey(opts), { isBundle: false, pack: opts.pack, asset: opts.asset });
      } else if (opts.cat === "container_style") {
        stripEquippedPackFromDoc(doc, false);
        injectContainerStyleIntoDoc(doc, resolveV3StyleKey(opts));
      } else if (opts.cat === "shelf_style" || opts.cat === "shelf_material") {
        injectShelfStyleIntoDoc(doc, resolveV3StyleKey(opts));
      } else if (opts.cat === "spotlight_fx") {
        injectSpotlightIntoDoc(doc, resolveV3StyleKey(opts));
      } else if (opts.cat === "reader_kit" || opts.cat === "reader_divider" || opts.cat === "reader_paper") {
        injectReaderFlairIntoDoc(doc, opts.cat, opts.img, opts.asset, resolveV3StyleKey(opts));
      } else if (opts.cat === "interaction_fx" || opts.cat === "typing_fx" || opts.cat === "action_fx") {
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
    var t = V3_STYLE_TOKENS[resolveV3StyleKey(opts)] || V3_STYLE_TOKENS.cozy;
    var sheetStyle =
      ' style="position:relative;background:' + t.panel + ';color:' + t.ink + ';border:1.5px solid ' + t.border + ';border-radius:' + t.r + ';box-shadow:' + t.shadow + ';"';
    var capStyle = ' style="float:left;font:700 3.2em/0.85 var(--disp,serif);padding-right:10px;color:' + t.acc + ';"';
    var ribStyle = ' style="position:absolute;top:0;right:28px;width:18px;height:44px;background:linear-gradient(180deg,' + t.acc + ',' + t.acc2 + ');clip-path:polygon(0 0,100% 0,100% 100%,50% 78%,0 100%);"';
    return (
      '<div class="m2c-fs-reader-canvas">' +
      '<article class="m2c-fs-reader-sheet' + (opts.cat === "reader_paper" && opts.asset ? " hw-reader-paper--" + escapeHtml(opts.asset) : "") + '"' + sheetStyle + ">" +
      '<span aria-hidden="true"' + ribStyle + "></span>" +
      '<h1 style="color:' + t.ink + ';">Chapter Preview</h1>' +
      '<p><span' + capStyle + '>T</span>he lantern glass held a quiet ring of ember light as she turned the last page of the ledger. Dust drifted slowly above the walnut desk, catching the amber glow from the hearth.</p>' +
      '<div class="m2c-fs-reader-div">' +
      (opts.img
        ? '<img src="' + escapeHtml(opts.img) + '" alt="" />'
        : '<span class="m2c-stage__divider-rule"></span><span class="m2c-stage__divider-default">✦</span><span class="m2c-stage__divider-rule"></span>') +
      "</div>" +
      "<p>Outside, rain tapped along the sill in measured cadence, keeping time with the scratch of ink across fresh paper.</p>" +
      "</article></div>"
    );
  }

  function fxPaletteForItem(opts) {
    var sk = resolveV3StyleKey(opts);
    var t = V3_STYLE_TOKENS[sk];
    if (t) {
      return { colors: [t.ink, t.acc, t.acc2], ring: t.acc };
    }
    return { colors: ["#ffd9b3", "#f09b69", "#b85c3a"], ring: "#f09b69" };
  }

  function mountFxDemoPreview(stageEl, opts) {
    stopFxDemo();
    var pal = fxPaletteForItem(opts);
    var isAction = opts.cat === "action_fx";
    var cursorHtml = opts.img
      ? '<div class="m2c-fs-fx-cursor has-img" data-fx-demo-cursor aria-hidden="true"><img src="' + escapeHtml(opts.img) + '" alt="" /></div>'
      : '<div class="m2c-fs-fx-cursor" data-fx-demo-cursor aria-hidden="true"></div>';
    var arenaCls = opts.img ? "m2c-fs-fx-arena has-custom-cursor" : "m2c-fs-fx-arena";
    stageEl.innerHTML =
      '<div class="m2c-fs-fx-canvas">' +
        '<div class="m2c-fs-fx-grid">' +
          '<section class="m2c-fs-fx-card">' +
            '<header class="m2c-fs-fx-head"><h3>Typing Effect</h3><button type="button" class="cbtn sm" data-fx-replay>Replay</button></header>' +
            '<div class="m2c-fs-fx-editor" data-fx-typing-stage>' +
              '<div class="m2c-fs-fx-line"><span class="m2c-fs-fx-typed" data-fx-typed></span><span class="m2c-fs-fx-caret" data-fx-caret></span></div>' +
              '<div class="m2c-fs-fx-layer" data-fx-typing-layer aria-hidden="true"></div>' +
            '</div>' +
            '<input type="text" class="m2c-fs-fx-input" data-fx-try-input placeholder="Type here to test the keystroke effect live…" aria-label="Try typing effect" />' +
          '</section>' +
          '<section class="m2c-fs-fx-card">' +
            '<header class="m2c-fs-fx-head"><h3>Cursor Trail &amp; Click Burst</h3><span class="m2c-fs-fx-hint">Move or click inside</span></header>' +
            '<div class="' + arenaCls + '" data-fx-cursor-arena>' +
              cursorHtml +
              '<div class="m2c-fs-fx-layer" data-fx-cursor-layer aria-hidden="true"></div>' +
            '</div>' +
          '</section>' +
        '</div>' +
      '</div>';

    var typingStage = stageEl.querySelector("[data-fx-typing-stage]");
    var typedEl = stageEl.querySelector("[data-fx-typed]");
    var caretEl = stageEl.querySelector("[data-fx-caret]");
    var typingLayer = stageEl.querySelector("[data-fx-typing-layer]");
    var tryInput = stageEl.querySelector("[data-fx-try-input]");
    var replayBtn = stageEl.querySelector("[data-fx-replay]");
    var arena = stageEl.querySelector("[data-fx-cursor-arena]");
    var demoCursor = stageEl.querySelector("[data-fx-demo-cursor]");
    var cursorLayer = stageEl.querySelector("[data-fx-cursor-layer]");

    function spawnSparks(layer, x, y, count, spread, withRing) {
      if (!layer) return;
      if (withRing) {
        var ring = document.createElement("span");
        ring.className = "m2c-fx-ring";
        ring.style.left = x + "px";
        ring.style.top = y + "px";
        ring.style.borderColor = pal.ring;
        layer.appendChild(ring);
        window.setTimeout(function () { if (ring.parentNode) ring.remove(); }, 520);
      }
      for (var i = 0; i < count; i++) {
        var dot = document.createElement("span");
        dot.className = "m2c-fx-spark";
        var angle = (Math.PI * 2 * i) / Math.max(1, count) + (Math.random() - 0.5) * 0.6;
        var dist = spread * (0.45 + Math.random() * 0.75);
        var dx = Math.cos(angle) * dist;
        var dy = Math.sin(angle) * dist - (withRing ? 4 : 10);
        var size = 4 + Math.random() * 4;
        dot.style.left = x + "px";
        dot.style.top = y + "px";
        dot.style.width = size.toFixed(1) + "px";
        dot.style.height = size.toFixed(1) + "px";
        dot.style.background = pal.colors[i % pal.colors.length];
        dot.style.setProperty("--fx-dx", dx.toFixed(1) + "px");
        dot.style.setProperty("--fx-dy", dy.toFixed(1) + "px");
        layer.appendChild(dot);
        (function (el) {
          window.setTimeout(function () { if (el.parentNode) el.remove(); }, 620);
        })(dot);
      }
    }

    var sample = isAction
      ? "Chapter 12 published — embers scatter across the page as readers follow the new release."
      : "The lantern glass held a quiet ring of ember light as she turned the last page of the ledger.";
    var charIdx = 0;
    var pauseTicks = 0;

    var userTyping = false;

    function spawnAtCaret(count) {
      if (!typingStage || !caretEl) return;
      var stageRect = typingStage.getBoundingClientRect();
      var caretRect = caretEl.getBoundingClientRect();
      var cx = caretRect.left - stageRect.left + 2;
      var cy = caretRect.top - stageRect.top + caretRect.height * 0.5;
      spawnSparks(typingLayer, cx, cy, count, 22, false);
    }

    function resetTyping() {
      userTyping = false;
      charIdx = 0;
      pauseTicks = 0;
      if (tryInput) tryInput.value = "";
      if (typedEl) typedEl.textContent = "";
    }

    var typeInterval = window.setInterval(function () {
      if (userTyping || !typedEl || !caretEl || !typingStage) return;
      if (charIdx < sample.length) {
        charIdx += 1;
        typedEl.textContent = sample.slice(0, charIdx);
        if (sample[charIdx - 1] !== " ") {
          spawnAtCaret(4);
        }
      } else {
        pauseTicks += 1;
        if (pauseTicks > 24) resetTyping();
      }
    }, 72);

    if (replayBtn) {
      replayBtn.addEventListener("click", resetTyping);
    }
    if (tryInput) {
      tryInput.addEventListener("input", function () {
        if (!typingStage || !caretEl || !typedEl) return;
        userTyping = tryInput.value.length > 0;
        typedEl.textContent = tryInput.value;
        spawnAtCaret(5);
      });
    }

    var userHovering = false;
    var rafId = 0;
    var t0 = performance.now();
    var lastTrail = 0;
    var lastBurst = 0;

    function tickCursor(now) {
      if (!arena || !arena.isConnected) return;
      var elapsed = (now - t0) / 1000;
      if (!userHovering && demoCursor) {
        var w = arena.clientWidth || 320;
        var h = arena.clientHeight || 220;
        var x = w * 0.5 + Math.sin(elapsed * 1.35) * (w * 0.34);
        var y = h * 0.5 + Math.sin(elapsed * 2.7) * (h * 0.28);
        demoCursor.style.opacity = "1";
        demoCursor.style.transform = "translate(" + x.toFixed(1) + "px," + y.toFixed(1) + "px)";
        if (now - lastTrail > 55) {
          lastTrail = now;
          spawnSparks(cursorLayer, x, y, 2, 14, false);
        }
        if (now - lastBurst > 1550) {
          lastBurst = now;
          spawnSparks(cursorLayer, x, y, 10, 42, true);
        }
      }
      rafId = window.requestAnimationFrame(tickCursor);
    }
    rafId = window.requestAnimationFrame(tickCursor);

    if (arena) {
      var onMove = function (ev) {
        userHovering = true;
        var r = arena.getBoundingClientRect();
        var x = ev.clientX - r.left;
        var y = ev.clientY - r.top;
        if (demoCursor) {
          demoCursor.style.opacity = "1";
          demoCursor.style.transform = "translate(" + x.toFixed(1) + "px," + y.toFixed(1) + "px)";
        }
        var now = performance.now();
        if (now - lastTrail > 36) {
          lastTrail = now;
          spawnSparks(cursorLayer, x, y, 2, 16, false);
        }
      };
      var onLeave = function () { userHovering = false; };
      var onClick = function (ev) {
        var r = arena.getBoundingClientRect();
        spawnSparks(cursorLayer, ev.clientX - r.left, ev.clientY - r.top, 12, 48, true);
      };
      arena.addEventListener("mousemove", onMove);
      arena.addEventListener("mouseleave", onLeave);
      arena.addEventListener("click", onClick);
      fxDemoCleanup = function () {
        window.clearInterval(typeInterval);
        window.cancelAnimationFrame(rafId);
        arena.removeEventListener("mousemove", onMove);
        arena.removeEventListener("mouseleave", onLeave);
        arena.removeEventListener("click", onClick);
      };
    } else {
      fxDemoCleanup = function () {
        window.clearInterval(typeInterval);
        window.cancelAnimationFrame(rafId);
      };
    }
  }

  function openPreview(btn) {
    if (!modal) return;
    stopFxDemo();
    var titleEl = modal.querySelector("[data-hw-preview-title]");
    var metaEl = modal.querySelector("[data-hw-preview-meta]");
    var pagesEl = modal.querySelector("[data-hw-preview-pages]");
    var stageEl = modal.querySelector("[data-hw-preview-stage]");
    var footEl = modal.querySelector("[data-hw-preview-foot]");
    var name = btn.getAttribute("data-preview-name") || "Preview";
    var kind = btn.getAttribute("data-preview-kind") || "item";
    var cat = btn.getAttribute("data-preview-category") || "";
    var asset = btn.getAttribute("data-preview-asset") || "";
    var style = btn.getAttribute("data-preview-style") || "";
    var epithet = btn.getAttribute("data-preview-epithet") || "";
    var pack = btn.getAttribute("data-preview-pack") || "";
    var rarity = btn.getAttribute("data-preview-rarity") || "common";
    var price = btn.getAttribute("data-preview-price") || "";
    var img = btn.getAttribute("data-preview-img") || "";
    var scale = btn.getAttribute("data-preview-scale") || "1.72";
    var urls = cfg.previewUrls || { home: "/", library: "/library/", profile: "/profile/", reader: "" };

    var isFxItem = cat === "typing_fx" || cat === "action_fx" || cat === "interaction_fx";
    var defaultTab = "profile";
    if (isFxItem) {
      defaultTab = "fx_demo";
    } else if (kind === "room_theme" || ["room_theme", "window_scene", "bg_texture", "ledge_prop"].indexOf(cat) !== -1) {
      defaultTab = "home";
    } else if (cat === "reader_kit" || cat === "reader_divider" || cat === "reader_paper") {
      defaultTab = "reader";
    }

    var opts = { kind: kind, cat: cat, pack: pack, asset: asset, style: style, epithet: epithet, name: name, img: img, scale: scale };

    if (titleEl) titleEl.textContent = name;
    if (metaEl) {
      metaEl.innerHTML =
        '<span class="md-chip r-' + escapeHtml(rarity) + '">' + escapeHtml(rarity) + "</span>" +
        "<span>" + escapeHtml(CAT_LABELS[cat] || cat.replace(/_/g, " ") || "Cosmetic") + "</span>" +
        (price ? "<span>· " + escapeHtml(price) + "</span>" : "");
    }

    var tabs = isFxItem
      ? [
          { key: "fx_demo", label: "Live FX Demo" },
          { key: "home", label: "Home" },
          { key: "profile", label: "Profile" },
        ]
      : [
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
      stopFxDemo();
      if (pageKey === "fx_demo") {
        mountFxDemoPreview(stageEl, opts);
        return;
      }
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
      var primaryBtn = card ? card.querySelector("[data-hw-buy], [data-hw-buy-pack], [data-hw-equip], [data-hw-equip-pack], [data-hw-unequip], [data-hw-room-theme-equip]") : null;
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
    var catBar = filters.querySelector("[data-hw-cat-bar]");
    var catTrack = filters.querySelector("[data-hw-cat-track]");
    if (catBar && catTrack) {
      var catPrev = catBar.querySelector("[data-hw-cat-prev]");
      var catNext = catBar.querySelector("[data-hw-cat-next]");
      function syncCatNav() {
        var maxS = Math.max(0, catTrack.scrollWidth - catTrack.clientWidth);
        if (catPrev) catPrev.disabled = catTrack.scrollLeft <= 2;
        if (catNext) catNext.disabled = maxS <= 2 || catTrack.scrollLeft >= maxS - 2;
      }
      if (catPrev) {
        catPrev.addEventListener("click", function () {
          catTrack.scrollBy({ left: -Math.max(220, Math.round(catTrack.clientWidth * 0.65)), behavior: "smooth" });
        });
      }
      if (catNext) {
        catNext.addEventListener("click", function () {
          catTrack.scrollBy({ left: Math.max(220, Math.round(catTrack.clientWidth * 0.65)), behavior: "smooth" });
        });
      }
      catTrack.addEventListener("wheel", function (ev) {
        if (Math.abs(ev.deltaY) > Math.abs(ev.deltaX) && catTrack.scrollWidth > catTrack.clientWidth + 2) {
          ev.preventDefault();
          catTrack.scrollLeft += ev.deltaY;
        }
      }, { passive: false });
      var cDrag = false;
      var cMoved = false;
      var cStartX = 0;
      var cStartScroll = 0;
      catTrack.addEventListener("mousedown", function (ev) {
        if (ev.button !== 0) return;
        cDrag = true;
        cMoved = false;
        cStartX = ev.pageX;
        cStartScroll = catTrack.scrollLeft;
      });
      window.addEventListener("mousemove", function (ev) {
        if (!cDrag) return;
        var dx = ev.pageX - cStartX;
        if (Math.abs(dx) > 5) {
          cMoved = true;
          catTrack.classList.add("is-dragging");
        }
        if (cMoved) {
          ev.preventDefault();
          catTrack.scrollLeft = cStartScroll - dx;
        }
      });
      window.addEventListener("mouseup", function () {
        if (!cDrag) return;
        cDrag = false;
        if (cMoved) {
          window.setTimeout(function () { catTrack.classList.remove("is-dragging"); }, 0);
        }
      });
      catTrack.addEventListener("scroll", syncCatNav, { passive: true });
      window.addEventListener("resize", syncCatNav, { passive: true });
      window.requestAnimationFrame(syncCatNav);
    }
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

  function initShopGalleries(scope) {
    (scope || root).querySelectorAll(".m2c-cat").forEach(function (sec) {
      var track = sec.querySelector("[data-hw-gal-track], .m2c-themes-grid, .m2c-packs, .m2c-grid");
      if (!track || track.dataset.hwGalBound) return;
      track.dataset.hwGalBound = "1";
      var prevBtn = sec.querySelector("[data-hw-gal-prev]");
      var nextBtn = sec.querySelector("[data-hw-gal-next]");

      function syncBtns() {
        var maxScroll = Math.max(0, track.scrollWidth - track.clientWidth);
        if (prevBtn) prevBtn.disabled = track.scrollLeft <= 2;
        if (nextBtn) nextBtn.disabled = maxScroll <= 2 || track.scrollLeft >= maxScroll - 2;
      }

      if (prevBtn) {
        prevBtn.addEventListener("click", function () {
          track.scrollBy({ left: -Math.max(280, Math.round(track.clientWidth * 0.72)), behavior: "smooth" });
        });
      }
      if (nextBtn) {
        nextBtn.addEventListener("click", function () {
          track.scrollBy({ left: Math.max(280, Math.round(track.clientWidth * 0.72)), behavior: "smooth" });
        });
      }
      track.addEventListener("scroll", syncBtns, { passive: true });
      window.addEventListener("resize", syncBtns, { passive: true });
      window.requestAnimationFrame(syncBtns);

      // Smooth click-and-drag scrolling (preserves button/card clicks under 6px movement)
      var down = false;
      var dragged = false;
      var startX = 0;
      var startLeft = 0;
      track.addEventListener("pointerdown", function (ev) {
        if (ev.button !== 0 || ev.pointerType === "touch") return;
        if (ev.target && ev.target.closest && ev.target.closest("button, a, input, select")) return;
        down = true;
        dragged = false;
        startX = ev.clientX;
        startLeft = track.scrollLeft;
      });
      window.addEventListener("pointermove", function (ev) {
        if (!down) return;
        var dx = ev.clientX - startX;
        if (!dragged && Math.abs(dx) > 6) {
          dragged = true;
          track.classList.add("is-dragging");
        }
        if (dragged) {
          track.scrollLeft = startLeft - dx;
        }
      });
      window.addEventListener("pointerup", function () {
        if (!down) return;
        down = false;
        if (dragged) {
          track.classList.remove("is-dragging");
          window.setTimeout(function () { dragged = false; }, 40);
        }
      });
      track.addEventListener("click", function (ev) {
        if (dragged) {
          ev.preventDefault();
          ev.stopPropagation();
        }
      }, true);
    });
  }

  function initCategoryPills() {
    var pills = root.querySelectorAll("[data-hw-cat-pill]");
    var catSelect = root.querySelector('[data-hw-filter="category"]');
    var shopHost = root.querySelector("[data-hw-cosmetics-shop]");
    if (!pills.length || !catSelect) return;
    pills.forEach(function (pill) {
      pill.addEventListener("click", function () {
        var val = pill.getAttribute("data-hw-cat-pill") || "";
        pills.forEach(function (p) {
          var on = (p.getAttribute("data-hw-cat-pill") || "") === val;
          p.classList.toggle("is-active", on);
          p.setAttribute("aria-selected", on ? "true" : "false");
        });
        catSelect.value = val;
        if (shopHost) shopHost.classList.toggle("is-filtered-cat", val !== "");
        catSelect.dispatchEvent(new Event("change", { bubbles: true }));
      });
    });
  }

  /* Second-confirmation Purchase Modal (with embedded Gift to a Friend option) */
  var buyModal = root.querySelector("[data-hw-buy-modal]");
  var pendingBuyAction = null;
  var pendingBuyMeta = null;
  function closeBuyModal() {
    if (!buyModal) return;
    buyModal.hidden = true;
    pendingBuyAction = null;
    pendingBuyMeta = null;
    if (!giftModal || giftModal.hidden) document.body.style.overflow = "";
  }
  function openBuyConfirmModal(opts) {
    if (!buyModal) {
      if (opts && typeof opts.onConfirm === "function") opts.onConfirm();
      return;
    }
    pendingBuyAction = opts && typeof opts.onConfirm === "function" ? opts.onConfirm : null;
    pendingBuyMeta = opts || null;
    var lblEl = buyModal.querySelector("[data-hw-buy-item-label]");
    var noteEl = buyModal.querySelector("[data-hw-buy-note]");
    var confirmBtn = buyModal.querySelector("[data-hw-buy-confirm]");
    var giftBtnEl = buyModal.querySelector("[data-hw-buy-gift]");
    var name = (opts && opts.name) || "Cosmetic";
    var price = (opts && opts.price) || "";
    var isFree = !price || /^free$/i.test(price.trim());
    if (lblEl) lblEl.textContent = name + (price ? " · " + price : "");
    if (noteEl) {
      noteEl.textContent = opts && opts.giftable
        ? "Confirm to add this cosmetic to your inventory, or send it as a gift to a friend."
        : (isFree ? "Confirm to claim this free cosmetic into your inventory." : "Confirm to add this cosmetic to your inventory.");
    }
    if (confirmBtn) confirmBtn.textContent = isFree ? "Confirm Claim" : "Confirm Purchase";
    if (giftBtnEl) giftBtnEl.hidden = !(opts && opts.giftable && giftModal);
    buyModal.hidden = false;
    document.body.style.overflow = "hidden";
    if (confirmBtn) confirmBtn.focus();
  }
  if (buyModal) {
    buyModal.querySelectorAll("[data-hw-buy-close]").forEach(function (el) {
      el.addEventListener("click", closeBuyModal);
    });
    document.addEventListener("keydown", function (ev) {
      if (ev.key === "Escape" && !buyModal.hidden) closeBuyModal();
    });
    var buyConfirmBtn = buyModal.querySelector("[data-hw-buy-confirm]");
    if (buyConfirmBtn) {
      buyConfirmBtn.addEventListener("click", function () {
        var fn = pendingBuyAction;
        closeBuyModal();
        if (typeof fn === "function") fn();
      });
    }
    var buyGiftBtn = buyModal.querySelector("[data-hw-buy-gift]");
    if (buyGiftBtn) {
      buyGiftBtn.addEventListener("click", function () {
        var meta = pendingBuyMeta;
        closeBuyModal();
        if (!meta) return;
        var fakeBtn = {
          getAttribute: function (k) {
            if (k === "data-gift-item-id") return String(meta.itemId || "0");
            if (k === "data-gift-pack-id") return String(meta.packId || "");
            if (k === "data-gift-name") return String(meta.name || "Cosmetic");
            if (k === "data-gift-price") return String(meta.price || "");
            return "";
          },
        };
        openGiftModal(fakeBtn);
      });
    }
  }

  /* Gift-to-Friend modal (reuses hw_wisps_lookup_user + hw_cosmetics_gift) */
  var giftModal = root.querySelector("[data-hw-gift-modal]");
  function closeGiftModal() {
    if (!giftModal) return;
    giftModal.hidden = true;
    document.body.style.overflow = "";
  }
  function setGiftMsg(text, ok) {
    var el = giftModal && giftModal.querySelector("[data-hw-gift-msg]");
    if (!el) return;
    el.hidden = !text;
    el.textContent = text || "";
    el.classList.toggle("is-ok", !!ok);
  }
  function openGiftModal(btn) {
    if (!giftModal) return;
    var itemId = btn.getAttribute("data-gift-item-id") || "0";
    var packId = btn.getAttribute("data-gift-pack-id") || "";
    var name = btn.getAttribute("data-gift-name") || "Cosmetic";
    var price = btn.getAttribute("data-gift-price") || "";
    var idInp = giftModal.querySelector("[data-hw-gift-item-id]");
    var pkInp = giftModal.querySelector("[data-hw-gift-pack-id]");
    var recInp = giftModal.querySelector("[data-hw-gift-recipient-id]");
    var userInp = giftModal.querySelector("[data-hw-gift-username]");
    var noteInp = giftModal.querySelector("[data-hw-gift-note]");
    var recBox = giftModal.querySelector("[data-hw-gift-recipient]");
    var lblEl = giftModal.querySelector("[data-hw-gift-item-label]");
    var subBtn = giftModal.querySelector("[data-hw-gift-submit]");
    if (idInp) idInp.value = itemId;
    if (pkInp) pkInp.value = packId;
    if (recInp) recInp.value = "0";
    if (userInp) userInp.value = "";
    if (noteInp) noteInp.value = "";
    if (recBox) { recBox.hidden = true; recBox.innerHTML = ""; }
    if (lblEl) lblEl.textContent = name + (price ? " · " + price : "");
    if (subBtn) subBtn.disabled = true;
    setGiftMsg("", false);
    giftModal.hidden = false;
    document.body.style.overflow = "hidden";
    if (userInp) userInp.focus();
  }
  if (giftModal) {
    giftModal.querySelectorAll("[data-hw-gift-close]").forEach(function (el) {
      el.addEventListener("click", closeGiftModal);
    });
    document.addEventListener("keydown", function (ev) {
      if (ev.key === "Escape" && !giftModal.hidden) closeGiftModal();
    });
    var findBtn = giftModal.querySelector("[data-hw-gift-find]");
    var userInp = giftModal.querySelector("[data-hw-gift-username]");
    var recInp = giftModal.querySelector("[data-hw-gift-recipient-id]");
    var recBox = giftModal.querySelector("[data-hw-gift-recipient]");
    var subBtn = giftModal.querySelector("[data-hw-gift-submit]");
    var giftForm = giftModal.querySelector("[data-hw-gift-form]");

    function lookupRecipient() {
      var q = userInp ? userInp.value.trim() : "";
      if (!q) { setGiftMsg("Enter a username to find.", false); return; }
      if (findBtn) findBtn.disabled = true;
      setGiftMsg("", false);
      post("hw_wisps_lookup_user", { username: q, query: q }).then(function (res) {
        if (findBtn) findBtn.disabled = false;
        if (!res || !res.success || !res.data || !res.data.user) {
          if (recInp) recInp.value = "0";
          if (recBox) { recBox.hidden = true; recBox.innerHTML = ""; }
          if (subBtn) subBtn.disabled = true;
          setGiftMsg((res && res.data && res.data.message) || "Member not found.", false);
          return;
        }
        var u = res.data.user;
        if (recInp) recInp.value = String(u.id || 0);
        if (recBox) {
          recBox.innerHTML =
            (u.avatar ? '<img src="' + escapeHtml(u.avatar) + '" alt="" />' : "") +
            "<div><strong>" + escapeHtml(u.display_name || u.login) + "</strong><br /><small>@" + escapeHtml(u.login || "") + "</small></div>";
          recBox.hidden = false;
        }
        if (subBtn) subBtn.disabled = false;
      }).catch(function () {
        if (findBtn) findBtn.disabled = false;
        setGiftMsg("Lookup failed.", false);
      });
    }
    if (findBtn) findBtn.addEventListener("click", lookupRecipient);
    if (userInp) {
      userInp.addEventListener("input", function () {
        if (recInp) recInp.value = "0";
        if (subBtn) subBtn.disabled = true;
      });
    }
    if (giftForm) {
      giftForm.addEventListener("submit", function (ev) {
        ev.preventDefault();
        var rid = Number((recInp && recInp.value) || 0);
        if (!rid) { lookupRecipient(); return; }
        var sendGift = function () {
          if (subBtn) subBtn.disabled = true;
          setGiftMsg("", false);
          post("hw_cosmetics_gift", {
            item_id: (giftModal.querySelector("[data-hw-gift-item-id]") || {}).value || "0",
            pack_id: (giftModal.querySelector("[data-hw-gift-pack-id]") || {}).value || "",
            recipient_id: String(rid),
            note: (giftModal.querySelector("[data-hw-gift-note]") || {}).value || "",
          }).then(function (res) {
            if (res && res.data && res.data.balances) setBalances(res.data.balances);
            if (!res || !res.success) {
              if (subBtn) subBtn.disabled = false;
              if (maybeOpenShortfallTopup(res, subBtn, sendGift)) return;
              setGiftMsg((res && res.data && res.data.message) || "Gift failed.", false);
              return;
            }
            showMsg((res.data && res.data.message) || "Gift sent!", true);
            closeGiftModal();
          }).catch(function () {
            if (subBtn) subBtn.disabled = false;
            setGiftMsg("Gift failed.", false);
          });
        };
        sendGift();
      });
    }
  }

  /* Lightweight static first-frame poster for heavy animated WebP shop cards
     (keeps idle shop cards crisp at low CPU and respects prefers-reduced-motion) */
  function freezeAnimatedImg(img) {
    if (!img || img.dataset.hwPosterBuilt === "1") return;
    var parent = img.parentElement;
    if (!parent || !img.naturalWidth || !img.naturalHeight) return;
    try {
      var canvas = document.createElement("canvas");
      canvas.width = Math.min(img.naturalWidth, 420);
      canvas.height = Math.max(1, Math.round((img.naturalHeight / img.naturalWidth) * canvas.width));
      var ctx = canvas.getContext("2d");
      if (!ctx) return;
      ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
      var poster = document.createElement("img");
      poster.className = "m2c-anim-poster";
      poster.src = canvas.toDataURL("image/webp", 0.78);
      poster.alt = "";
      poster.setAttribute("aria-hidden", "true");
      if (getComputedStyle(parent).position === "static") {
        parent.style.position = "relative";
      }
      parent.appendChild(poster);
      img.dataset.hwPosterBuilt = "1";
    } catch (e) {
      /* ignore tainted/unsupported canvas */
    }
  }

  function isCosReducedMotion() {
    return document.documentElement.getAttribute("data-hw-motion") === "reduced" ||
      (window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);
  }

  function initCosmeticVideos(scope) {
    var rootScope = scope || root;
    var videos = rootScope.querySelectorAll('video[data-hw-cos-video="1"]');
    if (!videos.length) return;

    videos.forEach(function (vid) {
      if (vid.dataset.hwVidBound === "1") return;
      vid.dataset.hwVidBound = "1";
      var hoverOnly = vid.getAttribute("data-hw-cos-hover-play") === "1";
      if (hoverOnly) {
        vid.pause();
        var card = vid.closest("article, .m2c-card-themed, .m2c-pk, .m2c-it") || vid.parentElement;
        if (card && card.dataset.hwVidCardBound !== "1") {
          card.dataset.hwVidCardBound = "1";
          var playAll = function () {
            if (isCosReducedMotion() || document.hidden) return;
            card.querySelectorAll('video[data-hw-cos-hover-play="1"]').forEach(function (v) {
              if (typeof v.play === "function") v.play().catch(function () {});
            });
          };
          var pauseAll = function () {
            card.querySelectorAll('video[data-hw-cos-hover-play="1"]').forEach(function (v) {
              v.pause();
            });
          };
          card.addEventListener("mouseenter", playAll);
          card.addEventListener("mouseleave", pauseAll);
          card.addEventListener("focusin", playAll);
          card.addEventListener("focusout", pauseAll);
        }
      } else if (isCosReducedMotion() || document.hidden) {
        vid.pause();
      }
    });

    if ("IntersectionObserver" in window && !rootScope._hwVidObserver) {
      var obs = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          var v = entry.target;
          if (!entry.isIntersecting) {
            v.pause();
          } else if (v.getAttribute("data-hw-cos-hover-play") !== "1" && !isCosReducedMotion() && !document.hidden) {
            if (typeof v.play === "function") v.play().catch(function () {});
          }
        });
      }, { rootMargin: "120px" });
      videos.forEach(function (vid) { obs.observe(vid); });
      rootScope._hwVidObserver = obs;
    }

    if (!window._hwCosVidVisBound) {
      window._hwCosVidVisBound = true;
      document.addEventListener("visibilitychange", function () {
        document.querySelectorAll('video[data-hw-cos-video="1"]').forEach(function (v) {
          if (document.hidden || isCosReducedMotion()) {
            v.pause();
          } else if (v.getAttribute("data-hw-cos-hover-play") !== "1" && typeof v.play === "function") {
            v.play().catch(function () {});
          }
        });
      });
    }
  }

  function initLazyAnimatedPosters(scope) {
    var cards = (scope || root).querySelectorAll('article[data-animated="1"]');
    if (!cards.length) return;
    cards.forEach(function (card) {
      card.querySelectorAll("img.m2c-pk-scene__bg, .m2c-shop-backdrop img, img.m2c-pk-av__frame").forEach(function (img) {
        if (img.complete && img.naturalWidth > 0) {
          freezeAnimatedImg(img);
        } else {
          img.addEventListener("load", function () { freezeAnimatedImg(img); }, { once: true });
        }
      });
    });
  }

  function focusHighlightedItem() {
    try {
      var params = new URLSearchParams(window.location.search);
      var hid = params.get("highlight");
      if (!hid) return;
      var card = root.querySelector('article[data-item-id="' + hid.replace(/[^0-9]/g, "") + '"]');
      if (card) {
        card.classList.add("is-highlighted-item");
        card.scrollIntoView({ behavior: "smooth", block: "center" });
      }
    } catch (e) {}
  }

  bindCardActions(root);
  initShopGalleries(root);
  initCategoryPills();
  initCosmeticVideos(root);
  initLazyAnimatedPosters(root);
  focusHighlightedItem();
})();
