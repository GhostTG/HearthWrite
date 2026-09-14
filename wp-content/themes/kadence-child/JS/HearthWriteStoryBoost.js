(function () {
  "use strict";

  var root = document.querySelector("[data-hw-story-boost]");
  if (!root) return;

  var form = root.querySelector("[data-hw-story-boost-form]");
  if (!form) return;

  var ajax = root.getAttribute("data-ajax") || "/wp-admin/admin-ajax.php";
  var nonce = root.getAttribute("data-nonce") || "";
  var storyId = root.getAttribute("data-story-id") || "0";
  var msg = root.querySelector("[data-hw-story-boost-msg]");
  var pool = root.querySelector("[data-hw-story-boost-pool]");

  form.addEventListener("submit", function (ev) {
    ev.preventDefault();
    var amount = (form.querySelector('[name="amount"]') || {}).value || "0";
    var body = new FormData();
    body.append("action", "hw_ad_campaign_contribute");
    body.append("nonce", nonce);
    body.append("story_id", storyId);
    body.append("amount", amount);
    var submit = form.querySelector('button[type="submit"]');
    if (submit) submit.disabled = true;
    if (msg) {
      msg.hidden = true;
      msg.textContent = "";
    }
    fetch(ajax, { method: "POST", credentials: "same-origin", body: body })
      .then(function (r) {
        return r.json();
      })
      .then(function (json) {
        var data = (json && json.data) || {};
        if (json && json.success) {
          if (msg) {
            msg.hidden = false;
            msg.textContent = data.message || "Boost added.";
            msg.classList.add("is-ok");
          }
          if (pool && data.pool) {
            var left = Number(data.pool.remaining_embers || 0).toLocaleString();
            var n = Number(data.pool.contributors || 0).toLocaleString();
            pool.textContent = "Hearth pool: " + left + " Embers left · " + n + " supporters";
          }
          return;
        }
        if (msg) {
          msg.hidden = false;
          msg.textContent = data.message || "Could not contribute.";
          msg.classList.remove("is-ok");
        }
      })
      .catch(function () {
        if (msg) {
          msg.hidden = false;
          msg.textContent = "Could not contribute.";
          msg.classList.remove("is-ok");
        }
      })
      .finally(function () {
        if (submit) submit.disabled = false;
      });
  });
})();
