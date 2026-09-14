/**
 * Chapter-reader ad placement mock — inject labeled dummy cards.
 * Requires body.hw-reader-ads-mock (PHP sets via ?hw_reader_ads_mock=1).
 * Re-applies post-chapter / transition slots when stream chapters append.
 */
(function () {
  if (!document.body.classList.contains("hw-reader-ads-mock")) return;

  function card(opts) {
    var variant = opts.variant || "native";
    var el = document.createElement(opts.href ? "a" : "div");
    el.className = "hw-ads-mock-card hw-ads-mock-card--" + variant;
    if (opts.href) el.href = opts.href;
    el.setAttribute("aria-label", "Dummy ad placeholder " + (opts.id || ""));

    var badge = document.createElement("span");
    badge.className = "hw-ads-mock-card__badge";
    badge.textContent = opts.badge || "Sponsored";
    el.appendChild(badge);

    if (variant !== "slim") {
      var media = document.createElement("span");
      media.className = "hw-ads-mock-card__media";
      media.setAttribute("aria-hidden", "true");
      el.appendChild(media);
    }

    var copy = document.createElement("div");
    copy.className = "hw-ads-mock-card__copy";
    var title = document.createElement("p");
    title.className = "hw-ads-mock-card__title";
    title.textContent = opts.title || "Dummy placement";
    copy.appendChild(title);
    if (opts.excerpt) {
      var ex = document.createElement("p");
      ex.className = "hw-ads-mock-card__excerpt";
      ex.textContent = opts.excerpt;
      copy.appendChild(ex);
    }
    el.appendChild(copy);

    if (opts.cta) {
      var cta = document.createElement("span");
      cta.className = "hw-ads-mock-card__cta";
      cta.textContent = opts.cta;
      el.appendChild(cta);
    }
    return el;
  }

  function slot(id, label, risk, cardEl, extraClass) {
    var wrap = document.createElement("aside");
    wrap.className = "hw-ads-mock-slot" + (extraClass ? " " + extraClass : "");
    wrap.setAttribute("data-hw-ads-slot", id);
    wrap.setAttribute("aria-label", "Ad mock slot " + id + (label ? ": " + label : ""));

    var tag = document.createElement("span");
    tag.className = "hw-ads-mock-slot__label";
    tag.innerHTML =
      "<span>" +
      id +
      "</span><span class=\"hw-ads-mock-slot__risk\">" +
      (risk || "low risk") +
      "</span>";
    wrap.appendChild(tag);
    wrap.appendChild(cardEl);
    return wrap;
  }

  function insertAfter(ref, node) {
    if (!ref || !ref.parentNode) return false;
    ref.parentNode.insertBefore(node, ref.nextSibling);
    return true;
  }

  function insertBefore(ref, node) {
    if (!ref || !ref.parentNode) return false;
    ref.parentNode.insertBefore(node, ref);
    return true;
  }

  function appendIn(parent, node) {
    if (!parent) return false;
    parent.appendChild(node);
    return true;
  }

  function hasSlot(scope, id) {
    if (!scope) return false;
    return !!scope.querySelector('[data-hw-ads-slot="' + id + '"]');
  }

  var root =
    document.querySelector(".hw-chapter-reader[data-hw-chapter-layout-v1]") ||
    document.querySelector(".hw-chapter-reader");
  if (!root) return;

  var legendRows = [];
  var legendReady = false;

  function note(id, desc) {
    if (legendReady) return;
    for (var i = 0; i < legendRows.length; i++) {
      if (legendRows[i][0] === id) return;
    }
    legendRows.push([id, desc]);
  }

  // R1 / R2 — ultrawide flanks (exploratory; shipped inventory currently disallows skyscrapers)
  if (!document.querySelector("body.hw-reader-ads-mock > .hw-ads-mock-flanks")) {
    var flanks = document.createElement("div");
    flanks.className = "hw-ads-mock-flanks";
    flanks.innerHTML =
      '<div class="hw-ads-mock-flanks__left"></div><div class="hw-ads-mock-flanks__center"></div><div class="hw-ads-mock-flanks__right"></div>';
    document.body.appendChild(flanks);
    var left = flanks.querySelector(".hw-ads-mock-flanks__left");
    var right = flanks.querySelector(".hw-ads-mock-flanks__right");
    if (left) {
      left.appendChild(
        slot(
          "R1",
          "Left rail",
          "caution · desktop wide",
          card({
            variant: "rail",
            badge: "Sponsored",
            title: "Outside the reading column",
            excerpt: "Ultrawide flank — never overlaps TOC or prose. Product docs currently disallow skyscrapers.",
            cta: "Learn more",
            href: "#ads-mock-r1",
            id: "R1",
          }),
          "hw-ads-mock-slot--rail hw-ads-mock-slot--caution"
        )
      );
      note("R1", "Ultrawide left rail (outside reader shell)");
    }
    if (right) {
      right.appendChild(
        slot(
          "R2",
          "Right rail",
          "caution · desktop wide",
          card({
            variant: "rail",
            badge: "Sponsored",
            title: "Paired outer flank",
            excerpt: "Mirrors left rail; stays clear of reading tools on ≥1680px.",
            cta: "Explore",
            href: "#ads-mock-r2",
            id: "R2",
          }),
          "hw-ads-mock-slot--rail hw-ads-mock-slot--caution"
        )
      );
      note("R2", "Ultrawide right rail (outside reader shell)");
    }
  }

  function decorateChapter(section) {
    if (!section || !section.getAttribute) return;
    if (!section.hasAttribute("data-hw-stream-chapter")) return;

    var chapterId = section.getAttribute("data-chapter-id") || "0";
    var article =
      section.querySelector("[data-hw-reader-article]") ||
      section.querySelector(".hw-chapter-body, .hw-reader-content");
    var discussion = section.querySelector("[data-reader-discussion], .hw-reader-discussion");
    var ornament = section.querySelector(".hw-chapter-main__ornament");
    var sentinel = section.querySelector("[data-hw-chapter-sentinel]");

    // R3 — after title ornament, before prose (pre-read; medium)
    if (ornament && !hasSlot(section, "R3")) {
      if (
        insertAfter(
          ornament,
          slot(
            "R3",
            "Pre-body",
            "medium",
            card({
              variant: "strip",
              badge: "Sponsored",
              title: "Before the first paragraph",
              excerpt: "Optional pause after chapter chrome — still before immersion begins.",
              cta: "Skip",
              href: "#ads-mock-r3",
              id: "R3",
            }),
            "hw-ads-mock-slot--caution"
          )
        )
      ) {
        note("R3", "After chapter ornament / before reading body");
      }
    }

    // R4 — post-chapter body (preferred)
    if (article && !section.querySelector('[data-hw-ads-slot="R4"]')) {
      var r4 = slot(
        "R4",
        "End of chapter",
        "preferred",
        card({
          variant: "native",
          badge: "Sponsored",
          title: "A quiet pause between pages",
          excerpt: "Post-chapter recommendation — after prose, before discussion. Monetization-preferred zone.",
          cta: "Discover",
          href: "#ads-mock-r4",
          id: "R4",
        }),
        "hw-ads-mock-slot--preferred"
      );
      if (discussion) {
        insertBefore(discussion, r4);
      } else if (sentinel) {
        insertBefore(sentinel, r4);
      } else {
        appendIn(section, r4);
      }
      note("R4", "After chapter body — before discussion (preferred)");
    }

    // R6 — after discussion (secondary post-chapter)
    if (discussion && !section.querySelector('[data-hw-ads-slot="R6"]')) {
      var r6 = slot(
        "R6",
        "After discussion",
        "low risk",
        card({
          variant: "strip",
          badge: "From Hearthwrite",
          title: "Readers also lingered nearby",
          excerpt: "Below the chapter conversation block — never inside the composer.",
          cta: "See more",
          href: "#ads-mock-r6",
          id: "R6",
        }),
        "hw-ads-mock-slot--soft"
      );
      if (sentinel) {
        insertBefore(sentinel, r6);
      } else {
        insertAfter(discussion, r6);
      }
      note("R6", "After discussion section / before stream sentinel");
    }

    void chapterId;
  }

  function decorateTransitions(stream) {
    if (!stream) return;
    var separators = stream.querySelectorAll(".hw-reader-chapter-separator");
    for (var i = 0; i < separators.length; i++) {
      var sep = separators[i];
      if (sep.nextElementSibling && sep.nextElementSibling.getAttribute("data-hw-ads-slot") === "R5") {
        continue;
      }
      var r5 = slot(
        "R5",
        "Chapter transition",
        "preferred",
        card({
          variant: "strip",
          badge: "Sponsored",
          title: "Between chapters",
          excerpt: "Natural stream boundary — monetization-preferred transition zone.",
          cta: "Continue",
          href: "#ads-mock-r5",
          id: "R5",
        }),
        "hw-ads-mock-slot--preferred"
      );
      insertAfter(sep, r5);
      note("R5", "Between streamed chapters (transition separator)");
    }
  }

  function decoratePageChrome() {
    var stream = root.querySelector("[data-hw-reader-stream]");
    var bottomNav = root.querySelector(".hw-reader-bottom-nav, .hw-chapter-bottom");
    var progress = root.querySelector("[data-hw-book-progress], .hw-reader-book-progress");

    // R7 — between stream / main and bottom nav
    if (bottomNav && !root.querySelector('[data-hw-ads-slot="R7"]')) {
      var r7 = slot(
        "R7",
        "Pre-footer nav",
        "low risk",
        card({
          variant: "strip",
          badge: "Sponsored",
          title: "Ready for the next ember?",
          excerpt: "Above Previous / Continue controls — end-of-session discovery without blocking CTAs.",
          cta: "Browse",
          href: "#ads-mock-r7",
          id: "R7",
        }),
        "hw-ads-mock-slot--soft"
      );
      if (bottomNav.classList.contains("hw-reader-bottom-nav")) {
        insertBefore(bottomNav, r7);
      } else if (bottomNav.parentNode && bottomNav.parentNode.classList.contains("hw-reader-bottom-nav")) {
        insertBefore(bottomNav.parentNode, r7);
      } else {
        insertBefore(bottomNav, r7);
      }
      note("R7", "Between reader stream and bottom chapter nav");
    }

    // R8 — tools panel under book progress (caution: near chrome)
    if (progress && !root.querySelector('[data-hw-ads-slot="R8"]')) {
      if (
        insertAfter(
          progress,
          slot(
            "R8",
            "Tools stack",
            "medium",
            card({
              variant: "native",
              badge: "Sponsored",
              title: "Compact rail promo",
              excerpt: "Under book progress in the tools column — keep away from typography controls.",
              cta: "View",
              href: "#ads-mock-r8",
              id: "R8",
            }),
            "hw-ads-mock-slot--caution"
          )
        )
      ) {
        note("R8", "Right tools — under book progress");
      }
    }

    // R9 — sticky footer caution
    if (!document.querySelector("body.hw-reader-ads-mock > .hw-ads-mock-anchor")) {
      var anchor = slot(
        "R9",
        "Sticky anchor",
        "highest risk / optional",
        card({
          variant: "slim",
          badge: "Sponsored",
          title: "Dismissible strip — competes with chapter nav",
          excerpt: "Premium should remove. Review carefully against bottom CTAs.",
          cta: "Dismiss",
          href: "#ads-mock-r9",
          id: "R9",
        }),
        "hw-ads-mock-slot--caution hw-ads-mock-anchor"
      );
      document.body.appendChild(anchor);
      note("R9", "Sticky footer anchor (optional / caution)");
    }

    void stream;
  }

  function decorateAll() {
    var stream = root.querySelector("[data-hw-reader-stream]");
    var sections = root.querySelectorAll("[data-hw-stream-chapter]");
    for (var i = 0; i < sections.length; i++) {
      decorateChapter(sections[i]);
    }
    decorateTransitions(stream);
    decoratePageChrome();
  }

  decorateAll();

  // Legend (once)
  var legend = document.createElement("aside");
  legend.className = "hw-ads-mock-legend";
  legend.setAttribute("aria-label", "Reader ad placement mock legend");
  var list = legendRows
    .map(function (row) {
      return "<li><strong>" + row[0] + "</strong> — " + row[1] + "</li>";
    })
    .join("");
  legend.innerHTML =
    '<div class="hw-ads-mock-legend__head">' +
    "<div><p class=\"hw-ads-mock-legend__title\">Reader ad mock</p>" +
    "<p class=\"hw-ads-mock-legend__sub\">Immersion-first candidates with dummy cards. QA only.</p></div>" +
    '<button type="button" class="hw-ads-mock-legend__close" aria-label="Hide legend">×</button>' +
    "</div><ol>" +
    list +
    "</ol>" +
    '<p class="hw-ads-mock-legend__note">Preferred (green): chapter transitions + post-chapter. Avoided on purpose: mid-paragraph prose, progress chrome, focus toolbar, discussion composer, like/CTA rows, and popups.</p>';
  document.body.appendChild(legend);
  legend.querySelector(".hw-ads-mock-legend__close").addEventListener("click", function () {
    document.body.classList.add("hw-ads-mock-legend-hidden");
  });
  legendReady = true;

  // When stream appends more chapters / separators, decorate newcomers
  var streamEl = root.querySelector("[data-hw-reader-stream]");
  if (streamEl && typeof MutationObserver !== "undefined") {
    var moTimer = 0;
    var mo = new MutationObserver(function (mutations) {
      var relevant = false;
      for (var m = 0; m < mutations.length; m++) {
        var nodes = mutations[m].addedNodes;
        for (var n = 0; n < nodes.length; n++) {
          var node = nodes[n];
          if (!node || node.nodeType !== 1) continue;
          if (node.classList && node.classList.contains("hw-ads-mock-slot")) continue;
          if (
            (node.hasAttribute && node.hasAttribute("data-hw-stream-chapter")) ||
            (node.classList && node.classList.contains("hw-reader-chapter-separator")) ||
            (node.querySelector &&
              (node.querySelector("[data-hw-stream-chapter]") ||
                node.querySelector(".hw-reader-chapter-separator")))
          ) {
            relevant = true;
            break;
          }
        }
        if (relevant) break;
      }
      if (!relevant) return;
      if (moTimer) window.clearTimeout(moTimer);
      moTimer = window.setTimeout(function () {
        decorateAll();
      }, 50);
    });
    mo.observe(streamEl, { childList: true, subtree: true });
  }
})();
