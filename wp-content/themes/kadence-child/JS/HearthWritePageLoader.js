(function () {
  "use strict";

  var loader = document.getElementById("hw-page-loader");
  if (!loader) {
    return;
  }

  var veilTimer = null;
  var kindleTimer = null;
  var roarTimer = null;
  var failsafeTimer = null;
  var hideTimer = null;

  function clearTimers() {
    if (veilTimer) {
      window.clearTimeout(veilTimer);
      veilTimer = null;
    }
    if (kindleTimer) {
      window.clearTimeout(kindleTimer);
      kindleTimer = null;
    }
    if (roarTimer) {
      window.clearTimeout(roarTimer);
      roarTimer = null;
    }
    if (failsafeTimer) {
      window.clearTimeout(failsafeTimer);
      failsafeTimer = null;
    }
    if (hideTimer) {
      window.clearTimeout(hideTimer);
      hideTimer = null;
    }
  }

  function setStage(stage) {
    loader.classList.remove("is-stage-spark", "is-stage-kindle", "is-stage-roar");
    if (stage) {
      loader.classList.add("is-stage-" + stage);
    }
  }

  function show(options) {
    var opts = options || {};
    var immediate = opts.immediate === true;
    var forcedStage = opts.stage || null;

    clearTimers();
    loader.classList.remove("is-finishing");
    loader.classList.add("is-bar-only");
    loader.setAttribute("aria-busy", "true");

    if (forcedStage) {
      setStage(forcedStage);
    } else {
      setStage("spark");
    }

    if (immediate) {
      loader.classList.add("is-active");
    } else {
      // Wait 110ms before raising the frosted veil so instant loads never flicker.
      veilTimer = window.setTimeout(function () {
        loader.classList.add("is-active");
      }, 110);
    }

    if (!forcedStage) {
      // Grow from a small ember -> kindling -> wild roaring flame as the page loads.
      kindleTimer = window.setTimeout(function () {
        setStage("kindle");
      }, 240);

      roarTimer = window.setTimeout(function () {
        setStage("roar");
      }, 620);
    }

    // Safety net: never leave the UI blocked if a navigation is cancelled or downloads a file.
    failsafeTimer = window.setTimeout(function () {
      hide();
    }, 4500);
  }

  function hide() {
    clearTimers();
    if (
      !loader.classList.contains("is-bar-only") &&
      !loader.classList.contains("is-active")
    ) {
      return;
    }
    // Brief surge to full wild flame right as the new page finishes loading.
    setStage("roar");
    loader.classList.add("is-finishing");
    loader.classList.remove("is-active");
    loader.setAttribute("aria-busy", "false");

    hideTimer = window.setTimeout(function () {
      loader.classList.remove("is-bar-only", "is-finishing", "is-stage-spark", "is-stage-kindle", "is-stage-roar");
    }, 240);
  }

  function isNavigableAnchor(anchor, event) {
    if (!anchor || !anchor.href) {
      return false;
    }
    if (event.defaultPrevented || event.button !== 0) {
      return false;
    }
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
      return false;
    }
    if (anchor.hasAttribute("download") || anchor.getAttribute("data-hw-no-loader") !== null) {
      return false;
    }
    var target = (anchor.getAttribute("target") || "").toLowerCase();
    if (target && target !== "_self") {
      return false;
    }

    var rawHref = anchor.getAttribute("href") || "";
    if (
      !rawHref ||
      rawHref.charAt(0) === "#" ||
      rawHref.indexOf("javascript:") === 0 ||
      rawHref.indexOf("mailto:") === 0 ||
      rawHref.indexOf("tel:") === 0
    ) {
      return false;
    }

    var url;
    try {
      url = new URL(anchor.href, window.location.href);
    } catch (e) {
      return false;
    }

    if (url.origin !== window.location.origin) {
      return false;
    }
    if (url.pathname === window.location.pathname && url.search === window.location.search) {
      return false;
    }
    if (url.pathname.indexOf("/wp-admin") !== -1 || url.pathname.indexOf("/wp-login") !== -1) {
      return false;
    }
    return true;
  }

  document.addEventListener(
    "click",
    function (event) {
      var target = event.target;
      if (!target || !target.closest) {
        return;
      }
      var anchor = target.closest("a[href]");
      if (!isNavigableAnchor(anchor, event)) {
        return;
      }
      show({ immediate: false });
    },
    false
  );

  window.addEventListener("pageshow", function () {
    hide();
  });

  window.addEventListener("load", function () {
    hide();
  });

  window.hwPageLoader = {
    show: show,
    hide: hide,
    setStage: setStage,
  };
})();
