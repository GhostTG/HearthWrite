(function () {
  "use strict";

  var root = document.querySelector("[data-hw-story-root]");
  if (!root) return;

  /* Viewport-proportional cinematic zoom (matches shared cinematicViewport.ts). */
  function applyCinematicZoom() {
    var vw = window.innerWidth;
    var vh = window.innerHeight;
    if (vw >= 1560) {
      var byWidth = (vw - 112) / 1600;
      var byHeight = Math.max(0.95, (vh - 64) / 985);
      var z = Math.max(0.95, Math.min(1.55, Math.min(byWidth, byHeight)));
      root.style.setProperty("--cin-zoom", z.toFixed(4));
    } else if (vw > 1180 && vh < 960) {
      var z2 = Math.max(0.9, Math.min(1, (vh - 64) / 915));
      root.style.setProperty("--cin-zoom", z2.toFixed(4));
    } else {
      root.style.removeProperty("--cin-zoom");
    }
  }
  applyCinematicZoom();
  window.addEventListener("resize", applyCinematicZoom, { passive: true });

  /* Contents pager: shows PAGE_SIZE visible chapter rows at a time. The story
     script owns search/sort/volume visibility through the `hidden` attribute;
     this only toggles .is-paged-out, so the two never fight. */
  function initPager(pager, list) {
    var size = parseInt(pager.getAttribute("data-page-size"), 10) || 20;
    var page = 1;
    var queued = false;

    function visibleRows() {
      return Array.prototype.filter.call(list.querySelectorAll(".hw-chapter-item"), function (row) {
        return !row.closest("[hidden]");
      });
    }

    function pageList(pages) {
      var out = [];
      for (var i = 1; i <= pages; i += 1) {
        if (pages <= 7 || i === 1 || i === pages || Math.abs(i - page) <= 1) out.push(i);
        else if (out[out.length - 1] !== 0) out.push(0);
      }
      return out;
    }

    function button(label, target, opts) {
      var btn = document.createElement("button");
      btn.type = "button";
      btn.textContent = label;
      btn.setAttribute("data-page", String(target));
      if (opts && opts.on) {
        btn.classList.add("is-active");
        btn.setAttribute("aria-current", "page");
      }
      if (opts && opts.label) btn.setAttribute("aria-label", opts.label);
      if (opts && opts.disabled) btn.disabled = true;
      return btn;
    }

    function render(total, pages, start, end) {
      pager.textContent = "";
      if (pages <= 1) {
        pager.hidden = true;
        return;
      }
      pager.hidden = false;
      pager.appendChild(button("\u2039", page - 1, { disabled: page === 1, label: "Previous page" }));
      pageList(pages).forEach(function (n) {
        if (n === 0) {
          var gap = document.createElement("span");
          gap.className = "hw-story-pager__gap";
          gap.textContent = "\u2026";
          pager.appendChild(gap);
        } else {
          pager.appendChild(button(String(n), n, { on: n === page }));
        }
      });
      var range = document.createElement("span");
      range.className = "hw-story-pager__range";
      range.textContent = "Ch. " + (start + 1) + "\u2013" + Math.min(end, total) + " of " + total;
      pager.appendChild(range);
      pager.appendChild(button("\u203a", page + 1, { disabled: page === pages, label: "Next page" }));
    }

    function apply() {
      queued = false;
      var rows = visibleRows();
      var total = rows.length;
      var pages = Math.max(1, Math.ceil(total / size));
      if (page > pages) page = pages;
      var start = (page - 1) * size;
      var end = start + size;
      rows.forEach(function (row, i) {
        row.classList.toggle("is-paged-out", i < start || i >= end);
      });
      list.querySelectorAll("[data-hw-arc-group], [data-hw-volume-group]").forEach(function (group) {
        var shown = Array.prototype.some.call(group.querySelectorAll(".hw-chapter-item"), function (row) {
          return !row.hidden && !row.classList.contains("is-paged-out");
        });
        group.classList.toggle("is-paged-out", !shown && !group.hidden);
      });
      render(total, pages, start, end);
    }

    function queue() {
      if (queued) return;
      queued = true;
      window.requestAnimationFrame(apply);
    }

    pager.addEventListener("click", function (ev) {
      var btn = ev.target.closest("[data-page]");
      if (!btn || btn.disabled) return;
      page = parseInt(btn.getAttribute("data-page"), 10) || 1;
      apply();
      var head = root.querySelector(".hw-story-contents__head");
      if (head && head.getBoundingClientRect().top < 0) head.scrollIntoView({ block: "start" });
    });

    var search = root.querySelector("[data-hw-chapter-search]");
    if (search) {
      search.addEventListener("input", function () {
        page = 1;
        queue();
      });
    }
    root.addEventListener("click", function (ev) {
      if (ev.target.closest("[data-hw-action='set-chapter-sort']")) {
        page = 1;
        queue();
      }
    });

    if ("MutationObserver" in window) {
      new MutationObserver(queue).observe(list, { subtree: true, childList: true, attributes: true, attributeFilter: ["hidden"] });
    }
    apply();
  }

  var pager = root.querySelector("[data-hw-chapter-pager]");
  var chapterList = root.querySelector("[data-hw-chapter-list]");
  if (pager && chapterList) initPager(pager, chapterList);

  var shareBtn = root.querySelector("[data-hw-story-share]");
  if (shareBtn) {
    shareBtn.addEventListener("click", function () {
      var url = window.location.href.split("#")[0];
      var title = shareBtn.getAttribute("data-share-title") || document.title;
      var label = shareBtn.textContent;
      if (navigator.share) {
        navigator.share({ title: title, url: url }).catch(function () {});
        return;
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(function () {
          shareBtn.textContent = "Link copied";
          window.setTimeout(function () { shareBtn.textContent = label; }, 1400);
        }).catch(function () {});
      }
    });
  }

  var tipForm = root.querySelector("[data-hw-story-tip-form]");
  if (tipForm) {
    tipForm.addEventListener("submit", function (ev) {
      ev.preventDefault();
      var body = new FormData();
      body.append("action", "hw_create_tip_checkout");
      body.append("nonce", tipForm.getAttribute("data-nonce") || "");
      body.append("story_id", tipForm.getAttribute("data-story-id") || "0");
      body.append("amount", (tipForm.querySelector('[name="amount"]') || {}).value || "0");
      body.append("note", (tipForm.querySelector('[name="note"]') || {}).value || "");
      var msg = tipForm.querySelector("[data-hw-story-tip-msg]");
      var submit = tipForm.querySelector("[type=submit]");
      if (submit) submit.disabled = true;
      fetch(tipForm.getAttribute("data-ajax") || "/wp-admin/admin-ajax.php", {
        method: "POST",
        credentials: "same-origin",
        body: body
      }).then(function (res) { return res.json(); }).then(function (json) {
        var data = (json && json.data) || {};
        if (msg) {
          msg.hidden = false;
          msg.textContent = data.message || (json && json.success ? "Tip sent." : "Could not send the tip.");
        }
      }).catch(function () {
        if (msg) {
          msg.hidden = false;
          msg.textContent = "Could not send the tip.";
        }
      }).finally(function () {
        if (submit) submit.disabled = false;
      });
    });
  }

  /* Community tab: Active / New / Top reorders the existing topic rows. */
  var community = root.querySelector("[data-hw-story-community]");
  if (community) {
    var list = community.querySelector("[data-hw-community-list]");
    var sortBar = community.querySelector(".hw-story-community__sort");
    if (list && sortBar) {
      sortBar.addEventListener("click", function (ev) {
        var btn = ev.target.closest("[data-hw-community-sort]");
        if (!btn || !sortBar.contains(btn)) return;
        var mode = btn.getAttribute("data-hw-community-sort") || "active";
        var attr = mode === "new" ? "data-sort-new" : mode === "top" ? "data-sort-top" : "data-sort-active";
        var rows = Array.prototype.slice.call(list.children);
        rows.sort(function (a, b) {
          return (Number(b.getAttribute(attr)) || 0) - (Number(a.getAttribute(attr)) || 0);
        });
        rows.forEach(function (row) {
          list.appendChild(row);
        });
        sortBar.querySelectorAll("[data-hw-community-sort]").forEach(function (el) {
          var on = el === btn;
          el.classList.toggle("is-active", on);
          el.setAttribute("aria-pressed", on ? "true" : "false");
        });
      });
    }
  }
})();
