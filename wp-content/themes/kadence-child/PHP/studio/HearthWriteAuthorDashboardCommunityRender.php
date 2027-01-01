<?php
/**
 * Studio Community clay layout. Data and AJAX stay in HearthWriteAuthorDashboardCommunity.php.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_community_initials')) {
    function hw_ad_community_initials(string $name): string {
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

if (!function_exists('hw_ad_community_when')) {
    function hw_ad_community_when(string $mysql): string {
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

if (!function_exists('hw_ad_community_boards_ready')) {
    function hw_ad_community_boards_ready(): bool {
        if (!function_exists('hw_community_table')) {
            return false;
        }
        global $wpdb;
        $table = hw_community_table('hw_community_topics');
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    }
}

if (!function_exists('hw_author_dashboard_render_community')) {
    function hw_author_dashboard_render_community(int $user_id): string {
        $user_id = absint($user_id);
        $focus_raw = filter_input(INPUT_GET, 'story_id', FILTER_VALIDATE_INT);
        $focus_story = is_int($focus_raw) ? $focus_raw : 0;
        $story_ids = hw_ad_community_author_story_ids($user_id);
        if ($focus_story > 0 && !in_array($focus_story, $story_ids, true) && !current_user_can('edit_post', $focus_story)) {
            $focus_story = 0;
        }
        $reports = hw_ad_community_list_open_reports($user_id, 12, $focus_story);
        $pulse_story_ids = $focus_story > 0 ? [$focus_story] : $story_ids;
        $hot_topics = hw_ad_community_hot_topics($pulse_story_ids, 5);
        $unanswered_topics = hw_ad_community_unanswered_topics($pulse_story_ids, 5);
        $recent_comments = function_exists('hw_ad_community_recent_chapter_comments')
            ? hw_ad_community_recent_chapter_comments($pulse_story_ids, 30)
            : [];
        $muted_commenters = function_exists('hw_ad_community_muted_commenters')
            ? hw_ad_community_muted_commenters($pulse_story_ids, 50)
            : [];
        $nonce = wp_create_nonce('hw_ad_community');
        $ajax = admin_url('admin-ajax.php');
        $all_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('community')
            : home_url('/studio/?hw_dashboard=community');
        $communities_hub = home_url('/communities/');
        $owned_communities = hw_ad_community_list_owned_social($user_id, 12);
        $react_communities = !function_exists('hw_communities_react_enabled') || hw_communities_react_enabled();
        $boards_ready = hw_ad_community_boards_ready();

        $total_topics = 0;
        $total_replies = 0;
        $total_unanswered = 0;
        $board_ids = [];
        $cards = [];
        foreach ($story_ids as $sid) {
            if ($focus_story > 0 && $sid !== $focus_story) {
                continue;
            }
            $board_ids[] = (int) $sid;
            $stats = hw_ad_community_story_stats($sid);
            $total_topics += (int) $stats['topics'];
            $total_replies += (int) $stats['replies'];
            $total_unanswered += (int) $stats['unanswered'];
            $cover = function_exists('hw_ad_resolve_story_cover') ? hw_ad_resolve_story_cover($sid) : [];
            $room_url = '';
            if ($react_communities && function_exists('kchw_hw_load_social_v2')) {
                kchw_hw_load_social_v2();
            }
            if ($react_communities && function_exists('hw_social_story_community_id') && function_exists('hw_social_community_get') && function_exists('hw_social_community_dto')) {
                $linked = hw_social_story_community_id($sid);
                if ($linked > 0) {
                    $row = hw_social_community_get($linked);
                    if ($row) {
                        $dto = hw_social_community_dto($row, $user_id);
                        $room_url = (string) ($dto['url'] ?? '');
                    }
                }
            }
            $cards[] = [
                'id' => $sid,
                'title' => (string) get_the_title($sid),
                'cover' => (string) ($cover['url'] ?? ''),
                'stats' => $stats,
                'room_url' => $room_url,
            ];
        }
        $total_open = ($boards_ready && $board_ids)
            ? hw_ad_community_count_open_reports($board_ids)
            : 0;

        ob_start();
        ?>
        <section class="hw-ad-community" data-hw-ad-community data-nonce="<?php echo esc_attr($nonce); ?>" data-social-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>" data-ajax="<?php echo esc_url($ajax); ?>">
            <div class="hw-ad-community__actions" data-hw-studio-actions>
                <a class="cbtn" href="<?php echo esc_url($communities_hub); ?>">
                    <?php echo function_exists('hw_author_dashboard_icon') ? hw_author_dashboard_icon('chat') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php esc_html_e('Browse hub', 'default'); ?>
                </a>
                <a class="cbtn pri" href="#hw-ad-community-create">
                    <?php echo function_exists('hw_author_dashboard_icon') ? hw_author_dashboard_icon('plus') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php esc_html_e('Create a community', 'default'); ?>
                </a>
            </div>

            <?php if ($boards_ready) : ?>
                <div class="hw-stories-kpis hw-ad-community__kpis" aria-label="<?php esc_attr_e('Community totals', 'default'); ?>">
                    <?php
                    $tiles = [
                        ['icon' => 'chat', 'value' => $total_topics, 'label' => __('Topics', 'default')],
                        ['icon' => 'comment', 'value' => $total_replies, 'label' => __('Replies', 'default')],
                        ['icon' => 'clock', 'value' => $total_unanswered, 'label' => __('Unanswered', 'default')],
                        ['icon' => 'flag', 'value' => $total_open, 'label' => __('Open reports', 'default')],
                    ];
                    foreach ($tiles as $tile) :
                        ?>
                        <article class="hw-studio-kpi hw-stories-kpi">
                            <span class="hw-studio-ico hw-studio-kpi__ico" aria-hidden="true"><?php echo function_exists('hw_author_dashboard_icon') ? hw_author_dashboard_icon((string) $tile['icon']) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            <strong class="hw-studio-kpi__value"><?php echo esc_html(number_format_i18n((int) $tile['value'])); ?></strong>
                            <span class="hw-studio-kpi__label"><?php echo esc_html((string) $tile['label']); ?></span>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="hw-ad-community__layout">
                <div class="hw-ad-community__main">
                    <section class="lib-slab hw-studio-slab">
                        <header class="hw-studio-slab__head">
                            <h2><?php esc_html_e('Story boards', 'default'); ?></h2>
                            <div class="hw-studio-slab__tools">
                                <?php if ($cards) : ?>
                                    <span class="hw-studio-count"><?php echo esc_html(number_format_i18n(count($cards))); ?></span>
                                <?php endif; ?>
                                <a class="cbtn" href="<?php echo esc_url($all_url); ?>"><?php esc_html_e('All stories', 'default'); ?></a>
                            </div>
                        </header>
                        <div class="md-well hw-studio-slab__well">
                            <?php if (!$cards) : ?>
                                <p class="hw-studio-empty"><?php esc_html_e('No story boards yet.', 'default'); ?></p>
                            <?php else : ?>
                                <ul class="hw-ad-community__list">
                                <?php foreach ($cards as $card) :
                                    $st = $card['stats'];
                                    $when = $boards_ready ? hw_ad_community_when((string) ($st['last_activity'] ?? '')) : '';
                                    ?>
                                    <li class="hw-ad-community__board">
                                        <?php if ($card['cover'] !== '') : ?>
                                            <img class="hw-ad-community__cover" src="<?php echo esc_url($card['cover']); ?>" alt="" width="42" height="63" loading="lazy" />
                                        <?php else : ?>
                                            <span class="hw-ad-community__cover is-empty" aria-hidden="true"></span>
                                        <?php endif; ?>
                                        <div class="hw-ad-community__board-copy">
                                            <h3><?php echo esc_html($card['title']); ?></h3>
                                            <?php if ($boards_ready) : ?>
                                                <p><?php echo esc_html($when !== '' ? sprintf(
                                                    /* translators: %s: relative time */
                                                    __('Last activity %s', 'default'),
                                                    $when
                                                ) : __('No activity yet', 'default')); ?></p>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($boards_ready) : ?>
                                            <div class="hw-ad-community__metrics">
                                                <span><strong><?php echo esc_html(number_format_i18n((int) $st['topics'])); ?></strong><em><?php esc_html_e('Topics', 'default'); ?></em></span>
                                                <span><strong><?php echo esc_html(number_format_i18n((int) $st['replies'])); ?></strong><em><?php esc_html_e('Replies', 'default'); ?></em></span>
                                                <span class="<?php echo (int) $st['unanswered'] > 0 ? 'is-alert' : ''; ?>"><strong><?php echo esc_html(number_format_i18n((int) $st['unanswered'])); ?></strong><em><?php esc_html_e('Unanswered', 'default'); ?></em></span>
                                            </div>
                                        <?php endif; ?>
                                        <div class="hw-ad-community__board-actions">
                                            <?php if ((string) ($st['url'] ?? '') !== '') : ?>
                                                <a class="cbtn" href="<?php echo esc_url((string) $st['url']); ?>"><?php esc_html_e('Open', 'default'); ?></a>
                                            <?php endif; ?>
                                            <?php if ($react_communities && $card['room_url'] !== '') : ?>
                                                <a class="hw-ad-community__quiet" href="<?php echo esc_url($card['room_url']); ?>"><?php esc_html_e('Room', 'default'); ?></a>
                                            <?php elseif ($react_communities) : ?>
                                                <button type="button" class="hw-ad-community__quiet" data-hw-ad-open-story-room="<?php echo esc_attr((string) (int) $card['id']); ?>"><?php esc_html_e('Room', 'default'); ?></button>
                                            <?php endif; ?>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </section>

                    <section class="lib-slab hw-studio-slab">
                        <header class="hw-studio-slab__head">
                            <h2><?php esc_html_e('Hottest topics', 'default'); ?></h2>
                            <?php
                            $hot_stories = [];
                            foreach ($hot_topics as $hot_topic) {
                                $hot_sid = (int) ($hot_topic['story_id'] ?? 0);
                                if ($hot_sid > 0) {
                                    $hot_stories[$hot_sid] = true;
                                }
                            }
                            $hot_board = '';
                            if (count($hot_stories) === 1 && function_exists('hw_community_space_url')) {
                                $hot_board = (string) hw_community_space_url('story', (int) array_key_first($hot_stories));
                            }
                            if ($hot_board !== '') :
                                ?>
                                <a class="cbtn" href="<?php echo esc_url($hot_board); ?>"><?php esc_html_e('Open discussion board', 'default'); ?></a>
                            <?php endif; ?>
                        </header>
                        <div class="md-well hw-studio-slab__well">
                            <?php if (!$hot_topics) : ?>
                                <p class="hw-studio-empty"><?php esc_html_e('No topics yet.', 'default'); ?></p>
                            <?php else : ?>
                                <ul class="hw-ad-community__list">
                                <?php foreach ($hot_topics as $topic) :
                                    echo hw_ad_community_render_topic_row($topic, $user_id, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </section>

                    <section class="lib-slab hw-studio-slab">
                        <header class="hw-studio-slab__head">
                            <h2><?php esc_html_e('Recent chapter comments', 'default'); ?></h2>
                            <?php if ($recent_comments) : ?>
                                <span class="hw-studio-count"><?php echo esc_html(number_format_i18n(count($recent_comments))); ?></span>
                            <?php endif; ?>
                        </header>
                        <div class="md-well hw-studio-slab__well">
                            <?php if (!$recent_comments) : ?>
                                <p class="hw-studio-empty"><?php esc_html_e('No chapter comments yet.', 'default'); ?></p>
                            <?php else : ?>
                                <ul class="hw-ad-community__list">
                                <?php foreach ($recent_comments as $cm) :
                                    $cm_id = (int) ($cm['id'] ?? 0);
                                    $cm_status = (string) ($cm['status'] ?? 'approved');
                                    $cm_hidden = ($cm_status === 'author_hidden');
                                    $cm_pinned = !empty($cm['is_pinned']);
                                    $cm_uid = (int) ($cm['user_id'] ?? 0);
                                    $cm_sid = (int) ($cm['story_id'] ?? 0);
                                    $cm_bits = array_filter([
                                        (string) ($cm['story_title'] ?? ''),
                                        (string) ($cm['chapter_title'] ?? ''),
                                        hw_ad_community_when((string) ($cm['created_at'] ?? '')),
                                    ]);
                                    ?>
                                    <li class="hw-ad-community__report" data-hw-ad-comment-row="<?php echo esc_attr((string) $cm_id); ?>">
                                        <div class="hw-studio-row__copy">
                                            <h3>
                                                <?php if ((string) ($cm['chapter_url'] ?? '') !== '') : ?>
                                                    <a href="<?php echo esc_url((string) $cm['chapter_url']); ?>"><?php echo esc_html((string) ($cm['author_name'] ?? '')); ?></a>
                                                <?php else : ?>
                                                    <?php echo esc_html((string) ($cm['author_name'] ?? '')); ?>
                                                <?php endif; ?>
                                                <?php if ($cm_pinned) : ?>
                                                    <span class="md-chip" data-hw-ad-pin-chip><?php esc_html_e('Pinned', 'default'); ?></span>
                                                <?php endif; ?>
                                                <?php if ($cm_hidden) : ?>
                                                    <span class="md-chip" data-hw-ad-hidden-chip><?php esc_html_e('Hidden', 'default'); ?></span>
                                                <?php endif; ?>
                                            </h3>
                                            <p><?php echo esc_html(implode(' · ', $cm_bits)); ?></p>
                                            <p><?php echo esc_html((string) ($cm['excerpt'] ?? '')); ?></p>
                                        </div>
                                        <div class="hw-ad-community__report-actions">
                                            <button type="button" class="cbtn" data-hw-ad-comment-moderate data-comment-id="<?php echo esc_attr((string) $cm_id); ?>" data-status="<?php echo esc_attr($cm_status); ?>">
                                                <?php echo esc_html($cm_hidden ? __('Restore', 'default') : __('Hide', 'default')); ?>
                                            </button>
                                            <button type="button" class="cbtn" data-hw-ad-comment-pin data-comment-id="<?php echo esc_attr((string) $cm_id); ?>" data-pinned="<?php echo $cm_pinned ? '1' : '0'; ?>">
                                                <?php echo esc_html($cm_pinned ? __('Unpin', 'default') : __('Pin', 'default')); ?>
                                            </button>
                                            <?php if ($cm_uid > 0 && $cm_uid !== $user_id && $cm_sid > 0) : ?>
                                                <button type="button" class="cbtn" data-hw-ad-comment-mute data-story-id="<?php echo esc_attr((string) $cm_sid); ?>" data-user-id="<?php echo esc_attr((string) $cm_uid); ?>">
                                                    <?php esc_html_e('Mute', 'default'); ?>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </section>

                    <section class="lib-slab hw-studio-slab">
                        <header class="hw-studio-slab__head">
                            <h2><?php esc_html_e('Unanswered topics', 'default'); ?></h2>
                            <?php if ($unanswered_topics) : ?>
                                <span class="hw-studio-count is-alert"><?php echo esc_html(number_format_i18n(count($unanswered_topics))); ?></span>
                            <?php endif; ?>
                        </header>
                        <div class="md-well hw-studio-slab__well">
                            <?php if (!$unanswered_topics) : ?>
                                <p class="hw-studio-empty"><?php esc_html_e('No unanswered topics.', 'default'); ?></p>
                            <?php else : ?>
                                <ul class="hw-ad-community__list">
                                <?php foreach ($unanswered_topics as $topic) :
                                    echo hw_ad_community_render_topic_row($topic, $user_id, true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </section>
                </div>

                <div class="hw-ad-community__side">
                    <section class="lib-slab hw-studio-slab">
                        <header class="hw-studio-slab__head">
                            <h2><?php echo esc_html($focus_story > 0 ? __('Reports for this story', 'default') : __('Open reports', 'default')); ?></h2>
                            <?php if ($reports) : ?>
                                <span class="hw-studio-count is-alert"><?php echo esc_html(number_format_i18n(count($reports))); ?></span>
                            <?php endif; ?>
                        </header>
                        <div class="md-well hw-studio-slab__well">
                            <?php if (!$reports) : ?>
                                <p class="hw-studio-empty"><?php esc_html_e('No open reports.', 'default'); ?></p>
                            <?php else : ?>
                                <ul class="hw-ad-community__list">
                                <?php foreach ($reports as $report) : ?>
                                    <li class="hw-ad-community__report" data-report-id="<?php echo esc_attr((string) $report['id']); ?>">
                                        <h3>
                                            <?php if ((string) ($report['url'] ?? '') !== '') : ?>
                                                <a href="<?php echo esc_url((string) $report['url']); ?>"><?php echo esc_html((string) ($report['title'] !== '' ? $report['title'] : $report['excerpt'])); ?></a>
                                            <?php else : ?>
                                                <?php echo esc_html((string) ($report['title'] !== '' ? $report['title'] : $report['excerpt'])); ?>
                                            <?php endif; ?>
                                        </h3>
                                        <p>
                                            <?php
                                            $bits = array_filter([
                                                (string) ($report['scope_label'] ?? ''),
                                                (string) ($report['reason'] ?? ''),
                                                hw_ad_community_when((string) ($report['created_at'] ?? '')),
                                            ]);
                                            echo esc_html(implode(' · ', $bits));
                                            ?>
                                        </p>
                                        <div class="hw-ad-community__report-actions">
                                            <button type="button" class="cbtn" data-hw-ad-report-dismiss data-report-id="<?php echo esc_attr((string) $report['id']); ?>"><?php esc_html_e('Dismiss', 'default'); ?></button>
                                            <button type="button" class="cbtn" data-hw-ad-report-resolve data-report-id="<?php echo esc_attr((string) $report['id']); ?>" data-target-type="<?php echo esc_attr((string) $report['target_type']); ?>" data-target-id="<?php echo esc_attr((string) $report['target_id']); ?>"><?php esc_html_e('Hide & resolve', 'default'); ?></button>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </section>

                    <section class="lib-slab hw-studio-slab">
                        <header class="hw-studio-slab__head">
                            <h2><?php esc_html_e('Muted commenters', 'default'); ?></h2>
                            <?php if ($muted_commenters) : ?>
                                <span class="hw-studio-count"><?php echo esc_html(number_format_i18n(count($muted_commenters))); ?></span>
                            <?php endif; ?>
                        </header>
                        <div class="md-well hw-studio-slab__well">
                            <?php if (!$muted_commenters) : ?>
                                <p class="hw-studio-empty"><?php esc_html_e('No muted commenters.', 'default'); ?></p>
                            <?php else : ?>
                                <ul class="hw-ad-community__list">
                                <?php foreach ($muted_commenters as $mc) :
                                    $mc_bits = array_filter([
                                        (string) ($mc['story_title'] ?? ''),
                                        (string) ($mc['reason'] ?? ''),
                                        hw_ad_community_when((string) ($mc['created_at'] ?? '')),
                                    ]);
                                    ?>
                                    <li class="hw-ad-community__report" data-hw-ad-mute-row>
                                        <div class="hw-studio-row__copy">
                                            <h3><?php echo esc_html((string) ($mc['user_name'] ?? '')); ?></h3>
                                            <p><?php echo esc_html(implode(' · ', $mc_bits)); ?></p>
                                        </div>
                                        <div class="hw-ad-community__report-actions">
                                            <button type="button" class="cbtn" data-hw-ad-comment-unmute data-story-id="<?php echo esc_attr((string) (int) ($mc['story_id'] ?? 0)); ?>" data-user-id="<?php echo esc_attr((string) (int) ($mc['muted_user_id'] ?? 0)); ?>">
                                                <?php esc_html_e('Unmute', 'default'); ?>
                                            </button>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </section>

                    <section class="lib-slab hw-studio-slab" id="hw-ad-community-create">
                        <header class="hw-studio-slab__head">
                            <h2><?php esc_html_e('My Communities', 'default'); ?></h2>
                            <?php if ($owned_communities) : ?>
                                <span class="hw-studio-count"><?php echo esc_html(number_format_i18n(count($owned_communities))); ?></span>
                            <?php endif; ?>
                        </header>
                        <div class="md-well hw-studio-slab__well">
                            <?php if (!$owned_communities) : ?>
                                <p class="hw-studio-empty"><?php esc_html_e('No communities yet.', 'default'); ?></p>
                            <?php else : ?>
                                <?php foreach ($owned_communities as $community) : ?>
                                    <div class="hw-studio-row hw-studio-draft">
                                        <span class="hw-ad-community__avatar" aria-hidden="true"><?php echo esc_html(hw_ad_community_initials((string) $community['name'])); ?></span>
                                        <div class="hw-studio-row__copy">
                                            <h3><?php echo esc_html((string) $community['name']); ?></h3>
                                            <p><?php echo esc_html(sprintf(
                                                /* translators: %s: member count */
                                                __('Owner · %s', 'default'),
                                                sprintf(
                                                    _n('%s member', '%s members', (int) $community['member_count'], 'default'),
                                                    number_format_i18n((int) $community['member_count'])
                                                )
                                            )); ?></p>
                                        </div>
                                        <a class="cbtn" href="<?php echo esc_url((string) $community['url']); ?>"><?php esc_html_e('Open', 'default'); ?></a>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <form class="hw-ad-community__create" data-hw-ad-community-create>
                                <label class="hw-ad-community__field">
                                    <span><?php esc_html_e('Name', 'default'); ?></span>
                                    <input type="text" name="name" maxlength="80" required placeholder="<?php echo esc_attr__('e.g. Emberwright critique circle', 'default'); ?>" />
                                </label>
                                <label class="hw-ad-community__field">
                                    <span><?php esc_html_e('Description', 'default'); ?></span>
                                    <textarea name="description" rows="3" maxlength="400" placeholder="<?php echo esc_attr__('What is this room for?', 'default'); ?>"></textarea>
                                </label>
                                <div class="hw-ad-community__create-actions">
                                    <button type="submit" class="cbtn pri"><?php esc_html_e('Create & open', 'default'); ?></button>
                                    <p class="hw-ad-community__status is-hidden" data-hw-ad-community-create-status role="status"></p>
                                </div>
                            </form>
                        </div>
                    </section>
                </div>
            </div>
            <?php if (function_exists('hw_creator_ui_audience_mail_panel')) { echo hw_creator_ui_audience_mail_panel($user_id); /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ } ?>
        </section>
        <script>
        (function () {
          var root = document.querySelector('[data-hw-ad-community]');
          if (!root || root.getAttribute('data-bound') === '1') return;
          root.setAttribute('data-bound', '1');
          var ajax = root.getAttribute('data-ajax') || '';
          var nonce = root.getAttribute('data-nonce') || '';
          var socialNonce = root.getAttribute('data-social-nonce') || '';
          function post(action, fields, useSocialNonce) {
            var fd = new FormData();
            fd.append('action', action);
            fd.append('nonce', useSocialNonce ? socialNonce : nonce);
            Object.keys(fields || {}).forEach(function (k) { fd.append(k, fields[k]); });
            return fetch(ajax, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); });
          }
          var createForm = root.querySelector('[data-hw-ad-community-create]');
          if (createForm) {
            createForm.addEventListener('submit', function (e) {
              e.preventDefault();
              var status = createForm.querySelector('[data-hw-ad-community-create-status]');
              var btn = createForm.querySelector('[type="submit"]');
              var nameEl = createForm.querySelector('[name="name"]');
              var descEl = createForm.querySelector('[name="description"]');
              var name = nameEl ? (nameEl.value || '').trim() : '';
              if (name.length < 3) {
                if (status) {
                  status.textContent = 'Name must be at least 3 characters.';
                  status.classList.remove('is-hidden');
                }
                return;
              }
              if (btn) btn.disabled = true;
              if (status) {
                status.textContent = 'Creating…';
                status.classList.remove('is-hidden');
              }
              post('hw_social_community_create', {
                name: name,
                description: descEl ? (descEl.value || '') : '',
                category_key: 'writing'
              }, true).then(function (json) {
                if (!json || !json.success) {
                  if (btn) btn.disabled = false;
                  if (status) status.textContent = (json && json.data && json.data.message) || 'Could not create community.';
                  return;
                }
                var url = json.data && json.data.community && json.data.community.url;
                if (url) {
                  window.location.href = url;
                  return;
                }
                window.location.href = <?php echo wp_json_encode($communities_hub); ?>;
              }).catch(function () {
                if (btn) btn.disabled = false;
                if (status) status.textContent = 'Network error.';
              });
            });
          }
          document.addEventListener('click', function (e) {
            var voteBtn = e.target.closest('[data-hw-community-votes] [data-vote]');
            if (voteBtn && root.contains(voteBtn)) {
              e.preventDefault();
              var rail = voteBtn.closest('[data-hw-community-votes]');
              post('hw_community_vote', {
                target_type: rail.getAttribute('data-target-type') || '',
                target_id: rail.getAttribute('data-target-id') || '0',
                vote: voteBtn.getAttribute('data-vote') || '0'
              }, true).then(function (json) {
                if (!(json && json.success && json.data)) return;
                var scoreEl = rail.querySelector('[data-hw-community-score]');
                if (scoreEl) scoreEl.textContent = String(json.data.score);
                rail.querySelectorAll('[data-vote]').forEach(function (b) {
                  b.classList.toggle('is-active', String(b.getAttribute('data-vote')) === String(json.data.mine));
                });
              });
              return;
            }
            if (!root.contains(e.target)) return;
            var openRoom = e.target.closest('[data-hw-ad-open-story-room]');
            if (openRoom) {
              e.preventDefault();
              openRoom.disabled = true;
              post('hw_ad_community_open_story_room', {
                story_id: openRoom.getAttribute('data-hw-ad-open-story-room') || '0'
              }).then(function (json) {
                if (json && json.success && json.data && json.data.url) {
                  window.location.href = json.data.url;
                  return;
                }
                openRoom.disabled = false;
                window.alert((json && json.data && json.data.message) || 'Could not open Communities room');
              }).catch(function () {
                openRoom.disabled = false;
                window.alert('Network error');
              });
              return;
            }
            var resolveBtn = e.target.closest('[data-hw-ad-report-resolve]');
            if (resolveBtn) {
              e.preventDefault();
              post('hw_ad_community_report_resolve', {
                report_id: resolveBtn.getAttribute('data-report-id') || '0',
                target_type: resolveBtn.getAttribute('data-target-type') || '',
                target_id: resolveBtn.getAttribute('data-target-id') || '0',
                hide: '1'
              }).then(function (json) {
                if (json && json.success) {
                  var li = resolveBtn.closest('.hw-ad-community__report');
                  if (li) li.remove();
                } else {
                  window.alert((json && json.data && json.data.message) || 'Could not resolve report');
                }
              });
              return;
            }
            var dismissBtn = e.target.closest('[data-hw-ad-report-dismiss]');
            if (dismissBtn) {
              e.preventDefault();
              post('hw_ad_community_report_resolve', {
                report_id: dismissBtn.getAttribute('data-report-id') || '0',
                hide: '0'
              }).then(function (json) {
                if (json && json.success) {
                  var row = dismissBtn.closest('.hw-ad-community__report');
                  if (row) row.remove();
                } else {
                  window.alert((json && json.data && json.data.message) || 'Could not dismiss report');
                }
              });
              return;
            }
            var modBtn = e.target.closest('[data-hw-ad-comment-moderate]');
            if (modBtn) {
              e.preventDefault();
              modBtn.disabled = true;
              post('hw_author_moderate_chapter_comment', {
                comment_id: modBtn.getAttribute('data-comment-id') || '0'
              }, true).then(function (json) {
                modBtn.disabled = false;
                if (!(json && json.success && json.data)) {
                  window.alert((json && json.data && json.data.message) || 'Could not update comment');
                  return;
                }
                var isHidden = json.data.status === 'author_hidden';
                modBtn.setAttribute('data-status', json.data.status || 'approved');
                modBtn.textContent = isHidden ? 'Restore' : 'Hide';
                var row = modBtn.closest('[data-hw-ad-comment-row]');
                if (row) {
                  var pinBtnInRow = row.querySelector('[data-hw-ad-comment-pin]');
                  if (pinBtnInRow && !json.data.is_pinned) {
                    pinBtnInRow.setAttribute('data-pinned', '0');
                    pinBtnInRow.textContent = 'Pin';
                  }
                  var pinChip = row.querySelector('[data-hw-ad-pin-chip]');
                  if (pinChip && !json.data.is_pinned) pinChip.remove();
                  var hiddenChip = row.querySelector('[data-hw-ad-hidden-chip]');
                  if (isHidden && !hiddenChip) {
                    var h3 = row.querySelector('h3');
                    if (h3) {
                      var chip = document.createElement('span');
                      chip.className = 'md-chip';
                      chip.setAttribute('data-hw-ad-hidden-chip', '');
                      chip.textContent = 'Hidden';
                      h3.appendChild(document.createTextNode(' '));
                      h3.appendChild(chip);
                    }
                  } else if (!isHidden && hiddenChip) {
                    hiddenChip.remove();
                  }
                }
              }).catch(function () {
                modBtn.disabled = false;
              });
              return;
            }
            var pinBtn = e.target.closest('[data-hw-ad-comment-pin]');
            if (pinBtn) {
              e.preventDefault();
              pinBtn.disabled = true;
              post('hw_author_pin_chapter_comment', {
                comment_id: pinBtn.getAttribute('data-comment-id') || '0'
              }, true).then(function (json) {
                pinBtn.disabled = false;
                if (!(json && json.success && json.data)) {
                  window.alert((json && json.data && json.data.message) || 'Could not pin comment');
                  return;
                }
                var isPinned = Boolean(json.data.is_pinned);
                pinBtn.setAttribute('data-pinned', isPinned ? '1' : '0');
                pinBtn.textContent = isPinned ? 'Unpin' : 'Pin';
                var row = pinBtn.closest('[data-hw-ad-comment-row]');
                if (row) {
                  var pinChip = row.querySelector('[data-hw-ad-pin-chip]');
                  if (isPinned && !pinChip) {
                    var h3 = row.querySelector('h3');
                    if (h3) {
                      var chip = document.createElement('span');
                      chip.className = 'md-chip';
                      chip.setAttribute('data-hw-ad-pin-chip', '');
                      chip.textContent = 'Pinned';
                      h3.appendChild(document.createTextNode(' '));
                      h3.appendChild(chip);
                    }
                  } else if (!isPinned && pinChip) {
                    pinChip.remove();
                  }
                }
              }).catch(function () {
                pinBtn.disabled = false;
              });
              return;
            }
            var muteBtn = e.target.closest('[data-hw-ad-comment-mute]');
            if (muteBtn) {
              e.preventDefault();
              muteBtn.disabled = true;
              post('hw_author_mute_story_commenter', {
                story_id: muteBtn.getAttribute('data-story-id') || '0',
                user_id: muteBtn.getAttribute('data-user-id') || '0',
                mute: '1'
              }, true).then(function (json) {
                if (!(json && json.success)) {
                  muteBtn.disabled = false;
                  window.alert((json && json.data && json.data.message) || 'Could not mute commenter');
                  return;
                }
                muteBtn.textContent = 'Muted';
              }).catch(function () {
                muteBtn.disabled = false;
              });
              return;
            }
            var unmuteBtn = e.target.closest('[data-hw-ad-comment-unmute]');
            if (unmuteBtn) {
              e.preventDefault();
              unmuteBtn.disabled = true;
              post('hw_author_mute_story_commenter', {
                story_id: unmuteBtn.getAttribute('data-story-id') || '0',
                user_id: unmuteBtn.getAttribute('data-user-id') || '0',
                mute: '0'
              }, true).then(function (json) {
                if (json && json.success) {
                  var row = unmuteBtn.closest('[data-hw-ad-mute-row]');
                  if (row) row.remove();
                } else {
                  unmuteBtn.disabled = false;
                  window.alert((json && json.data && json.data.message) || 'Could not unmute commenter');
                }
              }).catch(function () {
                unmuteBtn.disabled = false;
              });
            }
          });
        })();
        </script>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_ad_community_render_topic_row')) {
    /**
     * @param array<string,mixed> $topic
     */
    function hw_ad_community_render_topic_row(array $topic, int $user_id, bool $reply): string {
        $title = (string) ($topic['title'] ?? '');
        $story = (string) ($topic['story_title'] ?? '');
        $author = (string) ($topic['author_name'] ?? '');
        $replies = (int) ($topic['reply_count'] ?? 0);
        $when = hw_ad_community_when((string) ($topic['last_activity_at'] ?? ''));
        $url = (string) ($topic['url'] ?? '');
        $bits = array_filter([
            $story,
            $author !== '' ? sprintf(
                /* translators: %s: member name */
                __('by %s', 'default'),
                $author
            ) : '',
            sprintf(_n('%d reply', '%d replies', $replies, 'default'), $replies),
            $when,
        ]);
        ob_start();
        ?>
        <li class="hw-ad-community__topic">
            <?php
            if (function_exists('hw_community_render_vote_rail')) {
                echo hw_community_render_vote_rail('topic', (int) ($topic['id'] ?? 0), $topic, $user_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            } else {
                echo '<span class="hw-ad-community__score">' . esc_html((string) (int) ($topic['score'] ?? 0)) . '</span>';
            }
            ?>
            <div class="hw-studio-row__copy">
                <h3><?php echo esc_html($title); ?></h3>
                <p><?php echo esc_html(implode(' · ', $bits)); ?></p>
            </div>
            <?php if ($url !== '') : ?>
                <a class="cbtn" href="<?php echo esc_url($url); ?>"><?php echo esc_html($reply ? __('Reply', 'default') : __('Open', 'default')); ?></a>
            <?php endif; ?>
        </li>
        <?php
        return (string) ob_get_clean();
    }
}
