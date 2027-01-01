(function () {
  "use strict";

  var cfg = window.hwCheckout || {};
  var stripe = null;
  var state = null;

  var ICON_X = '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M4 4l8 8M12 4l-8 8"/></svg>';
  var ICON_CHECK = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>';
  var FONT_CSS = "https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap";

  function t(key) {
    return (cfg.i18n && cfg.i18n[key]) || "";
  }

  function money(cents) {
    return "$" + (Number(cents || 0) / 100).toFixed(2);
  }

  function fmt(n) {
    try {
      return Number(n).toLocaleString();
    } catch (e) {
      return String(n);
    }
  }

  function esc(str) {
    return String(str == null ? "" : str)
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

  /* Stripe's iframe cannot read our CSS variables, so resolve Clay tokens to real colors.
     Browsers may serialize computed colors as color(srgb … / a), which Stripe rejects,
     so paint one pixel and read back plain rgba(). */
  var paint = null;
  function tokenColor(name) {
    var probe = document.createElement("span");
    probe.style.cssText = "position:absolute;visibility:hidden;pointer-events:none;color:var(" + name + ")";
    document.body.appendChild(probe);
    var color = getComputedStyle(probe).color;
    probe.parentNode.removeChild(probe);
    try {
      if (!paint) {
        var canvas = document.createElement("canvas");
        canvas.width = canvas.height = 1;
        paint = canvas.getContext("2d", { willReadFrequently: true });
      }
      paint.clearRect(0, 0, 1, 1);
      paint.fillStyle = color;
      paint.fillRect(0, 0, 1, 1);
      var d = paint.getImageData(0, 0, 1, 1).data;
      var a = Math.round((d[3] / 255) * 1000) / 1000;
      return a >= 1 ? "rgb(" + d[0] + ", " + d[1] + ", " + d[2] + ")" : "rgba(" + d[0] + ", " + d[1] + ", " + d[2] + ", " + a + ")";
    } catch (e) {
      return color;
    }
  }

  function tokenValue(name) {
    return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
  }

  function appearance() {
    var theme = (document.documentElement.getAttribute("data-theme") || "dark").toLowerCase();
    var primary = tokenColor("--cbtn");
    var line = tokenColor("--cline");
    var control = tokenColor("--control");
    var text = tokenColor("--text");
    var muted = tokenColor("--muted");
    return {
      theme: theme === "light" ? "stripe" : "night",
      variables: {
        colorPrimary: primary,
        colorBackground: tokenColor("--well"),
        colorText: text,
        colorTextSecondary: muted,
        colorTextPlaceholder: tokenColor("--faint"),
        colorDanger: tokenColor("--bad"),
        fontFamily: '"DM Sans", system-ui, sans-serif',
        borderRadius: tokenValue("--radius") || "8px",
        spacingUnit: "4px",
      },
      rules: {
        ".Input": { border: "1px solid " + line, boxShadow: "none" },
        ".Input:focus": { borderColor: primary, boxShadow: "0 0 0 1px " + primary },
        ".Tab": { border: "1px solid " + line, backgroundColor: control, boxShadow: "none" },
        ".Tab--selected": { borderColor: primary, color: text },
        ".Label": { color: muted, fontWeight: "600" },
      },
    };
  }

  function available() {
    return !!(window.Stripe && cfg.pk && cfg.items);
  }

  function listEmberPacks() {
    var items = (cfg && cfg.items) || {};
    var packs = [];
    Object.keys(items).forEach(function (k) {
      if (k.indexOf("embers:") === 0 && items[k] && Number(items[k].embers || 0) > 0) {
        packs.push(items[k]);
      }
    });
    packs.sort(function (a, b) {
      return Number(a.embers || 0) - Number(b.embers || 0);
    });
    return packs;
  }

  function pickPackForShortfall(minNeeded) {
    var needed = Math.max(1, Number(minNeeded || 0));
    var packs = listEmberPacks();
    if (!packs.length) return null;
    for (var i = 0; i < packs.length; i++) {
      if (Number(packs[i].embers || 0) >= needed) return packs[i];
    }
    return packs[packs.length - 1];
  }

  function setMsg(text, ok) {
    if (!state) return;
    var el = state.root.querySelector("[data-hw-co-msg]");
    if (!el) return;
    el.hidden = !text;
    el.textContent = text || "";
    el.classList.toggle("is-ok", !!ok);
  }

  function payLabel() {
    var item = state.item;
    if (state.kind === "premium") {
      var key = item.interval === "year" ? "subscribeYear" : "subscribe";
      return t(key).replace("%s", money(item.total_cents));
    }
    return t("pay").replace("%s", money(item.total_cents));
  }

  function refreshPay() {
    if (!state || state.done) return;
    var btn = state.root.querySelector("[data-hw-co-pay]");
    var terms = state.root.querySelector("[data-hw-co-terms]");
    if (!btn) return;
    btn.disabled = state.busy || !state.ready || !state.complete || !(terms && terms.checked);
    btn.textContent = state.busy ? t("processing") : payLabel();
  }

  function trayHtml(kind, item) {
    if (kind === "premium") {
      var per = item.interval === "year" ? t("perYear") : t("perMonth");
      return (
        '<div class="hw-co__row"><span>' + esc(item.title) + "</span><b>" + money(item.price_cents) + " " + esc(per) + "</b></div>" +
        '<div class="hw-co__row is-total"><span>' + esc(t("dueToday")) + "</span><b>" + money(item.total_cents) + "</b></div>"
      );
    }
    return (
      '<div class="hw-co__row"><span>' + esc(item.title) + " · " + esc(fmt(item.embers)) + " Embers</span><b>" + money(item.listed_cents) + "</b></div>" +
      '<div class="hw-co__row"><span>' + esc(t("fee")) + "</span><b>" + money(item.fee_cents) + "</b></div>" +
      '<div class="hw-co__row is-total"><span>' + esc(t("total")) + "</span><b>" + money(item.total_cents) + "</b></div>"
    );
  }

  function shell(title, bodyHtml) {
    var root = document.createElement("div");
    root.className = "hw-co";
    root.innerHTML =
      '<div class="hw-co__scrim" data-hw-co-close></div>' +
      '<div class="hw-co__panel" role="dialog" aria-modal="true" aria-labelledby="hw-co-title">' +
      '<header class="hw-co__head"><h2 id="hw-co-title">' + esc(title) + "</h2>" +
      '<button type="button" class="hw-co__x" data-hw-co-close aria-label="' + esc(t("close")) + '">' + ICON_X + "</button></header>" +
      '<div class="hw-co__body" data-hw-co-body>' + bodyHtml + "</div></div>";
    document.body.appendChild(root);
    document.documentElement.classList.add("hw-co-open");
    root.addEventListener("click", function (ev) {
      if (ev.target.closest("[data-hw-co-close]") && !(state && state.busy)) close();
    });
    return root;
  }

  function onKey(ev) {
    if (ev.key === "Escape" && state && !state.busy) close();
  }

  function close() {
    if (!state) return;
    var detail = { kind: state.kind, id: state.id, success: !!state.done };
    try {
      if (state.payment) state.payment.destroy();
    } catch (e) {}
    if (state.root && state.root.parentNode) state.root.parentNode.removeChild(state.root);
    document.documentElement.classList.remove("hw-co-open");
    document.removeEventListener("keydown", onKey);
    var opener = state.opener;
    state = null;
    if (opener && opener.focus) opener.focus();
    document.dispatchEvent(new CustomEvent("hw:checkout:closed", { detail: detail }));
  }

  function showDone(message) {
    state.done = true;
    var body = state.root.querySelector("[data-hw-co-body]");
    body.innerHTML =
      '<div class="hw-co__done"><span class="hw-co__check">' + ICON_CHECK + "</span>" +
      "<p>" + esc(message) + "</p>" +
      '<button type="button" class="hw-co__pay" data-hw-co-close>' + esc(t("done")) + "</button></div>";
    var btn = body.querySelector("button");
    if (btn) btn.focus();
  }

  function returnUrl(kind, ref) {
    var url = new URL(window.location.href);
    url.hash = "";
    url.searchParams.set("hw_checkout", "return");
    url.searchParams.set("kind", kind);
    url.searchParams.set("ref", ref);
    return url.toString();
  }

  function errorText(err, json) {
    if (json && json.data && json.data.message) return json.data.message;
    if (err && err.message) return err.message;
    return t("error");
  }

  function pay() {
    if (!state || state.busy || state.done) return;
    var terms = state.root.querySelector("[data-hw-co-terms]");
    if (!terms || !terms.checked) {
      setMsg(t("termsRequired"));
      return;
    }
    var s = state;
    s.busy = true;
    setMsg("");
    refreshPay();
    s.elements
      .submit()
      .then(function (res) {
        if (res && res.error) throw res.error;
        var payload = { kind: s.kind, item: s.id, terms: "1" };
        if (s.kind === "premium") payload.interval = s.interval || "month";
        if (s.extra && typeof s.extra === "object") {
          Object.keys(s.extra).forEach(function (k) {
            payload[k] = s.extra[k];
          });
        }
        return post("hw_checkout_create", payload);
      })
      .then(function (json) {
        if (!json || !json.success || !json.data || !json.data.client_secret) {
          throw new Error(errorText(null, json));
        }
        s.ref = json.data.ref;
        return stripe.confirmPayment({
          elements: s.elements,
          clientSecret: json.data.client_secret,
          confirmParams: { return_url: returnUrl(s.kind, s.ref) },
          redirect: "if_required",
        });
      })
      .then(function (res) {
        if (res && res.error) throw res.error;
        return post("hw_checkout_confirm", { kind: s.kind, ref: s.ref });
      })
      .then(function (json) {
        if (!json || !json.success) throw new Error(errorText(null, json));
        if (state !== s) return;
        s.busy = false;
        showDone((json.data && json.data.message) || "");
        var detail = { kind: s.kind, id: s.id, data: json.data || {}, shortfall: s.minNeeded || 0 };
        document.dispatchEvent(new CustomEvent("hw:checkout:success", { detail: detail }));
        if (typeof s.onSuccess === "function") {
          try {
            s.onSuccess(detail);
          } catch (cbErr) {}
        }
      })
      .catch(function (err) {
        if (state !== s) return;
        s.busy = false;
        setMsg(errorText(err));
        refreshPay();
      });
  }

  function packPickerHtml(selectedPackId, minNeeded) {
    var packs = listEmberPacks();
    if (!packs.length) return "";
    var note = "";
    if (minNeeded > 0) {
      var tpl = t("shortfallNote") || "You need %s more Embers to continue. Pick a pack below — your action will resume automatically.";
      note = '<p class="hw-co__msg is-ok" style="margin:0 0 10px;color:var(--text)">' + esc(tpl.replace("%s", fmt(minNeeded))) + "</p>";
    }
    var pills = packs
      .map(function (p) {
        var active = p.pack_id === selectedPackId;
        var st =
          "flex:1;min-width:96px;padding:8px 10px;border-radius:var(--radius);border:1px solid " +
          (active ? "var(--cbtn)" : "var(--cline)") +
          ";background:" +
          (active ? "var(--control)" : "var(--well)") +
          ";color:var(--text);font:700 12px/1.2 var(--ui);cursor:pointer;text-align:center";
        return (
          '<button type="button" data-hw-co-pack="' + esc(p.pack_id) + '" style="' + st + '"' +
          (active ? ' aria-pressed="true"' : ' aria-pressed="false"') + ">" +
          esc(fmt(p.embers)) + " · " + esc(money(p.listed_cents)) + "</button>"
        );
      })
      .join("");
    return note + '<div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:10px" role="group" aria-label="' + esc(t("choosePack") || "Choose Ember pack") + '">' + pills + "</div>";
  }

  function open(kind, idOrOpts, opener, intervalOrOpts) {
    if (!available()) return false;
    var shortOpts = null;
    var id = idOrOpts;
    if (kind === "embers" && idOrOpts && typeof idOrOpts === "object") {
      shortOpts = idOrOpts;
      var chosen = shortOpts.packId ? cfg.items["embers:" + shortOpts.packId] : pickPackForShortfall(shortOpts.minNeeded);
      id = chosen ? chosen.pack_id : "";
      if (!intervalOrOpts && opener && typeof opener === "object" && !opener.nodeType) {
        intervalOrOpts = opener;
        opener = null;
      }
    }
    var opts = intervalOrOpts && typeof intervalOrOpts === "object" ? intervalOrOpts : shortOpts;
    var iv = (!opts && intervalOrOpts === "year") ? "year" : "month";
    var item = (opts && opts.item) || (kind === "premium" && cfg.items[kind + ":" + id + ":" + iv]) || cfg.items[kind + ":" + id];
    if (!item) return false;
    if (state) close();
    if (!stripe) stripe = window.Stripe(cfg.pk);

    var minNeeded = Number((shortOpts && shortOpts.minNeeded) || (opts && opts.minNeeded) || 0);
    var onSuccess = (shortOpts && shortOpts.onSuccess) || (opts && opts.onSuccess) || null;
    var picker = kind === "embers" && minNeeded > 0 ? packPickerHtml(id, minNeeded) : "";

    var terms =
      (kind === "premium" || kind === "author_membership")
        ? t(item.interval === "year" ? "planTermsYear" : "planTerms").replace("%s", money(item.total_cents))
        : t("emberTerms");
    var title = (kind === "premium" || kind === "author_membership" || kind === "author_tip" || kind === "arc_download")
      ? (item.title || t("buyEmbers"))
      : t("buyEmbers");
    var root = shell(
      title,
      picker +
        '<div class="hw-co__tray" data-hw-co-tray>' + trayHtml(kind, item) + "</div>" +
        '<div class="hw-co__pe" data-hw-co-pe></div>' +
        '<label class="hw-co__ack"><input type="checkbox" data-hw-co-terms><span>' + esc(terms) + "</span></label>" +
        '<button type="button" class="hw-co__pay" data-hw-co-pay disabled></button>' +
        '<p class="hw-co__msg" data-hw-co-msg role="alert" hidden></p>'
    );

    state = {
      root: root,
      kind: kind,
      id: id,
      interval: item.interval || iv,
      extra: opts && opts.extra ? opts.extra : null,
      item: item,
      minNeeded: minNeeded,
      onSuccess: onSuccess,
      busy: false,
      ready: false,
      complete: false,
      done: false,
      opener: opener || null,
    };
    document.addEventListener("keydown", onKey);

    state.elements = stripe.elements({
      mode: item.mode,
      amount: Number(item.total_cents),
      currency: "usd",
      appearance: appearance(),
      fonts: [{ cssSrc: FONT_CSS }],
    });
    state.payment = state.elements.create("payment", { layout: { type: "tabs" } });
    state.payment.mount(root.querySelector("[data-hw-co-pe]"));
    state.payment.on("ready", function () {
      if (!state) return;
      state.ready = true;
      refreshPay();
    });
    state.payment.on("change", function (ev) {
      if (!state) return;
      state.complete = !!ev.complete;
      refreshPay();
    });
    state.payment.on("loaderror", function () {
      setMsg(t("loadError"));
    });

    root.querySelectorAll("[data-hw-co-pack]").forEach(function (pBtn) {
      pBtn.addEventListener("click", function () {
        if (!state || state.busy || state.done) return;
        var nextId = pBtn.getAttribute("data-hw-co-pack");
        var nextItem = cfg.items["embers:" + nextId];
        if (!nextItem || nextId === state.id) return;
        state.id = nextId;
        state.item = nextItem;
        var tray = root.querySelector("[data-hw-co-tray]");
        if (tray) tray.innerHTML = trayHtml("embers", nextItem);
        root.querySelectorAll("[data-hw-co-pack]").forEach(function (b) {
          var isSel = b.getAttribute("data-hw-co-pack") === nextId;
          b.setAttribute("aria-pressed", isSel ? "true" : "false");
          b.style.borderColor = isSel ? "var(--cbtn)" : "var(--cline)";
          b.style.background = isSel ? "var(--control)" : "var(--well)";
        });
        try {
          state.elements.update({ amount: Number(nextItem.total_cents) });
        } catch (e) {}
        refreshPay();
      });
    });

    root.querySelector("[data-hw-co-terms]").addEventListener("change", function () {
      setMsg("");
      refreshPay();
    });
    root.querySelector("[data-hw-co-pay]").addEventListener("click", pay);
    refreshPay();
    var x = root.querySelector(".hw-co__x");
    if (x) x.focus();
    return true;
  }

  function openForShortfall(minNeeded, opener, opts) {
    var needed = Math.max(1, Number(minNeeded || 0));
    var options = opts && typeof opts === "object" ? opts : {};
    if (!available()) {
      if (options.fallbackUrl) {
        window.location.href = options.fallbackUrl;
      } else {
        window.location.href = "/wallet/#buy";
      }
      return false;
    }
    return open(
      "embers",
      {
        minNeeded: needed,
        packId: options.packId || "",
        onSuccess: options.onSuccess || null,
        reason: options.reason || "",
      },
      opener || null
    );
  }

  /* Return from a bank verification redirect (rare with cards; handled for safety). */
  function handleReturn() {
    var url;
    try {
      url = new URL(window.location.href);
    } catch (e) {
      return;
    }
    if (url.searchParams.get("hw_checkout") !== "return") return;
    var kind = url.searchParams.get("kind") || "";
    var ref = url.searchParams.get("ref") || "";
    ["hw_checkout", "kind", "ref", "payment_intent", "payment_intent_client_secret", "redirect_status"].forEach(function (k) {
      url.searchParams.delete(k);
    });
    if (window.history && history.replaceState) history.replaceState(null, "", url.toString());
    if (!kind || !ref) return;
    var title = kind === "premium" ? "" : t("buyEmbers");
    var root = shell(title, '<p class="hw-co__msg is-ok" data-hw-co-msg>' + esc(t("processing")) + "</p>");
    state = { root: root, kind: kind, id: "", item: {}, busy: true, done: false };
    document.addEventListener("keydown", onKey);
    post("hw_checkout_confirm", { kind: kind, ref: ref })
      .then(function (json) {
        if (!state) return;
        state.busy = false;
        if (json && json.success) {
          showDone((json.data && json.data.message) || "");
          document.dispatchEvent(new CustomEvent("hw:checkout:success", { detail: { kind: kind, id: "", data: json.data || {} } }));
        } else {
          setMsg(errorText(null, json));
        }
      })
      .catch(function () {
        if (!state) return;
        state.busy = false;
        setMsg(t("error"));
      });
  }

  window.HWCheckout = {
    open: open,
    openForShortfall: openForShortfall,
    pickPackForShortfall: pickPackForShortfall,
    available: available,
    close: close,
  };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", handleReturn);
  } else {
    handleReturn();
  }
})();
