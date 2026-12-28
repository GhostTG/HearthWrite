(function () {
  "use strict";

  var cfg = window.hwAdvanceChapters || {};

  function post(action, data) {
    var body = new FormData();
    body.append("action", action);
    body.append("nonce", cfg.nonce || "");
    Object.keys(data || {}).forEach(function (k) {
      body.append(k, data[k]);
    });
    return fetch(cfg.ajax || "/wp-admin/admin-ajax.php", {
      method: "POST",
      credentials: "same-origin",
      body: body,
    }).then(function (r) {
      return r.json();
    });
  }

  function showStatus(el, msg, ok) {
    if (!el) return;
    var box = el.closest("[data-hw-advance-gate], [data-hw-membership-widget]");
    var target = box ? box.querySelector("[data-hw-ac-msg]") : null;
    if (!target) {
      target = document.createElement("p");
      target.className = "hw-ac-msg";
      target.setAttribute("data-hw-ac-msg", "");
      if (box) box.appendChild(target);
    }
    target.hidden = !msg;
    target.textContent = msg || "";
    target.classList.toggle("is-ok", !!ok);
  }

  document.addEventListener("hw:checkout:closed", function (ev) {
    var d = ev && ev.detail;
    if (d && d.success && (d.kind === "author_membership" || d.kind === "author_tip")) {
      window.location.reload();
    }
  });

  document.addEventListener("click", function (ev) {
    var unlockBtn = ev.target.closest("[data-hw-unlock-chapter]");
    if (unlockBtn) {
      ev.preventDefault();
      var chapterId = unlockBtn.getAttribute("data-hw-unlock-chapter");
      if (!chapterId || unlockBtn.disabled) return;
      unlockBtn.disabled = true;
      showStatus(unlockBtn, "", false);
      post("hw_unlock_advance_chapter", { chapter_id: chapterId })
        .then(function (json) {
          if (json && json.success) {
            showStatus(unlockBtn, "Chapter unlocked.", true);
            window.location.reload();
            return;
          }
          showStatus(unlockBtn, (json && json.data && json.data.message) || "Could not unlock chapter.", false);
          unlockBtn.disabled = false;
        })
        .catch(function () {
          showStatus(unlockBtn, "Could not unlock chapter.", false);
          unlockBtn.disabled = false;
        });
      return;
    }

    var joinBtn = ev.target.closest("[data-hw-join-tier]");
    if (joinBtn) {
      ev.preventDefault();
      var tierSlug = joinBtn.getAttribute("data-hw-join-tier");
      var authorId = joinBtn.getAttribute("data-author-id");
      var billing = joinBtn.getAttribute("data-billing") || "embers";
      if (!tierSlug || !authorId || joinBtn.disabled) return;

      if (billing === "stripe") {
        if (!window.HWCheckout || !window.HWCheckout.available()) {
          showStatus(joinBtn, "Card checkout is not available right now.", false);
          return;
        }
        var totalCents = Number(joinBtn.getAttribute("data-total-cents") || joinBtn.getAttribute("data-price-cents") || 500);
        var priceCents = Number(joinBtn.getAttribute("data-price-cents") || totalCents);
        var feeCents = Math.max(0, totalCents - priceCents);
        var title = joinBtn.getAttribute("data-tier-title") || tierSlug;
        window.HWCheckout.open("author_membership", tierSlug, joinBtn, {
          item: {
            kind: "author_membership",
            mode: "subscription",
            title: title,
            listed_cents: priceCents,
            fee_cents: feeCents,
            total_cents: totalCents,
          },
          extra: { author_id: authorId },
        });
        return;
      }

      joinBtn.disabled = true;
      showStatus(joinBtn, "", false);
      post("hw_author_membership_subscribe", { author_id: authorId, tier_slug: tierSlug })
        .then(function (json) {
          if (json && json.success) {
            showStatus(joinBtn, "Membership active.", true);
            window.location.reload();
            return;
          }
          showStatus(joinBtn, (json && json.data && json.data.message) || "Could not join tier.", false);
          joinBtn.disabled = false;
        })
        .catch(function () {
          showStatus(joinBtn, "Could not join tier.", false);
          joinBtn.disabled = false;
        });
      return;
    }

    var tipCardBtn = ev.target.closest("[data-hw-tip-card]");
    if (tipCardBtn) {
      ev.preventDefault();
      var storyId = tipCardBtn.getAttribute("data-story-id");
      var cents = Number(tipCardBtn.getAttribute("data-amount-cents") || 500);
      if (!storyId || !cents) return;
      if (!window.HWCheckout || !window.HWCheckout.available()) {
        showStatus(tipCardBtn, "Card tip checkout is not available right now.", false);
        return;
      }
      var fee = Math.round(cents * 0.029) + 30;
      window.HWCheckout.open("author_tip", "story_" + storyId, tipCardBtn, {
        item: {
          kind: "author_tip",
          mode: "payment",
          title: "Tip the author",
          listed_cents: cents,
          fee_cents: fee,
          total_cents: cents + fee,
        },
        extra: { story_id: storyId, amount_cents: String(cents) },
      });
    }
  });
  document.addEventListener("click", function (ev) {
    var arcBtn = ev.target.closest("[data-hw-buy-arc]");
    if (!arcBtn || arcBtn.disabled) return;
    ev.preventDefault();
    var productId = arcBtn.getAttribute("data-hw-buy-arc");
    var billing = arcBtn.getAttribute("data-billing") || "embers";
    if (!productId) return;

    if (billing === "stripe") {
      if (!window.HWCheckout || !window.HWCheckout.available()) {
        showStatus(arcBtn, "Card checkout is not available right now.", false);
        return;
      }
      var priceCents = Number(arcBtn.getAttribute("data-price-cents") || 499);
      var totalCents = Number(arcBtn.getAttribute("data-total-cents") || priceCents);
      window.HWCheckout.open("arc_download", "arc_" + productId, arcBtn, {
        item: {
          kind: "arc_download",
          mode: "payment",
          title: arcBtn.getAttribute("data-arc-title") || "Completed Arc (DRM-Free EPUB)",
          listed_cents: priceCents,
          fee_cents: Math.max(0, totalCents - priceCents),
          total_cents: totalCents,
        },
        extra: { product_id: productId },
      });
      return;
    }

    arcBtn.disabled = true;
    showStatus(arcBtn, "", false);
    post("hw_arc_purchase_embers", { product_id: productId })
      .then(function (json) {
        if (json && json.success) {
          showStatus(arcBtn, "Arc purchased! Preparing download...", true);
          if (json.data && json.data.download_url) {
            window.location.href = json.data.download_url;
          } else {
            window.location.reload();
          }
          return;
        }
        showStatus(arcBtn, (json && json.data && json.data.message) || "Purchase failed.", false);
        arcBtn.disabled = false;
      })
      .catch(function () {
        showStatus(arcBtn, "Purchase failed.", false);
        arcBtn.disabled = false;
      });
  });
})();
