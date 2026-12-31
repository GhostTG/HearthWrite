<?php
/**
 * Author bento canvas, right utility rail, and classic author attribution notice
 * split from HearthWriteProfileRender.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_profile_render_author_bento_and_rail')) {
    /**
     * @param array<string,mixed> $ctx
     * @return void
     */
    function hw_profile_render_author_bento_and_rail(array $ctx): void {
        $uid = absint($ctx['uid'] ?? 0);
        $author_badges = $ctx['author_badges'] ?? null;
        $author_streak = (int) ($ctx['author_streak'] ?? 0);
        $author_write_streak = (int) ($ctx['author_write_streak'] ?? 0);
        $author_publish_weeks = (int) ($ctx['author_publish_weeks'] ?? $author_streak);
        $quests = isset($ctx['quests']) && is_array($ctx['quests']) ? $ctx['quests'] : null;
        $quiet_mode = !empty($ctx['quiet_mode']);
        $box_layout = $ctx['box_layout'] ?? null;
        $cap_html = $ctx['cap_html'] ?? null;
        $chapters = $ctx['chapters'] ?? null;
        $chev = $ctx['chev'] ?? null;
        $cover_url = $ctx['cover_url'] ?? null;
        $craft_studies_url = $ctx['craft_studies_url'] ?? null;
        $default_spans = $ctx['default_spans'] ?? null;
        $feat_excerpt = $ctx['feat_excerpt'] ?? null;
        $feat_genre = $ctx['feat_genre'] ?? null;
        $featured_story = $ctx['featured_story'] ?? null;
        $fid = $ctx['fid'] ?? null;
        $ini = $ctx['ini'] ?? null;
        $is_sel = $ctx['is_sel'] ?? null;
        $is_self = $ctx['is_self'] ?? null;
        $joined_spaces = $ctx['joined_spaces'] ?? null;
        $label = $ctx['label'] ?? null;
        $member_map = $ctx['member_map'] ?? null;
        $note = $ctx['note'] ?? null;
        $profile_posts = $ctx['profile_posts'] ?? null;
        $prompts = $ctx['prompts'] ?? null;
        $ps = $ctx['ps'] ?? null;
        $pub_stories = $ctx['pub_stories'] ?? null;
        $reader_hidden = $ctx['reader_hidden'] ?? null;
        $reader_lists = $ctx['reader_lists'] ?? null;
        $render_seals_tile = $ctx['render_seals_tile'] ?? null;
        $selected_user_stats = $ctx['selected_user_stats'] ?? null;
        $space = $ctx['space'] ?? null;
        $stats = $ctx['stats'] ?? null;
        $status_detail = $ctx['status_detail'] ?? null;
        $status_label = $ctx['status_label'] ?? null;
        $user_stats_catalog = $ctx['user_stats_catalog'] ?? null;
        $user_stats_map = $ctx['user_stats_map'] ?? null;
        ?>
                            <!-- AUTHOR MODE BENTO CANVAS -->
                            <div class="bento-grid" data-hw-mode-pane="author" data-hw-bento-grid="author">
                                <?php
                                $author_order = $box_layout['author'] ?? ['featured', 'streak', 'latest', 'published', 'note', 'seals', 'prompts'];
                                $author_spans = $box_layout['spans']['author'] ?? $default_spans['author'];
                                foreach ($author_order as $a_box) :
                                    $a_is_hidden = !empty($reader_hidden['author_' . $a_box]);
                                    if ($a_is_hidden && !$is_self) {
                                        continue;
                                    }
                                    $a_hide_cls = $a_is_hidden ? ' is-layout-hidden' : '';
                                    $a_def_span = (int) ($default_spans['author'][$a_box] ?? 1);
                                    $a_span = (int) ($author_spans[$a_box] ?? $a_def_span);
                                    if (!in_array($a_span, [1, 2, 3], true)) {
                                        $a_span = $a_def_span;
                                    }
                                    if ($a_box === 'featured') : ?>
                                <!-- Featured Work -->
                                <article class="bento-tile is-sunken span-<?php echo esc_attr((string) $a_span); ?><?php echo $a_span >= 2 ? ' row-2' : ''; ?><?php echo esc_attr($a_hide_cls); ?>" data-hw-box="featured" data-hw-box-mode="author" data-hw-box-span="<?php echo esc_attr((string) $a_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $a_def_span); ?>"<?php if ($a_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Featured work', 'default'); ?>">
                                    <header class="csh">
                                        <h2 class="cst"><?php esc_html_e('Featured work', 'default'); ?></h2>
                                        <?php if ($fid > 0) : ?>
                                            <a class="clay-pill section-link" href="<?php echo esc_url((string) ($featured_story['url'] ?? '#')); ?>"><?php esc_html_e('Story page', 'default'); ?><?php echo $chev; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
                                        <?php endif; ?>
                                    </header>
                                    <?php if (!$pub_stories) : ?>
                                        <p class="pf-empty"><?php esc_html_e('No published stories yet.', 'default'); ?></p>
                                    <?php else : ?>
                                        <div class="bento-feat">
                                            <div class="glow-cover-wrap">
                                                <a class="glow-cover" href="<?php echo esc_url((string) ($pub_stories[0]['url'] ?? '#')); ?>">
                                                    <?php $p_img = $cover_url((int) ($pub_stories[0]['id'] ?? 0), (string) ($pub_stories[0]['thumb'] ?? '')); if ($p_img !== '') : ?>
                                                        <img src="<?php echo esc_url($p_img); ?>" alt="">
                                                    <?php endif; ?>
                                                </a>
                                            </div>
                                            <div class="bento-feat__copy">
                                                <?php if ($feat_genre !== '') : ?><span class="id-tag"><?php echo esc_html($feat_genre); ?></span><?php endif; ?>
                                                <h3 class="bento-feat__title"><a href="<?php echo esc_url((string) ($pub_stories[0]['url'] ?? '#')); ?>"><?php echo esc_html((string) ($pub_stories[0]['title'] ?? '')); ?></a></h3>
                                                <?php if ($feat_excerpt !== '') : ?><p class="bento-feat__blurb"><?php echo esc_html($feat_excerpt); ?></p><?php endif; ?>
                                                <?php echo $cap_html((int) ($pub_stories[0]['id'] ?? 0)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                <div class="bento-feat__acts">
                                                    <a class="cbtn pri sm" href="<?php echo esc_url((string) ($pub_stories[0]['url'] ?? '#')); ?>"><?php esc_html_e('Start reading', 'default'); ?></a>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </article>
                                <?php elseif ($a_box === 'streak') :
                                    $use_write_days = ($author_write_streak > 0 || $author_publish_weeks <= 0);
                                    $streak_val = $use_write_days ? $author_write_streak : $author_publish_weeks;
                                    $streak_unit = $use_write_days
                                        ? _n('day', 'days', $streak_val, 'default')
                                        : _n('week', 'weeks', $streak_val, 'default');
                                    $streak_title = $use_write_days ? __('Write streak', 'default') : __('Publish cadence', 'default');
                                    ?>
                                <!-- Writing Streak -->
                                <article class="bento-tile bento-tile--between span-<?php echo esc_attr((string) $a_span); ?><?php echo esc_attr($a_hide_cls); ?>" data-hw-box="streak" data-hw-box-mode="author" data-hw-box-span="<?php echo esc_attr((string) $a_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $a_def_span); ?>"<?php if ($a_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php echo esc_attr($streak_title); ?>">
                                    <header class="csh csh--tight">
                                        <h2 class="cst cst--sm"><?php echo esc_html($streak_title); ?></h2>
                                    </header>
                                    <div>
                                        <div class="big-num"><?php echo esc_html((string) $streak_val); ?><span class="big-num__unit"><?php echo esc_html($streak_unit); ?></span></div>
                                        <?php if ($use_write_days && $author_publish_weeks > 0) : ?>
                                            <div class="bento-sub"><?php echo esc_html(sprintf(_n('%d publish week', '%d publish weeks', $author_publish_weeks, 'default'), $author_publish_weeks)); ?></div>
                                        <?php else : ?>
                                            <div class="bento-sub"><?php echo esc_html(sprintf(__('%s total reads', 'default'), hw_profile_format_count((int) ($stats['reads'] ?? 0)))); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </article>
                                <?php elseif ($a_box === 'latest') : ?>
                                <!-- Latest Chapter -->
                                <article class="bento-tile bento-tile--between span-<?php echo esc_attr((string) $a_span); ?><?php echo esc_attr($a_hide_cls); ?>" data-hw-box="latest" data-hw-box-mode="author" data-hw-box-span="<?php echo esc_attr((string) $a_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $a_def_span); ?>"<?php if ($a_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Latest chapter', 'default'); ?>">
                                    <header class="csh csh--tight"><h2 class="cst cst--sm"><?php esc_html_e('Latest chapter', 'default'); ?></h2></header>
                                    <?php if (!$chapters) : ?>
                                        <p class="pf-empty"><?php esc_html_e('No chapters yet.', 'default'); ?></p>
                                    <?php else : $latest = $chapters[0]; $lnum = function_exists('hw_tracking_chapter_order') ? (int) hw_tracking_chapter_order($latest->ID) : 0; ?>
                                        <div class="bento-latest">
                                            <?php if ($lnum > 0) : ?><span class="id-tag"><?php echo esc_html(sprintf(__('Chapter %d', 'default'), $lnum)); ?></span><?php endif; ?>
                                            <a class="bento-latest__title" href="<?php echo esc_url(get_permalink($latest)); ?>"><?php echo esc_html(get_the_title($latest)); ?></a>
                                            <div class="bento-sub"><?php echo esc_html(get_the_date('M j, Y', $latest)); ?></div>
                                        </div>
                                    <?php endif; ?>
                                </article>
                                <?php elseif ($a_box === 'published') : ?>
                                <!-- Published Works Flush-Plank Shelf -->
                                <article class="bento-tile span-<?php echo esc_attr((string) $a_span); ?><?php echo esc_attr($a_hide_cls); ?>" data-hw-box="published" data-hw-box-mode="author" data-hw-box-span="<?php echo esc_attr((string) $a_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $a_def_span); ?>"<?php if ($a_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Published works', 'default'); ?>">
                                    <header class="csh">
                                        <h2 class="cst"><?php esc_html_e('Published works', 'default'); ?></h2>
                                        <span class="clay-pill recess"><b><?php echo esc_html((string) count($pub_stories)); ?></b></span>
                                    </header>
                                    <?php if (!$pub_stories) : ?>
                                        <div class="bento-well"><p class="pf-empty"><?php esc_html_e('No published stories yet.', 'default'); ?></p></div>
                                    <?php else : ?>
                                        <div class="shelf-well">
                                            <div class="shelf-covers">
                                                <?php foreach (array_slice($pub_stories, 0, 5) as $ps) : $psid = (int) ($ps['id'] ?? 0); ?>
                                                    <a class="ccv" href="<?php echo esc_url((string) ($ps['url'] ?? '#')); ?>" aria-label="<?php echo esc_attr((string) ($ps['title'] ?? '')); ?>">
                                                        <?php $ps_cov = $cover_url($psid, (string) ($ps['thumb'] ?? '')); if ($ps_cov !== '') : ?>
                                                            <img src="<?php echo esc_url($ps_cov); ?>" alt="">
                                                        <?php endif; ?>
                                                    </a>
                                                <?php endforeach; ?>
                                            </div>
                                            <div class="shelf-plank" aria-hidden="true"><div class="top"></div><div class="lip"></div></div>
                                            <div class="shelf-meta">
                                                <?php foreach (array_slice($pub_stories, 0, 5) as $ps) : $psid = (int) ($ps['id'] ?? 0); ?>
                                                    <div class="ccap">
                                                        <h3 class="t"><a href="<?php echo esc_url((string) ($ps['url'] ?? '#')); ?>"><?php echo esc_html((string) ($ps['title'] ?? '')); ?></a></h3>
                                                        <?php echo $cap_html($psid); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </article>
                                <?php elseif ($a_box === 'note') : ?>
                                <!-- Author's Note -->
                                <article class="bento-tile is-sunken span-<?php echo esc_attr((string) $a_span); ?><?php echo $a_span === 1 ? ' row-2' : ''; ?><?php echo esc_attr($a_hide_cls); ?>" data-hw-box="note" data-hw-box-mode="author" data-hw-box-span="<?php echo esc_attr((string) $a_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $a_def_span); ?>"<?php if ($a_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Author’s note', 'default'); ?>">
                                    <header class="csh"><h2 class="cst cst--sm"><?php esc_html_e('Author’s note', 'default'); ?></h2></header>
                                    <?php if ($note !== '') : ?>
                                        <div class="quote-tall"><p>&ldquo;<?php echo esc_html($note); ?>&rdquo;</p></div>
                                    <?php else : ?>
                                        <p class="pf-empty"><?php esc_html_e('No author’s note yet.', 'default'); ?></p>
                                    <?php endif; ?>
                                </article>
                                <?php elseif ($a_box === 'seals') : ?>
                                <!-- Author Seals -->
                                <?php $render_seals_tile($author_badges, 'author', $a_span, $a_is_hidden); ?>
                                <?php elseif ($a_box === 'prompts') : ?>
                                <!-- Weekly Prompt Entries -->
                                <article class="bento-tile span-<?php echo esc_attr((string) $a_span); ?><?php echo esc_attr($a_hide_cls); ?>" data-hw-box="prompts" data-hw-box-mode="author" data-hw-box-span="<?php echo esc_attr((string) $a_span); ?>" data-hw-box-default-span="<?php echo esc_attr((string) $a_def_span); ?>"<?php if ($a_is_hidden) : ?> data-hw-box-hidden="1"<?php endif; ?> aria-label="<?php esc_attr_e('Weekly Prompt entries', 'default'); ?>">
                                    <header class="csh">
                                        <h2 class="cst cst--sm"><?php esc_html_e('Weekly Prompt entries', 'default'); ?></h2>
                                        <div class="cshr">
                                            <span class="clay-pill recess"><b><?php echo esc_html((string) count($prompts)); ?></b></span>
                                            <?php if ($is_self) : ?><a class="clay-pill section-link" href="<?php echo esc_url($craft_studies_url); ?>"><?php esc_html_e('Craft Studies', 'default'); ?><?php echo $chev; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a><?php endif; ?>
                                        </div>
                                    </header>
                                    <?php if (!$prompts) : ?>
                                        <div class="bento-well"><p class="pf-empty"><?php esc_html_e('No prompt entries yet.', 'default'); ?></p></div>
                                    <?php else : ?>
                                        <div class="bento-well bento-prompts-list">
                                            <?php foreach (array_slice($prompts, 0, 3) as $entry) :
                                                $entry_url = function_exists('hw_arena_entry_url') ? hw_arena_entry_url((int) ($entry['id'] ?? 0)) : '';
                                                $votes = (int) ($entry['vote_count'] ?? 0);
                                                ?>
                                                <div class="bento-prompt-row">
                                                    <span class="clay-pill recess"><b><?php echo esc_html((string) $votes); ?></b></span>
                                                    <?php if ($entry_url !== '') : ?>
                                                        <a class="bento-prompt-title" href="<?php echo esc_url($entry_url); ?>"><?php echo esc_html((string) ($entry['title'] ?? '')); ?></a>
                                                    <?php else : ?>
                                                        <span class="bento-prompt-title"><?php echo esc_html((string) ($entry['title'] ?? '')); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </article>
                                <?php endif; endforeach; ?>

                                <?php if ($is_self && !$quiet_mode && $uid > 0 && function_exists('hw_progression_render_streak_freezes_card')) : ?>
                                    <article class="bento-tile span-3" aria-label="<?php esc_attr_e('Writing freezes', 'default'); ?>">
                                        <?php echo hw_progression_render_streak_freezes_card($uid, 'write'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    </article>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Steam Right-Most User Stats & Utility Rail -->
                        <aside class="steam-side" aria-label="<?php esc_attr_e('User stats and links', 'default'); ?>">
                            <?php if ($is_self && !$quiet_mode && is_array($quests) && function_exists('hw_progression_render_quest_panel')) : ?>
                                <div class="side-box side-box--quests" data-hw-profile-quests>
                                    <?php echo hw_progression_render_quest_panel($quests); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($status_label !== '' && $status_detail !== '') : ?>
                                <div class="side-box">
                                    <div class="side-live">
                                        <span class="side-live__dot" aria-hidden="true"></span>
                                        <span><?php echo esc_html($status_label); ?></span>
                                    </div>
                                    <div class="side-live__detail"><?php echo esc_html($status_detail); ?></div>
                                </div>
                            <?php endif; ?>

                            <div class="side-box" data-hw-user-stats-card<?php if ($is_self) : ?> data-hw-stats-map="<?php echo esc_attr((string) wp_json_encode($user_stats_map)); ?>"<?php endif; ?>>
                                <div class="side-head-row">
                                    <h3 class="side-title"><?php esc_html_e('User stats', 'default'); ?></h3>
                                    <?php if ($is_self) : ?>
                                        <button type="button" class="pf-stats-gear" data-hw-stats-edit-toggle aria-expanded="false" aria-label="<?php esc_attr_e('Choose stats', 'default'); ?>" title="<?php esc_attr_e('Choose stats', 'default'); ?>">
                                            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="8" cy="8" r="2.5"/><path d="M8 1.5v1.6M8 12.9v1.6M1.5 8h1.6M12.9 8h1.6M3.4 3.4l1.1 1.1M11.5 11.5l1.1 1.1M12.6 3.4l-1.1 1.1M4.5 11.5l-1.1 1.1"/></svg>
                                        </button>
                                    <?php endif; ?>
                                </div>
                                <div class="side-rows" data-hw-user-stats-rows>
                                    <?php foreach ($selected_user_stats as $stat_key) :
                                        if (!isset($user_stats_map[$stat_key])) {
                                            continue;
                                        }
                                        $s_row = $user_stats_map[$stat_key];
                                    ?>
                                        <div class="side-row" data-hw-stat-key="<?php echo esc_attr($stat_key); ?>">
                                            <span><?php echo esc_html((string) $s_row['label']); ?></span>
                                            <b><?php echo esc_html((string) $s_row['value']); ?></b>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php if ($is_self) : ?>
                                    <div class="pf-stats-picker" data-hw-stats-picker hidden>
                                        <div class="pf-stats-picker__list">
                                            <?php foreach ($user_stats_catalog as $stat_key => $stat_label) :
                                                $is_sel = in_array($stat_key, $selected_user_stats, true);
                                            ?>
                                                <label class="pf-stats-picker__opt">
                                                    <input type="checkbox" value="<?php echo esc_attr($stat_key); ?>"<?php checked($is_sel); ?> data-hw-inline-stat-opt />
                                                    <span><?php echo esc_html($stat_label); ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="pf-stats-picker__foot">
                                            <span class="pf-stats-picker__count" data-hw-stats-count><?php echo esc_html((string) count($selected_user_stats)); ?>/6</span>
                                            <div class="pf-stats-picker__btns">
                                                <button type="button" class="pf-edit-mini" data-hw-stats-cancel><?php esc_html_e('Cancel', 'default'); ?></button>
                                                <button type="button" class="cbtn pri sm" data-hw-stats-save><?php esc_html_e('Save', 'default'); ?></button>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="side-box">
                                <div class="side-head-row">
                                    <h3 class="side-title"><?php esc_html_e('Communities', 'default'); ?></h3>
                                    <span class="clay-pill recess"><?php echo esc_html((string) count($joined_spaces)); ?></span>
                                </div>
                                <?php if (!$joined_spaces) : ?>
                                    <p class="pf-empty"><?php esc_html_e('No communities yet.', 'default'); ?></p>
                                <?php else : ?>
                                    <div class="side-comm-list">
                                        <?php foreach (array_slice($joined_spaces, 0, 4) as $space) :
                                            $label = (string) ($space['label'] ?? '');
                                            $ini = strtoupper(substr($label, 0, 2));
                                            $members = (int) ($space['member_count'] ?? 0);
                                            if ($members <= 0) {
                                                $members = (int) ($member_map[(string) ($space['scope_type'] ?? '') . ':' . (int) ($space['scope_id'] ?? 0)] ?? 0);
                                            }
                                            ?>
                                            <a class="side-comm-item" href="<?php echo esc_url((string) ($space['url'] ?? '#')); ?>">
                                                <span class="clay-pill side-comm-ini" aria-hidden="true"><?php echo esc_html($ini); ?></span>
                                                <div class="side-comm-copy">
                                                    <div class="side-comm-name"><?php echo esc_html($label); ?></div>
                                                    <?php if ($members > 0) : ?>
                                                        <div class="side-comm-meta"><?php echo esc_html(sprintf(_n('%s member', '%s members', $members, 'default'), hw_profile_format_count($members))); ?></div>
                                                    <?php endif; ?>
                                                </div>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <?php if ($reader_lists) : $list0 = $reader_lists[0]; $list0_ids = $list0['story_ids'] ?? []; ?>
                                <div class="side-box">
                                    <div class="side-head-row">
                                        <h3 class="side-title"><?php esc_html_e('Reading list', 'default'); ?></h3>
                                        <span class="clay-pill recess"><?php echo esc_html((string) count($list0_ids)); ?></span>
                                    </div>
                                    <div class="side-list-name"><?php echo esc_html((string) ($list0['label'] ?? '')); ?></div>
                                </div>
                            <?php endif; ?>

                            <?php if ($profile_posts) : ?>
                                <div class="side-box">
                                    <div class="side-head-row">
                                        <h3 class="side-title"><?php esc_html_e('Recent posts', 'default'); ?></h3>
                                        <span class="clay-pill recess"><?php echo esc_html((string) count($profile_posts)); ?></span>
                                    </div>
                                    <div class="side-posts-list">
                                        <?php foreach (array_slice($profile_posts, 0, 2) as $pp) : ?>
                                            <div class="side-post-card">
                                                <div class="side-post-date"><?php echo esc_html((string) ($pp['created_human'] ?? '')); ?></div>
                                                <p class="side-post-body"><?php echo esc_html(wp_trim_words((string) ($pp['body'] ?? ''), 18)); ?></p>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php $hw_profile_uid = isset($ctx['uid']) ? absint($ctx['uid']) : (isset($ctx['user']) && is_object($ctx['user']) && isset($ctx['user']->ID) ? absint($ctx['user']->ID) : 0); if ($hw_profile_uid > 0 && function_exists('hw_render_author_membership_widget')) { echo hw_render_author_membership_widget($hw_profile_uid, 0); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </aside>
                    </div>
                </div>
            </main>
        </div>
        <?php
    }
}

if (!function_exists('hw_profile_render_imported_author_notice')) {
    /**
     * Attribution card for imported / classic authors (not member accounts).
     * Keeps the byline name and lists their published works; no social,
     * progression, or member chrome.
     *
     * @param WP_User $user
     * @return string
     */
    function hw_profile_render_imported_author_notice(WP_User $user): string {
        $uid = (int) $user->ID;
        $story_ids = get_posts([
            'post_type' => 'story',
            'post_status' => 'publish',
            'author' => $uid,
            'posts_per_page' => 50,
            'orderby' => 'title',
            'order' => 'ASC',
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        ob_start();
        ?>
        <section class="hw-profile__card hw-profile--attribution" data-hw-profile-attribution>
            <div class="hw-profile__card-head">
                <h2><?php echo esc_html((string) $user->display_name); ?></h2>
                <p class="hw-profile__hint">
                    <?php esc_html_e('Classic author. These public-domain works were imported to Hearthwrite for reading; this is an attribution page, not a member account.', 'default'); ?>
                </p>
            </div>
            <?php if ($story_ids) : ?>
                <ul class="hw-profile__attribution-works">
                    <?php foreach ($story_ids as $sid) : ?>
                        <li><a href="<?php echo esc_url(get_permalink((int) $sid)); ?>"><?php echo esc_html(get_the_title((int) $sid)); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

