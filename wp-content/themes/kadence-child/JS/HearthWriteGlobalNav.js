(function () {
  "use strict";

  document.addEventListener("DOMContentLoaded", function () {
    var root = document.querySelector("[data-hw-global-nav]");
    if (!root) return;

    var cfg = window.HearthwriteGlobalNav || {};
    var accountWrap = root.querySelector(".hw-global-nav__account");
    var accountBtn = root.querySelector("[data-hw-nav-account-toggle]");
    var accountMenu = root.querySelector("[data-hw-nav-account-menu]");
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

    function closeAccount() {
      if (!accountMenu || !accountBtn) return;
      accountMenu.hidden = true;
      accountBtn.setAttribute("aria-expanded", "false");
      if (accountWrap) accountWrap.classList.remove("is-open");
      setBodyState("hw-nav-account-open", false);
    }

    function closeNavMenus(except) {
      root.querySelectorAll("[data-hw-nav-menu]").forEach(function (item) {
        if (except && item === except) return;
        var trigger = item.querySelector("[data-hw-nav-menu-trigger]");
        var panel = item.querySelector("[data-hw-nav-menu-panel]");
        item.classList.remove("is-open");
        if (panel) panel.hidden = true;
        if (trigger) trigger.setAttribute("aria-expanded", "false");
      });
    }

    function openNavMenu(item) {
      if (!item) return;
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
      accountMenu.hidden = false;
      accountBtn.setAttribute("aria-expanded", "true");
      if (accountWrap) accountWrap.classList.add("is-open");
      setBodyState("hw-nav-account-open", true);
      var first = accountMenu.querySelector("a, button");
      if (first) first.focus();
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

    function openSearch() {
      closeAccount();
      closeMobile();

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
      closeSearch(true);
      closeNavMenus();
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

    if (accountBtn && accountMenu) {
      accountBtn.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (accountMenu.hidden) openAccount();
        else closeAccount();
      });
    }

    root.querySelectorAll("[data-hw-nav-menu]").forEach(function (item) {
      var trigger = item.querySelector("[data-hw-nav-menu-trigger]");
      var panel = item.querySelector("[data-hw-nav-menu-panel]");
      var mode = item.getAttribute("data-hw-nav-menu-mode") || "link";
      var hoverTimer = null;

      if (!trigger || !panel) return;

      function clearHoverTimer() {
        if (hoverTimer) {
          clearTimeout(hoverTimer);
          hoverTimer = null;
        }
      }

      item.addEventListener("mouseenter", function () {
        if (isMobile()) return;
        clearHoverTimer();
        openNavMenu(item);
      });

      item.addEventListener("mouseleave", function () {
        if (isMobile()) return;
        clearHoverTimer();
        hoverTimer = setTimeout(function () {
          if (!item.contains(document.activeElement)) closeNavMenus();
        }, 180);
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

      if (!root.contains(e.target)) {
        closeAccount();
        closeMobile();
        closeNavMenus();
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
        closeNavMenus();
        closeAccount();
        closeMobile();
        return;
      }
      if (e.key !== "Tab" || !accountMenu || accountMenu.hidden) return;
      var focusable = accountMenu.querySelectorAll('a[href], button:not([disabled])');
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
