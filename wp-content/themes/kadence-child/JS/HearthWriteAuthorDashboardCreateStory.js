(function () {
  "use strict";

  var cfg = window.hwCreateStory || {};
  var identityRoot = document.querySelector("[data-hw-new-story-wizard][data-hw-cs-wizard-step='identity']");
  var onboardRoot = document.querySelector("[data-hw-cs-onboarding]");
  var workflowRoot = document.querySelector("[data-hw-create-story]");

  if (identityRoot && cfg.ajaxUrl) {
    var autosaveTimer = null;
    var warningListEl = identityRoot.querySelector("[data-hw-new-story-warning-list]");
    var warningInputEl = identityRoot.querySelector("[data-hw-new-story-warning-input]");
    var saveButtons = identityRoot.querySelectorAll("[data-hw-new-story-save-draft]");
    var nextButtons = identityRoot.querySelectorAll("[data-hw-new-story-next]");
    var autosaveLabel = identityRoot.querySelector("[data-hw-new-story-autosave]");
    var warningItems = [];

    function q(sel) { return identityRoot.querySelector(sel); }
    function qa(sel) { return Array.prototype.slice.call(identityRoot.querySelectorAll(sel)); }
    function val(sel) { var el = q(sel); return el ? el.value.trim() : ""; }
    function setError(key, msg) {
      var el = q('[data-hw-new-story-error="' + key + '"]');
      if (!el) return;
      el.textContent = msg || "";
      el.hidden = !msg;
    }
    function clearErrors() {
      qa("[data-hw-new-story-error]").forEach(function (el) {
        el.textContent = "";
        el.hidden = true;
      });
    }
    function updateCounter(key, length, max) {
      var el = q('[data-hw-new-story-counter="' + key + '"]');
      if (el) el.textContent = length + " / " + max;
    }
    function refreshCounters() {
      updateCounter("title", val("[data-hw-new-story-title]").length, 120);
      updateCounter("subtitle", val("[data-hw-new-story-subtitle]").length, 160);
      updateCounter("pitch", val("[data-hw-new-story-pitch]").length, 320);
      updateCounter("synopsis", val("[data-hw-new-story-synopsis]").length, 4000);
    }
    function setAutosaveText(text) {
      if (autosaveLabel) autosaveLabel.textContent = text;
    }
    function syncWizardStoryId(storyId) {
      var id = parseInt(String(storyId || "0"), 10) || 0;
      if (id <= 0) return;
      var wizard = document.querySelector("[data-hw-new-story-wizard]");
      if (wizard) wizard.setAttribute("data-hw-new-story-id", String(id));
    }
    function getState() {
      var wizard = document.querySelector("[data-hw-new-story-wizard]");
      return {
        story_id: wizard ? (wizard.getAttribute("data-hw-new-story-id") || "0") : "0",
        title: val("[data-hw-new-story-title]"),
        subtitle: val("[data-hw-new-story-subtitle]"),
        pitch: val("[data-hw-new-story-pitch]"),
        synopsis: val("[data-hw-new-story-synopsis]"),
        language: val("[data-hw-new-story-language]") || "english",
        story_status: val("[data-hw-new-story-status-input]") || "draft",
        content_rating: val("[data-hw-new-story-rating]"),
        content_warnings: warningItems.slice(),
        original_language: val("[data-hw-new-story-original-language]"),
        alternate_title: val("[data-hw-new-story-alternate-title]")
      };
    }
    function setStatus(status) {
      q("[data-hw-new-story-status-input]").value = status;
      qa("[data-hw-new-story-status]").forEach(function (btn) {
        btn.classList.toggle("is-active", btn.getAttribute("data-hw-new-story-status") === status);
      });
    }
    function normalizeWarning(value) {
      return (value || "").trim().replace(/\s+/g, " ");
    }
    function addWarning(value) {
      var normalized = normalizeWarning(value);
      if (!normalized) return;
      if (warningItems.indexOf(normalized) >= 0) return;
      warningItems.push(normalized);
      renderWarnings();
      scheduleAutosave();
    }
    function removeWarning(value) {
      warningItems = warningItems.filter(function (item) { return item !== value; });
      qa("[data-hw-new-story-warning-preset]").forEach(function (btn) {
        if ((btn.getAttribute("data-hw-new-story-warning-preset") || "") === value) {
          btn.classList.remove("is-active");
        }
      });
      renderWarnings();
      scheduleAutosave();
    }
    function renderWarnings() {
      if (!warningListEl) return;
      warningListEl.innerHTML = "";
      warningItems.forEach(function (item) {
        var chip = document.createElement("button");
        chip.type = "button";
        chip.className = "hw-new-story-warning-chip is-selected";
        chip.setAttribute("data-hw-new-story-warning", item);
        chip.textContent = item;
        var remove = document.createElement("span");
        remove.className = "hw-new-story-warning-chip__remove";
        remove.setAttribute("aria-hidden", "true");
        remove.textContent = "×";
        chip.appendChild(remove);
        chip.addEventListener("click", function () { removeWarning(item); });
        warningListEl.appendChild(chip);
      });
    }
    function post(action, payload) {
      var fd = new FormData();
      fd.append("action", action);
      fd.append("nonce", cfg.nonce || "");
      Object.keys(payload || {}).forEach(function (key) {
        var v = payload[key];
        if (Array.isArray(v)) {
          v.forEach(function (item) { fd.append(key + "[]", item); });
        } else {
          fd.append(key, v == null ? "" : String(v));
        }
      });
      return fetch(cfg.ajaxUrl, { method: "POST", credentials: "same-origin", body: fd }).then(function (r) { return r.json(); });
    }
    function validateIdentity() {
      clearErrors();
      var s = getState();
      var ok = true;
      if (!s.title) { setError("title", "Story title is required."); ok = false; }
      if (!s.pitch) { setError("pitch", "Elevator pitch is required."); ok = false; }
      if (!s.synopsis) { setError("synopsis", "Full synopsis is required."); ok = false; }
      if (!s.content_rating) { setError("content_rating", "Content rating is required."); ok = false; }
      return ok;
    }
    function autosaveNow() {
      var s = getState();
      setAutosaveText("Saving...");
      return post((cfg.actions && cfg.actions.identityAutosave) || "hw_cs_identity_autosave", s)
        .then(function (json) {
          if (!json || !json.success) {
            setAutosaveText("Autosave failed");
            return;
          }
          setAutosaveText("Saved just now");
        })
        .catch(function () {
          setAutosaveText("Autosave failed");
        });
    }
    function scheduleAutosave() {
      setAutosaveText("Editing...");
      clearTimeout(autosaveTimer);
      autosaveTimer = setTimeout(function () {
        autosaveNow();
      }, 900);
    }
    function saveDraft() {
      clearErrors();
      setAutosaveText("Saving draft...");
      return post((cfg.actions && cfg.actions.identitySaveDraft) || "hw_cs_identity_save_draft", getState())
        .then(function (json) {
          if (!json || !json.success) {
            setAutosaveText("Draft save failed");
            if (json && json.data && json.data.errors) {
              Object.keys(json.data.errors).forEach(function (key) { setError(key, json.data.errors[key]); });
            }
            return;
          }
          syncWizardStoryId(json.data && json.data.story_id);
          setAutosaveText("Draft saved");
        })
        .catch(function () { setAutosaveText("Draft save failed"); });
    }
    function nextStep() {
      if (!validateIdentity()) return;
      setAutosaveText("Saving...");
      post((cfg.actions && cfg.actions.identityNextStep) || "hw_cs_identity_next_step", getState())
        .then(function (json) {
          if (!json || !json.success) {
            if (json && json.data && json.data.errors) {
              Object.keys(json.data.errors).forEach(function (key) { setError(key, json.data.errors[key]); });
            }
            setAutosaveText("Fix required fields");
            return;
          }
          syncWizardStoryId(json.data && json.data.story_id);
          if (json.data && json.data.redirect) {
            window.location.href = json.data.redirect;
            return;
          }
          setAutosaveText("Saved");
        })
        .catch(function () { setAutosaveText("Navigation failed"); });
    }

    qa("[data-hw-new-story-status]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        setStatus(btn.getAttribute("data-hw-new-story-status") || "draft");
        scheduleAutosave();
      });
    });

    qa("[data-hw-new-story-warning-preset]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var warning = btn.getAttribute("data-hw-new-story-warning-preset") || "";
        if (warningItems.indexOf(warning) >= 0) {
          removeWarning(warning);
          btn.classList.remove("is-active");
        } else {
          addWarning(warning);
          btn.classList.add("is-active");
        }
      });
    });

    if (warningInputEl) {
      warningInputEl.addEventListener("keydown", function (e) {
        if (e.key === "Enter") {
          e.preventDefault();
          addWarning(warningInputEl.value);
          warningInputEl.value = "";
        }
      });
    }
    var addWarningBtn = q("[data-hw-new-story-warning-add]");
    if (addWarningBtn && warningInputEl) {
      addWarningBtn.addEventListener("click", function () {
        addWarning(warningInputEl.value);
        warningInputEl.value = "";
      });
    }

    var advToggle = q("[data-hw-new-story-advanced-toggle]");
    if (advToggle) {
      advToggle.addEventListener("click", function () {
        var panel = q("#hw-new-story-advanced-panel");
        var expanded = advToggle.getAttribute("aria-expanded") === "true";
        advToggle.setAttribute("aria-expanded", expanded ? "false" : "true");
        if (panel) panel.hidden = expanded;
      });
    }

    [
      "[data-hw-new-story-title]",
      "[data-hw-new-story-subtitle]",
      "[data-hw-new-story-pitch]",
      "[data-hw-new-story-synopsis]",
      "[data-hw-new-story-language]",
      "[data-hw-new-story-rating]",
      "[data-hw-new-story-original-language]",
      "[data-hw-new-story-alternate-title]"
    ].forEach(function (sel) {
      var el = q(sel);
      if (!el) return;
      el.addEventListener("input", function () {
        refreshCounters();
        scheduleAutosave();
      });
      el.addEventListener("change", scheduleAutosave);
    });

    saveButtons.forEach(function (btn) { btn.addEventListener("click", saveDraft); });
    nextButtons.forEach(function (btn) { btn.addEventListener("click", nextStep); });

    try {
      var bootWarnings = JSON.parse(identityRoot.getAttribute("data-hw-new-story-warnings") || "[]");
      if (Array.isArray(bootWarnings)) warningItems = bootWarnings.map(normalizeWarning).filter(Boolean);
    } catch (err) {
      warningItems = [];
    }
    qa("[data-hw-new-story-warning-preset]").forEach(function (btn) {
      var warning = btn.getAttribute("data-hw-new-story-warning-preset") || "";
      btn.classList.toggle("is-active", warningItems.indexOf(warning) >= 0);
    });
    renderWarnings();
    refreshCounters();
  }

  /* Genre & Discovery step */
  var genreRoot = document.querySelector("[data-hw-new-story-genre]");
  if (genreRoot && cfg.ajaxUrl) {
    (function () {
      var wizard = document.querySelector("[data-hw-new-story-wizard]");
      var autosaveLabel = wizard ? wizard.querySelector("[data-hw-new-story-autosave]") : null;
      var primaryInput = genreRoot.querySelector("[data-hw-new-story-primary-genre-input]");

      function setError(key, msg) {
        var el = genreRoot.querySelector('[data-hw-new-story-error="' + key + '"]');
        if (!el) return;
        el.textContent = msg || "";
        el.hidden = !msg;
      }
      function clearErrors() {
        Array.prototype.forEach.call(genreRoot.querySelectorAll("[data-hw-new-story-error]"), function (el) {
          el.textContent = "";
          el.hidden = true;
        });
      }
      function setStatus(text) {
        if (autosaveLabel) autosaveLabel.textContent = text;
      }
      function getPrimary() {
        return primaryInput ? parseInt(primaryInput.value || "0", 10) || 0 : 0;
      }
      function getSecondary() {
        return Array.prototype.map.call(
          genreRoot.querySelectorAll("[data-hw-new-story-secondary-genre].is-active"),
          function (btn) { return parseInt(btn.getAttribute("data-hw-new-story-secondary-genre") || "0", 10) || 0; }
        ).filter(Boolean);
      }
      function getTags() {
        return Array.prototype.map.call(
          genreRoot.querySelectorAll("[data-hw-new-story-tag].is-active"),
          function (btn) { return parseInt(btn.getAttribute("data-hw-new-story-tag") || "0", 10) || 0; }
        ).filter(Boolean);
      }
      function syncSecondaryDisabled() {
        var primary = getPrimary();
        Array.prototype.forEach.call(genreRoot.querySelectorAll("[data-hw-new-story-secondary-genre]"), function (btn) {
          var id = parseInt(btn.getAttribute("data-hw-new-story-secondary-genre") || "0", 10) || 0;
          var isPrimary = id === primary && primary > 0;
          btn.disabled = isPrimary;
          if (isPrimary) btn.classList.remove("is-active");
        });
      }

      Array.prototype.forEach.call(genreRoot.querySelectorAll("[data-hw-new-story-primary-genre]"), function (btn) {
        btn.addEventListener("click", function () {
          var id = parseInt(btn.getAttribute("data-hw-new-story-primary-genre") || "0", 10) || 0;
          Array.prototype.forEach.call(genreRoot.querySelectorAll("[data-hw-new-story-primary-genre]"), function (b) {
            b.classList.toggle("is-active", b === btn);
          });
          if (primaryInput) primaryInput.value = String(id);
          clearErrors();
          syncSecondaryDisabled();
        });
      });

      Array.prototype.forEach.call(genreRoot.querySelectorAll("[data-hw-new-story-secondary-genre]"), function (btn) {
        btn.addEventListener("click", function () {
          if (btn.disabled) return;
          var active = genreRoot.querySelectorAll("[data-hw-new-story-secondary-genre].is-active");
          if (!btn.classList.contains("is-active") && active.length >= 3) {
            setError("secondary_genres", "You can select up to 3 secondary genres.");
            return;
          }
          btn.classList.toggle("is-active");
          clearErrors();
        });
      });

      Array.prototype.forEach.call(genreRoot.querySelectorAll("[data-hw-new-story-tag]"), function (btn) {
        btn.addEventListener("click", function () {
          btn.classList.toggle("is-active");
        });
      });

      function saveGenreNext() {
        clearErrors();
        var primary = getPrimary();
        var hasGenreButtons = !!genreRoot.querySelector("[data-hw-new-story-primary-genre]");
        if (hasGenreButtons && !primary) {
          setError("primary_genre", "Primary genre is required.");
          setStatus("Fix required fields");
          return;
        }
        setStatus("Saving...");
        var fd = new FormData();
        fd.append("action", (cfg.actions && cfg.actions.genreNextStep) || "hw_cs_genre_next_step");
        fd.append("nonce", cfg.nonce || "");
        fd.append("story_id", wizard ? (wizard.getAttribute("data-hw-new-story-id") || "0") : "0");
        fd.append("primary_genre", String(primary));
        getSecondary().forEach(function (id) { fd.append("secondary_genres[]", String(id)); });
        getTags().forEach(function (id) { fd.append("tag_ids[]", String(id)); });
        fetch(cfg.ajaxUrl, { method: "POST", credentials: "same-origin", body: fd })
          .then(function (r) { return r.json(); })
          .then(function (json) {
            if (!json || !json.success) {
              if (json && json.data && json.data.errors) {
                Object.keys(json.data.errors).forEach(function (key) { setError(key, json.data.errors[key]); });
              }
              setStatus("Fix required fields");
              return;
            }
            if (json.data && json.data.redirect) {
              window.location.href = json.data.redirect;
              return;
            }
            setStatus("Saved");
          })
          .catch(function () { setStatus("Navigation failed"); });
      }

      Array.prototype.forEach.call(document.querySelectorAll("[data-hw-new-story-genre-next]"), function (btn) {
        btn.addEventListener("click", saveGenreNext);
      });
      syncSecondaryDisabled();
    })();
  }

  /* Branding / cover step */
  (function () {
    var branding = document.querySelector("[data-hw-cs-branding]");
    if (!branding || !cfg.ajaxUrl) return;
    var wizard = document.querySelector("[data-hw-new-story-wizard]");
    var coverBlob = null;
    var coverFile = branding.querySelector("[data-hw-cs-cover-file]");
    var coverDrop = branding.querySelector("[data-hw-cs-cover-drop]");
    var statusEl = branding.querySelector("[data-hw-cs-branding-status]");
    function setStatus(t) { if (statusEl) statusEl.textContent = t; }
    function setCover(file) {
      if (!file) return;
      var okType = /image\/(jpeg|png|webp)/i.test(file.type || "");
      if (!okType) {
        setStatus((cfg.i18n && cfg.i18n.coverType) || "Cover must be JPG, PNG, or WebP.");
        return;
      }
      if (file.size > ((cfg.limits && cfg.limits.coverMaxBytes) || 5242880)) {
        setStatus((cfg.i18n && cfg.i18n.coverTooLarge) || "Cover must be 5MB or smaller.");
        return;
      }
      coverBlob = file;
      var img = branding.querySelector("[data-hw-cs-cover-img]");
      var ph = branding.querySelector("[data-hw-cs-cover-placeholder]");
      if (img) {
        img.src = URL.createObjectURL(file);
        img.hidden = false;
      }
      if (ph) ph.hidden = true;
      setStatus("Cover ready — click Save & Continue.");
    }
    var choose = branding.querySelector("[data-hw-cs-cover-choose]");
    if (choose && coverFile) choose.addEventListener("click", function () { coverFile.click(); });
    if (coverFile) {
      coverFile.addEventListener("change", function () {
        if (coverFile.files && coverFile.files[0]) setCover(coverFile.files[0]);
      });
    }
    if (coverDrop) {
      coverDrop.addEventListener("dragover", function (e) { e.preventDefault(); coverDrop.classList.add("is-dragover"); });
      coverDrop.addEventListener("dragleave", function () { coverDrop.classList.remove("is-dragover"); });
      coverDrop.addEventListener("drop", function (e) {
        e.preventDefault();
        coverDrop.classList.remove("is-dragover");
        if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) setCover(e.dataTransfer.files[0]);
      });
    }
    var nextBtn = document.querySelector("[data-hw-cs-branding-next]");
    if (nextBtn) {
      nextBtn.addEventListener("click", function () {
        setStatus("Saving...");
        var fd = new FormData();
        fd.append("action", (cfg.actions && cfg.actions.brandingNextStep) || "hw_cs_branding_next_step");
        fd.append("nonce", cfg.nonce || "");
        fd.append("story_id", wizard ? (wizard.getAttribute("data-hw-new-story-id") || "0") : "0");
        if (coverBlob) fd.append("cover", coverBlob, coverBlob.name || "cover.jpg");
        fetch(cfg.ajaxUrl, { method: "POST", credentials: "same-origin", body: fd })
          .then(function (r) { return r.json(); })
          .then(function (json) {
            if (!json || !json.success) {
              setStatus((json && json.data && json.data.message) || "Save failed");
              return;
            }
            if (json.data && json.data.redirect) {
              window.location.href = json.data.redirect;
            }
          })
          .catch(function () { setStatus("Save failed"); });
      });
    }
  })();

  /* Reader experience step */
  (function () {
    var root = document.querySelector("[data-hw-cs-reader-exp]");
    if (!root || !cfg.ajaxUrl) return;
    var wizard = document.querySelector("[data-hw-new-story-wizard]");
    var btn = root.querySelector("[data-hw-cs-reader-save]");
    if (!btn) return;
    btn.addEventListener("click", function () {
      var fd = new FormData();
      fd.append("action", (cfg.actions && cfg.actions.readerExperienceSave) || "hw_cs_reader_experience_save");
      fd.append("nonce", cfg.nonce || "");
      fd.append("story_id", wizard ? (wizard.getAttribute("data-hw-new-story-id") || "0") : "0");
      var c = root.querySelector("[data-hw-cs-opt-comments]");
      var r = root.querySelector("[data-hw-cs-opt-ratings]");
      if (c && c.checked) fd.append("comments_enabled", "1");
      if (r && r.checked) fd.append("ratings_enabled", "1");
      fetch(cfg.ajaxUrl, { method: "POST", credentials: "same-origin", body: fd })
        .then(function (res) { return res.json(); })
        .then(function (json) {
          if (json && json.success && json.data && json.data.redirect) {
            window.location.href = json.data.redirect;
          }
        });
    });
  })();

  /* Monetization step */
  (function () {
    var root = document.querySelector("[data-hw-cs-monetization]");
    if (!root || !cfg.ajaxUrl) return;
    var wizard = document.querySelector("[data-hw-new-story-wizard]");
    var btn = root.querySelector("[data-hw-cs-monetization-save]");
    if (!btn) return;
    btn.addEventListener("click", function () {
      var fd = new FormData();
      fd.append("action", (cfg.actions && cfg.actions.monetizationSave) || "hw_cs_monetization_save");
      fd.append("nonce", cfg.nonce || "");
      fd.append("story_id", wizard ? (wizard.getAttribute("data-hw-new-story-id") || "0") : "0");
      var input = root.querySelector("[data-hw-cs-support-url]");
      fd.append("support_url", input ? input.value : "");
      fetch(cfg.ajaxUrl, { method: "POST", credentials: "same-origin", body: fd })
        .then(function (res) { return res.json(); })
        .then(function (json) {
          if (json && json.success && json.data && json.data.redirect) {
            window.location.href = json.data.redirect;
          }
        });
    });
  })();

  if (onboardRoot) {
    onboardRoot.querySelectorAll("[data-hw-cs-onboard-card]").forEach(function (card) {
      var link = card.querySelector(".hw-cs-btn--primary, .hw-cs-btn--secondary");
      if (!link || !link.href) return;
      card.setAttribute("tabindex", "0");
      card.setAttribute("role", "link");
      card.addEventListener("click", function (e) {
        if (e.target.closest("a, button")) return;
        window.location.href = link.href;
      });
      card.addEventListener("keydown", function (e) {
        if (e.key === "Enter" || e.key === " ") {
          e.preventDefault();
          window.location.href = link.href;
        }
      });
    });
  }

  /* ═══════════════════════════════════════════════════════════════════
     Story Import System
     ═══════════════════════════════════════════════════════════════════ */

  var importRoot = document.querySelector("[data-hw-import-root]");
  if (importRoot && cfg.ajaxUrl) {
    (function () {
      var importState = {
        method: "file",
        file: null,
        token: null,
        parsed: null,
        busy: false,
        attested: false,
        ownershipStatus: "unverified",
        verificationChallengeId: "",
        verificationToken: ""
      };

      function q(s) { return importRoot.querySelector(s); }
      function qa(s) { return Array.prototype.slice.call(importRoot.querySelectorAll(s)); }
      function fmt(n) { return Number(n || 0).toLocaleString(); }

      function showStep(name) {
        qa("[data-hw-import-step]").forEach(function (s) {
          s.hidden = s.getAttribute("data-hw-import-step") !== name;
        });
      }

      function showError(msg) {
        var el = q("[data-hw-import-error]");
        if (!el) return;
        el.textContent = msg || "";
        el.hidden = !msg;
      }

      function setStage(name, status) {
        var el = q('[data-hw-import-stage="' + name + '"]');
        if (!el) return;
        el.classList.remove("is-done", "is-active", "is-pending");
        el.classList.add("is-" + status);
      }

      function setProgress(pct) {
        var fill = q("[data-hw-import-progress-fill]");
        var bar = fill && fill.parentElement;
        if (fill) fill.style.width = Math.max(0, Math.min(100, pct)) + "%";
        if (bar) bar.setAttribute("aria-valuenow", String(Math.round(pct)));
      }

      function runProgressSequence(callback) {
        showStep("processing");
        var stages = ["upload", "analyze", "extract-meta", "extract-chapters", "prepare"];
        stages.forEach(function (s) { setStage(s, "pending"); });

        setStage("upload", "active");
        setProgress(10);

        setTimeout(function () {
          setStage("upload", "done");
          setStage("analyze", "active");
          setProgress(30);
        }, 300);

        setTimeout(function () {
          setStage("analyze", "done");
          setStage("extract-meta", "active");
          setProgress(50);
        }, 600);

        setTimeout(function () {
          setStage("extract-meta", "done");
          setStage("extract-chapters", "active");
          setProgress(70);
        }, 900);

        setTimeout(function () {
          callback();
        }, 1000);
      }

      function finishProgress() {
        setStage("extract-chapters", "done");
        setStage("prepare", "active");
        setProgress(90);
        setTimeout(function () {
          setStage("prepare", "done");
          setProgress(100);
        }, 200);
      }

      function postAjax(action, fd) {
        fd.append("action", action);
        fd.append("nonce", cfg.nonce || "");
        return fetch(cfg.ajaxUrl, { method: "POST", credentials: "same-origin", body: fd })
          .then(function (r) { return r.json(); });
      }

      function setOwnershipStatus(status, note) {
        importState.ownershipStatus = status || "unverified";
        var badge = q("[data-hw-import-status-badge]");
        var text = q("[data-hw-import-status-note]");
        if (badge) {
          badge.classList.remove("is-unverified", "is-pending", "is-verified");
          if (status === "proof_verified" || status === "oauth_verified") {
            badge.classList.add("is-verified");
            badge.textContent = "Verified";
          } else if (status === "proof_pending") {
            badge.classList.add("is-pending");
            badge.textContent = "Pending";
          } else {
            badge.classList.add("is-unverified");
            badge.textContent = "Unverified";
          }
        }
        if (text) {
          text.textContent = note || (status === "proof_verified" || status === "oauth_verified"
            ? "Ownership verified."
            : "Complete attestation, then verify ownership to improve publishing trust.");
        }
      }

      function attestRightsIfNeeded() {
        if (importState.attested) return Promise.resolve(true);
        var ownershipCheck = q("[data-hw-import-ownership]");
        if (!ownershipCheck || !ownershipCheck.checked) return Promise.resolve(false);
        var fd = new FormData();
        fd.append("token", importState.token || "");
        fd.append("attestation_accepted", "1");
        fd.append("attestation_version", "v1.0");
        return postAjax(cfg.actions.importAttestRights, fd).then(function (json) {
          if (!json || !json.success) return false;
          importState.attested = true;
          setOwnershipStatus(json.data && json.data.ownership_status ? json.data.ownership_status : "unverified");
          return true;
        }).catch(function () { return false; });
      }

      /* ─── Source selection ────────────────────────────────────── */

      qa("[data-hw-import-method]").forEach(function (btn) {
        if (btn.disabled) return;
        btn.addEventListener("click", function () {
          var method = btn.getAttribute("data-hw-import-method");
          importState.method = method;
          qa("[data-hw-import-method]").forEach(function (b) {
            b.classList.toggle("is-selected", b.getAttribute("data-hw-import-method") === method);
          });
          qa("[data-hw-import-panel]").forEach(function (p) {
            p.hidden = p.getAttribute("data-hw-import-panel") !== method;
          });
          showError("");
        });
      });

      /* ─── File upload ─────────────────────────────────────────── */

      var fileInput = q("[data-hw-import-file-input]");
      var fileChooseBtn = q("[data-hw-import-file-choose]");
      var dropzone = q("[data-hw-import-dropzone]");
      var uploadBtn = q("[data-hw-import-upload-start]");

      function setFile(file) {
        if (!file) return;
        var ext = (file.name || "").split(".").pop().toLowerCase();
        var allowed = ["docx", "epub", "txt", "md"];
        if (allowed.indexOf(ext) < 0) {
          showError("Unsupported file type: ." + ext + ". Supported: " + allowed.join(", "));
          return;
        }
        if (file.size > 20 * 1024 * 1024) {
          showError("File is too large. Maximum size is 20MB.");
          return;
        }
        importState.file = file;
        var selectedEl = q("[data-hw-import-file-selected]");
        var nameEl = q("[data-hw-import-file-name]");
        var contentEl = q(".hw-import__dropzone-content");
        if (selectedEl) selectedEl.hidden = false;
        if (nameEl) nameEl.textContent = file.name + " (" + (file.size / 1024 < 1024 ? Math.round(file.size / 1024) + " KB" : (file.size / (1024 * 1024)).toFixed(1) + " MB") + ")";
        if (contentEl) contentEl.hidden = true;
        if (uploadBtn) uploadBtn.disabled = false;
        showError("");
      }

      function clearFile() {
        importState.file = null;
        if (fileInput) fileInput.value = "";
        var selectedEl = q("[data-hw-import-file-selected]");
        var contentEl = q(".hw-import__dropzone-content");
        if (selectedEl) selectedEl.hidden = true;
        if (contentEl) contentEl.hidden = false;
        if (uploadBtn) uploadBtn.disabled = true;
      }

      if (fileChooseBtn && fileInput) {
        fileChooseBtn.addEventListener("click", function () { fileInput.click(); });
      }
      if (fileInput) {
        fileInput.addEventListener("change", function () {
          if (fileInput.files && fileInput.files[0]) setFile(fileInput.files[0]);
        });
      }
      if (dropzone) {
        dropzone.addEventListener("dragover", function (e) { e.preventDefault(); dropzone.classList.add("is-dragover"); });
        dropzone.addEventListener("dragleave", function () { dropzone.classList.remove("is-dragover"); });
        dropzone.addEventListener("drop", function (e) {
          e.preventDefault();
          dropzone.classList.remove("is-dragover");
          if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
            setFile(e.dataTransfer.files[0]);
          }
        });
      }
      var removeBtn = q("[data-hw-import-file-remove]");
      if (removeBtn) {
        removeBtn.addEventListener("click", clearFile);
      }

      if (uploadBtn) {
        uploadBtn.addEventListener("click", function () {
          if (importState.busy || !importState.file) return;
          importState.busy = true;
          uploadBtn.disabled = true;
          showError("");

          runProgressSequence(function () {
            var fd = new FormData();
            fd.append("import_file", importState.file);
            postAjax(cfg.actions.importUpload, fd)
              .then(function (json) {
                importState.busy = false;
                if (!json || !json.success) {
                  showStep("source");
                  showError((json && json.data && json.data.message) || "Import failed.");
                  uploadBtn.disabled = false;
                  return;
                }
                finishProgress();
                importState.token = json.data.token;
                importState.parsed = json.data;
                setTimeout(function () { renderReview(json.data); }, 400);
              })
              .catch(function () {
                importState.busy = false;
                showStep("source");
                showError("Network error. Please try again.");
                uploadBtn.disabled = false;
              });
          });
        });
      }

      /* ─── Paste ───────────────────────────────────────────────── */

      var pasteInput = q("[data-hw-import-paste-input]");
      var pasteBtn = q("[data-hw-import-paste-start]");
      var pasteCount = q("[data-hw-import-paste-count]");

      if (pasteInput) {
        pasteInput.addEventListener("input", function () {
          var len = pasteInput.value.length;
          if (pasteCount) pasteCount.textContent = fmt(len) + " characters";
          if (pasteBtn) pasteBtn.disabled = len < 30;
        });
      }
      if (pasteBtn) {
        pasteBtn.addEventListener("click", function () {
          if (importState.busy) return;
          var text = pasteInput ? pasteInput.value : "";
          if (text.length < 30) {
            showError("Please paste more text so chapters can be detected.");
            return;
          }
          importState.busy = true;
          pasteBtn.disabled = true;
          showError("");

          runProgressSequence(function () {
            var fd = new FormData();
            fd.append("text", text);
            postAjax(cfg.actions.importParsePaste, fd)
              .then(function (json) {
                importState.busy = false;
                if (!json || !json.success) {
                  showStep("source");
                  showError((json && json.data && json.data.message) || "Could not parse the text.");
                  pasteBtn.disabled = false;
                  return;
                }
                finishProgress();
                importState.token = json.data.token;
                importState.parsed = json.data;
                setTimeout(function () { renderReview(json.data); }, 400);
              })
              .catch(function () {
                importState.busy = false;
                showStep("source");
                showError("Network error. Please try again.");
                pasteBtn.disabled = false;
              });
          });
        });
      }

      /* ─── URL import ──────────────────────────────────────────── */

      var urlInput = q("[data-hw-import-url-input]");
      var urlBtn = q("[data-hw-import-url-start]");
      var urlProgress = q("[data-hw-import-url-progress]");
      var urlProgressFill = q("[data-hw-import-url-progress-fill]");
      var urlProgressLabel = q("[data-hw-import-url-progress-label]");
      var bodyFetchBanner = q("[data-hw-import-body-fetch]");
      var bodyFetchLabel = q("[data-hw-import-body-fetch-label]");
      var bodyFetchFill = q("[data-hw-import-body-fetch-fill]");
      var bodyFetchSkip = q("[data-hw-import-body-fetch-skip]");
      var extractStageLabel = q("[data-hw-import-stage-extract-label]");
      var urlBodyFetchAbort = false;

      function updateUrlProgress(done, total) {
        var pct = total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 0;
        if (urlProgressFill) urlProgressFill.style.width = pct + "%";
        if (urlProgressLabel) {
          urlProgressLabel.textContent = total > 0
            ? ("Fetching chapter bodies… " + done + " / " + total)
            : "Fetching chapter bodies…";
        }
        if (extractStageLabel) {
          extractStageLabel.textContent = total > 0
            ? ("Downloading chapter text… " + done + " / " + total)
            : "Downloading chapter text…";
        }
        setProgress(70 + Math.min(25, pct * 0.25));
        if (bodyFetchBanner) bodyFetchBanner.hidden = false;
        if (bodyFetchFill) bodyFetchFill.style.width = pct + "%";
        if (bodyFetchLabel) {
          bodyFetchLabel.textContent = total > 0
            ? ("Downloading chapter text… " + done + " / " + total)
            : "Downloading chapter text…";
        }
        if (bodyFetchSkip) bodyFetchSkip.hidden = false;
        var wordsEl = q('[data-hw-import-stat="words"]');
        if (wordsEl && importState.parsed) {
          wordsEl.textContent = fmt(importState.parsed.word_count || 0);
        }
        var list = q("[data-hw-import-chapter-list]");
        if (list && importState.parsed && Array.isArray(importState.parsed.chapters)) {
          Array.prototype.forEach.call(list.querySelectorAll(".hw-import__chapter-wc"), function (el, idx) {
            var ch = importState.parsed.chapters[idx];
            if (ch) el.textContent = fmt(ch.word_count || 0) + " words";
          });
        }
      }

      function hideBodyFetchBanner() {
        if (bodyFetchBanner) bodyFetchBanner.hidden = true;
        if (bodyFetchSkip) bodyFetchSkip.hidden = true;
        if (urlProgress) urlProgress.hidden = true;
      }

      function fetchUrlChunks(token, total, doneSoFar) {
        var action = cfg.actions.importFetchUrlChunk;
        if (!action || urlBodyFetchAbort) {
          return Promise.resolve({ success: true, data: { complete: true, chapters: (importState.parsed && importState.parsed.chapters) || [] } });
        }
        var prevDone = Number(doneSoFar || 0);
        var fd = new FormData();
        fd.append("token", token);
        return postAjax(action, fd).then(function (json) {
          if (urlBodyFetchAbort) {
            return { complete: true, chapters: (importState.parsed && importState.parsed.chapters) || [] };
          }
          if (!json || !json.success) {
            // Soft-fail: keep going to review with whatever we have.
            return {
              complete: true,
              soft_error: (json && json.data && json.data.message) || "Could not fetch all chapter bodies.",
              chapters: (importState.parsed && importState.parsed.chapters) || [],
            };
          }
          var data = json.data || {};
          var pending = Number(data.bodies_pending || 0);
          var tot = Number(data.bodies_total || total || 0);
          var done = Number(data.bodies_done != null ? data.bodies_done : (tot - pending));
          updateUrlProgress(done, tot);
          if (importState.parsed) {
            importState.parsed.chapters = data.chapters || importState.parsed.chapters;
            importState.parsed.word_count = data.word_count || importState.parsed.word_count;
            importState.parsed.warnings = data.warnings || importState.parsed.warnings;
            importState.parsed.bodies_pending = pending;
            importState.parsed.chapter_count = tot || importState.parsed.chapter_count;
          }
          if (data.complete || pending <= 0) {
            return data;
          }
          // Stagnation guard: if a chunk made no progress, stop looping.
          if (done <= prevDone) {
            return Object.assign({}, data, { complete: true, soft_error: "Chapter download stalled; continuing with titles for remaining chapters." });
          }
          return fetchUrlChunks(token, tot, done);
        }).catch(function () {
          return {
            complete: true,
            soft_error: "Network error while downloading chapter text. Continuing with what we have.",
            chapters: (importState.parsed && importState.parsed.chapters) || [],
          };
        });
      }

      if (bodyFetchSkip) {
        bodyFetchSkip.addEventListener("click", function () {
          urlBodyFetchAbort = true;
          hideBodyFetchBanner();
        });
      }

      if (urlInput) {
        urlInput.addEventListener("input", function () {
          var v = (urlInput.value || "").trim();
          if (urlBtn) urlBtn.disabled = !/^https?:\/\//i.test(v);
        });
      }
      if (urlBtn) {
        urlBtn.addEventListener("click", function () {
          if (importState.busy) return;
          var url = urlInput ? (urlInput.value || "").trim() : "";
          if (!/^https?:\/\//i.test(url)) {
            showError("Enter a valid http(s) story URL.");
            return;
          }
          if (!cfg.actions.importParseUrl) {
            showError("URL import is not available.");
            return;
          }
          importState.busy = true;
          urlBodyFetchAbort = false;
          urlBtn.disabled = true;
          showError("");
          if (urlProgress) urlProgress.hidden = true;
          hideBodyFetchBanner();
          if (extractStageLabel) extractStageLabel.textContent = "Extracting chapters";

          runProgressSequence(function () {
            var fd = new FormData();
            fd.append("url", url);
            postAjax(cfg.actions.importParseUrl, fd)
              .then(function (json) {
                if (!json || !json.success) {
                  importState.busy = false;
                  showStep("source");
                  showError((json && json.data && json.data.message) || "Could not analyze that URL.");
                  urlBtn.disabled = false;
                  return null;
                }
                importState.token = json.data.token;
                importState.parsed = json.data;
                var pending = Number(json.data.bodies_pending || 0);
                var total = Number(json.data.bodies_total || json.data.chapter_count || 0);

                // Unblock review as soon as the TOC is ready.
                finishProgress();
                renderReview(json.data);
                importState.busy = false;
                urlBtn.disabled = false;

                if (pending > 0 && cfg.actions.importFetchUrlChunk) {
                  updateUrlProgress(Math.max(0, total - pending), total);
                  return fetchUrlChunks(json.data.token, total, Math.max(0, total - pending)).then(function (chunkData) {
                    if (importState.parsed && chunkData) {
                      if (chunkData.chapters) importState.parsed.chapters = chunkData.chapters;
                      if (chunkData.word_count != null) importState.parsed.word_count = chunkData.word_count;
                      if (chunkData.warnings) importState.parsed.warnings = chunkData.warnings;
                      importState.parsed.bodies_pending = Number(chunkData.bodies_pending || 0);
                    }
                    hideBodyFetchBanner();
                    if (extractStageLabel) extractStageLabel.textContent = "Extracting chapters";
                    // Refresh stats / flags after body download.
                    if (importState.parsed) {
                      q('[data-hw-import-stat="words"]').textContent = fmt(importState.parsed.word_count || 0);
                      var reviewCount = 0;
                      (importState.parsed.chapters || []).forEach(function (ch) {
                        if (ch.needs_review) reviewCount++;
                      });
                      q('[data-hw-import-stat="warnings"]').textContent = String(reviewCount);
                      if (chunkData && chunkData.soft_error) {
                        var warnList = q("[data-hw-import-warnings-list]");
                        var warnWrap = q("[data-hw-import-warnings]");
                        if (warnWrap && warnList) {
                          warnWrap.hidden = false;
                          var li = document.createElement("li");
                          li.textContent = chunkData.soft_error;
                          warnList.appendChild(li);
                        }
                      }
                    }
                    return importState.parsed;
                  });
                }
                return json.data;
              })
              .catch(function (err) {
                importState.busy = false;
                showStep("source");
                showError(typeof err === "string" ? err : "Network error. Please try again.");
                urlBtn.disabled = false;
                hideBodyFetchBanner();
              });
          });
        });
      }

      /* ─── Review screen ───────────────────────────────────────── */

      function renderReview(data) {
        showStep("review");

        var titleEl = q("[data-hw-import-title]");
        var descEl = q("[data-hw-import-description]");
        if (titleEl) titleEl.value = data.title || "";
        if (descEl) descEl.value = data.description || "";

        q('[data-hw-import-stat="chapters"]').textContent = fmt(data.chapter_count || 0);
        q('[data-hw-import-stat="words"]').textContent = fmt(data.word_count || 0);
        var reviewCount = 0;
        var emptyIncluded = 0;
        var bodiesPending = Number(data.bodies_pending || 0);
        (data.chapters || []).forEach(function (ch) {
          if (ch.needs_review) reviewCount++;
          if (Number(ch.word_count || 0) <= 0) emptyIncluded++;
        });
        q('[data-hw-import-stat="warnings"]').textContent = String(reviewCount);
        q('[data-hw-import-stat="source"]').textContent = (data.source_type || "file").toUpperCase();

        var reviewBanner = q("[data-hw-import-review-banner]");
        var reviewBannerBody = q("[data-hw-import-review-banner-body]");
        if (reviewBanner) {
          if (reviewCount > 0) {
            reviewBanner.hidden = false;
            if (reviewBannerBody) {
              reviewBannerBody.textContent = reviewCount === 1
                ? "1 chapter is flagged for review — check the reason under its title before publishing."
                : (reviewCount + " chapters are flagged for review — check the reasons under each title before publishing.");
            }
          } else {
            reviewBanner.hidden = true;
          }
        }

        var emptyBanner = q("[data-hw-import-empty-banner]");
        if (emptyBanner) {
          emptyBanner.hidden = !(emptyIncluded > 0 && bodiesPending <= 0);
        }

        var prov = q("[data-hw-import-provenance]");
        if (prov) {
          var hasProv = !!(data.platform || data.source_url || data.quality_tier);
          prov.hidden = !hasProv;
          if (hasProv) {
            var platEl = q('[data-hw-import-stat="platform"]');
            var qualEl = q('[data-hw-import-stat="quality"]');
            var srcEl = q('[data-hw-import-stat="source-url"]');
            if (platEl) platEl.textContent = (data.platform || "url").toUpperCase();
            if (qualEl) {
              qualEl.textContent = data.quality_tier === "best_effort"
                ? "Best effort — verify every chapter"
                : (data.quality_tier === "certified" ? "Certified adapter" : "");
            }
            if (srcEl) {
              if (data.source_url) {
                srcEl.hidden = false;
                srcEl.href = data.source_url;
                srcEl.textContent = data.source_url;
              } else {
                srcEl.hidden = true;
              }
            }
          }
        }

        var warningsWrap = q("[data-hw-import-warnings]");
        var warningsList = q("[data-hw-import-warnings-list]");
        if (warningsWrap && warningsList) {
          warningsList.innerHTML = "";
          if (data.warnings && data.warnings.length) {
            warningsWrap.hidden = false;
            data.warnings.forEach(function (w) {
              var li = document.createElement("li");
              li.textContent = w;
              warningsList.appendChild(li);
            });
          } else {
            warningsWrap.hidden = true;
          }
        }

        var dupWrap = q("[data-hw-import-duplicate]");
        if (dupWrap && data.duplicate) {
          dupWrap.hidden = false;
          var dupMsg = q("[data-hw-import-duplicate-msg]");
          if (dupMsg) dupMsg.textContent = data.duplicate.message + ' ("' + (data.duplicate.title || "") + '")';
        }
        var dupDismiss = q("[data-hw-import-duplicate-dismiss]");
        if (dupDismiss) {
          dupDismiss.addEventListener("click", function () {
            if (dupWrap) dupWrap.hidden = true;
          });
        }

        var chapterList = q("[data-hw-import-chapter-list]");
        if (chapterList) {
          chapterList.innerHTML = "";
          (data.chapters || []).forEach(function (ch, idx) {
            var row = document.createElement("div");
            var isEmpty = Number(ch.word_count || 0) <= 0;
            row.className = "hw-import__chapter-row"
              + (ch.needs_review ? " hw-import__chapter-row--review" : "")
              + (isEmpty ? " hw-import__chapter-row--empty" : "");
            row.setAttribute("role", "listitem");
            var reason = (ch.review_reason || "").replace(/</g, "&lt;").replace(/"/g, "&quot;");
            row.innerHTML =
              '<label class="hw-import__chapter-check">' +
                '<input type="checkbox" checked data-hw-import-ch-include="' + idx + '" />' +
              '</label>' +
              '<div class="hw-import__chapter-main">' +
                '<div class="hw-import__chapter-top">' +
                  '<span class="hw-import__chapter-order">' + ch.order + '</span>' +
                  '<input type="text" class="hw-import__chapter-title-input" data-hw-import-ch-title="' + idx + '" value="' + (ch.title || "").replace(/"/g, "&quot;") + '" />' +
                  '<span class="hw-import__chapter-wc">' + fmt(ch.word_count) + ' words</span>' +
                  (ch.needs_review
                    ? '<span class="hw-import__chapter-flag" aria-hidden="true">&#9888;</span>'
                    : '<span class="hw-import__chapter-ok" aria-hidden="true">&#10003;</span>') +
                  '<button type="button" class="hw-import__chapter-preview-btn" data-hw-import-ch-preview="' + idx + '" aria-label="Preview">&#128065;</button>' +
                '</div>' +
                (ch.needs_review && reason
                  ? '<p class="hw-import__chapter-reason" data-hw-import-ch-reason="' + idx + '">' + reason + '</p>'
                  : '') +
                (isEmpty
                  ? '<p class="hw-import__chapter-empty-note">0 words — uncheck to exclude, or wait for download.</p>'
                  : '') +
              '</div>';
            chapterList.appendChild(row);
          });

          chapterList.addEventListener("click", function (e) {
            var previewBtn = e.target.closest("[data-hw-import-ch-preview]");
            if (!previewBtn) return;
            var idx = Number(previewBtn.getAttribute("data-hw-import-ch-preview"));
            var ch = (data.chapters || [])[idx];
            if (!ch) return;
            var reasonLine = ch.review_reason ? ("\nReason: " + ch.review_reason + "\n") : "\n";
            alert(ch.title + reasonLine + "\n" + (ch.preview || "(no preview available)"));
          });

          chapterList.addEventListener("change", function (e) {
            if (!e.target || !e.target.matches("[data-hw-import-ch-include]")) return;
            refreshCommitGate();
          });
        }

        function refreshCommitGate() {
          var emptyBannerEl = q("[data-hw-import-empty-banner]");
          var ownershipCheckEl = q("[data-hw-import-ownership]");
          var commitBtnEl = q("[data-hw-import-commit]");
          var emptyChecked = 0;
          qa("[data-hw-import-ch-include]").forEach(function (cb) {
            if (!cb.checked) return;
            var idx = Number(cb.getAttribute("data-hw-import-ch-include"));
            var ch = (importState.parsed && importState.parsed.chapters) ? importState.parsed.chapters[idx] : null;
            if (ch && Number(ch.word_count || 0) <= 0) emptyChecked++;
          });
          var pending = Number((importState.parsed && importState.parsed.bodies_pending) || 0);
          if (emptyBannerEl) emptyBannerEl.hidden = !(emptyChecked > 0 && pending <= 0);
          if (commitBtnEl) {
            var ownershipOk = !!(ownershipCheckEl && ownershipCheckEl.checked && importState.attested);
            commitBtnEl.disabled = !ownershipOk || (emptyChecked > 0 && pending <= 0);
          }
        }
        importState.refreshCommitGate = refreshCommitGate;

        setOwnershipStatus("unverified");

        var ownershipCheck = q("[data-hw-import-ownership]");
        var commitBtn = q("[data-hw-import-commit]");
        if (ownershipCheck && commitBtn) {
          ownershipCheck.addEventListener("change", function () {
            if (!ownershipCheck.checked) {
              commitBtn.disabled = true;
              importState.attested = false;
              return;
            }
            attestRightsIfNeeded().then(function (ok) {
              importState.attested = !!ok;
              refreshCommitGate();
            });
          });
        }
        refreshCommitGate();
      }

      /* ─── Verification challenge ─────────────────────────────── */
      var verifyMethod = q("[data-hw-import-verify-method]");
      var verifyUrlLabel = q("[data-hw-import-verify-url-label]");
      var verifyStartBtn = q("[data-hw-import-verify-start]");
      var verifyCheckBtn = q("[data-hw-import-verify-check]");
      var verifyTokenWrap = q("[data-hw-import-verify-token-wrap]");
      var verifyTokenText = q("[data-hw-import-verify-token]");
      var verifyTokenHelp = q("[data-hw-import-verify-token-help]");
      var verifyErr = q("[data-hw-import-error-verification]");
      var verifyWrap = q("[data-hw-import-verification]");

      if (verifyWrap && cfg.importConfig && cfg.importConfig.verificationEnabled === false) {
        verifyWrap.hidden = true;
      }

      if (verifyMethod && verifyUrlLabel) {
        verifyMethod.addEventListener("change", function () {
          verifyUrlLabel.textContent = verifyMethod.value === "chapter_token" ? "Chapter URL" : "Profile URL";
        });
      }

      if (verifyStartBtn) {
        verifyStartBtn.addEventListener("click", function () {
          if (!importState.token) return;
          var platform = (q("[data-hw-import-verify-platform]") || {}).value || "wordpress";
          var method = (q("[data-hw-import-verify-method]") || {}).value || "profile_token";
          var url = (q("[data-hw-import-verify-url]") || {}).value || "";
          if (!/^https?:\/\//i.test(url)) {
            if (verifyErr) {
              verifyErr.textContent = "Enter a valid verification URL.";
              verifyErr.hidden = false;
            }
            return;
          }
          if (verifyErr) verifyErr.hidden = true;
          var fd = new FormData();
          fd.append("token", importState.token);
          fd.append("platform", platform);
          fd.append("method", method);
          fd.append(method === "chapter_token" ? "chapter_url" : "profile_url", url);
          postAjax(cfg.actions.importStartVerification, fd).then(function (json) {
            if (!json || !json.success) {
              if (verifyErr) {
                verifyErr.textContent = (json && json.data && json.data.message) || "Could not start verification.";
                verifyErr.hidden = false;
              }
              return;
            }
            importState.verificationChallengeId = json.data.challenge_id || "";
            importState.verificationToken = json.data.token_text || "";
            setOwnershipStatus("proof_pending", "Verification challenge started. Add the token to source, then check.");
            if (verifyTokenWrap) verifyTokenWrap.hidden = false;
            if (verifyTokenText) verifyTokenText.textContent = importState.verificationToken;
            if (verifyTokenHelp) verifyTokenHelp.textContent = json.data.instructions || "";
            if (verifyCheckBtn) verifyCheckBtn.disabled = !importState.verificationChallengeId;
          }).catch(function () {
            if (verifyErr) {
              verifyErr.textContent = "Network error while starting verification.";
              verifyErr.hidden = false;
            }
          });
        });
      }

      if (verifyCheckBtn) {
        verifyCheckBtn.addEventListener("click", function () {
          if (!importState.token || !importState.verificationChallengeId) return;
          var fd = new FormData();
          fd.append("token", importState.token);
          fd.append("challenge_id", importState.verificationChallengeId);
          postAjax(cfg.actions.importCheckVerification, fd).then(function (json) {
            if (!json || !json.success) {
              if (verifyErr) {
                verifyErr.textContent = (json && json.data && json.data.message) || "Verification did not pass yet.";
                verifyErr.hidden = false;
              }
              return;
            }
            if (verifyErr) verifyErr.hidden = true;
            setOwnershipStatus(json.data && json.data.ownership_status ? json.data.ownership_status : "proof_verified");
          }).catch(function () {
            if (verifyErr) {
              verifyErr.textContent = "Network error while checking verification.";
              verifyErr.hidden = false;
            }
          });
        });
      }

      /* ─── Commit to draft ─────────────────────────────────────── */

      var commitBtn = q("[data-hw-import-commit]");
      if (commitBtn) {
        commitBtn.addEventListener("click", function () {
          if (importState.busy || !importState.token) return;

          var ownershipCheck = q("[data-hw-import-ownership]");
          var ownershipErr = q("[data-hw-import-error-ownership]");
          if (!ownershipCheck || !ownershipCheck.checked) {
            if (ownershipErr) {
              ownershipErr.textContent = "You must confirm ownership before creating a draft.";
              ownershipErr.hidden = false;
            }
            return;
          }
          if (ownershipErr) ownershipErr.hidden = true;

          var emptyChecked = 0;
          qa("[data-hw-import-ch-include]").forEach(function (cb) {
            if (!cb.checked) return;
            var idx = Number(cb.getAttribute("data-hw-import-ch-include"));
            var ch = (importState.parsed && importState.parsed.chapters) ? importState.parsed.chapters[idx] : null;
            if (ch && Number(ch.word_count || 0) <= 0) emptyChecked++;
          });
          if (emptyChecked > 0 && Number((importState.parsed && importState.parsed.bodies_pending) || 0) <= 0) {
            var emptyBanner = q("[data-hw-import-empty-banner]");
            if (emptyBanner) emptyBanner.hidden = false;
            showError("Cannot create a draft while checked chapters have 0 words. Uncheck empty chapters first.");
            return;
          }

          attestRightsIfNeeded().then(function (attestedOk) {
            if (!attestedOk) {
              importState.busy = false;
              commitBtn.disabled = false;
              commitBtn.textContent = "Create HearthWrite Draft";
              if (ownershipErr) {
                ownershipErr.textContent = "Could not record rights attestation. Please try again.";
                ownershipErr.hidden = false;
              }
              return;
            }

            importState.busy = true;
            commitBtn.disabled = true;
            commitBtn.textContent = "Creating draft...";

            var fd = new FormData();
            fd.append("token", importState.token);
            fd.append("title", (q("[data-hw-import-title]") && q("[data-hw-import-title]").value.trim()) || "");
            fd.append("description", (q("[data-hw-import-description]") && q("[data-hw-import-description]").value.trim()) || "");
            fd.append("ownership_confirmed", "1");

            qa("[data-hw-import-ch-include]").forEach(function (cb) {
              var idx = cb.getAttribute("data-hw-import-ch-include");
              fd.append("chapters[" + idx + "][include]", cb.checked ? "1" : "0");
              var titleInput = q('[data-hw-import-ch-title="' + idx + '"]');
              if (titleInput) {
                fd.append("chapters[" + idx + "][title]", titleInput.value.trim());
              }
            });

            postAjax(cfg.actions.importCommitDraft, fd)
              .then(function (json) {
                importState.busy = false;
                if (!json || !json.success) {
                  commitBtn.disabled = false;
                  commitBtn.textContent = "Create HearthWrite Draft";
                  showError((json && json.data && json.data.message) || "Could not create the draft.");
                  return;
                }
                showStep("complete");
                var msg = q("[data-hw-import-complete-msg]");
                if (msg) {
                  var baseMsg = json.data.message || "Story draft created.";
                  if (json.data.publish_gate === "review_required") {
                    baseMsg += " Publishing review is required before public release.";
                  } else if (json.data.publish_gate === "blocked") {
                    baseMsg += " Publishing is temporarily blocked pending ownership review.";
                  }
                  msg.textContent = baseMsg;
                }
                var link = q("[data-hw-import-complete-link]");
                if (link) {
                  link.href = json.data.chapters_url || json.data.redirect || "#";
                  link.textContent = "Open chapters";
                }
                var manage = q("[data-hw-import-complete-manage]");
                var verifyNote = q("[data-hw-import-complete-verify]");
                if (manage && json.data.manage_url) {
                  manage.hidden = false;
                  manage.href = json.data.manage_url;
                }
                if (verifyNote) {
                  if (json.data.verify_hint) {
                    verifyNote.hidden = false;
                    verifyNote.textContent = json.data.verify_hint;
                  } else {
                    verifyNote.hidden = true;
                  }
                }
              })
              .catch(function () {
                importState.busy = false;
                commitBtn.disabled = false;
                commitBtn.textContent = "Create HearthWrite Draft";
                showError("Network error. Please try again.");
              });
          });
        });
      }

    })();
  }

  /* ═══════════════════════════════════════════════════════════════════
     Legacy Fresh Workflow (preserved for non-import flows)
     ═══════════════════════════════════════════════════════════════════ */

  if (!workflowRoot || !cfg.ajaxUrl) return;

  var flow = workflowRoot.getAttribute("data-hw-cs-flow") || "fresh";
  if (flow === "import") return;

  var state = {
    mode: "fresh",
    primaryGenre: 0,
    secondaryGenres: [],
    selectedTags: [],
    selectedWarnings: [],
    mature: false,
    coverBlob: null
  };
  var tagsGrouped = {};
  try {
    tagsGrouped = JSON.parse(workflowRoot.getAttribute("data-hw-cs-tags-grouped") || "{}");
  } catch (e) {
    tagsGrouped = {};
  }

  function q(s, p) { return (p || workflowRoot).querySelector(s); }
  function qa(s, p) { return Array.prototype.slice.call((p || workflowRoot).querySelectorAll(s)); }
  function fmt(n) { return Number(n || 0).toLocaleString(); }

  function showToast(m, err) {
    var t = q("[data-hw-cs-toast]");
    if (!t) return;
    t.textContent = m;
    t.hidden = false;
    t.classList.toggle("is-error", !!err);
    clearTimeout(showToast._t);
    showToast._t = setTimeout(function () { t.hidden = true; }, 3600);
  }

  function setError(k, m) {
    var el = q('[data-hw-cs-error="' + k + '"]');
    if (!el) return;
    el.textContent = m || "";
    el.hidden = !m;
  }

  function clearErrors() {
    qa("[data-hw-cs-error]").forEach(function (x) {
      x.hidden = true;
      x.textContent = "";
    });
  }

  function syncCounters() {
    var t = q("[data-hw-cs-title]");
    var d = q("[data-hw-cs-description]");
    if (t && q('[data-hw-cs-counter="title"]')) {
      q('[data-hw-cs-counter="title"]').textContent = t.value.length + " / " + ((cfg.limits && cfg.limits.titleMax) || 120);
    }
    if (d && q('[data-hw-cs-counter="description"]')) {
      q('[data-hw-cs-counter="description"]').textContent = d.value.length + " / " + ((cfg.limits && cfg.limits.descriptionMax) || 300);
    }
  }

  function syncPrimaryGenre() {
    qa("[data-hw-cs-primary-genre]").forEach(function (btn) {
      btn.classList.toggle("is-selected", Number(btn.getAttribute("data-hw-cs-primary-genre")) === state.primaryGenre);
    });
    var input = q("[data-hw-cs-primary-genre-input]");
    if (input) input.value = state.primaryGenre ? String(state.primaryGenre) : "";
  }

  function syncSecondaryGenres() {
    qa("[data-hw-cs-secondary-genre]").forEach(function (btn) {
      var id = Number(btn.getAttribute("data-hw-cs-secondary-genre"));
      var active = state.secondaryGenres.indexOf(id) >= 0;
      btn.classList.toggle("is-selected", active);
      btn.disabled = (id === state.primaryGenre) || (!active && state.secondaryGenres.length >= 3);
    });
    if (q("[data-hw-cs-secondary-count]")) {
      q("[data-hw-cs-secondary-count]").textContent = state.secondaryGenres.length + " / 3";
    }
    var hidden = q("[data-hw-cs-secondary-hidden]");
    if (hidden) {
      hidden.innerHTML = "";
      state.secondaryGenres.forEach(function (id) {
        var i = document.createElement("input");
        i.type = "hidden";
        i.name = "secondary_genres[]";
        i.value = String(id);
        hidden.appendChild(i);
      });
    }
  }

  function syncPlannedStatus() {
    var hidden = q("[data-hw-planned-status-value]");
    var v = hidden ? hidden.value : "ongoing";
    qa("[data-hw-planned-status]").forEach(function (btn) {
      btn.classList.toggle("is-selected", btn.getAttribute("data-hw-planned-status") === v);
    });
  }

  function validateFresh() {
    clearErrors();
    var ok = true;
    if (!q("[data-hw-cs-title]") || !q("[data-hw-cs-title]").value.trim()) {
      setError("title", "Story title is required.");
      ok = false;
    }
    if (!q("[data-hw-cs-description]") || !q("[data-hw-cs-description]").value.trim()) {
      setError("description", "Short description is required.");
      ok = false;
    }
    if (!state.primaryGenre) {
      setError("primary_genre", "Primary genre is required.");
      ok = false;
    }
    return ok;
  }

  function buildPayload() {
    var fd = new FormData();
    fd.append("action", cfg.actions.saveDraft);
    fd.append("nonce", cfg.nonce);
    fd.append("mode", "fresh");
    fd.append("title", (q("[data-hw-cs-title]") && q("[data-hw-cs-title]").value.trim()) || "");
    fd.append("description", (q("[data-hw-cs-description]") && q("[data-hw-cs-description]").value.trim()) || "");
    fd.append("primary_genre", state.primaryGenre ? String(state.primaryGenre) : "");
    state.secondaryGenres.forEach(function (id) { fd.append("secondary_genres[]", String(id)); });
    state.selectedTags.forEach(function (tag) { fd.append("tag_ids[]", String(tag.id)); });
    state.selectedWarnings.forEach(function (w) { fd.append("warning_ids[]", String(w.id)); });
    fd.append("mature_content", state.mature ? "1" : "");
    fd.append("planned_status", (q("[data-hw-planned-status-value]") && q("[data-hw-planned-status-value]").value) || "ongoing");
    if (state.coverBlob) {
      fd.append("cover", state.coverBlob, state.coverBlob.name || "cover.jpg");
    }
    return fd;
  }

  function submitDraft() {
    if (!validateFresh()) {
      showToast((cfg.i18n && cfg.i18n.saveError) || "Please fix highlighted fields.", true);
      return;
    }
    showToast((cfg.i18n && cfg.i18n.saving) || "Saving draft…");
    fetch(cfg.ajaxUrl, { method: "POST", credentials: "same-origin", body: buildPayload() })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!json || !json.success) {
          if (json && json.data && json.data.errors) {
            Object.keys(json.data.errors).forEach(function (k) { setError(k, json.data.errors[k]); });
          }
          showToast((json && json.data && json.data.message) || "Could not save draft.", true);
          return;
        }
        showToast((json.data && json.data.message) || "Draft saved.");
        if (json.data && json.data.redirect) {
          setTimeout(function () { window.location.href = json.data.redirect; }, 900);
        }
      })
      .catch(function () { showToast("Draft save failed.", true); });
  }

  function initEvents() {
    qa("[data-hw-cs-primary-genre]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        state.primaryGenre = Number(btn.getAttribute("data-hw-cs-primary-genre"));
        state.secondaryGenres = state.secondaryGenres.filter(function (x) { return x !== state.primaryGenre; });
        syncPrimaryGenre();
        syncSecondaryGenres();
      });
    });
    qa("[data-hw-cs-secondary-genre]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var id = Number(btn.getAttribute("data-hw-cs-secondary-genre"));
        var ix = state.secondaryGenres.indexOf(id);
        if (ix >= 0) state.secondaryGenres.splice(ix, 1);
        else if (state.secondaryGenres.length < 3 && id !== state.primaryGenre) state.secondaryGenres.push(id);
        syncSecondaryGenres();
      });
    });
    qa("[data-hw-planned-status]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var g = btn.closest("[data-hw-planned-status-group]");
        if (!g) return;
        var h = q("[data-hw-planned-status-value]", g);
        if (h) h.value = btn.getAttribute("data-hw-planned-status") || "ongoing";
        syncPlannedStatus();
      });
    });

    if (q("[data-hw-cs-title]")) q("[data-hw-cs-title]").addEventListener("input", syncCounters);
    if (q("[data-hw-cs-description]")) q("[data-hw-cs-description]").addEventListener("input", syncCounters);

    var coverFile = q("[data-hw-cs-cover-file]");
    var coverDrop = q("[data-hw-cs-cover-drop]");
    function setCover(file) {
      if (!file || !file.type.match(/^image\/(jpeg|png|webp)$/i)) {
        showToast((cfg.i18n && cfg.i18n.coverType) || "Cover must be JPG, PNG, or WebP.", true);
        return;
      }
      if (file.size > ((cfg.limits && cfg.limits.coverMaxBytes) || 5242880)) {
        showToast((cfg.i18n && cfg.i18n.coverTooLarge) || "Cover must be 5MB or smaller.", true);
        return;
      }
      state.coverBlob = file;
      var reader = new FileReader();
      reader.onload = function () {
        var img = q("[data-hw-cs-cover-img]");
        var ph = q("[data-hw-cs-cover-placeholder]");
        if (img) { img.src = reader.result; img.hidden = false; }
        if (ph) ph.hidden = true;
      };
      reader.readAsDataURL(file);
    }
    if (q("[data-hw-cs-cover-choose]") && coverFile) {
      q("[data-hw-cs-cover-choose]").addEventListener("click", function () { coverFile.click(); });
    }
    if (coverFile) {
      coverFile.addEventListener("change", function () {
        if (coverFile.files && coverFile.files[0]) setCover(coverFile.files[0]);
      });
    }
    if (coverDrop) {
      coverDrop.addEventListener("dragover", function (e) { e.preventDefault(); coverDrop.classList.add("is-dragover"); });
      coverDrop.addEventListener("dragleave", function () { coverDrop.classList.remove("is-dragover"); });
      coverDrop.addEventListener("drop", function (e) {
        e.preventDefault();
        coverDrop.classList.remove("is-dragover");
        if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) setCover(e.dataTransfer.files[0]);
      });
    }

    if (q("[data-hw-cs-save-draft]")) q("[data-hw-cs-save-draft]").addEventListener("click", function () { submitDraft(); });
  }

  initEvents();
  syncCounters();
  syncPrimaryGenre();
  syncSecondaryGenres();
  syncPlannedStatus();
})();
