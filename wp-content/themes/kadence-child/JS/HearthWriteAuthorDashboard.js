(function () {
  "use strict";

  function initStoriesPage(root) {
    var storiesRoot = root.querySelector("[data-hw-ad-stories]");
    if (!storiesRoot) return;

    var listEl = storiesRoot.querySelector("[data-hw-stories-list]");
    var mount = storiesRoot.querySelector("[data-hw-studio-shelf]");
    var searchInput = root.querySelector("[data-hw-ad-stories-search]");
    var statusSelect = storiesRoot.querySelector("[data-hw-ad-stories-status]");
    var sortSelect = storiesRoot.querySelector("[data-hw-ad-stories-sort]");
    var emptyFilter = storiesRoot.querySelector("[data-hw-ad-stories-empty-filter]");
    var countEl = storiesRoot.querySelector("[data-hw-stories-count]");
    var rows = listEl ? Array.prototype.slice.call(listEl.querySelectorAll("[data-hw-ad-story-row]")) : [];

    function allowedStatus(value) {
      return ["all", "published", "draft", "paused", "completed"].indexOf(value) !== -1;
    }

    function initialStatus() {
      var fromData = storiesRoot.getAttribute("data-hw-ad-stories-initial-status") || "";
      if (allowedStatus(fromData)) return fromData;
      try {
        var fromQuery = new URLSearchParams(window.location.search).get("hw_stories_status") || "";
        if (allowedStatus(fromQuery)) return fromQuery;
      } catch (e) {}
      return "all";
    }

    if (statusSelect) statusSelect.value = initialStatus();

    function readView() {
      try {
        var fromQuery = new URLSearchParams(window.location.search).get("hw_stories_view") || "";
        if (fromQuery === "list" || fromQuery === "shelf") return fromQuery;
      } catch (e) {}
      try {
        var stored = localStorage.getItem("hw_stories_view") || "";
        if (stored === "list" || stored === "shelf") return stored;
      } catch (e2) {}
      if (window.matchMedia("(max-width: 720px), (max-height: 500px) and (max-width: 960px) and (hover: none)").matches) return null;
      return storiesRoot.getAttribute("data-hw-stories-view") === "list" ? "list" : "shelf";
    }

    function setView(mode, persist) {
      storiesRoot.setAttribute("data-hw-stories-view", mode);
      Array.prototype.forEach.call(storiesRoot.querySelectorAll("[data-hw-stories-mode]"), function (button) {
        var on = button.getAttribute("data-hw-stories-mode") === mode;
        button.classList.toggle("on", on);
        button.setAttribute("aria-pressed", on ? "true" : "false");
      });
      if (!persist) return;
      try {
        localStorage.setItem("hw_stories_view", mode);
      } catch (e) {}
      try {
        var url = new URL(window.location.href);
        if (mode === "list") url.searchParams.set("hw_stories_view", "list");
        else url.searchParams.delete("hw_stories_view");
        window.history.replaceState(null, "", url);
      } catch (e2) {}
    }

    function sortValue(row, key) {
      return Number(row.getAttribute("data-" + key)) || 0;
    }

    function applyStoriesPanels() {
      var split = storiesRoot.querySelector("[data-hw-stories-split]");
      if (!split) return;
      var status = statusSelect ? statusSelect.value : "all";
      if (!allowedStatus(status)) status = "all";
      var care = split.querySelector("[data-hw-stories-care]");
      var ready = split.querySelector("[data-hw-stories-ready]");
      var careVisible = 0;
      if (care) {
        Array.prototype.forEach.call(care.querySelectorAll("[data-hw-stories-care-row]"), function (row) {
          var rowStatus = row.getAttribute("data-status") || "";
          var show = status !== "draft" && (status === "all" || rowStatus === status);
          row.hidden = !show;
          if (show) careVisible += 1;
        });
        care.hidden = careVisible === 0;
        var careCount = care.querySelector("[data-hw-stories-care-count]");
        if (careCount) careCount.textContent = String(careVisible);
      }
      var readyShown = false;
      if (ready) {
        var readyStatus = ready.getAttribute("data-status") || "draft";
        readyShown = status === "all" || readyStatus === status;
        ready.hidden = !readyShown;
      }
      var careShown = !!(care && !care.hidden);
      split.hidden = !careShown && !readyShown;
    }

    function applyStoriesFilters() {
      applyStoriesPanels();
      if (!rows.length) return;
      var query = searchInput ? searchInput.value.trim().toLowerCase() : "";
      var status = statusSelect ? statusSelect.value : "all";
      var sort = sortSelect ? sortSelect.value : "updated";
      var visible = rows.filter(function (row) {
        var haystack = (row.getAttribute("data-search") || "") + " " + (row.textContent || "");
        var matchesSearch = !query || haystack.toLowerCase().indexOf(query) !== -1;
        var rowStatus = row.getAttribute("data-status") || "";
        return matchesSearch && (status === "all" || rowStatus === status);
      });
      visible.sort(function (a, b) {
        return sortValue(b, sort) - sortValue(a, sort);
      });
      rows.forEach(function (row) {
        row.hidden = true;
      });
      visible.forEach(function (row) {
        row.hidden = false;
        if (listEl) listEl.appendChild(row);
      });
      if (countEl) countEl.textContent = String(visible.length);
      if (emptyFilter) {
        if (visible.length) emptyFilter.setAttribute("hidden", "");
        else emptyFilter.removeAttribute("hidden");
      }
      storiesRoot.classList.toggle("is-filter-empty", !visible.length);
      if (mount) {
        var ids = visible.map(function (row) {
          return row.getAttribute("data-id");
        }).filter(Boolean);
        mount.setAttribute("data-hw-stories-order", ids.join(","));
        mount.dispatchEvent(new CustomEvent("hw-stories-filter"));
      }
    }

    Array.prototype.forEach.call(storiesRoot.querySelectorAll("[data-hw-stories-mode]"), function (button) {
      button.addEventListener("click", function () {
        var mode = button.getAttribute("data-hw-stories-mode");
        if (mode === "list" || mode === "shelf") setView(mode, true);
      });
    });
    if (searchInput) searchInput.addEventListener("input", applyStoriesFilters);
    if (statusSelect) statusSelect.addEventListener("change", applyStoriesFilters);
    if (sortSelect) sortSelect.addEventListener("change", applyStoriesFilters);

    var preferredView = readView();
    setView(preferredView || "list", preferredView !== null);
    applyStoriesFilters();
  }


  function initPromoKit(root) {
    var kit = root.querySelector("[data-hw-promo-kit]");
    if (!kit) return;
    var baseUrl = String(kit.getAttribute("data-story-url") || "");
    var srcSel = kit.querySelector("[data-hw-promo-source]");
    var copyLinkBtn = kit.querySelector("[data-hw-promo-copy-link]");
    var copySnipBtn = kit.querySelector("[data-hw-promo-copy-snippet]");

    function buildUrl() {
      var src = srcSel ? String(srcSel.value || "author_share") : "author_share";
      try {
        var u = new URL(baseUrl, window.location.origin);
        u.searchParams.set("utm_source", src);
        u.searchParams.set("utm_medium", "author_share");
        return u.toString();
      } catch (e) {
        return baseUrl;
      }
    }

    function copyText(text, btn, doneLabel) {
      if (!text) return;
      var prev = btn.textContent;
      var flash = function () {
        btn.textContent = doneLabel;
        window.setTimeout(function () {
          btn.textContent = prev;
        }, 2000);
      };
      if (navigator.clipboard && typeof navigator.clipboard.writeText === "function") {
        navigator.clipboard.writeText(text).then(flash).catch(function () {});
      } else {
        try {
          var ta = document.createElement("textarea");
          ta.value = text;
          document.body.appendChild(ta);
          ta.select();
          document.execCommand("copy");
          document.body.removeChild(ta);
          flash();
        } catch (e) {}
      }
    }

    if (copyLinkBtn) {
      copyLinkBtn.addEventListener("click", function () {
        copyText(buildUrl(), copyLinkBtn, "Link copied");
      });
    }
    if (copySnipBtn) {
      copySnipBtn.addEventListener("click", function () {
        var raw = String(copySnipBtn.getAttribute("data-snippet") || "");
        var tracked = buildUrl();
        var updated = raw.replace(/https?:\/\/\S+$/, tracked);
        copyText(updated, copySnipBtn, "Snippet copied");
      });
    }
  }

  document.addEventListener("DOMContentLoaded", function () {
    var root = document.querySelector("[data-hw-author-dashboard]");
    if (!root) return;

    if (window.matchMedia("(max-width: 720px), (max-height: 500px) and (max-width: 960px) and (hover: none)").matches) {
      var activeTab = root.querySelector(".hw-author-dash__nav [aria-current='page']");
      if (activeTab) {
        var rail = activeTab.closest("ul");
        var bounds = rail.getBoundingClientRect();
        var tabBounds = activeTab.getBoundingClientRect();
        if (tabBounds.right > bounds.right || tabBounds.left < bounds.left) {
          rail.scrollBy({ left: tabBounds.left - bounds.left });
        }
      }
    }

    var toggle = root.querySelector("[data-hw-author-dash-sidebar-toggle]");
    if (toggle) {
      toggle.addEventListener("click", function () {
        var open = root.classList.toggle("is-sidebar-open");
        toggle.setAttribute("aria-expanded", open ? "true" : "false");
      });

      document.addEventListener("click", function (e) {
        if (!root.classList.contains("is-sidebar-open")) return;
        if (root.contains(e.target)) return;
        root.classList.remove("is-sidebar-open");
        toggle.setAttribute("aria-expanded", "false");
      });
    }

    initStoriesPage(root);
    initPromoKit(root);
  });
})();
