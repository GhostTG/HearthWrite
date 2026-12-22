(function () {
  "use strict";

  function bindPasswordToggles() {
    var buttons = document.querySelectorAll("[data-hw-pass-toggle]");
    if (!buttons.length) return;
    buttons.forEach(function (btn) {
      if (btn.getAttribute("data-hw-bound") === "1") return;
      btn.setAttribute("data-hw-bound", "1");
      btn.addEventListener("click", function () {
        var wrap = btn.closest(".hw-auth__pass-wrap");
        var input = wrap ? wrap.querySelector("input") : null;
        if (!input) return;
        var reveal = input.type === "password";
        input.type = reveal ? "text" : "password";
        btn.classList.toggle("is-visible", reveal);
        btn.setAttribute("aria-pressed", reveal ? "true" : "false");
        btn.setAttribute("aria-label", reveal ? "Hide password" : "Show password");
        input.focus({ preventScroll: true });
      });
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", bindPasswordToggles);
  } else {
    bindPasswordToggles();
  }
})();
