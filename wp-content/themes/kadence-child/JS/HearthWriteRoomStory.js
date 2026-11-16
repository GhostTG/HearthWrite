(function () {
  "use strict";

  var root = document.querySelector(".hw-story-page--room[data-hw-story-root]");
  if (!root || document.documentElement.getAttribute("data-hw-room") !== "1") return;

  var reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches || document.documentElement.getAttribute("data-hw-fx") === "off";

  function scrollToId(id) {
    var el = document.getElementById(id);
    if (!el) return;
    el.scrollIntoView({ behavior: reduce ? "auto" : "smooth", block: "start" });
  }

  root.querySelectorAll("[data-hw-rs-jump]").forEach(function (link) {
    link.addEventListener("click", function (ev) {
      var id = "hw-rs-" + link.getAttribute("data-hw-rs-jump");
      if (!document.getElementById(id)) return;
      ev.preventDefault();
      scrollToId(id);
    });
  });

  var jumps = root.querySelectorAll("[data-hw-rs-jump]");
  var sections = [];
  jumps.forEach(function (link) {
    var el = document.getElementById("hw-rs-" + link.getAttribute("data-hw-rs-jump"));
    if (el) sections.push({ link: link, el: el });
  });
  if ("IntersectionObserver" in window && sections.length) {
    var current = sections[0].link;
    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        sections.forEach(function (item) {
          if (item.el === entry.target) current = item.link;
        });
        jumps.forEach(function (link) {
          var on = link === current;
          link.classList.toggle("is-on", on);
          if (on) link.setAttribute("aria-current", "true");
          else link.removeAttribute("aria-current");
        });
      });
    }, { rootMargin: "-20% 0px -60% 0px", threshold: 0 });
    sections.forEach(function (item) { observer.observe(item.el); });
  }

  var hashMap = { overview: "about", chapters: "contents", about: "about", contents: "contents", reviews: "reviews", stats: "stats", art: "art", community: "community" };
  var hash = (window.location.hash || "").replace(/^#/, "");
  if (hashMap[hash]) scrollToId("hw-rs-" + hashMap[hash]);

  /*
   * Segmented panes (data-hw-rs-seg / data-hw-rs-pane). Each set lives in its
   * own data-hw-rs-group (story tabs, Boost / Tip support) so one never
   * toggles the other. Pages without groups fall back to the whole root.
   */
  function groupOf(el) {
    return (el && el.closest("[data-hw-rs-group]")) || root;
  }

  function inGroup(el, group) {
    return group === root ? !el.closest("[data-hw-rs-group]") || !root.querySelector("[data-hw-rs-group]") : groupOf(el) === group;
  }

  function showPane(name, group) {
    group = group || root;
    group.querySelectorAll("[data-hw-rs-seg]").forEach(function (btn) {
      if (!inGroup(btn, group)) return;
      var on = btn.getAttribute("data-hw-rs-seg") === name;
      btn.classList.toggle("is-on", on);
      btn.setAttribute("aria-selected", on ? "true" : "false");
    });
    group.querySelectorAll("[data-hw-rs-pane]").forEach(function (pane) {
      if (!inGroup(pane, group)) return;
      var on = pane.getAttribute("data-hw-rs-pane") === name;
      pane.classList.toggle("is-on", on);
      if (on) pane.removeAttribute("hidden");
      else pane.setAttribute("hidden", "hidden");
    });
    if (group.getAttribute && group.getAttribute("data-hw-rs-group") === "story") {
      var shell = group.closest(".hw-rs");
      if (shell) shell.setAttribute("data-hw-rs-tab", name);
      root.dispatchEvent(new CustomEvent("hw-rs-tab", { detail: { name: name } }));
    }
  }
  window.HWRoomStory = Object.assign(window.HWRoomStory || {}, { showPane: showPane });

  root.addEventListener("click", function (ev) {
    var seg = ev.target.closest("[data-hw-rs-seg]");
    if (seg && root.contains(seg)) {
      showPane(seg.getAttribute("data-hw-rs-seg"), groupOf(seg));
      return;
    }
    var amt = ev.target.closest("[data-hw-rs-amt]");
    if (amt && root.contains(amt)) {
      var wrap = amt.parentElement;
      var value = amt.getAttribute("data-hw-rs-amt");
      wrap.querySelectorAll("[data-hw-rs-amt]").forEach(function (btn) {
        btn.classList.toggle("is-on", btn === amt);
      });
      wrap.classList.toggle("is-custom", value === "other");
      var form = wrap.parentElement.querySelector("form") || wrap.parentElement.querySelector(".hw-story-boost__form");
      var input = form ? form.querySelector('input[name="amount"]') : null;
      if (input && value !== "other") input.value = value;
      if (input && value === "other") input.focus();
      var send = form ? form.querySelector("[type=submit]") : null;
      if (send && value !== "other") {
        send.textContent = form.hasAttribute("data-hw-rs-tip-form") ? ("Send " + value + " Embers") : ("Add " + value + " to the hearth");
      }
      return;
    }
    var note = ev.target.closest(".hw-rs-note");
    if (note && ev.target.tagName !== "TEXTAREA") {
      var area = note.querySelector("textarea");
      if (area) area.hidden = !area.hidden;
    }
    var open = ev.target.closest("[data-hw-rs-open]");
    if (open && root.contains(open)) {
      showPane(open.getAttribute("data-hw-rs-open"), root.querySelector("[data-hw-rs-switch]") || root);
      root.classList.add("is-sheet");
      return;
    }
    if (ev.target.closest("[data-hw-rs-sheet-back]")) {
      root.classList.remove("is-sheet");
    }
  });

  var shareBtn = root.querySelector("[data-hw-rs-share]");
  if (shareBtn) {
    shareBtn.addEventListener("click", function () {
      var url = window.location.href;
      var title = (root.querySelector(".hw-rs-title") || {}).textContent || document.title;
      if (navigator.share) {
        navigator.share({ title: title.trim(), url: url }).catch(function () {});
        return;
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(function () {
          shareBtn.textContent = "Link copied";
          window.setTimeout(function () { shareBtn.textContent = "Share"; }, 1400);
        }).catch(function () {});
      }
    });
  }

  var tipForm = root.querySelector("[data-hw-rs-tip-form]");
  if (tipForm) {
    tipForm.addEventListener("submit", function (ev) {
      ev.preventDefault();
      var amount = (tipForm.querySelector('[name="amount"]') || {}).value || "0";
      var note = (tipForm.querySelector('[name="note"]') || {}).value || "";
      var body = new FormData();
      body.append("action", "hw_create_tip_checkout");
      body.append("nonce", root.getAttribute("data-hw-rs-nonce") || "");
      body.append("story_id", root.getAttribute("data-story-id") || "0");
      body.append("amount", amount);
      body.append("note", note);
      var msg = tipForm.querySelector("[data-hw-rs-tip-msg]");
      var submit = tipForm.querySelector("[type=submit]");
      if (submit) submit.disabled = true;
      fetch(root.getAttribute("data-hw-rs-ajax") || "/wp-admin/admin-ajax.php", {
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

  document.addEventListener("keydown", function (ev) {
    if (ev.key === "Escape") root.classList.remove("is-sheet");
  });

  function syncRail(rail) {
    var extra = rail.scrollHeight - rail.clientHeight > 2;
    var top = extra && rail.scrollTop > 2;
    var bottom = extra && rail.scrollTop + rail.clientHeight < rail.scrollHeight - 2;
    rail.classList.toggle("is-fade-top", top);
    rail.classList.toggle("is-fade-bottom", bottom);
  }

  var railMq = window.matchMedia("(min-width: 721px)");
  [root.querySelector(".hw-rs-left"), root.querySelector(".hw-rs-right")].forEach(function (rail) {
    if (!rail) return;
    var fitQueued = false;
    var fit = function () {
      fitQueued = false;
      if (!railMq.matches) { rail.style.removeProperty("--hw-rs-rail-max"); return; }
      var stickyTop = parseFloat(getComputedStyle(rail).top) || 0;
      var top = Math.max(rail.getBoundingClientRect().top, stickyTop);
      rail.style.setProperty("--hw-rs-rail-max", Math.max(160, Math.floor(window.innerHeight - top - 8)) + "px");
      syncRail(rail);
    };
    var queueFit = function () { if (!fitQueued) { fitQueued = true; window.requestAnimationFrame(fit); } };
    window.addEventListener("scroll", queueFit, { passive: true });
    window.addEventListener("resize", queueFit, { passive: true });
    window.addEventListener("load", queueFit);
    fit();
    var sync = function () { syncRail(rail); };
    rail.addEventListener("scroll", sync, { passive: true });
    if ("ResizeObserver" in window) {
      var observer = new ResizeObserver(sync);
      observer.observe(rail);
      Array.prototype.forEach.call(rail.children, function (child) { observer.observe(child); });
    }
    window.addEventListener("resize", sync, { passive: true });
    window.addEventListener("load", sync);
    sync();
  });

  if (!reduce && document.head) {
    var vt = document.createElement("style");
    vt.textContent = "@view-transition{navigation:auto}";
    document.head.appendChild(vt);
  }
})();
