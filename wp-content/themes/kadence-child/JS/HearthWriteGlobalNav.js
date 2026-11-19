(function () {
  "use strict";

  document.addEventListener("DOMContentLoaded", function () {
    var root = document.querySelector("[data-hw-global-nav]");
    if (!root) return;
    /* Batch D: soft scroll-tracking header vignette (all resolutions) */
    (function setupHeaderVignette() {
      var header = root.closest(".hw-site-header") || root;
      if (!header || !header.style) return;
      var raf = 0;
      function paint() {
        raf = 0;
        var y = window.scrollY || window.pageYOffset || 0;
        var t = Math.max(0, Math.min(1, y / 96));
        /* Rest (scrollY=0): fully clear. Soften only as content scrolls under header. */
        document.body.classList.toggle("hw-nav-scrolled", y > 8);
        header.style.setProperty("--hw-header-vignette-opacity", String(t * 0.72));
        header.style.setProperty("--hw-header-vignette-extra", (t * 28).toFixed(1) + "px");
      }
      function onScroll() {
        if (raf) return;
        raf = window.requestAnimationFrame(paint);
      }
      paint();
      window.addEventListener("scroll", onScroll, { passive: true });
      window.addEventListener("resize", onScroll, { passive: true });
    })();

    /* WP admin bar: publish its live fixed height as --hw-admin-bar-live on <html>.
       It is fixed at 32px (46px at <=782px) but core makes it position:absolute
       below 600px, where it scrolls away; then the value drops to 0 as it leaves.
       Fixed reader bars use this so they never sit underneath it. */
    (function syncAdminBar() {
      var bar = document.getElementById("wpadminbar");
      if (!bar || !document.body.classList.contains("admin-bar")) return;
      var docEl = document.documentElement;
      var raf = 0;
      var last = "";
      function paint() {
        raf = 0;
        var cs = window.getComputedStyle(bar);
        var h = 0;
        if (cs.display !== "none") {
          var r = bar.getBoundingClientRect();
          h = cs.position === "fixed" ? r.bottom : Math.max(0, r.bottom);
        }
        var v = Math.max(0, Math.round(h)) + "px";
        if (v !== last) { last = v; docEl.style.setProperty("--hw-admin-bar-live", v); }
      }
      function onScroll() { if (!raf) raf = window.requestAnimationFrame(paint); }
      paint();
      window.addEventListener("scroll", onScroll, { passive: true });
      window.addEventListener("resize", onScroll, { passive: true });
    })();

    /* Hide the bar while scrolling down; bring it back on any scroll up.
       Uses `top`, not transform, so the fixed phone dock is never re-parented. */
    (function setupNavAutoHide() {
      var header = root.closest(".hw-site-header") || root;
      var body = document.body;
      if (!header || !body) return;
      var OPEN = /\bhw-nav-(menu|search|account|notif)-open\b/;
      var STEP = 6;
      var lastY = Math.max(0, window.scrollY || window.pageYOffset || 0);
      var raf = 0;
      function busy() {
        var active = document.activeElement;
        return OPEN.test(body.className) || (active && active !== body && header.contains(active) && active.matches(":focus-visible"));
      }
      /* The phone reader keeps its own fixed chrome (#121); the desktop reader hides this bar with its own. */
      function phoneReader() {
        return body.classList.contains("single-chapter") && !!window.matchMedia && window.matchMedia("(max-width: 720px)").matches;
      }
      function update() {
        raf = 0;
        var y = Math.max(0, window.scrollY || window.pageYOffset || 0);
        var delta = y - lastY;
        var h = header.offsetHeight || 64;
        header.style.setProperty("--hw-nav-tuck", h + 12 + "px");
        if (phoneReader()) {
          header.classList.remove("is-nav-floating", "is-nav-tucked", "is-nav-armed");
          lastY = y;
          syncBody();
          return;
        }
        if (y <= h) {
          header.classList.remove("is-nav-floating", "is-nav-tucked", "is-nav-armed");
          lastY = y;
          syncBody();
          return;
        }
        if (!header.classList.contains("is-nav-floating")) {
          /* Entering float while heading down: start tucked so nothing pops in. */
          header.classList.add("is-nav-tucked");
          header.classList.add("is-nav-floating");
          window.requestAnimationFrame(function () {
            if (header.classList.contains("is-nav-floating")) header.classList.add("is-nav-armed");
          });
        }
        if (busy() || delta <= -STEP) header.classList.remove("is-nav-tucked");
        else if (delta >= STEP) header.classList.add("is-nav-tucked");
        if (Math.abs(delta) >= STEP) lastY = y;
        syncBody();
      }
      /* Lets sticky bars that sit under the nav close the gap while it is tucked. */
      function syncBody() {
        body.classList.toggle("hw-nav-tucked", header.classList.contains("is-nav-tucked"));
      }
      function onScroll() {
        if (raf) return;
        raf = window.requestAnimationFrame(update);
      }
      update();
      window.addEventListener("scroll", onScroll, { passive: true });
      header.addEventListener("focusin", function () {
        header.classList.remove("is-nav-tucked");
        syncBody();
      });
    })();

    var cfg = window.HearthwriteGlobalNav || {};
    var themeMode = root.querySelector("[data-hw-theme-mode]");

    function cycleRoomLamp() {
      var html = document.documentElement;
      var order = ["auto", "day", "dusk", "night"];
      var names = { auto: "Auto", day: "Day", dusk: "Dusk", night: "Night" };
      var nextName = { auto: "Day", day: "Dusk", dusk: "Night", night: "Auto" };
      var current = themeMode.getAttribute("data-hw-room-time") || "auto";
      var idx = order.indexOf(current);
      if (idx < 0) idx = 0;
      var next = order[(idx + 1) % order.length];
      var previous = current;
      var pack = html.getAttribute("data-hw-theme") || "ember";

      function hourAttr(name, fallback) {
        var n = parseInt(themeMode.getAttribute(name), 10);
        return n === n ? n : fallback;
      }

      function resolve(pref) {
        if (pref === "day" || pref === "dusk" || pref === "night") return pref;
        var day = hourAttr("data-hw-day", 6);
        var dusk = hourAttr("data-hw-dusk", 17);
        var night = hourAttr("data-hw-night", 21);
        var hr = (new Date()).getHours();
        if (hr >= day && hr < dusk) return "day";
        if ((hr >= dusk && hr < night) || (day > 0 && hr === day - 1)) return "dusk";
        return "night";
      }

      function paint(pref) {
        var time = resolve(pref);
        var scheme = pack === "ember" && time === "day" ? "light" : "dark";
        var scene = themeMode.getAttribute("data-hw-scene") === "1";
        html.setAttribute("data-hw-theme", pack);
        html.setAttribute("data-hw-scheme", scheme);
        if (scene) html.setAttribute("data-hw-time", time);
        else html.removeAttribute("data-hw-time");
        if (scheme === "dark") {
          var ivory = document.getElementById("hw-ivory-hub-canvas");
          if (ivory && ivory.parentNode) ivory.parentNode.removeChild(ivory);
        }
        var name = names[pref] || "Auto";
        var label = "Lamp: " + name + ". Next is " + (nextName[pref] || "Day") + ".";
        themeMode.setAttribute("data-hw-room-time", pref);
        themeMode.setAttribute("data-hw-lamp-dark", scheme === "dark" ? "1" : "0");
        themeMode.setAttribute("aria-label", label);
        var sr = themeMode.querySelector("[data-hw-lamp-name]");
        if (sr) sr.textContent = name;
        var badge = themeMode.querySelector("[data-hw-lamp-badge]");
        if (badge) badge.hidden = pref !== "auto";
        var live = themeMode.parentElement ? themeMode.parentElement.querySelector("[data-hw-lamp-live]") : null;
        if (live) live.textContent = label;
        var radios = document.querySelectorAll("[data-hw-settings-appearance] [name='room_time']");
        radios.forEach(function (radio) {
          radio.checked = radio.value === pref;
        });
        if (
          window.HearthWriteChapterReader &&
          typeof window.HearthWriteChapterReader.setThemeFromSiteScheme === "function" &&
          document.querySelector(".hw-chapter-reader[data-hw-chapter-layout-v1]")
        ) {
          window.HearthWriteChapterReader.setThemeFromSiteScheme(scheme);
        }
      }

      function writeCookie(pref) {
        var path = themeMode.getAttribute("data-cookie-path") || "/";
        var secure = window.location.protocol === "https:" ? "; Secure" : "";
        document.cookie = "hw_room_time=" + pref + "; Path=" + path + "; Max-Age=31536000; SameSite=Lax" + secure;
      }

      function dropTimeQuery() {
        if (!window.history || !window.history.replaceState || !window.URL) return;
        var url = new URL(window.location.href);
        if (!url.searchParams.has("hw_room_time")) return;
        url.searchParams.delete("hw_room_time");
        window.history.replaceState(null, "", url.pathname + url.search + url.hash);
      }

      paint(next);
      dropTimeQuery();
      if (themeMode.getAttribute("data-auth") !== "user") {
        writeCookie(next);
        return;
      }
      themeMode.disabled = true;
      var fd = new FormData();
      fd.append("action", "hw_ui_theme_save");
      fd.append("nonce", cfg.nonce || "");
      fd.append("room_time", next);
      var ajaxUrl = cfg.ajaxUrl || "/wp-admin/admin-ajax.php";
      ajaxUrl += (ajaxUrl.indexOf("?") === -1 ? "?" : "&") + "hw_room=1";
      fetch(ajaxUrl, {
        method: "POST",
        credentials: "same-origin",
        body: fd
      })
        .then(function (r) { return r.json(); })
        .then(function (json) {
          themeMode.disabled = false;
          if (json && json.success && json.data && json.data.room_time) {
            if (json.data.theme && json.data.theme !== pack) {
              pack = json.data.theme;
              paint(json.data.room_time);
            } else if (json.data.room_time !== next) {
              paint(json.data.room_time);
            }
            return;
          }
          paint(previous);
        })
        .catch(function () {
          themeMode.disabled = false;
          paint(previous);
        });
    }

    if (themeMode) {
      themeMode.addEventListener("click", function () {
        if (themeMode.disabled) return;
        if (document.documentElement.getAttribute("data-hw-room") === "1") {
          cycleRoomLamp();
          return;
        }
        var html = document.documentElement;
        var pack = html.getAttribute("data-hw-theme") || "ember";
        if (pack === "cinder") pack = "ember";
        var currentScheme = html.getAttribute("data-hw-scheme") || (pack === "ember" ? "light" : "dark");
        var nextScheme = currentScheme === "dark" ? "light" : "dark";
        var previousScheme = currentScheme;
        function paint(scheme) {
          html.setAttribute("data-hw-theme", pack);
          html.setAttribute("data-hw-scheme", scheme);
          var dark = scheme === "dark";
          themeMode.setAttribute("aria-checked", dark ? "true" : "false");
          themeMode.setAttribute(
            "aria-label",
            dark ? "Dark mode on. Switch to light." : "Light mode on. Switch to dark."
          );
          var sr = themeMode.querySelector(".screen-reader-text");
          if (sr) sr.textContent = dark ? "Dark" : "Light";
          if (
            window.HearthWriteChapterReader &&
            typeof window.HearthWriteChapterReader.setThemeFromSiteScheme === "function" &&
            document.querySelector(".hw-chapter-reader[data-hw-chapter-layout-v1]")
          ) {
            window.HearthWriteChapterReader.setThemeFromSiteScheme(scheme);
          }
        }
        function guestCookie(scheme, clear) {
          var path = themeMode.getAttribute("data-cookie-path") || "/";
          var secure = window.location.protocol === "https:" ? "; Secure" : "";
          if (clear) {
            document.cookie = "hw_ui_theme_guest=; Path=" + path + "; Max-Age=0; SameSite=Lax" + secure;
            document.cookie = "hw_ui_scheme_guest=; Path=" + path + "; Max-Age=0; SameSite=Lax" + secure;
            return;
          }
          document.cookie = "hw_ui_theme_guest=" + pack + "; Path=" + path + "; Max-Age=31536000; SameSite=Lax" + secure;
          document.cookie = "hw_ui_scheme_guest=" + scheme + "; Path=" + path + "; Max-Age=31536000; SameSite=Lax" + secure;
        }
        function dropThemeQuery() {
          if (!window.history || !window.history.replaceState || !window.URL) return;
          var url = new URL(window.location.href);
          if (!url.searchParams.has("hw_theme")) return;
          url.searchParams.delete("hw_theme");
          window.history.replaceState(null, "", url.pathname + url.search + url.hash);
        }
        paint(nextScheme);
        dropThemeQuery();
        if (themeMode.getAttribute("data-auth") !== "user") {
          guestCookie(nextScheme, false);
          return;
        }
        guestCookie("", true);
        themeMode.disabled = true;
        var fd = new FormData();
        fd.append("action", "hw_ui_theme_save");
        fd.append("nonce", cfg.nonce || "");
        fd.append("theme", pack);
        fd.append("scheme", nextScheme);
        fetch(cfg.ajaxUrl || "/wp-admin/admin-ajax.php", {
          method: "POST",
          credentials: "same-origin",
          body: fd
        })
          .then(function (r) { return r.json(); })
          .then(function (json) {
            themeMode.disabled = false;
            if (json && json.success && json.data) {
              if (json.data.theme) {
                pack = json.data.theme === "cinder" ? "ember" : json.data.theme;
              }
              paint(json.data.scheme || nextScheme);
              return;
            }
            paint(previousScheme);
          })
          .catch(function () {
            themeMode.disabled = false;
            paint(previousScheme);
          });
      });
    }
    var accountWrap = root.querySelector(".hw-global-nav__account");
    var accountBtn = root.querySelector("[data-hw-nav-account-toggle]");
    var accountMenu = root.querySelector("[data-hw-nav-account-menu]");
    var notifWrap = root.querySelector(".hw-global-nav__notif-wrap");
    var notifBtn = root.querySelector("[data-hw-nav-notif-toggle]");
    var notifMenu = root.querySelector("[data-hw-nav-notif-menu]");
    var searchWrap = root.querySelector("[data-hw-nav-search-wrap]");
    var searchRight = root.querySelector(".hw-site-header__right");
    var searchMobileRow = root.querySelector("[data-hw-nav-search-mobile]");

    function desktopSearchForm() {
      if (searchWrap && searchWrap.matches("[data-hw-nav-search-inline]")) {
        return searchWrap;
      }
      return root.querySelector("[data-hw-nav-search-inline]");
    }

    function searchToggles() {
      return root.querySelectorAll("[data-hw-nav-search-toggle]");
    }
    var mobilePanel = root.querySelector("[data-hw-nav-mobile]");
    var menuToggle = root.querySelector("[data-hw-nav-menu-toggle]");
    var phoneMore = root.querySelector("[data-hw-phone-more]");
    var phoneMoreToggle = root.querySelector("[data-hw-phone-more-toggle]");

    function isPhone() {
      return window.matchMedia("(max-width: 720px)").matches;
    }

    var debounceTimer = null;
    var fetchController = null;
    var previewIndex = -1;
    var lastItems = [];

    function isMobile() {
      return window.matchMedia("(max-width: 1180px)").matches;
    }

    function activeInput() {
      if (isMobile() && searchMobileRow && !searchMobileRow.hidden) {
        return searchMobileRow.querySelector("[data-hw-nav-search-input]");
      }
      var desktop = desktopSearchForm();
      return desktop ? desktop.querySelector("[data-hw-nav-search-input]") : null;
    }

    function activePreview() {
      if (isMobile() && searchMobileRow && !searchMobileRow.hidden) {
        return searchMobileRow.querySelector("[data-hw-nav-search-preview]");
      }
      var desktop = desktopSearchForm();
      return desktop ? desktop.querySelector("[data-hw-nav-search-preview]") : null;
    }

    function setSearchExpanded(expanded) {
      var desktop = desktopSearchForm();
      if (desktop) desktop.classList.toggle("is-open", !!expanded);
      if (searchRight) searchRight.classList.toggle("is-search-open", !!expanded);
      searchToggles().forEach(function (btn) {
        btn.setAttribute("aria-expanded", expanded ? "true" : "false");
      });
    }

    function activeForm() {
      var input = activeInput();
      return input ? input.closest("form") : null;
    }

    function setBodyState(state, on) {
      document.body.classList.toggle(state, !!on);
    }

    function queryValue() {
      var input = activeInput();
      return input ? String(input.value || "").trim() : "";
    }

    function blurIfFocused(el) {
      if (el && document.activeElement === el) el.blur();
    }

    function closeAccount() {
      if (!accountMenu || !accountBtn) return;
      accountMenu.hidden = true;
      accountBtn.setAttribute("aria-expanded", "false");
      if (accountWrap) accountWrap.classList.remove("is-open");
      setBodyState("hw-nav-account-open", false);
      blurIfFocused(accountBtn);
    }

    function closeNotif() {
      if (!notifMenu || !notifBtn) return;
      notifMenu.hidden = true;
      notifBtn.setAttribute("aria-expanded", "false");
      if (notifWrap) notifWrap.classList.remove("is-open");
      setBodyState("hw-nav-notif-open", false);
      blurIfFocused(notifMenu);
      blurIfFocused(notifBtn);
    }

    function closeNavMenus(except) {
      clearNavMenuCloseTimer();
      root.querySelectorAll("[data-hw-nav-menu]").forEach(function (item) {
        if (except && item === except) return;
        var trigger = item.querySelector("[data-hw-nav-menu-trigger]");
        var panel = item.querySelector("[data-hw-nav-menu-panel]");
        item.classList.remove("is-open");
        if (panel) panel.hidden = true;
        if (trigger) {
          trigger.setAttribute("aria-expanded", "false");
          blurIfFocused(trigger);
        }
      });
    }

    var navMenuCloseTimer = null;

    function clearNavMenuCloseTimer() {
      if (navMenuCloseTimer) {
        clearTimeout(navMenuCloseTimer);
        navMenuCloseTimer = null;
      }
    }

    function isNavMenuTarget(node) {
      return node && node.closest && node.closest("[data-hw-nav-menu]");
    }

    function scheduleNavMenuClose() {
      clearNavMenuCloseTimer();
      navMenuCloseTimer = setTimeout(function () {
        navMenuCloseTimer = null;
        if (root.querySelector("[data-hw-nav-menu]:hover")) return;
        root.querySelectorAll("[data-hw-nav-menu]").forEach(function (item) {
          var panel = item.querySelector("[data-hw-nav-menu-panel]");
          var trigger = item.querySelector("[data-hw-nav-menu-trigger]");
          if (!panel || !trigger) return;
          if (panel.contains(document.activeElement)) return;
          blurIfFocused(trigger);
        });
        closeNavMenus();
      }, 180);
    }

    function openNavMenu(item) {
      if (!item) return;
      clearNavMenuCloseTimer();
      closeAccount();
      closeSearch(true);
      closeNavMenus(item);
      var trigger = item.querySelector("[data-hw-nav-menu-trigger]");
      var panel = item.querySelector("[data-hw-nav-menu-panel]");
      item.classList.add("is-open");
      if (panel) panel.hidden = false;
      if (trigger) trigger.setAttribute("aria-expanded", "true");
    }

    function toggleNavMenu(item) {
      if (!item) return;
      if (item.classList.contains("is-open")) closeNavMenus();
      else openNavMenu(item);
    }

    function openAccount() {
      if (!accountMenu || !accountBtn) return;
      closeSearch(true);
      closeMobile();
      closeNavMenus();
      closeNotif();
      closePhoneMore();
      accountMenu.hidden = false;
      accountBtn.setAttribute("aria-expanded", "true");
      if (accountWrap) accountWrap.classList.add("is-open");
      setBodyState("hw-nav-account-open", true);
      var first = accountMenu.querySelector("a, button");
      if (first) first.focus();
    }

    function openNotif() {
      if (!notifMenu || !notifBtn) return;
      closeSearch(true);
      closeMobile();
      closeNavMenus();
      closeAccount();
      closePhoneMore();
      notifMenu.hidden = false;
      notifBtn.setAttribute("aria-expanded", "true");
      if (notifWrap) notifWrap.classList.add("is-open");
      setBodyState("hw-nav-notif-open", true);
      /* Focus the panel itself — not the first notification row (looks “selected”). */
      if (!notifMenu.hasAttribute("tabindex")) {
        notifMenu.setAttribute("tabindex", "-1");
      }
      notifMenu.focus({ preventScroll: true });
    }

    function hidePreview(preview) {
      if (!preview) return;
      preview.hidden = true;
      preview.innerHTML = "";
      var input = activeInput();
      if (input) input.setAttribute("aria-expanded", "false");
      previewIndex = -1;
      lastItems = [];
    }

    function renderPreview(preview, payload) {
      if (!preview) return;
      var items = (payload && payload.items) ? payload.items : [];
      var query = (payload && payload.query) ? payload.query : queryValue();
      var viewAllUrl = (payload && payload.view_all_url) ? payload.view_all_url : "";

      preview.innerHTML = "";
      lastItems = items;
      previewIndex = -1;

      if (!query || query.length < (cfg.minQueryLength || 2)) {
        preview.hidden = true;
        return;
      }

      if (items.length === 0) {
        preview.innerHTML =
          '<div class="hw-global-nav__search-status" role="status">' +
          escapeHtml(cfg.i18n && cfg.i18n.noResults ? cfg.i18n.noResults : "No stories found.") +
          "</div>";
        preview.hidden = false;
        return;
      }

      var html = '<ul class="hw-global-nav__search-results" role="presentation">';
      items.forEach(function (item, idx) {
        html += '<li role="presentation">';
        html += '<a class="hw-global-nav__search-result" href="' + escapeAttr(item.url) + '" role="option" data-hw-search-result data-index="' + idx + '">';
        html += '<span class="hw-global-nav__search-result-cover">';
        if (item.cover) {
          html += '<img src="' + escapeAttr(item.cover) + '" alt="" loading="lazy" />';
        }
        html += "</span>";
        html += '<span class="hw-global-nav__search-result-body">';
        html += '<span class="hw-global-nav__search-result-title">' + escapeHtml(item.title) + "</span>";
        html += '<span class="hw-global-nav__search-result-meta">';
        if (item.author) html += '<span class="hw-global-nav__search-result-author">' + escapeHtml(item.author) + "</span>";
        if (item.rating > 0) html += '<span class="hw-global-nav__search-result-rating">★ ' + escapeHtml(String(Number(item.rating).toFixed(1))) + "</span>";
        if (item.chapters > 0) html += '<span class="hw-global-nav__search-result-chapters">' + escapeHtml(String(item.chapters)) + " ch</span>";
        html += "</span>";
        if (item.tags && item.tags.length) {
          html += '<span class="hw-global-nav__search-result-tags">';
          item.tags.forEach(function (tag) {
            html += '<span class="hw-global-nav__search-tag">' + escapeHtml(tag) + "</span>";
          });
          html += "</span>";
        }
        if (item.excerpt) {
          html += '<span class="hw-global-nav__search-result-excerpt">' + escapeHtml(item.excerpt) + "</span>";
        }
        html += "</span>";
        html += "</a>";
        html += "</li>";
      });
      html += "</ul>";

      if (viewAllUrl) {
        var viewAllLabel = (cfg.i18n && cfg.i18n.viewAll ? cfg.i18n.viewAll : 'View all results for "%s"').replace("%s", query);
        html += '<a class="hw-global-nav__search-view-all" href="' + escapeAttr(viewAllUrl) + '">' + escapeHtml(viewAllLabel) + "</a>";
      }

      preview.innerHTML = html;
      preview.hidden = false;
      var input = activeInput();
      if (input) input.setAttribute("aria-expanded", "true");
    }

    function setPreviewLoading(preview) {
      if (!preview) return;
      preview.innerHTML =
        '<div class="hw-global-nav__search-status" role="status">' +
        escapeHtml(cfg.i18n && cfg.i18n.searching ? cfg.i18n.searching : "Searching…") +
        "</div>";
      preview.hidden = false;
    }

    function fetchPreview(query) {
      var preview = activePreview();
      if (!preview || !cfg.ajaxUrl) return;

      if (fetchController) fetchController.abort();
      fetchController = new AbortController();

      setPreviewLoading(preview);

      var body = new FormData();
      body.append("action", "hw_nav_search_preview");
      body.append("nonce", cfg.nonce || "");
      body.append("q", query);

      fetch(cfg.ajaxUrl, {
        method: "POST",
        credentials: "same-origin",
        body: body,
        signal: fetchController.signal
      })
        .then(function (res) {
          return res.json();
        })
        .then(function (json) {
          if (!json || !json.success) {
            hidePreview(preview);
            return;
          }
          renderPreview(preview, json.data || {});
        })
        .catch(function (err) {
          if (err && err.name === "AbortError") return;
          hidePreview(preview);
        });
    }

    function schedulePreview() {
      var query = queryValue();
      var preview = activePreview();
      if (!preview) return;

      clearTimeout(debounceTimer);
      if (query.length < (cfg.minQueryLength || 2)) {
        hidePreview(preview);
        return;
      }

      debounceTimer = setTimeout(function () {
        fetchPreview(query);
      }, cfg.debounceMs || 260);
    }

    function navigateFullSearch() {
      var query = queryValue();
      if (!query) return;
      var base = String(cfg.searchUrl || cfg.exploreUrl || "/").replace(/\/?$/, "/");
      window.location.href = base + "?q=" + encodeURIComponent(query);
    }

    function dismissSearch(clearQuery) {
      var desktop = desktopSearchForm();
      if (desktop) {
        hidePreview(desktop.querySelector("[data-hw-nav-search-preview]"));
        if (clearQuery) {
          var desktopInput = desktop.querySelector("[data-hw-nav-search-input]");
          if (desktopInput) desktopInput.value = "";
        }
        desktop.classList.remove("is-open");
      }
      if (searchRight) searchRight.classList.remove("is-search-open");
      if (searchMobileRow) {
        hidePreview(searchMobileRow.querySelector("[data-hw-nav-search-preview]"));
        if (clearQuery) {
          var mobileInput = searchMobileRow.querySelector("[data-hw-nav-search-input]");
          if (mobileInput) mobileInput.value = "";
        }
        searchMobileRow.hidden = true;
      }
      setSearchExpanded(false);
      setBodyState("hw-nav-search-open", false);
      root.classList.remove("is-search-open");
      searchToggles().forEach(blurIfFocused);
    }

    function closeSearch(force) {
      dismissSearch(!!force);
    }

    function isSearchOpen() {
      var desktop = desktopSearchForm();
      return (
        (desktop && desktop.classList.contains("is-open")) ||
        (searchMobileRow && !searchMobileRow.hidden)
      );
    }

    function isInsideSearch(target) {
      if (!target || !target.closest) return false;
      return !!target.closest(
        "[data-hw-nav-search-wrap], [data-hw-nav-search-mobile], .hw-nav-search, [data-hw-nav-search-toggle]"
      );
    }

    function closePhoneMore() {
      if (!phoneMore || !phoneMoreToggle) return;
      phoneMore.hidden = true;
      phoneMoreToggle.setAttribute("aria-expanded", "false");
      setBodyState("hw-phone-more-open", false);
    }

    function openPhoneMore() {
      if (!phoneMore || !phoneMoreToggle) return;
      closeAccount();
      closeNotif();
      closeSearch(true);
      closeMobile();
      closeNavMenus();
      phoneMore.hidden = false;
      phoneMoreToggle.setAttribute("aria-expanded", "true");
      setBodyState("hw-phone-more-open", true);
      var closeBtn = phoneMore.querySelector(".hw-phone-more__close");
      if (closeBtn) closeBtn.focus();
    }

    function openSearch() {
      closeAccount();
      closeNotif();
      closeMobile();
      closePhoneMore();

      if (isMobile()) {
        if (searchMobileRow) searchMobileRow.hidden = false;
      } else if (searchMobileRow) {
        searchMobileRow.hidden = true;
      }

      setSearchExpanded(true);
      setBodyState("hw-nav-search-open", true);
      root.classList.add("is-search-open");

      var input = activeInput();
      if (input) {
        input.focus();
        input.select();
      }
    }

    function closeMobile() {
      if (!mobilePanel || !menuToggle) return;
      mobilePanel.hidden = true;
      menuToggle.setAttribute("aria-expanded", "false");
      setBodyState("hw-nav-menu-open", false);
    }

    function openMobile() {
      if (!mobilePanel || !menuToggle) return;
      closeAccount();
      closeNotif();
      closeSearch(true);
      closeNavMenus();
      closePhoneMore();
      mobilePanel.hidden = false;
      menuToggle.setAttribute("aria-expanded", "true");
      setBodyState("hw-nav-menu-open", true);
      var closeBtn = mobilePanel.querySelector(".hw-global-nav__mobile-close");
      if (closeBtn) closeBtn.focus();
    }

    function closeAll() {
      closeAccount();
      dismissSearch(false);
      closeMobile();
      closeNavMenus();
      closePhoneMore();
    }

    function highlightPreviewItem(index) {
      var preview = activePreview();
      if (!preview) return;
      var links = preview.querySelectorAll("[data-hw-search-result]");
      links.forEach(function (el, i) {
        el.classList.toggle("is-highlighted", i === index);
      });
    }

    function escapeHtml(str) {
      return String(str)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;");
    }

    function escapeAttr(str) {
      return escapeHtml(str);
    }

    function preventMouseFocus(el) {
      if (!el || el.getAttribute("data-hw-skip-mouse-focus") === "1") return;
      el.setAttribute("data-hw-skip-mouse-focus", "1");
      el.addEventListener("mousedown", function (e) {
        if (e.button !== 0) return;
        e.preventDefault();
      });
    }

    root.querySelectorAll(
      "[data-hw-nav-menu-trigger], [data-hw-nav-search-toggle], [data-hw-nav-search-close], [data-hw-nav-account-toggle], [data-hw-nav-notif-toggle], [data-hw-nav-menu-toggle], .hw-global-nav__icon-btn"
    ).forEach(preventMouseFocus);

    if (accountBtn && accountMenu) {
      accountBtn.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (isPhone()) {
          var loginUrl = accountBtn.getAttribute("data-hw-phone-login");
          if (loginUrl) {
            window.location.href = loginUrl;
            return;
          }
        }
        if (accountMenu.hidden) openAccount();
        else closeAccount();
      });
    }


    /* Reader / Author switch in account menu */
    root.querySelectorAll("[data-hw-nav-mode]").forEach(function (btn) {
      btn.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        var mode = btn.getAttribute("data-hw-nav-mode");
        if (!mode || mode === "reader" || mode === "author") {
          /* ok */
        } else {
          return;
        }
        var wrap = root.querySelector("[data-hw-nav-mode-switch]");
        var current = wrap ? wrap.getAttribute("data-mode") : "";
        if (mode === current) return;
        var fd = new FormData();
        fd.append("action", "hw_profile_set_display_mode");
        fd.append("nonce", cfg.nonce || (window.HearthwriteCore && window.HearthwriteCore.nonce) || "");
        fd.append("mode", mode);
        btn.disabled = true;
        fetch(cfg.ajaxUrl || "/wp-admin/admin-ajax.php", {
          method: "POST",
          credentials: "same-origin",
          body: fd,
        })
          .then(function (r) { return r.json(); })
          .then(function (json) {
            btn.disabled = false;
            if (!json || !json.success) return;
            if (wrap) wrap.setAttribute("data-mode", mode);
            root.querySelectorAll("[data-hw-nav-mode]").forEach(function (b) {
              var on = b.getAttribute("data-hw-nav-mode") === mode;
              b.classList.toggle("is-active", on);
              b.setAttribute("aria-pressed", on ? "true" : "false");
            });
            var role = root.querySelector(".hw-global-nav__dropdown-role");
            if (role) role.textContent = mode === "author" ? "Author" : "Reader";
            if (document.querySelector("[data-hw-profile]")) {
              window.location.reload();
            }
          })
          .catch(function () { btn.disabled = false; });
      });
    });

    if (notifBtn && notifMenu) {
      notifBtn.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (notifMenu.hidden) openNotif();
        else closeNotif();
      });

      var notifMarkAll = notifMenu.querySelector("[data-hw-nav-notif-mark-all]");
      if (notifMarkAll) {
        notifMarkAll.addEventListener("click", function (e) {
          e.preventDefault();
          e.stopPropagation();
          if (notifMarkAll.disabled || notifMarkAll.getAttribute("aria-busy") === "true") return;
          notifMarkAll.setAttribute("aria-busy", "true");
          notifMarkAll.disabled = true;
          var originalLabel = notifMarkAll.textContent;
          notifMarkAll.textContent = "Marking…";
          var fd = new FormData();
          fd.append("action", "hw_notifications_mark_read");
          fd.append("nonce", cfg.nonce || (window.HearthwriteCore && window.HearthwriteCore.nonce) || "");
          fetch(cfg.ajaxUrl || "/wp-admin/admin-ajax.php", {
            method: "POST",
            credentials: "same-origin",
            body: fd,
          })
            .then(function (r) {
              return r.json();
            })
            .then(function (json) {
              if (!json || !json.success) {
                notifMarkAll.disabled = false;
                notifMarkAll.removeAttribute("aria-busy");
                notifMarkAll.textContent = originalLabel || "Mark all read";
                return;
              }
              notifMenu.querySelectorAll(".hw-global-nav__notif-item.is-unread").forEach(function (el) {
                el.classList.remove("is-unread");
              });
              var unreadLabel = notifMenu.querySelector("[data-hw-nav-notif-unread]");
              if (unreadLabel) unreadLabel.remove();
              notifMarkAll.disabled = true;
              notifMarkAll.removeAttribute("aria-busy");
              notifMarkAll.textContent = originalLabel || "Mark all read";
              var badge = notifBtn.querySelector(".hw-global-nav__badge");
              if (badge) badge.remove();
              var sr = notifBtn.querySelector(".screen-reader-text");
              if (sr) sr.remove();
              // Keep the React inbox in sync when marking from the nav.
              document.querySelectorAll(".hw-notifications-app__item.is-unread").forEach(function (el) {
                el.classList.remove("is-unread");
              });
              document.querySelectorAll(".hw-notifications-app__unread").forEach(function (el) {
                el.remove();
              });
              document.querySelectorAll(".hw-notifications-app__mark-all").forEach(function (el) {
                if (el instanceof HTMLElement) el.hidden = true;
              });
            })
            .catch(function () {
              notifMarkAll.disabled = false;
              notifMarkAll.removeAttribute("aria-busy");
              notifMarkAll.textContent = originalLabel || "Mark all read";
            });
        });
      }
    }

    root.querySelectorAll("[data-hw-nav-menu]").forEach(function (item) {
      var trigger = item.querySelector("[data-hw-nav-menu-trigger]");
      var panel = item.querySelector("[data-hw-nav-menu-panel]");
      var mode = item.getAttribute("data-hw-nav-menu-mode") || "link";

      if (!trigger || !panel) return;

      item.addEventListener("mouseenter", function () {
        if (isMobile()) return;
        clearNavMenuCloseTimer();
        openNavMenu(item);
      });

      item.addEventListener("mouseleave", function (e) {
        if (isMobile()) return;
        var related = e.relatedTarget;
        if (isNavMenuTarget(related)) return;
        scheduleNavMenuClose();
      });

      trigger.addEventListener("click", function (e) {
        if (mode === "toggle") {
          e.preventDefault();
          e.stopPropagation();
          toggleNavMenu(item);
          return;
        }
        // Discovery: allow navigation to Explore; still open menu for keyboard users via focus.
        if (isMobile()) return;
        openNavMenu(item);
      });

      trigger.addEventListener("keydown", function (e) {
        if (e.key === "ArrowDown" || e.key === "Enter" || e.key === " ") {
          if (mode === "toggle" || e.key === "ArrowDown") {
            e.preventDefault();
            openNavMenu(item);
            var first = panel.querySelector("a, button");
            if (first) first.focus();
          }
        }
      });
    });

    searchToggles().forEach(function (toggleBtn) {
      toggleBtn.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        closeNavMenus();
        closeAccount();
        closeNotif();
        if (!isSearchOpen()) openSearch();
        else dismissSearch(queryValue() === "");
      });
    });

    root.querySelectorAll("[data-hw-nav-search-close]").forEach(function (btn) {
      btn.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        closeSearch(true);
        var toggles = searchToggles();
        if (toggles.length) toggles[0].focus();
      });
    });

    root.querySelectorAll("[data-hw-nav-search-input]").forEach(function (input) {
      input.addEventListener("input", function () {
        schedulePreview();
      });
      input.addEventListener("keydown", function (e) {
        var preview = activePreview();
        var results = preview ? preview.querySelectorAll("[data-hw-search-result]") : [];

        if (e.key === "Escape") {
          e.preventDefault();
          dismissSearch(queryValue() === "");
          var toggles = searchToggles();
          if (toggles.length) toggles[0].focus();
          return;
        }

        if (e.key === "Enter") {
          if (previewIndex >= 0 && results[previewIndex]) {
            e.preventDefault();
            window.location.href = results[previewIndex].href;
            return;
          }
          e.preventDefault();
          navigateFullSearch();
          return;
        }

        if (e.key === "ArrowDown" && results.length) {
          e.preventDefault();
          previewIndex = Math.min(results.length - 1, previewIndex + 1);
          highlightPreviewItem(previewIndex);
          return;
        }

        if (e.key === "ArrowUp" && results.length) {
          e.preventDefault();
          previewIndex = Math.max(0, previewIndex - 1);
          highlightPreviewItem(previewIndex);
        }
      });
    });

    root.querySelectorAll("[data-hw-nav-search-form], [data-hw-nav-search-form-mobile]").forEach(function (form) {
      form.addEventListener("submit", function (e) {
        e.preventDefault();
        navigateFullSearch();
      });
    });

    if (menuToggle && mobilePanel) {
      menuToggle.addEventListener("click", function (e) {
        e.preventDefault();
        if (mobilePanel.hidden) openMobile();
        else closeMobile();
      });
    }

    if (phoneMoreToggle && phoneMore) {
      phoneMoreToggle.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (phoneMore.hidden) openPhoneMore();
        else closePhoneMore();
      });
    }

    root.querySelectorAll("[data-hw-phone-more-close]").forEach(function (el) {
      el.addEventListener("click", function (e) {
        e.preventDefault();
        closePhoneMore();
        if (phoneMoreToggle) phoneMoreToggle.focus();
      });
    });

    root.querySelectorAll("[data-hw-nav-mobile-close]").forEach(function (el) {
      el.addEventListener("click", function (e) {
        e.preventDefault();
        closeMobile();
        if (menuToggle) menuToggle.focus();
      });
    });

    document.addEventListener("click", function (e) {
      if (isSearchOpen() && !isInsideSearch(e.target)) {
        dismissSearch(false);
      }

      var menuItem = e.target.closest ? e.target.closest("[data-hw-nav-menu]") : null;
      if (!menuItem) {
        closeNavMenus();
      }

      if (accountWrap && !accountWrap.contains(e.target)) {
        closeAccount();
      }
      if (notifWrap && !notifWrap.contains(e.target)) {
        closeNotif();
      }

      if (phoneMore && !phoneMore.hidden && phoneMoreToggle && !phoneMore.contains(e.target) && e.target !== phoneMoreToggle && !phoneMoreToggle.contains(e.target)) {
        closePhoneMore();
      }

      if (!root.contains(e.target)) {
        closeAccount();
        closeNotif();
        closeMobile();
        closeNavMenus();
        closePhoneMore();
      }
    });

    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape") {
        if (isSearchOpen()) {
          dismissSearch(queryValue() === "");
          var toggles = searchToggles();
          if (toggles.length) toggles[0].focus();
          return;
        }
        if (notifMenu && !notifMenu.hidden) {
          closeNotif();
          if (notifBtn) notifBtn.focus();
          return;
        }
        if (phoneMore && !phoneMore.hidden) {
          closePhoneMore();
          if (phoneMoreToggle) phoneMoreToggle.focus();
          return;
        }
        closeNavMenus();
        closeAccount();
        closeNotif();
        closeMobile();
        closePhoneMore();
        return;
      }
      var trapMenu = null;
      var trapBtn = null;
      if (accountMenu && !accountMenu.hidden) {
        trapMenu = accountMenu;
        trapBtn = accountBtn;
      } else if (notifMenu && !notifMenu.hidden) {
        trapMenu = notifMenu;
        trapBtn = notifBtn;
      }
      if (e.key !== "Tab" || !trapMenu) return;
      var focusable = trapMenu.querySelectorAll('a[href], button:not([disabled])');
      if (!focusable.length) return;
      var first = focusable[0];
      var last = focusable[focusable.length - 1];
      if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        first.focus();
      }
    });
  });
})();
