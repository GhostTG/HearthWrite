(function () {
  "use strict";

  function postForm(ajaxUrl, fields) {
    var fd = new FormData();
    Object.keys(fields).forEach(function (k) {
      fd.append(k, String(fields[k]));
    });
    return fetch(ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body: fd,
    }).then(function (r) {
      return r.json().then(function (j) {
        if (!r.ok || !j.success) {
          throw new Error((j && j.data && j.data.message) || "Request failed.");
        }
        return j.data || {};
      });
    });
  }

  function initials(name) {
    var parts = String(name || "BR").trim().split(/\s+/);
    return ((parts[0] || "B")[0] + (parts[1] ? parts[1][0] : "")).toUpperCase();
  }

  function esc(str) {
    return String(str || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  /* ── 1. Beta Preview Page ────────────────────────────────────────── */
  var boot = window.HearthwriteBetaPreview;
  var root = document.querySelector("[data-hw-beta-root]");
  if (boot && root) {
    var bodyEl = root.querySelector("[data-hw-beta-body]");
    var listEl = root.querySelector("[data-hw-beta-notes-list]");
    var openCountEl = root.querySelector("[data-hw-beta-open-count]");
    var filterBtns = root.querySelectorAll("[data-hw-beta-filter]");
    var notes = Array.isArray(boot.notes) ? boot.notes.slice() : [];
    var activeFilter = "all";
    var openPopover = null;
    var activeParaEl = null;

    var chSelect = document.querySelector("[data-hw-beta-ch-select]");
    if (chSelect) {
      chSelect.addEventListener("change", function () {
        var u = new URL(window.location.href);
        u.searchParams.set("chapter_id", chSelect.value);
        window.location.href = u.toString();
      });
    }

    var fontBtn = document.querySelector("[data-hw-beta-font]");
    var sizes = [16, 18, 20];
    var sizeIdx = 1;
    if (fontBtn && bodyEl) {
      fontBtn.addEventListener("click", function () {
        sizeIdx = (sizeIdx + 1) % sizes.length;
        bodyEl.style.setProperty("--hw-beta-size", sizes[sizeIdx] + "px");
      });
    }

    var themeBtn = document.querySelector("[data-hw-beta-theme]");
    if (themeBtn) {
      themeBtn.addEventListener("click", function () {
        var cur = document.documentElement.getAttribute("data-hw-theme") || "dark";
        document.documentElement.setAttribute("data-hw-theme", cur === "dark" ? "light" : "dark");
      });
    }

    function syncBadges() {
      if (!bodyEl) return;
      var counts = {};
      notes.forEach(function (n) {
        if (n.paragraph_index > 0) {
          counts[n.paragraph_index] = (counts[n.paragraph_index] || 0) + 1;
        }
      });
      bodyEl.querySelectorAll("p[data-hw-beta-para]").forEach(function (p) {
        var idx = Number(p.getAttribute("data-hw-beta-para"));
        var existing = p.querySelector(".hw-beta-para-badge");
        if (counts[idx]) {
          if (!existing) {
            existing = document.createElement("span");
            existing.className = "hw-beta-para-badge";
            p.appendChild(existing);
          }
          existing.textContent = String(counts[idx]);
        } else if (existing) {
          existing.remove();
        }
      });
    }

    function renderNotes() {
      var openN = notes.filter(function (n) { return n.status === "open"; }).length;
      var resolvedN = notes.length - openN;
      if (openCountEl) openCountEl.textContent = openN + " open";
      filterBtns.forEach(function (btn) {
        var kind = btn.getAttribute("data-hw-beta-filter");
        var on = kind === activeFilter;
        btn.classList.toggle("is-on", on);
        btn.setAttribute("aria-selected", on ? "true" : "false");
        if (kind === "all") btn.textContent = "All (" + notes.length + ")";
        if (kind === "open") btn.textContent = "Open (" + openN + ")";
        if (kind === "resolved") btn.textContent = "Resolved (" + resolvedN + ")";
      });

      var visible = notes.filter(function (n) {
        if (activeFilter === "open") return n.status === "open";
        if (activeFilter === "resolved") return n.status === "resolved";
        return true;
      });
      if (!listEl) return;
      if (!visible.length) {
        listEl.innerHTML = '<p class="hw-beta-empty">No notes yet.</p>';
        syncBadges();
        return;
      }
      listEl.innerHTML = visible
        .map(function (n) {
          var isRes = n.status === "resolved";
          var para = n.paragraph_index > 0 ? '<span class="hw-beta-note__para">¶ ' + n.paragraph_index + "</span>" : "";
          var quote = n.paragraph_quote ? '<p class="hw-beta-note__quote">“' + esc(n.paragraph_quote) + '”</p>' : "";
          var resolveBtn = boot.canResolve
            ? '<button type="button" class="hw-beta-resolve-btn' + (isRes ? " is-done" : "") + '" data-hw-resolve="' + n.id + '" data-next="' + (isRes ? "open" : "resolved") + '">' + (isRes ? "✓ Resolved" : "✓ Resolve") + "</button>"
            : isRes
              ? '<span class="hw-beta-resolve-btn is-done">✓ Resolved</span>'
              : "";
          return (
            '<article class="hw-beta-note' + (isRes ? " is-resolved" : "") + '">' +
              '<div class="hw-beta-note__top">' +
                '<span class="hw-beta-note__who"><span class="hw-beta-avatar">' + esc(initials(n.reviewer_name)) + "</span><strong>" + esc(n.reviewer_name) + "</strong></span>" +
                para +
              "</div>" +
              quote +
              '<p class="hw-beta-note__text">' + esc(n.note_text) + "</p>" +
              '<div class="hw-beta-note__foot"><span>' + esc((n.created_at || "").slice(0, 16)) + "</span>" + resolveBtn + "</div>" +
            "</article>"
          );
        })
        .join("");

      listEl.querySelectorAll("[data-hw-resolve]").forEach(function (btn) {
        btn.addEventListener("click", function () {
          var noteId = btn.getAttribute("data-hw-resolve");
          var next = btn.getAttribute("data-next") || "resolved";
          btn.disabled = true;
          postForm(boot.ajaxUrl, {
            action: "hw_beta_note_resolve",
            nonce: boot.storyNonce,
            note_id: noteId,
            status: next,
          })
            .then(function (res) {
              notes = notes.map(function (n) {
                return String(n.id) === String(noteId) ? Object.assign({}, n, { status: res.status }) : n;
              });
              renderNotes();
            })
            .catch(function () {
              btn.disabled = false;
            });
        });
      });
      syncBadges();
    }

    filterBtns.forEach(function (btn) {
      btn.addEventListener("click", function () {
        activeFilter = btn.getAttribute("data-hw-beta-filter") || "all";
        renderNotes();
      });
    });

    function closePopover() {
      if (openPopover) {
        openPopover.remove();
        openPopover = null;
      }
      if (activeParaEl) {
        activeParaEl.classList.remove("is-selected");
        activeParaEl = null;
      }
    }

    if (bodyEl && boot.allowNotes) {
      bodyEl.addEventListener("click", function (ev) {
        var p = ev.target && ev.target.closest ? ev.target.closest("p[data-hw-beta-para]") : null;
        if (!p) return;
        if (activeParaEl === p) {
          closePopover();
          return;
        }
        closePopover();
        activeParaEl = p;
        p.classList.add("is-selected");
        var idx = Number(p.getAttribute("data-hw-beta-para"));
        var rawText = (p.textContent || "").trim().slice(0, 120);

        var pop = document.createElement("div");
        pop.className = "hw-beta-popover";
        pop.innerHTML =
          '<div class="hw-beta-popover__head"><strong>¶ ' + idx + ' · Paragraph Note</strong><button type="button" class="hw-beta-icon-btn" data-hw-pop-close aria-label="Close">×</button></div>' +
          '<form class="hw-beta-popover__form">' +
            '<input type="text" name="reviewer_name" maxlength="80" placeholder="Your name" value="' + esc(window.localStorage.getItem("hw-beta-name") || "") + '" />' +
            '<div class="hw-beta-popover__row">' +
              '<input type="text" name="note_text" maxlength="2000" placeholder="Add a note on ¶ ' + idx + '…" required />' +
              '<button type="submit" class="hw-beta-btn hw-beta-btn--pri">Post Note</button>' +
            "</div>" +
          "</form>";
        p.insertAdjacentElement("afterend", pop);
        openPopover = pop;

        pop.querySelector("[data-hw-pop-close]").addEventListener("click", closePopover);
        var form = pop.querySelector("form");
        form.addEventListener("submit", function (e) {
          e.preventDefault();
          var nameVal = form.reviewer_name.value.trim();
          var textVal = form.note_text.value.trim();
          if (!textVal) return;
          if (nameVal) {
            try { window.localStorage.setItem("hw-beta-name", nameVal); } catch (err) { /* ignore */ }
          }
          var submitBtn = form.querySelector('button[type="submit"]');
          submitBtn.disabled = true;
          postForm(boot.ajaxUrl, {
            action: "hw_beta_note_submit",
            nonce: boot.noteNonce,
            token: boot.token,
            chapter_id: boot.chapterId,
            paragraph_index: idx,
            paragraph_quote: rawText,
            reviewer_name: nameVal,
            note_text: textVal,
          })
            .then(function (data) {
              if (data.note) notes.unshift(data.note);
              closePopover();
              renderNotes();
            })
            .catch(function () {
              submitBtn.disabled = false;
            });
        });
      });
    }

    renderNotes();
  }

  /* ── 2. Studio Settings — Discord & Webhooks Card ────────────────── */
  var whRoot = document.querySelector("[data-hw-wh-root]");
  if (whRoot) {
    var ajaxUrl = whRoot.getAttribute("data-ajax") || "";
    var nonce = whRoot.getAttribute("data-nonce") || "";
    var form = whRoot.querySelector("[data-hw-wh-form]");
    var msgEl = whRoot.querySelector("[data-hw-wh-msg]");
    var storySel = whRoot.querySelector("[data-hw-wh-story-select]");
    var excerptToggle = whRoot.querySelector("[data-hw-wh-excerpt-toggle]");
    var previewStory = whRoot.querySelector("[data-hw-wh-preview-story]");
    var previewCover = whRoot.querySelector("[data-hw-wh-preview-cover]");
    var previewExcerpt = whRoot.querySelector("[data-hw-wh-preview-excerpt]");

    function setMsg(text) {
      if (msgEl) msgEl.textContent = text;
    }

    if (storySel) {
      storySel.addEventListener("change", function () {
        var opt = storySel.options[storySel.selectedIndex];
        if (!opt) return;
        var t = opt.getAttribute("data-title") || opt.textContent || "Your Story";
        var c = opt.getAttribute("data-cover") || "";
        if (previewStory) previewStory.textContent = t;
        if (previewCover) {
          previewCover.innerHTML = c
            ? '<img src="' + esc(c) + '" alt="" loading="lazy" />'
            : '<span class="hw-wh-embed__cloth" aria-hidden="true">◆</span>';
        }
      });
    }

    if (excerptToggle && previewExcerpt) {
      excerptToggle.addEventListener("change", function () {
        previewExcerpt.hidden = !excerptToggle.checked;
      });
    }

    if (form) {
      form.addEventListener("submit", function (e) {
        e.preventDefault();
        setMsg("Saving…");
        postForm(ajaxUrl, {
          action: "hw_author_webhook_save",
          nonce: nonce,
          label: form.label.value.trim(),
          provider: form.provider.value,
          story_id: form.story_id.value,
          endpoint_url: form.endpoint_url.value.trim(),
          role_mention: form.role_mention.value.trim(),
          include_excerpt: form.include_excerpt.checked ? "1" : "0",
        })
          .then(function () {
            setMsg("Saved.");
            window.location.reload();
          })
          .catch(function (err) {
            setMsg(err.message || "Could not save webhook.");
          });
      });
    }

    whRoot.querySelectorAll("[data-hw-wh-test]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var id = btn.getAttribute("data-hw-wh-test");
        btn.disabled = true;
        setMsg("Sending test ping…");
        postForm(ajaxUrl, { action: "hw_author_webhook_test", nonce: nonce, webhook_id: id })
          .then(function (data) {
            setMsg((data.status || 200) + " OK");
            btn.disabled = false;
          })
          .catch(function (err) {
            setMsg(err.message || "Ping failed.");
            btn.disabled = false;
          });
      });
    });

    whRoot.querySelectorAll("[data-hw-wh-delete]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var id = btn.getAttribute("data-hw-wh-delete");
        btn.disabled = true;
        postForm(ajaxUrl, { action: "hw_author_webhook_delete", nonce: nonce, webhook_id: id })
          .then(function () {
            var row = whRoot.querySelector('[data-hw-wh-row="' + id + '"]');
            if (row) row.remove();
            setMsg("Removed.");
          })
          .catch(function (err) {
            setMsg(err.message || "Could not remove.");
            btn.disabled = false;
          });
      });
    });
  }
})();
