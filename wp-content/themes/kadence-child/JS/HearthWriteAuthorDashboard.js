(function () {
  "use strict";

  function initStoriesPage(root) {
    var storiesRoot = root.querySelector("[data-hw-ad-stories]");
    if (!storiesRoot) return;

    var shelvesEl = storiesRoot.querySelector("[data-hw-ad-stories-shelves]");
    var cardPool = storiesRoot.querySelector("[data-hw-ad-stories-card-pool]");
    if (!shelvesEl || !cardPool) return;

    var searchInput = storiesRoot.querySelector("[data-hw-ad-stories-search]");
    var statusSelect = storiesRoot.querySelector("[data-hw-ad-stories-status]");
    var sortSelect = storiesRoot.querySelector("[data-hw-ad-stories-sort]");
    var emptyFilter = storiesRoot.querySelector("[data-hw-ad-stories-empty-filter]");

    function getInitialStoriesStatus() {
      var allowed = ["all", "published", "draft", "paused", "completed"];
      var fromData = storiesRoot.getAttribute("data-hw-ad-stories-initial-status") || "";
      if (fromData && allowed.indexOf(fromData) !== -1) {
        return fromData;
      }
      try {
        var params = new URLSearchParams(window.location.search);
        var fromQuery = params.get("hw_stories_status") || "";
        if (fromQuery && allowed.indexOf(fromQuery) !== -1) {
          return fromQuery;
        }
      } catch (e) {}
      return "all";
    }

    if (statusSelect) {
      statusSelect.value = getInitialStoriesStatus();
    }

    function collectCards() {
      return Array.prototype.slice.call(cardPool.querySelectorAll("[data-hw-ad-story-card]"));
    }

    var masterCards = collectCards();

    function getBooksPerShelf() {
      var w = window.innerWidth || 1200;
      // Phone: one swipeable shelf (all books in a single horizontal rail).
      if (w < 760) return 999;
      if (w < 1200) return 3;
      return 4;
    }

    function chunkCards(items, size) {
      var chunks = [];
      for (var i = 0; i < items.length; i += size) {
        chunks.push(items.slice(i, i + size));
      }
      return chunks;
    }

    function getSortValue(card, key) {
      if (key === "updated") return Number(card.getAttribute("data-updated")) || 0;
      if (key === "readers") return Number(card.getAttribute("data-readers")) || 0;
      if (key === "views") return Number(card.getAttribute("data-views")) || 0;
      if (key === "momentum") return Number(card.getAttribute("data-momentum")) || 0;
      if (key === "rating") return Number(card.getAttribute("data-rating")) || 0;
      if (key === "attention") return Number(card.getAttribute("data-attention")) || 0;
      return 0;
    }

    function createShelfRow(cards, shelfIndex) {
      var section = document.createElement("section");
      section.className = "hw-stories-shelf-row";
      section.setAttribute("data-hw-shelf-index", String(shelfIndex));

      var books = document.createElement("div");
      books.className = "hw-stories-shelf-books";

      cards.forEach(function (card) {
        card.hidden = false;
        books.appendChild(card);
      });

      var contact = document.createElement("div");
      contact.className = "hw-stories-shelf-contact";
      contact.setAttribute("aria-hidden", "true");

      var top = document.createElement("div");
      top.className = "hw-stories-shelf-top";
      top.setAttribute("aria-hidden", "true");

      var front = document.createElement("div");
      front.className = "hw-stories-shelf-front";
      front.setAttribute("aria-hidden", "true");

      var shadow = document.createElement("div");
      shadow.className = "hw-stories-shelf-shadow";
      shadow.setAttribute("aria-hidden", "true");

      section.appendChild(books);
      section.appendChild(contact);
      section.appendChild(top);
      section.appendChild(front);
      section.appendChild(shadow);
      return section;
    }

    function buildStoryShelves(cards, perRow) {
      var perShelf = perRow > 0 ? perRow : getBooksPerShelf();
      shelvesEl.innerHTML = "";
      chunkCards(cards, perShelf).forEach(function (chunk, shelfIndex) {
        shelvesEl.appendChild(createShelfRow(chunk, shelfIndex));
      });
    }

    function rebuildShelves(visible) {
      buildStoryShelves(visible, getBooksPerShelf());
    }

    function applyStoriesFilters() {
      if (!masterCards.length) return;

      var query = searchInput ? searchInput.value.trim().toLowerCase() : "";
      var status = statusSelect ? statusSelect.value : "all";
      var sort = sortSelect ? sortSelect.value : "updated";

      var visible = masterCards.filter(function (card) {
        var haystack = (card.getAttribute("data-search") || "") + " " + (card.textContent || "");
        var matchesSearch = !query || haystack.toLowerCase().indexOf(query) !== -1;
        var cardStatus = card.getAttribute("data-status") || "";
        var matchesStatus = status === "all" || cardStatus === status;
        return matchesSearch && matchesStatus;
      });

      visible.sort(function (a, b) {
        return getSortValue(b, sort) - getSortValue(a, sort);
      });

      masterCards.forEach(function (card) {
        card.hidden = true;
        cardPool.appendChild(card);
      });

      if (!visible.length) {
        shelvesEl.innerHTML = "";
        if (emptyFilter) emptyFilter.removeAttribute("hidden");
        return;
      }

      if (emptyFilter) emptyFilter.setAttribute("hidden", "");
      rebuildShelves(visible);
    }

    if (searchInput) searchInput.addEventListener("input", applyStoriesFilters);
    if (statusSelect) statusSelect.addEventListener("change", applyStoriesFilters);
    if (sortSelect) sortSelect.addEventListener("change", applyStoriesFilters);

    var resizeTimer;
    window.addEventListener("resize", function () {
      if (!masterCards.length) return;
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(applyStoriesFilters, 150);
    });

    applyStoriesFilters();
  }


  document.addEventListener("DOMContentLoaded", function () {
    var root = document.querySelector("[data-hw-author-dashboard]");
    if (!root) return;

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
  });
})();
