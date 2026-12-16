(function () {
  "use strict";

  var READER_SEL = ".hw-chapter-body, .hw-reader-content, [data-hw-reader-article]";
  var EDITABLE_SEL = "input, textarea, select, [contenteditable='true'], .hw-reader-discussion";

  function isInReader(target) {
    if (!target || !target.closest) {
      return false;
    }
    if (target.closest(EDITABLE_SEL)) {
      return false;
    }
    return !!target.closest(READER_SEL);
  }

  function hasReaderOnPage() {
    return !!document.querySelector(READER_SEL);
  }

  function isEditableActive() {
    var active = document.activeElement;
    return !!(active && active.closest && active.closest(EDITABLE_SEL));
  }

  // Block right-click context menu on chapter prose.
  document.addEventListener(
    "contextmenu",
    function (e) {
      if (isInReader(e.target)) {
        e.preventDefault();
      }
    },
    true
  );

  // Block drag-copy and selection start inside chapter prose.
  document.addEventListener(
    "dragstart",
    function (e) {
      if (isInReader(e.target)) {
        e.preventDefault();
      }
    },
    true
  );

  document.addEventListener(
    "selectstart",
    function (e) {
      if (isInReader(e.target)) {
        e.preventDefault();
      }
    },
    true
  );

  // Intercept copy/cut events on chapter prose and replace clipboard with attribution notice.
  ["copy", "cut"].forEach(function (evtName) {
    document.addEventListener(
      evtName,
      function (e) {
        if (!hasReaderOnPage() || isEditableActive()) {
          return;
        }
        var sel = window.getSelection ? window.getSelection() : null;
        var anchor = sel && sel.anchorNode ? (sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentElement) : e.target;
        if (isInReader(e.target) || isInReader(anchor)) {
          e.preventDefault();
          if (e.clipboardData && typeof e.clipboardData.setData === "function") {
            e.clipboardData.setData(
              "text/plain",
              "This story is protected on HearthWrite. Read it at: " + window.location.href
            );
          }
        }
      },
      true
    );
  });

  // Deter keyboard copy/select-all/save/print shortcuts while reading a chapter.
  document.addEventListener(
    "keydown",
    function (e) {
      if (!hasReaderOnPage() || isEditableActive()) {
        return;
      }
      if (!(e.ctrlKey || e.metaKey)) {
        return;
      }
      var k = (e.key || "").toLowerCase();
      if (k === "c" || k === "x" || k === "a" || k === "s" || k === "p" || k === "u") {
        e.preventDefault();
      }
    },
    true
  );
})();
