(function () {
  "use strict";
  var o = window.hwCreateStory || {},
    W = document.querySelector(
      "[data-hw-new-story-wizard][data-hw-cs-wizard-step='identity']",
    ),
    ee = document.querySelector("[data-hw-create-story]");
  if (W && o.ajaxUrl) {
    let e = function (a) {
        return W.querySelector(a);
      },
      t = function (a) {
        return Array.prototype.slice.call(W.querySelectorAll(a));
      },
      d = function (a) {
        var u = e(a);
        return u ? u.value.trim() : "";
      },
      c = function (a, u) {
        var h = e('[data-hw-new-story-error="' + a + '"]');
        h && ((h.textContent = u || ""), (h.hidden = !u));
      },
      l = function () {
        t("[data-hw-new-story-error]").forEach(function (a) {
          ((a.textContent = ""), (a.hidden = !0));
        });
      },
      s = function (a, u, h) {
        var q = e('[data-hw-new-story-counter="' + a + '"]');
        q && (q.textContent = u + " / " + h);
      },
      p = function () {
        (s("title", d("[data-hw-new-story-title]").length, 120),
          s("subtitle", d("[data-hw-new-story-subtitle]").length, 160),
          s("synopsis", d("[data-hw-new-story-synopsis]").length, 2e3));
      },
      g = function (a) {
        if (!Ce) return;
        Ce.textContent = a || "";
        var wrap = Ce.closest(".m2o-auto");
        if (wrap) wrap.hidden = !a;
      },
      refreshSaved = function () {
        var payload = P();
        var genreOn = document.querySelector("[data-hw-new-story-primary-genre].is-active, [data-hw-new-story-primary-genre].on");
        var tagOn = document.querySelectorAll("[data-hw-new-story-tag].is-active, [data-hw-new-story-tag].on");
        var rows = {
          title: { done: payload.title !== "", value: payload.title !== "" ? "Done" : "Needed" },
          synopsis: { done: payload.synopsis !== "", value: payload.synopsis !== "" ? "Done" : "Needed" },
          primary_genre: { done: !!(genreOn || (payload.primary_genre && payload.primary_genre !== "0")), value: (genreOn || (payload.primary_genre && payload.primary_genre !== "0")) ? "Done" : "Needed" },
          tags: { done: tagOn.length > 0, value: String(tagOn.length) },
          hook_rating: { done: payload.subtitle !== "" && payload.content_rating !== "", value: payload.subtitle !== "" && payload.content_rating !== "" ? "Done" : "To publish" },
        };
        Object.keys(rows).forEach(function (key) {
          var row = W.querySelector('[data-hw-cs-saved="' + key + '"]');
          if (!row) return;
          row.classList.toggle("todo", !rows[key].done);
          var value = row.querySelector("[data-hw-cs-saved-value]");
          if (value) value.textContent = rows[key].value;
        });
      },
      N = function (a) {
        var u = parseInt(String(a || "0"), 10) || 0;
        if (!(u <= 0)) {
          var h = document.querySelector("[data-hw-new-story-wizard]");
          h && h.setAttribute("data-hw-new-story-id", String(u));
        }
      },
      P = function () {
        var a = document.querySelector("[data-hw-new-story-wizard]");
        return {
          story_id: (a && a.getAttribute("data-hw-new-story-id")) || "0",
          title: d("[data-hw-new-story-title]"),
          subtitle: d("[data-hw-new-story-subtitle]"),
          synopsis: d("[data-hw-new-story-synopsis]"),
          language: d("[data-hw-new-story-language]") || "english",
          story_status: d("[data-hw-new-story-status-input]") || "draft",
          content_rating: d("[data-hw-new-story-rating]"),
          content_warnings: M.slice(),
          original_language: d("[data-hw-new-story-original-language]"),
          alternate_title: d("[data-hw-new-story-alternate-title]"),
          primary_genre: (function () {
            var g = document.querySelector("[data-hw-new-story-primary-genre-input]");
            return g ? g.value : "";
          })(),
          tag_ids: Array.prototype.map.call(
            document.querySelectorAll("[data-hw-new-story-tag].is-active"),
            function (el) {
              return el.getAttribute("data-hw-new-story-tag") || "";
            }
          ),
          context: W.getAttribute("data-hw-cs-context") || "",
          onboarding_nonce:
            W.getAttribute("data-hw-cs-onboarding-nonce") || "",
        };
      },
      y = function (a) {
        ((e("[data-hw-new-story-status-input]").value = a),
          t("[data-hw-new-story-status]").forEach(function (u) {
            u.classList.toggle(
              "is-active",
              u.getAttribute("data-hw-new-story-status") === a,
            );
          }));
      },
      f = function (a) {
        return (a || "").trim().replace(/\s+/g, " ");
      },
      k = function (a) {
        var u = f(a);
        u && (M.indexOf(u) >= 0 || (M.push(u), E(), $()));
      },
      w = function (a) {
        ((M = M.filter(function (u) {
          return u !== a;
        })),
          t("[data-hw-new-story-warning-preset]").forEach(function (u) {
            (u.getAttribute("data-hw-new-story-warning-preset") || "") === a &&
              u.classList.remove("is-active");
          }),
          E(),
          $());
      },
      E = function () {
        he &&
          ((he.innerHTML = ""),
          M.forEach(function (a) {
            var u = document.createElement("button");
            ((u.type = "button"),
              (u.className = "m2-tag on"),
              u.setAttribute("data-hw-new-story-warning", a),
              (u.textContent = a));
            var h = document.createElement("span");
            ((h.className = ""),
              h.setAttribute("aria-hidden", "true"),
              (h.textContent = "×"),
              u.appendChild(h),
              u.addEventListener("click", function () {
                w(a);
              }),
              he.appendChild(u));
          }));
      },
      G = function (a, u) {
        var h = new FormData();
        h.append("action", a);
        h.append("nonce", o.nonce || "");
        Object.keys(u || {}).forEach(function (q) {
          var I = u[q];
          Array.isArray(I)
            ? I.forEach(function (de) {
                h.append(q + "[]", de);
              })
            : h.append(q, I == null ? "" : String(I));
        });
        if (ee && ee.getAttribute("data-hw-cs-context") === "onboarding") {
          if (!h.has("context")) h.append("context", "onboarding");
          if (!h.has("onboarding_nonce")) {
            h.append(
              "onboarding_nonce",
              ee.getAttribute("data-hw-cs-onboarding-nonce") || "",
            );
          }
        }
        return fetch(o.ajaxUrl, {
          method: "POST",
          credentials: "same-origin",
          body: h,
        }).then(function (q) {
          return q.json();
        });
      },
      O = function () {
        var a = P();
        return !!(a.title && a.synopsis);
      },
      ie = function () {
        var a = P();
        return (
          g("Saving..."),
          G(
            (o.actions && o.actions.identityAutosave) ||
              "hw_cs_identity_autosave",
            a,
          )
            .then(function (u) {
              if (!u || !u.success) {
                g("Autosave failed");
                return;
              }
              g("Saved just now");
            })
            .catch(function () {
              g("Autosave failed");
            })
        );
      },
      $ = function () {
        (g("Editing..."),
          clearTimeout(Ee),
          (Ee = setTimeout(function () {
            ie();
          }, 900)));
      },
      oe = function () {
        return (
          l(),
          g("Saving draft..."),
          G(
            (o.actions && o.actions.identitySaveDraft) ||
              "hw_cs_identity_save_draft",
            P(),
          )
            .then(function (a) {
              if (!a || !a.success) {
                (g("Draft save failed"),
                  a &&
                    a.data &&
                    a.data.errors &&
                    Object.keys(a.data.errors).forEach(function (u) {
                      c(u, a.data.errors[u]);
                    }));
                return;
              }
              (N(a.data && a.data.story_id),
                refreshSaved(),
                a.data && a.data.redirect
                  ? (window.location.href = a.data.redirect)
                  : g("Draft saved"));
            })
            .catch(function () {
              g("Draft save failed");
            })
        );
      },
      J = function (a) {
        g(O() ? "Saving..." : "Saving progress...");
        var u = P();
        return (
          a && (u.target_step = String(a)),
          G(
            (o.actions && o.actions.identityNextStep) ||
              "hw_cs_identity_next_step",
            u,
          )
            .then(function (h) {
              return !h || !h.success
                ? (g("Could not continue"), null)
                : (N(h.data && h.data.story_id),
                  h.data && h.data.redirect
                    ? ((window.location.href = h.data.redirect), h)
                    : (g("Saved"), h));
            })
            .catch(function () {
              return (g("Navigation failed"), null);
            })
        );
      };
    var Ee = null,
      he = W.querySelector("[data-hw-new-story-warning-list]"),
      Y = W.querySelector("[data-hw-new-story-warning-input]"),
      Ke = W.querySelectorAll("[data-hw-new-story-save-draft]"),
      $e = W.querySelectorAll("[data-hw-new-story-next]"),
      Ce = W.querySelector("[data-hw-new-story-autosave]"),
      M = [];
    (t("[data-hw-new-story-status]").forEach(function (a) {
      a.addEventListener("click", function () {
        (y(a.getAttribute("data-hw-new-story-status") || "draft"), $());
      });
    }),
      t("[data-hw-new-story-warning-preset]").forEach(function (a) {
        a.addEventListener("click", function () {
          var u = a.getAttribute("data-hw-new-story-warning-preset") || "";
          M.indexOf(u) >= 0
            ? (w(u), a.classList.remove("is-active"))
            : (k(u), a.classList.add("is-active"));
        });
      }),
      Y &&
        Y.addEventListener("keydown", function (a) {
          a.key === "Enter" && (a.preventDefault(), k(Y.value), (Y.value = ""));
        }));
    var ke = e("[data-hw-new-story-warning-add]");
    ke &&
      Y &&
      ke.addEventListener("click", function () {
        (k(Y.value), (Y.value = ""));
      });
    var ae = e("[data-hw-new-story-advanced-toggle]");
    (ae &&
      ae.addEventListener("click", function () {
        var a = e("#hw-new-story-advanced-panel"),
          u = ae.getAttribute("aria-expanded") === "true";
        (ae.setAttribute("aria-expanded", u ? "false" : "true"),
          a && (a.hidden = u));
      }),
      (W.hwRefreshSaved = refreshSaved),
      [
        "[data-hw-new-story-title]",
        "[data-hw-new-story-subtitle]",
        "[data-hw-new-story-synopsis]",
        "[data-hw-new-story-language]",
        "[data-hw-new-story-rating]",
        "[data-hw-new-story-original-language]",
        "[data-hw-new-story-alternate-title]",
      ].forEach(function (a) {
        var u = e(a);
        u &&
          (          u.addEventListener("input", function () {
            (p(), refreshSaved(), $());
          }),
          u.addEventListener("change", $));
      }),
      Ke.forEach(function (a) {
        a.addEventListener("click", oe);
      }),
      $e.forEach(function (a) {
        a.addEventListener("click", function () {
          J("genre-discovery");
        });
      }),
      Array.prototype.forEach.call(
        document.querySelectorAll("[data-hw-cs-step-link]"),
        function (a) {
          a.addEventListener("click", function (u) {
            var h = a.getAttribute("data-hw-cs-step-link") || "";
            !h || h === "identity" || (u.preventDefault(), J(h));
          });
        },
      ));
    try {
      var Le = JSON.parse(W.getAttribute("data-hw-new-story-warnings") || "[]");
      Array.isArray(Le) && (M = Le.map(f).filter(Boolean));
    } catch {
      M = [];
    }
    (t("[data-hw-new-story-warning-preset]").forEach(function (a) {
      var u = a.getAttribute("data-hw-new-story-warning-preset") || "";
      a.classList.toggle("is-active", M.indexOf(u) >= 0);
    }),
      E(),
      p());
  }
  var D = document.querySelector("[data-hw-new-story-genre]");
  (D &&
    o.ajaxUrl &&
    (function () {
      var e = document.querySelector("[data-hw-new-story-wizard]"),
        t = e ? e.querySelector("[data-hw-new-story-autosave]") : null,
        d = D.querySelector("[data-hw-new-story-primary-genre-input]");
      function c(f, k) {
        var w = D.querySelector('[data-hw-new-story-error="' + f + '"]');
        w && ((w.textContent = k || ""), (w.hidden = !k));
      }
      function l() {
        Array.prototype.forEach.call(
          D.querySelectorAll("[data-hw-new-story-error]"),
          function (f) {
            ((f.textContent = ""), (f.hidden = !0));
          },
        );
      }
      function s(f) {
        t && (t.textContent = f);
      }
      function p() {
        return (d && parseInt(d.value || "0", 10)) || 0;
      }
      function g() {
        return Array.prototype.map
          .call(
            D.querySelectorAll("[data-hw-new-story-secondary-genre].is-active"),
            function (f) {
              return (
                parseInt(
                  f.getAttribute("data-hw-new-story-secondary-genre") || "0",
                  10,
                ) || 0
              );
            },
          )
          .filter(Boolean);
      }
      function N() {
        return Array.prototype.map
          .call(
            D.querySelectorAll("[data-hw-new-story-tag].is-active"),
            function (f) {
              return (
                parseInt(f.getAttribute("data-hw-new-story-tag") || "0", 10) ||
                0
              );
            },
          )
          .filter(Boolean);
      }
      function P() {
        var f = p();
        Array.prototype.forEach.call(
          D.querySelectorAll("[data-hw-new-story-secondary-genre]"),
          function (k) {
            var w =
                parseInt(
                  k.getAttribute("data-hw-new-story-secondary-genre") || "0",
                  10,
                ) || 0,
              E = w === f && f > 0;
            ((k.disabled = E), E && k.classList.remove("is-active"));
          },
        );
      }
      (Array.prototype.forEach.call(
        D.querySelectorAll("[data-hw-new-story-primary-genre]"),
        function (f) {
          f.addEventListener("click", function () {
            var k =
              parseInt(
                f.getAttribute("data-hw-new-story-primary-genre") || "0",
                10,
              ) || 0;
            (Array.prototype.forEach.call(
              D.querySelectorAll("[data-hw-new-story-primary-genre]"),
              function (w) {
                var on = w === f;
                w.classList.toggle("is-active", on);
                w.classList.toggle("on", on);
                w.setAttribute("aria-pressed", on ? "true" : "false");
              },
            ),
              d && (d.value = String(k)),
              l(),
              P(),
              e && e.hwRefreshSaved && e.hwRefreshSaved());
          });
        },
      ),
        Array.prototype.forEach.call(
          D.querySelectorAll("[data-hw-new-story-secondary-genre]"),
          function (f) {
            f.addEventListener("click", function () {
              if (!f.disabled) {
                var k = D.querySelectorAll(
                  "[data-hw-new-story-secondary-genre].is-active",
                );
                if (!f.classList.contains("is-active") && k.length >= 3) {
                  c(
                    "secondary_genres",
                    "You can select up to 3 secondary genres.",
                  );
                  return;
                }
                (f.classList.toggle("is-active"),
                  f.classList.toggle("on", f.classList.contains("is-active")),
                  f.setAttribute("aria-pressed", f.classList.contains("is-active") ? "true" : "false"),
                  l());
              }
            });
          },
        ),
        Array.prototype.forEach.call(
          (e || document).querySelectorAll("[data-hw-new-story-tag]"),
          function (f) {
            f.addEventListener("click", function () {
              f.classList.toggle("is-active");
              f.classList.toggle("on", f.classList.contains("is-active"));
              f.setAttribute("aria-pressed", f.classList.contains("is-active") ? "true" : "false");
              var countEl = (e || document).querySelector("[data-hw-new-story-tag-count]");
              if (countEl) {
                var root = e || document;
                var allTags = root.querySelectorAll("[data-hw-new-story-tag]");
                var onTags = root.querySelectorAll("[data-hw-new-story-tag].is-active");
                countEl.textContent = onTags.length + " of " + allTags.length;
              }
              if (e && e.hwRefreshSaved) e.hwRefreshSaved();
            });
          },
        ));
      function y(f) {
        l();
        var k = p();
        s("Saving...");
        var w = new FormData();
        (w.append(
          "action",
          (o.actions && o.actions.genreNextStep) || "hw_cs_genre_next_step",
        ),
          w.append("nonce", o.nonce || ""),
          w.append(
            "story_id",
            (e && e.getAttribute("data-hw-new-story-id")) || "0",
          ),
          w.append("primary_genre", String(k)),
          w.append("target_step", f || "branding"),
          g().forEach(function (E) {
            w.append("secondary_genres[]", String(E));
          }),
          N().forEach(function (E) {
            w.append("tag_ids[]", String(E));
          }),
          fetch(o.ajaxUrl, {
            method: "POST",
            credentials: "same-origin",
            body: w,
          })
            .then(function (E) {
              return E.json();
            })
            .then(function (E) {
              if (!E || !E.success) {
                s("Could not continue");
                return;
              }
              if (
                (E.data &&
                  E.data.story_id &&
                  e &&
                  e.setAttribute(
                    "data-hw-new-story-id",
                    String(E.data.story_id),
                  ),
                E.data && E.data.redirect)
              ) {
                window.location.href = E.data.redirect;
                return;
              }
              s("Saved");
            })
            .catch(function () {
              s("Navigation failed");
            }));
      }
      (Array.prototype.forEach.call(
        document.querySelectorAll("[data-hw-new-story-genre-next]"),
        function (f) {
          f.addEventListener("click", function () {
            y("branding");
          });
        },
      ),
        Array.prototype.forEach.call(
          document.querySelectorAll("[data-hw-cs-step-link]"),
          function (f) {
            f.addEventListener("click", function (k) {
              var w = f.getAttribute("data-hw-cs-step-link") || "",
                E = [
                  "identity",
                  "genre-discovery",
                  "branding",
                  "chapters",
                  "reader-experience",
                  "monetization",
                  "publishing",
                  "review-launch",
                ].indexOf(w);
              E <= 1 || (k.preventDefault(), y(w));
            });
          },
        ),
        P());
    })(),
    (function () {
      var e = document.querySelector("[data-hw-new-story-wizard]");
      if (!e) return;
      function t() {
        try {
          var l = e.getAttribute("data-hw-cs-wizard-gaps") || "[]",
            s = JSON.parse(l);
          return Array.isArray(s) ? s : [];
        } catch {
          return [];
        }
      }
      function d(l) {
        var s = {};
        (l.forEach(function (p) {
          p && p.step && (s[String(p.step)] = !0);
        }),
          Object.keys(s).forEach(function (p) {
            var g = document.querySelector(
              '[data-hw-cs-step-item="' + p + '"]',
            );
            if (g) {
              g.classList.add("is-incomplete");
            }
          }));
      }
      function c() {
        var l = document.querySelector("[data-hw-cs-gaps-banner]");
        (l &&
          ((l.hidden = !1),
          l.removeAttribute("hidden"),
          l.setAttribute("role", "alert"),
          l.classList.add("is-revealed", "is-pulse"),
          typeof l.scrollIntoView == "function" &&
            l.scrollIntoView({ behavior: "smooth", block: "center" }),
          window.setTimeout(function () {
            l.classList.remove("is-pulse");
          }, 1200)),
          d(t()));
        var s = e.querySelector("[data-hw-new-story-autosave]");
        s &&
          (s.textContent =
            "Finish required items before opening the Story Hub");
      }
      Array.prototype.forEach.call(
        document.querySelectorAll("[data-hw-cs-finish-blocked]"),
        function (l) {
          l.addEventListener("click", function (s) {
            (s.preventDefault(), c());
          });
        },
      );
    })(),
    (function () {
      var e = document.querySelector("[data-hw-cs-branding]");
      if (!e || !o.ajaxUrl) return;
      var t = document.querySelector("[data-hw-new-story-wizard]"),
        d = null,
        c = e.querySelector("[data-hw-cs-cover-file]"),
        l = e.querySelector("[data-hw-cs-cover-drop]"),
        s = e.querySelector("[data-hw-cs-branding-status]");
      function p(y) {
        s && (s.textContent = y);
      }
      function g(y) {
        if (y) {
          var f = /image\/(jpeg|png|webp)/i.test(y.type || "");
          if (!f) {
            p(
              (o.i18n && o.i18n.coverType) ||
                "Cover must be JPG, PNG, or WebP.",
            );
            return;
          }
          if (y.size > ((o.limits && o.limits.coverMaxBytes) || 5242880)) {
            p(
              (o.i18n && o.i18n.coverTooLarge) ||
                "Cover must be 5MB or smaller.",
            );
            return;
          }
          d = y;
          var k = e.querySelector("[data-hw-cs-cover-img]"),
            w = e.querySelector("[data-hw-cs-cover-placeholder]");
          (k && ((k.src = URL.createObjectURL(y)), (k.hidden = !1)),
            w && (w.hidden = !0),
            p("Cover ready — click Save & Continue."));
        }
      }
      var N = e.querySelector("[data-hw-cs-cover-choose]");
      (N &&
        c &&
        N.addEventListener("click", function () {
          c.click();
        }),
        c &&
          c.addEventListener("change", function () {
            c.files && c.files[0] && g(c.files[0]);
          }),
        l &&
          (l.addEventListener("dragover", function (y) {
            (y.preventDefault(), l.classList.add("is-dragover"));
          }),
          l.addEventListener("dragleave", function () {
            l.classList.remove("is-dragover");
          }),
          l.addEventListener("drop", function (y) {
            (y.preventDefault(),
              l.classList.remove("is-dragover"),
              y.dataTransfer &&
                y.dataTransfer.files &&
                y.dataTransfer.files[0] &&
                g(y.dataTransfer.files[0]));
          })));
      var P = document.querySelector("[data-hw-cs-branding-next]");
      P &&
        P.addEventListener("click", function () {
          p("Saving...");
          var y = new FormData();
          (y.append(
            "action",
            (o.actions && o.actions.brandingNextStep) ||
              "hw_cs_branding_next_step",
          ),
            y.append("nonce", o.nonce || ""),
            y.append(
              "story_id",
              (t && t.getAttribute("data-hw-new-story-id")) || "0",
            ),
            d && y.append("cover", d, d.name || "cover.jpg"),
            fetch(o.ajaxUrl, {
              method: "POST",
              credentials: "same-origin",
              body: y,
            })
              .then(function (f) {
                return f.json();
              })
              .then(function (f) {
                if (!f || !f.success) {
                  p((f && f.data && f.data.message) || "Save failed");
                  return;
                }
                f.data &&
                  f.data.redirect &&
                  (window.location.href = f.data.redirect);
              })
              .catch(function () {
                p("Save failed");
              }));
        });
    })(),
    (function () {
      var e = document.querySelector("[data-hw-cs-reader-exp]");
      if (!(!e || !o.ajaxUrl)) {
        var t = document.querySelector("[data-hw-new-story-wizard]"),
          d = e.querySelector("[data-hw-cs-reader-save]");
        d &&
          d.addEventListener("click", function () {
            var c = new FormData();
            (c.append(
              "action",
              (o.actions && o.actions.readerExperienceSave) ||
                "hw_cs_reader_experience_save",
            ),
              c.append("nonce", o.nonce || ""),
              c.append(
                "story_id",
                (t && t.getAttribute("data-hw-new-story-id")) || "0",
              ));
            var l = e.querySelector("[data-hw-cs-opt-comments]"),
              s = e.querySelector("[data-hw-cs-opt-ratings]");
            (l && l.checked && c.append("comments_enabled", "1"),
              s && s.checked && c.append("ratings_enabled", "1"),
              fetch(o.ajaxUrl, {
                method: "POST",
                credentials: "same-origin",
                body: c,
              })
                .then(function (p) {
                  return p.json();
                })
                .then(function (p) {
                  p &&
                    p.success &&
                    p.data &&
                    p.data.redirect &&
                    (window.location.href = p.data.redirect);
                }));
          });
      }
    })(),
    (function () {
      var e = document.querySelector("[data-hw-cs-monetization]");
      if (!(!e || !o.ajaxUrl)) {
        var t = document.querySelector("[data-hw-new-story-wizard]"),
          d = e.querySelector("[data-hw-cs-monetization-save]");
        d &&
          d.addEventListener("click", function () {
            var c = new FormData();
            (c.append(
              "action",
              (o.actions && o.actions.monetizationSave) ||
                "hw_cs_monetization_save",
            ),
              c.append("nonce", o.nonce || ""),
              c.append(
                "story_id",
                (t && t.getAttribute("data-hw-new-story-id")) || "0",
              ));
            var l = e.querySelector("[data-hw-cs-support-url]");
            (c.append("support_url", l ? l.value : ""),
              fetch(o.ajaxUrl, {
                method: "POST",
                credentials: "same-origin",
                body: c,
              })
                .then(function (s) {
                  return s.json();
                })
                .then(function (s) {
                  s &&
                    s.success &&
                    s.data &&
                    s.data.redirect &&
                    (window.location.href = s.data.redirect);
                }));
          });
      }
    })());
  var ve = document.querySelector("[data-hw-import-root]");
  if (
    (ve &&
      o.ajaxUrl &&
      (function () {
        var e = {
          method: "file",
          file: null,
          token: null,
          parsed: null,
          busy: !1,
          attested: !1,
          ownershipStatus: "unverified",
          verificationChallengeId: "",
          verificationToken: "",
        };
        function t(r) {
          return ve.querySelector(r);
        }
        function d(r) {
          return Array.prototype.slice.call(ve.querySelectorAll(r));
        }
        function c(r) {
          return Number(r || 0).toLocaleString();
        }
        function l(r) {
          d("[data-hw-import-step]").forEach(function (n) {
            n.hidden = n.getAttribute("data-hw-import-step") !== r;
          });
        }
        function s(r) {
          var n = t("[data-hw-import-error]");
          n && ((n.textContent = r || ""), (n.hidden = !r));
        }
        function p(r, n) {
          var i = t('[data-hw-import-stage="' + r + '"]');
          i &&
            (i.classList.remove("is-done", "is-active", "is-pending"),
            i.classList.add("is-" + n));
        }
        function g(r) {
          var n = t("[data-hw-import-progress-fill]"),
            i = n && n.parentElement;
          (n && (n.style.width = Math.max(0, Math.min(100, r)) + "%"),
            i && i.setAttribute("aria-valuenow", String(Math.round(r))));
        }
        function N(r) {
          l("processing");
          var n = [
            "upload",
            "analyze",
            "extract-meta",
            "extract-chapters",
            "prepare",
          ];
          (n.forEach(function (i) {
            p(i, "pending");
          }),
            p("upload", "active"),
            g(10),
            setTimeout(function () {
              (p("upload", "done"), p("analyze", "active"), g(30));
            }, 300),
            setTimeout(function () {
              (p("analyze", "done"), p("extract-meta", "active"), g(50));
            }, 600),
            setTimeout(function () {
              (p("extract-meta", "done"),
                p("extract-chapters", "active"),
                g(70));
            }, 900),
            setTimeout(function () {
              r();
            }, 1e3));
        }
        function P() {
          (p("extract-chapters", "done"),
            p("prepare", "active"),
            g(90),
            setTimeout(function () {
              (p("prepare", "done"), g(100));
            }, 200));
        }
        function y(r, n) {
          return (
            n.append("action", r),
            n.append("nonce", o.nonce || ""),
            fetch(o.ajaxUrl, {
              method: "POST",
              credentials: "same-origin",
              body: n,
            }).then(function (i) {
              return i.json();
            })
          );
        }
        function f(r, n) {
          e.ownershipStatus = r || "unverified";
          var i = t("[data-hw-import-status-badge]"),
            _ = t("[data-hw-import-status-note]");
          (i &&
            (i.classList.remove("is-unverified", "is-pending", "is-verified"),
            r === "proof_verified" || r === "oauth_verified"
              ? (i.classList.add("is-verified"), (i.textContent = "Verified"))
              : r === "proof_pending"
                ? (i.classList.add("is-pending"), (i.textContent = "Pending"))
                : (i.classList.add("is-unverified"),
                  (i.textContent = "Unverified"))),
            _ &&
              (_.textContent =
                n ||
                (r === "proof_verified" || r === "oauth_verified"
                  ? "Ownership verified."
                  : "Complete attestation, then verify ownership to improve publishing trust.")));
        }
        function k() {
          if (e.attested) return Promise.resolve(!0);
          var r = t("[data-hw-import-ownership]");
          if (!r || !r.checked) return Promise.resolve(!1);
          var n = new FormData();
          return (
            n.append("token", e.token || ""),
            n.append("attestation_accepted", "1"),
            n.append("attestation_version", "v1.0"),
            y(o.actions.importAttestRights, n)
              .then(function (i) {
                return !i || !i.success
                  ? !1
                  : ((e.attested = !0),
                    f(
                      i.data && i.data.ownership_status
                        ? i.data.ownership_status
                        : "unverified",
                    ),
                    !0);
              })
              .catch(function () {
                return !1;
              })
          );
        }
        d("[data-hw-import-method]").forEach(function (r) {
          r.disabled ||
            r.addEventListener("click", function () {
              var n = r.getAttribute("data-hw-import-method");
              ((e.method = n),
                d("[data-hw-import-method]").forEach(function (i) {
                  var on = i.getAttribute("data-hw-import-method") === n;
                  i.classList.toggle("on", on);
                  i.classList.toggle("is-selected", on);
                  if (i.getAttribute("role") === "radio") {
                    i.setAttribute("aria-checked", on ? "true" : "false");
                  }
                }),
                d("[data-hw-import-panel]").forEach(function (i) {
                  var panel = i.getAttribute("data-hw-import-panel");
                  i.hidden = n === "url" ? panel !== "file" : panel !== n;
                }),
                s(""));
            });
        });
        var w = t("[data-hw-import-file-input]"),
          E = t("[data-hw-import-file-choose]"),
          G = t("[data-hw-import-dropzone]"),
          O = t("[data-hw-import-upload-start]");
        function ie(listOrFile) {
          var files = Array.isArray(listOrFile)
            ? listOrFile
            : listOrFile && typeof listOrFile.length === "number"
              ? Array.prototype.slice.call(listOrFile)
              : listOrFile
                ? [listOrFile]
                : [];
          if (!files.length) return;
          var allowed = ["docx", "epub", "odt", "rtf", "html", "htm", "txt", "md"];
          var totalSize = 0;
          for (var idx = 0; idx < files.length; idx++) {
            var rf = files[idx];
            var ext = (rf.name || "").split(".").pop().toLowerCase();
            if (allowed.indexOf(ext) < 0) {
              s("Unsupported file type: ." + ext + ". Supported: " + allowed.join(", "));
              return;
            }
            if (rf.size > 20 * 1024 * 1024) {
              s("File is too large (" + rf.name + "). Maximum size per file is 20MB.");
              return;
            }
            totalSize += rf.size;
          }
          if (files.length > 100) {
            s("Please upload 100 files or fewer per batch.");
            return;
          }
          e.file = files[0];
          e.files = files;
          var _ = t("[data-hw-import-file-selected]"),
            x = t("[data-hw-import-file-name]"),
            b = t("[data-hw-import-drop-prompt]");
          var szLabel =
            totalSize / 1024 < 1024
              ? Math.round(totalSize / 1024) + " KB"
              : (totalSize / (1024 * 1024)).toFixed(1) + " MB";
          (_ && (_.hidden = !1),
            x &&
              (x.textContent =
                files.length === 1
                  ? files[0].name + " (" + szLabel + ")"
                  : files.length + " files selected (" + szLabel + ")"),
            b && (b.hidden = !0),
            O && (O.disabled = !1),
            s(""));
        }
        function $() {
          ((e.file = null), (e.files = []), w && (w.value = ""));
          var r = t("[data-hw-import-file-selected]"),
            n = t("[data-hw-import-drop-prompt]");
          (r && (r.hidden = !0), n && (n.hidden = !1), O && (O.disabled = !0));
        }
        (E &&
          w &&
          E.addEventListener("click", function () {
            w.click();
          }),
          w &&
            w.addEventListener("change", function () {
              w.files && w.files.length && ie(w.files);
            }),
          G &&
            (G.addEventListener("dragover", function (r) {
              (r.preventDefault(), G.classList.add("is-dragover"));
            }),
            G.addEventListener("dragleave", function () {
              G.classList.remove("is-dragover");
            }),
            G.addEventListener("drop", function (r) {
              (r.preventDefault(),
                G.classList.remove("is-dragover"),
                r.dataTransfer &&
                  r.dataTransfer.files &&
                  r.dataTransfer.files.length &&
                  ie(r.dataTransfer.files));
            })));
        var oe = t("[data-hw-import-file-remove]");
        (oe && oe.addEventListener("click", $),
          O &&
            O.addEventListener("click", function () {
              e.busy ||
                !e.file ||
                ((e.busy = !0),
                (O.disabled = !0),
                s(""),
                N(function () {
                  var r = new FormData();
                  var list = e.files && e.files.length ? e.files : [e.file];
                  if (list.length === 1) {
                    r.append("import_file", list[0]);
                  } else {
                    list.forEach(function (fItem) {
                      r.append("import_files[]", fItem);
                    });
                  }
                  y(o.actions.importUpload, r)
                    .then(function (n) {
                      if (((e.busy = !1), !n || !n.success)) {
                        (l("source"),
                          s(
                            (n && n.data && n.data.message) ||
                              "Import failed.",
                          ),
                          (O.disabled = !1));
                        return;
                      }
                      (P(),
                        (e.token = n.data.token),
                        (e.parsed = n.data),
                        setTimeout(function () {
                          ye(n.data);
                        }, 400));
                    })
                    .catch(function () {
                      ((e.busy = !1),
                        l("source"),
                        s("Network error. Please try again."),
                        (O.disabled = !1));
                    });
                }));
            }));
        var J = t("[data-hw-import-paste-input]"),
          a = t("[data-hw-import-paste-start]"),
          u = t("[data-hw-import-paste-count]");
        (J &&
          J.addEventListener("input", function () {
            var r = J.value.length;
            (u && (u.textContent = c(r) + " characters"),
              a && (a.disabled = r < 30));
          }),
          a &&
            a.addEventListener("click", function () {
              if (!e.busy) {
                var r = J ? J.value : "";
                if (r.length < 30) {
                  s("Please paste more text so chapters can be detected.");
                  return;
                }
                ((e.busy = !0),
                  (a.disabled = !0),
                  s(""),
                  N(function () {
                    var n = new FormData();
                    (n.append("text", r),
                      y(o.actions.importParsePaste, n)
                        .then(function (i) {
                          if (((e.busy = !1), !i || !i.success)) {
                            (l("source"),
                              s(
                                (i && i.data && i.data.message) ||
                                  "Could not parse the text.",
                              ),
                              (a.disabled = !1));
                            return;
                          }
                          (P(),
                            (e.token = i.data.token),
                            (e.parsed = i.data),
                            setTimeout(function () {
                              ye(i.data);
                            }, 400));
                        })
                        .catch(function () {
                          ((e.busy = !1),
                            l("source"),
                            s("Network error. Please try again."),
                            (a.disabled = !1));
                        }));
                  }));
              }
            }));
        var h = t("[data-hw-import-url-input]"),
          q = t("[data-hw-import-url-start]"),
          I = t("[data-hw-import-url-progress]"),
          de = t("[data-hw-import-url-progress-fill]"),
          Ne = t("[data-hw-import-url-progress-label]"),
          se = t("[data-hw-import-body-fetch]"),
          Pe = t("[data-hw-import-body-fetch-label]"),
          ze = t("[data-hw-import-body-fetch-fill]"),
          Z = t("[data-hw-import-body-fetch-skip]"),
          j = t("[data-hw-import-stage-extract-label]"),
          ce = !1;
        function Be(r, n) {
          var i = n > 0 ? Math.min(100, Math.round((r / n) * 100)) : 0;
          (de && (de.style.width = i + "%"),
            Ne &&
              (Ne.textContent =
                n > 0
                  ? "Fetching chapter bodies… " + r + " / " + n
                  : "Fetching chapter bodies…"),
            j &&
              (j.textContent =
                n > 0
                  ? "Downloading chapter text… " + r + " / " + n
                  : "Downloading chapter text…"),
            g(70 + Math.min(25, i * 0.25)),
            se && (se.hidden = !1),
            ze && (ze.style.width = i + "%"),
            Pe &&
              (Pe.textContent =
                n > 0
                  ? "Downloading chapter text… " + r + " / " + n
                  : "Downloading chapter text…"),
            Z && (Z.hidden = !1));
          var _ = t('[data-hw-import-stat="words"]');
          _ && e.parsed && (_.textContent = c(e.parsed.word_count || 0));
          var x = t("[data-hw-import-chapter-list]");
          x &&
            e.parsed &&
            Array.isArray(e.parsed.chapters) &&
            Array.prototype.forEach.call(
              x.querySelectorAll("[data-hw-import-ch-words]"),
              function (b, m) {
                var C = e.parsed.chapters[m];
                C && (b.textContent = c(C.word_count || 0) + " words");
              },
            );
        }
        function ue() {
          (se && (se.hidden = !0), Z && (Z.hidden = !0), I && (I.hidden = !0));
        }
        function De(r, n, i) {
          var _ = o.actions.importFetchUrlChunk;
          if (!_ || ce)
            return Promise.resolve({
              success: !0,
              data: {
                complete: !0,
                chapters: (e.parsed && e.parsed.chapters) || [],
              },
            });
          var x = Number(i || 0),
            b = new FormData();
          return (
            b.append("token", r),
            y(_, b)
              .then(function (m) {
                if (ce)
                  return {
                    complete: !0,
                    chapters: (e.parsed && e.parsed.chapters) || [],
                  };
                if (!m || !m.success)
                  return {
                    complete: !0,
                    soft_error:
                      (m && m.data && m.data.message) ||
                      "Could not fetch all chapter bodies.",
                    chapters: (e.parsed && e.parsed.chapters) || [],
                  };
                var C = m.data || {},
                  T = Number(C.bodies_pending || 0),
                  z = Number(C.bodies_total || n || 0),
                  F = Number(C.bodies_done != null ? C.bodies_done : z - T);
                return (
                  Be(F, z),
                  e.parsed &&
                    ((e.parsed.chapters = C.chapters || e.parsed.chapters),
                    (e.parsed.word_count = C.word_count || e.parsed.word_count),
                    (e.parsed.warnings = C.warnings || e.parsed.warnings),
                    (e.parsed.bodies_pending = T),
                    (e.parsed.chapter_count = z || e.parsed.chapter_count)),
                  C.complete || T <= 0
                    ? C
                    : F <= x
                      ? Object.assign({}, C, {
                          complete: !0,
                          soft_error:
                            "Chapter download stalled; continuing with titles for remaining chapters.",
                        })
                      : De(r, z, F)
                );
              })
              .catch(function () {
                return {
                  complete: !0,
                  soft_error:
                    "Network error while downloading chapter text. Continuing with what we have.",
                  chapters: (e.parsed && e.parsed.chapters) || [],
                };
              })
          );
        }
        (Z &&
          Z.addEventListener("click", function () {
            ((ce = !0), ue());
          }),
          h &&
            h.addEventListener("input", function () {
              var r = (h.value || "").trim();
              q && (q.disabled = !/^https?:\/\//i.test(r));
            }),
          q &&
            q.addEventListener("click", function () {
              if (!e.busy) {
                var r = h ? (h.value || "").trim() : "";
                if (!/^https?:\/\//i.test(r)) {
                  s("Enter a valid http(s) story URL.");
                  return;
                }
                if (!o.actions.importParseUrl) {
                  s("URL import is not available.");
                  return;
                }
                ((e.busy = !0),
                  (ce = !1),
                  (q.disabled = !0),
                  s(""),
                  I && (I.hidden = !0),
                  ue(),
                  j && (j.textContent = "Extracting chapters"),
                  N(function () {
                    var n = new FormData();
                    (n.append("url", r),
                      y(o.actions.importParseUrl, n)
                        .then(function (i) {
                          if (!i || !i.success)
                            return (
                              (e.busy = !1),
                              l("source"),
                              s(
                                (i && i.data && i.data.message) ||
                                  "Could not analyze that URL.",
                              ),
                              (q.disabled = !1),
                              null
                            );
                          ((e.token = i.data.token), (e.parsed = i.data));
                          var _ = Number(i.data.bodies_pending || 0),
                            x = Number(
                              i.data.bodies_total || i.data.chapter_count || 0,
                            );
                          return (
                            P(),
                            ye(i.data),
                            (e.busy = !1),
                            (q.disabled = !1),
                            _ > 0 && o.actions.importFetchUrlChunk
                              ? (Be(Math.max(0, x - _), x),
                                De(i.data.token, x, Math.max(0, x - _)).then(
                                  function (b) {
                                    if (
                                      (e.parsed &&
                                        b &&
                                        (b.chapters &&
                                          (e.parsed.chapters = b.chapters),
                                        b.word_count != null &&
                                          (e.parsed.word_count = b.word_count),
                                        b.warnings &&
                                          (e.parsed.warnings = b.warnings),
                                        (e.parsed.bodies_pending = Number(
                                          b.bodies_pending || 0,
                                        ))),
                                      ue(),
                                      j &&
                                        (j.textContent = "Extracting chapters"),
                                      e.parsed)
                                    ) {
                                      t(
                                        '[data-hw-import-stat="words"]',
                                      ).textContent = c(
                                        e.parsed.word_count || 0,
                                      );
                                      var m = 0;
                                      if (
                                        ((e.parsed.chapters || []).forEach(
                                          function (F) {
                                            F.needs_review && m++;
                                          },
                                        ),
                                        (t(
                                          '[data-hw-import-stat="warnings"]',
                                        ).textContent = String(m)),
                                        b && b.soft_error)
                                      ) {
                                        var C = t(
                                            "[data-hw-import-warnings-list]",
                                          ),
                                          T = t("[data-hw-import-warnings]");
                                        if (T && C) {
                                          T.hidden = !1;
                                          var z = document.createElement("li");
                                          ((z.textContent = b.soft_error),
                                            C.appendChild(z));
                                        }
                                      }
                                    }
                                    return e.parsed;
                                  },
                                ))
                              : i.data
                          );
                        })
                        .catch(function (i) {
                          ((e.busy = !1),
                            l("source"),
                            s(
                              typeof i == "string"
                                ? i
                                : "Network error. Please try again.",
                            ),
                            (q.disabled = !1),
                            ue());
                        }));
                  }));
              }
            }));
        function ye(r) {
          l("review");
          var n = t("[data-hw-import-title]"),
            i = t("[data-hw-import-description]");
          (n && (n.value = r.title || ""),
            i && (i.value = r.description || ""),
            (t('[data-hw-import-stat="chapters"]').textContent = c(
              r.chapter_count || 0,
            )),
            (t('[data-hw-import-stat="words"]').textContent = c(
              r.word_count || 0,
            )));
          var _ = 0,
            x = 0,
            b = Number(r.bodies_pending || 0);
          ((r.chapters || []).forEach(function (L) {
            (L.needs_review && _++, Number(L.word_count || 0) <= 0 && x++);
          }),
            (t('[data-hw-import-stat="warnings"]').textContent = String(_)),
            (t('[data-hw-import-stat="source"]').textContent = (
              r.source_type || "file"
            ).toUpperCase()));
          var summary = t("[data-hw-import-summary]");
          if (summary) summary.hidden = false;
          var analyzed = t("[data-hw-import-analyzed]");
          if (analyzed) {
            analyzed.hidden = false;
            var analyzedName = t("[data-hw-import-analyzed-name]");
            var analyzedMeta = t("[data-hw-import-analyzed-meta]");
            var analyzedChapters = t("[data-hw-import-analyzed-chapters]");
            var analyzedWords = t("[data-hw-import-analyzed-words]");
            var analyzedReview = t("[data-hw-import-analyzed-review]");
            var analyzedRows = t("[data-hw-import-analyzed-rows]");
            if (analyzedName) analyzedName.textContent = r.filename || r.file_name || r.title || "";
            if (analyzedMeta) {
              var metaBits = [];
              if (r.file_size_label) metaBits.push(String(r.file_size_label));
              if (r.source_type) metaBits.push(String(r.source_type).toUpperCase());
              analyzedMeta.textContent = metaBits.join(" · ");
            }
            if (analyzedChapters) analyzedChapters.textContent = c(r.chapter_count || 0);
            if (analyzedWords) analyzedWords.textContent = c(r.word_count || 0);
            if (analyzedReview) analyzedReview.textContent = String(_);
            if (analyzedRows) {
              analyzedRows.textContent = "";
              (r.chapters || []).slice(0, 6).forEach(function (ch) {
                if (!ch || !ch.title) return;
                var row = document.createElement("div");
                row.className = "m2o-ck" + (ch.needs_review ? " todo" : "");
                var label = document.createElement("span");
                label.textContent = ch.title;
                var val = document.createElement("b");
                val.textContent = ch.needs_review
                  ? "Review"
                  : ch.word_count
                    ? String(ch.word_count)
                    : "";
                row.appendChild(label);
                if (val.textContent) row.appendChild(val);
                analyzedRows.appendChild(row);
              });
            }
          }
          var m = t("[data-hw-import-review-banner]"),
            C = t("[data-hw-import-review-banner-body]");
          m &&
            (_ > 0
              ? ((m.hidden = !1),
                C &&
                  (C.textContent =
                    _ === 1
                      ? "1 chapter is flagged for review — check the reason under its title before publishing."
                      : _ +
                        " chapters are flagged for review — check the reasons under each title before publishing."))
              : (m.hidden = !0));
          var T = t("[data-hw-import-empty-banner]");
          T && (T.hidden = !(x > 0 && b <= 0));
          var z = t("[data-hw-import-provenance]");
          if (z) {
            var F = !!(r.platform || r.source_url || r.quality_tier);
            if (((z.hidden = !F), F)) {
              var Q = t('[data-hw-import-stat="platform"]'),
                We = t('[data-hw-import-stat="quality"]'),
                te = t('[data-hw-import-stat="source-url"]');
              (Q && (Q.textContent = (r.platform || "url").toUpperCase()),
                We &&
                  (We.textContent =
                    r.quality_tier === "best_effort"
                      ? "Best effort — verify every chapter"
                      : r.quality_tier === "certified"
                        ? "Certified adapter"
                        : ""),
                te &&
                  (r.source_url
                    ? ((te.hidden = !1),
                      (te.href = r.source_url),
                      (te.textContent = r.source_url))
                    : (te.hidden = !0)));
            }
          }
          var be = t("[data-hw-import-warnings]"),
            _e = t("[data-hw-import-warnings-list]");
          be &&
            _e &&
            ((_e.innerHTML = ""),
            r.warnings && r.warnings.length
              ? ((be.hidden = !1),
                r.warnings.forEach(function (L) {
                  var B = document.createElement("li");
                  ((B.textContent = L), _e.appendChild(B));
                }))
              : (be.hidden = !0));
          var fe = t("[data-hw-import-duplicate]");
          if (fe && r.duplicate) {
            fe.hidden = !1;
            var He = t("[data-hw-import-duplicate-msg]");
            He &&
              (He.textContent =
                r.duplicate.message + ' ("' + (r.duplicate.title || "") + '")');
          }
          var Ie = t("[data-hw-import-duplicate-dismiss]");
          Ie &&
            Ie.addEventListener("click", function () {
              fe && (fe.hidden = !0);
            });
          var re = t("[data-hw-import-chapter-list]");
          re &&
            ((re.innerHTML = ""),
            (r.chapters || []).forEach(function (L, B) {
              var V = document.createElement("div"),
                U = Number(L.word_count || 0) <= 0;
              ((V.className = "md-well m2o-fr" + (U ? " todo" : "")),
                V.setAttribute("role", "listitem"));
              var X = (L.review_reason || "")
                .replace(/</g, "&lt;")
                .replace(/"/g, "&quot;");
              ((V.innerHTML =
                '<label><input type="checkbox" checked data-hw-import-ch-include="' +
                B +
                '" /></label><input type="text" class="e-in" data-hw-import-ch-title="' +
                B +
                '" value="' +
                (L.title || "").replace(/"/g, "&quot;") +
                '" /><b data-hw-import-ch-words>' +
                c(L.word_count) +
                " words</b>" +
                '<button type="button" class="cbtn" data-hw-import-ch-preview="' +
                B +
                '" aria-label="Preview">Preview</button>' +
                (L.needs_review && X
                  ? '<p data-hw-import-ch-reason="' +
                    B +
                    '">' +
                    X +
                    "</p>"
                  : "") +
                (U
                  ? "<p>0 words — uncheck to exclude, or wait for download.</p>"
                  : "")),
                re.appendChild(V));
            }),
            re.addEventListener("click", function (L) {
              var B = L.target.closest("[data-hw-import-ch-preview]");
              if (B) {
                var V = Number(B.getAttribute("data-hw-import-ch-preview")),
                  U = (r.chapters || [])[V];
                if (U) {
                  var X = U.review_reason
                    ? `
Reason: ` +
                      U.review_reason +
                      `
`
                    : `
`;
                  alert(
                    U.title +
                      X +
                      `
` +
                      (U.preview || "(no preview available)"),
                  );
                }
              }
            }),
            re.addEventListener("change", function (L) {
              !L.target ||
                !L.target.matches("[data-hw-import-ch-include]") ||
                pe();
            }));
          function pe() {
            var L = t("[data-hw-import-empty-banner]"),
              B = t("[data-hw-import-ownership]"),
              V = t("[data-hw-import-commit]"),
              U = 0;
            d("[data-hw-import-ch-include]").forEach(function (Je) {
              if (Je.checked) {
                var at = Number(Je.getAttribute("data-hw-import-ch-include")),
                  Ye =
                    e.parsed && e.parsed.chapters
                      ? e.parsed.chapters[at]
                      : null;
                Ye && Number(Ye.word_count || 0) <= 0 && U++;
              }
            });
            var X = Number((e.parsed && e.parsed.bodies_pending) || 0);
            if ((L && (L.hidden = !(U > 0 && X <= 0)), V)) {
              var rt = !!(B && B.checked && e.attested);
              V.disabled = !rt || (U > 0 && X <= 0);
            }
          }
          ((e.refreshCommitGate = pe), f("unverified"));
          var xe = t("[data-hw-import-ownership]"),
            Ve = t("[data-hw-import-commit]");
          (xe &&
            Ve &&
            xe.addEventListener("change", function () {
              if (!xe.checked) {
                ((Ve.disabled = !0), (e.attested = !1));
                return;
              }
              k().then(function (L) {
                ((e.attested = !!L), pe());
              });
            }),
            pe());
        }
        var ge = t("[data-hw-import-verify-method]"),
          Fe = t("[data-hw-import-verify-url-label]"),
          Ue = t("[data-hw-import-verify-start]"),
          le = t("[data-hw-import-verify-check]"),
          Ge = t("[data-hw-import-verify-token-wrap]"),
          Oe = t("[data-hw-import-verify-token]"),
          Me = t("[data-hw-import-verify-token-help]"),
          A = t("[data-hw-import-error-verification]"),
          Re = t("[data-hw-import-verification]");
        (Re &&
          o.importConfig &&
          o.importConfig.verificationEnabled === !1 &&
          (Re.hidden = !0),
          ge &&
            Fe &&
            ge.addEventListener("change", function () {
              Fe.textContent =
                ge.value === "chapter_token" ? "Chapter URL" : "Profile URL";
            }),
          Ue &&
            Ue.addEventListener("click", function () {
              if (e.token) {
                var r =
                    (t("[data-hw-import-verify-platform]") || {}).value ||
                    "wordpress",
                  n =
                    (t("[data-hw-import-verify-method]") || {}).value ||
                    "profile_token",
                  i = (t("[data-hw-import-verify-url]") || {}).value || "";
                if (!/^https?:\/\//i.test(i)) {
                  A &&
                    ((A.textContent = "Enter a valid verification URL."),
                    (A.hidden = !1));
                  return;
                }
                A && (A.hidden = !0);
                var _ = new FormData();
                (_.append("token", e.token),
                  _.append("platform", r),
                  _.append("method", n),
                  _.append(
                    n === "chapter_token" ? "chapter_url" : "profile_url",
                    i,
                  ),
                  y(o.actions.importStartVerification, _)
                    .then(function (x) {
                      if (!x || !x.success) {
                        A &&
                          ((A.textContent =
                            (x && x.data && x.data.message) ||
                            "Could not start verification."),
                          (A.hidden = !1));
                        return;
                      }
                      ((e.verificationChallengeId = x.data.challenge_id || ""),
                        (e.verificationToken = x.data.token_text || ""),
                        f(
                          "proof_pending",
                          "Verification challenge started. Add the token to source, then check.",
                        ),
                        Ge && (Ge.hidden = !1),
                        Oe && (Oe.textContent = e.verificationToken),
                        Me && (Me.textContent = x.data.instructions || ""),
                        le && (le.disabled = !e.verificationChallengeId));
                    })
                    .catch(function () {
                      A &&
                        ((A.textContent =
                          "Network error while starting verification."),
                        (A.hidden = !1));
                    }));
              }
            }),
          le &&
            le.addEventListener("click", function () {
              if (!(!e.token || !e.verificationChallengeId)) {
                var r = new FormData();
                (r.append("token", e.token),
                  r.append("challenge_id", e.verificationChallengeId),
                  y(o.actions.importCheckVerification, r)
                    .then(function (n) {
                      if (!n || !n.success) {
                        A &&
                          ((A.textContent =
                            (n && n.data && n.data.message) ||
                            "Verification did not pass yet."),
                          (A.hidden = !1));
                        return;
                      }
                      (A && (A.hidden = !0),
                        f(
                          n.data && n.data.ownership_status
                            ? n.data.ownership_status
                            : "proof_verified",
                        ));
                    })
                    .catch(function () {
                      A &&
                        ((A.textContent =
                          "Network error while checking verification."),
                        (A.hidden = !1));
                    }));
              }
            }));
        var R = t("[data-hw-import-commit]");
        R &&
          R.addEventListener("click", function () {
            if (!(e.busy || !e.token)) {
              var r = t("[data-hw-import-ownership]"),
                n = t("[data-hw-import-error-ownership]");
              if (!r || !r.checked) {
                n &&
                  ((n.textContent =
                    "You must confirm ownership before creating a draft."),
                  (n.hidden = !1));
                return;
              }
              n && (n.hidden = !0);
              var i = 0;
              if (
                (d("[data-hw-import-ch-include]").forEach(function (x) {
                  if (x.checked) {
                    var b = Number(x.getAttribute("data-hw-import-ch-include")),
                      m =
                        e.parsed && e.parsed.chapters
                          ? e.parsed.chapters[b]
                          : null;
                    m && Number(m.word_count || 0) <= 0 && i++;
                  }
                }),
                i > 0 &&
                  Number((e.parsed && e.parsed.bodies_pending) || 0) <= 0)
              ) {
                var _ = t("[data-hw-import-empty-banner]");
                (_ && (_.hidden = !1),
                  s(
                    "Cannot create a draft while checked chapters have 0 words. Uncheck empty chapters first.",
                  ));
                return;
              }
              k().then(function (x) {
                if (!x) {
                  ((e.busy = !1),
                    (R.disabled = !1),
                    (R.textContent = "Create HearthWrite Draft"),
                    n &&
                      ((n.textContent =
                        "Could not record rights attestation. Please try again."),
                      (n.hidden = !1)));
                  return;
                }
                ((e.busy = !0),
                  (R.disabled = !0),
                  (R.textContent = "Creating draft..."));
                var b = new FormData();
                (b.append("token", e.token),
                  b.append(
                    "title",
                    (t("[data-hw-import-title]") &&
                      t("[data-hw-import-title]").value.trim()) ||
                      "",
                  ),
                  b.append(
                    "description",
                    (t("[data-hw-import-description]") &&
                      t("[data-hw-import-description]").value.trim()) ||
                      "",
                  ),
                  b.append(
                    "primary_genre",
                    (t("[data-hw-import-primary-genre]") &&
                      t("[data-hw-import-primary-genre]").value) ||
                      "",
                  ),
                  b.append(
                    "subtitle",
                    (t("[data-hw-import-subtitle]") &&
                      t("[data-hw-import-subtitle]").value.trim()) ||
                      "",
                  ),
                  b.append(
                    "content_rating",
                    (t("[data-hw-import-rating]") &&
                      t("[data-hw-import-rating]").value) ||
                      "",
                  ),
                  b.append("context", (ee && ee.getAttribute("data-hw-cs-context")) || ""),
                  b.append("onboarding_nonce", (ee && ee.getAttribute("data-hw-cs-onboarding-nonce")) || ""),
                  b.append("ownership_confirmed", "1"),
                  d("[data-hw-import-ch-include]").forEach(function (m) {
                    var C = m.getAttribute("data-hw-import-ch-include");
                    b.append(
                      "chapters[" + C + "][include]",
                      m.checked ? "1" : "0",
                    );
                    var T = t('[data-hw-import-ch-title="' + C + '"]');
                    T && b.append("chapters[" + C + "][title]", T.value.trim());
                  }),
                  y(o.actions.importCommitDraft, b)
                    .then(function (m) {
                      if (((e.busy = !1), !m || !m.success)) {
                        ((R.disabled = !1),
                          (R.textContent = "Create HearthWrite Draft"),
                          s(
                            (m && m.data && m.data.message) ||
                              "Could not create the draft.",
                          ));
                        return;
                      }
                      l("complete");
                      var onboardStepper = document.querySelector("[data-hw-onboarding-stepper]");
                      if (onboardStepper) {
                        onboardStepper.setAttribute("data-step", "draft-ready");
                        onboardStepper.querySelectorAll(".m2o-st").forEach(function (item, index) {
                          var active = index === 3;
                          var complete = index < 3;
                          item.classList.toggle("is-complete", complete);
                          item.classList.toggle("done", complete);
                          item.classList.toggle("is-active", active);
                          item.classList.toggle("on", active);
                          if (active) item.setAttribute("aria-current", "step");
                          else item.removeAttribute("aria-current");
                        });
                        var stepCount = onboardStepper.querySelector("[data-hw-cs-step-count]");
                        if (stepCount) stepCount.textContent = "Step 4 of 4";
                      }
                      var C = t("[data-hw-import-complete-msg]");
                      if (C) {
                        var T = m.data.message || "Story draft created.";
                        (m.data.publish_gate === "review_required"
                          ? (T +=
                              " Publishing review is required before public release.")
                          : m.data.publish_gate === "blocked" &&
                            (T +=
                              " Publishing is temporarily blocked pending ownership review."),
                          (C.textContent = T));
                      }
                      var z = t("[data-hw-import-complete-link]");
                      z &&
                        ((z.href =
                          m.data.manage_url || m.data.redirect || "#"),
                        (z.textContent = "Open Story Manager"));
                      var F = t("[data-hw-import-complete-manage]"),
                        Q = t("[data-hw-import-complete-verify]");
                      (F &&
                        m.data.manage_url &&
                        ((F.hidden = !1), (F.href = m.data.manage_url)),
                        Q &&
                          (m.data.verify_hint
                            ? ((Q.hidden = !1),
                              (Q.textContent = m.data.verify_hint))
                            : (Q.hidden = !0)));
                    })
                    .catch(function () {
                      ((e.busy = !1),
                        (R.disabled = !1),
                        (R.textContent = "Create HearthWrite Draft"),
                        s("Network error. Please try again."));
                    }));
              });
            }
          });
      })(),
    !ee || !o.ajaxUrl)
  )
    return;
  var Qe = ee.getAttribute("data-hw-cs-flow") || "fresh";
  if (Qe === "import") return;
  var S = {
      mode: "fresh",
      primaryGenre: 0,
      secondaryGenres: [],
      selectedTags: [],
      selectedWarnings: [],
      mature: !1,
      coverBlob: null,
    },
    Ae = {};
  try {
    Ae = JSON.parse(ee.getAttribute("data-hw-cs-tags-grouped") || "{}");
  } catch {
    Ae = {};
  }
  function v(e, t) {
    return (t || ee).querySelector(e);
  }
  function K(e, t) {
    return Array.prototype.slice.call((t || ee).querySelectorAll(e));
  }
  function nt(e) {
    return Number(e || 0).toLocaleString();
  }
  function H(e, t) {
    var d = v("[data-hw-cs-toast]");
    d &&
      ((d.textContent = e),
      (d.hidden = !1),
      d.classList.toggle("is-error", !!t),
      clearTimeout(H._t),
      (H._t = setTimeout(function () {
        d.hidden = !0;
      }, 3600)));
  }
  function ne(e, t) {
    var d = v('[data-hw-cs-error="' + e + '"]');
    d && ((d.textContent = t || ""), (d.hidden = !t));
  }
  function Xe() {
    K("[data-hw-cs-error]").forEach(function (e) {
      ((e.hidden = !0), (e.textContent = ""));
    });
  }
  function we() {
    var e = v("[data-hw-cs-title]"),
      t = v("[data-hw-cs-description]");
    (e &&
      v('[data-hw-cs-counter="title"]') &&
      (v('[data-hw-cs-counter="title"]').textContent =
        e.value.length + " / " + ((o.limits && o.limits.titleMax) || 120)),
      t &&
        v('[data-hw-cs-counter="description"]') &&
        (v('[data-hw-cs-counter="description"]').textContent =
          t.value.length +
          " / " +
          ((o.limits && o.limits.descriptionMax) || 300)));
  }
  function qe() {
    K("[data-hw-cs-primary-genre]").forEach(function (t) {
      t.classList.toggle(
        "is-selected",
        Number(t.getAttribute("data-hw-cs-primary-genre")) === S.primaryGenre,
      );
    });
    var e = v("[data-hw-cs-primary-genre-input]");
    e && (e.value = S.primaryGenre ? String(S.primaryGenre) : "");
  }
  function me() {
    (K("[data-hw-cs-secondary-genre]").forEach(function (t) {
      var d = Number(t.getAttribute("data-hw-cs-secondary-genre")),
        c = S.secondaryGenres.indexOf(d) >= 0;
      (t.classList.toggle("is-selected", c),
        (t.disabled =
          d === S.primaryGenre || (!c && S.secondaryGenres.length >= 3)));
    }),
      v("[data-hw-cs-secondary-count]") &&
        (v("[data-hw-cs-secondary-count]").textContent =
          S.secondaryGenres.length + " / 3"));
    var e = v("[data-hw-cs-secondary-hidden]");
    e &&
      ((e.innerHTML = ""),
      S.secondaryGenres.forEach(function (t) {
        var d = document.createElement("input");
        ((d.type = "hidden"),
          (d.name = "secondary_genres[]"),
          (d.value = String(t)),
          e.appendChild(d));
      }));
  }
  function Te() {
    var e = v("[data-hw-planned-status-value]"),
      t = e ? e.value : "ongoing";
    K("[data-hw-planned-status]").forEach(function (d) {
      d.classList.toggle(
        "is-selected",
        d.getAttribute("data-hw-planned-status") === t,
      );
    });
  }
  function Ze() {
    Xe();
    var e = !0;
    return (
      (!v("[data-hw-cs-title]") || !v("[data-hw-cs-title]").value.trim()) &&
        (ne("title", "Story title is required."), (e = !1)),
      (!v("[data-hw-cs-description]") ||
        !v("[data-hw-cs-description]").value.trim()) &&
        (ne("description", "Short description is required."), (e = !1)),
      S.primaryGenre ||
        (ne("primary_genre", "Primary genre is required."), (e = !1)),
      e
    );
  }
  function je() {
    var e = new FormData();
    return (
      e.append("action", o.actions.saveDraft),
      e.append("nonce", o.nonce),
      e.append("mode", "fresh"),
      e.append(
        "title",
        (v("[data-hw-cs-title]") && v("[data-hw-cs-title]").value.trim()) || "",
      ),
      e.append(
        "description",
        (v("[data-hw-cs-description]") &&
          v("[data-hw-cs-description]").value.trim()) ||
          "",
      ),
      e.append("primary_genre", S.primaryGenre ? String(S.primaryGenre) : ""),
      S.secondaryGenres.forEach(function (t) {
        e.append("secondary_genres[]", String(t));
      }),
      S.selectedTags.forEach(function (t) {
        e.append("tag_ids[]", String(t.id));
      }),
      S.selectedWarnings.forEach(function (t) {
        e.append("warning_ids[]", String(t.id));
      }),
      e.append("mature_content", S.mature ? "1" : ""),
      e.append(
        "planned_status",
        (v("[data-hw-planned-status-value]") &&
          v("[data-hw-planned-status-value]").value) ||
          "ongoing",
      ),
      S.coverBlob &&
        e.append("cover", S.coverBlob, S.coverBlob.name || "cover.jpg"),
      e
    );
  }
  function et() {
    if (!Ze()) {
      H((o.i18n && o.i18n.saveError) || "Please fix highlighted fields.", !0);
      return;
    }
    (H((o.i18n && o.i18n.saving) || "Saving draft…"),
      fetch(o.ajaxUrl, {
        method: "POST",
        credentials: "same-origin",
        body: je(),
      })
        .then(function (e) {
          return e.json();
        })
        .then(function (e) {
          if (!e || !e.success) {
            (e &&
              e.data &&
              e.data.errors &&
              Object.keys(e.data.errors).forEach(function (t) {
                ne(t, e.data.errors[t]);
              }),
              H(
                (e && e.data && e.data.message) || "Could not save draft.",
                !0,
              ));
            return;
          }
          (H((e.data && e.data.message) || "Draft saved."),
            e.data &&
              e.data.redirect &&
              setTimeout(function () {
                window.location.href = e.data.redirect;
              }, 900));
        })
        .catch(function () {
          H("Draft save failed.", !0);
        }));
  }
  function tt() {
    (K("[data-hw-cs-primary-genre]").forEach(function (c) {
      c.addEventListener("click", function () {
        ((S.primaryGenre = Number(c.getAttribute("data-hw-cs-primary-genre"))),
          (S.secondaryGenres = S.secondaryGenres.filter(function (l) {
            return l !== S.primaryGenre;
          })),
          qe(),
          me());
      });
    }),
      K("[data-hw-cs-secondary-genre]").forEach(function (c) {
        c.addEventListener("click", function () {
          var l = Number(c.getAttribute("data-hw-cs-secondary-genre")),
            s = S.secondaryGenres.indexOf(l);
          (s >= 0
            ? S.secondaryGenres.splice(s, 1)
            : S.secondaryGenres.length < 3 &&
              l !== S.primaryGenre &&
              S.secondaryGenres.push(l),
            me());
        });
      }),
      K("[data-hw-planned-status]").forEach(function (c) {
        c.addEventListener("click", function () {
          var l = c.closest("[data-hw-planned-status-group]");
          if (l) {
            var s = v("[data-hw-planned-status-value]", l);
            (s &&
              (s.value = c.getAttribute("data-hw-planned-status") || "ongoing"),
              Te());
          }
        });
      }),
      v("[data-hw-cs-title]") &&
        v("[data-hw-cs-title]").addEventListener("input", we),
      v("[data-hw-cs-description]") &&
        v("[data-hw-cs-description]").addEventListener("input", we));
    var e = v("[data-hw-cs-cover-file]"),
      t = v("[data-hw-cs-cover-drop]");
    function d(c) {
      if (!c || !c.type.match(/^image\/(jpeg|png|webp)$/i)) {
        H(
          (o.i18n && o.i18n.coverType) || "Cover must be JPG, PNG, or WebP.",
          !0,
        );
        return;
      }
      if (c.size > ((o.limits && o.limits.coverMaxBytes) || 5242880)) {
        H(
          (o.i18n && o.i18n.coverTooLarge) || "Cover must be 5MB or smaller.",
          !0,
        );
        return;
      }
      S.coverBlob = c;
      var l = new FileReader();
      ((l.onload = function () {
        var s = v("[data-hw-cs-cover-img]"),
          p = v("[data-hw-cs-cover-placeholder]");
        (s && ((s.src = l.result), (s.hidden = !1)), p && (p.hidden = !0));
      }),
        l.readAsDataURL(c));
    }
    (v("[data-hw-cs-cover-choose]") &&
      e &&
      v("[data-hw-cs-cover-choose]").addEventListener("click", function () {
        e.click();
      }),
      e &&
        e.addEventListener("change", function () {
          e.files && e.files[0] && d(e.files[0]);
        }),
      t &&
        (t.addEventListener("dragover", function (c) {
          (c.preventDefault(), t.classList.add("is-dragover"));
        }),
        t.addEventListener("dragleave", function () {
          t.classList.remove("is-dragover");
        }),
        t.addEventListener("drop", function (c) {
          (c.preventDefault(),
            t.classList.remove("is-dragover"),
            c.dataTransfer &&
              c.dataTransfer.files &&
              c.dataTransfer.files[0] &&
              d(c.dataTransfer.files[0]));
        })),
      v("[data-hw-cs-save-draft]") &&
        v("[data-hw-cs-save-draft]").addEventListener("click", function () {
          et();
        }));
  }
  (tt(), we(), qe(), me(), Te());
})();
