/**
 * Story-page ad placement mock — inject labeled dummy cards.
 * Requires body.hw-story-ads-mock (PHP sets via ?hw_story_ads_mock=1).
 */
(function () {
  if (!document.body.classList.contains("hw-story-ads-mock")) return;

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
    wrap.setAttribute("aria-label", "Ad mock slot " + id);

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

  var root = document.querySelector(".hw-story-page");
  if (!root) return;

  var slots = [];

  // A1 / A2 — ultrawide flanks
  var flanks = document.createElement("div");
  flanks.className = "hw-ads-mock-flanks";
  flanks.setAttribute("aria-hidden", "false");
  flanks.innerHTML = '<div class="hw-ads-mock-flanks__left"></div><div class="hw-ads-mock-flanks__center"></div><div class="hw-ads-mock-flanks__right"></div>';
  document.body.appendChild(flanks);
  var left = flanks.querySelector(".hw-ads-mock-flanks__left");
  var right = flanks.querySelector(".hw-ads-mock-flanks__right");
  if (left) {
    left.appendChild(
      slot(
        "A1",
        "Left rail",
        "desktop wide only",
        card({
          variant: "rail",
          badge: "Sponsored",
          title: "Quiet study, warm light",
          excerpt: "Dummy skyscraper — stays outside the story column on ≥1680px.",
          cta: "Learn more",
          href: "#ads-mock-a1",
        }),
        "hw-ads-mock-slot--rail"
      )
    );
    slots.push(["A1", "Ultrawide left rail (outside content)"]);
  }
  if (right) {
    right.appendChild(
      slot(
        "A2",
        "Right rail",
        "desktop wide only",
        card({
          variant: "rail",
          badge: "Sponsored",
          title: "Another ember on the shelf",
          excerpt: "Paired flank — mirrors homepage stage ad gutters.",
          cta: "Explore",
          href: "#ads-mock-a2",
        }),
        "hw-ads-mock-slot--rail"
      )
    );
    slots.push(["A2", "Ultrawide right rail (outside content)"]);
  }

  // A3 — between progress and tabs
  var tabs = root.querySelector(".hw-tabs");
  if (
    insertBefore(
      tabs,
      slot(
        "A3",
        "Pre-tabs band",
        "low risk",
        card({
          variant: "strip",
          badge: "Sponsored",
          title: "Stories waiting by the hearth",
          excerpt: "Section break after hero progress — before the reader chooses a tab.",
          cta: "Browse",
          href: "#ads-mock-a3",
        }),
        "hw-ads-mock-slot--soft"
      )
    )
  ) {
    slots.push(["A3", "Between reader progress and tab nav"]);
  }

  // A4 — overview: after about-stats
  var aboutStats = root.querySelector('.hw-tab-panel[data-panel="overview"] .hw-about-stats');
  if (
    insertAfter(
      aboutStats,
      slot(
        "A4",
        "About mid-panel",
        "low risk",
        card({
          variant: "native",
          badge: "Sponsored",
          title: "A serial for late evenings",
          excerpt: "Native card between Author Notes metrics and Top Fans / Tags.",
          cta: "Open",
          href: "#ads-mock-a4",
        })
      )
    )
  ) {
    slots.push(["A4", "Overview — after metrics, before fans/tags"]);
  } else {
    var synopsis = root.querySelector('.hw-tab-panel[data-panel="overview"] .hw-synopsis-card .hw-content');
    if (
      insertAfter(
        synopsis,
        slot(
          "A4",
          "About mid-panel",
          "low risk",
          card({
            variant: "native",
            badge: "Sponsored",
            title: "A serial for late evenings",
            excerpt: "Native card inside About after author notes body.",
            cta: "Open",
            href: "#ads-mock-a4",
          })
        )
      )
    ) {
      slots.push(["A4", "Overview — after author notes body"]);
    }
  }

  // A5 — end of chapters list
  var chapterList =
    root.querySelector('.hw-tab-panel[data-panel="chapters"] .hw-chapter-list') ||
    root.querySelector('.hw-tab-panel[data-panel="chapters"] [data-hw-chapter-list]') ||
    root.querySelector('.hw-tab-panel[data-panel="chapters"] .hw-card');
  if (
    insertAfter(
      chapterList,
      slot(
        "A5",
        "Chapters footer",
        "low risk",
        card({
          variant: "strip",
          badge: "Sponsored",
          title: "Finished the TOC? Try a neighboring shelf",
          excerpt: "After the table of contents — never between chapter rows mid-scroll.",
          cta: "Discover",
          href: "#ads-mock-a5",
        })
      )
    )
  ) {
    slots.push(["A5", "Chapters — after TOC / chapter list"]);
  }

  // A6 — reviews in-feed (after featured or near list)
  var featured = root.querySelector(".hw-featured-reviews");
  var reviewList = root.querySelector('.hw-tab-panel[data-panel="reviews"] .hw-review-list');
  var reviewCards = reviewList ? reviewList.querySelectorAll(".hw-review-card, article") : [];
  if (featured && insertAfter(featured, slot("A6", "Reviews separator", "low risk", card({
    variant: "strip",
    badge: "Sponsored",
    title: "Readers also lingered here",
    excerpt: "Between featured carousel and the full review list.",
    cta: "See more",
    href: "#ads-mock-a6",
  })))) {
    slots.push(["A6", "Reviews — after featured carousel"]);
  } else if (reviewCards.length >= 2 && insertAfter(reviewCards[1], slot("A6", "Reviews in-feed", "medium", card({
    variant: "native",
    badge: "Sponsored",
    title: "A warm recommendation",
    excerpt: "Native insert after the 2nd review — same rhythm as discovery feeds.",
    cta: "Open",
    href: "#ads-mock-a6",
  }), "hw-ads-mock-slot--caution"))) {
    slots.push(["A6", "Reviews — after 2nd review card"]);
  } else if (
    appendIn(
      root.querySelector('.hw-tab-panel[data-panel="reviews"]'),
      slot(
        "A6",
        "Reviews panel",
        "low risk",
        card({
          variant: "native",
          badge: "Sponsored",
          title: "A warm recommendation",
          excerpt: "Fallback when the reviews list is empty — bottom of Reviews panel.",
          cta: "Open",
          href: "#ads-mock-a6",
        })
      )
    )
  ) {
    slots.push(["A6", "Reviews — panel footer (empty list fallback)"]);
  }

  // A7 — art gallery end
  var artPanel = root.querySelector('.hw-tab-panel[data-panel="art"]');
  var artGallery =
    (artPanel && artPanel.querySelector(".hw-story-art-gallery, .hw-art-gallery, [data-hw-art-gallery]")) ||
    artPanel;
  if (
    artGallery &&
    appendIn(
      artGallery === artPanel ? artPanel : artGallery.parentNode || artPanel,
      slot(
        "A7",
        "Art footer",
        "low risk",
        card({
          variant: "strip",
          badge: "Sponsored",
          title: "Commission a study piece",
          excerpt: "After browsing approved art — never covering lightbox media.",
          cta: "Browse",
          href: "#ads-mock-a7",
        })
      )
    )
  ) {
    slots.push(["A7", "Art — after gallery / panel end"]);
  }

  // A8 — community below topics
  var community =
    root.querySelector('.hw-tab-panel[data-panel="community"] .hw-community-host') ||
    root.querySelector('.hw-tab-panel[data-panel="community"]');
  if (
    appendIn(
      community,
      slot(
        "A8",
        "Community footer",
        "low risk",
        card({
          variant: "native",
          badge: "From Hearthwrite",
          title: "Join a neighboring hearth",
          excerpt: "Below story topics — secondary surface, not mid-composer.",
          cta: "Communities",
          href: "#ads-mock-a8",
        })
      )
    )
  ) {
    slots.push(["A8", "Community — below topics panel"]);
  }

  // A9 — under hero side rating card (narrower desktop)
  var sideCard = root.querySelector(".hw-hero-side .hw-side-card");
  if (
    insertAfter(
      sideCard,
      slot(
        "A9",
        "Hero side stack",
        "medium",
        card({
          variant: "native",
          badge: "Sponsored",
          title: "Short promo under ratings",
          excerpt: "Uses spare hero column space — keep well below CTAs.",
          cta: "View",
          href: "#ads-mock-a9",
        }),
        "hw-ads-mock-slot--caution"
      )
    )
  ) {
    slots.push(["A9", "Hero — under rating / recommend card"]);
  }

  // A10 — optional sticky anchor (caution)
  var anchor = slot(
    "A10",
    "Sticky anchor",
    "highest risk / optional",
    card({
      variant: "slim",
      badge: "Sponsored",
      title: "Dismissible footer strip — review carefully",
      excerpt: "Competes with mobile chrome; Premium should remove.",
      cta: "Dismiss",
      href: "#ads-mock-a10",
    }),
    "hw-ads-mock-slot--caution hw-ads-mock-anchor"
  );
  document.body.appendChild(anchor);
  slots.push(["A10", "Sticky footer anchor (optional / caution)"]);

  // Legend
  var legend = document.createElement("aside");
  legend.className = "hw-ads-mock-legend";
  legend.setAttribute("aria-label", "Story ad placement mock legend");
  var list = slots
    .map(function (row) {
      return "<li><strong>" + row[0] + "</strong> — " + row[1] + "</li>";
    })
    .join("");
  legend.innerHTML =
    '<div class="hw-ads-mock-legend__head">' +
    "<div><p class=\"hw-ads-mock-legend__title\">Story ad mock</p>" +
    "<p class=\"hw-ads-mock-legend__sub\">Non-intrusive candidates with dummy cards. QA only.</p></div>" +
    '<button type="button" class="hw-ads-mock-legend__close" aria-label="Hide legend">×</button>' +
    "</div><ol>" +
    list +
    "</ol>" +
    '<p class="hw-ads-mock-legend__note">Avoided on purpose: mid-paragraph notes, cover overlays, action-row CTAs, chapter mid-list, review compose modal, and lightbox art.</p>';
  document.body.appendChild(legend);
  legend.querySelector(".hw-ads-mock-legend__close").addEventListener("click", function () {
    document.body.classList.add("hw-ads-mock-legend-hidden");
  });
})();
