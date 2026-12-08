<?php
/**
 * Studio Art — pending fan art across the author's stories.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_art_author_story_ids')) {
    /**
     * @return list<int>
     */
    function hw_ad_art_author_story_ids(int $user_id): array {
        if ($user_id <= 0 || !function_exists('hw_author_dashboard_get_author_story_ids')) {
            return [];
        }
        return array_values(array_filter(array_map('absint', hw_author_dashboard_get_author_story_ids($user_id))));
    }
}

if (!function_exists('hw_ad_art_table_ready')) {
    function hw_ad_art_table_ready(): bool {
        if (!function_exists('hw_story_art_table')) {
            return false;
        }
        global $wpdb;
        $table = hw_story_art_table('hw_art_submissions');
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    }
}

if (!function_exists('hw_ad_art_counts')) {
    /**
     * Null when the submissions table is missing. Zeros are a real empty catalog.
     * Pending is the queue the Art panel renders, not every screen-pass row.
     *
     * @return array{pending:int,approved:int,stories:int,blocked:int}|null
     */
    function hw_ad_art_counts(int $user_id, int $queue_pending): ?array {
        if (!hw_ad_art_table_ready()) {
            return null;
        }
        global $wpdb;
        $table = hw_story_art_table('hw_art_submissions');
        $ids = hw_ad_art_author_story_ids($user_id);
        $blocked = 0;
        if (function_exists('hw_story_art_banned_ids')) {
            foreach ($ids as $sid) {
                $blocked += count(hw_story_art_banned_ids($sid));
            }
        }
        $queue_pending = max(0, $queue_pending);
        if (!$ids) {
            return ['pending' => $queue_pending, 'approved' => 0, 'stories' => 0, 'blocked' => $blocked];
        }
        $approved = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE story_id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ') AND status=%s',
            ...array_merge([$table], $ids, ['approved'])
        ));
        $stories = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(DISTINCT story_id) FROM %i WHERE story_id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ') AND status=%s',
            ...array_merge([$table], $ids, ['approved'])
        ));
        return [
            'pending' => $queue_pending,
            'approved' => $approved,
            'stories' => $stories,
            'blocked' => $blocked,
        ];
    }
}

if (!function_exists('hw_ad_art_recent_decisions')) {
    /**
     * @return list<array{id:int,story_id:int,story_title:string,caption:string,status:string,reviewed_at:string,reviewer_name:string}>
     */
    function hw_ad_art_recent_decisions(int $user_id, int $limit = 6): array {
        if (!hw_ad_art_table_ready()) {
            return [];
        }
        $ids = hw_ad_art_author_story_ids($user_id);
        if (!$ids) {
            return [];
        }
        global $wpdb;
        $table = hw_story_art_table('hw_art_submissions');
        $limit = max(1, min(20, $limit));
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT id, story_id, caption, status, reviewed_at, reviewed_by FROM %i WHERE story_id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ') AND status IN (%s,%s) AND reviewed_at IS NOT NULL ORDER BY reviewed_at DESC LIMIT %d',
            ...array_merge([$table], $ids, ['approved', 'declined', $limit])
        ), ARRAY_A);
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $reviewer_id = absint($row['reviewed_by'] ?? 0);
            $reviewer = $reviewer_id > 0 ? get_userdata($reviewer_id) : null;
            $story_id = absint($row['story_id'] ?? 0);
            $out[] = [
                'id' => absint($row['id'] ?? 0),
                'story_id' => $story_id,
                'story_title' => $story_id > 0 ? (string) get_the_title($story_id) : '',
                'caption' => trim((string) ($row['caption'] ?? '')),
                'status' => (string) ($row['status'] ?? ''),
                'reviewed_at' => (string) ($row['reviewed_at'] ?? ''),
                'reviewer_name' => $reviewer ? (string) $reviewer->display_name : '',
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_ad_art_initials')) {
    function hw_ad_art_initials(string $name): string {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $letters = '';
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            $letters .= strtoupper(substr($part, 0, 1));
            if (strlen($letters) >= 2) {
                break;
            }
        }
        return $letters !== '' ? $letters : '?';
    }
}

