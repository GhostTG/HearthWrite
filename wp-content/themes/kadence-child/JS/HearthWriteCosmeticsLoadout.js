(function () {
  "use strict";

  var cfg = window.hwCosmetics || {};
  var root = document.querySelector("[data-hw-cosmetics]");
  var loadoutRoot = root && root.querySelector("[data-hw-loadout-root]");
  if (!root || !loadoutRoot) return;

  var snapEl = root.querySelector("[data-hw-loadout-json]");
  var snapshot = null;
  try {
    snapshot = snapEl ? JSON.parse(snapEl.textContent || "null") : null;
  } catch (e) {
    snapshot = null;
  }

  function esc(str) {
    return String(str || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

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

  function showMsg(text, ok) {
    var el = root.querySelector("[data-hw-cosmetics-msg]");
    if (!el) return;
    el.hidden = !text;
    el.textContent = text || "";
    el.classList.toggle("is-ok", !!ok);
  }

  function findSlot(slotKey) {
    if (!snapshot || !snapshot.groups) return null;
    for (var i = 0; i < snapshot.groups.length; i++) {
      var slots = snapshot.groups[i].slots || [];
      for (var j = 0; j < slots.length; j++) {
        if (slots[j].key === slotKey) return slots[j];
      }
    }
    return null;
  }

  function swatchHtml(partKey, sw) {
    if (!sw || !sw.bg) return '<span class="m2c-room-card__default" aria-hidden="true"></span>';
    return (
      '<span class="m2c-slot__theme-swatch m2c-slot__theme-swatch--' + esc(partKey || "palette") + '"' +
      ' style="--sw-bg:' + esc(sw.bg) + ";--sw-ac:" + esc(sw.accent || sw.bg) + ";--sw-tx:" + esc(sw.text || sw.bg) + ';" aria-hidden="true"><i></i><i></i><i></i></span>'
    );
  }

  function badgeSvg(assetKey, size) {
    if (typeof window.hwCosmeticsBadgeSvg === "function") {
      return window.hwCosmeticsBadgeSvg(assetKey, size);
    }
    var s = Math.max(14, Math.min(64, Number(size) || 36));
    return (
      '<svg class="hw-cosmetic-badge__svg hw-cosmetic-badge__svg--seal" width="' + s + '" height="' + s + '" viewBox="0 0 36 36" fill="none" aria-hidden="true">' +
      '<polygon points="18,3 30.5,10.2 30.5,25.8 18,33 5.5,25.8 5.5,10.2" fill="var(--well)" stroke="var(--clink)" stroke-width="2"/>' +
      '<path d="M18 9L20.4 15.6L27 18L20.4 20.4L18 27L15.6 20.4L9 18L15.6 15.6L18 9Z" fill="var(--cbtn)"/>' +
      "</svg>"
    );
  }

  function renderSlotThumb(slot) {
    var avatar = (snapshot && snapshot.user && snapshot.user.avatar) || "";
    var uname = (snapshot && snapshot.user && snapshot.user.name) || "Reader";
    var key = slot.key;
    var img = slot.active_img || "";
    var scale = Number(slot.active_scale || 1.72).toFixed(2);
    if ((key === "avatar_frame" || key === "theme_pack") && img) {
      return (
        '<span class="m2c-slot__av-wrap">' +
        '<img class="m2c-slot__av" src="' + esc(avatar) + '" alt="" width="44" height="44" loading="lazy" decoding="async" />' +
        '<img class="m2c-slot__av-frame" src="' + esc(img) + '" alt="" style="--hw-frame-scale:' + esc(scale) + '" loading="lazy" decoding="async" />' +
        "</span>"
      );
    }
    if ((key === "nameplate_kit" || key === "username_fx") && slot.state !== "empty" && slot.active_key) {
      return '<span class="m2c-slot__uname-sample hw-uname--' + esc(slot.active_key) + '">' + esc(uname) + "</span>";
    }
    if (key === "badge" && slot.state !== "empty" && !img) {
      return '<span class="m2c-pv-badge__medallion is-slot" aria-hidden="true">' + badgeSvg(slot.active_key, 38) + "</span>";
    }
    if ((key === "reader_kit" || key === "reader_divider") && slot.state !== "empty" && !img) {
      return '<span class="m2c-pv-divider is-slot" aria-hidden="true"><span class="m2c-pv-divider__line"></span><span class="m2c-pv-divider__glyph">✦</span><span class="m2c-pv-divider__line is-short"></span></span>';
    }
    if (key === "reader_paper" && slot.state !== "empty") {
      return '<span class="m2c-pv-paper is-slot" aria-hidden="true"><span class="m2c-pv-paper__excerpt">Aa · Prose</span></span>';
    }
    if ((key === "interaction_fx" || key === "typing_fx" || key === "action_fx") && slot.state !== "empty" && !img) {
      return '<span class="m2c-pv-fx is-slot" aria-hidden="true"><span class="m2c-pv-fx__sparks"><i></i><i></i><i></i></span></span>';
    }
    if ((key === "container_style" || key === "shelf_style" || key === "spotlight_fx") && slot.state !== "empty" && !img) {
      return '<span class="m2c-slot__glyph" aria-hidden="true">✦</span>';
    }
    if (img) {
      var cover = key === "room_theme" || slot.part_key === "window" ? " is-cover" : "";
      return '<img class="m2c-slot__img' + cover + '" src="' + esc(img) + '" alt="" loading="lazy" decoding="async" />';
    }
    if (slot.kind === "theme_part") {
      return swatchHtml(slot.part_key, slot.active_swatch);
    }
    if (key === "room_theme") {
      return '<span class="m2c-room-card__default" aria-hidden="true"></span>';
    }
    return '<span class="m2c-slot__glyph is-empty" aria-hidden="true">○</span>';
  }

  function renderGroups() {
    var host = loadoutRoot.querySelector("[data-hw-loadout-groups]");
    if (!host || !snapshot || !snapshot.groups) return;
    host.innerHTML = snapshot.groups
      .map(function (grp) {
        var cards = (grp.slots || [])
          .map(function (slot) {
            var state = slot.state || "empty";
            var clearLbl = slot.kind === "theme_part" ? "Reset" : "Clear";
            var clearBtn = slot.can_unequip
              ? '<button type="button" class="cbtn sm" data-hw-slot-clear="' + esc(slot.unequip_cat) + '">' + clearLbl + "</button>"
              : "";
            var pri = state === "empty" && slot.owned_count > 0 ? " pri" : "";
            var actionLbl = state === "empty" ? "Equip" : "Swap";
            var conflict = slot.conflict_note
              ? '<div class="m2c-slot__conflict">' + esc(slot.conflict_note) + "</div>"
              : "";
            var partKeys = (snapshot && snapshot.toggleable_parts && snapshot.toggleable_parts[slot.key]) || [];
            var partMap = (snapshot && snapshot.part_prefs && snapshot.part_prefs.parts && snapshot.part_prefs.parts[slot.key]) || {};
            var partsHtml = "";
            if (state !== "empty" && partKeys.length) {
              partsHtml = '<div class="m2c-slot__parts" data-hw-slot-parts="' + esc(slot.key) + '">' +
                partKeys.map(function (pk) {
                  var pOn = !(pk in partMap) || !!partMap[pk];
                  return '<label class="m2c-part-chip' + (pOn ? " is-on" : "") + '"><input type="checkbox" data-hw-cosmetic-part="' + esc(pk) + '" data-category="' + esc(slot.key) + '"' + (pOn ? " checked" : "") + " /><span>" + esc(pk.replace(/_/g, " ")) + "</span></label>";
                }).join("") +
                "</div>";
            }
            return (
              '<article class="md-well m2c-slot is-' + esc(state) + '" data-hw-slot-card="' + esc(slot.key) + '">' +
              '<div class="m2c-slot__thumb">' + renderSlotThumb(slot) + "</div>" +
              '<div class="m2c-slot__body">' +
              '<div class="m2c-slot__head">' +
              '<span class="m2c-slot__label">' + esc(slot.label) + "</span>" +
              '<span class="m2c-slot__pill is-' + esc(state) + '">' + esc(slot.source_label) + "</span>" +
              "</div>" +
              '<div class="m2c-slot__name">' + esc(slot.active_name) + "</div>" +
              '<div class="m2c-slot__rule">' + esc(slot.rule) + "</div>" +
              conflict +
              partsHtml +
              "</div>" +
              '<div class="m2c-slot__foot">' +
              '<span class="m2c-slot__owned">' + esc(String(slot.owned_count || 0)) + " owned</span>" +
              '<div class="m2c-slot__btns">' +
              clearBtn +
              '<button type="button" class="cbtn sm' + pri + '" data-hw-slot-open="' + esc(slot.key) + '">' + actionLbl + "</button>" +
              "</div></div></article>"
            );
          })
          .join("");
        return (
          '<div class="m2c-group" data-hw-slot-group="' + esc(grp.group) + '">' +
          '<h3 class="m2c-group__title">' + esc(grp.title) + "</h3>" +
          '<div class="m2c-slot-grid">' + cards + "</div></div>"
        );
      })
      .join("");
    bindSlotButtons(host);
  }

  function applyResolvedThemeAttrs(room) {
    if (!room) return;
    var html = document.documentElement;
    if (room.key) html.setAttribute("data-hw-theme", room.key);
    var resolved = room.resolved || {};
    Object.keys(resolved).forEach(function (pk) {
      html.setAttribute("data-hw-theme-" + pk, resolved[pk]);
    });
  }

  function renderStage() {
    if (!snapshot) return;
    var pv = snapshot.preview || {};
    var user = snapshot.user || {};
    var room = snapshot.room_theme || {};
    var cursor = snapshot.cursor_fx || {};

    applyResolvedThemeAttrs(room);

    var countEl = loadoutRoot.querySelector("[data-hw-loadout-count]");
    if (countEl) countEl.textContent = String(snapshot.active_count || 0) + " active";
    var tabCount = root.querySelector('[data-hw-cosmetics-nav="loadout"] .ln');
    if (tabCount) tabCount.textContent = String(snapshot.active_count || 0);

    var idCard = loadoutRoot.querySelector("[data-hw-stage-identity]");
    if (idCard) {
      idCard.className = "md-well m2c-stage__card m2c-stage__identity" + (snapshot.pack_id ? " hw-cosmetic-pack hw-cosmetic-pack--" + snapshot.pack_id : "");
    }

    var banner = loadoutRoot.querySelector("[data-hw-stage-banner]");
    if (banner) {
      if (pv.banner_url) {
        banner.removeAttribute("data-empty");
        banner.innerHTML = '<img src="' + esc(pv.banner_url) + '" alt="" loading="lazy" decoding="async" />';
      } else {
        banner.setAttribute("data-empty", "1");
        banner.innerHTML = '<span class="m2c-stage__banner-empty">Default banner</span>';
      }
    }

    var avLg = loadoutRoot.querySelector("[data-hw-stage-av-lg]");
    if (avLg) {
      avLg.innerHTML =
        '<img class="hw-profile__avatar m2c-stage__av" src="' + esc(user.avatar) + '" alt="" width="84" height="84" loading="lazy" decoding="async" />' +
        (pv.frame_html || "");
    }
    var avSm = loadoutRoot.querySelector("[data-hw-stage-av-sm]");
    if (avSm) {
      avSm.innerHTML =
        '<img class="hw-profile__avatar" src="' + esc(user.avatar) + '" alt="" width="34" height="34" loading="lazy" decoding="async" />' +
        (pv.frame_html || "");
    }

    var nameHtml =
      (pv.username_effect
        ? '<span class="hw-uname--' + esc(pv.username_effect) + '">' + esc(user.name) + "</span>"
        : "<span>" + esc(user.name) + "</span>") +
      (pv.badge_html || "");

    var nameEl = loadoutRoot.querySelector("[data-hw-stage-name]");
    if (nameEl) nameEl.innerHTML = nameHtml;
    var cNameEl = loadoutRoot.querySelector("[data-hw-stage-comment-name]");
    if (cNameEl) cNameEl.innerHTML = nameHtml;

    var roomLbl = loadoutRoot.querySelector("[data-hw-stage-room-label]");
    if (roomLbl) roomLbl.textContent = room.label || "Walnut Hearth";

    var winEl = loadoutRoot.querySelector("[data-hw-stage-window]");
    if (winEl) {
      winEl.innerHTML = room.window_url
        ? '<img src="' + esc(room.window_url) + '" alt="" loading="lazy" decoding="async" />'
        : '<span class="m2c-room-card__default" aria-hidden="true"></span>';
    }

    var partsEl = loadoutRoot.querySelector("[data-hw-stage-parts]");
    if (partsEl && room.part_names) {
      partsEl.innerHTML = Object.keys(room.part_names)
        .map(function (pk) {
          var p = room.part_names[pk];
          return (
            '<span class="m2c-part-chip is-on' + (p.override ? " is-ov" : "") + '">' +
            "<b>" + esc(p.label) + ":</b><span>" + esc(p.name) + "</span></span>"
          );
        })
        .join("");
    }

    var divEl = loadoutRoot.querySelector("[data-hw-stage-divider]");
    if (divEl) {
      divEl.className = "m2c-stage__reader-card" + (pv.paper_key ? " is-paper-" + pv.paper_key : "");
      divEl.innerHTML =
        '<div class="m2c-stage__reader-meta">' +
        '<span class="m2c-part-chip is-on"><b>Paper:</b><span>' + esc(pv.paper_name || "Clay Parchment") + "</span></span>" +
        '<span class="m2c-part-chip' + (pv.divider_url ? " is-on" : "") + '"><b>Divider:</b><span>' + esc(pv.divider_name || "Default ornament") + "</span></span>" +
        "</div>" +
        '<p class="m2c-stage__reader-prose">The lantern glass held a quiet ring of ember light as she turned the last page of the ledger.</p>' +
        '<div class="m2c-stage__reader-orn">' +
        (pv.divider_url
          ? '<img class="m2c-stage__divider-img" src="' + esc(pv.divider_url) + '" alt="" loading="lazy" decoding="async" />'
          : '<span class="m2c-stage__divider-rule" aria-hidden="true"></span><span class="m2c-stage__divider-default" aria-hidden="true">✦</span><span class="m2c-stage__divider-rule" aria-hidden="true"></span>') +
        "</div>" +
        '<p class="m2c-stage__reader-prose is-muted">Outside, rain tapped along the walnut sill.</p>';
    }

    var curLbl = loadoutRoot.querySelector("[data-hw-stage-cursor-label]");
    if (curLbl) curLbl.textContent = cursor.label || "Activities";
    var curDesc = loadoutRoot.querySelector("[data-hw-stage-cursor-desc]");
    if (curDesc) curDesc.textContent = cursor.description || "";
    var typLbl = loadoutRoot.querySelector("[data-hw-stage-typing-name]");
    if (typLbl) typLbl.textContent = pv.typing_name || "Ember Sparks";
    var actLbl = loadoutRoot.querySelector("[data-hw-stage-action-name]");
    if (actLbl) actLbl.textContent = pv.action_name || "Default";
    var curPad = loadoutRoot.querySelector("[data-hw-cursor-pad]");
    if (curPad) curPad.classList.toggle("is-active", (cursor.scope || "activities") !== "off");
    loadoutRoot.querySelectorAll("[data-hw-loadout-cursor]").forEach(function (inp) {
      inp.checked = inp.value === cursor.scope;
    });
  }

  function refreshLoadout(reopenSlotKey) {
    return post("hw_cosmetics_loadout", {}).then(function (res) {
      if (!res || !res.success || !res.data) return;
      snapshot = res.data;
      renderStage();
      renderGroups();
      if (reopenSlotKey) {
        openDrawer(reopenSlotKey);
      }
    });
  }

  /* Drawer for mixing & matching a slot */
  var drawer = loadoutRoot.querySelector("[data-hw-slot-drawer]");
  var activeDrawerSlot = "";

  function closeDrawer() {
    if (!drawer) return;
    drawer.hidden = true;
    activeDrawerSlot = "";
    document.body.style.overflow = "";
  }

  function openDrawer(slotKey) {
    if (!drawer) return;
    var slot = findSlot(slotKey);
    if (!slot) return;
    activeDrawerSlot = slotKey;
    var titleEl = drawer.querySelector("[data-hw-slot-drawer-title]");
    var metaEl = drawer.querySelector("[data-hw-slot-drawer-meta]");
    var bodyEl = drawer.querySelector("[data-hw-slot-drawer-body]");
    var footEl = drawer.querySelector("[data-hw-slot-drawer-foot]");

    if (titleEl) titleEl.textContent = slot.label;
    if (metaEl) metaEl.textContent = slot.rule + (slot.conflict_note ? " · " + slot.conflict_note : "");

    if (bodyEl) {
      var cards = [];
      if (slot.kind === "item" || slot.kind === "pack") {
        var noneActive = slot.state === "empty" || slot.state === "pack";
        var noneLabel = slot.state === "override" ? "Use Pack Default" : "None";
        cards.push(
          '<button type="button" class="m2c-pick' + (noneActive ? " is-active" : "") + '" data-hw-pick-clear="' + esc(slot.unequip_cat) + '">' +
          '<div class="m2c-pick__thumb"><span class="m2c-slot__glyph is-empty">○</span></div>' +
          '<div class="m2c-pick__name">' + esc(noneLabel) + "</div>" +
          '<div class="m2c-pick__meta"><span>Default</span><span>' + (noneActive ? "Active" : "Select") + "</span></div></button>"
        );
      } else if (slot.kind === "theme_part" && slot.state === "override") {
        cards.push(
          '<button type="button" class="m2c-pick" data-hw-pick-part="' + esc(slot.part_key) + '" data-hw-pick-part-val="inherit">' +
          '<div class="m2c-pick__thumb"><span class="m2c-slot__glyph">↺</span></div>' +
          '<div class="m2c-pick__name">Match Site Theme</div>' +
          '<div class="m2c-pick__meta"><span>Reset</span><span>Select</span></div></button>'
        );
      }

      var avatar = (snapshot && snapshot.user && snapshot.user.avatar) || "";
      (slot.options || []).forEach(function (opt) {
        var on = !!opt.equipped;
        var thumb = '<span class="m2c-slot__glyph">✦</span>';
        if (slot.kind === "room_theme") {
          thumb = opt.window_url
            ? '<img class="m2c-slot__img is-cover" src="' + esc(opt.window_url) + '" alt="" />'
            : swatchHtml("palette", opt.swatch);
          cards.push(
            '<button type="button" class="m2c-pick' + (on ? " is-active" : "") + '" data-hw-pick-room="' + esc(opt.key) + '">' +
            '<div class="m2c-pick__thumb">' + thumb + "</div>" +
            '<div class="m2c-pick__name">' + esc(opt.name) + "</div>" +
            '<div class="m2c-pick__meta"><span>Site theme</span><span>' + (on ? "Equipped" : "Equip") + "</span></div></button>"
          );
          return;
        }
        if (slot.kind === "theme_part") {
          thumb = opt.window_url
            ? '<img class="m2c-slot__img is-cover" src="' + esc(opt.window_url) + '" alt="" />'
            : swatchHtml(opt.part_key, opt.swatch);
          cards.push(
            '<button type="button" class="m2c-pick' + (on ? " is-active" : "") + '" data-hw-pick-part="' + esc(opt.part_key) + '" data-hw-pick-part-val="' + esc(opt.key) + '">' +
            '<div class="m2c-pick__thumb">' + thumb + "</div>" +
            '<div class="m2c-pick__name">' + esc(opt.name) + "</div>" +
            '<div class="m2c-pick__meta"><span>' + esc(opt.theme_label || "") + "</span><span>" + (on ? "Equipped" : "Equip") + "</span></div></button>"
          );
          return;
        }
        if (slot.kind === "pack") {
          var pScale = Number(opt.frame_scale || 1.72).toFixed(2);
          thumb = opt.frame_url
            ? '<span class="m2c-slot__av-wrap"><img class="m2c-slot__av" src="' + esc(avatar) + '" alt="" width="44" height="44" /><img class="m2c-slot__av-frame" src="' + esc(opt.frame_url) + '" alt="" style="--hw-frame-scale:' + esc(pScale) + '" /></span>'
            : '<span class="m2c-slot__glyph">✦</span>';
          cards.push(
            '<button type="button" class="m2c-pick' + (on ? " is-active" : "") + '" data-hw-pick-pack="' + esc(opt.pack_id) + '">' +
            '<div class="m2c-pick__thumb">' + thumb + "</div>" +
            '<div class="m2c-pick__name">' + esc(opt.name) + "</div>" +
            '<div class="m2c-pick__meta"><span class="md-chip r-' + esc(opt.rarity || "common") + '">' + esc(opt.rarity || "common") + "</span><span>" + (on ? "Equipped" : "Equip") + "</span></div></button>"
          );
          return;
        }
        if (slot.key === "avatar_frame" && opt.image_url) {
          var fScale = Number(opt.frame_scale || 1.72).toFixed(2);
          thumb =
            '<span class="m2c-slot__av-wrap"><img class="m2c-slot__av" src="' + esc(avatar) + '" alt="" width="44" height="44" />' +
            '<img class="m2c-slot__av-frame" src="' + esc(opt.image_url) + '" alt="" style="--hw-frame-scale:' + esc(fScale) + '" /></span>';
        } else if ((slot.key === "nameplate_kit" || slot.key === "username_fx") && opt.asset_key) {
          var unameOpt = (snapshot && snapshot.user && snapshot.user.name) || "Reader";
          thumb = '<span class="m2c-slot__uname-sample hw-uname--' + esc(opt.asset_key) + '">' + esc(unameOpt) + "</span>";
        } else if (slot.key === "badge" && !opt.image_url) {
          thumb = '<span class="m2c-pv-badge__medallion is-slot" aria-hidden="true">' + badgeSvg(opt.asset_key, 38) + "</span>";
        } else if (opt.image_url) {
          thumb = '<img class="m2c-slot__img" src="' + esc(opt.image_url) + '" alt="" />';
        } else if (slot.key === "reader_kit" || slot.key === "reader_divider") {
          thumb = '<span class="m2c-pv-divider is-slot" aria-hidden="true"><span class="m2c-pv-divider__line"></span><span class="m2c-pv-divider__glyph">✦</span><span class="m2c-pv-divider__line is-short"></span></span>';
        } else if (slot.key === "reader_paper") {
          thumb = '<span class="m2c-pv-paper is-slot" aria-hidden="true"><span class="m2c-pv-paper__excerpt">Aa · Prose</span></span>';
        } else if (slot.key === "interaction_fx" || slot.key === "typing_fx" || slot.key === "action_fx") {
          thumb = '<span class="m2c-pv-fx is-slot" aria-hidden="true"><span class="m2c-pv-fx__sparks"><i></i><i></i><i></i></span></span>';
        }
        cards.push(
          '<button type="button" class="m2c-pick' + (on ? " is-active" : "") + '" data-hw-pick-item="' + esc(String(opt.id)) + '">' +
          '<div class="m2c-pick__thumb">' + thumb + "</div>" +
          '<div class="m2c-pick__name">' + esc(opt.name) + "</div>" +
          '<div class="m2c-pick__meta"><span class="md-chip r-' + esc(opt.rarity || "common") + '">' + esc(opt.rarity || "common") + "</span><span>" + (on ? "Equipped" : "Equip") + "</span></div></button>"
        );
      });

      bodyEl.innerHTML = cards.join("");
      bindDrawerPicks(bodyEl);
    }

    if (footEl) {
      footEl.innerHTML = "";
      if (slot.shop_category) {
        var browse = document.createElement("button");
        browse.type = "button";
        browse.className = "cbtn sm";
        browse.textContent = "Browse Shop";
        browse.addEventListener("click", function () {
          closeDrawer();
          var shopTab = root.querySelector('[data-hw-cosmetics-nav="shop"]');
          if (shopTab) shopTab.click();
          var catSel = root.querySelector('[data-hw-filter="category"]');
          if (catSel) {
            catSel.value = slot.shop_category;
            catSel.dispatchEvent(new Event("change"));
          }
        });
        footEl.appendChild(browse);
      }
    }

    drawer.hidden = false;
    document.body.style.overflow = "hidden";
  }

  function applyCursorScope(scope) {
    document.documentElement.setAttribute("data-hw-cursor-fx", scope);
    window.dispatchEvent(new Event("hw:cursor-fx-change"));
    return post("hw_cursor_fx_save", { scope: scope }).then(function (res) {
      if (!res || !res.success) {
        showMsg((res && res.data && res.data.message) || (cfg.i18n && cfg.i18n.error) || "Error", false);
        return;
      }
      showMsg("Cursor activation updated.", true);
      return refreshLoadout("");
    });
  }

  function saveThemePart(partKey, val, reopen) {
    var payload = {};
    payload[partKey] = val;
    return post("hw_ui_theme_parts_save", payload).then(function (res) {
      if (!res || !res.success) {
        showMsg((res && res.data && res.data.message) || "Could not update room part.", false);
        return;
      }
      if (res.data && res.data.resolved) {
        Object.keys(res.data.resolved).forEach(function (pk) {
          document.documentElement.setAttribute("data-hw-theme-" + pk, res.data.resolved[pk]);
        });
      }
      showMsg((cfg.i18n && cfg.i18n.equipped) || "Equipped.", true);
      return refreshLoadout(reopen ? activeDrawerSlot : "");
    });
  }

  function bindDrawerPicks(scope) {
    scope.querySelectorAll("[data-hw-pick-item]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        post("hw_cosmetics_equip", { item_id: btn.getAttribute("data-hw-pick-item") }).then(function (res) {
          if (!res || !res.success) {
            showMsg((res && res.data && res.data.message) || "Could not equip.", false);
            return;
          }
          showMsg((cfg.i18n && cfg.i18n.equipped) || "Equipped.", true);
          refreshLoadout(activeDrawerSlot);
        });
      });
    });
    scope.querySelectorAll("[data-hw-pick-pack]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        post("hw_cosmetics_equip_pack", { pack_id: btn.getAttribute("data-hw-pick-pack") }).then(function (res) {
          if (!res || !res.success) {
            showMsg((res && res.data && res.data.message) || "Could not equip pack.", false);
            return;
          }
          showMsg((cfg.i18n && cfg.i18n.equipped) || "Equipped.", true);
          refreshLoadout(activeDrawerSlot);
        });
      });
    });
    scope.querySelectorAll("[data-hw-pick-clear]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        post("hw_cosmetics_unequip", { category: btn.getAttribute("data-hw-pick-clear") }).then(function (res) {
          if (!res || !res.success) {
            showMsg((res && res.data && res.data.message) || "Could not clear.", false);
            return;
          }
          showMsg((cfg.i18n && cfg.i18n.unequipped) || "Unequipped.", true);
          refreshLoadout(activeDrawerSlot);
        });
      });
    });
    scope.querySelectorAll("[data-hw-pick-room]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var key = btn.getAttribute("data-hw-pick-room") || "ember";
        var html = document.documentElement;
        html.setAttribute("data-hw-theme", key);
        ["palette", "pattern", "shelf", "window", "prop"].forEach(function (pk) {
          html.setAttribute("data-hw-theme-" + pk, key);
        });
        if (key === "obsidian" || key === "alabaster") {
          var forced = key === "obsidian" ? "dark" : "light";
          html.setAttribute("data-theme", forced);
          html.setAttribute("data-hw-palette", forced);
          html.setAttribute("data-hw-scheme", forced);
          try { localStorage.setItem("hw:sitePalette", forced); } catch (e) {}
        }
        if (typeof window.__hwSyncThemeColor === "function") {
          window.requestAnimationFrame(function () { window.__hwSyncThemeColor(); });
        }
        var payload = { theme: key };
        if (key === "obsidian") payload.scheme = "dark";
        if (key === "alabaster") payload.scheme = "light";
        post("hw_ui_theme_save", payload).then(function (res) {
          if (!res || !res.success) {
            showMsg((res && res.data && res.data.message) || "Could not save theme.", false);
            return;
          }
          if (res.data && res.data.resolved) {
            Object.keys(res.data.resolved).forEach(function (pk) {
              html.setAttribute("data-hw-theme-" + pk, res.data.resolved[pk]);
            });
          }
          showMsg((cfg.i18n && cfg.i18n.equipped) || "Equipped.", true);
          refreshLoadout(activeDrawerSlot);
        });
      });
    });
    scope.querySelectorAll("[data-hw-pick-part]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var pk = btn.getAttribute("data-hw-pick-part") || "";
        var val = btn.getAttribute("data-hw-pick-part-val") || "inherit";
        if (pk) saveThemePart(pk, val, true);
      });
    });
  }

  function bindSlotButtons(scope) {
    scope.querySelectorAll("[data-hw-slot-open]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        openDrawer(btn.getAttribute("data-hw-slot-open") || "");
      });
    });
    scope.querySelectorAll("[data-hw-slot-clear]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var cat = btn.getAttribute("data-hw-slot-clear") || "";
        if (cat.indexOf("theme_part:") === 0) {
          saveThemePart(cat.slice("theme_part:".length), "inherit", false);
          return;
        }
        post("hw_cosmetics_unequip", { category: cat }).then(function (res) {
          if (!res || !res.success) {
            showMsg((res && res.data && res.data.message) || "Could not clear.", false);
            return;
          }
          showMsg((cfg.i18n && cfg.i18n.unequipped) || "Unequipped.", true);
          refreshLoadout("");
        });
      });
    });
    scope.querySelectorAll("[data-hw-cosmetic-part]").forEach(function (inp) {
      if (inp.dataset.hwBoundPart) return;
      inp.dataset.hwBoundPart = "1";
      inp.addEventListener("change", function () {
        var cat = inp.getAttribute("data-category") || "";
        var part = inp.getAttribute("data-hw-cosmetic-part") || "";
        if (!cat || !part) return;
        var chip = inp.closest(".m2c-part-chip");
        if (chip) chip.classList.toggle("is-on", inp.checked);
        post("hw_cosmetics_toggle_part", { category: cat, part: part, enabled: inp.checked ? "1" : "0" }).then(function (res) {
          if (!res || !res.success) {
            inp.checked = !inp.checked;
            if (chip) chip.classList.toggle("is-on", inp.checked);
            showMsg((res && res.data && res.data.message) || "Could not toggle cosmetic part.", false);
          }
        });
      });
    });
  }

  /* Live cursor activation controls on the stage */
  loadoutRoot.querySelectorAll("[data-hw-loadout-cursor]").forEach(function (inp) {
    inp.addEventListener("change", function () {
      if (inp.checked) applyCursorScope(inp.value || "activities");
    });
  });

  function fireSparkBurst(targetEl, clientX, clientY) {
    var rect = targetEl ? targetEl.getBoundingClientRect() : { left: window.innerWidth / 2, top: window.innerHeight / 2, width: 0, height: 0 };
    var x = typeof clientX === "number" ? clientX : rect.left + rect.width / 2;
    var y = typeof clientY === "number" ? clientY : rect.top + rect.height / 2;
    var cur = document.documentElement.getAttribute("data-hw-cursor-fx") || "activities";
    if (cur !== "everywhere") {
      document.documentElement.setAttribute("data-hw-cursor-fx", "everywhere");
      window.dispatchEvent(new Event("hw:cursor-fx-change"));
    }
    window.dispatchEvent(
      new PointerEvent("pointerdown", {
        bubbles: true,
        button: 0,
        clientX: x,
        clientY: y,
      })
    );
    if (cur !== "everywhere") {
      setTimeout(function () {
        document.documentElement.setAttribute("data-hw-cursor-fx", cur);
        window.dispatchEvent(new Event("hw:cursor-fx-change"));
      }, 900);
    }
    var pad = loadoutRoot.querySelector("[data-hw-cursor-pad]");
    if (pad) {
      pad.classList.remove("is-pulsing");
      void pad.offsetWidth;
      pad.classList.add("is-pulsing");
    }
  }

  var sparkBtn = loadoutRoot.querySelector("[data-hw-spark-test]");
  if (sparkBtn) {
    sparkBtn.addEventListener("click", function (ev) {
      fireSparkBurst(sparkBtn, ev.clientX || undefined, ev.clientY || undefined);
    });
  }

  var cursorPad = loadoutRoot.querySelector("[data-hw-cursor-pad]");
  if (cursorPad) {
    cursorPad.addEventListener("click", function (ev) {
      fireSparkBurst(cursorPad, ev.clientX || undefined, ev.clientY || undefined);
    });
    cursorPad.addEventListener("keydown", function (ev) {
      if (ev.key === "Enter" || ev.key === " ") {
        ev.preventDefault();
        fireSparkBurst(cursorPad);
      }
    });
  }

  if (drawer) {
    drawer.querySelectorAll("[data-hw-slot-drawer-close]").forEach(function (el) {
      el.addEventListener("click", closeDrawer);
    });
    document.addEventListener("keydown", function (ev) {
      if (ev.key === "Escape" && !drawer.hidden) closeDrawer();
    });
  }

  root.querySelectorAll('[data-hw-cosmetics-nav="loadout"]').forEach(function (tab) {
    tab.addEventListener("click", function () {
      refreshLoadout("");
    });
  });

  bindSlotButtons(loadoutRoot);
})();
