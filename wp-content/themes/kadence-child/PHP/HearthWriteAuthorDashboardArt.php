<?php
/**
 * Studio Art queue — pending fan art across the author's stories.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_author_dashboard_render_art')) {
    function hw_author_dashboard_render_art($user_id) {
        $user_id = absint($user_id);
        $rows = function_exists('hw_story_art_pending_for_author')
            ? hw_story_art_pending_for_author($user_id)
            : [];
        $cadence = function_exists('hw_story_art_notify_cadence')
            ? hw_story_art_notify_cadence($user_id)
            : 'immediate';
        $story_ids = function_exists('hw_author_dashboard_get_author_story_ids')
            ? hw_author_dashboard_get_author_story_ids($user_id)
            : [];
        $banned_rows = [];
        foreach ($story_ids as $sid) {
            $sid = absint($sid);
            if ($sid <= 0 || !function_exists('hw_story_art_banned_ids')) {
                continue;
            }
            foreach (hw_story_art_banned_ids($sid) as $banned_id) {
                $banned_rows[] = [
                    'story_id' => $sid,
                    'user_id' => absint($banned_id),
                ];
            }
        }
        ob_start();
        ?>
        <section class="hw-ad-art" data-hw-studio-art data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>">
            <header class="hw-ad-art__head">
                <h1><?php esc_html_e('Story art', 'default'); ?></h1>
                <p><?php esc_html_e('Approve or decline fan artwork. Report spam or block a submitter from this story’s Art tab when needed.', 'default'); ?></p>
                <label class="hw-ad-art__cadence" data-hw-studio-actions>
                    <span><?php esc_html_e('Notify me', 'default'); ?></span>
                    <select data-hw-art-cadence>
                        <option value="immediate" <?php selected($cadence, 'immediate'); ?>><?php esc_html_e('On each submission', 'default'); ?></option>
                        <option value="digest" <?php selected($cadence, 'digest'); ?>><?php esc_html_e('Daily digest', 'default'); ?></option>
                    </select>
                </label>
            </header>
            <?php if (!$rows) : ?>
                <p class="hw-ad-art__empty"><?php esc_html_e('No pending submissions.', 'default'); ?></p>
            <?php else : ?>
                <div class="hw-ad-art__list">
                    <?php foreach ($rows as $row) :
                        $sid = (int) ($row['story_id'] ?? 0);
                        echo '<article class="hw-ad-art__row">';
                        echo '<p class="hw-ad-art__story"><a href="' . esc_url((string) get_permalink($sid)) . '#art">' . esc_html(get_the_title($sid)) . '</a></p>';
                        echo '<ul class="hw-story-art__queue-list">';
                        echo function_exists('hw_story_art_render_queue_item') ? hw_story_art_render_queue_item($row) : '';
                        echo '</ul></article>';
                    endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($banned_rows) : ?>
                <div class="hw-ad-art__bans">
                    <h2><?php esc_html_e('Blocked from Art', 'default'); ?></h2>
                    <p><?php esc_html_e('These members cannot submit more artwork to the listed stories.', 'default'); ?></p>
                    <ul class="hw-ad-art__ban-list">
                        <?php foreach ($banned_rows as $ban) :
                            $sid = (int) $ban['story_id'];
                            $bid = (int) $ban['user_id'];
                            $bu = get_userdata($bid);
                            $bname = $bu ? $bu->display_name : __('Unknown', 'default');
                            ?>
                            <li class="hw-ad-art__ban-item">
                                <span>
                                    <?php echo esc_html($bname); ?>
                                    ·
                                    <a href="<?php echo esc_url((string) get_permalink($sid) . '#art'); ?>"><?php echo esc_html(get_the_title($sid)); ?></a>
                                </span>
                                <button type="button" class="hw-story-art__btn" data-hw-action="art-unban-user" data-story-id="<?php echo esc_attr((string) $sid); ?>" data-submitter-id="<?php echo esc_attr((string) $bid); ?>">
                                    <?php esc_html_e('Allow again', 'default'); ?>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </section>
        <script>
        (function () {
          var root = document.querySelector("[data-hw-studio-art]");
          if (!root) return;
          var ajax = root.getAttribute("data-ajax") || "";
          var nonce = root.getAttribute("data-nonce") || "";
          function post(action, data) {
            var body = new FormData();
            body.append("action", action);
            body.append("nonce", nonce);
            Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
            return fetch(ajax, { method: "POST", credentials: "same-origin", body: body }).then(function (r) { return r.json(); });
          }
          root.addEventListener("click", function (e) {
            var btn = e.target.closest("[data-hw-action]");
            if (!btn || !root.contains(btn)) return;
            var action = btn.getAttribute("data-hw-action");
            var id = btn.getAttribute("data-submission-id") || "0";
            if (action === "art-approve") {
              post("hw_story_art_review", { submission_id: id, decision: "approve" }).then(function () { window.location.reload(); });
              return;
            }
            if (action === "art-decline") {
              post("hw_story_art_review", { submission_id: id, decision: "decline" }).then(function () { window.location.reload(); });
              return;
            }
            if (action === "art-report-user") {
              var reason = window.prompt("Why are you reporting this submitter? (spam, inappropriate art, etc.)");
              if (!reason) return;
              var alsoBan = window.confirm("Also stop this user from submitting more art to this story?");
              post("hw_story_art_mod", {
                mod: alsoBan ? "ban_user" : "report_user",
                submission_id: id,
                user_id: btn.getAttribute("data-submitter-id") || "0",
                story_id: btn.getAttribute("data-story-id") || "0",
                reason: reason,
                decline: "1"
              }).then(function (json) {
                if (json && json.success) window.location.reload();
                else window.alert((json && json.data && json.data.message) || "Could not report.");
              });
              return;
            }
            if (action === "art-ban-user") {
              if (!window.confirm("Stop this user from submitting more artwork to this story?")) return;
              var banReason = window.prompt("Optional note for the report log (leave blank to only block):") || "";
              post("hw_story_art_mod", {
                mod: "ban_user",
                submission_id: id,
                user_id: btn.getAttribute("data-submitter-id") || "0",
                story_id: btn.getAttribute("data-story-id") || "0",
                reason: banReason,
                decline: "1"
              }).then(function (json) {
                if (json && json.success) window.location.reload();
                else window.alert((json && json.data && json.data.message) || "Could not block user.");
              });
              return;
            }
            if (action === "art-unban-user") {
              post("hw_story_art_mod", {
                mod: "unban_user",
                story_id: btn.getAttribute("data-story-id") || "0",
                user_id: btn.getAttribute("data-submitter-id") || "0"
              }).then(function (json) {
                if (json && json.success) window.location.reload();
              });
            }
          });
          var sel = root.querySelector("[data-hw-art-cadence]");
          if (sel) {
            sel.addEventListener("change", function () {
              post("hw_story_art_notify_pref", { cadence: sel.value });
            });
          }
        })();
        </script>
        <?php
        return (string) ob_get_clean();
    }
}