if (!function_exists('hw_ad_art_when')) {
    function hw_ad_art_when(string $mysql): string {
        $ts = $mysql !== '' ? strtotime($mysql) : false;
        if (!$ts) {
            return '';
        }
        return sprintf(
            /* translators: %s: relative time */
            __('%s ago', 'default'),
            human_time_diff($ts, (int) current_time('timestamp'))
        );
    }
}

if (!function_exists('hw_author_dashboard_render_art')) {
    function hw_author_dashboard_render_art(int $user_id): string {
        $user_id = absint($user_id);
        $rows = function_exists('hw_story_art_pending_for_author')
            ? hw_story_art_pending_for_author($user_id, 80)
            : [];
        $queue_pending = 0;
        foreach ($rows as $row) {
            if (is_array($row) && absint($row['story_id'] ?? 0) > 0) {
                $queue_pending++;
            }
        }
        $cadence = function_exists('hw_story_art_notify_cadence')
            ? hw_story_art_notify_cadence($user_id)
            : 'immediate';
        $counts = hw_ad_art_counts($user_id, $queue_pending);
        $decisions = hw_ad_art_recent_decisions($user_id, 6);
        $story_ids = hw_ad_art_author_story_ids($user_id);
        $banned_rows = [];
        if (function_exists('hw_story_art_banned_ids')) {
            foreach ($story_ids as $sid) {
                foreach (hw_story_art_banned_ids($sid) as $banned_id) {
                    $banned_rows[] = [
                        'story_id' => $sid,
                        'user_id' => absint($banned_id),
                    ];
                }
            }
        }
        /** @var array<int,list<array<string,mixed>>> $grouped */
        $grouped = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $sid = absint($row['story_id'] ?? 0);
            if ($sid <= 0) {
                continue;
            }
            $grouped[$sid][] = $row;
        }

        ob_start();
        ?>
        <section class="hw-ad-art" data-hw-studio-art data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>">
            <label class="hw-ad-art-cadence" data-hw-studio-actions>
                <span><?php esc_html_e('Notify me', 'default'); ?></span>
                <select data-hw-art-cadence aria-label="<?php esc_attr_e('Notify me', 'default'); ?>">
                    <option value="immediate" <?php selected($cadence, 'immediate'); ?>><?php esc_html_e('On each submission', 'default'); ?></option>
                    <option value="digest" <?php selected($cadence, 'digest'); ?>><?php esc_html_e('Daily digest', 'default'); ?></option>
                </select>
            </label>
            <?php if (is_array($counts)) : ?>
                <div class="hw-stories-kpis hw-ad-art__kpis" aria-label="<?php esc_attr_e('Art totals', 'default'); ?>">
                    <?php
                    $tiles = [
                        ['icon' => 'image', 'value' => $counts['pending'], 'label' => __('Pending', 'default')],
                        ['icon' => 'check', 'value' => $counts['approved'], 'label' => __('Approved', 'default')],
                        ['icon' => 'book', 'value' => $counts['stories'], 'label' => __('Stories with approved art', 'default')],
                        ['icon' => 'shield', 'value' => $counts['blocked'], 'label' => __('Blocked', 'default')],
                    ];
                    foreach ($tiles as $tile) :
                        ?>
                        <article class="hw-studio-kpi hw-stories-kpi">
                            <span class="hw-studio-ico hw-studio-kpi__ico" aria-hidden="true"><?php echo hw_author_dashboard_icon((string) $tile['icon']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <strong class="hw-studio-kpi__value"><?php echo esc_html(number_format_i18n((int) $tile['value'])); ?></strong>
                            <span class="hw-studio-kpi__label"><?php echo esc_html((string) $tile['label']); ?></span>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div class="hw-ad-art__layout">
                <div class="hw-ad-art__boards">
                    <?php if (!$grouped) : ?>
                        <section class="lib-slab hw-studio-slab">
                            <header class="hw-studio-slab__head">
                                <h2><?php esc_html_e('Story art', 'default'); ?></h2>
                            </header>
                            <div class="md-well hw-studio-slab__well">
                                <p class="hw-studio-empty"><?php esc_html_e('No pending submissions.', 'default'); ?></p>
                            </div>
                        </section>
                    <?php else : ?>
                        <?php foreach ($grouped as $sid => $items) :
                            $art_url = (string) get_permalink((int) $sid);
                            if ($art_url !== '') {
                                $art_url .= '#art';
                            }
                            ?>
                            <section class="lib-slab hw-studio-slab">
                                <header class="hw-studio-slab__head">
                                    <h2><?php echo esc_html(get_the_title((int) $sid)); ?></h2>
                                    <div class="hw-studio-slab__tools">
                                        <span class="hw-studio-count"><?php echo esc_html(number_format_i18n(count($items))); ?></span>
                                        <?php if ($art_url !== '') : ?>
                                            <a class="cbtn" href="<?php echo esc_url($art_url); ?>"><?php esc_html_e('Story Art tab', 'default'); ?></a>
                                        <?php endif; ?>
                                    </div>
                                </header>
                                <ul class="hw-story-art__queue-list">
                                    <?php foreach ($items as $item) :
                                        echo function_exists('hw_story_art_render_queue_item') ? hw_story_art_render_queue_item($item) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                    endforeach; ?>
                                </ul>
                            </section>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="hw-ad-art__side">
                    <section class="lib-slab hw-studio-slab">
                        <header class="hw-studio-slab__head">
                            <h2><?php esc_html_e('Blocked from Art', 'default'); ?></h2>
                            <?php if ($banned_rows) : ?>
                                <span class="hw-studio-count"><?php echo esc_html(number_format_i18n(count($banned_rows))); ?></span>
                            <?php endif; ?>
                        </header>
                        <div class="md-well hw-studio-slab__well">
                            <?php if (!$banned_rows) : ?>
                                <p class="hw-studio-empty"><?php esc_html_e('No one is blocked.', 'default'); ?></p>
                            <?php else : ?>
                                <?php foreach ($banned_rows as $ban) :
                                    $sid = (int) $ban['story_id'];
                                    $bid = (int) $ban['user_id'];
                                    $bu = get_userdata($bid);
                                    $bname = $bu ? (string) $bu->display_name : __('Unknown', 'default');
                                    ?>
                                    <div class="hw-studio-row hw-studio-draft">
                                        <span class="hw-ad-art__avatar" aria-hidden="true"><?php echo esc_html(hw_ad_art_initials($bname)); ?></span>
                                        <div class="hw-studio-row__copy">
                                            <h3><?php echo esc_html($bname); ?></h3>
                                            <p><?php echo esc_html(get_the_title($sid)); ?></p>
                                        </div>
                                        <button type="button" class="cbtn" data-hw-action="art-unban-user" data-story-id="<?php echo esc_attr((string) $sid); ?>" data-submitter-id="<?php echo esc_attr((string) $bid); ?>">
                                            <?php esc_html_e('Allow again', 'default'); ?>
                                        </button>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </section>
                    <section class="lib-slab hw-studio-slab">
                        <header class="hw-studio-slab__head">
                            <h2><?php esc_html_e('Recent decisions', 'default'); ?></h2>
                            <?php if ($decisions) : ?>
                                <span class="hw-studio-count"><?php echo esc_html(number_format_i18n(count($decisions))); ?></span>
                            <?php endif; ?>
                        </header>
                        <div class="md-well hw-studio-slab__well">
                            <?php if (!$decisions) : ?>
                                <p class="hw-studio-empty"><?php esc_html_e('No decisions yet.', 'default'); ?></p>
                            <?php else : ?>
                                <?php foreach ($decisions as $decision) :
                                    $verb = $decision['status'] === 'approved'
                                        ? __('Approved', 'default')
                                        : __('Declined', 'default');
                                    $piece = $decision['caption'] !== ''
                                        ? '“' . $decision['caption'] . '”'
                                        : __('an artwork', 'default');
                                    $line = sprintf(
                                        /* translators: 1: Approved or Declined, 2: caption, 3: story title */
                                        __('%1$s %2$s on %3$s', 'default'),
                                        $verb,
                                        $piece,
                                        $decision['story_title']
                                    );
                                    $when = hw_ad_art_when($decision['reviewed_at']);
                                    ?>
                                    <div class="hw-studio-row hw-studio-act">
                                        <span class="hw-ad-art__avatar" aria-hidden="true"><?php echo esc_html(hw_ad_art_initials($decision['reviewer_name'])); ?></span>
                                        <div class="hw-studio-row__copy">
                                            <h3><?php echo esc_html($line); ?></h3>
                                            <?php if ($when !== '') : ?>
                                                <p><?php echo esc_html($when); ?></p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </section>
                </div>
            </div>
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
